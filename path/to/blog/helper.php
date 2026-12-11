<?php

if(!defined('APP')) die();

//Blip

// Set BLIP_SITE_URL or edit the default below to match the public blog URL.
define('SITEURL', rtrim(getenv('BLIP_SITE_URL') ?: 'https://www.yoursite.com/blog/', '/') . '/');

function escape_html(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ... rest of the file content ...
```