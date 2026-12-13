<?php

declare(strict_types=1);

namespace TypechoPlugin\Sitemap\Core;

/**
 * Atomic file-based cache store with scheduled-post-aware TTL.
 */
final class CacheStore
{
    private string $directory;

    public function __construct(string $directory)
    {
        $this->directory = rtrim($directory, '/\\');
    }

    /**
     * Retrieve a valid cached document, or null on miss / expiration.
     *
     * @return array{body: string, lastModified: int, etag: string, createdAt: int, expiresAt: int}|null
     */
    public function get(string $key, ?int $now = null): ?array
    {
        $path = $this->pathFor($key);
        if (!is_file($path)) {
            return null;
        }

        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $newlinePos = strpos($raw, "\n");
        if ($newlinePos === false) {
            return null;
        }

        $meta = json_decode(substr($raw, 0, $newlinePos), true);
        if (!is_array($meta) || !isset($meta['expiresAt'], $meta['lastModified'], $meta['etag'], $meta['createdAt'])) {
            return null;
        }

        $currentTime = $now ?? time();
        if ($currentTime >= (int) $meta['expiresAt']) {
            return null;
        }

        return [
            'body' => substr($raw, $newlinePos + 1),
            'lastModified' => (int) $meta['lastModified'],
            'etag' => (string) $meta['etag'],
            'createdAt' => (int) $meta['createdAt'],
            'expiresAt' => (int) $meta['expiresAt'],
        ];
    }

    /**
     * Persist a rendered document atomically.
     *
     * @return array{body: string, lastModified: int, etag: string, createdAt: int, expiresAt: int}
     */
    public function set(
        string $key,
        string $body,
        int $lastModified,
        int $ttlSeconds,
        ?int $nextScheduledTimestamp = null,
        ?int $now = null
    ): array {
        $currentTime = $now ?? time();
        $expiresAt = $currentTime + max(1, $ttlSeconds);
        if ($nextScheduledTimestamp !== null && $nextScheduledTimestamp > $currentTime) {
            $expiresAt = min($expiresAt, $nextScheduledTimestamp);
        }

        $etag = '"' . sha1($body) . '"';
        $entry = [
            'body' => $body,
            'lastModified' => $lastModified,
            'etag' => $etag,
            'createdAt' => $currentTime,
            'expiresAt' => $expiresAt,
        ];

        if (!$this->ensureDirectory()) {
            return $entry;
        }

        $header = json_encode([
            'createdAt' => $currentTime,
            'expiresAt' => $expiresAt,
            'lastModified' => $lastModified,
            'etag' => $etag,
        ], JSON_UNESCAPED_SLASHES);

        if (!is_string($header)) {
            return $entry;
        }

        $payload = $header . "\n" . $body;
        $target = $this->pathFor($key);
        $tempFile = @tempnam($this->directory, 'sm_');
        if ($tempFile === false) {
            return $entry;
        }

        if (@file_put_contents($tempFile, $payload, LOCK_EX) === false) {
            @unlink($tempFile);
            return $entry;
        }

        if (!@rename($tempFile, $target)) {
            @unlink($tempFile);
        }

        return $entry;
    }

    /**
     * Remove all cached rendered documents (preserves PushLogStore JSON and guard files).
     */
    public function invalidateAll(): int
    {
        if (!is_dir($this->directory)) {
            return 0;
        }

        $files = glob($this->directory . '/*.cache');
        if (!is_array($files)) {
            return 0;
        }

        $removed = 0;
        foreach ($files as $file) {
            if (is_file($file) && @unlink($file)) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Summary stats for the admin configuration panel.
     *
     * @return array{writable: bool, fileCount: int, totalBytes: int, latestMtime: int}
     */
    public function stats(): array
    {
        $writable = is_dir($this->directory) ? is_writable($this->directory) : is_writable(dirname($this->directory));
        $files = is_dir($this->directory) ? glob($this->directory . '/*.cache') : [];
        if (!is_array($files)) {
            $files = [];
        }

        $totalBytes = 0;
        $latestMtime = 0;
        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }
            $size = @filesize($file);
            if (is_int($size)) {
                $totalBytes += $size;
            }
            $mtime = @filemtime($file);
            if (is_int($mtime) && $mtime > $latestMtime) {
                $latestMtime = $mtime;
            }
        }

        return [
            'writable' => $writable,
            'fileCount' => count($files),
            'totalBytes' => $totalBytes,
            'latestMtime' => $latestMtime,
        ];
    }

    public function getDirectory(): string
    {
        return $this->directory;
    }

    private function pathFor(string $key): string
    {
        return $this->directory . '/' . sha1($key) . '.cache';
    }

    private function ensureDirectory(): bool
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0755, true) && !is_dir($this->directory)) {
            return false;
        }

        $htaccess = $this->directory . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n");
        }

        $indexHtml = $this->directory . '/index.html';
        if (!is_file($indexHtml)) {
            @file_put_contents($indexHtml, '');
        }

        return is_writable($this->directory);
    }
}
