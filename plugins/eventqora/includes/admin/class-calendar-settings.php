<?php
/**
 * Calendar display settings for EventQora.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class EVQRA_Calendar_Settings {
    public function __construct() {
        add_action('admin_init', [$this, 'register_settings']);
    }

    public function register_settings() {
        register_setting('evqra_settings_display', 'evqra_calendar_first_day', [
            'type' => 'integer',
            'sanitize_callback' => function ($value) {
                return max(0, min(6, absint($value)));
            },
            'default' => 0,
        ]);

        register_setting('evqra_settings_display', 'evqra_calendar_show_weekends', [
            'type' => 'boolean',
            'sanitize_callback' => function ($value) {
                return !empty($value) ? 1 : 0;
            },
            'default' => 1,
        ]);

        register_setting('evqra_settings_display', 'evqra_calendar_show_event_end', [
            'type' => 'boolean',
            'sanitize_callback' => function ($value) {
                return !empty($value) ? 1 : 0;
            },
            'default' => 1,
        ]);

    }

    public function render_first_day() {
        $value = max(0, min(6, absint(get_option('evqra_calendar_first_day', 0))));
        $days = [
            0 => __('Sunday', 'eventqora'),
            1 => __('Monday', 'eventqora'),
            2 => __('Tuesday', 'eventqora'),
            3 => __('Wednesday', 'eventqora'),
            4 => __('Thursday', 'eventqora'),
            5 => __('Friday', 'eventqora'),
            6 => __('Saturday', 'eventqora'),
        ];

        echo '<select name="evqra_calendar_first_day" id="evqra_calendar_first_day" class="regular-text">';
        foreach ($days as $day => $label) {
            echo '<option value="' . esc_attr($day) . '" ' . selected($value, $day, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
    }

    public function render_checkbox($args) {
        $id = isset($args['id']) ? sanitize_key($args['id']) : '';
        $value = (bool) get_option($id, 1);
        echo '<input type="hidden" name="' . esc_attr($id) . '" value="0" />';
        echo '<label><input type="checkbox" name="' . esc_attr($id) . '" value="1" ' . checked($value, true, false) . ' /> ';
        echo esc_html__('Enabled', 'eventqora') . '</label>';
    }
}

new EVQRA_Calendar_Settings();
