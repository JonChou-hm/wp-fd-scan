<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'quickout_checkout_fields' );
delete_option( 'quickout_order_bump' );
delete_option( 'quickout_multistep_enabled' );
delete_option( 'quickout_upsell' );

$funnel_ids = get_posts(
	array(
		'post_type'      => 'quickout_funnel',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $funnel_ids as $funnel_id ) {
	wp_delete_post( $funnel_id, true );
}

// Step-assignment meta on ordinary Pages is left in place — deleting the
// plugin shouldn't touch page content or its meta, only Quickout's own
// data (options + the funnel container posts).
