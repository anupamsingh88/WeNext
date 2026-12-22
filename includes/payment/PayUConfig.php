<?php
/**
 * PayU & Seat-Lock Configuration Loader.
 * Supports PayU Payment Links API (OAuth 2.0) and optional Key/Salt verification.
 */
require_once __DIR__ . '/../env.php';

final class PayUConfig
{
    public const TEST_OAUTH_URL         = 'https://uat-accounts.payu.in/oauth/token';
    public const LIVE_OAUTH_URL         = 'https://accounts.payu.in/oauth/token';
    public const TEST_PAYMENT_LINKS_URL = 'https://uatoneapi.payu.in/payment-links';
    public const LIVE_PAYMENT_LINKS_URL = 'https://oneapi.payu.in/payment-links';
    public const TEST_INFO_URL          = 'https://test.payu.in/merchant/postservice.php?form=2';
    public const LIVE_INFO_URL          = 'https://info.payu.in/merchant/postservice.php?form=2';
    public const TEST_CHECKOUT_URL      = 'https://test.payu.in/_payment';
    public const LIVE_CHECKOUT_URL      = 'https://secure.payu.in/_payment';

    public static function mode(): string
    {
        $mode = strtolower(trim(envValue('PAYU_MODE', 'test')));
        return $mode === 'live' ? 'live' : 'test';
    }

    public static function isLive(): bool
    {
        return self::mode() === 'live';
    }

    public static function merchantId(): string
    {
        $specific = self::isLive()
            ? trim(envValue('PAYU_LIVE_MID', ''))
            : trim(envValue('PAYU_TEST_MID', ''));
        return $specific !== '' ? $specific : trim(envValue('PAYU_MID', ''));
    }

    public static function clientId(): string
    {
        return self::isLive()
            ? trim(envValue('PAYU_LIVE_CLIENT_ID', ''))
            : trim(envValue('PAYU_TEST_CLIENT_ID', ''));
    }

    public static function clientSecret(): string
    {
        return self::isLive()
            ? trim(envValue('PAYU_LIVE_CLIENT_SECRET', ''))
            : trim(envValue('PAYU_TEST_CLIENT_SECRET', ''));
    }

    public static function merchantKey(): string
    {
        return self::isLive()
            ? trim(envValue('PAYU_LIVE_KEY', ''))
            : trim(envValue('PAYU_TEST_KEY', ''));
    }

    public static function merchantSalt(): string
    {
        return self::isLive()
            ? trim(envValue('PAYU_LIVE_SALT', ''))
            : trim(envValue('PAYU_TEST_SALT', ''));
    }

    public static function oauthTokenUrl(): string
    {
        return self::isLive() ? self::LIVE_OAUTH_URL : self::TEST_OAUTH_URL;
    }

    public static function paymentLinksUrl(): string
    {
        return self::isLive() ? self::LIVE_PAYMENT_LINKS_URL : self::TEST_PAYMENT_LINKS_URL;
    }

    public static function infoUrl(): string
    {
        return self::isLive() ? self::LIVE_INFO_URL : self::TEST_INFO_URL;
    }

    public static function checkoutUrl(): string
    {
        return self::isLive() ? self::LIVE_CHECKOUT_URL : self::TEST_CHECKOUT_URL;
    }

    public static function useHostedCheckout(): bool
    {
        $flow = strtolower(trim(envValue('PAYU_FLOW', 'auto')));
        if ($flow === 'payment_link') {
            return false;
        }
        if ($flow === 'checkout') {
            return self::hasKeyAndSalt();
        }
        return self::hasKeyAndSalt();
    }

    public static function seatLockAmountInr(): float
    {
        $raw = (float) envValue('SEAT_LOCK_AMOUNT_INR', '500');
        return $raw > 0 ? round($raw, 2) : 500.00;
    }

    public static function resolvePlanCode(?string $planCode, string $planTier = ''): string
    {
        $code = trim((string) $planCode);
        if ($code === '3000' || $code === '5000' || $code === 'counsel') {
            return $code;
        }
        $tier = strtolower($planTier);
        if (strpos($tier, '3000') !== false || strpos($tier, '3,000') !== false || strpos($tier, 'foundation') !== false) {
            return '3000';
        }
        if (strpos($tier, '5000') !== false || strpos($tier, '5,000') !== false || strpos($tier, 'pro') !== false) {
            return '5000';
        }
        return 'counsel';
    }

    public static function seatLockAmountForPlan(?string $planCode, string $planTier = ''): float
    {
        $resolved = self::resolvePlanCode($planCode, $planTier);
        $dbConn = ($GLOBALS['conn'] ?? null) instanceof mysqli ? $GLOBALS['conn'] : null;
        if ($dbConn && function_exists('loadPaymentPricing')) {
            $pricing = loadPaymentPricing($dbConn);
            if ($resolved === '5000') {
                return (float) $pricing['seat_lock_5000'];
            }
            if ($resolved === '3000') {
                return (float) $pricing['seat_lock_3000'];
            }
            return 0.00;
        }
        if ($resolved === '5000') {
            $raw = (float) envValue('SEAT_LOCK_AMOUNT_5000_INR', (string) self::seatLockAmountInr());
            return $raw > 0 ? round($raw, 2) : 500.00;
        }
        if ($resolved === '3000') {
            $raw = (float) envValue('SEAT_LOCK_AMOUNT_3000_INR', (string) self::seatLockAmountInr());
            return $raw > 0 ? round($raw, 2) : 500.00;
        }
        return 0.00;
    }

    public static function totalFeeForPlan(?string $planCode, string $planTier = ''): float
    {
        $resolved = self::resolvePlanCode($planCode, $planTier);
        if ($resolved === '5000') {
            return 5000.00;
        }
        if ($resolved === '3000') {
            return 3000.00;
        }
        return 0.00;
    }

    public static function canonicalPlanTierLabel(string $planCode): string
    {
        if ($planCode === '5000') {
            return '₹5,000 · Pro Production + LinkedIn & Resume';
        }
        if ($planCode === '3000') {
            return '₹3,000 · Foundation & Small Projects';
        }
        return 'Need counseling on plan';
    }

    public static function orderExpiryMinutes(): int
    {
        $mins = (int) envValue('ORDER_EXPIRY_MINUTES', '15');
        return $mins >= 1 && $mins <= 1440 ? $mins : 15;
    }

    public static function rateLimitMaxRequests(): int
    {
        $max = (int) envValue('RATE_LIMIT_MAX_REQUESTS', '10');
        return $max >= 1 ? $max : 10;
    }

    public static function rateLimitWindowSeconds(): int
    {
        $sec = (int) envValue('RATE_LIMIT_WINDOW_SECONDS', '60');
        return $sec >= 5 ? $sec : 60;
    }

    public static function appBaseUrl(): string
    {
        $configured = rtrim(trim(envValue('APP_BASE_URL', '')), '/');
        if ($configured !== '') {
            return $configured;
        }

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $dir = rtrim(dirname($scriptName), '/');
        if ($dir === '.' || $dir === '\\') {
            $dir = '';
        }
        return $scheme . '://' . $host . $dir;
    }

    public static function callbackUrl(): string
    {
        return self::appBaseUrl() . '/payment/callback';
    }

    public static function webhookUrl(): string
    {
        return self::appBaseUrl() . '/payment/webhook';
    }

    /**
     * Checks whether OAuth Payment Links or Key+Salt Hosted Checkout credentials and transport security are valid.
     */
    public static function isConfigured(): bool
    {
        $hasOAuth = self::merchantId() !== '' && self::clientId() !== '' && self::clientSecret() !== '';
        if (!$hasOAuth && !self::hasKeyAndSalt()) {
            return false;
        }
        if (self::isLive() && stripos(self::appBaseUrl(), 'https://') !== 0) {
            return false;
        }
        return true;
    }

    public static function hasOAuth(): bool
    {
        return self::merchantId() !== '' && self::clientId() !== '' && self::clientSecret() !== '';
    }

    public static function hasKeyAndSalt(): bool
    {
        return self::merchantKey() !== '' && self::merchantSalt() !== '';
    }

    public static function getMissingConfigMessage(): string
    {
        $mode = strtoupper(self::mode());
        $missing = [];
        if (self::merchantId() === '') {
            $missing[] = 'PAYU_MID';
        }
        if (self::clientId() === '') {
            $missing[] = "PAYU_{$mode}_CLIENT_ID";
        }
        if (self::clientSecret() === '') {
            $missing[] = "PAYU_{$mode}_CLIENT_SECRET";
        }
        if ($missing !== []) {
            return "PayU {$mode} Payment Links credentials missing in .env: " . implode(', ', $missing) . '.';
        }
        if (self::isLive() && stripos(self::appBaseUrl(), 'https://') !== 0) {
            return 'APP_BASE_URL must use HTTPS when PAYU_MODE=live.';
        }
        return '';
    }
}
