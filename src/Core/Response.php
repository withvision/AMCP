<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

final class Response
{
    public function __construct(public int $status = 200, public string $body = '', public array $headers = []) {}

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        return new self($status, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR), ['Content-Type' => 'application/json'] + $headers);
    }
    public static function html(string $html, int $status = 200): self { return new self($status, $html, ['Content-Type' => 'text/html; charset=utf-8']); }
    public static function text(string $t, int $status = 200): self { return new self($status, $t, ['Content-Type' => 'text/plain; charset=utf-8']); }
    public static function redirect(string $url, int $status = 302): self { return new self($status, '', ['Location' => $url]); }
    public static function empty(int $status = 204, array $headers = []): self { return new self($status, '', $headers); }

    public function send(): void
    {
        http_response_code($this->status);
        // Dynamic content must never be cached by a fronting proxy (nginx/Varnish/CDN).
        // Admin/OAuth/MCP must stay out of search indexes even if a crawler finds a URL.
        $h = [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            // Block framing (OAuth consent / admin session) – CSP for modern browsers, XFO as fallback.
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "frame-ancestors 'none'",
        ] + $this->headers;
        foreach ($h as $k => $v) header($k . ': ' . $v);
        echo $this->body;
    }
}
