<?php
/**
 * Per-product VAT rate override, used when WooCommerce taxes are off.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Documents\OrderLines;
use BulCommerce\Settings;

final class ProductVatField {

	public function register(): void {
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'product_field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ) );
		add_action( 'woocommerce_variation_options_pricing', array( $this, 'variation_field' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation' ), 10, 2 );
	}

	/**
	 * @param string $current the rate this product already carries, so a rate the shop has since taken
	 *                        off its list is still on the menu while that product uses it. Without it the
	 *                        select would quietly fall back to the default and the next save of the
	 *                        product would re-rate it, with nothing on the screen having said so.
	 * @return array<string,string>
	 */
	private function options( bool $variation, string $current = '' ): array {
		$default = $variation
			? __( 'Same as parent product', 'bulcommerce' )
			/* translators: %s: default VAT rate */
			: sprintf( __( 'Store default (%s%%)', 'bulcommerce' ), Settings::get( 'default_vat_rate' ) );
		$rates = Settings::rate_choices();
		if ( '' !== $current && ! array_key_exists( $current, $rates ) ) {
			$rates[ $current ] = $current . '%';
			uksort( $rates, static fn( $a, $b ) => (float) $b <=> (float) $a );
		}
		return array( '' => $default ) + $rates;
	}

	public function product_field(): void {
		if ( wc_tax_enabled() ) {
			return;
		}
		echo '<div class="options_group">';
		woocommerce_wp_select(
			array(
				'id'          => OrderLines::PRODUCT_RATE_META,
				'label'       => __( 'VAT rate on documents', 'bulcommerce' ),
				'options'     => $this->options( false, (string) get_post_meta( (int) get_the_ID(), OrderLines::PRODUCT_RATE_META, true ) ),
				'desc_tip'    => true,
				'description' => __( 'VAT included in this product\'s price, used on Bulgarian invoices.', 'bulcommerce' ),
			)
		);
		echo '</div>';
	}

	public function save_product( \WC_Product $product ): void {
		if ( ! isset( $_POST[ OrderLines::PRODUCT_RATE_META ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the product form nonce.
			return;
		}
		$value = sanitize_text_field( wp_unslash( $_POST[ OrderLines::PRODUCT_RATE_META ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$this->store( $product, $value );
	}

	public function variation_field( int $loop, array $variation_data, \WP_Post $variation ): void {
		if ( wc_tax_enabled() ) {
			return;
		}
		woocommerce_wp_select(
			array(
				'id'            => 'bulcom_vat_rate_' . $loop,
				'name'          => 'bulcom_vat_rate[' . $loop . ']',
				'label'         => __( 'VAT rate on documents', 'bulcommerce' ),
				'options'       => $this->options( true, (string) get_post_meta( $variation->ID, OrderLines::PRODUCT_RATE_META, true ) ),
				'value'         => (string) get_post_meta( $variation->ID, OrderLines::PRODUCT_RATE_META, true ),
				'wrapper_class' => 'form-row form-row-full',
			)
		);
	}

	public function save_variation( int $variation_id, int $loop ): void {
		if ( ! isset( $_POST['bulcom_vat_rate'][ $loop ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the variations nonce.
			return;
		}
		$variation = wc_get_product( $variation_id );
		if ( $variation ) {
			$this->store( $variation, sanitize_text_field( wp_unslash( $_POST['bulcom_vat_rate'][ $loop ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$variation->save();
		}
	}

	private function store( \WC_Product $product, string $value ): void {
		if ( '' === $value ) {
			$product->delete_meta_data( OrderLines::PRODUCT_RATE_META );
		} elseif ( array_key_exists( $value, Settings::rate_choices() ) ) {
			$product->update_meta_data( OrderLines::PRODUCT_RATE_META, $value );
		}
	}
}
