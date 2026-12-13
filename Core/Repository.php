<?php

declare(strict_types=1);

namespace TypechoPlugin\Sitemap\Core;

use Typecho\Common;
use Typecho\Date;
use Typecho\Db;
use Typecho\Router;
use TypechoPlugin\Sitemap\Util\ContentParser;
use Widget\Options;

/**
 * Batch SQL repository eliminating N+1 queries across Typecho 1.2 & 1.3.
 */
final class Repository
{
    private Db $db;
    private Options $options;

    public function __construct(?Db $db = null, ?Options $options = null)
    {
        $this->db = $db ?? Db::get();
        $this->options = $options ?? Options::alloc();
    }

    /**
     * Collect all public site data in 3-4 batch queries.
     */
    public function collect(Config $config, bool $needContent, bool $extractImages): SiteDataset
    {
        $now = (int) $this->options->gmtTime;
        $siteUrl = (string) $this->options->siteUrl;
        $indexUrl = (string) $this->options->index;
        $sitemapUrl = Common::url('sitemap.xml', $indexUrl);
        $timezoneOffset = (int) $this->options->timezone;

        $excludedCatSet = array_fill_keys($config->excludeCategorySlugs, true);
        $excludedCidSet = array_fill_keys($config->excludePostCids, true);
        $excludedPageSet = array_fill_keys($config->excludePageSlugs, true);

        // 1. Fetch all categories & tags in one query and build parent path map for {directory}.
        $metaRows = $this->db->fetchAll(
            $this->db->select('mid', 'name', 'slug', 'type', 'description', 'parent', 'order')
                ->from('table.metas')
                ->where('type IN ?', ['category', 'tag'])
                ->order('order', Db::SORT_ASC)
                ->order('mid', Db::SORT_ASC)
        );

        /** @var array<int, array<string, mixed>> $categoryRowsByMid */
        $categoryRowsByMid = [];
        /** @var array<int, array<string, mixed>> $tagRowsByMid */
        $tagRowsByMid = [];

        foreach ($metaRows as $row) {
            $mid = (int) $row['mid'];
            if ($row['type'] === 'category') {
                $categoryRowsByMid[$mid] = $row;
            } elseif ($row['type'] === 'tag') {
                $tagRowsByMid[$mid] = $row;
            }
        }

        $categoryDirectoryMap = $this->buildCategoryDirectories($categoryRowsByMid);

        // 2. Fetch published, non-password-protected posts in one query.
        $postColumns = ['cid', 'title', 'slug', 'created', 'modified', 'type'];
        if ($needContent || $extractImages) {
            $postColumns[] = 'text';
        }

        $postRows = $this->db->fetchAll(
            $this->db->select(...$postColumns)
                ->from('table.contents')
                ->where('type = ?', 'post')
                ->where('status = ?', 'publish')
                ->where('created <= ?', $now)
                ->where('(password IS NULL OR password = ?)', '')
                ->order('created', Db::SORT_DESC)
        );

        // 3. Batch fetch relationships for all published posts (eliminates N+1).
        $postCids = [];
        foreach ($postRows as $row) {
            $cid = (int) $row['cid'];
            if (!isset($excludedCidSet[$cid])) {
                $postCids[] = $cid;
            }
        }

        /** @var array<int, int[]> $postCategoryMids */
        $postCategoryMids = [];
        /** @var array<int, int[]> $postTagMids */
        $postTagMids = [];

        if ($postCids !== []) {
            $relRows = $this->db->fetchAll(
                $this->db->select('cid', 'mid')
                    ->from('table.relationships')
                    ->where('cid IN ?', $postCids)
            );

            foreach ($relRows as $rel) {
                $cid = (int) $rel['cid'];
                $mid = (int) $rel['mid'];
                if (isset($categoryRowsByMid[$mid])) {
                    $postCategoryMids[$cid][] = $mid;
                } elseif (isset($tagRowsByMid[$mid])) {
                    $postTagMids[$cid][] = $mid;
                }
            }
        }

        // Assemble posts and compute accurate per-category / per-tag counts & lastmod.
        /** @var array<int, int> $categoryCounts */
        $categoryCounts = [];
        /** @var array<int, int> $categoryLastMod */
        $categoryLastMod = [];
        /** @var array<int, int> $tagCounts */
        $tagCounts = [];
        /** @var array<int, int> $tagLastMod */
        $tagLastMod = [];

        $posts = [];
        $homeLastModified = 0;

        foreach ($postRows as $row) {
            $cid = (int) $row['cid'];
            if (isset($excludedCidSet[$cid])) {
                continue;
            }

            $catMids = $postCategoryMids[$cid] ?? [];
            $allowedCatMids = [];
            foreach ($catMids as $mid) {
                $slug = (string) ($categoryRowsByMid[$mid]['slug'] ?? '');
                if (!isset($excludedCatSet[$slug])) {
                    $allowedCatMids[] = $mid;
                }
            }

            // Exclude post if it belongs exclusively to excluded categories.
            if ($catMids !== [] && $allowedCatMids === []) {
                continue;
            }

            // Sort allowed categories by Typecho meta order to match canonical primary category.
            usort($allowedCatMids, static function (int $a, int $b) use ($categoryRowsByMid): int {
                $orderDiff = (int) ($categoryRowsByMid[$a]['order'] ?? 0) <=> (int) ($categoryRowsByMid[$b]['order'] ?? 0);
                return $orderDiff !== 0 ? $orderDiff : ($a <=> $b);
            });

            $primaryCatMid = $allowedCatMids[0] ?? null;
            $primaryCatSlug = $primaryCatMid !== null ? (string) $categoryRowsByMid[$primaryCatMid]['slug'] : '';
            $primaryCatName = $primaryCatMid !== null ? (string) $categoryRowsByMid[$primaryCatMid]['name'] : '';
            $primaryDirectory = $primaryCatMid !== null ? ($categoryDirectoryMap[$primaryCatMid] ?? urlencode($primaryCatSlug)) : '';

            $created = (int) $row['created'];
            $modified = max($created, (int) $row['modified']);
            $permalink = $this->buildPostPermalink($row, $primaryCatSlug, $primaryDirectory, $indexUrl);

            $rawText = (string) ($row['text'] ?? '');
            $images = $extractImages ? ContentParser::extractImages($rawText, $siteUrl) : [];

            $posts[] = [
                'cid' => $cid,
                'title' => (string) $row['title'],
                'slug' => (string) $row['slug'],
                'permalink' => $permalink,
                'created' => $created,
                'modified' => $modified,
                'categoryName' => $primaryCatName,
                'categorySlug' => $primaryCatSlug,
                'text' => $needContent ? $rawText : '',
                'images' => $images,
            ];

            if ($modified > $homeLastModified) {
                $homeLastModified = $modified;
            }

            foreach ($allowedCatMids as $mid) {
                $categoryCounts[$mid] = ($categoryCounts[$mid] ?? 0) + 1;
                $categoryLastMod[$mid] = max($categoryLastMod[$mid] ?? 0, $modified);
            }

            foreach ($postTagMids[$cid] ?? [] as $mid) {
                $tagCounts[$mid] = ($tagCounts[$mid] ?? 0) + 1;
                $tagLastMod[$mid] = max($tagLastMod[$mid] ?? 0, $modified);
            }
        }

        // 4. Fetch published, non-password-protected standalone pages in one query.
        $pageColumns = ['cid', 'title', 'slug', 'created', 'modified', 'type', 'order'];
        if ($needContent || $extractImages) {
            $pageColumns[] = 'text';
        }

        $pageRows = $this->db->fetchAll(
            $this->db->select(...$pageColumns)
                ->from('table.contents')
                ->where('type = ?', 'page')
                ->where('status = ?', 'publish')
                ->where('created <= ?', $now)
                ->where('(password IS NULL OR password = ?)', '')
                ->order('order', Db::SORT_ASC)
                ->order('created', Db::SORT_DESC)
        );

        $pages = [];
        foreach ($pageRows as $row) {
            $slug = (string) $row['slug'];
            if (isset($excludedPageSet[$slug])) {
                continue;
            }

            $created = (int) $row['created'];
            $modified = max($created, (int) $row['modified']);
            $permalink = $this->buildPagePermalink($row, $indexUrl);
            $rawText = (string) ($row['text'] ?? '');
            $images = $extractImages ? ContentParser::extractImages($rawText, $siteUrl) : [];

            $pages[] = [
                'cid' => (int) $row['cid'],
                'title' => (string) $row['title'],
                'slug' => $slug,
                'permalink' => $permalink,
                'created' => $created,
                'modified' => $modified,
                'text' => $needContent ? $rawText : '',
                'images' => $images,
            ];

            if ($modified > $homeLastModified) {
                $homeLastModified = $modified;
            }
        }

        // Assemble non-empty, non-excluded categories.
        $categories = [];
        foreach ($categoryRowsByMid as $mid => $row) {
            $slug = (string) $row['slug'];
            if (isset($excludedCatSet[$slug]) || ($categoryCounts[$mid] ?? 0) === 0) {
                continue;
            }

            $categories[] = [
                'mid' => $mid,
                'name' => (string) $row['name'],
                'slug' => $slug,
                'description' => (string) ($row['description'] ?? ''),
                'permalink' => $this->buildMetaPermalink('category', $row, $categoryDirectoryMap[$mid] ?? urlencode($slug), $indexUrl),
                'count' => $categoryCounts[$mid],
                'lastModified' => $categoryLastMod[$mid],
            ];
        }

        // Assemble non-empty tags.
        $tags = [];
        foreach ($tagRowsByMid as $mid => $row) {
            if (($tagCounts[$mid] ?? 0) === 0) {
                continue;
            }

            $slug = (string) $row['slug'];
            $tags[] = [
                'mid' => $mid,
                'name' => (string) $row['name'],
                'slug' => $slug,
                'permalink' => $this->buildMetaPermalink('tag', $row, urlencode($slug), $indexUrl),
                'count' => $tagCounts[$mid],
                'lastModified' => $tagLastMod[$mid],
            ];
        }

        // 5. Query next scheduled publish timestamp for exact cache expiration.
        $nextScheduledRow = $this->db->fetchRow(
            $this->db->select('MIN(created) AS next_created')
                ->from('table.contents')
                ->where('type IN ?', ['post', 'page'])
                ->where('status = ?', 'publish')
                ->where('created > ?', $now)
                ->where('(password IS NULL OR password = ?)', '')
        );
        $nextScheduled = isset($nextScheduledRow['next_created']) && $nextScheduledRow['next_created'] !== null
            ? (int) $nextScheduledRow['next_created']
            : null;

        if ($homeLastModified === 0) {
            $homeLastModified = $now;
        }

        return new SiteDataset(
            (string) $this->options->title,
            (string) $this->options->description,
            $siteUrl,
            $sitemapUrl,
            (string) $this->options->feedUrl,
            $timezoneOffset,
            $homeLastModified,
            $nextScheduled,
            $posts,
            $pages,
            $categories,
            $tags
        );
    }

    /**
     * Resolve a single content item's permalink by CID (used by IndexNow hooks).
     */
    public function resolveContentPermalink(int $cid): ?string
    {
        $row = $this->db->fetchRow(
            $this->db->select('cid', 'slug', 'created', 'type', 'status', 'password')
                ->from('table.contents')
                ->where('cid = ?', $cid)
                ->limit(1)
        );

        if (!is_array($row) || $row === []) {
            return null;
        }

        if (($row['status'] ?? '') !== 'publish' || (string) ($row['password'] ?? '') !== '') {
            return null;
        }

        $indexUrl = (string) $this->options->index;
        if (($row['type'] ?? '') === 'page') {
            return $this->buildPagePermalink($row, $indexUrl);
        }

        if (($row['type'] ?? '') !== 'post') {
            return null;
        }

        $catRows = $this->db->fetchAll(
            $this->db->select('mid', 'slug', 'parent', 'order')
                ->from('table.metas')
                ->where('type = ?', 'category')
                ->order('order', Db::SORT_ASC)
                ->order('mid', Db::SORT_ASC)
        );
        $catsByMid = [];
        foreach ($catRows as $catRow) {
            $catsByMid[(int) $catRow['mid']] = $catRow;
        }
        $directoryMap = $this->buildCategoryDirectories($catsByMid);

        $rel = $this->db->fetchAll(
            $this->db->select('mid')
                ->from('table.relationships')
                ->where('cid = ?', $cid)
        );

        $primaryMid = null;
        $bestOrder = PHP_INT_MAX;
        foreach ($rel as $r) {
            $mid = (int) $r['mid'];
            if (!isset($catsByMid[$mid])) {
                continue;
            }
            $order = (int) ($catsByMid[$mid]['order'] ?? 0);
            if ($primaryMid === null || $order < $bestOrder || ($order === $bestOrder && $mid < $primaryMid)) {
                $primaryMid = $mid;
                $bestOrder = $order;
            }
        }

        $catSlug = $primaryMid !== null ? (string) $catsByMid[$primaryMid]['slug'] : '';
        $directory = $primaryMid !== null ? ($directoryMap[$primaryMid] ?? urlencode($catSlug)) : '';

        return $this->buildPostPermalink($row, $catSlug, $directory, $indexUrl);
    }

    /**
     * Build hierarchical URL-encoded directory paths for Typecho's {directory} route token.
     *
     * @param array<int, array<string, mixed>> $categoriesByMid
     * @return array<int, string>
     */
    private function buildCategoryDirectories(array $categoriesByMid): array
    {
        $directories = [];

        foreach ($categoriesByMid as $mid => $_) {
            $segments = [];
            $cursor = $mid;
            $visited = [];

            while ($cursor > 0 && isset($categoriesByMid[$cursor]) && !isset($visited[$cursor])) {
                $visited[$cursor] = true;
                $segments[] = urlencode((string) $categoriesByMid[$cursor]['slug']);
                $cursor = (int) ($categoriesByMid[$cursor]['parent'] ?? 0);
            }

            $directories[$mid] = implode('/', array_reverse($segments));
        }

        return $directories;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function buildPostPermalink(array $row, string $categorySlug, string $directory, string $indexUrl): string
    {
        $date = new Date((int) $row['created']);
        $params = [
            'cid' => (int) $row['cid'],
            'slug' => urlencode((string) $row['slug']),
            'category' => urlencode($categorySlug),
            'directory' => $directory,
            'year' => $date->year,
            'month' => $date->month,
            'day' => $date->day,
        ];

        return Router::url('post', $params, $indexUrl);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function buildPagePermalink(array $row, string $indexUrl): string
    {
        $params = [
            'cid' => (int) $row['cid'],
            'slug' => urlencode((string) $row['slug']),
        ];

        return Router::url('page', $params, $indexUrl);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function buildMetaPermalink(string $type, array $row, string $directory, string $indexUrl): string
    {
        $params = [
            'mid' => (int) $row['mid'],
            'slug' => urlencode((string) $row['slug']),
            'directory' => $directory,
        ];

        return Router::url($type, $params, $indexUrl);
    }
}
