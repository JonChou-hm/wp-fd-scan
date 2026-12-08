<?php

/**
 * Trip Button class.
 *
 * @category   Class
 * @package    WTWidgetsElementor
 * @author     WP Travel
 * @license    https://opensource.org/licenses/GPL-2.0 GPL-2.0-only
 * @since      1.0.0
 * php version 7.4
 */

namespace WTWE\Widgets\Single_Page_Trip_Button;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;

// Security Note: Blocks direct access to the plugin PHP files.
defined('ABSPATH') || exit;

if (!class_exists('WTWE_Trip_Button')) {
    class WTWE_Trip_Button extends Widget_Base
    { 
        /**
         * Retrieve the widget name.
         *
         * @since 1.0.0
         * @access public
         * @return string Widget name
         */
        public function get_name() {
            return 'wp-travel-trip-button';
        }

        /**
         * Retrieve the widget icon.
         *
         * @since 1.0.0
         * @access public
         * @return string Widget icon
         */
        public function get_icon() {
            return 'eicon-editor-link';
        }
        
        /**
         * Retrieve the widget title.
         *
         * @since 1.0.0
         * @access public
         * @return string Widget title
         */
        public function get_title() {
            return esc_html__('Trip Button', 'wt-widgets-elementor');
        }

        /**
         * Retrieve the list of categories the widget belongs to.
         *
         * @since 1.0.0
         * @access public
         * @return array Widget categories.
         */
        public function get_categories() {
            return ['wp-travel-single'];
        }

        /**
         * Register the widget controls.
         *
         * Adds different input fields to allow the user to change and customize the widget settings.
         *
         * @since 1.0.0
         * @access protected
         */
        protected function _register_controls() {
            $this->start_controls_section(
                'content_section',
                [
                    'label' => __( 'Trip Button Settings', 'wt-widgets-elementor' ),
                    'tab'   => Controls_Manager::TAB_CONTENT,
                ]
            );

            $this->add_control(
                'button_input',
                [
                    'label'   => __( 'Button Text', 'wt-widgets-elementor' ),
                    'type'    => Controls_Manager::TEXT,
                    'default' => __( 'Explore', 'wt-widgets-elementor' ),
                ]
            );
            $this->end_controls_section();
           
            $this->start_controls_section(
                'style_section',
                [
                    'label' => __( 'Trip Button Settings', 'wt-widgets-elementor' ),
                    'tab'   => \Elementor\Controls_Manager::TAB_STYLE, // Correct tab value for "Style"
                ]
            );
            // Text Color
            $this->add_control(
                'text_color',
                [
                    'label' => esc_html__( 'Text Color', 'wt-widgets-elementor' ),
                    'type' => Controls_Manager::COLOR,
                    'default' => '#000000',
                    'selectors' => [
                        '{{WRAPPER}} .wp-travel-widget-trip-button button' => 'color: {{VALUE}};',
                    ],
                ]
            );
               
            if (is_plugin_active('wp-travel-pro/wp-travel-pro.php')) {

            $this->add_group_control(
				\Elementor\Group_Control_Typography::get_type(),
				array(
					'name'     => 'btn_text_typography',
					'selector' => '{{WRAPPER}} .wp-travel-widget-trip-button button',
				)
			);

            
            // Background Color
            $this->add_control(
                'background_color',
                [
                    'label' => esc_html__( 'Background Color', 'wt-widgets-elementor' ),
                    'type' => Controls_Manager::COLOR,
                    'default' => '#fff',
                    'selectors' => [
                        '{{WRAPPER}} .wp-travel-widget-trip-button button' => 'background-color: {{VALUE}};',
                    ],
                ]
            );
            
            // Border Color
            $this->add_control(
                'border_color',
                [
                    'label' => esc_html__( 'Border Color', 'wt-widgets-elementor' ),
                    'type' => Controls_Manager::COLOR,
                    'default' => '',
                    'selectors' => [
                        '{{WRAPPER}} .wp-travel-widget-trip-button button' => 'border-color: {{VALUE}};',
                    ],
                ]
            );
            
            // Border Style
            $this->add_control(
                'border_style',
                [
                    'label' => esc_html__( 'Border Style', 'wt-widgets-elementor' ),
                    'type' => Controls_Manager::SELECT,
                    'options' => [
                        'solid' => esc_html__( 'Solid', 'wt-widgets-elementor' ),
                        'dashed' => esc_html__( 'Dashed', 'wt-widgets-elementor' ),
                        'dotted' => esc_html__( 'Dotted', 'wt-widgets-elementor' ),
                        'double' => esc_html__( 'Double', 'wt-widgets-elementor' ),
                        'none' => esc_html__( 'None', 'wt-widgets-elementor' ),
                    ],
                    'default' => 'solid',
                    'selectors' => [
                        '{{WRAPPER}} .wp-travel-widget-trip-button button' => 'border-style: {{VALUE}};',
                    ],
                ]
            );
            }
        
            // Border Size
            $this->add_responsive_control(
                'border_size',
                [
                    'label' => esc_html__( 'Border Size', 'wt-widgets-elementor' ),
                    'type' => Controls_Manager::SLIDER,
                    'size_units' => ['px', '%', 'rem', 'vw'],
                    'range' => [
                        'px' => ['min' => 1, 'max' => 100, 'step' => 1],
                        'rem' => ['min' => 1, 'max' => 10, 'step' => 1],
                        'vw' => ['min' => 1, 'max' => 20, 'step' => 1],
                    ],
                    'default' => [
                        'unit' => 'px',
                        'size' => 1,
                    ],
                    'selectors' => [
                        '{{WRAPPER}} .wp-travel-widget-trip-button button' => 'border-width: {{SIZE}}{{UNIT}};',
                    ],
                ]
            );
            
            // Border Radius
            $this->add_responsive_control(
                'border_radius',
                [
                    'label' => esc_html__( 'Border Radius', 'wt-widgets-elementor' ),
                    'type' => Controls_Manager::SLIDER,
                    'size_units' => ['px', '%', 'rem', 'vw'],
                    'range' => [
                        'px' => ['min' => 0, 'max' => 500, 'step' => 1],
                        '%' => ['min' => 0, 'max' => 100, 'step' => 1],
                        'rem' => ['min' => 0, 'max' => 10, 'step' => 0.1],
                        'vw' => ['min' => 0, 'max' => 20, 'step' => 0.1],
                    ],
                    'default' => [
                        'unit' => 'px',
                        'size' => 100,
                    ],
                    'selectors' => [
                        '{{WRAPPER}} .wp-travel-widget-trip-button button' => 'border-radius: {{SIZE}}{{UNIT}};',
                    ],
                ]
            );
            
            // Padding Horizontal Size
            $this->add_responsive_control(
                'padding_horizontal_size',
                [
                    'label' => esc_html__( 'Padding Horizontal', 'wt-widgets-elementor' ),
                    'type' => Controls_Manager::SLIDER,
                    'size_units' => ['px', '%', 'rem', 'vw'],
                    'range' => [
                        'px' => ['min' => 1, 'max' => 100, 'step' => 1],
                        'rem' => ['min' => 1, 'max' => 10, 'step' => 1],
                        'vw' => ['min' => 1, 'max' => 20, 'step' => 1],
                    ],
                    'default' => [
                        'unit' => 'px',
                        'size' => 10,
                    ],
                    'selectors' => [
                        '{{WRAPPER}} .wp-travel-widget-trip-button button' => 'padding-left: {{SIZE}}{{UNIT}}; padding-right: {{SIZE}}{{UNIT}};',
                    ],
                ]
            );
            
            // Padding Vertical Size
            $this->add_responsive_control(
                'padding_vertical_size',
                [
                    'label' => esc_html__( 'Padding Vertical', 'wt-widgets-elementor' ),
                    'type' => Controls_Manager::SLIDER,
                    'size_units' => ['px', '%', 'rem', 'vw'],
                    'range' => [
                        'px' => ['min' => 1, 'max' => 100, 'step' => 1],
                        'rem' => ['min' => 1, 'max' => 10, 'step' => 1],
                        'vw' => ['min' => 1, 'max' => 20, 'step' => 1],
                    ],
                    'default' => [
                        'unit' => 'px',
                        'size' => 5,
                    ],
                    'selectors' => [
                        '{{WRAPPER}} .wp-travel-widget-trip-button button' => 'padding-top: {{SIZE}}{{UNIT}}; padding-bottom: {{SIZE}}{{UNIT}};',
                    ],
                ]
            );
            
            $this->end_controls_section();
            
        }

        /**
         * Render the widget output on the frontend.
         *
         * Written in PHP and used to generate the final HTML.
         *
         * @since 1.0.0
         * @access protected
         */
        protected function render() {
            $settings = $this->get_settings_for_display();
            $current_permalink = esc_url( get_the_permalink( get_the_ID() ) );
            ?>
            <div class="wp-travel-widget-trip-button">
            <button 
                onclick="window.location.href='<?php echo $current_permalink; ?>';" 
                <?php if (!is_plugin_active('wp-travel-pro/wp-travel-pro.php')) { ?> 
                    style="background-color:#fff;" 
                <?php } ?>>
                    <?php echo esc_html($settings['button_input']); ?>
                </button>
            </div>
            <?php
        }

        /**
         * Render the widget output on the editor.
         *
         * Written in JS and used to generate the final HTML.
         *
         * @since 1.0.0
         * @access protected
         */
        protected function _content_template() {
            ?>
            <#
            var buttonInput = settings.button_input;
            #>
            <div class="wp-travel-widget-trip-button">
                <button>
                    {{{ buttonInput }}}
                </button>
            </div>
            <?php
        }      
    }
}
