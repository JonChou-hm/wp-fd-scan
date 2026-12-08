<?php
/**
 * Retail products and stock (4.14.0).
 *
 * Products are sold together with a visit at checkout in the staff app. Each
 * sale adds a line to the visit's order and takes the quantity off stock in
 * the same database transaction as the payment, so a failed checkout never
 * leaves stock or the order half changed. Every stock change is kept in a
 * movement log (sale, restock, correction).
 *
 * @package Yatoon_Booking_System
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class YATOON_Products {

	const SCHEMA        = '1';
	const SCHEMA_OPTION = 'yatoon_products_schema';
	const PAGE          = 'yatoon-products';
	const CAPABILITY    = 'yatoon_manage_commerce';
	const NONCE         = 'yatoon_products';
	const MAX_LINES     = 20;

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 24 );
		add_action( 'admin_post_yatoon_product_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_yatoon_product_stock', array( __CLASS__, 'handle_stock' ) );
		add_action( 'admin_post_yatoon_product_archive', array( __CLASS__, 'handle_archive' ) );
	}

	public static function products_table() {
		global $wpdb;
		return $wpdb->prefix . 'yatoon_products';
	}

	public static function moves_table() {
		global $wpdb;
		return $wpdb->prefix . 'yatoon_stock_moves';
	}

	/** Create or update the tables once per schema revision. */
	public static function maybe_install() {
		if ( self::SCHEMA === get_option( self::SCHEMA_OPTION, '' ) ) {
			return true;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset  = $wpdb->get_charset_collate();
		$products = self::products_table();
		$moves    = self::moves_table();
		dbDelta( "CREATE TABLE {$products} (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			name varchar(190) NOT NULL,
			sku varchar(64) NOT NULL DEFAULT '',
			price decimal(10,2) NOT NULL DEFAULT 0.00,
			track_stock tinyint(1) NOT NULL DEFAULT 1,
			stock int NOT NULL DEFAULT 0,
			low_stock int NOT NULL DEFAULT 0,
			is_active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime DEFAULT NULL,
			updated_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY is_active (is_active)
		) ENGINE=InnoDB {$charset};" );
		dbDelta( "CREATE TABLE {$moves} (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			product_id bigint(20) NOT NULL,
			qty_change int NOT NULL,
			stock_after int DEFAULT NULL,
			reason varchar(20) NOT NULL DEFAULT 'adjust',
			order_id bigint(20) DEFAULT NULL,
			booking_id bigint(20) DEFAULT NULL,
			amount decimal(10,2) NOT NULL DEFAULT 0.00,
			tax decimal(10,2) NOT NULL DEFAULT 0.00,
			reference varchar(80) DEFAULT NULL,
			note varchar(255) DEFAULT NULL,
			created_by bigint(20) DEFAULT NULL,
			created_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY product_id (product_id),
			KEY order_id (order_id),
			KEY reference (reference)
		) ENGINE=InnoDB {$charset};" );
		$ok = class_exists( 'YATOON_Schema_Verifier' ) ? YATOON_Schema_Verifier::tables_exist( array( 'yatoon_products', 'yatoon_stock_moves' ) ) : true;
		if ( $ok ) {
			update_option( self::SCHEMA_OPTION, self::SCHEMA, false );
		}
		return $ok;
	}

	public static function ready() {
		return self::SCHEMA === get_option( self::SCHEMA_OPTION, '' );
	}

	/** Products the staff app can sell. */
	public static function sellable() {
		if ( ! self::ready() ) {
			return array();
		}
		$table = self::products_table();
		$rows  = (array) yatoon_db_get_results( "SELECT id, name, price, track_stock, stock FROM {$table} WHERE is_active = 1 ORDER BY name LIMIT 300" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
		return array_map( static function ( $row ) {
			return array(
				'id'    => (int) $row->id,
				'name'  => (string) $row->name,
				'price' => round( (float) $row->price, 2 ),
				'stock' => $row->track_stock ? (int) $row->stock : null,
			);
		}, $rows );
	}

	/**
	 * Clean the product lines a checkout sent: array of { id, qty }.
	 *
	 * @return array<int,int> product id => quantity
	 */
	public static function clean_lines( $lines ) {
		$clean = array();
		foreach ( array_slice( (array) $lines, 0, self::MAX_LINES ) as $line ) {
			$id  = absint( is_array( $line ) ? ( $line['id'] ?? 0 ) : 0 );
			$qty = absint( is_array( $line ) ? ( $line['qty'] ?? 0 ) : 0 );
			if ( $id && $qty > 0 ) {
				$clean[ $id ] = min( 999, ( $clean[ $id ] ?? 0 ) + $qty );
			}
		}
		return $clean;
	}

	/** Price the exact quantities using the same rules as the final sale. */
	public static function quote( $products ) {
		$items = array();
		$total = 0.0;
		foreach ( self::clean_lines( $products ) as $product_id => $qty ) {
			$line = self::price_line( $product_id, $qty );
			if ( is_wp_error( $line ) ) {
				return $line;
			}
			$items[ $product_id ] = $line['total'];
			$total += $line['total'];
		}
		return array( 'items' => (object) $items, 'total' => round( $total, 2 ) );
	}

	private static function price_line( $product_id, $qty, $lock = false ) {
		global $wpdb;
		$table   = self::products_table();
		$suffix  = $lock ? ' FOR UPDATE' : '';
		$product = yatoon_db_get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d{$suffix}", $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name and fixed lock clause.
		if ( ! $product || ! $product->is_active ) {
			return new WP_Error( 'yatoon_product_missing', __( 'A product in this checkout is no longer for sale. Refresh and try again.', 'yatoon-booking-system' ) );
		}
		if ( $product->track_stock && (int) $product->stock < $qty ) {
			return new WP_Error( 'yatoon_product_stock', sprintf(
				/* translators: 1: product name, 2: quantity in stock. */
				__( 'Only %2$d of %1$s left in stock.', 'yatoon-booking-system' ),
				$product->name,
				max( 0, (int) $product->stock )
			) );
		}
		$amount    = round( (float) $product->price * $qty, 2 );
		$breakdown = class_exists( 'YATOON_Tax' ) ? YATOON_Tax::breakdown( $amount ) : array( 'gross' => $amount, 'tax' => 0.0 );
		return array( 'product' => $product, 'total' => (float) $breakdown['gross'], 'tax' => (float) $breakdown['tax'] );
	}

	/**
	 * Add products to an order inside the caller's open transaction.
	 *
	 * Locks each product row, checks stock, writes the order lines, takes the
	 * quantity off stock and logs the movement. The caller commits or rolls
	 * back. Returns the amount added to the order.
	 *
	 * @param array<int,int> $lines product id => quantity.
	 * @return array|WP_Error { total, tax }
	 */
	public static function add_to_order( $order_id, $booking_id, array $lines, $reference ) {
		global $wpdb;
		if ( ! $lines ) {
			return array( 'total' => 0.0, 'tax' => 0.0 );
		}
		if ( ! self::ready() ) {
			return new WP_Error( 'yatoon_products', __( 'Products are not set up yet.', 'yatoon-booking-system' ) );
		}
		$products = self::products_table();
		$moves    = self::moves_table();
		$items    = $wpdb->prefix . 'yatoon_order_items';
		$total    = 0.0;
		$tax      = 0.0;
		ksort( $lines );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table names only.
		foreach ( $lines as $product_id => $qty ) {
			$priced = self::price_line( $product_id, $qty, true );
			if ( is_wp_error( $priced ) ) {
				return $priced;
			}
			$product  = $priced['product'];
			$line     = $priced['total'];
			$line_tax = $priced['tax'];
			$name      = $qty > 1 ? sprintf( '%s × %d', $product->name, $qty ) : $product->name;
			if ( false === yatoon_db_insert( $items, array( 'order_id' => $order_id, 'booking_id' => $booking_id ?: null, 'item_type' => 'product', 'name' => substr( $name, 0, 190 ), 'quantity' => $qty, 'unit_price' => round( (float) $product->price, 2 ), 'line_total' => $line ) ) ) {
				return new WP_Error( 'yatoon_products', __( 'The products could not be added. Please try again.', 'yatoon-booking-system' ) );
			}
			$after = $product->track_stock ? (int) $product->stock - $qty : null;
			if ( $product->track_stock && false === yatoon_db_query( $wpdb->prepare( "UPDATE {$products} SET stock = stock - %d, updated_at = %s WHERE id = %d", $qty, current_time( 'mysql' ), $product_id ) ) ) {
				return new WP_Error( 'yatoon_products', __( 'The stock could not be updated. Please try again.', 'yatoon-booking-system' ) );
			}
			if ( false === yatoon_db_insert( $moves, array( 'product_id' => $product_id, 'qty_change' => -$qty, 'stock_after' => $after, 'reason' => 'sale', 'order_id' => $order_id, 'booking_id' => $booking_id ?: null, 'amount' => $line, 'tax' => $line_tax, 'reference' => substr( (string) $reference, 0, 80 ), 'created_by' => get_current_user_id() ?: null, 'created_at' => current_time( 'mysql' ) ) ) ) {
				return new WP_Error( 'yatoon_products', __( 'The stock could not be updated. Please try again.', 'yatoon-booking-system' ) );
			}
			$total += $line;
			$tax   += $line_tax;
		}
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array( 'total' => round( $total, 2 ), 'tax' => round( $tax, 2 ) );
	}

	/** Product sale movements on the order, with quantities already returned. */
	public static function returnable_sales( $order_id ) {
		if ( ! self::ready() ) {
			return array();
		}
		global $wpdb;
		$moves = self::moves_table();
		$products = self::products_table();
		return (array) yatoon_db_get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names.
			"SELECT s.id, s.product_id, p.name, p.track_stock, -s.qty_change AS sold,
			        COALESCE(SUM(r.qty_change),0) AS returned, s.amount
			   FROM {$moves} s
			   JOIN {$products} p ON p.id=s.product_id
			   LEFT JOIN {$moves} r ON r.order_id=s.order_id AND r.reason IN ('return_stock','return_no_stock')
			                       AND r.reference LIKE CONCAT(%s,s.id)
			  WHERE s.order_id=%d AND s.reason='sale'
			  GROUP BY s.id,s.product_id,p.name,p.track_stock,s.qty_change,s.amount
			  ORDER BY s.id",
			'refund:%:sale:',
			$order_id
		) );
	}

	/** Record the physical return against an already settled refund. */
	public static function record_return( $order_id, $refund_id, array $quantities, array $restock ) {
		global $wpdb;
		$failure = new WP_Error( 'yatoon_return_failed', __( 'The product return could not be saved. Try again.', 'yatoon-booking-system' ) );
		$orders   = $wpdb->prefix . 'yatoon_orders';
		$payments = $wpdb->prefix . 'yatoon_payments';
		$products = self::products_table();
		$moves    = self::moves_table();
		$ready    = YATOON_Reliability::transactional( array( $orders, $payments, $products, $moves ) );
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		if ( false === yatoon_db_query( 'START TRANSACTION' ) ) {
			return $failure;
		}
		$done = false;
		try {
			// Lock the order first, as the manual refund path does, then lock its refund.
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal table names.
			$order = yatoon_db_get_var( $wpdb->prepare( "SELECT id FROM {$orders} WHERE id=%d FOR UPDATE", $order_id ) );
			$refund = yatoon_db_get_var( $wpdb->prepare(
				"SELECT -amount FROM {$payments} WHERE id=%d AND order_id=%d AND payment_type='refund'
				 AND amount<0 AND COALESCE(provider_status,'') IN ('','succeeded','completed','approved','recorded') FOR UPDATE",
				$refund_id, $order_id
			) );
			if ( ! $order || ! $refund ) {
				return new WP_Error( 'yatoon_return_refund', __( 'Select a completed refund from this order.', 'yatoon-booking-system' ) );
			}
			$ref = 'refund:' . $refund_id . ':sale:';
			$previous = yatoon_db_get_var( $wpdb->prepare(
				"SELECT id FROM {$moves} WHERE order_id=%d AND reason IN ('return_stock','return_no_stock') AND reference LIKE %s LIMIT 1",
				$order_id, $wpdb->esc_like( $ref ) . '%'
			) );
			if ( $wpdb->last_error ) {
				return $failure;
			}
			if ( $previous ) {
				return new WP_Error( 'yatoon_return_duplicate', __( 'A product return is already recorded for this refund.', 'yatoon-booking-system' ) );
			}
			$sales = array();
			foreach ( self::returnable_sales( $order_id ) as $sale ) {
				$sales[ (int) $sale->id ] = $sale;
			}
			if ( $wpdb->last_error ) {
				return $failure;
			}
			$lines = array();
			foreach ( $quantities as $sale_id => $raw_qty ) {
				if ( (string) (int) $sale_id !== (string) $sale_id || ! is_scalar( $raw_qty ) || ! preg_match( '/^\d*$/D', (string) $raw_qty ) ) {
					return new WP_Error( 'yatoon_return_quantity', __( 'Enter a whole number for each returned product.', 'yatoon-booking-system' ) );
				}
				$qty = (int) $raw_qty;
				if ( ! $qty ) {
					continue;
				}
				$sale = $sales[ (int) $sale_id ] ?? null;
				if ( ! $sale || $qty > (int) $sale->sold - (int) $sale->returned ) {
					return new WP_Error( 'yatoon_return_quantity', __( 'The return exceeds the available quantity on this order.', 'yatoon-booking-system' ) );
				}
				// Cumulative rounding assigns any remaining cent to the final unit.
				$unit = 100 * (float) $sale->amount / (int) $sale->sold;
				$cents = (int) round( $unit * ( (int) $sale->returned + $qty ) ) - (int) round( $unit * (int) $sale->returned );
				$lines[] = array( 'sale' => $sale, 'qty' => $qty, 'cents' => $cents, 'restock' => isset( $restock[ $sale_id ] ) );
			}
			if ( ! $lines ) {
				return new WP_Error( 'yatoon_return_empty', __( 'Enter the quantity of at least one returned product.', 'yatoon-booking-system' ) );
			}
			if ( array_sum( array_column( $lines, 'cents' ) ) > (int) round( 100 * (float) $refund ) ) {
				return new WP_Error( 'yatoon_return_amount', __( 'The returned products exceed the amount of this refund.', 'yatoon-booking-system' ) );
			}
			usort( $lines, static function ( $left, $right ) {
				return (int) $left['sale']->product_id <=> (int) $right['sale']->product_id;
			} );
			$now = current_time( 'mysql' );
			foreach ( $lines as $line ) {
				$sale = $line['sale'];
				$after = null;
				if ( $line['restock'] ) {
					$product = yatoon_db_get_row( $wpdb->prepare( "SELECT stock,track_stock FROM {$products} WHERE id=%d FOR UPDATE", $sale->product_id ) );
					if ( ! $product || ! $product->track_stock ) {
						return new WP_Error( 'yatoon_return_stock', __( 'Stock tracking is disabled for a selected product. Record that return without restocking.', 'yatoon-booking-system' ) );
					}
					$after = (int) $product->stock + $line['qty'];
					if ( false === yatoon_db_update( $products, array( 'stock' => $after, 'updated_at' => $now ), array( 'id' => $sale->product_id ) ) ) {
						return $failure;
					}
				}
				// For a non-restocked return, qty_change counts returned units for reporting and stock_after stays null.
				if ( false === yatoon_db_insert( $moves, array(
					'product_id'  => $sale->product_id,
					'order_id'    => $order_id,
					'qty_change'  => $line['qty'],
					'amount'      => $line['cents'] / 100,
					'stock_after' => $after,
					'reason'      => $line['restock'] ? 'return_stock' : 'return_no_stock',
					'reference'   => $ref . $sale->id,
					'created_by'  => get_current_user_id() ?: null,
					'created_at'  => $now,
				) ) ) {
					return $failure;
				}
			}
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$done = false !== yatoon_db_query( 'COMMIT' );
			return $done ? true : $failure;
		} finally {
			if ( ! $done ) {
				yatoon_db_query( 'ROLLBACK' );
			}
		}
	}


	/** Tax on products sold on an order, so order rebuilds keep it. */
	public static function order_tax( $order_id ) {
		if ( ! self::ready() ) {
			return 0.0;
		}
		global $wpdb;
		$moves = self::moves_table();
		return round( (float) yatoon_db_get_var( $wpdb->prepare( "SELECT COALESCE(SUM(tax),0) FROM {$moves} WHERE order_id = %d AND reason = 'sale'", $order_id ) ), 2 ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
	}

	/* ------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	private static function can() {
		return class_exists( 'YATOON_Access' ) ? YATOON_Access::can( self::CAPABILITY ) : current_user_can( 'manage_options' );
	}

	public static function add_menu() {
		add_submenu_page( 'yatoon-booking-system', __( 'Products & stock', 'yatoon-booking-system' ), __( 'Products & stock', 'yatoon-booking-system' ), self::CAPABILITY, self::PAGE, array( __CLASS__, 'render' ) ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Yatoon owns this capability.
	}

	private static function guard( $action ) {
		if ( ! self::can() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'yatoon-booking-system' ), 403 );
		}
		check_admin_referer( self::NONCE . '_' . $action );
		self::maybe_install();
	}

	private static function back( $code, $product_id = 0 ) {
		wp_safe_redirect( add_query_arg( array_filter( array( 'page' => self::PAGE, 'yatoon_notice' => $code, 'product' => $product_id ?: null ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function handle_save() {
		self::guard( 'save' );
		global $wpdb;
		$id    = absint( $_POST['product_id'] ?? 0 );
		$name  = substr( sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ), 0, 190 );
		$price = round( max( 0, (float) wp_unslash( $_POST['price'] ?? 0 ) ), 2 );
		if ( '' === $name ) {
			self::back( 'name' );
		}
		$data = array(
			'name'        => $name,
			'sku'         => substr( sanitize_text_field( wp_unslash( $_POST['sku'] ?? '' ) ), 0, 64 ),
			'price'       => $price,
			'track_stock' => empty( $_POST['track_stock'] ) ? 0 : 1,
			'low_stock'   => absint( $_POST['low_stock'] ?? 0 ),
			'updated_at'  => current_time( 'mysql' ),
		);
		if ( $id ) {
			yatoon_db_update( self::products_table(), $data, array( 'id' => $id ) );
			self::back( 'saved', $id );
		}
		$data['stock']      = 0;
		$data['is_active']  = 1;
		$data['created_at'] = current_time( 'mysql' );
		if ( false === yatoon_db_insert( self::products_table(), $data ) ) {
			self::back( 'error' );
		}
		$id      = (int) $wpdb->insert_id;
		$opening = (int) wp_unslash( $_POST['opening_stock'] ?? 0 );
		if ( $opening > 0 ) {
			self::change_stock( $id, $opening, 'restock', __( 'Opening stock', 'yatoon-booking-system' ) );
		}
		self::back( 'added', $id );
	}

	public static function handle_stock() {
		self::guard( 'stock' );
		$id     = absint( $_POST['product_id'] ?? 0 );
		$mode   = sanitize_key( wp_unslash( $_POST['mode'] ?? 'restock' ) );
		$qty    = (int) wp_unslash( $_POST['qty'] ?? 0 );
		$note   = substr( sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) ), 0, 200 );
		if ( ! $id ) {
			self::back( 'error' );
		}
		if ( 'count' === $mode ) {
			global $wpdb;
			$current = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT stock FROM ' . self::products_table() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery -- internal table name.
			$result  = self::change_stock( $id, max( 0, $qty ) - $current, 'count', $note, max( 0, $qty ) );
		} else {
			$result = 0 !== $qty ? self::change_stock( $id, $qty, 'restock' === $mode ? 'restock' : 'adjust', $note ) : true;
		}
		self::back( is_wp_error( $result ) ? 'error' : 'stock', $id );
	}

	public static function handle_archive() {
		self::guard( 'archive' );
		$id     = absint( $_POST['product_id'] ?? 0 );
		$active = empty( $_POST['activate'] ) ? 0 : 1;
		if ( $id ) {
			yatoon_db_update( self::products_table(), array( 'is_active' => $active, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
		}
		self::back( $active ? 'restored' : 'archived' );
	}

	/**
	 * Change stock by $delta (or set it to $absolute for a stock count) and log it.
	 *
	 * @return true|WP_Error
	 */
	public static function change_stock( $product_id, $delta, $reason, $note = '', $absolute = null ) {
		global $wpdb;
		$products = self::products_table();
		if ( false === yatoon_db_query( 'START TRANSACTION' ) ) {
			return new WP_Error( 'yatoon_products', __( 'The stock could not be updated. Please try again.', 'yatoon-booking-system' ) );
		}
		$done = false;
		try {
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table names only.
			$product = yatoon_db_get_row( $wpdb->prepare( "SELECT * FROM {$products} WHERE id = %d FOR UPDATE", $product_id ) );
			if ( ! $product ) {
				return new WP_Error( 'yatoon_product_missing', __( 'Product not found.', 'yatoon-booking-system' ) );
			}
			$after = null === $absolute ? (int) $product->stock + (int) $delta : (int) $absolute;
			$delta = $after - (int) $product->stock;
			if ( false === yatoon_db_query( $wpdb->prepare( "UPDATE {$products} SET stock = %d, updated_at = %s WHERE id = %d", $after, current_time( 'mysql' ), $product_id ) )
				|| false === yatoon_db_insert( self::moves_table(), array( 'product_id' => $product_id, 'qty_change' => $delta, 'stock_after' => $after, 'reason' => sanitize_key( $reason ), 'note' => $note, 'created_by' => get_current_user_id() ?: null, 'created_at' => current_time( 'mysql' ) ) ) ) {
				return new WP_Error( 'yatoon_products', __( 'The stock could not be updated. Please try again.', 'yatoon-booking-system' ) );
			}
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$done = false !== yatoon_db_query( 'COMMIT' );
			return $done ? true : new WP_Error( 'yatoon_products', __( 'The stock could not be updated. Please try again.', 'yatoon-booking-system' ) );
		} finally {
			if ( ! $done ) {
				yatoon_db_query( 'ROLLBACK' );
			}
		}
	}

	private static function notice_text( $code ) {
		$map = array(
			'added'    => array( 'success', __( 'Product added.', 'yatoon-booking-system' ) ),
			'saved'    => array( 'success', __( 'Product saved.', 'yatoon-booking-system' ) ),
			'stock'    => array( 'success', __( 'Stock updated.', 'yatoon-booking-system' ) ),
			'archived' => array( 'success', __( 'Product hidden from checkout.', 'yatoon-booking-system' ) ),
			'restored' => array( 'success', __( 'Product is for sale again.', 'yatoon-booking-system' ) ),
			'name'     => array( 'error', __( 'Enter a product name.', 'yatoon-booking-system' ) ),
			'error'    => array( 'error', __( 'Something went wrong. Please try again.', 'yatoon-booking-system' ) ),
		);
		return $map[ $code ] ?? null;
	}

	public static function render() {
		if ( ! self::can() ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'yatoon-booking-system' ) );
		}
		self::maybe_install();
		global $wpdb;
		$products = self::products_table();
		$moves    = self::moves_table();
		$show_all = ! empty( $_GET['archived'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter.
		$rows     = (array) yatoon_db_get_results( "SELECT * FROM {$products}" . ( $show_all ? '' : ' WHERE is_active = 1' ) . ' ORDER BY is_active DESC, name' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
		$edit_id  = absint( $_GET['product'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$edit     = $edit_id ? yatoon_db_get_row( $wpdb->prepare( "SELECT * FROM {$products} WHERE id = %d", $edit_id ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
		$since    = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS + (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS ) );
		$sales    = array();
		foreach ( (array) yatoon_db_get_results( $wpdb->prepare( "SELECT product_id, SUM(-qty_change) AS qty, SUM(amount) AS amount FROM {$moves} WHERE reason = 'sale' AND created_at >= %s GROUP BY product_id", $since ) ) as $sale ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name.
			$sales[ (int) $sale->product_id ] = $sale;
		}
		$notice = self::notice_text( sanitize_key( wp_unslash( $_GET['yatoon_notice'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$money  = static function ( $amount ) {
			return class_exists( 'YATOON_Tax' ) ? YATOON_Tax::format_money( $amount ) : number_format_i18n( $amount, 2 );
		};
		?>
		<div class="wrap sbs-admin-page yatoon-products">
			<h1><?php esc_html_e( 'Products & stock', 'yatoon-booking-system' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Products you sell at the front desk, such as nail oil or polish. Staff add them to a visit at checkout in the staff app; stock goes down automatically.', 'yatoon-booking-system' ); ?></p>
			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice[0] ); ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
			<?php endif; ?>
			<style>.yatoon-products .yp-grid{display:grid;grid-template-columns:minmax(0,2fr) minmax(280px,1fr);gap:18px;align-items:start}.yatoon-products .yp-panel{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:18px}.yatoon-products .yp-panel h2{margin-top:0;font-size:15px}.yatoon-products label{display:block;font-weight:600;margin:10px 0 4px}.yatoon-products .yp-panel input[type=text],.yatoon-products .yp-panel input[type=number],.yatoon-products .yp-panel select{width:100%}.yatoon-products .num{text-align:right}.yatoon-products .yp-low{color:#b32d2e;font-weight:600}.yatoon-products .yp-inline{display:flex;gap:6px;align-items:center;flex-wrap:wrap}.yatoon-products .yp-inline input[type=number]{width:80px}@media(max-width:960px){.yatoon-products .yp-grid{grid-template-columns:1fr}}</style>
			<div class="yp-grid">
				<div class="yp-panel">
					<h2><?php esc_html_e( 'Products', 'yatoon-booking-system' ); ?></h2>
					<?php if ( ! $rows ) : ?>
						<p><?php esc_html_e( 'No products yet. Add the first one on the right.', 'yatoon-booking-system' ); ?></p>
					<?php else : ?>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Product', 'yatoon-booking-system' ); ?></th><th class="num"><?php esc_html_e( 'Price', 'yatoon-booking-system' ); ?></th><th class="num"><?php esc_html_e( 'In stock', 'yatoon-booking-system' ); ?></th><th class="num"><?php esc_html_e( 'Sold (30 days)', 'yatoon-booking-system' ); ?></th><th></th></tr></thead>
						<tbody>
						<?php foreach ( $rows as $row ) : $sold = $sales[ (int) $row->id ] ?? null; $low = $row->track_stock && (int) $row->stock <= (int) $row->low_stock; ?>
							<tr<?php echo $row->is_active ? '' : ' style="opacity:.55"'; ?>>
								<td><strong><?php echo esc_html( $row->name ); ?></strong><?php echo '' !== $row->sku ? '<br><small>' . esc_html( $row->sku ) . '</small>' : ''; ?></td>
								<td class="num"><?php echo esc_html( $money( (float) $row->price ) ); ?></td>
								<td class="num<?php echo $low ? ' yp-low' : ''; ?>"><?php echo $row->track_stock ? esc_html( number_format_i18n( (int) $row->stock ) ) . ( $low ? ' · ' . esc_html__( 'Low', 'yatoon-booking-system' ) : '' ) : '—'; ?></td>
								<td class="num"><?php echo $sold ? esc_html( number_format_i18n( (int) $sold->qty ) . ' · ' . $money( (float) $sold->amount ) ) : '—'; ?></td>
								<td class="num"><a href="<?php echo esc_url( add_query_arg( array( 'page' => self::PAGE, 'product' => (int) $row->id ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Edit', 'yatoon-booking-system' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php endif; ?>
					<p><a href="<?php echo esc_url( add_query_arg( array( 'page' => self::PAGE, 'archived' => $show_all ? null : 1 ), admin_url( 'admin.php' ) ) ); ?>"><?php echo $show_all ? esc_html__( 'Hide products not for sale', 'yatoon-booking-system' ) : esc_html__( 'Show products not for sale', 'yatoon-booking-system' ); ?></a></p>
				</div>
				<div>
					<div class="yp-panel">
						<h2><?php echo $edit ? esc_html__( 'Edit product', 'yatoon-booking-system' ) : esc_html__( 'Add product', 'yatoon-booking-system' ); ?></h2>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( self::NONCE . '_save' ); ?>
							<input type="hidden" name="action" value="yatoon_product_save">
							<input type="hidden" name="product_id" value="<?php echo esc_attr( $edit ? $edit->id : 0 ); ?>">
							<label for="yp-name"><?php esc_html_e( 'Name', 'yatoon-booking-system' ); ?></label>
							<input type="text" id="yp-name" name="name" required maxlength="190" value="<?php echo esc_attr( $edit ? $edit->name : '' ); ?>">
							<label for="yp-price"><?php esc_html_e( 'Price', 'yatoon-booking-system' ); ?></label>
							<input type="number" id="yp-price" name="price" min="0" step="0.01" required value="<?php echo esc_attr( $edit ? $edit->price : '' ); ?>">
							<p class="description"><?php esc_html_e( 'Sales tax follows your tax settings, the same way as services.', 'yatoon-booking-system' ); ?></p>
							<label for="yp-sku"><?php esc_html_e( 'SKU or barcode (optional)', 'yatoon-booking-system' ); ?></label>
							<input type="text" id="yp-sku" name="sku" maxlength="64" value="<?php echo esc_attr( $edit ? $edit->sku : '' ); ?>">
							<label><input type="checkbox" name="track_stock" value="1" <?php checked( $edit ? (int) $edit->track_stock : 1, 1 ); ?>> <?php esc_html_e( 'Track stock', 'yatoon-booking-system' ); ?></label>
							<label for="yp-low"><?php esc_html_e( 'Warn when stock is at or below', 'yatoon-booking-system' ); ?></label>
							<input type="number" id="yp-low" name="low_stock" min="0" step="1" value="<?php echo esc_attr( $edit ? $edit->low_stock : 2 ); ?>">
							<?php if ( ! $edit ) : ?>
								<label for="yp-open"><?php esc_html_e( 'Opening stock', 'yatoon-booking-system' ); ?></label>
								<input type="number" id="yp-open" name="opening_stock" min="0" step="1" value="0">
							<?php endif; ?>
							<p><button type="submit" class="button button-primary"><?php echo $edit ? esc_html__( 'Save product', 'yatoon-booking-system' ) : esc_html__( 'Add product', 'yatoon-booking-system' ); ?></button>
							<?php if ( $edit ) : ?> <a class="button" href="<?php echo esc_url( add_query_arg( 'page', self::PAGE, admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'yatoon-booking-system' ); ?></a><?php endif; ?></p>
						</form>
					</div>
					<?php if ( $edit ) : ?>
					<div class="yp-panel" style="margin-top:18px">
						<h2><?php esc_html_e( 'Stock', 'yatoon-booking-system' ); ?></h2>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( self::NONCE . '_stock' ); ?>
							<input type="hidden" name="action" value="yatoon_product_stock">
							<input type="hidden" name="product_id" value="<?php echo esc_attr( $edit->id ); ?>">
							<div class="yp-inline">
								<select name="mode" aria-label="<?php esc_attr_e( 'Stock change', 'yatoon-booking-system' ); ?>">
									<option value="restock"><?php esc_html_e( 'Received (add)', 'yatoon-booking-system' ); ?></option>
									<option value="adjust"><?php esc_html_e( 'Correction (+/-)', 'yatoon-booking-system' ); ?></option>
									<option value="count"><?php esc_html_e( 'Counted (set to)', 'yatoon-booking-system' ); ?></option>
								</select>
								<input type="number" name="qty" step="1" required aria-label="<?php esc_attr_e( 'Quantity', 'yatoon-booking-system' ); ?>">
							</div>
							<label for="yp-note"><?php esc_html_e( 'Note (optional)', 'yatoon-booking-system' ); ?></label>
							<input type="text" id="yp-note" name="note" maxlength="200">
							<p><button type="submit" class="button"><?php esc_html_e( 'Update stock', 'yatoon-booking-system' ); ?></button></p>
						</form>
						<?php $history = (array) yatoon_db_get_results( $wpdb->prepare( "SELECT * FROM {$moves} WHERE product_id = %d ORDER BY id DESC LIMIT 15", $edit->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table name. ?>
						<?php if ( $history ) : ?>
						<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Date', 'yatoon-booking-system' ); ?></th><th><?php esc_html_e( 'Change', 'yatoon-booking-system' ); ?></th><th class="num"><?php esc_html_e( 'After', 'yatoon-booking-system' ); ?></th></tr></thead><tbody>
							<?php
							$reasons = array( 'sale' => __( 'Sold', 'yatoon-booking-system' ), 'return_stock' => __( 'Returned to stock', 'yatoon-booking-system' ), 'return_no_stock' => __( 'Returned without restocking', 'yatoon-booking-system' ), 'restock' => __( 'Received', 'yatoon-booking-system' ), 'adjust' => __( 'Correction', 'yatoon-booking-system' ), 'count' => __( 'Counted', 'yatoon-booking-system' ) );
							foreach ( $history as $move ) :
								?>
							<tr><td><?php echo esc_html( mysql2date( get_option( 'date_format' ), $move->created_at ) ); ?></td><td><?php echo esc_html( ( $reasons[ $move->reason ] ?? $move->reason ) . ' ' . ( $move->qty_change > 0 ? '+' : '' ) . (int) $move->qty_change . ( $move->note ? ' · ' . $move->note : '' ) ); ?></td><td class="num"><?php echo null === $move->stock_after ? '—' : esc_html( (int) $move->stock_after ); ?></td></tr>
							<?php endforeach; ?>
						</tbody></table>
						<?php endif; ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:14px">
							<?php wp_nonce_field( self::NONCE . '_archive' ); ?>
							<input type="hidden" name="action" value="yatoon_product_archive">
							<input type="hidden" name="product_id" value="<?php echo esc_attr( $edit->id ); ?>">
							<input type="hidden" name="activate" value="<?php echo $edit->is_active ? '' : '1'; ?>">
							<button type="submit" class="button-link"><?php echo $edit->is_active ? esc_html__( 'Stop selling this product', 'yatoon-booking-system' ) : esc_html__( 'Sell this product again', 'yatoon-booking-system' ); ?></button>
						</form>
					</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}
}
