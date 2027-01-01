# Neuplace

Neuplace is a self-hosted personal reading hub for newsletters (via Gmail), RSS/Atom feeds, and YouTube subscriptions.

This repository contains **Neuplace Community Edition (CE)**, licensed under the [GNU Affero General Public License v3.0 (AGPL-3.0)](LICENSE).

## Quick Start (Docker Compose)

1. Download `docker/ce/docker-compose.yml` and `ce/install.sh` into an empty directory on your server.
2. Run the installer to generate `.env` (it fetches the latest digest-pinned release references from `https://neuplace.app/ce/latest.json`, asks for your URL and port, Google OAuth credentials and owner email, generates the database and Redis passwords, and sets `CE_ALLOWED_EMAILS`):

   ```bash
   bash install.sh
   ```

   AI is optional and is not part of the install: the owner chooses Google Gemini or an Ollama server later in **Settings > AI**.

   You can also pass explicit digest-pinned references with `--version-ref` and `--updater-ref`.
3. Add both Authorized Redirect URIs printed by `install.sh` in Google Cloud Console:
   - `<APP_URL>/auth/google/callback` (sign-in)
   - `<APP_URL>/google/callback` (Gmail and YouTube access)
4. Start the stack:

   ```bash
   docker compose up -d
   ```

   The web server binds to `127.0.0.1:${APP_PORT:-8080}`. Place a TLS reverse proxy in front of it for public access.

## Updating

Neuplace CE checks `https://neuplace.app/ce/latest.json` once a day (`ce:check-version`). The instance owner (the first email in `CE_ALLOWED_EMAILS`) can trigger a one-click update from **Settings → Updates**.

The `updater` sidecar verifies the new image signature with Cosign, backs up MySQL, runs migrations, restarts the application services, and rolls back automatically if health checks fail. See [CE Build and Updates](docs/ce-build-and-updates.md) for details and manual updater upgrades.

## Documentation

- [Architecture](docs/architecture.md)
- [Privacy & Data Lifecycle](docs/privacy.md)
- [Development Setup](docs/development.md)
- [CE Build and Updates](docs/ce-build-and-updates.md)
- [Auto-Tagging](docs/auto-tagging.md)
- [MCP Server](docs/mcp.md)
- [Contributing](CONTRIBUTING.md)
- [Security](SECURITY.md)

## License

Neuplace is free software: you can redistribute it and/or modify it under the terms of the GNU Affero General Public License as published by the Free Software Foundation, version 3 of the License only (AGPL-3.0-only). See [LICENSE](LICENSE).

## Credits

- The default profile background `public/img/pexels-zelch-30596223.jpg` is a photo from [Pexels](https://www.pexels.com) (Pexels License).
