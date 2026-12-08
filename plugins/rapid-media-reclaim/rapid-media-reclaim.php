<?php
/**
 * Plugin Name:       Rapid Media Reclaim
 * Description:       Review potentially unused media with usage evidence, reversible quarantine and one-click restore before reclaiming storage.
 * Version:           1.1.0
 * Author:            Nazim Husain
 * Author URI:        https://nazimansari.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rapid-media-reclaim
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 *
 * Rapid Media Reclaim is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * any later version.
 *
 * Rapid Media Reclaim is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * @package SafeMediaCleaner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SAFE_MEDIA_CLEANER_VERSION', '1.1.0' );
define( 'SAFE_MEDIA_CLEANER_FILE', __FILE__ );
define( 'SAFE_MEDIA_CLEANER_PATH', plugin_dir_path( __FILE__ ) );
define( 'SAFE_MEDIA_CLEANER_URL', plugin_dir_url( __FILE__ ) );

require_once SAFE_MEDIA_CLEANER_PATH . 'includes/class-autoloader.php';
SafeMediaCleaner\Autoloader::register();

register_activation_hook( __FILE__, array( 'SafeMediaCleaner\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SafeMediaCleaner\\Installer', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'SafeMediaCleaner\\Plugin', 'boot' ) );
