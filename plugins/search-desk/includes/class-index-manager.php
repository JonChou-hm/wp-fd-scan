<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Index_Manager {

	const DIRTY        = 'search_desk_index_dirty';
	const MAX_DIRTY    = 500;
	const INLINE_LIMIT = 20;
	const GROUP        = 'search-desk';
	const BUILD_HOOK   = 'search_desk_build_batch';
	const CHANGES_HOOK = 'search_desk_process_changes';
	const STALL        = 600;

	const VOLATILE = array( 'stock_quantity', 'stock_status', 'total_sales', 'date_modified', 'manage_stock', 'backorders', 'low_stock_amount', 'average_rating', 'rating_counts', 'review_count', 'price', 'regular_price', 'sale_price', 'date_on_sale_from', 'date_on_sale_to' );

	private $pending = array();

	private $changes = array();

	private $index;

	public function __construct( Option_Index $index ) {
		$this->index = $index;
	}

	public function init() {
		add_action( 'woocommerce_before_product_object_save', array( $this, 'before_save' ), 10, 1 );
		add_action( 'woocommerce_after_product_object_save', array( $this, 'after_save' ), 10, 1 );
		add_action( 'post_updated', array( $this, 'post_updated' ), 10, 3 );
		add_action( 'transition_post_status', array( $this, 'status_changed' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'deleted' ), 10, 1 );
		add_action( 'wp_trash_post', array( $this, 'deleted' ), 10, 1 );
		add_action( 'untrashed_post', array( $this, 'untrashed' ), 10, 1 );
		add_action( 'set_object_terms', array( $this, 'terms_set' ), 10, 6 );
		add_action( 'edited_term', array( $this, 'term_edited' ), 10, 3 );
		add_action( 'pre_delete_term', array( $this, 'term_deleted' ), 10, 2 );
		add_action( 'shutdown', array( $this, 'flush' ), 5 );
		add_action( self::BUILD_HOOK, array( $this, 'run_build' ) );
		add_action( self::CHANGES_HOOK, array( $this, 'process' ) );
		add_action( 'admin_init', array( $this, 'heal' ), 20 );
	}

	public function before_save( $product ) {
		if ( $product instanceof \WC_Product ) {
			$this->pending[ spl_object_id( $product ) ] = array(
				'id'   => (int) $product->get_id(),
				'keys' => array_keys( (array) $product->get_changes() ),
			);
		}
	}

	public function after_save( $product ) {
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$hash   = spl_object_id( $product );
		$before = isset( $this->pending[ $hash ] ) ? $this->pending[ $hash ] : array(
			'id'   => 0,
			'keys' => array( 'unknown' ),
		);
		unset( $this->pending[ $hash ] );
		$is_new = 0 === $before['id'];
		$reason = ! $is_new && ! empty( $before['keys'] ) && empty( array_diff( $before['keys'], self::VOLATILE ) ) ? 'stock' : 'content';
		$id     = $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : (int) $product->get_id();
		$this->record( array( $id ), $reason );
	}

	public function post_updated( $post_id, $after, $before ) {
		if ( ! $after instanceof \WP_Post || ! $before instanceof \WP_Post || ! in_array( $after->post_type, array( 'product', 'product_variation' ), true ) ) {
			return;
		}
		foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'post_password' ) as $field ) {
			if ( $after->$field !== $before->$field ) {
				$this->record( array( 'product_variation' === $after->post_type ? (int) $after->post_parent : (int) $post_id ), 'content' );
				return;
			}
		}
	}

	public function status_changed( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status || ! $post instanceof \WP_Post || ( 'publish' !== $new_status && 'publish' !== $old_status ) ) {
			return;
		}
		if ( 'product' === $post->post_type ) {
			$this->record( array( (int) $post->ID ), 'content' );
		} elseif ( 'product_variation' === $post->post_type ) {
			$this->record( array( (int) $post->post_parent ), 'content' );
		}
	}

	public function catch_up( $since ) {
		global $wpdb;
		if ( $since <= 0 ) {
			return 0;
		}
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT CASE WHEN post_type = %s THEN post_parent ELSE ID END FROM %i WHERE post_type IN ( %s, %s ) AND post_modified_gmt >= %s LIMIT %d',
				'product_variation',
				$wpdb->posts,
				'product',
				'product_variation',
				gmdate( 'Y-m-d H:i:s', $since - MINUTE_IN_SECONDS ),
				self::MAX_DIRTY + 1
			)
		);
		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
		if ( empty( $ids ) ) {
			return 0;
		}
		$this->add_dirty( array_fill_keys( $ids, 'content' ) );
		self::schedule_changes();
		return count( $ids );
	}

	public function deleted( $post_id ) {
		$type = get_post_type( $post_id );
		if ( 'product' === $type ) {
			$this->record( array( (int) $post_id ), 'delete' );
		} elseif ( 'product_variation' === $type ) {
			$this->record( array( (int) wp_get_post_parent_id( $post_id ) ), 'content' );
		}
	}

	public function untrashed( $post_id ) {
		if ( 'product' === get_post_type( $post_id ) ) {
			$this->record( array( (int) $post_id ), 'content' );
		}
	}

	public function terms_set( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
		if ( ! self::is_document_taxonomy( $taxonomy ) ) {
			return;
		}
		$new = array_map( 'intval', (array) $tt_ids );
		$old = array_map( 'intval', (array) $old_tt_ids );
		sort( $new );
		sort( $old );
		if ( $new === $old ) {
			return;
		}
		$type = get_post_type( (int) $object_id );
		if ( 'product' === $type ) {
			$this->record( array( (int) $object_id ), 'content' );
		} elseif ( 'product_variation' === $type ) {
			$this->record( array( (int) wp_get_post_parent_id( (int) $object_id ) ), 'content' );
		}
	}

	public function term_edited( $term_id, $tt_id, $taxonomy = '' ) {
		if ( '' === $taxonomy ) {
			$term     = get_term( (int) $term_id );
			$taxonomy = $term instanceof \WP_Term ? $term->taxonomy : '';
		}
		if ( in_array( $taxonomy, array( 'product_cat', 'product_tag' ), true ) ) {
			$this->changes[0] = 'terms';
			do_action( 'search_desk_products_changed', array(), 'terms' );
			return;
		}
		if ( 0 === strpos( (string) $taxonomy, 'pa_' ) ) {
			$objects = get_objects_in_term( (int) $term_id, $taxonomy );
			$ids     = array();
			foreach ( is_array( $objects ) ? array_slice( $objects, 0, self::MAX_DIRTY + 1 ) : array() as $object_id ) {
				$ids[] = 'product_variation' === get_post_type( (int) $object_id ) ? (int) wp_get_post_parent_id( (int) $object_id ) : (int) $object_id;
			}
			$this->record( $ids, 'content' );
		}
	}

	public function term_deleted( $term_id, $taxonomy ) {
		$this->term_edited( $term_id, 0, $taxonomy );
	}

	public static function is_document_taxonomy( $taxonomy ) {
		return in_array( $taxonomy, array( 'product_cat', 'product_tag' ), true ) || 0 === strpos( (string) $taxonomy, 'pa_' );
	}

	public function record( array $ids, $reason ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( empty( $ids ) ) {
			return;
		}
		do_action( 'search_desk_products_changed', $ids, $reason );
		if ( 'stock' === $reason ) {
			return;
		}
		foreach ( $ids as $id ) {
			if ( ! isset( $this->changes[ $id ] ) || 'delete' === $reason ) {
				$this->changes[ $id ] = $reason;
			}
		}
	}

	public function flush() {
		if ( empty( $this->changes ) ) {
			return;
		}
		$changes       = $this->changes;
		$this->changes = array();
		$this->add_dirty( $changes );
		if ( $this->can_apply_inline( max( 1, count( array_diff_key( $changes, array( 0 => true ) ) ) ) ) ) {
			$this->process();
			return;
		}
		self::schedule_changes();
	}

	private function can_apply_inline( $count ) {
		$limit = (int) apply_filters( 'search_desk_inline_rebuild_limit', self::INLINE_LIMIT );
		$staff = ( defined( 'WP_CLI' ) && WP_CLI ) || current_user_can( 'edit_products' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown
		return $staff && $count <= $limit && ! $this->index->has_work();
	}

	private function add_dirty( array $changes ) {
		wp_cache_delete( self::DIRTY, 'options' );
		$dirty = self::dirty();
		foreach ( $changes as $id => $reason ) {
			if ( ! isset( $dirty['ids'][ $id ] ) || 'delete' === $reason ) {
				$dirty['ids'][ $id ] = $reason;
			}
		}
		if ( count( $dirty['ids'] ) > self::MAX_DIRTY ) {
			$dirty['ids']      = array();
			$dirty['overflow'] = 1;
		}
		if ( empty( $dirty['since'] ) ) {
			$dirty['since'] = time();
		}
		update_option( self::DIRTY, $dirty, false );
	}

	public static function dirty() {
		$dirty = get_option( self::DIRTY, array() );
		return array(
			'ids'      => isset( $dirty['ids'] ) && is_array( $dirty['ids'] ) ? $dirty['ids'] : array(),
			'overflow' => ! empty( $dirty['overflow'] ) ? 1 : 0,
			'since'    => isset( $dirty['since'] ) ? (int) $dirty['since'] : 0,
		);
	}

	public function process() {
		$dirty = self::dirty();
		if ( empty( $dirty['ids'] ) && empty( $dirty['overflow'] ) ) {
			return;
		}
		if ( $this->index->has_work() || ! $this->index->lock() ) {
			self::schedule_changes();
			return;
		}
		try {
			wp_cache_delete( self::DIRTY, 'options' );
			$dirty = self::dirty();
			$this->forget_dirty( $dirty );
			if ( $dirty['overflow'] ) {
				$this->index->unlock();
				$this->index->rebuild( '' );
				return;
			}
			$by_reason = array();
			foreach ( $dirty['ids'] as $id => $reason ) {
				$by_reason[ $reason ][] = (int) $id;
			}
			foreach ( array( 'terms', 'delete', 'content' ) as $reason ) {
				if ( isset( $by_reason[ $reason ] ) ) {
					$this->index->handle_changes( $by_reason[ $reason ], $reason );
				}
			}
		} finally {
			$this->index->unlock();
		}
	}

	private function forget_dirty( array $taken ) {
		wp_cache_delete( self::DIRTY, 'options' );
		$now = self::dirty();
		if ( $now === $taken ) {
			delete_option( self::DIRTY );
			return;
		}
		$left = array_diff_assoc( $now['ids'], $taken['ids'] );
		if ( empty( $left ) && ( empty( $now['overflow'] ) || ! empty( $taken['overflow'] ) ) ) {
			delete_option( self::DIRTY );
			return;
		}
		update_option(
			self::DIRTY,
			array(
				'ids'      => $left,
				'overflow' => empty( $taken['overflow'] ) ? $now['overflow'] : 0,
				'since'    => time(),
			),
			false
		);
		self::schedule_changes();
	}

	public function run_build() {
		if ( $this->index->run_batch() ) {
			self::schedule_build();
			return;
		}
		$this->process();
	}

	public static function schedule_build() {
		if ( function_exists( 'as_enqueue_async_action' ) && ! self::has_scheduled( self::BUILD_HOOK ) ) {
			as_enqueue_async_action( self::BUILD_HOOK, array(), self::GROUP, true );
		}
	}

	public static function schedule_changes() {
		if ( function_exists( 'as_schedule_single_action' ) && ! self::has_scheduled( self::CHANGES_HOOK ) ) {
			as_schedule_single_action( time() + 30, self::CHANGES_HOOK, array(), self::GROUP, true );
		}
	}

	private static function has_scheduled( $hook ) {
		return function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, array(), self::GROUP );
	}

	public function heal() {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_woocommerce' ) || Plugin::is_passive() ) {
			return;
		}
		$this->index->check_signature();
		$state = $this->index->state();
		if ( ! is_array( $state['build'] ) && ! get_option( Plugin::LIVE, false ) ) {
			foreach ( $state['langs'] as $info ) {
				if ( is_array( $info ) && isset( $info['status'] ) && 'too_large' === $info['status'] ) {
					Plugin::go_live();
					break;
				}
			}
		}
		$dirty = self::dirty();
		$stall = is_array( $state['build'] ) && time() - (int) $state['build']['touched_at'] > self::STALL;
		$idle  = ! is_array( $state['build'] ) && ! empty( $state['queue'] );
		$old   = $dirty['since'] > 0 && time() - $dirty['since'] > self::STALL;
		if ( $stall || ( $idle && ! self::has_scheduled( self::BUILD_HOOK ) ) || ( $idle && ! function_exists( 'as_enqueue_async_action' ) ) ) {
			add_action( 'shutdown', array( $this, 'heal_batch' ), 20 );
		} elseif ( $old && ! $this->index->has_work() ) {
			add_action( 'shutdown', array( $this, 'process' ), 20 );
		} elseif ( $this->index->has_work() ) {
			self::schedule_build();
		}
	}

	public function heal_batch() {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		}
		if ( $this->index->run_batch( 10.0 ) ) {
			self::schedule_build();
		} else {
			$this->process();
		}
	}

	public static function unschedule() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
	}
}
