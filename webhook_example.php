<?php
declare(strict_types=1);

/**
 * Example Varizbin signed webhook receiver in PHP.
 */

require_once __DIR__ . '/VarizbinClient.php';

use Varizbin\Sdk\VarizbinClient;

$baseUrl = (string) (getenv('VARIZBIN_BASE_URL') ?: 'https://varizbin.ir');
$apiKey = (string) (getenv('VARIZBIN_API_KEY') ?: '');
$apiSecret = (string) (getenv('VARIZBIN_API_SECRET') ?: '');

$client = new VarizbinClient($baseUrl, $apiKey, $apiSecret);

$rawBody = (string) (file_get_contents('php://input') ?: '');
if (function_exists('getallheaders')) {
    $headers = getallheaders() ?: [];
} else {
    $headers = [];
    foreach ($_SERVER as $k => $v) {
        if (str_starts_with($k, 'HTTP_')) {
            $name = str_replace('_', '-', substr($k, 5));
            $headers[$name] = (string) $v;
        }
    }
}

if (!$client->verifyWebhook($rawBody, $headers)) {
    http_response_code(401);
    exit('Invalid signature');
}

$event = json_decode($rawBody, true);
$eventType = $event['event'] ?? '';
$eventId = $event['event_id'] ?? '';
$order = $event['order'] ?? [];

// Always persist event_id and order.id in your database to guarantee one-time delivery!
if ($eventType === 'order.paid' && !empty($order['delivered_once'])) {
    error_log("Delivered order {$order['order_id']} (event {$eventId})");
}

http_response_code(200);
echo 'ok';
