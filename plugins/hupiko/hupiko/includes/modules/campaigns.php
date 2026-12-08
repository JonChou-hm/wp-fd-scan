<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Campaigns {

	const MAX_RULES = 20;

	const RULE_KEYS = array( 'enabled', 'label', 'order', 'scope', 'cats', 'tags', 'percent', 'exclude_sale', 'base', 'bundles', 'start', 'end', 'delete' );

	private static $bundle_ctx_depth = 0;

	private static $rules_cache = null;

	private static $resolved = array();

	private static $apply_cache = null;

	private static $raw_rest_depth = 0;

	public static function flush_runtime_cache() {
		self::$rules_cache      = null;
		self::$resolved         = array();
		self::$apply_cache      = null;
		self::$boundaries_cache = null;
	}

	const BOUNDARY_HOOK = 'hupiko_campaigns_boundary';

	const RECALC_HOOK = 'hupiko_campaigns_recalc';

	public static function init() {

		add_action( self::BOUNDARY_HOOK, array( __CLASS__, 'boundary_event' ) );
		add_action( self::RECALC_HOOK, array( __CLASS__, 'run_recalc' ) );

		add_action( 'woocommerce_after_product_object_save', array( __CLASS__, 'forget_product' ), 10 );

		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );

		add_action( 'updated_option', array( __CLASS__, 'option_updated' ), 10, 3 );
		add_action( 'added_option', array( __CLASS__, 'option_changed' ), 10, 1 );
		add_action( 'deleted_option', array( __CLASS__, 'option_changed' ), 10, 1 );

		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line_item_meta' ), 10, 3 );

		if ( hupiko_on( 'hupiko_campaigns_enabled' ) ) {

			add_action( 'woocommerce_product_object_updated_props', array( __CLASS__, 'product_props_changed' ), 10, 2 );
			add_action( 'set_object_terms', array( __CLASS__, 'product_terms_changed' ), 10, 6 );

			add_filter( 'hupiko_discount_percentage', array( __CLASS__, 'filter_discount_percentage' ), 10, 2 );
		}

		if ( is_admin() && ! wp_doing_ajax() ) {

			add_action( 'woocommerce_admin_field_hupiko_campaign_rules', array( __CLASS__, 'render_rules_field' ) );
			add_action( 'woocommerce_admin_field_hupiko_campaigns_page_select', array( __CLASS__, 'render_page_select_field' ) );
			add_action( 'woocommerce_admin_field_hupiko_campaign_custom_cards', array( __CLASS__, 'render_custom_cards_field' ) );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_campaigns_custom_cards', array( __CLASS__, 'sanitize_custom_cards' ), 10, 3 );

			add_action( 'update_option_hupiko_campaigns_custom_cards', array( __CLASS__, 'custom_cards_updated' ), 10, 0 );
			add_action( 'add_option_hupiko_campaigns_custom_cards', array( __CLASS__, 'custom_cards_updated' ), 10, 0 );

			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_campaigns_page_note', array( __CLASS__, 'sanitize_page_note' ), 10, 3 );
			add_action( 'admin_post_hupiko_create_campaigns_page', array( __CLASS__, 'create_campaigns_page' ) );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_campaigns_rules_ui', array( __CLASS__, 'sanitize_rules_ui' ), 10, 3 );

			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_campaigns_enabled', array( __CLASS__, 'sanitize_enabled' ), 10, 3 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		}

		add_shortcode( 'hupiko-campaigns', array( __CLASS__, 'shortcode_page' ) );
		if ( hupiko_on( 'hupiko_campaigns_page_enabled' ) ) {
			add_filter( 'the_content', array( __CLASS__, 'append_to_page' ) );
		}

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 99999 );

		if ( ! hupiko_on( 'hupiko_campaigns_enabled' ) ) {
			return;
		}

		add_filter( 'woocommerce_product_get_price', array( __CLASS__, 'filter_price' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_price', array( __CLASS__, 'filter_variation_price' ), 10, 2 );
		add_filter( 'woocommerce_variation_prices_price', array( __CLASS__, 'filter_variation_prices_price' ), 10, 3 );
		add_filter( 'woocommerce_get_variation_prices_hash', array( __CLASS__, 'filter_prices_hash' ), 10, 2 );
		add_filter( 'woocommerce_product_is_on_sale', array( __CLASS__, 'filter_is_on_sale' ), 10, 2 );

		add_filter( 'woocommerce_product_get_sale_price', array( __CLASS__, 'filter_sale_price' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_sale_price', array( __CLASS__, 'filter_sale_price' ), 10, 2 );
		add_filter( 'woocommerce_variation_prices_sale_price', array( __CLASS__, 'filter_variation_prices_sale_price' ), 10, 3 );

		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'rest_enter' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'rest_leave' ), 10, 3 );

		add_action( 'hupiko_bundles_pricing_ctx', array( __CLASS__, 'bundle_ctx' ) );

		add_action( 'hupiko_bundles_pricing_ctx_suspend', array( __CLASS__, 'bundle_ctx_suspend' ) );
		add_action( 'hupiko_bundles_pricing_ctx_resume', array( __CLASS__, 'bundle_ctx_resume' ) );

		add_shortcode( 'hupiko-campaigndiscount', array( __CLASS__, 'shortcode_discount' ) );

		add_shortcode( 'hupiko-cartprice', array( __CLASS__, 'shortcode_cart_exclusive' ) );

		if ( 'yes' === get_option( 'hupiko_campaigns_countdown', 'yes' ) ) {
			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'countdown_badge' ), 11 );

			add_action( 'woocommerce_before_add_to_cart_form', array( __CLASS__, 'countdown_badge' ), 4 );
		}

	}

	private static function rule_prefix( $id ) {
		return 'hupiko_campaigns_r' . absint( $id ) . '_';
	}

	public static function rule_ids() {
		$ids = get_option( 'hupiko_campaigns_rule_ids', array() );
		return array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	}

	public static function next_rule_id() {
		$ids = self::rule_ids();
		return max( (int) get_option( 'hupiko_campaigns_next_rule_id', 1 ), $ids ? max( $ids ) + 1 : 1, 1 );
	}

	public static function sorted_rule_ids() {
		$ids = self::rule_ids();
		usort( $ids, function ( $a, $b ) {
			$oa = (int) get_option( self::rule_prefix( $a ) . 'order', $a );
			$ob = (int) get_option( self::rule_prefix( $b ) . 'order', $b );
			return $oa === $ob ? $a <=> $b : $oa <=> $ob;
		} );
		return $ids;
	}

	public static function boundary_timestamp( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}
		$dt = DateTime::createFromFormat( 'Y-m-d\TH:i', $value, wp_timezone() );
		return $dt ? $dt->getTimestamp() : null;
	}

	public static function rule_status( $rid, $enabled ) {

		if ( '' !== self::rule_problem( $rid ) ) {
			return 'incomplete';
		}

		if ( ! $enabled || ! hupiko_on( 'hupiko_campaigns_enabled' ) ) {
			return 'inactive';
		}
		$p     = self::rule_prefix( $rid );
		$now   = time();
		$start = self::boundary_timestamp( get_option( $p . 'start', '' ) );
		$end   = self::boundary_timestamp( get_option( $p . 'end', '' ) );
		if ( null !== $start && $now < $start ) {
			return 'scheduled';
		}
		if ( null !== $end && $now >= $end ) {
			return 'ended';
		}

		return self::shadowing_rule( $rid ) ? 'shadowed' : 'active';
	}

	public static function rule_problem( $rid ) {
		$p       = self::rule_prefix( $rid );
		$percent = (int) get_option( $p . 'percent', 0 );
		if ( $percent < 1 || $percent > 99 ) {
			return __( 'No discount percentage is set, so the rule does not run.', 'hupiko' );
		}
		$scope = (string) get_option( $p . 'scope', 'cats' );
		if ( 'tags' === $scope ) {
			if ( ! self::existing_terms( get_option( $p . 'tags', array() ), 'product_tag' ) ) {
				return __( 'No tag is picked, so the rule runs on no product.', 'hupiko' );
			}
		} elseif ( 'all' !== $scope && ! self::existing_terms( get_option( $p . 'cats', array() ), 'product_cat' ) ) {
			return __( 'No category is picked, so the rule runs on no product.', 'hupiko' );
		}
		$start = self::boundary_timestamp( get_option( $p . 'start', '' ) );
		$end   = self::boundary_timestamp( get_option( $p . 'end', '' ) );
		if ( null !== $start && null !== $end && $end <= $start ) {
			return __( 'The end date is not after the start date, so the rule never runs.', 'hupiko' );
		}
		return '';
	}

	private static function existing_terms( $ids, $taxonomy ) {
		$out = array();
		foreach ( array_filter( array_map( 'absint', (array) $ids ) ) as $term_id ) {
			$term = get_term( $term_id, $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) {
				$out[] = $term_id;
			}
		}
		return $out;
	}

	public static function shadowing_rule( $rid ) {
		$rid    = (int) $rid;
		$before = array();
		foreach ( self::rules() as $rule ) {
			if ( $rid === (int) $rule['id'] ) {
				foreach ( $before as $upper ) {
					if ( ! empty( $upper['exclude_sale'] ) && empty( $rule['exclude_sale'] ) ) {
						continue;
					}
					if ( Hupiko_Rule_Accordion::scope_covers( $upper, $rule ) ) {
						return $upper;
					}
				}
				return null;
			}
			$before[] = $rule;
		}
		return null;
	}

	public static function rule_note( $rid ) {
		$problem = self::rule_problem( $rid );
		if ( '' !== $problem ) {
			return $problem;
		}
		$upper = hupiko_on( self::rule_prefix( $rid ) . 'enabled' ) && hupiko_on( 'hupiko_campaigns_enabled' ) ? self::shadowing_rule( $rid ) : null;
		if ( ! $upper ) {
			return '';
		}
		return sprintf(
			/* translators: %s: üstteki (gölgeleyen) kuralın adı */
			__( 'All its products fall under rule %s higher in the list, so this rule never applies. Move it up or narrow the rule above.', 'hupiko' ),
			'' !== $upper['label'] ? $upper['label'] : '#' . (int) $upper['id']
		);
	}

	public static function deal_phrase( $rid ) {
		$percent = (int) get_option( self::rule_prefix( $rid ) . 'percent', 0 );
		return $percent ? sprintf( /* translators: %d: indirim yüzdesi */ __( '%d%% off', 'hupiko' ), $percent ) : '';
	}

	public static function hub_rows() {
		$rows = array();
		$pos  = 0;
		foreach ( self::sorted_rule_ids() as $id ) {
			$pos++;
			$p      = self::rule_prefix( $id );
			$scope  = (string) get_option( $p . 'scope', 'cats' );
			$scope  = in_array( $scope, array( 'all', 'cats', 'tags' ), true ) ? $scope : 'cats';
			$cats   = array_filter( array_map( 'absint', (array) get_option( $p . 'cats', array() ) ) );
			$tags   = array_filter( array_map( 'absint', (array) get_option( $p . 'tags', array() ) ) );
			$deal   = self::deal_phrase( $id );
			$status = self::rule_status( $id, hupiko_on( $p . 'enabled' ) );
			$rows[] = array(
				'id'     => (int) $id,
				'name'   => Hupiko_Rule_Accordion::rule_title( get_option( $p . 'label', '' ), $scope, $cats, $tags, $deal, $pos ),
				'scope'  => Hupiko_Rule_Accordion::scope_chip( $scope, $cats, $tags )
					. ( 'yes' === get_option( $p . 'exclude_sale', 'no' )
						? ' · ' . __( 'sale items excluded', 'hupiko' )
						: ( 'regular' === get_option( $p . 'base', 'current' ) ? ' · ' . __( 'from list price', 'hupiko' ) : '' ) ),
				'offer'  => $deal,
				'status' => $status,

				'warn'   => in_array( $status, array( 'incomplete', 'shadowed' ), true )
					? self::rule_note( $id )
					: ( class_exists( 'Hupiko_Bundles' ) ? Hupiko_Bundles::stacking_hub_note( 'campaign', $id ) : '' ),
				'warn_short' => 'shadowed' === $status ? Hupiko_Rule_Accordion::shadow_short( self::shadowing_rule( $id ) ) : '',
			);
		}
		return $rows;
	}

	public static function rules() {
		if ( null !== self::$rules_cache ) {
			return self::$rules_cache;
		}

		$now   = time();
		$rules = array();
		foreach ( self::sorted_rule_ids() as $i ) {
			$p = self::rule_prefix( $i );
			if ( ! hupiko_on( $p . 'enabled' ) ) {
				continue;
			}
			$percent = (int) get_option( $p . 'percent', 0 );
			if ( $percent < 1 || $percent > 99 ) {
				continue;
			}
			$start = self::boundary_timestamp( get_option( $p . 'start', '' ) );
			$end   = self::boundary_timestamp( get_option( $p . 'end', '' ) );
			if ( ( null !== $start && $now < $start ) || ( null !== $end && $now >= $end ) ) {
				continue;
			}
			$scope = (string) get_option( $p . 'scope', 'cats' );
			$excl  = 'yes' === get_option( $p . 'exclude_sale', 'no' );
			$rules[] = array(
				'id'      => $i,
				'label'   => (string) get_option( $p . 'label', '' ),
				'order'   => (int) get_option( $p . 'order', $i ),
				'scope'   => in_array( $scope, array( 'all', 'cats', 'tags' ), true ) ? $scope : 'cats',
				'cats'    => self::expand_with_children( (array) get_option( $p . 'cats', array() ) ),

				'tags'    => array_filter( array_map( 'absint', (array) get_option( $p . 'tags', array() ) ) ),
				'percent' => $percent,
				'exclude_sale' => $excl,
				'base'    => ( ! $excl && 'regular' === get_option( $p . 'base', 'current' ) ) ? 'regular' : 'current',

				'bundles' => 'yes' === get_option( $p . 'bundles', 'yes' ),
				'start'   => $start,
				'end'     => $end,
			);
		}

		self::$rules_cache = $rules;
		return $rules;
	}

	private static function expand_with_children( $ids ) {
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return array();
		}
		$all = $ids;
		foreach ( $ids as $term_id ) {
			$children = get_term_children( $term_id, 'product_cat' );
			if ( ! is_wp_error( $children ) ) {
				$all = array_merge( $all, array_map( 'absint', $children ) );
			}
		}
		return array_values( array_unique( $all ) );
	}

	public static function exclude_tag_ids() {
		return array_filter( array_map( 'absint', (array) get_option( 'hupiko_bundles_exclude_tags', array() ) ) );
	}

	public static function excluded_by_tag( $product_id ) {
		$tags = self::exclude_tag_ids();
		return $tags && has_term( $tags, 'product_tag', absint( $product_id ) );
	}

	public static function rule_for_product( $product_id, $priced = null ) {
		foreach ( self::matching_rules( $product_id ) as $rule ) {
			if ( null !== $priced && self::excluded_by_sale( $rule, $priced ) ) {
				continue;
			}
			return $rule;
		}
		return null;
	}

	private static function matching_rules( $product_id ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return array();
		}
		if ( array_key_exists( $product_id, self::$resolved ) ) {
			return self::$resolved[ $product_id ];
		}

		if ( self::excluded_by_tag( $product_id ) ) {
			self::$resolved[ $product_id ] = array();
			return array();
		}

		$matches = array();
		foreach ( self::rules() as $rule ) {
			if ( 'all' === $rule['scope'] ) {
				$hit = true;
			} elseif ( 'tags' === $rule['scope'] ) {
				$hit = $rule['tags'] && has_term( $rule['tags'], 'product_tag', $product_id );
			} else {
				$hit = $rule['cats'] && has_term( $rule['cats'], 'product_cat', $product_id );
			}
			if ( ! $hit ) {
				continue;
			}
			$matches[] = $rule;

			if ( empty( $rule['exclude_sale'] ) ) {
				break;
			}
		}

		self::$resolved[ $product_id ] = $matches;
		return $matches;
	}

	public static function should_apply() {

		if ( self::$raw_rest_depth > 0 ) {
			return false;
		}
		if ( null !== self::$apply_cache ) {
			return self::$apply_cache;
		}

		$apply = true;
		if ( is_admin() && ! wp_doing_ajax() ) {
			$apply = false;
		} elseif ( wp_doing_cron() ) {
			$apply = false;
		} elseif ( is_admin() && wp_doing_ajax() && current_user_can( 'edit_products' ) ) {

			$apply = false;
		} else {
			$route = isset( $_GET['rest_route'] ) ? sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) : esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only request routing check, no state change.
			if ( false !== strpos( $route, 'wc/store' ) ) {
				$apply = true;
			} elseif ( preg_match( '#wc/v\d#', $route ) || false !== strpos( $route, 'wc-api' ) || false !== strpos( $route, 'hupiko/v1' ) ) {
				$apply = false;
			}
		}

		self::$apply_cache = (bool) apply_filters( 'hupiko_campaigns_should_apply', $apply, 'request', null );
		return self::$apply_cache;
	}

	private static function is_raw_route( $request ) {
		if ( ! ( $request instanceof WP_REST_Request ) ) {
			return false;
		}
		$route = (string) $request->get_route();
		return (bool) preg_match( '#^/wc/v\d#', $route ) || 0 === strpos( $route, '/hupiko/v1' );
	}

	public static function rest_enter( $response, $handler, $request ) {
		if ( self::is_raw_route( $request ) ) {
			++self::$raw_rest_depth;
		}
		return $response;
	}

	public static function rest_leave( $response, $handler, $request ) {
		if ( self::$raw_rest_depth > 0 && self::is_raw_route( $request ) ) {
			--self::$raw_rest_depth;
		}
		return $response;
	}

	public static function forget_product( $product ) {
		if ( $product instanceof WC_Product ) {
			unset( self::$resolved[ $product->get_id() ] );
			if ( $product->get_parent_id() ) {
				unset( self::$resolved[ $product->get_parent_id() ] );
			}
		}
	}

	public static function bundle_ctx( $start ) {
		self::$bundle_ctx_depth = $start ? self::$bundle_ctx_depth + 1 : max( 0, self::$bundle_ctx_depth - 1 );
	}

	private static $bundle_ctx_saved = 0;

	public static function bundle_ctx_suspend() {
		self::$bundle_ctx_saved = self::$bundle_ctx_depth;
		self::$bundle_ctx_depth = 0;
	}

	public static function bundle_ctx_resume() {
		self::$bundle_ctx_depth = self::$bundle_ctx_saved;
		self::$bundle_ctx_saved = 0;
	}

	public static function campaign_price( $price, $product, $rule_product_id ) {
		if ( '' === $price || null === $price || ! self::should_apply() ) {
			return $price;
		}

		$changes = $product->get_changes();
		if ( array_key_exists( 'price', $changes ) ) {
			return $price;
		}

		$rule = self::rule_for_product( $rule_product_id, $product );
		if ( ! $rule ) {
			return $price;
		}

		if ( self::$bundle_ctx_depth > 0 && ! $rule['bundles'] ) {
			return $price;
		}

		return self::rule_math( (float) $price, (float) $product->get_regular_price(), $rule );
	}

	private static function excluded_by_sale( $rule, $product ) {
		return ! empty( $rule['exclude_sale'] ) && $product instanceof WC_Product
			&& ! $product->is_type( array( 'variable', 'grouped' ) ) && $product->is_on_sale( 'edit' );
	}

	private static function rule_math( $current, $regular, $rule ) {
		$base = ( 'regular' === $rule['base'] && (float) $regular > 0 ) ? (float) $regular : (float) $current;
		return min( self::discounted_price( $base, $rule['percent'] ), (float) $current );
	}

	private static function discounted_price( $base, $percent ) {
		return hupiko_round_discounted( (float) $base * ( 1 - $percent / 100 ) );
	}

	public static function filter_price( $price, $product ) {
		return self::campaign_price( $price, $product, $product->get_id() );
	}

	public static function filter_variation_price( $price, $variation ) {
		return self::campaign_price( $price, $variation, $variation->get_parent_id() ?: $variation->get_id() );
	}

	public static function filter_variation_prices_price( $price, $variation, $product ) {
		return self::campaign_price( $price, $variation, $product->get_id() );
	}

	public static function filter_prices_hash( $hash, $product ) {
		$rules = self::should_apply() ? self::matching_rules( $product->get_id() ) : array();

		$fp = array();
		foreach ( $rules as $rule ) {
			$fp[] = array( $rule['id'], $rule['percent'], $rule['exclude_sale'], $rule['base'], ! ( self::$bundle_ctx_depth > 0 && ! $rule['bundles'] ) );
		}

		$hash['hupiko_campaigns'] = $fp ? array( $fp, hupiko_price_rounding() ) : false;
		return $hash;
	}

	public static function campaign_sale_price( $sale, $product, $rule_product_id ) {
		if ( ! self::should_apply() ) {
			return $sale;
		}
		$changes = $product->get_changes();
		if ( array_key_exists( 'price', $changes ) || array_key_exists( 'sale_price', $changes ) ) {
			return $sale;
		}
		$rule = self::rule_for_product( $rule_product_id, $product );
		if ( ! $rule || ( self::$bundle_ctx_depth > 0 && ! $rule['bundles'] ) ) {
			return $sale;
		}

		$price   = (float) $product->get_price();
		$regular = (float) $product->get_regular_price();
		if ( $regular > 0 && $price > 0 && $price < $regular && ( '' === (string) $sale || $price < (float) $sale ) ) {
			return $price;
		}
		return $sale;
	}

	public static function filter_sale_price( $sale, $product ) {
		$rule_id = $product->is_type( 'variation' ) ? ( $product->get_parent_id() ?: $product->get_id() ) : $product->get_id();
		return self::campaign_sale_price( $sale, $product, $rule_id );
	}

	public static function filter_variation_prices_sale_price( $sale, $variation, $product ) {
		return self::campaign_sale_price( $sale, $variation, $product->get_id() );
	}

	public static function filter_is_on_sale( $on_sale, $product ) {
		if ( $on_sale || ! self::should_apply() ) {
			return $on_sale;
		}

		$rule_product_id = $product->is_type( 'variation' ) ? ( $product->get_parent_id() ?: $product->get_id() ) : $product->get_id();
		$rule            = self::rule_for_product( $rule_product_id, $product );
		if ( ! $rule || ( self::$bundle_ctx_depth > 0 && ! $rule['bundles'] ) ) {
			return $on_sale;
		}

		if ( $product->is_type( array( 'simple', 'external', 'variation' ) ) ) {
			$price   = (float) $product->get_price();
			$regular = (float) $product->get_regular_price();
			return $regular > 0 && $price > 0 && $price < $regular;
		}

		return true;
	}

	const CHANGED_HOOK = 'wc_hupiko_campaigns_changed';

	private static $pending_change = null;

	private static $boundaries_cache = null;

	public static function catalog_price( $product ) {
		$raw = $product->get_price( 'edit' );
		if ( '' !== (string) $raw ) {
			return (float) $raw;
		}
		$regular = (float) $product->get_regular_price( 'edit' );
		$sale    = (float) $product->get_sale_price( 'edit' );
		return ( $sale > 0 && $sale < $regular && $product->is_on_sale( 'edit' ) ) ? $sale : $regular;
	}

	public static function effective_campaign( $product ) {
		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( $product );
		}
		if ( ! $product || ! hupiko_on( 'hupiko_campaigns_enabled' ) || $product->is_type( array( 'variable', 'grouped' ) ) ) {
			return null;
		}
		$rule_pid = $product->is_type( 'variation' ) ? ( $product->get_parent_id() ?: $product->get_id() ) : $product->get_id();

		$rule     = self::rule_for_product( $rule_pid, $product );
		if ( ! $rule ) {
			return null;
		}
		if ( ! (bool) apply_filters( 'hupiko_campaigns_should_apply', true, 'storefront-simulated', $product ) ) {
			return null;
		}
		$current = self::catalog_price( $product );
		if ( $current <= 0 ) {
			return null;
		}
		$regular = (float) $product->get_regular_price( 'edit' );
		$price   = self::rule_math( $current, $regular, $rule );
		if ( $price >= $current - 0.005 ) {
			return null;
		}

		$next = self::next_boundary();
		foreach ( array( $product->get_date_on_sale_from( 'edit' ), $product->get_date_on_sale_to( 'edit' ) ) as $sale_date ) {
			$ts = $sale_date ? $sale_date->getTimestamp() : null;
			if ( null !== $ts && $ts > time() && ( null === $next || $ts < $next ) ) {
				$next = $ts;
			}
		}

		$dec = wc_get_price_decimals();
		return array(
			'price'          => wc_format_decimal( $price, $dec ),
			'base_price'     => wc_format_decimal( $current, $dec ),
			'regular_price'  => wc_format_decimal( $regular > $current ? $regular : $current, $dec ),
			'percent'        => (int) $rule['percent'],
			'base_mode'      => $rule['base'],
			'label'          => self::rule_label( $rule ),
			'rule_id'        => (int) $rule['id'],
			'starts_at'      => self::iso_utc( $rule['start'] ),
			'ends_at'        => self::iso_utc( $rule['end'] ),
			'next_change_at' => self::iso_utc( $next ),
			'tax_inclusive'  => self::amounts_tax_inclusive(),
		);
	}

	public static function amounts_tax_inclusive() {
		return ! wc_tax_enabled() || wc_prices_include_tax();
	}

	private static function iso_utc( $ts ) {
		return null === $ts ? null : gmdate( 'Y-m-d\TH:i:s\Z', (int) $ts );
	}

	public static function next_boundary() {
		if ( null === self::$boundaries_cache ) {
			$now  = time();
			$list = array();
			if ( hupiko_on( 'hupiko_campaigns_enabled' ) ) {
				foreach ( self::rule_ids() as $id ) {
					$p = self::rule_prefix( $id );
					if ( ! hupiko_on( $p . 'enabled' ) ) {
						continue;
					}
					foreach ( array( 'start', 'end' ) as $key ) {
						$ts = self::boundary_timestamp( get_option( $p . $key, '' ) );
						if ( null !== $ts && $ts > $now ) {
							$list[] = $ts;
						}
					}
				}
			}
			self::$boundaries_cache = $list;
		}
		return self::$boundaries_cache ? min( self::$boundaries_cache ) : null;
	}

	public static function register_rest() {
		register_rest_route( 'hupiko/v1', '/campaigns/prices', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'rest_prices' ),
			'permission_callback' => function () {
				return current_user_can( 'manage_woocommerce' );
			},
			'args'                => array(
				'page'     => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'sanitize_callback' => 'absint' ),
				'per_page' => array( 'type' => 'integer', 'default' => 100, 'minimum' => 1, 'maximum' => 500, 'sanitize_callback' => 'absint' ),
			),
		) );
	}

	public static function rest_prices( $request ) {
		$data     = self::campaign_price_page( (int) $request['page'], (int) $request['per_page'] );
		$response = rest_ensure_response( $data );
		$response->header( 'X-WP-Total', (string) $data['total_candidates'] );
		$response->header( 'X-WP-TotalPages', (string) $data['total_pages'] );
		return $response;
	}

	public static function campaign_price_page( $page = 1, $per_page = 100 ) {
		$page     = max( 1, (int) $page );
		$per_page = min( 500, max( 1, (int) $per_page ) );
		$enabled  = hupiko_on( 'hupiko_campaigns_enabled' );
		$rows     = $enabled ? self::candidate_rows() : array();
		$total    = count( $rows );
		$slice    = array_slice( $rows, ( $page - 1 ) * $per_page, $per_page );
		$items    = array();

		if ( $slice ) {

			$ids = array();
			foreach ( $slice as $row ) {
				$ids[] = $row['id'];
				if ( $row['parent_id'] ) {
					$ids[] = $row['parent_id'];
				}
			}
			_prime_post_caches( array_values( array_unique( $ids ) ), true, true );
			foreach ( $slice as $row ) {
				$product = wc_get_product( $row['id'] );
				$eff     = $product ? self::effective_campaign( $product ) : null;
				if ( ! $eff ) {
					continue;
				}
				$items[] = array_merge(
					array(
						'id'        => (int) $row['id'],
						'parent_id' => (int) $row['parent_id'],
						'type'      => $product->get_type(),
						'sku'       => (string) $product->get_sku( 'edit' ),
					),
					$eff
				);
			}
		}

		return array(
			'as_of'            => self::iso_utc( time() ),
			'enabled'          => $enabled,
			'tax_inclusive'    => self::amounts_tax_inclusive(),
			'currency'         => get_woocommerce_currency(),
			'next_change_at'   => self::iso_utc( self::next_boundary() ),
			'page'             => $page,
			'per_page'         => $per_page,
			'total_candidates' => $total,
			'total_pages'      => max( 1, (int) ceil( $total / $per_page ) ),
			'items'            => $items,
		);
	}

	private static function candidate_rows() {
		$rules = self::rules();
		if ( ! $rules ) {
			return array();
		}
		$all  = false;
		$cats = array();
		$tags = array();
		foreach ( $rules as $rule ) {
			if ( 'all' === $rule['scope'] ) {
				$all = true;
			} elseif ( 'tags' === $rule['scope'] ) {
				$tags = array_merge( $tags, $rule['tags'] );
			} else {
				$cats = array_merge( $cats, $rule['cats'] );
			}
		}
		$query = array(
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'fields'                 => 'ids',
			'posts_per_page'         => -1,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);
		if ( ! $all ) {
			$tax = array( 'relation' => 'OR' );
			if ( $cats ) {
				$tax[] = array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => array_values( array_unique( $cats ) ), 'include_children' => false );
			}
			if ( $tags ) {
				$tax[] = array( 'taxonomy' => 'product_tag', 'field' => 'term_id', 'terms' => array_values( array_unique( $tags ) ) );
			}
			if ( count( $tax ) < 2 ) {
				return array();
			}
			$query['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- tek sorgu, sayfalı uç.
		}
		$ids = get_posts( $query );

		$parents  = array();
		$variable = array();
		foreach ( array_chunk( array_map( 'intval', $ids ), 500 ) as $chunk ) {
			update_object_term_cache( $chunk, 'product' );
			foreach ( $chunk as $id ) {
				if ( ! self::rule_for_product( $id ) ) {
					continue;
				}
				$types = get_the_terms( $id, 'product_type' );
				$type  = ( $types && ! is_wp_error( $types ) ) ? sanitize_title( current( $types )->name ) : 'simple';
				if ( 'grouped' === $type ) {
					continue;
				}
				$parents[] = array( $id, $type );
				if ( 'variable' === $type ) {
					$variable[] = $id;
				}
			}
		}

		$children = array();
		if ( $variable ) {
			global $wpdb;
			foreach ( array_chunk( $variable, 500 ) as $chunk ) {
				$chunk        = array_map( 'intval', $chunk );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- tablo adı $wpdb'den, IN listesi %d yer tutucularıyla prepare'de.
				$res = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_parent FROM {$wpdb->posts} WHERE post_type = 'product_variation' AND post_status = 'publish' AND post_parent IN (" . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ') ORDER BY post_parent ASC, menu_order ASC, ID ASC', $chunk ) );
				foreach ( (array) $res as $r ) {
					$children[ (int) $r->post_parent ][] = (int) $r->ID;
				}
			}
		}

		$rows = array();
		foreach ( $parents as $pair ) {
			list( $id, $type ) = $pair;
			if ( 'variable' === $type ) {
				foreach ( $children[ $id ] ?? array() as $vid ) {
					$rows[] = array( 'id' => $vid, 'parent_id' => $id );
				}
			} else {
				$rows[] = array( 'id' => $id, 'parent_id' => 0 );
			}
		}
		return $rows;
	}

	public static function option_changed( $option ) {
		if ( self::is_watched_option( $option ) ) {
			self::flush_runtime_cache();
			self::mark_changed( 'settings' );
		}
	}

	public static function option_updated( $option, $old_value, $value ) {

		if ( ! self::is_watched_option( $option ) || self::normalized_option( $old_value ) === self::normalized_option( $value ) ) {
			return;
		}
		self::option_changed( $option );
	}

	private static function is_watched_option( $option ) {
		$option = (string) $option;
		return 'hupiko_campaigns_enabled' === $option || 'hupiko_campaigns_rule_ids' === $option || 'hupiko_bundles_exclude_tags' === $option
			|| 'hupiko_price_rounding' === $option
			|| (bool) preg_match( '/^hupiko_campaigns_r\d+_(enabled|label|order|scope|cats|tags|percent|exclude_sale|base|start|end)$/', $option );
	}

	private static function normalized_option( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'normalized_option' ), $value );
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '';
		}
		return is_scalar( $value ) || null === $value ? (string) $value : maybe_serialize( $value );
	}

	public static function product_props_changed( $product, $updated_props ) {
		if ( ! $product instanceof WC_Product
			|| ! array_intersect( (array) $updated_props, array( 'price', 'regular_price', 'sale_price', 'date_on_sale_from', 'date_on_sale_to' ) ) ) {
			return;
		}
		$rule_pid = $product->is_type( 'variation' ) ? ( $product->get_parent_id() ?: $product->get_id() ) : $product->get_id();
		if ( self::rule_for_product( $rule_pid ) ) {
			self::mark_changed( 'product' );
		}
	}

	public static function product_terms_changed( $object_id, $terms, $tt_ids, $taxonomy, $append = false, $old_tt_ids = array() ) {
		if ( ! in_array( $taxonomy, array( 'product_cat', 'product_tag' ), true ) || 'product' !== get_post_type( $object_id ) ) {
			return;
		}
		$new = array_map( 'intval', (array) $tt_ids );
		$old = array_map( 'intval', (array) $old_tt_ids );
		sort( $new );
		sort( $old );
		if ( $new === $old ) {
			return;
		}
		unset( self::$resolved[ (int) $object_id ] );
		if ( self::rules() ) {
			self::mark_changed( 'product' );
		}
	}

	public static function mark_changed( $reason ) {
		if ( null === self::$pending_change ) {
			self::$pending_change = (string) $reason;
			add_action( 'shutdown', array( __CLASS__, 'flush_changed_event' ), 5 );
		}
	}

	public static function flush_changed_event() {
		if ( null === self::$pending_change ) {
			return;
		}
		$reason               = self::$pending_change;
		self::$pending_change = null;
		self::flush_runtime_cache();
		do_action( self::CHANGED_HOOK, $reason ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- wc_hupiko_*: WooCommerce Action webhook topics must start with wc_.
	}

	public static function settings_sections() {

		return array(
			'general' => __( 'Campaigns', 'hupiko' ),
		);
	}

	public static function settings_fields() {
		$section = Hupiko_Settings::current_section();
		if ( 'general' !== $section && '' !== $section ) {
			return array();
		}

		$fields = self::general_fields();
		return array_merge(
			$fields['head'],
			self::rules_fields(),
			self::custom_cards_fields(),
			Hupiko_Settings::fold(
				'campaigns_display',
				__( 'Display and Campaigns Page', 'hupiko' ),
				__( 'Countdown, cart savings row, campaigns page, automatic coupons', 'hupiko' ),
				$fields['display']
			)
		);
	}

	private static function general_fields() {
		return array(
			'head'    => array(
				array(
					'title' => __( 'Campaigns', 'hupiko' ),
					'type'  => 'title',
					'desc'  => Hupiko_Settings::flow_notice()
						. __( 'When to use this: for a percent discount across a category or the whole site.', 'hupiko' ) . ' '

						. __( 'Each rule in the list gives its own categories, tags or the whole store a percent discount, and the discounted price shows in the catalog. Coupons apply on top of the campaign price.', 'hupiko' )
						. ' ' . Hupiko_Discounts_Hub::see_also( 'general' ),
					'id'    => 'hupiko_campaigns_section',
					'hupiko_preview' => 'campaign.webp',
				),
				array(
					'title'   => __( 'Campaigns', 'hupiko' ),
					'desc'    => __( 'Apply the campaign discounts in the store', 'hupiko' ),
					'id'      => 'hupiko_campaigns_enabled',
					'type'    => 'checkbox',
					'default' => 'no',
				),
				array(
					'type' => 'sectionend',
					'id'   => 'hupiko_campaigns_section',
				),
			),
			'display' => array(
				array(
					'title' => '',
					'type'  => 'title',
					'desc'  => __( 'Optional shortcodes: <code>[hupiko-campaigndiscount]</code> (extra-discount badge) and <code>[hupiko-cartprice]</code> (cart-exclusive price label).', 'hupiko' ),
					'id'    => 'hupiko_campaigns_display_section',
				),
				array(

					'title'             => __( 'Countdown badge', 'hupiko' ),
					'desc'              => __( 'Show a countdown on campaign products', 'hupiko' ),
					'desc_tip'          => __( 'Shows a live countdown under the price for rules with an end date.', 'hupiko' ),
					'hupiko_more'       => __( 'Shows a live countdown under the price for rules with an end date ("Campaign ends in 2 days"); rules without an end date show nothing.', 'hupiko' ),
					'id'                => 'hupiko_campaigns_countdown',
					'type'              => 'checkbox',
					'default'           => 'yes',
					'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_campaigns_enabled' ),
				),
				array(

					'title'    => __( 'Cart savings row', 'hupiko' ),
					'desc'     => __( 'Show a "Total savings" line in the cart and checkout', 'hupiko' ),
					'desc_tip' => __( 'The sum of campaign, deal and gift discounts compared to the list prices.', 'hupiko' ),
					'id'       => 'hupiko_cart_savings_row',
					'type'     => 'checkbox',
					'default'  => 'yes',
				),
				array(
					'type' => 'sectionend',
					'id'   => 'hupiko_campaigns_display_section',
				),
				array(
					'title' => __( 'Campaigns Page', 'hupiko' ),
					'type'  => 'title',
					'desc'  => __( 'A public page listing all active campaigns; the terms are built automatically from the rules. The <code>[hupiko-campaigns]</code> shortcode can also be placed on any page by hand.', 'hupiko' ),
					'id'    => 'hupiko_campaigns_page_section',
				),
				array(
					'title'    => __( 'Campaigns page', 'hupiko' ),
					'desc'     => __( 'Show the campaign list on the selected page', 'hupiko' ),
					'desc_tip' => __( 'Appended even without the shortcode; no duplicate if the shortcode is present.', 'hupiko' ),
					'id'       => 'hupiko_campaigns_page_enabled',
					'type'     => 'checkbox',
					'default'  => 'no',
				),
				array(
					'title'             => __( 'Page', 'hupiko' ),
					'desc'              => __( 'Select an existing page or use the button to create a new "Campaigns" page with ready-made content.', 'hupiko' ),
					'id'                => 'hupiko_campaigns_page_id',
					'type'              => 'hupiko_campaigns_page_select',
					'default'           => '0',
					'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_campaigns_page_enabled' ),
				),
				array(

					'title'    => __( 'Coupons on the campaigns page', 'hupiko' ),
					'desc'     => __( 'Also show automatic coupons on the campaigns page', 'hupiko' ),
					'desc_tip' => __( 'Each coupon picked under Automatic Coupons gets its own card on the campaigns page.', 'hupiko' ),
					'hupiko_more' => __( 'Each coupon picked under Automatic Coupons gets its own card with its discount, minimum cart total, last valid day and how it is applied. Expired or used-up coupons are hidden automatically.', 'hupiko' ),
					'id'       => 'hupiko_coupons_campaigns_page',
					'type'     => 'checkbox',
					'default'  => 'yes',
				),
				array(
					'title'             => __( 'General terms note', 'hupiko' ),
					'desc'              => __( 'A note shown inside every campaign\'s details.', 'hupiko' ),
					'hupiko_more'       => __( 'Shown inside every campaign\'s details, e.g. "We reserve the right to change or end campaigns without notice." Leave empty to hide.', 'hupiko' ),
					'id'                => 'hupiko_campaigns_page_note',

					'type'              => 'hupiko_textarea_after',
					'css'               => 'width:100%;max-width:640px;height:70px;',
					'default'           => __( 'We reserve the right to change or end campaigns without notice.', 'hupiko' ),
					'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_campaigns_page_enabled' ),
				),
				array(
					'type' => 'sectionend',
					'id'   => 'hupiko_campaigns_page_section',
				),
			),
		);
	}

	public static function render_page_select_field( $value ) {
		$dropdown = wp_dropdown_pages( array(
			'name'              => esc_attr( $value['id'] ),
			'id'                => esc_attr( $value['id'] ),

			'class'             => 'hupiko-page-select',
			'selected'          => absint( get_option( $value['id'], 0 ) ),
			'show_option_none'  => esc_html__( '&mdash; Select &mdash;', 'hupiko' ),
			'option_none_value' => '0',
			'echo'              => 0,
		) );
		$requires = (string) ( $value['custom_attributes']['data-hupiko-requires'] ?? '' );
		if ( $requires ) {
			$dropdown = str_replace( '<select ', '<select data-hupiko-requires="' . esc_attr( $requires ) . '" ', $dropdown );
		}
		$create_url = wp_nonce_url( admin_url( 'admin-post.php?action=hupiko_create_campaigns_page' ), 'hupiko-create-campaigns-page' );
		?>
		<tr>
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $value['id'] ); ?>"><?php echo esc_html( $value['title'] ); ?></label>
			</th>
			<td class="forminp">
				<?php
 ?>
				<span style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
					<?php
					echo wp_kses(
						$dropdown,
						array(
							'select' => array( 'name' => true, 'id' => true, 'class' => true, 'data-hupiko-requires' => true ),
							'option' => array( 'value' => true, 'class' => true, 'selected' => true ),
						)
					);
					?>
					<a href="<?php echo esc_url( $create_url ); ?>" class="button"><?php esc_html_e( 'Create a new "Campaigns" page', 'hupiko' ); ?></a>
				</span>
				<?php if ( ! empty( $value['desc'] ) ) : ?>
					<p class="description"><?php echo wp_kses_post( $value['desc'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public static function create_campaigns_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'hupiko-create-campaigns-page' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}

		$existing = absint( get_option( 'hupiko_campaigns_page_id' ) );
		$url      = add_query_arg( 'section', 'general', Hupiko_Settings::tab_url( 'discounts' ) );
		if ( $existing && 'publish' === get_post_status( $existing ) && 'page' === get_post_type( $existing ) ) {
			wp_safe_redirect( add_query_arg( 'hupiko_notice', 'campaigns_page_exists', $url ) );
			exit;
		}

		$page_id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => __( 'Campaigns', 'hupiko' ),
			'post_content' => '[hupiko-campaigns]',
		) );
		if ( is_wp_error( $page_id ) || ! $page_id ) {
			wp_die( esc_html__( 'The page could not be created.', 'hupiko' ) );
		}
		update_option( 'hupiko_campaigns_page_id', $page_id );
		wp_safe_redirect( add_query_arg( 'hupiko_notice', 'campaigns_page_created', $url ) );
		exit;
	}

	public static function append_to_page( $content ) {
		$page_id = absint( get_option( 'hupiko_campaigns_page_id', 0 ) );
		if ( ! $page_id || ! is_page( $page_id ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		if ( has_shortcode( $content, 'hupiko-campaigns' ) ) {
			return $content;
		}
		return $content . self::shortcode_page();
	}

	private static function term_links( $ids, $taxonomy ) {
		$links = array();
		$seen  = array();
		foreach ( array_filter( array_map( 'absint', (array) $ids ) ) as $term_id ) {
			$term = get_term( $term_id, $taxonomy );
			if ( ! $term || is_wp_error( $term ) || isset( $seen[ $term->name ] ) ) {
				continue;
			}
			$seen[ $term->name ] = true;
			$url  = get_term_link( $term, $taxonomy );
			$name = esc_html( $term->name );
			$links[] = is_wp_error( $url )
				? '<strong>' . $name . '</strong>'
				: '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><strong>' . $name . '</strong></a>';
		}
		return $links;
	}

	private static function scope_sentence( $prefix ) {
		$scope = (string) get_option( $prefix . 'scope', 'cats' );
		if ( 'all' === $scope ) {
			return __( 'Valid on all products.', 'hupiko' );
		}
		$taxonomy = 'tags' === $scope ? 'product_tag' : 'product_cat';
		$ids      = array_filter( array_map( 'absint', (array) get_option( $prefix . ( 'tags' === $scope ? 'tags' : 'cats' ), array() ) ) );
		if ( 'cats' === $scope ) {
			$ids = self::expand_with_children( $ids );
		}
		$links = self::term_links( $ids, $taxonomy );
		if ( ! $links ) {
			return '';
		}
		$list = implode( ', ', $links );
		if ( 'tags' === $scope ) {
			/* translators: %s: etiket linkleri */
			return sprintf( __( 'Valid on products tagged %s.', 'hupiko' ), $list );
		}
		return count( $links ) > 1
			/* translators: %s: kategori linkleri */
			? sprintf( __( 'Valid in the %s categories.', 'hupiko' ), $list )
			/* translators: %s: kategori linki */
			: sprintf( __( 'Valid in the %s category.', 'hupiko' ), $list );
	}

	public static function exclude_sentence() {
		$links = self::term_links( self::exclude_tag_ids(), 'product_tag' );
		if ( ! $links ) {
			return '';
		}
		return sprintf(
			/* translators: %s: hariç tutulan etiket linkleri */
			__( 'Products tagged %s are not included in the campaign.', 'hupiko' ),
			implode( ', ', $links )
		);
	}

	public static function render_custom_cards_field( $value ) {
		$rows     = is_array( $value['value'] ) ? array_values( $value['value'] ) : array();
		$id       = $value['id'];
		$requires = array();
		foreach ( (array) ( $value['custom_attributes'] ?? array() ) as $attr => $attr_value ) {
			if ( 0 === strpos( $attr, 'data-hupiko-' ) ) {
				$requires[ $attr ] = $attr_value;
			}
		}
		Hupiko_Bundles::print_panel_script();
		?>
		<tr>
			<?php if ( '' !== (string) $value['title'] ) : ?>
				<th scope="row" class="titledesc"><?php echo esc_html( $value['title'] ); ?></th>
			<?php endif; ?>
			<td class="forminp"<?php echo '' === (string) $value['title'] ? ' colspan="2" style="padding:0 8px 0 0;"' : ''; ?>>
				<div class="hupiko-tier-cards-wrap" data-max="8">
					<div class="hupiko-tier-cards hupiko-tier-cards-tiers">
						<?php foreach ( $rows as $i => $row ) : self::render_custom_card( $id, $i, (array) $row, $requires ); endforeach; ?>
					</div>
					<template class="hupiko-tier-template"><?php self::render_custom_card( $id, '__INDEX__', array(), $requires ); ?></template>
					<button type="button" class="button hupiko-tier-add"<?php disabled( count( $rows ) >= 8 ); ?>><?php echo esc_html__( '+ Add card', 'hupiko' ); ?></button>
				</div>
				<?php if ( ! empty( $value['desc'] ) ) : ?>
					<p class="description"><?php echo wp_kses_post( $value['desc'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	private static function print_attrs( array $attrs ) {
		foreach ( $attrs as $attr => $attr_value ) {
			echo ' ' . esc_attr( $attr ) . '="' . esc_attr( $attr_value ) . '"';
		}
	}

	private static function render_custom_card( $id, $i, $row, $requires ) {
		$name    = $id . '[' . $i . ']';
		$enabled = $row ? ! empty( $row['enabled'] ) : true;
		?>
		<fieldset class="hupiko-tier-card" data-index="<?php echo esc_attr( $i ); ?>">
			<div class="hupiko-tier-head">
				<label>
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1"
						aria-label="<?php echo esc_attr__( 'Active', 'hupiko' ); ?>"
						<?php checked( $enabled ); ?><?php self::print_attrs( $requires ); ?>>
					<strong><?php echo esc_html__( 'Card', 'hupiko' ); ?></strong>
				</label>
				<button type="button" class="hupiko-tier-remove" aria-label="<?php echo esc_attr__( 'Remove this card', 'hupiko' ); ?>" title="<?php echo esc_attr__( 'Remove this card', 'hupiko' ); ?>">&times;</button>
			</div>
			<div class="hupiko-tier-nums">
				<label style="flex:0 0 72px;">
					<span class="hupiko-tier-label"><?php echo esc_html__( 'Icon', 'hupiko' ); ?></span>
					<input type="text"<?php self::print_attrs( $requires ); ?> maxlength="8"
						name="<?php echo esc_attr( $name ); ?>[icon]"
						value="<?php echo esc_attr( (string) ( $row['icon'] ?? '' ) ); ?>" placeholder="💳">
				</label>
				<label>
					<span class="hupiko-tier-label"><?php echo esc_html__( 'Title', 'hupiko' ); ?></span>
					<input type="text"<?php self::print_attrs( $requires ); ?>
						name="<?php echo esc_attr( $name ); ?>[title]"
						value="<?php echo esc_attr( (string) ( $row['title'] ?? '' ) ); ?>"
						placeholder="<?php echo esc_attr__( '3 installments with no interest', 'hupiko' ); ?>">
				</label>
			</div>
			<label class="hupiko-tier-text">
				<span class="hupiko-tier-label"><?php echo esc_html__( 'Summary', 'hupiko' ); ?></span>
				<input type="text"<?php self::print_attrs( $requires ); ?>
					name="<?php echo esc_attr( $name ); ?>[summary]"
					value="<?php echo esc_attr( (string) ( $row['summary'] ?? '' ) ); ?>"
					placeholder="<?php echo esc_attr__( 'Pay in 3 installments with no interest on all credit cards.', 'hupiko' ); ?>">
			</label>
			<label class="hupiko-tier-text">
				<span class="hupiko-tier-label"><?php echo esc_html__( 'Detail lines (one per row)', 'hupiko' ); ?></span>
				<textarea rows="3" style="width:100%;box-sizing:border-box;"<?php self::print_attrs( $requires ); ?>
					name="<?php echo esc_attr( $name ); ?>[details]"
					placeholder="<?php echo esc_attr__( "Valid for orders of 500 TL and above.\nNot combined with other coupons.", 'hupiko' ); ?>"><?php echo esc_textarea( (string) ( $row['details'] ?? '' ) ); ?></textarea>
			</label>
			<label class="hupiko-tier-text">
				<span class="hupiko-tier-label"><?php echo esc_html__( 'End date (optional) - after this moment the card disappears on its own', 'hupiko' ); ?></span>
				<input type="datetime-local"<?php self::print_attrs( $requires ); ?>
					name="<?php echo esc_attr( $name ); ?>[end]"
					value="<?php echo esc_attr( (string) ( $row['end'] ?? '' ) ); ?>">
			</label>
		</fieldset>
		<?php
	}

	public static function sanitize_page_note( $sanitized, $option, $raw_value ) {
		return hupiko_sanitize_label( (string) $raw_value, true );
	}

	public static function sanitize_custom_cards( $sanitized, $option, $raw_value ) {
		$rows = array();
		foreach ( array_values( is_array( $raw_value ) ? $raw_value : array() ) as $row ) {
			if ( count( $rows ) >= 8 ) {
				break;
			}
			$row     = (array) $row;

			$title   = hupiko_sanitize_label( (string) ( $row['title'] ?? '' ) );
			$summary = hupiko_sanitize_label( (string) ( $row['summary'] ?? '' ) );
			$details = hupiko_sanitize_label( (string) ( $row['details'] ?? '' ), true );
			$icon    = hupiko_sanitize_label( (string) ( $row['icon'] ?? '' ) );
			if ( '' === $title && '' === $summary && '' === $details ) {
				continue;
			}
			$rows[] = array(
				'enabled' => ! empty( $row['enabled'] ),
				'icon'    => $icon,
				'title'   => $title,
				'summary' => $summary,
				'details' => $details,

				'end'     => self::sanitize_boundary( (string) ( $row['end'] ?? '' ) ),
			);
		}
		return $rows;
	}

	private static function scope_names( $prefix, $scope ) {
		if ( 'all' === $scope ) {
			return '';
		}
		$taxonomy = 'tags' === $scope ? 'product_tag' : 'product_cat';
		$names    = array();
		foreach ( array_filter( array_map( 'absint', (array) get_option( $prefix . ( 'tags' === $scope ? 'tags' : 'cats' ), array() ) ) ) as $term_id ) {
			$term = get_term( $term_id, $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) {
				$names[] = $term->name;
			}
		}
		return implode( ', ', $names );
	}

	private static function benefit_title( $names, $scope, $deal ) {
		if ( '' === $names ) {
			return $deal;
		}
		if ( 'tags' === $scope ) {
			/* translators: 1: etiket adları, 2: teklif (örn. "4 Al 3 Öde") */
			return sprintf( __( '%2$s on products tagged %1$s', 'hupiko' ), $names, $deal );
		}
		if ( false !== strpos( $names, ',' ) ) {
			/* translators: 1: kategori adları, 2: teklif */
			return sprintf( __( '%2$s in the %1$s categories', 'hupiko' ), $names, $deal );
		}
		/* translators: 1: kategori adı, 2: teklif */
		return sprintf( __( '%2$s in the %1$s category', 'hupiko' ), $names, $deal );
	}

	private static function gift_link( $product ) {
		$name = '<strong>' . esc_html( $product->get_name() ) . '</strong>';
		if ( ! in_array( $product->get_catalog_visibility(), array( 'visible', 'catalog' ), true ) ) {
			return $name;
		}
		return '<a href="' . esc_url( get_permalink( $product->get_id() ) ) . '" target="_blank" rel="noopener">' . $name . '</a>';
	}

	private static function page_date( $ts ) {
		return wp_date( get_option( 'date_format' ) . ' H:i', (int) $ts );
	}

	public static function shortcode_page() {
		$sections = array();

		if ( hupiko_on( 'hupiko_campaigns_enabled' ) ) {
			$c_rules = self::rules();
			foreach ( $c_rules as $c_i => $rule ) {
				$p     = 'hupiko_campaigns_r' . $rule['id'] . '_';
				$badge = sprintf( /* translators: %d: indirim yüzdesi */ __( '%d%% off', 'hupiko' ), (int) $rule['percent'] );
				$items = array_filter( array(
					self::scope_sentence( $p ),
					self::exclude_sentence(),

					$rule['exclude_sale']
						? ( count( $c_rules ) > $c_i + 1
							? __( 'This campaign does not apply to products that are already on sale; another campaign on this page may apply to them.', 'hupiko' )
							: __( 'This campaign does not apply to products that are already on sale.', 'hupiko' ) )
						: ( 'regular' === $rule['base']
							? __( 'The discount is calculated from the list price; on products already on sale, the lower price applies.', 'hupiko' )
							: __( 'The discount is applied to the current price; it combines with existing product discounts.', 'hupiko' ) ),
					$rule['end']
						? ( $rule['start']
							? sprintf( /* translators: 1: başlangıç, 2: bitiş */ __( 'Valid between %1$s and %2$s.', 'hupiko' ), self::page_date( $rule['start'] ), self::page_date( $rule['end'] ) )
							: sprintf( /* translators: %s: bitiş tarihi */ __( 'Last day: %s.', 'hupiko' ), self::page_date( $rule['end'] ) ) )
						: '',
					$rule['bundles'] ? '' : __( 'Not valid with Buy More Pay Less deals.', 'hupiko' ),
				) );

				$scope   = (string) get_option( $p . 'scope', 'cats' );
				$names   = self::scope_names( $p, $scope );
				if ( 'all' === $scope || ! $names ) {
					$summary = sprintf( /* translators: %d: indirim yüzdesi */ __( 'Every product in the store is %d%% off right now.', 'hupiko' ), (int) $rule['percent'] );
				} elseif ( 'tags' === $scope ) {
					$summary = sprintf( /* translators: 1: yüzde, 2: etiket listesi */ __( 'Products tagged %2$s are %1$d%% off right now.', 'hupiko' ), (int) $rule['percent'], $names );
				} else {
					$summary = sprintf( /* translators: 1: yüzde, 2: kategori listesi */ __( 'Products in %2$s are %1$d%% off right now.', 'hupiko' ), (int) $rule['percent'], $names );
				}
				if ( $rule['end'] ) {
					$summary .= ' ' . sprintf( /* translators: %s: bitiş tarihi */ __( 'Ends on %s.', 'hupiko' ), self::page_date( $rule['end'] ) );
				}

				$camp_title = '' !== $rule['label'] ? $rule['label'] : self::benefit_title( $names, $scope, $badge );
				$sections['campaigns'][] = array(
					'icon'      => '🏷️',
					'title'     => $camp_title,
					'summary'   => $summary,
					'items'     => $items,

					'countdown' => 'yes' === get_option( 'hupiko_campaigns_countdown', 'yes' ) ? (int) $rule['end'] : 0,
				);
			}
		}

		if ( hupiko_on( 'hupiko_bundles_enabled' ) && class_exists( 'Hupiko_Bundles' ) ) {
			foreach ( Hupiko_Bundles::rules() as $rule ) {
				$p             = 'hupiko_bundles_r' . $rule['id'] . '_';
				$tiers         = array();
				foreach ( $rule['tiers'] as $tier ) {
					$payfor    = 'payfor' === ( $tier['mode'] ?? '' );

					$fixed     = 'fixed' === ( $tier['mode'] ?? '' ) && (float) ( $tier['price'] ?? 0 ) > 0;
					if ( ! $payfor && ! $fixed && (int) $tier['percent'] <= 0 ) {
						continue;
					}
					$line = Hupiko_Bundles::tier_title( $tier );
					if ( $fixed ) {

						$line .= ' - <strong>' . wc_price( (float) $tier['price'] * (int) $tier['qty'] ) . '</strong>';
					} elseif ( ! $payfor && (int) $tier['percent'] > 0 ) {

						$line .= ' - <strong>' . sprintf( /* translators: %d: indirim yüzdesi */ __( '%d%% off', 'hupiko' ), (int) $tier['percent'] ) . '</strong>';
					}
					$tiers[] = $line;
				}
				if ( ! $tiers ) {
					continue;
				}

				$bscope       = (string) get_option( $p . 'scope', 'cats' );
				$deal         = Hupiko_Bundles::best_deal_phrase( $rule );
				if ( null === $deal ) {
					$deal = __( 'Buy More Pay Less', 'hupiko' );
				}
				$bnames       = self::scope_names( $p, $bscope );
				$bundle_title = '' !== $rule['label'] ? $rule['label'] : self::benefit_title( $bnames, $bscope, $deal );
				$sections['bundles'][] = array(
					'icon'    => '🛍️',
					'title'   => $bundle_title,
					'summary' => __( 'The more you buy, the less you pay per unit - the tiers are applied automatically in the cart.', 'hupiko' ),

					'items'   => array_filter( array_merge( array( self::scope_sentence( $p ), self::exclude_sentence() ), $tiers ) ),
				);
			}
		}

		if ( hupiko_on( 'hupiko_bundles_unlocks_enabled' ) && class_exists( 'Hupiko_Gift_Unlocks' ) ) {
			$defaults = array(
				'gift'     => __( 'Free Gift', 'hupiko' ),
				'shipping' => __( 'Free Shipping', 'hupiko' ),
			);
			$icons = array(
				'gift'     => '🎁',
				'shipping' => '🚚',
			);
			foreach ( Hupiko_Gift_Unlocks::unlocks() as $row ) {
				$label  = '' !== $row['label'] ? $row['label'] : $defaults[ $row['type'] ];
				$amount = html_entity_decode( wp_strip_all_tags( wc_price( $row['amount'] ) ), ENT_QUOTES, 'UTF-8' );

				$items = array(

					sprintf( /* translators: %s: sepet tutarı */ __( 'The cart subtotal must be %s or more; gift items are not counted and discounted prices are used.', 'hupiko' ), '<strong>' . $amount . '</strong>' ),
				);
				if ( 'gift' === $row['type'] ) {
					$gift = $row['product'] ? wc_get_product( $row['product'] ) : null;
					if ( $gift ) {

						$items[] = sprintf( /* translators: %s: hediye ürün linki */ __( '%s is sent as your gift; the gift product cannot be changed.', 'hupiko' ), self::gift_link( $gift ) );
					}
					$items[] = __( 'The gift is added to your cart automatically free of charge and is removed if the cart drops below the amount.', 'hupiko' );
				} else {
					$items[] = __( 'Orders above this amount ship free.', 'hupiko' );
				}
				$sections['unlocks'][] = array(
					'icon'    => $icons[ $row['type'] ],
					'title'   => sprintf( /* translators: 1: sepet tutarı, 2: ödül adı */ __( '%2$s over %1$s', 'hupiko' ), $amount, $label ),
					'summary' => sprintf( /* translators: 1: sepet tutarı, 2: ödül adı */ __( 'When your cart reaches %1$s or more, you earn: %2$s.', 'hupiko' ), $amount, $label ),
					'items'   => $items,
				);
			}
		}

		if ( class_exists( 'Hupiko_Coupons' ) && Hupiko_Coupons::auto_active() && 'yes' === get_option( 'hupiko_coupons_campaigns_page', 'yes' ) ) {
			$is_auto = Hupiko_Coupons::is_auto_mode();
			foreach ( Hupiko_Coupons::advertisable_coupons() as $entry ) {

				$label = html_entity_decode( wp_strip_all_tags( Hupiko_Coupons::coupon_amount_label( $entry['coupon'] ) ), ENT_QUOTES, 'UTF-8' );
				$minf  = $entry['min'] > 0 ? html_entity_decode( wp_strip_all_tags( wc_price( $entry['min'] ) ), ENT_QUOTES, 'UTF-8' ) : '';
				if ( $entry['min'] > 0 ) {

					$title   = sprintf( /* translators: 1: alt limit tutarı, 2: kupon kazancı */ __( '%2$s over %1$s', 'hupiko' ), $minf, $label );
					$summary = $is_auto
						? sprintf( /* translators: 1: alt limit tutarı, 2: kupon kazancı */ __( 'When your cart reaches %1$s or more, %2$s is applied automatically - no code needed.', 'hupiko' ), $minf, $label )
						: sprintf( /* translators: 1: alt limit tutarı, 2: kupon kazancı */ __( 'When your cart reaches %1$s or more, you can apply %2$s with one tap on the cart page.', 'hupiko' ), $minf, $label );
				} else {
					$title   = sprintf( /* translators: %s: kupon kazancı */ __( '%s coupon', 'hupiko' ), $label );
					$summary = $is_auto
						? sprintf( /* translators: %s: kupon kazancı */ __( '%s is applied to your cart automatically - no code needed.', 'hupiko' ), $label )
						: sprintf( /* translators: %s: kupon kazancı */ __( 'You can apply %s with one tap on the cart page.', 'hupiko' ), $label );
				}
				$items = array();
				if ( $entry['min'] > 0 ) {

					$items[] = sprintf( /* translators: %s: alt limit tutarı */ __( 'Valid on cart subtotals of %s or more.', 'hupiko' ), '<strong>' . $minf . '</strong>' );
				}
				if ( $entry['max'] > 0 ) {

					$maxf    = html_entity_decode( wp_strip_all_tags( wc_price( $entry['max'] ) ), ENT_QUOTES, 'UTF-8' );
					$items[] = sprintf( /* translators: %s: üst limit tutarı */ __( 'Valid on cart subtotals of %s or less.', 'hupiko' ), '<strong>' . $maxf . '</strong>' );
				}
				if ( $entry['last_day'] ) {

					$items[] = sprintf( /* translators: %s: bitiş tarihi */ __( 'Last day: %s.', 'hupiko' ), wp_date( wc_date_format(), $entry['last_day'] ) );
				}
				if ( $entry['coupon']->get_individual_use() ) {
					$items[] = __( 'Cannot be combined with other coupons.', 'hupiko' );
				}
				$sections['coupons'][] = array(
					'icon'      => '🎟️',
					'title'     => $title,
					'summary'   => $summary,
					'items'     => $items,

					'countdown' => ( $entry['expires'] && 'yes' === get_option( 'hupiko_campaigns_countdown', 'yes' ) ) ? (int) $entry['expires'] : 0,
				);
			}
		}

		foreach ( (array) get_option( 'hupiko_campaigns_custom_cards', array() ) as $row ) {
			$row = (array) $row;
			if ( empty( $row['enabled'] ) ) {
				continue;
			}

			$end = self::boundary_timestamp( (string) ( $row['end'] ?? '' ) );
			if ( null !== $end && time() >= $end ) {
				continue;
			}
			$summary = (string) ( $row['summary'] ?? '' );
			$items   = array_values( array_filter( array_map( 'trim', explode( "\n", (string) ( $row['details'] ?? '' ) ) ) ) );
			if ( null !== $end ) {

				$summary = trim( $summary . ' ' . sprintf( /* translators: %s: bitiş tarihi */ __( 'Ends on %s.', 'hupiko' ), self::page_date( $end ) ) );
				$items[] = sprintf( /* translators: %s: bitiş tarihi */ __( 'Last day: %s.', 'hupiko' ), self::page_date( $end ) );
			}
			$sections['custom'][] = array(
				'icon'      => '' !== trim( (string) ( $row['icon'] ?? '' ) ) ? trim( $row['icon'] ) : '📣',
				'title'     => (string) ( $row['title'] ?? '' ),
				'summary'   => $summary,
				'items'     => $items,
				'countdown' => ( null !== $end && 'yes' === get_option( 'hupiko_campaigns_countdown', 'yes' ) ) ? (int) $end : 0,
			);
		}

		ob_start();
		self::page_styles();
		?>
		<div class="hupiko-campaigns-page">
			<?php if ( ! $sections ) : ?>
				<p class="hcp-empty"><?php echo esc_html__( 'There is no active campaign right now - check back soon!', 'hupiko' ); ?></p>
			<?php else : ?>
				<?php

				$cards = array_merge( ...array_values( $sections ) );

				$note = trim( (string) get_option( 'hupiko_campaigns_page_note', __( 'We reserve the right to change or end campaigns without notice.', 'hupiko' ) ) );
				?>
				<div class="hcp-grid">
				<?php foreach ( $cards as $card ) : ?>
					<div class="hcp-card">
						<span class="hcp-icon" aria-hidden="true"><?php echo esc_html( $card['icon'] ); ?></span>
						<span class="hcp-title"><?php echo esc_html( $card['title'] ); ?></span>
						<p class="hcp-summary"><?php echo esc_html( $card['summary'] ); ?></p>
						<?php if ( ! empty( $card['countdown'] ) ) : ?>
							<?php self::print_countdown( $card['countdown'] ); ?>
						<?php endif; ?>
						<?php if ( $card['items'] || '' !== $note ) :  ?>
							<details class="hcp-details">
								<summary><?php echo esc_html__( 'Campaign Details', 'hupiko' ); ?></summary>
								<?php if ( $card['items'] ) : ?>
									<ul class="hcp-list">
										<?php
 ?>
										<?php $hcp_allowed = array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ), 'strong' => array(), 'em' => array() ); ?>
										<?php foreach ( $card['items'] as $item ) : ?>
											<li><?php echo wp_kses( $item, $hcp_allowed ); ?></li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>
								<?php if ( '' !== $note ) : ?>
									<p class="hcp-note"><?php echo wp_kses( nl2br( esc_html( $note ) ), array( 'br' => array() ) ); ?></p>
								<?php endif; ?>
							</details>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php

		foreach ( $sections as $cards_check ) {
			foreach ( $cards_check as $card_check ) {
				if ( ! empty( $card_check['countdown'] ) ) {
					self::countdown_assets();
					break 2;
				}
			}
		}
		return ob_get_clean();
	}

	private static function page_styles() {
		self::enqueue_style();
	}

	public static function enqueue_assets() {
		if ( hupiko_on( 'hupiko_campaigns_enabled' ) || self::is_campaigns_page() ) {
			self::enqueue_style();
		}
	}

	private static function enqueue_style() {
		wp_enqueue_style( 'hupiko-campaigns', HUPIKO_URL . 'assets/campaigns.css', array(), HUPIKO_VERSION );
	}

	private static function is_campaigns_page() {
		if ( ! is_singular() ) {
			return false;
		}
		$page_id = absint( get_option( 'hupiko_campaigns_page_id', 0 ) );
		if ( $page_id && hupiko_on( 'hupiko_campaigns_page_enabled' ) && is_page( $page_id ) ) {
			return true;
		}
		$post = get_queried_object();
		return $post instanceof WP_Post && has_shortcode( $post->post_content, 'hupiko-campaigns' );
	}

	private static function custom_cards_fields() {
		return array(
			array(
				'title' => __( 'Custom Campaigns', 'hupiko' ),
				'type'  => 'title',
				'desc'  => __( 'Free-form cards not tied to the campaign rules, e.g. "3 installments with no interest" or "Free returns".', 'hupiko' ) . ' '
					. __( 'Icon, title and summary show on the card; detail lines open under "Campaign Details". A card with an end date shows "Ends on ..." and disappears on its own when the date passes.', 'hupiko' ),
				'id'    => 'hupiko_campaigns_custom_section',
			),
			array(
				'title'   => '',
				'id'      => 'hupiko_campaigns_custom_cards',
				'type'    => 'hupiko_campaign_custom_cards',
				'default' => array(),
				'hupiko_search' => array(
					array( __( 'Custom campaigns', 'hupiko' ), 'hupiko_campaigns_custom_section-description' ),
				),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_campaigns_custom_section',
			),
		);
	}

	private static function rules_fields() {
		return array(
			array(
				'title' => __( 'Campaign Rules', 'hupiko' ),
				'type'  => 'title',
				'desc'  => __( 'Each rule discounts its own categories. When rules overlap, the one higher in the list wins; drag the handles to reorder and keep an "All products" rule at the bottom. Example: Notebooks = 20% off the list price; everything else = 5% off.', 'hupiko' ),
				'id'    => 'hupiko_campaigns_rules_section',
			),
			array(
				'title'         => '',
				'id'            => 'hupiko_campaigns_rules_ui',
				'type'          => 'hupiko_campaign_rules',
				'default'       => '',

				'hupiko_search' => array(
					array( __( 'Combining', 'hupiko' ), 'hupiko_campaigns_rules_section-description' ),
					array( __( 'Apply to Buy More Pay Less too (the discounts stack)', 'hupiko' ), 'hupiko_campaigns_rules_section-description' ),
					array( __( 'Exclude products on sale', 'hupiko' ), 'hupiko_campaigns_rules_section-description' ),
					array( __( 'Calculate from the list price', 'hupiko' ), 'hupiko_campaigns_rules_section-description' ),
				),
			),

			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_campaigns_rules_section',
			),
		);
	}

	public static function sanitize_rules_ui( $sanitized, $option, $raw_value ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- runs only inside WC_Admin_Settings::save_fields, whose callers verify the hupiko-settings / hupiko-settings-import-apply nonce; rule tree sanitized field by field below.
		$posted = isset( $_POST['hupiko_campaigns'] ) && is_array( $_POST['hupiko_campaigns'] )
			? wp_unslash( $_POST['hupiko_campaigns'] )
			: array();
		// phpcs:enable

		$ids  = self::rule_ids();
		$next = self::next_rule_id();

		foreach ( $posted as $rid => $data ) {
			$rid  = absint( $rid );
			$data = is_array( $data ) ? $data : array();
			$is_member = in_array( $rid, $ids, true );
			if ( ! $is_member && $rid !== $next ) {
				continue;
			}
			$p = self::rule_prefix( $rid );

			if ( $is_member && ! empty( $data['delete'] ) ) {
				foreach ( self::RULE_KEYS as $key ) {
					delete_option( $p . $key );
				}
				$ids = array_values( array_diff( $ids, array( $rid ) ) );
				update_option( 'hupiko_campaigns_rule_ids', $ids );
				continue;
			}

			if ( ! $is_member ) {

				$meaningful = '' !== trim( (string) ( $data['label'] ?? '' ) )
					|| ! empty( $data['cats'] )
					|| ! empty( $data['tags'] )
					|| 'all' === ( $data['scope'] ?? '' );
				if ( ! $meaningful || count( $ids ) >= self::MAX_RULES ) {
					continue;
				}
				$ids[] = $rid;
				update_option( 'hupiko_campaigns_rule_ids', $ids );
				update_option( 'hupiko_campaigns_next_rule_id', $rid + 1 );
			}

			$start   = self::sanitize_boundary( $data['start'] ?? '' );
			$end     = self::sanitize_boundary( $data['end'] ?? '' );
			$label   = hupiko_sanitize_label( (string) ( $data['label'] ?? '' ) );
			$enabled = ! empty( $data['enabled'] );
			$percent = min( 99, max( 0, absint( $data['percent'] ?? 0 ) ) );
			$raw_pct = trim( (string) ( $data['percent'] ?? '' ) );
			$name    = '' !== $label ? $label : '#' . $rid;

			if ( $enabled && ( $percent < 1 || ! ctype_digit( $raw_pct ) || (int) $raw_pct > 99 ) ) {
				$enabled = false;
				Hupiko_Settings::note_save_correction( sprintf(
					/* translators: %s: kampanya kuralı adı */
					__( 'Campaign rule "%s": the discount must be a whole number between 1 and 99 percent, so the rule was saved as inactive.', 'hupiko' ),
					$name
				) );
			}

			if ( '' !== $start && '' !== $end && self::boundary_timestamp( $end ) <= self::boundary_timestamp( $start ) && $enabled ) {
				$enabled = false;
				Hupiko_Settings::note_save_correction( sprintf(
					/* translators: %s: kampanya kuralı adı */
					__( 'Campaign rule "%s": the end date is not after the start date, so the rule was saved as inactive. Fix the dates and turn the rule on again.', 'hupiko' ),
					$name
				) );
			}

			update_option( $p . 'enabled', $enabled ? 'yes' : 'no' );
			update_option( $p . 'label', $label );
			update_option( $p . 'order', absint( $data['order'] ?? $rid ) );
			$scope = (string) ( $data['scope'] ?? 'cats' );
			update_option( $p . 'scope', in_array( $scope, array( 'all', 'cats', 'tags' ), true ) ? $scope : 'cats' );
			update_option( $p . 'cats', self::sanitize_cats( $data['cats'] ?? array() ) );
			update_option( $p . 'tags', self::sanitize_tags( $data['tags'] ?? array() ) );
			update_option( $p . 'percent', $percent );

			$sale_mode = (string) ( $data['sale_mode'] ?? 'stack' );
			$sale_mode = in_array( $sale_mode, array( 'stack', 'regular', 'exclude' ), true ) ? $sale_mode : 'stack';
			if ( 'exclude' === $sale_mode || false !== get_option( $p . 'exclude_sale', false ) ) {
				update_option( $p . 'exclude_sale', 'exclude' === $sale_mode ? 'yes' : 'no' );
			}
			if ( 'regular' === $sale_mode || false !== get_option( $p . 'base', false ) ) {
				update_option( $p . 'base', 'regular' === $sale_mode ? 'regular' : 'current' );
			}
			update_option( $p . 'bundles', empty( $data['bundles'] ) ? 'no' : 'yes' );
			update_option( $p . 'start', $start );
			update_option( $p . 'end', $end );
		}

		self::flush_runtime_cache();
		self::schedule_boundaries();
		self::schedule_recalc();

		if ( class_exists( 'Hupiko_Bundles' ) ) {
			Hupiko_Bundles::queue_stacking_warnings();
		}

		return null;
	}

	private static function sanitize_boundary( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$dt = DateTime::createFromFormat( 'Y-m-d\TH:i', $value, wp_timezone() );
		return ( $dt && $dt->format( 'Y-m-d\TH:i' ) === $value ) ? $value : '';
	}

	private static function sanitize_cats( $raw ) {
		$out = array();
		foreach ( array_filter( array_map( 'absint', (array) $raw ) ) as $term_id ) {
			$term = get_term( $term_id, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$out[] = $term_id;
			}
		}
		return array_values( array_unique( $out ) );
	}

	private static function sanitize_tags( $raw ) {
		$out = array();
		foreach ( array_filter( array_map( 'absint', (array) $raw ) ) as $term_id ) {
			$term = get_term( $term_id, 'product_tag' );
			if ( $term && ! is_wp_error( $term ) ) {
				$out[] = $term_id;
			}
		}
		return array_values( array_unique( $out ) );
	}

	public static function sanitize_enabled( $sanitized, $option, $raw_value ) {
		if ( (string) get_option( 'hupiko_campaigns_enabled', 'no' ) !== (string) $sanitized ) {
			self::schedule_recalc();
		}
		return $sanitized;
	}

	private static function schedule_boundaries() {
		$ts = wp_next_scheduled( self::BOUNDARY_HOOK );
		while ( false !== $ts ) {
			wp_unschedule_event( $ts, self::BOUNDARY_HOOK );
			$ts = wp_next_scheduled( self::BOUNDARY_HOOK );
		}

		$now = time();
		foreach ( self::rule_ids() as $id ) {
			$p = self::rule_prefix( $id );
			if ( ! hupiko_on( $p . 'enabled' ) ) {
				continue;
			}
			foreach ( array( 'start', 'end' ) as $key ) {
				$boundary = self::boundary_timestamp( get_option( $p . $key, '' ) );

				if ( null !== $boundary && $boundary > $now ) {
					wp_schedule_single_event( $boundary + 30, self::BOUNDARY_HOOK );
				}
			}
		}

		foreach ( (array) get_option( 'hupiko_campaigns_custom_cards', array() ) as $row ) {
			$row      = (array) $row;
			$boundary = self::boundary_timestamp( (string) ( $row['end'] ?? '' ) );
			if ( ! empty( $row['enabled'] ) && null !== $boundary && $boundary > $now ) {
				wp_schedule_single_event( $boundary + 30, self::BOUNDARY_HOOK );
			}
		}
	}

	public static function custom_cards_updated() {
		self::schedule_boundaries();
		Hupiko::purge_page_caches();
	}

	public static function boundary_event() {
		self::flush_runtime_cache();
		Hupiko::purge_page_caches();
		self::schedule_recalc();
		self::mark_changed( 'boundary' );
	}

	private static function schedule_recalc() {
		update_option( 'hupiko_campaigns_recalc_page', 1, false );
		if ( ! wp_next_scheduled( self::RECALC_HOOK ) ) {
			wp_schedule_single_event( time() + 5, self::RECALC_HOOK );
		}
	}

	public static function run_recalc() {
		if ( ! class_exists( 'Hupiko_Catalog' ) ) {
			return;
		}
		$page   = max( 1, (int) get_option( 'hupiko_campaigns_recalc_page', 1 ) );
		$result = Hupiko_Catalog::recalc_discounts_batch( $page, 10 );
		if ( null !== $result['next_page'] ) {
			update_option( 'hupiko_campaigns_recalc_page', $result['next_page'], false );
			wp_schedule_single_event( time() + 15, self::RECALC_HOOK );
		} else {
			delete_option( 'hupiko_campaigns_recalc_page' );
		}
	}

	public static function filter_discount_percentage( $percentage, $product ) {
		return max( (int) $percentage, self::raw_campaign_percentage( $product ) );
	}

	public static function raw_campaign_percentage( $product ) {
		if ( ! $product || is_wp_error( $product ) ) {
			return 0;
		}

		if ( $product->is_type( 'variable' ) ) {
			$max = 0;
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child ) {
					$max = max( $max, self::raw_campaign_percentage( $child ) );
				}
			}
			return $max;
		}

		if ( ! $product->is_type( array( 'simple', 'external', 'variation' ) ) ) {
			return 0;
		}

		$rule_id = $product->is_type( 'variation' ) ? ( $product->get_parent_id() ?: $product->get_id() ) : $product->get_id();
		$rule    = self::rule_for_product( $rule_id, $product );
		if ( ! $rule ) {
			return 0;
		}

		$regular = (float) $product->get_regular_price( 'edit' );
		$sale    = (float) $product->get_sale_price( 'edit' );
		if ( $regular <= 0 ) {
			return 0;
		}

		$current = ( $sale > 0 && $sale < $regular && $product->is_on_sale( 'edit' ) ) ? $sale : $regular;

		$effective = self::rule_math( $current, $regular, $rule );
		if ( $effective >= $regular ) {
			return 0;
		}

		return max( 0, min( 100, (int) round( ( ( $regular - $effective ) / $regular ) * 100 ) ) );
	}

	public static function shortcode_discount( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0, 'text' => '' ), $atts, 'hupiko-campaigndiscount' );

		$product_id = absint( $atts['id'] );
		if ( ! $product_id ) {
			if ( ! is_product() ) {
				return '';
			}
			$product_id = get_queried_object_id();
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return '';
		}

		$percent = self::extra_discount_percent( $product );
		if ( $percent <= 0 ) {
			return '';
		}

		if ( '' !== trim( (string) $atts['text'] ) ) {
			$text = str_replace( array( '{percent}', '{yuzde}' ), (string) $percent, (string) $atts['text'] );
		} else {
			/* translators: %d: ek indirim yüzdesi */
			$text = sprintf( __( '%d%% EXTRA OFF', 'hupiko' ), $percent );
		}

		self::enqueue_style();

		return '<span class="hupiko-campaign-extra">' . esc_html( $text ) . '</span>';
	}

	public static function countdown_badge() {
		static $rendered = false;
		if ( $rendered ) {
			return;
		}
		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product || ! self::should_apply() ) {
			return;
		}
		$end = self::countdown_end( $product );
		if ( ! $end || self::extra_discount_percent( $product ) <= 0 ) {
			return;
		}
		$rendered = true;
		self::print_countdown( $end );
		self::countdown_assets();
	}

	private static function countdown_end( $product ) {
		if ( ! $product->is_type( 'variable' ) ) {
			$rule_pid = $product->is_type( 'variation' ) ? ( $product->get_parent_id() ?: $product->get_id() ) : $product->get_id();
			$rule     = self::rule_for_product( $rule_pid, $product );
			return $rule && ! empty( $rule['end'] ) ? (int) $rule['end'] : null;
		}
		$end = null;
		foreach ( $product->get_children() as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( ! $child || self::extra_discount_percent( $child ) <= 0 ) {
				continue;
			}
			$rule = self::rule_for_product( $product->get_id(), $child );
			if ( ! $rule ) {
				continue;
			}
			if ( empty( $rule['end'] ) ) {
				return null;
			}
			$end = null === $end ? (int) $rule['end'] : min( $end, (int) $rule['end'] );
		}
		return $end;
	}

	public static function shortcode_cart_exclusive( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0, 'text' => '' ), $atts, 'hupiko-cartprice' );

		$product_id = absint( $atts['id'] );
		if ( ! $product_id ) {
			if ( ! is_product() ) {
				return '';
			}
			$product_id = get_queried_object_id();
		}
		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->is_on_sale() ) {
			return '';
		}

		$text = '' !== trim( (string) $atts['text'] ) ? (string) $atts['text'] : __( 'Cart-exclusive price', 'hupiko' );

		self::enqueue_style();

		$icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 11-1 9"/><path d="m19 11-4-7"/><path d="M2 11h20"/><path d="m3.5 11 1.6 7.4a2 2 0 0 0 2 1.6h9.8a2 2 0 0 0 2-1.6l1.7-7.4"/><path d="M4.5 15.5h15"/><path d="m5 11 4-7"/><path d="m9 11 1 9"/></svg>';
		return '<span class="hupiko-price-tag">' . wp_kses( $icon, Hupiko_Settings::svg_allowed_html() ) . '<span>' . esc_html( $text ) . '</span></span>';
	}

	private static function print_countdown( $end ) {
		$labels = array(
			'prefix' => __( 'Campaign ends in', 'hupiko' ),
			'day'    => __( 'days', 'hupiko' ),
			'hour'   => __( 'hours', 'hupiko' ),
		);
		echo '<div class="hupiko-campaign-countdown" data-end="' . (int) $end . '" data-labels="' . esc_attr( wp_json_encode( $labels ) ) . '" hidden>⏳ <span></span></div>';
	}

	private static function countdown_assets() {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		self::enqueue_style();
		$inline_js = <<<'HUPIKOJS'
		( function () {
			function boot( el ) {
				if ( el.dataset.hupikoBooted ) {
					return;
				}
				el.dataset.hupikoBooted = '1';
				var end    = parseInt( el.getAttribute( 'data-end' ), 10 ) * 1000;
				var labels = JSON.parse( el.getAttribute( 'data-labels' ) || '{}' );
				var out    = el.querySelector( 'span' );
				var timer  = null;
				function pad( n ) { return ( n < 10 ? '0' : '' ) + n; }
				function tick() {
					var left = end - Date.now();
					if ( left <= 0 ) {
						el.remove();
						if ( timer ) { clearInterval( timer ); }
						return;
					}
					var days  = Math.floor( left / 86400000 );
					var hours = Math.floor( ( left % 86400000 ) / 3600000 );
					var text;
					if ( days >= 2 ) {
						text = days + ' ' + labels.day;
					} else if ( days >= 1 ) {
						text = days + ' ' + labels.day + ' ' + hours + ' ' + labels.hour;
					} else {
						var m = Math.floor( ( left % 3600000 ) / 60000 );
						var s = Math.floor( ( left % 60000 ) / 1000 );
						text = pad( hours ) + ':' + pad( m ) + ':' + pad( s );
					}
					out.textContent = labels.prefix + ' ' + text;
					el.hidden = false;
				}
				tick();
				timer = setInterval( tick, ( end - Date.now() ) < 86400000 ? 1000 : 60000 );
			}
			document.querySelectorAll( '.hupiko-campaign-countdown[data-end]' ).forEach( boot );
		} )();
HUPIKOJS;
		wp_print_inline_script_tag( $inline_js );
	}

	public static function order_line_item_meta( $item, $cart_item_key, $values ) {
		$snap = self::line_price_snapshot( $values );
		if ( ! $snap ) {
			return;
		}
		$item->add_meta_data( '_hupiko_line_regular_price', $snap['regular'], true );
		$item->add_meta_data( '_hupiko_line_catalog_price', $snap['catalog'], true );
		$item->add_meta_data( '_hupiko_line_campaign_price', $snap['campaign'], true );

		$rule = $snap['rule'];
		if ( $rule ) {
			$item->add_meta_data( '_hupiko_campaign_rule', (int) $rule['id'], true );
			$item->add_meta_data( '_hupiko_campaign_label', self::rule_label( $rule ), true );
			$item->add_meta_data( '_hupiko_campaign_percent', (int) $rule['percent'], true );
		}
	}

	private static function rule_label( $rule ) {
		return '' !== (string) $rule['label'] ? (string) $rule['label'] : sprintf( /* translators: %d: kural sırası */ __( 'Rule %d', 'hupiko' ), $rule['id'] );
	}

	public static function line_price_snapshot( $values ) {
		$pid = ! empty( $values['variation_id'] ) ? absint( $values['variation_id'] ) : absint( $values['product_id'] ?? 0 );
		if ( ! $pid || isset( $values['hupiko_set_companion'] ) ) {
			return null;
		}
		$role = class_exists( 'Hupiko_Bundles' ) ? Hupiko_Bundles::item_role( $values ) : '';
		if ( 'unlock' === $role ) {
			return null;
		}

		if ( 'item' !== $role && ! isset( $values['hupiko_share'] ) && isset( $values['data'] ) && $values['data'] instanceof WC_Product
			&& array_key_exists( 'price', $values['data']->get_changes() ) ) {
			return null;
		}
		$fresh = wc_get_product( $pid );
		if ( ! $fresh ) {
			return null;
		}

		$catalog = self::catalog_price( $fresh );
		$regular = (float) $fresh->get_regular_price( 'edit' );
		if ( $regular < $catalog ) {
			$regular = $catalog;
		}

		$rule = null;
		if ( 'item' === $role ) {

			$campaign = min( $catalog, Hupiko_Bundles::line_base_price( $values, $fresh ) );
			if ( $campaign < $catalog - 0.005 && hupiko_on( 'hupiko_campaigns_enabled' ) ) {
				$rule = self::rule_for_product( $fresh->is_type( 'variation' ) ? ( $fresh->get_parent_id() ?: $pid ) : $pid, $fresh );
			}
		} else {
			$eff      = self::effective_campaign( $fresh );
			$campaign = $eff ? (float) $eff['price'] : $catalog;
			if ( $eff ) {
				$rule = self::rule_for_product( $fresh->is_type( 'variation' ) ? ( $fresh->get_parent_id() ?: $pid ) : $pid, $fresh );
			}
		}

		return array(
			'regular'  => self::money_incl_tax( $fresh, $regular ),
			'catalog'  => self::money_incl_tax( $fresh, $catalog ),
			'campaign' => self::money_incl_tax( $fresh, $campaign ),
			'rule'     => $rule,
		);
	}

	private static function money_incl_tax( $product, $amount ) {
		$amount = (float) $amount;
		if ( $amount > 0 && wc_tax_enabled() && ! wc_prices_include_tax() ) {
			$amount = (float) wc_get_price_including_tax( $product, array( 'qty' => 1, 'price' => $amount ) );
		}
		return wc_format_decimal( $amount, wc_get_price_decimals() );
	}

	private static function extra_discount_percent( $product ) {
		if ( $product->is_type( 'variable' ) ) {
			$max = 0;
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child ) {
					$max = max( $max, self::extra_discount_percent( $child ) );
				}
			}
			return $max;
		}

		$regular = (float) $product->get_regular_price( 'edit' );
		$sale    = (float) $product->get_sale_price( 'edit' );
		$base    = ( $sale > 0 && $sale < $regular ) ? $sale : $regular;
		$final   = (float) $product->get_price();

		if ( $base <= 0 || $final <= 0 || $final >= $base ) {
			return 0;
		}
		return (int) round( ( ( $base - $final ) / $base ) * 100 );
	}

	public static function admin_assets( $hook ) {
		if ( 'woocommerce_page_' . Hupiko_Settings::SLUG !== $hook ) {
			return;
		}

		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );
		wp_enqueue_script( 'jquery-ui-sortable' );
	}

	public static function render_rules_field( $value ) {
		Hupiko_Rule_Accordion::render_field( array(
			'post_ns'     => 'hupiko_campaigns',
			'ui_field'    => 'hupiko_campaigns_rules_ui',
			'sorted_ids'  => self::sorted_rule_ids(),
			'next_id'     => self::next_rule_id(),
			'max_rules'   => self::MAX_RULES,
			'prefix'      => function ( $rid ) {
				return self::rule_prefix( $rid );
			},
			'deal_phrase' => array( __CLASS__, 'deal_phrase' ),
			'status'      => function ( $rid, $enabled ) {
				return self::rule_status( $rid, $enabled );
			},
			'status_note' => array( __CLASS__, 'rule_note' ),
			'anchor'      => 'campaign',
			'name_desc'   => __( 'Shown in the panel title, e.g. "Summer sale 20%".', 'hupiko' ),
			'has_tags'    => true,
			'scope_desc'  => __( 'Pick categories or tags, or "All products" for the whole store.', 'hupiko' ),
			'body'        => array( __CLASS__, 'render_rule_body' ),
		) );
	}

	public static function render_rule_body( $rid, $is_new, $p, $name ) {

		$percent = $is_new ? '' : (int) get_option( $p . 'percent', 0 );
		$percent = $percent ? $percent : '';

		$bundles  = $is_new ? false : ( 'yes' === get_option( $p . 'bundles', 'yes' ) );
		$sale_mode = 'stack';
		if ( ! $is_new && 'yes' === get_option( $p . 'exclude_sale', 'no' ) ) {
			$sale_mode = 'exclude';
		} elseif ( ! $is_new && 'regular' === get_option( $p . 'base', 'current' ) ) {
			$sale_mode = 'regular';
		}
		$start    = $is_new ? '' : (string) get_option( $p . 'start', '' );
		$end      = $is_new ? '' : (string) get_option( $p . 'end', '' );
		$requires = array( 'data-hupiko-requires' => $p . 'enabled' );
		$tz       = wp_timezone_string();
		?>
		<div class="hupiko-rule-cols hupiko-campaign-main">
		<?php Hupiko_Rule_Accordion::field_open( __( 'Discount (%)', 'hupiko' ) ); ?>
			<input type="number" min="1" max="99" step="1" id="<?php echo esc_attr( $p . 'percent' ); ?>" name="<?php echo esc_attr( $name ); ?>[percent]"
				value="<?php echo esc_attr( $percent ); ?>" style="width:90px;"<?php self::print_attrs( $requires ); ?>>
		<?php Hupiko_Rule_Accordion::field_close(
			__( 'A whole number between 1 and 99. The discounted price is rounded down in the customer\'s favor, as set under Shared Settings > Discounted price rounding.', 'hupiko' )
		); ?>

		<?php Hupiko_Rule_Accordion::field_open( __( 'Schedule', 'hupiko' ) ); ?>
			<span class="hupiko-rule-dates">
				<label>
					<span class="hupiko-rule-date-label"><?php echo esc_html__( 'Starts', 'hupiko' ); ?></span>
					<input type="datetime-local" id="<?php echo esc_attr( $p . 'start' ); ?>" name="<?php echo esc_attr( $name ); ?>[start]"
						value="<?php echo esc_attr( $start ); ?>"<?php self::print_attrs( $requires ); ?>>
				</label>
				<label>
					<span class="hupiko-rule-date-label"><?php echo esc_html__( 'Ends', 'hupiko' ); ?></span>
					<input type="datetime-local" id="<?php echo esc_attr( $p . 'end' ); ?>" name="<?php echo esc_attr( $name ); ?>[end]"
						value="<?php echo esc_attr( $end ); ?>"<?php self::print_attrs( $requires ); ?>>
				</label>
			</span>
		<?php Hupiko_Rule_Accordion::field_close( sprintf(
			/* translators: %s: mağaza saat dilimi (örn. Europe/Istanbul) */
			__( 'Store time (%s). Empty start = right away, empty end = no end date.', 'hupiko' ),
			$tz
		) ); ?>
		</div>

		<div class="hupiko-rule-combine">
			<span class="hupiko-rule-label hupiko-rule-combine-title"><?php echo esc_html__( 'Combining', 'hupiko' ); ?></span>
			<?php Hupiko_Rule_Accordion::field_open( __( 'With Buy More Pay Less', 'hupiko' ) ); ?>
				<label class="hupiko-rule-toggle">
					<input type="checkbox" id="<?php echo esc_attr( $p . 'bundles' ); ?>" name="<?php echo esc_attr( $name ); ?>[bundles]" value="1"
						<?php checked( $bundles ); ?><?php self::print_attrs( $requires ); ?>>
					<?php echo esc_html__( 'Apply to Buy More Pay Less too (the discounts stack)', 'hupiko' ); ?>
				</label>
			<?php Hupiko_Rule_Accordion::field_close(
				__( 'Off (recommended): they do not stack; an item in a Buy More Pay Less tier gets the tier price or this campaign price, whichever is better for the customer. On: the tier discount is calculated on top of the campaign price. A tier unit never costs more than buying the product alone.', 'hupiko' )
				. Hupiko_Discounts_Hub::combine_link( 'offers', 'hupiko_bundles_rules_section-description', __( 'Buy More Pay Less rules', 'hupiko' ) )
			); ?>
			<?php Hupiko_Rule_Accordion::field_open( __( 'With coupons', 'hupiko' ) ); ?>
				<p class="hupiko-rule-combine-text"><?php echo esc_html__( 'Coupons apply on top of the campaign price; there is no setting to stop this. Example: with this campaign at 30% and a 20% coupon, a 200 TL product drops to 140 TL and then to 112 TL.', 'hupiko' ); ?></p>
			<?php Hupiko_Rule_Accordion::field_close(); ?>
			<?php

			$sale_opts = array(
				'stack'   => __( 'Apply on top of the sale price (the discounts stack)', 'hupiko' ),
				'regular' => __( 'Calculate from the list price', 'hupiko' ),
				'exclude' => __( 'Exclude products on sale', 'hupiko' ),
			);
			?>
			<?php Hupiko_Rule_Accordion::field_open( __( 'With products on sale', 'hupiko' ) ); ?>
				<span class="hupiko-rule-radios">
				<?php foreach ( $sale_opts as $sale_val => $sale_text ) : ?>
					<label class="hupiko-rule-toggle">
						<input type="radio" id="<?php echo esc_attr( $p . 'sale_mode_' . $sale_val ); ?>" name="<?php echo esc_attr( $name ); ?>[sale_mode]" value="<?php echo esc_attr( $sale_val ); ?>"
							<?php checked( $sale_mode, $sale_val ); ?><?php self::print_attrs( $requires ); ?>>
						<?php echo esc_html( $sale_text ); ?>
					</label>
				<?php endforeach; ?>
				</span>
			<?php Hupiko_Rule_Accordion::field_close(
				__( 'For products that already have a sale price in WooCommerce. Example: list price 100 TL, sale price 80 TL, campaign 10%. On top of the sale price: 72 TL. From the list price: 90 TL would be higher than 80 TL, so the product stays at 80 TL; with a 30% campaign it drops to 70 TL. Exclude: this rule skips products on sale; if a rule lower in the list fits the product, that rule applies.', 'hupiko' )
			); ?>
			<?php echo wp_kses_post( Hupiko_Discounts_Hub::payment_combine_note() ); ?>
		</div>
		<?php
	}
}
