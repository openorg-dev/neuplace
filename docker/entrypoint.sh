#!/usr/bin/env sh
set -e

# ==========================================
# � Container Startup
# ==========================================
cd /var/www/html
echo "🚀 Container starting as $(whoami) in $(pwd)"
echo "📦 BOOT_VERSION=${APP_VERSION:-unknown} COMMIT=${APP_COMMIT:-unknown} BUILD=${BUILD_DATE:-unknown}"

# ==========================================
# 🔐 Secrets & Runtime Environment Setup
# ==========================================
# Prepare runtime environment so secrets are readable by artisan via docker exec.

if [ -f ".env" ]; then
    echo "⚠️  Legacy .env file detected and moved to .env.legacy_backup to ensure secret integrity."
    mv .env .env.legacy_backup
fi

echo "🛠️  Runtime environment initialization starting."

file_env() {
    local var="$1"
    local required="${2:-false}"
    local fileVar="${var}_FILE"
    
    # 1. Priority: ${VAR}_FILE env variable (Docker standard)
    if [ -n "$(printenv "$fileVar")" ] && [ -f "$(printenv "$fileVar")" ]; then
        val=$(cat "$(printenv "$fileVar")" | tr -d '\n\r')
        export "$var"="$val"
        echo "✅ Loaded $var from $fileVar"
        unset "$fileVar"
        return
    fi

    # 2. Priority: /run/secrets/$(lowercase var)
    local lower_var=$(echo "$var" | tr 'A-Z' 'a-z')
    local secret_path="/run/secrets/$lower_var"

    if [ -f "$secret_path" ]; then
        val=$(cat "$secret_path" | tr -d '\n\r')
        export "$var"="$val"
        echo "✅ Loaded $var from $secret_path (trimmed)"
    else
        # 3. Priority: Existing environment variable
        if [ -n "$(printenv "$var")" ]; then
            echo "ℹ️ $var using existing environment value"
        else
            if [ "$required" = "true" ]; then
                echo "❌ CRITICAL: $var NOT FOUND! Container will exit."
                exit 1
            else
                echo "⚠️ $var NOT FOUND (optional)"
            fi
        fi
    fi
}

# Default env vars come from docker-compose; process secret files via file_env.

# Load required secrets (fail-fast)
file_env 'APP_KEY' 'true'
file_env 'DB_PASSWORD' 'true'
file_env 'REDIS_PASSWORD' 'true'
file_env 'GOOGLE_CLIENT_SECRET' 'true'
file_env 'GOOGLE_CLIENT_ID' 'true'
file_env 'GOOGLE_TOKEN_KEY' 'true'
file_env 'CE_ALLOWED_EMAILS' 'true'
file_env 'REVERB_APP_ID' 'true'
file_env 'REVERB_APP_KEY' 'true'
file_env 'REVERB_APP_SECRET' 'true'
file_env 'GEMINI_API_KEY' 'false'
file_env 'TYPESENSE_API_KEY' 'false'
file_env 'MAILGUN_SECRET' 'false'

# Version metadata is baked into Dockerfile ENV and read via config:cache; no .env write needed.
# ==========================================

# 🔐 Fix permissions & cache directories
if [ "$(id -u)" = "0" ]; then
  echo "🔐 Fixing Laravel directories & permissions (volumes only)..."
  mkdir -p \
    storage/app/public/source-icons \
    storage/app/private \
    storage/app/purifier \
    storage/app/updater-requests \
    storage/logs \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    bootstrap/cache
  chown -R www-data:www-data storage/app storage bootstrap/cache || true
  chmod -R 775 storage bootstrap/cache || true
else
  echo "👤 Running as non-root user ($(whoami)), skipping permission fixes."
fi

# MySQL wait
echo "⏳ Waiting for MySQL via PDO..."
MAX_WAIT=60
WAITED=0
until php -r '
try {
  new PDO(
    "mysql:host=" . getenv("DB_HOST") . ";dbname=" . getenv("DB_DATABASE"),
    getenv("DB_USERNAME"),
    getenv("DB_PASSWORD"),
    [
      PDO::ATTR_TIMEOUT => 2,
      PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false
    ]
  );
  exit(0);
} catch (Throwable $e) {
  exit(1);
}
'; do
  sleep 2
  WAITED=$((WAITED + 2))
  echo "⏳ still waiting for host [${DB_HOST}] database [${DB_DATABASE}]... ($WAITED s)"
  if [ "$WAITED" -ge "$MAX_WAIT" ]; then
    echo "❌ MySQL connection timeout"
    exit 1
  fi
done

echo "✅ MySQL is up"

# Cache runtime config so .env does not need to live on disk
echo "🧹 Caching runtime configuration for security and performance..."
php artisan config:cache
rm -f bootstrap/cache/routes-v7.php
rm -f bootstrap/cache/services.php
rm -f bootstrap/cache/packages.php

# ⚙️ Artisan commands
# Artisan clear commands removed to optimize boot time.
# Deployment script already executes 'optimize:clear' and 'optimize'.
# Storage symlinks are created at build time in Dockerfile (as root).

# Command switch
case "$1" in
  horizon)
    echo "🚦 Starting Horizon"
    exec php artisan horizon
    ;;
  schedule)
    echo "⏰ Starting Scheduler"
    php artisan integration:sync-if-stale || echo "sync-if-stale skipped"
    exec php artisan schedule:work
    ;;
  migrate)
    echo "🗄 Running migrations"
    exec php artisan migrate --force
    ;;
  reverb)
    echo "📻 Starting Reverb"
    exec php artisan reverb:start --host=0.0.0.0 --port=8080
    ;;
  *)
    if [ -n "$1" ]; then
      echo "🏃 Running custom command: $*"
      exec "$@"
    else
      echo "🧠 Starting Supervisor"
      exec supervisord -c /etc/supervisor/conf.d/supervisord.conf
    fi
    ;;
esac
