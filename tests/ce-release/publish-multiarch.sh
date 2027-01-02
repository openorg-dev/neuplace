#!/usr/bin/env bash
set -euo pipefail

# Tests scripts/ce-publish-multiarch.sh against a local registry with tiny images and temporary
# keys. Needs docker (with buildx), jq, curl and cosign v2.4.x, the version the updater has.

ROOT_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
SCRIPT="$ROOT_DIR/scripts/ce-publish-multiarch.sh"
REG_PORT="${CE_RELEASE_REG_PORT:-15001}"
REG_CONTAINER="ce-release-reg-$$"
REGISTRY_IMAGE="registry:2@sha256:a3d8aaa63ed8681a604f1dea0aa03f100d5895b6a58ace528858a7b332415373"
REPO="127.0.0.1:${REG_PORT}/tiny"
LOCAL="ce-release-tiny-$$"
WORK_DIR="$(mktemp -d "${TMPDIR:-/tmp}/ce-release.XXXXXX")"

cleanup() {
  docker rm -f "$REG_CONTAINER" >/dev/null 2>&1 || true
  docker rmi -f "${LOCAL}:amd64" "${LOCAL}:arm64" "${REPO}:v1.0.0-amd64" "${REPO}:v1.0.0-arm64" >/dev/null 2>&1 || true
  rm -rf "$WORK_DIR"
}
trap cleanup EXIT

fail() {
  echo "FAIL: $*" >&2
  exit 1
}

expect_failure() {
  local needle="$1" out
  shift
  if out="$("$@" 2>&1)"; then
    fail "Expected a failure: $*"
  fi
  [[ "$out" == *"$needle"* ]] || fail "Expected '$needle' in the error of: $* -- got: $out"
}

tag_exists() {
  curl -fsS "http://127.0.0.1:${REG_PORT}/v2/tiny/tags/list" 2>/dev/null | jq -e --arg t "$1" '(.tags // []) | index($t) != null' >/dev/null
}

cosign version 2>&1 | grep -q 'GitVersion:.*v2\.4\.' || fail "cosign v2.4.x is required."

docker run -d --name "$REG_CONTAINER" -p "127.0.0.1:${REG_PORT}:5000" "$REGISTRY_IMAGE" >/dev/null
for _ in $(seq 1 40); do
  curl -fsS "http://127.0.0.1:${REG_PORT}/v2/" >/dev/null 2>&1 && break
  sleep 0.5
done

for arch in amd64 arm64; do
  mkdir -p "$WORK_DIR/$arch"
  echo "$arch" > "$WORK_DIR/$arch/arch"
  printf 'FROM scratch\nCOPY arch /arch\nCMD ["/arch"]\n' > "$WORK_DIR/$arch/Dockerfile"
  docker build -q --provenance=false --platform "linux/$arch" -t "${LOCAL}:$arch" "$WORK_DIR/$arch" >/dev/null
done

export COSIGN_PASSWORD="publish-test"
(cd "$WORK_DIR" && cosign generate-key-pair --output-key-prefix good && cosign generate-key-pair --output-key-prefix wrong) >/dev/null 2>&1
export COSIGN_KEY="$WORK_DIR/good.key" COSIGN_PUBLIC_KEY_FILE="$WORK_DIR/good.pub" ALLOW_HTTP_REGISTRY=1

echo "[1/5] push refuses images of the wrong architecture, before uploading them..."
expect_failure "expected linux/arm64" bash "$SCRIPT" push "$REPO" v0.0.1 "${LOCAL}:amd64" "${LOCAL}:amd64"
expect_failure "expected linux/amd64" bash "$SCRIPT" push "$REPO" v0.0.2 "${LOCAL}:arm64" "${LOCAL}:amd64"
for tag in v0.0.1-amd64 v0.0.1-arm64 v0.0.2-amd64 v0.0.2-arm64; do
  ! tag_exists "$tag" || fail "$tag was uploaded."
done

echo "[2/5] push uploads both images and creates no version tag..."
pushed="$(bash "$SCRIPT" push "$REPO" v1.0.0 "${LOCAL}:amd64" "${LOCAL}:arm64" 2>/dev/null)"
amd64_digest="$(printf '%s\n' "$pushed" | sed -n 's/^amd64=//p')"
arm64_digest="$(printf '%s\n' "$pushed" | sed -n 's/^arm64=//p')"
[ "$(printf '%s\n' "$pushed" | wc -l | tr -d ' ')" = "2" ] || fail "Unexpected output of push: $pushed"
[ "$amd64_digest" != "$arm64_digest" ] || fail "Both architectures have the same digest."
tag_exists v1.0.0-amd64 && tag_exists v1.0.0-arm64 || fail "The helper tags are missing."
! tag_exists v1.0.0 || fail "push must not create the version tag."

echo "[3/5] index refuses digests that are not one amd64 and one arm64 image..."
expect_failure "Unexpected content" bash "$SCRIPT" index "$REPO" v0.0.3 "$arm64_digest" "$amd64_digest"
expect_failure "Unexpected content" bash "$SCRIPT" index "$REPO" v0.0.4 "$amd64_digest" "$amd64_digest"
expect_failure "Invalid arm64 digest" bash "$SCRIPT" index "$REPO" v0.0.5 "$amd64_digest" ""

echo "[4/5] index publishes, signs and verifies..."
index_digest="$(bash "$SCRIPT" index "$REPO" v1.0.0 "$amd64_digest" "$arm64_digest" 2>"$WORK_DIR/index.log")" || fail "index failed: $(cat "$WORK_DIR/index.log")"
printf '%s' "$index_digest" | grep -Eq '^sha256:[a-f0-9]{64}$' || fail "index must print only the digest: $index_digest"
for arch in amd64 arm64; do
  cid="$(docker create --pull always --platform "linux/$arch" "${REPO}@${index_digest}" 2>/dev/null | tail -n 1)"
  got="$(docker cp "$cid:/arch" - | tar -xO)"
  docker rm "$cid" >/dev/null
  [ "$got" = "$arch" ] || fail "linux/$arch got the '$got' image."
done
host_arch="$(docker version --format '{{.Server.Arch}}')"
docker rmi -f "${REPO}@${index_digest}" >/dev/null 2>&1 || true
docker pull -q "${REPO}@${index_digest}" >/dev/null
[ "$(docker image inspect --format '{{.Architecture}}' "${REPO}@${index_digest}")" = "$host_arch" ] || fail "A plain pull must give the machine's own architecture."

echo "[5/5] a wrong key is refused, and a wrong public key stops the publish..."
for digest in "$index_digest" "$amd64_digest" "$arm64_digest"; do
  cosign verify --key "$WORK_DIR/good.pub" --insecure-ignore-tlog=true --allow-http-registry "${REPO}@${digest}" >/dev/null 2>&1 || fail "$digest is not signed."
  ! cosign verify --key "$WORK_DIR/wrong.pub" --insecure-ignore-tlog=true --allow-http-registry "${REPO}@${digest}" >/dev/null 2>&1 || fail "$digest verifies with a wrong key."
done
COSIGN_PUBLIC_KEY_FILE="$WORK_DIR/wrong.pub" expect_failure "no matching signatures" bash "$SCRIPT" index "$REPO" v1.0.1 "$amd64_digest" "$arm64_digest"

echo "ALL_PUBLISH_MULTIARCH_CHECKS_PASSED"
