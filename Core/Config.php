<?php

declare(strict_types=1);

namespace TypechoPlugin\Sitemap\Core;

/**
 * Strongly-typed, immutable plugin configuration value object.
 */
final class Config
{
    public const MODE_AUTO = 'auto';
    public const MODE_SINGLE = 'single';
    public const MODE_INDEX = 'index';

    public const MAX_SHARD_SIZE = 50000;
    public const MIN_SHARD_SIZE = 100;
    public const DEFAULT_INDEXNOW_ENDPOINT = 'https://api.indexnow.org/indexnow';

    public bool $includeHome;
    public bool $includePosts;
    public bool $includePages;
    public bool $includeCategories;
    public bool $includeTags;

    public string $sitemapMode;
    public int $shardSize;
    public bool $includeImages;
    public bool $includeLegacyFields;

    /** @var string[] */
    public array $excludeCategorySlugs;
    /** @var int[] */
    public array $excludePostCids;
    /** @var string[] */
    public array $excludePageSlugs;

    public bool $enableLlmsTxt;
    public string $llmsIntro;
    public int $llmsExcerptLength;
    public int $llmsMaxPosts;
    public bool $enableLlmsFullTxt;
    public int $llmsFullMaxPosts;

    public bool $enableHtmlSitemap;
    public bool $htmlNoIndex;

    public bool $enableIndexNow;
    public string $indexNowKey;
    public string $indexNowEndpoint;
    public bool $indexNowSkipLocal;

    public bool $enableCache;
    public int $cacheTtl;
    public int $httpCacheMaxAge;

    /**
     * @param string[] $excludeCategorySlugs
     * @param int[] $excludePostCids
     * @param string[] $excludePageSlugs
     */
    public function __construct(
        bool $includeHome,
        bool $includePosts,
        bool $includePages,
        bool $includeCategories,
        bool $includeTags,
        string $sitemapMode,
        int $shardSize,
        bool $includeImages,
        bool $includeLegacyFields,
        array $excludeCategorySlugs,
        array $excludePostCids,
        array $excludePageSlugs,
        bool $enableLlmsTxt,
        string $llmsIntro,
        int $llmsExcerptLength,
        int $llmsMaxPosts,
        bool $enableLlmsFullTxt,
        int $llmsFullMaxPosts,
        bool $enableHtmlSitemap,
        bool $htmlNoIndex,
        bool $enableIndexNow,
        string $indexNowKey,
        string $indexNowEndpoint,
        bool $indexNowSkipLocal,
        bool $enableCache,
        int $cacheTtl,
        int $httpCacheMaxAge
    ) {
        $this->includeHome = $includeHome;
        $this->includePosts = $includePosts;
        $this->includePages = $includePages;
        $this->includeCategories = $includeCategories;
        $this->includeTags = $includeTags;
        $this->sitemapMode = $sitemapMode;
        $this->shardSize = $shardSize;
        $this->includeImages = $includeImages;
        $this->includeLegacyFields = $includeLegacyFields;
        $this->excludeCategorySlugs = $excludeCategorySlugs;
        $this->excludePostCids = $excludePostCids;
        $this->excludePageSlugs = $excludePageSlugs;
        $this->enableLlmsTxt = $enableLlmsTxt;
        $this->llmsIntro = $llmsIntro;
        $this->llmsExcerptLength = $llmsExcerptLength;
        $this->llmsMaxPosts = $llmsMaxPosts;
        $this->enableLlmsFullTxt = $enableLlmsFullTxt;
        $this->llmsFullMaxPosts = $llmsFullMaxPosts;
        $this->enableHtmlSitemap = $enableHtmlSitemap;
        $this->htmlNoIndex = $htmlNoIndex;
        $this->enableIndexNow = $enableIndexNow;
        $this->indexNowKey = $indexNowKey;
        $this->indexNowEndpoint = $indexNowEndpoint;
        $this->indexNowSkipLocal = $indexNowSkipLocal;
        $this->enableCache = $enableCache;
        $this->cacheTtl = $cacheTtl;
        $this->httpCacheMaxAge = $httpCacheMaxAge;
    }

    /**
     * Default form values matching Typecho Form element structures.
     *
     * @return array<string, mixed>
     */
    public static function defaultFormValues(?string $generatedKey = null): array
    {
        return [
            'sitemapDimensions' => ['home', 'posts', 'pages', 'categories'],
            'sitemapMode' => self::MODE_AUTO,
            'shardSize' => '1000',
            'xmlOptions' => [],
            'excludeCategorySlugs' => '',
            'excludePostCids' => '',
            'excludePageSlugs' => '',
            'llmsOptions' => ['enableLlmsTxt'],
            'llmsIntro' => '',
            'llmsExcerptLength' => '120',
            'llmsMaxPosts' => '200',
            'llmsFullMaxPosts' => '0',
            'htmlOptions' => ['htmlNoIndex'],
            'indexNowOptions' => ['indexNowSkipLocal'],
            'indexNowKey' => $generatedKey ?? self::generateIndexNowKey(),
            'indexNowEndpoint' => self::DEFAULT_INDEXNOW_ENDPOINT,
            'cacheOptions' => ['enableCache'],
            'cacheTtl' => '3600',
            'httpCacheMaxAge' => '600',
        ];
    }

    /**
     * Build a validated Config instance from Typecho plugin config (array or Typecho\Config).
     *
     * @param array<string, mixed>|object|null $raw
     */
    public static function fromRaw($raw): self
    {
        if (is_object($raw) && method_exists($raw, 'toArray')) {
            $data = $raw->toArray();
        } elseif (is_array($raw)) {
            $data = $raw;
        } else {
            $data = [];
        }

        $defaults = self::defaultFormValues('');
        $dimensions = self::normalizeCheckboxList($data['sitemapDimensions'] ?? $defaults['sitemapDimensions']);
        $xmlOptions = self::normalizeCheckboxList($data['xmlOptions'] ?? $defaults['xmlOptions']);
        $llmsOptions = self::normalizeCheckboxList($data['llmsOptions'] ?? $defaults['llmsOptions']);
        $htmlOptions = self::normalizeCheckboxList($data['htmlOptions'] ?? $defaults['htmlOptions']);
        $indexNowOptions = self::normalizeCheckboxList($data['indexNowOptions'] ?? $defaults['indexNowOptions']);
        $cacheOptions = self::normalizeCheckboxList($data['cacheOptions'] ?? $defaults['cacheOptions']);

        $mode = is_string($data['sitemapMode'] ?? null) ? $data['sitemapMode'] : self::MODE_AUTO;
        if (!in_array($mode, [self::MODE_AUTO, self::MODE_SINGLE, self::MODE_INDEX], true)) {
            $mode = self::MODE_AUTO;
        }

        $shardSize = self::clampInt($data['shardSize'] ?? 1000, self::MIN_SHARD_SIZE, self::MAX_SHARD_SIZE, 1000);
        $llmsExcerptLength = self::clampInt($data['llmsExcerptLength'] ?? 120, 0, 500, 120);
        $llmsMaxPosts = self::clampInt($data['llmsMaxPosts'] ?? 200, 0, 5000, 200);
        $llmsFullMaxPosts = self::clampInt($data['llmsFullMaxPosts'] ?? 0, 0, 5000, 0);
        $cacheTtl = self::clampInt($data['cacheTtl'] ?? 3600, 60, 86400 * 30, 3600);
        $httpCacheMaxAge = self::clampInt($data['httpCacheMaxAge'] ?? 600, 0, 86400, 600);

        $indexNowKey = trim((string) ($data['indexNowKey'] ?? ''));
        $indexNowEndpoint = trim((string) ($data['indexNowEndpoint'] ?? self::DEFAULT_INDEXNOW_ENDPOINT));
        if (!self::isValidHttpUrl($indexNowEndpoint)) {
            $indexNowEndpoint = self::DEFAULT_INDEXNOW_ENDPOINT;
        }

        return new self(
            in_array('home', $dimensions, true),
            in_array('posts', $dimensions, true),
            in_array('pages', $dimensions, true),
            in_array('categories', $dimensions, true),
            in_array('tags', $dimensions, true),
            $mode,
            $shardSize,
            in_array('includeImages', $xmlOptions, true),
            in_array('includeLegacyFields', $xmlOptions, true),
            self::parseStringList((string) ($data['excludeCategorySlugs'] ?? '')),
            self::parseIntList((string) ($data['excludePostCids'] ?? '')),
            self::parseStringList((string) ($data['excludePageSlugs'] ?? '')),
            in_array('enableLlmsTxt', $llmsOptions, true),
            trim((string) ($data['llmsIntro'] ?? '')),
            $llmsExcerptLength,
            $llmsMaxPosts,
            in_array('enableLlmsFullTxt', $llmsOptions, true),
            $llmsFullMaxPosts,
            in_array('enableHtmlSitemap', $htmlOptions, true),
            in_array('htmlNoIndex', $htmlOptions, true),
            in_array('enableIndexNow', $indexNowOptions, true),
            $indexNowKey,
            $indexNowEndpoint,
            in_array('indexNowSkipLocal', $indexNowOptions, true),
            in_array('enableCache', $cacheOptions, true),
            $cacheTtl,
            $httpCacheMaxAge
        );
    }

    /**
     * Validate and normalize raw form input before saving in Plugin::configHandle().
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function sanitizeForSave(array $input): array
    {
        $sanitized = $input;

        $mode = is_string($input['sitemapMode'] ?? null) ? $input['sitemapMode'] : self::MODE_AUTO;
        $sanitized['sitemapMode'] = in_array($mode, [self::MODE_AUTO, self::MODE_SINGLE, self::MODE_INDEX], true)
            ? $mode
            : self::MODE_AUTO;

        $sanitized['shardSize'] = (string) self::clampInt($input['shardSize'] ?? 1000, self::MIN_SHARD_SIZE, self::MAX_SHARD_SIZE, 1000);
        $sanitized['llmsExcerptLength'] = (string) self::clampInt($input['llmsExcerptLength'] ?? 120, 0, 500, 120);
        $sanitized['llmsMaxPosts'] = (string) self::clampInt($input['llmsMaxPosts'] ?? 200, 0, 5000, 200);
        $sanitized['llmsFullMaxPosts'] = (string) self::clampInt($input['llmsFullMaxPosts'] ?? 0, 0, 5000, 0);
        $sanitized['cacheTtl'] = (string) self::clampInt($input['cacheTtl'] ?? 3600, 60, 86400 * 30, 3600);
        $sanitized['httpCacheMaxAge'] = (string) self::clampInt($input['httpCacheMaxAge'] ?? 600, 0, 86400, 600);

        $sanitized['sitemapDimensions'] = self::normalizeCheckboxList($input['sitemapDimensions'] ?? []);
        $sanitized['xmlOptions'] = self::normalizeCheckboxList($input['xmlOptions'] ?? []);
        $sanitized['llmsOptions'] = self::normalizeCheckboxList($input['llmsOptions'] ?? []);
        $sanitized['htmlOptions'] = self::normalizeCheckboxList($input['htmlOptions'] ?? []);
        $sanitized['indexNowOptions'] = self::normalizeCheckboxList($input['indexNowOptions'] ?? []);
        $sanitized['cacheOptions'] = self::normalizeCheckboxList($input['cacheOptions'] ?? []);

        $key = trim((string) ($input['indexNowKey'] ?? ''));
        if ($key === '') {
            $key = self::generateIndexNowKey();
        }
        if (in_array('enableIndexNow', $sanitized['indexNowOptions'], true) && !self::isValidIndexNowKey($key)) {
            throw new \InvalidArgumentException('IndexNow API Key 必须是 8–128 位字母、数字或连字符。');
        }
        $sanitized['indexNowKey'] = $key;

        $endpoint = trim((string) ($input['indexNowEndpoint'] ?? self::DEFAULT_INDEXNOW_ENDPOINT));
        if ($endpoint === '') {
            $endpoint = self::DEFAULT_INDEXNOW_ENDPOINT;
        }
        if (!self::isValidHttpUrl($endpoint)) {
            throw new \InvalidArgumentException('IndexNow 提交端点必须是有效的 HTTP/HTTPS 地址。');
        }
        $sanitized['indexNowEndpoint'] = $endpoint;

        return $sanitized;
    }

    public static function generateIndexNowKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function isValidIndexNowKey(string $key): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9-]{8,128}$/', $key);
    }

    public function hasActiveIndexNowKey(): bool
    {
        return $this->enableIndexNow && self::isValidIndexNowKey($this->indexNowKey);
    }

    /**
     * @param mixed $value
     * @return string[]
     */
    private static function normalizeCheckboxList($value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $result[] = $item;
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * @param mixed $value
     */
    private static function clampInt($value, int $min, int $max, int $fallback): int
    {
        if (is_int($value)) {
            $int = $value;
        } elseif (is_string($value) && preg_match('/^-?\d+$/', trim($value)) === 1) {
            $int = (int) trim($value);
        } else {
            return $fallback;
        }

        return max($min, min($max, $int));
    }

    /**
     * @return string[]
     */
    private static function parseStringList(string $raw): array
    {
        $parts = preg_split('/[\s,，]+/u', trim($raw)) ?: [];
        $items = [];
        foreach ($parts as $part) {
            $trimmed = trim($part);
            if ($trimmed !== '') {
                $items[] = $trimmed;
            }
        }

        return array_values(array_unique($items));
    }

    /**
     * @return int[]
     */
    private static function parseIntList(string $raw): array
    {
        $parts = preg_split('/[\s,，]+/u', trim($raw)) ?: [];
        $items = [];
        foreach ($parts as $part) {
            $trimmed = trim($part);
            if (preg_match('/^\d+$/', $trimmed) === 1) {
                $cid = (int) $trimmed;
                if ($cid > 0) {
                    $items[] = $cid;
                }
            }
        }

        return array_values(array_unique($items));
    }

    private static function isValidHttpUrl(string $url): bool
    {
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        return $scheme === 'https' || $scheme === 'http';
    }
}
