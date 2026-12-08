<?php

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Sleek_Elementor_Addon {
    public function __construct() {
        add_action('elementor/init', [$this, 'register_widget_category']);
        add_action('elementor/widgets/register', [$this, 'register_widgets']);
    }

    // Register custom category "Sleek Widgets"
    public function register_widget_category() {
        \Elementor\Plugin::$instance->elements_manager->add_category(
            'sleek-widgets',
            [
                'title' => __('Sleek Widgets', 'sleek-elementor-addon'),
                'icon'  => 'fa fa-plug',
            ],
            1
        );
    }

    public function register_widgets() {
        $enabled_widgets = get_option('sleek_ea_enabled_widgets', []);
    
        if (!empty($enabled_widgets['sleek_gradient_heading'])) {
            require_once SLEEK_EA_PLUGIN_DIR . 'includes/widgets/class-sleek-gradient-heading-widget.php';
            \Elementor\Plugin::instance()->widgets_manager->register_widget_type(new Sleek_EA_Sleek_Gradient_Heading());
        }
    
        if (!empty($enabled_widgets['sleek_gradient_button'])) {
            require_once SLEEK_EA_PLUGIN_DIR . 'includes/widgets/class-sleek-ea-sleek-gradient-button.php';
            \Elementor\Plugin::instance()->widgets_manager->register_widget_type(new Sleek_EA_Sleek_Gradient_Button());
        }
    
        if (!empty($enabled_widgets['sleek_icon_box'])) {
            require_once SLEEK_EA_PLUGIN_DIR . 'includes/widgets/class-sleek-ea-sleek-icon-box.php';
            \Elementor\Plugin::instance()->widgets_manager->register_widget_type(new Sleek_EA_Sleek_Icon_Box());
        }
    
        if (!empty($enabled_widgets['sleek_image_box'])) {
            require_once SLEEK_EA_PLUGIN_DIR . 'includes/widgets/class-sleek-image-box.php';
            \Elementor\Plugin::instance()->widgets_manager->register_widget_type(new Sleek_Image_Box_Widget());
        }
    
        if (!empty($enabled_widgets['sleek_flip_box'])) {
            require_once SLEEK_EA_PLUGIN_DIR . 'includes/widgets/class-sleek-flip-box.php';
            \Elementor\Plugin::instance()->widgets_manager->register_widget_type(new Sleek_Flip_Box());
        }
    }
    
}

new Sleek_Elementor_Addon();
