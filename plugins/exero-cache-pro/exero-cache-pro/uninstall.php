<?php
/**
 * Al borrar el plugin: no deja nada en el sitio.
 *
 * @package ExeroCache
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'EXERO_CACHE_DIR' ) ) {
	define( 'EXERO_CACHE_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'EXERO_CACHE_VERSION' ) ) {
	define( 'EXERO_CACHE_VERSION', '1.2.0' );
}

require_once EXERO_CACHE_DIR . 'includes/cache-key.php';
require_once EXERO_CACHE_DIR . 'includes/class-exero-cache-settings.php';
require_once EXERO_CACHE_DIR . 'includes/class-exero-cache-page.php';
require_once EXERO_CACHE_DIR . 'includes/class-exero-cache-setup.php';

Exero_Cache_Setup::remove_dropin();
Exero_Cache_Setup::remove_wp_cache_constant();
Exero_Cache_Setup::remove_htaccess();
Exero_Cache_Page::rrmdir( exero_cache_base_dir() );
wp_clear_scheduled_hook( 'exero_cache_cleanup' );

delete_option( 'exero_cache_settings' );
delete_option( 'exero_cache_version' );
delete_option( 'exero_cache_htaccess_failed' );
delete_post_meta_by_key( '_exero_img' );
