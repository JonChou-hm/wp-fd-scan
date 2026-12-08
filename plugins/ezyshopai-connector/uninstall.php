<?php
/**
 * Uninstall routine: remove the connector settings stored in wp_options.
 *
 * @package EzyshopAI_Connector
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ezyshopai_connector_settings' );