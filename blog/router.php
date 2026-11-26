<?php

// Development router for: php -S 127.0.0.1:8000 -t blog blog/router.php
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path === '/' || $path === '/index.php') {
    require __DIR__ . '/index.php';
    return;
}

if ($path === '/post.php' || (is_string($path) && preg_match('~^/article/[^/]+$~', $path))) {
    require __DIR__ . '/post.php';
    return;
}

// Serve public assets, keeping application files out of the dev server's routes.
if (is_string($path) && preg_match('~^/(?:assets|images)/.+\.(?:css|js|png|jpe?g|gif|svg|webp|ico|woff2?|ttf)$~i', $path)) {
    $file = realpath(__DIR__ . rawurldecode($path));
    $public_directory = __DIR__ . (str_starts_with($path, '/assets/') ? '/assets/' : '/images/');
    if ($file !== false && str_starts_with($file, $public_directory) && is_file($file)) {
        return false;
    }
}

http_response_code(404);
echo 'Not found';
