<?php
/**
 * Plugin Name:       Pingtrix – Notifications for Telegram and MAX
 * Plugin URI:        https://genius-bot.ru/plugins/pingtrix/
 * Description:       Sends new WooCommerce orders, form submissions (Contact Form 7, WPForms, Elementor Pro), comments, registrations and administrator logins to Telegram and MAX.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            genius-bot.ru
 * Author URI:        https://genius-bot.ru
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pingtrix
 * Domain Path:       /languages
 *
 * @package Pingtrix
 */

defined( 'ABSPATH' ) || exit;

define( 'PINGTRIX_VERSION', '1.0.0' );
define( 'PINGTRIX_FILE', __FILE__ );
define( 'PINGTRIX_DIR', plugin_dir_path( __FILE__ ) );
define( 'PINGTRIX_URL', plugin_dir_url( __FILE__ ) );

require_once PINGTRIX_DIR . 'includes/class-pingtrix-settings.php';
require_once PINGTRIX_DIR . 'includes/class-pingtrix-message.php';
require_once PINGTRIX_DIR . 'includes/class-pingtrix-log.php';
require_once PINGTRIX_DIR . 'includes/class-pingtrix-telegram.php';
require_once PINGTRIX_DIR . 'includes/class-pingtrix-max.php';
require_once PINGTRIX_DIR . 'includes/class-pingtrix-sender.php';
require_once PINGTRIX_DIR . 'includes/class-pingtrix-events.php';

if ( is_admin() ) {
	require_once PINGTRIX_DIR . 'includes/class-pingtrix-admin.php';
}

/**
 * Boots the plugin.
 */
function pingtrix_init() {
	Pingtrix_Sender::init();
	Pingtrix_Events::init();
	if ( is_admin() ) {
		Pingtrix_Admin::init();
	}
}
add_action( 'plugins_loaded', 'pingtrix_init' );

/**
 * Declares compatibility with WooCommerce High-Performance Order Storage.
 */
function pingtrix_declare_wc_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PINGTRIX_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'pingtrix_declare_wc_compatibility' );

register_activation_hook(
	__FILE__,
	static function () {
		add_option( Pingtrix_Settings::OPTION, Pingtrix_Settings::defaults() );
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_unschedule_hook( Pingtrix_Sender::CRON_HOOK );
	}
);
