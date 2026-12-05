#!/usr/bin/env bash
set -euo pipefail

if [ "$#" -lt 1 ] || [ -z "${1:-}" ]; then
  echo "Usage: $0 <image-ref>" >&2
  exit 2
fi

IMAGE="$1"
WORK_DIR="$(mktemp -d "${TMPDIR:-/tmp}/ce-verify-layers.XXXXXX")"
CID=""

cleanup() {
  if [ -n "$CID" ]; then
    docker rm -f "$CID" >/dev/null 2>&1 || true
  fi
  rm -rf "$WORK_DIR"
}
trap cleanup EXIT

if ! docker image inspect "$IMAGE" >/dev/null 2>&1; then
  echo "FAIL: Docker image '$IMAGE' not found locally." >&2
  exit 1
fi

violations=0
record_violation() {
  echo "VIOLATION: $*" >&2
  violations=$((violations + 1))
}

echo "[1/4] Saving image layers for '$IMAGE'..."
docker save "$IMAGE" -o "$WORK_DIR/image.tar"
mkdir -p "$WORK_DIR/extracted"
tar -xf "$WORK_DIR/image.tar" -C "$WORK_DIR/extracted"

if [ ! -f "$WORK_DIR/extracted/manifest.json" ]; then
  echo "FAIL: manifest.json not found in docker save output." >&2
  exit 1
fi

LAYERS=()
while IFS= read -r layer_line; do
  if [ -n "$layer_line" ]; then
    LAYERS+=("$layer_line")
  fi
done < <(jq -r '.[0].Layers[]' "$WORK_DIR/extracted/manifest.json")
if [ "${#LAYERS[@]}" -eq 0 ]; then
  echo "FAIL: no layers found in manifest.json." >&2
  exit 1
fi

FORBIDDEN_REGEX='^(var/www/html/database/seeders/(ExtractedEmail|GoogleToken|Source|UserSourceSetting)Seeder\.php$|var/www/html/docker(/|$)|var/www/html/ce(/|$)|var/www/html/scripts(/|$)|var/www/html/vendor/barryvdh/laravel-debugbar(/|$)|var/www/html/(\.env(\..*)?|\.git|node_modules|tests|docs|scratch|\.scratch|\.claude|\.gemini|\.agents|tasks|\.ai|CLAUDE\.md|GEMINI\.md|AGENTS\.md|boost\.json|\.mcp\.json)(/|$))'

echo "[2/4] Scanning ${#LAYERS[@]} layer(s) for forbidden paths..."
for layer in "${LAYERS[@]}"; do
  layer_path="$WORK_DIR/extracted/$layer"
  if [ ! -f "$layer_path" ]; then
    echo "FAIL: layer archive missing: $layer" >&2
    exit 1
  fi
  matches="$(tar -tf "$layer_path" | sed -e 's|^\./||' -e 's|^/||' | grep -E "$FORBIDDEN_REGEX" | head -n 20 || true)"
  if [ -n "$matches" ]; then
    record_violation "Forbidden path(s) found in layer '$layer':"$'\n'"$matches"
  fi
done

echo "[3/4] Checking image history and labels..."
history_out="$(docker history --no-trunc --format '{{.CreatedBy}}' "$IMAGE")"
if printf '%s\n' "$history_out" | grep -qE 'VITE_REVERB_APP_KEY=[^[:space:]]'; then
  record_violation "Non-empty VITE_REVERB_APP_KEY found in image history."
fi
if printf '%s\n' "$history_out" | grep -qE '[a-z0-9-]+\.neuplace\.app'; then
  record_violation "Internal neuplace.app subdomain found in image history."
fi

source_label="$(docker inspect --format '{{index .Config.Labels "org.opencontainers.image.source"}}' "$IMAGE" 2>/dev/null || true)"
if [ "$source_label" != "https://github.com/openorg-dev/neuplace" ]; then
  record_violation "Unexpected org.opencontainers.image.source label on CE image: '$source_label'."
fi

echo "[4/4] Checking built frontend assets for embedded internal hosts..."
CID="$(docker create "$IMAGE")"
mkdir -p "$WORK_DIR/assets"
if docker cp "$CID:/var/www/html/public/build/assets" "$WORK_DIR/assets/" >/dev/null 2>&1; then
  asset_matches="$(grep -rnE '[a-z0-9-]+\.neuplace\.app' "$WORK_DIR/assets" 2>/dev/null || true)"
  if [ -n "$asset_matches" ]; then
    record_violation "Internal host found in built frontend assets:"$'\n'"$asset_matches"
  fi
else
  record_violation "/var/www/html/public/build/assets missing from image."
fi

if [ "$violations" -gt 0 ]; then
  echo "FAIL: $violations layer/content violation(s) detected in '$IMAGE'." >&2
  exit 1
fi

echo "PASS: Layer and content verification succeeded for '$IMAGE'."
