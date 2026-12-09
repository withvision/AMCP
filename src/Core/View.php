<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

final class View
{
    /** Render views/<tpl>.php inside an optional layout (views/layout/<layout>.php). */
    public static function render(string $tpl, array $vars = [], ?string $layout = 'layout/app'): string
    {
        $content = self::capture($tpl, $vars);
        if ($layout === null) return $content;
        return self::capture($layout, $vars + ['content' => $content]);
    }

    /** Render only the template (for HTMX partials). */
    public static function partial(string $tpl, array $vars = []): string { return self::capture($tpl, $vars); }

    private static function capture(string $tpl, array $vars): string
    {
        $file = Config::root() . '/views/' . $tpl . '.php';
        if (!is_file($file)) throw new \RuntimeException('View not found: ' . $tpl);
        extract($vars, EXTR_SKIP);
        ob_start();
        try { include $file; } catch (\Throwable $e) { ob_end_clean(); throw $e; }
        return (string)ob_get_clean();
    }
}
