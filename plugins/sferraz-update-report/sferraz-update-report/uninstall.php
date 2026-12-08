<?php
/**
 * Removes SFerraz Update Report data when the plugin is deleted.
 *
 * @package SFerraz_Update_Report
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'sferraz_ur_log' );
delete_option( 'sferraz_ur_company' );
delete_option( 'sferraz_ur_logo' );
delete_option( 'sferraz_ur_header' );
