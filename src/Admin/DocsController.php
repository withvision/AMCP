<?php
declare(strict_types=1);
namespace AudistoMcp\Admin;

use AudistoMcp\Core\{Config, I18n, Request, Response, Settings};

final class DocsController extends Base
{
    public static function guide(Request $req): Response
    {
        $user = self::auth($req);
        if ($user instanceof Response) return $user;

        $lang = I18n::lang();
        $file = Config::root() . '/lang/docs_' . $lang . '.php';
        if (!is_file($file)) $file = Config::root() . '/lang/docs_en.php';
        /** @var array $doc */
        $doc = require $file;

        // Optional sections (e.g. crawl compare) only when the matching setting is on
        if (!empty($doc['sections']) && is_array($doc['sections'])) {
            $doc['sections'] = array_values(array_filter(
                $doc['sections'],
                static fn(array $sec): bool => empty($sec['requires']) || Settings::bool((string)$sec['requires'])
            ));
        }

        return Response::html(self::page('admin/docs', ['doc' => $doc], $user, 'docs'));
    }
}
