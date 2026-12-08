<?php

declare(strict_types=1);

namespace Clearweb\AccessibilitySuite\Report;

final class ReportSpamGuard
{
    private const HOURLY_LIMIT = 5;
    private const HOUR_SECONDS = 3600;

    public function is_honeypot_tripped(array $body): bool
    {
        $honeypot = isset($body['company_website']) ? trim((string) $body['company_website']) : '';

        return $honeypot !== '';
    }

    public function is_rate_limited(): bool
    {
        $ip = $this->client_ip();
        if ($ip === '0.0.0.0') {
            return false;
        }

        $key = 'cwas_report_rl_' . md5($ip);
        $count = (int) get_transient($key);

        return $count >= self::HOURLY_LIMIT;
    }

    public function record_submission(): void
    {
        $ip = $this->client_ip();
        if ($ip === '0.0.0.0') {
            return;
        }

        $key = 'cwas_report_rl_' . md5($ip);
        $count = (int) get_transient($key);
        set_transient($key, $count + 1, self::HOUR_SECONDS);
    }

    /**
     * Use the TCP peer address only. X-Forwarded-For is client-controlled and
     * must not be used as a rate-limit key.
     */
    private function client_ip(): string
    {
        if (! empty($_SERVER['REMOTE_ADDR'])) {
            $ip = sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR']));
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }

        return '0.0.0.0';
    }
}
