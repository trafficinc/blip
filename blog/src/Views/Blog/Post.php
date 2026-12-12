<?php

//Blip

namespace Views\Blog;

if(!defined('APP')) die();

class Post
{
    protected $single_article;

    public function __construct($single_article)
    {
        $this->single_article = $single_article;
    }

    // Blog post template here
    public function blog_post() {
        // Blog Title
        echo "<h2 class='blog-head'>" . escape_html($this->single_article['title']) . "</h2>";
        // Blog post author
        echo "<p>By: <em>" . escape_html($this->single_article['auth']) . "</em> - " . escape_html($this->single_article['date']) . "</p>";
        // Rebuild supported formatting; never output author-supplied HTML directly.
        echo '<div class="blog-content">' . (new \Posts\HtmlFilter())($this->single_article['content']) . '</div>';
        // Read more...
        echo "<a href='" . escape_html(site_link()) . "'><br />&laquo; Back to the Blog</a>";
        echo "<hr>";
    }

    public function __invoke(): void
    {
        ?>
        <div class="col-12 col-lg-8">

            <div class="card">

                <div class="card-body p-3 p-sm-4 text-break">
                    <h1>My Sample Blog</h1>

                    <?php
                    $this->blog_post();
                    ?>

                </div>
            </div>
        </div>
        <?php
    }
}
