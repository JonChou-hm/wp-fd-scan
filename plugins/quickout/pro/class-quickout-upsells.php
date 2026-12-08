<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One-click post-purchase upsell. Charges the customer again using
 * WooCommerce's own saved-payment-token API — the same entry point
 * WooCommerce Subscriptions and every major tokenizing gateway (Stripe,
 * WooCommerce Payments, Square, Authorize.net) already support. Quickout
 * never touches card data or talks to a payment processor directly.
 *
 * Hard requirement: the gateway used on the original order must support
 * WooCommerce's `tokenization` feature AND the customer must have a saved
 * token (only possible for logged-in / account-creating customers — guest
 * checkouts and non-tokenizing methods like Cash on Delivery or bank
 * transfer have nothing to reuse, so the offer simply doesn't render for
 * those orders).
 *
 * Rendered via the [quickout_upsell] shortcode — drop that into the
 * thank-you step in Elementor's Shortcode widget or Gutenberg's Shortcode
 * block, same as any other shortcode.
 */
class Quickout_Upsells {

	const OPTION_KEY = 'quickout_upsell';
	const SHOWN_META_KEY = '_quickout_upsell_shown';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_save' ) );
		add_shortcode( 'quickout_upsell', array( __CLASS__, 'render_offer_shortcode' ) );
		add_action( 'wp_ajax_quickout_accept_upsell', array( __CLASS__, 'ajax_accept' ) );
		add_action( 'wp_ajax_nopriv_quickout_accept_upsell', array( __CLASS__, 'ajax_accept' ) );
	}

	private static function get_config() {
		return wp_parse_args(
			get_option( self::OPTION_KEY, array() ),
			array(
				'enabled'          => false,
				'product_id'       => 0,
				'headline'         => __( 'Special one-time offer!', 'quickout' ),
				'description'      => '',
				'discount_percent' => 0,
			)
		);
	}

	public static function register_menu() {
		add_submenu_page(
			'edit.php?post_type=quickout_funnel',
			__( 'Upsell', 'quickout' ),
			__( 'Upsell (free for now)', 'quickout' ),
			'manage_woocommerce',
			'quickout-upsell',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	public static function handle_save() {
		if ( empty( $_POST['quickout_upsell_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['quickout_upsell_nonce'] ) ), 'quickout_upsell' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		update_option(
			self::OPTION_KEY,
			array(
				'enabled'          => ! empty( $_POST['quickout_upsell_enabled'] ),
				'product_id'       => absint( $_POST['quickout_upsell_product_id'] ?? 0 ),
				'headline'         => sanitize_text_field( wp_unslash( $_POST['quickout_upsell_headline'] ?? '' ) ),
				'description'      => sanitize_textarea_field( wp_unslash( $_POST['quickout_upsell_description'] ?? '' ) ),
				'discount_percent' => min( 100, max( 0, absint( $_POST['quickout_upsell_discount'] ?? 0 ) ) ),
			)
		);

		add_settings_error( 'quickout', 'quickout_upsell_saved', __( 'Upsell offer saved.', 'quickout' ), 'success' );
	}

	public static function render_settings_page() {
		$config = self::get_config();
		settings_errors( 'quickout' );
		?>
		<div class="wrap quickout-wrap">
			<?php
			Quickout_Admin::render_banner(
				'dashicons-cart',
				__( 'Post-Purchase Upsell', 'quickout' ),
				__( 'Charges the saved payment method again — no re-entering card details.', 'quickout' ),
				__( 'PRO', 'quickout' )
			);
			?>
			<div class="quickout-layout">
				<div>
					<div class="quickout-card" style="background:var(--fc-primary-light);border-color:#c7d2fe;">
						<p style="margin:0;">
							<?php esc_html_e( 'Only works when the gateway used for the original order supports WooCommerce token payments (e.g. Stripe, WooCommerce Payments, Square, Authorize.net) and the customer has a saved token. It will not appear for guest checkouts or methods like Cash on Delivery / bank transfer, since there is nothing to charge again.', 'quickout' ); ?>
						</p>
					</div>

					<div class="quickout-card">
						<p>
							<?php esc_html_e( 'Add the shortcode below to your funnel\'s thank-you page (via the Shortcode block/widget) to show the offer there:', 'quickout' ); ?>
							<code>[quickout_upsell]</code>
						</p>
						<form method="post">
							<?php wp_nonce_field( 'quickout_upsell', 'quickout_upsell_nonce' ); ?>
							<p>
								<label class="quickout-toggle">
									<input type="checkbox" name="quickout_upsell_enabled" <?php checked( $config['enabled'] ); ?> />
									<span class="quickout-toggle-label"><?php esc_html_e( 'Enable upsell', 'quickout' ); ?></span>
								</label>
							</p>
							<table class="form-table">
								<tr>
									<th><label for="quickout_upsell_product_id"><?php esc_html_e( 'Product ID', 'quickout' ); ?></label></th>
									<td><input type="number" id="quickout_upsell_product_id" name="quickout_upsell_product_id" value="<?php echo esc_attr( $config['product_id'] ); ?>" /></td>
								</tr>
								<tr>
									<th><label for="quickout_upsell_headline"><?php esc_html_e( 'Headline', 'quickout' ); ?></label></th>
									<td><input type="text" class="regular-text" id="quickout_upsell_headline" name="quickout_upsell_headline" value="<?php echo esc_attr( $config['headline'] ); ?>" /></td>
								</tr>
								<tr>
									<th><label for="quickout_upsell_description"><?php esc_html_e( 'Description', 'quickout' ); ?></label></th>
									<td><textarea class="large-text" rows="3" id="quickout_upsell_description" name="quickout_upsell_description"><?php echo esc_textarea( $config['description'] ); ?></textarea></td>
								</tr>
								<tr>
									<th><label for="quickout_upsell_discount"><?php esc_html_e( 'Discount % off this product', 'quickout' ); ?></label></th>
									<td><input type="number" min="0" max="100" id="quickout_upsell_discount" name="quickout_upsell_discount" value="<?php echo esc_attr( $config['discount_percent'] ); ?>" /></td>
								</tr>
							</table>
							<?php submit_button(); ?>
						</form>
					</div>
				</div>
				<div>
					<?php Quickout_Admin::render_sidebar(); ?>
				</div>
			</div>
		</div>
		<?php
	}

	private static function get_order_from_request() {
		$order_id = isset( $_GET['order-received'] ) ? absint( $_GET['order-received'] ) : 0;
		$key      = isset( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : '';

		if ( ! $order_id || ! $key ) {
			return null;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_order_key() !== $key ) {
			return null;
		}

		return $order;
	}

	private static function get_reusable_token_for_order( $order ) {
		$customer_id = $order->get_customer_id();
		$gateway_id  = $order->get_payment_method();

		if ( ! $customer_id || ! $gateway_id || ! class_exists( 'WC_Payment_Tokens' ) ) {
			return null;
		}

		$tokens = WC_Payment_Tokens::get_customer_tokens( $customer_id, $gateway_id );
		return $tokens ? reset( $tokens ) : null;
	}

	public static function render_offer_shortcode() {
		$config = self::get_config();
		if ( ! $config['enabled'] || ! $config['product_id'] ) {
			return '';
		}

		$order = self::get_order_from_request();
		if ( ! $order || $order->get_meta( self::SHOWN_META_KEY ) ) {
			return '';
		}

		$token = self::get_reusable_token_for_order( $order );
		if ( ! $token ) {
			return '';
		}

		$product = wc_get_product( $config['product_id'] );
		if ( ! $product ) {
			return '';
		}

		wp_register_script( 'quickout-upsell', QUICKOUT_URL . 'assets/js/upsell.js', array( 'jquery' ), QUICKOUT_VERSION, true );
		wp_enqueue_script( 'quickout-upsell' );
		wp_localize_script(
			'quickout-upsell',
			'quickoutUpsell',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'quickout_accept_upsell' ),
				'orderId'  => $order->get_id(),
				'orderKey' => $order->get_order_key(),
			)
		);
		wp_enqueue_style( 'quickout-checkout' );

		ob_start();
		?>
		<div class="quickout-upsell">
			<h3><?php echo esc_html( $config['headline'] ); ?></h3>
			<?php if ( $config['description'] ) : ?>
				<p><?php echo esc_html( $config['description'] ); ?></p>
			<?php endif; ?>
			<p class="quickout-upsell__price"><?php echo wp_kses_post( $product->get_price_html() ); ?></p>
			<button type="button" class="button alt quickout-upsell-accept"><?php esc_html_e( 'Yes, add it to my order!', 'quickout' ); ?></button>
			<button type="button" class="button quickout-upsell-decline"><?php esc_html_e( 'No thanks', 'quickout' ); ?></button>
			<p class="quickout-upsell-status" style="display:none;"></p>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function ajax_accept() {
		check_ajax_referer( 'quickout_accept_upsell', 'nonce' );

		$order_id = absint( $_POST['order_id'] ?? 0 );
		$key      = isset( $_POST['order_key'] ) ? wc_clean( wp_unslash( $_POST['order_key'] ) ) : '';
		$order    = wc_get_order( $order_id );

		if ( ! $order || $order->get_order_key() !== $key ) {
			wp_send_json_error( array( 'message' => __( 'Order not found.', 'quickout' ) ) );
		}

		if ( $order->get_meta( self::SHOWN_META_KEY ) ) {
			wp_send_json_error( array( 'message' => __( 'This offer has already been used.', 'quickout' ) ) );
		}

		$config = self::get_config();
		$token  = self::get_reusable_token_for_order( $order );

		if ( ! $config['enabled'] || ! $token ) {
			wp_send_json_error( array( 'message' => __( 'This offer is no longer available.', 'quickout' ) ) );
		}

		$product = wc_get_product( $config['product_id'] );
		if ( ! $product ) {
			wp_send_json_error( array( 'message' => __( 'Product unavailable.', 'quickout' ) ) );
		}

		// Lock immediately so a double-click / retry can't create two upsell
		// orders off the same original purchase.
		$order->update_meta_data( self::SHOWN_META_KEY, 'yes' );
		$order->save();

		$price = (float) $product->get_price();
		if ( $config['discount_percent'] ) {
			$price = $price * ( 1 - ( $config['discount_percent'] / 100 ) );
		}

		$gateway_id = $order->get_payment_method();
		$gateways   = WC()->payment_gateways->payment_gateways();

		if ( empty( $gateways[ $gateway_id ] ) || ! $gateways[ $gateway_id ]->supports( 'tokenization' ) ) {
			wp_send_json_error( array( 'message' => __( 'This payment method can\'t be charged automatically.', 'quickout' ) ) );
		}

		$upsell_order = wc_create_order( array( 'customer_id' => $order->get_customer_id() ) );
		$upsell_order->add_product( $product, 1, array(
			'subtotal' => $price,
			'total'    => $price,
		) );
		$upsell_order->set_address( $order->get_address( 'billing' ), 'billing' );
		$upsell_order->set_address( $order->get_address( 'shipping' ), 'shipping' );
		$upsell_order->set_payment_method( $gateways[ $gateway_id ] );
		$upsell_order->update_meta_data( '_quickout_upsell_parent_order', $order->get_id() );
		$upsell_order->calculate_totals();
		$upsell_order->save();

		// This is the same $_POST convention WooCommerce Subscriptions and
		// every major tokenizing gateway read in process_payment() when a
		// saved card is chosen at normal checkout — we're using their own
		// documented entry point, not a workaround.
		$_POST[ 'wc-' . $gateway_id . '-payment-token' ] = $token->get_id();

		$result = $gateways[ $gateway_id ]->process_payment( $upsell_order->get_id() );

		if ( empty( $result['result'] ) || 'success' !== $result['result'] ) {
			$upsell_order->update_status( 'failed', __( 'Quickout upsell charge failed.', 'quickout' ) );
			wp_send_json_error( array( 'message' => __( 'The charge did not go through.', 'quickout' ) ) );
		}

		do_action( 'quickout_order_converted_upsell', $upsell_order->get_id(), $order->get_id() );

		wp_send_json_success( array( 'message' => __( 'Added to your order — thank you!', 'quickout' ) ) );
	}
}
