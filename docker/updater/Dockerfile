FROM alpine:3.21

ARG COSIGN_VERSION=v2.4.1
ARG TARGETARCH

RUN apk add --no-cache bash curl jq ca-certificates coreutils docker-cli docker-cli-compose \
 && case "${TARGETARCH:-amd64}" in \
      amd64|arm64) ARCH="${TARGETARCH:-amd64}" ;; \
      *) echo "Unsupported architecture: ${TARGETARCH}" >&2; exit 1 ;; \
    esac \
 && curl -fsSL "https://github.com/sigstore/cosign/releases/download/${COSIGN_VERSION}/cosign-linux-${ARCH}" -o /usr/local/bin/cosign \
 && curl -fsSL "https://github.com/sigstore/cosign/releases/download/${COSIGN_VERSION}/cosign_checksums.txt" -o /tmp/cosign_checksums.txt \
 && grep "cosign-linux-${ARCH}\$" /tmp/cosign_checksums.txt | sed "s|cosign-linux-${ARCH}|/usr/local/bin/cosign|" | sha256sum -c - \
 && rm -f /tmp/cosign_checksums.txt \
 && chmod 0755 /usr/local/bin/cosign \
 && cosign version

RUN mkdir -p /etc/neuplace-updater
COPY cosign.pub /etc/neuplace-updater/cosign.pub
RUN chmod 0644 /etc/neuplace-updater/cosign.pub
COPY updater.sh /usr/local/bin/updater.sh
RUN chmod 0755 /usr/local/bin/updater.sh

ENTRYPOINT ["/usr/local/bin/updater.sh"]
