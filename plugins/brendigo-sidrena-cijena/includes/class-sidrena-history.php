<?php
/**
 * Sidrena source file.
 *
 * @package Sidrena
 * @author Brendigo
 * @link https://brendigo.com/sidrene-cijene/
 * @see https://brendigo.com/
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce price history and the frozen reference used for a price-reduction
 * campaign. The history is intentionally longer than 30 days so that a future
 * reduction can be calculated from the price state that was valid at the start
 * of the statutory look-back window.
 */
final class Sidrena_History {
	private static $instance;
	private static $pending_meta_products = array();

	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function hooks() {
		add_action( 'woocommerce_update_product', array( $this, 'capture_product' ), 20 );
		add_action( 'woocommerce_update_product_variation', array( $this, 'capture_product' ), 20 );
		add_action( 'sidrena_daily_generation', array( $this, 'daily_snapshot' ), 5 );
		add_action( 'sidrena_history_seed', array( $this, 'seed_history' ) );
		add_action( 'wc_product_start_scheduled_sale', array( $this, 'capture_scheduled_sale_start' ), 20 );
		add_action( 'wc_product_end_scheduled_sale', array( $this, 'capture_scheduled_sale_end' ), 20 );
		add_action( 'added_post_meta', array( $this, 'capture_price_meta_change' ), 20, 4 );
		add_action( 'updated_post_meta', array( $this, 'capture_price_meta_change' ), 20, 4 );
		add_action( 'deleted_post_meta', array( $this, 'capture_price_meta_change' ), 20, 4 );
		add_action( 'shutdown', array( $this, 'flush_price_meta_changes' ), 5 );
	}


	public function capture_price_meta_change( $meta_id, $object_id, $meta_key, $meta_value ) {
		unset( $meta_id, $meta_value );
		if ( 'yes' !== Sidrena_Utils::settings()['track_price_history'] || ! Sidrena_Utils::is_woocommerce_active() ) {
			return;
		}

		$tracked = array( '_regular_price', '_sale_price', '_price', '_sale_price_dates_from', '_sale_price_dates_to', '_tax_class', '_tax_status' );
		if ( ! in_array( $meta_key, $tracked, true ) ) {
			return;
		}

		$object_id = absint( $object_id );
		if ( ! $object_id || ! in_array( get_post_type( $object_id ), array( 'product', 'product_variation' ), true ) ) {
			return;
		}
		self::$pending_meta_products[ $object_id ] = true;
	}

	public function flush_price_meta_changes() {
		if ( empty( self::$pending_meta_products ) || ! Sidrena_Utils::is_woocommerce_active() ) {
			return;
		}

		$ids = array_keys( self::$pending_meta_products );
		self::$pending_meta_products = array();
		foreach ( $ids as $product_id ) {
			$this->capture_product( absint( $product_id ), 'price-meta-change' );
		}
		Sidrena_Pricelist::queue_regeneration();
	}


	public function capture_scheduled_sale_start( $product_id ) {
		$this->capture_product( $product_id, 'scheduled-sale-start' );
		Sidrena_Pricelist::queue_regeneration();
	}

	public function capture_scheduled_sale_end( $product_id ) {
		$this->capture_product( $product_id, 'scheduled-sale-end' );
		Sidrena_Pricelist::queue_regeneration();
	}

	public function capture_product( $product_id, $source = 'save' ) {
		$settings = Sidrena_Utils::settings();
		if ( 'yes' !== $settings['track_price_history'] || ! Sidrena_Utils::is_woocommerce_active() ) {
			return;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}

		$parent_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		$var_id    = $product->is_type( 'variation' ) ? $product->get_id() : 0;
		$this->insert_if_changed(
			$parent_id,
			$var_id,
			$product->get_price( 'edit' ),
			$product->get_regular_price( 'edit' ),
			$product->get_sale_price( 'edit' ),
			$source
		);

		$this->sync_sale_reference( $product );
	}

	private function insert_if_changed( $product_id, $variation_id, $price, $regular, $sale, $source ) {
		global $wpdb;
		$table = $wpdb->prefix . 'sidrena_price_history';
		$key   = $variation_id ? 'variation_id' : 'product_id';
		$id    = $variation_id ? $variation_id : $product_id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned WooCommerce price-history table requires direct bounded CRUD.
		$last  = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT price, regular_price, sale_price FROM %i WHERE %i = %d ORDER BY recorded_at DESC, id DESC LIMIT 1",
				$table,
				$key,
				$id
			),
			ARRAY_A
		);

		$price   = '' === $price ? null : (float) $price;
		$regular = '' === $regular ? null : (float) $regular;
		$sale    = '' === $sale ? null : (float) $sale;
		if (
			$last
			&& $this->same_numeric_value( $last['price'], $price )
			&& $this->same_numeric_value( $last['regular_price'], $regular )
			&& $this->same_numeric_value( $last['sale_price'], $sale )
		) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned WooCommerce price-history table requires direct bounded CRUD.
		$wpdb->insert(
			$table,
			array(
				'product_id'    => $product_id,
				'variation_id'  => $variation_id,
				'price'         => $price,
				'regular_price' => $regular,
				'sale_price'    => $sale,
				'recorded_at'   => current_time( 'mysql' ),
				'source'        => sanitize_key( $source ),
			),
			array( '%d', '%d', '%f', '%f', '%f', '%s', '%s' )
		);
	}

	private function same_numeric_value( $stored, $current ) {
		if ( null === $current ) {
			return null === $stored || '' === $stored;
		}
		if ( null === $stored || '' === $stored ) {
			return false;
		}
		return abs( (float) $stored - (float) $current ) < 0.000001;
	}

	/**
	 * Freeze the lowest pre-reduction price when a new sale starts. The frozen
	 * value remains stable for one uninterrupted reduction campaign.
	 */
	private function sync_sale_reference( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$id        = $product->get_id();
		$is_sale   = $product->is_on_sale( 'edit' );
		$was_sale  = 'yes' === get_post_meta( $id, '_sidrena_sale_active', true );
		$exemption = sanitize_key( (string) get_post_meta( $id, '_sidrena_sale_reference_exemption', true ) );

		if ( ! $is_sale ) {
			if ( $was_sale ) {
				delete_post_meta( $id, '_sidrena_sale_reference_price' );
				delete_post_meta( $id, '_sidrena_sale_reference_source' );
				delete_post_meta( $id, '_sidrena_sale_reference_started_at' );
				delete_post_meta( $id, '_sidrena_sale_reference_coverage_from' );
			}
			update_post_meta( $id, '_sidrena_sale_active', 'no' );
			return;
		}

		update_post_meta( $id, '_sidrena_sale_active', 'yes' );
		if ( $was_sale && get_post_meta( $id, '_sidrena_sale_reference_source', true ) ) {
			return;
		}

		$start = $this->sale_start_datetime( $product );
		update_post_meta( $id, '_sidrena_sale_reference_started_at', $start->format( 'Y-m-d H:i:s' ) );

		if ( in_array( $exemption, array( 'perishable', 'fast_expiry' ), true ) ) {
			update_post_meta( $id, '_sidrena_sale_reference_source', 'exempt' );
			delete_post_meta( $id, '_sidrena_sale_reference_price' );
			return;
		}

		$manual = Sidrena_Utils::decimal( get_post_meta( $id, '_sidrena_lowest_30_manual', true ) );
		if ( '' !== $manual ) {
			update_post_meta( $id, '_sidrena_sale_reference_price', $manual );
			update_post_meta( $id, '_sidrena_sale_reference_source', 'manual' );
			return;
		}

		$calculated = $this->calculate_lowest_before( $product, $start );
		if ( $calculated['ready'] ) {
			update_post_meta( $id, '_sidrena_sale_reference_price', Sidrena_Utils::decimal( $calculated['price'] ) );
			update_post_meta( $id, '_sidrena_sale_reference_source', 'auto' );
			update_post_meta( $id, '_sidrena_sale_reference_coverage_from', $calculated['coverage_from'] );
			return;
		}

		delete_post_meta( $id, '_sidrena_sale_reference_price' );
		update_post_meta( $id, '_sidrena_sale_reference_source', 'incomplete' );
		if ( ! empty( $calculated['coverage_from'] ) ) {
			update_post_meta( $id, '_sidrena_sale_reference_coverage_from', $calculated['coverage_from'] );
		}
	}

	private function sale_start_datetime( $product ) {
		$from = $product->get_date_on_sale_from( 'edit' );
		if ( $from instanceof WC_DateTime ) {
			try {
				return new DateTimeImmutable( $from->date( 'Y-m-d H:i:s' ), wp_timezone() );
			} catch ( Exception $e ) {
				// Fall through to the current WordPress time.
			}
		}
		return new DateTimeImmutable( 'now', wp_timezone() );
	}

	/**
	 * Calculate the lowest effective price in the 30 days immediately preceding
	 * the campaign. We require a known price state at or before the beginning of
	 * the window; otherwise the plugin reports an incomplete history rather than
	 * inventing a legal reference value.
	 */
	private function calculate_lowest_before( $product, DateTimeImmutable $start ) {
		global $wpdb;
		$table = $wpdb->prefix . 'sidrena_price_history';
		$id    = $product->get_id();
		$key   = $product->is_type( 'variation' ) ? 'variation_id' : 'product_id';
		$window_start = $start->modify( '-30 days' );
		$start_sql    = $start->format( 'Y-m-d H:i:s' );
		$window_sql   = $window_start->format( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned WooCommerce price-history table requires direct bounded CRUD.
		$baseline = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT price, recorded_at FROM %i WHERE %i = %d AND recorded_at <= %s ORDER BY recorded_at DESC, id DESC LIMIT 1",
				$table,
				$key,
				$id,
				$window_sql
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned WooCommerce price-history table requires direct bounded CRUD.
		$first = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MIN(recorded_at) FROM %i WHERE %i = %d",
				$table,
				$key,
				$id
			)
		);

		if ( ! $baseline || null === $baseline['price'] || '' === $baseline['price'] ) {
			return array(
				'ready'         => false,
				'price'         => '',
				'coverage_from' => $first ? sanitize_text_field( $first ) : '',
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned WooCommerce price-history table requires direct bounded CRUD.
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT price FROM %i WHERE %i = %d AND recorded_at > %s AND recorded_at < %s AND price IS NOT NULL ORDER BY recorded_at ASC, id ASC",
				$table,
				$key,
				$id,
				$window_sql,
				$start_sql
			)
		);

		$values = array( (float) $baseline['price'] );
		foreach ( is_array( $rows ) ? $rows : array() as $value ) {
			if ( '' !== $value && null !== $value ) {
				$values[] = (float) $value;
			}
		}

		return array(
			'ready'         => ! empty( $values ),
			'price'         => empty( $values ) ? '' : min( $values ),
			'coverage_from' => sanitize_text_field( $baseline['recorded_at'] ),
		);
	}

	/**
	 * Public status object for front-end display and admin diagnostics.
	 */
	public static function sale_reference( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return array( 'status' => 'not_applicable', 'price' => '', 'source' => '' );
		}

		$id        = $product->get_id();
		$exemption = sanitize_key( (string) get_post_meta( $id, '_sidrena_sale_reference_exemption', true ) );
		if ( in_array( $exemption, array( 'perishable', 'fast_expiry' ), true ) ) {
			return array( 'status' => 'exempt', 'price' => '', 'source' => $exemption );
		}
		if ( ! $product->is_on_sale() ) {
			return array( 'status' => 'not_applicable', 'price' => '', 'source' => '' );
		}

		$manual = Sidrena_Utils::decimal( get_post_meta( $id, '_sidrena_lowest_30_manual', true ) );
		if ( '' !== $manual ) {
			return array( 'status' => 'ready', 'price' => (float) $manual, 'source' => 'manual' );
		}

		$source = sanitize_key( (string) get_post_meta( $id, '_sidrena_sale_reference_source', true ) );
		$price  = Sidrena_Utils::decimal( get_post_meta( $id, '_sidrena_sale_reference_price', true ) );
		if ( 'auto' === $source && '' !== $price ) {
			return array( 'status' => 'ready', 'price' => (float) $price, 'source' => 'auto' );
		}

		return array(
			'status'        => 'incomplete',
			'price'         => '',
			'source'        => $source ?: 'incomplete',
			'coverage_from' => sanitize_text_field( (string) get_post_meta( $id, '_sidrena_sale_reference_coverage_from', true ) ),
		);
	}


	public static function recent_changes( $limit = 5 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'sidrena_price_history';
		$limit = min( 20, max( 1, absint( $limit ) ) );
		$scan  = max( 120, $limit * 30 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned WooCommerce price-history table requires direct bounded CRUD.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, product_id, variation_id, price, recorded_at
				FROM %i
				WHERE price IS NOT NULL
				ORDER BY id DESC
				LIMIT %d",
				$table,
				$scan
			),
			ARRAY_A
		);

		$newest  = array();
		$changes = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$item_id = absint( $row['variation_id'] ) ?: absint( $row['product_id'] );
			if ( ! $item_id ) {
				continue;
			}
			$key = ( absint( $row['variation_id'] ) ? 'v:' : 'p:' ) . $item_id;

			if ( ! isset( $newest[ $key ] ) ) {
				$newest[ $key ] = $row;
				continue;
			}

			$new = $newest[ $key ];
			if ( abs( (float) $new['price'] - (float) $row['price'] ) < 0.000001 ) {
				$newest[ $key ] = $row;
				continue;
			}

			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $item_id ) : null;
			$name    = $product ? $product->get_name() : get_the_title( $item_id );
			$changes[] = array(
				'item_id'     => $item_id,
				/* translators: %d: WooCommerce product or variation ID. */
				'name'        => $name ? wp_strip_all_tags( $name ) : sprintf( __( 'Stavka #%d', 'brendigo-sidrena-cijena' ), $item_id ),
				'old_price'   => (float) $row['price'],
				'new_price'   => (float) $new['price'],
				'recorded_at' => sanitize_text_field( $new['recorded_at'] ),
				'change_pct'  => 0.0 !== (float) $row['price'] ? ( ( (float) $new['price'] - (float) $row['price'] ) / (float) $row['price'] ) * 100 : 0,
				'kind'        => 'product',
			);
			unset( $newest[ $key ] );

			if ( count( $changes ) >= $limit ) {
				break;
			}
		}

		return $changes;
	}

	public static function latest_series( $days = 30 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'sidrena_price_history';
		$days  = min( 90, max( 7, absint( $days ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned WooCommerce price-history table requires direct bounded CRUD.
		$latest = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT product_id, variation_id, price, recorded_at
				FROM %i
				WHERE price IS NOT NULL
				ORDER BY id DESC LIMIT 1",
				$table
			),
			ARRAY_A
		);

		if ( ! $latest ) {
			return array();
		}

		$item_id   = absint( $latest['variation_id'] ) ?: absint( $latest['product_id'] );
		$cutoff_dt = new DateTimeImmutable( '-' . $days . ' days', wp_timezone() );
		$cutoff    = $cutoff_dt->format( 'Y-m-d H:i:s' );

		if ( absint( $latest['variation_id'] ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned WooCommerce price-history table requires direct bounded CRUD.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT price, recorded_at FROM %i
					WHERE variation_id = %d AND price IS NOT NULL AND recorded_at >= %s
					ORDER BY recorded_at ASC, id ASC",
					$table,
					absint( $latest['variation_id'] ),
					$cutoff
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned WooCommerce price-history table requires direct bounded CRUD.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT price, recorded_at FROM %i
					WHERE product_id = %d AND variation_id = 0 AND price IS NOT NULL AND recorded_at >= %s
					ORDER BY recorded_at ASC, id ASC",
					$table,
					absint( $latest['product_id'] ),
					$cutoff
				),
				ARRAY_A
			);
		}

		if ( empty( $rows ) ) {
			$rows = array( $latest );
		}

		$points = array();
		foreach ( $rows as $row ) {
			$points[] = array(
				'price'       => (float) $row['price'],
				'recorded_at' => sanitize_text_field( $row['recorded_at'] ),
			);
		}

		$prices  = wp_list_pluck( $points, 'price' );
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $item_id ) : null;
		$name    = $product ? $product->get_name() : get_the_title( $item_id );
		$first   = reset( $prices );
		$current = end( $prices );

		return array(
			'item_id'    => $item_id,
			/* translators: %d: WooCommerce product or variation ID. */
			'name'       => $name ? wp_strip_all_tags( $name ) : sprintf( __( 'Stavka #%d', 'brendigo-sidrena-cijena' ), $item_id ),
			'current'    => (float) $current,
			'minimum'    => (float) min( $prices ),
			'maximum'    => (float) max( $prices ),
			'change_pct' => 0.0 !== (float) $first ? ( ( (float) $current - (float) $first ) / (float) $first ) * 100 : 0,
			'points'     => $points,
			'days'       => $days,
		);
	}

	public static function count_rows() {
		global $wpdb;
		$table = $wpdb->prefix . 'sidrena_price_history';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Count from plugin-owned WooCommerce price-history table.
		return absint( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) );
	}

	public function daily_snapshot() {
		$settings = Sidrena_Utils::settings();
		if ( 'yes' !== $settings['track_price_history'] || ! Sidrena_Utils::is_woocommerce_active() ) {
			return;
		}

		foreach ( $this->catalog_item_ids() as $id ) {
			$this->capture_product( $id, 'daily' );
		}
		$this->prune_history();
	}

	public function seed_history() {
		$settings = Sidrena_Utils::settings();
		if ( 'yes' !== $settings['track_price_history'] || ! Sidrena_Utils::is_woocommerce_active() ) {
			return;
		}
		foreach ( $this->catalog_item_ids() as $id ) {
			$this->capture_product( $id, 'seed' );
		}
		update_option( 'sidrena_history_seeded_at', current_time( 'mysql' ), false );
	}

	private function catalog_item_ids() {
		$page = 1;
		do {
			$query = new WC_Product_Query(
				array(
					'limit'   => 100,
					'page'    => $page,
					'status'  => array( 'publish' ),
					'return'  => 'objects',
					'orderby' => 'ID',
					'order'   => 'ASC',
				)
			);
			$products = $query->get_products();
			foreach ( $products as $product ) {
				if ( $product->is_type( 'variable' ) ) {
					foreach ( $product->get_children() as $variation_id ) {
						yield absint( $variation_id );
					}
				} else {
					yield absint( $product->get_id() );
				}
			}
			++$page;
		} while ( count( $products ) === 100 );
	}

	private function prune_history() {
		global $wpdb;
		$table  = $wpdb->prefix . 'sidrena_price_history';
		$cutoff = wp_date( 'Y-m-d H:i:s', time() - ( 400 * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned WooCommerce price-history table requires direct bounded CRUD.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM %i WHERE recorded_at < %s",
				$table,
				$cutoff
			)
		);
	}
}
