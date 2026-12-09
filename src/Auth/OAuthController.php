<?php
declare(strict_types=1);
namespace AudistoMcp\Auth;

use AudistoMcp\Core\{Config, Csrf, Db, I18n, Logger, RateLimiter, Request, Response, Session, Settings, Util, View};

final class OAuthController
{
    private static function cors(Response $r): Response
    {
        $r->headers += ['Access-Control-Allow-Origin' => '*', 'Access-Control-Allow-Headers' => 'Authorization, Content-Type, Mcp-Protocol-Version', 'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS'];
        return $r;
    }

    public static function preflight(Request $req): Response { return self::cors(Response::empty(204)); }

    private static function oauthError(string $error, string $desc, int $status = 400): Response
    {
        return self::cors(Response::json(['error' => $error, 'error_description' => $desc], $status, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']));
    }

    public static function protectedResource(Request $req): Response
    {
        return self::cors(Response::json([
            'resource' => OAuthService::resource(),
            'authorization_servers' => [OAuthService::issuer()],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => ['mcp'],
            'resource_name' => 'Audisto MCP Server',
        ]));
    }

    public static function serverMetadata(Request $req): Response
    {
        $b = OAuthService::issuer();
        return self::cors(Response::json(array_filter([
            'issuer' => $b,
            'authorization_endpoint' => $b . '/oauth/authorize',
            'token_endpoint' => $b . '/oauth/token',
            'registration_endpoint' => Settings::bool('oauth_dcr_enabled') ? $b . '/oauth/register' : null,
            'revocation_endpoint' => $b . '/oauth/revoke',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => ['mcp'],
            'authorization_response_iss_parameter_supported' => true,
        ], static fn($v) => $v !== null)));
    }

    /** RFC 7591 Dynamic Client Registration (public clients only). */
    public static function register(Request $req): Response
    {
        if (!Settings::bool('oauth_dcr_enabled')) return self::oauthError('invalid_request', 'Dynamic client registration is disabled', 403);
        [$ok] = RateLimiter::hit('dcr:' . Util::clientIp(), 20, 3600);
        if (!$ok) return self::oauthError('invalid_request', 'Too many registrations', 429);
        $j = $req->json();
        if (!is_array($j)) return self::oauthError('invalid_client_metadata', 'Body must be a JSON object');
        $uris = $j['redirect_uris'] ?? null;
        if (!is_array($uris) || !$uris || count($uris) > 10) return self::oauthError('invalid_redirect_uri', 'redirect_uris is required (max 10)');
        foreach ($uris as $u) {
            if (!is_string($u) || !OAuthService::validRedirectUri($u)) return self::oauthError('invalid_redirect_uri', 'Invalid redirect URI');
        }
        $method = $j['token_endpoint_auth_method'] ?? 'none';
        if ($method !== 'none') return self::oauthError('invalid_client_metadata', 'Only token_endpoint_auth_method "none" (public clients with PKCE) is supported');
        $name = is_string($j['client_name'] ?? null) ? trim(strip_tags($j['client_name'])) : '';
        $c = OAuthService::registerClient($name !== '' ? $name : 'MCP client', $uris);
        Logger::log(['kind' => 'auth', 'method' => 'oauth/register', 'status' => 201, 'detail' => $c['client_id']]);
        return self::cors(Response::json([
            'client_id' => $c['client_id'],
            'client_name' => $c['client_name'],
            'redirect_uris' => $c['redirect_uris'],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
            'client_id_issued_at' => time(),
        ], 201));
    }

    private static function page(string $title, string $msg, int $status = 400): Response
    {
        return Response::html(View::render('oauth/message', ['title' => $title, 'msg' => $msg], 'layout/plain'), $status);
    }

    public static function authorize(Request $req): Response
    {
        $q = $req->method === 'POST' ? ($req->postData + $req->query) : $req->query;
        $clientId = (string)($q['client_id'] ?? '');
        $client = $clientId !== '' ? OAuthService::client($clientId) : null;
        $redirect = (string)($q['redirect_uri'] ?? '');
        if (!$client) return self::page(t('oauth.error'), t('oauth.bad_client'));
        if ($redirect === '' && count($client['redirect_uris']) === 1) $redirect = $client['redirect_uris'][0];
        if (!in_array($redirect, $client['redirect_uris'], true)) return self::page(t('oauth.error'), t('oauth.bad_redirect'));

        // Reject non-scalar state (e.g. ?state[]=x) – casting arrays to string fatals on PHP 8+.
        $state = null;
        if (isset($q['state']) && is_scalar($q['state'])) {
            $state = (string)$q['state'];
            $q['state'] = $state;
        } else {
            unset($q['state']);
        }
        $back = static function (array $params) use ($redirect, $state): Response {
            if ($state !== null) $params['state'] = $state;
            $params['iss'] = OAuthService::issuer();
            $sep = str_contains($redirect, '?') ? '&' : '?';
            return Response::redirect($redirect . $sep . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
        };

        if (($q['response_type'] ?? '') !== 'code') return $back(['error' => 'unsupported_response_type']);
        $challenge = (string)($q['code_challenge'] ?? '');
        if (($q['code_challenge_method'] ?? '') !== 'S256' || !preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $challenge)) {
            return $back(['error' => 'invalid_request', 'error_description' => 'PKCE with code_challenge_method=S256 is required']);
        }
        $resource = isset($q['resource']) ? (string)$q['resource'] : null;
        if ($resource !== null && rtrim($resource, '/') !== OAuthService::resource()) {
            return $back(['error' => 'invalid_target', 'error_description' => 'Unknown resource']);
        }

        $uid = Session::userId();
        if (!$uid) {
            Session::set('login_next', Config::basePath() . $req->path . '?' . http_build_query($req->query));
            return Response::redirect(url('admin/login'));
        }
        $user = Db::one('SELECT id, email, active, lang FROM amcp_users WHERE id = ?', [$uid]);
        if (!$user || !(int)$user['active']) { Session::destroy(); return Response::redirect(url('admin/login')); }
        I18n::init(($user['lang'] ?? '') === 'de' ? 'de' : 'en');

        if ($req->method === 'POST') {
            if (!Csrf::check($req)) return self::page(t('oauth.error'), t('common.csrf'), 403);
            if (($req->post('decision') ?? '') !== 'allow') {
                Logger::log(['kind' => 'auth', 'user_id' => $uid, 'method' => 'oauth/deny', 'status' => 200, 'detail' => $clientId]);
                return $back(['error' => 'access_denied']);
            }
            $code = OAuthService::createCode((int)$uid, $clientId, $redirect, $challenge, $resource);
            Logger::log(['kind' => 'auth', 'user_id' => $uid, 'method' => 'oauth/allow', 'status' => 200, 'detail' => $clientId]);
            return $back(['code' => $code]);
        }

        $host = parse_url($redirect, PHP_URL_HOST) ?: (parse_url($redirect, PHP_URL_SCHEME) . '://');
        // Consent form only echoes scalar OAuth params as hidden fields.
        $params = [];
        foreach (['client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'state', 'resource', 'scope'] as $k) {
            if (isset($q[$k]) && is_scalar($q[$k])) $params[$k] = (string)$q[$k];
        }
        return Response::html(View::render('oauth/consent', [
            'client' => $client, 'redirectHost' => $host, 'user' => $user, 'params' => $params,
        ], 'layout/plain'));
    }

    public static function token(Request $req): Response
    {
        [$ok, $retry] = RateLimiter::hit('tok:' . Util::clientIp(), 120, 60);
        if (!$ok) return self::oauthError('invalid_request', 'Too many requests', 429);
        $p = $req->postData;
        if (!$p && str_contains((string)$req->header('content-type'), 'json')) $p = (array)$req->json();
        $grant = (string)($p['grant_type'] ?? '');
        $clientId = (string)($p['client_id'] ?? '');
        if ($clientId === '' || !OAuthService::client($clientId)) return self::oauthError('invalid_client', 'Unknown client_id', 401);

        if ($grant === 'authorization_code') {
            $r = OAuthService::exchangeCode((string)($p['code'] ?? ''), $clientId, (string)($p['redirect_uri'] ?? ''), (string)($p['code_verifier'] ?? ''));
        } elseif ($grant === 'refresh_token') {
            $r = OAuthService::refresh((string)($p['refresh_token'] ?? ''), $clientId);
        } else {
            return self::oauthError('unsupported_grant_type', 'Use authorization_code or refresh_token');
        }
        if (isset($r['error'])) {
            Logger::log(['kind' => 'auth', 'method' => 'oauth/token', 'status' => 400, 'error' => $r['desc'], 'detail' => $clientId]);
            return self::oauthError($r['error'], $r['desc']);
        }
        Logger::log(['kind' => 'auth', 'method' => 'oauth/token:' . $grant, 'status' => 200, 'detail' => $clientId]);
        return self::cors(Response::json($r['tokens'], 200, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']));
    }

    public static function revoke(Request $req): Response
    {
        $tok = (string)($req->post('token') ?? '');
        if ($tok !== '') OAuthService::revokeToken($tok);
        return self::cors(Response::empty(200));
    }
}
