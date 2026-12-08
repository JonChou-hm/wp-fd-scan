<?php
/**
 * Shared helpers.
 *
 * @package ClickTrackerByScinorx
 */

if (!defined('ABSPATH')) {
    exit;
}

class SCXCT_Helpers
{
    public static function default_settings()
    {
        return array(
            'track_all_links' => '1',
            'track_tel'       => '1',
            'track_mailto'    => '1',
            'track_class'     => 'scxct-track-click',
            'delete_on_uninstall' => '0',
        );
    }

    public static function get_settings()
    {
        $settings = get_option('scxct_settings', array());

        if (!is_array($settings)) {
            $settings = array();
        }

        return wp_parse_args($settings, self::default_settings());
    }

    public static function clicks_table_name()
    {
        global $wpdb;

        return $wpdb->prefix . 'scxct_clicks';
    }

    public static function normalize_click_type($type)
    {
        $type = sanitize_key($type);

        return in_array($type, array('phone', 'email', 'cta', 'download', 'external', 'other'), true) ? $type : 'other';
    }

    public static function sanitize_label($label)
    {
        return sanitize_text_field(wp_strip_all_tags((string) $label));
    }

    public static function sanitize_tag($tag)
    {
        $tag = sanitize_key((string) $tag);

        return trim($tag, '_-');
    }

    public static function click_types()
    {
        return array(
            'phone'    => __('Phone', 'scinorx-click-tracker'),
            'email'    => __('Email', 'scinorx-click-tracker'),
            'cta'      => __('Call to Action', 'scinorx-click-tracker'),
            'download' => __('Download', 'scinorx-click-tracker'),
            'external' => __('External Link', 'scinorx-click-tracker'),
            'other'    => __('Other', 'scinorx-click-tracker'),
        );
    }
}
