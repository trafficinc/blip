<?php

if(!defined('APP')) die();

//Blip

// Set BLIP_SITE_URL or edit the default below to match the public blog URL.
define('SITEURL', rtrim(getenv('BLIP_SITE_URL') ?: 'https://www.yoursite.com/blog/', '/') . '/');

function escape_html(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function site_link($query = '') {
    if ($query === '') {
        return SITEURL;
    } else {
        return SITEURL . $query;
    }
}

function redirect($url = '') {
    if ($url === '') {
        header("Location: " . site_link());
        exit();
    } else {
        header("Location: " . site_link($url) );
        exit();
    }

}

function site_image($image) {
    return SITEURL . 'images/' . $image;
}

function site_assets($asset) {
    return SITEURL . 'assets/' . $asset;
}
