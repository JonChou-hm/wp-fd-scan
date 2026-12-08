<?php

namespace SiteletsWP;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

class Container extends \Elementor\Includes\Elements\Container {
    public function add_control( $id, array $args, $options = [] ) {
        $return = parent::add_control( $id, $args, $options );

        if($args['type'] == \Elementor\Controls_Manager::HIDDEN)
            return $return;

        //$admin = true;
        $admin = (MULTISITE_SITELETS_MODE === 'admin');

        if($admin)
        {
            // echo 'Control: ' . $id . '<br>' . PHP_EOL;
            // print_r($args);
            
            if($args['type'] != \Elementor\Controls_Manager::SECTION && $args['type'] != \Elementor\Controls_Manager::HIDDEN)
            {
                parent::add_control(
                    (isset($args['tab']) ? $args['tab'] . '_' : '') . $id . MULTISITE_SITELETS_PERMISSIONS_SLUGFULL,
                    [
                        'label' => '<div style="display:flex;align-items:center"><img src="' . MULTISITE_SITELETS_PLUGIN_URL . '/assets/img/icoLogo.svg">&nbsp;' . (isset($args['label'])?' '.$args['label']:'') . '</div>',
                        'type' => 'sitelet_switcher',
                        'label_on' => '🔒', //esc_html__( 'Yes', 'textdomain' ),
                        'label_off' => '', //esc_html__( 'No', 'textdomain' ),
                        'return_value' => 'yes',
                        'default' => '',
                        'condition' => (isset($args['condition'])?$args['condition']:'')
                    ]
                );
            }
        }
        else
        {
            if($args['type'] != 'section') {
                // add_action('wp_head', function() use ($id) {
                //     if(\Elementor\Plugin::instance()->editor->is_edit_mode())
                //         echo '<style>.elementor-control-' . $id . ' {display:none; };</style>' . PHP_EOL;
                // });
            }
            else
            {
                if(true) {
                    $args['label'] .= ' (Restricted)';
    
                    // add_action('wp_head', function() use ($id) {
                    //     if(\Elementor\Plugin::instance()->editor->is_edit_mode())
                    //         echo '<style>.elementor-control-' . $id . ' .eicon {display:none; };</style>' . PHP_EOL;
                    // });
                }
            }
        }

        return $return;
    }
    
    protected function register_controls() {
        parent::register_controls();

        if(MULTISITE_SITELETS_MODE === 'sitelet')
            return;

        $this->start_controls_section(
            'sitelet_section_advanced',
            [
                'label' => esc_html__(' Sitelet Controls', 'elementor'),
                'tab' => \Elementor\Controls_Manager::TAB_ADVANCED
            ]
        );

        parent::add_control(
            '_advanced_sitelet_hide',
            [
                'label' => '<i class="eicon-lock" style="color: #FFBF5A;"></i>' . esc_html__(' Available on', 'elementor'),
                'type' => \Elementor\Controls_Manager::SELECT,
                'default' => 'both',
                'options' => [
                    'both' => esc_html__('Admin & Sitelet', 'elementor'),
                    'sitelet' => esc_html__('Sitelet Only', 'elementor'),
                    'admin' => esc_html__('Admin Only', 'elementor')
                ]
            ]
        );

        $widgets = \Elementor\Plugin::instance()->widgets_manager->get_widget_types();

        $widget_options = array();

        foreach($widgets as $widget)
        {
            if(!in_array($widget->get_name(), ['common','inner-section'])) {
                $widget_options[] = $widget->get_title();
          }
        }

        parent::add_control(
            '_advanced_sitelet_widgets',
            [
                'label' => '<i class="eicon-lock" style="color: #FFBF5A;"></i>' . esc_html__(' Available Widgets', 'elementor'),
                'type' => \Elementor\Controls_Manager::SELECT2,
                'show_label' => true,
                'multiple' => true,
                'options' => $widget_options,
            ]
        );

        $this->end_controls_section();
    }

    protected function print_content() {
        $settings = $this->get_settings_for_display();

        if(isset($settings['_advanced_sitelet_hide']) && $settings['_advanced_sitelet_hide'] == 'sitelet')
            return;

        parent::print_content();
    }

    // public function get_raw_data( $with_html_content = false ) {
    //     $data = $this->get_data();

	// 	$elements = [];

	// 	foreach ( $this->get_children() as $child ) {
	// 		$elements[] = $child->get_raw_data( $with_html_content );
	// 	}

	// 	$raw_data = [
	// 		'id' => $this->get_id(),
	// 		'elType' => $data['elType'],
	// 		'settings' => $data['settings'],
	// 		'elements' => $elements,
	// 		'isInner' => $data['isInner'],
	// 	];

	// 	if ( ! empty( $data['isLocked'] ) ) {
	// 		$raw_data['isLocked'] = $data['isLocked'];
	// 	}

	// 	return $raw_data;
    // }

    
    // // this is getting oerriden by the eval classes
    // public function render() {
    //     //$settings = $this->get_settings_for_display();

    //     echo 'Container Extended Render';

    //     return;

    //     // if(MULTISITE_SITELETS_MODE === 'sitelet' && isset($settings['permissions']) && $settings['permissions'] == 'yes')
    //     //     return;

    //     // parent::render();
    // }
}
