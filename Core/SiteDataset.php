<?php

declare(strict_types=1);

namespace TypechoPlugin\Sitemap\Core;

/**
 * Immutable dataset transferred from Repository to protocol builders.
 *
 * Keeps Builders completely decoupled from Typecho DB / Widget internals
 * so every output format can be tested deterministically in pure PHP CLI.
 */
final class SiteDataset
{
    public string $siteTitle;
    public string $siteDescription;
    public string $siteUrl;
    public string $sitemapUrl;
    public string $feedUrl;
    public int $timezoneOffset;
    public int $homeLastModified;
    public ?int $nextScheduledTimestamp;

    /**
     * @var array<int, array{
     *     cid: int,
     *     title: string,
     *     slug: string,
     *     permalink: string,
     *     created: int,
     *     modified: int,
     *     categoryName: string,
     *     categorySlug: string,
     *     text: string,
     *     images: string[]
     * }>
     */
    public array $posts;

    /**
     * @var array<int, array{
     *     cid: int,
     *     title: string,
     *     slug: string,
     *     permalink: string,
     *     created: int,
     *     modified: int,
     *     text: string,
     *     images: string[]
     * }>
     */
    public array $pages;

    /**
     * @var array<int, array{
     *     mid: int,
     *     name: string,
     *     slug: string,
     *     description: string,
     *     permalink: string,
     *     count: int,
     *     lastModified: int
     * }>
     */
    public array $categories;

    /**
     * @var array<int, array{
     *     mid: int,
     *     name: string,
     *     slug: string,
     *     permalink: string,
     *     count: int,
     *     lastModified: int
     * }>
     */
    public array $tags;

    /**
     * @param array<int, array{cid: int, title: string, slug: string, permalink: string, created: int, modified: int, categoryName: string, categorySlug: string, text: string, images: string[]}> $posts
     * @param array<int, array{cid: int, title: string, slug: string, permalink: string, created: int, modified: int, text: string, images: string[]}> $pages
     * @param array<int, array{mid: int, name: string, slug: string, description: string, permalink: string, count: int, lastModified: int}> $categories
     * @param array<int, array{mid: int, name: string, slug: string, permalink: string, count: int, lastModified: int}> $tags
     */
    public function __construct(
        string $siteTitle,
        string $siteDescription,
        string $siteUrl,
        string $sitemapUrl,
        string $feedUrl,
        int $timezoneOffset,
        int $homeLastModified,
        ?int $nextScheduledTimestamp,
        array $posts,
        array $pages,
        array $categories,
        array $tags
    ) {
        $this->siteTitle = $siteTitle;
        $this->siteDescription = $siteDescription;
        $this->siteUrl = $siteUrl;
        $this->sitemapUrl = $sitemapUrl;
        $this->feedUrl = $feedUrl;
        $this->timezoneOffset = $timezoneOffset;
        $this->homeLastModified = $homeLastModified;
        $this->nextScheduledTimestamp = $nextScheduledTimestamp;
        $this->posts = $posts;
        $this->pages = $pages;
        $this->categories = $categories;
        $this->tags = $tags;
    }

    /**
     * Format a Unix timestamp into RFC 3339 / W3C ISO 8601 with site timezone offset.
     */
    public static function formatIso8601(int $timestamp, int $timezoneOffset): string
    {
        $sign = $timezoneOffset >= 0 ? '+' : '-';
        $absOffset = abs($timezoneOffset);
        $hours = intdiv($absOffset, 3600);
        $minutes = intdiv($absOffset % 3600, 60);

        $tz = sprintf('%s%02d:%02d', $sign, $hours, $minutes);
        return gmdate('Y-m-d\TH:i:s', $timestamp + $timezoneOffset) . $tz;
    }

    public static function formatDate(int $timestamp, int $timezoneOffset): string
    {
        return gmdate('Y-m-d', $timestamp + $timezoneOffset);
    }
}
