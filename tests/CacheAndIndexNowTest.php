<?php

declare(strict_types=1);

use TypechoPlugin\Sitemap\Core\CacheStore;
use TypechoPlugin\Sitemap\Core\Config;
use TypechoPlugin\Sitemap\IndexNow\IndexNowClient;
use TypechoPlugin\Sitemap\IndexNow\PushLogStore;

return static function (TestRunner $t): void {
    $t->test('CacheStore atomic write, scheduled-post early expiration, and invalidateAll', static function (): void {
        $tmpDir = sys_get_temp_dir() . '/te_sitemap_cache_' . bin2hex(random_bytes(4));
        $store = new CacheStore($tmpDir);

        try {
            $now = 1765500000;
            // TTL is 3600s, but next scheduled post publishes in 300s.
            $entry = $store->set('sitemap_main', '<urlset/>', $now - 60, 3600, $now + 300, $now);
            assertSame($now + 300, $entry['expiresAt']);

            $hit = $store->get('sitemap_main', $now + 299);
            assertTrue($hit !== null);
            assertSame('<urlset/>', $hit['body']);

            $expired = $store->get('sitemap_main', $now + 300);
            assertSame(null, $expired);

            // Guard files exist
            assertTrue(is_file($tmpDir . '/.htaccess'));
            assertTrue(is_file($tmpDir . '/index.html'));

            // Non-.cache JSON file should survive invalidateAll()
            file_put_contents($tmpDir . '/indexnow-log.json', '[]');
            $removed = $store->invalidateAll();
            assertSame(1, $removed);
            assertTrue(is_file($tmpDir . '/indexnow-log.json'));
        } finally {
            foreach (glob($tmpDir . '/{*,.[!.]*}', GLOB_BRACE) ?: [] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            @rmdir($tmpDir);
        }
    });

    $t->test('IndexNowClient submits valid payload, handles errors, skips localhost, and logs results', static function (): void {
        $tmpDir = sys_get_temp_dir() . '/te_sitemap_in_' . bin2hex(random_bytes(4));
        $logStore = new PushLogStore($tmpDir);

        try {
            $capturedEndpoint = '';
            $capturedPayload = '';

            $client = new IndexNowClient($logStore, static function (string $endpoint, string $payload) use (&$capturedEndpoint, &$capturedPayload): array {
                $capturedEndpoint = $endpoint;
                $capturedPayload = $payload;
                return ['status' => 202, 'error' => ''];
            });

            $config = Config::fromRaw([
                'indexNowOptions' => ['enableIndexNow', 'indexNowSkipLocal'],
                'indexNowKey' => '0123456789abcdef0123456789abcdef',
                'indexNowEndpoint' => 'https://api.indexnow.org/indexnow',
            ]);

            // Skips localhost when indexNowSkipLocal is true
            $localRes = $client->submit(
                $config,
                'http://localhost:8090/',
                'http://localhost:8090/0123456789abcdef0123456789abcdef.txt',
                ['http://localhost:8090/archives/1/'],
                'publish'
            );
            assertFalse($localRes['ok']);
            assertSame('skipped', $localRes['status']);
            assertSame('', $capturedEndpoint);

            // Sends valid JSON payload for public host
            $pubRes = $client->submit(
                $config,
                'https://himiku.com/',
                'https://himiku.com/0123456789abcdef0123456789abcdef.txt',
                ['https://himiku.com/archives/42/', 'https://himiku.com/archives/42/'],
                'publish'
            );
            assertTrue($pubRes['ok']);
            assertSame(202, $pubRes['httpCode']);
            assertSame('https://api.indexnow.org/indexnow', $capturedEndpoint);

            $decoded = json_decode($capturedPayload, true);
            assertSame('himiku.com', $decoded['host']);
            assertSame('0123456789abcdef0123456789abcdef', $decoded['key']);
            assertSame(['https://himiku.com/archives/42/'], $decoded['urlList']);

            // Error transport never throws and records failure
            $failClient = new IndexNowClient($logStore, static fn (): array => ['status' => 422, 'error' => '']);
            $failRes = $failClient->submit(
                $config,
                'https://himiku.com/',
                'https://himiku.com/0123456789abcdef0123456789abcdef.txt',
                ['https://himiku.com/archives/43/'],
                'publish'
            );
            assertFalse($failRes['ok']);
            assertSame(422, $failRes['httpCode']);

            $logs = $logStore->recent();
            assertSame(3, count($logs));
            assertSame('error', $logs[0]['status']);
            assertSame('ok', $logs[1]['status']);
            assertSame('skipped', $logs[2]['status']);
        } finally {
            foreach (glob($tmpDir . '/*') ?: [] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            @rmdir($tmpDir);
        }
    });
};
