<?php
declare(strict_types=1);
namespace AudistoMcp\Mcp;

use AudistoMcp\Audisto\{AudistoException, Client, Credentials, Shaper, Tools};
use AudistoMcp\Auth\Principal;
use AudistoMcp\Core\{Db, Logger, RateLimiter, Request, Response, Settings, Util};

/**
 * Stateless MCP server over Streamable HTTP (JSON in, JSON out – no fancy SSE circus).
 * Part of Audisto MCP Server by Simon Pokorny / DLx-Media.com (MIT).
 */
final class Server
{
    public const VERSION = '1.0.0';
    /**
     * Protocol versions we speak. Include draft 2026-07-28 for ChatGPT/Codex discover
     * and 2025-11-25 (Mistral / newer clients).
     * For initialize, prefer the client's version when it is a STABLE revision; otherwise
     * fall back to INIT_DEFAULT — never negotiate the 2026-07-28 draft on initialize, or
     * clients (OpenCode, Claude/mcp-remote) then require ListToolsResult.resultType and
     * may abort / reject tools/list if anything is off.
     */
    public const SUPPORTED = ['2026-07-28', '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];
    /** Stable revisions safe to echo from initialize (excludes draft 2026-07-28). */
    public const INIT_SUPPORTED = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];
    public const INIT_DEFAULT = '2025-06-18';

    /** Base version plus optional feature tags (busts ChatGPT discover/tool cache when toggles change). */
    public static function effectiveVersion(): string
    {
        $v = self::VERSION;
        if (Settings::bool('crawl_diff_enabled')) $v .= '+compare';
        return $v;
    }

    public static function handle(Request $req, Principal $p): Response
    {
        if ($req->method !== 'POST') {
            return new Response(405, '', ['Allow' => 'POST']);
        }
        [$ok, $retry] = RateLimiter::hit('mcp:' . ($p->tokenId ? 't' . $p->tokenId : 'g' . $p->grantId), Settings::int('rate_limit_per_min'));
        if (!$ok) {
            return Response::json(self::err(null, -32000, 'Rate limit exceeded'), 429, ['Retry-After' => (string)$retry]);
        }
        $msg = json_decode($req->body(), true, 64);
        if (!is_array($msg)) {
            return Response::json(self::err(null, -32700, 'Parse error'), 400);
        }
        // JSON-RPC batches are not part of MCP Streamable HTTP (2025-06-18+). Rejecting them
        // also prevents one HTTP request from bypassing the per-request rate limit with N tools/call.
        if (array_is_list($msg)) {
            return Response::json(
                self::err(null, -32600, 'JSON-RPC batches are not supported; send one request object per HTTP POST'),
                400
            );
        }
        $r = self::dispatch($msg, $p, $req);
        if ($r === null) return Response::empty(202);
        return Response::json($r);
    }

    private static function dispatch(array $m, Principal $p, Request $req): ?array
    {
        $t0 = microtime(true);
        $id = $m['id'] ?? null;
        $isNotification = !array_key_exists('id', $m);
        $method = (string)($m['method'] ?? '');
        if (($m['jsonrpc'] ?? '') !== '2.0' || $method === '') {
            // a response or garbage; ignore responses, error on the rest
            if (isset($m['result']) || isset($m['error'])) return null;
            return self::err($id, -32600, 'Invalid Request');
        }
        $params = is_array($m['params'] ?? null) ? $m['params'] : [];
        $log = [
            'kind' => 'mcp',
            'user_id' => $p->userId,
            'token_id' => $p->tokenId,
            'grant_id' => $p->grantId,
            'method' => $method,
            'user_agent' => $req->header('user-agent'),
        ];
        $ci = self::clientInfoLabel($params);
        if ($ci !== null) $log['client_info'] = $ci;

        try {
            switch ($method) {
                case 'server/discover':
                    // MCP 2026-07-28 DiscoverResult (ChatGPT/Codex). Required: resultType, supportedVersions,
                    // capabilities, cacheScope, ttlMs. Identity only in _meta (name+version; no result.serverInfo).
                    // cacheScope=private: instructions include per-user output format (TOON/JSON).
                    // Shorter ttl when optional tools can appear/disappear (ChatGPT caches discover aggressively).
                    $res = [
                        'resultType' => 'complete',
                        'supportedVersions' => self::SUPPORTED,
                        'capabilities' => self::capabilities(),
                        'instructions' => self::instructions($p),
                        'ttlMs' => Settings::bool('crawl_diff_enabled') ? 300_000 : 3_600_000,
                        'cacheScope' => 'private',
                        '_meta' => [
                            'io.modelcontextprotocol/serverInfo' => [
                                'name' => 'audisto-mcp',
                                'version' => self::effectiveVersion(),
                            ],
                        ],
                    ];
                    $log['status'] = 200;
                    $log['detail'] = json_encode(['version' => self::effectiveVersion(), 'tools_count' => count(Tools::all())], JSON_UNESCAPED_SLASHES);
                    break;
                case 'initialize':
                    $want = (string)($params['protocolVersion'] ?? '');
                    // Echo only stable revisions. Draft 2026-07-28 stays in SUPPORTED for
                    // server/discover (ChatGPT) but must not become the session protocol via
                    // initialize — OpenCode then requires resultType on every tools/list.
                    $ver = in_array($want, self::INIT_SUPPORTED, true) ? $want : self::INIT_DEFAULT;
                    $res = [
                        'protocolVersion' => $ver,
                        'capabilities' => self::capabilities(),
                        // name + version only – some clients (mcp-remote / Claude) reject unknown fields like title
                        'serverInfo' => ['name' => 'audisto-mcp', 'version' => self::effectiveVersion()],
                        'instructions' => self::instructions($p),
                    ];
                    $log['status'] = 200;
                    break;
                case 'ping':
                    $res = new \stdClass();
                    $log['status'] = 200;
                    break;
                case 'tools/list':
                    $tools = Tools::listForMcp();
                    $names = array_column($tools, 'name');
                    // MCP 2026-07-28 ListToolsResult requires resultType + ttlMs + cacheScope.
                    // Older versions ignore the extras (extra=ignore). Mistral’s gateway
                    // negotiates via server/discover then validates tools/list against the
                    // draft schema — without these fields the whole listing is rejected.
                    $res = [
                        'resultType' => 'complete',
                        'ttlMs' => Settings::bool('crawl_diff_enabled') ? 300_000 : 3_600_000,
                        'cacheScope' => 'private',
                        'tools' => $tools,
                    ];
                    $log['status'] = 200;
                    $log['tokens_est'] = count($names); // visible in admin log as ~Tokens = tool count
                    $log['detail'] = json_encode(['tools_count' => count($names), 'tools' => $names], JSON_UNESCAPED_SLASHES);
                    break;
                case 'tools/call':
                    $res = self::callTool($params, $p, $log);
                    break;
                default:
                    if (str_starts_with($method, 'notifications/')) { $log['status'] = 202; $res = null; break; }
                    if ($isNotification) { $log['status'] = 202; $res = null; break; }
                    // Compat: some clients (seen: OpenClaw/curl) put the tool name in JSON-RPC
                    // "method" instead of method=tools/call + params.name. Alias when it matches a tool.
                    if (isset(Tools::all()[$method])) {
                        $aliased = $method;
                        $arguments = $params['arguments'] ?? $params;
                        if (!is_array($arguments)) $arguments = [];
                        unset($arguments['name'], $arguments['arguments']);
                        $params = ['name' => $aliased, 'arguments' => $arguments];
                        $log['method'] = 'tools/call';
                        $log['tool'] = $aliased;
                        $res = self::callTool($params, $p, $log);
                        $aliasNote = [
                            'aliased_from_method' => $aliased,
                            'note' => 'Client used tool name as JSON-RPC method; treated as tools/call. Prefer method "tools/call" with params.name.',
                        ];
                        $prev = isset($log['detail']) && is_string($log['detail']) ? json_decode($log['detail'], true) : null;
                        $log['detail'] = json_encode(
                            is_array($prev) ? $aliasNote + $prev : $aliasNote,
                            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                        );
                        break;
                    }
                    $log['status'] = 404;
                    $hint = str_starts_with($method, 'audisto_')
                        ? ' Use JSON-RPC method "tools/call" with params {"name":"' . $method . '","arguments":{…}} — not method "' . $method . '".'
                        : '';
                    $log['error'] = 'Method not found' . $hint;
                    $log['duration_ms'] = (int)((microtime(true) - $t0) * 1000);
                    Logger::log($log);
                    return self::err($id, -32601, 'Method not found: ' . $method . '.' . $hint);
            }
        } catch (\Throwable $e) {
            $log['status'] = 500;
            $log['error'] = $e->getMessage();
            $log['duration_ms'] = (int)((microtime(true) - $t0) * 1000);
            Logger::log($log);
            return $isNotification ? null : self::err($id, -32603, 'Internal error');
        }
        $log['duration_ms'] = (int)((microtime(true) - $t0) * 1000);
        // Skip routine MCP chatter (ping + notifications/*) — they drown the request log
        // (hundreds of notifications/initialized @ 202) without aiding debugging.
        if ($method !== 'ping' && !str_starts_with($method, 'notifications/')) {
            Logger::log($log);
        }
        if ($isNotification || $res === null) return null;
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $res];
    }

    private static function format(Principal $p): string
    {
        $f = $p->outputFormat ?: Settings::get('output_format');
        return $f === 'json' ? 'json' : 'toon';
    }

    /** Build a short "Name/version" label from MCP clientInfo or draft _meta clientInfo. */
    private static function clientInfoLabel(array $params): ?string
    {
        $ci = $params['clientInfo'] ?? null;
        if (!is_array($ci)) {
            $meta = $params['_meta'] ?? null;
            if (is_array($meta)) {
                $ci = $meta['io.modelcontextprotocol/clientInfo'] ?? $meta['clientInfo'] ?? null;
            }
        }
        if (!is_array($ci)) return null;
        $name = trim((string)($ci['name'] ?? ''));
        $ver = trim((string)($ci['version'] ?? ''));
        if ($name === '' && $ver === '') return null;
        return $ver !== '' ? ($name !== '' ? "$name/$ver" : $ver) : $name;
    }

    /** @return array{tools: array{listChanged: bool}} */
    private static function capabilities(): array
    {
        // listChanged=true: optional tools (crawl compare) can appear/disappear via Settings.
        // Advertising false made ChatGPT keep a stale 14-tool catalogue after enabling compare.
        return ['tools' => ['listChanged' => true]];
    }

    private static function instructions(Principal $p): string
    {
        $compareOn = Settings::bool('crawl_diff_enabled');
        $parts = [
            'Audisto MCP Server: read-only access to the user\'s Audisto SEO crawl data (API 2.0).',
            'You cannot create crawls or change Audisto project settings — only read and advise.',
            'Start with audisto_crawl_overview (or audisto_list_crawls), then narrow with dedicated tools. audisto_list_crawls is a compact catalogue (id/name/status/dates/start_url) — when crawl settings detail is needed (clusters, checks, robots, extra starting points), call audisto_get_crawl for that crawl_id. Always filter on the Audisto API with filter, fields and chunk_size — never pull large unfiltered lists to filter yourself (wastes tokens and often times out). deep=1 adds nested data (properties, hints, ranks, clusters, checks, host, …) and is heavy: use only when you need that nesting, and combine with fields. Audisto may take up to ~2 minutes then return HTTP 504 on oversized requests – shrink chunk_size/fields, drop deep, add filters and retry rather than repeating the same huge call. HTTP 429 means another request still holds the same API key (this server queues one-at-a-time); retry shortly.',
        ];
        $parts[] = 'Composite helpers: audisto_crawl_overview (health snapshot), audisto_explain_url (one page), audisto_hint_inventory (sampled hint counts), audisto_compare_signals (hint/monitoring diffs). Hint inventory is sampled – for every URL of one hint still use audisto_list_pages filter=hint:<id> (deep=1 only if nested hint objects are needed).';
        if ($compareOn) {
            $parts[] = 'audisto_compare_crawls is ENABLED: preferred for crawl-vs-crawl URL/status/title questions. For own-domain / “internal” URLs: primary_host=true and mode=urls (optionally preset=crawled). Other shortcuts: preset=indexable|crawled|crawled_indexable. Modes: urls, http_status, title_canonical. Extra filter ANDed (e.g. http_status:404). For hint/monitoring deltas use audisto_compare_signals. Do NOT compare unfiltered then subtract externals in the model; do not fetch both crawls via list_pages just to diff.';
        }
        $parts[] = 'Links filters: use source_page / target_page with numeric page IDs (outgoing source_page:X, incoming target_page:X). Never filter links with id_source, id_target, target_id, source, or target — Audisto returns HTTP 400.';
        $parts[] = 'Hints matter: prefer audisto_hint_inventory or overview for counts; then filter=hint:<id> on list_pages for URL lists; page cache analyzed/hints for detail. Do not ignore hint findings. Catalog of all Audisto hints (names, groups): https://audisto.com/hints/ — use real hint titles from inventory/deep=1 or that catalog, never invent names.';
        $parts[] = 'Never invent host:1 — host IDs are crawl-specific. Prefer primary_host=true on compare/overview/hint tools, or read host.id from a deep=1 page sample. If a multi-clause filter returns Misconfigured filter, retry with a single clause (hint: or http_status:) first. audisto_compare_signals uses sample_urls_per_hint / max_pages (not sample_limit — that is for compare_crawls).';
        $parts[] = 'Call audisto_reference (topic=overview|api|clusters|scripting) before guessing API or Audisto Scripting Language syntax. Never call /2.0/crawls/{id}/data or /hints – those paths do not exist (404). Hints come from pages (deep/fields), filter=hint:<id>, or page-cache analyzed/hints. Page filters: status is a crawl enum (status:2 ≈ Crawled), not HTTP and never invent IDs (0/4/5/6 often fail) – use http_status for HTTP codes; host/cluster = single numeric ID (not hostname, not [lists]); url = single value; !root/!internal/!external only for history cluster_ref.';
        $parts[] = 'When proposing CLUSTER or CHECK scripts: prefer Audisto Hint scope (Hint Equals "Exact hint title") and AND/OR combinations of granular hints over Text/Title Word Count, Char Count, or brittle HTML Contains string guesses. Word/Char Count buckets are OK only when the user explicitly wants length segments. First call audisto_hint_inventory (or overview) to see which hints fire on this crawl; map issue types via https://audisto.com/hints/. Page-type clusters still use Host+Path (fastest) or HTML/DOM when paths collide. For checks: IF <page-type cluster conditions> THEN REQUIREMENT … — requirements should often assert absence/presence of relevant hints or HTTP/SEO facts, not only string matches. Output pasteable Audisto Scripting Language; omit REFID on new clusters; max ~70 clusters. Caveat: Hint scope is evaluated during crawl analysis — not every post-crawl hint may be available in every stage.';
        $parts[] = 'Results are formatted as ' . strtoupper(self::format($p)) . '.';
        return implode(' ', $parts);
    }

    private static function callTool(array $params, Principal $p, array &$log): array
    {
        $name = (string)($params['name'] ?? '');
        $args = $params['arguments'] ?? [];
        $log['tool'] = $name;
        $format = self::format($p);
        $log['format'] = $format;
        if (!is_array($args)) $args = [];

        $fail = static function (string $message, ?string $hint = null, int $status = 400) use (&$log, $format): array {
            $log['status'] = $status;
            $log['error'] = $message;
            $payload = ['error' => $message] + ($hint ? ['hint' => $hint] : []);
            $text = Shaper::encode($payload, $format);
            $log['bytes_out'] = strlen($text);
            // MCP 2026-07-28 CallToolResult requires resultType (Mistral validates against draft schema).
            return ['resultType' => 'complete', 'content' => [['type' => 'text', 'text' => $text]], 'isError' => true];
        };

        $defs = Tools::all();
        if (!isset($defs[$name])) return $fail('Unknown tool: ' . $name);

        $client = null;
        if (empty($defs[$name]['static'])) {
            $u = Db::one('SELECT id, role, audisto_user, audisto_pass_enc FROM amcp_users WHERE id = ?', [$p->userId]);
            $cred = $u ? Credentials::resolve($u) : ['user' => null, 'pass' => null, 'source' => 'none'];
            if ($cred['user'] === null || $cred['pass'] === null) {
                $hint = Credentials::sharedEnabled()
                    ? 'Shared Audisto credentials are enabled, but no admin has stored an API key yet. An admin must save credentials under Connection.'
                    : 'Open the admin area, Connection page, and enter your Audisto API username and password.';
                return $fail('Audisto credentials are not configured for this account.', $hint, 412);
            }
            $client = new Client($cred['user'], $cred['pass']);
        }

        $filterArg = isset($args['filter']) && is_scalar($args['filter']) ? (string)$args['filter'] : null;
        if (($filterArg === null || $filterArg === '') && isset($args['query']) && is_array($args['query']) && isset($args['query']['filter']) && is_scalar($args['query']['filter'])) {
            $filterArg = (string)$args['query']['filter'];
        }

        try {
            $r = Tools::run($name, $args, $client);
        } catch (\InvalidArgumentException $e) {
            $log['detail'] = $filterArg !== null && $filterArg !== ''
                ? json_encode(['filter' => $filterArg], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null;
            $argHint = 'Fix the filter/arguments and retry; call audisto_reference topic=api if unsure.';
            $msg = $e->getMessage();
            if (stripos($msg, 'host') !== false || stripos($msg, 'Misconfigured') !== false) {
                $argHint = 'Do not invent host:1 or status:0/4/5/6. Prefer one filter clause (hint:/http_status:/status:2), or primary_host on compare/overview. Call audisto_reference topic=api.';
            } elseif (stripos($msg, 'link filter') !== false || stripos($msg, 'source_page') !== false || stripos($msg, 'id_target') !== false) {
                $argHint = 'On audisto_list_links use only source_page:<page_id> or target_page:<page_id>.';
            }
            return $fail($msg, $argHint);
        } catch (AudistoException $e) {
            $log['kind'] = 'mcp';
            $hint = $e->hint;
            $filterDetail = $filterArg !== null && $filterArg !== ''
                ? json_encode(['filter' => $filterArg], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null;
            if ($filterArg !== null && $filterArg !== '') {
                $hint = trim(($hint ?? '') . ' Your filter was: ' . $filterArg);
                $log['detail'] = $filterDetail;
            }
            Logger::log([
                'kind' => 'audisto', 'user_id' => $p->userId, 'token_id' => $p->tokenId, 'grant_id' => $p->grantId,
                'tool' => $name,
                'method' => $e->path !== null && $e->path !== '' ? 'GET ' . $e->path : null,
                'status' => $e->httpStatus, 'error' => $e->getMessage(),
                'detail' => $filterDetail,
            ]);
            return $fail($e->getMessage(), $hint, $e->httpStatus ?: 502);
        }

        $maxString = (int)($r['meta']['string_limit'] ?? Settings::int('max_string_chars'));
        $s = Shaper::shape($r['data'], $format, max(1000, Settings::int('max_output_chars')), $maxString, ['warnings' => $r['warnings']]);
        $log['status'] = 200;
        $log['bytes_out'] = strlen($s['text']);
        $log['tokens_est'] = Util::tokensEst($s['text']);
        $log['detail'] = Settings::bool('log_detail') ? json_encode(['args' => $args, 'meta' => $r['meta']]) : null;
        if (!empty($r['meta']['api_ms'])) {
            Logger::log(['kind' => 'audisto', 'user_id' => $p->userId, 'token_id' => $p->tokenId, 'grant_id' => $p->grantId, 'tool' => $name, 'method' => 'GET ' . $r['meta']['path'], 'status' => 200, 'duration_ms' => $r['meta']['api_ms'], 'bytes_out' => $r['meta']['api_bytes']]);
        }
        return ['resultType' => 'complete', 'content' => [['type' => 'text', 'text' => $s['text']]]];
    }

    private static function err(mixed $id, int $code, string $msg): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]];
    }
}
