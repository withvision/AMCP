<?php
declare(strict_types=1);
namespace AudistoMcp\Audisto;

use AudistoMcp\Core\{Crypto, Db, Settings};

/**
 * Resolve Audisto API credentials for a user.
 * Optional shared mode: fall back to an admin account's key (one company API access).
 */
final class Credentials
{
    /**
     * @param array{audisto_user?:?string,audisto_pass_enc?:?string,role?:string,id?:int} $user
     * @return array{user:?string,pass:?string,source:string} source = own|shared|none
     */
    public static function resolve(array $user): array
    {
        $name = trim((string)($user['audisto_user'] ?? ''));
        $enc = $user['audisto_pass_enc'] ?? null;
        $pass = $enc ? Crypto::decrypt((string)$enc) : null;
        if ($name !== '' && $pass !== null) {
            return ['user' => $name, 'pass' => $pass, 'source' => 'own'];
        }

        if (!Settings::bool('audisto_shared_credentials')) {
            return ['user' => null, 'pass' => null, 'source' => 'none'];
        }

        $admin = self::sharedAdmin();
        if (!$admin) {
            return ['user' => null, 'pass' => null, 'source' => 'none'];
        }
        $aName = trim((string)$admin['audisto_user']);
        $aPass = $admin['audisto_pass_enc'] ? Crypto::decrypt((string)$admin['audisto_pass_enc']) : null;
        if ($aName === '' || $aPass === null) {
            return ['user' => null, 'pass' => null, 'source' => 'none'];
        }
        return ['user' => $aName, 'pass' => $aPass, 'source' => 'shared'];
    }

    public static function isConfigured(array $user): bool
    {
        $r = self::resolve($user);
        return $r['user'] !== null && $r['pass'] !== null;
    }

    public static function sharedEnabled(): bool
    {
        return Settings::bool('audisto_shared_credentials');
    }

    /** Lowest-id active admin that has Audisto credentials stored. */
    public static function sharedAdmin(): ?array
    {
        return Db::one(
            "SELECT id, email, display_name, audisto_user, audisto_pass_enc
             FROM amcp_users
             WHERE role = 'admin' AND active = 1
               AND audisto_user IS NOT NULL AND audisto_user <> ''
               AND audisto_pass_enc IS NOT NULL AND audisto_pass_enc <> ''
             ORDER BY id ASC LIMIT 1"
        ) ?: null;
    }

    /** Admins always see all; operators follow see_all_stats; regular users always own only. */
    public static function seesAllStats(array $user): bool
    {
        $role = (string)($user['role'] ?? 'user');
        if ($role === 'admin') return true;
        if ($role === 'user') return false;
        return !empty($user['see_all_stats']);
    }

    /**
     * Audisto-Verbindung menu/page: admins & operators always;
     * regular users only when own_audisto_key is granted.
     */
    public static function canAccessConnection(array $user): bool
    {
        $role = (string)($user['role'] ?? 'user');
        if ($role === 'admin' || $role === 'operator') return true;
        return !empty($user['own_audisto_key']);
    }

    public static function isAdmin(array $user): bool
    {
        return ($user['role'] ?? '') === 'admin';
    }

    /** Admin or operator – can manage users/invites, not global settings. */
    public static function canManageUsers(array $user): bool
    {
        return in_array($user['role'] ?? '', ['admin', 'operator'], true);
    }
}
