<?php

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Sleek_Image_Box_Widget extends \Elementor\Widget_Base {

    public function get_name() {
        return 'sleek_image_box';
    }

    public function get_title() {
        return __('Sleek Image Box', 'sleek-elementor-addon');
    }

    public function get_icon() {
        return 'eicon-image-box';
    }

    public function get_categories() {
        return ['sleek-widgets'];
    }

    protected function register_controls() {

        // Content Section
        $this->start_controls_section(
            'content_section',
            [
                'label' => __('Content', 'sleek-elementor-addon'),
                'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );

        $this->add_control(
            'image',
            [
                'label'   => __('Choose Image', 'sleek-elementor-addon'),
                'type'    => \Elementor\Controls_Manager::MEDIA,
                'dynamic' => ['active' => true,],
                'default' => ['url' => \Elementor\Utils::get_placeholder_image_src()],
            ]
        );

        $this->add_control(
            'title',
            [
                'label'   => __('Title', 'sleek-elementor-addon'),
                'type'    => \Elementor\Controls_Manager::TEXT,
                'dynamic' => ['active' => true,],
                'default' => __('Sleek Image Box', 'sleek-elementor-addon'),
                'label_block' => true,
            ]
        );

        $this->add_control(
            'description',
            [
                'label'   => __('Description', 'sleek-elementor-addon'),
                'type'    => \Elementor\Controls_Manager::TEXTAREA,
                'dynamic' => ['active' => true,],
                'default' => __('This is a sleek image box widget.', 'sleek-elementor-addon'),
                'label_block' => true,
            ]
        );

        $this->add_control(
            'button_text',
            [
                'label'   => __('Button Text', 'sleek-elementor-addon'),
                'type'    => \Elementor\Controls_Manager::TEXT,
                'default' => __('Learn More', 'sleek-elementor-addon'),
            ]
        );

        $this->add_control(
            'button_link',
            [
                'label'   => __('Button Link', 'sleek-elementor-addon'),
                'type'    => \Elementor\Controls_Manager::URL,
                'dynamic' => ['active' => true,],
                'placeholder' => __('https://your-link.com', 'sleek-elementor-addon'),
            ]
        );

        $this->end_controls_section();

        // Style Section - Box
        $this->start_controls_section(
            'box_style_section',
            [
                'label' => __('Box', 'sleek-elementor-addon'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_control(
            'image_position',
            [
                'label'   => __('Image Position', 'sleek-elementor-addon'),
                'type'    => \Elementor\Controls_Manager::CHOOSE,
                'options' => [
                    'top'    => [
                        'title' => __('Top', 'sleek-elementor-addon'),
                        'icon'  => 'eicon-arrow-up',
                    ],
                    'bottom' => [
                        'title' => __('Bottom', 'sleek-elementor-addon'),
                        'icon'  => 'eicon-arrow-down',
                    ],
                    'left'   => [
                        'title' => __('Left', 'sleek-elementor-addon'),
                        'icon'  => 'eicon-arrow-left',
                    ],
                    'right'  => [
                        'title' => __('Right', 'sleek-elementor-addon'),
                        'icon'  => 'eicon-arrow-right',
                    ],
                ],
                'default' => 'top',
                'toggle'  => true,
            ]
        );

        $this->add_control(
            'box_alignment',
            [
                'label'   => __('Alignment', 'sleek-elementor-addon'),
                'type'    => \Elementor\Controls_Manager::CHOOSE,
                'options' => [
                    'left'   => ['title' => __('Left', 'sleek-elementor-addon'), 'icon' => 'eicon-text-align-left'],
                    'center' => ['title' => __('Center', 'sleek-elementor-addon'), 'icon' => 'eicon-text-align-center'],
                    'right'  => ['title' => __('Right', 'sleek-elementor-addon'), 'icon' => 'eicon-text-align-right'],
                ],
                'default' => 'center',
                'toggle'  => true,
                'selectors' => [
                    '{{WRAPPER}} .sleek-image-box' => 'text-align: {{VALUE}};',
                ],
            ]
        );

        $this->add_control(
            'image_spacing',
            [
                'label' => __('Image Spacing', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'range' => ['px' => ['min' => 0, 'max' => 100]],
                'selectors' => ['{{WRAPPER}} .sleek-image-box img' => 'margin-bottom: {{SIZE}}px;'],
            ]
        );

        $this->add_control(
            'content_spacing',
            [
                'label' => __('Content Spacing', 'sleek-elementor-addon'),
                'type' => \Elementor\Controls_Manager::SLIDER,
                'range' => ['px' => ['min' => 0, 'max' => 100]],
                'selectors' => ['{{WRAPPER}} .sleek-image-box .sleek-button' => 'margin-top: {{SIZE}}px;'],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'section_style_image',
            [
                'label' => __('Image', 'sleek-elementor-addon'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );
    
        $this->add_responsive_control(
            'image_width',
            [
                'label'      => __('Image Width', 'sleek-elementor-addon'),
                'type'       => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['%', 'px', 'vw'],
                'range'      => [
                    '%'  => ['min' => 10, 'max' => 100],
                    'px' => ['min' => 50, 'max' => 800],
                    'vw' => ['min' => 10, 'max' => 100],
                ],
                'selectors'  => [
                    '{{WRAPPER}} .sleek-image-box img' => 'width: {{SIZE}}{{UNIT}};',
                ],
            ]
        );

        $this->add_control(
            'image_border_radius',
            [
                'label'      => __('Image Border Radius', 'sleek-elementor-addon'),
                'type'       => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['px', '%'],
                'range'      => [
                    'px' => ['min' => 0, 'max' => 100],
                    '%'  => ['min' => 0, 'max' => 50],
                ],
                'selectors'  => [
                    '{{WRAPPER}} .sleek-image-box img' => 'border-radius: {{SIZE}}{{UNIT}};',
                ],
            ]
        );        
    
        $this->end_controls_section();

        // Style Section - Typography
        $this->start_controls_section(
            'typography_style_section',
            [
                'label' => __('Typography', 'sleek-elementor-addon'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name'     => 'title_typography',
                'label'    => __('Title Typography', 'sleek-elementor-addon'),
                'selector' => '{{WRAPPER}} .sleek-content h3',
            ]
        );

        $this->add_control(
            'title_color',
            [
                'label'     => __('Title Color', 'sleek-elementor-addon'),
                'type'      => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-content h3' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name'     => 'description_typography',
                'label'    => __('Description Typography', 'sleek-elementor-addon'),
                'selector' => '{{WRAPPER}} .sleek-content p',
            ]
        );

        $this->add_control(
            'description_color',
            [
                'label'     => __('Description Color', 'sleek-elementor-addon'),
                'type'      => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-content p' => 'color: {{VALUE}};',
                ],
            ]
        );

        $this->end_controls_section();

        $this->start_controls_section(
            'button_style_section',
            [
                'label' => __('Button', 'sleek-elementor-addon'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );
        
        // Button Alignment
        $this->add_control(
            'button_alignment',
            [
                'label'   => __('Alignment', 'sleek-elementor-addon'),
                'type'    => \Elementor\Controls_Manager::CHOOSE,
                'options' => [
                    'left'   => ['title' => __('Left', 'sleek-elementor-addon'), 'icon' => 'eicon-text-align-left'],
                    'center' => ['title' => __('Center', 'sleek-elementor-addon'), 'icon' => 'eicon-text-align-center'],
                    'right'  => ['title' => __('Right', 'sleek-elementor-addon'), 'icon' => 'eicon-text-align-right'],
                ],
                'default' => 'center',
                'toggle'  => true,
                'selectors' => [
                    '{{WRAPPER}} .sleek-button-container' => 'text-align: {{VALUE}};',
                ],
            ]
        );

        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name'     => 'button_typography',
                'label'    => __('Button Typography', 'sleek-elementor-addon'),
                // 'selector' => '{{WRAPPER}} .sleek-content p',
            ]
        );
        
        // Button Padding
        $this->add_control(
            'button_padding',
            [
                'label'      => __('Padding', 'sleek-elementor-addon'),
                'type'       => \Elementor\Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors'  => [
                    '{{WRAPPER}} .sleek-button' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );
        
        // Button Border
        $this->add_group_control(
            \Elementor\Group_Control_Border::get_type(),
            [
                'name'     => 'button_border',
                'label'    => __('Border', 'sleek-elementor-addon'),
                'selector' => '{{WRAPPER}} .sleek-button',
            ]
        );
        
        // Button Border Radius
        $this->add_control(
            'button_border_radius',
            [
                'label'      => __('Border Radius', 'sleek-elementor-addon'),
                'type'       => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['px', '%'],
                'selectors'  => [
                    '{{WRAPPER}} .sleek-button' => 'border-radius: {{SIZE}}{{UNIT}};',
                ],
            ]
        );
        
        // Button Text Color
        $this->add_control(
            'button_text_color',
            [
                'label'     => __('Text Color', 'sleek-elementor-addon'),
                'type'      => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-button' => 'color: {{VALUE}};',
                ],
            ]
        );
        
        // Button Background Color
        $this->add_control(
            'button_bg_color',
            [
                'label'     => __('Background Color', 'sleek-elementor-addon'),
                'type'      => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-button' => 'background-color: {{VALUE}};',
                ],
            ]
        );
        
        // Hover Effects
        $this->add_control(
            'button_hover_heading',
            [
                'label' => __('Hover Effects', 'sleek-elementor-addon'),
                'type'  => \Elementor\Controls_Manager::HEADING,
            ]
        );
        
        $this->add_control(
            'button_hover_color',
            [
                'label'     => __('Hover Text Color', 'sleek-elementor-addon'),
                'type'      => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-button:hover' => 'color: {{VALUE}};',
                ],
            ]
        );
        
        $this->add_control(
            'button_hover_bg',
            [
                'label'     => __('Hover Background Color', 'sleek-elementor-addon'),
                'type'      => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-button:hover' => 'background-color: {{VALUE}};',
                ],
            ]
        );
        
        // Button Box Shadow
        $this->add_group_control(
            \Elementor\Group_Control_Box_Shadow::get_type(),
            [
                'name'     => 'button_box_shadow',
                'label'    => __('Box Shadow', 'sleek-elementor-addon'),
                'selector' => '{{WRAPPER}} .sleek-button',
            ]
        );
        
        $this->end_controls_section();

        $this->start_controls_section(
            'section_box_style',
            [
                'label' => esc_html__('Box Style', 'sleek-elementor-addon'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );
        
        $this->add_control(
            'box_background_color',
            [
                'label'     => esc_html__('Background Color', 'sleek-elementor-addon'),
                'type'      => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-image-box-wrapper' => 'background-color: {{VALUE}};',
                ],
            ]
        );
        
        $this->add_responsive_control(
            'box_padding',
            [
                'label'      => esc_html__('Padding', 'sleek-elementor-addon'),
                'type'       => \Elementor\Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors'  => [
                    '{{WRAPPER}} .sleek-image-box-wrapper' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );
        
        $this->add_responsive_control(
            'box_margin',
            [
                'label'      => esc_html__('Margin', 'sleek-elementor-addon'),
                'type'       => \Elementor\Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%', 'em'],
                'selectors'  => [
                    '{{WRAPPER}} .sleek-image-box-wrapper' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );
        
        $this->add_control(
            'box_border_radius',
            [
                'label'      => esc_html__('Border Radius', 'sleek-elementor-addon'),
                'type'       => \Elementor\Controls_Manager::DIMENSIONS,
                'size_units' => ['px', '%'],
                'selectors'  => [
                    '{{WRAPPER}} .sleek-image-box-wrapper' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );
        
        $this->add_group_control(
            \Elementor\Group_Control_Border::get_type(),
            [
                'name'      => 'box_border',
                'label'     => esc_html__('Border', 'sleek-elementor-addon'),
                'selector'  => '{{WRAPPER}} .sleek-image-box-wrapper',
            ]
        );
        
        $this->add_group_control(
            \Elementor\Group_Control_Box_Shadow::get_type(),
            [
                'name'      => 'box_shadow',
                'label'     => esc_html__('Box Shadow', 'sleek-elementor-addon'),
                'selector'  => '{{WRAPPER}} .sleek-image-box-wrapper',
            ]
        );
        
        $this->end_controls_section();
            
    }

    protected function render() {
        $settings = $this->get_settings_for_display();
    
        $image_position = esc_attr($settings['image_position']);
        $alignment = isset($settings['box_alignment']) ? $settings['box_alignment'] : 'center';

        echo '<div class="sleek-image-box-wrapper ' . esc_attr($alignment) . '">';
        
        // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
        $image_html = '<div class="sleek-image-box"><img src="' . esc_url($settings['image']['url']) . '" alt="' . esc_attr($settings['title']) . '"></div>';    
        // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
    
        // Content HTML
        $content_html = '<div class="sleek-content">';
        $content_html .= '<h3>' . esc_html($settings['title']) . '</h3>';
        $content_html .= '<p>' . esc_html($settings['description']) . '</p>';
    
        if (!empty($settings['button_text']) && !empty($settings['button_link']['url'])) {
            $target = !empty($settings['button_link']['is_external']) ? ' target="_blank"' : '';
            $nofollow = !empty($settings['button_link']['nofollow']) ? ' rel="nofollow"' : '';
            
            $content_html .= '<div class="sleek-button-container">';
            $content_html .= '<a href="' . esc_url($settings['button_link']['url']) . '" class="sleek-button" ' . $target . $nofollow . '>';
            $content_html .= esc_html($settings['button_text']);
            $content_html .= '</a>';
            $content_html .= '</div>';
        }
    
        $content_html .= '</div>'; // Close sleek-content div
    
        // Final Output Based on Image Position
        echo '<div class="sleek-image-box ' . esc_attr($alignment) . '">';
        if ($image_position === 'top' || $image_position === 'left') {
            echo wp_kses_post($image_html) . wp_kses_post($content_html);
        } else {
            echo wp_kses_post($content_html) . wp_kses_post($image_html);
        }
        echo '</div>';

        echo '</div>'; // Close sleek-image-box-wrapper
    }
}
