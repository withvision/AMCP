<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

final class Crypto
{
    private static function key(): string
    {
        $k = (string)Config::get('app_key', '');
        if (str_starts_with($k, 'base64:')) $k = base64_decode(substr($k, 7), true) ?: '';
        if (strlen($k) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) throw new \RuntimeException('Invalid app_key in config.php');
        return $k;
    }
    public static function generateKey(): string { return 'base64:' . base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)); }

    public static function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }
    public static function decrypt(string $blob): ?string
    {
        $raw = base64_decode($blob, true);
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) return null;
        $p = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), self::key());
        return $p === false ? null : $p;
    }
}
