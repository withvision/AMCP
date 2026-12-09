<?php
declare(strict_types=1);
namespace AudistoMcp\Audisto;

use AudistoMcp\Core\Settings;

/**
 * Higher-level read helpers that combine a few Audisto GETs so LLMs need fewer round-trips.
 * Still read-only; list_pages with deep=1 remains available for full URL lists.
 */
final class Insights
{
    /**
     * @return array{data:array,warnings:list<string>,meta:array}
     */
    public static function crawlOverview(Client $client, array $a): array
    {
        $warnings = [];
        $crawlId = (int)($a['crawl_id'] ?? 0);
        if ($crawlId <= 0) {
            $crawlId = self::latestCrawlId($client, $warnings);
        }

        $crawlRes = $client->get('/2.0/crawls/' . $crawlId, [], 0);
        $crawl = is_array($crawlRes['data']) ? $crawlRes['data'] : ['id' => $crawlId];

        $sampleLimit = max(3, min(20, (int)($a['sample_limit'] ?? 8)));
        $pagesQuery = [
            'fields' => 'id,url,level,status,http_status',
            'chunk' => 0,
            'chunksize' => min(50, max($sampleLimit, Settings::int('default_chunk_size'))),
        ];
        if (!empty($a['primary_host'])) {
            try {
                [$hostId] = CrawlCompare::resolvePrimaryHostPublic($client, $crawlId, $warnings);
                if ($hostId > 0) $pagesQuery['filter'] = 'host:' . $hostId;
            } catch (\Throwable) {
                // optional scope
            }
        }
        $pagesRes = $client->get('/2.0/crawls/' . $crawlId . '/pages', $pagesQuery, 0);
        $pageItems = self::listItems($pagesRes['data']);
        $apiTotal = self::chunkTotal($pagesRes['data']);

        $hintInv = self::hintInventory($client, [
            'crawl_id' => $crawlId,
            'max_pages' => min(300, max(50, (int)($a['hint_sample_pages'] ?? 150))),
            'sample_urls_per_hint' => 2,
            'filter' => $pagesQuery['filter'] ?? '',
        ]);
        foreach ($hintInv['warnings'] as $w) $warnings[] = $w;

        $monitoring = null;
        if (!array_key_exists('include_monitoring', $a) || !empty($a['include_monitoring'])) {
            try {
                $monitoring = self::monitoringSnapshot($client, $crawlId);
            } catch (AudistoException $e) {
                $warnings[] = 'Monitoring not available for this crawl (' . $e->getMessage() . '). Skip or book Audisto Monitoring.';
            }
        }

        $topHints = array_slice($hintInv['data']['hints'] ?? [], 0, 10);
        $failedChecks = [];
        if (is_array($monitoring)) {
            foreach ($monitoring['checks'] as $c) {
                if ((int)($c['failed'] ?? 0) > 0) $failedChecks[] = $c;
            }
            usort($failedChecks, static fn($x, $y) => ((int)($y['failed'] ?? 0)) <=> ((int)($x['failed'] ?? 0)));
            $failedChecks = array_slice($failedChecks, 0, 8);
        }

        $data = [
            'crawl_id' => $crawlId,
            'crawl' => self::compactCrawl($crawl),
            'pages' => [
                'api_total' => $apiTotal,
                'sample' => array_map([self::class, 'compactPage'], array_slice($pageItems, 0, $sampleLimit)),
            ],
            'hints_top' => $topHints,
            'hints_note' => $hintInv['data']['note'] ?? null,
            'monitoring' => $monitoring === null ? null : [
                'checks_total' => $monitoring['checks_total'],
                'checks_failed' => $monitoring['checks_failed'],
                'checks_critical_failed' => $monitoring['checks_critical_failed'],
                'alerts_triggered' => $monitoring['alerts_triggered'],
                'failed_checks_top' => $failedChecks,
            ],
            'next_steps' => [
                'Use audisto_hint_inventory for fuller hint counts, then audisto_list_pages filter=hint:<id> (optionally deep=1,fields=id,url,hints) for the URL list of one hint.',
                'Use audisto_explain_url for a single page_id or url.',
                'Use audisto_monitoring resource=checks|alerts for full monitoring detail.',
                'Use audisto_compare_crawls / audisto_compare_signals after a new crawl or relaunch.',
            ],
        ];

        return [
            'data' => $data,
            'warnings' => $warnings,
            'meta' => ['path' => '/insights/crawl_overview', 'crawl_id' => $crawlId, 'api_ms' => ($crawlRes['ms'] ?? 0) + ($pagesRes['ms'] ?? 0) + (int)($hintInv['meta']['api_ms'] ?? 0)],
        ];
    }

    /**
     * @return array{data:array,warnings:list<string>,meta:array}
     */
    public static function explainUrl(Client $client, array $a): array
    {
        $warnings = [];
        $crawlId = (int)($a['crawl_id'] ?? 0);
        if ($crawlId <= 0) throw new \InvalidArgumentException('crawl_id is required.');

        $pageId = (int)($a['page_id'] ?? 0);
        $url = trim((string)($a['url'] ?? ''));
        if ($pageId <= 0 && $url === '') {
            throw new \InvalidArgumentException('Pass page_id or url.');
        }

        if ($pageId <= 0) {
            $items = [];
            $matchedVia = $url;
            foreach (self::urlLookupVariants($url) as $tryUrl) {
                $filter = 'url:' . (str_contains($tryUrl, ' ') || str_contains($tryUrl, ',')
                    ? '"' . str_replace('"', '\\"', $tryUrl) . '"'
                    : $tryUrl);
                [$filter] = Tools::normalizePageFilter($filter);
                try {
                    $found = $client->get('/2.0/crawls/' . $crawlId . '/pages', [
                        'filter' => $filter,
                        'fields' => 'id,url',
                        'chunk' => 0,
                        'chunksize' => 5,
                    ], 0);
                } catch (AudistoException) {
                    continue;
                }
                $items = self::listItems($found['data']);
                if ($items !== []) {
                    $matchedVia = $tryUrl;
                    break;
                }
            }
            if ($items === []) {
                throw new AudistoException(
                    'No page matched url filter in this crawl.',
                    404,
                    'Tried trailing-slash and http/https variants of: ' . $url
                    . '. Use the exact URL from audisto_list_pages, or pass page_id.'
                );
            }
            if ($matchedVia !== $url) {
                $warnings[] = 'URL matched via variant "' . $matchedVia . '" (original "' . $url . '").';
            }
            $pageId = (int)($items[0]['id'] ?? 0);
            if ($pageId <= 0) throw new AudistoException('Matched page has no id.', 404);
            if (count($items) > 1) $warnings[] = 'Multiple pages matched the url filter; using page_id ' . $pageId . '.';
        }

        $pageRes = $client->get('/2.0/crawls/' . $crawlId . '/pages/' . $pageId, [
            'deep' => 1,
            'fields' => 'id,url,level,status,error,http_status,indexable,language,title,canonical,host,hints,clusters,checks',
        ], 0);
        $page = is_array($pageRes['data']) ? $pageRes['data'] : [];

        $outLinks = self::linkSample($client, $crawlId, 'source_page:' . $pageId, $warnings);
        $inLinks = self::linkSample($client, $crawlId, 'target_page:' . $pageId, $warnings);

        $cache = null;
        try {
            $cacheRes = $client->get('/2.0/crawls/' . $crawlId . '/pages/' . $pageId . '/cached/response/html/abstract', [], 0);
            $body = $cacheRes['data'];
            if (is_array($body) && isset($body['body'])) $body = $body['body'];
            if (is_string($body) && $body !== '') {
                $cache = ['part' => 'response/html/abstract', 'preview' => mb_substr($body, 0, 1200)];
            } elseif (is_array($body)) {
                $cache = ['part' => 'response/html/abstract', 'data' => $body];
            }
        } catch (AudistoException $e) {
            $warnings[] = 'Page cache abstract not available (' . $e->getMessage() . '). Try audisto_get_page_cache with another part if needed.';
        }

        $hints = self::rowHints($page);

        return [
            'data' => [
                'crawl_id' => $crawlId,
                'page_id' => $pageId,
                'page' => self::compactPage($page, true),
                'hints' => $hints,
                'links' => [
                    'outgoing_api_total' => $outLinks['total'],
                    'outgoing_sample' => $outLinks['sample'],
                    'incoming_api_total' => $inLinks['total'],
                    'incoming_sample' => $inLinks['sample'],
                ],
                'cache' => $cache,
                'note' => 'For more HTML/headers use audisto_get_page_cache (part=response/body or response/html/parsed). For all URLs with a hint id from this page use audisto_list_pages filter=hint:<id>.',
            ],
            'warnings' => $warnings,
            'meta' => ['path' => '/insights/explain_url', 'crawl_id' => $crawlId, 'page_id' => $pageId, 'api_ms' => (int)($pageRes['ms'] ?? 0)],
        ];
    }

    /**
     * @return array{data:array,warnings:list<string>,meta:array}
     */
    public static function hintInventory(Client $client, array $a): array
    {
        $warnings = [];
        $crawlId = (int)($a['crawl_id'] ?? 0);
        if ($crawlId <= 0) throw new \InvalidArgumentException('crawl_id is required.');

        $maxPages = max(20, min(2000, (int)($a['max_pages'] ?? 400)));
        $samplePerHint = max(0, min(10, (int)($a['sample_urls_per_hint'] ?? 3)));
        $filter = isset($a['filter']) ? trim((string)$a['filter']) : '';
        if ($filter !== '') {
            [$filter] = Tools::normalizePageFilter($filter);
            $filter = Tools::rewriteGuessedHost($client, $crawlId, $filter, $warnings);
        }
        if (!empty($a['primary_host'])) {
            try {
                [$hostId] = CrawlCompare::resolvePrimaryHostPublic($client, $crawlId, $warnings);
                if ($hostId > 0) {
                    $hostF = 'host:' . $hostId;
                    $filter = $filter === '' ? $hostF : $filter . ',' . $hostF;
                }
            } catch (\Throwable $e) {
                $warnings[] = 'primary_host skipped: ' . $e->getMessage();
            }
        }
        // Hints almost only exist on crawled pages; unfiltered samples often start with
        // externals/assets and look "empty" even when the crawl has many hints in the UI.
        $defaultedStatus = false;
        if ($filter === '' || !preg_match('/(?:^|,)status\s*:/', $filter)) {
            $filter = $filter === '' ? 'status:2' : $filter . ',status:2';
            $defaultedStatus = true;
            $warnings[] = 'hint inventory scoped with status:2 (crawled pages) so samples hit analysed URLs.';
        }

        $counts = []; // id => ['id'=>,'value'=>,'count'=>,'samples'=>[]]
        $pagesScanned = 0;
        $pagesWithHints = 0;
        $apiTotal = null;
        $ms = 0;
        $reqSize = min(100, max(20, Settings::int('max_chunk_size')));
        $chunk = 0;
        $truncated = false;
        // Prefer compact fields; fall back to full deep rows if Audisto omits nested hints under fields=.
        $fieldsMode = 'id,url,hints';
        $retriedFullDeep = false;

        while ($pagesScanned < $maxPages) {
            $query = [
                'deep' => 1,
                'chunk' => $chunk,
                'chunksize' => min($reqSize, $maxPages - $pagesScanned),
            ];
            if ($fieldsMode !== '') $query['fields'] = $fieldsMode;
            if ($filter !== '') $query['filter'] = $filter;
            $res = $client->get('/2.0/crawls/' . $crawlId . '/pages', $query, 0);
            $ms += (int)($res['ms'] ?? 0);
            $items = self::listItems($res['data']);
            $apiTotal = self::chunkTotal($res['data']) ?? $apiTotal;
            $page = self::chunkPage($res['data'], $chunk);
            $size = self::chunkSize($res['data'], $reqSize);
            if ($items === []) break;

            $hintsThisChunk = 0;
            foreach ($items as $row) {
                if (!is_array($row)) continue;
                $pagesScanned++;
                $url = self::pageUrl($row);
                $hints = self::rowHints($row);
                if ($hints !== []) {
                    $pagesWithHints++;
                    $hintsThisChunk += count($hints);
                }
                foreach ($hints as $h) {
                    $id = (string)$h['id'];
                    if ($id === '' || $id === '0') continue;
                    if (!isset($counts[$id])) {
                        $counts[$id] = [
                            'id' => is_numeric($h['id']) ? (int)$h['id'] : $h['id'],
                            'value' => $h['value'],
                            'count' => 0,
                            'samples' => [],
                        ];
                    } elseif ($counts[$id]['value'] === '' && $h['value'] !== '') {
                        $counts[$id]['value'] = $h['value'];
                    }
                    $counts[$id]['count']++;
                    if ($samplePerHint > 0 && count($counts[$id]['samples']) < $samplePerHint && $url !== '') {
                        $counts[$id]['samples'][] = ['page_id' => (int)($row['id'] ?? 0), 'url' => $url];
                    }
                }
                if ($pagesScanned >= $maxPages) {
                    $truncated = true;
                    break;
                }
            }

            // First chunk had pages but zero parseable hints → retry once with unrestricted deep payload.
            if (
                !$retriedFullDeep
                && $chunk === 0
                && $fieldsMode !== ''
                && $items !== []
                && $hintsThisChunk === 0
                && $pagesWithHints === 0
            ) {
                $retriedFullDeep = true;
                $fieldsMode = '';
                $pagesScanned = 0;
                $pagesWithHints = 0;
                $counts = [];
                $truncated = false;
                $warnings[] = 'hint inventory: no hints under fields=id,url,hints – retrying with deep=1 without fields restriction.';
                continue;
            }

            if ($truncated) break;
            if ($apiTotal !== null && ($page + 1) * $size >= $apiTotal) break;
            if ($apiTotal === null && count($items) < $size) break;
            $chunk = $page + 1;
            if ($chunk > (int)ceil($maxPages / max(1, $reqSize)) + 3) break;
        }

        $list = array_values($counts);
        usort($list, static fn($x, $y) => ($y['count'] <=> $x['count']) ?: strcmp((string)$x['id'], (string)$y['id']));

        if ($truncated || ($apiTotal !== null && $pagesScanned < $apiTotal)) {
            $warnings[] = "Hint inventory sampled $pagesScanned of "
                . ($apiTotal ?? '?') . " pages (max_pages=$maxPages). Counts are lower bounds for the crawl.";
        }
        if ($pagesScanned > 0 && $list === []) {
            $warnings[] = 'No hints found in the sampled pages. In Audisto UI open a crawled HTML page and confirm hints; '
                . 'then retry with higher max_pages, primary_host=true, or filter=hint:<id> on audisto_list_pages.';
        }

        $note = 'Sampled inventory via deep=1 on up to max_pages pages'
            . ($defaultedStatus ? ' (default filter status:2 = crawled)' : '')
            . '. Prefer this for “which hints are common?”. '
            . 'When you need EVERY URL for one hint, call audisto_list_pages with filter=hint:<id> '
            . '(add deep=1 only if you need nested hint objects). '
            . 'Never invent hint IDs; never call /crawls/{id}/hints (404).';

        return [
            'data' => [
                'crawl_id' => $crawlId,
                'pages_scanned' => $pagesScanned,
                'pages_with_hints' => $pagesWithHints,
                'api_total' => $apiTotal,
                'filter' => $filter !== '' ? $filter : null,
                'hint_types' => count($list),
                'hints' => $list,
                'note' => $note,
            ],
            'warnings' => $warnings,
            'meta' => ['path' => '/insights/hint_inventory', 'crawl_id' => $crawlId, 'api_ms' => $ms],
        ];
    }

    /**
     * Diff hint inventories and/or monitoring checks between two crawls.
     * @return array{data:array,warnings:list<string>,meta:array}
     */
    public static function compareSignals(Client $client, array $a): array
    {
        $idA = (int)($a['crawl_id_a'] ?? 0);
        $idB = (int)($a['crawl_id_b'] ?? 0);
        if ($idA <= 0 || $idB <= 0) throw new \InvalidArgumentException('crawl_id_a and crawl_id_b must be positive integers.');
        if ($idA === $idB) throw new \InvalidArgumentException('crawl_id_a and crawl_id_b must be different crawls.');

        $what = (string)($a['what'] ?? 'both');
        if (!in_array($what, ['hints', 'monitoring', 'both'], true)) {
            throw new \InvalidArgumentException('what must be hints, monitoring, or both.');
        }

        $warnings = [];
        $ms = 0;
        $out = ['crawl_id_a' => $idA, 'crawl_id_b' => $idB, 'what' => $what];

        if ($what === 'hints' || $what === 'both') {
            $maxPages = max(20, min(2000, (int)($a['max_pages'] ?? 400)));
            $common = [
                'max_pages' => $maxPages,
                'sample_urls_per_hint' => max(0, min(5, (int)($a['sample_urls_per_hint'] ?? 2))),
                'primary_host' => !empty($a['primary_host']),
            ];
            if (isset($a['filter'])) $common['filter'] = $a['filter'];
            $invA = self::hintInventory($client, $common + ['crawl_id' => $idA]);
            $invB = self::hintInventory($client, $common + ['crawl_id' => $idB]);
            foreach ($invA['warnings'] as $w) $warnings[] = 'A: ' . $w;
            foreach ($invB['warnings'] as $w) $warnings[] = 'B: ' . $w;
            $ms += (int)($invA['meta']['api_ms'] ?? 0) + (int)($invB['meta']['api_ms'] ?? 0);
            $out['hints'] = self::diffHintMaps($invA['data']['hints'] ?? [], $invB['data']['hints'] ?? []);
            $out['hints_note'] = 'Hint counts are from sampled deep=1 inventories. For full URL lists of a hint id use audisto_list_pages filter=hint:<id> on each crawl.';
        }

        if ($what === 'monitoring' || $what === 'both') {
            try {
                $monA = self::monitoringSnapshot($client, $idA);
                $monB = self::monitoringSnapshot($client, $idB);
                $out['monitoring'] = self::diffMonitoring($monA, $monB);
            } catch (AudistoException $e) {
                $warnings[] = 'Monitoring diff skipped: ' . $e->getMessage();
                $out['monitoring'] = null;
            }
        }

        return [
            'data' => $out,
            'warnings' => $warnings,
            'meta' => ['path' => '/insights/compare_signals', 'api_ms' => $ms],
        ];
    }

    // ——— internals ———

    private static function latestCrawlId(Client $client, array &$warnings): int
    {
        $res = $client->get('/2.0/crawls', ['chunk' => 0, 'chunksize' => 20, 'fields' => 'id,name,status'], 0);
        $items = self::listItems($res['data']);
        foreach ($items as $row) {
            if (!is_array($row)) continue;
            $id = (int)($row['id'] ?? 0);
            if ($id > 0) {
                $st = $row['status']['value'] ?? $row['status'] ?? '';
                if (is_array($st)) $st = $st['value'] ?? '';
                if ($st === '' || stripos((string)$st, 'finish') !== false || (int)($row['status']['id'] ?? 0) === 2) {
                    return $id;
                }
            }
        }
        if ($items !== [] && is_array($items[0]) && (int)($items[0]['id'] ?? 0) > 0) {
            $warnings[] = 'Could not detect a Finished crawl; using first listed crawl.';
            return (int)$items[0]['id'];
        }
        throw new AudistoException('No crawls found.', 404, 'Create a crawl in Audisto or check API credentials.');
    }

    /** @return array{checks:list<array>,checks_total:int,checks_failed:int,checks_critical_failed:int,alerts_triggered:int,alerts:list<array>} */
    private static function monitoringSnapshot(Client $client, int $crawlId): array
    {
        $checksRes = $client->get('/2.0/crawls/' . $crawlId . '/checks', ['chunk' => 0, 'chunksize' => 200], 0);
        $checks = [];
        foreach (self::listItems($checksRes['data']) as $row) {
            if (!is_array($row)) continue;
            $checks[] = [
                'id' => (int)($row['id'] ?? 0),
                'refid' => (string)($row['refid'] ?? ''),
                'name' => (string)($row['name'] ?? ''),
                'critical' => (bool)($row['critical'] ?? false),
                'failed' => (int)($row['failed'] ?? 0),
                'passed' => (int)($row['passed'] ?? 0),
            ];
        }
        $alerts = [];
        try {
            $alertsRes = $client->get('/2.0/crawls/' . $crawlId . '/checks/alerts', ['chunk' => 0, 'chunksize' => 100], 0);
            foreach (self::listItems($alertsRes['data']) as $row) {
                if (!is_array($row)) continue;
                $alerts[] = [
                    'id' => (int)($row['id'] ?? 0),
                    'id_check' => (int)($row['id_check'] ?? 0),
                    'num_failed' => (int)($row['num_failed'] ?? 0),
                    'creation_date' => (string)($row['creation_date'] ?? ''),
                ];
            }
        } catch (AudistoException) {
            // alerts optional
        }

        $failed = 0;
        $critFailed = 0;
        foreach ($checks as $c) {
            if ($c['failed'] > 0) {
                $failed++;
                if ($c['critical']) $critFailed++;
            }
        }

        return [
            'checks' => $checks,
            'checks_total' => count($checks),
            'checks_failed' => $failed,
            'checks_critical_failed' => $critFailed,
            'alerts_triggered' => count($alerts),
            'alerts' => $alerts,
        ];
    }

    /** @param list<array> $a @param list<array> $b */
    private static function diffHintMaps(array $a, array $b): array
    {
        $mapA = [];
        $mapB = [];
        foreach ($a as $h) $mapA[(string)$h['id']] = $h;
        foreach ($b as $h) $mapB[(string)$h['id']] = $h;
        $onlyA = $onlyB = $changed = $same = [];
        foreach ($mapA as $id => $h) {
            if (!isset($mapB[$id])) {
                $onlyA[] = $h;
            } else {
                $hb = $mapB[$id];
                $delta = (int)$hb['count'] - (int)$h['count'];
                $row = [
                    'id' => (int)$h['id'],
                    'value' => $h['value'] !== '' ? $h['value'] : $hb['value'],
                    'count_a' => (int)$h['count'],
                    'count_b' => (int)$hb['count'],
                    'delta' => $delta,
                ];
                if ($delta === 0) $same[] = $row;
                else $changed[] = $row;
            }
        }
        foreach ($mapB as $id => $h) {
            if (!isset($mapA[$id])) $onlyB[] = $h;
        }
        usort($changed, static fn($x, $y) => abs($y['delta']) <=> abs($x['delta']));
        usort($onlyA, static fn($x, $y) => $y['count'] <=> $x['count']);
        usort($onlyB, static fn($x, $y) => $y['count'] <=> $x['count']);
        return [
            'only_in_a' => array_slice($onlyA, 0, 40),
            'only_in_b' => array_slice($onlyB, 0, 40),
            'changed' => array_slice($changed, 0, 40),
            'unchanged_count' => count($same),
        ];
    }

    /** @param array{checks:list<array>,...} $a @param array{checks:list<array>,...} $b */
    private static function diffMonitoring(array $a, array $b): array
    {
        $keyOf = static function (array $c): string {
            $ref = trim((string)($c['refid'] ?? ''));
            if ($ref !== '') return 'ref:' . $ref;
            $name = trim((string)($c['name'] ?? ''));
            if ($name !== '') return 'name:' . $name;
            return 'id:' . (int)($c['id'] ?? 0);
        };
        $mapA = $mapB = [];
        foreach ($a['checks'] as $c) $mapA[$keyOf($c)] = $c;
        foreach ($b['checks'] as $c) $mapB[$keyOf($c)] = $c;

        $worse = $better = $newFail = $fixed = [];
        foreach ($mapB as $k => $cb) {
            $ca = $mapA[$k] ?? null;
            $fb = (int)($cb['failed'] ?? 0);
            $fa = $ca ? (int)($ca['failed'] ?? 0) : null;
            $row = [
                'key' => $k,
                'name' => (string)($cb['name'] ?: ($ca['name'] ?? '')),
                'refid' => (string)($cb['refid'] ?: ($ca['refid'] ?? '')),
                'critical' => (bool)($cb['critical'] ?? $ca['critical'] ?? false),
                'failed_a' => $fa,
                'failed_b' => $fb,
                'delta_failed' => $fa === null ? null : ($fb - $fa),
            ];
            if ($ca === null && $fb > 0) $newFail[] = $row;
            elseif ($ca !== null && $fa === 0 && $fb > 0) $newFail[] = $row;
            elseif ($ca !== null && $fa > 0 && $fb === 0) $fixed[] = $row;
            elseif ($ca !== null && $fb > $fa) $worse[] = $row;
            elseif ($ca !== null && $fb < $fa) $better[] = $row;
        }
        foreach ($mapA as $k => $ca) {
            if (!isset($mapB[$k]) && (int)($ca['failed'] ?? 0) > 0) {
                $fixed[] = [
                    'key' => $k,
                    'name' => (string)$ca['name'],
                    'refid' => (string)$ca['refid'],
                    'critical' => (bool)$ca['critical'],
                    'failed_a' => (int)$ca['failed'],
                    'failed_b' => null,
                    'delta_failed' => null,
                    'note' => 'check missing in crawl B',
                ];
            }
        }
        usort($worse, static fn($x, $y) => ((int)$y['delta_failed']) <=> ((int)$x['delta_failed']));
        usort($better, static fn($x, $y) => ((int)$x['delta_failed']) <=> ((int)$y['delta_failed']));

        return [
            'summary_a' => [
                'checks_total' => $a['checks_total'],
                'checks_failed' => $a['checks_failed'],
                'checks_critical_failed' => $a['checks_critical_failed'],
                'alerts_triggered' => $a['alerts_triggered'],
            ],
            'summary_b' => [
                'checks_total' => $b['checks_total'],
                'checks_failed' => $b['checks_failed'],
                'checks_critical_failed' => $b['checks_critical_failed'],
                'alerts_triggered' => $b['alerts_triggered'],
            ],
            'worse' => array_slice($worse, 0, 30),
            'better' => array_slice($better, 0, 30),
            'newly_failing' => array_slice($newFail, 0, 30),
            'fixed_or_gone' => array_slice($fixed, 0, 30),
        ];
    }

    /** @return array{total:?int,sample:list<array>} */
    private static function linkSample(Client $client, int $crawlId, string $filter, array &$warnings): array
    {
        try {
            $res = $client->get('/2.0/crawls/' . $crawlId . '/links', [
                'filter' => $filter,
                'fields' => 'id,id_source,id_target,type,reach',
                'chunk' => 0,
                'chunksize' => 5,
            ], 0);
            $items = self::listItems($res['data']);
            $sample = [];
            foreach (array_slice($items, 0, 5) as $row) {
                if (!is_array($row)) continue;
                $sample[] = [
                    'id' => (int)($row['id'] ?? 0),
                    'id_source' => (int)($row['id_source'] ?? 0),
                    'id_target' => (int)($row['id_target'] ?? 0),
                    'type' => $row['type'] ?? null,
                    'reach' => $row['reach'] ?? null,
                ];
            }
            return ['total' => self::chunkTotal($res['data']), 'sample' => $sample];
        } catch (AudistoException $e) {
            $warnings[] = 'Links for ' . $filter . ' unavailable: ' . $e->getMessage();
            return ['total' => null, 'sample' => []];
        }
    }

    /** @param array<string,mixed> $row @return list<array{id:int|string,value:string}> */
    private static function rowHints(array $row): array
    {
        if (array_key_exists('hints', $row)) {
            $n = self::normalizeHints($row['hints']);
            if ($n !== []) return $n;
        }
        if (isset($row['properties']) && is_array($row['properties']) && array_key_exists('hints', $row['properties'])) {
            return self::normalizeHints($row['properties']['hints']);
        }
        return [];
    }

    /**
     * Accept Audisto hint shapes: list of objects, id→object map, {items:[…]}, or bare numeric ids.
     * @return list<array{id:int|string,value:string}>
     */
    private static function normalizeHints(mixed $hints): array
    {
        if ($hints === null || $hints === '') return [];
        if (is_int($hints) || (is_string($hints) && ctype_digit(trim($hints)))) {
            $id = (int)$hints;
            return $id > 0 ? [['id' => $id, 'value' => '']] : [];
        }
        if (!is_array($hints)) return [];
        if (isset($hints['items']) && is_array($hints['items'])) {
            $hints = $hints['items'];
        }
        $out = [];
        foreach ($hints as $key => $h) {
            if (is_int($h) || (is_string($h) && ctype_digit(trim($h)))) {
                $id = (int)$h;
                if ($id > 0) $out[] = ['id' => $id, 'value' => ''];
                continue;
            }
            if (!is_array($h)) {
                if ((is_int($key) || (is_string($key) && ctype_digit($key))) && (int)$key > 0) {
                    $out[] = ['id' => (int)$key, 'value' => is_scalar($h) ? trim((string)$h) : ''];
                }
                continue;
            }
            $id = $h['id'] ?? $h['hint_id'] ?? null;
            if (($id === null || $id === '' || (string)$id === '0')
                && (is_int($key) || (is_string($key) && ctype_digit((string)$key)))
                && (int)$key > 0) {
                $id = $key;
            }
            if ($id === null || $id === '' || (string)$id === '0') continue;
            $value = (string)($h['value'] ?? $h['name'] ?? $h['title'] ?? $h['description'] ?? $h['label'] ?? '');
            $out[] = ['id' => is_numeric($id) ? (int)$id : $id, 'value' => $value];
        }
        return $out;
    }

    /** @param mixed $data @return list<mixed> */
    private static function listItems(mixed $data): array
    {
        if (!is_array($data)) return [];
        if (isset($data['items']) && is_array($data['items'])) return $data['items'];
        if (array_is_list($data)) return $data;
        return [];
    }

    private static function chunkTotal(mixed $data): ?int
    {
        if (!is_array($data) || !isset($data['chunk']) || !is_array($data['chunk'])) return null;
        return isset($data['chunk']['total']) ? (int)$data['chunk']['total'] : null;
    }

    private static function chunkPage(mixed $data, int $fallback): int
    {
        if (is_array($data) && isset($data['chunk']['page'])) return (int)$data['chunk']['page'];
        return $fallback;
    }

    private static function chunkSize(mixed $data, int $fallback): int
    {
        if (is_array($data) && isset($data['chunk']['size']) && (int)$data['chunk']['size'] > 0) {
            return (int)$data['chunk']['size'];
        }
        return $fallback;
    }

    /** @param array<string,mixed> $crawl */
    private static function compactCrawl(array $crawl): array
    {
        $status = $crawl['status'] ?? null;
        return [
            'id' => (int)($crawl['id'] ?? 0),
            'name' => (string)($crawl['name'] ?? ''),
            'status' => is_array($status)
                ? ['id' => $status['id'] ?? null, 'value' => $status['value'] ?? null]
                : $status,
            'created' => $crawl['created'] ?? $crawl['creation_date'] ?? null,
            'finished' => $crawl['finished'] ?? $crawl['finish_time'] ?? null,
        ];
    }

    /** @param array<string,mixed> $page */
    private static function compactPage(array $page, bool $rich = false): array
    {
        $out = [
            'id' => (int)($page['id'] ?? 0),
            'url' => self::pageUrl($page),
            'level' => $page['level'] ?? null,
            'status' => is_array($page['status'] ?? null)
                ? ['id' => $page['status']['id'] ?? null, 'value' => $page['status']['value'] ?? null]
                : ($page['status'] ?? null),
            'http_status' => self::prop($page, 'http_status'),
        ];
        if ($rich) {
            $out['indexable'] = self::prop($page, 'indexable');
            $out['language'] = self::prop($page, 'language');
            $out['title'] = self::prop($page, 'title');
            $out['canonical'] = self::prop($page, 'canonical');
            $host = $page['host'] ?? null;
            if (is_array($host)) {
                $out['host'] = ['id' => $host['id'] ?? null, 'value' => $host['value'] ?? $host['name'] ?? null];
            }
            if (isset($page['clusters']) && is_array($page['clusters'])) {
                $out['clusters'] = array_slice($page['clusters'], 0, 20);
            }
            if (isset($page['checks']) && is_array($page['checks'])) {
                $out['checks'] = $page['checks'];
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $row */
    private static function pageUrl(array $row): string
    {
        $url = $row['url'] ?? '';
        if (is_array($url)) $url = $url['value'] ?? $url['url'] ?? '';
        return trim((string)$url);
    }

    /** @param array<string,mixed> $row */
    private static function prop(array $row, string $key): mixed
    {
        $v = $row[$key] ?? null;
        if ($v === null && isset($row['properties']) && is_array($row['properties'])) {
            $v = $row['properties'][$key] ?? null;
        }
        if (is_array($v) && array_key_exists('value', $v)) return $v['value'];
        return $v;
    }

    /**
     * Common URL mismatches vs Audisto storage (trailing slash, scheme).
     *
     * @return list<string>
     */
    private static function urlLookupVariants(string $url): array
    {
        $url = trim($url);
        $out = [];
        $add = static function (string $u) use (&$out): void {
            $u = trim($u);
            if ($u !== '' && !in_array($u, $out, true)) $out[] = $u;
        };
        $add($url);
        if (str_ends_with($url, '/')) $add(rtrim($url, '/'));
        else $add($url . '/');

        $flipScheme = static function (string $u) use ($add): void {
            if (str_starts_with($u, 'https://')) $add('http://' . substr($u, 8));
            elseif (str_starts_with($u, 'http://')) $add('https://' . substr($u, 7));
        };
        foreach (array_values($out) as $u) {
            $flipScheme($u);
            if (str_ends_with($u, '/')) $add(rtrim($u, '/'));
            else $add($u . '/');
        }
        // Re-run scheme flip on slash variants added above
        foreach (array_values($out) as $u) {
            $flipScheme($u);
        }
        return $out;
    }
}
