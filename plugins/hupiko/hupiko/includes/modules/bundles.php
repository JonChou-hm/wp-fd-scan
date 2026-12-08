<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Bundles {

	const NONCE = 'hupiko-bundles';

	const MAX_RULES = 20;

	const MAX_TIERS = 8;

	const MAX_UNLOCKS = 8;

	const POOL_PAGE = 40;

	const POOL_BATCH       = 60;
	const POOL_MAX_BATCHES = 3;

	const RULE_KEYS = array( 'enabled', 'label', 'order', 'scope', 'cats', 'tags', 'tiers', 'payfor_repeat', 'coupon_guard', 'delete' );

	const TIER_MODES = array( 'percent', 'payfor', 'fixed' );

	const GIFT_PRICE = 0.0;

	const META_DEAL = 'hupiko_deal';
	const META_GIFT = 'hupiko_gift';

	public static function gift_unit_price( $product_id = 0 ) {
		unset( $product_id );
		return self::GIFT_PRICE;
	}

	private static $syncing = false;

	public static $internal_removal = false;

	private static $quiet_tier_notice = false;

	public static function init() {

		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( __CLASS__, 'hide_internal_item_meta' ) );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hidden_item_meta_keys' ) );

		add_filter( 'woocommerce_order_item_display_meta_key', array( __CLASS__, 'display_meta_key' ), 10, 2 );

		add_action( 'added_option', array( __CLASS__, 'flush_rule_cache' ) );
		add_action( 'updated_option', array( __CLASS__, 'flush_rule_cache' ) );
		add_action( 'deleted_option', array( __CLASS__, 'flush_rule_cache' ) );

		if ( is_admin() && ! wp_doing_ajax() ) {

			add_action( 'woocommerce_admin_field_hupiko_bundle_rules', array( __CLASS__, 'render_rules_field' ) );
			add_action( 'woocommerce_admin_field_hupiko_bundle_unlocks', array( __CLASS__, 'render_unlocks_field' ) );
			add_action( 'woocommerce_admin_field_hupiko_tag_search', array( __CLASS__, 'render_tag_search_field' ) );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_bundles_exclude_tags', array( __CLASS__, 'sanitize_exclude_tags' ), 10, 3 );

			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_bundles_rules_ui', array( __CLASS__, 'sanitize_rules_ui' ), 10, 3 );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_bundles_unlocks', array( __CLASS__, 'sanitize_unlocks' ), 10, 3 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );

			add_action( 'admin_notices', array( __CLASS__, 'render_ladder_warnings' ) );
			return;
		}

		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'sync_cart' ), 20 );

		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_free_shares' ), 30 );

		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'apply_gift_prices_on_load' ), 20 );
		add_filter( 'woocommerce_cart_item_price', array( __CLASS__, 'cart_item_price' ), 20, 2 );
		add_filter( 'woocommerce_cart_item_subtotal', array( __CLASS__, 'cart_item_subtotal' ), 20, 2 );
		add_filter( 'woocommerce_cart_item_quantity', array( __CLASS__, 'cart_item_quantity' ), 20, 3 );
		add_filter( 'woocommerce_cart_item_remove_link', array( __CLASS__, 'cart_item_remove_link' ), 20, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'cart_item_labels' ), 10, 2 );

		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'group_cart_order' ), 100 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'cart_savings_styles' ), 20 );

		add_action( 'woocommerce_before_cart', array( __CLASS__, 'render_payfor_strip' ) );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'render_payfor_strip' ), 15 );
		add_action( 'wc_ajax_hupiko_bundles_paystrip', array( __CLASS__, 'paystrip_endpoint' ) );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'paystrip_fallback_script' ), 20 );

		add_action( 'woocommerce_cart_totals_before_order_total', array( __CLASS__, 'cart_savings_row' ) );
		add_action( 'woocommerce_review_order_before_order_total', array( __CLASS__, 'cart_savings_row' ) );

		add_action( 'woocommerce_before_cart_totals', array( __CLASS__, 'deal_totals_open' ) );
		add_action( 'woocommerce_after_cart_totals', array( __CLASS__, 'deal_totals_close' ) );
		add_action( 'woocommerce_review_order_after_cart_contents', array( __CLASS__, 'deal_totals_open' ) );
		add_action( 'woocommerce_review_order_after_order_total', array( __CLASS__, 'deal_totals_close' ) );
		add_filter( 'woocommerce_cart_subtotal', array( __CLASS__, 'deal_list_subtotal' ), 20, 3 );
		add_action( 'woocommerce_cart_totals_before_shipping', array( __CLASS__, 'deal_rows' ), 5 );
		add_action( 'woocommerce_cart_totals_before_order_total', array( __CLASS__, 'deal_rows' ), 5 );
		add_action( 'woocommerce_review_order_before_shipping', array( __CLASS__, 'deal_rows' ), 5 );
		add_action( 'woocommerce_review_order_before_order_total', array( __CLASS__, 'deal_rows' ), 5 );
		add_action( 'woocommerce_widget_shopping_cart_before_buttons', array( __CLASS__, 'deal_minicart_note' ) );
		add_filter( 'woocommerce_order_formatted_line_subtotal', array( __CLASS__, 'deal_order_line_subtotal' ), 20, 3 );
		add_filter( 'woocommerce_get_order_item_totals', array( __CLASS__, 'deal_order_totals' ), 20, 3 );
		add_action( 'woocommerce_cart_item_removed', array( __CLASS__, 'on_item_removed' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line_item_meta' ), 10, 3 );

		add_filter( 'woocommerce_coupon_get_discount_amount', array( __CLASS__, 'coupon_guard_discount' ), 10, 5 );

		add_filter( 'woocommerce_coupon_get_items_to_apply', array( __CLASS__, 'coupon_skip_gift_items' ), 10, 2 );

		if ( ! hupiko_on( 'hupiko_bundles_enabled' ) ) {
			return;
		}

		add_filter( 'style_loader_tag', array( __CLASS__, 'noscript_style_tag' ), 10, 2 );

		if ( 'shortcode' !== get_option( 'hupiko_bundles_placement', 'auto' ) ) {

			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product_page' ), 24 );

			add_action( 'woocommerce_before_add_to_cart_form', array( __CLASS__, 'product_page' ), 5 );

			add_filter( 'pre_render_block', array( __CLASS__, 'block_form_open' ), PHP_INT_MAX, 2 );
			add_filter( 'render_block_woocommerce/add-to-cart-with-options', array( __CLASS__, 'block_form_close' ), 10, 3 );
		}
		self::register_labels();
		add_shortcode( 'hupiko-bundles', array( __CLASS__, 'shortcode_widget' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'frontend_assets' ) );
		add_action( 'wc_ajax_hupiko_bundles_add', array( __CLASS__, 'ajax_add' ) );

		add_action( 'wc_ajax_hupiko_bundles_nonce', array( __CLASS__, 'ajax_nonce' ) );
		if ( hupiko_on( 'hupiko_bundles_mix_enabled' ) ) {
			add_action( 'wc_ajax_hupiko_bundles_products', array( __CLASS__, 'ajax_products' ) );
		}
	}

	private static function rule_prefix( $id ) {
		return 'hupiko_bundles_r' . absint( $id ) . '_';
	}

	public static function rule_ids() {
		$ids = get_option( 'hupiko_bundles_rule_ids', null );
		if ( null === $ids ) {
			$ids = array();
			for ( $i = 1; $i <= 4; $i++ ) {
				if ( null !== get_option( self::rule_prefix( $i ) . 'enabled', null ) ) {
					$ids[] = $i;
				}
			}
			update_option( 'hupiko_bundles_rule_ids', $ids );
			if ( $ids ) {
				update_option( 'hupiko_bundles_next_rule_id', max( $ids ) + 1 );
			}
		}
		return array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	}

	public static function next_rule_id() {
		$ids = self::rule_ids();
		return max( (int) get_option( 'hupiko_bundles_next_rule_id', 1 ), $ids ? max( $ids ) + 1 : 1, 1 );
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

	public static function rules() {
		$rules = array();
		foreach ( self::sorted_rule_ids() as $i ) {
			$p = self::rule_prefix( $i );
			if ( ! hupiko_on( $p . 'enabled' ) ) {
				continue;
			}
			$tiers = self::normalize_tiers( get_option( $p . 'tiers', array() ) );
			if ( ! $tiers ) {
				continue;
			}
			$scope = (string) get_option( $p . 'scope', 'cats' );
			$rules[] = array(
				'id'               => $i,
				'label'            => (string) get_option( $p . 'label', '' ),
				'order'            => (int) get_option( $p . 'order', $i ),
				'scope'            => in_array( $scope, array( 'all', 'cats', 'tags' ), true ) ? $scope : 'cats',
				'cats'             => self::expand_with_children( (array) get_option( $p . 'cats', array() ) ),
				'tags'             => array_filter( array_map( 'absint', (array) get_option( $p . 'tags', array() ) ) ),
				'tiers'            => $tiers,
				'payfor_repeat'    => hupiko_on( $p . 'payfor_repeat' ),
				'coupon_guard'     => self::rule_coupon_guard_value( $i ),
			);
		}
		return $rules;
	}

	public static function rule_for_product( $product_id ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return null;
		}
		if ( array_key_exists( $product_id, self::$rule_cache ) ) {
			return self::$rule_cache[ $product_id ];
		}
		$found = null;
		if ( ! self::excluded_by_tag( $product_id ) ) {
			foreach ( self::rules() as $rule ) {
				if ( 'all' === $rule['scope']
					|| ( 'tags' === $rule['scope'] && $rule['tags'] && has_term( $rule['tags'], 'product_tag', $product_id ) )
					|| ( 'cats' === $rule['scope'] && $rule['cats'] && has_term( $rule['cats'], 'product_cat', $product_id ) ) ) {
					$found = $rule;
					break;
				}
			}
		}
		self::$rule_cache[ $product_id ] = $found;
		return $found;
	}

	private static $rule_cache = array();

	public static function flush_rule_cache( $option = '' ) {
		if ( '' === $option || 0 === strpos( (string) $option, 'hupiko_bundles_' ) ) {
			self::$rule_cache = array();
		}
	}

	public static function excluded_by_tag( $product_id ) {
		$tags = array_filter( array_map( 'absint', (array) get_option( 'hupiko_bundles_exclude_tags', array() ) ) );
		return $tags && has_term( $tags, 'product_tag', absint( $product_id ) );
	}

	public static function thumb_html( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return '';
		}

		$undo_lazy = function ( $attr ) {
			if ( ! empty( $attr['data-src'] ) ) {
				$attr['src'] = $attr['data-src'];
				unset( $attr['data-src'] );
			}
			if ( ! empty( $attr['data-srcset'] ) ) {
				$attr['srcset'] = $attr['data-srcset'];
				unset( $attr['data-srcset'] );
			}
			if ( ! empty( $attr['class'] ) ) {
				$attr['class'] = trim( preg_replace( '/\bwd-lazy-\S+/', '', $attr['class'] ) );
			}
			return $attr;
		};
		add_filter( 'wp_get_attachment_image_attributes', $undo_lazy, PHP_INT_MAX );
		$html = $product->get_image( 'woocommerce_gallery_thumbnail', array(
			'loading' => false,
			'class'   => 'attachment-woocommerce_gallery_thumbnail size-woocommerce_gallery_thumbnail skip-lazy no-lazyload',
		) );
		remove_filter( 'wp_get_attachment_image_attributes', $undo_lazy, PHP_INT_MAX );

		if ( false === strpos( $html, 'fetchpriority' ) ) {
			$html = preg_replace( '/<img /', '<img fetchpriority="low" ', $html, 1 );
		}

		return wp_kses( $html, self::allowed_html() );
	}

	public static function discounted_unit_price( $base, $percent ) {
		if ( $percent <= 0 ) {
			return (float) $base;
		}
		return hupiko_round_discounted( (float) $base * ( 1 - $percent / 100 ) );
	}

	private static function tier_totals( $product, $tier, $cap = null ) {
		$unit  = (float) wc_get_price_to_display( $product );
		$total = $unit * $tier['qty'];
		$cap   = ( null !== $cap && $cap > 0 ) ? (float) $cap : null;

		if ( 'payfor' === ( $tier['mode'] ?? '' ) ) {

			$discounted = $unit * (int) $tier['pay'] + ( (int) $tier['qty'] - (int) $tier['pay'] ) * self::discounted_unit_price( $unit, self::payfor_off( $tier ) );
		} elseif ( 'fixed' === ( $tier['mode'] ?? '' ) ) {

			$unit_disc  = min( self::fixed_display_price( $product, $tier ), null !== $cap ? $cap : $unit );
			$discounted = $unit_disc * $tier['qty'];
		} else {
			$unit_disc = self::discounted_unit_price( $unit, $tier['percent'] );
			if ( null !== $cap ) {
				$unit_disc = min( $unit_disc, $cap );
			}
			$discounted = $unit_disc * $tier['qty'];
		}
		$single = null !== $cap ? $cap * $tier['qty'] : $total;
		if ( null !== $cap ) {
			$discounted = min( $discounted, $single );
		}
		return array(
			'discounted' => $discounted,
			'regular'    => $total,
			'benefit'    => $discounted < $single - 0.005,
		);
	}

	public static function tier_title( $tier ) {

		if ( 'payfor' === ( $tier['mode'] ?? '' ) ) {
			$off = self::payfor_off( $tier );
			if ( $off < 100 ) {
				$count = (int) $tier['qty'] - (int) $tier['pay'];
				return 1 === $count
					? sprintf( /* translators: 1: sıradaki ürün (örn. 2), 2: indirim yüzdesi */ __( '%2$d%% Off Item %1$d', 'hupiko' ), (int) $tier['qty'], $off )
					: sprintf( /* translators: 1: alınan adet, 2: indirimli adet, 3: indirim yüzdesi */ __( 'Buy %1$d, %3$d%% Off %2$d Items', 'hupiko' ), (int) $tier['qty'], $count, $off );
			}
			return sprintf( /* translators: 1: alınan adet, 2: ödenen adet */ __( 'Buy %1$d, Pay for %2$d', 'hupiko' ), (int) $tier['qty'], (int) $tier['pay'] );
		}

		if ( 'fixed' === ( $tier['mode'] ?? '' ) ) {
			return sprintf( /* translators: %d: adet */ __( '%d Units', 'hupiko' ), (int) $tier['qty'] );
		}
		return sprintf( /* translators: %d: adet */ __( '%d Units', 'hupiko' ), (int) $tier['qty'] );
	}

	public static function payfor_off( $tier ) {
		$off = (int) ( $tier['off'] ?? 100 );
		return ( $off >= 1 && $off <= 100 ) ? $off : 100;
	}

	public static function tier_effective_percent( $tier, $base = null ) {
		if ( 'payfor' === ( $tier['mode'] ?? '' ) ) {
			$qty = (int) $tier['qty'];
			$pay = (int) ( $tier['pay'] ?? 0 );
			return $qty > 0 ? ( $qty - $pay ) / $qty * self::payfor_off( $tier ) : 0.0;
		}

		if ( 'fixed' === ( $tier['mode'] ?? '' ) ) {
			$base  = (float) $base;
			$price = (float) ( $tier['price'] ?? 0 );
			return ( $base > 0 && $price > 0 ) ? max( 0.0, ( $base - min( $price, $base ) ) / $base * 100 ) : 0.0;
		}
		return (float) ( $tier['percent'] ?? 0 );
	}

	private static function rule_has_payfor( $rule ) {
		foreach ( $rule ? $rule['tiers'] : array() as $tier ) {
			if ( 'payfor' === ( $tier['mode'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	public static function rule_tier_mode( $rows ) {
		$modes = array();
		foreach ( (array) $rows as $row ) {
			$row  = (array) $row;
			$mode = in_array( $row['mode'] ?? '', self::TIER_MODES, true ) ? $row['mode'] : 'percent';
			if ( 'percent' === $mode && (int) ( $row['percent'] ?? 0 ) <= 0 ) {
				continue;
			}
			$modes[ $mode ] = true;
		}
		if ( count( $modes ) > 1 ) {
			return 'mixed';
		}
		return $modes ? (string) array_key_first( $modes ) : 'percent';
	}

	private static function fixed_display_price( $product, $tier ) {
		$price = (float) ( $tier['price'] ?? 0 );
		return $product instanceof WC_Product
			? (float) wc_get_price_to_display( $product, array( 'price' => $price ) )
			: $price;
	}

	private static function money_text( $amount, $admin ) {
		if ( $admin && function_exists( 'hupiko_money' ) ) {
			return hupiko_money( $amount );
		}
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	private static function rule_coupon_guard_value( $rid ) {
		$v = (string) get_option( self::rule_prefix( $rid ) . 'coupon_guard', '' );
		return in_array( $v, array( 'yes', 'no' ), true ) ? $v : '';
	}

	public static function coupon_guard_on( $rule ) {
		$v = is_array( $rule ) ? (string) ( $rule['coupon_guard'] ?? '' ) : '';
		if ( 'yes' === $v || 'no' === $v ) {
			return 'yes' === $v;
		}
		return 'yes' === get_option( 'hupiko_bundles_coupon_guard', 'no' );
	}

	public static function best_deal_phrase( $rule, $admin = false ) {
		$best = null;
		foreach ( $rule['tiers'] as $tier ) {
			$offer = 'payfor' === ( $tier['mode'] ?? '' )
				|| ( 'fixed' === ( $tier['mode'] ?? '' ) && (float) ( $tier['price'] ?? 0 ) > 0 )
				|| (int) $tier['percent'] > 0;
			if ( $offer && ( ! $best || (int) $tier['qty'] > (int) $best['qty'] ) ) {
				$best = $tier;
			}
		}
		if ( ! $best ) {
			return null;
		}
		if ( 'payfor' === ( $best['mode'] ?? '' ) ) {

			return self::tier_title( $best );
		}
		if ( 'fixed' === ( $best['mode'] ?? '' ) ) {

			return sprintf(
				/* translators: 1: adet, 2: kademenin toplam fiyatı */
				__( '%1$d Units for %2$s', 'hupiko' ),
				(int) $best['qty'],
				self::money_text( (float) $best['price'] * (int) $best['qty'], $admin )
			);
		}
		return sprintf( /* translators: %d: indirim yüzdesi */ __( '%d%% off', 'hupiko' ), (int) $best['percent'] );
	}

	public static function deal_phrase( $rid ) {
		$rule = array( 'tiers' => self::normalize_tiers( get_option( self::rule_prefix( $rid ) . 'tiers', array() ) ) );
		$deal = self::best_deal_phrase( $rule, true );
		return null === $deal ? '' : $deal;
	}

	public static function hub_rows() {
		$rows = array();
		$pos  = 0;
		foreach ( self::sorted_rule_ids() as $id ) {
			$pos++;
			$p       = self::rule_prefix( $id );
			$enabled = hupiko_on( $p . 'enabled' );
			$scope   = (string) get_option( $p . 'scope', 'cats' );
			$scope   = in_array( $scope, array( 'all', 'cats', 'tags' ), true ) ? $scope : 'cats';
			$cats    = array_filter( array_map( 'absint', (array) get_option( $p . 'cats', array() ) ) );
			$tags    = array_filter( array_map( 'absint', (array) get_option( $p . 'tags', array() ) ) );
			$deal    = self::deal_phrase( $id );
			$status  = self::rule_status( $id, $enabled );
			$rows[]  = array(
				'id'     => (int) $id,
				'name'   => Hupiko_Rule_Accordion::rule_title( get_option( $p . 'label', '' ), $scope, $cats, $tags, $deal, $pos ),
				'scope'  => Hupiko_Rule_Accordion::scope_chip( $scope, $cats, $tags ),
				'offer'  => self::deal_phrase( $id ),
				'status' => $status,

				'warn'   => in_array( $status, array( 'incomplete', 'shadowed' ), true ) ? self::rule_note( $id ) : self::stacking_hub_note( 'rule', $id ),

				'warn_short' => 'shadowed' === $status ? Hupiko_Rule_Accordion::shadow_short( self::shadowing_rule( $id ) ) : '',
			);
		}
		return $rows;
	}

	public static function rule_problem( $rid ) {
		$p     = self::rule_prefix( $rid );
		$tiers = self::normalize_tiers( get_option( $p . 'tiers', array() ) );
		if ( ! $tiers ) {
			return __( 'The rule has no tiers, so it shows no deal cards.', 'hupiko' );
		}
		$scope = (string) get_option( $p . 'scope', 'cats' );
		if ( 'tags' === $scope ) {
			if ( ! self::existing_terms( get_option( $p . 'tags', array() ), 'product_tag' ) ) {
				return __( 'No tag is picked, so the rule runs on no product.', 'hupiko' );
			}
		} elseif ( 'all' !== $scope && ! self::existing_terms( get_option( $p . 'cats', array() ), 'product_cat' ) ) {
			return __( 'No category is picked, so the rule runs on no product.', 'hupiko' );
		}
		if ( null === self::best_deal_phrase( array( 'tiers' => $tiers ) ) ) {
			return __( 'No tier has a discount, so the rule gives nothing.', 'hupiko' );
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

	public static function rule_note( $rid ) {
		$problem = self::rule_problem( $rid );
		if ( '' !== $problem ) {
			return $problem;
		}
		$p = self::rule_prefix( $rid );
		return hupiko_on( $p . 'enabled' ) && hupiko_on( 'hupiko_bundles_enabled' ) ? self::shadow_note( $rid ) : '';
	}

	public static function rule_status( $rid, $enabled ) {

		if ( '' !== self::rule_problem( $rid ) ) {
			return 'incomplete';
		}
		if ( ! $enabled || ! hupiko_on( 'hupiko_bundles_enabled' ) ) {
			return 'inactive';
		}
		return self::shadowing_rule( $rid ) ? 'shadowed' : 'active';
	}

	public static function shadowing_rule( $rid ) {
		$rid    = (int) $rid;
		$before = array();
		foreach ( self::rules() as $rule ) {
			if ( $rid === (int) $rule['id'] ) {
				foreach ( $before as $upper ) {
					if ( self::scope_covers( $upper, $rule ) ) {
						return $upper;
					}
				}
				return null;
			}
			$before[] = $rule;
		}
		return null;
	}

	private static function scope_covers( $upper, $lower ) {
		return Hupiko_Rule_Accordion::scope_covers( $upper, $lower );
	}

	public static function shadow_note( $rid ) {
		$upper = self::shadowing_rule( $rid );
		if ( ! $upper ) {
			return '';
		}
		return sprintf(
			/* translators: %s: üstteki (gölgeleyen) kuralın adı */
			__( 'All its products fall under rule %s higher in the list, so this rule never applies. Move it up or narrow the rule above.', 'hupiko' ),
			'' !== $upper['label'] ? $upper['label'] : '#' . (int) $upper['id']
		);
	}

	public static function stacking_pairs() {
		if ( ! class_exists( 'Hupiko_Campaigns' )
			|| ! hupiko_on( 'hupiko_campaigns_enabled' )
			|| ! hupiko_on( 'hupiko_bundles_enabled' ) ) {
			return array();
		}

		$offers = array();
		$upper  = array();
		foreach ( self::rules() as $rule ) {
			$above   = $upper;
			$upper[] = $rule;
			$deep     = null;
			$deep_pct = 0.0;
			foreach ( $rule['tiers'] as $tier ) {
				$eff = self::tier_effective_percent( $tier );
				if ( $eff > $deep_pct ) {
					$deep_pct = $eff;
					$deep     = $tier;
				}
			}
			if ( ! $deep ) {
				continue;
			}
			$offers[] = array(
				'rule'   => $rule,
				'deep'   => $deep,
				'pct'    => $deep_pct,
				'payfor' => self::rule_has_payfor( $rule ),
				'above'  => $above,
			);
		}
		if ( ! $offers ) {
			return array();
		}

		$pairs = array();
		foreach ( Hupiko_Campaigns::rules() as $c ) {
			foreach ( $offers as $offer ) {

				if ( empty( $c['bundles'] ) && ! $offer['payfor'] ) {
					continue;
				}
				if ( ! self::scopes_intersect( $c, $offer['rule'] ) ) {
					continue;
				}

				$hidden = false;
				foreach ( $offer['above'] as $above_rule ) {
					if ( self::scope_covers( $above_rule, $offer['rule'] ) || self::scope_covers( $above_rule, $c ) ) {
						$hidden = true;
						break;
					}
				}
				if ( $hidden ) {
					continue;
				}
				$pairs[] = array(
					'campaign_id'      => (int) $c['id'],
					'campaign_label'   => '' !== $c['label'] ? $c['label'] : '#' . (int) $c['id'],
					'campaign_percent' => (int) $c['percent'],
					'campaign_bundles' => ! empty( $c['bundles'] ),
					'rule_id'          => (int) $offer['rule']['id'],
					'rule_label'       => '' !== $offer['rule']['label'] ? $offer['rule']['label'] : '#' . (int) $offer['rule']['id'],
					'tier_title'       => self::tier_title( $offer['deep'] ),
					'tier_percent'     => $offer['pct'],
					'has_payfor'       => $offer['payfor'],

					'combined'         => ( 1 - ( 1 - (int) $c['percent'] / 100 ) * ( 1 - $offer['pct'] / 100 ) ) * 100,
				);
			}
		}
		return $pairs;
	}

	private static function scopes_intersect( $campaign, $rule ) {
		$c_scope = (string) ( $campaign['scope'] ?? '' );
		$r_scope = (string) $rule['scope'];
		if ( 'all' === $c_scope && 'all' === $r_scope ) {
			return true;
		}

		if ( 'all' === $c_scope ) {
			return 'tags' === $r_scope ? ! empty( $rule['tags'] ) : ! empty( $rule['cats'] );
		}
		if ( 'all' === $r_scope ) {
			return 'tags' === $c_scope ? ! empty( $campaign['tags'] ) : ! empty( $campaign['cats'] );
		}
		if ( 'tags' === $c_scope && 'tags' === $r_scope ) {
			return (bool) array_intersect( (array) ( $campaign['tags'] ?? array() ), (array) $rule['tags'] );
		}
		if ( 'tags' === $c_scope || 'tags' === $r_scope ) {
			return false;
		}
		return (bool) array_intersect( (array) ( $campaign['cats'] ?? array() ), (array) $rule['cats'] );
	}

	public static function stacking_warnings() {
		$warnings = array();
		foreach ( self::stacking_pairs() as $pair ) {
			if ( $pair['campaign_bundles'] ) {
				$warnings[] = sprintf(
					/* translators: 1: kampanya adı, 2: kampanya yüzdesi, 3: paket kuralı adı, 4: kademe kartı başlığı, 5: birleşik yüzde (tek ondalık) */
					__( 'Campaign %1$s (%2$s%%) combines with Buy More Pay Less rule %3$s; with the %4$s tier the combined discount reaches %5$s%%.', 'hupiko' ),
					$pair['campaign_label'],
					number_format_i18n( $pair['campaign_percent'] ),
					$pair['rule_label'],
					$pair['tier_title'],
					number_format_i18n( $pair['combined'], 1 )
				);
			} elseif ( $pair['has_payfor'] ) {
				$warnings[] = sprintf(
					/* translators: 1: kampanya adı, 2: kampanya yüzdesi, 3: paket kuralı adı */
					__( 'Campaign %1$s (%2$s%%) does not apply to Buy More Pay Less tiers, but rule %3$s pools its products in the cart; the cheapest-free pick uses the prices without the campaign while each line still pays at most its campaign price.', 'hupiko' ),
					$pair['campaign_label'],
					number_format_i18n( $pair['campaign_percent'] ),
					$pair['rule_label']
				);
			}
		}
		return $warnings;
	}

	public static function queue_stacking_warnings() {
		$warn_key = 'hupiko_bundles_stack_warn_' . get_current_user_id();
		$warnings = self::stacking_warnings();
		if ( $warnings ) {
			set_transient( $warn_key, $warnings, 2 * MINUTE_IN_SECONDS );
		} else {
			delete_transient( $warn_key );
		}
	}

	public static function stacking_hub_note( $side, $id ) {
		$id = (int) $id;
		foreach ( self::stacking_pairs() as $pair ) {
			if ( $id !== ( 'campaign' === $side ? $pair['campaign_id'] : $pair['rule_id'] ) ) {
				continue;
			}
			$other = 'campaign' === $side ? $pair['rule_label'] : $pair['campaign_label'];
			if ( $pair['campaign_bundles'] ) {
				return sprintf(
					/* translators: 1: karşı kuralın adı, 2: birleşik yüzde (tek ondalık) */
					__( 'Stacks with %1$s: combined discount up to %2$s%%.', 'hupiko' ),
					$other,
					number_format_i18n( $pair['combined'], 1 )
				);
			}

			return sprintf(
				/* translators: %s: karşı kuralın adı */
				__( 'Overlaps %s: the campaign stays out of Buy More Pay Less, but pooling uses the prices without the campaign.', 'hupiko' ),
				$other
			);
		}
		return '';
	}

	public static function product_page() {
		global $product;

		if ( self::$in_block_form || ! self::applies( $product ) ) {
			return;
		}
		self::render_widget( $product );
	}

	private static $in_block_form = false;

	public static function block_form_open( $pre, $parsed_block ) {
		if ( null === $pre && isset( $parsed_block['blockName'] ) && 'woocommerce/add-to-cart-with-options' === $parsed_block['blockName'] ) {
			self::$in_block_form = true;
		}
		return $pre;
	}

	public static function block_form_close( $block_content, $parsed_block, $instance = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		self::$in_block_form = false;
		$post_id = $instance instanceof WP_Block && isset( $instance->context['postId'] ) ? absint( $instance->context['postId'] ) : 0;
		$target  = $post_id ? wc_get_product( $post_id ) : null;
		if ( ! $target instanceof WC_Product || ! self::applies( $target ) ) {
			return $block_content;
		}
		ob_start();
		self::render_widget( $target );
		return ob_get_clean() . $block_content;
	}

	public static function shortcode_widget( $atts ) {
		$atts   = shortcode_atts( array( 'id' => 0 ), $atts, 'hupiko-bundles' );
		$target = absint( $atts['id'] )
			? wc_get_product( absint( $atts['id'] ) )
			: ( isset( $GLOBALS['product'] ) && $GLOBALS['product'] instanceof WC_Product ? $GLOBALS['product'] : null );

		if ( ! $target instanceof WC_Product || ! self::applies( $target ) ) {
			return '';
		}

		self::enqueue_assets();
		ob_start();
		self::render_widget( $target );
		return ob_get_clean();
	}

	public static function enqueue_boot_style() {
		if ( wp_style_is( 'hupiko-bundles-boot', 'enqueued' ) || wp_style_is( 'hupiko-bundles-boot', 'done' ) ) {
			return;
		}
		wp_register_style( 'hupiko-bundles-boot', false, array(), HUPIKO_VERSION );
		wp_enqueue_style( 'hupiko-bundles-boot' );
		wp_add_inline_style( 'hupiko-bundles-boot', 'body:has(.hupiko-bundles:not(.hupiko-bundles-unlocks-only)) form.cart{display:none !important;}' );

		wp_enqueue_style( 'hupiko-bundles-noscript', HUPIKO_URL . 'assets/bundles-noscript.css', array( 'hupiko-bundles-boot' ), HUPIKO_VERSION );
	}

	public static function noscript_style_tag( $tag, $handle ) {
		return 'hupiko-bundles-noscript' === $handle ? '<noscript>' . $tag . '</noscript>' : $tag;
	}

	private static function print_watchdog() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		wp_print_inline_script_tag( '(function(){var c=function(){var w=document.querySelector(".hupiko-bundles:not(.hupiko-bundles-unlocks-only)");if(w&&!w.hasAttribute("data-hb-bound")){var s=document.getElementById("hupiko-bundles-boot-inline-css");if(s&&s.parentNode){s.parentNode.removeChild(s);}w.style.display="none";}};if("complete"===document.readyState){setTimeout(c,3000);}else{window.addEventListener("load",function(){setTimeout(c,3000);});}})();' );
	}

	private static $widget_rendered = false;

	private static function render_widget( $product ) {
		if ( self::$widget_rendered ) {
			return;
		}

		if ( wp_doing_ajax() || ! empty( $_GET['wc-ajax'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- yalnız bağlam tespiti.
			return;
		}
		self::$widget_rendered = true;

		$rule = self::rule_for_product( $product->get_id() );
		if ( ! $rule ) {
			return;
		}

		do_action( 'hupiko_bundles_pricing_ctx', true );

		self::enqueue_styles();
		self::enqueue_boot_style();

		$max = $product->get_max_purchase_quantity();
		$mix = hupiko_on( 'hupiko_bundles_mix_enabled' );

		$default_qty = 0;
		foreach ( $rule['tiers'] as $t ) {
			if ( $t['selected'] && ! ( $max > 0 && $t['qty'] > $max ) ) {
				$default_qty = (int) $t['qty'];
			}
		}

		$tiers = $rule['tiers'];
		array_unshift( $tiers, array(
			'qty'      => 1,
			'mode'     => 'percent',
			'percent'  => 0,
			'pay'      => 0,
			'price'    => 0.0,
			'selected' => 0 === $default_qty,
		) );

		$unit = (float) wc_get_price_to_display( $product );

		$unit_raw = (float) $product->get_price();

		$cap = self::outside_ctx_price( $product->get_id(), true );
		?>
		<div class="hupiko-bundles" data-product="<?php echo (int) $product->get_id(); ?>"
			data-unit="<?php echo esc_attr( $unit ); ?>"
			data-unit-raw="<?php echo esc_attr( $unit_raw ); ?>"
			data-unit-cap="<?php echo esc_attr( $cap ); ?>">
			<div class="hupiko-bundles-cards" role="radiogroup" aria-label="<?php echo esc_attr__( 'Quantity options', 'hupiko' ); ?>">
				<?php foreach ( $tiers as $tier ) :
					$totals       = self::tier_totals( $product, $tier, $cap );

					$no_benefit   = $tier['qty'] > 1 && ! $totals['benefit'] && ( 'payfor' === $tier['mode'] || 'fixed' === $tier['mode'] || (int) $tier['percent'] > 0 );

					$is_fixed     = 'fixed' === $tier['mode'];
					$fixed_disp   = $is_fixed ? self::fixed_display_price( $product, $tier ) : 0.0;

					$fixed_pct    = ( $is_fixed && $totals['benefit'] && $totals['regular'] > 0 )
						? (int) floor( ( $totals['regular'] - $totals['discounted'] ) / $totals['regular'] * 100 + 1e-9 )
						: 0;
					$out_of_stock = $max > 0 && $tier['qty'] > $max;
					$selected     = $default_qty === (int) $tier['qty'] || ( 0 === $default_qty && 1 === (int) $tier['qty'] );

					$badge        = $default_qty > 1 && $default_qty === (int) $tier['qty'];
					?>
					<label class="hb-card<?php echo $selected ? ' is-selected' : ''; ?><?php echo $out_of_stock ? ' is-disabled' : ''; ?>" data-qty="<?php echo (int) $tier['qty']; ?>" data-percent="<?php echo esc_attr( (float) $tier['percent'] ); ?>" data-mode="<?php echo esc_attr( $tier['mode'] ); ?>" data-pay="<?php echo (int) $tier['pay']; ?>" data-off="<?php echo (int) self::payfor_off( $tier ); ?>"<?php echo $is_fixed ? ' data-fixed="' . esc_attr( $fixed_disp ) . '"' : ''; ?>>
						<?php if ( $badge ) : ?>
							<span class="hb-badge"><?php echo esc_html__( 'Most Preferred', 'hupiko' ); ?></span>
						<?php endif; ?>
						<span class="hb-head">
							<input type="radio" name="hupiko_bundle_tier" value="<?php echo (int) $tier['qty']; ?>"
								<?php checked( $selected ); ?> <?php disabled( $out_of_stock ); ?>>
							<span class="hb-title-wrap">
								<span class="hb-title"><?php echo esc_html( $no_benefit ? sprintf( /* translators: %d: adet */ __( '%d Units', 'hupiko' ), (int) $tier['qty'] ) : self::tier_title( $tier ) ); ?><?php  ?><?php if ( 'percent' === $tier['mode'] && (int) $tier['percent'] > 0 && ! $no_benefit ) : ?><span class="hb-pct"><?php echo esc_html( sprintf( /* translators: %d: indirim yüzdesi */ __( '%d%% off', 'hupiko' ), (int) $tier['percent'] ) ); ?></span><?php endif; ?><?php if ( $is_fixed && $fixed_pct > 0 ) : ?><span class="hb-pct"><?php echo esc_html( sprintf( /* translators: %d: indirim yüzdesi */ __( '%d%% off', 'hupiko' ), $fixed_pct ) ); ?></span><?php endif; ?></span>
								<?php if ( $out_of_stock ) : ?>
									<span class="hb-subtitle"><?php echo esc_html__( 'Not enough stock', 'hupiko' ); ?></span>
								<?php endif; ?>
							</span>
							<span class="hb-price">
								<span class="hb-now"><?php echo wp_kses_post( wc_price( $totals['discounted'] ) ); ?></span>
								<?php if ( $totals['discounted'] < $totals['regular'] ) : ?>
									<del class="hb-was"><?php echo wp_kses_post( wc_price( $totals['regular'] ) ); ?></del>
								<?php endif; ?>
							</span>
						</span>
						<?php if ( $mix && $tier['qty'] > 1 && ! $out_of_stock ) : ?>
							<span class="hb-slots">
								<span class="hb-slots-hint"><?php echo esc_html__( 'The extra units come as this product; tap "Pick a product" to swap any of them.', 'hupiko' ); ?></span>
								<?php for ( $s = 2; $s <= $tier['qty']; $s++ ) : ?>
									<span class="hb-slot" data-slot-product="<?php echo (int) $product->get_id(); ?>" data-slot-price="<?php echo esc_attr( $unit ); ?>" data-slot-raw="<?php echo esc_attr( $unit_raw ); ?>" data-slot-cap="<?php echo esc_attr( $cap ); ?>">
										<span class="hb-slot-thumb"><?php echo wp_kses( self::thumb_html( $product ), self::allowed_html() ); ?></span>
										<span class="hb-slot-name"><?php echo esc_html( $product->get_name() ); ?></span>
										<button type="button" class="hb-slot-change"><?php echo esc_html__( 'Pick a product', 'hupiko' ); ?></button>
									</span>
								<?php endfor; ?>
							</span>
						<?php endif; ?>
					</label>
				<?php endforeach; ?>
			</div>
			<?php

			if ( class_exists( 'Hupiko_Companions' ) && hupiko_on( 'hupiko_companions_enabled' ) ) {
				Hupiko_Companions::render( $product );
			}
			?>
			<div class="hb-messages" role="alert" hidden></div>
			<button type="button" class="hb-add"><?php echo esc_html__( 'Add to Cart', 'hupiko' ); ?></button>
			<?php if ( $mix ) : ?>
				<div class="hb-modal" hidden>
					<div class="hb-modal-box" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__( 'Pick a product', 'hupiko' ); ?>">
						<div class="hb-modal-head">
							<input type="search" class="hb-modal-search" placeholder="<?php echo esc_attr__( 'Search within the list…', 'hupiko' ); ?>">
							<button type="button" class="hb-modal-close" aria-label="<?php echo esc_attr__( 'Close', 'hupiko' ); ?>">&times;</button>
						</div>
						<div class="hb-modal-list"></div>
					</div>
				</div>
			<?php endif; ?>
			<?php  ?>
		</div>
		<?php
		self::print_watchdog();

		do_action( 'hupiko_bundles_pricing_ctx', false );
	}

	public static function ajax_products() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nonce'] ), self::NONCE ) ) {
			wp_send_json_error( array( 'messages' => array( __( 'The session has expired. Refresh the page and try again.', 'hupiko' ) ) ), 403 );
		}

		$main = wc_get_product( isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0 );
		$rule = $main ? self::rule_for_product( $main->get_id() ) : null;
		if ( ! $main || ! $rule || ! self::applies( $main ) ) {
			wp_send_json_error( array( 'messages' => array( __( 'This offer is no longer available. Refresh the page.', 'hupiko' ) ) ), 400 );
		}

		if ( ! hupiko_on( 'hupiko_bundles_mix_enabled' ) ) {
			wp_send_json_error( array( 'messages' => array( __( 'This offer is no longer available. Refresh the page.', 'hupiko' ) ) ), 400 );
		}

		$term   = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;

		wp_send_json_success( self::pool_page( $main, $rule, $term, $offset ) );
	}

	public static function pool_page( $main, $rule, $term = '', $offset = 0 ) {
		$query = array(
			'status'       => 'publish',
			'type'         => 'simple',
			'stock_status' => 'instock',
			'visibility'   => 'catalog',
			'exclude'      => array( $main->get_id() ),

			'orderby'      => array(
				'title' => 'ASC',
				'ID'    => 'ASC',
			),
			'limit'        => self::POOL_BATCH,
			'return'       => 'ids',
		);

		if ( 'cats' === $rule['scope'] ) {
			$query['product_category_id'] = $rule['cats'];
		} elseif ( 'tags' === $rule['scope'] ) {
			$query['product_tag_id'] = $rule['tags'];
		}
		$term = self::pool_search_words( $term );
		if ( $term ) {
			$query['hupiko_pool_words'] = $term;
		}

		do_action( 'hupiko_bundles_pricing_ctx', true );
		add_filter( 'posts_where', array( __CLASS__, 'pool_title_where' ), 10, 2 );

		$products = array();
		$pos      = max( 0, (int) $offset );
		$next     = null;
		for ( $batch = 0; $batch < self::POOL_MAX_BATCHES; $batch++ ) {
			$ids = wc_get_products( $query + array( 'offset' => $pos ) );
			if ( ! $ids ) {
				break;
			}

			_prime_post_caches( $ids, true, true );
			foreach ( $ids as $id ) {
				++$pos;
				$p = wc_get_product( $id );
				if ( ! $p || ! self::slot_product_ok( $p, $main, $rule ) ) {
					continue;
				}
				$products[] = self::pool_row( $p );
				if ( count( $products ) >= self::POOL_PAGE ) {
					break 2;
				}
			}
			if ( count( $ids ) < self::POOL_BATCH ) {
				$pos = null;
				break;
			}
		}
		if ( null !== $pos && ( count( $products ) >= self::POOL_PAGE || $batch >= self::POOL_MAX_BATCHES ) ) {
			$next = $pos;
		}

		remove_filter( 'posts_where', array( __CLASS__, 'pool_title_where' ), 10 );
		do_action( 'hupiko_bundles_pricing_ctx', false );

		return array(
			'products' => $products,
			'next'     => $next,
		);
	}

	private static function pool_search_words( $term ) {
		global $wpdb;
		$term  = function_exists( 'mb_substr' ) ? mb_substr( trim( (string) $term ), 0, 60 ) : substr( trim( (string) $term ), 0, 60 );
		$words = array_slice( preg_split( '/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY ), 0, 5 );
		$out   = array();
		foreach ( $words as $w ) {
			$out[] = str_replace( array( 'İ', 'I', 'ı', 'i' ), '_', $wpdb->esc_like( $w ) );
		}
		return $out;
	}

	public static function pool_title_where( $where, $q ) {
		$words = $q->get( 'hupiko_pool_words' );
		if ( ! $words || ! is_array( $words ) ) {
			return $where;
		}
		global $wpdb;
		foreach ( $words as $w ) {
			$where .= $wpdb->prepare( " AND {$wpdb->posts}.post_title LIKE %s", '%' . $w . '%' );
		}
		return $where;
	}

	private static function pool_row( $p ) {
		return array(
			'id'        => $p->get_id(),
			'name'      => $p->get_name(),
			'thumb'     => self::thumb_html( $p ),
			'price'     => wc_price( wc_get_price_to_display( $p ) ),

			'raw'       => (float) wc_get_price_to_display( $p ),
			'raw_price' => (float) $p->get_price(),

			'cap'       => self::outside_ctx_price( $p->get_id(), true ),

			'max'       => (int) $p->get_max_purchase_quantity(),
			'url'       => get_permalink( $p->get_id() ),
		);
	}

	public static function frontend_assets() {
		self::enqueue_styles();
		self::enqueue_boot_style();
		if ( ! is_product() ) {
			return;
		}
		$product = wc_get_product( get_queried_object_id() );
		if ( ! self::applies( $product ) ) {
			return;
		}
		self::enqueue_assets();
	}

	public static function enqueue_assets() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		$js = HUPIKO_DIR . 'assets/bundles.js';
		self::enqueue_styles();
		wp_enqueue_script( 'hupiko-bundles', HUPIKO_URL . 'assets/bundles.js', array( 'jquery' ), is_readable( $js ) ? (string) filemtime( $js ) : HUPIKO_VERSION, true );

		$needs_pool = hupiko_on( 'hupiko_bundles_mix_enabled' );
		wp_localize_script( 'hupiko-bundles', 'HupikoBundles', array(
			'addUrl'      => class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( 'hupiko_bundles_add' ) : '',
			'productsUrl' => $needs_pool && class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( 'hupiko_bundles_products' ) : '',

			'nonceUrl'    => class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( 'hupiko_bundles_nonce' ) : '',
			'unlocksUrl'  => hupiko_on( 'hupiko_bundles_unlocks_enabled' ) && class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( 'hupiko_bundles_unlocks' ) : '',
			'nonce'       => wp_create_nonce( self::NONCE ),
			'cartUrl'     => wc_get_cart_url(),
			'redirect'    => 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ),

			'price'       => array(
				'format'      => get_woocommerce_price_format(),
				'symbol'      => get_woocommerce_currency_symbol(),
				'decimals'    => wc_get_price_decimals(),

				'rounding'    => hupiko_price_rounding(),
				'decimalSep'  => wc_get_price_decimal_separator(),
				'thousandSep' => wc_get_price_thousand_separator(),
			),
			'i18n'        => array(
				'adding'   => __( 'Adding…', 'hupiko' ),
				'error'    => __( 'The products could not be added to the cart. Please try again.', 'hupiko' ),
				'loading'  => __( 'Loading…', 'hupiko' ),
				'empty'    => __( 'No other product can join this deal.', 'hupiko' ),
				'noMatch'  => __( 'No product matches your search.', 'hupiko' ),
				'more'     => __( 'Show more', 'hupiko' ),
				'gotoCart' => __( 'Go to Cart', 'hupiko' ),
				'openTab'  => __( 'View the product page in a new tab', 'hupiko' ),

				/* translators: %1$s: seçilen adet, %2$s: seçilebilecek adet */
				'picked'   => __( 'Picked: %1$s / %2$s', 'hupiko' ),
				'pickRest' => __( 'Units you do not pick come as this product.', 'hupiko' ),
				'done'     => __( 'Done', 'hupiko' ),
				'addOne'   => __( 'Add one', 'hupiko' ),
				'dropOne'  => __( 'Remove one', 'hupiko' ),

				/* translators: %s: tamamlayıcı ürünün adı (ör. Hediye kutusu) */
				'targetsTitle'   => __( 'Which products is %s for?', 'hupiko' ),
				/* translators: %1$d: seçilmesi gereken ürün adedi, %2$s: tamamlayıcı ürünün adı */
				'targetsMissing' => __( 'Select %1$d products for %2$s.', 'hupiko' ),
			),
		) );
	}

	public static function enqueue_styles() {
		$css = HUPIKO_DIR . 'assets/bundles.css';
		wp_enqueue_style( 'hupiko-bundles', HUPIKO_URL . 'assets/bundles.css', array(), is_readable( $css ) ? (string) filemtime( $css ) : HUPIKO_VERSION );
	}

	public static function ajax_nonce() {
		wp_send_json_success( array( 'nonce' => wp_create_nonce( self::NONCE ) ) );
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

	public static function applies( $product ) {
		if ( ! $product instanceof WC_Product || ! hupiko_on( 'hupiko_bundles_enabled' ) ) {
			return false;
		}
		if ( ! $product->is_type( 'simple' ) || ! $product->is_in_stock() || ! $product->is_purchasable() ) {
			return false;
		}
		if ( class_exists( 'Hupiko_Catalog_Mode' ) && Hupiko_Catalog_Mode::applies( $product ) ) {
			return false;
		}

		if ( 'hidden' === $product->get_catalog_visibility() ) {
			return false;
		}

		return null !== self::rule_for_product( $product->get_id() );
	}

	public static function register_labels() {
		if ( 'yes' !== get_option( 'hupiko_bundles_loop_badge', 'yes' ) ) {
			return;
		}
		add_filter( 'woodmart_product_label_output', array( __CLASS__, 'woodmart_label' ), 20, 2 );
		add_filter( 'xts_product_label_output', array( __CLASS__, 'xts_label' ), 20 );
		add_filter( 'flatsome_product_labels', array( __CLASS__, 'flatsome_label' ), 20, 4 );

		add_action( 'wp', array( __CLASS__, 'register_generic_labels' ) );
	}

	public static function deal_label_text( $product ) {
		if ( ! self::applies( $product ) ) {
			return '';
		}
		$rule = self::rule_for_product( $product->get_id() );

		$single   = (float) $product->get_price();
		$gain     = false;
		$payfor   = null;
		$pay_eff  = 0.0;
		$pay_def  = null;
		foreach ( $rule['tiers'] as $tier ) {
			$eff = self::tier_effective_percent( $tier, $single );
			if ( $eff <= 0 ) {
				continue;
			}
			$gain = true;
			if ( 'payfor' !== ( $tier['mode'] ?? '' ) ) {
				continue;
			}
			if ( ! empty( $tier['selected'] ) ) {
				$pay_def = $tier;
			}
			if ( ! $payfor || $eff > $pay_eff ) {
				$payfor  = $tier;
				$pay_eff = $eff;
			}
		}
		if ( ! $gain ) {
			return '';
		}
		if ( $payfor ) {

			return self::tier_title( $pay_def ? $pay_def : $payfor );
		}
		return __( 'Buy More Pay Less', 'hupiko' );
	}

	public static function label_system() {
		if ( function_exists( 'woodmart_product_label' ) && has_filter( 'woocommerce_sale_flash', 'woodmart_product_label' ) ) {
			return 'woodmart';
		}
		if ( function_exists( 'xts_product_labels' ) && has_filter( 'woocommerce_sale_flash', 'xts_product_labels' ) ) {
			return 'xts';
		}
		if ( function_exists( 'flatsome_woocommerce_sale_flash' ) ) {
			return 'flatsome';
		}
		if ( function_exists( 'porto_filter_output' ) ) {
			return 'porto';
		}
		return 'generic';
	}

	public static function woodmart_label( $output, $selection = array() ) {
		global $product;
		if ( ! empty( $selection['source'] ) && 'all' !== $selection['source'] ) {
			return $output;
		}
		$text = self::deal_label_text( $product );
		if ( '' === $text ) {
			return $output;
		}
		$shape   = function_exists( 'woodmart_get_opt' ) ? woodmart_get_opt( 'label_shape', 'rounded' ) : 'rounded';
		$classes = ' product-label';
		if ( 'rounded-sm' === $shape ) {
			$classes .= ' wd-shape-round-sm';
		} elseif ( 'rectangular' === $shape ) {
			$classes .= ' wd-shape-rect-sm';
		} elseif ( 'rounded' === $shape ) {
			$classes .= ' wd-shape-round';
		}

		if ( function_exists( 'woodmart_enqueue_inline_style' ) ) {
			woodmart_enqueue_inline_style( 'woo-mod-product-labels-default' );
		}
		$output = (array) $output;
		$output['hupiko-deal'] = '<span class="onsale hupiko-deal-label' . esc_attr( $classes ) . '">' . esc_html( $text ) . '</span>';
		return $output;
	}

	public static function xts_label( $output ) {
		global $product;
		$text = self::deal_label_text( $product );
		if ( '' === $text ) {
			return $output;
		}
		$output   = (array) $output;
		$output[] = '<span class="xts-onsale xts-product-label hupiko-deal-label">' . esc_html( $text ) . '</span>';
		return $output;
	}

	public static function flatsome_label( $html, $post = null, $product = null, $badge_style = 'circle' ) {
		if ( ! $product instanceof WC_Product ) {
			$product = $GLOBALS['product'] ?? null;
		}
		$text = self::deal_label_text( $product );
		if ( '' === $text ) {
			return $html;
		}
		return $html . '<div class="badge callout badge-' . esc_attr( $badge_style ) . ' hupiko-deal-label"><div class="badge-inner is-small">' . esc_html( $text ) . '</div></div>';
	}

	public static function register_generic_labels() {
		if ( ! in_array( self::label_system(), array( 'generic', 'porto' ), true ) ) {
			return;
		}
		$slots = array(
			'generic_loop_label'   => array( 'woocommerce_show_product_loop_sale_flash', array( 'woocommerce_before_shop_loop_item_title', 'woocommerce_after_shop_loop_item_title', 'woocommerce_before_shop_loop_item', 'woocommerce_shop_loop_item_title' ), 'woocommerce_before_shop_loop_item_title' ),
			'generic_single_label' => array( 'woocommerce_show_product_sale_flash', array( 'woocommerce_before_single_product_summary', 'woocommerce_product_thumbnails', 'woocommerce_single_product_summary' ), 'woocommerce_before_single_product_summary' ),
		);
		foreach ( $slots as $method => $slot ) {
			$hook     = $slot[2];
			$priority = 10;
			foreach ( $slot[1] as $candidate ) {
				$p = has_action( $candidate, $slot[0] );
				if ( false !== $p ) {
					$hook     = $candidate;
					$priority = (int) $p;
					break;
				}
			}
			add_action( $hook, array( __CLASS__, $method ), $priority );
		}
	}

	public static function generic_loop_label() {
		global $product;
		echo wp_kses_post( self::generic_label_markup( $product ) );
	}

	public static function generic_single_label() {
		global $product;
		echo wp_kses_post( self::generic_label_markup( $product ) );
	}

	public static function generic_label_markup( $product, $system = null ) {
		$system = null === $system ? self::label_system() : $system;
		if ( ! in_array( $system, array( 'generic', 'porto' ), true ) || ! $product instanceof WC_Product || $product->is_on_sale() ) {
			return '';
		}
		$text = self::deal_label_text( $product );
		if ( '' === $text ) {
			return '';
		}

		if ( 'porto' === $system ) {
			return '<div class="labels"><div class="onsale hupiko-deal-label">' . esc_html( $text ) . '</div></div>';
		}
		return '<span class="onsale hupiko-deal-label">' . esc_html( $text ) . '</span>';
	}

	public static function default_tiers() {
		return array(
			'rows'    => array(
				array( 'qty' => 2, 'mode' => 'percent', 'percent' => 10, 'pay' => 0, 'price' => '' ),
				array( 'qty' => 3, 'mode' => 'percent', 'percent' => 15, 'pay' => 0, 'price' => '' ),
				array( 'qty' => 4, 'mode' => 'percent', 'percent' => 25, 'pay' => 0, 'price' => '' ),
			),
			'default' => 0,
		);
	}

	private static function normalize_tiers( $saved ) {

		if ( is_array( $saved ) && array_key_exists( 'rows', $saved ) && empty( $saved['rows'] ) ) {
			return array();
		}
		if ( ! is_array( $saved ) || empty( $saved['rows'] ) ) {
			$saved = self::default_tiers();
		}

		$default = isset( $saved['default'] ) ? (int) $saved['default'] : -1;
		$tiers   = array();
		foreach ( (array) $saved['rows'] as $i => $row ) {
			$qty = absint( $row['qty'] ?? 0 );
			if ( $qty < 2 ) {
				continue;
			}
			$mode  = in_array( $row['mode'] ?? '', self::TIER_MODES, true ) ? $row['mode'] : 'percent';
			$pay   = min( 99, max( 0, (int) ( $row['pay'] ?? 0 ) ) );
			$price = max( 0.0, (float) ( $row['price'] ?? 0 ) );

			if ( 'payfor' === $mode && ( $qty < 2 || $pay < 1 || $pay >= $qty ) ) {
				$mode = 'percent';
			}

			if ( 'fixed' === $mode && $price <= 0 ) {
				$mode = 'percent';
			}
			$tiers[] = array(
				'qty'      => $qty,
				'mode'     => $mode,
				'percent'  => min( 99, max( 0, (int) ( $row['percent'] ?? 0 ) ) ),
				'pay'      => $pay,
				'off'      => 'payfor' === $mode ? self::payfor_off( $row ) : 100,
				'price'    => 'fixed' === $mode ? $price : 0.0,
				'selected' => (int) $i === $default,
			);
		}

		usort( $tiers, function ( $a, $b ) {
			return $a['qty'] <=> $b['qty'];
		} );

		$seen = array();
		return array_values( array_filter( $tiers, function ( $t ) use ( &$seen ) {
			if ( isset( $seen[ $t['qty'] ] ) ) {
				return false;
			}
			$seen[ $t['qty'] ] = true;
			return true;
		} ) );
	}

	public static function tier_for_qty( $qty, $rule ) {
		foreach ( $rule ? $rule['tiers'] : array() as $tier ) {
			if ( (int) $tier['qty'] === (int) $qty ) {
				return $tier;
			}
		}
		return null;
	}

	public static function settings_fields() {
		$section = Hupiko_Settings::current_section();
		if ( 'offers' !== $section ) {
			return array();
		}

		$fields = self::offers_fields();
		return array_merge(
			$fields['head'],
			self::rules_fields(),
			$fields['behavior'],
			Hupiko_Settings::fold( 'bundles_display', __( 'Display', 'hupiko' ), __( 'Placement, catalog badge', 'hupiko' ), $fields['display'] )
		);
	}

	public static function settings_sections() {
		return array(
			'offers' => __( 'Buy More Pay Less', 'hupiko' ),
		);
	}

	public static function sanitize_rules_ui( $sanitized, $option, $raw_value ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- runs only inside WC_Admin_Settings::save_fields, whose callers verify the hupiko-settings / hupiko-settings-import-apply nonce; rule tree sanitized field by field below.
		$posted = isset( $_POST['hupiko_rules'] ) && is_array( $_POST['hupiko_rules'] )
			? wp_unslash( $_POST['hupiko_rules'] )
			: array();
		// phpcs:enable

		$ids      = self::rule_ids();
		$next     = self::next_rule_id();
		$warnings = array();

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
				update_option( 'hupiko_bundles_rule_ids', $ids );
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
				update_option( 'hupiko_bundles_rule_ids', $ids );
				update_option( 'hupiko_bundles_next_rule_id', $rid + 1 );
			}

			$label = hupiko_sanitize_label( (string) ( $data['label'] ?? '' ) );

			$tier_mode = (string) ( $data['tier_mode'] ?? '' );
			$tiers     = self::sanitize_tiers( null, null, $data['tiers'] ?? array(), in_array( $tier_mode, self::TIER_MODES, true ) ? $tier_mode : '' );

			update_option( $p . 'enabled', empty( $data['enabled'] ) ? 'no' : 'yes' );
			update_option( $p . 'label', $label );
			update_option( $p . 'order', absint( $data['order'] ?? $rid ) );
			$scope = (string) ( $data['scope'] ?? 'cats' );
			update_option( $p . 'scope', in_array( $scope, array( 'all', 'cats', 'tags' ), true ) ? $scope : 'cats' );
			update_option( $p . 'cats', self::sanitize_cats( null, null, $data['cats'] ?? array() ) );

			update_option( $p . 'tags', self::sanitize_exclude_tags( null, null, $data['tags'] ?? array() ) );
			update_option( $p . 'tiers', $tiers );
			update_option( $p . 'payfor_repeat', empty( $data['payfor_repeat'] ) ? 'no' : 'yes' );

			$guard = (string) ( $data['coupon_guard'] ?? '' );
			if ( in_array( $guard, array( 'yes', 'no' ), true ) ) {
				update_option( $p . 'coupon_guard', $guard );
			} else {
				delete_option( $p . 'coupon_guard' );
			}

			$max_pct    = 0.0;
			$seen_qty   = array();
			$has_payfor = false;
			$min_fixed  = null;
			foreach ( $tiers['rows'] as $row ) {
				$row_qty = (int) $row['qty'];
				$row_pay = (int) ( $row['pay'] ?? 0 );
				if ( isset( $seen_qty[ $row_qty ] ) ) {
					$warnings[] = sprintf(
						/* translators: 1: kural adı, 2: adet */
						__( 'Rule %1$s: the %2$d-unit tier is defined twice; only the first one is applied.', 'hupiko' ),
						'' !== $label ? $label : '#' . $rid,
						$row_qty
					);
					continue;
				}
				$seen_qty[ $row_qty ] = true;

				$row_price = (float) ( $row['price'] ?? 0 );
				if ( 'fixed' === ( $row['mode'] ?? '' ) && $row_price > 0 ) {
					if ( null !== $min_fixed && $row_price > $min_fixed + 0.001 ) {
						$warnings[] = sprintf(
							/* translators: 1: kural adı, 2: adet, 3: kademenin birim fiyatı, 4: küçük kademenin birim fiyatı */
							__( 'Rule %1$s: the %2$d-unit tier costs %3$s each, more than a smaller tier (%4$s). Buying more should never cost more per unit.', 'hupiko' ),
							'' !== $label ? $label : '#' . $rid,
							$row_qty,
							hupiko_money( $row_price ),
							hupiko_money( $min_fixed )
						);
					} else {
						$min_fixed = $row_price;
					}
					continue;
				}
				$payfor     = 'payfor' === ( $row['mode'] ?? '' ) && $row_qty >= 2 && $row_pay >= 1 && $row_pay < $row_qty;
				$has_payfor = $has_payfor || $payfor;
				$eff        = $payfor ? ( $row_qty - $row_pay ) / $row_qty * self::payfor_off( $row ) : (float) (int) $row['percent'];
				if ( $eff + 0.001 < $max_pct ) {
					$warnings[] = sprintf(
						/* translators: 1: kural adı, 2: adet, 3: kartın efektif yüzdesi, 4: alt kademenin efektif yüzdesi */
						__( 'Buy More Pay Less rule "%1$s": the %2$d-unit tier gives an effective discount of %3$s%% which is below a smaller tier (%4$s%%). Buying more should never be worse per unit.', 'hupiko' ),
						'' !== $label ? $label : '#' . $rid,
						$row_qty,
						number_format_i18n( $eff, 1 ),
						number_format_i18n( $max_pct, 1 )
					);
				} else {
					$max_pct = $eff;
				}
			}

			$merge_on = 'yes' === get_option( 'hupiko_bundles_cart_merge', 'no' );
			if ( $has_payfor && ! $merge_on ) {
				$warnings[] = sprintf(
					/* translators: 1: kural adı */
					__( 'Rule %1$s contains a Buy X, pay Y tier, so its items are always pooled in the cart even though category-wide pooling is off.', 'hupiko' ),
					'' !== $label ? $label : '#' . $rid
				);
			}
		}

		$warn_key = 'hupiko_bundles_ladder_warn_' . get_current_user_id();
		if ( $warnings ) {
			set_transient( $warn_key, $warnings, 2 * MINUTE_IN_SECONDS );
		} else {
			delete_transient( $warn_key );
		}

		self::queue_stacking_warnings();

		return null;
	}

	public static function render_ladder_warnings() {
		if ( ! isset( $_GET['page'] ) || 'hupiko' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- yalnız sayfa tespiti.
			return;
		}

		$warnings = array();
		foreach ( array( 'hupiko_bundles_ladder_warn_', 'hupiko_bundles_stack_warn_' ) as $prefix ) {
			$warn_key = $prefix . get_current_user_id();
			$batch    = get_transient( $warn_key );
			if ( $batch ) {
				delete_transient( $warn_key );
				$warnings = array_merge( $warnings, (array) $batch );
			}
		}

		foreach ( $warnings as $warning ) {
			Hupiko_Settings::queue_toast( 'warning', (string) $warning );
		}
	}

	private static function category_options() {
		$terms = get_terms( array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
		) );

		if ( is_wp_error( $terms ) || ! $terms ) {
			return array();
		}

		$options = array();
		foreach ( $terms as $term ) {
			$depth                              = count( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
			$options[ (string) $term->term_id ] = str_repeat( '&nbsp;&nbsp;&nbsp;', $depth ) . $term->name;
		}

		return $options;
	}

	private static function offers_fields() {
		return array(
			'head'     => array(
				array(
					'title' => __( 'Buy More Pay Less', 'hupiko' ),
					'type'  => 'title',
					'desc'  => Hupiko_Settings::flow_notice()
						. __( 'When to use this: for a quantity-based discount when buying more of the same product (e.g. buy 4, pay for 3).', 'hupiko' ) . ' '
						. __( 'Each rule shows quantity cards on the product page; the discount type is a percentage, Buy X Pay Y or a fixed price per unit. Only simple products are supported.', 'hupiko' )
						. ' ' . Hupiko_Discounts_Hub::see_also( 'offers' ),
					'id'    => 'hupiko_bundles_section',
					'hupiko_preview' => 'deals.webp',
				),
				array(
					'title'   => __( 'Buy More Pay Less', 'hupiko' ),
					'desc'    => __( 'Show the deal cards on the product page', 'hupiko' ),
					'id'      => 'hupiko_bundles_enabled',
					'type'    => 'checkbox',
					'default' => 'no',
				),
				array(
					'type' => 'sectionend',
					'id'   => 'hupiko_bundles_section',
				),
			),
			'behavior' => array(
				array(
					'title' => __( 'Buy More Pay Less Settings', 'hupiko' ),
					'type'  => 'title',
					'desc'  => '',
					'id'    => 'hupiko_bundles_behavior_section',
				),
				array(
					'title'             => __( 'Mixed products', 'hupiko' ),
					'desc'              => __( 'Let customers swap extra units for another product', 'hupiko' ),
					'desc_tip'          => __( 'The customer can swap the extra units for another product covered by the same rule.', 'hupiko' ),
					'hupiko_more'       => __( 'On 2+ unit cards the customer can swap the extra units for another product covered by the same rule ("Pick a product" button).', 'hupiko' ),
					'id'                => 'hupiko_bundles_mix_enabled',
					'type'              => 'checkbox',
					'default'           => 'no',
					'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_bundles_enabled' ),
				),
				array(
					'title'             => __( 'Category-wide pooling', 'hupiko' ),
					'desc'              => __( 'Count products added one by one toward the tiers', 'hupiko' ),
					'desc_tip'          => __( 'Products added to the cart one by one also count toward the same rule\'s tiers.', 'hupiko' ),
					'hupiko_more'       => __( 'Products added to the cart one by one also count toward the tiers: cart lines covered by the same rule are combined and the quantity discount is applied by the combined count. When off, only products added together with a card count. Example: the customer adds 1 unit each from three different products of a covered category and gets the 3 unit tier price. Products added with the cards join the same pool.', 'hupiko' ),
					'id'                => 'hupiko_bundles_cart_merge',
					'type'              => 'checkbox',
					'default'           => 'no',
					'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_bundles_enabled' ),
				),
				array(

					'title'             => __( 'Coupon guard (default)', 'hupiko' ),
					'desc'              => __( 'Percentage coupons do not discount Buy More Pay Less items again', 'hupiko' ),
					'desc_tip'          => __( 'Applies to rules that do not set their own choice under Combining.', 'hupiko' ),
					'hupiko_more'       => __( 'Fixed-amount coupons are not affected. Example: a 3 unit tier drops 3 notebooks from 1,350 TL to 900 TL; with the guard on, a 50% coupon leaves those 900 TL untouched.', 'hupiko' ),
					'id'                => 'hupiko_bundles_coupon_guard',
					'type'              => 'checkbox',
					'default'           => 'no',
					'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_bundles_enabled' ),
				),
				array(
					'type' => 'sectionend',
					'id'   => 'hupiko_bundles_behavior_section',
				),
			),
			'display'  => array(
				array(
					'title' => '',
					'type'  => 'title',
					'desc'  => '',
					'id'    => 'hupiko_bundles_display_section',
				),
				array(
					'title'             => __( 'Placement', 'hupiko' ),
					'desc'              => __( 'Choose where the deal cards appear on the product page.', 'hupiko' ),
					'hupiko_more'       => __( 'With "Automatic" the deal cards appear right above the add to cart button (Elementor product layouts included). Choose "Manual (shortcode)" to place them yourself: put <code>[hupiko-bundles]</code> anywhere on the product page, or <code>[hupiko-bundles id="123"]</code> with a product number on any page.', 'hupiko' ),
					'id'                => 'hupiko_bundles_placement',
					'type'              => 'select',
					'default'           => 'auto',
					'options'           => array(
						'auto'      => __( 'Automatic (above add to cart)', 'hupiko' ),
						'shortcode' => __( 'Manual (shortcode)', 'hupiko' ),
					),
					'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_bundles_enabled' ),
				),
				array(
					'title'             => __( 'Deal label', 'hupiko' ),
					'desc'              => __( 'Show a Buy More Pay Less label on the product image in the catalog and on the product page', 'hupiko' ),
					'desc_tip'          => __( 'The label uses your theme\'s own label look.', 'hupiko' ),
					'hupiko_more'       => __( 'Buy X, Pay for Y deals show their name (e.g. "Buy 3, Pay for 2"), other deals show "Buy More Pay Less". It appears only when the deal really saves money on that product. If your theme shows a single label there, a product on sale keeps its sale label.', 'hupiko' ),
					'id'                => 'hupiko_bundles_loop_badge',
					'type'              => 'checkbox',
					'default'           => 'yes',
					'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_bundles_enabled' ),
				),
				array(
					'type' => 'sectionend',
					'id'   => 'hupiko_bundles_display_section',
				),
			),
		);
	}

	public static function exclude_tags_field() {
		return array(
			'title' => __( 'Excluded tags (campaigns and Buy More Pay Less)', 'hupiko' ),
			'desc'  => __( 'Products with these tags get no campaign or Buy More Pay Less discount.', 'hupiko' ),
			'hupiko_more' => __( 'Products with any of these tags get no percentage campaign discount and no Buy More Pay Less discount; they also cannot be picked with "Pick a product". Cart gifts, coupons and payment method discounts are not affected. Example: add a "no-deal" tag to your outlet products and pick it here. The campaign page lists this so customers know.', 'hupiko' ),
			'id'    => 'hupiko_bundles_exclude_tags',
			'type'  => 'hupiko_tag_search',
		);
	}

	public static function price_rounding_field() {
		return array(
			'title'   => __( 'Discounted price rounding', 'hupiko' ),
			'desc'    => __( 'Applies to percentage discounts of campaigns and Buy More Pay Less.', 'hupiko' ),
			'hupiko_more' => __( 'Prices are always rounded down, in the customer\'s favor, so the discount is never smaller than the rule says. Prices under 10 only drop the decimals. Fixed price and Buy X, Pay for Y tiers are not affected.', 'hupiko' ),
			'id'      => 'hupiko_price_rounding',
			'type'    => 'radio',
			'default' => 'whole',
			'options' => array(
				'whole'  => __( 'Drop the decimals (663.60 → 663)', 'hupiko' ),
				'end059' => __( 'End in 0, 5 or 9 (663.60 → 660, 667.20 → 665)', 'hupiko' ),
			),
		);
	}

	private static function rules_fields() {
		return array(
			array(
				'title' => __( 'Buy More Pay Less Rules', 'hupiko' ),
				'type'  => 'title',
				'desc'  => __( 'When rules overlap, the one higher in the list wins; drag to reorder and keep an "All products" rule at the bottom.', 'hupiko' ),
				'id'    => 'hupiko_bundles_rules_section',
			),
			array(
				'title'         => '',
				'id'            => 'hupiko_bundles_rules_ui',
				'type'          => 'hupiko_bundle_rules',
				'default'       => '',

				'hupiko_search' => array(
					array( __( 'Combining', 'hupiko' ), 'hupiko_bundles_rules_section-description' ),
				),
			),

			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_bundles_rules_section',
			),
		);
	}

	private static function slot_product_ok( $product, $main, $rule ) {
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'simple' ) || ! $product->is_in_stock() || ! $product->is_purchasable() ) {
			return false;
		}

		if ( ! in_array( $product->get_catalog_visibility(), array( 'visible', 'catalog' ), true ) ) {
			return false;
		}
		if ( class_exists( 'Hupiko_Catalog_Mode' ) && Hupiko_Catalog_Mode::applies( $product ) ) {
			return false;
		}
		if ( self::excluded_by_tag( $product->get_id() ) ) {
			return false;
		}

		if ( $rule && 'cats' === $rule['scope'] && ! has_term( $rule['cats'], 'product_cat', $product->get_id() ) ) {
			return false;
		}
		if ( $rule && 'tags' === $rule['scope'] && ! has_term( $rule['tags'], 'product_tag', $product->get_id() ) ) {
			return false;
		}
		if ( $rule ) {
			$own = self::rule_for_product( $product->get_id() );
			if ( ! $own || (string) $own['id'] !== (string) $rule['id'] ) {
				return false;
			}
		}

		return true;
	}

	private static function remove_group( $group ) {
		self::$internal_removal = true;
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			$b    = isset( $item['hupiko_bundle'] ) ? $item['hupiko_bundle'] : array();
			$pack = ( isset( $b['group_prev'] ) && '' !== $b['group_prev'] ) ? $b['group_prev'] : ( $b['group'] ?? '' );
			if ( $pack === $group ) {
				WC()->cart->remove_cart_item( $key );
			}
		}
		self::$internal_removal = false;
	}

	public static function ajax_add() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nonce'] ), self::NONCE ) ) {
			wp_send_json_error( array( 'messages' => array( __( 'The session has expired. Refresh the page and try again.', 'hupiko' ) ) ), 403 );
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$tier_qty   = isset( $_POST['tier_qty'] ) ? absint( $_POST['tier_qty'] ) : 0;
		$slots      = isset( $_POST['slots'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['slots'] ) ) : array();

		$main = wc_get_product( $product_id );
		$rule = $main ? self::rule_for_product( $main->get_id() ) : null;
		$tier = self::tier_for_qty( $tier_qty, $rule );

		if ( ! $main || ! $rule || ! self::applies( $main ) || ( ! $tier && 1 !== $tier_qty ) ) {
			wp_send_json_error( array( 'messages' => array( __( 'This offer is no longer available. Refresh the page.', 'hupiko' ) ) ), 400 );
		}

		$validate = static function ( $pid, $qty ) {
			if ( apply_filters( 'woocommerce_add_to_cart_validation', true, $pid, $qty ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core sepete ekleme doğrulaması (WC'nin kendi form yollarıyla aynı kapı).
				return;
			}
			$errors = array();
			foreach ( wc_get_notices( 'error' ) as $notice ) {
				$errors[] = wp_strip_all_tags( is_array( $notice ) ? $notice['notice'] : $notice );
			}
			wc_clear_notices();
			wp_send_json_error( array( 'messages' => $errors ? $errors : array( __( 'The products could not be added to the cart. Please try again.', 'hupiko' ) ) ), 400 );
		};
		if ( ! $tier ) {
			$validate( $product_id, 1 );

			$main_key = WC()->cart->add_to_cart( $product_id, 1 );
			if ( ! $main_key ) {
				$errors = array();
				foreach ( wc_get_notices( 'error' ) as $notice ) {
					$errors[] = wp_strip_all_tags( is_array( $notice ) ? $notice['notice'] : $notice );
				}
				wc_clear_notices();
				wp_send_json_error( array( 'messages' => $errors ? $errors : array( __( 'The products could not be added to the cart. Please try again.', 'hupiko' ) ) ), 400 );
			}
			self::add_companions_from_request( $product_id, (string) $main_key );
			wc_clear_notices();
			wp_send_json_success( array(
				'message' => __( 'The products were added to your cart.', 'hupiko' ),
				'unlocks' => class_exists( 'Hupiko_Gift_Unlocks' ) ? Hupiko_Gift_Unlocks::state_flags() : (object) array(),
			) );
		}

		if ( ! hupiko_on( 'hupiko_bundles_mix_enabled' ) ) {
			$slots = array();
		}
		$slots  = array_slice( array_filter( $slots ), 0, max( 0, $tier_qty - 1 ) );
		$counts = array( $product_id => $tier_qty - count( $slots ) );
		foreach ( $slots as $slot_id ) {
			if ( $slot_id !== $product_id ) {
				$slot = wc_get_product( $slot_id );
				if ( ! self::slot_product_ok( $slot, $main, $rule ) ) {
					wp_send_json_error( array( 'messages' => array( __( 'One of the picked products is not available for this deal.', 'hupiko' ) ) ), 400 );
				}
			}
			$counts[ $slot_id ] = ( $counts[ $slot_id ] ?? 0 ) + 1;
		}
		$counts = array_filter( $counts );

		foreach ( $counts as $pid => $qty ) {
			$p = wc_get_product( $pid );
			if ( ! $p || ! $p->has_enough_stock( $qty ) ) {
				wp_send_json_error( array( 'messages' => array( __( 'Not enough stock for this deal.', 'hupiko' ) ) ), 400 );
			}
			$validate( $pid, $qty );
		}

		$companion_plan = self::companion_plan_from_request( $product_id, $counts );
		if ( is_wp_error( $companion_plan ) ) {
			wp_send_json_error( array( 'messages' => array( $companion_plan->get_error_message() ) ), 400 );
		}

		$group = uniqid( 'hb_' );
		$keys  = array();
		foreach ( $counts as $pid => $qty ) {
			$added = WC()->cart->add_to_cart( $pid, $qty, 0, array(), array(
				'hupiko_bundle' => array(
					'group' => $group,
					'tier'  => $tier_qty,
					'role'  => 'item',
					'main'  => $product_id,
				),
			) );
			if ( $added ) {
				$keys[ $pid ] = (string) $added;
			}
			if ( ! $added ) {
				self::remove_group( $group );
				$errors = array();
				foreach ( wc_get_notices( 'error' ) as $notice ) {
					$errors[] = wp_strip_all_tags( is_array( $notice ) ? $notice['notice'] : $notice );
				}
				wc_clear_notices();
				wp_send_json_error( array( 'messages' => $errors ? $errors : array( __( 'The products could not be added to the cart. Please try again.', 'hupiko' ) ) ), 400 );
			}
		}

		if ( class_exists( 'Hupiko_Companions' ) ) {
			Hupiko_Companions::add_bundle_plan( $companion_plan, $keys );
		}

		wc_clear_notices();

		wp_send_json_success( array(
			'message' => __( 'The products were added to your cart.', 'hupiko' ),
			'unlocks' => class_exists( 'Hupiko_Gift_Unlocks' ) ? Hupiko_Gift_Unlocks::state_flags() : (object) array(),
		) );
	}

	private static function add_companions_from_request( $product_id, $main_key = '' ) {
		if ( ! class_exists( 'Hupiko_Companions' ) ) {
			return;
		}
		$selection = self::companion_selection_from_request();
		Hupiko_Companions::add_selected( absint( $product_id ), $selection, (string) $main_key );
	}

	private static function companion_selection_from_request() {
		$selection = array();
		if ( ! isset( $_POST['companions'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_add nonce'u yukarıda doğrulandı.
			return $selection;
		}
		foreach ( map_deep( (array) wp_unslash( $_POST['companions'] ), 'absint' ) as $cid => $qty ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_add nonce'u yukarıda doğrulandı.
			$cid = absint( $cid );
			if ( $cid ) {
				$selection[ $cid ] = absint( $qty );
			}
		}
		return $selection;
	}

	private static function companion_plan_from_request( $product_id, $counts ) {
		if ( ! class_exists( 'Hupiko_Companions' ) ) {
			return array();
		}
		$selection = self::companion_selection_from_request();
		if ( ! $selection ) {
			return array();
		}
		$targets = array();
		if ( isset( $_POST['companion_targets'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_add nonce'u yukarıda doğrulandı.
			foreach ( map_deep( (array) wp_unslash( $_POST['companion_targets'] ), 'absint' ) as $cid => $pids ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_add nonce'u yukarıda doğrulandı.
				$cid = absint( $cid );
				if ( $cid ) {
					$targets[ $cid ] = array_map( 'absint', (array) $pids );
				}
			}
		}
		return Hupiko_Companions::plan_for_bundle( absint( $product_id ), $selection, $counts, $targets );
	}

	private static function merge_category_groups( $cart ) {
		$enabled    = hupiko_on( 'hupiko_bundles_enabled' );
		$cart_merge = hupiko_on( 'hupiko_bundles_cart_merge' );

		foreach ( $cart->cart_contents as $key => $item ) {
			if ( ! empty( $item['hupiko_bundle_unlock'] ) ) {
				continue;
			}
			$b = isset( $item['hupiko_bundle'] ) ? $item['hupiko_bundle'] : null;

			if ( isset( $item['hupiko_companion'] ) ) {
				if ( $b ) {
					unset( $cart->cart_contents[ $key ]['hupiko_bundle'] );
				}
				continue;
			}
			if ( $b && 'item' !== $b['role'] ) {
				continue;
			}

			$rule       = self::item_rule( $item );
			$has_payfor = self::rule_has_payfor( $rule );

			if ( $has_payfor && ( isset( $item['hupiko_set_companion'] ) || isset( $item['hupiko_set_choice'] ) ) ) {
				if ( $b ) {
					unset( $cart->cart_contents[ $key ]['hupiko_bundle'] );
				}
				continue;
			}

			$merge = $enabled && ( $cart_merge || $has_payfor );

			if ( ! $merge ) {

				if ( $b && 0 === strpos( (string) $b['group'], 'hbr_' ) ) {
					if ( ! empty( $b['group_prev'] ) ) {
						$cart->cart_contents[ $key ]['hupiko_bundle']['group'] = $b['group_prev'];
						unset( $cart->cart_contents[ $key ]['hupiko_bundle']['group_prev'] );
					} else {
						unset( $cart->cart_contents[ $key ]['hupiko_bundle'] );
					}
				}
				continue;
			}

			if ( ! $rule ) {
				continue;
			}
			$target = 'hbr_' . $rule['id'];

			if ( $b ) {
				if ( $b['group'] !== $target ) {
					if ( 0 !== strpos( (string) $b['group'], 'hbr_' ) && empty( $b['group_prev'] ) ) {
						$cart->cart_contents[ $key ]['hupiko_bundle']['group_prev'] = $b['group'];
					}
					$cart->cart_contents[ $key ]['hupiko_bundle']['group'] = $target;
				}
				continue;
			}

			if ( ! empty( $item['variation_id'] ) || ! $item['data'] instanceof WC_Product || ! $item['data']->is_type( 'simple' ) ) {
				continue;
			}
			$cart->cart_contents[ $key ]['hupiko_bundle'] = array(
				'group' => $target,
				'tier'  => 0,
				'role'  => 'item',
				'main'  => (int) $item['product_id'],
			);
		}
	}

	public static function sync_cart( $cart ) {
		static $running = false;
		if ( $running || ! $cart instanceof WC_Cart ) {
			return;
		}
		$running       = true;
		self::$syncing = true;

		self::reset_free_shares( $cart );

		self::$quiet_tier_notice = false;
		if ( WC()->session && WC()->session->get( 'hupiko_bundles_quiet_tier' ) ) {
			self::$quiet_tier_notice = true;
			WC()->session->set( 'hupiko_bundles_quiet_tier', null );
		}

		self::merge_category_groups( $cart );

		$groups = array();
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( empty( $item['hupiko_bundle']['group'] ) || 'item' !== ( $item['hupiko_bundle']['role'] ?? '' ) ) {
				continue;
			}
			$b = $item['hupiko_bundle'];

			if ( ( isset( $item['hupiko_set_companion'] ) || isset( $item['hupiko_set_choice'] ) )
				&& self::rule_has_payfor( self::item_rule( $item ) ) ) {
				continue;
			}

			$gid = $b['group'];
			if ( ! isset( $groups[ $gid ] ) ) {
				$groups[ $gid ] = array( 'qty' => 0, 'items' => array(), 'main' => (int) ( $b['main'] ?? 0 ) );
			}
			$groups[ $gid ]['qty']    += (int) $item['quantity'];
			$groups[ $gid ]['items'][] = $key;
		}

		do_action( 'hupiko_bundles_pricing_ctx', true );

		foreach ( $groups as $gid => $g ) {

			$rule = $g['main'] ? self::rule_for_product( $g['main'] ) : null;

			$tier = null;
			foreach ( $rule ? $rule['tiers'] : array() as $t ) {
				if ( $t['qty'] <= $g['qty'] ) {
					$tier = $t;
				}
			}

			if ( $tier && 'payfor' === ( $tier['mode'] ?? '' ) ) {

				list( $tier_qty, $free_qty, $chunk_map ) = self::apply_payfor_group( $cart, $g['items'], $rule );
				foreach ( $g['items'] as $key ) {
					if ( $tier_qty > 0 ) {
						$cart->cart_contents[ $key ]['hupiko_bundle']['mode']     = 'payfor';
						$cart->cart_contents[ $key ]['hupiko_bundle']['free_qty'] = (int) $free_qty;
						$cart->cart_contents[ $key ]['hupiko_bundle']['chunks']   = (array) $chunk_map;
					} else {
						unset( $cart->cart_contents[ $key ]['hupiko_bundle']['mode'], $cart->cart_contents[ $key ]['hupiko_bundle']['free_qty'], $cart->cart_contents[ $key ]['hupiko_bundle']['chunks'] );
					}
					self::track_tier_change( $cart, $key, $tier_qty, $g['items'][0] );
				}
				continue;
			}

			$pct      = $tier ? $tier['percent'] : 0;
			$tier_qty = $tier ? $tier['qty'] : 0;

			$fixed    = ( $tier && 'fixed' === ( $tier['mode'] ?? '' ) ) ? (float) $tier['price'] : 0.0;

			foreach ( $g['items'] as $key ) {
				$item = $cart->cart_contents[ $key ];
				if ( $fixed > 0 ) {

					$fpid  = ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : (int) $item['product_id'];
					$fresh = wc_get_product( $fpid );
					if ( ! $fresh ) {
						continue;
					}
					$outside = self::outside_ctx_price( $fpid );
					$ceiling = $outside > 0 ? $outside : (float) $fresh->get_price();
					$item['data']->set_price( min( $fixed, $ceiling ) );
					unset( $cart->cart_contents[ $key ]['hupiko_bundle']['free_qty'], $cart->cart_contents[ $key ]['hupiko_bundle']['chunks'] );

					$cart->cart_contents[ $key ]['hupiko_bundle']['mode'] = 'fixed';
					self::track_tier_change( $cart, $key, $tier_qty, $g['items'][0] );
					continue;
				}

				$fresh = wc_get_product( $item['product_id'] );
				if ( ! $fresh ) {
					continue;
				}
				$base  = (float) $fresh->get_price();
				$price = self::discounted_unit_price( $base, $pct );

				$outside = self::outside_ctx_price( $item['product_id'] );
				if ( $outside > 0 ) {
					$price = min( $price, $outside );
				}
				$item['data']->set_price( $price );

				unset( $cart->cart_contents[ $key ]['hupiko_bundle']['mode'], $cart->cart_contents[ $key ]['hupiko_bundle']['free_qty'], $cart->cart_contents[ $key ]['hupiko_bundle']['chunks'] );

				self::track_tier_change( $cart, $key, $tier_qty, $g['items'][0] );
			}
		}

		do_action( 'hupiko_bundles_pricing_ctx', false );

		if ( class_exists( 'Hupiko_Gift_Unlocks' ) ) {
			Hupiko_Gift_Unlocks::sync_unlocks( $cart );
		}

		self::$syncing = false;
		$running       = false;
	}

	private static function track_tier_change( $cart, $key, $tier_qty, $first_key ) {
		$prev_tier = (int) $cart->cart_contents[ $key ]['hupiko_bundle']['tier'];
		if ( $prev_tier === $tier_qty ) {
			return;
		}
		$cart->cart_contents[ $key ]['hupiko_bundle']['tier'] = $tier_qty;
		if ( $prev_tier > 0 && $key === $first_key && ! self::$quiet_tier_notice && function_exists( 'wc_add_notice' ) && WC()->session && ! wc_has_notice( __( 'The quantity changed, the deal price was updated.', 'hupiko' ), 'notice' ) ) {
			wc_add_notice( __( 'The quantity changed, the deal price was updated.', 'hupiko' ), 'notice' );
		}
	}

	public static function line_base_price( $values, $fresh = null ) {
		$pid = ! empty( $values['variation_id'] ) ? (int) $values['variation_id'] : (int) ( $values['product_id'] ?? 0 );
		if ( ! $fresh instanceof WC_Product ) {
			$fresh = wc_get_product( $pid );
		}
		if ( ! $fresh ) {
			return 0.0;
		}
		do_action( 'hupiko_bundles_pricing_ctx', true );
		$base = (float) $fresh->get_price();
		do_action( 'hupiko_bundles_pricing_ctx', false );

		if ( 'item' === self::item_role( $values ) && isset( $values['data'] ) && $values['data'] instanceof WC_Product ) {
			$unit    = (float) $values['data']->get_price();
			$outside = self::outside_ctx_price( $pid );

			if ( $outside > 0 && $outside < $base - 0.005 && $unit >= $outside - 0.005 ) {
				$base = $outside;
			}
		}
		return $base;
	}

	public static function outside_ctx_price( $product_id, $display = false ) {
		do_action( 'hupiko_bundles_pricing_ctx_suspend' );
		$fresh = wc_get_product( $product_id );

		if ( $display ) {
			$price = $fresh ? (float) wc_get_price_to_display( $fresh ) : 0.0;
		} else {
			$price = $fresh ? (float) $fresh->get_price() : 0.0;
		}
		do_action( 'hupiko_bundles_pricing_ctx_resume' );
		return $price;
	}

	public static function coupon_guard_discount( $discount, $discounting_amount, $cart_item, $single, $coupon ) {
		if ( ! is_array( $cart_item ) || ! isset( $cart_item['hupiko_bundle'], $cart_item['data'] ) ) {
			return $discount;
		}

		$g_rule = self::item_rule( $cart_item );
		if ( ! self::coupon_guard_on( $g_rule ) ) {
			return $discount;
		}

		if ( ! $coupon instanceof WC_Coupon || ! $coupon->is_type( 'percent' ) ) {
			return $discount;
		}
		$b = (array) $cart_item['hupiko_bundle'];
		if ( 'item' !== (string) ( $b['role'] ?? '' ) ) {
			return $discount;
		}
		$product = $cart_item['data'];
		if ( ! $product instanceof WC_Product ) {
			return $discount;
		}
		$outside = self::outside_ctx_price( ! empty( $cart_item['product_id'] ) ? $cart_item['product_id'] : $product->get_id() );

		if ( $outside > 0 && self::pre_share_unit( $cart_item ) < $outside - 0.005 ) {
			return 0.0;
		}
		return $discount;
	}

	public static function coupon_skip_gift_items( $items, $coupon ) {
		if ( ! is_array( $items ) ) {
			return $items;
		}
		$out = array();
		foreach ( $items as $key => $item ) {
			$obj = is_object( $item ) && isset( $item->object ) ? $item->object : null;
			if ( $obj instanceof WC_Order_Item_Product && '' !== (string) $obj->get_meta( '_hupiko_bundle_unlock' )
				&& '' === (string) $obj->get_meta( '_hupiko_share' ) ) {
				continue;
			}
			$out[ $key ] = $item;
		}
		return $out;
	}

	private static function apply_payfor_group( $cart, $keys, $rule ) {

		$chunks = array();
		foreach ( $rule['tiers'] as $t ) {
			if ( 'payfor' === ( $t['mode'] ?? '' ) && (int) $t['qty'] >= 2 ) {
				$q        = (int) $t['qty'];
				$chunks[] = array( 'qty' => $q, 'pay' => min( max( 1, (int) ( $t['pay'] ?? 0 ) ), $q - 1 ), 'off' => self::payfor_off( $t ) );
			}
		}
		usort( $chunks, function ( $a, $b ) {
			return $b['qty'] <=> $a['qty'];
		} );

		$lines    = array();
		$units    = array();
		$base_sum = 0.0;
		foreach ( $keys as $key ) {
			$item  = $cart->cart_contents[ $key ];
			$fresh = wc_get_product( $item['product_id'] );
			if ( ! $fresh ) {
				continue;
			}
			$qty = (int) $item['quantity'];
			if ( $qty < 1 ) {
				continue;
			}
			$base          = (float) $fresh->get_price();
			$lines[ $key ] = array(
				'base'    => $base,
				'qty'     => $qty,
				'gross'   => self::gross_factor( $fresh ),
				'outside' => self::outside_ctx_price( $item['product_id'] ),
			);
			$base_sum += $base * $qty;
			for ( $i = 0; $i < $qty; $i++ ) {
				$units[] = array( 'price' => $base, 'key' => $key );
			}
		}
		if ( $base_sum <= 0 ) {

			foreach ( $lines as $key => $line ) {
				$price = $line['outside'] > 0 ? min( $line['base'], $line['outside'] ) : $line['base'];
				$cart->cart_contents[ $key ]['data']->set_price( $price );
			}
			return array( 0, 0, array() );
		}

		usort( $units, function ( $a, $b ) {
			return $b['price'] <=> $a['price'];
		} );
		list( $free, $applied, $free_idx, $chunk_qtys, $free_vals ) = self::payfor_selection( array_column( $units, 'price' ), $chunks, ! empty( $rule['payfor_repeat'] ) );

		$targets = self::payfor_gross_targets( $lines, $units, $free_idx, $free_vals );

		$capped_all = true;
		foreach ( $lines as $key => $line ) {
			$unit = $targets[ $key ] / 100 / $line['qty'] / $line['gross'];
			if ( $line['outside'] > 0 && $line['outside'] < $unit ) {
				$unit = $line['outside'];
			} else {
				$capped_all = false;
			}
			$cart->cart_contents[ $key ]['data']->set_price( $unit );
		}

		if ( $free <= 0 || $capped_all ) {
			return array( 0, 0, array() );
		}
		$chunk_map = array();
		foreach ( $chunk_qtys as $q ) {
			$chunk_map[ $q ] = ( $chunk_map[ $q ] ?? 0 ) + 1;
		}
		return array( $applied, count( $free_idx ), $chunk_map );
	}

	private static function gross_factor( $product ) {
		$probe = 10000.0;
		$gross = (float) wc_get_price_including_tax( $product, array( 'price' => $probe, 'qty' => 1 ) );
		return $gross > 0 ? $gross / $probe : 1.0;
	}

	private static function payfor_gross_targets( $lines, $units, $free_idx, $free_vals ) {
		$list     = array();
		$list_sum = 0.0;
		foreach ( $lines as $key => $line ) {
			$list[ $key ] = $line['base'] * $line['qty'] * $line['gross'];
			$list_sum    += $list[ $key ];
		}
		$free_gross = 0.0;
		foreach ( $free_idx as $n => $idx ) {
			$free_gross += $free_vals[ $n ] * $lines[ $units[ $idx ]['key'] ]['gross'];
		}
		return self::distribute_cents( $list, (int) round( max( 0.0, $list_sum - $free_gross ) * 100 ) );
	}

	private static function distribute_cents( $weights, $charge_cents ) {
		$targets = array_fill_keys( array_keys( $weights ), 0 );
		$sum     = array_sum( $weights );
		if ( $sum <= 0 || $charge_cents <= 0 ) {
			return $targets;
		}
		$remains   = array();
		$floor_sum = 0;
		$pos       = 0;
		foreach ( $weights as $key => $value ) {
			$share           = $value / $sum * $charge_cents;
			$floor           = (int) floor( $share );
			$targets[ $key ] = $floor;
			$remains[ $key ] = array( $share - $floor, $pos++ );
			$floor_sum      += $floor;
		}
		uasort( $remains, function ( $a, $b ) {
			return ( $b[0] <=> $a[0] ) ?: ( $a[1] <=> $b[1] );
		} );
		$extra = $charge_cents - $floor_sum;
		foreach ( array_keys( $remains ) as $key ) {
			if ( $extra < 1 ) {
				break;
			}
			$targets[ $key ]++;
			$extra--;
		}

		foreach ( $targets as $key => $cents ) {
			if ( $cents > 0 || $weights[ $key ] <= 0 ) {
				continue;
			}
			$donor = array_search( max( $targets ), $targets, true );
			if ( false === $donor || $targets[ $donor ] < 2 ) {
				break;
			}
			$targets[ $donor ]--;
			$targets[ $key ] = 1;
		}
		return $targets;
	}

	public static function apply_free_shares( $cart ) {
		if ( self::$syncing || ! $cart instanceof WC_Cart ) {
			return;
		}
		self::reset_free_shares( $cart );

		foreach ( array_keys( $cart->cart_contents ) as $key ) {
			$parent = (string) ( $cart->cart_contents[ $key ]['hupiko_set_companion']['parent'] ?? '' );
			if ( '' !== $parent && isset( $cart->cart_contents[ $parent ] ) ) {
				self::share_free_value( $cart, array( $key ), array( $parent ), 'set' );
			}
		}

		$gifts = array();
		$paid  = array();
		foreach ( $cart->cart_contents as $key => $item ) {
			if ( 'unlock' === self::item_role( $item ) ) {
				$gifts[] = $key;
			} else {
				$paid[] = $key;
			}
		}
		if ( $gifts ) {
			self::share_free_value( $cart, $gifts, $paid, 'gift' );
		}
	}

	private static function reset_free_shares( $cart ) {
		foreach ( $cart->cart_contents as $key => $item ) {
			if ( ! isset( $item['hupiko_share'] ) ) {
				continue;
			}
			$s = (array) $item['hupiko_share'];
			if ( isset( $item['data'], $s['set'], $s['pre'] ) && $item['data'] instanceof WC_Product
				&& abs( (float) $item['data']->get_price() - (float) $s['set'] ) < 0.000001 ) {
				$item['data']->set_price( (float) $s['pre'] );
			}
			unset( $cart->cart_contents[ $key ]['hupiko_share'] );
		}
	}

	private static function share_free_value( $cart, $free_keys, $paid_keys, $source ) {
		$lines  = array();
		$charge = 0;
		foreach ( $paid_keys as $key ) {
			$item = $cart->cart_contents[ $key ];
			$qty  = (int) ( $item['quantity'] ?? 0 );
			if ( ! isset( $item['data'] ) || ! $item['data'] instanceof WC_Product || $qty < 1 ) {
				continue;
			}
			$unit = (float) $item['data']->get_price();
			if ( $unit <= 0 ) {
				continue;
			}
			$gross         = self::gross_factor( $item['data'] );
			$lines[ $key ] = array( 'show' => $unit, 'qty' => $qty, 'gross' => $gross, 'weight' => $unit * $qty * $gross );
			$charge       += (int) round( $lines[ $key ]['weight'] * 100 );
		}
		$free = 0;
		foreach ( $free_keys as $key ) {
			$item  = $cart->cart_contents[ $key ];
			$qty   = (int) ( $item['quantity'] ?? 0 );
			$fresh = wc_get_product( ! empty( $item['variation_id'] ) ? (int) $item['variation_id'] : (int) $item['product_id'] );
			$value = $fresh ? (float) $fresh->get_price() : 0.0;
			if ( ! isset( $item['data'] ) || ! $item['data'] instanceof WC_Product || $qty < 1 || $value <= 0 ) {
				continue;
			}
			$gross         = self::gross_factor( $item['data'] );
			$lines[ $key ] = array( 'show' => $value, 'qty' => $qty, 'gross' => $gross, 'weight' => $value * $qty * $gross );
			$free++;
		}
		if ( ! $free || $charge <= 0 || count( $lines ) <= $free ) {
			return;
		}

		$targets = self::distribute_cents( array_combine( array_keys( $lines ), array_column( $lines, 'weight' ) ), $charge );
		foreach ( $lines as $key => $line ) {
			$data  = $cart->cart_contents[ $key ]['data'];
			$share = isset( $cart->cart_contents[ $key ]['hupiko_share'] )
				? (array) $cart->cart_contents[ $key ]['hupiko_share']
				: array( 'pre' => (float) $data->get_price(), 'steps' => array() );
			$share['steps'][ $source ] = $line['show'];
			$data->set_price( $targets[ $key ] / 100 / $line['qty'] / $line['gross'] );
			$share['set'] = (float) $data->get_price();
			$cart->cart_contents[ $key ]['hupiko_share'] = $share;
		}
	}

	public static function pre_share_unit( $cart_item ) {
		if ( isset( $cart_item['hupiko_share']['pre'] ) ) {
			return (float) $cart_item['hupiko_share']['pre'];
		}
		return isset( $cart_item['data'] ) && $cart_item['data'] instanceof WC_Product ? (float) $cart_item['data']->get_price() : 0.0;
	}

	public static function with_pre_gift_prices( $cart, $fn ) {
		$restore = array();
		foreach ( $cart->cart_contents as $key => $item ) {
			if ( ! isset( $item['hupiko_share']['steps']['gift'], $item['data'] ) || ! $item['data'] instanceof WC_Product ) {
				continue;
			}
			$restore[ $key ] = $item['data']->get_price();
			$pre             = 'unlock' === self::item_role( $item ) ? (float) $item['hupiko_share']['pre'] : (float) $item['hupiko_share']['steps']['gift'];
			$item['data']->set_price( $pre );
		}
		try {
			return $fn();
		} finally {
			foreach ( $restore as $key => $price ) {
				$cart->cart_contents[ $key ]['data']->set_price( $price );
			}
		}
	}

	public static function pre_gift_amount( $cart_item ) {
		if ( ! isset( $cart_item['hupiko_share']['steps']['gift'] ) ) {
			return null;
		}
		$pid   = ! empty( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : (int) ( $cart_item['product_id'] ?? 0 );
		$fresh = wc_get_product( $pid );
		if ( ! $fresh ) {
			return null;
		}
		return round( self::deal_display( $fresh, (float) $cart_item['hupiko_share']['steps']['gift'], (int) $cart_item['quantity'] ), wc_get_price_decimals() );
	}

	private static function payfor_selection( $units, $chunks, $repeat ) {
		$n    = count( $units );
		$pick = null;
		foreach ( $chunks as $c ) {
			if ( $c['qty'] <= $n ) {
				$pick = $c;
				break;
			}
		}
		if ( ! $pick ) {
			return array( 0.0, 0, array(), array(), array() );
		}
		$times     = $repeat ? (int) floor( $n / $pick['qty'] ) : 1;
		$free_qty  = $times * ( $pick['qty'] - $pick['pay'] );
		$off       = (int) ( $pick['off'] ?? 100 );
		$free      = 0.0;
		$free_idx  = array();
		$free_vals = array();
		for ( $i = $n - $free_qty; $i < $n; $i++ ) {

			$val         = $units[ $i ] - self::discounted_unit_price( $units[ $i ], $off );
			$free_idx[]  = $i;
			$free_vals[] = $val;
			$free       += $val;
		}
		return array( $free, $pick['qty'], $free_idx, array_fill( 0, $times, $pick['qty'] ), $free_vals );
	}

	public static function apply_gift_prices_on_load( $cart ) {
		foreach ( $cart->cart_contents as $item ) {
			if ( 'unlock' === self::item_role( $item )
				&& isset( $item['data'] ) && $item['data'] instanceof WC_Product ) {
				$item['data']->set_price( self::gift_unit_price( (int) ( ! empty( $item['variation_id'] ) ? $item['variation_id'] : $item['product_id'] ) ) );
			}
		}
	}

	public static function item_role( $cart_item ) {
		if ( isset( $cart_item['hupiko_bundle_unlock'] ) ) {
			return 'unlock';
		}
		return isset( $cart_item['hupiko_bundle']['role'] ) ? (string) $cart_item['hupiko_bundle']['role'] : '';
	}

	public static function item_rule( $cart_item ) {
		$b = isset( $cart_item['hupiko_bundle'] ) ? (array) $cart_item['hupiko_bundle'] : array();
		return self::rule_for_product( ! empty( $b['main'] ) ? $b['main'] : ( $cart_item['product_id'] ?? 0 ) );
	}

	public static function cart_item_price( $price_html, $cart_item ) {
		$view = self::line_view( $cart_item );
		if ( self::is_deal_line( $cart_item ) ) {

			return $view ? wc_price( $view['unit'] ) : $price_html;
		}
		$role = self::item_role( $cart_item );
		if ( $view ) {
			$price_html = wc_price( $view['unit'] );
			if ( 'item' !== $role ) {
				return $price_html;
			}
		}
		if ( '' === $role ) {
			return $price_html;
		}
		$fresh = wc_get_product( $cart_item['product_id'] );
		if ( ! $fresh ) {
			return $price_html;
		}

		do_action( 'hupiko_bundles_pricing_ctx', true );
		$base_unit = (float) $fresh->get_price();
		$base_disp = wc_get_price_to_display( $fresh );
		do_action( 'hupiko_bundles_pricing_ctx', false );

		if ( self::pre_share_unit( $cart_item ) < $base_unit ) {
			return '<del>' . wc_price( $base_disp ) . '</del> <ins>' . $price_html . '</ins>';
		}
		return $price_html;
	}

	public static function cart_item_subtotal( $subtotal_html, $cart_item ) {
		$view = self::line_view( $cart_item );
		if ( self::is_deal_line( $cart_item ) ) {
			return $view ? wc_price( $view['list'] ) : $subtotal_html;
		}
		$role = self::item_role( $cart_item );
		if ( $view ) {
			$subtotal_html = wc_price( $view['list'] );
			if ( 'item' !== $role ) {
				return $subtotal_html;
			}
		}
		if ( '' === $role ) {
			return $subtotal_html;
		}
		$fresh = wc_get_product( $cart_item['product_id'] );
		if ( ! $fresh ) {
			return $subtotal_html;
		}

		do_action( 'hupiko_bundles_pricing_ctx', true );
		$base_unit = (float) $fresh->get_price();
		$base_disp = wc_get_price_to_display( $fresh );
		do_action( 'hupiko_bundles_pricing_ctx', false );

		if ( self::pre_share_unit( $cart_item ) < $base_unit ) {
			$base_total = wc_price( $base_disp * (int) $cart_item['quantity'] );
			return '<del>' . $base_total . '</del> <ins>' . $subtotal_html . '</ins>';
		}
		return $subtotal_html;
	}

	public static function cart_item_quantity( $quantity_html, $cart_item_key, $cart_item ) {
		if ( 'unlock' === self::item_role( $cart_item ) ) {
			return '<span class="hupiko-bundle-gift-qty">' . (int) $cart_item['quantity'] . '</span>';
		}
		return $quantity_html;
	}

	public static function cart_item_remove_link( $link, $cart_item_key ) {
		$item = WC()->cart ? ( WC()->cart->cart_contents[ $cart_item_key ] ?? null ) : null;
		if ( $item && 'unlock' === self::item_role( $item ) ) {
			return '';
		}
		return $link;
	}

	public static function cart_item_labels( $item_data, $cart_item ) {
		$role = self::item_role( $cart_item );
		if ( 'item' === $role ) {
			$tier = (int) $cart_item['hupiko_bundle']['tier'];
			$pf   = self::payfor_tier_from_meta( $cart_item );
			if ( $pf ) {

				$item_data[] = array(
					'key'   => __( 'Deal', 'hupiko' ),
					'value' => self::tier_title( $pf ),
				);
			} else {

				if ( $tier > 1 ) {
					$item_data[] = array(
						'key'   => __( 'Deal', 'hupiko' ),
						'value' => sprintf( /* translators: %d: adet */ __( '%d unit deal', 'hupiko' ), $tier ),
					);
				}
			}
		} elseif ( 'unlock' === $role ) {
			$item_data[] = array(
				'key'   => __( 'Gift', 'hupiko' ),
				'value' => __( 'Unlocked by your cart total', 'hupiko' ),
			);
		}
		return $item_data;
	}

	private static function pack_group( $item ) {
		if ( 'item' !== self::item_role( $item ) ) {
			return null;
		}

		$b = isset( $item['hupiko_bundle'] ) ? $item['hupiko_bundle'] : array();
		$pack = ( isset( $b['group_prev'] ) && '' !== $b['group_prev'] )
			? $b['group_prev']
			: ( isset( $b['group'] ) ? $b['group'] : '' );
		return '' !== $pack ? (string) $pack : null;
	}

	public static function group_cart_order( $cart ) {
		$contents = $cart->cart_contents;
		if ( count( $contents ) < 2 ) {
			return;
		}
		$ordered = array();
		$emitted = array();
		foreach ( $contents as $key => $item ) {
			if ( isset( $emitted[ $key ] ) ) {
				continue;
			}
			$gid = self::pack_group( $item );
			if ( null === $gid ) {
				$ordered[ $key ] = $item;
				$emitted[ $key ] = true;
				continue;
			}
			foreach ( $contents as $k2 => $it2 ) {
				if ( self::pack_group( $it2 ) === $gid ) {
					$ordered[ $k2 ] = $it2;
					$emitted[ $k2 ] = true;
				}
			}
		}
		$cart->cart_contents = $ordered;
	}

	private static function payfor_tier_from_meta( $cart_item ) {
		$b = isset( $cart_item['hupiko_bundle'] ) ? (array) $cart_item['hupiko_bundle'] : array();
		if ( 'payfor' !== ( $b['mode'] ?? '' ) ) {
			return null;
		}
		$rule = self::item_rule( $cart_item );
		foreach ( $rule ? $rule['tiers'] : array() as $t ) {
			if ( 'payfor' === ( $t['mode'] ?? '' ) && (int) $t['qty'] === (int) ( $b['tier'] ?? 0 ) ) {
				return $t;
			}
		}
		return null;
	}

	private static function payfor_pool_title( $item ) {
		$b     = isset( $item['hupiko_bundle'] ) ? (array) $item['hupiko_bundle'] : array();
		$rule  = self::item_rule( $item );
		$tiers = array();
		foreach ( $rule ? $rule['tiers'] : array() as $t ) {
			if ( 'payfor' === ( $t['mode'] ?? '' ) ) {
				$tiers[ (int) $t['qty'] ] = $t;
			}
		}
		$map = $b['chunks'] ?? array();
		$map = is_array( $map ) ? $map : array();
		krsort( $map );
		$parts    = array();
		$resolved = true;
		foreach ( $map as $size => $count ) {
			if ( ! isset( $tiers[ (int) $size ] ) ) {
				$resolved = false;
				continue;
			}
			$title   = self::tier_title( $tiers[ (int) $size ] );
			$parts[] = (int) $count > 1
				? sprintf( /* translators: 1: kademe başlığı (örn. 3 Al 2 Öde), 2: uygulanma sayısı */ __( '%1$s %2$d times', 'hupiko' ), $title, (int) $count )
				: $title;
		}
		if ( ! $resolved || ! $parts ) {
			foreach ( $map as $size => $count ) {
				if ( isset( $tiers[ (int) $size ] ) ) {
					return self::tier_title( $tiers[ (int) $size ] );
				}
			}
			$pf = self::payfor_tier_from_meta( $item );
			return $pf ? self::tier_title( $pf ) : '';
		}
		if ( count( $parts ) > 1 ) {
			$last = array_pop( $parts );
			return implode( ', ', $parts ) . __( ' and ', 'hupiko' ) . $last;
		}
		return $parts[0];
	}

	private static function payfor_pools() {
		$pools = array();
		$deals = self::deal_pools();
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( 'item' !== self::item_role( $item ) ) {
				continue;
			}
			$gid = (string) ( $item['hupiko_bundle']['group'] ?? '' );
			if ( '' === $gid || isset( $pools[ $gid ] ) || (int) ( $item['hupiko_bundle']['free_qty'] ?? 0 ) < 1 ) {
				continue;
			}
			$title = self::payfor_pool_title( $item );
			if ( '' === $title ) {
				continue;
			}
			$pf            = self::payfor_tier_from_meta( $item );
			$pools[ $gid ] = array(
				'title'  => $title,
				'free'   => (int) $item['hupiko_bundle']['free_qty'],
				'off'    => $pf ? self::payfor_off( $pf ) : 100,

				'amount' => isset( $deals[ $gid ] ) ? $deals[ $gid ]['amount'] : 0.0,
			);
		}
		return $pools;
	}

	private static function payfor_invites() {
		$groups = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( 'item' !== self::item_role( $item ) ) {
				continue;
			}
			$gid = (string) ( $item['hupiko_bundle']['group'] ?? '' );
			if ( 0 !== strpos( $gid, 'hbr_' ) ) {
				continue;
			}
			if ( ! isset( $groups[ $gid ] ) ) {
				$groups[ $gid ] = array(
					'n'    => 0,
					'item' => $item,
				);
			}
			$groups[ $gid ]['n'] += (int) $item['quantity'];
		}
		$invites = array();
		foreach ( $groups as $g ) {
			$rule = self::item_rule( $g['item'] );
			$next = null;
			foreach ( $rule ? $rule['tiers'] : array() as $t ) {
				if ( 'payfor' !== ( $t['mode'] ?? '' ) || (int) $t['qty'] < 2 || (int) $t['qty'] <= $g['n'] ) {
					continue;
				}
				if ( ! $next || (int) $t['qty'] < (int) $next['qty'] ) {
					$next = $t;
				}
			}
			if ( $next ) {
				$invites[] = array(
					'need'  => (int) $next['qty'] - $g['n'],
					'title' => self::tier_title( $next ),
				);
			}
		}
		return $invites;
	}

	public static function render_payfor_strip() {
		if ( ! WC()->cart ) {
			return;
		}

		if ( self::$strip_printed ) {
			return;
		}
		self::$strip_printed = true;

		if ( ! WC()->cart->is_empty() ) {
			WC()->cart->calculate_totals();
		}
		$pools   = WC()->cart->is_empty() ? array() : self::payfor_pools();
		$invites = WC()->cart->is_empty() ? array() : self::payfor_invites();
		?>
		<div class="hupiko-payfor-strip">
		<?php

		$main   = array();
		$invite = array();
		foreach ( $pools as $p ) {

			$main[] = sprintf(
				/* translators: 1: kademe listesi (örn. 3 Al 2 Öde), 2: kazanç tutarı */
				esc_html__( '%1$s applied · -%2$s', 'hupiko' ),
				esc_html( $p['title'] ),
				wc_price( $p['amount'] )
			);
		}
		foreach ( $invites as $inv ) {
			$invite[] = esc_html(
				sprintf(
					/* translators: 1: eksik ürün adedi, 2: kademe başlığı (örn. 7 Al 5 Öde) */
					_n( 'Add %1$d more item and %2$s will apply', 'Add %1$d more items and %2$s will apply', $inv['need'], 'hupiko' ),
					$inv['need'],
					$inv['title']
				)
			);
		}
		if ( ! $main ) {
			$main   = $invite;
			$invite = array();
		}
		if ( $main ) :
			?>
			<div class="hupiko-payfor-box hupiko-payfor-note" role="status">
				<span class="hupiko-payfor-box__icon" aria-hidden="true">🎁</span>
				<div class="hupiko-payfor-box__body">
					<div class="hupiko-payfor-box__main"><?php echo wp_kses( implode( '<br />', $main ), self::allowed_html() ); ?></div>
					<?php if ( $invite ) : ?>
						<div class="hupiko-payfor-box__invite"><?php echo wp_kses( implode( '<br />', $invite ), self::allowed_html() ); ?></div>
					<?php endif; ?>
				</div>
			</div>
		<?php endif; ?>
		</div>
		<?php
		$inline_vars = array(
			'__HUPIKO_JS_0__' => wp_json_encode( WC_AJAX::get_endpoint( 'hupiko_bundles_paystrip' ) ),
		);
		$inline_js = <<<'HUPIKOJS'
			( function () {
				if ( window.hupikoPayforStripBound || ! window.jQuery ) { return; }
				window.hupikoPayforStripBound = true;
				var stripUrl = __HUPIKO_JS_0__;
				var busy = false, again = false, timer = null;
				function refresh() {
					if ( busy ) { again = true; return; }
					busy = true;
					window.jQuery.get( stripUrl, function ( html ) {
						var doc = document.implementation.createHTMLDocument( '' );
						doc.documentElement.innerHTML = html;
						var fresh = doc.querySelector( '.hupiko-payfor-strip' );
						var cur   = document.querySelector( '.hupiko-payfor-strip' );
						if ( ! cur ) { return; }
						if ( fresh ) {
							cur.replaceWith( document.importNode( fresh, true ) );
						} else {
							cur.innerHTML = '';
						}
					} ).always( function () {
						busy = false;
						if ( again ) { again = false; refresh(); }
					} );
				}
				window.jQuery( document.body ).on( 'updated_wc_div', function () {
					window.jQuery( '.hupiko-payfor-note, .hupiko-payfor-invite' ).filter( function () {
						return ! window.jQuery( this ).closest( '.hupiko-payfor-strip' ).length;
					} ).remove();
				} );
				window.jQuery( document.body ).on( 'updated_cart_totals updated_wc_div updated_checkout', function () {
					clearTimeout( timer );
					timer = setTimeout( refresh, 60 );
				} );
			} )();
HUPIKOJS;
		wp_print_inline_script_tag( strtr( $inline_js, $inline_vars ) );
	}

	public static function paystrip_fallback_script() {
		if ( ( ! is_cart() && ! is_checkout() ) || ! class_exists( 'WC_AJAX' ) ) {
			return;
		}

		$css = HUPIKO_DIR . 'assets/payfor-strip.css';
		wp_enqueue_style( 'hupiko-payfor-strip', HUPIKO_URL . 'assets/payfor-strip.css', array(), is_readable( $css ) ? (string) filemtime( $css ) : HUPIKO_VERSION );
		$js = '( function () {
			function boot() {
				if ( window.hupikoPayforStripFallback || document.querySelector( ".hupiko-payfor-strip" ) || ! window.jQuery ) { return; }
				var wrap   = document.querySelector( ".woocommerce-notices-wrapper" );
				var anchor = document.querySelector( ".woocommerce-cart-form" ) || document.querySelector( "form.checkout" ) || document.querySelector( ".woocommerce-checkout-review-order" );
				if ( ! wrap && ! anchor ) { return; }
				window.hupikoPayforStripFallback = true;
				window.jQuery.get( ' . wp_json_encode( WC_AJAX::get_endpoint( 'hupiko_bundles_paystrip' ) ) . ', function ( html ) {
					if ( document.querySelector( ".hupiko-payfor-strip" ) ) { return; }
					if ( wrap ) { window.jQuery( wrap ).append( html ); } else { window.jQuery( anchor ).before( html ); }
				} );
			}
			if ( "loading" === document.readyState ) { document.addEventListener( "DOMContentLoaded", boot ); } else { boot(); }
		} )();';
		wp_register_script( 'hupiko-bundles-paystrip', false, array( 'jquery' ), HUPIKO_VERSION, true );
		wp_enqueue_script( 'hupiko-bundles-paystrip' );
		wp_add_inline_script( 'hupiko-bundles-paystrip', $js );
	}

	public static function paystrip_endpoint() {
		if ( ! WC()->cart ) {
			wp_die();
		}
		self::$strip_printed = false;
		self::render_payfor_strip();
		wp_die();
	}

	private static $strip_printed = false;

	public static function cart_savings_styles() {
		if ( ( ! is_cart() && ! is_checkout() ) || 'yes' !== get_option( 'hupiko_cart_savings_row', 'yes' ) ) {
			return;
		}
		wp_register_style( 'hupiko-bundles-cart', false, array(), HUPIKO_VERSION );
		wp_enqueue_style( 'hupiko-bundles-cart' );
		wp_add_inline_style( 'hupiko-bundles-cart', '.hupiko-cart-savings th, .hupiko-cart-savings td { color: var(--hupiko-color); font-weight: 600; }' );
	}

	private static function cart_savings_total() {
		$cart = WC()->cart;
		if ( ! $cart ) {
			return 0.0;
		}
		$savings = 0.0;
		foreach ( $cart->get_cart() as $item ) {
			$data = isset( $item['data'] ) ? $item['data'] : null;
			if ( ! $data instanceof WC_Product ) {
				continue;
			}
			$fresh   = wc_get_product( $data->get_id() );
			$regular = $fresh ? (float) $fresh->get_regular_price() : 0.0;
			if ( $regular <= 0 ) {
				continue;
			}
			$qty      = max( 1, (int) $item['quantity'] );
			$line = self::$deal_rows_shown ? self::line_view( $item ) : null;
			if ( $line ) {

				$savings += max( 0.0, self::deal_display( $fresh, $regular, $qty ) - $line['list'] );
				continue;
			}
			$ref      = (float) wc_get_price_to_display( $fresh, array( 'price' => $regular, 'qty' => $qty ) );
			$charged  = (float) wc_get_price_to_display( $fresh, array( 'price' => (float) $data->get_price(), 'qty' => $qty ) );
			$savings += max( 0.0, $ref - $charged );
		}
		return $savings;
	}

	public static function cart_savings_row() {
		if ( 'yes' !== get_option( 'hupiko_cart_savings_row', 'yes' ) ) {
			return;
		}
		$savings = self::cart_savings_total();
		if ( $savings < 0.005 ) {
			return;
		}
		$label = __( 'Total savings', 'hupiko' );
		?>
		<tr class="hupiko-cart-savings">
			<th><?php echo esc_html( $label ); ?></th>
			<td data-title="<?php echo esc_attr( $label ); ?>"><?php echo wp_kses_post( wc_price( $savings ) ); ?></td>
		</tr>
		<?php
	}

	private static $deal_totals = false;

	private static $deal_rows_shown = false;

	private static function is_deal_line( $cart_item ) {
		return 'item' === self::item_role( $cart_item ) && 'payfor' === ( $cart_item['hupiko_bundle']['mode'] ?? '' );
	}

	private static function deal_display( $product, $price, $qty ) {
		$args = array(
			'price' => $price,
			'qty'   => $qty,
		);
		return WC()->cart && WC()->cart->display_prices_including_tax()
			? (float) wc_get_price_including_tax( $product, $args )
			: (float) wc_get_price_excluding_tax( $product, $args );
	}

	private static function line_view( $cart_item ) {
		$deal  = self::is_deal_line( $cart_item );
		$steps = isset( $cart_item['hupiko_share']['steps'] ) ? (array) $cart_item['hupiko_share']['steps'] : array();
		if ( ! $deal && ! $steps ) {
			return null;
		}
		$pid   = ! empty( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : (int) ( $cart_item['product_id'] ?? 0 );
		$fresh = wc_get_product( $pid );
		$qty   = (int) ( $cart_item['quantity'] ?? 0 );
		if ( ! $fresh || $qty < 1 ) {
			return null;
		}
		$dec = wc_get_price_decimals();
		if ( isset( $cart_item['line_subtotal'] ) ) {

			$charged = round( (float) $cart_item['line_subtotal'], $dec );
			if ( WC()->cart && WC()->cart->display_prices_including_tax() ) {
				$charged += (float) ( $cart_item['line_subtotal_tax'] ?? 0 );
			}
		} elseif ( isset( $cart_item['data'] ) && $cart_item['data'] instanceof WC_Product ) {
			$charged = self::deal_display( $fresh, (float) $cart_item['data']->get_price(), $qty );
		} else {
			return null;
		}
		$points = array();
		if ( $deal ) {
			$points['deal'] = self::line_base_price( $cart_item, $fresh );
		}
		foreach ( $steps as $source => $pre ) {
			$points[ (string) $source ] = (float) $pre;
		}
		return array(
			'unit' => self::deal_display( $fresh, reset( $points ), 1 ),
		) + self::chain_offs(
			array_map(
				function ( $price ) use ( $fresh, $qty, $dec ) {
					return round( self::deal_display( $fresh, $price, $qty ), $dec );
				},
				$points
			),
			$charged
		);
	}

	private static function chain_offs( $amounts, $charged ) {
		$names = array_keys( $amounts );
		$offs  = array();
		foreach ( $names as $i => $name ) {
			$next          = isset( $names[ $i + 1 ] ) ? $amounts[ $names[ $i + 1 ] ] : $charged;
			$offs[ $name ] = $amounts[ $name ] - $next;
		}
		$list = reset( $amounts );
		return array(
			'list' => $list,
			'offs' => $offs,
			'off'  => max( 0.0, $list - $charged ),
		);
	}

	private static function share_label( $source ) {
		return 'set' === $source ? __( 'Set piece discount', 'hupiko' ) : __( 'Gift discount', 'hupiko' );
	}

	private static function deal_label( $title, $off ) {
		if ( '' === $title ) {
			return __( 'Deal discount', 'hupiko' );
		}
		/* translators: %s: kademe başlığı (örn. 7 Al 5 Öde) */
		return $off < 100 ? $title : sprintf( __( '%s discount', 'hupiko' ), $title );
	}

	private static function deal_pools() {
		$pools  = array();
		$shares = array();
		if ( ! WC()->cart ) {
			return $pools;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			$line = self::line_view( $item );
			if ( ! $line ) {
				continue;
			}
			foreach ( $line['offs'] as $source => $amount ) {
				if ( 'deal' !== $source ) {
					$pk = '~' . $source;
					if ( ! isset( $shares[ $pk ] ) ) {
						$shares[ $pk ] = array(
							'label'  => self::share_label( $source ),
							'amount' => 0.0,
						);
					}
					$shares[ $pk ]['amount'] += $amount;
					continue;
				}
				$gid = (string) ( $item['hupiko_bundle']['group'] ?? '' );
				if ( ! isset( $pools[ $gid ] ) ) {
					$pf            = self::payfor_tier_from_meta( $item );
					$pools[ $gid ] = array(
						'label'  => self::deal_label( $pf ? self::tier_title( $pf ) : '', $pf ? self::payfor_off( $pf ) : 100 ),
						'amount' => 0.0,
					);
				}
				$pools[ $gid ]['amount'] += $amount;
			}
		}
		ksort( $shares );
		return array_filter(
			$pools + $shares,
			function ( $p ) {
				return $p['amount'] >= 0.005;
			}
		);
	}

	public static function deal_totals_open() {
		self::$deal_totals     = true;
		self::$deal_rows_shown = false;
	}

	public static function deal_totals_close() {
		self::$deal_totals     = false;
		self::$deal_rows_shown = false;
	}

	public static function deal_list_subtotal( $html, $compound, $cart ) {
		if ( ! self::$deal_totals || $compound || ! $cart instanceof WC_Cart ) {
			return $html;
		}
		$off = array_sum( array_column( self::deal_pools(), 'amount' ) );
		if ( $off < 0.005 ) {
			return $html;
		}
		$sub = (float) $cart->get_subtotal();
		if ( $cart->display_prices_including_tax() ) {
			$sub += (float) $cart->get_subtotal_tax();
		}
		return wc_price( $sub + $off ) . self::price_suffix( $html );
	}

	private static function price_suffix( $html ) {
		$pos = strpos( (string) $html, '<small' );
		return false === $pos ? '' : ' ' . substr( (string) $html, $pos );
	}

	public static function deal_rows() {
		if ( ! self::$deal_totals || self::$deal_rows_shown ) {
			return;
		}
		$pools = self::deal_pools();
		if ( ! $pools ) {
			return;
		}
		self::$deal_rows_shown = true;
		foreach ( $pools as $p ) {
			?>
			<tr class="hupiko-deal-discount">
				<th><?php echo esc_html( $p['label'] ); ?></th>
				<td data-title="<?php echo esc_attr( $p['label'] ); ?>">-<?php echo wp_kses_post( wc_price( $p['amount'] ) ); ?></td>
			</tr>
			<?php
		}
	}

	public static function deal_minicart_note() {
		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}
		foreach ( self::deal_pools() as $p ) {
			echo '<p class="hupiko-minicart-deal">' . wp_kses_post(
				sprintf(
					/* translators: 1: indirim adı (örn. 7 Al 5 Öde indirimi), 2: tutar */
					__( '%1$s applied: -%2$s', 'hupiko' ),
					esc_html( $p['label'] ),
					wc_price( $p['amount'] )
				)
			) . '</p>';
		}
	}

	private static function deal_order_line( $item, $tax_display ) {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return null;
		}
		$points = array();
		$unit   = 0.0;
		if ( 'payfor' === $item->get_meta( '_hupiko_bundle_mode' ) ) {
			$base = (float) $item->get_meta( '_hupiko_bundle_base_price' );
			$u    = (float) $item->get_meta( '_hupiko_bundle_unit_price' );
			if ( $base > 0 && $u > 0 && $base > $u + 0.005 ) {
				$points['deal'] = $base;
				$unit           = $u;
			}
		}
		$share = json_decode( (string) $item->get_meta( '_hupiko_share' ), true );
		if ( is_array( $share ) && ! empty( $share['steps'] ) && is_array( $share['steps'] ) && (float) ( $share['unit'] ?? 0 ) > 0 ) {
			foreach ( $share['steps'] as $source => $pre ) {
				$points[ (string) $source ] = (float) $pre;
			}
			$unit = (float) $share['unit'];
		}
		if ( ! $points || $unit <= 0 ) {
			return null;
		}
		$dec     = wc_get_price_decimals();
		$charged = round( (float) $item->get_subtotal(), $dec );
		if ( 'incl' === $tax_display ) {
			$charged += (float) $item->get_subtotal_tax();
		}
		return self::chain_offs(
			array_map(
				function ( $price ) use ( $charged, $unit, $dec ) {
					return round( $charged * $price / $unit, $dec );
				},
				$points
			),
			$charged
		);
	}

	public static function deal_order_line_subtotal( $subtotal, $item, $order ) {
		$line = self::deal_order_line( $item, get_option( 'woocommerce_tax_display_cart' ) );
		if ( ! $line || ! $order instanceof WC_Order ) {
			return $subtotal;
		}
		return wc_price( $line['list'], array( 'currency' => $order->get_currency() ) ) . self::price_suffix( $subtotal );
	}

	public static function deal_order_totals( $rows, $order, $tax_display ) {
		if ( ! $order instanceof WC_Order || ! isset( $rows['cart_subtotal'] ) ) {
			return $rows;
		}
		$tax_display = $tax_display ? $tax_display : get_option( 'woocommerce_tax_display_cart' );
		$deals       = array();
		$shares      = array();
		$total_off   = 0.0;
		$sub         = 0.0;
		foreach ( $order->get_items() as $item ) {
			$sub += round( (float) $item->get_subtotal(), wc_get_price_decimals() ) + ( 'incl' === $tax_display ? (float) $item->get_subtotal_tax() : 0.0 );
			$line = self::deal_order_line( $item, $tax_display );
			if ( ! $line ) {
				continue;
			}
			foreach ( $line['offs'] as $source => $amount ) {
				if ( 'deal' === $source ) {
					$off   = $item->get_meta( '_hupiko_bundle_off' );
					$label = self::deal_label( (string) $item->get_meta( self::META_DEAL ), '' !== $off ? (int) $off : 100 );
					$deals[ $label ] = ( $deals[ $label ] ?? 0.0 ) + $amount;
				} else {
					$label            = self::share_label( $source );
					$shares[ $label ] = ( $shares[ $label ] ?? 0.0 ) + $amount;
				}
				$total_off += $amount;
			}
		}
		$deals = array_filter(
			$deals + $shares,
			function ( $amount ) {
				return $amount >= 0.005;
			}
		);
		if ( ! $deals ) {
			return $rows;
		}
		$currency                       = array( 'currency' => $order->get_currency() );
		$rows['cart_subtotal']['value'] = wc_price( $sub + $total_off, $currency ) . self::price_suffix( $rows['cart_subtotal']['value'] );

		$out = array();
		foreach ( $rows as $key => $row ) {
			$out[ $key ] = $row;
			if ( 'cart_subtotal' !== $key ) {
				continue;
			}
			$n = 0;
			foreach ( $deals as $label => $amount ) {
				$out[ 'hupiko_deal_' . ( $n++ ) ] = array(
					'label' => $label . ':',
					'value' => '-' . wc_price( $amount, $currency ),
				);
			}
		}
		return $out;
	}

	public static function on_item_removed( $cart_item_key, $cart ) {
		if ( self::$internal_removal || empty( $cart->cart_contents ) ) {
			return;
		}
		$item = isset( $cart->removed_cart_contents[ $cart_item_key ] ) ? $cart->removed_cart_contents[ $cart_item_key ] : null;

		if ( $item && 'item' === self::item_role( $item ) && WC()->session ) {
			WC()->session->set( 'hupiko_bundles_quiet_tier', 1 );
		}
	}

	public static function hide_internal_item_meta( $formatted_meta ) {
		foreach ( (array) $formatted_meta as $id => $m ) {
			if ( isset( $m->key ) && 0 === strpos( (string) $m->key, '_hupiko_' ) ) {
				unset( $formatted_meta[ $id ] );
			}
		}
		return $formatted_meta;
	}

	public static function hidden_item_meta_keys( $keys ) {
		return array_merge( (array) $keys, array(
			'_hupiko_bundle_group',
			'_hupiko_bundle_tier',
			'_hupiko_bundle_role',
			'_hupiko_bundle_mode',
			'_hupiko_bundle_chunks',
			'_hupiko_bundle_off',
			'_hupiko_bundle_rule',
			'_hupiko_bundle_regular_price',
			'_hupiko_bundle_base_price',
			'_hupiko_bundle_unit_price',
			'_hupiko_bundle_unlock',
			'_hupiko_share',
			'_hupiko_campaign_rule',
			'_hupiko_campaign_label',
			'_hupiko_campaign_percent',

			'_hupiko_line_regular_price',
			'_hupiko_line_catalog_price',
			'_hupiko_line_campaign_price',
		) );
	}

	public static function display_meta_key( $display_key, $meta = null ) {
		$key = is_object( $meta ) && isset( $meta->key ) ? (string) $meta->key : '';
		if ( self::META_DEAL === $key ) {
			return __( 'Deal', 'hupiko' );
		}
		if ( self::META_GIFT === $key ) {
			return __( 'Gift', 'hupiko' );
		}
		return $display_key;
	}

	public static function order_meta_text( $text ) {
		return (string) preg_replace( '/%(?=[0-9A-Fa-f]{2})/', "%\u{2060}", (string) $text );
	}

	public static function order_line_item_meta( $item, $cart_item_key, $values ) {

		if ( ! empty( $values['hupiko_share']['steps'] ) && isset( $values['data'] ) && $values['data'] instanceof WC_Product ) {
			$item->add_meta_data( '_hupiko_share', wp_json_encode( array(
				'steps' => array_map( 'wc_format_decimal', (array) $values['hupiko_share']['steps'] ),
				'unit'  => wc_format_decimal( (float) $values['data']->get_price() ),
			) ) );
		}
		$role = self::item_role( $values );
		if ( 'unlock' === $role ) {
			$item->add_meta_data( '_hupiko_bundle_unlock', (float) $values['hupiko_bundle_unlock']['amount'] );
			$item->add_meta_data( self::META_GIFT, __( 'Unlocked by the cart total', 'hupiko' ) );
			return;
		}
		if ( 'item' !== $role ) {
			return;
		}
		$b = $values['hupiko_bundle'];
		$item->add_meta_data( '_hupiko_bundle_group', $b['group'] );
		$item->add_meta_data( '_hupiko_bundle_tier', (int) $b['tier'] );
		$item->add_meta_data( '_hupiko_bundle_role', $role );

		$rule = self::item_rule( $values );
		if ( $rule ) {
			$item->add_meta_data( '_hupiko_bundle_rule', (int) $rule['id'] );
		}

		if ( 'fixed' === ( $b['mode'] ?? '' ) ) {

			$item->add_meta_data( '_hupiko_bundle_mode', 'fixed' );
		}
		if ( 'payfor' === ( $b['mode'] ?? '' ) ) {
			$item->add_meta_data( '_hupiko_bundle_mode', 'payfor' );

			if ( ! empty( $b['chunks'] ) && is_array( $b['chunks'] ) ) {
				$item->add_meta_data( '_hupiko_bundle_chunks', wp_json_encode( array_map( 'intval', $b['chunks'] ) ) );
			}

			$pf = self::payfor_tier_from_meta( $values );
			if ( $pf && self::payfor_off( $pf ) < 100 ) {
				$item->add_meta_data( '_hupiko_bundle_off', self::payfor_off( $pf ) );
			}
		}

		$fresh = wc_get_product( ! empty( $values['variation_id'] ) ? $values['variation_id'] : $values['product_id'] );
		if ( $fresh ) {
			$item->add_meta_data( '_hupiko_bundle_regular_price', (string) $fresh->get_regular_price() );
			$base = self::line_base_price( $values, $fresh );
			$item->add_meta_data( '_hupiko_bundle_base_price', wc_format_decimal( (float) $base ) );
		}
		if ( isset( $values['data'] ) && $values['data'] instanceof WC_Product ) {
			$item->add_meta_data( '_hupiko_bundle_unit_price', wc_format_decimal( (float) $values['data']->get_price() ) );
		}

		if ( (int) $b['tier'] > 1 ) {

			$pf = self::payfor_tier_from_meta( $values );
			$item->add_meta_data( self::META_DEAL, self::order_meta_text( $pf ? self::tier_title( $pf ) : sprintf( /* translators: %d: adet */ __( '%d unit deal', 'hupiko' ), (int) $b['tier'] ) ) );
		}
	}

	public static function admin_assets( $hook ) {
		if ( 'woocommerce_page_' . Hupiko_Settings::SLUG !== $hook ) {
			return;
		}

		wp_enqueue_script( 'wc-enhanced-select' );
		wp_enqueue_style( 'woocommerce_admin_styles' );

		wp_enqueue_script( 'jquery-ui-sortable' );
	}

	public static function allowed_html() {
		static $allowed = null;
		if ( null === $allowed ) {
			$allowed                      = wp_kses_allowed_html( 'post' );
			$allowed['bdi']               = array();
			$allowed['span']['translate'] = true;
			foreach ( array( 'srcset', 'sizes', 'decoding', 'fetchpriority' ) as $attr ) {
				$allowed['img'][ $attr ] = true;
			}
		}
		return $allowed;
	}

	public static function echo_attrs( $attrs ) {
		if ( ! preg_match_all( '/\s*([a-zA-Z0-9_:.-]+)(?:="([^"]*)")?/', (string) $attrs, $m, PREG_SET_ORDER ) ) {
			return;
		}
		foreach ( $m as $attr ) {
			echo ' ' . esc_attr( $attr[1] );
			if ( isset( $attr[2] ) ) {
				echo '="' . esc_attr( $attr[2] ) . '"';
			}
		}
	}

	private static function requires_attr( $value ) {
		$requires = '';
		foreach ( (array) ( $value['custom_attributes'] ?? array() ) as $attr => $attr_value ) {
			if ( 0 === strpos( $attr, 'data-hupiko-' ) ) {
				$requires .= ' ' . esc_attr( $attr ) . '="' . esc_attr( $attr_value ) . '"';
			}
		}
		return $requires;
	}

	public static function print_panel_script() {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		$inline_js = <<<'HUPIKOJS'
		( function () {
			if ( window.hupikoTierCardsBound ) {
				return;
			}
			window.hupikoTierCardsBound = true;
			document.addEventListener( 'click', function ( e ) {
				var add = e.target.closest ? e.target.closest( '.hupiko-tier-add' ) : null;
				if ( add ) {
					e.preventDefault();
					var wrap  = add.closest( '.hupiko-tier-cards-wrap' );
					var list  = wrap.querySelector( '.hupiko-tier-cards' );
					var tpl   = wrap.querySelector( '.hupiko-tier-template' );
					var max   = parseInt( wrap.getAttribute( 'data-max' ), 10 ) || 8;
					var cards = list.querySelectorAll( '.hupiko-tier-card' );
					if ( ! tpl || cards.length >= max ) {
						return;
					}
					var next = 0;
					Array.prototype.forEach.call( cards, function ( c ) {
						next = Math.max( next, ( parseInt( c.getAttribute( 'data-index' ), 10 ) || 0 ) + 1 );
					} );
					var holder = document.createElement( 'div' );
					holder.innerHTML = tpl.innerHTML.replace( /__INDEX__/g, String( next ) );
					list.appendChild( holder.firstElementChild );
					if ( list.querySelectorAll( '.hupiko-tier-card' ).length >= max ) {
						add.disabled = true;
					}
					return;
				}
				var rm = e.target.closest ? e.target.closest( '.hupiko-tier-remove' ) : null;
				if ( rm ) {
					e.preventDefault();
					var w = rm.closest( '.hupiko-tier-cards-wrap' );
					rm.closest( '.hupiko-tier-card' ).remove();
					var btn = w && w.querySelector( '.hupiko-tier-add' );
					if ( btn ) {
						btn.disabled = false;
					}
				}
			} );
		} )();
HUPIKOJS;
		wp_print_inline_script_tag( $inline_js );
	}

	public static function render_tag_search_field( $value ) {
		$selected = array_filter( array_map( 'absint', (array) get_option( $value['id'], array() ) ) );
		$requires = '';
		foreach ( (array) ( $value['custom_attributes'] ?? array() ) as $attr => $attr_value ) {
			if ( 0 === strpos( $attr, 'data-hupiko-' ) ) {
				$requires .= ' ' . esc_attr( $attr ) . '="' . esc_attr( $attr_value ) . '"';
			}
		}
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><label for="<?php echo esc_attr( $value['id'] ); ?>"><?php echo esc_html( $value['title'] ); ?></label></th>
			<td class="forminp">
				<select class="wc-taxonomy-term-search" multiple="multiple" id="<?php echo esc_attr( $value['id'] ); ?>" name="<?php echo esc_attr( $value['id'] ); ?>[]"
					style="width:100%;max-width:480px;" data-placeholder="<?php echo esc_attr__( 'Search for a tag…', 'hupiko' ); ?>"
					data-taxonomy="product_tag" data-return_id="1" data-minimum_input_length="2"<?php self::echo_attrs( $requires ); ?>>
					<?php foreach ( $selected as $term_id ) :
						$term = get_term( $term_id, 'product_tag' );
						if ( ! $term || is_wp_error( $term ) ) {
							continue;
						}
						?>
						<option value="<?php echo (int) $term_id; ?>" selected><?php echo esc_html( $term->name ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( ! empty( $value['desc'] ) ) : ?>
					<p class="description"><?php echo wp_kses_post( $value['desc'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public static function sanitize_exclude_tags( $sanitized, $option, $raw_value ) {
		$clean = array();
		foreach ( array_filter( array_map( 'absint', (array) $raw_value ) ) as $term_id ) {
			$term = get_term( $term_id, 'product_tag' );
			if ( $term && ! is_wp_error( $term ) ) {
				$clean[] = $term_id;
			}
		}
		return $clean;
	}

	public static function render_rules_field( $value ) {
		self::print_panel_script();
		Hupiko_Rule_Accordion::render_field( array(
			'post_ns'     => 'hupiko_rules',
			'ui_field'    => 'hupiko_bundles_rules_ui',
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
			'anchor'      => 'bundle',
			'name_desc'   => __( 'Shown in the panel title, e.g. "Notebooks 2+1".', 'hupiko' ),
			'has_tags'    => true,
			'scope_desc'  => __( 'With "Selected categories" the rule runs only on products in the categories you pick; with "Selected tags" only on products carrying one of the tags you pick.', 'hupiko' ),
			'body'        => array( __CLASS__, 'render_rule_body' ),
		) );
	}

	public static function new_rule_tiers() {
		return array(
			'rows'    => array(
				array( 'qty' => 2, 'mode' => 'percent', 'percent' => 0, 'pay' => 0, 'price' => '' ),
			),
			'default' => -1,
		);
	}

	private static function scope_price_range( $p ) {
		global $wpdb;
		if ( empty( $wpdb->wc_product_meta_lookup ) ) {
			return null;
		}
		$scope = (string) get_option( $p . 'scope', 'cats' );
		$join  = '';
		if ( 'all' !== $scope ) {
			$taxonomy = 'tags' === $scope ? 'product_tag' : 'product_cat';
			$terms    = 'tags' === $scope
				? array_filter( array_map( 'absint', (array) get_option( $p . 'tags', array() ) ) )
				: self::expand_with_children( (array) get_option( $p . 'cats', array() ) );
			$tt_ids   = array();
			foreach ( $terms as $term_id ) {
				$term = get_term( (int) $term_id, $taxonomy );
				if ( $term && ! is_wp_error( $term ) ) {
					$tt_ids[] = (int) $term->term_taxonomy_id;
				}
			}
			if ( ! $tt_ids ) {
				return null;
			}
			$join = $wpdb->prepare( " INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = l.product_id AND tr.term_taxonomy_id IN (" . implode( ',', array_fill( 0, count( $tt_ids ), '%d' ) ) . ')', $tt_ids ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholder listesi, değerler prepare'de.
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names from $wpdb; $join is built with prepare() above.
		$row = $wpdb->get_row( "SELECT MIN(l.min_price) AS mn, MAX(l.max_price) AS mx, COUNT(DISTINCT l.product_id) AS c FROM {$wpdb->wc_product_meta_lookup} l INNER JOIN {$wpdb->posts} po ON po.ID = l.product_id AND po.post_type = 'product' AND po.post_status = 'publish'{$join} WHERE l.max_price > 0", ARRAY_A );
		if ( ! $row || empty( $row['c'] ) ) {
			return null;
		}
		return array( 'min' => (float) $row['mn'], 'max' => (float) $row['mx'], 'count' => (int) $row['c'] );
	}

	private static function show_attr( $modes, $current ) {
		return ' data-hupiko-show-mode="' . esc_attr( $modes ) . '"' . ( in_array( $current, explode( ' ', $modes ), true ) ? '' : ' hidden' );
	}

	public static function render_rule_body( $rid, $is_new, $p, $name ) {
		$saved        = $is_new ? array() : get_option( $p . 'tiers', array() );
		if ( is_array( $saved ) && ! empty( $saved['rows'] ) ) {
			$config = $saved;
		} elseif ( ! $is_new && ! ( is_array( $saved ) && array_key_exists( 'rows', $saved ) ) ) {
			$config = self::default_tiers();
		} else {
			$config = self::new_rule_tiers();
		}

		$rows    = array();
		$default = -1;
		foreach ( array_values( (array) $config['rows'] ) as $ri => $row ) {
			if ( absint( ( (array) $row )['qty'] ?? 0 ) < 2 ) {
				continue;
			}
			if ( (int) ( $config['default'] ?? -1 ) === $ri ) {
				$default = count( $rows );
			}
			$rows[] = (array) $row;
		}
		$config        = array( 'rows' => $rows, 'default' => $default );
		$mode          = $is_new ? 'percent' : self::rule_tier_mode( $config['rows'] );
		$payfor_repeat = $is_new ? false : hupiko_on( $p . 'payfor_repeat' );
		$guard         = $is_new ? '' : self::rule_coupon_guard_value( $rid );
		$requires     = Hupiko_Rule_Accordion::requires( $p . 'enabled' );
		$modes        = array(
			'percent' => __( 'Percent Off', 'hupiko' ),
			'payfor'  => __( 'Buy X, Pay Y', 'hupiko' ),
			'fixed'   => __( 'Fixed Price per Unit', 'hupiko' ),
		);

		$tax_note = '';
		if ( wc_tax_enabled() ) {
			$tax_note = ' ' . ( wc_prices_include_tax()
				? __( 'Enter it like your product prices (VAT included).', 'hupiko' )
				: __( 'Enter it like your product prices (VAT excluded).', 'hupiko' ) );
		}
		$range = $is_new ? null : self::scope_price_range( $p );
		?>
		<div class="hupiko-tt-rule" data-rule-mode="<?php echo esc_attr( $mode ); ?>">
		<?php Hupiko_Rule_Accordion::field_open( __( 'Discount Type', 'hupiko' ) ); ?>
			<select class="hupiko-tt-rulemode" id="<?php echo esc_attr( $p . 'tier_mode' ); ?>" name="<?php echo esc_attr( $name ); ?>[tier_mode]"<?php self::echo_attrs( $requires ); ?>>
				<?php foreach ( $modes as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $mode, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
				<?php if ( 'mixed' === $mode ) : ?>
					<option value="mixed" selected><?php echo esc_html__( 'Per tier (mixed)', 'hupiko' ); ?></option>
				<?php endif; ?>
			</select>
			<p class="description"<?php self::echo_attrs( self::show_attr( 'percent', $mode ) ); ?>><?php echo esc_html__( 'Each unit gets a percentage off. Example: 3 units at 20% off.', 'hupiko' ); ?></p>
			<p class="description"<?php self::echo_attrs( self::show_attr( 'payfor', $mode ) ); ?>><?php echo esc_html__( 'The lowest-priced items in the cart get the discount: free (Buy 4, Pay for 3) or a percentage (30% off the 2nd item).', 'hupiko' ); ?></p>
			<p class="description"<?php self::echo_attrs( self::show_attr( 'fixed', $mode ) ); ?>><?php echo esc_html( __( 'Every unit costs the tier price. Example: 2 units at 100 TL each. A product already cheaper than that keeps its own price.', 'hupiko' ) . $tax_note ); ?></p>
			<?php if ( 'mixed' === $mode ) : ?>
				<p class="hupiko-rule-status-note"<?php self::echo_attrs( self::show_attr( 'mixed', $mode ) ); ?>><?php echo esc_html__( 'The tiers use different discount types. Pick one type in the "Discount Type" field to convert them; check each tier\'s value before saving.', 'hupiko' ); ?></p>
			<?php endif; ?>
		<?php Hupiko_Rule_Accordion::field_close(); ?>

		<?php Hupiko_Rule_Accordion::field_open( __( 'Deal tiers', 'hupiko' ) ); ?>
			<?php self::render_tiers_panels( $name . '[tiers]', $config, $requires, $mode ); ?>
			<?php if ( $range && $range['max'] - $range['min'] > 0.004 ) : ?>
				<p class="description hupiko-tt-range"<?php self::echo_attrs( self::show_attr( 'fixed', $mode ) ); ?>><?php echo esc_html( sprintf(
					/* translators: 1: en düşük fiyat, 2: en yüksek fiyat */
					__( 'Products in this rule cost between %1$s and %2$s. Products cheaper than the fixed price get no discount.', 'hupiko' ),
					hupiko_money( $range['min'] ),
					hupiko_money( $range['max'] )
				) ); ?></p>
			<?php endif; ?>
		<?php Hupiko_Rule_Accordion::field_close( __( 'Each tier becomes a card on the product page; the single-unit card is always shown. The default tier opens selected and gets a "Most Preferred" label; with no default, the single-unit card opens selected.', 'hupiko' ) ); ?>

		<?php  ?>
		<div<?php self::echo_attrs( self::show_attr( 'payfor mixed', $mode ) ); ?>>
		<?php Hupiko_Rule_Accordion::field_open( __( 'Deal repetition', 'hupiko' ) ); ?>
			<label class="hupiko-rule-toggle">
				<input type="checkbox" id="<?php echo esc_attr( $p . 'payfor_repeat' ); ?>" name="<?php echo esc_attr( $name ); ?>[payfor_repeat]" value="1"
					<?php checked( $payfor_repeat ); ?><?php self::echo_attrs( $requires ); ?>>
				<?php echo esc_html__( 'The tier may apply more than once as the cart quantity grows.', 'hupiko' ); ?>
			</label>
		<?php Hupiko_Rule_Accordion::field_close(
			__( 'Only the largest tier that fits applies. Example, Buy 5 Pay for 3 with 10 units: on = twice (4 free), off = once (2 free).', 'hupiko' )
		); ?>
		</div>

		<?php

		$guard_default = 'yes' === get_option( 'hupiko_bundles_coupon_guard', 'no' );
		$camp_link     = class_exists( 'Hupiko_Discounts_Hub' )
			? ' <a href="' . esc_url( Hupiko_Discounts_Hub::section_link( 'general', 'hupiko_campaigns_rules_section-description' ) ) . '" data-hupiko-target="hupiko_campaigns_rules_section-description">' . esc_html__( 'Campaign rules', 'hupiko' ) . '</a>'
			: '';
		?>
		<div class="hupiko-rule-combine">
			<span class="hupiko-rule-label hupiko-rule-combine-title"><?php echo esc_html__( 'Combining', 'hupiko' ); ?></span>
			<?php Hupiko_Rule_Accordion::field_open( __( 'With campaigns', 'hupiko' ) ); ?>
				<p class="hupiko-rule-combine-text"<?php self::echo_attrs( self::show_attr( 'percent payfor mixed', $mode ) ); ?>><?php echo wp_kses_post( esc_html__( 'They do not stack: an item gets the tier price or the single-item campaign price, whichever is better for the customer. The campaign rule\'s "Apply to Buy More Pay Less too" box changes this.', 'hupiko' ) . $camp_link ); ?></p>
				<p class="hupiko-rule-combine-text"<?php self::echo_attrs( self::show_attr( 'fixed', $mode ) ); ?>><?php echo wp_kses_post( esc_html__( 'They do not stack: the customer pays the fixed price or the single-item campaign price, whichever is lower, even if the campaign applies to Buy More Pay Less too.', 'hupiko' ) . $camp_link ); ?></p>
			<?php Hupiko_Rule_Accordion::field_close(); ?>
			<?php Hupiko_Rule_Accordion::field_open( __( 'With coupons', 'hupiko' ) ); ?>
				<select id="<?php echo esc_attr( $p . 'coupon_guard' ); ?>" name="<?php echo esc_attr( $name ); ?>[coupon_guard]"<?php self::echo_attrs( $requires ); ?>>
					<option value="" <?php selected( $guard, '' ); ?>><?php echo esc_html( $guard_default
						? __( 'Default: percentage coupons skip the tier discount', 'hupiko' )
						: __( 'Default: coupons apply on top of the tier price', 'hupiko' ) ); ?></option>
					<option value="yes" <?php selected( $guard, 'yes' ); ?>><?php echo esc_html__( 'Percentage coupons do not discount this rule\'s items again', 'hupiko' ); ?></option>
					<option value="no" <?php selected( $guard, 'no' ); ?>><?php echo esc_html__( 'Coupons apply on top of the tier price', 'hupiko' ); ?></option>
				</select>
			<?php Hupiko_Rule_Accordion::field_close( __( 'Fixed-amount coupons always apply. The default is set under Buy More Pay Less Settings > Coupon guard.', 'hupiko' ) ); ?>
		</div>
		</div>
		<?php
	}

	private static function render_tiers_panels( $base, $config, $requires, $mode = 'percent' ) {
		$rows    = array_values( (array) $config['rows'] );
		$default = isset( $config['default'] ) ? (int) $config['default'] : -1;
		$symbol  = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
		self::print_tier_table_script();
		?>
			<div class="hupiko-tier-table-wrap" data-max="<?php echo (int) self::MAX_TIERS; ?>"
				data-rule-mode="<?php echo esc_attr( $mode ); ?>"
				data-currency="<?php echo esc_attr( $symbol ); ?>"
				data-t-percent="<?php echo esc_attr__( '{qty} units → {v}% off', 'hupiko' ); ?>"
				data-t-payfor="<?php echo esc_attr__( 'Buy {qty}, Pay for {v}', 'hupiko' ); ?>"
				data-t-payoff="<?php echo esc_attr__( '{qty} units → {v}% off the cheapest {n}', 'hupiko' ); ?>"
				data-t-fixed="<?php echo esc_attr__( '{qty} units → {v} each', 'hupiko' ); ?>"
				data-t-none="<?php echo esc_attr__( '{qty} units → no discount', 'hupiko' ); ?>">
				<table class="hupiko-tier-table">
					<thead>
						<tr>
							<th class="hupiko-tt-center" scope="col"><?php echo esc_html__( 'Units', 'hupiko' ); ?></th>
							<th class="hupiko-tt-center" scope="col">
								<span data-for-mode="percent"><?php echo esc_html__( 'Discount', 'hupiko' ); ?></span>
								<span data-for-mode="payfor"><?php echo esc_html__( 'Discount', 'hupiko' ); ?></span>
								<span data-for-mode="fixed"><?php echo esc_html__( 'Unit price', 'hupiko' ); ?></span>
								<span data-for-mode="mixed"><?php echo esc_html__( 'Discount', 'hupiko' ); ?></span>
							</th>
							<th class="hupiko-tt-center hupiko-tt-check" scope="col"><?php echo esc_html__( 'Default', 'hupiko' ); ?></th>
							<th class="hupiko-tt-remove-cell" scope="col"><span class="screen-reader-text"><?php echo esc_html__( 'Remove this tier', 'hupiko' ); ?></span></th>
						</tr>
					</thead>
					<?php foreach ( $rows as $i => $row ) :
						self::render_tier_row( $base, $i, (array) $row, $default, $requires, $mode );
					endforeach; ?>
				</table>
				<?php  ?>
				<template class="hupiko-tt-template"><?php self::render_tier_row( $base, '__INDEX__', array(), -1, $requires, 'mixed' === $mode ? 'percent' : $mode ); ?></template>
				<button type="button" class="button hupiko-tt-add"<?php disabled( count( $rows ) >= self::MAX_TIERS ); ?>><?php echo esc_html__( '+ Add tier', 'hupiko' ); ?></button>
			</div>
		<?php
	}

	private static function tier_row_summary( $row ) {
		$qty  = absint( $row['qty'] ?? 0 );
		$mode = in_array( $row['mode'] ?? '', self::TIER_MODES, true ) ? $row['mode'] : 'percent';
		if ( $qty < 1 ) {
			return '';
		}
		$pct   = (int) ( $row['percent'] ?? 0 );
		$pay   = (int) ( $row['pay'] ?? 0 );
		$price = (float) ( $row['price'] ?? 0 );
		if ( 'payfor' === $mode && $pay >= 1 && $pay < $qty ) {
			$off = self::payfor_off( $row );
			if ( $off < 100 ) {
				return strtr( __( '{qty} units → {v}% off the cheapest {n}', 'hupiko' ), array( '{qty}' => $qty, '{v}' => $off, '{n}' => $qty - $pay ) );
			}
			return strtr( __( 'Buy {qty}, Pay for {v}', 'hupiko' ), array( '{qty}' => $qty, '{v}' => $pay ) );
		}
		if ( 'fixed' === $mode && $price > 0 ) {
			return strtr( __( '{qty} units → {v} each', 'hupiko' ), array( '{qty}' => $qty, '{v}' => hupiko_money( $price ) ) );
		}
		if ( 'percent' === $mode && $pct > 0 ) {
			return strtr( __( '{qty} units → {v}% off', 'hupiko' ), array( '{qty}' => $qty, '{v}' => $pct ) );
		}
		return strtr( __( '{qty} units → no discount', 'hupiko' ), array( '{qty}' => $qty ) );
	}

	private static function render_tier_row( $base, $i, $row, $default, $requires, $rule_mode = 'percent' ) {
		$name       = esc_attr( $base ) . '[rows][' . $i . ']';
		$is_tpl     = ! is_int( $i );
		$qty        = $is_tpl ? '' : absint( $row['qty'] ?? 0 );
		$is_default = ! $is_tpl && (int) $default === $i;

		$mode       = $is_tpl ? $rule_mode : ( in_array( $row['mode'] ?? '', self::TIER_MODES, true ) ? $row['mode'] : 'percent' );
		$pay        = (int) ( $row['pay'] ?? 0 );
		$off        = self::payfor_off( $row );
		$off_kind   = $off < 100 ? 'pct' : 'free';
		$price      = (float) ( $row['price'] ?? 0 );
		$summary    = $is_tpl ? '' : self::tier_row_summary( array( 'mode' => $mode ) + $row );
		$symbol     = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
		?>
		<tbody class="hupiko-tt-row" data-index="<?php echo esc_attr( $i ); ?>">
			<tr class="hupiko-tt-main">
				<td class="hupiko-tt-center">
					<input type="number" min="2" step="1" class="hupiko-tt-qty"<?php self::echo_attrs( $requires ); ?>
						name="<?php echo esc_attr( $name ); ?>[qty]"
						aria-label="<?php echo esc_attr__( 'Units', 'hupiko' ); ?>"
						value="<?php echo esc_attr( $qty ); ?>">
				</td>
				<td class="hupiko-tt-center">
					<span class="hupiko-tt-discount" data-mode="<?php echo esc_attr( $mode ); ?>" data-currency="<?php echo esc_attr( $symbol ); ?>">
						<select class="hupiko-tt-mode"<?php self::echo_attrs( $requires ); ?>
							name="<?php echo esc_attr( $name ); ?>[mode]"
							aria-label="<?php echo esc_attr__( 'Discount Type', 'hupiko' ); ?>">
							<option value="percent"<?php selected( 'percent', $mode ); ?>><?php echo esc_html__( 'Percent Off', 'hupiko' ); ?></option>
							<option value="payfor"<?php selected( 'payfor', $mode ); ?>><?php echo esc_html__( 'Buy X, Pay Y', 'hupiko' ); ?></option>
							<option value="fixed"<?php selected( 'fixed', $mode ); ?>><?php echo esc_html__( 'Fixed Price per Unit', 'hupiko' ); ?></option>
						</select>
						<input type="number" min="0" max="99" step="1" class="hupiko-tt-percent"<?php self::echo_attrs( $requires ); ?>
							name="<?php echo esc_attr( $name ); ?>[percent]"
							aria-label="<?php echo esc_attr__( 'Discount %', 'hupiko' ); ?>"
							value="<?php echo esc_attr( ! $is_tpl && (int) ( $row['percent'] ?? 0 ) > 0 ? (int) $row['percent'] : '' ); ?>"
							placeholder="0">
						<?php  ?>
						<span class="hupiko-tt-pf" data-off-kind="<?php echo esc_attr( $off_kind ); ?>">
							<span class="hupiko-tt-unit"><?php echo esc_html__( 'cheapest', 'hupiko' ); ?></span>
							<input type="number" min="1" max="99" step="1" class="hupiko-tt-free"<?php self::echo_attrs( $requires ); ?>
								name="<?php echo esc_attr( $name ); ?>[free]"
								aria-label="<?php echo esc_attr__( 'Discounted items (cheapest)', 'hupiko' ); ?>"
								value="<?php echo esc_attr( $pay >= 1 && $qty > $pay ? $qty - $pay : '' ); ?>">
							<span class="hupiko-tt-unit"><?php echo esc_html__( 'items', 'hupiko' ); ?></span>
							<select class="hupiko-tt-offkind"<?php self::echo_attrs( $requires ); ?>
								name="<?php echo esc_attr( $name ); ?>[off_kind]"
								aria-label="<?php echo esc_attr__( 'Discount', 'hupiko' ); ?>">
								<option value="free"<?php selected( 'free', $off_kind ); ?>><?php echo esc_html_x( 'Free', 'deal tier discount', 'hupiko' ); ?></option>
								<option value="pct"<?php selected( 'pct', $off_kind ); ?>><?php echo esc_html__( '% Off', 'hupiko' ); ?></option>
							</select>
							<input type="number" min="1" max="99" step="1" class="hupiko-tt-off"<?php self::echo_attrs( $requires ); ?>
								name="<?php echo esc_attr( $name ); ?>[off]"
								aria-label="<?php echo esc_attr__( 'Discount %', 'hupiko' ); ?>"
								value="<?php echo esc_attr( $off < 100 ? $off : '' ); ?>">
						</span>
						<input type="number" min="0" step="0.01" class="hupiko-tt-price"<?php self::echo_attrs( $requires ); ?>
							name="<?php echo esc_attr( $name ); ?>[price]"
							aria-label="<?php echo esc_attr__( 'Unit price', 'hupiko' ); ?>"
							value="<?php echo esc_attr( $price > 0 ? wc_format_decimal( $price, wc_get_price_decimals(), true ) : '' ); ?>">
					</span>
				</td>
				<td class="hupiko-tt-center hupiko-tt-check">
					<?php  ?>
					<input type="checkbox" class="hupiko-tt-default" name="<?php echo esc_attr( $name ); ?>[default]" value="1"
						aria-label="<?php echo esc_attr__( 'Selected when the product page opens', 'hupiko' ); ?>"
						title="<?php echo esc_attr__( 'Selected when the product page opens', 'hupiko' ); ?>"
						<?php checked( $is_default ); ?><?php self::echo_attrs( $requires ); ?>>
				</td>
				<td class="hupiko-tt-remove-cell">
					<button type="button" class="hupiko-tt-remove" aria-label="<?php echo esc_attr__( 'Remove this tier', 'hupiko' ); ?>" title="<?php echo esc_attr__( 'Remove this tier', 'hupiko' ); ?>">&times;</button>
				</td>
			</tr>
			<tr class="hupiko-tt-sum">
				<td colspan="4"><span class="hupiko-tt-sum-text" aria-live="polite"><?php echo esc_html( $summary ); ?></span></td>
			</tr>
		</tbody>
		<?php
	}

	private static function print_tier_table_script() {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		$inline_js = <<<'HUPIKOJS'
		( function () {
			if ( window.hupikoTierTableBound ) {
				return;
			}
			window.hupikoTierTableBound = true;

			function money( value, symbol ) {
				var n   = Math.round( Math.abs( value ) * 100 ) / 100;
				var dec = Math.abs( n - Math.floor( n ) ) >= 0.005 ? 2 : 0;
				var parts = n.toFixed( dec ).split( '.' );
				var num = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, '.' ) + ( parts[ 1 ] ? ',' + parts[ 1 ] : '' );
				return ( value < 0 ? '-' : '' ) + num + ' ' + symbol;
			}
			function ruleBox( el ) {
				return el.closest ? el.closest( '.hupiko-tt-rule' ) : null;
			}
			function summarize( body, wrap ) {
				var out = body.querySelector( '.hupiko-tt-sum-text' );
				if ( ! out || ! wrap ) {
					return;
				}
				var val  = function ( cls ) { var i = body.querySelector( cls ); return i ? i.value : ''; };
				var qty  = parseInt( val( '.hupiko-tt-qty' ), 10 );
				var disc = body.querySelector( '.hupiko-tt-discount' );
				var mode = disc ? disc.getAttribute( 'data-mode' ) : 'percent';
				var t    = function ( k ) { return wrap.getAttribute( 'data-t-' + k ) || ''; };
				if ( isNaN( qty ) || qty < 1 ) {
					out.textContent = '';
					return;
				}
				var pct   = parseInt( val( '.hupiko-tt-percent' ), 10 ) || 0;
				var free  = parseInt( val( '.hupiko-tt-free' ), 10 ) || 0;
				var pay   = free >= 1 && free < qty ? qty - free : 0;
				var isPct = 'pct' === val( '.hupiko-tt-offkind' );
				var off   = isPct ? ( parseInt( val( '.hupiko-tt-off' ), 10 ) || 0 ) : 100;
				var price = parseFloat( String( val( '.hupiko-tt-price' ) ).replace( ',', '.' ) ) || 0;
				var text;
				if ( 'payfor' === mode && pay >= 1 && off >= 1 && off < 100 ) {
					text = t( 'payoff' ).replace( '{qty}', qty ).replace( '{v}', off ).replace( '{n}', free );
				} else if ( 'payfor' === mode && pay >= 1 && off >= 100 ) {
					text = t( 'payfor' ).replace( '{qty}', qty ).replace( '{v}', pay );
				} else if ( 'fixed' === mode && price > 0 ) {
					text = t( 'fixed' ).replace( '{qty}', qty ).replace( '{v}', money( price, wrap.getAttribute( 'data-currency' ) || '' ) );
				} else if ( 'percent' === mode && pct > 0 ) {
					text = t( 'percent' ).replace( '{qty}', qty ).replace( '{v}', pct );
				} else {
					text = t( 'none' ).replace( '{qty}', qty );
				}
				out.textContent = text;
			}
			function summarizeAll( wrap ) {
				if ( ! wrap ) {
					return;
				}
				Array.prototype.forEach.call( wrap.querySelectorAll( '.hupiko-tt-row' ), function ( b ) {
					summarize( b, wrap );
				} );
			}
			function applyMode( rule, mode, syncRows ) {
				if ( ! rule ) {
					return;
				}
				rule.setAttribute( 'data-rule-mode', mode );
				var wrap = rule.querySelector( '.hupiko-tier-table-wrap' );
				if ( wrap ) {
					wrap.setAttribute( 'data-rule-mode', mode );
					if ( syncRows && 'mixed' !== mode ) {
						Array.prototype.forEach.call( wrap.querySelectorAll( '.hupiko-tt-row' ), function ( b ) {
							var sel = b.querySelector( '.hupiko-tt-mode' );
							var box = b.querySelector( '.hupiko-tt-discount' );
							if ( sel ) {
								sel.value = mode;
							}
							if ( box ) {
								box.setAttribute( 'data-mode', mode );
							}
						} );
					}
				}
				Array.prototype.forEach.call( rule.querySelectorAll( '[data-hupiko-show-mode]' ), function ( el ) {
					var list = ( el.getAttribute( 'data-hupiko-show-mode' ) || '' ).split( ' ' );
					el.hidden = -1 === list.indexOf( mode );
				} );
				summarizeAll( wrap );
			}
			function boot() {
				Array.prototype.forEach.call( document.querySelectorAll( '.hupiko-tt-rule' ), function ( rule ) {
					applyMode( rule, rule.getAttribute( 'data-rule-mode' ) || 'percent', false );
				} );
			}
			if ( 'loading' === document.readyState ) {
				document.addEventListener( 'DOMContentLoaded', boot );
			} else {
				boot();
			}

			document.addEventListener( 'click', function ( e ) {
				var t = e.target;
				var add = t.closest ? t.closest( '.hupiko-tt-add' ) : null;
				if ( add ) {
					e.preventDefault();
					var wrap  = add.closest( '.hupiko-tier-table-wrap' );
					var table = wrap ? wrap.querySelector( '.hupiko-tier-table' ) : null;
					var tpl   = wrap ? wrap.querySelector( '.hupiko-tt-template' ) : null;
					var max   = parseInt( wrap && wrap.getAttribute( 'data-max' ), 10 ) || 8;
					if ( ! table || ! tpl ) {
						return;
					}
					var rows = table.querySelectorAll( '.hupiko-tt-row' );
					if ( rows.length >= max ) {
						return;
					}
					var next = 0;
					Array.prototype.forEach.call( rows, function ( r ) {
						next = Math.max( next, ( parseInt( r.getAttribute( 'data-index' ), 10 ) || 0 ) + 1 );
					} );
					var html   = tpl.innerHTML.replace( /__INDEX__/g, String( next ) );
					var parser = document.createElement( 'table' );
					parser.innerHTML = html;
					var newRow = parser.querySelector( '.hupiko-tt-row' );
					if ( ! newRow ) {
						return;
					}
					var mode = wrap.getAttribute( 'data-rule-mode' ) || 'percent';
					var rmode = 'mixed' === mode ? 'percent' : mode;
					var sel = newRow.querySelector( '.hupiko-tt-mode' );
					var box = newRow.querySelector( '.hupiko-tt-discount' );
					if ( sel ) {
						sel.value = rmode;
					}
					if ( box ) {
						box.setAttribute( 'data-mode', rmode );
					}
					Array.prototype.forEach.call( newRow.querySelectorAll( '[data-hupiko-show-mode]' ), function ( el ) {
						el.hidden = -1 === ( el.getAttribute( 'data-hupiko-show-mode' ) || '' ).split( ' ' ).indexOf( mode );
					} );
					table.appendChild( newRow );
					summarize( newRow, wrap );
					if ( table.querySelectorAll( '.hupiko-tt-row' ).length >= max ) {
						add.disabled = true;
					}
					var first = newRow.querySelector( '.hupiko-tt-qty' );
					if ( first ) {
						first.focus();
					}
					return;
				}
				var rm = t.closest ? t.closest( '.hupiko-tt-remove' ) : null;
				if ( rm ) {
					e.preventDefault();
					var w   = rm.closest( '.hupiko-tier-table-wrap' );
					var row = rm.closest( '.hupiko-tt-row' );
					if ( row && row.parentNode ) {
						row.parentNode.removeChild( row );
					}
					var btn = w && w.querySelector( '.hupiko-tt-add' );
					if ( btn ) {
						btn.disabled = false;
					}
				}
			} );
			document.addEventListener( 'change', function ( e ) {
				var el = e.target;
				if ( ! el || ! el.closest ) {
					return;
				}
				if ( el.classList.contains( 'hupiko-tt-rulemode' ) ) {
					applyMode( ruleBox( el ), el.value, true );
					return;
				}
				if ( el.classList.contains( 'hupiko-tt-default' ) ) {
					if ( el.checked ) {
						var tw = el.closest( '.hupiko-tier-table-wrap' );
						Array.prototype.forEach.call( tw ? tw.querySelectorAll( '.hupiko-tt-default' ) : [], function ( other ) {
							if ( other !== el && other.checked ) {
								other.checked = false;
								other.dispatchEvent( new Event( 'change', { bubbles: true } ) );
							}
						} );
					}
					return;
				}
				if ( el.classList.contains( 'hupiko-tt-offkind' ) ) {
					var pf = el.closest( '.hupiko-tt-pf' );
					if ( pf ) {
						pf.setAttribute( 'data-off-kind', el.value );
					}
					if ( 'pct' === el.value ) {
						var offIn = pf && pf.querySelector( '.hupiko-tt-off' );
						if ( offIn ) {
							offIn.focus();
						}
					}
				}
				var sel = el.closest( '.hupiko-tt-mode' );
				if ( sel ) {
					var box = sel.closest( '.hupiko-tt-discount' );
					if ( box ) {
						box.setAttribute( 'data-mode', sel.value );
					}
				}
				var b = el.closest( '.hupiko-tt-row' );
				if ( b ) {
					summarize( b, b.closest( '.hupiko-tier-table-wrap' ) );
				}
			} );
			document.addEventListener( 'input', function ( e ) {
				var b = e.target && e.target.closest ? e.target.closest( '.hupiko-tt-row' ) : null;
				if ( b ) {
					summarize( b, b.closest( '.hupiko-tier-table-wrap' ) );
				}
			} );
		} )();
HUPIKOJS;
		wp_print_inline_script_tag( $inline_js );
	}

	public static function sanitize_tiers( $sanitized, $option, $raw_value, $force_mode = '' ) {
		$raw_rows = is_array( $raw_value ) && isset( $raw_value['rows'] ) ? (array) $raw_value['rows'] : array();

		$force_mode = in_array( $force_mode, self::TIER_MODES, true ) ? $force_mode : '';

		ksort( $raw_rows, SORT_NUMERIC );
		$rows        = array();
		$default_pos = null;
		$prev_qty    = 1;
		foreach ( $raw_rows as $row ) {
			if ( count( $rows ) >= self::MAX_TIERS ) {
				break;
			}
			$row     = (array) $row;
			$mode    = '' !== $force_mode ? $force_mode : ( in_array( $row['mode'] ?? '', self::TIER_MODES, true ) ? $row['mode'] : 'percent' );
			$percent = min( 99, max( 0, (int) ( $row['percent'] ?? 0 ) ) );
			$pay     = min( 99, max( 0, absint( $row['pay'] ?? 0 ) ) );

			$price   = max( 0.0, (float) wc_format_decimal( (string) ( $row['price'] ?? '' ), wc_get_price_decimals() ) );
			$qty     = absint( $row['qty'] ?? 0 );

			$has_free = array_key_exists( 'free', $row );
			$free     = $has_free ? min( 99, absint( $row['free'] ) ) : 0;
			$off_kind = (string) ( $row['off_kind'] ?? '' );
			if ( 'pct' === $off_kind ) {
				$off = min( 99, absint( $row['off'] ?? 0 ) );
			} elseif ( 'free' === $off_kind || ! isset( $row['off'] ) ) {
				$off = 100;
			} else {
				$off = min( 100, absint( $row['off'] ) );
			}
			if ( $qty < 1 && 0 === $percent && 0 === $pay && 0 === $free && $price <= 0 ) {
				continue;
			}
			if ( $qty < 1 ) {
				$qty = $prev_qty + 1;
			}
			$qty = max( 2, $qty );

			if ( $has_free ) {
				$pay = ( $free >= 1 && $free < $qty ) ? $qty - $free : 0;
			}
			if ( $pay >= 1 ) {
				$pay = min( $pay, $qty - 1 );
			}

			if ( $off < 1 ) {
				$off = 100;
				if ( 'payfor' === $mode ) {
					$pay = 0;
				}
			}
			$prev_qty = $qty;
			if ( null === $default_pos && ! empty( $row['default'] ) ) {
				$default_pos = count( $rows );
			}
			$row_out = array(
				'qty'     => $qty,
				'mode'    => $mode,
				'percent' => $percent,
				'pay'     => $pay,
				'price'   => $price > 0 ? wc_format_decimal( $price, wc_get_price_decimals() ) : '',
			);

			if ( 'payfor' === $mode ) {
				$row_out['off'] = $off;
			}
			$rows[] = $row_out;
		}

		$order = array_keys( $rows );
		usort( $order, function ( $a, $b ) use ( $rows ) {
			return ( $rows[ $a ]['qty'] <=> $rows[ $b ]['qty'] ) ?: ( $a <=> $b );
		} );
		$sorted  = array();
		$default = -1;
		foreach ( $order as $pos => $idx ) {
			if ( $idx === $default_pos ) {
				$default = $pos;
			}
			$sorted[] = $rows[ $idx ];
		}

		return array(
			'rows'    => $sorted,
			'default' => $default,
		);
	}

	public static function sanitize_cats( $sanitized, $option, $raw_value ) {
		$valid   = array_keys( self::category_options() );
		$checked = array();

		if ( is_array( $raw_value ) ) {
			foreach ( $raw_value as $id ) {
				$checked[] = (string) absint( $id );
			}
		}

		return array_values( array_intersect( $valid, $checked ) );
	}

	public static function render_unlocks_field( $value ) {
		$rows     = is_array( $value['value'] ) ? array_values( $value['value'] ) : array();
		$id       = $value['id'];
		$requires = self::requires_attr( $value );

		$count    = min( self::MAX_UNLOCKS, max( 3, count( $rows ) + 1 ) );
		self::print_panel_script();
		?>
		<tr>
			<th scope="row" class="titledesc"><?php echo esc_html( $value['title'] ); ?></th>
			<td class="forminp hupiko-bundle-unlocks">
				<div class="hupiko-tier-cards">
				<?php for ( $i = 0; $i < $count; $i++ ) :
					$row  = isset( $rows[ $i ] ) ? (array) $rows[ $i ] : array();
					$name = esc_attr( $id ) . '[' . $i . ']';
					$type = isset( $row['type'] ) ? $row['type'] : 'gift';
					$product_id = absint( $row['product'] ?? 0 );
					$product    = $product_id ? wc_get_product( $product_id ) : false;
					?>
					<fieldset class="hupiko-tier-card">
						<div class="hupiko-tier-head">
							<label>
								<?php  ?>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1"
									aria-label="<?php echo esc_attr__( 'Active', 'hupiko' ); ?>"
									<?php checked( ! array_key_exists( 'enabled', $row ) || ! empty( $row['enabled'] ) ); ?><?php self::echo_attrs( $requires ); ?>>
								<strong><?php echo esc_html( sprintf( /* translators: %d: eşik sırası */ __( 'Level %d', 'hupiko' ), $i + 1 ) ); ?></strong>
							</label>
						</div>
						<div class="hupiko-tier-nums">
							<label>
								<span class="hupiko-tier-label"><?php echo esc_html__( 'Cart amount (TL)', 'hupiko' ); ?></span>
								<input type="number" min="0" step="0.01" placeholder="0"<?php self::echo_attrs( $requires ); ?>
									name="<?php echo esc_attr( $name ); ?>[amount]"
									value="<?php echo esc_attr( isset( $row['amount'] ) && (float) $row['amount'] > 0 ? wc_format_localized_decimal( $row['amount'] ) : '' ); ?>">
							</label>
							<label>
								<span class="hupiko-tier-label"><?php echo esc_html__( 'Reward', 'hupiko' ); ?></span>
								<select id="hupiko-unlock-type-<?php echo (int) $i; ?>" name="<?php echo esc_attr( $name ); ?>[type]"<?php self::echo_attrs( $requires ); ?>>
									<option value="gift" <?php selected( $type, 'gift' ); ?>><?php echo esc_html__( 'Free gift', 'hupiko' ); ?></option>
									<option value="shipping" <?php selected( $type, 'shipping' ); ?>><?php echo esc_html__( 'Free shipping', 'hupiko' ); ?></option>
								</select>
							</label>
						</div>
						<?php
 ?>
						<label class="hupiko-tier-text hupiko-tier-gift">
							<span class="hupiko-tier-label"><?php echo esc_html__( 'Gift product', 'hupiko' ); ?></span>
							<select class="wc-product-search" name="<?php echo esc_attr( $name ); ?>[product]"
								style="width:100%;" data-placeholder="<?php echo esc_attr__( 'Search for a product…', 'hupiko' ); ?>"
								data-action="woocommerce_json_search_products" data-allow_clear="true"<?php self::echo_attrs( Hupiko_Rule_Accordion::requires( 'hupiko-unlock-type-' . $i, 'gift' ) ); ?>>
								<?php if ( $product ) : ?>
									<option value="<?php echo (int) $product_id; ?>" selected><?php echo esc_html( $product->get_formatted_name() ); ?></option>
								<?php endif; ?>
							</select>
						</label>
						<label class="hupiko-tier-text">
							<span class="hupiko-tier-label"><?php echo esc_html__( 'Card text', 'hupiko' ); ?></span>
							<input type="text"<?php self::echo_attrs( $requires ); ?>
								name="<?php echo esc_attr( $name ); ?>[label]"
								value="<?php echo esc_attr( (string) ( $row['label'] ?? '' ) ); ?>"
								placeholder="<?php echo esc_attr__( 'Free Gift', 'hupiko' ); ?>">
						</label>
					</fieldset>
				<?php endfor; ?>
				</div>
				<?php if ( ! empty( $value['desc'] ) ) : ?>
					<p class="description"><?php echo wp_kses_post( $value['desc'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public static function sanitize_unlocks( $sanitized, $option, $raw_value ) {
		$raw_rows = is_array( $raw_value ) ? array_values( $raw_value ) : array();
		$rows     = array();
		$count    = min( self::MAX_UNLOCKS, count( $raw_rows ) );
		for ( $i = 0; $i < $count; $i++ ) {
			$row     = (array) $raw_rows[ $i ];
			$product = absint( $row['product'] ?? 0 );
			$product = ( $product && wc_get_product( $product ) ) ? $product : 0;
			$amount  = (float) wc_format_decimal( $row['amount'] ?? 0 );
			$label   = hupiko_sanitize_label( (string) ( $row['label'] ?? '' ) );
			if ( $amount <= 0 && ! $product && '' === $label ) {
				continue;
			}
			$rows[] = array(
				'enabled' => ! empty( $row['enabled'] ),
				'amount'  => $amount,
				'type'    => isset( $row['type'] ) && in_array( $row['type'], Hupiko_Gift_Unlocks::TYPES, true ) ? $row['type'] : 'gift',
				'product' => $product,
				'label'   => $label,
			);
		}
		return $rows;
	}
}
