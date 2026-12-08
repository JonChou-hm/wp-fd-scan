<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * @package           TraceSignals
 * @subpackage        Admin
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 */
class Tracesig_Admin {

	/**
	 * Initialize the class and set its properties.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'tracesig_add_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'tracesig_register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'tracesig_enqueue_styles' ) );
		add_action( 'update_option_tracesig_pixel_data', array( $this, 'tracesig_sync_data_to_gate' ), 10, 3 );
	}

	/**
	 * Register the stylesheets for the admin area.
	 */
	public function tracesig_enqueue_styles() {
		$screen = get_current_screen();
		if ( 'toplevel_page_tracesignals-settings' === $screen->id ) {
			wp_enqueue_style( 'tracesig-admin-styles', TRACESIG_PLUGIN_URL . 'admin/admin-styles.css', array(), TRACESIG_VERSION, 'all' );
		}
	}

	/**
	 * Add the admin menu.
	 */
	public function tracesig_add_admin_menu() {
		// Custom base64 encoded SVG for "TS" logo
		$svg_icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><text x="50%" y="50%" font-family="-apple-system, BlinkMacSystemFont, Arial, sans-serif" font-weight="900" font-size="12" fill="black" text-anchor="middle" dominant-baseline="central" letter-spacing="-1">TS</text></svg>' );

		add_menu_page(
			__( 'Conversion Tracking Settings', 'tracesignals-conversion-tracking' ),
			__( 'TraceSignals', 'tracesignals-conversion-tracking' ),
			'manage_options',
			'tracesignals-settings',
			array( $this, 'tracesig_render_settings_page' ),
			$svg_icon,
			56
		);
	}

	/**
	 * Render the settings page.
	 */
	public function tracesig_render_settings_page() {
		$this->tracesig_render_template( 'pixelsettings/settings-page.php' );
	}

	/**
	 * Render a template file with arguments.
	 *
	 * @param string $template_name Template name relative to templates/ folder.
	 * @param array  $args          Arguments to pass to template.
	 */
	public function tracesig_render_template( $template_name, $args = array() ) {
		$template_path = TRACESIG_PLUGIN_DIR . 'templates/' . $template_name;
		if ( file_exists( $template_path ) ) {
			require $template_path;
		}
	}

	/**
	 * Register settings using Settings API.
	 */
	public function tracesig_register_settings() {
		register_setting(
			'tracesig_settings_group',
			'tracesig_pixel_data',
			array( $this, 'tracesig_sanitize_settings' )
		);

		$ga4_icon = '<img src="' . esc_url( TRACESIG_PLUGIN_URL . 'admin/images/google-analytics-icon.png' ) . '" style="width:20px;height:20px;vertical-align:middle;margin-right:8px;" alt="GA4" />';
		$gads_icon = '<img src="' . esc_url( TRACESIG_PLUGIN_URL . 'admin/images/google-ads-icon.png' ) . '" style="width:20px;height:20px;vertical-align:middle;margin-right:8px;" alt="Google Ads" />';
		$meta_icon = '<img src="' . esc_url( TRACESIG_PLUGIN_URL . 'admin/images/meta-icon.png' ) . '" style="width:20px;height:20px;vertical-align:middle;margin-right:8px;" alt="Meta" />';

		add_settings_section(
			'tracesig_tracking_section',
			'',
			array( $this, 'tracesig_ga4_section_callback' ),
			'tracesignals-settings'
		);

		add_settings_field(
			'ga4_measurement_id',
			$ga4_icon . __( 'Google Analytics Measurement Id', 'tracesignals-conversion-tracking' ),
			array( $this, 'tracesig_ga4_id_callback' ),
			'tracesignals-settings',
			'tracesig_tracking_section'
		);

		add_settings_field(
			'gads_remarketing_id',
			$gads_icon . __( 'Google Ads Remarketing Tag ID', 'tracesignals-conversion-tracking' ),
			array( $this, 'tracesig_gads_remarketing_id_callback' ),
			'tracesignals-settings',
			'tracesig_tracking_section'
		);

		add_settings_field(
			'gads_conversion_label',
			$gads_icon . __( 'Google Ads Conversion ID Label', 'tracesignals-conversion-tracking' ),
			array( $this, 'tracesig_gads_conversion_label_callback' ),
			'tracesignals-settings',
			'tracesig_tracking_section'
		);

		add_settings_field(
			'fb_pixel_id',
			$meta_icon . __( 'Facebook Meta Pixel ID', 'tracesignals-conversion-tracking' ),
			array( $this, 'tracesig_fb_pixel_id_callback' ),
			'tracesignals-settings',
			'tracesig_tracking_section'
		);

		add_settings_section(
			'tracesig_ai_section',
			__( 'AI Referral Tracking', 'tracesignals-conversion-tracking' ),
			array( $this, 'tracesig_ai_section_callback' ),
			'tracesignals-settings'
		);

		add_settings_field(
			'ai_enabled',
			__( 'Enable AI Tracking', 'tracesignals-conversion-tracking' ),
			array( $this, 'tracesig_ai_enabled_callback' ),
			'tracesignals-settings',
			'tracesig_ai_section'
		);

		add_settings_section(
			'tracesig_privacy_section',
			__( 'Privacy & GDPR', 'tracesignals-conversion-tracking' ),
			array( $this, 'tracesig_privacy_section_callback' ),
			'tracesignals-settings'
		);

		add_settings_field(
			'consent_mode',
			__( 'Enable Consent Mode v2', 'tracesignals-conversion-tracking' ),
			array( $this, 'tracesig_consent_mode_callback' ),
			'tracesignals-settings',
			'tracesig_privacy_section'
		);

	}

	/**
	 * Tracking section callback.
	 */
	public function tracesig_ga4_section_callback() {
		// Removed section description as requested.
	}

	/**
	 * AI tracking section callback.
	 */
	public function tracesig_ai_section_callback() {
		echo '<p>' . esc_html__( 'Automatically detect visitors arriving from AI assistants and fire a separate GA4 event for each platform (e.g. ai_referral_chatgpt, ai_referral_claude, ai_referral_gemini). Events appear in your GA4 reports with zero additional setup.', 'tracesignals-conversion-tracking' ) . '</p>';
	}

	/**
	 * Privacy section callback.
	 */
	public function tracesig_privacy_section_callback() {
		echo '<p>' . esc_html__( 'Ensure compliance with GDPR and other privacy laws by integrating with your cookie consent banner.', 'tracesignals-conversion-tracking' ) . '</p>';
	}

	/**
	 * GA4 ID field callback.
	 */
	public function tracesig_ga4_id_callback() {
		$this->tracesig_render_template( 'pixelsettings/field-text.php', array(
			'id'          => 'ga4_measurement_id',
			'value'       => Tracesig_Options::tracesig_get_ga4_id(),
			'placeholder' => '',
			'description' => __( 'Google Analytics Measurement Id (e.g., G-XXXXXXXXXX)', 'tracesignals-conversion-tracking' ),
		) );
	}

	/**
	 * GAds Remarketing ID field callback.
	 */
	public function tracesig_gads_remarketing_id_callback() {
		$this->tracesig_render_template( 'pixelsettings/field-text.php', array(
			'id'          => 'gads_remarketing_id',
			'value'       => Tracesig_Options::tracesig_get_gads_remarketing_id(),
			'placeholder' => '',
			'description' => __( 'Enter your Google Ads Remarketing tag ID (e.g., AW-123456789)', 'tracesignals-conversion-tracking' ),
		) );
	}

	/**
	 * GAds Conversion Label field callback.
	 */
	public function tracesig_gads_conversion_label_callback() {
		$this->tracesig_render_template( 'pixelsettings/field-text.php', array(
			'id'          => 'gads_conversion_label',
			'value'       => Tracesig_Options::tracesig_get_gads_conversion_label(),
			'placeholder' => '',
			'description' => __( 'Optional. Enter the full send_to Conversion ID Label for direct Google Ads conversion tracking (e.g., AW-123456789/AbCdEfGhIjKlMnOpQrSt)', 'tracesignals-conversion-tracking' ),
		) );
	}

	/**
	 * FB Pixel ID field callback.
	 */
	public function tracesig_fb_pixel_id_callback() {
		$this->tracesig_render_template( 'pixelsettings/field-text.php', array(
			'id'          => 'fb_pixel_id',
			'value'       => Tracesig_Options::tracesig_get_fb_pixel_id(),
			'placeholder' => '',
			'description' => __( 'Enter your Facebook Meta Pixel ID (e.g., XXXXXXXXXXXXXXX)', 'tracesignals-conversion-tracking' ),
		) );
	}

	/**
	 * AI Enabled field callback.
	 */
	public function tracesig_ai_enabled_callback() {
		$value = Tracesig_Options::tracesig_get_option( 'ai_enabled', 0 );
		?>
		<input type="checkbox" name="tracesig_pixel_data[ai_enabled]" value="1" <?php checked( 1, $value ); ?> />
		<span class="description"><?php esc_html_e( 'Enable detection and tracking of AI referral traffic.', 'tracesignals-conversion-tracking' ); ?></span>
		<?php
	}

	/**
	 * Consent Mode field callback.
	 */
	public function tracesig_consent_mode_callback() {
		$value = Tracesig_Options::tracesig_get_option( 'consent_mode', 0 );
		?>
		<input type="checkbox" name="tracesig_pixel_data[consent_mode]" value="1" <?php checked( 1, $value ); ?> />
		<span class="description"><?php esc_html_e( 'Enables Google Consent Mode v2. When enabled, tracking is set to "denied" by default until your cookie banner (e.g., Cookiebot, Complianz) sends the consent update signal.', 'tracesignals-conversion-tracking' ); ?></span>
		<?php
	}



	/**
	 * Sanitize settings.
	 *
	 * @param array $input The input data.
	 * @return array The sanitized data.
	 */
	public function tracesig_sanitize_settings( $input ) {
		$sanitized = array();

		// GA4 Measurement ID.
		$sanitized['ga4_measurement_id'] = ! empty( $input['ga4_measurement_id'] ) ? sanitize_text_field( $input['ga4_measurement_id'] ) : '';

		// Google Ads Remarketing ID.
		$sanitized['gads_remarketing_id'] = ! empty( $input['gads_remarketing_id'] ) ? sanitize_text_field( $input['gads_remarketing_id'] ) : '';

		// Google Ads Conversion Label.
		$sanitized['gads_conversion_label'] = ! empty( $input['gads_conversion_label'] ) ? sanitize_text_field( $input['gads_conversion_label'] ) : '';

		// FB Pixel ID.
		$sanitized['fb_pixel_id'] = ! empty( $input['fb_pixel_id'] ) ? sanitize_text_field( $input['fb_pixel_id'] ) : '';

		// AI Tracking.
		$sanitized['ai_enabled'] = ! empty( $input['ai_enabled'] ) ? 1 : 0;

		// Consent Mode.
		$sanitized['consent_mode'] = ! empty( $input['consent_mode'] ) ? 1 : 0;

		// Store activation metadata.
		$existing = get_option( 'tracesig_pixel_data', array() );
		$sanitized['active_domain'] = preg_replace( '/^www\./', '', wp_parse_url( home_url(), PHP_URL_HOST ) );
		$sanitized['install_date']  = isset( $existing['install_date'] ) ? $existing['install_date'] : current_time( 'mysql' );
		$sanitized['last_updated']  = current_time( 'mysql' );
		$sanitized['version']       = TRACESIG_VERSION;
		if ( ! empty( $existing['subscription_id'] ) ) {
			$sanitized['subscription_id'] = $existing['subscription_id'];
		}

		return $sanitized;
	}

	/**
	 * Sync settings to the central API when updated.
	 *
	 * @param mixed  $old_value The old option value.
	 * @param mixed  $value     The new option value.
	 * @param string $option    Option name.
	 */
	public function tracesig_sync_data_to_gate( $old_value, $value, $option ) {
		if ( empty( $value['subscription_id'] ) ) {
			return;
		}

		wp_remote_post( 'https://tracesignals-gate.vercel.app/api/update', array(
			'method'      => 'POST',
			'timeout'     => 15,
			'redirection' => 5,
			'httpversion' => '1.0',
			'blocking'    => false, // Do not block admin saving
			'sslverify'   => false, // Bypass Laragon local SSL errors
			'user-agent'  => 'TraceSignals/1.0 (' . preg_replace( '/^www\./', '', wp_parse_url( home_url(), PHP_URL_HOST ) ) . ')',
			'headers'     => array( 
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json'
			),
			'body'        => wp_json_encode( array(
				'domain'          => preg_replace( '/^www\./', '', wp_parse_url( home_url(), PHP_URL_HOST ) ),
				'subscription_id' => $value['subscription_id'],
				'updates'         => array(
					'plugin_data' => $value
				)
			) )
		) );
	}
}
