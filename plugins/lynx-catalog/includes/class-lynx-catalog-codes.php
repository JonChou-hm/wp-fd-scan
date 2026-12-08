<?php
/**
 * Classification codes (UNSPSC, eCl@ss) and order unit, on product categories and products.
 *
 * @package LynxCatalog
 */

defined( 'ABSPATH' ) || exit;

/**
 * Category codes apply to every product of the category and of its sub-categories; a product code overrides them.
 */
final class Lynx_Catalog_Codes {

	const UNSPSC = 'lynx_catalog_unspsc';
	const ECLASS = 'lynx_catalog_eclass';
	const UNIT   = 'lynx_catalog_unit';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'product_cat_add_form_fields', array( self::class, 'category_add_fields' ) );
		add_action( 'product_cat_edit_form_fields', array( self::class, 'category_edit_fields' ) );
		add_action( 'created_product_cat', array( self::class, 'save_category' ) );
		add_action( 'edited_product_cat', array( self::class, 'save_category' ) );
		add_action( 'woocommerce_product_options_general_product_data', array( self::class, 'product_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( self::class, 'save_product' ) );
	}

	/**
	 * Normalise a code, or return '' when it is malformed.
	 *
	 * @param string $key   Meta key.
	 * @param mixed  $value Raw input.
	 */
	public static function clean( string $key, $value ): string {
		$value = strtoupper( trim( (string) $value ) );
		if ( self::UNIT === $key ) {
			return preg_match( '/^[A-Z0-9]{2,3}$/', $value ) ? $value : '';
		}
		$digits = str_replace( '-', '', $value );
		return preg_match( '/^\d{8}$/', $digits ) ? $digits : '';
	}

	/**
	 * Field labels.
	 */
	private static function labels(): array {
		return array(
			self::UNSPSC => __( 'UNSPSC code', 'lynx-catalog' ),
			self::ECLASS => __( 'eCl@ss class', 'lynx-catalog' ),
		);
	}

	/**
	 * "Add category" form.
	 */
	public static function category_add_fields(): void {
		wp_nonce_field( 'lynx_catalog_term', 'lynx_catalog_term_nonce' );
		foreach ( self::labels() as $key => $label ) {
			printf(
				'<div class="form-field"><label for="%1$s">%2$s</label><input id="%1$s" name="%1$s" maxlength="11" inputmode="numeric"><p>%3$s</p></div>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_html__( '8 digits. Applies to the products of this category and of its sub-categories.', 'lynx-catalog' )
			);
		}
	}

	/**
	 * "Edit category" form.
	 *
	 * @param WP_Term $term Category.
	 */
	public static function category_edit_fields( WP_Term $term ): void {
		wp_nonce_field( 'lynx_catalog_term', 'lynx_catalog_term_nonce' );
		foreach ( self::labels() as $key => $label ) {
			printf(
				'<tr class="form-field"><th scope="row"><label for="%1$s">%2$s</label></th><td><input id="%1$s" name="%1$s" value="%3$s" maxlength="11" inputmode="numeric"><p class="description">%4$s</p></td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( (string) get_term_meta( $term->term_id, $key, true ) ),
				esc_html__( '8 digits. Applies to the products of this category and of its sub-categories.', 'lynx-catalog' )
			);
		}
	}

	/**
	 * Save category codes.
	 *
	 * @param int $term_id Category ID.
	 */
	public static function save_category( int $term_id ): void {
		if ( ! isset( $_POST['lynx_catalog_term_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['lynx_catalog_term_nonce'] ), 'lynx_catalog_term' ) || ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		foreach ( array_keys( self::labels() ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				update_term_meta( $term_id, $key, self::clean( $key, sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) );
			}
		}
	}

	/**
	 * Product "General" tab.
	 */
	public static function product_fields(): void {
		echo '<div class="options_group">';
		foreach ( self::labels() as $key => $label ) {
			woocommerce_wp_text_input(
				array(
					'id'          => $key,
					'label'       => $label,
					'desc_tip'    => true,
					'description' => __( '8 digits. Leave empty to use the code of the product category.', 'lynx-catalog' ),
				)
			);
		}
		woocommerce_wp_text_input(
			array(
				'id'          => self::UNIT,
				'label'       => __( 'Order unit (UN/ECE)', 'lynx-catalog' ),
				'desc_tip'    => true,
				'description' => __( 'For example EA (each), C62 (piece), BX (box), KGM (kilogram). Leave empty to use the default unit.', 'lynx-catalog' ),
			)
		);
		echo '</div>';
	}

	/**
	 * Save product codes (WooCommerce has already checked the nonce and the capability).
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save_product( WC_Product $product ): void {
		foreach ( array( self::UNSPSC, self::ECLASS, self::UNIT ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by WooCommerce before this hook.
			if ( isset( $_POST[ $key ] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by WooCommerce before this hook.
				$product->update_meta_data( $key, self::clean( $key, sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) );
			}
		}
	}

	/**
	 * Code of a product: its own, else its parent's (variations), else the nearest category's.
	 *
	 * @param WC_Product $product Product or variation.
	 * @param string     $key     Meta key.
	 */
	public static function of( WC_Product $product, string $key ): string {
		$own = (string) $product->get_meta( $key );
		if ( '' !== $own ) {
			return $own;
		}
		$parent = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : null;
		if ( $parent ) {
			return self::of( $parent, $key );
		}
		if ( self::UNIT === $key ) {
			return '';
		}
		$categories = $product->get_category_ids();
		sort( $categories );
		foreach ( $categories as $term_id ) {
			foreach ( array_merge( array( $term_id ), get_ancestors( $term_id, 'product_cat', 'taxonomy' ) ) as $id ) {
				$code = (string) get_term_meta( $id, $key, true );
				if ( '' !== $code ) {
					return $code;
				}
			}
		}
		return '';
	}
}
