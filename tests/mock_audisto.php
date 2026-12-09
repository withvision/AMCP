<?php
// Minimal mock of the Audisto API 2.0 for tests: php -S 127.0.0.1:8081 tests/mock_audisto.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$q = $_GET;
header('Content-Type: application/json');
$u = $_SERVER['PHP_AUTH_USER'] ?? ''; $p = $_SERVER['PHP_AUTH_PW'] ?? '';
if ($u !== 'apiuser' || $p !== 'apipass') { http_response_code(401); echo '{"error":"unauthorized"}'; return; }
file_put_contents(sys_get_temp_dir() . '/mock_audisto.log', $_SERVER['REQUEST_URI'] . "\n", FILE_APPEND);
function chunked(array $all, array $q): array {
    $size = (int)($q['chunksize'] ?? 100); $page = (int)($q['chunk'] ?? 0);
    return ['chunk' => ['total' => count($all), 'page' => $page, 'size' => $size], 'items' => array_slice($all, $page * $size, $size)];
}
function pageRow(int $cid, int $i, int $n): array {
    $external = ($cid === 2 && $i > 400) || ($cid === 1 && $i > 900);
    $pad = str_repeat('x', 100);
    $hostId = $cid === 2 ? 7 : 1;
    $hostLabel = 'www.example.com';
    $url = $external
        ? "https://www.google-analytics.com/g/collect?i=$i"
        : (($cid === 2 && $i > 10)
            ? "https://example.com/new-$i/"
            : "https://example.com/page-$i/$pad");
    $http = ($cid === 2 && $i === 1) ? 404 : 200;
    $title = $external ? '' : ('Page ' . $i . ($cid === 2 && $i === 2 ? ' changed' : ''));
    $canonical = $external ? '' : ("https://example.com/page-$i/" . ($cid === 2 && $i === 3 ? 'alt/' : ''));
    $hints = [];
    if (!$external) {
        if ($i % 3 === 0) $hints[] = ['id' => 10, 'value' => 'Missing H1'];
        if ($i % 5 === 0) $hints[] = ['id' => 20, 'value' => 'Slow Response'];
        if ($cid === 2 && $i % 7 === 0) $hints[] = ['id' => 30, 'value' => 'New Hint B'];
        if ($cid === 1 && $i % 11 === 0) $hints[] = ['id' => 40, 'value' => 'Only In A'];
    }
    return [
        'id' => $i,
        'url' => $url,
        'level' => $i === 1 ? 0 : ($i % 5),
        'status' => ['id' => $external ? 1 : 2, 'value' => $external ? 'Unprocessed' : 'Crawled'],
        'http_status' => $http,
        'indexable' => $external ? 0 : 1,
        'title' => $title,
        'canonical' => $canonical,
        'language' => 'en',
        'host' => $external
            ? ['id' => 99, 'value' => 'www.google-analytics.com']
            : ['id' => $hostId, 'value' => $hostLabel],
        'hints' => $hints,
        'clusters' => [['id' => 1, 'value' => 'internal']],
        'checks' => ['failed' => [], 'passed' => []],
        'download_time' => '2026-01-01T00:00:00Z',
    ];
}
function allPages(int $cid): array {
    $n = $cid === 2 ? 450 : 1000;
    $all = [];
    for ($i = 1; $i <= $n; $i++) $all[] = pageRow($cid, $i, $n);
    return $all;
}
function filterPages(array $all, string $filter): array {
    if ($filter === '') return $all;
    return array_values(array_filter($all, static function ($r) use ($filter) {
        foreach (preg_split('/,(?![^\[]*\])/', $filter) ?: [] as $part) {
            $part = trim($part);
            if ($part === '') continue;
            if (!preg_match('/^([A-Za-z0-9_]+):(.*)$/', $part, $fm)) return false;
            $k = $fm[1]; $v = trim($fm[2]);
            if (preg_match('/^"(.*)"$/', $v, $qm)) $v = $qm[1];
            if ($k === 'http_status') {
                if ((string)(int)$r['http_status'] !== $v) return false;
            } elseif ($k === 'status') {
                if ((string)(int)$r['status']['id'] !== $v) return false;
            } elseif ($k === 'host') {
                if ((string)(int)$r['host']['id'] !== $v) return false;
            } elseif ($k === 'indexable') {
                if ((string)(int)$r['indexable'] !== $v) return false;
            } elseif ($k === 'level') {
                if ((string)(int)$r['level'] !== $v) return false;
            } elseif ($k === 'hint') {
                $ok = false;
                foreach ($r['hints'] as $h) if ((string)(int)$h['id'] === $v) { $ok = true; break; }
                if (!$ok) return false;
            } elseif ($k === 'url') {
                if (!str_contains((string)$r['url'], $v) && $r['url'] !== $v) return false;
            }
        }
        return true;
    }));
}
if ($path === '/2.0/crawls') {
    echo json_encode(chunked([
        ['id' => 1, 'name' => 'Example crawl', 'status' => ['id' => 2, 'value' => 'Finished']],
        ['id' => 2, 'name' => 'Other, crawl: "x"', 'status' => ['id' => 2, 'value' => 'Finished']],
    ], $q)); return;
}
if (preg_match('#^/2\.0/crawls/(\d+)$#', $path, $m)) {
    $cid = (int)$m[1];
    echo json_encode(['id' => $cid, 'name' => $cid === 1 ? 'Example crawl' : 'Other crawl', 'status' => ['id' => 2, 'value' => 'Finished']]); return;
}
if (preg_match('#^/2\.0/crawls/(\d+)/pages$#', $path, $m)) {
    $cid = (int)$m[1];
    $all = filterPages(allPages($cid), (string)($q['filter'] ?? ''));
    $size = (int)($q['chunksize'] ?? 100);
    $page = (int)($q['chunk'] ?? 0);
    $slice = array_slice($all, $page * $size, $size);
    // Quirk: unfiltered crawl 2, first page with chunksize≥200 → only 199 items while total stays full.
    if ($cid === 2 && ($q['filter'] ?? '') === '' && $page === 0 && $size >= 200) {
        $slice = array_slice($all, 0, 199);
    }
    // Strip nested hints unless deep=1 or fields mention hints
    $deep = !empty($q['deep']);
    $fields = (string)($q['fields'] ?? '');
    $wantHints = $deep || str_contains($fields, 'hints');
    if (!$wantHints) {
        foreach ($slice as &$row) unset($row['hints'], $row['clusters'], $row['checks']);
        unset($row);
    }
    echo json_encode(['chunk' => ['total' => count($all), 'page' => $page, 'size' => $size], 'items' => $slice]); return;
}
if (preg_match('#^/2\.0/crawls/(\d+)/pages/(\d+)$#', $path, $m)) {
    $row = pageRow((int)$m[1], (int)$m[2], 1000);
    echo json_encode($row); return;
}
if (preg_match('#^/2\.0/crawls/(\d+)/pages/(\d+)/cached/(.+)$#', $path, $m)) {
    echo json_encode(['body' => str_repeat('<p>hello</p>', 5000)]); return;
}
if (preg_match('#^/2\.0/crawls/(\d+)/links$#', $path, $m)) {
    $items = [
        ['id' => 1, 'id_source' => 1, 'id_target' => 2, 'type' => ['id' => 1, 'value' => 'a'], 'reach' => 0],
        ['id' => 2, 'id_source' => 3, 'id_target' => 1, 'type' => ['id' => 1, 'value' => 'a'], 'reach' => 0],
    ];
    $filter = (string)($q['filter'] ?? '');
    if (preg_match('/source_page:(\d+)/', $filter, $fm)) {
        $items = array_values(array_filter($items, static fn($r) => (int)$r['id_source'] === (int)$fm[1]));
    }
    if (preg_match('/target_page:(\d+)/', $filter, $fm)) {
        $items = array_values(array_filter($items, static fn($r) => (int)$r['id_target'] === (int)$fm[1]));
    }
    echo json_encode(chunked($items, $q)); return;
}
if (preg_match('#^/2\.0/crawls/(\d+)/checks/alerts$#', $path, $m)) {
    $cid = (int)$m[1];
    $items = $cid === 2
        ? [['id' => 1, 'id_check' => 1, 'num_failed' => 12, 'creation_date' => '2026-01-02T00:00:00Z']]
        : [];
    echo json_encode(chunked($items, $q)); return;
}
if (preg_match('#^/2\.0/crawls/(\d+)/checks$#', $path, $m)) {
    $cid = (int)$m[1];
    $items = [
        ['id' => 1, 'refid' => 'chk_status', 'name' => 'HTTP 200', 'critical' => true, 'failed' => $cid === 2 ? 5 : 1, 'passed' => 100],
        ['id' => 2, 'refid' => 'chk_title', 'name' => 'Has title', 'critical' => false, 'failed' => $cid === 2 ? 0 : 3, 'passed' => 90],
        ['id' => 3, 'refid' => 'chk_new', 'name' => 'Only B', 'critical' => false, 'failed' => $cid === 2 ? 2 : 0, 'passed' => 50],
    ];
    echo json_encode(chunked($items, $q)); return;
}
if ($path === '/2.0/histories/5/clusters/!root/2') { echo json_encode(['type' => ['id' => 2, 'value' => 'HTTP Status'], 'items' => [['id' => 1, 'value' => 200, 'aggregated' => 10], ['id' => 2, 'value' => 404, 'aggregated' => 2]]]); return; }
if ($path === '/2.0/slow') { sleep(1); echo '{}'; return; }
http_response_code(404); echo '{"error":"not found"}';
