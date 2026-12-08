<?php
/**
 * Storzen v1.1.5 — New Widgets
 *
 * 1. Storzen_Product_Share_Buttons_Widget  — Toggle: product_share_buttons
 * 2. Storzen_WC_Notices_Widget             — Toggle: wc_notices_widget
 *
 * @package storzen
 * @since   1.1.5
 */
namespace Elementor;
if ( ! defined( 'ABSPATH' ) ) { exit; }

// ── Widget 1: Product Share Buttons ──────────────────────────────────────────
class Storzen_Product_Share_Buttons_Widget extends Widget_Base {
	use Storzen_Product_Part_Helpers;
	public function get_name()       { return 'storzen-product-share-buttons'; }
	public function get_title()      { return esc_html__( 'Share Buttons', 'storzen' ); }
	public function get_icon()       { return 'eicon-social-icons'; }
	public function get_categories() { return array( 'storzen-product-details' ); }
	public function get_keywords()   { return array( 'share', 'social', 'facebook', 'whatsapp', 'twitter', 'pinterest', 'storzen' ); }
	public function get_script_depends() { return array( 'storzen-share-buttons' ); }

	protected function register_controls() {
		$this->start_controls_section( 'sec_platforms', array(
			'label' => esc_html__( 'Platforms', 'storzen' ),
			'tab'   => Controls_Manager::TAB_CONTENT,
		) );
		foreach ( array(
			'facebook'  => array( 'label' => 'Facebook',    'default' => 'yes' ),
			'twitter'   => array( 'label' => 'X (Twitter)', 'default' => 'yes' ),
			'whatsapp'  => array( 'label' => 'WhatsApp',    'default' => 'yes' ),
			'pinterest' => array( 'label' => 'Pinterest',   'default' => 'yes' ),
			'email'     => array( 'label' => 'Email',       'default' => 'yes' ),
			'copy_link' => array( 'label' => 'Copy Link',   'default' => 'yes' ),
		) as $key => $cfg ) {
			$this->add_control( 'show_' . $key, array(
				'label' => esc_html( $cfg['label'] ), 'type' => Controls_Manager::SWITCHER,
				'default' => $cfg['default'], 'return_value' => 'yes',
			) );
		}
		$this->add_control( 'share_label', array(
			'label'     => esc_html__( 'Section Label', 'storzen' ),
			'type'      => Controls_Manager::TEXT,
			'default'   => esc_html__( 'Share:', 'storzen' ),
			'separator' => 'before',
		) );
		$this->add_control( 'copy_link_text', array(
			'label'     => esc_html__( 'Copy Link Label', 'storzen' ),
			'type'      => Controls_Manager::TEXT,
			'default'   => esc_html__( 'Copy Link', 'storzen' ),
			'condition' => array( 'show_copy_link' => 'yes' ),
		) );
		$this->add_control( 'copied_text', array(
			'label'     => esc_html__( 'Copied! Label', 'storzen' ),
			'type'      => Controls_Manager::TEXT,
			'default'   => esc_html__( 'Copied!', 'storzen' ),
			'condition' => array( 'show_copy_link' => 'yes' ),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'sec_layout', array(
			'label' => esc_html__( 'Layout', 'storzen' ),
			'tab'   => Controls_Manager::TAB_CONTENT,
		) );
		$this->add_control( 'btn_style', array(
			'label'   => esc_html__( 'Button Style', 'storzen' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'icon_label',
			'options' => array(
				'icon_only'  => esc_html__( 'Icon Only', 'storzen' ),
				'icon_label' => esc_html__( 'Icon + Label', 'storzen' ),
				'label_only' => esc_html__( 'Label Only', 'storzen' ),
			),
		) );
		$this->add_control( 'btn_shape', array(
			'label'   => esc_html__( 'Shape', 'storzen' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'rounded',
			'options' => array(
				'circle'  => esc_html__( 'Circle', 'storzen' ),
				'rounded' => esc_html__( 'Rounded', 'storzen' ),
				'square'  => esc_html__( 'Square', 'storzen' ),
			),
		) );
		$this->add_control( 'color_scheme', array(
			'label'   => esc_html__( 'Color Scheme', 'storzen' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'brand',
			'options' => array(
				'brand'  => esc_html__( 'Brand Colors', 'storzen' ),
				'custom' => esc_html__( 'Custom', 'storzen' ),
			),
		) );
		$this->add_responsive_control( 'align', array(
			'label'   => esc_html__( 'Alignment', 'storzen' ),
			'type'    => Controls_Manager::CHOOSE,
			'options' => array(
				'flex-start' => array( 'title' => esc_html__( 'Left', 'storzen' ),   'icon' => 'eicon-text-align-left' ),
				'center'     => array( 'title' => esc_html__( 'Center', 'storzen' ), 'icon' => 'eicon-text-align-center' ),
				'flex-end'   => array( 'title' => esc_html__( 'Right', 'storzen' ),  'icon' => 'eicon-text-align-right' ),
			),
			'default'   => 'flex-start',
			'selectors' => array( '{{WRAPPER}} .sz-share-buttons' => 'justify-content: {{VALUE}};' ),
		) );
		$this->add_responsive_control( 'gap', array(
			'label'      => esc_html__( 'Gap', 'storzen' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'default'    => array( 'unit' => 'px', 'size' => 8 ),
			'selectors'  => array( '{{WRAPPER}} .sz-share-buttons' => 'gap: {{SIZE}}{{UNIT}};' ),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'sec_style', array(
			'label' => esc_html__( 'Button Style', 'storzen' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		) );
		$this->add_control( 'custom_bg', array(
			'label'     => esc_html__( 'Background', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#f3f4f6',
			'condition' => array( 'color_scheme' => 'custom' ),
			'selectors' => array( '{{WRAPPER}} .sz-share-btn' => 'background-color: {{VALUE}};' ),
		) );
		$this->add_control( 'custom_color', array(
			'label'     => esc_html__( 'Icon / Text Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#374151',
			'condition' => array( 'color_scheme' => 'custom' ),
			'selectors' => array(
				'{{WRAPPER}} .sz-share-btn'     => 'color: {{VALUE}};',
				'{{WRAPPER}} .sz-share-btn svg' => 'fill: {{VALUE}};',
			),
		) );
		$this->add_responsive_control( 'icon_size', array(
			'label'      => esc_html__( 'Icon Size', 'storzen' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'default'    => array( 'unit' => 'px', 'size' => 18 ),
			'selectors'  => array(
				'{{WRAPPER}} .sz-share-btn svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
			),
		) );
		$this->add_responsive_control( 'btn_padding', array(
			'label'      => esc_html__( 'Padding', 'storzen' ),
			'type'       => Controls_Manager::DIMENSIONS,
			'size_units' => array( 'px', 'em' ),
			'default'    => array( 'top' => '8', 'right' => '14', 'bottom' => '8', 'left' => '14', 'unit' => 'px' ),
			'selectors'  => array( '{{WRAPPER}} .sz-share-btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
		) );
		$this->add_group_control( Group_Control_Typography::get_type(), array(
			'name'     => 'btn_typography',
			'selector' => '{{WRAPPER}} .sz-share-btn',
		) );
		$this->add_control( 'label_color', array(
			'label'     => esc_html__( 'Section Label Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#6b7280',
			'selectors' => array( '{{WRAPPER}} .sz-share-label' => 'color: {{VALUE}};' ),
		) );
		$this->end_controls_section();
	}

	protected function render() {
		if ( $this->szp_maybe_placeholder( esc_html__( 'Share Buttons — visible on a single product page.', 'storzen' ) ) ) {
			return;
		}
		$product = $this->szp_get_loop_product();
		if ( ! $product ) { return; }

		$s          = $this->get_settings_for_display();
		$url        = rawurlencode( get_permalink( $product->get_id() ) );
		$title      = rawurlencode( $product->get_name() );
		$img        = rawurlencode( wp_get_attachment_url( $product->get_image_id() ) ?: '' );
		$btn_style  = $s['btn_style']    ?? 'icon_label';
		$btn_shape  = $s['btn_shape']    ?? 'rounded';
		$color_sch  = $s['color_scheme'] ?? 'brand';
		$lbl        = trim( (string) ( $s['share_label'] ?? '' ) );
		$copy_text  = esc_html( $s['copy_link_text'] ?? __( 'Copy Link', 'storzen' ) );
		$copied_txt = esc_attr( $s['copied_text']    ?? __( 'Copied!', 'storzen' ) );

		$platforms = array(
			'facebook'  => array( 'href' => 'https://www.facebook.com/sharer/sharer.php?u=' . $url, 'label' => __( 'Facebook', 'storzen' ), 'color' => '#1877f2',
				'svg' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>' ),
			'twitter'   => array( 'href' => 'https://twitter.com/intent/tweet?url=' . $url . '&text=' . $title, 'label' => __( 'X', 'storzen' ), 'color' => '#000000',
				'svg' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>' ),
			'whatsapp'  => array( 'href' => 'https://wa.me/?text=' . $title . '%20' . $url, 'label' => __( 'WhatsApp', 'storzen' ), 'color' => '#25d366',
				'svg' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/></svg>' ),
			'pinterest' => array( 'href' => 'https://pinterest.com/pin/create/button/?url=' . $url . '&media=' . $img . '&description=' . $title, 'label' => __( 'Pinterest', 'storzen' ), 'color' => '#e60023',
				'svg' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 0C5.373 0 0 5.373 0 12c0 5.084 3.163 9.426 7.627 11.174-.105-.949-.2-2.405.042-3.441.218-.937 1.407-5.965 1.407-5.965s-.359-.719-.359-1.782c0-1.668.967-2.914 2.171-2.914 1.023 0 1.518.769 1.518 1.69 0 1.029-.655 2.568-.994 3.995-.283 1.194.599 2.169 1.777 2.169 2.133 0 3.772-2.249 3.772-5.495 0-2.873-2.064-4.882-5.012-4.882-3.414 0-5.418 2.561-5.418 5.207 0 1.031.397 2.138.893 2.738a.36.36 0 0 1 .083.345l-.333 1.36c-.053.22-.174.267-.402.161-1.499-.698-2.436-2.889-2.436-4.649 0-3.785 2.75-7.262 7.929-7.262 4.163 0 7.398 2.967 7.398 6.931 0 4.136-2.607 7.464-6.227 7.464-1.216 0-2.359-.632-2.75-1.378l-.748 2.853c-.271 1.043-1.002 2.35-1.492 3.146C9.57 23.812 10.763 24 12 24c6.627 0 12-5.373 12-12S18.627 0 12 0z"/></svg>' ),
			'email'     => array( 'href' => 'mailto:?subject=' . $title . '&body=' . $url, 'label' => __( 'Email', 'storzen' ), 'color' => '#374151',
				'svg' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>' ),
		);

		echo '<div class="sz-share-wrap">';
		if ( $lbl !== '' ) {
			printf( '<span class="sz-share-label">%s</span>', esc_html( $lbl ) );
		}
		printf( '<div class="sz-share-buttons sz-share-shape-%s sz-share-style-%s sz-color-%s">',
			esc_attr( $btn_shape ), esc_attr( $btn_style ), esc_attr( $color_sch ) );

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
		// All variables below are built with esc_url/esc_attr/esc_html;
		// SVG strings are hardcoded constants.
		foreach ( $platforms as $key => $cfg ) {
			if ( 'yes' !== ( $s[ 'show_' . $key ] ?? 'yes' ) ) { continue; }
			$brand_style = ( 'brand' === $color_sch )
				? ' style="background-color:' . esc_attr( $cfg['color'] ) . ';color:#fff;"' : '';
			$inner = $cfg['svg'];
			if ( 'icon_only' !== $btn_style ) {
				$inner .= '<span class="sz-share-btn__label">' . esc_html( $cfg['label'] ) . '</span>';
			}
			echo '<a href="' . esc_url( $cfg['href'] ) . '"'
				. $brand_style
				. ' class="sz-share-btn sz-share-btn--' . esc_attr( $key ) . '"'
				. ' target="_blank" rel="noopener noreferrer"'
				. ' aria-label="' . esc_attr( $cfg['label'] ) . '">'
				. $inner
				. '</a>';
		}

		if ( 'yes' === ( $s['show_copy_link'] ?? 'yes' ) ) {
			$copy_svg  = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>';
			$copy_inner = $copy_svg;
			if ( 'icon_only' !== $btn_style ) {
				$copy_inner .= '<span class="sz-share-btn__label">' . $copy_text . '</span>';
			}
			echo '<button type="button"'
				. ' class="sz-share-btn sz-share-btn--copy-link"'
				. ' data-url="' . esc_url( get_permalink( $product->get_id() ) ) . '"'
				. ' data-copied="' . $copied_txt . '"'
				. ' aria-label="' . esc_attr__( 'Copy product link', 'storzen' ) . '">'
				. $copy_inner
				. '</button>';
		}

		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div></div>';
	}
}

// ── Widget 2: WooCommerce Notices ─────────────────────────────────────────────
class Storzen_WC_Notices_Widget extends Widget_Base {
	use Storzen_Cart_Widget_Helpers;
	public function get_name()       { return 'storzen-wc-notices'; }
	public function get_title()      { return esc_html__( 'WC Notices', 'storzen' ); }
	public function get_icon()       { return 'eicon-info-box'; }
	public function get_categories() { return array( 'storzen-cart' ); }
	public function get_keywords()   { return array( 'notices', 'messages', 'alerts', 'woocommerce', 'cart', 'checkout', 'storzen' ); }

	protected function register_controls() {
		$this->start_controls_section( 'sec_notices', array(
			'label' => esc_html__( 'Notices', 'storzen' ),
			'tab'   => Controls_Manager::TAB_CONTENT,
		) );
		$this->add_control( 'notices_info', array(
			'type' => Controls_Manager::RAW_HTML,
			'raw'  => '<div style="font-size:12px;line-height:1.6;color:#555;background:#f0f6ff;padding:10px 12px;border-radius:4px;border-left:3px solid #5b9bd5;">'
				. esc_html__( 'Place this widget at the TOP of your cart or checkout Elementor template so WooCommerce notices appear in the correct position.', 'storzen' )
				. '</div>',
		) );
		foreach ( array( 'success' => 'Success', 'error' => 'Error', 'notice' => 'Info / Notice' ) as $key => $lbl ) {
			$this->add_control( 'show_' . $key, array(
				'label' => esc_html( $lbl ), 'type' => Controls_Manager::SWITCHER,
				'default' => 'yes', 'return_value' => 'yes',
			) );
		}
		$this->end_controls_section();

		$this->start_controls_section( 'sec_style', array(
			'label' => esc_html__( 'Style', 'storzen' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		) );
		foreach ( array(
			'success' => array( 'bg' => '#f0fdf4', 'color' => '#166534', 'sel' => '.woocommerce-message' ),
			'error'   => array( 'bg' => '#fef2f2', 'color' => '#991b1b', 'sel' => '.woocommerce-error'   ),
			'info'    => array( 'bg' => '#eff6ff', 'color' => '#1e40af', 'sel' => '.woocommerce-info'    ),
		) as $type => $cfg ) {
			$this->add_control( $type . '_bg', array(
				'label' => esc_html( ucfirst( $type ) . ' Background' ), 'type' => Controls_Manager::COLOR,
				'default' => $cfg['bg'],
				'selectors' => array( '{{WRAPPER}} .sz-wc-notices ' . $cfg['sel'] => 'background-color: {{VALUE}};' ),
			) );
			$this->add_control( $type . '_color', array(
				'label' => esc_html( ucfirst( $type ) . ' Text Color' ), 'type' => Controls_Manager::COLOR,
				'default' => $cfg['color'],
				'selectors' => array( '{{WRAPPER}} .sz-wc-notices ' . $cfg['sel'] => 'color: {{VALUE}};' ),
			) );
		}
		$this->add_control( 'notice_radius', array(
			'label'      => esc_html__( 'Border Radius', 'storzen' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'default'    => array( 'unit' => 'px', 'size' => 6 ),
			'selectors'  => array(
				'{{WRAPPER}} .sz-wc-notices .woocommerce-message,
				 {{WRAPPER}} .sz-wc-notices .woocommerce-error,
				 {{WRAPPER}} .sz-wc-notices .woocommerce-info' => 'border-radius: {{SIZE}}{{UNIT}};',
			),
		) );
		$this->add_group_control( Group_Control_Typography::get_type(), array(
			'name'     => 'notice_typography',
			'selector' => '{{WRAPPER}} .sz-wc-notices .woocommerce-message,
			               {{WRAPPER}} .sz-wc-notices .woocommerce-error,
			               {{WRAPPER}} .sz-wc-notices .woocommerce-info',
		) );
		$this->end_controls_section();
	}

	protected function render() {
		if ( ! function_exists( 'wc_print_notices' ) ) {
			if ( $this->szp_cart_maybe_placeholder( esc_html__( 'WC Notices — requires WooCommerce.', 'storzen' ) ) ) { return; }
			return;
		}
		$pl = \Elementor\Plugin::$instance;
		$is_editor = ( ! empty( $pl->editor  ) && method_exists( $pl->editor,  'is_edit_mode'    ) && $pl->editor->is_edit_mode() )
		          || ( ! empty( $pl->preview ) && method_exists( $pl->preview, 'is_preview_mode' ) && $pl->preview->is_preview_mode() );

		if ( $is_editor ) {
			echo '<div class="sz-wc-notices">';
			echo '<ul class="woocommerce-message" role="alert"><li>' . esc_html__( '✓ Success notice preview', 'storzen' ) . '</li></ul>';
			echo '<ul class="woocommerce-error"   role="alert"><li>' . esc_html__( '✕ Error notice preview', 'storzen' )   . '</li></ul>';
			echo '</div>';
			return;
		}

		$s = $this->get_settings_for_display();
		$remove = array(
			'success' => 'yes' !== ( $s['show_success'] ?? 'yes' ),
			'error'   => 'yes' !== ( $s['show_error']   ?? 'yes' ),
			'notice'  => 'yes' !== ( $s['show_notice']  ?? 'yes' ),
		);

		$saved = array();
		if ( in_array( true, $remove, true ) && WC()->session ) {
			$saved = wc_get_notices();
			foreach ( $remove as $type => $should_remove ) {
				if ( $should_remove ) { wc_clear_notices( $type ); }
			}
		}

		echo '<div class="sz-wc-notices">';
		wc_print_notices();
		echo '</div>';

		foreach ( $saved as $type => $notices ) {
			if ( isset( $remove[ $type ] ) && $remove[ $type ] ) {
				foreach ( $notices as $notice ) {
					wc_add_notice( $notice['notice'] ?? '', $type );
				}
			}
		}
	}
}
