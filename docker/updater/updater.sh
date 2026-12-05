#!/usr/bin/env bash
set -euo pipefail

REQ_DIR="${UPDATER_REQUEST_DIR:-/updater-requests}"
REQ_FILE="${REQ_DIR}/request"
STATUS_FILE="${REQ_DIR}/status.json"
PROCESSING_FILE="${REQ_DIR}/.request.processing"
BACKUP_DIR="${UPDATER_BACKUP_DIR:-/backups}"
PROJECT_DIR="${UPDATER_PROJECT_DIR:-/project}"
ENV_FILE="${UPDATER_ENV_FILE:-${PROJECT_DIR}/.env}"
COMPOSE_FILE="${UPDATER_COMPOSE_FILE:-${PROJECT_DIR}/docker-compose.yml}"

CE_IMAGE="${CE_IMAGE:-ghcr.io/openorg-dev/neuplace-ce}"
CE_VERSION_URL="${CE_VERSION_URL:-https://neuplace.app/ce/latest.json}"
COSIGN_PUBLIC_KEY="${COSIGN_PUBLIC_KEY:-/etc/neuplace-updater/cosign.pub}"
APP_HEALTH_URL="${APP_HEALTH_URL:-http://app/up}"
COMPOSE_PROJECT_NAME="${COMPOSE_PROJECT_NAME:-neuplace-ce}"

POLL_INTERVAL="${POLL_INTERVAL:-5}"
HEALTH_TIMEOUT="${HEALTH_TIMEOUT:-90}"
HEALTH_POLL="${HEALTH_POLL:-2}"
STABILITY_WINDOW="${STABILITY_WINDOW:-30}"
STABILITY_POLL="${STABILITY_POLL:-5}"
CE_ALLOW_INSECURE_HTTP="${CE_ALLOW_INSECURE_HTTP:-0}"

APP_SERVICES="app worker scheduler reverb"

RUN_ONCE=0
if [ "${1:-}" = "--once" ] || [ "${RUN_ONCE_ENV:-0}" = "1" ]; then
  RUN_ONCE=1
fi

stop_requested=0
trap 'stop_requested=1' TERM INT

compose() {
  docker compose -p "$COMPOSE_PROJECT_NAME" -f "$COMPOSE_FILE" --env-file "$ENV_FILE" "$@"
}

write_status() {
  local state="$1"
  local target_version="$2"
  local previous_ref="$3"
  local message="$4"
  local backup_file="${5:-}"
  local updated_at
  local tmp_status

  updated_at="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  tmp_status="${REQ_DIR}/.status.tmp.$$"

  jq -n \
    --arg state "$state" \
    --arg target_version "$target_version" \
    --arg previous_ref "$previous_ref" \
    --arg message "$message" \
    --arg backup_file "$backup_file" \
    --arg updated_at "$updated_at" \
    '{
      state: $state,
      target_version: (if $target_version == "" then null else $target_version end),
      previous_ref: (if $previous_ref == "" then null else $previous_ref end),
      message: $message,
      backup_file: (if $backup_file == "" then null else $backup_file end),
      updated_at: $updated_at
    }' > "$tmp_status"

  chmod 644 "$tmp_status"
  mv -f "$tmp_status" "$STATUS_FILE"
}

read_env_version() {
  if [ ! -f "$ENV_FILE" ]; then
    return 0
  fi
  grep -E '^NEUPLACE_VERSION=' "$ENV_FILE" | tail -n 1 | cut -d= -f2- | tr -d '\r' || true
}

# Write in-place into the single-file .env bind mount to avoid EBUSY on mv
# and preserve host ownership/inode/permissions.
update_env_version() {
  local new_value="$1"
  local tmp_env
  tmp_env="$(mktemp /tmp/neuplace-updater-env.XXXXXX)"
  chmod 600 "$tmp_env"

  if grep -qE '^NEUPLACE_VERSION=' "$ENV_FILE"; then
    awk -v val="$new_value" '
      BEGIN { replaced = 0 }
      /^NEUPLACE_VERSION=/ {
        if (!replaced) {
          print "NEUPLACE_VERSION=" val
          replaced = 1
        }
        next
      }
      { print }
    ' "$ENV_FILE" > "$tmp_env"
  else
    cat "$ENV_FILE" > "$tmp_env"
    printf '\nNEUPLACE_VERSION=%s\n' "$new_value" >> "$tmp_env"
  fi

  cat "$tmp_env" > "$ENV_FILE"
  rm -f "$tmp_env"
}

version_gt() {
  local v1="${1#v}"
  local v2="${2#v}"
  awk -v a="$v1" -v b="$v2" '
    BEGIN {
      split(a, pa, ".")
      split(b, pb, ".")
      for (i = 1; i <= 3; i++) {
        na = pa[i] + 0
        nb = pb[i] + 0
        if (na > nb) exit 0
        if (na < nb) exit 1
      }
      exit 1
    }
  '
}

get_service_container_id() {
  local svc="$1"
  compose ps -q "$svc" 2>/dev/null | head -n 1 | tr -d '\r' || true
}

get_app_image_id() {
  local cid
  cid="$(get_service_container_id app)"
  if [ -z "$cid" ]; then
    return 0
  fi
  docker inspect --format '{{.Image}}' "$cid" 2>/dev/null | tr -d '\r' || true
}

get_container_status() {
  local cid="$1"
  docker inspect --format '{{.State.Status}}' "$cid" 2>/dev/null | tr -d '\r' || true
}

get_container_health() {
  local cid="$1"
  docker inspect --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$cid" 2>/dev/null | tr -d '\r' || true
}

get_container_restarts() {
  local cid="$1"
  docker inspect --format '{{.RestartCount}}' "$cid" 2>/dev/null | tr -d '\r' || echo "0"
}

wait_for_app_healthy() {
  local waited=0
  local app_cid
  local health

  while [ "$waited" -lt "$HEALTH_TIMEOUT" ]; do
    app_cid="$(get_service_container_id app)"
    if [ -n "$app_cid" ]; then
      health="$(get_container_health "$app_cid")"
      if [ "$health" = "healthy" ] || [ "$health" = "none" ]; then
        if curl -fsS --max-time 3 "$APP_HEALTH_URL" >/dev/null 2>&1; then
          return 0
        fi
      fi
    fi
    sleep "$HEALTH_POLL"
    waited=$((waited + HEALTH_POLL))
  done

  return 1
}

verify_services_stable() {
  local svc cid status restarts initial_restarts
  local -a cids=()
  local -a base_restarts=()
  local idx=0

  for svc in $APP_SERVICES; do
    cid="$(get_service_container_id "$svc")"
    if [ -z "$cid" ]; then
      return 1
    fi
    status="$(get_container_status "$cid")"
    if [ "$status" != "running" ]; then
      return 1
    fi
    restarts="$(get_container_restarts "$cid")"
    cids[$idx]="$cid"
    base_restarts[$idx]="$restarts"
    idx=$((idx + 1))
  done

  local elapsed=0
  while [ "$elapsed" -lt "$STABILITY_WINDOW" ]; do
    sleep "$STABILITY_POLL"
    elapsed=$((elapsed + STABILITY_POLL))
    idx=0
    for svc in $APP_SERVICES; do
      cid="${cids[$idx]}"
      initial_restarts="${base_restarts[$idx]}"
      status="$(get_container_status "$cid")"
      restarts="$(get_container_restarts "$cid")"
      if [ "$status" != "running" ] || [ "$restarts" != "$initial_restarts" ]; then
        return 1
      fi
      idx=$((idx + 1))
    done
  done

  return 0
}

rollback_to_previous() {
  local target_ver="$1"
  local prev_ref="$2"
  local prev_semver="$3"
  local prev_image_id="$4"
  local backup_name="$5"
  local reason="$6"

  update_env_version "$prev_ref"
  if ! compose up -d --no-deps --pull never $APP_SERVICES; then
    write_status "rolled_back" "$target_ver" "$prev_ref" "${reason} Attempted rollback to ${prev_semver}, but restarting previous containers failed. Database migrations are not rolled back automatically; if issues persist, keep the previous image and restore /backups/${backup_name}." "$backup_name"
    return 0
  fi

  local rollback_ok=0
  if wait_for_app_healthy && verify_services_stable; then
    local restored_image_id
    restored_image_id="$(get_app_image_id)"
    if [ -n "$prev_image_id" ] && [ "$restored_image_id" = "$prev_image_id" ]; then
      rollback_ok=1
    elif [ -z "$prev_image_id" ]; then
      rollback_ok=1
    fi
  fi

  if [ "$rollback_ok" = "1" ]; then
    write_status "rolled_back" "$target_ver" "$prev_ref" "${reason} Rolled back to ${prev_semver}. Database migrations are not rolled back automatically; if issues persist, keep the previous image and restore /backups/${backup_name}." "$backup_name"
  else
    write_status "rolled_back" "$target_ver" "$prev_ref" "${reason} Rollback executed for ${prev_semver}, but post-rollback verification did not pass. Database migrations are not rolled back automatically; keep the previous image and restore /backups/${backup_name}." "$backup_name"
  fi
}

process_request_if_present() {
  # A request left in .processing means a previous run died mid-update;
  # never re-run it automatically (it would repeat backup + migrate).
  if [ -e "$PROCESSING_FILE" ]; then
    write_status "failed" "" "" "A previous update was interrupted. Check the running version and /backups before retrying." ""
    rm -rf "$PROCESSING_FILE"
  fi

  if [ ! -e "$REQ_FILE" ]; then
    return 0
  fi

  if [ ! -f "$REQ_FILE" ]; then
    write_status "rejected" "" "" "Invalid update request entry." ""
    rm -rf "$REQ_FILE"
    return 0
  fi

  # Consume the request atomically: whatever happens next, it is never processed twice.
  mv -f "$REQ_FILE" "$PROCESSING_FILE"
  local REQ_FILE="$PROCESSING_FILE"

  local req_bytes req_lines
  req_bytes="$(wc -c < "$REQ_FILE" | tr -d '[:space:]')"
  req_lines="$(wc -l < "$REQ_FILE" | tr -d '[:space:]')"

  if [ "$req_bytes" -gt 64 ] || [ "$req_lines" -gt 1 ]; then
    write_status "rejected" "" "" "Invalid update request format." ""
    rm -f "$REQ_FILE"
    return 0
  fi

  local raw_target target_ver
  raw_target="$(head -n 1 "$REQ_FILE" | tr -d '\r\n')"
  target_ver="$raw_target"

  if ! printf '%s' "$target_ver" | grep -Eq '^v[0-9]+\.[0-9]+\.[0-9]+$'; then
    write_status "rejected" "" "" "Rejected invalid release version string." ""
    rm -f "$REQ_FILE"
    return 0
  fi

  # Immediately overwrite any stale terminal status once a valid request is picked up.
  write_status "pending" "$target_ver" "" "Update request queued for ${target_ver}." ""

  local prev_ref
  prev_ref="$(read_env_version)"
  if ! printf '%s' "$prev_ref" | grep -Eq '^v[0-9]+\.[0-9]+\.[0-9]+@sha256:[a-f0-9]{64}$'; then
    write_status "rejected" "$target_ver" "$prev_ref" "Current NEUPLACE_VERSION is not digest-pinned (<version>@sha256:...); update manually with CLI (docker compose pull && up)." ""
    rm -f "$REQ_FILE"
    return 0
  fi

  local prev_semver="${prev_ref%%@*}"

  write_status "verifying" "$target_ver" "$prev_ref" "Fetching and verifying release manifest..." ""

  local -a curl_flags=(-fsSL --max-time 15)
  if [ "$CE_ALLOW_INSECURE_HTTP" != "1" ]; then
    curl_flags+=(--proto '=https')
  fi

  local manifest=""
  if ! manifest="$(curl "${curl_flags[@]}" "$CE_VERSION_URL" 2>/dev/null)"; then
    write_status "rejected" "$target_ver" "$prev_ref" "Failed to fetch release manifest from ${CE_VERSION_URL}." ""
    rm -f "$REQ_FILE"
    return 0
  fi

  local manifest_version manifest_digest
  if ! manifest_version="$(printf '%s' "$manifest" | jq -er '.version // empty' 2>/dev/null)" || \
     ! manifest_digest="$(printf '%s' "$manifest" | jq -er '.digest // empty' 2>/dev/null)"; then
    write_status "rejected" "$target_ver" "$prev_ref" "Release manifest is missing required version or digest fields." ""
    rm -f "$REQ_FILE"
    return 0
  fi

  if [ "$manifest_version" != "$target_ver" ]; then
    write_status "rejected" "$target_ver" "$prev_ref" "Requested version ${target_ver} is not the active published manifest version." ""
    rm -f "$REQ_FILE"
    return 0
  fi

  if ! printf '%s' "$manifest_digest" | grep -Eq '^sha256:[a-f0-9]{64}$'; then
    write_status "rejected" "$target_ver" "$prev_ref" "Release manifest digest format is invalid." ""
    rm -f "$REQ_FILE"
    return 0
  fi

  if ! version_gt "$target_ver" "$prev_semver"; then
    write_status "rejected" "$target_ver" "$prev_ref" "Downgrade or same-version update (${prev_semver} -> ${target_ver}) is rejected." ""
    rm -f "$REQ_FILE"
    return 0
  fi

  if [ ! -r "$COSIGN_PUBLIC_KEY" ]; then
    write_status "rejected" "$target_ver" "$prev_ref" "Cosign public key is missing; signature verification aborted." ""
    rm -f "$REQ_FILE"
    return 0
  fi

  local target_image_ref="${CE_IMAGE}@${manifest_digest}"
  local -a cosign_flags=(verify --key "$COSIGN_PUBLIC_KEY" --insecure-ignore-tlog=true)
  if [ "$CE_ALLOW_INSECURE_HTTP" = "1" ]; then
    cosign_flags+=(--allow-http-registry)
  fi
  if ! cosign "${cosign_flags[@]}" "$target_image_ref" >/dev/null 2>&1; then
    write_status "rejected" "$target_ver" "$prev_ref" "Cosign signature verification failed for ${target_ver}." ""
    rm -f "$REQ_FILE"
    return 0
  fi

  local prev_image_id
  prev_image_id="$(get_app_image_id)"

  write_status "backing_up" "$target_ver" "$prev_ref" "Backing up MySQL database before update..." ""

  local backup_name tmp_backup
  backup_name="pre-update-${prev_semver}-to-${target_ver}-$(date -u +%Y%m%dT%H%M%SZ).sql.gz"
  tmp_backup="${BACKUP_DIR}/.${backup_name}.tmp.$$"

  if ! (
    umask 077
    compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -u root --single-transaction --routines --triggers "$MYSQL_DATABASE"' | gzip > "$tmp_backup"
  ); then
    rm -f "$tmp_backup"
    write_status "failed" "$target_ver" "$prev_ref" "Pre-update database backup failed; update aborted without modifying running services." ""
    rm -f "$REQ_FILE"
    return 0
  fi

  if [ ! -s "$tmp_backup" ]; then
    rm -f "$tmp_backup"
    write_status "failed" "$target_ver" "$prev_ref" "Pre-update database backup produced an empty file; update aborted." ""
    rm -f "$REQ_FILE"
    return 0
  fi

  chmod 600 "$tmp_backup"
  mv -f "$tmp_backup" "${BACKUP_DIR}/${backup_name}"

  write_status "pulling" "$target_ver" "$prev_ref" "Pulling verified container image ${target_ver}..." "$backup_name"

  if ! docker pull "$target_image_ref" >/dev/null 2>&1; then
    write_status "failed" "$target_ver" "$prev_ref" "Image pull failed before applying update. Database backup saved at /backups/${backup_name}." "$backup_name"
    rm -f "$REQ_FILE"
    return 0
  fi

  update_env_version "${target_ver}@${manifest_digest}"

  write_status "migrating" "$target_ver" "$prev_ref" "Running database migrations for ${target_ver}..." "$backup_name"

  # `docker compose run` does not support `--pull never`; the digest-pinned image was already pulled above, so Compose resolves it from the local daemon.
  if ! compose run --rm --no-deps migrate >/dev/null 2>&1; then
    update_env_version "$prev_ref"
    write_status "failed" "$target_ver" "$prev_ref" "Migration failed; restored previous version in .env while running services remain on ${prev_semver}. Database migrations are not rolled back automatically — partial DDL changes may remain; inspect schema or restore /backups/${backup_name}." "$backup_name"
    rm -f "$REQ_FILE"
    return 0
  fi

  write_status "healthcheck" "$target_ver" "$prev_ref" "Starting ${target_ver} services and verifying health..." "$backup_name"

  if ! compose up -d --no-deps --pull never $APP_SERVICES >/dev/null 2>&1; then
    rollback_to_previous "$target_ver" "$prev_ref" "$prev_semver" "$prev_image_id" "$backup_name" "Failed to start new application services."
    rm -f "$REQ_FILE"
    return 0
  fi

  if ! wait_for_app_healthy || ! verify_services_stable; then
    rollback_to_previous "$target_ver" "$prev_ref" "$prev_semver" "$prev_image_id" "$backup_name" "New release failed /up healthcheck or stability check."
    rm -f "$REQ_FILE"
    return 0
  fi

  write_status "succeeded" "$target_ver" "$prev_ref" "Successfully updated to ${target_ver}." "$backup_name"
  rm -f "$REQ_FILE"
}

if [ "$RUN_ONCE" = "1" ]; then
  process_request_if_present
  exit 0
fi

while [ "$stop_requested" -eq 0 ]; do
  process_request_if_present
  sleep "$POLL_INTERVAL"
done
