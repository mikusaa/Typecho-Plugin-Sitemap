<?php

declare(strict_types=1);

use TypechoPlugin\Sitemap\Builder\HtmlSitemapBuilder;
use TypechoPlugin\Sitemap\Builder\LlmsTxtBuilder;
use TypechoPlugin\Sitemap\Core\Config;
use TypechoPlugin\Sitemap\Core\SiteDataset;

return static function (TestRunner $t): void {
    $dataset = new SiteDataset(
        'Himiku <Blog>',
        '个人技术博客与故障排查笔记',
        'https://example.com/',
        'https://example.com/sitemap.xml',
        'https://example.com/feed/',
        28800,
        1765500000,
        null,
        [
            [
                'cid' => 1,
                'title' => 'Nginx [调优] 指南',
                'slug' => 'nginx-tuning',
                'permalink' => 'https://example.com/archives/1/',
                'created' => 1765400000,
                'modified' => 1765500000,
                'categoryName' => '运维',
                'categorySlug' => 'ops',
                'text' => "<!--markdown--># 正文\n\n介绍反向代理与缓存配置。",
                'images' => [],
            ],
            [
                'cid' => 2,
                'title' => '未分类随笔',
                'slug' => 'misc-note',
                'permalink' => 'https://example.com/archives/2/',
                'created' => 1765300000,
                'modified' => 1765300000,
                'categoryName' => '',
                'categorySlug' => '',
                'text' => '一条随笔。',
                'images' => [],
            ],
            [
                'cid' => 3,
                'title' => '较早的笔记',
                'slug' => 'old-note',
                'permalink' => 'https://example.com/archives/3/',
                'created' => 1765200000,
                'modified' => 1765200000,
                'categoryName' => '运维',
                'categorySlug' => 'ops',
                'text' => '早期内容。',
                'images' => [],
            ],
        ],
        [
            [
                'cid' => 10,
                'title' => '关于本站',
                'slug' => 'about',
                'permalink' => 'https://example.com/about.html',
                'created' => 1764000000,
                'modified' => 1764500000,
                'text' => '本站专注于 Linux 与自建服务。',
                'images' => [],
            ],
        ],
        [
            [
                'mid' => 1,
                'name' => '运维',
                'slug' => 'ops',
                'description' => '',
                'permalink' => 'https://example.com/category/ops/',
                'count' => 2,
                'lastModified' => 1765500000,
            ],
        ],
        [
            [
                'mid' => 2,
                'name' => 'Nginx',
                'slug' => 'nginx',
                'permalink' => 'https://example.com/tag/nginx/',
                'count' => 1,
                'lastModified' => 1765500000,
            ],
        ]
    );

    $t->test('LlmsTxtBuilder builds grouped summary and truncates to llmsMaxPosts', static function () use ($dataset): void {
        $config = Config::fromRaw([
            'llmsOptions' => ['enableLlmsTxt', 'enableLlmsFullTxt'],
            'llmsIntro' => '面向开发者与 AI 的站内索引。',
            'llmsMaxPosts' => '2',
            'llmsExcerptLength' => '60',
        ]);

        $output = (new LlmsTxtBuilder())->buildSummary($dataset, $config);
        assertStringContains('# Himiku <Blog>', $output);
        assertStringContains('> 面向开发者与 AI 的站内索引。', $output);
        assertStringContains('- Full: https://example.com/llms-full.txt', $output);
        assertStringContains('## Pages', $output);
        assertStringContains('## 运维', $output);
        assertStringContains('Nginx \[调优\] 指南', $output);
        assertStringContains('## Uncategorized', $output);
        assertStringContains('## Optional', $output);
        assertStringNotContains('较早的笔记', $output);
    });

    $t->test('LlmsTxtBuilder builds full markdown export (all posts when 0, bounded when positive)', static function () use ($dataset): void {
        $allConfig = Config::fromRaw([
            'llmsFullMaxPosts' => '0',
        ]);
        $allOutput = (new LlmsTxtBuilder())->buildFull($dataset, $allConfig);
        assertStringContains('## 关于本站', $allOutput);
        assertStringContains('## Nginx [调优] 指南', $allOutput);
        assertStringContains('## 未分类随笔', $allOutput);
        assertStringContains('## 较早的笔记', $allOutput);

        $boundedConfig = Config::fromRaw([
            'llmsFullMaxPosts' => '1',
        ]);
        $boundedOutput = (new LlmsTxtBuilder())->buildFull($dataset, $boundedConfig);
        assertStringContains('## 关于本站', $boundedOutput);
        assertStringContains('## Nginx [调优] 指南', $boundedOutput);
        assertStringContains('介绍反向代理与缓存配置。', $boundedOutput);
        assertStringNotContains('未分类随笔', $boundedOutput);
    });

    $t->test('HtmlSitemapBuilder renders escaped semantic HTML sitemap', static function () use ($dataset): void {
        $html = (new HtmlSitemapBuilder())->build($dataset);
        assertStringContains('<!DOCTYPE html>', $html);
        assertStringContains('Himiku &lt;Blog&gt;', $html);
        assertStringContains('文章归档 (3)', $html);
        assertStringContains('标签 (1)', $html);
        assertStringContains('prefers-color-scheme:dark', $html);
    });
};
