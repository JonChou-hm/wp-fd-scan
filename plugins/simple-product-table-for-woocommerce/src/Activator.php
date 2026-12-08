<?php
/**
 * Fired during plugin activation.
 *
 * @link       https://wordpress.org/plugins/simple-product-table-for-woocommerce/
 * @since      1.0.0
 *
 * @package    Sptable
 */

namespace SimpleProductTable;

/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
 * @package    Sptable
 * @author     Bluegamediversion <bluegamediversion@gmail.com>
 */
class Activator {

	/**
	 * Runs on plugin activation.
	 *
	 * @since    1.0.0
	 */
	public static function activate() {
		// Flag a one-time redirect so a fresh install lands on the tables screen.
		set_transient( 'sptable_activation_redirect', true, 30 );
	}
}
