<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

final class Config
{
    private static array $data = [];
    private static bool $loaded = false;

    public static function root(): string { return dirname(__DIR__, 2); }

    public static function exists(): bool { return is_file(self::root() . '/config.php'); }

    public static function load(): void
    {
        if (self::$loaded) return;
        $f = self::root() . '/config.php';
        if (is_file($f)) {
            $d = require $f;
            if (is_array($d)) self::$data = $d;
        }
        self::$loaded = true;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::load();
        $v = self::$data;
        foreach (explode('.', $key) as $p) {
            if (!is_array($v) || !array_key_exists($p, $v)) return $default;
            $v = $v[$p];
        }
        return $v;
    }

    public static function baseUrl(): string { return rtrim((string)self::get('base_url', ''), '/'); }

    /** Path prefix of the installation (e.g. "/audisto-mcp" or ""). */
    public static function basePath(): string
    {
        $p = parse_url(self::baseUrl(), PHP_URL_PATH);
        return rtrim((string)$p, '/');
    }

    public static function debug(): bool { return (bool)self::get('debug', false); }
}
