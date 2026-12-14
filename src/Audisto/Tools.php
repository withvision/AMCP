<?php
declare(strict_types=1);
namespace AudistoMcp\Audisto;

use AudistoMcp\Core\Settings;

/**
 * Tool catalogue – each MCP tool is just a polite GET against Audisto API 2.0.
 * Paths mostly follow the official docs; /2.0/crawls (+ /{id}) is the usual entry point
 * but wasn't in the doc set we had, so it's called out in the tool description.
 */
final class Tools
{
    public const PARTS = [
        'rendering/console', 'rendering/errors', 'rendering/requesterrors', 'rendering/html/abstract', 'rendering/html/parsed',
        'rendering/analyzed/hints', 'request/header', 'response/header', 'response/body', 'response/html/abstract',
        'response/html/parsed', 'response/analyzed/hints',
    ];

    /** @return array<string,array> name => definition */
    public static function all(): array
    {
        $crawl = ['type' => 'integer', 'description' => 'Crawl ID (from audisto_list_crawls).', 'required' => true];
        $list = [
            'filter' => ['type' => 'string', 'description' => 'Filter list, e.g. "status:2,level:1" or "http_status:[301,302]". status is the crawl-page enum (status:2 ≈ Crawled), NOT HTTP – use http_status for 200/301/404. Never invent status/error/hint IDs (0 and random values often → "Unknown value N"); sample with deep=1 first. host and cluster = one numeric ID each (not hostname, not [1,2,3]); url = one value (not url:[a,b]); !root/!internal/!external only for history cluster_ref.'],
            'fields' => ['type' => 'string', 'description' => 'Partial response, e.g. "id,url,level,properties/*". Strongly recommended to save tokens.'],
            'deep' => ['type' => 'boolean', 'description' => 'If true, Audisto adds nested objects (properties, hints, ranks, clusters, checks, host, …). Off by default / omit when listing. Use only when you need that nesting; always combine with fields. Prefer filter on the API over fetching everything without deep and filtering locally.'],
            'chunk' => ['type' => 'integer', 'description' => 'Zero-based page number.', 'minimum' => 0],
            'chunk_size' => ['type' => 'integer', 'description' => 'Items per page (clamped to the server maximum).', 'minimum' => 1],
        ];
        $single = [
            'fields' => $list['fields'],
            'deep' => $list['deep'],
        ];
        $T = [];
        $T['audisto_list_crawls'] = [
            'title' => 'List crawls',
            'description' => 'Compact crawl catalogue (GET /2.0/crawls): id, name, status, dates, primary start_url only — enough to pick a crawl_id. Does NOT include clusters, checks, robots, scripting, or extra starting points. When the user needs those details for a chosen crawl, call audisto_get_crawl with that crawl_id (optionally fields=…). Prefer chunk_size≤20.',
            'path' => '/2.0/crawls',
            'params' => [
                'filter' => ['type' => 'string', 'description' => 'Optional crawl filter (Audisto list syntax).'],
                'chunk' => $list['chunk'],
                'chunk_size' => [
                    'type' => 'integer',
                    'description' => 'Items per page (clamped to the server maximum). For crawl lists prefer ≤20.',
                    'minimum' => 1,
                ],
            ],
            'paged' => true,
            'compact_crawls' => true,
            'default_fields' => 'id,name,status,url,created,finished',
            'default_chunk_size' => 20,
        ];
        $T['audisto_get_crawl'] = [
            'title' => 'Get crawl',
            'description' => 'Load one crawl’s full settings after audisto_list_crawls (clusters, checks, starting points, robots, scripting, …) via GET /2.0/crawls/{crawl_id}. Use when catalogue fields are not enough. Prefer fields=… if you only need a few keys; unfiltered payloads can be large.',
            'path' => '/2.0/crawls/{crawl_id}', 'params' => ['crawl_id' => $crawl] + $single,
        ];
        // Optional compare early in the catalogue so clients that soft-cap tool count still see it.
        if (Settings::bool('crawl_diff_enabled')) {
            $T['audisto_compare_crawls'] = [
                'title' => 'Compare two crawls',
                'description' => 'Server-side diff of two crawls (counts + small samples, not full URL lists). For own-domain / “internal” URLs prefer primary_host=true with mode=urls (resolves each crawl’s host id). Shortcuts: preset=crawled (status:2), indexable (indexable:1), crawled_indexable (both). Modes: urls | http_status | title_canonical (HTML title and/or canonical URL changes). Optional filter is ANDed (same syntax as audisto_list_pages), e.g. http_status:404. Without primary_host/preset/filter you include all hosts (GTM/ads noise). Memory scales with pages loaded (see crawl_diff_max_pages).',
                'path' => null, 'compare' => true,
                'params' => [
                    'crawl_id_a' => ['type' => 'integer', 'description' => 'First crawl ID (baseline / older).', 'required' => true],
                    'crawl_id_b' => ['type' => 'integer', 'description' => 'Second crawl ID (newer).', 'required' => true],
                    'mode' => [
                        'type' => 'string',
                        'description' => 'urls = presence only. http_status = HTTP status flips. title_canonical = HTML title and/or canonical URL changes for URLs in both crawls.',
                        'enum' => ['urls', 'http_status', 'title_canonical'],
                        'default' => 'http_status',
                    ],
                    'primary_host' => [
                        'type' => 'boolean',
                        'description' => 'If true, resolve each crawl’s primary/seed host id and AND host:<id> (own domain / “internal”). Preferred over guessing host:1.',
                        'default' => false,
                    ],
                    'preset' => [
                        'type' => 'string',
                        'description' => 'Filter shortcut ANDed on both sides: crawled=status:2, indexable=indexable:1, crawled_indexable=both.',
                        'enum' => ['crawled', 'indexable', 'crawled_indexable'],
                    ],
                    'filter' => [
                        'type' => 'string',
                        'description' => 'Extra page filter ANDed on both sides (list_pages syntax), e.g. http_status:404. Combined with primary_host and preset.',
                    ],
                    'sample_limit' => ['type' => 'integer', 'description' => 'Max example URLs per bucket (default 20, max 100).', 'minimum' => 1, 'default' => 20],
                ],
            ];
        }
        $T['audisto_crawl_overview'] = [
            'title' => 'Crawl overview',
            'description' => 'One-shot health snapshot for a crawl (or the latest finished crawl if crawl_id omitted): compact crawl meta, page sample, top hints from a sampled inventory, optional monitoring summary (failed/critical checks + alerts). Prefer this before many list_pages calls. For the full URL list of one hint afterwards use audisto_list_pages filter=hint:<id> (deep=1 only when you need nested hint objects).',
            'path' => null, 'insight' => 'overview',
            'params' => [
                'crawl_id' => ['type' => 'integer', 'description' => 'Crawl ID. Omit to use the latest finished crawl.'],
                'primary_host' => ['type' => 'boolean', 'description' => 'If true, scope page/hint samples to the crawl primary host.', 'default' => false],
                'include_monitoring' => ['type' => 'boolean', 'description' => 'Include monitoring checks/alerts summary (default true).', 'default' => true],
                'sample_limit' => ['type' => 'integer', 'description' => 'Example URLs in the page sample (default 8).', 'minimum' => 3, 'default' => 8],
                'hint_sample_pages' => ['type' => 'integer', 'description' => 'Max pages to scan for the hint top-list (default 150).', 'minimum' => 50, 'default' => 150],
            ],
        ];
        $T['audisto_explain_url'] = [
            'title' => 'Explain URL',
            'description' => 'Deep dive on one page: resolve by page_id or url, load deep page fields (status, http_status, title, canonical, host, hints, clusters, checks), sample incoming/outgoing links, try cache abstract. Use when the user asks about a specific URL. Still use audisto_get_page_cache for full HTML/body when needed.',
            'path' => null, 'insight' => 'explain',
            'params' => [
                'crawl_id' => $crawl,
                'page_id' => ['type' => 'integer', 'description' => 'Page ID (preferred if known).'],
                'url' => ['type' => 'string', 'description' => 'Exact page URL as stored in Audisto (alternative to page_id).'],
            ],
        ];
        $T['audisto_hint_inventory'] = [
            'title' => 'Hint inventory (counts)',
            'description' => 'Sampled hint frequency for a crawl: scans crawled pages (default filter status:2) with deep=1, aggregates by hint id + sample URLs. Prefer for “which hints are common?”. IMPORTANT: sample only (max_pages), not a full crawl export — raise max_pages or set primary_host if counts look empty while the Audisto UI shows hints. When you need every URL for one hint, call audisto_list_pages filter=hint:<id>. Never invent hint IDs; there is no /crawls/{id}/hints endpoint.',
            'path' => null, 'insight' => 'hints',
            'params' => [
                'crawl_id' => $crawl,
                'max_pages' => ['type' => 'integer', 'description' => 'Max pages to scan (default 400, max 2000).', 'minimum' => 20, 'default' => 400],
                'sample_urls_per_hint' => ['type' => 'integer', 'description' => 'Example URLs kept per hint (default 3).', 'minimum' => 0, 'default' => 3],
                'primary_host' => ['type' => 'boolean', 'description' => 'Scope to primary host.', 'default' => false],
                'filter' => ['type' => 'string', 'description' => 'Optional extra page filter (list_pages syntax), ANDed. If omitted/without status:, status:2 (crawled) is added automatically.'],
            ],
        ];
        $T['audisto_compare_signals'] = [
            'title' => 'Compare hints / monitoring',
            'description' => 'Diff hint inventories and/or monitoring checks between two crawls (counts and deltas, not full URL lists). what=hints|monitoring|both. For URL-level presence/status/title diffs use audisto_compare_crawls. After seeing a hint id delta, load URLs with audisto_list_pages filter=hint:<id> per crawl if needed.',
            'path' => null, 'insight' => 'compare_signals',
            'params' => [
                'crawl_id_a' => ['type' => 'integer', 'description' => 'Baseline / older crawl ID.', 'required' => true],
                'crawl_id_b' => ['type' => 'integer', 'description' => 'Newer crawl ID.', 'required' => true],
                'what' => ['type' => 'string', 'description' => 'hints, monitoring, or both.', 'enum' => ['hints', 'monitoring', 'both'], 'default' => 'both'],
                'max_pages' => ['type' => 'integer', 'description' => 'Pages to sample per crawl for hint inventories (default 400).', 'minimum' => 20, 'default' => 400],
                'sample_urls_per_hint' => ['type' => 'integer', 'description' => 'Sample URLs per hint in inventories (also accepts sample_limit as alias).', 'minimum' => 0, 'default' => 2],
                'primary_host' => ['type' => 'boolean', 'description' => 'Scope hint samples to each crawl’s primary host.', 'default' => false],
                'filter' => ['type' => 'string', 'description' => 'Optional page filter for hint inventories.'],
            ],
        ];
        $T['audisto_list_pages'] = [
            'title' => 'List pages (URLs)',
            'description' => 'List URLs found in a crawl. Default fields: id, url, level, status, error, download_time, user_level. Filters: status (page enum, e.g. status:2 ≈ Crawled – NOT HTTP and NOT 0), level, url, error, user_level, host (numeric ID), cluster (numeric ID), hint (real hint ID from deep=1 or audisto_hint_inventory, never 0), http_status, language, indexable, …. Prefer audisto_hint_inventory / audisto_crawl_overview for hint counts; use this tool with filter=hint:<id> when you need the full URL list for one hint. deep=1 adds nested properties, hints, ranks, clusters, checks, host, … – heavy; combine with fields. There is no /crawls/{id}/hints endpoint. Do NOT use !internal/!root/!external or hostnames in page filters.',
            'path' => '/2.0/crawls/{crawl_id}/pages', 'params' => ['crawl_id' => $crawl] + $list, 'paged' => true,
        ];
        $T['audisto_get_page'] = [
            'title' => 'Get page (URL)',
            'description' => 'Get a single URL of a crawl by page ID. Use deep=1 for the full set of properties, hints, ranks, clusters and checks. Always look at hints on the page — they frequently flag technical SEO and structural issues.',
            'path' => '/2.0/crawls/{crawl_id}/pages/{page_id}',
            'params' => ['crawl_id' => $crawl, 'page_id' => ['type' => 'integer', 'description' => 'Page (URL) ID.', 'required' => true]] + $single,
        ];
        $T['audisto_get_page_cache'] = [
            'title' => 'Get cached page data',
            'description' => 'Get one cached crawl artefact of a page (HTTP headers, body, parsed/abstract HTML, rendering console/errors, analyzed hints). Always pass "part" (e.g. response/body, response/html/parsed). Omit "part" only to get this tool\'s part catalog locally – Audisto has no list endpoint at …/cached (bare …/cached → HTTP 404). Missing artefacts for a page also 404. For SEO/structure: response/analyzed/hints or rendering/analyzed/hints. For cluster design from markup: response/html/parsed or rendering/html/parsed (and response/body). Long text is cut at max_chars.',
            'path' => '/2.0/crawls/{crawl_id}/pages/{page_id}/cached', 'cache_part' => true,
            'params' => [
                'crawl_id' => $crawl,
                'page_id' => ['type' => 'integer', 'description' => 'Page (URL) ID.', 'required' => true],
                'part' => ['type' => 'string', 'description' => 'Required to fetch content. One of the enum values (e.g. response/body). Omit only to list the enum locally without calling Audisto.', 'enum' => self::PARTS],
                'max_chars' => ['type' => 'integer', 'description' => 'Max characters of text returned (default 20000).', 'minimum' => 500, 'local' => true],
            ] + $single,
        ];
        $linkList = $list;
        $linkList['filter'] = ['type' => 'string', 'description' => 'Link filter list. CRITICAL: use source_page / target_page with numeric page IDs — NOT id_source, id_target, source_id, target_id, source, or target (those cause Audisto HTTP 400). Outgoing from page X: source_page:X. Incoming to page X: target_page:X. Also valid: type, reach (0 internal, 1 network, 2 external), rel, origin. Example: "source_page:123,reach:0".'];
        $T['audisto_list_links'] = [
            'title' => 'List links',
            'description' => 'List links between URLs of a crawl. Default response fields: id, id_source, id_target, type, reach (0 internal, 1 network, 2 external). deep=1 adds source/target page objects; use fields e.g. "id_source,id_target,source/url,target/url". Filter by page with source_page / target_page (numeric page IDs). Wrong and rejected by Audisto: id_source, id_target, target_id, source. Outgoing: filter=source_page:X; incoming: filter=target_page:X. Also type, reach, rel, origin.',
            'path' => '/2.0/crawls/{crawl_id}/links', 'params' => ['crawl_id' => $crawl] + $linkList, 'paged' => true, 'link_filters' => true,
        ];
        $T['audisto_list_histories'] = [
            'title' => 'List histories',
            'description' => 'List histories (crawl series over time) with their crawl and scheduling settings.',
            'path' => '/2.0/histories', 'params' => $list, 'paged' => true,
        ];
        $T['audisto_get_history'] = [
            'title' => 'Get history',
            'description' => 'Get a single history.',
            'path' => '/2.0/histories/{history_id}',
            'params' => ['history_id' => ['type' => 'integer', 'description' => 'History ID.', 'required' => true]] + $single,
        ];
        $T['audisto_get_history_data'] = [
            'title' => 'Get history time series',
            'description' => 'Aggregated data of a history over time for one cluster and aggregate. Cluster refs: !root (all pages), !internal, !external or a user defined reference. Aggregate IDs: see audisto_reference (e.g. 2 = HTTP Status, 12 = Totals, 59 = Finish Time, 69 = Canonical Groups). Use deep=1 for labelled types. Filter examples: "value:2", "value:[301,302]", "range:0..10)" (last 10 crawls), "range:[2019-02-01..2019-03-01)".',
            'path' => '/2.0/histories/{history_id}/clusters/{cluster_ref}/{aggregate_id}',
            'params' => [
                'history_id' => ['type' => 'integer', 'description' => 'History ID.', 'required' => true],
                'cluster_ref' => ['type' => 'string', 'description' => 'History cluster reference ONLY for this tool: !root, !internal, !external, or a custom ref. Not valid as audisto_list_pages filter.', 'required' => true, 'default' => '!root', 'pattern' => '^[A-Za-z0-9_!.\\-]+$'],
                'aggregate_id' => ['type' => 'integer', 'description' => 'Aggregate ID (1-74).', 'required' => true],
            ] + $list,
        ];
        $T['audisto_monitoring'] = [
            'title' => 'Monitoring checks, requirements, alerts',
            'description' => 'Monitoring data of a crawl: resource "checks", "requirements" or "alerts". Pass "id" for a single item. Maps to /2.0/crawls/{crawl_id}/checks[/{id}], /checks/requirements[/{id}], /checks/alerts[/{id}].',
            'path' => '/2.0/crawls/{crawl_id}/checks', 'monitoring' => true, 'paged' => true,
            'params' => [
                'crawl_id' => $crawl,
                'resource' => ['type' => 'string', 'description' => 'What to fetch.', 'enum' => ['checks', 'requirements', 'alerts'], 'required' => true],
                'id' => ['type' => 'integer', 'description' => 'Optional single item ID.'],
            ] + $list,
        ];
        $T['audisto_canonical_groups'] = [
            'title' => 'Canonical groups',
            'description' => 'Canonical groups of a crawl. Without group_id lists groups (or all members when members=true); with group_id returns the group or its members (members=true). Maps to /2.0/crawls/{crawl_id}/groups/canonical[/{id}][/members].',
            'path' => '/2.0/crawls/{crawl_id}/groups/canonical', 'group' => true, 'paged' => true,
            'params' => [
                'crawl_id' => $crawl,
                'group_id' => ['type' => 'integer', 'description' => 'Optional group ID.'],
                'members' => ['type' => 'boolean', 'description' => 'Return members instead of group objects.', 'local' => true],
            ] + $list,
        ];
        $T['audisto_hreflang_groups'] = [
            'title' => 'Hreflang groups',
            'description' => 'Hreflang groups of a crawl. Without group_id lists groups; with group_id returns the group or its members (members=true). Maps to /2.0/crawls/{crawl_id}/groups/hreflang[/{id}][/members].',
            'path' => '/2.0/crawls/{crawl_id}/groups/hreflang', 'group' => true, 'paged' => true,
            'params' => [
                'crawl_id' => $crawl,
                'group_id' => ['type' => 'integer', 'description' => 'Optional group ID.'],
                'members' => ['type' => 'boolean', 'description' => 'Return members instead of group objects.', 'local' => true],
            ] + $list,
        ];
        $T['audisto_api_get'] = [
            'title' => 'Generic Audisto API GET',
            'description' => 'Escape hatch: read-only GET against a real Audisto API 2.0 path (must start with /2.0/). Prefer dedicated tools when they fit. There is NO /2.0/crawls/{id}/data and NO /2.0/crawls/{id}/hints (404). Crawl content: /pages, /links, /clusters, /checks, /groups/…; hints live on pages (deep/fields) or cache analyzed/hints; time-series: audisto_get_history_data. Put filter, fields, deep, chunk, chunksize (alias chunk_size), condensed into "query".',
            'path' => null, 'generic' => true, 'paged' => true,
            'params' => [
                'path' => [
                    'type' => 'string',
                    'description' => 'Real API path only. Examples: /2.0/crawls, /2.0/crawls/123, /2.0/crawls/123/pages, /2.0/crawls/123/links, /2.0/crawls/123/clusters, /2.0/histories/5/clusters/!root/2. Never invent /data or /hints under a crawl.',
                    'required' => true,
                ],
                'query' => ['type' => 'object', 'description' => 'Query parameters as key/value pairs (output is always JSON).'],
            ],
        ];
        $T['audisto_reference'] = [
            'title' => 'Reference & playbooks',
            'description' => 'Static reference (no API call). topic=overview (default): workflows. topic=api: filters, fields, aggregates. topic=clusters: design pasteable Audisto cluster scripts from crawl data. topic=scripting: Audisto Scripting Language (scopes/matchers). Call this before inventing cluster syntax.',
            'path' => null, 'static' => true,
            'params' => [
                'topic' => [
                    'type' => 'string',
                    'description' => 'Which cheat sheet to return.',
                    'enum' => Reference::TOPICS,
                    'default' => 'overview',
                ],
            ],
        ];
        return $T;
    }

    public static function inputSchema(array $def): array
    {
        $props = [];
        $req = [];
        foreach ($def['params'] as $name => $p) {
            $s = ['type' => $p['type'], 'description' => $p['description']];
            foreach (['enum', 'minimum', 'default', 'pattern'] as $k) if (isset($p[$k])) $s[$k] = $p[$k];
            // Open object bag (e.g. audisto_api_get.query): only declare type=object.
            // Do NOT set additionalProperties to {} (schema form) — Mistral’s connector
            // validator rejects that and drops the entire tools/list (all 19 tools).
            // Do NOT set additionalProperties:true either — some other clients disliked the
            // boolean form. Omitting the keyword ⇒ JSON Schema default (allow any keys).
            $props[$name] = $s;
            if (!empty($p['required'])) $req[] = $name;
        }
        // MCP requires root type "object". Always emit a JSON object for properties (never []).
        $schema = [
            'type' => 'object',
            'properties' => $props === [] ? new \stdClass() : $props,
            'additionalProperties' => false,
        ];
        if ($req) $schema['required'] = array_values($req);
        return $schema;
    }

    public static function listForMcp(): array
    {
        $out = [];
        foreach (self::all() as $name => $d) {
            $out[] = [
                'name' => $name,
                'title' => $d['title'],
                'description' => $d['description'],
                'inputSchema' => self::inputSchema($d),
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true],
            ];
        }
        return $out;
    }

    /** Validate and coerce arguments. @throws \InvalidArgumentException */
    /**
     * @param array<string,mixed> $args
     * @param list<string> $warnings
     * @return array<string,mixed>
     */
    public static function validate(array $def, array $args, array &$warnings = []): array
    {
        $params = $def['params'];
        // Cross-tool aliases LLMs invent (seen in production: sample_limit on compare_signals).
        if (isset($args['sample_limit']) && !isset($args['sample_urls_per_hint'])
            && isset($params['sample_urls_per_hint']) && !isset($params['sample_limit'])) {
            $args['sample_urls_per_hint'] = $args['sample_limit'];
            unset($args['sample_limit']);
            $warnings[] = 'Mapped sample_limit → sample_urls_per_hint (this tool has no sample_limit).';
        }

        $clean = [];
        foreach ($params as $name => $p) {
            $v = $args[$name] ?? ($p['default'] ?? null);
            if ($v === null || $v === '') {
                if (!empty($p['required'])) throw new \InvalidArgumentException("Missing required argument: $name");
                continue;
            }
            switch ($p['type']) {
                case 'integer':
                    if (!is_numeric($v) || (string)(int)$v !== (string)(int)(float)$v) throw new \InvalidArgumentException("Argument $name must be an integer");
                    $v = (int)$v;
                    if (isset($p['minimum']) && $v < $p['minimum']) throw new \InvalidArgumentException("Argument $name must be >= " . $p['minimum']);
                    break;
                case 'boolean':
                    $v = is_bool($v) ? $v : in_array(strtolower((string)$v), ['1', 'true', 'yes'], true);
                    break;
                case 'object':
                    if (!is_array($v)) throw new \InvalidArgumentException("Argument $name must be an object");
                    break;
                default:
                    if (!is_string($v) && !is_numeric($v)) throw new \InvalidArgumentException("Argument $name must be a string");
                    $v = (string)$v;
                    if (isset($p['enum']) && !in_array($v, $p['enum'], true)) throw new \InvalidArgumentException("Argument $name must be one of: " . implode(', ', $p['enum']));
                    if (isset($p['pattern']) && !preg_match('/' . $p['pattern'] . '/', $v)) throw new \InvalidArgumentException("Argument $name has an invalid format");
            }
            $clean[$name] = $v;
        }
        // Soft-ignore unknown args (LLMs invent names); keep going with a warning.
        foreach ($args as $k => $_) {
            if (isset($params[$k])) continue;
            $warnings[] = "Ignored unknown argument \"$k\". Allowed: " . implode(', ', array_keys($params)) . '.';
        }
        return $clean;
    }

    /** Execute a tool. Returns ['data'=>mixed,'warnings'=>[], 'meta'=>[...]] */
    public static function run(string $name, array $args, ?Client $client): array
    {
        $defs = self::all();
        if (!isset($defs[$name])) throw new \InvalidArgumentException('Unknown tool: ' . $name);
        $def = $defs[$name];
        $warnings = [];
        $a = self::validate($def, $args, $warnings);

        if (!empty($def['static'])) {
            return ['data' => Reference::get($a['topic'] ?? 'overview'), 'warnings' => $warnings, 'meta' => ['static' => true, 'topic' => $a['topic'] ?? 'overview']];
        }

        if (!empty($def['compare'])) {
            if ($client === null) throw new \InvalidArgumentException('Audisto client required for crawl compare.');
            $r = CrawlCompare::run($client, $a);
            $r['warnings'] = array_merge($warnings, $r['warnings'] ?? []);
            return $r;
        }

        if (!empty($def['insight'])) {
            if ($client === null) throw new \InvalidArgumentException('Audisto client required for insight tools.');
            $r = match ((string)$def['insight']) {
                'overview' => Insights::crawlOverview($client, $a),
                'explain' => Insights::explainUrl($client, $a),
                'hints' => Insights::hintInventory($client, $a),
                'compare_signals' => Insights::compareSignals($client, $a),
                default => throw new \InvalidArgumentException('Unknown insight tool.'),
            };
            $r['warnings'] = array_merge($warnings, $r['warnings'] ?? []);
            return $r;
        }

        // Audisto has no directory at …/cached – bare path 404s. Return our enum locally instead.
        if (!empty($def['cache_part']) && !isset($a['part'])) {
            return [
                'data' => [
                    'parts' => self::PARTS,
                    'hint' => 'Call again with part set to one of these values, e.g. response/body or response/html/parsed. A missing artefact for that page returns HTTP 404 from Audisto.',
                ],
                'warnings' => $warnings,
                'meta' => ['static' => true, 'path' => null],
            ];
        }

        if (!empty($def['generic'])) {
            $path = '/' . ltrim($a['path'], '/');
            $query = (array)($a['query'] ?? []);
            $query = array_map(static fn($v) => is_bool($v) ? (int)$v : (is_scalar($v) ? $v : json_encode($v)), $query);
            unset($query['output']);
            $path = self::stripQuery($path, $query);
        } else {
            $path = self::buildPath($def, $a);
            $query = [];
            foreach (['filter', 'fields'] as $k) if (isset($a[$k])) $query[$k] = $a[$k];
            if (!empty($a['deep'])) $query['deep'] = 1;
        }

        $meta = [];
        if (isset($query['filter']) && !is_string($query['filter'])) {
            $query['filter'] = (string)$query['filter'];
        }
        $isLinks = !empty($def['link_filters']) || (isset($path) && str_contains($path, '/links'));
        if ($isLinks && isset($query['filter']) && is_string($query['filter']) && $query['filter'] !== '') {
            [$query['filter'], $fixNotes] = self::normalizeLinkFilter((string)$query['filter']);
            foreach ($fixNotes as $n) $warnings[] = $n;
        }
        $isPagesList = isset($path) && str_contains($path, '/pages') && !str_contains($path, '/cached') && !str_contains($path, '/links');
        if ($isPagesList && isset($query['filter']) && is_string($query['filter']) && $query['filter'] !== '') {
            [$query['filter'], $pfNotes] = self::normalizePageFilter((string)$query['filter']);
            foreach ($pfNotes as $n) $warnings[] = $n;
            if ($client !== null && isset($a['crawl_id'])) {
                $query['filter'] = self::rewriteGuessedHost($client, (int)$a['crawl_id'], (string)$query['filter'], $warnings);
            }
        }

        if (!empty($def['compact_crawls'])) {
            // Always slim API request + response; full settings belong on audisto_get_crawl.
            unset($query['deep']);
            $query['fields'] = is_string($def['default_fields'] ?? null) && $def['default_fields'] !== ''
                ? $def['default_fields']
                : 'id,name,status';
        } elseif (!isset($query['fields']) && !empty($def['default_fields']) && is_string($def['default_fields'])) {
            $query['fields'] = $def['default_fields'];
            $warnings[] = 'Applied default fields=' . $def['default_fields'] . ' for a compact list. Pass fields=… for more detail, or use audisto_get_crawl for one crawl.';
        }

        if (!empty($def['paged'])) {
            $max = max(1, Settings::int('max_chunk_size'));
            $def0 = !empty($def['default_chunk_size'])
                ? max(1, (int)$def['default_chunk_size'])
                : max(1, Settings::int('default_chunk_size'));
            $size = isset($a['chunk_size']) ? (int)$a['chunk_size'] : (isset($query['chunksize']) ? (int)$query['chunksize'] : (isset($query['chunk_size']) ? (int)$query['chunk_size'] : $def0));
            if ($size > $max) { $warnings[] = "chunk_size $size exceeds the server maximum; clamped to $max."; $size = $max; }
            $query['chunksize'] = $size;
            unset($query['chunk_size']);
            $query['chunk'] = (int)($a['chunk'] ?? $query['chunk'] ?? 0);
            $meta['chunk'] = $query['chunk'];
            $meta['chunk_size'] = $size;
        }
        try {
            $res = self::getWithFilterRetry($client, $path, $query, $isPagesList, $warnings);
        } catch (AudistoException $e) {
            // Compact crawl list: retry with the proven minimal field set if Audisto rejects richer names.
            if (!empty($def['compact_crawls'])
                && is_string($query['fields'] ?? null)
                && $query['fields'] !== 'id,name,status'
                && (stripos($e->getMessage(), 'field') !== false
                    || stripos($e->getMessage(), 'Property') !== false
                    || stripos($e->getMessage(), 'unknown') !== false
                    || $e->httpStatus === 400)) {
                $query['fields'] = 'id,name,status';
                $warnings[] = 'Crawl list fields were reduced to id,name,status after Audisto rejected the richer field list.';
                $res = self::getWithFilterRetry($client, $path, $query, $isPagesList, $warnings);
            } else {
                throw $e;
            }
        }
        $meta += ['path' => $path, 'cached' => $res['cached'], 'api_ms' => $res['ms'], 'api_bytes' => $res['bytes']];
        $data = $res['data'];

        if (!empty($def['compact_crawls'])) {
            $data = self::compactCrawlListPayload($data);
            $meta['compact'] = true;
            $note = 'Compact catalogue only. For clusters, checks, robots, scripting, or extra starting points on a crawl, call audisto_get_crawl with that crawl_id.';
            if (is_array($data) && !array_is_list($data)) {
                $data['_note'] = $note;
            } else {
                $data = ['items' => is_array($data) ? $data : [$data], '_note' => $note];
            }
        }

        if (!empty($def['cache_part'])) {
            $meta['string_limit'] = min(Settings::int('max_output_chars'), (int)($a['max_chars'] ?? 20000));
            if (is_string($data) && mb_strlen($data) > $meta['string_limit']) $warnings[] = 'Text was cut at ' . $meta['string_limit'] . ' characters (max_chars).';
        }
        return ['data' => $data, 'warnings' => $warnings, 'meta' => $meta];
    }

    /**
     * Slim crawl catalogue rows: id/name/status/dates + one primary start_url.
     * Drops clusters, checks, robots, additional starting points, etc.
     */
    private static function compactCrawlListPayload(mixed $data): mixed
    {
        $mapItems = static function (array $items): array {
            $out = [];
            foreach ($items as $row) {
                if (!is_array($row)) continue;
                $out[] = self::compactCrawlListItem($row);
            }
            return $out;
        };
        if (is_array($data) && isset($data['items']) && is_array($data['items']) && array_is_list($data['items'])) {
            $data['items'] = $mapItems($data['items']);
            return $data;
        }
        if (is_array($data) && array_is_list($data)) {
            return $mapItems($data);
        }
        if (is_array($data) && isset($data['id'])) {
            return self::compactCrawlListItem($data);
        }
        return $data;
    }

    /** @param array<string,mixed> $row */
    private static function compactCrawlListItem(array $row): array
    {
        $status = $row['status'] ?? null;
        $out = [
            'id' => (int)($row['id'] ?? 0),
            'name' => (string)($row['name'] ?? ''),
            'status' => is_array($status)
                ? ['id' => $status['id'] ?? null, 'value' => $status['value'] ?? null]
                : $status,
        ];
        if (isset($row['created']) || isset($row['creation_date'])) {
            $out['created'] = $row['created'] ?? $row['creation_date'];
        }
        if (isset($row['finished']) || isset($row['finish_time'])) {
            $out['finished'] = $row['finished'] ?? $row['finish_time'];
        }

        $start = $row['url'] ?? $row['seed'] ?? $row['start_url'] ?? null;
        if (is_array($start)) {
            $start = $start['url'] ?? $start['value'] ?? null;
        }
        if ((!is_string($start) || $start === '') && isset($row['starting_points']) && is_array($row['starting_points']) && $row['starting_points'] !== []) {
            $first = $row['starting_points'][0] ?? reset($row['starting_points']);
            $start = is_string($first) ? $first : (is_array($first) ? ($first['url'] ?? $first['value'] ?? null) : null);
        }
        if ((!is_string($start) || $start === '') && isset($row['start_urls']) && is_array($row['start_urls']) && $row['start_urls'] !== []) {
            $first = $row['start_urls'][0] ?? reset($row['start_urls']);
            $start = is_string($first) ? $first : (is_array($first) ? ($first['url'] ?? $first['value'] ?? null) : null);
        }
        if (is_string($start) && $start !== '') {
            $out['start_url'] = $start;
        }
        return $out;
    }

    /**
     * LLMs often invent host:1. Resolve the crawl’s real primary host and rewrite, or drop host:1.
     *
     * @param list<string> $warnings
     */
    public static function rewriteGuessedHost(Client $client, int $crawlId, string $filter, array &$warnings): string
    {
        if ($crawlId <= 0 || !preg_match('/(?:^|,)host:1(?:,|$)/', $filter)) {
            return $filter;
        }
        try {
            [$hid, $label] = CrawlCompare::resolvePrimaryHostPublic($client, $crawlId, $warnings);
            if ($hid > 0 && $hid !== 1) {
                $filter = preg_replace('/(?<=^|,)host:1(?=,|$)/', 'host:' . $hid, $filter) ?? $filter;
                $warnings[] = 'Rewrote guessed host:1 → host:' . $hid
                    . ($label !== '' ? " ($label)" : '')
                    . '. Never invent host IDs — use deep=1 or primary_host on compare/overview tools.';
                return $filter;
            }
        } catch (\Throwable $e) {
            $warnings[] = 'Could not resolve real host for guessed host:1 (' . $e->getMessage() . '); dropping host:1 from filter.';
            $filter = preg_replace('/(^|,)host:1(?=,|$)/', '$1', $filter) ?? $filter;
            $filter = trim(str_replace(',,', ',', $filter), ',');
        }
        return $filter;
    }

    /**
     * On Audisto "Misconfigured filter", retry without host: or with a single selective clause.
     *
     * @param list<string> $warnings
     * @return array{status:int,data:mixed,bytes:int,cached:bool,ms:int,url:string}
     */
    private static function getWithFilterRetry(?Client $client, string $path, array $query, bool $isPagesList, array &$warnings): array
    {
        if ($client === null) {
            throw new \InvalidArgumentException('Audisto client required.');
        }
        try {
            return $client->get($path, $query);
        } catch (AudistoException $e) {
            if (!$isPagesList || empty($query['filter']) || !is_string($query['filter'])) {
                throw $e;
            }
            if (stripos($e->getMessage(), 'Misconfigured filter') === false) {
                throw $e;
            }
            $orig = (string)$query['filter'];
            $clauses = preg_split('/,(?![^\[]*\])/', $orig) ?: [];
            $clauses = array_values(array_filter(array_map('trim', $clauses), static fn($c) => $c !== ''));
            if (count($clauses) < 2) {
                throw $e;
            }

            // 1) Drop host:… (often wrong / incompatible in multi-clause) and retry.
            $withoutHost = array_values(array_filter($clauses, static fn($c) => !preg_match('/^host\s*:/i', $c)));
            if (count($withoutHost) > 0 && count($withoutHost) < count($clauses)) {
                $try = $query;
                $try['filter'] = implode(',', $withoutHost);
                try {
                    $res = $client->get($path, $try);
                    $warnings[] = 'Audisto rejected multi-clause filter "' . $orig
                        . '"; retried without host: as "' . $try['filter'] . '". Prefer resolving host via deep=1 or primary_host; or use a single clause (hint:/http_status:).';
                    return $res;
                } catch (AudistoException) {
                    // fall through
                }
            }

            // 2) Prefer one selective clause: hint > http_status > url > status > first non-host.
            $priority = ['hint', 'http_status', 'url', 'status', 'level', 'error', 'indexable'];
            $pick = null;
            foreach ($priority as $key) {
                foreach ($withoutHost ?: $clauses as $c) {
                    if (preg_match('/^' . preg_quote($key, '/') . '\s*:/i', $c)) {
                        $pick = $c;
                        break 2;
                    }
                }
            }
            if ($pick === null) {
                foreach ($clauses as $c) {
                    if (!preg_match('/^host\s*:/i', $c)) {
                        $pick = $c;
                        break;
                    }
                }
            }
            if ($pick === null) {
                throw $e;
            }
            $try = $query;
            $try['filter'] = $pick;
            try {
                $res = $client->get($path, $try);
                $warnings[] = 'Audisto rejected filter "' . $orig
                    . '"; retried with single clause "' . $pick
                    . '". Next time: one clause first, then AND with commas; never guess host:1.';
                return $res;
            } catch (AudistoException) {
                throw $e;
            }
        }
    }

    /**
     * Normalize / reject common page-filter mistakes before they hit Audisto.
     * Seen in production logs: host:www…, host:[0,1,2], url:[a,b], cluster:!internal,
     * status:0/4/5/6, "status:2 AND level:1", "status:2 level:1", link keys on pages.
     *
     * @return array{0:string,1:list<string>} cleaned filter, warnings
     */
    public static function normalizePageFilter(string $filter): array
    {
        $warnings = [];
        $parts = [];
        $filter = trim($filter);
        if ($filter === '') return ['', $warnings];

        // Boolean / logical operators outside quotes → Audisto "Misconfigured filter".
        $bareAll = self::filterStripQuoted($filter);
        if (preg_match('/\b(AND|OR)\b/i', $bareAll) || str_contains($bareAll, '&&') || str_contains($bareAll, '||')) {
            throw new \InvalidArgumentException(
                'Misconfigured page filter: do not use AND/OR/&&/||. Combine filters with commas only '
                . '(e.g. status:2,level:1). Your filter was: ' . $filter
            );
        }

        $chunks = preg_split('/,(?![^\[]*\])/', $filter) ?: [];
        foreach ($chunks as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '') continue;

            if (preg_match('/^!(root|internal|external)$/i', $chunk)) {
                throw new \InvalidArgumentException(
                    'Invalid page filter "' . $chunk . '". !root / !internal / !external are ONLY for audisto_get_history_data cluster_ref, '
                    . 'not for audisto_list_pages. Use numeric cluster:<id> or omit cluster.'
                );
            }
            if (!preg_match('/^([A-Za-z0-9_!\/]+)\s*:\s*(.*)$/s', $chunk, $m)) {
                throw new \InvalidArgumentException(
                    'Misconfigured page filter near "' . $chunk . '". Expected key:value pairs separated by commas '
                    . '(e.g. status:2,level:1 or http_status:[301,302]). No spaces as operators; no AND/OR keywords.'
                );
            }
            $key = $m[1];
            $val = trim($m[2]);
            $keyL = strtolower($key);
            if ($val === '') {
                throw new \InvalidArgumentException(
                    'Misconfigured page filter "' . $key . ':". Value is empty. Example: status:2 or http_status:404.'
                );
            }
            $valBare = $val;
            if (preg_match('/^"(.*)"$/s', $val, $qm)) $valBare = $qm[1];
            elseif (preg_match('/^\'(.*)\'$/s', $val, $qm)) $valBare = $qm[1];

            // "status:2 level:1" (space instead of comma) lands as one chunk with a second key: in the value.
            $valCheck = self::filterStripQuoted($valBare);
            if (preg_match('/\s+[A-Za-z_][A-Za-z0-9_]*\s*:/', $valCheck)) {
                throw new \InvalidArgumentException(
                    'Misconfigured page filter near "' . $chunk . '". Separate filters with commas, not spaces '
                    . '(e.g. status:2,level:1 — not "status:2 level:1").'
                );
            }

            if (preg_match('/^!(root|internal|external)$/i', $key) || preg_match('/^!(root|internal|external)$/i', $valBare)) {
                throw new \InvalidArgumentException(
                    'Invalid page filter involving "' . $chunk . '". History refs !root/!internal/!external are not page filters. '
                    . 'Use cluster:<numeric_id> only after you know the ID, or filter by url / http_status / status:2.'
                );
            }

            $linkOnly = ['id_source', 'id_target', 'source_id', 'target_id', 'source_page', 'target_page', 'source', 'target'];
            if (in_array($keyL, $linkOnly, true)) {
                throw new \InvalidArgumentException(
                    'Invalid page filter "' . $key . '". That property is for audisto_list_links (source_page / target_page), not audisto_list_pages.'
                );
            }

            if ($keyL === 'url' && str_starts_with($valBare, '[')) {
                throw new \InvalidArgumentException(
                    'Invalid page filter url:[…]. Audisto allows only a single url value. Use one url:"https://…" (or path) per call.'
                );
            }

            // Single numeric ID only (lists → "Value must be a number at [0,1,2]").
            foreach (['host', 'cluster'] as $idKey) {
                if ($keyL !== $idKey) continue;
                if (str_starts_with($valBare, '[')) {
                    throw new \InvalidArgumentException(
                        'Invalid page filter ' . $idKey . ':[…]. ' . $idKey . ' accepts a single numeric ID only (not a list'
                        . ($idKey === 'host' ? ', not a hostname' : '') . '). '
                        . ($idKey === 'host'
                            ? 'Read host.id from a sample page with deep=1, or filter by url:"https://www.example.com/…".'
                            : 'Use cluster:42. !root/!internal/!external are only for audisto_get_history_data cluster_ref.')
                    );
                }
                if (!preg_match('/^[1-9]\d*$/', $valBare)) {
                    throw new \InvalidArgumentException(
                        'Invalid page filter ' . $idKey . ':' . $valBare . '. ' . $idKey . ' must be a numeric ID ≥ 1'
                        . ($idKey === 'host'
                            ? (', not a hostname. Prefer url:"https://' . (preg_match('/^[A-Za-z0-9.-]+$/', $valBare) ? $valBare : 'www.example.com') . '/…" when you only know the domain.')
                            : '. !root/!internal/!external are only for audisto_get_history_data cluster_ref.')
                    );
                }
            }

            // indexable is boolean-ish 1=yes; production: indexable:0 → "Unknown value 0". Prefer omitting or indexable:1.
            if ($keyL === 'indexable') {
                $ids = self::filterScalarOrList($valBare);
                foreach ($ids as $id) {
                    if ($id === '0' || strcasecmp($id, 'false') === 0 || strcasecmp($id, 'no') === 0) {
                        throw new \InvalidArgumentException(
                            'Invalid page filter indexable:0. Audisto rejects 0 here (HTTP 400 "Unknown value 0"). '
                            . 'Use indexable:1 for indexable pages, or omit indexable and filter another way.'
                        );
                    }
                }
            }

            // Enums where 0 is never valid (level:0 is fine and must stay allowed).
            foreach (['status', 'error', 'hint', 'content_class'] as $enumKey) {
                if ($keyL !== $enumKey) continue;
                $ids = self::filterScalarOrList($valBare);
                foreach ($ids as $id) {
                    if ($id === '0') {
                        throw new \InvalidArgumentException(
                            'Invalid page filter "' . $key . ':0". Audisto rejects 0 (HTTP 400 "Unknown value 0"). '
                            . ($enumKey === 'status'
                                ? 'status is the crawl-page enum (status:2 ≈ Crawled), not HTTP – use http_status:200 for HTTP codes. '
                                : '')
                            . 'Discover real ' . $enumKey . ' IDs from a sample page with deep=1; never invent IDs.'
                        );
                    }
                    if ($enumKey === 'status' && preg_match('/^[1-5]\d{2}$/', $id)) {
                        throw new \InvalidArgumentException(
                            'Invalid page filter status:' . $id . '. That looks like an HTTP code – use http_status:' . $id
                            . ' instead (status is the crawl-page enum, e.g. status:2 ≈ Crawled).'
                        );
                    }
                    // Production logs: invented status:4/5/6 → "Unknown value N". 1≈Unprocessed, 2≈Crawled; docs also show 10.
                    if ($enumKey === 'status' && in_array($id, ['4', '5', '6'], true)) {
                        throw new \InvalidArgumentException(
                            'Invalid page filter status:' . $id . '. That ID is usually not a valid crawl-page status '
                            . '(Audisto returns "Unknown value ' . $id . '"). Prefer status:2 (Crawled) or discover real '
                            . 'status IDs from a sample page with deep=1; use http_status for HTTP codes.'
                        );
                    }
                    if (in_array($enumKey, ['error', 'hint', 'content_class'], true) && !preg_match('/^[1-9]\d*$/', $id)) {
                        throw new \InvalidArgumentException(
                            'Invalid page filter ' . $key . ':' . $id . '. Use a real numeric ' . $enumKey
                            . ' ID from a sample page (deep=1); never invent values.'
                        );
                    }
                }
            }

            $parts[] = $key . ':' . $val;
        }
        return [implode(',', $parts), $warnings];
    }

    /** Replace quoted string literals so AND/OR / nested key: checks ignore string contents. */
    private static function filterStripQuoted(string $s): string
    {
        $out = preg_replace('/"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'/', '""', $s);
        return is_string($out) ? $out : $s;
    }

    /** @return list<string> */
    private static function filterScalarOrList(string $valBare): array
    {
        if (preg_match('/^\[(.*)\]$/s', $valBare, $m)) {
            $out = [];
            foreach (preg_split('/,(?![^\"]*\")/', $m[1]) ?: [] as $item) {
                $item = trim($item);
                if ($item === '') continue;
                if (preg_match('/^"(.*)"$/s', $item, $qm)) $item = $qm[1];
                $out[] = $item;
            }
            return $out;
        }
        return [$valBare];
    }

    /** @deprecated use normalizePageFilter */
    public static function checkPageFilter(string $filter): array
    {
        [, $warnings] = self::normalizePageFilter($filter);
        return $warnings;
    }

    /**
     * Audisto help pages still document filter=id_source / id_target, but the live API rejects those
     * ("Property name … is unknown"). Official tooling uses target_page (and symmetrically source_page).
     * Rewrite common LLM mistakes; reject bare source/target (those are nested fields, not filters).
     *
     * @return array{0:string,1:list<string>} rewritten filter, warnings
     */
    public static function normalizeLinkFilter(string $filter): array
    {
        $aliases = [
            'id_source' => 'source_page',
            'source_id' => 'source_page',
            'id_target' => 'target_page',
            'target_id' => 'target_page',
        ];
        $forbidden = ['source' => 'source_page', 'target' => 'target_page'];
        $parts = [];
        $warnings = [];
        // Split on commas that separate filters (not commas inside [a,b] lists).
        $chunks = preg_split('/,(?![^\[]*\])/', $filter) ?: [];
        foreach ($chunks as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '') continue;
            if (!preg_match('/^([A-Za-z0-9_!]+)\s*:(.*)$/s', $chunk, $m)) {
                $parts[] = $chunk;
                continue;
            }
            $key = $m[1];
            $val = $m[2];
            if (isset($forbidden[$key])) {
                throw new \InvalidArgumentException(
                    'Invalid link filter "' . $key . ':…". Use ' . $forbidden[$key] . ':<numeric_page_id> '
                    . '(outgoing: source_page:X, incoming: target_page:X). '
                    . '"' . $key . '" is a nested fields path (fields=' . $key . '/url), not a filter key. '
                    . 'Do not use id_source / id_target / target_id — Audisto returns HTTP 400 for those.'
                );
            }
            if (isset($aliases[$key])) {
                $new = $aliases[$key];
                $warnings[] = 'Rewrote link filter ' . $key . ' → ' . $new . ' (Audisto rejects ' . $key . ' as a filter property).';
                $key = $new;
            }
            $parts[] = $key . ':' . $val;
        }
        return [implode(',', $parts), $warnings];
    }

    private static function stripQuery(string $path, array &$query): string
    {
        if (($i = strpos($path, '?')) !== false) {
            parse_str(substr($path, $i + 1), $extra);
            $query += $extra;
            $path = substr($path, 0, $i);
        }
        return $path;
    }

    private static function buildPath(array $def, array $a): string
    {
        $path = (string)$def['path'];
        if (!empty($def['monitoring'])) {
            $path = '/2.0/crawls/' . (int)$a['crawl_id'] . '/checks';
            if ($a['resource'] !== 'checks') $path .= '/' . $a['resource'];
            if (isset($a['id'])) $path .= '/' . (int)$a['id'];
            return $path;
        }
        if (!empty($def['group'])) {
            $path = str_replace('{crawl_id}', (string)(int)$a['crawl_id'], $path);
            if (isset($a['group_id'])) $path .= '/' . (int)$a['group_id'];
            if (!empty($a['members'])) $path .= '/members';
            return $path;
        }
        if (!empty($def['cache_part'])) {
            $path = '/2.0/crawls/' . (int)$a['crawl_id'] . '/pages/' . (int)$a['page_id'] . '/cached';
            if (isset($a['part'])) $path .= '/' . $a['part'];
            return $path;
        }
        return preg_replace_callback('/\{(\w+)\}/', static function ($m) use ($a) {
            $v = (string)($a[$m[1]] ?? '');
            return $v;
        }, $path);
    }

    /** @deprecated use Reference::get() */
    public static function reference(?string $topic = null): array
    {
        return Reference::get($topic);
    }
}
