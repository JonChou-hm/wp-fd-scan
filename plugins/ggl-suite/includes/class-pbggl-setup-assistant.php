<?php
namespace PBGGL;

defined('ABSPATH') || exit;

interface Setup_Provider {
    public function id(): string;
    public function label(): string;
    public function detect(): array;
}

interface GGL_GTM_Setup_Provider_Interface {
    public function prepare(array $input): array;
    public function validate(array $configuration);
    public function apply(array $configuration, array $current_settings): array;
}

interface GTM_Setup_Provider_Interface extends GGL_GTM_Setup_Provider_Interface {
}

final class JSON_GTM_Setup_Provider implements GGL_GTM_Setup_Provider_Interface {
    public function prepare(array $input): array {
        return [
            'gtm_id' => strtoupper(sanitize_text_field((string)($input['gtm_id'] ?? ''))),
            'ga4_measurement_id' => strtoupper(sanitize_text_field((string)($input['ga4_measurement_id'] ?? ''))),
            'google_ads_conversion_id' => strtoupper(sanitize_text_field((string)($input['google_ads_conversion_id'] ?? ''))),
            'google_ads_purchase_label' => sanitize_text_field((string)($input['google_ads_purchase_label'] ?? '')),
            'server_container_url' => esc_url_raw((string)($input['server_container_url'] ?? '')),
            'use_server_loader' => !empty($input['use_server_loader']) ? 1 : '',
            'consent_mode_enabled' => !empty($input['consent_mode_enabled']) ? 1 : '',
            'consent_integration' => sanitize_key((string)($input['consent_integration'] ?? '')),
        ];
    }

    public function validate(array $configuration) {
        if (!preg_match('/^GTM-[A-Z0-9]+$/', (string)$configuration['gtm_id'])) {
            return new \WP_Error('pbggl_invalid_gtm', __('Enter a valid GTM container ID.', 'ggl-suite'));
        }
        if ($configuration['ga4_measurement_id'] !== '' && !preg_match('/^G-[A-Z0-9]+$/', (string)$configuration['ga4_measurement_id'])) {
            return new \WP_Error('pbggl_invalid_ga4', __('Enter a valid GA4 measurement ID or leave it blank.', 'ggl-suite'));
        }
        if ($configuration['google_ads_conversion_id'] !== '' && !preg_match('/^AW-[0-9]+$/', (string)$configuration['google_ads_conversion_id'])) {
            return new \WP_Error('pbggl_invalid_ads', __('Enter a valid Google Ads conversion ID or leave it blank.', 'ggl-suite'));
        }
        if ($configuration['server_container_url'] !== '' && !pbggl_external_https_url((string)$configuration['server_container_url'])) {
            return new \WP_Error('pbggl_invalid_server_container', __('Enter a valid external HTTPS server-container URL or leave it blank.', 'ggl-suite'));
        }
        if ($configuration['consent_integration'] !== '' && !in_array($configuration['consent_integration'], ['selectors', 'complianz', 'cookiebot', 'borlabs', 'cookieyes', 'wp_consent_api'], true)) {
            return new \WP_Error('pbggl_invalid_consent_integration', __('Select a supported consent integration.', 'ggl-suite'));
        }
        return true;
    }

    public function apply(array $configuration, array $current_settings): array {
        foreach ($configuration as $key => $value) {
            if ($value !== '') {
                $current_settings[$key] = $value;
            }
        }
        $current_settings['enabled'] = 1;
        if ($configuration['google_ads_conversion_id'] !== '' && $configuration['google_ads_purchase_label'] !== '') {
            $current_settings['google_ads_enabled'] = 1;
        }
        if ($configuration['server_container_url'] !== '') {
            $current_settings['server_container_url'] = pbggl_external_https_url((string)$configuration['server_container_url']);
        }
        return $current_settings;
    }
}

final class Known_Plugin_Setup_Provider implements Setup_Provider {
    public function id(): string { return 'known_plugins'; }
    public function label(): string { return 'Existing WordPress integrations'; }

    public function detect(): array {
        $active = (array)get_option('active_plugins', []);
        if (is_multisite()) {
            $active = array_merge($active, array_keys((array)get_site_option('active_sitewide_plugins', [])));
        }
        $found = [];
        $known = [
            'duracelltomi-google-tag-manager-for-wordpress' => 'GTM4WP',
            'gtm-kit' => 'GTM Kit',
            'woocommerce-google-analytics-integration' => 'Google Analytics for WooCommerce',
            'google-site-kit' => 'Site Kit by Google',
            'complianz-gdpr' => 'Complianz',
            'cookieyes' => 'CookieYes',
            'cookiebot' => 'Cookiebot',
            'borlabs-cookie' => 'Borlabs Cookie',
        ];
        foreach ($active as $plugin) {
            foreach ($known as $needle => $label) {
                if (stripos((string)$plugin, $needle) !== false) {
                    $found[$needle] = ['label' => $label, 'plugin' => (string)$plugin];
                }
            }
        }
        return $found;
    }
}

final class Public_Options_Setup_Provider implements Setup_Provider {
    public function id(): string { return 'public_options'; }
    public function label(): string { return 'Public configuration'; }

    public function detect(): array {
        $values = [];
        $candidates = [
            'gtm4wp-options' => [
                'gtm-code' => 'gtm_id',
                'gtm-domain-name' => 'server_container_url',
            ],
            'woocommerce_google_analytics_settings' => [
                'ga_id' => 'ga4_measurement_id',
                'ga4_id' => 'ga4_measurement_id',
            ],
            'googlesitekit_googletagmanager_settings' => ['containerID' => 'gtm_id'],
            'googlesitekit_analytics-4_settings' => ['measurementID' => 'ga4_measurement_id'],
        ];
        foreach ($candidates as $option => $keys) {
            $data = get_option($option, []);
            if (!is_array($data)) {
                continue;
            }
            foreach ($keys as $key => $target) {
                if (!empty($data[$key]) && is_scalar($data[$key])) {
                    $values[$option . ':' . $key] = [
                        'label' => $option . ' / ' . $key,
                        'value' => sanitize_text_field((string)$data[$key]),
                        'target' => $target,
                    ];
                }
            }
        }
        $gtm_kit = get_option('gtmkit', []);
        if (is_array($gtm_kit) && isset($gtm_kit['general']) && is_array($gtm_kit['general'])) {
            $general = $gtm_kit['general'];
            foreach (['gtm_id' => 'gtm_id', 'sgtm_domain' => 'server_container_url'] as $key => $target) {
                if (!empty($general[$key]) && is_scalar($general[$key])) {
                    $value = sanitize_text_field((string)$general[$key]);
                    if ($target === 'server_container_url' && strpos($value, 'http') !== 0) {
                        $value = 'https://' . ltrim($value, '/');
                    }
                    $values['gtmkit:general.' . $key] = [
                        'label' => 'GTM Kit / general.' . $key,
                        'value' => $value,
                        'target' => $target,
                    ];
                }
            }
            if (!empty($general['gcm_default_settings'])) {
                $values['gtmkit:general.gcm_default_settings'] = [
                    'label' => 'GTM Kit / Consent Mode v2 defaults',
                    'value' => '1',
                    'target' => 'consent_mode_enabled',
                ];
            }
        }
        return $values;
    }
}

final class Frontend_Observation_Setup_Provider implements Setup_Provider {
    public function id(): string { return 'frontend_observation'; }
    public function label(): string { return 'Observed storefront Google tags'; }

    public function detect(): array {
        $report = get_option('pbggl_conflict_report', []);
        $details = is_array($report) ? ($report['details'] ?? []) : [];
        if (is_string($details)) {
            $decoded = json_decode($details, true);
            $details = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($details)) {
            return [];
        }
        $values = [];
        foreach (array_values(array_unique(array_map('strval', (array)($details['gtmIds'] ?? [])))) as $id) {
            if (preg_match('/^GTM-[A-Z0-9]+$/i', $id)) {
                $values['frontend:gtm:' . sanitize_key($id)] = ['label' => 'Observed GTM container', 'value' => strtoupper($id), 'target' => 'gtm_id'];
            }
        }
        foreach (array_values(array_unique(array_map('strval', (array)($details['gtagIds'] ?? [])))) as $id) {
            $id = strtoupper(trim($id));
            if (preg_match('/^G-[A-Z0-9]+$/', $id)) {
                $values['frontend:ga4:' . sanitize_key($id)] = ['label' => 'Observed GA4 measurement ID', 'value' => $id, 'target' => 'ga4_measurement_id'];
            } elseif (preg_match('/^AW-[0-9]+$/', $id)) {
                $values['frontend:ads:' . sanitize_key($id)] = ['label' => 'Observed Google Ads ID', 'value' => $id, 'target' => 'google_ads_conversion_id'];
            }
        }
        return $values;
    }
}

final class Setup_Assistant {
    private $settings;
    private $health;
    private $providers;
    private $gtm_provider;

    public function __construct(Settings $settings, Health_Checker $health) {
        $this->settings = $settings;
        $this->health = $health;
        $this->providers = [
            new Known_Plugin_Setup_Provider(),
            new Public_Options_Setup_Provider(),
            new Frontend_Observation_Setup_Provider(),
        ];
        $this->gtm_provider = new JSON_GTM_Setup_Provider();
    }

    public function register_hooks(): void {
        add_action('admin_post_pbggl_import_detected_setup', [$this, 'handle_import']);
        add_action('admin_post_pbggl_rollback_setup', [$this, 'handle_rollback']);
    }

    public function detect(): array {
        $result = [];
        foreach ($this->providers as $provider) {
            $values = $provider->detect();
            if (!empty($values)) {
                $result[] = [
                    'id' => $provider->id(),
                    'label' => $provider->label(),
                    'values' => $values,
                ];
            }
        }
        return $result;
    }

    public function handle_import(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to import settings.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_import_detected_setup');
        $input = [
            'gtm_id' => isset($_POST['gtm_id']) ? wp_unslash($_POST['gtm_id']) : '',
            'ga4_measurement_id' => isset($_POST['ga4_measurement_id']) ? wp_unslash($_POST['ga4_measurement_id']) : '',
            'google_ads_conversion_id' => isset($_POST['google_ads_conversion_id']) ? wp_unslash($_POST['google_ads_conversion_id']) : '',
            'google_ads_purchase_label' => isset($_POST['google_ads_purchase_label']) ? wp_unslash($_POST['google_ads_purchase_label']) : '',
            'server_container_url' => isset($_POST['server_container_url']) ? wp_unslash($_POST['server_container_url']) : '',
            'use_server_loader' => isset($_POST['use_server_loader']) ? 1 : '',
            'consent_mode_enabled' => isset($_POST['consent_mode_enabled']) ? 1 : '',
            'consent_integration' => isset($_POST['consent_integration']) ? wp_unslash($_POST['consent_integration']) : '',
        ];
        $selected = isset($_POST['import_keys']) && is_array($_POST['import_keys'])
            ? array_values(array_unique(array_map('sanitize_key', wp_unslash($_POST['import_keys']))))
            : [];
        foreach (array_keys($input) as $key) {
            if (!in_array($key, $selected, true)) {
                $input[$key] = '';
            }
        }
        $configuration = $this->gtm_provider->prepare($input);
        $valid = $this->gtm_provider->validate($configuration);
        if (is_wp_error($valid)) {
            wp_safe_redirect(add_query_arg(['page' => 'pbggl', 'tab' => 'setup', 'migration' => 'invalid'], admin_url('admin.php')));
            exit;
        }
        $current = $this->settings->get_all();
        $keys = array_keys(array_filter($configuration, 'strlen'));
        $snapshot_id = $this->store_snapshot('json_setup', $current, $keys);
        update_option(Settings::OPTION, $this->gtm_provider->apply($configuration, $current), false);
        update_option('pbggl_last_migration_snapshot', $snapshot_id, false);
        $this->health->run();
        wp_safe_redirect(add_query_arg(['page' => 'pbggl', 'tab' => 'verify', 'migration' => 'complete'], admin_url('admin.php')));
        exit;
    }

    public function handle_rollback(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to restore settings.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_rollback_setup');
        global $wpdb;
        $database = new Database();
        $table = $database->table('migration_snapshots');
        $id = absint(get_option('pbggl_last_migration_snapshot', 0));
        $json = $id ? $wpdb->get_var($wpdb->prepare("SELECT settings FROM {$table} WHERE id=%d", $id)) : '';
        $settings = is_string($json) ? json_decode($json, true) : null;
        if (is_array($settings)) {
            $current = $this->settings->get_all();
            $settings['ga4_api_secret'] = (string)($current['ga4_api_secret'] ?? '');
            update_option(Settings::OPTION, $settings, false);
            delete_option('pbggl_last_migration_snapshot');
        }
        wp_safe_redirect(add_query_arg(['page' => 'pbggl', 'tab' => 'settings', 'rollback' => is_array($settings) ? 'complete' : 'missing'], admin_url('admin.php')));
        exit;
    }

    public function render_admin(): void {
        $detected = $this->detect();
        $suggestions = $this->suggestions($detected);
        echo '<h2>' . esc_html__('Migration and GTM Setup Assistant', 'ggl-suite') . '</h2>';
        echo '<ol><li>' . esc_html__('Review detected tools and identifiers.', 'ggl-suite') . '</li><li>' . esc_html__('Import only the GTM container you intend GGL Suite to inject.', 'ggl-suite') . '</li><li>' . esc_html__('Download the personalized container recipe and test it in GTM Preview.', 'ggl-suite') . '</li><li>' . esc_html__('Run Tracking Health before disabling any existing integration yourself.', 'ggl-suite') . '</li></ol>';
        if (empty($detected)) {
            echo '<p>' . esc_html__('No supported public plugin configuration was detected. You can enter the container manually.', 'ggl-suite') . '</p>';
        } else {
            foreach ($detected as $group) {
                echo '<h3>' . esc_html($group['label']) . '</h3><ul>';
                foreach ($group['values'] as $value) {
                    $label = is_array($value) && isset($value['label']) ? $value['label'] : '';
                    $detail = is_array($value) && isset($value['value']) ? ': ' . $value['value'] : '';
                    echo '<li>' . esc_html($label . $detail) . '</li>';
                }
                echo '</ul>';
            }
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><table class="form-table"><tbody>';
        echo '<input type="hidden" name="action" value="pbggl_import_detected_setup">';
        wp_nonce_field('pbggl_import_detected_setup');
        foreach ([
            'gtm_id' => [__('GTM container', 'ggl-suite'), 'GTM-XXXXXXX'],
            'ga4_measurement_id' => [__('GA4 measurement ID', 'ggl-suite'), 'G-XXXXXXXXXX'],
            'google_ads_conversion_id' => [__('Google Ads conversion ID', 'ggl-suite'), 'AW-123456789'],
            'google_ads_purchase_label' => [__('Google Ads purchase label', 'ggl-suite'), 'AbCdEfGh'],
            'server_container_url' => [__('Server-container URL', 'ggl-suite'), 'https://gtm.example.com'],
        ] as $key => $field) {
            $current = (string)$this->settings->get($key, '');
            $value = $current !== '' ? $current : (string)($suggestions[$key] ?? '');
            echo '<tr><th><label for="pbggl-setup-' . esc_attr($key) . '">' . esc_html($field[0]) . '</label></th><td>';
            echo '<label><input type="checkbox" name="import_keys[]" value="' . esc_attr($key) . '" checked> ' . esc_html__('Import', 'ggl-suite') . '</label> ';
            echo '<input id="pbggl-setup-' . esc_attr($key) . '" type="text" name="' . esc_attr($key) . '" value="' . esc_attr($value) . '" placeholder="' . esc_attr($field[1]) . '"></td></tr>';
        }
        $suggested_consent = (string)($suggestions['consent_integration'] ?? '');
        echo '<tr><th>' . esc_html__('Consent configuration', 'ggl-suite') . '</th><td>';
        echo '<label><input type="checkbox" name="import_keys[]" value="consent_mode_enabled"' . (!empty($suggestions['consent_mode_enabled']) ? ' checked' : '') . '> ' . esc_html__('Enable Consent Mode v2', 'ggl-suite') . '</label><input type="hidden" name="consent_mode_enabled" value="1"><br>';
        echo '<label><input type="checkbox" name="import_keys[]" value="consent_integration"' . ($suggested_consent !== '' ? ' checked' : '') . '> ' . esc_html__('Import CMP integration', 'ggl-suite') . '</label> ';
        echo '<select name="consent_integration"><option value="">' . esc_html__('Do not change', 'ggl-suite') . '</option>';
        foreach (['complianz' => 'Complianz', 'cookieyes' => 'CookieYes', 'cookiebot' => 'Cookiebot', 'borlabs' => 'Borlabs', 'wp_consent_api' => 'WP Consent API'] as $value => $label) {
            echo '<option value="' . esc_attr($value) . '"' . selected($suggested_consent, $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></td></tr>';
        echo '<tr><th>' . esc_html__('First-party loader', 'ggl-suite') . '</th><td><label><input type="checkbox" name="import_keys[]" value="use_server_loader"' . (!empty($suggestions['server_container_url']) ? ' checked' : '') . '> ' . esc_html__('Route the GTM loader through the detected server-container URL', 'ggl-suite') . '</label><input type="hidden" name="use_server_loader" value="1"></td></tr>';
        echo '</tbody></table>';
        submit_button(__('Import Selectively', 'ggl-suite'), 'secondary', 'submit', false);
        echo '</form>';
        if (absint(get_option('pbggl_last_migration_snapshot', 0)) > 0) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-top:8px">';
            echo '<input type="hidden" name="action" value="pbggl_rollback_setup">';
            wp_nonce_field('pbggl_rollback_setup');
            submit_button(__('Roll Back Last Import', 'ggl-suite'), 'secondary', 'submit', false);
            echo '</form>';
        }
    }

    private function store_snapshot(string $provider, array $settings, array $keys): int {
        global $wpdb;
        $database = new Database();
        unset($settings['ga4_api_secret']);
        $wpdb->insert($database->table('migration_snapshots'), [
            'created_at' => current_time('mysql', true),
            'provider' => sanitize_key($provider),
            'settings' => wp_json_encode($settings),
            'imported_keys' => implode(',', array_map('sanitize_key', $keys)),
        ], ['%s', '%s', '%s', '%s']);
        return (int)$wpdb->insert_id;
    }

    private function suggestions(array $detected): array {
        $suggestions = [];
        foreach ($detected as $group) {
            foreach ((array)($group['values'] ?? []) as $value) {
                if (!is_array($value) || empty($value['target']) || !isset($value['value'])) {
                    continue;
                }
                $target = sanitize_key((string)$value['target']);
                if (!isset($suggestions[$target]) && is_scalar($value['value'])) {
                    $suggestions[$target] = sanitize_text_field((string)$value['value']);
                }
            }
        }
        $known = $detected[0]['values'] ?? [];
        foreach ((array)$known as $key => $value) {
            $key = (string)$key;
            if (strpos($key, 'complianz-gdpr') !== false) $suggestions['consent_integration'] = 'complianz';
            if (strpos($key, 'cookieyes') !== false) $suggestions['consent_integration'] = 'cookieyes';
            if (strpos($key, 'cookiebot') !== false) $suggestions['consent_integration'] = 'cookiebot';
            if (strpos($key, 'borlabs-cookie') !== false) $suggestions['consent_integration'] = 'borlabs';
        }
        return $suggestions;
    }
}
