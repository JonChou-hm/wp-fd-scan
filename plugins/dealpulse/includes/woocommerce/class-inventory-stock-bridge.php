<?php
/**
 * Bridges deal inventory to WooCommerce stock APIs (classic + block checkout).
 *
 * Pattern: dual hooks for shortcode checkout and Store API checkout.
 * Block checkout reserves stock via ReserveStock SQL on raw _stock meta — custom
 * deal inventory must skip that hold and validate through Store API hooks.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deal inventory ↔ WooCommerce stock integration.
 */
class WPEXT_Dealpulse_Inventory_Stock_Bridge {

	/** @var bool */
	private static $hooks_attached = false;

	/** @var int Order id whose stock is being reserved (ReserveStock). */
	private static $reserving_order_id = 0;

	/** @var array<int, bool>|null Product ids skipped by the current native stock reduce/restore, null when idle. */
	private static $stock_change_skip_ids = null;

	/**
	 * Whether deal stock overlay filters should run.
	 *
	 * @param WC_Product|false|null $product Product.
	 * @return bool
	 */
	private static function should_apply_stock_filters( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}

		if (
			function_exists( 'wpext_dealpulse_should_skip_storefront_runtime' )
			&& wpext_dealpulse_should_skip_storefront_runtime()
		) {
			return false;
		}

		if (
			class_exists( 'WPEXT_Dealpulse_Inventory_Module' )
			&& WPEXT_Dealpulse_Inventory_Module::is_bypassing_stock_filters()
		) {
			return false;
		}

		if (
			class_exists( 'WPEXT_Dealpulse_Deal_Engine' )
			&& WPEXT_Dealpulse_Deal_Engine::is_resolving_deals()
		) {
			return false;
		}

		return true;
	}

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		self::attach_product_stock_hooks();

		// Runs in addition to WooCommerce core cart validation (never replaces it).
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_cart_items' ), 2 );
		add_filter( 'woocommerce_cart_item_required_stock_is_not_enough', array( __CLASS__, 'filter_required_stock_is_not_enough' ), 10, 3 );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_add_to_cart' ), 10, 5 );
		add_filter( 'woocommerce_store_api_product_quantity_maximum', array( __CLASS__, 'filter_store_api_quantity_maximum' ), 10, 3 );
		add_action( 'woocommerce_store_api_validate_cart_item', array( __CLASS__, 'validate_store_api_cart_item' ), 10, 2 );
		add_action( 'woocommerce_checkout_validate_order_before_payment', array( __CLASS__, 'validate_order_before_payment' ), 10, 2 );

		add_filter( 'woocommerce_order_hold_stock_minutes', array( __CLASS__, 'filter_hold_stock_minutes' ), 10, 2 );
		add_filter( 'woocommerce_order_item_quantity', array( __CLASS__, 'filter_order_item_quantity' ), 10, 3 );

		// Late priority so the reduce/restore routine is certain to run when we prepare for it.
		add_filter( 'woocommerce_can_reduce_order_stock', array( __CLASS__, 'filter_can_reduce_order_stock' ), 9999, 2 );
		add_action( 'woocommerce_reduce_order_stock', array( __CLASS__, 'end_order_stock_change' ), 1 );
		add_filter( 'woocommerce_can_restore_order_stock', array( __CLASS__, 'filter_can_restore_order_stock' ), 9999, 2 );
		add_action( 'woocommerce_restore_order_stock', array( __CLASS__, 'end_order_stock_change' ), 1 );
	}

	/**
	 * Summary.
	 * @return void
	 */
	public static function attach_product_stock_hooks() {
		if ( self::$hooks_attached ) {
			return;
		}

		self::$hooks_attached = true;

		add_filter( 'woocommerce_product_get_manage_stock', array( __CLASS__, 'filter_manage_stock' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_manage_stock', array( __CLASS__, 'filter_manage_stock' ), 10, 2 );
		add_filter( 'woocommerce_product_get_stock_quantity', array( __CLASS__, 'filter_stock_quantity' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_stock_quantity', array( __CLASS__, 'filter_stock_quantity' ), 10, 2 );
		add_filter( 'woocommerce_product_is_in_stock', array( __CLASS__, 'filter_is_in_stock' ), 10, 2 );
		add_filter( 'woocommerce_product_backorders_allowed', array( __CLASS__, 'filter_backorders_allowed' ), 10, 3 );
	}

	/**
	 * Summary.
	 * @return void
	 */
	public static function detach_product_stock_hooks() {
		if ( ! self::$hooks_attached ) {
			return;
		}

		self::$hooks_attached = false;

		remove_filter( 'woocommerce_product_get_manage_stock', array( __CLASS__, 'filter_manage_stock' ), 10 );
		remove_filter( 'woocommerce_product_variation_get_manage_stock', array( __CLASS__, 'filter_manage_stock' ), 10 );
		remove_filter( 'woocommerce_product_get_stock_quantity', array( __CLASS__, 'filter_stock_quantity' ), 10 );
		remove_filter( 'woocommerce_product_variation_get_stock_quantity', array( __CLASS__, 'filter_stock_quantity' ), 10 );
		remove_filter( 'woocommerce_product_is_in_stock', array( __CLASS__, 'filter_is_in_stock' ), 10 );
		remove_filter( 'woocommerce_product_backorders_allowed', array( __CLASS__, 'filter_backorders_allowed' ), 10 );
	}

	/**
	 * Back-compat no-op. Core cart validation is no longer removed; deal inventory is
	 * validated by an additional woocommerce_check_cart_items callback instead.
	 *
	 * @return void
	 */
	public static function replace_cart_stock_validation() {
	}

	/**
	 * Core cart stock check: custom deal inventory is validated by check_cart_items(),
	 * so ignore native held-stock maths for those products only.
	 *
	 * @param bool                 $not_enough Core result.
	 * @param WC_Product           $product    Product.
	 * @param array<string, mixed> $values     Cart item.
	 * @return bool
	 */
	public static function filter_required_stock_is_not_enough( $not_enough, $product, $values ) {
		unset( $values );

		if ( ! $not_enough || ! $product instanceof WC_Product ) {
			return $not_enough;
		}

		if ( WPEXT_Dealpulse_Inventory_Module::product_uses_custom_inventory( $product ) ) {
			return false;
		}

		return $not_enough;
	}

	/**
	 * Block checkout: validate each cart line against deal inventory.
	 *
	 * @param WC_Product $product   Product.
	 * @param array      $cart_item Cart line.
	 * @return void
	 */
	public static function validate_store_api_cart_item( $product, $cart_item ) {
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$qty = isset( $cart_item['quantity'] ) ? (int) $cart_item['quantity'] : 0;
		self::assert_product_quantity_available( $product, $qty );
	}

	/**
	 * Block + classic: validate order lines before ReserveStock runs.
	 *
	 * @param WC_Order $order  Order.
	 * @param WP_Error $errors Errors.
	 * @return void
	 */
	public static function validate_order_before_payment( $order, $errors ) {
		if ( ! $order instanceof WC_Order || ! is_wp_error( $errors ) ) {
			return;
		}

		foreach ( $order->get_items() as $item ) {
			if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) {
				continue;
			}

			$product = $item->get_product();
			if ( ! $product ) {
				continue;
			}

			try {
				self::assert_product_quantity_available( $product, (int) $item->get_quantity() );
			} catch ( Exception $e ) {
				$errors->add( 'wpext_dealpulse_inventory', $e->getMessage() );
			}
		}
	}

	/**
	 * Remember which order ReserveStock is holding stock for. Never changes the hold
	 * duration: other products in the order keep their normal stock hold.
	 *
	 * @param int           $minutes Hold duration.
	 * @param WC_Order|null $order   Order.
	 * @return int
	 */
	public static function filter_hold_stock_minutes( $minutes, $order ) {
		self::$reserving_order_id = $order instanceof WC_Order ? (int) $order->get_id() : 0;

		return $minutes;
	}

	/**
	 * ReserveStock: custom deal inventory lines are not held against native _stock.
	 *
	 * @param int|float                   $quantity Quantity.
	 * @param WC_Order|mixed              $order    Order.
	 * @param WC_Order_Item_Product|mixed $item     Line item.
	 * @return int|float
	 */
	public static function filter_order_item_quantity( $quantity, $order, $item ) {
		if (
			self::$reserving_order_id <= 0
			|| ! $order instanceof WC_Order
			|| (int) $order->get_id() !== self::$reserving_order_id
			|| ! is_a( $item, 'WC_Order_Item_Product' )
		) {
			return $quantity;
		}

		$product = $item->get_product();
		if ( $product && WPEXT_Dealpulse_Inventory_Module::product_uses_custom_inventory( $product ) ) {
			return 0;
		}

		return $quantity;
	}

	/**
	 * Native stock reduce: only custom deal inventory lines are skipped (tracked in the
	 * counter table). Every other line is reduced by WooCommerce as usual.
	 *
	 * @param bool           $reduce Whether WC may reduce stock.
	 * @param WC_Order|false $order  Order.
	 * @return bool
	 */
	public static function filter_can_reduce_order_stock( $reduce, $order ) {
		if ( ! $reduce || ! $order instanceof WC_Order ) {
			return $reduce;
		}

		self::begin_order_stock_change( $order, true );

		return $reduce;
	}

	/**
	 * Native stock restore: read raw WooCommerce stock while restoring.
	 *
	 * @param bool           $restore Whether WC may restore stock.
	 * @param WC_Order|false $order   Order.
	 * @return bool
	 */
	public static function filter_can_restore_order_stock( $restore, $order ) {
		if ( ! $restore || ! $order instanceof WC_Order ) {
			return $restore;
		}

		self::begin_order_stock_change( $order, false );

		return $restore;
	}

	/**
	 * Detach deal stock overlays while WooCommerce writes native stock, and skip custom lines.
	 *
	 * @param WC_Order $order       Order.
	 * @param bool     $skip_custom Whether to skip custom deal inventory lines.
	 * @return void
	 */
	private static function begin_order_stock_change( $order, $skip_custom ) {
		$skip = array();

		if ( $skip_custom ) {
			foreach ( $order->get_items() as $item ) {
				if ( ! is_a( $item, 'WC_Order_Item_Product' ) ) {
					continue;
				}

				$product = $item->get_product();
				if ( ! $product ) {
					continue;
				}

				$mode = (string) $item->get_meta( WPEXT_Dealpulse_Inventory_Module::ITEM_META_MODE, true );
				if ( '' === $mode ) {
					$mode = WPEXT_Dealpulse_Inventory_Module::product_uses_custom_inventory( $product ) ? 'custom' : '';
				}

				if ( 'custom' === $mode ) {
					$skip[ (int) $product->get_id() ] = true;
				}
			}
		}

		self::$stock_change_skip_ids = $skip;
		self::detach_product_stock_hooks();

		add_filter( 'woocommerce_product_get_manage_stock', array( __CLASS__, 'filter_manage_stock_during_stock_change' ), 10, 2 );
		add_filter( 'woocommerce_product_variation_get_manage_stock', array( __CLASS__, 'filter_manage_stock_during_stock_change' ), 10, 2 );
	}

	/**
	 * Re-attach overlays after WooCommerce finished reducing/restoring native stock.
	 *
	 * @return void
	 */
	public static function end_order_stock_change() {
		if ( null === self::$stock_change_skip_ids ) {
			return;
		}

		self::$stock_change_skip_ids = null;

		remove_filter( 'woocommerce_product_get_manage_stock', array( __CLASS__, 'filter_manage_stock_during_stock_change' ), 10 );
		remove_filter( 'woocommerce_product_variation_get_manage_stock', array( __CLASS__, 'filter_manage_stock_during_stock_change' ), 10 );

		if ( class_exists( 'WPEXT_Dealpulse_Inventory_Module' ) ) {
			WPEXT_Dealpulse_Inventory_Module::flush_stock_context_cache();
		}

		self::attach_product_stock_hooks();
	}

	/**
	 * During native reduce/restore: custom deal inventory lines are not managed by native
	 * stock; quantity / in-stock overlays stay detached so WooCommerce saves raw values.
	 *
	 * @param bool|string $manage_stock Current value.
	 * @param WC_Product  $product      Product.
	 * @return bool|string
	 */
	public static function filter_manage_stock_during_stock_change( $manage_stock, $product ) {
		if ( ! is_array( self::$stock_change_skip_ids ) || ! $product instanceof WC_Product ) {
			return $manage_stock;
		}

		if ( isset( self::$stock_change_skip_ids[ (int) $product->get_id() ] ) ) {
			return false;
		}

		// Existing-stock deal products keep reducing the native pool (same as the overlay).
		return self::filter_manage_stock( $manage_stock, $product );
	}

	/**
	 * Summary.
	 * @param bool       $manage_stock Current value.
	 * @param WC_Product $product      Product.
	 * @return bool|string
	 */
	public static function filter_manage_stock( $manage_stock, $product ) {
		if ( ! self::should_apply_stock_filters( $product ) ) {
			return $manage_stock;
		}

		$context = WPEXT_Dealpulse_Inventory_Module::get_stock_context_for_product( $product );
		if ( ! is_array( $context ) ) {
			return $manage_stock;
		}

		if ( 'custom' === ( $context['quantity_mode'] ?? '' ) ) {
			return $manage_stock;
		}

		return true;
	}

	/**
	 * Summary.
	 * @param int|null   $quantity Current quantity.
	 * @param WC_Product $product  Product.
	 * @return int|null
	 */
	public static function filter_stock_quantity( $quantity, $product ) {
		if ( ! self::should_apply_stock_filters( $product ) ) {
			return $quantity;
		}

		$remaining = WPEXT_Dealpulse_Inventory_Module::get_purchasable_remaining( $product );

		return null === $remaining ? $quantity : $remaining;
	}

	/**
	 * Summary.
	 * @param bool       $in_stock Current value.
	 * @param WC_Product $product  Product.
	 * @return bool
	 */
	public static function filter_is_in_stock( $in_stock, $product ) {
		if ( ! self::should_apply_stock_filters( $product ) ) {
			return $in_stock;
		}

		$remaining = WPEXT_Dealpulse_Inventory_Module::get_purchasable_remaining( $product );

		return null === $remaining ? $in_stock : $remaining > 0;
	}

	/**
	 * Summary.
	 * @param bool       $allowed    Current value.
	 * @param int        $product_id Product id.
	 * @param WC_Product $product    Product.
	 * @return bool
	 */
	public static function filter_backorders_allowed( $allowed, $product_id, $product ) {
		unset( $product_id );

		if ( ! self::should_apply_stock_filters( $product ) ) {
			return $allowed;
		}

		if ( ! WPEXT_Dealpulse_Inventory_Module::product_has_deal_stock( $product ) ) {
			return $allowed;
		}

		return false;
	}

	/**
	 * Summary.
	 * @param bool              $passed         Validation result.
	 * @param int               $product_id     Product id.
	 * @param int               $quantity       Quantity.
	 * @param int               $variation_id   Variation id.
	 * @param array<int, mixed> $variations Variation attributes.
	 * @return bool
	 */
	public static function validate_add_to_cart( $passed, $product_id, $quantity, $variation_id = 0, $variations = array() ) {
		unset( $variations );

		if ( ! $passed ) {
			return false;
		}

		$line_id = $variation_id > 0 ? (int) $variation_id : (int) $product_id;
		$product = wc_get_product( $line_id );
		if ( ! $product ) {
			return $passed;
		}

		try {
			$cart_qty = self::get_cart_quantity_for_product( $product );
			self::assert_product_quantity_available( $product, $cart_qty + (int) $quantity );
		} catch ( Exception $e ) {
			wc_add_notice( $e->getMessage(), 'error' );

			return false;
		}

		return $passed;
	}

	/**
	 * Summary.
	 * @param int|float  $maximum   Current maximum.
	 * @param WC_Product $product   Product.
	 * @param array|null $cart_item Cart item.
	 * @return int|float
	 */
	public static function filter_store_api_quantity_maximum( $maximum, $product, $cart_item ) {
		unset( $cart_item );

		$remaining = WPEXT_Dealpulse_Inventory_Module::get_purchasable_remaining( $product );
		if ( null === $remaining ) {
			return $maximum;
		}

		if ( $remaining <= 0 ) {
			return 0;
		}

		if ( is_numeric( $maximum ) && (float) $maximum > 0 ) {
			return min( (float) $maximum, $remaining );
		}

		return $remaining;
	}

	/**
	 * Additional cart validation for products with a custom deal inventory limit.
	 * WooCommerce core stock validation keeps running for every product.
	 *
	 * @return bool
	 */
	public static function check_cart_items() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return true;
		}

		$lines = array();

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['data'] ) || ! $cart_item['data'] instanceof WC_Product ) {
				continue;
			}

			$product    = $cart_item['data'];
			$product_id = (int) $product->get_id();

			if ( ! isset( $lines[ $product_id ] ) ) {
				$lines[ $product_id ] = array(
					'product' => $product,
					'qty'     => 0,
				);
			}

			$lines[ $product_id ]['qty'] += (int) ( $cart_item['quantity'] ?? 0 );
		}

		$valid = true;

		foreach ( $lines as $line ) {
			$product = $line['product'];

			// Existing-stock mode uses the native pool, which WooCommerce core already validates.
			if ( ! WPEXT_Dealpulse_Inventory_Module::product_uses_custom_inventory( $product ) ) {
				continue;
			}

			$remaining = WPEXT_Dealpulse_Inventory_Module::get_purchasable_remaining( $product );

			// Remaining 0 is reported by core as "not in stock".
			if ( null === $remaining || $remaining <= 0 ) {
				continue;
			}

			try {
				self::assert_product_quantity_available( $product, (int) $line['qty'] );
			} catch ( Exception $e ) {
				wc_add_notice( $e->getMessage(), 'error' );
				$valid = false;
			}
		}

		return $valid;
	}

	/**
	 * Summary.
	 * @param WC_Product $product  Product.
	 * @param int        $quantity Required quantity.
	 * @return void
	 */
	private static function assert_product_quantity_available( $product, $quantity ) {
		$remaining = WPEXT_Dealpulse_Inventory_Module::get_purchasable_remaining( $product );
		if ( null === $remaining || $quantity <= $remaining ) {
			return;
		}

		throw new Exception(
			sprintf(
				/* translators: 1: product name, 2: remaining stock */
				esc_html__( 'Sorry, we only have %2$d of "%1$s" left for this deal.', 'dealpulse' ),
				esc_html( $product->get_name() ),
				absint( $remaining )
			)
		);
	}

	/**
	 * Summary.
	 * @param WC_Product $product Product.
	 * @return int
	 */
	private static function get_cart_quantity_for_product( $product ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return 0;
		}

		$managed_id = (int) $product->get_stock_managed_by_id();
		$qty        = 0;

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['data'] ) || ! is_object( $cart_item['data'] ) ) {
				continue;
			}

			if ( (int) $cart_item['data']->get_stock_managed_by_id() === $managed_id ) {
				$qty += (int) ( $cart_item['quantity'] ?? 0 );
			}
		}

		return $qty;
	}
}
