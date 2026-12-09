<?php
declare(strict_types=1);
namespace AudistoMcp\Admin;

use AudistoMcp\Audisto\{AudistoException, Client, Credentials, Shaper, Tools};
use AudistoMcp\Core\{Request, Response, Settings, Util, View};

final class ToolsController extends Base
{
    public static function playground(Request $req): Response
    {
        $user = self::auth($req);
        if ($user instanceof Response) return $user;
        $defs = [];
        foreach (Tools::all() as $name => $d) $defs[$name] = ['title' => $d['title'], 'description' => $d['description'], 'schema' => Tools::inputSchema($d)];
        return Response::html(self::page('admin/playground', [
            'defs' => $defs,
            'defaultCrawlId' => self::latestFinishedCrawlId($user),
        ], $user, 'playground'));
    }

    /** Newest finished crawl id for playground defaults, or null if unknown / not connected. */
    private static function latestFinishedCrawlId(array $user): ?int
    {
        $cred = Credentials::resolve($user);
        if ($cred['user'] === null || $cred['pass'] === null) return null;
        try {
            $res = (new Client($cred['user'], $cred['pass']))->get('/2.0/crawls', [
                'chunk' => 0,
                'chunksize' => 50,
            ], 60);
            $items = $res['data']['items'] ?? (is_array($res['data'] ?? null) ? $res['data'] : []);
            if (!is_array($items)) return null;
            $fallback = null;
            foreach ($items as $c) {
                if (!is_array($c) || !isset($c['id'])) continue;
                $id = (int)$c['id'];
                if ($id <= 0) continue;
                if ($fallback === null) $fallback = $id;
                $st = $c['status'] ?? null;
                $sid = is_array($st) ? (int)($st['id'] ?? 0) : 0;
                $sval = is_array($st) ? strtolower((string)($st['value'] ?? '')) : (is_string($st) ? strtolower($st) : '');
                // Audisto: status id 2 = Finished (also accept wording variants).
                if ($sid === 2 || str_contains($sval, 'finish') || str_contains($sval, 'complete')) {
                    return $id;
                }
            }
            return $fallback;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function run(Request $req): Response
    {
        $user = self::auth($req);
        if ($user instanceof Response) return $user;
        $name = (string)$req->post('tool');
        $args = json_decode((string)$req->post('args', '{}') ?: '{}', true);
        $out = ['error' => null];
        if (!is_array($args)) {
            $out['error'] = t('playground.bad_json');
        } else {
            try {
                $defs = Tools::all();
                if (!isset($defs[$name])) throw new \InvalidArgumentException('Unknown tool');
                $client = null;
                if (empty($defs[$name]['static'])) {
                    $cred = Credentials::resolve($user);
                    if ($cred['user'] === null || $cred['pass'] === null) {
                        throw new \InvalidArgumentException(
                            Credentials::sharedEnabled() ? t('connection.not_configured_shared') : t('connection.not_configured')
                        );
                    }
                    $client = new Client($cred['user'], $cred['pass']);
                }
                $t0 = microtime(true);
                $r = Tools::run($name, $args, $client);
                $max = max(1000, Settings::int('max_output_chars'));
                $ms = (int)($r['meta']['string_limit'] ?? Settings::int('max_string_chars'));
                $toon = Shaper::shape($r['data'], 'toon', $max, $ms, ['warnings' => $r['warnings']]);
                $json = Shaper::shape($r['data'], 'json', $max, $ms, ['warnings' => $r['warnings']]);
                // compact JSON for a fair size comparison
                $compact = json_encode($toon['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
                $out += [
                    'toon' => $toon['text'], 'json' => $json['text'], 'warnings' => $toon['warnings'],
                    'toon_chars' => mb_strlen($toon['text']), 'json_chars' => mb_strlen($json['text']), 'json_compact_chars' => mb_strlen((string)$compact),
                    'toon_tokens' => Util::tokensEst($toon['text']), 'json_tokens' => Util::tokensEst($json['text']), 'json_compact_tokens' => Util::tokensEst((string)$compact),
                    'meta' => $r['meta'], 'ms' => (int)((microtime(true) - $t0) * 1000),
                ];
            } catch (\InvalidArgumentException|AudistoException $e) {
                $out['error'] = $e->getMessage() . ($e instanceof AudistoException && $e->hint ? ' — ' . $e->hint : '');
            } catch (\Throwable $e) {
                $out['error'] = 'Error: ' . $e->getMessage();
            }
        }
        return Response::html(View::partial('admin/_playground_result', ['out' => $out]));
    }
}
