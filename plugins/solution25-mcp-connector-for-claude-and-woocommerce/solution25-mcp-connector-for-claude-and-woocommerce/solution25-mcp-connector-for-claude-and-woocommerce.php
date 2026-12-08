<?php
/**
 * Plugin Name:          solution25 MCP Connector for Claude and WooCommerce
 * Description:          Connect your WooCommerce shop to Claude. Every change Claude suggests is previewed and only made after you confirm it.
 * Version:              1.0.0
 * Requires at least:    6.7
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * Author:               solution25
 * Author URI:           https://solution25.com/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          solution25-mcp-connector-for-claude-and-woocommerce
 * WC requires at least: 9.9
 * WC tested up to:      11.3
 *
 * @package Solution25\AiConnector
 */

defined( 'ABSPATH' ) || exit;

define( 'S25_AIC_VERSION', '1.0.0' );
define( 'S25_AIC_FILE', __FILE__ );
define( 'S25_AIC_DIR', plugin_dir_path( __FILE__ ) );

require_once S25_AIC_DIR . 'includes/class-plugin.php';
require_once S25_AIC_DIR . 'includes/class-permissions.php';
require_once S25_AIC_DIR . 'includes/class-secret-box.php';
require_once S25_AIC_DIR . 'includes/class-api-keys.php';
require_once S25_AIC_DIR . 'includes/class-key-user.php';
require_once S25_AIC_DIR . 'includes/class-rest-guard.php';
require_once S25_AIC_DIR . 'includes/class-stored-texts.php';
require_once S25_AIC_DIR . 'includes/class-connections.php';
require_once S25_AIC_DIR . 'includes/class-gateway-answer.php';
require_once S25_AIC_DIR . 'includes/class-gateway.php';
require_once S25_AIC_DIR . 'includes/class-connector.php';
require_once S25_AIC_DIR . 'includes/class-connection-code.php';
require_once S25_AIC_DIR . 'includes/class-admin-page.php';

Solution25\AiConnector\Plugin::boot();
