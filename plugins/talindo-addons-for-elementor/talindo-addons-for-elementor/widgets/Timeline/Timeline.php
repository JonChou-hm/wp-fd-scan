<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Timeline widget — vertical and horizontal animated timeline with scroll reveal.
 */
class Timeline extends \Elementor\Widget_Base {

	public function get_name(): string { return 'xtra-timeline'; }
	public function get_title(): string { return esc_html__( 'Timeline', 'talindo-addons-for-elementor' ); }
	public function get_icon(): string { return 'eicon-time-line'; }
	public function get_categories(): array { return array( 'xtra-creative' ); }
	public function get_keywords(): array { return array( 'timeline', 'history', 'events', 'roadmap', 'steps', 'xtra' ); }
	public function get_custom_help_url(): string { return 'https://xtra-addons.com/docs/timeline/'; }
	public function get_script_depends(): array { return array( 'xtra-timeline' ); }
	public function get_style_depends(): array { return array( 'xtra-timeline', 'xtra-base' ); }
	public function has_widget_inner_wrapper(): bool { return false; }
	protected function is_dynamic_content(): bool { return false; }

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function register_content_controls(): void {

		$this->start_controls_section(
			'section_events',
			array(
				'label' => esc_html__( 'Timeline Events', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'date',
			array(
				'label'       => esc_html__( 'Date / Label', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '2024',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'title',
			array(
				'label'       => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Event Title', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'description',
			array(
				'label'   => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::TEXTAREA,
				'default' => esc_html__( 'A brief description of this event.', 'talindo-addons-for-elementor' ),
				'rows'    => 4,
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'image',
			array(
				'label'   => esc_html__( 'Image (optional)', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::MEDIA,
				'dynamic' => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'icon',
			array(
				'label'   => esc_html__( 'Node Icon', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::ICONS,
				'default' => array( 'value' => 'fas fa-circle', 'library' => 'fa-solid' ),
			)
		);

		$repeater->add_control(
			'accent_color',
			array(
				'label' => esc_html__( 'Accent Color', 'talindo-addons-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::COLOR,
			)
		);

		$this->add_control(
			'events',
			array(
				'label'       => esc_html__( 'Events', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array( 'date' => '2022', 'title' => esc_html__( 'Founded', 'talindo-addons-for-elementor' ),    'description' => esc_html__( 'Company started with a bold idea.', 'talindo-addons-for-elementor' ) ),
					array( 'date' => '2023', 'title' => esc_html__( 'Launched', 'talindo-addons-for-elementor' ),   'description' => esc_html__( 'First product shipped to customers.', 'talindo-addons-for-elementor' ) ),
					array( 'date' => '2024', 'title' => esc_html__( 'Milestone', 'talindo-addons-for-elementor' ),  'description' => esc_html__( 'Reached 10,000 happy customers.', 'talindo-addons-for-elementor' ) ),
				),
				'title_field' => '{{ date }} — {{ title }}',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_settings',
			array(
				'label' => esc_html__( 'Layout & Animation', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'orientation',
			array(
				'label'   => esc_html__( 'Orientation', 'talindo-addons-for-elementor' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'vertical',
				'options' => array(
					'vertical'   => esc_html__( 'Vertical', 'talindo-addons-for-elementor' ),
					'horizontal' => esc_html__( 'Horizontal', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'alternating',
			array(
				'label'        => esc_html__( 'Alternating Sides', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'On: cards zig-zag left and right of a centred line (stacks into one column on mobile). Off: one column.', 'talindo-addons-for-elementor' ),
				'condition'    => array( 'orientation' => 'vertical' ),
			)
		);

		$this->add_control(
			'line_side',
			array(
				'label'     => esc_html__( 'Line Side', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'left',
				'options'   => array(
					'left'  => esc_html__( 'Left (cards on the right)', 'talindo-addons-for-elementor' ),
					'right' => esc_html__( 'Right (cards on the left)', 'talindo-addons-for-elementor' ),
				),
				'condition' => array(
					'orientation'  => 'vertical',
					'alternating!' => 'yes',
				),
			)
		);

		$this->add_control(
			'animate_on_scroll',
			array(
				'label'        => esc_html__( 'Animate on Scroll', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'animation_type',
			array(
				'label'     => esc_html__( 'Animation', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::SELECT,
				'default'   => 'fade-up',
				'options'   => array(
					'fade-up'    => esc_html__( 'Fade Up', 'talindo-addons-for-elementor' ),
					'fade-in'    => esc_html__( 'Fade In', 'talindo-addons-for-elementor' ),
					'slide-left' => esc_html__( 'Slide from Left', 'talindo-addons-for-elementor' ),
					'zoom-in'    => esc_html__( 'Zoom In', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'animate_on_scroll' => 'yes' ),
			)
		);

		$this->add_control(
			'stagger',
			array(
				'label'     => esc_html__( 'Stagger Delay (ms)', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'default'   => 150,
				'min'       => 0,
				'max'       => 1000,
				'condition' => array( 'animate_on_scroll' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls(): void {

		// Layout.
		$this->start_controls_section(
			'section_style_layout',
			array(
				'label' => esc_html__( 'Layout', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'layout_events_gap',
			array(
				'label'      => esc_html__( 'Space Between Events', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 120 ),
				),
				'default'    => array(
					'size' => 48,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline__events' => 'gap: {{SIZE}}{{UNIT}};',
				),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'layout_column_gap',
			array(
				'label'      => esc_html__( 'Card to Node Gap', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 64 ) ),
				'default'    => array(
					'size' => 16,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline--vertical .xtra-timeline__event' => 'column-gap: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'orientation' => 'vertical' ),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'layout_wrapper_padding',
			array(
				'label'      => esc_html__( 'Wrapper Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}}' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'layout_line_offset',
			array(
				'label'       => esc_html__( 'Line Horizontal Offset', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Shift the centred line of the zig-zag layout. Ignored in the single-column layout (and on mobile), where the line always runs through the nodes.', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::SLIDER,
				'size_units'  => array( 'px', '%' ),
				'range'       => array(
					'px' => array( 'min' => -80, 'max' => 80 ),
					'%'  => array( 'min' => -50, 'max' => 50 ),
				),
				'default'     => array(
					'size' => 0,
					'unit' => 'px',
				),
				'selectors'   => array(
					'{{WRAPPER}} .xtra-timeline--alternating' => '--xtra-tl-line-offset: {{SIZE}}{{UNIT}};',
				),
				'condition'   => array(
					'orientation' => 'vertical',
					'alternating' => 'yes',
				),
				'render_type' => 'ui',
			)
		);

		$this->end_controls_section();

		// Timeline line.
		$this->start_controls_section(
			'section_style_line',
			array(
				'label' => esc_html__( 'Timeline Line', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'      => 'line_bg',
				'types'     => array( 'classic', 'gradient' ),
				'exclude'   => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector'  => '{{WRAPPER}} .xtra-timeline__line',
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'line_thickness',
			array(
				'label'      => esc_html__( 'Thickness', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 1, 'max' => 16 ) ),
				'default'    => array(
					'size' => 2,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline--vertical .xtra-timeline__line-wrap' => 'width: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-timeline--vertical .xtra-timeline__line'       => 'width: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-timeline--horizontal .xtra-timeline__line-wrap' => 'height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-timeline--horizontal .xtra-timeline__line'    => 'height: {{SIZE}}{{UNIT}};',
				),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'line_radius',
			array(
				'label'      => esc_html__( 'Caps Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 24 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline__line' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
				'render_type' => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'        => 'line_shadow',
				'selector'    => '{{WRAPPER}} .xtra-timeline__line',
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'line_z_index',
			array(
				'label'     => esc_html__( 'Z-Index', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'min'       => 0,
				'max'       => 50,
				'default'   => 0,
				'selectors' => array(
					'{{WRAPPER}} .xtra-timeline__line-wrap' => 'z-index: {{VALUE}};',
				),
				'render_type' => 'ui',
			)
		);

		$this->end_controls_section();

		// Node.
		$this->start_controls_section(
			'section_style_node',
			array(
				'label' => esc_html__( 'Node', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->start_controls_tabs( 'node_style_tabs' );

		$this->start_controls_tab(
			'node_style_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'        => 'node_bg',
				'types'       => array( 'classic', 'gradient' ),
				'exclude'     => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector'    => '{{WRAPPER}} .xtra-timeline__node',
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'node_icon_color',
			array(
				'label'        => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'default'      => '#ffffff',
				'selectors'    => array(
					'{{WRAPPER}} .xtra-timeline__node i'   => 'color: {{VALUE}};',
					'{{WRAPPER}} .xtra-timeline__node svg' => 'color: {{VALUE}}; fill: {{VALUE}};',
				),
				'render_type'  => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'        => 'node_border',
				'selector'    => '{{WRAPPER}} .xtra-timeline__node',
				'render_type' => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'        => 'node_shadow',
				'selector'    => '{{WRAPPER}} .xtra-timeline__node',
				'render_type' => 'ui',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'node_style_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'node_bg_hover',
			array(
				'label'        => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'selectors'    => array( '{{WRAPPER}} .xtra-timeline__node:hover' => 'background-color: {{VALUE}};' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_control(
			'node_icon_color_hover',
			array(
				'label'        => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'selectors'    => array(
					'{{WRAPPER}} .xtra-timeline__node:hover i'   => 'color: {{VALUE}};',
					'{{WRAPPER}} .xtra-timeline__node:hover svg' => 'color: {{VALUE}}; fill: {{VALUE}};',
				),
				'render_type'  => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'        => 'node_shadow_hover',
				'selector'    => '{{WRAPPER}} .xtra-timeline__node:hover',
				'render_type' => 'ui',
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'node_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 0, 'max' => 1, 'step' => 0.05 ) ),
				'default'    => array(
					'size' => 0.25,
					'unit' => 's',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline__node' => 'transition: background-color {{SIZE}}{{UNIT}}, color {{SIZE}}{{UNIT}}, box-shadow {{SIZE}}{{UNIT}}, transform {{SIZE}}{{UNIT}}, border-color {{SIZE}}{{UNIT}};',
				),
				'separator'  => 'before',
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'node_width',
			array(
				'label'      => esc_html__( 'Width', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 20, 'max' => 120 ) ),
				'default'    => array(
					'size' => 40,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline__node' => 'width: {{SIZE}}{{UNIT}}; min-width: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-timeline'       => '--xtra-tl-node-w: {{SIZE}}{{UNIT}};',
				),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'node_height',
			array(
				'label'      => esc_html__( 'Height', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 20, 'max' => 120 ) ),
				'default'    => array(
					'size' => 40,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline__node' => 'height: {{SIZE}}{{UNIT}}; min-height: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-timeline'       => '--xtra-tl-node-h: {{SIZE}}{{UNIT}};',
				),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'node_icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 8, 'max' => 48 ) ),
				'default'    => array(
					'size' => 16,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline__node'    => 'font-size: {{SIZE}}{{UNIT}};',
					'{{WRAPPER}} .xtra-timeline__node svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'node_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'default'    => array(
					'top'    => '50',
					'right'  => '50',
					'bottom' => '50',
					'left'   => '50',
					'unit'   => '%',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline__node' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'node_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline__node' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'node_offset_top',
			array(
				'label'      => esc_html__( 'Offset Top', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 48 ) ),
				'default'    => array(
					'size' => 8,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline--vertical .xtra-timeline__node' => 'padding-top: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'orientation' => 'vertical' ),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'node_z_index',
			array(
				'label'     => esc_html__( 'Z-Index', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'min'       => 0,
				'max'       => 50,
				'default'   => 3,
				'selectors' => array( '{{WRAPPER}} .xtra-timeline__node' => 'z-index: {{VALUE}};' ),
				'render_type' => 'ui',
			)
		);

		$this->end_controls_section();

		// Content card.
		$this->start_controls_section(
			'section_style_card',
			array(
				'label' => esc_html__( 'Content Card', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->start_controls_tabs( 'card_style_tabs' );

		$this->start_controls_tab(
			'card_style_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'        => 'card_bg',
				'types'       => array( 'classic', 'gradient' ),
				'selector'    => '{{WRAPPER}} .xtra-timeline__card',
				'render_type' => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'        => 'card_shadow',
				'selector'    => '{{WRAPPER}} .xtra-timeline__card',
				'render_type' => 'ui',
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'card_style_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'        => 'card_bg_hover',
				'types'       => array( 'classic', 'gradient' ),
				'selector'    => '{{WRAPPER}} .xtra-timeline__card:hover',
				'render_type' => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'        => 'card_shadow_hover',
				'selector'    => '{{WRAPPER}} .xtra-timeline__card:hover',
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'card_hover_lift',
			array(
				'label'      => esc_html__( 'Lift (px)', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 24 ) ),
				'default'    => array( 'size' => 2 ),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline__card:hover' => 'transform: translateY(-{{SIZE}}{{UNIT}});',
				),
				'render_type' => 'ui',
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_responsive_control(
			'card_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 0, 'max' => 1, 'step' => 0.05 ) ),
				'default'    => array(
					'size' => 0.3,
					'unit' => 's',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline__card' => 'transition: background {{SIZE}}{{UNIT}}, box-shadow {{SIZE}}{{UNIT}}, transform {{SIZE}}{{UNIT}}, border-color {{SIZE}}{{UNIT}};',
				),
				'separator'  => 'before',
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'card_accent_heading',
			array(
				'label'       => esc_html__( 'Accent Bar', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Bar color is set per item in the repeater (Accent Color), or falls back to the theme default.', 'talindo-addons-for-elementor' ),
				'type'        => \Elementor\Controls_Manager::HEADING,
				'separator'   => 'before',
			)
		);

		$this->add_responsive_control(
			'card_accent_width',
			array(
				'label'      => esc_html__( 'Bar Width', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 12 ) ),
				'default'    => array(
					'size' => 3,
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline__card' => 'border-top-width: {{SIZE}}{{UNIT}}; border-top-style: solid;',
				),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'default'    => array(
					'top'    => '20',
					'right'  => '24',
					'bottom' => '20',
					'left'   => '24',
					'unit'   => 'px',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-timeline__card' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'card_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'default'    => array(
					'top'    => '12',
					'right'  => '12',
					'bottom' => '12',
					'left'   => '12',
					'unit'   => 'px',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-timeline__card' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
				'render_type' => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'        => 'card_border',
				'selector'    => '{{WRAPPER}} .xtra-timeline__card',
				'render_type' => 'ui',
			)
		);

		$this->end_controls_section();

		// Typography.
		$this->start_controls_section(
			'section_style_typography',
			array(
				'label' => esc_html__( 'Typography', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'date_typo_heading',
			array(
				'label' => esc_html__( 'Date / Label', 'talindo-addons-for-elementor' ),
				'type'  => \Elementor\Controls_Manager::HEADING,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'        => 'date_typography',
				'selector'    => '{{WRAPPER}} .xtra-timeline__date',
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'date_color',
			array(
				'label'        => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'default'      => '#7c3aed',
				'selectors'    => array( '{{WRAPPER}} .xtra-timeline__date' => 'color: {{VALUE}};' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_responsive_control(
			'date_spacing',
			array(
				'label'      => esc_html__( 'Spacing Below', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 48 ) ),
				'default'    => array(
					'size' => 6,
					'unit' => 'px',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-timeline__date' => 'margin-bottom: {{SIZE}}{{UNIT}};' ),
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'title_typo_heading',
			array(
				'label'     => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'        => 'title_typography',
				'selector'    => '{{WRAPPER}} .xtra-timeline__title',
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'        => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'default'      => '#111827',
				'selectors'    => array( '{{WRAPPER}} .xtra-timeline__title' => 'color: {{VALUE}};' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_responsive_control(
			'title_spacing',
			array(
				'label'      => esc_html__( 'Spacing Below', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 48 ) ),
				'default'    => array(
					'size' => 10,
					'unit' => 'px',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-timeline__title' => 'margin-bottom: {{SIZE}}{{UNIT}};' ),
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'desc_typo_heading',
			array(
				'label'     => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'        => 'desc_typography',
				'selector'    => '{{WRAPPER}} .xtra-timeline__desc',
				'render_type' => 'ui',
			)
		);

		$this->add_control(
			'desc_color',
			array(
				'label'        => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'         => \Elementor\Controls_Manager::COLOR,
				'default'      => '#6b7280',
				'selectors'    => array( '{{WRAPPER}} .xtra-timeline__desc' => 'color: {{VALUE}};' ),
				'render_type'  => 'ui',
			)
		);

		$this->add_responsive_control(
			'desc_spacing_top',
			array(
				'label'      => esc_html__( 'Spacing Above', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 48 ) ),
				'selectors'  => array( '{{WRAPPER}} .xtra-timeline__desc' => 'margin-top: {{SIZE}}{{UNIT}};' ),
				'render_type' => 'ui',
			)
		);

		$this->end_controls_section();

		// Card image.
		$this->start_controls_section(
			'section_style_card_image',
			array(
				'label' => esc_html__( 'Card Image', 'talindo-addons-for-elementor' ),
				'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'card_image_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'default'    => array(
					'top'    => '6',
					'right'  => '6',
					'bottom' => '6',
					'left'   => '6',
					'unit'   => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline__image' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'card_image_margin',
			array(
				'label'      => esc_html__( 'Margin', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'default'    => array(
					'top'    => '10',
					'right'  => '0',
					'bottom' => '10',
					'left'   => '0',
					'unit'   => 'px',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-timeline__image' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
				'render_type' => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'        => 'card_image_border',
				'selector'    => '{{WRAPPER}} .xtra-timeline__image img',
				'render_type' => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'        => 'card_image_shadow',
				'selector'    => '{{WRAPPER}} .xtra-timeline__image',
				'render_type' => 'ui',
			)
		);

		$this->add_responsive_control(
			'card_image_max_height',
			array(
				'label'      => esc_html__( 'Max Height', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array( 'min' => 80, 'max' => 600 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .xtra-timeline__image img' => 'max-height: {{SIZE}}{{UNIT}}; object-fit: cover;',
				),
				'render_type' => 'ui',
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Css_Filter::get_type(),
			array(
				'name'        => 'card_image_css',
				'selector'    => '{{WRAPPER}} .xtra-timeline__image img',
				'render_type' => 'ui',
			)
		);

		$this->start_controls_tabs( 'card_image_filter_tabs' );

		$this->start_controls_tab(
			'card_image_css_hover_tab',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->add_group_control(
			\Elementor\Group_Control_Css_Filter::get_type(),
			array(
				'name'        => 'card_image_css_hover',
				'selector'    => '{{WRAPPER}} .xtra-timeline__card:hover .xtra-timeline__image img',
				'render_type' => 'ui',
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->end_controls_section();

		// Scroll animation.
		$this->start_controls_section(
			'section_style_animation',
			array(
				'label'     => esc_html__( 'Scroll Animation', 'talindo-addons-for-elementor' ),
				'tab'       => \Elementor\Controls_Manager::TAB_STYLE,
				'condition' => array( 'animate_on_scroll' => 'yes' ),
			)
		);

		$this->add_control(
			'anim_duration',
			array(
				'label'      => esc_html__( 'Duration (s)', 'talindo-addons-for-elementor' ),
				'type'       => \Elementor\Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array( 's' => array( 'min' => 0.2, 'max' => 2, 'step' => 0.05 ) ),
				'default'    => array(
					'size' => 0.5,
					'unit' => 's',
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-animate="1"] .xtra-timeline__event' => 'transition-duration: {{SIZE}}{{UNIT}};',
				),
				'render_type' => 'ui',
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$orientation = ( 'horizontal' === ( $settings['orientation'] ?? 'vertical' ) ) ? 'horizontal' : 'vertical';
		$classes     = array( 'xtra-timeline', 'xtra-timeline--' . $orientation );
		if ( 'vertical' === $orientation ) {
			if ( 'yes' === ( $settings['alternating'] ?? 'yes' ) ) {
				$classes[] = 'xtra-timeline--alternating';
			} else {
				$classes[] = 'xtra-timeline--single';
				$classes[] = 'xtra-timeline--side-' . ( 'right' === ( $settings['line_side'] ?? 'left' ) ? 'right' : 'left' );
			}
		}

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'           => $classes,
				'data-layout'     => $orientation,
				'data-animate'    => ( 'yes' === ( $settings['animate_on_scroll'] ?? 'yes' ) ) ? '1' : '0',
				'data-anim-type'  => esc_attr( $settings['animation_type'] ?? 'fade-up' ),
				'data-stagger'    => absint( $settings['stagger'] ?? 150 ),
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div class="xtra-timeline__line-wrap">
				<div class="xtra-timeline__line"></div>
			</div>
			<div class="xtra-timeline__events">
				<?php foreach ( $settings['events'] as $index => $event ) :
					$accent = \Xtra\Addons\Css::color( $event['accent_color'] ?? '' );
					$has_img = ! empty( $event['image']['url'] );
				?>
				<div class="xtra-timeline__event" data-index="<?php echo absint( $index ); ?>"<?php echo $accent ? ' style="--xtra-tl-accent:' . esc_attr( $accent ) . '"' : ''; ?>>
					<div class="xtra-timeline__node" aria-hidden="true">
						<?php if ( ! empty( $event['icon']['value'] ) ) : ?>
							<?php \Elementor\Icons_Manager::render_icon( $event['icon'], array( 'aria-hidden' => 'true' ) ); ?>
						<?php endif; ?>
					</div>
					<div class="xtra-timeline__card">
						<?php if ( ! empty( $event['date'] ) ) : ?>
						<span class="xtra-timeline__date"><?php echo esc_html( $event['date'] ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $event['title'] ) ) : ?>
						<h3 class="xtra-timeline__title"><?php echo esc_html( $event['title'] ); ?></h3>
						<?php endif; ?>
						<?php if ( $has_img ) : ?>
						<div class="xtra-timeline__image">
							<img src="<?php echo esc_url( $event['image']['url'] ); ?>" alt="<?php echo esc_attr( $event['title'] ?? '' ); ?>" loading="lazy">
						</div>
						<?php endif; ?>
						<?php if ( ! empty( $event['description'] ) ) : ?>
						<p class="xtra-timeline__desc"><?php echo wp_kses_post( $event['description'] ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
