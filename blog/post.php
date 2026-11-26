<?php

if(!defined('APP')) die();

//Blip

use Posts\ListArticle;

$single_article = null;
$id = $_GET['id'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'GET' && is_string($id) && trim($id) !== '') {
    $reader = new ListArticle();
    $rc = $reader->indexCont("posts/");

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
