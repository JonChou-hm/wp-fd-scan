<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post Carousel widget — posts/CPT as Swiper carousel with multiple card styles.
 */
class Post_Carousel extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-post-carousel'; }
	public function get_title(): string { return esc_html__( 'Post Carousel', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-post-slider'; }
	public function get_categories(): array { return array( 'xtra-dynamic' ); }
	public function get_keywords(): array { return array( 'post', 'carousel', 'slider', 'blog', 'swiper', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/post-carousel/'; }
	public function get_script_depends(): array { return array( 'xtra-post-carousel', 'swiper' ); }
	public function get_style_depends(): array { return array( 'swiper', 'xtra-post-carousel', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return true; }

	protected function register_controls(): void {
		$this->register_query_controls();
		$this->register_card_controls();
		$this->register_carousel_controls();
		$this->register_style_controls();
	}

	private function get_post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		$opts  = array();
		foreach ( $types as $type ) {
			if ( in_array( $type->name, \Xtra\Addons\Query_Guard::BLOCKED_TYPES, true ) ) {
				continue;
			}
			$opts[ $type->name ] = esc_html( $type->label );
		}
		return $opts;
	}

	private function register_query_controls(): void {

		$this->start_controls_section(
			'section_query',
			array(
				'label' => esc_html__( 'Query', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'post_type',
			array(
				'label'   => esc_html__( 'Post Type', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'post',
				'options' => $this->get_post_types(),
			)
		);

		$this->add_control(
			'posts_per_page',
			array(
				'label'   => esc_html__( 'Posts to Show', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 8,
				'min'     => 1,
				'max'     => 50,
			)
		);

		$this->add_control(
			'orderby',
			array(
				'label'   => esc_html__( 'Order By', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'date',
				'options' => array(
					'date'          => esc_html__( 'Date', 'talindo-addons-for-elementor' ),
					'modified'      => esc_html__( 'Last Modified', 'talindo-addons-for-elementor' ),
					'title'         => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
					'rand'          => esc_html__( 'Random', 'talindo-addons-for-elementor' ),
					'comment_count' => esc_html__( 'Comment Count', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'order',
			array(
				'label'   => esc_html__( 'Order', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'DESC',
				'options' => array(
					'DESC' => esc_html__( 'Descending', 'talindo-addons-for-elementor' ),
					'ASC'  => esc_html__( 'Ascending', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'ignore_sticky',
			array(
				'label'        => esc_html__( 'Ignore Sticky Posts', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();
	}

	private function register_card_controls(): void {

		$this->start_controls_section(
			'section_card',
			array(
				'label' => esc_html__( 'Card', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'card_style',
			array(
				'label'   => esc_html__( 'Card Style', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'classic',
				'options' => array(
					'classic' => esc_html__( 'Classic', 'talindo-addons-for-elementor' ),
					'minimal' => esc_html__( 'Minimal', 'talindo-addons-for-elementor' ),
					'overlay' => esc_html__( 'Overlay', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'thumbnail_ratio',
			array(
				'label'   => esc_html__( 'Thumbnail Ratio', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '16-9',
				'options' => array(
					'16-9' => '16:9',
					'4-3'  => '4:3',
					'1-1'  => '1:1 (Square)',
					'3-4'  => '3:4 (Portrait)',
				),
			)
		);

		$this->add_control(
			'show_category',
			array(
				'label'        => esc_html__( 'Show Category', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_date',
			array(
				'label'        => esc_html__( 'Show Date', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_author',
			array(
				'label'        => esc_html__( 'Show Author', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'no',
			)
		);

		$this->add_control(
			'show_excerpt',
			array(
				'label'        => esc_html__( 'Show Excerpt', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'excerpt_length',
			array(
				'label'     => esc_html__( 'Excerpt Length (words)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 20,
				'min'       => 5,
				'max'       => 100,
				'condition' => array( 'show_excerpt' => 'yes' ),
			)
		);

		$this->add_control(
			'show_read_more',
			array(
				'label'        => esc_html__( 'Show Read More', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'read_more_text',
			array(
				'label'     => esc_html__( 'Read More Text', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => esc_html__( 'Read More', 'talindo-addons-for-elementor' ),
				'condition' => array( 'show_read_more' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_carousel_controls(): void {

		$this->start_controls_section(
			'section_carousel',
			array(
				'label' => esc_html__( 'Carousel', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_responsive_control(
			'slides_to_show',
			array(
				'label'          => esc_html__( 'Slides to Show', 'talindo-addons-for-elementor' ),
				'type'           => \Elementor\Controls_Manager::NUMBER,
				'default'        => 3,
				'tablet_default' => 2,
				'mobile_default' => 1,
				'min'            => 1,
				'max'            => 6,
			)
		);

		$this->add_responsive_control(
			'slides_gap',
			array(
				'label'   => esc_html__( 'Gap (px)', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 24,
				'min'     => 0,
				'max'     => 80,
			)
		);

		$this->add_control(
			'autoplay',
			array(
				'label'        => esc_html__( 'Autoplay', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'no',
			)
		);

		$this->add_control(
			'autoplay_speed',
			array(
				'label'     => esc_html__( 'Autoplay Speed (ms)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 3000,
				'min'       => 500,
				'max'       => 10000,
				'condition' => array( 'autoplay' => 'yes' ),
			)
		);

		$this->add_control(
			'loop',
			array(
				'label'        => esc_html__( 'Loop', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_arrows',
			array(
				'label'        => esc_html__( 'Navigation Arrows', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_dots',
			array(
				'label'        => esc_html__( 'Pagination Dots', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'no',
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		$this->start_controls_section(
			'section_style_card',
			array(
				'label' => esc_html__( 'Card Style', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'card_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-post-carousel__card',
			)
		);

		$this->add_responsive_control(
			'card_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array( 'top' => '12', 'right' => '12', 'bottom' => '12', 'left' => '12', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-post-carousel__card' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'card_border', 'selector' => '{{WRAPPER}} .xtra-post-carousel__card' )
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array( 'name' => 'card_shadow', 'selector' => '{{WRAPPER}} .xtra-post-carousel__card' )
		);

		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => esc_html__( 'Body Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array( 'top' => '16', 'right' => '16', 'bottom' => '16', 'left' => '16', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-post-carousel__body' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		// ── Typography ─────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_typography',
			array(
				'label' => esc_html__( 'Typography', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'title_typography', 'label' => esc_html__( 'Title', 'talindo-addons-for-elementor' ), 'selector' => '{{WRAPPER}} .xtra-post-carousel__title' )
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => esc_html__( 'Title Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-carousel__title a' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'title_color_hover',
			array(
				'label'     => esc_html__( 'Title Color (Hover)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-carousel__title a:hover' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'meta_typography', 'label' => esc_html__( 'Meta', 'talindo-addons-for-elementor' ), 'selector' => '{{WRAPPER}} .xtra-post-carousel__meta', 'separator' => 'before' )
		);

		$this->add_control(
			'meta_color',
			array(
				'label'     => esc_html__( 'Meta Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-carousel__meta' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'excerpt_typography', 'label' => esc_html__( 'Excerpt', 'talindo-addons-for-elementor' ), 'selector' => '{{WRAPPER}} .xtra-post-carousel__excerpt', 'separator' => 'before' )
		);

		$this->add_control(
			'excerpt_color',
			array(
				'label'     => esc_html__( 'Excerpt Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-carousel__excerpt' => 'color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// ── Category Badge ─────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_badge',
			array(
				'label'     => esc_html__( 'Category Badge', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_category' => 'yes' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'badge_typography', 'selector' => '{{WRAPPER}} .xtra-post-carousel__cat' )
		);

		$this->add_control(
			'badge_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-post-carousel__cat' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'badge_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7c3aed',
				'selectors' => array( '{{WRAPPER}} .xtra-post-carousel__cat' => 'background: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'badge_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-post-carousel__cat' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'badge_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-post-carousel__cat' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		// ── Navigation Arrows ──────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_nav',
			array(
				'label'     => esc_html__( 'Navigation Arrows', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_arrows' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'arrow_size',
			array(
				'label'     => esc_html__( 'Button Size', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'size_units'=> array( 'px' ),
				'default'   => array( 'size' => 40 ),
				'range'     => array( 'px' => array( 'min' => 24, 'max' => 80 ) ),
				'selectors' => array(
					'{{WRAPPER}} .xtra-post-carousel__prev,{{WRAPPER}} .xtra-post-carousel__next' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'arrow_offset',
			array(
				'label'       => esc_html__( 'Edge Offset', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Distance from the carousel edge to the arrow. Positive values keep the arrows inside the container; negative values push them outside (only if the parent does not clip them).', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'default'     => array( 'size' => 8 ),
				'range'       => array( 'px' => array( 'min' => -40, 'max' => 80 ) ),
				'selectors'   => array(
					'{{WRAPPER}} .xtra-post-carousel__prev' => 'inset-inline-start: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-post-carousel__next' => 'inset-inline-end: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->start_controls_tabs( 'nav_tabs' );

		$this->start_controls_tab( 'nav_tab_normal', array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) ) );

		$this->add_control(
			'arrow_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-post-carousel__prev::after,{{WRAPPER}} .xtra-post-carousel__next::after' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'arrow_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-post-carousel__prev,{{WRAPPER}} .xtra-post-carousel__next' => 'background: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'arrow_border', 'selector' => '{{WRAPPER}} .xtra-post-carousel__prev,{{WRAPPER}} .xtra-post-carousel__next' )
		);

		$this->end_controls_tab();

		$this->start_controls_tab( 'nav_tab_hover', array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) ) );

		$this->add_control(
			'arrow_color_hover',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-post-carousel__prev:hover::after,{{WRAPPER}} .xtra-post-carousel__next:hover::after' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'arrow_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7c3aed',
				'selectors' => array( '{{WRAPPER}} .xtra-post-carousel__prev:hover,{{WRAPPER}} .xtra-post-carousel__next:hover' => 'background: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->end_controls_section();

		// ── Pagination dots ────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_dots',
			array(
				'label'     => esc_html__( 'Pagination Dots', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_dots' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'dots_space',
			array(
				'label'       => esc_html__( 'Space Below Cards', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Room reserved under the cards so the dots never overlap them.', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'default'     => array( 'size' => 48 ),
				'range'       => array( 'px' => array( 'min' => 24, 'max' => 120 ) ),
				'selectors'   => array( '{{WRAPPER}} .xtra-post-carousel__swiper--dots' => 'padding-bottom: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'dots_size',
			array(
				'label'      => esc_html__( 'Dot Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'default'    => array( 'size' => 8 ),
				'range'      => array( 'px' => array( 'min' => 4, 'max' => 24 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-post-carousel .swiper-pagination-bullet' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'dots_color',
			array(
				'label'     => esc_html__( 'Dot Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#d1d5db',
				'selectors' => array( '{{WRAPPER}} .xtra-post-carousel .swiper-pagination-bullet' => 'background: {{VALUE}}; opacity: 1;' ),
			)
		);

		$this->add_control(
			'dots_active_color',
			array(
				'label'     => esc_html__( 'Active Dot Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7c3aed',
				'selectors' => array( '{{WRAPPER}} .xtra-post-carousel .swiper-pagination-bullet.swiper-pagination-bullet-active' => 'background: {{VALUE}}; opacity: 1;' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Resolve a responsive numeric control to desktop / tablet / mobile values.
	 *
	 * Elementor only passes `_tablet` / `_mobile` values to render() once they were saved, so an absent key means "the control default"
	 * (given in $defaults), while an empty saved value means "inherit from the wider device".
	 *
	 * @param array                    $settings   Widget settings.
	 * @param string                   $key        Control id.
	 * @param array<int, int|null>     $defaults   Control defaults: [ desktop, tablet, mobile ] (null = inherit).
	 * @param bool                     $allow_zero Whether 0 is a valid value (gap).
	 * @return array{desktop:int,tablet:int,mobile:int}
	 */
	private function get_per_view( array $settings, string $key, array $defaults, bool $allow_zero = false ): array {
		$min = $allow_zero ? 0 : 1;
		$num = static function ( $settings, $name, $fallback ) use ( $min ) {
			if ( ! array_key_exists( $name, $settings ) ) {
				return $fallback;
			}
			$v = $settings[ $name ];
			if ( '' === $v || null === $v || ! is_numeric( $v ) ) {
				return null;
			}
			return max( $min, (int) $v );
		};

		$d = $num( $settings, $key, $defaults[0] );
		$d = null === $d ? (int) $defaults[0] : $d;
		$t = $num( $settings, $key . '_tablet', $defaults[1] ?? null );
		$t = null === $t ? $d : $t;
		$m = $num( $settings, $key . '_mobile', $defaults[2] ?? null );
		$m = null === $m ? $t : $m;

		return array(
			'desktop' => $d,
			'tablet'  => $t,
			'mobile'  => $m,
		);
	}

	/**
	 * Swiper min-width breakpoints that match Elementor's active mobile / tablet breakpoints.
	 *
	 * @return array{tablet:int,desktop:int}
	 */
	private function get_swiper_breakpoints(): array {
		$tablet_start  = 768;
		$desktop_start = 1025;

		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->breakpoints ) ) {
			$active = \Elementor\Plugin::$instance->breakpoints->get_active_breakpoints();
			if ( isset( $active['mobile'] ) ) {
				$tablet_start = (int) $active['mobile']->get_value() + 1;
			}
			if ( isset( $active['tablet'] ) ) {
				$desktop_start = (int) $active['tablet']->get_value() + 1;
			}
		}

		return array(
			'tablet'  => $tablet_start,
			'desktop' => $desktop_start,
		);
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$query_args = array(
			'post_type'           => \Xtra\Addons\Query_Guard::post_type( $settings['post_type'] ?? 'post' ),
			'posts_per_page'      => \Xtra\Addons\Query_Guard::per_page( $settings['posts_per_page'] ?? 8, 8 ),
			'orderby'             => \Xtra\Addons\Query_Guard::orderby( $settings['orderby'] ?? 'date' ),
			'order'               => \Xtra\Addons\Query_Guard::order( $settings['order'] ?? 'DESC' ),
			'has_password'        => false,
			'ignore_sticky_posts' => 'yes' === ( $settings['ignore_sticky'] ?? 'yes' ) ? 1 : 0,
			'post_status'         => 'publish',
		);

		$query = new \WP_Query( $query_args );

		if ( ! $query->have_posts() ) {
			echo '<p>' . esc_html__( 'No posts found.', 'talindo-addons-for-elementor' ) . '</p>';
			return;
		}

		$per_view = $this->get_per_view( $settings, 'slides_to_show', array( 3, 2, 1 ) );
		$gaps     = $this->get_per_view( $settings, 'slides_gap', array( 24, null, null ), true );
		$bps      = $this->get_swiper_breakpoints();

		$swiper_cfg = wp_json_encode(
			array(
				'slidesPerView' => $per_view['desktop'],
				'spaceBetween'  => $gaps['desktop'],
				'loop'          => 'yes' === ( $settings['loop'] ?? 'yes' ),
				'autoplay'      => 'yes' === ( $settings['autoplay'] ?? 'no' ) ? array( 'delay' => absint( $settings['autoplay_speed'] ?? 3000 ) ) : false,
				'navigation'    => 'yes' === ( $settings['show_arrows'] ?? 'yes' ),
				'pagination'    => 'yes' === ( $settings['show_dots'] ?? 'no' ) ? array( 'el' => '.swiper-pagination', 'clickable' => true ) : false,
				'breakpoints'   => array(
					0               => array( 'slidesPerView' => $per_view['mobile'], 'spaceBetween' => $gaps['mobile'] ),
					$bps['tablet']  => array( 'slidesPerView' => $per_view['tablet'], 'spaceBetween' => $gaps['tablet'] ),
					$bps['desktop'] => array( 'slidesPerView' => $per_view['desktop'], 'spaceBetween' => $gaps['desktop'] ),
				),
			)
		);

		$has_dots = 'yes' === ( $settings['show_dots'] ?? 'no' );

		$card_style      = esc_attr( $settings['card_style'] ?? 'classic' );
		$thumbnail_ratio = esc_attr( str_replace( '-', '/', $settings['thumbnail_ratio'] ?? '16-9' ) );

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'      => array( 'xtra-post-carousel', 'xtra-post-carousel--' . $card_style ),
				'data-swiper'=> $swiper_cfg,
			)
		);
		$this->add_render_attribute( 'swiper', 'class', array_filter( array( 'swiper', 'xtra-post-carousel__swiper', $has_dots ? 'xtra-post-carousel__swiper--dots' : '' ) ) );
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div <?php $this->print_render_attribute_string( 'swiper' ); ?>>
				<div class="swiper-wrapper">
					<?php while ( $query->have_posts() ) : $query->the_post(); ?>
					<div class="swiper-slide">
						<article class="xtra-post-carousel__card">
							<?php if ( has_post_thumbnail() ) : ?>
							<a href="<?php the_permalink(); ?>" class="xtra-post-carousel__thumb xtra-post-carousel__thumb--<?php echo esc_attr( str_replace( '/', '-', $settings['thumbnail_ratio'] ?? '16-9' ) ); ?>" tabindex="-1" aria-hidden="true">
								<?php the_post_thumbnail( 'large' ); ?>
								<?php if ( 'yes' === ( $settings['show_category'] ?? 'yes' ) ) : ?>
									<?php $cats = get_the_category(); if ( ! empty( $cats ) ) : ?>
									<span class="xtra-post-carousel__cat"><?php echo esc_html( $cats[0]->name ); ?></span>
									<?php endif; ?>
								<?php endif; ?>
							</a>
							<?php endif; ?>

							<div class="xtra-post-carousel__body">
								<?php if ( 'yes' === ( $settings['show_date'] ?? 'yes' ) || 'yes' === ( $settings['show_author'] ?? 'no' ) ) : ?>
								<div class="xtra-post-carousel__meta">
									<?php if ( 'yes' === ( $settings['show_date'] ?? 'yes' ) ) : ?>
										<span class="xtra-post-carousel__date"><?php echo esc_html( get_the_date() ); ?></span>
									<?php endif; ?>
									<?php if ( 'yes' === ( $settings['show_author'] ?? 'no' ) ) : ?>
										<span class="xtra-post-carousel__author"><?php echo esc_html( get_the_author() ); ?></span>
									<?php endif; ?>
								</div>
								<?php endif; ?>

								<h3 class="xtra-post-carousel__title">
									<a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
								</h3>

								<?php if ( 'yes' === ( $settings['show_excerpt'] ?? 'yes' ) ) : ?>
								<p class="xtra-post-carousel__excerpt">
									<?php echo esc_html( wp_trim_words( get_the_excerpt(), absint( $settings['excerpt_length'] ?? 20 ), '…' ) ); ?>
								</p>
								<?php endif; ?>

								<?php if ( 'yes' === ( $settings['show_read_more'] ?? 'yes' ) ) : ?>
								<a href="<?php the_permalink(); ?>" class="xtra-post-carousel__read-more">
									<?php echo esc_html( $settings['read_more_text'] ?? __( 'Read More', 'talindo-addons-for-elementor' ) ); ?>
								</a>
								<?php endif; ?>
							</div>
						</article>
					</div>
					<?php endwhile; wp_reset_postdata(); ?>
				</div>

				<?php if ( 'yes' === ( $settings['show_arrows'] ?? 'yes' ) ) : ?>
				<button class="xtra-post-carousel__prev swiper-button-prev" aria-label="<?php esc_attr_e( 'Previous slide', 'talindo-addons-for-elementor' ); ?>"></button>
				<button class="xtra-post-carousel__next swiper-button-next" aria-label="<?php esc_attr_e( 'Next slide', 'talindo-addons-for-elementor' ); ?>"></button>
				<?php endif; ?>

				<?php if ( $has_dots ) : ?>
				<div class="swiper-pagination" aria-hidden="true"></div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
