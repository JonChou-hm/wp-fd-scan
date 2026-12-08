<?php
/**
 * Helpers for building deal field schemas (depends_on, help rows).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field schema helpers.
 */
class WPEXT_Dealpulse_Deal_Fields_Helper {

	/**
	 * Show / Hide button group.
	 *
	 * @param string               $id      Field id.
	 * @param string               $label   Label.
	 * @param string               $default show|hide.
	 * @param array<string, mixed> $extra   Extra keys.
	 * @return array<string, mixed>
	 */
	public static function show_hide( $id, $label, $default = 'show', $extra = array() ) {
		return array_merge(
			array(
				'id'      => $id,
				'type'    => 'show_hide',
				'label'   => $label,
				'default' => $default,
			),
			$extra
		);
	}

	/**
	 * Yes / No radio.
	 *
	 * @param string               $id      Field id.
	 * @param string               $label   Label.
	 * @param string               $default yes|no.
	 * @param array<string, mixed> $extra   Extra.
	 * @return array<string, mixed>
	 */
	public static function yes_no( $id, $label, $default = 'no', $extra = array() ) {
		return array_merge(
			array(
				'id'      => $id,
				'type'    => 'yes_no',
				'label'   => $label,
				'default' => $default,
			),
			$extra
		);
	}

	/**
	 * Enable checkbox (stores yes|no).
	 *
	 * @param string               $id      Field id.
	 * @param string               $label   Label.
	 * @param string               $default yes|no.
	 * @param array<string, mixed> $extra   Extra.
	 * @return array<string, mixed>
	 */
	public static function enable( $id, $label, $default = 'no', $extra = array() ) {
		return array_merge(
			array(
				'id'      => $id,
				'type'    => 'enable',
				'label'   => $label,
				'default' => $default,
			),
			$extra
		);
	}

	/**
	 * Help / docs row (no stored value).
	 *
	 * @param string $text Help text.
	 * @param string $url  Optional URL.
	 * @return array<string, mixed>
	 */
	public static function help( $text, $url = '' ) {
		return array(
			'id'          => 'help_' . wp_generate_password( 6, false, false ),
			'type'        => 'help',
			'label'       => '',
			'description' => $text,
			'help_url'    => $url,
			'store'       => false,
		);
	}

	/**
	 * Depends on field = show.
	 *
	 * @param string $field_id Visibility field id.
	 * @return array<string, mixed>
	 */
	public static function dep_show( $field_id ) {
		return array(
			'field' => $field_id,
			'value' => 'show',
		);
	}

	/**
	 * Depends on yes_no = yes.
	 *
	 * @param string $field_id Field id.
	 * @return array<string, mixed>
	 */
	public static function dep_yes( $field_id ) {
		return array(
			'field' => $field_id,
			'value' => 'yes',
		);
	}

	/**
	 * Depends on toggle/checkbox true.
	 *
	 * @param string $field_id Field id.
	 * @return array<string, mixed>
	 */
	public static function dep_enabled( $field_id ) {
		return array(
			'field' => $field_id,
			'value' => true,
		);
	}

	/**
	 * Depends on toggle/checkbox false (e.g. timer enabled when "disable" is off).
	 *
	 * @param string $field_id Field id.
	 * @return array<string, mixed>
	 */
	public static function dep_not_enabled( $field_id ) {
		return array(
			'field'    => $field_id,
			'operator' => '!=',
			'value'    => true,
		);
	}

	/**
	 * Grid column width for multi-field rows (1 = full, 2 = half, 3 = third, etc.).
	 *
	 * @param int|string           $col   Column count (1–6) or string "col-2".
	 * @param array<string, mixed> $field Field.
	 * @return array<string, mixed>
	 */
	public static function col( $col, $field ) {
		$field['col'] = $col;
		return $field;
	}

	/**
	 * Group fields on one table row (label from first field in group).
	 *
	 * @param string               $row_id Row group id.
	 * @param array<string, mixed> $field  Field.
	 * @return array<string, mixed>
	 */
	public static function row( $row_id, $field ) {
		$field['row'] = sanitize_key( (string) $row_id );
		return $field;
	}

	/**
	 * Extra CSS class(es) on the field column wrapper.
	 *
	 * @param string               $class CSS class string.
	 * @param array<string, mixed> $field Field.
	 * @return array<string, mixed>
	 */
	public static function css_class( $class, $field ) {
		$class = trim( (string) $class );
		if ( '' === $class ) {
			return $field;
		}
		if ( ! empty( $field['class'] ) ) {
			$field['class'] .= ' ' . $class;
		} else {
			$field['class'] = $class;
		}
		return $field;
	}

	/**
	 * Generic field (any type) with optional default.
	 *
	 * @param string               $id      Field id.
	 * @param string               $type    Field type (yes_no, radio, text, …).
	 * @param string               $label   Label.
	 * @param mixed                $default Default value.
	 * @param array<string, mixed> $extra   Extra keys (depends_on, description, options, …).
	 * @return array<string, mixed>
	 */
	public static function field( $id, $type, $label, $default = '', $extra = array() ) {
		return array_merge(
			array(
				'id'      => $id,
				'type'    => $type,
				'label'   => $label,
				'default' => $default,
			),
			$extra
		);
	}

	/**
	 * Date picker field (HTML5 date — YYYY-MM-DD).
	 *
	 * @param string               $id    Field id.
	 * @param string               $label Label.
	 * @param array<string, mixed> $extra Extra keys (min, max, depends_on, …).
	 * @return array<string, mixed>
	 */
	public static function date( $id, $label, $extra = array() ) {
		return array_merge(
			array(
				'id'    => $id,
				'type'  => 'date',
				'label' => $label,
			),
			$extra
		);
	}

	/**
	 * Time picker field (HTML5 time — HH:MM).
	 *
	 * @param string               $id    Field id.
	 * @param string               $label Label.
	 * @param array<string, mixed> $extra Extra keys (min, max, step, …).
	 * @return array<string, mixed>
	 */
	public static function time( $id, $label, $extra = array() ) {
		return array_merge(
			array(
				'id'    => $id,
				'type'  => 'time',
				'label' => $label,
			),
			$extra
		);
	}

	/**
	 * Enable Dynamic Tags on a field schema (text or textarea).
	 *
	 * Usage:
	 *   $h::dynamic_tag( array( 'id' => 'headline', 'type' => 'text', ... ), 'deal' );
	 *   // or when defining a field:
	 *   'dealpulse_dynamic_tag' => true,
	 *   'dynamic_tag_context'   => 'product',
	 *
	 * @param array<string, mixed> $field   Field schema.
	 * @param string               $context deal|product|cart.
	 * @return array<string, mixed>
	 */
	public static function dynamic_tag( $field, $context = 'deal' ) {
		$field['dynamic_tags']          = true;
		$field['dealpulse_dynamic_tag'] = true;
		if ( $context ) {
			$field['dynamic_tag_context'] = sanitize_key( $context );
		}

		return $field;
	}

	/**
	 * Text field with Dynamic Tags enabled.
	 *
	 * @param string               $id      Field id.
	 * @param string               $label   Label.
	 * @param string               $default Default.
	 * @param array<string, mixed> $extra   Extra keys.
	 * @return array<string, mixed>
	 */
	public static function dynamic_text( $id, $label, $default = '', $extra = array() ) {
		$context = isset( $extra['dynamic_tag_context'] ) ? (string) $extra['dynamic_tag_context'] : 'deal';

		return self::dynamic_tag(
			array_merge(
				array(
					'id'      => $id,
					'type'    => 'text',
					'label'   => $label,
					'default' => $default,
				),
				$extra
			),
			$context
		);
	}

	/**
	 * Textarea field with Dynamic Tags enabled.
	 *
	 * @param string               $id      Field id.
	 * @param string               $label   Label.
	 * @param string               $default Default.
	 * @param array<string, mixed> $extra   Extra keys.
	 * @return array<string, mixed>
	 */
	public static function dynamic_textarea( $id, $label, $default = '', $extra = array() ) {
		$context = isset( $extra['dynamic_tag_context'] ) ? (string) $extra['dynamic_tag_context'] : 'deal';

		return self::dynamic_tag(
			array_merge(
				array(
					'id'      => $id,
					'type'    => 'textarea',
					'label'   => $label,
					'default' => $default,
					'rows'    => 3,
				),
				$extra
			),
			$context
		);
	}

	public static function row_class( $class, $field ) {
		$class = trim( (string) $class );
		if ( '' === $class ) {
			return $field;
		}
		if ( ! empty( $field['row_class'] ) ) {
			$field['row_class'] .= ' ' . $class;
		} else {
			$field['row_class'] = $class;
		}
		return $field;
	}

	/**
	 * WooCommerce currency symbol for admin UI (decoded for React).
	 *
	 * WC returns HTML entities (e.g. &#36;) for HTML contexts; decode for JS labels.
	 *
	 * @return string
	 */
	public static function get_currency_symbol() {
		if ( ! function_exists( 'get_woocommerce_currency_symbol' ) ) {
			return '$';
		}

		$symbol = get_woocommerce_currency_symbol();

		return html_entity_decode( (string) $symbol, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * WooCommerce discount type options.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function discount_type_options() {
		$symbol = self::get_currency_symbol();

		return array(
			array(
				'value' => 'percentage',
				'label' => __( 'Percentage % on Regular Price', 'dealpulse' ),
			),
			array(
				'value' => 'percentage_sale',
				'label' => __( 'Percentage % on Sale Price', 'dealpulse' ),
			),
			array(
				'value' => 'fixed',
				'label' => sprintf(
					/* translators: %s: currency symbol */
					__( 'Fixed Amount %s on Regular Price', 'dealpulse' ),
					$symbol
				),
			),
			array(
				'value' => 'fixed_sale',
				'label' => sprintf(
					/* translators: %s: currency symbol */
					__( 'Fixed Amount %s on Sale Price', 'dealpulse' ),
					$symbol
				),
			),
			array(
				'value' => 'flat_sale',
				'label' => sprintf(
					/* translators: %s: currency symbol */
					__( 'Flat Amount %s', 'dealpulse' ),
					$symbol
				),
			),
		);
	}

	/**
	 * Countdown timer skin options for radio fields.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function timer_skin_options() {
		$skins = array(
			array(
				'value'       => 'default',
				'label'       => __( 'Default', 'dealpulse' ),
				'description' => __( 'Use unit width, height, radius, and colors from the settings below.', 'dealpulse' ),
			),
			array(
				'value'       => 'fill',
				'label'       => __( 'Fill', 'dealpulse' ),
				'description' => __( 'Solid units filled with the accent color and auto-contrast text.', 'dealpulse' ),
			),
			array(
				'value'       => 'outline',
				'label'       => __( 'Outline', 'dealpulse' ),
				'description' => __( 'Transparent units with an accent-colored border.', 'dealpulse' ),
			),
			array(
				'value'       => 'vertical',
				'label'       => __( 'Vertical', 'dealpulse' ),
				'description' => __( 'Stack units in a column with labels on the right.', 'dealpulse' ),
			),
			array(
				'value'       => 'circle',
				'label'       => __( 'Circle', 'dealpulse' ),
				'description' => __( 'Circular units with a progress ring on each time unit.', 'dealpulse' ),
			),
		);

		return $skins;
	}

	/**
	 * Map legacy skin ids to the simplified skin list.
	 *
	 * @param string $skin Raw skin value.
	 * @return string
	 */
	public static function normalize_timer_skin( $skin ) {
		$skin   = sanitize_key( (string) $skin );
		$legacy = array(
			'round_fill'   => 'fill',
			'square_fill'  => 'fill',
			'round_ghost'  => 'outline',
			'square_ghost' => 'outline',
			'highlight'    => 'default',
			'flip'         => 'default',
		);

		return $legacy[ $skin ] ?? $skin;
	}

	/**
	 * Resolve stored skin to an allowed storefront skin.
	 *
	 * @param string $skin Raw skin value.
	 * @return string
	 */
	public static function resolve_timer_skin( $skin ) {
		$skin            = self::normalize_timer_skin( $skin );
		$allowed         = array_map(
			static function ( $option ) {
				return (string) ( $option['value'] ?? '' );
			},
			self::timer_skin_options()
		);
		$allowed         = array_filter( $allowed );
		$fallback        = 'default';
		$is_allowed_skin = in_array( $skin, $allowed, true );

		if ( ! $is_allowed_skin ) {
			return $fallback;
		}

		return $skin;
	}

	/**
	 * Summary.
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function is_yes( $value ) {
		return 'yes' === $value || true === $value || 1 === $value || '1' === $value;
	}
}
