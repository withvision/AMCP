<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

final class Util
{
    /** Curated IANA zones for the admin UI (storage stays UTC). */
    public const DISPLAY_TIMEZONES = [
        'UTC',
        'Europe/Berlin', 'Europe/Vienna', 'Europe/Zurich', 'Europe/Paris', 'Europe/London',
        'Europe/Amsterdam', 'Europe/Brussels', 'Europe/Madrid', 'Europe/Rome', 'Europe/Warsaw',
        'America/New_York', 'America/Chicago', 'America/Denver', 'America/Los_Angeles',
        'Asia/Tokyo', 'Asia/Singapore', 'Australia/Sydney',
    ];

    public static function now(): string { return gmdate('Y-m-d H:i:s'); }
    public static function inSeconds(int $s): string { return gmdate('Y-m-d H:i:s', time() + $s); }
    public static function randomToken(int $bytes = 32): string { return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '='); }
    public static function hash(string $s): string { return hash('sha256', $s); }
    public static function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    public static function clientIp(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'); }
    /** Rough token estimate (chars/4). */
    public static function tokensEst(string $s): int { return (int)ceil(mb_strlen($s, 'UTF-8') / 4); }
    public static function url(string $path = ''): string { return Config::baseUrl() . '/' . ltrim($path, '/'); }
    public static function bytes(int $n): string
    {
        foreach (['B','KB','MB','GB'] as $i => $u) { if ($n < 1024 || $i === 3) return ($i ? round($n, 1) : $n) . ' ' . $u; $n /= 1024; }
        return '';
    }

    /** Effective IANA zone for UI timestamps (resolves "server" → PHP default timezone). */
    public static function displayTimezone(): string
    {
        $tz = Settings::get('display_timezone', 'server');
        if ($tz === '' || $tz === 'server') {
            $tz = self::serverTimezone();
        }
        try {
            new \DateTimeZone($tz);
            return $tz;
        } catch (\Throwable) {
            return 'UTC';
        }
    }

    /** PHP / webserver configured timezone (php.ini date.timezone), falling back to UTC. */
    public static function serverTimezone(): string
    {
        $tz = date_default_timezone_get() ?: 'UTC';
        try {
            new \DateTimeZone($tz);
            return $tz;
        } catch (\Throwable) {
            return 'UTC';
        }
    }

    /** Format a UTC `Y-m-d H:i:s` (DB) timestamp for the UI in display_timezone. */
    public static function formatDt(?string $utcYmdHis, string $format = 'Y-m-d H:i:s'): string
    {
        if ($utcYmdHis === null || $utcYmdHis === '') return '';
        try {
            $dt = new \DateTimeImmutable(substr($utcYmdHis, 0, 19), new \DateTimeZone('UTC'));
            return $dt->setTimezone(new \DateTimeZone(self::displayTimezone()))->format($format);
        } catch (\Throwable) {
            return $utcYmdHis;
        }
    }

    /** Short zone label for column headers, e.g. CEST / CET / UTC. */
    public static function tzAbbr(): string
    {
        try {
            return (new \DateTimeImmutable('now', new \DateTimeZone(self::displayTimezone())))->format('T');
        } catch (\Throwable) {
            return 'UTC';
        }
    }
}
