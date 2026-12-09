<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

final class I18n
{
    private static string $lang = 'en';
    private static array $dict = [];
    private static array $fallback = [];

    public static function init(string $lang): void
    {
        $lang = in_array($lang, ['en', 'de'], true) ? $lang : 'en';
        self::$lang = $lang;
        $dir = Config::root() . '/lang/';
        self::$fallback = require $dir . 'en.php';
        self::$dict = $lang === 'en' ? self::$fallback : (require $dir . $lang . '.php');
    }
    public static function lang(): string { return self::$lang; }
    public static function t(string $key, array $vars = []): string
    {
        if (!self::$fallback) self::init('en');
        $s = self::$dict[$key] ?? self::$fallback[$key] ?? $key;
        foreach ($vars as $k => $v) $s = str_replace('{' . $k . '}', (string)$v, $s);
        return $s;
    }
}
