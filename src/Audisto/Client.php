<?php
declare(strict_types=1);
namespace AudistoMcp\Audisto;

use AudistoMcp\Core\{Config, Db, ResponseCache, Settings, Util};

/** Read-only Audisto API 2.0 client (HTTPS, Basic auth, size caps, retry, short DB cache). */
final class Client
{
    public function __construct(private string $user, private string $pass, private ?string $baseUrl = null) {}

    public static function validPath(string $path): bool
    {
        return (bool)preg_match('#^/2\.0/[A-Za-z0-9_!.\-]+(?:/[A-Za-z0-9_!.\-]+)*/?$#', $path) && !str_contains($path, '..');
    }

    /**
     * @return array{status:int,data:mixed,bytes:int,cached:bool,ms:int,url:string}
     */
    public function get(string $path, array $query = [], ?int $ttl = null): array
    {
        if (!self::validPath($path)) throw new AudistoException('Invalid API path: ' . $path, 0, 'Paths must start with /2.0/', $path);
        $base = rtrim($this->baseUrl ?: Settings::get('audisto_base_url'), '/');
        if (!str_starts_with($base, 'https://') && !(Config::get('audisto_allow_http') && str_starts_with($base, 'http://'))) {
            throw new AudistoException('Audisto base URL must use https://', 0, null, $path);
        }
        $query = array_filter($query, static fn($v) => $v !== null && $v !== '');
        $query['output'] = 'json';
        ksort($query);
        // Keep filter/fields punctuation raw — http_build_query’s %2C breaks Audisto AND-lists.
        $url = $base . $path . '?' . self::buildQuery($query);

        $ttl ??= Settings::int('cache_ttl');
        // Include password so a wrong/foreign key cannot reuse another user's cached responses.
        $key = Util::hash($this->user . "\0" . $this->pass . "\0" . $url);
        if ($ttl > 0) {
            $hit = Db::val('SELECT v FROM amcp_cache WHERE k = ? AND expires_at > ?', [$key, Util::now()]);
            if ($hit !== null) {
                $d = json_decode((string)$hit, true);
                if (is_array($d) && array_key_exists('data', $d)) return ['status' => 200, 'data' => $d['data'], 'bytes' => strlen((string)$hit), 'cached' => true, 'ms' => 0, 'url' => $url];
            }
        }

        $t0 = microtime(true);
        // Audisto allows only ONE concurrent request per API key (otherwise HTTP 429): serialize with a DB lock.
        $lock = 'amcp_' . substr(Util::hash($this->user), 0, 40);
        $wait = min(60, max(10, Settings::int('audisto_timeout') - 10));
        $locked = (int)Db::val('SELECT GET_LOCK(?, ?)', [$lock, $wait]) === 1;
        if (!$locked) {
            throw new AudistoException(
                'Audisto API is busy (another request is using the same API credentials).',
                503,
                'Only one Audisto request runs at a time per API key. Retry in a few seconds (suggest Retry-After: 15).',
                $path
            );
        }
        try {
            return $this->fetch($url, $path, $key, $ttl, $t0);
        } finally {
            Db::val('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function fetch(string $url, string $path, string $key, int $ttl, float $t0): array
    {
        $retries = max(0, Settings::int('audisto_retries'));
        $maxBytes = max(100000, Settings::int('audisto_max_bytes'));
        $attempt = 0;
        while (true) {
            [$status, $body, $err, $overflow] = $this->request($url, $maxBytes);
            $retry = $err !== null || $status === 429 || $status >= 500;
            if ($status === 429) usleep(1000000);
            if ($overflow) throw new AudistoException('Audisto response exceeded the size limit (' . Util::bytes($maxBytes) . ').', $status, 'Use a smaller chunk_size, the fields parameter, or filters.', $path);
            if (!$retry || $attempt >= $retries) break;
            $attempt++;
            usleep((int)(500000 * (2 ** ($attempt - 1))));
        }
        $ms = (int)round((microtime(true) - $t0) * 1000);
        if ($err !== null) {
            // Align cURL timeouts with Audisto’s ~120s 504 and suggest shrinking the request.
            $isTimeout = (bool)preg_match('/timed?\s*out|timeout|operation timed out/i', $err);
            throw new AudistoException(
                $isTimeout ? 'Audisto request timed out waiting for a response: ' . $err : 'Could not reach Audisto API: ' . $err,
                $isTimeout ? 504 : 0,
                $isTimeout
                    ? 'Audisto allows up to ~2 minutes per request. Shrink the result (lower chunk_size, fewer fields, no deep=1) and retry – retries may hit Audisto\'s cache. You can raise audisto_timeout in Settings if needed (keep it ≥ 120s).'
                    : 'Check the Audisto base URL and the server\'s outbound connectivity.',
                $path
            );
        }

        $data = json_decode($body, true);
        if ($data === null && trim($body) !== '' && json_last_error() !== JSON_ERROR_NONE) $data = $body; // non-JSON payload (e.g. raw cached part)

        if ($status === 401 || $status === 403) throw new AudistoException('Audisto rejected the credentials (HTTP ' . $status . ').', $status, 'Check API username/password in the connection settings.', $path);
        if ($status === 404) {
            throw new AudistoException('Not found: ' . $path, 404, self::notFoundHint($path), $path);
        }
        if ($status === 429) throw new AudistoException('Audisto allows only one request at a time per API key (HTTP 429).', 429, 'Another request with the same API key is still running. Retry shortly.', $path);
        if ($status === 504) throw new AudistoException('Audisto timed out (HTTP 504).', 504, 'Audisto aborts after ~2 minutes. Reduce result size: lower chunk_size, select fewer fields, avoid deep=1; retrying may benefit from Audisto\'s caching.', $path);
        if ($status < 200 || $status >= 300) {
            $detail = is_array($data) ? ($data['error']['message'] ?? $data['message'] ?? $data['error'] ?? null) : null;
            $msg = 'Audisto API error HTTP ' . $status . (is_string($detail) ? ': ' . $detail : '');
            $hint = null;
            if (is_string($detail)) {
                if (stripos($detail, 'Unknown value') !== false) {
                    $hint = 'An enum/ID filter used an invalid value. Do not invent status/error/hint IDs (status:2 ≈ Crawled is common; 0 and random numbers like 4/5/6 often fail). status is NOT HTTP – use http_status for 200/404. Sample a page with deep=1 + fields including status,hints and reuse only IDs you saw.';
                } elseif (stripos($detail, 'Misconfigured filter') !== false) {
                    $hint = 'Filter rejected by Audisto. Do this next: (1) retry with ONE clause only (hint:29 or http_status:404 or status:2) — never guess host:1; (2) if you need own-domain scope use audisto_compare_crawls/overview with primary_host=true or host:<id> from a deep=1 page sample; (3) only then AND with commas (status:2,level:1). OR-lists only where supported (http_status:[301,302]). Never AND/OR keywords or !internal on pages. Call audisto_reference topic=api.';
                } elseif (stripos($detail, 'Value must be a number') !== false) {
                    $hint = 'A numeric filter got a non-number (often host:www.example.com or host:[1,2,3]). Use a single host:<id> from deep=1, or filter by url:"https://…". Never invent host:1.';
                } elseif (stripos($detail, 'only allows a single value') !== false) {
                    $hint = 'That filter key does not accept OR-lists (e.g. url:[a,b] is invalid). Pass one value per call.';
                } elseif (stripos($detail, 'Property name') !== false) {
                    $hint = 'Unknown filter property. On pages: status, level, url, host, cluster, hint, http_status — not !internal or link keys. On links: only source_page / target_page with numeric page IDs (not id_source, id_target, target, source). See audisto_reference topic=api.';
                }
            }
            throw new AudistoException($msg, $status, $hint, $path);
        }
        if ($ttl > 0 && strlen($body) < 4_000_000) {
            try {
                Db::exec('REPLACE INTO amcp_cache (k, v, expires_at) VALUES (?, ?, ?)', [$key, json_encode(['data' => $data]), Util::inSeconds($ttl)]);
                if (random_int(1, 25) === 1) ResponseCache::enforce();
            } catch (\Throwable) {}
        }
        return ['status' => $status, 'data' => $data, 'bytes' => strlen($body), 'cached' => false, 'ms' => $ms, 'url' => $url];
    }

    /** @param array<string, scalar> $query */
    /**
     * Steer LLMs away from inventing IDs/paths: point at the catalogue tool instead of guessing the next ID.
     */
    private static function notFoundHint(string $path): string
    {
        $p = '/' . trim($path, '/');
        if (preg_match('#^/2\.0/crawls/\d+/hints/?$#', $p)) {
            return 'There is no /crawls/{id}/hints collection. Prefer audisto_hint_inventory or audisto_crawl_overview for counts; then audisto_list_pages filter=hint:<id>, or page cache analyzed/hints. Do not invent /hints paths.';
        }
        if (preg_match('#^/2\.0/crawls/\d+/data/?$#', $p)) {
            return 'There is no /crawls/{id}/data. Use audisto_list_pages / audisto_list_links / dedicated tools, or audisto_get_history_data for time series. Do not invent /data.';
        }
        if (str_contains($p, '/cached') && !preg_match('#/cached/.+#', $p)) {
            return 'Pass part on audisto_get_page_cache (e.g. response/body). Bare …/cached is not a directory listing.';
        }
        // Invented top-level collections (projects, sites, domains, …) — stop ID guessing.
        if (preg_match('#^/2\.0/(projects?|sites?|domains?|accounts?|workspaces?|organizations?|orgs?|folders?)(?:/|$)#i', $p)) {
            return 'Audisto API 2.0 has no /projects (or sites/domains) collection. Do not invent IDs. Start with audisto_list_crawls (and audisto_list_histories for series). For path help: audisto_reference topic=api. Prefer dedicated MCP tools over guessing audisto_api_get paths.';
        }
        if (preg_match('#^/2\.0/crawls/\d+/pages/\d+(?:/|$)#', $p)) {
            return 'Unknown page id (or missing artefact). Discover pages with audisto_list_pages on a real crawl_id from audisto_list_crawls — do not guess page IDs.';
        }
        if (preg_match('#^/2\.0/crawls/\d+(?:/|$)#', $p)) {
            return 'Unknown crawl id or crawl sub-path. Call audisto_list_crawls first and reuse an id from that list; for settings use audisto_get_crawl. Do not increment/guess crawl IDs.';
        }
        if (preg_match('#^/2\.0/histories/\d+(?:/|$)#', $p)) {
            return 'Unknown history id or history path. Call audisto_list_histories first and reuse an id from that list. Time series: audisto_get_history_data.';
        }
        if (preg_match('#^/2\.0/[A-Za-z0-9_.\-]+#', $p) && !preg_match('#^/2\.0/(crawls|histories)(?:/|$)#', $p)) {
            return 'That API path is not a known Audisto 2.0 collection. Do not invent endpoints or IDs. Overview: audisto_list_crawls / audisto_list_histories; path map: audisto_reference topic=api. Prefer dedicated MCP tools over audisto_api_get guesses.';
        }
        return 'Resource not found. Do not guess the next id. Discover valid ids with audisto_list_crawls (crawls), audisto_list_pages (pages), audisto_list_histories (histories), or audisto_reference topic=api.';
    }

    public static function buildQuery(array $query): string
    {
        $parts = [];
        foreach ($query as $k => $v) {
            $key = rawurlencode((string)$k);
            $val = (string)$v;
            if ($k === 'filter' || $k === 'fields') {
                $parts[] = $key . '=' . self::encodeFilterFieldsValue($val);
            } else {
                $parts[] = $key . '=' . rawurlencode($val);
            }
        }
        return implode('&', $parts);
    }

    /** Encode a filter/fields value but keep :,[]"/ syntax characters literal. */
    private static function encodeFilterFieldsValue(string $v): string
    {
        return preg_replace_callback(
            '/[^A-Za-z0-9_\-.:,\\[\\]"\\/]/',
            static fn(array $m): string => rawurlencode($m[0]),
            $v
        ) ?? rawurlencode($v);
    }

    /** @return array{0:int,1:string,2:?string,3:bool} status, body, curl error, overflow */
    private function request(string $url, int $maxBytes): array
    {
        $body = '';
        $overflow = false;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_USERPWD => $this->user . ':' . $this->pass,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => max(5, Settings::int('audisto_timeout')),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'audisto-mcp/1.0 (+self-hosted)',
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | (Config::get('audisto_allow_http') ? CURLPROTO_HTTP : 0),
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, &$overflow, $maxBytes): int {
                $body .= $chunk;
                if (strlen($body) > $maxBytes) { $overflow = true; return 0; }
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = $ok === false && !$overflow ? curl_error($ch) : null;
        return [$status, $body, $err, $overflow];
    }
}
