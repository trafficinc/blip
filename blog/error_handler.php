<?php

if (!defined('APP')) die();

// Keep diagnostic details in logs, including errors handled at shutdown.
ini_set('display_errors', '0');

function blip_log_error(string $message): void
{
    $message = str_replace(["\r", "\n", "\0"], ['\\r', '\\n', '\\0'], $message);
    $line = '[' . date('c') . '] ' . $message . PHP_EOL;
    $path = getenv('BLIP_LOG_FILE') ?: __DIR__ . '/logs/error.log';

    try {
        if (@file_put_contents($path, $line, FILE_APPEND | LOCK_EX) === strlen($line)) {
            return;
        }
    } catch (Throwable $exception) {
        // A bad log destination must not replace the original application error.
    }

    // Type 4 uses the SAPI logger directly, bypassing a broken PHP error_log path.
    @error_log('Blip file log unavailable; ' . $line, 4);
}

// Buffer web output so exceptions during rendering can replace a partial page.
$blip_buffer_level = null;
if (PHP_SAPI !== 'cli') {
    ob_start();
    $blip_buffer_level = ob_get_level();
}

$blip_render_error = static function () use ($blip_buffer_level): void {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Blip encountered a server error. Check the error log for details.\n");
        return;
    }

    while ($blip_buffer_level !== null && ob_get_level() >= $blip_buffer_level) {
        if (!@ob_end_clean()) {
            break;
        }
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
    }

    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>Server error</title></head><body><main><h1>Something went wrong</h1>';
    echo '<p>The blog is temporarily unavailable. Please try again later.</p>';
    echo '</main></body></html>';
};

set_error_handler(static function (int $errno, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $errno)) {
        return true;
    }
    if ($errno === E_USER_ERROR || $errno === E_RECOVERABLE_ERROR) {
        throw new ErrorException($message, 0, $errno, $file, $line);
    }

    blip_log_error("[{$errno}] {$message} in {$file} on line {$line}");
    return true;
});

set_exception_handler(static function (Throwable $exception) use ($blip_render_error): void {
    blip_log_error((string) $exception);
    $blip_render_error();
    exit(1);
});

register_shutdown_function(static function () use ($blip_render_error): void {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        blip_log_error("[{$error['type']}] {$error['message']} in {$error['file']} on line {$error['line']}");
        $blip_render_error();
    }
});
