#!/usr/bin/env bash
set -euo pipefail

# Publishes one image for linux/amd64 and linux/arm64 from two tested local images.
#
#   ce-publish-multiarch.sh push  <repository> <version> <amd64-image> <arm64-image>
#     Pushes both images under the helper tags <version>-amd64 and <version>-arm64.
#     Prints "amd64=<digest>" and "arm64=<digest>".
#
#   ce-publish-multiarch.sh index <repository> <version> <amd64-digest> <arm64-digest>
#     Creates the index <version> from the two digests, checks it, signs the index and both
#     images, and verifies all three signatures. Prints the index digest.
#
# Run "push" for every image of a release before the first "index": no version tag exists
# until everything is uploaded.
#
# Environment for "index":
#   COSIGN_KEY              signing key reference (for example env://COSIGN_PRIVATE_KEY)
#   COSIGN_PUBLIC_KEY_FILE  public key to verify with
#   ALLOW_HTTP_REGISTRY=1   only for a local test registry
#
# Only results go to stdout; everything else goes to stderr.

fail() {
  echo "ERROR: $*" >&2
  exit 1
}

usage() {
  sed -n '4,13p' "$0" >&2
  exit 2
}

is_digest() {
  printf '%s' "$1" | grep -Eq '^sha256:[a-f0-9]{64}$'
}

require_platform() {
  local arch="$1" local_image="$2" platform
  platform="$(docker image inspect --format '{{.Os}}/{{.Architecture}}' "$local_image")" || fail "'$local_image' not found locally."
  [ "$platform" = "linux/${arch}" ] || fail "'$local_image' is $platform, expected linux/${arch}."
}

push_image() {
  local local_image="$1" ref="$2"
  local push_out digest kind

  docker tag "$local_image" "$ref" || fail "docker tag '$ref' failed."
  push_out="$(docker push "$ref" 2>&1)" || fail "docker push '$ref' failed: $push_out"
  printf '%s\n' "$push_out" >&2

  digest="$(printf '%s\n' "$push_out" | sed -n 's/.*digest: \(sha256:[a-f0-9]\{64\}\).*/\1/p' | tail -n 1)"
  is_digest "$digest" || fail "No digest in the output of docker push '$ref'."

  kind="$(docker buildx imagetools inspect --raw "${ref%:*}@${digest}" | jq -r 'if .manifests then "index" else "image" end')"
  [ "$kind" = "image" ] || fail "'$ref' was pushed as an index, expected a single image."

  printf '%s' "$digest"
}

cmd_push() {
  local repo="$1" version="$2" amd64_image="$3" arm64_image="$4"
  local amd64_digest arm64_digest

  # Check both before uploading either.
  require_platform amd64 "$amd64_image"
  require_platform arm64 "$arm64_image"

  amd64_digest="$(push_image "$amd64_image" "${repo}:${version}-amd64")"
  arm64_digest="$(push_image "$arm64_image" "${repo}:${version}-arm64")"

  printf 'amd64=%s\narm64=%s\n' "$amd64_digest" "$arm64_digest"
}

cmd_index() {
  local repo="$1" version="$2" amd64_digest="$3" arm64_digest="$4"
  local ref="${repo}:${version}"
  local raw index_digest actual expected digest

  : "${COSIGN_KEY:?COSIGN_KEY is required}"
  : "${COSIGN_PUBLIC_KEY_FILE:?COSIGN_PUBLIC_KEY_FILE is required}"
  is_digest "$amd64_digest" || fail "Invalid amd64 digest '$amd64_digest'."
  is_digest "$arm64_digest" || fail "Invalid arm64 digest '$arm64_digest'."

  docker buildx imagetools create -t "$ref" "${repo}@${amd64_digest}" "${repo}@${arm64_digest}" >&2

  index_digest="$(docker buildx imagetools inspect "$ref" --format '{{json .Manifest}}' | jq -r '.digest')"
  is_digest "$index_digest" || fail "Could not read the digest of '$ref'."

  raw="$(docker buildx imagetools inspect --raw "${repo}@${index_digest}")"
  actual="$(printf '%s' "$raw" | jq -r '(.manifests // [])[] | "\(.platform.os)/\(.platform.architecture) \(.digest)"' | sort)"
  expected="$(printf 'linux/amd64 %s\nlinux/arm64 %s\n' "$amd64_digest" "$arm64_digest" | sort)"
  [ "$actual" = "$expected" ] || fail "Unexpected content in '$ref':"$'\n'"$actual"

  # Never write to the public transparency log: entries there cannot be removed.
  local -a sign_flags=(--key "$COSIGN_KEY" --tlog-upload=false --recursive --yes)
  local -a verify_flags=(--key "$COSIGN_PUBLIC_KEY_FILE" --insecure-ignore-tlog=true)
  if [ "${ALLOW_HTTP_REGISTRY:-0}" = "1" ]; then
    sign_flags+=(--allow-http-registry)
    verify_flags+=(--allow-http-registry)
  fi

  cosign sign "${sign_flags[@]}" "${repo}@${index_digest}" >&2
  for digest in "$index_digest" "$amd64_digest" "$arm64_digest"; do
    cosign verify "${verify_flags[@]}" "${repo}@${digest}" >&2
  done

  printf '%s\n' "$index_digest"
}

[ "$#" -eq 5 ] || usage
command="$1"
shift
case "$command" in
  push) cmd_push "$@" ;;
  index) cmd_index "$@" ;;
  *) usage ;;
esac
