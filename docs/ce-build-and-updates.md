# CE Build and Updates

## Release Pipeline

CE releases are built by `.github/workflows/release-ce.yml` (`workflow_dispatch` on a `vX.Y.Z` tag that is an ancestor of `origin/main`):

1. **Validate:** Checks that the tag matches `resources/changelogs/releases.json` (top entry) and `resources/changelogs/<tag>.md`, that `docker/updater/cosign.pub` exists without placeholders, and that `docker/ce/docker-compose.yml` does not use `:latest`.
2. **Build:** Builds `neuplace-ce` (`docker/app/Dockerfile`, target `ce`) and `neuplace-ce-updater` (`docker/updater/Dockerfile`) for `linux/amd64` and `linux/arm64`, each on a runner of its own architecture (no emulation). Both runners must have the same Docker generation, because image IDs are compared across them.
3. **Verify:** For each architecture, on its own runner, runs `scripts/ce-verify-layers.sh` (including a poisoned-image red check), `scripts/ce-scan-secrets.sh` (including a canary red check), `tests/ce-smoke/run.sh`, and `tests/ce-updater/e2e.sh`.
4. **Push & Sign:** `scripts/ce-publish-release.sh` publishes both repositories and writes `latest.json`. For each repository it calls `scripts/ce-publish-multiarch.sh`, which pushes the tested images to `ghcr.io/openorg-dev` under the helper tags `<version>-amd64` and `<version>-arm64`, then creates one image index under `<version>`, signs the index and both images with Cosign (`COSIGN_PRIVATE_KEY` / `COSIGN_PASSWORD`), and verifies the signatures with `docker/updater/cosign.pub`. The `latest.json` artifact carries the index digests, so every computer pulls the image of its own architecture from the same reference.

### Before announcing a release

Publishing the images changes nothing for existing installs; moving `latest.json` on the website does. The updater refuses downgrades, so check the published release first:

1. Both references list `linux/amd64` and `linux/arm64`: `docker buildx imagetools inspect ghcr.io/openorg-dev/neuplace-ce@<digest>` (and the same for `neuplace-ce-updater`).
2. Both signatures verify, with Cosign v2.4.1 (the version that signs the release): `cosign verify --key docker/updater/cosign.pub --insecure-ignore-tlog=true ghcr.io/openorg-dev/neuplace-ce@<digest>`.
3. An install set to the new references by hand (`install.sh --version-ref ... --updater-ref ...`, or `NEUPLACE_VERSION` in `.env`) starts, and `docker compose exec app uname -m` names the machine's own architecture.

### Rehearsal

Run the workflow from a pushed branch with `rehearsal` on to go through every step without publishing anything:

```bash
gh workflow run release-ce.yml --ref <branch> -f rehearsal=true
```

It builds and tests both architectures, then publishes to a throwaway registry inside the job with temporary keys. It runs the same publish script as the release and uses no release secrets. Rehearse every change to the workflow, the Dockerfiles, or the release scripts before tagging.

`tests/ce-release/publish-multiarch.sh` tests the publish script alone with tiny images (needs Docker with Buildx, `jq`, `curl`, and Cosign v2.4.x).

## One-Click Updater

- **Version check:** `ce:check-version` runs daily (and hourly on a fresh install until cached) against `CE_VERSION_URL` (`https://neuplace.app/ce/latest.json`).
- **Authorization:** Only users matching the `ce-admin` gate (the first email in `CE_ALLOWED_EMAILS`) can view or trigger updates in **Settings → Updates** (`App\Services\Ce\CeUpdateService`).
- **Execution:** Triggering an update writes `/updater-requests/request`. The `updater` sidecar (`docker/updater/updater.sh`) verifies the release signature against `/etc/neuplace-updater/cosign.pub` (failing closed if missing or invalid), backs up MySQL to `/backups`, updates `NEUPLACE_VERSION=<version>@<digest>` in `.env`, runs migrations, restarts `app worker scheduler reverb`, and rolls back automatically on healthcheck failure.

## Updating the Updater Container

The `updater` service cannot recreate itself during a self-update. To upgrade it on the host, verify the new updater image with Cosign, update `NEUPLACE_UPDATER_VERSION` in `.env`, and run:

```bash
docker compose pull updater && docker compose up -d --no-deps updater
```

See `docker/updater/README.md` for full verification commands and local E2E testing instructions.
