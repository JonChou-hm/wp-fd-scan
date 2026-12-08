<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/classes/db.php';

// Affiliates, sales and payouts are money records: they only go when the owner asked for it in Settings.
function mwaff_uninstall_site() {
	$options = (array) get_option( 'mwaff_options', array() );
	if ( ! empty( $options['delete_data'] ) ) {
		( new Meow_MWAFF_DB() )->drop_tables();
		delete_option( 'mwaff_options' );
	}
}

// On a network, each site has its own tables and its own choice.
if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $mwaff_site_id ) {
		switch_to_blog( $mwaff_site_id );
		mwaff_uninstall_site();
		restore_current_blog();
	}
} else {
	mwaff_uninstall_site();
}
