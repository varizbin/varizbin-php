<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Varizbin\Sdk\VarizbinClient;

/**
 * Laravel Webhook Controller example for Varizbin.
 *
 * Register route in routes/api.php (CSRF excluded automatically):
 *   Route::post('/webhooks/varizbin', [VarizbinWebhookController::class, 'handle']);
 */
final class VarizbinWebhookController
{
    public function handle(Request $request): Response
    {
        $client = new VarizbinClient(
            (string) config('services.varizbin.base_url', 'https://varizbin.ir'),
            (string) config('services.varizbin.api_key'),
            (string) config('services.varizbin.api_secret'),
        );

        $rawBody = $request->getContent();
        $headers = [
            'X-Varizbin-Timestamp' => (string) $request->header('X-Varizbin-Timestamp', ''),
            'X-Varizbin-Signature' => (string) $request->header('X-Varizbin-Signature', ''),
        ];

        if (!$client->verifyWebhook($rawBody, $headers)) {
            return response('invalid signature', 401);
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            return response('bad json', 400);
        }

        $event = (string) ($payload['event'] ?? '');
        $eventId = (string) ($payload['event_id'] ?? '');
        $order = is_array($payload['order'] ?? null) ? $payload['order'] : [];

        // TODO: Ensure eventId is processed idempotently in your database.
        if ($event === 'order.paid' && !empty($order['delivered_once'])) {
            // Deliver product / activate subscription for ($order['order_id'], $order['customer_ref'])
            logger()->info('Varizbin order paid', ['event_id' => $eventId, 'order_id' => $order['order_id'] ?? null]);
        }

        return response('ok', 200);
    }
}
