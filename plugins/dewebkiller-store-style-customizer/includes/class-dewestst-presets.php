<?php
if (!defined('ABSPATH')) {
    exit;
}

class DEWESTST_Presets
{

    public static function get_presets()
    {
        return apply_filters('dewestst_presets', array(
            'default' => array(
                'label' => __('Default Violet', 'dewebkiller-store-style-customizer'),
                'primary_color' => '#800080',
                'button_radius' => 4,
                'font_family' => '"Open Sans", sans-serif'
            ),
            'blue' => array(
                'label' => __('Modern Blue', 'dewebkiller-store-style-customizer'),
                'primary_color' => '#0073aa',
                'button_radius' => 6,
                'font_family' => '"Roboto", sans-serif'
            ),
            'green' => array(
                'label' => __('Nature Green', 'dewebkiller-store-style-customizer'),
                'primary_color' => '#50c878',
                'button_radius' => 8,
                'font_family' => '"Lato", sans-serif'
            )
        ));
    }
}