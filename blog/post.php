<?php

require_once __DIR__ . '/bootstrap.php';

//Blip

use Posts\ListArticle;

$single_article = null;
$id = $_GET['id'] ?? null;

// Read pretty-URL slugs from the original path, not a rewritten query string.
$request_path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$article_prefix = rtrim(parse_url(site_link(), PHP_URL_PATH) ?? '/', '/') . '/article/';
if (is_string($request_path) && str_starts_with($request_path, $article_prefix)) {
    $slug = substr($request_path, strlen($article_prefix));
    $id = $slug !== '' && !str_contains($slug, '/') ? rawurldecode($slug) : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && is_string($id) && trim($id) !== '') {
    $reader = new ListArticle();
    $rc = $reader->indexCont(__DIR__ . '/posts/');

    foreach ($rc as $article) {
        if ($article['slug'] === $id) {
            $single_article = $article;
            break;
        }
    }
}

if ($single_article === null) {
    http_response_code(404);
    (new Views\Layout("Post Not Found", function () {
        echo '<div class="col-12 col-lg-8"><div class="card"><div class="card-body p-3 p-sm-4 text-break"><h1>Post not found</h1>';
        echo '<p>The requested blog post could not be found.</p>';
        echo '<p><a href="' . htmlspecialchars(site_link(), ENT_QUOTES, 'UTF-8') . '">Back to the Blog</a></p></div></div></div>';
    }, true))();
    return;
}

(new Views\Layout(
    "Blog Post", new Views\Blog\Post($single_article), true
))();
```

Let me know if you'd like me to review `blog/bootstrap.php` and suggest any changes.