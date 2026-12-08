<?php
/** Remove only the public plugin settings; legacy Temptation values remain untouched. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

function wolfcourt_brand_loader_remove_options() {
	delete_option( 'wolfcourt_loader_logo' );
	delete_option( 'wolfcourt_loader_bg' );
	delete_option( 'wolfcourt_loader_logo_width' );
	delete_option( 'wolfcourt_loader_duration' );
	delete_option( 'wolfcourt_loader_once' );
	delete_option( 'wolfcourt_loader_home_only' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $wolfcourt_brand_loader_site_id ) {
		switch_to_blog( $wolfcourt_brand_loader_site_id );
		wolfcourt_brand_loader_remove_options();
		restore_current_blog();
	}
} else {
	wolfcourt_brand_loader_remove_options();
}
