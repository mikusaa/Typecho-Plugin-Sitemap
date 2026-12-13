<?php

declare(strict_types=1);

use TypechoPlugin\Sitemap\Builder\XmlSitemapBuilder;
use TypechoPlugin\Sitemap\Core\Config;
use TypechoPlugin\Sitemap\Core\SiteDataset;

return static function (TestRunner $t): void {
    $makeDataset = static function (int $postCount = 2): SiteDataset {
        $posts = [];
        for ($i = 1; $i <= $postCount; $i++) {
            $posts[] = [
                'cid' => $i,
                'title' => '文章 ' . $i,
                'slug' => 'post-' . $i,
                'permalink' => 'https://example.com/archives/' . $i . '/?a=1&b=2',
                'created' => 1765000000 + $i * 100,
                'modified' => 1765000000 + $i * 200,
                'categoryName' => '技术',
                'categorySlug' => 'tech',
                'text' => '',
                'images' => $i === 1 ? ['https://example.com/img/1.png?w=800&q=80'] : [],
            ];
        }

        return new SiteDataset(
            '测试博客',
            '站点描述',
            'https://example.com/',
            'https://example.com/sitemap.xml',
            'https://example.com/feed/',
            28800,
            1765001000,
            null,
            $posts,
            [
                [
                    'cid' => 99,
                    'title' => '关于',
                    'slug' => 'about',
                    'permalink' => "https://example.com/about.html\x07",
                    'created' => 1764000000,
                    'modified' => 1764500000,
                    'text' => '',
                    'images' => [],
                ],
            ],
            [
                [
                    'mid' => 1,
                    'name' => '技术',
                    'slug' => 'tech',
                    'description' => '',
                    'permalink' => 'https://example.com/category/tech/',
                    'count' => $postCount,
                    'lastModified' => 1765000400,
                ],
            ],
            []
        );
    };

    $t->test('XmlSitemapBuilder renders valid single urlset with zero XSLT and strict escaping', static function () use ($makeDataset): void {
        $dataset = $makeDataset(2);
        $config = Config::fromRaw([
            'xmlOptions' => ['includeImages'],
        ]);

        $builder = new XmlSitemapBuilder();
        $result = $builder->buildMain(
            $dataset,
            $config,
            static fn (string $type, int $page): string => "https://example.com/sitemap-{$type}-{$page}.xml"
        );

        assertFalse($result['isIndex']);
        assertSame(5, $result['totalUrls']);
        assertStringNotContains('xml-stylesheet', $result['xml']);
        assertStringNotContains('<changefreq>', $result['xml']);
        assertStringNotContains('<priority>', $result['xml']);
        assertStringContains('xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"', $result['xml']);
        assertStringContains('&amp;b=2', $result['xml']);
        assertStringContains('+08:00</lastmod>', $result['xml']);

        $xml = simplexml_load_string($result['xml']);
        assertTrue($xml instanceof \SimpleXMLElement, 'XML must parse strictly with SimpleXML');
        assertSame(5, count($xml->url));
    });

    $t->test('XmlSitemapBuilder outputs legacy fields only when explicitly enabled', static function () use ($makeDataset): void {
        $dataset = $makeDataset(1);
        $config = Config::fromRaw([
            'xmlOptions' => ['includeLegacyFields'],
        ]);

        $builder = new XmlSitemapBuilder();
        $result = $builder->buildMain(
            $dataset,
            $config,
            static fn (string $type, int $page): string => "https://example.com/sitemap-{$type}-{$page}.xml"
        );

        assertStringContains('<changefreq>', $result['xml']);
        assertStringContains('<priority>', $result['xml']);
    });

    $t->test('XmlSitemapBuilder switches to sitemapindex and serves shards with bounds checks', static function () use ($makeDataset): void {
        $dataset = $makeDataset(105);
        $config = Config::fromRaw([
            'sitemapMode' => Config::MODE_AUTO,
            'shardSize' => '100',
        ]);

        $builder = new XmlSitemapBuilder();
        $main = $builder->buildMain(
            $dataset,
            $config,
            static fn (string $type, int $page): string => "https://example.com/sitemap-{$type}-{$page}.xml"
        );

        assertTrue($main['isIndex']);
        assertStringContains('<sitemapindex', $main['xml']);
        assertStringContains('https://example.com/sitemap-posts-1.xml', $main['xml']);
        assertStringContains('https://example.com/sitemap-posts-2.xml', $main['xml']);

        $indexXml = simplexml_load_string($main['xml']);
        assertTrue($indexXml instanceof \SimpleXMLElement);

        $shard1 = $builder->buildShard($dataset, $config, 'posts', 1);
        $shard2 = $builder->buildShard($dataset, $config, 'posts', 2);
        $shard3 = $builder->buildShard($dataset, $config, 'posts', 3);

        assertTrue($shard1 !== null);
        assertTrue($shard2 !== null);
        assertSame(null, $shard3);

        $shard2Xml = simplexml_load_string($shard2['xml']);
        assertTrue($shard2Xml instanceof \SimpleXMLElement);
        assertSame(5, count($shard2Xml->url));
    });
};
