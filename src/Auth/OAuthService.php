<?php
declare(strict_types=1);
namespace AudistoMcp\Auth;

use AudistoMcp\Core\{Config, Db, Settings, Util};

/**
 * OAuth 2.1 guts: clients, grants, codes, token issue/rotate.
 * PKCE S256 only – the boring-but-correct kind of boring.
 */
final class OAuthService
{
    public const AT_PREFIX = 'amcp_at_';
    public const RT_PREFIX = 'amcp_rt_';

    public static function issuer(): string { return Config::baseUrl(); }
    public static function resource(): string { return Config::baseUrl() . '/mcp'; }

    // ---- clients -------------------------------------------------------------------------

    /** Accept https, loopback http and custom (native app) schemes; no fragments, no wildcard. */
    public static function validRedirectUri(string $uri): bool
    {
        if (strlen($uri) > 500 || str_contains($uri, '#') || str_contains($uri, '*')) return false;
        $p = parse_url($uri);
        if (!$p || empty($p['scheme'])) return false;
        $scheme = strtolower($p['scheme']);
        if (in_array($scheme, ['javascript', 'data', 'file', 'vbscript', 'about', 'blob'], true)) return false;
        if ($scheme === 'https') return !empty($p['host']);
        if ($scheme === 'http') return in_array(strtolower($p['host'] ?? ''), ['localhost', '127.0.0.1', '[::1]', '::1'], true);
        return (bool)preg_match('/^[a-z][a-z0-9+.\-]*$/', $scheme);
    }

    public static function registerClient(string $name, array $redirectUris): array
    {
        $id = 'mcpc_' . Util::randomToken(18);
        Db::insert('amcp_oauth_clients', [
            'client_id' => $id,
            'client_name' => mb_substr($name, 0, 190),
            'redirect_uris' => json_encode(array_values($redirectUris)),
            'created_at' => Util::now(),
        ]);
        return ['client_id' => $id, 'client_name' => $name, 'redirect_uris' => array_values($redirectUris)];
    }

    public static function client(string $clientId): ?array
    {
        $c = Db::one('SELECT * FROM amcp_oauth_clients WHERE client_id = ?', [$clientId]);
        if ($c) $c['redirect_uris'] = json_decode((string)$c['redirect_uris'], true) ?: [];
        return $c;
    }

    // ---- authorization codes ---------------------------------------------------------------

    public static function createCode(int $clientUserId, string $clientId, string $redirectUri, string $challenge, ?string $resource): string
    {
        $grantId = Db::insert('amcp_oauth_grants', [
            'client_id' => $clientId, 'user_id' => $clientUserId, 'resource' => $resource,
            'created_at' => Util::now(),
        ]);
        $code = Util::randomToken(32);
        Db::insert('amcp_oauth_codes', [
            'code_hash' => Util::hash($code), 'grant_id' => $grantId, 'redirect_uri' => $redirectUri,
            'code_challenge' => $challenge, 'expires_at' => Util::inSeconds(600),
        ]);
        return $code;
    }

    /** @return array{error:string,desc:string}|array{tokens:array} */
    public static function exchangeCode(string $code, string $clientId, string $redirectUri, string $verifier): array
    {
        $row = Db::one('SELECT c.*, g.client_id, g.revoked_at AS g_revoked FROM amcp_oauth_codes c JOIN amcp_oauth_grants g ON g.id = c.grant_id WHERE c.code_hash = ?', [Util::hash($code)]);
        if (!$row) return ['error' => 'invalid_grant', 'desc' => 'Unknown authorization code'];
        if ($row['used_at'] !== null) {
            // Code reuse: revoke everything issued for this grant (OAuth 2.1 / RFC 6749 §4.1.2)
            self::revokeGrant((int)$row['grant_id']);
            return ['error' => 'invalid_grant', 'desc' => 'Authorization code already used'];
        }
        if ($row['g_revoked'] !== null || $row['expires_at'] < Util::now()) return ['error' => 'invalid_grant', 'desc' => 'Authorization code expired'];
        if (!hash_equals((string)$row['client_id'], $clientId)) return ['error' => 'invalid_grant', 'desc' => 'client_id mismatch'];
        if (!hash_equals((string)$row['redirect_uri'], $redirectUri)) return ['error' => 'invalid_grant', 'desc' => 'redirect_uri mismatch'];
        if (!preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier)) return ['error' => 'invalid_grant', 'desc' => 'Invalid code_verifier'];
        $calc = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        if (!hash_equals((string)$row['code_challenge'], $calc)) return ['error' => 'invalid_grant', 'desc' => 'PKCE verification failed'];
        $n = Db::exec('UPDATE amcp_oauth_codes SET used_at = ? WHERE code_hash = ? AND used_at IS NULL', [Util::now(), Util::hash($code)]);
        if ($n !== 1) return ['error' => 'invalid_grant', 'desc' => 'Authorization code already used'];
        return ['tokens' => self::issueTokens((int)$row['grant_id'])];
    }

    // ---- tokens ----------------------------------------------------------------------------

    public static function issueTokens(int $grantId): array
    {
        $at = self::AT_PREFIX . Util::randomToken(32);
        $rt = self::RT_PREFIX . Util::randomToken(32);
        $atTtl = max(60, Settings::int('oauth_access_ttl'));
        $rtTtl = max(3600, Settings::int('oauth_refresh_ttl'));
        Db::insert('amcp_oauth_tokens', ['grant_id' => $grantId, 'type' => 'access', 'token_hash' => Util::hash($at), 'created_at' => Util::now(), 'expires_at' => Util::inSeconds($atTtl)]);
        Db::insert('amcp_oauth_tokens', ['grant_id' => $grantId, 'type' => 'refresh', 'token_hash' => Util::hash($rt), 'created_at' => Util::now(), 'expires_at' => Util::inSeconds($rtTtl)]);
        return ['access_token' => $at, 'token_type' => 'Bearer', 'expires_in' => $atTtl, 'refresh_token' => $rt, 'scope' => 'mcp'];
    }

    /** Refresh token rotation with reuse detection. */
    public static function refresh(string $refreshToken, string $clientId): array
    {
        $row = Db::one('SELECT t.*, g.client_id, g.revoked_at AS g_revoked FROM amcp_oauth_tokens t JOIN amcp_oauth_grants g ON g.id = t.grant_id WHERE t.token_hash = ? AND t.type = ?', [Util::hash($refreshToken), 'refresh']);
        if (!$row || !hash_equals((string)$row['client_id'], $clientId)) return ['error' => 'invalid_grant', 'desc' => 'Invalid refresh token'];
        if ($row['g_revoked'] !== null) return ['error' => 'invalid_grant', 'desc' => 'Grant revoked'];
        if ($row['used_at'] !== null || $row['revoked_at'] !== null) {
            self::revokeGrant((int)$row['grant_id']);
            return ['error' => 'invalid_grant', 'desc' => 'Refresh token reuse detected; grant revoked'];
        }
        if ($row['expires_at'] < Util::now()) return ['error' => 'invalid_grant', 'desc' => 'Refresh token expired'];
        $n = Db::exec('UPDATE amcp_oauth_tokens SET used_at = ? WHERE id = ? AND used_at IS NULL', [Util::now(), $row['id']]);
        if ($n !== 1) { self::revokeGrant((int)$row['grant_id']); return ['error' => 'invalid_grant', 'desc' => 'Refresh token reuse detected; grant revoked']; }
        $grantId = (int)$row['grant_id'];
        // Invalidate previous access tokens for this grant (refresh rotation).
        Db::exec(
            'UPDATE amcp_oauth_tokens SET revoked_at = ? WHERE grant_id = ? AND type = ? AND revoked_at IS NULL',
            [Util::now(), $grantId, 'access']
        );
        return ['tokens' => self::issueTokens($grantId)];
    }

    /**
     * Housekeeping: orphan grants (Allow without token exchange) and unused DCR clients.
     * @return array{grants:int,clients:int}
     */
    public static function prune(): array
    {
        $now = Util::now();
        // Grants with no tokens and no still-valid unused code → abandoned consent flow.
        $grantIds = array_column(Db::all(
            "SELECT g.id FROM amcp_oauth_grants g
             WHERE g.revoked_at IS NULL
               AND NOT EXISTS (SELECT 1 FROM amcp_oauth_tokens t WHERE t.grant_id = g.id)
               AND NOT EXISTS (
                     SELECT 1 FROM amcp_oauth_codes c
                     WHERE c.grant_id = g.id AND c.used_at IS NULL AND c.expires_at > ?
               )",
            [$now]
        ), 'id');
        foreach ($grantIds as $gid) self::revokeGrant((int)$gid);

        // DCR clients never tied to any grant, older than 7 days.
        $clients = Db::exec(
            'DELETE c FROM amcp_oauth_clients c
             LEFT JOIN amcp_oauth_grants g ON g.client_id = c.client_id
             WHERE g.client_id IS NULL AND c.created_at < ?',
            [gmdate('Y-m-d H:i:s', time() - 7 * 86400)]
        );

        return ['grants' => count($grantIds), 'clients' => $clients];
    }

    public static function revokeGrant(int $grantId): void
    {
        Db::exec('UPDATE amcp_oauth_grants SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL', [Util::now(), $grantId]);
        Db::exec('UPDATE amcp_oauth_tokens SET revoked_at = ? WHERE grant_id = ? AND revoked_at IS NULL', [Util::now(), $grantId]);
    }

    /** Revoke every OAuth grant (and its tokens) for a user. Returns how many grants were revoked. */
    public static function revokeAllForUser(int $userId): int
    {
        $ids = array_column(Db::all('SELECT id FROM amcp_oauth_grants WHERE user_id = ? AND revoked_at IS NULL', [$userId]), 'id');
        foreach ($ids as $gid) self::revokeGrant((int)$gid);
        return count($ids);
    }

    /** RFC 7009: revoke the token (and, for refresh tokens, its grant). */
    public static function revokeToken(string $token): void
    {
        $row = Db::one('SELECT id, grant_id, type FROM amcp_oauth_tokens WHERE token_hash = ?', [Util::hash($token)]);
        if (!$row) return;
        if ($row['type'] === 'refresh') self::revokeGrant((int)$row['grant_id']);
        else Db::exec('UPDATE amcp_oauth_tokens SET revoked_at = ? WHERE id = ?', [Util::now(), $row['id']]);
    }

    public static function lookupAccessToken(string $token): ?Principal
    {
        $r = Db::one('SELECT t.id, t.grant_id, t.expires_at, t.revoked_at, g.user_id, g.output_format, g.revoked_at AS g_revoked, u.active
                      FROM amcp_oauth_tokens t JOIN amcp_oauth_grants g ON g.id = t.grant_id JOIN amcp_users u ON u.id = g.user_id
                      WHERE t.token_hash = ? AND t.type = ?', [Util::hash($token), 'access']);
        if (!$r || $r['revoked_at'] !== null || $r['g_revoked'] !== null || !(int)$r['active'] || $r['expires_at'] < Util::now()) return null;
        Db::exec('UPDATE amcp_oauth_grants SET last_used_at = ? WHERE id = ? AND (last_used_at IS NULL OR last_used_at < ?)', [Util::now(), $r['grant_id'], gmdate('Y-m-d H:i:s', time() - 60)]);
        return new Principal((int)$r['user_id'], 'oauth', null, (int)$r['grant_id'], $r['output_format']);
    }
}
