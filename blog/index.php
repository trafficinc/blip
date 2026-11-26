<?php

require_once __DIR__ . '/bootstrap.php';

//Blip

$requested_page = array_key_exists('pg', $_GET) ? $_GET['pg'] : '1';
$page = false;
if (is_string($requested_page) && preg_match('/^[1-9][0-9]*$/D', $requested_page)) {
    $page = filter_var($requested_page, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
}

$reader = new Posts\ListArticle();
$rc = $page === false ? [] : $reader->indexCont(__DIR__ . '/posts/');
$per_page = 5;
$pagi_data = array_chunk($rc, $per_page);
$pagi_links = count($pagi_data);

if ($page === false || $page > max(1, $pagi_links)) {
    http_response_code(404);
    (new Views\Layout('Page Not Found', function () {
        echo '<div class="col-12 col-lg-8"><div class="card"><div class="card-body p-3 p-sm-4 text-break"><h1>Page not found</h1>';
        echo '<p>The requested blog page could not be found.</p>';
        echo '<p><a href="' . escape_html(site_link()) . '">Back to the Blog</a></p></div></div></div>';
    }, true))();
    return;
}

(new Views\Layout(
    'Blog - Listing', new Views\Blog\Listing($page - 1, $pagi_data, $pagi_links), true
))();
