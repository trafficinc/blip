<?php

namespace Posts;

if (!defined('APP')) die();

/** A restricted formatting language, not a general-purpose HTML parser. */
final class HtmlFilter
{
    private const TAGS = [
        'p', 'div', 'span', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'strong', 'b', 'em', 'i', 'u', 's', 'del', 'sub', 'sup',
        'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'a',
    ];

    public function __invoke(string $source): string
    {
        $output = '';
        $open = [];
        // Deliberately accept only simple tokens. Quotes containing angle brackets
        // and other complex/malformed HTML become escaped text, never raw markup.
        $tokens = preg_split('~(<[^<>]*>)~', $source, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($tokens as $token) {
            if (!preg_match('~\A<(/?)([a-z][a-z0-9]*)(.*?)>\z~is', $token, $match)
                || !in_array(strtolower($match[2]), self::TAGS, true)) {
                $output .= $this->text($token);
                continue;
            }

            $tag = strtolower($match[2]);
            if ($match[1] === '/') {
                // Only close elements opened inside this body, never the layout.
                $position = array_search($tag, array_reverse($open, true), true);
                if (trim($match[3]) !== '' || $position === false) {
                    continue;
                }
                while (count($open) > $position) {
                    $output .= '</' . array_pop($open) . '>';
                }
                continue;
            }

            $attributes = $this->attributes($match[3]);
            if ($attributes === null || count($open) >= 64) {
                $output .= $this->text($token);
                continue;
            }

            $output .= '<' . $tag;
            if ($tag === 'a') {
                if (isset($attributes['href']) && $this->safeLink($attributes['href'])) {
                    $output .= ' href="' . escape_html($attributes['href']) . '"';
                }
                if (isset($attributes['title'])) {
                    $output .= ' title="' . escape_html($attributes['title']) . '"';
                }
            }
            $output .= '>';
            if ($tag !== 'br' && $tag !== 'hr') {
                $open[] = $tag;
            }
        }
        while ($open !== []) {
            $output .= '</' . array_pop($open) . '>';
        }
        return $output;
    }

    private function text(string $text): string
    {
        return escape_html(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function attributes(string $source): ?array
    {
        $attributes = [];
        $offset = 0;
        $pattern = '~\G\s+([a-z_:][a-z0-9_.:-]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?~i';
        while (preg_match($pattern, $source, $match, PREG_UNMATCHED_AS_NULL, $offset)) {
            $offset += strlen($match[0]);
            $name = strtolower($match[1]);
            // Keep the first duplicate, matching normal HTML attribute handling.
            if (!array_key_exists($name, $attributes)) {
                $attributes[$name] = html_entity_decode($match[2] ?? $match[3] ?? $match[4] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        $remainder = trim(substr($source, $offset));
        return $remainder === '' || $remainder === '/' ? $attributes : null;
    }

    private function safeLink(string $href): bool
    {
        // Controls and backslashes can alter browser URL interpretation.
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $href) || str_starts_with($href, '//')) {
            return false;
        }
        return preg_match('~\A(?:https?://|mailto:)~i', $href) === 1
            || !str_contains($href, ':');
    }
}
