<?php

//Blip

namespace Views\Blog;

if(!defined('APP')) die();


class Listing
{
    protected $current_page;
    protected $pagi_data;
    protected $pagi_links;
    protected $show_pagination = true;

    public function __construct($current_page, $pagi_data, $pagi_links)
    {
        $this->current_page = $current_page;
        $this->pagi_data = $pagi_data;
        $this->pagi_links = $pagi_links;
    }

    public function show_pagination_links() {
        if ($this->show_pagination):
            if ($this->pagi_links):
                $pagi_page = $this->current_page + 1;
                echo '<nav aria-label="Blog pages"><ul class="pagination flex-wrap">';
                for ($i = 1; $this->pagi_links >= $i; $i++) {
                    if ($i === (int)$pagi_page) {
                        echo sprintf("<li class='page-item active'><a class='page-link' href='?pg=%d' aria-current='page'>%d</a></li>", $i, $i);
                    } else {
                        echo sprintf("<li class='page-item'><a class='page-link' href='?pg=%d'>%d</a></li>", $i, $i);
                    }
                }
                echo '</ul></nav>';
            endif;
        endif;
    }

    public function blog_post() {
        if (isset($this->pagi_data[$this->current_page ]) && count($this->pagi_data[$this->current_page ]) > 0):
            foreach ($this->pagi_data[$this->current_page ] as $articles){
                $url = escape_html(site_link('article/' . rawurlencode($articles['slug'])));
                echo "<a class='blog-title' href='" . $url . "'><h2 class='blog-head'>" . escape_html($articles['title']) . "</h2></a>";
                echo sprintf("<p>By: <em>%s</em> - %s </p>", escape_html($articles['auth']), escape_html($articles['date']));
                $content = html_entity_decode(strip_tags($articles['content']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $content = substr($content, 0, 200);
                echo "<p>" . escape_html($content) . "...</p> <p><a href='" . $url . "'><br />Read More &raquo;</a></p>";
                echo "<hr>";
            }
        else:
            if (isset($_GET['pg']) && $_GET['pg'] > 1) {
                echo "<p></p>";
                $this->show_pagination = false;
            } else {
                echo "<p>Blog Posts Coming Soon!</p>";
            }
        endif;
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

                    $this->show_pagination_links();

                    ?>
                </div>
            </div>
        </div>
        <?php
    }
}
