<?php

declare(strict_types=1);

namespace TypechoPlugin\Sitemap;

use Typecho\Common;
use Typecho\Plugin\Exception as PluginException;
use Typecho\Plugin\PluginInterface;
use Typecho\Widget\Helper\Form;
use TypechoPlugin\Sitemap\Admin\ConfigView;
use TypechoPlugin\Sitemap\Core\CacheStore;
use TypechoPlugin\Sitemap\Core\Config;
use TypechoPlugin\Sitemap\Core\Repository;
use TypechoPlugin\Sitemap\IndexNow\IndexNowClient;
use TypechoPlugin\Sitemap\IndexNow\PushLogStore;
use Utils\Helper;
use Widget\Contents\Page\Edit as PageEdit;
use Widget\Contents\Post\Edit as PostEdit;
use Widget\Metas\Category\Edit as CategoryEdit;
use Widget\Metas\Tag\Edit as TagEdit;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 为 Typecho 生成 XML Sitemap、llms.txt 与 HTML 站点地图，并支持 IndexNow 推送
 *
 * @package Sitemap
 * @author mikusa
 * @version 1.0.0
 * @link https://github.com/mikusaa/Typecho-Plugin-Sitemap
 */
class Plugin implements PluginInterface
{
    public const PLUGIN_NAME = 'Sitemap';
    public const ADMIN_ACTION = 'sitemap-admin';

    private const ROUTE_SITEMAP = 'sitemap';
    private const ROUTE_SITEMAP_LEGACY = 'sitemap_xml';
    private const ROUTE_SHARD = 'sitemap_shard';
    private const ROUTE_LLMS = 'sitemap_llms';
    private const ROUTE_LLMS_FULL = 'sitemap_llms_full';
    private const ROUTE_HTML = 'sitemap_html';
    private const ROUTE_INDEXNOW_KEY = 'sitemap_indexnow_key';

    /**
     * Activate plugin: register core routes, admin action, and lifecycle hooks.
     */
    public static function activate(): string
    {
        if (PHP_VERSION_ID < 80000) {
            throw new PluginException(_t('Sitemap 插件需要 PHP 8.0 及以上版本，当前版本为 %s。', PHP_VERSION));
        }

        Helper::addAction(self::ADMIN_ACTION, Action::class);
        self::syncRoutes(self::loadConfig());

        PostEdit::pluginHandle()->finishPublish = [self::class, 'onContentPublish'];
        PostEdit::pluginHandle()->delete = [self::class, 'onContentDelete'];
        PageEdit::pluginHandle()->finishPublish = [self::class, 'onContentPublish'];
        PageEdit::pluginHandle()->delete = [self::class, 'onContentDelete'];

        CategoryEdit::pluginHandle()->finishInsert = [self::class, 'onMetaChanged'];
        CategoryEdit::pluginHandle()->finishUpdate = [self::class, 'onMetaChanged'];
        CategoryEdit::pluginHandle()->finishDelete = [self::class, 'onMetaChanged'];
        TagEdit::pluginHandle()->finishInsert = [self::class, 'onMetaChanged'];
        TagEdit::pluginHandle()->finishUpdate = [self::class, 'onMetaChanged'];
        TagEdit::pluginHandle()->finishDelete = [self::class, 'onMetaChanged'];

        return _t('Sitemap 插件已启用，可在插件设置中调整输出项与推送配置。');
    }

    /**
     * Deactivate plugin: remove all registered routes, admin action, and cached files.
     */
    public static function deactivate(): void
    {
        foreach ([
            self::ROUTE_SITEMAP,
            self::ROUTE_SITEMAP_LEGACY,
            self::ROUTE_SHARD,
            self::ROUTE_LLMS,
            self::ROUTE_LLMS_FULL,
            self::ROUTE_HTML,
            self::ROUTE_INDEXNOW_KEY,
        ] as $route) {
            Helper::removeRoute($route);
        }

        Helper::removeAction(self::ADMIN_ACTION);
        self::cacheStore()->invalidateAll();
    }

    /**
     * Delegate plugin configuration UI rendering to Admin\ConfigView.
     */
    public static function config(Form $form): void
    {
        ConfigView::render($form, self::loadConfig());
    }

    public static function personalConfig(Form $form): void
    {
    }

    /**
     * Validate config on save, persist settings, synchronize dynamic routes, and clear cache.
     *
     * @param array<string, mixed> $config
     */
    public static function configHandle(array $config, bool $isInit): void
    {
        try {
            $sanitized = Config::sanitizeForSave($config);
        } catch (\InvalidArgumentException $e) {
            throw new PluginException($e->getMessage());
        }

        Helper::configPlugin(self::PLUGIN_NAME, $sanitized);
        self::syncRoutes(Config::fromRaw($sanitized));
        self::cacheStore()->invalidateAll();
    }

    /**
     * Hook: post/page published or updated.
     *
     * @param array<string, mixed> $contents
     * @param object $edit
     */
    public static function onContentPublish($contents, $edit): void
    {
        self::cacheStore()->invalidateAll();

        $config = self::loadConfig();
        if (!$config->hasActiveIndexNowKey()) {
            return;
        }

        $options = Options::alloc();
        $status = is_array($contents) && isset($contents['status'])
            ? (string) $contents['status']
            : (string) ($edit->status ?? '');
        $password = is_array($contents) && array_key_exists('password', $contents)
            ? (string) ($contents['password'] ?? '')
            : (string) ($edit->password ?? '');
        $created = is_array($contents) && isset($contents['created'])
            ? (int) $contents['created']
            : (int) ($edit->created ?? 0);

        if ($status !== 'publish' || $password !== '' || $created > (int) $options->gmtTime) {
            return;
        }

        $permalink = trim((string) ($edit->permalink ?? ''));
        if ($permalink === '') {
            $cid = (int) ($edit->cid ?? ($contents['cid'] ?? 0));
            if ($cid > 0) {
                $permalink = (new Repository())->resolveContentPermalink($cid) ?? '';
            }
        }

        if ($permalink === '') {
            return;
        }

        $client = new IndexNowClient(self::pushLogStore());
        $client->submit(
            $config,
            (string) $options->siteUrl,
            self::indexNowKeyUrl($config, $options),
            [$permalink],
            'publish'
        );
    }

    /**
     * Hook: post/page deleted.
     *
     * @param mixed $cid
     * @param object|null $edit
     */
    public static function onContentDelete($cid, $edit = null): void
    {
        self::cacheStore()->invalidateAll();

        $config = self::loadConfig();
        if (!$config->hasActiveIndexNowKey() || !is_object($edit)) {
            return;
        }

        $permalink = trim((string) ($edit->permalink ?? ''));
        if ($permalink === '') {
            return;
        }

        $options = Options::alloc();
        $client = new IndexNowClient(self::pushLogStore());
        $client->submit(
            $config,
            (string) $options->siteUrl,
            self::indexNowKeyUrl($config, $options),
            [$permalink],
            'delete'
        );
    }

    /**
     * Hook: category or tag inserted, updated, or deleted.
     */
    public static function onMetaChanged(): void
    {
        self::cacheStore()->invalidateAll();
    }

    public static function loadConfig(): Config
    {
        try {
            $raw = Options::alloc()->plugin(self::PLUGIN_NAME);
        } catch (\Throwable $e) {
            return Config::fromRaw(Config::defaultFormValues(''));
        }

        return Config::fromRaw($raw);
    }

    public static function cacheStore(): CacheStore
    {
        return new CacheStore(__DIR__ . '/cache');
    }

    public static function pushLogStore(): PushLogStore
    {
        return new PushLogStore(__DIR__ . '/cache');
    }

    public static function indexNowKeyUrl(Config $config, ?Options $options = null): string
    {
        $opts = $options ?? Options::alloc();
        return Common::url($config->indexNowKey . '.txt', (string) $opts->index);
    }

    /**
     * Synchronize core and optional routes (also cleans legacy/conflicting sitemap route entries).
     */
    public static function syncRoutes(Config $config): void
    {
        foreach ([
            self::ROUTE_SITEMAP,
            self::ROUTE_SITEMAP_LEGACY,
            self::ROUTE_SHARD,
            self::ROUTE_LLMS,
            self::ROUTE_LLMS_FULL,
            self::ROUTE_HTML,
            self::ROUTE_INDEXNOW_KEY,
        ] as $route) {
            Helper::removeRoute($route);
        }

        Helper::addRoute(self::ROUTE_SITEMAP, '/sitemap.xml', Action::class, 'sitemap');
        Helper::addRoute(self::ROUTE_SHARD, '/sitemap-[type:alpha]-[page:digital].xml', Action::class, 'sitemapShard');

        if ($config->enableLlmsTxt) {
            Helper::addRoute(self::ROUTE_LLMS, '/llms.txt', Action::class, 'llms');
        }

        if ($config->enableLlmsFullTxt) {
            Helper::addRoute(self::ROUTE_LLMS_FULL, '/llms-full.txt', Action::class, 'llmsFull');
        }

        if ($config->enableHtmlSitemap) {
            Helper::addRoute(self::ROUTE_HTML, '/sitemap.html', Action::class, 'html');
        }

        if ($config->hasActiveIndexNowKey()) {
            Helper::addRoute(
                self::ROUTE_INDEXNOW_KEY,
                '/' . $config->indexNowKey . '.txt',
                Action::class,
                'indexNowKey'
            );
        }
    }
}
