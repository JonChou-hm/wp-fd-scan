<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Media Grid widget — filterable image gallery with masonry layout and lightbox.
 */
class Media_Grid extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-media-grid'; }
	public function get_title(): string { return esc_html__( 'Media Grid', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-gallery-grid'; }
	public function get_categories(): array { return array( 'xtra-general' ); }
	public function get_keywords(): array { return array( 'gallery', 'grid', 'masonry', 'filter', 'lightbox', 'media', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/media-grid/'; }
	public function get_script_depends(): array { return array( 'xtra-media-grid' ); }
	public function get_style_depends(): array { return array( 'xtra-media-grid', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function register_content_controls(): void {

		$this->start_controls_section(
			'section_items',
			array(
				'label' => esc_html__( 'Gallery Items', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'image',
			array(
				'label'   => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::MEDIA,
				'default' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'title',
			array(
				'label'       => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'category',
			array(
				'label'       => esc_html__( 'Category (for filter)', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'label_block' => true,
				'description' => esc_html__( 'e.g. "branding", "photography". Separate multiple with comma.', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater->add_control(
			'link',
			array(
				'label'       => esc_html__( 'External Link (optional)', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'description' => esc_html__( 'If set, this link opens instead of the lightbox.', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'items',
			array(
				'label'       => esc_html__( 'Items', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array( 'image' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ), 'category' => 'design' ),
					array( 'image' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ), 'category' => 'photo' ),
					array( 'image' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ), 'category' => 'design' ),
					array( 'image' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ), 'category' => 'video' ),
					array( 'image' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ), 'category' => 'photo' ),
					array( 'image' => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ), 'category' => 'design' ),
				),
				'title_field' => '{{ title || image.url }}',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Image_Size::get_type(),
			array( 'name' => 'image_size', 'default' => 'large' )
		);

		$this->end_controls_section();

		// ── Layout ─────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout & Filter', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'grid',
				'options' => array(
					'grid'    => esc_html__( 'Grid', 'talindo-addons-for-elementor' ),
					'masonry' => esc_html__( 'Masonry', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'columns',
			array(
				'label'          => esc_html__( 'Columns', 'talindo-addons-for-elementor' ),
				'type'           => \Elementor\Controls_Manager::NUMBER,
				'default'        => 3,
				'tablet_default' => 2,
				'mobile_default' => 1,
				'min'            => 1,
				'max'            => 6,
				'selectors'      => array(
					'{{WRAPPER}} .xtra-media-grid__grid' => 'grid-template-columns: repeat({{VALUE}}, 1fr);',
				),
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'      => esc_html__( 'Gap', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'default'    => array( 'size' => 16 ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 60 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-media-grid__grid' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'show_filter',
			array(
				'label'        => esc_html__( 'Show Filter Bar', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'all_label',
			array(
				'label'     => esc_html__( '"All" Button Label', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::TEXT,
				'default'   => esc_html__( 'All', 'talindo-addons-for-elementor' ),
				'condition' => array( 'show_filter' => 'yes' ),
			)
		);

		$this->add_control(
			'enable_lightbox',
			array(
				'label'        => esc_html__( 'Lightbox', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'hover_style',
			array(
				'label'   => esc_html__( 'Hover Overlay Style', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'fade',
				'options' => array(
					'fade'    => esc_html__( 'Fade Dark', 'talindo-addons-for-elementor' ),
					'slide-up'=> esc_html__( 'Slide Up', 'talindo-addons-for-elementor' ),
					'zoom'    => esc_html__( 'Zoom Image', 'talindo-addons-for-elementor' ),
					'none'    => esc_html__( 'None', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'animate_items',
			array(
				'label'        => esc_html__( 'Animate on Scroll', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		// ── Filter Bar ─────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_filter',
			array(
				'label'     => esc_html__( 'Filter Bar', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_filter' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'filter_align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array( 'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),   'icon' => 'eicon-text-align-left' ),
					'center'     => array( 'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ), 'icon' => 'eicon-text-align-center' ),
					'flex-end'   => array( 'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),  'icon' => 'eicon-text-align-right' ),
				),
				'default'   => 'center',
				'selectors' => array( '{{WRAPPER}} .xtra-media-grid__filter' => 'justify-content: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'filter_gap',
			array(
				'label'      => esc_html__( 'Button Gap', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'default'    => array( 'size' => 8 ),
				'selectors'  => array( '{{WRAPPER}} .xtra-media-grid__filter' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'filter_spacing',
			array(
				'label'      => esc_html__( 'Bar Bottom Spacing', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'default'    => array( 'size' => 20 ),
				'selectors'  => array( '{{WRAPPER}} .xtra-media-grid__filter' => 'margin-bottom: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'filter_typography',
				'label'    => esc_html__( 'Typography', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-media-grid__filter-btn',
			)
		);

		$this->start_controls_tabs( 'filter_tabs' );

		$this->start_controls_tab( 'filter_tab_normal', array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) ) );

		$this->add_control(
			'filter_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-media-grid__filter-btn' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'filter_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-media-grid__filter-btn' => 'background: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'filter_border',
				'selector' => '{{WRAPPER}} .xtra-media-grid__filter-btn',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab( 'filter_tab_hover', array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) ) );

		$this->add_control(
			'filter_color_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-media-grid__filter-btn:hover' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'filter_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-media-grid__filter-btn:hover' => 'background: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab( 'filter_tab_active', array( 'label' => esc_html__( 'Active', 'talindo-addons-for-elementor' ) ) );

		$this->add_control(
			'filter_active_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-media-grid__filter-btn.is-active' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'filter_active_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#7c3aed',
				'selectors' => array( '{{WRAPPER}} .xtra-media-grid__filter-btn.is-active' => 'background: {{VALUE}}; border-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_responsive_control(
			'filter_padding',
			array(
				'label'      => esc_html__( 'Button Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array( 'top' => '6', 'right' => '18', 'bottom' => '6', 'left' => '18', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-media-grid__filter-btn' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->add_responsive_control(
			'filter_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array( 'top' => '999', 'right' => '999', 'bottom' => '999', 'left' => '999', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-media-grid__filter-btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		// ── Items ──────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_item',
			array(
				'label' => esc_html__( 'Items', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'item_aspect_ratio',
			array(
				'label'     => esc_html__( 'Image Aspect Ratio', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''      => esc_html__( 'Auto', 'talindo-addons-for-elementor' ),
					'1/1'   => esc_html__( '1:1 Square', 'talindo-addons-for-elementor' ),
					'4/3'   => esc_html__( '4:3', 'talindo-addons-for-elementor' ),
					'3/2'   => esc_html__( '3:2', 'talindo-addons-for-elementor' ),
					'16/9'  => esc_html__( '16:9', 'talindo-addons-for-elementor' ),
					'3/4'   => esc_html__( '3:4 Portrait', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array(
					// The item box takes the ratio; the link fills it absolutely so the image is cropped (object-fit: cover) instead of leaving a band.
					'{{WRAPPER}} .xtra-media-grid__item'                        => 'aspect-ratio: {{VALUE}};',
					'{{WRAPPER}} .xtra-media-grid__item > .xtra-media-grid__link' => 'position: absolute; inset: 0; height: 100%;',
					'{{WRAPPER}} .xtra-media-grid__item .xtra-media-grid__img'  => 'width: 100%; height: 100%; object-fit: cover;',
				),
			)
		);

		$this->start_controls_tabs( 'item_tabs' );

		$this->start_controls_tab( 'item_tab_normal', array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) ) );

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'item_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-media-grid__item',
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'item_border',
				'selector' => '{{WRAPPER}} .xtra-media-grid__item',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'item_shadow',
				'selector' => '{{WRAPPER}} .xtra-media-grid__item',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab( 'item_tab_hover', array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) ) );

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'     => 'item_border_hover',
				'selector' => '{{WRAPPER}} .xtra-media-grid__item:hover',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'item_shadow_hover',
				'selector' => '{{WRAPPER}} .xtra-media-grid__item:hover',
			)
		);

		$this->add_control(
			'item_img_scale',
			array(
				'label'     => esc_html__( 'Image Scale', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 1, 'max' => 1.5, 'step' => 0.01 ) ),
				'default'   => array( 'size' => 1.08 ),
				'selectors' => array( '{{WRAPPER}} .xtra-media-grid__item:hover .xtra-media-grid__img' => 'transform: scale({{SIZE}});' ),
			)
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_responsive_control(
			'item_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array( 'top' => '8', 'right' => '8', 'bottom' => '8', 'left' => '8', 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-media-grid__item' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->add_control(
			'item_transition',
			array(
				'label'     => esc_html__( 'Transition Duration (ms)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 100, 'max' => 1000, 'step' => 50 ) ),
				'default'   => array( 'size' => 300 ),
				'selectors' => array(
					'{{WRAPPER}} .xtra-media-grid__item'    => 'transition-duration: {{SIZE}}ms;',
					'{{WRAPPER}} .xtra-media-grid__img'     => 'transition-duration: {{SIZE}}ms;',
					'{{WRAPPER}} .xtra-media-grid__overlay' => 'transition-duration: {{SIZE}}ms;',
				),
			)
		);

		$this->end_controls_section();

		// ── Overlay ────────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_overlay',
			array(
				'label'     => esc_html__( 'Overlay', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'hover_style!' => 'none' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'overlay_bg',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .xtra-media-grid__overlay',
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
			)
		);

		$this->add_responsive_control(
			'overlay_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-media-grid__overlay' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		// ── Item Title ─────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_title',
			array(
				'label' => esc_html__( 'Item Title', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .xtra-media-grid__title',
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-media-grid__title' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'zoom_icon_size',
			array(
				'label'     => esc_html__( 'Zoom Icon Size', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SLIDER,
				'size_units'=> array( 'px', 'em' ),
				'range'     => array( 'px' => array( 'min' => 10, 'max' => 60 ) ),
				'default'   => array( 'size' => 28 ),
				'selectors' => array( '{{WRAPPER}} .xtra-media-grid__zoom-icon' => 'font-size: {{SIZE}}{{UNIT}};' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'zoom_icon_color',
			array(
				'label'     => esc_html__( 'Zoom Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .xtra-media-grid__zoom-icon' => 'color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// ── Lightbox ───────────────────────────────────────────────────────
		$this->start_controls_section(
			'section_style_lightbox',
			array(
				'label'     => esc_html__( 'Lightbox', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'enable_lightbox' => 'yes' ),
			)
		);

		$this->add_control(
			'lightbox_bg',
			array(
				'label'     => esc_html__( 'Backdrop Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => 'rgba(0,0,0,0.88)',
				'selectors' => array( '{{WRAPPER}} .xtra-media-grid__lightbox-backdrop' => 'background: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'lightbox_caption_typography',
				'label'    => esc_html__( 'Caption Typography', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-media-grid__lightbox-caption',
			)
		);

		$this->add_control(
			'lightbox_caption_color',
			array(
				'label'     => esc_html__( 'Caption Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#d1d5db',
				'selectors' => array( '{{WRAPPER}} .xtra-media-grid__lightbox-caption' => 'color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		// Collect unique categories.
		$categories = array();
		foreach ( $settings['items'] as $item ) {
			if ( ! empty( $item['category'] ) ) {
				$cats = array_map( 'trim', explode( ',', $item['category'] ) );
				foreach ( $cats as $cat ) {
					if ( $cat && ! in_array( $cat, $categories, true ) ) {
						$categories[] = $cat;
					}
				}
			}
		}

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'          => array( 'xtra-media-grid', 'xtra-media-grid--hover-' . esc_attr( $settings['hover_style'] ?? 'fade' ) ),
				'data-layout'    => esc_attr( $settings['layout'] ?? 'grid' ),
				'data-lightbox'  => ( 'yes' === ( $settings['enable_lightbox'] ?? 'yes' ) ) ? '1' : '0',
				'data-animate'   => ( 'yes' === ( $settings['animate_items'] ?? 'yes' ) ) ? '1' : '0',
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>

			<?php if ( 'yes' === ( $settings['show_filter'] ?? 'yes' ) && ! empty( $categories ) ) : ?>
			<div class="xtra-media-grid__filter" role="group" aria-label="<?php esc_attr_e( 'Filter gallery', 'talindo-addons-for-elementor' ); ?>">
				<button class="xtra-media-grid__filter-btn is-active" data-filter="*" aria-pressed="true">
					<?php echo esc_html( $settings['all_label'] ?? __( 'All', 'talindo-addons-for-elementor' ) ); ?>
				</button>
				<?php foreach ( $categories as $cat ) : ?>
				<button class="xtra-media-grid__filter-btn" data-filter="<?php echo esc_attr( sanitize_html_class( $cat ) ); ?>" aria-pressed="false">
					<?php echo esc_html( $cat ); ?>
				</button>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>

			<div class="xtra-media-grid__grid">
				<?php foreach ( $settings['items'] as $index => $item ) :
					$img_src   = ! empty( $item['image']['url'] ) ? $item['image']['url'] : \Elementor\Utils::get_placeholder_image_src();
					$alt       = ! empty( $item['title'] ) ? $item['title'] : '';
					$cats      = ! empty( $item['category'] ) ? array_map( 'trim', explode( ',', $item['category'] ) ) : array();
					$cat_cls   = implode( ' ', array_map( 'sanitize_html_class', $cats ) );
					$has_link  = ! empty( $item['link']['url'] );
					$lightbox  = 'yes' === ( $settings['enable_lightbox'] ?? 'yes' ) && ! $has_link;

					$this->add_render_attribute( 'media-item-' . $index, array(
						'class'        => array( 'xtra-media-grid__item', $cat_cls ),
						'data-category'=> implode( ',', array_map( 'sanitize_html_class', $cats ) ),
					) );
				?>
				<div <?php $this->print_render_attribute_string( 'media-item-' . $index ); ?>>
					<?php if ( $lightbox ) : ?>
					<a href="<?php echo esc_url( $item['image']['url'] ); ?>" class="xtra-media-grid__link xtra-media-grid__link--lightbox" data-title="<?php echo esc_attr( $alt ); ?>">
					<?php elseif ( $has_link ) : ?>
					<a href="<?php echo esc_url( $item['link']['url'] ); ?>" class="xtra-media-grid__link"<?php echo ! empty( $item['link']['is_external'] ) ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
					<?php else : ?>
					<div class="xtra-media-grid__link">
					<?php endif; ?>

						<img class="xtra-media-grid__img" src="<?php echo esc_url( $img_src ); ?>" alt="<?php echo esc_attr( $alt ); ?>" loading="lazy">
						<div class="xtra-media-grid__overlay" aria-hidden="true">
							<?php if ( $lightbox ) : ?>
							<span class="xtra-media-grid__zoom-icon">&#43;</span>
							<?php endif; ?>
							<?php if ( ! empty( $item['title'] ) ) : ?>
							<span class="xtra-media-grid__title"><?php echo esc_html( $item['title'] ); ?></span>
							<?php endif; ?>
						</div>

					<?php if ( $lightbox || $has_link ) : ?></a><?php else : ?></div><?php endif; ?>
				</div>
				<?php endforeach; ?>
			</div>

			<?php /* Lightbox modal — structure built/controlled by JS */ ?>
			<div class="xtra-media-grid__lightbox" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Image lightbox', 'talindo-addons-for-elementor' ); ?>" hidden>
				<div class="xtra-media-grid__lightbox-backdrop"></div>
				<div class="xtra-media-grid__lightbox-content">
					<button class="xtra-media-grid__lightbox-close" aria-label="<?php esc_attr_e( 'Close lightbox', 'talindo-addons-for-elementor' ); ?>">&#215;</button>
					<img class="xtra-media-grid__lightbox-img" src="" alt="">
					<p class="xtra-media-grid__lightbox-caption"></p>
					<button class="xtra-media-grid__lightbox-prev" aria-label="<?php esc_attr_e( 'Previous image', 'talindo-addons-for-elementor' ); ?>">&#8249;</button>
					<button class="xtra-media-grid__lightbox-next" aria-label="<?php esc_attr_e( 'Next image', 'talindo-addons-for-elementor' ); ?>">&#8250;</button>
				</div>
			</div>
		</div>
		<?php
	}
}
