<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function http_request(string $url): array
{
    $context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 5]]);
    $stream = @fopen($url, 'r', false, $context);
    check(is_resource($stream), 'HTTP request failed: ' . $url);
    try {
        $headers = stream_get_meta_data($stream)['wrapper_data'];
        $body = stream_get_contents($stream);
    } finally {
        fclose($stream);
    }
    preg_match('/^HTTP\/\S+ ([0-9]{3})/', $headers[0], $status);
    $result = ['status' => (int) ($status[1] ?? 0), 'body' => $body, 'headers' => []];
    foreach (array_slice($headers, 1) as $header) {
        if (!str_contains($header, ':')) continue;
        [$key, $value] = explode(':', $header, 2);
        $result['headers'][strtolower($key)] = trim($value);
    }
    return $result;
}

$web = $temporary . '/web';
copy_test_app($web);
mkdir($web . '/assets');
file_put_contents($web . '/assets/test.css', 'body { color: black; }');
file_put_contents($web . '/logs/error.css', 'PRIVATE log content');
file_put_contents($web . '/src/DuplicateFixture.php', '<?php function blip_fixture_duplicate() {}');
file_put_contents($web . '/src/ParseFixture.php', '<?php this is invalid PHP;');
$special_slug = "quotes' & café?key=value#end";
write_post($web . '/posts', 'routing.txt', array_replace($metadata, ['title' => 'Routing fixture', 'slug' => $special_slug]));

// Error injection exists only in the disposable application copy.
rename($web . '/index.php', $web . '/listing.php');
file_put_contents($web . '/index.php', <<<'PHP'
<?php
require __DIR__ . '/bootstrap.php';
if (!isset($_GET['fixture'])) {
    require __DIR__ . '/listing.php';
    return;
}
$mode = $_GET['fixture'];
if (in_array($mode, ['exception', 'partial', 'nested'], true)) {
    if ($mode !== 'exception') {
        http_response_code(202);
        header('Content-Type: application/json');
        echo 'PRIVATE partial output';
    }
    if ($mode === 'nested') { ob_start(); echo 'PRIVATE nested output'; }
    throw new RuntimeException('PRIVATE exception fixture');
}
if ($mode === 'type-error') strlen([]);
if ($mode === 'user-error') trigger_error('PRIVATE user error', E_USER_ERROR);
if ($mode === 'fatal') {
    function blip_fixture_duplicate() {}
    require __DIR__ . '/src/DuplicateFixture.php';
}
if ($mode === 'parse') require __DIR__ . '/src/ParseFixture.php';
if ($mode === 'external') putenv('BLIP_LOG_FILE=' . __DIR__ . '/../external.log');
if ($mode === 'fallback' || $mode === 'fallback-warning') {
    putenv('BLIP_LOG_FILE=' . __DIR__ . '/logs/missing/error.log');
    if ($mode === 'fallback') throw new RuntimeException('PRIVATE fallback exception');
}
if ($mode === 'warning-404') http_response_code(404);
if ($mode === 'suppressed') {
    @trigger_error('PRIVATE suppressed fixture', E_USER_WARNING);
} elseif ($mode === 'filtered') {
    error_reporting(E_ERROR);
    trigger_error('PRIVATE filtered fixture', E_USER_WARNING);
} else {
    $level = $mode === 'notice' ? E_USER_NOTICE : ($mode === 'deprecation' ? E_USER_DEPRECATED : E_USER_WARNING);
    trigger_error('PRIVATE ' . $mode . ' fixture', $level);
}
echo 'continued';
PHP);

$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $message);
check(is_resource($socket), 'Could not reserve a local port: ' . $message);
$address = stream_socket_get_name($socket, false);
fclose($socket);
$base = 'http://' . $address;
$server_log = $temporary . '/server.log';
$environment = array_replace(getenv(), ['BLIP_SITE_URL' => $base . '/', 'BLIP_LOG_FILE' => $web . '/logs/error.log']);
$server = proc_open([PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=1', '-S', $address, '-t', $web, $web . '/router.php'],
    [['pipe', 'r'], ['file', $server_log, 'a'], ['file', $server_log, 'a']], $pipes, $temporary, $environment);
check(is_resource($server), 'Could not start the local server');
fclose($pipes[0]);

try {
    $ready = false;
    for ($i = 0; $i < 60; $i++) {
        $connection = @stream_socket_client('tcp://' . $address, $errno, $message, 0.1);
        if (is_resource($connection)) {
            fclose($connection);
            $ready = true;
            break;
        }
        if (!proc_get_status($server)['running']) break;
        usleep(50000);
    }
    check($ready, 'Local server failed to start: ' . file_get_contents($server_log));

    foreach ([
        ['/', 200, 'My Sample Post One'],
        ['/?pg=2', 200, 'My Sample Post Three'],
        ['/?pg=0', 404, 'Page not found'],
        ['/?pg[]=1', 404, 'Page not found'],
        ['/post.php?id=my-sample-post-one', 200, 'My Sample Post One'],
        ['/article/my-sample-post-one?tracking=yes&id=wrong', 200, 'My Sample Post One'],
        ['/article/' . rawurlencode($special_slug) . '?id=wrong', 200, 'Routing fixture'],
        ['/article/missing', 404, 'Post not found'],
        ['/post.php', 404, 'Post not found'],
        ['/assets/test.css', 200, 'body { color: black; }'],
    ] as [$path, $status, $text]) {
        test('HTTP ' . $path, static function () use ($base, $path, $status, $text): void {
            $response = http_request($base . $path);
            check($response['status'] === $status && str_contains($response['body'], $text));
        });
    }
    foreach (['exception', 'partial', 'nested', 'type-error', 'user-error', 'fatal', 'parse', 'fallback'] as $mode) {
        test('HTTP redacted 500 ' . $mode, static function () use ($base, $mode, $temporary): void {
            $response = http_request($base . '/?fixture=' . $mode);
            check($response['status'] === 500 && str_contains($response['body'], 'Something went wrong'));
            check(!str_contains($response['body'], 'PRIVATE') && !str_contains($response['body'], $temporary));
            check($response['headers']['content-type'] === 'text/html; charset=UTF-8');
            check($response['headers']['cache-control'] === 'no-store');
        });
    }
    foreach (['warning', 'warning-404', 'notice', 'deprecation', 'external', 'fallback-warning', 'suppressed', 'filtered'] as $mode) {
        test('HTTP recoverable error ' . $mode, static function () use ($base, $mode, $web): void {
            $before = file_get_contents($web . '/logs/error.log');
            $response = http_request($base . '/?fixture=' . $mode);
            check($response['status'] === ($mode === 'warning-404' ? 404 : 200) && $response['body'] === 'continued');
            $after = file_get_contents($web . '/logs/error.log');
            if (in_array($mode, ['suppressed', 'filtered', 'external', 'fallback-warning'], true)) check($after === $before);
            else check(str_contains(substr($after, strlen($before)), $mode . ' fixture'));
        });
    }
    foreach (['/logs/', '/logs/error.log', '/logs/error.css', '/LOGS/error.log', '/%6cogs/error.log', '/assets/%2e%2e/logs/error.css', '/posts/samplepostone.txt', '/src/Views/Layout.php'] as $path) {
        test('HTTP denies private path ' . $path, static function () use ($base, $path): void {
            $response = http_request($base . $path);
            check($response['status'] === 404 && !str_contains($response['body'], 'PRIVATE'));
        });
    }
    test('HTTP malformed post produces a logged, redacted error', static function () use ($base, $web): void {
        file_put_contents($web . '/posts/bad.txt', '{bad}#content#body');
        try {
            $response = http_request($base . '/');
            check($response['status'] === 500 && str_contains($response['body'], 'Something went wrong'));
            check(!str_contains($response['body'], 'bad.txt'));
            check(str_contains(file_get_contents($web . '/logs/error.log'), 'bad.txt'));
        } finally {
            unlink($web . '/posts/bad.txt');
        }
    });
    test('HTTP diagnostics reach primary, external and fallback logs', static function () use ($web, $temporary, $server_log): void {
        check(str_contains(file_get_contents($web . '/logs/error.log'), 'RuntimeException'));
        check(str_contains(file_get_contents($web . '/logs/error.log'), 'Cannot redeclare'));
        check(str_contains(file_get_contents($temporary . '/external.log'), 'PRIVATE external fixture'));
        check(str_contains(file_get_contents($server_log), 'Blip file log unavailable'));
    });
} finally {
    proc_terminate($server);
    proc_close($server);
}
