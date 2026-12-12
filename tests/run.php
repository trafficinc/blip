<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (PHP_VERSION_ID < 80400 || !function_exists('proc_open')) {
    fwrite(STDERR, "Tests need PHP 8.4+ CLI with proc_open enabled.\n");
    exit(1);
}
if (array_diff(array_slice($argv, 1), ['--http'])) {
    fwrite(STDERR, "Usage: php tests/run.php [--http]\n");
    exit(1);
}

require __DIR__ . '/support.php';
error_reporting(E_ALL);
set_error_handler(static function (int $errno, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $errno)) return true;
    throw new ErrorException($message, 0, $errno, $file, $line);
});
$passed = $failed = $skipped = 0;
$root = dirname(__DIR__);
$temporary = sys_get_temp_dir() . '/blip-tests-' . bin2hex(random_bytes(8));
mkdir($temporary, 0700);
putenv('BLIP_SITE_URL=https://example.test/blog/');
putenv('BLIP_LOG_FILE=' . $temporary . '/application.log');
define('APP', true);
require $root . '/blog/autoloader.php';
require $root . '/blog/helper.php';

try {
    foreach ([$root . '/blog', __DIR__] as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') continue;
            test('syntax ' . $file->getFilename(), static function () use ($file): void {
                $result = run_php(['-l', $file->getPathname()]);
                check($result['status'] === 0 && $result['stderr'] === '', $result['stdout'] . $result['stderr']);
            });
        }
    }

    $posts = $temporary . '/posts';
    mkdir($posts);
    $reader = new Posts\ListArticle();
    $metadata = ['title' => 'Test post', 'author' => 'Maintainer', 'date' => '2024-02-29', 'slug' => 'test-post'];
    test('empty posts directory', static fn () => check($reader->indexCont($posts) === []));
    foreach (array_keys($metadata) as $field) {
        foreach ([null, '', '   ', [], 123, false, 'MISSING'] as $value) {
            test('metadata ' . $field . ' rejects ' . json_encode($value), static function () use ($posts, $metadata, $field, $value, $reader): void {
                $invalid = $metadata;
                if ($value === 'MISSING') unset($invalid[$field]); else $invalid[$field] = $value;
                write_post($posts, 'test.txt', $invalid);
                $error = expect_exception(UnexpectedValueException::class, static fn () => $reader->indexCont($posts));
                check(str_contains($error->getMessage(), $field) && str_contains($error->getMessage(), 'test.txt'));
            });
        }
    }
    foreach (['2023-02-29', '2024-02-30', '2026-13-01', '2026-00-01', '0000-01-01', '2026-1-01', 'tomorrow', '2026-11-26T12:00:00Z'] as $date) {
        test('reject invalid date ' . $date, static function () use ($reader, $posts, $metadata, $date): void {
            write_post($posts, 'test.txt', array_replace($metadata, ['date' => $date]));
            expect_exception(UnexpectedValueException::class, static fn () => $reader->indexCont($posts));
        });
    }
    foreach (['.', '..', 'a/b', 'a\\b', ' leading', 'trailing ', "a\nb", "a\0b", "a\x7fb"] as $slug) {
        test('reject invalid slug ' . json_encode($slug), static function () use ($reader, $posts, $metadata, $slug): void {
            write_post($posts, 'test.txt', array_replace($metadata, ['slug' => $slug]));
            expect_exception(UnexpectedValueException::class, static fn () => $reader->indexCont($posts));
        });
    }
    foreach (['{bad}#content#body', "{\"title\":\"bad\xff\"}#content#body", '{}', 'null#content#body', '[]#content#body', '"text"#content#body'] as $raw) {
        test('reject malformed post ' . hash('crc32b', $raw), static function () use ($reader, $posts, $raw): void {
            file_put_contents($posts . '/test.txt', $raw);
            expect_exception(UnexpectedValueException::class, static fn () => $reader->indexCont($posts));
        });
    }
    test('valid leap date and preserved body separators', static function () use ($reader, $posts, $metadata): void {
        write_post($posts, 'test.txt', $metadata, '<p>Body #content# preserved.</p>');
        $result = $reader->indexCont($posts);
        check(count($result) === 1 && $result[0]['date'] === '2024-02-29');
        check($result[0]['content'] === "\n<p>Body #content# preserved.</p>");
    });
    test('duplicate slugs report both filenames', static function () use ($reader, $posts, $metadata): void {
        write_post($posts, 'duplicate.txt', $metadata);
        try {
            $error = expect_exception(UnexpectedValueException::class, static fn () => $reader->indexCont($posts));
            check(str_contains($error->getMessage(), 'test.txt') && str_contains($error->getMessage(), 'duplicate.txt'));
        } finally {
            unlink($posts . '/duplicate.txt');
        }
    });
    foreach (["quotes' & café?key=value#end", 'percent%20literal', '日本語 🙂', '1', '01'] as $slug) {
        test('preserve special slug ' . $slug, static function () use ($reader, $posts, $metadata, $slug): void {
            write_post($posts, 'test.txt', array_replace($metadata, ['slug' => $slug]));
            check($reader->indexCont($posts)[0]['slug'] === $slug);
        });
    }
    test('sort newest first with stable ties; ignore other files and directories', static function () use ($reader, $posts, $metadata): void {
        unlink($posts . '/test.txt');
        write_post($posts, 'z.txt', array_replace($metadata, ['slug' => 'z', 'date' => '2026-11-26']));
        write_post($posts, 'a.txt', array_replace($metadata, ['slug' => 'a', 'date' => '2026-11-26']));
        write_post($posts, 'old.txt', array_replace($metadata, ['slug' => 'old', 'date' => '2019-11-01']));
        file_put_contents($posts . '/ignored.json', 'invalid');
        mkdir($posts . '/directory.txt');
        check(array_column($reader->indexCont($posts), 'slug') === ['a', 'z', 'old']);
    });
    test('missing directory', static fn () => expect_exception(RuntimeException::class, static fn () => $reader->indexCont($temporary . '/missing')));
    test('file is not a posts directory', static fn () => expect_exception(RuntimeException::class, static fn () => $reader->indexCont($posts . '/a.txt')));
    test('unreadable post', static function () use ($reader, $posts): void {
        $path = $posts . '/a.txt';
        chmod($path, 0000);
        clearstatcache();
        try {
            if (is_readable($path)) throw new TestSkipped('Current user can read mode-000 files');
            expect_exception(RuntimeException::class, static fn () => $reader->indexCont($posts));
        } finally {
            chmod($path, 0600);
        }
    });

    $article = ['title' => '<script>alert("title")</script>', 'auth' => '<img src=x onerror="alert(1)">', 'date' => '<b>date</b>', 'slug' => "a/b?x=1&y=2# ' café", 'content' => '<p>&lt;img src=x onerror=alert(3)&gt; &amp; café</p>'];
    test('metadata and excerpt cannot create HTML; links encode one segment', static function () use ($article): void {
        $listing = render(new Views\Blog\Listing(0, [[$article]], 1));
        $post = render(new Views\Blog\Post($article));
        foreach ([$listing, $post] as $html) {
            check(!str_contains($html, '<script>') && !str_contains($html, '<img'));
            check(str_contains($html, '&lt;script&gt;alert(&quot;title&quot;)&lt;/script&gt;'));
            check(str_contains($html, '&lt;b&gt;date&lt;/b&gt;'));
        }
        check(str_contains($listing, '&lt;img src=x onerror=alert(3)&gt; &amp; café'));
        check(substr_count($listing, 'https://example.test/blog/article/a%2Fb%3Fx%3D1%26y%3D2%23%20%27%20caf%C3%A9') === 2);
    });
    test('post formatting and safe links remain intact', static function () use ($article): void {
        $body = '<p><strong>Formatting</strong> <a href="https://example.test/">a link</a></p>';
        $html = render(new Views\Blog\Post(array_replace($article, ['content' => $body])));
        check(str_contains($html, $body));
    });
    test('post preserves explicit line breaks and Unicode', static function () use ($article): void {
        $body = "<p>café 🙂<br>Next &amp; &lt; &gt;</p>";
        $html = render(new Views\Blog\Post(array_replace($article, ['content' => $body])));
        check(str_contains($html, $body));
    });
    foreach ([
        '<script>alert(1)</script>',
        '<p onclick="alert(1)" style="color:red">Text</p>',
        '<img src=x onerror=alert(1)>',
        '<svg><a href="javascript:alert(1)">X</a></svg>',
        '<math><mtext><img src=x onerror=alert(1)></mtext></math>',
        '<iframe srcdoc="<script>alert(1)</script>"></iframe>',
        '<object data="data:text/html,<script>alert(1)</script>"></object>',
        '<form><button formaction="javascript:alert(1)">X</button></form>',
        '<template><script>alert(1)</script></template>',
        '<noscript><p title="</noscript><img src=x onerror=alert(1)>">X</p>',
    ] as $payload) {
        test('post filter emits only approved markup ' . hash('crc32b', $payload), static function () use ($article, $payload): void {
            $html = render(new Views\Blog\Post(array_replace($article, ['content' => $payload])));
            check(!preg_match('~<(?:script|style|img|svg|math|iframe|object|form|button|template|noscript)\b~i', $html));
            check(!preg_match('~<[^>]+\s(?:on[a-z]+|style|srcdoc|formaction)\s*=~i', $html));
            check(!str_contains($html, $payload));
        });
    }
    foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', 'jav&#x61;script:alert(1)',
        'java&#9;script:alert(1)', 'javascript&#58;alert(1)', 'data:text/html,test',
        'vbscript:msgbox(1)', '//example.test/', '/\\example.test/', '&#0;javascript:alert(1)'] as $href) {
        test('post filter removes unsafe link ' . $href, static function () use ($article, $href): void {
            $body = '<a href="' . $href . '">Link</a>';
            $html = render(new Views\Blog\Post(array_replace($article, ['content' => $body])));
            check(str_contains($html, '<a>Link</a>'));
        });
    }
    foreach (['https://example.test/', 'http://example.test/', 'mailto:author@example.test',
        '/blog/', '../article/post', '#section', '?pg=2', 'article/post'] as $href) {
        test('post filter preserves safe link ' . $href, static function () use ($article, $href): void {
            $body = '<a href="' . $href . '">Link</a>';
            $html = render(new Views\Blog\Post(array_replace($article, ['content' => $body])));
            check(str_contains($html, $body));
        });
    }
    $filter = new Posts\HtmlFilter();
    foreach ([
        ['<H2 class="x">Title</H2><ul><li>One</li></ul>', '<h2>Title</h2><ul><li>One</li></ul>'],
        ['<p onclick=alert(1) style="color:red">Text</p>', '<p>Text</p>'],
        ['<a HREF=javascript:alert(1)>Link</a>', '<a>Link</a>'],
        ['<a href="javascript:alert(1)" href="https://example.test/">Link</a>', '<a>Link</a>'],
        ['<a href="https://example.test/?a=1&amp;b=2" target="_blank">Link</a>', '<a href="https://example.test/?a=1&amp;b=2">Link</a>'],
        ['<a title="&quot; onclick=&quot;alert(1)">Link</a>', '<a title="&quot; onclick=&quot;alert(1)">Link</a>'],
        ['</div></main><p>Text', '&lt;/main&gt;<p>Text</p>'],
        ['<p><strong>Text</p>', '<p><strong>Text</strong></p>'],
        ['<a href="https://example.test/" broken="unterminated>Link</a>', '&lt;a href=&quot;https://example.test/&quot; broken=&quot;unterminated&gt;Link'],
        ['&lt;script&gt;alert(1)&lt;/script&gt;', '&lt;script&gt;alert(1)&lt;/script&gt;'],
        ['<script>alert(1)</script>', '&lt;script&gt;alert(1)&lt;/script&gt;'],
        ['Bad' . "\xff" . '<', 'Bad' . "\u{FFFD}" . '&lt;'],
    ] as [$input, $expected]) {
        test('restricted HTML filter ' . hash('crc32b', $input), static fn () => check($filter($input) === $expected, $filter($input)));
    }
    test('post filter limits nesting and balances its own tags', static function () use ($filter): void {
        $html = $filter(str_repeat('<div>', 1000));
        check(substr_count($html, '<div>') === 64 && substr_count($html, '</div>') === 64);
    });
    test('post filtering works with DOM document classes disabled', static function () use ($root): void {
        $code = 'define("APP", true); require ' . var_export($root . '/blog/autoloader.php', true)
            . '; require ' . var_export($root . '/blog/helper.php', true)
            . '; '
            . 'echo (new Posts\\HtmlFilter())("<p onclick=alert(1)>Hello <strong>world</strong></p>");';
        $result = run_php(['-n', '-d', 'disable_classes=DOMDocument,Dom\\HTMLDocument', '-r', $code]);
        check($result['status'] === 0 && $result['stderr'] === '' && $result['stdout'] === '<p>Hello <strong>world</strong></p>', $result['stdout'] . $result['stderr']);
    });
    test('invalid UTF-8 is substituted', static fn () => check(escape_html("Bad\xff<") === "Bad\u{FFFD}&lt;"));
    test('layout title stays escaped', static function (): void {
        $html = render(new Views\Layout('</title><script>alert(1)</script>', static function (): void {}));
        check(!str_contains($html, '<script>') && str_contains($html, '&lt;/title&gt;'));
        check(str_contains($html, '<a class="nav-link" href="https://example.test/blog/">Home</a>'));
    });

    $app = $temporary . '/app';
    copy_test_app($app);
    foreach ([[], ['pg' => '1'], ['pg' => '2']] as $query) {
        test('valid listing ' . json_encode($query), static function () use ($app, $query): void {
            $result = request_page($app, 'index.php', $query);
            $count = ($query['pg'] ?? '1') === '2' ? 1 : 5;
            check($result['status'] === 200 && substr_count($result['html'], "class='blog-head'") === $count);
            check(substr_count($result['html'], "aria-current='page'") === 1);
        });
    }
    foreach (['', '0', '-1', '01', '+1', ' 1 ', '1.0', '1e0', 'abc', '3', str_repeat('9', 100), [], ['1'], [['1']], null, 1, "1\n"] as $page) {
        test('invalid listing page ' . json_encode($page), static function () use ($app, $page): void {
            $result = request_page($app, 'index.php', ['pg' => $page]);
            check($result['status'] === 404 && str_contains($result['html'], 'Page not found'));
            check(str_contains($result['html'], 'Back to the Blog'));
        });
    }
    foreach (glob($app . '/posts/*.txt') as $file) {
        $post = json_decode(explode('#content#', file_get_contents($file), 2)[0], true, 512, JSON_THROW_ON_ERROR);
        test('valid article ' . $post['slug'], static function () use ($app, $post): void {
            $result = request_page($app, 'post.php', ['id' => $post['slug']], '/blog/post.php');
            check($result['status'] === 200 && str_contains($result['html'], $post['title']));
        });
    }
    foreach ([[], ['id' => 'missing'], ['id' => ''], ['id' => ['bad']]] as $query) {
        test('invalid article ID ' . json_encode($query), static function () use ($app, $query): void {
            $result = request_page($app, 'post.php', $query);
            check($result['status'] === 404 && str_contains($result['html'], 'Post not found'));
        });
    }
    test('pretty URL takes priority over query ID', static function () use ($app): void {
        $result = request_page($app, 'post.php', ['id' => 'my-sample-post-two'], '/blog/article/my%2Dsample%2Dpost%2Done?tracking=yes');
        check($result['status'] === 200 && str_contains($result['html'], 'My Sample Post One'));
    });
    test('POST does not render an article', static function () use ($app): void {
        check(request_page($app, 'post.php', ['id' => 'my-sample-post-one'], '/blog/post.php', 'POST')['status'] === 404);
    });
    remove_tree($app . '/posts');
    mkdir($app . '/posts');
    foreach ([[], ['pg' => '1'], ['pg' => '2']] as $query) {
        test('empty blog ' . json_encode($query), static function () use ($app, $query): void {
            $result = request_page($app, 'index.php', $query);
            if (($query['pg'] ?? '1') === '2') {
                check($result['status'] === 404);
            } else {
                check($result['status'] === 200 && str_contains($result['html'], 'Blog Posts Coming Soon!'));
                check(!str_contains($result['html'], 'aria-label="Blog pages"'));
            }
        });
    }
    for ($i = 0; $i < 5; $i++) write_post($app . '/posts', "{$i}.txt", array_replace($metadata, ['slug' => "post-{$i}"]));
    test('five-post page boundary', static fn () => check(request_page($app, 'index.php', ['pg' => '2'])['status'] === 404));
    write_post($app . '/posts', '5.txt', array_replace($metadata, ['slug' => 'post-5']));
    test('six-post page boundary', static function () use ($app): void {
        $result = request_page($app, 'index.php', ['pg' => '2']);
        check($result['status'] === 200 && substr_count($result['html'], "class='blog-head'") === 1);
    });

    $bootstrap = 'require ' . var_export($root . '/blog/bootstrap.php', true) . '; ';
    foreach (['warning' => E_USER_WARNING, 'notice' => E_USER_NOTICE, 'deprecation' => E_USER_DEPRECATED] as $name => $level) {
        test('CLI logs ' . $name . ' and continues', static function () use ($bootstrap, $name, $level, $temporary): void {
            $result = php_script($bootstrap . "trigger_error('test {$name}', {$level}); echo 'continued';");
            check($result['status'] === 0 && $result['stdout'] === 'continued' && $result['stderr'] === '');
            check(str_contains(file_get_contents($temporary . '/application.log'), 'test ' . $name));
        });
    }
    foreach (['suppressed' => "@trigger_error('ignored', E_USER_WARNING);", 'filtered' => "error_reporting(E_ERROR); trigger_error('ignored', E_USER_WARNING);"] as $name => $code) {
        test('CLI ignores ' . $name . ' warning', static function () use ($bootstrap, $code, $temporary): void {
            $before = file_get_contents($temporary . '/application.log');
            $result = php_script($bootstrap . $code . "echo 'continued';");
            check($result['status'] === 0 && $result['stdout'] === 'continued' && $result['stderr'] === '');
            check(file_get_contents($temporary . '/application.log') === $before);
        });
    }
    foreach (["throw new RuntimeException('PRIVATE diagnostic');", 'strlen([]);'] as $code) {
        test('CLI uncaught failure exits unsuccessfully ' . $code, static function () use ($bootstrap, $code): void {
            $result = php_script($bootstrap . $code);
            check($result['status'] !== 0 && $result['stdout'] === '');
            check(str_contains($result['stderr'], 'Check the error log') && !str_contains($result['stderr'], 'PRIVATE'));
        });
    }
    test('failed file logging uses SAPI fallback', static function () use ($bootstrap, $temporary): void {
        $result = php_script("putenv('BLIP_LOG_FILE=' . " . var_export($temporary . '/missing/error.log', true) . '); ' . $bootstrap . "trigger_error('fallback fixture', E_USER_WARNING); echo 'continued';");
        check($result['status'] === 0 && $result['stdout'] === 'continued');
        check(str_contains($result['stderr'], 'Blip file log unavailable') && str_contains($result['stderr'], 'fallback fixture'));
        check(!str_contains($result['stderr'], 'file_put_contents'));
    });
    test('log entries escape line breaks', static function () use ($bootstrap, $temporary): void {
        $before = file_get_contents($temporary . '/application.log');
        $result = php_script($bootstrap . 'trigger_error("first\nforged\r\0last", E_USER_WARNING);');
        check($result['status'] === 0 && $result['stderr'] === '');
        $added = substr(file_get_contents($temporary . '/application.log'), strlen($before));
        check(substr_count($added, "\n") === 1 && str_contains($added, 'first\\nforged\\r\\0last'));
    });

    if (in_array('--http', $argv, true)) require __DIR__ . '/http.php';
    else echo "HTTP checks not requested; run with --http to include them.\n";
} finally {
    remove_tree($temporary);
}

echo "PHP " . PHP_VERSION . ": {$passed} passed, {$failed} failed, {$skipped} skipped.\n";
exit($failed > 0 ? 1 : 0);
