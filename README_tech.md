# Audisto MCP Server

A small, **self-hosted** [MCP](https://modelcontextprotocol.io) server that exposes your own
[Audisto](https://audisto.com) crawl data (API 2.0) to LLM clients (Claude, ChatGPT, Gemini, Mistral, Cursor, …)
and automation tools that speak MCP (n8n, Activepieces, Windmill, Flowise, …). Every Audisto user installs it on
their own web space and uses their own credentials – there is no shared service.

**Author:** [Simon Pokorny](https://github.com/withvision/AMCP) · [DLx-Media.com](https://dlx-media.com)  
**License:** [MIT](LICENSE)

> Unofficial community project – not affiliated with Audisto GmbH.  
> **"Audisto"** and related marks are trademarks of **Audisto GmbH**, Hans-Thoma-Str. 4, 76593 Gernsbach, Germany.
> All rights in the Audisto product, brand and API remain with Audisto GmbH. The API documentation was used with
> the permission of the Audisto operator.
>
> **No warranty / no liability:** this tool is provided as-is. Use at your own risk; the author accepts no
> liability for damage arising from installation or use. Questions or problems? Ping me on
> [GitHub](https://github.com/withvision/AMCP) or via the [contact form on DLx-Media.com](https://dlx-media.com).

* **Plain PHP** (8.2+, tested on 8.3, 8.4 ans 8.5; written for 8.5), **MariaDB**, cURL, PDO – **no Composer**, no build step on the server.
* Front end: Tailwind CSS, HTMX, Alpine.js, Chart.js, Font Awesome – all **vendored locally** in `assets/`.
* **TOON by default** ([Token-Oriented Object Notation](https://github.com/toon-format/toon)) to save tokens; switch to JSON globally or per token / OAuth connection.
* **Two ways to authenticate MCP clients**: personal **Bearer tokens** and **OAuth 2.1** (authorization code + PKCE S256, dynamic client registration, refresh-token rotation with reuse detection) – this is what ChatGPT need.
* Admin area: dashboard with charts, Audisto connection test, token & OAuth management (**per user**; admins can create/reassign tokens for others), request log (info overlay: user, key, auth, clientInfo, UA, format), playground (TOON vs. JSON size comparison), in-app **MCP guide** (`/admin/docs`, EN/DE, copy-paste prompts), settings (sidebar brand, response cache TTL default **600 s**), users (create / edit; **disable revokes** that user’s tokens & OAuth), system check + about. Concurrent Audisto calls sharing the same API key are serialized (`GET_LOCK`); lock timeout → clear retry error (503).
* **UI language** English (default) or German – switch in the sidebar (next to light/dark) or on the login page; also under Profile. Optional **Stay signed in** on login (30-day remember cookie). Admin/login pages send **noindex**.
* Read-only by design: every tool is a `GET` against the Audisto API. The server cannot change Audisto crawl settings; for clusters it can only **propose pasteable Audisto Scripting Language**.
* **Crawl compare** (`audisto_compare_crawls`) is **on by default** after setup: server-side URL / HTTP-status / title·canonical diffs with `primary_host` and presets — toggle under Settings if you need to save memory on huge crawls.
* OAuth consent works for **any active user** (not admin-only); each grant is bound to that user’s account.

## Requirements

* PHP ≥ 8.2 with `curl`, `pdo_mysql`, `sodium`, `mbstring`, `openssl`
* MariaDB 10.4+ (MySQL 8 should work, untested)
* Apache with `mod_rewrite` (or nginx in front of Apache, e.g. HestiaCP); **HTTPS** (OAuth clients require it)
* An Audisto account with API access
* Enough PHP runtime for large crawls: compare / overview-style tools fire **many Audisto requests sequentially** (serialized per API key). Set `max_execution_time` (and PHP-FPM / proxy timeouts) high enough — raising Settings → `audisto_timeout` alone does not help if PHP cuts the request first.

## Install

1. Upload the folder to your web space (a dedicated sub-domain such as `mcp.example.com` is recommended).
2. Create an empty MariaDB database and user.
3. Open `https://your-host/setup.php`, fill in the database, the public URL and the admin account.
   The installer creates the tables, generates `config.php` (incl. an encryption key) and removes itself.
4. Sign in at `/admin`, open **Audisto connection**, enter your Audisto API user/password and click **Test connection**.
5. Open **Access & tokens**, create a token, and add the MCP endpoint `https://your-host/mcp` to your client.

If `setup.php` could not delete itself, delete it manually.

### Client configuration

**Bearer token** (Claude Desktop/Code, Cursor, VS Code, n8n, Activepieces, Windmill, Flowise, …):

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

Claude Code: `claude mcp add --transport http audisto https://your-host/mcp --header "Authorization: Bearer amcp_pat_…"`

**OAuth** (ChatGPT connectors, Claude.ai / Gemini / Mistral custom connectors): add `https://your-host/mcp` as the
server URL without any token. The client discovers the OAuth endpoints, registers itself dynamically and sends you to
the consent screen of your installation; sign in with your admin/user account and click *Allow*.

### Web server notes

* **Apache**: the shipped `.htaccess` rewrites everything to `index.php`, passes the `Authorization` header
  (needed for PHP-FPM/CGI) and blocks `src/`, `views/`, `sql/`, `config.php`, ….
* **nginx caching proxy in front of Apache** (HestiaCP & co.): do **not** cache `/mcp`, `/oauth/*`, `/admin*`,
  `/.well-known/*`; the app sends `Cache-Control: no-store`, make sure the proxy honours it. Forward the
  `Authorization` header and use HTTP/1.1 to the backend. Example:
  ```nginx
  location ~ ^/(mcp|oauth|admin|\.well-known)(/|$) {
      proxy_pass http://127.0.0.1:8080;
      proxy_set_header Host $host;
      proxy_set_header Authorization $http_authorization;
      proxy_set_header X-Forwarded-Proto $scheme;
      proxy_http_version 1.1;
      proxy_cache off;
      proxy_buffering off;
  }
  ```
* **Sub-directory installs** (`https://example.com/audisto-mcp`) work for bearer tokens and for OAuth clients that follow the
  `resource_metadata` hint of the `401` response. Some clients look up `/.well-known/oauth-authorization-server`
  at the **domain root** only – in that case use a sub-domain or proxy those two paths to the app.
* The public URL is taken from `config.php` (`base_url`), never from the request `Host` header.

## Tools

| Tool | Audisto endpoint |
|------|------------------|
| `audisto_list_crawls`, `audisto_get_crawl` | `/2.0/crawls[/{id}]` ¹ |
| `audisto_list_pages`, `audisto_get_page` | `/2.0/crawls/{id}/pages[/{id_page}]` |
| `audisto_get_page_cache` | `/2.0/crawls/{id}/pages/{id_page}/cached/{part}` |
| `audisto_list_links` | `/2.0/crawls/{id}/links` |
| `audisto_list_histories`, `audisto_get_history`, `audisto_get_history_data` | `/2.0/histories[/{id}[/clusters/{ref}/{aggregate}]]` |
| `audisto_monitoring` | `/2.0/crawls/{id}/checks[/requirements\|/alerts][/{id}]` |
| `audisto_canonical_groups`, `audisto_hreflang_groups` | `/2.0/crawls/{id}/groups/{canonical\|hreflang}[/{id}][/members]` |
| `audisto_api_get` | any `GET /2.0/...` path (generic escape hatch) |
| `audisto_reference` | static cheat sheets (`topic=overview\|api\|clusters\|scripting`) – API syntax + Audisto Scripting Language playbook |
| `audisto_compare_crawls` | server-side crawl diff (`urls` / `http_status` / `title_canonical`). Helpers: `primary_host`, `preset` (`crawled` / `indexable` / …), optional `filter`. On by default; toggle under **Settings → Crawl compare**. |

¹ The crawl list/detail endpoints are the usual entry point of the API but were not part of the documentation pages
this project was built from – see *Assumptions*.

All list tools support `filter`, `fields`, `deep`, `chunk`, `chunk_size`. Large requests are handled defensively:
`chunk_size` is clamped to a configurable maximum, very long strings are truncated, results above a configurable
size are trimmed with an explicit warning and a `_next` hint (next chunk), responses from Audisto are size-capped,
retried with back-off on 429/5xx and cached briefly (default TTL **600 s**, configurable; 0 = off).

**Prefer filtering on the Audisto API** (`filter` + `fields` + small `chunk_size`) instead of pulling large unfiltered
lists for the model to filter locally. `deep=1` adds nested objects (properties, hints, ranks, clusters, checks, host, …)
and is heavy — use only when that nesting is needed, always combined with `fields`. There is **no** crawl-level
`/2.0/crawls/{id}/data` or `/hints` endpoint (404); hints come from pages (`deep`/`fields`), `filter=hint:<id>`, or
page-cache `analyzed/hints`.

### Helping the LLM (instructions + reference)

On MCP `server/discover` (MCP 2026-07-28 DiscoverResult for ChatGPT/Codex: `resultType`, `supportedVersions` incl. `2026-07-28`, `cacheScope: private`, `ttlMs`, identity in `_meta`) and `initialize` the server sends short **instructions**: start with `audisto_list_crawls`,
narrow lists on the API with `filter` / `fields` / `chunk_size` (do not fetch everything to filter in the model),
treat `deep=1` as optional/heavy, **always consider Audisto hints**, use `audisto_reference` before guessing syntax,
prefer **`audisto_compare_crawls`** for crawl-vs-crawl questions (`primary_host`, presets, modes `urls` / `http_status` / `title_canonical` — do not pull both crawls via `list_pages` just to diff), and for cluster design
output pasteable `CLUSTER "…" IS: …` scripts (omit `REFID` for new clusters). Sample markup via `audisto_get_page_cache` (`response/html/parsed`, …).

`audisto_reference` topics:

| `topic` | Content |
|---------|---------|
| `overview` (default) | Workflows: explore a crawl; review hints; **compare crawls**; design clusters |
| `api` | Filters, fields, `deep`, pagination, history aggregates, cache parts, timeouts |
| `clusters` | Best practices + examples for Audisto Settings → Clusters (text editor) |
| `scripting` | Audisto Scripting Language: entities, conditions, scopes, matchers |

Example prompt: *“Look at the latest crawl and propose sensible clusters for my domain as Audisto Scripting Language I can paste into the frontend.”*  
The model should read crawl URLs via the tools, call `topic=clusters` / `topic=scripting`, then return a script for **Audisto → Settings → Clusters → text editor**. It cannot push settings into Audisto itself.

## TOON vs. JSON

Tool results are text content. TOON is the default and mostly pays off for uniform lists (pages, links, history
points). Change it in **Settings** (global), or per token / OAuth connection in **Access & tokens**. The
**Playground** shows both outputs side by side with an estimated token count (characters / 4).
The encoder (`src/Toon/ToonEncoder.php`) is a small own implementation (encode-only) of the official format and is
verified byte-for-byte against the reference implementation `@toon-format/toon` with a fuzz test
(`tests/toon_fuzz_gen.mjs` + `tests/toon_fuzz.php`).

## Security notes

* Audisto credentials are encrypted with libsodium (`secretbox`) using the key in `config.php`. Back it up – without it stored credentials are unreadable.
* Bearer tokens are stored as SHA-256 hashes for lookup, plus an encrypted copy (`token_enc`, libsodium) so they can be re-shown in **Access & tokens**. OAuth access/refresh tokens stay hash-only. Revoking a PAT clears the encrypted copy.
* OAuth: PKCE `S256` is mandatory, redirect URIs are matched exactly, authorization codes are single-use (reuse revokes the grant), refresh tokens rotate (reuse revokes the grant), only public clients are supported.
* Admin: CSRF tokens on every POST, login throttling, `HttpOnly`/`SameSite=Lax` session cookie; optional remember-me uses rotating selector/validator tokens (cleared on logout and password change).
* The Audisto client talks HTTPS only, does not follow redirects, and only accepts paths starting with `/2.0/`.
* No `Origin` allow-list is enforced on `/mcp`; access always requires a valid token.

## Audisto API facts used

From the official *Audisto API Usage* page: base `https://api.audisto.com/{version}` (HTTPS only), HTTP basic auth with
API key + password, errors as `{error, status}`, pagination via `chunk` (zero-based) and `chunksize` (default 100, max 10,000),
**only one concurrent request per API key** (further ones get 429) and a 2-minute API timeout. The client serializes
requests per key with a database lock, retries on 429/5xx and reports 504s with a hint to shrink the request.

Still unverified: the crawl list/detail endpoints `GET /2.0/crawls[/{id}]` are not part of the 2.0 pages this was built from.
If they differ, use the **connection test** and `audisto_api_get` to find the right path, then adjust `src/Audisto/Tools.php`.

## Tests

```bash
php -S 127.0.0.1:8081 tests/mock_audisto.php &       # mock Audisto API (user apiuser / apipass)
php -S 127.0.0.1:8080 tests/router.php &             # the app
# install via http://127.0.0.1:8080/setup.php, set Settings→Audisto base URL to http://127.0.0.1:8081
# (needs 'audisto_allow_http' => true in config.php), then:
php tests/e2e.php
```

`tests/e2e.php` exercises login, tokens, MCP (server/discover, initialize, tools, TOON/JSON, errors, clamping, truncation) and the
full OAuth flow (DCR, PKCE, code exchange, refresh rotation, reuse detection, revocation).

## Deutsch (Kurzfassung)

**Audisto MCP Server** – selbst gehosteter MCP-Server für die Audisto-API 2.0 von Simon Pokorny
([DLx-Media.com](https://dlx-media.com), [GitHub](https://github.com/withvision/AMCP)). Jeder Audisto-Nutzer installiert ihn
auf dem eigenen Webspace. Installation: Ordner hochladen → `setup.php` im Browser öffnen → im Admin unter
*Audisto-Verbindung* die API-Zugangsdaten eintragen → unter *Zugriff & Tokens* ein Token erzeugen und
`https://dein-host/mcp` im MCP-Client eintragen. Typisch mit Bearer-Token: Cursor, Claude Desktop, n8n, Activepieces,
Windmill, Flowise. ChatGPT/Claude.ai/Gemini/Mistral nutzen OAuth 2.1: nur die URL eintragen und im Consent-Dialog
zustimmen (OAuth gilt für jeden aktiven Benutzer, nicht nur Admins). Ausgabe standardmäßig als TOON (umstellbar auf JSON).
Admin-UI EN/DE; optional „Eingeloggt bleiben“; eingeloggt gibt’s den **MCP-Guide** (`/admin/docs`) mit Prompt-Ideen.
Listen-Tools mit `filter`/`fields`/`chunk_size` auf der API einschränken; `deep=1` nur bei Bedarf. Antwort-Cache standardmäßig 600 s.

Hints aus dem Crawl sollen mitbetrachtet werden (oft technische SEO- und Strukturprobleme). Für Cluster-Vorschläge:
Crawl-Daten lesen lassen und per `audisto_reference` (`topic=clusters` / `scripting`) pastebare Audisto Scripting Language
erzeugen – speichern tut weiterhin nur das Audisto-Frontend.

Inoffizielles Community-Projekt unter MIT-Lizenz – ohne Gewähr und ohne Haftung. „Audisto“ bleibt Marke/Produkt der
**Audisto GmbH**, Hans-Thoma-Str. 4, 76593 Gernsbach. Bei Fragen gerne über GitHub oder das Kontaktformular auf
DLx-Media.com melden.

## Author & license

Built by **Simon Pokorny** ([DLx-Media.com](https://dlx-media.com), [GitHub @withvision](https://github.com/withvision/AMCP)).

MIT – see [LICENSE](LICENSE). Audisto remains the property of Audisto GmbH (Gernsbach, Germany); this repo only
ships the MCP bridge.
