<?php
/**
 * Uninstall cleanup.
 *
 * @package AuditWaveSEO
 * @since   1.0.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'awseo_audit_cache' );
delete_option( 'awseo_homepage_report' );
