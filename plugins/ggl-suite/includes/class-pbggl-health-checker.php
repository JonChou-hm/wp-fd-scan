<?php
namespace PBGGL;

defined('ABSPATH') || exit;

final class Health_Checker {
    public const PASS = 'pass';
    public const WARNING = 'warning';
    public const ERROR = 'error';
    public const INFO = 'info';
    public const NOT_APPLICABLE = 'not_applicable';

    private $settings;
    private $observations;

    public function __construct(Settings $settings, Observations $observations) {
        $this->settings = $settings;
        $this->observations = $observations;
    }

    public function register_hooks(): void {
        add_action('admin_post_pbggl_run_health_check', [$this, 'handle_run']);
    }

    public function handle_run(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to run this check.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_run_health_check');
        $this->run();
        wp_safe_redirect(add_query_arg(['page' => 'pbggl', 'tab' => 'verify', 'health' => 'complete'], admin_url('admin.php')));
        exit;
    }

    public function run_scheduled(): void {
        $this->run();
    }

    public function run(): array {
        $checks = array_merge(
            $this->environment_checks(),
            $this->tracking_checks(),
            $this->consent_checks(),
            $this->duplicate_checks(),
            $this->conversion_coverage_checks(),
            $this->component_checks()
        );
        $checks = (array)apply_filters('pbggl_health_checks', $checks, $this->settings, $this->observations);

        $earned = 0;
        $possible = 0;
        $critical_purchase_error = false;
        foreach ($checks as $check) {
            if ($check['status'] === self::NOT_APPLICABLE || $check['status'] === self::INFO) {
                continue;
            }
            $weight = (int)$check['weight'];
            $possible += $weight;
            if ($check['status'] === self::PASS) {
                $earned += $weight;
            } elseif ($check['status'] === self::WARNING) {
                $earned += (int)round($weight * 0.5);
            }
            if (!empty($check['critical']) && $check['status'] === self::ERROR) {
                $critical_purchase_error = true;
            }
        }
        $score = $possible > 0 ? (int)round(($earned / $possible) * 100) : 0;
        if ($critical_purchase_error) {
            $score = min($score, 49);
        }
        $result = [
            'score' => $score,
            'status' => $score >= 85 ? self::PASS : ($score >= 60 ? self::WARNING : self::ERROR),
            'checks' => $checks,
            'ran_at' => time(),
            'version' => 2,
        ];
        update_option('pbggl_health_result', $result, false);
        $history = get_option('pbggl_health_history', []);
        $history = is_array($history) ? $history : [];
        array_unshift($history, ['score' => $score, 'status' => $result['status'], 'ran_at' => time()]);
        update_option('pbggl_health_history', array_slice($history, 0, 20), false);
        do_action('pbggl_value_counter', 'health_runs', 1);
        return $result;
    }

    public function get_result(): array {
        $result = get_option('pbggl_health_result', []);
        return is_array($result) ? $result : [];
    }

    public function render_admin(): void {
        $result = $this->get_result();
        echo '<div class="pbggl-tool-panel">';
        echo '<h2>' . esc_html__('Tracking Health', 'ggl-suite') . '</h2>';
        if (empty($result)) {
            echo '<p>' . esc_html__('Run the check to validate the environment, tracking configuration, consent, duplicate risks, purchase observations, feeds and audiences.', 'ggl-suite') . '</p>';
        } else {
            echo '<p><strong>' . esc_html(sprintf(__('Health score: %d/100', 'ggl-suite'), (int)$result['score'])) . '</strong> ';
            echo esc_html(sprintf(__('Last run %s', 'ggl-suite'), human_time_diff((int)$result['ran_at'], time()) . ' ago')) . '</p>';
            echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Area', 'ggl-suite') . '</th><th>' . esc_html__('Result', 'ggl-suite') . '</th><th>' . esc_html__('What to do', 'ggl-suite') . '</th></tr></thead><tbody>';
            foreach ((array)$result['checks'] as $check) {
                echo '<tr><td><strong>' . esc_html($check['label']) . '</strong><br><span class="description">' . esc_html($check['technical']) . '</span></td>';
                echo '<td>' . esc_html(strtoupper($check['status'])) . '</td><td>' . esc_html($check['remediation']);
                echo '<br><a href="' . esc_url($check['settings_url']) . '">' . esc_html__('Open settings', 'ggl-suite') . '</a> | ';
                echo '<a href="' . esc_url($check['docs_url']) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Documentation', 'ggl-suite') . '</a></td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-top:12px">';
        echo '<input type="hidden" name="action" value="pbggl_run_health_check">';
        wp_nonce_field('pbggl_run_health_check');
        submit_button(__('Run Tracking Check', 'ggl-suite'), 'primary', 'submit', false);
        echo '</form></div>';
    }

    private function environment_checks(): array {
        $checks = [
            $this->check('environment', 'WordPress and PHP requirements', version_compare(PHP_VERSION, '7.4', '>=') && version_compare(get_bloginfo('version'), '6.5', '>=') ? self::PASS : self::ERROR, 8, 'WordPress ' . get_bloginfo('version') . ', PHP ' . PHP_VERSION, __('Use WordPress 6.5 and PHP 7.4 or newer.', 'ggl-suite')),
            $this->check('environment', 'WooCommerce supported', class_exists('WooCommerce') && function_exists('WC') && defined('WC_VERSION') && version_compare(WC_VERSION, defined('PBGGL_MIN_WC_VERSION') ? PBGGL_MIN_WC_VERSION : '8.2', '>=') ? self::PASS : self::ERROR, 12, defined('WC_VERSION') ? 'WooCommerce ' . WC_VERSION . '; minimum ' . (defined('PBGGL_MIN_WC_VERSION') ? PBGGL_MIN_WC_VERSION : '8.2') : 'WooCommerce runtime unavailable', __('Install and activate WooCommerce 8.2 or newer.', 'ggl-suite'), true),
            $this->check('environment', 'Pretty permalinks', (string)get_option('permalink_structure', '') !== '' ? self::PASS : self::WARNING, 3, 'rewrite endpoints', __('Enable a non-Plain permalink structure.', 'ggl-suite')),
        ];
        return $checks;
    }

    private function tracking_checks(): array {
        $gtm = trim((string)$this->settings->get('gtm_id', ''));
        $enabled = (int)$this->settings->get('enabled', 1) === 1;
        $datalayer = (int)$this->settings->get('data_layer_enabled', 1) === 1;
        $report = get_option('pbggl_conflict_report', []);
        $details = [];
        if (is_array($report) && isset($report['details'])) {
            if (is_array($report['details'])) {
                $details = $report['details'];
            } elseif (is_string($report['details'])) {
                $legacy_details = json_decode($report['details'], true);
                $details = is_array($legacy_details) ? $legacy_details : [];
            }
        }
        $frontend_checked = is_array($report) && !empty($report['ts']);
        $gtm_detected = (int)($details['gtmCount'] ?? 0) > 0;
        $frontend = is_array($report) && !empty($report['ts'])
            ? sprintf('Frontend inspection ran %s ago', human_time_diff((int)$report['ts'], time()))
            : 'Frontend inspection has not reported a conflict';
        $checks = [
            $this->check('gtm', 'GTM container', !$enabled ? self::INFO : (preg_match('/^GTM-[A-Z0-9]+$/i', $gtm) ? self::PASS : self::ERROR), 12, $gtm ?: 'No container configured', __('Add a valid GTM container ID, or deliberately disable GGL Suite injection when another tool injects GTM.', 'ggl-suite')),
            $this->check('gtm', 'Frontend GTM detected', !$frontend_checked ? self::INFO : ($gtm_detected ? self::PASS : self::ERROR), 8, $frontend_checked ? sprintf('%d GTM loader(s) observed', (int)($details['gtmCount'] ?? 0)) : 'No storefront report yet', __('Open the storefront as an administrator, wait for the scan, and confirm the intended GTM loader is present.', 'ggl-suite')),
            $this->check('ecommerce', 'Ecommerce dataLayer', $datalayer ? self::PASS : self::ERROR, 14, 'data_layer_enabled', __('Enable WooCommerce dataLayer output.', 'ggl-suite'), true),
            $this->check('gtm', 'Frontend tracking inspection', is_array($report) && !empty($report['ts']) ? (
                !empty($report['flags']) ? self::WARNING : self::PASS
            ) : self::INFO, 4, $frontend, __('Open the storefront as an administrator to run the frontend duplicate inspection, then review any reported snippets.', 'ggl-suite')),
            $this->check('ads', 'Google Ads conversion mapping', (int)$this->settings->get('google_ads_enabled', 0) !== 1 ? self::NOT_APPLICABLE : (
                trim((string)$this->settings->get('google_ads_conversion_id', '')) !== '' && trim((string)$this->settings->get('google_ads_purchase_label', '')) !== '' ? self::PASS : self::ERROR
            ), 8, 'conversion ID and label', __('Complete the Google Ads conversion ID and purchase label.', 'ggl-suite')),
            $this->check('ads', 'Dynamic remarketing', (int)$this->settings->get('google_ads_remarketing_enabled', 0) !== 1 ? self::NOT_APPLICABLE : (
                preg_match('/^AW-[0-9]+$/', trim((string)$this->settings->get('google_ads_conversion_id', ''))) ? self::PASS : self::ERROR
            ), 4, 'retail google_tag_params', __('Configure a valid Google Ads conversion ID and verify the generated remarketing tag in GTM Preview.', 'ggl-suite')),
            $this->check('ads', 'Browser Enhanced Conversions', (int)$this->settings->get('google_ads_enhanced_conversions', 0) !== 1 ? self::NOT_APPLICABLE : (
                (int)$this->settings->get('enhanced_conversions_enabled', 0) === 1 && $this->settings->has_legal_basis() ? self::PASS : self::ERROR
            ), 5, 'SHA-256 browser user_data', __('Enable Enhanced Conversions and confirm a legal basis before testing hashed user_data.', 'ggl-suite')),
            $this->check('ads', 'Ads click-ID capture', (int)$this->settings->get('google_ads_enabled', 0) !== 1 ? self::NOT_APPLICABLE : (
                (int)$this->settings->get('attribution_enabled', 0) === 1 ? self::PASS : self::WARNING
            ), 3, 'gclid, gbraid and wbraid attribution', __('Enable attribution capture so Google click IDs can be attached to purchase context.', 'ggl-suite')),
        ];
        foreach ($this->standard_event_checks() as $event_check) {
            $checks[] = $event_check;
        }
        return $checks;
    }

    private function consent_checks(): array {
        $enabled = (int)$this->settings->get('consent_mode_enabled', 0) === 1;
        $legal = $this->settings->has_legal_basis();
        $integration = (string)$this->settings->get('consent_integration', 'off');
        $defaults_denied =
            (string)$this->settings->get('consent_ad_storage', 'denied') === 'denied'
            && (string)$this->settings->get('consent_analytics_storage', 'denied') === 'denied'
            && (string)$this->settings->get('consent_ad_user_data', 'denied') === 'denied'
            && (string)$this->settings->get('consent_ad_personalization', 'denied') === 'denied';
        return [
            $this->check('consent', 'Legal basis confirmation', $legal ? self::PASS : self::WARNING, 8, 'privacy-sensitive features', __('Review consent requirements and confirm a legal basis before processing advertising or audience data.', 'ggl-suite')),
            $this->check('consent', 'Consent Mode v2 defaults', !$enabled ? self::INFO : ($defaults_denied ? self::PASS : self::WARNING), 5, $integration, __('Start ad_storage, analytics_storage, ad_user_data and ad_personalization denied unless your consent implementation guarantees a prior choice.', 'ggl-suite')),
            $this->check('consent', 'Consent update integration', !$enabled ? self::NOT_APPLICABLE : (
                $this->observations->count_recent('pbggl_consent_update', 30, ['browser_confirmed']) > 0 ? self::PASS : self::INFO
            ), 4, $integration . '; ' . $this->observations->count_recent('pbggl_consent_update', 30, ['browser_confirmed']) . ' confirmed admin test observation(s)', __('Open the storefront while signed in as an administrator, exercise accept/reject/change in the configured CMP, then rerun Tracking Health.', 'ggl-suite')),
        ];
    }

    private function duplicate_checks(): array {
        $duplicates = $this->detect_duplicate_tools();
        $duplicate_purchases = $this->observations->duplicate_order_observations('purchase', 30);
        return [
            $this->check(
                'duplicates',
                'Duplicate tracking risk',
                empty($duplicates) ? self::PASS : self::WARNING,
                12,
                empty($duplicates) ? 'No known active tracking tools found' : implode(', ', $duplicates),
                __('Review every listed integration and ensure only one tool injects GTM or sends each conversion. GGL Suite never disables other plugins automatically.', 'ggl-suite')
            ),
            $this->check(
                'duplicates',
                'Duplicate purchase observations',
                $duplicate_purchases > 0 ? self::WARNING : self::PASS,
                6,
                sprintf('%d order(s) have multiple local purchase event IDs in 30 days', $duplicate_purchases),
                __('Inspect the listed tracking implementations and ensure each WooCommerce order receives one stable purchase event ID.', 'ggl-suite')
            ),
        ];
    }

    private function standard_event_checks(): array {
        $events = [
            'view_item_list' => 'event_view_item_list',
            'select_item' => 'event_select_item',
            'view_item' => 'event_view_item',
            'add_to_cart' => 'event_add_to_cart',
            'remove_from_cart' => 'event_remove_from_cart',
            'drawer_surface' => 'event_drawer_surface',
            'drawer_cart_click' => 'event_drawer_cart_click',
            'drawer_checkout_click' => 'event_drawer_checkout_click',
            'view_cart' => 'event_view_cart',
            'begin_checkout' => 'event_begin_checkout',
            'add_shipping_info' => 'event_add_shipping_info',
            'add_payment_info' => 'event_add_payment_info',
            'purchase' => 'event_purchase',
            'refund' => 'event_refund',
        ];
        $checks = [];
        foreach ($events as $event => $setting) {
            $enabled = (int)$this->settings->get($setting, 1) === 1;
            $observed = $this->observations->count_recent($event, 30, ['browser_confirmed', 'server_confirmed']);
            $technical = $enabled ? 'Event implementation enabled' : 'Event disabled in settings';
            $technical .= $observed > 0
                ? sprintf('; %d confirmed browser/server observation(s) in 30 days', $observed)
                : '; not yet confirmed in an administrator storefront test';
            $checks[] = $this->check(
                'ecommerce',
                $event . ' support',
                !$enabled ? ($event === 'purchase' ? self::ERROR : self::WARNING) : ($observed > 0 ? self::PASS : self::INFO),
                $event === 'purchase' ? 6 : 2,
                $technical,
                sprintf(__('Enable %s and verify its payload in GTM Preview or GA4 DebugView on the relevant storefront flow.', 'ggl-suite'), $event),
                $event === 'purchase'
            );
        }
        return $checks;
    }

    private function conversion_coverage_checks(): array {
        if (!function_exists('wc_get_orders')) {
            return [$this->check('coverage', 'Conversion coverage', self::NOT_APPLICABLE, 0, 'WooCommerce unavailable', '', true)];
        }
        $days = max(1, min(90, (int)$this->settings->get('coverage_window_days', 30)));
        $sample_limit = 500;
        $after = gmdate('Y-m-d', time() - $days * DAY_IN_SECONDS);
        $query = wc_get_orders([
            'limit' => $sample_limit,
            'return' => 'ids',
            'paginate' => true,
            'orderby' => 'date',
            'order' => 'DESC',
            'status' => ['wc-processing', 'wc-completed', 'wc-on-hold'],
            'date_created' => '>=' . $after,
        ]);
        $total_orders = is_object($query) && isset($query->total) ? (int)$query->total : 0;
        $orders = is_object($query) && isset($query->orders) ? $query->orders : $query;
        $orders = array_values(array_unique(array_map('absint', is_array($orders) ? $orders : [])));
        $total_orders = max($total_orders, count($orders));
        $observed = $this->observations->observed_order_ids_for($orders);
        $covered = count(array_intersect($orders, $observed));
        $ratio = count($orders) > 0 ? $covered / count($orders) : null;
        $status = null === $ratio ? self::INFO : ($ratio >= 0.95 ? self::PASS : ($ratio >= 0.75 ? self::WARNING : self::ERROR));
        $technical = null === $ratio
            ? 'No recent eligible orders'
            : sprintf(
                '%d of %d %sorders from the last %d days were observed locally',
                $covered,
                count($orders),
                $total_orders > count($orders) ? 'most recent sampled ' : '',
                $days
            );
        return [$this->check('coverage', 'Purchase observation coverage', $status, 18, $technical, __('Open a recent order-received page in a controlled test, inspect GTM Preview/GA4 DebugView, and verify no cache or redirect bypasses the thank-you event.', 'ggl-suite'), true)];
    }

    private function component_checks(): array {
        $feed_job = $this->feed_status();
        $audience_job = $this->audience_status();
        $feed_enabled = (int)$this->settings->get('feed_enabled', 0) === 1;
        $audience_enabled = (int)$this->settings->get('audience_enabled', 0) === 1;
        $catalog = Plugin::instance()->catalog_health->summary();
        return [
            $this->check('feed', 'Merchant Center feed', !$feed_enabled ? self::NOT_APPLICABLE : (
                is_array($feed_job) && ($feed_job['status'] ?? '') === 'complete' ? self::PASS : self::WARNING
            ), 8, $feed_enabled ? sprintf('%s; %d products inspected; last success %s', (string)($feed_job['status'] ?? 'not generated'), (int)($feed_job['processed'] ?? 0), !empty($feed_job['last_generated']) ? human_time_diff((int)$feed_job['last_generated'], time()) . ' ago' : 'never') : 'module disabled', __('Generate the feed and review Catalog Health before using the URL in Merchant Center.', 'ggl-suite')),
            $this->check('feed', 'Catalog validation', !$feed_enabled ? self::NOT_APPLICABLE : (
                (int)($catalog['total'] ?? 0) < 1 ? self::INFO : ((int)($catalog['error'] ?? 0) > 0 ? self::WARNING : self::PASS)
            ), 4, sprintf('%d checked; score %d; %d critical', (int)($catalog['total'] ?? 0), (int)($catalog['score'] ?? 0), (int)($catalog['error'] ?? 0)), __('Run Catalog Health and correct critical product data before publishing the feed.', 'ggl-suite')),
            $this->check('audience', 'Customer Match audience', !$audience_enabled ? self::NOT_APPLICABLE : (
                !$this->settings->has_legal_basis() ? self::ERROR : (
                    is_array($audience_job) && ($audience_job['status'] ?? '') === 'complete' ? self::PASS : self::WARNING
                )
            ), 7, $audience_enabled ? sprintf('%s; %d eligible customers; last refresh %s', (string)($audience_job['status'] ?? 'not generated'), (int)($audience_job['eligible_customers'] ?? 0), !empty($audience_job['last_generated']) ? human_time_diff((int)$audience_job['last_generated'], time()) . ' ago' : 'never') : 'module disabled', __('Confirm legal basis, generate the audience and review excluded-consent counts.', 'ggl-suite')),
        ];
    }

    private function feed_status(): array {
        if (Entitlements::can('feed.multiple')) {
            $feeds = get_option('pbggl_feeds', []);
            $feeds = is_array($feeds) ? $feeds : [];
            $complete = 0;
            $processed = 0;
            $running = false;
            foreach ($feeds as $feed) {
                if (!is_array($feed)) {
                    continue;
                }
                $status = sanitize_key((string)($feed['generation_status'] ?? ''));
                $complete += $status === 'completed' || !empty($feed['last_generated']) ? 1 : 0;
                $running = $running || in_array($status, ['queued', 'in_progress'], true);
                $processed += max(0, (int)($feed['last_count'] ?? 0));
            }
            return [
                'status' => $running ? 'running' : ($complete > 0 ? 'complete' : 'not_generated'),
                'processed' => $processed,
                'last_generated' => !empty($feeds) ? max(array_map(static function ($feed): int {
                    return is_array($feed) ? (int)($feed['last_generated'] ?? 0) : 0;
                }, $feeds)) : 0,
            ];
        }
        $job = get_option('pbggl_feed_free_job', []);
        if (is_array($job) && empty($job['last_generated']) && !empty($job['completed_at'])) {
            $job['last_generated'] = (int)$job['completed_at'];
        }
        return is_array($job) ? $job : [];
    }

    private function audience_status(): array {
        if (Entitlements::can('audience.multiple')) {
            $segments = get_option('pbggl_audience_segments', []);
            $segments = is_array($segments) ? $segments : [];
            $complete = 0;
            $eligible = 0;
            $running = false;
            foreach ($segments as $segment) {
                if (!is_array($segment)) {
                    continue;
                }
                $status = sanitize_key((string)($segment['generation_status'] ?? ''));
                $complete += $status === 'completed' || !empty($segment['last_generated']) ? 1 : 0;
                $running = $running || in_array($status, ['queued', 'in_progress'], true);
                $eligible += max(0, (int)($segment['last_rows'] ?? $segment['last_count'] ?? $segment['rows'] ?? 0));
            }
            return [
                'status' => $running ? 'running' : ($complete > 0 ? 'complete' : 'not_generated'),
                'eligible_customers' => $eligible,
                'last_generated' => !empty($segments) ? max(array_map(static function ($segment): int {
                    return is_array($segment) ? (int)($segment['last_generated'] ?? 0) : 0;
                }, $segments)) : 0,
            ];
        }
        $job = get_option('pbggl_audience_free_job', []);
        if (is_array($job) && empty($job['last_generated']) && !empty($job['completed_at'])) {
            $job['last_generated'] = (int)$job['completed_at'];
        }
        return is_array($job) ? $job : [];
    }

    private function required_events_enabled(): bool {
        foreach ([
            'event_view_item_list', 'event_select_item', 'event_view_item', 'event_add_to_cart',
            'event_remove_from_cart', 'event_drawer_surface', 'event_drawer_cart_click',
            'event_drawer_checkout_click', 'event_view_cart', 'event_begin_checkout',
            'event_add_shipping_info', 'event_add_payment_info', 'event_purchase', 'event_refund',
            'event_view_promotion', 'event_select_promotion',
        ] as $key) {
            if ((int)$this->settings->get($key, 1) !== 1) {
                return false;
            }
        }
        return true;
    }

    private function detect_duplicate_tools(): array {
        $active = (array)get_option('active_plugins', []);
        if (is_multisite()) {
            $active = array_merge($active, array_keys((array)get_site_option('active_sitewide_plugins', [])));
        }
        $known = [
            'duracelltomi-google-tag-manager-for-wordpress' => 'GTM4WP',
            'gtm-kit' => 'GTM Kit',
            'woocommerce-google-analytics-integration' => 'Google Analytics for WooCommerce',
            'google-site-kit' => 'Site Kit',
            'pixel-manager-for-woocommerce' => 'Pixel Manager',
        ];
        $found = [];
        foreach ($active as $plugin) {
            foreach ($known as $needle => $label) {
                if (stripos((string)$plugin, $needle) !== false) {
                    $found[] = $label;
                }
            }
        }
        return array_values(array_unique($found));
    }

    private function check(string $category, string $label, string $status, int $weight, string $technical, string $remediation, bool $critical = false): array {
        $tab = [
            'environment' => 'settings',
            'gtm' => 'setup',
            'consent' => 'settings',
            'ecommerce' => 'track',
            'ads' => 'track',
            'duplicates' => 'verify',
            'coverage' => 'verify',
            'feed' => 'feeds',
            'audience' => 'audiences',
        ][$category] ?? 'dashboard';
        $settings_url = add_query_arg(['page' => 'pbggl', 'tab' => $tab], admin_url('admin.php'));
        $docs_url = 'https://www.pluginbros.com/documentation/ggl-suite/#' . sanitize_title($category);
        return compact('category', 'label', 'status', 'weight', 'technical', 'remediation', 'critical', 'settings_url', 'docs_url');
    }
}
