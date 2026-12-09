<?php
declare(strict_types=1);
namespace AudistoMcp\Admin;

use AudistoMcp\Audisto\{AudistoException, Client, Credentials};
use AudistoMcp\Auth\{OAuthService, TokenService};
use AudistoMcp\Core\{Audit, Crypto, Db, Request, Response, Session, Settings, Util, View};

final class AccessController extends Base
{
    // ---- Audisto connection ----------------------------------------------------------------

    public static function connection(Request $req): Response
    {
        $user = self::auth($req);
        if ($user instanceof Response) return $user;
        if (!Credentials::canAccessConnection($user)) {
            return Response::html(self::page('admin/forbidden', [], $user, 'forbidden'), 403);
        }
        if ($req->method === 'POST') {
            $act = (string)$req->post('action', 'save');
            if ($act === 'clear_own') {
                if (!Credentials::sharedEnabled()) {
                    Session::flash('err', t('connection.clear_needs_shared'));
                } else {
                    Db::update('amcp_users', ['audisto_user' => null, 'audisto_pass_enc' => null], 'id = ?', [$user['id']]);
                    Session::flash('ok', t('connection.cleared_own'));
                }
                return self::redirect('admin/connection');
            }
            $name = trim((string)$req->post('audisto_user', ''));
            $pass = (string)$req->post('audisto_pass', '');
            $data = ['audisto_user' => $name !== '' ? $name : null];
            if ($pass !== '') $data['audisto_pass_enc'] = Crypto::encrypt($pass);
            if ($name === '') $data['audisto_pass_enc'] = null;
            Db::update('amcp_users', $data, 'id = ?', [$user['id']]);
            Session::flash('ok', t('connection.saved'));
            return self::redirect('admin/connection');
        }
        $cred = Credentials::resolve($user);
        $hasOwn = !empty($user['audisto_user']) || !empty($user['audisto_pass_enc']);
        return Response::html(self::page('admin/connection', [
            'hasPass' => !empty($user['audisto_pass_enc']),
            'hasOwn' => $hasOwn,
            'baseUrl' => Settings::get('audisto_base_url'),
            'sharedEnabled' => Credentials::sharedEnabled(),
            'credSource' => $cred['source'],
            'isAdmin' => ($user['role'] ?? '') === 'admin',
        ], $user, 'connection'));
    }

    public static function connectionTest(Request $req): Response
    {
        $user = self::auth($req);
        if ($user instanceof Response) return $user;
        if (!Credentials::canAccessConnection($user)) {
            return Response::text(t('common.forbidden'), 403);
        }
        $cred = Credentials::resolve($user);
        $res = ['ok' => false];
        if ($cred['user'] === null || $cred['pass'] === null) {
            $res['message'] = Credentials::sharedEnabled()
                ? t('connection.not_configured_shared')
                : t('connection.not_configured');
        } else {
            try {
                $r = (new Client($cred['user'], $cred['pass']))->get('/2.0/crawls', ['chunk_size' => 1], 0);
                $msg = t('connection.ok');
                if ($cred['source'] === 'shared') $msg .= ' (' . t('connection.via_shared') . ')';
                $res = ['ok' => true, 'message' => $msg, 'ms' => $r['ms'], 'bytes' => $r['bytes'], 'sample' => json_encode($r['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), 'url' => preg_replace('/\?.*/', '', $r['url'])];
            } catch (AudistoException $e) {
                $res['message'] = $e->getMessage();
                $res['hint'] = $e->hint;
                $res['status'] = $e->httpStatus;
            } catch (\Throwable $e) {
                $res['message'] = $e->getMessage();
            }
        }
        return Response::html(View::partial('admin/_connection_result', ['res' => $res]));
    }

    // ---- Access: tokens + OAuth grants -------------------------------------------------------

    public static function access(Request $req): Response
    {
        $user = self::auth($req);
        if ($user instanceof Response) return $user;
        $isAdmin = Credentials::isAdmin($user);
        $uid = (int)$user['id'];
        $globalFormat = Settings::get('output_format') === 'json' ? 'json' : 'toon';

        if ($req->method === 'POST') {
            $act = (string)$req->post('action');
            TokenService::ensureSchema();
            if ($act === 'create_token') {
                $name = trim((string)$req->post('name', '')) ?: 'Token';
                $days = (int)$req->post('expires_days', 0);
                $fmt = (string)$req->post('output_format', '');
                if (!in_array($fmt, ['toon', 'json'], true)) $fmt = $globalFormat;
                $ownerId = $uid;
                if ($isAdmin) {
                    $for = (int)$req->post('for_user_id', 0);
                    if ($for > 0) {
                        $ou = Db::one('SELECT id, active FROM amcp_users WHERE id = ?', [$for]);
                        if (!$ou || !(int)$ou['active']) {
                            Session::flash('err', t('access.owner_invalid'));
                            return self::redirect('admin/access');
                        }
                        $ownerId = (int)$ou['id'];
                    }
                }
                $t = TokenService::create($ownerId, $name, $fmt, $days > 0 ? Util::inSeconds($days * 86400) : null);
                Session::set('shown_token', $t['token']);
                Audit::log($uid, 'token.create', 'token', $t['id'], $name);
                Session::flash('ok', $ownerId === $uid ? t('access.token_created') : t('access.token_created_for'));
            } elseif ($act === 'assign_token') {
                if (!$isAdmin) {
                    Session::flash('err', t('common.forbidden'));
                } else {
                    $tid = (int)$req->post('id');
                    $to = (int)$req->post('for_user_id');
                    if (!TokenService::reassign($tid, $to)) Session::flash('err', t('access.assign_failed'));
                    else {
                        Audit::log($uid, 'token.assign', 'token', $tid, 'user=' . $to);
                        Session::flash('ok', t('access.assigned'));
                    }
                }
            } elseif ($act === 'reveal_token') {
                $plain = TokenService::reveal((int)$req->post('id'), $isAdmin ? null : $uid);
                if ($plain === null) Session::flash('err', t('access.reveal_unavailable'));
                else {
                    Session::set('shown_token', $plain);
                    Session::flash('ok', t('access.revealed'));
                }
            } elseif ($act === 'revoke_token') {
                $tid = (int)$req->post('id');
                TokenService::revoke($tid, $isAdmin ? null : $uid);
                Audit::log($uid, 'token.revoke', 'token', $tid);
                Session::flash('ok', t('access.revoked'));
            } elseif ($act === 'delete_token') {
                if (!$isAdmin) {
                    Session::flash('err', t('common.forbidden'));
                } else {
                    $tid = (int)$req->post('id');
                    if (TokenService::delete($tid, null)) {
                        Audit::log($uid, 'token.delete', 'token', $tid);
                        Session::flash('ok', t('access.deleted'));
                    } else {
                        Session::flash('err', t('access.delete_failed'));
                    }
                }
            } elseif ($act === 'format_token') {
                $f = (string)$req->post('output_format', '');
                if (!in_array($f, ['toon', 'json'], true)) $f = $globalFormat;
                $sql = 'UPDATE amcp_tokens SET output_format = ? WHERE id = ?' . ($isAdmin ? '' : ' AND user_id = ?');
                Db::exec($sql, array_merge([$f, (int)$req->post('id')], $isAdmin ? [] : [$uid]));
            } elseif ($act === 'revoke_grant') {
                $g = Db::one('SELECT id, user_id FROM amcp_oauth_grants WHERE id = ?', [(int)$req->post('id')]);
                if ($g && ($isAdmin || (int)$g['user_id'] === $uid)) {
                    OAuthService::revokeGrant((int)$g['id']);
                    Audit::log($uid, 'grant.revoke', 'grant', (int)$g['id']);
                    Session::flash('ok', t('access.revoked'));
                }
            } elseif ($act === 'format_grant') {
                $f = (string)$req->post('output_format', '');
                if (!in_array($f, ['toon', 'json'], true)) $f = $globalFormat;
                $sql = 'UPDATE amcp_oauth_grants SET output_format = ? WHERE id = ?' . ($isAdmin ? '' : ' AND user_id = ?');
                Db::exec($sql, array_merge([$f, (int)$req->post('id')], $isAdmin ? [] : [$uid]));
            }
            return self::redirect('admin/access');
        }

        TokenService::ensureSchema();
        $where = $isAdmin ? '1=1' : 't.user_id = ' . $uid;
        $tokens = Db::all("SELECT t.id, t.user_id, t.name, t.prefix, t.output_format, t.created_at, t.last_used_at, t.expires_at, t.revoked_at, (t.token_enc IS NOT NULL AND t.token_enc <> '') AS can_reveal, u.email, u.display_name FROM amcp_tokens t JOIN amcp_users u ON u.id = t.user_id WHERE $where ORDER BY t.revoked_at IS NOT NULL, t.id DESC LIMIT 200");
        $gwhere = $isAdmin ? '1=1' : 'g.user_id = ' . $uid;
        // Hide abandoned consents (Allow without token exchange) from the active list.
        $grants = Db::all(
            "SELECT g.*, c.client_name, c.redirect_uris, u.email
             FROM amcp_oauth_grants g
             JOIN amcp_oauth_clients c ON c.client_id = g.client_id
             JOIN amcp_users u ON u.id = g.user_id
             WHERE $gwhere
               AND (
                 g.revoked_at IS NOT NULL
                 OR EXISTS (SELECT 1 FROM amcp_oauth_tokens t WHERE t.grant_id = g.id)
                 OR EXISTS (
                      SELECT 1 FROM amcp_oauth_codes c2
                      WHERE c2.grant_id = g.id AND c2.used_at IS NULL AND c2.expires_at > ?
                 )
               )
             ORDER BY g.revoked_at IS NOT NULL, g.id DESC LIMIT 200",
            [Util::now()]
        );
        $assignUsers = $isAdmin
            ? Db::all('SELECT id, email, display_name FROM amcp_users WHERE active = 1 ORDER BY display_name = \'\', display_name, email')
            : [];
        $shownToken = Session::get('shown_token');
        Session::forget('shown_token');
        // Back-compat for any leftover flash key from older builds
        if ($shownToken === null) {
            $shownToken = Session::get('new_token');
            Session::forget('new_token');
        }
        return Response::html(self::page('admin/access', [
            'tokens' => $tokens,
            'grants' => $grants,
            'shownToken' => $shownToken,
            'isAdmin' => $isAdmin,
            'globalFormat' => $globalFormat,
            'assignUsers' => $assignUsers,
            'currentUserId' => $uid,
        ], $user, 'access'));
    }
}
