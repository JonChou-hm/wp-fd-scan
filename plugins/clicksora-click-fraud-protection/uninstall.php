<?php
/**
 * Clicksora Click Fraud Protection — Uninstall handler.
 *
 * Removes all plugin options from the database when the plugin is deleted
 * via the WordPress admin Plugins screen.
 *
 * @package ClicksoraClickFraudProtection
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'clicksora_settings' );
