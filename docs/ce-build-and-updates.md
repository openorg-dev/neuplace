# CE Build and Updates

## Release Pipeline

CE releases are built by `.github/workflows/release-ce.yml` (`workflow_dispatch` on a `vX.Y.Z` tag that is an ancestor of `origin/main`):

1. **Validate:** Checks that the tag matches `resources/changelogs/releases.json` (top entry) and `resources/changelogs/<tag>.md`, that `docker/updater/cosign.pub` exists without placeholders, and that `docker/ce/docker-compose.yml` does not use `:latest`.
2. **Build:** Builds `neuplace-ce` (`docker/app/Dockerfile`, target `ce`) and `neuplace-ce-updater` (`docker/updater/Dockerfile`).
3. **Verify:** Runs `scripts/ce-verify-layers.sh` (including a poisoned-image red check), `scripts/ce-scan-secrets.sh` (including a canary red check), `tests/ce-smoke/run.sh`, and `tests/ce-updater/e2e.sh`.
4. **Push & Sign:** Pushes digest-tagged images to `ghcr.io/openorg-dev/neuplace-ce` and `ghcr.io/openorg-dev/neuplace-ce-updater`, signs both with Cosign (`COSIGN_PRIVATE_KEY` / `COSIGN_PASSWORD`), verifies signatures with `docker/updater/cosign.pub`, and uploads a `latest.json` artifact.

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
