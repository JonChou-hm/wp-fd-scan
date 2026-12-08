<?php
/**
 * Plugin Name:       VanBlaisa Review Intelligence Lite
 * Description:       VRI Lite collects, moderates and displays locally owned reviews, with an optional live Google Maps review display that does not store Google review content in WordPress.
 * Version:           1.0.4
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            VanBlaisa
 * Author URI:        https://vanblaisa.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vanblaisa-review-intelligence-lite
 */

defined( 'ABSPATH' ) || exit;

define( 'VBRIL_VERSION', '1.0.4' );
define( 'VBRIL_ASSET_VERSION', '1.0.4' );
define( 'VBRIL_FILE', __FILE__ );
define( 'VBRIL_DIR', plugin_dir_path( __FILE__ ) );
define( 'VBRIL_URL', plugin_dir_url( __FILE__ ) );
define( 'VBRIL_BASENAME', plugin_basename( __FILE__ ) );
define( 'VBRIL_ADMIN_CAPABILITY', 'manage_options' );

/** Return Lite defaults without overwriting unknown commercial settings. */
function vbril_defaults(): array {
	return array(
		'display_preset'                   => 'trust-grid',
		'layout'                           => 'grid',
		'reviews_per_page'                 => 6,
		'min_rating_display'               => 1,
		'display_source'                   => 'all',
		'display_orderby'                  => 'date',
		'show_date'                        => true,
		'show_reviewer_photo'              => true,
		'show_reviewer_name'               => true,
		// Historical key retained as the local review source-badge switch.
		'show_google_icon'                 => true,
		'show_rating'                      => true,
		'review_excerpt_words'             => 55,
		'show_read_more'                   => true,
		'show_quote_marks'                 => true,
		'display_theme'                    => 'dark',
		'style_primary_color'              => '#00c8ff',
		'style_accent_color'               => '#00e5ff',
		'style_background_color'           => '#07111f',
		'style_card_background_color'      => '#111827',
		'style_text_color'                 => '#f8fafc',
		'style_muted_text_color'           => '#94a3b8',
		'style_border_color'               => '#1f3b57',
		'style_star_color'                 => '#f5a623',
		'style_card_hover_border_color'    => '#00c8ff',
		'style_hover_glow_color'           => '#00c8ff',
		'style_card_radius'                => 18,
		'style_card_shadow'                => true,
		'style_card_gap'                   => 24,
		'style_max_width'                  => 1200,
		'style_outer_padding'              => 32,
		'style_card_padding'               => 24,
		'style_border_width'               => 1,
		'style_equal_height'               => true,
		'style_reviewer_image_size'        => 48,
		'style_reviewer_image_shape'       => 'circle',
		'style_reviewer_name_size'         => 15,
		'style_reviewer_name_color'        => '#f8fafc',
		'style_review_text_color'          => '#f8fafc',
		'style_review_text_align'          => 'left',
		'style_review_font_size'           => 16,
		'style_star_size'                  => 18,
		'cards_desktop'                    => 3,
		'cards_tablet'                     => 2,
		'cards_mobile'                     => 1,
		'slider_visible_items'             => 3,
		'slider_navigation'                => true,
		'show_website_review_button'       => false,
		'website_reviews_require_approval' => true,
		'review_form_placement'            => 'hidden',
		'website_review_form_heading'      => 'Share your experience',
		'website_review_form_intro'        => 'Share your experience with our team.',
		'website_review_field_help_text'   => 'Share your experience below. Your review will be submitted for moderation.',
		'website_review_button_label'      => 'Submit for review',
		'review_form_show_email'           => false,
		'review_form_match_display'        => true,
		'website_review_success_message'   => 'Thank you. Your review has been submitted for approval.',
		'empty_state_mode'                 => 'message',
		'empty_state_heading'              => 'Be the first to share your experience',
		'empty_state_message'              => 'No reviews have been published yet. Share your experience to help others.',
		'empty_state_button_label'         => 'Leave a review',
		'empty_state_button_url'           => '',
		'schema_mode'                      => 'conservative',
		'show_attribution'                 => false,
		'delete_data_on_uninstall'         => false,
	);
}

/** Activate the per-site Lite edition and migrate only safe shared configuration. */
function vbril_activate( bool $network_wide = false ): void {
	if ( is_multisite() && $network_wide ) {
		deactivate_plugins( VBRIL_BASENAME, true, true );
		wp_die(
			esc_html__( 'VanBlaisa Review Intelligence Lite does not support network-wide activation. Activate it separately on each site so review data and permissions remain site-specific.', 'vanblaisa-review-intelligence-lite' ),
			esc_html__( 'Per-site activation required', 'vanblaisa-review-intelligence-lite' ),
			array( 'back_link' => true )
		);
	}

	$pro             = 'review-intelligence-engine/review-intelligence-engine.php';
	$old             = 'review-intelligence-engine-lite/review-intelligence-engine-lite.php';
	$network_plugins = (array) get_site_option( 'active_sitewide_plugins', array() );
	$site_plugins    = (array) get_option( 'active_plugins', array() );

	if ( in_array( $pro, $site_plugins, true ) || isset( $network_plugins[ $pro ] ) ) {
		deactivate_plugins( VBRIL_BASENAME, true, false );
		wp_die(
			esc_html__( 'VanBlaisa Review Intelligence Lite cannot be activated while the commercial Review Intelligence Engine is active. Deactivate the commercial edition first.', 'vanblaisa-review-intelligence-lite' ),
			esc_html__( 'Plugin conflict', 'vanblaisa-review-intelligence-lite' ),
			array( 'back_link' => true )
		);
	}

	if ( isset( $network_plugins[ $old ] ) ) {
		deactivate_plugins( VBRIL_BASENAME, true, false );
		wp_die(
			esc_html__( 'The pre-release Review Intelligence Lite plugin is still network-active. A network administrator must deactivate that exact legacy plugin before the renamed edition can be activated per site.', 'vanblaisa-review-intelligence-lite' ),
			esc_html__( 'Legacy network plugin conflict', 'vanblaisa-review-intelligence-lite' ),
			array( 'back_link' => true )
		);
	}

	// Never deactivate another plugin implicitly. The administrator must deactivate the
	// exact legacy pre-release edition explicitly; this activation is stopped until then.
	if ( in_array( $old, $site_plugins, true ) ) {
		wp_die(
			esc_html__( 'The pre-release Review Intelligence Lite plugin is still active on this site. Deactivate that legacy plugin from the Plugins screen, then activate VanBlaisa Review Intelligence Lite again. Existing review data is preserved.', 'vanblaisa-review-intelligence-lite' ),
			esc_html__( 'Legacy plugin still active', 'vanblaisa-review-intelligence-lite' ),
			array( 'back_link' => true )
		);
	}

	require_once VBRIL_DIR . 'includes/class-vbril-config.php';
	// Evaluate before this activation writes `vbril_data_version`.
	VBRIL_Config::ensure_review_schema_option( VBRIL_Config::is_existing_lite_install() );
	$existing = VBRIL_Config::migrate( get_option( 'varm_settings', array() ), false );
	update_option( 'varm_settings', wp_parse_args( $existing, vbril_defaults() ) );
	update_option( 'vbril_data_version', VBRIL_Config::DATA_VERSION, false );
	VBRIL_Config::saved(); // Seed the dedicated display option from any existing shared style state.

	// Preserve a historical Place ID as a disabled draft, but never expose or reuse
	// the former server-side API key as a browser key.
	require_once VBRIL_DIR . 'includes/class-vbril-google.php';
	if ( false === get_option( VBRIL_Google::OPTION, false ) ) {
		$legacy_place = sanitize_text_field( (string) ( $existing['google_place_id'] ?? '' ) );
		$google       = VBRIL_Google::defaults();
		if ( VBRIL_Google::valid_place_id( $legacy_place ) ) {
			$google['place_id'] = $legacy_place;
		}
		update_option( VBRIL_Google::OPTION, $google, false );
	}

	require_once VBRIL_DIR . 'includes/class-vbril-reviews.php';
	VBRIL_Reviews::register();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'vbril_activate' );

/** Deactivation intentionally leaves shared customer data untouched. */
function vbril_deactivate(): void {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'vbril_deactivate' );

/** Load Lite only if the commercial edition has not already bootstrapped. */
function vbril_bootstrap(): void {
	if ( defined( 'VARM_VERSION' ) ) {
		return;
	}
	foreach ( array( 'config', 'insights', 'reviews', 'frontend', 'google', 'admin' ) as $module ) {
		require_once VBRIL_DIR . 'includes/class-vbril-' . $module . '.php';
	}
	VBRIL_Reviews::init();
	VBRIL_Config::migrate();
	VBRIL_Frontend::init();
	VBRIL_Google::init();
	VBRIL_Admin::init();
}
add_action( 'plugins_loaded', 'vbril_bootstrap' );

/** Configurable official upgrade destination. */
function vbril_upgrade_url(): string {
	$default = 'https://vanblaisa.com/vanblaisa-review-intelligence-engine/';
	$url     = apply_filters( 'vbril_upgrade_url', $default );
	$url     = is_string( $url ) ? esc_url_raw( $url ) : '';
	$parts   = wp_parse_url( $url );
	$host    = strtolower( (string) ( $parts['host'] ?? '' ) );
	$trusted = 'vanblaisa.com' === $host || str_ends_with( $host, '.vanblaisa.com' );

	if ( 'https' !== ( $parts['scheme'] ?? '' ) || ! $trusted || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return $default;
	}

	return $url;
}

add_filter(
	'plugin_action_links_' . VBRIL_BASENAME,
	static function ( array $links ): array {
		$links[] = '<a href="' . esc_url( vbril_upgrade_url() ) . '">' . esc_html__( 'Upgrade to Pro', 'vanblaisa-review-intelligence-lite' ) . '</a>';
		return $links;
	}
);
