<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Freemius licensing integration. id/public_key are the real values from
 * the Meadow Pages product (id 39654) — Products → Meadow Pages → SDK
 * Integration → the generated Init SDK snippet.
 *
 * The nested 'menu' => array('slug' => 'meadowpages', ...) refers to this
 * plugin's own WordPress admin menu slug — safe to keep as-is. The
 * top-level 'slug' passed to fs_dynamic_init() must match whatever slug the
 * Freemius product is actually registered under (meadow-pages); don't
 * rename it later without renaming it there first, or the licensing
 * connection breaks.
 */
define( 'MEADOWPAGES_FS_PLUGIN_ID', '39654' );
define( 'MEADOWPAGES_FS_PUBLIC_KEY', 'pk_cbaf8a0256dce29eefbabe25682ba' );

if ( ! function_exists( 'meadowpages_fs' ) ) {
	function meadowpages_fs() {
		global $meadowpages_fs;

		if ( ! isset( $meadowpages_fs ) ) {
			$sdk_start = MEADOWPAGES_PLUGIN_DIR . 'vendor/freemius/start.php';
			if ( ! file_exists( $sdk_start ) ) {
				return null;
			}
			require_once $sdk_start;

			$meadowpages_fs = fs_dynamic_init(
				array(
					'id'             => MEADOWPAGES_FS_PLUGIN_ID,
					'slug'           => 'meadow-pages',
					'type'           => 'plugin',
					'public_key'     => MEADOWPAGES_FS_PUBLIC_KEY,
					'is_premium'     => defined( 'MEADOWPAGES_IS_PREMIUM_BUILD' ) && MEADOWPAGES_IS_PREMIUM_BUILD,
					'has_addons'     => false,
					'has_paid_plans' => true,
					'menu'           => array(
						'slug'    => 'meadowpages',
						'account' => true,
						'contact' => true,
						'support' => false,
					),
				)
			);
		}

		return $meadowpages_fs;
	}

	meadowpages_fs();
	do_action( 'meadowpages_fs_loaded' );
}

/**
 * Removes all Meadow Pages data (pages, subscribers, settings) if the user
 * opts into a clean uninstall from the Account page. Left empty-safe: only
 * runs the destructive query when the option is explicitly set.
 */
function meadowpages_uninstall_cleanup() {
	if ( ! get_option( 'meadowpages_delete_data_on_uninstall' ) ) {
		return;
	}

	global $wpdb;
	$pages = get_posts( array( 'post_type' => 'meadow_page', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
	foreach ( $pages as $page_id ) {
		wp_delete_post( $page_id, true );
	}
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'meadowpages_subscribers' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	delete_option( 'meadowpages_installed_at' );
	delete_metadata( 'user', 0, 'meadowpages_review_state', '', true );
}

$meadowpages_fs_instance = meadowpages_fs();
if ( $meadowpages_fs_instance ) {
	$meadowpages_fs_instance->add_action( 'after_uninstall', 'meadowpages_uninstall_cleanup' );
}
