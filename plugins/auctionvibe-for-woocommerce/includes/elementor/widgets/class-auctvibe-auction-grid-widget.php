<?php
/**
 * Elementor Widget — Auction Grid.
 * Displays a responsive grid of active auction products.
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/includes/elementor/widgets
 */

namespace Auctvibe\Elementor\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Auctvibe_Auction_Grid_Widget extends \Elementor\Widget_Base {


	public function get_name() {
		return 'auctvibe_auction_grid';
	}

	public function get_title() {
		return __( 'AuctionVibe Grid', 'auctionvibe-for-woocommerce' );
	}

	public function get_icon() {
		return 'eicon-gallery-grid';
	}

	public function get_categories() {
		return array( 'auctionvibe-for-woocommerce' );
	}

	public function get_keywords() {
		return array( 'auction', 'grid', 'products', 'bid', 'woocommerce' );
	}

	protected function register_controls() {

		// Content Section
		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Auction Grid Settings', 'auctionvibe-for-woocommerce' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'posts_per_page',
			array(
				'label'   => __( 'Number of Auctions', 'auctionvibe-for-woocommerce' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 6,
				'min'     => 1,
				'max'     => 24,
			)
		);

		$this->add_control(
			'columns',
			array(
				'label'   => __( 'Columns', 'auctionvibe-for-woocommerce' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '3',
				'options' => array(
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
			)
		);

		$this->add_control(
			'orderby',
			array(
				'label'   => __( 'Order By', 'auctionvibe-for-woocommerce' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'date',
				'options' => array(
					'date'  => __( 'Date', 'auctionvibe-for-woocommerce' ),
					'title' => __( 'Title', 'auctionvibe-for-woocommerce' ),
					'rand'  => __( 'Random', 'auctionvibe-for-woocommerce' ),
				),
			)
		);

		$this->add_control(
			'order',
			array(
				'label'   => __( 'Order', 'auctionvibe-for-woocommerce' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'DESC',
				'options' => array(
					'ASC'  => __( 'Ascending', 'auctionvibe-for-woocommerce' ),
					'DESC' => __( 'Descending', 'auctionvibe-for-woocommerce' ),
				),
			)
		);

		$this->end_controls_section();

		// Style Section
		$this->start_controls_section(
			'section_style',
			array(
				'label' => __( 'Card Style', 'auctionvibe-for-woocommerce' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'card_bg_color',
			array(
				'label'     => __( 'Card Background', 'auctionvibe-for-woocommerce' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} ul.products li.product' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_border_radius',
			array(
				'label'      => __( 'Border Radius', 'auctionvibe-for-woocommerce' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 30,
					),
				),
				'default'    => array(
					'size' => 8,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} ul.products li.product' => 'border-radius: {{SIZE}}{{UNIT}}; overflow: hidden;',
				),
			)
		);

		$this->add_control(
			'price_color',
			array(
				'label'     => __( 'Price/Bid Color', 'auctionvibe-for-woocommerce' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#1e40af',
				'selectors' => array(
					'{{WRAPPER}} .price, {{WRAPPER}} .auctvibe-bid-amount' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();

		if ( ! class_exists( 'WooCommerce' ) ) {
			echo '<p>' . esc_html__( 'WooCommerce is required for this widget.', 'auctionvibe-for-woocommerce' ) . '</p>';
			return;
		}

		// Render through the shared auctions shortcode so the widget shows the
		// active theme's default WooCommerce product card (image/placeholder,
		// title, price, add-to-cart) exactly like a native product grid.
		$shortcode = new \Auctvibe\AUCTVIBE_Shortcodes();
		$html      = $shortcode->render_auctions(
			array(
				'limit'   => (int) $settings['posts_per_page'],
				'columns' => (int) $settings['columns'],
				'status'  => 'active',
				'orderby' => $settings['orderby'],
				'order'   => $settings['order'],
			)
		);

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_auctions() returns escaped WooCommerce template markup.
	}
}
