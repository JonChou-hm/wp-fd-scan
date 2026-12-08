<?php
/**
 * Shop swatches — what each product card previews.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which elements a product card previews, and the data it needs (each
 * option's own data, the combos, the product page's starting values).
 * Logic only, built on the choice-element contract; the markup lives in
 * PersoNailit_Shop_Swatches_Frontend.
 */
class PersoNailit_Shop_Swatches {

	/**
	 * Global Settings → "Shop Listing Swatches".
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return 'yes' === PersoNailit_Settings::get_global_setting( 'listing_swatches', 'no' );
	}

	/**
	 * Everything a product card needs, or null when there's nothing to preview.
	 *
	 * @param int $product_id Product ID.
	 * @param int $max        Max elements per card ("Max elements" setting).
	 * @return array|null {
	 *     @type array[] $elements     Each: 'element' (the element) and 'options' (see build_options()),
	 *                                 in the product's element order.
	 *     @type array[] $combinations The combos (see get_combinations_payload()); [] without Combinations.
	 *     @type array   $base_values  element_id => option id the product page opens with, for every
	 *                                 combinable element; [] without Combinations.
	 * }
	 */
	public static function get_card_elements( $product_id, $max = 3 ) {

		if ( 'yes' !== get_post_meta( $product_id, '_personailit_enable', true ) ) {
			return null;
		}

		$all_elements = PersoNailit_Elements::get_product_elements( $product_id );
		$chosen       = self::choose_elements( $all_elements, $max );

		if ( empty( $chosen ) ) {
			return null;
		}

		$combinations = PersoNailit_Combinations::is_active_for_product( $product_id )
			? PersoNailit_Combinations::get_product_combinations( $product_id )
			: array();

		$default_combination = $combinations
			? PersoNailit_Combinations::get_combination( $product_id, PersoNailit_Combinations::get_default_combination_id( $product_id ) )
			: null;

		$default_values = $default_combination ? $default_combination['values'] : array();
		$elements       = array();

		foreach ( $chosen as $element ) {

			$options = self::build_options( $element, $combinations, $default_values );

			if ( ! empty( $options ) ) {
				$elements[] = array(
					'element' => $element,
					'options' => $options,
				);
			}
		}

		if ( empty( $elements ) ) {
			return null;
		}

		return array(
			'elements'     => $elements,
			'combinations' => self::get_combinations_payload( $combinations ),
			'base_values'  => $combinations ? self::get_base_values( $all_elements, $default_values ) : array(),
		);
	}

	/**
	 * The choice elements marked "Show in shop listing" (or all of them when
	 * none is marked), in product order, at most $max.
	 *
	 * @param array $elements Product's elements.
	 * @param int   $max      Max elements to return (at least 1).
	 * @return array[] The elements.
	 */
	public static function choose_elements( array $elements, $max = 3 ) {

		$choice = array();
		$marked = array();

		foreach ( $elements as $element ) {

			if ( empty( $element['id'] ) || empty( PersoNailit_Combinations::get_choice_values( $element ) ) ) {
				continue;
			}

			$choice[] = $element;

			if ( isset( $element['settings']['show_in_listing'] ) && 'yes' === $element['settings']['show_in_listing'] ) {
				$marked[] = $element;
			}
		}

		return array_slice( $marked ? $marked : $choice, 0, max( 1, (int) $max ) );
	}

	/**
	 * One element's options with their own data, leaving out those out of
	 * stock (or only in sold-out combos).
	 *
	 * @param array $element                    The previewed element.
	 * @param array $combinations               The product's combos ([] when Combinations aren't active).
	 * @param array $default_combination_values Values of the "Active Combination" ([] when none).
	 * @return array[] Each option: {
	 *     @type string     $id            Option id.
	 *     @type string     $label         Name to show (its own, or the element's fallback).
	 *     @type array      $swatch        How to draw it (see PersoNailit_Element_Choice_Interface).
	 *     @type int        $image_id      Its own image (0 = none).
	 *     @type float|null $price         Its own price, sale applied (null = none).
	 *     @type float|null $regular_price Its own price before sale, when on sale (null otherwise).
	 *     @type bool       $is_default    Selected when the product page opens.
	 * }
	 */
	public static function build_options( array $element, array $combinations = array(), array $default_combination_values = array() ) {

		// Same rule as PersoNailit_Combinations::get_default_value_for_element().
		$combo_default = ( $combinations && isset( $default_combination_values[ $element['id'] ] ) )
			? (string) $default_combination_values[ $element['id'] ]
			: null;

		$options = array();

		foreach ( PersoNailit_Combinations::get_choice_values( $element ) as $value ) {

			if ( 'outofstock' === $value['stock_status'] ) {
				continue;
			}

			if ( $combinations && ! self::is_available_in_combinations( $element['id'], $value['id'], $combinations ) ) {
				continue;
			}

			$effective = PersoNailit_Combinations::get_effective_price( $value['price'], $value['sale_price'] );

			$options[] = array(
				'id'            => $value['id'],
				'label'         => '' !== $value['label'] ? $value['label'] : $value['fallback_label'],
				'swatch'        => $value['swatch'],
				'image_id'      => (int) $value['image_id'],
				'price'         => $effective,
				'regular_price' => ( null !== $effective && $effective < (float) $value['price'] ) ? (float) $value['price'] : null,
				'is_default'    => null !== $combo_default ? $value['id'] === $combo_default : ! empty( $value['is_default'] ),
			);
		}

		return $options;
	}

	/**
	 * The product's combos in stock, as the card needs them.
	 *
	 * @param array $combinations The product's combos.
	 * @return array[] Each: 'values' (element_id => option id), 'image_id',
	 *                 'price' (effective, or null) and 'regular_price' (when on sale, or null).
	 */
	public static function get_combinations_payload( array $combinations ) {

		$payload = array();

		foreach ( $combinations as $combination ) {

			if ( 'outofstock' === $combination['stock_status'] ) {
				continue;
			}

			$effective = PersoNailit_Combinations::get_effective_price( $combination['price'], $combination['sale_price'] );

			$payload[] = array(
				'values'        => $combination['values'],
				'image_id'      => (int) $combination['image_id'],
				'price'         => $effective,
				'regular_price' => ( null !== $effective && $effective < (float) $combination['price'] ) ? (float) $combination['price'] : null,
			);
		}

		return $payload;
	}

	/**
	 * The value each combinable element starts with on the product page.
	 *
	 * @param array $elements                   Product's elements.
	 * @param array $default_combination_values Values of the "Active Combination".
	 * @return array Map element_id => option id.
	 */
	public static function get_base_values( array $elements, array $default_combination_values = array() ) {

		if ( ! empty( $default_combination_values ) ) {
			return $default_combination_values;
		}

		$values = array();

		foreach ( PersoNailit_Combinations::get_combinable_elements( $elements ) as $element ) {

			$first_in_stock = null;

			foreach ( PersoNailit_Combinations::get_choice_values( $element ) as $value ) {

				if ( 'outofstock' === $value['stock_status'] ) {
					continue;
				}

				if ( ! empty( $value['is_default'] ) ) {
					$values[ $element['id'] ] = $value['id'];
					continue 2;
				}

				if ( null === $first_in_stock ) {
					$first_in_stock = $value['id'];
				}
			}

			if ( null !== $first_in_stock ) {
				$values[ $element['id'] ] = $first_in_stock;
			}
		}

		return $values;
	}

	/**
	 * Whether an option is in a combo in stock (or in no combo at all).
	 *
	 * @param string $element_id   Element id.
	 * @param string $value_id     Option id.
	 * @param array  $combinations The product's combos.
	 * @return bool
	 */
	private static function is_available_in_combinations( $element_id, $value_id, array $combinations ) {

		$found_any = false;

		foreach ( $combinations as $combination ) {

			if ( ! isset( $combination['values'][ $element_id ] ) || $combination['values'][ $element_id ] !== $value_id ) {
				continue;
			}

			if ( 'outofstock' !== $combination['stock_status'] ) {
				return true;
			}

			$found_any = true;
		}

		return ! $found_any;
	}
}
