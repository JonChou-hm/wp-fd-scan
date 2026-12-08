<?php

/**
 * Production probe guard. MockCard monitors send probes with `MockCard-Probe: 1` and
 * `MockCard-Signature: t=<unix>,v1=<hex HMAC-SHA256 of "<t>.<raw body>">` under your project's probe
 * secret. Verify, skip all processing, and answer 2xx with `MockCard-Probe-Ack: skipped`. A forged
 * probe header can only make your handler skip, never process.
 *
 * Author: Arixeva Labs <hello@arixevalabs.com>
 */

declare(strict_types=1);

namespace MockCardWoo\Vendor\MockCard;

defined('ABSPATH') || exit;

final class Probe
{
    public const ACK_HEADER = 'MockCard-Probe-Ack';
    public const ACK_VALUE = 'skipped';
    /** Reject probes signed more than this long ago (replay protection). */
    private const TOLERANCE_SECONDS = 300;

    /**
     * Whether a request claims to be a MockCard probe (verify before trusting it).
     *
     * @param array<string, string|string[]> $headers Request headers (any case).
     * @return bool True when the MockCard-Probe header is present.
     */
    public static function isProbe(array $headers): bool
    {
        return self::header($headers, 'mockcard-probe') === '1';
    }

    /**
     * Verifies a probe's signature and age.
     *
     * @param array<string, string|string[]> $headers     Request headers (any case).
     * @param string                         $rawBody     The exact request body.
     * @param string                         $probeSecret Your project's probe secret.
     * @param int|null                       $now         Current Unix time (injectable for tests).
     * @return bool True for a genuine, recent MockCard probe.
     */
    public static function verify(array $headers, string $rawBody, string $probeSecret, ?int $now = null): bool
    {
        if ($probeSecret === '' || !self::isProbe($headers)) {
            return false;
        }
        if (!preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', (string) self::header($headers, 'mockcard-signature'), $m)) {
            return false;
        }
        if (abs(($now ?? time()) - (int) $m[1]) > self::TOLERANCE_SECONDS) {
            return false;
        }
        return hash_equals(hash_hmac('sha256', $m[1] . '.' . $rawBody, $probeSecret), $m[2]);
    }

    /**
     * Reads a header case-insensitively; also accepts PHP's $_SERVER-style HTTP_* keys.
     *
     * @param array<string, string|string[]> $headers The headers.
     * @param string                         $name    Lowercase header name.
     * @return string|null The value, or null when absent.
     */
    private static function header(array $headers, string $name): ?string
    {
        $server = 'http_' . str_replace('-', '_', $name);
        foreach ($headers as $key => $value) {
            $key = strtolower((string) $key);
            if ($key === $name || $key === $server) {
                return is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
            }
        }
        return null;
    }
}
