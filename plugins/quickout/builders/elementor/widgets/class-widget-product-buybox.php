<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;

class Quickout_Widget_Product_BuyBox extends Widget_Base {

	public function get_name() {
		return 'quickout-product-buybox';
	}

	public function get_title() {
		return __( 'Quickout Product Buy Box', 'quickout' );
	}

	public function get_icon() {
		return 'eicon-cart';
	}

	public function get_categories() {
		return array( 'quickout' );
	}

	public function get_keywords() {
		return array( 'product', 'buy box', 'funnel' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Content', 'quickout' ),
			)
		);
		$this->add_control(
			'heading',
			array(
				'label'       => __( 'Heading', 'quickout' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Your Products', 'quickout' ),
				'placeholder' => __( 'Your Products', 'quickout' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_heading',
			array(
				'label' => __( 'Heading', 'quickout' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'heading_color',
			array(
				'label'     => __( 'Color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .quickout-buybox__heading' => 'color: {{VALUE}};',
				),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'heading_typography',
				'selector' => '{{WRAPPER}} .quickout-buybox__heading',
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_card',
			array(
				'label' => __( 'Card', 'quickout' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'card_bg_color',
			array(
				'label'     => __( 'Background color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .quickout-buybox__card' => 'background-color: {{VALUE}};',
				),
			)
		);
		$this->add_control(
			'card_border_color',
			array(
				'label'     => __( 'Border color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .quickout-buybox__card' => 'border-color: {{VALUE}};',
				),
			)
		);
		$this->add_control(
			'card_selected_border_color',
			array(
				'label'     => __( 'Selected border color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .quickout-buybox__card:has(.quickout-buybox__check:checked)' => 'border-color: {{VALUE}};',
				),
			)
		);
		$this->add_responsive_control(
			'card_border_radius',
			array(
				'label'      => __( 'Corner radius', 'quickout' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .quickout-buybox__card' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_text',
			array(
				'label' => __( 'Title & Price', 'quickout' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'title_color',
			array(
				'label'     => __( 'Product title color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .quickout-buybox__title' => 'color: {{VALUE}};',
				),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .quickout-buybox__title',
			)
		);
		$this->add_control(
			'price_color',
			array(
				'label'     => __( 'Price color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .quickout-buybox__price' => 'color: {{VALUE}};',
				),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_qty',
			array(
				'label' => __( 'Quantity Stepper', 'quickout' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'qty_btn_bg_color',
			array(
				'label'     => __( 'Button background', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .quickout-buybox__qty-minus, {{WRAPPER}} .quickout-buybox__qty-plus' => 'background-color: {{VALUE}};',
				),
			)
		);
		$this->add_control(
			'qty_btn_text_color',
			array(
				'label'     => __( 'Button text color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .quickout-buybox__qty-minus, {{WRAPPER}} .quickout-buybox__qty-plus' => 'color: {{VALUE}};',
				),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		echo Quickout_BuyBox_Renderer::render( get_the_ID(), $settings['heading'] ?? null );
	}
}
