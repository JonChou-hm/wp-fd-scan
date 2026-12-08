<?php
/**
 * Plugin Name:       HeadFoot - Header & Footer Builder for Elementor
 * Description:       Build a header and a footer with the free version of Elementor and choose where they show.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:      migaweb
 * Author URI:  https://migaweb.de
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       headfoot
 * Domain Path:       /languages
 * Requires Plugins:  elementor
 * Elementor tested up to: 4.4.0
 *
 * @package HeadFoot
 */

defined( 'ABSPATH' ) || exit;

define( 'HEADFOOT_VERSION', '1.1.0' );
define( 'HEADFOOT_FILE', __FILE__ );
define( 'HEADFOOT_DIR', plugin_dir_path( __FILE__ ) );
define( 'HEADFOOT_URL', plugin_dir_url( __FILE__ ) );
define( 'HEADFOOT_BASENAME', plugin_basename( __FILE__ ) );
define( 'HEADFOOT_MIN_ELEMENTOR', '3.15.0' );

/**
 * Autoloads classes in the HeadFoot namespace.
 *
 * HeadFoot\Compat\Themes\Astra maps to includes/compat/themes/class-astra.php.
 *
 * @param string $class_name Fully qualified class name.
 * @return void
 */
function headfoot_autoload( $class_name ) {
	$prefix = 'HeadFoot\\';

	if ( 0 !== strpos( $class_name, $prefix ) ) {
		return;
	}

	$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
	$name  = array_pop( $parts );
	$file  = 'class-' . str_replace( '_', '-', strtolower( $name ) ) . '.php';
	$dir   = HEADFOOT_DIR . 'includes/';

	if ( $parts ) {
		$dir .= strtolower( implode( '/', $parts ) ) . '/';
	}

	$path = $dir . $file;

	if ( is_readable( $path ) ) {
		require $path;
	}
}
spl_autoload_register( 'headfoot_autoload' );

/**
 * Runs on plugin activation.
 *
 * Registers the post type, flushes the rewrite rules, and adds the post
 * type to the Elementor post type support option.
 *
 * @return void
 */
function headfoot_activate() {
	HeadFoot\Post_Type::register();
	flush_rewrite_rules();

	$cpt_support = get_option( 'elementor_cpt_support', [ 'page', 'post' ] );

	if ( ! is_array( $cpt_support ) ) {
		$cpt_support = [ 'page', 'post' ];
	}

	if ( ! in_array( HeadFoot\Post_Type::POST_TYPE, $cpt_support, true ) ) {
		$cpt_support[] = HeadFoot\Post_Type::POST_TYPE;
		update_option( 'elementor_cpt_support', $cpt_support );
	}
}
register_activation_hook( HEADFOOT_FILE, 'headfoot_activate' );

/**
 * Runs on plugin deactivation.
 *
 * @return void
 */
function headfoot_deactivate() {
	flush_rewrite_rules();
}
register_deactivation_hook( HEADFOOT_FILE, 'headfoot_deactivate' );

/**
 * Starts the plugin when Elementor is available.
 *
 * @return void
 */
function headfoot_bootstrap() {
	if ( ! did_action( 'elementor/loaded' ) ) {
		add_action( 'admin_notices', 'headfoot_notice_elementor_missing' );
		return;
	}

	if ( ! defined( 'ELEMENTOR_VERSION' ) || version_compare( ELEMENTOR_VERSION, HEADFOOT_MIN_ELEMENTOR, '<' ) ) {
		add_action( 'admin_notices', 'headfoot_notice_elementor_outdated' );
		return;
	}

	HeadFoot\Plugin::instance();
}
add_action( 'plugins_loaded', 'headfoot_bootstrap', 20 );

/**
 * Prints the notice when Elementor is not active.
 *
 * @return void
 */
function headfoot_notice_elementor_missing() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	$message = sprintf(
		/* translators: 1: Plugin name, 2: Elementor. */
		esc_html__( '%1$s needs %2$s. Install and activate %2$s to use the plugin.', 'headfoot' ),
		'<strong>' . esc_html__( 'HeadFoot - Header & Footer Builder for Elementor', 'headfoot' ) . '</strong>',
		'<strong>Elementor</strong>'
	);

	printf( '<div class="notice notice-error"><p>%s</p></div>', wp_kses_post( $message ) );
}

/**
 * Prints the notice when Elementor is older than the minimum version.
 *
 * @return void
 */
function headfoot_notice_elementor_outdated() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	$message = sprintf(
		/* translators: 1: Plugin name, 2: Minimum Elementor version. */
		esc_html__( '%1$s needs Elementor %2$s or newer. Update Elementor to use the plugin.', 'headfoot' ),
		'<strong>' . esc_html__( 'HeadFoot - Header & Footer Builder for Elementor', 'headfoot' ) . '</strong>',
		esc_html( HEADFOOT_MIN_ELEMENTOR )
	);

	printf( '<div class="notice notice-error"><p>%s</p></div>', wp_kses_post( $message ) );
}
