<?php
/**
 * Uninstall: delete the plugin's settings, its order meta, its purchase
 * claim rows and its cron event, on every site of a network.
 *
 * Runs only when WordPress uninstalls the plugin, possibly without
 * WooCommerce loaded, so it works on the tables directly.
 *
 * @package AdEfficiency
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete this site's Ad-Efficiency data.
 */
function aeff_uninstall_site() {
	global $wpdb;

	// The restricted service users the site key ran as (1.4.1+, normally
	// one): deleted, and what they wrote (pages, revisions) given to the
	// administrator who connected the site, or another administrator, or a
	// super admin. With nobody to give it to, a user who wrote nothing is
	// still deleted.
	$aeff_services = get_users(
		array(
			'meta_key'   => '_aeff_service', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Once, on uninstall.
			'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			'fields'     => 'ID',
			'number'     => 20,
		)
	);
	if ( $aeff_services ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$aeff_reassign = (int) get_option( 'aeff_service_owner' );
		$aeff_valid    = static function ( $id ) {
			$u = $id > 0 ? get_userdata( $id ) : false;
			return $u && '1' !== (string) get_user_meta( $id, '_aeff_service', true ) && ( ! is_multisite() || is_user_member_of_blog( $id ) || is_super_admin( $id ) );
		};
		if ( ! $aeff_valid( $aeff_reassign ) ) {
			$aeff_admins   = get_users(
				array(
					'role'   => 'administrator',
					'fields' => 'ID',
					'number' => 1,
				)
			);
			$aeff_reassign = $aeff_admins ? (int) $aeff_admins[0] : 0;
		}
		if ( ! $aeff_valid( $aeff_reassign ) && is_multisite() ) {
			foreach ( get_super_admins() as $aeff_login ) {
				$aeff_super = get_user_by( 'login', $aeff_login );
				if ( $aeff_super ) {
					$aeff_reassign = (int) $aeff_super->ID;
					break;
				}
			}
		}
		$aeff_reassign = $aeff_valid( $aeff_reassign ) ? $aeff_reassign : null;
		foreach ( $aeff_services as $aeff_service ) {
			$aeff_service = (int) $aeff_service;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Once, on uninstall: every post of any status (drafts too).
			if ( null === $aeff_reassign && (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_author = %d", $aeff_service ) ) > 0 ) {
				continue;   // Nobody to give its pages to: they are not deleted with it.
			}
			if ( is_multisite() ) {
				remove_user_from_blog( $aeff_service, get_current_blog_id(), (int) $aeff_reassign );
				if ( ! get_blogs_of_user( $aeff_service ) ) {
					require_once ABSPATH . 'wp-admin/includes/ms.php';
					wpmu_delete_user( $aeff_service );
				}
			} else {
				wp_delete_user( $aeff_service, $aeff_reassign );
			}
		}
	}
	foreach ( array( 'aeff_service_user', 'aeff_service_state', 'aeff_service_owner', 'aeff_service_notice', 'aeff_service_lock', 'aeff_service_role' ) as $aeff_option ) {
		delete_option( $aeff_option );
	}
	delete_transient( 'aeff_service_failed' );
	wp_clear_scheduled_hook( 'aeff_service_setup' );
	remove_role( 'aeff_service' );

	delete_option( 'aeff_settings' );
	delete_option( 'aeff_leads_db_version' );
	delete_option( 'aeff_leads_install_failed' );
	delete_option( 'aeff_lead_form_values' );
	delete_option( 'aeff_connection' );
	delete_option( 'aeff_page_tests' );
	delete_option( 'aeff_page_tests_db_version' );
	wp_clear_scheduled_hook( 'aeff_purchase_claims_cleanup' );

	// Leads: the tables, and the capability on every role and on every user
	// who was given it directly.
	foreach ( array( 'aeff_leads', 'aeff_lead_changes', 'aeff_page_test_counts' ) as $aeff_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes the plugin's own tables on uninstall.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $aeff_table ) );
	}
	foreach ( wp_roles()->role_objects as $role ) {
		if ( $role->has_cap( 'aeff_manage_leads' ) ) {
			$role->remove_cap( 'aeff_manage_leads' );
		}
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall: users whose own capabilities on this site name the capability.
	$aeff_user_ids = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s LIMIT 1000", $wpdb->get_blog_prefix() . 'capabilities', '%' . $wpdb->esc_like( '"aeff_manage_leads"' ) . '%' ) );
	foreach ( (array) $aeff_user_ids as $aeff_user_id ) {
		$aeff_user = get_userdata( (int) $aeff_user_id );
		if ( $aeff_user ) {
			$aeff_user->remove_cap( 'aeff_manage_leads' );
		}
	}

	// REST rate limit counters (and the transients earlier builds used), and
	// product content locks and histories.
	foreach ( array( 'aeff_rl_', '_transient_aeff_rest_rl_', '_transient_timeout_aeff_rest_rl_', 'aeff_content_lock_', 'aeff_content_history_', 'aeff_pages_lock_', 'aeff_pages_history_', 'aeff_pt_paid_' ) as $aeff_prefix ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $aeff_prefix ) . '%' ) );
	}

	// Pages made by Ad-Efficiency stay (they are the site's content); only
	// the marks that made them Ad-Efficiency's go.
	delete_post_meta_by_key( '_aeff_page' );
	delete_post_meta_by_key( '_aeff_change_id' );

	$meta_key = '_aeff_purchase_tracked';
	$batch    = 1000;

	// Purchase claim rows (written with $wpdb directly, never cached).
	$claims = $wpdb->esc_like( 'aeff_purchase_claim_' ) . '%';
	do {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off batched cleanup on uninstall.
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT %d", $claims, $batch ) );
	} while ( $deleted && $deleted >= $batch );

	// The order meta: purchase sent (_aeff_purchase_tracked), counted in page tests (_aeff_page_tests).
	$orders_meta = $wpdb->prefix . 'wc_orders_meta';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks whether the HPOS table exists.
	$hpos = $orders_meta === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $orders_meta ) ) );
	foreach ( array( $meta_key, '_aeff_page_tests', '_aeff_page_tests_counted' ) as $aeff_meta_key ) {
		// Orders stored as posts (and the posts copy kept by HPOS compatibility mode).
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off batched cleanup on uninstall.
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT %d", $aeff_meta_key, $batch ) );
		} while ( $deleted && $deleted >= $batch );
		// WooCommerce order tables (HPOS).
		if ( $hpos ) {
			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off batched cleanup on uninstall.
				$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key = %s LIMIT %d', $orders_meta, $aeff_meta_key, $batch ) );
			} while ( $deleted && $deleted >= $batch );
		}
	}

	if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
		wp_cache_flush_group( 'post_meta' );
		wp_cache_flush_group( 'orders' );
	}
}

/**
 * The application passwords earlier versions (up to 1.3.2) connected with,
 * when they are surely Ad-Efficiency's (named exactly "Ad-Efficiency",
 * carrying its app_id, or recorded when they were created): deleted. Deactivation already did this; a plugin removed without being
 * deactivated gets here first.
 */
function aeff_uninstall_network() {
	global $wpdb;
	if ( class_exists( 'WP_Application_Passwords' ) ) {
		$aeff_recorded = get_site_option( 'aeff_pinned_passwords', array() );
		$aeff_recorded = is_array( $aeff_recorded ) ? $aeff_recorded : array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off cleanup on uninstall.
		$aeff_owner_ids = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s LIMIT 5000", WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS ) );
		foreach ( (array) $aeff_owner_ids as $aeff_owner_id ) {
			foreach ( WP_Application_Passwords::get_user_application_passwords( (int) $aeff_owner_id ) as $aeff_item ) {
				$aeff_name   = isset( $aeff_item['name'] ) && is_string( $aeff_item['name'] ) ? trim( $aeff_item['name'] ) : '';
				$aeff_app_id = isset( $aeff_item['app_id'] ) && is_string( $aeff_item['app_id'] ) ? trim( $aeff_item['app_id'] ) : '';
				if ( isset( $aeff_item['uuid'] ) && ( 'Ad-Efficiency' === $aeff_name || 0 === stripos( $aeff_app_id, 'ad0eff1c-1ead-' ) || in_array( $aeff_item['uuid'], $aeff_recorded, true ) ) ) {
					WP_Application_Passwords::delete_application_password( (int) $aeff_owner_id, $aeff_item['uuid'] );
				}
			}
		}
	}
	delete_site_option( 'aeff_pinned_passwords' );
	delete_site_option( 'aeff_legacy_passwords_revoked' );
}
aeff_uninstall_network();

if ( is_multisite() ) {
	$aeff_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $aeff_site_ids as $aeff_site_id ) {
		switch_to_blog( (int) $aeff_site_id );
		aeff_uninstall_site();
		restore_current_blog();
	}
} else {
	aeff_uninstall_site();
}
