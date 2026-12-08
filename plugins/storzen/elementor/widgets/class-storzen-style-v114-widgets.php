<?php
/**
 * Storzen v1.1.4 — New Single Product Widgets
 *
 * 1. Storzen_Call_For_Price_Widget      — Toggle: call_for_price
 * 2. Storzen_Product_Alert_Banner_Widget — Toggle: product_alert_banner
 * 3. Storzen_Stock_Progress_Bar_Widget   — Toggle: stock_progress_bar_widget
 * 4. Storzen_Product_Badges_Widget       — Toggle: product_badges_widget
 *
 * @package storzen
 * @since   1.1.4
 */

namespace Elementor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ── Widget 1: Call for Price ──────────────────────────────────────────────────

class Storzen_Call_For_Price_Widget extends Widget_Base {

	use Storzen_Product_Part_Helpers;

	public function get_name()       { return 'storzen-call-for-price'; }
	public function get_title()      { return esc_html__( 'Call for Price', 'storzen' ); }
	public function get_icon()       { return 'eicon-call-to-action'; }
	public function get_categories() { return array( 'storzen-product-details' ); }
	public function get_keywords()   { return array( 'call', 'price', 'hide', 'contact', 'inquiry', 'storzen' ); }

	protected function register_controls() {

		$this->start_controls_section( 'section_cfp_content', array(
			'label' => esc_html__( 'Call for Price', 'storzen' ),
			'tab'   => Controls_Manager::TAB_CONTENT,
		) );

		$this->add_control( 'activation_mode', array(
			'label'   => esc_html__( 'Activation', 'storzen' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'per_product',
			'options' => array(
				'global'      => esc_html__( 'All Products (Global)', 'storzen' ),
				'per_product' => esc_html__( 'Per Product (meta checkbox)', 'storzen' ),
			),
			'description' => esc_html__( 'Per Product: tick "Enable Call for Price" in the product editor.', 'storzen' ),
		) );

		$this->add_control( 'main_text', array(
			'label'       => esc_html__( 'Message', 'storzen' ),
			'type'        => Controls_Manager::TEXT,
			'default'     => esc_html__( 'Call for Price', 'storzen' ),
			'label_block' => true,
		) );

		$this->add_control( 'sub_text', array(
			'label'       => esc_html__( 'Sub-text', 'storzen' ),
			'type'        => Controls_Manager::TEXT,
			'default'     => '',
			'placeholder' => esc_html__( 'Contact us for a quote', 'storzen' ),
			'label_block' => true,
		) );

		$this->end_controls_section();

		$this->start_controls_section( 'section_cfp_cta', array(
			'label' => esc_html__( 'CTA Button', 'storzen' ),
			'tab'   => Controls_Manager::TAB_CONTENT,
		) );

		$this->add_control( 'show_cta', array(
			'label'        => esc_html__( 'Show Button', 'storzen' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => 'yes',
			'return_value' => 'yes',
		) );

		$this->add_control( 'cta_label', array(
			'label'     => esc_html__( 'Button Label', 'storzen' ),
			'type'      => Controls_Manager::TEXT,
			'default'   => esc_html__( 'Contact Us', 'storzen' ),
			'condition' => array( 'show_cta' => 'yes' ),
		) );

		$this->add_control( 'cta_type', array(
			'label'     => esc_html__( 'Link Type', 'storzen' ),
			'type'      => Controls_Manager::SELECT,
			'default'   => 'url',
			'options'   => array(
				'url'   => esc_html__( 'Custom URL', 'storzen' ),
				'phone' => esc_html__( 'Phone Number', 'storzen' ),
				'email' => esc_html__( 'Email Address', 'storzen' ),
			),
			'condition' => array( 'show_cta' => 'yes' ),
		) );

		$this->add_control( 'cta_url', array(
			'label'     => esc_html__( 'URL', 'storzen' ),
			'type'      => Controls_Manager::URL,
			'condition' => array( 'show_cta' => 'yes', 'cta_type' => 'url' ),
		) );

		$this->add_control( 'cta_phone', array(
			'label'       => esc_html__( 'Phone Number', 'storzen' ),
			'type'        => Controls_Manager::TEXT,
			'placeholder' => '+1234567890',
			'condition'   => array( 'show_cta' => 'yes', 'cta_type' => 'phone' ),
		) );

		$this->add_control( 'cta_email', array(
			'label'       => esc_html__( 'Email Address', 'storzen' ),
			'type'        => Controls_Manager::TEXT,
			'placeholder' => 'hello@example.com',
			'condition'   => array( 'show_cta' => 'yes', 'cta_type' => 'email' ),
		) );

		$this->add_control( 'cta_icon', array(
			'label'     => esc_html__( 'Button Icon', 'storzen' ),
			'type'      => Controls_Manager::ICONS,
			'default'   => array( 'value' => 'fas fa-phone', 'library' => 'fa-solid' ),
			'condition' => array( 'show_cta' => 'yes' ),
		) );

		$this->end_controls_section();

		$this->start_controls_section( 'section_cfp_style', array(
			'label' => esc_html__( 'Message Style', 'storzen' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		) );

		$this->add_control( 'main_color', array(
			'label'     => esc_html__( 'Message Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#111827',
			'selectors' => array( '{{WRAPPER}} .sz-cfp__main' => 'color: {{VALUE}};' ),
		) );

		$this->add_group_control( Group_Control_Typography::get_type(), array(
			'name'     => 'main_typography',
			'selector' => '{{WRAPPER}} .sz-cfp__main',
		) );

		$this->add_control( 'sub_color', array(
			'label'     => esc_html__( 'Sub-text Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#6b7280',
			'selectors' => array( '{{WRAPPER}} .sz-cfp__sub' => 'color: {{VALUE}};' ),
		) );

		$this->end_controls_section();

		$this->start_controls_section( 'section_cfp_style_btn', array(
			'label'     => esc_html__( 'Button Style', 'storzen' ),
			'tab'       => Controls_Manager::TAB_STYLE,
			'condition' => array( 'show_cta' => 'yes' ),
		) );

		$this->add_control( 'btn_bg', array(
			'label'     => esc_html__( 'Background', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#111827',
			'selectors' => array( '{{WRAPPER}} .sz-cfp__btn' => 'background-color: {{VALUE}};' ),
		) );

		$this->add_control( 'btn_color', array(
			'label'     => esc_html__( 'Text Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#ffffff',
			'selectors' => array( '{{WRAPPER}} .sz-cfp__btn' => 'color: {{VALUE}};' ),
		) );

		$this->add_control( 'btn_hover_bg', array(
			'label'     => esc_html__( 'Hover Background', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#374151',
			'selectors' => array( '{{WRAPPER}} .sz-cfp__btn:hover' => 'background-color: {{VALUE}};' ),
		) );

		$this->add_control( 'btn_radius', array(
			'label'      => esc_html__( 'Border Radius', 'storzen' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'default'    => array( 'unit' => 'px', 'size' => 5 ),
			'selectors'  => array( '{{WRAPPER}} .sz-cfp__btn' => 'border-radius: {{SIZE}}{{UNIT}};' ),
		) );

		$this->end_controls_section();
	}

	protected function render() {

		if ( $this->szp_maybe_placeholder( esc_html__( 'Call for Price — visible on a single product page.', 'storzen' ) ) ) {
			return;
		}

		$product = $this->szp_get_loop_product();
		if ( ! $product ) {
			return;
		}

		$s    = $this->get_settings_for_display();
		$mode = $s['activation_mode'] ?? 'per_product';

		if ( 'per_product' === $mode ) {
			if ( '1' !== get_post_meta( $product->get_id(), '_storzen_call_for_price', true ) ) {
				return;
			}
		}

		$main_text = trim( (string) ( $s['main_text'] ?? '' ) );
		$sub_text  = trim( (string) ( $s['sub_text']  ?? '' ) );
		$show_cta  = 'yes' === ( $s['show_cta'] ?? 'yes' );

		echo '<div class="sz-call-for-price">';

		if ( $main_text !== '' ) {
			printf( '<div class="sz-cfp__main">%s</div>', esc_html( $main_text ) );
		}
		if ( $sub_text !== '' ) {
			printf( '<p class="sz-cfp__sub">%s</p>', esc_html( $sub_text ) );
		}

		if ( $show_cta && ! empty( $s['cta_label'] ) ) {
			$cta_type = $s['cta_type'] ?? 'url';

			if ( 'phone' === $cta_type && ! empty( $s['cta_phone'] ) ) {
				$href = 'tel:' . preg_replace( '/[^+\d]/', '', $s['cta_phone'] );
			} elseif ( 'email' === $cta_type && ! empty( $s['cta_email'] ) ) {
				$href = 'mailto:' . sanitize_email( $s['cta_email'] );
			} else {
				$href = ! empty( $s['cta_url']['url'] ) ? $s['cta_url']['url'] : '#';
			}

			$external = ( 'url' === $cta_type && ! empty( $s['cta_url']['is_external'] ) )
				? ' target="_blank" rel="noopener noreferrer"' : '';

			$icon_html = '';
			if ( ! empty( $s['cta_icon']['value'] ) ) {
				ob_start();
				Icons_Manager::render_icon( $s['cta_icon'], array( 'aria-hidden' => 'true' ) );
				$icon_html = ob_get_clean();
			}

			$btn_html = '<a href="' . esc_url( $href ) . '" class="sz-cfp__btn button"'
				. $external // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded safe attr
				. '>'
				. wp_kses_post( $icon_html )
				. ' ' . esc_html( $s['cta_label'] )
				. '</a>';

			echo $btn_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with escaping
		}

		echo '</div>';
	}
}

// ── Widget 2: Product Alert Banner ────────────────────────────────────────────

class Storzen_Product_Alert_Banner_Widget extends Widget_Base {

	use Storzen_Product_Part_Helpers;

	public function get_name()       { return 'storzen-product-alert-banner'; }
	public function get_title()      { return esc_html__( 'Product Alert Banner', 'storzen' ); }
	public function get_icon()       { return 'eicon-alert'; }
	public function get_categories() { return array( 'storzen-product-details' ); }
	public function get_keywords()   { return array( 'alert', 'banner', 'notice', 'callout', 'info', 'warning', 'storzen' ); }

	protected function register_controls() {

		$this->start_controls_section( 'section_banner_content', array(
			'label' => esc_html__( 'Alert Banner', 'storzen' ),
			'tab'   => Controls_Manager::TAB_CONTENT,
		) );

		$this->add_control( 'banner_type', array(
			'label'   => esc_html__( 'Type', 'storzen' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'info',
			'options' => array(
				'info'    => esc_html__( 'Info (blue)', 'storzen' ),
				'success' => esc_html__( 'Success (green)', 'storzen' ),
				'warning' => esc_html__( 'Warning (yellow)', 'storzen' ),
				'danger'  => esc_html__( 'Danger (red)', 'storzen' ),
				'custom'  => esc_html__( 'Custom', 'storzen' ),
			),
		) );

		$this->add_control( 'show_icon', array(
			'label'        => esc_html__( 'Show Icon', 'storzen' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => 'yes',
			'return_value' => 'yes',
		) );

		$this->add_control( 'banner_icon', array(
			'label'     => esc_html__( 'Icon', 'storzen' ),
			'type'      => Controls_Manager::ICONS,
			'default'   => array( 'value' => 'fas fa-info-circle', 'library' => 'fa-solid' ),
			'condition' => array( 'show_icon' => 'yes' ),
		) );

		$this->add_control( 'banner_title', array(
			'label'       => esc_html__( 'Title', 'storzen' ),
			'type'        => Controls_Manager::TEXT,
			'default'     => '',
			'placeholder' => esc_html__( 'Free Shipping Today!', 'storzen' ),
			'label_block' => true,
		) );

		$this->add_control( 'banner_text', array(
			'label'       => esc_html__( 'Message', 'storzen' ),
			'type'        => Controls_Manager::TEXTAREA,
			'rows'        => 3,
			'default'     => esc_html__( 'Order within the next 2 hours and get free next-day delivery.', 'storzen' ),
		) );

		$this->add_control( 'show_cta', array(
			'label'        => esc_html__( 'Show CTA Button', 'storzen' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => 'no',
			'return_value' => 'yes',
		) );

		$this->add_control( 'cta_label', array(
			'label'     => esc_html__( 'Button Label', 'storzen' ),
			'type'      => Controls_Manager::TEXT,
			'default'   => esc_html__( 'Learn More', 'storzen' ),
			'condition' => array( 'show_cta' => 'yes' ),
		) );

		$this->add_control( 'cta_url', array(
			'label'     => esc_html__( 'Button URL', 'storzen' ),
			'type'      => Controls_Manager::URL,
			'condition' => array( 'show_cta' => 'yes' ),
		) );

		$this->end_controls_section();

		$this->start_controls_section( 'section_banner_style', array(
			'label' => esc_html__( 'Banner Style', 'storzen' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		) );

		$this->add_control( 'custom_bg', array(
			'label'     => esc_html__( 'Background', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#eff6ff',
			'condition' => array( 'banner_type' => 'custom' ),
			'selectors' => array( '{{WRAPPER}} .sz-alert-banner' => 'background-color: {{VALUE}};' ),
		) );

		$this->add_control( 'custom_border_color', array(
			'label'     => esc_html__( 'Border Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#3b82f6',
			'condition' => array( 'banner_type' => 'custom' ),
			'selectors' => array( '{{WRAPPER}} .sz-alert-banner' => 'border-left-color: {{VALUE}};' ),
		) );

		$this->add_control( 'custom_text_color', array(
			'label'     => esc_html__( 'Text Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'condition' => array( 'banner_type' => 'custom' ),
			'selectors' => array(
				'{{WRAPPER}} .sz-alert-banner,
				 {{WRAPPER}} .sz-alert-banner__title,
				 {{WRAPPER}} .sz-alert-banner__text' => 'color: {{VALUE}};',
			),
		) );

		$this->add_control( 'custom_icon_color', array(
			'label'     => esc_html__( 'Icon Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'condition' => array( 'banner_type' => 'custom' ),
			'selectors' => array(
				'{{WRAPPER}} .sz-alert-banner__icon i'   => 'color: {{VALUE}};',
				'{{WRAPPER}} .sz-alert-banner__icon svg' => 'fill: {{VALUE}};',
			),
		) );

		$this->add_control( 'border_radius', array(
			'label'      => esc_html__( 'Border Radius', 'storzen' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'default'    => array( 'unit' => 'px', 'size' => 6 ),
			'selectors'  => array( '{{WRAPPER}} .sz-alert-banner' => 'border-radius: {{SIZE}}{{UNIT}};' ),
		) );

		$this->add_responsive_control( 'banner_padding', array(
			'label'      => esc_html__( 'Padding', 'storzen' ),
			'type'       => Controls_Manager::DIMENSIONS,
			'size_units' => array( 'px', 'em' ),
			'default'    => array( 'top' => '14', 'right' => '16', 'bottom' => '14', 'left' => '16', 'unit' => 'px' ),
			'selectors'  => array( '{{WRAPPER}} .sz-alert-banner' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
		) );

		$this->add_group_control( Group_Control_Typography::get_type(), array(
			'name'     => 'title_typography',
			'label'    => esc_html__( 'Title Typography', 'storzen' ),
			'selector' => '{{WRAPPER}} .sz-alert-banner__title',
		) );

		$this->add_group_control( Group_Control_Typography::get_type(), array(
			'name'     => 'text_typography',
			'label'    => esc_html__( 'Text Typography', 'storzen' ),
			'selector' => '{{WRAPPER}} .sz-alert-banner__text',
		) );

		$this->end_controls_section();
	}

	protected function render() {

		$s    = $this->get_settings_for_display();
		$type = $s['banner_type'] ?? 'info';
		$text = trim( (string) ( $s['banner_text'] ?? '' ) );

		if ( '' === $text && '' === trim( (string) ( $s['banner_title'] ?? '' ) ) ) {
			if ( $this->szp_maybe_placeholder( esc_html__( 'Product Alert Banner — add a message in Content tab.', 'storzen' ) ) ) {
				return;
			}
			return;
		}

		$allowed_types = array( 'info', 'success', 'warning', 'danger', 'custom' );
		$safe_type     = in_array( $type, $allowed_types, true ) ? $type : 'info';

		printf( '<div class="sz-alert-banner sz-alert-banner--%s" role="alert">', esc_attr( $safe_type ) );
		echo '<div class="sz-alert-banner__inner">';

		if ( 'yes' === ( $s['show_icon'] ?? 'yes' ) && ! empty( $s['banner_icon']['value'] ) ) {
			echo '<div class="sz-alert-banner__icon" aria-hidden="true">';
			Icons_Manager::render_icon( $s['banner_icon'], array( 'aria-hidden' => 'true' ) );
			echo '</div>';
		}

		echo '<div class="sz-alert-banner__body">';

		$title = trim( (string) ( $s['banner_title'] ?? '' ) );
		if ( $title !== '' ) {
			printf( '<strong class="sz-alert-banner__title">%s</strong>', esc_html( $title ) );
		}
		if ( $text !== '' ) {
			printf( '<p class="sz-alert-banner__text">%s</p>', esc_html( $text ) );
		}

		if ( 'yes' === ( $s['show_cta'] ?? 'no' ) && ! empty( $s['cta_label'] ) ) {
			$href     = ! empty( $s['cta_url']['url'] ) ? esc_url( $s['cta_url']['url'] ) : '#';
			$external = ! empty( $s['cta_url']['is_external'] )
				? ' target="_blank" rel="noopener noreferrer"' : '';
			$cta_html = '<a href="' . $href . '" class="sz-alert-banner__cta"'
				. $external // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded safe attr
				. '>' . esc_html( $s['cta_label'] ) . '</a>';
			echo $cta_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with escaping
		}

		echo '</div></div></div>';
	}
}

// ── Widget 3: Stock Progress Bar ─────────────────────────────────────────────

class Storzen_Stock_Progress_Bar_Widget extends Widget_Base {

	use Storzen_Product_Part_Helpers;

	public function get_name()       { return 'storzen-stock-progress-bar'; }
	public function get_title()      { return esc_html__( 'Stock Progress Bar', 'storzen' ); }
	public function get_icon()       { return 'eicon-skill-bar'; }
	public function get_categories() { return array( 'storzen-product-details' ); }
	public function get_keywords()   { return array( 'stock', 'progress', 'bar', 'scarcity', 'urgency', 'storzen' ); }

	protected function register_controls() {

		$this->start_controls_section( 'section_spb_content', array(
			'label' => esc_html__( 'Stock Bar Settings', 'storzen' ),
			'tab'   => Controls_Manager::TAB_CONTENT,
		) );

		$this->add_control( 'spb_info', array(
			'type' => Controls_Manager::RAW_HTML,
			'raw'  => sprintf(
				'<div style="font-size:12px;line-height:1.6;color:#555;background:#f0f6ff;padding:10px 12px;border-radius:4px;border-left:3px solid #5b9bd5;">%s</div>',
				esc_html__( 'When the Stock Scarcity module is active, this widget uses module settings. Style controls below always apply.', 'storzen' )
			),
		) );

		$this->add_control( 'threshold', array(
			'label'   => esc_html__( 'Show When Stock ≤', 'storzen' ),
			'type'    => Controls_Manager::NUMBER,
			'default' => 10,
			'min'     => 1,
			'max'     => 9999,
		) );

		$this->add_control( 'low_stock_message', array(
			'label'       => esc_html__( 'Low Stock Message', 'storzen' ),
			'type'        => Controls_Manager::TEXT,
			'default'     => esc_html__( 'Hurry! Only {stock} left in stock', 'storzen' ),
			'description' => esc_html__( 'Use {stock} as placeholder for the quantity.', 'storzen' ),
			'label_block' => true,
		) );

		$this->add_control( 'max_stock_for_bar', array(
			'label'   => esc_html__( 'Max Stock for 100% Bar', 'storzen' ),
			'type'    => Controls_Manager::NUMBER,
			'default' => 50,
			'min'     => 1,
			'max'     => 9999,
		) );

		$this->add_control( 'show_icon', array(
			'label'        => esc_html__( 'Show Icon', 'storzen' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => 'yes',
			'return_value' => 'yes',
		) );

		$this->add_control( 'icon_preset', array(
			'label'     => esc_html__( 'Icon', 'storzen' ),
			'type'      => Controls_Manager::SELECT,
			'default'   => 'fire',
			'options'   => array(
				'fire'  => '🔥 Fire',
				'clock' => '⏰ Clock',
				'alert' => '⚠️ Alert',
				'none'  => esc_html__( 'None', 'storzen' ),
			),
			'condition' => array( 'show_icon' => 'yes' ),
		) );

		$this->end_controls_section();

		$this->start_controls_section( 'section_spb_style', array(
			'label' => esc_html__( 'Style', 'storzen' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		) );

		$this->add_control( 'text_color', array(
			'label'     => esc_html__( 'Text Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#b91c1c',
			'selectors' => array( '{{WRAPPER}} .sz-spb__message' => 'color: {{VALUE}};' ),
		) );

		$this->add_group_control( Group_Control_Typography::get_type(), array(
			'name'     => 'text_typography',
			'selector' => '{{WRAPPER}} .sz-spb__message',
		) );

		$this->add_control( 'bar_fill_color', array(
			'label'     => esc_html__( 'Bar Fill Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#ef4444',
			'selectors' => array( '{{WRAPPER}} .sz-spb__fill' => 'background-color: {{VALUE}};' ),
		) );

		$this->add_control( 'bar_track_color', array(
			'label'     => esc_html__( 'Bar Track Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#fee2e2',
			'selectors' => array( '{{WRAPPER}} .sz-spb__track' => 'background-color: {{VALUE}};' ),
		) );

		$this->add_control( 'bar_height', array(
			'label'      => esc_html__( 'Bar Height', 'storzen' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'range'      => array( 'px' => array( 'min' => 2, 'max' => 20 ) ),
			'default'    => array( 'unit' => 'px', 'size' => 6 ),
			'selectors'  => array(
				'{{WRAPPER}} .sz-spb__track' => 'height: {{SIZE}}{{UNIT}}; border-radius: {{SIZE}}{{UNIT}};',
				'{{WRAPPER}} .sz-spb__fill'  => 'height: {{SIZE}}{{UNIT}}; border-radius: {{SIZE}}{{UNIT}};',
			),
		) );

		$this->end_controls_section();
	}

	protected function render() {

		if ( $this->szp_maybe_placeholder( esc_html__( 'Stock Progress Bar — visible on a single product page.', 'storzen' ) ) ) {
			return;
		}

		$product = $this->szp_get_loop_product();
		if ( ! $product || ! $product->managing_stock() || ! $product->is_in_stock() ) {
			return;
		}

		$stock = (int) $product->get_stock_quantity();
		if ( $stock <= 0 ) {
			return;
		}

		$s         = $this->get_settings_for_display();
		$threshold = max( 1, (int) ( $s['threshold'] ?? 10 ) );

		if ( $stock > $threshold ) {
			return;
		}

		if ( class_exists( 'Storzen_Module_Stock_Scarcity' )
			&& method_exists( 'Storzen_Module_Stock_Scarcity', 'get_bar_html_for_product' ) ) {
			$html = Storzen_Module_Stock_Scarcity::get_bar_html_for_product( $product );
			if ( '' !== $html ) {
				echo '<div class="sz-stock-progress-bar">';
				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside module method
				echo '</div>';
				return;
			}
		}

		$icon_map  = array( 'fire' => '🔥', 'clock' => '⏰', 'alert' => '⚠️', 'none' => '' );
		$icon_key  = $s['icon_preset'] ?? 'fire';
		$icon      = array_key_exists( $icon_key, $icon_map ) ? $icon_map[ $icon_key ] : '🔥';
		$show_icon = 'yes' === ( $s['show_icon'] ?? 'yes' );

		$raw_msg = ( isset( $s['low_stock_message'] ) && '' !== $s['low_stock_message'] )
			? $s['low_stock_message']
			: esc_html__( 'Hurry! Only {stock} left in stock', 'storzen' );

		$message = wp_kses(
			str_replace( '{stock}', '<strong>' . esc_html( (string) $stock ) . '</strong>', esc_html( $raw_msg ) ),
			array( 'strong' => array() )
		);

		$max_stock = max( 1, (int) ( $s['max_stock_for_bar'] ?? 50 ) );
		$pct       = min( 100, max( 5, round( ( $stock / $max_stock ) * 100, 2 ) ) );

		echo '<div class="sz-stock-progress-bar">';
		echo '<div class="sz-spb__message">';
		if ( $show_icon && '' !== $icon ) {
			printf( '<span class="sz-spb__icon" aria-hidden="true">%s</span>', esc_html( $icon ) );
		}
		echo $message; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitised via wp_kses above
		echo '</div>';
		printf(
			'<div class="sz-spb__track" role="progressbar" aria-valuenow="%1$d" aria-valuemin="0" aria-valuemax="%2$d" aria-label="%3$s"><div class="sz-spb__fill" style="width:%4$s%%"></div></div>',
			absint( $stock ),   // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- absint() sanitises integer for numeric printf specifier %d
			absint( $max_stock ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- absint() sanitises integer for numeric printf specifier %d
			/* translators: %d: remaining stock quantity */
			esc_attr( sprintf( __( '%d items remaining', 'storzen' ), $stock ) ),
			esc_attr( number_format( $pct, 2 ) )
		);
		echo '</div>';
	}
}

// ── Widget 4: Product Badges ─────────────────────────────────────────────────

class Storzen_Product_Badges_Widget extends Widget_Base {

	use Storzen_Product_Part_Helpers;

	public function get_name()       { return 'storzen-product-badges'; }
	public function get_title()      { return esc_html__( 'Product Badges', 'storzen' ); }
	public function get_icon()       { return 'eicon-price-list'; }
	public function get_categories() { return array( 'storzen-product-details' ); }
	public function get_keywords()   { return array( 'badge', 'sale', 'new', 'hot', 'label', 'tag', 'storzen' ); }

	protected function register_controls() {

		$this->start_controls_section( 'section_badges_content', array(
			'label' => esc_html__( 'Product Badges', 'storzen' ),
			'tab'   => Controls_Manager::TAB_CONTENT,
		) );

		$this->add_control( 'badges_info', array(
			'type' => Controls_Manager::RAW_HTML,
			'raw'  => sprintf(
				'<div style="font-size:12px;line-height:1.6;color:#555;background:#f0f6ff;padding:10px 12px;border-radius:4px;border-left:3px solid #5b9bd5;">%s</div>',
				esc_html__( 'When the Sale Badge module is active, this widget uses module settings. Toggles below control which badge types appear.', 'storzen' )
			),
		) );

		$this->add_control( 'show_sale', array(
			'label'        => esc_html__( 'Sale Badge', 'storzen' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => 'yes',
			'return_value' => 'yes',
		) );

		$this->add_control( 'show_discount_pct', array(
			'label'        => esc_html__( 'Show Discount %', 'storzen' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => 'yes',
			'return_value' => 'yes',
			'condition'    => array( 'show_sale' => 'yes' ),
		) );

		$this->add_control( 'show_new', array(
			'label'        => esc_html__( 'New Badge', 'storzen' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => 'yes',
			'return_value' => 'yes',
		) );

		$this->add_control( 'new_days', array(
			'label'     => esc_html__( 'New Badge Days', 'storzen' ),
			'type'      => Controls_Manager::NUMBER,
			'default'   => 30,
			'min'       => 1,
			'max'       => 365,
			'condition' => array( 'show_new' => 'yes' ),
		) );

		$this->add_control( 'show_hot', array(
			'label'        => esc_html__( 'Hot Badge', 'storzen' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => 'yes',
			'return_value' => 'yes',
		) );

		$this->add_control( 'show_out_of_stock', array(
			'label'        => esc_html__( 'Out of Stock Badge', 'storzen' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => 'yes',
			'return_value' => 'yes',
		) );

		$this->add_control( 'badge_layout', array(
			'label'   => esc_html__( 'Layout', 'storzen' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'row',
			'options' => array(
				'row'    => esc_html__( 'Horizontal', 'storzen' ),
				'column' => esc_html__( 'Vertical Stack', 'storzen' ),
			),
		) );

		$this->end_controls_section();

		$this->start_controls_section( 'section_badges_style', array(
			'label' => esc_html__( 'Badge Style', 'storzen' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		) );

		$this->add_control( 'badge_style', array(
			'label'   => esc_html__( 'Shape', 'storzen' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'rounded',
			'options' => array(
				'rounded' => esc_html__( 'Rounded', 'storzen' ),
				'pill'    => esc_html__( 'Pill', 'storzen' ),
				'square'  => esc_html__( 'Square', 'storzen' ),
			),
		) );

		$this->add_group_control( Group_Control_Typography::get_type(), array(
			'name'     => 'badge_typography',
			'selector' => '{{WRAPPER}} .sz-badge',
		) );

		$this->add_responsive_control( 'badge_padding', array(
			'label'      => esc_html__( 'Padding', 'storzen' ),
			'type'       => Controls_Manager::DIMENSIONS,
			'size_units' => array( 'px', 'em' ),
			'default'    => array( 'top' => '4', 'right' => '10', 'bottom' => '4', 'left' => '10', 'unit' => 'px' ),
			'selectors'  => array( '{{WRAPPER}} .sz-badge' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
		) );

		$this->add_control( 'gap', array(
			'label'      => esc_html__( 'Gap', 'storzen' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'default'    => array( 'unit' => 'px', 'size' => 6 ),
			'selectors'  => array( '{{WRAPPER}} .sz-badge-wrap' => 'gap: {{SIZE}}{{UNIT}};' ),
		) );

		$this->end_controls_section();
	}

	protected function render() {

		if ( $this->szp_maybe_placeholder( esc_html__( 'Product Badges — visible on a single product page.', 'storzen' ) ) ) {
			return;
		}

		$product = $this->szp_get_loop_product();
		if ( ! $product ) {
			return;
		}

		$s      = $this->get_settings_for_display();
		$layout = in_array( $s['badge_layout'] ?? 'row', array( 'row', 'column' ), true )
			? $s['badge_layout'] : 'row';
		$style  = sanitize_key( $s['badge_style'] ?? 'rounded' );

		if ( class_exists( 'Storzen_Module_Sale_Badge' )
			&& method_exists( 'Storzen_Module_Sale_Badge', 'render_badges' ) ) {
			echo '<div class="sz-product-badges-widget sz-badge-layout-' . esc_attr( $layout ) . '">';
			$this->szp_setup_global_product();
			do_action( 'storzen_shop_card_badges', $product );
			echo '</div>';
			return;
		}

		$badges = array();

		if ( 'yes' === ( $s['show_sale'] ?? 'yes' ) && $product->is_on_sale() ) {
			$label = __( 'Sale', 'storzen' );
			if ( 'yes' === ( $s['show_discount_pct'] ?? 'yes' ) ) {
				$regular = (float) $product->get_regular_price();
				$sale    = (float) $product->get_sale_price();
				if ( $regular > 0 && $sale > 0 && $sale < $regular ) {
					$pct = (int) round( ( ( $regular - $sale ) / $regular ) * 100 );
					/* translators: %d: discount percentage */
					$label = sprintf( __( '-%d%%', 'storzen' ), $pct );
				}
			}
			$badges[] = array( 'type' => 'sale', 'label' => $label );
		}

		if ( 'yes' === ( $s['show_out_of_stock'] ?? 'yes' ) && ! $product->is_in_stock() ) {
			$badges[] = array( 'type' => 'out', 'label' => __( 'Out of Stock', 'storzen' ) );
		}

		if ( 'yes' === ( $s['show_new'] ?? 'yes' ) && $product->is_in_stock() ) {
			$new_days  = max( 1, (int) ( $s['new_days'] ?? 30 ) );
			$date_obj  = get_post_datetime( $product->get_id() );
			if ( $date_obj ) {
				$age = ( time() - $date_obj->getTimestamp() ) / DAY_IN_SECONDS;
				if ( $age <= $new_days ) {
					$badges[] = array( 'type' => 'new', 'label' => __( 'New', 'storzen' ) );
				}
			}
		}

		if ( 'yes' === ( $s['show_hot'] ?? 'yes' ) && $product->is_in_stock() ) {
			$hot_ids = get_transient( 'storzen_hot_products' );
			if ( false === $hot_ids ) {
				// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				$q       = new \WC_Product_Query( array( 'limit' => 10, 'orderby' => 'total_sales', 'order' => 'DESC', 'return' => 'ids', 'status' => 'publish' ) );
				// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				$hot_ids = array_map( 'absint', $q->get_products() );
				set_transient( 'storzen_hot_products', $hot_ids, DAY_IN_SECONDS );
			}
			if ( in_array( $product->get_id(), (array) $hot_ids, true ) ) {
				$badges[] = array( 'type' => 'hot', 'label' => __( 'Hot', 'storzen' ) );
			}
		}

		if ( empty( $badges ) ) {
			return;
		}

		printf(
			'<div class="sz-product-badges-widget sz-badge-wrap sz-badge-style-%s sz-badge-layout-%s">',
			esc_attr( $style ),
			esc_attr( $layout )
		);
		foreach ( $badges as $badge ) {
			printf(
				'<span class="sz-badge sz-badge--%s">%s</span>',
				esc_attr( $badge['type'] ),
				esc_html( $badge['label'] )
			);
		}
		echo '</div>';
	}
}
