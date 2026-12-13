<?php

declare(strict_types=1);

namespace TypechoPlugin\Sitemap\Builder;

use TypechoPlugin\Sitemap\Core\SiteDataset;

/**
 * Generates a lightweight, zero-dependency semantic HTML sitemap (/sitemap.html).
 */
final class HtmlSitemapBuilder
{
    public function build(SiteDataset $dataset): string
    {
        $title = self::e($dataset->siteTitle);
        $description = self::e($dataset->siteDescription);
        $siteUrl = self::e($dataset->siteUrl);
        $sitemapUrl = self::e($dataset->sitemapUrl);
        $updated = self::e(SiteDataset::formatIso8601($dataset->homeLastModified, $dataset->timezoneOffset));

        $postCount = count($dataset->posts);
        $pageCount = count($dataset->pages);
        $categoryCount = count($dataset->categories);
        $tagCount = count($dataset->tags);

        // Group posts by category for human browsing.
        /** @var array<string, array{name: string, permalink: string, posts: array<int, array<string, mixed>>}> $grouped */
        $grouped = [];
        foreach ($dataset->categories as $cat) {
            $grouped[$cat['slug']] = [
                'name' => $cat['name'],
                'permalink' => $cat['permalink'],
                'posts' => [],
            ];
        }
        $uncategorized = [];
        foreach ($dataset->posts as $post) {
            $slug = $post['categorySlug'];
            if ($slug !== '' && isset($grouped[$slug])) {
                $grouped[$slug]['posts'][] = $post;
            } else {
                $uncategorized[] = $post;
            }
        }

        $sections = [];

        if ($dataset->pages !== []) {
            $items = [];
            foreach ($dataset->pages as $page) {
                $date = self::e(SiteDataset::formatDate($page['modified'], $dataset->timezoneOffset));
                $items[] = sprintf(
                    '<li><a href="%s">%s</a><time datetime="%s">%s</time></li>',
                    self::e($page['permalink']),
                    self::e($page['title']),
                    self::e(SiteDataset::formatIso8601($page['modified'], $dataset->timezoneOffset)),
                    $date
                );
            }
            $sections[] = '<section id="pages"><h2>独立页面 (' . $pageCount . ')</h2><ul class="entry-list">' . implode("\n", $items) . '</ul></section>';
        }

        $postBlocks = [];
        foreach ($grouped as $bucket) {
            if ($bucket['posts'] === []) {
                continue;
            }
            $items = [];
            foreach ($bucket['posts'] as $post) {
                $date = self::e(SiteDataset::formatDate((int) $post['created'], $dataset->timezoneOffset));
                $items[] = sprintf(
                    '<li><a href="%s">%s</a><time datetime="%s">%s</time></li>',
                    self::e((string) $post['permalink']),
                    self::e((string) $post['title']),
                    self::e(SiteDataset::formatIso8601((int) $post['created'], $dataset->timezoneOffset)),
                    $date
                );
            }
            $postBlocks[] = sprintf(
                '<div class="cat-group"><h3><a href="%s">%s</a> <span>(%d)</span></h3><ul class="entry-list">%s</ul></div>',
                self::e($bucket['permalink']),
                self::e($bucket['name']),
                count($bucket['posts']),
                implode("\n", $items)
            );
        }

        if ($uncategorized !== []) {
            $items = [];
            foreach ($uncategorized as $post) {
                $date = self::e(SiteDataset::formatDate((int) $post['created'], $dataset->timezoneOffset));
                $items[] = sprintf(
                    '<li><a href="%s">%s</a><time datetime="%s">%s</time></li>',
                    self::e((string) $post['permalink']),
                    self::e((string) $post['title']),
                    self::e(SiteDataset::formatIso8601((int) $post['created'], $dataset->timezoneOffset)),
                    $date
                );
            }
            $postBlocks[] = '<div class="cat-group"><h3>未分类 <span>(' . count($uncategorized) . ')</span></h3><ul class="entry-list">' . implode("\n", $items) . '</ul></div>';
        }

        if ($postBlocks !== []) {
            $sections[] = '<section id="posts"><h2>文章归档 (' . $postCount . ')</h2>' . implode("\n", $postBlocks) . '</section>';
        }

        if ($dataset->tags !== []) {
            $chips = [];
            foreach ($dataset->tags as $tag) {
                $chips[] = sprintf(
                    '<a class="tag-chip" href="%s">%s <span>%d</span></a>',
                    self::e($tag['permalink']),
                    self::e($tag['name']),
                    $tag['count']
                );
            }
            $sections[] = '<section id="tags"><h2>标签 (' . $tagCount . ')</h2><div class="tag-cloud">' . implode("\n", $chips) . '</div></section>';
        }

        $bodyContent = implode("\n", $sections);

        return <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>站点地图 - {$title}</title>
<style>
:root{color-scheme:light dark;--bg:#ffffff;--fg:#18181b;--muted:#71717a;--border:#e4e4e7;--accent:#2563eb;--chip:#f4f4f5}
@media (prefers-color-scheme:dark){:root{--bg:#09090b;--fg:#f4f4f5;--muted:#a1a1aa;--border:#27272a;--accent:#60a5fa;--chip:#18181b}}
*{box-sizing:border-box}
body{margin:0;padding:2rem 1.25rem 4rem;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;line-height:1.6;background:var(--bg);color:var(--fg)}
main{max-width:860px;margin:0 auto}
header{padding-bottom:1.25rem;border-bottom:1px solid var(--border);margin-bottom:2rem}
h1{margin:0 0 .35rem;font-size:1.75rem;line-height:1.25}
.desc{margin:0 0 .75rem;color:var(--muted)}
.meta{display:flex;flex-wrap:wrap;gap:.75rem 1.25rem;font-size:.875rem;color:var(--muted)}
.meta a{color:var(--accent);text-decoration:none}
.meta a:hover{text-decoration:underline}
section{margin-bottom:2.25rem}
h2{font-size:1.25rem;margin:0 0 1rem;padding-bottom:.4rem;border-bottom:1px solid var(--border)}
h3{font-size:1rem;margin:1.25rem 0 .5rem}
h3 a{color:var(--fg);text-decoration:none}
h3 a:hover{color:var(--accent)}
h3 span{font-weight:400;color:var(--muted);font-size:.875rem}
.entry-list{list-style:none;padding:0;margin:0}
.entry-list li{display:flex;justify-content:space-between;align-items:baseline;gap:1rem;padding:.35rem 0;border-bottom:1px dashed var(--border)}
.entry-list li:last-child{border-bottom:none}
.entry-list a{color:var(--fg);text-decoration:none;word-break:break-word}
.entry-list a:hover{color:var(--accent);text-decoration:underline}
.entry-list time{flex-shrink:0;font-size:.8125rem;color:var(--muted);font-variant-numeric:tabular-nums}
.tag-cloud{display:flex;flex-wrap:wrap;gap:.5rem}
.tag-chip{display:inline-flex;align-items:center;gap:.35rem;padding:.25rem .65rem;border-radius:999px;background:var(--chip);border:1px solid var(--border);color:var(--fg);text-decoration:none;font-size:.85rem}
.tag-chip:hover{border-color:var(--accent);color:var(--accent)}
.tag-chip span{color:var(--muted);font-size:.75rem}
footer{margin-top:3rem;padding-top:1rem;border-top:1px solid var(--border);font-size:.8125rem;color:var(--muted)}
footer a{color:var(--accent);text-decoration:none}
</style>
</head>
<body>
<main>
<header>
  <h1><a href="{$siteUrl}" style="color:inherit;text-decoration:none">{$title}</a> — 站点地图</h1>
  <p class="desc">{$description}</p>
  <div class="meta">
    <span>文章 {$postCount}</span>
    <span>页面 {$pageCount}</span>
    <span>分类 {$categoryCount}</span>
    <span>标签 {$tagCount}</span>
    <a href="{$sitemapUrl}">XML Sitemap</a>
    <a href="{$siteUrl}">返回首页</a>
  </div>
</header>
{$bodyContent}
<footer>最近更新：{$updated}</footer>
</main>
</body>
</html>

HTML;
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
