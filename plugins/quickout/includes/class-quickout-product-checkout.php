<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optional per-product override: instead of WooCommerce's normal single
 * product page (title, gallery, price, Add to Cart, tabs...), show the same
 * Buy Box + Checkout Form a Quickout funnel Landing step renders — directly
 * at the product's own permalink, no separate funnel page to visit. Off by
 * default on every product; a merchant switches it on per product from a
 * meta box on the Product edit screen (the "single product checkout" pattern
 * used by direct-response stores like wellreach.shop).
 *
 * Reuses the existing funnel machinery rather than a parallel renderer: the
 * first time this is enabled for a product, a real (unlisted — no admin UI
 * clutter, just not surfaced in the Funnels list navigation the merchant
 * uses) quickout_funnel is auto-created behind the scenes with that one
 * product attached, and the product page simply renders that funnel's
 * Landing step content in its place. This means it automatically uses the
 * exact same checkout-field customization, cart-population logic, and Buy
 * Box/Checkout renderers as every other Quickout funnel — no separate field
 * editor to build or maintain.
 */
class Quickout_Product_Checkout {

	const ENABLED_META_KEY = '_quickout_enabled';
	const FUNNEL_META_KEY  = '_quickout_funnel_id';

	public static function init() {
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_product', array( __CLASS__, 'save' ) );
		add_filter( 'template_include', array( __CLASS__, 'maybe_use_checkout_template' ) );
	}

	public static function add_meta_box() {
		add_meta_box(
			'quickout_product_checkout',
			__( 'Quickout Checkout', 'quickout' ),
			array( __CLASS__, 'render_meta_box' ),
			'product',
			'side',
			'default'
		);
	}

	public static function render_meta_box( $post ) {
		wp_nonce_field( 'quickout_product_checkout', 'quickout_product_checkout_nonce' );
		$enabled = get_post_meta( $post->ID, self::ENABLED_META_KEY, true );
		?>
		<label>
			<input type="checkbox" name="quickout_product_checkout_enabled" value="1" <?php checked( $enabled, '1' ); ?> />
			<?php esc_html_e( "Show a one-page checkout on this product's own page instead of the normal product page", 'quickout' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Off by default. Uses the same checkout field settings as your other Quickout funnels.', 'quickout' ); ?></p>
		<?php
	}

	public static function save( $post_id ) {
		if ( ! isset( $_POST['quickout_product_checkout_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['quickout_product_checkout_nonce'] ) ), 'quickout_product_checkout' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$enabled = ! empty( $_POST['quickout_product_checkout_enabled'] );
		update_post_meta( $post_id, self::ENABLED_META_KEY, $enabled ? '1' : '' );

		if ( $enabled && ! get_post_meta( $post_id, self::FUNNEL_META_KEY, true ) ) {
			self::provision_funnel_for_product( $post_id );
		}
	}

	/**
	 * Creates a real quickout_funnel for this one product, the same way any
	 * funnel is created — which itself auto-creates the Landing + Thank You
	 * steps via Quickout_Step_CPT's own save_post hook. Only ever runs once
	 * per product; toggling the checkbox off and back on reuses the same
	 * funnel (and whatever products/settings were configured on it) rather
	 * than creating a new one every time.
	 */
	private static function provision_funnel_for_product( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}

		$funnel_id = wp_insert_post(
			array(
				'post_type'   => Quickout_Funnel_CPT::POST_TYPE,
				/* translators: %s: product name */
				'post_title'  => sprintf( __( 'Quickout — %s (product page)', 'quickout' ), $product->get_name() ),
				'post_status' => 'publish',
			)
		);

		if ( is_wp_error( $funnel_id ) || ! $funnel_id ) {
			return;
		}

		update_post_meta(
			$funnel_id,
			Quickout_Funnel_Products::META_KEY,
			array(
				$product_id => array(
					'enabled'   => true,
					'highlight' => true,
					'qty'       => 1,
				),
			)
		);

		update_post_meta( $product_id, self::FUNNEL_META_KEY, $funnel_id );
	}

	/**
	 * The funnel ID that should be "active" (cart context, checkout field
	 * overrides) for the product currently being viewed — 0 if Quickout
	 * checkout isn't enabled for it. Shared with Quickout_Funnel_Products so
	 * cart population/restoration treats an enabled product page exactly
	 * like a real funnel Landing step.
	 */
	public static function get_active_funnel_id_for_current_product() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return 0;
		}
		$product_id = get_queried_object_id();
		if ( '1' !== get_post_meta( $product_id, self::ENABLED_META_KEY, true ) ) {
			return 0;
		}
		return (int) get_post_meta( $product_id, self::FUNNEL_META_KEY, true );
	}

	public static function get_landing_step_id( $funnel_id ) {
		$steps = get_posts(
			array(
				'post_type'      => Quickout_Step_CPT::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 1,
				'meta_query'     => array(
					array( 'key' => '_quickout_funnel_id', 'value' => $funnel_id ),
					array( 'key' => '_quickout_step_type', 'value' => 'landing' ),
				),
				'fields'         => 'ids',
			)
		);
		return $steps ? (int) $steps[0] : 0;
	}

	public static function maybe_use_checkout_template( $template ) {
		$funnel_id = self::get_active_funnel_id_for_current_product();
		if ( ! $funnel_id ) {
			return $template;
		}

		$canvas = QUICKOUT_PATH . 'templates/checkout/single-product-checkout.php';
		return file_exists( $canvas ) ? $canvas : $template;
	}
}
