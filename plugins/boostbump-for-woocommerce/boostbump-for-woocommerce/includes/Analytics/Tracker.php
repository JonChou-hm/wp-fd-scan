<?php
/**
 * Analytics and Revenue Tracker.
 *
 * @package SuiteWaveLabs\BoostBump
 */

namespace SuiteWaveLabs\BoostBump\Analytics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Tracker
 */
class Tracker {

	/**
	 * Option name storing the installed database schema version.
	 */
	const DB_VERSION_OPTION = 'boostbump_db_version';

	/**
	 * Session key holding the offers already counted for this customer.
	 */
	const SESSION_KEY = 'boostbump_counted';

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Hook into order completion to track revenue.
		add_action( 'woocommerce_order_status_processing', array( $this, 'track_order_completion' ), 10, 1 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'track_order_completion' ), 10, 1 );

		// Remove revenue again if the order is cancelled, refunded or fails.
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'untrack_order' ), 10, 1 );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'untrack_order' ), 10, 1 );
		add_action( 'woocommerce_order_status_failed', array( $this, 'untrack_order' ), 10, 1 );

		// AJAX endpoint for tracking impressions (throttled).
		add_action( 'wp_ajax_boostbump_track_impression', array( $this, 'ajax_track_impression' ) );
		add_action( 'wp_ajax_nopriv_boostbump_track_impression', array( $this, 'ajax_track_impression' ) );

		// Count views/acceptances again for the customer's next purchase.
		add_action( 'woocommerce_cart_emptied', array( $this, 'reset_session_counts' ) );
	}

	/**
	 * Ensure the analytics table exists after upgrades or multisite site creation.
	 */
	public static function maybe_create_tables() {
		if ( BOOSTBUMP_VERSION !== get_option( self::DB_VERSION_OPTION, '' ) ) {
			self::create_tables();
		}
	}

	/**
	 * Get table name.
	 *
	 * @return string
	 */
	public static function get_table_name() {
		global $wpdb;
		return $wpdb->prefix . 'boostbump_stats';
	}

	/**
	 * Create database table on plugin activation or on-demand.
	 */
	public static function create_tables() {
		global $wpdb;

		$table_name      = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			offer_id bigint(20) unsigned NOT NULL,
			event_type varchar(30) NOT NULL,
			order_id bigint(20) unsigned DEFAULT 0,
			revenue decimal(10,2) DEFAULT '0.00',
			created_at datetime DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY offer_id (offer_id),
			KEY event_type (event_type),
			KEY created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		update_option( self::DB_VERSION_OPTION, BOOSTBUMP_VERSION );
	}

	/**
	 * Record an impression (offer shown), once per offer per shopping session.
	 *
	 * @param int $offer_id Offer ID.
	 */
	public static function record_impression( $offer_id ) {
		self::record_event( $offer_id, 'impression' );
	}

	/**
	 * Record an acceptance (offer added to cart), once per offer per shopping session.
	 *
	 * @param int $offer_id Offer ID.
	 */
	public static function record_accepted( $offer_id ) {
		self::record_event( $offer_id, 'accepted' );
	}

	/**
	 * Write an impression/accepted event, de-duplicated per shopping session.
	 *
	 * The de-duplication is reset when the cart is emptied (e.g. after an
	 * order is placed), so a returning customer's next purchase is counted.
	 *
	 * @param int    $offer_id Offer ID.
	 * @param string $type     'impression' or 'accepted'.
	 */
	private static function record_event( $offer_id, $type ) {
		$offer_id = absint( $offer_id );
		if ( ! $offer_id || ! in_array( $type, array( 'impression', 'accepted' ), true ) ) {
			return;
		}

		if ( function_exists( 'WC' ) && WC()->session ) {
			$counted = WC()->session->get( self::SESSION_KEY );
			$counted = is_array( $counted ) ? $counted : array();
			if ( ! empty( $counted[ $type ][ $offer_id ] ) ) {
				return;
			}
			$counted[ $type ][ $offer_id ] = 1;
			WC()->session->set( self::SESSION_KEY, $counted );
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			self::get_table_name(),
			array(
				'offer_id'   => $offer_id,
				'event_type' => $type,
				'revenue'    => 0.00,
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%f', '%s' )
		);
	}

	/**
	 * Start counting again once the cart is emptied (after an order or manually).
	 */
	public function reset_session_counts() {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION_KEY, null );
		}
	}

	/**
	 * AJAX handler for logging impressions.
	 */
	public function ajax_track_impression() {
		check_ajax_referer( 'boostbump_checkout_nonce', 'nonce' );

		$offer_id = isset( $_POST['offer_id'] ) ? absint( wp_unslash( $_POST['offer_id'] ) ) : 0;
		if ( \SuiteWaveLabs\BoostBump\Offers::is_active( $offer_id ) ) {
			self::record_impression( $offer_id );
		}

		wp_send_json_success();
	}

	/**
	 * Track completed orders containing a bump item (100% HPOS compliant).
	 *
	 * @param int $order_id Order ID.
	 */
	public function track_order_completion( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// HPOS compliant deduplication check.
		if ( $order->get_meta( '_boostbump_tracked' ) ) {
			return;
		}

		global $wpdb;
		$has_bump = false;

		foreach ( $order->get_items() as $item ) {
			$offer_id = $item->get_meta( '_boostbump_offer_id' );
			if ( $offer_id ) {
				$line_total = floatval( $item->get_total() );

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->insert(
					self::get_table_name(),
					array(
						'offer_id'   => absint( $offer_id ),
						'event_type' => 'order_completed',
						'order_id'   => $order->get_id(),
						'revenue'    => $line_total,
						'created_at' => current_time( 'mysql', true ),
					),
					array( '%d', '%s', '%d', '%f', '%s' )
				);

				$has_bump = true;
			}
		}

		if ( $has_bump ) {
			$order->update_meta_data( '_boostbump_tracked', 1 );
			$order->save();
		}
	}

	/**
	 * Remove the revenue of an order that was cancelled, refunded or failed.
	 *
	 * @param int $order_id Order ID.
	 */
	public function untrack_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->get_meta( '_boostbump_tracked' ) ) {
			return;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete(
			self::get_table_name(),
			array(
				'order_id'   => $order->get_id(),
				'event_type' => 'order_completed',
			),
			array( '%d', '%s' )
		);

		$order->delete_meta_data( '_boostbump_tracked' );
		$order->save();
	}

	/**
	 * Per-offer performance.
	 *
	 * @param int $days Number of days (0 = all time).
	 * @return array[] Rows keyed by offer ID: impressions, accepted, orders, revenue, conversion_rate.
	 */
	public static function get_offer_stats( $days = 30 ) {
		global $wpdb;
		$table = self::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array();
		}

		$days       = absint( $days );
		$since_date = $days > 0 ? gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) ) : '1970-01-01 00:00:00';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT offer_id,
					COUNT(CASE WHEN event_type = 'impression' THEN 1 END) AS impressions,
					COUNT(CASE WHEN event_type = 'accepted' THEN 1 END) AS accepted,
					COUNT(DISTINCT CASE WHEN event_type = 'order_completed' THEN order_id END) AS orders,
					COALESCE(SUM(CASE WHEN event_type = 'order_completed' THEN revenue ELSE 0 END), 0) AS revenue
				FROM %i
				WHERE created_at >= %s
				GROUP BY offer_id
				ORDER BY revenue DESC",
				$table,
				$since_date
			),
			ARRAY_A
		);

		$stats = array();
		foreach ( (array) $rows as $row ) {
			$impressions = absint( $row['impressions'] );
			$orders      = absint( $row['orders'] );

			$stats[ absint( $row['offer_id'] ) ] = array(
				'impressions'     => $impressions,
				'accepted'        => absint( $row['accepted'] ),
				'orders'          => $orders,
				'revenue'         => (float) $row['revenue'],
				'conversion_rate' => $impressions > 0 ? min( 100.0, round( ( $orders / $impressions ) * 100, 1 ) ) : 0.0,
			);
		}

		return $stats;
	}

	/**
	 * Get overall aggregated analytics summary using single optimized query.
	 *
	 * @param int $days Number of days (0 = all time).
	 * @return array
	 */
	public static function get_summary( $days = 30 ) {
		global $wpdb;
		$table = self::get_table_name();

		// Check if table exists yet.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array(
				'revenue'         => 0.00,
				'orders'          => 0,
				'impressions'     => 0,
				'accepted'        => 0,
				'conversion_rate' => 0.0,
			);
		}

		$days = absint( $days );

		if ( $days > 0 ) {
			$since_date = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT 
						COALESCE(SUM(CASE WHEN event_type = 'order_completed' THEN revenue ELSE 0 END), 0) AS revenue,
						COUNT(DISTINCT CASE WHEN event_type = 'order_completed' THEN order_id END) AS orders,
						COUNT(CASE WHEN event_type = 'impression' THEN 1 END) AS impressions,
						COUNT(CASE WHEN event_type = 'accepted' THEN 1 END) AS accepted
					FROM %i
					WHERE created_at >= %s",
					$table,
					$since_date
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT 
						COALESCE(SUM(CASE WHEN event_type = 'order_completed' THEN revenue ELSE 0 END), 0) AS revenue,
						COUNT(DISTINCT CASE WHEN event_type = 'order_completed' THEN order_id END) AS orders,
						COUNT(CASE WHEN event_type = 'impression' THEN 1 END) AS impressions,
						COUNT(CASE WHEN event_type = 'accepted' THEN 1 END) AS accepted
					FROM %i",
					$table
				),
				ARRAY_A
			);
		}

		$revenue     = isset( $row['revenue'] ) ? floatval( $row['revenue'] ) : 0.00;
		$orders      = isset( $row['orders'] ) ? absint( $row['orders'] ) : 0;
		$impressions = isset( $row['impressions'] ) ? absint( $row['impressions'] ) : 0;
		$accepted    = isset( $row['accepted'] ) ? absint( $row['accepted'] ) : 0;

		// Realistic conversion rate: orders with bump / impressions (capped at 100%).
		$rate = ( $impressions > 0 ) ? min( 100.0, round( ( $orders / $impressions ) * 100, 1 ) ) : 0.0;

		return array(
			'revenue'         => $revenue,
			'orders'          => $orders,
			'impressions'     => $impressions,
			'accepted'        => $accepted,
			'conversion_rate' => $rate,
		);
	}
}
