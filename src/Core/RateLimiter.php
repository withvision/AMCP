<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

final class RateLimiter
{
    /** Fixed window counter. Returns [allowed, retryAfterSeconds]. */
    public static function hit(string $key, int $limit, int $window = 60): array
    {
        if ($limit <= 0) return [true, 0];
        $start = intdiv(time(), $window) * $window;
        Db::exec('INSERT INTO amcp_rate (k, window_start, hits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', [$key, $start]);
        $hits = (int)Db::val('SELECT hits FROM amcp_rate WHERE k = ? AND window_start = ?', [$key, $start]);
        return [$hits <= $limit, max(1, $start + $window - time())];
    }
}
