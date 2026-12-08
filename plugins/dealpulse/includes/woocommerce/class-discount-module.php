<?php
/**
 * Applies deal discounts to WooCommerce product prices.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product-level discount module.
 */
class WPEXT_Dealpulse_Discount_Module {

	/** @var array<int, array<string, mixed>> */
	private static $product_deals = array();

	/** @var bool */
	private static $initialized = false;

	/** @var bool Guard sale-badge / on-sale resolution from nesting inside itself. */
	private static $resolving_sale_state = false;

	/** @var bool Prevents nested price filter recursion. */
	private static $applying_discount = false;

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;

		$priority = 9999;

		add_filter( 'woocommerce_product_get_price', array( __CLASS__, 'filter_price' ), $priority, 2 );
		add_filter( 'woocommerce_product_get_sale_price', array( __CLASS__, 'filter_sale_price' ), $priority, 2 );
		add_filter( 'woocommerce_product_variation_get_price', array( __CLASS__, 'filter_price' ), $priority, 2 );
		add_filter( 'woocommerce_product_variation_get_sale_price', array( __CLASS__, 'filter_sale_price' ), $priority, 2 );
		add_filter( 'woocommerce_product_is_on_sale', array( __CLASS__, 'filter_is_on_sale' ), $priority, 2 );
		add_filter( 'woocommerce_product_get_regular_price', array( __CLASS__, 'filter_regular_price' ), $priority, 2 );
		add_filter( 'woocommerce_product_variation_get_regular_price', array( __CLASS__, 'filter_regular_price' ), $priority, 2 );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'filter_price_html' ), $priority, 2 );
		add_filter( 'woocommerce_get_price_to_display', array( __CLASS__, 'filter_price_to_display' ), $priority, 2 );
		add_filter( 'woocommerce_variation_prices', array( __CLASS__, 'filter_variation_prices' ), $priority, 3 );
		add_filter( 'woocommerce_get_variation_prices_hash', array( __CLASS__, 'filter_variation_prices_hash' ), $priority, 3 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'adjust_cart_item_prices' ), $priority );
	}

	/**
	 * Active deal discount context for a product (used by add-ons).
	 *
	 * @param WC_Product $product Product.
	 * @return array{deal: array<string, mixed>, discount: array<string, mixed>}|null
	 */
	public static function get_active_product_discount_context( $product ) {
		if ( ! $product instanceof WC_Product || apply_filters( 'wpext_dealpulse_skip_discounts', false, $product ) || ! self::should_run_discount_hooks() ) {
			return null;
		}

		return self::resolve_active_product_discount( $product );
	}

	/**
	 * Summary.
	 * @param float|string     $price Price.
	 * @param WC_Product|false $product Product.
	 * @return float|string
	 */
	public static function filter_price( $price, $product ) {
		if ( ! $product instanceof WC_Product ) {
			return $price;
		}

		if (
			apply_filters( 'wpext_dealpulse_skip_discounts', false, $product )
			|| ! self::should_run_discount_hooks()
		) {
			return $price;
		}

		self::$applying_discount = true;

		if ( '' === $price || null === $price ) {
			$price = $product->get_price( 'edit' );
			if ( '' === $price || null === $price ) {
				self::$applying_discount = false;
				return $price;
			}
		}

		$deal = self::get_deal_for_product( $product->get_id() );
		if ( ! $deal ) {
			self::$applying_discount = false;
			return $price;
		}

		$discount = self::normalize_discount_settings( $deal['settings']['discount'] ?? array() );
		if ( ! self::is_discount_enabled( $discount ) || self::should_skip_product_discount( $deal ) ) {
			self::$applying_discount = false;
			return $price;
		}

		$new = self::calculate_discounted_price( $product, $discount );
		if ( null === $new ) {
			self::$applying_discount = false;

			return self::resolve_native_price_when_skipping( $price, $product, $discount );
		}

		$formatted               = self::format_price(
			apply_filters( 'wpext_dealpulse_discounted_price', $new, $price, $product, $deal )
		);
		self::$applying_discount = false;

		return $formatted;
	}

	/**
	 * Summary.
	 * @param float|string     $price Sale price.
	 * @param WC_Product|false $product Product.
	 * @return float|string
	 */
	public static function filter_sale_price( $price, $product ) {
		if ( ! $product instanceof WC_Product ) {
			return $price;
		}

		if (
			apply_filters( 'wpext_dealpulse_skip_discounts', false, $product )
			|| ! self::should_run_discount_hooks()
		) {
			return $price;
		}

		self::$applying_discount = true;

		$deal = self::get_deal_for_product( $product->get_id() );
		if ( ! $deal ) {
			self::$applying_discount = false;
			return $price;
		}

		$discount = self::normalize_discount_settings( $deal['settings']['discount'] ?? array() );
		if ( ! self::is_discount_enabled( $discount ) || self::should_skip_product_discount( $deal ) ) {
			self::$applying_discount = false;
			return $price;
		}

		$new = self::calculate_discounted_price( $product, $discount );
		if ( null === $new ) {
			self::$applying_discount = false;
			return self::resolve_native_price_when_skipping( $price, $product, $discount );
		}

		$formatted               = self::format_price(
			apply_filters( 'wpext_dealpulse_discounted_price', $new, $price, $product, $deal )
		);
		self::$applying_discount = false;

		return $formatted;
	}

	/**
	 * When a deal is skipped on a sale product, return the native WooCommerce sale price.
	 *
	 * @param float|string         $price    Fallback price.
	 * @param WC_Product           $product  Product.
	 * @param array<string, mixed> $discount Discount settings.
	 * @return float|string
	 */
	private static function resolve_native_price_when_skipping( $price, $product, $discount ) {
		if (
			self::product_has_active_native_sale( $product )
			&& ! self::should_apply_to_product( $product, $discount )
		) {
			$native = self::get_sale_price( $product );
			if ( $native > 0 ) {
				return self::format_price( $native );
			}
		}

		return $price;
	}

	/**
	 * Summary.
	 * @param bool             $on_sale Current on-sale flag.
	 * @param WC_Product|false $product Product.
	 * @return bool
	 */
	public static function filter_is_on_sale( $on_sale, $product ) {
		if ( $on_sale || ! $product instanceof WC_Product || self::$resolving_sale_state ) {
			return $on_sale;
		}

		if ( self::should_skip_discount_hooks() || ! self::should_run_discount_hooks() ) {
			return $on_sale;
		}

		self::$resolving_sale_state = true;
		$has_discount               = (bool) self::resolve_active_product_discount( $product );
		self::$resolving_sale_state = false;

		if ( $has_discount ) {
			return true;
		}

		return $on_sale;
	}

	/**
	 * Apply deal discounts to variable product price ranges.
	 *
	 * @param array<string, array<int, float|string>> $prices   Variation prices.
	 * @param WC_Product                              $product  Variable product.
	 * @param bool                                    $for_display Display context.
	 * @return array<string, array<int, float|string>>
	 */
	public static function filter_variation_prices( $prices, $product, $for_display ) {
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) ) {
			return $prices;
		}

		if ( ! is_array( $prices ) || empty( $prices['price'] ) || ! self::should_run_discount_hooks() ) {
			return $prices;
		}

		$shared_deal = self::resolve_discount_deal( (int) $product->get_id() );

		foreach ( array_keys( $prices['price'] ) as $variation_id ) {
			$variation_id = (int) $variation_id;
			$variation    = wc_get_product( $variation_id );
			if ( ! $variation ) {
				continue;
			}

			$deal = $shared_deal;
			if ( $deal && class_exists( 'WPEXT_Dealpulse_Rule_Helpers' ) && ! WPEXT_Dealpulse_Rule_Helpers::deal_includes_product( $deal, $variation_id ) ) {
				$deal = self::resolve_discount_deal( $variation_id );
			} elseif ( ! $deal ) {
				$deal = self::resolve_discount_deal( $variation_id );
			}

			if ( ! $deal ) {
				continue;
			}

			$discount = self::normalize_discount_settings( $deal['settings']['discount'] ?? array() );
			if ( ! self::is_discount_enabled( $discount ) || self::should_skip_product_discount( $deal ) ) {
				continue;
			}

			$new = self::calculate_discounted_price( $variation, $discount );
			if ( null === $new ) {
				continue;
			}

			$reg_var = self::get_regular_price( $variation );
			if ( $reg_var <= 0 ) {
				$reg_var = self::get_discount_base_price( $variation );
			}

			if ( $reg_var <= 0 || $new >= $reg_var ) {
				continue;
			}

			// Base → active currency, then tax display when WooCommerce asks for display prices.
			$active = (float) self::to_active_price( $new, $variation, $deal );
			if ( $for_display ) {
				$active = (float) wc_get_price_to_display( $variation, array( 'price' => $active ) );
			}

			$active                                = self::format_price( $active );
			$prices['price'][ $variation_id ]      = $active;
			$prices['sale_price'][ $variation_id ] = $active;
			if ( ! isset( $prices['regular_price'] ) || ! is_array( $prices['regular_price'] ) ) {
				$prices['regular_price'] = array();
			}

			// WooCommerce already supplies regular prices in active currency / display form.
			if ( ! isset( $prices['regular_price'][ $variation_id ] ) || (float) $prices['regular_price'][ $variation_id ] <= 0 ) {
				$regular = (float) self::convert_amount( $reg_var, 'regular_price' );
				if ( $for_display ) {
					$regular = (float) wc_get_price_to_display( $variation, array( 'price' => $regular ) );
				}
				$prices['regular_price'][ $variation_id ] = self::format_price( $regular );
			}
		}

		// WooCommerce reads min/max with current()/end(), so keep each list sorted.
		foreach ( array( 'price', 'regular_price', 'sale_price' ) as $key ) {
			if ( isset( $prices[ $key ] ) && is_array( $prices[ $key ] ) ) {
				asort( $prices[ $key ] );
			}
		}

		return $prices;
	}

	/**
	 * Bust WooCommerce variation price cache when a deal discount applies.
	 *
	 * @param array<string> $hash    Existing hash.
	 * @param WC_Product    $product Variable product.
	 * @param bool          $for_display Display context.
	 * @return array<string>
	 */
	public static function filter_variation_prices_hash( $hash, $product, $for_display ) {
		if ( ! $for_display || ! $product instanceof WC_Product || ! $product->is_type( 'variable' ) || ! self::should_run_discount_hooks() ) {
			return $hash;
		}

		$deal = self::resolve_discount_deal( (int) $product->get_id() );
		if ( ! $deal ) {
			return $hash;
		}

		$discount = self::normalize_discount_settings( $deal['settings']['discount'] ?? array() );
		if ( ! self::is_discount_enabled( $discount ) || self::should_skip_product_discount( $deal ) ) {
			return $hash;
		}

		$hash[] = 'wpext-dealpulse-' . (int) ( $deal['id'] ?? 0 ) . '-' . (string) ( $discount['discount_amount'] ?? '' );

		return $hash;
	}

	/**
	 * Summary.
	 * @param WC_Product           $product Product.
	 * @param array<string, mixed> $discount Discount settings.
	 * @return float|null
	 */
	private static function calculate_discounted_price( $product, $discount ) {
		$discount = self::normalize_discount_settings( $discount );

		$amount = isset( $discount['discount_amount'] ) ? (float) $discount['discount_amount'] : 0;
		if ( $amount <= 0 && isset( $discount['amount'] ) ) {
			$amount = (float) $discount['amount'];
		}
		if ( $amount <= 0 ) {
			return null;
		}

		$type = self::normalize_discount_type( $discount['discount_type'] ?? 'percentage' );

		if ( ! self::should_apply_to_product( $product, $discount ) ) {
			return null;
		}

		$regular = self::get_regular_price( $product );
		$sale    = self::get_sale_price( $product );

		if ( 'flat_sale' === $type ) {
			// Only set a flat price when the regular price is greater than the flat amount.
			if ( $regular <= 0 || $regular <= $amount ) {
				return null;
			}

			$amount = apply_filters( 'wpext_dealpulse_deal_amount_fixed', $amount, $product, $discount, $type );

			return self::finalize_discounted_price( $product, (float) $amount, $regular, $discount );
		}

		$base = self::get_discount_base_for_type( $product, $type, $regular, $sale );

		if ( $base <= 0 ) {
			return null;
		}

		if ( self::is_percentage_discount_type( $type ) ) {
			$cap = null;
			if ( isset( $discount['discount_max_cap'] ) && '' !== $discount['discount_max_cap'] ) {
				$cap_value = (float) $discount['discount_max_cap'];
				if ( $cap_value > 0 ) {
					$cap = $cap_value;
				}
			}
			$amount = (float) apply_filters( 'wpext_dealpulse_deal_amount_percentage', $amount, $product, $discount, $type );
			$amount = min( 100.0, max( 0.0, $amount ) );
			$off    = $base * ( $amount / 100 );
			if ( null !== $cap ) {
				$off = min( $off, $cap );
			}

			return self::finalize_discounted_price( $product, $base - $off, $regular, $discount );
		}

		if ( self::is_fixed_discount_type( $type ) ) {
			$amount = apply_filters( 'wpext_dealpulse_deal_amount_fixed', $amount, $product, $discount, $type );

			return self::finalize_discounted_price( $product, $base - (float) $amount, $regular, $discount );
		}

		return null;
	}

	/**
	 * Summary.
	 * @param string $type Raw discount type.
	 * @return string
	 */
	private static function normalize_discount_type( $type ) {
		$type = sanitize_key( (string) $type );

		// Legacy alias: "fixed_price" = fixed amount off regular price.
		if ( 'fixed_price' === $type ) {
			$type = 'fixed';
		}

		$valid = array(
			'percentage',
			'percentage_sale',
			'fixed',
			'fixed_sale',
			'flat_sale',
		);

		if ( in_array( $type, $valid, true ) ) {
			return $type;
		}

		return 'percentage';
	}

	/**
	 * Summary.
	 * @param string $type Discount type.
	 * @return bool
	 */
	private static function is_percentage_discount_type( $type ) {
		return in_array( $type, array( 'percentage', 'percentage_sale' ), true );
	}

	/**
	 * Summary.
	 * @param string $type Discount type.
	 * @return bool
	 */
	private static function is_fixed_discount_type( $type ) {
		return in_array( $type, array( 'fixed', 'fixed_sale' ), true );
	}

	/**
	 * Summary.
	 * @param WC_Product $product Product.
	 * @param string     $type    Discount type.
	 * @param float      $regular Regular price.
	 * @param float      $sale    Sale price.
	 * @return float
	 */
	private static function get_discount_base_for_type( $product, $type, $regular, $sale ) {
		switch ( $type ) {
			case 'percentage_sale':
			case 'fixed_sale':
				return $sale > 0 ? $sale : $regular;
			case 'percentage':
			case 'fixed':
			default:
				return $regular > 0 ? $regular : (float) $product->get_price( 'edit' );
		}
	}

	/**
	 * Summary.
	 * @param WC_Product $product Product.
	 * @return float
	 */
	private static function get_regular_price( $product ) {
		return (float) $product->get_regular_price( 'edit' );
	}

	/**
	 * Summary.
	 * @param WC_Product $product Product.
	 * @return float
	 */
	private static function get_sale_price( $product ) {
		$sale_meta = get_post_meta( $product->get_id(), '_sale_price', true );

		if ( '' !== $sale_meta && null !== $sale_meta ) {
			return (float) $sale_meta;
		}

		$sale = (float) $product->get_sale_price( 'edit' );

		return $sale > 0 ? $sale : 0;
	}

	/**
	 * Regular/base price used for percentage and fixed discounts.
	 *
	 * @param WC_Product $product Product.
	 * @return float
	 */
	private static function get_discount_base_price( $product ) {
		$regular = (float) $product->get_regular_price( 'edit' );
		$current = (float) $product->get_price( 'edit' );

		return $regular > 0 ? $regular : $current;
	}

	/**
	 * Whether deal discount should apply when the product already has a native sale price.
	 *
	 * "Override discount if sale is set on single product" — when enabled, keep the
	 * native WooCommerce sale and skip this deal (all discount types).
	 *
	 * Apply on sale products (when override is off): Yes = run deal on sale products; No = keep native sale.
	 *
	 * @param WC_Product           $product  Product.
	 * @param array<string, mixed> $discount Discount settings.
	 * @return bool
	 */
	private static function should_apply_to_product( $product, $discount ) {
		if ( ! self::product_has_active_native_sale( $product ) ) {
			return true;
		}

		// By default the deal always applies. Add-ons can change this with the filter below.
		return (bool) apply_filters( 'wpext_dealpulse_discount_apply_on_sale', true, $product, $discount );
	}

	/**
	 * Active deal discount for sale badge / on-sale checks (handles variable parents).
	 *
	 * @param WC_Product $product Product.
	 * @return array{deal: array<string, mixed>, discount: array<string, mixed>}|null
	 */
	private static function resolve_active_product_discount( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return null;
		}

		if ( $product->is_type( 'variable' ) ) {
			$parent_deal = self::resolve_discount_deal( (int) $product->get_id() );

			foreach ( $product->get_children() as $variation_id ) {
				$variation_id = (int) $variation_id;
				$deal     = $parent_deal;

				if ( $deal && class_exists( 'WPEXT_Dealpulse_Rule_Helpers' ) && ! WPEXT_Dealpulse_Rule_Helpers::deal_includes_product( $deal, $variation_id ) ) {
					$deal = self::resolve_discount_deal( $variation_id );
				} elseif ( ! $deal ) {
					$deal = self::resolve_discount_deal( $variation_id );
				}

				if ( ! $deal ) {
					continue;
				}

				$variation = wc_get_product( $variation_id );
				if ( ! $variation ) {
					continue;
				}

				$context = self::resolve_active_product_discount_for_product( $variation, $deal );
				if ( $context ) {
					return $context;
				}
			}

			return null;
		}

		return self::resolve_active_product_discount_for_product( $product );
	}

	/**
	 * Summary.
	 * @param WC_Product $product Simple product or variation.
	 * @return array{deal: array<string, mixed>, discount: array<string, mixed>}|null
	 */
	private static function resolve_active_product_discount_for_product( $product, $deal = null ) {
		if ( ! $product instanceof WC_Product ) {
			return null;
		}

		if ( ! is_array( $deal ) ) {
			$deal = self::resolve_discount_deal( $product->get_id() );
		}

		if ( ! $deal ) {
			return null;
		}

		$discount = self::normalize_discount_settings( $deal['settings']['discount'] ?? array() );
		if ( ! self::is_discount_enabled( $discount ) || self::should_skip_product_discount( $deal ) ) {
			return null;
		}

		$new = self::calculate_discounted_price( $product, $discount );
		if ( null === $new ) {
			return null;
		}

		$base = self::get_discount_base_price( $product );
		if ( $base <= 0 || $new >= $base ) {
			return null;
		}

		return array(
			'deal' => $deal,
			'discount' => $discount,
		);
	}

	/**
	 * Product has an active native WooCommerce sale (WC APIs + schedule dates).
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	private static function product_has_active_native_sale( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}

		if ( ! $product->is_on_sale( 'edit' ) ) {
			return false;
		}

		$regular = (float) $product->get_regular_price( 'edit' );
		if ( $regular <= 0 ) {
			return false;
		}

		$sale = (float) $product->get_sale_price( 'edit' );
		if ( $sale <= 0 ) {
			$current = (float) $product->get_price( 'edit' );

			return $current > 0 && $current < $regular;
		}

		return $sale < $regular;
	}

	/**
	 * Cache-bust token for WooCommerce variation price transients.
	 *
	 * @param array<string, mixed> $deal    Deal row.
	 * @param array<string, mixed> $discount    Normalized discount settings.
	 * @param WC_Product|null      $variation   Variation product when available.
	 * @param int                  $variation_id Variation id fallback.
	 * @return string
	 */
	private static function build_variation_discount_hash_token( $deal, $discount, $variation, $variation_id ) {
		$native_sale = $variation instanceof WC_Product
			? self::product_has_active_native_sale( $variation )
			: false;

		$payload = array(
			'deal_id' => (int) ( $deal['id'] ?? 0 ),
			'variation'   => (int) $variation_id,
			'type'        => self::normalize_discount_type( $discount['discount_type'] ?? 'percentage' ),
			'amount'      => (float) ( $discount['discount_amount'] ?? 0 ),
			'native_sale' => $native_sale ? 1 : 0,
		);

		/**
		 * Filter the values that invalidate cached variation prices.
		 *
		 * @param array<string, mixed> $payload  Hash payload.
		 * @param array<string, mixed> $deal     Deal.
		 * @param array<string, mixed> $discount Discount settings.
		 */
		$payload = (array) apply_filters( 'wpext_dealpulse_variation_discount_hash_payload', $payload, $deal, $discount );

		return 'wpext_dealpulse_' . md5( wp_json_encode( $payload ) );
	}

	/**
	 * Cap discounted price so it never exceeds regular.
	 *
	 * @param float $discounted Discounted price.
	 * @param float $regular    Regular price.
	 * @return float
	 */
	private static function validate_discounted_price( $discounted, $regular ) {
		$discounted = max( 0.0, (float) $discounted );

		if ( $regular > 0 && $discounted >= $regular ) {
			return (float) $regular;
		}

		return $discounted;
	}

	/**
	 * Final guards for a computed deal price (base currency).
	 *
	 * - A price at or below zero skips the deal unless `wpext_dealpulse_allow_zero_price` allows it.
	 * - A deal never raises the price above the product's current native price
	 *   (e.g. native sale 60, deal 10% off regular 100 = 90 keeps 60) unless
	 *   `wpext_dealpulse_allow_price_above_native` allows it.
	 *
	 * @param WC_Product           $product    Product.
	 * @param float                $discounted Raw discounted price.
	 * @param float                $regular    Regular price.
	 * @param array<string, mixed> $discount   Discount settings.
	 * @return float|null Null = deal does not lower the price, skip it.
	 */
	private static function finalize_discounted_price( $product, $discounted, $regular, $discount ) {
		$discounted = (float) $discounted;

		if ( $discounted <= 0 ) {
			if ( ! apply_filters( 'wpext_dealpulse_allow_zero_price', false, $product, $discount ) ) {
				return null;
			}

			return 0.0;
		}

		$discounted = self::validate_discounted_price( $discounted, $regular );

		$native = self::get_native_current_price( $product );
		if (
			$native > 0
			&& $discounted >= $native
			&& ! apply_filters( 'wpext_dealpulse_allow_price_above_native', false, $product, $discount )
		) {
			return null;
		}

		return $discounted;
	}

	/**
	 * Current native WooCommerce price in base currency (active sale price, else regular).
	 *
	 * @param WC_Product $product Product.
	 * @return float
	 */
	private static function get_native_current_price( $product ) {
		$regular = self::get_regular_price( $product );

		if ( self::product_has_active_native_sale( $product ) ) {
			$sale = (float) $product->get_sale_price( 'edit' );
			if ( $sale > 0 && ( $regular <= 0 || $sale < $regular ) ) {
				return $sale;
			}
		}

		return $regular > 0 ? $regular : (float) $product->get_price( 'edit' );
	}

	/**
	 * Pass a base-currency deal price through the currency contract filter.
	 *
	 * @param float                $new     Deal price (base currency).
	 * @param WC_Product           $product Product.
	 * @param array<string, mixed> $deal    Deal row.
	 * @param float|string|null    $price   Original price passed to the WC getter.
	 * @return float|string
	 */
	private static function to_active_price( $new, $product, $deal, $price = null ) {
		if ( null === $price ) {
			$price = $product->get_price( 'edit' );
		}

		return apply_filters( 'wpext_dealpulse_discounted_price', $new, $price, $product, $deal );
	}

	/**
	 * Convert a standalone base-currency amount (e.g. "save X", thresholds) to the active currency.
	 *
	 * @param float|string $amount  Amount in store base currency.
	 * @param string       $context Where the amount is used.
	 * @return float|string
	 */
	public static function convert_amount( $amount, $context = '' ) {
		return apply_filters( 'wpext_dealpulse_convert_amount', $amount, $context );
	}

	/**
	 * Summary.
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	private static function is_truthy( $value ) {
		return true === $value
			|| 1 === $value
			|| '1' === $value
			|| 'yes' === $value
			|| 'on' === $value
			|| 'true' === $value;
	}

	/**
	 * Summary.
	 * @param float|string $price Price.
	 * @return float|string
	 */
	private static function format_price( $price ) {
		if ( function_exists( 'wc_format_decimal' ) ) {
			return wc_format_decimal( $price, wc_get_price_decimals() );
		}

		return $price;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $discount Discount settings.
	 * @return bool
	 */
	public static function is_discount_enabled( $discount ) {
		if ( ! is_array( $discount ) ) {
			return false;
		}

		$discount = self::normalize_discount_settings( $discount );

		return self::is_truthy( $discount['discount_enabled'] ?? false );
	}

	/**
	 * Merge schema defaults and normalize stored discount settings.
	 *
	 * @param array<string, mixed>|null $discount Discount settings.
	 * @return array<string, mixed>
	 */
	public static function normalize_discount_settings( $discount ) {
		$discount = is_array( $discount ) ? $discount : array();

		if ( class_exists( 'WPEXT_Dealpulse_Deal_Fields_Registry' ) ) {
			$defaults = WPEXT_Dealpulse_Deal_Fields_Registry::default_settings()['discount'] ?? array();
			if ( is_array( $defaults ) ) {
				foreach ( $defaults as $field_id => $default_value ) {
					if ( ! array_key_exists( $field_id, $discount ) ) {
						$discount[ $field_id ] = $default_value;
					}
				}
			}
		}

		if ( isset( $discount['discount_max_cap'] ) && ( '' === $discount['discount_max_cap'] || (float) $discount['discount_max_cap'] <= 0 ) ) {
			$discount['discount_max_cap'] = '';
		}

		return $discount;
	}

	/**
	 * Summary.
	 * @param int $product_id Product id.
	 * @return array<string, mixed>|null
	 */
	private static function get_deal_for_product( $product_id ) {
		if ( array_key_exists( $product_id, self::$product_deals ) ) {
			return self::$product_deals[ $product_id ];
		}

		self::$product_deals[ $product_id ] = self::resolve_discount_deal( $product_id );

		return self::$product_deals[ $product_id ];
	}

	/**
	 * Running deal with product discount enabled for this product.
	 *
	 * @param int $product_id Product id.
	 * @return array<string, mixed>|null
	 */
	private static function resolve_discount_deal( $product_id ) {
		if ( self::should_skip_discount_hooks() ) {
			return null;
		}

		$deal = WPEXT_Dealpulse_Deal_Engine::get_discount_deal_for_product(
			$product_id,
			array(
				'product_id'      => $product_id,
				'display_context' => 'exclude_cart',
			)
		);

		// The engine already matched every rule group with this product_id.
		return $deal ? $deal : null;
	}

	/**
	 * Summary.
	 * @param float|string     $price   Display price.
	 * @param WC_Product|false $product Product.
	 * @return float|string
	 */
	public static function filter_price_to_display( $price, $product ) {
		if ( ! $product instanceof WC_Product || apply_filters( 'wpext_dealpulse_skip_discounts', false, $product ) || ! self::should_run_discount_hooks() ) {
			return $price;
		}

		$deal = self::resolve_discount_deal( $product->get_id() );
		if ( ! $deal ) {
			return $price;
		}

		$discount = self::normalize_discount_settings( $deal['settings']['discount'] ?? array() );
		if ( ! self::is_discount_enabled( $discount ) || self::should_skip_product_discount( $deal ) ) {
			return $price;
		}

		$new = self::calculate_discounted_price( $product, $discount );
		if ( null === $new ) {
			return $price;
		}

		// Same value get_price() returns (active currency); tax display is applied by the caller.
		return self::format_price( self::to_active_price( $new, $product, $deal, $price ) );
	}

	/**
	 * Ensure regular price exists for sale HTML when only _price is set on the product.
	 *
	 * @param float|string     $price   Regular price.
	 * @param WC_Product|false $product Product.
	 * @return float|string
	 */
	public static function filter_regular_price( $price, $product ) {
		if (
			! $product instanceof WC_Product
			|| ( '' !== $price && null !== $price )
			|| ! self::should_run_discount_hooks()
		) {
			return $price;
		}

		if ( $product instanceof WC_Product && ( '' === $price || null === $price ) ) {
			$deal = self::resolve_discount_deal( $product->get_id() );
			if ( $deal && null !== self::calculate_discounted_price( $product, self::normalize_discount_settings( $deal['settings']['discount'] ?? array() ) ) ) {
				$base = self::get_discount_base_price( $product );
				if ( $base > 0 ) {
					return self::format_price( $base );
				}
			}
		}

		return $price;
	}

	/**
	 * Force sale price HTML when WooCommerce theme bypasses price filters.
	 *
	 * @param string           $html    Price HTML.
	 * @param WC_Product|false $product Product.
	 * @return string
	 */
	public static function filter_price_html( $html, $product ) {
		if ( ! $product instanceof WC_Product || apply_filters( 'wpext_dealpulse_skip_discounts', false, $product ) || ! self::should_run_discount_hooks() ) {
			return $html;
		}

		if ( $product->is_type( 'variable' ) ) {
			return self::filter_variable_price_html( $html, $product );
		}

		$deal = self::resolve_discount_deal( $product->get_id() );
		if ( ! $deal ) {
			return $html;
		}

		$discount = self::normalize_discount_settings( $deal['settings']['discount'] ?? array() );
		if ( ! self::is_discount_enabled( $discount ) || self::should_skip_product_discount( $deal ) ) {
			return $html;
		}

		$new = self::calculate_discounted_price( $product, $discount );
		if ( null === $new ) {
			return $html;
		}

		$base = self::get_discount_base_price( $product );
		if ( $base <= 0 || $new >= $base ) {
			return $html;
		}

		if ( ! function_exists( 'wc_format_sale_price' ) || ! function_exists( 'wc_price' ) || ! function_exists( 'wc_get_price_to_display' ) ) {
			return $html;
		}

		// Both prices in active currency, then tax display (incl/excl) like WooCommerce core.
		$sale_active    = (float) self::to_active_price( $new, $product, $deal );
		$regular_active = $product->get_regular_price();
		if ( '' === $regular_active || null === $regular_active || (float) $regular_active <= 0 ) {
			$regular_active = self::convert_amount( $base, 'regular_price' );
		}

		$regular_display = (float) wc_get_price_to_display( $product, array( 'price' => (float) $regular_active ) );
		$sale_display    = (float) wc_get_price_to_display( $product, array( 'price' => $sale_active ) );

		if ( $sale_display >= $regular_display ) {
			return $html;
		}

		return wc_format_sale_price( wc_price( $regular_display ), wc_price( $sale_display ) ) . $product->get_price_suffix();
	}

	/**
	 * Strikethrough price HTML for variable products (WooCommerce skips it for price ranges).
	 *
	 * @param string     $html    Existing price HTML.
	 * @param WC_Product $product Variable product.
	 * @return string
	 */
	private static function filter_variable_price_html( $html, $product ) {
		if ( ! function_exists( 'wc_format_sale_price' ) || ! function_exists( 'wc_price' ) || ! function_exists( 'wc_format_price_range' ) ) {
			return $html;
		}

		$prices = $product->get_variation_prices( true );
		if ( empty( $prices['price'] ) || ! is_array( $prices['price'] ) ) {
			return $html;
		}

		// Only rebuild the HTML when at least one variation receives a deal discount.
		$has_deal = false;
		foreach ( array_keys( $prices['price'] ) as $variation_id ) {
			if ( self::resolve_discount_deal( (int) $variation_id ) ) {
				$has_deal = true;
				break;
			}
		}

		if ( ! $has_deal ) {
			return $html;
		}

		// Ranges over ALL variations: deal price for deal variations, native price for others.
		// Values are already in active currency and display (tax) form (get_variation_prices( true )).
		$regular_values = array();
		$sale_values    = array();

		foreach ( array_keys( $prices['price'] ) as $variation_id ) {
			$sale = (float) $prices['price'][ $variation_id ];
			$reg  = isset( $prices['regular_price'][ $variation_id ] ) && (float) $prices['regular_price'][ $variation_id ] > 0
				? (float) $prices['regular_price'][ $variation_id ]
				: $sale;

			$regular_values[] = $reg;
			$sale_values[]    = $sale;
		}

		$min_reg  = min( $regular_values );
		$max_reg  = max( $regular_values );
		$min_sale = min( $sale_values );
		$max_sale = max( $sale_values );

		if ( $min_reg === $min_sale && $max_reg === $max_sale ) {
			return $html;
		}

		if ( $min_reg === $max_reg && $min_sale === $max_sale ) {
			return wc_format_sale_price( wc_price( $min_reg ), wc_price( $min_sale ) ) . $product->get_price_suffix();
		}

		$regular_html = ( $min_reg !== $max_reg )
			? wc_format_price_range( wc_price( $min_reg ), wc_price( $max_reg ) )
			: wc_price( $min_reg );
		$sale_html    = ( $min_sale !== $max_sale )
			? wc_format_price_range( wc_price( $min_sale ), wc_price( $max_sale ) )
			: wc_price( $min_sale );

		return wc_format_sale_price( $regular_html, $sale_html ) . $product->get_price_suffix();
	}

	/**
	 * Clear per-request product deal cache (e.g. after deal save).
	 *
	 * @return void
	 */
	public static function flush_product_cache() {
		self::$product_deals    = array();
		self::$applying_discount    = false;
		self::$resolving_sale_state = false;
	}

	/**
	 * Whether storefront discount filters should run for this request.
	 *
	 * @return bool
	 */
	private static function should_run_discount_hooks() {
		if ( self::$applying_discount || self::should_skip_discount_hooks() ) {
			return false;
		}

		return ! wpext_dealpulse_should_skip_storefront_runtime();
	}

	/**
	 * Summary.
	 * @deprecated Use wpext_dealpulse_should_skip_storefront_runtime().
	 * @return bool
	 */
	private static function is_wc_admin_rest_request() {
		return wpext_dealpulse_should_skip_storefront_runtime()
			&& defined( 'REST_REQUEST' )
			&& REST_REQUEST;
	}

	/**
	 * Skip discount hooks while the deal engine is resolving rules (prevents recursion).
	 *
	 * @return bool
	 */
	private static function should_skip_discount_hooks() {
		return class_exists( 'WPEXT_Dealpulse_Deal_Engine' )
			&& WPEXT_Dealpulse_Deal_Engine::is_resolving_deals();
	}

	/**
	 * Cart: keep the deal attribution stamp (product + parent) in sync with the cart.
	 *
	 * Prices are NOT written with set_price(): WooCommerce reads the line price through
	 * get_price(), which filter_price() already resolves from raw base-currency prices and
	 * Converts once via `wpext_dealpulse_discounted_price`. Writing a
	 * price here as well would let it be re-discounted or re-converted later in the request.
	 *
	 * @param WC_Cart $cart Cart.
	 * @return void
	 */
	public static function adjust_cart_item_prices( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		if ( ! $cart instanceof WC_Cart ) {
			return;
		}

		$parents_with_deal = array();
		$parents_seen      = array();

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['data'] ) || ! $cart_item['data'] instanceof WC_Product ) {
				continue;
			}

			/** @var WC_Product $product */
			$product   = $cart_item['data'];
			$parent_id = (int) $product->get_parent_id();
			$deal      = self::get_deal_for_product( $product->get_id() );
			$applies   = false;

			if ( $deal ) {
				$discount = self::normalize_discount_settings( $deal['settings']['discount'] ?? array() );
				$applies  = self::is_discount_enabled( $discount )
					&& ! self::should_skip_product_discount( $deal )
					&& null !== self::calculate_discounted_price( $product, $discount );
			}

			if ( $parent_id > 0 ) {
				$parents_seen[ $parent_id ] = true;
			}

			if ( $applies ) {
				self::sync_product_meta( $product->get_id(), $deal );
				if ( $parent_id > 0 ) {
					// Order tracking reads the line's parent product id.
					self::sync_product_meta( $parent_id, $deal );
					$parents_with_deal[ $parent_id ] = true;
				}
			} else {
				self::sync_product_meta( $product->get_id(), null );
			}
		}

		foreach ( array_keys( $parents_seen ) as $parent_id ) {
			if ( ! isset( $parents_with_deal[ $parent_id ] ) ) {
				self::sync_product_meta( $parent_id, null );
			}
		}
	}

	/**
	 * Whether product-level price discounts must be skipped for a deal.
	 *
	 * @param array<string, mixed> $deal Deal row.
	 * @return bool
	 */
	private static function should_skip_product_discount( $deal ) {
		/**
		 * Filter whether product-level price discounts are skipped for a deal.
		 *
		 * @param bool                 $skip Whether to skip (default false).
		 * @param array<string, mixed> $deal Deal.
		 */
		return (bool) apply_filters( 'wpext_dealpulse_skip_product_discount', false, $deal );
	}

	/**
	 * Summary.
	 * @param int                       $product_id Product id.
	 * @param array<string, mixed>|null $deal   Winning deal or null.
	 * @return void
	 */
	private static function sync_product_meta( $product_id, $deal ) {
		if ( ! class_exists( 'WPEXT_Dealpulse_Product_Deal_Meta' ) ) {
			return;
		}

		if ( null === $deal ) {
			if ( '' !== (string) get_post_meta( $product_id, WPEXT_Dealpulse_Product_Deal_Meta::META_DEAL_ID, true ) ) {
				WPEXT_Dealpulse_Product_Deal_Meta::clear_product( $product_id );
			}
			return;
		}

		WPEXT_Dealpulse_Product_Deal_Meta::stamp_product( $product_id, $deal );
	}
}
