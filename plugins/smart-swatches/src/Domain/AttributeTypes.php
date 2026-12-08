<?php
/**
 * The Smart Swatches attribute types (docs/redevelopment/PLAN.md Phase 8).
 *
 * 1.1.7 registered them only on the Attributes screen, so attributes created or updated anywhere else
 * (REST API, WP-CLI, imports) were validated against WooCommerce's own list and reset to `select`.
 * 2.0 registers them everywhere except where WooCommerce's product editor prints its attribute rows:
 * that template shows the term picker only for `select` (and `wc-visual`) attributes and treats an
 * unknown type as `select`, which is what kept the picker visible for swatch attributes in 1.x.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attribute types.
 */
final class AttributeTypes {

	/**
	 * Admin AJAX actions that render WooCommerce's product attribute rows.
	 */
	const EDITOR_AJAX = array( 'woocommerce_add_attribute', 'woocommerce_save_attributes', 'woocommerce_add_attributes_and_variations' );

	/**
	 * Type slug => label: 1.x slugs in 1.x's order (WooCommerce's Type dropdown and code reading the
	 * filter see the same list as before); labels as the design names them. The design's own order
	 * is applied by the Attributes screen's dropdown (resources/js/admin/attributes).
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			'select'         => __( 'Select', 'smart-swatches' ),
			'label'          => __( 'Button/Label', 'smart-swatches' ),
			'color'          => __( 'Color', 'smart-swatches' ),
			'image'          => __( 'Image', 'smart-swatches' ),
			'radio_btn'      => __( 'Radio Button', 'smart-swatches' ),
			'img_with_label' => __( 'Image with Label', 'smart-swatches' ),
		);
	}

	/**
	 * Register the filter.
	 */
	public static function init() {
		add_filter( 'product_attributes_type_selector', array( __CLASS__, 'register' ) );
		// Wherever an attribute is deleted (screen, REST, CLI), its swatch settings go with it.
		add_action( 'woocommerce_attribute_deleted', array( AttributeSettings::class, 'delete' ) );
	}

	/**
	 * `product_attributes_type_selector`.
	 *
	 * @param array $types Types.
	 * @return array
	 */
	public static function register( $types ) {
		if ( self::in_product_editor() ) {
			return $types;
		}
		$types           = wp_parse_args( (array) $types, self::labels() );
		$types['select'] = self::labels()['select'];
		return $types;
	}

	/**
	 * Type slug of a label or slug (import files carry labels; case and spacing do not matter).
	 *
	 * @param string $value Label or slug.
	 * @return string Type slug, '' when unknown.
	 */
	public static function from_label( $value ) {
		$key = strtolower( preg_replace( '/[\s_\-\/]+/', '', (string) $value ) );
		foreach ( self::labels() as $slug => $label ) {
			if ( strtolower( preg_replace( '/[\s_\-\/]+/', '', $label ) ) === $key || str_replace( '_', '', $slug ) === $key ) {
				return $slug;
			}
		}
		$aliases = array(
			'button'   => 'label',
			'colour'   => 'color',
			'radio'    => 'radio_btn',
			'dropdown' => 'select',
		);
		return isset( $aliases[ $key ] ) ? $aliases[ $key ] : '';
	}

	/**
	 * Whether this request renders the product editor's attribute rows.
	 *
	 * @return bool
	 */
	private static function in_product_editor() {
		if ( wp_doing_ajax() ) {
			$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only context check.
			return in_array( $action, self::EDITOR_AJAX, true );
		}
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		return $screen && 'post' === $screen->base && 'product' === $screen->post_type;
	}
}
