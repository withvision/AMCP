<?php
/**
 * End-to-end test against a running instance (see tests/README.md).
 *   BASE=http://127.0.0.1:8080 ADMIN=admin@example.com PASS=... php tests/e2e.php
 * Requires the mock Audisto server (tests/mock_audisto.php, user apiuser / apipass) configured as base URL.
 */
$base = rtrim(getenv('BASE') ?: 'http://127.0.0.1:8080', '/');
$admin = getenv('ADMIN') ?: 'admin@example.com';
$pass = getenv('PASS') ?: 'supersecret123';
$jar = tempnam(sys_get_temp_dir(), 'jar');
$fails = 0; $n = 0;
function check(string $name, bool $ok, string $extra = ''): void { global $fails, $n; $n++; if (!$ok) $fails++; echo ($ok ? "  ok   " : "  FAIL ") . $name . ($ok ? '' : "  -> $extra") . "\n"; }
function http(string $method, string $url, array $opt = []): array {
    global $jar;
    $ch = curl_init($url);
    $h = $opt['headers'] ?? [];
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 30]);
    if (isset($opt['json'])) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($opt['json'])); $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_HTTPHEADER, $h); }
    if (isset($opt['form'])) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($opt['form']));
    $r = curl_exec($ch);
    $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $hdr = substr((string)$r, 0, $hs); $body = substr((string)$r, $hs);
    $hm = [];
    foreach (explode("\r\n", $hdr) as $l) if (str_contains($l, ':')) { [$k, $v] = explode(':', $l, 2); $hm[strtolower(trim($k))] = trim($v); }
    return ['status' => $status, 'headers' => $hm, 'body' => $body, 'json' => json_decode($body, true)];
}
function csrf(string $html): string { preg_match('/name="_csrf" value="([^"]+)"/', $html, $m); return $m[1] ?? ''; }
function mcp(string $token, string $method, array $params = [], int $id = 1): array {
    global $base;
    $r = http('POST', "$base/mcp", ['headers' => ["Authorization: Bearer $token", 'Accept: application/json, text/event-stream'], 'json' => ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => (object)$params]]);
    return $r;
}
function tool(string $token, string $name, array $args = []): array { $r = mcp($token, 'tools/call', ['name' => $name, 'arguments' => (object)$args]); return $r['json']['result'] ?? ['_raw' => $r]; }

echo "== admin login & setup\n";
$r = http('GET', "$base/admin/login"); check('login page renders', $r['status'] === 200 && str_contains($r['body'], 'csrf') && str_contains($r['body'], 'name="website"'));
$tok = csrf($r['body']);
$r = http('POST', "$base/admin/login", ['form' => ['_csrf' => $tok, 'email' => $admin, 'password' => $pass, 'website' => 'http://bot.example']]);
check('honeypot rejected', $r['status'] === 200 && str_contains($r['body'], 'Invalid'), substr($r['body'], 0, 200));
$r = http('GET', "$base/admin/login"); $tok = csrf($r['body']);
$r = http('POST', "$base/admin/login", ['form' => ['_csrf' => $tok, 'email' => $admin, 'password' => 'wrong']]); check('bad password rejected', $r['status'] === 200 && str_contains($r['body'], 'Invalid'));
$r = http('GET', "$base/admin/login"); $tok = csrf($r['body']);
$r = http('POST', "$base/admin/login", ['form' => ['_csrf' => $tok, 'email' => $admin, 'password' => $pass]]); check('login ok -> redirect', $r['status'] === 302, (string)$r['status']);
foreach (['', '/connection', '/access', '/playground', '/logs', '/settings', '/users', '/system', '/profile'] as $p) {
    $r = http('GET', "$base/admin$p"); check("admin$p renders", $r['status'] === 200 && str_contains($r['body'], 'Audisto MCP'), (string)$r['status'] . substr($r['body'], 0, 300));
}
$r = http('GET', "$base/admin/connection"); $tok = csrf($r['body']);
$r = http('POST', "$base/admin/connection", ['form' => ['_csrf' => $tok, 'audisto_user' => 'apiuser', 'audisto_pass' => 'apipass']]); check('save connection', $r['status'] === 302);
$r = http('POST', "$base/admin/connection/test", ['headers' => ["X-CSRF-Token: $tok", 'HX-Request: true']]); check('connection test ok', str_contains($r['body'], 'Connection successful'), substr($r['body'], 0, 300));
$r = http('POST', "$base/admin/connection/test", ['headers' => ['HX-Request: true']]); check('csrf enforced on htmx post', $r['status'] === 403);

$r = http('GET', "$base/admin/access"); $tok = csrf($r['body']);
$r = http('POST', "$base/admin/access", ['form' => ['_csrf' => $tok, 'action' => 'create_token', 'name' => 'e2e', 'expires_days' => 0, 'output_format' => '']]);
$r = http('GET', "$base/admin/access"); preg_match('/amcp_pat_[A-Za-z0-9_\-]+/', $r['body'], $m); $T = $m[0] ?? '';
check('token created & shown once', $T !== '');
$r = http('GET', "$base/admin/access"); check('token not shown again', !str_contains($r['body'], $T));
$r = http('POST', "$base/admin/access", ['form' => ['_csrf' => $tok, 'action' => 'create_token', 'name' => 'json-token', 'expires_days' => 0, 'output_format' => 'json']]);
$r = http('GET', "$base/admin/access"); preg_match('/amcp_pat_[A-Za-z0-9_\-]+/', $r['body'], $m); $TJ = $m[0] ?? '';

echo "== MCP basics\n";
$r = http('POST', "$base/mcp", ['json' => ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']]);
check('no token -> 401 + WWW-Authenticate', $r['status'] === 401 && str_contains($r['headers']['www-authenticate'] ?? '', 'resource_metadata='), json_encode($r['headers']));
$r = mcp('amcp_pat_bogus', 'ping'); check('bad token -> 401', $r['status'] === 401);
$r = mcp($T, 'server/discover');
$disc = $r['json']['result'] ?? [];
$metaInfo = $disc['_meta']['io.modelcontextprotocol/serverInfo'] ?? [];
check(
    'server/discover',
    ($disc['resultType'] ?? '') === 'complete'
        && in_array('2026-07-28', $disc['supportedVersions'] ?? [], true)
        && in_array('2025-06-18', $disc['supportedVersions'] ?? [], true)
        && ($disc['cacheScope'] ?? '') === 'private'
        && isset($disc['ttlMs'], $disc['capabilities']['tools'])
        && ($disc['capabilities']['tools']['listChanged'] ?? null) === true
        && ($metaInfo['name'] ?? '') === 'audisto-mcp'
        && isset($metaInfo['version'])
        && !isset($disc['serverInfo'])
        && !isset($metaInfo['title']),
    $r['body']
);
$r = mcp($T, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => new stdClass(), 'clientInfo' => ['name' => 't', 'version' => '1']]);
check('initialize', ($r['json']['result']['protocolVersion'] ?? '') === '2025-06-18' && isset($r['json']['result']['capabilities']['tools']), $r['body']);
$r = mcp($T, 'initialize', ['protocolVersion' => '2026-07-28', 'capabilities' => new stdClass(), 'clientInfo' => ['name' => 't', 'version' => '1']]);
check('initialize 2026-07-28', ($r['json']['result']['protocolVersion'] ?? '') === '2026-07-28', $r['body']);
$r = mcp($T, 'initialize', ['protocolVersion' => '2099-01-01', 'capabilities' => new stdClass(), 'clientInfo' => ['name' => 't', 'version' => '1']]);
check('initialize unknown version -> stable default', ($r['json']['result']['protocolVersion'] ?? '') === '2025-06-18', $r['body']);
check('initialize serverInfo has no title', !isset($r['json']['result']['serverInfo']['title']), json_encode($r['json']['result']['serverInfo'] ?? null));
$r = http('POST', "$base/mcp", ['headers' => ["Authorization: Bearer $T"], 'json' => ['jsonrpc' => '2.0', 'method' => 'notifications/initialized']]); check('notification -> 202', $r['status'] === 202, (string)$r['status']);
$r = http('GET', "$base/mcp", ['headers' => ["Authorization: Bearer $T"]]); check('GET /mcp -> 405', $r['status'] === 405);
$r = mcp($T, 'tools/list'); $tools = array_column($r['json']['result']['tools'] ?? [], 'name');
check('tools/list has 15 tools (compare on by default)', count($tools) === 15 && in_array('audisto_compare_crawls', $tools, true), (string)count($tools) . ' ' . json_encode($tools));
$r = mcp($T, 'nope'); check('unknown method -> -32601', ($r['json']['error']['code'] ?? 0) === -32601);
$r = http('POST', "$base/mcp", ['headers' => ["Authorization: Bearer $T"], 'json' => 'garbage']); check('non-object body -> error', in_array($r['status'], [400, 200], true));

echo "== tools\n";
$res = tool($T, 'audisto_list_crawls');
$txt = $res['content'][0]['text'] ?? '';
check('list_crawls returns TOON table', str_contains($txt, 'items[2]') && str_contains($txt, 'chunk:'), $txt);
check('TOON quotes special chars', str_contains($txt, '"Other, crawl: \"x\""'), $txt);
$res = tool($TJ, 'audisto_list_crawls'); $txt = $res['content'][0]['text'] ?? '';
check('per-token JSON override', str_starts_with(ltrim($txt), '{') && json_decode($txt, true) !== null, $txt);
$tokS = csrf(http('GET', "$base/admin/settings")['body']);
$setForm = fn(array $o) => ['_csrf' => $tokS, 'output_format' => 'toon', 'default_lang' => 'en', 'log_enabled' => 1, 'oauth_dcr_enabled' => 1, 'audisto_base_url' => 'http://x', 'display_timezone' => 'server', 'sidebar_brand' => 'logo', 'crawl_diff_max_pages' => 5000] + $o;
http('POST', "$base/admin/settings", ['form' => $setForm(['max_output_chars' => 5000, 'max_chunk_size' => 200])]);
$res = tool($T, 'audisto_list_pages', ['crawl_id' => 1, 'chunk_size' => 5000]);
$txt = $res['content'][0]['text'] ?? '';
check('chunk_size clamped with warning', str_contains($txt, 'clamped to 200'), substr($txt, -400));
check('output trimmed to budget with warning', str_contains($txt, 'Output size limit reached') && mb_strlen($txt) <= 6500, (string)mb_strlen($txt));
http('POST', "$base/admin/settings", ['form' => $setForm(['max_output_chars' => 60000, 'max_chunk_size' => 200])]);
check('next-chunk hint present', str_contains($txt, '_next'), substr($txt, -300));
$res = tool($T, 'audisto_compare_crawls', ['crawl_id_a' => 1, 'crawl_id_b' => 2, 'mode' => 'urls', 'sample_limit' => 5]);
$ctxt = $res['content'][0]['text'] ?? '';
check('compare crawls returns counts', !($res['isError'] ?? false) && (str_contains($ctxt, 'only_in_a') || str_contains($ctxt, 'pages_a')), substr($ctxt, 0, 400));
// Mock crawl 2: short first page (199) but total 450 — must not stop at 199
check('compare paginates past short first page', (bool)preg_match('/pages_b:\s*44[0-9]/', $ctxt) || (bool)preg_match('/"pages_b":\s*44[0-9]/', $ctxt), substr($ctxt, 0, 500));
$res = tool($T, 'audisto_compare_crawls', ['crawl_id_a' => 1, 'crawl_id_b' => 2, 'mode' => 'urls', 'primary_host' => true, 'preset' => 'crawled', 'sample_limit' => 3]);
$ctxt = $res['content'][0]['text'] ?? '';
check('compare primary_host resolves', !($res['isError'] ?? false) && (str_contains($ctxt, 'primary_host') || str_contains($ctxt, 'host:')), substr($ctxt, 0, 500));
$res = tool($T, 'audisto_compare_crawls', ['crawl_id_a' => 1, 'crawl_id_b' => 2, 'mode' => 'title_canonical', 'primary_host' => true, 'sample_limit' => 5]);
$ctxt = $res['content'][0]['text'] ?? '';
check('compare title_canonical mode', !($res['isError'] ?? false) && (str_contains($ctxt, 'title') || str_contains($ctxt, 'changed') || str_contains($ctxt, 'pages_a')), substr($ctxt, 0, 500));
http('POST', "$base/admin/settings", ['form' => $setForm(['max_output_chars' => 60000, 'max_chunk_size' => 200])]); // checkbox off → disable compare
$r = mcp($T, 'tools/list');
check('compare tool gone when disabled', !in_array('audisto_compare_crawls', array_column($r['json']['result']['tools'] ?? [], 'name'), true));
http('POST', "$base/admin/settings", ['form' => $setForm(['crawl_diff_enabled' => 1, 'crawl_diff_max_pages' => 5000, 'max_output_chars' => 60000, 'max_chunk_size' => 200])]);
check('compare tool back when re-enabled', in_array('audisto_compare_crawls', array_column(mcp($T, 'tools/list')['json']['result']['tools'] ?? [], 'name'), true));
$res = tool($T, 'audisto_list_pages', ['crawl_id' => 1, 'chunk_size' => 3, 'chunk' => 2, 'filter' => 'status:2,level:1', 'fields' => 'id,url']);
$log = file_get_contents(sys_get_temp_dir() . '/mock_audisto.log');
check(
    'query params forwarded (filter/fields keep :,)',
    str_contains($log, 'chunk=2') && str_contains($log, 'chunksize=3')
        && str_contains($log, 'filter=status:2,level:1') && str_contains($log, 'fields=id,url')
        && str_contains($log, 'output=json')
        && !str_contains($log, 'filter=status%3A') && !str_contains($log, 'fields=id%2C'),
    substr($log, -400)
);
$bq = \AudistoMcp\Audisto\Client::buildQuery(['filter' => 'host:1,hint:29', 'fields' => 'id,url,http_status', 'chunk' => 0]);
check('buildQuery keeps filter AND commas', str_contains($bq, 'filter=host:1,hint:29') && str_contains($bq, 'fields=id,url,http_status'), $bq);
$res = tool($T, 'audisto_list_pages', ['crawl_id' => 1, 'filter' => 'indexable:0']);
check('indexable:0 rejected locally', !empty($res['isError']) && str_contains($res['content'][0]['text'] ?? '', 'indexable:0'), json_encode($res));
$res = tool($T, 'audisto_list_pages', ['crawl_id' => 1, 'filter' => 'status:0']);
check('status:0 rejected locally', !empty($res['isError']) && str_contains($res['content'][0]['text'] ?? '', 'status:0'), json_encode($res));
$res = tool($T, 'audisto_list_pages', ['crawl_id' => 1, 'filter' => 'status:4']);
check('status:4 rejected locally', !empty($res['isError']) && str_contains($res['content'][0]['text'] ?? '', 'status:4'), json_encode($res));
$res = tool($T, 'audisto_list_pages', ['crawl_id' => 1, 'filter' => 'status:2 AND level:1']);
check('AND filter rejected locally', !empty($res['isError']) && str_contains($res['content'][0]['text'] ?? '', 'AND'), json_encode($res));
$res = tool($T, 'audisto_list_pages', ['crawl_id' => 1, 'filter' => 'status:2 level:1']);
check('space-separated filter rejected locally', !empty($res['isError']) && str_contains($res['content'][0]['text'] ?? '', 'commas'), json_encode($res));
$res = tool($T, 'audisto_list_pages', ['crawl_id' => 1, 'filter' => 'host:www.example.com']);
check('host:hostname rejected locally', !empty($res['isError']) && str_contains($res['content'][0]['text'] ?? '', 'host:'), json_encode($res));
$res = tool($T, 'audisto_list_pages', ['crawl_id' => 1, 'filter' => 'host:[0,1,2],content_class:1']);
check('host:[list] rejected locally', !empty($res['isError']) && str_contains($res['content'][0]['text'] ?? '', 'host:['), json_encode($res));
$res = tool($T, 'audisto_list_pages', ['crawl_id' => 1, 'filter' => 'url:[a,b]']);
check('url:[list] rejected locally', !empty($res['isError']) && str_contains($res['content'][0]['text'] ?? '', 'url:['), json_encode($res));
$res = tool($T, 'audisto_list_pages', ['crawl_id' => 1, 'filter' => 'cluster:!internal']);
check('cluster:!internal rejected locally', !empty($res['isError']) && str_contains($res['content'][0]['text'] ?? '', '!internal'), json_encode($res));
$res = tool($T, 'audisto_list_pages', ['crawl_id' => 1, 'filter' => 'status:404']);
check('status:HTTP rejected locally', !empty($res['isError']) && str_contains($res['content'][0]['text'] ?? '', 'http_status'), json_encode($res));
$res = tool($T, 'audisto_list_pages', ['crawl_id' => 1, 'filter' => 'content_class:0']);
check('content_class:0 rejected locally', !empty($res['isError']) && str_contains($res['content'][0]['text'] ?? '', 'content_class:0'), json_encode($res));
$res = tool($T, 'audisto_crawl_overview', ['crawl_id' => 1, 'hint_sample_pages' => 50, 'sample_limit' => 5]);
$ov = $res['content'][0]['text'] ?? '';
check('crawl overview returns hints/pages', !($res['isError'] ?? false) && (str_contains($ov, 'hints') || str_contains($ov, 'crawl_id')), substr($ov, 0, 400));
$res = tool($T, 'audisto_hint_inventory', ['crawl_id' => 1, 'max_pages' => 80, 'sample_urls_per_hint' => 2]);
$hi = $res['content'][0]['text'] ?? '';
check('hint inventory has counts note', !($res['isError'] ?? false) && str_contains($hi, 'hint') && (str_contains($hi, 'list_pages') || str_contains($hi, 'filter')), substr($hi, 0, 500));
$res = tool($T, 'audisto_explain_url', ['crawl_id' => 1, 'page_id' => 3]);
$ex = $res['content'][0]['text'] ?? '';
check('explain url returns page', !($res['isError'] ?? false) && (str_contains($ex, 'page_id') || str_contains($ex, 'url')), substr($ex, 0, 400));
$res = tool($T, 'audisto_compare_signals', ['crawl_id_a' => 1, 'crawl_id_b' => 2, 'what' => 'both', 'max_pages' => 60]);
$cs = $res['content'][0]['text'] ?? '';
check('compare signals returns diffs', !($res['isError'] ?? false) && (str_contains($cs, 'monitoring') || str_contains($cs, 'hints')), substr($cs, 0, 500));
$res = tool($T, 'audisto_api_get', ['path' => '/2.0/crawls/1/hints']);
check('fake /hints path errors', !empty($res['isError']), json_encode($res));
$res = tool($T, 'audisto_get_history_data', ['history_id' => 5, 'cluster_ref' => '!root', 'aggregate_id' => 2, 'deep' => true]);
check('history data path with !root', str_contains($res['content'][0]['text'] ?? '', 'HTTP Status'), json_encode($res));
$res = tool($T, 'audisto_get_page_cache', ['crawl_id' => 1, 'page_id' => 3]);
$txt = $res['content'][0]['text'] ?? '';
check('cache without part lists catalog locally', str_contains($txt, 'response/body') && !($res['isError'] ?? false), substr($txt, 0, 300));
$res = tool($T, 'audisto_get_page_cache', ['crawl_id' => 1, 'page_id' => 3, 'part' => 'response/body', 'max_chars' => 600]);
check('cached part truncated', str_contains($res['content'][0]['text'] ?? '', 'truncated'), substr(json_encode($res), 0, 300));
$res = tool($T, 'audisto_get_page_cache', ['crawl_id' => 1, 'page_id' => 3, 'part' => '../../etc']);
check('invalid enum rejected', !empty($res['isError']));
$res = tool($T, 'audisto_api_get', ['path' => '/2.0/crawls', 'query' => ['chunk_size' => 1]]); check('generic GET', str_contains($res['content'][0]['text'] ?? '', 'Example crawl'));
$res = tool($T, 'audisto_api_get', ['path' => '/etc/passwd']); check('generic path validated', !empty($res['isError']));
$res = tool($T, 'audisto_api_get', ['path' => '/2.0/crawls/../../x']); check('path traversal rejected', !empty($res['isError']));
$res = tool($T, 'audisto_api_get', ['path' => '/2.0/doesnotexist']); check('404 mapped to tool error', !empty($res['isError']) && str_contains($res['content'][0]['text'], 'Not found'), json_encode($res));
$res = tool($T, 'audisto_list_pages', []); check('missing arg -> isError', !empty($res['isError']) && str_contains($res['content'][0]['text'], 'crawl_id'));
$res = tool($T, 'audisto_reference'); check('reference overview', str_contains($res['content'][0]['text'] ?? '', 'workflows') || str_contains($res['content'][0]['text'] ?? '', 'design_clusters'), substr($res['content'][0]['text'] ?? '', 0, 200));
$res = tool($T, 'audisto_reference', ['topic' => 'api']); check('reference api', str_contains($res['content'][0]['text'] ?? '', 'history_aggregates'));
$res = tool($T, 'audisto_reference', ['topic' => 'clusters']); check('reference clusters', str_contains($res['content'][0]['text'] ?? '', 'CLUSTER') && str_contains($res['content'][0]['text'] ?? '', 'REFID'), substr($res['content'][0]['text'] ?? '', 0, 200));
$res = tool($T, 'nonexistent'); check('unknown tool -> isError', !empty($res['isError']));

echo "== OAuth 2.1\n";
$r = http('GET', "$base/.well-known/oauth-protected-resource"); check('protected resource metadata', ($r['json']['resource'] ?? '') === "$base/mcp" && ($r['json']['authorization_servers'][0] ?? '') === $base, $r['body']);
$r = http('GET', "$base/.well-known/oauth-authorization-server"); $as = $r['json'];
check('AS metadata: S256 + DCR + endpoints', ($as['code_challenge_methods_supported'] ?? []) === ['S256'] && isset($as['registration_endpoint'], $as['token_endpoint'], $as['authorization_endpoint']), $r['body']);
$r = http('POST', "$base/oauth/register", ['json' => ['client_name' => 'E2E Client', 'redirect_uris' => ['javascript:alert(1)']]]); check('DCR rejects bad redirect', $r['status'] === 400);
$r = http('POST', "$base/oauth/register", ['json' => ['client_name' => 'E2E Client', 'redirect_uris' => ['http://localhost:9999/cb']]]); $cid = $r['json']['client_id'] ?? '';
check('DCR creates client', $r['status'] === 201 && $cid !== '', $r['body']);
$verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
$challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
$q = http_build_query(['response_type' => 'code', 'client_id' => $cid, 'redirect_uri' => 'http://localhost:9999/cb', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 'xyz', 'resource' => "$base/mcp"]);
// not logged in -> login redirect (separate cookie jar)
$saved = file_get_contents($jar); file_put_contents($jar, '');
$r = http('GET', "$base/oauth/authorize?$q"); check('authorize requires login', $r['status'] === 302 && str_contains($r['headers']['location'] ?? '', '/admin/login'), json_encode($r['headers']));
file_put_contents($jar, $saved);
$r = http('GET', "$base/oauth/authorize?" . str_replace('S256', 'plain', $q)); check('plain PKCE rejected', str_contains($r['headers']['location'] ?? '', 'error=invalid_request'), json_encode($r['headers']));
$r = http('GET', "$base/oauth/authorize?" . str_replace(urlencode('http://localhost:9999/cb'), urlencode('http://evil.example/cb'), $q)); check('unregistered redirect_uri -> error page, no redirect', $r['status'] === 400 && !isset($r['headers']['location']));
$r = http('GET', "$base/oauth/authorize?$q"); check('consent page', $r['status'] === 200 && str_contains($r['body'], 'E2E Client'), (string)$r['status']);
$form = ['_csrf' => csrf($r['body']), 'decision' => 'allow'] + ['client_id' => $cid, 'redirect_uri' => 'http://localhost:9999/cb', 'response_type' => 'code', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 'xyz', 'resource' => "$base/mcp"];
$r = http('POST', "$base/oauth/authorize", ['form' => $form]);
$loc = $r['headers']['location'] ?? ''; parse_str((string)parse_url($loc, PHP_URL_QUERY), $cb);
check('allow -> redirect with code, state, iss', $r['status'] === 302 && !empty($cb['code']) && ($cb['state'] ?? '') === 'xyz' && ($cb['iss'] ?? '') === $base, $loc);
$tokReq = fn(array $f) => http('POST', "$base/oauth/token", ['form' => $f]);
$r = $tokReq(['grant_type' => 'authorization_code', 'client_id' => $cid, 'code' => $cb['code'], 'redirect_uri' => 'http://localhost:9999/cb', 'code_verifier' => str_repeat('a', 50)]); check('wrong PKCE verifier rejected', ($r['json']['error'] ?? '') === 'invalid_grant', $r['body']);
// (the failed attempt does not burn the code)
$r = $tokReq(['grant_type' => 'authorization_code', 'client_id' => $cid, 'code' => $cb['code'], 'redirect_uri' => 'http://localhost:9999/cb', 'code_verifier' => $verifier]);
$AT = $r['json']['access_token'] ?? ''; $RT = $r['json']['refresh_token'] ?? '';
check('token exchange', $r['status'] === 200 && str_starts_with($AT, 'amcp_at_') && $RT !== '' && ($r['json']['token_type'] ?? '') === 'Bearer', $r['body']);
$res = tool($AT, 'audisto_list_crawls'); check('MCP call with OAuth access token', str_contains($res['content'][0]['text'] ?? '', 'Example crawl'), json_encode($res));
$r = $tokReq(['grant_type' => 'authorization_code', 'client_id' => $cid, 'code' => $cb['code'], 'redirect_uri' => 'http://localhost:9999/cb', 'code_verifier' => $verifier]); check('code reuse rejected', ($r['json']['error'] ?? '') === 'invalid_grant');
$r = mcp($AT, 'ping'); check('code reuse revokes issued tokens', $r['status'] === 401, (string)$r['status']);

// fresh flow for refresh rotation
$verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
$challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
$q2 = http_build_query(['response_type' => 'code', 'client_id' => $cid, 'redirect_uri' => 'http://localhost:9999/cb', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256']);
$r = http('GET', "$base/oauth/authorize?$q2");
$r = http('POST', "$base/oauth/authorize", ['form' => ['_csrf' => csrf($r['body']), 'decision' => 'allow', 'client_id' => $cid, 'redirect_uri' => 'http://localhost:9999/cb', 'response_type' => 'code', 'code_challenge' => $challenge, 'code_challenge_method' => 'S256']]);
parse_str((string)parse_url($r['headers']['location'] ?? '', PHP_URL_QUERY), $cb2);
$r = $tokReq(['grant_type' => 'authorization_code', 'client_id' => $cid, 'code' => $cb2['code'], 'redirect_uri' => 'http://localhost:9999/cb', 'code_verifier' => $verifier]);
$AT2 = $r['json']['access_token'] ?? ''; $RT2 = $r['json']['refresh_token'] ?? '';
$r = $tokReq(['grant_type' => 'refresh_token', 'client_id' => $cid, 'refresh_token' => $RT2]); $AT3 = $r['json']['access_token'] ?? ''; $RT3 = $r['json']['refresh_token'] ?? '';
check('refresh rotates tokens', $r['status'] === 200 && $RT3 !== '' && $RT3 !== $RT2, $r['body']);
check('new access token works', mcp($AT3, 'ping')['status'] === 200);
$r = $tokReq(['grant_type' => 'refresh_token', 'client_id' => $cid, 'refresh_token' => $RT2]); check('old refresh token reuse rejected', ($r['json']['error'] ?? '') === 'invalid_grant', $r['body']);
check('reuse detection revokes whole grant', mcp($AT3, 'ping')['status'] === 401);
$r = $tokReq(['grant_type' => 'password', 'client_id' => $cid]); check('unsupported grant', ($r['json']['error'] ?? '') === 'unsupported_grant_type');

echo "== revoke endpoint & token admin\n";
$r = http('GET', "$base/admin/access"); $tok = csrf($r['body']); $accessPage = $r['body'];
check('OAuth grants listed in admin', str_contains($r['body'], 'E2E Client'));
$r = http('POST', "$base/oauth/revoke", ['form' => ['token' => $TJ]]); check('revoke endpoint answers 200', $r['status'] === 200);
preg_match('/json-token.*?name="action" value="revoke_token"><input type="hidden" name="id" value="(\d+)"/s', $accessPage, $idm);
$r = http('POST', "$base/admin/access", ['form' => ['_csrf' => $tok, 'action' => 'revoke_token', 'id' => $idm[1] ?? 0]]);
check('revoked personal token no longer works', mcp($TJ, 'ping')['status'] === 401);
$r = http('GET', "$base/admin/stats.json?days=7"); check('stats json', is_array($r['json']['labels'] ?? null) && count($r['json']['labels']) === 7 && array_sum($r['json']['calls']) > 5, $r['body']);
$r = http('GET', "$base/admin/logs?kind=mcp"); check('logs page', $r['status'] === 200 && str_contains($r['body'], 'tools/call'));
$r = http('POST', "$base/admin/playground/run", ['headers' => ["X-CSRF-Token: $tok", 'HX-Request: true'], 'form' => ['tool' => 'audisto_list_crawls', 'args' => '{}']]); check('playground run + savings', str_contains($r['body'], 'TOON saving'), substr($r['body'], 0, 300));

echo "\n$n checks, $fails failed\n";
exit($fails ? 1 : 0);
