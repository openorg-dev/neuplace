#!/usr/bin/env bash
set -euo pipefail

# Usage: tests/ce-updater/e2e.sh [ce-image] [updater-image]
# Defaults: neuplace-ce:candidate, neuplace-ce-updater:candidate (or CE_E2E_UPDATER_IMAGE).
#
# Local run (when running outside release-ce.yml):
#   1. Build CE candidate image:
#      docker build -f docker/app/Dockerfile --target ce -t neuplace-ce:candidate .
#   2. Build updater candidate image with a temporary cosign.pub (never commit test keys):
#      tmp=$(mktemp -d) && cp docker/updater/Dockerfile docker/updater/updater.sh "$tmp/"
#      cp docker/updater/cosign.pub.example "$tmp/cosign.pub"
#      docker build -t neuplace-ce-updater:candidate "$tmp" && rm -rf "$tmp"
#   e2e.sh mounts its own ephemeral test key via COSIGN_PUBLIC_KEY (read-only) and tests the
#   exact candidate updater bytes without rebuilding docker/updater/Dockerfile.

ROOT_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
BASE_IMAGE="${1:-neuplace-ce:candidate}"
UPDATER_IMAGE="${2:-${CE_E2E_UPDATER_IMAGE:-neuplace-ce-updater:candidate}}"
REG_PORT="${CE_E2E_REG_PORT:-15000}"
MOCK_PORT="${CE_E2E_MOCK_PORT:-18090}"
APP_PORT="${CE_E2E_APP_PORT:-18081}"
PROJECT_NAME="ce-e2e-$$"
REG_CONTAINER="ce-e2e-reg-$$"
MOCK_CONTAINER="ce-e2e-mock-$$"
REGISTRY_IMAGE="registry:2@sha256:a3d8aaa63ed8681a604f1dea0aa03f100d5895b6a58ace528858a7b332415373"
NGINX_IMAGE="nginx:alpine@sha256:7fc0fb4af7bf006aeb31aea88069976060f8f0a0a86b667126742cc17f4e31ae"

WORK_DIR="$(mktemp -d "${TMPDIR:-/tmp}/ce-updater-e2e.XXXXXX")"

cleanup() {
  if [ -f "$WORK_DIR/project/docker-compose.yml" ] && [ -f "$WORK_DIR/project/.env" ]; then
    (cd "$WORK_DIR/project" && docker compose -p "$PROJECT_NAME" -f docker-compose.yml -f docker-compose.override.yml --env-file .env down -v -t 5 --remove-orphans >/dev/null 2>&1 || true)
  fi
  docker rm -f "$REG_CONTAINER" "$MOCK_CONTAINER" >/dev/null 2>&1 || true
  for tag in v99.0.0 v99.1.0 v99.1.1 v99.1.2 v99.1.3 other-arch; do
    docker rmi -f "127.0.0.1:${REG_PORT}/neuplace-ce:${tag}" >/dev/null 2>&1 || true
  done
  docker rmi -f "127.0.0.1:${REG_PORT}/neuplace-ce-updater:v99.0.0" >/dev/null 2>&1 || true
  rm -rf "$WORK_DIR"
}
trap cleanup EXIT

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

if ! docker image inspect "$BASE_IMAGE" >/dev/null 2>&1; then
  fail "Candidate CE image '$BASE_IMAGE' not found locally."
fi
if ! docker image inspect "$UPDATER_IMAGE" >/dev/null 2>&1; then
  fail "Candidate updater image '$UPDATER_IMAGE' not found locally."
fi

mkdir -p "$WORK_DIR/keys" "$WORK_DIR/mock" "$WORK_DIR/project" "$WORK_DIR/img-ctx"

# Always the cosign of the updater image: the version that installs verify with.
run_cosign() {
  docker run --rm --network host --entrypoint cosign \
    -v "$WORK_DIR/keys:/keys" -w /keys \
    -e COSIGN_PASSWORD="${COSIGN_PASSWORD:-}" \
    "$UPDATER_IMAGE" "$@"
}

echo "[setup] Generating temporary Cosign key pairs..."
export COSIGN_PASSWORD="e2e-test-password"
run_cosign generate-key-pair --output-key-prefix test-valid >/dev/null 2>&1
run_cosign generate-key-pair --output-key-prefix test-wrong >/dev/null 2>&1

echo "[setup] Starting local registry:2 on 127.0.0.1:${REG_PORT}..."
docker run -d --name "$REG_CONTAINER" -p "127.0.0.1:${REG_PORT}:5000" "$REGISTRY_IMAGE" >/dev/null
for _ in $(seq 1 20); do
  if curl -fsS "http://127.0.0.1:${REG_PORT}/v2/" >/dev/null 2>&1; then
    break
  fi
  sleep 0.5
done

push_and_get_digest() {
  local img_ref="$1"
  local push_out
  push_out="$(docker push "$img_ref" 2>&1)"
  local digest
  digest="$(printf '%s\n' "$push_out" | sed -n 's/.*digest: \(sha256:[a-f0-9]\{64\}\).*/\1/p' | tail -n 1)"
  if [ -z "$digest" ]; then
    fail "Could not extract digest from docker push '$img_ref': $push_out"
  fi
  printf '%s' "$digest"
}

# Releases are signed with --recursive: the index and the image of each architecture.
sign_with_key() {
  local key_name="$1"
  local target_ref="$2"
  run_cosign sign --key "/keys/${key_name}" --tlog-upload=false --allow-http-registry --recursive --yes "$target_ref" >/dev/null 2>&1
}

# Stand-in for the image of the other architecture in a release index. It cannot run the app,
# so a scenario only passes when Docker picks this machine's image out of the index.
HOST_ARCH="$(docker image inspect --format '{{.Architecture}}' "$BASE_IMAGE")"
case "$HOST_ARCH" in
  amd64) OTHER_ARCH="arm64" ;;
  arm64) OTHER_ARCH="amd64" ;;
  *) fail "Unsupported architecture '$HOST_ARCH'." ;;
esac
OTHER_ARCH_REF="127.0.0.1:${REG_PORT}/neuplace-ce:other-arch"
mkdir -p "$WORK_DIR/img-ctx/other-arch"
echo "stand-in" > "$WORK_DIR/img-ctx/other-arch/stand-in"
printf 'FROM scratch\nCOPY stand-in /stand-in\n' > "$WORK_DIR/img-ctx/other-arch/Dockerfile"
docker build -q --provenance=false --platform "linux/${OTHER_ARCH}" -t "$OTHER_ARCH_REF" "$WORK_DIR/img-ctx/other-arch" >/dev/null
OTHER_ARCH_DIGEST="$(push_and_get_digest "$OTHER_ARCH_REF")"

# Turns a pushed image into a two-architecture index under the same tag; prints the index digest.
make_index() {
  local version="$1" digest="$2"
  local repo="127.0.0.1:${REG_PORT}/neuplace-ce"
  local raw archs
  docker buildx imagetools create -t "${repo}:${version}" "${repo}@${digest}" "${repo}@${OTHER_ARCH_DIGEST}" >/dev/null 2>&1 \
    || fail "Could not create the index for ${version}"
  raw="$(docker buildx imagetools inspect --raw "${repo}:${version}")"
  archs="$(printf '%s' "$raw" | jq -r '[.manifests[].platform.architecture] | sort | join(",")')"
  [ "$archs" = "amd64,arm64" ] || fail "Index for ${version} has '$archs'"
  docker buildx imagetools inspect "${repo}:${version}" --format '{{json .Manifest}}' | jq -r '.digest'
}

# Push candidate updater image so install.sh / compose has a real digest-pinned updater ref
UPDATER_TAG_REF="127.0.0.1:${REG_PORT}/neuplace-ce-updater:v99.0.0"
docker tag "$UPDATER_IMAGE" "$UPDATER_TAG_REF"
UPDATER_DIGEST="$(push_and_get_digest "$UPDATER_TAG_REF")"

build_variant() {
  local version="$1"
  local mode="$2" # normal | bad_health | bad_migration
  local ctx="$WORK_DIR/img-ctx/$version"
  mkdir -p "$ctx"
  cat > "$ctx/Dockerfile" <<EOF
FROM ${BASE_IMAGE}
ENV APP_VERSION=${version}
LABEL org.opencontainers.image.version="${version}"
EOF
  if [ "$mode" = "bad_health" ]; then
    cat >> "$ctx/Dockerfile" <<'EOF'
RUN sed -i 's|location / {|location = /up { return 500; }\n    location / {|' /etc/nginx/conf.d/default.conf
EOF
  elif [ "$mode" = "bad_migration" ]; then
    cat >> "$ctx/Dockerfile" <<'EOF'
RUN printf '<?php\nuse Illuminate\Database\Migrations\Migration;\nreturn new class extends Migration {\n  public function up(): void { throw new RuntimeException("Intentional e2e migration failure"); }\n};\n' > /var/www/html/database/migrations/2099_12_31_235959_e2e_fail.php
EOF
  fi
  local ref="127.0.0.1:${REG_PORT}/neuplace-ce:${version}"
  docker build -q --provenance=false -t "$ref" "$ctx" >/dev/null
  push_and_get_digest "$ref"
}

echo "[setup] Building & pushing test CE variants (v99.0.0 .. v99.1.3) to local registry..."
# v99.0.0 stays a single image, like the releases before v0.9.5; the updates are indexes.
D_99_0_0="$(build_variant v99.0.0 normal)"
D_99_1_0="$(make_index v99.1.0 "$(build_variant v99.1.0 normal)")"
D_99_1_1="$(make_index v99.1.1 "$(build_variant v99.1.1 bad_health)")"
D_99_1_2="$(make_index v99.1.2 "$(build_variant v99.1.2 bad_migration)")"
D_99_1_3="$(make_index v99.1.3 "$(build_variant v99.1.3 normal)")"

sign_with_key "test-valid.key" "127.0.0.1:${REG_PORT}/neuplace-ce@${D_99_0_0}"
sign_with_key "test-valid.key" "127.0.0.1:${REG_PORT}/neuplace-ce@${D_99_1_0}"
sign_with_key "test-valid.key" "127.0.0.1:${REG_PORT}/neuplace-ce@${D_99_1_1}"
sign_with_key "test-valid.key" "127.0.0.1:${REG_PORT}/neuplace-ce@${D_99_1_2}"
# v99.1.3 is left unsigned first, then signed with test-wrong.key in scenario 4.

echo "[setup] Starting mock latest.json HTTP server on 127.0.0.1:${MOCK_PORT}..."
set_manifest() {
  local ver="$1"
  local dig="$2"
  jq -n --arg v "$ver" --arg d "$dig" --arg u "$UPDATER_DIGEST" \
    '{version: $v, digest: $d, updater_digest: $u, notes_url: ("https://neuplace.app/changelog/" + $v)}' \
    > "$WORK_DIR/mock/latest.json"
}
set_manifest "v99.1.0" "$D_99_1_0"
docker run -d --name "$MOCK_CONTAINER" -p "127.0.0.1:${MOCK_PORT}:80" -v "$WORK_DIR/mock:/usr/share/nginx/html:ro" "$NGINX_IMAGE" >/dev/null
for _ in $(seq 1 20); do
  if curl -fsS "http://127.0.0.1:${MOCK_PORT}/latest.json" >/dev/null 2>&1; then
    break
  fi
  sleep 0.5
done

echo "[setup] Installing CE project with install.sh and starting stack..."
cp "$ROOT_DIR/ce/install.sh" "$WORK_DIR/project/install.sh"
cp "$ROOT_DIR/docker/ce/docker-compose.yml" "$WORK_DIR/project/docker-compose.yml"
chmod +x "$WORK_DIR/project/install.sh"

(
  cd "$WORK_DIR/project"
  printf 'http://localhost:%s\n%s\ne2e-cid\ne2e-csec\nowner@example.com\n' "$APP_PORT" "$APP_PORT" \
    | ./install.sh --version-ref "v99.0.0@${D_99_0_0}" --updater-ref "v99.0.0@${UPDATER_DIGEST}" >/dev/null
)

# Set unique project name and local registry image names in .env
{
  grep -vE '^(COMPOSE_PROJECT_NAME|NEUPLACE_IMAGE|NEUPLACE_UPDATER_IMAGE)=' "$WORK_DIR/project/.env"
  echo "COMPOSE_PROJECT_NAME=${PROJECT_NAME}"
  echo "NEUPLACE_IMAGE=127.0.0.1:${REG_PORT}/neuplace-ce"
  echo "NEUPLACE_UPDATER_IMAGE=127.0.0.1:${REG_PORT}/neuplace-ce-updater"
} > "$WORK_DIR/project/.env.tmp"
cat "$WORK_DIR/project/.env.tmp" > "$WORK_DIR/project/.env"
rm -f "$WORK_DIR/project/.env.tmp"

# Test-only override for updater: host network to reach 127.0.0.1 registry + mock server, fast timers, HTTP manifest.
# Strip networks from updater in the temp compose copy so network_mode: host is valid in all Compose v2 versions.
python3 -c '
p = "'"$WORK_DIR/project/docker-compose.yml"'"
txt = open(p).read()
target = "    depends_on:\n      mysql:\n        condition: service_healthy\n    networks:\n      - internal\n\nvolumes:"
repl = "    depends_on:\n      mysql:\n        condition: service_healthy\n\nvolumes:"
assert target in txt, "updater networks block not found"
open(p, "w").write(txt.replace(target, repl, 1))
'
cat > "$WORK_DIR/project/docker-compose.override.yml" <<EOF
services:
  updater:
    network_mode: host
    volumes:
      - ${WORK_DIR}/keys/test-valid.pub:/tmp/e2e-cosign.pub:ro
    environment:
      COSIGN_PUBLIC_KEY: "/tmp/e2e-cosign.pub"
      CE_VERSION_URL: "http://127.0.0.1:${MOCK_PORT}/latest.json"
      CE_ALLOW_INSECURE_HTTP: "1"
      APP_HEALTH_URL: "http://127.0.0.1:${APP_PORT}/up"
      POLL_INTERVAL: "1"
      HEALTH_TIMEOUT: "30"
      HEALTH_POLL: "2"
      STABILITY_WINDOW: "2"
      STABILITY_POLL: "1"
EOF

dc() {
  (cd "$WORK_DIR/project" && docker compose -p "$PROJECT_NAME" -f docker-compose.yml -f docker-compose.override.yml --env-file .env "$@")
}

dc up -d --wait mysql redis migrate app worker scheduler reverb updater
curl -fsS "http://127.0.0.1:${APP_PORT}/up" >/dev/null || fail "Initial /up check failed"

wait_for_terminal_status() {
  local target_ver="$1"
  local timeout="${2:-90}"
  local elapsed=0
  while [ "$elapsed" -lt "$timeout" ]; do
    local st_json
    st_json="$(dc exec -T app cat /var/www/html/storage/app/updater-requests/status.json 2>/dev/null || true)"
    if [ -n "$st_json" ]; then
      local state tv
      state="$(printf '%s' "$st_json" | jq -r '.state // empty' 2>/dev/null || true)"
      tv="$(printf '%s' "$st_json" | jq -r '.target_version // empty' 2>/dev/null || true)"
      case "$state" in
        succeeded|rolled_back|failed|rejected)
          if [ -z "$target_ver" ] || [ "$tv" = "$target_ver" ] || [ "$state" = "rejected" ]; then
            printf '%s' "$st_json"
            return 0
          fi
          ;;
      esac
    fi
    sleep 1
    elapsed=$((elapsed + 1))
  done
  fail "Timed out waiting for updater terminal status (target=$target_ver)"
}

trigger_request() {
  local req_str="$1"
  dc exec -T app sh -c "rm -f /var/www/html/storage/app/updater-requests/status.json && printf '%s\n' \"\$1\" > /var/www/html/storage/app/updater-requests/.request.tmp && mv -f /var/www/html/storage/app/updater-requests/.request.tmp /var/www/html/storage/app/updater-requests/request" -- "$req_str"
}

echo "[1/5] Happy path: v99.0.0 -> v99.1.0..."
dc exec -T app php artisan tinker --execute="
\\App\\Models\\User::firstOrCreate(['email' => 'e2e-sentinel@example.com'], ['name' => 'E2E Sentinel', 'password' => bcrypt('secret123'), 'email_verified_at' => now()]);
" >/dev/null
env_inode_before="$(stat -c '%i' "$WORK_DIR/project/.env" 2>/dev/null || stat -f '%i' "$WORK_DIR/project/.env")"
updater_cid_before="$(dc ps -q updater)"

set_manifest "v99.1.0" "$D_99_1_0"
trigger_request 'v99.1.0'
st1="$(wait_for_terminal_status "v99.1.0" 120)"
assert_eq "succeeded" "$(printf '%s' "$st1" | jq -r '.state')" "Scenario 1 state (status=$st1)"
env_inode_after="$(stat -c '%i' "$WORK_DIR/project/.env" 2>/dev/null || stat -f '%i' "$WORK_DIR/project/.env")"
assert_eq "$env_inode_before" "$env_inode_after" ".env inode must be preserved"
assert_eq "v99.1.0@${D_99_1_0}" "$(grep '^NEUPLACE_VERSION=' "$WORK_DIR/project/.env" | cut -d= -f2-)" ".env updated to v99.1.0"
assert_eq "$updater_cid_before" "$(dc ps -q updater)" "updater container ID must not change"
assert_eq "$HOST_ARCH" "$(docker image inspect --format '{{.Architecture}}' "$(docker inspect --format '{{.Image}}' "$(dc ps -q app)")")" "running image architecture"
assert_eq "v99.1.0" "$(dc exec -T app php artisan tinker --execute="echo config('app.version');" | tr -d '\r\n')" "running APP_VERSION"
sentinel_ok="$(dc exec -T app php artisan tinker --execute="echo \\App\\Models\\User::where('email', 'e2e-sentinel@example.com')->exists() ? 'OK' : 'FAIL';" | tr -d '\r\n')"
assert_eq "OK" "$sentinel_ok" "MySQL sentinel preserved"
backup_file_1="$(printf '%s' "$st1" | jq -r '.backup_file')"
[ -n "$backup_file_1" ] && [ "$backup_file_1" != "null" ] || fail "backup_file missing in status.json"
dc exec -T updater sh -c "test -s /backups/${backup_file_1} && [ \$(stat -c '%a' /backups/${backup_file_1}) = '600' ]" || fail "Backup file missing or not chmod 600"

echo "[2/5] Healthcheck failure -> rollback (v99.1.1)..."
app_img_before="$(docker inspect --format '{{.Image}}' "$(dc ps -q app)")"
set_manifest "v99.1.1" "$D_99_1_1"
trigger_request 'v99.1.1'
st2="$(wait_for_terminal_status "v99.1.1" 240)"
assert_eq "rolled_back" "$(printf '%s' "$st2" | jq -r '.state')" "Scenario 2 state (status=$st2)"
assert_contains "$(printf '%s' "$st2" | jq -r '.message')" "Database migrations are not rolled back automatically" "Scenario 2 rollback message"
assert_eq "v99.1.0@${D_99_1_0}" "$(grep '^NEUPLACE_VERSION=' "$WORK_DIR/project/.env" | cut -d= -f2-)" ".env reverted to v99.1.0"
assert_eq "$app_img_before" "$(docker inspect --format '{{.Image}}' "$(dc ps -q app)")" "app image ID restored"
curl -fsS "http://127.0.0.1:${APP_PORT}/up" >/dev/null || fail "/up failed after rollback"

echo "[3/5] Broken migration -> failed + real MySQL backup restore (v99.1.2)..."
set_manifest "v99.1.2" "$D_99_1_2"
trigger_request 'v99.1.2'
st3="$(wait_for_terminal_status "v99.1.2" 120)"
assert_eq "failed" "$(printf '%s' "$st3" | jq -r '.state')" "Scenario 3 state (status=$st3)"
assert_contains "$(printf '%s' "$st3" | jq -r '.message')" "partial DDL" "Scenario 3 partial DDL warning"
assert_eq "v99.1.0@${D_99_1_0}" "$(grep '^NEUPLACE_VERSION=' "$WORK_DIR/project/.env" | cut -d= -f2-)" ".env reverted after migration failure"
backup_file_3="$(printf '%s' "$st3" | jq -r '.backup_file')"
dc exec -T mysql sh -c "gunzip -c /backups/${backup_file_3} | MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\" mysql -u root \"\$MYSQL_DATABASE\""
sentinel_restored="$(dc exec -T app php artisan tinker --execute="echo \\App\\Models\\User::where('email', 'e2e-sentinel@example.com')->exists() ? 'OK' : 'FAIL';" | tr -d '\r\n')"
assert_eq "OK" "$sentinel_restored" "MySQL sentinel intact after backup restore"

echo "[4/5] Cosign rejection (unsigned and wrong key for v99.1.3)..."
backups_before="$(dc exec -T updater sh -c 'ls -1 /backups | wc -l' | tr -d '[:space:]')"
set_manifest "v99.1.3" "$D_99_1_3"
trigger_request 'v99.1.3'
st4a="$(wait_for_terminal_status "v99.1.3" 60)"
assert_eq "rejected" "$(printf '%s' "$st4a" | jq -r '.state')" "Unsigned image must be rejected (status=$st4a)"

sign_with_key "test-wrong.key" "127.0.0.1:${REG_PORT}/neuplace-ce@${D_99_1_3}"
trigger_request 'v99.1.3'
st4b="$(wait_for_terminal_status "v99.1.3" 60)"
assert_eq "rejected" "$(printf '%s' "$st4b" | jq -r '.state')" "Wrong-key image must be rejected (status=$st4b)"
backups_after="$(dc exec -T updater sh -c 'ls -1 /backups | wc -l' | tr -d '[:space:]')"
assert_eq "$backups_before" "$backups_after" "Rejected updates must not create backups"

echo "[5/5] Downgrade, same-version, malformed request, and compose isolation checks..."
set_manifest "v99.0.0" "$D_99_0_0"
trigger_request 'v99.0.0'
st5a="$(wait_for_terminal_status "v99.0.0" 60)"
assert_eq "rejected" "$(printf '%s' "$st5a" | jq -r '.state')" "Downgrade must be rejected (status=$st5a)"

set_manifest "v99.1.0" "$D_99_1_0"
trigger_request 'v99.1.0'
st5_same="$(wait_for_terminal_status "v99.1.0" 60)"
assert_eq "rejected" "$(printf '%s' "$st5_same" | jq -r '.state')" "Same-version update must be rejected (status=$st5_same)"

trigger_request 'latest'
st5b="$(wait_for_terminal_status "" 60)"
assert_eq "rejected" "$(printf '%s' "$st5b" | jq -r '.state')" "Non-semver request must be rejected (status=$st5b)"

trigger_request $'v99.1.0\nline2'
st5_multi="$(wait_for_terminal_status "" 60)"
assert_eq "rejected" "$(printf '%s' "$st5_multi" | jq -r '.state')" "Multiline request must be rejected (status=$st5_multi)"

trigger_request '; id'
st5_inj="$(wait_for_terminal_status "" 60)"
assert_eq "rejected" "$(printf '%s' "$st5_inj" | jq -r '.state')" "Command injection request must be rejected (status=$st5_inj)"

trigger_request 'v99.1.0-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'
st5_long="$(wait_for_terminal_status "" 60)"
assert_eq "rejected" "$(printf '%s' "$st5_long" | jq -r '.state')" "Oversized (>64B) request must be rejected (status=$st5_long)"

updater_bindings="$(docker inspect --format '{{json .HostConfig.PortBindings}}' "$(dc ps -q updater)")"
if [ "$updater_bindings" != "{}" ] && [ "$updater_bindings" != "null" ]; then
  fail "updater must not publish any ports (got '$updater_bindings')"
fi
for svc in app worker scheduler reverb; do
  cid="$(dc ps -q "$svc")"
  if docker inspect --format '{{json .Mounts}}' "$cid" | grep -q 'docker.sock'; then
    fail "Service '$svc' must not mount docker.sock"
  fi
done

echo "ALL_UPDATER_E2E_SCENARIOS_PASSED"
