<?php

//Blip

namespace Views;

if(!defined('APP')) die();

class Layout
{
    protected $title;
    protected $body;
    protected $homeActive;
    public function __construct(string $title, callable $body, bool $homeActive = false)
    {
        $this->title = $title;
        $this->body = $body;
        $this->homeActive = $homeActive;
    }
    public function __invoke()
    {
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">

            <title><?php echo htmlspecialchars($this->title) ?></title>
        </head>
        <body>

        <nav class="navbar bg-body-tertiary border-bottom mb-4" aria-label="Main navigation">
            <div class="container">
                <a class="nav-link" href="<?php echo escape_html(site_link()); ?>">Home</a>
            </div>
        </nav>

        <main class="container pb-4">
            <div class="row justify-content-center">
                <?php echo ($this->body)(); ?>
            </div>
        </main>
        </body>
        </html>
        <?php
    }
}
