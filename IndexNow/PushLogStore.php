<?php

declare(strict_types=1);

namespace TypechoPlugin\Sitemap\IndexNow;

/**
 * Lightweight rolling JSON log (latest 20 entries) for IndexNow submissions.
 */
final class PushLogStore
{
    private const MAX_ENTRIES = 20;

    private string $filePath;

    public function __construct(string $cacheDirectory)
    {
        $this->filePath = rtrim($cacheDirectory, '/\\') . '/indexnow-log.json';
    }

    /**
     * @param array{
     *     time: int,
     *     trigger: string,
     *     status: string,
     *     httpCode: int,
     *     urlCount: int,
     *     sampleUrl: string,
     *     message: string
     * } $entry
     */
    public function append(array $entry): void
    {
        $entries = $this->recent();
        array_unshift($entries, $entry);
        $entries = array_slice($entries, 0, self::MAX_ENTRIES);

        $dir = dirname($this->filePath);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }

        $encoded = json_encode($entries, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (!is_string($encoded)) {
            return;
        }

        $tmp = @tempnam($dir, 'inl_');
        if ($tmp === false) {
            return;
        }

        if (@file_put_contents($tmp, $encoded, LOCK_EX) === false) {
            @unlink($tmp);
            return;
        }

        if (!@rename($tmp, $this->filePath)) {
            @unlink($tmp);
        }
    }

    /**
     * @return array<int, array{
     *     time: int,
     *     trigger: string,
     *     status: string,
     *     httpCode: int,
     *     urlCount: int,
     *     sampleUrl: string,
     *     message: string
     * }>
     */
    public function recent(): array
    {
        if (!is_file($this->filePath)) {
            return [];
        }

        $raw = @file_get_contents($this->filePath);
        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function clear(): void
    {
        if (is_file($this->filePath)) {
            @unlink($this->filePath);
        }
    }
}
