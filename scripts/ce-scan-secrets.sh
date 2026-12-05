#!/usr/bin/env bash
set -euo pipefail

if [ "$#" -lt 1 ] || [ -z "${1:-}" ]; then
  echo "Usage: $0 <image-ref> [--skip-canary]" >&2
  exit 2
fi

IMAGE="$1"
SKIP_CANARY=0
if [ "${2:-}" = "--skip-canary" ]; then
  SKIP_CANARY=1
fi

TRUFFLEHOG_VERSION="3.88.0"
TRUFFLEHOG_DIGEST="sha256:75c79b95b2d1f9b54c85b2cba14a7b9baa37bed0835485d6541de64f0fd667bb"
TRUFFLEHOG_IMAGE="${TRUFFLEHOG_IMAGE:-ghcr.io/trufflesecurity/trufflehog:${TRUFFLEHOG_VERSION}@${TRUFFLEHOG_DIGEST}}"

WORK_DIR="$(mktemp -d "${TMPDIR:-/tmp}/ce-scan-secrets.XXXXXX")"
CID=""
CANARY_CID=""

cleanup() {
  if [ -n "$CID" ]; then
    docker rm -f "$CID" >/dev/null 2>&1 || true
  fi
  if [ -n "$CANARY_CID" ]; then
    docker rm -f "$CANARY_CID" >/dev/null 2>&1 || true
  fi
  rm -rf "$WORK_DIR"
}
trap cleanup EXIT

if ! docker image inspect "$IMAGE" >/dev/null 2>&1; then
  echo "FAIL: Docker image '$IMAGE' not found locally." >&2
  exit 1
fi

run_trufflehog_dir() {
  local target_dir="$1"
  local exclude_file="$2"
  docker run --rm -v "$target_dir:/scan:ro" -v "$exclude_file:/exclude.txt:ro" "$TRUFFLEHOG_IMAGE" filesystem /scan --exclude-paths=/exclude.txt --fail --no-update
}

echo "[1/3] Exporting rootfs and history for '$IMAGE'..."
mkdir -p "$WORK_DIR/scan/rootfs"
CID="$(docker create "$IMAGE")"
docker export "$CID" | tar -xf - -C "$WORK_DIR/scan/rootfs"
docker history --no-trunc "$IMAGE" > "$WORK_DIR/scan/history.txt"

# Exclude OS system libraries and third-party Composer vendor packages (which contain
# test fixtures and README example keys), while scanning all app code, config, public
# assets, storage, root files (.env*), /etc, /entrypoint.sh, and docker history.
cat > "$WORK_DIR/exclude.txt" <<'EOF'
^/scan/rootfs/var/www/html/vendor/
^/scan/rootfs/usr/
^/scan/rootfs/lib/
^/scan/rootfs/lib64/
^/scan/rootfs/var/lib/
EOF

echo "[2/3] Running TruffleHog (no --only-verified) on rootfs and history..."
if ! run_trufflehog_dir "$WORK_DIR/scan" "$WORK_DIR/exclude.txt"; then
  echo "FAIL: TruffleHog detected potential secret(s) in '$IMAGE'." >&2
  exit 1
fi

echo "[3/3] Running deterministic PII and internal-host grep..."
violations=0
SCAN_ROOT="$WORK_DIR/scan/rootfs/var/www/html"
for dir in app config resources routes bootstrap; do
  if [ ! -d "$SCAN_ROOT/$dir" ]; then
    continue
  fi
  hits="$(grep -rnE '[a-z0-9-]+\.neuplace\.app|100\.[0-9]+\.[0-9]+\.[0-9]+' "$SCAN_ROOT/$dir" | grep -vE "app/Support/SsrfGuard\.php:[0-9]+:[[:space:]]*'100\.64\.0\.0/10'" || true)"
  if [ -n "$hits" ]; then
    echo "VIOLATION (forbidden PII/host in $dir):"$'\n'"$hits" >&2
    violations=$((violations + 1))
  fi
done

if [ "$violations" -gt 0 ]; then
  echo "FAIL: $violations deterministic scan violation(s) in '$IMAGE'." >&2
  exit 1
fi

if [ "$SKIP_CANARY" -eq 0 ]; then
  echo "[canary] Verifying TruffleHog catches a dummy secret in a canary image..."
  mkdir -p "$WORK_DIR/canary-ctx" "$WORK_DIR/canary-scan"
  # Split dummy GitHub PAT (no stopwords like example/dummy/test) so this script
  # itself does not trip secret scanners on the repo.
  CANARY_KEY="ghp_""A9xK2mP7qR4tV8wZ1bC5dE3fG6hJ0kL9nM2p"
  cat > "$WORK_DIR/canary-ctx/Dockerfile" <<EOF
FROM busybox:1.37@sha256:a7dbc319b1438115a207e11930dc4bb3e643dcb3ec0bdd694bb36cd8fad289ec
RUN printf 'GITHUB_TOKEN=%s\n' '${CANARY_KEY}' > /canary.env
EOF
  docker build -q -t secret-canary:redtest "$WORK_DIR/canary-ctx" >/dev/null
  CANARY_CID="$(docker create secret-canary:redtest)"
  docker export "$CANARY_CID" | tar -xf - -C "$WORK_DIR/canary-scan"
  : > "$WORK_DIR/canary-exclude.txt"
  if run_trufflehog_dir "$WORK_DIR/canary-scan" "$WORK_DIR/canary-exclude.txt" >/dev/null 2>&1; then
    docker rmi -f secret-canary:redtest >/dev/null 2>&1 || true
    echo "FAIL: TruffleHog canary red test returned 0 — secret scanner is broken!" >&2
    exit 1
  fi
  docker rmi -f secret-canary:redtest >/dev/null 2>&1 || true
  echo "PASS: Canary red test caught dummy secret as expected."
fi

echo "PASS: Secret scan succeeded for '$IMAGE'."
