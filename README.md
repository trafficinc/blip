# Blip: A Flat-File, Simple, Blog Engine
Blip is a simple, flat-file blog engine with no database or third-party PHP packages.

## Installation and configuration

1. Upload `blog/` to your website's document root, for example `/var/www/example/public/blog/`.
2. In `blog/helper.php`, replace the default `https://www.yoursite.com/blog/` with your public blog URL. Alternatively, set the `BLIP_SITE_URL` environment variable in your hosting configuration. A trailing slash is added automatically. Use the URL visitors actually see, including `/blog/` when deployed in that subdirectory.
3. Configure your web server using the instructions below. `index.php` and `post.php` now load bootstrap themselves; remove the old Blip `auto_prepend_file` setting when upgrading. Includes and post-directory paths are anchored to the application directory.
4. Give PHP read access to the application and posts, and write access to the log destination described below. Add posts as `.txt` files following the samples.

### Apache, including PHP-FPM

Rename `blog/file.htaccess` to `blog/.htaccess`, or replace your old Blip `.htaccess` with its contents. Enable `mod_rewrite` and allow `FileInfo` and `Indexes` overrides for the blog directory. The file sets `DirectoryIndex index.php`, blocks requests to `logs/`, `posts/`, and `src/`, and routes `/blog/article/my-first-post` to `post.php`.

PHP can run as either an Apache module or through your host's PHP-FPM handler. The supplied rules contain no `php_value` directives and do not configure the PHP handler. Direct links such as `/blog/post.php?id=my-first-post` also work, but generated article links require the rewrite rule. If setting `BLIP_SITE_URL` with PHP-FPM, configure it in the FPM pool or your hosting panel so it is available to PHP workers.

### Nginx with PHP-FPM

Nginx does not read `.htaccess`. For a blog at `/blog/`, add the following locations inside your existing site `server` block, before any generic PHP regex location. Set the server's `root` to the directory containing `blog/`, and replace the example FPM socket with your host's socket or upstream address. Adjust all `/blog/` paths if using a different URL prefix.

```nginx
# Example server-level document root:
root /var/www/example/public;

location /blog/ {
    index index.php;
    try_files $uri $uri/ @blip_article;
}

location @blip_article {
    rewrite ^/blog/article/[^/]+$ /blog/post.php last;
    return 404;
}

location ~ ^/blog/(index|post)\.php$ {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_pass unix:/run/php/php8.4-fpm.sock;
}

location ~* ^/blog/(src|posts|logs)(/|$) {
    return 404;
}

location ~ ^/blog/.*\.php$ {
    return 404;
}
```

Both server configurations preserve the original request URI. `post.php` reads the article slug from that path, so query parameters cannot replace a pretty URL's slug.

### Local development

From the repository root, run:

```sh
BLIP_SITE_URL=http://127.0.0.1:8000/ php -S 127.0.0.1:8000 -t blog blog/router.php
```

Open `http://127.0.0.1:8000/`. The development router supports listing pages, pretty article URLs, direct `post.php?id=...` URLs, and static files under `assets/` and `images/`. Keep the local site URL at `/` because this command serves `blog/` as the document root. The [PHP development server](https://www.php.net/manual/en/features.commandline.webserver.php) is for local use only.

### HTTPS

Configure your host's TLS certificate and HTTP-to-HTTPS redirect, then set the public site URL to `https://.../`. When TLS terminates at a reverse proxy, use the public HTTPS URL; Blip does not infer it from request headers. Local development may use HTTP as shown above.

## Customizing templates

Edit `blog/src/Views/Layout.php` for the shared page layout, `blog/src/Views/Blog/Listing.php` for listings, and `blog/src/Views/Blog/Post.php` for individual posts. The default templates use Bootstrap 5 CSS. Preserve metadata and excerpt escaping, and pass post bodies through `Posts\HtmlFilter` when changing templates.

## Post content and author permissions

Only trusted site maintainers should be able to create or edit files in `blog/posts/`. Each post contains JSON metadata followed by `#content#` and a body using the restricted HTML formatting described below. The bundled sample paragraphs and links work without migration.

Metadata must contain non-empty string values for `title`, `author`, `date`, and `slug`. Dates use `YYYY-MM-DD` and must be real calendar dates. Each slug must be unique and occupy one URL path segment: no slashes, backslashes, control characters, surrounding whitespace, or `.`/`..` segments. Unicode and encoded special characters remain supported. Only regular `.txt` files are loaded; other files and subdirectories are ignored. Posts are sorted newest first, with slug order breaking ties on the same date.

Malformed or unreadable posts, duplicate slugs, and a missing or unreadable posts directory stop loading with a server error; the logger records details for the maintainer. Fix the reported file rather than expecting it to be silently skipped. An empty posts directory is valid and shows “Blog Posts Coming Soon!”.

Listings show five posts per page. `?pg=` accepts positive whole numbers such as `1` or `2`; missing `pg` defaults to page 1. Empty values, leading zeros, signs, decimals, arrays, and out-of-range pages return a 404 page with a link back to the blog. On an empty blog, page 1 remains valid and later pages return 404.

Titles, authors, dates, and listing excerpts are escaped as text. Slugs are URL-encoded in article links; simple hyphenated slugs such as `my-first-post` are recommended. Post bodies pass through `blog/src/Posts/HtmlFilter.php` on every render, including existing posts. This filter uses core PHP functions, with no DOM extension, Composer packages, or external services.

The filter accepts paragraphs, headings, div/span containers, emphasis (`strong`, `b`, `em`, `i`, `u`, `s`, `del`, `sub`, `sup`), lists, blockquotes, preformatted text, code, links, and explicit `br`/`hr` breaks. Write paragraphs with `<p>...</p>`; source newlines follow normal HTML whitespace handling. Only `href` and `title` attributes on links survive. Links may use HTTP, HTTPS, mailto, or relative URLs; other schemes, protocol-relative URLs, controls, and backslashes are rejected.

The implementation reconstructs approved tags and escapes all text and attribute values. Unsupported tags (including scripts, images, styles, SVG, and embedded documents) display as literal text. Malformed or complex tokens, including attributes containing literal angle brackets, also display as text. Nesting is limited to 64 elements; unmatched closing tags cannot close the surrounding page. This deliberately supports a small formatting language rather than WordPress's complete KSES implementation or arbitrary HTML. Keep post-file write access restricted to maintainers; filtering does not provide an editor, upload system, or authorization.

## Error responses and logs

Uncaught exceptions and fatal errors after bootstrap return a generic HTTP 500 page without exception messages, filesystem paths, or stack traces. Web output is buffered so a rendering failure can replace a partial page. Warnings, notices, and deprecations are logged without changing the response status; suppressed errors and levels excluded by `error_reporting` are ignored. CLI failures report a short message to stderr and exit unsuccessfully. Keep PHP's production `display_errors` setting off, including for startup errors that occur before Blip can register its handlers.

Logs default to `blog/logs/error.log`. The supplied Apache rules, Nginx example, and local router block public access to that directory; use the configuration for your server. Log files and rotated `.log*` files in this directory are ignored by Git. To place the file outside your site's public directory, set an absolute `BLIP_LOG_FILE` path, for example `/var/log/blip/error.log`, in your hosting environment or FPM pool. Create its parent directory and give the PHP worker write access. Blip does not create log directories automatically.

If the file is missing permissions or cannot be written, Blip sends the original diagnostic to PHP's SAPI/server logger instead. This preserves the response without recursively reporting the logging failure. Log entries include timestamps and escape line breaks; exceptions include their class and trace. Configure log rotation and retention through your host.

## PHP requirements

- Minimum PHP version: **8.4**. Use the latest patch release of a currently supported PHP 8.x branch. PHP 7.x and PHP 8.0–8.3 are outside this project's support target.
- PHP 8.4 receives security support through December 31, 2028. Check the [official PHP support table](https://www.php.net/supported-versions.php) when choosing a hosting runtime.
- No database, Composer installation, or third-party PHP packages are required.
- Apache requires `mod_rewrite` and the documented `.htaccess` overrides. PHP-FPM, Nginx, and local development setup are described above.

Compatibility checks passed locally on **PHP 8.4.20 CLI**: syntax checks for all PHP files, both sample listing pages, all six sample articles, and missing or malformed article IDs. Warnings, notices, and deprecations were treated as failures during request checks. This establishes basic compatibility with PHP 8.4; deployment should use the latest available patch release. PHP 8.5/8.6 have not yet been verified.

Routing checks also passed over HTTP with PHP's development server, Apache with PHP-FPM, and Nginx with PHP-FPM. The Apache rules and Nginx example were tested in isolated local configurations, including pretty URLs with query parameters and encoded special characters in slugs. Your hosting paths, PHP handler, and TLS configuration still need to match your deployment.

## Maintenance and local checks

Run the tests on your development machine before uploading changes to shared hosting. The runner uses PHP 8.4+ CLI, `proc_open`, and a writable system temporary directory. It needs no Composer, npm, Python, or test framework. Syntax checks are included.

From the repository root:

```sh
php tests/run.php
```

This checks post validation, sorting, pagination, escaped output, article lookup, and CLI error handling. Fixtures are created in a temporary application copy, independently of your own posts, and removed afterward. The runner exits with a nonzero status on failure and reports any permission tests skipped because the current user can read restricted files.

For routing, public-path protection, HTTP status codes, error pages, and logging fallback, include the optional HTTP checks:

```sh
php tests/run.php --http
```

These checks require URL streams (`allow_url_fopen`) and permission to open a localhost port. They start a temporary PHP server and stop it afterward. They exercise the development router; Apache/Nginx rules, TLS, and shared-hosting permissions still need checking on your host. To check another supported PHP version, invoke the runner with that version's CLI binary; subprocesses use the same binary. Local verification currently covers PHP 8.4 only.

### Shared-hosting update checklist

1. Back up the deployed blog, custom templates, configuration, and posts.
2. Run the local tests, then upload the updated application files in `blog/`. Preserve your posts and site URL, and merge template changes with your own customizations. Keep `tests/` outside the public directory and include `LICENSE` with distributed copies.
3. On Apache, replace the old Blip `.htaccess` with `blog/file.htaccess` renamed to `.htaccess`. Confirm your host's PHP 8.4+ version, overrides, and PHP handler. For Nginx, apply the documented server configuration through your host.
4. Configure the public HTTPS site URL and log destination. Give PHP the required read/write permissions and set up log rotation through your host.
5. Check the listing, second page, a real article, an unknown article, and an invalid page number. Verify a request to `logs/error.log` is denied and inspect logs for unexpected errors.
6. Check the layout on your phone and desktop before replacing the live copy. Use a staging copy first when your host provides one.

## License

Blip is available under the [MIT License](LICENSE).

> Inspiration for this project just came as a need to get a quick blog up on a website without setting up databases, and bloat. You are welcomed to contribute or fix bugs! Thanks

The following screenshots show the original design; current templates use Bootstrap 5.

Blog Listing
![Alt text](/screenshots/screenshot1.PNG?raw=true "Blog Listing")

Blog Post
![Alt text](/screenshots/screenshot2.PNG?raw=true "Blog Post")
