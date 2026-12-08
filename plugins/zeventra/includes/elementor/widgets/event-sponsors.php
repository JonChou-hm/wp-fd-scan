<?php

namespace Zeventra\Elementor\Widgets;

if ( ! defined( 'ABSPATH' ) ) exit;

use \Elementor\Widget_Base;
use \Elementor\Controls_Manager;

class Event_Sponsors extends Widget_Base {

    public function get_name() {
        return 'zozo_event_sponsors';
    }

    public function get_title() {
        return __('Zeventra Event Sponsors', 'zeventra');
    }

    public function get_icon() {
        return 'eicon-gallery-grid zozo-ec-ele-icon';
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

        $this->start_controls_section(
            'section_content',
            [
                'label' => __('Sponsors Content', 'zeventra'),
            ]
        );

        $repeater = new \Elementor\Repeater();

        $repeater->add_control(
            'name',
            [
                'label' => __('Sponsor Name', 'zeventra'),
                'type' => Controls_Manager::TEXT,
                'default' => 'Sponsor Name',
            ]
        );

        $repeater->add_control(
            'logo',
            [
                'label' => __('Logo', 'zeventra'),
                'type' => Controls_Manager::MEDIA,
            ]
        );

        $repeater->add_control(
            'link',
            [
                'label' => __('URL', 'zeventra'),
                'type' => Controls_Manager::URL,
            ]
        );

        $repeater->add_control(
            'level',
            [
                'label' => __('Level', 'zeventra'),
                'type' => Controls_Manager::SELECT,
                'options' => [
                    'diamond' => 'Diamond',
                    'gold'    => 'Gold',
                    'silver'  => 'Silver',
                ],
                'default' => 'silver',
            ]
        );

        $this->add_control(
            'sponsors',
            [
                'label' => __('Sponsors List', 'zeventra'),
                'type' => Controls_Manager::REPEATER,
                'fields' => $repeater->get_controls(),
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'section_cta',
            [
                'label' => __('Become Sponsor Button', 'zeventra'),
            ]
        );

        $this->add_control(
            'show_cta',
            [
                'label' => __('Show Button', 'zeventra'),
                'type' => Controls_Manager::SWITCHER,
                'label_on' => __('Show', 'zeventra'),
                'label_off' => __('Hide', 'zeventra'),
                'return_value' => 'yes',
                'default' => 'yes',
            ]
        );

        $this->add_control(
            'cta_text',
            [
                'label' => __('Button Text', 'zeventra'),
                'type' => Controls_Manager::TEXT,
                'default' => __('Become a Sponsor', 'zeventra'),
                'condition' => [
                    'show_cta' => 'yes'
                ],
            ]
        );

        $this->add_control(
            'cta_link',
            [
                'label' => __('Button URL', 'zeventra'),
                'type' => Controls_Manager::URL,
                'condition' => [
                    'show_cta' => 'yes'
                ],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'marquee_settings',
            [
                'label' => __('Marquee Settings', 'zeventra'),
            ]
        );
        $this->add_control(
            'enable_marquee',
            [
                'label' => __('Enable Marquee Slider', 'zeventra'),
                'type' => Controls_Manager::SWITCHER,
                'label_on' => __('Yes', 'zeventra'),
                'label_off' => __('No', 'zeventra'),
                'return_value' => 'yes',
                'default' => 'no',
            ]
        );

        $this->add_control(
            'pause_on_hover',
            [
                'label' => __('Pause on Hover', 'zeventra'),
                'type' => Controls_Manager::SWITCHER,
                'return_value' => 'yes',
                'default' => 'yes',
                'condition' => [
                    'enable_marquee' => 'yes'
                ],
            ]
        );

        $this->add_control(
            'diamond_speed',
            [
                'label' => __('Diamond Speed', 'zeventra'),
                'type' => Controls_Manager::NUMBER,
                'default' => 0.8,
                'condition' => [
                    'enable_marquee' => 'yes'
                ],
            ]
        );

        $this->add_control(
            'gold_speed',
            [
                'label' => __('Gold Speed', 'zeventra'),
                'type' => Controls_Manager::NUMBER,
                'default' => 0.8,
                'condition' => [
                    'enable_marquee' => 'yes'
                ],
            ]
        );

        $this->add_control(
            'silver_speed',
            [
                'label' => __('Silver Speed', 'zeventra'),
                'type' => Controls_Manager::NUMBER,
                'default' => 0.8,
                'condition' => [
                    'enable_marquee' => 'yes'
                ],
            ]
        );

        $this->add_control(
            'diamond_direction',
            [
                'label' => __('Diamond Direction', 'zeventra'),
                'type' => Controls_Manager::SELECT,
                'options' => [
                    '1' => 'Forward',
                    '-1' => 'Reverse',
                ],
                'default' => '1',
                'condition' => [
                    'enable_marquee' => 'yes'
                ],
            ]
        );

        $this->add_control(
            'gold_direction',
            [
                'label' => __('Gold Direction', 'zeventra'),
                'type' => Controls_Manager::SELECT,
                'options' => [
                    '1' => 'Forward',
                    '-1' => 'Reverse',
                ],
                'default' => '-1',
                'condition' => [
                    'enable_marquee' => 'yes'
                ],
            ]
        );

        $this->add_control(
            'silver_direction',
            [
                'label' => __('Silver Direction', 'zeventra'),
                'type' => Controls_Manager::SELECT,
                'options' => [
                    '1' => 'Forward',
                    '-1' => 'Reverse',
                ],
                'default' => '1',
                'condition' => [
                    'enable_marquee' => 'yes'
                ],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_section',
            [
                'label' => __('Style', 'zeventra'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_responsive_control(
            'columns',
            [
                'label' => __('Columns', 'zeventra'),
                'type' => Controls_Manager::SELECT,
                'options' => [
                    '1' => '1',
                    '2' => '2',
                    '3' => '3',
                    '4' => '4',
                    '5' => '5',
                ],
                'default' => '4',
                'selectors' => [
                    '{{WRAPPER}} .zozo-sponsor-grid' => 'grid-template-columns: repeat({{VALUE}}, 1fr);',
                ],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_heading',
            [
                'label' => __('Level Heading', 'zeventra'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'heading_color',
            [
                'label' => __('Color', 'zeventra'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zozo-sponsor-heading h2' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'heading_typography',
                'selector' => '{{WRAPPER}} .zozo-sponsor-heading h2',
            ]
        );

        $this->add_responsive_control(
            'heading_spacing',
            [
                'label' => __('Bottom Spacing', 'zeventra'),
                'type' => Controls_Manager::SLIDER,
                'range' => [
                    'px' => [
                        'min' => 0,
                        'max' => 100,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .zozo-sponsor-heading' => 'margin-bottom: {{SIZE}}px;',
                ],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_card',
            [
                'label' => __('Sponsor Card', 'zeventra'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'card_bg',
            [
                'label' => __('Background', 'zeventra'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zozo-sponsor-item' => 'background: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'card_border_color',
            [
                'label' => __('Border Color', 'zeventra'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zozo-sponsor-item' => 'border-color: {{VALUE}};',
                ],
            ]
        );

        $this->add_responsive_control(
            'card_padding',
            [
                'label' => __('Padding', 'zeventra'),
                'type' => Controls_Manager::DIMENSIONS,
                'selectors' => [
                    '{{WRAPPER}} .zozo-sponsor-item' =>
                        'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'card_radius',
            [
                'label' => __('Border Radius', 'zeventra'),
                'type' => Controls_Manager::SLIDER,
                'range' => [
                    'px' => ['min' => 0, 'max' => 50],
                ],
                'selectors' => [
                    '{{WRAPPER}} .zozo-sponsor-item' => 'border-radius: {{SIZE}}px;',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'card_shadow',
                'selector' => '{{WRAPPER}} .zozo-sponsor-item',
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_logo',
            [
                'label' => __('Logo', 'zeventra'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_responsive_control(
            'logo_width',
            [
                'label' => __('Width', 'zeventra'),
                'type' => Controls_Manager::SLIDER,
                'range' => [
                    'px' => ['min' => 20, 'max' => 300],
                ],
                'selectors' => [
                    '{{WRAPPER}} .zozo-sponsor-item img' => 'max-width: {{SIZE}}px;',
                ],
            ]
        );

        $this->add_control(
            'logo_filter',
            [
                'label' => __('Logo Color Filter', 'zeventra'),
                'type' => Controls_Manager::SELECT,
                'default' => 'none',
                'options' => [
                    'none' => __('Original', 'zeventra'),
                    'grayscale(100%)' => __('Black & White', 'zeventra'),
                    'grayscale(100%) brightness(0.8)' => __('Dark BW', 'zeventra'),
                    'brightness(0.7)' => __('Dark', 'zeventra'),
                    'contrast(1.2)' => __('High Contrast', 'zeventra'),
                ],
                'selectors' => [
                    '{{WRAPPER}} .zozo-sponsor-item img' => 'filter: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'logo_hover_filter',
            [
                'label' => __('Hover Filter', 'zeventra'),
                'type' => Controls_Manager::SELECT,
                'default' => 'none',
                'options' => [
                    'none' => __('Original', 'zeventra'),
                    'grayscale(100%)' => __('Black & White', 'zeventra'),
                    'grayscale(0%)' => __('Color Restore', 'zeventra'),
                    'brightness(1.2)' => __('Bright', 'zeventra'),
                ],
                'selectors' => [
                    '{{WRAPPER}} .zozo-sponsor-item:hover img' => 'filter: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'style_cta',
            [
                'label' => __('sponsor Button', 'zeventra'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->start_controls_tabs('cta_style_tabs');

        $this->start_controls_tab(
            'cta_tab_normal',
            [
                'label' => __('Normal', 'zeventra'),
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Background::get_type(),
            [
                'name' => 'cta_bg',
                'types' => ['classic', 'gradient'],
                'selector' => '{{WRAPPER}} .zozo-cta-btn',
            ]
        );

        $this->add_control(
            'cta_color',
            [
                'label' => __('Text Color', 'zeventra'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zozo-cta-btn' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Border::get_type(),
            [
                'name' => 'cta_border',
                'selector' => '{{WRAPPER}} .zozo-cta-btn',
            ]
        );

        $this->end_controls_tab();

        $this->start_controls_tab(
            'cta_tab_hover',
            [
                'label' => __('Hover', 'zeventra'),
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Background::get_type(),
            [
                'name' => 'cta_bg_hover',
                'types' => ['classic', 'gradient'],
                'selector' => '{{WRAPPER}} .zozo-cta-btn:hover',
            ]
        );

        $this->add_control(
            'cta_color_hover',
            [
                'label' => __('Text Color', 'zeventra'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .zozo-cta-btn:hover' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Border::get_type(),
            [
                'name' => 'cta_border_hover',
                'selector' => '{{WRAPPER}} .zozo-cta-btn:hover',
            ]
        );


        $this->end_controls_tab();

        $this->end_controls_tabs();

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'cta_typo',
                'selector' => '{{WRAPPER}} .zozo-cta-btn',
            ]
        );

        $this->add_responsive_control(
            'cta_padding',
            [
                'label' => __('Padding', 'zeventra'),
                'type' => Controls_Manager::DIMENSIONS,
                'selectors' => [
                    '{{WRAPPER}} .zozo-cta-btn' =>
                        'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'cta_radius',
            [
                'label' => __('Border Radius', 'zeventra'),
                'type' => Controls_Manager::SLIDER,
                'selectors' => [
                    '{{WRAPPER}} .zozo-cta-btn' => 'border-radius: {{SIZE}}px;',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'cta_shadow',
                'selector' => '{{WRAPPER}} .zozo-cta-btn',
            ]
        );

        $this->end_controls_section();
    }

    protected function render() {

        $settings = $this->get_settings_for_display();
        $items = $settings['sponsors'];

        if (empty($items)) return;

        $grouped = [
            'diamond' => [],
            'gold'    => [],
            'silver'  => [],
        ];

        foreach ($items as $item) {
            $grouped[$item['level']][] = $item;
        }

        // LEVEL SETTINGS (from Elementor controls)
        $speed_map = [
            'diamond' => $settings['diamond_speed'] ?? 1,
            'gold'    => $settings['gold_speed'] ?? 0.8,
            'silver'  => $settings['silver_speed'] ?? 0.6,
        ];

        $direction_map = [
            'diamond' => $settings['diamond_direction'] ?? 1,
            'gold'    => $settings['gold_direction'] ?? -1,
            'silver'  => $settings['silver_direction'] ?? 1,
        ];

        $enable_marquee = !empty($settings['enable_marquee']) && $settings['enable_marquee'] === 'yes';

        $pause = !empty($settings['pause_on_hover']) && $settings['pause_on_hover'] === 'yes' ? 'yes' : 'no';

        echo '<div class="zozo-sponsors-wrapper">';

        foreach ($grouped as $level => $list) {

            if (empty($list)) continue;

            $speed = $speed_map[$level] ?? 1;
            $direction = $direction_map[$level] ?? 1;

            echo '<div class="zozo-sponsor-section zozo-' . esc_attr($level) . '">';

            echo '<div class="zozo-sponsor-heading">';
            $level = $level ?? '';
            echo '<h2>' . esc_html( ucfirst( $level ) ) . ' Sponsors</h2>';
            echo '</div>';

           $wrapper_class = $enable_marquee
                ? 'zozo-sponsor-slider zozo-marquee'
                : 'zozo-sponsor-grid-mode';

            echo '<div class="' . esc_attr($wrapper_class) . '"
                data-level="' . esc_attr($level) . '"
                data-speed="' . esc_attr($speed) . '"
                data-direction="' . esc_attr($direction) . '"
                data-pause="' . esc_attr($pause) . '"
                data-marquee="' . esc_attr($enable_marquee ? 'yes' : 'no') . '">';

            echo '<div class="zozo-sponsor-grid ' . ($enable_marquee ? 'is-marquee' : 'is-grid') . '">';

            foreach ($list as $s) {

                $link = $s['link']['url'] ?? '';

                echo '<div class="zozo-sponsor-item">';

                if (!empty($link)) {
                    echo '<a href="' . esc_url($link) . '">';
                }

                if (!empty($s['logo']['url'])) {
                    echo '<img src="' . esc_url($s['logo']['url']) . '" alt="' . esc_attr($s['name']) . '">';
                }

                echo '<div class="zozo-name">' . esc_html($s['name']) . '</div>';

                if (!empty($link)) {
                    echo '</a>';
                }

                echo '</div>';
            }

            echo '</div>'; // track
            echo '</div>'; // slider
            echo '</div>'; // section
        }

        echo '</div>';
        if (!empty($settings['show_cta']) && $settings['show_cta'] === 'yes') {

            $cta_text = $settings['cta_text'] ?? 'Become a Sponsor';
            $cta_link = $settings['cta_link']['url'] ?? '';

            $target = !empty($settings['cta_link']['is_external']) ? '_blank' : '_self';

            echo '<div class="zozo-sponsor-cta">';

            if ($cta_link) {
                echo '<a class="zozo-cta-btn" href="' . esc_url($cta_link) . '" target="' . esc_attr($target) . '">';
                echo esc_html($cta_text);
                echo '</a>';
            } else {
                echo '<span class="zozo-cta-btn">' . esc_html($cta_text) . '</span>';
            }

            echo '</div>';
        }
    }
}