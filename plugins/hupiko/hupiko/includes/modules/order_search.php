<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the order search index is a custom table owned by this plugin (no WP API exists for it); its name comes from $wpdb->prefix and values always go through prepare().

class Hupiko_Order_Search {

	const TABLE      = 'hupiko_order_index';
	const OPT_BUILT  = 'hupiko_orders_search_index_built';
	const OPT_CURSOR = 'hupiko_orders_search_index_progress';
	const OPT_DB_VER = 'hupiko_orders_search_index_db_version';
	const DB_VERSION = '1';
	const DAILY_CRON = 'hupiko_order_index_daily';

	const HPOS_FILTER = 'hupiko_index';

	const RESULT_CAP = 5000;

	const LIVE_MIN_CHARS = 3;

	const LIVE_LIMIT = 10;

	private static $queue = array();

	public static function init() {

		add_action( 'wp_ajax_hupiko_order_index_build', array( __CLASS__, 'ajax_build' ) );

		if ( ! hupiko_on( 'hupiko_orders_search_index' ) ) {

			if ( wp_next_scheduled( self::DAILY_CRON ) ) {
				wp_clear_scheduled_hook( self::DAILY_CRON );
			}

			if ( get_option( self::OPT_BUILT ) ) {
				delete_option( self::OPT_BUILT );
			}
			return;
		}

		add_action( 'init', array( __CLASS__, 'maybe_install' ) );

		add_action( 'woocommerce_new_order', array( __CLASS__, 'queue_order' ) );
		add_action( 'woocommerce_update_order', array( __CLASS__, 'queue_order' ) );
		add_action( 'woocommerce_delete_order', array( __CLASS__, 'delete_row' ) );
		add_action( 'shutdown', array( __CLASS__, 'flush_queue' ) );

		add_action( self::DAILY_CRON, array( __CLASS__, 'run_daily' ) );

		if ( 'yes' !== get_option( self::OPT_BUILT ) ) {
			return;
		}

		add_filter( 'woocommerce_shop_order_search_fields', '__return_empty_array', 999 );
		add_filter( 'woocommerce_shop_order_search_results', array( __CLASS__, 'legacy_results' ), 10, 2 );

		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( __CLASS__, 'hpos_query_args' ) );
		add_filter( 'woocommerce_hpos_generate_where_for_search_filter', array( __CLASS__, 'hpos_where' ), 10, 4 );

		if ( hupiko_on( 'hupiko_orders_search_live' ) ) {
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'live_assets' ) );
			add_action( 'wp_ajax_hupiko_order_search', array( __CLASS__, 'ajax_search' ) );
		}
	}

	private static function table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	public static function maybe_install() {
		if ( self::DB_VERSION !== get_option( self::OPT_DB_VER ) ) {
			self::install_table();
		}
		if ( ! wp_next_scheduled( self::DAILY_CRON ) ) {

			$next = strtotime( 'tomorrow 04:00', current_time( 'timestamp' ) );
			wp_schedule_event( $next - ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ), 'daily', self::DAILY_CRON );
		}
	}

	private static function install_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table_name();

		dbDelta( "CREATE TABLE {$table} (
			order_id bigint(20) unsigned NOT NULL,
			search_text text NOT NULL,
			PRIMARY KEY  (order_id)
		) {$wpdb->get_charset_collate()};" );
		update_option( self::OPT_DB_VER, self::DB_VERSION, false );
	}

	public static function normalize( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}

		$text = remove_accents( $text );
		$text = mb_strtolower( $text, 'UTF-8' );

		$text = preg_replace( '/[^\p{L}\p{N}@.+\-]+/u', ' ', $text );
		return trim( preg_replace( '/ {2,}/', ' ', $text ) );
	}

	public static function phone_core( $phone ) {
		$digits = preg_replace( '/\D+/', '', (string) $phone );
		if ( '' === $digits ) {
			return '';
		}
		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		}
		if ( 12 === strlen( $digits ) && 0 === strpos( $digits, '90' ) ) {
			$digits = substr( $digits, 2 );
		}
		if ( 11 === strlen( $digits ) && '0' === $digits[0] ) {
			$digits = substr( $digits, 1 );
		}
		return $digits;
	}

	public static function tokenize( $term ) {
		$term   = (string) $term;
		$digits = preg_replace( '/\D+/', '', $term );
		if ( strlen( $digits ) >= 7 && ! preg_match( '/\p{L}/u', $term ) ) {
			return array( self::phone_core( $digits ) );
		}
		$norm = self::normalize( $term );
		if ( '' === $norm ) {
			return array();
		}

		return array_slice( explode( ' ', $norm ), 0, 8 );
	}

	public static function queue_order( $order_id ) {
		self::$queue[ absint( $order_id ) ] = true;
	}

	public static function flush_queue() {
		if ( ! self::$queue ) {
			return;
		}
		$ids         = array_keys( self::$queue );
		self::$queue = array();
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order instanceof WC_Order ) {
				self::index_order( $order );
			}
		}
	}

	public static function index_order( WC_Order $order ) {
		global $wpdb;
		$wpdb->replace(
			self::table_name(),
			array(
				'order_id'    => $order->get_id(),
				'search_text' => self::build_search_text( $order ),
			),
			array( '%d', '%s' )
		);
	}

	public static function delete_row( $order_id ) {
		global $wpdb;
		$wpdb->delete( self::table_name(), array( 'order_id' => absint( $order_id ) ), array( '%d' ) );
	}

	public static function build_search_text( WC_Order $order ) {
		global $wpdb;

		$parts = array(
			$order->get_id(),
			$order->get_order_number(),
			$order->get_billing_first_name(),
			$order->get_billing_last_name(),
			$order->get_billing_company(),
			$order->get_billing_address_1(),
			$order->get_billing_address_2(),
			$order->get_billing_city(),
			$order->get_billing_postcode(),
			$order->get_billing_email(),
			$order->get_billing_phone(),
			$order->get_shipping_first_name(),
			$order->get_shipping_last_name(),
			$order->get_shipping_company(),
			$order->get_shipping_address_1(),
			$order->get_shipping_address_2(),
			$order->get_shipping_city(),
			$order->get_shipping_postcode(),
			$order->get_shipping_phone(),
			$order->get_meta( '_billing_neighborhood' ),
			$order->get_meta( '_shipping_neighborhood' ),
			$order->get_meta( '_billing_tax_number' ),
			$order->get_meta( '_billing_tax_office' ),
			$order->get_transaction_id(),
			$order->get_customer_note(),
		);

		foreach ( array( 'billing', 'shipping' ) as $type ) {
			$country = 'billing' === $type ? $order->get_billing_country() : $order->get_shipping_country();
			$state   = 'billing' === $type ? $order->get_billing_state() : $order->get_shipping_state();
			if ( '' === $state ) {
				continue;
			}
			$parts[] = $state;
			$states  = WC()->countries ? WC()->countries->get_states( $country ) : array();
			if ( is_array( $states ) && isset( $states[ $state ] ) ) {
				$parts[] = $states[ $state ];
			}
		}

		$product_ids = array();
		foreach ( $order->get_items() as $item ) {
			$parts[] = $item->get_name();
			if ( is_callable( array( $item, 'get_product_id' ) ) ) {
				$pid = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
				if ( $pid ) {
					$product_ids[] = absint( $pid );
				}
			}
		}
		if ( $product_ids ) {
			$product_ids  = array_values( array_unique( $product_ids ) );
			$placeholders = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );
			$parts        = array_merge( $parts, (array) $wpdb->get_col( $wpdb->prepare(
				"SELECT sku FROM {$wpdb->prefix}wc_product_meta_lookup WHERE product_id IN ({$placeholders}) AND sku <> ''", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholder listesi, değerler prepare'de.
				$product_ids
			) ) );
		}

		$text = self::normalize( implode( ' ', array_filter( array_map( 'strval', $parts ), 'strlen' ) ) );

		foreach ( array( $order->get_billing_phone(), $order->get_shipping_phone() ) as $phone ) {
			$digits = preg_replace( '/\D+/', '', (string) $phone );
			$core   = self::phone_core( $phone );
			foreach ( array_unique( array_filter( array( $digits, $core ) ) ) as $variant ) {
				if ( false === strpos( " {$text} ", " {$variant} " ) ) {
					$text .= ' ' . $variant;
				}
			}
		}

		return $text;
	}

	public static function query_ids( $term ) {
		global $wpdb;
		$tokens = self::tokenize( $term );
		if ( ! $tokens ) {
			return array();
		}
		$where  = array();
		$params = array();
		foreach ( $tokens as $token ) {
			$where[]  = 'search_text LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $token ) . '%';
		}
		$params[] = self::RESULT_CAP;
		$sql      = 'SELECT order_id FROM ' . self::table_name()
			. ' WHERE ' . implode( ' AND ', $where )
			. ' ORDER BY order_id DESC LIMIT %d';
		return array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( $sql, $params ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql yalnız placeholder taşır.
	}

	public static function legacy_results( $order_ids, $term ) {
		return array_unique( array_merge( (array) $order_ids, self::query_ids( $term ) ) );
	}

	public static function hpos_query_args( $args ) {
		if ( ! empty( $args['s'] ) && ( empty( $args['search_filter'] ) || 'all' === $args['search_filter'] ) ) {
			$args['search_filter'] = self::HPOS_FILTER;
		}
		return $args;
	}

	public static function hpos_where( $where, $term, $filter, $query ) {
		if ( self::HPOS_FILTER !== $filter ) {
			return $where;
		}
		global $wpdb;
		$tokens = self::tokenize( $term );
		if ( ! $tokens ) {

			return '1=0';
		}
		$conds = array();
		foreach ( $tokens as $token ) {
			$conds[] = $wpdb->prepare( 'search_text LIKE %s', '%' . $wpdb->esc_like( $token ) . '%' );
		}
		$orders_table = $query->get_table_name( 'orders' );
		return "`{$orders_table}`.id IN ( SELECT order_id FROM " . self::table_name()
			. ' WHERE ' . implode( ' AND ', $conds ) . ' )';
	}

	public static function live_assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'edit-shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}

		$file = HUPIKO_DIR . 'assets/order-search.js';
		$ver  = is_readable( $file ) ? (string) filemtime( $file ) : HUPIKO_VERSION;
		wp_enqueue_script( 'hupiko-order-search', HUPIKO_URL . 'assets/order-search.js', array(), $ver, true );
		wp_localize_script( 'hupiko-order-search', 'HupikoOrderSearch', array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'hupiko-order-search' ),
			'minChars' => self::LIVE_MIN_CHARS,
			'delay'    => 250,
			'i18n'     => array(
				'searching' => __( 'Searching…', 'hupiko' ),
				'noResults' => __( 'No orders found.', 'hupiko' ),
				/* translators: %d: total number of matching orders */
				'viewAll'   => __( 'View all %d results', 'hupiko' ),
				'error'     => __( 'Search failed, press Enter for the normal search.', 'hupiko' ),
			),
		) );

		wp_register_style( 'hupiko-order-search', false, array(), $ver );
		wp_enqueue_style( 'hupiko-order-search' );
		wp_add_inline_style( 'hupiko-order-search', '
			.search-box { position: relative; }
			.hupiko-os-panel {
				position: absolute; top: 100%; right: 0; z-index: 9990;
				min-width: 420px; max-width: 560px; max-height: 60vh; overflow-y: auto;
				background: #fff; border: 1px solid #c3c4c7; border-radius: 4px;
				box-shadow: 0 4px 14px rgba(0,0,0,.14); margin-top: 2px; text-align: left;
			}
			.hupiko-os-row { display: flex; align-items: center; gap: 10px; padding: 8px 12px; cursor: pointer; border-bottom: 1px solid #f0f0f1; }
			.hupiko-os-row:last-child { border-bottom: none; }
			.hupiko-os-row.hupiko-os-active, .hupiko-os-row:hover { background: #f0f6fc; }
			.hupiko-os-main { flex: 1; min-width: 0; }
			.hupiko-os-number { font-weight: 600; color: #2271b1; }
			.hupiko-os-name { color: #50575e; margin-left: 6px; }
			.hupiko-os-meta { color: #787c82; font-size: 12px; margin-top: 2px; }
			.hupiko-os-row .order-status { flex: none; }
			.hupiko-os-foot { display: block; padding: 8px 12px; text-align: center; font-weight: 600; cursor: pointer; color: #2271b1; }
			.hupiko-os-note { padding: 10px 12px; color: #787c82; }
			@media screen and (max-width: 782px) { .hupiko-os-panel { min-width: 0; left: 0; right: 0; } }
		' );
	}

	public static function ajax_search() {
		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'code' => 'forbidden' ), 403 );
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ?? '' ) ), 'hupiko-order-search' ) ) {
			wp_send_json_error( array( 'code' => 'bad_nonce' ), 403 );
		}
		if ( ! hupiko_on( 'hupiko_orders_search_index' ) || ! hupiko_on( 'hupiko_orders_search_live' ) || 'yes' !== get_option( self::OPT_BUILT ) ) {
			wp_send_json_error( array( 'code' => 'disabled' ), 409 );
		}

		$term = trim( sanitize_text_field( wp_unslash( $_POST['term'] ?? '' ) ) );
		if ( mb_strlen( $term ) < self::LIVE_MIN_CHARS ) {
			wp_send_json_error( array( 'code' => 'term_too_short' ), 400 );
		}

		$ids      = self::query_ids( $term );
		$items    = array();
		$statuses = wc_get_order_statuses();
		foreach ( array_slice( $ids, 0, self::LIVE_LIMIT ) as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
			if ( '' === $name ) {
				$name = trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() );
			}
			$status  = $order->get_status();
			$created = $order->get_date_created();
			$items[] = array(
				'id'          => $order->get_id(),
				'number'      => '#' . $order->get_order_number(),
				'name'        => $name,
				'status'      => $status,
				'statusLabel' => isset( $statuses[ 'wc-' . $status ] ) ? $statuses[ 'wc-' . $status ] : wc_get_order_status_name( $status ),
				'date'        => $created ? wc_format_datetime( $created ) : '',
				'total'       => html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ),
				'url'         => $order->get_edit_order_url(),
			);
		}

		wp_send_json_success( array(
			'items' => $items,
			'total' => count( $ids ),
		) );
	}

	private static function next_ids( $cursor, $limit ) {
		global $wpdb;
		if ( self::hpos_enabled() ) {
			return array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}wc_orders
				 WHERE type = 'shop_order' AND status NOT IN ('auto-draft','wc-checkout-draft','checkout-draft')
				 AND id > %d ORDER BY id ASC LIMIT %d",
				$cursor,
				$limit
			) ) );
		}
		return array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts}
			 WHERE post_type = 'shop_order' AND post_status NOT IN ('auto-draft','wc-checkout-draft','checkout-draft')
			 AND ID > %d ORDER BY ID ASC LIMIT %d",
			$cursor,
			$limit
		) ) );
	}

	private static function hpos_enabled() {
		return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	public static function total_orders() {
		global $wpdb;
		if ( self::hpos_enabled() ) {
			return (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders
				 WHERE type = 'shop_order' AND status NOT IN ('auto-draft','wc-checkout-draft','checkout-draft')"
			);
		}
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts}
			 WHERE post_type = 'shop_order' AND post_status NOT IN ('auto-draft','wc-checkout-draft','checkout-draft')"
		);
	}

	public static function indexed_count() {
		global $wpdb;
		if ( self::DB_VERSION !== get_option( self::OPT_DB_VER ) ) {
			return null;
		}
		$table = self::table_name();
		if ( self::hpos_enabled() ) {
			return (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$table} idx
				 INNER JOIN {$wpdb->prefix}wc_orders o ON o.id = idx.order_id
				 WHERE o.type = 'shop_order' AND o.status NOT IN ('auto-draft','wc-checkout-draft','checkout-draft')"
			); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$table} idx
			 INNER JOIN {$wpdb->posts} p ON p.ID = idx.order_id
			 WHERE p.post_type = 'shop_order' AND p.post_status NOT IN ('auto-draft','wc-checkout-draft','checkout-draft')"
		); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	private static function prune_orphans() {
		global $wpdb;
		if ( self::DB_VERSION !== get_option( self::OPT_DB_VER ) ) {
			return;
		}

		$table = self::table_name();
		if ( self::hpos_enabled() ) {
			$wpdb->query(
				"DELETE FROM {$table}
				 WHERE order_id NOT IN (
				   SELECT id FROM {$wpdb->prefix}wc_orders
				   WHERE type = 'shop_order'
				   AND status NOT IN ('auto-draft','wc-checkout-draft','checkout-draft')
				 )"
			); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		} else {
			$wpdb->query(
				"DELETE FROM {$table}
				 WHERE order_id NOT IN (
				   SELECT ID FROM {$wpdb->posts}
				   WHERE post_type = 'shop_order'
				   AND post_status NOT IN ('auto-draft','wc-checkout-draft','checkout-draft')
				 )"
			); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
	}

	public static function ajax_build() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'code' => 'forbidden', 'message' => __( 'You do not have permission to do this.', 'hupiko' ) ), 403 );
		}
		check_ajax_referer( 'hupiko-order-index-build', 'nonce' );

		if ( ! hupiko_on( 'hupiko_orders_search_index' ) ) {
			wp_send_json_error( array( 'code' => 'disabled', 'message' => __( 'Fast order search is turned off; enable and save the setting before building the search list.', 'hupiko' ) ), 409 );
		}

		self::maybe_install();

		if ( isset( $_POST['cursor'] ) ) {
			$cursor = absint( $_POST['cursor'] );
			$done   = absint( $_POST['done'] ?? 0 );
		} else {
			$progress = get_option( self::OPT_CURSOR );
			$cursor   = is_array( $progress ) ? absint( $progress['cursor'] ?? 0 ) : 0;
			$done     = is_array( $progress ) ? absint( $progress['done'] ?? 0 ) : 0;
		}

		$result = self::build_batch( $cursor, $done );

		wp_send_json_success( array(
			'done'        => (int) $result['done'],
			'total'       => self::total_orders(),
			'indexed'     => min( self::total_orders(), max( 0, (int) self::indexed_count() ) ),
			'next_cursor' => $result['next_cursor'],
		) );
	}

	public static function build_batch( $cursor, $done, $budget = 5 ) {
		$start = microtime( true );
		while ( ( microtime( true ) - $start ) < $budget ) {
			$ids = self::next_ids( $cursor, 200 );
			if ( ! $ids ) {

				self::prune_orphans();
				update_option( self::OPT_BUILT, 'yes', false );
				delete_option( self::OPT_CURSOR );
				return array( 'done' => $done, 'next_cursor' => null );
			}
			foreach ( $ids as $id ) {
				$order = wc_get_order( $id );
				if ( $order instanceof WC_Order ) {
					self::index_order( $order );
					++$done;
				}
				$cursor = $id;
			}

			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}

		update_option( self::OPT_CURSOR, array( 'cursor' => $cursor, 'done' => $done ), false );
		return array( 'done' => $done, 'next_cursor' => $cursor );
	}

	public static function run_daily() {
		if ( ! hupiko_on( 'hupiko_orders_search_index' ) ) {
			return;
		}
		$ids = wc_get_orders( array(
			'limit'         => 2000,
			'return'        => 'ids',
			'date_modified' => '>' . ( time() - 2 * DAY_IN_SECONDS ),
		) );
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( $order instanceof WC_Order ) {
				self::index_order( $order );
			}
		}
	}

	public static function settings_fields() {
		if ( 'search' !== Hupiko_Settings::current_section() ) {
			return array();
		}

		return array(
			array(
				'title' => __( 'Order Search', 'hupiko' ),
				'type'  => 'title',
				'id'    => 'hupiko_order_search_section',
				'desc'  => __( 'Speeds up the admin order search with a local search index: customer name, email, phone, address, product names, SKU, transaction ID and order number are all searched from a single indexed table in milliseconds. Searches are Turkish-insensitive (searching "istanbul" also finds "İSTANBUL") and phone numbers match regardless of formatting ("0532 123 45 67", "+90 532 123 45 67" and "5321234567" all find the same order). Data never leaves your site. After enabling, build the index once with the "Build index now" button; it then stays up to date automatically.', 'hupiko' ),
			),
			array(
				'title'    => __( 'Fast order search', 'hupiko' ),
				'desc'     => __( 'Enable the search index', 'hupiko' ),
				'desc_tip' => __( 'Speeds up the admin order search with a local index (see the section description).', 'hupiko' ),
				'hupiko_more' => __( 'Until the index is built completely, the default WooCommerce search keeps working - results are never incomplete during the transition.', 'hupiko' ),
				'id'       => 'hupiko_orders_search_index',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Live search in the order list', 'hupiko' ),
				'desc'     => __( 'Show results while typing', 'hupiko' ),
				'desc_tip' => __( 'Matching orders are listed instantly on the orders screen after 3 characters.', 'hupiko' ),
				'hupiko_more' => __( 'After 3 characters, matching orders appear in a panel under the search box on the orders screen; clicking a row opens the order. Pressing Enter still runs the normal full search. Requires the search index to be built.', 'hupiko' ),
				'id'       => 'hupiko_orders_search_live',
				'type'     => 'checkbox',
				'default'  => 'no',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_orders_search_index' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_order_search_section',
			),
		);
	}

	public static function settings_extra() {
		if ( 'orders' !== Hupiko_Settings::current_tab() || 'search' !== Hupiko_Settings::current_section() ) {
			return;
		}
		if ( ! hupiko_on( 'hupiko_orders_search_index' ) ) {
			return;
		}

		$indexed = self::indexed_count();
		$total   = self::total_orders();
		$built   = 'yes' === get_option( self::OPT_BUILT );
		$partial = (bool) get_option( self::OPT_CURSOR );

		Hupiko_Settings::tool_card_open( array( 'title' => __( 'Order search list setup', 'hupiko' ) ) );
		?>
		<p class="description" style="max-width:640px;">
			<?php
			printf(
				/* translators: 1: indexed order count, 2: total order count */
				esc_html__( '%1$s of %2$s orders are indexed.', 'hupiko' ),

				'<strong id="hupiko-oidx-indexed">' . esc_html( number_format_i18n( min( (int) $total, max( 0, (int) $indexed ) ) ) ) . '</strong>',
				'<strong>' . esc_html( number_format_i18n( $total ) ) . '</strong>'
			);
			echo ' ';

			echo '<span id="hupiko-oidx-state">';
			if ( $built ) {
				echo esc_html__( 'Fast search is active; new and updated orders are indexed automatically.', 'hupiko' );
			} else {
				echo esc_html__( 'Fast search is NOT active yet: build the index once with the "Build index now" button. The default WooCommerce search keeps working until the build finishes.', 'hupiko' );
			}
			echo '</span>';
			?>
		</p>
		<?php

		$rebuild_confirm = ( $built && ! $partial )
			? __( 'This rebuilds the whole order search list from scratch. It can take a few minutes on large stores. Continue?', 'hupiko' )
			: '';
		?>
		<p style="margin-top:8px;">
			<button type="button" class="button<?php echo $built ? '' : ' button-primary'; ?>" id="hupiko-oidx-btn"
				data-nonce="<?php echo esc_attr( wp_create_nonce( 'hupiko-order-index-build' ) ); ?>"
				data-confirm="<?php echo esc_attr( $rebuild_confirm ); ?>">
				<?php
				if ( $partial ) {
					echo esc_html__( 'Resume indexing', 'hupiko' );
				} else {
					echo $built ? esc_html__( 'Rebuild index', 'hupiko' ) : esc_html__( 'Build index now', 'hupiko' );
				}
				?>
			</button>
			<span id="hupiko-oidx-status" class="description" aria-live="polite" style="min-height:1em;"></span>
		</p>
		<p class="description" style="max-width:640px;margin:6px 0 0;">
			<?php echo esc_html__( 'The build runs in steps on this screen; with large order counts it can take a few minutes. Keep the tab open until it finishes - progress is not lost if it is interrupted, the next run continues from where it left off.', 'hupiko' ); ?>
		</p>
		<?php
		Hupiko_Settings::tool_card_close();
		$inline_vars = array(
			/* translators: 1: number of indexed orders, 2: total number of orders */
			'__HUPIKO_JS_0__' => wp_json_encode( __( 'Building the search list… %1$s / %2$s orders.', 'hupiko' ) ),
			/* translators: %s: number of orders in the search list */
			'__HUPIKO_JS_1__' => wp_json_encode( __( 'Done. %s orders are now in the search list; fast search is active.', 'hupiko' ) ),
			'__HUPIKO_JS_2__' => wp_json_encode( __( 'Fast search is active; new and updated orders are indexed automatically.', 'hupiko' ) ),
			'__HUPIKO_JS_3__' => wp_json_encode( __( 'The build could not be completed - please try again.', 'hupiko' ) ),
			'__HUPIKO_JS_4__' => wp_json_encode( __( 'This rebuilds the whole order search list from scratch. It can take a few minutes on large stores. Continue?', 'hupiko' ) ),
			'__HUPIKO_JS_5__' => wp_json_encode( __( 'Rebuild index', 'hupiko' ) ),
		);
		$inline_js = <<<'HUPIKOJS'
		( function ( $ ) {
			var STR = {
				working: __HUPIKO_JS_0__,
				done:    __HUPIKO_JS_1__,
				active:  __HUPIKO_JS_2__,
				failed:  __HUPIKO_JS_3__,
				rebuildConfirm: __HUPIKO_JS_4__
			};
			var $btn = $( '#hupiko-oidx-btn' ), $status = $( '#hupiko-oidx-status' );
			var $indexed = $( '#hupiko-oidx-indexed' ), $state = $( '#hupiko-oidx-state' );
			var running = false;

			function fmt( n ) {
				n = parseInt( n, 10 ) || 0;
				try { return n.toLocaleString(); } catch ( e ) { return String( n ); }
			}

			function finish( msg ) {
				running = false;
				$btn.prop( 'disabled', false );
				if ( window.hupikoBusy ) { window.hupikoBusy( $btn, false ); }
				$status.text( msg );
			}

			function refreshPanel( d ) {
				if ( d && typeof d.indexed !== 'undefined' ) { $indexed.text( fmt( d.indexed ) ); }
			}

			function batch( params ) {
				$.post( ajaxurl, $.extend( { action: 'hupiko_order_index_build', nonce: $btn.data( 'nonce' ) }, params ) )
					.done( function ( res ) {
						if ( ! res || ! res.success ) {
							finish( ( res && res.data && res.data.message ) || STR.failed );
							return;
						}
						var d = res.data || {};
						refreshPanel( d );
						if ( d.next_cursor ) {
							$status.text( STR.working.replace( '%1$s', fmt( d.done ) ).replace( '%2$s', fmt( d.total ) ) );
							batch( { cursor: d.next_cursor, done: d.done } );
						} else {
							$state.text( STR.active );
							$btn.text( __HUPIKO_JS_5__ ).removeClass( 'button-primary' );
							$btn.data( 'confirm', STR.rebuildConfirm || '' );
							finish( STR.done.replace( '%s', fmt( d.done ) ) );
						}
					} )
					.fail( function () { finish( STR.failed ); } );
			}

			function start() {
				running = true;
				$btn.prop( 'disabled', true );
				if ( window.hupikoBusy ) { window.hupikoBusy( $btn, true ); }
				$status.text( STR.working.replace( '%1$s', '0' ).replace( '%2$s', '…' ) );
				batch( {} );
			}

			$btn.on( 'click', function () {
				if ( running ) { return; }
				var confirmMsg = $btn.data( 'confirm' );
				if ( ! confirmMsg ) { start(); return; }
				if ( window.hupikoConfirm ) {
					window.hupikoConfirm( { message: confirmMsg, confirmLabel: $.trim( $btn.text() ) }, start );
				} else if ( window.confirm( confirmMsg ) ) {
					start();
				}
			} );
		} )( jQuery );
HUPIKOJS;
		wp_print_inline_script_tag( strtr( $inline_js, $inline_vars ) );
	}
}
