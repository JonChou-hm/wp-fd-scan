<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single source of truth for turning "render the checkout form here" into
 * actual HTML. Both the Gutenberg block and the Elementor widget call
 * Quickout_Checkout_Renderer::render() instead of duplicating markup.
 */
class Quickout_Checkout_Renderer {

	const OVERRIDE_WIDGET_TYPES = array( 'quickout-checkout-form', 'quickout-funnel-landing' );

	public static function init() {
		add_filter( 'woocommerce_coupons_enabled', array( __CLASS__, 'maybe_override_coupon' ), 30 );
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'maybe_override_order_notes' ), 30 );
		add_filter( 'woocommerce_order_button_text', array( __CLASS__, 'maybe_override_button_text' ) );
	}

	/**
	 * @param array $args {
	 *   @type string      $layout           'one-column'|'two-column'
	 *   @type string      $button_text      Custom "Place order" button text. `{total}` is
	 *                                       replaced client-side with the live cart total —
	 *                                       leave blank to keep WooCommerce's default text.
	 *   @type bool|null   $show_coupon      Overrides the funnel's coupon setting for this
	 *                                       widget. null = inherit the funnel setting.
	 *   @type bool|null   $show_order_notes Same, for the "Additional information" field.
	 * }
	 */
	public static function render( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'layout'           => 'two-column',
				'button_text'      => '',
				'show_coupon'      => null,
				'show_order_notes' => null,
			)
		);

		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return '<p>' . esc_html__( 'Checkout is unavailable right now.', 'quickout' ) . '</p>';
		}

		if ( WC()->cart->is_empty() ) {
			return '<p>' . esc_html__( 'Your cart is empty — add a product before reaching checkout.', 'quickout' ) . '</p>';
		}

		wp_enqueue_style( 'quickout-checkout' );

		if ( $args['button_text'] ) {
			wp_enqueue_script( 'quickout-checkout-extras', QUICKOUT_URL . 'assets/js/checkout-extras.js', array( 'jquery' ), QUICKOUT_VERSION, true );
		}

		ob_start();
		printf( '<div id="quickout-checkout-form" class="quickout-checkout quickout-checkout--%s">', esc_attr( sanitize_html_class( $args['layout'] ) ) );

		/**
		 * Pro (multistep/order bumps) hooks in before the native form via
		 * this action; on the free plan nothing is attached here.
		 */
		do_action( 'quickout_before_checkout_form', $args );

		echo do_shortcode( '[woocommerce_checkout]' );

		do_action( 'quickout_after_checkout_form', $args );

		echo '</div>';

		return ob_get_clean();
	}

	/**
	 * Reads the widget-level overrides straight from the step's own saved
	 * Elementor data rather than anything cached earlier in the request.
	 * WooCommerce's `update_checkout` AJAX refresh re-renders the payment/
	 * button section (where the Place Order button text and coupon toggle
	 * actually live) in a completely separate HTTP request that WordPress
	 * resolves against `?wc-ajax=update_order_review`, not the funnel step's
	 * own URL — so `is_singular( Quickout_Step_CPT::POST_TYPE )` is FALSE
	 * there even though the shopper never left the funnel page. Falling
	 * back to the step ID that Quickout_Step_Router::remember_current_step()
	 * already stores in the WC session on every real page load is what
	 * makes this resolve correctly on both the initial render and every
	 * later AJAX refresh.
	 */
	private static function get_overrides() {
		$post_id = is_singular( Quickout_Step_CPT::POST_TYPE ) ? get_queried_object_id() : 0;

		if ( ! $post_id && function_exists( 'WC' ) && WC()->session ) {
			$post_id = (int) WC()->session->get( 'quickout_active_step_id' );
		}

		if ( ! $post_id ) {
			return array();
		}

		$raw = get_post_meta( $post_id, '_elementor_data', true );
		if ( ! $raw ) {
			return array();
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return array();
		}

		$settings = self::find_checkout_widget_settings( $data );
		if ( null === $settings ) {
			return array();
		}

		return array(
			'button_text'      => isset( $settings['button_text'] ) ? $settings['button_text'] : '',
			'show_coupon'      => self::tri_state_to_bool( $settings['show_coupon'] ?? 'inherit' ),
			'show_order_notes' => self::tri_state_to_bool( $settings['show_order_notes'] ?? 'inherit' ),
		);
	}

	private static function find_checkout_widget_settings( $elements ) {
		foreach ( (array) $elements as $element ) {
			if ( isset( $element['widgetType'] ) && in_array( $element['widgetType'], self::OVERRIDE_WIDGET_TYPES, true ) ) {
				return isset( $element['settings'] ) ? $element['settings'] : array();
			}
			if ( ! empty( $element['elements'] ) ) {
				$found = self::find_checkout_widget_settings( $element['elements'] );
				if ( null !== $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	private static function tri_state_to_bool( $value ) {
		if ( 'show' === $value ) {
			return true;
		}
		if ( 'hide' === $value ) {
			return false;
		}
		return null;
	}

	public static function maybe_override_coupon( $show ) {
		$overrides = self::get_overrides();
		if ( isset( $overrides['show_coupon'] ) && null !== $overrides['show_coupon'] ) {
			return (bool) $overrides['show_coupon'];
		}
		return $show;
	}

	public static function maybe_override_order_notes( $fields ) {
		$overrides = self::get_overrides();
		if ( isset( $overrides['show_order_notes'] ) && false === $overrides['show_order_notes'] ) {
			unset( $fields['order']['order_comments'] );
		}
		return $fields;
	}

	/**
	 * `{total}` is a merge tag, not literal text — a small inline script
	 * swaps it for the live formatted cart total on load and again every
	 * time WooCommerce's own `updated_checkout` event fires, so a merchant
	 * can write something like "Order Now — {total}" and have it always
	 * match the real total (the same price-in-button pattern used on
	 * wellreach.shop's checkout).
	 */
	public static function maybe_override_button_text( $text ) {
		$overrides = self::get_overrides();
		return ! empty( $overrides['button_text'] ) ? $overrides['button_text'] : $text;
	}
}
