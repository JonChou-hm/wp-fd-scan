<?php
/**
 * Plugin Name: Authyo OTP for Contact Form 7
 * Plugin URI:  https://wordpress.org/plugins/authyo-otp-for-contact-form-7/
 * Description: Adds OTP verification via Authyo (Email, SMS, WhatsApp, Voice Call) to Contact Form 7 submissions for secure form validation.
 * Version:     1.0.35
 * Author:      Authyo
 * Author URI:  https://authyo.io/
 * Contributors: konceptwise
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: authyo-otp-for-contact-form-7
 * Domain Path: /languages
 * Requires Plugins: contact-form-7
 */

if (!defined('ABSPATH'))
    exit;

define('AUTHYO_CF7_VERSION', '1.0.35');
define('AUTHYO_CF7_FILE', __FILE__);
define('AUTHYO_CF7_PATH', plugin_dir_path(__FILE__));
define('AUTHYO_CF7_URL', plugin_dir_url(__FILE__));

add_action('plugins_loaded', function () {
    if (!class_exists('WPCF7')) {
        add_action('admin_notices', function () {
            echo '<div class="notice notice-error"><p><strong>Authyo OTP for Contact Form 7:</strong> Contact Form 7 must be installed and activated for this plugin to work.</p></div>';
        });
        return;
    }

    require_once AUTHYO_CF7_PATH . 'includes/helpers.php';
    require_once AUTHYO_CF7_PATH . 'includes/class-authyo-security.php';
    require_once AUTHYO_CF7_PATH . 'includes/class-authyo-api.php';
    require_once AUTHYO_CF7_PATH . 'includes/class-authyo-method-selector.php';
    require_once AUTHYO_CF7_PATH . 'includes/class-authyo-admin.php';
    require_once AUTHYO_CF7_PATH . 'includes/class-authyo-frontend.php';
    require_once AUTHYO_CF7_PATH . 'includes/class-authyo-google-sheets.php';
    require_once AUTHYO_CF7_PATH . 'includes/class-authyo-leads-manager.php';
    require_once AUTHYO_CF7_PATH . 'includes/class-authyo-whatsapp-notify.php';
    require_once AUTHYO_CF7_PATH . 'includes/class-authyo-consent.php';

    new CF7_Authyo_Admin();
    new CF7_Authyo_Frontend();
    new CF7_Authyo_Google_Sheets();
    new CF7_Authyo_Leads_Manager();
    new CF7_Authyo_WhatsApp_Notify();
    new CF7_Authyo_Consent();

    // Load deactivation feedback handler (admin only)
    if (is_admin()) {
        require_once AUTHYO_CF7_PATH . 'includes/class-authyo-deactivation.php';
        new CF7_Authyo_Deactivation();

        // Load guided tour module (admin only)
        require_once AUTHYO_CF7_PATH . 'includes/tour/class-authyo-tour.php';
        new CF7_Authyo_Tour();

        // Load support / help module (admin only)
        require_once AUTHYO_CF7_PATH . 'includes/support/class-authyo-support.php';
        new CF7_Authyo_Support();
    }
});

/**
 * Suggest privacy policy text for site administrators.
 * Appears under Settings → Privacy Policy in the WP privacy policy editor.
 */
add_action( 'admin_init', function () {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}

	// HTML content — not wrapped in __() because translated HTML strings cause PHPCS errors
	// (NonSingularStringLiteralText) and are bad i18n practice. Plain HTML is safe here.
	$content = wp_kses_post( wpautop(
		'<strong>Authyo OTP for Contact Form 7</strong><br>'
		. 'This site uses the Authyo OTP plugin to protect Contact Form 7 forms with one-time password (OTP) verification. '
		. 'During the OTP process, the following data is temporarily processed by the Authyo service (app.authyo.io):<br>'
		. '&bull; Email address (for email OTP)<br>'
		. '&bull; Phone number (for SMS, WhatsApp, or Voice Call OTP)<br><br>'
		. 'Verified form submissions are stored in the site\'s database (leads table) and include the data you entered in the form. '
		. 'This data is retained until manually deleted by the site administrator.<br><br>'
		. 'Authyo is provided by Authyo Inc. / Konceptwise Digital Media Pvt. Ltd. '
		. 'For details, see the <a href="https://authyo.io/privacy-policy" target="_blank" rel="noopener noreferrer">Authyo Privacy Policy</a>.'
	) );

	wp_add_privacy_policy_content(
		__( 'Authyo OTP for Contact Form 7', 'authyo-otp-for-contact-form-7' ),
		$content
	);
} );

/**
 * Register a personal data eraser so leads can be removed via
 * Tools → Erase Personal Data (GDPR right to erasure).
 *
 * Matches leads whose stored data contains the requested email address.
 */
add_filter( 'wp_privacy_personal_data_erasers', function ( $erasers ) {
	$erasers['authyo-otp-cf7-leads'] = [
		'eraser_friendly_name' => __( 'Authyo OTP CF7 — Form Submission Leads', 'authyo-otp-for-contact-form-7' ),
		'callback'             => 'authyo_cf7_erase_leads_by_email',
	];
	return $erasers;
} );

/**
 * Erases all lead rows whose lead_data JSON contains the given email address.
 *
 * @param string $email_address The email address to erase.
 * @param int    $page          Paging (not needed here; all rows processed at once).
 * @return array                WP personal data eraser response array.
 */
function authyo_cf7_erase_leads_by_email( $email_address, $page = 1 ) {
	$items_removed = 0;
	$messages      = [];

	if ( empty( $email_address ) || ! is_email( $email_address ) ) {
		return [
			'items_removed'  => 0,
			'items_retained' => 0,
			'messages'       => [],
			'done'           => true,
		];
	}

	global $wpdb;
	$table = $wpdb->prefix . 'authyo_leads';

	// $table is always $wpdb->prefix . 'authyo_leads' — never user input.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$leads = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id FROM {$table} WHERE lead_data LIKE %s",
			'%' . $wpdb->esc_like( $email_address ) . '%'
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

	if ( ! empty( $leads ) ) {
		foreach ( $leads as $lead ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$deleted = $wpdb->delete( $table, [ 'id' => (int) $lead->id ], [ '%d' ] );
			if ( $deleted ) {
				$items_removed++;
			}
		}

		if ( $items_removed > 0 ) {
			wp_cache_delete( 'authyo_leads_all', 'authyo_cf7' );
			$messages[] = sprintf(
				/* translators: %d: number of lead records deleted */
				__( 'Deleted %d Authyo CF7 lead record(s) associated with this email address.', 'authyo-otp-for-contact-form-7' ),
				$items_removed
			);
		}
	}

	return [
		'items_removed'  => $items_removed,
		'items_retained' => 0,
		'messages'       => $messages,
		'done'           => true,
	];
}

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_script('wp-api-fetch');

    wp_register_style('authyo-cf7-frontend', AUTHYO_CF7_URL . 'assets/css/frontend.css', [], AUTHYO_CF7_VERSION);
    wp_register_script('authyo-cf7-frontend', AUTHYO_CF7_URL . 'assets/js/frontend.js', ['wp-api-fetch'], AUTHYO_CF7_VERSION, false);

    wp_enqueue_style('authyo-cf7-frontend');
    wp_enqueue_script('authyo-cf7-frontend');
    wp_enqueue_script('authyo-cf7-voice-validation', AUTHYO_CF7_URL . 'assets/js/voice-validation.js', ['jquery', 'authyo-cf7-frontend'], AUTHYO_CF7_VERSION, true);
    wp_enqueue_style('dashicons');

    $settings = function_exists('authyo_cf7_get_settings') ? authyo_cf7_get_settings() : [];

    // Conditionally load libphonenumber + phone-validation wrapper (only when enabled)
    if (!empty($settings['advanced_phone_validation'])) {
        wp_register_script(
            'authyo-libphonenumber',
            AUTHYO_CF7_URL . 'assets/js/libphonenumber.js',
            [],
            AUTHYO_CF7_VERSION,
            true
        );
        wp_register_script(
            'authyo-phone-validation',
            AUTHYO_CF7_URL . 'assets/js/phone-validation.js',
            ['authyo-libphonenumber'],
            AUTHYO_CF7_VERSION,
            true
        );
        wp_enqueue_script('authyo-libphonenumber');
        wp_enqueue_script('authyo-phone-validation');
    }
    $all_countries = authyo_cf7_get_country_list();

    // Countries loaded from API/cache

    // Ensure we have countries
    if (empty($all_countries) || !is_array($all_countries)) {
        $all_countries = []; // Ensure it's an array
    }

    // Filter countries based on admin configuration
    $countries = $all_countries;
    $country_config = $settings['country_config'] ?? ['display_mode' => 'all', 'selected_countries' => [], 'single_country' => ''];
    $display_mode = $country_config['display_mode'] ?? 'all';

    if ($display_mode === 'selected' && !empty($country_config['selected_countries'])) {
        // Filter to only selected countries
        $selected_codes = $country_config['selected_countries'];

        // Prepare filtering inputs

        $filtered_countries = [];
        foreach ($all_countries as $country) {
            // Check ALL possible field names for country code - be very thorough
            $possible_codes = [];
            $possible_codes[] = $country['code'] ?? '';
            $possible_codes[] = $country['countryCode'] ?? '';
            $possible_codes[] = $country['countryIso'] ?? '';
            $possible_codes[] = $country['iso'] ?? '';
            $possible_codes[] = $country['iso2'] ?? '';
            $possible_codes[] = $country['iso3'] ?? '';
            $possible_codes[] = $country['alpha2'] ?? '';
            $possible_codes[] = $country['alpha3'] ?? '';

            // Remove empty values
            $possible_codes = array_filter($possible_codes, function ($c) {
                return !empty($c);
            });

            // Check if any of the possible codes match any selected code
            $matches = false;
            foreach ($selected_codes as $sel_code) {
                $sel_code_upper = strtoupper(trim($sel_code));
                $sel_code_lower = strtolower(trim($sel_code));

                foreach ($possible_codes as $code) {
                    $code_trimmed = trim($code);
                    $code_upper = strtoupper($code_trimmed);
                    $code_lower = strtolower($code_trimmed);

                    // Try exact match
                    if ($code_trimmed === $sel_code || $code_upper === $sel_code_upper || $code_lower === $sel_code_lower) {
                        $matches = true;
                        break 2; // Break out of both loops
                    }

                    // Try without leading/trailing spaces
                    if (trim($code_upper) === $sel_code_upper || trim($code_lower) === $sel_code_lower) {
                        $matches = true;
                        break 2;
                    }
                }
            }

            if ($matches) {
                $filtered_countries[] = $country;
            }
        }

        $countries = $filtered_countries;

        // Results are now in $countries

        // Fallback: If no countries matched, use all countries to prevent empty dropdown
        if (empty($countries) && !empty($selected_codes)) {
            $countries = $all_countries; // Fallback to all countries
        }
    }
    // If 'all', use all countries (no filtering needed)

    // Normalize country data structure for frontend JavaScript
    $normalized_countries = [];
    foreach ($countries as $country) {
        // Extract and normalize field names - try all possible variations
        $name = $country['name'] ?? $country['countryName'] ?? '';
        $code = $country['code'] ?? $country['countryCode'] ?? $country['countryIso'] ?? $country['iso'] ?? $country['iso2'] ?? $country['alpha2'] ?? '';
        $iso = $country['iso'] ?? $country['countryIso'] ?? $country['iso2'] ?? $country['alpha2'] ?? $country['code'] ?? '';
        $dial_code = $country['dial_code'] ?? $country['dialCode'] ?? $country['phoneCode'] ?? $country['phone_code'] ?? '';

        // Skip if essential data is missing - but be lenient
        if (empty($name)) {
            // Try to get name from other possible fields
            $name = $country['countryName'] ?? $country['country_name'] ?? $country['label'] ?? '';
            if (empty($name)) {
                continue; // Skip if we really can't find a name
            }
        }

        // Ensure we have at least a code or iso - be lenient
        if (empty($code) && empty($iso)) {
            // Try to extract from other fields
            $code = $country['id'] ?? $country['country_id'] ?? '';
            if (empty($code) && empty($iso)) {
                continue; // Skip if we really can't find a code
            }
        }

        // Use code as fallback for iso if iso is empty
        if (empty($iso)) {
            $iso = $code;
        }

        // Normalize to frontend-expected structure
        // Frontend uses: countryCode for dial code (phone prefix), countryIso for ISO code (flag display)
        $normalized_countries[] = [
            'name' => $name,
            'countryCode' => !empty($dial_code) ? $dial_code : (!empty($code) ? $code : $iso), // Dial code for phone prefix
            'countryIso' => $iso, // ISO code for flag display
            'code' => $code, // Keep original code for reference
            'dial_code' => $dial_code, // Keep dial code for reference
        ];
    }

    // Normalized countries prepared

    // Ready to localize countries to frontend

    // CRITICAL: If normalized_countries is empty but we have countries, there's a normalization issue
    // In this case, create a basic normalized structure from the original countries
    if (empty($normalized_countries) && !empty($countries)) {
        foreach ($countries as $country) {
            // Create minimal structure - just get whatever fields exist
            $normalized_countries[] = [
                'name' => $country['name'] ?? $country['countryName'] ?? 'Unknown',
                'countryCode' => $country['dial_code'] ?? $country['dialCode'] ?? $country['phoneCode'] ?? $country['code'] ?? $country['countryCode'] ?? '',
                'countryIso' => $country['iso'] ?? $country['countryIso'] ?? $country['code'] ?? '',
                'code' => $country['code'] ?? $country['countryCode'] ?? $country['countryIso'] ?? '',
                'dial_code' => $country['dial_code'] ?? $country['dialCode'] ?? $country['phoneCode'] ?? '',
            ];
        }
    }

    // ULTIMATE FALLBACK: If still empty, use all_countries to ensure dropdown works
    if (empty($normalized_countries) && !empty($all_countries)) {
        foreach ($all_countries as $country) {
            $normalized_countries[] = [
                'name' => $country['name'] ?? $country['countryName'] ?? 'Unknown',
                'countryCode' => $country['dial_code'] ?? $country['dialCode'] ?? $country['phoneCode'] ?? $country['code'] ?? $country['countryCode'] ?? '',
                'countryIso' => $country['iso'] ?? $country['countryIso'] ?? $country['code'] ?? '',
                'code' => $country['code'] ?? $country['countryCode'] ?? $country['countryIso'] ?? '',
                'dial_code' => $country['dial_code'] ?? $country['dialCode'] ?? $country['phoneCode'] ?? '',
            ];
        }
    }

    // Prepare redirect URLs for each form
    $redirect_urls = [];
    if (isset($settings['forms']) && is_array($settings['forms'])) {
        foreach ($settings['forms'] as $form_id => $form_cfg) {
            if (!empty($form_cfg['redirect_url'])) {
                $redirect_urls[$form_id] = esc_url_raw($form_cfg['redirect_url']);
            }
        }
    }

    wp_localize_script('authyo-cf7-frontend', 'AUTHYO_CF7', [
        'version' => AUTHYO_CF7_VERSION,
        'ajax_url' => admin_url('admin-ajax.php'),
        'rest' => [
            // IMPORTANT: provide generic /wp-json/ here; JS will append namespace correctly.
            'root' => esc_url_raw(rest_url()),
            'nonce' => wp_create_nonce('wp_rest'),
        ],
        'config' => [
            'otp_length' => (int) ($settings['defaults']['otp_length'] ?? 6),
            'resend_cooldown' => (int) ($settings['defaults']['resend_cooldown'] ?? 30),
            'expiry_minutes' => (int) ($settings['defaults']['expiry_minutes'] ?? 5),
            'primary_phone_method' => sanitize_text_field($settings['defaults']['primary_phone_method'] ?? 'sms'),
            'fallback_timer' => (int) ($settings['defaults']['fallback_timer'] ?? 30),
            'allow_visitor_method_choice' => !empty($settings['defaults']['allow_visitor_method_choice']) ? 1 : 0,
            'country_display_mode' => sanitize_text_field($display_mode),
            'advanced_phone_validation' => (int) ($settings['advanced_phone_validation'] ?? 0),
        ],
        'countries' => $normalized_countries,
        'redirect_urls' => $redirect_urls,
        'i18n' => [
            'sent' => __('OTP sent. Please check and enter the code.', 'authyo-otp-for-contact-form-7'),
            'verified' => __('Verified! You can submit the form now.', 'authyo-otp-for-contact-form-7'),
            'invalid' => __('Invalid or expired OTP. Please try again.', 'authyo-otp-for-contact-form-7'),
            'rate_limited' => __('Too many attempts. Please wait and try again.', 'authyo-otp-for-contact-form-7'),
            'sending' => __('Sending...', 'authyo-otp-for-contact-form-7'),
            'verifying' => __('Verifying...', 'authyo-otp-for-contact-form-7'),
            'email_sent' => __('OTP sent to email.', 'authyo-otp-for-contact-form-7'),
            'phone_sent' => __('OTP sent to phone.', 'authyo-otp-for-contact-form-7'),
            'email_verified' => __('Email verified ✔', 'authyo-otp-for-contact-form-7'),
            'phone_verified' => __('Phone verified ✔', 'authyo-otp-for-contact-form-7'),
            'fallback_prompt' => __("Didn't receive OTP? Try another method:", 'authyo-otp-for-contact-form-7'),
            'method_choice_prompt' => __('Choose your preferred OTP delivery method:', 'authyo-otp-for-contact-form-7'),
            'phone_valid' => __('Valid mobile number', 'authyo-otp-for-contact-form-7'),
            'phone_invalid_format' => __('Invalid phone number format.', 'authyo-otp-for-contact-form-7'),
            'phone_invalid_country' => __('Invalid number for the selected country.', 'authyo-otp-for-contact-form-7'),
            'phone_mismatch_country' => __('This number does not match the selected country.', 'authyo-otp-for-contact-form-7'),
            'phone_landline_warning' => __('This appears to be a landline number. OTP delivery may not work.', 'authyo-otp-for-contact-form-7'),
            'phone_too_many_digits' => __('Too many digits for this country.', 'authyo-otp-for-contact-form-7'),
            /* translators: %d: expected number of digits for the phone number */
            'phone_enter_digits' => __('Enter %d digit mobile number', 'authyo-otp-for-contact-form-7'),
        ],
    ]);
});

add_action('admin_enqueue_scripts', function ($hook) {
    if (strpos($hook, 'authyo-cf7') === false && strpos($hook, 'cf7-authyo') === false)
        return;

    wp_enqueue_style('authyo-cf7-admin', AUTHYO_CF7_URL . 'assets/css/admin.css', [], AUTHYO_CF7_VERSION);
    wp_enqueue_script('authyo-cf7-admin', AUTHYO_CF7_URL . 'assets/js/admin.js', ['wp-api-fetch'], AUTHYO_CF7_VERSION, true);

    $all_countries = function_exists('authyo_cf7_get_country_list') ? authyo_cf7_get_country_list() : [];
    $countries_json = [];
    if (!empty($all_countries) && is_array($all_countries)) {
        foreach ($all_countries as $country) {
            $code = $country['code'] ?? $country['countryIso'] ?? $country['countryCode'] ?? $country['iso'] ?? '';
            $name = $country['name'] ?? $country['countryName'] ?? 'Unknown';
            $dial = $country['dial_code'] ?? $country['dialCode'] ?? $country['phoneCode'] ?? $country['phone_code'] ?? '';

            if ($code && $name !== 'Unknown') {
                $countries_json[] = [
                    'code' => $code,
                    'name' => $name,
                    'dial_code' => $dial
                ];
            }
        }
    }

    wp_localize_script('authyo-cf7-admin', 'AUTHYO_CF7_ADMIN', [
        'rest' => [
            'root' => esc_url_raw(rest_url('authyo-cf7/v1/')),
            'nonce' => wp_create_nonce('wp_rest'),
        ],
        'settings_tracking_url' => esc_url_raw(rest_url('authyo-cf7/v1/settings-save-tracking')),
        'ajax_url' => admin_url('admin-ajax.php'),
        'countries' => $countries_json,
    ]);
});

add_filter('pre_update_option_authyo_cf7_settings', function ($value, $old) {
    if (isset($value['client_id']))
        $value['client_id'] = CF7_Authyo_Security::encrypt(trim(wp_unslash($value['client_id'])));
    if (isset($value['client_secret']))
        $value['client_secret'] = CF7_Authyo_Security::encrypt(trim(wp_unslash($value['client_secret'])));
    if (isset($value['app_id']))
        $value['app_id'] = CF7_Authyo_Security::encrypt(trim(wp_unslash($value['app_id'])));
    return $value;
}, 10, 2);

// Note: Settings save tracking hook is now registered in CF7_Authyo_Deactivation class constructor
// This ensures the class is loaded before the hook is registered

add_filter('pre_update_option_cf7_authyo_settings', function ($value, $old) {
    update_option('authyo_cf7_settings', $value);
    return $value;
}, 10, 2);

register_activation_hook(__FILE__, function () {
    // Set flag to show email subscription popup after activation
    // This will be checked on next admin page load
    set_transient('authyo_cf7_show_email_subscription', true, DAY_IN_SECONDS);

    // Reset guided tour so it auto-starts for new activations
    if (class_exists('CF7_Authyo_Tour')) {
        CF7_Authyo_Tour::on_activation();
    } else {
        delete_option('authyo_cf7_tour_completed');
        set_transient('authyo_cf7_show_tour', 1, DAY_IN_SECONDS);
    }
});

register_uninstall_hook(__FILE__, 'authyo_cf7_uninstall');
if (!function_exists('authyo_cf7_uninstall')) {
    function authyo_cf7_uninstall()
    {
        if (function_exists('cf7_authyo_uninstall')) {
            cf7_authyo_uninstall();
        }
    }
}