<?php
declare(strict_types=1);

require_once __DIR__ . '/VarizbinClient.php';

use Varizbin\Sdk\VarizbinClient;

function assertTrue(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
}

$secret = 'test_secret_key_for_unit_tests_only';
$client = new VarizbinClient('https://varizbin.ir', 'pk_test_demo', $secret);

// 1. Canonical HMAC-SHA256 request signature
$expectedSig = hash_hmac('sha256', "POST\n/api/v1/orders\n1700000000\nabc123def456\n{\"a\":1}", $secret);
assertTrue(
    hash_equals($expectedSig, $client->sign('post', '/api/v1/orders', '1700000000', 'abc123def456', '{"a":1}')),
    'Canonical request HMAC signature mismatch'
);

// 2. Valid X-Varizbin-* webhook signature (case-insensitive)
$now = (string) time();
$raw = '{"event":"order.paid","event_id":"evt_1","order":{"id":"ord_1","delivered_once":true}}';
$sig = hash_hmac('sha256', $now . '.' . $raw, $secret);
assertTrue(
    $client->verifyWebhook($raw, ['X-Varizbin-Timestamp' => $now, 'X-Varizbin-Signature' => $sig]),
    'Valid X-Varizbin-* webhook signature should pass'
);
assertTrue(
    $client->verifyWebhook($raw, ['x-varizbin-timestamp' => $now, 'x-varizbin-signature' => strtoupper($sig)]),
    'Case-insensitive X-Varizbin-* webhook headers should pass'
);

// 3. Reject unknown webhook headers
assertTrue(
    !$client->verifyWebhook($raw, ['x-unknown-timestamp' => $now, 'x-unknown-signature' => $sig]),
    'Unknown webhook headers must be rejected'
);

// 4. Reject tampered payload
assertTrue(
    !$client->verifyWebhook($raw . ' ', ['X-Varizbin-Timestamp' => $now, 'X-Varizbin-Signature' => $sig]),
    'Tampered webhook payload must be rejected'
);

// 5. Reject expired timestamp (> 5 min)
$oldTs = (string) (time() - 600);
$oldSig = hash_hmac('sha256', $oldTs . '.' . $raw, $secret);
assertTrue(
    !$client->verifyWebhook($raw, ['X-Varizbin-Timestamp' => $oldTs, 'X-Varizbin-Signature' => $oldSig]),
    'Expired webhook timestamp must be rejected'
);

// 6. Reject malformed headers
assertTrue(
    !$client->verifyWebhook($raw, ['X-Varizbin-Timestamp' => 'abc', 'X-Varizbin-Signature' => $sig]),
    'Non-numeric timestamp must be rejected'
);
assertTrue(
    !$client->verifyWebhook($raw, ['X-Varizbin-Timestamp' => $now, 'X-Varizbin-Signature' => 'deadbeef']),
    'Short signature must be rejected'
);

echo "OK: All 7 PHP SDK offline unit tests passed.\n";
