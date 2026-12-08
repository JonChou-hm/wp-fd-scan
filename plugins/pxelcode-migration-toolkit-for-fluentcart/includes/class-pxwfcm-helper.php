<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared helpers used by every migrator: money conversion, the
 * source-ID -> FluentCart-ID map (keeps re-runs idempotent, same
 * pattern FluentCart's own EDD migrator uses), and a small logger.
 */
class PXWFCM_Helper {

	/** Convert a decimal WooCommerce amount into FluentCart's integer cents. */
	public static function to_cents( $amount ) {
		return (int) round( ( (float) $amount ) * 100 );
	}

	/** FluentCart custom table name, e.g. table('orders') => wp_fct_orders */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'fct_' . $name;
	}

	/**
	 * Look up a previously migrated record. Returns the FluentCart ID
	 * or 0 if this source record hasn't been migrated yet.
	 */
	public static function get_mapped_id( $entity, $source_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'pxwfcm_id_map';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table, name built from $wpdb->prefix (not user input); identifiers can't be passed through %s placeholders; each call is a one-off migration lookup, not worth a cache layer.
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT target_id FROM {$table} WHERE entity = %s AND source_id = %d",
				$entity,
				$source_id
			)
		);
		return $id ? (int) $id : 0;
	}

	/** Record (or update) a source_id -> target_id mapping. No-op during dry run — a simulated run must never make a real run think something's already migrated. */
	public static function set_mapped_id( $entity, $source_id, $target_id, $extra = '' ) {
		if ( PXWFCM_Writer::is_dry_run() ) {
			return;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'pxwfcm_id_map';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table, name built from $wpdb->prefix (not user input); identifiers can't be passed through %s placeholders.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (entity, source_id, target_id, extra, created_at)
				 VALUES (%s, %d, %d, %s, %s)
				 ON DUPLICATE KEY UPDATE target_id = VALUES(target_id), extra = VALUES(extra)",
				$entity,
				$source_id,
				$target_id,
				$extra,
				current_time( 'mysql' )
			)
		);
	}

	/** Fetch a mapped extra value (used to stash e.g. an email against a customer map row). */
	public static function get_mapped_extra( $entity, $source_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'pxwfcm_id_map';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table, name built from $wpdb->prefix (not user input); identifiers can't be passed through %s placeholders.
		return $wpdb->get_var(
			$wpdb->prepare(
				"SELECT extra FROM {$table} WHERE entity = %s AND source_id = %d",
				$entity,
				$source_id
			)
		);
	}

	/** How many source records of this entity have been migrated so far. */
	public static function count_mapped( $entity ) {
		global $wpdb;
		$table = $wpdb->prefix . 'pxwfcm_id_map';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table, name built from $wpdb->prefix (not user input); identifiers can't be passed through %s placeholders.
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE entity = %s", $entity )
		);
	}

	public static function log( $step, $message, $level = 'info' ) {
		global $wpdb;
		$table = $wpdb->prefix . 'pxwfcm_log';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin log table, name built from $wpdb->prefix (not user input).
		$wpdb->insert(
			$table,
			array(
				'step'       => $step,
				'level'      => $level,
				'message'    => is_string( $message ) ? $message : wp_json_encode( $message ),
				'created_at' => current_time( 'mysql' ),
			)
		);
	}

	public static function get_logs( $limit = 200 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'pxwfcm_log';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin log table, name built from $wpdb->prefix (not user input); log listing is intentionally always fresh, not cached.
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit )
		);
	}

	public static function clear_logs() {
		global $wpdb;
		$table = $wpdb->prefix . 'pxwfcm_log';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Admin-triggered reset of the plugin's own log table; name built from $wpdb->prefix (not user input).
		$wpdb->query( "TRUNCATE TABLE {$table}" );
	}

	/**
	 * Clears id-map rows for specific entities only (e.g. just 'product'
	 * and 'product_variation'), leaving other entities' mappings intact.
	 * Returns the list of source_ids that were removed, so the caller
	 * can also clean up the '_fcart_migrated_id' postmeta it set.
	 */
	public static function reset_entities( array $entities ) {
		global $wpdb;
		$table        = $wpdb->prefix . 'pxwfcm_id_map';
		$placeholders = implode( ',', array_fill( 0, count( $entities ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom plugin table, name built from $wpdb->prefix (not user input); $placeholders is a fixed run of %s tokens, not user input, and is passed through prepare() as the IN() list.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT source_id FROM {$table} WHERE entity IN ({$placeholders})", $entities )
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Same table/placeholders as above.
		$wpdb->query(
			$wpdb->prepare( "DELETE FROM {$table} WHERE entity IN ({$placeholders})", $entities )
		);
		return wp_list_pluck( $rows, 'source_id' );
	}

	/**
	 * Wipes the migration's own bookkeeping (id map + log) so a fresh
	 * run starts clean. Does NOT touch WooCommerce data, and does NOT
	 * delete records already created in FluentCart -- see admin notice.
	 */
	public static function reset_map() {
		global $wpdb;
		$table = $wpdb->prefix . 'pxwfcm_id_map';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Admin-triggered reset of the plugin's own id-map table; name built from $wpdb->prefix (not user input).
		$wpdb->query( "TRUNCATE TABLE {$table}" );
	}

	/** Map a WooCommerce order status to FluentCart's order lifecycle `status` column. */
	public static function map_order_status( $wc_status ) {
		$wc_status = str_replace( 'wc-', '', $wc_status );
		$map       = array(
			'pending'    => 'pending',
			'on-hold'    => 'on-hold',
			'processing' => 'processing',
			'completed'  => 'completed',
			'refunded'   => 'refunded',
			'failed'     => 'failed',
			'cancelled'  => 'failed',
		);
		return isset( $map[ $wc_status ] ) ? $map[ $wc_status ] : 'pending';
	}

	/** Map a WooCommerce order status to FluentCart's `payment_status` column. */
	public static function map_payment_status( $wc_status, $is_partial_refund = false ) {
		$wc_status = str_replace( 'wc-', '', $wc_status );
		if ( 'refunded' === $wc_status ) {
			return $is_partial_refund ? 'partially-refunded' : 'refunded';
		}
		$map = array(
			'pending'    => 'pending',
			'on-hold'    => 'pending',
			'processing' => 'paid',
			'completed'  => 'paid',
			'failed'     => 'failed',
			'cancelled'  => 'failed',
		);
		return isset( $map[ $wc_status ] ) ? $map[ $wc_status ] : 'pending';
	}

	/** Should this WooCommerce order be migrated at all? Mirrors FluentCart's own EDD rule of skipping abandoned/trash. */
	public static function is_real_order_status( $wc_status ) {
		$wc_status = str_replace( 'wc-', '', $wc_status );
		return ! in_array( $wc_status, array( 'trash', 'checkout-draft', 'auto-draft' ), true );
	}

	/** Admin-controlled override: 'auto' trusts WC's Virtual/Downloadable flags, or force 'digital'/'physical'/'service' for every product. */
	public static function get_fulfillment_override() {
		$value = get_option( 'pxwfcm_fulfillment_override', 'auto' );
		return in_array( $value, array( 'auto', 'digital', 'physical', 'service' ), true ) ? $value : 'auto';
	}

	public static function set_fulfillment_override( $value ) {
		update_option( 'pxwfcm_fulfillment_override', $value );
	}

	/** Derive a FluentCart fulfillment_type from a WC_Product (or WC_Product_Variation). Respects the admin override above. */
	public static function fulfillment_type_for_product( $product ) {
		if ( ! $product ) {
			return 'physical';
		}
		// External/Affiliate products just link out — always treat as digital, regardless of the general override.
		if ( method_exists( $product, 'is_type' ) && $product->is_type( 'external' ) ) {
			return 'digital';
		}
		$override = self::get_fulfillment_override();
		if ( 'auto' !== $override ) {
			return $override;
		}
		if ( $product->is_downloadable() ) {
			return 'digital';
		}
		if ( $product->is_virtual() ) {
			return 'service';
		}
		return 'physical';
	}

	/** Translate WooCommerce Subscriptions billing period+interval into FluentCart's single billing_interval token. */
	public static function billing_interval( $period, $interval ) {
		$interval = (int) $interval;
		if ( 'month' === $period ) {
			if ( 3 === $interval ) {
				return 'quarterly';
			}
			if ( 6 === $interval ) {
				return 'half-yearly';
			}
			if ( 1 === $interval ) {
				return 'monthly';
			}
			return 'monthly';
		}
		if ( 'year' === $period ) {
			return 'yearly';
		}
		if ( 'week' === $period ) {
			return 'weekly';
		}
		if ( 'day' === $period ) {
			return 'daily';
		}
		return 'monthly';
	}

	public static function uuid() {
		return function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : sprintf(
			'%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
			wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ),
			wp_rand( 0, 0xffff ),
			wp_rand( 0, 0x0fff ) | 0x4000,
			wp_rand( 0, 0x3fff ) | 0x8000,
			wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff ), wp_rand( 0, 0xffff )
		);
	}
}
