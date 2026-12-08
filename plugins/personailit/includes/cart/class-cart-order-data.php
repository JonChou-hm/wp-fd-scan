<?php
/**
 * Cart display and order line item meta for PersoNailit.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extracted from PersoNailit_Cart (see PersoNailit_Cart for the
 * overall rationale behind the split). This class handles showing the
 * filled-in elements to the customer (cart, thumbnail) and saving them
 * as order item meta — the two ends that need to format/read the same
 * value saved by PersoNailit_Cart_Validation, so they share the
 * formatting helpers below.
 */
class PersoNailit_Cart_Order_Data {

	/**
	 * Key of the single cart row that groups every PersoNailit value.
	 * Also ends up in the row's CSS class (WooCommerce prints
	 * `dt.variation-{key}` / `dd.variation-{key}`), which assets/css/cart.css
	 * relies on to hide the "PersoNailit:" label — so it's a fixed,
	 * untranslated string.
	 *
	 * @var string
	 */
	const CART_DETAILS_KEY = 'PersoNailit';

	/* =========================
	   DISPLAY CART
	========================= */

	/**
	 * Shows the filled-in elements on the cart page.
	 *
	 * @param array $item_data Existing rows.
	 * @param array $cart_item Cart item data.
	 * @return array
	 */
	public function display( $item_data, $cart_item ) {

		if ( empty( $cart_item['personailit_data'] ) ) {
			return $item_data;
		}

		$rows = array();

		foreach ( $cart_item['personailit_data'] as $element_data ) {

			$row = $this->format_element_row( $element_data );

			if ( null !== $row ) {
				$rows[] = $row;
			}
		}

		if ( empty( $rows ) ) {
			return $item_data;
		}

		if ( ! $this->use_collapsible_details() ) {
			return array_merge( $item_data, $rows );
		}

		$item_data[] = $this->build_collapsible_row( $rows );

		return $item_data;
	}

	/**
	 * Groups every PersoNailit value of a cart item into ONE row whose
	 * display is a native <details> element: closed by default (so every
	 * page load/AJAX refresh shows it closed again), opened/closed by the
	 * customer clicking its <summary> — no JavaScript needed, and it works
	 * the same in the cart, checkout and mini-cart.
	 *
	 * Kept on a single line on purpose: WooCommerce runs the display
	 * through wpautop(), which would turn newlines into <br>/<p>. Every
	 * tag used here is allowed by wp_kses_post(), which WooCommerce also
	 * applies.
	 *
	 * 'value' stays plain text ("Color: Blue, Text: Pedro") for anything
	 * that reads it instead of 'display'.
	 *
	 * @param array $rows {key, value} rows from format_element_row().
	 * @return array Single item data row.
	 */
	private function build_collapsible_row( array $rows ) {

		/**
		 * Filters the text of the button that opens the personalization
		 * details in the cart.
		 *
		 * @param string $label Button text.
		 */
		$defaults = PersoNailit_Admin_Global_Settings::get_defaults();
		$label    = apply_filters(
			'personailit_cart_details_label',
			PersoNailit_Settings::get_global_setting( 'cart_details_label', $defaults['cart_details_label'] )
		);

		$html  = '<details class="personailit-cart-details">';
		$html .= '<summary class="personailit-cart-details-toggle">' . esc_html( $label ) . '</summary>';
		$html .= '<div class="personailit-cart-details-list">';

		$plain = array();

		foreach ( $rows as $row ) {
			$html   .= '<div class="personailit-cart-details-row">';
			$html   .= '<span class="personailit-cart-details-key">' . esc_html( $row['key'] ) . ':</span> ';
			$html   .= '<span class="personailit-cart-details-value">' . esc_html( $row['value'] ) . '</span>';
			$html   .= '</div>';
			$plain[] = $row['key'] . ': ' . $row['value'];
		}

		$html .= '</div>';
		$html .= '</details>';

		return array(
			'key'     => self::CART_DETAILS_KEY,
			'value'   => implode( ', ', $plain ),
			'display' => $html,
		);
	}

	/**
	 * Whether the cart can show the collapsible details (classic cart,
	 * checkout and mini-cart, rendered by PHP templates as HTML).
	 *
	 * Falls back to the plain one-row-per-element list when the data is
	 * being read by WooCommerce's Store API — what the Cart, Checkout and
	 * Mini-Cart BLOCKS use. Those render it with React, which doesn't
	 * render a <details> element: the markup would be stripped and every
	 * value would end up glued together.
	 *
	 * @return bool
	 */
	private function use_collapsible_details() {

		/**
		 * Filters whether PersoNailit's values are grouped behind a
		 * collapsible button in the cart (true) or listed one per row
		 * (false).
		 *
		 * @param bool $collapsible Default decision.
		 */
		return (bool) apply_filters( 'personailit_cart_collapsible_details', ! $this->is_store_api_request() );
	}

	/**
	 * True when the current call comes from WooCommerce's Store API.
	 *
	 * Checking REST_REQUEST alone isn't enough: block pages also "preload"
	 * the Store API response while the page itself is rendered (a normal,
	 * non-REST request), so the call stack is checked for the Store API's
	 * namespace too. Arguments are ignored and the depth is capped, so
	 * this stays cheap.
	 *
	 * @return bool
	 */
	private function is_store_api_request() {

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Read-only caller check, see docblock.
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 40 ) as $frame ) {
			if ( isset( $frame['class'] ) && 0 === strpos( $frame['class'], 'Automattic\\WooCommerce\\StoreApi\\' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Replaces the product thumbnail in the cart/checkout with the
	 * active combo's image (when the cart item has one, and that combo
	 * has its own image) or, failing that, with the image of the
	 * element (box or color) chosen by the customer. If more than one
	 * element has an image, the last one found wins — same criterion
	 * used in PersoNailit_Cart_Pricing::apply_elements_price() for the
	 * price_override.
	 *
	 * Follows the same priority already used for the price
	 * (resolve_effective_price()) and on the frontend (pricing.js,
	 * applyCombinationImage()): the combo, when active and with its own
	 * image, is always the source that wins.
	 *
	 * @param string $thumbnail Original thumbnail HTML (product image).
	 * @param array  $cart_item Cart item data.
	 * @return string
	 */
	public function cart_item_thumbnail( $thumbnail, $cart_item ) {

		if ( empty( $cart_item['personailit_data'] ) ) {
			return $thumbnail;
		}

		$image_id = 0;

		foreach ( $cart_item['personailit_data'] as $element_data ) {
			if ( ! empty( $element_data['image_id'] ) ) {
				$image_id = (int) $element_data['image_id'];
			}
		}

		if ( ! empty( $cart_item['personailit_combination_id'] ) ) {

			$product_id  = ! empty( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : $cart_item['product_id'];
			$combination = PersoNailit_Combinations::get_combination( $product_id, $cart_item['personailit_combination_id'] );

			if ( $combination && ! empty( $combination['image_id'] ) ) {
				$image_id = (int) $combination['image_id'];
			}
		}

		if ( ! $image_id ) {
			return $thumbnail;
		}

		$image = wp_get_attachment_image( $image_id, 'woocommerce_thumbnail' );

		return $image ? $image : $thumbnail;
	}

	/* =========================
	   ORDER META
	========================= */

	/**
	 * Saves the filled-in elements as order item meta.
	 *
	 * @param WC_Order_Item_Product $item          Order item.
	 * @param string                $cart_item_key Cart item key.
	 * @param array                 $values        Cart item data.
	 * @param WC_Order              $order         Order.
	 * @return void
	 */
	public function order_meta( $item, $cart_item_key, $values, $order ) {

		if ( empty( $values['personailit_data'] ) ) {
			return;
		}

		$file_paths = array();

		foreach ( $values['personailit_data'] as $element_data ) {

			$row = $this->format_element_row( $element_data );

			if ( null !== $row ) {
				$item->add_meta_data( $row['key'], $row['value'], true );
			}

			foreach ( $this->extract_file_paths( $element_data['value'] ) as $file_path ) {
				$file_paths[] = $file_path;
			}
		}

		if ( ! empty( $file_paths ) ) {
			$item->add_meta_data(
				'_file_path',
				1 === count( $file_paths ) ? $file_paths[0] : $file_paths,
				false
			);
		}

		// Records on the order which combo was sold (reference, if the
		// store owner set one, otherwise the id itself), and that
		// combo's weight/dimensions.
		//
		// When there's NO combo driving this item, saves the same
		// information (reference/weight/dimensions), but from the value
		// chosen on EACH element (color/box) instead — same combo-vs-
		// element priority rule already used for the price, stock and
		// weight/dimensions elsewhere: never both at the same time.
		if ( ! empty( $values['personailit_combination_id'] ) ) {

			$combo_product_id = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
			$combination       = PersoNailit_Combinations::get_combination( $combo_product_id, $values['personailit_combination_id'] );

			if ( $combination ) {

				$item->add_meta_data(
					__( 'Combination', 'personailit' ),
					'' !== $combination['reference'] ? $combination['reference'] : $combination['id'],
					true
				);

				if ( '' !== $combination['weight'] ) {
					$item->add_meta_data(
						__( 'Combination weight', 'personailit' ),
						$combination['weight'] . ' ' . get_option( 'woocommerce_weight_unit' ),
						true
					);
				}

				$dimensions = array_filter(
					$combination['dimensions'],
					function ( $value ) {
						return '' !== $value;
					}
				);

				if ( ! empty( $dimensions ) ) {

					$unit = get_option( 'woocommerce_dimension_unit' );

					$item->add_meta_data(
						__( 'Combination dimensions', 'personailit' ),
						sprintf(
							/* translators: 1: length, 2: width, 3: height, 4: dimension unit. */
							__( '%1$s × %2$s × %3$s %4$s', 'personailit' ),
							'' !== $combination['dimensions']['length'] ? $combination['dimensions']['length'] : '—',
							'' !== $combination['dimensions']['width'] ? $combination['dimensions']['width'] : '—',
							'' !== $combination['dimensions']['height'] ? $combination['dimensions']['height'] : '—',
							$unit
						),
						true
					);
				}
			}
		} else {

			foreach ( $values['personailit_data'] as $element_data ) {
				$this->add_element_shipping_meta( $item, $element_data );
			}
		}
	}

	/* =========================
	   HELPERS
	========================= */

	/**
	 * Saves an element's chosen value's (color/box) reference/weight/
	 * dimensions as order meta — same spirit as the combo block in
	 * order_meta(), only called when there's NO combo driving this
	 * item. Unlike the combo (which has no "value" of its own, just an
	 * id/reference), the element already has its own meta row with the
	 * chosen value (see format_element_row(), called earlier in
	 * order_meta()) — so here we only add reference/weight/dimensions
	 * when they're actually filled in, as extra information, never
	 * replacing that main row.
	 *
	 * @param WC_Order_Item_Product $item         Order item.
	 * @param array                 $element_data Element data saved on the cart item (see PersoNailit_Cart_Validation::validate_add_to_cart()).
	 * @return void
	 */
	private function add_element_shipping_meta( $item, array $element_data ) {

		$label = $this->get_element_label( isset( $element_data['type'] ) ? $element_data['type'] : '' );

		if ( ! empty( $element_data['reference'] ) ) {
			$item->add_meta_data(
				sprintf(
					/* translators: %s: element label (e.g. "Color Swatches"). */
					__( '%s reference', 'personailit' ),
					$label
				),
				wc_clean( $element_data['reference'] ),
				true
			);
		}

		if ( isset( $element_data['weight'] ) && '' !== $element_data['weight'] ) {
			$item->add_meta_data(
				sprintf(
					/* translators: %s: element label (e.g. "Color Swatches"). */
					__( '%s weight', 'personailit' ),
					$label
				),
				$element_data['weight'] . ' ' . get_option( 'woocommerce_weight_unit' ),
				true
			);
		}

		$dimensions_in = isset( $element_data['dimensions'] ) && is_array( $element_data['dimensions'] )
			? $element_data['dimensions']
			: array();

		$dimensions = array_filter(
			$dimensions_in,
			function ( $value ) {
				return '' !== $value;
			}
		);

		if ( empty( $dimensions ) ) {
			return;
		}

		$unit = get_option( 'woocommerce_dimension_unit' );

		$item->add_meta_data(
			sprintf(
				/* translators: %s: element label (e.g. "Color Swatches"). */
				__( '%s dimensions', 'personailit' ),
				$label
			),
			sprintf(
				/* translators: 1: length, 2: width, 3: height, 4: dimension unit. */
				__( '%1$s × %2$s × %3$s %4$s', 'personailit' ),
				isset( $dimensions_in['length'] ) && '' !== $dimensions_in['length'] ? $dimensions_in['length'] : '—',
				isset( $dimensions_in['width'] ) && '' !== $dimensions_in['width'] ? $dimensions_in['width'] : '—',
				isset( $dimensions_in['height'] ) && '' !== $dimensions_in['height'] ? $dimensions_in['height'] : '—',
				$unit
			),
			true
		);
	}

	/**
	 * Formats an element's value into a {key, value} row to show in the
	 * cart or save as order meta. Returns null when there's nothing to
	 * show (e.g. an optional element left empty).
	 *
	 * @param array $element_data {type, value} saved on the cart item.
	 * @return array|null
	 */
	private function format_element_row( $element_data ) {

		$type  = isset( $element_data['type'] ) ? $element_data['type'] : '';
		$value = isset( $element_data['value'] ) ? $element_data['value'] : null;

		if ( null === $value || '' === $value || array() === $value ) {
			return null;
		}

		$label = $this->get_element_label( $type );

		// Single file: {file, original}.
		if ( is_array( $value ) && isset( $value['original'] ) ) {
			return array(
				'key'   => $label,
				'value' => basename( $value['original'] ),
			);
		}

		// Multiple files: [{file, original}, ...].
		if ( is_array( $value ) && isset( $value[0]['original'] ) ) {
			$names = array();

			foreach ( $value as $file ) {
				$names[] = basename( $file['original'] );
			}

			return array(
				'key'   => $label,
				'value' => implode( ', ', $names ),
			);
		}

		// Simple value (text, number, etc.).
		if ( is_scalar( $value ) ) {
			return array(
				'key'   => $label,
				'value' => wc_clean( $value ),
			);
		}

		return null;
	}

	/**
	 * Extracts an element value's file paths (on disk), so they can be
	 * moved from the temp folder to the final one after checkout (see
	 * PersoNailit_Upload::move_file_to_final()).
	 *
	 * @param mixed $value Value saved by the element.
	 * @return array
	 */
	private function extract_file_paths( $value ) {

		if ( is_array( $value ) && isset( $value['file'] ) ) {
			return array( $value['file'] );
		}

		if ( is_array( $value ) && isset( $value[0]['file'] ) ) {
			$paths = array();

			foreach ( $value as $file ) {
				if ( isset( $file['file'] ) ) {
					$paths[] = $file['file'];
				}
			}

			return $paths;
		}

		return array();
	}

	/**
	 * Returns an element type's readable name (e.g. 'text' -> 'Text').
	 *
	 * @param string $type Element's technical type.
	 * @return string
	 */
	private function get_element_label( $type ) {

		$registry = new PersoNailit_Elements();
		$elements = $registry->get_elements();

		return isset( $elements[ $type ]['label'] ) ? $elements[ $type ]['label'] : ucfirst( $type );
	}
}
