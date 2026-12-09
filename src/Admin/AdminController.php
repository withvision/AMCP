<?php
declare(strict_types=1);
namespace AudistoMcp\Admin;

use AudistoMcp\Audisto\Credentials;
use AudistoMcp\Auth\{InviteService, OAuthService, TokenService};
use AudistoMcp\Core\{Audit, Config, Db, Logger, RememberMe, Request, Response, ResponseCache, Session, Settings, Util};
use AudistoMcp\Mcp\Server;

final class AdminController extends Base
{
    private const INT_SETTINGS = [
        'audisto_timeout' => [5, 300], 'audisto_retries' => [0, 5], 'cache_ttl' => [0, 86400], 'cache_max_mb' => [0, 10240],
        'default_chunk_size' => [1, 1000], 'max_chunk_size' => [1, 1000], 'max_output_chars' => [1000, 500000], 'max_string_chars' => [100, 100000],
        'rate_limit_per_min' => [0, 100000], 'log_retention_days' => [1, 3650], 'oauth_access_ttl' => [60, 86400], 'oauth_refresh_ttl' => [3600, 31536000],
        'crawl_diff_max_pages' => [100, 100000], 'invite_ttl_days' => [1, 30],
    ];

    public static function settings(Request $req): Response
    {
        $user = self::auth($req, true);
        if ($user instanceof Response) return $user;
        if ($req->method === 'POST') {
            $fmt = $req->post('output_format') === 'json' ? 'json' : 'toon';
            Settings::set('output_format', $fmt);
            Settings::set('default_lang', $req->post('default_lang') === 'de' ? 'de' : 'en');
            $tz = (string)$req->post('display_timezone', 'server');
            if ($tz !== 'server' && !in_array($tz, Util::DISPLAY_TIMEZONES, true)) {
                try { new \DateTimeZone($tz); } catch (\Throwable) { $tz = 'server'; }
            }
            Settings::set('display_timezone', $tz === '' ? 'server' : $tz);
            $base = rtrim(trim((string)$req->post('audisto_base_url')), '/');
            $httpOk = (bool)Config::get('audisto_allow_http');
            $prevBase = Settings::get('audisto_base_url');
            if (preg_match('#^https://[^\s/]+(/[^\s]*)?$#', $base)
                || ($httpOk && preg_match('#^http://[^\s/]+(/[^\s]*)?$#', $base))) {
                Settings::set('audisto_base_url', $base);
                if ($base !== $prevBase) {
                    Audit::log((int)$user['id'], 'settings.audisto_base_url', 'setting', null, $prevBase . ' → ' . $base);
                }
            } else {
                Session::flash('err', t('settings.bad_url'));
            }
            foreach (self::INT_SETTINGS as $k => [$min, $max]) {
                if ($req->post($k) !== null) Settings::set($k, (string)max($min, min($max, (int)$req->post($k))));
            }
            if ((int)Settings::get('default_chunk_size') > (int)Settings::get('max_chunk_size')) Settings::set('default_chunk_size', Settings::get('max_chunk_size'));
            foreach (['log_enabled', 'log_detail', 'oauth_dcr_enabled', 'crawl_diff_enabled', 'audisto_shared_credentials', 'default_see_all_stats', 'default_own_audisto_key'] as $k) {
                Settings::set($k, self::checkbox($req, $k));
            }
            $defRole = (string)$req->post('default_user_role', 'user');
            Settings::set('default_user_role', in_array($defRole, ['user', 'operator'], true) ? $defRole : 'user');
            Settings::set('sidebar_brand', $req->post('sidebar_brand') === 'text' ? 'text' : 'logo');
            ResponseCache::enforce();
            Audit::log((int)$user['id'], 'settings.save');
            if ($req->post('purge_cache')) { ResponseCache::purgeAll(); Session::flash('ok', t('settings.cache_purged')); }
            else Session::flash('ok', t('settings.saved'));
            return self::redirect('admin/settings');
        }
        $vals = [];
        foreach (array_keys(Settings::DEFAULTS) as $k) $vals[$k] = Settings::get($k);
        if (!isset($vals['audisto_shared_credentials'])) $vals['audisto_shared_credentials'] = Settings::get('audisto_shared_credentials', '0');
        return Response::html(self::page('admin/settings', ['s' => $vals, 'ranges' => self::INT_SETTINGS], $user, 'settings'));
    }

    public static function users(Request $req): Response
    {
        $user = self::auth($req, 'users');
        if ($user instanceof Response) return $user;
        $isAdmin = Credentials::isAdmin($user);
        InviteService::ensureSchema();

        if ($req->method === 'POST') {
            $act = (string)$req->post('action');
            $id = (int)$req->post('id');
            if ($act === 'create') {
                $email = strtolower(trim((string)$req->post('email')));
                $name = trim((string)$req->post('display_name', ''));
                $pw = (string)$req->post('password');
                $role = self::allowedRolePost($req, $isAdmin);
                if ($name === '' || mb_strlen($name) > 120) Session::flash('err', t('users.bad_name'));
                elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) Session::flash('err', t('common.bad_email'));
                elseif (strlen($pw) < 10) Session::flash('err', t('common.pw_short'));
                elseif (Db::val('SELECT id FROM amcp_users WHERE email = ?', [$email])) Session::flash('err', t('users.exists'));
                else {
                    $rights = self::rightsFromPost($role, $req);
                    $newId = Db::insert('amcp_users', [
                        'email' => $email,
                        'display_name' => $name,
                        'pass_hash' => password_hash($pw, PASSWORD_DEFAULT),
                        'role' => $role,
                        'lang' => Settings::get('default_lang'),
                        'see_all_stats' => $rights['see_all_stats'],
                        'own_audisto_key' => $rights['own_audisto_key'],
                        'created_at' => Util::now(),
                    ]);
                    Audit::log((int)$user['id'], 'user.create', 'user', $newId, $email . ' role=' . $role);
                    Session::flash('ok', t('users.created'));
                }
            } elseif ($act === 'invite') {
                $email = strtolower(trim((string)$req->post('email')));
                $name = trim((string)$req->post('display_name', ''));
                $role = self::allowedRolePost($req, $isAdmin);
                if ($name === '' || mb_strlen($name) > 120) Session::flash('err', t('users.bad_name'));
                elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) Session::flash('err', t('common.bad_email'));
                elseif (Db::val('SELECT id FROM amcp_users WHERE email = ?', [$email])) Session::flash('err', t('users.exists'));
                else {
                    $rights = self::rightsFromPost($role, $req);
                    $inv = InviteService::create(
                        $email,
                        $name,
                        $role,
                        (bool)$rights['see_all_stats'],
                        (bool)$rights['own_audisto_key'],
                        (int)$user['id'],
                        Settings::int('invite_ttl_days')
                    );
                    Audit::log((int)$user['id'], 'user.invite', 'invite', $inv['id'], $email);
                    Session::set('shown_invite', url('admin/invite/' . $inv['token']));
                    Session::flash('ok', t('users.invite_created'));
                }
            } elseif ($act === 'revoke_invite') {
                $iid = (int)$req->post('invite_id');
                if (InviteService::revoke($iid)) {
                    Audit::log((int)$user['id'], 'invite.revoke', 'invite', $iid);
                    Session::flash('ok', t('users.invite_revoked'));
                }
            } elseif ($act === 'toggle' && $id !== (int)$user['id']) {
                $target = Db::one('SELECT id, active, role, email FROM amcp_users WHERE id = ?', [$id]);
                if ($target && self::canEditTarget($user, $target)) {
                    $disable = (int)$target['active'] === 1;
                    Db::exec('UPDATE amcp_users SET active = ? WHERE id = ?', [$disable ? 0 : 1, $id]);
                    if ($disable) {
                        TokenService::ensureSchema();
                        $nTok = TokenService::revokeAllForUser($id);
                        $nGrant = OAuthService::revokeAllForUser($id);
                        RememberMe::revokeUser($id);
                        Audit::log((int)$user['id'], 'user.disable', 'user', $id, (string)$target['email']);
                        Session::flash('ok', t('users.disabled_revoked', ['tokens' => (string)$nTok, 'grants' => (string)$nGrant]));
                    } else {
                        Audit::log((int)$user['id'], 'user.enable', 'user', $id, (string)$target['email']);
                        Session::flash('ok', t('users.enabled_ok'));
                    }
                } else {
                    Session::flash('err', t('common.forbidden'));
                }
            } elseif ($act === 'delete' && $id !== (int)$user['id']) {
                $target = Db::one('SELECT id, role, email FROM amcp_users WHERE id = ?', [$id]);
                if ($target && self::canEditTarget($user, $target)) {
                    TokenService::ensureSchema();
                    TokenService::revokeAllForUser($id);
                    OAuthService::revokeAllForUser($id);
                    RememberMe::revokeUser($id);
                    Db::exec('DELETE FROM amcp_users WHERE id = ?', [$id]);
                    Audit::log((int)$user['id'], 'user.delete', 'user', $id, (string)$target['email']);
                    Session::flash('ok', t('users.deleted'));
                } else {
                    Session::flash('err', t('common.forbidden'));
                }
            } elseif ($act === 'update' && $id > 0) {
                $target = Db::one('SELECT id, email, display_name, role, see_all_stats, own_audisto_key FROM amcp_users WHERE id = ?', [$id]);
                if (!$target) {
                    Session::flash('err', t('users.not_found'));
                } elseif ($id !== (int)$user['id'] && !self::canEditTarget($user, $target)) {
                    Session::flash('err', t('common.forbidden'));
                } else {
                    $email = strtolower(trim((string)$req->post('email', '')));
                    $name = trim((string)$req->post('display_name', ''));
                    $pw = (string)$req->post('password', '');
                    $data = [];
                    $err = null;
                    if ($name === '' || mb_strlen($name) > 120) $err = t('users.bad_name');
                    elseif ($name !== (string)$target['display_name']) $data['display_name'] = $name;
                    // Operators must not take over other accounts via email/password changes.
                    $editingOther = $id !== (int)$user['id'];
                    $canResetCredentials = $isAdmin || !$editingOther;
                    if (!$err && $email !== (string)$target['email']) {
                        if (!$canResetCredentials) $err = t('users.credentials_admin_only');
                        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = t('common.bad_email');
                        elseif (Db::val('SELECT id FROM amcp_users WHERE email = ? AND id <> ?', [$email, $id])) $err = t('users.exists');
                        else $data['email'] = $email;
                    }
                    if (!$err && $pw !== '') {
                        if (!$canResetCredentials) $err = t('users.credentials_admin_only');
                        elseif (strlen($pw) < 10) $err = t('common.pw_short');
                        else $data['pass_hash'] = password_hash($pw, PASSWORD_DEFAULT);
                    }
                    if (!$err && $id !== (int)$user['id']) {
                        $newRole = self::allowedRolePost($req, $isAdmin, (string)$target['role']);
                        if ($newRole !== (string)$target['role']) $data['role'] = $newRole;
                    }
                    $effectiveRole = $data['role'] ?? (string)$target['role'];
                    // Managers set rights on others only (no self-grant).
                    if (!$err && $id !== (int)$user['id'] && self::canEditTarget($user, $target)) {
                        $rights = self::rightsFromPost($effectiveRole, $req);
                        if ($rights['see_all_stats'] !== (int)$target['see_all_stats']) {
                            $data['see_all_stats'] = $rights['see_all_stats'];
                        }
                        if ($rights['own_audisto_key'] !== (int)$target['own_audisto_key']) {
                            $data['own_audisto_key'] = $rights['own_audisto_key'];
                            if ($rights['own_audisto_key'] === 0) {
                                $data['audisto_user'] = null;
                                $data['audisto_pass_enc'] = null;
                            }
                        }
                        // Role demoted to user: force own-only stats.
                        if ($effectiveRole === 'user' && (int)$target['see_all_stats'] !== 0) {
                            $data['see_all_stats'] = 0;
                        }
                    }
                    if ($err) Session::flash('err', $err);
                    elseif (!$data) Session::flash('ok', t('users.unchanged'));
                    else {
                        Db::update('amcp_users', $data, 'id = ?', [$id]);
                        if (isset($data['pass_hash'])) RememberMe::revokeUser($id);
                        Audit::log((int)$user['id'], 'user.update', 'user', $id, (string)($data['email'] ?? $target['email']));
                        Session::flash('ok', t('users.updated'));
                    }
                }
            }
            return self::redirect('admin/users');
        }

        $since7 = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
        $users = Db::all(
            "SELECT u.*,
                (SELECT COUNT(*) FROM amcp_tokens t WHERE t.user_id = u.id AND t.revoked_at IS NULL) AS tokens,
                (SELECT COUNT(*) FROM amcp_oauth_grants g
                  WHERE g.user_id = u.id AND g.revoked_at IS NULL
                    AND EXISTS (SELECT 1 FROM amcp_oauth_tokens t WHERE t.grant_id = g.id)) AS grants,
                (SELECT COUNT(*) FROM amcp_request_log l WHERE l.user_id = u.id AND l.kind='mcp' AND l.method='tools/call' AND l.created_at > ?) AS calls7,
                (SELECT COUNT(*) FROM amcp_request_log l WHERE l.user_id = u.id AND l.status >= 400 AND l.created_at > ?) AS errors7
             FROM amcp_users u ORDER BY u.id",
            [$since7, $since7]
        );
        $inviteUrl = Session::get('shown_invite');
        Session::forget('shown_invite');
        return Response::html(self::page('admin/users', [
            'users' => $users,
            'pendingInvites' => InviteService::pending(),
            'inviteUrl' => $inviteUrl,
            'isAdmin' => $isAdmin,
            'defaults' => [
                'role' => Settings::get('default_user_role') === 'operator' ? 'operator' : 'user',
                'see_all_stats' => Settings::bool('default_see_all_stats'),
                'own_audisto_key' => Settings::bool('default_own_audisto_key'),
            ],
        ], $user, 'users'));
    }

    /** @return array{see_all_stats:int,own_audisto_key:int} */
    private static function rightsFromPost(string $role, Request $req): array
    {
        if ($role === 'admin') {
            return ['see_all_stats' => 0, 'own_audisto_key' => 0];
        }
        return [
            // Regular users always own-only; operators may get team stats.
            'see_all_stats' => ($role === 'operator' && $req->post('see_all_stats')) ? 1 : 0,
            'own_audisto_key' => $req->post('own_audisto_key') ? 1 : 0,
        ];
    }

    public static function audit(Request $req): Response
    {
        $user = self::auth($req, true);
        if ($user instanceof Response) return $user;
        Audit::ensureSchema();
        $page = max(0, (int)$req->get('page', 0));
        $per = 50;
        $total = (int)Db::val('SELECT COUNT(*) FROM amcp_audit_log');
        $rows = Db::all(
            'SELECT a.*, u.email AS actor_email, u.display_name AS actor_name
             FROM amcp_audit_log a
             LEFT JOIN amcp_users u ON u.id = a.actor_id
             ORDER BY a.id DESC LIMIT ' . $per . ' OFFSET ' . ($page * $per)
        );
        return Response::html(self::page('admin/audit', compact('rows', 'total', 'page', 'per'), $user, 'audit'));
    }

    private static function allowedRolePost(Request $req, bool $actorIsAdmin, ?string $fallback = null): string
    {
        $role = self::normalizeRole((string)$req->post('role', $fallback ?? 'user'));
        if (!$actorIsAdmin && $role === 'admin') return $fallback && $fallback !== 'admin' ? self::normalizeRole($fallback) : 'user';
        return $role;
    }

    /** Operators may not edit admins; nobody edits themselves via destructive actions (checked by caller). */
    private static function canEditTarget(array $actor, array $target): bool
    {
        if (Credentials::isAdmin($actor)) return true;
        if (!Credentials::canManageUsers($actor)) return false;
        return ($target['role'] ?? '') !== 'admin';
    }

    public static function system(Request $req): Response
    {
        $user = self::auth($req, true);
        if ($user instanceof Response) return $user;
        if ($req->method === 'POST') {
            $act = (string)$req->post('action');
            if ($act === 'prune') { Logger::prune(); Session::flash('ok', t('system.pruned')); }
            elseif ($act === 'clear_logs') { Db::exec('DELETE FROM amcp_request_log'); Session::flash('ok', t('system.logs_cleared')); }
            elseif ($act === 'cache_max') {
                $mb = max(0, min(10240, (int)$req->post('cache_max_mb', 64)));
                Settings::set('cache_max_mb', (string)$mb);
                $r = ResponseCache::enforce();
                Session::flash('ok', t('system.cache_saved', ['e' => (string)$r['expired'], 'v' => (string)$r['evicted']]));
            } elseif ($act === 'cache_purge_expired') {
                $n = ResponseCache::purgeExpired();
                Session::flash('ok', t('system.cache_purged_expired', ['n' => (string)$n]));
            } elseif ($act === 'cache_purge_all') {
                $n = ResponseCache::purgeAll();
                Session::flash('ok', t('system.cache_purged_all', ['n' => (string)$n]));
            } elseif ($act === 'cache_enforce') {
                $r = ResponseCache::enforce();
                Session::flash('ok', t('system.cache_enforced', ['e' => (string)$r['expired'], 'v' => (string)$r['evicted']]));
            }
            return self::redirect('admin/system');
        }
        $exts = [];
        foreach (['curl', 'pdo_mysql', 'sodium', 'mbstring', 'openssl', 'json'] as $x) $exts[$x] = extension_loaded($x);
        $dbv = '';
        try { $dbv = (string)Db::val('SELECT VERSION()'); } catch (\Throwable) {}
        $sizes = [];
        foreach (['amcp_request_log', 'amcp_cache', 'amcp_oauth_tokens', 'amcp_tokens', 'amcp_users'] as $tbl) {
            try { $sizes[$tbl] = (int)Db::val("SELECT COUNT(*) FROM $tbl"); } catch (\Throwable) { $sizes[$tbl] = -1; }
        }
        $cache = ['entries' => 0, 'bytes' => 0, 'live' => 0, 'expired' => 0, 'max_mb' => Settings::int('cache_max_mb'), 'over_limit' => false];
        try { $cache = ResponseCache::stats(); } catch (\Throwable) {}
        $b = Config::baseUrl();
        $info = [
            'php' => PHP_VERSION, 'server' => $_SERVER['SERVER_SOFTWARE'] ?? '-', 'db' => $dbv, 'version' => Server::VERSION,
            'https' => str_starts_with($b, 'https://'), 'auth_header' => $req->header('authorization') !== null || isset($_SERVER['HTTP_AUTHORIZATION']),
            'proto' => $_SERVER['SERVER_PROTOCOL'] ?? '', 'time' => gmdate('Y-m-d H:i:s') . ' UTC',
        ];
        $endpoints = [
            'MCP endpoint' => $b . '/mcp',
            'OAuth protected resource metadata' => $b . '/.well-known/oauth-protected-resource',
            'OAuth authorization server metadata' => $b . '/.well-known/oauth-authorization-server',
            'Authorization endpoint' => $b . '/oauth/authorize',
            'Token endpoint' => $b . '/oauth/token',
            'Registration endpoint (DCR)' => $b . '/oauth/register',
        ];
        return Response::html(self::page('admin/system', compact('exts', 'info', 'sizes', 'endpoints', 'cache') + ['base' => $b], $user, 'system'));
    }
}
