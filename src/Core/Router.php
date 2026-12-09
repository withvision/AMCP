<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

final class Router
{
    /** @var array<int,array{0:string,1:string,2:callable}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void { $this->routes[] = [$method, $pattern, $handler]; }
    public function get(string $p, callable $h): void { $this->add('GET', $p, $h); }
    public function post(string $p, callable $h): void { $this->add('POST', $p, $h); }
    public function any(string $p, callable $h): void { $this->add('*', $p, $h); }

    public function dispatch(Request $req): Response
    {
        $allowed = [];
        foreach ($this->routes as [$m, $pat, $h]) {
            $re = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pat) . '$#';
            if (!preg_match($re, $req->path, $mm)) continue;
            if ($m !== '*' && $m !== $req->method) { $allowed[] = $m; continue; }
            foreach ($mm as $k => $v) if (is_string($k)) $req->attrs[$k] = $v;
            return $h($req);
        }
        if ($allowed) return Response::text('Method Not Allowed', 405);
        return Response::text('Not Found', 404);
    }
}
