<?php
/**
 * Complete uninstall cleanup.
 *
 * @package BrighteryCacheKing
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

define( 'BRIGHTERY_CACHE_KING_VERSION', '1.1.2' );
define( 'BRIGHTERY_CACHE_KING_DIR', plugin_dir_path( __FILE__ ) );

require_once BRIGHTERY_CACHE_KING_DIR . 'includes/class-brightery-cache-king-utils.php';
require_once BRIGHTERY_CACHE_KING_DIR . 'includes/class-brightery-cache-king-warmer.php';
require_once BRIGHTERY_CACHE_KING_DIR . 'includes/class-brightery-cache-king-installer.php';

BRIGHTERY_CACHE_KING_Installer::uninstall();
