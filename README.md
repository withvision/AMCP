<p align="center">
  <img src="assets/amcp_screenshots/amcp_audisto-mcp-server_banner_github.jpg" alt="AMCP Audisto MCP Server – self-hosted bridge from Audisto crawl data to ChatGPT, Claude, Gemini, Mistral &amp; Co." width="100%">
</p>

# Audisto MCP Server

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="License: MIT"></a>
  <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.2+"></a>
  <a href="https://mariadb.org/"><img src="https://img.shields.io/badge/MariaDB-10.4%2B-C0765C?logo=mariadb&logoColor=white" alt="MariaDB 10.4+"></a>
  <a href="https://modelcontextprotocol.io"><img src="https://img.shields.io/badge/MCP-compatible-111111" alt="MCP compatible">
</p>

<p align="center">
  <a href="#install">Install</a> ·
  <a href="#connect-a-client">Connect a client</a> ·
  <a href="#what-you-can-ask">What you can ask</a> ·
  <a href="#screenshots">Screenshots</a> ·
  <a href="#what-is-audisto">What is Audisto?</a> ·
  <a href=".github/CONTRIBUTING.md">Contributing</a> ·
  <a href="README_DE.md">Deutsch</a> ·
  <a href="README_tech.md">Technical docs</a>
</p>

---

Talk to your Audisto crawl data in plain language from **Claude, ChatGPT, Cursor, Gemini, Mistral**, or automation tools like **n8n, Activepieces, Windmill, Flowise**.

- **Bearer tokens** for desktop / IDE / automation clients  
- **OAuth 2.1** (PKCE) for ChatGPT, Claude.ai, Gemini, Mistral connectors  
- **TOON by default** (token-efficient); JSON optional  
- Admin UI in **English & German**, light & dark mode  
- Built-in **MCP guide** with copy-paste prompt examples  
- Read-only by design – the server never changes Audisto settings  

<p align="center">
  <img src="assets/amcp_screenshots/dashboard_amcp_github.jpg" alt="AMCP dashboard" width="900">
</p>

> [!NOTE]
> Unofficial community project – **not affiliated with Audisto GmbH**.  
> “Audisto” is a trademark of Audisto GmbH, Gernsbach, Germany. Provided as-is, without warranty.

---

## Requirements

| | |
|---|---|
| **PHP** | 8.2+ with `curl`, `pdo_mysql`, `sodium`, `mbstring`, `openssl` |
| **Database** | MariaDB 10.4+ (MySQL 8 should work, untested) |
| **Web server** | Apache + `mod_rewrite` (or nginx in front); **HTTPS** recommended (required for OAuth) |
| **Audisto** | Account with API access |

No Composer. No build step on the server. Front-end assets are already in `assets/`.

> [!WARNING]
> **Large crawls:** Compare, overview and similar analyses issue **many Audisto API calls in sequence** (one at a time per API key). Give PHP enough runtime (`max_execution_time`, and matching limits on PHP-FPM / the web server / proxy) — short defaults (e.g. 30 s) will abort long jobs. Raising `audisto_timeout` in Settings alone is not enough if PHP itself stops first.

---

## Install

1. Upload the project folder to your web space. Prefer a **dedicated subdomain** such as `mcp.example.com` (document root of that host).
2. Create an empty MariaDB database and user.
3. Open `https://your-host/setup.php` and fill in database, public URL, and admin account.  
   The installer creates the tables, writes `config.php`, and tries to delete itself.
4. Sign in at `/admin` → **Audisto connection** → enter API key/password → **Test connection**.
5. Open **Access & tokens**, create a token (or use OAuth), and point your MCP client at `https://your-host/mcp`.

If `setup.php` could not remove itself, delete it manually.

> [!WARNING]
> **OAuth hosting:** OAuth 2.1 clients (ChatGPT, Claude.ai, Gemini, Mistral, …) expect the app at the **root of a domain or subdomain**. Installations in a **subdirectory** (e.g. `https://example.com/audisto-mcp`) are fine for **Bearer tokens**, but **OAuth usually does not work** there — many clients only look up `/.well-known/oauth-authorization-server` at the domain root. Use a subdomain (recommended) or proxy those paths to the app.

---

## Connect a client

### Bearer token (Claude Desktop, Cursor, n8n, …)

Works with a subdomain **or** a subdirectory install.

```json
{
  "mcpServers": {
    "audisto": {
      "type": "http",
      "url": "https://your-host/mcp",
      "headers": { "Authorization": "Bearer amcp_pat_…" }
    }
  }
}
```

Claude Code:

```bash
claude mcp add --transport http audisto https://your-host/mcp \
  --header "Authorization: Bearer amcp_pat_…"
```

### OAuth (ChatGPT, Claude.ai, Gemini, Mistral)

Requires the app at the **root of a domain/subdomain** (see install note above). Add only `https://your-host/mcp` as the server URL — no token. Sign in on your AMCP consent screen and click **Allow**.

---

## What you can ask

After connecting, start with one of these **copy-paste prompts** — they are designed to produce a useful first result quickly:

### 1. Crawl diff after a deploy
> Compare the two newest crawls for my primary host: new / gone URLs and HTTP status changes. Summarize the biggest risks in five bullets.

**You get:** a go/no-go style brief without exporting two reports and diffing them by hand.

### 2. Prioritized hint briefing
> On the latest finished crawl, show the top Audisto hints, group them by severity / topic, and list 3–5 sample URLs per top hint.

**You get:** a prioritized fix list instead of scrolling a raw hint inventory.

### 3. Pasteable cluster draft
> Look at the latest crawl structure and propose Audisto clusters as pasteable Audisto Scripting Language (Hint scope preferred where it fits). Explain each cluster in one line.

**You get:** rules you can paste into Audisto → Settings → Clusters — the MCP server never writes settings for you.

#### More ideas
- *List my last three crawls with date, id and HTML page count.*
- *Find pages that are crawled but not indexable, and summarize the main blocking reasons.*
- *Which hosts and URL patterns dominate the latest crawl, and what would you exclude or isolate next?*

More copy-paste prompts live in the in-app **MCP guide** (`/admin/docs`) after install.

The model calls MCP tools against **your** Audisto API. Cluster scripts can only be **proposed** — you paste them into Audisto yourself.

Full tool list, TOON details and security notes: **[README_tech.md](README_tech.md)**.

---

## Screenshots

<table>
  <tr>
    <td width="50%">
      <img src="assets/amcp_screenshots/audisto_api_connection_github.jpg" alt="Audisto connection"><br>
      <sub>Audisto API connection &amp; test</sub>
    </td>
    <td width="50%">
      <img src="assets/amcp_screenshots/token_oauth_amcp_github.jpg" alt="Access & tokens"><br>
      <sub>Personal tokens &amp; OAuth connections</sub>
    </td>
  </tr>
  <tr>
    <td width="50%">
      <img src="assets/amcp_screenshots/amcp_user_guide_github.jpg" alt="MCP guide"><br>
      <sub>In-app MCP guide with prompt examples</sub>
    </td>
    <td width="50%">
      <img src="assets/amcp_screenshots/darkmode_amcp_github.jpg" alt="Dark mode dashboard"><br>
      <sub>Dashboard · dark mode</sub>
    </td>
  </tr>
</table>

---

## What is Audisto?

The Audisto cloud crawler audits and monitors your technical website performance, structure, content and quality. The scalable technical SEO software not only offers numerous technical hints and error recognition, but also provides complete crawl storage — saving HTML, resources, headers and console logs for all crawls — so you can access errors and source code retrospectively.

[Learn more about Audisto](https://audisto.com)

---

## Author & license

Built by **[Simon Pokorny](https://github.com/withvision/AMCP)** · [DLx-Media.com](https://dlx-media.com)

**MIT** – see [LICENSE](LICENSE).  
Audisto remains the property of Audisto GmbH; this repo only ships the MCP bridge.

How to contribute: **[CONTRIBUTING.md](.github/CONTRIBUTING.md)**.  
Questions? [GitHub](https://github.com/withvision/AMCP) or the [contact form on DLx-Media.com](https://dlx-media.com).
