<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Review Carousel widget — Swiper-based testimonial/review carousel.
 */
class Review_Carousel extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-review-carousel'; }
	public function get_title(): string { return esc_html__( 'Review Carousel', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-review'; }
	public function get_categories(): array { return array( 'xtra-marketing' ); }
	public function get_keywords(): array { return array( 'review', 'testimonial', 'carousel', 'rating', 'slider', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/review-carousel/'; }
	public function get_script_depends(): array { return array( 'xtra-review-carousel', 'swiper' ); }
	public function get_style_depends(): array { return array( 'swiper', 'xtra-review-carousel', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function register_content_controls(): void {

		$this->start_controls_section(
			'section_reviews',
			array(
				'label' => esc_html__( 'Reviews', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'card_style',
			array(
				'label'   => esc_html__( 'Card Style', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'card',
				'options' => array(
					'card'   => esc_html__( 'Card', 'talindo-addons-for-elementor' ),
					'bubble' => esc_html__( 'Speech Bubble', 'talindo-addons-for-elementor' ),
					'minimal'=> esc_html__( 'Minimal', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'name',
			array(
				'label'   => esc_html__( 'Reviewer Name', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Alex Johnson', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'role',
			array(
				'label'   => esc_html__( 'Role / Company', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'CEO, Acme Corp', 'talindo-addons-for-elementor' ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'avatar',
			array(
				'label'   => esc_html__( 'Avatar', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::MEDIA,
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'rating',
			array(
				'label'   => esc_html__( 'Rating (1–5)', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '5',
				'options' => array( '1' => '★', '2' => '★★', '3' => '★★★', '4' => '★★★★', '5' => '★★★★★' ),
			)
		);

		$repeater->add_control(
			'review',
			array(
				'label'   => esc_html__( 'Review Text', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'default' => esc_html__( 'Absolutely love this product. It transformed the way we build websites.', 'talindo-addons-for-elementor' ),
				'rows'    => 5,
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'verified',
			array(
				'label'        => esc_html__( 'Verified Badge', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'no',
			)
		);

		$repeater->add_control(
			'source',
			array(
				'label'   => esc_html__( 'Source Platform', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'reviews',
			array(
				'label'       => esc_html__( 'Reviews', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array( 'name' => esc_html__( 'Alex Johnson', 'talindo-addons-for-elementor' ), 'role' => 'CEO, Acme Corp', 'review' => esc_html__( 'Outstanding quality and amazing customer service. Highly recommended!', 'talindo-addons-for-elementor' ), 'rating' => '5' ),
					array( 'name' => esc_html__( 'Maria Garcia', 'talindo-addons-for-elementor' ), 'role' => 'Designer', 'review' => esc_html__( 'Exactly what we needed. Super easy to use.', 'talindo-addons-for-elementor' ), 'rating' => '5' ),
					array( 'name' => esc_html__( 'David Lee', 'talindo-addons-for-elementor' ),   'role' => 'Developer', 'review' => esc_html__( 'The best decision I made for my projects this year.', 'talindo-addons-for-elementor' ), 'rating' => '4' ),
				),
				'title_field' => '{{ name }}',
			)
		);

		$this->end_controls_section();

		// ── Carousel settings ──────────────────────────────────────────────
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
				'default'        => 2,
				'tablet_default' => 1,
				'mobile_default' => 1,
				'min'            => 1,
				'max'            => 4,
			)
		);

		$this->add_responsive_control(
			'gap',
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
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'autoplay_speed',
			array(
				'label'     => esc_html__( 'Speed (ms)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 4000,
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
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		$this->start_controls_section(
			'section_style_card',
			array(
				'label' => esc_html__( 'Card', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'card_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-review-carousel__card',
			)
		);

		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array( 'top' => '28', 'right' => '28', 'bottom' => '28', 'left' => '28', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-review-carousel__card' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'card_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array( 'top' => '16', 'right' => '16', 'bottom' => '16', 'left' => '16', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-review-carousel__card' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'card_border', 'selector' => '{{WRAPPER}} .xtra-review-carousel__card' )
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array( 'name' => 'card_shadow', 'selector' => '{{WRAPPER}} .xtra-review-carousel__card' )
		);

		$this->end_controls_section();

		// ── Stars ──────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_stars',
			array(
				'label' => esc_html__( 'Stars', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'star_size',
			array(
				'label'     => esc_html__( 'Star Size', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'size_units'=> array( 'px', 'em' ),
				'default'   => array( 'size' => 18 ),
				'range'     => array( 'px' => array( 'min' => 10, 'max' => 48 ) ),
				'selectors' => array( '{{WRAPPER}} .xtra-review-carousel__star' => 'font-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'star_color',
			array(
				'label'     => esc_html__( 'Filled Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#f59e0b',
				'selectors' => array( '{{WRAPPER}} .xtra-review-carousel__star--filled' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'star_empty_color',
			array(
				'label'     => esc_html__( 'Empty Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#d1d5db',
				'selectors' => array( '{{WRAPPER}} .xtra-review-carousel__star--empty' => 'color: {{VALUE}};' ),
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
			array( 'name' => 'review_typography', 'label' => esc_html__( 'Review Text', 'talindo-addons-for-elementor' ), 'selector' => '{{WRAPPER}} .xtra-review-carousel__text' )
		);

		$this->add_control(
			'review_color',
			array(
				'label'     => esc_html__( 'Review Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-review-carousel__text' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'name_typography', 'label' => esc_html__( 'Name', 'talindo-addons-for-elementor' ), 'selector' => '{{WRAPPER}} .xtra-review-carousel__name', 'separator' => 'before' )
		);

		$this->add_control(
			'name_color',
			array(
				'label'     => esc_html__( 'Name Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-review-carousel__name' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array( 'name' => 'role_typography', 'label' => esc_html__( 'Role / Source', 'talindo-addons-for-elementor' ), 'selector' => '{{WRAPPER}} .xtra-review-carousel__role, {{WRAPPER}} .xtra-review-carousel__source', 'separator' => 'before' )
		);

		$this->add_control(
			'role_color',
			array(
				'label'     => esc_html__( 'Role Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-review-carousel__role' => 'color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// ── Avatar ─────────────────────────────────────────────────────────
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
				'size_units' => array( 'px' ),
				'default'    => array( 'size' => 44 ),
				'range'      => array( 'px' => array( 'min' => 24, 'max' => 100 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-review-carousel__avatar' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'avatar_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array( 'top' => '50', 'right' => '50', 'bottom' => '50', 'left' => '50', 'unit' => '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-review-carousel__avatar' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'avatar_border', 'selector' => '{{WRAPPER}} .xtra-review-carousel__avatar' )
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array( 'name' => 'avatar_shadow', 'selector' => '{{WRAPPER}} .xtra-review-carousel__avatar' )
		);

		$this->end_controls_section();

		// ── Navigation ─────────────────────────────────────────────────────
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
				'label'     => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'size_units'=> array( 'px' ),
				'default'   => array( 'size' => 40 ),
				'range'     => array( 'px' => array( 'min' => 24, 'max' => 80 ) ),
				'selectors' => array(
					'{{WRAPPER}} .xtra-review-carousel__prev,{{WRAPPER}} .xtra-review-carousel__next' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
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
					'{{WRAPPER}} .xtra-review-carousel__prev' => 'inset-inline-start: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-review-carousel__next' => 'inset-inline-end: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->start_controls_tabs( 'nav_tabs' );
		$this->start_controls_tab( 'nav_normal', array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) ) );

		$this->add_control(
			'arrow_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-review-carousel__prev,{{WRAPPER}} .xtra-review-carousel__next' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'arrow_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-review-carousel__prev,{{WRAPPER}} .xtra-review-carousel__next' => 'background: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array( 'name' => 'arrow_border', 'selector' => '{{WRAPPER}} .xtra-review-carousel__prev,{{WRAPPER}} .xtra-review-carousel__next' )
		);

		$this->end_controls_tab();
		$this->start_controls_tab( 'nav_hover', array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) ) );

		$this->add_control(
			'arrow_color_hover',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-review-carousel__prev:hover,{{WRAPPER}} .xtra-review-carousel__next:hover' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'arrow_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7c3aed',
				'selectors' => array( '{{WRAPPER}} .xtra-review-carousel__prev:hover,{{WRAPPER}} .xtra-review-carousel__next:hover' => 'background: {{VALUE}}; border-color: {{VALUE}};' ),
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
				'selectors'   => array( '{{WRAPPER}} .xtra-review-carousel__swiper--dots' => 'padding-bottom: {{SIZE}}{{UNIT}};' ),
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
				'selectors'  => array( '{{WRAPPER}} .xtra-review-carousel .swiper-pagination-bullet' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'dots_color',
			array(
				'label'     => esc_html__( 'Dot Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#d1d5db',
				'selectors' => array( '{{WRAPPER}} .xtra-review-carousel .swiper-pagination-bullet' => 'background: {{VALUE}}; opacity: 1;' ),
			)
		);

		$this->add_control(
			'dots_active_color',
			array(
				'label'     => esc_html__( 'Active Dot Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7c3aed',
				'selectors' => array( '{{WRAPPER}} .xtra-review-carousel .swiper-pagination-bullet.swiper-pagination-bullet-active' => 'background: {{VALUE}}; opacity: 1;' ),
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

		$per_view = $this->get_per_view( $settings, 'slides_to_show', array( 2, 1, 1 ) );
		$gaps     = $this->get_per_view( $settings, 'gap', array( 24, null, null ), true );
		$bps      = $this->get_swiper_breakpoints();

		$swiper_cfg = wp_json_encode(
			array(
				'slidesPerView' => $per_view['desktop'],
				'spaceBetween'  => $gaps['desktop'],
				'loop'          => 'yes' === ( $settings['loop'] ?? 'yes' ),
				'autoplay'      => 'yes' === ( $settings['autoplay'] ?? 'yes' ) ? array( 'delay' => absint( $settings['autoplay_speed'] ?? 4000 ), 'pauseOnMouseEnter' => true ) : false,
				'navigation'    => 'yes' === ( $settings['show_arrows'] ?? 'yes' ),
				'pagination'    => 'yes' === ( $settings['show_dots'] ?? 'yes' ) ? array( 'el' => '.swiper-pagination', 'clickable' => true ) : false,
				'breakpoints'   => array(
					0                => array( 'slidesPerView' => $per_view['mobile'], 'spaceBetween' => $gaps['mobile'] ),
					$bps['tablet']   => array( 'slidesPerView' => $per_view['tablet'], 'spaceBetween' => $gaps['tablet'] ),
					$bps['desktop']  => array( 'slidesPerView' => $per_view['desktop'], 'spaceBetween' => $gaps['desktop'] ),
				),
			)
		);

		$style = esc_attr( $settings['card_style'] ?? 'card' );

		$has_dots   = 'yes' === ( $settings['show_dots'] ?? 'yes' );
		$has_arrows = 'yes' === ( $settings['show_arrows'] ?? 'yes' );

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'       => array( 'xtra-review-carousel', 'xtra-review-carousel--' . $style ),
				'data-swiper' => $swiper_cfg,
			)
		);
		$this->add_render_attribute( 'swiper', 'class', array_filter( array( 'swiper', 'xtra-review-carousel__swiper', $has_dots ? 'xtra-review-carousel__swiper--dots' : '' ) ) );
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div <?php $this->print_render_attribute_string( 'swiper' ); ?>>
				<div class="swiper-wrapper">
					<?php foreach ( $settings['reviews'] as $item ) :
						$rating = absint( $item['rating'] ?? 5 );
					?>
					<div class="swiper-slide">
						<div class="xtra-review-carousel__card" itemscope itemtype="https://schema.org/Review">
							<div class="xtra-review-carousel__stars" aria-label="<?php /* translators: %d: star rating from 1 to 5. */ echo esc_attr( sprintf( __( '%d out of 5 stars', 'talindo-addons-for-elementor' ), (int) $rating ) ); ?>">
								<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
								<span class="xtra-review-carousel__star <?php echo $i <= $rating ? 'xtra-review-carousel__star--filled' : 'xtra-review-carousel__star--empty'; ?>" aria-hidden="true">★</span>
								<?php endfor; ?>
								<?php if ( 'yes' === ( $item['verified'] ?? 'no' ) ) : ?>
								<span class="xtra-review-carousel__verified" title="<?php esc_attr_e( 'Verified', 'talindo-addons-for-elementor' ); ?>">✓</span>
								<?php endif; ?>
							</div>

							<?php if ( ! empty( $item['review'] ) ) : ?>
							<blockquote class="xtra-review-carousel__text" itemprop="reviewBody"><?php echo wp_kses_post( trim( $item['review'] ) ); ?></blockquote>
							<?php endif; ?>

							<div class="xtra-review-carousel__author">
								<?php if ( ! empty( $item['avatar']['url'] ) ) : ?>
								<img class="xtra-review-carousel__avatar" src="<?php echo esc_url( $item['avatar']['url'] ); ?>" alt="<?php echo esc_attr( $item['name'] ?? '' ); ?>" loading="lazy">
								<?php endif; ?>
								<div class="xtra-review-carousel__author-info">
									<?php if ( ! empty( $item['name'] ) ) : ?>
									<span class="xtra-review-carousel__name" itemprop="author"><?php echo esc_html( $item['name'] ); ?></span>
									<?php endif; ?>
									<?php if ( ! empty( $item['role'] ) ) : ?>
									<span class="xtra-review-carousel__role"><?php echo esc_html( $item['role'] ); ?></span>
									<?php endif; ?>
									<?php if ( ! empty( $item['source'] ) ) : ?>
									<span class="xtra-review-carousel__source"><?php echo esc_html( $item['source'] ); ?></span>
									<?php endif; ?>
								</div>
							</div>
						</div>
					</div>
					<?php endforeach; ?>
				</div>

				<?php if ( $has_arrows ) : ?>
				<button class="xtra-review-carousel__prev swiper-button-prev" aria-label="<?php esc_attr_e( 'Previous review', 'talindo-addons-for-elementor' ); ?>"></button>
				<button class="xtra-review-carousel__next swiper-button-next" aria-label="<?php esc_attr_e( 'Next review', 'talindo-addons-for-elementor' ); ?>"></button>
				<?php endif; ?>
				<?php if ( $has_dots ) : ?>
				<div class="swiper-pagination" aria-hidden="true"></div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
