<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

use AudistoMcp\Auth\OAuthService;

final class Logger
{
    public static function ensureSchema(): void
    {
        Schema::ensure();
    }

    public static function log(array $e): void
    {
        if (!Settings::bool('log_enabled')) return;
        try {
            Schema::ensure();
            $ua = $e['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? null);
            $row = [
                'created_at' => Util::now(),
                'kind' => $e['kind'] ?? 'mcp',
                'user_id' => $e['user_id'] ?? null,
                'token_id' => $e['token_id'] ?? null,
                'grant_id' => $e['grant_id'] ?? null,
                'method' => isset($e['method']) ? mb_substr((string)$e['method'], 0, 60) : null,
                'tool' => $e['tool'] ?? null,
                'status' => (int)($e['status'] ?? 0),
                'duration_ms' => (int)($e['duration_ms'] ?? 0),
                'bytes_out' => (int)($e['bytes_out'] ?? 0),
                'tokens_est' => (int)($e['tokens_est'] ?? 0),
                'format' => $e['format'] ?? null,
                'error' => isset($e['error']) ? mb_substr((string)$e['error'], 0, 500) : null,
                // Full bodies only with log_detail; compact error context / tools/list summary always kept when present.
                'detail' => (Settings::bool('log_detail') || !empty($e['error']) || (($e['method'] ?? '') === 'tools/list'))
                    ? ($e['detail'] ?? null) : null,
                'user_agent' => $ua !== null && $ua !== '' ? mb_substr((string)$ua, 0, 255) : null,
                'client_info' => isset($e['client_info']) && $e['client_info'] !== '' ? mb_substr((string)$e['client_info'], 0, 190) : null,
            ];
            Db::insert('amcp_request_log', $row);
            if (random_int(1, 200) === 1) self::prune();
        } catch (\Throwable) {
            // logging must never break a request
        }
    }

    public static function prune(): void
    {
        $days = max(1, Settings::int('log_retention_days'));
        Db::exec('DELETE FROM amcp_request_log WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - $days * 86400)]);
        ResponseCache::enforce();
        Db::exec('DELETE FROM amcp_rate WHERE window_start < ?', [time() - 3600]);
        Db::exec('DELETE FROM amcp_login_attempts WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
        Db::exec('DELETE FROM amcp_oauth_codes WHERE expires_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
        try {
            OAuthService::prune();
        } catch (\Throwable) {
            // optional housekeeping
        }
    }
}
