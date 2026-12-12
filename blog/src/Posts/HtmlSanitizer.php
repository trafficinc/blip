<?php

namespace Posts;

if (!defined('APP')) die();

final class HtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'hr', 'div', 'span', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'strong', 'b', 'em', 'i', 'u', 's', 'del', 'sub', 'sup',
        'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'a',
    ];

    public function __invoke(string $html): string
    {
        // Use the HTML5 parser, then rebuild output using only known-safe markup.
        // Never serialize an untrusted element or attribute directly.
        $document = \Dom\HTMLDocument::createFromString(
            '<!doctype html><html><head></head><body>' . $html . '</body></html>',
            LIBXML_NOERROR,
            'UTF-8'
        );
        return $this->children($document->body);
    }

    private function children(\Dom\Node $parent): string
    {
        $html = '';
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \Dom\Text) {
                $html .= escape_html($node->textContent);
                continue;
            }
            if (!$node instanceof \Dom\Element
                || $node->namespaceURI !== 'http://www.w3.org/1999/xhtml') {
                continue;
            }

            $tag = $node->localName;
            // Discard executable, embedded, and parser-sensitive subtrees entirely.
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'template',
                'noscript', 'noembed', 'noframes', 'textarea', 'title', 'xmp', 'plaintext'], true)) {
                continue;
            }
            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                $html .= $this->children($node);
                continue;
            }

            $attributes = '';
            if ($tag === 'a') {
                if ($node->hasAttribute('href')) {
                    $href = trim($node->getAttribute('href'));
                    if ($this->safeLink($href)) {
                        $attributes .= ' href="' . escape_html($href) . '"';
                    }
                }
                if ($node->hasAttribute('title')) {
                    $attributes .= ' title="' . escape_html($node->getAttribute('title')) . '"';
                }
            }
            $html .= '<' . $tag . $attributes . '>';
            if ($tag !== 'br' && $tag !== 'hr') {
                $html .= $this->children($node) . '</' . $tag . '>';
            }
        }
        return $html;
    }

    private function safeLink(string $href): bool
    {
        // Reject browser-normalized scheme obfuscation and protocol-relative URLs.
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $href) || str_starts_with($href, '//')) {
            return false;
        }
        return preg_match('~^(?:https?://|mailto:)~i', $href) === 1
            || !str_contains($href, ':');
    }
}
