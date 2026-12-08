<?php

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Sleek_EA_Sleek_Gradient_Heading extends \Elementor\Widget_Base {

    public function get_name() {
        return 'sleek_gradient_heading';
    }

    public function get_title() {
        return __('Sleek Gradient Heading', 'sleek-elementor-addon');
    }

    public function get_icon() {
        return 'eicon-t-letter';
    }

    public function get_categories() {
        return ['sleek-widgets'];
    }

    protected function _register_controls() {

        $this->start_controls_section(
            'content_section',
            [
                'label' => __('Content', 'sleek-elementor-addon'),
                'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->add_control(
            'heading_text',
            [
                'label' => __('Heading Text', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::TEXTAREA,
                'dynamic' => ['active' => true,],
                'default' => __('Hello there', 'sleek-elementor-addon'),
                'label_block' => true,
            ]
        );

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
            'gradient_start_location',
            [
                'label' => __('Gradient Start Position', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['%'],
                'range' => [
                    '%' => [
                        'min' => 0,
                        'max' => 100,
                        'step' => 1,
                    ],
                ],
                'default' => [
                    'size' => 0,
                    'unit' => '%',
                ],
            ]
        );
        
        $this->add_control(
            'gradient_end_location',
            [
                'label' => __('Gradient End Position', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['%'],
                'range' => [
                    '%' => [
                        'min' => 0,
                        'max' => 100,
                        'step' => 1,
                    ],
                ],
                'default' => [
                    'size' => 100,
                    'unit' => '%',
                ],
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

        $this->add_control(
            'heading_link',
            [
                'label' => __('Link', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::URL,
                'dynamic' => ['active' => true,],
                'placeholder' => __('https://your-link.com', 'sleek-elementor-addon'),
                'default' => [
                    'url' => '',
                    'is_external' => true,
                    'nofollow' => true,
                ],
                'label_block' => true,
            ]
        );

        $this->add_control(
            'html_tag',
            [
                'label' => __('HTML Tag', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'options' => [
                    'h1' => 'H1',
                    'h2' => 'H2',
                    'h3' => 'H3',
                    'h4' => 'H4',
                    'h5' => 'H5',
                    'h6' => 'H6',
                    'div' => 'DIV',
                    'span' => 'SPAN',
                    'p' => 'P',
                ],
                'default' => 'h2',
            ]
        );

        $this->end_controls_section();

        // Style Controls
        $this->start_controls_section(
            'style_section',
            [
                'label' => __('Style', 'sleek-elementor-addon'),
                'tab' => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        // Alignment
        $this->add_control(
            'text_alignment',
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
                'toggle' => true,
                'selectors' => [
                    '{{WRAPPER}} .sleek-gradient-heading' => 'text-align: {{VALUE}};',
                ],
            ]
        );

        // Typography
        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'typography',
                'selector' => '{{WRAPPER}} .sleek-gradient-heading',
            ]
        );

        // Text Stroke
        $this->add_control(
            'text_stroke',
            [
                'label' => __('Text Stroke Width', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'range' => [
                    'px' => [
                        'min' => 0,
                        'max' => 10,
                        'step' => 1,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .sleek-gradient-heading' => '-webkit-text-stroke-width: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'text_stroke_color',
            [
                'label' => __('Text Stroke Color', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-gradient-heading' => '-webkit-text-stroke-color: {{VALUE}};',
                ],
            ]
        );

        // Text Shadow
        $this->add_group_control(
            \Elementor\Group_Control_Text_Shadow::get_type(),
            [
                'name' => 'text_shadow',
                'selector' => '{{WRAPPER}} .sleek-gradient-heading',
            ]
        );

        // Blend Mode
        $this->add_control(
            'blend_mode',
            [
                'label' => __('Blend Mode', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'options' => [
                    'normal' => __('Normal', 'sleek-elementor-addon'),
                    'multiply' => __('Multiply', 'sleek-elementor-addon'),
                    'screen' => __('Screen', 'sleek-elementor-addon'),
                    'overlay' => __('Overlay', 'sleek-elementor-addon'),
                    'darken' => __('Darken', 'sleek-elementor-addon'),
                    'lighten' => __('Lighten', 'sleek-elementor-addon'),
                    'color-dodge' => __('Color Dodge', 'sleek-elementor-addon'),
                    'color-burn' => __('Color Burn', 'sleek-elementor-addon'),
                    'difference' => __('Difference', 'sleek-elementor-addon'),
                    'exclusion' => __('Exclusion', 'sleek-elementor-addon'),
                ],
                'default' => 'normal',
                'selectors' => [
                    '{{WRAPPER}} .sleek-gradient-heading' => 'mix-blend-mode: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_section();
    }

    protected function render() {
        $settings = $this->get_settings_for_display();
    
        // Get user-selected HTML tag
        $tag = !empty($settings['html_tag']) ? tag_escape($settings['html_tag']) : 'h2';
    
        // Get user-selected gradient direction
        $gradient_direction = $settings['gradient_direction'];
    
        // Apply color stops based on user settings
        $gradient_css = "background: " . ($gradient_direction === 'circle' ? "radial-gradient(circle" : "linear-gradient({$gradient_direction}") . ",
            " . esc_attr($settings['gradient_start']) . " " . esc_attr($settings['gradient_start_location']['size']) . "%, 
            " . esc_attr($settings['gradient_end']) . " " . esc_attr($settings['gradient_end_location']['size']) . "%
        );
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;";
    
        // Create opening tag
        echo "<" . esc_attr($tag) . " class='sleek-gradient-heading' style='" . esc_attr($gradient_css) . "'>";
    
        // Check if link is set
        if (!empty($settings['heading_link']['url'])) {
            $target = !empty($settings['heading_link']['is_external']) ? ' target="_blank"' : '';
            $nofollow = !empty($settings['heading_link']['nofollow']) ? ' rel="nofollow"' : '';
            echo "<a href='" . esc_url($settings['heading_link']['url']) . "' " . esc_attr($target) . " " . esc_attr($nofollow) . ">";
        }
    
        // Add heading text
        echo esc_html($settings['heading_text']);
    
        // Close link tag if set
        if (!empty($settings['heading_link']['url'])) {
            echo "</a>";
        }
    
        // Close HTML tag
        echo "</" . esc_attr($tag) . ">";
    }
    
}
