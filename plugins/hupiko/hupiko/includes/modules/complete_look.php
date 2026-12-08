<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Complete_Look {

	const TAGS_OPTION = 'hupiko_complete_look_tags';

	const LEGACY_EXCLUDED_OPTION = 'hupiko_complete_look_excluded_tags';

	public static function init() {

		if ( ! shortcode_exists( 'hupiko-completelook' ) ) {
			add_shortcode( 'hupiko-completelook', array( __CLASS__, 'shortcode' ) );
		}

		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'clean_structured_description' ), 10, 2 );

		if ( false === get_option( self::TAGS_OPTION ) ) {

			add_action( 'init', array( __CLASS__, 'migrate_excluded_tags' ), 20 );
		}

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 99999 );

		if ( is_admin() ) {

			add_filter( 'woocommerce_admin_settings_sanitize_option_' . self::TAGS_OPTION, array( 'Hupiko_Returns', 'sanitize_checkgrid' ), 10, 3 );
		}
	}

	public static function migrate_excluded_tags() {
		if ( false !== get_option( self::TAGS_OPTION ) ) {
			return;
		}
		$all = get_terms( array(
			'taxonomy'   => 'product_tag',
			'hide_empty' => false,
			'fields'     => 'ids',
		) );
		if ( is_wp_error( $all ) ) {
			return;
		}
		$excluded = array_map( 'absint', (array) get_option( self::LEGACY_EXCLUDED_OPTION, array() ) );
		$included = array_values( array_diff( array_map( 'absint', $all ), $excluded ) );
		update_option( self::TAGS_OPTION, array_map( 'strval', $included ) );
		delete_option( self::LEGACY_EXCLUDED_OPTION );
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'baslik' => '', 'title' => '', 'limit' => 4 ), $atts, 'hupiko-completelook' );

		if ( is_admin() || wp_doing_ajax() || wp_is_json_request() || is_feed() || doing_action( 'wp_head' ) || doing_action( 'wp_footer' ) ) {
			return '';
		}
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return '';
		}
		$product_id = get_queried_object_id();
		if ( ! $product_id ) {
			return '';
		}

		$limit = absint( $atts['limit'] );
		$limit = max( 1, min( 12, $limit ? $limit : 4 ) );

		$ids = self::related_ids( $product_id, $limit );
		if ( ! $ids ) {
			return '';
		}

		_prime_post_caches( $ids, false, false );
		$products = array();
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );

			if ( $p instanceof WC_Product && $p->is_in_stock() ) {
				$products[] = $p;
			}
			if ( count( $products ) >= $limit ) {
				break;
			}
		}
		if ( ! $products ) {
			return '';
		}

		$title = trim( (string) $atts['baslik'] );
		if ( '' === $title ) {
			$title = trim( (string) $atts['title'] );
		}
		if ( '' === $title ) {
			$title = __( 'Complete the look', 'hupiko' );
		}

		$rows     = '';
		$has_ajax = false;
		foreach ( $products as $p ) {
			$rows .= self::render_row( $p, $has_ajax );
		}

		if ( $has_ajax ) {

			wp_enqueue_script( 'wc-add-to-cart' );
			wp_enqueue_script( 'wc-cart-fragments' );
		}

		wp_enqueue_style( 'hupiko-complete-look', HUPIKO_URL . 'assets/complete-look.css', array(), HUPIKO_VERSION );

		return '<div class="hupiko-cl">'
			. '<div class="hupiko-cl-title">' . esc_html( $title ) . '</div>'
			. '<div class="hupiko-cl-list">' . $rows . '</div>'
			. '</div>';
	}

	private static function related_ids( $product_id, $limit ) {
		$tag_ids = wp_get_post_terms( $product_id, 'product_tag', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $tag_ids ) || ! $tag_ids ) {
			return array();
		}

		$included = array_map( 'absint', (array) get_option( self::TAGS_OPTION, array() ) );
		$tag_ids  = array_values( array_intersect( array_map( 'absint', $tag_ids ), $included ) );
		if ( ! $tag_ids ) {
			return array();
		}

		$tt_ids = array();
		foreach ( $tag_ids as $tid ) {
			$term = get_term( $tid, 'product_tag' );
			if ( $term && ! is_wp_error( $term ) ) {
				$tt_ids[] = (int) $term->term_taxonomy_id;
			}
		}
		if ( ! $tt_ids ) {
			return array();
		}

		$visibility = array_values( array_intersect_key(
			wc_get_product_visibility_term_ids(),
			array( 'exclude-from-catalog' => 1, 'outofstock' => 1 )
		) );

		$clauses_cb = function ( $clauses ) use ( $tt_ids ) {
			global $wpdb;
			$ids                 = array_map( 'intval', $tt_ids );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tablo adları $wpdb'den, IN listesi %d yer tutucularıyla prepare'de.
			$clauses['join']    .= $wpdb->prepare( " INNER JOIN {$wpdb->term_relationships} hcl_tr ON hcl_tr.object_id = {$wpdb->posts}.ID AND hcl_tr.term_taxonomy_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids );
			$clauses['join']    .= " LEFT JOIN {$wpdb->postmeta} hcl_sales ON hcl_sales.post_id = {$wpdb->posts}.ID AND hcl_sales.meta_key = 'total_sales'";
			$clauses['groupby']  = "{$wpdb->posts}.ID";
			$clauses['orderby']  = "COUNT(DISTINCT hcl_tr.term_taxonomy_id) DESC, MAX(CAST(hcl_sales.meta_value AS SIGNED)) DESC, {$wpdb->posts}.post_date DESC";
			return $clauses;
		};

		add_filter( 'posts_clauses', $clauses_cb, 20 );
		$query = new WP_Query( array(
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'fields'                 => 'ids',
			'posts_per_page'         => $limit + 2,
			'post__not_in'           => array( $product_id ),
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				'relation' => 'AND',
				array(
					'taxonomy' => 'product_tag',
					'field'    => 'term_id',
					'terms'    => $tag_ids,
				),
				array(
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => $visibility,
					'operator' => 'NOT IN',
				),
			),
		) );
		remove_filter( 'posts_clauses', $clauses_cb, 20 );

		return array_map( 'absint', $query->posts );
	}

	private static function render_row( $p, &$has_ajax ) {
		$permalink = $p->get_permalink();
		$name      = $p->get_name();

		$icons = '<svg class="hupiko-cl-ic-plus" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="M12 5v14"/></svg>'
			. '<svg class="hupiko-cl-ic-check" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';

		if ( $p->is_type( 'simple' ) && $p->is_purchasable() && $p->is_in_stock() ) {
			$has_ajax = true;
			$button   = sprintf(
				'<a href="%1$s" data-product_id="%2$d" data-quantity="1" rel="nofollow" class="hupiko-cl-add add_to_cart_button ajax_add_to_cart product_type_simple" aria-label="%3$s">%4$s</a>',
				esc_url( $p->add_to_cart_url() ),
				$p->get_id(),
				/* translators: %s: ürün adı */
				esc_attr( sprintf( __( 'Add to cart: %s', 'hupiko' ), $name ) ),
				wp_kses( $icons, Hupiko_Settings::svg_allowed_html() )
			);
		} else {
			$button = sprintf(
				'<a href="%1$s" class="hupiko-cl-add hupiko-cl-goto" aria-label="%2$s">%3$s</a>',
				esc_url( $permalink ),
				/* translators: %s: ürün adı */
				esc_attr( sprintf( __( 'Select options: %s', 'hupiko' ), $name ) ),
				wp_kses( $icons, Hupiko_Settings::svg_allowed_html() )
			);
		}

		return '<div class="hupiko-cl-row">'
			. '<a class="hupiko-cl-thumb" href="' . esc_url( $permalink ) . '">' . wp_kses( Hupiko_Bundles::thumb_html( $p ), Hupiko_Bundles::allowed_html() ) . '</a>'
			. '<div class="hupiko-cl-info">'
			. '<a class="hupiko-cl-name" href="' . esc_url( $permalink ) . '">' . esc_html( $name ) . '</a>'

			. '<span class="hupiko-cl-price">' . wp_kses_post( $p->get_price_html() ) . '</span>'
			. '</div>'
			. $button
			. '</div>';
	}

	public static function enqueue_assets() {
		wp_enqueue_style( 'hupiko-complete-look', HUPIKO_URL . 'assets/complete-look.css', array(), HUPIKO_VERSION );
	}

	public static function clean_structured_description( $markup, $product ) {
		if ( ! $product instanceof WC_Product || ! isset( $markup['description'] ) ) {
			return $markup;
		}
		$raw = $product->get_short_description() ? $product->get_short_description() : $product->get_description();
		if ( false === strpos( $raw, '[hupiko-completelook' ) ) {
			return $markup;
		}
		$raw                   = preg_replace( '/\[hupiko-completelook[^\]]*\]/', '', $raw );
		$markup['description'] = wp_strip_all_tags( do_shortcode( $raw ) );
		return $markup;
	}

	public static function settings_fields() {
		if ( 'look' !== Hupiko_Settings::current_section() ) {
			return array();
		}

		$options = array();
		$tags    = get_terms( array(
			'taxonomy'   => 'product_tag',
			'hide_empty' => false,
			'orderby'    => 'name',
		) );
		if ( ! is_wp_error( $tags ) ) {
			foreach ( $tags as $tag ) {
				$options[ (string) $tag->term_id ] = $tag->name;
			}
		}

		return array(
			array(
				'title' => __( 'Complete the look', 'hupiko' ),
				'type'  => 'title',
				'desc'  => __( 'The <code>[hupiko-completelook]</code> shortcode you add into the product page content lists other products sharing a tag with the current product: image, name, price and an add-to-cart button. Products sharing more tags come first, ties are broken by sales; out-of-stock products are hidden. Optional parameters: <code>title</code> and <code>limit</code> (product count, default 4).', 'hupiko' ),
				'id'    => 'hupiko_complete_look_section',
				'hupiko_preview' => 'complete-look.webp',
			),
			array(
				'title'   => __( 'Included tags', 'hupiko' ),
				'desc'    => __( 'Products are matched only through the checked tags. If none is checked, the list is not shown.', 'hupiko' ),
				'hupiko_more' => __( 'Check tags that group products meant to be shown together (e.g. a "combo-blue" tag). Leave broad tags that cover most of the catalog (e.g. "discounted products") unchecked, otherwise the list turns into a site-wide best sellers list. New tags are not included automatically.', 'hupiko' ),
				'id'      => self::TAGS_OPTION,
				'type'    => 'hupiko_checkgrid',
				'options' => $options,
				'default' => array(),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_complete_look_section',
			),
		);
	}

}
