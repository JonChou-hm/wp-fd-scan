<?php
/**
 * Loop Grid Widget
 *
 * Elementor widget for displaying dynamic posts in a grid layout.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use MobiusStudio\SweipeWidgets\Elementor\Services\HtmlTag;
use MobiusStudio\SweipeWidgets\Elementor\Services\ViewablePostType;
use Elementor\Controls_Manager;

/**
 * Class LoopGridWidget
 *
 * Dynamic post grid widget for Elementor.
 */
class LoopGridWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-loop-grid';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Loop Grid', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-posts-grid';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'loop', 'grid', 'posts', 'dynamic', 'query' );
	}

	/**
	 * Get script dependencies.
	 *
	 * @return array<string>
	 */
	public function get_script_depends(): array {
		return array( $this->get_js_handle() );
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
		$this->register_layout_controls();
		$this->register_pagination_controls();
		$this->register_nothing_found_controls();
		$this->register_card_style_controls();
		$this->register_image_style_controls();
		$this->register_content_style_controls();
		$this->register_button_style_controls();
		$this->register_pagination_style_controls();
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
				'description'  => esc_html__( 'Exclude current post when viewing single posts.', 'sweipe-widgets-for-elementor' ),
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
				'description' => esc_html__( 'Select categories to filter posts.', 'sweipe-widgets-for-elementor' ),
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
				'description' => esc_html__( 'Select tags to filter posts.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'filter_by_tag' => 'yes',
				),
			)
		);

		$this->add_control(
			'include_children',
			array(
				'label'        => esc_html__( 'Include Child Terms', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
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
	 * Register layout controls.
	 *
	 * @return void
	 */
	private function register_layout_controls(): void {
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_responsive_control(
			'columns',
			array(
				'label'          => esc_html__( 'Columns', 'sweipe-widgets-for-elementor' ),
				'type'           => Controls_Manager::SELECT,
				'default'        => '3',
				'tablet_default' => '2',
				'mobile_default' => '1',
				'options'        => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
				'selectors'      => array(
					'{{WRAPPER}} [data-sweipe-widget="loop-grid"]' => '--loop-columns: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'row_gap',
			array(
				'label'      => esc_html__( 'Row Gap', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 30,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="loop-grid"]' => '--loop-row-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'column_gap',
			array(
				'label'      => esc_html__( 'Column Gap', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 30,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="loop-grid"]' => '--loop-column-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'masonry',
			array(
				'label'        => esc_html__( 'Masonry', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Enable masonry layout for varied height items.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register pagination controls.
	 *
	 * @return void
	 */
	private function register_pagination_controls(): void {
		$this->start_controls_section(
			'section_pagination',
			array(
				'label' => esc_html__( 'Pagination', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'pagination',
			array(
				'label'        => esc_html__( 'Enable Pagination', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'pagination_type',
			array(
				'label'     => esc_html__( 'Pagination Type', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'numbers',
				'options'   => array(
					'numbers'   => esc_html__( 'Numbers', 'sweipe-widgets-for-elementor' ),
					'prev_next' => esc_html__( 'Previous/Next', 'sweipe-widgets-for-elementor' ),
					'load_more' => esc_html__( 'Load More', 'sweipe-widgets-for-elementor' ),
				),
				'condition' => array(
					'pagination' => 'yes',
				),
			)
		);

		$this->add_control(
			'load_more_text',
			array(
				'label'     => esc_html__( 'Load More Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Load More', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'pagination'      => 'yes',
					'pagination_type' => 'load_more',
				),
			)
		);

		$this->add_control(
			'prev_text',
			array(
				'label'     => esc_html__( 'Previous Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Previous', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'pagination'      => 'yes',
					'pagination_type' => 'prev_next',
				),
			)
		);

		$this->add_control(
			'next_text',
			array(
				'label'     => esc_html__( 'Next Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Next', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'pagination'      => 'yes',
					'pagination_type' => 'prev_next',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register nothing found controls.
	 *
	 * @return void
	 */
	private function register_nothing_found_controls(): void {
		$this->start_controls_section(
			'section_nothing_found',
			array(
				'label' => esc_html__( 'Nothing Found', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'nothing_found_message',
			array(
				'label'   => esc_html__( 'Message', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'No posts found.', 'sweipe-widgets-for-elementor' ),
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

		$this->end_controls_section();
	}

	/**
	 * Register image style controls.
	 *
	 * @return void
	 */
	private function register_image_style_controls(): void {
		$this->start_controls_section(
			'section_image_style',
			array(
				'label'     => esc_html__( 'Image', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_image' => 'yes',
				),
			)
		);

		$this->add_border_radius_control(
			'image_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-loop-image]'
		);

		$this->add_responsive_control(
			'image_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-loop-image]' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register content style controls.
	 *
	 * @return void
	 */
	private function register_content_style_controls(): void {
		$this->start_controls_section(
			'section_content_style',
			array(
				'label' => esc_html__( 'Content', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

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

		$this->add_color_control(
			'title_hover_color',
			esc_html__( 'Hover Color', 'sweipe-widgets-for-elementor' ),
			'[data-loop-title] a:hover'
		);

		$this->add_responsive_control(
			'title_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-loop-title]' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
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
	 * Register button style controls.
	 *
	 * @return void
	 */
	private function register_button_style_controls(): void {
		$this->start_controls_section(
			'section_button_style',
			array(
				'label'     => esc_html__( 'Button', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_read_more' => 'yes',
				),
			)
		);

		$this->add_typography_section(
			'button',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-loop-read-more]'
		);

		$this->add_padding_control(
			'button_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-loop-read-more]'
		);

		$this->start_controls_tabs( 'button_tabs' );

		$this->start_controls_tab(
			'button_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'button_text_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-loop-read-more]'
		);

		$this->add_background_control(
			'button_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-loop-read-more]'
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'button_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'button_hover_text_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-loop-read-more]:hover'
		);

		$this->add_background_control(
			'button_hover_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-loop-read-more]:hover'
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_border_control( 'button_border', '[data-loop-read-more]' );

		$this->add_border_radius_control(
			'button_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-loop-read-more]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register pagination style controls.
	 *
	 * @return void
	 */
	private function register_pagination_style_controls(): void {
		$this->start_controls_section(
			'section_pagination_style',
			array(
				'label'     => esc_html__( 'Pagination', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'pagination' => 'yes',
				),
			)
		);

		$this->add_typography_section(
			'pagination',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-loop-pagination] a, [data-loop-pagination] span, [data-loop-pagination] button'
		);

		$this->start_controls_tabs( 'pagination_tabs' );

		$this->start_controls_tab(
			'pagination_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'pagination_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-loop-pagination] a, [data-loop-pagination] span, [data-loop-pagination] button'
		);

		$this->add_background_control(
			'pagination_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-loop-pagination] a, [data-loop-pagination] span, [data-loop-pagination] button'
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'pagination_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'pagination_hover_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-loop-pagination] a:hover, [data-loop-pagination] button:hover'
		);

		$this->add_background_control(
			'pagination_hover_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-loop-pagination] a:hover, [data-loop-pagination] button:hover'
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'pagination_active_tab',
			array(
				'label' => esc_html__( 'Active', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'pagination_active_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-loop-pagination] .current'
		);

		$this->add_background_control(
			'pagination_active_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-loop-pagination] .current'
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_responsive_control(
			'pagination_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-loop-pagination]' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Build query arguments.
	 *
	 * @param array $settings Widget settings.
	 * @param int   $paged    Current page number.
	 * @return array
	 */
	private function build_query_args( array $settings, int $paged = 1 ): array {
		$args = array(
			'post_type'              => ViewablePostType::resolve( $settings['post_type'] ?? 'post' ),
			'posts_per_page'         => max( 1, min( 50, absint( $settings['posts_per_page'] ) ) ),
			'orderby'                => $settings['orderby'],
			'order'                  => $settings['order'],
			'paged'                  => $paged,
			'post_status'            => 'publish',
			// Pagination metadata IS used here (max_num_pages drives the load-more UI), so we
			// keep no_found_rows=false. Skip term cache priming — the loop renders titles +
			// excerpts only and doesn't call get_the_terms().
			'no_found_rows'          => false,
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
		$paged    = max( 1, get_query_var( 'paged', 1 ) );

		$args  = $this->build_query_args( $settings, $paged );
		$query = new \WP_Query( $args );

		// Build query config for AJAX pagination.
		$query_config = wp_json_encode( $args );

		// Widget attributes.
		$masonry = 'yes' === $settings['masonry'] ? 'true' : 'false';

		?>
		<div data-sweipe-widget="loop-grid"
			data-loop-columns="<?php echo esc_attr( $settings['columns'] ?? '3' ); ?>"
			data-loop-masonry="<?php echo esc_attr( $masonry ); ?>"
			data-loop-style="<?php echo esc_attr( $settings['card_style'] ); ?>"
			data-loop-query="<?php echo esc_attr( $query_config ); ?>"
			<?php
			/*
			 * The element's own identity, which is what lets the AJAX endpoints
			 * re-render through THIS widget instead of through a second copy of its
			 * markup (#223b). With these two the server looks the element up in its
			 * document and reads the real settings, so the browser never gets to say
			 * what to render — it only says which element, and which terms.
			 */
			?>
			data-loop-element="<?php echo esc_attr( $this->get_id() ); ?>"
			data-loop-post="<?php echo esc_attr( (string) self::current_document_id() ); ?>"
			data-loop-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
			data-loop-nonce="<?php echo esc_attr( wp_create_nonce( 'sweipe_loop_grid' ) ); ?>">

			<?php if ( $query->have_posts() ) : ?>
				<div data-loop-container>
					<?php
					while ( $query->have_posts() ) {
						$query->the_post();
						$this->render_item( $settings );
					}
					wp_reset_postdata();
					?>
				</div>

				<?php if ( 'yes' === $settings['pagination'] && $query->max_num_pages > 1 ) : ?>
					<?php $this->render_pagination( $settings, $query, $paged ); ?>
				<?php endif; ?>

			<?php else : ?>
				<div data-loop-nothing-found>
					<?php echo esc_html( $settings['nothing_found_message'] ); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render a single grid item.
	 *
	 * @param array $settings Widget settings.
	 * @return void
	 */
	private function render_item( array $settings ): void {
		$title_tag  = HtmlTag::validate( $settings['title_tag'] ?? 'h3', 'h3' );
		$card_style = $settings['card_style'] ?? 'default';

		?>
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

	/**
	 * Render pagination.
	 *
	 * @param array     $settings Widget settings.
	 * @param \WP_Query $query    The query object.
	 * @param int       $paged    Current page number.
	 * @return void
	 */
	private function render_pagination( array $settings, \WP_Query $query, int $paged ): void {
		$pagination_type = $settings['pagination_type'] ?? 'numbers';
		?>
		<nav data-loop-pagination data-pagination-type="<?php echo esc_attr( $pagination_type ); ?>">
			<?php if ( 'load_more' === $pagination_type ) : ?>
				<button data-loop-load-more
					data-page="<?php echo esc_attr( $paged ); ?>"
					data-max-pages="<?php echo esc_attr( $query->max_num_pages ); ?>">
					<?php echo esc_html( $settings['load_more_text'] ); ?>
				</button>
			<?php elseif ( 'prev_next' === $pagination_type ) : ?>
				<?php if ( $paged > 1 ) : ?>
					<a href="<?php echo esc_url( get_pagenum_link( $paged - 1 ) ); ?>" data-loop-prev>
						<?php echo esc_html( $settings['prev_text'] ); ?>
					</a>
				<?php endif; ?>
				<?php if ( $paged < $query->max_num_pages ) : ?>
					<a href="<?php echo esc_url( get_pagenum_link( $paged + 1 ) ); ?>" data-loop-next>
						<?php echo esc_html( $settings['next_text'] ); ?>
					</a>
				<?php endif; ?>
			<?php else : ?>
				<?php
				// Numbers pagination.
				echo wp_kses_post(
					paginate_links(
						array(
							'total'     => $query->max_num_pages,
							'current'   => $paged,
							'prev_text' => '&laquo;',
							'next_text' => '&raquo;',
						)
					)
				);
				?>
			<?php endif; ?>
		</nav>
		<?php
	}
	/**
	 * The post ID of the Elementor document this widget is being rendered in.
	 *
	 * `get_the_ID()` is wrong inside a loop template — it answers with the post
	 * being looped, not with the document that holds the widget — so the document
	 * manager is asked first and the global is only the fallback for a render that
	 * happens outside Elementor's own frontend pass.
	 *
	 * @return int
	 */
	public static function current_document_id(): int {
		$instance = \Elementor\Plugin::$instance ?? null;

		if ( $instance && isset( $instance->documents ) ) {
			$document = $instance->documents->get_current();

			if ( $document ) {
				return (int) $document->get_main_id();
			}
		}

		return (int) get_the_ID();
	}

	/**
	 * Render this grid's items for a filtered/paged request.
	 *
	 * THE point of this method: the widget renders its own cards. The load-more
	 * endpoint used to call a second, simplified copy of `render_item()` that lived
	 * in Plugin.php and had drifted — hard-coded 16:9 images, a hard-coded h3, the
	 * date-and-author meta whatever the widget's meta setting said, "Read More"
	 * whatever the button said. Filtering through that copy would have repainted a
	 * grid with cards that did not match the ones already on screen (#223b).
	 *
	 * The query is still the WIDGET's — its post type, its ordering, its own
	 * category/tag settings — with the visitor's terms added as a `tax_query`. A
	 * filter narrows the grid the buyer configured; it never replaces it.
	 *
	 * @param array<string,array<string>> $filters Taxonomy slug => term slugs.
	 * @param int                         $page    Page to render.
	 * @return array{html:string,has_more:bool,max_pages:int,found:int}
	 */
	public function render_filtered_items( array $filters, int $page = 1 ): array {
		$settings = $this->get_settings_for_display();
		$page     = max( 1, $page );
		$args     = $this->build_query_args( $settings, $page );
		$tax      = $this->build_tax_query( $filters, $args['post_type'] );

		if ( ! empty( $tax ) ) {
			$tax['relation'] = 'AND';
			$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- a filtered grid is a taxonomy query by definition.
		}

		$query = new \WP_Query( $args );

		ob_start();

		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$this->render_item( $settings );
			}
			wp_reset_postdata();
		}

		$html = (string) ob_get_clean();

		return array(
			'html'      => $html,
			'has_more'  => $page < (int) $query->max_num_pages,
			'max_pages' => (int) $query->max_num_pages,
			'found'     => (int) $query->found_posts,
		);
	}

	/**
	 * The message this grid shows when a filter matches nothing.
	 *
	 * @return string
	 */
	public function get_nothing_found_message(): string {
		$settings = $this->get_settings_for_display();

		return (string) ( $settings['nothing_found_message'] ?? '' );
	}

	/**
	 * Turn a request's taxonomy/slug pairs into a `tax_query`.
	 *
	 * Everything is validated against what is actually registered for this grid's
	 * post type: this endpoint answers logged-out visitors, so a taxonomy name from
	 * the browser is a string and nothing more until WordPress agrees it exists.
	 *
	 * @param array<string,array<string>> $filters   Raw filters.
	 * @param string                      $post_type The grid's post type.
	 * @return array<array<string,mixed>>
	 */
	private function build_tax_query( array $filters, string $post_type ): array {
		$allowed = get_object_taxonomies( post_type_exists( $post_type ) ? $post_type : 'post' );
		$tax     = array();

		foreach ( $filters as $taxonomy => $slugs ) {
			$taxonomy = sanitize_key( (string) $taxonomy );

			if ( ! in_array( $taxonomy, $allowed, true ) || ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$object = get_taxonomy( $taxonomy );

			if ( ! $object || ! $object->public ) {
				continue;
			}

			$terms = array();

			foreach ( (array) $slugs as $slug ) {
				$slug = sanitize_title( (string) $slug );

				if ( '' !== $slug ) {
					$terms[] = $slug;
				}
			}

			$terms = array_slice( array_unique( $terms ), 0, 50 );

			if ( empty( $terms ) ) {
				continue;
			}

			$tax[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => $terms,
				'operator' => 'IN',
			);
		}

		return array_slice( $tax, 0, 5 );
	}
}
