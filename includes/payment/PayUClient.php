<?php
/**
 * PayU India Payment Links (OAuth 2.0) & Postservice Client:
 * - OAuth 2.0 Client Credentials token exchange
 * - Create Payment Link (POST /payment-links)
 * - Verify Payment Link Status (GET /payment-links/{invoiceNumber})
 * - Optional SHA-512 reverse hash verification & cancel_refund_transaction
 * - Sensitive payload sanitization for audit logs
 */
require_once __DIR__ . '/PayUConfig.php';

final class PayUClient
{
    private const SENSITIVE_KEYS = [
        'hash', 'salt', 'key', 'client_secret', 'access_token', 'authorization',
        'cardnum', 'ccnum', 'ccvv', 'ccexpmon', 'ccexpyr',
        'card_token', 'netbanking_token', 'vpa', 'bank_ref_no', 'raw_card'
    ];

    public static function formatAmount(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }

    /**
     * Generates PayU SHA-512 forward hash (used for legacy/optional Key+Salt flows).
     */
    public static function generateRequestHash(array $params, string $salt): string
    {
        $parts = [
            (string) ($params['key'] ?? ''),
            (string) ($params['txnid'] ?? ''),
            (string) ($params['amount'] ?? ''),
            (string) ($params['productinfo'] ?? ''),
            (string) ($params['firstname'] ?? ''),
            (string) ($params['email'] ?? ''),
            (string) ($params['udf1'] ?? ''),
            (string) ($params['udf2'] ?? ''),
            (string) ($params['udf3'] ?? ''),
            (string) ($params['udf4'] ?? ''),
            (string) ($params['udf5'] ?? ''),
            '', '', '', '', '',
            $salt,
        ];

        return strtolower(hash('sha512', implode('|', $parts)));
    }

    /**
     * Verifies PayU reverse SHA-512 hash from surl/furl/webhook POST payload.
     */
    public static function verifyResponseHash(array $postData, string $expectedKey, string $salt): bool
    {
        $postedHash = strtolower(trim((string) ($postData['hash'] ?? '')));
        $postedKey  = (string) ($postData['key'] ?? '');
        if ($postedHash === '' || $expectedKey === '' || $salt === '' || !hash_equals($expectedKey, $postedKey)) {
            return false;
        }

        $parts = [
            $salt,
            (string) ($postData['status'] ?? ''),
            '', '', '', '', '',
            (string) ($postData['udf5'] ?? ''),
            (string) ($postData['udf4'] ?? ''),
            (string) ($postData['udf3'] ?? ''),
            (string) ($postData['udf2'] ?? ''),
            (string) ($postData['udf1'] ?? ''),
            (string) ($postData['email'] ?? ''),
            (string) ($postData['firstname'] ?? ''),
            (string) ($postData['productinfo'] ?? ''),
            (string) ($postData['amount'] ?? ''),
            (string) ($postData['txnid'] ?? ''),
            $expectedKey,
        ];

        $additionalCharges = trim((string) ($postData['additionalCharges'] ?? ''));
        if ($additionalCharges !== '') {
            array_unshift($parts, $additionalCharges);
        }

        $expectedHash = strtolower(hash('sha512', implode('|', $parts)));
        return hash_equals($expectedHash, $postedHash);
    }

    /**
     * Builds a server-signed PayU Hosted Checkout (_payment) form payload.
     * Supports localhost surl/furl browser redirects for full end-to-end card testing.
     *
     * @return array{action: string, fields: array<string, string>}
     */
    public static function buildHostedCheckoutPayload(array $order): array
    {
        $key    = PayUConfig::merchantKey();
        $salt   = PayUConfig::merchantSalt();
        $txnid  = (string) ($order['txnid'] ?? '');
        $amount = self::formatAmount((float) ($order['amount_inr'] ?? 0));
        $course = trim((string) ($order['course'] ?? 'Program'));
        $plan   = trim((string) ($order['plan_tier'] ?? ''));
        $cbUrl  = PayUConfig::callbackUrl();

        $firstName = trim((string) ($order['full_name'] ?? 'Student'));
        $firstPart = explode(' ', $firstName)[0] ?: 'Student';

        $fields = [
            'key'         => $key,
            'txnid'       => $txnid,
            'amount'      => $amount,
            'productinfo' => 'WeNext Seat Lock - ' . substr($course, 0, 50),
            'firstname'   => substr($firstPart, 0, 50),
            'email'       => (string) ($order['email'] ?? ''),
            'phone'       => (string) ($order['phone'] ?? ''),
            'surl'        => $cbUrl,
            'furl'        => $cbUrl,
            'udf1'        => substr($course, 0, 60),
            'udf2'        => substr($plan, 0, 40),
            'udf3'        => '',
            'udf4'        => '',
            'udf5'        => '',
        ];
        $fields['hash'] = self::generateRequestHash($fields, $salt);

        return [
            'action' => PayUConfig::checkoutUrl(),
            'fields' => $fields,
        ];
    }

    /**
     * Exchanges OAuth 2.0 client_id + client_secret for a PayU Bearer access token.
     *
     * @return array{ok: bool, token: string, error: string}
     */
    public static function getAccessToken(string $scope = 'create_payment_links update_payment_links read_payment_links'): array
    {
        static $cachedToken = null;
        static $cachedExpiry = 0;

        if ($cachedToken !== null && time() < ($cachedExpiry - 30)) {
            return ['ok' => true, 'token' => $cachedToken, 'error' => ''];
        }

        $clientId = PayUConfig::clientId();
        $clientSecret = PayUConfig::clientSecret();
        if ($clientId === '' || $clientSecret === '') {
            return ['ok' => false, 'token' => '', 'error' => 'PayU OAuth client credentials are not configured.'];
        }

        $resp = self::curlJsonWithRetry(
            PayUConfig::oauthTokenUrl(),
            'POST',
            http_build_query([
                'grant_type'    => 'client_credentials',
                'client_id'     => $clientId,
                'client_secret' => $clientSecret,
                'scope'         => $scope,
            ]),
            ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json']
        );

        if (!$resp['ok']) {
            return ['ok' => false, 'token' => '', 'error' => $resp['error']];
        }

        $token = trim((string) ($resp['data']['access_token'] ?? ''));
        if ($token === '') {
            $err = (string) ($resp['data']['error_description'] ?? ($resp['data']['message'] ?? 'PayU OAuth did not return an access_token.'));
            return ['ok' => false, 'token' => '', 'error' => $err];
        }

        $expiresIn = max(60, (int) ($resp['data']['expires_in'] ?? 3600));
        $cachedToken = $token;
        $cachedExpiry = time() + $expiresIn;

        return ['ok' => true, 'token' => $token, 'error' => ''];
    }

    /**
     * Creates a PayU Payment Link via POST /payment-links.
     *
     * @return array{ok: bool, payment_link_id: string, payment_link_url: string, error: string, raw: array}
     */
    public static function createPaymentLink(array $order): array
    {
        $auth = self::getAccessToken();
        if (!$auth['ok']) {
            return ['ok' => false, 'payment_link_id' => '', 'payment_link_url' => '', 'error' => $auth['error'], 'raw' => []];
        }

        $txnid = (string) $order['txnid'];
        $amount = (float) $order['amount_inr'];
        $cbBase = PayUConfig::callbackUrl() . '?order_txnid=' . urlencode($txnid);

        $localTz = new DateTimeZone(date_default_timezone_get() ?: 'UTC');
        $istTz   = new DateTimeZone('Asia/Kolkata');
        $expiryDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', (string) $order['expires_at'], $localTz)
            ?: new DateTimeImmutable('+' . PayUConfig::orderExpiryMinutes() . ' minutes', $localTz);
        $expiryIst = $expiryDt->setTimezone($istTz)->format('Y-m-d H:i:s');

        $payload = [
            'subAmount'               => round($amount, 2),
            'description'             => 'WeNext Seat Lock - ' . substr((string) ($order['course'] ?: 'Program'), 0, 70),
            'source'                  => 'API',
            'invoiceNumber'           => $txnid,
            'expiryDate'              => $expiryIst,
            'currency'                => 'INR',
            'tax'                     => 0,
            'shippingCharge'          => 0,
            'discount'                => 0,
            'adjustment'              => 0,
            'maxPaymentsAllowed'      => 1,
            'isAmountFilledByCustomer'=> false,
            'isPartialPaymentAllowed' => false,
            'viaEmail'                => false,
            'viaSms'                  => false,
            'viaWhatsapp'             => false,
            'customer'                => [
                'name'  => substr((string) $order['full_name'], 0, 60),
                'email' => (string) $order['email'],
                'phone' => (string) $order['phone'],
            ],
        ];

        $host = strtolower((string) parse_url(PayUConfig::appBaseUrl(), PHP_URL_HOST));
        if ($host !== '' && $host !== 'localhost' && $host !== '127.0.0.1') {
            $payload['successURL'] = $cbBase;
            $payload['failureURL'] = $cbBase;
        }

        $jsonBody = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $resp = self::curlJsonWithRetry(
            PayUConfig::paymentLinksUrl(),
            'POST',
            $jsonBody !== false ? $jsonBody : '{}',
            [
                'Authorization: Bearer ' . $auth['token'],
                'merchantId: ' . PayUConfig::merchantId(),
                'Content-Type: application/json',
                'Accept: application/json',
            ]
        );

        if (!$resp['ok']) {
            return ['ok' => false, 'payment_link_id' => '', 'payment_link_url' => '', 'error' => $resp['error'], 'raw' => []];
        }

        $data = $resp['data'];
        $result = is_array($data['result'] ?? null) ? $data['result'] : $data;
        $linkUrl = trim((string) ($result['paymentLink'] ?? ($result['payment_link'] ?? ($result['shortUrl'] ?? ''))));
        $linkId  = trim((string) ($result['invoiceNumber'] ?? ($result['id'] ?? $txnid)));

        if ($linkUrl === '' || (isset($data['status']) && (int) $data['status'] !== 0 && $linkUrl === '')) {
            $err = (string) ($data['message'] ?? ($data['error'] ?? 'PayU did not return a paymentLink URL.'));
            return ['ok' => false, 'payment_link_id' => '', 'payment_link_url' => '', 'error' => $err, 'raw' => $data];
        }

        return [
            'ok'               => true,
            'payment_link_id'  => $linkId,
            'payment_link_url' => $linkUrl,
            'error'            => '',
            'raw'              => $data,
        ];
    }

    /**
     * Queries PayU Payment Links API (GET /payment-links/{invoiceNumber}) for authoritative status.
     *
     * @return array{ok: bool, verified_paid: bool, gateway_status: string, mihpayid: string, amount: string, error: string, raw: array}
     */
    public static function verifyPayment(string $txnid): array
    {
        if (PayUConfig::hasOAuth()) {
            $auth = self::getAccessToken('read_payment_links');
            if (!$auth['ok']) {
                return [
                    'ok' => false, 'verified_paid' => false, 'gateway_status' => 'auth_error',
                    'mihpayid' => '', 'amount' => '0.00', 'error' => $auth['error'], 'raw' => [],
                ];
            }

            $url = rtrim(PayUConfig::paymentLinksUrl(), '/') . '/' . rawurlencode($txnid);
            $resp = self::curlJsonWithRetry($url, 'GET', null, [
                'Authorization: Bearer ' . $auth['token'],
                'merchantId: ' . PayUConfig::merchantId(),
                'Accept: application/json',
            ]);

            if ($resp['ok']) {
                $data = $resp['data'];
                $result = is_array($data['result'] ?? null) ? $data['result'] : $data;
                $linkStatus    = strtolower(trim((string) ($result['status'] ?? '')));
                $paymentStatus = strtolower(trim((string) ($result['paymentStatus'] ?? '')));
                $amountStatus  = strtolower(trim((string) ($result['amountStatus'] ?? '')));
                $gwStatus      = $paymentStatus !== '' ? $paymentStatus : $linkStatus;
                $paidAmt       = (string) ($result['totalAmountCollected'] ?? ($result['totalAmountPaid'] ?? ($result['amountPaid'] ?? ($result['subAmount'] ?? '0.00'))));
                $mihpayid      = '';
                $paidStatuses  = ['paid', 'success', 'captured', 'completed'];

                if (!empty($result['transactions']) && is_array($result['transactions'])) {
                    foreach (array_reverse($result['transactions']) as $txnItem) {
                        if (!is_array($txnItem)) {
                            continue;
                        }
                        $itemStatus = strtolower(trim((string) ($txnItem['status'] ?? '')));
                        $itemId     = trim((string) ($txnItem['mihpayid'] ?? ($txnItem['payuId'] ?? ($txnItem['transactionId'] ?? ''))));
                        if ($mihpayid === '' && $itemId !== '') {
                            $mihpayid = $itemId;
                        }
                        if ($gwStatus === '' && $itemStatus !== '') {
                            $gwStatus = $itemStatus;
                        }
                        if (in_array($itemStatus, $paidStatuses, true)) {
                            $gwStatus = $itemStatus;
                            if ($itemId !== '') {
                                $mihpayid = $itemId;
                            }
                            if (!empty($txnItem['amount'])) {
                                $paidAmt = (string) $txnItem['amount'];
                            }
                            break;
                        }
                    }
                }
                if ($mihpayid === '') {
                    $mihpayid = trim((string) ($result['mihpayid'] ?? ($result['transactionId'] ?? '')));
                }

                $isPaid = in_array($paymentStatus, $paidStatuses, true)
                    || $amountStatus === 'fully_paid'
                    || in_array($gwStatus, $paidStatuses, true);
                return [
                    'ok'             => true,
                    'verified_paid'  => $isPaid,
                    'gateway_status' => $gwStatus !== '' ? $gwStatus : 'unknown',
                    'mihpayid'       => $mihpayid,
                    'amount'         => $paidAmt,
                    'error'          => (string) ($data['message'] ?? ''),
                    'raw'            => $result,
                ];
            }
        }

        // Fallback to Key+Salt postservice verify_payment if configured
        $key = PayUConfig::merchantKey();
        $salt = PayUConfig::merchantSalt();
        if ($key === '' || $salt === '') {
            return [
                'ok' => false, 'verified_paid' => false, 'gateway_status' => 'unconfigured',
                'mihpayid' => '', 'amount' => '0.00', 'error' => 'PayU credentials not configured.', 'raw' => [],
            ];
        }

        $command = 'verify_payment';
        $hash = strtolower(hash('sha512', implode('|', [$key, $command, $txnid, $salt])));
        $resp = self::curlJsonWithRetry(
            PayUConfig::infoUrl(),
            'POST',
            http_build_query(['key' => $key, 'command' => $command, 'var1' => $txnid, 'hash' => $hash]),
            ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json']
        );

        if (!$resp['ok']) {
            return [
                'ok' => false, 'verified_paid' => false, 'gateway_status' => 'api_error',
                'mihpayid' => '', 'amount' => '0.00', 'error' => $resp['error'], 'raw' => [],
            ];
        }

        $data = $resp['data'];
        $txnDetail = $data['transaction_details'][$txnid] ?? null;
        if (!is_array($txnDetail)) {
            return [
                'ok' => false, 'verified_paid' => false, 'gateway_status' => 'not_found',
                'mihpayid' => '', 'amount' => '0.00',
                'error' => (string) ($data['msg'] ?? 'Transaction not found in PayU verify_payment response.'),
                'raw' => $data,
            ];
        }

        $gwStatus = strtolower(trim((string) ($txnDetail['status'] ?? '')));
        return [
            'ok'             => true,
            'verified_paid'  => $gwStatus === 'success',
            'gateway_status' => $gwStatus,
            'mihpayid'       => trim((string) ($txnDetail['mihpayid'] ?? '')),
            'amount'         => trim((string) ($txnDetail['amt'] ?? ($txnDetail['transaction_amount'] ?? '0.00'))),
            'error'          => (string) ($txnDetail['error_Message'] ?? ''),
            'raw'            => $txnDetail,
        ];
    }

    /**
     * Calls PayU cancel_refund_transaction API (requires Merchant Key + Salt + mihpayid).
     *
     * @return array{ok: bool, refund_id: string, message: string}
     */
    public static function refundTransaction(string $mihpayid, string $txnid, float $amount): array
    {
        $key  = PayUConfig::merchantKey();
        $salt = PayUConfig::merchantSalt();
        if ($key === '' || $salt === '' || $mihpayid === '') {
            return [
                'ok' => false,
                'refund_id' => '',
                'message' => 'Auto-refund requires PayU Key/Salt and mihpayid; flagged for manual refund.',
            ];
        }

        $command = 'cancel_refund_transaction';
        $refundToken = 'RF_' . substr($txnid, 0, 20) . '_' . bin2hex(random_bytes(3));
        $amtStr = self::formatAmount($amount);
        $hash = strtolower(hash('sha512', implode('|', [$key, $command, $mihpayid, $salt])));

        $resp = self::curlJsonWithRetry(
            PayUConfig::infoUrl(),
            'POST',
            http_build_query([
                'key' => $key, 'command' => $command, 'var1' => $mihpayid,
                'var2' => $refundToken, 'var3' => $amtStr, 'hash' => $hash,
            ]),
            ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json']
        );

        if (!$resp['ok']) {
            return ['ok' => false, 'refund_id' => '', 'message' => $resp['error']];
        }

        $data = $resp['data'];
        $status = (int) ($data['status'] ?? 0);
        $requestId = (string) ($data['request_id'] ?? ($data['mihpayid'] ?? $refundToken));
        if ($status === 1) {
            return ['ok' => true, 'refund_id' => $requestId, 'message' => (string) ($data['msg'] ?? 'Refund initiated')];
        }

        return [
            'ok' => false,
            'refund_id' => '',
            'message' => (string) ($data['msg'] ?? 'PayU refund API declined or returned status 0.'),
        ];
    }

    public static function sanitizePayloadForLog(array $payload): string
    {
        $clean = [];
        foreach ($payload as $k => $v) {
            $lk = strtolower((string) $k);
            if (in_array($lk, self::SENSITIVE_KEYS, true)) {
                $clean[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $clean[$k] = '[ARRAY]';
            } else {
                $clean[$k] = substr((string) $v, 0, 160);
            }
        }
        $json = json_encode($clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return $json !== false ? substr($json, 0, 2000) : '{}';
    }

    /**
     * Executes an HTTP request with strict timeouts and up to 2 safe retries on transient errors.
     * Uses cURL when available, with an OpenSSL stream fallback for Apache setups without php_curl.
     *
     * @return array{ok: bool, data: array, error: string}
     */
    private static function curlJsonWithRetry(string $url, string $method, ?string $body, array $headers): array
    {
        $useCurl = function_exists('curl_init');
        $delaysUs = [0, 300000, 800000];
        $lastErr = 'Unknown gateway error.';

        foreach ($delaysUs as $delayUs) {
            if ($delayUs > 0) {
                usleep($delayUs);
            }

            if ($useCurl) {
                $ch = curl_init($url);
                $opts = [
                    CURLOPT_CUSTOMREQUEST  => $method,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_TIMEOUT        => 15,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_HTTPHEADER     => $headers,
                ];
                if ($body !== null && $method !== 'GET') {
                    $opts[CURLOPT_POSTFIELDS] = $body;
                }
                curl_setopt_array($ch, $opts);

                $respBody = curl_exec($ch);
                $curlErr = curl_error($ch);
                $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($respBody === false || $curlErr !== '') {
                    $lastErr = 'Gateway network error: ' . $curlErr;
                    continue;
                }
            } else {
                $httpOpts = [
                    'method'        => $method,
                    'header'        => implode("\r\n", $headers),
                    'timeout'       => 15,
                    'ignore_errors' => true,
                ];
                if ($body !== null && $method !== 'GET') {
                    $httpOpts['content'] = $body;
                }
                $sslOpts = [
                    'verify_peer'      => true,
                    'verify_peer_name' => true,
                ];
                if (is_file('H:/php8/cacert.pem')) {
                    $sslOpts['cafile'] = 'H:/php8/cacert.pem';
                }
                $ctx = stream_context_create(['http' => $httpOpts, 'ssl' => $sslOpts]);
                $respBody = @file_get_contents($url, false, $ctx);
                $httpCode = 0;
                if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
                    $httpCode = (int) $m[1];
                }
                if ($respBody === false) {
                    $lastErr = 'Gateway network error (stream).';
                    continue;
                }
            }

            if ($httpCode >= 500) {
                $lastErr = "Gateway returned HTTP {$httpCode}.";
                continue;
            }

            $decoded = json_decode($respBody, true);
            if (!is_array($decoded)) {
                $lastErr = 'Invalid JSON response from PayU API (HTTP ' . $httpCode . ').';
                continue;
            }

            if ($httpCode >= 400) {
                $msg = (string) ($decoded['message'] ?? ($decoded['error_description'] ?? ($decoded['error'] ?? "Gateway returned HTTP {$httpCode}.")));
                return ['ok' => false, 'data' => $decoded, 'error' => $msg];
            }

            return ['ok' => true, 'data' => $decoded, 'error' => ''];
        }

        return ['ok' => false, 'data' => [], 'error' => $lastErr];
    }
}
