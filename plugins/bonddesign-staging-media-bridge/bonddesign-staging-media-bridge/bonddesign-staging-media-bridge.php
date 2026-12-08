<?php
/**
 * Bonddesign Staging Media Bridge plugin bootstrap.
 *
 * @package RemoteMediaBridge
 *
 * Plugin Name: Bonddesign Staging Media Bridge
 * Description: Keep local image sizes on staging and serve missing sizes from a remote uploads directory.
 * Version: 1.0.1
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Bonddesign
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: bonddesign-staging-media-bridge
 */

defined( 'ABSPATH' ) || exit;

define( 'REMOTE_MEDIA_BRIDGE_VERSION', '1.0.1' );
define( 'REMOTE_MEDIA_BRIDGE_FILE', __FILE__ );
define( 'REMOTE_MEDIA_BRIDGE_PATH', plugin_dir_path( __FILE__ ) );

require_once REMOTE_MEDIA_BRIDGE_PATH . 'src/class-settings.php';
require_once REMOTE_MEDIA_BRIDGE_PATH . 'src/class-urlmapper.php';
require_once REMOTE_MEDIA_BRIDGE_PATH . 'src/class-mediahooks.php';
require_once REMOTE_MEDIA_BRIDGE_PATH . 'src/class-adminpage.php';
require_once REMOTE_MEDIA_BRIDGE_PATH . 'src/class-plugin.php';

add_action( 'plugins_loaded', array( 'RemoteMediaBridge\\Plugin', 'boot' ) );
