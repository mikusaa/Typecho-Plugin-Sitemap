<?php

declare(strict_types=1);

namespace TypechoPlugin\Sitemap\Builder;

use TypechoPlugin\Sitemap\Core\Config;
use TypechoPlugin\Sitemap\Core\SiteDataset;

/**
 * Standards-compliant XML Sitemap (0.9) and Sitemap Index builder without XSLT.
 */
final class XmlSitemapBuilder
{
    private const SITEMAP_NS = 'http://www.sitemaps.org/schemas/sitemap/0.9';
    private const IMAGE_NS = 'http://www.google.com/schemas/sitemap-image/1.1';

    /**
     * Build the root /sitemap.xml document (either <urlset> or <sitemapindex>).
     *
     * @param callable(string, int): string $shardUrlGenerator Receives ($type, $page) and returns full shard URL
     * @return array{xml: string, lastModified: int, isIndex: bool, totalUrls: int}
     */
    public function buildMain(SiteDataset $dataset, Config $config, callable $shardUrlGenerator): array
    {
        $groups = $this->collectGroups($dataset, $config);
        $totalUrls = 0;
        $maxLastMod = $dataset->homeLastModified;

        foreach ($groups as $entries) {
            $totalUrls += count($entries);
            foreach ($entries as $entry) {
                if ($entry['lastmod'] > $maxLastMod) {
                    $maxLastMod = $entry['lastmod'];
                }
            }
        }

        $useIndex = $this->shouldUseIndex($config, $totalUrls);

        if ($useIndex) {
            $shards = [];
            foreach ($groups as $type => $entries) {
                if ($entries === []) {
                    continue;
                }
                $chunks = array_chunk($entries, $config->shardSize);
                foreach ($chunks as $idx => $chunk) {
                    $chunkLastMod = 0;
                    foreach ($chunk as $item) {
                        if ($item['lastmod'] > $chunkLastMod) {
                            $chunkLastMod = $item['lastmod'];
                        }
                    }
                    $shards[] = [
                        'loc' => $shardUrlGenerator($type, $idx + 1),
                        'lastmod' => $chunkLastMod > 0 ? $chunkLastMod : $dataset->homeLastModified,
                    ];
                }
            }

            return [
                'xml' => $this->renderSitemapIndex($shards, $dataset->timezoneOffset),
                'lastModified' => $maxLastMod,
                'isIndex' => true,
                'totalUrls' => $totalUrls,
            ];
        }

        $flatEntries = [];
        foreach ($groups as $entries) {
            foreach ($entries as $entry) {
                $flatEntries[] = $entry;
            }
        }

        return [
            'xml' => $this->renderUrlSet($flatEntries, $dataset->timezoneOffset, $config->includeImages, $config->includeLegacyFields),
            'lastModified' => $maxLastMod,
            'isIndex' => false,
            'totalUrls' => $totalUrls,
        ];
    }

    /**
     * Build a specific shard (/sitemap-{type}-{page}.xml). Returns null if out of bounds.
     *
     * @return array{xml: string, lastModified: int}|null
     */
    public function buildShard(SiteDataset $dataset, Config $config, string $type, int $page): ?array
    {
        if ($page < 1) {
            return null;
        }

        $groups = $this->collectGroups($dataset, $config);
        if (!isset($groups[$type]) || $groups[$type] === []) {
            return null;
        }

        $chunks = array_chunk($groups[$type], $config->shardSize);
        if (!isset($chunks[$page - 1])) {
            return null;
        }

        $entries = $chunks[$page - 1];
        $maxLastMod = $dataset->homeLastModified;
        foreach ($entries as $entry) {
            if ($entry['lastmod'] > $maxLastMod) {
                $maxLastMod = $entry['lastmod'];
            }
        }

        return [
            'xml' => $this->renderUrlSet($entries, $dataset->timezoneOffset, $config->includeImages, $config->includeLegacyFields),
            'lastModified' => $maxLastMod,
        ];
    }

    /**
     * Group entries by shard type in deterministic order.
     *
     * @return array<string, array<int, array{loc: string, lastmod: int, changefreq: string, priority: string, images: string[]}>>
     */
    private function collectGroups(SiteDataset $dataset, Config $config): array
    {
        $groups = [
            'pages' => [],
            'posts' => [],
            'categories' => [],
            'tags' => [],
        ];

        if ($config->includeHome) {
            $groups['pages'][] = [
                'loc' => $dataset->siteUrl,
                'lastmod' => $dataset->homeLastModified,
                'changefreq' => 'daily',
                'priority' => '1.0',
                'images' => [],
            ];
        }

        if ($config->includePages) {
            foreach ($dataset->pages as $page) {
                $groups['pages'][] = [
                    'loc' => $page['permalink'],
                    'lastmod' => $page['modified'],
                    'changefreq' => 'monthly',
                    'priority' => '0.7',
                    'images' => $page['images'],
                ];
            }
        }

        if ($config->includePosts) {
            foreach ($dataset->posts as $post) {
                $groups['posts'][] = [
                    'loc' => $post['permalink'],
                    'lastmod' => $post['modified'],
                    'changefreq' => 'weekly',
                    'priority' => '0.8',
                    'images' => $post['images'],
                ];
            }
        }

        if ($config->includeCategories) {
            foreach ($dataset->categories as $category) {
                $groups['categories'][] = [
                    'loc' => $category['permalink'],
                    'lastmod' => $category['lastModified'],
                    'changefreq' => 'weekly',
                    'priority' => '0.5',
                    'images' => [],
                ];
            }
        }

        if ($config->includeTags) {
            foreach ($dataset->tags as $tag) {
                $groups['tags'][] = [
                    'loc' => $tag['permalink'],
                    'lastmod' => $tag['lastModified'],
                    'changefreq' => 'monthly',
                    'priority' => '0.4',
                    'images' => [],
                ];
            }
        }

        return $groups;
    }

    private function shouldUseIndex(Config $config, int $totalUrls): bool
    {
        if ($totalUrls > Config::MAX_SHARD_SIZE) {
            return true;
        }
        if ($config->sitemapMode === Config::MODE_INDEX) {
            return true;
        }
        if ($config->sitemapMode === Config::MODE_SINGLE) {
            return false;
        }

        return $totalUrls > $config->shardSize;
    }

    /**
     * @param array<int, array{loc: string, lastmod: int}> $shards
     */
    private function renderSitemapIndex(array $shards, int $timezoneOffset): string
    {
        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<sitemapindex xmlns="' . self::SITEMAP_NS . '">',
        ];

        foreach ($shards as $shard) {
            $lines[] = '  <sitemap>';
            $lines[] = '    <loc>' . self::escapeXml($shard['loc']) . '</loc>';
            $lines[] = '    <lastmod>' . SiteDataset::formatIso8601($shard['lastmod'], $timezoneOffset) . '</lastmod>';
            $lines[] = '  </sitemap>';
        }

        $lines[] = '</sitemapindex>';
        return implode("\n", $lines) . "\n";
    }

    /**
     * @param array<int, array{loc: string, lastmod: int, changefreq: string, priority: string, images: string[]}> $entries
     */
    private function renderUrlSet(
        array $entries,
        int $timezoneOffset,
        bool $includeImages,
        bool $includeLegacyFields
    ): string {
        $hasAnyImages = false;
        if ($includeImages) {
            foreach ($entries as $entry) {
                if ($entry['images'] !== []) {
                    $hasAnyImages = true;
                    break;
                }
            }
        }

        $rootAttrs = 'xmlns="' . self::SITEMAP_NS . '"';
        if ($hasAnyImages) {
            $rootAttrs .= ' xmlns:image="' . self::IMAGE_NS . '"';
        }

        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset ' . $rootAttrs . '>',
        ];

        foreach ($entries as $entry) {
            $lines[] = '  <url>';
            $lines[] = '    <loc>' . self::escapeXml($entry['loc']) . '</loc>';
            $lines[] = '    <lastmod>' . SiteDataset::formatIso8601($entry['lastmod'], $timezoneOffset) . '</lastmod>';

            if ($includeLegacyFields) {
                $lines[] = '    <changefreq>' . $entry['changefreq'] . '</changefreq>';
                $lines[] = '    <priority>' . $entry['priority'] . '</priority>';
            }

            if ($includeImages && $entry['images'] !== []) {
                foreach ($entry['images'] as $imageUrl) {
                    $lines[] = '    <image:image>';
                    $lines[] = '      <image:loc>' . self::escapeXml($imageUrl) . '</image:loc>';
                    $lines[] = '    </image:image>';
                }
            }

            $lines[] = '  </url>';
        }

        $lines[] = '</urlset>';
        return implode("\n", $lines) . "\n";
    }

    /**
     * Strip XML 1.0 illegal control characters and apply strict XML entity escaping.
     */
    public static function escapeXml(string $value): string
    {
        $cleaned = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
        return htmlspecialchars($cleaned, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
