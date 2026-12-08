<?php
/**
 * Storzen Module — Order Bump (Free: 1 slot, text-only)
 *
 * Displays a single order bump offer on the checkout page.
 * Free tier: 1 bump slot, text + price only (no image, no timer).
 *
 * The bump renders via woocommerce_review_order_before_payment hook.
 * Accepting adds the bump product to the cart via AJAX.
 *
 * @package storzen
 * @since   1.1.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Storzen_Module_Order_Bump' ) ) {

	class Storzen_Module_Order_Bump {

		public function __construct() {
			add_action( 'woocommerce_review_order_before_payment', array( $this, 'render' ) );
			add_action( 'wp_ajax_storzen_add_bump',        array( $this, 'ajax_add_bump' ) );
			add_action( 'wp_ajax_nopriv_storzen_add_bump', array( $this, 'ajax_add_bump' ) );
			add_action( 'wp_enqueue_scripts',              array( $this, 'enqueue_assets' ) );
		}

		private function s( $key ) {
			return storzen_module_setting( 'order_bump', $key );
		}

		public function enqueue_assets() {
			if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
				return;
			}
			wp_enqueue_style(
				'storzen-order-bump',
				STORZEN_ROOT_URL . 'assets/css/modules/order-bump.css',
				array(),
				STORZEN_VERSION
			);
			wp_enqueue_script(
				'storzen-order-bump',
				STORZEN_ROOT_URL . 'assets/js/modules/order-bump.js',
				array( 'jquery' ),
				STORZEN_VERSION,
				true
			);
			wp_localize_script( 'storzen-order-bump', 'szOrderBump', array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'storzen_order_bump' ),
			) );
		}

		public function render() {

			$product_id = (int) $this->s( 'product_id' );
			if ( $product_id <= 0 ) {
				return;
			}

			$product = wc_get_product( $product_id );
			if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				return;
			}

			// Don't show if already in cart
			foreach ( WC()->cart->get_cart() as $item ) {
				if ( (int) $item['product_id'] === $product_id ) {
					return;
				}
			}

			$headline   = $this->s( 'headline' )    ?: __( '🎁 Special One-Time Offer!', 'storzen' );
			$body_text  = $this->s( 'body_text' )   ?: '';
			$cta_label  = $this->s( 'cta_label' )   ?: __( 'Yes! Add this to my order', 'storzen' );
			$bump_color = sanitize_hex_color( (string) ( $this->s( 'border_color' ) ?: '#16a34a' ) );
			$btn_color  = sanitize_hex_color( (string) ( $this->s( 'btn_color' )    ?: '#16a34a' ) );

			printf(
				'<div class="sz-order-bump" data-product-id="%d" style="border-color:%s;">',
				absint( $product_id ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- absint() for %d specifier
				esc_attr( $bump_color )
			);

			echo '<div class="sz-order-bump__inner">';

			// Checkbox + headline
			printf(
				'<label class="sz-order-bump__label"><input type="checkbox" class="sz-ob-checkbox" data-product-id="%d" data-nonce="%s"> <span class="sz-ob-headline">%s</span></label>',
				absint( $product_id ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- absint() for %d specifier
				esc_attr( wp_create_nonce( 'storzen_order_bump' ) ),
				wp_kses_post( $headline )
			);

			// Price
			printf(
				'<div class="sz-ob-product"><span class="sz-ob-name">%s</span> — <span class="sz-ob-price">%s</span></div>',
				esc_html( $product->get_name() ),
				wp_kses_post( $product->get_price_html() )
			);

			// Body text
			if ( '' !== trim( (string) $body_text ) ) {
				printf( '<p class="sz-ob-body">%s</p>', wp_kses_post( $body_text ) );
			}

			// CTA button
			printf(
				'<button type="button" class="sz-ob-cta button" data-product-id="%d" data-nonce="%s" style="background-color:%s;">%s</button>',
				absint( $product_id ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- absint() for %d specifier
				esc_attr( wp_create_nonce( 'storzen_order_bump' ) ),
				esc_attr( $btn_color ),
				esc_html( $cta_label )
			);

			echo '</div></div>';
		}

		public function ajax_add_bump() {
			check_ajax_referer( 'storzen_order_bump', 'nonce' );

			// sanitize_text_field() returns '' for arrays/objects, so non-scalar input is rejected below.
			$raw_product_id = isset( $_POST['product_id'] ) ? sanitize_text_field( wp_unslash( $_POST['product_id'] ) ) : '';
			$product_id     = preg_match( '/^[0-9]+$/D', $raw_product_id )
				? absint( $raw_product_id )
				: 0;
			$configured_product_id = $this->s( 'product_id' );
			$configured_product_id = is_scalar( $configured_product_id ) ? absint( $configured_product_id ) : 0;

			if ( $product_id <= 0 || $configured_product_id <= 0 || $product_id !== $configured_product_id ) {
				wp_send_json_error( array( 'message' => __( 'Invalid product.', 'storzen' ) ), 400 );
			}

			$product = wc_get_product( $configured_product_id );
			if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				wp_send_json_error( array( 'message' => __( 'Product not available.', 'storzen' ) ) );
			}

			// sanitize_key() returns '' for non-scalar input, which fails the whitelist check below.
			$action = isset( $_POST['action_type'] ) ? sanitize_key( wp_unslash( $_POST['action_type'] ) ) : 'add';
			if ( ! in_array( $action, array( 'add', 'remove' ), true ) ) {
				wp_send_json_error( array( 'message' => __( 'Invalid action.', 'storzen' ) ), 400 );
			}

			if ( 'remove' === $action ) {
				foreach ( WC()->cart->get_cart() as $key => $item ) {
					if ( (int) $item['product_id'] === $product_id ) {
						WC()->cart->remove_cart_item( $key );
						break;
					}
				}
				wp_send_json_success( array( 'removed' => true ) );
			}

			WC()->cart->add_to_cart( $product_id, 1 );
			wp_send_json_success( array( 'added' => true ) );
		}
	}
}
