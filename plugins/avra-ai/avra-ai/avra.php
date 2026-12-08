<?php
/**
 * Plugin Name:       Avra – AI Assistant for Vacation Rentals
 * Plugin URI:        https://avra-plugin.com
 * Description:       A friendly AI chat assistant for holiday rentals and guesthouses: answers guests in their language from your property information, quick answers, and a contact form that emails you. Free AI services (Cloudflare Workers AI, Google Gemini) with automatic fallback.
 * Version:           2.0.7
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Greek Forest Breeze
 * Author URI:        https://greekforestbreeze.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       avra-ai
 *
 * @fs_premium_only /includes/pro__premium_only/, /assets/pro__premium_only/, /languages/
 *
 * @package Avra
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * The free version (folder "avra") and Avra Pro (folder "avra-pro") may both be
 * installed. Only the first one loaded runs; Freemius then switches off the
 * free one (set_basename).
 */
if ( defined( 'AVRA_FILE' ) ) {
	if ( function_exists( 'avra_fs' ) ) {
		avra_fs()->set_basename( file_exists( __DIR__ . '/includes/pro__premium_only/pro.php' ), __FILE__ );
	}
	return;
}

/*
 * "GFB Assistant" was this plugin's private name before 2.0 and uses the same
 * function names, so both cannot run at the same time. If it is still active,
 * Avra does not start and asks the site owner to deactivate it; it never
 * changes the active plugins itself.
 */
if ( in_array( 'gfb-assistant/gfb-assistant.php', (array) get_option( 'active_plugins', array() ), true ) ) {
	add_action(
		'admin_notices',
		function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Avra cannot start while "GFB Assistant" is active. Please deactivate GFB Assistant on the Plugins screen.', 'avra-ai' ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'AVRA_FILE', __FILE__ );
define( 'GFB_ASSISTANT_VERSION', '2.0.7' );
define( 'GFB_ASSISTANT_LOG_TABLE', 'avra_log' );
define( 'GFB_ASSISTANT_DEFAULT_CF_MODEL', '@cf/google/gemma-4-26b-a4b-it' );
define( 'GFB_ASSISTANT_LAST_TEST', 'avra_last_test' );
define( 'GFB_ASSISTANT_FILE', __FILE__ );
define( 'GFB_ASSISTANT_LAST_ERROR', 'avra_last_error' );
define( 'GFB_ASSISTANT_OPTION', 'avra_options' );
define( 'GFB_ASSISTANT_USAGE', 'avra_usage' );
define( 'GFB_ASSISTANT_URL', plugin_dir_url( __FILE__ ) );
define( 'GFB_ASSISTANT_DIR', plugin_dir_path( __FILE__ ) );

require_once GFB_ASSISTANT_DIR . 'includes/core.php';
