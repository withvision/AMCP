<?php
declare(strict_types=1);
namespace AudistoMcp\Admin;

use AudistoMcp\Auth\InviteService;
use AudistoMcp\Core\{Audit, Config, Csrf, Db, I18n, Logger, RateLimiter, RememberMe, Request, Response, Session, Settings, Util, View};

final class AuthController extends Base
{
    /** Fixed bcrypt of a random string – used so missing users take the same time as real ones. */
    private const DUMMY_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    private const LOCK_WINDOW_SEC = 900; // 15 minutes
    private const LOCK_MAX_IP = 10;
    private const LOCK_MAX_EMAIL = 8;
    private const BURST_PER_MIN = 20;

    public static function login(Request $req): Response
    {
        I18n::init(self::guestLang());
        if (Session::userId()) return self::redirect('admin');
        $error = null;
        if ($req->method === 'POST') {
            $ip = Util::clientIp();
            $email = strtolower(trim((string)$req->post('email', '')));
            $honeypot = trim((string)$req->post('website', ''));
            $since = gmdate('Y-m-d H:i:s', time() - self::LOCK_WINDOW_SEC);
            $byIp = (int)Db::val('SELECT COUNT(*) FROM amcp_login_attempts WHERE ip = ? AND created_at > ?', [$ip, $since]);
            $byEmail = $email !== ''
                ? (int)Db::val('SELECT COUNT(*) FROM amcp_login_attempts WHERE email = ? AND created_at > ?', [$email, $since])
                : 0;
            [$burstOk] = RateLimiter::hit('login:' . $ip, self::BURST_PER_MIN, 60);

            if (!Csrf::check($req)) {
                $error = t('common.csrf');
            } elseif (!$burstOk || $byIp >= self::LOCK_MAX_IP || $byEmail >= self::LOCK_MAX_EMAIL) {
                self::failSlow();
                $error = t('login.locked');
            } elseif ($honeypot !== '') {
                // Bot filled the hidden field – same UX as bad credentials, count toward lockout.
                self::recordAttempt($ip, $email);
                Logger::log(['kind' => 'auth', 'method' => 'login', 'status' => 401, 'error' => 'honeypot']);
                self::failSlow();
                $error = t('login.invalid');
            } else {
                $u = Db::one('SELECT * FROM amcp_users WHERE email = ?', [$email]);
                $hash = ($u && (int)$u['active']) ? (string)$u['pass_hash'] : self::DUMMY_HASH;
                $ok = password_verify((string)$req->post('password', ''), $hash) && $u && (int)$u['active'];
                if ($ok) {
                    Session::regenerate();
                    Session::set('uid', (int)$u['id']);
                    $patch = ['last_login_at' => Util::now()];
                    if (password_needs_rehash($u['pass_hash'], PASSWORD_DEFAULT)) $patch['pass_hash'] = password_hash((string)$req->post('password'), PASSWORD_DEFAULT);
                    $guestLang = Session::get('ui_lang');
                    if (in_array($guestLang, ['en', 'de'], true) && $guestLang !== $u['lang']) $patch['lang'] = $guestLang;
                    Session::forget('ui_lang');
                    Db::update('amcp_users', $patch, 'id = ?', [$u['id']]);
                    if ($req->post('remember')) RememberMe::issue((int)$u['id']);
                    else RememberMe::clear();
                    Logger::log(['kind' => 'auth', 'user_id' => $u['id'], 'method' => 'login', 'status' => 200]);
                    $next = (string)Session::get('login_next', '');
                    Session::forget('login_next');
                    $base = Config::basePath();
                    if ($next !== '' && str_starts_with($next, $base . '/oauth/authorize')) return Response::redirect($next);
                    return self::redirect('admin');
                }
                self::recordAttempt($ip, $email);
                Logger::log(['kind' => 'auth', 'method' => 'login', 'status' => 401, 'error' => 'bad credentials']);
                self::failSlow();
                $error = t('login.invalid');
            }
        }
        return Response::html(View::render('admin/login', ['error' => $error], 'layout/plain'));
    }

    private static function recordAttempt(string $ip, string $email): void
    {
        Db::insert('amcp_login_attempts', [
            'ip' => $ip,
            'email' => $email !== '' ? mb_substr($email, 0, 190) : null,
            'created_at' => Util::now(),
        ]);
    }

    /** Small jitter so automated sprays are slower and timing leaks less. */
    private static function failSlow(): void
    {
        usleep(random_int(150_000, 400_000));
    }

    /** Switch UI language (sidebar / login). Persists per user when logged in. */
    public static function lang(Request $req): Response
    {
        if ($req->method === 'POST' && Csrf::check($req)) {
            $lang = $req->post('lang') === 'de' ? 'de' : 'en';
            $uid = Session::userId();
            if ($uid) Db::update('amcp_users', ['lang' => $lang], 'id = ?', [$uid]);
            else Session::set('ui_lang', $lang);
            I18n::init($lang);
        }
        return self::redirectBack($req);
    }

    private static function guestLang(): string
    {
        $s = Session::get('ui_lang');
        if (in_array($s, ['en', 'de'], true)) return $s;
        $d = Settings::get('default_lang');
        return $d === 'de' ? 'de' : 'en';
    }

    private static function redirectBack(Request $req): Response
    {
        $next = trim((string)$req->post('next', ''), '/');
        if ($next !== '' && preg_match('#^[A-Za-z0-9/_.-]+$#', $next) && !str_contains($next, '..')) {
            return Response::redirect(url($next));
        }
        $ref = (string)($req->header('referer') ?? '');
        $base = Config::baseUrl();
        if ($ref !== '' && (str_starts_with($ref, $base . '/') || $ref === $base)) {
            return Response::redirect($ref);
        }
        return Response::redirect(url(Session::userId() ? 'admin' : 'admin/login'));
    }

    public static function logout(Request $req): Response
    {
        if ($req->method === 'POST' && Csrf::check($req)) {
            RememberMe::clear();
            Session::destroy();
        }
        return self::redirect('admin/login');
    }

    /** Public invite acceptance: /admin/invite/{token} */
    public static function invite(Request $req): Response
    {
        I18n::init(self::guestLang());
        InviteService::ensureSchema();
        $token = trim((string)($req->attrs['token'] ?? ''));
        $inv = InviteService::findValid($token);
        if (!$inv) {
            return Response::html(View::render('admin/invite', [
                'error' => t('users.invite_invalid'),
                'invite' => null,
                'token' => $token,
            ], 'layout/plain'));
        }
        $error = null;
        if ($req->method === 'POST') {
            if (!Csrf::check($req)) {
                $error = t('common.csrf');
            } else {
                $name = trim((string)$req->post('display_name', ''));
                if ($name === '') $name = (string)$inv['display_name'];
                $pw = (string)$req->post('password', '');
                $confirm = (string)$req->post('confirm', '');
                if ($name === '' || mb_strlen($name) > 120) $error = t('users.bad_name');
                elseif (strlen($pw) < 10) $error = t('common.pw_short');
                elseif ($pw !== $confirm) $error = t('common.pw_mismatch');
                elseif (Db::val('SELECT id FROM amcp_users WHERE email = ?', [$inv['email']])) $error = t('users.exists');
                else {
                    $role = in_array($inv['role'], ['admin', 'operator', 'user'], true) ? $inv['role'] : 'user';
                    $uid = Db::insert('amcp_users', [
                        'email' => $inv['email'],
                        'display_name' => $name,
                        'pass_hash' => password_hash($pw, PASSWORD_DEFAULT),
                        'role' => $role,
                        'lang' => Settings::get('default_lang'),
                        'see_all_stats' => $role === 'operator' ? (int)$inv['see_all_stats'] : 0,
                        'own_audisto_key' => $role !== 'admin' ? (int)($inv['own_audisto_key'] ?? 0) : 0,
                        'active' => 1,
                        'created_at' => Util::now(),
                    ]);
                    InviteService::markUsed((int)$inv['id']);
                    Audit::log($uid, 'invite.accept', 'user', $uid, (string)$inv['email']);
                    Session::regenerate();
                    Session::set('uid', $uid);
                    Db::update('amcp_users', ['last_login_at' => Util::now()], 'id = ?', [$uid]);
                    Session::flash('ok', t('users.invite_accepted'));
                    return self::redirect('admin');
                }
            }
        }
        return Response::html(View::render('admin/invite', [
            'error' => $error,
            'invite' => $inv,
            'token' => $token,
        ], 'layout/plain'));
    }

    public static function profile(Request $req): Response
    {
        $user = self::auth($req);
        if ($user instanceof Response) return $user;
        if ($req->method === 'POST') {
            $act = (string)$req->post('action');
            if ($act === 'profile') {
                $name = trim((string)$req->post('display_name', ''));
                if ($name === '' || mb_strlen($name) > 120) Session::flash('err', t('users.bad_name'));
                else {
                    Db::update('amcp_users', ['display_name' => $name], 'id = ?', [$user['id']]);
                    Session::flash('ok', t('profile.name_saved'));
                }
            } elseif ($act === 'lang') {
                $lang = $req->post('lang') === 'de' ? 'de' : 'en';
                Db::update('amcp_users', ['lang' => $lang], 'id = ?', [$user['id']]);
                I18n::init($lang);
                Session::flash('ok', t('profile.lang_saved'));
            } elseif ($act === 'password') {
                $full = Db::one('SELECT pass_hash FROM amcp_users WHERE id = ?', [$user['id']]);
                $new = (string)$req->post('new', '');
                if (!password_verify((string)$req->post('current', ''), $full['pass_hash'])) Session::flash('err', t('profile.wrong_current'));
                elseif (strlen($new) < 10) Session::flash('err', t('common.pw_short'));
                elseif ($new !== (string)$req->post('confirm')) Session::flash('err', t('common.pw_mismatch'));
                else {
                    Db::update('amcp_users', ['pass_hash' => password_hash($new, PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
                    RememberMe::revokeUser((int)$user['id']);
                    Session::flash('ok', t('profile.pw_changed'));
                }
            }
            return self::redirect('admin/profile');
        }
        return Response::html(self::page('admin/profile', [], $user, 'profile'));
    }
}
