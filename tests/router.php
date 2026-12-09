<?php
// Router script for `php -S` (development / tests only; Apache uses .htaccess).
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$f = __DIR__ . '/..' . $path;
if ($path !== '/' && is_file($f) && !str_ends_with($path, '.php')) return false;
if ($path === '/setup.php') { require __DIR__ . '/../setup.php'; return true; }
require __DIR__ . '/../index.php';
