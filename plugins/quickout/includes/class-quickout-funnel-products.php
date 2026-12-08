<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets a merchant attach one or more WooCommerce products directly to a
 * Funnel — this is what CartFlows calls a "Specific Checkout" (a checkout
 * pre-configured for a known product or set of products, as opposed to the
 * generic store-wide checkout). The Landing step's Product Buy Box +
 * Checkout Form blocks both read this same config, and the cart is
 * automatically set to these products the moment a visitor lands on the
 * funnel's Landing step — see maybe_set_cart_for_landing_step().
 */
class Quickout_Funnel_Products {

	const META_KEY = '_quickout_products';

	public static function init() {
		add_action( 'add_meta_boxes_' . Quickout_Funnel_CPT::POST_TYPE, array( __CLASS__, 'add_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'save_post_' . Quickout_Funnel_CPT::POST_TYPE, array( __CLASS__, 'save' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_set_cart_for_landing_step' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_restore_main_cart_outside_funnel' ) );
		add_action( 'wp_ajax_quickout_update_qty', array( __CLASS__, 'ajax_update_qty' ) );
		add_action( 'wp_ajax_nopriv_quickout_update_qty', array( __CLASS__, 'ajax_update_qty' ) );
		add_action( 'wp_ajax_quickout_toggle_product', array( __CLASS__, 'ajax_toggle_product' ) );
		add_action( 'wp_ajax_nopriv_quickout_toggle_product', array( __CLASS__, 'ajax_toggle_product' ) );
	}

	public static function enqueue_admin_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || Quickout_Funnel_CPT::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script(
			'quickout-admin-products-search',
			QUICKOUT_URL . 'assets/js/admin-products-search.js',
			array(),
			QUICKOUT_VERSION,
			true
		);
	}

	/**
	 * Adds or removes a single attached product from the cart — what the
	 * checkbox on each Buy Box card calls when the shopper opts a product
	 * in or out (multiple products can be selected at once).
	 */
	public static function ajax_toggle_product() {
		check_ajax_referer( 'quickout_toggle_product', 'nonce' );

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$funnel_id  = isset( $_POST['funnel_id'] ) ? absint( $_POST['funnel_id'] ) : 0;
		$add        = ! empty( $_POST['add'] );
		$qty        = isset( $_POST['qty'] ) ? max( 1, absint( $_POST['qty'] ) ) : 1;

		if ( ! $product_id || ! function_exists( 'WC' ) || ! WC()->cart ) {
			wp_send_json_error();
		}

		// Only allow toggling products actually attached to this funnel —
		// stops the endpoint being used to add arbitrary store products.
		$attached = self::get_enabled_products( $funnel_id );
		if ( ! isset( $attached[ $product_id ] ) ) {
			wp_send_json_error();
		}

		$cart_item_key = WC()->cart->find_product_in_cart( WC()->cart->generate_cart_id( $product_id ) );

		if ( $add ) {
			if ( $cart_item_key ) {
				WC()->cart->set_quantity( $cart_item_key, $qty, true );
			} else {
				WC()->cart->add_to_cart( $product_id, $qty );
			}
		} elseif ( $cart_item_key ) {
			WC()->cart->remove_cart_item( $cart_item_key );
		}

		WC()->cart->calculate_totals();
		wp_send_json_success();
	}

	/**
	 * Lets the shopper change quantity directly on the Buy Box card —
	 * WooCommerce's classic checkout has no built-in quantity stepper on its
	 * order-review line items, so this is what makes the quantity actually
	 * adjustable without a separate Cart page detour. Updates the existing
	 * cart line for that product; the checkout form refreshes its totals via
	 * the `update_checkout` JS event the caller triggers afterward.
	 */
	public static function ajax_update_qty() {
		check_ajax_referer( 'quickout_update_qty', 'nonce' );

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$qty        = isset( $_POST['qty'] ) ? max( 1, absint( $_POST['qty'] ) ) : 1;

		if ( ! $product_id || ! function_exists( 'WC' ) || ! WC()->cart ) {
			wp_send_json_error();
		}

		$cart_item_key = WC()->cart->generate_cart_id( $product_id );
		$found_key     = WC()->cart->find_product_in_cart( $cart_item_key );

		if ( ! $found_key ) {
			wp_send_json_error( array( 'message' => __( 'That product isn\'t in your cart.', 'quickout' ) ) );
		}

		WC()->cart->set_quantity( $found_key, $qty, true );
		WC()->cart->calculate_totals();
		wp_send_json_success();
	}

	/**
	 * @return array [ product_id => [ 'enabled' => bool, 'highlight' => bool, 'qty' => int ] ]
	 */
	public static function get_products( $funnel_id ) {
		$products = get_post_meta( $funnel_id, self::META_KEY, true );
		return is_array( $products ) ? $products : array();
	}

	/**
	 * Enabled products only, highlighted ones first — the order the Buy Box
	 * and the cart-set logic should both use.
	 */
	public static function get_enabled_products( $funnel_id ) {
		$products = self::get_products( $funnel_id );
		$enabled  = array_filter(
			$products,
			function ( $config ) {
				return ! empty( $config['enabled'] );
			}
		);

		uasort(
			$enabled,
			function ( $a, $b ) {
				return ( ! empty( $b['highlight'] ) ) <=> ( ! empty( $a['highlight'] ) );
			}
		);

		return $enabled;
	}

	/**
	 * The subset of enabled products marked "Pre-select" — these are the
	 * ones auto-added to the cart on first view; the rest still render as
	 * an unchecked, optional card the shopper can tick to add themselves.
	 */
	public static function get_default_products( $funnel_id ) {
		return array_filter(
			self::get_enabled_products( $funnel_id ),
			function ( $config ) {
				return ! empty( $config['highlight'] );
			}
		);
	}

	public static function add_meta_box() {
		add_meta_box(
			'quickout_funnel_products',
			__( 'Products', 'quickout' ),
			array( __CLASS__, 'render' ),
			Quickout_Funnel_CPT::POST_TYPE,
			'normal',
			'high'
		);
	}

	public static function render( $funnel ) {
		wp_nonce_field( 'quickout_funnel_products', 'quickout_funnel_products_nonce' );

		if ( 'auto-draft' === $funnel->post_status ) {
			esc_html_e( 'Save the funnel first, then come back here to attach products.', 'quickout' );
			return;
		}

		$saved    = self::get_products( $funnel->ID );
		$products = wc_get_products(
			array(
				'status' => 'publish',
				'limit'  => 200,
				'orderby' => 'title',
				'order'   => 'ASC',
			)
		);
		?>
		<p><?php esc_html_e( 'Pick one or more products to offer on this funnel\'s Buy Box. "Pre-select" products are checked and added to the cart automatically when a visitor opens the Landing step; other enabled products still show as an optional card they can tick to add themselves.', 'quickout' ); ?></p>

		<p style="margin:16px 0;">
			<label>
				<input type="checkbox" name="quickout_enable_coupon" <?php checked( '1' === get_post_meta( $funnel->ID, Quickout_Checkout_Fields::COUPON_META_KEY, true ) ); ?> />
				<?php esc_html_e( 'Show the "Have a coupon?" field on this funnel\'s checkout', 'quickout' ); ?>
			</label>
			<br /><span class="description"><?php esc_html_e( 'Hidden by default — each funnel controls this independently.', 'quickout' ); ?></span>
		</p>

		<p style="margin:16px 0;">
			<label>
				<input type="checkbox" name="quickout_enable_order_notes" <?php checked( '0' !== get_post_meta( $funnel->ID, Quickout_Checkout_Fields::ORDER_NOTES_META_KEY, true ) ); ?> />
				<?php esc_html_e( 'Show the "Additional information" (order notes) field on this funnel\'s checkout', 'quickout' ); ?>
			</label>
			<br /><span class="description"><?php esc_html_e( 'Shown by default — each funnel controls this independently.', 'quickout' ); ?></span>
		</p>

		<input type="text" id="quickout_product_search" class="regular-text" placeholder="<?php esc_attr_e( 'Search products…', 'quickout' ); ?>" style="margin-bottom:10px;" />

		<table class="widefat striped quickout-products-table">
			<thead>
				<tr>
					<th style="width:40px;"><?php esc_html_e( 'Use', 'quickout' ); ?></th>
					<th><?php esc_html_e( 'Product', 'quickout' ); ?></th>
					<th style="width:90px;"><?php esc_html_e( 'Qty', 'quickout' ); ?></th>
					<th style="width:100px;"><?php esc_html_e( 'Pre-select', 'quickout' ); ?></th>
				</tr>
			</thead>
			<tbody id="quickout_products_rows">
				<?php foreach ( $products as $product ) : ?>
					<?php
					$pid    = $product->get_id();
					$config = isset( $saved[ $pid ] ) ? $saved[ $pid ] : array();
					?>
					<tr class="quickout-product-row" data-title="<?php echo esc_attr( strtolower( $product->get_name() ) ); ?>">
						<td>
							<input type="checkbox" name="quickout_products[<?php echo esc_attr( $pid ); ?>][enabled]" <?php checked( ! empty( $config['enabled'] ) ); ?> />
						</td>
						<td>
							<?php echo esc_html( $product->get_name() ); ?>
							<span style="opacity:.6;"> — <?php echo wp_kses_post( wc_price( $product->get_price() ) ); ?></span>
						</td>
						<td>
							<input type="number" min="1" step="1" style="width:70px;" name="quickout_products[<?php echo esc_attr( $pid ); ?>][qty]" value="<?php echo esc_attr( isset( $config['qty'] ) ? $config['qty'] : 1 ); ?>" />
						</td>
						<td>
							<input type="checkbox" name="quickout_products[<?php echo esc_attr( $pid ); ?>][highlight]" <?php checked( ! empty( $config['highlight'] ) ); ?> />
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php
	}

	public static function save( $funnel_id ) {
		if ( ! isset( $_POST['quickout_funnel_products_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['quickout_funnel_products_nonce'] ) ), 'quickout_funnel_products' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $funnel_id ) ) {
			return;
		}

		$posted   = isset( $_POST['quickout_products'] ) ? wp_unslash( $_POST['quickout_products'] ) : array();
		$products = array();

		foreach ( $posted as $product_id => $config ) {
			$product_id = absint( $product_id );
			if ( ! $product_id || empty( $config['enabled'] ) ) {
				continue; // Only store products actually switched on — keeps the option small.
			}
			$products[ $product_id ] = array(
				'enabled'   => true,
				'highlight' => ! empty( $config['highlight'] ),
				'qty'       => max( 1, absint( $config['qty'] ?? 1 ) ),
			);
		}

		update_post_meta( $funnel_id, self::META_KEY, $products );
		update_post_meta( $funnel_id, Quickout_Checkout_Fields::COUPON_META_KEY, ! empty( $_POST['quickout_enable_coupon'] ) ? '1' : '' );
		update_post_meta( $funnel_id, Quickout_Checkout_Fields::ORDER_NOTES_META_KEY, ! empty( $_POST['quickout_enable_order_notes'] ) ? '1' : '0' );
	}

	/**
	 * Sets the visitor's cart to exactly this funnel's enabled products the
	 * first time they view its Landing step in a session — this is what
	 * makes the Landing step double as a ready-to-pay checkout page instead
	 * of needing a separate "add to cart" click.
	 */
	/**
	 * The funnel that should be "active" for cart/checkout purposes on the
	 * page currently being viewed — a real quickout_step (Landing/Checkout),
	 * OR a WooCommerce product page with Quickout Checkout enabled for it
	 * (see Quickout_Product_Checkout). 0 if neither applies.
	 */
	private static function get_context_funnel_id() {
		if ( is_singular( Quickout_Step_CPT::POST_TYPE ) ) {
			$post_id   = get_queried_object_id();
			$step_type = get_post_meta( $post_id, '_quickout_step_type', true );
			if ( in_array( $step_type, array( 'landing', 'checkout' ), true ) ) {
				return (int) get_post_meta( $post_id, '_quickout_funnel_id', true );
			}
			return 0;
		}
		if ( class_exists( 'Quickout_Product_Checkout' ) ) {
			return Quickout_Product_Checkout::get_active_funnel_id_for_current_product();
		}
		return 0;
	}

	public static function maybe_set_cart_for_landing_step() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		$funnel_id = self::get_context_funnel_id();
		if ( ! $funnel_id ) {
			return;
		}

		$enabled = self::get_enabled_products( $funnel_id );

		$session_key = 'quickout_cart_set_' . $funnel_id;
		$first_visit = ! ( WC()->session && WC()->session->get( $session_key ) );

		if ( $first_visit ) {
			$defaults = self::get_default_products( $funnel_id );
			if ( ! $defaults ) {
				return;
			}

			if ( WC()->session ) {
				// Only snapshot the shopper's own cart the first time they
				// enter ANY funnel this session — if they're hopping
				// straight from one funnel into another, what's currently
				// in the cart is already funnel content, not their real
				// "main site" cart, and must not overwrite the original
				// snapshot.
				if ( ! WC()->session->get( 'quickout_in_funnel' ) ) {
					self::snapshot_main_cart();
				}
				WC()->session->set( 'quickout_in_funnel', $funnel_id );
			}

			WC()->cart->empty_cart();
			foreach ( $defaults as $product_id => $config ) {
				WC()->cart->add_to_cart( $product_id, $config['qty'] );
			}

			if ( WC()->session ) {
				WC()->session->set( $session_key, '1' );
			}
			return;
		}

		// Every later visit: strip anything that isn't one of this funnel's
		// own enabled products, instead of trusting the cart to still be
		// clean. Stray items get in from more places than a first-time
		// visit accounts for — leftover test data, someone browsing the
		// shop directly, an old cart that predates the funnel's product
		// list changing — and a Landing/Checkout step must never show
		// products the merchant didn't attach to it, no matter how they
		// got into the session cart. This intentionally does NOT re-add
		// defaults here, so a shopper's own earlier un-check is respected.
		$enabled_ids = array_map( 'intval', array_keys( $enabled ) );
		foreach ( WC()->cart->get_cart() as $cart_item_key => $item ) {
			if ( ! in_array( (int) $item['product_id'], $enabled_ids, true ) ) {
				WC()->cart->remove_cart_item( $cart_item_key );
			}
		}
	}

	private static function snapshot_main_cart() {
		$items = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$items[] = array(
				'product_id'   => $item['product_id'],
				'variation_id' => $item['variation_id'],
				'quantity'     => $item['quantity'],
				'variation'    => $item['variation'],
			);
		}
		WC()->session->set( 'quickout_saved_cart', $items );
	}

	/**
	 * The mirror image of maybe_set_cart_for_landing_step(): the moment the
	 * shopper browses anywhere outside a Quickout step after having been
	 * inside one, their original (pre-funnel) cart is restored — so a
	 * product added on the main shop never ends up mixed into a funnel's
	 * cart, and a funnel's cart never leaks back into normal store browsing
	 * either.
	 */
	public static function maybe_restore_main_cart_outside_funnel() {
		if ( self::get_context_funnel_id() || ! function_exists( 'WC' ) || ! WC()->session || ! WC()->cart ) {
			return;
		}

		$funnel_id = WC()->session->get( 'quickout_in_funnel' );
		if ( ! $funnel_id ) {
			return;
		}

		WC()->cart->empty_cart();

		$saved = WC()->session->get( 'quickout_saved_cart', array() );
		foreach ( $saved as $item ) {
			WC()->cart->add_to_cart( $item['product_id'], $item['quantity'], $item['variation_id'], $item['variation'] );
		}

		WC()->session->__unset( 'quickout_in_funnel' );
		WC()->session->__unset( 'quickout_saved_cart' );
		WC()->session->__unset( 'quickout_cart_set_' . $funnel_id );
	}
}
