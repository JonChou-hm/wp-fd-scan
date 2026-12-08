<?php

/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link                    https://icopydoc.ru
 * @since                   0.1.0
 * @package                 ENGO
 *
 * @wordpress-plugin
 * Plugin Name:             Envelope Go
 * Plugin URI:              https://wordpress.org/plugins/envelope-go
 * Description:             A plugin for mass mailing of emails to customers of WooCommerce shops.
 * Version:                 0.9.1
 * Author:                  Maxim Glazunov
 * Author URI:              https://icopydoc.ru/
 * License:                 GPL-2.0+
 * License URI:             http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:             envelope-go
 * Domain Path:             /languages
 * Tags:                    newsletter, mailing, email, Email Marketing, woocommerce
 * WC requires at least:    5.0.0
 * WC tested up to:         11.3.1
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

$not_run = false;

// Check php version
if ( version_compare( phpversion(), '7.4.0', '<' ) ) { // не совпали версии
	add_action( 'admin_notices', function () {
		warning_notice( 'notice notice-error',
			sprintf(
				'<strong style="font-weight: 700;">%1$s</strong> %2$s 7.4.0 %3$s %4$s',
				'Envelope Go',
				__( 'plugin requires a php version of at least', 'envelope-go' ),
				__( 'You have the version installed', 'envelope-go' ),
				phpversion()
			)
		);
	} );
	$not_run = true;
}

if ( ! function_exists( 'warning_notice' ) ) {
	/**
	 * Display a notice in the admin plugins page. Usually used in a @hook `admin_notices`.
	 * 
	 * @since 0.1.0
	 * 
	 * @param string $class
	 * @param string $message
	 * 
	 * @return void
	 */
	function warning_notice( string $class = 'notice', string $message = '' ) {
		printf( '<div class="%1$s"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $message ) );
	}
}

/**
 * Updating the plugin database.
 * 
 * @param string $old_version Example: `5.0.0`.
 *
 * @return void
 */
function engo_plugin_database_upd( string $old_version ) {

	// если ядро плагина ниже версии 5.0.0, то нужно перенести настройки плагина из старых версий в новую базу
	if ( version_compare( $old_version, '5.0.0', '<' ) ) {

	}

	// v0.8.0: переносим лог в файл со случайным именем и защищаем папку
	if ( version_compare( $old_version, '0.8.0', '<' ) ) {
		ENGO_Error_Log::protect_log_dir( ENGO_PLUGIN_UPLOADS_DIR_PATH );

		$old_log_file = trailingslashit( ENGO_PLUGIN_UPLOADS_DIR_PATH ) . 'envelope-go.log';
		if ( file_exists( $old_log_file ) ) {
			@unlink( $old_log_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_unlink -- removing a legacy debug log; WP_Filesystem is not worth a require for this
		}
	}

	// настройки обновлены, меняем номер версии в БД
	if ( is_multisite() ) {
		update_blog_option( get_current_blog_id(), 'engo_version', ENGO_PLUGIN_VERSION );
	} else {
		update_option( 'engo_version', ENGO_PLUGIN_VERSION );
	}

}

if ( false === $not_run ) {
	unset( $not_run );

	// for wp_kses
	define( 'ENGO_ALLOWED_HTML_ARR', [
		'a' => [
			'href' => true,
			'title' => true,
			'target' => true,
			'class' => true,
			'style' => true
		],
		'br' => [ 'class' => true ],
		'i' => [ 'class' => true ],
		'small' => [ 'class' => true ],
		'strong' => [ 'class' => true, 'style' => true ],
		'p' => [ 'class' => true, 'style' => true ],
		'kbd' => [ 'class' => true ],
		'input' => [
			'id' => true,
			'name' => true,
			'class' => true,
			'placeholder' => true,
			'style' => true,
			'type' => true,
			'value' => true,
			'step' => true,
			'min' => true,
			'max' => true
		],
		'textarea' => [
			'id' => true,
			'name' => true,
			'class' => true,
			'placeholder' => true,
			'style' => true,
			'col' => true,
			'row' => true
		],
		'select' => [ 'id' => true, 'class' => true, 'name' => true, 'style' => true, 'size' => true, 'multiple' => true ],
		'option' => [
			'id' => true,
			'class' => true,
			'style' => true,
			'value' => true,
			'selected' => true,
			'title' => true,
			'data-level' => true,
			'data-parent' => true
		],
		'optgroup' => [ 'label' => true ],
		'label' => [ 'id' => true, 'class' => true ],
		'tr' => [ 'id' => true, 'class' => true ],
		'th' => [ 'id' => true, 'class' => true ],
		'td' => [ 'id' => true, 'class' => true ],
		'code' => [ 'class' => true ]
	] );

	/**
	 * Currently plugin version.
	 * Start at version 0.1.0 and use SemVer - https://semver.org
	 * Rename this for your plugin and update it as you release new versions.
	 */
	define( 'ENGO_PLUGIN_VERSION', '0.9.1' );

	$upload_dir = wp_get_upload_dir();
	// http://site.ru/wp-content/uploads
	define( 'ENGO_SITE_UPLOADS_URL', $upload_dir['baseurl'] );

	// /home/site.ru/public_html/wp-content/uploads
	define( 'ENGO_SITE_UPLOADS_DIR_PATH', $upload_dir['basedir'] );

	// http://site.ru/wp-content/uploads/envelope-go
	define( 'ENGO_PLUGIN_UPLOADS_DIR_URL', $upload_dir['baseurl'] . '/envelope-go' );

	// /home/site.ru/public_html/wp-content/uploads/envelope-go
	define( 'ENGO_PLUGIN_UPLOADS_DIR_PATH', $upload_dir['basedir'] . '/envelope-go' );
	unset( $upload_dir );

	// /home/p135/www/site.ru/wp-content/plugins/envelope-go/
	define( 'ENGO_PLUGIN_DIR_PATH', plugin_dir_path( __FILE__ ) );

	/**
	 * The plugin autoloader.
	 */
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-engo-autoloader.php';
	new ENGO_Autoloader( ENGO_PLUGIN_DIR_PATH, 'ENGO' );

	/**
	 * The code that runs during plugin activation.
	 * This action is documented in includes/class-engo-activator.php
	 */
	function engo_activate() {
		require_once plugin_dir_path( __FILE__ ) . 'includes/class-engo-activator.php';
		ENGO_Activator::activate();
	}

	/**
	 * The code that runs during plugin deactivation.
	 * This action is documented in includes/class-engo-deactivator.php
	 */
	function engo_deactivate() {
		require_once plugin_dir_path( __FILE__ ) . 'includes/class-engo-deactivator.php';
		ENGO_Deactivator::deactivate();
	}

	register_activation_hook( __FILE__, 'engo_activate' );
	register_deactivation_hook( __FILE__, 'engo_deactivate' );

	/**
	 * The core plugin class that is used to define internationalization,
	 * admin-specific hooks, and public-facing site hooks.
	 */
	require plugin_dir_path( __FILE__ ) . 'includes/class-engo.php';

	/**
	 * The sandbox function.
	 */
	require_once plugin_dir_path( __FILE__ ) . 'sandbox.php';

	/**
	 * The plugin function.
	 */
	require_once plugin_dir_path( __FILE__ ) . 'function.php';

	/**
	 * Begins execution of the plugin.
	 *
	 * Since everything within the plugin is registered via hooks,
	 * then kicking off the plugin from this point in the file does
	 * not affect the page life cycle.
	 *
	 * @since    0.1.0
	 */
	function engo_run() {

		$plugin = new ENGO();
		$plugin->run();

	}
	engo_run();

	if ( is_multisite() ) {
		$engo_v = get_blog_option( get_current_blog_id(), 'engo_version', '0.0.1' );
	} else {
		$engo_v = get_option( 'engo_version', '0.0.1' );
	}
	if ( version_compare( $engo_v, ENGO_PLUGIN_VERSION, '<' ) ) {
		engo_plugin_database_upd( $engo_v );
	}

}
