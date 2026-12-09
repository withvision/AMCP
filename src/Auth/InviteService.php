<?php
declare(strict_types=1);
namespace AudistoMcp\Auth;

use AudistoMcp\Core\{Db, Schema, Util};

final class InviteService
{
    public static function ensureSchema(): void
    {
        Schema::ensure();
    }

    /** @return array{id:int,token:string,expires_at:string} */
    public static function create(
        string $email,
        string $displayName,
        string $role,
        bool $seeAllStats,
        bool $ownAudistoKey,
        ?int $createdBy,
        int $ttlDays = 7
    ): array {
        self::ensureSchema();
        $role = in_array($role, ['admin', 'operator', 'user'], true) ? $role : 'user';
        $plain = Util::randomToken(32);
        $expires = Util::inSeconds(max(1, min(30, $ttlDays)) * 86400);
        $id = Db::insert('amcp_invites', [
            'email' => strtolower(trim($email)),
            'display_name' => mb_substr(trim($displayName), 0, 120),
            'role' => $role,
            'see_all_stats' => ($role === 'operator' && $seeAllStats) ? 1 : 0,
            'own_audisto_key' => ($role !== 'admin' && $ownAudistoKey) ? 1 : 0,
            'token_hash' => Util::hash($plain),
            'created_by' => $createdBy,
            'created_at' => Util::now(),
            'expires_at' => $expires,
        ]);
        return ['id' => $id, 'token' => $plain, 'expires_at' => $expires];
    }

    public static function findValid(string $plain): ?array
    {
        self::ensureSchema();
        if ($plain === '') return null;
        $row = Db::one(
            'SELECT * FROM amcp_invites WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?',
            [Util::hash($plain), Util::now()]
        );
        return $row ?: null;
    }

    public static function markUsed(int $id): void
    {
        Db::exec('UPDATE amcp_invites SET used_at = ? WHERE id = ? AND used_at IS NULL', [Util::now(), $id]);
    }

    /** @return list<array> */
    public static function pending(): array
    {
        self::ensureSchema();
        return Db::all(
            'SELECT i.*, u.email AS created_by_email FROM amcp_invites i
             LEFT JOIN amcp_users u ON u.id = i.created_by
             WHERE i.used_at IS NULL AND i.expires_at > ?
             ORDER BY i.id DESC LIMIT 50',
            [Util::now()]
        );
    }

    public static function revoke(int $id): bool
    {
        self::ensureSchema();
        return Db::exec('DELETE FROM amcp_invites WHERE id = ? AND used_at IS NULL', [$id]) > 0;
    }
}
