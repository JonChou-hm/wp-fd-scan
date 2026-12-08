<?php
/**
 * Page builder support: country classes, Elementor widget and visibility controls, Divi modules.
 *
 * @package EDZNET_Geolocation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a page builder's editor is open, so nothing is hidden by country while editing.
 *
 * @return bool
 */
function edznet_geo_builder_editing() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- only checks whether a page builder's editor is open; nothing is read from the values or saved.
	$editing = isset( $_GET['elementor-preview'] ) || isset( $_GET['et_fb'] ) || isset( $_GET['fl_builder'] ) || isset( $_GET['bricks'] ) || isset( $_GET['ct_builder'] );
	if ( ! $editing && wp_doing_ajax() && isset( $_POST['action'] ) ) {
		$action  = sanitize_key( wp_unslash( $_POST['action'] ) );
		$editing = in_array( $action, array( 'et_fb_ajax_render_shortcode', 'elementor_ajax' ), true );
	}
	// phpcs:enable
	if ( ! $editing && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->editor ) && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
		$editing = true;
	}

	/**
	 * Filters whether a page builder's editor is open.
	 *
	 * @param bool $editing True while editing.
	 */
	return (bool) apply_filters( 'edznet_geo_builder_editing', $editing );
}

class EDZNET_Geo_Builders {

	const DEFAULT_FIELDS = array( 'flag', 'country', 'city', 'region', 'isp', 'timezone', 'currency' );

	public static function init() {
		// Elementor.
		add_action( 'elementor/widgets/register', array( __CLASS__, 'elementor_widgets' ) );
		add_action( 'elementor/element/after_section_end', array( __CLASS__, 'elementor_controls' ), 10, 2 );
		add_action( 'elementor/frontend/before_render', array( __CLASS__, 'elementor_before_render' ) );

		// Divi (Divi 4 modules; Divi 5 runs them through its Divi 4 support).
		add_action( 'et_builder_ready', array( __CLASS__, 'divi_modules' ) );
	}

	/**
	 * Fields the [edznet_geo] shortcode can show.
	 *
	 * @return array<string,string>
	 */
	public static function fields() {
		return array(
			'flag'            => __( 'Flag', 'edznet-geolocation' ),
			'country'         => __( 'Country', 'edznet-geolocation' ),
			'city'            => __( 'City', 'edznet-geolocation' ),
			'region'          => __( 'Region', 'edznet-geolocation' ),
			'isp'             => __( 'ISP', 'edznet-geolocation' ),
			'timezone'        => __( 'Timezone', 'edznet-geolocation' ),
			'currency'        => __( 'Currency', 'edznet-geolocation' ),
			'currency_symbol' => __( 'Currency symbol', 'edznet-geolocation' ),
			'continent'       => __( 'Continent', 'edznet-geolocation' ),
			'postal'          => __( 'Postal code', 'edznet-geolocation' ),
			'coordinates'     => __( 'Coordinates', 'edznet-geolocation' ),
			'asn'             => __( 'ASN', 'edznet-geolocation' ),
			'connection'      => __( 'Connection type', 'edznet-geolocation' ),
			'proxy'           => __( 'Proxy/VPN flag', 'edznet-geolocation' ),
		);
	}

	/**
	 * Valid two-letter country codes from a list ("ZA, gb uk" -> ZA, GB).
	 *
	 * @param string|string[] $list Codes.
	 * @return string[]
	 */
	public static function country_codes( $list ) {
		if ( ! is_array( $list ) ) {
			$list = preg_split( '/[\s,;|]+/', (string) $list );
		}
		$out = array();
		foreach ( $list as $code ) {
			$code = strtoupper( trim( (string) $code ) );
			if ( 'UK' === $code ) {
				$code = 'GB';
			}
			if ( preg_match( '/^[A-Z]{2}$/', $code ) ) {
				$out[ $code ] = $code;
			}
		}
		return array_values( $out );
	}

	/**
	 * The class that shows or hides an element by country, e.g. "edznet-geo-show-za-gb".
	 *
	 * @param string   $mode  'show' or 'hide'.
	 * @param string[] $codes Country codes.
	 * @return string Empty when there is nothing to do.
	 */
	public static function country_class( $mode, $codes ) {
		$codes = self::country_codes( $codes );
		if ( ! $codes || ! in_array( $mode, array( 'show', 'hide' ), true ) ) {
			return '';
		}
		return 'edznet-geo-' . $mode . '-' . strtolower( implode( '-', $codes ) );
	}

	/**
	 * Box shown in place of the location while a page builder is editing.
	 *
	 * @param string[] $fields Field keys.
	 * @return string
	 */
	public static function placeholder( $fields ) {
		$labels = self::fields();
		$names  = array();
		foreach ( $fields as $field ) {
			if ( isset( $labels[ $field ] ) ) {
				$names[] = $labels[ $field ];
			}
		}
		$text = __( 'EDZNET Geo: the visitor\'s location shows here on the live page.', 'edznet-geolocation' );
		if ( $names ) {
			/* translators: %s: list of fields, e.g. "Flag, Country, City". */
			$text .= ' ' . sprintf( __( 'Fields: %s.', 'edznet-geolocation' ), implode( ', ', $names ) );
		}
		return '<div class="edznet-geo-placeholder">' . esc_html( $text ) . '</div>';
	}

	/**
	 * The location box for a list of field keys (placeholder while editing).
	 *
	 * @param string[] $fields Field keys.
	 * @param string   $class  Extra CSS class.
	 * @return string
	 */
	public static function geo_html( $fields, $class = '' ) {
		$fields = array_values( array_intersect( $fields, array_keys( self::fields() ) ) );
		if ( ! $fields ) {
			$fields = self::DEFAULT_FIELDS;
		}
		wp_enqueue_style( 'edznet-geo' );
		if ( edznet_geo_builder_editing() ) {
			return self::placeholder( $fields );
		}
		return do_shortcode( '[edznet_geo fields="' . esc_attr( implode( ',', $fields ) ) . '" class="' . esc_attr( sanitize_html_class( $class ) ) . '"]' );
	}

	/* ---------------------------------------------------------------- Elementor */

	/**
	 * Register the EDZNET Geo widget.
	 *
	 * @param \Elementor\Widgets_Manager $manager Widgets manager.
	 */
	public static function elementor_widgets( $manager ) {
		require_once __DIR__ . '/builders/class-elementor-widget.php';
		$manager->register( new EDZNET_Geo_Elementor_Widget() );
	}

	/**
	 * Add "EDZNET Geo visibility" to the Advanced tab of every widget, container, section and column.
	 *
	 * @param \Elementor\Controls_Stack $element    Element.
	 * @param string                    $section_id Section that just ended.
	 */
	public static function elementor_controls( $element, $section_id ) {
		$name = $element->get_name();
		if ( 'column' === $name ) {
			if ( 'section_advanced' !== $section_id ) {
				return;
			}
		} elseif ( '_section_responsive' !== $section_id ) {
			return;
		}
		if ( null !== $element->get_controls( 'edznet_geo_visibility' ) ) {
			return;
		}

		$element->start_controls_section(
			'edznet_geo_visibility_section',
			array(
				'label' => __( 'EDZNET Geo visibility', 'edznet-geolocation' ),
				'tab'   => \Elementor\Controls_Manager::TAB_ADVANCED,
			)
		);
		$element->add_control(
			'edznet_geo_visibility',
			array(
				'label'   => __( 'Visitors', 'edznet-geolocation' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''     => __( 'Everyone', 'edznet-geolocation' ),
					'show' => __( 'Only show in these countries', 'edznet-geolocation' ),
					'hide' => __( 'Hide in these countries', 'edznet-geolocation' ),
				),
			)
		);
		$element->add_control(
			'edznet_geo_countries',
			array(
				'label'       => __( 'Countries', 'edznet-geolocation' ),
				'type'        => \Elementor\Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => EDZNET_Geo_Admin::countries(),
				'default'     => array(),
				'condition'   => array( 'edznet_geo_visibility!' => '' ),
				'description' => __( 'Checked in the visitor\'s browser, so it works with page caching. Everything stays visible while you edit. Uses one lookup per visitor per day.', 'edznet-geolocation' ),
			)
		);
		$element->end_controls_section();
	}

	/**
	 * Add the country class to elements with EDZNET Geo visibility set.
	 *
	 * @param \Elementor\Element_Base $element Element.
	 */
	public static function elementor_before_render( $element ) {
		$mode = $element->get_settings( 'edznet_geo_visibility' );
		if ( ! $mode ) {
			return;
		}
		$class = self::country_class( $mode, (array) $element->get_settings( 'edznet_geo_countries' ) );
		if ( '' === $class ) {
			return;
		}
		$element->add_render_attribute( '_wrapper', 'class', $class );
		wp_enqueue_style( 'edznet-geo' );
		wp_enqueue_script( 'edznet-geo' );
	}

	/* ---------------------------------------------------------------- Divi */

	public static function divi_modules() {
		if ( ! class_exists( 'ET_Builder_Module' ) ) {
			return;
		}
		require_once __DIR__ . '/builders/class-divi-modules.php';
	}
}
