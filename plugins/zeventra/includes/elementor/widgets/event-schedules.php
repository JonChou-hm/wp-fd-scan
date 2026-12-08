<?php

namespace Zeventra\Elementor\Widgets;

if ( ! defined( 'ABSPATH' ) ) exit;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;

class Event_Schedule extends Widget_Base {

    public function get_name() {
        return 'zozo_event_schedule';
    }

    public function get_title() {
        return __('Zeventra Event Schedule', 'zeventra');
    }

    public function get_icon() {
        return 'eicon-time-line zozo-ec-ele-icon';
    }

    public function get_categories() {
        return ['zozo-elements'];
    }

    public function get_script_depends() {
        return [ 'zozo-event-filter','zozo-swiper-el' ];
    }

    public function get_style_depends() {
        return [ 'zozo-event-filter','zozo-swiper-el-styles' ];
    }



    protected function register_controls() {

        $helper = new \Zeventra_Event_Builder\Helper\Event_Query_Helper();

        $schedules = $helper->get_posts( 'zozo_schedule' );

        /**
         * CONTENT
         */
        $this->start_controls_section(
            'content_section',
            [
                'label' => __( 'Content', 'zeventra' ),
            ]
        );

        $this->add_control(
            'source',
            [
                'label'   => __( 'Schedule Source', 'zeventra' ),
                'type'    => \Elementor\Controls_Manager::SELECT,
                'default' => 'auto',
                'options' => [
                    'auto'   => __( 'Latest Schedule', 'zeventra' ),
                    'manual' => __( 'Select Schedule', 'zeventra' ),
                ],
            ]
        );

        $this->add_control(
            'schedule_id',
            [
                'label'     => __( 'Select Schedule', 'zeventra' ),
                'type'      => \Elementor\Controls_Manager::SELECT,
                'options'   => $schedules,
                'condition' => [
                    'source' => 'manual',
                ],
            ]
        );

        $this->add_control(
            'layout_source',
            [
                'label'   => __( 'Layout Source', 'zeventra' ),
                'type'    => \Elementor\Controls_Manager::SELECT,
                'default' => 'backend',
                'options' => [
                    'backend' => __( 'Use Backend Layout', 'zeventra' ),
                    'custom'  => __( 'Custom Layout', 'zeventra' ),
                ],
            ]
        );

        $this->add_control(
            'layout',
            [
                'label'   => __( 'Custom Layout', 'zeventra' ),
                'type'    => \Elementor\Controls_Manager::SELECT,
                'default' => 'list',
                'options' => [
                    'list'   => __( 'List', 'zeventra' ),
                    'tabs'   => __( 'Tabs', 'zeventra' ),
                    'slider' => __( 'Slider', 'zeventra' ),
                ],
                'condition' => [
                    'layout_source' => 'custom',
                ],
            ]
        );

        $this->add_control(
            'show_title',
            [
                'label'        => __( 'Show Title', 'zeventra' ),
                'type'         => \Elementor\Controls_Manager::SWITCHER,
                'label_on'     => __( 'Show', 'zeventra' ),
                'label_off'    => __( 'Hide', 'zeventra' ),
                'return_value' => 'yes',
                'default'      => 'yes',
            ]
        );

        $this->add_control(
            'enable_tooltip',
            [
                'label'        => __( 'Speaker Tooltip', 'zeventra' ),
                'type'         => \Elementor\Controls_Manager::SWITCHER,
                'label_on'     => __( 'Yes', 'zeventra' ),
                'label_off'    => __( 'No', 'zeventra' ),
                'return_value' => 'yes',
                'default'      => 'yes',
            ]
        );

        $this->add_control(
            'show_button',
            [
                'label'        => __( 'Show Button', 'zeventra' ),
                'type'         => \Elementor\Controls_Manager::SWITCHER,
                'return_value' => 'yes',
            ]
        );

        $this->add_control(
            'button_text',
            [
                'label'     => __( 'Button Text', 'zeventra' ),
                'type'      => \Elementor\Controls_Manager::TEXT,
                'default'   => __( 'View Schedule', 'zeventra' ),
                'condition' => [
                    'show_button' => 'yes',
                ],
            ]
        );

        $this->end_controls_section();

        /**
         * SLIDER SETTINGS
         */
        $this->start_controls_section(
            'slider_settings',
            [
                'label' => __( 'Slider Settings', 'zeventra' ),
            ]
        );

        $this->add_control(
            'slider_loop',
            [
                'label'        => __( 'Loop', 'zeventra' ),
                'type'         => \Elementor\Controls_Manager::SWITCHER,
                'return_value' => 'yes',
                'default'      => 'yes',
            ]
        );

        $this->add_control(
            'slider_autoplay',
            [
                'label'        => __( 'Autoplay', 'zeventra' ),
                'type'         => \Elementor\Controls_Manager::SWITCHER,
                'return_value' => 'yes',
                'default'      => 'yes',
            ]
        );

        $this->add_control(
            'slider_autoplay_speed',
            [
                'label'   => __( 'Autoplay Speed', 'zeventra' ),
                'type'    => \Elementor\Controls_Manager::NUMBER,
                'default' => 3000,
                'condition' => [
                    'slider_autoplay' => 'yes',
                ],
            ]
        );

        $this->add_control(
            'slider_nav',
            [
                'label'        => __( 'Navigation', 'zeventra' ),
                'type'         => \Elementor\Controls_Manager::SWITCHER,
                'return_value' => 'yes',
                'default'      => 'yes',
            ]
        );

        $this->add_control(
            'slider_pagination',
            [
                'label'        => __( 'Pagination', 'zeventra' ),
                'type'         => \Elementor\Controls_Manager::SWITCHER,
                'return_value' => 'yes',
                'default'      => 'yes',
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_wrapper',
            [
                'label' => __('Wrapper', 'zeventra'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Background::get_type(),
            [
                'name' => 'wrapper_bg',
                'selector' => '{{WRAPPER}} .zozo-schedule-wrapper',
            ]
        );

        $this->add_responsive_control(
            'wrapper_padding',
            [
                'label' => __('Padding', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::DIMENSIONS,
                'selectors' => [
                    '{{WRAPPER}} .zozo-schedule-wrapper' =>
                        'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Border::get_type(),
            [
                'name' => 'wrapper_border',
                'selector' => '{{WRAPPER}} .zozo-schedule-wrapper',
            ]
        );

        $this->add_responsive_control(
            'wrapper_radius',
            [
                'label' => __('Border Radius', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::DIMENSIONS,
                'selectors' => [
                    '{{WRAPPER}} .zozo-schedule-wrapper' =>
                        'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_day_box',
            [
                'label' => __('Day Box', 'zeventra'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'day_box_color',
            [
                'label' => __('Text Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-day-box' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Background::get_type(),
            [
                'name' => 'day_box_bg',
                'selector' => '{{WRAPPER}} .zs-day-box',
            ]
        );

        $this->add_responsive_control(
            'day_box_padding',
            [
                'label' => __('Padding', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::DIMENSIONS,
                'selectors' => [
                    '{{WRAPPER}} .zs-day-box' =>
                        'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Border::get_type(),
            [
                'name' => 'day_box_border',
                'selector' => '{{WRAPPER}} .zs-day-box',
            ]
        );

        $this->add_responsive_control(
            'day_box_radius',
            [
                'label' => __('Radius', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::DIMENSIONS,
                'selectors' => [
                    '{{WRAPPER}} .zs-day-box' =>
                        'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->end_controls_section();


        $this->start_controls_section(
            'style_tabs',
            [
                'label' => __('Tabs Style', 'zeventra'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
                'condition' => [
                    'layout' => 'tabs',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Background::get_type(),
            [
                'name' => 'tabs_wrapper_bg',
                'selector' => '{{WRAPPER}} .zs-tabs-nav',
            ]
        );

        $this->add_responsive_control(
            'tab_padding',
            [
                'label' => __('Padding', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::DIMENSIONS,
                'selectors' => [
                    '{{WRAPPER}} .zs-tab-btn' =>
                        'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'tab_radius',
            [
                'label' => __('Border Radius', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::DIMENSIONS,
                'selectors' => [
                    '{{WRAPPER}} .zs-tab-btn' =>
                        'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->start_controls_tabs('tabs_style_state');

        $this->start_controls_tab(
            'tabs_normal',
            [
                'label' => __('Normal', 'zeventra'),
            ]
        );

        $this->add_control(
            'tab_text_color',
            [
                'label' => __('Text Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-tab-btn' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'tab_bg_color',
            [
                'label' => __('Background Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-tab-btn' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_tab();

        $this->start_controls_tab(
            'tabs_hover',
            [
                'label' => __('Hover', 'zeventra'),
            ]
        );

        $this->add_control(
            'tab_hover_text_color',
            [
                'label' => __('Text Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-tab-btn:hover' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'tab_hover_bg_color',
            [
                'label' => __('Background Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-tab-btn:hover' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_tab();

        $this->start_controls_tab(
            'tabs_active',
            [
                'label' => __('Active', 'zeventra'),
            ]
        );

        $this->add_control(
            'tab_active_text_color',
            [
                'label' => __('Text Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-tab-btn.active' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'tab_active_bg_color',
            [
                'label' => __('Background Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-tab-btn.active::before' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_tab();

        $this->end_controls_tabs();

        $this->add_control(
            'tab_indicator_heading',
            [
                'label' => __('Bottom Line Indicator', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::HEADING,
                'separator' => 'before',
            ]
        );

        $this->add_control(
            'tab_bottom_line_color',
            [
                'label' => __('Line Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-tab-btn.active::after ' => 'background-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'tab_bottom_line_height',
            [
                'label' => __('Line Height', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::SLIDER,
                'range' => [
                    'px' => [
                        'min' => 1,
                        'max' => 10,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .zs-tab-btn.active::after' => 'height: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_items',
            [
                'label' => __('Items', 'zeventra'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Background::get_type(),
            [
                'name' => 'item_bg',
                'selector' => '{{WRAPPER}} .zs-item',
            ]
        );

        $this->add_responsive_control(
            'item_padding',
            [
                'label' => __('Padding', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::DIMENSIONS,
                'selectors' => [
                    '{{WRAPPER}} .zs-item' =>
                        'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'item_spacing',
            [
                'label' => __('Spacing', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::SLIDER,
                'selectors' => [
                    '{{WRAPPER}} .zs-item' => 'margin-bottom: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'item_shadow',
                'selector' => '{{WRAPPER}} .zs-item',
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_title',
            [
                'label' => __('Title', 'zeventra'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'title_color',
            [
                'label' => __('Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-item-title' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'title_typo',
                'selector' => '{{WRAPPER}} .zs-item-title',
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_meta',
            [
                'label' => __('Meta Info', 'zeventra'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'meta_color',
            [
                'label' => __('Text Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-meta-line' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'meta_icon_color',
            [
                'label' => __('Icon Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-meta-line i' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'meta_typo',
                'selector' => '{{WRAPPER}} .zs-meta-line',
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_speaker',
            [
                'label' => __('Speaker', 'zeventra'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_responsive_control(
            'speaker_size',
            [
                'label' => __('Image Size', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::SLIDER,
                'selectors' => [
                    '{{WRAPPER}} .zs-speakers img' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'speaker_radius',
            [
                'label' => __('Radius', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::SLIDER,
                'selectors' => [
                    '{{WRAPPER}} .zs-speakers img' => 'border-radius: {{SIZE}}%;',
                ],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_toggle',
            [
                'label' => __('Toggle Icon', 'zeventra'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'toggle_color',
            [
                'label' => __('Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-toggle' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'toggle_bg',
            [
                'label' => __('Background', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-toggle' => 'background: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_section();


        /* TAB ONLY */
        $this->start_controls_section(
            'style_tab_only',
            [
                'label' => __('Tab Specific', 'zeventra'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
                'condition' => ['layout' => 'tab'],
            ]
        );

        $this->add_control(
            'tab_active_color',
            [
                'label' => __('Active Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-tab-btn.active' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_section();


        /* SLIDER ONLY */
        $this->start_controls_section(
            'style_slider_only',
            [
                'label' => __('Slider Navigation', 'zeventra'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
                'condition' => ['layout' => 'slider'],
            ]
        );

        $this->add_control(
            'nav_color',
            [
                'label' => __('Arrow Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-prev, {{WRAPPER}} .zs-swiper-next' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_button_section',
            [
                'label' => __('Button Style', 'zeventra'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_responsive_control(
            'button_alignment',
            [
                'label' => __('Alignment', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::CHOOSE,
                'options' => [
                    'left' => [
                        'title' => __('Left', 'zeventra'),
                        'icon'  => 'eicon-text-align-left',
                    ],
                    'center' => [
                        'title' => __('Center', 'zeventra'),
                        'icon'  => 'eicon-text-align-center',
                    ],
                    'right' => [
                        'title' => __('Right', 'zeventra'),
                        'icon'  => 'eicon-text-align-right',
                    ],
                ],
                'default' => 'center',
                'selectors' => [
                    '{{WRAPPER}} .zozo-btn-wrap' => 'text-align: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'button_typography',
                'selector' => '{{WRAPPER}} .zozo-view-btn',
            ]
        );

        $this->add_responsive_control(
            'button_padding',
            [
                'label' => __('Padding', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%'],
                'selectors' => [
                    '{{WRAPPER}} .zozo-view-btn' =>
                        'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'button_radius',
            [
                'label' => __('Border Radius', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::DIMENSIONS,
                'selectors' => [
                    '{{WRAPPER}} .zozo-view-btn' =>
                        'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Border::get_type(),
            [
                'name' => 'button_border',
                'selector' => '{{WRAPPER}} .zozo-view-btn',
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'button_shadow',
                'selector' => '{{WRAPPER}} .zozo-view-btn',
            ]
        );

        $this->start_controls_tabs('button_style_tabs');

        /* NORMAL */
        $this->start_controls_tab(
            'button_normal',
            [
                'label' => __('Normal', 'zeventra'),
            ]
        );

        $this->add_control(
            'button_text_color',
            [
                'label' => __('Text Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zozo-view-btn' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Background::get_type(),
            [
                'name' => 'button_bg',
                'types' => ['classic', 'gradient'],
                'exclude' => [ 'image' ],
                'selector' => '{{WRAPPER}} .zozo-view-btn',
            ]
        );

        $this->end_controls_tab();

        /* HOVER */
        $this->start_controls_tab(
            'button_hover',
            [
                'label' => __('Hover', 'zeventra'),
            ]
        );

        $this->add_control(
            'button_hover_text_color',
            [
                'label' => __('Text Color', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zozo-view-btn:hover' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Background::get_type(),
            [
                'name' => 'button_hover_bg',
                'types' => ['classic', 'gradient'],
                'exclude' => [ 'image' ],
                'selector' => '{{WRAPPER}} .zozo-view-btn:hover',
            ]
        );

        $this->end_controls_tab();

        $this->end_controls_tabs();

        $this->add_responsive_control(
            'button_margin',
            [
                'label' => __('Margin', 'zeventra'),
                'type'  => \Elementor\Controls_Manager::DIMENSIONS,
                'selectors' => [
                    '{{WRAPPER}} .zozo-btn-wrap' =>
                        'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'section_slider_navigation_style',
            [
                'label' => esc_html__( 'Navigation', 'zeventra' ),
                'tab'   => Controls_Manager::TAB_STYLE,
            ]
        );

        /**
         * Position
         */

        $this->add_control(
            'navigation_position_heading',
            [
                'label' => esc_html__( 'Position', 'zeventra' ),
                'type'  => Controls_Manager::HEADING,
            ]
        );
        $this->add_responsive_control(
            'navigation_prev_top',
            [
                'label' => esc_html__( 'Previous Top', 'zeventra' ),
                'type'  => Controls_Manager::SLIDER,
                'size_units' => [ 'px', '%', 'em' ],
                'range' => [
                    'px' => [
                        'min' => -1500,
                        'max' => 1500,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-prev' => 'top: {{SIZE}}{{UNIT}};',
                ],
            ]
        );
        $this->add_responsive_control(
            'navigation_prev_left',
            [
                'label' => esc_html__( 'Previous Left', 'zeventra' ),
                'type'  => Controls_Manager::SLIDER,
                'size_units' => [ 'px', '%', 'em' ],
                'range' => [
                    'px' => [
                        'min' => -1500,
                        'max' => 1500,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-prev' => 'left: {{SIZE}}{{UNIT}};',
                ],
            ]
        );
        $this->add_responsive_control(
            'navigation_next_top',
            [
                'label' => esc_html__( 'Next Top', 'zeventra' ),
                'type'  => Controls_Manager::SLIDER,
                'size_units' => [ 'px', '%', 'em' ],
                'range' => [
                    'px' => [
                        'min' => -1500,
                        'max' => 1500,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-next' => 'top: {{SIZE}}{{UNIT}};',
                ],
            ]
        );
        $this->add_responsive_control(
            'navigation_next_right',
            [
                'label' => esc_html__( 'Next Right', 'zeventra' ),
                'type'  => Controls_Manager::SLIDER,
                'size_units' => [ 'px', '%', 'em' ],
                'range' => [
                    'px' => [
                        'min' => -1500,
                        'max' => 1500,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-next' => 'right: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'navigation_z_index',
            [
                'label' => esc_html__( 'Z-Index', 'zeventra' ),
                'type' => Controls_Manager::NUMBER,
                'default' => 9,
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-prev,
                    {{WRAPPER}} .zs-swiper-next' =>
                        'z-index:{{VALUE}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'navigation_icon_size',
            [
                'label' => esc_html__( 'Icon Size', 'zeventra' ),
                'type' => Controls_Manager::SLIDER,
                'size_units' => [ 'px','em' ],
                'range' => [
                    'px' => [
                        'min'=>8,
                        'max'=>80,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-prev,
                    {{WRAPPER}} .zs-swiper-next' =>
                        'font-size:{{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'navigation_gap',
            [
                'label' => esc_html__( 'Gap Between Arrows', 'zeventra' ),
                'type' => Controls_Manager::SLIDER,
                'range' => [
                    'px'=>[
                        'min'=>0,
                        'max'=>300,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-prev' =>
                        'margin-right:{{SIZE}}{{UNIT}};',
                    '{{WRAPPER}} .zs-swiper-next' =>
                        'margin-left:{{SIZE}}{{UNIT}};',
                ],
            ]
        );

        /**
         * Padding
         */
        $this->add_responsive_control(
            'navigation_padding',
            [
                'label' => esc_html__( 'Padding', 'zeventra' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px','%','em' ],
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-prev,
                    {{WRAPPER}} .zs-swiper-next' =>
                        'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        /**
         * Margin
         */
        $this->add_responsive_control(
            'navigation_margin',
            [
                'label' => esc_html__( 'Margin', 'zeventra' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px','%','em' ],
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-prev,
                    {{WRAPPER}} .zs-swiper-next' =>
                        'margin:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        /**
         * Radius
         */
        $this->add_responsive_control(
            'navigation_radius',
            [
                'label' => esc_html__( 'Border Radius', 'zeventra' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px','%' ],
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-prev,
                    {{WRAPPER}} .zs-swiper-next' =>
                        'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->start_controls_tabs( 'navigation_style_tabs' );

        $this->start_controls_tab(
            'navigation_normal',
            [
                'label' => esc_html__( 'Normal', 'zeventra' ),
            ]
        );

        $this->add_control(
            'navigation_icon_color',
            [
                'label' => esc_html__( 'Icon Color', 'zeventra' ),
                'type'  => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-prev,
                    {{WRAPPER}} .zs-swiper-next' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Background::get_type(),
            [
                'name' => 'navigation_background',
                'types' => [ 'classic', 'gradient' ],
                'exclude' => [ 'image' ],
                'exclude' => [ 'image' ],
                'selector' => '{{WRAPPER}} .zs-swiper-prev, {{WRAPPER}} .zs-swiper-next',
            ]
        );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'navigation_border',
                'selector' => '{{WRAPPER}} .zs-swiper-prev, {{WRAPPER}} .zs-swiper-next',
            ]
        );

        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'navigation_shadow',
                'selector' => '{{WRAPPER}} .zs-swiper-prev, {{WRAPPER}} .zs-swiper-next',
            ]
        );

        $this->end_controls_tab();

        /**
         * -------------------------------------------------
         * HOVER
         * -------------------------------------------------
         */
        $this->start_controls_tab(
            'navigation_hover',
            [
                'label' => esc_html__( 'Hover', 'zeventra' ),
            ]
        );

        $this->add_control(
            'navigation_hover_icon_color',
            [
                'label' => esc_html__( 'Icon Color', 'zeventra' ),
                'type'  => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-prev:hover,
                    {{WRAPPER}} .zs-swiper-next:hover' =>
                        'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Background::get_type(),
            [
                'name' => 'navigation_hover_background',
                'types' => [ 'classic', 'gradient' ],
                'exclude' => [ 'image' ],
                'selector' => '{{WRAPPER}} .zs-swiper-prev:hover, {{WRAPPER}} .zs-swiper-next:hover',
            ]
        );

        $this->add_control(
            'navigation_hover_border_color',
            [
                'label' => esc_html__( 'Border Color', 'zeventra' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-prev:hover,
                    {{WRAPPER}} .zs-swiper-next:hover' =>
                        'border-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'navigation_hover_shadow',
                'selector' => '{{WRAPPER}} .zs-swiper-prev:hover, {{WRAPPER}} .zs-swiper-next:hover',
            ]
        );
        $this->end_controls_tab();

        /**
         * -------------------------------------------------
         * DISABLED
         * -------------------------------------------------
         */
        $this->start_controls_tab(
            'navigation_disabled',
            [
                'label' => esc_html__( 'Disabled', 'zeventra' ),
            ]
        );

        $this->add_control(
            'navigation_disabled_icon_color',
            [
                'label' => esc_html__( 'Icon Color', 'zeventra' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .swiper-button-disabled' =>
                        'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            Group_Control_Background::get_type(),
            [
                'name' => 'navigation_disabled_background',
                'selector' => '{{WRAPPER}} .swiper-button-disabled',
            ]
        );

        $this->add_control(
            'navigation_disabled_border_color',
            [
                'label' => esc_html__( 'Border Color', 'zeventra' ),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .swiper-button-disabled' =>
                        'border-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'navigation_disabled_opacity',
            [
                'label' => esc_html__( 'Opacity', 'zeventra' ),
                'type' => Controls_Manager::SLIDER,
                'size_units' => [ '%' ],
                'range' => [
                    '%' => [
                        'min' => 0,
                        'max' => 100,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .swiper-button-disabled' =>
                        'opacity: calc({{SIZE}} / 100);',
                ],
            ]
        );

        $this->end_controls_tab();

        $this->end_controls_tabs();

        $this->end_controls_section();

        $this->start_controls_section(
            'section_slider_pagination_style',
            [
                'label' => esc_html__( 'Pagination', 'zeventra' ),
                'tab'   => Controls_Manager::TAB_STYLE,
            ]
        );
        $this->add_control(
            'pagination_position_heading',
            [
                'label' => esc_html__( 'Position', 'zeventra' ),
                'type'  => Controls_Manager::HEADING,
            ]
        );
        $this->add_responsive_control(
            'pagination_position',
            [
                'label' => esc_html__( 'Position', 'zeventra' ),
                'type'  => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px','%','em' ],
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-pagination' => '
                        top:{{TOP}}{{UNIT}};
                        right:{{RIGHT}}{{UNIT}};
                        bottom:{{BOTTOM}}{{UNIT}};
                        left:{{LEFT}}{{UNIT}};
                    ',
                ],
            ]
        );
        $this->add_responsive_control(
            'pagination_alignment',
            [
                'label' => esc_html__( 'Alignment', 'zeventra' ),
                'type'  => Controls_Manager::CHOOSE,
                'options' => [
                    'left' => [
                        'title' => esc_html__( 'Left', 'zeventra' ),
                        'icon'  => 'eicon-text-align-left',
                    ],
                    'center' => [
                        'title' => esc_html__( 'Center', 'zeventra' ),
                        'icon'  => 'eicon-text-align-center',
                    ],
                    'right' => [
                        'title' => esc_html__( 'Right', 'zeventra' ),
                        'icon'  => 'eicon-text-align-right',
                    ],
                ],
                'default' => 'center',
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-pagination' => 'text-align:{{VALUE}};',
                ],
            ]
        );
        $this->add_responsive_control(
            'pagination_width',
            [
                'label' => esc_html__( 'Bullet Width', 'zeventra' ),
                'type'  => Controls_Manager::SLIDER,
                'range' => [
                    'px' => [
                        'min' => 4,
                        'max' => 60,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .swiper-pagination-bullet' =>
                        'width:{{SIZE}}{{UNIT}};',
                ],
            ]
        );
        $this->add_responsive_control(
            'pagination_height',
            [
                'label' => esc_html__( 'Bullet Height', 'zeventra' ),
                'type'  => Controls_Manager::SLIDER,
                'range' => [
                    'px' => [
                        'min' => 4,
                        'max' => 60,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .swiper-pagination-bullet' =>
                        'height:{{SIZE}}{{UNIT}};',
                ],
            ]
        );
        $this->add_responsive_control(
            'pagination_gap',
            [
                'label' => esc_html__( 'Bullet Gap', 'zeventra' ),
                'type'  => Controls_Manager::SLIDER,
                'range' => [
                    'px' => [
                        'min' => 0,
                        'max' => 40,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .swiper-pagination-bullet' =>
                        'margin:0 {{SIZE}}{{UNIT}};',
                ],
            ]
        );
        $this->add_responsive_control(
            'pagination_radius',
            [
                'label' => esc_html__( 'Border Radius', 'zeventra' ),
                'type'  => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px','%' ],
                'selectors' => [
                    '{{WRAPPER}} .swiper-pagination-bullet' =>
                        'border-radius:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );
        $this->add_responsive_control(
            'pagination_padding',
            [
                'label' => esc_html__( 'Padding', 'zeventra' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px','%','em' ],
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-pagination' =>
                        'padding:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );
        $this->add_responsive_control(
            'pagination_margin',
            [
                'label' => esc_html__( 'Margin', 'zeventra' ),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => [ 'px','%','em' ],
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-pagination' =>
                        'margin:{{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );
        $this->add_control(
            'pagination_zindex',
            [
                'label' => esc_html__( 'Z-Index', 'zeventra' ),
                'type'  => Controls_Manager::NUMBER,
                'default' => 9,
                'selectors' => [
                    '{{WRAPPER}} .zs-swiper-pagination' =>
                        'z-index:{{VALUE}};',
                ],
            ]
        );

        /**
         * Style Tabs
         */
        $this->start_controls_tabs(
            'pagination_style_tabs'
        );
        $this->start_controls_tab(
            'pagination_normal_tab',
            [
                'label' => esc_html__( 'Normal', 'zeventra' ),
            ]
        );
        $this->add_group_control(
            Group_Control_Background::get_type(),
            [
                'name' => 'pagination_background',
                'types' => [ 'classic', 'gradient' ],
                'exclude' => [ 'image' ],
                'selector' => '{{WRAPPER}} .swiper-pagination-bullet',
            ]
        );
        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'pagination_border',
                'selector' => '{{WRAPPER}} .swiper-pagination-bullet',
            ]
        );
        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'pagination_shadow',
                'selector' => '{{WRAPPER}} .swiper-pagination-bullet',
            ]
        );
        $this->end_controls_tab();

        $this->start_controls_tab(
            'pagination_hover_tab',
            [
                'label' => esc_html__( 'Hover', 'zeventra' ),
            ]
        );
        $this->add_group_control(
            Group_Control_Background::get_type(),
            [
                'name' => 'pagination_hover_background',
                'types' => [ 'classic', 'gradient' ],
                'exclude' => [ 'image' ],
                'selector' => '{{WRAPPER}} .swiper-pagination-bullet:hover',
            ]
        );
        $this->add_control(
            'pagination_hover_border_color',
            [
                'label' => esc_html__( 'Border Color', 'zeventra' ),
                'type'  => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .swiper-pagination-bullet:hover' =>
                        'border-color: {{VALUE}};',
                ],
            ]
        );
        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'pagination_hover_shadow',
                'selector' => '{{WRAPPER}} .swiper-pagination-bullet:hover',
            ]
        );

        $this->end_controls_tab();

        $this->start_controls_tab(
            'pagination_active_tab',
            [
                'label' => esc_html__( 'Active', 'zeventra' ),
            ]
        );
        $this->add_group_control(
            Group_Control_Background::get_type(),
            [
                'name' => 'pagination_active_background',
                'types' => [ 'classic', 'gradient' ],
                'exclude' => [ 'image' ],
                'selector' => '{{WRAPPER}} .swiper-pagination-bullet-active',
            ]
        );
        $this->add_control(
            'pagination_active_border_color',
            [
                'label' => esc_html__( 'Border Color', 'zeventra' ),
                'type'  => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .swiper-pagination-bullet-active' =>
                        'border-color: {{VALUE}};',
                ],
            ]
        );
        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'pagination_active_shadow',
                'selector' => '{{WRAPPER}} .swiper-pagination-bullet-active',
            ]
        );

        $this->add_responsive_control(
            'pagination_active_width',
            [
                'label' => esc_html__( 'Width', 'zeventra' ),
                'type'  => Controls_Manager::SLIDER,
                'range' => [
                    'px' => [
                        'min' => 4,
                        'max' => 80,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .swiper-pagination-bullet-active' =>
                        'width: {{SIZE}}{{UNIT}};',
                ],
            ]
        );
        $this->add_responsive_control(
            'pagination_active_height',
            [
                'label' => esc_html__( 'Height', 'zeventra' ),
                'type'  => Controls_Manager::SLIDER,
                'range' => [
                    'px' => [
                        'min' => 4,
                        'max' => 80,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .swiper-pagination-bullet-active' =>
                        'height: {{SIZE}}{{UNIT}};',
                ],
            ]
        );
        $this->add_control(
            'pagination_active_scale',
            [
                'label' => esc_html__( 'Scale', 'zeventra' ),
                'type'  => Controls_Manager::SLIDER,
                'range' => [
                    'px' => [
                        'min' => 0.5,
                        'max' => 2,
                        'step' => 0.05,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .swiper-pagination-bullet-active' =>
                        'transform: scale({{SIZE}});',
                ],
            ]
        );
        $this->add_control(
            'pagination_active_opacity',
            [
                'label' => esc_html__( 'Opacity', 'zeventra' ),
                'type'  => Controls_Manager::SLIDER,
                'size_units' => [ '%' ],
                'range' => [
                    '%' => [
                        'min' => 0,
                        'max' => 100,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .swiper-pagination-bullet-active' =>
                        'opacity: calc({{SIZE}} / 100);',
                ],
            ]
        );
        $this->end_controls_tab();

        $this->end_controls_tabs();

        $this->end_controls_section();
    }

    private function get_schedule( $settings ) {

        if (
            isset( $settings['source'] ) &&
            'manual' === $settings['source'] &&
            ! empty( $settings['schedule_id'] )
        ) {

            return get_post( $settings['schedule_id'] );
        }

        $query = new \WP_Query(
            [
                'post_type'      => 'zozo_schedule',
                'posts_per_page' => 1,
                'post_status'    => 'publish',
                'orderby'        => 'date',
                'order'          => 'DESC',
            ]
        );

        return $query->have_posts() ? $query->posts[0] : false;
    }

    protected function render() {

        $settings = $this->get_settings_for_display();

        $schedule = $this->get_schedule( $settings );
        

        if ( ! $schedule ) {

            echo '<p>No schedule found</p>';

            return;
        }

        $schedule_id = $schedule->ID;

        $days = get_post_meta(
            $schedule_id,
            '_zozo_schedule_days',
            true
        );

        if ( ! is_array( $days ) ) {
            $days = [];
        }

        $layout = get_post_meta(
            $schedule_id,
            '_zozo_schedule_layout',
            true
        );

        if (
            isset( $settings['layout_source'] ) &&
            'custom' === $settings['layout_source']
        ) {

            $layout = $settings['layout'];
        }

        if ( empty( $layout ) ) {
            $layout = 'list';
        }

        $tooltip_enabled = (
            isset( $settings['enable_tooltip'] ) &&
            'yes' === $settings['enable_tooltip']
        );

        ?>

        <div class="zozo-schedule-wrapper layout-<?php echo esc_attr( $layout ); ?>">

            <?php if ( 'yes' === $settings['show_title'] ) : ?>

                <?php
                $event_id = get_post_meta(
                    $schedule_id,
                    '_zozo_schedule_event',
                    true
                );

                $title_to_show = '';

                if ( ! empty( $event_id ) ) {

                    $title_to_show = zozo_eb_get_plain_post_title( $event_id );

                } else {

                    $title_to_show = zozo_eb_get_plain_post_title( $schedule_id );
                }
                ?>

                <h2 class="zs-title">
                    <?php echo esc_html( $title_to_show ); ?>
                </h2>

            <?php endif; ?>

            <?php if ( 'tabs' === $layout ) : ?>

                <div class="zs-tabs-nav">

                    <?php foreach ( $days as $index => $day ) : ?>

                        <button
                            class="zs-tab-btn <?php echo 0 === $index ? 'active' : ''; ?>"
                            data-tab="tab-<?php echo esc_attr( $index ); ?>"
                        >

                            <?php echo esc_html( $day['day_title'] ?? '' ); ?>

                        </button>

                    <?php endforeach; ?>

                </div>

                <div class="zs-tabs-content">

                    <?php foreach ( $days as $index => $day ) : ?>

                        <div
                            class="zs-tab-pane <?php echo 0 === $index ? 'active' : ''; ?>"
                            id="tab-<?php echo esc_attr( $index ); ?>"
                        >

                            <?php $this->render_schedule_sessions( $day, $tooltip_enabled ); ?>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php elseif ( 'slider' === $layout ) : ?>

                <div
                    class="zs-slider swiper"
                    data-loop="<?php echo esc_attr( $settings['slider_loop'] ); ?>"
                    data-nav="<?php echo esc_attr( $settings['slider_nav'] ); ?>"
                    data-pagination="<?php echo esc_attr( $settings['slider_pagination'] ); ?>"
                    data-autoplay="<?php echo esc_attr( $settings['slider_autoplay'] ); ?>"
                    data-autoplay-speed="<?php echo esc_attr( $settings['slider_autoplay_speed'] ); ?>"
                >

                    <div class="swiper-wrapper">

                        <?php foreach ( $days as $day ) : ?>

                            <div class="swiper-slide">

                                <div class="zs-day-box">

                                    <span class="zs-day-title">

                                        <?php echo esc_html( $day['day_title'] ?? '' ); ?>

                                    </span>

                                    <span class="zs-day-date">

                                        <?php echo esc_html( $day['day_date'] ?? '' ); ?>

                                    </span>

                                </div>

                                <?php $this->render_schedule_sessions( $day, $tooltip_enabled ); ?>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <?php if ( 'yes' === $settings['slider_pagination'] ) : ?>

                        <div class="zs-swiper-pagination"></div>

                    <?php endif; ?>

                    <?php if ( 'yes' === $settings['slider_nav'] ) : ?>

                        <div class="zs-swiper-prev">‹</div>

                        <div class="zs-swiper-next">›</div>

                    <?php endif; ?>

                </div>

            <?php else : ?>

                <?php foreach ( $days as $day ) : ?>

                    <div class="zs-day-row">

                        <div class="zs-day-box">

                            <span class="zs-day-title">

                                <?php echo esc_html( $day['day_title'] ?? '' ); ?>

                            </span>

                            <span class="zs-day-date">

                                <?php echo esc_html( $day['day_date'] ?? '' ); ?>

                            </span>

                        </div>

                        <div class="zs-day-content">

                            <?php $this->render_schedule_sessions( $day, $tooltip_enabled ); ?>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

            <?php if (
                isset( $settings['show_button'] ) &&
                'yes' === $settings['show_button']
            ) : ?>

                <div class="zozo-btn-wrap">

                    <a
                        href="<?php echo esc_url( get_permalink( $schedule_id ) ); ?>"
                        class="zozo-view-btn"
                    >

                        <?php echo esc_html( $settings['button_text'] ); ?>

                    </a>

                </div>

            <?php endif; ?>

        </div>

        <?php
    }

    private function render_schedule_sessions( $day, $tooltip_enabled = true ) {

        $sessions = $day['sessions'] ?? [];

        if ( empty( $sessions ) ) {
            return;
        }

        foreach ( $sessions as $session ) :

            $speakers = $session['speakers'] ?? [];

            ?>

            <div class="zs-item">

                <div class="zs-item-main">

                    <div class="zs-left">

                        <div class="zs-meta-line">

                            <i class="fas fa-clock"></i>

                            <?php echo esc_html( $session['start_time'] ?? '' ); ?>

                            -

                            <?php echo esc_html( $session['end_time'] ?? '' ); ?>

                        </div>

                        <?php if ( ! empty( $session['location'] ) ) : ?>

                            <div class="zs-meta-line">

                                <i class="fas fa-map-marker-alt"></i>

                                <?php echo esc_html( $session['location'] ); ?>

                            </div>

                        <?php endif; ?>

                    </div>

                    <div class="zs-center">

                        <h4 class="zs-item-title">

                            <?php echo esc_html( $session['title'] ?? '' ); ?>

                        </h4>

                        <?php if ( ! empty( $speakers ) ) : ?>

                            <div class="zs-speakers-label">
                                Speakers
                            </div>

                            <div class="zs-speakers">

                                <?php foreach ( $speakers as $speaker_id ) :

                                    $speaker = get_term(
                                        $speaker_id,
                                        'zozo_speaker'
                                    );

                                    if (
                                        ! $speaker ||
                                        is_wp_error( $speaker )
                                    ) {
                                        continue;
                                    }

                                    $speaker_image_id = get_term_meta(
                                        $speaker_id,
                                        'speaker_thumbnail',
                                        true
                                    );

                                    $speaker_image = '';

                                    if ( ! empty( $speaker_image_id ) ) {

                                        $speaker_image = wp_get_attachment_image_url(
                                            $speaker_image_id,
                                            'thumbnail'
                                        );
                                    }

                                ?>

                                    <div class="zs-speaker-wrap">

                                        <?php if ( ! empty( $speaker_image ) ) : ?>

                                            <img
                                                src="<?php echo esc_url( $speaker_image ); ?>"
                                                alt="<?php echo esc_attr( $speaker->name ); ?>"
                                            >

                                        <?php endif; ?>

                                        <?php if ( $tooltip_enabled ) : ?>

                                            <div class="zs-tooltip">

                                                <?php echo esc_html( $speaker->name ); ?>

                                            </div>

                                        <?php endif; ?>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                    </div>

                    <div class="zs-right">

                        <div class="zs-toggle">+</div>

                    </div>

                </div>

                <?php if ( ! empty( $session['description'] ) ) : ?>

                    <div class="zs-hidden">

                        <?php
                        echo wp_kses_post(
                            wpautop(
                                $session['description']
                            )
                        );
                        ?>

                    </div>

                <?php endif; ?>

            </div>

        <?php endforeach;
    }
}