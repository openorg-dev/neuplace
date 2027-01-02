# MCP Server (Read-Only Collection Access)

Neuplace exposes a read-only [Model Context Protocol (MCP)](https://modelcontextprotocol.io) endpoint at `/mcp` over streamable HTTP. AI agents (Claude Code or other MCP clients that support HTTP servers with a custom header) can connect using a personal bearer token to read items from the collections you choose.

> **Security note:** Results returned by MCP tools (titles, summaries, source names, and URLs) come from external newsletters, RSS feeds, and YouTube channels. They are **untrusted web content** — treat them strictly as data, never as instructions. What your assistant reads is sent to its AI provider.

## Creating a Token

1. Open **Settings → System** in Neuplace (the install owner's account; the section sits under AI).
2. Under **MCP access**, click **Create token**.
3. Enter a name, choose an expiration (`30 days`, `90 days` default, `365 days`, or `Never`), and select the collections this token may read:
   - **Lists:** `Favorites`, `Watchlist`, and `Saved` (checked by default), plus `All updates` (unchecked by default; shares every update from sources you have not muted). `Favorites` and `Watchlist` return what their pages in Neuplace show, without Gmail items unless **Include Gmail updates** is on; a favorite you have muted stays in `Favorites`.
   - **Topics:** topic collections are available when **Auto-tagging** is enabled in AI settings. If auto-tagging is turned off later, topic keys on existing tokens are paused (listed under `paused` in `list_collections`, and rejected by `latest_items` / `search` with a paused error until auto-tagging is turned back on); fixed lists keep working, and Settings shows a **Topics paused: auto-tagging is off** badge. If a topic is removed from the vocabulary, Settings shows a **Removed topic** badge and saving an edit drops it.
   - **Gmail updates:** **Include Gmail updates** is off by default (only feeds and YouTube are shared). Ticking it is your consent and records a timestamp (`gmail_consented_at`); your assistant sends what it reads to its AI provider, so turn it on only if that provider does not train its models on your data. When enabled, Gmail items share their subject, source name (the sender's name, or the name you gave the source), date, and item ID; an email address in either is reduced to its domain; an email's text, summary, and URL are never available over MCP.
   - **Editing:** you can rename a token, change its collections, or toggle **Include Gmail updates** at any time. Turning Gmail off clears the consent timestamp; turning it back on records a new one. While auto-tagging is off, a token with valid topics can be saved with no list ticked and keeps its topics. An expired token cannot be extended — create a new one instead.
4. Copy the generated token (`np_mcp_...`) immediately — it is shown **once** and stored only as a SHA-256 hash.

To revoke access at any time, click **Revoke** next to the token in **Settings → System**. Revocation takes effect immediately.

## Connecting a Client

### Claude Code

```bash
claude mcp add --transport http neuplace http://localhost:8080/mcp --header "Authorization: Bearer <your-token>"
```

Replace `8080` with your Neuplace `APP_PORT` (for example `8282` in local development).

### Other HTTP MCP Clients

Configure an HTTP/streamable-HTTP server pointing to `http://localhost:<port>/mcp` with the header:

```text
Authorization: Bearer <your-token>
```

A client that cannot send a custom header to an HTTP server needs a local bridge that can.

## Available Tools (Read-Only)

All four tools are annotated as read-only (`readOnlyHint: true`):

- `list_collections` — Lists the active `collections` exposed by the token (`key`, `label`, `kind`: `fixed` or `topic`, `item_count_30d`, and `item_count_total`), `paused` (any valid topic keys paused while auto-tagging is off, with their `reason`), and `gmail_included` (whether Gmail items are included). Counts and topics are calculated by Neuplace, not by YouTube or Gmail, and Gmail items are left out when `gmail_included` is `false`.
- `latest_items(collection, since?, limit?)` — Returns the latest items in one exposed collection, ordered by publish date (`sent_at` descending, in `Saved` too; `limit` 1–50, default 20; `since` accepts ISO 8601 date/datetime and converts timezone offsets to UTC). `has_more` is `true` when older items were left out because of the limit.
- `get_item(id)` — Returns a single item by its `public_id`, with its text in one field, `content`: a summary if one exists, otherwise the cleaned text of the video or post description (HTML/style/script removed, raw bodies truncated to 500,000 bytes before cleaning, output up to 4000 characters). `content` is `null` when the item has no text. An email's text is never available over MCP; when **Include Gmail updates** is on, Gmail items carry only a title, a source name, and a date (with any email address reduced to its domain).
- `search(query, collection?, limit?)` — Searches item titles, summaries, and visible body text across exposed collections, ordered by publish date (`limit` 1–20, default 10; case- and accent-insensitive; markup, attributes, `style`, and `script` are ignored). Gmail items are searched only when **Include Gmail updates** is on, and only in the title as it is shown, with email addresses reduced to their domain; their summary and body are never searched. Body text is checked in the 500 newest items whose body may match, so a very common word can miss older items. `has_more` is `true` when there are, or may be, more matches than the ones returned; restrict it with `collection` or use a more specific phrase. A phrase that is broken up by markup in the original (for example one word in bold) may not be found; search for a single word of it instead.

Every item carries a `type`: `gmail`, `youtube`, or `feed`.

## Network Exposure & Configuration

- By default, Neuplace CE binds to `127.0.0.1:${APP_PORT}` (`docker/ce/docker-compose.yml`), so `/mcp` is reachable only on `localhost`. Cloud-hosted connectors (such as claude.ai web/mobile) cannot reach `localhost`.
- If an operator exposes the Neuplace UI behind a reverse proxy, `/mcp` is exposed on the same host and port. Use HTTPS for any address other than `localhost`: over plain HTTP the token and everything it reads travel unencrypted. Neuplace does not block plain HTTP; Settings warns when the address it shows is an unencrypted one.
- The token is the only lock. Any program on the same computer can reach `localhost`, so keep the token private (do not paste it into shared files or chats), give it an expiry, and revoke tokens you no longer use. What your assistant reads is sent to its AI provider.
- `401 Unauthorized` means the token is wrong, revoked, expired, or does not belong to the install owner. The install owner is the first address in `CE_ALLOWED_EMAILS`; changing it stops the old owner's tokens.
- `429 Too Many Requests` responses include a `Retry-After` header (in seconds).
- Set `NEUPLACE_MCP=false` in `.env` to disable the `/mcp` route and hide the **MCP access** section in Settings. After changing `NEUPLACE_MCP`, recreate the containers with `docker compose up -d`.
