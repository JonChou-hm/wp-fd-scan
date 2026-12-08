<?php
/**
 * Box element — frontend rendering and submission validation.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows the boxes on the product page, and validates what the customer
 * chose before it goes to the cart.
 *
 * Extracted from PersoNailit_Element_Box (see that file for the
 * reasoning behind the split). Receives the owning instance in the
 * constructor to call back get_default_settings()/get_type() — the
 * only data shared with the other collaborators.
 */
class PersoNailit_Element_Box_Frontend {

	/**
	 * @var PersoNailit_Element_Box
	 */
	private $element;

	/**
	 * @param PersoNailit_Element_Box $element Owning instance of this collaborator.
	 */
	public function __construct( $element ) {
		$this->element = $element;
	}

	/**
	 * Prints the boxes on the product page.
	 *
	 * Each box is a <button>: text mode shows the label, image mode
	 * (show_as_image) shows the box's own thumbnail. In both cases the
	 * title/aria-label always uses the label when it exists (even in
	 * image mode, for accessibility); if the box has no label
	 * (image-only), it falls back to a generic "Box #N".
	 *
	 * Unlike 'color', there's no fixed inline width/height — the box
	 * sizes to its content (width:auto/padding), handled in
	 * frontend.css.
	 *
	 * @param string $element_id Stable element id.
	 * @param array  $settings   Already-sanitized configuration.
	 * @return void
	 */
	public function render_frontend( $element_id, $settings ) {

		global $product;

		$boxes       = isset( $settings['boxes'] ) && is_array( $settings['boxes'] ) ? $settings['boxes'] : array();
		$required    = ! empty( $settings['required'] ) && 'yes' === $settings['required'];
		$default_id  = isset( $settings['default_box'] ) ? $settings['default_box'] : '';
		$default_box = null;
		$base_price  = $product ? (float) $product->get_price() : 0;

		if ( empty( $boxes ) ) {
			return;
		}

		// When the product has an active combo, it takes priority over
		// this element's own "Active box" for the pre-selected value —
		// see PersoNailit_Combinations::get_default_value_for_element().
		$default_id = PersoNailit_Combinations::get_default_value_for_element(
			$product ? $product->get_id() : 0,
			$element_id,
			$default_id
		);

		if ( '' !== $default_id ) {
			foreach ( $boxes as $box ) {
				if ( $box['id'] === $default_id ) {
					$default_box = $box;
					break;
				}
			}
		}

		$defaults = $this->element->get_default_settings();
		$type     = $this->element->get_type();

		$title               = PersoNailit_Settings::resolve_element_default( $type, 'title', $defaults['title'] );
		$title_font_size     = (int) PersoNailit_Settings::resolve_element_default( $type, 'title_font_size', $defaults['title_font_size'] );
		$show_selected_label = PersoNailit_Settings::resolve_element_default( $type, 'show_selected_label', $defaults['show_selected_label'] );

		// Same cascade as PersoNailit_Element_Color_Frontend::render_frontend(),
		// plus the 2 fields specific to Box (size, highlighted price)
		// read directly from $settings, already sanitized.
		$title       = PersoNailit_Element_Instance_Settings::resolve_title( $settings, $title );
		$show_title  = PersoNailit_Element_Instance_Settings::is_title_visible( $settings );
		$description = PersoNailit_Element_Instance_Settings::get_description( $settings );

		// 'box_size': same cascade as 'title' — this instance's
		// (product's) override, otherwise the type's GLOBAL default
		// ("Element Settings" screen), otherwise the factory default
		// ('m'). An empty box_size saved on the instance means "no
		// override", not "small" or anything else — see
		// PersoNailit_Element_Box_Sanitizer::sanitize().
		$box_size = ! empty( $settings['box_size'] ) ? $settings['box_size'] : PersoNailit_Settings::resolve_element_default( $type, 'box_size', $defaults['box_size'] );

		if ( ! in_array( $box_size, array( 's', 'm', 'l' ), true ) ) {
			$box_size = 'm';
		}

		// How many px each of the 3 sizes (Small/Medium/Large) measures
		// is always a GLOBAL default (unlike which one is active) — a
		// per-product "S" value wouldn't make sense, only choosing
		// WHICH of the 3 to use (above) does. Resolve the size in px
		// only for the tier that's actually active.
		$box_size_px = array(
			's' => (int) PersoNailit_Settings::resolve_element_default( $type, 'box_size_s', $defaults['box_size_s'] ),
			'm' => (int) PersoNailit_Settings::resolve_element_default( $type, 'box_size_m', $defaults['box_size_m'] ),
			'l' => (int) PersoNailit_Settings::resolve_element_default( $type, 'box_size_l', $defaults['box_size_l'] ),
		);

		$active_box_size_px = $box_size_px[ $box_size ];

		$show_price_in_box = ! empty( $settings['show_price_in_box'] ) && 'yes' === $settings['show_price_in_box'];

		// With active Combinations, each box's price is no longer "the
		// box's own price" (what this option shows) — it's the chosen
		// combo's price, decided client-side by PersoNailitPricing (JS)
		// based on ALL selected combinable elements, not just this box.
		// Showing the box's individual price here would be misleading,
		// so this option only has an effect outside Combinations mode.
		if ( $show_price_in_box && $product && PersoNailit_Combinations::is_active_for_product( $product->get_id() ) ) {
			$show_price_in_box = false;
		}

		$field_name = 'personailit[' . $element_id . '][value]';

		echo '<div class="personailit-field personailit-field-box" data-element-id="' . esc_attr( $element_id ) . '">';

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

		echo '<div class="personailit-box-options personailit-box-size-' . esc_attr( $box_size ) . '" style="--pi-box-size:' . esc_attr( $active_box_size_px ) . 'px;">';

		foreach ( $boxes as $box_index => $box ) {

			$show_as_image = ! empty( $box['show_as_image'] ) && 'yes' === $box['show_as_image'];
			$box_image_url = ! empty( $box['box_image_id'] ) ? wp_get_attachment_image_url( $box['box_image_id'], 'thumbnail' ) : '';
			$image_url     = ! empty( $box['image_id'] ) ? wp_get_attachment_image_url( $box['image_id'], 'large' ) : '';
			$is_default    = $default_box && $box['id'] === $default_box['id'];
			$has_price     = isset( $box['price'] ) && '' !== $box['price'];
			$total         = $has_price ? (float) $box['price'] : $base_price;

			// Same rule as "color": sale_price only counts relative to
			// this box's OWN price.
			$sale_price = ( $has_price && isset( $box['sale_price'] ) && '' !== $box['sale_price'] )
				? (float) $box['sale_price']
				: null;
			$on_sale    = null !== $sale_price && $sale_price < $total;

			$accessible_name = '' !== $box['label']
				? $box['label']
				/* translators: %d: box position, used when no name was given. */
				: sprintf( __( 'Box #%d', 'personailit' ), $box_index + 1 );

			echo '<button';
			echo ' type="button"';
			echo ' class="personailit-box-swatch' . ( $is_default ? ' is-selected' : '' ) . ( $show_as_image && $box_image_url ? ' has-image' : '' ) . '"';
			// "data-choice-id": shared contract for choice elements on the
			// product page — core frontend.js uses it to pre-select the
			// option a shop-listing link carried (?pi=<id>), by clicking
			// this button, without knowing which element it belongs to.
			echo ' data-choice-id="' . esc_attr( $box['id'] ) . '"';
			echo ' data-box-id="' . esc_attr( $box['id'] ) . '"';
			echo ' data-image="' . esc_url( $image_url ) . '"';
			echo ' data-price-html="' . esc_attr( $on_sale ? ( '<del>' . wc_price( $total ) . '</del> <ins>' . wc_price( $sale_price ) . '</ins>' ) : wc_price( $total ) ) . '"';
			echo ' data-price="' . esc_attr( $total ) . '"';
			echo ' data-sale-price="' . ( $on_sale ? esc_attr( $sale_price ) : '' ) . '"';
			// Out of stock: same rule as PersoNailit_Element_Color_Frontend
			// — only the source of truth outside Combinations mode.
			echo ' data-stock-status="' . esc_attr( isset( $box['stock_status'] ) ? $box['stock_status'] : 'instock' ) . '"';
			echo ' title="' . esc_attr( $accessible_name ) . '"';
			echo ' aria-label="' . esc_attr( $accessible_name ) . '"';
			echo '>';

			if ( $show_as_image && $box_image_url ) {
				echo '<img class="personailit-box-swatch-image" src="' . esc_url( $box_image_url ) . '" alt="" />';
			} else {
				echo '<span class="personailit-box-swatch-text">' . esc_html( $box['label'] ) . '</span>';
			}

			if ( $show_price_in_box ) {
				echo '<span class="personailit-box-swatch-price">';
				echo wp_kses_post( $on_sale ? ( '<del>' . wc_price( $total ) . '</del> <ins>' . wc_price( $sale_price ) . '</ins>' ) : wc_price( $total ) );
				echo '</span>';
			}

			echo '<span class="personailit-swatch-stock-badge" aria-hidden="true"></span>';

			echo '</button>';
		}

		echo '</div>';

		if ( 'yes' === $show_selected_label ) {

			echo '<div class="personailit-box-selected-label" data-element-id="' . esc_attr( $element_id ) . '">';
			if ( $default_box && '' !== $default_box['label'] ) {
				echo esc_html__( 'Selected:', 'personailit' ) . ' <strong>' . esc_html( $default_box['label'] ) . '</strong>';
			}
			echo '</div>';
		}

		echo '<input type="hidden" class="personailit-box-value" name="' . esc_attr( $field_name ) . '" value="' . ( $default_box ? esc_attr( $default_box['id'] ) : '' ) . '"' . ( $required ? ' required' : '' ) . ' />';

		echo '<div class="personailit-box-preview">';

		$default_image_url = $default_box && ! empty( $default_box['image_id'] ) ? wp_get_attachment_image_url( $default_box['image_id'], 'large' ) : '';

		echo '<img class="personailit-box-preview-image" src="' . esc_url( $default_image_url ) . '" alt="" style="' . ( $default_image_url ? '' : 'display:none;' ) . '" />';

		echo '</div>';

		echo '</div>';
	}

	/**
	 * Validates the box submitted by the customer against the boxes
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
		$boxes    = isset( $settings['boxes'] ) && is_array( $settings['boxes'] ) ? $settings['boxes'] : array();

		if ( '' === $raw ) {

			if ( $required ) {
				return array(
					'valid' => false,
					'value' => '',
					'error' => __( 'Please choose an option.', 'personailit' ),
				);
			}

			return array(
				'valid' => true,
				'value' => '',
				'error' => '',
			);
		}

		foreach ( $boxes as $box_index => $box ) {

			if ( $box['id'] === $raw ) {

				$value = '' !== $box['label']
					/* translators: %d: box position, used when no name was given. */
					? $box['label']
					: sprintf( __( 'Box #%d', 'personailit' ), $box_index + 1 );

				return array(
					'valid'          => true,
					'value'          => $value,
					// 'value' above is display-only (cart/order); code
					// that needs to COMPARE against a combo's saved id
					// (see PersoNailit_Combinations::find_combination_by_values())
					// must use the raw id, not the formatted label.
					'value_id'       => $box['id'],
					// Same criterion as the combo: a valid sale_price
					// lower than price wins, otherwise price, null if
					// even price isn't set.
					'price_override' => PersoNailit_Combinations::get_effective_price(
						isset( $box['price'] ) ? $box['price'] : '',
						isset( $box['sale_price'] ) ? $box['sale_price'] : ''
					),
					'price'          => isset( $box['price'] ) && '' !== $box['price'] ? (float) $box['price'] : null,
					'sale_price'     => isset( $box['sale_price'] ) && '' !== $box['sale_price'] ? (float) $box['sale_price'] : null,
					'reference'      => isset( $box['reference'] ) ? $box['reference'] : '',
					'weight'         => isset( $box['weight'] ) ? $box['weight'] : '',
					'dimensions'     => isset( $box['dimensions'] ) && is_array( $box['dimensions'] )
						? $box['dimensions']
						: array(
							'length' => '',
							'width'  => '',
							'height' => '',
						),
					'stock_status'   => isset( $box['stock_status'] ) ? $box['stock_status'] : 'instock',
					'image_id'       => isset( $box['image_id'] ) ? (int) $box['image_id'] : 0,
					'error'          => '',
				);
			}
		}

		return array(
			'valid' => false,
			'value' => '',
			'error' => __( 'The selected option is not valid.', 'personailit' ),
		);
	}
}
