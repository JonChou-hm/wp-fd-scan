<?php
/**
 * Elements manager.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles available PersoNailit elements.
 */
class PersoNailit_Elements {

	/**
	 * Cache of already-discovered elements, so the work isn't repeated.
	 *
	 * @var array|null
	 */
	private static $elements = null;

	/**
	 * Discovers and returns the available element types.
	 *
	 * Walks the includes/elements/ folder, includes each
	 * class-element-*.php file and registers the matching class (see
	 * class_name_from_file()). So adding a new element is just creating
	 * the file in the folder, following the naming convention — nothing
	 * else needs to change.
	 *
	 * Each file discovered by glob() is mapped directly to the class
	 * name its own folder/filename implies — without scanning anything
	 * that isn't one of the plugin's own elements.
	 *
	 * @return array
	 */
	public function get_elements() {

		if ( null !== self::$elements ) {
			return self::$elements;
		}

		self::$elements = array();

		$files = glob( PERSONAILIT_PATH . 'includes/elements/*/class-element-*.php' );

		if ( $files ) {
			foreach ( $files as $file ) {

				require_once $file;

				$class = self::class_name_from_file( $file );

				if ( ! class_exists( $class ) ) {
					continue;
				}

				$implements = class_implements( $class );

				if ( ! $implements || ! in_array( 'PersoNailit_Element_Interface', $implements, true ) ) {
					continue;
				}

				$instance = new $class();

				self::$elements[ $instance->get_type() ] = array(
					'label' => $instance->get_label(),
					'class' => $class,
				);
			}
		}

		/**
		 * Allows registering or removing elements programmatically,
		 * without having to place them in the includes/elements/ folder.
		 *
		 * @param array $elements List of discovered elements.
		 */
		return apply_filters( 'personailit_elements', self::$elements );
	}

	/**
	 * Derives the expected class name from the file path, following the
	 * convention used by every existing element:
	 * includes/elements/{type}/class-element-{type}.php
	 * -> PersoNailit_Element_{Type} (e.g. 'class-element-image.php'
	 * -> 'PersoNailit_Element_Image'; a hyphenated type, e.g.
	 * 'class-element-multi-select.php', gives 'PersoNailit_Element_Multi_Select').
	 *
	 * @param string $file Absolute path of a class-element-*.php file.
	 * @return string
	 */
	private static function class_name_from_file( $file ) {

		$basename = basename( $file, '.php' );
		$slug     = preg_replace( '/^class-element-/', '', $basename );
		$parts    = array_map( 'ucfirst', explode( '-', $slug ) );

		return 'PersoNailit_Element_' . implode( '_', $parts );
	}

	/**
	 * Gets the list of elements configured for a product.
	 *
	 * Single read point for the '_personailit_elements' post meta,
	 * previously duplicated across PersoNailit_Products,
	 * PersoNailit_Frontend and PersoNailit_Cart. Any change to how
	 * elements are stored only needs to happen here.
	 *
	 * @param int $product_id Product ID.
	 * @return array
	 */
	public static function get_product_elements( $product_id ) {

		$elements = get_post_meta( $product_id, '_personailit_elements', true );

		if ( empty( $elements ) || ! is_array( $elements ) ) {
			return array();
		}

		return $elements;
	}

	/**
	 * Get select options for admin.
	 *
	 * @return array
	 */
	public function get_element_options() {

		$options = array();

		foreach ( $this->get_elements() as $key => $element ) {
			$options[ $key ] = $element['label'];
		}

		return $options;
	}

	/**
	 * Get PHP class from element type.
	 *
	 * @param string $type Element type.
	 * @return string|false
	 */
	public function get_element_class( $type ) {

		$elements = $this->get_elements();

		if ( isset( $elements[ $type ]['class'] ) ) {
			return $elements[ $type ]['class'];
		}

		return false;
	}

	/**
	 * Renders the fields for EVERY available element type, one block
	 * per type (the admin JS shows/hides based on the type selected in
	 * the <select>).
	 *
	 * @param PersoNailit_Field_Renderer $renderer Renderer instance.
	 * @param int|string                 $index    Element's index in the form.
	 * @param array                      $values   Values already saved for THIS specific
	 *                                             element. Empty when the element hasn't
	 *                                             been saved yet (a new product's first
	 *                                             automatic element, or the "__INDEX__"
	 *                                             template cloned by "Add Element"'s JS)
	 *                                             — in that case, each type falls back to
	 *                                             ITS OWN defaults configured in "Element
	 *                                             Settings" instead of having no pre-filled
	 *                                             value at all.
	 * @return void
	 */
	public function render_all( $renderer, $index, $values = array() ) {

		foreach ( $this->get_elements() as $type => $element ) {

			echo '<div class="personailit-element-fields" data-element-type="' . esc_attr( $type ) . '">';

			$class = $element['class'];

			if ( class_exists( $class ) ) {
				$instance = new $class();
				$instance->render( $renderer, $index, $this->resolve_render_values( $type, $values ) );
			}

			echo '</div>';
		}
	}

	/**
	 * Values to use when rendering a type's fields: the values already
	 * saved for this element, if they exist; otherwise the global
	 * defaults configured for this type in "Element Settings" (which
	 * already include, in cascade, the element's own factory
	 * get_default_settings() — see
	 * PersoNailit_Settings::get_element_defaults()), with the
	 * 'required' field layered on top coming from Global Settings.
	 *
	 * 'required' is handled separately because, unlike 'allowed_types'
	 * or 'placeholder', it isn't a type-specific setting — EVERY
	 * element defines this field the same way, and it's configured
	 * once in Global Settings ("Required by default"), not in Element
	 * Settings. Resolving this here (instead of each element repeating
	 * the same get_global_setting() read) keeps each element type
	 * knowing only about ITS OWN fields, without duplicating
	 * cross-cutting logic.
	 *
	 * @param string $type   Element type.
	 * @param array  $values Values already saved for the element (may be empty).
	 * @return array
	 */
	private function resolve_render_values( $type, $values ) {

		if ( ! empty( $values ) ) {
			return $values;
		}

		$defaults = PersoNailit_Settings::get_element_defaults( $type );

		$defaults['required'] = PersoNailit_Settings::get_global_setting( 'required_by_default', 'no' );

		return $defaults;
	}
}
