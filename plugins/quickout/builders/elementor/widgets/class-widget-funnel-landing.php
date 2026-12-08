<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;

/**
 * The Buy Box and Checkout Form used to be two separate widgets a merchant
 * had to drag in one at a time — easy to forget one, or to end up with
 * mismatched settings between them. This single widget renders both
 * together (Buy Box on top, Checkout Form below) and is what new funnels
 * are seeded with; the two standalone widgets stay registered so existing
 * pages built with them keep working, and for merchants who deliberately
 * want the pieces in separate, independently-positioned sections.
 */
class Quickout_Widget_Funnel_Landing extends Widget_Base {

	public function get_name() {
		return 'quickout-funnel-landing';
	}

	public function get_title() {
		return __( 'Quickout Landing (Buy Box + Checkout)', 'quickout' );
	}

	public function get_icon() {
		return 'eicon-cart';
	}

	public function get_categories() {
		return array( 'quickout' );
	}

	public function get_keywords() {
		return array( 'product', 'buy box', 'checkout', 'woocommerce', 'funnel' );
	}

	private static function tri_state_to_bool( $value ) {
		if ( 'show' === $value ) {
			return true;
		}
		if ( 'hide' === $value ) {
			return false;
		}
		return null;
	}

	protected function register_controls() {
		$this->start_controls_section(
			'section_content',
			array( 'label' => __( 'Buy Box', 'quickout' ) )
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
			'section_checkout_settings',
			array( 'label' => __( 'Checkout', 'quickout' ) )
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
				'label'   => __( 'Coupon field', 'quickout' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inherit',
				'options' => array(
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
			'section_style_heading',
			array(
				'label' => __( 'Buy Box: Heading', 'quickout' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'heading_color',
			array(
				'label'     => __( 'Color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .quickout-buybox__heading' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array( 'name' => 'heading_typography', 'selector' => '{{WRAPPER}} .quickout-buybox__heading' )
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_card',
			array(
				'label' => __( 'Buy Box: Card', 'quickout' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'card_bg_color',
			array(
				'label'     => __( 'Background color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .quickout-buybox__card' => 'background-color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'card_border_color',
			array(
				'label'     => __( 'Border color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .quickout-buybox__card' => 'border-color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'card_selected_border_color',
			array(
				'label'     => __( 'Selected border color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .quickout-buybox__card:has(.quickout-buybox__check:checked)' => 'border-color: {{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'card_border_radius',
			array(
				'label'      => __( 'Corner radius', 'quickout' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .quickout-buybox__card' => 'border-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_text',
			array(
				'label' => __( 'Buy Box: Title & Price', 'quickout' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'title_color',
			array(
				'label'     => __( 'Product title color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .quickout-buybox__title' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array( 'name' => 'title_typography', 'selector' => '{{WRAPPER}} .quickout-buybox__title' )
		);
		$this->add_control(
			'price_color',
			array(
				'label'     => __( 'Price color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .quickout-buybox__price' => 'color: {{VALUE}};' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_qty',
			array(
				'label' => __( 'Buy Box: Quantity Stepper', 'quickout' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'qty_btn_bg_color',
			array(
				'label'     => __( 'Button background', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .quickout-buybox__qty-minus, {{WRAPPER}} .quickout-buybox__qty-plus' => 'background-color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'qty_btn_text_color',
			array(
				'label'     => __( 'Button text color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .quickout-buybox__qty-minus, {{WRAPPER}} .quickout-buybox__qty-plus' => 'color: {{VALUE}};' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_button',
			array(
				'label' => __( 'Checkout: Place Order Button', 'quickout' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'button_bg_color',
			array(
				'label'     => __( 'Background color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .quickout-checkout #place_order' => 'background-color: {{VALUE}}; border-color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'button_text_color',
			array(
				'label'     => __( 'Text color', 'quickout' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .quickout-checkout #place_order' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'button_border_radius',
			array(
				'label'      => __( 'Corner radius', 'quickout' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .quickout-checkout #place_order' => 'border-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'section_style_form',
			array(
				'label' => __( 'Checkout: Form', 'quickout' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'section_heading_color',
			array(
				'label'       => __( 'Section heading color', 'quickout' ),
				'description' => __( '"Billing & Shipping", "Your order", etc.', 'quickout' ),
				'type'        => Controls_Manager::COLOR,
				'selectors'   => array( '{{WRAPPER}} .quickout-checkout h3' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array( 'name' => 'field_typography', 'label' => __( 'Field label typography', 'quickout' ), 'selector' => '{{WRAPPER}} .quickout-checkout label' )
		);
		$this->add_responsive_control(
			'field_border_radius',
			array(
				'label'      => __( 'Field corner radius', 'quickout' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 30 ) ),
				'selectors'  => array( '{{WRAPPER}} .quickout-checkout input[type="text"], {{WRAPPER}} .quickout-checkout input[type="email"], {{WRAPPER}} .quickout-checkout input[type="tel"], {{WRAPPER}} .quickout-checkout select, {{WRAPPER}} .quickout-checkout textarea' => 'border-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();

		echo Quickout_BuyBox_Renderer::render( get_the_ID(), $settings['heading'] ?? null );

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
