<?php
/**
 * Shop page assignment for product filter sets.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves which filter set renders on archives without a product category (the shop page).
 *
 * Sets saved before the shop option existed have no `showOnShop` key. Those legacy sets keep the
 * previous behavior: a set covering every category wins, otherwise the most recent set with categories.
 */
class ShopAssignment {

	const KEY = 'showOnShop';

	/**
	 * Decode assignment data for a filter set row.
	 *
	 * @param array<string,mixed> $set Filter set row.
	 * @return array<string,mixed>
	 */
	public static function get_assignment_data( $set ) {
		if ( empty( $set['assignment_data'] ) ) {
			return array();
		}

		$decoded = json_decode( (string) $set['assignment_data'], true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Determine if the shop option was saved for this set.
	 *
	 * @param array<string,mixed> $set Filter set row.
	 * @return bool
	 */
	public static function has_explicit_flag( $set ) {
		return array_key_exists( self::KEY, self::get_assignment_data( $set ) );
	}

	/**
	 * Return category IDs controlled by a filter set.
	 *
	 * @param array<string,mixed> $set Filter set row.
	 * @param array<int>          $all_category_ids All product category IDs.
	 * @return array<int>
	 */
	public static function get_category_ids( $set, $all_category_ids ) {
		if ( isset( $set['assignment_type'] ) && 'categories' !== $set['assignment_type'] ) {
			return $all_category_ids;
		}

		$assignment_data = self::get_assignment_data( $set );
		$assigned_ids    = isset( $assignment_data['productCategoryIds'] ) && is_array( $assignment_data['productCategoryIds'] ) ? array_map( 'absint', $assignment_data['productCategoryIds'] ) : array();

		return array_values( array_unique( array_filter( $assigned_ids ) ) );
	}

	/**
	 * Return the set that renders on the shop page.
	 *
	 * @param array<int,array<string,mixed>> $sets Active product filter sets, most recently updated first.
	 * @param array<int>                     $all_category_ids All product category IDs.
	 * @return array<string,mixed>|null
	 */
	public static function resolve_shop_set( $sets, $all_category_ids ) {
		$fallback_set = null;

		// An explicit shop choice always beats the legacy guess.
		foreach ( $sets as $set ) {
			$assignment_data = self::get_assignment_data( $set );

			if ( ! empty( $assignment_data[ self::KEY ] ) ) {
				return $set;
			}
		}

		foreach ( $sets as $set ) {
			if ( self::has_explicit_flag( $set ) ) {
				continue;
			}

			$assigned_ids = self::get_category_ids( $set, $all_category_ids );

			if ( empty( $assigned_ids ) ) {
				continue;
			}

			if ( null === $fallback_set ) {
				$fallback_set = $set;
			}

			if ( ! empty( $all_category_ids ) && empty( array_diff( $all_category_ids, $assigned_ids ) ) ) {
				return $set;
			}
		}

		return $fallback_set;
	}

	/**
	 * Return active product filter sets, most recently updated first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_active_product_sets() {
		global $wpdb;

		$tables            = Installer::get_table_names();
		$filter_sets_table = esc_sql( $tables['filter_sets'] );

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT * FROM {$filter_sets_table} WHERE status = 'active' AND post_type = 'product' ORDER BY updated_at DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
	}

	/**
	 * Determine if the shop option should start checked in the editor.
	 *
	 * @param array<string,mixed> $set Filter set row, or empty array when creating new.
	 * @param array<int>          $all_category_ids All product category IDs.
	 * @return bool
	 */
	public static function is_checked_in_editor( $set, $all_category_ids ) {
		if ( empty( $set['id'] ) ) {
			return true;
		}

		$assignment_data = self::get_assignment_data( $set );

		if ( array_key_exists( self::KEY, $assignment_data ) ) {
			return ! empty( $assignment_data[ self::KEY ] );
		}

		// Legacy set: reflect what the storefront renders today so saving does not change it.
		$shop_set = self::resolve_shop_set( self::get_active_product_sets(), $all_category_ids );

		if ( $shop_set ) {
			return absint( $shop_set['id'] ) === absint( $set['id'] );
		}

		$assigned_ids = self::get_category_ids( $set, $all_category_ids );

		return ! empty( $all_category_ids ) && empty( array_diff( $all_category_ids, $assigned_ids ) );
	}

	/**
	 * Turn the shop option off on every other product filter set.
	 *
	 * @param int $filter_set_id Filter set that now owns the shop page.
	 * @return void
	 */
	public static function unassign_from_other_filter_sets( $filter_set_id ) {
		global $wpdb;

		$tables            = Installer::get_table_names();
		$filter_sets_table = esc_sql( $tables['filter_sets'] );
		$sets              = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT id, assignment_type, assignment_data, settings_json FROM {$filter_sets_table} WHERE post_type = 'product' AND id != %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$filter_set_id
			),
			ARRAY_A
		);

		foreach ( $sets as $set ) {
			$assignment_data = self::get_assignment_data( $set );

			if ( array_key_exists( self::KEY, $assignment_data ) && empty( $assignment_data[ self::KEY ] ) ) {
				continue;
			}

			// Freeze the category list so legacy "all categories" sets keep their category pages.
			$assignment_data['productCategoryIds'] = self::get_category_ids( $set, self::get_all_product_category_ids() );
			$assignment_data[ self::KEY ]          = false;

			$settings_json                   = ! empty( $set['settings_json'] ) ? json_decode( $set['settings_json'], true ) : array();
			$settings_json                   = is_array( $settings_json ) ? $settings_json : array();
			$settings_json['assignmentData'] = $assignment_data;

			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$filter_sets_table,
				array(
					'assignment_type' => 'categories',
					'assignment_data' => wp_json_encode( $assignment_data ),
					'settings_json'   => wp_json_encode( $settings_json ),
				),
				array( 'id' => absint( $set['id'] ) ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
		}
	}

	/**
	 * Return every product category ID.
	 *
	 * @return array<int>
	 */
	private static function get_all_product_category_ids() {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return array();
		}

		return array_values( array_unique( array_map( 'absint', $terms ) ) );
	}
}
