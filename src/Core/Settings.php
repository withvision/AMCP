<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

final class Settings
{
    public const DEFAULTS = [
        'output_format'        => 'toon',   // toon | json (global default)
        'default_lang'         => 'en',
        'display_timezone'     => 'server', // admin UI: follow PHP/webserver TZ (or an IANA id); DB stays UTC
        'audisto_base_url'     => 'https://api.audisto.com',
        'audisto_timeout'      => '130',   // Audisto API itself times out after 2 minutes
        'audisto_max_bytes'    => '20000000', // hard cap for a raw Audisto response
        'audisto_retries'      => '2',
        // When on: users without own Audisto key use the first active admin's credentials.
        'audisto_shared_credentials' => '0',
        'default_user_role'        => 'user', // user | operator (used for create/invite defaults)
        'default_see_all_stats'    => '0',    // operators only
        'default_own_audisto_key'  => '0',    // users need this to see Audisto connection
        'invite_ttl_days'          => '7',
        'cache_ttl'            => '600',      // seconds, 0 = off
        'cache_max_mb'         => '64',       // amcp_cache size cap in MB, 0 = unlimited
        'default_chunk_size'   => '50',
        'max_chunk_size'       => '200',
        'max_output_chars'     => '60000',    // soft cap for text handed to the LLM
        'max_string_chars'     => '1500',     // long strings (URLs excepted up to 2000) get truncated
        'rate_limit_per_min'   => '120',      // MCP requests / token / minute, 0 = off
        'log_enabled'          => '1',
        'log_detail'           => '0',        // store request/response bodies (debug)
        'log_retention_days'   => '30',
        'oauth_access_ttl'     => '3600',
        'oauth_refresh_ttl'    => '2592000',
        'oauth_dcr_enabled'    => '1',
        'sidebar_brand'        => 'logo',   // logo = AMCP.svg (default) | text = icon + title
        'crawl_diff_enabled'   => '1',      // MCP tool audisto_compare_crawls (on after setup)
        'crawl_diff_max_pages' => '5000',   // max pages loaded per crawl side
    ];

    private static ?array $cache = null;

    private static function load(): void
    {
        if (self::$cache !== null) return;
        self::$cache = [];
        try {
            foreach (Db::all('SELECT k, v FROM amcp_settings') as $r) self::$cache[$r['k']] = $r['v'];
        } catch (\Throwable) {}
    }

    public static function get(string $key, ?string $default = null): string
    {
        self::load();
        return (string)(self::$cache[$key] ?? self::DEFAULTS[$key] ?? $default ?? '');
    }
    public static function int(string $key): int { return (int)self::get($key); }
    public static function bool(string $key): bool { return self::get($key) === '1'; }

    public static function set(string $key, string $value): void
    {
        Db::exec('INSERT INTO amcp_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, $value]);
        self::load();
        self::$cache[$key] = $value;
    }
    public static function reset(): void { self::$cache = null; }
}
