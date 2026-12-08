<?php
/**
 * Users list table query helpers.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\UserManagement;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sorting the Users list table by a numeric user meta value, without
 * dropping users who don't have that meta at all.
 *
 * `WP_User_Query`'s own `meta_key` + `orderby => meta_value_num` does an
 * INNER JOIN, so every user with no recorded login (say) silently vanishes
 * from the list the moment you sort by "Last Login". Instead, a sortable
 * column's `users_list_table_query_args` callback calls `sort_by_meta()`,
 * which stashes the meta key in a private query var; `apply()` (on
 * `pre_user_query`) then LEFT JOINs that one meta row per user and orders
 * by it, missing values first ascending / last descending. Pro reuses this
 * for its Login Count column.
 */
final class UserListQuery {

	public const SORT_VAR = 'aiou_sort_meta';

	/**
	 * Whether the `pre_user_query` hook has been added.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Mark list-table query args to sort by a numeric meta key.
	 *
	 * @param array<string,mixed> $args     `users_list_table_query_args` args.
	 * @param string              $meta_key User meta key holding a number.
	 * @return array<string,mixed>
	 */
	public static function sort_by_meta( array $args, string $meta_key ): array {

		if ( ! self::$hooked ) {
			add_action( 'pre_user_query', array( self::class, 'apply' ) );
			self::$hooked = true;
		}

		$args[ self::SORT_VAR ] = $meta_key;
		$args['orderby']        = 'ID';

		return $args;
	}

	/**
	 * Rewrite a marked query's JOIN and ORDER BY.
	 *
	 * @param \WP_User_Query $query The user query.
	 * @return void
	 */
	public static function apply( \WP_User_Query $query ): void {

		$meta_key = $query->get( self::SORT_VAR );

		if ( ! is_string( $meta_key ) || '' === $meta_key ) {
			return;
		}

		global $wpdb;

		$order = 'DESC' === strtoupper( (string) $query->get( 'order' ) ) ? 'DESC' : 'ASC';

		$query->query_from .= $wpdb->prepare(
			" LEFT JOIN {$wpdb->usermeta} AS aiou_sort ON ( aiou_sort.user_id = {$wpdb->users}.ID AND aiou_sort.meta_key = %s )",
			$meta_key
		);

		$query->query_orderby = "ORDER BY CAST( aiou_sort.meta_value AS UNSIGNED ) {$order}, {$wpdb->users}.ID {$order}";
	}
}
