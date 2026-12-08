<?php
/**
 * The frontend-specific functionality of the plugin.
 *
 * @package           TraceSignals
 * @subpackage        Frontend
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The frontend-specific functionality of the plugin.
 */
class Tracesig_Frontend {

	/**
	 * Initialize the class and set its properties.
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'tracesig_enqueue_scripts' ) );

		// Commerce Tracking Hooks.
		if ( Tracesig_Options::tracesig_is_woocommerce_active() ) {
			add_action( 'woocommerce_before_shop_loop', array( $this, 'tracesig_track_view_item_list' ) );
			add_action( 'woocommerce_after_single_product', array( $this, 'tracesig_track_view_item' ) );
			add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'tracesig_track_add_to_cart' ) );
			add_action( 'wp_footer', array( $this, 'tracesig_track_begin_checkout' ), 10 );
			add_action( 'woocommerce_thankyou', array( $this, 'tracesig_track_purchase' ) );
		}
	}

	/**
	 * Enqueue frontend scripts and inline tracking codes.
	 */
	public function tracesig_enqueue_scripts() {

		$ga4_id     = Tracesig_Options::tracesig_get_ga4_id();
		$gads_remarketing_id = Tracesig_Options::tracesig_get_gads_remarketing_id();
		$fb_id      = Tracesig_Options::tracesig_get_fb_pixel_id();
		$ai_enabled = Tracesig_Options::tracesig_is_ai_enabled();

		if ( empty( $ga4_id ) && empty( $gads_remarketing_id ) && empty( $fb_id ) && ! $ai_enabled ) {
			return;
		}


		// Handle Google Tags (GA4 & Google Ads).
		if ( ! empty( $ga4_id ) || ! empty( $gads_remarketing_id ) ) {
			$main_id = ! empty( $ga4_id ) ? $ga4_id : $gads_remarketing_id;
			
			// External script.
			wp_enqueue_script( 'tracesig-gtag', "https://www.googletagmanager.com/gtag/js?id={$main_id}", array(), TRACESIG_VERSION, false );
			
			// Inline config.
			$gtag_init = "
				window.dataLayer = window.dataLayer || [];
				function gtag(){dataLayer.push(arguments);}
			";
			
			if ( Tracesig_Options::tracesig_is_consent_mode_enabled() ) {
				$gtag_init .= "
				gtag('consent', 'default', {
					'ad_storage': 'denied',
					'ad_user_data': 'denied',
					'ad_personalization': 'denied',
					'analytics_storage': 'denied'
				});\n";
			}
			
			$gtag_init .= "gtag('js', new Date());\n";
			
			if ( ! empty( $ga4_id ) ) {
				$gtag_init .= "gtag('config', '" . esc_js( $ga4_id ) . "', { 'send_page_view': true, 'anonymize_ip': true });\n";
			}
			
			if ( ! empty( $gads_remarketing_id ) ) {
				$gtag_init .= "gtag('config', '" . esc_js( $gads_remarketing_id ) . "');\n";
			}

			wp_add_inline_script( 'tracesig-gtag', $gtag_init, 'after' );
		}

		// Handle Facebook Pixel.
		if ( ! empty( $fb_id ) ) {
			$fb_id = esc_js( $fb_id );
			$fb_init = "
				!function(f,b,e,v,n,t,s)
				{if(f.fbq)return;n=f.fbq=function(){n.callMethod?
				n.callMethod.apply(n,arguments):n.queue.push(arguments)};
				if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
				n.queue=[];t=b.createElement(e);t.async=!0;
				t.src=v;s=b.getElementsByTagName(e)[0];
				s.parentNode.insertBefore(t,s)}(window, document,'script',
				'https://connect.facebook.net/en_US/fbevents.js');\n";
			
			if ( Tracesig_Options::tracesig_is_consent_mode_enabled() ) {
				$fb_init .= "				fbq('consent', 'revoke');\n";
			}

			$fb_init .= "				fbq('init', '{$fb_id}');
				fbq('track', 'PageView');
			";
			wp_register_script( 'tracesig-fb-pixel', '', array(), TRACESIG_VERSION, false );
			wp_enqueue_script( 'tracesig-fb-pixel' );
			wp_add_inline_script( 'tracesig-fb-pixel', $fb_init, 'after' );
		}

		// Handle AI Referral Tracking.
		if ( $ai_enabled && ! empty( $ga4_id ) ) {
			wp_register_script( 'tracesig-tracking', TRACESIG_PLUGIN_URL . 'frontend/tracking.js', array(), TRACESIG_VERSION, true );
			wp_localize_script( 'tracesig-tracking', 'tracesig_ai_settings', array(
				'ga4_enabled' => true,
			) );
			wp_enqueue_script( 'tracesig-tracking' );
		}
	}

	/**
	 * Track view_item event on single product pages.
	 */
	public function tracesig_track_view_item() {
		$ga4_id  = Tracesig_Options::tracesig_get_ga4_id();
		$fb_id   = Tracesig_Options::tracesig_get_fb_pixel_id();
		
		if ( empty( $ga4_id ) && empty( $fb_id ) ) {
			return;
		}

		global $product;

		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return;
		}

		$item_data = array(
			'item_id'   => (string) $product->get_id(),
			'item_name' => $product->get_name(),
			'price'     => (float) $product->get_price(),
			'currency'  => get_woocommerce_currency(),
		);

		$script = "
		document.addEventListener('DOMContentLoaded', function() {
			// Google Analytics
			if (typeof gtag === 'function' && '" . esc_js( $ga4_id ) . "' !== '') {
				gtag('event', 'view_item', {
					currency: '" . esc_js( get_woocommerce_currency() ) . "',
					value: " . (float) $product->get_price() . ",
					items: [" . wp_json_encode( $item_data ) . "]
				});
			}
			// Facebook Pixel
			if (typeof fbq === 'function') {
				fbq('track', 'ViewContent', {
					content_name: '" . esc_js( $product->get_name() ) . "',
					content_ids: ['" . esc_js( $item_data['item_id'] ) . "'],
					content_type: 'product',
					value: " . (float) $product->get_price() . ",
					currency: '" . esc_js( get_woocommerce_currency() ) . "'
				});
			}
		});
		";

		wp_register_script( 'tracesig-view-item', '', array(), TRACESIG_VERSION, true );
		wp_enqueue_script( 'tracesig-view-item' );
		wp_add_inline_script( 'tracesig-view-item', $script );
	}

	/**
	 * Track purchase event on thank you page.
	 *
	 * @param int $order_id The order ID.
	 */
	public function tracesig_track_purchase( $order_id ) {
		$ga4_id  = Tracesig_Options::tracesig_get_ga4_id();
		$gads_remarketing_id = Tracesig_Options::tracesig_get_gads_remarketing_id();
		$gads_conversion_label = Tracesig_Options::tracesig_get_gads_conversion_label();
		$fb_id   = Tracesig_Options::tracesig_get_fb_pixel_id();
		
		if ( empty( $ga4_id ) && empty( $fb_id ) && empty( $gads_remarketing_id ) ) {
			return;
		}

		if ( ! $order_id ) {
			return;
		}

		// Check if already tracked (prevent double-tracking on refresh).
		if ( get_post_meta( $order_id, '_tracesig_tracked', true ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		// Build items array.
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( $product ) {
				$items[] = array(
					'item_id'   => (string) $product->get_id(),
					'item_name' => $item->get_name(),
					'price'     => (float) $order->get_item_total( $item, false, true ),
					'quantity'  => (int) $item->get_quantity(),
				);
			}
		}

		$user_data = array(
			'email'        => is_callable( array( $order, 'get_billing_email' ) ) ? $order->get_billing_email() : '',
			'phone_number' => is_callable( array( $order, 'get_billing_phone' ) ) ? $order->get_billing_phone() : '',
			'address'      => array(
				'first_name'  => is_callable( array( $order, 'get_billing_first_name' ) ) ? $order->get_billing_first_name() : '',
				'last_name'   => is_callable( array( $order, 'get_billing_last_name' ) ) ? $order->get_billing_last_name() : '',
				'street'      => trim( ( is_callable( array( $order, 'get_billing_address_1' ) ) ? $order->get_billing_address_1() : '' ) . ' ' . ( is_callable( array( $order, 'get_billing_address_2' ) ) ? $order->get_billing_address_2() : '' ) ),
				'city'        => is_callable( array( $order, 'get_billing_city' ) ) ? $order->get_billing_city() : '',
				'region'      => is_callable( array( $order, 'get_billing_state' ) ) ? $order->get_billing_state() : '',
				'postal_code' => is_callable( array( $order, 'get_billing_postcode' ) ) ? $order->get_billing_postcode() : '',
				'country'     => is_callable( array( $order, 'get_billing_country' ) ) ? $order->get_billing_country() : '',
			),
		);

		$script = "
		document.addEventListener('DOMContentLoaded', function() {
			// Google Analytics & Google Ads
			if (typeof gtag === 'function' && ('" . esc_js( $ga4_id ) . "' !== '' || '" . esc_js( $gads_remarketing_id ) . "' !== '')) {
				gtag('set', 'user_data', " . wp_json_encode( $user_data ) . ");
				
				var purchasePayload = {
					transaction_id: '" . esc_js( $order->get_order_number() ) . "',
					value: " . (float) $order->get_total() . ",
					currency: '" . esc_js( $order->get_currency() ) . "',
					tax: " . (float) $order->get_total_tax() . ",
					shipping: " . (float) $order->get_shipping_total() . ",
					items: " . wp_json_encode( $items ) . "
				};
				
				" . ( ! empty( $gads_conversion_label ) ? "purchasePayload.send_to = '" . esc_js( $gads_conversion_label ) . "';" : "" ) . "
				
				gtag('event', 'purchase', purchasePayload);
			}
			// Facebook Pixel
			if (typeof fbq === 'function') {
				fbq('track', 'Purchase', {
					content_ids: " . wp_json_encode( array_column( $items, 'item_id' ) ) . ",
					content_type: 'product',
					value: " . (float) $order->get_total() . ",
					currency: '" . esc_js( $order->get_currency() ) . "'
				});
			}
		});
		";

		wp_register_script( 'tracesig-purchase', '', array(), TRACESIG_VERSION, true );
		wp_enqueue_script( 'tracesig-purchase' );
		wp_add_inline_script( 'tracesig-purchase', $script );

		// Mark as tracked.
		update_post_meta( $order_id, '_tracesig_tracked', 1 );
	}

	/**
	 * Track view_item_list event on category/shop pages.
	 */
	public function tracesig_track_view_item_list() {
		$ga4_id = Tracesig_Options::tracesig_get_ga4_id();
		$fb_id  = Tracesig_Options::tracesig_get_fb_pixel_id();

		if ( empty( $ga4_id ) && empty( $fb_id ) ) {
			return;
		}

		$list_name = is_search() ? 'Search Results' : ( is_shop() ? 'Shop' : single_term_title( '', false ) );
		$items     = array();

		global $wp_query;
		$posts = $wp_query->posts;

		if ( ! empty( $posts ) ) {
			$index = 1;
			foreach ( $posts as $post ) {
				$product = wc_get_product( $post->ID );
				if ( $product ) {
					$items[] = array(
						'item_id'       => (string) $product->get_id(),
						'item_name'     => $product->get_name(),
						'index'         => $index++,
						'item_list_id'  => (string) get_queried_object_id(),
						'item_list_name' => $list_name,
						'price'         => (float) $product->get_price(),
					);
				}
				if ( count( $items ) >= 10 ) break; // Limit to 10 items
			}
		}

		$script = "
		document.addEventListener('DOMContentLoaded', function() {
			if (typeof gtag === 'function' && '" . esc_js( $ga4_id ) . "' !== '') {
				gtag('event', 'view_item_list', {
					item_list_id: '" . esc_js( get_queried_object_id() ) . "',
					item_list_name: '" . esc_js( $list_name ) . "',
					items: " . wp_json_encode( $items ) . "
				});
			}
			if (typeof fbq === 'function') {
				fbq('track', 'ViewContent', {
					content_name: '" . esc_js( $list_name ) . "',
					content_category: 'Product List',
					content_ids: " . wp_json_encode( array_column( $items, 'item_id' ) ) . ",
					content_type: 'product_group'
				});
			}
		});
		";

		wp_register_script( 'tracesig-view-list', '', array(), TRACESIG_VERSION, true );
		wp_enqueue_script( 'tracesig-view-list' );
		wp_add_inline_script( 'tracesig-view-list', $script );
	}

	/**
	 * Track add_to_cart event.
	 */
	public function tracesig_track_add_to_cart() {
		global $product;
		if ( ! $product ) return;

		$ga4_id = Tracesig_Options::tracesig_get_ga4_id();
		$fb_id  = Tracesig_Options::tracesig_get_fb_pixel_id();

		if ( empty( $ga4_id ) && empty( $fb_id ) ) {
			return;
		}

		$item_data = array(
			'item_id'   => (string) $product->get_id(),
			'item_name' => $product->get_name(),
			'price'     => (float) $product->get_price(),
			'quantity'  => 1,
		);

		$script = "
		document.addEventListener('DOMContentLoaded', function() {
			const addToCartBtn = document.querySelector('.single_add_to_cart_button');
			if (addToCartBtn) {
				addToCartBtn.addEventListener('click', function() {
					if (typeof gtag === 'function' && '" . esc_js( $ga4_id ) . "' !== '') {
						gtag('event', 'add_to_cart', {
							currency: '" . esc_js( get_woocommerce_currency() ) . "',
							value: " . (float) $product->get_price() . ",
							items: [" . wp_json_encode( $item_data ) . "]
						});
					}
					if (typeof fbq === 'function') {
						fbq('track', 'AddToCart', {
							content_name: '" . esc_js( $product->get_name() ) . "',
							content_ids: ['" . esc_js( $item_data['item_id'] ) . "'],
							content_type: 'product',
							value: " . (float) $product->get_price() . ",
							currency: '" . esc_js( get_woocommerce_currency() ) . "'
						});
					}
				});
			}
		});
		";

		wp_register_script( 'tracesig-add-to-cart', '', array(), TRACESIG_VERSION, true );
		wp_enqueue_script( 'tracesig-add-to-cart' );
		wp_add_inline_script( 'tracesig-add-to-cart', $script );
	}

	/**
	 * Track begin_checkout event.
	 */
	public function tracesig_track_begin_checkout() {
		// Ensure we are on the checkout page (either via WC function or page slug)
		$is_checkout_page = ( function_exists('is_checkout') && is_checkout() ) || is_page('checkout');
		$is_thank_you = function_exists('is_order_received') && is_order_received();
		
		if ( ! $is_checkout_page || $is_thank_you ) {
			return;
		}

		$ga4_id = Tracesig_Options::tracesig_get_ga4_id();
		$fb_id  = Tracesig_Options::tracesig_get_fb_pixel_id();

		if ( empty( $ga4_id ) && empty( $fb_id ) ) {
			return;
		}

		$cart = WC()->cart;
		if ( ! $cart ) return;

		$items = array();
		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			$product = $cart_item['data'];
			if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
				continue;
			}
			$items[] = array(
				'item_id'   => (string) $product->get_id(),
				'item_name' => $product->get_name(),
				'price'     => (float) $product->get_price(),
				'quantity'  => $cart_item['quantity'],
			);
		}

		$script = "
		document.addEventListener('DOMContentLoaded', function() {
			if (typeof gtag === 'function' && '" . esc_js( $ga4_id ) . "' !== '') {
				gtag('event', 'begin_checkout', {
					currency: '" . esc_js( get_woocommerce_currency() ) . "',
					value: " . (float) $cart->get_total( 'raw' ) . ",
					items: " . wp_json_encode( $items ) . "
				});
			}
			if (typeof fbq === 'function') {
				fbq('track', 'InitiateCheckout', {
					content_ids: " . wp_json_encode( array_column( $items, 'item_id' ) ) . ",
					content_type: 'product',
					value: " . (float) $cart->get_total( 'raw' ) . ",
					currency: '" . esc_js( get_woocommerce_currency() ) . "'
				});
			}
		});
		";

		wp_register_script( 'tracesig-begin-checkout', '', array(), TRACESIG_VERSION, true );
		wp_enqueue_script( 'tracesig-begin-checkout' );
		wp_add_inline_script( 'tracesig-begin-checkout', $script );
	}
}
