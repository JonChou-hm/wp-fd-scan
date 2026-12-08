<?php

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Icons_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Utils;

class Sleek_EA_Sleek_Icon_Box extends Widget_Base {

    public function get_name() {
        return 'sleek_icon_box';
    }

    public function get_title() {
        return __('Sleek Icon Box', 'sleek-elementor-addon');
    }

    public function get_icon() {
        return 'eicon-info-box';
    }

    public function get_categories() {
        return ['sleek-widgets'];
    }

    public function get_keywords() {
        return ['icon', 'box', 'sleek', 'info', 'elementor'];
    }

    protected function register_controls() {
        // Content Tab
        $this->start_controls_section(
            'section_content',
            [
                'label' => __('Content', 'sleek-elementor-addon'),
            ]
        );

        // Icon Control
        $this->add_control(
            'icon',
            [
                'label' => __('Icon', 'sleek-elementor-addon'),
                'type' => Controls_Manager::ICONS,
                'default' => [
                    'value' => 'fas fa-star',
                    'library' => 'solid',
                ],
            ]
        );

        // Title
        $this->add_control(
            'title',
            [
                'label' => __('Title', 'sleek-elementor-addon'),
                'type' => Controls_Manager::TEXT,
                'dynamic' => ['active' => true,],
                'default' => __('Sleek Icon Box', 'sleek-elementor-addon'),
                'label_block' => true,
            ]
        );

        // Description
        $this->add_control(
            'description',
            [
                'label' => __('Description', 'sleek-elementor-addon'),
                'type' => Controls_Manager::TEXTAREA,
                'dynamic' => ['active' => true,],
                'rows' => 10,
                'default' => __('This is a sleek icon box description.', 'sleek-elementor-addon'),
                'label_block' => true,
            ]
        );

        // Link Control
        $this->add_control(
            'link',
            [
                'label' => __('Link', 'sleek-elementor-addon'),
                'type' => Controls_Manager::URL,
                'dynamic' => ['active' => true,],
                'placeholder' => __('https://your-link.com', 'sleek-elementor-addon'),
                'show_external' => true,
                'default' => [
                    'url' => '',
                    'is_external' => true,
                    'nofollow' => true,
                ],
            ]
        );

        // Icon Box Alignment
        $this->add_control(
            'icon_box_alignment',
            [
                'label' => __('Alignment', 'sleek-elementor-addon'),
                'type' => Controls_Manager::CHOOSE,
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
                    '{{WRAPPER}} .sleek-icon-box-content' => 'text-align: {{VALUE}};',
                ],
            ]
        );
        

        $this->end_controls_section();

        // Style Tab - Icon
        $this->start_controls_section(
            'section_icon_style',
            [
                'label' => __('Icon', 'sleek-elementor-addon'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'icon_color',
            [
                'label' => __('Icon Color', 'sleek-elementor-addon'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-icon-box-icon i' => 'color: {{VALUE}} !important;',
                    '{{WRAPPER}} .sleek-icon-box-icon svg' => 'fill: {{VALUE}} !important;',
                ],
                'default' => '#333',
            ]
        );        

        $this->add_control(
            'icon_size',
            [
                'label' => __('Icon Size', 'sleek-elementor-addon'),
                'type' => Controls_Manager::SLIDER,
                'default' => [
                    'size' => 50,
                    'unit' => 'px',
                ],
                'range' => [
                    'px' => [
                        'min' => 10,
                        'max' => 100,
                    ],
                ],
                'selectors' => [
                    '{{WRAPPER}} .sleek-icon-box-icon i' => 'font-size: {{SIZE}}{{UNIT}} !important;',
                    '{{WRAPPER}} .sleek-icon-box-icon svg' => 'width: {{SIZE}}{{UNIT}} !important; height: {{SIZE}}{{UNIT}} !important;',
                ],
            ]
        );        

        $this->end_controls_section();

        // Style Tab - Title
        $this->start_controls_section(
            'section_title_style',
            [
                'label' => __('Title', 'sleek-elementor-addon'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );
        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'title_typography',
                'selector' => '{{WRAPPER}} .sleek-icon-box-title',
            ]
        );
        $this->add_control(
            'title_color',
            [
                'label' => __('Title Color', 'sleek-elementor-addon'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-icon-box-title' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_section();

        // Style Tab - Description
        $this->start_controls_section(
            'section_description_style',
            [
                'label' => __('Description', 'sleek-elementor-addon'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );
        $this->add_group_control(
            Group_Control_Typography::get_type(),
            [
                'name' => 'description_typography',
                'selector' => '{{WRAPPER}} .sleek-icon-box-description',
            ]
        );
        $this->add_control(
            'description_color',
            [
                'label' => __('Description Color', 'sleek-elementor-addon'),
                'type' => Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-icon-box-description' => 'color: {{VALUE}};',
                ],
            ]
        );
        $this->end_controls_section();

        //Style Tab - Box
        $this->start_controls_section(
            'section_box_style',
            [
                'label' => __('Box', 'sleek-elementor-addon'),
                'tab' => Controls_Manager::TAB_STYLE,
            ]
        );
        $this->add_group_control(
            Group_Control_Background::get_type(),
            [
                'name' => 'box_background',
                'selector' => '{{WRAPPER}} .sleek-icon-box',
            ]
        );
        $this->add_control(
            'box_padding',
            [
                'label' => __('Padding', 'sleek-elementor-addon'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .sleek-icon-box' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        // Box Border Radius (Rounded Corners)
        $this->add_control(
            'box_border_radius',
            [
                'label' => __('Border Radius', 'sleek-elementor-addon'),
                'type' => Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors' => [
                    '{{WRAPPER}} .sleek-icon-box' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
            );

        $this->add_group_control(
            Group_Control_Border::get_type(),
            [
                'name' => 'box_border',
                'selector' => '{{WRAPPER}} .sleek-icon-box',
            ]
        );
        $this->add_group_control(
            Group_Control_Box_Shadow::get_type(),
            [
                'name' => 'box_shadow',
                'selector' => '{{WRAPPER}} .sleek-icon-box',
            ]
        );
        $this->end_controls_section();
    }

    public function render() {
        $settings = $this->get_settings_for_display();
    
        if (!empty($settings['icon']['value'])) {
            $this->add_render_attribute('icon_wrapper', 'class', 'sleek-icon-box-icon');
        }
    
        // Get link attributes
        $link_open = '';
        $link_close = '';
        if (!empty($settings['link']['url'])) {
            $this->add_render_attribute('link', 'href', esc_url($settings['link']['url']));
            if (!empty($settings['link']['is_external'])) {
                $this->add_render_attribute('link', 'target', '_blank');
            }
            if (!empty($settings['link']['nofollow'])) {
                $this->add_render_attribute('link', 'rel', 'nofollow');
            }
            $link_open = '<a ' . $this->get_render_attribute_string('link') . '>';
            $link_close = '</a>';
        }
    
        ?>
        <div class="sleek-icon-box">
            <?php echo wp_kses_post($link_open); ?>
                <div class="sleek-icon-box-content">
                <div <?php echo wp_kses_post($this->get_render_attribute_string('icon_wrapper')); ?>>
                        <?php Icons_Manager::render_icon($settings['icon'], ['aria-hidden' => 'true']); ?>
                    </div>
                    <h3 class="sleek-icon-box-title"><?php echo esc_html($settings['title']); ?></h3>
                    <p class="sleek-icon-box-description"><?php echo esc_html($settings['description']); ?></p>
                </div>
            <?php wp_kses_post($link_close); ?>
        </div>
        <?php
    }
 
} 