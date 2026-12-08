<?php
/**
 * Color element — frontend rendering and submission validation.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows the color swatches on the product page, and validates what the
 * customer chose before it goes to the cart.
 *
 * Extracted from PersoNailit_Element_Color (see that file for the
 * reasoning behind the split). Receives the owning instance in the
 * constructor to call back get_default_settings()/get_type() — the
 * only data shared with the other collaborators.
 */
class PersoNailit_Element_Color_Frontend {

	/**
	 * @var PersoNailit_Element_Color
	 */
	private $element;

	/**
	 * @param PersoNailit_Element_Color $element Owning instance of this collaborator.
	 */
	public function __construct( $element ) {
		$this->element = $element;
	}

	/**
	 * Prints the color swatches on the product page.
	 *
	 * @param string $element_id Stable element id.
	 * @param array  $settings   Already-sanitized configuration.
	 * @return void
	 */
	public function render_frontend( $element_id, $settings ) {

		global $product;

		$colors        = isset( $settings['colors'] ) && is_array( $settings['colors'] ) ? $settings['colors'] : array();
		$required      = ! empty( $settings['required'] ) && 'yes' === $settings['required'];
		$default_id    = isset( $settings['default_color'] ) ? $settings['default_color'] : '';
		$default_color = null;
		$base_price    = $product ? (float) $product->get_price() : 0;

		if ( empty( $colors ) ) {
			return;
		}

		// If the product has active Combinations and a "Active combo"
		// set that includes this element, that value starts pre-
		// selected — not the element's own "Active color"
		// (default_color above). With no active Combinations, or no
		// applicable default combo, nothing changes here.
		$default_id = PersoNailit_Combinations::get_default_value_for_element(
			$product ? $product->get_id() : 0,
			$element_id,
			$default_id
		);

		if ( '' !== $default_id ) {
			foreach ( $colors as $color ) {
				if ( $color['id'] === $default_id ) {
					$default_color = $color;
					break;
				}
			}
		}

		$defaults = $this->element->get_default_settings();
		$type     = $this->element->get_type();

		$title               = PersoNailit_Settings::resolve_element_default( $type, 'title', $defaults['title'] );
		$title_font_size     = (int) PersoNailit_Settings::resolve_element_default( $type, 'title_font_size', $defaults['title_font_size'] );
		$show_selected_label = PersoNailit_Settings::resolve_element_default( $type, 'show_selected_label', $defaults['show_selected_label'] );
		$swatch_size         = (int) PersoNailit_Settings::resolve_element_default( $type, 'swatch_size', $defaults['swatch_size'] );

		// On top of the cascade above (type default / factory default),
		// this instance's Advanced panel can hide the title, replace it
		// with one specific to this product, and add a description —
		// see PersoNailit_Element_Instance_Settings.
		$title       = PersoNailit_Element_Instance_Settings::resolve_title( $settings, $title );
		$show_title  = PersoNailit_Element_Instance_Settings::is_title_visible( $settings );
		$description = PersoNailit_Element_Instance_Settings::get_description( $settings );

		$field_name = 'personailit[' . $element_id . '][value]';

		echo '<div class="personailit-field personailit-field-color" data-element-id="' . esc_attr( $element_id ) . '">';

		if ( $show_title ) {
			echo '<label class="personailit-label" style="font-size:' . esc_attr( $title_font_size ) . 'px;">';
			echo esc_html( $title );
			if ( $required ) {
				echo ' <span class="personailit-required-mark" aria-hidden="true">*</span>';
			}
			echo '</label>';
		}

		if ( '' !== $description ) {
			echo '<p class="personailit-field-description">' . esc_html( $description ) . '</p>';
		}

		echo '<div class="personailit-color-swatches">';

		foreach ( $colors as $color ) {

			$image_url  = $color['image_id'] ? wp_get_attachment_image_url( $color['image_id'], 'large' ) : '';
			$is_default = $default_color && $color['id'] === $default_color['id'];
			$has_price  = isset( $color['price'] ) && '' !== $color['price'];
			$total      = $has_price ? (float) $color['price'] : $base_price;

			// sale_price only makes sense relative to this color's OWN
			// price — with no price of its own, $total is already the
			// product's normal price (which may have its own native
			// WooCommerce sale, unrelated to this color), so we don't
			// show sale_price in that case.
			$sale_price = ( $has_price && isset( $color['sale_price'] ) && '' !== $color['sale_price'] )
				? (float) $color['sale_price']
				: null;
			$on_sale    = null !== $sale_price && $sale_price < $total;

			echo '<button';
			echo ' type="button"';
			echo ' class="personailit-color-swatch' . ( $is_default ? ' is-selected' : '' ) . '"';
			echo ' style="background-color:' . esc_attr( $color['hex'] ) . ';width:' . esc_attr( $swatch_size ) . 'px;height:' . esc_attr( $swatch_size ) . 'px;"';
			// "data-choice-id": shared contract for choice elements on the
			// product page — core frontend.js uses it to pre-select the
			// option a shop-listing link carried (?pi=<id>), by clicking
			// this button, without knowing which element it belongs to.
			echo ' data-choice-id="' . esc_attr( $color['id'] ) . '"';
			echo ' data-color-id="' . esc_attr( $color['id'] ) . '"';
			echo ' data-image="' . esc_url( $image_url ) . '"';
			echo ' data-price-html="' . esc_attr( $on_sale ? ( '<del>' . wc_price( $total ) . '</del> <ins>' . wc_price( $sale_price ) . '</ins>' ) : wc_price( $total ) ) . '"';
			echo ' data-price="' . esc_attr( $total ) . '"';
			echo ' data-sale-price="' . ( $on_sale ? esc_attr( $sale_price ) : '' ) . '"';
			// Out of stock: this color's individual state — only the
			// source of truth when the product does NOT have active
			// Combinations (in Combinations mode, the combo is in
			// charge — see PersoNailit_Frontend::get_combinations_payload()
			// and pricing.js).
			echo ' data-stock-status="' . esc_attr( isset( $color['stock_status'] ) ? $color['stock_status'] : 'instock' ) . '"';
			echo ' title="' . esc_attr( $color['label'] ) . '"';
			echo ' aria-label="' . esc_attr( $color['label'] ) . '"';
			echo '>';
			echo '<span class="personailit-swatch-stock-badge" aria-hidden="true"></span>';
			echo '</button>';
		}

		echo '</div>';

		if ( 'yes' === $show_selected_label ) {

			echo '<div class="personailit-color-selected-label" data-element-id="' . esc_attr( $element_id ) . '">';
			if ( $default_color && '' !== $default_color['label'] ) {
				echo esc_html__( 'Selected:', 'personailit' ) . ' <strong>' . esc_html( $default_color['label'] ) . '</strong>';
			}
			echo '</div>';
		}

		echo '<input type="hidden" class="personailit-color-value" name="' . esc_attr( $field_name ) . '" value="' . ( $default_color ? esc_attr( $default_color['id'] ) : '' ) . '"' . ( $required ? ' required' : '' ) . ' />';

		echo '<div class="personailit-color-preview">';

		$default_image_url = $default_color ? wp_get_attachment_image_url( $default_color['image_id'], 'large' ) : '';

		echo '<img class="personailit-color-preview-image" src="' . esc_url( $default_image_url ) . '" alt="" style="' . ( $default_image_url ? '' : 'display:none;' ) . '" />';

		echo '</div>';

		echo '</div>';
	}

	/**
	 * Validates the color submitted by the customer against the colors
	 * configured in the admin — never trusts the value coming from
	 * $_POST without checking it against the element's real options.
	 *
	 * @param string $element_id Stable element id.
	 * @param array  $settings   Already-sanitized configuration.
	 * @return array
	 */
	public function validate_submission( $element_id, $settings ) {

		$raw = isset( $_POST['personailit'][ $element_id ]['value'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? sanitize_text_field( wp_unslash( $_POST['personailit'][ $element_id ]['value'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			: '';

		$required = ! empty( $settings['required'] ) && 'yes' === $settings['required'];
		$colors   = isset( $settings['colors'] ) && is_array( $settings['colors'] ) ? $settings['colors'] : array();

		if ( '' === $raw ) {

			if ( $required ) {
				return array(
					'valid' => false,
					'value' => '',
					'error' => __( 'Please choose a color.', 'personailit' ),
				);
			}

			return array(
				'valid' => true,
				'value' => '',
				'error' => '',
			);
		}

		foreach ( $colors as $color ) {

			if ( $color['id'] === $raw ) {

				$value = '' !== $color['label']
					? sprintf( '%s (%s)', $color['label'], $color['hex'] )
					: $color['hex'];

				return array(
					'valid'          => true,
					'value'          => $value,
					// 'value' above is display-only (cart/order); code
					// that needs to COMPARE against a combo's saved id
					// (see PersoNailit_Combinations::find_combination_by_values())
					// must use the raw id, not the formatted label.
					'value_id'       => $color['id'],
					// Same criterion as the combo: a valid sale_price
					// lower than price wins, otherwise price, null if
					// even price isn't set.
					'price_override' => PersoNailit_Combinations::get_effective_price(
						isset( $color['price'] ) ? $color['price'] : '',
						isset( $color['sale_price'] ) ? $color['sale_price'] : ''
					),
					// Raw price/sale_price (not just the already-
					// resolved price_override) — for anyone who needs to
					// show "from X to Y" instead of just the final value
					// (e.g. order meta), without redoing the calculation.
					'price'          => isset( $color['price'] ) && '' !== $color['price'] ? (float) $color['price'] : null,
					'sale_price'     => isset( $color['sale_price'] ) && '' !== $color['sale_price'] ? (float) $color['sale_price'] : null,
					'reference'      => isset( $color['reference'] ) ? $color['reference'] : '',
					'weight'         => isset( $color['weight'] ) ? $color['weight'] : '',
					'dimensions'     => isset( $color['dimensions'] ) && is_array( $color['dimensions'] )
						? $color['dimensions']
						: array(
							'length' => '',
							'width'  => '',
							'height' => '',
						),
					'stock_status'   => isset( $color['stock_status'] ) ? $color['stock_status'] : 'instock',
					'image_id'       => isset( $color['image_id'] ) ? (int) $color['image_id'] : 0,
					'error'          => '',
				);
			}
		}

		return array(
			'valid' => false,
			'value' => '',
			'error' => __( 'The selected color is not valid.', 'personailit' ),
		);
	}
}
