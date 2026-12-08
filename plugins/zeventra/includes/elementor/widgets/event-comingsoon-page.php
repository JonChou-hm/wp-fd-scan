<?php

namespace Zeventra\Elementor\Widgets;

if ( ! defined( 'ABSPATH' ) ) exit;

use \Elementor\Widget_Base;
use \Elementor\Controls_Manager;

class Coming_Soon extends Widget_Base {

    public function get_name() {
        return 'zozo_event_coming_soon';
    }

    public function get_title() {
        return __('Zeventra Coming Soon', 'zeventra');
    }

    public function get_icon() {
        return 'eicon-countdown zozo-ec-ele-icon';
    }

    public function get_categories() {
        return ['zozo-elements'];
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

        $this->start_controls_section('section_content', [
            'label' => __('Content', 'zeventra'),
        ]);

        $this->add_control('source', [
            'label' => __('Countdown Type', 'zeventra'),
            'type' => Controls_Manager::SELECT,
            'default' => 'event_auto',
            'options' => [
                'manual_date' => __('Manual Coming Soon', 'zeventra'),
                'event_auto'  => __('Next Upcoming Event', 'zeventra'),
                'event_manual'=> __('Select Event', 'zeventra'),
            ],
        ]);

        $this->add_control('manual_title', [
            'label' => __('Title', 'zeventra'),
            'type' => Controls_Manager::TEXT,
            'default' => 'Coming Soon',
            'condition' => ['source' => 'manual_date']
        ]);

        $this->add_control('manual_desc', [
            'label' => __('Description', 'zeventra'),
            'type' => Controls_Manager::TEXTAREA,
            'default' => 'Stay tuned for something amazing!',
            'condition' => ['source' => 'manual_date']
        ]);

        $this->add_control('manual_date', [
            'label' => __('Select Date & Time', 'zeventra'),
            'type' => Controls_Manager::DATE_TIME,
            'condition' => ['source' => 'manual_date']
        ]);

        $this->add_control('event_id', [
            'label' => __('Select Event', 'zeventra'),
            'type' => Controls_Manager::SELECT,
            'options' => $events,
            'condition' => ['source' => 'event_manual'],
        ]);

        $this->add_control(
            'enable_video',
            [
                'label' => __('Enable Video Button', 'zeventra'),
                'type' => Controls_Manager::SWITCHER,
                'label_on' => __('Yes', 'zeventra'),
                'label_off' => __('No', 'zeventra'),
                'return_value' => 'yes',
                'default' => 'no',
            ]
        );

        $this->add_control(
            'video_url',
            [
                'label' => __('Video URL', 'zeventra'),
                'type' => Controls_Manager::URL,
                'placeholder' => 'https://youtube.com/',
                'condition' => ['enable_video' => 'yes'],
            ]
        );
        $this->add_control(
            'video_text',
            [
                'label' => __('Video Text', 'zeventra'),
                'type' => Controls_Manager::TEXT,
                'default' => __('Watch Promo Video', 'zeventra'),
                'condition' => ['enable_video' => 'yes'],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section('section_bg', [
            'label' => __('Background & Animation', 'zeventra'),
        ]);

        $this->add_control('enable_animation', [
            'label' => __('Enable Background Animation', 'zeventra'),
            'type' => Controls_Manager::SWITCHER,
            'label_on' => 'Yes',
            'label_off' => 'No',
            'return_value' => 'yes',
            'default' => 'yes',
        ]);

        $this->add_control('animation_type', [
            'label' => __('Animation Type', 'zeventra'),
            'type' => Controls_Manager::SELECT,
            'options' => [
                'gradient'  => 'Gradient Flow',
                'blobs'     => 'Glow Blobs',
                'particles' => 'Particles',
                'all'       => 'All Combined',
            ],
            'default' => 'all',
            'condition' => ['enable_animation' => 'yes']
        ]);

        $this->add_control('bg_image', [
            'label' => __('Background Image', 'zeventra'),
            'type' => Controls_Manager::MEDIA,
        ]);

        $this->add_control('bg_overlay_color', [
            'label' => __('Overlay Color', 'zeventra'),
            'type' => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .zozo-coming-overlay' => 'background: {{VALUE}};',
            ],
        ]);

        $this->end_controls_section();

        $this->start_controls_section('style_title', [
            'label' => __('Title', 'zeventra'),
            'tab' => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'title_typo',
                'selector' => '{{WRAPPER}} .zozo-coming-title',
            ]
        );

        $this->add_control('title_color', [
            'label' => __('Color', 'zeventra'),
            'type' => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .zozo-coming-title' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_responsive_control('title_margin', [
            'label' => __('Margin', 'zeventra'),
            'type' => Controls_Manager::DIMENSIONS,
            'selectors' => [
                '{{WRAPPER}} .zozo-coming-title' =>
                    'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->end_controls_section();

        $this->start_controls_section(
            'coming_desc_style',
            [
                'label' => esc_html__( 'Description', 'zeventra' ),
                'tab'   => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'desc_color',
            [
                'label' => esc_html__( 'Text Color', 'zeventra' ),
                'type'  => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zozo-coming-desc' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'desc_typography',
                'selector' => '{{WRAPPER}} .zozo-coming-desc',
            ]
        );

        $this->add_responsive_control(
            'desc_margin',
            [
                'label' => esc_html__( 'Margin', 'zeventra' ),
                'type'  => Controls_Manager::DIMENSIONS,
                'selectors' => [
                    '{{WRAPPER}} .zozo-coming-desc' =>
                        'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section('style_countdown', [
            'label' => __('Countdown', 'zeventra'),
            'tab' => Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('cd_bg', [
            'label' => __('Box Background', 'zeventra'),
            'type' => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .comming-cd-box' => 'background: {{VALUE}};',
            ],
        ]);

        $this->add_control('cd_color', [
            'label' => __('Number Color', 'zeventra'),
            'type' => Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .comming-cd-box span' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'cd_typo',
                'selector' => '{{WRAPPER}} .comming-cd-boxspan',
            ]
        );

        $this->add_responsive_control('cd_radius', [
            'label' => __('Border Radius', 'zeventra'),
            'type' => Controls_Manager::SLIDER,
            'selectors' => [
                '{{WRAPPER}} .comming-cd-box' => 'border-radius: {{SIZE}}px;',
            ],
        ]);

        $this->end_controls_section();

        $this->start_controls_section(
            'video_style_section',
            [
                'label' => __('Video Button', 'zeventra'),
                'tab'   => Controls_Manager::TAB_STYLE,
                'condition' => ['enable_video' => 'yes'],
            ]
        );

        $this->add_responsive_control(
            'video_size',
            [
                'label' => __('Size', 'zeventra'),
                'type'  => Controls_Manager::SLIDER,
                'range' => [
                    'px' => ['min' => 40, 'max' => 200],
                ],
                'selectors' => [
                    '{{WRAPPER}} .zozo-video-btn' => 'width: {{SIZE}}px; height: {{SIZE}}px;',
                ],
            ]
        );

        $this->add_control(
            'video_bg_color',
            [
                'label' => __('Background', 'zeventra'),
                'type'  => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zozo-video-btn' => 'background: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'video_icon_color',
            [
                'label' => __('Icon Color', 'zeventra'),
                'type'  => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .play-icon' => 'border-left-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'video_radius',
            [
                'label' => __('Border Radius', 'zeventra'),
                'type'  => Controls_Manager::SLIDER,
                'selectors' => [
                    '{{WRAPPER}} .zozo-video-btn' => 'border-radius: {{SIZE}}px;',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'video_shadow',
                'selector' => '{{WRAPPER}} .zozo-video-btn',
            ]
        );

        $this->start_controls_tabs('video_hover_tabs');

        $this->start_controls_tab('video_normal', ['label' => 'Normal']);

        $this->add_control(
            'video_bg_normal',
            [
                'label' => __('Background', 'zeventra'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zozo-video-btn' => 'background: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_tab();

        $this->start_controls_tab('video_hover', ['label' => 'Hover']);

        $this->add_control(
            'video_bg_hover',
            [
                'label' => __('Background Hover', 'zeventra'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zozo-video-btn:hover' => 'background: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'video_scale_hover',
            [
                'label' => __('Scale', 'zeventra'),
                'type' => Controls_Manager::SLIDER,
                'range' => [
                    'px' => ['min' => 1, 'max' => 2, 'step' => 0.1],
                ],
                'selectors' => [
                    '{{WRAPPER}} .zozo-video-btn:hover' => 'transform: scale({{SIZE}});',
                ],
            ]
        );

        $this->end_controls_tab();

        $this->end_controls_tabs();

        $this->end_controls_section();

        $this->start_controls_section(
            'style_video_text',
            [
                'label' => __('Video Text', 'zeventra'),
                'tab'   => Controls_Manager::TAB_STYLE,
                'condition' => ['enable_video' => 'yes'],
            ]
        );

        $this->add_control(
            'video_text_color',
            [
                'label' => __('Color', 'zeventra'),
                'type'  => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zozo-video-text' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'video_text_hover_color',
            [
                'label' => __('Hover Color', 'zeventra'),
                'type'  => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zozo-video-wrap:hover .zozo-video-text' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'video_text_typography',
                'selector' => '{{WRAPPER}} .zozo-video-text',
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Text_Shadow::get_type(),
            [
                'name' => 'video_text_shadow',
                'selector' => '{{WRAPPER}} .zozo-video-text',
            ]
        );

        $this->add_responsive_control(
            'video_text_margin',
            [
                'label' => __('Margin', 'zeventra'),
                'type'  => Controls_Manager::DIMENSIONS,
                'selectors' => [
                    '{{WRAPPER}} .zozo-video-text' =>
                        'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'video_alignment',
            [
                'label' => __('Alignment', 'zeventra'),
                'type' => Controls_Manager::CHOOSE,
                'options' => [
                    'flex-start' => [
                        'title' => __('Left', 'zeventra'),
                        'icon' => 'eicon-text-align-left',
                    ],
                    'center' => [
                        'title' => __('Center', 'zeventra'),
                        'icon' => 'eicon-text-align-center',
                    ],
                    'flex-end' => [
                        'title' => __('Right', 'zeventra'),
                        'icon' => 'eicon-text-align-right',
                    ],
                ],
                'default' => 'center',
                'selectors' => [
                    '{{WRAPPER}} .zozo-video-wrap' => 'justify-content: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_section();
        
    }

    private function get_next_upcoming_event_id() {

        $args = [
            'post_type'      => 'zozo_event',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
        ];

        $query = new \WP_Query($args);

        if (!$query->have_posts()) {
            return 0;
        }

        $now = current_time('timestamp');
        $closest_event = 0;
        $closest_time  = PHP_INT_MAX;

        foreach ($query->posts as $post) {

            $event_id = $post->ID;
            $timestamp = $this->zozo_get_event_timestamp($event_id);

            if ($timestamp && $timestamp > $now && $timestamp < $closest_time) {
                $closest_time  = $timestamp;
                $closest_event = $event_id;
            }
        }

        return $closest_event;
    }

    private function zozo_get_event_timestamp($event_id) {

        if ( function_exists( 'zozo_eb_get_next_occurrence' ) ) {
            $next = zozo_eb_get_next_occurrence( $event_id );
            if ( $next && ! empty( $next['start'] ) ) {
                return (int) $next['start'];
            }

            if ( function_exists( 'zozo_eb_get_active_occurrence' ) ) {
                $active = zozo_eb_get_active_occurrence( $event_id );
                if ( $active && ! empty( $active['start'] ) ) {
                    return (int) $active['start'];
                }
            }

            return false;
        }

        $date   = get_post_meta($event_id, 'zozo_start_date', true);
        $date   = $date ?: get_post_meta($event_id, '_zozo_start_date', true);

        $time   = get_post_meta($event_id, 'zozo_start_time', true);
        $time   = $time ?: get_post_meta($event_id, '_zozo_start_time', true);

        if (empty($date)) {
            return false;
        }

        if ( function_exists( 'zozo_eb_parse_event_datetime' ) ) {
            $datetime = zozo_eb_parse_event_datetime( $date, $time ? $time : '00:00:00', false );
        } else {
            $datetime = strtotime(trim($date . ' ' . ($time ? $time : '00:00')));
        }

        if (!$datetime) {
            return false;
        }

        $now = current_time('timestamp');

        return ($datetime > $now) ? $datetime : false;
    }


    protected function render() {

        $settings = $this->get_settings_for_display();

        $target = false;
        $title  = '';
        $desc   = '';

        if ($settings['source'] === 'manual_date') {

            if (!empty($settings['manual_date'])) {
                $target = strtotime($settings['manual_date']);
                $title  = $settings['manual_title'] ?? '';
                $desc   = $settings['manual_desc'] ?? '';
            } else {
                echo '<div class="zozo-error">Select date</div>';
                return;
            }

        } else {

            $event_id = ($settings['source'] === 'event_manual')
                ? intval($settings['event_id'])
                : $this->get_next_upcoming_event_id();

            if (!$event_id) return;

            $target = $this->zozo_get_event_timestamp($event_id);
            if (!$target) return;

            $title = zozo_eb_get_plain_post_title( $event_id );
            $desc  = zozo_eb_get_event_content_text( $event_id, 30 );
        }

        if (!$target) return;

        $bg_style = '';
        if (!empty($settings['bg_image']['url'])) {
            $bg_style = 'style="background-image:url(' . esc_url($settings['bg_image']['url']) . ');"';
        }

        echo '<div class="zozo-coming-wrapper" ' . wp_kses_post( $bg_style ) . '>';

        if ($settings['enable_animation'] === 'yes') {

            switch ($settings['animation_type']) {

                case 'gradient':
                    echo '<div class="zozo-bg-gradient"></div>';
                    break;

                case 'blobs':
                    echo '<div class="zozo-bg-blobs"></div>';
                    break;

                case 'particles':
                    echo '<canvas class="zozo-particles"></canvas>';
                    break;

                default:
                    echo '<div class="zozo-bg-gradient"></div>';
                    echo '<div class="zozo-bg-blobs"></div>';
                    echo '<canvas class="zozo-particles"></canvas>';
                    break;
            }
        }

        echo '<div class="zozo-coming-overlay"></div>';
        echo '<div class="zozo-coming-inner">';


        if ($title) {
            echo '<h1 class="zozo-coming-title">' . esc_html($title) . '</h1>';
        }

        if ($desc) {
            echo '<p class="zozo-coming-desc">' . esc_html($desc) . '</p>';
        }

        echo '<div class="zozo-coming-countdown" data-time="' . esc_attr($target) . '">';

        foreach (['days','hours','minutes','seconds'] as $unit) {
            echo '<div class="comming-cd-box">
                    <span class="' . esc_attr( $unit ) . '"></span>
                    <label>' . esc_html( ucfirst( $unit ) ) . '</label>
                </div>';
        }

        echo '</div>';

        if (!empty($settings['cta_text']) && !empty($settings['cta_link']['url'])) {

            $target_attr = !empty($settings['cta_link']['is_external']) ? '_blank' : '_self';

            echo '<div class="zozo-coming-cta">';
            echo '<a class="zozo-btn" href="' . esc_url($settings['cta_link']['url']) . '" target="' . esc_attr($target_attr) . '">';
            echo esc_html($settings['cta_text']);
            echo '</a>';
            echo '</div>';
        }

        if ($settings['enable_video'] === 'yes' && !empty($settings['video_url']['url'])) {

            $video_url = esc_url($settings['video_url']['url']);
            $text      = $settings['video_text'] ?? 'Watch Promo Video';

            echo '<div class="zozo-video-wrap">

                    <a href="' . esc_url( $video_url ) . '" class="zozo-video-btn" data-video>
                        <span class="play-icon"></span>
                    </a>

                    <span class="zozo-video-text">' . esc_html($text) . '</span>

                </div>';
        }

        echo '</div></div>';
    }
}