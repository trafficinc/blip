<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

[$script, $app, $entry, $uri, $method] = $argv;
if (!in_array($entry, ['index.php', 'post.php'], true)) exit(1);
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$_SERVER['REQUEST_METHOD'] = $method;
$_SERVER['REQUEST_URI'] = $uri;
$_GET = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
require $app . '/bootstrap.php';
// Rendering tests fail on unexpected PHP warnings, rather than only logging them.
set_error_handler(static function (int $errno, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $errno, $file, $line);
});
restore_exception_handler();
http_response_code(200);
ob_start();
require $app . '/' . $entry;
$html = ob_get_clean();
echo json_encode(['status' => http_response_code(), 'html' => $html], JSON_THROW_ON_ERROR);
