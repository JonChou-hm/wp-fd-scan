<?php
/**
 * Plugin Name:       LLMs Ledger – llms.txt Generator
 * Plugin URI:        https://llmsledger.com/
 * Description:       Publishes an llms.txt file for your site (llms.txt proposal v2.1), built from your pages and posts and kept up to date automatically. Optional: connect to LLMs Ledger to see your AI readiness score, and manage AI crawlers.
 * Version:           2.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Mobilize Cloud
 * Author URI:        https://www.mobilizecloud.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       llms-ledger
 *
 * @package LLMsLedger
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LLMS_LEDGER_VERSION', '2.0.0' );
define( 'LLMS_LEDGER_FILE', __FILE__ );
define( 'LLMS_LEDGER_DIR', plugin_dir_path( __FILE__ ) );

require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-settings.php';
require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-sources.php';
require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-generator.php';
require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-server.php';
require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-connect.php';
require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-crawlers.php';
require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-health.php';
require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-business.php';
require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-admin.php';

register_activation_hook( __FILE__, 'llms_ledger_activate' );
register_deactivation_hook( __FILE__, 'llms_ledger_deactivate' );

/**
 * Opens the guided setup once after activation.
 */
function llms_ledger_activate() {
	set_transient( 'llms_ledger_activation_redirect', 1, 60 );
}

/**
 * Stops the background status refresh.
 */
function llms_ledger_deactivate() {
	wp_clear_scheduled_hook( 'llms_ledger_refresh_status' );
}

if ( is_admin() ) {
	LLMs_Ledger_Admin::init();
	LLMs_Ledger_Health::init();
}

LLMs_Ledger_Server::init();
LLMs_Ledger_Connect::init();
LLMs_Ledger_Crawlers::init();

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once LLMS_LEDGER_DIR . 'includes/class-llms-ledger-cli.php';
	WP_CLI::add_command( 'llms-ledger', 'LLMs_Ledger_CLI' );
}
