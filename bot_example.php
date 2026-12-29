<?php
declare(strict_types=1);

/**
 * ربات نمونهٔ کامل PHP واریزبین (Varizbin) برای تلگرام و بله (Long Polling بدون نیاز به دامنه عمومی).
 * اجرا:
 *   PLATFORM=telegram BOT_TOKEN=123:ABC VARIZBIN_API_KEY=pk_test_... VARIZBIN_API_SECRET=sk_test_... php bot_example.php
 *   یا برای بله:
 *   PLATFORM=bale BOT_TOKEN=... VARIZBIN_API_KEY=pk_test_... VARIZBIN_API_SECRET=sk_test_... php bot_example.php
 */

require_once __DIR__ . '/VarizbinClient.php';

use Varizbin\Sdk\VarizbinClient;

$platform = getenv('PLATFORM') ?: 'telegram'; // telegram | bale
$botToken = getenv('BOT_TOKEN') ?: '';
$apiBase = $platform === 'bale' ? 'https://tapi.bale.ai' : 'https://api.telegram.org';
$varizbin = new VarizbinClient(
    (string) (getenv('VARIZBIN_BASE_URL') ?: 'https://varizbin.ir'),
    (string) (getenv('VARIZBIN_API_KEY') ?: ''),
    (string) (getenv('VARIZBIN_API_SECRET') ?: '')
);

if ($botToken === '') {
    exit("لطفاً متغیر BOT_TOKEN را تنظیم کنید.\n");
}

function botCall(string $apiBase, string $token, string $method, array $params = []): array
{
    $ch = curl_init("{$apiBase}/bot{$token}/{$method}");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $params === [] ? '{}' : (json_encode($params, JSON_UNESCAPED_UNICODE) ?: '{}'),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 35,
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);
    return is_string($raw) ? (json_decode($raw, true) ?: []) : [];
}

$offset = 0;
$delivered = []; // در پروژه واقعی در دیتابیس ذخیره شود

echo "ربات نمونه واریزبین ({$platform}) شروع به کار کرد...\n";

while (true) {
    try {
        $updates = botCall($apiBase, $botToken, 'getUpdates', ['offset' => $offset, 'timeout' => 25]);
        if (empty($updates['ok'])) {
            sleep(3);
            continue;
        }
        foreach ($updates['result'] ?? [] as $u) {
            $offset = (int) $u['update_id'] + 1;
            $msg = $u['message'] ?? null;
            $cb = $u['callback_query'] ?? null;

            if ($msg) {
                $chatId = $msg['chat']['id'] ?? null;
                if ($chatId === null) continue;
                $text = trim((string) ($msg['text'] ?? ''));

                if ($text === '/start' || $text === '/buy') {
                    $merchantOrderId = 'ord-' . $chatId . '-' . time();
                    $res = $varizbin->create([
                        'order_id' => $merchantOrderId,
                        'amount_toman' => 50000,
                        'customer_ref' => "{$platform}:{$chatId}",
                        'description' => 'خرید محصول نمونه',
                    ]);
                    if (!empty($res['ok'])) {
                        $d = $res['data'];
                        $reply = "💳 فاکتور پرداخت ایجاد شد\n\n"
                            . "مبلغ دقیق واریزی: " . number_format((int) $d['payable_amount_toman']) . " تومان\n"
                            . "شماره کارت: {$d['card']['number']}\n"
                            . "به نام: {$d['card']['holder_name']} ({$d['card']['bank_name']})\n"
                            . "صفحه پرداخت: {$d['payment_url']}\n\n"
                            . "⚠️ لطفاً دقیقاً همین مبلغ را واریز کنید تا خودکار تأیید شود.";
                        botCall($apiBase, $botToken, 'sendMessage', [
                            'chat_id' => $chatId,
                            'text' => $reply,
                            'reply_markup' => [
                                'inline_keyboard' => [
                                    [['text' => '🔄 بررسی وضعیت پرداخت', 'callback_data' => 'check:' . $d['id']]],
                                    [['text' => '✅ واریز کردم', 'callback_data' => 'claim:' . $d['id']]],
                                    [['text' => '❌ لغو سفارش', 'callback_data' => 'cancel:' . $d['id']]],
                                ],
                            ],
                        ]);
                    } else {
                        $err = $res['error']['message'] ?? 'خطای نامشخص';
                        botCall($apiBase, $botToken, 'sendMessage', ['chat_id' => $chatId, 'text' => "خطا: {$err}"]);
                    }
                }
            } elseif ($cb) {
                $chatId = $cb['message']['chat']['id'] ?? null;
                if ($chatId === null) {
                    if (!empty($cb['id'])) {
                        botCall($apiBase, $botToken, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);
                    }
                    continue;
                }
                $data = (string) ($cb['data'] ?? '');
                [$action, $orderUuid] = array_pad(explode(':', $data, 2), 2, '');
                botCall($apiBase, $botToken, 'answerCallbackQuery', ['callback_query_id' => $cb['id']]);

                if ($action === 'check' && $orderUuid !== '') {
                    $st = $varizbin->get($orderUuid);
                    if (!empty($st['ok'])) {
                        $order = $st['data'];
                        if ($order['status'] === 'paid' && empty($delivered[$orderUuid])) {
                            $delivered[$orderUuid] = true;
                            botCall($apiBase, $botToken, 'sendMessage', ['chat_id' => $chatId, 'text' => "✅ پرداخت شما تأیید شد! سفارش {$order['order_id']} تحویل داده شد."]);
                        } else {
                            botCall($apiBase, $botToken, 'sendMessage', ['chat_id' => $chatId, 'text' => "وضعیت سفارش: {$order['status']}"]);
                        }
                    } else {
                        $err = $st['error']['message'] ?? 'خطا در بررسی وضعیت سفارش';
                        botCall($apiBase, $botToken, 'sendMessage', ['chat_id' => $chatId, 'text' => "خطا: {$err}"]);
                    }
                } elseif ($action === 'claim' && $orderUuid !== '') {
                    $cl = $varizbin->claim($orderUuid);
                    $msgText = !empty($cl['ok'])
                        ? '⏳ درخواست بررسی شما ثبت شد. به محض تأیید پیامک یا بررسی فروشنده اطلاع می‌دهیم.'
                        : 'خطا: ' . ($cl['error']['message'] ?? 'امکان ثبت وجود ندارد');
                    botCall($apiBase, $botToken, 'sendMessage', ['chat_id' => $chatId, 'text' => $msgText]);
                } elseif ($action === 'cancel' && $orderUuid !== '') {
                    $cn = $varizbin->cancel($orderUuid);
                    $msgText = !empty($cn['ok']) ? 'سفارش لغو شد.' : 'امکان لغو این سفارش وجود ندارد.';
                    botCall($apiBase, $botToken, 'sendMessage', ['chat_id' => $chatId, 'text' => $msgText]);
                }
            }
        }
    } catch (\Throwable $e) {
        fwrite(STDERR, 'Loop error: ' . $e->getMessage() . "\n");
        sleep(3);
    }
}
