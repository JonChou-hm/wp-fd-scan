<?php
/**
 * Loop Carousel Widget
 *
 * Elementor widget for displaying dynamic posts in a carousel.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Elementor\Services\HtmlTag;
use MobiusStudio\SweipeWidgets\Elementor\Services\ViewablePostType;
use Elementor\Controls_Manager;

/**
 * Class LoopCarouselWidget
 *
 * Dynamic post carousel widget for Elementor.
 */
class LoopCarouselWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-loop-carousel';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Loop Carousel', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-posts-carousel';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'loop', 'carousel', 'slider', 'posts', 'dynamic' );
	}

	/**
	 * Get script dependencies (shared Embla bundle).
	 *
	 * @return array<string>
	 */
	public function get_script_depends(): array {
		return $this->carousel_script_depends();
	}

	/**
	 * Get style dependencies (widget CSS + shared Embla structure CSS).
	 *
	 * @return array<string>
	 */
	public function get_style_depends(): array {
		return $this->carousel_style_depends();
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_query_controls();
		$this->register_filter_controls();
		$this->register_display_controls();
		$this->register_carousel_controls(
			array(
				'per_view'         => true,
				'scroll'           => true,
				'align'            => true,
				'gap'              => true,
				'per_view_default' => '3',
				'autoplay_default' => '',
				'loop_default'     => 'yes',
			)
		);
		$this->register_navigation_controls();
		$this->register_card_style_controls();
		$this->register_navigation_style_controls();
		$this->register_dots_style_controls();
	}

	/**
	 * Register query controls.
	 *
	 * @return void
	 */
	private function register_query_controls(): void {
		$this->start_controls_section(
			'section_query',
			array(
				'label' => esc_html__( 'Query', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'post_type',
			array(
				'label'   => esc_html__( 'Post Type', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'post',
				'options' => $this->get_post_types(),
			)
		);

		$this->add_control(
			'posts_per_page',
			array(
				'label'   => esc_html__( 'Posts Per Page', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 6,
				'min'     => 1,
				'max'     => 100,
			)
		);

		$this->add_control(
			'orderby',
			array(
				'label'   => esc_html__( 'Order By', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'date',
				'options' => array(
					'date'          => esc_html__( 'Date', 'sweipe-widgets-for-elementor' ),
					'title'         => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
					'menu_order'    => esc_html__( 'Menu Order', 'sweipe-widgets-for-elementor' ),
					'rand'          => esc_html__( 'Random', 'sweipe-widgets-for-elementor' ),
					'comment_count' => esc_html__( 'Comment Count', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'order',
			array(
				'label'   => esc_html__( 'Order', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'DESC',
				'options' => array(
					'DESC' => esc_html__( 'Descending', 'sweipe-widgets-for-elementor' ),
					'ASC'  => esc_html__( 'Ascending', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'offset',
			array(
				'label'       => esc_html__( 'Offset', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 0,
				'min'         => 0,
				'description' => esc_html__( 'Number of posts to skip.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'exclude_current',
			array(
				'label'        => esc_html__( 'Exclude Current Post', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register filter controls.
	 *
	 * @return void
	 */
	private function register_filter_controls(): void {
		$this->start_controls_section(
			'section_filter',
			array(
				'label' => esc_html__( 'Filter', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'filter_by_category',
			array(
				'label'        => esc_html__( 'Filter by Category', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'categories',
			array(
				'label'       => esc_html__( 'Categories', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => $this->get_taxonomy_terms( 'category' ),
				'condition'   => array(
					'filter_by_category' => 'yes',
				),
			)
		);

		$this->add_control(
			'filter_by_tag',
			array(
				'label'        => esc_html__( 'Filter by Tag', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'tags',
			array(
				'label'       => esc_html__( 'Tags', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => $this->get_taxonomy_terms( 'post_tag' ),
				'condition'   => array(
					'filter_by_tag' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register display controls.
	 *
	 * @return void
	 */
	private function register_display_controls(): void {
		$this->start_controls_section(
			'section_display',
			array(
				'label' => esc_html__( 'Display', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'card_style',
			array(
				'label'   => esc_html__( 'Card Style', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'default',
				'options' => array(
					'default'    => esc_html__( 'Default', 'sweipe-widgets-for-elementor' ),
					'minimal'    => esc_html__( 'Minimal', 'sweipe-widgets-for-elementor' ),
					'overlay'    => esc_html__( 'Overlay', 'sweipe-widgets-for-elementor' ),
					'horizontal' => esc_html__( 'Horizontal', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'show_image',
			array(
				'label'        => esc_html__( 'Show Image', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'image_ratio',
			array(
				'label'     => esc_html__( 'Image Ratio', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '16-9',
				'options'   => array(
					'16-9' => '16:9',
					'4-3'  => '4:3',
					'1-1'  => '1:1',
					'3-4'  => '3:4',
					'auto' => esc_html__( 'Auto', 'sweipe-widgets-for-elementor' ),
				),
				'condition' => array(
					'show_image' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_title',
			array(
				'label'        => esc_html__( 'Show Title', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'title_tag',
			array(
				'label'     => esc_html__( 'Title Tag', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'h3',
				'options'   => array(
					'h1'   => 'H1',
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
					'div'  => 'div',
					'span' => 'span',
				),
				'condition' => array(
					'show_title' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_excerpt',
			array(
				'label'        => esc_html__( 'Show Excerpt', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'excerpt_length',
			array(
				'label'     => esc_html__( 'Excerpt Length', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 20,
				'min'       => 1,
				'max'       => 100,
				'condition' => array(
					'show_excerpt' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_meta',
			array(
				'label'        => esc_html__( 'Show Meta', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'meta_items',
			array(
				'label'       => esc_html__( 'Meta Items', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'default'     => array( 'date', 'author' ),
				'options'     => array(
					'author'     => esc_html__( 'Author', 'sweipe-widgets-for-elementor' ),
					'date'       => esc_html__( 'Date', 'sweipe-widgets-for-elementor' ),
					'categories' => esc_html__( 'Categories', 'sweipe-widgets-for-elementor' ),
					'comments'   => esc_html__( 'Comments', 'sweipe-widgets-for-elementor' ),
				),
				'condition'   => array(
					'show_meta' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_read_more',
			array(
				'label'        => esc_html__( 'Show Read More', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'read_more_text',
			array(
				'label'     => esc_html__( 'Read More Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Read More', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'show_read_more' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register navigation controls.
	 *
	 * Arrow/dot on-off now lives in the shared "Carousel" section
	 * (carousel_arrows / carousel_dots). These position selects drive the
	 * data-nav-position / data-dots-position root attributes consumed by CSS.
	 *
	 * @return void
	 */
	private function register_navigation_controls(): void {
		$this->start_controls_section(
			'section_navigation',
			array(
				'label' => esc_html__( 'Navigation', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'navigation_position',
			array(
				'label'     => esc_html__( 'Arrows Position', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'inside',
				'options'   => array(
					'inside'  => esc_html__( 'Inside', 'sweipe-widgets-for-elementor' ),
					'outside' => esc_html__( 'Outside', 'sweipe-widgets-for-elementor' ),
				),
				'condition' => array(
					'carousel_arrows' => 'yes',
				),
			)
		);

		$this->add_control(
			'pagination_position',
			array(
				'label'     => esc_html__( 'Dots Position', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'outside',
				'options'   => array(
					'inside'  => esc_html__( 'Inside', 'sweipe-widgets-for-elementor' ),
					'outside' => esc_html__( 'Outside', 'sweipe-widgets-for-elementor' ),
				),
				'condition' => array(
					'carousel_dots' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register card style controls.
	 *
	 * @return void
	 */
	private function register_card_style_controls(): void {
		$this->start_controls_section(
			'section_card_style',
			array(
				'label' => esc_html__( 'Card', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_background_control(
			'item_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-loop-item]'
		);

		$this->add_padding_control(
			'item_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-loop-content]'
		);

		$this->add_border_control( 'item_border', '[data-loop-item]' );

		$this->add_border_radius_control(
			'item_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-loop-item]'
		);

		$this->add_box_shadow_control( 'item_box_shadow', '[data-loop-item]' );

		$this->add_heading( 'title_heading', esc_html__( 'Title', 'sweipe-widgets-for-elementor' ) );

		$this->add_typography_section(
			'title',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-loop-title]'
		);

		$this->add_color_control(
			'title_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-loop-title] a'
		);

		$this->add_heading( 'excerpt_heading', esc_html__( 'Excerpt', 'sweipe-widgets-for-elementor' ) );

		$this->add_typography_section(
			'excerpt',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-loop-excerpt]'
		);

		$this->add_color_control(
			'excerpt_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-loop-excerpt]'
		);

		$this->add_heading( 'meta_heading', esc_html__( 'Meta', 'sweipe-widgets-for-elementor' ) );

		$this->add_typography_section(
			'meta',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-loop-meta]'
		);

		$this->add_color_control(
			'meta_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-loop-meta]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register navigation style controls.
	 *
	 * @return void
	 */
	private function register_navigation_style_controls(): void {
		$this->start_controls_section(
			'section_navigation_style',
			array(
				'label'     => esc_html__( 'Navigation', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'carousel_arrows' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'arrows_size',
			array(
				'label'      => esc_html__( 'Arrows Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 80,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 40,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-embla-prev], {{WRAPPER}} [data-embla-next]' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->start_controls_tabs( 'arrow_tabs' );

		$this->start_controls_tab(
			'arrow_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'arrows_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-prev], {{WRAPPER}} [data-embla-next]' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'arrows_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.5)',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-prev], {{WRAPPER}} [data-embla-next]' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'arrow_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'arrows_hover_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-prev]:hover, {{WRAPPER}} [data-embla-next]:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'arrows_hover_background',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.8)',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-prev]:hover, {{WRAPPER}} [data-embla-next]:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_border_control( 'arrows_border', '[data-embla-prev], [data-embla-next]' );

		$this->add_border_radius_control(
			'arrows_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-embla-prev], [data-embla-next]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register dots style controls.
	 *
	 * @return void
	 */
	private function register_dots_style_controls(): void {
		$this->start_controls_section(
			'section_dots_style',
			array(
				'label'     => esc_html__( 'Dots', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'carousel_dots' => 'yes',
				),
			)
		);

		$this->add_responsive_control(
			'dots_size',
			array(
				'label'      => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 6,
						'max' => 20,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 10,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-embla-dots]' => '--embla-dot-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'dots_gap',
			array(
				'label'      => esc_html__( 'Gap', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 30,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 8,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-embla-dots]' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'dots_color',
			array(
				'label'     => esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'rgba(0, 0, 0, 0.3)',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-dots]' => '--embla-dot-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'dots_active_color',
			array(
				'label'     => esc_html__( 'Active Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} [data-embla-dots]' => '--embla-dot-active-bg: {{VALUE}};',
				),
			)
		);

		// Shared carousel nav style controls (arrow size, dot tap target, shape,
		// gap, spacing) — they write embla-carousel.css tokens, so they belong to
		// every carousel widget, not to this one.
		$this->add_carousel_nav_style_controls();

		$this->end_controls_section();
	}

	/**
	 * Build query arguments.
	 *
	 * @param array $settings Widget settings.
	 * @return array
	 */
	private function build_query_args( array $settings ): array {
		$args = array(
			'post_type'              => ViewablePostType::resolve( $settings['post_type'] ?? 'post' ),
			'posts_per_page'         => max( 1, min( 50, absint( $settings['posts_per_page'] ) ) ),
			'orderby'                => $settings['orderby'],
			'order'                  => $settings['order'],
			'post_status'            => 'publish',
			// Carousel doesn't paginate; skip SQL_CALC_FOUND_ROWS and term cache priming.
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'ignore_sticky_posts'    => true,
		);

		// Handle offset.
		if ( ! empty( $settings['offset'] ) ) {
			$args['offset'] = absint( $settings['offset'] );
		}

		// Exclude current post.
		if ( 'yes' === $settings['exclude_current'] && is_singular() ) {
			$args['post__not_in'] = array( get_the_ID() );
		}

		// Category filter.
		if ( 'yes' === $settings['filter_by_category'] && ! empty( $settings['categories'] ) ) {
			$args['category__in'] = array_map( 'absint', (array) $settings['categories'] );
		}

		// Tag filter.
		if ( 'yes' === $settings['filter_by_tag'] && ! empty( $settings['tags'] ) ) {
			$args['tag__in'] = array_map( 'absint', (array) $settings['tags'] );
		}

		return $args;
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$args  = $this->build_query_args( $settings );
		$query = new \WP_Query( $args );

		if ( ! $query->have_posts() ) {
			echo '<p>' . esc_html__( 'No posts found.', 'sweipe-widgets-for-elementor' ) . '</p>';
			return;
		}

		$item_count    = (int) $query->post_count;
		$carousel_opts = array(
			'scroll' => true,
			'align'  => true,
		);
		?>
		<div data-sweipe-widget="loop-carousel"
			data-embla="<?php echo esc_attr( $this->get_embla_config( $settings, $carousel_opts ) ); ?>"
			data-nav-position="<?php echo esc_attr( $settings['navigation_position'] ?? 'inside' ); ?>"
			data-dots-position="<?php echo esc_attr( $settings['pagination_position'] ?? 'outside' ); ?>">

			<div data-embla-viewport>
				<div data-embla-container>
					<?php
					while ( $query->have_posts() ) {
						$query->the_post();
						$this->render_slide( $settings );
					}
					wp_reset_postdata();
					?>
				</div>
			</div>

			<?php
			if ( $item_count > 1 ) {
				$this->render_carousel_nav( $settings );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render a single carousel slide.
	 *
	 * @param array $settings Widget settings.
	 * @return void
	 */
	private function render_slide( array $settings ): void {
		$title_tag  = HtmlTag::validate( $settings['title_tag'] ?? 'h3', 'h3' );
		$card_style = $settings['card_style'] ?? 'default';

		?>
		<div data-embla-slide>
			<article data-loop-item data-loop-item-style="<?php echo esc_attr( $card_style ); ?>">
				<?php if ( 'yes' === $settings['show_image'] && has_post_thumbnail() ) : ?>
					<div data-loop-image data-loop-ratio="<?php echo esc_attr( $settings['image_ratio'] ); ?>">
						<a href="<?php the_permalink(); ?>">
							<?php the_post_thumbnail( 'medium_large' ); ?>
						</a>
					</div>
				<?php endif; ?>

				<div data-loop-content>
					<?php if ( 'yes' === $settings['show_meta'] && ! empty( $settings['meta_items'] ) ) : ?>
						<div data-loop-meta>
							<?php $this->render_meta( $settings['meta_items'] ); ?>
						</div>
					<?php endif; ?>

					<?php if ( 'yes' === $settings['show_title'] ) : ?>
						<<?php echo esc_html( $title_tag ); ?> data-loop-title>
							<a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
						</<?php echo esc_html( $title_tag ); ?>>
					<?php endif; ?>

					<?php if ( 'yes' === $settings['show_excerpt'] ) : ?>
						<div data-loop-excerpt>
							<?php echo esc_html( wp_trim_words( get_the_excerpt(), $settings['excerpt_length'], '...' ) ); ?>
						</div>
					<?php endif; ?>

					<?php if ( 'yes' === $settings['show_read_more'] ) : ?>
						<a data-loop-read-more href="<?php the_permalink(); ?>">
							<?php echo esc_html( $settings['read_more_text'] ); ?>
						</a>
					<?php endif; ?>
				</div>
			</article>
		</div>
		<?php
	}

	/**
	 * Render post meta items.
	 *
	 * @param array $meta_items Meta items to render.
	 * @return void
	 */
	private function render_meta( array $meta_items ): void {
		$output = array();

		foreach ( $meta_items as $item ) {
			switch ( $item ) {
				case 'date':
					$output[] = '<span data-meta-date>' . get_the_date() . '</span>';
					break;
				case 'author':
					$output[] = '<span data-meta-author>' . get_the_author() . '</span>';
					break;
				case 'comments':
					$output[] = '<span data-meta-comments>' . get_comments_number() . ' ' . esc_html__( 'Comments', 'sweipe-widgets-for-elementor' ) . '</span>';
					break;
				case 'categories':
					$categories = get_the_category();
					if ( ! empty( $categories ) ) {
						$cat_names = array_map(
							function ( $cat ) {
								return $cat->name;
							},
							$categories
						);
						$output[]  = '<span data-meta-category>' . esc_html( implode( ', ', $cat_names ) ) . '</span>';
					}
					break;
			}
		}

		echo wp_kses_post( implode( '<span data-meta-separator></span>', $output ) );
	}
}
