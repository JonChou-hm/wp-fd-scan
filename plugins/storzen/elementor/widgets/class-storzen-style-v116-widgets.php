<?php
/**
 * Storzen v1.1.6 — New Widgets
 *
 * 1. Storzen_Recently_Viewed_Widget
 *    Category:  storzen-product-details / storzen (shop)
 *    Toggle:    recently_viewed_widget
 *    Purpose:   Elementor widget showing recently viewed products
 *               from cookie storage. Zero database writes.
 *
 * @package storzen
 * @since   1.1.6
 */

namespace Elementor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recently Viewed Products Elementor Widget.
 *
 * Reads recently viewed product IDs from a browser cookie
 * (set by the Recently Viewed module JS) and renders them
 * as a product strip/grid. Falls back gracefully when no
 * products have been viewed yet.
 *
 * Category:   storzen-product-details
 * Toggle key: recently_viewed_widget
 *
 * @since 1.1.6
 */
class Storzen_Recently_Viewed_Widget extends Widget_Base {

	use Storzen_Product_Part_Helpers;

	public function get_name()       { return 'storzen-recently-viewed'; }
	public function get_title()      { return esc_html__( 'Recently Viewed', 'storzen' ); }
	public function get_icon()       { return 'eicon-history'; }
	public function get_categories() { return array( 'storzen-product-details', 'storzen' ); }
	public function get_keywords()   { return array( 'recently', 'viewed', 'history', 'products', 'storzen' ); }

	protected function register_controls() {

		// ── Content ───────────────────────────────────────────────────────────

		$this->start_controls_section( 'sec_rv_content', array(
			'label' => esc_html__( 'Recently Viewed', 'storzen' ),
			'tab'   => Controls_Manager::TAB_CONTENT,
		) );

		$this->add_control( 'section_title', array(
			'label'   => esc_html__( 'Section Title', 'storzen' ),
			'type'    => Controls_Manager::TEXT,
			'default' => esc_html__( 'Recently Viewed', 'storzen' ),
		) );

		$this->add_control( 'title_tag', array(
			'label'   => esc_html__( 'Title HTML Tag', 'storzen' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'h3',
			'options' => array(
				'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4',
				'h5' => 'H5', 'h6' => 'H6', 'p'  => 'p',
			),
		) );

		$this->add_control( 'max_products', array(
			'label'   => esc_html__( 'Max Products', 'storzen' ),
			'type'    => Controls_Manager::SELECT,
			'default' => '6',
			'options' => array( '4' => '4', '6' => '6', '8' => '8', '12' => '12' ),
		) );

		$this->add_control( 'exclude_current', array(
			'label'        => esc_html__( 'Exclude Current Product', 'storzen' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => 'yes',
			'return_value' => 'yes',
		) );

		$this->add_control( 'layout', array(
			'label'   => esc_html__( 'Layout', 'storzen' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'scroll',
			'options' => array(
				'scroll' => esc_html__( 'Horizontal Scroll Strip', 'storzen' ),
				'grid'   => esc_html__( 'Grid', 'storzen' ),
			),
		) );

		$this->add_responsive_control( 'columns', array(
			'label'          => esc_html__( 'Grid Columns', 'storzen' ),
			'type'           => Controls_Manager::SELECT,
			'default'        => '4',
			'tablet_default' => '3',
			'mobile_default' => '2',
			'options'        => array( '2' => '2', '3' => '3', '4' => '4', '5' => '5', '6' => '6' ),
			'selectors'      => array(
				'{{WRAPPER}} .sz-rv-grid' => 'grid-template-columns: repeat({{VALUE}}, 1fr);',
			),
			'condition'      => array( 'layout' => 'grid' ),
		) );

		$this->add_control( 'show_price', array(
			'label'        => esc_html__( 'Show Price', 'storzen' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => 'yes',
			'return_value' => 'yes',
		) );

		$this->add_control( 'show_atc', array(
			'label'        => esc_html__( 'Show Add to Cart', 'storzen' ),
			'type'         => Controls_Manager::SWITCHER,
			'default'      => 'yes',
			'return_value' => 'yes',
		) );

		$this->add_control( 'empty_message', array(
			'label'   => esc_html__( 'Empty State Message', 'storzen' ),
			'type'    => Controls_Manager::TEXT,
			'default' => '',
			'placeholder' => esc_html__( 'No recently viewed products. Leave blank to hide widget.', 'storzen' ),
		) );

		$this->end_controls_section();

		// ── Style ─────────────────────────────────────────────────────────────

		$this->start_controls_section( 'sec_rv_style', array(
			'label' => esc_html__( 'Style', 'storzen' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		) );

		$this->add_control( 'title_color', array(
			'label'     => esc_html__( 'Title Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#111827',
			'selectors' => array( '{{WRAPPER}} .sz-rv-title' => 'color: {{VALUE}};' ),
		) );

		$this->add_group_control( Group_Control_Typography::get_type(), array(
			'name'     => 'title_typography',
			'selector' => '{{WRAPPER}} .sz-rv-title',
		) );

		$this->add_control( 'product_name_color', array(
			'label'     => esc_html__( 'Product Name Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#111827',
			'selectors' => array( '{{WRAPPER}} .sz-rv-item__name' => 'color: {{VALUE}};' ),
		) );

		$this->add_control( 'price_color', array(
			'label'     => esc_html__( 'Price Color', 'storzen' ),
			'type'      => Controls_Manager::COLOR,
			'default'   => '#374151',
			'selectors' => array( '{{WRAPPER}} .sz-rv-item__price' => 'color: {{VALUE}};' ),
		) );

		$this->add_responsive_control( 'item_width', array(
			'label'      => esc_html__( 'Item Width (scroll mode)', 'storzen' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'range'      => array( 'px' => array( 'min' => 100, 'max' => 300 ) ),
			'default'    => array( 'unit' => 'px', 'size' => 160 ),
			'selectors'  => array( '{{WRAPPER}} .sz-rv-item' => 'min-width: {{SIZE}}{{UNIT}}; max-width: {{SIZE}}{{UNIT}};' ),
			'condition'  => array( 'layout' => 'scroll' ),
		) );

		$this->add_responsive_control( 'gap', array(
			'label'      => esc_html__( 'Gap', 'storzen' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => array( 'px' ),
			'default'    => array( 'unit' => 'px', 'size' => 16 ),
			'selectors'  => array(
				'{{WRAPPER}} .sz-rv-scroll' => 'gap: {{SIZE}}{{UNIT}};',
				'{{WRAPPER}} .sz-rv-grid'   => 'gap: {{SIZE}}{{UNIT}};',
			),
		) );

		$this->end_controls_section();
	}

	protected function render() {

		$s            = $this->get_settings_for_display();
		$max          = (int) ( $s['max_products'] ?? 6 );
		$excl_current = 'yes' === ( $s['exclude_current'] ?? 'yes' );
		$layout       = $s['layout'] ?? 'scroll';
		$show_price   = 'yes' === ( $s['show_price'] ?? 'yes' );
		$show_atc     = 'yes' === ( $s['show_atc'] ?? 'yes' );
		$title        = trim( (string) ( $s['section_title'] ?? '' ) );
		$tag          = in_array( $s['title_tag'] ?? 'h3', array( 'h2','h3','h4','h5','h6','p' ), true )
			? $s['title_tag'] : 'h3';
		$empty_msg    = trim( (string) ( $s['empty_message'] ?? '' ) );

		$current_id = get_the_ID();

		// ── In Elementor editor: show placeholder strip ───────────────────────
		$is_editor = ( ! empty( \Elementor\Plugin::$instance->editor )
			&& method_exists( \Elementor\Plugin::$instance->editor, 'is_edit_mode' )
			&& \Elementor\Plugin::$instance->editor->is_edit_mode() )
		|| ( ! empty( \Elementor\Plugin::$instance->preview )
			&& method_exists( \Elementor\Plugin::$instance->preview, 'is_preview_mode' )
			&& \Elementor\Plugin::$instance->preview->is_preview_mode() );

		if ( $is_editor ) {
			// Show 4 placeholder cards in editor
			if ( $title !== '' ) {
				printf( '<%1$s class="sz-rv-title">%2$s</%1$s>', esc_attr( $tag ), esc_html( $title ) );
			}
			echo '<div class="sz-rv-wrap sz-rv-' . esc_attr( $layout ) . '">';
			echo '<div class="' . ( 'grid' === $layout ? 'sz-rv-grid' : 'sz-rv-scroll' ) . '">';
			for ( $i = 0; $i < 4; $i++ ) {
				echo '<div class="sz-rv-item sz-rv-item--placeholder">';
				echo '<div class="sz-rv-item__img sz-rv-placeholder-img"></div>';
				echo '<div class="sz-rv-item__name sz-rv-placeholder-text"></div>';
				if ( $show_price ) { echo '<div class="sz-rv-item__price sz-rv-placeholder-text sz-rv-placeholder-text--short"></div>'; }
				echo '</div>';
			}
			echo '</div></div>';
			return;
		}

		// ── Live render: read cookie IDs ──────────────────────────────────────
		$cookie_name = 'storzen_recently_viewed';
		$ids         = array();

		if ( isset( $_COOKIE[ $cookie_name ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$raw = sanitize_text_field( wp_unslash( $_COOKIE[ $cookie_name ] ) );
			$ids = array_filter( array_map( 'absint', explode( ',', $raw ) ) );
		}

		if ( $excl_current && $current_id ) {
			$ids = array_diff( $ids, array( (int) $current_id ) );
		}

		$ids = array_slice( array_values( $ids ), 0, $max );

		if ( empty( $ids ) ) {
			if ( $empty_msg !== '' ) {
				printf( '<p class="sz-rv-empty">%s</p>', esc_html( $empty_msg ) );
			}
			return;
		}

		// ── Query products ────────────────────────────────────────────────────
		$products = wc_get_products( array(
			'include' => $ids,
			'limit'   => $max,
			'status'  => 'publish',
			'return'  => 'objects',
		) );

		if ( empty( $products ) ) {
			return;
		}

		// Keep original view order
		$keyed = array();
		foreach ( $products as $p ) { $keyed[ $p->get_id() ] = $p; }
		$ordered = array();
		foreach ( $ids as $id ) {
			if ( isset( $keyed[ $id ] ) ) { $ordered[] = $keyed[ $id ]; }
		}

		if ( $title !== '' ) {
			printf( '<%1$s class="sz-rv-title">%2$s</%1$s>', esc_attr( $tag ), esc_html( $title ) );
		}

		$wrap_class  = 'grid' === $layout ? 'sz-rv-grid' : 'sz-rv-scroll';
		echo '<div class="sz-rv-wrap sz-rv-' . esc_attr( $layout ) . '"><div class="' . esc_attr( $wrap_class ) . '">';

		foreach ( $ordered as $product ) {
			$pid      = $product->get_id();
			$img_id   = $product->get_image_id();
			$img_html = $img_id
				? wp_get_attachment_image( $img_id, 'woocommerce_thumbnail', false, array( 'class' => 'sz-rv-item__thumb', 'loading' => 'lazy' ) )
				: wc_placeholder_img( 'woocommerce_thumbnail' );

			echo '<div class="sz-rv-item">';
			printf( '<a href="%s" class="sz-rv-item__link">%s</a>', esc_url( get_permalink( $pid ) ), wp_kses_post( $img_html ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses_post() applied
			printf( '<a href="%s" class="sz-rv-item__name">%s</a>', esc_url( get_permalink( $pid ) ), esc_html( $product->get_name() ) );
			if ( $show_price ) {
				echo '<div class="sz-rv-item__price">';
				echo wp_kses_post( $product->get_price_html() );
				echo '</div>';
			}
				if ( $show_atc && $product->is_purchasable() && $product->is_in_stock() ) {
					$product_type           = $product->get_type();
					$is_ajax_add_to_cart    = $product->is_type( 'simple' ) && $product->supports( 'ajax_add_to_cart' );
					$button_classes         = array(
						'button',
						'sz-rv-item__atc',
						'product_type_' . sanitize_html_class( $product_type ),
					);
					$button_attributes      = '';
					if ( $is_ajax_add_to_cart ) {
						$button_classes[]    = 'add_to_cart_button';
						$button_classes[]    = 'ajax_add_to_cart';
						$button_attributes = sprintf( ' data-quantity="1" data-product_id="%d"', (int) $pid );
					}
					printf(
						'<a href="%1$s" class="%2$s"%3$s rel="nofollow">%4$s</a>',
						esc_url( $product->add_to_cart_url() ),
						esc_attr( implode( ' ', $button_classes ) ),
						$button_attributes, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed attribute fragment contains only a sanitized integer.
						esc_html( $product->add_to_cart_text() )
					);
			}
			echo '</div>';
		}

		echo '</div></div>';
	}
}
