<?php

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Whether a given shortcode appears anywhere in the pages WordPress is about to render
 * (the current singular post, or every post in the main loop for archive/listing views).
 * Used to avoid loading plugin assets on pages that don't need them.
 *
 * @param string $tag Shortcode tag.
 * @return bool
 */
function mhmb_should_load_asset_group( $tag ) {
	$queried = get_queried_object();

	if ( $queried instanceof WP_Post && has_shortcode( (string) $queried->post_content, $tag ) ) {
		return true;
	}

	global $wp_query;
	if ( $wp_query instanceof WP_Query && ! empty( $wp_query->posts ) ) {
		foreach ( $wp_query->posts as $queried_post ) {
			if ( $queried_post instanceof WP_Post && has_shortcode( (string) $queried_post->post_content, $tag ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Register (but do not print) every front-end script/style handle the plugin owns.
 *
 * Hooked on `init` rather than `wp_enqueue_scripts`: block themes (WordPress's default
 * since 5.9) render the full block/shortcode tree via get_the_block_template_html()
 * BEFORE wp_head() fires — see wp-includes/template-canvas.php — so a shortcode can run,
 * and call wp_localize_script() on a handle, before `wp_enqueue_scripts` ever runs.
 * Registering on `init` guarantees the handle already exists by the time any shortcode
 * executes, on any theme.
 */
add_action( 'init', 'mhmb_register_frontend_assets' );
function mhmb_register_frontend_assets() {
	wp_register_style( 'mhmb-dialogs-css', MHMB_PLUGIN_URL . 'assets/css/mhmb-dialogs.css', array(), MHMB_VERSION );
	wp_register_script( 'mhmb-dialogs', MHMB_PLUGIN_URL . 'assets/js/mhmb-dialogs.js', array(), MHMB_VERSION, true );

	wp_register_script( 'mhmb-fullcalendar', MHMB_PLUGIN_URL . 'assets/js/fullcalendar.min.js', array(), MHMB_VERSION, true );
	wp_register_script( 'mhmb-fullcalendar-daygrid', MHMB_PLUGIN_URL . 'assets/js/fullcalendar-daygrid.min.js', array( 'mhmb-fullcalendar' ), MHMB_VERSION, true );
	wp_register_script( 'mhmb-fullcalendar-interaction', MHMB_PLUGIN_URL . 'assets/js/fullcalendar-interaction.min.js', array( 'mhmb-fullcalendar' ), MHMB_VERSION, true );
	wp_register_style( 'mhmb-calendar-css', MHMB_PLUGIN_URL . 'assets/css/mhmb-calendar.css', array(), MHMB_VERSION );
	wp_register_script( 'mhmb-calendar', MHMB_PLUGIN_URL . 'assets/js/mhmb-calendar.js', array( 'mhmb-fullcalendar', 'mhmb-fullcalendar-daygrid', 'mhmb-fullcalendar-interaction', 'mhmb-dialogs' ), MHMB_VERSION, true );

	wp_register_style( 'mhmb-bookings-css', MHMB_PLUGIN_URL . 'assets/css/mhmb-bookings.css', array(), MHMB_VERSION );
	wp_register_script( 'mhmb-bookings', MHMB_PLUGIN_URL . 'assets/js/mhmb-bookings.js', array( 'mhmb-dialogs' ), MHMB_VERSION, true );

	wp_register_style( 'mhmb-update-form-css', MHMB_PLUGIN_URL . 'assets/css/mhmb-update-form.css', array(), MHMB_VERSION );
	wp_register_script( 'mhmb-update-form', MHMB_PLUGIN_URL . 'assets/js/mhmb-update-form.js', array( 'jquery', 'mhmb-dialogs' ), MHMB_VERSION, true );
}

/**
 * Enqueue only the asset groups the current page actually needs.
 */
add_action( 'wp_enqueue_scripts', 'mhmb_enqueue_frontend_assets', 20 );
function mhmb_enqueue_frontend_assets() {
	$options = get_option( 'mhmb_settings' );

	$needs_calendar    = mhmb_should_load_asset_group( 'mhmb_mentor_calendar' );
	$needs_bookings    = mhmb_should_load_asset_group( 'mhmb_mentor_bookings' );
	$needs_update_form = mhmb_should_load_asset_group( 'mhmb_update_mentor_calendar' );

	if ( $needs_calendar || $needs_bookings || $needs_update_form ) {
		wp_enqueue_style( 'mhmb-dialogs-css' );
	}

	if ( $needs_calendar ) {
		wp_enqueue_style( 'mhmb-calendar-css' );
		wp_enqueue_script( 'mhmb-calendar' );
		// Runs here (during wp_enqueue_scripts, before <head> prints the stylesheet) rather
		// than inside the shortcode callback (which runs during the_content, after the
		// stylesheet already printed) so the brand colors actually take effect.
		wp_add_inline_style( 'mhmb-calendar-css', mhmb_get_calendar_dynamic_css( $options ) );
	}

	if ( $needs_bookings ) {
		wp_enqueue_style( 'mhmb-bookings-css' );
		wp_enqueue_script( 'mhmb-bookings' );
		wp_add_inline_style( 'mhmb-bookings-css', mhmb_get_bookings_dynamic_css( $options ) );
	}

	if ( $needs_update_form ) {
		wp_enqueue_style( 'mhmb-update-form-css' );
		wp_enqueue_script( 'mhmb-update-form' );
	}
}

/**
 * Build the :root custom-property CSS for the calendar shortcode from the saved brand
 * colors. Uses sanitize_hex_color() rather than esc_attr() since these values are being
 * placed in a CSS context, not an HTML attribute.
 *
 * @param array $options
 * @return string
 */
function mhmb_get_calendar_dynamic_css( $options ) {
	$primary   = sanitize_hex_color( $options['mhmb_primary_color'] ?? '' ) ?: '#3D60AC';
	$secondary = sanitize_hex_color( $options['mhmb_secondary_color'] ?? '' ) ?: '#4D88C7';
	$light     = sanitize_hex_color( $options['mhmb_light_color'] ?? '' ) ?: '#DBEBF2';
	$lightest  = sanitize_hex_color( $options['mhmb_lightest_color'] ?? '' ) ?: '#ffffff';
	$dark      = sanitize_hex_color( $options['mhmb_dark_color'] ?? '' ) ?: '#222222';
	$darkest   = sanitize_hex_color( $options['mhmb_darkest_color'] ?? '' ) ?: '#000000';

	return "
		:root {
			--primary-color: {$primary};
			--secondary-color: {$secondary};
			--light-color: {$light};
			--lightest-color: {$lightest};
			--dark-color: {$dark};
			--darkest-color: {$darkest};
			font-family: 'Arial', sans-serif;
		}
		.fc .fc-toolbar { background-color: var(--primary-color); color: var(--lightest-color); }
		.fc .fc-toolbar-title { color: var(--lightest-color); }
		.fc .fc-button-primary { border: 2px solid var(--lightest-color) !important; color: var(--lightest-color) !important; }
		.fc .fc-button-primary:hover { background-color: var(--lightest-color) !important; color: var(--primary-color) !important; }
		.fc .fc-button-primary:not(:disabled).fc-button-active,
		.fc .fc-button-primary:not(:disabled):active { background-color: var(--lightest-color) !important; color: var(--primary-color) !important; border-color: var(--lightest-color) !important; }
		.fc .fc-col-header-cell { background-color: var(--secondary-color); }
		.fc .fc-daygrid-day.mhmb-has-available-slots:hover { background-color: var(--light-color) !important; }
		.fc .fc-daygrid-day.mhmb-selected-day { background-color: rgba(61, 96, 172, 0.2) !important; }
		.fc .fc-daygrid-day-number { color: var(--dark-color); }
		.fc .fc-daygrid-day:hover .fc-daygrid-day-number { background-color: var(--secondary-color); color: var(--lightest-color); }
		.fc .fc-day-today .fc-daygrid-day-number { background-color: var(--light-color); color: var(--lightest-color); }
		.fc .fc-day-other .fc-daygrid-day-number { color: rgba(34, 34, 34, 0.35); }
		.fc .fc-scrollgrid { border: 1px solid var(--light-color); background-color: var(--lightest-color); }
		.fc .fc-daygrid-day:hover { background-color: var(--light-color); }
		.fc .fc-button { background-color: var(--secondary-color); border: none; color: var(--lightest-color); }
		.fc .fc-button:hover { background-color: var(--primary-color); }
		.mhmb-time-slots-panel h3 { color: var(--primary-color); }
		.mhmb-time-slot { background: var(--primary-color); color: var(--lightest-color); }
		.mhmb-book-btn { background-color: var(--secondary-color); color: var(--lightest-color); }
		.mhmb-book-btn:hover { background-color: var(--light-color); color: var(--darkest-color); }
		.mhmb-close-btn:hover { color: var(--secondary-color); }
		#mhmb-booking-form h3 { color: var(--primary-color); }
		#mhmb-booking-form-element input[type=\"text\"]:focus,
		#mhmb-booking-form-element input[type=\"email\"]:focus,
		#mhmb-booking-form-element textarea:focus { border-color: var(--primary-color); box-shadow: 0 0 0 3px rgba(61, 96, 172, 0.2); }
		#mhmb-booking-submit-btn { background-color: var(--primary-color); color: var(--lightest-color); }
		#mhmb-booking-submit-btn:hover { box-shadow: 0 4px 12px rgba(61, 96, 172, 0.3); }
		#mhmb-booking-submit-btn:disabled { background-color: #8ACDEC; }
		#mhmb-booking-form .mhmb-spinner { border-top: 2px solid var(--lightest-color); }
		#mhmb-close-booking-form:hover { color: var(--secondary-color); }
	";
}

/**
 * Build the :root custom-property CSS for the bookings-table shortcode.
 *
 * @param array $options
 * @return string
 */
function mhmb_get_bookings_dynamic_css( $options ) {
	$primary   = sanitize_hex_color( $options['mhmb_primary_color'] ?? '' ) ?: '#0073aa';
	$secondary = sanitize_hex_color( $options['mhmb_secondary_color'] ?? '' ) ?: '#00a0d2';
	$light     = sanitize_hex_color( $options['mhmb_light_color'] ?? '' ) ?: '#f5f5f5';
	$lightest  = sanitize_hex_color( $options['mhmb_lightest_color'] ?? '' ) ?: '#ffffff';
	$dark      = sanitize_hex_color( $options['mhmb_dark_color'] ?? '' ) ?: '#222222';
	$darkest   = sanitize_hex_color( $options['mhmb_darkest_color'] ?? '' ) ?: '#000000';

	return "
		:root {
			--primary-color: {$primary};
			--secondary-color: {$secondary};
			--light-color: {$light};
			--lightest-color: {$lightest};
			--dark-color: {$dark};
			--darkest-color: {$darkest};
		}
	";
}

/**
 * Register and enqueue admin-only assets, gated to the specific admin screens they apply to.
 */
add_action( 'admin_enqueue_scripts', 'mhmb_enqueue_admin_assets' );
function mhmb_enqueue_admin_assets( $hook ) {
	$screen = get_current_screen();

	// The hook prefix comes from the top-level menu title, so match on the page-slug suffix only.
	if ( '_page_mhmb-settings' === substr( $hook, -strlen( '_page_mhmb-settings' ) ) ) {
		wp_enqueue_script( 'mhmb-admin-settings', MHMB_PLUGIN_URL . 'assets/js/mhmb-admin-settings.js', array(), MHMB_VERSION, true );

		$custom_css = '
			.mhmb-save-top { position: fixed; top: 20px; right: 30px; z-index: 9999; }
			.mhmb-save-top .button-primary { padding: 8px 20px; font-weight: bold; }
			.wrap form { margin-top: 60px; }
		';
		wp_add_inline_style( 'wp-admin', $custom_css );
	}

	if ( $screen && 'mhmb_mentor' === $screen->post_type && in_array( $screen->base, array( 'post', 'post-new' ), true ) ) {
		wp_enqueue_style( 'mhmb-admin-css', MHMB_PLUGIN_URL . 'assets/css/mhmb-admin.css', array(), MHMB_VERSION );
		wp_enqueue_script( 'mhmb-admin-mentor', MHMB_PLUGIN_URL . 'assets/js/mhmb-admin-mentor.js', array( 'jquery' ), MHMB_VERSION, true );

		$currency_symbol = get_option( 'mhmb_settings' )['mhmb_currency_symbol'] ?? '';
		wp_localize_script( 'mhmb-admin-mentor', 'mhmbAdminMentorData', array(
			'i18n' => array(
				/* translators: %s: currency symbol */
				'rateLabel'     => sprintf( __( 'Rate (%s)', 'moustafahesham-mentor-bookings' ), $currency_symbol ),
				'startTime'     => __( 'Start Time', 'moustafahesham-mentor-bookings' ),
				'durationMins'  => __( 'Duration (minutes)', 'moustafahesham-mentor-bookings' ),
				'remove'        => __( 'Remove', 'moustafahesham-mentor-bookings' ),
			),
		) );
	}
}
