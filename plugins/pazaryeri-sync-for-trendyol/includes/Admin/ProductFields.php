<?php
namespace WooTrendyolSync\Admin;

class ProductFields {
	public static function simple() {
		woocommerce_wp_text_input(
			array(
				'id'          => '_trendyol_barcode',
				'label'       => __( 'Trendyol barcode', 'pazaryeri-sync-for-trendyol' ),
				'desc_tip'    => true,
				'description' => __( 'Barcode of the approved product on Trendyol.', 'pazaryeri-sync-for-trendyol' ),
			)
		);
	}

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies its product/variation nonces before these hooks run.
	public static function save_simple( $post_id ) {
		if ( isset( $_POST['_trendyol_barcode'] ) ) {
			update_post_meta( $post_id, '_trendyol_barcode', sanitize_text_field( wp_unslash( $_POST['_trendyol_barcode'] ) ) );
		}
	}

	public static function variation( $loop, $data, $variation ) {
		woocommerce_wp_text_input(
			array(
				'id'            => "_trendyol_barcode_{$loop}",
				'name'          => "_trendyol_barcode[{$loop}]",
				'label'         => __( 'Trendyol barcode', 'pazaryeri-sync-for-trendyol' ),
				'value'         => get_post_meta( $variation->ID, '_trendyol_barcode', true ),
				'wrapper_class' => 'form-row form-row-full',
			)
		);
	}

	public static function save_variation( $variation_id, $i ) {
		if ( isset( $_POST['_trendyol_barcode'][ $i ] ) ) {
			update_post_meta( $variation_id, '_trendyol_barcode', sanitize_text_field( wp_unslash( $_POST['_trendyol_barcode'][ $i ] ) ) );
		}
	}
	// phpcs:enable
}
