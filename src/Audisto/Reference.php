<?php
declare(strict_types=1);
namespace AudistoMcp\Audisto;

/**
 * Static cheat sheets handed to MCP clients via audisto_reference.
 * Keep topics focused – dump everything at once and the LLM burns tokens for nothing.
 */
final class Reference
{
    public const TOPICS = ['overview', 'api', 'clusters', 'scripting'];

    public static function get(?string $topic = null): array
    {
        $topic = strtolower(trim((string)$topic));
        if ($topic === '' || $topic === 'all') $topic = 'overview';
        if (!in_array($topic, self::TOPICS, true)) {
            return [
                'error' => 'Unknown topic: ' . $topic,
                'hint' => 'Use one of: ' . implode(', ', self::TOPICS),
                'topics' => self::TOPICS,
            ];
        }
        return match ($topic) {
            'api' => self::api(),
            'clusters' => self::clusters(),
            'scripting' => self::scripting(),
            default => self::overview(),
        };
    }

    private static function overview(): array
    {
        return [
            'about' => 'Audisto MCP Server – read-only bridge to the Audisto SEO crawler API 2.0. Cannot create crawls or change Audisto settings; analysis + pasteable config only.',
            'topics' => [
                'overview' => 'This page (workflows + how to use the tools, including crawl compare).',
                'api' => 'Filter/fields/pagination, history aggregates, cache parts.',
                'clusters' => 'How to propose Audisto clusters from crawl data and emit pasteable Audisto Scripting Language.',
                'scripting' => 'Audisto Scripting Language: entities, conditions, scopes, matchers.',
            ],
            'crawl_compare' => [
                'tool' => 'audisto_compare_crawls (on by default; Settings → Crawl compare to disable)',
                'when' => 'User asks what changed between two crawls, internal URL counts, new 404s, title/canonical changes.',
                'use' => 'crawl_id_a + crawl_id_b; mode=urls|http_status|title_canonical; optional primary_host, preset, filter (ANDed).',
                'examples' => [
                    'Own-domain URL counts: mode=urls, primary_host=true (optionally preset=crawled)',
                    'New/changed 404s: mode=http_status, primary_host=true, filter=http_status:404',
                    'Indexable only: preset=indexable (with primary_host if own host)',
                    'Title/canonical flips: mode=title_canonical, primary_host=true, preset=crawled',
                ],
                'tip' => 'Prefer primary_host over guessing host:1. Host IDs are resolved per crawl. Unfiltered compare includes external tracking URLs. Do not pull both crawls via list_pages to diff in the model.',
            ],
            'call' => 'Call audisto_reference again with argument topic=<name>.',
            'workflows' => [
                'explore_crawl' => [
                    'steps' => [
                        'audisto_crawl_overview (omit crawl_id for latest finished) – snapshot: meta, page sample, top hints, monitoring',
                        'Or: audisto_list_crawls → audisto_get_crawl → small audisto_list_pages sample',
                        'Drill down with audisto_explain_url, audisto_hint_inventory, audisto_monitoring, links/groups as needed',
                    ],
                    'tips' => [
                        'Always pass fields and chunk_size; filter on the API (do not download everything and filter locally).',
                        'deep=1 is heavy – only when you need nested objects; always combine with fields. Hint counts: prefer audisto_hint_inventory; full URL list for one hint: list_pages filter=hint:<id>.',
                        'Use audisto_reference topic=api for filter/fields/deep syntax.',
                        'Treat hints as first-class findings, not optional noise.',
                    ],
                ],
                'review_hints' => [
                    'why' => 'Audisto hints flag concrete technical SEO problems and structural issues (indexation/canonical/hreflang/linking/rendering and more). They are usually among the most actionable crawl signals. Always consider them when the user asks about quality, errors or SEO health.',
                    'steps' => [
                        'Do NOT call /2.0/crawls/{id}/hints – that path does not exist (404).',
                        'Prefer audisto_hint_inventory (or overview) for sampled counts + example URLs',
                        'Then for ONE hint id load every matching URL: audisto_list_pages filter=hint:<id> (never hint:0). Add deep=1,fields=id,url,hints only if you need nested hint objects on each row',
                        'For detail on a URL: audisto_explain_url or audisto_get_page_cache part=response/analyzed/hints',
                        'Canonical/hreflang group tools also carry group-level hints when discussing duplicates or international setup',
                    ],
                ],
                'compare_crawls' => [
                    'goal' => 'What changed between two crawls (counts, new/removed URLs, status/title/canonical flips, hints, monitoring)? Same host / “internal” only?',
                    'steps' => [
                        'audisto_list_crawls – pick crawl_id_a (older) and crawl_id_b (newer)',
                        'Own-domain URL/status/title: audisto_compare_crawls (primary_host, presets, modes urls|http_status|title_canonical)',
                        'Hint / monitoring deltas: audisto_compare_signals what=hints|monitoring|both',
                        'Summarise counts first; only cite sample URLs from the tool samples',
                    ],
                ],
                'design_clusters' => [
                    'goal' => 'User asks for sensible clusters for their domain, pasteable into Audisto frontend for future crawls.',
                    'steps' => [
                        'Load latest crawl (audisto_list_crawls / audisto_get_crawl)',
                        'Run audisto_hint_inventory (or overview) – technical/issue clusters should be driven by real hints on this crawl, not by inventing Word/Char Count buckets',
                        'Sample many URLs via audisto_list_pages (path patterns, folders, page types) – multiple chunks if needed',
                        'When URL paths are ambiguous: fetch cached source for sample page_ids with audisto_get_page_cache (response/html/parsed, response/body, or rendering/html/parsed) and look for templates, CSS classes, data-attributes, H1/title patterns',
                        'Optionally check existing cluster assignments with deep=1 + fields including clusters',
                        'Call audisto_reference topic=clusters (and topic=scripting if unsure about syntax); browse https://audisto.com/hints/ for hint names/groups',
                        'Propose named clusters: (A) page types via Host+Path or HTML/DOM; (B) technical segments via Hint Equals "…" (combine granular hints with AND/OR). Avoid defaulting to Text Word Count / Char Count unless the user asked for length buckets',
                        'Output ONE Audisto Scripting Language block the user can paste into Audisto → project/crawl Settings → Clusters → text editor',
                    ],
                    'limits' => 'This MCP cannot push settings into Audisto. Deliver script text only; user pastes it.',
                ],
                'design_checks' => [
                    'goal' => 'User asks for Monitoring checks / requirements (Audisto Scripting Language CHECK …).',
                    'prefer_hints' => 'Requirements and IF-scopes should lean on Hint Equals "Exact title" (and combinations) plus HTTP Status / Meta Robots / Canonical facts. Prefer that over fragile HTML Contains strings or Word/Char Count thresholds unless the user wants content-length rules.',
                    'steps' => [
                        'audisto_hint_inventory / overview to see which hints already fire',
                        'Define IF as the page-type set (Host+Path or existing cluster logic)',
                        'REQUIREMENT lines: assert healthy state (e.g. HTTP Status Equals 200) and/or that critical hints must not appear – or cluster pages that DO carry a hint for follow-up',
                        'Use exact hint titles from inventory or https://audisto.com/hints/',
                        'Call topic=scripting for CHECK / REQUIREMENT syntax',
                    ],
                ],
            ],
            'output_format' => 'Tool results are text (TOON by default, or JSON). Prefer small, filtered responses: filter + fields + chunk_size on every list call; deep only when nested data is required.',
        ];
    }

    private static function api(): array
    {
        return [
            'about' => 'Audisto API 2.0 quick reference for these MCP tools. All tools are read-only.',
            'crawl_paths' => [
                'exist' => '/2.0/crawls, /2.0/crawls/{id}, …/pages, …/pages/{page_id}, …/pages/{page_id}/cached[/{part}], …/links, …/clusters, …/checks, …/checks/requirements, …/checks/alerts, …/groups/canonical, …/groups/hreflang',
                'history' => '/2.0/histories, /2.0/histories/{id}, /2.0/histories/{id}/clusters/{cluster_ref}/{aggregate_id} (use audisto_get_history_data – this is the only “data time series” endpoint)',
                'do_not_invent' => 'There is NO /2.0/crawls/{id}/data and NO /2.0/crawls/{id}/hints (both HTTP 404). Do not invent /data, /hints, /export, /dump under a crawl. Prefer dedicated MCP tools over audisto_api_get.',
            ],
            'filter_syntax' => 'filter=key:value,key2:[a,b]  (comma = AND, brackets = OR list). Strings may be quoted: language:en or language:"en".',
            'page_filters' => [
                'allowed_keys' => 'On audisto_list_pages / get_page lists: status, level, url, error, user_level, host, cluster, hint, plus extended properties (http_status, language, indexable, …).',
                'status_vs_http_status' => 'CRITICAL: status is the crawl-page enum (e.g. Crawled / Unprocessed), NOT the HTTP code. Typical: status:2 ≈ Crawled. Wrong: status:0 → 400 "Unknown value 0"; status:4/5/6 often → "Unknown value N" if invented; status:200 → use http_status:200. Discover real status/error/hint ids from a sample page (deep=1) – never invent enum IDs.',
                'host' => 'CRITICAL: host = single numeric host ID only (crawl-specific — never invent host:1). Wrong: host:www.example.com, host:[1,2,3], guessed host:1 → 400. Right: host:123 from deep=1 host object, or primary_host=true on compare/overview. Prefer url:"https://www.example.com/…" if you only know the domain.',
                'cluster' => 'CRITICAL: cluster = single numeric cluster ID. Wrong: cluster:!internal, !internal, cluster:[1,2] → 400. Right: cluster:42. Refs !root/!internal/!external ONLY for audisto_get_history_data cluster_ref.',
                'url' => 'url accepts a single value only. Wrong: url:[a,b] → 400 "Filter url only allows a single value".',
                'hint' => 'hint expects a real numeric hint ID from a page’s hints array (deep=1). Wrong: hint:0 → 400 "Unknown value 0". There is no crawl-level /hints list endpoint.',
                'examples' => [
                    'status:2,level:1',
                    'http_status:[301,302]',
                    'url:"https://www.example.com/products"',
                    'cluster:15',
                    'hint:29',
                ],
                'common_400s' => 'Misconfigured filter → bad syntax (AND/OR keywords, spaces instead of commas, empty values) or a rejected multi-clause list. Never invent host:1 (IDs are crawl-specific) — use primary_host on compare/overview or host.id from deep=1; if host:…,hint:29 fails, retry with hint:29 alone. Unknown value N → invented enum (status:0/4/5/6, hint:0, indexable:0); Value must be a number → hostname or list on host/cluster; Property name … unknown → wrong key (!internal, id_source on pages; on links use source_page/target_page only).',
            ],
            'partial_response' => 'fields=id,url,level,properties/*  (Google Blogger style). With links: source/url, target/url.',
            'pagination' => 'chunk (zero-based page) and chunk_size; chunked lists return {chunk:{total,page,size}, items:[...]}.',
            'deep' => 'deep=1 adds nested data (properties, hints, ranks, clusters, checks, requirements, errors, host, duplicate_content, hreflang_members). Without deep you get flat core fields only (smaller/faster). Use deep only when you need nesting; always pair with fields=…. Do not replace API filters with “fetch all + filter in the model”.',
            'hints' => 'Hints are Audisto issue flags on pages/groups – NOT a standalone /2.0/crawls/{id}/hints collection (that 404s). Prefer audisto_hint_inventory / audisto_crawl_overview for sampled counts. For the full URL list of one hint: audisto_list_pages filter=hint:<id> (deep=1 + fields=id,url,hints only when nested objects are needed). Also: page cache analyzed/hints; canonical/hreflang group tools.',
            'history_cluster_refs' => [
                '_only_for' => 'audisto_get_history_data argument cluster_ref – NOT for audisto_list_pages filter',
                '!root' => 'All pages',
                '!internal' => 'Internal pages',
                '!external' => 'External pages',
                '(custom)' => 'User-defined cluster reference from crawl settings',
            ],
            'history_range_filter' => 'filter=range:0..10) last ten crawls; range:[2019-02-01..2019-03-01) date range; value:200 or value:[301,302] to select data points.',
            'page_cache_parts' => Tools::PARTS,
            'page_cache_how' => 'audisto_get_page_cache(crawl_id, page_id, part, max_chars?). Always pass part (enum). Omitting part returns the local part catalog only – do not call bare …/pages/{id}/cached (Audisto HTTP 404). Useful parts: response/html/parsed, rendering/html/parsed, response/body, response/header, response/analyzed/hints. A part that was not cached for that page also 404s.',
            'timeouts_and_concurrency' => [
                'audisto_api_timeout' => 'Audisto aborts long API calls after about 2 minutes and returns HTTP 504. This MCP client waits slightly longer by default (audisto_timeout ≈ 130s) so that 504 can arrive, then surfaces a shrink-the-request hint.',
                'on_504_or_client_timeout' => 'Lower chunk_size, drop deep=1, use fields=…, add filters. Retry – Audisto may serve a cached faster response. Do not blindly enlarge timeouts as the first fix.',
                'one_request_per_key' => 'Only one Audisto request at a time per API key (HTTP 429 from Audisto otherwise). This server serializes calls with a DB lock per API credentials; if the lock wait times out you get HTTP 503 – retry shortly. Parallel MCP clients sharing the same Audisto key queue on that lock.',
            ],
            'link_filters' => [
                'critical' => 'On audisto_list_links, page filters are source_page and target_page (numeric page IDs). The help-page examples filter=id_source / id_target are outdated and return HTTP 400 "Property name … is unknown". Also wrong: target_id, source_id, source, target.',
                'outgoing' => 'filter=source_page:{page_id}  (links FROM that page)',
                'incoming' => 'filter=target_page:{page_id}  (links TO that page; used by Audisto data-downloader)',
                'other' => 'type (e.g. type:30x for redirects), reach (0 internal, 1 network, 2 external), rel, origin',
                'fields_vs_filter' => 'id_source / id_target / source/url / target/url are RESPONSE/fields names, not filter keys. Example fields: id_source,id_target,source/url,target/url with deep=1.',
                'examples' => [
                    'source_page:123,reach:0',
                    'target_page:456',
                    'type:30x',
                    'reach:2',
                ],
            ],
            'link_reach' => [0 => 'Internal', 1 => 'Network', 2 => 'External'],
            'history_aggregates' => Aggregates::LIST,
            'see_also' => ['topic=clusters', 'topic=scripting', 'topic=overview'],
        ];
    }

    private static function clusters(): array
    {
        return [
            'about' => 'Audisto clusters segment a crawl (page types, folders, technical buckets) so reports and history aggregates can be filtered. Default clusters always exist: all / internal / external (!root, !internal, !external in the API). Conditions can match URL parts, HTTP/HTML/DOM, AND processed analysis results — especially the Hint scope.',
            'where_to_paste' => 'Audisto UI → project or crawl Settings → Clusters → switch to the text editor → paste the script → save. Next crawl then uses the new clusters.',
            'prefer_hints_over_string_counts' => [
                'For technical / SEO / quality segments: use Hint Equals "Exact hint title" (combine several with AND/OR). Catalog: https://audisto.com/hints/',
                'Discover which hints fire on THIS crawl via audisto_hint_inventory before writing scripts; reuse those titles (case-sensitive arguments).',
                'Do NOT default to Text Word Count / Char Count / Title Word Count buckets or brittle HTML Contains "…" for issue detection — those are weaker proxies for problems Audisto already flags as hints.',
                'Word/Char Count clusters remain fine when the user explicitly wants content-length segments.',
                'Caveat: Hint scope runs during crawl analysis; not every post-crawl hint is always available at every stage — still prefer hints over reinventing them with string matches.',
            ],
            'hard_limits' => [
                'Default max about 70 custom clusters per project.',
                'Condition arguments are case-sensitive (Path "/Products" ≠ "/products"; hint titles must match exactly).',
                'Keywords (CLUSTER, Path, AND, …) are case-insensitive; whitespace is flexible.',
            ],
            'matching_dimensions' => [
                'url' => 'Scheme, Host, Path, Query, … – best when page types are visible in the URL; fastest for the crawler.',
                'http' => 'HTTP Status, MIME Type, Response Time, headers, …',
                'hints' => 'Hint – matches pages that triggered an Audisto hint. Best for technical issue clusters and Monitoring check requirements. Example: Hint Equals "Missing title". Combine: Hint Equals "A" AND Hint Equals "B", or OR for broader sets.',
                'html_dom' => 'HTML, Text, Title, H1, Meta Description, Meta Robots, Language, … with Contains / Equals / Matches XPath / Matches CSS Selector. Use when templates share markup (e.g. body class, data-page-type, product schema) but paths look alike — not as a substitute for hints when detecting SEO issues.',
                'how_to_discover_html_signals' => 'Via this MCP: audisto_list_pages → pick representative page_ids → audisto_get_page_cache with response/html/parsed (and rendering/html/parsed if JS rendering matters). Inspect classes, IDs, data-* attributes, microdata/JSON-LD, unique strings – then encode them as CLUSTER conditions.',
            ],
            'best_practices' => [
                'Always AND a Host condition for the site host so external URLs do not match by accident.',
                'Prefer Path (not full URL) when matching folders – better crawl performance.',
                'For issue-oriented clusters/checks: start from hints (inventory + https://audisto.com/hints/), then add Host/Path to scope the set.',
                'When Path is not enough for page types: use HTML/DOM conditions (still AND Host). Prefer stable selectors (data attributes, body classes) over fragile long XPaths.',
                'Cover important page types (home, category, product, blog, search, account, …) plus useful technical segments (hint-based, 3xx/4xx, non-HTML, …).',
                'For new clusters omit REFID (or leave it empty). After save, Audisto assigns one. When copying old scripts, delete REFID lines so IDs stay unique.',
                'AND/OR/XOR + parentheses for groups; without brackets, evaluation is left-to-right – use brackets when mixing AND and OR.',
                'Do not invent scopes/matchers – use exact names from topic=scripting (e.g. Matches Regex, never bare Matches; Matches XPath / Matches CSS Selector for DOM).',
                'For HTTP status classes prefer HTTP Status Starts With "3"/"4"/"5". Avoid "Greater Than Or Equal" / "Less Than Or Equal" in CLUSTER scripts (parser may reject "Or Equal"); use Greater Than 299 AND Less Than 400 instead.',
            ],
            'analysis_hints' => [
                'Start with audisto_hint_inventory: which hints dominate indexable HTML? Those are prime CLUSTER/CHECK candidates.',
                'From audisto_list_pages, look at path prefixes (/blog/, /products/, /de/, …), file extensions, query patterns for page-type clusters.',
                'If paths collide across page types, sample HTML with audisto_get_page_cache before writing page-type clusters.',
                'Group by repeating folder segments; ignore one-off noisy URLs.',
                'Prefer a moderate set of clear clusters over dozens of tiny overlapping ones.',
            ],
            'script_shape' => 'One or more CLUSTER blocks. Output as a fenced code block so the user can copy-paste.',
            'examples' => [
                'CLUSTER "Product Pages" IS:' . "\n" . '  Host Equals "www.example.com" AND Path Starts With "/products"',
                'CLUSTER "Category Pages" IS:' . "\n" . '  Host Equals "www.example.com" AND Path Starts With "/category/"',
                'CLUSTER "HTTP 3xx" IS:' . "\n" . '  Host Equals "www.example.com" AND HTTP Status Starts With "3"',
                'CLUSTER "HTTP 4xx" IS:' . "\n" . '  Host Equals "www.example.com" AND HTTP Status Starts With "4"',
                'CLUSTER "HTTP 5xx" IS:' . "\n" . '  Host Equals "www.example.com" AND HTTP Status Starts With "5"',
                'CLUSTER "Blog DE" IS:' . "\n" . '  Host Equals "www.example.com" AND Path Starts With "/de/blog/"',
                'CLUSTER "Product template (DOM)" IS:' . "\n" . '  Host Equals "www.example.com" AND HTML Matches CSS Selector "body.page-product"',
                'CLUSTER "Has product schema" IS:' . "\n" . '  Host Equals "www.example.com" AND HTML Contains "\"@type\":\"Product\""',
                'CLUSTER "HTML 200 indexable-ish" IS:' . "\n" . '  Host Equals "www.example.com" AND HTTP Status Equals 200 AND Path Ends With "/"' . "\n" . '  // adjust to real URL patterns of the site',
                'CLUSTER "Missing title (hint)" IS:' . "\n" . '  Host Equals "www.example.com" AND Hint Equals "Missing title"' . "\n" . '  // use exact title from hint inventory / https://audisto.com/hints/',
                'CLUSTER "Canonical + title issues" IS:' . "\n" . '  Host Equals "www.example.com" AND (Hint Equals "Missing title" OR Hint Equals "Multiple title tags")',
            ],
            'named_with_description' => 'CLUSTER "Product Pages" IS:' . "\n" . '  // PDP URLs under /products' . "\n" . '  Host Equals "www.example.com" AND Path Starts With "/products"',
            'with_refid_existing_only' => 'CLUSTER "Product Pages" REFID "49f0aab83e3229f7073daa4f285b6a76" IS:' . "\n" . '  …' . "\n" . '// Only keep REFID when updating an existing cluster identity across crawls. For brand-new clusters: omit REFID.',
            'response_template_for_assistant' => [
                '1_short_rationale' => 'Which page types / segments you found (URL and/or HTML signals) and why these clusters.',
                '2_script' => 'Complete pasteable Audisto script (all CLUSTER blocks).',
                '3_notes' => 'Host assumed, overlaps, cache samples used, things to verify in the visual editor after paste.',
            ],
            'see_also' => ['topic=scripting for scopes/matchers', 'topic=api for page lists + page_cache_how'],
        ];
    }

    private static function scripting(): array
    {
        return [
            'about' => 'Audisto Scripting Language defines URL Rewrites, Clusters and Checks. This MCP helps draft pasteable CLUSTER and CHECK scripts. Prefer Hint-based conditions for technical issues; see https://audisto.com/hints/.',
            'entity_cluster' => [
                'form' => 'CLUSTER ["Name"] [REFID "…"] IS: <conditions>',
                'notes' => [
                    'Name and description are optional; description lines start with //',
                    'REFID (≤50 chars) identifies a cluster across crawls – omit for new ones',
                    'Example: CLUSTER "Product Pages" IS: Path Starts With "/products"',
                    'Example (hint): CLUSTER "Missing title" IS: Host Equals "www.example.com" AND Hint Equals "Missing title"',
                ],
            ],
            'entity_check' => [
                'form' => 'CHECK ["Name"] IS: IF <cluster-like conditions> THEN REQUIREMENT ["Name"] IS: <conditions> …',
                'prefer' => 'IF = page type (Host+Path). REQUIREMENTs = HTTP/SEO facts and/or Hint Equals "…" (or Does Not Equal) for issues you care about. Avoid Word/Char Count as the main quality gate unless requested.',
                'docs' => 'https://audisto.com/help/crawler/settings/checks/',
            ],
            'conditions' => [
                'shape' => 'Scope Matcher Argument(s)',
                'combine' => 'AND, OR, XOR; group with ( )',
                'eval_order' => 'Without brackets: left to right. Mix AND/OR → use brackets.',
                'case' => 'Keywords case-insensitive; matcher arguments case-sensitive unless the scope says otherwise (e.g. Host/MIME often case-insensitive). Hint titles are exact strings.',
                'examples' => [
                    'Path Starts With "/users"',
                    'Path Starts With "/users" AND HTTP Status Equals 200',
                    'Path Starts With "/users" AND (HTTP Status Equals 200 OR HTTP Status Equals 302)',
                    'Hint Equals "Missing title"',
                    'Hint Equals "Missing title" OR Hint Equals "Multiple title tags"',
                    'HTML Contains "No Products Found"',
                    'Response Time Greater Than 700',
                ],
            ],
            'scopes_url' => [
                'URL' => 'Full URL',
                'Scheme' => 'https (no ://)',
                'Host' => 'www.example.com',
                'Path' => '/some/path (leading slash)',
                'Query' => 'a=b&c=d (no ?)',
                'File Name' => 'path + query including ?',
                'Parameter' => 'single query pairs a=b (countable)',
                'Fragment' => 'without #',
                'Resource' => 'meta; matchers Is Internal / Is External',
            ],
            'scopes_response' => [
                'HTTP Status', 'Response Time', 'Time to First Byte',
                'Uncompressed Content Size', 'Compressed Content Size',
                'MIME Type', 'HTTP Header', 'HTTP Body',
            ],
            'scopes_html' => [
                'HTML', 'Text', 'Charset', 'Language', 'Meta Robots',
                'Title', 'Meta Description', 'H1', 'Heading',
            ],
            'scopes_processed' => [
                'Hint' => 'Triggered Audisto hints on the URL (string list). Prefer Hint Equals "Exact title from https://audisto.com/hints/ or hint inventory". Combine with AND/OR. Prefer over Word/Char Count for issue detection.',
                'Content Class' => 'e.g. HTML, Image, Sitemap',
                'Image Width' => 'pixels',
                'Image Height' => 'pixels',
                'First Contentful Paint' => 'ms (rendered)',
                'Largest Contentful Paint' => 'ms (rendered)',
                'Cumulative Layout Shift' => 'score (rendered)',
                'Total Blocking Time' => 'ms (rendered)',
                'Finish Time' => 'ms (rendered)',
                'Rendered HTML Size' => 'bytes',
                'Browser Console Message' => 'case-insensitive string list',
                'Browser Console Type' => 'log|warning|error|…',
                'Browser Console Source' => 'case-insensitive string list',
            ],
            'hint_scope_guidance' => [
                'Use for CLUSTER technical segments and CHECK REQUIREMENTs.',
                'Titles must match Audisto’s hint names exactly (from audisto_hint_inventory value/title fields or https://audisto.com/hints/).',
                'Combining granular hints (AND for co-occurrence, OR for related issues) is encouraged.',
                'Word Count / Char Count matchers exist but are a last resort for SEO issue detection — use when the user wants length buckets, not as a stand-in for missing-title/canonical/hreflang/etc. hints.',
            ],
            'matcher_names_must_be_exact' => 'CRITICAL: Use matcher names EXACTLY as listed below (spelling and words). Do NOT invent short forms. Wrong: Path Matches "…". Correct: Path Matches Regex "…". Wrong: Path Match / Matches Regexp. The Audisto parser rejects unknown matchers.',
            'matchers_text' => [
                'Contains', 'Starts With', 'Ends With', 'Equals', 'Is Like',
                'Matches Regex',  // NOT just "Matches" – that name does not exist for regex
                'Contains Case Insensitive', 'Starts With Case Insensitive', 'Ends With Case Insensitive',
                'Equals Case Insensitive', 'Is Like Case Insensitive',
                'Does Not Contain', 'Does Not Contain Case Insensitive',
                'Does Not Start With', 'Does Not Start With Case Insensitive',
                'Does Not End With', 'Does Not End With Case Insensitive',
                'Does Not Equal', 'Does Not Equal Case Insensitive',
                'Is Not Like', 'Is Not Like Case Insensitive',
                'Does Not Match Regex',
            ],
            'matchers_text_notes' => [
                'Contains / Starts With / Ends With have NO wildcards – use Is Like or Matches Regex.',
                'Is Like: * matches any sequence of characters (official wildcard). Prefer Path Starts With for simple prefixes.',
                'Matches Regex / Does Not Match Regex: Java-style regular expressions. Full name required – "Matches" alone is invalid.',
                'Example: Path Matches Regex "^/(schuhe|shoes)(/|$)"',
                'Example: Path Is Like "/category/*/top-products.html"',
            ],
            'matchers_count' => [
                'Word Count Equals|Does Not Equal|Less Than|Greater Than',
                'Char Count Equals|Does Not Equal|Less Than|Greater Than',
                // Docs also list "… Than Or Equal" variants; prefer plain Less/Greater Than with adjusted bounds (see number_matcher_caveat).
            ],
            'matchers_number' => [
                'Equals', 'Does Not Equal', 'Less Than', 'Greater Than',
                'Exists (= Greater Than 0)', 'Does Not Exist (= Equals 0)',
                // Prefer these in CLUSTER scripts. "Less Than Or Equal" / "Greater Than Or Equal" appear in help docs
                // but the Audisto text-editor parser has been observed to reject "… Or Equal" (error at word Equal).
            ],
            'number_matcher_caveat' => [
                'prefer' => 'Greater Than / Less Than / Equals (safe). For inclusive bounds use e.g. Greater Than 299 instead of Greater Than Or Equal 300.',
                'http_status_classes' => 'Best for 3xx/4xx/5xx: HTTP Status Starts With "3" (official Audisto example). Alternative: Greater Than 299 AND Less Than 400.',
                'avoid_in_clusters' => 'Greater Than Or Equal / Less Than Or Equal — do not emit these in pasteable CLUSTER scripts until confirmed in the UI.',
            ],
            'matchers_html' => [
                'Matches XPath', 'Does Not Match XPath',
                'Matches CSS Selector', 'Does Not Match CSS Selector',
            ],
            'matchers_other' => [
                'Fingerprint Equals / Does Not Equal',
                'Is Good / Is Improvable / Is Poor (category)',
                'Is Internal / Is External (with Resource scope)',
            ],
            'cluster_oriented_cheatsheet' => [
                'Host Equals "www.example.com"',
                'Path Starts With "/shop/"',
                'Path Is Like "/blog/*/page/"',
                'Path Matches Regex "^/(products|katalog)/"',
                'Hint Equals "Missing title"',
                'Hint Equals "Missing title" OR Hint Equals "Empty title"',
                'HTTP Status Equals 404',
                'HTTP Status Starts With "3"',
                'HTTP Status Greater Than 299 AND HTTP Status Less Than 400',
                'MIME Type Equals "text/html"',
                'Meta Robots Equals "noindex"',
                'HTML Matches CSS Selector "body[data-page=\'product\']"',
                'HTML Matches XPath "//*[@itemtype=\'http://schema.org/Product\']"',
                'HTML Contains "class=\"product-detail\""',
                'Title Contains " | Shop"',
            ],
            'docs' => 'Official help: https://audisto.com/help/crawler/scripting/matchers/, …/settings/clusters/, …/settings/checks/; hint catalog: https://audisto.com/hints/',
            'see_also' => ['topic=clusters for the end-to-end paste workflow'],
        ];
    }
}
