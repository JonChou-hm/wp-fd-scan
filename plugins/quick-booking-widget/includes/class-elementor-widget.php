<?php
/**
 * Elementor widget — Booking Calendar form.
 *
 * @package Quick_Booking_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
	return;
}

/**
 * Elementor booking widget.
 */
class QBWDGT_Elementor_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'qbwdgt_booking';
	}

	public function get_title() {
		return __( 'Booking Calendar Form', 'quick-booking-widget' );
	}

	public function get_icon() {
		return 'eicon-calendar';
	}

	public function get_categories() {
		return array( 'general' );
	}

	public function get_keywords() {
		return array( 'booking', 'calendar', 'schedule', 'hotel', 'reservation' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'content_section',
			array(
				'label' => __( 'Display', 'quick-booking-widget' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'mode',
			array(
				'label'   => __( 'Mode', 'quick-booking-widget' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''       => __( 'Use Form Style default', 'quick-booking-widget' ),
					'inline' => __( 'Inline', 'quick-booking-widget' ),
					'popup'  => __( 'Popup', 'quick-booking-widget' ),
				),
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'quick-booking-widget' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''           => __( 'Use Form Style default', 'quick-booking-widget' ),
					'horizontal' => __( 'Horizontal', 'quick-booking-widget' ),
					'stacked'    => __( 'Stacked', 'quick-booking-widget' ),
					'compact'    => __( 'Compact', 'quick-booking-widget' ),
				),
			)
		);

		$this->add_control(
			'trigger',
			array(
				'label'     => __( 'Popup button text', 'quick-booking-widget' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => '',
				'condition' => array( 'mode' => 'popup' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render() {
		$atts = array();
		foreach ( array( 'mode', 'layout', 'trigger', 'columns', 'align', 'max_width' ) as $key ) {
			$val = $this->get_settings_for_display( $key );
			if ( '' !== $val && null !== $val ) {
				$atts[ $key ] = $val;
			}
		}
		echo qbwdgt_render_form( $atts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
