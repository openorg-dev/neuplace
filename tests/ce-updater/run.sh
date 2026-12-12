#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
UPDATER_SCRIPT="$ROOT_DIR/docker/updater/updater.sh"
INSTALL_SCRIPT="$ROOT_DIR/ce/install.sh"
COMPOSE_FILE="$ROOT_DIR/docker/ce/docker-compose.yml"

WORK_DIR="$(mktemp -d "${TMPDIR:-/tmp}/ce-updater-test.XXXXXX")"
trap 'rm -rf "$WORK_DIR"' EXIT

fail() {
  echo "FAIL: $*" >&2
  exit 1
}

assert_eq() {
  local expected="$1" actual="$2" msg="$3"
  if [ "$expected" != "$actual" ]; then
    fail "$msg (expected='$expected', actual='$actual')"
  fi
}

assert_contains() {
  local haystack="$1" needle="$2" msg="$3"
  if [[ "$haystack" != *"$needle"* ]]; then
    fail "$msg (missing '$needle' in '$haystack')"
  fi
}

setup_case() {
  local name="$1"
  local case_dir="$WORK_DIR/$name"
  mkdir -p "$case_dir/bin" "$case_dir/req" "$case_dir/backups" "$case_dir/project" "$case_dir/state"

  cat > "$case_dir/project/.env" <<'EOF'
COMPOSE_PROJECT_NAME=neuplace-ce
NEUPLACE_VERSION=v0.6.3@sha256:1111111111111111111111111111111111111111111111111111111111111111
DB_PASSWORD=dbsecret
DB_ROOT_PASSWORD=rootsecret
EOF
  chmod 600 "$case_dir/project/.env"
  touch "$case_dir/project/docker-compose.yml"
  echo "pub" > "$case_dir/cosign.pub"
  echo "img-v0.6.3" > "$case_dir/state/running_image"

  # Stub docker
  cat > "$case_dir/bin/docker" <<'STUB'
#!/usr/bin/env bash
set -euo pipefail
STATE_DIR="${STUB_STATE_DIR:?}"
echo "docker $*" >> "$STATE_DIR/calls.log"

case "${1:-}" in
  pull)
    if [ "${STUB_PULL_FAIL:-0}" = "1" ]; then
      exit 1
    fi
    exit 0
    ;;
  inspect)
    fmt="$3"
    case "$fmt" in
      '{{.Image}}')
        cat "$STATE_DIR/running_image"
        ;;
      '{{.State.Status}}')
        echo "running"
        ;;
      *'Health'*)
        echo "${STUB_HEALTH_STATUS:-healthy}"
        ;;
      '{{.RestartCount}}')
        if [ "${STUB_RESTART_BUMP:-0}" = "1" ] && [ -f "$STATE_DIR/restarted_once" ]; then
          echo "1"
        else
          touch "$STATE_DIR/restarted_once"
          echo "0"
        fi
        ;;
    esac
    exit 0
    ;;
  compose)
    # Strip leading -p / -f / --env-file pairs
    shift
    while [ "$#" -gt 0 ]; do
      case "$1" in
        -p|-f|--env-file) shift 2 ;;
        *) break ;;
      esac
    done
    sub="${1:-}"
    shift || true
    case "$sub" in
      ps)
        echo "cid-${2:-app}"
        ;;
      exec)
        if [ "${STUB_BACKUP_FAIL:-0}" = "1" ]; then
          exit 1
        fi
        echo "-- SQL DUMP DATA --"
        ;;
      run)
        if [ "${STUB_MIGRATE_FAIL:-0}" = "1" ]; then
          exit 1
        fi
        ;;
      up)
        ver="$(grep -E '^NEUPLACE_VERSION=' "$UPDATER_ENV_FILE" | cut -d= -f2-)"
        echo "img-${ver%%@*}" > "$STATE_DIR/running_image"
        ;;
    esac
    exit 0
    ;;
esac
STUB
  chmod +x "$case_dir/bin/docker"

  # Stub cosign
  cat > "$case_dir/bin/cosign" <<'STUB'
#!/usr/bin/env bash
echo "cosign $*" >> "$STUB_STATE_DIR/calls.log"
if [ "${STUB_COSIGN_FAIL:-0}" = "1" ]; then
  exit 1
fi
exit 0
STUB
  chmod +x "$case_dir/bin/cosign"

  # Stub curl
  cat > "$case_dir/bin/curl" <<'STUB'
#!/usr/bin/env bash
url="${!#}"
echo "curl $url" >> "$STUB_STATE_DIR/calls.log"
if [[ "$url" == *"/latest.json" ]]; then
  cat "$STUB_STATE_DIR/manifest.json"
  exit 0
fi
if [ "${STUB_HTTP_UP_FAIL:-0}" = "1" ]; then
  exit 22
fi
echo "OK"
exit 0
STUB
  chmod +x "$case_dir/bin/curl"

  cat > "$case_dir/state/manifest.json" <<'EOF'
{"version":"v0.7.0","digest":"sha256:2222222222222222222222222222222222222222222222222222222222222222","notes_url":"https://neuplace.app/changelog/v0.7.0"}
EOF

  echo "$case_dir"
}

run_updater_case() {
  local case_dir="$1"
  PATH="$case_dir/bin:$PATH" \
  STUB_STATE_DIR="$case_dir/state" \
  UPDATER_REQUEST_DIR="$case_dir/req" \
  UPDATER_BACKUP_DIR="$case_dir/backups" \
  UPDATER_PROJECT_DIR="$case_dir/project" \
  UPDATER_ENV_FILE="$case_dir/project/.env" \
  UPDATER_COMPOSE_FILE="$case_dir/project/docker-compose.yml" \
  COSIGN_PUBLIC_KEY="$case_dir/cosign.pub" \
  HEALTH_TIMEOUT=2 \
  HEALTH_POLL=1 \
  STABILITY_WINDOW=1 \
  STABILITY_POLL=1 \
  bash "$UPDATER_SCRIPT" --once
}

echo "[1/6] Happy path..."
c1="$(setup_case happy)"
env_inode_before="$(stat -c '%i' "$c1/project/.env" 2>/dev/null || stat -f '%i' "$c1/project/.env")"
printf 'v0.7.0\n' > "$c1/req/request"
run_updater_case "$c1"
env_inode_after="$(stat -c '%i' "$c1/project/.env" 2>/dev/null || stat -f '%i' "$c1/project/.env")"
assert_eq "$env_inode_before" "$env_inode_after" ".env inode should be preserved by in-place write"
assert_eq "succeeded" "$(jq -r '.state' "$c1/req/status.json")" "happy state"
assert_eq "v0.7.0@sha256:2222222222222222222222222222222222222222222222222222222222222222" "$(grep '^NEUPLACE_VERSION=' "$c1/project/.env" | cut -d= -f2-)" ".env digest pin"
[ ! -e "$c1/req/request" ] || fail "request should be removed"
[ "$(find "$c1/backups" -name 'pre-update-v0.6.3-to-v0.7.0-*.sql.gz' | wc -l | tr -d ' ')" = "1" ] || fail "backup missing"
assert_contains "$(cat "$c1/state/calls.log")" "up -d --no-deps --pull never app worker scheduler reverb" "up -d flags"
assert_contains "$(cat "$c1/state/calls.log")" "run --rm --no-deps migrate" "migrate --no-deps"
assert_contains "$(cat "$c1/state/calls.log")" "cosign verify" "cosign verify called"
assert_contains "$(cat "$c1/state/calls.log")" "ghcr.io/openorg-dev/neuplace-ce@sha256:2222222222222222222222222222222222222222222222222222222222222222" "default CE_IMAGE used in cosign/pull"
assert_contains "$(cat "$c1/state/calls.log")" "docker pull ghcr.io/openorg-dev/neuplace-ce@sha256:2222222222222222222222222222222222222222222222222222222222222222" "docker pull uses openorg-dev CE_IMAGE"
if grep -q "up .*updater" "$c1/state/calls.log"; then fail "updater must never restart itself"; fi

echo "[2/6] Healthcheck failure -> rollback..."
c2="$(setup_case health_rollback)"
printf 'v0.7.0\n' > "$c2/req/request"
STUB_HTTP_UP_FAIL=1 STUB_HEALTH_STATUS=unhealthy run_updater_case "$c2"
assert_eq "rolled_back" "$(jq -r '.state' "$c2/req/status.json")" "rollback state"
assert_eq "v0.6.3@sha256:1111111111111111111111111111111111111111111111111111111111111111" "$(grep '^NEUPLACE_VERSION=' "$c2/project/.env" | cut -d= -f2-)" ".env reverted"
assert_contains "$(jq -r '.message' "$c2/req/status.json")" "Database migrations are not rolled back automatically" "rollback message"
assert_eq "img-v0.6.3" "$(cat "$c2/state/running_image")" "running image restored"

echo "[3/6] Migration failure -> failed without up -d..."
c3="$(setup_case migrate_fail)"
printf 'v0.7.0\n' > "$c3/req/request"
STUB_MIGRATE_FAIL=1 run_updater_case "$c3"
assert_eq "failed" "$(jq -r '.state' "$c3/req/status.json")" "migrate fail state must be failed"
assert_eq "v0.6.3@sha256:1111111111111111111111111111111111111111111111111111111111111111" "$(grep '^NEUPLACE_VERSION=' "$c3/project/.env" | cut -d= -f2-)" ".env reverted on migrate failure"
assert_contains "$(jq -r '.message' "$c3/req/status.json")" "partial DDL" "partial DDL warning"
if grep -q "compose.* up " "$c3/state/calls.log"; then fail "up must NOT run after migrate failure"; fi

echo "[4/6] Cosign signature rejection..."
c4="$(setup_case cosign_reject)"
printf 'v0.7.0\n' > "$c4/req/request"
STUB_COSIGN_FAIL=1 run_updater_case "$c4"
assert_eq "rejected" "$(jq -r '.state' "$c4/req/status.json")" "cosign rejected"
if grep -qE 'docker (pull|compose.*exec)' "$c4/state/calls.log"; then fail "must not pull or backup when signature fails"; fi

echo "[5/6] Downgrade / same-version rejection..."
c5="$(setup_case downgrade)"
sed 's/^NEUPLACE_VERSION=.*/NEUPLACE_VERSION=v0.7.0@sha256:2222222222222222222222222222222222222222222222222222222222222222/' "$c5/project/.env" > "$c5/project/.env.tmp"
cat "$c5/project/.env.tmp" > "$c5/project/.env"
rm -f "$c5/project/.env.tmp"
printf 'v0.7.0\n' > "$c5/req/request"
run_updater_case "$c5"
assert_eq "rejected" "$(jq -r '.state' "$c5/req/status.json")" "same-version rejected"
if grep -q 'docker pull' "$c5/state/calls.log"; then fail "must not pull on same-version/downgrade"; fi

echo "[6/6] Malformed requests, non-digest .env, compose surface, and install.sh..."
c6="$(setup_case malformed)"
for bad in $'v0.7.0\nline2' 'latest' 'evil/img:v0.7.0' 'v0.7.0;id' 'v0.9.9'; do
  printf '%s\n' "$bad" > "$c6/req/request"
  run_updater_case "$c6"
  assert_eq "rejected" "$(jq -r '.state' "$c6/req/status.json")" "bad request '$bad'"
  [ ! -e "$c6/req/request" ] || fail "bad request not removed"
done

# Non-digest .env rejection
sed 's/^NEUPLACE_VERSION=.*/NEUPLACE_VERSION=latest/' "$c6/project/.env" > "$c6/project/.env.tmp"
cat "$c6/project/.env.tmp" > "$c6/project/.env"
rm -f "$c6/project/.env.tmp"
printf 'v0.7.0\n' > "$c6/req/request"
run_updater_case "$c6"
assert_eq "rejected" "$(jq -r '.state' "$c6/req/status.json")" "non-digest .env must be rejected"

# Compose guards check
grep -q 'NEUPLACE_VERSION:?NEUPLACE_VERSION is required' "$COMPOSE_FILE" || fail "compose must require NEUPLACE_VERSION"
grep -q 'NEUPLACE_UPDATER_VERSION:?NEUPLACE_UPDATER_VERSION is required' "$COMPOSE_FILE" || fail "compose must require NEUPLACE_UPDATER_VERSION"
grep -q 'ghcr.io/openorg-dev/neuplace-ce' "$COMPOSE_FILE" || fail "compose must reference ghcr.io/openorg-dev/neuplace-ce"
grep -q 'ghcr.io/openorg-dev/neuplace-ce-updater' "$COMPOSE_FILE" || fail "compose must reference ghcr.io/openorg-dev/neuplace-ce-updater"
if grep -oE 'ghcr\.io/[A-Za-z0-9_.-]+' "$COMPOSE_FILE" | grep -vqx 'ghcr.io/openorg-dev'; then
  fail "compose must only reference ghcr.io/openorg-dev images"
fi
if awk '/^  updater:/,/^volumes:/' "$COMPOSE_FILE" | grep -qE 'env_file:|ports:'; then
  fail "updater service must not use env_file or ports"
fi

# Interrupted update: a leftover .request.processing is never re-run.
ci="$(setup_case interrupted)"
printf 'v0.7.0\n' > "$ci/req/.request.processing"
run_updater_case "$ci"
assert_eq "failed" "$(jq -r '.state' "$ci/req/status.json")" "interrupted state"
[ ! -e "$ci/req/.request.processing" ] || fail "processing marker should be cleared"
[ "$(find "$ci/backups" -name '*.sql.gz' | wc -l | tr -d ' ')" = "0" ] || fail "interrupted request must not re-run backup"
if [ -f "$ci/state/calls.log" ] && grep -q "migrate" "$ci/state/calls.log"; then fail "interrupted request must not re-run migrate"; fi

# install.sh check (--version-ref + failing manifest abort)
inst_dir="$WORK_DIR/install_test"
mkdir -p "$inst_dir"
if (cd "$inst_dir" && printf 'http://localhost:8080\n8080\ncid\ncsec\nowner@example.com\n' | CE_VERSION_URL="http://127.0.0.1:9/bad" "$INSTALL_SCRIPT" >/dev/null 2>&1); then
  fail "install.sh must abort when manifest cannot be fetched"
fi
[ ! -e "$inst_dir/.env" ] || fail "install.sh must not write .env on manifest failure"

ref="v0.7.0@sha256:3333333333333333333333333333333333333333333333333333333333333333"
updater_ref="v0.7.0@sha256:4444444444444444444444444444444444444444444444444444444444444444"
if (cd "$inst_dir" && printf 'http://localhost:8080\n8080\ncid\ncsec\nowner@example.com\n' | "$INSTALL_SCRIPT" --version-ref "$ref" >/dev/null 2>&1); then
  fail "install.sh must reject --version-ref without --updater-ref"
fi
(cd "$inst_dir" && printf 'http://localhost:8080\n8080\ncid\ncsec\nowner@example.com\n' | "$INSTALL_SCRIPT" --version-ref "$ref" --updater-ref "$updater_ref" >/dev/null)
assert_eq "$ref" "$(grep '^NEUPLACE_VERSION=' "$inst_dir/.env" | cut -d= -f2-)" "install.sh --version-ref"
assert_eq "$updater_ref" "$(grep '^NEUPLACE_UPDATER_VERSION=' "$inst_dir/.env" | cut -d= -f2-)" "install.sh --updater-ref"
if grep -q '^GEMINI_API_KEY=' "$inst_dir/.env"; then
  fail "install.sh must not write a GEMINI_API_KEY line to .env"
fi

echo "ALL_UPDATER_SCENARIOS_PASSED"
