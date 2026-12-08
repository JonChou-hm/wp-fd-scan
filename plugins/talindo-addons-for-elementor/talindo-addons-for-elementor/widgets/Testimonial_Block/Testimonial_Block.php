<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Testimonial Block widget — grid/carousel/masonry, star ratings, verified badge.
 */
class Testimonial_Block extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-testimonial-block'; }
	public function get_title(): string {
		return esc_html__( 'Testimonial Block', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string {
		return 'eicon-testimonial'; }
	public function get_categories(): array {
		return array( 'xtra-marketing' ); }
	public function get_keywords(): array {
		return array( 'testimonial', 'review', 'rating', 'carousel', 'xtra' ); }
	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/testimonial-block/'; }
	public function get_script_depends(): array {
		return array( 'xtra-testimonial-block', 'swiper' ); }
	public function get_style_depends(): array {
		return array( 'swiper', 'xtra-testimonial-block', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool {
		return false; }
	protected function is_dynamic_content(): bool {
		return false; }

	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Testimonials', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'display_mode',
			array(
				'label'   => esc_html__( 'Display Mode', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'grid',
				'options' => array(
					'grid'     => esc_html__( 'Grid', 'talindo-addons-for-elementor' ),
					'carousel' => esc_html__( 'Carousel', 'talindo-addons-for-elementor' ),
					'masonry'  => esc_html__( 'Masonry', 'talindo-addons-for-elementor' ),
				),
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
					'bubble'  => esc_html__( 'Speech Bubble', 'talindo-addons-for-elementor' ),
					'minimal' => esc_html__( 'Minimal', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'reviewer_name',
			array(
				'label'   => esc_html__( 'Name', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'John Doe', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'reviewer_role',
			array(
				'label'   => esc_html__( 'Role / Company', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'CEO, Acme Corp', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'reviewer_image',
			array(
				'label'   => esc_html__( 'Avatar', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::MEDIA,
				'default' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ),
			)
		);

		$repeater->add_control(
			'review_content',
			array(
				'label'   => esc_html__( 'Review', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'default' => esc_html__( 'This product is absolutely amazing! Highly recommend it to anyone.', 'talindo-addons-for-elementor' ),
				'rows'    => 4,
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'star_rating',
			array(
				'label'   => esc_html__( 'Star Rating', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '5',
				'options' => array(
					'1' => '★',
					'2' => '★★',
					'3' => '★★★',
					'4' => '★★★★',
					'5' => '★★★★★',
				),
			)
		);

		$repeater->add_control(
			'verified',
			array(
				'label'        => esc_html__( 'Verified Badge', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'testimonials',
			array(
				'label'       => esc_html__( 'Items', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'reviewer_name'  => esc_html__( 'Sarah Johnson', 'talindo-addons-for-elementor' ),
						'reviewer_role'  => esc_html__( 'Designer', 'talindo-addons-for-elementor' ),
						'review_content' => esc_html__( 'Amazing product, changed the way I work!', 'talindo-addons-for-elementor' ),
						'star_rating'    => '5',
						'verified'       => 'yes',
					),
					array(
						'reviewer_name'  => esc_html__( 'Mark Williams', 'talindo-addons-for-elementor' ),
						'reviewer_role'  => esc_html__( 'Developer', 'talindo-addons-for-elementor' ),
						'review_content' => esc_html__( 'Excellent quality and great support team.', 'talindo-addons-for-elementor' ),
						'star_rating'    => '5',
					),
					array(
						'reviewer_name'  => esc_html__( 'Lisa Chen', 'talindo-addons-for-elementor' ),
						'reviewer_role'  => esc_html__( 'Marketing Lead', 'talindo-addons-for-elementor' ),
						'review_content' => esc_html__( 'Highly recommend to all my colleagues!', 'talindo-addons-for-elementor' ),
						'star_rating'    => '4',
						'verified'       => 'yes',
					),
				),
				'title_field' => '{{ reviewer_name }}',
			)
		);

		$this->add_control(
			'layout_heading_grid',
			array(
				'label'     => esc_html__( 'Grid & masonry', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array( 'display_mode' => array( 'grid', 'masonry' ) ),
			)
		);

		$this->add_responsive_control(
			'grid_columns',
			array(
				'label'          => esc_html__( 'Columns', 'talindo-addons-for-elementor' ),
				'type'           => \Elementor\Controls_Manager::NUMBER,
				'min'            => 1,
				'max'            => 6,
				'default'        => 3,
				'tablet_default' => 2,
				'mobile_default' => 1,
				'condition'      => array( 'display_mode' => array( 'grid', 'masonry' ) ),
				'selectors'      => array(
					'{{WRAPPER}} .xtra-testimonial-block__grid' => '--xtra-tb-cols: {{VALUE}};',
				),
				'render_type'    => 'ui',
			)
		);

		$this->add_responsive_control(
			'grid_gap',
			array(
				'label'      => esc_html__( 'Gap', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'default'    => array(
					'size' => 24,
					'unit' => 'px',
				),
				'condition'  => array( 'display_mode' => array( 'grid', 'masonry' ) ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-testimonial-block__grid' => 'gap: {{SIZE}}{{UNIT}}; column-gap: {{SIZE}}{{UNIT}}; --xtra-tb-gap: {{SIZE}}{{UNIT}};',
				),
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'layout_heading_carousel',
			array(
				'label'     => esc_html__( 'Carousel', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array( 'display_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'carousel_slides_mobile',
			array(
				'label'       => esc_html__( 'Slides to Show (Mobile)', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 1,
				'max'         => 4,
				'default'     => 1,
				'condition'   => array( 'display_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'carousel_slides_tablet',
			array(
				'label'       => esc_html__( 'Slides to Show (Tablet)', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 1,
				'max'         => 4,
				'default'     => 2,
				'condition'   => array( 'display_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'carousel_slides_desktop',
			array(
				'label'       => esc_html__( 'Slides to Show (Desktop)', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 1,
				'max'         => 6,
				'default'     => 3,
				'condition'   => array( 'display_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'carousel_space_mobile',
			array(
				'label'       => esc_html__( 'Space Between (Mobile)', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 80,
				'default'     => 16,
				'condition'   => array( 'display_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'carousel_space_tablet',
			array(
				'label'       => esc_html__( 'Space Between (Tablet)', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 80,
				'default'     => 20,
				'condition'   => array( 'display_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'carousel_space_desktop',
			array(
				'label'       => esc_html__( 'Space Between (Desktop)', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 80,
				'default'     => 24,
				'condition'   => array( 'display_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'carousel_loop',
			array(
				'label'        => esc_html__( 'Loop', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'display_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'carousel_autoplay',
			array(
				'label'        => esc_html__( 'Autoplay', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'display_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'carousel_autoplay_speed',
			array(
				'label'     => esc_html__( 'Autoplay Speed (ms)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'min'       => 1000,
				'max'       => 20000,
				'step'      => 500,
				'default'   => 4000,
				'condition' => array(
					'display_mode'     => 'carousel',
					'carousel_autoplay' => 'yes',
				),
			)
		);

		$this->add_control(
			'carousel_pause_hover',
			array(
				'label'        => esc_html__( 'Pause on Hover', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array(
					'display_mode'     => 'carousel',
					'carousel_autoplay' => 'yes',
				),
			)
		);

		$this->add_control(
			'carousel_arrows',
			array(
				'label'        => esc_html__( 'Show Arrows', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'display_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'carousel_dots',
			array(
				'label'        => esc_html__( 'Show Dots', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'display_mode' => 'carousel' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Card Style', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'content_align',
			array(
				'label'       => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Aligns the stars, the quote and the author row (works in every card style and display mode).', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::CHOOSE,
				'options'     => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors'   => array(
					'{{WRAPPER}} .xtra-testimonial__card'   => 'text-align: {{VALUE}}; --xtra-tb-arrow-x: {{VALUE}};',
					'{{WRAPPER}} .xtra-testimonial__author' => 'justify-content: {{VALUE}};',
					'{{WRAPPER}} .xtra-testimonial__name'   => 'justify-content: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'author_align',
			array(
				'label'       => esc_html__( 'Author Row Alignment', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Optional override: leave unset to follow the alignment above.', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::CHOOSE,
				'options'     => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors'   => array(
					'{{WRAPPER}} .xtra-testimonial__author' => 'justify-content: {{VALUE}};',
					'{{WRAPPER}} .xtra-testimonial__meta'   => 'text-align: {{VALUE}};',
					'{{WRAPPER}} .xtra-testimonial__name'   => 'justify-content: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'card_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-testimonial__card',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .xtra-testimonial__card',
			)
		);

		$this->add_responsive_control(
			'card_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-testimonial__card' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .xtra-testimonial__card',
			)
		);

		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-testimonial__card' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_control(
			'star_color',
			array(
				'label'     => esc_html__( 'Star Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#F59E0B',
				'selectors' => array( '{{WRAPPER}} .xtra-testimonial__stars' => 'color: {{VALUE}}' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'star_size',
			array(
				'label'      => esc_html__( 'Star Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 10, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-testimonial__stars' => 'font-size: {{SIZE}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();

		// Typography style.
		$this->start_controls_section(
			'section_style_typography',
			array(
				'label' => esc_html__( 'Typography', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'review_heading',
			array(
				'label' => esc_html__( 'Review Text', 'talindo-addons-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::HEADING,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'review_typography',
				'selector' => '{{WRAPPER}} .xtra-testimonial__content',
			)
		);

		$this->add_control(
			'review_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-testimonial__content' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'name_heading',
			array(
				'label'     => esc_html__( 'Reviewer Name', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'name_typography',
				'selector' => '{{WRAPPER}} .xtra-testimonial__name',
			)
		);

		$this->add_control(
			'name_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-testimonial__name' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'role_heading',
			array(
				'label'     => esc_html__( 'Role / Source', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'role_typography',
				'selector' => '{{WRAPPER}} .xtra-testimonial__role',
			)
		);

		$this->add_control(
			'role_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-testimonial__role' => 'color: {{VALUE}}' ),
			)
		);

		$this->end_controls_section();

		// Avatar style.
		$this->start_controls_section(
			'section_style_avatar',
			array(
				'label' => esc_html__( 'Avatar', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'avatar_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 24, 'max' => 120 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-testimonial__avatar' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}}; object-fit: cover;',
				),
			)
		);

		$this->add_responsive_control(
			'avatar_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-testimonial__avatar' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'avatar_border',
				'selector' => '{{WRAPPER}} .xtra-testimonial__avatar',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'avatar_shadow',
				'selector' => '{{WRAPPER}} .xtra-testimonial__avatar',
			)
		);

		$this->end_controls_section();

		// Verified badge style.
		$this->start_controls_section(
			'section_style_verified',
			array(
				'label' => esc_html__( 'Verified Badge', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'verified_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#10B981',
				'selectors' => array( '{{WRAPPER}} .xtra-testimonial__verified' => 'color: {{VALUE}}' ),
			)
		);

		$this->add_control(
			'verified_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-testimonial__verified' => 'background-color: {{VALUE}}' ),
			)
		);

		$this->add_responsive_control(
			'verified_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 10, 'max' => 30 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-testimonial__verified' => 'font-size: {{SIZE}}{{UNIT}}' ),
			)
		);

		$this->end_controls_section();

		// Carousel navigation & pagination.
		$this->start_controls_section(
			'section_style_carousel_ui',
			array(
				'label'     => esc_html__( 'Carousel navigation', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'display_mode' => 'carousel' ),
			)
		);

		$this->add_responsive_control(
			'carousel_arrow_size',
			array(
				'label'      => esc_html__( 'Arrow Icon Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 10, 'max' => 48 ) ),
				'default'    => array( 'size' => 18, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .swiper-button-prev::after, {{WRAPPER}} .swiper-button-next::after' => 'font-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->start_controls_tabs( 'carousel_arrow_tabs' );

		$this->start_controls_tab(
			'carousel_arrow_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'carousel_arrow_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7C3AED',
				'selectors' => array(
					'{{WRAPPER}} .swiper-button-prev, {{WRAPPER}} .swiper-button-next' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'carousel_arrow_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .swiper-button-prev, {{WRAPPER}} .swiper-button-next' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'carousel_arrow_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'carousel_arrow_color_hover',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .swiper-button-prev:hover, {{WRAPPER}} .swiper-button-next:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'carousel_arrow_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .swiper-button-prev:hover, {{WRAPPER}} .swiper-button-next:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'carousel_arrow_padding',
			array(
				'label'      => esc_html__( 'Arrow Box Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .swiper-button-prev, {{WRAPPER}} .swiper-button-next' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
				'separator'  => 'before',
			)
		);

		$this->add_responsive_control(
			'carousel_arrow_radius',
			array(
				'label'      => esc_html__( 'Arrow Box Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .swiper-button-prev, {{WRAPPER}} .swiper-button-next' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'carousel_arrow_offset_y',
			array(
				'label'      => esc_html__( 'Vertical Offset', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array( 'px' => array( 'min' => -80, 'max' => 80 ) ),
				'default'    => array( 'size' => 0, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .swiper-button-prev, {{WRAPPER}} .swiper-button-next' => 'margin-top: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'carousel_dots_heading',
			array(
				'label'     => esc_html__( 'Dots', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'carousel_dot_size',
			array(
				'label'      => esc_html__( 'Bullet Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 4, 'max' => 24 ) ),
				'default'    => array( 'size' => 8, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .swiper-pagination-bullet' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'carousel_dot_gap',
			array(
				'label'      => esc_html__( 'Space Between', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 24 ) ),
				'default'    => array( 'size' => 8, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .swiper-pagination' => 'gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'carousel_dot_margin_top',
			array(
				'label'      => esc_html__( 'Margin Top', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'default'    => array( 'size' => 16, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .swiper-pagination' => 'margin-top: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'carousel_dot_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#D1D5DB',
				'selectors' => array(
					'{{WRAPPER}} .swiper-pagination-bullet' => 'background: {{VALUE}}; opacity: 1;',
				),
			)
		);

		$this->add_control(
			'carousel_dot_color_active',
			array(
				'label'     => esc_html__( 'Active Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7C3AED',
				'selectors' => array(
					'{{WRAPPER}} .swiper-pagination-bullet-active' => 'background: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings    = $this->get_settings_for_display();
		$mode        = sanitize_html_class( $settings['display_mode'] );
		$card_style  = sanitize_html_class( $settings['card_style'] );
		$is_carousel = 'carousel' === $mode;

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'     => array( 'xtra-testimonial-block', 'xtra-testimonial-block--' . $mode ),
				'data-mode' => esc_attr( $mode ),
			)
		);

		if ( $is_carousel ) {
			$this->add_render_attribute( 'wrapper', 'class', 'swiper' );

			$spv_mobile  = isset( $settings['carousel_slides_mobile'] ) ? max( 1, min( 4, absint( $settings['carousel_slides_mobile'] ) ) ) : 1;
			$spv_tablet  = isset( $settings['carousel_slides_tablet'] ) ? max( 1, min( 4, absint( $settings['carousel_slides_tablet'] ) ) ) : 2;
			$spv_desktop = isset( $settings['carousel_slides_desktop'] ) ? max( 1, min( 6, absint( $settings['carousel_slides_desktop'] ) ) ) : 3;

			$space_mobile  = isset( $settings['carousel_space_mobile'] ) ? max( 0, min( 80, absint( $settings['carousel_space_mobile'] ) ) ) : 16;
			$space_tablet  = isset( $settings['carousel_space_tablet'] ) ? max( 0, min( 80, absint( $settings['carousel_space_tablet'] ) ) ) : 20;
			$space_desktop = isset( $settings['carousel_space_desktop'] ) ? max( 0, min( 80, absint( $settings['carousel_space_desktop'] ) ) ) : 24;

			$loop_on    = ( ! isset( $settings['carousel_loop'] ) || 'yes' === $settings['carousel_loop'] );
			$autoplay_on = ( ! isset( $settings['carousel_autoplay'] ) || 'yes' === $settings['carousel_autoplay'] );
			$pause_hover = ( ! isset( $settings['carousel_pause_hover'] ) || 'yes' === $settings['carousel_pause_hover'] );
			$autoplay_ms = isset( $settings['carousel_autoplay_speed'] ) ? max( 1000, min( 20000, absint( $settings['carousel_autoplay_speed'] ) ) ) : 4000;

			$this->add_render_attribute(
				'wrapper',
				array(
					'data-spv-mobile'     => esc_attr( (string) $spv_mobile ),
					'data-spv-tablet'     => esc_attr( (string) $spv_tablet ),
					'data-spv-desktop'    => esc_attr( (string) $spv_desktop ),
					'data-space-mobile'   => esc_attr( (string) $space_mobile ),
					'data-space-tablet'   => esc_attr( (string) $space_tablet ),
					'data-space-desktop'  => esc_attr( (string) $space_desktop ),
					'data-loop'           => esc_attr( $loop_on ? '1' : '0' ),
					'data-autoplay'       => esc_attr( $autoplay_on ? '1' : '0' ),
					'data-autoplay-delay' => esc_attr( (string) $autoplay_ms ),
					'data-pause-hover'    => esc_attr( $pause_hover ? '1' : '0' ),
				)
			);
		}
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div class="<?php echo $is_carousel ? 'swiper-wrapper' : 'xtra-testimonial-block__grid'; ?>">
				<?php
				foreach ( $settings['testimonials'] as $item ) :
					$stars    = max( 0, min( 5, (int) $item['star_rating'] ) );
					$verified = 'yes' === $item['verified'];
					?>
					<div class="xtra-testimonial__card xtra-testimonial__card--<?php echo esc_attr( $card_style ); ?><?php echo $is_carousel ? ' swiper-slide' : ''; ?>">
						<div class="xtra-testimonial__stars" aria-label="<?php echo esc_attr( $stars ); ?> <?php esc_attr_e( 'stars', 'talindo-addons-for-elementor' ); ?>">
							<?php echo esc_html( str_repeat( '★', $stars ) . str_repeat( '☆', 5 - $stars ) ); ?>
						</div>
						<p class="xtra-testimonial__content"><?php echo esc_html( $item['review_content'] ); ?></p>
						<div class="xtra-testimonial__author">
							<?php if ( ! empty( $item['reviewer_image']['url'] ) ) : ?>
								<img
									class="xtra-testimonial__avatar"
									src="<?php echo esc_url( $item['reviewer_image']['url'] ); ?>"
									alt="<?php echo esc_attr( $item['reviewer_name'] ); ?>"
									width="48" height="48" loading="lazy"
								>
							<?php endif; ?>
							<div class="xtra-testimonial__meta">
								<span class="xtra-testimonial__name">
									<?php echo esc_html( $item['reviewer_name'] ); ?>
									<?php if ( $verified ) : ?>
										<span class="xtra-testimonial__verified" title="<?php esc_attr_e( 'Verified', 'talindo-addons-for-elementor' ); ?>" aria-label="<?php esc_attr_e( 'Verified reviewer', 'talindo-addons-for-elementor' ); ?>">✓</span>
									<?php endif; ?>
								</span>
								<?php if ( ! empty( $item['reviewer_role'] ) ) : ?>
									<span class="xtra-testimonial__role"><?php echo esc_html( $item['reviewer_role'] ); ?></span>
								<?php endif; ?>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
			<?php if ( $is_carousel ) : ?>
				<?php if ( ! isset( $settings['carousel_dots'] ) || 'yes' === $settings['carousel_dots'] ) : ?>
					<div class="swiper-pagination"></div>
				<?php endif; ?>
				<?php if ( ! isset( $settings['carousel_arrows'] ) || 'yes' === $settings['carousel_arrows'] ) : ?>
					<div class="swiper-button-prev" role="button" aria-label="<?php esc_attr_e( 'Previous slide', 'talindo-addons-for-elementor' ); ?>"></div>
					<div class="swiper-button-next" role="button" aria-label="<?php esc_attr_e( 'Next slide', 'talindo-addons-for-elementor' ); ?>"></div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}
}
