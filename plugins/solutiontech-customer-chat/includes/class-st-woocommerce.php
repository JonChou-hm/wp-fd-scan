<?php
/**
 * WooCommerce Integration for Solutiontech Whatsapp.
 *
 * @package Solutiontech_WhatsApp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Solutiontech_WhatsApp_WooCommerce
 */
class Solutiontech_WhatsApp_WooCommerce {

	/**
	 * Singleton instance.
	 *
	 * @var Solutiontech_WhatsApp_WooCommerce|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Solutiontech_WhatsApp_WooCommerce
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$settings = Solutiontech_WhatsApp_Helpers::get_settings();

		// Single Product button.
		if ( '1' === $settings['woo_enabled'] ) {
			$hook = ! empty( $settings['woo_btn_position'] ) ? $settings['woo_btn_position'] : 'woocommerce_after_add_to_cart_button';
			add_action( $hook, array( $this, 'render_product_button' ), 20 );
		}

		// Cart button.
		if ( '1' === $settings['woo_cart_enabled'] ) {
			add_action( 'woocommerce_proceed_to_checkout', array( $this, 'render_cart_button' ), 25 );
		}
	}

	/**
	 * Render "Order on WhatsApp" button on Single Product page.
	 */
	public function render_product_button() {
		global $product;

		if ( ! is_a( $product, 'WC_Product' ) ) {
			return;
		}

		$settings = Solutiontech_WhatsApp_Helpers::get_settings();
		$phone    = $settings['phone_number'];

		if ( empty( $phone ) ) {
			return;
		}

		$price = wp_strip_all_tags( wc_price( $product->get_price() ) );
		$sku   = $product->get_sku() ? $product->get_sku() : __( 'N/A', 'solutiontech-customer-chat' );

		$custom_tags = array(
			'{product_name}'  => $product->get_name(),
			'{product_sku}'   => $sku,
			'{product_price}' => $price,
			'{product_url}'   => get_permalink( $product->get_id() ),
		);

		$message = Solutiontech_WhatsApp_Helpers::replace_tags( $settings['woo_message'], $custom_tags );
		$url     = Solutiontech_WhatsApp_Helpers::build_whatsapp_url( $phone, $message );
		$btn_text = ! empty( $settings['woo_btn_text'] ) ? $settings['woo_btn_text'] : __( 'Pedir por WhatsApp', 'solutiontech-customer-chat' );

		?>
		<div class="st-wa-woo-btn-wrap">
			<a href="<?php echo esc_url( $url ); ?>" class="button st-wa-woo-btn st-wa-trigger-link" target="_blank" rel="noopener noreferrer" data-agent="<?php echo esc_attr( $settings['agent_name'] ); ?>" data-source="woocommerce_product">
				<?php echo Solutiontech_WhatsApp_Helpers::get_whatsapp_icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span><?php echo esc_html( $btn_text ); ?></span>
			</a>
		</div>
		<?php
	}

	/**
	 * Render WhatsApp inquiry button on Cart page.
	 */
	public function render_cart_button() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}

		$settings = Solutiontech_WhatsApp_Helpers::get_settings();
		$phone    = $settings['phone_number'];

		if ( empty( $phone ) ) {
			return;
		}

		$cart_items = array();
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'];
			if ( $product ) {
				$cart_items[] = sprintf(
					'- %s x%d (%s)',
					$product->get_name(),
					$cart_item['quantity'],
					wp_strip_all_tags( wc_price( $cart_item['line_total'] ) )
				);
			}
		}

		$total = wp_strip_all_tags( wc_price( WC()->cart->get_total( 'edit' ) ) );

		$message = sprintf(
			/* translators: 1: site name, 2: cart items list, 3: cart total */
			__( "¡Hola! Me gustaría hacer una consulta o comprar los productos de mi carrito en %1\$s:\n\n%2\$s\n\nTotal: %3\$s", 'solutiontech-customer-chat' ),
			get_bloginfo( 'name' ),
			implode( "\n", $cart_items ),
			$total
		);

		$url      = Solutiontech_WhatsApp_Helpers::build_whatsapp_url( $phone, $message );
		$btn_text = ! empty( $settings['woo_cart_btn_text'] ) ? $settings['woo_cart_btn_text'] : __( 'Consultar Carrito por WhatsApp', 'solutiontech-customer-chat' );

		?>
		<div class="st-wa-woo-cart-btn-wrap">
			<a href="<?php echo esc_url( $url ); ?>" class="button alt st-wa-woo-btn st-wa-woo-cart-btn st-wa-trigger-link" target="_blank" rel="noopener noreferrer" data-agent="<?php echo esc_attr( $settings['agent_name'] ); ?>" data-source="woocommerce_cart">
				<?php echo Solutiontech_WhatsApp_Helpers::get_whatsapp_icon_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span><?php echo esc_html( $btn_text ); ?></span>
			</a>
		</div>
		<?php
	}
}
