<?php
/**
 * Cleans up when Audible Site Search is deleted.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_metadata( 'user', 0, 'audisise_notice_dismissed', '', true );
