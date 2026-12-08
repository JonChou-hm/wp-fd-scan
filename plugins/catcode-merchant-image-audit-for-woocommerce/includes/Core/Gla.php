<?php
/**
 * Google for WooCommerce (google-listings-and-ads): what this plugin may have changed there.
 *
 * Google for WooCommerce keeps a product out of Merchant Center when the product meta
 * `_wc_gla_visibility` is `dont-sync-and-show` (its "Don't Sync and show" choice). Whenever this
 * plugin sets that value, it first stores the previous one in `_catcode_mia_gla_prev`, so the
 * change can always be returned — by the button on the overview screen or on uninstall.
 *
 * @package CatcodeMia
 */

namespace CatcodeMia\Core;

defined( 'ABSPATH' ) || exit;

class Gla {

	public const VISIBILITY_META = '_wc_gla_visibility';

	public const DONT_SYNC = 'dont-sync-and-show';

	public const PREV_META = '_catcode_mia_gla_prev';

	/** Marks a product that had no visibility value before this plugin set one. */
	public const NO_VALUE = '__none__';

	public static function active(): bool {
		return defined( 'WC_GLA_VERSION' );
	}

	/** Products this plugin has stopped syncing. */
	public static function excluded_count(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a count of the plugin's own marker.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s", self::PREV_META ) );
	}

	/** @return array<int,int> */
	public static function excluded_ids( int $limit = 0 ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own marker.
		if ( $limit > 0 ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY post_id LIMIT %d", self::PREV_META, $limit ) );
		} else {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY post_id", self::PREV_META ) );
		}
		// phpcs:enable
		return array_map( 'intval', (array) $ids );
	}

	public static function is_excluded_by_us( int $product_id ): bool {
		return metadata_exists( 'post', $product_id, self::PREV_META );
	}

	/**
	 * Put back the visibility the product had before this plugin changed it. Saved through the
	 * product object, so Google for WooCommerce sees the update and syncs the product again.
	 */
	public static function restore( int $product_id ): bool {
		if ( ! self::is_excluded_by_us( $product_id ) ) {
			return false;
		}
		$prev    = (string) get_post_meta( $product_id, self::PREV_META, true );
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			delete_post_meta( $product_id, self::PREV_META );
			return false;
		}
		// Only undo our own value: if the owner has changed visibility since, theirs stays.
		if ( self::DONT_SYNC === (string) $product->get_meta( self::VISIBILITY_META, true ) ) {
			if ( self::NO_VALUE === $prev || '' === $prev ) {
				$product->delete_meta_data( self::VISIBILITY_META );
			} else {
				$product->update_meta_data( self::VISIBILITY_META, $prev );
			}
		}
		$product->delete_meta_data( self::PREV_META );
		Scanner::$saving = true;
		$product->save();
		Scanner::$saving = false;
		return true;
	}

	/** Restore a batch; returns how many are left. */
	public static function restore_batch( int $limit = 50 ): int {
		foreach ( self::excluded_ids( $limit ) as $id ) {
			if ( ! self::restore( $id ) ) {
				delete_post_meta( $id, self::PREV_META );
			}
		}
		return self::excluded_count();
	}
}
