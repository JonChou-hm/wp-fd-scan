<?php

/**
 * Plugin Name:       MXora Email Send Check
 * Plugin URI:        https://emailsendcheck.com
 * Description:       Automatic email monitoring for WordPress. EmailSendCheck.com sends regular test emails through the site’s own mail setup and checks they arrive.
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Team AOM
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mxora-email-send-check
 *
 * @package EmailSendCheck
 */

defined( 'ABSPATH' ) || exit;

define( 'EMAILSENDCHECK_VERSION', '1.1.0' );
define( 'EMAILSENDCHECK_FILE', __FILE__ );
define( 'EMAILSENDCHECK_DIR', plugin_dir_path( __FILE__ ) );

require_once EMAILSENDCHECK_DIR . 'includes/class-emailsendcheck-config.php';
require_once EMAILSENDCHECK_DIR . 'includes/class-emailsendcheck-state.php';
require_once EMAILSENDCHECK_DIR . 'includes/class-emailsendcheck-crypto.php';
require_once EMAILSENDCHECK_DIR . 'includes/class-emailsendcheck-mailer.php';
require_once EMAILSENDCHECK_DIR . 'includes/class-emailsendcheck-webhook.php';

register_activation_hook( __FILE__, array( 'EmailSendCheck_State', 'on_activate' ) );

add_action( 'admin_init', array( 'EmailSendCheck_State', 'maybe_open_initial_pairing' ) );
add_action( 'rest_api_init', array( 'EmailSendCheck_Webhook', 'register_routes' ) );

if ( is_admin() ) {
	require_once EMAILSENDCHECK_DIR . 'includes/class-emailsendcheck-admin.php';
	EmailSendCheck_Admin::init();
}
