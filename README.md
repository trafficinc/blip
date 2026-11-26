# Blip: A Flat-File, Simple, Blog Engine
Blip, is a really simple, no-database, flat-file blog engine<br /><br />

To Use:<br />
1.) Upload this "blog" folder to the root of your website.<br />
2.) Go into the helper.php file and update the SITEURL with your site url including the "blog" folder, so http/\/www/\/.yoursite.com/blog/ .<br />
3.) Change `file.htaccess` file to `.htaccess` <br />
4.) Add Blog posts to the "posts" folder as .txt files, see examples.<br />
<br />

Customization: to "template" the blog to make it look like the website, just take your current site, view source, copy and paste it into the HTML templates in src/Views/Layout.php (parent template) & src/Views/Blog/Listing.php (main blog page) and Post.php (blog post page) and use the functions that are already there, no special templating kowledge.<br />

Code is easily editable to create more features or change things.<br />

## Post content and author permissions

Only trusted site maintainers should be able to create or edit files in `blog/posts/`. Each post contains JSON metadata followed by `#content#` and an HTML body, as shown in the sample posts.

Titles, authors, dates, and listing excerpts are escaped as text. Slugs are URL-encoded in article links; simple hyphenated slugs such as `my-first-post` are recommended. The full post body is rendered as HTML without sanitization to preserve author formatting and links. Treat it like website source: do not publish untrusted uploads or submissions directly as post files. If you add public submissions or untrusted authors, sanitize their HTML with a maintained allowlist-based sanitizer before publishing.

Potential issues: .htaccess file settings may need to be tweaked according to your Apache web server set-up, NGINX should work with some extra adjustments.<br /><br />

## PHP requirements

- Minimum PHP version: **8.4**. Use the latest patch release of a currently supported PHP 8.x branch. PHP 7.x and PHP 8.0–8.3 are outside this project's support target.
- PHP 8.4 receives security support through December 31, 2028. Check the [official PHP support table](https://www.php.net/supported-versions.php) when choosing a hosting runtime.
- No database, Composer installation, or third-party PHP packages are required.
- The current server configuration assumes Apache with `mod_rewrite` and PHP running as an Apache module. Shared hosting must allow the supplied `.htaccess` directives; PHP-FPM and Nginx need different configuration.

Compatibility checks passed locally on **PHP 8.4.20 CLI**: syntax checks for all PHP files, both sample listing pages, all six sample articles, and missing or malformed article IDs. Warnings, notices, and deprecations were treated as failures during request checks. This establishes basic compatibility with PHP 8.4; deployment should use the latest available patch release. PHP 8.5/8.6 and web-server integration have not yet been verified.

> Inspiration for this project just came as a need to get a quick blog up on a website without setting up databases, and bloat. You are welcomed to contribute or fix bugs! Thanks
 
Blog Listing
![Alt text](/screenshots/screenshot1.PNG?raw=true "Blog Listing")

Blog Post
![Alt text](/screenshots/screenshot2.PNG?raw=true "Blog Post")
