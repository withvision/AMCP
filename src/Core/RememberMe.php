<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

/**
 * "Stay signed in" – selector/validator cookie so the session survives a browser restart.
 * Cookie looks like "{selector}:{validator}"; we only keep a hash of the validator in the DB.
 * Rotates on every use. Not bulletproof magic, just the usual sensible pattern.
 */
final class RememberMe
{
    public const COOKIE = 'amcp_rm';
    public const TTL = 2_592_000; // 30 days

    private static bool $tried = false;

    public static function ensureTable(): void
    {
        Schema::ensure();
    }

    /** Issue a new remember cookie for the given user (call after successful login). */
    public static function issue(int $userId): void
    {
        self::ensureTable();
        $selector = substr(Util::randomToken(18), 0, 24);
        $validator = Util::randomToken(32);
        Db::insert('amcp_remember_tokens', [
            'user_id' => $userId,
            'selector' => $selector,
            'token_hash' => Util::hash($validator),
            'created_at' => Util::now(),
            'expires_at' => Util::inSeconds(self::TTL),
        ]);
        self::setCookie($selector . ':' . $validator, self::TTL);
    }

    /** If session has no user but a valid remember cookie exists, restore the session. */
    public static function resume(): void
    {
        if (self::$tried || Session::get('uid')) return;
        self::$tried = true;
        $raw = (string)($_COOKIE[self::COOKIE] ?? '');
        if ($raw === '' || !str_contains($raw, ':')) return;

        try {
            self::ensureTable();
        } catch (\Throwable) {
            return;
        }

        [$selector, $validator] = explode(':', $raw, 2);
        if ($selector === '' || $validator === '' || strlen($selector) > 24) {
            self::clearCookie();
            return;
        }

        $row = Db::one(
            'SELECT r.id, r.user_id, r.token_hash, u.active
             FROM amcp_remember_tokens r JOIN amcp_users u ON u.id = r.user_id
             WHERE r.selector = ? AND r.expires_at > ?',
            [$selector, Util::now()]
        );
        if (!$row || !(int)$row['active'] || !hash_equals($row['token_hash'], Util::hash($validator))) {
            if ($row) Db::exec('DELETE FROM amcp_remember_tokens WHERE id = ?', [$row['id']]);
            self::clearCookie();
            return;
        }

        // Rotate token on each use.
        Db::exec('DELETE FROM amcp_remember_tokens WHERE id = ?', [$row['id']]);
        Session::regenerate();
        Session::set('uid', (int)$row['user_id']);
        self::issue((int)$row['user_id']);
    }

    /** Clear cookie and delete the matching DB row (logout). */
    public static function clear(): void
    {
        $raw = (string)($_COOKIE[self::COOKIE] ?? '');
        if ($raw !== '' && str_contains($raw, ':')) {
            $selector = explode(':', $raw, 2)[0];
            try {
                self::ensureTable();
                Db::exec('DELETE FROM amcp_remember_tokens WHERE selector = ?', [$selector]);
            } catch (\Throwable) {
                // ignore
            }
        }
        self::clearCookie();
    }

    /** Invalidate all remember tokens for a user (e.g. after password change). */
    public static function revokeUser(int $userId): void
    {
        try {
            self::ensureTable();
            Db::exec('DELETE FROM amcp_remember_tokens WHERE user_id = ?', [$userId]);
        } catch (\Throwable) {
            // ignore
        }
        // If clearing the current user's own tokens, drop the cookie too.
        if ((int)Session::get('uid') === $userId) self::clearCookie();
    }

    private static function setCookie(string $value, int $lifetime): void
    {
        $https = str_starts_with(Config::baseUrl(), 'https://');
        setcookie(self::COOKIE, $value, [
            'expires' => time() + $lifetime,
            'path' => (Config::basePath() ?: '') . '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::COOKIE] = $value;
    }

    private static function clearCookie(): void
    {
        $https = str_starts_with(Config::baseUrl(), 'https://');
        setcookie(self::COOKIE, '', [
            'expires' => time() - 3600,
            'path' => (Config::basePath() ?: '') . '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        unset($_COOKIE[self::COOKIE]);
    }
}
