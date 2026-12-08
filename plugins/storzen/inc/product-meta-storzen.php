<?php
/**
 * Storzen — Product Meta Fields
 *
 * Adds a "Call for Price" checkbox to the WooCommerce Product Data panel
 * (General tab) so store managers can enable Call for Price per product.
 *
 * Meta key: _storzen_call_for_price
 * Value:    '1' (enabled) | '' (disabled)
 *
 * @package storzen
 * @since   1.1.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add the Call for Price checkbox field to the General product data tab.
 */
if ( ! function_exists( 'storzen_cfp_add_product_field' ) ) {
function storzen_cfp_add_product_field() {
	woocommerce_wp_checkbox(
		array(
			'id'          => '_storzen_call_for_price',
			'label'       => esc_html__( 'Call for Price', 'storzen' ),
			'description' => esc_html__( 'Hide the price and show a "Call for Price" message via the Storzen widget.', 'storzen' ),
		)
	);
}
} // end function_exists
add_action( 'woocommerce_general_product_data_panels', 'storzen_cfp_add_product_field' );

/**
 * Save the Call for Price meta value.
 *
 * @param int $post_id Product post ID.
 */
if ( ! function_exists( 'storzen_cfp_save_product_field' ) ) {
function storzen_cfp_save_product_field( $post_id ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing
	if ( ! isset( $_POST['woocommerce_meta_nonce'] )
		|| ! wp_verify_nonce( sanitize_key( $_POST['woocommerce_meta_nonce'] ), 'woocommerce_save_data' ) ) {
		return;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated
	$value = isset( $_POST['_storzen_call_for_price'] ) ? '1' : '';
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotValidated
	update_post_meta( $post_id, '_storzen_call_for_price', $value );
}
} // end function_exists
add_action( 'woocommerce_process_product_meta', 'storzen_cfp_save_product_field' );
