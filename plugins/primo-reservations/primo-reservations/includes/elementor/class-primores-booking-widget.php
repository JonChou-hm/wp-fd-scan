<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;

class Primores_Booking_Widget extends Widget_Base {

	public function get_name() {
		return 'primores_booking';
	}

	public function get_title() {
		return __( 'Reservation Booking', 'primo-reservations' );
	}

	public function get_icon() {
		return 'eicon-calendar';
	}

	public function get_categories() {
		return array( 'primores', 'general' );
	}

	public function get_keywords() {
		return array( 'reservation', 'booking', 'table', 'restaurant', 'opentable' );
	}

	public function get_style_depends() {
		return array( 'primores-booking' );
	}

	public function get_script_depends() {
		return array( 'primores-booking' );
	}

	protected function register_controls() {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	protected function register_content_controls() {
		$this->start_controls_section( 'content', array( 'label' => __( 'Booking form', 'primo-reservations' ) ) );
		$this->add_control( 'style_pointer', array(
			'type'            => Controls_Manager::RAW_HTML,
			'raw'             => esc_html__( 'Colors and buttons (normal / hover / active) are in the Style tab above. Site-wide defaults: Primo Reservations → Settings → Booking form colors.', 'primo-reservations' ),
			'content_classes' => 'elementor-panel-alert elementor-panel-alert-info',
		) );
		$this->add_control( 'title', array(
			'label'   => __( 'Heading', 'primo-reservations' ),
			'type'    => Controls_Manager::TEXT,
			'default' => __( 'Reserve a table', 'primo-reservations' ),
		) );
		$this->add_control( 'party', array(
			'label'   => __( 'Default party size', 'primo-reservations' ),
			'type'    => Controls_Manager::NUMBER,
			'min'     => 1,
			'max'     => 20,
			'default' => 2,
		) );
		$this->end_controls_section();

	}

	protected function register_style_controls() {
		$this->start_controls_section( 'style', array( 'label' => __( 'Colors & shape', 'primo-reservations' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'accent', array(
			'label'     => __( 'Accent (buttons, times)', 'primo-reservations' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-accent: {{VALUE}};' ),
		) );
		$this->add_control( 'text_color', array(
			'label'     => __( 'Text', 'primo-reservations' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-ink: {{VALUE}};' ),
		) );
		$this->add_control( 'bg_color', array(
			'label'     => __( 'Background', 'primo-reservations' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-bg: {{VALUE}};' ),
		) );
		$this->add_control( 'soft_color', array(
			'label'     => __( 'Panels', 'primo-reservations' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-soft: {{VALUE}};' ),
		) );
		$this->add_control( 'line_color', array(
			'label'     => __( 'Borders', 'primo-reservations' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-line: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'radius', array(
			'label'      => __( 'Corner radius', 'primo-reservations' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'range'      => array( 'px' => array( 'min' => 0, 'max' => 30 ) ),
			'selectors'  => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-radius: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'max_width', array(
			'label'      => __( 'Max width', 'primo-reservations' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => array( 'px', '%' ),
			'range'      => array( 'px' => array( 'min' => 300, 'max' => 1200 ) ),
			'selectors'  => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-form-max: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_responsive_control( 'padding', array(
			'label'      => __( 'Padding', 'primo-reservations' ),
			'type'       => Controls_Manager::DIMENSIONS,
			'size_units' => array( 'px', 'em' ),
			'selectors'  => array( '{{WRAPPER}} .hlb' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
		) );
		$this->add_control( 'hide_border', array(
			'label'        => __( 'Hide outer border', 'primo-reservations' ),
			'type'         => Controls_Manager::SWITCHER,
			'return_value' => 'yes',
			'selectors'    => array( '{{WRAPPER}} .hlb' => 'border: 0;' ),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'type', array( 'label' => __( 'Typography', 'primo-reservations' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array(
			'name'     => 'title_typo',
			'label'    => __( 'Heading', 'primo-reservations' ),
			'selector' => '{{WRAPPER}} .hlb-title',
		) );
		$this->add_group_control( Group_Control_Typography::get_type(), array(
			'name'     => 'body_typo',
			'label'    => __( 'Form text', 'primo-reservations' ),
			'selector' => '{{WRAPPER}} .hlb',
		) );
		$this->add_group_control( Group_Control_Typography::get_type(), array(
			'name'     => 'button_typo',
			'label'    => __( 'Buttons', 'primo-reservations' ),
			'selector' => '{{WRAPPER}} .hlb-btn, {{WRAPPER}} .hlb-slot',
		) );
		$this->end_controls_section();

		/* ---------- Buttons ---------- */
		$this->start_controls_section( 'buttons', array( 'label' => __( 'Buttons', 'primo-reservations' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'buttons_note', array(
			'type'            => Controls_Manager::RAW_HTML,
			'raw'             => esc_html__( '“Find a table” and “Complete reservation”. Active = while being pressed.', 'primo-reservations' ),
			'content_classes' => 'elementor-descriptor',
		) );
		$this->start_controls_tabs( 'btn_tabs' );
		foreach ( array( 'normal' => __( 'Normal', 'primo-reservations' ), 'hover' => __( 'Hover', 'primo-reservations' ), 'active' => __( 'Active', 'primo-reservations' ) ) as $state => $label ) {
			$sfx = 'normal' === $state ? '' : '-' . $state;
			$this->start_controls_tab( 'btn_tab_' . $state, array( 'label' => $label ) );
			$this->add_control( 'btn_bg_' . $state, array(
				'label'     => __( 'Background', 'primo-reservations' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-btn-bg' . $sfx . ': {{VALUE}};' ),
			) );
			$this->add_control( 'btn_color_' . $state, array(
				'label'     => __( 'Text', 'primo-reservations' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-btn-color' . $sfx . ': {{VALUE}};' ),
			) );
			$this->add_control( 'btn_border_' . $state, array(
				'label'     => __( 'Border', 'primo-reservations' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-btn-border' . $sfx . ': {{VALUE}};' ),
			) );
			$this->end_controls_tab();
		}
		$this->end_controls_tabs();
		$this->add_responsive_control( 'btn_radius', array(
			'label'      => __( 'Corner radius', 'primo-reservations' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
			'separator'  => 'before',
			'selectors'  => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-btn-radius: {{SIZE}}{{UNIT}};' ),
		) );

		$this->add_control( 'slot_heading', array(
			'label'     => __( 'Time buttons (Active = the time the guest picked)', 'primo-reservations' ),
			'type'      => Controls_Manager::HEADING,
			'separator' => 'before',
		) );
		$this->start_controls_tabs( 'slot_tabs' );
		foreach ( array( 'normal' => __( 'Normal', 'primo-reservations' ), 'hover' => __( 'Hover', 'primo-reservations' ), 'on' => __( 'Active', 'primo-reservations' ) ) as $state => $label ) {
			$sfx = 'normal' === $state ? '' : '-' . $state;
			$this->start_controls_tab( 'slot_tab_' . $state, array( 'label' => $label ) );
			$this->add_control( 'slot_bg_' . $state, array(
				'label'     => __( 'Background', 'primo-reservations' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-slot-bg' . $sfx . ': {{VALUE}};' ),
			) );
			$this->add_control( 'slot_color_' . $state, array(
				'label'     => __( 'Text', 'primo-reservations' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-slot-color' . $sfx . ': {{VALUE}};' ),
			) );
			if ( 'on' !== $state ) {
				$this->add_control( 'slot_border_' . $state, array(
					'label'     => __( 'Border', 'primo-reservations' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .hlb-wrap' => '--hlb-slot-border' . $sfx . ': {{VALUE}};' ),
				) );
			}
			$this->end_controls_tab();
		}
		$this->end_controls_tabs();
		$this->end_controls_section();
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		// Add-ons that add controls to this widget pass their settings on as shortcode attributes.
		$atts = (array) apply_filters( 'primores_booking_widget_atts', array(
			'title' => $s['title'] ?? '',
			'party' => $s['party'] ?? 2,
		), $s );
		$html = Primores_Frontend::shortcode( $atts );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by Primores_Frontend::shortcode(), which escapes every value it outputs.
	}
}
