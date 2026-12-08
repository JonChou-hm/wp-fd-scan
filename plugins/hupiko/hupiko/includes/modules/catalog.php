<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Catalog {

	const CRON_HOOK = 'hupiko_daily_sales_aggregation';

	public static function init() {
		if ( hupiko_on( 'hupiko_catalog_discount_sort' ) ) {
			add_action( 'save_post_product', array( __CLASS__, 'update_discount_meta' ), 20 );
			add_action( 'woocommerce_after_product_object_save', array( __CLASS__, 'product_object_saved' ), 20 );
			add_action( 'woocommerce_update_product_variation', array( __CLASS__, 'update_discount_meta' ), 20 );
			add_filter( 'woocommerce_catalog_orderby', array( __CLASS__, 'discount_orderby_option' ) );
			add_filter( 'woocommerce_default_catalog_orderby_options', array( __CLASS__, 'discount_orderby_option' ) );
			add_filter( 'woocommerce_get_catalog_ordering_args', array( __CLASS__, 'discount_ordering_args' ), 10, 2 );

			add_action( 'woocommerce_product_query', array( __CLASS__, 'discount_product_query' ) );
		}

		if ( hupiko_on( 'hupiko_catalog_dimension_format' ) ) {
			add_filter( 'woocommerce_format_dimensions', array( __CLASS__, 'format_dimensions' ), 10, 2 );
		}

		if ( hupiko_on( 'hupiko_catalog_layered_nav_no_cache' ) ) {
			add_filter( 'woocommerce_layered_nav_count_maybe_cache', '__return_false' );
		}

		if ( hupiko_on( 'hupiko_catalog_second_image_first' ) ) {

			add_action( 'add_meta_boxes', array( __CLASS__, 'extend_gallery_metabox' ), 40 );
			add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_second_image_flag' ) );

			add_action( 'woocommerce_before_template_part', array( __CLASS__, 'maybe_start_image_swap' ) );
			add_action( 'woocommerce_after_template_part', array( __CLASS__, 'end_image_swap' ) );
		}

		if ( hupiko_on( 'hupiko_catalog_image_meta_sync' ) ) {

			add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'sync_image_meta_on_save' ), 30 );
			add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'sync_variation_image_meta' ), 30 );
		}

		add_action( 'init', array( __CLASS__, 'maybe_schedule_aggregation' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_sales_aggregation' ) );

		add_action( 'wp_ajax_hupiko_run_aggregation', array( __CLASS__, 'ajax_run_aggregation' ) );
		add_action( 'wp_ajax_hupiko_recalc_discounts', array( __CLASS__, 'ajax_recalc_discounts' ) );
		add_action( 'wp_ajax_hupiko_sync_image_meta', array( __CLASS__, 'handle_sync_image_meta' ) );
	}

	public static function calc_discount_percentage( $product ) {
		if ( ! $product || is_wp_error( $product ) ) {
			return 0;
		}

		$percentage = 0;

		if ( $product->is_type( array( 'simple', 'external', 'variation' ) ) ) {
			$regular = (float) $product->get_regular_price();
			$sale    = (float) $product->get_sale_price();

			if ( $regular > 0 && $sale > 0 && $sale < $regular && $product->is_on_sale( 'edit' ) ) {
				$percentage = (int) round( ( ( $regular - $sale ) / $regular ) * 100 );
			}
		}

		if ( $product->is_type( 'variable' ) ) {
			$prices = $product->get_variation_prices();
			$max    = 0;

			if ( ! empty( $prices['regular_price'] ) ) {
				foreach ( $prices['regular_price'] as $key => $regular ) {
					$regular = (float) $regular;
					$sale    = isset( $prices['sale_price'][ $key ] ) ? (float) $prices['sale_price'][ $key ] : 0;

					if ( $regular > 0 && $sale > 0 && $sale < $regular ) {
						$p = (int) round( ( ( $regular - $sale ) / $regular ) * 100 );
						if ( $p > $max ) {
							$max = $p;
						}
					}
				}
			}

			$percentage = $max;
		}

		return max( 0, min( 100, (int) apply_filters( 'hupiko_discount_percentage', $percentage, $product ) ) );
	}

	public static function update_discount_meta( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}

		if ( $product->is_type( 'variation' ) ) {
			$parent_id = $product->get_parent_id();
			if ( $parent_id ) {
				$parent = wc_get_product( $parent_id );
				update_post_meta( $parent_id, '_discount_percentage', self::calc_discount_percentage( $parent ) );
			}
			return;
		}

		update_post_meta( $product_id, '_discount_percentage', self::calc_discount_percentage( $product ) );
	}

	public static function product_object_saved( $product ) {
		if ( $product && $product->get_id() ) {
			self::update_discount_meta( $product->get_id() );
		}
	}

	public static function discount_orderby_option( $options ) {
		$options['discount_desc'] = __( 'Sort by discount percentage', 'hupiko' );
		return $options;
	}

	private static function is_discount_orderby() {
		$orderby = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : get_option( 'woocommerce_default_catalog_orderby' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no state change.
		return 'discount_desc' === $orderby;
	}

	public static function discount_ordering_args( $args, $orderby = '' ) {

		$is_discount = '' !== (string) $orderby ? ( 'discount_desc' === $orderby ) : self::is_discount_orderby();
		if ( $is_discount ) {
			$args['meta_key'] = '_discount_percentage';
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'DESC';
		}
		return $args;
	}

	public static function discount_product_query( $q ) {
		if ( ! self::is_discount_orderby() ) {
			return;
		}

		$meta_query = (array) $q->get( 'meta_query' );
		$meta_query['hupiko_discount'] = array(
			'relation'                => 'OR',
			'hupiko_discount_value'   => array(
				'key'     => '_discount_percentage',
				'compare' => 'EXISTS',
				'type'    => 'NUMERIC',
			),
			'hupiko_discount_missing' => array(
				'key'     => '_discount_percentage',
				'compare' => 'NOT EXISTS',
			),
		);

		$q->set( 'meta_key', '' );
		$q->set( 'meta_query', $meta_query );
		$q->set( 'orderby', array( 'hupiko_discount_value' => 'DESC', 'menu_order' => 'ASC', 'title' => 'ASC' ) );
	}

	private static $swap_product_id = 0;

	private static $swap_featured_id = 0;

	private static $swap_gallery_first_id = 0;

	public static function is_second_image_first( $product_id ) {
		$flag = get_post_meta( $product_id, '_hupiko_second_image_first', true );
		if ( '' !== $flag ) {
			return 'yes' === $flag;
		}
		return '1' === get_post_meta( $product_id, 'enable_featured_image_reorder', true );
	}

	public static function extend_gallery_metabox() {
		global $wp_meta_boxes;

		if ( empty( $wp_meta_boxes['product'] ) ) {
			return;
		}

		foreach ( $wp_meta_boxes['product'] as $context => $priorities ) {
			foreach ( $priorities as $priority => $boxes ) {
				if ( empty( $boxes['woocommerce-product-images']['callback'] ) ) {
					continue;
				}
				$original = $boxes['woocommerce-product-images']['callback'];

				$wp_meta_boxes['product'][ $context ][ $priority ]['woocommerce-product-images']['callback'] = function ( $post ) use ( $original ) {
					call_user_func( $original, $post );
					Hupiko_Catalog::gallery_metabox_checkbox( $post );
				};
				return;
			}
		}
	}

	public static function gallery_metabox_checkbox( $post ) {

		?>
		<div style="padding:0 12px 12px;">
			<p style="margin:1em 0 0;padding-top:1em;border-top:1px solid #dcdcde;">
				<label>
					<input type="checkbox" name="_hupiko_second_image_first" value="yes" <?php checked( self::is_second_image_first( $post->ID ) ); ?> />
					<?php echo esc_html__( 'Show second image first', 'hupiko' ); ?>
				</label>
			</p>
			<p class="description" style="margin-bottom:0;"><?php echo esc_html__( 'On the product page the second image swaps places with the first one. Category pages and other areas are not affected.', 'hupiko' ); ?></p>
		</div>
		<?php
	}

	public static function save_second_image_flag( $product ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- WC ürün kaydı kendi nonce'unu doğrular.
		$product->update_meta_data( '_hupiko_second_image_first', isset( $_POST['_hupiko_second_image_first'] ) ? 'yes' : 'no' );
	}

	const GALLERY_TEMPLATE = 'single-product/product-image.php';

	public static function maybe_start_image_swap( $template_name ) {
		global $product;

		if ( self::GALLERY_TEMPLATE !== $template_name || self::$swap_product_id ) {
			return;
		}
		if ( ! is_product() || ! $product instanceof WC_Product ) {
			return;
		}
		if ( $product->get_id() !== get_queried_object_id() || ! self::is_second_image_first( $product->get_id() ) ) {
			return;
		}

		$featured = (int) $product->get_image_id( 'edit' );
		$gallery  = $product->get_gallery_image_ids( 'edit' );
		if ( ! $featured || empty( $gallery ) ) {
			return;
		}

		self::$swap_product_id       = $product->get_id();
		self::$swap_featured_id      = $featured;
		self::$swap_gallery_first_id = (int) $gallery[0];

		add_filter( 'woocommerce_product_get_image_id', array( __CLASS__, 'swap_image_id' ), 10, 2 );
		add_filter( 'woocommerce_product_get_gallery_image_ids', array( __CLASS__, 'swap_gallery_ids' ), 10, 2 );

		add_filter( 'post_thumbnail_id', array( __CLASS__, 'swap_post_thumbnail_id' ), 10, 2 );
	}

	public static function end_image_swap( $template_name ) {
		if ( self::GALLERY_TEMPLATE !== $template_name || ! self::$swap_product_id ) {
			return;
		}
		remove_filter( 'woocommerce_product_get_image_id', array( __CLASS__, 'swap_image_id' ), 10 );
		remove_filter( 'woocommerce_product_get_gallery_image_ids', array( __CLASS__, 'swap_gallery_ids' ), 10 );
		remove_filter( 'post_thumbnail_id', array( __CLASS__, 'swap_post_thumbnail_id' ), 10 );
		self::$swap_product_id       = 0;
		self::$swap_featured_id      = 0;
		self::$swap_gallery_first_id = 0;
	}

	public static function swap_image_id( $image_id, $product ) {
		return $product->get_id() === self::$swap_product_id ? self::$swap_gallery_first_id : $image_id;
	}

	public static function swap_post_thumbnail_id( $thumbnail_id, $post ) {
		return $post instanceof WP_Post && $post->ID === self::$swap_product_id ? self::$swap_gallery_first_id : $thumbnail_id;
	}

	public static function swap_gallery_ids( $ids, $product ) {
		if ( $product->get_id() !== self::$swap_product_id || empty( $ids ) ) {
			return $ids;
		}
		$ids[0] = self::$swap_featured_id;
		return $ids;
	}

	public static function format_dimensions( $formatted, $dimensions ) {
		if ( empty( $dimensions ) || ( empty( $dimensions['length'] ) && empty( $dimensions['width'] ) && empty( $dimensions['height'] ) ) ) {
			return $formatted;
		}

		$unit  = get_option( 'woocommerce_dimension_unit' );
		$parts = array();

		if ( ! empty( $dimensions['width'] ) ) {
			/* translators: %s: product width */
			$parts[] = sprintf( __( 'W: %s', 'hupiko' ), wc_format_localized_decimal( $dimensions['width'] ) );
		}
		if ( ! empty( $dimensions['length'] ) ) {
			/* translators: %s: product length */
			$parts[] = sprintf( __( 'L: %s', 'hupiko' ), wc_format_localized_decimal( $dimensions['length'] ) );
		}
		if ( ! empty( $dimensions['height'] ) ) {
			/* translators: %s: product height */
			$parts[] = sprintf( __( 'H: %s', 'hupiko' ), wc_format_localized_decimal( $dimensions['height'] ) );
		}

		return implode( ' × ', $parts ) . ( $unit ? ' ' . $unit : '' );
	}

	public static function maybe_schedule_aggregation() {
		$enabled   = hupiko_on( 'hupiko_catalog_sales_aggregation' );
		$scheduled = wp_next_scheduled( self::CRON_HOOK );

		if ( $enabled && ! $scheduled ) {

			$first = new DateTime( 'tomorrow 01:00', wp_timezone() );
			wp_schedule_event( $first->getTimestamp(), 'daily', self::CRON_HOOK );
		} elseif ( ! $enabled && $scheduled ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	public static function run_sales_aggregation() {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names from $wpdb->prefix; IN() placeholder lists are built from counts and every value goes through prepare().

		$lookup  = $wpdb->prefix . 'wc_order_product_lookup';
		$stats   = $wpdb->prefix . 'wc_order_stats';

		$date_7  = ( new DateTime( '-7 days', wp_timezone() ) )->format( 'Y-m-d H:i:s' );
		$date_30 = ( new DateTime( '-30 days', wp_timezone() ) )->format( 'Y-m-d H:i:s' );

		$statuses = array_map(
			static function ( $status ) {
				return 'wc-' . $status;
			},
			wc_get_is_paid_statuses()
		);
		$status_in = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholder sayısı dinamik, değerler prepare'de.
		$results = $wpdb->get_results( $wpdb->prepare(
			"SELECT lookup.product_id AS pid,
					SUM(CASE WHEN lookup.date_created >= %s THEN lookup.product_qty ELSE 0 END) AS qty_7,
					SUM(lookup.product_qty) AS qty_30
			 FROM {$lookup} lookup
			 INNER JOIN {$stats} stats ON stats.order_id = lookup.order_id
			 WHERE lookup.date_created >= %s
			 AND stats.status IN ({$status_in})
			 GROUP BY lookup.product_id",
			array_merge( array( $date_7, $date_30 ), $statuses )
		) );

		$updated_ids = array();

		if ( ! empty( $results ) ) {
			foreach ( $results as $row ) {
				$product_id = (int) $row->pid;
				if ( $product_id > 0 ) {
					update_post_meta( $product_id, '_weekly_sales_count', (int) $row->qty_7 );
					update_post_meta( $product_id, '_monthly_sales_count', (int) $row->qty_30 );
					$updated_ids[] = $product_id;
				}
			}
		}

		if ( empty( $updated_ids ) && ! self::sales_lookup_ready( $lookup ) ) {
			return 0;
		}

		$nonzero_ids = array_map( 'intval', $wpdb->get_col(
			"SELECT DISTINCT post_id FROM {$wpdb->postmeta}
			 WHERE meta_key IN ('_weekly_sales_count','_monthly_sales_count')
			 AND meta_value != '0'
			 AND post_id IN (SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product')"
		) );

		$reset_ids = array_diff( $nonzero_ids, $updated_ids );

		foreach ( array_chunk( $reset_ids, 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$wpdb->query( $wpdb->prepare(
				"UPDATE {$wpdb->postmeta}
				 SET meta_value = '0'
				 WHERE meta_key IN ('_weekly_sales_count','_monthly_sales_count')
				 AND post_id IN ({$placeholders})",
				$chunk
			) );
			foreach ( $chunk as $reset_id ) {
				wp_cache_delete( $reset_id, 'post_meta' );
			}
		}

		return count( $updated_ids ) + count( $reset_ids );
	}

	private static function sales_lookup_ready( $lookup ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- LIKE değeri prepare'de; tablo adı $wpdb->prefix'ten güvenli.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $lookup ) ) !== $lookup ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- tablo adı $wpdb->prefix + sabit; kullanıcı girdisi yok.
		return null !== $wpdb->get_var( "SELECT 1 FROM {$lookup} LIMIT 1" );
	}
	// phpcs:enable

	public static function ajax_run_aggregation() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'hupiko' ) ), 403 );
		}
		check_ajax_referer( 'hupiko-run-aggregation', 'nonce' );

		$updated = self::run_sales_aggregation();

		wp_send_json_success( array(
			'updated'   => (int) $updated,
			'next_page' => null,
		) );
	}

	public static function recalc_discounts_batch( $page = 1, $budget = 15 ) {
		$start     = time();
		$processed = 0;

		do {
			$ids = wc_get_products( array(
				'status'  => 'publish',
				'limit'   => 200,
				'page'    => $page,
				'return'  => 'ids',
			) );
			foreach ( $ids as $id ) {
				self::update_discount_meta( $id );
				$processed++;
			}
			$page++;
		} while ( count( $ids ) === 200 && ( time() - $start ) < $budget );

		return array(
			'processed' => $processed,
			'next_page' => count( $ids ) === 200 ? $page : null,
		);
	}

	public static function ajax_recalc_discounts() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'hupiko' ) ), 403 );
		}
		check_ajax_referer( 'hupiko-recalc-discounts', 'nonce' );

		$page   = max( 1, absint( $_POST['paged'] ?? 1 ) );
		$done   = absint( $_POST['done'] ?? 0 );
		$result = self::recalc_discounts_batch( $page );
		$done  += $result['processed'];

		wp_send_json_success( array(
			'done'      => (int) $done,
			'processed' => (int) $result['processed'],
			'next_page' => $result['next_page'],
		) );
	}

	public static function sync_image_meta_for_product( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return 0;
		}
		$name = trim( wp_strip_all_tags( $product->get_name() ) );
		if ( '' === $name ) {
			return 0;
		}

		$ids = array( (int) $product->get_image_id() );
		foreach ( (array) $product->get_gallery_image_ids() as $gid ) {
			$ids[] = (int) $gid;
		}
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $vid ) {
				$ids[] = (int) get_post_thumbnail_id( $vid );
			}
		}

		$updated = 0;
		foreach ( array_unique( array_filter( $ids ) ) as $att_id ) {
			if ( self::image_used_by_other_product( $att_id, $product->get_id() ) ) {
				continue;
			}
			if ( self::write_image_meta( $att_id, $name ) ) {
				$updated++;
			}
		}
		return $updated;
	}

	private static function image_used_by_other_product( $att_id, $product_id ) {
		global $wpdb;
		$att  = (string) absint( $att_id );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT p.ID, p.post_type, p.post_parent FROM {$wpdb->postmeta} pm
			 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE p.post_type IN ( 'product', 'product_variation' ) AND p.post_status != 'trash'
			   AND ( ( pm.meta_key = '_thumbnail_id' AND pm.meta_value = %s )
			      OR ( pm.meta_key = '_product_image_gallery' AND ( pm.meta_value = %s OR pm.meta_value LIKE %s OR pm.meta_value LIKE %s OR pm.meta_value LIKE %s ) ) )",
			$att,
			$att,
			$wpdb->esc_like( $att ) . ',%',
			'%,' . $wpdb->esc_like( $att ),
			'%,' . $wpdb->esc_like( $att ) . ',%'
		) );
		foreach ( $rows as $row ) {
			$owner = ( 'product_variation' === $row->post_type ) ? (int) $row->post_parent : (int) $row->ID;
			if ( $owner && $owner !== (int) $product_id ) {
				return true;
			}
		}
		return false;
	}

	private static function write_image_meta( $att_id, $name ) {
		$post = get_post( $att_id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return false;
		}
		$changed = false;
		if ( $post->post_title !== $name ) {

			wp_update_post( array( 'ID' => (int) $att_id, 'post_title' => $name ) );
			$changed = true;
		}
		if ( get_post_meta( $att_id, '_wp_attachment_image_alt', true ) !== $name ) {
			update_post_meta( $att_id, '_wp_attachment_image_alt', $name );
			$changed = true;
		}
		return $changed;
	}

	public static function sync_image_meta_on_save( $product ) {
		self::sync_image_meta_for_product( $product );
	}

	public static function sync_variation_image_meta( $variation_id ) {
		$variation = wc_get_product( $variation_id );
		$parent    = $variation ? wc_get_product( $variation->get_parent_id() ) : null;
		$att_id    = (int) get_post_thumbnail_id( $variation_id );
		if ( ! $parent || ! $att_id ) {
			return;
		}
		$name = trim( wp_strip_all_tags( $parent->get_name() ) );
		if ( '' === $name || self::image_used_by_other_product( $att_id, $parent->get_id() ) ) {
			return;
		}
		self::write_image_meta( $att_id, $name );
	}

	public static function handle_sync_image_meta() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'hupiko' ) ), 403 );
		}
		check_ajax_referer( 'hupiko-sync-image-meta', 'nonce' );

		$page   = max( 1, absint( $_POST['paged'] ?? 1 ) );
		$result = self::sync_image_meta_batch( $page );

		wp_send_json_success( array(
			'updated'   => (int) $result['updated'],
			'scanned'   => (int) $result['scanned'],
			'next_page' => $result['next_page'],
		) );
	}

	public static function sync_image_meta_batch( $page = 1, $budget = 8 ) {
		$start   = time();
		$per     = 50;
		$updated = 0;
		$scanned = 0;

		do {
			$products = wc_get_products( array(
				'limit'   => $per,
				'page'    => $page,
				'status'  => 'publish',
				'orderby' => 'ID',
				'order'   => 'ASC',
			) );
			foreach ( $products as $product ) {
				$updated += self::sync_image_meta_for_product( $product );
				$scanned++;
			}
			if ( count( $products ) < $per ) {
				return array( 'updated' => $updated, 'scanned' => $scanned, 'next_page' => null );
			}
			$page++;
		} while ( ( time() - $start ) < $budget );

		return array( 'updated' => $updated, 'scanned' => $scanned, 'next_page' => $page );
	}

	public static function settings_fields() {
		if ( 'general' !== Hupiko_Settings::current_section() ) {
			return array();
		}

		if ( 'product_page' === Hupiko_Settings::current_tab() ) {
			return array(
				array(
					'title' => __( 'Product Page Display', 'hupiko' ),
					'type'  => 'title',
					'id'    => 'hupiko_product_page_section',
				),
				array(
					'title'    => __( 'Dimension format', 'hupiko' ),
					'desc'     => __( 'Use the W × L × H format', 'hupiko' ),
					'desc_tip' => __( 'Product dimensions are displayed as "W: 33 × L: 54 × H: 58 cm".', 'hupiko' ),
					'id'       => 'hupiko_catalog_dimension_format',
					'type'     => 'checkbox',
					'default'  => 'no',
				),
				array(
					'title'    => __( 'Second image first', 'hupiko' ),
					'desc'     => __( 'Enable per-product selection', 'hupiko' ),
					'desc_tip' => __( 'Adds a "Show second image first" checkbox to the product gallery box on the product editing screen.', 'hupiko' ),
					'hupiko_more' => __( 'On the product page of marked products the first gallery image is displayed first and the featured image second; shop lists and category pages are not affected. When this setting is off, all products show the featured image first as usual.', 'hupiko' ),
					'id'       => 'hupiko_catalog_second_image_first',
					'type'     => 'checkbox',
					'default'  => 'no',
				),
				array(
					'type' => 'sectionend',
					'id'   => 'hupiko_product_page_section',
				),
			);
		}

		return array(
			array(
				'title' => __( 'Catalog Display', 'hupiko' ),
				'type'  => 'title',
				'id'    => 'hupiko_catalog_section',
			),
			array(
				'title'    => __( 'Sort by discount', 'hupiko' ),
				'desc'     => __( 'Add sorting option', 'hupiko' ),
				'desc_tip' => __( 'Adds a "Sort by discount percentage" option to the shop ordering menu.', 'hupiko' ),
				'hupiko_more' => __( 'Adds a "Sort by discount percentage" option to the shop ordering menu, so customers can list products from the highest discount to the lowest. For existing products, run the "Recalculate discount percentages for all products" button in the Tools section once. The discount percentage of newly saved products is calculated automatically. Technical field name for orderings in themes or other plugins: _discount_percentage.', 'hupiko' ),
				'id'       => 'hupiko_catalog_discount_sort',
				'type'     => 'checkbox',
				'default'  => 'no',
			),

			array(
				'title'    => __( 'Sales statistics', 'hupiko' ),
				'desc'     => __( 'Run the daily task', 'hupiko' ),
				'desc_tip' => __( 'Every night, each product\'s units sold in the last 7 and 30 days are calculated and saved.', 'hupiko' ),
				'hupiko_more' => __( 'Every night at 01:00, the number of units each product sold in the last 7 and 30 days is calculated and saved; orderings such as "best sellers of the last 30 days" can use it. While WooCommerce Analytics is off, the counts are not updated. Uses WooCommerce Analytics data. Technical field names for orderings in themes or other plugins: _weekly_sales_count, _monthly_sales_count.', 'hupiko' ),
				'id'       => 'hupiko_catalog_sales_aggregation',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Image title & alt text', 'hupiko' ),
				'desc'     => __( 'Set from the product name', 'hupiko' ),
				'desc_tip' => __( 'When you save a product, its image titles and alt texts are set from the product name.', 'hupiko' ),
				'hupiko_more' => __( 'When you save a product, the title and alt text of its featured, gallery and variation images are replaced with the product name. For the existing catalog, run the bulk update from the Tools section once. Otherwise visitors see the file name (e.g. "1_org_zoom-1138.jpg") in image zoom and lightbox captions, and search engines find empty alt texts. Images used by more than one product are skipped so a shared image (e.g. a size chart) does not carry a misleading name.', 'hupiko' ),
				'id'       => 'hupiko_catalog_image_meta_sync',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Filter count cache', 'hupiko' ),
				'desc'     => __( 'Disable the cache', 'hupiko' ),
				'desc_tip' => __( 'Product counts next to filters are recalculated on every page load.', 'hupiko' ),
				'hupiko_more' => __( 'Layered nav (filter) product counts are recalculated on every request. <strong>Note:</strong> increases query load under heavy traffic.', 'hupiko' ),
				'id'       => 'hupiko_catalog_layered_nav_no_cache',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_catalog_section',
			),
		);
	}

	public static function settings_extra() {

		if ( 'catalog' !== Hupiko_Settings::current_tab() || 'general' !== Hupiko_Settings::current_section() ) {
			return;
		}

		Hupiko_Settings::tool_card_open( array( 'title' => __( 'Update sales counts', 'hupiko' ) ) );
		?>
		<p class="description"><?php echo esc_html__( 'Runs the nightly sales statistics task right away: weekly and monthly sales counts are recalculated for every product. Useful when you have just turned the setting on and do not want to wait until 01:00. This tool runs once; the "Sales statistics" setting must be on for the counts to stay fresh every night.', 'hupiko' ); ?></p>
		<p style="margin-bottom:0;">
			<button type="button" class="button" id="hupiko-agg-btn" data-nonce="<?php echo esc_attr( wp_create_nonce( 'hupiko-run-aggregation' ) ); ?>"><?php echo esc_html__( 'Update sales metas now', 'hupiko' ); ?></button>
			<span id="hupiko-agg-status" class="description" aria-live="polite" style="min-height:1em;"></span>
		</p>
		<?php
		Hupiko_Settings::tool_card_close();
		Hupiko_Settings::tool_card_open( array( 'title' => __( 'Recalculate discount percentages', 'hupiko' ) ) );
		?>
		<p class="description"><?php echo esc_html__( 'Calculates the discount percentage of every product in your existing catalog, so that "Sort by discount percentage" also covers older products you have not saved recently. Run it once after turning the setting on; products you save from then on are updated automatically. While the "Sort by discount" setting is off, the calculated percentages are not used in the store.', 'hupiko' ); ?></p>
		<p style="margin-bottom:0;">
			<button type="button" class="button" id="hupiko-recalc-btn" data-nonce="<?php echo esc_attr( wp_create_nonce( 'hupiko-recalc-discounts' ) ); ?>"><?php echo esc_html__( 'Recalculate discount percentages for all products', 'hupiko' ); ?></button>
			<span id="hupiko-recalc-status" class="description" aria-live="polite" style="min-height:1em;"></span>
		</p>
		<?php
		Hupiko_Settings::tool_card_close();
		Hupiko_Settings::tool_card_open( array( 'title' => __( 'Set image titles and alt texts', 'hupiko' ) ) );
		?>
		<p class="description"><?php echo esc_html__( 'Goes through every published product and writes the product name into the title and alt text of its featured, gallery and variation images; images used by more than one product are skipped. Run it once for the existing catalog. With the "Image title & alt text" setting turned on, images stay in sync as you keep saving products.', 'hupiko' ); ?></p>
		<p style="margin-bottom:0;">
			<button type="button" class="button" id="hupiko-imgmeta-btn" data-nonce="<?php echo esc_attr( wp_create_nonce( 'hupiko-sync-image-meta' ) ); ?>"><?php echo esc_html__( 'Set image titles and alt texts from product names', 'hupiko' ); ?></button>
			<button type="button" class="button" id="hupiko-imgmeta-stop" style="display:none;"><?php echo esc_html__( 'Stop', 'hupiko' ); ?></button>
			<span id="hupiko-imgmeta-status" class="description" aria-live="polite" style="min-height:1em;"></span>
		</p>
		<?php
		Hupiko_Settings::tool_card_close();
		$inline_vars = array(
			'__HUPIKO_JS_0__' => wp_json_encode( __( 'The operation could not be completed - please try again.', 'hupiko' ) ),
			/* translators: %d: number of updated products */
			'__HUPIKO_JS_1__' => wp_json_encode( __( 'Sales counts were updated for %d products.', 'hupiko' ) ),
			'__HUPIKO_JS_2__' => wp_json_encode( __( 'Working... sales counts are being updated.', 'hupiko' ) ),
			'__HUPIKO_JS_3__' => wp_json_encode( __( 'This recalculates the weekly and monthly sales counts for every product. Continue?', 'hupiko' ) ),
			/* translators: %d: number of processed products */
			'__HUPIKO_JS_4__' => wp_json_encode( __( 'Working... %d products processed.', 'hupiko' ) ),
			/* translators: %d: number of processed products */
			'__HUPIKO_JS_5__' => wp_json_encode( __( 'Discount percentages were recalculated for %d products.', 'hupiko' ) ),
			'__HUPIKO_JS_6__' => wp_json_encode( __( 'This recalculates the discount percentage of every product in the catalog. Continue?', 'hupiko' ) ),
			/* translators: 1: number of scanned products, 2: number of updated images */
			'__HUPIKO_JS_7__' => wp_json_encode( __( 'Working... %1$d products scanned, %2$d images updated.', 'hupiko' ) ),
			/* translators: %d: number of updated images */
			'__HUPIKO_JS_8__' => wp_json_encode( __( 'Title and alt text of %d images were set from product names.', 'hupiko' ) ),
			/* translators: 1: number of scanned products, 2: number of updated images */
			'__HUPIKO_JS_9__' => wp_json_encode( __( 'Stopped. %1$d products scanned, %2$d images updated.', 'hupiko' ) ),
		);
		$inline_js = <<<'HUPIKOJS'
		( function ( $ ) {
			var COMMON = {
				failed: __HUPIKO_JS_0__
			};

			function tool( cfg ) {
				var $btn = $( cfg.btn ), $status = $( cfg.status );
				var $stop = cfg.stop ? $( cfg.stop ) : null;
				var running = false, stopped = false, acc = {};

				function finish( msg ) {
					running = false;
					$btn.prop( 'disabled', false );
					if ( window.hupikoBusy ) { window.hupikoBusy( $btn, false ); }
					if ( $stop ) { $stop.hide(); }
					$status.text( msg );
				}

				function batch( params ) {
					$.post( ajaxurl, $.extend( { action: cfg.action, nonce: $btn.data( 'nonce' ) }, params ) )
						.done( function ( res ) {
							if ( ! res || ! res.success ) {
								finish( ( res && res.data && res.data.message ) || COMMON.failed );
								return;
							}
							var d = res.data || {};
							cfg.reduce( acc, d );
							if ( stopped ) {
								finish( cfg.stopped( acc ) );
								return;
							}
							var next = d[ cfg.nextKey ];
							if ( next ) {
								$status.text( cfg.working( acc ) );
								var np = {};
								np[ cfg.nextParam ] = next;
								if ( cfg.carryDone ) { np.done = acc.done; }
								batch( np );
							} else {
								finish( cfg.done( acc ) );
							}
						} )
						.fail( function () { finish( COMMON.failed ); } );
				}

				function start() {
					running = true;
					stopped = false;
					acc = {};
					cfg.init( acc );
					$btn.prop( 'disabled', true );
					if ( window.hupikoBusy ) { window.hupikoBusy( $btn, true ); }
					if ( $stop ) { $stop.show().prop( 'disabled', false ); }
					$status.text( cfg.working( acc ) );
					batch( cfg.first || {} );
				}

				$btn.on( 'click', function () {
					if ( running ) { return; }
					if ( ! cfg.confirm ) { start(); return; }
					if ( window.hupikoConfirm ) {
						window.hupikoConfirm( { message: cfg.confirm, tone: 'default', confirmLabel: $.trim( $btn.text() ) }, start );
					} else if ( window.confirm( cfg.confirm ) ) {
						start();
					}
				} );

				if ( $stop ) {
					$stop.on( 'click', function () {
						if ( ! running ) { return; }
						stopped = true;
						$stop.prop( 'disabled', true );
					} );
				}
			}

			var AGG = {
				done:    __HUPIKO_JS_1__,
				working: __HUPIKO_JS_2__,
				confirm: __HUPIKO_JS_3__
			};
			tool( {
				btn: '#hupiko-agg-btn', status: '#hupiko-agg-status',
				action: 'hupiko_run_aggregation', nextKey: 'next_page', confirm: AGG.confirm,
				init: function ( a ) { a.updated = 0; },
				reduce: function ( a, d ) { a.updated = parseInt( d.updated, 10 ) || 0; },
				working: function () { return AGG.working; },
				done: function ( a ) { return AGG.done.replace( '%d', a.updated ); }
			} );

			var RECALC = {
				working: __HUPIKO_JS_4__,
				done:    __HUPIKO_JS_5__,
				confirm: __HUPIKO_JS_6__
			};
			tool( {
				btn: '#hupiko-recalc-btn', status: '#hupiko-recalc-status',
				action: 'hupiko_recalc_discounts', nextKey: 'next_page', nextParam: 'paged', carryDone: true,
				first: { paged: 1 }, confirm: RECALC.confirm,
				init: function ( a ) { a.done = 0; },
				reduce: function ( a, d ) { a.done = parseInt( d.done, 10 ) || 0; },
				working: function ( a ) { return RECALC.working.replace( '%d', a.done ); },
				done: function ( a ) { return RECALC.done.replace( '%d', a.done ); }
			} );

			var IMG = {
				working: __HUPIKO_JS_7__,
				done:    __HUPIKO_JS_8__,
				stopped: __HUPIKO_JS_9__
			};
			function imgFill( tpl, a ) { return tpl.replace( '%1$d', a.scanned ).replace( '%2$d', a.updated ); }
			tool( {
				btn: '#hupiko-imgmeta-btn', status: '#hupiko-imgmeta-status', stop: '#hupiko-imgmeta-stop',
				action: 'hupiko_sync_image_meta', nextKey: 'next_page', nextParam: 'paged',
				first: { paged: 1 },
				init: function ( a ) { a.scanned = 0; a.updated = 0; },
				reduce: function ( a, d ) {
					a.scanned += parseInt( d.scanned, 10 ) || 0;
					a.updated += parseInt( d.updated, 10 ) || 0;
				},
				working: function ( a ) { return imgFill( IMG.working, a ); },
				done: function ( a ) { return IMG.done.replace( '%d', a.updated ); },
				stopped: function ( a ) { return imgFill( IMG.stopped, a ); }
			} );
		} )( jQuery );
HUPIKOJS;
		wp_print_inline_script_tag( strtr( $inline_js, $inline_vars ) );
	}
}
