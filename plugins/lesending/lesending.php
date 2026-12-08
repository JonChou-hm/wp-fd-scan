<?php
/**
 * Plugin Name:       Lesending
 * Plugin URI:        https://www.lezaiyun.com/lesending.html
 * Description:       在文章编辑器中将内容发布到本站，或通过 REST API / 桥接脚本同步到远程 WordPress 站点，可选同步图片。
 * Version:           1.1.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            老蒋
 * Author URI:        https://www.laojiang.me
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lesending
 * Domain Path:       /languages
 *
 * @package Lesending
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LESENDING_VERSION', '1.1.2' );
define( 'LESENDING_PLUGIN_FILE', __FILE__ );
define( 'LESENDING_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LESENDING_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once LESENDING_PLUGIN_DIR . 'includes/class-lesending-crypto.php';
require_once LESENDING_PLUGIN_DIR . 'includes/class-lesending-remote-api.php';
require_once LESENDING_PLUGIN_DIR . 'includes/class-lesending-media-sync.php';
require_once LESENDING_PLUGIN_DIR . 'includes/class-lesending-sync.php';
require_once LESENDING_PLUGIN_DIR . 'includes/class-lesending-editor.php';
require_once LESENDING_PLUGIN_DIR . 'includes/class-lesending-admin-settings.php';
require_once LESENDING_PLUGIN_DIR . 'includes/class-lesending-plugin.php';

register_activation_hook( __FILE__, array( 'Lesending_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Lesending_Plugin', 'deactivate' ) );

/**
 * 单例入口。
 *
 * @return Lesending_Plugin
 */
function lesending() {
	return Lesending_Plugin::instance();
}

lesending();
