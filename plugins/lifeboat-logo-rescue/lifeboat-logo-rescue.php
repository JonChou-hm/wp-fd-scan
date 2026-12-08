<?php
/**
 * Plugin Name:       Lifeboat – Logo Rescue
 * Plugin URI:        https://pluginlifeboat.com/logo-rescue/
 * Description:       A read-only compatibility layer for legacy WP Logo Showcase content.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Plugin Lifeboat
 * Author URI:        https://pluginlifeboat.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lifeboat-logo-rescue
 *
 * @package Logo_Rescue
 */

defined( 'ABSPATH' ) || exit;

define( 'LOGO_RESCUE_VERSION', '1.0.0' );
define( 'LOGO_RESCUE_PATH', plugin_dir_path( __FILE__ ) );
define( 'LOGO_RESCUE_URL', plugin_dir_url( __FILE__ ) );

require_once LOGO_RESCUE_PATH . 'includes/class-legacy-detector.php';
require_once LOGO_RESCUE_PATH . 'includes/class-legacy-repository.php';
require_once LOGO_RESCUE_PATH . 'includes/class-diagnostics.php';
require_once LOGO_RESCUE_PATH . 'includes/class-assets.php';
require_once LOGO_RESCUE_PATH . 'includes/class-renderer.php';
require_once LOGO_RESCUE_PATH . 'includes/class-shortcode.php';
require_once LOGO_RESCUE_PATH . 'admin/class-admin.php';
require_once LOGO_RESCUE_PATH . 'includes/class-plugin.php';

Logo_Rescue_Plugin::instance()->boot();
