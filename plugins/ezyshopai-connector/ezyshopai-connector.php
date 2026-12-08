<?php
/**
 * Plugin Name:       EzyshopAI Connector - AI Chat Widget for WooCommerce
 * Description:       Connects your WordPress / WooCommerce store to the EzyshopAI AI customer-service widget. Free connector: no feature locks, no trial timer, no license gate — plans, quotas and AI usage are managed inside your EzyshopAI account.
 * Version:           1.0.0
 * Requires at least: 5.6
 * Requires PHP:      7.2
 * Author:            EzyshopAI
 * Author URI:        https://ezyshopai.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ezyshopai-connector
 *
 * @package EzyshopAI_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'EZYSHOPAI_CONNECTOR_VERSION', '1.0.0' );
define( 'EZYSHOPAI_CONNECTOR_FILE', __FILE__ );
define( 'EZYSHOPAI_CONNECTOR_DIR', plugin_dir_path( __FILE__ ) );
define( 'EZYSHOPAI_CONNECTOR_URL', plugin_dir_url( __FILE__ ) );
define( 'EZYSHOPAI_CONNECTOR_DEFAULT_API', 'https://ezyshopai.com' );
define( 'EZYSHOPAI_CONNECTOR_ACCOUNT_URL', 'https://ezyshopai.com/tools/stores' );
define( 'EZYSHOPAI_CONNECTOR_PRIVACY_URL', 'https://ezyshopai.com/privacy' );
define( 'EZYSHOPAI_CONNECTOR_OPTION', 'ezyshopai_connector_settings' );

require_once EZYSHOPAI_CONNECTOR_DIR . 'includes/class-ezyshopai-connector-api.php';
require_once EZYSHOPAI_CONNECTOR_DIR . 'includes/class-ezyshopai-connector-plugin.php';

/**
 * Boot the plugin once all plugins are loaded.
 */
function ezyshopai_connector_bootstrap() {
	$plugin = new EzyshopAI_Connector_Plugin();
	$plugin->init();
}
add_action( 'plugins_loaded', 'ezyshopai_connector_bootstrap' );

register_activation_hook( __FILE__, array( 'EzyshopAI_Connector_Plugin', 'on_activate' ) );