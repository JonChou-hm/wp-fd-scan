<?php
/**
 * Fired during plugin activation.
 *
 * @since      1.0.0
 * @package    TripPlan
 */

class TripPlan_Activator {

    /**
     * Set up default options when the plugin is activated.
     *
     * @since    1.0.0
     */
    public static function activate() {
        $default_options = array(
            'public_key' => '',
            'private_key' => '',
            'calculation_display' => 'external',
            'track_statistics' => 'off',
            'border_width' => '',
            'border_style' => '',
            'border_color' => '',
            'border_radius' => '',
            'background_color' => '',
            'font_size' => '',
            'button_border_width' => '',
            'button_border_style' => '',
            'button_border_color' => '',
            'button_border_radius' => '',
            'button_background_color' => '',
            'button_text_color' => '',
        );

        add_option('tripplan_options', $default_options);
    }
}
