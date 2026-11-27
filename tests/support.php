<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

class TestSkipped extends RuntimeException {}

function check(bool $condition, string $message = 'Assertion failed'): void
{
    if (!$condition) throw new RuntimeException($message);
}

function test(string $name, callable $body): void
{
    global $passed, $failed, $skipped;
    try {
        $body();
        $passed++;
    } catch (TestSkipped $exception) {
        $skipped++;
        echo "SKIP {$name}: {$exception->getMessage()}\n";
    } catch (Throwable $exception) {
        $failed++;
        echo "FAIL {$name}: {$exception->getMessage()}\n";
    }
}

function expect_exception(string $class, callable $body): Throwable
{
    try {
        $body();
    } catch (Throwable $exception) {
        check($exception instanceof $class, 'Expected ' . $class . ', got ' . get_class($exception) . ': ' . $exception->getMessage());
        return $exception;
    }
    throw new RuntimeException("Expected {$class}, but nothing was thrown");
}

function remove_tree(string $path): void
{
    if (is_dir($path) && !is_link($path)) {
        chmod($path, 0700);
        foreach (new FilesystemIterator($path) as $file) remove_tree($file->getPathname());
        rmdir($path);
    } elseif (file_exists($path) || is_link($path)) {
        if (!is_link($path)) chmod($path, 0600);
        unlink($path);
    }
}

function copy_tree(string $source, string $target, array $excluded = []): void
{
    mkdir($target, 0700, true);
    foreach (new FilesystemIterator($source) as $file) {
        if (in_array($file->getFilename(), $excluded, true)) continue;
        if ($file->isDir()) {
            copy_tree($file->getPathname(), $target . '/' . $file->getFilename());
        } elseif (!preg_match('/\.log/', $file->getFilename())) {
            copy($file->getPathname(), $target . '/' . $file->getFilename());
        }
    }
}

function copy_test_app(string $target): void
{
    global $root;
    copy_tree($root . '/blog', $target, ['posts', 'logs', 'assets', 'images']);
    mkdir($target . '/posts');
    mkdir($target . '/logs');
    // Fixed fixtures keep the suite independent of a maintainer's actual posts.
    foreach (['one' => '2019-11-07', 'two' => '2019-11-01', 'three' => '2019-10-07', 'four' => '2019-11-02', 'five' => '2019-11-01', 'six' => '2019-11-07'] as $number => $date) {
        write_post($target . '/posts', $number . '.txt', [
            'title' => 'My Sample Post ' . ucfirst($number), 'author' => 'Maintainer',
            'date' => $date, 'slug' => 'my-sample-post-' . $number,
        ]);
    }
}

function run_php(array $arguments, string $input = ''): array
{
    global $temporary;
    $process = proc_open([PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=stderr', ...$arguments],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, $temporary);
    check(is_resource($process), 'Could not start a PHP subprocess');
    fwrite($pipes[0], $input);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return ['status' => proc_close($process), 'stdout' => $stdout, 'stderr' => $stderr];
}

function php_script(string $code): array
{
    global $temporary;
    $path = $temporary . '/process.php';
    file_put_contents($path, '<?php ' . $code);
    return run_php([$path]);
}

function write_post(string $directory, string $name, array $metadata, string $body = '<p>Body</p>'): void
{
    file_put_contents($directory . '/' . $name, json_encode($metadata, JSON_THROW_ON_ERROR) . "\n#content#\n" . $body);
}

function render(callable $view): string
{
    ob_start();
    try {
        $view();
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

function request_page(string $app, string $entry, array $query = [], string $uri = '/', string $method = 'GET'): array
{
    $result = run_php([__DIR__ . '/request.php', $app, $entry, $uri, $method], json_encode($query, JSON_THROW_ON_ERROR));
    check($result['status'] === 0 && $result['stderr'] === '', 'Request failed: ' . $result['stderr']);
    return json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);
}
