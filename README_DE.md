<p align="center">
  <img src="assets/amcp_screenshots/amcp_audisto-mcp-server_banner_github.jpg" alt="AMCP Audisto MCP Server – selbst gehostete Brücke von Audisto-Crawl-Daten zu ChatGPT, Claude, Gemini, Mistral &amp; Co." width="100%">
</p>

# Audisto MCP Server

<p align="center">
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="Lizenz: MIT"></a>
  <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.2+"></a>
  <a href="https://mariadb.org/"><img src="https://img.shields.io/badge/MariaDB-10.4%2B-C0765C?logo=mariadb&logoColor=white" alt="MariaDB 10.4+"></a>
  <a href="https://modelcontextprotocol.io"><img src="https://img.shields.io/badge/MCP-kompatibel-111111" alt="MCP-kompatibel">
</p>

<p align="center">
  <a href="#installation">Installation</a> ·
  <a href="#client-anbinden">Client anbinden</a> ·
  <a href="#screenshots">Screenshots</a> ·
  <a href="README.md">English</a> ·
  <a href="README_tech.md">Technische Doku</a>
</p>

---

Sprich in Alltagssprache mit deinen Audisto-Crawl-Daten – aus **Claude, ChatGPT, Cursor, Gemini, Mistral** oder Automations-Tools wie **n8n, Activepieces, Windmill, Flowise**.

- **Bearer-Tokens** für Desktop- / IDE- / Automations-Clients  
- **OAuth 2.1** (PKCE) für ChatGPT-, Claude.ai-, Gemini- und Mistral-Connectors  
- **TOON als Standard** (token-effizient); JSON optional  
- Admin-UI auf **Deutsch & Englisch**, Hell- & Dunkelmodus  
- Eingebauter **MCP-Guide** mit Copy-Paste-Prompt-Beispielen  
- Read-only by Design – der Server ändert keine Audisto-Einstellungen  

<p align="center">
  <img src="assets/amcp_screenshots/dashboard_amcp_github.jpg" alt="AMCP-Dashboard" width="900">
</p>

> Inoffizielles Community-Projekt – **nicht verbunden mit der Audisto GmbH**.  
> „Audisto“ ist eine Marke der Audisto GmbH, Gernsbach. Bereitstellung ohne Gewähr.

---

## Voraussetzungen

| | |
|---|---|
| **PHP** | 8.2+ mit `curl`, `pdo_mysql`, `sodium`, `mbstring`, `openssl` |
| **Datenbank** | MariaDB 10.4+ (MySQL 8 sollte gehen, ungetestet) |
| **Webserver** | Apache + `mod_rewrite` (oder nginx davor); **HTTPS** empfohlen (für OAuth Pflicht) |
| **Audisto** | Account mit API-Zugang |

Kein Composer. Kein Build-Schritt auf dem Server. Die Front-end-Assets liegen bereits unter `assets/`.

> **Große Crawls:** Vergleich, Overviews und ähnliche Analysen erzeugen **viele Audisto-API-Aufrufe hintereinander** (pro API-Key nur einer gleichzeitig). Die PHP-Laufzeit entsprechend einrichten (`max_execution_time` sowie passende Limits in PHP-FPM / Webserver / Proxy) — kurze Defaults (z. B. 30 s) brechen lange Jobs ab. Ein höheres `audisto_timeout` in den Settings reicht nicht, wenn PHP selbst vorher stoppt.

---

## Installation

1. Projektordner auf den Webspace legen. Am besten eine **eigene Subdomain** wie `mcp.example.com` (Document Root dieses Hosts).
2. Leere MariaDB-Datenbank und Benutzer anlegen.
3. `https://dein-host/setup.php` öffnen und Datenbank, öffentliche URL sowie Admin-Konto eintragen.  
   Der Installer legt die Tabellen an, schreibt `config.php` und versucht, sich selbst zu löschen.
4. Einloggen unter `/admin` → **Audisto-Verbindung** → API-Key/Passwort → **Verbindung testen**.
5. Unter **Zugriff & Tokens** ein Token anlegen (oder OAuth nutzen) und den MCP-Client auf `https://dein-host/mcp` zeigen.

Falls `setup.php` sich nicht selbst löschen konnte: manuell entfernen.

> **OAuth-Hosting:** OAuth-2.1-Clients (ChatGPT, Claude.ai, Gemini, Mistral, …) erwarten die App im **Root einer Domain oder Subdomain**. Installationen in einem **Unterordner** (z. B. `https://example.com/audisto-mcp`) funktionieren für **Bearer-Tokens**, aber **OAuth funktioniert dort in der Regel nicht** – viele Clients suchen `/.well-known/oauth-authorization-server` nur an der Domain-Root. Deshalb Subdomain nutzen (empfohlen) oder diese Pfade per Proxy zur App leiten.

---

## Client anbinden

### Bearer-Token (Claude Desktop, Cursor, n8n, …)

Funktioniert mit Subdomain **oder** Unterordner-Installation.

```json
{
  "mcpServers": {
    "audisto": {
      "type": "http",
      "url": "https://dein-host/mcp",
      "headers": { "Authorization": "Bearer amcp_pat_…" }
    }
  }
}
```

Claude Code:

```bash
claude mcp add --transport http audisto https://dein-host/mcp \
  --header "Authorization: Bearer amcp_pat_…"
```

### OAuth (ChatGPT, Claude.ai, Gemini, Mistral)

Erfordert die App im **Root einer Domain/Subdomain** (siehe Hinweis oben). Nur `https://dein-host/mcp` als Server-URL eintragen — ohne Token. Auf dem AMCP-Consent-Screen einloggen und **Allow** / **Zulassen** wählen.

---

## Screenshots

<table>
  <tr>
    <td width="50%">
      <img src="assets/amcp_screenshots/audisto_api_connection_github.jpg" alt="Audisto-Verbindung"><br>
      <sub>Audisto-API-Verbindung &amp; Test</sub>
    </td>
    <td width="50%">
      <img src="assets/amcp_screenshots/token_oauth_amcp_github.jpg" alt="Zugriff &amp; Tokens"><br>
      <sub>Persönliche Tokens &amp; OAuth-Verbindungen</sub>
    </td>
  </tr>
  <tr>
    <td width="50%">
      <img src="assets/amcp_screenshots/amcp_user_guide_github.jpg" alt="MCP-Guide"><br>
      <sub>Eingebauter MCP-Guide mit Prompt-Beispielen</sub>
    </td>
    <td width="50%">
      <img src="assets/amcp_screenshots/darkmode_amcp_github.jpg" alt="Dashboard im Dark Mode"><br>
      <sub>Dashboard · Dark Mode</sub>
    </td>
  </tr>
</table>

---

## Was du fragen kannst

Nach dem Verbinden z. B.:

- *Liste meine letzten drei Crawls mit Datum, ID und Anzahl HTML-Seiten.*  
  Schneller Überblick ohne Audisto-UI — in Sekunden klar, welcher Crawl als Nächstes dran ist.

- *Vergleiche die zwei neuesten Crawls für `example.com` – neue / weggefallene URLs und Statusänderungen.*  
  Änderungen erkennen, ohne zwei Reports zu exportieren und manuell zu diffen; schneller Go/No-Go nach Deploy oder Crawl.

- *Zeige die wichtigsten Audisto-Hints im aktuellen Crawl und gruppiere sie nach Schwere / Thema.*  
  Macht aus einer langen Hint-Liste ein priorisiertes Briefing — du startest bei dem, was wirklich zählt.

- *Finde Seiten, die gecrawlt, aber nicht indexierbar sind, und fasse die Hauptgründe zusammen.*  
  Spart die übliche Filter-/Export-Schleife und bringt Crawl-Budget- bzw. Indexierungsprobleme schneller auf den Tisch.

- *Schlage Audisto-Cluster für meine Domain als pastebare Scripting Language vor.*  
  Cluster-Regeln aus der echten Crawl-Struktur – du fügst in Audisto ein, statt Scopes von null zu erfinden.

- *Welche Hosts und URL-Muster dominieren den letzten Crawl – und was würde ich als Nächstes ausschließen oder isolieren?*  
  Beschleunigt Crawl-Scope-Entscheidungen mit datenbasierten Vorschlägen statt Bauchgefühl in den Settings.

Das Modell ruft MCP-Tools gegen **deine** Audisto-API auf. Cluster-Skripte können nur **vorgeschlagen** werden — einfügen tust du sie selbst in Audisto.

Volle Tool-Liste, TOON-Details, Security-Notes und lokale Tests: **[README_tech.md](README_tech.md)** (Englisch).

---

## Autor & Lizenz

Von **[Simon Pokorny](https://github.com/withvision/AMCP)** · [DLx-Media.com](https://dlx-media.com)

**MIT** – siehe [LICENSE](LICENSE).  
Audisto bleibt Eigentum der Audisto GmbH; dieses Repo liefert nur die MCP-Brücke.

Fragen? [GitHub](https://github.com/withvision/AMCP) oder das [Kontaktformular auf DLx-Media.com](https://dlx-media.com).
