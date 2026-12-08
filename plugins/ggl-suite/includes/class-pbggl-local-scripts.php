<?php
namespace PBGGL;

defined('ABSPATH') || exit;

/**
 * Local GTM script proxy fallback.
 */
final class Local_Scripts {
    /** @var Settings */
    private $settings;

    public function __construct(Settings $settings) {
        $this->settings = $settings;
    }

    public function register_rewrite(): void {}

    public function ensure_cron(): void {}

    public function cron_refresh(): void {}

    public function refresh_now(): array {
        return [
            'ok' => false,
            'message' => __('Local GTM script caching is not active.', 'ggl-suite'),
        ];
    }

    public function maybe_serve_local_script(): void {}

    public function register_cron_schedule(array $schedules): array {
        return $schedules;
    }

    public function get_local_gtm_js_url(string $gtm_id): string {
        return '';
    }
}
