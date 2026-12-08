<?php

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Sleek_Flip_Box extends \Elementor\Widget_Base {

    public function get_name() {
        return 'sleek-flip-box';
    }

    public function get_title() {
        return esc_html__('Sleek Flip Box', 'sleek-elementor-addon');
    }

    public function get_icon() {
        return 'eicon-flip-box';
    }

    public function get_categories() {
        return ['sleek-widgets'];
    }

    protected function register_controls() {

        $this->start_controls_section(
            'section_flip_box_content',
            [
                'label' => esc_html__('Flip Box Content', 'sleek-elementor-addon'),
                'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
            ]
        );
        
        // Icon Type Selector (None, Icon, Image)
        $this->add_control(
            'flip_box_icon_type',
            [
                'label'   => esc_html__('Icon Type', 'sleek-elementor-addon'),
                'type'    => \Elementor\Controls_Manager::CHOOSE,
                'options' => [
                    'none'  => [
                        'title' => esc_html__('None', 'sleek-elementor-addon'),
                        'icon'  => 'fa fa-ban',
                    ],
                    'icon'  => [
                        'title' => esc_html__('Icon', 'sleek-elementor-addon'),
                        'icon'  => 'fa fa-star',
                    ],
                    'image' => [
                        'title' => esc_html__('Image', 'sleek-elementor-addon'),
                        'icon'  => 'fa fa-image',
                    ],
                ],
                'default' => 'none',
                'toggle'  => true,
            ]
        );
        
        // Icon Selection
        $this->add_control(
            'flip_box_icon',
            [
                'label'     => esc_html__('Select Icon', 'sleek-elementor-addon'),
                'type'      => \Elementor\Controls_Manager::ICONS,
                'condition' => [
                    'flip_box_icon_type' => 'icon',
                ],
            ]
        );
        
        // Image Upload
        $this->add_control(
            'flip_box_image',
            [
                'label'     => esc_html__('Upload Image', 'sleek-elementor-addon'),
                'type'      => \Elementor\Controls_Manager::MEDIA,
                'condition' => [
                    'flip_box_icon_type' => 'image',
                ],
            ]
        );
        
        $this->end_controls_section();

        // FRONT SIDE CONTROLS
        $this->start_controls_section('front_side_section', [
            'label' => esc_html__('Front Side', 'sleek-elementor-addon'),
        ]);

        $this->add_control('front_image', [
            'label'   => esc_html__('Image', 'sleek-elementor-addon'),
            'type'    => \Elementor\Controls_Manager::MEDIA,
            'dynamic' => ['active' => true,],
            'default' => ['url' => \Elementor\Utils::get_placeholder_image_src()],
        ]);

        $this->add_control('front_title', [
            'label'   => esc_html__('Title', 'sleek-elementor-addon'),
            'type'    => \Elementor\Controls_Manager::TEXT,
            'dynamic' => ['active' => true,],
            'default' => esc_html__('Front Title', 'sleek-elementor-addon'),
            'label_block' => true,
        ]);

        $this->add_control('front_description', [
            'label'   => esc_html__('Description', 'sleek-elementor-addon'),
            'type'    => \Elementor\Controls_Manager::TEXTAREA,
            'dynamic' => ['active' => true,],
            'default' => esc_html__('This is the front description.', 'sleek-elementor-addon'),
        ]);

        $this->end_controls_section();

        // BACK SIDE CONTROLS
        $this->start_controls_section('back_side_section', [
            'label' => esc_html__('Back Side', 'sleek-elementor-addon'),
        ]);

        $this->add_control('back_title', [
            'label'   => esc_html__('Title', 'sleek-elementor-addon'),
            'type'    => \Elementor\Controls_Manager::TEXT,
            'dynamic' => ['active' => true,],
            'default' => esc_html__('Back Title', 'sleek-elementor-addon'),
            'label_block' => true,
        ]);

        $this->add_control('back_description', [
            'label'   => esc_html__('Description', 'sleek-elementor-addon'),
            'type'    => \Elementor\Controls_Manager::TEXTAREA,
            'dynamic' => ['active' => true,],
            'default' => esc_html__('This is the back description.', 'sleek-elementor-addon'),
        ]);

        $this->add_control('button_text', [
            'label'   => esc_html__('Button Text', 'sleek-elementor-addon'),
            'type'    => \Elementor\Controls_Manager::TEXT,
            'default' => esc_html__('Learn More', 'sleek-elementor-addon'),
            'label_block' => true,
        ]);

        $this->add_control('button_link', [
            'label'       => esc_html__('Button Link', 'sleek-elementor-addon'),
            'type'        => \Elementor\Controls_Manager::URL,
            'dynamic' => ['active' => true,],
            'placeholder' => esc_html__('https://your-link.com', 'sleek-elementor-addon'),
        ]);

        $this->end_controls_section();

        // FLIP SETTINGS
        $this->start_controls_section('flip_settings', [
            'label' => esc_html__('Flip Settings', 'sleek-elementor-addon'),
        ]);

        $this->add_control('flip_effect', [
            'label'   => esc_html__('Flip Direction', 'sleek-elementor-addon'),
            'type'    => \Elementor\Controls_Manager::SELECT,
            'options' => [
                'horizontal' => esc_html__('Horizontal', 'sleek-elementor-addon'),
                'vertical'   => esc_html__('Vertical', 'sleek-elementor-addon'),
            ],
            'default' => 'horizontal',
        ]);

        $this->end_controls_section();

        // style section

        $this->start_controls_section(
            'section_flip_box_icon_style',
            [
                'label' => esc_html__('Icon & Image Style', 'sleek-elementor-addon'),
                'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );
        
        // Icon Color
        $this->add_control(
            'flip_box_icon_color',
            [
                'label'     => esc_html__('Icon Color', 'sleek-elementor-addon'),
                'type'      => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .sleek-flip-icon i' => 'color: {{VALUE}};',
                ],
                'condition' => [
                    'flip_box_icon_type' => 'icon',
                ],
            ]
        );
        
        // Icon Size
        $this->add_control(
            'flip_box_icon_size',
            [
                'label'     => esc_html__('Icon Size', 'sleek-elementor-addon'),
                'type'      => \Elementor\Controls_Manager::SLIDER,
                'size_units'=> ['px', 'em', 'rem'],
                'range'     => [
                    'px'  => ['min' => 10, 'max' => 100, 'step' => 1],
                    'em'  => ['min' => 1, 'max' => 10, 'step' => 0.1],
                    'rem' => ['min' => 1, 'max' => 10, 'step' => 0.1],
                ],
                'selectors' => [
                    '{{WRAPPER}} .sleek-flip-icon i' => 'font-size: {{SIZE}}{{UNIT}};',
                ],
                'condition' => [
                    'flip_box_icon_type' => 'icon',
                ],
            ]
        );
        
        // Image Width
        $this->add_control(
            'flip_box_image_width',
            [
                'label'     => esc_html__('Image Width', 'sleek-elementor-addon'),
                'type'      => \Elementor\Controls_Manager::SLIDER,
                'size_units'=> ['px', '%'],
                'range'     => [
                    'px' => ['min' => 20, 'max' => 300, 'step' => 1],
                    '%'  => ['min' => 10, 'max' => 100, 'step' => 1],
                ],
                'selectors' => [
                    '{{WRAPPER}} .sleek-flip-image img' => 'width: {{SIZE}}{{UNIT}};',
                ],
                'condition' => [
                    'flip_box_icon_type' => 'image',
                ],
            ]
        );
        
        // Image Border Radius
        $this->add_control(
            'flip_box_image_border_radius',
            [
                'label'      => esc_html__('Image Border Radius', 'sleek-elementor-addon'),
                'type'       => \Elementor\Controls_Manager::SLIDER,
                'size_units' => ['px', '%'],
                'range'      => [
                    'px' => ['min' => 0, 'max' => 100, 'step' => 1],
                    '%'  => ['min' => 0, 'max' => 50, 'step' => 1],
                ],
                'selectors'  => [
                    '{{WRAPPER}} .sleek-flip-image img' => 'border-radius: {{SIZE}}{{UNIT}};',
                ],
                'condition' => [
                    'flip_box_icon_type' => 'image',
                ],
            ]
        );
        
        $this->end_controls_section();
        

        // FRONT SIDE STYLE
        $this->start_controls_section('front_style_section', [
            'label' => esc_html__('Front Side Style', 'sleek-elementor-addon'),
            'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('front_bg_color', [
            'label'     => esc_html__('Background Color', 'sleek-elementor-addon'),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .sleek-flip-front' => 'background-color: {{VALUE}};',
            ],
        ]);

        $this->add_control('front_text_color', [
            'label'     => esc_html__('Text Color', 'sleek-elementor-addon'),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .sleek-flip-front h3, {{WRAPPER}} .sleek-flip-front p' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_responsive_control('front_padding', [
            'label'      => esc_html__('Padding', 'sleek-elementor-addon'),
            'type'       => \Elementor\Controls_Manager::DIMENSIONS,
            'size_units' => ['px', '%', 'em'],
            'selectors'  => [
                '{{WRAPPER}} .sleek-flip-front' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('box_border_radius', [
            'label'      => esc_html__('Border Radius', 'sleek-elementor-addon'),
            'type'       => \Elementor\Controls_Manager::DIMENSIONS,
            'selectors'  => [
                '{{WRAPPER}} .sleek-flip-box' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}}; overflow: hidden;',
                '{{WRAPPER}} .sleek-flip-front' => 'border-radius: inherit;',
                '{{WRAPPER}} .sleek-flip-back' => 'border-radius: inherit;',
            ],
        ]);
        

        $this->end_controls_section();

        // BACK SIDE STYLE
        $this->start_controls_section('back_style_section', [
            'label' => esc_html__('Back Side Style', 'sleek-elementor-addon'),
            'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('back_bg_color', [
            'label'     => esc_html__('Background Color', 'sleek-elementor-addon'),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .sleek-flip-back' => 'background-color: {{VALUE}};',
            ],
        ]);

        $this->add_control('back_text_color', [
            'label'     => esc_html__('Text Color', 'sleek-elementor-addon'),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .sleek-flip-back h3, {{WRAPPER}} .sleek-flip-back p' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_responsive_control('back_padding', [
            'label'      => esc_html__('Padding', 'sleek-elementor-addon'),
            'type'       => \Elementor\Controls_Manager::DIMENSIONS,
            'selectors'  => [
                '{{WRAPPER}} .sleek-flip-back' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('back_border_radius', [
            'label'      => esc_html__('Border Radius', 'sleek-elementor-addon'),
            'type'       => \Elementor\Controls_Manager::DIMENSIONS,
            'selectors'  => [
                '{{WRAPPER}} .sleek-flip-box' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->end_controls_section();

        // BUTTON STYLE
        $this->start_controls_section('button_style_section', [
            'label' => esc_html__('Button Style', 'sleek-elementor-addon'),
            'tab'   => \Elementor\Controls_Manager::TAB_STYLE,
        ]);

        $this->add_control('button_bg_color', [
            'label'     => esc_html__('Background Color', 'sleek-elementor-addon'),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .sleek-flip-button' => 'background-color: {{VALUE}};',
            ],
        ]);

        $this->add_control('button_text_color', [
            'label'     => esc_html__('Text Color', 'sleek-elementor-addon'),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .sleek-flip-button' => 'color: {{VALUE}};',
            ],
        ]);

        $this->add_responsive_control('button_padding', [
            'label'      => esc_html__('Padding', 'sleek-elementor-addon'),
            'type'       => \Elementor\Controls_Manager::DIMENSIONS,
            'selectors'  => [
                '{{WRAPPER}} .sleek-flip-button' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_responsive_control('button_border_radius', [
            'label'      => esc_html__('Border Radius', 'sleek-elementor-addon'),
            'type'       => \Elementor\Controls_Manager::DIMENSIONS,
            'selectors'  => [
                '{{WRAPPER}} .sleek-flip-button' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
            ],
        ]);

        $this->add_control('button_hover_bg_color', [
            'label'     => esc_html__('Hover Background Color', 'sleek-elementor-addon'),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .sleek-flip-button:hover' => 'background-color: {{VALUE}};',
            ],
        ]);

        $this->add_control('button_hover_text_color', [
            'label'     => esc_html__('Hover Text Color', 'sleek-elementor-addon'),
            'type'      => \Elementor\Controls_Manager::COLOR,
            'selectors' => [
                '{{WRAPPER}} .sleek-flip-button:hover' => 'color: {{VALUE}};',
            ],
        ]);

        $this->end_controls_section();

    }

    protected function render() {
        $settings = $this->get_settings_for_display();

        $flip_effect = !empty($settings['flip_effect']) ? esc_attr($settings['flip_effect']) : '';

        $front_image = !empty($settings['front_image']['url']) ? esc_url($settings['front_image']['url']) : '';
        $front_title = !empty($settings['front_title']) ? esc_html($settings['front_title']) : '';
        $front_description = !empty($settings['front_description']) ? esc_html($settings['front_description']) : '';

        $back_title = !empty($settings['back_title']) ? esc_html($settings['back_title']) : '';
        $back_description = !empty($settings['back_description']) ? esc_html($settings['back_description']) : '';
        $button_text = !empty($settings['button_text']) ? esc_html($settings['button_text']) : '';
        $button_link = !empty($settings['button_link']['url']) ? esc_url($settings['button_link']['url']) : '#';

        // Determine Icon or Image
        $icon_type = !empty($settings['flip_box_icon_type']) ? $settings['flip_box_icon_type'] : '';
        $icon_html = '';

        if ($icon_type === 'icon' && !empty($settings['flip_box_icon']['value'])) {
            $icon_html = '<div class="sleek-flip-icon"><i class="' . esc_attr($settings['flip_box_icon']['value']) . '"></i></div>';
        } elseif ($icon_type === 'image' && !empty($settings['flip_box_image']['url'])) {
            $icon_html = '<div class="sleek-flip-image"><img src="' . esc_url($settings['flip_box_image']['url']) . '" alt="Flip Box Image"></div>';// phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
            // phpcs:enable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
        }

        ?>
        <div class="sleek-flip-box sleek-flip-box-container <?php echo esc_attr($flip_effect); ?>">
            <div class="sleek-flip-inner">
                <div class="sleek-flip-front" style="background-image: url('<?php echo esc_url($front_image); ?>');">
                    <div class="sleek-flip-content">
                        <?php echo wp_kses_post($icon_html); ?> <!-- Add icon or image here -->
                        <h3><?php echo esc_html($front_title); ?></h3>
                        <p><?php echo esc_html($front_description); ?></p>
                    </div>
                </div>
                <div class="sleek-flip-back">
                    <div class="sleek-flip-content">
                        <?php echo wp_kses_post($icon_html); ?> <!-- Add icon or image here -->
                        <h3><?php echo esc_html($back_title); ?></h3>
                        <p><?php echo esc_html($back_description); ?></p>
                        <a href="<?php echo esc_url($button_link); ?>" class="sleek-flip-button"><?php echo esc_html($button_text); ?></a>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}
