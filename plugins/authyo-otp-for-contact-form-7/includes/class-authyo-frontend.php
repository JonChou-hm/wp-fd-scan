<?php
if (!defined('ABSPATH'))
    exit;

class CF7_Authyo_Frontend
{
    public function __construct()
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueue']);
        add_action('wpcf7_init', [$this, 'register_form_tag']);
        add_action('init', [$this, 'register_wp_shortcode']);
        add_filter('wpcf7_form_elements', [$this, 'process_shortcodes_in_cf7'], 10);
        add_filter('wpcf7_form_elements', [$this, 'fallback_replace_tag'], 99);
        add_action('rest_api_init', [$this, 'register_rest']);
        add_action('wp_ajax_authyo_cf7_refresh_nonce', [$this, 'ajax_refresh_nonce']);
        add_action('wp_ajax_nopriv_authyo_cf7_refresh_nonce', [$this, 'ajax_refresh_nonce']);
        add_action('wpcf7_before_send_mail', [$this, 'guard_before_send'], 9, 3);
        add_filter('wpcf7_posted_data', [$this, 'add_country_code_to_phone'], 10, 1);
    }

    public function enqueue()
    {
        wp_enqueue_style('authyo-cf7-frontend');
        wp_enqueue_script('authyo-cf7-frontend');
        wp_enqueue_style('dashicons');
    }

    public function register_form_tag()
    {
        if (function_exists('wpcf7_add_form_tag')) {
            wpcf7_add_form_tag('authyo-otp', [$this, 'render_otp_tag'], ['name-attr' => false]);
        }
    }

    public function register_wp_shortcode()
    {
        // Legacy shortcodes (backward compatibility - defaults to email)
        add_shortcode('authyo_otp', [$this, 'render_wp_shortcode']);
        add_shortcode('authyo-otp', [$this, 'render_wp_shortcode']);

        // New dual-channel shortcodes
        add_shortcode('authyo_email', [$this, 'render_email_shortcode']);
        add_shortcode('authyo_phone', [$this, 'render_phone_shortcode']);

        // New standalone country dropdown shortcodes
        add_shortcode('only_country_dropdown', [$this, 'render_dropdown_only_shortcode']);
        add_shortcode('only-country-dropdown', [$this, 'render_dropdown_only_shortcode']);
    }

    /** Process WordPress shortcodes within CF7 form content */
    public function process_shortcodes_in_cf7($html)
    {
        // Only process if our shortcodes exist in the content
        if (false === strpos($html, '[authyo_') && false === strpos($html, '[authyo-') && false === strpos($html, '[only')) {
            return $html;
        }

        // Use do_shortcode to process all registered WordPress shortcodes
        return do_shortcode($html);
    }

    private function render_markup($form_id, $channel = 'email', $mode = 'single')
    {
        authyo_cf7_set_nocache();
        $token = cf7_authyo_session_token($form_id);
        $s = cf7_authyo_get_settings();
        $form_cfg = $s['forms'][$form_id] ?? ['enabled' => 0, 'target_field' => '', 'channel' => 'email'];
        $ch = strtolower(is_string($channel) ? $channel : ($form_cfg['channel'] ?? 'email'));
        if ($ch === 'voice') {
            $ch = 'voicecall';
        }
        if (!in_array($ch, ['email', 'sms', 'whatsapp', 'voicecall'], true)) {
            $ch = 'email';
        }

        // Determine if we're in phone mode for fallback UI
        $is_phone = in_array($ch, ['sms', 'whatsapp', 'voicecall'], true);
        $primary_phone = $s['defaults']['primary_phone_method'] ?? 'sms';
        $fallback_timer = (int) ($s['defaults']['fallback_timer'] ?? 30);
        $allow_visitor_choice = !empty($s['defaults']['allow_visitor_method_choice']);

        // Get enabled phone methods for method selector
        $enabled_phone_methods = [];
        if ($is_phone && class_exists('CF7_Authyo_Method_Selector')) {
            $enabled_phone_methods = CF7_Authyo_Method_Selector::get_enabled_phone_methods($s);
        }

        // Sync placeholder/maxlength to admin-configured OTP length
        $otp_len = (int) ($s['defaults']['otp_length'] ?? 6);
        if ($otp_len < 4)
            $otp_len = 4;
        if ($otp_len > 9)
            $otp_len = 9;

        // Get country display mode for placeholder
        $country_config = $s['country_config'] ?? ['display_mode' => 'all', 'selected_countries' => []];
        $country_display_mode = $country_config['display_mode'] ?? 'all';
        $country_placeholder = ($country_display_mode === 'selected')
            ? __('Select country', 'authyo-otp-for-contact-form-7')
            : __('Search country...', 'authyo-otp-for-contact-form-7');

        ob_start(); ?>
        <div class="cf7-authyo-wrap cf7-authyo-<?php echo esc_attr($is_phone ? 'phone' : 'email'); ?> cf7-authyo-mode-<?php echo esc_attr($mode); ?>"
            data-form-id="<?php echo esc_attr($form_id); ?>" data-token="<?php echo esc_attr($token); ?>"
            data-channel="<?php echo esc_attr($ch); ?>" data-mode="<?php echo esc_attr($mode); ?>"
            data-primary-phone="<?php echo esc_attr($primary_phone); ?>"
            data-fallback-timer="<?php echo esc_attr($fallback_timer); ?>"
            data-allow-visitor-choice="<?php echo esc_attr($allow_visitor_choice ? '1' : '0'); ?>"
            data-enabled-methods="<?php echo esc_attr($is_phone ? implode(',', $enabled_phone_methods) : ''); ?>"
            data-target-field="<?php echo esc_attr($form_cfg['target_field'] ?? ''); ?>"
            data-template-version="<?php echo esc_attr(AUTHYO_CF7_VERSION); ?>">

            <?php if ($is_phone): ?>
                <div class="cf7-authyo-country-selector-container" data-selector-rendered="true"
                    data-debug-phone="<?php echo esc_attr($is_phone ? 'yes' : 'no'); ?>"
                    data-debug-channel="<?php echo esc_attr($ch); ?>">
                    <div class="cf7-authyo-country-dropdown-wrapper"><input type="text" class="cf7-authyo-country-search"
                            id="cf7-authyo-country-<?php echo esc_attr($form_id); ?>"
                            placeholder="<?php echo esc_attr($country_placeholder); ?>" autocomplete="off" readonly /><span
                            class="cf7-authyo-country-code-display"></span><span class="cf7-authyo-dropdown-arrow">&#9660;</span>
                        <div class="cf7-authyo-country-list" style="display:none;"></div>
                    </div><input type="hidden" class="cf7-authyo-selected-country-code"
                        name="cf7_authyo_country_code_<?php echo esc_attr($form_id); ?>" value="" />
                </div>

                <?php if ($mode !== 'dropdown-only' && $allow_visitor_choice && !empty($enabled_phone_methods) && count($enabled_phone_methods) > 1): ?>
                    <?php
                    $allowed_tags = [
                        'div' => [
                            'class' => true,
                            'style' => true,
                            'aria-live' => true,
                        ],
                        'p' => [
                            'class' => true,
                        ],
                        'button' => [
                            'type' => true,
                            'class' => true,
                            'data-method' => true,
                            'data-primary' => true,
                        ],
                        'span' => [
                            'class' => true,
                        ],
                    ];
                    $can_skip = !empty($s['skip_verification']['phone']);
                    $show_selector = ($is_phone && $allow_visitor_choice && !empty($enabled_phone_methods) && count($enabled_phone_methods) > 1);
                    echo wp_kses(CF7_Authyo_Method_Selector::render_method_selector($enabled_phone_methods, $primary_phone, ($show_selector && $can_skip)), $allowed_tags);
                    ?>
                <?php endif; ?>
            <?php endif; ?>

            <button type="button" class="cf7-authyo-send button" <?php echo ($mode === 'dropdown-only' || ($is_phone && $allow_visitor_choice && !empty($enabled_phone_methods) && count($enabled_phone_methods) > 1)) ? 'style="display:none;"' : ''; ?>>
                <?php
                if ($is_phone) {
                    /* translators: %s: phone method name (SMS, WhatsApp, or Voice Call) */
                    printf(esc_html__('Send OTP via %s', 'authyo-otp-for-contact-form-7'), esc_html(ucfirst($primary_phone === 'voicecall' ? 'Voice Call' : ucfirst($primary_phone))));
                } else {
                    esc_html_e('Send OTP to Email', 'authyo-otp-for-contact-form-7');
                }
                ?>
            </button>

            <?php
            $can_skip = !empty($s['skip_verification'][$is_phone ? 'phone' : 'email']);
            $is_multi_phone = ($is_phone && $allow_visitor_choice && !empty($enabled_phone_methods) && count($enabled_phone_methods) > 1);
            if ($can_skip && $mode !== 'dropdown-only' && !$is_multi_phone):
                ?>
                <button type="button" class="cf7-authyo-skip button"
                    style="margin-left: 10px; background: red; color: white; border-color: red;">
                    <?php esc_html_e('Skip Verification', 'authyo-otp-for-contact-form-7'); ?>
                </button>
            <?php endif; ?>

            <?php if ($mode !== 'dropdown-only'): ?>
                <div class="cf7-authyo-otp-row" style="display:none;">
                    <input type="text" class="cf7-authyo-otp" inputmode="numeric" autocomplete="one-time-code"
                        minlength="<?php echo esc_attr($otp_len); ?>" maxlength="<?php echo esc_attr($otp_len); ?>"
                        pattern="<?php echo esc_attr('\\d{' . $otp_len . '}'); ?>" <?php /* translators: %d: number of digits in the OTP code */ ?>
                        placeholder="<?php echo esc_attr(sprintf(__('Enter %d-digit OTP', 'authyo-otp-for-contact-form-7'), $otp_len)); ?>" />
                    <a href="#" class="cf7-authyo-resend"><?php esc_html_e('Resend', 'authyo-otp-for-contact-form-7'); ?></a>
                    <span class="cf7-authyo-countdown" aria-live="polite"></span>
                </div>
            <?php endif; ?>

            <?php if ($is_phone && $mode !== 'dropdown-only'): ?>
                <div class="cf7-authyo-fallback" style="display:none;" aria-live="polite">
                    <p class="cf7-authyo-fallback-message">
                        <?php esc_html_e("Didn't receive OTP? Try another method:", 'authyo-otp-for-contact-form-7'); ?>
                    </p>
                    <div class="cf7-authyo-fallback-buttons">
                        <?php
                        // Only show enabled methods in fallback
                        $fallback_methods = $enabled_phone_methods;
                        if (empty($fallback_methods)) {
                            $fallback_methods = ['sms', 'whatsapp', 'voicecall']; // Fallback to all if not set
                        }
                        $method_labels = [
                            'sms' => __('SMS', 'authyo-otp-for-contact-form-7'),
                            'whatsapp' => __('WhatsApp', 'authyo-otp-for-contact-form-7'),
                            'voicecall' => __('Voice Call', 'authyo-otp-for-contact-form-7'),
                        ];
                        $method_icons = [
                            'sms' => 'email-alt',
                            'whatsapp' => 'whatsapp',
                            'voicecall' => 'phone',
                        ];
                        foreach ($fallback_methods as $method):
                            ?>
                            <button type="button" class="cf7-authyo-fallback-btn button" data-method="<?php echo esc_attr($method); ?>">
                                <span class="dashicons dashicons-<?php echo esc_attr($method_icons[$method] ?? 'email-alt'); ?>"></span>
                                <?php echo esc_html($method_labels[$method] ?? ucfirst($method)); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <span class="cf7-authyo-fallback-timer" aria-live="polite"></span>
                </div>
            <?php endif; ?>

            <input type="hidden" class="cf7-authyo-token"
                name="cf7_authyo_token_<?php echo esc_attr($is_phone ? 'phone' : 'email'); ?>"
                value="<?php echo esc_attr($token); ?>" />
            <input type="hidden" class="cf7-authyo-verified" name="cf7_authyo_verified" value="0" />
            <input type="hidden" class="cf7-authyo-skipped"
                name="cf7_authyo_skipped_<?php echo esc_attr($is_phone ? 'phone' : 'email'); ?>" value="0" />
            <input type="hidden" class="cf7-authyo-channel-type"
                value="<?php echo esc_attr($is_phone ? 'phone' : 'email'); ?>" />
            <div class="cf7-authyo-status" aria-live="polite"></div>
        </div>
        <?php
        return ob_get_clean();
    }

    /** Use WPCF7_ContactForm::get_current() so form_id is correct during render */
    public function render_otp_tag($tag = null)
    {
        $current = class_exists('WPCF7_ContactForm') ? WPCF7_ContactForm::get_current() : null;
        $form_id = $current ? (int) $current->id() : 0;
        // CF7 form-tag is treated as email-only for backward compatibility
        return $this->render_markup($form_id, 'email', 'single');
    }

    /** Same robust detection for shortcode path */
    /** Legacy shortcode - defaults to email for backward compatibility */
    public function render_wp_shortcode($atts = [])
    {
        $current = class_exists('WPCF7_ContactForm') ? WPCF7_ContactForm::get_current() : null;
        $form_id = $current ? (int) $current->id() : 0;
        return $this->render_markup($form_id, 'email', 'single');
    }

    /** New email shortcode with auto-detection */
    public function render_email_shortcode($atts = [])
    {
        $current = class_exists('WPCF7_ContactForm') ? WPCF7_ContactForm::get_current() : null;
        $form_id = $current ? (int) $current->id() : 0;

        // Allow rendering outside CF7 context for testing
        if (!$form_id) {
            $form_id = 0; // Will use default token generation
        }

        $s = cf7_authyo_get_settings();
        $form_cfg = $s['forms'][$form_id] ?? ['enabled' => 0];

        // Show a notice if form is not enabled (only in CF7 context)
        if ($form_id && empty($form_cfg['enabled'])) {
            return '<p style="color: #d63638; background: #fcf0f1; padding: 8px; border-left: 3px solid #d63638; font-size: 13px;">'
                . esc_html__('⚠️ Authyo OTP is not enabled for this form. Please enable it in Authyo OTP for CF7 → Form Integration.', 'authyo-otp-for-contact-form-7')
                . '</p>';
        }

        return $this->render_markup($form_id, 'email', 'single');
    }

    /** New phone shortcode with auto-detection */
    public function render_phone_shortcode($atts = [])
    {
        $current = class_exists('WPCF7_ContactForm') ? WPCF7_ContactForm::get_current() : null;
        $form_id = $current ? (int) $current->id() : 0;

        // Allow rendering outside CF7 context for testing
        if (!$form_id) {
            $form_id = 0; // Will use default token generation
        }

        $s = cf7_authyo_get_settings();
        $form_cfg = $s['forms'][$form_id] ?? ['enabled' => 0];

        // Show a notice if form is not enabled (only in CF7 context)
        if ($form_id && empty($form_cfg['enabled'])) {
            return '<p style="color: #d63638; background: #fcf0f1; padding: 8px; border-left: 3px solid #d63638; font-size: 13px;">'
                . esc_html__('⚠️ Authyo OTP is not enabled for this form. Please enable it in Authyo OTP for CF7 → Form Integration.', 'authyo-otp-for-contact-form-7')
                . '</p>';
        }

        // Use primary phone method from settings
        $primary_phone = $s['defaults']['primary_phone_method'] ?? 'sms';
        if ($primary_phone === 'voice')
            $primary_phone = 'voicecall';
        if (!in_array($primary_phone, ['sms', 'whatsapp', 'voicecall'], true)) {
            $primary_phone = 'sms';
        }

        return $this->render_markup($form_id, $primary_phone, 'single');
    }

    /** New standalone country dropdown shortcode */
    public function render_dropdown_only_shortcode($atts = [])
    {
        $current = class_exists('WPCF7_ContactForm') ? WPCF7_ContactForm::get_current() : null;
        $form_id = $current ? (int) $current->id() : 0;

        if (!$form_id) {
            $form_id = 0;
        }

        // Use primary phone method for logic consistency, but mode will hide OTP UI
        return $this->render_markup($form_id, 'sms', 'dropdown-only');
    }

    public function fallback_replace_tag($html)
    {
        // This function is now only for backward compatibility with legacy auto-injection
        // New shortcodes are handled by process_shortcodes_in_cf7() using do_shortcode()

        // Skip if shortcodes are already processed (check for our wrapper div)
        if (false !== strpos($html, 'cf7-authyo-wrap')) {
            return $html;
        }

        return $html;
    }

    public function register_rest()
    {
        register_rest_route('authyo-cf7/v1', '/send', [
            'methods' => 'POST',
            'callback' => [$this, 'rest_send'],
            'permission_callback' => [$this, 'verify_nonce'],
        ]);
        register_rest_route('authyo-cf7/v1', '/verify', [
            'methods' => 'POST',
            'callback' => [$this, 'rest_verify'],
            'permission_callback' => [$this, 'verify_nonce'],
        ]);
    }

    public function verify_nonce()
    {
        return isset($_SERVER['HTTP_X_WP_NONCE']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_SERVER['HTTP_X_WP_NONCE'])), 'wp_rest');
    }

    public function ajax_refresh_nonce()
    {
        wp_send_json_success(['nonce' => wp_create_nonce('wp_rest')]);
    }

    public function rest_send(WP_REST_Request $req)
    {
        // Use WP_REST_Request merge of all params (JSON, POST, GET) to satisfy nonce verification sniffs
        $p = $req->get_params();

        $form_id = isset($p['form_id']) ? sanitize_text_field($p['form_id']) : '';
        $token = isset($p['token']) ? sanitize_text_field($p['token']) : '';
        $target = isset($p['target']) ? sanitize_text_field($p['target']) : '';
        $channel = isset($p['channel']) ? sanitize_text_field($p['channel']) : '';

        if ($form_id === '' || $token === '' || $target === '') {
            return new WP_Error('bad_request', __('Missing parameters', 'authyo-otp-for-contact-form-7'), ['status' => 400]);
        }

        $settings = cf7_authyo_get_settings();
        $form_cfg = $settings['forms'][$form_id] ?? null;
        if (empty($form_cfg['enabled'])) {
            return new WP_Error('disabled', __('OTP not enabled for this form', 'authyo-otp-for-contact-form-7'), ['status' => 400]);
        }

        $key = cf7_authyo_rate_key('send', (string) $form_id, $target);
        if (!cf7_authyo_rate_check($key, 5, 10 * MINUTE_IN_SECONDS)) {
            return new WP_Error('rate_limited', __('Too many attempts', 'authyo-otp-for-contact-form-7'), ['status' => 429]);
        }

        $api = new CF7_Authyo_API();
        $otp_len = (int) ($settings['defaults']['otp_length'] ?? 6);
        $expiry = (int) ($settings['defaults']['expiry_minutes'] ?? 5) * 60;

        // NEW: Support dynamic channel selection from frontend
        $requested = strtolower($channel);
        if ($requested === 'voice') {
            $requested = 'voicecall';
        }

        // Validate that requested channel is enabled
        $final_channel = 'email';
        if ($requested && in_array($requested, ['email', 'sms', 'whatsapp', 'voicecall'], true)) {
            $enabled_channels = $settings['channels'] ?? [];
            $ch_key = $requested;
            if (!empty($enabled_channels[$ch_key])) {
                $final_channel = $requested;
            }
        }

        // Basic length check for phone-based channels (shortest valid international number is ~7 digits)
        if (in_array($final_channel, ['sms', 'whatsapp', 'voicecall'], true) && strlen(preg_replace('/\D/', '', $target)) < 7) {
            return new WP_Error('invalid_phone', __('Invalid phone number length.', 'authyo-otp-for-contact-form-7'), ['status' => 400]);
        }

        $resp = $api->send_otp($target, $final_channel, $otp_len, $expiry);

        // ---------------------------------------------------------
        // AUTO-VERIFICATION FAILSAFE: Check for exhausted wallet
        // ---------------------------------------------------------
        if (is_wp_error($resp)) {
            $error_data = $resp->get_error_data();

            if (!empty($error_data['wallet_exhausted'])) {
                // WALLET EXHAUSTED DETECTED

                // 1. Log the event for admin transparency
                $log_msg = sprintf(
                    '[Authyo Auto-Verify] Wallet exhausted. Auto-bypassing OTP for %s (Form ID: %s, Channel: %s).',
                    $target,
                    $form_id,
                    $final_channel
                );
                // error_log( $log_msg ); // Removed for production compliance

                // 2. Mark as verified immediately (Server-side authority)
                // We use the same verification transient as a successful OTP check

                // Mark channel-specific token
                $verified_key = $token . ':' . $final_channel;
                cf7_authyo_set_verified($verified_key, (string) $form_id);

                // Also mark base token for backward compatibility checks
                cf7_authyo_set_verified($token, (string) $form_id);

                // 3. Return special bypass response to frontend
                return [
                    'success' => true,
                    'bypass' => true,
                    'channel' => $final_channel,
                ];
            }

            // Sanitized error return: only pass status and message, no raw body/request data
            return new WP_Error(
                $resp->get_error_code(),
                $resp->get_error_message(),
                [
                    'status' => $error_data['status'] ?? 500,
                    'message' => $error_data['message'] ?? $resp->get_error_message()
                ]
            );
        }

        // Store mask with channel info for verification
        $mask_key = $token . ':' . $final_channel;
        cf7_authyo_set_mask($mask_key, (string) $form_id, $resp['maskId'], $expiry + 120);

        return [
            'success' => true,
            'cooldown' => (int) ($settings['defaults']['resend_cooldown'] ?? 30),
            'channel' => $final_channel,
        ];
    }

    public function rest_verify(WP_REST_Request $req)
    {
        $p = $req->get_params();

        $form_id = isset($p['form_id']) ? sanitize_text_field($p['form_id']) : '';
        $token = isset($p['token']) ? sanitize_text_field($p['token']) : '';
        $otp = isset($p['otp']) ? sanitize_text_field($p['otp']) : '';
        $channel = isset($p['channel']) ? sanitize_text_field($p['channel']) : '';

        if ($form_id === '' || $token === '' || $otp === '') {
            return new WP_Error('bad_request', __('Missing parameters', 'authyo-otp-for-contact-form-7'), ['status' => 400]);
        }

        if (!preg_match('/^\d{4,8}$/', $otp)) {
            return new WP_Error('invalid_format', __('Invalid OTP format.', 'authyo-otp-for-contact-form-7'), ['status' => 400]);
        }

        // NEW: Support channel-specific verification
        $requested = strtolower($channel);
        if ($requested === 'voice') {
            $requested = 'voicecall';
        }

        // Try to get mask with channel info
        $mask_key = $requested ? ($token . ':' . $requested) : $token;
        $mask = cf7_authyo_get_mask($mask_key, (string) $form_id);

        // Fallback to non-channel-specific mask for backward compatibility
        if (!$mask) {
            $mask = cf7_authyo_get_mask($token, (string) $form_id);
        }

        if (!$mask) {
            return new WP_Error('expired', __('Session expired. Send OTP again.', 'authyo-otp-for-contact-form-7'), ['status' => 400]);
        }

        $key = cf7_authyo_rate_key('verify', (string) $form_id, $token);
        if (!cf7_authyo_rate_check($key, 8, 10 * MINUTE_IN_SECONDS)) {
            return new WP_Error('rate_limited', __('Too many verification attempts', 'authyo-otp-for-contact-form-7'), ['status' => 429]);
        }

        $api = new CF7_Authyo_API();
        $resp = $api->verify_otp($mask, $otp);
        if (is_wp_error($resp)) {
            return $resp;
        }

        // Clear both channel-specific and generic masks
        if ($requested) {
            cf7_authyo_clear_mask($mask_key, (string) $form_id);
        }
        cf7_authyo_clear_mask($token, (string) $form_id);

        // Mark as verified
        $verified_key = $requested ? ($token . ':' . $requested) : $token;
        cf7_authyo_set_verified($verified_key, (string) $form_id);

        return ['success' => true, 'channel' => $requested];
    }

    public function guard_before_send($contact_form, &$abort, $submission)
    {
        $form_id = $contact_form->id();
        $posted = $submission ? $submission->get_posted_data() : [];

        $s = cf7_authyo_get_settings();
        $form_cfg = $s['forms'][$form_id] ?? null;
        if (empty($form_cfg['enabled']))
            return;

        // Get the form content to detect which OTP shortcodes are present
        $form_content = $contact_form->prop('form');

        // Use Regex for robust detection of all Authyo-related tags/shortcodes
        $has_email = preg_match('/\[(authyo_email|authyo-otp|authyo_otp)(\s|\])/i', $form_content);
        $has_phone = preg_match('/\[(authyo_phone|authyo_whatsapp|authyo_sms|authyo_voice)(\s|\])/i', $form_content);
        $has_dropdown_only = preg_match('/\[(only-country-dropdown|only_country_dropdown)(\s|\])/i', $form_content);

        // If no OTP verification shortcodes detected
        if (!$has_email && !$has_phone) {
            // If only dropdown is present, no OTP verification needed
            if ($has_dropdown_only) {
                return;
            }

            // Try legacy single token check for backward compatibility (if no shortcode but form enabled)
            $token = sanitize_text_field($posted['cf7_authyo_token'] ?? '');
            if ($token && cf7_authyo_is_verified($token, (string) $form_id)) {
                cf7_authyo_clear_verified($token, (string) $form_id);
                return;
            }
        }

        $token_email = sanitize_text_field($posted['cf7_authyo_token_email'] ?? '');
        $token_phone = sanitize_text_field($posted['cf7_authyo_token_phone'] ?? '');
        $token_generic = sanitize_text_field($posted['cf7_authyo_token'] ?? '');

        if (!$token_email && !$token_phone && !$token_generic) {
            $abort = true;
            $submission->set_status('validation_failed');
            $submission->set_response(__('Please verify OTP before submitting.', 'authyo-otp-for-contact-form-7'));
            return;
        }

        // Determine which channels to check based on form content
        $required_channels = [];
        if ($has_email) {
            $required_channels[] = 'email';
        }
        if ($has_phone) {
            $required_channels[] = 'phone';

            // Backend failsafe: Ensure country code is present if phone is required
            $country_code = sanitize_text_field($posted['cf7_authyo_country_code_' . $form_id] ?? '');

            // Check specific field names as well (tel/phone fields)
            if (empty($country_code)) {
                foreach ($posted as $key => $val) {
                    if (strpos($key, 'cf7_authyo_country_code_') === 0 && !empty($val)) {
                        $country_code = sanitize_text_field($val);
                        break;
                    }
                }
            }

            if (empty($country_code)) {
                $abort = true;
                $submission->set_status('validation_failed');
                $submission->set_response(__('Please select a country for your phone number.', 'authyo-otp-for-contact-form-7'));
                return;
            }
        }

        $verified_channels = [];
        $is_skipped = (!empty($posted['cf7_authyo_skipped']));

        foreach ($required_channels as $req_ch) {
            // Check if skip is enabled for this channel
            $can_skip = !empty($s['skip_verification'][$req_ch === 'phone' ? 'phone' : 'email']);
            $is_channel_skipped = (!empty($posted['cf7_authyo_skipped_' . $req_ch]));

            if ($is_channel_skipped && $can_skip) {
                $verified_channels[] = $req_ch;
                continue;
            }

            if ($req_ch === 'email') {
                $t = $token_email ?: $token_generic;
                if (cf7_authyo_is_verified($t . ':email', (string) $form_id) || cf7_authyo_is_verified($t, (string) $form_id)) {
                    $verified_channels[] = 'email';
                }
            } elseif ($req_ch === 'phone') {
                $t = $token_phone ?: $token_generic;
                // Check all possible specific phone channels
                foreach (['sms', 'whatsapp', 'voicecall'] as $ch) {
                    if (cf7_authyo_is_verified($t . ':' . $ch, (string) $form_id)) {
                        $verified_channels[] = 'phone';
                        break;
                    }
                }
            }
        }

        // ALL identified channels in the form MUST be verified
        if (count($verified_channels) < count($required_channels)) {
            $abort = true;
            $submission->set_status('validation_failed');
            $submission->set_response(__('Please complete all required OTP verifications.', 'authyo-otp-for-contact-form-7'));
            return;
        }

        // Tokens will be cleared by Leads Manager after successful capture
    }

    /**
     * Add country code prefix to phone number before saving to database
     * This ensures the complete phone number (including country prefix) is stored
     * 
     * @param array $posted_data The posted form data
     * @return array Modified posted data with country code added to phone field
     */
    public function add_country_code_to_phone($posted_data)
    {
        // Get current form if available
        $current_form = class_exists('WPCF7_ContactForm') ? WPCF7_ContactForm::get_current() : null;
        if (!$current_form) {
            return $posted_data;
        }

        $form_id = $current_form->id();
        $form_content = $current_form->prop('form');

        // Check if this form has phone OTP enabled or just the country dropdown
        $has_phone = (false !== strpos($form_content, '[authyo_phone]') || false !== strpos($form_content, '[only-country-dropdown]') || false !== strpos($form_content, '[only_country_dropdown]'));

        if (!$has_phone) {
            return $posted_data;
        }

        $settings = cf7_authyo_get_settings();
        $form_cfg = $settings['forms'][$form_id] ?? null;

        if (empty($form_cfg['enabled'])) {
            return $posted_data;
        }

        // Loop through all fields to handle multiple phone inputs
        foreach ($posted_data as $field_name => $field_value) {
            // Check for a corresponding country code field
            // We name these uniquely in JavaScript: cf7_authyo_country_code_{field_name}
            $specific_key = 'cf7_authyo_country_code_' . $field_name;
            $country_code = '';

            if (isset($posted_data[$specific_key])) {
                $country_code = sanitize_text_field($posted_data[$specific_key]);
            } elseif (
                // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verification handled by Contact Form 7.
                isset($_POST[$specific_key])
            ) {
                $country_code = sanitize_text_field(wp_unslash($_POST[$specific_key]));
                // phpcs:enable
            }

            // Fallback for verification field if specific key not used (e.g. legacy or target field)
            if (empty($country_code)) {
                $is_target = (isset($form_cfg['target_field']) && $field_name === $form_cfg['target_field']);
                // Only use global fallback for the main target field or if it's clearly a phone field
                if ($is_target || strpos($field_name, 'tel') !== false || strpos($field_name, 'phone') !== false) {
                    $legacy_key = 'cf7_authyo_country_code_' . $form_id;
                    if (isset($posted_data[$legacy_key])) {
                        $country_code = sanitize_text_field($posted_data[$legacy_key]);
                    } elseif (
                        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verification handled by Contact Form 7.
                        isset($_POST[$legacy_key])
                    ) {
                        $country_code = sanitize_text_field(wp_unslash($_POST[$legacy_key]));
                        // phpcs:enable
                    }
                }
            }

            // If we have a country code and phone number, combine them
            if (!empty($country_code) && !empty($field_value)) {
                $phone_number = (string) $field_value;

                // Remove existing country code markers (internal cleaning)
                $phone_number = preg_replace('/^\+/', '', $phone_number);
                $phone_number = preg_replace('/^00/', '', $phone_number);

                // Remove any spaces, dashes, or parentheses
                $phone_number = preg_replace('/[\s\-()]/', '', $phone_number);

                // Ensure country code does NOT start with + for the final payload as per requirement
                $country_code = preg_replace('/^\+/', '', (string) $country_code);

                // Update the posted data with the full phone number - NO STRIPPING
                $posted_data[$field_name] = $country_code . $phone_number;
            }
        }

        return $posted_data;
    }
}