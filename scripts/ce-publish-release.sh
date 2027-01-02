#!/usr/bin/env bash
set -euo pipefail

# Publishes the app and updater images of a release and writes its latest.json.
# The release and its rehearsal both run this script; only the registry and the keys differ.
#
# Usage: ce-publish-release.sh <registry/owner> <version> <latest.json path>
# Needs neuplace-ce:candidate-{amd64,arm64} and neuplace-ce-updater:candidate-{amd64,arm64}
# locally, and the environment of ce-publish-multiarch.sh.

if [ "$#" -ne 3 ]; then
  echo "Usage: $0 <registry/owner> <version> <latest.json path>" >&2
  exit 2
fi

CE_REPO="$1/neuplace-ce"
UPDATER_REPO="$1/neuplace-ce-updater"
VERSION="$2"
MANIFEST_PATH="$3"
PUBLISH="$(dirname "$0")/ce-publish-multiarch.sh"

digest_of() {
  printf '%s\n' "$1" | sed -n "s/^$2=//p"
}

# Upload everything first; the version tags come last.
ce_pushed="$(bash "$PUBLISH" push "$CE_REPO" "$VERSION" neuplace-ce:candidate-amd64 neuplace-ce:candidate-arm64)"
updater_pushed="$(bash "$PUBLISH" push "$UPDATER_REPO" "$VERSION" neuplace-ce-updater:candidate-amd64 neuplace-ce-updater:candidate-arm64)"

ce_digest="$(bash "$PUBLISH" index "$CE_REPO" "$VERSION" "$(digest_of "$ce_pushed" amd64)" "$(digest_of "$ce_pushed" arm64)")"
updater_digest="$(bash "$PUBLISH" index "$UPDATER_REPO" "$VERSION" "$(digest_of "$updater_pushed" amd64)" "$(digest_of "$updater_pushed" arm64)")"

jq -n \
  --arg version "$VERSION" \
  --arg digest "$ce_digest" \
  --arg updater_digest "$updater_digest" \
  --arg notes_url "https://neuplace.app/changelog/${VERSION}" \
  '{version: $version, digest: $digest, updater_digest: $updater_digest, notes_url: $notes_url}' \
  > "$MANIFEST_PATH"
