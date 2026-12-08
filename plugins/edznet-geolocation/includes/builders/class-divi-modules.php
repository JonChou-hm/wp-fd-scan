<?php
/**
 * Divi modules: EDZNET Geo (the visitor's location) and EDZNET Geo Content (shown or hidden by country).
 *
 * Built on the Divi 4 module API, which Divi 5 still loads.
 *
 * @package EDZNET_Geolocation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDZNET_Geo_Divi_Module extends ET_Builder_Module {

	public $slug       = 'edznet_geo_divi';
	public $vb_support = 'partial';

	protected $module_credits = array(
		'module_uri' => 'https://wordpress.org/plugins/edznet-geolocation/',
		'author'     => 'EDZNET',
		'author_uri' => 'https://edznet.dev/',
	);

	public function init() {
		$this->name             = esc_html__( 'EDZNET Geo', 'edznet-geolocation' );
		$this->main_css_element = '%%order_class%%';

		$this->settings_modal_toggles = array(
			'general' => array(
				'toggles' => array(
					'edznet_geo' => esc_html__( 'Location', 'edznet-geolocation' ),
				),
			),
		);
	}

	public function get_fields() {
		$labels   = EDZNET_Geo_Builders::fields();
		$defaults = array();
		foreach ( array_keys( $labels ) as $key ) {
			$defaults[] = in_array( $key, EDZNET_Geo_Builders::DEFAULT_FIELDS, true ) ? 'on' : 'off';
		}

		return array(
			'geo_fields' => array(
				'label'           => esc_html__( 'Show', 'edznet-geolocation' ),
				'type'            => 'multiple_checkboxes',
				'option_category' => 'basic_option',
				'options'         => $labels,
				'default'         => implode( '|', $defaults ),
				'description'     => esc_html__( 'The location is looked up in the visitor\'s browser, so it works with page caching. While editing, a placeholder shows instead.', 'edznet-geolocation' ),
				'toggle_slug'     => 'edznet_geo',
			),
		);
	}

	public function render( $attrs, $content, $render_slug ) {
		$keys   = array_keys( EDZNET_Geo_Builders::fields() );
		$values = explode( '|', isset( $this->props['geo_fields'] ) ? (string) $this->props['geo_fields'] : '' );
		$fields = array();
		foreach ( $keys as $i => $key ) {
			if ( isset( $values[ $i ] ) && 'on' === $values[ $i ] ) {
				$fields[] = $key;
			}
		}
		return EDZNET_Geo_Builders::geo_html( $fields );
	}
}

class EDZNET_Geo_Divi_Content_Module extends ET_Builder_Module {

	public $slug       = 'edznet_geo_divi_content';
	public $vb_support = 'partial';

	protected $module_credits = array(
		'module_uri' => 'https://wordpress.org/plugins/edznet-geolocation/',
		'author'     => 'EDZNET',
		'author_uri' => 'https://edznet.dev/',
	);

	public function init() {
		$this->name             = esc_html__( 'EDZNET Geo Content', 'edznet-geolocation' );
		$this->main_css_element = '%%order_class%%';

		$this->settings_modal_toggles = array(
			'general' => array(
				'toggles' => array(
					'main_content' => esc_html__( 'Text', 'edznet-geolocation' ),
					'edznet_geo'   => esc_html__( 'Countries', 'edznet-geolocation' ),
				),
			),
		);
	}

	public function get_fields() {
		return array(
			'content'       => array(
				'label'           => esc_html__( 'Content', 'edznet-geolocation' ),
				'type'            => 'tiny_mce',
				'option_category' => 'basic_option',
				'toggle_slug'     => 'main_content',
			),
			'geo_mode'      => array(
				'label'           => esc_html__( 'Visitors', 'edznet-geolocation' ),
				'type'            => 'select',
				'option_category' => 'basic_option',
				'options'         => array(
					'show' => esc_html__( 'Only show in these countries', 'edznet-geolocation' ),
					'hide' => esc_html__( 'Hide in these countries', 'edznet-geolocation' ),
				),
				'default'         => 'show',
				'toggle_slug'     => 'edznet_geo',
			),
			'geo_countries' => array(
				'label'           => esc_html__( 'Country codes', 'edznet-geolocation' ),
				'type'            => 'text',
				'option_category' => 'basic_option',
				'description'     => esc_html__( 'Two-letter codes separated by commas, e.g. ZA, GB, US. Checked in the visitor\'s browser, so it works with page caching. To show or hide a whole section, row or other module, add a CSS class such as edznet-geo-show-za or edznet-geo-hide-gb-us on its Advanced tab.', 'edznet-geolocation' ),
				'toggle_slug'     => 'edznet_geo',
			),
		);
	}

	public function render( $attrs, $content, $render_slug ) {
		$mode  = isset( $this->props['geo_mode'] ) ? (string) $this->props['geo_mode'] : 'show';
		$codes = isset( $this->props['geo_countries'] ) ? (string) $this->props['geo_countries'] : '';
		$class = EDZNET_Geo_Builders::country_class( $mode, $codes );
		if ( '' !== $class ) {
			// Divi 4 wraps the module in its own box, which gets the class so its spacing goes too.
			// Divi 5 renders Divi 4 modules without that box, so the content carries the class as well.
			$this->add_classname( $class );
			wp_enqueue_style( 'edznet-geo' );
			wp_enqueue_script( 'edznet-geo' );
		}
		return '<div class="' . esc_attr( trim( 'edznet-geo-content ' . $class ) ) . '">' . $this->content . '</div>';
	}
}

new EDZNET_Geo_Divi_Module();
new EDZNET_Geo_Divi_Content_Module();
