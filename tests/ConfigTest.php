<?php

declare(strict_types=1);

use TypechoPlugin\Sitemap\Core\Config;

return static function (TestRunner $t): void {
    $t->test('Config defaults and clamping', static function (): void {
        $cfg = Config::fromRaw([]);
        assertTrue($cfg->includeHome);
        assertTrue($cfg->includePosts);
        assertTrue($cfg->includePages);
        assertTrue($cfg->includeCategories);
        assertFalse($cfg->includeTags);
        assertSame(Config::MODE_AUTO, $cfg->sitemapMode);
        assertSame(1000, $cfg->shardSize);
        assertFalse($cfg->includeLegacyFields);
        assertTrue($cfg->enableLlmsTxt);
        assertFalse($cfg->enableLlmsFullTxt);
        assertSame(0, $cfg->llmsFullMaxPosts);
        assertFalse($cfg->enableHtmlSitemap);
        assertFalse($cfg->enableIndexNow);
        assertTrue($cfg->enableCache);
    });

    $t->test('Config parses exclusions and clamps extreme values', static function (): void {
        $cfg = Config::fromRaw([
            'sitemapMode' => 'invalid-mode',
            'shardSize' => '999999',
            'excludeCategorySlugs' => "notes, private，draft\nnotes",
            'excludePostCids' => '10, 20, abc, -5, 10',
            'excludePageSlugs' => 'links, guestbook',
            'cacheTtl' => '5',
            'httpCacheMaxAge' => '-10',
        ]);

        assertSame(Config::MODE_AUTO, $cfg->sitemapMode);
        assertSame(Config::MAX_SHARD_SIZE, $cfg->shardSize);
        assertSame(['notes', 'private', 'draft'], $cfg->excludeCategorySlugs);
        assertSame([10, 20], $cfg->excludePostCids);
        assertSame(['links', 'guestbook'], $cfg->excludePageSlugs);
        assertSame(60, $cfg->cacheTtl);
        assertSame(0, $cfg->httpCacheMaxAge);
    });

    $t->test('Config sanitizeForSave validates IndexNow key and endpoint', static function (): void {
        $threwKey = false;
        try {
            Config::sanitizeForSave([
                'indexNowOptions' => ['enableIndexNow'],
                'indexNowKey' => 'bad_key!',
            ]);
        } catch (\InvalidArgumentException $e) {
            $threwKey = true;
        }
        assertTrue($threwKey, 'Should reject invalid IndexNow key');

        $threwEndpoint = false;
        try {
            Config::sanitizeForSave([
                'indexNowEndpoint' => 'ftp://example.com/indexnow',
            ]);
        } catch (\InvalidArgumentException $e) {
            $threwEndpoint = true;
        }
        assertTrue($threwEndpoint, 'Should reject non-HTTP endpoint');

        $ok = Config::sanitizeForSave([
            'indexNowOptions' => ['enableIndexNow', 'indexNowSkipLocal'],
            'indexNowKey' => 'abcd1234-efgh5678',
            'indexNowEndpoint' => 'https://api.indexnow.org/indexnow',
        ]);
        assertSame('abcd1234-efgh5678', $ok['indexNowKey']);
    });
};
