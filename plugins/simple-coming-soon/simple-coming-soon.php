<?php
/**
 * Plugin Name: Simple Coming Soon
 * Plugin URI: https://wordpress.org/plugins/simple-coming-soon/
 * Description: The ultimate free Coming Soon plugin. Features 'Auto-Launch' Countdown, 'Secret Client Access', 'Pro Action Button', and modern 'Glassmorphism' design.
 * Version: 1.4.9
 * Author: Ssebuwufu Moses
 * Author URI: https://x.com/EduTechCenter
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Text Domain: simple-coming-soon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Single source for the plugin version (asset cache-busting, admin badge).
define( 'SCS_VERSION', '1.4.9' );

// Helpers shared by the frontend display, the preview, the admin page and the admin bar.

// Tracks whether the Coming Soon page is being rendered on this request.
function simple_coming_soon_is_rendering( $set = null ) {
	static $rendering = false;
	if ( null !== $set ) {
		$rendering = (bool) $set;
	}
	return $rendering;
}

// CTA enabled flag, with first-run fallback to the legacy scs_action_mode option.
function simple_coming_soon_get_cta_enabled() {
	$cta_enabled_raw = get_option( 'scs_cta_enabled', '' );
	if ( '' === $cta_enabled_raw ) {
		// First run — migrate from legacy, default ON if no legacy either
		$legacy_mode = get_option( 'scs_action_mode', '' );
		return ( 'none' === $legacy_mode ) ? 0 : 1;
	}
	return absint( $cta_enabled_raw );
}

// Parses a stored target date ("YYYY-MM-DDTHH:MM", site-local time). Returns the parts, or false.
function simple_coming_soon_parse_date( $date ) {
	if ( ! is_string( $date ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?$/', trim( $date ), $m ) ) {
		return false;
	}
	if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[4] > 23 || (int) $m[5] > 59 || ( isset( $m[6] ) && (int) $m[6] > 59 ) ) {
		return false;
	}
	return $m;
}

// Target launch time as a real (UTC) Unix timestamp, interpreted in the site timezone. False if unset or invalid.
function simple_coming_soon_get_target_timestamp() {
	$m = simple_coming_soon_parse_date( get_option( 'scs_timer_date' ) );
	if ( ! $m ) {
		return false;
	}
	$seconds = isset( $m[6] ) ? (int) $m[6] : 0;

	$tz_string = get_option( 'timezone_string' );
	if ( ! empty( $tz_string ) ) {
		try {
			$dt = new DateTime( sprintf( '%s-%s-%s %s:%s:%02d', $m[1], $m[2], $m[3], $m[4], $m[5], $seconds ), new DateTimeZone( $tz_string ) );
			return $dt->getTimestamp();
		} catch ( Exception $e ) {
			// Fall through to the manual UTC offset.
		}
	}

	$local = gmmktime( (int) $m[4], (int) $m[5], $seconds, (int) $m[2], (int) $m[3], (int) $m[1] );
	return $local - (int) round( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
}

// True when the countdown has ended and Auto-Launch is on (the site is live without changing scs_status).
function simple_coming_soon_is_auto_launched() {
	if ( ! get_option( 'scs_timer_enabled' ) || ! get_option( 'scs_auto_launch' ) ) {
		return false;
	}
	$target = simple_coming_soon_get_target_timestamp();
	return false !== $target && time() > $target;
}

// 'off', 'launched' (Auto-Launch reached) or 'on'.
function simple_coming_soon_get_state() {
	if ( ! get_option( 'scs_status', '1' ) ) {
		return 'off';
	}
	return simple_coming_soon_is_auto_launched() ? 'launched' : 'on';
}

// Admin-only, nonce-protected URL that renders the Coming Soon page exactly as visitors see it.
function simple_coming_soon_preview_url() {
	return wp_nonce_url( add_query_arg( 'scs_preview', '1', home_url( '/' ) ), 'scs_preview' );
}

// Escapes a URL for use inside CSS url('...') in a <style> block (no HTML entities there, so no esc_attr).
// esc_url_raw() already removes "<", ">", braces and double quotes and encodes spaces; quotes, parentheses and backslashes are percent-encoded here.
function simple_coming_soon_css_url( $url ) {
	return str_replace(
		array( "'", '"', '(', ')', '\\', ' ' ),
		array( '%27', '%22', '%28', '%29', '%5C', '%20' ),
		esc_url_raw( $url )
	);
}

// 1. Enqueue CSS & Google Font — only while the Coming Soon page itself is rendering.
function simple_coming_soon_enqueue_styles() {
	if ( ! simple_coming_soon_is_rendering() ) {
		return;
	}

	wp_enqueue_style(
		'simple-coming-soon-style',
		plugin_dir_url( __FILE__ ) . 'style.css',
		array(),
		SCS_VERSION,
		'all'
	);

	$font_url = simple_coming_soon_get_font();
	wp_enqueue_style( 'scs-google-fonts', $font_url['url'], array(), SCS_VERSION );
}
add_action( 'wp_enqueue_scripts', 'simple_coming_soon_enqueue_styles' );

// Google Font URL and CSS declaration for the selected font.
function simple_coming_soon_get_font() {
	switch ( get_option( 'scs_font_family', 'inter' ) ) {
		case 'poppins':
			return array(
				'url' => 'https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap',
				'css' => 'font-family: "Poppins", sans-serif;',
			);
		case 'merriweather':
			return array(
				'url' => 'https://fonts.googleapis.com/css2?family=Merriweather:wght@300;700&display=swap',
				'css' => 'font-family: "Merriweather", serif;',
			);
		case 'playfair':
			return array(
				'url' => 'https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700&display=swap',
				'css' => 'font-family: "Playfair Display", serif;',
			);
		case 'space_mono':
			return array(
				'url' => 'https://fonts.googleapis.com/css2?family=Space+Mono:wght@400;700&display=swap',
				'css' => 'font-family: "Space Mono", monospace;',
			);
		default: // Inter
			return array(
				'url' => 'https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap',
				'css' => 'font-family: "Inter", sans-serif;',
			);
	}
}

// 2. Load Admin Scripts
function simple_coming_soon_admin_scripts( $hook ) {
	if ( 'settings_page_simple-coming-soon' !== $hook ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_style( 'simple-coming-soon-admin', plugin_dir_url( __FILE__ ) . 'admin.css', array(), SCS_VERSION );
	wp_enqueue_script( 'simple-coming-soon-admin', plugin_dir_url( __FILE__ ) . 'admin.js', array( 'wp-color-picker' ), SCS_VERSION, true );
	wp_localize_script(
		'simple-coming-soon-admin',
		'scsAdmin',
		array(
			'on'          => __( 'ON', 'simple-coming-soon' ),
			'off'         => __( 'OFF', 'simple-coming-soon' ),
			'btnPreview'  => __( 'Button Preview', 'simple-coming-soon' ),
			'chooseLogo'  => __( 'Choose Logo', 'simple-coming-soon' ),
			'chooseBg'    => __( 'Choose Background Image', 'simple-coming-soon' ),
			'useImage'    => __( 'Use Image', 'simple-coming-soon' ),
		)
	);

	// Flags JS support in <head> so tabs/conditional fields only collapse when JS can expand them again.
	wp_register_script( 'simple-coming-soon-admin-js-flag', false, array(), SCS_VERSION, false );
	wp_enqueue_script( 'simple-coming-soon-admin-js-flag' );
	wp_add_inline_script( 'simple-coming-soon-admin-js-flag', "document.documentElement.className += ' scs-js';" );
}
add_action( 'admin_enqueue_scripts', 'simple_coming_soon_admin_scripts' );

// 3. Register Menu
function simple_coming_soon_menu() {
	add_options_page(
		__( 'Coming Soon Settings', 'simple-coming-soon' ),
		__( 'Coming Soon', 'simple-coming-soon' ),
		'manage_options',
		'simple-coming-soon',
		'simple_coming_soon_page_html'
	);
}
add_action( 'admin_menu', 'simple_coming_soon_menu' );

// 4. Register Settings
function simple_coming_soon_settings_init() {
	// Status
	register_setting( 'simple_coming_soon_options', 'scs_status', array( 'sanitize_callback' => 'absint' ) );

	// SEO
	register_setting( 'simple_coming_soon_options', 'scs_seo_title', array( 'sanitize_callback' => 'sanitize_text_field' ) );
	register_setting( 'simple_coming_soon_options', 'scs_seo_description', array( 'sanitize_callback' => 'sanitize_textarea_field' ) );

	// Scripts (Analytics)
	register_setting( 'simple_coming_soon_options', 'scs_header_scripts', array( 'sanitize_callback' => 'simple_coming_soon_sanitize_scripts' ) );

	// General
	register_setting( 'simple_coming_soon_options', 'scs_headline', array( 'sanitize_callback' => 'sanitize_text_field' ) );
	register_setting( 'simple_coming_soon_options', 'scs_message', array( 'sanitize_callback' => 'sanitize_textarea_field' ) ); // Output is plain text (esc_html + nl2br).
	register_setting( 'simple_coming_soon_options', 'scs_logo', array( 'sanitize_callback' => 'esc_url_raw' ) );

	// Social
	register_setting( 'simple_coming_soon_options', 'scs_facebook', array( 'sanitize_callback' => 'esc_url_raw' ) );
	register_setting( 'simple_coming_soon_options', 'scs_twitter', array( 'sanitize_callback' => 'esc_url_raw' ) );
	register_setting( 'simple_coming_soon_options', 'scs_instagram', array( 'sanitize_callback' => 'esc_url_raw' ) );
	register_setting( 'simple_coming_soon_options', 'scs_tiktok', array( 'sanitize_callback' => 'esc_url_raw' ) );
	register_setting( 'simple_coming_soon_options', 'scs_youtube', array( 'sanitize_callback' => 'esc_url_raw' ) );
	register_setting( 'simple_coming_soon_options', 'scs_linkedin', array( 'sanitize_callback' => 'esc_url_raw' ) );

	// Design
	register_setting( 'simple_coming_soon_options', 'scs_bg_image', array( 'sanitize_callback' => 'esc_url_raw' ) );
	register_setting( 'simple_coming_soon_options', 'scs_bg_color', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
	register_setting( 'simple_coming_soon_options', 'scs_heading_color', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
	register_setting( 'simple_coming_soon_options', 'scs_text_color', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
	register_setting( 'simple_coming_soon_options', 'scs_font_family', array( 'sanitize_callback' => 'sanitize_text_field' ) );

	// Numbers
	register_setting( 'simple_coming_soon_options', 'scs_card_opacity', array( 'sanitize_callback' => 'absint' ) );
	register_setting( 'simple_coming_soon_options', 'scs_card_blur', array( 'sanitize_callback' => 'absint' ) );
	register_setting( 'simple_coming_soon_options', 'scs_border_radius', array( 'sanitize_callback' => 'absint' ) );
	register_setting( 'simple_coming_soon_options', 'scs_logo_width', array( 'sanitize_callback' => 'absint' ) );

	// Secret Access
	register_setting( 'simple_coming_soon_options', 'scs_bypass_secret', array( 'sanitize_callback' => 'sanitize_text_field' ) );

	// Countdown Timer
	register_setting( 'simple_coming_soon_options', 'scs_timer_enabled', array( 'sanitize_callback' => 'absint' ) );
	register_setting( 'simple_coming_soon_options', 'scs_timer_date', array( 'sanitize_callback' => 'simple_coming_soon_sanitize_date' ) );
	register_setting( 'simple_coming_soon_options', 'scs_auto_launch', array( 'sanitize_callback' => 'absint' ) );
	register_setting( 'simple_coming_soon_options', 'scs_timer_digit_color', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
	register_setting( 'simple_coming_soon_options', 'scs_timer_label_color', array( 'sanitize_callback' => 'sanitize_hex_color' ) );

	// Action Button
	register_setting( 'simple_coming_soon_options', 'scs_btn_text', array( 'sanitize_callback' => 'sanitize_text_field' ) );
	register_setting( 'simple_coming_soon_options', 'scs_btn_url', array( 'sanitize_callback' => 'esc_url_raw' ) );
	register_setting( 'simple_coming_soon_options', 'scs_btn_color', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
	register_setting( 'simple_coming_soon_options', 'scs_btn_text_color', array( 'sanitize_callback' => 'sanitize_hex_color' ) );

	// Action Button (Advanced)
	register_setting( 'simple_coming_soon_options', 'scs_btn_hover_bg', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
	register_setting( 'simple_coming_soon_options', 'scs_btn_hover_text', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
	register_setting( 'simple_coming_soon_options', 'scs_btn_border_width', array( 'sanitize_callback' => 'absint' ) );
	register_setting( 'simple_coming_soon_options', 'scs_btn_border_color', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
	register_setting( 'simple_coming_soon_options', 'scs_btn_radius', array( 'sanitize_callback' => 'absint' ) );
	register_setting( 'simple_coming_soon_options', 'scs_btn_padding_v', array( 'sanitize_callback' => 'absint' ) );
	register_setting( 'simple_coming_soon_options', 'scs_btn_padding_h', array( 'sanitize_callback' => 'absint' ) );
	register_setting( 'simple_coming_soon_options', 'scs_btn_shadow_style', array( 'sanitize_callback' => 'sanitize_text_field' ) );

	// Background Modes
	register_setting( 'simple_coming_soon_options', 'scs_bg_mode', array( 'sanitize_callback' => 'sanitize_text_field' ) );
	register_setting( 'simple_coming_soon_options', 'scs_bg_gradient_from', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
	register_setting( 'simple_coming_soon_options', 'scs_bg_gradient_to', array( 'sanitize_callback' => 'sanitize_hex_color' ) );
	register_setting( 'simple_coming_soon_options', 'scs_bg_gradient_angle', array( 'sanitize_callback' => 'absint' ) );
	register_setting( 'simple_coming_soon_options', 'scs_bg_video_url', array( 'sanitize_callback' => 'esc_url_raw' ) );

	// Progress Bar
	register_setting( 'simple_coming_soon_options', 'scs_progress_enabled', array( 'sanitize_callback' => 'absint' ) );
	register_setting( 'simple_coming_soon_options', 'scs_progress_value', array( 'sanitize_callback' => 'absint' ) );
	register_setting( 'simple_coming_soon_options', 'scs_progress_label', array( 'sanitize_callback' => 'sanitize_text_field' ) );

	// CTA enabled flag
	register_setting( 'simple_coming_soon_options', 'scs_cta_enabled', array( 'sanitize_callback' => 'absint' ) );
}
add_action( 'admin_init', 'simple_coming_soon_settings_init' );

// Target date: keep only a valid "YYYY-MM-DDTHH:MM" value (as sent by the datetime-local field).
function simple_coming_soon_sanitize_date( $input ) {
	$input = sanitize_text_field( $input );
	return simple_coming_soon_parse_date( $input ) ? $input : '';
}

// Custom Sanitization for Scripts
function simple_coming_soon_sanitize_scripts( $input ) {
	if ( current_user_can( 'unfiltered_html' ) ) {
		return $input;
	}
	return wp_kses_post( $input );
}


// 5. Settings Page HTML
function simple_coming_soon_page_html() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$status         = get_option( 'scs_status', '1' );
	$header_scripts = get_option( 'scs_header_scripts' );
	$seo_title      = get_option( 'scs_seo_title' );
	$seo_desc       = get_option( 'scs_seo_description' );
	$logo_url       = get_option( 'scs_logo' );
	$bg_image       = get_option( 'scs_bg_image' );
	$bypass_secret  = get_option( 'scs_bypass_secret' );
	$card_opacity   = get_option( 'scs_card_opacity', '100' );
	$card_blur      = get_option( 'scs_card_blur', '0' );
	$border_radius  = get_option( 'scs_border_radius', '12' );
	$font_family    = get_option( 'scs_font_family', 'inter' );
	$logo_width     = get_option( 'scs_logo_width', '150' );
	$timer_enabled  = get_option( 'scs_timer_enabled' );
	$timer_date     = get_option( 'scs_timer_date' );
	$auto_launch    = get_option( 'scs_auto_launch' );

	$heading_color     = get_option( 'scs_heading_color', '#2c3e50' );
	$text_color        = get_option( 'scs_text_color', '#5d6778' );
	$timer_digit_color = get_option( 'scs_timer_digit_color', '#2c3e50' );
	$timer_label_color = get_option( 'scs_timer_label_color', '#5d6778' );

	$btn_text       = get_option( 'scs_btn_text' );
	$btn_url        = get_option( 'scs_btn_url' );
	$btn_color      = get_option( 'scs_btn_color', '#0073aa' );
	$btn_text_color = get_option( 'scs_btn_text_color', '#ffffff' );
	$btn_hover_bg     = get_option( 'scs_btn_hover_bg', '#005177' );
	$btn_hover_text   = get_option( 'scs_btn_hover_text', '#ffffff' );
	$btn_border_width = get_option( 'scs_btn_border_width', '0' );
	$btn_border_color = get_option( 'scs_btn_border_color', '#0073aa' );
	$btn_radius       = get_option( 'scs_btn_radius', '50' );
	$btn_padding_v    = get_option( 'scs_btn_padding_v', '12' );
	$btn_padding_h    = get_option( 'scs_btn_padding_h', '25' );
	$btn_shadow_style = get_option( 'scs_btn_shadow_style', 'soft' );

	// Background Modes
	$bg_mode           = get_option( 'scs_bg_mode', 'color' );
	$bg_gradient_from  = get_option( 'scs_bg_gradient_from', '#667eea' );
	$bg_gradient_to    = get_option( 'scs_bg_gradient_to', '#764ba2' );
	$bg_gradient_angle = get_option( 'scs_bg_gradient_angle', '135' );
	$bg_video_url      = get_option( 'scs_bg_video_url' );

	// Progress Bar
	$progress_enabled = get_option( 'scs_progress_enabled' );
	$progress_value   = get_option( 'scs_progress_value', '50' );
	$progress_label   = get_option( 'scs_progress_label', 'Launch Progress' );

	$cta_enabled = simple_coming_soon_get_cta_enabled();
	$site_state  = simple_coming_soon_get_state();

	// Conditional-field initial state (the scs-cond-hidden class only hides anything once JS is running).
	$bg_modes_hidden = function ( $modes ) use ( $bg_mode ) {
		$known = array( 'color', 'gradient', 'mesh', 'image', 'video' );
		$mode  = in_array( $bg_mode, $known, true ) ? $bg_mode : 'color';
		return in_array( $mode, $modes, true ) ? '' : ' scs-cond-hidden';
	};

	?>
	<div class="wrap scs-admin-wrap">

		<div class="scs-page-header">
			<div class="scs-page-title">
				<h1>Simple Coming Soon</h1>
				<span class="scs-version-badge">v<?php echo esc_html( SCS_VERSION ); ?></span>
			</div>
			<div class="scs-page-actions">
				<span class="scs-preview-note" id="scs-preview-note" hidden><?php esc_html_e( 'Preview shows saved settings.', 'simple-coming-soon' ); ?></span>
				<a href="<?php echo esc_url( simple_coming_soon_preview_url() ); ?>" target="_blank" rel="noopener" class="button">
					<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
					<?php esc_html_e( 'Preview Coming Soon Page', 'simple-coming-soon' ); ?>
				</a>
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener" class="button">
					<span class="dashicons dashicons-external" aria-hidden="true"></span>
					<?php esc_html_e( 'View Site', 'simple-coming-soon' ); ?>
				</a>
			</div>
		</div>
		<hr class="wp-header-end">

		<?php // WordPress core prints the "Settings saved." notice for Settings pages, below .wp-header-end. ?>

		<form action="options.php" method="post" id="scs-settings-form">
			<?php
			settings_fields( 'simple_coming_soon_options' );
			do_settings_sections( 'simple_coming_soon_options' );
			?>

			<!-- Status Card -->
			<div class="scs-status-card">
				<div class="scs-status-card-inner">
					<div class="scs-status-info">
						<span class="scs-status-dot <?php echo 'on' === $site_state ? 'active' : 'inactive'; ?>"></span>
						<div>
							<?php if ( 'launched' === $site_state ) : ?>
							<strong><?php esc_html_e( 'Coming Soon &mdash; Auto-Launched', 'simple-coming-soon' ); ?></strong>
							<p><?php esc_html_e( 'The countdown has ended and Auto-Launch is on, so your site is live. Moving the target date into the future will show the Coming Soon page again.', 'simple-coming-soon' ); ?></p>
							<?php else : ?>
							<strong><?php echo $status ? esc_html__( 'Coming Soon &mdash; Active', 'simple-coming-soon' ) : esc_html__( 'Coming Soon &mdash; Inactive', 'simple-coming-soon' ); ?></strong>
							<p><?php echo $status ? esc_html__( 'Your site is in coming soon mode.', 'simple-coming-soon' ) : esc_html__( 'Your site is live.', 'simple-coming-soon' ); ?></p>
							<?php endif; ?>
						</div>
					</div>
					<label class="scs-toggle">
						<input type="checkbox" name="scs_status" value="1" <?php checked( 1, $status ); ?>>
						<span class="scs-toggle-slider"></span>
						<span class="scs-toggle-label" aria-hidden="true"><?php echo $status ? esc_html__( 'ON', 'simple-coming-soon' ) : esc_html__( 'OFF', 'simple-coming-soon' ); ?></span>
						<span class="screen-reader-text"><?php esc_html_e( 'Coming Soon mode', 'simple-coming-soon' ); ?></span>
					</label>
				</div>
			</div>

			<!-- Tab Navigation -->
			<div class="scs-tabs-nav">
				<a href="#tab-general" class="scs-tab-link">
					<span class="dashicons dashicons-edit"></span> <?php esc_html_e( 'Content', 'simple-coming-soon' ); ?>
				</a>
				<a href="#tab-design" class="scs-tab-link">
					<span class="dashicons dashicons-admin-appearance"></span> <?php esc_html_e( 'Design', 'simple-coming-soon' ); ?>
				</a>
				<a href="#tab-elements" class="scs-tab-link">
					<span class="dashicons dashicons-clock"></span> <?php esc_html_e( 'Elements', 'simple-coming-soon' ); ?>
				</a>
				<a href="#tab-advanced" class="scs-tab-link">
					<span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'Advanced', 'simple-coming-soon' ); ?>
				</a>
			</div>

			<!-- ── Content Tab ──────────────────────────────── -->
			<div id="tab-general" class="scs-tab-panel">

				<div class="scs-card">
					<div class="scs-card-header">
						<span class="dashicons dashicons-format-image"></span>
						<h2><?php esc_html_e( 'Content', 'simple-coming-soon' ); ?></h2>
					</div>
					<div class="scs-card-body">

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="upload_logo_button"><?php esc_html_e( 'Logo', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Displayed above the heading.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<input type="hidden" name="scs_logo" id="scs_logo" value="<?php echo esc_attr( $logo_url ); ?>" />
								<div id="scs-logo-preview-wrapper" class="scs-media-preview-wrap" <?php echo empty( $logo_url ) ? 'style="display:none;"' : ''; ?>>
									<img id="scs-logo-preview" src="<?php echo esc_url( $logo_url ); ?>" alt="" />
								</div>
								<div class="scs-media-actions">
									<input type="button" class="button" value="<?php esc_attr_e( 'Upload Logo', 'simple-coming-soon' ); ?>" id="upload_logo_button" />
									<input type="button" class="button" value="<?php esc_attr_e( 'Remove Logo', 'simple-coming-soon' ); ?>" id="remove_logo_button" />
								</div>
							</div>
						</div>

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_logo_width"><?php esc_html_e( 'Logo Width', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Maximum display width.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<div class="scs-range-wrap">
									<input type="range" name="scs_logo_width" id="scs_logo_width" min="50" max="500" step="10" value="<?php echo esc_attr( $logo_width ); ?>" oninput="this.nextElementSibling.textContent=this.value">
									<span class="scs-range-value"><?php echo esc_html( $logo_width ); ?></span>
									<span class="scs-range-unit">px</span>
								</div>
							</div>
						</div>

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_headline"><?php esc_html_e( 'Headline', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Main heading on the coming soon page.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<input type="text" id="scs_headline" name="scs_headline" value="<?php echo esc_attr( get_option( 'scs_headline', 'Coming Soon' ) ); ?>" class="regular-text" />
							</div>
						</div>

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_message"><?php esc_html_e( 'Body Text', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Descriptive text shown below the heading.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<?php // Decode entities saved by versions <= 1.4.8 (wp_kses_post stored "&" as "&amp;") so the field shows what visitors see. ?>
								<textarea id="scs_message" name="scs_message" rows="4" class="large-text"><?php echo esc_textarea( wp_specialchars_decode( get_option( 'scs_message', 'We are working on something awesome! Please come back later.' ), ENT_QUOTES ) ); ?></textarea>
							</div>
						</div>

					</div>
				</div>

				<div class="scs-card">
					<div class="scs-card-header">
						<span class="dashicons dashicons-share"></span>
						<h2><?php esc_html_e( 'Social Links', 'simple-coming-soon' ); ?></h2>
					</div>
					<div class="scs-card-body">
						<p class="scs-card-desc"><?php esc_html_e( 'Add links to your social profiles.', 'simple-coming-soon' ); ?></p>
						<?php
						$socials = array(
							'scs_facebook'  => array( 'Facebook',    'https://facebook.com/yourpage' ),
							'scs_twitter'   => array( 'X (Twitter)', 'https://x.com/yourhandle' ),
							'scs_instagram' => array( 'Instagram',   'https://instagram.com/yourhandle' ),
							'scs_tiktok'    => array( 'TikTok',      'https://tiktok.com/@yourhandle' ),
							'scs_youtube'   => array( 'YouTube',     'https://youtube.com/yourchannel' ),
							'scs_linkedin'  => array( 'LinkedIn',    'https://linkedin.com/in/yourprofile' ),
						);
						foreach ( $socials as $key => $info ) :
						?>
						<div class="scs-field">
							<div class="scs-field-label">
								<label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $info[0] ); ?></label>
							</div>
							<div class="scs-field-control">
								<input type="url" id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( get_option( $key ) ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $info[1] ); ?>" />
							</div>
						</div>
						<?php endforeach; ?>
					</div>
				</div>


			</div>

			<!-- ── Design Tab ───────────────────────────────── -->
			<div id="tab-design" class="scs-tab-panel">

				<div class="scs-card">
					<div class="scs-card-header">
						<span class="dashicons dashicons-admin-customizer"></span>
						<h2><?php esc_html_e( 'Design Presets', 'simple-coming-soon' ); ?></h2>
					</div>
					<div class="scs-card-body">
						<p class="scs-card-desc"><?php esc_html_e( 'Apply a complete visual style in one click.', 'simple-coming-soon' ); ?></p>
						<div class="scs-preset-grid">
							<button type="button" class="scs-preset-btn" data-preset="minimal" title="<?php esc_attr_e( 'Clean light theme, dark typography', 'simple-coming-soon' ); ?>">
								<span class="scs-preset-swatch" style="background:#f8fafc;border:1px solid #e2e8f0;"></span>
								<span class="scs-preset-name"><?php esc_html_e( 'Minimal', 'simple-coming-soon' ); ?></span>
							</button>
							<button type="button" class="scs-preset-btn" data-preset="saas" title="<?php esc_attr_e( 'Dark gradient, glassmorphism card, indigo accents', 'simple-coming-soon' ); ?>">
								<span class="scs-preset-swatch" style="background:linear-gradient(135deg,#0f172a,#1e1b4b);"></span>
								<span class="scs-preset-name"><?php esc_html_e( 'SaaS Dark', 'simple-coming-soon' ); ?></span>
							</button>
							<button type="button" class="scs-preset-btn" data-preset="launch" title="<?php esc_attr_e( 'Dark zinc with amber button', 'simple-coming-soon' ); ?>">
								<span class="scs-preset-swatch" style="background:linear-gradient(135deg,#18181b,#27272a);"></span>
								<span class="scs-preset-name"><?php esc_html_e( 'Product Launch', 'simple-coming-soon' ); ?></span>
							</button>
							<button type="button" class="scs-preset-btn" data-preset="agency" title="<?php esc_attr_e( 'Light, editorial, serif font', 'simple-coming-soon' ); ?>">
								<span class="scs-preset-swatch" style="background:#f9fafb;border:1px solid #e5e7eb;"></span>
								<span class="scs-preset-name"><?php esc_html_e( 'Agency', 'simple-coming-soon' ); ?></span>
							</button>
							<button type="button" class="scs-preset-btn" data-preset="event" title="<?php esc_attr_e( 'Deep purple gradient, countdown-ready', 'simple-coming-soon' ); ?>">
								<span class="scs-preset-swatch" style="background:linear-gradient(135deg,#0c0a1e,#2e1065);"></span>
								<span class="scs-preset-name"><?php esc_html_e( 'Event', 'simple-coming-soon' ); ?></span>
							</button>
						</div>
					</div>
				</div>

				<div class="scs-card">
					<div class="scs-card-header">
						<span class="dashicons dashicons-art"></span>
						<h2><?php esc_html_e( 'Background', 'simple-coming-soon' ); ?></h2>
					</div>
					<div class="scs-card-body">
						<p class="scs-card-desc"><?php esc_html_e( 'Set the page background style and colors.', 'simple-coming-soon' ); ?></p>

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_bg_mode"><?php esc_html_e( 'Mode', 'simple-coming-soon' ); ?></label>
							</div>
							<div class="scs-field-control">
								<select id="scs_bg_mode" name="scs_bg_mode">
									<option value="color"    <?php selected( $bg_mode, 'color' ); ?>><?php esc_html_e( 'Solid Color', 'simple-coming-soon' ); ?></option>
									<option value="gradient" <?php selected( $bg_mode, 'gradient' ); ?>><?php esc_html_e( 'Gradient', 'simple-coming-soon' ); ?></option>
									<option value="mesh"     <?php selected( $bg_mode, 'mesh' ); ?>><?php esc_html_e( 'Animated Mesh', 'simple-coming-soon' ); ?></option>
									<option value="image"    <?php selected( $bg_mode, 'image' ); ?>><?php esc_html_e( 'Image', 'simple-coming-soon' ); ?></option>
									<option value="video"    <?php selected( $bg_mode, 'video' ); ?>><?php esc_html_e( 'Video', 'simple-coming-soon' ); ?></option>
								</select>
							</div>
						</div>

						<div class="scs-field<?php echo esc_attr( $bg_modes_hidden( array( 'color', 'mesh', 'image' ) ) ); ?>" data-scs-modes="color mesh image">
							<div class="scs-field-label">
								<label for="scs_bg_color"><?php esc_html_e( 'Background Color', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Solid Color: the page color. Animated Mesh: blended with the gradient colors. Image: shown while the image loads.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<input type="text" id="scs_bg_color" name="scs_bg_color" value="<?php echo esc_attr( get_option( 'scs_bg_color', '#f5f7fa' ) ); ?>" class="scs-color-field" />
							</div>
						</div>

						<div id="scs-bg-gradient-fields" class="scs-field<?php echo esc_attr( $bg_modes_hidden( array( 'gradient', 'mesh', 'video' ) ) ); ?>" data-scs-modes="gradient mesh video">
							<div class="scs-field-label">
								<label for="scs_bg_gradient_from">
									<span data-scs-modes="gradient mesh" class="<?php echo esc_attr( trim( $bg_modes_hidden( array( 'gradient', 'mesh' ) ) ) ); ?>"><?php esc_html_e( 'Gradient Colors', 'simple-coming-soon' ); ?></span>
									<span data-scs-modes="video" class="<?php echo esc_attr( trim( $bg_modes_hidden( array( 'video' ) ) ) ); ?>"><?php esc_html_e( 'Fallback Color', 'simple-coming-soon' ); ?></span>
								</label>
								<span class="scs-desc<?php echo esc_attr( $bg_modes_hidden( array( 'video' ) ) ); ?>" data-scs-modes="video"><?php esc_html_e( 'Shown while the video loads, on screens 768px wide or narrower (where the video is hidden), and for visitors who prefer reduced motion.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<div class="scs-color-pair">
									<div class="scs-color-pair-item">
										<label for="scs_bg_gradient_from">
											<span data-scs-modes="gradient mesh" class="<?php echo esc_attr( trim( $bg_modes_hidden( array( 'gradient', 'mesh' ) ) ) ); ?>"><?php esc_html_e( 'From', 'simple-coming-soon' ); ?></span>
											<span data-scs-modes="video" class="<?php echo esc_attr( trim( $bg_modes_hidden( array( 'video' ) ) ) ); ?>"><?php esc_html_e( 'Color', 'simple-coming-soon' ); ?></span>
										</label>
										<input type="text" id="scs_bg_gradient_from" name="scs_bg_gradient_from" value="<?php echo esc_attr( $bg_gradient_from ); ?>" class="scs-color-field" />
									</div>
									<div class="scs-color-pair-item<?php echo esc_attr( $bg_modes_hidden( array( 'gradient', 'mesh' ) ) ); ?>" data-scs-modes="gradient mesh">
										<label for="scs_bg_gradient_to"><?php esc_html_e( 'To', 'simple-coming-soon' ); ?></label>
										<input type="text" id="scs_bg_gradient_to" name="scs_bg_gradient_to" value="<?php echo esc_attr( $bg_gradient_to ); ?>" class="scs-color-field" />
									</div>
								</div>
							</div>
						</div>

						<div class="scs-field<?php echo esc_attr( $bg_modes_hidden( array( 'gradient' ) ) ); ?>" id="scs-gradient-angle-field" data-scs-modes="gradient">
							<div class="scs-field-label">
								<label for="scs_bg_gradient_angle"><?php esc_html_e( 'Angle', 'simple-coming-soon' ); ?></label>
							</div>
							<div class="scs-field-control">
								<div class="scs-range-wrap">
									<input type="range" id="scs_bg_gradient_angle" name="scs_bg_gradient_angle" min="0" max="360" step="5" value="<?php echo esc_attr( $bg_gradient_angle ); ?>" oninput="this.nextElementSibling.textContent=this.value">
									<span class="scs-range-value"><?php echo esc_html( $bg_gradient_angle ); ?></span>
									<span class="scs-range-unit">°</span>
								</div>
							</div>
						</div>

						<div class="scs-field<?php echo esc_attr( $bg_modes_hidden( array( 'color', 'image', 'video' ) ) ); ?>" data-scs-modes="color image video">
							<div class="scs-field-label">
								<label for="upload_bg_button"><?php esc_html_e( 'Background Image', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Image: the page background. Solid Color: shown over the color. Video: shown on small screens and before the video loads.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<input type="hidden" name="scs_bg_image" id="scs_bg_image" value="<?php echo esc_attr( $bg_image ); ?>" />
								<div id="scs-bg-preview-wrapper" class="scs-media-preview-wrap" <?php echo empty( $bg_image ) ? 'style="display:none;"' : ''; ?>>
									<img id="scs-bg-preview" src="<?php echo esc_url( $bg_image ); ?>" alt="" />
								</div>
								<div class="scs-media-actions">
									<input type="button" class="button" value="<?php esc_attr_e( 'Upload Image', 'simple-coming-soon' ); ?>" id="upload_bg_button" />
									<input type="button" class="button" value="<?php esc_attr_e( 'Remove Image', 'simple-coming-soon' ); ?>" id="remove_bg_button" />
								</div>
							</div>
						</div>

						<div id="scs-bg-video-fields" class="scs-field<?php echo esc_attr( $bg_modes_hidden( array( 'video' ) ) ); ?>" data-scs-modes="video">
							<div class="scs-field-label">
								<label for="scs_bg_video_url"><?php esc_html_e( 'Video URL', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Direct link to an MP4 file.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<input type="url" id="scs_bg_video_url" name="scs_bg_video_url" value="<?php echo esc_attr( $bg_video_url ); ?>" class="regular-text" placeholder="https://example.com/video.mp4" />
								<p style="margin-top:8px;font-size:12px;color:var(--scs-gray-500);"><?php esc_html_e( 'Plays muted on screens wider than 768px. Smaller screens show the fallback color and background image instead.', 'simple-coming-soon' ); ?></p>
							</div>
						</div>

					</div>
				</div>

				<div class="scs-card">
					<div class="scs-card-header">
						<span class="dashicons dashicons-admin-appearance"></span>
						<h2><?php esc_html_e( 'Typography & Style', 'simple-coming-soon' ); ?></h2>
					</div>
					<div class="scs-card-body">

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_font_family"><?php esc_html_e( 'Font', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Applied to all text on the coming soon page.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<select id="scs_font_family" name="scs_font_family">
									<option value="inter"        <?php selected( $font_family, 'inter' ); ?>><?php esc_html_e( 'Inter', 'simple-coming-soon' ); ?></option>
									<option value="poppins"      <?php selected( $font_family, 'poppins' ); ?>><?php esc_html_e( 'Poppins', 'simple-coming-soon' ); ?></option>
									<option value="merriweather" <?php selected( $font_family, 'merriweather' ); ?>><?php esc_html_e( 'Merriweather', 'simple-coming-soon' ); ?></option>
									<option value="playfair"     <?php selected( $font_family, 'playfair' ); ?>><?php esc_html_e( 'Playfair Display', 'simple-coming-soon' ); ?></option>
									<option value="space_mono"   <?php selected( $font_family, 'space_mono' ); ?>><?php esc_html_e( 'Space Mono', 'simple-coming-soon' ); ?></option>
								</select>
							</div>
						</div>

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_heading_color"><?php esc_html_e( 'Heading Color', 'simple-coming-soon' ); ?></label>
							</div>
							<div class="scs-field-control">
								<input type="text" id="scs_heading_color" name="scs_heading_color" value="<?php echo esc_attr( $heading_color ); ?>" class="scs-color-field" />
							</div>
						</div>

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_text_color"><?php esc_html_e( 'Body Text Color', 'simple-coming-soon' ); ?></label>
							</div>
							<div class="scs-field-control">
								<input type="text" id="scs_text_color" name="scs_text_color" value="<?php echo esc_attr( $text_color ); ?>" class="scs-color-field" />
							</div>
						</div>

					</div>
				</div>

				<div class="scs-card">
					<div class="scs-card-header">
						<span class="dashicons dashicons-image-filter"></span>
						<h2><?php esc_html_e( 'Glassmorphism Card', 'simple-coming-soon' ); ?></h2>
					</div>
					<div class="scs-card-body">
						<p class="scs-card-desc"><?php esc_html_e( 'Fine-tune the frosted glass card appearance.', 'simple-coming-soon' ); ?></p>

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_card_opacity"><?php esc_html_e( 'Card Opacity', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( '0% = transparent, 100% = solid white.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<div class="scs-range-wrap">
									<input type="range" id="scs_card_opacity" name="scs_card_opacity" min="0" max="100" step="1" value="<?php echo esc_attr( $card_opacity ); ?>" oninput="this.nextElementSibling.textContent=this.value">
									<span class="scs-range-value"><?php echo esc_html( $card_opacity ); ?></span>
									<span class="scs-range-unit">%</span>
								</div>
							</div>
						</div>

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_card_blur"><?php esc_html_e( 'Blur Radius', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Backdrop blur intensity.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<div class="scs-range-wrap">
									<input type="range" id="scs_card_blur" name="scs_card_blur" min="0" max="20" step="1" value="<?php echo esc_attr( $card_blur ); ?>" oninput="this.nextElementSibling.textContent=this.value">
									<span class="scs-range-value"><?php echo esc_html( $card_blur ); ?></span>
									<span class="scs-range-unit">px</span>
								</div>
							</div>
						</div>

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_border_radius"><?php esc_html_e( 'Corner Radius', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Rounded corner size of the card.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<div class="scs-range-wrap">
									<input type="range" id="scs_border_radius" name="scs_border_radius" min="0" max="50" step="1" value="<?php echo esc_attr( $border_radius ); ?>" oninput="this.nextElementSibling.textContent=this.value">
									<span class="scs-range-value"><?php echo esc_html( $border_radius ); ?></span>
									<span class="scs-range-unit">px</span>
								</div>
							</div>
						</div>

					</div>
				</div>

			</div>

			<!-- ── Elements Tab ─────────────────────────────── -->
			<div id="tab-elements" class="scs-tab-panel">

				<div class="scs-card">
					<div class="scs-card-header">
						<span class="dashicons dashicons-chart-bar"></span>
						<h2><?php esc_html_e( 'Launch Progress', 'simple-coming-soon' ); ?></h2>
					</div>
					<div class="scs-card-body">
						<p class="scs-card-desc"><?php esc_html_e( 'Show visitors how close you are to launching.', 'simple-coming-soon' ); ?></p>

						<div class="scs-field">
							<div class="scs-field-label">
								<label><?php esc_html_e( 'Enable', 'simple-coming-soon' ); ?></label>
							</div>
							<div class="scs-field-control">
								<label class="scs-checkbox-row">
									<input type="checkbox" id="scs_progress_enabled" name="scs_progress_enabled" value="1" <?php checked( 1, $progress_enabled ); ?> />
									<?php esc_html_e( 'Show progress bar on coming soon page', 'simple-coming-soon' ); ?>
								</label>
							</div>
						</div>

						<div class="scs-field<?php echo $progress_enabled ? '' : ' scs-cond-hidden'; ?>" data-scs-requires="scs_progress_enabled">
							<div class="scs-field-label">
								<label for="scs_progress_label"><?php esc_html_e( 'Label', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Text shown above the progress bar.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<input type="text" id="scs_progress_label" name="scs_progress_label" value="<?php echo esc_attr( $progress_label ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Development Progress', 'simple-coming-soon' ); ?>" />
							</div>
						</div>

						<div class="scs-field<?php echo $progress_enabled ? '' : ' scs-cond-hidden'; ?>" data-scs-requires="scs_progress_enabled">
							<div class="scs-field-label">
								<label for="scs_progress_value"><?php esc_html_e( 'Progress', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'How far along the launch is.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<div class="scs-range-wrap">
									<input type="range" id="scs_progress_value" name="scs_progress_value" min="0" max="100" step="1" value="<?php echo esc_attr( $progress_value ); ?>" oninput="this.nextElementSibling.textContent=this.value">
									<span class="scs-range-value"><?php echo esc_html( $progress_value ); ?></span>
									<span class="scs-range-unit">%</span>
								</div>
								<div class="scs-progress-preview" aria-hidden="true">
									<div class="scs-progress-preview-fill" style="width:<?php echo esc_attr( $progress_value ); ?>%"></div>
								</div>
							</div>
						</div>

					</div>
				</div>

				<div class="scs-card scs-cta-card">
					<div class="scs-card-header accent-orange">
						<span class="dashicons dashicons-megaphone"></span>
						<h2><?php esc_html_e( 'Action Button', 'simple-coming-soon' ); ?></h2>
						<div class="scs-card-header-action">
							<label class="scs-toggle scs-toggle--inline">
								<input type="checkbox" id="scs_cta_enabled" name="scs_cta_enabled" value="1" <?php checked( 1, $cta_enabled ); ?> />
								<span class="scs-toggle-slider"></span>
								<span class="scs-toggle-label" aria-hidden="true"><?php echo $cta_enabled ? esc_html__( 'ON', 'simple-coming-soon' ) : esc_html__( 'OFF', 'simple-coming-soon' ); ?></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Show the action button', 'simple-coming-soon' ); ?></span>
							</label>
						</div>
					</div>
					<div class="scs-card-body">

						<!-- All CTA fields — shown when enabled -->
						<div id="scs-cta-fields" class="<?php echo $cta_enabled ? '' : 'scs-cond-hidden'; ?>" data-scs-requires="scs_cta_enabled">

							<!-- Live preview -->
							<div class="scs-btn-preview-wrap">
								<span class="scs-btn-preview-label"><?php esc_html_e( 'Live Preview', 'simple-coming-soon' ); ?></span>
								<div class="scs-btn-preview-stage">
									<a href="#" class="scs-btn-preview" id="scs-btn-preview" onclick="return false;" tabindex="-1" aria-hidden="true"
									   style="background:<?php echo esc_attr( $btn_color ); ?>;color:<?php echo esc_attr( $btn_text_color ); ?>;border-radius:<?php echo esc_attr( $btn_radius ); ?>px;padding:<?php echo esc_attr( $btn_padding_v ); ?>px <?php echo esc_attr( $btn_padding_h ); ?>px;border:<?php echo esc_attr( $btn_border_width ); ?>px solid <?php echo esc_attr( $btn_border_color ); ?>;">
										<?php echo ! empty( $btn_text ) ? esc_html( $btn_text ) : esc_html__( 'Button Preview', 'simple-coming-soon' ); ?>
									</a>
								</div>
							</div>

							<!-- Content -->
							<div class="scs-cta-section-title"><?php esc_html_e( 'Content', 'simple-coming-soon' ); ?></div>

							<div class="scs-cta-content-row">
								<div class="scs-cta-content-item">
									<label for="scs_btn_text"><?php esc_html_e( 'Button Text', 'simple-coming-soon' ); ?></label>
									<input type="text" id="scs_btn_text" name="scs_btn_text" value="<?php echo esc_attr( $btn_text ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Get Early Access', 'simple-coming-soon' ); ?>" />
								</div>
								<div class="scs-cta-content-item">
									<label for="scs_btn_url"><?php esc_html_e( 'Button URL', 'simple-coming-soon' ); ?></label>
									<input type="url" id="scs_btn_url" name="scs_btn_url" value="<?php echo esc_attr( $btn_url ); ?>" class="regular-text" placeholder="https://..." />
								</div>
							</div>
							<p class="scs-cta-hint"><?php esc_html_e( 'The button appears on the page only when both Button Text and Button URL are filled in.', 'simple-coming-soon' ); ?></p>

							<!-- Colors — tabbed Default / Hover -->
							<div class="scs-cta-section-title"><?php esc_html_e( 'Colors', 'simple-coming-soon' ); ?></div>

							<div class="scs-color-panel">
								<div class="scs-color-tabs">
									<button type="button" class="scs-color-tab scs-color-tab--active" data-target="scs-colors-default"><?php esc_html_e( 'Default', 'simple-coming-soon' ); ?></button>
									<button type="button" class="scs-color-tab" data-target="scs-colors-hover"><?php esc_html_e( 'Hover', 'simple-coming-soon' ); ?></button>
								</div>
								<div class="scs-color-tab-body" id="scs-colors-default">
									<div class="scs-color-swatches">
										<div class="scs-swatch-item">
											<span class="scs-swatch-label"><?php esc_html_e( 'Background', 'simple-coming-soon' ); ?></span>
											<input type="text" name="scs_btn_color" value="<?php echo esc_attr( $btn_color ); ?>" class="scs-color-field" />
										</div>
										<div class="scs-swatch-item">
											<span class="scs-swatch-label"><?php esc_html_e( 'Text', 'simple-coming-soon' ); ?></span>
											<input type="text" name="scs_btn_text_color" value="<?php echo esc_attr( $btn_text_color ); ?>" class="scs-color-field" />
										</div>
									</div>
								</div>
								<div class="scs-color-tab-body" id="scs-colors-hover" style="display:none;">
									<div class="scs-color-swatches">
										<div class="scs-swatch-item">
											<span class="scs-swatch-label"><?php esc_html_e( 'Background', 'simple-coming-soon' ); ?></span>
											<input type="text" name="scs_btn_hover_bg" value="<?php echo esc_attr( $btn_hover_bg ); ?>" class="scs-color-field" />
										</div>
										<div class="scs-swatch-item">
											<span class="scs-swatch-label"><?php esc_html_e( 'Text', 'simple-coming-soon' ); ?></span>
											<input type="text" name="scs_btn_hover_text" value="<?php echo esc_attr( $btn_hover_text ); ?>" class="scs-color-field" />
										</div>
									</div>
								</div>
							</div>

							<!-- Style — sliders + compact controls -->
							<div class="scs-cta-section-title"><?php esc_html_e( 'Style', 'simple-coming-soon' ); ?></div>

							<div class="scs-style-grid">

								<div class="scs-style-row">
									<span class="scs-style-label"><?php esc_html_e( 'Radius', 'simple-coming-soon' ); ?></span>
									<input type="range" class="scs-slider" id="scs_btn_radius_range" min="0" max="100" value="<?php echo esc_attr( $btn_radius ); ?>" />
									<input type="number" name="scs_btn_radius" id="scs_btn_radius" min="0" max="100" value="<?php echo esc_attr( $btn_radius ); ?>" class="scs-style-num" />
									<span class="scs-unit">px</span>
								</div>

								<div class="scs-style-row">
									<span class="scs-style-label"><?php esc_html_e( 'Pad V', 'simple-coming-soon' ); ?></span>
									<input type="range" class="scs-slider" id="scs_btn_padding_v_range" min="0" max="50" value="<?php echo esc_attr( $btn_padding_v ); ?>" />
									<input type="number" name="scs_btn_padding_v" id="scs_btn_padding_v_num" min="0" max="50" value="<?php echo esc_attr( $btn_padding_v ); ?>" class="scs-style-num" />
									<span class="scs-unit">px</span>
								</div>

								<div class="scs-style-row">
									<span class="scs-style-label"><?php esc_html_e( 'Pad H', 'simple-coming-soon' ); ?></span>
									<input type="range" class="scs-slider" id="scs_btn_padding_h_range" min="0" max="100" value="<?php echo esc_attr( $btn_padding_h ); ?>" />
									<input type="number" name="scs_btn_padding_h" id="scs_btn_padding_h_num" min="0" max="100" value="<?php echo esc_attr( $btn_padding_h ); ?>" class="scs-style-num" />
									<span class="scs-unit">px</span>
								</div>

								<div class="scs-style-row scs-style-row--inline">
									<div class="scs-style-inline-item">
										<span class="scs-style-label"><?php esc_html_e( 'Shadow', 'simple-coming-soon' ); ?></span>
										<select name="scs_btn_shadow_style" class="scs-select-sm">
											<option value="none"   <?php selected( $btn_shadow_style, 'none' ); ?>><?php esc_html_e( 'None', 'simple-coming-soon' ); ?></option>
											<option value="soft"   <?php selected( $btn_shadow_style, 'soft' ); ?>><?php esc_html_e( 'Soft', 'simple-coming-soon' ); ?></option>
											<option value="medium" <?php selected( $btn_shadow_style, 'medium' ); ?>><?php esc_html_e( 'Medium', 'simple-coming-soon' ); ?></option>
											<option value="hard"   <?php selected( $btn_shadow_style, 'hard' ); ?>><?php esc_html_e( 'Hard', 'simple-coming-soon' ); ?></option>
											<option value="deep"   <?php selected( $btn_shadow_style, 'deep' ); ?>><?php esc_html_e( 'Deep 3D', 'simple-coming-soon' ); ?></option>
										</select>
									</div>
									<div class="scs-style-inline-item">
										<span class="scs-style-label"><?php esc_html_e( 'Border', 'simple-coming-soon' ); ?></span>
										<div class="scs-style-border">
											<input type="number" name="scs_btn_border_width" min="0" max="10" value="<?php echo esc_attr( $btn_border_width ); ?>" class="scs-style-num" />
											<span class="scs-unit">px</span>
											<input type="text" name="scs_btn_border_color" value="<?php echo esc_attr( $btn_border_color ); ?>" class="scs-color-field scs-color-field--sm" />
										</div>
									</div>
								</div>

							</div>

						</div>

						<!-- Empty state when disabled -->
						<div id="scs-cta-empty" class="<?php echo $cta_enabled ? 'scs-cond-hidden' : ''; ?>" data-scs-requires-off="scs_cta_enabled">
							<div class="scs-cta-empty">
								<span class="dashicons dashicons-megaphone"></span>
								<p><?php esc_html_e( 'Enable CTA to configure your action button.', 'simple-coming-soon' ); ?></p>
							</div>
						</div>

					</div>
				</div>

				<div class="scs-card">
					<div class="scs-card-header accent-red">
						<span class="dashicons dashicons-hourglass"></span>
						<h2><?php esc_html_e( 'Countdown Timer', 'simple-coming-soon' ); ?></h2>
					</div>
					<div class="scs-card-body">

						<div class="scs-field">
							<div class="scs-field-label">
								<label><?php esc_html_e( 'Enable', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Show a live countdown on the page.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<label class="scs-checkbox-row">
									<input type="checkbox" id="scs_timer_enabled" name="scs_timer_enabled" value="1" <?php checked( 1, $timer_enabled ); ?> />
									<?php esc_html_e( 'Show countdown on coming soon page', 'simple-coming-soon' ); ?>
								</label>
							</div>
						</div>

						<div class="scs-field<?php echo $timer_enabled ? '' : ' scs-cond-hidden'; ?>" data-scs-requires="scs_timer_enabled">
							<div class="scs-field-label">
								<label for="scs_timer_date"><?php esc_html_e( 'Target Date & Time', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'When the countdown reaches zero.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<input type="datetime-local" id="scs_timer_date" name="scs_timer_date" value="<?php echo esc_attr( $timer_date ); ?>" class="regular-text" />
							</div>
						</div>

						<div class="scs-field<?php echo $timer_enabled ? '' : ' scs-cond-hidden'; ?>" data-scs-requires="scs_timer_enabled">
							<div class="scs-field-label">
								<label for="scs_auto_launch"><?php esc_html_e( 'Auto-Launch', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Reveal your site when timer expires.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<label class="scs-checkbox-row">
									<input type="checkbox" id="scs_auto_launch" name="scs_auto_launch" value="1" <?php checked( 1, $auto_launch ); ?> />
									<?php esc_html_e( 'Automatically go live when countdown ends', 'simple-coming-soon' ); ?>
								</label>
							</div>
						</div>

						<div class="scs-field<?php echo $timer_enabled ? '' : ' scs-cond-hidden'; ?>" data-scs-requires="scs_timer_enabled">
							<div class="scs-field-label">
								<label for="scs_timer_digit_color"><?php esc_html_e( 'Timer Colors', 'simple-coming-soon' ); ?></label>
							</div>
							<div class="scs-field-control">
								<div class="scs-color-pair">
									<div class="scs-color-pair-item">
										<label for="scs_timer_digit_color"><?php esc_html_e( 'Digits', 'simple-coming-soon' ); ?></label>
										<input type="text" id="scs_timer_digit_color" name="scs_timer_digit_color" value="<?php echo esc_attr( $timer_digit_color ); ?>" class="scs-color-field" />
									</div>
									<div class="scs-color-pair-item">
										<label for="scs_timer_label_color"><?php esc_html_e( 'Labels', 'simple-coming-soon' ); ?></label>
										<input type="text" id="scs_timer_label_color" name="scs_timer_label_color" value="<?php echo esc_attr( $timer_label_color ); ?>" class="scs-color-field" />
									</div>
								</div>
							</div>
						</div>

					</div>
				</div>

			</div>

			<!-- ── Advanced Tab ─────────────────────────────── -->
			<div id="tab-advanced" class="scs-tab-panel">

				<div class="scs-card">
					<div class="scs-card-header accent-green">
						<span class="dashicons dashicons-google"></span>
						<h2><?php esc_html_e( 'SEO', 'simple-coming-soon' ); ?></h2>
					</div>
					<div class="scs-card-body">
						<p class="scs-card-desc"><?php esc_html_e( 'Optimize how your page appears in search results.', 'simple-coming-soon' ); ?></p>

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_seo_title"><?php esc_html_e( 'Page Title', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Shown in browser tab and search results.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<input type="text" id="scs_seo_title" name="scs_seo_title" value="<?php echo esc_attr( $seo_title ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Coming Soon — My Site', 'simple-coming-soon' ); ?>" />
							</div>
						</div>

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_seo_description"><?php esc_html_e( 'Meta Description', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Short description for search engines.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<textarea id="scs_seo_description" name="scs_seo_description" rows="3" class="large-text"><?php echo esc_textarea( $seo_desc ); ?></textarea>
							</div>
						</div>

					</div>
				</div>

				<div class="scs-card">
					<div class="scs-card-header accent-purple">
						<span class="dashicons dashicons-analytics"></span>
						<h2><?php esc_html_e( 'Analytics & Custom Scripts', 'simple-coming-soon' ); ?></h2>
					</div>
					<div class="scs-card-body">
						<p class="scs-card-desc"><?php esc_html_e( 'Paste your analytics or tracking code. Added to the <head> of the Coming Soon page only (not to the True Visitor Preview).', 'simple-coming-soon' ); ?></p>

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_header_scripts"><?php esc_html_e( 'Header Scripts', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Paste Google Analytics, Facebook Pixel, or other tracking scripts.', 'simple-coming-soon' ); ?></span>
							</div>
							<div class="scs-field-control">
								<textarea id="scs_header_scripts" name="scs_header_scripts" rows="8" class="large-text code" placeholder="&lt;script&gt;...&lt;/script&gt;"><?php echo esc_textarea( $header_scripts ); ?></textarea>
							</div>
						</div>

					</div>
				</div>

				<div class="scs-card">
					<div class="scs-card-header accent-blue">
						<span class="dashicons dashicons-lock"></span>
						<h2><?php esc_html_e( 'Secret Access Link', 'simple-coming-soon' ); ?></h2>
					</div>
					<div class="scs-card-body">
						<p class="scs-card-desc"><?php esc_html_e( 'Share a private link so clients can preview the site while it\'s in coming soon mode.', 'simple-coming-soon' ); ?></p>

						<div class="scs-field">
							<div class="scs-field-label">
								<label for="scs_bypass_secret"><?php esc_html_e( 'Secret Key', 'simple-coming-soon' ); ?></label>
								<span class="scs-desc"><?php esc_html_e( 'Appended to your site URL, e.g.', 'simple-coming-soon' ); ?> <code>clientview</code></span>
							</div>
							<div class="scs-field-control">
								<input type="text" id="scs_bypass_secret" name="scs_bypass_secret" value="<?php echo esc_attr( $bypass_secret ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. clientview', 'simple-coming-soon' ); ?>" />
								<?php if ( ! empty( $bypass_secret ) ) : ?>
								<div class="scs-magic-link">
									<div class="scs-magic-link-label"><?php esc_html_e( 'Your Private Preview Link', 'simple-coming-soon' ); ?></div>
									<code><?php echo esc_url( add_query_arg( 'secret', rawurlencode( $bypass_secret ), home_url( '/' ) ) ); ?></code>
								</div>
								<?php endif; ?>
							</div>
						</div>

					</div>
				</div>

			</div>

			<!-- Sticky save bar -->
			<div class="scs-sticky-bar" id="scs-sticky-bar">
				<div class="scs-sticky-bar-inner">
					<span class="scs-save-status"><?php esc_html_e( 'Unsaved changes', 'simple-coming-soon' ); ?></span>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Changes', 'simple-coming-soon' ); ?></button>
				</div>
			</div>

			<p class="scs-submit-row">
				<input type="submit" class="button button-primary" value="<?php esc_attr_e( 'Save Changes', 'simple-coming-soon' ); ?>">
			</p>

		</form>
	</div>
	<?php
}

// 6. Display Coming Soon Page
function simple_coming_soon_basic_display() {

	// TRUE VISITOR PREVIEW: administrators only, nonce-protected and read-only (no cookie, no option change).
	// Works whether Coming Soon is on, off or auto-launched.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is verified below.
	if ( isset( $_GET['scs_preview'] ) && current_user_can( 'manage_options' ) ) {
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'scs_preview' ) ) {
			wp_die(
				esc_html__( 'This preview link has expired. Open the preview again from Settings &rarr; Coming Soon.', 'simple-coming-soon' ),
				esc_html__( 'Preview link expired', 'simple-coming-soon' ),
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}
		simple_coming_soon_render_page( true );
	}

	// CHECK 1: Is Plugin Enabled?
	$status = get_option( 'scs_status', '1' );
	if ( ! $status ) {
		return; // Stop here, show normal website
	}

	// --- 1. BYPASS LOGIC ---
	$bypass_secret = (string) get_option( 'scs_bypass_secret' );

	if ( '' !== $bypass_secret ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public magic link; it only sets a bypass cookie.
		if ( isset( $_GET['secret'] ) && is_string( $_GET['secret'] ) && hash_equals( $bypass_secret, sanitize_text_field( wp_unslash( $_GET['secret'] ) ) ) ) {
			setcookie(
				'scs_bypass_cookie',
				$bypass_secret,
				array(
					'expires'  => 0,
					'path'     => COOKIEPATH,
					'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
			wp_safe_redirect( home_url() );
			exit;
		}
		if ( isset( $_COOKIE['scs_bypass_cookie'] ) && is_string( $_COOKIE['scs_bypass_cookie'] ) && hash_equals( $bypass_secret, sanitize_text_field( wp_unslash( $_COOKIE['scs_bypass_cookie'] ) ) ) ) {
			header( 'Vary: Cookie' );
			nocache_headers();
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
			if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
			return;
		}
	}

	// --- 2. AUTO-LAUNCH LOGIC ---
	if ( simple_coming_soon_is_auto_launched() ) {
		return; // Launch site!
	}

	// --- 3. ADMINISTRATOR BYPASS ---
	if ( current_user_can( 'manage_options' ) ) {
		return;
	}

	simple_coming_soon_render_page( false );
}

// Removes logged-in body classes so the preview matches what a logged-out visitor gets.
function simple_coming_soon_preview_body_class( $classes ) {
	return array_values( array_diff( $classes, array( 'logged-in', 'admin-bar', 'no-customize-support', 'customize-support' ) ) );
}

// Renders the Coming Soon page (real visitors and True Visitor Preview share this) and exits.
function simple_coming_soon_render_page( $is_preview = false ) {

	$headline  = get_option( 'scs_headline', 'Coming Soon' );
	$message   = get_option( 'scs_message', 'We are working on something awesome! Please come back later.' );
	$logo      = get_option( 'scs_logo' );

	// Socials
	$facebook  = get_option( 'scs_facebook' );
	$twitter   = get_option( 'scs_twitter' );
	$instagram = get_option( 'scs_instagram' );
	$tiktok    = get_option( 'scs_tiktok' );
	$youtube   = get_option( 'scs_youtube' );
	$linkedin  = get_option( 'scs_linkedin' );

	$bg_image      = get_option( 'scs_bg_image' );
	$bg_color      = sanitize_hex_color( get_option( 'scs_bg_color', '#f5f7fa' ) );
	$heading_color = sanitize_hex_color( get_option( 'scs_heading_color', '#2c3e50' ) );
	$text_color    = sanitize_hex_color( get_option( 'scs_text_color', '#5d6778' ) );

	// SEO
	$seo_title     = get_option( 'scs_seo_title' );
	$seo_desc      = get_option( 'scs_seo_description' );
	$final_title   = ! empty( $seo_title ) ? $seo_title : $headline; // Fallback to headline

	// Scripts — never run during the preview, so admin views don't reach analytics.
	$header_scripts = $is_preview ? '' : get_option( 'scs_header_scripts' );

	// Timer
	$timer_enabled     = get_option( 'scs_timer_enabled' );
	$target_ts         = simple_coming_soon_get_target_timestamp();
	$timer_digit_color = sanitize_hex_color( get_option( 'scs_timer_digit_color', $heading_color ) );
	$timer_label_color = sanitize_hex_color( get_option( 'scs_timer_label_color', $text_color ) );

	// CTA Variables
	$btn_text = get_option( 'scs_btn_text' );
	$btn_url  = get_option( 'scs_btn_url' );

	// Advanced CTA Variables
	$btn_color      = sanitize_hex_color( get_option( 'scs_btn_color', '#0073aa' ) );
	$btn_text_color = sanitize_hex_color( get_option( 'scs_btn_text_color', '#ffffff' ) );
	$btn_hover_bg   = sanitize_hex_color( get_option( 'scs_btn_hover_bg', '#005177' ) );
	$btn_hover_text = sanitize_hex_color( get_option( 'scs_btn_hover_text', '#ffffff' ) );
	$btn_border_w   = get_option( 'scs_btn_border_width', '0' );
	$btn_border_c   = sanitize_hex_color( get_option( 'scs_btn_border_color', '#0073aa' ) );

	// STRICT SAFETY DEFAULTS
	$btn_radius = get_option( 'scs_btn_radius', '50' );
	if ( empty( $btn_radius ) ) { $btn_radius = '50'; }

	$btn_pad_v = get_option( 'scs_btn_padding_v', '12' );
	if ( empty( $btn_pad_v ) ) { $btn_pad_v = '12'; }

	$btn_pad_h = get_option( 'scs_btn_padding_h', '25' );
	if ( empty( $btn_pad_h ) ) { $btn_pad_h = '25'; }

	// SHADOW LOGIC
	$btn_shadow_style = get_option( 'scs_btn_shadow_style', 'soft' );

	$opacity    = get_option( 'scs_card_opacity', '100' );
	$blur       = intval( get_option( 'scs_card_blur', '0' ) );
	$radius     = get_option( 'scs_border_radius', '12' );
	$logo_width = get_option( 'scs_logo_width', '150' );
	$font       = simple_coming_soon_get_font();

	// Background Modes
	$bg_mode          = get_option( 'scs_bg_mode', 'color' );
	$bg_gradient_from = sanitize_hex_color( get_option( 'scs_bg_gradient_from', '#667eea' ) );
	$bg_gradient_to   = sanitize_hex_color( get_option( 'scs_bg_gradient_to', '#764ba2' ) );
	$bg_gradient_ang  = absint( get_option( 'scs_bg_gradient_angle', '135' ) );
	$bg_video_url     = get_option( 'scs_bg_video_url' );

	// Progress Bar
	$progress_enabled = get_option( 'scs_progress_enabled' );
	$progress_value   = min( 100, max( 0, absint( get_option( 'scs_progress_value', '50' ) ) ) );
	$progress_label   = get_option( 'scs_progress_label', 'Launch Progress' );

	$cta_enabled = simple_coming_soon_get_cta_enabled();

	$alpha   = intval( $opacity ) / 100;
	$card_bg = "rgba(255, 255, 255, {$alpha})";

	status_header( 503 );
	header( 'Retry-After: 3600' );

	// Force Cloudflare/Browsers to not cache the 503 page or the state
	nocache_headers();
	header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
	header( 'Pragma: no-cache' );
	header( 'Expires: Wed, 11 Jan 1984 05:00:00 GMT' );

	if ( $is_preview ) {
		header( 'X-Robots-Tag: noindex, nofollow' );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		add_filter( 'show_admin_bar', '__return_false' );
		add_filter( 'body_class', 'simple_coming_soon_preview_body_class' );
	}

	// This page prints its own <title>; stop classic themes adding a second one.
	remove_action( 'wp_head', '_wp_render_title_tag', 1 );

	// Lets simple_coming_soon_enqueue_styles() load style.css and the font for this page only.
	simple_coming_soon_is_rendering( true );

	?>
	<!DOCTYPE html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>">
		<meta name="viewport" content="width=device-width, initial-scale=1.0">
		<title><?php echo esc_html( $final_title ); ?></title>
		<?php if ( ! empty( $seo_desc ) ) : ?>
			<meta name="description" content="<?php echo esc_attr( $seo_desc ); ?>">
		<?php endif; ?>
		<?php wp_head(); ?>

		<?php
		if ( ! empty( $header_scripts ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Intended for Admin-entered analytics scripts.
			echo $header_scripts;
		}
		?>

		<style>
			<?php // Font declarations are fixed strings from simple_coming_soon_get_font(). ?>
			body { margin: 0; padding: 0; <?php echo $font['css']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> }
			.scs-wrapper {
				<?php if ( 'gradient' === $bg_mode ) : ?>
					background: linear-gradient(<?php echo absint( $bg_gradient_ang ); ?>deg, <?php echo esc_attr( $bg_gradient_from ); ?>, <?php echo esc_attr( $bg_gradient_to ); ?>);
				<?php elseif ( 'mesh' === $bg_mode ) : ?>
					background: linear-gradient(-45deg, <?php echo esc_attr( $bg_gradient_from ); ?>, <?php echo esc_attr( $bg_gradient_to ); ?>, <?php echo esc_attr( $bg_color ); ?>, <?php echo esc_attr( $bg_gradient_from ); ?>);
					background-size: 400% 400%;
					animation: scsMeshBg 10s ease infinite;
				<?php elseif ( 'image' === $bg_mode && ! empty( $bg_image ) ) : ?>
					background-color: <?php echo esc_attr( $bg_color ); ?>;
					background-image: url('<?php echo simple_coming_soon_css_url( $bg_image ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped for the CSS url() context. ?>');
					background-size: cover;
					background-position: center;
				<?php elseif ( 'video' === $bg_mode ) : ?>
					background-color: <?php echo esc_attr( ! empty( $bg_gradient_from ) ? $bg_gradient_from : '#111111' ); ?>;
					<?php if ( ! empty( $bg_image ) ) : ?>
						background-image: url('<?php echo simple_coming_soon_css_url( $bg_image ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped for the CSS url() context. ?>');
						background-size: cover;
						background-position: center;
					<?php endif; ?>
				<?php else : ?>
					background-color: <?php echo esc_attr( $bg_color ); ?>;
					<?php if ( ! empty( $bg_image ) ) : ?>
						background-image: url('<?php echo simple_coming_soon_css_url( $bg_image ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped for the CSS url() context. ?>');
						background-size: cover;
						background-position: center;
					<?php endif; ?>
				<?php endif; ?>
			}
			@keyframes scsMeshBg {
				0%   { background-position: 0%   50%; }
				50%  { background-position: 100% 50%; }
				100% { background-position: 0%   50%; }
			}
			@media (prefers-reduced-motion: reduce) {
				.scs-wrapper { animation: none; }
			}
			.scs-content {
				background-color: <?php echo esc_html( $card_bg ); ?> !important;
				border-radius: <?php echo intval( $radius ); ?>px !important;
				<?php if ( $blur > 0 ) : ?>
					backdrop-filter: blur(<?php echo intval( $blur ); ?>px);
					-webkit-backdrop-filter: blur(<?php echo intval( $blur ); ?>px);
				<?php endif; ?>
			}
			.scs-logo { max-width: min(<?php echo intval( $logo_width ); ?>px, 100%) !important; }
			.scs-content h1 { color: <?php echo esc_attr( $heading_color ); ?>; <?php echo $font['css']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> }
			.scs-content p { color: <?php echo esc_attr( $text_color ); ?>; <?php echo $font['css']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> }
			.scs-progress-label, .scs-progress-pct { color: <?php echo esc_attr( $text_color ); ?>; }

			.scs-time-box span { color: <?php echo esc_attr( $timer_digit_color ); ?> !important; }
			.scs-time-box small { color: <?php echo esc_attr( $timer_label_color ); ?> !important; }
			.scs-expired { color: <?php echo esc_attr( $heading_color ); ?>; }

			/* ADVANCED CTA BUTTON STYLES */
			.scs-btn {
				display: inline-block;
				margin-top: 20px;
				padding: <?php echo intval( $btn_pad_v ); ?>px <?php echo intval( $btn_pad_h ); ?>px;
				font-size: 1.1rem;
				font-weight: 600;
				text-decoration: none;

				/* Dynamic User Settings */
				border-radius: <?php echo intval( $btn_radius ); ?>px;
				background-color: <?php echo esc_attr( $btn_color ); ?>;
				color: <?php echo esc_attr( $btn_text_color ); ?>;
				border: <?php echo intval( $btn_border_w ); ?>px solid <?php echo esc_attr( $btn_border_c ); ?>;

				<?php if ( 'soft' === $btn_shadow_style ) : ?>
					box-shadow: 0 4px 6px rgba(0,0,0,0.1);
				<?php elseif ( 'medium' === $btn_shadow_style ) : ?>
					box-shadow: 0 6px 12px rgba(0,0,0,0.15);
				<?php elseif ( 'hard' === $btn_shadow_style ) : ?>
					box-shadow: 4px 4px 0px rgba(0,0,0,0.2);
				<?php elseif ( 'deep' === $btn_shadow_style ) : ?>
					box-shadow: 0 10px 25px rgba(0,0,0,0.2);
				<?php else : ?>
					box-shadow: none;
				<?php endif; ?>

				transition: all 0.2s ease-in-out;
			}
			.scs-btn:hover {
				background-color: <?php echo esc_attr( $btn_hover_bg ); ?>;
				color: <?php echo esc_attr( $btn_hover_text ); ?>;
				transform: translateY(-2px);
			}
		</style>
	</head>
	<body <?php body_class(); ?>>
		<div class="scs-wrapper<?php echo ( 'video' === $bg_mode && ! empty( $bg_video_url ) ) ? ' scs-has-video' : ''; ?>">

			<?php if ( 'video' === $bg_mode && ! empty( $bg_video_url ) ) : ?>
			<?php // The media query mirrors style.css (video hidden at <= 768px and for reduced motion), so those visitors don't download or decode it. ?>
			<video class="scs-bg-video" autoplay muted loop playsinline aria-hidden="true">
				<source src="<?php echo esc_url( $bg_video_url ); ?>" type="video/mp4" media="(min-width: 769px) and (prefers-reduced-motion: no-preference)">
			</video>
			<div class="scs-bg-video-overlay" aria-hidden="true"></div>
			<?php endif; ?>

			<div class="scs-content">
				<?php if ( ! empty( $logo ) ) : ?>
					<img class="scs-logo" src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
				<?php endif; ?>
				<h1><?php echo esc_html( $headline ); ?></h1>
				<p><?php echo nl2br( esc_html( $message ) ); ?></p>

				<span class="scs-divider" aria-hidden="true"></span>

				<?php if ( $progress_enabled ) : ?>
				<div class="scs-progress-wrap">
					<div class="scs-progress-header">
						<span class="scs-progress-label" id="scs-progress-label"><?php echo esc_html( $progress_label ); ?></span>
						<span class="scs-progress-pct"><?php echo absint( $progress_value ); ?>%</span>
					</div>
					<div class="scs-progress-track" role="progressbar" aria-labelledby="scs-progress-label" aria-valuenow="<?php echo absint( $progress_value ); ?>" aria-valuemin="0" aria-valuemax="100">
						<div class="scs-progress-fill" style="--scs-progress:<?php echo absint( $progress_value ); ?>%"></div>
					</div>
				</div>
				<?php endif; ?>

				<?php if ( $timer_enabled && false !== $target_ts ) : ?>
					<div id="scs-countdown" role="timer" aria-label="<?php esc_attr_e( 'Countdown Timer', 'simple-coming-soon' ); ?>" data-date="<?php echo esc_attr( get_option( 'scs_timer_date' ) ); ?>" data-target="<?php echo esc_attr( $target_ts * 1000 ); ?>" data-expired="<?php esc_attr_e( 'Launching Soon!', 'simple-coming-soon' ); ?>">
						<div class="scs-time-box" aria-hidden="true"><span id="scs-days">00</span><small><?php esc_html_e( 'Days', 'simple-coming-soon' ); ?></small></div>
						<div class="scs-time-box" aria-hidden="true"><span id="scs-hours">00</span><small><?php esc_html_e( 'Hours', 'simple-coming-soon' ); ?></small></div>
						<div class="scs-time-box" aria-hidden="true"><span id="scs-minutes">00</span><small><?php esc_html_e( 'Minutes', 'simple-coming-soon' ); ?></small></div>
						<div class="scs-time-box" aria-hidden="true"><span id="scs-seconds">00</span><small><?php esc_html_e( 'Seconds', 'simple-coming-soon' ); ?></small></div>
						<div class="scs-sr-only">
							<span id="scs-sr-days">0</span> <?php esc_html_e( 'Days,', 'simple-coming-soon' ); ?>
							<span id="scs-sr-hours">0</span> <?php esc_html_e( 'Hours Remaining', 'simple-coming-soon' ); ?>
						</div>
					</div>
					<script>
					(function() {
						var timerContainer = document.getElementById('scs-countdown');
						if (!timerContainer) return;
						// UTC milliseconds computed on the server in the site timezone, so every visitor counts down to the same moment.
						var targetDate = parseInt(timerContainer.getAttribute('data-target'), 10);
						var timer = null;
						var setText = function (id, value) {
							var el = document.getElementById(id);
							if (el) el.textContent = value;
						};
						var updateTimer = function (first) {
							var distance = targetDate - Date.now();
							if (distance < 0) {
								if (timer) clearInterval(timer);
								var expired = document.createElement('div');
								expired.className = 'scs-expired';
								expired.textContent = timerContainer.getAttribute('data-expired');
								timerContainer.innerHTML = '';
								timerContainer.appendChild(expired);
								return false;
							}
							var days    = Math.floor(distance / (1000 * 60 * 60 * 24));
							var hours   = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
							var minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
							var seconds = Math.floor((distance % (1000 * 60)) / 1000);
							setText('scs-days', days);
							setText('scs-hours', hours);
							setText('scs-minutes', minutes);
							setText('scs-seconds', seconds);
							if (first === true || seconds === 0) {
								setText('scs-sr-days', days);
								setText('scs-sr-hours', hours);
							}
							return true;
						};
						if (updateTimer(true)) {
							timer = setInterval(updateTimer, 1000);
						}
					})();
					</script>
				<?php endif; ?>

				<?php if ( $cta_enabled && ! empty( $btn_text ) && ! empty( $btn_url ) ) : ?>
				<a href="<?php echo esc_url( $btn_url ); ?>" class="scs-btn"><?php echo esc_html( $btn_text ); ?></a>
				<?php endif; ?>

				<?php if ( $facebook || $twitter || $instagram || $tiktok || $youtube || $linkedin ) : ?>
				<div class="scs-social-icons">
					<?php if ( $facebook ) : ?>
						<a href="<?php echo esc_url( $facebook ); ?>" target="_blank" rel="noopener noreferrer" class="scs-icon facebook" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: social network name */ __( 'Visit us on %s', 'simple-coming-soon' ), 'Facebook' ) ); ?>">
							<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
						</a>
					<?php endif; ?>
					<?php if ( $twitter ) : ?>
						<a href="<?php echo esc_url( $twitter ); ?>" target="_blank" rel="noopener noreferrer" class="scs-icon twitter" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: social network name */ __( 'Visit us on %s', 'simple-coming-soon' ), 'X (Twitter)' ) ); ?>">
							<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.901 1.153h3.68l-8.04 9.19L24 22.846h-7.406l-5.8-7.584-6.638 7.584H.474l8.6-9.83L0 1.154h7.594l5.243 6.932ZM17.61 20.644h2.039L6.486 3.24H4.298Z"/></svg>
						</a>
					<?php endif; ?>
					<?php if ( $instagram ) : ?>
						<a href="<?php echo esc_url( $instagram ); ?>" target="_blank" rel="noopener noreferrer" class="scs-icon instagram" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: social network name */ __( 'Visit us on %s', 'simple-coming-soon' ), 'Instagram' ) ); ?>">
							<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
						</a>
					<?php endif; ?>
					<?php if ( $tiktok ) : ?>
						<a href="<?php echo esc_url( $tiktok ); ?>" target="_blank" rel="noopener noreferrer" class="scs-icon tiktok" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: social network name */ __( 'Visit us on %s', 'simple-coming-soon' ), 'TikTok' ) ); ?>">
							<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-5.2 1.74 2.89 2.89 0 0 1 2.31-4.64 2.93 2.93 0 0 1 .88.13V9.4a6.84 6.84 0 1 0-1 13.6 6.84 6.84 0 0 0 6.9-6.84V6.12a7.73 7.73 0 0 0 3.33.74v-3.44a4.34 4.34 0 0 1-1.38-.18z"/></svg>
						</a>
					<?php endif; ?>
					<?php if ( $youtube ) : ?>
						<a href="<?php echo esc_url( $youtube ); ?>" target="_blank" rel="noopener noreferrer" class="scs-icon youtube" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: social network name */ __( 'Visit us on %s', 'simple-coming-soon' ), 'YouTube' ) ); ?>">
							<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>
						</a>
					<?php endif; ?>
					<?php if ( $linkedin ) : ?>
						<a href="<?php echo esc_url( $linkedin ); ?>" target="_blank" rel="noopener noreferrer" class="scs-icon linkedin" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: social network name */ __( 'Visit us on %s', 'simple-coming-soon' ), 'LinkedIn' ) ); ?>">
							<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>
						</a>
					<?php endif; ?>
				</div>
				<?php endif; ?>
			</div>
		</div>
		<?php wp_footer(); ?>
	</body>
	</html>
	<?php
	exit;
}

// 7. Admin Bar Indicator
add_action( 'admin_bar_menu', 'simple_coming_soon_admin_bar_indicator', 999 );
function simple_coming_soon_admin_bar_indicator( $wp_admin_bar ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$state = simple_coming_soon_get_state();

	if ( 'on' === $state ) {
		// MODE IS ON (WCAG DARK ORANGE)
		$background = '#C65300';
		$label      = __( 'Coming Soon: ON', 'simple-coming-soon' );
	} elseif ( 'launched' === $state ) {
		// Countdown ended with Auto-Launch on: the site is live (SAFE GREEN)
		$background = '#46b450';
		$label      = __( 'Coming Soon: Auto-Launched', 'simple-coming-soon' );
	} else {
		// MODE IS OFF (SAFE GREEN)
		$background = '#46b450';
		$label      = __( 'Coming Soon: OFF', 'simple-coming-soon' );
	}

	$wp_admin_bar->add_node(
		array(
			'id'    => 'scs_indicator',
			'title' => '<span style="background:' . esc_attr( $background ) . ';color:#fff;padding:2px 9px;border-radius:4px;font-size:11px;font-weight:700;letter-spacing:.3px;">' . esc_html( $label ) . '</span>',
			'href'  => admin_url( 'options-general.php?page=simple-coming-soon' ),
			'meta'  => array( 'class' => 'scs-admin-bar-item' ),
		)
	);

	$wp_admin_bar->add_node(
		array(
			'parent' => 'scs_indicator',
			'id'     => 'scs_preview',
			'title'  => esc_html__( 'Preview Coming Soon Page', 'simple-coming-soon' ),
			'href'   => simple_coming_soon_preview_url(),
			'meta'   => array(
				'target' => '_blank',
				'rel'    => 'noopener',
			),
		)
	);
}
// PRIORITY -9999 (First in line)
add_action( 'template_redirect', 'simple_coming_soon_basic_display', -9999 );
