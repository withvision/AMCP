<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

final class Request
{
    public string $method;
    public string $path;       // path relative to base path, always starts with "/"
    public array $query;
    public array $postData;
    private ?string $raw = null;
    private array $headers = [];
    public array $attrs = [];  // routing params, auth principal, ...

    public function __construct(?array $server = null, ?array $get = null, ?array $post = null, ?string $raw = null)
    {
        $s = $server ?? $_SERVER;
        $this->method = strtoupper((string)($s['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string)parse_url((string)($s['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $base = Config::basePath();
        if ($base !== '' && str_starts_with($uri, $base)) $uri = substr($uri, strlen($base));
        $this->path = '/' . trim(rawurldecode($uri), '/');
        if ($this->path === '/index.php') $this->path = '/';
        $this->query = $get ?? $_GET;
        $this->postData = $post ?? $_POST;
        $this->raw = $raw;
        foreach ($s as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) $this->headers[strtolower(str_replace('_', '-', substr($k, 5)))] = (string)$v;
        }
        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $k => $h) if (isset($s[$k])) $this->headers[$h] = (string)$s[$k];
        // Authorization may arrive under different keys depending on the SAPI / .htaccess.
        foreach (['REDIRECT_HTTP_AUTHORIZATION'] as $k) if (!isset($this->headers['authorization']) && !empty($s[$k])) $this->headers['authorization'] = (string)$s[$k];
        if (!isset($this->headers['authorization']) && function_exists('getallheaders') && $raw === null && $server === null) {
            foreach (getallheaders() as $k => $v) if (strtolower($k) === 'authorization') $this->headers['authorization'] = (string)$v;
        }
    }

    public function header(string $name): ?string { return $this->headers[strtolower($name)] ?? null; }
    public function body(): string { return $this->raw ??= (string)file_get_contents('php://input'); }
    public function json(): mixed { return json_decode($this->body(), true, 64); }
    public function get(string $k, mixed $d = null): mixed { return $this->query[$k] ?? $d; }
    public function post(string $k, mixed $d = null): mixed { return $this->postData[$k] ?? $d; }
    public function input(string $k, mixed $d = null): mixed { return $this->postData[$k] ?? $this->query[$k] ?? $d; }
    public function isHtmx(): bool { return $this->header('hx-request') === 'true'; }
    public function bearer(): ?string
    {
        $h = $this->header('authorization');
        if ($h && preg_match('/^Bearer\s+(\S+)$/i', $h, $m)) return $m[1];
        return null;
    }
}
