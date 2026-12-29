# Varizbin PHP SDK

[![CI](https://github.com/varizbin/varizbin-php/actions/workflows/ci.yml/badge.svg)](https://github.com/varizbin/varizbin-php/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-black.svg)](LICENSE)

Official, zero-dependency PHP 8.1+ SDK for **[Varizbin (واریزبین)](https://varizbin.ir)** — automated card-to-card payment verification for Telegram and Bale bots.

- Direct deposit to seller bank card (zero commission, non-custodial)
- HMAC-SHA256 request signing with mandatory `X-Nonce` and `X-Content-SHA256` on receipt uploads
- Supports both **Webhook** (`X-Varizbin-Signature`) and **Long Polling** (`GET /api/v1/orders/{id}`)
- Full documentation: [https://varizbin.ir/docs](https://varizbin.ir/docs)
- Persian guide: [README.fa.md](README.fa.md)

## Quick Start

```php
<?php
require_once __DIR__ . '/VarizbinClient.php';

use Varizbin\Sdk\VarizbinClient;

$client = new VarizbinClient(
    'https://varizbin.ir',
    getenv('VARIZBIN_API_KEY'),
    getenv('VARIZBIN_API_SECRET')
);

$order = $client->create([
    'order_id' => 'inv-1001',
    'amount_toman' => 150000,
    'customer_ref' => 'tg:123456789',
]);

echo $order['data']['payable_amount_toman'];
```

## Included Files

- `VarizbinClient.php` — Primary client (`create`, `get`, `claim`, `cancel`, `simulatePay`, `verifyWebhook`)
- `bot_example.php` — Complete Telegram & Bale long-polling bot example
- `webhook_example.php` — Signed webhook receiver example
- `examples/laravel_webhook_controller.php` — Laravel webhook controller example
- `examples/nutgram_bot.php` — Nutgram Telegram bot framework example
- `.env.example` — Environment variable template (never commit real secrets)
- `test_sdk.php` — Offline unit tests

## Run Tests

```bash
php test_sdk.php
```

## Links

- Website: [https://varizbin.ir](https://varizbin.ir)
- API Docs: [https://varizbin.ir/docs](https://varizbin.ir/docs)
- Guides: [https://varizbin.ir/guides](https://varizbin.ir/guides)
- Node.js SDK: [varizbin/varizbin-node](https://github.com/varizbin/varizbin-node)
- Python SDK: [varizbin/varizbin-python](https://github.com/varizbin/varizbin-python)
- Go SDK: [varizbin/varizbin-go](https://github.com/varizbin/varizbin-go)
- C# SDK: [varizbin/varizbin-csharp](https://github.com/varizbin/varizbin-csharp)
