<?php
/**
 * Plugin Name:       Yeapp Login
 * Description:       Turns the wp-admin login page into a split-screen design with a rotating image and logo gallery, a Ken Burns effect, a secret question layer and failed-login limiting.
 * Version:           1.2.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Yeapp Digital
 * Author URI:        https://yeappdigital.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       yeapp-login
 *
 * @package YeappLogin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'YEAPPLOGIN_VERSION', '1.2.0' );
define( 'YEAPPLOGIN_FILE', __FILE__ );
define( 'YEAPPLOGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'YEAPPLOGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'YEAPPLOGIN_OPTION', 'yeapplogin_settings' );
define( 'YEAPPLOGIN_DEFAULT_LOGO_URL', YEAPPLOGIN_URL . 'assets/images/yeapp-login-logo.svg' );

require_once YEAPPLOGIN_DIR . 'includes/class-yeapplogin-admin.php';
require_once YEAPPLOGIN_DIR . 'includes/class-yeapplogin-login.php';

/**
 * Default settings.
 *
 * @return array
 */
function yeapplogin_default_settings() {
	return array(
		'side'            => 'right', // Which side the image is on: left|right.
		'images'          => array(),
		'logos'           => array(),
		'kenburns'        => '1',
		'secret_enabled'  => '1',
		'questions'       => array(),
		'rate_limit_on'   => '1',
		'max_attempts'    => 5,
		'lockout_minutes' => 15,
	);
}

/**
 * Reads the settings and fills missing keys with the defaults.
 *
 * @return array
 */
function yeapplogin_get_settings() {
	$saved = get_option( YEAPPLOGIN_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return wp_parse_args( $saved, yeapplogin_default_settings() );
}

/**
 * Carries over the settings of the earlier build, which used the "cld_" prefix,
 * so an existing configuration (including hashed answers) keeps working.
 */
function yeapplogin_migrate_settings() {
	if ( false === get_option( YEAPPLOGIN_OPTION ) ) {
		$old = get_option( 'cld_settings' );
		if ( is_array( $old ) ) {
			add_option( YEAPPLOGIN_OPTION, $old );
		}
	}
}
add_action( 'plugins_loaded', 'yeapplogin_migrate_settings', 0 );

/**
 * Creates the default settings on activation.
 */
function yeapplogin_activate() {
	yeapplogin_migrate_settings();
	if ( false === get_option( YEAPPLOGIN_OPTION ) ) {
		add_option( YEAPPLOGIN_OPTION, yeapplogin_default_settings() );
	}
}
register_activation_hook( __FILE__, 'yeapplogin_activate' );

add_action( 'plugins_loaded', array( 'Yeapplogin_Admin', 'init' ) );
add_action( 'plugins_loaded', array( 'Yeapplogin_Login', 'init' ) );
