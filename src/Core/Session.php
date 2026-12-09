<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

final class Session
{
    private static bool $started = false;

    public static function start(): void
    {
        if (self::$started || session_status() === PHP_SESSION_ACTIVE) { self::$started = true; return; }
        $https = str_starts_with(Config::baseUrl(), 'https://');
        session_name('amcp_sid');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => (Config::basePath() ?: '') . '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
        self::$started = true;
    }
    public static function get(string $k, mixed $d = null): mixed { self::start(); return $_SESSION[$k] ?? $d; }
    public static function set(string $k, mixed $v): void { self::start(); $_SESSION[$k] = $v; }
    public static function forget(string $k): void { self::start(); unset($_SESSION[$k]); }
    public static function flash(string $type, string $msg): void { self::start(); $_SESSION['_flash'][] = [$type, $msg]; }
    public static function pullFlash(): array { self::start(); $f = $_SESSION['_flash'] ?? []; unset($_SESSION['_flash']); return $f; }
    public static function regenerate(): void { self::start(); session_regenerate_id(true); }
    public static function destroy(): void { self::start(); $_SESSION = []; session_destroy(); self::$started = false; }
    public static function userId(): ?int
    {
        $u = self::get('uid');
        if ($u) return (int)$u;
        RememberMe::resume();
        $u = self::get('uid');
        return $u ? (int)$u : null;
    }
}
