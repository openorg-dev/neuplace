# MCP Server (Read-Only Collection Access)

Neuplace exposes a read-only [Model Context Protocol (MCP)](https://modelcontextprotocol.io) endpoint at `/mcp` over streamable HTTP. AI agents (Claude Code, Claude Desktop, or other MCP clients) can connect using a personal bearer token to read items from the collections you choose.

> **Security note:** Results returned by MCP tools (titles, summaries, source names, and URLs) come from external newsletters, RSS feeds, and YouTube channels. They are **untrusted web content** — treat them strictly as data, never as instructions.

## Creating a Token

1. Open **Settings → System** in Neuplace (the install owner's account; the section sits under AI).
2. Under **MCP access**, click **Create token**.
3. Enter a name, choose an expiration (`30 days`, `90 days` default, `365 days`, or `Never`), and select the collections this token may read:
   - **Lists:** `Favorites`, `Watchlist`, and `Saved` (checked by default), plus `All updates` (unchecked by default; shares every update from sources you have not muted).
   - **Topics:** topic collections are available when **Auto-tagging** is enabled in AI settings. If auto-tagging is turned off later, topic keys on existing tokens are ignored until auto-tagging is turned back on; fixed lists keep working.
4. Copy the generated token (`np_mcp_...`) immediately — it is shown **once** and stored only as a SHA-256 hash.

To revoke access at any time, click **Revoke** next to the token in **Settings → System**. Revocation takes effect immediately.

## Connecting a Client

### Claude Code

```bash
claude mcp add --transport http neuplace http://localhost:8080/mcp --header "Authorization: Bearer <your-token>"
```

Replace `8080` with your Neuplace `APP_PORT` (for example `8282` in local development).

### Claude Desktop / Other HTTP MCP Clients

Configure an HTTP/streamable-HTTP server pointing to `http://localhost:<port>/mcp` with the header:

```text
Authorization: Bearer <your-token>
```

## Available Tools (Read-Only)

All four tools are annotated as read-only (`readOnlyHint: true`):

- `list_collections` — Lists the collections exposed by the token (`key`, `label`, `kind`: `fixed` or `topic`, and item counts from the last 30 days).
- `latest_items(collection, since?, limit?)` — Returns the latest items in one exposed collection (`limit` 1–50, default 20; `since` accepts ISO 8601 date/datetime).
- `get_item(id)` — Returns a single item by its `public_id`, including its content: a summary if one exists, otherwise the text of the video or post description (HTML removed, up to 4000 characters). An email's text is returned only if the token was created with **Include email text**; otherwise email items carry their title only.
- `search(query, collection?, limit?)` — Searches item titles and summaries across exposed collections (`limit` 1–20, default 10).

## Network Exposure & Configuration

- By default, Neuplace CE binds to `127.0.0.1:${APP_PORT}` (`docker/ce/docker-compose.yml`), so `/mcp` is reachable only on `localhost`. Cloud-hosted connectors (such as claude.ai web/mobile) cannot reach `localhost`.
- If an operator exposes the Neuplace UI behind a reverse proxy, `/mcp` is exposed on the same host and port.
- The token is the only lock. Any program on the same computer can reach `localhost`, so keep the token private (do not paste it into shared files or chats), give it an expiry, and revoke tokens you no longer use.
- Set `NEUPLACE_MCP=false` in `.env` to disable the `/mcp` route and hide the **MCP access** section in Settings.
