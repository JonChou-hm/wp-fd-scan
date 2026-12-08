<?php

if (!defined('ABSPATH')) exit;

// Critical: Don't load if Elementor isn't available
if (!did_action('elementor/loaded')) {
    return null;
}

// require_once ABSPATH . 'wp-load.php'; // Ensure WordPress is loaded

// Double check class exists
if (!class_exists('\Elementor\Widget_Base')) {
    return null;
}

class DPC_Elementor_Breadcrumbs_Widget extends \Elementor\Widget_Base {
    
    protected $breadcrumbs_module;

    public function __construct($data = [], $args = null) {
        parent::__construct($data, $args);
        
        // Try to get module from global DPC instance if available
        if (isset($GLOBALS['plugin_dpc']) && is_object($GLOBALS['plugin_dpc'])) {
            $this->breadcrumbs_module = $GLOBALS['plugin_dpc']->getModuleInstance('basic_breadcrumbs');
        }
    }
    
    // Optional setter for dependency injection    
    public function set_breadcrumbs_module($module) {
        if (is_object($module) && method_exists($module, 'the_breadcrumb')) {
            $this->breadcrumbs_module = $module;
            return true;
        }
        return false;
    }

    public function get_name() {
        return 'dpc-breadcrumbs';
    }

    public function get_title() {
        return esc_html__('DELUCKS Breadcrumbs', 'delucks-seo');
    }

    public function get_icon() {
        return 'eicon-navigation-horizontal';
    }

    public function get_categories() {
        return ['basic'];
    }

    protected function register_controls() {
        // Style Tab
        $this->start_controls_section(
            'style_section',
            [
                'label' => esc_html__('Style', 'delucks-seo'),
                'tab' => \Elementor\Controls_Manager::TAB_STYLE,
            ]
        );

        // Text Color
        $this->add_control(
            'text_color',
            [
                'label' => esc_html__('Text Color', 'delucks-seo'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .dpc-breadcrumbs' => 'color: {{VALUE}}',
                ],
            ]
        );

        // Link Color
        $this->add_control(
            'link_color',
            [
                'label' => esc_html__('Link Color', 'delucks-seo'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .dpc-breadcrumbs a' => 'color: {{VALUE}}',
                ],
            ]
        );

        // Link Hover Color
        $this->add_control(
            'link_hover_color',
            [
                'label' => esc_html__('Link Hover Color', 'delucks-seo'),
                'type' => \Elementor\Controls_Manager::COLOR,
                'selectors' => [
                    '{{WRAPPER}} .dpc-breadcrumbs a:hover' => 'color: {{VALUE}}',
                ],
            ]
        );

        // Typography
        $this->add_group_control(
            \Elementor\Group_Control_Typography::get_type(),
            [
                'name' => 'typography',
                'selector' => '{{WRAPPER}} .dpc-breadcrumbs',
            ]
        );

        // Spacing
        $this->add_responsive_control(
            'spacing',
            [
                'label' => esc_html__('Spacing', 'delucks-seo'),
                'type' => \Elementor\Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .dpc-breadcrumbs' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        // Padding
        $this->add_responsive_control(
            'padding',
            [
                'label' => esc_html__('Padding', 'delucks-seo'),
                'type' => \Elementor\Controls_Manager::DIMENSIONS,
                'size_units' => ['px', 'em', '%'],
                'selectors' => [
                    '{{WRAPPER}} .dpc-breadcrumbs' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
                ],
            ]
        );

        $this->end_controls_section();
    }

    protected function render() {
        if (!$this->breadcrumbs_module || !method_exists($this->breadcrumbs_module, 'the_breadcrumb')) {
            echo '<div class="elementor-alert elementor-alert-danger">';
            echo esc_html__('DELUCKS Breadcrumbs module not available', 'delucks-seo');
            echo '</div>';
            return null;
        }
        
        // Add module CSS
        wp_enqueue_style(
            'dpc-basic-breadcrumbs-elementor-frontend', 
            plugins_url('assets/css/frontend.css', dirname(__FILE__)), 
            array(), 
            defined('DPC_VERSION') ? DPC_VERSION : '1.0.0'
        );
        
        echo $this->breadcrumbs_module->the_breadcrumb();
    }

    protected function content_template() {
        ?>
        <div class="dpc-breadcrumbs">
            <div class="elementor-alert elementor-alert-info">
                <?php echo esc_html__('DELUCKS Breadcrumbs will be displayed here.', 'delucks-seo'); ?>
            </div>
        </div>
        <?php
    }
}