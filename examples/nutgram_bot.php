<?php
declare(strict_types=1);

/**
 * Nutgram (Telegram Bot Framework) integration example for Varizbin PHP SDK.
 *
 * Install Nutgram in your app: composer require nutgram/nutgram
 * Run with env vars from .env.example:
 *   BOT_TOKEN=... VARIZBIN_API_KEY=... VARIZBIN_API_SECRET=... php examples/nutgram_bot.php
 */

require_once __DIR__ . '/../VarizbinClient.php';
// require_once __DIR__ . '/../vendor/autoload.php';

use SergiX44\Nutgram\Nutgram;
use Varizbin\Sdk\VarizbinClient;

$bot = new Nutgram((string) getenv('BOT_TOKEN'));
$varizbin = new VarizbinClient(
    (string) (getenv('VARIZBIN_BASE_URL') ?: 'https://varizbin.ir'),
    (string) getenv('VARIZBIN_API_KEY'),
    (string) getenv('VARIZBIN_API_SECRET'),
);

$bot->onCommand('buy', function (Nutgram $bot) use ($varizbin): void {
    $orderId = 'inv-' . time() . '-' . $bot->userId();
    $res = $varizbin->create([
        'order_id' => $orderId,
        'amount_toman' => 150000,
        'customer_ref' => 'tg:' . $bot->userId(),
        'description' => 'Order from Nutgram bot',
    ]);

    $data = $res['data'] ?? [];
    $amount = number_format((int) ($data['payable_amount_toman'] ?? 0));
    $payUrl = (string) ($data['payment_url'] ?? '');

    $bot->sendMessage(
        "Order #{$orderId}\nPayable amount: {$amount} Toman\nPayment link: {$payUrl}"
    );
});

$bot->run();
