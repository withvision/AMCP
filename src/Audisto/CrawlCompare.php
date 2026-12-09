<?php
declare(strict_types=1);
namespace AudistoMcp\Audisto;

use AudistoMcp\Core\Settings;

/**
 * Server-side crawl diff: fetch compact page maps from two crawls and summarise deltas.
 * Intended to keep large sets off the LLM context; still needs RAM/time for big crawls.
 */
final class CrawlCompare
{
    private const MODES = ['urls', 'http_status', 'title_canonical'];
    private const PRESETS = ['crawled', 'indexable', 'crawled_indexable'];

    /**
     * @return array{data:array,warnings:list<string>,meta:array}
     */
    public static function run(Client $client, array $a): array
    {
        if (!Settings::bool('crawl_diff_enabled')) {
            throw new \InvalidArgumentException(
                'Crawl compare is disabled. An admin can enable it under Settings (crawl compare / Diff).'
            );
        }

        $idA = (int)$a['crawl_id_a'];
        $idB = (int)$a['crawl_id_b'];
        if ($idA <= 0 || $idB <= 0) throw new \InvalidArgumentException('crawl_id_a and crawl_id_b must be positive integers.');
        if ($idA === $idB) throw new \InvalidArgumentException('crawl_id_a and crawl_id_b must be different crawls.');

        $mode = (string)($a['mode'] ?? 'http_status');
        if (!in_array($mode, self::MODES, true)) {
            throw new \InvalidArgumentException('mode must be one of: ' . implode(', ', self::MODES) . '.');
        }

        $warnings = [];
        $baseParts = [];
        $hostMeta = null;

        $preset = isset($a['preset']) ? (string)$a['preset'] : '';
        if ($preset !== '') {
            if (!in_array($preset, self::PRESETS, true)) {
                throw new \InvalidArgumentException('preset must be one of: ' . implode(', ', self::PRESETS) . '.');
            }
            if ($preset === 'crawled' || $preset === 'crawled_indexable') $baseParts[] = 'status:2';
            if ($preset === 'indexable' || $preset === 'crawled_indexable') $baseParts[] = 'indexable:1';
        }

        $extra = isset($a['filter']) ? trim((string)$a['filter']) : '';
        if ($extra !== '') {
            [$extra] = Tools::normalizePageFilter($extra);
            $baseParts[] = $extra;
        }

        $hostA = $hostB = null;
        $labelA = $labelB = '';
        if (!empty($a['primary_host'])) {
            // Soft-fail: never abort the whole compare if host resolution fails (common on some crawls).
            try {
                [$hostA, $labelA] = self::resolvePrimaryHost($client, $idA, $warnings);
            } catch (\Throwable $e) {
                $warnings[] = 'primary_host skipped for crawl A (' . $idA . '): ' . $e->getMessage()
                    . ' Compare continues without host scope — pass filter=host:<id> if you need own-domain only.';
                $hostA = null;
                $labelA = '';
            }
            try {
                [$hostB, $labelB] = self::resolvePrimaryHost($client, $idB, $warnings);
            } catch (\Throwable $e) {
                $warnings[] = 'primary_host skipped for crawl B (' . $idB . '): ' . $e->getMessage()
                    . ' Compare continues without host scope — pass filter=host:<id> if you need own-domain only.';
                $hostB = null;
                $labelB = '';
            }
            $hostMeta = [
                'a' => ['id' => $hostA, 'label' => $labelA],
                'b' => ['id' => $hostB, 'label' => $labelB],
            ];
            if ($hostA === null || $hostB === null) {
                $warnings[] = 'primary_host: one or both hosts unresolved — result may include external URLs.';
            } elseif ($labelA !== '' && $labelB !== '' && strcasecmp($labelA, $labelB) !== 0) {
                $warnings[] = "primary_host: crawl A host \"$labelA\" (id $hostA) vs crawl B host \"$labelB\" (id $hostB) — labels differ; compare may mix sites.";
            }
        }

        $filterA = self::mergeFilter($baseParts, $hostA);
        $filterB = self::mergeFilter($baseParts, $hostB);

        $maxPages = max(100, min(100000, Settings::int('crawl_diff_max_pages')));
        $sampleLimit = max(1, min(100, (int)($a['sample_limit'] ?? 20)));
        $fields = match ($mode) {
            'http_status' => 'id,url,http_status',
            'title_canonical' => 'id,url,title,canonical',
            default => 'id,url',
        };

        $sideA = self::fetchMap($client, $idA, $fields, $filterA, $mode, $maxPages, $warnings, 'A');
        $sideB = self::fetchMap($client, $idB, $fields, $filterB, $mode, $maxPages, $warnings, 'B');
        $mapA = $sideA['map'];
        $mapB = $sideB['map'];

        $onlyA = [];
        $onlyB = [];
        $changed = [];
        $same = 0;
        $compareSig = $mode !== 'urls';

        foreach ($mapA as $url => $sigA) {
            if (!array_key_exists($url, $mapB)) {
                $onlyA[] = self::sampleRow($url, $sigA, null, $mode);
            } else {
                $sigB = $mapB[$url];
                if ($compareSig && self::sigKey($sigA) !== self::sigKey($sigB)) {
                    $changed[] = self::sampleRow($url, $sigA, $sigB, $mode);
                } else {
                    $same++;
                }
            }
        }
        foreach ($mapB as $url => $sigB) {
            if (!array_key_exists($url, $mapA)) {
                $onlyB[] = self::sampleRow($url, null, $sigB, $mode);
            }
        }

        $data = [
            'crawl_id_a' => $idA,
            'crawl_id_b' => $idB,
            'mode' => $mode,
            'preset' => $preset !== '' ? $preset : null,
            'primary_host' => $hostMeta,
            'filter_a' => $filterA !== '' ? $filterA : null,
            'filter_b' => $filterB !== '' ? $filterB : null,
            'counts' => [
                'pages_a' => count($mapA),
                'pages_b' => count($mapB),
                'api_total_a' => $sideA['api_total'],
                'api_total_b' => $sideB['api_total'],
                'only_in_a' => count($onlyA),
                'only_in_b' => count($onlyB),
                'in_both_unchanged' => $same,
                'changed' => count($changed),
            ],
            'samples' => [
                'only_in_a' => array_slice($onlyA, 0, $sampleLimit),
                'only_in_b' => array_slice($onlyB, 0, $sampleLimit),
                'changed' => array_slice($changed, 0, $sampleLimit),
            ],
            'note' => 'pages_* = unique URLs loaded; api_total_* = Audisto chunk.total. Samples capped at sample_limit. Use primary_host / preset / filter to scope; prefer filters on large crawls.',
        ];
        if ($mode === 'http_status') {
            $data['http_status_counts'] = [
                'a' => self::valueCounts($mapA, 'http_status'),
                'b' => self::valueCounts($mapB, 'http_status'),
            ];
        }

        return [
            'data' => $data,
            'warnings' => $warnings,
            'meta' => [
                'compare' => true,
                'max_pages' => $maxPages,
                'memory_peak_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
            ],
        ];
    }

    /** @param list<string> $parts */
    private static function mergeFilter(array $parts, ?int $hostId): string
    {
        $all = $parts;
        if ($hostId !== null && $hostId > 0) array_unshift($all, 'host:' . $hostId);
        $filter = implode(',', $all);
        if ($filter === '') return '';
        [$filter] = Tools::normalizePageFilter($filter);
        return $filter;
    }

    /**
     * @param list<string> $warnings
     * @return array{0:int,1:string} host id, label
     */
    public static function resolvePrimaryHostPublic(Client $client, int $crawlId, array &$warnings): array
    {
        return self::resolvePrimaryHost($client, $crawlId, $warnings);
    }

    /**
     * @param list<string> $warnings
     * @return array{0:int,1:string} host id, label
     */
    private static function resolvePrimaryHost(Client $client, int $crawlId, array &$warnings): array
    {
        // 1) Crawl meta (seed / primary host) when Audisto exposes it.
        try {
            [$hid, $label, $via] = self::hostFromCrawlMeta($client, $crawlId);
            if ($hid > 0) {
                $warnings[] = "primary_host: resolved host:$hid"
                    . ($label !== '' ? " ($label)" : '')
                    . " from crawl $crawlId via $via.";
                return [$hid, $label];
            }
        } catch (\Throwable $e) {
            $warnings[] = 'primary_host: crawl meta probe failed for ' . $crawlId . ': ' . $e->getMessage();
        }

        // 2) Page samples – accept nested or scalar host; prefer seed (level:0), then majority vote.
        /** @var array<int,array{count:int,label:string,via:string}> $votes */
        $votes = [];
        $probes = [
            ['filter' => 'level:0', 'deep' => true],
            ['filter' => 'level:0', 'deep' => false],
            ['filter' => 'status:2', 'deep' => true],
            ['filter' => 'status:2', 'deep' => false],
            ['filter' => '', 'deep' => true],
            ['filter' => '', 'deep' => false],
        ];
        foreach ($probes as $probe) {
            $tryFilter = $probe['filter'];
            $via = ($tryFilter !== '' ? "filter=$tryFilter" : 'unfiltered')
                . ($probe['deep'] ? '+deep' : '');
            try {
                $query = [
                    'fields' => 'id,url,host',
                    'chunk' => 0,
                    'chunksize' => 25,
                ];
                if ($probe['deep']) $query['deep'] = '1';
                if ($tryFilter !== '') $query['filter'] = $tryFilter;
                $res = $client->get('/2.0/crawls/' . $crawlId . '/pages', $query, 0);
            } catch (\Throwable $e) {
                $warnings[] = "primary_host: page probe failed ($via) on crawl $crawlId: " . $e->getMessage();
                continue;
            }
            $items = self::pageItems($res['data'] ?? null);
            $batchFirst = null;
            foreach ($items as $row) {
                if (!is_array($row)) continue;
                [$hid, $label] = self::extractHost($row);
                if ($hid <= 0) continue;
                if ($batchFirst === null) $batchFirst = [$hid, $label, $via];
                if (!isset($votes[$hid])) $votes[$hid] = ['count' => 0, 'label' => $label, 'via' => $via];
                $votes[$hid]['count']++;
                if ($label !== '' && $votes[$hid]['label'] === '') $votes[$hid]['label'] = $label;
            }
            // Seed pages (level:0) are usually the primary host – take the first hit immediately.
            if ($tryFilter === 'level:0' && $batchFirst !== null) {
                [$hid, $label, $viaHit] = $batchFirst;
                $warnings[] = "primary_host: resolved host:$hid"
                    . ($label !== '' ? " ($label)" : '')
                    . " from crawl $crawlId via $viaHit.";
                return [$hid, $label];
            }
        }

        if ($votes) {
            uasort($votes, static fn(array $a, array $b): int => $b['count'] <=> $a['count']);
            $hid = (int)array_key_first($votes);
            $best = $votes[$hid];
            $warnings[] = "primary_host: resolved host:$hid"
                . ($best['label'] !== '' ? " ({$best['label']})" : '')
                . " from crawl $crawlId via majority vote ({$best['count']}×, {$best['via']}).";
            return [$hid, $best['label']];
        }

        throw new \InvalidArgumentException(
            "primary_host: could not resolve a host id from crawl $crawlId. "
            . 'Pass filter=host:<id> explicitly (host id from a page with deep=1).'
        );
    }

    /**
     * @return array{0:int,1:string,2:string} id, label, via
     */
    private static function hostFromCrawlMeta(Client $client, int $crawlId): array
    {
        $res = $client->get('/2.0/crawls/' . $crawlId, [
            'fields' => 'id,url,host,seed,properties/*',
        ], 0);
        $crawl = is_array($res['data'] ?? null) ? $res['data'] : [];
        foreach (['host', 'seed', 'primary_host', 'start_host'] as $key) {
            if (!array_key_exists($key, $crawl)) continue;
            [$hid, $label] = self::coerceHostValue($crawl[$key], '');
            if ($hid > 0) return [$hid, $label, "crawl.$key"];
        }
        if (isset($crawl['properties']) && is_array($crawl['properties'])) {
            foreach (['host', 'seed', 'primary_host', 'start_host'] as $key) {
                if (!array_key_exists($key, $crawl['properties'])) continue;
                [$hid, $label] = self::coerceHostValue($crawl['properties'][$key], '');
                if ($hid > 0) return [$hid, $label, "crawl.properties.$key"];
            }
        }
        // Some crawls only expose a seed URL – label only (no id yet).
        $seedUrl = self::rowUrl($crawl);
        if ($seedUrl === '' && isset($crawl['properties']) && is_array($crawl['properties'])) {
            $seedUrl = self::rowUrl($crawl['properties']);
        }
        return [0, self::hostLabelFromUrl($seedUrl), 'crawl.meta'];
    }

    /** @param mixed $data @return list<array<string,mixed>> */
    private static function pageItems(mixed $data): array
    {
        if (!is_array($data)) return [];
        if (isset($data['items']) && is_array($data['items'])) {
            return array_values(array_filter($data['items'], 'is_array'));
        }
        if (array_is_list($data)) {
            return array_values(array_filter($data, 'is_array'));
        }
        return [];
    }

    /** @param array<string,mixed> $row @return array{0:int,1:string} */
    private static function extractHost(array $row): array
    {
        foreach (['host', 'host_id'] as $key) {
            if (!array_key_exists($key, $row)) continue;
            [$hid, $label] = self::coerceHostValue($row[$key], self::rowUrl($row));
            if ($hid > 0) return [$hid, $label];
        }
        if (isset($row['properties']) && is_array($row['properties'])) {
            foreach (['host', 'host_id'] as $key) {
                if (!array_key_exists($key, $row['properties'])) continue;
                [$hid, $label] = self::coerceHostValue($row['properties'][$key], self::rowUrl($row));
                if ($hid > 0) return [$hid, $label];
            }
        }
        return [0, ''];
    }

    /** @param mixed $host @return array{0:int,1:string} */
    private static function coerceHostValue(mixed $host, string $fallbackUrl): array
    {
        if (is_int($host) || (is_string($host) && ctype_digit(trim($host)))) {
            $id = (int)$host;
            return $id > 0 ? [$id, self::hostLabelFromUrl($fallbackUrl)] : [0, ''];
        }
        if (!is_array($host)) return [0, ''];

        $id = 0;
        foreach (['id', 'host_id', 'value'] as $k) {
            if (!isset($host[$k])) continue;
            $raw = $host[$k];
            if (is_int($raw) || (is_string($raw) && ctype_digit(trim($raw)))) {
                $id = (int)$raw;
                if ($id > 0) break;
            }
        }
        $label = '';
        foreach (['value', 'name', 'host', 'hostname', 'url'] as $k) {
            if (!isset($host[$k]) || is_array($host[$k])) continue;
            $cand = trim((string)$host[$k]);
            if ($cand === '' || ctype_digit($cand)) continue;
            $label = $cand;
            break;
        }
        if ($id <= 0) return [0, ''];
        if ($label === '') $label = self::hostLabelFromUrl($fallbackUrl);
        // value/name sometimes holds a full URL
        if ($label !== '' && str_contains($label, '://')) $label = self::hostLabelFromUrl($label);
        return [$id, $label];
    }

    /** @param array<string,mixed> $row */
    private static function rowUrl(array $row): string
    {
        $url = $row['url'] ?? $row['seed'] ?? $row['start_url'] ?? '';
        if (is_array($url)) $url = $url['value'] ?? $url['url'] ?? '';
        return trim((string)$url);
    }

    private static function hostLabelFromUrl(string $url): string
    {
        if ($url === '') return '';
        $host = parse_url($url, PHP_URL_HOST);
        return is_string($host) ? strtolower($host) : '';
    }

    /**
     * @param list<string> $warnings
     * @return array{map: array<string,array<string,string>>, api_total: ?int}
     */
    private static function fetchMap(Client $client, int $crawlId, string $fields, string $filter, string $mode, int $maxPages, array &$warnings, string $label): array
    {
        $map = [];
        $reqSize = min(200, max(1, Settings::int('max_chunk_size')));
        $chunk = 0;
        $truncatedByLimit = false;
        $total = null;
        $rowsSeen = 0;
        $skippedNoUrl = 0;

        while (count($map) < $maxPages) {
            $query = [
                'fields' => $fields,
                'chunk' => $chunk,
                'chunksize' => $reqSize,
            ];
            if ($filter !== '') $query['filter'] = $filter;

            $res = $client->get('/2.0/crawls/' . $crawlId . '/pages', $query, 0);
            $data = $res['data'];
            $items = [];
            $page = $chunk;
            $size = $reqSize;
            if (is_array($data)) {
                if (isset($data['items']) && is_array($data['items'])) $items = $data['items'];
                elseif (array_is_list($data)) $items = $data;
                if (isset($data['chunk']) && is_array($data['chunk'])) {
                    if (isset($data['chunk']['total'])) $total = (int)$data['chunk']['total'];
                    if (isset($data['chunk']['page'])) $page = (int)$data['chunk']['page'];
                    if (isset($data['chunk']['size']) && (int)$data['chunk']['size'] > 0) {
                        $size = (int)$data['chunk']['size'];
                    }
                }
            }

            if ($items === []) break;

            foreach ($items as $row) {
                if (!is_array($row)) continue;
                $rowsSeen++;
                $url = self::pageUrl($row);
                if ($url === '') {
                    $skippedNoUrl++;
                    continue;
                }
                $map[$url] = self::rowSignature($row, $mode);
                if (count($map) >= $maxPages) {
                    $truncatedByLimit = true;
                    break;
                }
            }

            if ($truncatedByLimit) break;

            if ($total !== null && ($page + 1) * $size >= $total) break;
            if ($total === null && count($items) < $size) break;

            $next = $page + 1;
            if ($next <= $chunk) $next = $chunk + 1;
            $chunk = $next;
            if ($chunk > (int)ceil($maxPages / max(1, $reqSize)) + 5) break;
        }

        if ($truncatedByLimit || ($total !== null && $total > $maxPages && count($map) < $total)) {
            $warnings[] = "Crawl $label: loaded " . count($map) . " unique URLs (limit crawl_diff_max_pages=$maxPages"
                . ($total !== null ? "; Audisto reports total=$total" : '')
                . '). Narrow filter or raise the limit; ensure enough PHP memory.';
        } elseif ($total !== null && count($map) < $total) {
            $warnings[] = "Crawl $label: Audisto reports total=$total but only " . count($map)
                . " unique URLs were loaded after $rowsSeen rows"
                . ($skippedNoUrl > 0 ? " ($skippedNoUrl without url)" : '')
                . '. Diff counts may be incomplete.';
        } elseif ($skippedNoUrl > 0) {
            $warnings[] = "Crawl $label: skipped $skippedNoUrl rows without a usable url.";
        }

        return ['map' => $map, 'api_total' => $total];
    }

    /** @param array<string,mixed> $row @return array<string,string> */
    private static function rowSignature(array $row, string $mode): array
    {
        if ($mode === 'http_status') {
            return ['http_status' => self::pageProp($row, 'http_status')];
        }
        if ($mode === 'title_canonical') {
            return [
                'title' => self::pageProp($row, 'title'),
                'canonical' => self::pageProp($row, 'canonical'),
            ];
        }
        return [];
    }

    /** @param array<string,string> $sig */
    private static function sigKey(array $sig): string
    {
        ksort($sig);
        return json_encode($sig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
    }

    /**
     * @param ?array<string,string> $sigA
     * @param ?array<string,string> $sigB
     * @return array<string,mixed>
     */
    private static function sampleRow(string $url, ?array $sigA, ?array $sigB, string $mode): array
    {
        $row = ['url' => $url];
        if ($mode === 'urls') {
            if ($sigA !== null && $sigB === null) $row['side'] = 'a';
            if ($sigB !== null && $sigA === null) $row['side'] = 'b';
            return $row;
        }
        if ($sigA !== null) $row['a'] = $sigA;
        if ($sigB !== null) $row['b'] = $sigB;
        return $row;
    }

    /** @param array<string,array<string,string>> $map */
    private static function valueCounts(array $map, string $key): array
    {
        $c = [];
        foreach ($map as $sig) {
            $v = $sig[$key] ?? '';
            $k = $v === '' ? '(none)' : $v;
            $c[$k] = ($c[$k] ?? 0) + 1;
        }
        ksort($c, SORT_STRING);
        return $c;
    }

    /** @param array<string,mixed> $row */
    private static function pageUrl(array $row): string
    {
        $url = $row['url'] ?? '';
        if (is_array($url)) $url = $url['value'] ?? $url['url'] ?? '';
        return trim((string)$url);
    }

    /** @param array<string,mixed> $row */
    private static function pageProp(array $row, string $key): string
    {
        $v = $row[$key] ?? null;
        if ($v === null && isset($row['properties']) && is_array($row['properties'])) {
            $v = $row['properties'][$key] ?? null;
        }
        if (is_array($v)) {
            if (array_key_exists('value', $v)) $v = $v['value'];
            elseif (array_key_exists('url', $v)) $v = $v['url'];
            elseif (array_key_exists('id', $v) && count($v) === 1) $v = $v['id'];
            else $v = '';
        }
        return trim((string)($v ?? ''));
    }
}
