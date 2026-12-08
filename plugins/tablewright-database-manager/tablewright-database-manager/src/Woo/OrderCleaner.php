<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Woo;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

use Tablewright\DatabaseManager\Actions\ActionLog;

/**
 * Cleans up WooCommerce orders nobody needs. Always through WooCommerce's own order functions, so order items,
 * notes, meta, analytics rows and WooCommerce's hooks all run, and it works the same on custom order tables and posts.
 *
 * Two steps, so there is a way back: first move to WooCommerce's trash (restore from WooCommerce Orders, Trash),
 * then delete trashed orders for good. Completed, processing, on-hold and refunded orders are never offered.
 */
final class OrderCleaner {
	public const OPTION = 'tablewright_dm_woo_choices';
	public const LAST   = 'tablewright_dm_woo_last';
	// Orders the safety rules skipped (paid, refunded, subscription). They stay skipped, so they stop showing up as candidates.
	public const SKIP_TRASH = 'tablewright_dm_woo_skip_trash';
	public const SKIP_PURGE = 'tablewright_dm_woo_skip_purge';
	// The stale orders this plugin moved to the trash. Only these can be deleted for good from here: an order the owner
	// trashed by hand (a completed sale, say) is not stale, and is left for the owner and WooCommerce.
	public const TRASHED     = 'tablewright_dm_woo_trashed';
	private const SEEN       = 20000;
	private const ORPHAN_CAP = 2000;

	/** @return array{kinds:array<string,array{on:bool,days:int}>,trash_days:int} */
	public static function choices(): array {
		$v = get_option( self::OPTION, array() );
		return Rules::normalize( is_array( $v ) ? $v : array() );
	}

	/** @param array<mixed> $in */
	public static function saveChoices( array $in ): void {
		update_option( self::OPTION, Rules::normalize( $in ), false );
	}

	/** @return list<int> */
	private static function skipList( string $status ): array {
		$v = get_option( 'trash' === $status ? self::SKIP_PURGE : self::SKIP_TRASH, array() );
		return is_array( $v ) ? array_values( array_map( 'intval', $v ) ) : array();
	}

	/** @param list<int> $ids */
	private static function remember( string $status, array $ids ): void {
		if ( $ids ) {
			update_option( 'trash' === $status ? self::SKIP_PURGE : self::SKIP_TRASH, array_slice( array_values( array_unique( array_merge( self::skipList( $status ), $ids ) ) ), -20000 ), false );
		}
	}

	/** @return list<int> */
	public static function trashedIds(): array {
		$v = get_option( self::TRASHED, array() );
		return is_array( $v ) ? array_values( array_map( 'intval', $v ) ) : array();
	}

	/** @param list<int> $ids */
	public static function markTrashed( array $ids ): void {
		if ( $ids ) {
			update_option( self::TRASHED, array_slice( array_values( array_unique( array_merge( self::trashedIds(), array_map( 'intval', $ids ) ) ) ), -20000 ), false );
		}
	}

	/** @param list<int> $ids */
	private static function forgetTrashed( array $ids ): void {
		if ( $ids ) {
			update_option( self::TRASHED, array_values( array_diff( self::trashedIds(), array_map( 'intval', $ids ) ) ), false );
		}
	}

	/**
	 * The ids to look at for a status. For the trash that means only the stale orders we moved there, minus the ones
	 * already skipped. An empty list means nothing, not everything.
	 *
	 * @return list<int>|null Null for the other statuses, which are filtered by the skip list instead.
	 */
	private static function trashScope( string $status ): ?array {
		return 'trash' === $status ? array_values( array_diff( self::trashedIds(), self::skipList( 'trash' ) ) ) : null;
	}

	/**
	 * Stale orders this plugin moved to the trash that someone has since restored. They go on the skip list, so the
	 * automatic run does not trash them again. Returns how many were added.
	 */
	public static function holdRestored( ?array $choices = null ): int {
		$ours = self::trashedIds();
		if ( ! $ours ) {
			return 0;
		}
		$held = array();
		foreach ( ( $choices ?? self::choices() )['kinds'] as $name => $c ) {
			if ( $c['on'] ) {
				$held = array_merge( $held, array_intersect( self::ids( Rules::KINDS[ $name ]['status'], 'date_created', $c['days'], PHP_INT_MAX ), $ours ) );
			}
		}
		self::remember( 'any', $held );
		return count( $held );
	}

	/** @return list<int> Order ids, oldest first, at most $limit. */
	private static function ids( string $status, string $dateField, int $days, int $limit ): array {
		$scope = self::trashScope( $status );
		if ( null !== $scope && ! $scope ) {
			return array();
		}
		$found = array_map(
			'intval',
			(array) wc_get_orders(
				array(
					'type'     => 'shop_order',
					'exclude'  => null === $scope ? self::skipList( $status ) : array(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- wc_get_orders, a list capped at 20,000 ids.
					'status'   => $status,
					$dateField => '<' . ( time() - $days * DAY_IN_SECONDS ),
					// For the trash, ask for every candidate and keep ours below: wc_get_orders has no portable "only these ids".
					'limit'    => null === $scope ? $limit : -1,
					'orderby'  => 'date',
					'order'    => 'ASC',
					'return'   => 'ids',
				)
			)
		);
		return null === $scope ? $found : array_slice( array_values( array_intersect( $found, $scope ) ), 0, $limit );
	}

	private static function total( string $status, string $dateField, int $days ): int {
		$scope = self::trashScope( $status );
		if ( null !== $scope && ! $scope ) {
			return 0;
		}
		if ( null !== $scope ) {
			return count( self::ids( $status, $dateField, $days, PHP_INT_MAX ) );
		}
		$res = wc_get_orders(
			array(
				'type'     => 'shop_order',
				'exclude'  => self::skipList( $status ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- wc_get_orders, a list capped at 20,000 ids.
				'status'   => $status,
				$dateField => '<' . ( time() - $days * DAY_IN_SECONDS ),
				'limit'    => 1,
				'paginate' => true,
				'return'   => 'ids',
			)
		);
		return (int) ( $res->total ?? 0 );
	}

	/**
	 * What the chosen kinds would move to the trash, per kind. Counts are upper bounds: orders with a payment date,
	 * a refund or a subscription are skipped when the move runs.
	 *
	 * @return array{kinds:array<string,array{count:int,days:int,sample:list<array{id:int,date:string,status:string,total:string}>}>,total:int}
	 */
	public static function previewTrash( ?array $choices = null ): array {
		$out   = array();
		$total = 0;
		foreach ( ( $choices ?? self::choices() )['kinds'] as $name => $c ) {
			if ( ! $c['on'] ) {
				continue;
			}
			$status = Rules::KINDS[ $name ]['status'];
			$count  = self::total( $status, 'date_created', $c['days'] );
			$sample = array();
			foreach ( self::ids( $status, 'date_created', $c['days'], 5 ) as $id ) {
				$o = wc_get_order( $id );
				if ( $o ) {
					$sample[] = array(
						'id'     => $id,
						'date'   => $o->get_date_created() ? $o->get_date_created()->date( 'Y-m-d' ) : '',
						'status' => $name,
						'total'  => $o->get_total() . ' ' . $o->get_currency(),
					);
				}
			}
			$out[ $name ] = array(
				'count'  => $count,
				'days'   => $c['days'],
				'sample' => $sample,
			);
			$total       += $count;
		}
		return array(
			'kinds' => $out,
			'total' => $total,
		);
	}

	/** Stale orders this plugin moved to the WooCommerce trash at least the chosen days ago. */
	public static function previewPurge( ?int $days = null ): int {
		return self::total( 'trash', 'date_modified', $days ?? self::choices()['trash_days'] );
	}

	/** @return array{subscription:bool,paid:bool,refunded:float,status:string} */
	private static function facts( \WC_Order $o ): array {
		$sub = ( function_exists( 'wcs_order_contains_subscription' ) && wcs_order_contains_subscription( $o, 'any' ) )
			|| '' !== (string) $o->get_meta( '_subscription_renewal' ) || '' !== (string) $o->get_meta( '_subscription_switch' ) || '' !== (string) $o->get_meta( '_subscription_resubscribe' );
		return array(
			'subscription' => $sub,
			'paid'         => null !== $o->get_date_paid(),
			'refunded'     => (float) $o->get_total_refunded(),
			'status'       => $o->get_status(),
		);
	}

	/**
	 * Moves matching orders to the WooCommerce trash. Refuses if the count moved since it was shown.
	 *
	 * @return array{ok:bool,reason?:string,moved:int,skipped:int,left:int}
	 */
	public static function trash( int $expected, float $seconds = 15.0, ?array $choices = null ): array {
		$now = self::previewTrash( $choices )['total'];
		if ( $now !== $expected ) {
			return array(
				'ok'      => false,
				'reason'  => 'changed',
				'moved'   => 0,
				'skipped' => 0,
				'left'    => $now,
			);
		}
		$deadline   = microtime( true ) + $seconds;
		$moved      = 0;
		$skipped    = 0;
		$skippedIds = array();
		$movedIds   = array();
		foreach ( ( $choices ?? self::choices() )['kinds'] as $name => $c ) {
			if ( ! $c['on'] ) {
				continue;
			}
			$status = Rules::KINDS[ $name ]['status'];
			foreach ( self::ids( $status, 'date_created', $c['days'], Rules::PER_CLICK ) as $id ) {
				if ( $moved >= Rules::PER_CLICK || microtime( true ) > $deadline ) {
					break 2;
				}
				$o = wc_get_order( $id );
				if ( ! $o || ! Rules::mayTrash( self::facts( $o ) ) ) {
					++$skipped;
					$skippedIds[] = $id;
					continue;
				}
				// delete( false ) is WooCommerce's own trash, so it can be restored from Orders, Trash.
				if ( $o->delete( false ) ) {
					++$moved;
					$movedIds[] = $id;
				}
			}
		}
		self::remember( 'any', $skippedIds );
		self::markTrashed( $movedIds );
		if ( $moved > 0 ) {
			ActionLog::add( 'woo_orders_trash', $moved, 'Moved WooCommerce orders to the WooCommerce trash.' );
		}
		update_option(
			self::LAST,
			array(
				'time'    => time(),
				'what'    => 'trash',
				'moved'   => $moved,
				'skipped' => $skipped,
			),
			false
		);
		delete_transient( WooOrders::CACHE );
		return array(
			'ok'      => true,
			'moved'   => $moved,
			'skipped' => $skipped,
			'left'    => self::previewTrash( $choices )['total'],
		);
	}

	/**
	 * Deletes trashed orders for good. The caller has already checked the typed word. Cannot be undone.
	 *
	 * @return array{ok:bool,reason?:string,deleted:int,skipped:int,left:int}
	 */
	public static function purge( int $expected, float $seconds = 15.0, ?int $trashDays = null ): array {
		$days = $trashDays ?? self::choices()['trash_days'];
		$now  = self::previewPurge( $days );
		if ( $now !== $expected ) {
			return array(
				'ok'      => false,
				'reason'  => 'changed',
				'deleted' => 0,
				'skipped' => 0,
				'left'    => $now,
			);
		}
		$deadline   = microtime( true ) + $seconds;
		$deleted    = 0;
		$skipped    = 0;
		$skippedIds = array();
		$goneIds    = array();
		foreach ( self::ids( 'trash', 'date_modified', $days, Rules::PER_CLICK ) as $id ) {
			if ( $deleted >= Rules::PER_CLICK || microtime( true ) > $deadline ) {
				break;
			}
			$o = wc_get_order( $id );
			if ( ! $o || ! Rules::mayPurge( self::facts( $o ) ) ) {
				++$skipped;
				$skippedIds[] = $id;
				continue;
			}
			if ( $o->delete( true ) ) {
				++$deleted;
				$goneIds[] = $id;
			}
		}
		self::remember( 'trash', $skippedIds );
		self::forgetTrashed( $goneIds );
		if ( $deleted > 0 ) {
			ActionLog::add( 'woo_orders_purge', $deleted, 'Deleted trashed WooCommerce orders for good.' );
		}
		update_option(
			self::LAST,
			array(
				'time'    => time(),
				'what'    => 'purge',
				'moved'   => $deleted,
				'skipped' => $skipped,
			),
			false
		);
		delete_transient( WooOrders::CACHE );
		return array(
			'ok'      => true,
			'deleted' => $deleted,
			'skipped' => $skipped,
			'left'    => self::previewPurge( $days ),
		);
	}

	/**
	 * A list of the stale orders a purge would delete, for keeping. Order number, dates, status, total and currency only:
	 * no names, emails or addresses.
	 *
	 * @param callable(string):void $emit
	 */
	public static function csv( callable $emit ): void {
		$emit( "order_id,created,modified,status,total,currency\n" );
		$days = self::choices()['trash_days'];
		foreach ( self::ids( 'trash', 'date_modified', $days, self::SEEN ) as $id ) {
			$o = wc_get_order( $id );
			if ( ! $o ) {
				continue;
			}
			$emit( implode( ',', array( $id, $o->get_date_created() ? $o->get_date_created()->date( 'c' ) : '', $o->get_date_modified() ? $o->get_date_modified()->date( 'c' ) : '', $o->get_status(), $o->get_total(), $o->get_currency() ) ) . "\n" );
		}
	}

	/** @return array<string,string> Table key => full table name, for the tables that exist. */
	private static function tables(): array {
		global $wpdb;
		$out = array();
		foreach ( array(
			'items'    => 'woocommerce_order_items',
			'itemmeta' => 'woocommerce_order_itemmeta',
			'hpos'     => 'wc_orders',
			'stats'    => 'wc_order_stats',
			'product'  => 'wc_order_product_lookup',
			'tax'      => 'wc_order_tax_lookup',
			'coupon'   => 'wc_order_coupon_lookup',
		) as $key => $short ) {
			$name = $wpdb->prefix . $short;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) === $name ) {
				$out[ $key ] = $name;
			}
		}
		return $out;
	}

	/**
	 * Leftover rows whose order no longer exists. Capped per kind, so one click stays quick.
	 * "No order" means no row in the posts table and none in the custom order tables. Where the custom order
	 * tables do not exist, the posts table stands in for them, which only repeats the first check.
	 *
	 * @return array<string,int> kind => count
	 */
	public static function previewOrphans(): array {
		global $wpdb;
		$t   = self::tables();
		$wo  = $t['hpos'] ?? $wpdb->posts;
		$cap = self::ORPHAN_CAP;
		$out = array();
		if ( isset( $t['items'] ) ) {
			$out['order items'] = min( $cap, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM (SELECT 1 FROM %i x WHERE NOT EXISTS (SELECT 1 FROM %i wp WHERE wp.ID = x.order_id) AND NOT EXISTS (SELECT 1 FROM %i wo WHERE wo.id = x.order_id) LIMIT %d) c', $t['items'], $wpdb->posts, $wo, $cap ) ) );
		}
		if ( isset( $t['itemmeta'], $t['items'] ) ) {
			$out['order item details'] = min( $cap, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM (SELECT 1 FROM %i m LEFT JOIN %i i ON i.order_item_id = m.order_item_id WHERE i.order_item_id IS NULL OR (NOT EXISTS (SELECT 1 FROM %i wp WHERE wp.ID = i.order_id) AND NOT EXISTS (SELECT 1 FROM %i wo WHERE wo.id = i.order_id)) LIMIT %d) c', $t['itemmeta'], $t['items'], $wpdb->posts, $wo, $cap ) ) );
		}
		$out['order notes'] = min( $cap, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM (SELECT 1 FROM %i x WHERE x.comment_type = 'order_note' AND NOT EXISTS (SELECT 1 FROM %i wp WHERE wp.ID = x.comment_post_ID) AND NOT EXISTS (SELECT 1 FROM %i wo WHERE wo.id = x.comment_post_ID) LIMIT %d) c", $wpdb->comments, $wpdb->posts, $wo, $cap ) ) );
		foreach ( array(
			'stats'   => 'analytics order rows',
			'product' => 'analytics product rows',
			'tax'     => 'analytics tax rows',
			'coupon'  => 'analytics coupon rows',
		) as $key => $label ) {
			if ( isset( $t[ $key ] ) ) {
				$out[ $label ] = min( $cap, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM (SELECT 1 FROM %i x WHERE NOT EXISTS (SELECT 1 FROM %i wp WHERE wp.ID = x.order_id) AND NOT EXISTS (SELECT 1 FROM %i wo WHERE wo.id = x.order_id) LIMIT %d) c', $t[ $key ], $wpdb->posts, $wo, $cap ) ) );
			}
		}
		return array_filter( $out );
	}

	/**
	 * Deletes those leftovers, at most 2,000 of each kind. Refuses if the numbers moved since they were shown.
	 *
	 * @return array{ok:bool,reason?:string,deleted:int}
	 */
	public static function deleteOrphans( int $expected ): array {
		global $wpdb;
		$now = array_sum( self::previewOrphans() );
		if ( $now !== $expected ) {
			return array(
				'ok'      => false,
				'reason'  => 'changed',
				'deleted' => 0,
			);
		}
		$t    = self::tables();
		$wo   = $t['hpos'] ?? $wpdb->posts;
		$cap  = self::ORPHAN_CAP;
		$done = 0;
		if ( isset( $t['items'] ) ) {
			$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT x.order_item_id FROM %i x WHERE NOT EXISTS (SELECT 1 FROM %i wp WHERE wp.ID = x.order_id) AND NOT EXISTS (SELECT 1 FROM %i wo WHERE wo.id = x.order_id) LIMIT %d', $t['items'], $wpdb->posts, $wo, $cap ) ) );
			$done += self::deleteIds( $t['items'], 'order_item_id', $ids );
		}
		if ( isset( $t['itemmeta'], $t['items'] ) ) {
			$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT m.meta_id FROM %i m LEFT JOIN %i i ON i.order_item_id = m.order_item_id WHERE i.order_item_id IS NULL OR (NOT EXISTS (SELECT 1 FROM %i wp WHERE wp.ID = i.order_id) AND NOT EXISTS (SELECT 1 FROM %i wo WHERE wo.id = i.order_id)) LIMIT %d', $t['itemmeta'], $t['items'], $wpdb->posts, $wo, $cap ) ) );
			$done += self::deleteIds( $t['itemmeta'], 'meta_id', $ids );
		}
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT x.comment_ID FROM %i x WHERE x.comment_type = 'order_note' AND NOT EXISTS (SELECT 1 FROM %i wp WHERE wp.ID = x.comment_post_ID) AND NOT EXISTS (SELECT 1 FROM %i wo WHERE wo.id = x.comment_post_ID) LIMIT %d", $wpdb->comments, $wpdb->posts, $wo, $cap ) ) );
		if ( $ids ) {
			$done += self::deleteIds( $wpdb->commentmeta, 'comment_id', $ids );
			$done += self::deleteIds( $wpdb->comments, 'comment_ID', $ids );
		}
		foreach ( array( 'stats', 'product', 'tax', 'coupon' ) as $key ) {
			if ( ! isset( $t[ $key ] ) ) {
				continue;
			}
			$pk = $wpdb->get_row( $wpdb->prepare( "SHOW KEYS FROM %i WHERE Key_name = 'PRIMARY'", $t[ $key ] ), ARRAY_A );
			if ( empty( $pk['Column_name'] ) ) {
				continue;
			}
			// The first column of the primary key is what the rows are listed and deleted by.
			$col   = (string) $pk['Column_name'];
			$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT x.%i FROM %i x WHERE NOT EXISTS (SELECT 1 FROM %i wp WHERE wp.ID = x.order_id) AND NOT EXISTS (SELECT 1 FROM %i wo WHERE wo.id = x.order_id) LIMIT %d', $col, $t[ $key ], $wpdb->posts, $wo, $cap ) ) );
			$done += self::deleteIds( $t[ $key ], $col, $ids );
		}
		if ( $done > 0 ) {
			ActionLog::add( 'woo_orphans', $done, 'Deleted leftover rows of WooCommerce orders that no longer exist.' );
		}
		delete_transient( WooOrders::CACHE );
		return array(
			'ok'      => true,
			'deleted' => $done,
		);
	}

	/** @param list<int> $ids */
	private static function deleteIds( string $table, string $column, array $ids ): int {
		global $wpdb;
		if ( ! $ids ) {
			return 0;
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE %i IN ({$marks})", array_merge( array( $table, $column ), $ids ) ) );
	}
}
