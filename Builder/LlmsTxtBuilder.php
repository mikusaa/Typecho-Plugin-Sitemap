<?php

declare(strict_types=1);

namespace TypechoPlugin\Sitemap\Builder;

use TypechoPlugin\Sitemap\Core\Config;
use TypechoPlugin\Sitemap\Core\SiteDataset;
use TypechoPlugin\Sitemap\Util\ContentParser;

/**
 * Generates /llms.txt and optional /llms-full.txt following the llmstxt.org specification.
 */
final class LlmsTxtBuilder
{
    /**
     * Build the concise AI discovery index (/llms.txt).
     */
    public function buildSummary(SiteDataset $dataset, Config $config): string
    {
        $lines = [];
        $lines[] = '# ' . self::escapeInline($dataset->siteTitle);
        $lines[] = '';

        $intro = $config->llmsIntro !== '' ? $config->llmsIntro : $dataset->siteDescription;
        if ($intro !== '') {
            foreach (preg_split('/\r\n|\r|\n/', trim($intro)) ?: [] as $introLine) {
                $lines[] = '> ' . trim($introLine);
            }
            $lines[] = '';
        }

        $lines[] = '- Canonical: ' . $dataset->siteUrl;
        $lines[] = '- Sitemap: ' . $dataset->sitemapUrl;
        if ($config->enableLlmsFullTxt) {
            $llmsFullUrl = (string) preg_replace('#sitemap\.xml$#', 'llms-full.txt', $dataset->sitemapUrl);
            if ($llmsFullUrl !== $dataset->sitemapUrl) {
                $lines[] = '- Full: ' . $llmsFullUrl;
            }
        }
        if ($dataset->feedUrl !== '') {
            $lines[] = '- RSS: ' . $dataset->feedUrl;
        }
        $lines[] = '- Updated: ' . SiteDataset::formatIso8601($dataset->homeLastModified, $dataset->timezoneOffset);
        $lines[] = '';

        if ($dataset->pages !== []) {
            $lines[] = '## Pages';
            $lines[] = '';
            foreach ($dataset->pages as $page) {
                $excerpt = ContentParser::extractExcerpt($page['text'], $config->llmsExcerptLength);
                $entry = '- [' . self::escapeLinkLabel($page['title']) . '](' . $page['permalink'] . ')';
                if ($excerpt !== '') {
                    $entry .= ': ' . $excerpt;
                }
                $lines[] = $entry;
            }
            $lines[] = '';
        }

        $totalPosts = count($dataset->posts);
        $selectedPosts = ($config->llmsMaxPosts > 0 && $totalPosts > $config->llmsMaxPosts)
            ? array_slice($dataset->posts, 0, $config->llmsMaxPosts)
            : $dataset->posts;

        // Group selected posts by primary category while preserving Typecho category order.
        /** @var array<string, array{name: string, posts: array<int, array<string, mixed>>}> $grouped */
        $grouped = [];
        foreach ($dataset->categories as $cat) {
            $grouped[$cat['slug']] = [
                'name' => $cat['name'],
                'posts' => [],
            ];
        }

        $uncategorized = [];
        foreach ($selectedPosts as $post) {
            $slug = $post['categorySlug'];
            if ($slug !== '' && isset($grouped[$slug])) {
                $grouped[$slug]['posts'][] = $post;
            } else {
                $uncategorized[] = $post;
            }
        }

        foreach ($grouped as $bucket) {
            if ($bucket['posts'] === []) {
                continue;
            }
            $lines[] = '## ' . self::escapeInline($bucket['name']);
            $lines[] = '';
            foreach ($bucket['posts'] as $post) {
                $lines[] = $this->formatPostLine($post, $dataset->timezoneOffset, $config->llmsExcerptLength);
            }
            $lines[] = '';
        }

        if ($uncategorized !== []) {
            $lines[] = '## Uncategorized';
            $lines[] = '';
            foreach ($uncategorized as $post) {
                $lines[] = $this->formatPostLine($post, $dataset->timezoneOffset, $config->llmsExcerptLength);
            }
            $lines[] = '';
        }

        if ($config->llmsMaxPosts > 0 && $totalPosts > $config->llmsMaxPosts) {
            $lines[] = '## Optional';
            $lines[] = '';
            $lines[] = sprintf(
                '- [Full XML Sitemap](%s): Showing latest %d of %d posts; see sitemap for complete index.',
                $dataset->sitemapUrl,
                $config->llmsMaxPosts,
                $totalPosts
            );
            $lines[] = '';
        }

        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * Build the full cleaned Markdown export (/llms-full.txt) bounded by llmsFullMaxPosts.
     */
    public function buildFull(SiteDataset $dataset, Config $config): string
    {
        $lines = [];
        $lines[] = '# ' . self::escapeInline($dataset->siteTitle);
        $lines[] = '';

        $intro = $config->llmsIntro !== '' ? $config->llmsIntro : $dataset->siteDescription;
        if ($intro !== '') {
            $lines[] = '> ' . trim($intro);
            $lines[] = '';
        }

        $lines[] = '- Canonical: ' . $dataset->siteUrl;
        $lines[] = '- Sitemap: ' . $dataset->sitemapUrl;
        $lines[] = '- Updated: ' . SiteDataset::formatIso8601($dataset->homeLastModified, $dataset->timezoneOffset);
        $lines[] = '';

        foreach ($dataset->pages as $page) {
            $lines[] = '---';
            $lines[] = '';
            $lines[] = '## ' . self::escapeInline($page['title']);
            $lines[] = '';
            $lines[] = '- URL: ' . $page['permalink'];
            $lines[] = '- Type: Page';
            $lines[] = '- Updated: ' . SiteDataset::formatIso8601($page['modified'], $dataset->timezoneOffset);
            $lines[] = '';
            $body = ContentParser::toCleanMarkdown($page['text']);
            if ($body !== '') {
                $lines[] = $body;
                $lines[] = '';
            }
        }

        $selectedPosts = ($config->llmsFullMaxPosts > 0 && count($dataset->posts) > $config->llmsFullMaxPosts)
            ? array_slice($dataset->posts, 0, $config->llmsFullMaxPosts)
            : $dataset->posts;
        foreach ($selectedPosts as $post) {
            $lines[] = '---';
            $lines[] = '';
            $lines[] = '## ' . self::escapeInline($post['title']);
            $lines[] = '';
            $lines[] = '- URL: ' . $post['permalink'];
            if ($post['categoryName'] !== '') {
                $lines[] = '- Category: ' . self::escapeInline($post['categoryName']);
            }
            $lines[] = '- Published: ' . SiteDataset::formatIso8601($post['created'], $dataset->timezoneOffset);
            $lines[] = '- Updated: ' . SiteDataset::formatIso8601($post['modified'], $dataset->timezoneOffset);
            $lines[] = '';
            $body = ContentParser::toCleanMarkdown($post['text']);
            if ($body !== '') {
                $lines[] = $body;
                $lines[] = '';
            }
        }

        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * @param array<string, mixed> $post
     */
    private function formatPostLine(array $post, int $timezoneOffset, int $excerptLength): string
    {
        $date = SiteDataset::formatDate((int) $post['created'], $timezoneOffset);
        $line = '- [' . self::escapeLinkLabel((string) $post['title']) . '](' . $post['permalink'] . ') (' . $date . ')';
        $excerpt = ContentParser::extractExcerpt((string) $post['text'], $excerptLength);
        if ($excerpt !== '') {
            $line .= ': ' . $excerpt;
        }

        return $line;
    }

    private static function escapeInline(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private static function escapeLinkLabel(string $label): string
    {
        $clean = self::escapeInline($label);
        return str_replace(['[', ']'], ['\[', '\]'], $clean);
    }
}
