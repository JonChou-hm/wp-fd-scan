<?php
/**
 * Testimonial Slider Elementor Widget.
 *
 * @package CRTS_Testimonial_Slider
 */

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Repeater;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Border;
use Elementor\Core\Kits\Documents\Tabs\Global_Typography;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CRTS_Testimonial_Widget
 */
class CRTS_Testimonial_Widget extends Widget_Base {

	/**
	 * Widget name (internal slug).
	 *
	 * @return string
	 */
	public function get_name() {
		return 'crts-testimonial-slider';
	}

	/**
	 * Widget display title.
	 *
	 * @return string
	 */
	public function get_title() {
		return esc_html__( 'Caresort Testimonial Slider for Elementor', 'caresort-testimonial-slider-for-elementor' );
	}

	/**
	 * Widget icon (Elementor icon font).
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-testimonial-carousel';
	}

	/**
	 * Widget category.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'crts-testimonial-slider-category' );
	}

	/**
	 * Keywords for the Elementor widget search panel.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'testimonial', 'review', 'slider', 'carousel', 'quote', 'rating', 'feedback', 'masonry', 'list', 'grid' );
	}

	/**
	 * Script dependencies - loaded only when the widget is used on the page.
	 *
	 * @return array
	 */
	public function get_script_depends() {
		return array( 'crts-testimonial-slider' );
	}

	/**
	 * Style dependencies.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		return array( 'crts-testimonial-slider' );
	}

	/**
	 * Register all widget controls.
	 */
	protected function register_controls() {

		/* =====================================================
		 * CONTENT TAB — Testimonials repeater
		 * ===================================================== */
		$this->start_controls_section(
			'section_testimonials',
			array(
				'label' => esc_html__( 'Testimonials', 'caresort-testimonial-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'client_image',
			array(
				'label'   => esc_html__( 'Client Photo', 'caresort-testimonial-slider-for-elementor' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array(
					'url' => \Elementor\Utils::get_placeholder_image_src(),
				),
			)
		);

		$repeater->add_control(
			'client_name',
			array(
				'label'       => esc_html__( 'Name', 'caresort-testimonial-slider-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Jane Doe', 'caresort-testimonial-slider-for-elementor' ),
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'client_title',
			array(
				'label'       => esc_html__( 'Position / Company', 'caresort-testimonial-slider-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'CEO, Company Inc.', 'caresort-testimonial-slider-for-elementor' ),
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'company_logo',
			array(
				'label'       => esc_html__( 'Company Logo', 'caresort-testimonial-slider-for-elementor' ),
				'type'        => Controls_Manager::MEDIA,
				'description' => esc_html__( 'Optional. Shown below the testimonial text.', 'caresort-testimonial-slider-for-elementor' ),
			)
		);

		$repeater->add_control(
			'rating',
			array(
				'label'       => esc_html__( 'Star Rating', 'caresort-testimonial-slider-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '5',
				'options'     => array(
					'0'   => esc_html__( 'No Rating', 'caresort-testimonial-slider-for-elementor' ),
					'1'   => '1',
					'1.5' => '1.5',
					'2'   => '2',
					'2.5' => '2.5',
					'3'   => '3',
					'3.5' => '3.5',
					'4'   => '4',
					'4.5' => '4.5',
					'5'   => '5',
				),
			)
		);

		$repeater->add_control(
			'testimonial_text',
			array(
				'label'       => esc_html__( 'Testimonial', 'caresort-testimonial-slider-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'default'     => esc_html__( 'This product completely changed the way our team works. Highly recommended!', 'caresort-testimonial-slider-for-elementor' ),
				'rows'        => 5,
				'label_block' => true,
			)
		);

		$this->add_control(
			'testimonials_list',
			array(
				'label'       => esc_html__( 'Items', 'caresort-testimonial-slider-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'client_name'      => esc_html__( 'Jane Doe', 'caresort-testimonial-slider-for-elementor' ),
						'client_title'     => esc_html__( 'CEO, Company Inc.', 'caresort-testimonial-slider-for-elementor' ),
						'rating'           => '5',
						'testimonial_text' => esc_html__( 'This product completely changed the way our team works. Highly recommended!', 'caresort-testimonial-slider-for-elementor' ),
					),
					array(
						'client_name'      => esc_html__( 'John Smith', 'caresort-testimonial-slider-for-elementor' ),
						'client_title'     => esc_html__( 'Marketing Lead, Acme Co.', 'caresort-testimonial-slider-for-elementor' ),
						'rating'           => '4.5',
						'testimonial_text' => esc_html__( 'Great support and an even better product. Would use again.', 'caresort-testimonial-slider-for-elementor' ),
					),
					array(
						'client_name'      => esc_html__( 'Amy Chen', 'caresort-testimonial-slider-for-elementor' ),
						'client_title'     => esc_html__( 'Founder, Studio Nine', 'caresort-testimonial-slider-for-elementor' ),
						'rating'           => '5',
						'testimonial_text' => esc_html__( 'Setup took minutes and it just works. Exactly what we needed.', 'caresort-testimonial-slider-for-elementor' ),
					),
					array(
						'client_name'      => esc_html__( 'Michael Ray', 'caresort-testimonial-slider-for-elementor' ),
						'client_title'     => esc_html__( 'Operations Manager, Northline', 'caresort-testimonial-slider-for-elementor' ),
						'rating'           => '5',
						'testimonial_text' => esc_html__( 'Our team adopted it in a single afternoon. Support has been fantastic too.', 'caresort-testimonial-slider-for-elementor' ),
					),
					array(
						'client_name'      => esc_html__( 'Priya Nair', 'caresort-testimonial-slider-for-elementor' ),
						'client_title'     => esc_html__( 'Product Designer, Loomstack', 'caresort-testimonial-slider-for-elementor' ),
						'rating'           => '4.5',
						'testimonial_text' => esc_html__( 'Clean, fast, and reliable. Exactly the kind of tool we needed for the whole team.', 'caresort-testimonial-slider-for-elementor' ),
					),
					array(
						'client_name'      => esc_html__( 'Carlos Mendes', 'caresort-testimonial-slider-for-elementor' ),
						'client_title'     => esc_html__( 'Founder, Brightpath', 'caresort-testimonial-slider-for-elementor' ),
						'rating'           => '5',
						'testimonial_text' => esc_html__( 'Rolled this out to every client site we manage. Zero complaints, only compliments.', 'caresort-testimonial-slider-for-elementor' ),
					),
				),
				'title_field' => '{{{ client_name }}}',
			)
		);

		$this->end_controls_section();

		/* =====================================================
		 * CONTENT TAB — Layout settings
		 * ===================================================== */
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'caresort-testimonial-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Choose Style', 'caresort-testimonial-slider-for-elementor' ),
				'type'    => 'crts_style_picker',
				'columns' => 2,
				'default' => 'carousel',
				'options' => array(
					'carousel'    => array(
						'title' => esc_html__( 'Carousel', 'caresort-testimonial-slider-for-elementor' ),
						'image' => CRTS_PLUGIN_URL . 'assets/images/style-carousel.svg',
					),
					'grid'        => array(
						'title' => esc_html__( 'Grid', 'caresort-testimonial-slider-for-elementor' ),
						'image' => CRTS_PLUGIN_URL . 'assets/images/style-grid.svg',
					),
					'masonry'     => array(
						'title' => esc_html__( 'Masonry', 'caresort-testimonial-slider-for-elementor' ),
						'image' => CRTS_PLUGIN_URL . 'assets/images/style-masonry.svg',
					),
					'list'        => array(
						'title' => esc_html__( 'List', 'caresort-testimonial-slider-for-elementor' ),
						'image' => CRTS_PLUGIN_URL . 'assets/images/style-list.svg',
					),
					'single-card' => array(
						'title' => esc_html__( 'Single Card', 'caresort-testimonial-slider-for-elementor' ),
						'image' => CRTS_PLUGIN_URL . 'assets/images/style-single-card.svg',
					),
				),
			)
		);

		$this->add_responsive_control(
			'columns',
			array(
				'label'      => esc_html__( 'Columns', 'caresort-testimonial-slider-for-elementor' ),
				'type'       => Controls_Manager::SELECT,
				'default'    => '3',
				'tablet_default' => '2',
				'mobile_default' => '1',
				'options'    => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
				'condition'  => array(
					'layout' => array( 'grid', 'carousel', 'masonry' ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .crts-grid'    => 'grid-template-columns: repeat({{VALUE}}, 1fr);',
					'{{WRAPPER}} .crts-masonry' => 'column-count: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'slides_to_show_note',
			array(
				'type'      => Controls_Manager::RAW_HTML,
				'raw'       => esc_html__( 'The "Columns" setting above also controls how many slides are visible at once in Carousel layout.', 'caresort-testimonial-slider-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
				'condition' => array( 'layout' => 'carousel' ),
			)
		);

		$this->add_control(
			'autoplay',
			array(
				'label'     => esc_html__( 'Autoplay', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => 'yes',
				'condition' => array( 'layout' => 'carousel' ),
			)
		);

		$this->add_control(
			'autoplay_speed',
			array(
				'label'     => esc_html__( 'Autoplay Speed (ms)', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 5000,
				'min'       => 1000,
				'step'      => 500,
				'condition' => array(
					'layout'   => 'carousel',
					'autoplay' => 'yes',
				),
			)
		);

		$this->add_control(
			'infinite_loop',
			array(
				'label'     => esc_html__( 'Infinite Loop', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => 'yes',
				'condition' => array( 'layout' => 'carousel' ),
			)
		);

		$this->add_control(
			'show_arrows',
			array(
				'label'     => esc_html__( 'Show Arrows', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => 'yes',
				'condition' => array( 'layout' => 'carousel' ),
			)
		);

		$this->add_control(
			'show_dots',
			array(
				'label'     => esc_html__( 'Show Dots', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => 'yes',
				'condition' => array( 'layout' => 'carousel' ),
			)
		);

		$this->add_control(
			'single_card_full_width',
			array(
				'label'     => esc_html__( 'Full Width', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => '',
				'condition' => array( 'layout' => 'single-card' ),
			)
		);

		$this->end_controls_section();

		/* =====================================================
		 * CONTENT TAB — Visibility toggles
		 * ===================================================== */
		$this->start_controls_section(
			'section_visibility',
			array(
				'label' => esc_html__( 'Elements Visibility', 'caresort-testimonial-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_image',
			array(
				'label'   => esc_html__( 'Show Client Photo', 'caresort-testimonial-slider-for-elementor' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);

		$this->add_control(
			'show_rating',
			array(
				'label'   => esc_html__( 'Show Star Rating', 'caresort-testimonial-slider-for-elementor' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);

		$this->add_control(
			'show_company_logo',
			array(
				'label'   => esc_html__( 'Show Company Logo', 'caresort-testimonial-slider-for-elementor' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);

		$this->add_control(
			'show_quote_icon',
			array(
				'label'   => esc_html__( 'Show Quote Icon', 'caresort-testimonial-slider-for-elementor' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);

		$this->end_controls_section();

		/* =====================================================
		 * STYLE TAB — Card
		 * ===================================================== */
		$this->start_controls_section(
			'section_style_card',
			array(
				'label' => esc_html__( 'Card', 'caresort-testimonial-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'accent_color',
			array(
				'label'       => esc_html__( 'Accent Color', 'caresort-testimonial-slider-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '',
				'description' => esc_html__( 'Overrides the default gradient used on the top bar, avatar ring, quote badge and carousel arrows with a solid color.', 'caresort-testimonial-slider-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} .crts-wrapper' => '--crts-gradient: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_hover_effect',
			array(
				'label'        => esc_html__( 'Hover Animation', 'caresort-testimonial-slider-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'description'  => esc_html__( 'Lift and shadow effect when hovering a card.', 'caresort-testimonial-slider-for-elementor' ),
			)
		);

		$this->add_control(
			'card_bg_color',
			array(
				'label'     => esc_html__( 'Background Color', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} .crts-card' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => esc_html__( 'Padding', 'caresort-testimonial-slider-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .crts-card' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'card_border_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'caresort-testimonial-slider-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .crts-card' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .crts-card',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .crts-card',
			)
		);

		$this->add_responsive_control(
			'card_gap',
			array(
				'label'      => esc_html__( 'Gap Between Cards', 'caresort-testimonial-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 80,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 24,
				),
				'selectors'  => array(
					'{{WRAPPER}} .crts-grid'            => 'gap: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .crts-carousel-track'  => 'gap: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .crts-masonry'         => 'column-gap: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .crts-masonry .crts-card' => 'margin-bottom: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .crts-list'            => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		/* =====================================================
		 * STYLE TAB — Testimonial Text
		 * ===================================================== */
		$this->start_controls_section(
			'section_style_text',
			array(
				'label' => esc_html__( 'Testimonial Text', 'caresort-testimonial-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'text_color',
			array(
				'label'     => esc_html__( 'Color', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#4A4A4A',
				'selectors' => array(
					'{{WRAPPER}} .crts-testimonial-text' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'text_typography',
				'selector' => '{{WRAPPER}} .crts-testimonial-text',
			)
		);

		$this->end_controls_section();

		/* =====================================================
		 * STYLE TAB — Client Info (name, title, image)
		 * ===================================================== */
		$this->start_controls_section(
			'section_style_client',
			array(
				'label' => esc_html__( 'Client Info', 'caresort-testimonial-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'image_size',
			array(
				'label'      => esc_html__( 'Photo Size', 'caresort-testimonial-slider-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 30,
						'max' => 150,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 60,
				),
				'selectors'  => array(
					'{{WRAPPER}} .crts-client-image img' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'avatar_ring_color',
			array(
				'label'       => esc_html__( 'Photo Ring Color', 'caresort-testimonial-slider-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '',
				'description' => esc_html__( 'The colored ring around the client photo. Leave empty to use the gradient Accent Color set under Style > Card.', 'caresort-testimonial-slider-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} .crts-client-image, {{WRAPPER}} .crts-list-image' => 'background: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'avatar_border_color',
			array(
				'label'     => esc_html__( 'Photo Border Color', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#FFFFFF',
				'selectors' => array(
					'{{WRAPPER}} .crts-client-image img, {{WRAPPER}} .crts-list-image img' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'name_color',
			array(
				'label'     => esc_html__( 'Name Color', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#1A1A1A',
				'selectors' => array(
					'{{WRAPPER}} .crts-client-name' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'name_typography',
				'selector' => '{{WRAPPER}} .crts-client-name',
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => esc_html__( 'Position / Company Color', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#8A8A8A',
				'selectors' => array(
					'{{WRAPPER}} .crts-client-title' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .crts-client-title',
			)
		);

		$this->end_controls_section();

		/* =====================================================
		 * STYLE TAB — Rating & Icons
		 * ===================================================== */
		$this->start_controls_section(
			'section_style_rating',
			array(
				'label' => esc_html__( 'Rating & Icons', 'caresort-testimonial-slider-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'star_color',
			array(
				'label'     => esc_html__( 'Star Color', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#F5A623',
				'selectors' => array(
					'{{WRAPPER}} .crts-star.filled, {{WRAPPER}} .crts-star.half::before' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'star_empty_color',
			array(
				'label'     => esc_html__( 'Empty Star Color', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#D8D8D8',
				'selectors' => array(
					'{{WRAPPER}} .crts-star' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'quote_icon_color',
			array(
				'label'     => esc_html__( 'Quote Icon Color', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#FFFFFF',
				'selectors' => array(
					'{{WRAPPER}} .crts-quote-badge' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'quote_badge_bg_color',
			array(
				'label'       => esc_html__( 'Quote Badge Background', 'caresort-testimonial-slider-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '',
				'description' => esc_html__( 'Leave empty to use the gradient Accent Color set under Style > Card.', 'caresort-testimonial-slider-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} .crts-quote-badge' => 'background: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		/* =====================================================
		 * STYLE TAB — Navigation (arrows/dots)
		 * ===================================================== */
		$this->start_controls_section(
			'section_style_nav',
			array(
				'label'     => esc_html__( 'Navigation', 'caresort-testimonial-slider-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'layout' => 'carousel' ),
			)
		);

		$this->add_control(
			'nav_color',
			array(
				'label'     => esc_html__( 'Arrows Color', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} .crts-arrow' => 'background: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'dots_color',
			array(
				'label'     => esc_html__( 'Dots Color', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#DDD8F5',
				'selectors' => array(
					'{{WRAPPER}} .crts-dot' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'dots_active_color',
			array(
				'label'     => esc_html__( 'Active Dot Color', 'caresort-testimonial-slider-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#6C5DD3',
				'selectors' => array(
					'{{WRAPPER}} .crts-dot.active' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render a single star-rating row as HTML (full / half / empty stars).
	 *
	 * @param float $rating Rating from 0 to 5, in increments of 0.5.
	 * @return string Escaped HTML.
	 */
	private function get_rating_html( $rating ) {
		$rating = floatval( $rating );
		$html   = '<div class="crts-rating" role="img" aria-label="' . esc_attr(
			sprintf(
				/* translators: %s: numeric rating out of 5 */
				__( 'Rated %s out of 5', 'caresort-testimonial-slider-for-elementor' ),
				$rating
			)
		) . '">';

		for ( $i = 1; $i <= 5; $i++ ) {
			if ( $rating >= $i ) {
				$class = 'crts-star filled';
			} elseif ( $rating >= ( $i - 0.5 ) ) {
				$class = 'crts-star half';
			} else {
				$class = 'crts-star';
			}
			$html .= '<span class="' . esc_attr( $class ) . '" aria-hidden="true">&#9733;</span>';
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Render a single testimonial card.
	 *
	 * @param array $item     Repeater item.
	 * @param array $settings Widget settings.
	 */
	private function render_card( $item, $settings ) {
		?>
		<div class="crts-card">
			<?php if ( 'yes' === $settings['show_quote_icon'] ) : ?>
				<div class="crts-quote-badge" aria-hidden="true">&#8220;</div>
			<?php endif; ?>

			<?php if ( 'yes' === $settings['show_rating'] && isset( $item['rating'] ) && floatval( $item['rating'] ) > 0 ) : ?>
				<?php echo wp_kses_post( $this->get_rating_html( $item['rating'] ) ); ?>
			<?php endif; ?>

			<div class="crts-testimonial-text"><?php echo wp_kses_post( $item['testimonial_text'] ); ?></div>

			<div class="crts-client">
				<?php if ( 'yes' === $settings['show_image'] && ! empty( $item['client_image']['url'] ) ) : ?>
					<div class="crts-client-image">
						<img src="<?php echo esc_url( $item['client_image']['url'] ); ?>" alt="<?php echo esc_attr( $item['client_name'] ); ?>" loading="lazy" />
					</div>
				<?php endif; ?>
				<div class="crts-client-info">
					<?php if ( ! empty( $item['client_name'] ) ) : ?>
						<div class="crts-client-name"><?php echo esc_html( $item['client_name'] ); ?></div>
					<?php endif; ?>
					<?php if ( ! empty( $item['client_title'] ) ) : ?>
						<div class="crts-client-title"><?php echo esc_html( $item['client_title'] ); ?></div>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( 'yes' === $settings['show_company_logo'] && ! empty( $item['company_logo']['url'] ) ) : ?>
				<div class="crts-company-logo">
					<img src="<?php echo esc_url( $item['company_logo']['url'] ); ?>" alt="<?php echo esc_attr( $item['client_title'] ); ?>" loading="lazy" />
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render a single testimonial card in horizontal ("List") orientation —
	 * image on one side, content (rating, text, name, logo) on the other.
	 *
	 * @param array $item     Repeater item.
	 * @param array $settings Widget settings.
	 */
	private function render_list_item( $item, $settings ) {
		?>
		<div class="crts-card crts-list-card">
			<?php if ( 'yes' === $settings['show_image'] && ! empty( $item['client_image']['url'] ) ) : ?>
				<div class="crts-list-image">
					<img src="<?php echo esc_url( $item['client_image']['url'] ); ?>" alt="<?php echo esc_attr( $item['client_name'] ); ?>" loading="lazy" />
				</div>
			<?php endif; ?>

			<div class="crts-list-content">
				<?php if ( 'yes' === $settings['show_quote_icon'] ) : ?>
					<div class="crts-quote-badge" aria-hidden="true">&#8220;</div>
				<?php endif; ?>

				<?php if ( 'yes' === $settings['show_rating'] && isset( $item['rating'] ) && floatval( $item['rating'] ) > 0 ) : ?>
					<?php echo wp_kses_post( $this->get_rating_html( $item['rating'] ) ); ?>
				<?php endif; ?>

				<div class="crts-testimonial-text"><?php echo wp_kses_post( $item['testimonial_text'] ); ?></div>

				<div class="crts-client-info">
					<?php if ( ! empty( $item['client_name'] ) ) : ?>
						<div class="crts-client-name"><?php echo esc_html( $item['client_name'] ); ?></div>
					<?php endif; ?>
					<?php if ( ! empty( $item['client_title'] ) ) : ?>
						<div class="crts-client-title"><?php echo esc_html( $item['client_title'] ); ?></div>
					<?php endif; ?>
				</div>

				<?php if ( 'yes' === $settings['show_company_logo'] && ! empty( $item['company_logo']['url'] ) ) : ?>
					<div class="crts-company-logo">
						<img src="<?php echo esc_url( $item['company_logo']['url'] ); ?>" alt="<?php echo esc_attr( $item['client_title'] ); ?>" loading="lazy" />
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render widget output on the frontend.
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		$items    = $settings['testimonials_list'];

		if ( empty( $items ) ) {
			return;
		}

		$layout      = $settings['layout'];
		$widget_id   = $this->get_id();
		$wrapper_cls = 'crts-wrapper crts-layout-' . esc_attr( $layout );

		if ( 'single-card' === $layout && 'yes' === $settings['single_card_full_width'] ) {
			$wrapper_cls .= ' crts-full-width';
		}

		if ( 'yes' !== $settings['card_hover_effect'] ) {
			$wrapper_cls .= ' crts-no-hover';
		}
		?>
		<div class="<?php echo esc_attr( $wrapper_cls ); ?>" data-widget-id="<?php echo esc_attr( $widget_id ); ?>">

			<?php if ( 'single-card' === $layout ) : ?>

				<div class="crts-single-card">
					<?php $this->render_card( $items[0], $settings ); ?>
				</div>

			<?php elseif ( 'grid' === $layout ) : ?>

				<div class="crts-grid">
					<?php foreach ( $items as $item ) : ?>
						<?php $this->render_card( $item, $settings ); ?>
					<?php endforeach; ?>
				</div>

			<?php elseif ( 'masonry' === $layout ) : ?>

				<div class="crts-masonry">
					<?php foreach ( $items as $item ) : ?>
						<?php $this->render_card( $item, $settings ); ?>
					<?php endforeach; ?>
				</div>

			<?php elseif ( 'list' === $layout ) : ?>

				<div class="crts-list">
					<?php foreach ( $items as $item ) : ?>
						<?php $this->render_list_item( $item, $settings ); ?>
					<?php endforeach; ?>
				</div>

			<?php else : // carousel. ?>

				<?php
				$autoplay        = 'yes' === $settings['autoplay'] ? '1' : '0';
				$autoplay_ms     = ! empty( $settings['autoplay_speed'] ) ? absint( $settings['autoplay_speed'] ) : 5000;
				$loop            = 'yes' === $settings['infinite_loop'] ? '1' : '0';
				$show_arrows     = 'yes' === $settings['show_arrows'] ? '1' : '0';
				$show_dots       = 'yes' === $settings['show_dots'] ? '1' : '0';
				$columns         = ! empty( $settings['columns'] ) ? absint( $settings['columns'] ) : 3;
				$total_items     = count( $items );
				$has_extra_slides = $total_items > $columns;
				// Number of stopping positions the carousel can actually scroll to,
				// matching the JS "currentIndex" range (0..items-columns).
				$slide_positions = $has_extra_slides ? ( $total_items - $columns + 1 ) : 1;
				?>
				<div
					class="crts-carousel"
					data-autoplay="<?php echo esc_attr( $autoplay ); ?>"
					data-autoplay-speed="<?php echo esc_attr( $autoplay_ms ); ?>"
					data-loop="<?php echo esc_attr( $loop ); ?>"
					data-columns="<?php echo esc_attr( $columns ); ?>"
				>
					<div class="crts-carousel-viewport">
						<div class="crts-carousel-track">
							<?php foreach ( $items as $item ) : ?>
								<div class="crts-carousel-slide">
									<?php $this->render_card( $item, $settings ); ?>
								</div>
							<?php endforeach; ?>
						</div>
					</div>

					<?php if ( '1' === $show_arrows && $has_extra_slides ) : ?>
						<button type="button" class="crts-arrow crts-arrow-prev" aria-label="<?php esc_attr_e( 'Previous testimonial', 'caresort-testimonial-slider-for-elementor' ); ?>">&#10094;</button>
						<button type="button" class="crts-arrow crts-arrow-next" aria-label="<?php esc_attr_e( 'Next testimonial', 'caresort-testimonial-slider-for-elementor' ); ?>">&#10095;</button>
					<?php endif; ?>

					<?php if ( '1' === $show_dots && $has_extra_slides ) : ?>
						<div class="crts-dots" role="tablist">
							<?php for ( $index = 0; $index < $slide_positions; $index++ ) : ?>
								<button type="button" class="crts-dot<?php echo ( 0 === $index ) ? esc_attr( ' active' ) : ''; ?>" data-slide-index="<?php echo esc_attr( $index ); ?>" aria-label="<?php echo esc_attr( sprintf(
									/* translators: %d: slide position number */
									__( 'Go to slide %d', 'caresort-testimonial-slider-for-elementor' ),
									$index + 1
								) ); ?>"></button>
							<?php endfor; ?>
						</div>
					<?php endif; ?>
				</div>

			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render a lightweight editor preview using the same PHP render markup.
	 * (Elementor calls render() in the editor's Ajax preview by default,
	 * so no separate JS template is strictly required for a server-rendered widget.)
	 */
	protected function content_template() {
		// Intentionally left blank — this widget renders server-side via render()
		// for both the editor preview and the frontend, keeping star-rating and
		// image-escaping logic in one place.
	}
}
