<?php
declare(strict_types=1);
namespace AudistoMcp\Auth;

use AudistoMcp\Core\{Crypto, Db, Schema, Util};

final class TokenService
{
    public const PREFIX = 'amcp_';

    public static function ensureSchema(): void
    {
        Schema::ensure();
    }

    /** @return array{id:int,token:string} plaintext token is only available here (and later via reveal) */
    public static function create(int $userId, string $name, ?string $format, ?string $expiresAt): array
    {
        self::ensureSchema();
        $plain = self::PREFIX . 'pat_' . Util::randomToken(32);
        $id = Db::insert('amcp_tokens', [
            'user_id' => $userId,
            'name' => mb_substr($name, 0, 120),
            'token_hash' => Util::hash($plain),
            'token_enc' => Crypto::encrypt($plain),
            'prefix' => substr($plain, 0, 14),
            'output_format' => in_array($format, ['toon', 'json'], true) ? $format : null,
            'created_at' => Util::now(),
            'expires_at' => $expiresAt,
        ]);
        return ['id' => $id, 'token' => $plain];
    }

    public static function revoke(int $id, ?int $userId = null): void
    {
        self::ensureSchema();
        $sql = 'UPDATE amcp_tokens SET revoked_at = ?, token_enc = NULL WHERE id = ? AND revoked_at IS NULL';
        $p = [Util::now(), $id];
        if ($userId !== null) { $sql .= ' AND user_id = ?'; $p[] = $userId; }
        Db::exec($sql, $p);
    }

    /** Permanently delete a token row (admin cleanup). Returns true if a row was removed. */
    public static function delete(int $id, ?int $userId = null): bool
    {
        self::ensureSchema();
        $sql = 'DELETE FROM amcp_tokens WHERE id = ?';
        $p = [$id];
        if ($userId !== null) { $sql .= ' AND user_id = ?'; $p[] = $userId; }
        return Db::exec($sql, $p) > 0;
    }

    /** Hard-revoke every personal access token for a user (e.g. on disable). Returns how many were revoked. */
    public static function revokeAllForUser(int $userId): int
    {
        self::ensureSchema();
        return Db::exec(
            'UPDATE amcp_tokens SET revoked_at = ?, token_enc = NULL WHERE user_id = ? AND revoked_at IS NULL',
            [Util::now(), $userId]
        );
    }

    /** Move a non-revoked token to another (active) user. Returns false if token/user invalid. */
    public static function reassign(int $tokenId, int $newUserId): bool
    {
        self::ensureSchema();
        $tok = Db::one('SELECT id, user_id, revoked_at, expires_at FROM amcp_tokens WHERE id = ?', [$tokenId]);
        if (!$tok || $tok['revoked_at'] !== null) return false;
        if ($tok['expires_at'] !== null && $tok['expires_at'] < Util::now()) return false;
        $u = Db::one('SELECT id, active FROM amcp_users WHERE id = ?', [$newUserId]);
        if (!$u || !(int)$u['active']) return false;
        if ((int)$tok['user_id'] === $newUserId) return true;
        return Db::exec('UPDATE amcp_tokens SET user_id = ? WHERE id = ? AND revoked_at IS NULL', [$newUserId, $tokenId]) > 0;
    }

    /**
     * Decrypt and return the plaintext token if the caller may see it.
     * Returns null when missing, revoked, expired, or not recoverable (legacy rows without token_enc).
     */
    public static function reveal(int $id, ?int $userId = null): ?string
    {
        self::ensureSchema();
        $sql = 'SELECT id, user_id, token_enc, expires_at, revoked_at FROM amcp_tokens WHERE id = ?';
        $p = [$id];
        if ($userId !== null) { $sql .= ' AND user_id = ?'; $p[] = $userId; }
        $r = Db::one($sql, $p);
        if (!$r || $r['revoked_at'] !== null) return null;
        if ($r['expires_at'] !== null && $r['expires_at'] < Util::now()) return null;
        if (empty($r['token_enc'])) return null;
        return Crypto::decrypt((string)$r['token_enc']);
    }

    public static function lookup(string $plain): ?Principal
    {
        $r = Db::one('SELECT t.*, u.active FROM amcp_tokens t JOIN amcp_users u ON u.id = t.user_id WHERE t.token_hash = ?', [Util::hash($plain)]);
        if (!$r || $r['revoked_at'] !== null || !(int)$r['active']) return null;
        if ($r['expires_at'] !== null && $r['expires_at'] < Util::now()) return null;
        if ($r['last_used_at'] === null || strtotime($r['last_used_at'] . ' UTC') < time() - 60) {
            Db::exec('UPDATE amcp_tokens SET last_used_at = ? WHERE id = ?', [Util::now(), $r['id']]);
        }
        return new Principal((int)$r['user_id'], 'bearer', (int)$r['id'], null, $r['output_format']);
    }
}
