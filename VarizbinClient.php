<?php
declare(strict_types=1);

namespace Varizbin\Sdk;

use RuntimeException;

/**
 * Official PHP SDK for Varizbin (automated card-to-card payment verification for Telegram & Bale bots).
 * Zero external dependencies. Requires PHP 8.1+ with ext-curl and ext-json.
 */
final class VarizbinClient
{
    private string $baseUrl;
    private string $apiKey;
    private string $apiSecret;
    private int $timeout;

    public function __construct(string $baseUrl, string $apiKey, string $apiSecret, int $timeout = 15)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->apiKey = $apiKey;
        $this->apiSecret = $apiSecret;
        $this->timeout = $timeout;
    }

    /**
     * Create a new payment order (idempotent on order_id per bot).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->request('POST', '/api/v1/orders', $params);
    }

    /**
     * Fetch order status (recommended for long-polling bots without a public URL).
     *
     * @return array<string, mixed>
     */
    public function get(string $orderId, bool $byMerchantId = false): array
    {
        $path = '/api/v1/orders/' . rawurlencode($orderId) . ($byMerchantId ? '?by=merchant' : '');
        return $this->request('GET', $path);
    }

    /**
     * Submit customer claim ("I paid") with optional receipt file (image or PDF, max 5 MB).
     *
     * @return array<string, mixed>
     */
    public function claim(string $orderId, ?string $receiptFilePath = null, bool $byMerchantId = false): array
    {
        $path = '/api/v1/orders/' . rawurlencode($orderId) . '/claim' . ($byMerchantId ? '?by=merchant' : '');
        if ($receiptFilePath !== null) {
            if (!is_file($receiptFilePath)) {
                throw new RuntimeException("Receipt file not found: {$receiptFilePath}");
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($receiptFilePath) ?: 'application/octet-stream';
            $multipart = [
                'receipt' => new \CURLFile($receiptFilePath, $mime, basename($receiptFilePath)),
            ];
            return $this->requestMultipart('POST', $path, $multipart);
        }
        return $this->request('POST', $path, []);
    }

    /**
     * Cancel a pending order.
     *
     * @return array<string, mixed>
     */
    public function cancel(string $orderId, bool $byMerchantId = false): array
    {
        $path = '/api/v1/orders/' . rawurlencode($orderId) . '/cancel' . ($byMerchantId ? '?by=merchant' : '');
        return $this->request('POST', $path, []);
    }

    /**
     * Simulate payment in test mode (requires pk_test_... API key).
     *
     * @return array<string, mixed>
     */
    public function simulatePay(string $orderId, bool $byMerchantId = false): array
    {
        $path = '/api/v1/orders/' . rawurlencode($orderId) . '/simulate-pay' . ($byMerchantId ? '?by=merchant' : '');
        return $this->request('POST', $path, []);
    }

    /**
     * Build the HMAC-SHA256 request signature using the Varizbin canonical string format.
     */
    public function sign(string $method, string $pathWithQuery, string $timestamp, string $nonce, string $rawBodyOrHash = ''): string
    {
        $canonical = strtoupper($method) . "\n" . $pathWithQuery . "\n" . $timestamp . "\n" . $nonce . "\n" . $rawBodyOrHash;
        return hash_hmac('sha256', $canonical, $this->apiSecret);
    }

    /**
     * Verify HMAC-SHA256 signature on an incoming Varizbin webhook request.
     *
     * @param array<string, string> $headers
     */
    public function verifyWebhook(string $rawBody, array $headers, int $maxAgeSeconds = 300): bool
    {
        $norm = [];
        foreach ($headers as $k => $v) {
            $norm[strtolower((string) $k)] = (string) $v;
        }
        $ts = trim($norm['x-varizbin-timestamp'] ?? '');
        $sig = strtolower(trim($norm['x-varizbin-signature'] ?? ''));
        if ($ts === '' || $sig === '' || !ctype_digit($ts) || strlen($sig) !== 64 || !ctype_xdigit($sig)) {
            return false;
        }
        if (abs(time() - (int) $ts) > $maxAgeSeconds) {
            return false;
        }
        $expected = hash_hmac('sha256', $ts . '.' . $rawBody, $this->apiSecret);
        return hash_equals($expected, $sig);
    }

    /**
     * @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    private function request(string $method, string $pathWithQuery, ?array $body = null): array
    {
        $rawBody = ($body !== null && $method !== 'GET')
            ? (json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}')
            : '';
        $ts = (string) time();
        $nonce = bin2hex(random_bytes(12));
        $sig = $this->sign($method, $pathWithQuery, $ts, $nonce, $rawBody);

        $headers = [
            'Accept: application/json',
            'X-API-Key: ' . $this->apiKey,
            'X-Timestamp: ' . $ts,
            'X-Nonce: ' . $nonce,
            'X-Signature: ' . $sig,
        ];
        if ($rawBody !== '') {
            $headers[] = 'Content-Type: application/json; charset=utf-8';
        }

        $ch = curl_init($this->baseUrl . $pathWithQuery);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL session');
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        if ($rawBody !== '') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $rawBody);
        }

        $resp = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($resp === false) {
            throw new RuntimeException('API connection error: ' . $err);
        }
        $decoded = json_decode($resp, true);
        if (!is_array($decoded)) {
            throw new RuntimeException("Invalid JSON response from server (HTTP {$httpCode})");
        }
        $decoded['_http_status'] = $httpCode;
        return $decoded;
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function requestMultipart(string $method, string $pathWithQuery, array $fields): array
    {
        $ts = (string) time();
        $nonce = bin2hex(random_bytes(12));
        $receiptHash = hash('sha256', '');
        if (isset($fields['receipt']) && $fields['receipt'] instanceof \CURLFile) {
            $fileHash = hash_file('sha256', $fields['receipt']->getFilename());
            if ($fileHash === false) {
                throw new RuntimeException('Failed to hash receipt file.');
            }
            $receiptHash = strtolower($fileHash);
        }
        $sig = $this->sign($method, $pathWithQuery, $ts, $nonce, $receiptHash);

        $ch = curl_init($this->baseUrl . $pathWithQuery);
        if ($ch === false) {
            throw new RuntimeException('Failed to initialize cURL session');
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_POSTFIELDS => $fields,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'X-API-Key: ' . $this->apiKey,
                'X-Timestamp: ' . $ts,
                'X-Nonce: ' . $nonce,
                'X-Content-SHA256: ' . $receiptHash,
                'X-Signature: ' . $sig,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => max(30, $this->timeout),
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $resp = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($resp === false) {
            throw new RuntimeException('Receipt upload error: ' . $err);
        }
        $decoded = json_decode($resp, true);
        if (!is_array($decoded)) {
            throw new RuntimeException("Invalid JSON response from server (HTTP {$httpCode})");
        }
        $decoded['_http_status'] = $httpCode;
        return $decoded;
    }
}
