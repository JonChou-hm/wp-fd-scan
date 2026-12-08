<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package Sptable
 */

namespace SimpleProductTable;

/**
 * Delete all plugin data for the current site.
 *
 * The plugin constants are not guaranteed to be available on uninstall, so the
 * option name and post type slugs are hardcoded here — they mirror
 * Admin::SETTINGS_OPTION, SPTABLE_CPT_PROD_TABLE and SPTABLE_CPT_PROD_LIST.
 *
 * @package Sptable
 * @author  Bluegamediversion <bluegamediversion@gmail.com>
 */
class Uninstaller {

	/**
	 * Run the uninstall routine.
	 *
	 * Nothing is deleted unless the site owner opted in from the settings page,
	 * so an accidental uninstall keeps the tables and lists intact.
	 */
	public static function run() {
		$settings = get_option( 'sptable_settings', array() );
		if ( ! is_array( $settings ) || ! isset( $settings['remove_data_on_uninstall'] ) || 'yes' !== $settings['remove_data_on_uninstall'] ) {
			return;
		}

		// Product tables and product lists are stored as custom post types;
		// deleting the posts also removes their attached meta (table config and
		// product selections).
		$post_ids = get_posts(
			array(
				'post_type'   => array( 'spt_product_table', 'spt_product_list' ),
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);

		foreach ( $post_ids as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		delete_option( 'sptable_settings' );
		wp_cache_flush();
	}
}
