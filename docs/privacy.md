# Privacy & Data Lifecycle

Neuplace Community Edition runs on your own server.

## Telemetry & Outbound Requests

- **No usage telemetry:** A CE instance sends no analytics or usage data.
- **Version check:** `ce:check-version` fetches `https://neuplace.app/ce/latest.json` (configurable via `CE_VERSION_URL`) once a day to check for new CE releases.

## User Account Data

- **Stored fields:** `name`, `email`, `timezone`, `google_id`, `avatar`, `retention_settings`, `preferences`, `last_synced_at`, and authentication fields.
- **Deletion:** Users can delete their account from Settings. The user row is hard-deleted, Google OAuth tokens are revoked at Google first, and related records (`extracted_emails`, `google_tokens`, per-user source settings, favorites, reminders, notifications, pulse events, MCP tokens) are removed via `ON DELETE CASCADE`. Shared `sources` with no remaining subscribers or references are pruned by `OrphanSourceService`.

## Gmail Integration

- **Scope:** Read-only (`https://www.googleapis.com/auth/gmail.readonly`). Neuplace never modifies or writes to Gmail.
- **Collected categories:** `CATEGORY_PROMOTIONS` and `CATEGORY_UPDATES` by default, plus `CATEGORY_SOCIAL` if enabled by the user.
- **Stored metadata:** `sender_name`, `sender_email`, `subject`, `sent_at`, and `message_id` in `extracted_emails`.
- **No stored bodies:** `body` and `raw_message` are explicitly set to `null`. Email bodies are fetched on the fly from the Gmail API when opened.
- **Retention:** Configurable per user (`updates`, `read`, `saved`, `auto_read`), enforced daily at 03:00 (`emails:dispatch-cleanup`). Trashed items are permanently deleted daily at 04:00 (`trash:cleanup`).

## YouTube Integration

- **Scope:** Read-only (`https://www.googleapis.com/auth/youtube.readonly`).
- **Authorized API data:** Only subscription channel ID, title, description, and thumbnail (`YouTubeService::fetchSubscriptions`), refreshed daily. Channels not refreshed for 30 days have their description, thumbnail URL, and cached icon cleared daily at 05:00 (`youtube:prune-stale-channels`).
- **Videos:** Fetched from public YouTube Atom feeds and subject to the RSS lifecycle below.

## RSS & Podcast Sources

- Public RSS/Atom feeds are polled periodically. Item title, URL, publication date, thumbnail/enclosure links, and feed content/description are stored in `extracted_emails` and follow the same user retention lifecycle.

## Optional Auto-Tagging

- Auto-tagging is opt-in per user (`preferences['auto_tagging']`) and only runs when an AI provider is configured in Settings > AI (or via `GEMINI_API_KEY` for Google Gemini). If the instance owner switches providers, new classifications pause for each user until they accept the new provider.
- For auto-tagging, only public source metadata (source kind, display name, primary domain, and public description) is sent to the active AI provider (Google Gemini or your own Ollama server)—never email bodies or user data.
- For supported newsletter platforms (`substack.com`, `mail.beehiiv.com`), `App\Services\Tagging\NewsletterPlatformPage` fetches only the public publication page description; the sender's local-part is never sent for other domains and is never stored or logged.

## Optional MCP Access (AI Assistants)

- Nothing is shared with an assistant until the install owner creates a token in **Settings → System → MCP access**. Access is read-only and limited to the collections chosen for that token. See [MCP Server](mcp.md).
- **RSS and YouTube items:** title, source or channel name, link, date, and description.
- **Gmail items:** left out unless **Include Gmail updates** is turned on for the token, after the owner agrees to it. Then their subject, sender name (or the name you gave the source), and date are shared, with any email address reduced to its domain; never the email text or a link.
- What an assistant reads goes to the AI provider behind it, under that provider's terms. Neuplace cannot control what the provider does with it. Turn on Gmail access only if the provider does not train its models on your data.
- Revoking a token stops access at once. It does not delete what the provider has already received.
