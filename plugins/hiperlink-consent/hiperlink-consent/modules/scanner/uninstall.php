<?php
/** Included by the plugin's uninstall.php, which already removes hiperlink_consent_scanner: the stored scan and the weekly job. */
defined( 'ABSPATH' ) || exit;
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'hiperlink_consent_scan' );
wp_clear_scheduled_hook( 'hiperlink_consent_weekly_scan' );
