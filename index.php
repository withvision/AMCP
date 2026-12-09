<?php
declare(strict_types=1);

/**
 * Audisto MCP Server – front door for MCP, OAuth and the admin UI.
 *
 * Independent community tool by Simon Pokorny (DLx-Media.com / github.com/withvision/AMCP).
 * MIT licensed. "Audisto" belongs to Audisto GmbH – this is just the bridge.
 */
require __DIR__ . '/src/autoload.php';
require __DIR__ . '/src/helpers.php';

use AudistoMcp\Admin\{AccessController, AdminController, AuthController, DashboardController, DocsController, ToolsController};
use AudistoMcp\Auth\{Authenticator, OAuthController, OAuthService};
use AudistoMcp\Core\{Config, Db, I18n, Request, Response, Router, Settings};
use AudistoMcp\Mcp\Server;

if (!Config::exists()) {
    // Not installed yet: go to the installer.
    $dir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'), '/\\');
    header('Location: ' . $dir . '/setup.php');
    exit;
}

error_reporting(E_ALL);
ini_set('display_errors', Config::debug() ? '1' : '0');
ini_set('log_errors', '1');
set_exception_handler(static function (Throwable $e): void {
    error_log('[audisto-mcp] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); }
    echo Config::debug() ? $e : 'Internal Server Error';
});

$req = new Request();
try {
    I18n::init(Settings::get('default_lang'));
} catch (Throwable) {
    I18n::init('en');
}

$router = new Router();

// --- MCP endpoint -------------------------------------------------------------------------
$router->any('/mcp', static function (Request $req): Response {
    if ($req->method === 'OPTIONS') return Response::empty(204, ['Access-Control-Allow-Origin' => '*', 'Access-Control-Allow-Headers' => 'Authorization, Content-Type, Mcp-Protocol-Version, Mcp-Session-Id', 'Access-Control-Allow-Methods' => 'POST, OPTIONS']);
    $p = Authenticator::principal($req);
    if (!$p) {
        $meta = OAuthService::issuer() . '/.well-known/oauth-protected-resource';
        return Response::json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32001, 'message' => 'Unauthorized']], 401, [
            'WWW-Authenticate' => 'Bearer realm="audisto-mcp", resource_metadata="' . $meta . '"',
            'Access-Control-Allow-Origin' => '*', 'Access-Control-Expose-Headers' => 'WWW-Authenticate',
        ]);
    }
    $r = Server::handle($req, $p);
    $r->headers += ['Access-Control-Allow-Origin' => '*'];
    return $r;
});

// --- OAuth 2.1 / discovery ----------------------------------------------------------------
foreach (['/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource/mcp'] as $p) {
    $router->get($p, [OAuthController::class, 'protectedResource']);
    $router->add('OPTIONS', $p, [OAuthController::class, 'preflight']);
}
foreach (['/.well-known/oauth-authorization-server', '/.well-known/openid-configuration', '/.well-known/oauth-authorization-server/mcp'] as $p) {
    $router->get($p, [OAuthController::class, 'serverMetadata']);
    $router->add('OPTIONS', $p, [OAuthController::class, 'preflight']);
}
foreach (['/oauth/register', '/oauth/token', '/oauth/revoke'] as $p) $router->add('OPTIONS', $p, [OAuthController::class, 'preflight']);
$router->post('/oauth/register', [OAuthController::class, 'register']);
$router->any('/oauth/authorize', [OAuthController::class, 'authorize']);
$router->post('/oauth/token', [OAuthController::class, 'token']);
$router->post('/oauth/revoke', [OAuthController::class, 'revoke']);

// --- Admin --------------------------------------------------------------------------------
$router->get('/', static fn() => Response::redirect(url('admin')));
$router->get('/admin', [DashboardController::class, 'index']);
$router->post('/admin', [DashboardController::class, 'index']);
$router->any('/admin/login', [AuthController::class, 'login']);
$router->post('/admin/logout', [AuthController::class, 'logout']);
$router->any('/admin/profile', [AuthController::class, 'profile']);
$router->post('/admin/lang', [AuthController::class, 'lang']);
$router->get('/admin/stats.json', [DashboardController::class, 'statsJson']);
$router->any('/admin/connection', [AccessController::class, 'connection']);
$router->post('/admin/connection/test', [AccessController::class, 'connectionTest']);
$router->any('/admin/access', [AccessController::class, 'access']);
$router->get('/admin/logs', [DashboardController::class, 'logs']);
$router->get('/admin/logs/export.csv', [DashboardController::class, 'logsExport']);
$router->get('/admin/playground', [ToolsController::class, 'playground']);
$router->post('/admin/playground/run', [ToolsController::class, 'run']);
$router->get('/admin/docs', [DocsController::class, 'guide']);
$router->any('/admin/settings', [AdminController::class, 'settings']);
$router->any('/admin/users', [AdminController::class, 'users']);
$router->get('/admin/audit', [AdminController::class, 'audit']);
$router->any('/admin/system', [AdminController::class, 'system']);
$router->any('/admin/invite/{token}', [AuthController::class, 'invite']);

$res = $router->dispatch($req);
$res->send();
