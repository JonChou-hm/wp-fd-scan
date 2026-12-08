<?php

namespace Zeventra\Elementor\Widgets;

if ( ! defined( 'ABSPATH' ) ) exit;

use \Elementor\Widget_Base;
use Elementor\Controls_Manager;

class Event_CountDown extends Widget_Base {

    public function get_name() {
        return 'zozo_event_countdown';
    }

    public function get_title() {
        return __('Zeventra Event Countdown', 'zeventra');
    }

    public function get_icon() {
        return 'eicon-countdown zozo-ec-ele-icon';
    }

    public function get_categories() {
        return [ 'zozo-elements' ];
    }

    public function get_script_depends() {
        return [ 'zozo-event-filter' ];
    }

    public function get_style_depends() {
        return [ 'zozo-event-filter' ];
    }

    protected function register_controls() {

        $helper = new \Zeventra_Event_Builder\Helper\Event_Query_Helper();
        $events = $helper->get_posts('zozo_event');

        $this->start_controls_section('content_section', [
            'label' => __('Content', 'zeventra'),
        ]);

        $this->add_control('source', [
            'label' => __('Event Source', 'zeventra'),
            'type' => Controls_Manager::SELECT,
            'default' => 'auto',
            'options' => [
                'auto'   => 'Next Upcoming Event',
                'manual' => 'Select Event',
            ],
        ]);

        $this->add_control('event_id', [
            'label' => __('Select Event', 'zeventra'),
            'type' => Controls_Manager::SELECT,
            'options' => $events,
            'condition' => ['source' => 'manual'],
        ]);

        $this->add_control('layout', [
            'label' => __('Layout Style', 'zeventra'),
            'type' => Controls_Manager::SELECT,
            'default' => 'modern',
            'options' => [
                'modern'  => 'Modern',
                'minimal' => 'Minimal',
                'boxed'   => 'Boxed',
            ],
        ]);

        $this->add_control('show_image', [
            'label' => __('Show Image', 'zeventra'),
            'type' => Controls_Manager::SWITCHER,
            'default' => 'yes',
        ]);

        $this->add_control('show_button', [
            'label' => __('Show Button', 'zeventra'),
            'type' => Controls_Manager::SWITCHER,
            'default' => 'yes',
        ]);

        $this->add_control('button_text', [
            'label' => __('Button Text', 'zeventra'),
            'type' => Controls_Manager::TEXT,
            'default' => __('Book Event', 'zeventra'),
            'condition' => ['show_button' => 'yes'],
        ]);

        $this->add_control('button_link', [
            'label' => __('Button Link', 'zeventra'),
            'type' => Controls_Manager::URL,
            'placeholder' => 'https://',
            'condition' => ['show_button' => 'yes'],
        ]);

        $this->add_control('show_extra_text', [
            'label' => __('Show Extra Text', 'zeventra'),
            'type' => Controls_Manager::SWITCHER,
            'label_on' => __('Yes', 'zeventra'),
            'label_off' => __('No', 'zeventra'),
            'return_value' => 'yes',
            'default' => '',
        ]);

        $this->add_control('extra_text', [
            'label' => __('Extra Text', 'zeventra'),
            'type' => Controls_Manager::TEXTAREA,
            'default' => __('Limited seats available!', 'zeventra'),
            'condition' => [
                'show_extra_text' => 'yes',
            ],
        ]);

        $this->add_control('end_message', [
            'label' => __('End Message', 'zeventra'),
            'type' => Controls_Manager::TEXT,
            'default' => __('Event Ended', 'zeventra'),
        ]);

        $this->add_control('redirect_url', [
            'label' => __('Redirect URL', 'zeventra'),
            'type' => Controls_Manager::URL,
        ]);

        $this->end_controls_section();

        // STYLE SECTION
        $this->start_controls_section('style_wrapper', [
            'label' => __('Wrapper', 'zeventra'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_responsive_control('wrapper_padding', [
            'label' => __('Padding', 'zeventra'),
            'type'  => Controls_Manager::DIMENSIONS,
            'size_units' => ['px','%'],
            'selectors' => [
                '{{WRAPPER}} .zozo-countdown' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_group_control(
            \Elementor\Group_Control_Background::get_type(),
            [
                'name' => 'wrapper_bg',
                'selector' => '{{WRAPPER}} .zozo-countdown',
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Border::get_type(),
            [
                'name' => 'wrapper_border',
                'selector' => '{{WRAPPER}} .zozo-countdown',
            ]
        );

        $this->add_responsive_control('wrapper_radius', [
            'label' => __('Border Radius', 'zeventra'),
            'type'  => Controls_Manager::DIMENSIONS,
            'selectors' => [
                '{{WRAPPER}} .zozo-countdown' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->end_controls_section();

        $this->start_controls_section('style_title', [
            'label' => __('Title', 'zeventra'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('title_color', [
            'label' => __('Color', 'zeventra'),
            'type'  => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .cd-title' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'title_typo',
                'selector' => '{{WRAPPER}} .cd-title',
            ]
        );

        $this->add_responsive_control('title_margin', [
            'label' => __('Margin', 'zeventra'),
            'type' => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em', 'rem'],
            'selectors' => [
                '{{WRAPPER}} .cd-title' => 
                    'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('title_padding', [
            'label' => __('Padding', 'zeventra'),
            'type' => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em', 'rem'],
            'selectors' => [
                '{{WRAPPER}} .cd-title' => 
                    'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->end_controls_section();

        $this->start_controls_section('style_meta', [
            'label' => __('Date & Time', 'zeventra'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('meta_color', [
            'label' => __('Color', 'zeventra'),
            'type'  => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .cd-meta' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'meta_typo',
                'selector' => '{{WRAPPER}} .cd-meta',
            ]
        );

        $this->add_responsive_control('meta_margin', [
            'label' => __('Margin', 'zeventra'),
            'type' => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em', 'rem'],
            'selectors' => [
                '{{WRAPPER}} .cd-meta' => 
                    'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('meta_padding', [
            'label' => __('Padding', 'zeventra'),
            'type' => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em', 'rem'],
            'selectors' => [
                '{{WRAPPER}} .cd-meta' => 
                    'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->end_controls_section();

       $this->start_controls_section('style_timer_box', [
            'label' => __('Timer Box', 'zeventra'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_group_control(
            \Elementor\Group_Control_Background::get_type(),
            [
                'name' => 'timer_bg',
                'selector' => '{{WRAPPER}} .cd-box',
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Border::get_type(),
            [
                'name' => 'timer_border',
                'selector' => '{{WRAPPER}} .cd-box',
            ]
        );

        $this->add_responsive_control('timer_radius', [
            'label' => __('Border Radius', 'zeventra'),
            'type'  => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em'],
            'selectors' => [
                '{{WRAPPER}} .cd-box' =>
                    'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('timer_margin', [
            'label' => __('Margin', 'zeventra'),
            'type'  => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em', 'rem'],
            'selectors' => [
                '{{WRAPPER}} .cd-box' =>
                    'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('timer_padding', [
            'label' => __('Padding', 'zeventra'),
            'type'  => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em', 'rem'],
            'selectors' => [
                '{{WRAPPER}} .cd-box' =>
                    'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->end_controls_section();

        $this->start_controls_section('style_timer_number', [
            'label' => __('Timer Number', 'zeventra'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('number_color', [
            'label' => __('Color', 'zeventra'),
            'type'  => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .cd-box span' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'number_typo',
                'selector' => '{{WRAPPER}} .cd-box span',
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section('style_timer_label', [
            'label' => __('Timer Label', 'zeventra'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('label_color', [
            'label' => __('Color', 'zeventra'),
            'type'  => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .cd-box small' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'label_typo',
                'selector' => '{{WRAPPER}} .cd-box small',
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section('style_button', [
            'label' => __('Button', 'zeventra'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'btn_typo',
                'selector' => '{{WRAPPER}} .zozo-btn',
            ]
        );

        $this->add_responsive_control('btn_padding', [
            'label' => __('Padding', 'zeventra'),
            'type' => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em', 'rem'],
            'selectors' => [
                '{{WRAPPER}} .zozo-btn' =>
                    'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('btn_margin', [
            'label' => __('Margin', 'zeventra'),
            'type' => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em', 'rem'],
            'selectors' => [
                '{{WRAPPER}} .zozo-btn' =>
                    'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('btn_radius', [
            'label' => __('Border Radius', 'zeventra'),
            'type' => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em', 'rem'],
            'selectors' => [
                '{{WRAPPER}} .zozo-btn' =>
                    'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        // Tabs
        $this->start_controls_tabs('btn_tabs');

        // Normal
        $this->start_controls_tab('btn_normal', ['label' => 'Normal']);

        $this->add_control('btn_color', [
            'label' => 'Text Color',
            'type' => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .zozo-btn' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_control('btn_bg', [
            'label' => 'Background',
            'type' => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .zozo-btn' => 'background: {{VALUE}};',
            ],
        ]);

        $this->end_controls_tab();

        // Hover
        $this->start_controls_tab('btn_hover', ['label' => 'Hover']);

        $this->add_control('btn_hover_color', [
            'label' => 'Text Color',
            'type' => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .zozo-btn:hover' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_control('btn_hover_bg', [
            'label' => 'Background',
            'type' => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .zozo-btn:hover' => 'background: {{VALUE}};',
            ],
        ]);

        $this->end_controls_tab();

        $this->end_controls_tabs();

        $this->end_controls_section();

        $this->start_controls_section('style_extra_text', [
            'label' => __('Extra Text', 'zeventra'),
            'tab'   => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'extra_text_typo',
                'selector' => '{{WRAPPER}} .cd-extra-text',
            ]
        );

        $this->add_control('extra_text_color', [
            'label' => __('Color', 'zeventra'),
            'type' => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_responsive_control('extra_text_margin', [
            'label' => __('Margin', 'zeventra'),
            'type' => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em', 'rem'],
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text' =>
                    'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('extra_text_padding', [
            'label' => __('Padding', 'zeventra'),
            'type' => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em', 'rem'],
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text' =>
                    'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('extra_text_radius', [
            'label' => __('Border Radius', 'zeventra'),
            'type' => Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em'],
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text' =>
                    'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_control('extra_text_position', [
            'label' => __('Position', 'zeventra'),
            'type' => Controls_Manager::SELECT,
            'options' => [
                'static'  => __('Default', 'zeventra'),
                'absolute'=> __('Absolute', 'zeventra'),
                'relative'=> __('Relative', 'zeventra'),
            ],
            'default' => 'static',
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text' => 'position: {{VALUE}};',
            ],
        ]);

        // TOP
        $this->add_responsive_control('extra_text_top', [
            'label' => __('Top', 'zeventra'),
            'type' => Controls_Manager::SLIDER,
            'size_units' => ['px', '%'],
            'range' => [
                'px' => ['min' => -1000, 'max' => 1000],
                '%'  => ['min' => -100, 'max' => 100],
            ],
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text' => 'top: {{SIZE}}{{UNIT}};',
            ],
            'condition' => [
                'extra_text_position!' => 'static',
            ],
        ]);

        // RIGHT
        $this->add_responsive_control('extra_text_right', [
            'label' => __('Right', 'zeventra'),
            'type' => Controls_Manager::SLIDER,
            'size_units' => ['px', '%'],
            'range' => [
                'px' => ['min' => -1000, 'max' => 1000],
                '%'  => ['min' => -100, 'max' => 100],
            ],
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text' => 'right: {{SIZE}}{{UNIT}};',
            ],
            'condition' => [
                'extra_text_position!' => 'static',
            ],
        ]);

        // BOTTOM
        $this->add_responsive_control('extra_text_bottom', [
            'label' => __('Bottom', 'zeventra'),
            'type' => Controls_Manager::SLIDER,
            'size_units' => ['px', '%'],
            'range' => [
                'px' => ['min' => -300, 'max' => 300],
                '%'  => ['min' => -100, 'max' => 100],
            ],
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text' => 'bottom: {{SIZE}}{{UNIT}};',
            ],
            'condition' => [
                'extra_text_position!' => 'static',
            ],
        ]);

        // LEFT
        $this->add_responsive_control('extra_text_left', [
            'label' => __('Left', 'zeventra'),
            'type' => Controls_Manager::SLIDER,
            'size_units' => ['px', '%'],
            'range' => [
                'px' => ['min' => -300, 'max' => 300],
                '%'  => ['min' => -100, 'max' => 100],
            ],
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text' => 'left: {{SIZE}}{{UNIT}};',
            ],
            'condition' => [
                'extra_text_position!' => 'static',
            ],
        ]);

        $this->add_responsive_control('extra_text_width', [
            'label' => __('Width', 'zeventra'),
            'type' => Controls_Manager::SLIDER,
            'size_units' => ['px', '%', 'vw'],
            'range' => [
                'px' => ['min' => 0, 'max' => 1000],
                '%'  => ['min' => 0, 'max' => 100],
                'vw' => ['min' => 0, 'max' => 100],
            ],
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text' => 'width: {{SIZE}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('extra_text_height', [
            'label' => __('Height', 'zeventra'),
            'type' => Controls_Manager::SLIDER,
            'size_units' => ['px', 'vh'],
            'range' => [
                'px' => ['min' => 0, 'max' => 600],
                'vh' => ['min' => 0, 'max' => 100],
            ],
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text' => 'height: {{SIZE}}{{UNIT}};',
            ],
        ]);

        $this->start_controls_tabs('extra_text_tabs_style');

        $this->start_controls_tab('extra_text_normal', [
            'label' => __('Normal', 'zeventra'),
        ]);

        $this->add_control('extra_text_bg', [
            'label' => __('Background', 'zeventra'),
            'type' => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text' => 'background-color: {{VALUE}};',
            ],
        ]);

        $this->end_controls_tab();

        $this->start_controls_tab('extra_text_hover', [
            'label' => __('Hover', 'zeventra'),
        ]);

        $this->add_control('extra_text_hover_color', [
            'label' => __('Text Color', 'zeventra'),
            'type' => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text:hover' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_control('extra_text_hover_bg', [
            'label' => __('Background', 'zeventra'),
            'type' => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .cd-extra-text:hover' => 'background-color: {{VALUE}};',
            ],
        ]);

        $this->end_controls_tab();

        $this->end_controls_tabs();

        $this->end_controls_section();

    }

    private function get_event($settings) {

        if ($settings['source'] === 'manual' && !empty($settings['event_id'])) {
            return get_post($settings['event_id']);
        }

        $today = (new \DateTime('now', wp_timezone()))->format('Y-m-d');

        $query_args = [
            'post_type'      => 'zozo_event',
            'posts_per_page' => 1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sort by next occurrence.
            'meta_key'       => '_zozo_next_occurrence',
            'orderby'        => 'meta_value',
            'order'          => 'ASC',
        ];

        if ( function_exists( 'zozo_eb_apply_occurrence_query_args' ) ) {
            $query_args = zozo_eb_apply_occurrence_query_args( $query_args, 'upcoming' );
            $query_args['posts_per_page'] = 1;
        } else {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            $query_args['meta_query'] = [
                [
                    'key'     => '_zozo_start_date',
                    'value'   => $today,
                    'compare' => '>=',
                    'type'    => 'DATE',
                ],
            ];
        }

        $query = new \WP_Query( $query_args );

        return $query->have_posts() ? $query->posts[0] : false;
    }

    protected function render() {

        $settings = $this->get_settings_for_display();
        $event    = $this->get_event($settings);

        // No event
        if (!$event || empty($event->ID)) {
            echo '<p>' . esc_html__('No upcoming events', 'zeventra') . '</p>';
            return;
        }

        $display = function_exists( 'zozo_eb_get_countdown_display' )
            ? zozo_eb_get_countdown_display( $event->ID )
            : array(
                'state'          => 'ended',
                'start_iso'      => '',
                'end_iso'        => '',
                'next_start_iso' => '',
                'next_end_iso'   => '',
                'ongoing_label'  => __( 'Event Ongoing', 'zeventra' ),
                'ended_label'    => __( 'Event Ended', 'zeventra' ),
            );

        $state = isset( $display['state'] ) ? (string) $display['state'] : 'ended';
        if ( ! in_array( $state, array( 'upcoming', 'ongoing', 'ended' ), true ) ) {
            $state = 'ended';
        }

        $end_message = ! empty( $settings['end_message'] )
            ? $settings['end_message']
            : ( isset( $display['ended_label'] ) ? $display['ended_label'] : __( 'Event Ended', 'zeventra' ) );
        $ongoing_label = isset( $display['ongoing_label'] )
            ? $display['ongoing_label']
            : __( 'Event Ongoing', 'zeventra' );

        $iso = isset( $display['start_iso'] ) ? (string) $display['start_iso'] : '';

        if ( 'ended' === $state || ( 'upcoming' === $state && '' === $iso ) ) {
            echo '<div class="zozo-countdown zozo-countdown-ended layout-' . esc_attr( $settings['layout'] ) . '" data-state="ended" data-ended="1" data-end="' . esc_attr( $end_message ) . '">';
            if ( function_exists( 'zozo_eb_the_event_ended_notice' ) ) {
                zozo_eb_the_event_ended_notice( $event->ID, 'countdown' );
            } else {
                echo '<p>' . esc_html( $end_message ) . '</p>';
            }
            echo '</div>';
            return;
        }

        $date = '';
        $time = '';
        if ( '' !== $iso ) {
            try {
                $datetime = new \DateTime( $iso );
                $date     = $datetime->format( 'Y-m-d' );
                $time     = $datetime->format( 'H:i:s' );
            } catch ( \Exception $e ) {
                echo '<p>' . esc_html__( 'Invalid event date', 'zeventra' ) . '</p>';
                return;
            }
        }

        $image_id  = get_post_thumbnail_id($event->ID);
        $image_url = '';

        if ($image_id) {
            $image_url = wp_get_attachment_image_url($image_id, 'full');
        }

        $redirect_url = !empty($settings['redirect_url']['url']) 
            ? esc_url($settings['redirect_url']['url']) 
            : '';

        $wrapper_style = '';
        if (
            $settings['layout'] === 'modern' &&
            $settings['show_image'] === 'yes' &&
            !empty($image_url)
        ) {
            $wrapper_style = 'style="background-image:url(' . esc_url($image_url) . ');"';
        }

        $is_ongoing = ( 'ongoing' === $state );
        $wrap_class = 'zozo-countdown layout-' . $settings['layout'];
        if ( $is_ongoing ) {
            $wrap_class .= ' zozo-countdown-ended';
        }
        ?>

        <div class="<?php echo esc_attr( $wrap_class ); ?>"
            <?php echo wp_kses_post( $wrapper_style ); ?>
            data-date="<?php echo esc_attr( $iso ); ?>"
            data-end-at="<?php echo esc_attr( isset( $display['end_iso'] ) ? $display['end_iso'] : '' ); ?>"
            data-next-date="<?php echo esc_attr( isset( $display['next_start_iso'] ) ? $display['next_start_iso'] : '' ); ?>"
            data-next-end-at="<?php echo esc_attr( isset( $display['next_end_iso'] ) ? $display['next_end_iso'] : '' ); ?>"
            data-state="<?php echo esc_attr( $state ); ?>"
            data-ended="0"
            data-ongoing="<?php echo esc_attr( $ongoing_label ); ?>"
            data-end="<?php echo esc_attr( $end_message ); ?>"
            data-redirect="<?php echo esc_attr($redirect_url); ?>">

            <?php
            if ($settings['show_image'] === 'yes' && $settings['layout'] !== 'modern' && !empty($image_url)) : ?>
                <div class="cd-image"
                    style="background-image:url('<?php echo esc_url($image_url); ?>')">
                </div>
            <?php endif; ?>

            <div class="cd-content">

                <h2 class="cd-title">
                    <?php echo esc_html( zozo_eb_get_plain_post_title( $event->ID ) ); ?>
                </h2>

                <div class="cd-meta">
                    <?php if ( '' !== $date ) : ?>
                    <span class="cd-date">
                        <?php echo esc_html(date_i18n(get_option('date_format'), strtotime($date))); ?>
                    </span>
                    <?php endif; ?>

                    <?php if (!empty($time) && $time !== '00:00:00') : ?>
                        <span class="cd-time">
                            <?php
                            echo esc_html(
                                function_exists( 'zozo_eb_format_event_time' )
                                    ? zozo_eb_format_event_time( $time )
                                    : $time
                            );
                            ?>
                        </span>
                    <?php endif; ?>
                </div>

                <?php if ($settings['show_extra_text'] === 'yes' && !empty($settings['extra_text'])) : ?>
                    <div class="cd-extra-text">
                        <?php echo esc_html($settings['extra_text']); ?>
                    </div>
                <?php endif; ?>

                <?php if ( $is_ongoing ) : ?>
                    <div class="zozo-eb-event-ended-notice" role="status">
                        <span class="zozo-eb-event-ended-icon" aria-hidden="true">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                        </span>
                        <span class="zozo-eb-event-ended-text"><?php echo esc_html( $ongoing_label ); ?></span>
                    </div>
                <?php else : ?>
                <div class="cd-timer">

                    <div class="cd-box">
                        <span class="d">00</span>
                        <small><?php esc_html_e('Days', 'zeventra'); ?></small>
                    </div>

                    <div class="cd-box">
                        <span class="h">00</span>
                        <small><?php esc_html_e('Hours', 'zeventra'); ?></small>
                    </div>

                    <div class="cd-box">
                        <span class="m">00</span>
                        <small><?php esc_html_e('Minutes', 'zeventra'); ?></small>
                    </div>

                    <div class="cd-box">
                        <span class="s">00</span>
                        <small><?php esc_html_e('Seconds', 'zeventra'); ?></small>
                    </div>

                </div>
                <?php endif; ?>

                <?php if ($settings['show_button'] === 'yes') :

                    $btn_url = !empty($settings['button_link']['url']) 
                        ? esc_url($settings['button_link']['url']) 
                        : get_permalink($event->ID);

                    $target = !empty($settings['button_link']['is_external']) ? ' target="_blank"' : '';
                    $nofollow = !empty($settings['button_link']['nofollow']) ? ' rel="nofollow"' : '';
                ?>

                    <a href="<?php echo esc_url( $btn_url ); ?>" class="zozo-btn"<?php echo wp_kses_post( $target . ' ' . $nofollow ); ?>>
                        <?php echo esc_html($settings['button_text']); ?>
                    </a>

                <?php endif; ?>

            </div>

        </div>

        <?php
    }

}