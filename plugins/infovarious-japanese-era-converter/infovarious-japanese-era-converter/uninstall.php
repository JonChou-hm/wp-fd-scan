<?php
/**
 * Removes the plugin's setting.
 *
 * @package Infovarious_Japanese_Era_Converter
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ivera_legacy_shortcodes' );
