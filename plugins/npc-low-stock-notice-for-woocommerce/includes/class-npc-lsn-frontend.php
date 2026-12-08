<?php
/**
 * The notice on the single product page.
 *
 * @package NPC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Frontend: builds the low-stock message.
 */
class NPC_LSN_Frontend {

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'woocommerce_single_product_summary', array( $this, 'render' ), 25 );
	}

	/**
	 * Echo the notice for the current product.
	 */
	public function render() {
		global $product;
		if ( $product instanceof WC_Product ) {
			echo wp_kses_post( $this->html( $product ) );
		}
	}

	/**
	 * The notice for a product, or an empty string.
	 *
	 * @param WC_Product $product The product.
	 * @return string
	 */
	public function html( $product ) {
		$s = NPC_LSN_Settings::get();
		if ( empty( $s['enabled'] ) || ! $product->managing_stock() || ! $product->is_in_stock() ) {
			return '';
		}
		$qty       = (int) $product->get_stock_quantity();
		$threshold = (int) $s['threshold'];
		/**
		 * Lets a site change the stock level at or below which the notice shows.
		 *
		 * @param int        $threshold The level.
		 * @param WC_Product $product   The product.
		 */
		$threshold = (int) apply_filters( 'npc_lsn_threshold', $threshold, $product );
		if ( $qty < 1 || $qty > $threshold ) {
			return '';
		}
		$color = sanitize_hex_color( $s['color'] );
		$color = $color ? $color : '#c62828';

		return sprintf(
			'<p class="npc-lsn" role="status" style="margin:0 0 1em;font-weight:600;color:%1$s">%2$s</p>',
			esc_attr( $color ),
			esc_html( str_replace( '{qty}', (string) $qty, $s['message'] ) )
		);
	}
}
