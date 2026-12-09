<?php
declare(strict_types=1);
namespace AudistoMcp\Admin;

use AudistoMcp\Audisto\Credentials;
use AudistoMcp\Core\{Db, Logger, Request, Response, View};

final class DashboardController extends Base
{
    public static function index(Request $req): Response
    {
        $user = self::auth($req);
        if ($user instanceof Response) return $user;
        if ($req->method === 'POST' && (string)$req->post('action') === 'dismiss_docs_teaser') {
            Db::exec('UPDATE amcp_users SET hide_docs_teaser = 1 WHERE id = ?', [(int)$user['id']]);
            return self::redirect('admin');
        }
        $scope = self::logScope($user);
        $since = gmdate('Y-m-d H:i:s', time() - 86400);
        $stats = [
            'calls24' => (int)Db::val("SELECT COUNT(*) FROM amcp_request_log WHERE kind='mcp' AND method='tools/call' AND created_at > ?{$scope['sql']}", array_merge([$since], $scope['params'])),
            'errors24' => (int)Db::val("SELECT COUNT(*) FROM amcp_request_log WHERE kind IN ('mcp','audisto') AND status >= 400 AND created_at > ?{$scope['sql']}", array_merge([$since], $scope['params'])),
            'queue24' => (int)Db::val("SELECT COUNT(*) FROM amcp_request_log WHERE kind IN ('mcp','audisto') AND status IN (429,503,504) AND created_at > ?{$scope['sql']}", array_merge([$since], $scope['params'])),
            'avg_ms' => (int)Db::val("SELECT AVG(duration_ms) FROM amcp_request_log WHERE kind='mcp' AND method='tools/call' AND created_at > ?{$scope['sql']}", array_merge([$since], $scope['params'])),
            'tokens24' => (int)Db::val("SELECT COALESCE(SUM(tokens_est),0) FROM amcp_request_log WHERE kind='mcp' AND created_at > ?{$scope['sql']}", array_merge([$since], $scope['params'])),
            'tokens' => (int)Db::val(
                'SELECT COUNT(*) FROM amcp_tokens WHERE revoked_at IS NULL AND (expires_at IS NULL OR expires_at > ?)'
                . ($scope['own'] ? ' AND user_id = ?' : ''),
                $scope['own'] ? [gmdate('Y-m-d H:i:s'), (int)$user['id']] : [gmdate('Y-m-d H:i:s')]
            ),
            'grants' => (int)Db::val(
                'SELECT COUNT(*) FROM amcp_oauth_grants g
                 WHERE g.revoked_at IS NULL
                   AND EXISTS (SELECT 1 FROM amcp_oauth_tokens t WHERE t.grant_id = g.id)'
                . ($scope['own'] ? ' AND user_id = ?' : ''),
                $scope['own'] ? [(int)$user['id']] : []
            ),
        ];
        $recentErrors = Db::all(
            "SELECT created_at, kind, tool, status, error FROM amcp_request_log WHERE status >= 400{$scope['sql']} ORDER BY id DESC LIMIT 8",
            $scope['params']
        );
        return Response::html(self::page('admin/dashboard', [
            'stats' => $stats,
            'recentErrors' => $recentErrors,
            'configured' => Credentials::isConfigured($user),
            'statsScopeOwn' => $scope['own'],
        ], $user, 'dashboard'));
    }

    /** JSON for the ChartJS widgets. */
    public static function statsJson(Request $req): Response
    {
        $user = self::auth($req);
        if ($user instanceof Response) return $user;
        $scope = self::logScope($user);
        $days = max(1, min(90, (int)$req->get('days', 14)));
        $from = gmdate('Y-m-d 00:00:00', time() - ($days - 1) * 86400);
        $daily = Db::all(
            "SELECT DATE(created_at) d, COUNT(*) calls, SUM(status >= 400) errors, COALESCE(SUM(tokens_est),0) tokens
             FROM amcp_request_log WHERE kind='mcp' AND method='tools/call' AND created_at >= ?{$scope['sql']}
             GROUP BY DATE(created_at)",
            array_merge([$from], $scope['params'])
        );
        $map = [];
        foreach ($daily as $r) $map[$r['d']] = $r;
        $labels = $calls = $errors = $tokens = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = gmdate('Y-m-d', time() - $i * 86400);
            $labels[] = $d;
            $calls[] = (int)($map[$d]['calls'] ?? 0);
            $errors[] = (int)($map[$d]['errors'] ?? 0);
            $tokens[] = (int)($map[$d]['tokens'] ?? 0);
        }
        $tools = Db::all(
            "SELECT tool, COUNT(*) n, AVG(duration_ms) ms FROM amcp_request_log
             WHERE kind='mcp' AND method='tools/call' AND tool IS NOT NULL AND created_at >= ?{$scope['sql']}
             GROUP BY tool ORDER BY n DESC LIMIT 12",
            array_merge([$from], $scope['params'])
        );
        $fmt = Db::all(
            "SELECT format, COUNT(*) n, COALESCE(AVG(NULLIF(tokens_est,0)),0) avg_tokens FROM amcp_request_log
             WHERE kind='mcp' AND method='tools/call' AND format IS NOT NULL AND created_at >= ?{$scope['sql']}
             GROUP BY format",
            array_merge([$from], $scope['params'])
        );
        return Response::json([
            'labels' => $labels, 'calls' => $calls, 'errors' => $errors, 'tokens' => $tokens,
            'tools' => array_map(fn($t) => ['tool' => $t['tool'], 'n' => (int)$t['n'], 'ms' => (int)$t['ms']], $tools),
            'formats' => array_map(fn($f) => ['format' => $f['format'], 'n' => (int)$f['n'], 'avg_tokens' => (int)$f['avg_tokens']], $fmt),
        ]);
    }

    public static function logs(Request $req): Response
    {
        $user = self::auth($req);
        if ($user instanceof Response) return $user;
        $kind = (string)$req->get('kind', '');
        $status = (string)$req->get('status', '');
        $tool = trim((string)$req->get('tool', ''));
        $page = max(0, (int)$req->get('page', 0));
        $per = 50;
        $w = ['1=1']; $p = [];
        if (in_array($kind, ['mcp', 'audisto', 'auth'], true)) { $w[] = 'l.kind = ?'; $p[] = $kind; }
        if ($status === 'error') $w[] = 'l.status >= 400';
        if ($status === 'ok') $w[] = 'l.status > 0 AND l.status < 400';
        if ($tool !== '') { $w[] = 'l.tool = ?'; $p[] = $tool; }
        if (!Credentials::seesAllStats($user)) {
            $w[] = 'l.user_id = ?';
            $p[] = $user['id'];
        }
        $where = implode(' AND ', $w);
        Logger::ensureSchema();
        $total = (int)Db::val("SELECT COUNT(*) FROM amcp_request_log l WHERE $where", $p);
        $rows = Db::all(
            "SELECT l.*, u.email AS user_email, u.display_name AS user_display_name,
                    t.name AS token_name, t.prefix AS token_prefix,
                    c.client_id AS oauth_client_id, c.client_name AS oauth_client_name
             FROM amcp_request_log l
             LEFT JOIN amcp_users u ON u.id = l.user_id
             LEFT JOIN amcp_tokens t ON t.id = l.token_id
             LEFT JOIN amcp_oauth_grants g ON g.id = l.grant_id
             LEFT JOIN amcp_oauth_clients c ON c.client_id = g.client_id
             WHERE $where
             ORDER BY l.id DESC LIMIT $per OFFSET " . ($page * $per),
            $p
        );
        $vars = ['rows' => $rows, 'total' => $total, 'page' => $page, 'per' => $per, 'kind' => $kind, 'status' => $status, 'tool' => $tool];
        if ($req->isHtmx()) return Response::html(View::partial('admin/_logs_table', $vars));
        return Response::html(self::page('admin/logs', $vars, $user, 'logs'));
    }

    public static function logsExport(Request $req): Response
    {
        $user = self::auth($req);
        if ($user instanceof Response) return $user;
        $kind = (string)$req->get('kind', '');
        $status = (string)$req->get('status', '');
        $tool = trim((string)$req->get('tool', ''));
        $w = ['1=1']; $p = [];
        if (in_array($kind, ['mcp', 'audisto', 'auth'], true)) { $w[] = 'l.kind = ?'; $p[] = $kind; }
        if ($status === 'error') $w[] = 'l.status >= 400';
        if ($status === 'ok') $w[] = 'l.status > 0 AND l.status < 400';
        if ($tool !== '') { $w[] = 'l.tool = ?'; $p[] = $tool; }
        if (!Credentials::seesAllStats($user)) {
            $w[] = 'l.user_id = ?';
            $p[] = $user['id'];
        }
        $where = implode(' AND ', $w);
        Logger::ensureSchema();
        $rows = Db::all(
            "SELECT l.created_at, l.kind, l.method, l.tool, l.status, l.duration_ms, l.tokens_est, l.format, l.error,
                    u.email AS user_email, t.name AS token_name, c.client_name AS oauth_client_name
             FROM amcp_request_log l
             LEFT JOIN amcp_users u ON u.id = l.user_id
             LEFT JOIN amcp_tokens t ON t.id = l.token_id
             LEFT JOIN amcp_oauth_grants g ON g.id = l.grant_id
             LEFT JOIN amcp_oauth_clients c ON c.client_id = g.client_id
             WHERE $where
             ORDER BY l.id DESC LIMIT 5000",
            $p
        );
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['created_at', 'kind', 'user', 'method', 'tool', 'status', 'duration_ms', 'tokens_est', 'format', 'error', 'token', 'oauth_client']);
        foreach ($rows as $r) {
            fputcsv($out, [
                $r['created_at'], $r['kind'], $r['user_email'] ?? '', $r['method'] ?? '', $r['tool'] ?? '',
                $r['status'], $r['duration_ms'], $r['tokens_est'], $r['format'] ?? '', $r['error'] ?? '',
                $r['token_name'] ?? '', $r['oauth_client_name'] ?? '',
            ]);
        }
        rewind($out);
        $csv = stream_get_contents($out) ?: '';
        fclose($out);
        return new Response(200, $csv, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="amcp-request-log.csv"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * SQL fragment + params to restrict request_log rows to the current user when needed.
     * Prefix with AND when appending to an existing WHERE.
     *
     * @return array{own:bool,sql:string,params:list<mixed>}
     */
    private static function logScope(array $user): array
    {
        if (Credentials::seesAllStats($user)) {
            return ['own' => false, 'sql' => '', 'params' => []];
        }
        return ['own' => true, 'sql' => ' AND user_id = ?', 'params' => [(int)$user['id']]];
    }
}
