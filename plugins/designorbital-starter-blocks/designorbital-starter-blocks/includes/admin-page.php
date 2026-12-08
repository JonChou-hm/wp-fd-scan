<?php
/**
 * The DesignOrbital Blocks admin page. The screens themselves are a React app.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the top-level admin menu item.
 */
function dosb_register_admin_page() {
	/**
	 * Filters the name of the admin menu item.
	 *
	 * @param string $label Menu label, also used as the page title.
	 */
	$label = (string) apply_filters( 'dosb_admin_menu_label', __( 'DesignOrbital Blocks', 'designorbital-starter-blocks' ) );

	$hook = add_menu_page(
		$label,
		$label,
		'manage_options',
		'designorbital-starter-blocks',
		'dosb_render_admin_page',
		plugin_dir_url( DOSB_FILE ) . 'build/images/logo.webp',
		58
	);

	add_action( 'load-' . $hook, 'dosb_prepare_admin_page' );
}
add_action( 'admin_menu', 'dosb_register_admin_page' );

/**
 * Opens the plugin's admin page once, right after the plugin is activated.
 *
 * Skipped when several plugins are activated together, in the network admin
 * and for users who cannot open the page.
 */
function dosb_activation_redirect() {
	// Background requests leave the flag for the next page load.
	if ( wp_doing_ajax() || ! get_transient( 'dosb_activation_redirect' ) ) {
		return;
	}

	delete_transient( 'dosb_activation_redirect' );

	if (
		is_network_admin() ||
		! current_user_can( 'manage_options' ) ||
		isset( $_GET['activate-multi'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks which WordPress screen this is.
	) {
		return;
	}

	wp_safe_redirect( admin_url( 'admin.php?page=designorbital-starter-blocks' ) );
	exit;
}
add_action( 'admin_init', 'dosb_activation_redirect' );

/**
 * Sizes the menu icon on every admin screen. WordPress shows image icons at
 * their natural size and dimmed, and the white tile keeps the logo readable on
 * any admin colour scheme, as it does on the editor's toolbar button.
 */
function dosb_admin_menu_icon_css() {
	$handle = 'dosb-admin-menu';

	wp_register_style( $handle, false, array(), DOSB_VERSION );
	wp_enqueue_style( $handle );
	wp_add_inline_style(
		$handle,
		'#adminmenu #toplevel_page_designorbital-starter-blocks .wp-menu-image img{box-sizing:border-box;width:20px;height:20px;margin-top:7px;padding:2px;border-radius:4px;background:#fff;opacity:1}'
	);
}
add_action( 'admin_enqueue_scripts', 'dosb_admin_menu_icon_css' );

/**
 * Hooks up the admin page assets, on this page only.
 */
function dosb_prepare_admin_page() {
	add_action( 'admin_enqueue_scripts', 'dosb_enqueue_admin_assets' );
	add_filter( 'admin_body_class', 'dosb_admin_body_class' );
}

/**
 * Marks the page so its styles can adjust the wp-admin layout.
 *
 * @param string $classes Body classes.
 * @return string Body classes.
 */
function dosb_admin_body_class( $classes ) {
	return $classes . ' dosb-admin-page';
}

/**
 * Enqueues the admin app and passes it the data it needs.
 */
function dosb_enqueue_admin_assets() {
	$asset_file = DOSB_DIR . 'build/admin/index.asset.php';

	if ( ! file_exists( $asset_file ) ) {
		return;
	}

	$asset = require $asset_file;
	$url   = plugin_dir_url( DOSB_FILE ) . 'build/admin/';

	wp_enqueue_script( 'dosb-admin', $url . 'index.js', $asset['dependencies'], $asset['version'], true );
	wp_enqueue_style( 'dosb-admin', $url . 'index.css', array( 'wp-components' ), $asset['version'] );
	wp_set_script_translations( 'dosb-admin', 'designorbital-starter-blocks' );

	wp_add_inline_script(
		'dosb-admin',
		'window.dosbAdmin = ' . wp_json_encode(
			array(
				'version'            => DOSB_VERSION,
				'upgradeUrl'         => DOSB_UPGRADE_URL,
				'upgradeLink'        => dosb_get_upgrade_link(),
				'blocks'             => dosb_get_block_cards(),
				'extensions'         => dosb_get_extension_cards(),
				'settings'           => dosb_get_settings(),
				'breakpointDefaults' => dosb_get_default_breakpoints(),
			)
		) . ';',
		'before'
	);
}

/**
 * Renders the element the admin app mounts into.
 */
function dosb_render_admin_page() {
	echo '<div id="dosb-admin"></div>';
}
