<?php

declare(strict_types=1);

namespace TypechoPlugin\Sitemap;

use Typecho\Common;
use Typecho\Widget;
use TypechoPlugin\Sitemap\Builder\HtmlSitemapBuilder;
use TypechoPlugin\Sitemap\Builder\LlmsTxtBuilder;
use TypechoPlugin\Sitemap\Builder\XmlSitemapBuilder;
use TypechoPlugin\Sitemap\Core\Config;
use TypechoPlugin\Sitemap\Core\Repository;
use TypechoPlugin\Sitemap\IndexNow\IndexNowClient;
use Widget\ActionInterface;
use Widget\Notice;
use Widget\Options;
use Widget\Security;
use Widget\User;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * HTTP endpoint dispatcher and authenticated admin maintenance handler.
 */
class Action extends Widget implements ActionInterface
{
    /**
     * GET/HEAD /sitemap.xml
     */
    public function sitemap(): void
    {
        $config = Plugin::loadConfig();
        $options = Options::alloc();
        $indexUrl = (string) $options->index;

        $doc = $this->resolveDocument('sitemap_main', $config, static function () use ($config, $indexUrl): array {
            $repo = new Repository();
            $dataset = $repo->collect($config, false, $config->includeImages);
            $builder = new XmlSitemapBuilder();
            $result = $builder->buildMain(
                $dataset,
                $config,
                static fn (string $type, int $page): string => Common::url(sprintf('sitemap-%s-%d.xml', $type, $page), $indexUrl)
            );

            return [
                'body' => $result['xml'],
                'lastModified' => $result['lastModified'],
                'nextScheduled' => $dataset->nextScheduledTimestamp,
            ];
        });

        $this->sendDocument($doc['body'], 'application/xml; charset=utf-8', $doc['lastModified'], $doc['etag'], $config->httpCacheMaxAge);
    }

    /**
     * GET/HEAD /sitemap-{type}-{page}.xml
     */
    public function sitemapShard(): void
    {
        $type = strtolower(trim((string) $this->request->get('type', '')));
        $page = (int) $this->request->get('page', 0);

        if (!in_array($type, ['pages', 'posts', 'categories', 'tags'], true) || $page < 1) {
            $this->sendNotFound('Sitemap shard not found.');
            return;
        }

        $config = Plugin::loadConfig();
        $cacheKey = sprintf('sitemap_shard_%s_%d', $type, $page);

        $doc = $this->resolveNullableDocument($cacheKey, $config, static function () use ($config, $type, $page): ?array {
            $repo = new Repository();
            $dataset = $repo->collect($config, false, $config->includeImages);
            $builder = new XmlSitemapBuilder();
            $result = $builder->buildShard($dataset, $config, $type, $page);
            if ($result === null) {
                return null;
            }

            return [
                'body' => $result['xml'],
                'lastModified' => $result['lastModified'],
                'nextScheduled' => $dataset->nextScheduledTimestamp,
            ];
        });

        if ($doc === null) {
            $this->sendNotFound('Sitemap shard not found.');
            return;
        }

        $this->sendDocument($doc['body'], 'application/xml; charset=utf-8', $doc['lastModified'], $doc['etag'], $config->httpCacheMaxAge);
    }

    /**
     * GET/HEAD /llms.txt
     */
    public function llms(): void
    {
        $config = Plugin::loadConfig();
        if (!$config->enableLlmsTxt) {
            $this->sendNotFound('llms.txt is disabled.');
            return;
        }

        $doc = $this->resolveDocument('llms_summary', $config, static function () use ($config): array {
            $repo = new Repository();
            $dataset = $repo->collect($config, $config->llmsExcerptLength > 0, false);
            $builder = new LlmsTxtBuilder();

            return [
                'body' => $builder->buildSummary($dataset, $config),
                'lastModified' => $dataset->homeLastModified,
                'nextScheduled' => $dataset->nextScheduledTimestamp,
            ];
        });

        $this->sendDocument($doc['body'], 'text/markdown; charset=utf-8', $doc['lastModified'], $doc['etag'], $config->httpCacheMaxAge);
    }

    /**
     * GET/HEAD /llms-full.txt
     */
    public function llmsFull(): void
    {
        $config = Plugin::loadConfig();
        if (!$config->enableLlmsFullTxt) {
            $this->sendNotFound('llms-full.txt is disabled.');
            return;
        }

        $doc = $this->resolveDocument('llms_full', $config, static function () use ($config): array {
            $repo = new Repository();
            $dataset = $repo->collect($config, true, false);
            $builder = new LlmsTxtBuilder();

            return [
                'body' => $builder->buildFull($dataset, $config),
                'lastModified' => $dataset->homeLastModified,
                'nextScheduled' => $dataset->nextScheduledTimestamp,
            ];
        });

        $this->sendDocument($doc['body'], 'text/markdown; charset=utf-8', $doc['lastModified'], $doc['etag'], $config->httpCacheMaxAge);
    }

    /**
     * GET/HEAD /sitemap.html
     */
    public function html(): void
    {
        $config = Plugin::loadConfig();
        if (!$config->enableHtmlSitemap) {
            $this->sendNotFound('HTML sitemap is disabled.');
            return;
        }

        $doc = $this->resolveDocument('html_sitemap', $config, static function () use ($config): array {
            $repo = new Repository();
            $dataset = $repo->collect($config, false, false);
            $builder = new HtmlSitemapBuilder();

            return [
                'body' => $builder->build($dataset),
                'lastModified' => $dataset->homeLastModified,
                'nextScheduled' => $dataset->nextScheduledTimestamp,
            ];
        });

        $extraHeaders = $config->htmlNoIndex ? ['X-Robots-Tag' => 'noindex, follow'] : [];
        $this->sendDocument($doc['body'], 'text/html; charset=utf-8', $doc['lastModified'], $doc['etag'], $config->httpCacheMaxAge, $extraHeaders);
    }

    /**
     * GET/HEAD /{indexNowKey}.txt
     */
    public function indexNowKey(): void
    {
        $config = Plugin::loadConfig();
        if (!$config->hasActiveIndexNowKey()) {
            $this->sendNotFound('IndexNow is not enabled.');
            return;
        }

        $body = $config->indexNowKey;
        $etag = '"' . sha1($body) . '"';
        $lastModified = filemtime(__FILE__);
        $this->sendDocument(
            $body,
            'text/plain; charset=utf-8',
            is_int($lastModified) ? $lastModified : (int) Options::alloc()->gmtTime,
            $etag,
            86400
        );
    }

    /**
     * Authenticated admin maintenance actions (/action/sitemap-admin?do=...).
     */
    public function action(): void
    {
        User::alloc()->pass('administrator');
        Security::alloc()->protect();

        $do = (string) $this->request->get('do', '');
        $options = Options::alloc();
        $notice = Notice::alloc();

        if ($do === 'clear-cache') {
            $removed = Plugin::cacheStore()->invalidateAll();
            $notice->set(_t('已清理 %d 个 Sitemap 缓存文件。', $removed), 'success');
        } elseif ($do === 'test-indexnow') {
            $config = Plugin::loadConfig();
            $client = new IndexNowClient(Plugin::pushLogStore());
            $result = $client->submit(
                $config,
                (string) $options->siteUrl,
                Plugin::indexNowKeyUrl($config, $options),
                [(string) $options->siteUrl],
                'manual-test'
            );
            $notice->set(
                _t('IndexNow 测试推送：%s', $result['message']),
                $result['ok'] ? 'success' : 'notice'
            );
        } else {
            $notice->set(_t('未知的操作请求。'), 'error');
        }

        $this->response->redirect(Common::url('options-plugin.php?config=' . Plugin::PLUGIN_NAME, (string) $options->adminUrl));
    }

    /**
     * @param callable(): array{body: string, lastModified: int, nextScheduled: ?int} $producer
     * @return array{body: string, lastModified: int, etag: string}
     */
    private function resolveDocument(string $cacheKey, Config $config, callable $producer): array
    {
        $cache = Plugin::cacheStore();
        if ($config->enableCache) {
            $cached = $cache->get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
        }

        $built = $producer();
        if ($config->enableCache) {
            return $cache->set(
                $cacheKey,
                $built['body'],
                $built['lastModified'],
                $config->cacheTtl,
                $built['nextScheduled']
            );
        }

        return [
            'body' => $built['body'],
            'lastModified' => $built['lastModified'],
            'etag' => '"' . sha1($built['body']) . '"',
        ];
    }

    /**
     * @param callable(): ?array{body: string, lastModified: int, nextScheduled: ?int} $producer
     * @return array{body: string, lastModified: int, etag: string}|null
     */
    private function resolveNullableDocument(string $cacheKey, Config $config, callable $producer): ?array
    {
        $cache = Plugin::cacheStore();
        if ($config->enableCache) {
            $cached = $cache->get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
        }

        $built = $producer();
        if ($built === null) {
            return null;
        }

        if ($config->enableCache) {
            return $cache->set(
                $cacheKey,
                $built['body'],
                $built['lastModified'],
                $config->cacheTtl,
                $built['nextScheduled']
            );
        }

        return [
            'body' => $built['body'],
            'lastModified' => $built['lastModified'],
            'etag' => '"' . sha1($built['body']) . '"',
        ];
    }

    /**
     * Send HTTP document with ETag / Last-Modified conditional validation and HEAD support.
     *
     * @param array<string, string> $extraHeaders
     */
    private function sendDocument(
        string $body,
        string $contentType,
        int $lastModified,
        string $etag,
        int $maxAge,
        array $extraHeaders = []
    ): void {
        $lastModifiedHttp = gmdate('D, d M Y H:i:s', $lastModified) . ' GMT';

        $this->response->setHeader('Content-Type', $contentType);
        $this->response->setHeader('ETag', $etag);
        $this->response->setHeader('Last-Modified', $lastModifiedHttp);
        $this->response->setHeader('Cache-Control', $maxAge > 0 ? 'public, max-age=' . $maxAge : 'no-cache');
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');

        foreach ($extraHeaders as $name => $value) {
            $this->response->setHeader($name, $value);
        }

        if ($this->isNotModified($etag, $lastModified)) {
            $this->response->setStatus(304);
            return;
        }

        $this->response->setStatus(200);
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'HEAD') {
            return;
        }

        echo $body;
    }

    private function sendNotFound(string $message): void
    {
        $this->response->setStatus(404);
        $this->response->setHeader('Content-Type', 'text/plain; charset=utf-8');
        $this->response->setHeader('X-Content-Type-Options', 'nosniff');

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'HEAD') {
            echo $message;
        }
    }

    private function isNotModified(string $etag, int $lastModified): bool
    {
        $ifNoneMatch = trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
        if ($ifNoneMatch !== '') {
            if ($ifNoneMatch === '*') {
                return true;
            }
            $normalizedTarget = self::stripWeakEtagPrefix($etag);
            foreach (explode(',', $ifNoneMatch) as $candidate) {
                if (self::stripWeakEtagPrefix(trim($candidate)) === $normalizedTarget) {
                    return true;
                }
            }
            return false;
        }

        $ifModifiedSince = trim((string) ($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? ''));
        if ($ifModifiedSince !== '') {
            $imsTime = strtotime($ifModifiedSince);
            if ($imsTime !== false && $imsTime >= $lastModified) {
                return true;
            }
        }

        return false;
    }

    private static function stripWeakEtagPrefix(string $etag): string
    {
        if (str_starts_with($etag, 'W/') || str_starts_with($etag, 'w/')) {
            return substr($etag, 2);
        }

        return $etag;
    }
}
