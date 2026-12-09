<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

/**
 * Short-lived Audisto response cache in amcp_cache.
 * TTL via Settings cache_ttl; optional size cap via cache_max_mb (0 = unlimited).
 */
final class ResponseCache
{
    /** @return array{entries:int,bytes:int,live:int,expired:int,max_mb:int,over_limit:bool} */
    public static function stats(): array
    {
        $now = Util::now();
        $entries = (int)(Db::val('SELECT COUNT(*) FROM amcp_cache') ?? 0);
        $bytes = (int)(Db::val('SELECT COALESCE(SUM(LENGTH(v)), 0) FROM amcp_cache') ?? 0);
        $expired = (int)(Db::val('SELECT COUNT(*) FROM amcp_cache WHERE expires_at < ?', [$now]) ?? 0);
        $maxMb = max(0, Settings::int('cache_max_mb'));
        $maxBytes = $maxMb > 0 ? $maxMb * 1024 * 1024 : 0;
        return [
            'entries' => $entries,
            'bytes' => $bytes,
            'live' => max(0, $entries - $expired),
            'expired' => $expired,
            'max_mb' => $maxMb,
            'over_limit' => $maxBytes > 0 && $bytes > $maxBytes,
        ];
    }

    public static function purgeExpired(): int
    {
        return Db::exec('DELETE FROM amcp_cache WHERE expires_at < ?', [Util::now()]);
    }

    public static function purgeAll(): int
    {
        return Db::exec('DELETE FROM amcp_cache');
    }

    /**
     * Drop expired rows, then oldest rows until under cache_max_mb (if set).
     * @return array{expired:int,evicted:int}
     */
    public static function enforce(): array
    {
        $expired = self::purgeExpired();
        $evicted = 0;
        $maxMb = max(0, Settings::int('cache_max_mb'));
        if ($maxMb <= 0) return ['expired' => $expired, 'evicted' => 0];

        $limit = $maxMb * 1024 * 1024;
        // Safety: at most a few batches so a huge overrun cannot hang the request.
        for ($i = 0; $i < 20; $i++) {
            $bytes = (int)(Db::val('SELECT COALESCE(SUM(LENGTH(v)), 0) FROM amcp_cache') ?? 0);
            if ($bytes <= $limit) break;
            // Evict ~10% of overage or at least one row, preferring soonest-to-expire.
            $over = $bytes - $limit;
            $batch = Db::all('SELECT k, LENGTH(v) AS sz FROM amcp_cache ORDER BY expires_at ASC LIMIT 50');
            if (!$batch) break;
            $freed = 0;
            $keys = [];
            foreach ($batch as $row) {
                $keys[] = (string)$row['k'];
                $freed += (int)$row['sz'];
                if ($freed >= $over) break;
            }
            if (!$keys) break;
            $place = implode(',', array_fill(0, count($keys), '?'));
            $evicted += Db::exec("DELETE FROM amcp_cache WHERE k IN ($place)", $keys);
        }
        return ['expired' => $expired, 'evicted' => $evicted];
    }
}
