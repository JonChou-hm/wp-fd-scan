<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Flagship Pro feature: a single configurable "add this too?" offer shown
 * on the checkout step, added to the cart via AJAX and discounted with a
 * per-cart-item fee adjustment (not a global coupon, so it only affects the
 * bump product).
 *
 * v1 supports one bump offer at a time — multiple concurrent bumps is a
 * natural v2 (swap the single option for a list + a matching UI repeater),
 * left out here to keep the first Pro release shippable.
 */
class Quickout_Order_Bumps {

	const OPTION_KEY = 'quickout_order_bump';
	const CART_ITEM_FLAG = 'quickout_bump';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_save' ) );

		add_action( 'quickout_before_checkout_form', array( __CLASS__, 'render_offer' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );

		add_action( 'wp_ajax_quickout_toggle_bump', array( __CLASS__, 'ajax_toggle' ) );
		add_action( 'wp_ajax_nopriv_quickout_toggle_bump', array( __CLASS__, 'ajax_toggle' ) );

		add_filter( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_discount' ) );
	}

	private static function get_config() {
		return wp_parse_args(
			get_option( self::OPTION_KEY, array() ),
			array(
				'enabled'          => false,
				'product_id'       => 0,
				'headline'         => __( 'Yes, add this to my order!', 'quickout' ),
				'description'      => '',
				'discount_percent' => 0,
			)
		);
	}

	public static function register_menu() {
		add_submenu_page(
			'edit.php?post_type=quickout_funnel',
			__( 'Order Bump', 'quickout' ),
			__( 'Order Bump (free for now)', 'quickout' ),
			'manage_woocommerce',
			'quickout-order-bump',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	public static function handle_save() {
		if ( empty( $_POST['quickout_bump_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['quickout_bump_nonce'] ) ), 'quickout_bump' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		update_option(
			self::OPTION_KEY,
			array(
				'enabled'          => ! empty( $_POST['quickout_bump_enabled'] ),
				'product_id'       => absint( $_POST['quickout_bump_product_id'] ?? 0 ),
				'headline'         => sanitize_text_field( wp_unslash( $_POST['quickout_bump_headline'] ?? '' ) ),
				'description'      => sanitize_textarea_field( wp_unslash( $_POST['quickout_bump_description'] ?? '' ) ),
				'discount_percent' => min( 100, max( 0, absint( $_POST['quickout_bump_discount'] ?? 0 ) ) ),
			)
		);

		add_settings_error( 'quickout', 'quickout_bump_saved', __( 'Order bump saved.', 'quickout' ), 'success' );
	}

	public static function render_settings_page() {
		$config = self::get_config();
		settings_errors( 'quickout' );
		?>
		<div class="wrap quickout-wrap">
			<?php
			Quickout_Admin::render_banner(
				'dashicons-plus-alt',
				__( 'Order Bump', 'quickout' ),
				__( 'A one-click "add this too?" offer shown right on the checkout.', 'quickout' ),
				__( 'PRO', 'quickout' )
			);
			?>
			<div class="quickout-layout">
				<div>
					<div class="quickout-card">
						<form method="post">
							<?php wp_nonce_field( 'quickout_bump', 'quickout_bump_nonce' ); ?>
							<p>
								<label class="quickout-toggle">
									<input type="checkbox" name="quickout_bump_enabled" <?php checked( $config['enabled'] ); ?> />
									<span class="quickout-toggle-label"><?php esc_html_e( 'Enable order bump', 'quickout' ); ?></span>
								</label>
							</p>
							<table class="form-table">
								<tr>
									<th><label for="quickout_bump_product_id"><?php esc_html_e( 'Product ID', 'quickout' ); ?></label></th>
									<td><input type="number" id="quickout_bump_product_id" name="quickout_bump_product_id" value="<?php echo esc_attr( $config['product_id'] ); ?>" /></td>
								</tr>
								<tr>
									<th><label for="quickout_bump_headline"><?php esc_html_e( 'Headline', 'quickout' ); ?></label></th>
									<td><input type="text" class="regular-text" id="quickout_bump_headline" name="quickout_bump_headline" value="<?php echo esc_attr( $config['headline'] ); ?>" /></td>
								</tr>
								<tr>
									<th><label for="quickout_bump_description"><?php esc_html_e( 'Description', 'quickout' ); ?></label></th>
									<td><textarea class="large-text" rows="3" id="quickout_bump_description" name="quickout_bump_description"><?php echo esc_textarea( $config['description'] ); ?></textarea></td>
								</tr>
								<tr>
									<th><label for="quickout_bump_discount"><?php esc_html_e( 'Discount % off this product', 'quickout' ); ?></label></th>
									<td><input type="number" min="0" max="100" id="quickout_bump_discount" name="quickout_bump_discount" value="<?php echo esc_attr( $config['discount_percent'] ); ?>" /></td>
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

	public static function render_offer( $args ) {
		$config = self::get_config();

		if ( ! $config['enabled'] || ! $config['product_id'] ) {
			return;
		}

		$product = wc_get_product( $config['product_id'] );
		if ( ! $product ) {
			return;
		}

		$checked = false;
		if ( WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $item ) {
				if ( ! empty( $item[ self::CART_ITEM_FLAG ] ) ) {
					$checked = true;
					break;
				}
			}
		}
		?>
		<div class="quickout-order-bump" data-product-id="<?php echo esc_attr( $product->get_id() ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'quickout_toggle_bump' ) ); ?>">
			<label>
				<input type="checkbox" class="quickout-order-bump__checkbox" <?php checked( $checked ); ?> />
				<strong><?php echo esc_html( $config['headline'] ); ?></strong>
			</label>
			<?php if ( $config['description'] ) : ?>
				<p class="quickout-order-bump__desc"><?php echo esc_html( $config['description'] ); ?></p>
			<?php endif; ?>
			<p class="quickout-order-bump__price"><?php echo wp_kses_post( $product->get_price_html() ); ?></p>
		</div>
		<?php
	}

	public static function enqueue() {
		wp_register_script( 'quickout-order-bump', QUICKOUT_URL . 'assets/js/order-bump.js', array( 'jquery' ), QUICKOUT_VERSION, true );
		wp_enqueue_script( 'quickout-order-bump' );
		wp_localize_script( 'quickout-order-bump', 'quickoutBump', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ) ) );
	}

	public static function ajax_toggle() {
		check_ajax_referer( 'quickout_toggle_bump', 'nonce' );

		$product_id = absint( $_POST['product_id'] ?? 0 );
		$add        = ! empty( $_POST['add'] );
		$config     = self::get_config();

		if ( ! $product_id || $product_id !== (int) $config['product_id'] ) {
			wp_send_json_error();
		}

		// Remove any existing bump item first so we never duplicate it.
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( ! empty( $item[ self::CART_ITEM_FLAG ] ) ) {
				WC()->cart->remove_cart_item( $key );
			}
		}

		if ( $add ) {
			WC()->cart->add_to_cart( $product_id, 1, 0, array(), array( self::CART_ITEM_FLAG => true ) );
		}

		wp_send_json_success();
	}

	public static function apply_discount( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		$config = self::get_config();
		if ( empty( $config['discount_percent'] ) ) {
			return;
		}

		foreach ( $cart->get_cart() as $item ) {
			if ( empty( $item[ self::CART_ITEM_FLAG ] ) ) {
				continue;
			}
			$product   = $item['data'];
			$base      = $product->get_regular_price();
			$discounted = (float) $base * ( 1 - ( $config['discount_percent'] / 100 ) );
			$product->set_price( max( 0, $discounted ) );
		}
	}
}
