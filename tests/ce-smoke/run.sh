#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
IMAGE="${1:-neuplace-ce:candidate}"
TARGET_TAG="${2:-$(docker inspect --format '{{index .Config.Labels "org.opencontainers.image.version"}}' "$IMAGE" 2>/dev/null || echo "v0.7.0")}"
if [ -z "$TARGET_TAG" ] || [ "$TARGET_TAG" = "dev" ]; then
  TARGET_TAG="v0.7.0"
fi

SMOKE_PORT="${CE_SMOKE_PORT:-18080}"
PROJECT_NAME="ce-smoke-$$"
WORK_DIR="$(mktemp -d "${TMPDIR:-/tmp}/ce-smoke.XXXXXX")"

cleanup() {
  if [ -f "$WORK_DIR/docker-compose.yml" ] && [ -f "$WORK_DIR/.env" ]; then
    (cd "$WORK_DIR" && docker compose -p "$PROJECT_NAME" -f docker-compose.yml -f docker-compose.override.yml --env-file .env down -v -t 5 --remove-orphans >/dev/null 2>&1 || true)
  fi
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

if ! docker image inspect "$IMAGE" >/dev/null 2>&1; then
  fail "Candidate image '$IMAGE' not found locally."
fi

cp "$ROOT_DIR/ce/install.sh" "$WORK_DIR/install.sh"
cp "$ROOT_DIR/docker/ce/docker-compose.yml" "$WORK_DIR/docker-compose.yml"
chmod +x "$WORK_DIR/install.sh"

cat > "$WORK_DIR/docker-compose.override.yml" <<EOF
services:
  migrate:
    image: ${IMAGE}
  app:
    image: ${IMAGE}
  worker:
    image: ${IMAGE}
  scheduler:
    image: ${IMAGE}
  reverb:
    image: ${IMAGE}
EOF

dc() {
  (cd "$WORK_DIR" && docker compose -p "$PROJECT_NAME" -f docker-compose.yml -f docker-compose.override.yml --env-file .env "$@")
}

echo "[1/9] Testing install.sh and .env security..."
"$ROOT_DIR/tests/ce-smoke/test-install.sh"
ZERO_SHA="0000000000000000000000000000000000000000000000000000000000000000"
REF="${TARGET_TAG}@sha256:${ZERO_SHA}"
(
  cd "$WORK_DIR"
  printf 'http://localhost\n%s\nsmoke-client-id\nsmoke-client-secret\nowner@example.com\n\n' "$SMOKE_PORT" \
    | ./install.sh --version-ref "$REF" --updater-ref "$REF" >/dev/null
)

# Force unique compose project name in .env for isolated smoke run
sed "s/^COMPOSE_PROJECT_NAME=.*/COMPOSE_PROJECT_NAME=${PROJECT_NAME}/" "$WORK_DIR/.env" > "$WORK_DIR/.env.tmp"
cat "$WORK_DIR/.env.tmp" > "$WORK_DIR/.env"
rm -f "$WORK_DIR/.env.tmp"

env_mode="$(stat -c '%a' "$WORK_DIR/.env" 2>/dev/null || stat -f '%Lp' "$WORK_DIR/.env")"
assert_eq "600" "$env_mode" ".env permissions must be 600"

APP_KEY_VAL="$(grep '^APP_KEY=' "$WORK_DIR/.env" | cut -d= -f2-)"
GOOGLE_TOKEN_KEY_VAL="$(grep '^GOOGLE_TOKEN_KEY=' "$WORK_DIR/.env" | cut -d= -f2-)"
[[ "$APP_KEY_VAL" == base64:* ]] || fail "APP_KEY must start with base64:"
[[ "$GOOGLE_TOKEN_KEY_VAL" == base64:* ]] || fail "GOOGLE_TOKEN_KEY must start with base64:"
[ "$APP_KEY_VAL" != "$GOOGLE_TOKEN_KEY_VAL" ] || fail "APP_KEY and GOOGLE_TOKEN_KEY must differ"

app_key_len="$(printf '%s' "${APP_KEY_VAL#base64:}" | base64 -d | wc -c | tr -d '[:space:]')"
gtok_len="$(printf '%s' "${GOOGLE_TOKEN_KEY_VAL#base64:}" | base64 -d | wc -c | tr -d '[:space:]')"
assert_eq "32" "$app_key_len" "APP_KEY decoded length"
assert_eq "32" "$gtok_len" "GOOGLE_TOKEN_KEY decoded length"
assert_eq "$REF" "$(grep '^NEUPLACE_VERSION=' "$WORK_DIR/.env" | cut -d= -f2-)" "NEUPLACE_VERSION"
assert_eq "$REF" "$(grep '^NEUPLACE_UPDATER_VERSION=' "$WORK_DIR/.env" | cut -d= -f2-)" "NEUPLACE_UPDATER_VERSION"

env_hash_before="$(shasum -a 256 "$WORK_DIR/.env" | awk '{print $1}')"
if (
  cd "$WORK_DIR"
  printf 'http://localhost:%s\n%s\ncid\ncsec\nowner@example.com\n\n' "$SMOKE_PORT" "$SMOKE_PORT" \
    | ./install.sh --version-ref "$REF" --updater-ref "$REF" >/dev/null 2>&1
); then
  fail "Second run of install.sh must exit non-zero"
fi
env_hash_after="$(shasum -a 256 "$WORK_DIR/.env" | awk '{print $1}')"
assert_eq "$env_hash_before" "$env_hash_after" "Second run of install.sh must not modify .env"

echo "[2/9] Starting CE stack (compose up -d --wait, migrate, /up, APP_VERSION)..."
# Dependency images come from Docker Hub; only the CE candidate must stay local.
dc pull -q mysql redis
dc up -d --wait --pull never mysql redis migrate app worker scheduler reverb
curl -fsS "http://127.0.0.1:${SMOKE_PORT}/up" >/dev/null || fail "/up did not return HTTP 200"
actual_version="$(dc exec -T app php artisan tinker --execute="echo config('app.version');" | tr -d '\r\n')"
assert_eq "$TARGET_TAG" "$actual_version" "config('app.version') must match TARGET_TAG"

echo "[3/9] Verifying MySQL and Redis host port isolation..."
mysql_bindings="$(docker inspect --format '{{json .HostConfig.PortBindings}}' "$(dc ps -q mysql)")"
if [ "$mysql_bindings" != "{}" ] && [ "$mysql_bindings" != "null" ]; then
  fail "mysql 3306 must not be published (got '$mysql_bindings')"
fi
redis_bindings="$(docker inspect --format '{{json .HostConfig.PortBindings}}' "$(dc ps -q redis)")"
if [ "$redis_bindings" != "{}" ] && [ "$redis_bindings" != "null" ]; then
  fail "redis 6379 must not be published (got '$redis_bindings')"
fi

echo "[4/9] Testing GoogleTokenEncrypter encrypt/decrypt..."
enc_out="$(dc exec -T app php artisan tinker --execute="
\$e = app(\\App\\Services\\Encryption\\GoogleTokenEncrypter::class);
\$c = \$e->encrypt('smoke-refresh-token');
echo \$e->decrypt(\$c) === 'smoke-refresh-token' ? 'OK' : 'FAIL';
" | tr -d '\r\n')"
assert_eq "OK" "$enc_out" "GoogleTokenEncrypter round-trip"

echo "[5/9] Testing Horizon queues (rss-sync & icons) without network + storage-public..."
before_completed="$(dc exec -T app php artisan tinker --execute="echo app(\\Laravel\\Horizon\\Contracts\\JobRepository::class)->countCompleted();" | tr -d '\r\n')"
dc exec -T app php artisan tinker --execute="
\\Illuminate\\Support\\Facades\\Artisan::queue('view:clear')->onQueue('rss-sync');
\\Illuminate\\Support\\Facades\\Artisan::queue('view:clear')->onQueue('icons');
echo 'DISPATCHED';
"

queue_ok=0
for _ in $(seq 1 30); do
  q_res="$(dc exec -T app php artisan tinker --execute="
\$done = app(\\Laravel\\Horizon\\Contracts\\JobRepository::class)->countCompleted();
\$rss = \\Illuminate\\Support\\Facades\\Queue::size('rss-sync');
\$icons = \\Illuminate\\Support\\Facades\\Queue::size('icons');
echo (\$done >= ((int) '${before_completed}') + 2 && \$rss === 0 && \$icons === 0) ? 'OK' : 'WAIT';
" | tr -d '\r\n')"
  if [ "$q_res" = "OK" ]; then
    queue_ok=1
    break
  fi
  sleep 1
done
if [ "$queue_ok" != "1" ]; then
  dc logs --tail=40 worker >&2 || true
  fail "Horizon did not process rss-sync and icons verification jobs within 30s"
fi

dc exec -T worker sh -c 'printf "PNG-SMOKE" > /var/www/html/storage/app/public/source-icons/smoke-test.png'
icon_body="$(curl -fsS "http://127.0.0.1:${SMOKE_PORT}/source-icons/smoke-test.png")"
assert_eq "PNG-SMOKE" "$icon_body" "/source-icons/ must serve files written by worker"

echo "[6/9] Testing EmailRenderUrl + CSP sandbox + Referrer-Policy..."
render_url="$(dc exec -T app php artisan tinker --execute="
\$u = \\App\\Models\\User::firstOrCreate(
  ['email' => 'owner@example.com'],
  ['name' => 'Smoke Owner', 'password' => bcrypt('smoke-password-123'), 'email_verified_at' => now()]
);
\$s = \\App\\Models\\Source::firstOrCreate(
  ['feed_url' => 'https://example.com/feed.xml'],
  ['name' => 'Smoke RSS', 'source_name' => 'Smoke RSS', 'slug' => 'smoke-rss', 'source_type' => 'rss']
);
\$em = \\App\\Models\\ExtractedEmail::create([
  'user_id' => \$u->id,
  'source_id' => \$s->id,
  'source_type' => 'rss',
  'message_id' => 'smoke-msg-' . uniqid(),
  'subject' => 'Smoke Subject',
  'sender_email' => 'noreply@example.com',
  'sender_name' => 'Smoke Sender',
  'body' => '<p>Hello CE Smoke</p>',
  'sent_at' => now(),
]);
echo \\App\\Support\\EmailRenderUrl::generate(\$em, \$u->id);
" | tr -d '\r\n')"

[[ "$render_url" == "http://localhost:${SMOKE_PORT}/"* ]] || fail "Failed to generate EmailRenderUrl: '$render_url'"
render_path="${render_url#http://localhost:${SMOKE_PORT}}"
if ! render_headers="$(curl -fsSi -H "Host: localhost:${SMOKE_PORT}" "http://127.0.0.1:${SMOKE_PORT}${render_path}" 2>&1)"; then
  echo "render_url=$render_url" >&2
  echo "$render_headers" >&2
  dc logs --tail=20 app >&2 || true
  fail "Email render request failed"
fi
printf '%s\n' "$render_headers" | grep -qiE '^content-security-policy:.*sandbox allow-popups allow-popups-to-escape-sandbox allow-scripts' \
  || fail "Email render response missing expected CSP sandbox header"
printf '%s\n' "$render_headers" | grep -qiE '^referrer-policy:\s*no-referrer' \
  || fail "Email render response missing Referrer-Policy: no-referrer"

echo "[7/9] Testing Reverb runtime meta key and WebSocket handshake..."
REVERB_KEY_ENV="$(grep '^REVERB_APP_KEY=' "$WORK_DIR/.env" | cut -d= -f2-)"
login_html="$(curl -fsS "http://127.0.0.1:${SMOKE_PORT}/login")"
meta_key="$(printf '%s\n' "$login_html" | sed -n 's/.*<meta name="reverb-key" content="\([^"]*\)".*/\1/p' | head -n 1)"
assert_eq "$REVERB_KEY_ENV" "$meta_key" "<meta name=\"reverb-key\"> must match .env REVERB_APP_KEY"

node -e "
const ws = new WebSocket('ws://127.0.0.1:${SMOKE_PORT}/app/${REVERB_KEY_ENV}?protocol=7&client=js&version=8.4.0&flash=false');
const timer = setTimeout(() => { console.error('WebSocket timeout'); process.exit(1); }, 10000);
ws.addEventListener('message', (ev) => {
  if (String(ev.data).includes('pusher:connection_established')) {
    clearTimeout(timer);
    ws.close();
    process.exit(0);
  }
});
ws.addEventListener('error', (err) => { console.error('WebSocket error', err); process.exit(1); });
" || fail "Reverb WebSocket handshake failed"

echo "[8/9] Verifying removed module absence inside running app container..."
mod_check="$(dc exec -T app php artisan tinker --execute="
\$checks = [
  !is_dir('/var/www/html/vendor/barryvdh/laravel-debugbar'),
];
\$providers = array_keys(app()->getLoadedProviders());
foreach (['Sentry\\\\', 'Danestves\\\\LaravelPolar\\\\', 'Polar\\\\', 'Spatie\\\\WebhookClient\\\\', 'NotificationChannels\\\\Telegram\\\\'] as \$bad) {
  foreach (\$providers as \$p) {
    if (str_contains(\$p, \$bad)) { \$checks[] = false; }
  }
}
echo in_array(false, \$checks, true) ? 'FAIL' : 'OK';
" | tr -d '\r\n')"
assert_eq "OK" "$mod_check" "Debugbar or removed service provider found in CE"

routes_json="$(dc exec -T app php artisan route:list --json)"
for bad_route in 'ops/' 'polar/' 'subscription' 'telegram/' 'synthetic/' 'register' 'forgot-password'; do
  if printf '%s' "$routes_json" | jq -e --arg r "$bad_route" 'map(.uri) | any(contains($r))' | grep -q true; then
    fail "Forbidden route matching '$bad_route' found in route:list"
  fi
done
if ! printf '%s' "$routes_json" | jq -e 'map(.uri) | any(. == "settings/{page?}")' | grep -q true; then
  fail "settings/{page?} route missing in CE"
fi
sys_code="$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:${SMOKE_PORT}/settings/system")"
[ "$sys_code" = "302" ] || [ "$sys_code" = "200" ] || fail "/settings/system returned unexpected HTTP $sys_code in CE"

sched_out="$(dc exec -T app php artisan schedule:list)"
if printf '%s\n' "$sched_out" | grep -qE 'QueueHeartbeatJob|app:process-subscription-lifecycle'; then
  fail "Removed scheduled job found in schedule:list"
fi
printf '%s\n' "$sched_out" | grep -q 'ce:check-version' || fail "ce:check-version missing from schedule:list"

mig_out="$(dc exec -T app php artisan migrate:status)"
if printf '%s\n' "$mig_out" | grep -qE 'create_polar_|create_webhook_calls_table|create_telegram_commands_log_table|create_ops_audit_log_table'; then
  fail "Removed migration found in migrate:status"
fi

echo "[9/9] Testing restart durability..."
dc down -t 5
dc up -d --wait --pull never mysql redis app worker scheduler reverb
persist_ok="$(dc exec -T app php artisan tinker --execute="
echo (\App\Models\User::where('email', 'owner@example.com')->exists() && \App\Models\ExtractedEmail::count() >= 1) ? 'OK' : 'FAIL';
" | tr -d '\r\n')"
assert_eq "OK" "$persist_ok" "Database state must persist across compose down/up"
assert_eq "$APP_KEY_VAL" "$(grep '^APP_KEY=' "$WORK_DIR/.env" | cut -d= -f2-)" ".env APP_KEY must remain unchanged"

if ! mig_rerun="$(dc run --rm -T --no-deps migrate 2>&1)"; then
  echo "$mig_rerun" >&2
  fail "Second migrate run exited non-zero"
fi
printf '%s\n' "$mig_rerun" | grep -qi 'Nothing to migrate' || {
  echo "$mig_rerun" >&2
  fail "Expected 'Nothing to migrate' on second migrate run"
}

echo "ALL_CE_SMOKE_CHECKS_PASSED"
