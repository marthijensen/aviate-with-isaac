<?php

declare(strict_types=1);

// Serve only these explicitly public static files through the built-in server.
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($uri, PHP_URL_PATH);
if (PHP_SAPI === 'cli-server' && in_array($method, ['GET', 'HEAD'], true)
    && in_array($path, ['/login.css', '/account.css'], true)
    && is_file(__DIR__ . $path)) {
    return false;
}

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/src/Auth.php';

// Authorize before any existing application route is dispatched.
if (!Auth::handleRequest($method, $uri)) {
    app_router()->dispatch($method, $uri);
}
