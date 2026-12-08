<?php
// Removing the plugin removes its one setting. Bookings live in the LaunchFriend account, not here.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'launchfriend_business' );
