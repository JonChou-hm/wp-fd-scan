<?php
/**
 * Option schema, defaults, sanitizing and field rendering shared by the
 * block, shortcode, widget and settings page.
 *
 * @package CategoryAccordionForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Tpcafw_Options {

	const OPTION = 'tpcafw_defaults';

	/**
	 * Settings that only make sense per accordion (not as global defaults).
	 *
	 * @return string[]
	 */
	public static function instance_only_keys() {
		return array( 'parent', 'include', 'exclude' );
	}

	/**
	 * Labels for the setting groups.
	 *
	 * @return array
	 */
	public static function groups() {
		return array(
			'content'  => __( 'Content', 'category-accordion-for-woocommerce' ),
			'behavior' => __( 'Behavior', 'category-accordion-for-woocommerce' ),
			'style'    => __( 'Style', 'category-accordion-for-woocommerce' ),
		);
	}

	/**
	 * The single source of truth for every accordion setting.
	 *
	 * @return array
	 */
	public static function schema() {
		static $schema = null;
		if ( null !== $schema ) {
			return $schema;
		}

		$schema = array(
			'parent'             => array(
				'type'    => 'parent',
				'group'   => 'content',
				'default' => 0,
				'label'   => __( 'Start from category', 'category-accordion-for-woocommerce' ),
			),
			'include'            => array(
				'type'    => 'text',
				'group'   => 'content',
				'default' => '',
				'label'   => __( 'Only show these category IDs', 'category-accordion-for-woocommerce' ),
				'help'    => __( 'Comma-separated IDs, e.g. 12,15,20. Leave empty to show all.', 'category-accordion-for-woocommerce' ),
			),
			'exclude'            => array(
				'type'    => 'text',
				'group'   => 'content',
				'default' => '',
				'label'   => __( 'Exclude category IDs', 'category-accordion-for-woocommerce' ),
				'help'    => __( 'Comma-separated IDs. Their subcategories are hidden too.', 'category-accordion-for-woocommerce' ),
			),
			'hide_empty'         => array(
				'type'    => 'bool',
				'group'   => 'content',
				'default' => false,
				'label'   => __( 'Hide empty categories', 'category-accordion-for-woocommerce' ),
			),
			'hide_uncategorized' => array(
				'type'    => 'bool',
				'group'   => 'content',
				'default' => false,
				'label'   => __( 'Hide "Uncategorized"', 'category-accordion-for-woocommerce' ),
			),
			'show_count'         => array(
				'type'    => 'bool',
				'group'   => 'content',
				'default' => false,
				'label'   => __( 'Show product counts', 'category-accordion-for-woocommerce' ),
			),
			'show_image'         => array(
				'type'    => 'bool',
				'group'   => 'content',
				'default' => false,
				'label'   => __( 'Show category images', 'category-accordion-for-woocommerce' ),
			),
			'show_view_all'      => array(
				'type'    => 'bool',
				'group'   => 'content',
				'default' => false,
				'label'   => __( 'Add a "View all" link inside each subcategory list', 'category-accordion-for-woocommerce' ),
			),
			'orderby'            => array(
				'type'    => 'select',
				'group'   => 'content',
				'default' => 'menu_order',
				'label'   => __( 'Sort by', 'category-accordion-for-woocommerce' ),
				'options' => array(
					'menu_order' => __( 'Custom order (WooCommerce)', 'category-accordion-for-woocommerce' ),
					'name'       => __( 'Name', 'category-accordion-for-woocommerce' ),
					'slug'       => __( 'Slug', 'category-accordion-for-woocommerce' ),
					'id'         => __( 'ID', 'category-accordion-for-woocommerce' ),
					'count'      => __( 'Product count', 'category-accordion-for-woocommerce' ),
				),
			),
			'order'              => array(
				'type'    => 'select',
				'group'   => 'content',
				'default' => 'ASC',
				'label'   => __( 'Order', 'category-accordion-for-woocommerce' ),
				'options' => array(
					'ASC'  => __( 'Ascending', 'category-accordion-for-woocommerce' ),
					'DESC' => __( 'Descending', 'category-accordion-for-woocommerce' ),
				),
			),
			'max_depth'          => array(
				'type'    => 'number',
				'group'   => 'content',
				'default' => 0,
				'min'     => 0,
				'max'     => 10,
				'step'    => 1,
				'label'   => __( 'Max depth (0 = unlimited)', 'category-accordion-for-woocommerce' ),
			),
			'default_open'       => array(
				'type'    => 'select',
				'group'   => 'behavior',
				'default' => 'current',
				'label'   => __( 'Initially open', 'category-accordion-for-woocommerce' ),
				'options' => array(
					'current' => __( 'Current category and its parents', 'category-accordion-for-woocommerce' ),
					'all'     => __( 'All sections', 'category-accordion-for-woocommerce' ),
					'none'    => __( 'None (all collapsed)', 'category-accordion-for-woocommerce' ),
				),
			),
			'multiple'           => array(
				'type'    => 'bool',
				'group'   => 'behavior',
				'default' => false,
				'label'   => __( 'Allow multiple sections open at once', 'category-accordion-for-woocommerce' ),
			),
			'speed'              => array(
				'type'    => 'number',
				'group'   => 'behavior',
				'default' => 250,
				'min'     => 0,
				'max'     => 2000,
				'step'    => 50,
				'label'   => __( 'Animation speed in ms (0 = instant)', 'category-accordion-for-woocommerce' ),
			),
			'icon'               => array(
				'type'    => 'select',
				'group'   => 'style',
				'default' => 'arrow',
				'label'   => __( 'Toggle icon', 'category-accordion-for-woocommerce' ),
				'options' => array(
					'arrow' => __( 'Arrow', 'category-accordion-for-woocommerce' ),
					'plus'  => __( 'Plus / minus', 'category-accordion-for-woocommerce' ),
				),
			),
			'font_size'          => array(
				'type'    => 'number',
				'group'   => 'style',
				'default' => 16,
				'min'     => 10,
				'max'     => 40,
				'step'    => 1,
				'label'   => __( 'Font size (px)', 'category-accordion-for-woocommerce' ),
			),
			'text_color'         => array(
				'type'    => 'color',
				'group'   => 'style',
				'default' => '#000000',
				'label'   => __( 'Text color', 'category-accordion-for-woocommerce' ),
			),
			'hover_color'        => array(
				'type'    => 'color',
				'group'   => 'style',
				'default' => '#0000ff',
				'label'   => __( 'Hover color', 'category-accordion-for-woocommerce' ),
			),
			'active_color'       => array(
				'type'    => 'color',
				'group'   => 'style',
				'default' => '#0000ff',
				'label'   => __( 'Active / open color', 'category-accordion-for-woocommerce' ),
			),
			'border_color'       => array(
				'type'    => 'color',
				'group'   => 'style',
				'default' => '#dddddd',
				'label'   => __( 'Divider color', 'category-accordion-for-woocommerce' ),
			),
		);

		return $schema;
	}

	/**
	 * Effective defaults: built-in defaults overridden by the global settings page.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array();
		foreach ( self::schema() as $key => $field ) {
			$defaults[ $key ] = $field['default'];
		}

		$stored = get_option( self::OPTION );
		if ( is_array( $stored ) ) {
			foreach ( $stored as $key => $value ) {
				if ( array_key_exists( $key, $defaults ) && ! in_array( $key, self::instance_only_keys(), true ) ) {
					$defaults[ $key ] = $value;
				}
			}
		}

		return $defaults;
	}

	/**
	 * Sanitize a set of settings (widget instance, shortcode atts, block attributes).
	 *
	 * @param mixed $raw     Raw input.
	 * @param bool  $is_form True for submitted forms, where an absent checkbox means "off".
	 * @return array
	 */
	public static function sanitize( $raw, $is_form = false ) {
		$raw      = is_array( $raw ) ? $raw : array();
		$defaults = self::defaults();
		$out      = array();

		foreach ( self::schema() as $key => $field ) {
			$has = array_key_exists( $key, $raw );
			$val = $has ? $raw[ $key ] : $defaults[ $key ];

			switch ( $field['type'] ) {
				case 'bool':
					if ( ! $has && $is_form ) {
						$out[ $key ] = false;
					} else {
						$out[ $key ] = (bool) filter_var( $val, FILTER_VALIDATE_BOOLEAN );
					}
					break;

				case 'select':
					$val         = is_scalar( $val ) ? (string) $val : '';
					$out[ $key ] = isset( $field['options'][ $val ] ) ? $val : $defaults[ $key ];
					break;

				case 'parent':
					$out[ $key ] = absint( $val );
					break;

				case 'number':
					$out[ $key ] = is_numeric( $val )
						? max( $field['min'], min( $field['max'], (int) $val ) )
						: (int) $defaults[ $key ];
					break;

				case 'color':
					$color       = sanitize_hex_color( is_string( $val ) ? $val : '' );
					$out[ $key ] = $color ? $color : $defaults[ $key ];
					break;

				default: // Comma-separated ID lists.
					$ids         = preg_split( '/[\s,]+/', is_scalar( $val ) ? (string) $val : '' );
					$ids         = array_unique( array_filter( array_map( 'absint', (array) $ids ) ) );
					$out[ $key ] = implode( ',', $ids );
					break;
			}
		}

		return $out;
	}

	/**
	 * Sanitize callback for the global settings page.
	 *
	 * @param mixed $raw Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $raw ) {
		$out = self::sanitize( $raw, true );
		foreach ( self::instance_only_keys() as $key ) {
			unset( $out[ $key ] );
		}
		return $out;
	}

	/**
	 * Category choices for the "Start from category" select.
	 *
	 * @return array
	 */
	public static function parent_choices() {
		return array( 0 => __( 'All top-level categories', 'category-accordion-for-woocommerce' ) ) + Tpcafw_Tree::indented_list();
	}

	/**
	 * Echo one form control (used by the widget form and the settings page).
	 *
	 * @param string $key   Setting key.
	 * @param array  $field Schema entry.
	 * @param mixed  $value Current value.
	 * @param string $id    Input id.
	 * @param string $name  Input name.
	 */
	public static function render_field( $key, $field, $value, $id, $name ) {
		echo '<p class="tpcafw-field">';

		switch ( $field['type'] ) {
			case 'bool':
				echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" ' . checked( ! empty( $value ), true, false ) . ' /> ';
				echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
				break;

			case 'select':
			case 'parent':
				$options = ( 'parent' === $field['type'] ) ? self::parent_choices() : $field['options'];
				echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
				echo '<select class="widefat" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
				foreach ( $options as $option_value => $option_label ) {
					echo '<option value="' . esc_attr( $option_value ) . '" ' . selected( (string) $value, (string) $option_value, false ) . '>' . esc_html( $option_label ) . '</option>';
				}
				echo '</select>';
				break;

			case 'number':
				echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
				echo '<input class="widefat" type="number" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" min="' . esc_attr( $field['min'] ) . '" max="' . esc_attr( $field['max'] ) . '" step="' . esc_attr( $field['step'] ) . '" value="' . esc_attr( $value ) . '" />';
				break;

			case 'color':
				echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label><br />';
				echo '<input type="color" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
				break;

			default:
				echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
				echo '<input class="widefat" type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
				break;
		}

		if ( ! empty( $field['help'] ) ) {
			echo '<br /><span class="description">' . esc_html( $field['help'] ) . '</span>';
		}

		echo '</p>';
	}

	/**
	 * Schema + effective defaults in a shape the block editor script can use.
	 *
	 * @return array
	 */
	public static function schema_for_js() {
		$defaults = self::defaults();
		$out      = array();

		foreach ( self::schema() as $key => $field ) {
			$item = array(
				'type'    => $field['type'],
				'label'   => $field['label'],
				'group'   => $field['group'],
				'default' => $defaults[ $key ],
			);
			foreach ( array( 'help', 'min', 'max', 'step' ) as $extra ) {
				if ( isset( $field[ $extra ] ) ) {
					$item[ $extra ] = $field[ $extra ];
				}
			}
			if ( 'select' === $field['type'] || 'parent' === $field['type'] ) {
				$options         = ( 'parent' === $field['type'] ) ? self::parent_choices() : $field['options'];
				$item['options'] = array();
				foreach ( $options as $value => $label ) {
					$item['options'][] = array(
						'value' => (string) $value,
						'label' => $label,
					);
				}
			}
			$out[ $key ] = $item;
		}

		return $out;
	}
}
