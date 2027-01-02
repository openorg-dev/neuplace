# Architecture Overview

Neuplace is a Laravel 12 application (PHP 8.2+, running PHP 8.4 in Docker and CI) with a Livewire / Volt / Flux UI, Tailwind CSS v4, and Alpine.js.

## Stack

- **Backend:** Laravel 12, MySQL 8 (SQLite for local development/tests), Redis (cache, sessions, queues).
- **Queue & Scheduling:** Laravel Horizon (`worker` container) and `artisan schedule:work` (`scheduler` container).
- **Real-time UI:** Laravel Reverb (`reverb` container) for live feed, notification and import progress events (CE self-update progress is polled).
- **Container Runtime:** Nginx + PHP-FPM (`app` container) built from `docker/app/Dockerfile` (`ce` target), orchestrated with `docker/ce/docker-compose.yml`.

## Core Subsystems

- **Gmail Ingestion:** `integration:sync` runs every 5 minutes (`routes/console.php`) using read-only Gmail OAuth (`gmail.readonly`). Metadata is stored in `extracted_emails`; email bodies are never stored and are fetched on demand when opened.
- **RSS & YouTube Ingestion:** `SyncRssSourcesDispatchJob` polls RSS/Atom feeds every 30 minutes. `SyncYouTubeSubscriptionsDispatchJob` syncs subscribed channels daily via the YouTube Data API (`youtube.readonly`), while new videos are fetched from public YouTube Atom feeds.
- **Shared Sources & Per-User State:** Publisher metadata lives in the shared `sources` table. User subscriptions, preferences, and feed items are isolated per user (`user_source_settings`, `extracted_emails`).
- **Recon Engine:** Modular signal engine (`config/recon.php`) providing `spotlight`, `pulse`, `related-sources`, and `source-spotlight` insights without mutating feed content.
- **Auto-Tagging:** Optional background classification (`App\Jobs\ClassifySourceJob`) that assigns a closed-list `topic` and `purpose` to shared sources (`config/tagging.php`). See [Auto-Tagging](auto-tagging.md).
- **MCP Access:** Read-only `/mcp` endpoint that lets the install owner's AI assistant list, read and search chosen collections with a revocable token. `NEUPLACE_MCP=false` turns it off. See [MCP](mcp.md).
- **Access Control & Updates (CE):** Sign-in is restricted to addresses listed in `CE_ALLOWED_EMAILS` (`EnsureAllowedCeEmail`). The first address holds the `ce-admin` gate for Horizon, the **Settings > System** page (AI, MCP access) and one-click updates via the `updater` sidecar.
