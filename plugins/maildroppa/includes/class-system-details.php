<?php

declare(strict_types=1);

namespace Maildroppa\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

final class System_Details
{
    public static function record_cron_run(): void
    {
        update_option('maildroppa_last_cron_run', gmdate('c'), false);
    }

    /** @return array<string,string> */
    public static function values(Settings $settings): array
    {
        return [
            'Maildroppa' => MAILDROPPA_VERSION,
            'WordPress' => get_bloginfo('version'),
            'PHP' => PHP_VERSION,
            __('WordPress cron', 'maildroppa') => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON
                ? __('Automatic cron disabled', 'maildroppa') : __('Automatic cron enabled', 'maildroppa'),
            __('Last observed Maildroppa cron run', 'maildroppa') => (string) get_option('maildroppa_last_cron_run', __('Not observed yet', 'maildroppa')),
            __('Connection', 'maildroppa') => $settings->has_valid_api_key()
                ? __('API key validated', 'maildroppa') : __('Not connected', 'maildroppa'),
        ];
    }

    public static function text(Settings $settings): string
    {
        $lines = [];
        foreach (self::values($settings) as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        return implode("\n", $lines);
    }
}
