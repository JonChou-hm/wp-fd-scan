<?php
/**
 * Plugin Name: N2H Nice to Have
 * Plugin URI:  https://zou.co.jp/
 * Description: Nice to have: small admin and editor tweaks you can toggle on or off.
 * Version:     1.1.4
 * Author:      ZOU Inc.
 * Author URI:  https://zou.co.jp/
 * License:     GPL-2.0-or-later
 * Text Domain: n2h-nice-to-have
 * Domain Path: /languages
 * Requires at least: 7.0
 * Requires PHP: 8.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$zouinc_nice_to_have_own_module = __DIR__ . '/module.php';

if ( ! file_exists( $zouinc_nice_to_have_own_module ) ) {
	$zouinc_nice_to_have_own_module = dirname( __DIR__, 2 ) . '/modules/n2h-nice-to-have/module.php';
}

require_once $zouinc_nice_to_have_own_module;

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'zouinc_nice_to_have_add_settings_link' );

$zouinc_nice_to_have_enabled_options = zouinc_nice_to_have_get_options();

foreach ( zouinc_nice_to_have_get_module_ids() as $zouinc_nice_to_have_module_id ) {
	if ( empty( $zouinc_nice_to_have_enabled_options[ $zouinc_nice_to_have_module_id ] ) ) {
		continue;
	}

	$zouinc_nice_to_have_module_file = zouinc_nice_to_have_get_module_file_path( __DIR__, $zouinc_nice_to_have_module_id );

	if ( $zouinc_nice_to_have_module_file ) {
		require_once $zouinc_nice_to_have_module_file;
	}
}
