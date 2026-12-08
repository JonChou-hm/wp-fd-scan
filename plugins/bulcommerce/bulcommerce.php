<?php
/**
 * Plugin Name:       BulCommerce
 * Plugin URI:        https://wpsupporting.com/store/bulcommerce
 * Description:       Bulgarian invoices and VAT, the couriers at the checkout with their offices and lockers, cash on delivery and waybills, the NRA audit file. For WooCommerce and FluentCart.
 * Version:           1.6.8
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            wpsupporting
 * Author URI:        https://wpsupporting.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bulcommerce
 * Domain Path:       /languages
 * WC requires at least: 9.0
 * WC tested up to:   11.1
 *
 * @package BulCommerce
 */

defined( 'ABSPATH' ) || exit;

// The "Requires PHP" header only stops an activation and an update; it does nothing to a copy that is
// already active when the site's PHP is moved back below what the code needs. Loading the classes in
// src/ on too old a PHP is a parse error on every request - the shop and wp-admin both go down, with
// the plugin no longer reachable to switch off. Say so in a notice and load nothing instead. Kept to
// syntax every supported PHP parses, so this check itself always runs.
if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
	$bulcommerce_php_message = static function () {
		return sprintf(
			/* translators: 1: the PHP version the site runs, 2: the version BulCommerce needs */
			__( 'BulCommerce needs PHP %2$s or newer and this site runs PHP %1$s, so the plugin is not loading. Ask your host to move the site to PHP %2$s or newer; nothing of your setup or your documents is lost in the meantime.', 'bulcommerce' ),
			PHP_VERSION,
			'8.0'
		);
	};
	register_activation_hook( __FILE__, static fn() => wp_die( esc_html( $bulcommerce_php_message() ), '', array( 'back_link' => true ) ) );
	add_action(
		'admin_notices',
		static function () use ( $bulcommerce_php_message ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $bulcommerce_php_message() ) . '</p></div>';
			}
		}
	);
	return;
}

// A second copy in a folder of another name (an upload that did not replace the installed
// plugin) would issue documents and add checkout fields a second time. The copy in the
// plugin's own folder is the one that runs; between two others, the first by name. Another
// BulCommerce this code cannot tell to stand down (its first versions, from another author)
// is left running, and this copy stays off. The free and the paid edition are told apart below.
// A closure, not a function: two copies of this file must not declare the same name.
$bulcommerce_other = ( static function ( string $self ): string {
	$active   = (array) get_option( 'active_plugins', array() );
	$active   = is_multisite() ? array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) ) : $active;
	$editions = array( 'bulcommerce', 'bulcommerce-pro' );
	$mine     = dirname( $self );
	foreach ( array_unique( $active ) as $plugin ) {
		$folder = dirname( (string) $plugin );
		if ( (string) $plugin === $self || ! str_starts_with( strtolower( $folder ), 'bulcommerce' ) || '.' === $folder ) {
			continue;
		}
		if ( in_array( $folder, $editions, true ) && in_array( $mine, $editions, true ) ) {
			continue; // the two editions: the check on BULCOMMERCE_VERSION below keeps one of them off
		}
		$file = WP_PLUGIN_DIR . '/' . $plugin;
		$head = is_file( $file ) ? (string) file_get_contents( $file, false, null, 0, 2048 ) : '';
		if ( ! preg_match( '/^[ \t\/*#@]*Plugin Name:\s*BulCommerce(?:\s+Pro)?\s*$/mi', $head ) ) {
			continue; // an add-on or another plugin whose folder merely starts the same way
		}
		// A copy of this code stands down by the same rule, so exactly one of the two runs.
		if ( is_file( dirname( $file ) . '/src/Install/Schema.php' ) && ( in_array( $mine, $editions, true ) || ( ! in_array( $folder, $editions, true ) && strcmp( $mine, $folder ) < 0 ) ) ) {
			continue;
		}
		return $folder;
	}
	return '';
} )( plugin_basename( __FILE__ ) );
if ( '' !== $bulcommerce_other ) {
	$bulcommerce_message = static fn(): string => sprintf(
		/* translators: %s: folder of the other copy */
		__( 'Another copy of BulCommerce is active, in the folder "%s", so this one is not running: two copies would issue every document twice. To replace the installed plugin, upload the release zip (its folder is "bulcommerce") and choose "Replace current with uploaded"; otherwise deactivate one of the two.', 'bulcommerce' ),
		$bulcommerce_other
	);
	register_activation_hook( __FILE__, static fn() => wp_die( esc_html( $bulcommerce_message() ), '', array( 'back_link' => true ) ) );
	add_action(
		'admin_notices',
		static function () use ( $bulcommerce_message ) {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $bulcommerce_message() ) . '</p></div>';
			}
		}
	);
	return;
}

if ( defined( 'BULCOMMERCE_VERSION' ) ) {
	// The other edition (free or paid) is already active: both share the same code. A copy in
	// another folder that is running says so by its folder.
	$bulcommerce_running = defined( 'BULCOMMERCE_FILE' ) ? dirname( plugin_basename( BULCOMMERCE_FILE ) ) : '';
	register_activation_hook(
		__FILE__,
		static fn() => wp_die(
			esc_html(
				in_array( $bulcommerce_running, array( 'bulcommerce', 'bulcommerce-pro' ), true ) || '' === $bulcommerce_running
					? __( 'Only one edition of BulCommerce can be active. Deactivate the free edition when you install BulCommerce Pro.', 'bulcommerce' )
					/* translators: %s: folder of the other copy */
					: sprintf( __( 'Another copy of BulCommerce is active, in the folder "%s". Deactivate it first, then activate this one.', 'bulcommerce' ), $bulcommerce_running )
			),
			'',
			array( 'back_link' => true )
		)
	);
	add_action(
		'admin_notices',
		static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Only one edition of BulCommerce can be active. Deactivate the free edition when you install BulCommerce Pro.', 'bulcommerce' ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'BULCOMMERCE_VERSION', '1.6.8' );
define( 'BULCOMMERCE_FILE', __FILE__ );
define( 'BULCOMMERCE_DIR', plugin_dir_path( __FILE__ ) );
// plugin_dir_url() picks its scheme from is_ssl(), which is false behind a reverse proxy / CDN
// (Cloudflare, etc.) that terminates TLS, so our CSS, JS and logos would come out as http:// on an
// https site and the browser blocks them as mixed content. Follow the scheme the site is actually
// configured with (the stored siteurl) instead, so the plugin's own assets are always right.
$bulcommerce_url = plugin_dir_url( __FILE__ );
if ( str_starts_with( (string) get_option( 'siteurl' ), 'https://' ) ) {
	$bulcommerce_url = set_url_scheme( $bulcommerce_url, 'https' );
}
define( 'BULCOMMERCE_URL', $bulcommerce_url );
// The BulCommerce Guard risk network; can be overridden before the plugin loads.
if ( ! defined( 'BULC_API_BASE' ) ) {
	define( 'BULC_API_BASE', 'https://wpsupporting.com/api/wp' );
}

require_once BULCOMMERCE_DIR . 'src/autoload.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BULCOMMERCE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', BULCOMMERCE_FILE, true );
		}
	}
);

// activate(), not install(): a site activated by hand must still be migrated from the first prefix.
register_activation_hook( __FILE__, array( \BulCommerce\Install\Schema::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \BulCommerce\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \BulCommerce\Plugin::class, 'boot' ), 20 );
