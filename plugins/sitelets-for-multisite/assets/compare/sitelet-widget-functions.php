<?php

namespace SiteletsWP;


if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

trait Sitelet_Widget_Functions {
    public function add_control( $id, array $args, $options = [] ) {

        // if($id == '_element_width_tablet') {
        //     print_r($args);
        //     print_r($options);
        // }
        
        $return = parent::add_control( $id, $args, $options );

        if(!$return)
            return false;
        
        $admin = (MULTISITE_SITELETS_MODE === 'admin');
        
        if($admin) {
            if((isset($args['section']) || null !== $this->get_current_section()) && isset($args['type']) && $args['type'] != \Elementor\Controls_Manager::SECTION && $args['type'] != \Elementor\Controls_Manager::HIDDEN && $id !== '_advanced_sitelet_hide')
            {
                parent::add_control(
                    (isset($args['tab']) ? $args['tab'] . '_' : '') . $id . MULTISITE_SITELETS_PERMISSIONS_SLUGFULL,
                    [
                        'label' => '<div style="display:flex;align-items:center"><img src="' . MULTISITE_SITELETS_PLUGIN_URL . 'assets/img/icoLogo.svg">&nbsp;' . (isset($args['label'])?' '.$args['label']:'') . '</div>',
                        'type' => 'sitelet_switcher',
                        'return_value' => 'yes',
                        'default' => '',
                        'condition' => (isset($args['condition'])?$args['condition']:''),
                        'parent' => (isset($args['parent'])?$args['parent']:null),
                        //'responsive' => (isset($args['responsive'])?$args['responsive']:null),
                        //'selectors' => (isset($args['selectors'])?$args['selectors']:null),
                        //'prefix_class' => (isset($args['prefix_class'])?$args['prefix_class']:null),
                        //'selectors_dictionary' => (isset($args['selectors_dictionary'])?$args['selectors_dictionary']:null),
                    ]
                );

                if(isset($args['options']) && is_array($args['options']) && count($args['options']) > 2) {
                    // set $options = [$key=>$label,...] for each $arg['options'][key]['label']
                    $options = [];
                    foreach($args['options'] as $key => $option) {
                        if(is_array($option) && isset($option['title'])) {
                            $options[$key] = $option['title'];
                        }
                        else
                        {
                            $options[$key] = $option;
                        }
                    }

                    $option_args = [
                        'type' => \Elementor\Controls_Manager::SELECT2,
                        'label' => '',
                        'options' => $options,
                        'multiple' => true,
                        'default' => array_keys($options)
                    ];


                    // We'll need to check for conditions and condition and merge everything into conditions

                    if(isset($args['condition'])) {

                        $option_args['condition'][(isset($args['tab']) ? $args['tab'] . '_' : '') . $id . MULTISITE_SITELETS_PERMISSIONS_SLUGFULL] = 'yes';

                    }
                    elseif(isset($args['conditions'])) {
                        if(isset($args['conditions']['relation']) && $args['conditions']['relation'] == 'AND') {
                            $option_args['conditions'] = array_merge($args['conditions']['terms'], [
                                    'name' => (isset($args['tab']) ? $args['tab'] . '_' : '') . $id . MULTISITE_SITELETS_PERMISSIONS_SLUGFULL,
                                    'operator' => '===',
                                    'value' => 'yes'
                                ]
                            );
                        }
                        // Not sure what to do when relation is OR so I'm just going to ignore original conditions
                        else
                        {
                            $option_args['condition'] = [
                                (isset($args['tab']) ? $args['tab'] . '_' : '') . $id . MULTISITE_SITELETS_PERMISSIONS_SLUGFULL => 'yes'
                            ];
                        }
                    }
                    else
                    {
                        $option_args['condition'] = [
                            (isset($args['tab']) ? $args['tab'] . '_' : '') . $id . MULTISITE_SITELETS_PERMISSIONS_SLUGFULL => 'yes'
                        ];
                    }

                    parent::add_control( (isset($args['tab']) ? $args['tab'] . '_' : '') . $id . MULTISITE_SITELETS_PERMISSIONS_SLUGFULL . '_select', $option_args );
                }
            }
        }

        return $return;
    }

    protected function add_inline_editing_attributes( $key, $toolbar = 'basic' ) {
        $admin = (MULTISITE_SITELETS_MODE === 'admin');

        if(!$admin) {

            $control = $this->get_controls(explode('.', $key)[0]);
            $section_id = $control['section'];

            //print_r($this);
            
            $settings = $this->get_settings();

            //print_r($settings);

            //echo 'Section id: ' . $section_id . '<br>' . PHP_EOL;

            if((isset($settings[$key . MULTISITE_SITELETS_PERMISSIONS_SLUGFULL]) && $settings[$key . MULTISITE_SITELETS_PERMISSIONS_SLUGFULL] == 'yes') || (isset($settings[$section_id . MULTISITE_SITELETS_PERMISSIONS_SLUGFULL]) && $settings[$section_id . MULTISITE_SITELETS_PERMISSIONS_SLUGFULL] == 'yes') || ($settings[explode('.', $key)[0] . MULTISITE_SITELETS_PERMISSIONS_SLUGFULL] == 'yes')) {
                return;
            }
        }

        return parent::add_inline_editing_attributes( $key, $toolbar );
    }

    public function render(): void {
        $element_edit_mode = \Elementor\Plugin::instance()->editor->is_edit_mode();

        $settings = $this->get_settings_for_display();
        
        if(isset($settings['sitelet_hide']) && $settings['sitelet_hide'] == 'yes') {
            if(!$element_edit_mode) {
                return;
            }
            else
            {
                $this->add_render_attribute(
                    'wrapper',
                    [
                        'style' => 'display:none;'
                    ]
                );
            }
        }

        parent::render();
    }
}