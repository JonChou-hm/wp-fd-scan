<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;

class Quickout_Widget_Checkout_Form extends Widget_Base {

	public function get_name() {
		return 'quickout-checkout-form';
	}

	public function get_title() {
		return __( 'Quickout Checkout Form', 'quickout' );
	}

	public function get_icon() {
		return 'eicon-cart';
	}

	public function get_categories() {
		return array( 'quickout' );
	}

	public function get_keywords() {
		return array( 'checkout', 'woocommerce', 'funnel' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'section_settings',
			array( 'label' => __( 'Settings', 'quickout' ) )
		);

		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'quickout' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'two-column',
				'options' => array(
					'two-column' => __( 'Two column', 'quickout' ),
					'one-column' => __( 'One column', 'quickout' ),
				),
			)
		);

		$this->add_control(
			'button_text',
			array(
				'label'       => __( 'Place Order button text', 'quickout' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'Place order', 'quickout' ),
				'description' => __( 'Leave blank for WooCommerce\'s default text. Use {total} anywhere to insert the live cart total, e.g. "Order Now — {total}".', 'quickout' ),
			)
		);

		$this->add_control(
			'show_coupon',
			array(
				'label'        => __( 'Coupon field', 'quickout' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'inherit',
				'options'      => array(
					'inherit' => __( 'Use funnel setting', 'quickout' ),
					'show'    => __( 'Always show', 'quickout' ),
					'hide'    => __( 'Always hide', 'quickout' ),
				),
			)
		);

		$this->add_control(
			'show_order_notes',
			array(
				'label'   => __( '"Additional information" field', 'quickout' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inherit',
				'options' => array(
					'inherit' => __( 'Use funnel setting', 'quickout' ),
					'show'    => __( 'Always show', 'quickout' ),
					'hide'    => __( 'Always hide', 'quickout' ),
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_button',
			array(
				'label' => __( 'Place Order Button', 'quickout' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'button_bg_color',
			array(
				'label'     => __( 'Background color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .quickout-checkout #place_order' => 'background-color: {{VALUE}}; border-color: {{VALUE}};',
				),
			)
		);
		$this->add_control(
			'button_text_color',
			array(
				'label'     => __( 'Text color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .quickout-checkout #place_order' => 'color: {{VALUE}};',
				),
			)
		);
		$this->add_responsive_control(
			'button_border_radius',
			array(
				'label'      => __( 'Corner radius', 'quickout' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .quickout-checkout #place_order' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_form',
			array(
				'label' => __( 'Form', 'quickout' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'section_heading_color',
			array(
				'label'       => __( 'Section heading color', 'quickout' ),
				'description' => __( '"Billing & Shipping", "Your order", etc.', 'quickout' ),
				'type'        => Controls_Manager::COLOR,
				'selectors'   => array(
					'{{WRAPPER}} .quickout-checkout h3' => 'color: {{VALUE}};',
				),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'field_typography',
				'label'    => __( 'Field label typography', 'quickout' ),
				'selector' => '{{WRAPPER}} .quickout-checkout label',
			)
		);
		$this->add_responsive_control(
			'field_border_radius',
			array(
				'label'      => __( 'Field corner radius', 'quickout' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 30 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .quickout-checkout input[type="text"], {{WRAPPER}} .quickout-checkout input[type="email"], {{WRAPPER}} .quickout-checkout input[type="tel"], {{WRAPPER}} .quickout-checkout select, {{WRAPPER}} .quickout-checkout textarea' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * The "Coupon field" / "Additional information" controls are a 3-way
	 * select (inherit/show/hide) rather than a plain toggle, so a widget
	 * left at its default doesn't silently force the field on/off and fight
	 * the funnel-level setting — only an explicit "Always show/hide" choice
	 * should ever override it.
	 */
	private static function tri_state_to_bool( $value ) {
		if ( 'show' === $value ) {
			return true;
		}
		if ( 'hide' === $value ) {
			return false;
		}
		return null;
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		echo Quickout_Checkout_Renderer::render(
			array(
				'layout'           => isset( $settings['layout'] ) ? $settings['layout'] : 'two-column',
				'button_text'      => isset( $settings['button_text'] ) ? $settings['button_text'] : '',
				'show_coupon'      => self::tri_state_to_bool( $settings['show_coupon'] ?? 'inherit' ),
				'show_order_notes' => self::tri_state_to_bool( $settings['show_order_notes'] ?? 'inherit' ),
			)
		);
	}
}
