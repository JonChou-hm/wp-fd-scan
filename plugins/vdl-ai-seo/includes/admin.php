<?php

if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', 'vdl_ai_seo_register_settings_page');
add_action('admin_init', 'vdl_ai_seo_register_settings');
add_action('admin_enqueue_scripts', 'vdl_ai_seo_admin_enqueue');
add_action('wp_ajax_vdl_ai_seo_test_connection', 'vdl_ai_seo_test_connection');
add_action('wp_ajax_vdl_ai_seo_refresh_status', 'vdl_ai_seo_refresh_status');
add_action('wp_ajax_vdl_ai_seo_get_license_key', 'vdl_ai_seo_get_license_key');

function vdl_ai_seo_register_settings_page()
{
    add_options_page(
        __('VDL AI SEO', 'vdl-ai-seo'),
        __('VDL AI SEO', 'vdl-ai-seo'),
        'manage_options',
        'vdl-ai-seo',
        'vdl_ai_seo_render_settings_page'
    );
}

function vdl_ai_seo_register_settings()
{
    register_setting('vdl_ai_seo_settings', VDL_AI_SEO_OPTION_KEY, 'vdl_ai_seo_sanitize_settings');

    add_settings_section(
        'vdl_ai_seo_api_section',
        __('API Settings', 'vdl-ai-seo'),
        '__return_false',
        'vdl-ai-seo'
    );

    add_settings_field(
        'vdl_ai_seo_base_url',
        __('Base URL', 'vdl-ai-seo'),
        'vdl_ai_seo_render_base_url_field',
        'vdl-ai-seo',
        'vdl_ai_seo_api_section'
    );

    add_settings_field(
        'vdl_ai_seo_license_key',
        __('License Key', 'vdl-ai-seo'),
        'vdl_ai_seo_render_license_key_field',
        'vdl-ai-seo',
        'vdl_ai_seo_api_section'
    );

    add_settings_field(
        'vdl_ai_seo_upgrade_url',
        __('Upgrade URL', 'vdl-ai-seo'),
        'vdl_ai_seo_render_upgrade_url_field',
        'vdl-ai-seo',
        'vdl_ai_seo_api_section'
    );
}

function vdl_ai_seo_mask_license_key($license_key)
{
    $license_key = trim((string) $license_key);
    if ($license_key === '') {
        return '';
    }

    $length = strlen($license_key);
    if ($length <= 4) {
        return '••••';
    }

    return str_repeat('•', max(0, $length - 4)) . substr($license_key, -4);
}

function vdl_ai_seo_is_masked_license_key($input, $stored)
{
    $input = trim((string) $input);
    if ($input === '') {
        return false;
    }

    return $input === vdl_ai_seo_mask_license_key($stored);
}

function vdl_ai_seo_get_status_tone($status_text)
{
    $value = strtolower(trim((string) $status_text));
    if ($value === '' || $value === '—' || $value === '-') {
        return 'is-unknown';
    }
    if (strpos($value, 'error') !== false || strpos($value, 'invalid') !== false || strpos($value, 'denied') !== false || strpos($value, 'unauthorized') !== false) {
        return 'is-error';
    }
    if (strpos($value, 'free') !== false || strpos($value, 'trial') !== false || strpos($value, 'inactive') !== false) {
        return 'is-warn';
    }
    if (strpos($value, 'active') !== false || strpos($value, 'ok') !== false || strpos($value, 'healthy') !== false) {
        return 'is-ok';
    }
    return 'is-unknown';
}

function vdl_ai_seo_sanitize_settings($input)
{
    $existing = vdl_ai_seo_get_settings();
    $output = array();
    if (isset($input['base_url'])) {
        $base_url = trim(sanitize_text_field($input['base_url']));
        $validation = vdl_ai_seo_validate_base_url($base_url);
        if (empty($validation['ok'])) {
            add_settings_error(
                VDL_AI_SEO_OPTION_KEY,
                'vdl_ai_seo_base_url_invalid',
                isset($validation['error']) ? $validation['error'] : __('Base URL is invalid.', 'vdl-ai-seo'),
                'error'
            );
            $output['base_url'] = untrailingslashit(esc_url_raw($base_url));
        } else {
            $output['base_url'] = $validation['value'];
        }
    } else {
        $output['base_url'] = VDL_AI_SEO_DEFAULT_BASE_URL;
    }
    if (isset($input['license_key'])) {
        $license_key = trim(sanitize_text_field($input['license_key']));
        if (vdl_ai_seo_is_masked_license_key($license_key, $existing['license_key'])) {
            $license_key = $existing['license_key'];
        }
        if ($license_key !== '' && strlen($license_key) < 16) {
            add_settings_error(
                VDL_AI_SEO_OPTION_KEY,
                'vdl_ai_seo_license_key_invalid',
                __('License key must be at least 16 characters.', 'vdl-ai-seo'),
                'error'
            );
            $license_key = $existing['license_key'];
        }
        $output['license_key'] = $license_key;
    } else {
        $output['license_key'] = $existing['license_key'];
    }

    if (isset($input['upgrade_url'])) {
        $upgrade_url = trim($input['upgrade_url']);
        $upgrade_url = $upgrade_url === '' ? '' : esc_url_raw($upgrade_url);
        $output['upgrade_url'] = $upgrade_url;
    } else {
        $output['upgrade_url'] = isset($existing['upgrade_url']) ? $existing['upgrade_url'] : '';
    }

    return $output;
}

function vdl_ai_seo_render_base_url_field()
{
    $settings = vdl_ai_seo_get_settings();
    printf(
        '<input type="url" class="regular-text code" id="vdl-ai-seo-base-url" name="%1$s[base_url]" value="%2$s" inputmode="url" spellcheck="false" />',
        esc_attr(VDL_AI_SEO_OPTION_KEY),
        esc_attr($settings['base_url'])
    );
    echo '<p id="vdl-ai-seo-base-url-hint" class="description">' . esc_html__('Must be a valid https:// API base URL.', 'vdl-ai-seo') . '</p>';
}

function vdl_ai_seo_render_license_key_field()
{
    $settings = vdl_ai_seo_get_settings();
    $masked_license = vdl_ai_seo_mask_license_key($settings['license_key']);
    printf(
        '<input type="password" class="regular-text code" id="vdl-ai-seo-license-key" name="%1$s[license_key]" value="%2$s" autocomplete="off" spellcheck="false" />',
        esc_attr(VDL_AI_SEO_OPTION_KEY),
        esc_attr($masked_license)
    );
    echo '<span class="vdl-ai-seo-field-actions">';
    echo '<button type="button" class="button button-secondary" id="vdl-ai-seo-license-toggle" aria-controls="vdl-ai-seo-license-key" data-show-label="' . esc_attr__('Reveal', 'vdl-ai-seo') . '" data-hide-label="' . esc_attr__('Hide', 'vdl-ai-seo') . '">' . esc_html__('Reveal', 'vdl-ai-seo') . '</button> ';
    echo '<button type="button" class="button button-secondary" id="vdl-ai-seo-license-copy" aria-controls="vdl-ai-seo-license-key">' . esc_html__('Copy', 'vdl-ai-seo') . '</button>';
    echo '</span>';
    echo '<p class="description">' . esc_html__('Leave empty to use free features. Add a license key to unlock full optimization.', 'vdl-ai-seo') . '</p>';
}

function vdl_ai_seo_render_upgrade_url_field()
{
    $settings = vdl_ai_seo_get_settings();
    printf(
        '<input type="url" class="regular-text code" id="vdl-ai-seo-upgrade-url" name="%1$s[upgrade_url]" value="%2$s" inputmode="url" spellcheck="false" />',
        esc_attr(VDL_AI_SEO_OPTION_KEY),
        esc_attr($settings['upgrade_url'])
    );
    echo '<p class="description">' . esc_html__('Upgrade link used for the inline upgrade message when limits are reached.', 'vdl-ai-seo') . '</p>';
}

function vdl_ai_seo_render_settings_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $settings = vdl_ai_seo_get_settings();
    $has_license_key = isset($settings['license_key']) && trim($settings['license_key']) !== '';
    $upgrade_url = isset($settings['upgrade_url']) ? $settings['upgrade_url'] : '';

    $last_status = vdl_ai_seo_get_last_status_snapshot();
    $status_text = isset($last_status['status']) && $last_status['status'] !== '' ? $last_status['status'] : '—';
    $plan_text = isset($last_status['plan']) && $last_status['plan'] !== '' ? $last_status['plan'] : '—';
    $usage = vdl_ai_seo_normalize_usage($last_status);
    $used_units = $usage['used'] !== null ? $usage['used'] : '—';
    $remaining_units = $usage['remaining'] !== null ? $usage['remaining'] : '—';
    $monthly_limit = $usage['monthly_limit'] !== null ? $usage['monthly_limit'] : '—';
    $free_status = vdl_ai_seo_normalize_free_status($last_status);
    $free_remaining = $free_status['free_remaining'];
    $free_remaining_display = '—';
    if (is_numeric($free_remaining)) {
        $free_remaining_display = (int) $free_remaining;
    } elseif (is_numeric($usage['remaining'])) {
        $free_remaining_display = (int) $usage['remaining'];
    }
    $is_free_locked = !empty($free_status['is_locked']);
    $checked_at_ms = isset($last_status['checked_at']) ? absint($last_status['checked_at']) : 0;
    $checked_at = $checked_at_ms > 0 ? (int) floor($checked_at_ms / 1000) : 0;
    if ($checked_at === 0 && isset($last_status['last_checked'])) {
        $checked_at = absint($last_status['last_checked']);
    }
    $checked_text = $checked_at > 0
        ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $checked_at)
        : __('Not checked yet', 'vdl-ai-seo');
    $status_tone = vdl_ai_seo_get_status_tone($status_text);
    $status_label = $status_text === '—' ? __('Not connected', 'vdl-ai-seo') : $status_text;
    $usage_percent = 0;
    if (is_numeric($usage['used']) && is_numeric($usage['monthly_limit']) && (int) $usage['monthly_limit'] > 0) {
        $usage_percent = (int) round(((int) $usage['used'] / (int) $usage['monthly_limit']) * 100);
        $usage_percent = max(0, min(100, $usage_percent));
    }
    $usage_progress_text = __('Usage will appear after a successful connection check.', 'vdl-ai-seo');
    if (is_numeric($usage['used']) && is_numeric($usage['monthly_limit']) && (int) $usage['monthly_limit'] > 0) {
        $usage_progress_text = sprintf(
            /* translators: 1: used units, 2: monthly limit */
            __('%1$d of %2$d units used this month.', 'vdl-ai-seo'),
            (int) $usage['used'],
            (int) $usage['monthly_limit']
        );
    }
    $has_status_issue = strpos(strtolower((string) $status_text), 'error') !== false;
    $advanced_open = $upgrade_url !== '' || $has_status_issue;

    echo '<div class="wrap vdl-ai-seo-admin">';
    echo '<h1>' . esc_html__('VDL AI SEO Settings', 'vdl-ai-seo') . '</h1>';
    echo '<p class="description vdl-ai-seo-admin-subhead">' . esc_html__('Configure API access, verify connectivity, and monitor license usage in one place.', 'vdl-ai-seo') . '</p>';
    echo '<div id="vdl-ai-seo-test-result" class="notice" hidden aria-live="polite"><p></p></div>';
    echo '<form method="post" action="options.php" class="vdl-ai-seo-settings-form">';
    settings_fields('vdl_ai_seo_settings');
    echo '<div class="vdl-ai-seo-grid">';

    echo '<section class="vdl-ai-seo-card">';
    echo '<header class="vdl-ai-seo-card-header">';
    echo '<h2>' . esc_html__('Connection', 'vdl-ai-seo') . '</h2>';
    printf(
        '<span id="vdl-ai-seo-connection-chip" class="vdl-ai-seo-chip %1$s">%2$s</span>',
        esc_attr($status_tone),
        esc_html($status_label)
    );
    echo '</header>';
    echo '<p class="description">' . esc_html__('Set your API endpoint and license details. Test does not consume optimization units.', 'vdl-ai-seo') . '</p>';
    echo '<div class="vdl-ai-seo-field-group">';
    echo '<label for="vdl-ai-seo-base-url"><strong>' . esc_html__('Base URL', 'vdl-ai-seo') . '</strong></label>';
    vdl_ai_seo_render_base_url_field();
    echo '</div>';
    echo '<div class="vdl-ai-seo-field-group">';
    echo '<label for="vdl-ai-seo-license-key"><strong>' . esc_html__('License Key', 'vdl-ai-seo') . '</strong></label>';
    vdl_ai_seo_render_license_key_field();
    echo '</div>';
    echo '<div class="vdl-ai-seo-action-row">';
    submit_button(__('Save Settings', 'vdl-ai-seo'), 'primary', 'submit', false, array('id' => 'vdl-ai-seo-save-settings'));
    printf(
        '<button type="button" class="button" id="vdl-ai-seo-test-connection">%s</button>',
        esc_html__('Test Connection', 'vdl-ai-seo')
    );
    printf(
        '<button type="button" class="button button-secondary" id="vdl-ai-seo-resend-license-email">%s</button>',
        esc_html__('Resend license email', 'vdl-ai-seo')
    );
    printf(
        '<button type="button" class="button button-secondary" id="vdl-ai-seo-upgrade-button" data-upgrade-url="%1$s">%2$s</button>',
        esc_url($upgrade_url),
        esc_html__('Upgrade to Pro', 'vdl-ai-seo')
    );
    echo '</div>';
    echo '<div id="vdl-ai-seo-upgrade-notice" class="notice notice-warning" hidden><p></p></div>';
    echo '</section>';

    $status_snapshot_value = '';
    if (!empty($last_status)) {
        $status_snapshot_value = wp_json_encode($last_status);
    }
    echo '<section id="vdl-ai-seo-status-panel" class="vdl-ai-seo-card vdl-ai-seo-status-panel">';
    echo '<header class="vdl-ai-seo-card-header">';
    echo '<h2>' . esc_html__('License Status', 'vdl-ai-seo') . '</h2>';
    echo '<p class="vdl-ai-seo-inline-meta"><strong>' . esc_html__('Last checked', 'vdl-ai-seo') . '</strong>: <span id="vdl-ai-seo-status-last-checked">' . esc_html($checked_text) . '</span></p>';
    echo '</header>';
    printf(
        '<input type="hidden" id="vdl-ai-seo-status-snapshot" value="%s" />',
        esc_attr($status_snapshot_value)
    );
    echo '<p><strong>' . esc_html__('Status', 'vdl-ai-seo') . '</strong>: <span id="vdl-ai-seo-status-indicator" aria-hidden="true">●</span> <span id="vdl-ai-seo-status-text">' . esc_html($status_text) . '</span><span id="vdl-ai-seo-status-state" class="screen-reader-text">' . esc_html($status_text) . '</span></p>';
    echo '<p><strong>' . esc_html__('Plan', 'vdl-ai-seo') . '</strong>: <span id="vdl-ai-seo-status-plan">' . esc_html($plan_text) . '</span></p>';
    echo '<div id="vdl-ai-seo-usage-progress-wrap" class="vdl-ai-seo-progress-wrap">';
    printf(
        '<div class="vdl-ai-seo-progress"><span id="vdl-ai-seo-usage-progress-bar" style="width:%d%%"></span></div>',
        (int) $usage_percent
    );
    echo '<p id="vdl-ai-seo-usage-progress-text" class="description">' . esc_html($usage_progress_text) . '</p>';
    echo '</div>';
    printf(
        '<div id="vdl-ai-seo-license-usage" %1$s>',
        $has_license_key ? '' : 'hidden'
    );
    echo '<p><strong>' . esc_html__('License usage', 'vdl-ai-seo') . '</strong></p>';
    echo '<p><strong>' . esc_html__('Used units', 'vdl-ai-seo') . '</strong>: <span id="vdl-ai-seo-status-used">' . esc_html((string) $used_units) . '</span></p>';
    echo '<p><strong>' . esc_html__('Remaining units', 'vdl-ai-seo') . '</strong>: <span id="vdl-ai-seo-status-remaining">' . esc_html((string) $remaining_units) . '</span></p>';
    echo '<p><strong>' . esc_html__('Monthly limit', 'vdl-ai-seo') . '</strong>: <span id="vdl-ai-seo-status-limit">' . esc_html((string) $monthly_limit) . '</span></p>';
    echo '</div>';
    printf(
        '<div id="vdl-ai-seo-free-usage" %1$s>',
        $has_license_key ? 'hidden' : ''
    );
    echo '<p><strong>' . esc_html__('Free optimizations remaining this month', 'vdl-ai-seo') . '</strong>: <span id="vdl-ai-seo-free-remaining">' . esc_html((string) $free_remaining_display) . '</span></p>';
    echo '<p class="description">' . esc_html__('3 free optimizations per month (resets monthly, no rollover).', 'vdl-ai-seo') . '</p>';
    printf(
        '<p id="vdl-ai-seo-free-locked-message" class="description" %1$s>%2$s</p>',
        $is_free_locked ? '' : 'hidden',
        esc_html__('You’ve reached your monthly free optimization limit. Upgrade to continue.', 'vdl-ai-seo')
    );
    echo '</div>';
    echo '<p class="description">' . esc_html__('Optimize consumes units. Test Connection is free.', 'vdl-ai-seo') . '</p>';
    echo '</section>';

    printf(
        '<section class="vdl-ai-seo-card"><details class="vdl-ai-seo-advanced" %s>',
        $advanced_open ? 'open' : ''
    );
    echo '<summary>' . esc_html__('Advanced Settings', 'vdl-ai-seo') . '</summary>';
    echo '<div class="vdl-ai-seo-field-group">';
    echo '<label for="vdl-ai-seo-upgrade-url"><strong>' . esc_html__('Upgrade URL', 'vdl-ai-seo') . '</strong></label>';
    vdl_ai_seo_render_upgrade_url_field();
    echo '</div>';
    echo '<p class="description">';
    echo esc_html__('External service: Generate, analyze, and optimize requests send content context and site details to the VDL AI SEO API to return results and track usage.', 'vdl-ai-seo');
    echo '</p>';
    echo '</details></section>';
    echo '</div>';
    echo '</form>';
    echo '</div>';
}

function vdl_ai_seo_admin_enqueue($hook)
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    $screen_id = $screen ? $screen->id : '';
    $is_settings_page = ($hook === 'settings_page_vdl-ai-seo')
        || ($screen_id === 'settings_page_vdl-ai-seo');

    if (!$is_settings_page) {
        return;
    }

    $admin_js_path = VDL_AI_SEO_DIR . 'assets/admin.js';
    $admin_js_version = file_exists($admin_js_path) ? filemtime($admin_js_path) : VDL_AI_SEO_VERSION;
    $admin_css_path = VDL_AI_SEO_DIR . 'assets/admin.css';
    $admin_css_version = file_exists($admin_css_path) ? filemtime($admin_css_path) : VDL_AI_SEO_VERSION;

    wp_enqueue_style(
        'vdl-ai-seo-admin',
        VDL_AI_SEO_URL . 'assets/admin.css',
        array(),
        $admin_css_version
    );

    wp_enqueue_script(
        'vdl-ai-seo-admin',
        VDL_AI_SEO_URL . 'assets/admin.js',
        array('jquery', 'wp-i18n'),
        $admin_js_version,
        true
    );

    $settings = vdl_ai_seo_get_settings();

    wp_localize_script(
        'vdl-ai-seo-admin',
        'VDLAISeoAdmin',
        array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('vdl_ai_seo_nonce'),
            'actions' => array(
                'refresh_status' => 'vdl_ai_seo_refresh_status',
                'test_connection' => 'vdl_ai_seo_test_connection',
                'get_license_key' => 'vdl_ai_seo_get_license_key',
            ),
            'strings' => array(
                'testing' => __('Testing connection...', 'vdl-ai-seo'),
                'checking' => __('Checking connection...', 'vdl-ai-seo'),
                'error' => __('Unable to test connection.', 'vdl-ai-seo'),
                'redacted' => __('(redacted)', 'vdl-ai-seo'),
                'refreshed' => __('License status refreshed.', 'vdl-ai-seo'),
                'resendMissingEndpoint' => __('Unable to resend license email right now. Please check your Base URL.', 'vdl-ai-seo'),
                'resendMissingLicense' => __('Enter your license key before resending the email.', 'vdl-ai-seo'),
                'resendSuccess' => __('License email resent.', 'vdl-ai-seo'),
                'resendError' => __('Unable to resend license email.', 'vdl-ai-seo'),
                'upgradeError' => __('Unable to start checkout. Please use the upgrade link instead.', 'vdl-ai-seo'),
                'upgradeErrorNoLink' => __('Unable to start checkout. Please try again later.', 'vdl-ai-seo'),
                'upgradeLinkLabel' => __('Open upgrade link', 'vdl-ai-seo'),
                'showKey' => __('Reveal', 'vdl-ai-seo'),
                'hideKey' => __('Hide', 'vdl-ai-seo'),
                'copyKey' => __('Copy', 'vdl-ai-seo'),
                'copied' => __('Copied', 'vdl-ai-seo'),
                'copyFailed' => __('Copy failed', 'vdl-ai-seo'),
                'baseUrlHint' => __('Must be a valid https:// API base URL.', 'vdl-ai-seo'),
                'baseUrlInvalid' => __('Use a valid https:// URL with a public host.', 'vdl-ai-seo'),
                'usagePending' => __('Usage will appear after a successful connection check.', 'vdl-ai-seo'),
                'loadKeyError' => __('Unable to load full license key.', 'vdl-ai-seo'),
            ),
            'checkout' => array(
                'baseUrl' => esc_url_raw($settings['base_url']),
                'upgradeUrl' => esc_url_raw($settings['upgrade_url']),
                'siteId' => vdl_ai_seo_get_site_id(),
                'returnUrl' => admin_url('options-general.php?page=vdl-ai-seo'),
            ),
            'licenseResendApiUrl' => trailingslashit($settings['base_url']) . 'v1/ai-seo/license/resend',
            'currentUserEmail' => sanitize_email((string) get_option('admin_email')),
            'statusChannel' => 'vdl_ai_seo_status',
            'statusStorageKey' => 'vdl_ai_seo_last_status_client',
        )
    );
}

function vdl_ai_seo_test_connection()
{
    vdl_ai_seo_refresh_status();
}

function vdl_ai_seo_get_license_key()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('error' => __('Unauthorized', 'vdl-ai-seo')), 403);
    }

    $nonce_ok = check_ajax_referer('vdl_ai_seo_nonce', 'nonce', false);
    if (!$nonce_ok) {
        $nonce_ok = check_ajax_referer('vdl_ai_seo_admin', 'nonce', false);
    }
    if (!$nonce_ok) {
        wp_send_json_error(array('error' => __('Unauthorized', 'vdl-ai-seo')), 403);
    }

    $settings = vdl_ai_seo_get_settings();
    $license_key = isset($settings['license_key']) ? trim((string) $settings['license_key']) : '';

    wp_send_json_success(
        array(
            'license_key' => $license_key,
        )
    );
}

function vdl_ai_seo_refresh_status()
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('error' => __('Unauthorized', 'vdl-ai-seo')), 403);
    }

    $nonce_ok = check_ajax_referer('vdl_ai_seo_nonce', 'nonce', false);
    if (!$nonce_ok) {
        $nonce_ok = check_ajax_referer('vdl_ai_seo_admin', 'nonce', false);
    }
    if (!$nonce_ok) {
        wp_send_json_error(array('error' => __('Unauthorized', 'vdl-ai-seo')), 403);
    }

    $rate_check = vdl_ai_seo_check_rate_limit('refresh_status', 60, 120);
    if (is_wp_error($rate_check)) {
        $payload = array('error' => $rate_check->get_error_message());
        $data = $rate_check->get_error_data();
        if (is_array($data)) {
            $payload = array_merge($data, $payload);
        }
        wp_send_json_error($payload, 429);
    }

    $overrides = array();

    // Allow preview-only status checks to use unsaved form values.
    if (isset($_POST['base_url'])) {
        $preview_base_url = trim(sanitize_text_field(wp_unslash($_POST['base_url'])));
        $validation = vdl_ai_seo_validate_base_url($preview_base_url);
        if (empty($validation['ok'])) {
            wp_send_json_error(array('error' => $validation['error']), 400);
        }
        $overrides['base_url'] = $validation['value'];
    }

    if (array_key_exists('license_key', $_POST)) {
        $license_key = trim(sanitize_text_field(wp_unslash($_POST['license_key'])));
        $settings = vdl_ai_seo_get_settings();
        if (vdl_ai_seo_is_masked_license_key($license_key, $settings['license_key'])) {
            $license_key = $settings['license_key'];
        }
        if ($license_key !== '' && strlen($license_key) < 16) {
            wp_send_json_error(array('error' => __('License key must be at least 16 characters.', 'vdl-ai-seo')), 400);
        }
        $overrides['license_key'] = $license_key;
    }

    $snapshot_response = vdl_ai_seo_refresh_status_snapshot($overrides);
    $ok = isset($snapshot_response['ok']) ? (bool) $snapshot_response['ok'] : false;
    $snapshot = isset($snapshot_response['snapshot']) && is_array($snapshot_response['snapshot'])
        ? $snapshot_response['snapshot']
        : vdl_ai_seo_sanitize_status_payload(array());
    $snapshot['usage'] = vdl_ai_seo_normalize_usage($snapshot);

    vdl_ai_seo_update_last_status($snapshot, true);
    if ($ok) {
        $snapshot_for_storage = vdl_ai_seo_sanitize_status_snapshot($snapshot);
        vdl_ai_seo_update_status_snapshot($snapshot_for_storage, true);
    }

    wp_send_json(vdl_ai_seo_format_status_response($snapshot, $ok, true));
}
