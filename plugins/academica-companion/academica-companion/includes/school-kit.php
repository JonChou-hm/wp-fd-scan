<?php
/**
 * Academica School Kit.
 *
 * Turns Academica into a complete school website: events calendar, staff
 * directory, school block patterns and a one-click demo site builder.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/*
 * Bump this whenever post types, taxonomies or rewrite rules change, so the
 * rules are flushed once automatically on the next request.
 */
define( 'ACADEMICA_SCHOOL_KIT_REWRITE_VERSION', '4' );

require ACADEMICA_SCHOOL_KIT_DIR . '/includes/helpers.php';
require ACADEMICA_SCHOOL_KIT_DIR . '/includes/events.php';
require ACADEMICA_SCHOOL_KIT_DIR . '/includes/calendar.php';
require ACADEMICA_SCHOOL_KIT_DIR . '/includes/staff.php';
require ACADEMICA_SCHOOL_KIT_DIR . '/includes/blocks.php';
require ACADEMICA_SCHOOL_KIT_DIR . '/includes/shortcodes.php';
require ACADEMICA_SCHOOL_KIT_DIR . '/includes/patterns.php';
require ACADEMICA_SCHOOL_KIT_DIR . '/includes/templates.php';
require ACADEMICA_SCHOOL_KIT_DIR . '/includes/setup.php';
require ACADEMICA_SCHOOL_KIT_DIR . '/includes/demos.php';
require ACADEMICA_SCHOOL_KIT_DIR . '/includes/alert-banner.php';

/**
 * Flush rewrite rules once after the kit's rules change or the theme is
 * activated. Runs late on init, after the post types are registered.
 */
function academica_school_kit_maybe_flush_rewrites() {
	if ( get_option( 'academica_school_kit_rewrite_version' ) !== ACADEMICA_SCHOOL_KIT_REWRITE_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 'academica_school_kit_rewrite_version', ACADEMICA_SCHOOL_KIT_REWRITE_VERSION );
	}
}
add_action( 'init', 'academica_school_kit_maybe_flush_rewrites', 99 );

/**
 * Force a rewrite flush on the next request after switching to the theme.
 */
function academica_school_kit_after_switch_theme() {
	delete_option( 'academica_school_kit_rewrite_version' );
}
add_action( 'after_switch_theme', 'academica_school_kit_after_switch_theme' );

/**
 * Register the stylesheet and front-end script.
 */
function academica_school_kit_register_assets() {
	wp_register_style(
		'academica-school-kit',
		ACADEMICA_SCHOOL_KIT_URI . '/assets/school-kit.css',
		array(),
		ACADEMICA_SCHOOL_KIT_VERSION
	);
	wp_add_inline_style( 'academica-school-kit', academica_school_kit_accent_css() );

	// Pattern styles: the Academica theme ships these, other themes get our copy.
	wp_register_style(
		'academica-companion-patterns',
		ACADEMICA_SCHOOL_KIT_URI . '/assets/patterns.css',
		array( 'academica-school-kit' ),
		ACADEMICA_SCHOOL_KIT_VERSION
	);

	wp_register_script(
		'academica-school-kit-staff',
		ACADEMICA_SCHOOL_KIT_URI . '/assets/staff-directory.js',
		array(),
		ACADEMICA_SCHOOL_KIT_VERSION,
		true
	);
}
add_action( 'init', 'academica_school_kit_register_assets', 5 );

/**
 * Admin styles and scripts: event and people screens, and the Quick Start panel on the theme's dashboard.
 * The Import Demo screen loads its own (academica_companion_demos_assets()).
 *
 * @param string $hook_suffix Current admin page.
 */
function academica_school_kit_admin_assets( $hook_suffix ) {
	$screen = get_current_screen();
	$type   = $screen ? $screen->post_type : '';
	$setup  = 'toplevel_page_academica' === $hook_suffix; // The theme dashboard's Quick Start.

	if ( ! $setup && ! in_array( $type, array( 'academica_event', 'academica_person' ), true ) ) {
		return;
	}
	wp_enqueue_style( 'academica-companion-admin', ACADEMICA_SCHOOL_KIT_URI . '/assets/admin.css', array(), ACADEMICA_SCHOOL_KIT_VERSION . '.' . filemtime( ACADEMICA_SCHOOL_KIT_DIR . '/assets/admin.css' ) );

	if ( 'academica_event' === $type && in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
		wp_enqueue_script( 'academica-companion-admin-event', ACADEMICA_SCHOOL_KIT_URI . '/assets/admin-event.js', array(), ACADEMICA_SCHOOL_KIT_VERSION, array( 'in_footer' => true ) );
	}
}
add_action( 'admin_enqueue_scripts', 'academica_school_kit_admin_assets' );

/**
 * Load the kit styles on the front end and inside the block editor canvas.
 */
function academica_school_kit_enqueue_block_assets() {
	wp_enqueue_style( 'academica-school-kit' );
	if ( ! academica_school_kit_theme_has_patterns() ) {
		wp_enqueue_style( 'academica-companion-patterns' );
	}
}

/**
 * Whether the active theme provides the Academica patterns and their styles.
 *
 * @return bool
 */
function academica_school_kit_theme_has_patterns() {
	return current_theme_supports( 'academica-patterns' );
}
add_action( 'enqueue_block_assets', 'academica_school_kit_enqueue_block_assets' );

/**
 * Make sure the styles also load on front-end views that contain no blocks
 * (event and staff archives, for example).
 */
function academica_school_kit_enqueue_front_assets() {
	wp_enqueue_style( 'academica-school-kit' );
	if ( ! academica_school_kit_theme_has_patterns() ) {
		wp_enqueue_style( 'academica-companion-patterns' );
	}
}
add_action( 'wp_enqueue_scripts', 'academica_school_kit_enqueue_front_assets', 20 );

/**
 * CSS custom properties derived from the Customizer accent colour.
 *
 * @return string
 */
function academica_school_kit_accent_css() {
	$accent = sanitize_hex_color( get_theme_mod( 'academica-accent-color', '#1b4f8f' ) );
	if ( empty( $accent ) ) {
		$accent = '#1b4f8f';
	}

	$header = sanitize_hex_color( get_theme_mod( 'header-background-color', '#1b4f8f' ) );
	if ( empty( $header ) ) {
		$header = '#1b4f8f';
	}

	return sprintf(
		':root{--ask-accent:%1$s;--ask-accent-dark:%2$s;--ask-accent-soft:%3$s;--ask-accent-rgb:%4$s;--ask-header:%5$s;}',
		$accent,
		academica_school_kit_shade( $accent, -0.25 ),
		academica_school_kit_shade( $accent, 0.9 ),
		implode( ',', academica_school_kit_hex_to_rgb( $accent ) ),
		$header
	);
}

/**
 * Add a body class on the School Kit home page so its title/breadcrumbs can be hidden.
 *
 * @param array $classes Body classes.
 * @return array
 */
function academica_school_kit_body_class( $classes ) {
	if ( is_page() && get_post_meta( get_queried_object_id(), '_academica_school_hide_title', true ) ) {
		$classes[] = 'ask-hide-page-title';
	}
	if ( is_post_type_archive( array( 'academica_event', 'academica_person' ) ) || is_tax( 'academica_event_category' ) || academica_school_kit_is_department_archive() || is_singular( array( 'academica_event', 'academica_person' ) ) ) {
		$classes[] = 'ask-school-view';
	}
	return $classes;
}
add_filter( 'body_class', 'academica_school_kit_body_class' );
