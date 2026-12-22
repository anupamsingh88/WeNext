<?php
/**
 * Unit Tests for PayU Seat-Lock Payment Logic.
 * Run: H:\php8\php.exe tests\PaymentTest.php
 */
if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

require_once __DIR__ . '/../includes/payment/PayUConfig.php';
require_once __DIR__ . '/../includes/payment/PayUClient.php';
require_once __DIR__ . '/../includes/payment/SeatOrderService.php';
require_once __DIR__ . '/../includes/student-portal.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

// 1. Request Hash Generation (exact 11-pipe PayU spec)
$key = 'gtKFFx';
$salt = '4R38IvwiV57FwVpsgOvTXBdLE4tHUXFW';
$params = [
    'key' => $key,
    'txnid' => 'WKTORD20261216001',
    'amount' => '500.00',
    'productinfo' => 'WeNext Seat Lock',
    'firstname' => 'Anupam',
    'email' => 'anupam@example.com',
    'udf1' => 'Full Stack Web',
    'udf2' => 'Pro',
    'udf3' => '',
    'udf4' => '',
    'udf5' => '',
];
$expectedForward = strtolower(hash('sha512', 'gtKFFx|WKTORD20261216001|500.00|WeNext Seat Lock|Anupam|anupam@example.com|Full Stack Web|Pro|||||||||' . $salt));
assertTrue(PayUClient::generateRequestHash($params, $salt) === $expectedForward, 'PayU forward SHA-512 hash matches spec');

// 2. Reverse Hash Verification (standard)
$post = $params;
$post['status'] = 'success';
$revParts = [$salt, 'success', '', '', '', '', '', '', '', '', 'Pro', 'Full Stack Web', 'anupam@example.com', 'Anupam', 'WeNext Seat Lock', '500.00', 'WKTORD20261216001', $key];
$post['hash'] = strtolower(hash('sha512', implode('|', $revParts)));
assertTrue(PayUClient::verifyResponseHash($post, $key, $salt) === true, 'PayU reverse SHA-512 hash verifies valid response');

// 3. Tampered amount fails reverse hash verification
$tampered = $post;
$tampered['amount'] = '1.00';
assertTrue(PayUClient::verifyResponseHash($tampered, $key, $salt) === false, 'Tampered amount is rejected by reverse hash check');

// 4. Tampered key fails reverse hash verification
$tamperedKey = $post;
$tamperedKey['key'] = 'OTHERKEY';
assertTrue(PayUClient::verifyResponseHash($tamperedKey, $key, $salt) === false, 'Tampered merchant key is rejected');

// 5. Reverse Hash Verification with additionalCharges
$postAdd = $post;
$postAdd['additionalCharges'] = '11.80';
$addParts = array_merge(['11.80'], $revParts);
$postAdd['hash'] = strtolower(hash('sha512', implode('|', $addParts)));
assertTrue(PayUClient::verifyResponseHash($postAdd, $key, $salt) === true, 'PayU reverse hash with additionalCharges verifies cleanly');

// 6. Sensitive payload sanitization redacts secrets and card fields
$sanitized = PayUClient::sanitizePayloadForLog([
    'txnid' => 'WKTORD123',
    'hash' => 'secret_hash_value',
    'salt' => 'secret_salt',
    'cardnum' => '4111111111111111',
    'status' => 'success',
]);
assertTrue(strpos($sanitized, 'secret_hash_value') === false && strpos($sanitized, '4111111111111111') === false, 'Audit payload sanitizer redacts hash, salt, and cardnum');

// 7. Seat key normalization is deterministic
$k1 = SeatOrderService::computeSeatKey(' User@Example.com ', '98765-43210', 'App Development');
$k2 = SeatOrderService::computeSeatKey('user@example.com', '9876543210', 'app development');
assertTrue($k1 === $k2, 'Seat key normalizes email, phone digits, and course casing');

// 8. Format amount always produces 2 decimals
assertTrue(PayUClient::formatAmount(500) === '500.00', 'formatAmount formats integer INR to 2 decimal places');

// 9. Hosted Checkout payload builds valid fields & hash
$checkout = PayUClient::buildHostedCheckoutPayload([
    'txnid'      => 'WKTORD20261217001',
    'amount_inr' => 500,
    'course'     => 'MERN Stack',
    'plan_tier'  => '5000',
    'full_name'  => 'Anupam Kumar',
    'email'      => 'anupam@example.com',
    'phone'      => '9876543210',
]);
assertTrue(
    !empty($checkout['action'])
    && ($checkout['fields']['txnid'] ?? '') === 'WKTORD20261217001'
    && ($checkout['fields']['amount'] ?? '') === '500.00'
    && !empty($checkout['fields']['hash'])
    && strpos((string) ($checkout['fields']['surl'] ?? ''), '/payment/callback') !== false,
    'buildHostedCheckoutPayload builds signed checkout form fields and callback URL'
);

// 10. Both 3000 and 5000 plans use 500 INR seat lock by default
assertTrue(
    PayUConfig::seatLockAmountForPlan('3000') === 500.00
    && PayUConfig::seatLockAmountForPlan('5000') === 500.00,
    'Both 3000 and 5000 plans default to Rs. 500 seat-lock fee'
);

// 11. studentResolvePlanBucket does not misclassify "Foundation + Projects" as 5000 Pro
assertTrue(
    studentResolvePlanBucket('₹3,000 · Foundation + Projects') === '3000'
    && studentResolvePlanBucket('3000') === '3000'
    && studentResolvePlanBucket('₹5,000 · Pro Production + LinkedIn & Resume') === '5000',
    'studentResolvePlanBucket maps 3000 Foundation + Projects to 3000 and 5000 Pro to 5000'
);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
