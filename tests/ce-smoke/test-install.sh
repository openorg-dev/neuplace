#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
INSTALL_SH="$ROOT_DIR/ce/install.sh"
WORK_DIR="$(mktemp -d "${TMPDIR:-/tmp}/ce-install-test.XXXXXX")"
trap 'rm -rf "$WORK_DIR"' EXIT

ZERO_SHA="0000000000000000000000000000000000000000000000000000000000000000"
REF="v0.7.1@sha256:${ZERO_SHA}"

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

env_val() {
  local file="$1" key="$2"
  grep "^${key}=" "$file" | cut -d= -f2-
}

run_case() {
  local name="$1" url_in="$2" port_in="$3"
  local dir="$WORK_DIR/$name"
  mkdir -p "$dir"
  (
    cd "$dir"
    printf '%s\n%s\ncid\ncsec\nowner@example.com\n' "$url_in" "$port_in" \
      | "$INSTALL_SH" --version-ref "$REF" --updater-ref "$REF" >/dev/null 2>&1
  )
}

# (a) Defaults -> APP_URL=http://localhost:8080, GOOGLE_LOGIN_REDIRECT_URI, REVERB_PORT=8080
run_case "defaults" "" ""
f="$WORK_DIR/defaults/.env"
assert_eq "http://localhost:8080" "$(env_val "$f" APP_URL)" "(a) APP_URL"
assert_eq "8080" "$(env_val "$f" APP_PORT)" "(a) APP_PORT"
assert_eq "http://localhost:8080/auth/google/callback" "$(env_val "$f" GOOGLE_LOGIN_REDIRECT_URI)" "(a) GOOGLE_LOGIN_REDIRECT_URI"
assert_eq "localhost" "$(env_val "$f" REVERB_HOST)" "(a) REVERB_HOST"
assert_eq "8080" "$(env_val "$f" REVERB_PORT)" "(a) REVERB_PORT"
assert_eq "http" "$(env_val "$f" REVERB_SCHEME)" "(a) REVERB_SCHEME"
if grep -q '^GEMINI_API_KEY=' "$f"; then
  fail "(a) .env must not contain a GEMINI_API_KEY line"
fi

# (b) http://localhost + 8282 -> :8282 everywhere
run_case "localhost-8282" "http://localhost" "8282"
f="$WORK_DIR/localhost-8282/.env"
assert_eq "http://localhost:8282" "$(env_val "$f" APP_URL)" "(b) APP_URL"
assert_eq "8282" "$(env_val "$f" APP_PORT)" "(b) APP_PORT"
assert_eq "http://localhost:8282/auth/google/callback" "$(env_val "$f" GOOGLE_LOGIN_REDIRECT_URI)" "(b) GOOGLE_LOGIN_REDIRECT_URI"
assert_eq "localhost" "$(env_val "$f" REVERB_HOST)" "(b) REVERB_HOST"
assert_eq "8282" "$(env_val "$f" REVERB_PORT)" "(b) REVERB_PORT"
assert_eq "http" "$(env_val "$f" REVERB_SCHEME)" "(b) REVERB_SCHEME"

# (c) http://localhost:9000 + 8282 -> install.sh exits non-zero, no .env
if run_case "mismatch" "http://localhost:9000" "8282"; then
  fail "(c) mismatched localhost port and APP_PORT must exit non-zero"
fi
if [ -e "$WORK_DIR/mismatch/.env" ]; then
  fail "(c) .env must not be created on port mismatch"
fi

# (d) https://neuplace.example.com + 8080 -> APP_URL without port, REVERB_PORT=443
run_case "https-domain" "https://neuplace.example.com" "8080"
f="$WORK_DIR/https-domain/.env"
assert_eq "https://neuplace.example.com" "$(env_val "$f" APP_URL)" "(d) APP_URL"
assert_eq "8080" "$(env_val "$f" APP_PORT)" "(d) APP_PORT"
assert_eq "https://neuplace.example.com/auth/google/callback" "$(env_val "$f" GOOGLE_LOGIN_REDIRECT_URI)" "(d) GOOGLE_LOGIN_REDIRECT_URI"
assert_eq "neuplace.example.com" "$(env_val "$f" REVERB_HOST)" "(d) REVERB_HOST"
assert_eq "443" "$(env_val "$f" REVERB_PORT)" "(d) REVERB_PORT"
assert_eq "https" "$(env_val "$f" REVERB_SCHEME)" "(d) REVERB_SCHEME"
if grep -q '^GEMINI_API_KEY=' "$f"; then
  fail "(d) .env must not contain a GEMINI_API_KEY line"
fi

echo "ALL_INSTALL_SH_TESTS_PASSED"
