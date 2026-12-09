<?php
declare(strict_types=1);
namespace AudistoMcp\Admin;

use AudistoMcp\Audisto\Credentials;
use AudistoMcp\Core\{Csrf, Db, I18n, Request, Response, Schema, Session, View};

abstract class Base
{
    /**
     * @param 'admin'|'users'|null $need admin = full admin; users = admin|operator
     * @return array|Response  user row, or a redirect/forbidden response
     */
    protected static function auth(Request $req, bool|string $adminOnly = false): array|Response
    {
        Schema::ensure();
        $uid = Session::userId();
        $user = $uid ? Db::one('SELECT id, email, display_name, role, lang, hide_docs_teaser, see_all_stats, own_audisto_key, active, audisto_user, audisto_pass_enc FROM amcp_users WHERE id = ?', [$uid]) : null;
        if (!$user || !(int)$user['active']) {
            if ($uid) Session::destroy();
            if ($req->isHtmx()) return new Response(204, '', ['HX-Redirect' => url('admin/login')]);
            return Response::redirect(url('admin/login'));
        }
        I18n::init((string)$user['lang']);
        $need = $adminOnly === true ? 'admin' : ($adminOnly === false ? null : (string)$adminOnly);
        if ($need === 'admin' && !Credentials::isAdmin($user)) {
            return Response::html(self::page('admin/forbidden', [], $user, 'forbidden'), 403);
        }
        if ($need === 'users' && !Credentials::canManageUsers($user)) {
            return Response::html(self::page('admin/forbidden', [], $user, 'forbidden'), 403);
        }
        if ($req->method === 'POST' && !Csrf::check($req)) return Response::text(t('common.csrf'), 403);
        return $user;
    }

    protected static function normalizeRole(string $role): string
    {
        return in_array($role, ['admin', 'operator', 'user'], true) ? $role : 'user';
    }

    protected static function page(string $tpl, array $vars, array $user, string $nav): string
    {
        return View::render($tpl, $vars + ['user' => $user, 'nav' => $nav, 'flash' => Session::pullFlash()], 'layout/app');
    }

    protected static function redirect(string $path): Response { return Response::redirect(url($path)); }

    protected static function checkbox(Request $r, string $k): string { return $r->post($k) ? '1' : '0'; }
}
