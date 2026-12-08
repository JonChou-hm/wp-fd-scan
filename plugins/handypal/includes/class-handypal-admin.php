<?php
/**
 * HandyPal Admin Settings
 *
 * @package HandyPal_Accessibility
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin settings class
 */
class HandyPal_Admin {

    /**
     * Initialize admin
     */
    public static function init() {
        register_setting('handypal_settings', 'handypal_settings', array(
            'type' => 'array',
            'sanitize_callback' => array(__CLASS__, 'sanitize_settings'),
        ));
    }

    /**
     * Add admin menu
     */
    public static function add_menu() {
        add_options_page(
            __('HandyPal Accessibility', 'handypal'),
            __('HandyPal', 'handypal'),
            'manage_options',
            'handypal',
            array(__CLASS__, 'render_settings_page')
        );
    }

    /**
     * Enqueue admin scripts and styles
     */
    public static function enqueue_scripts($hook) {
        if ($hook !== 'settings_page_handypal') {
            return;
        }

        wp_enqueue_style(
            'handypal-admin',
            HANDYPAL_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            HANDYPAL_VERSION
        );

        wp_enqueue_script(
            'handypal-admin',
            HANDYPAL_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            HANDYPAL_VERSION,
            true
        );

        wp_localize_script('handypal-admin', 'handypalAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('handypal_validate'),
            'settingsNonce' => wp_create_nonce('handypal_widget_settings'),
            'strings' => array(
                'validating' => __('Validating...', 'handypal'),
                'connected' => __('Connected', 'handypal'),
                'error' => __('Error', 'handypal'),
                'saveFirst' => __('Please save your settings first.', 'handypal'),
            ),
        ));
    }

    /**
     * Sanitize settings
     */
    public static function sanitize_settings($input) {
        $sanitized = array();

        // Token - alphanumeric and underscores only
        if (isset($input['token'])) {
            $sanitized['token'] = preg_replace('/[^a-zA-Z0-9_]/', '', $input['token']);
        }

        // Enabled
        $existing = get_option('handypal_settings', array());
        $sanitized['enabled'] = isset($existing['enabled']) ? (bool) $existing['enabled'] : true;
        $sanitized['visibility_synced'] = isset($existing['visibility_synced']) ? $existing['visibility_synced'] : '';

        // Preserve existing settings
        $existing = get_option('handypal_settings', array());

        // Page filter mode - 'exclude' (default) or 'include'
        if (isset($input['page_filter_mode'])) {
            $sanitized['page_filter_mode'] = in_array($input['page_filter_mode'], array('exclude', 'include'), true)
                ? $input['page_filter_mode']
                : 'exclude';
        } else {
            $sanitized['page_filter_mode'] = isset($existing['page_filter_mode']) ? $existing['page_filter_mode'] : 'exclude';
        }

        // Filtered pages - sanitize as comma-separated list of IDs
        if (isset($input['excluded_pages'])) {
            $pages = array_map('absint', array_filter(array_map('trim', explode(',', $input['excluded_pages']))));
            $sanitized['excluded_pages'] = implode(',', $pages);
        } else {
            $sanitized['excluded_pages'] = isset($existing['excluded_pages']) ? $existing['excluded_pages'] : '';
        }

        // Auto-update setting (default to true for new installs)
        $sanitized['auto_update'] = isset($input['auto_update']) ? (bool) $input['auto_update'] : (isset($existing['auto_update']) ? (bool) $existing['auto_update'] : true);

        // Preserve existing API key and website info if not being updated
        $sanitized['api_key'] = isset($input['api_key']) ? sanitize_text_field($input['api_key']) : (isset($existing['api_key']) ? $existing['api_key'] : '');
        $sanitized['website_id'] = isset($input['website_id']) ? sanitize_text_field($input['website_id']) : (isset($existing['website_id']) ? $existing['website_id'] : '');
        $sanitized['website_name'] = isset($input['website_name']) ? sanitize_text_field($input['website_name']) : (isset($existing['website_name']) ? $existing['website_name'] : '');
        $sanitized['last_validation'] = isset($existing['last_validation']) ? $existing['last_validation'] : 0;
        $sanitized['validation_status'] = isset($existing['validation_status']) ? $existing['validation_status'] : '';
        $sanitized['subscription_status'] = isset($existing['subscription_status']) ? $existing['subscription_status'] : '';

        // Disconnect the previous website before accepting a replacement token.
        $token_changed = isset($sanitized['token']) && $sanitized['token'] !== (isset($existing['token']) ? $existing['token'] : '');
        if ($token_changed) {
            $sanitized['visibility_synced'] = '';
            HandyPal_API::clear_cache();
            delete_option('handypal_fallback_cache');
            $sanitized['api_key'] = '';
            $sanitized['website_id'] = '';
            $sanitized['website_name'] = '';
            $sanitized['last_validation'] = time();
            $sanitized['validation_status'] = 'invalid';
            $sanitized['subscription_status'] = '';
        }

        // Validate token on save if it changed.
        if ($token_changed && !empty($sanitized['token'])) {
            $validation = HandyPal_API::validate_token($sanitized['token']);

            if (!empty($validation['valid']) && !empty($validation['authorized'])) {
                $sanitized['api_key'] = isset($validation['website']['apiKey']) ? $validation['website']['apiKey'] : '';
                $sanitized['website_id'] = isset($validation['website']['id']) ? $validation['website']['id'] : '';
                $sanitized['website_name'] = isset($validation['website']['name']) ? $validation['website']['name'] : '';
                $sanitized['last_validation'] = time();
                $sanitized['validation_status'] = 'valid';
                $sanitized['subscription_status'] = isset($validation['subscription']['status']) ? $validation['subscription']['status'] : '';

                add_settings_error(
                    'handypal_settings',
                    'handypal_connected',
                    isset($validation['registered']) && $validation['registered']
                        ? __('Website registered and connected successfully!', 'handypal')
                        : __('Connected to HandyPal successfully!', 'handypal'),
                    'success'
                );
            } else {
                $sanitized['validation_status'] = 'invalid';

                $error_message = isset($validation['message']) ? $validation['message'] : __('Failed to validate token.', 'handypal');
                add_settings_error(
                    'handypal_settings',
                    'handypal_validation_error',
                    $error_message,
                    'error'
                );
            }
        }

        return $sanitized;
    }

    /**
     * AJAX handler for token validation
     */
    public static function ajax_validate_token() {
        // Verify nonce
        if (!check_ajax_referer('handypal_validate', 'nonce', false)) {
            wp_send_json_error(array('message' => __('Security check failed.', 'handypal')));
        }

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'handypal')));
        }

        $settings = get_option('handypal_settings', array());
        $token = isset($settings['token']) ? $settings['token'] : '';

        if (empty($token)) {
            wp_send_json_error(array('message' => __('No token configured.', 'handypal')));
        }

        $validation = HandyPal_API::validate_token($token);

        if (!empty($validation['valid']) && !empty($validation['authorized'])) {
            // Update stored data
            $settings['api_key'] = isset($validation['website']['apiKey']) ? $validation['website']['apiKey'] : $settings['api_key'];
            $settings['website_id'] = isset($validation['website']['id']) ? $validation['website']['id'] : $settings['website_id'];
            $settings['website_name'] = isset($validation['website']['name']) ? $validation['website']['name'] : $settings['website_name'];
            $settings['last_validation'] = time();
            $settings['validation_status'] = 'valid';
            $settings['subscription_status'] = isset($validation['subscription']['status']) ? $validation['subscription']['status'] : '';
            update_option('handypal_settings', $settings);

            wp_send_json_success(array(
                'message' => __('Connection verified!', 'handypal'),
                'website' => isset($validation['website']) ? $validation['website'] : null,
                'subscription' => isset($validation['subscription']) ? $validation['subscription'] : null,
                'lastScan' => isset($validation['lastScan']) ? $validation['lastScan'] : null,
            ));
        } else {
            $settings['api_key'] = '';
            $settings['website_id'] = '';
            $settings['website_name'] = '';
            $settings['last_validation'] = time();
            $settings['validation_status'] = 'invalid';
            update_option('handypal_settings', $settings);

            wp_send_json_error(array(
                'message' => isset($validation['message']) ? $validation['message'] : __('Validation failed.', 'handypal'),
                'error' => isset($validation['error']) ? $validation['error'] : 'unknown',
            ));
        }
    }

    /** Authenticated administrator-only settings bridge; never exposes the account token. */
    public static function ajax_widget_settings() {
        if (!check_ajax_referer('handypal_widget_settings', 'nonce', false) || !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission or security check failed.', 'handypal')), 403);
        }
        $changes = array();
        if (isset($_POST['changes'])) {
            if (!is_string($_POST['changes'])) {
                wp_send_json_error(array('message' => __('Invalid settings.', 'handypal')), 400);
            }
            // Preserve URL encoding and JSON values; validate structure rather than sanitizing JSON as text.
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Structured JSON is validated below and by the settings API before persistence.
            $changes = json_decode(wp_unslash($_POST['changes']), true);
            if (!is_array($changes)) {
                wp_send_json_error(array('message' => __('Invalid settings.', 'handypal')), 400);
            }
            foreach ($changes as $section => $value) {
                if (!in_array($section, array('customization', 'remediation', 'adoptVisibility'), true) ||
                    ($section === 'adoptVisibility' ? !is_bool($value) : !is_array($value))) {
                    wp_send_json_error(array('message' => __('Invalid settings.', 'handypal')), 400);
                }
            }
        }
        $result = HandyPal_API::widget_settings($changes);
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()), 400);
        }
        wp_send_json_success($result);
    }

    /** Native controls for the shared site configuration. */
    private static function render_customization() {
        ?>
        <form id="handypal-customization-form" class="handypal-card" novalidate>
            <h2><?php esc_html_e('Widget Appearance', 'handypal'); ?></h2>
            <p class="description"><?php esc_html_e('Choose how your visitor tools look. Saved changes sync with your HandyPal dashboard and website.', 'handypal'); ?></p>
            <p id="handypal-customization-status" role="status" aria-live="polite"><?php esc_html_e('Loading your current settings…', 'handypal'); ?></p>
            <button type="button" id="handypal-reload-settings" class="button"><?php esc_html_e('Refresh from HandyPal', 'handypal'); ?></button>
            <fieldset id="handypal-customization-fields" disabled>
                <legend class="screen-reader-text"><?php esc_html_e('Widget customization', 'handypal'); ?></legend>
                <div class="handypal-appearance-grid">
                    <label for="handypal-primary-color"><?php esc_html_e('Widget color', 'handypal'); ?>
                        <input id="handypal-primary-color" type="color" value="#18181b" />
                    </label>
                    <?php
                    $selects = array(
                        'position' => array(__('Position', 'handypal'), array('bottom-right'=>__('Bottom right', 'handypal'), 'bottom-left'=>__('Bottom left', 'handypal'), 'top-right'=>__('Top right', 'handypal'), 'top-left'=>__('Top left', 'handypal'))),
                        'icon' => array(__('Icon', 'handypal'), array('accessibility'=>__('Accessibility', 'handypal'), 'eye'=>__('Eye', 'handypal'), 'wheelchair'=>__('Wheelchair', 'handypal'), 'settings'=>__('Settings', 'handypal'))),
                        'size' => array(__('Size', 'handypal'), array('regular'=>__('Regular', 'handypal'), 'mini'=>__('Mini', 'handypal'))),
                    );
                    foreach ($selects as $key => $select) : ?>
                        <div>
                            <label for="handypal-<?php echo esc_attr($key); ?>"><?php echo esc_html($select[0]); ?></label>
                            <select id="handypal-<?php echo esc_attr($key); ?>">
                                <?php foreach ($select[1] as $value => $label) : ?>
                                    <option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="handypal-launcher-preview" aria-label="<?php esc_attr_e('Launcher preview', 'handypal'); ?>">
                    <span><?php esc_html_e('Launcher preview', 'handypal'); ?></span>
                    <div id="handypal-preview-button" aria-hidden="true"><span class="dashicons dashicons-universal-access-alt"></span></div>
                </div>
                <h2><?php esc_html_e('Widget Visibility', 'handypal'); ?></h2>
                <p class="description"><?php esc_html_e('These visibility settings are shared with your HandyPal dashboard.', 'handypal'); ?></p>
                <div id="handypal-legacy-visibility" hidden>
                    <p><?php esc_html_e('Existing WordPress-only visibility rules are still active. Choose which settings to keep before completing sync.', 'handypal'); ?></p>
                    <button type="button" class="button" id="handypal-import-visibility"><?php esc_html_e('Import WordPress visibility', 'handypal'); ?></button>
                    <button type="button" class="button" id="handypal-adopt-visibility"><?php esc_html_e('Use HandyPal visibility', 'handypal'); ?></button>
                    <p id="handypal-import-warning"></p>
                </div>
                <p><label for="handypal-show-widget"><input id="handypal-show-widget" type="checkbox" /> <?php esc_html_e('Show widget', 'handypal'); ?></label></p>
                <label for="handypal-rule-mode"><?php esc_html_e('Page visibility', 'handypal'); ?></label>
                <select id="handypal-rule-mode">
                    <option value="show_all_except"><?php esc_html_e('Show on all pages except these paths', 'handypal'); ?></option>
                    <option value="show_only_on"><?php esc_html_e('Show only on these paths', 'handypal'); ?></option>
                </select>
                <p class="description"><?php esc_html_e('With no enabled rules, the widget appears on all pages. Use Show widget to hide it everywhere.', 'handypal'); ?></p>
                <ul id="handypal-shared-rules"></ul>
                <label for="handypal-new-rule"><?php esc_html_e('Page path or pattern', 'handypal'); ?></label>
                <div class="handypal-page-selector"><input id="handypal-new-rule" type="text" placeholder="/contact/ or /blog/*" /><button type="button" id="handypal-add-rule" class="button"><?php esc_html_e('Add path', 'handypal'); ?></button></div>
                <h2><?php esc_html_e('Background Fixes', 'handypal'); ?></h2>
                <p class="description"><?php esc_html_e('Choose which fixes run on this website. Check your pages after changing these controls. These tools support accessibility work and do not guarantee compliance.', 'handypal'); ?></p>
                <div id="handypal-remediation-groups"></div>
                <p><?php esc_html_e('Paid plans include background fixes, optional AI assistance for labels, and audits in your HandyPal dashboard. Review results on your live pages; some issues need manual work.', 'handypal'); ?></p>
                <button type="submit" class="button button-primary" id="handypal-save-customization"><?php esc_html_e('Save Widget Customization', 'handypal'); ?></button>
            </fieldset>
        </form>
        <?php
    }

    /**
     * Render settings page
     */
    public static function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = get_option('handypal_settings', array(
            'enabled' => true,
            'token' => '',
            'api_key' => '',
            'website_id' => '',
            'website_name' => '',
            'last_validation' => 0,
            'validation_status' => '',
            'subscription_status' => '',
            'excluded_pages' => '',
            'page_filter_mode' => 'exclude',
            'auto_update' => true,
        ));

        ?>
        <div class="wrap handypal-admin">
            <h1>
                <span class="handypal-logo">
                    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" fill="#18181b"/>
                        <path d="M9 12l2 2 4-4" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <?php echo esc_html__('HandyPal', 'handypal'); ?>
            </h1>

            <div class="handypal-columns">
                <!-- Left Column: Primary Settings -->
                <div class="handypal-column-primary">
                    <form method="post" action="options.php">
                        <?php settings_fields('handypal_settings'); ?>

                        <div class="handypal-card">
                            <h2><?php esc_html_e('Account Token', 'handypal'); ?></h2>
                            <p class="description">
                                <?php esc_html_e('Connect your HandyPal account to add visitor tools and keep this website’s settings in sync.', 'handypal'); ?>
                            </p>

                            <div class="handypal-token-input">
                                <input
                                    type="password"
                                    id="handypal_token"
                                    name="handypal_settings[token]"
                                    value="<?php echo esc_attr($settings['token']); ?>"
                                    class="regular-text"
                                    autocomplete="off"
                                    placeholder="<?php esc_attr_e('Enter your token...', 'handypal'); ?>"
                                />
                                <button type="button" id="handypal-toggle-token" class="button">
                                    <span class="dashicons dashicons-visibility"></span>
                                </button>
                            </div>
                            <p class="description" style="margin-top: 8px;">
                                <?php
                                printf(
                                    /* translators: %s: URL to HandyPal dashboard */
                                    esc_html__('Get your token from %s', 'handypal'),
                                    '<a href="https://www.handypal.net/dashboard/settings" target="_blank">handypal.net/dashboard/settings</a>'
                                );
                                ?>
                            </p>
                        </div>

                        <?php submit_button(__('Save Settings', 'handypal')); ?>
                    </form>
                    <?php self::render_customization(); ?>
                </div>

                <!-- Right Column: Status & Info -->
                <div class="handypal-column-secondary">
                    <div class="handypal-card">
                        <h2><?php esc_html_e('Connection Status', 'handypal'); ?></h2>
                        <?php self::render_connection_status($settings); ?>
                    </div>

                    <div class="handypal-card handypal-help">
                        <h2><?php esc_html_e('Quick Links', 'handypal'); ?></h2>
                        <ul>
                            <?php
                            $website_id = isset($settings['website_id']) ? $settings['website_id'] : '';
                            if (!empty($website_id)) :
                                $customize_url = 'https://www.handypal.net/dashboard/websites/' . $website_id;
                            ?>
                                <li>
                                    <a href="<?php echo esc_url($customize_url); ?>" target="_blank">
                                        <span class="dashicons dashicons-admin-customizer"></span>
                                        <?php esc_html_e('Customize Widget', 'handypal'); ?>
                                    </a>
                                </li>
                            <?php endif; ?>
                            <li>
                                <a href="https://www.handypal.net/dashboard" target="_blank">
                                    <span class="dashicons dashicons-dashboard"></span>
                                    <?php esc_html_e('HandyPal Dashboard', 'handypal'); ?>
                                </a>
                            </li>
                            <li>
                                <a href="https://www.handypal.net/contact" target="_blank">
                                    <span class="dashicons dashicons-sos"></span>
                                    <?php esc_html_e('Contact Support', 'handypal'); ?>
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Render connection status box
     */
    private static function render_connection_status($settings) {
        $has_token = !empty($settings['token']);
        $has_api_key = !empty($settings['api_key']);
        $is_valid = $settings['validation_status'] === 'valid';
        $last_validation = isset($settings['last_validation']) ? $settings['last_validation'] : 0;

        ?>
        <div id="handypal-connection-status" class="handypal-status-box <?php echo $is_valid ? 'status-success' : ($has_token ? 'status-warning' : 'status-info'); ?>">
            <?php if (!$has_token) : ?>
                <div class="handypal-status-icon">
                    <span class="dashicons dashicons-info"></span>
                </div>
                <div class="handypal-status-content">
                    <h3><?php esc_html_e('Not Connected', 'handypal'); ?></h3>
                    <p><?php esc_html_e('Enter your account token above to connect your site.', 'handypal'); ?></p>
                </div>
            <?php elseif ($is_valid && $has_api_key) : ?>
                <div class="handypal-status-icon">
                    <span class="dashicons dashicons-yes-alt"></span>
                </div>
                <div class="handypal-status-content">
                    <h3><?php esc_html_e('Connected', 'handypal'); ?></h3>
                    <?php if (!empty($settings['website_name'])) : ?>
                        <p>
                            <strong><?php esc_html_e('Website:', 'handypal'); ?></strong>
                            <?php echo esc_html($settings['website_name']); ?>
                        </p>
                    <?php endif; ?>
                    <?php if (!empty($settings['subscription_status'])) : ?>
                        <p>
                            <strong><?php esc_html_e('Status:', 'handypal'); ?></strong>
                            <span class="handypal-badge badge-<?php echo esc_attr(strtolower($settings['subscription_status'])); ?>">
                                <?php echo esc_html(ucfirst(strtolower($settings['subscription_status']))); ?>
                            </span>
                        </p>
                    <?php endif; ?>
                    <?php if ($last_validation > 0) : ?>
                        <p class="handypal-last-check">
                            <?php
                            printf(
                                /* translators: %s: Human readable time difference */
                                esc_html__('Last verified: %s ago', 'handypal'),
                                esc_html(human_time_diff($last_validation))
                            );
                            ?>
                        </p>
                    <?php endif; ?>
                </div>
                <div class="handypal-status-action">
                    <button type="button" id="handypal-verify-connection" class="button">
                        <span class="dashicons dashicons-update"></span>
                        <?php esc_html_e('Verify', 'handypal'); ?>
                    </button>
                </div>
            <?php else : ?>
                <div class="handypal-status-icon">
                    <span class="dashicons dashicons-warning"></span>
                </div>
                <div class="handypal-status-content">
                    <h3><?php esc_html_e('Verification Needed', 'handypal'); ?></h3>
                    <p><?php esc_html_e('Save your settings to verify your token.', 'handypal'); ?></p>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

}
