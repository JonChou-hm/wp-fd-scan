<?php
/**
 * Elementor Multi-event Map View widget.
 *
 * @package Zeventra
 */

namespace Zeventra\Elementor\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Border;

/**
 * Events Map widget.
 */
class Events_Map extends Widget_Base {

	/**
	 * Widget slug.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'zozo_events_map';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Zeventra Events Map', 'zeventra' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-google-maps zozo-ec-ele-icon';
	}

	/**
	 * Categories.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'zozo-elements' );
	}

	/**
	 * Script dependencies.
	 *
	 * @return array
	 */
	public function get_script_depends() {
		if ( class_exists( 'Zeventra_EB_Events_Map' ) ) {
			\Zeventra_EB_Events_Map::register_assets();
		}
		return array( 'zeventra-events-map' );
	}

	/**
	 * Style dependencies.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		if ( class_exists( 'Zeventra_EB_Events_Map' ) ) {
			\Zeventra_EB_Events_Map::register_assets();
		}
		return array( 'zeventra-events-map' );
	}

	/**
	 * Term options for a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array
	 */
	private function get_term_options( $taxonomy ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);
		$options = array();
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return $options;
		}
		foreach ( $terms as $term ) {
			$options[ (string) $term->term_id ] = $term->name;
		}
		return $options;
	}

	/**
	 * Register controls.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'content_section',
			array(
				'label' => __( 'Events Map', 'zeventra' ),
			)
		);

		$this->add_control(
			'limit',
			array(
				'label'   => __( 'Event Limit', 'zeventra' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 50,
				'min'     => 1,
				'max'     => 100,
			)
		);

		$this->add_control(
			'mode',
			array(
				'label'   => __( 'Event Mode', 'zeventra' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'upcoming',
				'options' => array(
					'upcoming' => __( 'Upcoming', 'zeventra' ),
					'all'      => __( 'All', 'zeventra' ),
					'past'     => __( 'Past', 'zeventra' ),
				),
			)
		);

		$this->add_control(
			'category',
			array(
				'label'       => __( 'Categories', 'zeventra' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => $this->get_term_options( 'zozo_event_category' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'location',
			array(
				'label'       => __( 'Venues / Locations', 'zeventra' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => $this->get_term_options( 'zozo_location' ),
				'label_block' => true,
			)
		);

		$this->add_responsive_control(
			'height',
			array(
				'label'   => __( 'Map Height (px)', 'zeventra' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 480,
				'min'     => 200,
				'max'     => 1200,
			)
		);

		$this->add_control(
			'show_list',
			array(
				'label'        => __( 'Show Event List', 'zeventra' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'zeventra' ),
				'label_off'    => __( 'No', 'zeventra' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'empty_text',
			array(
				'label'       => __( 'Empty State Message', 'zeventra' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'No events with map locations were found.', 'zeventra' ),
				'label_block' => true,
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'style_section',
			array(
				'label' => __( 'Style', 'zeventra' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'section_padding',
			array(
				'label'      => __( 'Padding', 'zeventra' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .zeventra-events-map-wrap' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'section_border',
				'selector' => '{{WRAPPER}} .zeventra-events-map-wrap',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Convert multi-select term IDs to a comma list.
	 *
	 * @param mixed $value Control value.
	 * @return string
	 */
	private function terms_to_csv( $value ) {
		if ( empty( $value ) ) {
			return '';
		}
		if ( ! is_array( $value ) ) {
			return sanitize_text_field( (string) $value );
		}
		$ids = array_map( 'absint', $value );
		$ids = array_filter( $ids );
		return implode( ',', $ids );
	}

	/**
	 * Frontend / editor render.
	 *
	 * @return void
	 */
	protected function render() {
		if ( ! class_exists( 'Zeventra_EB_Events_Map' ) ) {
			echo '<p>' . esc_html__( 'Events Map is unavailable.', 'zeventra' ) . '</p>';
			return;
		}

		$settings = $this->get_settings_for_display();

		// Elementor responsive NUMBER stores: height, height_tablet, height_mobile.
		$args = array(
			'limit'         => isset( $settings['limit'] ) ? $settings['limit'] : 50,
			'mode'          => isset( $settings['mode'] ) ? $settings['mode'] : 'upcoming',
			'category'      => $this->terms_to_csv( $settings['category'] ?? '' ),
			'location'      => $this->terms_to_csv( $settings['location'] ?? '' ),
			'height'        => isset( $settings['height'] ) ? $settings['height'] : 480,
			'height_tablet' => isset( $settings['height_tablet'] ) ? $settings['height_tablet'] : '',
			'height_mobile' => isset( $settings['height_mobile'] ) ? $settings['height_mobile'] : '',
			'show_list'     => ( isset( $settings['show_list'] ) && 'yes' === $settings['show_list'] ) ? 1 : 0,
			'empty_text'    => isset( $settings['empty_text'] ) ? $settings['empty_text'] : '',
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes its own output.
		echo \Zeventra_EB_Events_Map::render( $args );
	}
}
