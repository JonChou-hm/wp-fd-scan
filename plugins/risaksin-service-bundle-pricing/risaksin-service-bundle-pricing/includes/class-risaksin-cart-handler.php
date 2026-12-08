<?php
/**
 * Cart Handler - hooks into WooCommerce cart to apply per-line-item
 * discounts from the winning rule.
 *
 * @package RisaksinServiceBundlePricing
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class RISAKSIN_Cart_Handler
 */
class RISAKSIN_Cart_Handler {

	/**
	 * Main plugin instance.
	 *
	 * @var RISAKSIN_Plugin
	 */
	protected $plugin;

	/**
	 * Re-entry guard so our price mutation doesn't recurse when WooCommerce
	 * triggers cart recalculation from within our own callback.
	 *
	 * @var bool
	 */
	protected $applying = false;

	/**
	 * Prices seen in this request, keyed by spl_object_id() of the cart item's product.
	 *
	 * WooCommerce recalculates the cart several times per request with the same
	 * product objects. Each entry remembers the price before our discount
	 * ('original') and the price we set ('set'), so every pass starts again from
	 * the original price instead of discounting an already discounted price.
	 * It also holds the product itself ('product'), so PHP cannot free the
	 * object and give its ID to a different product later in the request.
	 *
	 * @var array
	 */
	protected $prices = array();

	/**
	 * Constructor.
	 *
	 * @param RISAKSIN_Plugin $plugin Main plugin instance.
	 */
	public function __construct( RISAKSIN_Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	/**
	 * Register WooCommerce hooks.
	 */
	public function register_hooks() {
		// Core hook: mutate line item prices before totals are computed.
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'apply_bundle_discounts' ), 20, 1 );

		// Also when the cart is loaded from the session. WooCommerce does not
		// recalculate a loaded cart on every page, and the classic mini cart
		// would otherwise show full prices next to discounted totals.
		add_action( 'woocommerce_cart_loaded_from_session', array( $this, 'apply_bundle_discounts' ), 20, 1 );

		// "Bundle discount" row in the classic cart and checkout totals.
		add_action( 'woocommerce_cart_totals_before_order_total', array( $this, 'render_applied_rule_notice' ) );
		add_action( 'woocommerce_review_order_before_order_total', array( $this, 'render_applied_rule_notice' ) );

		// "Bundle discount: 10% off (…)" under the item name, in both the classic and the block cart.
		add_filter( 'woocommerce_get_item_data', array( $this, 'add_item_data' ), 10, 2 );

		// Crossed-out original price in the classic cart and mini cart. The block cart does this on its own.
		add_filter( 'woocommerce_cart_item_price', array( $this, 'show_original_price' ), 10, 2 );

		// Record the discount on the order (classic and block checkout both use this hook).
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'add_order_item_meta' ), 10, 4 );
		add_filter( 'woocommerce_order_item_display_meta_key', array( $this, 'order_item_meta_label' ), 10, 2 );
	}

	/**
	 * Main entry point: apply per-line-item discounts based on the winning rule.
	 *
	 * @param WC_Cart $cart Cart object.
	 */
	public function apply_bundle_discounts( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		if ( ! ( $cart instanceof WC_Cart ) ) {
			return;
		}
		if ( $this->applying ) {
			return;
		}

		$this->applying = true;

		try {
			$engine = $this->plugin->get_rules_engine();
			$this->plugin->set_last_applied_rule( null );

			// 1. Undo any discount from an earlier pass, and map cart_item_key => service group slug.
			$item_group_map = array();
			$present_groups = array();
			$subtotal       = 0.0;
			foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
				unset( $cart->cart_contents[ $cart_item_key ]['risaksin_applied'] );

				if ( ! isset( $cart_item['data'] ) || ! $cart_item['data'] instanceof WC_Product ) {
					continue;
				}
				$this->restore_original_price( $cart_item['data'] );
				$subtotal += (float) $cart_item['data']->get_price( 'edit' ) * (float) ( isset( $cart_item['quantity'] ) ? $cart_item['quantity'] : 1 );

				$product_id = ! empty( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : $cart_item['product_id'];
				$group_slug = $engine->get_group_for_product( $product_id );
				if ( null !== $group_slug ) {
					$item_group_map[ $cart_item_key ] = $group_slug;
					$present_groups[]                 = $group_slug;
				}
			}

			$present_groups = array_values( array_unique( $present_groups ) );

			// 2. Find the winning rule (single rule, priority + specificity).
			$winning_rule = $engine->find_matching_rule(
				$present_groups,
				array(
					'source'   => 'cart',
					'cart'     => $cart,
					'subtotal' => $subtotal,
				)
			);
			if ( null === $winning_rule ) {
				return;
			}

			$discounts   = isset( $winning_rule['discounts'] ) ? (array) $winning_rule['discounts'] : array();
			$applied_any = false;

			// 3. Apply per-line-item price adjustments.
			foreach ( $item_group_map as $cart_item_key => $group_slug ) {
				$percent        = isset( $discounts[ $group_slug ] ) ? max( 0, min( 100, (float) $discounts[ $group_slug ] ) ) : 0;
				$product        = $cart->cart_contents[ $cart_item_key ]['data'];
				$object_id      = spl_object_id( $product );
				$original_price = $this->prices[ $object_id ]['original'];
				if ( $original_price <= 0 ) {
					continue;
				}

				/**
				 * Filter the discounted price of one item in a bundle.
				 *
				 * Extensions use this to give other kinds of discount, such as a
				 * fixed amount off. Return the original price to give no discount.
				 *
				 * @since 0.1.0
				 *
				 * @param float  $new_price      Price after the rule's percentage for this group (the original price if 0%).
				 * @param float  $original_price Price before the bundle discount.
				 * @param string $group_slug     Service group of the item.
				 * @param array  $winning_rule   The rule that applies to the cart.
				 * @param array  $cart_item      Cart item.
				 */
				$new_price = (float) apply_filters( 'risaksin_discounted_price', $original_price * ( 1 - ( $percent / 100 ) ), $original_price, $group_slug, $winning_rule, $cart->cart_contents[ $cart_item_key ] );
				$new_price = max( 0, $new_price );
				if ( $new_price >= $original_price ) {
					continue;
				}

				$product->set_price( $new_price );
				$this->prices[ $object_id ]['set'] = (float) $product->get_price( 'edit' );
				$applied_any                       = true;

				// Stash metadata on the cart item for display / reporting.
				$cart->cart_contents[ $cart_item_key ]['risaksin_applied'] = array(
					'rule_id'          => isset( $winning_rule['id'] ) ? $winning_rule['id'] : '',
					'rule_label'       => isset( $winning_rule['label'] ) ? $winning_rule['label'] : '',
					'group'            => $group_slug,
					'percent'          => $percent,
					'original_price'   => $original_price,
					'discounted_price' => $new_price,
					'saving'           => $original_price - $new_price,
				);
			}

			if ( $applied_any ) {
				$this->plugin->set_last_applied_rule( $winning_rule );
			}
		} finally {
			$this->applying = false;
		}
	}

	/**
	 * Put back the price a product had before our discount, and remember it.
	 *
	 * If the price is still the one we set on an earlier pass, it is reset to the
	 * remembered original. If something else changed it since, the new price is
	 * taken as the original.
	 *
	 * @param WC_Product $product Cart item product.
	 */
	protected function restore_original_price( WC_Product $product ) {
		$object_id = spl_object_id( $product );
		$current   = (float) $product->get_price( 'edit' );
		$original  = $current;

		if ( isset( $this->prices[ $object_id ] )
			&& $this->prices[ $object_id ]['product'] === $product
			&& null !== $this->prices[ $object_id ]['set']
			&& abs( $current - $this->prices[ $object_id ]['set'] ) < 0.000001
		) {
			$original = $this->prices[ $object_id ]['original'];
			$product->set_price( $original );
		}

		$this->prices[ $object_id ] = array(
			'product'  => $product,
			'original' => $original,
			'set'      => null,
		);
	}

	/**
	 * Render a small notice in the classic cart/checkout totals telling the
	 * customer which bundle discount is active.
	 */
	public function render_applied_rule_notice() {
		$rule = $this->plugin->get_last_applied_rule();
		if ( empty( $rule ) || empty( $rule['label'] ) ) {
			return;
		}

		echo '<tr class="risaksin-bundle-applied"><th>';
		echo esc_html__( 'Bundle discount', 'risaksin-service-bundle-pricing' );
		echo '</th><td data-title="' . esc_attr__( 'Bundle discount', 'risaksin-service-bundle-pricing' ) . '">';
		echo esc_html( $rule['label'] );
		echo '</td></tr>';
	}

	/**
	 * Show the discount under the item name in the cart, checkout and mini cart.
	 *
	 * @param array $item_data Item data rows.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public function add_item_data( $item_data, $cart_item ) {
		$text = $this->discount_text( $cart_item );
		if ( '' === $text ) {
			return $item_data;
		}

		$item_data   = (array) $item_data;
		$item_data[] = array(
			'key'   => __( 'Bundle discount', 'risaksin-service-bundle-pricing' ),
			'value' => $text,
		);

		return $item_data;
	}

	/**
	 * Save the bundle discount on the order line item.
	 *
	 * The visible meta shows on the order screen, in emails and on the
	 * customer's order page. The hidden meta keeps the numbers for reporting.
	 *
	 * @param WC_Order_Item_Product $item          Order line item.
	 * @param string                $cart_item_key Cart item key.
	 * @param array                 $values        Cart item.
	 * @param WC_Order              $order         Order.
	 */
	public function add_order_item_meta( $item, $cart_item_key, $values, $order ) {
		$text = $this->discount_text( $values );
		if ( '' === $text || ! $item instanceof WC_Order_Item_Product ) {
			return;
		}

		$applied  = $values['risaksin_applied'];
		$quantity = isset( $values['quantity'] ) ? (float) $values['quantity'] : 1;

		$item->add_meta_data( 'risaksin_bundle_discount', $text, true );
		$item->add_meta_data( '_risaksin_rule_id', (string) $applied['rule_id'], true );
		$item->add_meta_data( '_risaksin_rule_label', (string) $applied['rule_label'], true );
		$item->add_meta_data( '_risaksin_saving', wc_format_decimal( (float) $applied['saving'] * $quantity, wc_get_price_decimals() ), true );

		if ( $order instanceof WC_Order ) {
			$order->update_meta_data( '_risaksin_bundle_discount', 'yes' );
		}
	}

	/**
	 * Show a readable label for the order item meta.
	 *
	 * @param string       $display_key Meta key shown.
	 * @param WC_Meta_Data $meta        Meta object.
	 * @return string
	 */
	public function order_item_meta_label( $display_key, $meta ) {
		if ( is_object( $meta ) && isset( $meta->key ) && 'risaksin_bundle_discount' === $meta->key ) {
			return __( 'Bundle discount', 'risaksin-service-bundle-pricing' );
		}
		return $display_key;
	}

	/**
	 * Text such as "10% off (Waste + recycling bundle)" for a discounted cart item.
	 *
	 * @param array $cart_item Cart item.
	 * @return string Empty when the item has no bundle discount.
	 */
	protected function discount_text( $cart_item ) {
		if ( empty( $cart_item['risaksin_applied'] ) || ! is_array( $cart_item['risaksin_applied'] ) ) {
			return '';
		}

		$applied  = $cart_item['risaksin_applied'];
		$original = isset( $applied['original_price'] ) ? (float) $applied['original_price'] : 0;
		$new      = isset( $applied['discounted_price'] ) ? (float) $applied['discounted_price'] : $original;
		if ( $original <= 0 || $new >= $original ) {
			return '';
		}

		$percent = isset( $applied['percent'] ) ? (float) $applied['percent'] : 0;
		if ( $percent > 0 && abs( $original * ( 1 - $percent / 100 ) - $new ) < 0.0001 ) {
			/* translators: %s: discount percentage */
			$amount = sprintf( __( '%s%% off', 'risaksin-service-bundle-pricing' ), $this->format_percent( $percent ) );
		} else {
			/* translators: %s: amount saved per item, with currency */
			$amount = sprintf( __( '%s off each', 'risaksin-service-bundle-pricing' ), html_entity_decode( wp_strip_all_tags( wc_price( $original - $new ) ), ENT_QUOTES, 'UTF-8' ) );
		}

		if ( empty( $applied['rule_label'] ) ) {
			return $amount;
		}

		/* translators: 1: discount, such as "10% off", 2: name of the bundle discount */
		return sprintf( __( '%1$s (%2$s)', 'risaksin-service-bundle-pricing' ), $amount, $applied['rule_label'] );
	}

	/**
	 * Show the original price crossed out next to the discounted price.
	 *
	 * @param string $price_html Price HTML.
	 * @param array  $cart_item  Cart item.
	 * @return string
	 */
	public function show_original_price( $price_html, $cart_item ) {
		if ( empty( $cart_item['risaksin_applied']['original_price'] ) || ! isset( $cart_item['data'] ) || ! $cart_item['data'] instanceof WC_Product || ! WC()->cart ) {
			return $price_html;
		}

		$product = $cart_item['data'];
		$args    = array( 'price' => (float) $cart_item['risaksin_applied']['original_price'] );

		if ( WC()->cart->display_prices_including_tax() ) {
			$from = wc_get_price_including_tax( $product, $args );
			$to   = wc_get_price_including_tax( $product );
		} else {
			$from = wc_get_price_excluding_tax( $product, $args );
			$to   = wc_get_price_excluding_tax( $product );
		}

		if ( $from <= $to ) {
			return $price_html;
		}

		return wc_format_sale_price( $from, $to );
	}

	/**
	 * Format a percentage without needless decimals.
	 *
	 * @param float $percent Percentage.
	 * @return string
	 */
	protected function format_percent( $percent ) {
		return number_format_i18n( $percent, floor( $percent ) === $percent ? 0 : 2 );
	}
}
