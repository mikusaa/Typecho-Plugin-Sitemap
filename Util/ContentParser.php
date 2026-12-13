<?php

declare(strict_types=1);

namespace TypechoPlugin\Sitemap\Util;

/**
 * Pure-PHP content sanitizer for excerpts, clean Markdown exports, and image URL extraction.
 */
final class ContentParser
{
    /**
     * Remove Typecho's internal Markdown marker prefix.
     */
    public static function stripTypechoMarker(string $text): string
    {
        if (str_starts_with($text, '<!--markdown-->')) {
            return ltrim(substr($text, strlen('<!--markdown-->')), "\r\n");
        }

        return $text;
    }

    /**
     * Produce a clean single-line plain-text excerpt suitable for /llms.txt.
     */
    public static function extractExcerpt(string $rawText, int $maxLength): string
    {
        if ($maxLength <= 0) {
            return '';
        }

        $text = self::stripTypechoMarker($rawText);

        // Prefer content before <!--more--> separator when present.
        $morePos = stripos($text, '<!--more-->');
        if ($morePos !== false) {
            $beforeMore = trim(substr($text, 0, $morePos));
            if ($beforeMore !== '') {
                $text = $beforeMore;
            }
        }

        // Strip fenced code blocks and HTML comments.
        $text = (string) preg_replace('/```[\s\S]*?```/u', ' ', $text);
        $text = (string) preg_replace('/~~~[\s\S]*?~~~/u', ' ', $text);
        $text = (string) preg_replace('/<!--[\s\S]*?-->/u', ' ', $text);

        // Strip Markdown images and keep link text.
        $text = (string) preg_replace('/!\[[^\]]*\]\([^)]*\)/u', ' ', $text);
        $text = (string) preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $text);

        // Strip inline HTML tags and decode entities.
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Strip residual Markdown formatting tokens (headings, blockquotes, lists, emphasis, inline code).
        $text = (string) preg_replace('/^[\t ]*(?:#{1,6}|>|\*|-|\+|\d+\.)\s+/mu', '', $text);
        $text = str_replace(['`', '**', '__', '~~'], '', $text);

        // Collapse whitespace into a single space.
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return '';
        }

        if (self::stringLength($text) <= $maxLength) {
            return $text;
        }

        return rtrim(self::stringSlice($text, 0, $maxLength)) . '…';
    }

    /**
     * Clean Markdown for /llms-full.txt export while keeping document structure intact.
     */
    public static function toCleanMarkdown(string $rawText): string
    {
        $text = self::stripTypechoMarker($rawText);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string) preg_replace('/<!--\s*more\s*-->/i', "\n", $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }

    /**
     * Extract deduplicated absolute HTTP(S) image URLs from Markdown and HTML content.
     *
     * @return string[]
     */
    public static function extractImages(string $rawText, string $siteUrl, int $limit = 20): array
    {
        if ($limit <= 0 || $rawText === '') {
            return [];
        }

        $text = self::stripTypechoMarker($rawText);
        $candidates = [];

        // Markdown images: ![alt](url "optional title")
        if (preg_match_all('/!\[[^\]]*\]\(\s*<?([^\s)">]+)>?(?:\s+"[^"]*")?\s*\)/u', $text, $mdMatches) > 0) {
            foreach ($mdMatches[1] as $src) {
                $candidates[] = $src;
            }
        }

        // HTML <img> tags
        if (preg_match_all('/<img\b[^>]*\bsrc\s*=\s*(?:"([^"]+)"|\'([^\']+)\'|([^\s>]+))/i', $text, $htmlMatches, PREG_SET_ORDER) > 0) {
            foreach ($htmlMatches as $match) {
                $src = $match[1] !== '' ? $match[1] : ($match[2] ?? ($match[3] ?? ''));
                if ($src !== '') {
                    $candidates[] = html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
        }

        $images = [];
        $seen = [];
        foreach ($candidates as $candidate) {
            $normalized = self::normalizeImageUrl($candidate, $siteUrl);
            if ($normalized === null || isset($seen[$normalized])) {
                continue;
            }
            $seen[$normalized] = true;
            $images[] = $normalized;
            if (count($images) >= $limit) {
                break;
            }
        }

        return $images;
    }

    private static function normalizeImageUrl(string $rawUrl, string $siteUrl): ?string
    {
        $url = trim($rawUrl);
        if ($url === '' || str_starts_with($url, '#')) {
            return null;
        }

        $lower = strtolower($url);
        if (str_starts_with($lower, 'data:') || str_starts_with($lower, 'javascript:') || str_starts_with($lower, 'blob:')) {
            return null;
        }

        $siteScheme = strtolower((string) parse_url($siteUrl, PHP_URL_SCHEME));
        if ($siteScheme !== 'http' && $siteScheme !== 'https') {
            $siteScheme = 'https';
        }
        $siteHost = (string) parse_url($siteUrl, PHP_URL_HOST);
        $sitePort = parse_url($siteUrl, PHP_URL_PORT);
        $origin = $siteScheme . '://' . $siteHost . (is_int($sitePort) ? ':' . $sitePort : '');

        if (str_starts_with($url, '//')) {
            $url = $siteScheme . ':' . $url;
        } elseif (str_starts_with($url, '/')) {
            if ($siteHost === '') {
                return null;
            }
            $url = $origin . $url;
        } elseif (!preg_match('/^https?:\/\//i', $url)) {
            if ($siteHost === '') {
                return null;
            }
            $url = rtrim($siteUrl, '/') . '/' . ltrim($url, '/');
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return ($scheme === 'http' || $scheme === 'https') ? $url : null;
    }

    private static function stringLength(string $text): int
    {
        return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    }

    private static function stringSlice(string $text, int $start, int $length): string
    {
        return function_exists('mb_substr') ? mb_substr($text, $start, $length, 'UTF-8') : substr($text, $start, $length);
    }
}
