<?php

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Sleek_EA_Sleek_Gradient_Button extends \Elementor\Widget_Base {

    public function get_name() {
        return 'sleek_gradient_button';
    }

    public function get_title() {
        return __('Sleek Gradient Button', 'sleek-elementor-addon');
    }

    public function get_icon() {
        return 'eicon-button';
    }

    public function get_categories() {
        return ['sleek-widgets'];
    }

    protected function _register_controls() {

        // Content Section
        $this->start_controls_section(
            'content_section',
            [
                'label' => __('Content', 'sleek-elementor-addon'),
                'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->add_control(
            'button_text',
            [
                'label' => __('Button Text', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::TEXT,
                'default' => __('Click Me', 'sleek-elementor-addon'),
                'label_block' => true,
            ]
        );

        $this->add_control(
            'button_link',
            [
                'label' => __('Link', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::URL,
                'placeholder' => __('https://your-link.com', 'sleek-elementor-addon'),
                'default' => [
                    'url' => '',
                    'is_external' => true,
                    'nofollow' => true,
                ],
                'label_block' => true,
            ]
        );

        $this->end_controls_section();

        // Style Section
        $this->start_controls_section(
            'style_section',
            [
                'label' => __('Style', 'sleek-elementor-addon'),
                'tab' => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        // Button Alignment
        $this->add_control(
            'button_alignment',
            [
                'label' => __('Alignment', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::CHOOSE,
                'options' => [
                    'left' => [
                        'title' => __('Left', 'sleek-elementor-addon'),
                        'icon' => 'eicon-text-align-left',
                    ],
                    'center' => [
                        'title' => __('Center', 'sleek-elementor-addon'),
                        'icon' => 'eicon-text-align-center',
                    ],
                    'right' => [
                        'title' => __('Right', 'sleek-elementor-addon'),
                        'icon' => 'eicon-text-align-right',
                    ],
                ],
                'default' => 'center',
                'selectors' => [
                    '{{WRAPPER}} .sleek-gradient-button-container' => 'text-align: {{VALUE}};',
                ],
            ]
        );

        // Gradient Colors
        $this->add_control(
            'gradient_start',
            [
                'label' => __('Gradient Start Color', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'default' => '#ff7e5f',
            ]
        );

        $this->add_control(
            'gradient_end',
            [
                'label' => __('Gradient End Color', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'default' => '#feb47b',
            ]
        );

        $this->add_control(
            'gradient_direction',
            [
                'label' => __('Gradient Direction', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'options' => [
                    'to right' => __('Left to Right', 'sleek-elementor-addon'),
                    'to bottom' => __('Top to Bottom', 'sleek-elementor-addon'),
                    'circle' => __('Radial', 'sleek-elementor-addon'),
                ],
                'default' => 'to right',
            ]
        );

        // Typography
        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'typography',
                'selector' => '{{WRAPPER}} .sleek-gradient-button',
            ]
        );

        // Padding
        $this->add_control(
            'button_padding',
            [
                'label' => __('Padding', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em', 'rem'],
                'default' => [
                    'top' => 12,
                    'right' => 24,
                    'bottom' => 12,
                    'left' => 24,
                ],
                'selectors' => [
                    '{{WRAPPER}} .sleek-gradient-button' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        // Border Radius
        $this->add_control(
            'border_radius',
            [
                'label' => __('Border Radius', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'range' => [
                    'px' => [
                        'min' => 0,
                        'max' => 50,
                        'step' => 1,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .sleek-gradient-button' => 'border-radius: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        // Box Shadow
        $this->add_group_control(
            \Elementor\Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'box_shadow',
                'selector' => '{{WRAPPER}} .sleek-gradient-button',
            ]
        );

        // Hover Effects
        $this->start_controls_tabs('button_effects');

        $this->start_controls_tab(
            'normal_tab',
            [
                'label' => __('Normal', 'sleek-elementor-addon'),
            ]
        );

        $this->add_control(
            'button_text_color',
            [
                'label' => __('Text Color', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-gradient-button' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_tab();

        $this->start_controls_tab(
            'hover_tab',
            [
                'label' => __('Hover', 'sleek-elementor-addon'),
            ]
        );

        $this->add_control(
            'button_hover_text_color',
            [
                'label' => __('Text Color', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-gradient-button:hover' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_tab();
        $this->end_controls_tabs();

        $this->end_controls_section();
    }

    protected function render() {
        $settings = $this->get_settings_for_display();

        $gradient_css = "background: linear-gradient({$settings['gradient_direction']}, {$settings['gradient_start']}, {$settings['gradient_end']});";

        echo '<div class="sleek-gradient-button-container">';
        echo '<a href="' . esc_url($settings['button_link']['url']) . '" class="sleek-gradient-button" style="' . esc_attr($gradient_css) . '">' . esc_html($settings['button_text']) . '</a>';
        echo '</div>';
    }
}
