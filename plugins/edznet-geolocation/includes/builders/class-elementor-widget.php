<?php
/**
 * Elementor widget: the visitor's location (same as the [edznet_geo] shortcode).
 *
 * @package EDZNET_Geolocation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDZNET_Geo_Elementor_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'edznet-geo';
	}

	public function get_title() {
		return __( 'EDZNET Geo', 'edznet-geolocation' );
	}

	public function get_icon() {
		return 'eicon-map-pin';
	}

	public function get_categories() {
		return array( 'general' );
	}

	public function get_keywords() {
		return array( 'geo', 'geolocation', 'location', 'country', 'flag', 'edznet' );
	}

	public function get_style_depends() {
		return array( 'edznet-geo' );
	}

	public function get_script_depends() {
		return array( 'edznet-geo' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'edznet_geo_fields_section',
			array(
				'label' => __( 'Show', 'edznet-geolocation' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);
		foreach ( EDZNET_Geo_Builders::fields() as $key => $label ) {
			$this->add_control(
				'field_' . $key,
				array(
					'label'        => $label,
					'type'         => \Elementor\Controls_Manager::SWITCHER,
					'return_value' => 'yes',
					'default'      => in_array( $key, EDZNET_Geo_Builders::DEFAULT_FIELDS, true ) ? 'yes' : '',
				)
			);
		}
		$this->add_control(
			'edznet_geo_note',
			array(
				'type'            => \Elementor\Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'The location is looked up in the visitor\'s browser, so it works with page caching. To show or hide any element by country, use EDZNET Geo visibility on its Advanced tab.', 'edznet-geolocation' ),
				'content_classes' => 'elementor-descriptor',
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		$fields   = array();
		foreach ( array_keys( EDZNET_Geo_Builders::fields() ) as $key ) {
			if ( isset( $settings[ 'field_' . $key ] ) && 'yes' === $settings[ 'field_' . $key ] ) {
				$fields[] = $key;
			}
		}
		echo wp_kses_post( EDZNET_Geo_Builders::geo_html( $fields ) );
	}
}
