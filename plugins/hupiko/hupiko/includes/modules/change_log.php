<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Change_Log {

	const TABLE      = 'hupiko_change_log';
	const DB_VERSION = '1';

	const OPT_DB = 'hupiko_change_log_db_version';

	const OPT_READ = 'hupiko_change_log_read_at';

	const OPT_HIGH_WATER = 'hupiko_change_log_high_water';

	const OPT_LOCK = 'hupiko_change_log_install_lock';

	const OPT_ENABLED = 'hupiko_change_log_enabled';

	const FAIL_TRANSIENT = 'hupiko_change_log_install_failed';

	const CRON = 'hupiko_change_log_prune';

	const API_VERSION      = 1;
	const RETENTION_DAYS   = 7;
	const DORMANT_DAYS     = 30;
	const SETTLE_SECONDS   = 5;
	const DEFAULT_LIMIT    = 200;
	const MAX_LIMIT        = 500;
	const INSERT_CHUNK     = 200;
	const PRUNE_BATCH      = 1000;
	const PRUNE_MAX_ROUNDS = 100;

	const EVENT_RANK = array(
		'deleted' => 5,
		'created' => 4,
		'status'  => 3,
		'updated' => 2,
		'stock'   => 1,
	);

	private static $pending = array();

	private static $flush_hooked = false;

	public static function init() {

		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );

		add_action( 'add_option_' . self::OPT_ENABLED, array( __CLASS__, 'on_setting_added' ), 10, 2 );
		add_action( 'update_option_' . self::OPT_ENABLED, array( __CLASS__, 'on_setting_updated' ), 10, 2 );

		add_action( self::CRON, array( __CLASS__, 'prune' ) );

		if ( ! self::is_active() ) {
			return;
		}
		if ( ! self::setting_enabled() ) {

			self::teardown();
			return;
		}

		if ( self::DB_VERSION !== get_option( self::OPT_DB ) ) {
			self::install_table();
		}
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
		self::register_data_hooks();
	}

	public static function is_active() {
		$all = wp_load_alloptions();
		return isset( $all[ self::OPT_DB ] );
	}

	private static function table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	private static function install_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table_name();
		dbDelta( "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			type varchar(16) NOT NULL,
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			event varchar(16) NOT NULL,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY created_gmt (created_gmt)
		) {$wpdb->get_charset_collate()};" );
		update_option( self::OPT_DB, self::DB_VERSION, true );
	}

	private static function table_exists() {
		global $wpdb;
		$table = self::table_name();
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function setting_enabled() {
		return 'no' !== get_option( self::OPT_ENABLED, 'yes' );
	}

	private static function activate() {
		global $wpdb;
		if ( get_transient( self::FAIL_TRANSIENT ) ) {
			return false;
		}

		if ( ! add_option( self::OPT_LOCK, time(), '', false ) ) {
			if ( time() - (int) get_option( self::OPT_LOCK, 0 ) < MINUTE_IN_SECONDS ) {
				return false;
			}
			update_option( self::OPT_LOCK, time(), false );
		}

		$table = self::table_name();
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tablo adı önek + sabit.
		self::install_table();

		$ok = self::table_exists();
		if ( $ok ) {

			$gap = max( PHP_INT_SIZE >= 8 ? time() * 1000 : time(), (int) get_option( self::OPT_HIGH_WATER, 0 ) + 1 );
			$ok  = false !== $wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				"INSERT INTO {$table} (id, type, object_id, parent_id, event, created_gmt) VALUES (%d, 'gap', 0, 0, 'gap', UTC_TIMESTAMP() - INTERVAL 1 MINUTE)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tablo adı önek + sabit.
				$gap
			) );
		}

		if ( $ok ) {
			update_option( self::OPT_READ, time(), false );
			if ( ! wp_next_scheduled( self::CRON ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
			}
		} else {
			self::teardown();
			set_transient( self::FAIL_TRANSIENT, 1, HOUR_IN_SECONDS );
		}
		delete_option( self::OPT_LOCK );
		return $ok;
	}

	public static function teardown() {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		if ( self::table_exists() ) {
			$high = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tablo adı önek + sabit.
			if ( $high > (int) get_option( self::OPT_HIGH_WATER, 0 ) ) {
				update_option( self::OPT_HIGH_WATER, $high, false );
			}
		}
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tablo adı önek + sabit.
		delete_option( self::OPT_DB );
		delete_option( self::OPT_READ );
		wp_clear_scheduled_hook( self::CRON );
		self::$pending = array();
	}

	public static function on_setting_added( $option, $value ) {
		if ( 'no' === $value ) {
			self::teardown();
		}
	}

	public static function on_setting_updated( $old_value, $value ) {
		if ( 'no' === $value ) {
			self::teardown();
		}
	}

	private static function register_data_hooks() {

		add_action( 'woocommerce_new_order', array( __CLASS__, 'on_order_created' ), 10, 2 );
		add_action( 'woocommerce_update_order', array( __CLASS__, 'on_order_updated' ), 10, 2 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_order_status' ), 10, 1 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'on_order_refunded' ), 10, 1 );
		add_action( 'woocommerce_trash_order', array( __CLASS__, 'on_order_deleted' ), 10, 1 );
		add_action( 'woocommerce_delete_order', array( __CLASS__, 'on_order_deleted' ), 10, 1 );
		add_action( 'woocommerce_untrash_order', array( __CLASS__, 'on_order_untrashed' ), 10, 1 );

		add_action( 'woocommerce_new_product', array( __CLASS__, 'on_product_created' ), 10, 1 );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'on_product_updated' ), 10, 1 );
		add_action( 'woocommerce_new_product_variation', array( __CLASS__, 'on_variation_created' ), 10, 2 );
		add_action( 'woocommerce_update_product_variation', array( __CLASS__, 'on_variation_updated' ), 10, 2 );

		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'on_stock' ), 10, 1 );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'on_stock' ), 10, 1 );

		add_action( 'wp_trash_post', array( __CLASS__, 'on_post_deleted' ), 10, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_post_deleted' ), 10, 1 );
		add_action( 'untrashed_post', array( __CLASS__, 'on_post_untrashed' ), 10, 1 );

		add_action( 'comment_post', array( __CLASS__, 'on_comment_created' ), 10, 1 );
		add_action( 'edit_comment', array( __CLASS__, 'on_comment_updated' ), 10, 1 );
		add_action( 'wp_set_comment_status', array( __CLASS__, 'on_comment_status' ), 10, 1 );
		add_action( 'delete_comment', array( __CLASS__, 'on_comment_deleted' ), 10, 1 );

		add_action( 'save_post_' . self::return_cpt(), array( __CLASS__, 'on_return_saved' ), 10, 3 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_post_status' ), 10, 3 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_post_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_post_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_post_meta' ), 10, 3 );
	}

	private static function return_cpt() {
		return class_exists( 'Hupiko_Returns' ) ? Hupiko_Returns::CPT : 'hupiko_return';
	}

	public static function record( $type, $object_id, $parent_id, $event ) {
		$object_id = absint( $object_id );
		if ( ! $object_id || ! isset( self::EVENT_RANK[ $event ] ) ) {
			return;
		}
		$entity = 'stock' === $type ? ( $parent_id ? 'variation' : 'product' ) : $type;
		$key    = $entity . ':' . $object_id;
		if ( isset( self::$pending[ $key ] ) && self::EVENT_RANK[ self::$pending[ $key ][3] ] >= self::EVENT_RANK[ $event ] ) {
			return;
		}
		self::$pending[ $key ] = array( $type, $object_id, absint( $parent_id ), $event );
		if ( ! self::$flush_hooked ) {
			self::$flush_hooked = true;

			add_action( 'shutdown', array( __CLASS__, 'flush' ), 5 );
			add_action( 'shutdown', array( __CLASS__, 'flush' ), 1000 );
		}
	}

	public static function flush() {
		if ( ! self::$pending ) {
			return 0;
		}
		$rows          = array_values( self::$pending );
		self::$pending = array();
		if ( ! self::is_active() ) {
			return 0;
		}
		global $wpdb;
		$table   = self::table_name();
		$written = 0;
		foreach ( array_chunk( $rows, self::INSERT_CHUNK ) as $chunk ) {
			$values = array();
			$args   = array();
			foreach ( $chunk as $row ) {
				$values[] = '(%s, %d, %d, %s, UTC_TIMESTAMP())';
				array_push( $args, $row[0], $row[1], $row[2], $row[3] );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- tablo adı önek + sabit; $values yalnız sabit yer tutucu kalıbının tekrarı, değerler prepare() ile bağlanır.
			$result = $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (type, object_id, parent_id, event, created_gmt) VALUES " . implode( ', ', $values ), $args ) );
			if ( false === $result ) {

				if ( ! self::table_exists() ) {
					self::teardown();
				}
				return $written;
			}
			$written += (int) $result;
		}
		return $written;
	}

	private static function record_order( $order_id, $event, $order = null ) {
		$order_id = absint( $order_id );
		if ( ! $order_id ) {
			return;
		}
		$type = $order instanceof WC_Abstract_Order
			? $order->get_type()
			: \Automattic\WooCommerce\Utilities\OrderUtil::get_order_type( $order_id );
		if ( 'shop_order_refund' === $type ) {
			if ( ! $order instanceof WC_Abstract_Order ) {
				$order = wc_get_order( $order_id );
			}
			if ( $order ) {
				self::record( 'order', $order->get_parent_id(), 0, 'updated' );
			}
			return;
		}

		if ( 'shop_order' === $type || ( 'deleted' === $event && ! $type ) ) {
			self::record( 'order', $order_id, 0, $event );
		}
	}

	public static function on_order_created( $order_id, $order = null ) {
		self::record_order( $order_id, 'created', $order );
	}

	public static function on_order_updated( $order_id, $order = null ) {
		self::record_order( $order_id, 'updated', $order );
	}

	public static function on_order_status( $order_id ) {
		self::record_order( $order_id, 'status' );
	}

	public static function on_order_refunded( $order_id ) {
		self::record_order( $order_id, 'updated' );
	}

	public static function on_order_deleted( $order_id ) {
		self::record_order( $order_id, 'deleted' );
	}

	public static function on_order_untrashed( $order_id ) {
		self::record_order( $order_id, 'updated' );
	}

	public static function on_product_created( $product_id ) {
		self::record( 'product', $product_id, 0, 'created' );
	}

	public static function on_product_updated( $product_id ) {
		self::record( 'product', $product_id, 0, 'updated' );
	}

	public static function on_variation_created( $variation_id, $variation = null ) {
		self::record( 'variation', $variation_id, self::variation_parent( $variation_id, $variation ), 'created' );
	}

	public static function on_variation_updated( $variation_id, $variation = null ) {
		self::record( 'variation', $variation_id, self::variation_parent( $variation_id, $variation ), 'updated' );
	}

	private static function variation_parent( $variation_id, $variation ) {
		if ( $variation instanceof WC_Product ) {
			return $variation->get_parent_id();
		}
		return (int) wp_get_post_parent_id( $variation_id );
	}

	public static function on_stock( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$parent = $product->is_type( 'variation' ) ? $product->get_parent_id() : 0;
		self::record( 'stock', $product->get_id(), $parent, 'stock' );
	}

	public static function on_post_deleted( $post_id ) {
		self::record_post( $post_id, 'deleted' );
	}

	public static function on_post_untrashed( $post_id ) {
		self::record_post( $post_id, 'updated' );
	}

	private static function record_post( $post_id, $event ) {
		$post_type = get_post_type( $post_id );
		if ( 'product' === $post_type ) {
			self::record( 'product', $post_id, 0, $event );
		} elseif ( 'product_variation' === $post_type ) {
			self::record( 'variation', $post_id, (int) wp_get_post_parent_id( $post_id ), $event );
		} elseif ( 'shop_order' === $post_type ) {
			self::record( 'order', $post_id, 0, $event );
		} elseif ( self::return_cpt() === $post_type ) {
			self::record( 'return', $post_id, 0, $event );
		}
	}

	public static function on_return_saved( $post_id, $post = null, $update = true ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		self::record( 'return', $post_id, 0, $update ? 'updated' : 'created' );
	}

	public static function on_post_status( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && $post instanceof WP_Post && self::return_cpt() === $post->post_type ) {
			self::record( 'return', $post->ID, 0, 'status' );
		}
	}

	public static function on_post_meta( $meta_ids, $object_id, $meta_key ) {
		if ( 0 === strpos( (string) $meta_key, '_edit_' ) ) {
			return;
		}
		if ( self::return_cpt() === get_post_type( $object_id ) ) {
			self::record( 'return', $object_id, 0, 'updated' );
		}
	}

	private static function record_review( $comment, $event ) {
		$comment = get_comment( $comment );
		if ( $comment && 'review' === $comment->comment_type ) {
			self::record( 'review', $comment->comment_ID, 0, $event );
		}
	}

	public static function on_comment_created( $comment_id ) {
		self::record_review( $comment_id, 'created' );
	}

	public static function on_comment_updated( $comment_id ) {
		self::record_review( $comment_id, 'updated' );
	}

	public static function on_comment_status( $comment_id ) {
		self::record_review( $comment_id, 'status' );
	}

	public static function on_comment_deleted( $comment_id ) {
		self::record_review( $comment_id, 'deleted' );
	}

	public static function prune() {
		if ( ! self::is_active() ) {
			wp_clear_scheduled_hook( self::CRON );
			return;
		}
		if ( time() - (int) get_option( self::OPT_READ, 0 ) > self::DORMANT_DAYS * DAY_IN_SECONDS ) {
			self::teardown();
			return;
		}
		global $wpdb;
		$table = self::table_name();
		$max   = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tablo adı önek + sabit.
		if ( ! $max ) {
			return;
		}
		for ( $i = 0; $i < self::PRUNE_MAX_ROUNDS; $i++ ) {
			$deleted = $wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				"DELETE FROM {$table} WHERE created_gmt < UTC_TIMESTAMP() - INTERVAL %d DAY AND id < %d ORDER BY id LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tablo adı önek + sabit.
				self::RETENTION_DAYS,
				$max,
				self::PRUNE_BATCH
			) );
			if ( ! $deleted || $deleted < self::PRUNE_BATCH ) {
				break;
			}
		}
	}

	public static function bounds() {
		global $wpdb;
		$table = self::table_name();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tablo adı önek + sabit; günlük canlı okunur, önbelleklenmez.
		$unsettled = $wpdb->get_var( $wpdb->prepare( "SELECT MIN(id) FROM {$table} WHERE created_gmt > UTC_TIMESTAMP() - INTERVAL %d SECOND", self::SETTLE_SECONDS ) );
		if ( null !== $unsettled ) {
			$max = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(id) FROM {$table} WHERE id < %d", (int) $unsettled ) );
			$max = null === $max ? (int) $unsettled - 1 : (int) $max;
		} else {
			$max = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$table}" );
		}
		$first = $wpdb->get_row( "SELECT id, type FROM {$table} ORDER BY id ASC LIMIT 1" );
		// phpcs:enable
		if ( ! $first ) {
			return array( 'min_id' => $max + 1, 'max_id' => $max );
		}
		$min = (int) $first->id + ( 'gap' === $first->type ? 1 : 0 );
		return array( 'min_id' => min( $min, $max + 1 ), 'max_id' => $max );
	}

	private static function touch_read() {
		if ( time() - (int) get_option( self::OPT_READ, 0 ) > HOUR_IN_SECONDS ) {
			update_option( self::OPT_READ, time(), false );
		}
	}

	private static function gmt( $mysql_datetime ) {
		return gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $mysql_datetime . ' UTC' ) );
	}

	private static function no_store( $data, $status = 200 ) {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store, max-age=0' );
		return $response;
	}

	public static function register_rest() {
		$permission = static function () {
			return current_user_can( 'manage_woocommerce' );
		};
		register_rest_route( 'hupiko/v1', '/sync-state', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'rest_sync_state' ),
			'permission_callback' => $permission,
		) );
		register_rest_route( 'hupiko/v1', '/changes', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'rest_changes' ),
			'permission_callback' => $permission,
			'args'                => array(
				'since' => array(
					'required' => true,
					'type'     => 'integer',
					'minimum'  => 0,
				),
				'limit' => array(
					'type'    => 'integer',
					'default' => self::DEFAULT_LIMIT,
				),
			),
		) );
	}

	public static function rest_sync_state() {
		$enabled = false;
		$bounds  = array( 'min_id' => 0, 'max_id' => 0 );
		if ( self::setting_enabled() ) {
			$enabled = self::is_active() || self::activate();
			if ( $enabled ) {
				self::touch_read();
				$bounds = self::bounds();
			}
		}
		$log = array( 'enabled' => $enabled );
		if ( $enabled ) {
			$log['min_id'] = $bounds['min_id'];
			$log['max_id'] = $bounds['max_id'];
		}
		$log['retention_days'] = self::RETENTION_DAYS;
		return self::no_store( array(
			'api_version'     => self::API_VERSION,
			'plugin_version'  => HUPIKO_VERSION,
			'server_time_gmt' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'change_log'      => $log,
		) );
	}

	public static function rest_changes( $request ) {
		if ( ! self::is_active() ) {
			return new WP_Error( 'hupiko_change_log_disabled', __( 'The change log is not active.', 'hupiko' ), array( 'status' => 410 ) );
		}
		self::touch_read();
		$since  = (int) $request->get_param( 'since' );
		$limit  = min( max( (int) $request->get_param( 'limit' ), 1 ), self::MAX_LIMIT );
		$bounds = self::bounds();

		if ( $since < $bounds['min_id'] - 1 || $since > $bounds['max_id'] ) {
			return new WP_Error( 'hupiko_cursor_expired', __( 'The cursor is older than the retained change log.', 'hupiko' ), array( 'status' => 410 ) );
		}

		$items = array();
		if ( $since < $bounds['max_id'] ) {
			global $wpdb;
			$table = self::table_name();
			$rows  = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				"SELECT id, type, object_id, parent_id, event, created_gmt FROM {$table} WHERE id > %d AND id <= %d AND type <> 'gap' ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tablo adı önek + sabit.
				$since,
				$bounds['max_id'],
				$limit + 1
			) );
			foreach ( (array) $rows as $row ) {
				$items[] = array(
					'id'        => (int) $row->id,
					'type'      => (string) $row->type,
					'object_id' => (int) $row->object_id,
					'parent_id' => (int) $row->parent_id,
					'event'     => (string) $row->event,
					'at_gmt'    => self::gmt( $row->created_gmt ),
				);
			}
		}
		$has_more = count( $items ) > $limit;
		if ( $has_more ) {
			$items = array_slice( $items, 0, $limit );
		}
		return self::no_store( array(
			'items'       => $items,
			'next_cursor' => $items ? $items[ count( $items ) - 1 ]['id'] : $since,
			'has_more'    => $has_more,
		) );
	}

	public static function settings_field() {
		return array(
			'title'       => __( 'Hupiko panel change feed', 'hupiko' ),
			'desc'        => __( 'Keep a change log for the Hupiko panel', 'hupiko' ),
			'desc_tip'    => __( 'The Hupiko panel reads only what changed instead of rescanning the store.', 'hupiko' ),
			'hupiko_more' => __( 'Only takes effect when the store is connected to the Hupiko panel: the log starts the first time the panel reads it, until then nothing is recorded. Changed orders, products, stock, product reviews and return requests are noted by record number only (no prices or customer data) and the panel fetches just those. Entries older than 7 days are removed daily. When disabled, the log is deleted and the panel goes back to its regular full scans.', 'hupiko' ),
			'id'          => self::OPT_ENABLED,
			'type'        => 'checkbox',
			'default'     => 'yes',
		);
	}
}
