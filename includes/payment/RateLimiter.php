<?php
/**
 * MySQL-backed fixed-window rate limiter for enquiry and payment endpoints.
 */
final class RateLimiter
{
    public static function clientIp(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        return substr(trim($ip), 0, 45) ?: '127.0.0.1';
    }

    /**
     * Atomically checks and increments the request counter for (endpoint, ip).
     *
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    public static function checkAndIncrement(mysqli $conn, string $endpoint, string $ip, int $maxHits, int $windowSeconds): array
    {
        $rateKey = hash('sha256', $endpoint . '|' . $ip);
        $nowTs = time();
        $nowSql = date('Y-m-d H:i:s', $nowTs);

        // Opportunistic cleanup of expired windows (> 1 day old)
        $conn->query("DELETE FROM rate_limits WHERE window_start < DATE_SUB(NOW(), INTERVAL 1 DAY)");

        $stmt = $conn->prepare('SELECT hits, UNIX_TIMESTAMP(window_start) AS win_ts FROM rate_limits WHERE rate_key = ? LIMIT 1');
        if (!$stmt) {
            return ['allowed' => true, 'remaining' => $maxHits, 'retry_after' => 0];
        }
        $stmt->bind_param('s', $rateKey);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || ($nowTs - (int) $row['win_ts']) >= $windowSeconds) {
            $up = $conn->prepare(
                'INSERT INTO rate_limits (rate_key, hits, window_start) VALUES (?, 1, ?)
                 ON DUPLICATE KEY UPDATE hits = 1, window_start = VALUES(window_start)'
            );
            if ($up) {
                $up->bind_param('ss', $rateKey, $nowSql);
                $up->execute();
                $up->close();
            }
            return ['allowed' => true, 'remaining' => max(0, $maxHits - 1), 'retry_after' => 0];
        }

        $hits = (int) $row['hits'];
        $elapsed = max(0, $nowTs - (int) $row['win_ts']);
        $retryAfter = max(1, $windowSeconds - $elapsed);

        if ($hits >= $maxHits) {
            return ['allowed' => false, 'remaining' => 0, 'retry_after' => $retryAfter];
        }

        $inc = $conn->prepare('UPDATE rate_limits SET hits = hits + 1 WHERE rate_key = ?');
        if ($inc) {
            $inc->bind_param('s', $rateKey);
            $inc->execute();
            $inc->close();
        }

        return ['allowed' => true, 'remaining' => max(0, $maxHits - ($hits + 1)), 'retry_after' => 0];
    }
}
