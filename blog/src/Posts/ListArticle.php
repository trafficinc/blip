<?php

//Blip

namespace Posts;

if(!defined('APP')) die();

use FilesystemIterator;
use JsonException;
use RuntimeException;
use UnexpectedValueException;

class ListArticle {

    public function indexCont(string $directory): array {
        if (!is_dir($directory) || !is_readable($directory)) {
            throw new RuntimeException("Post directory is missing or unreadable: {$directory}");
        }

        $articles = [];
        $slugs = [];
        foreach (new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS) as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'txt') {
                continue;
            }

            $filename = $file->getPathname();
            if (!$file->isReadable()) {
                throw new RuntimeException("Post file is unreadable: {$filename}");
            }
            $raw = file_get_contents($filename);
            if ($raw === false) {
                throw new RuntimeException("Could not read post file: {$filename}");
            }

            $parts = explode('#content#', $raw, 2);
            if (count($parts) !== 2) {
                throw new UnexpectedValueException("Invalid post {$filename}: missing #content# separator.");
            }

            try {
                $metadata = json_decode($parts[0], true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new UnexpectedValueException("Invalid post {$filename}: malformed JSON metadata.", 0, $exception);
            }

            foreach (['title', 'author', 'date', 'slug'] as $field) {
                if (!is_array($metadata) || !isset($metadata[$field]) || !is_string($metadata[$field]) || trim($metadata[$field]) === '') {
                    throw new UnexpectedValueException("Invalid post {$filename}: {$field} must be a non-empty string.");
                }
            }

            $date = trim($metadata['date']);
            $date_parts = explode('-', $date);
            if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)
                || !checkdate((int) $date_parts[1], (int) $date_parts[2], (int) $date_parts[0])) {
                throw new UnexpectedValueException("Invalid post {$filename}: date must be a real date in YYYY-MM-DD format.");
            }

            $slug = $metadata['slug'];
            if ($slug !== trim($slug) || $slug === '.' || $slug === '..'
                || str_contains($slug, '/') || str_contains($slug, '\\')
                || preg_match('/[\x00-\x1F\x7F]/', $slug)) {
                throw new UnexpectedValueException("Invalid post {$filename}: slug must be one URL segment without control characters or surrounding whitespace.");
            }
            $slug_key = 'slug:' . $slug;
            if (isset($slugs[$slug_key])) {
                throw new UnexpectedValueException("Duplicate slug in {$filename} and {$slugs[$slug_key]}: {$slug}");
            }
            $slugs[$slug_key] = $filename;

            $articles[] = [
                'auth' => $metadata['author'],
                'title' => $metadata['title'],
                'date' => $date,
                'slug' => $slug,
                'content' => $parts[1],
            ];
        }

        usort($articles, [$this, 'custom_sort']);
        return $articles;
    }

    public function custom_sort(array $a, array $b): int {
        $date_order = strcmp($b['date'], $a['date']);
        return $date_order !== 0 ? $date_order : strcmp($a['slug'], $b['slug']);
    }

}
