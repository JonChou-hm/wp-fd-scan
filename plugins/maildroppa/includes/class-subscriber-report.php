<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class Subscriber_Report
{
    private const PERIOD_DAYS = 30;
    private const CACHE_SECONDS = 300;

    private Api_Client $apiClient;
    private Settings $settings;

    public function __construct(Api_Client $apiClient, Settings $settings)
    {
        $this->apiClient = $apiClient;
        $this->settings = $settings;
    }

    /** @return array<string,mixed> */
    public function last_thirty_days(): array
    {
        $today = current_datetime();
        $query = [
            'fromDate' => $today->modify('-' . (self::PERIOD_DAYS - 1) . ' days')->format('Y-m-d'),
            'toDate'   => $today->format('Y-m-d'),
            'interval' => 'DAY',
        ];
        $cacheKey = 'maildroppa_report_' . hash('sha256', wp_json_encode([
            $this->settings->account_identity(),
            $this->settings->get_api_base_url(),
            $this->settings->get_api_key(),
            $query,
        ]));
        $cached = get_transient($cacheKey);
        if ($cached !== false) {
            return $cached;
        }

        $result = $this->apiClient->get_subscriber_report($query);
        if (! $result['ok']) {
            return $result;
        }
        self::validate($result['data']);
        $result['data']['fetchedAtUtc'] = gmdate('c');
        set_transient($cacheKey, $result, self::CACHE_SECONDS);
        return $result;
    }

    /** @param mixed $report */
    private static function validate($report): void
    {
        // Use PHP's native list check (PHP >= 8.1), not the WordPress 6.5 polyfill.
        if (! is_array($report) || ! isset($report['reportPeriod'], $report['entries'])
            || ! is_array($report['reportPeriod']) || ! is_array($report['entries']) || ! \array_is_list($report['entries'])) {
            throw new \UnexpectedValueException('Subscriber report requires a period and entries.');
        }
        $period = $report['reportPeriod'];
        foreach (['fromDate', 'toDate'] as $key) {
            if (! isset($period[$key]) || ! is_string($period[$key])
                || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $period[$key])) {
                throw new \UnexpectedValueException('Subscriber report requires ISO calendar dates.');
            }
        }
        if (($period['interval'] ?? null) !== 'DAY') {
            throw new \UnexpectedValueException('Subscriber report requires daily entries.');
        }
        foreach ($report['entries'] as $entry) {
            if (! is_array($entry) || ! isset($entry['logDateTime']) || ! is_string($entry['logDateTime']) || $entry['logDateTime'] === '') {
                throw new \UnexpectedValueException('Subscriber report requires date labels.');
            }
            foreach (['confirmed', 'pending', 'unsubscribed', 'bounced', 'blocked', 'deleted'] as $status) {
                if (! isset($entry[$status]) || ! is_int($entry[$status])) {
                    throw new \UnexpectedValueException('Subscriber report requires integer counts.');
                }
            }
        }
    }
}
