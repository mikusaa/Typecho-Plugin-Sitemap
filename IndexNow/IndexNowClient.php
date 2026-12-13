<?php

declare(strict_types=1);

namespace TypechoPlugin\Sitemap\IndexNow;

use Typecho\Http\Client;
use TypechoPlugin\Sitemap\Core\Config;

/**
 * Non-blocking IndexNow submission client with pluggable transport for offline testing.
 */
final class IndexNowClient
{
    private const TIMEOUT_SECONDS = 3;

    /** @var callable(string, string): array{status: int, error: string}|null */
    private $transport;

    private ?PushLogStore $logStore;

    /**
     * @param callable(string, string): array{status: int, error: string}|null $transport
     */
    public function __construct(?PushLogStore $logStore = null, ?callable $transport = null)
    {
        $this->logStore = $logStore;
        $this->transport = $transport;
    }

    /**
     * Submit one or more URLs to the configured IndexNow endpoint.
     *
     * @param string[] $urls
     * @return array{ok: bool, status: string, httpCode: int, message: string}
     */
    public function submit(
        Config $config,
        string $siteUrl,
        string $keyLocation,
        array $urls,
        string $trigger = 'publish'
    ): array {
        $cleanUrls = [];
        foreach ($urls as $url) {
            $trimmed = trim($url);
            if ($trimmed !== '' && filter_var($trimmed, FILTER_VALIDATE_URL) !== false) {
                $cleanUrls[] = $trimmed;
            }
        }
        $cleanUrls = array_values(array_unique($cleanUrls));

        if ($cleanUrls === []) {
            return ['ok' => false, 'status' => 'skipped', 'httpCode' => 0, 'message' => '没有可推送的有效 URL'];
        }

        if (!$config->hasActiveIndexNowKey()) {
            return ['ok' => false, 'status' => 'skipped', 'httpCode' => 0, 'message' => 'IndexNow 未启用或 Key 无效'];
        }

        $host = strtolower((string) parse_url($siteUrl, PHP_URL_HOST));
        if ($host === '') {
            return $this->recordAndReturn($trigger, $cleanUrls, false, 'error', 0, '无法解析站点域名');
        }

        if ($config->indexNowSkipLocal && self::isLocalHost($host)) {
            return $this->recordAndReturn($trigger, $cleanUrls, false, 'skipped', 0, '已跳过本地或内网域名 (' . $host . ')');
        }

        $payload = json_encode([
            'host' => $host,
            'key' => $config->indexNowKey,
            'keyLocation' => $keyLocation,
            'urlList' => array_slice($cleanUrls, 0, 10000),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (!is_string($payload)) {
            return $this->recordAndReturn($trigger, $cleanUrls, false, 'error', 0, '请求体 JSON 编码失败');
        }

        $response = $this->send($config->indexNowEndpoint, $payload);
        $httpCode = $response['status'];
        $error = $response['error'];

        if ($error !== '') {
            return $this->recordAndReturn($trigger, $cleanUrls, false, 'error', $httpCode, $error);
        }

        if ($httpCode === 200 || $httpCode === 202) {
            return $this->recordAndReturn($trigger, $cleanUrls, true, 'ok', $httpCode, '推送成功 (HTTP ' . $httpCode . ')');
        }

        return $this->recordAndReturn($trigger, $cleanUrls, false, 'error', $httpCode, '远端拒绝 (HTTP ' . $httpCode . ')');
    }

    public static function isLocalHost(string $host): bool
    {
        $normalized = strtolower(trim($host, '[]'));
        if ($normalized === '' || $normalized === 'localhost') {
            return true;
        }

        foreach (['.local', '.localhost', '.test', '.invalid', '.lan'] as $suffix) {
            if (str_ends_with($normalized, $suffix)) {
                return true;
            }
        }

        if (filter_var($normalized, FILTER_VALIDATE_IP) !== false) {
            $isPublic = filter_var(
                $normalized,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
            return $isPublic === false;
        }

        return false;
    }

    /**
     * @return array{status: int, error: string}
     */
    private function send(string $endpoint, string $jsonPayload): array
    {
        if ($this->transport !== null) {
            return ($this->transport)($endpoint, $jsonPayload);
        }

        try {
            $client = Client::get();
            if ($client === false || $client === null) {
                return ['status' => 0, 'error' => '当前 PHP 环境未启用可用的 HTTP 客户端扩展'];
            }

            $client->setTimeout(self::TIMEOUT_SECONDS)
                ->setHeader('Content-Type', 'application/json; charset=utf-8')
                ->setHeader('User-Agent', 'Typecho-Plugin-Sitemap/1.0 (+https://github.com/mikusaa/Typecho-Plugin-Sitemap)')
                ->setData($jsonPayload)
                ->send($endpoint);

            return [
                'status' => (int) $client->getResponseStatus(),
                'error' => '',
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 0,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param string[] $urls
     * @return array{ok: bool, status: string, httpCode: int, message: string}
     */
    private function recordAndReturn(
        string $trigger,
        array $urls,
        bool $ok,
        string $status,
        int $httpCode,
        string $message
    ): array {
        if ($this->logStore !== null) {
            $this->logStore->append([
                'time' => time(),
                'trigger' => $trigger,
                'status' => $status,
                'httpCode' => $httpCode,
                'urlCount' => count($urls),
                'sampleUrl' => $urls[0] ?? '',
                'message' => $message,
            ]);
        }

        return [
            'ok' => $ok,
            'status' => $status,
            'httpCode' => $httpCode,
            'message' => $message,
        ];
    }
}
