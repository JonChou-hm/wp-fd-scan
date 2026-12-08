<?php
/**
 * Rule type registry — register types from PHP classes or filters.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rule type registry.
 */
class WPEXT_Dealpulse_Rule_Type_Registry {

	/**
	 * Summary.
	 * @var array<string, WPEXT_Dealpulse_Abstract_Rule_Type>
	 */
	private static $types = array();

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		foreach ( self::discover_rule_type_classes() as $class_name ) {
			if ( ! class_exists( $class_name ) ) {
				continue;
			}

			$type = new $class_name();
			if ( $type instanceof WPEXT_Dealpulse_Abstract_Rule_Type ) {
				self::register( $type );
			}
		}

		/**
		 * Register custom rule types from add-ons.
		 *
		 * @param WPEXT_Dealpulse_Rule_Type_Registry $registry Registry instance.
		 */
		do_action( 'wpext_dealpulse_register_rule_types', self::instance() );
	}

	/**
	 * Map rule type files to class names (class-rule-type-{slug}.php).
	 *
	 * @return array<int, string>
	 */
	private static function discover_rule_type_classes() {
		$classes = array();
		$dir     = trailingslashit( __DIR__ );

		$glob_result = glob( $dir . 'class-rule-type-*.php' );
		foreach ( ( is_array( $glob_result ) ? $glob_result : array() ) as $file ) {
			$basename = basename( $file );
			if ( in_array( $basename, array( 'class-rule-type-registry.php' ), true ) ) {
				continue;
			}

			$slug = substr( $basename, strlen( 'class-rule-type-' ), -4 );
			if ( '' === $slug ) {
				continue;
			}

			$parts     = array_map( 'ucfirst', explode( '-', $slug ) );
			$classes[] = 'WPEXT_Dealpulse_Rule_Type_' . implode( '_', $parts );
		}

		return $classes;
	}

	/**
	 * Summary.
	 * @return self
	 */
	public static function instance() {
		/**
		 * @var mixed Summary.
		 */
		static $inst = null;
		if ( null === $inst ) {
			$inst = new self();
		}

		return $inst;
	}

	/**
	 * Summary.
	 * @param WPEXT_Dealpulse_Abstract_Rule_Type $type Rule type instance.
	 * @return void
	 */
	public static function register( $type ) {
		if ( ! $type instanceof WPEXT_Dealpulse_Abstract_Rule_Type ) {
			return;
		}

		self::$types[ $type->get_slug() ] = $type;
	}

	/**
	 * Summary.
	 * @param string $slug Rule slug.
	 * @return WPEXT_Dealpulse_Abstract_Rule_Type|null
	 */
	public static function get( $slug ) {
		return isset( self::$types[ $slug ] ) ? self::$types[ $slug ] : null;
	}

	/**
	 * Grouped options for &lt;select&gt; + definitions map for React.
	 *
	 * @return array<string, mixed>
	 */
	public static function export_for_rest() {
		$types = self::get_all();

		/**
		 * Filter rule type objects before REST export.
		 *
		 * @param array<string, WPEXT_Dealpulse_Abstract_Rule_Type> $types Types.
		 */
		$types = apply_filters( 'wpext_dealpulse_rule_types', $types );

		$groups      = array();
		$definitions = array();

		foreach ( $types as $slug => $type ) {
			$group_label = $type->get_group();
			if ( ! isset( $groups[ $group_label ] ) ) {
				$groups[ $group_label ] = array();
			}

			$groups[ $group_label ][] = array(
				'value'  => $slug,
				'label'  => $type->get_label(),
				'order'  => $type->get_order(),
			);

			$definitions[ $slug ] = array(
				'operators' => $type->get_operators(),
				'fields'    => $type->get_fields(),
				'summary'   => $type->get_summary(),
			);
		}

		foreach ( $groups as $label => $options ) {
			usort(
				$options,
				static function ( $a, $b ) {
					return (int) $a['order'] - (int) $b['order'];
				}
			);
			$groups[ $label ] = $options;
		}

		$group_list = array();
		foreach ( $groups as $label => $options ) {
			$group_list[] = array(
				'label'   => $label,
				'options' => $options,
			);
		}

		return array(
			'groups'      => $group_list,
			'definitions' => $definitions,
		);
	}

	/**
	 * Summary.
	 * @return array<string, WPEXT_Dealpulse_Abstract_Rule_Type>
	 */
	public static function get_all() {
		if ( empty( self::$types ) ) {
			self::init();
		}

		return self::$types;
	}
}

/**
 * Summary.
 * @param WPEXT_Dealpulse_Abstract_Rule_Type $type Rule type.
 * @return void
 */
function wpext_dealpulse_register_rule_type( $type ) {
	WPEXT_Dealpulse_Rule_Type_Registry::register( $type );
}
