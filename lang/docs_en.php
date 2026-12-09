<?php
/**
 * In-app guide: how to talk to Audisto via MCP.
 * Structure: intro, steps, tip, limits, sections[{id,title,blurb,prompts[],requires?,affiliate?}].
 * Optional `requires` = Settings key (e.g. crawl_diff_enabled); section hidden when off.
 * Optional `affiliate` = "monitoring"|true with `{link}` in blurb (+ affiliate_label).
 */
return [
    'title' => 'How to use the Audisto MCP',
    'lead' => 'Talk to your crawl in plain language. The assistant calls the tools. Below: setup, limits, and plenty of copy-paste prompts. Use them as-is or twist them: that is the point.',
    'cta_copy' => 'Copy prompt',
    'cta_copied' => 'Copied',
    'toc' => 'Contents',

    'how_title' => 'How it works (short)',
    'how_body' => [
        'Connect Claude, ChatGPT, Cursor, Gemini, Mistral, or automation tools like n8n, Activepieces, Windmill and Flowise to the MCP endpoint (see Access & tokens).',
        'Ask in your language. The client picks Audisto tools (crawls, pages, hints, links, cache, aggregates …).',
        'The sharper the ask (crawl, host, page type, hint), the better the answer. Follow up: “show sample URLs”, “as a table”, “as Audisto Scripting Language”.',
        'Experiment: rephrase, ask for cluster drafts, paste them into the Audisto UI, re-crawl.',
    ],

    'setup_title' => 'One-time setup',
    'setup_steps' => [
        ['Audisto connection', 'Save API key and password under Audisto connection and run the test.'],
        ['Token or OAuth', 'Create a personal token under Access & tokens (typical for Cursor, n8n, Activepieces, Windmill, Flowise). Or paste only the MCP URL in ChatGPT/Claude.ai/Gemini/Mistral and approve here.'],
        ['Connect the client', 'Add the MCP URL. Then just ask.'],
        ['Optional: Playground', 'Use the Playground to call tools raw if you want to inspect API responses.'],
    ],

    'mindset_title' => 'Mindset tip',
    'mindset_body' => 'LLMs are not knowledge bases and can hallucinate. Always check the Audisto data they return (numbers, URLs, hints) and do not trust answers blindly. The assistant is a help and it makes mistakes. MCP also does not replace your SEO judgement: it fetches and structures data. Good prompts state goal, scope, and format: “top 10”, “by page type”, “with sample URLs”, “as Audisto Scripting Language”. If something is missing, ask for the next step or for cluster/check drafts.',

    'quick_title' => 'Quick starter questions',
    'quick_blurb' => 'Warm-up prompts: copy, send, then refine.',
    'quick_prompts' => [
        'List up to my last three crawls with date, crawl id and amount of HTML pages crawled.',
        'Were there 404 errors in that crawl? Please give counts, sample URLs, and which internal pages link to them.',
        'Were there any rendering-related hints? If so, which ones and how many pages are affected?',
        'Can you output the main content of the homepage from the page cache (visible text without navigation)?',
        'Look at the latest crawl data and suggest sensible clusters for my domain: based on technical templates and navigation structure, maximum of 70 suggestions. List each cluster with two example URLs, plus Audisto Scripting Language ready to paste into the UI.',
        'Which hints affect the most indexable HTML pages? Top 10 with a short note on what I should do.',
    ],

    'sections' => [
        [
            'id' => 'tech',
            'title' => 'Technical & crawl quality',
            'blurb' => 'Status codes, redirects, canonicals, robots, hints: the classic technical health check.',
            'prompts' => [
                'Give me the ten most important technical issues in this crawl, grouped by hint and broken down by page type, with sample URLs and concrete actions.',
                'Find all redirect chains and redirect loops; for each, name start and target and which internal pages link to the start.',
                'Which indexable pages have a wrong or conflicting canonical, a noindex, or a robots block despite strong internal linking?',
                'List soft-404 and empty-response hints and clearly separate real 404s from “looks like content but is an error”.',
                'Turn the current crawl into a 15-minute priority list: the five fixes with the best effort-to-impact ratio, each with hint, sample URL, and why now.',
            ],
        ],
        [
            'id' => 'links',
            'title' => 'Internal linking & structure',
            'blurb' => 'Isolation, PageRank, hubs: where link equity leaks and what sits too deep.',
            'prompts' => [
                'Which important pages are buried or almost isolated (isolation level, few inbound internal links)? Suggest links from strong pages.',
                'Show link-equity waste: high-PageRank pages that link to 404s, redirects, or unimportant URLs.',
                'Build a hub picture from the link data: which categories/areas are strongly vs weakly connected?',
                'Which indexable HTML pages have the fewest inbound internal links while still being in the crawl? Top 20 with level and PageRank.',
                'I only want to add three internal links this week: which target URLs help most (important but underlinked), and from which strong pages should I link?',
            ],
        ],
        [
            'id' => 'content',
            'title' => 'Content & duplicates',
            'blurb' => 'Duplicate content, canonical groups, thin pages, meta data, including cache when you need real text.',
            'prompts' => [
                'List all duplicate-content and canonical groups; for each group explain which URL should be the leader and why.',
                'Find the thinnest HTML pages. For the ten weakest, pull text from the cache and suggest what is missing.',
                'Find title, description, and H1 duplicates or missing meta across all pages and draft improvements.',
                'Compare title and H1 on key landing pages: where do they conflict or stay too generic?',
                'Give me the ten duplicate or missing titles I can still fix in the CMS today: ready alternative titles, no theory.',
            ],
        ],
        [
            'id' => 'clusters',
            'title' => 'Clusters as analysis layers',
            'blurb' => 'Clusters are your segments. Page types via Host/Path (or HTML/DOM); technical segments via Audisto hints (Hint Equals “…”, including combinations) — catalog: https://audisto.com/hints/. Word/char-count only when you explicitly want length buckets.',
            'prompts' => [
                'Design clusters for my typical page types (home, category, product, blog, …), evaluate them after the crawl, and compare response time, hints, and PageRank per cluster.',
                'Show which page types are hit hardest by hints and where fixes pay off most.',
                'Propose technical clusters that use real Audisto hints (Hint Equals “…”, combine with AND/OR when useful). Base them on this crawl’s hint inventory and https://audisto.com/hints/. Do not use word/char-count buckets as a substitute for hints.',
                'Suggest Audisto Scripting Language for word-count buckets (e.g. Text Word Count 100-199, 200-299, …) plus host and MIME filters — only as length segments, ready to paste.',
                'Which of my existing clusters stand out most (hints, status, response time)? Short management summary.',
                'I often spend hours filtering by page type in Audisto by hand. Suggest 5-8 clusters I paste once and then reuse for status, hints, and linking.',
            ],
        ],
        [
            'id' => 'monitor',
            'title' => 'Monitoring & change over time',
            'blurb' => 'Compare crawls: relaunch, deploy, slow regressions.',
            'prompts' => [
                'Compare the last five crawls: what appeared, what disappeared, where did status, canonical, or content size change?',
                'Did anything get worse after the last deploy (status codes, response times, indexability)? If yes, where should I look first?',
                'Define a checklist of what should stand out on every crawl and summarize the current crawl as a short report.',
                'Which hints are new or sharply up since the previous crawl?',
                'Write five bullet points I can tell the team about the latest crawl, without me clicking through the Audisto UI myself.',
            ],
        ],
        [
            'id' => 'compare',
            'requires' => 'crawl_diff_enabled',
            'title' => 'Compare two crawls',
            'blurb' => 'Practical questions after a relaunch, deploy, or new crawl: internal URL count, new 404s, changed titles/canonicals. The assistant should use the server-side compare (with host/segment filters) instead of diffing huge lists in chat.',
            'prompts' => [
                'Can you check in Audisto whether the two latest crawls had the same number of internal URLs on my domain, and how many that was?',
                'What appeared or disappeared between the previous and the latest crawl (own domain only), with a few example URLs?',
                'Are there new 404s on the site since the last crawl? Count plus the most important examples, and whether any URLs came back.',
                'Did title or canonical change on existing pages between the two latest crawls? Short list of the most notable cases.',
                'Compare the two latest crawls for indexable, successfully crawled pages on my domain only: same count? What is missing in just one of them?',
            ],
        ],
        [
            'id' => 'intl',
            'title' => 'International & performance',
            'blurb' => 'Hreflang, language, Core Web Vitals / rendering, if the crawl collected them.',
            'prompts' => [
                'Check hreflang groups for missing return links, bad language codes, and unreachable targets.',
                'Which pages have the worst Core Web Vitals (LCP, CLS, TBT), and what do they have in common?',
                'Are there language/charset hints that suggest broken internationalization?',
                'Summarize the DE/EN hreflang situation in three sentences: what is broken, what is fine, what I should fix next.',
                'Which templates or URL patterns explain the poor load times, without me opening hundreds of URLs one by one?',
            ],
        ],
        [
            'id' => 'monitoring',
            'title' => 'Monitoring (checks & alerts)',
            'blurb' => 'If you have Audisto Monitoring: review checks, requirements, and triggered alerts for the crawl. Don’t have Monitoring yet? You can book or upgrade via {link}.',
            'affiliate' => 'monitoring',
            'affiliate_label' => 'Audisto Monitoring',
            'prompts' => [
                'Look at the monitoring checks for the latest crawl: which failed, which of those are critical, and how many URLs are affected?',
                'Were any alerts triggered on the latest crawl? When, which check, and how many pages failed?',
                'Which requirements fail most often? List the top checks and a few sample URLs from the crawl for each.',
                'Write a short monitoring status for the team: traffic light (green/yellow/red), top 3 issues, what to fix first today.',
                'Prioritize the failed checks: what hurts SEO the most, and what can I still fix today in the CMS or code?',
                'Draft monitoring checks (CHECK … REQUIREMENT …) for my main page types. Requirements should mainly use relevant Audisto hints and HTTP/SEO facts (Hint Equals “…”), not word/char-count or fragile HTML Contains strings. Use the hint inventory and https://audisto.com/hints/.',
            ],
        ],
        [
            'id' => 'combo',
            'title' => 'Combining with other tools',
            'blurb' => 'If your client also has other MCPs (e.g. Termlabs, Screaming Frog, docs): Audisto sets priorities, other tools go deep.',
            'prompts' => [
                'Take the ten weakest-content pages from Audisto; if Termlabs is connected, run Questionfinder and TF-IDF per URL and return optimized draft copy.',
                'Diff Audisto against a Screaming Frog export (if available) for status, canonical, and title mismatches.',
                'Turn Audisto findings into a prioritized ticket list for Jira/Linear: title, why, sample URL, estimated impact.',
                'Turn the top findings into a short email to developers: what is broken, why it costs SEO, and which URLs to touch first.',
                'I only have 30 minutes: use Audisto, prioritize the three most important issues, and tell me exactly what to change next in the CMS or code.',
            ],
        ],
    ],

    'limits_title' => 'Honest limits',
    'limits' => [
        ['Crawl settings decide', 'Resources, JS rendering, URL cap (e.g. 10,000), host scope: if it is not in the crawl, MCP cannot invent it.'],
        ['Anchor texts', 'Anchor-text analysis only works if link_texts is enabled in crawl settings. Otherwise the assistant should say so, or only report link targets.'],
        ['Text length', 'Exact word/char length per URL is not a standard column. Use clusters with Text Word Count / Char Count, or sample the page cache.'],
        ['Long requests', 'Large lists and aggregates can take several minutes. Prefer filters (host, cluster, hint) over “everything at once”.'],
        ['Read-only', 'MCP does not change crawl settings or create clusters in Audisto. It proposes Audisto Scripting Language; you paste it in the UI.'],
        ['Signal ≠ magic', 'Thin or incomplete crawls → weak analysis. Ask: “Is this crawl enough for the question, or should we change settings?”'],
    ],

    'power_title' => 'Prompt add-ons that work well',
    'power_blurb' => 'Bolt these onto almost any question:',
    'power_tips' => [
        '“Use the latest finished crawl.”',
        '“Only host www.example.com and MIME text/html.”',
        '“Group by hint or page type; max 5 sample URLs per group.”',
        '“For clusters/checks: prefer hints (Hint Equals …, including combinations); word/char-count only if I want length buckets.”',
        '“End with 3 concrete next steps for me.”',
        '“Reply as Audisto Scripting Language (CLUSTER … IS: … / CHECK …).”',
        '“If data is missing, say what is missing instead of guessing.”',
    ],

    'outro' => 'You do not need a perfect question. Start small (“current crawl?”, “any 404s?”), then level up. The best analyses often appear on the second and third follow-up.',
];
