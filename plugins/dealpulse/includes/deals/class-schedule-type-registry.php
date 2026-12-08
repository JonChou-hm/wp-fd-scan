<?php
/**
 * Extensible deal schedule type registry.
 *
 * Register types via WPEXT_Dealpulse_Schedule_Type_Registry::register() or
 * the wpext_dealpulse_register_schedule_types action.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedule type registry (One Time, Recurring, Evergreen, Cart Discount, …).
 */
class WPEXT_Dealpulse_Schedule_Type_Registry {

	/** @var array<string, array<string, mixed>>|null */
	private static $types = null;

	/** @var bool */
	private static $booted = false;

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		if ( self::$booted ) {
			return;
		}

		self::$booted = true;
		self::$types  = array();

		self::register(
			'one_time',
			array(
				'label'           => __( 'One Time', 'dealpulse' ),
				'description'     => __( 'Fixed start and end date.', 'dealpulse' ),
				'display_context' => 'global',
				'order'           => 10,
				'section'         => array(
					'id'          => 'schedule_type_one_time',
					'title'       => __( 'One Time', 'dealpulse' ),
					'description' => __( 'Run once between specific dates.', 'dealpulse' ),
					'fields'      => wpext_dealpulse_schedule_one_time_fields(),
				),
			)
		);

		/**
		 * Register additional schedule types (Recurring, Evergreen, Cart Discount, …).
		 */
		do_action( 'wpext_dealpulse_register_schedule_types' );

		self::$types = apply_filters( 'wpext_dealpulse_schedule_types', self::$types );
	}

	/**
	 * Summary.
	 * @param string               $id     Type slug.
	 * @param array<string, mixed> $config Type config.
	 * @return void
	 */
	public static function register( $id, $config ) {
		if ( null === self::$types ) {
			self::$types = array();
		}

		$id = sanitize_key( $id );
		if ( '' === $id ) {
			return;
		}

		self::$types[ $id ] = wp_parse_args(
			$config,
			array(
				'id'              => $id,
				'label'           => $id,
				'description'     => '',
				'display_context' => 'global',
				'order'           => 50,
				'section'         => null,
				'sections'        => array(),
			)
		);
	}

	/**
	 * Summary.
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_types() {
		if ( null === self::$types ) {
			self::init();
		}

		$types = self::$types;
		uasort(
			$types,
			static function ( $a, $b ) {
				return (int) ( $a['order'] ?? 50 ) - (int) ( $b['order'] ?? 50 );
			}
		);

		return $types;
	}

	/**
	 * Summary.
	 * @param string $id Type id.
	 * @return array<string, mixed>|null
	 */
	public static function get_type( $id ) {
		$types = self::get_types();

		return $types[ sanitize_key( $id ) ] ?? null;
	}

	/**
	 * Summary.
	 * @return array<int, string>
	 */
	public static function get_valid_type_ids() {
		return array_keys( self::get_types() );
	}

	/**
	 * Summary.
	 * @param string $id Type id.
	 * @return bool
	 */
	public static function is_valid_type( $id ) {
		return in_array( sanitize_key( $id ), self::get_valid_type_ids(), true );
	}

	/**
	 * Options for schedule_type admin control.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_type_options() {
		$options = array();

		foreach ( self::get_types() as $type ) {
			$option = array(
				'value' => $type['id'],
				'label' => $type['label'],
			);

			$options[] = $option;
		}

		return apply_filters( 'wpext_dealpulse_schedule_type_options', $options );
	}

	/**
	 * Summary.
	 * @param string $type_id Type id.
	 * @return string global|cart|product
	 */
	public static function get_display_context( $type_id ) {
		$type = self::get_type( $type_id );

		return $type['display_context'] ?? 'global';
	}

	/**
	 * Build schedule tab sections from registered types.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function build_schedule_sections() {
		$sections = array(
			array(
				'id'          => 'schedule_main',
				'title'       => __( 'Deal Schedule', 'dealpulse' ),
				'description' => __( 'Control when this deal runs.', 'dealpulse' ),
				'fields'      => array(
					array(
						'id'      => 'schedule_type',
						'type'    => 'schedule_type',
						'label'   => __( 'Type', 'dealpulse' ),
						'default' => 'one_time',
						'options' => self::get_type_options(),
					),
				),
			),
		);

		foreach ( self::get_types() as $type ) {
			$type_sections = self::normalize_type_sections( $type );
			foreach ( $type_sections as $section ) {
				$sections[] = $section;
			}
		}

		/**
		 * Append extra schedule sections (Components, Actions, custom add-ons).
		 *
		 * @param array<int, array<string, mixed>> $sections Sections.
		 */
		return apply_filters( 'wpext_dealpulse_deal_schedule_sections', $sections );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $type Type config.
	 * @return array<int, array<string, mixed>>
	 */
	private static function normalize_type_sections( $type ) {
		$sections = array();
		$type_id  = $type['id'];

		if ( ! empty( $type['sections'] ) && is_array( $type['sections'] ) ) {
			foreach ( $type['sections'] as $section ) {
				$sections[] = self::apply_type_depends( $section, $type_id );
			}
		}

		if ( ! empty( $type['section'] ) && is_array( $type['section'] ) ) {
			$sections[] = self::apply_type_depends( $type['section'], $type_id );
		}

		return $sections;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $section Section schema.
	 * @param string               $type_id Schedule type id.
	 * @return array<string, mixed>
	 */
	private static function apply_type_depends( $section, $type_id ) {
		$dep = array(
			'field' => 'schedule_type',
			'value' => $type_id,
		);

		$section['depends_on']    = $dep;
		$section['schedule_type'] = $type_id;
		// Type is already chosen via the Type buttons — avoid duplicate headings in the form.
		$section['title']       = '';
		$section['description'] = '';

		if ( ! empty( $section['fields'] ) && is_array( $section['fields'] ) ) {
			foreach ( $section['fields'] as $index => $field ) {
				$section['fields'][ $index ] = self::apply_field_type_depends( $field, $dep );
			}
		}

		return $section;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $field Field schema.
	 * @param array<string, mixed> $dep   Type depends_on rule.
	 * @return array<string, mixed>
	 */
	private static function apply_field_type_depends( $field, $dep ) {
		if ( empty( $field['id'] ) ) {
			// Help rows without ids still inherit schedule type visibility.
			if ( empty( $field['depends_on'] ) ) {
				$field['depends_on'] = $dep;
			}
			return $field;
		}

		if ( empty( $field['depends_on'] ) ) {
			$field['depends_on'] = $dep;
			return $field;
		}

		$rules = is_array( $field['depends_on'] ) && isset( $field['depends_on']['field'] )
			? array( $field['depends_on'] )
			: (array) $field['depends_on'];

		$has_type = false;
		foreach ( $rules as $rule ) {
			if ( is_array( $rule ) && 'schedule_type' === ( $rule['field'] ?? '' ) ) {
				$has_type = true;
				break;
			}
		}

		if ( ! $has_type ) {
			$rules[]             = $dep;
			$field['depends_on'] = $rules;
		}

		return $field;
	}

	/**
	 * Whether a deal matches the requested runtime display context.
	 *
	 * @param array<string, mixed> $deal Deal row.
	 * @param array<string, mixed> $context  Runtime context.
	 * @return bool
	 */
	public static function matches_display_context( $deal, $context = array() ) {
		$type_id   = $deal['deal_type'] ?? ( $deal['settings']['schedule']['schedule_type'] ?? 'one_time' );
		$type_ctx  = self::get_display_context( (string) $type_id );
		$requested = isset( $context['display_context'] ) ? sanitize_key( (string) $context['display_context'] ) : '';
		$page      = isset( $context['page'] ) ? sanitize_key( (string) $context['page'] ) : self::detect_page_context();

		if ( 'cart_only' === $requested ) {
			return 'cart' === $type_ctx;
		}

		if ( 'exclude_cart' === $requested || 'product' === $requested || ! empty( $context['product_id'] ) ) {
			return 'cart' !== $type_ctx;
		}

		if ( 'cart' === $type_ctx ) {
			return in_array( $page, array( 'cart', 'checkout' ), true );
		}

		return true;
	}

	/**
	 * Summary.
	 * @return string cart|checkout|product|shop|global
	 */
	public static function detect_page_context() {
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return 'checkout';
		}
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return 'cart';
		}
		if ( function_exists( 'is_product' ) && is_product() ) {
			return 'product';
		}
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return 'shop';
		}

		return 'global';
	}
}

/**
 * Summary.
 * @param string               $id     Type slug.
 * @param array<string, mixed> $config Type config.
 * @return void
 */
function wpext_dealpulse_register_schedule_type( $id, $config ) {
	WPEXT_Dealpulse_Schedule_Type_Registry::register( $id, $config );
}
