<?php
/**
 * Removes the plugin's options. Orders keep their `_pegfx_*` meta: it documents the rate each
 * order was placed at.
 *
 * @package PegFX
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( array( 'pegfx_currencies', 'pegfx_settings' ) as $pegfx_option ) {
	delete_option( $pegfx_option );
}
