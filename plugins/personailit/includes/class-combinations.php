<?php
/**
 * Combinations data model.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single read/write point for a product's combinations data ('box'/'color'
 * elements combined with each other, each with its own price, image,
 * stock, weight and dimensions). Doesn't render anything (that's left to
 * the admin UI and the frontend) — it only defines and protects the data
 * format.
 *
 * Stored in 3 post meta fields:
 * - _personailit_combinations_enabled ('yes'/'no')
 * - _personailit_default_combination  (id of the pre-selected combo)
 * - _personailit_combinations         (array of combos, see get_product_combinations())
 */
class PersoNailit_Combinations {

	/**
	 * Cache of the registered choice elements: type => instance (or null
	 * for a type that isn't a choice element). Filled lazily by
	 * get_choice_element() for the real registry only — see there.
	 *
	 * @var array<string,PersoNailit_Element_Choice_Interface|null>
	 */
	private static $choice_elements = array();

	/**
	 * Valid stock states for a combo.
	 *
	 * @var string[]
	 */
	const STOCK_STATUSES = array( 'instock', 'outofstock', 'onbackorder' );

	/**
	 * Whether the Combinations tab is active for this product.
	 *
	 * Independent of whether combos have actually been generated: lets
	 * the store owner temporarily disable it without losing the work
	 * already done (see is_active_for_product() for the full
	 * condition).
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public static function is_enabled( $product_id ) {

		return 'yes' === get_post_meta( $product_id, '_personailit_combinations_enabled', true );
	}

	/**
	 * Saves whether the Combinations tab is active for this product.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $enabled    'yes' or 'no'.
	 * @return void
	 */
	public static function set_enabled( $product_id, $enabled ) {

		update_post_meta(
			$product_id,
			'_personailit_combinations_enabled',
			'yes' === $enabled ? 'yes' : 'no'
		);
	}

	/**
	 * The registered element of $type, when it is a CHOICE element
	 * (implements PersoNailit_Element_Choice_Interface) — null for input
	 * elements (text, image upload...) and for unknown types.
	 *
	 * This is the only way core code finds out what a type can do: no
	 * element type is ever named here, so a new choice element works with
	 * Combinations (and everything else built on choices) just by being
	 * dropped in its own folder.
	 *
	 * @param string                    $type     Element type.
	 * @param PersoNailit_Elements|null $registry Element registry (injectable for tests; the real one by default).
	 * @return PersoNailit_Element_Choice_Interface|null
	 */
	public static function get_choice_element( $type, $registry = null ) {

		$type = (string) $type;

		if ( '' === $type ) {
			return null;
		}

		$use_cache = null === $registry;

		if ( $use_cache && array_key_exists( $type, self::$choice_elements ) ) {
			return self::$choice_elements[ $type ];
		}

		$registry = $registry ? $registry : new PersoNailit_Elements();
		$elements = $registry->get_elements();
		$instance = null;

		if ( isset( $elements[ $type ]['class'] ) && class_exists( $elements[ $type ]['class'] ) ) {

			$candidate = new $elements[ $type ]['class']();

			if ( $candidate instanceof PersoNailit_Element_Choice_Interface ) {
				$instance = $candidate;
			}
		}

		if ( $use_cache ) {
			self::$choice_elements[ $type ] = $instance;
		}

		return $instance;
	}

	/**
	 * Every registered element type that can take part in a combination
	 * (i.e. every choice element), in registry order.
	 *
	 * @param PersoNailit_Elements|null $registry Element registry (injectable for tests).
	 * @return string[]
	 */
	public static function get_combinable_types( $registry = null ) {

		$types    = array();
		$elements = ( $registry ? $registry : new PersoNailit_Elements() )->get_elements();

		foreach ( array_keys( $elements ) as $type ) {
			if ( self::get_choice_element( $type, $registry ) ) {
				$types[] = $type;
			}
		}

		return $types;
	}

	/**
	 * Whether elements of $type can take part in a combination.
	 *
	 * @param string $type Element type.
	 * @return bool
	 */
	public static function is_combinable_type( $type ) {

		return null !== self::get_choice_element( $type );
	}

	/**
	 * True if the element list has 2 or more combinable (choice)
	 * elements. Used in the product admin (Step 2) to decide
	 * whether the "Elements"/"Combinations" toggle button should
	 * appear — same condition PersoNailit_Frontend::has_combinable_elements()
	 * applies on the frontend, see note on the constant above.
	 *
	 * @param array $elements Product's element list (same format as
	 *                        PersoNailit_Elements::get_product_elements()).
	 * @return bool
	 */
	public static function has_enough_combinable_elements( array $elements ) {

		$count = 0;

		foreach ( $elements as $element ) {

			if ( ! empty( $element['type'] ) && self::is_combinable_type( $element['type'] ) ) {
				++$count;
			}
		}

		return $count >= 2;
	}

	/**
	 * Whether Combinations is effectively active: tab turned on,
	 * product with 2+ combinable elements, and at least one combo
	 * already generated.
	 *
	 * Single point to check for anyone who needs to know "should
	 * box/color's individual prices and images be disabled right now?"
	 * (admin, Step 8) or "should the frontend try to resolve the price
	 * by combination?" (Step 9/10) — instead of each place repeating
	 * the same three conditions.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public static function is_active_for_product( $product_id ) {

		if ( self::is_variable_product( $product_id ) ) {
			return false;
		}

		if ( ! self::is_enabled( $product_id ) ) {
			return false;
		}

		return ! empty( self::get_product_combinations( $product_id ) );
	}

	/**
	 * Combinations are intentionally not supported on variable
	 * products: WooCommerce's own variations already provide per-
	 * combination price/stock/image, so having two systems (native
	 * variations and PersoNailit combos) both try to control the same
	 * thing on the same product would be ambiguous, with no clean rule
	 * for which one should win. Resolves to the PARENT product's type
	 * even when given a variation id, since combos are always stored
	 * on the parent post — a bare product/variation type check on the
	 * id as given would silently miss variations.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return bool
	 */
	private static function is_variable_product( $product_id ) {

		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			return false;
		}

		if ( $product->is_type( 'variation' ) ) {
			$product = wc_get_product( $product->get_parent_id() );

			if ( ! $product ) {
				return false;
			}
		}

		return $product->is_type( 'variable' );
	}

	/**
	 * Gets the list of combinations configured for a product, already
	 * sanitized and with every field filled in (even if empty), so
	 * consumers never have to do cascading isset() checks.
	 *
	 * @param int $product_id Product ID.
	 * @return array List of combos, in 'order'.
	 */
	public static function get_product_combinations( $product_id ) {

		$combinations = get_post_meta( $product_id, '_personailit_combinations', true );

		if ( empty( $combinations ) || ! is_array( $combinations ) ) {
			return array();
		}

		$combinations = array_map( array( __CLASS__, 'sanitize_combination' ), $combinations );

		usort(
			$combinations,
			function ( $a, $b ) {
				return $a['order'] <=> $b['order'];
			}
		);

		return $combinations;
	}

	/**
	 * Finds a specific combo by its id.
	 *
	 * @param int    $product_id     Product ID.
	 * @param string $combination_id Combo id.
	 * @return array|null
	 */
	public static function get_combination( $product_id, $combination_id ) {

		foreach ( self::get_product_combinations( $product_id ) as $combination ) {
			if ( $combination['id'] === $combination_id ) {
				return $combination;
			}
		}

		return null;
	}

	/**
	 * Step 11: finds the combo whose `values` EXACTLY matches the map
	 * of values chosen by the customer (element_id => value_id),
	 * already validated on the server by each combinable element
	 * (box/color) in PersoNailit_Cart_Validation::validate_add_to_cart().
	 *
	 * Deliberately mirrors the same matching rule
	 * assets/js/pricing.js uses in findCombinationBySelection() (same
	 * number of keys AND the same value in each) — so the server never
	 * approves an add to cart for a combo different from the one the
	 * customer saw (price/image/stock) on screen. A partial match
	 * deliberately returns null, just like in the JS.
	 *
	 * @param int   $product_id      Product ID.
	 * @param array $selected_values Map element_id => value_id, only
	 *                                with the combinable elements chosen.
	 * @return array|null
	 */
	public static function find_combination_by_values( $product_id, array $selected_values ) {

		if ( empty( $selected_values ) ) {
			return null;
		}

		foreach ( self::get_product_combinations( $product_id ) as $combination ) {

			$combo_values = $combination['values'];

			if ( count( $combo_values ) !== count( $selected_values ) ) {
				continue;
			}

			$matches = true;

			foreach ( $combo_values as $element_id => $value_id ) {
				if ( ! isset( $selected_values[ $element_id ] ) || $selected_values[ $element_id ] !== $value_id ) {
					$matches = false;
					break;
				}
			}

			if ( $matches ) {
				return $combination;
			}
		}

		return null;
	}

	/**
	 * Step 11: a combo's final price — the same calculation (valid
	 * sale_price lower than price, otherwise price) that
	 * getCombinationEffectivePrice() already does in
	 * assets/js/pricing.js, but on the server side, so
	 * PersoNailit_Cart_Pricing::apply_elements_price() never has to
	 * trust the value the JS showed the customer.
	 *
	 * @param array $combination Combo (see sanitize_combination()).
	 * @return float|null Null if the combo doesn't have a price set yet.
	 */
	public static function get_combination_effective_price( array $combination ) {
		return self::get_effective_price( $combination['price'], $combination['sale_price'] );
	}

	/**
	 * Step 1 (sale price for color/box): same calculation as
	 * get_combination_effective_price(), generalized to accept
	 * price/sale_price directly instead of a whole combo — also used
	 * by PersoNailit_Element_Color::validate_submission() and
	 * PersoNailit_Element_Box::validate_submission(), so each
	 * color/box's price_override now respects its own sale price,
	 * exactly as already happened with the combo.
	 *
	 * @param string|float $price      Base price ('' = not set).
	 * @param string|float $sale_price Sale price ('' = not set).
	 * @return float|null Null when $price is not set.
	 */
	public static function get_effective_price( $price, $sale_price ) {

		if ( '' === $price || null === $price ) {
			return null;
		}

		$price = (float) $price;

		if ( '' !== $sale_price && null !== $sale_price && (float) $sale_price < $price ) {
			return (float) $sale_price;
		}

		return $price;
	}

	/**
	 * Step 10: pre-selected value for ONE combinable element when the
	 * product page loads — the value defined in the product's default
	 * active combo (get_default_combination_id()), if Combinations is
	 * active and that combo has a value for this specific element;
	 * $fallback in any other case (product without active
	 * Combinations, no default combo set, or a default combo that
	 * doesn't include this element — e.g. it was added after the combo
	 * was generated).
	 *
	 * Single point to check for
	 * PersoNailit_Element_Color/Box::render_frontend(), instead of
	 * each one repeating the same is_active_for_product() +
	 * get_default_combination_id() + get_combination() lookup.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $element_id Stable id of the combinable element.
	 * @param string $fallback   Value to return when there's no applicable active combo (the element's own default_color/default_box, see Step 5).
	 * @return string
	 */
	public static function get_default_value_for_element( $product_id, $element_id, $fallback ) {

		if ( ! self::is_active_for_product( $product_id ) ) {
			return $fallback;
		}

		$default_combination_id = self::get_default_combination_id( $product_id );

		if ( '' === $default_combination_id ) {
			return $fallback;
		}

		$combination = self::get_combination( $product_id, $default_combination_id );

		if ( ! $combination || ! isset( $combination['values'][ $element_id ] ) ) {
			return $fallback;
		}

		return $combination['values'][ $element_id ];
	}

	/**
	 * Id of the combo marked as "active by default" (pre-selected when
	 * the product page opens). Returns '' if none is set — in that
	 * case the consumer should keep the current behavior (each
	 * element's first value).
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public static function get_default_combination_id( $product_id ) {

		$id = get_post_meta( $product_id, '_personailit_default_combination', true );

		return is_string( $id ) ? $id : '';
	}

	/**
	 * Saves the id of the default active combo.
	 *
	 * @param int    $product_id     Product ID.
	 * @param string $combination_id Combo id (empty for "none").
	 * @return void
	 */
	public static function set_default_combination_id( $product_id, $combination_id ) {

		update_post_meta(
			$product_id,
			'_personailit_default_combination',
			sanitize_text_field( $combination_id )
		);
	}

	/**
	 * Saves a product's full, already-sanitized combination list.
	 * Always replaces the whole array — the caller is responsible for
	 * reading the current state first if it needs to partially
	 * preserve it (e.g. auto-generating, Step 5).
	 *
	 * @param int   $product_id   Product ID.
	 * @param array $combinations List of combos.
	 * @return void
	 */
	public static function save_product_combinations( $product_id, array $combinations ) {

		if ( empty( $combinations ) ) {
			delete_post_meta( $product_id, '_personailit_combinations' );
			return;
		}

		$combinations = array_map( array( __CLASS__, 'sanitize_combination' ), $combinations );

		update_post_meta( $product_id, '_personailit_combinations', $combinations );
	}

	/**
	 * Generates a new combo id, stable and unique enough within a
	 * product (doesn't need to be globally unique).
	 *
	 * @return string
	 */
	public static function generate_combination_id() {

		return 'combo_' . substr( wp_generate_password( 12, false, false ), 0, 8 );
	}

	/**
	 * Sanitizes a combo, filling in any missing field with its
	 * default. Never trusts the structure it receives (whether it
	 * comes from the admin's POST or from old data saved before a new
	 * field was added to this class).
	 *
	 * @param mixed $combination Combo to sanitize.
	 * @return array
	 */
	public static function sanitize_combination( $combination ) {

		if ( ! is_array( $combination ) ) {
			$combination = array();
		}

		$values = array();

		if ( ! empty( $combination['values'] ) && is_array( $combination['values'] ) ) {
			foreach ( $combination['values'] as $element_id => $value_id ) {
				$values[ sanitize_text_field( $element_id ) ] = sanitize_text_field( $value_id );
			}
		}

		$dimensions_in = ! empty( $combination['dimensions'] ) && is_array( $combination['dimensions'] )
			? $combination['dimensions']
			: array();

		$stock_status = isset( $combination['stock_status'] ) ? $combination['stock_status'] : 'instock';

		if ( ! in_array( $stock_status, self::STOCK_STATUSES, true ) ) {
			$stock_status = 'instock';
		}

		return array(
			'id'           => ! empty( $combination['id'] ) ? sanitize_text_field( $combination['id'] ) : self::generate_combination_id(),
			'values'       => $values,
			'order'        => isset( $combination['order'] ) ? (int) $combination['order'] : 0,
			'reference'    => isset( $combination['reference'] ) ? sanitize_text_field( $combination['reference'] ) : '',
			'image_id'     => isset( $combination['image_id'] ) ? absint( $combination['image_id'] ) : 0,
			'price'        => isset( $combination['price'] ) ? self::sanitize_decimal( $combination['price'] ) : '',
			'sale_price'   => isset( $combination['sale_price'] ) ? self::sanitize_decimal( $combination['sale_price'] ) : '',
			'stock_status' => $stock_status,
			'weight'       => isset( $combination['weight'] ) ? self::sanitize_decimal( $combination['weight'] ) : '',
			'dimensions'   => array(
				'length' => isset( $dimensions_in['length'] ) ? self::sanitize_decimal( $dimensions_in['length'] ) : '',
				'width'  => isset( $dimensions_in['width'] ) ? self::sanitize_decimal( $dimensions_in['width'] ) : '',
				'height' => isset( $dimensions_in['height'] ) ? self::sanitize_decimal( $dimensions_in['height'] ) : '',
			),
		);
	}

	/**
	 * Sanitizes a decimal value (price, weight, dimension), keeping it
	 * as a string ('' when empty) — same convention WooCommerce uses
	 * on its own price fields, so the values stay compatible if they
	 * ever get written to the native fields.
	 *
	 * @param mixed $value Value to sanitize.
	 * @return string
	 */
	private static function sanitize_decimal( $value ) {

		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		return (string) wc_format_decimal( $value );
	}

	/**
	 * Filters only the combinable elements (same type criteria used by
	 * has_enough_combinable_elements()), in the order they appear on
	 * the product.
	 *
	 * @param array $elements All of the product's elements (format
	 *                        from PersoNailit_Elements::get_product_elements()).
	 * @return array
	 */
	public static function get_combinable_elements( array $elements ) {

		$combinable = array();

		foreach ( $elements as $element ) {

			if ( ! empty( $element['type'] ) && self::is_combinable_type( $element['type'] ) ) {
				$combinable[] = $element;
			}
		}

		return $combinable;
	}

	/**
	 * Every option of ONE choice element, in the normalized format of
	 * PersoNailit_Element_Choice_Interface::get_choice_values() — the
	 * element itself decides how its options are stored; this just asks
	 * it. Empty for input elements (or a choice element with no options).
	 *
	 * @param array $element Element (format from PersoNailit_Elements::get_product_elements()).
	 * @return array[]
	 */
	public static function get_choice_values( array $element ) {

		$choice = self::get_choice_element( isset( $element['type'] ) ? $element['type'] : '' );

		if ( ! $choice ) {
			return array();
		}

		$settings = isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();

		return $choice->get_choice_values( $settings );
	}

	/**
	 * ONE option of a choice element, by its id, plus its 'position' (0,
	 * 1, 2...) among the element's options. Null when the element isn't a
	 * choice element or the option no longer exists.
	 *
	 * @param array  $element  Element (format from PersoNailit_Elements::get_product_elements()).
	 * @param string $value_id Option id.
	 * @return array|null
	 */
	public static function get_choice_value( array $element, $value_id ) {

		foreach ( self::get_choice_values( $element ) as $position => $value ) {
			if ( $value['id'] === $value_id ) {
				return $value + array( 'position' => $position );
			}
		}

		return null;
	}

	/**
	 * The list of values (id + label) of ONE combinable element, in
	 * order — the short form of get_choice_values() used to build combos.
	 *
	 * @param array $element Element (format from PersoNailit_Elements::get_product_elements()).
	 * @return array List of array( 'id' => ..., 'label' => ... ).
	 */
	public static function get_element_values( array $element ) {

		$values = array();

		foreach ( self::get_choice_values( $element ) as $value ) {
			$values[] = array(
				'id'    => $value['id'],
				'label' => $value['label'],
			);
		}

		return $values;
	}

	/**
	 * Cartesian product of each combinable element's values: a list of
	 * maps element_id => value_id, one per possible combination.
	 * Combinable elements with no configured value are simply ignored
	 * (they don't cause the list to end up empty on their account) —
	 * only elements that already have at least one option count toward
	 * the result.
	 *
	 * @param array $elements All of the product's elements.
	 * @return array List of maps element_id => value_id.
	 */
	public static function build_value_combinations( array $elements ) {

		$axes = array();

		foreach ( self::get_combinable_elements( $elements ) as $element ) {

			$values = self::get_element_values( $element );

			if ( empty( $values ) ) {
				continue;
			}

			$axes[ $element['id'] ] = wp_list_pluck( $values, 'id' );
		}

		if ( empty( $axes ) ) {
			return array();
		}

		$combinations = array( array() );

		foreach ( $axes as $element_id => $value_ids ) {

			$next = array();

			foreach ( $combinations as $partial ) {
				foreach ( $value_ids as $value_id ) {
					$next[] = $partial + array( $element_id => $value_id );
				}
			}

			$combinations = $next;
		}

		return $combinations;
	}

	/**
	 * Stable signature of a values map (element_id => value_id), to
	 * compare two combos by their CONTENT instead of their id — key
	 * order doesn't matter (values is always a map, not a positional
	 * list).
	 *
	 * @param array $values Map element_id => value_id.
	 * @return string
	 */
	private static function get_values_signature( array $values ) {

		ksort( $values );

		return wp_json_encode( $values );
	}

	/**
	 * Keeps only the combos that still make sense for the given element
	 * list (pure — no reads or writes, so it can be unit-tested).
	 *
	 * A combo is kept only when EVERY element_id => value_id pair in its
	 * 'values' still points at an existing combinable element and at a
	 * value (color/box) that element still has. So:
	 * - fewer than 2 combinable elements left → nothing is kept (the
	 *   Combinations tab isn't even offered any more, see
	 *   has_enough_combinable_elements());
	 * - an element removed (or switched to a non-combinable type) → every
	 *   combo that used it goes;
	 * - a single color/box removed from an element → only the combos
	 *   that used that color/box go.
	 *
	 * Combos that are merely missing an element added later are kept:
	 * they still reference valid data, and deleting them would throw away
	 * prices/images the store owner already filled in.
	 *
	 * @param array $combinations List of combos (format from get_product_combinations()).
	 * @param array $elements     Product's current elements.
	 * @return array The combos that are still valid, in the same order.
	 */
	public static function filter_valid_combinations( array $combinations, array $elements ) {

		if ( ! self::has_enough_combinable_elements( $elements ) ) {
			return array();
		}

		$valid_values = array();

		foreach ( self::get_combinable_elements( $elements ) as $element ) {

			if ( empty( $element['id'] ) ) {
				continue;
			}

			$valid_values[ $element['id'] ] = array_fill_keys(
				wp_list_pluck( self::get_element_values( $element ), 'id' ),
				true
			);
		}

		$kept = array();

		foreach ( $combinations as $combination ) {

			$values = isset( $combination['values'] ) && is_array( $combination['values'] ) ? $combination['values'] : array();

			if ( empty( $values ) ) {
				continue;
			}

			foreach ( $values as $element_id => $value_id ) {
				if ( ! isset( $valid_values[ $element_id ][ $value_id ] ) ) {
					continue 2;
				}
			}

			$kept[] = $combination;
		}

		return $kept;
	}

	/**
	 * Safeguard run on every product save: deletes the combos left
	 * orphaned by changes on the Elements tab (see
	 * filter_valid_combinations() for exactly which ones). Without it,
	 * removing a color/box element hid the Combinations tab but the
	 * combos stayed in post meta, invisible and impossible to delete
	 * through the UI.
	 *
	 * When no combo is left, the "Combinations enabled" flag and the
	 * default combo are cleared too (same cleanup already done for
	 * variable products in PersoNailit_Products::save_product_data()).
	 * When some are left but the default combo was one of the deleted
	 * ones, only the default is cleared.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $elements   Product's current (just saved) elements.
	 * @return int Number of combos deleted.
	 */
	public static function prune_orphan_combinations( $product_id, array $elements ) {

		$combinations = self::get_product_combinations( $product_id );
		$kept         = self::filter_valid_combinations( $combinations, $elements );
		$removed      = count( $combinations ) - count( $kept );

		if ( empty( $kept ) ) {

			delete_post_meta( $product_id, '_personailit_combinations' );
			delete_post_meta( $product_id, '_personailit_combinations_enabled' );
			delete_post_meta( $product_id, '_personailit_default_combination' );

			return $removed;
		}

		if ( 0 === $removed ) {
			return 0;
		}

		self::save_product_combinations( $product_id, $kept );

		$default_id = self::get_default_combination_id( $product_id );

		if ( '' !== $default_id && ! in_array( $default_id, wp_list_pluck( $kept, 'id' ), true ) ) {
			self::set_default_combination_id( $product_id, '' );
		}

		return $removed;
	}

	/**
	 * Generates the missing combinations for a product ("Generate
	 * Combinations" button, Step 5): calculates the cartesian product
	 * of each combinable element's CURRENTLY SAVED values and adds a
	 * new combo for each combination that doesn't already exist. Never
	 * touches existing combos (price, image, stock, reference —
	 * anything already edited stays untouched) and never removes a
	 * combo whose values no longer correspond to any possible
	 * combination (e.g. a value was deleted from the element in the
	 * meantime) — those are cleaned up when the product is saved, see
	 * prune_orphan_combinations().
	 *
	 * @param int   $product_id Product ID.
	 * @param array $elements   Product's current elements.
	 * @return array Full list of combos after generating (same format
	 *               as get_product_combinations()).
	 */
	public static function generate_missing_combinations( $product_id, array $elements ) {

		$combinations = self::get_product_combinations( $product_id );

		$known_signatures = array();
		$next_order        = 0;

		foreach ( $combinations as $combination ) {
			$known_signatures[ self::get_values_signature( $combination['values'] ) ] = true;
			$next_order = max( $next_order, $combination['order'] + 1 );
		}

		foreach ( self::build_value_combinations( $elements ) as $values ) {

			$signature = self::get_values_signature( $values );

			if ( isset( $known_signatures[ $signature ] ) ) {
				continue;
			}

			$combinations[] = self::sanitize_combination(
				array(
					'values' => $values,
					'order'  => $next_order,
				)
			);

			$known_signatures[ $signature ] = true;
			++$next_order;
		}

		self::save_product_combinations( $product_id, $combinations );

		return self::get_product_combinations( $product_id );
	}
}