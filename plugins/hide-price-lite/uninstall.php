<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'hidepbl_settings' );
delete_metadata( 'user', 0, 'hidepbl_pro_notice_dismissed_at', '', true );
