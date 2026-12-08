<?php
/**
 * Removes the plugin's own settings. The API key belongs to the Connectors
 * screen and is left to WordPress.
 *
 * @package Modelflare
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'modelflare_region' );
delete_option( 'modelflare_custom_base_url' );
