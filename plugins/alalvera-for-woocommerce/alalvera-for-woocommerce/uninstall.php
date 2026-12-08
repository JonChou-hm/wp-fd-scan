<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * One best-effort signed disconnect (5 seconds, failure ignored), then every
 * option and scheduled action of the plugin is deleted, on every site of a
 * multisite. The option names come from the one constants file.
 *
 * @package Alalvera_For_WooCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

defined( 'ALALVERA_WC_VERSION' ) || define( 'ALALVERA_WC_VERSION', '1.0.0' );
defined( 'ALALVERA_WC_API' ) || define( 'ALALVERA_WC_API', 'https://api.alalvera.net' );

require_once __DIR__ . '/includes/class-options.php';
require_once __DIR__ . '/includes/class-keys.php';
require_once __DIR__ . '/includes/class-serializer.php';
require_once __DIR__ . '/includes/class-client.php';
require_once __DIR__ . '/includes/class-sync.php';

/**
 * Remove everything the plugin keeps on the current site.
 */
function alalvera_wc_uninstall_site() {
	if ( '' === Alalvera_WC_Client::link_problem() ) {
		Alalvera_WC_Client::signed( 'POST', '/v1/woocommerce/disconnect', Alalvera_WC_Serializer::empty_body(), array( 'timeout' => 5 ) );
	}
	Alalvera_WC_Sync::unschedule_all();
	// Cancelling leaves the rows (status "canceled") in Action Scheduler's tables
	// until its own cleaner runs weeks later: delete them now, whatever their status.
	if ( function_exists( 'as_get_scheduled_actions' ) && class_exists( 'ActionScheduler' ) ) {
		$alalvera_wc_action_ids = as_get_scheduled_actions(
			array(
				'group'    => Alalvera_WC_Options::AS_GROUP,
				'per_page' => -1,
			),
			'ids'
		);
		foreach ( (array) $alalvera_wc_action_ids as $alalvera_wc_action_id ) {
			ActionScheduler::store()->delete_action( $alalvera_wc_action_id );
		}
	}
	foreach ( Alalvera_WC_Options::all() as $alalvera_wc_name ) {
		delete_option( $alalvera_wc_name );
	}
}

if ( is_multisite() ) {
	$alalvera_wc_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $alalvera_wc_sites as $alalvera_wc_site_id ) {
		switch_to_blog( $alalvera_wc_site_id );
		alalvera_wc_uninstall_site();
		restore_current_blog();
	}
} else {
	alalvera_wc_uninstall_site();
}
