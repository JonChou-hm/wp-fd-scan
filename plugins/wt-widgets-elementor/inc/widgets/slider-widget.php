<?php

namespace WTWE\Widgets\Single_Page_Trip_Slider;

use Elementor\Widget_Base;
use Elementor\Controls_Manager;

use Elementor\Repeater;
use Elementor\Frontend;

use \Elementor\Group_Control_Typography;
use \Elementor\Group_Control_Background;
use \Elementor\Group_Control_Box_Shadow;
use \Elementor\Group_Control_Text_Shadow;
use \Elementor\Group_Control_Border;
use WTWE\Helper\WTWE_Helper;

// Security Note: Blocks direct access to the plugin PHP files.
defined('ABSPATH') || exit;

if (!class_exists('WTWE_Slider')) {
    class WTWE_Slider extends Widget_Base
    {

        /**
         * Class constructor.
         *
         * @param array $data Widget data.
         * @param array $args Widget arguments.
         */
        public function __construct($data = array(), $args = null)
        {
            parent::__construct($data, $args);

            // Enqueue assets
            add_action('elementor/frontend/before_enqueue_scripts', array($this, 'enqueue_elementor_assets'));
            add_action('elementor/frontend/after_register_scripts', array($this, 'enqueue_elementor_assets'));
            add_action('elementor/editor/after_enqueue_styles', array($this, 'enqueue_elementor_assets'));
            add_action('elementor/frontend/after_enqueue_styles', array($this, 'enqueue_elementor_assets')); 
        }

        /**
         * Enqueue assets for Elementor editor and frontend
         */
        public function enqueue_elementor_assets()
        {
            $min = defined('WP_DEBUG') && WP_DEBUG ? '' : '.min';
            wp_enqueue_style( 'wtwe-splide-style', plugins_url('assets/splide/css/splide' . $min . '.css', WTWE_PLUGIN_FILE), [], WTWE_VERSION);
            wp_enqueue_script( 'wtwe-splide-script', plugins_url('assets/splide/js/splide' . $min . '.js', WTWE_PLUGIN_FILE), ['jquery'], WTWE_VERSION, true);
            wp_enqueue_script( 
                'wtwe-slider-splide-script', 
                plugins_url('assets/js/wptravel-slider' . $min . '.js', WTWE_PLUGIN_FILE), 
                ['jquery', 'splide-script', 'elementor-frontend'], 
                WTWE_VERSION, 
                true 
            );
        }
        
        /**
         * Retrieve the widget name.
         *
         * @since 1.0.0
         *
         * @access public
         *
         * @return string Widget name
         */
        public function get_name()
        {
            return 'wp-travel-slider';
        }

        /**
         * Retrieve the widget icon.
         *
         * @since 1.0.0
         *
         * @access public
         *
         * @return string Widget icon
         */
        public function get_icon()
        {
            return 'eicon-ehp-cta';
        }

        /**
         * Retrieve the widget title.
         *
         * @since 1.0.0
         *
         * @access public
         *
         * @return string Widget title
         */
        public function get_title()
        {
            return esc_html__('WP Travel Slider', 'wt-widgets-elementor');
        }

        /**
         * Retrieve the list of categories the widget belongs to.
         *
         * @since 1.0.0
         *
         * @access public
         *
         * @return array Widget categories.
         */
        public function get_categories()
        {
            return array('wp-travel');
        }

        /**
         * Register the widget controls.
         *
         * Adds different input fields to allow the user to change and bookize the widget settings.
         *
         * @since 1.0.0
         *
         * @access protected
         */
        protected function _register_controls()
        {
            $this->start_controls_section(
                'content_section',
                    [
                        'label' => __('Content Settings', 'wt-widgets-elementor'),
                        'tab' => Controls_Manager::TAB_CONTENT,
                    ]       
            );
            $repeater = new Repeater();

            //Enable/Disable to choose template option
            $repeater->add_control(
                'save_templates',
                    [
                        'label' => esc_html__('Render Template', 'wt-widgets-elementor'),
                        'type' => Controls_Manager::SWITCHER,
                        'default' => 'no',
                    ]
            );

            //Choose template option
            $repeater->add_control(
                'template',
                [
                    'label' => esc_html__('Select Template', 'wt-widgets-elementor'),
                    'type' => Controls_Manager::SELECT,
                    'options' => WTWE_Helper::wtwe_get_page_templates(),
                    'condition' => [
                        'save_templates' => 'yes',
                    ],
                    'description' => esc_html__('*Update the main template directly for the changes.', 'wt-widgets-elementor'),
                ]
            );

            // Title tag control
            $repeater->add_control(
                'title_tag',
                [
                    'label' => esc_html__('Select Tag', 'wt-widgets-elementor'),
                    'type' => Controls_Manager::SELECT,
                    'options' => [
                        'h1' => 'H1',
                        'h2' => 'H2',
                        'h3' => 'H3',
                        'h4' => 'H4',
                        'h5' => 'H5',
                        'h6' => 'H6',
                    ],
                    'default' => 'h2',
                    'condition' => [
                    'save_templates!' => 'yes',
                    ],
                ]
            );

            // Title Alignment
            $repeater->add_responsive_control(
                'title_alignment',
                [
                    'label' => esc_html__('Title Alignment', 'wt-widgets-elementor'),
                    'type' => Controls_Manager::CHOOSE,
                    'options' => [
                        'left' => [
                            'title' => esc_html__('Left', 'wt-widgets-elementor'),
                            'icon' => 'eicon-text-align-left',
                        ],
                        'center' => [
                            'title' => esc_html__('Center', 'wt-widgets-elementor'),
                            'icon' => 'eicon-text-align-center',
                        ],
                        'right' => [
                            'title' => esc_html__('Right', 'wt-widgets-elementor'),
                            'icon' => 'eicon-text-align-right',
                        ],
                    ],
                    'default' => 'left',
                    'toggle' => true,
                    'condition' => [
                        'save_templates!' => 'yes',
                    ],
                ]
            );

            // Text Color
            $repeater->add_control(
                'title_color',
                [
                    'label' => esc_html__( 'Title Color', 'wt-widgets-elementor' ),
                    'type' => Controls_Manager::COLOR,
                    'default' => '#000000',
                    'toggle' => true,
                    'condition' => [
                        'save_templates!' => 'yes',
                    ],
                ]
            );
            
            // Subtitle control
            $repeater->add_control(
                'title',
                [
                    'label' => esc_html__('Title', 'wt-widgets-elementor'),
                    'label_block' => true,
                    'type' => Controls_Manager::TEXT,
                    'placeholder' => esc_html__('Enter title', 'wt-widgets-elementor'),
                    'default' => '#Slider Title',
                    'condition' => [
                        'save_templates!' => 'yes',
                    ],
                    'dynamic' => [
                        'active' => true,
                    ],
                ]
            );

            // Description control
            $repeater->add_control(
                'desc',
                [
                    'label' => esc_html__('Description', 'wt-widgets-elementor'),
                    'label_block' => true,
                    'type' => Controls_Manager::WYSIWYG,
                    'default' => 'Lorem ipsum dolor sit amet when an unknown printer took a galley of type and scrambled it ...',
                    'condition' => [
                        'save_templates!' => 'yes',
                    ],
                    'dynamic' => [
                        'active' => true,
                    ],
                ]
            );

            //default
            $this->add_control(
                'slides',
                [
                    'type' => Controls_Manager::REPEATER,
                    'fields' => $repeater->get_controls(),
                    'default' => [
                        ['title' => '#Slider1', 'desc' => 'Lorem ir sit amet when an unknown printer took a galley of type and scrambled it ...'],
                        ['title' => '#Slider2', 'desc' => 'Lorem ipsum dolor sit amet when an unknown printer took a galley of type and scrambled it ....'],
                        ['title' => '#Slider3', 'desc' => 'Lorem ipsumdolor sit aook a galley of type and scrambled it ......'],
                    ],
                    'title_field' => '{{{ title }}}',
                ]
            );

            $this->end_controls_section();

            $this->start_controls_section(
                'slider_section',
                    [
                        'label' => __('Slider Settings', 'wt-widgets-elementor'),
                        'tab' => Controls_Manager::TAB_CONTENT,
                        
                    ]       
            );

            // Choose Orientation
            $this->add_control(
                'orientation',
                [
                    'label' => esc_html__('Select Slide Orientation', 'wt-widgets-elementor'),
                    'type' => Controls_Manager::SELECT,
                    'options' => [
                        'vertical' => esc_html__('Vertical', 'wt-widgets-elementor'),
                        'horizontal' => esc_html__('Horizontal', 'wt-widgets-elementor')
                    ],
                    'default' =>'horizontal'
                ]
            );

            //note**
            $this->add_control(
                'content_section_description',
                [
                    'type' => Controls_Manager::RAW_HTML,
                    'raw' => esc_html__('**Adjust the height to match the tallest content or template inside it.', 'wt-widgets-elementor'),
                    'content_classes' => 'elementor-descriptor',
                    'condition' => [
                        'orientation' => 'vertical',
                    ]
                ]
            );

            //note**
            $this->add_control(
                'content_section_desc',
                [
                    'type' => Controls_Manager::RAW_HTML,
                    'raw' => esc_html__('**The height of the slider is determined by the tallest content or template inside it.', 'wt-widgets-elementor'),
                    'content_classes' => 'elementor-descriptor',
                    'condition' => [
                        'orientation' => 'horizontal',
                    ]
                ]
            );

            //Slider Height
            $this->add_responsive_control(
                'slider_height',
                [
                    'label' => esc_html__( 'Slider Height', 'wt-widgets-elementor' ),
                    'type' => Controls_Manager::SLIDER,
                    'size_units' => ['px', 'rem'],
                    'range' => [
                        'px' => [
                            'min' => 200,
                            'max' => 1000,
                            'step' => 1,
                        ],
                        'rem' => [
                            'min' => 10,
                            'max' => 500,
                            'step' => 1,
                        ],
                    ],
                    'default' => [
                        'unit' => 'px',
                        'size' => 500,
                    ],
                    'condition' => [
                        'orientation' => 'vertical',
                    ]
                ]
            );

            //slider gap
            $this->add_responsive_control(
                'slider_gap',
                [
                    'label' => esc_html__( 'Slider gap', 'wt-widgets-elementor' ),
                    'type' => Controls_Manager::SLIDER,
                    'size_units' => ['px'],
                    'range' => [
                        'px' => [
                            'min' => 5,
                            'max' => 200,
                            'step' => 1,
                        ],
                    ],
                    'default' => [
                        'unit' => 'px',
                        'size' => 30,
                    ],
                    'condition' => [
                        'orientation' => 'horizontal',
                    ]
                ]
            );

            //Slide Per Page
            $this->add_control(
                'slider_per_Page',
                [
                    'label' => esc_html__( 'Slider Per Page', 'wt-widgets-elementor' ),
                    'type' => Controls_Manager::NUMBER,
                    'description' => esc_html__('*Add number between 1 to 6.', 'wt-widgets-elementor'),
                    'min' => 1,
                    'max' => 6,
                    'step' => 1,
                    'default' => 1,
                ]
            );

            //auto play
            $this->add_control(
                'auto_play',
                    [
                        'label' => esc_html__('Auto Play', 'wt-widgets-elementor'),
                        'type' => Controls_Manager::SWITCHER,
                        'default' => 'yes',
                    ]
            );
            
            //Slider Arrow
            $this->add_control(
                'show_arrow',
                    [
                        'label' => esc_html__('Show Arrow', 'wt-widgets-elementor'),
                        'type' => Controls_Manager::SWITCHER,
                        'default' => 'yes',
                    ]
            );

            //Slider Pagination
            $this->add_control(
                'show_pagination',
                    [
                        'label' => esc_html__('Show Pagination', 'wt-widgets-elementor'),
                        'type' => Controls_Manager::SWITCHER,
                        'default' => 'yes',
                    ]
            );

            //pause on hover
            $this->add_control(
                'pause_on_hover',
                    [
                        'label' => esc_html__('Pause On Hover', 'wt-widgets-elementor'),
                        'type' => Controls_Manager::SWITCHER,
                        'default' => 'yes',
                    ]
            );

            //Slide Speed
            $this->add_control(
                'slider_speed',
                [
                    'label' => esc_html__( 'Slider Speed', 'wt-widgets-elementor' ),
                    'type' => Controls_Manager::NUMBER,
                    'description' => esc_html__('*Add number between 1 to 25 (in s).', 'wt-widgets-elementor'),
                    'min' => 1,
                    'max' => 25,
                    'step' => 1,
                    'default' => 1,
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
         *
         * @access protected
         */
        protected function render()
        {
            $settings = $this->get_settings_for_display();
            $per_page = isset($settings['slider_per_Page']) ? $settings['slider_per_Page'] : null;
            $auto_play = isset($settings['auto_play']) && $settings['auto_play'] === 'yes' ? true : false;
            $show_arrow = isset($settings['show_arrow']) && $settings['show_arrow'] === 'yes' ? true : false;
            $pause_on_hover = isset($settings['pause_on_hover']) && $settings['pause_on_hover'] === 'yes' ? true : false;
            $show_pagination = isset($settings['show_pagination']) && $settings['show_pagination'] === 'yes' ? true : false;
            $slider_speed = isset($settings['slider_speed']) ? $settings['slider_speed'] : '1000';
            $orientation = isset($settings['orientation']) ? $settings['orientation'] : 'horizontal';
            $slider_height = isset($settings['slider_height']) ? $settings['slider_height']['size'] . $settings['slider_height']['unit'] : '500px';
            $slider_gap = isset($settings['slider_gap']) ? $settings['slider_gap']['size'] . $settings['slider_gap']['unit'] : '20px';

            if (empty($settings['slides'])) {
                return;
            }

            ?>
            <div class="wp-travel-widget-slider-wrapper">
                <div 
                    class="splide wp-travel-widget-slider" 
                    data-per-page="<?php echo esc_attr($per_page); ?>"
                    data-auto-play="<?php echo esc_attr($auto_play ? 'true' : 'false'); ?>"
                    data-show-arrow="<?php echo esc_attr($show_arrow ? 'true' : 'false'); ?>"
                    data-show-pagination="<?php echo esc_attr($show_pagination ? 'true' : 'false'); ?>"
                    data-hover="<?php echo esc_attr($pause_on_hover ? 'true' : 'false'); ?>"
                    data-speed="<?php echo esc_attr($slider_speed); ?>"
                    data-orientation="<?php echo esc_attr($orientation); ?>"  
                    data-slider-height="<?php echo esc_attr($slider_height); ?>"  
                    data-slider-gap="<?php echo esc_attr($slider_gap); ?>"
                >
                    <div class="splide__track" style="visibility:visible">
                        <ul class="splide__list">
                            <?php
                            foreach ($settings['slides'] as $slide) {
                                ?>
                                <li class="splide__slide">
                                    <?php
                                    if (!empty($slide['save_templates']) && 'yes' === $slide['save_templates'] && !empty($slide['template'])) {
                                        $frontend = new Frontend();
                                        echo WTWE_Helper::wtwe_get_templates_data($slide['template'], $frontend);
                                    } else {
                                            if (!empty($slide['title'])) {
                                                $title_tag = !empty($slide['title_tag']) ? $slide['title_tag'] : 'h2';
                                                $alignment = !empty($slide['title_alignment']) ? $slide['title_alignment'] : 'left';
                                                $color = !empty($slide['title_color']) ? $slide['title_color'] : '#000000';
                                                $style = 'style="text-align: ' . esc_attr($alignment) . '; color: ' . esc_attr($color) . ';"';
                                                echo "<{$title_tag} class='slide-title' {$style}>" . wp_kses_post($slide['title']) . "</{$title_tag}>";
                                            }
                                            if (!empty($slide['desc'])) {
                                                echo "<p class='slide-description'>" . wp_kses_post($slide['desc']) . "</p>";
                                            }
                                        }
                                    ?>
                                </li>
                            <?php }
                        ?>
                        </ul>
                    </div>
                </div>
            </div>
            <?php
        }
    }
}


