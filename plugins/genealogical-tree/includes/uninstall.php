<?php
/**
 * Fired when the plugin is uninstalled from the Plugins screen.
 *
 * Genealogy data is the owner's work, often years of it, so persons, families and trees are kept unless the
 * administrator opts in by defining GENEALOGICAL_TREE_REMOVE_DATA_ON_UNINSTALL as true in wp-config.php.
 * Plugin options, transients, roles/capabilities and the private export folder are always removed.
 *
 * @package Genealogical_Tree
 * @since   2.2.9
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clean one site.
 */
function gt_uninstall_site() {
	global $wpdb;

	foreach ( array( 'genealogical_tree_active_ver', 'genealogical_tree_db_version', 'genealogical_tree_credit', 'family_group_validation', 'gt_registration_validation', 'gt_registration_confirmation', 'genealogical_tree_last_imported_group', 'genealogical_tree_last_exported_group' ) as $option ) {
		delete_option( $option );
	}

	// Flash messages and export tokens.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_gt\\_%' OR option_name LIKE '\\_transient\\_timeout\\_gt\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	// Capabilities added to core roles, and the plugin roles themselves.
	foreach ( array( 'administrator', 'editor' ) as $slug ) {
		$role = get_role( $slug );
		if ( $role ) {
			$role->remove_cap( 'manage_gt_family_group' );
		}
	}
	remove_role( 'gt_member' );
	remove_role( 'gt_manager' );

	// Private export/import scratch directory (system temp dir, per site) and the legacy uploads location.
	gt_uninstall_rmdir( untrailingslashit( get_temp_dir() ) . '/genealogical-tree-' . substr( md5( ABSPATH . get_current_blog_id() . wp_salt( 'auth' ) ), 0, 12 ) );
	$upload = wp_upload_dir();
	if ( empty( $upload['error'] ) ) {
		gt_uninstall_rmdir( $upload['basedir'] . '/genealogical-tree-private' );
		gt_uninstall_rmdir( $upload['basedir'] . '/genealogical-tree-' . substr( md5( ABSPATH . get_current_blog_id() . wp_salt( 'auth' ) ), 0, 12 ) );
	}

	if ( defined( 'GENEALOGICAL_TREE_REMOVE_DATA_ON_UNINSTALL' ) && GENEALOGICAL_TREE_REMOVE_DATA_ON_UNINSTALL ) {
		$ids = get_posts(
			array(
				'post_type'      => array( 'gt-member', 'gt-family', 'gt-tree' ),
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'gt-family-group',
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term_id ) {
				wp_delete_term( $term_id, 'gt-family-group' );
			}
		}
		delete_site_option( '_gt_version_fixed_through_notice' );
	}
}

/**
 * Remove a directory tree inside uploads.
 *
 * @param string $dir Absolute path.
 */
function gt_uninstall_rmdir( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $items as $item ) {
		if ( $item->isDir() ) {
			rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		} else {
			wp_delete_file( $item->getPathname() );
		}
	}
	rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
}

/**
 * Clean up every site. Called by the Freemius SDK's after_uninstall action.
 */
function gt_uninstall() {
	if ( is_multisite() ) {
		$gt_site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
		foreach ( $gt_site_ids as $gt_site_id ) {
			switch_to_blog( $gt_site_id );
			gt_uninstall_site();
			restore_current_blog();
		}
	} else {
		gt_uninstall_site();
	}
}
