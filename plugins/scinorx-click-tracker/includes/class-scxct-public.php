<?php
/**
 * Public tracking behavior.
 *
 * @package ClickTrackerByScinorx
 */

if (!defined('ABSPATH')) {
    exit;
}

class SCXCT_Public
{
    public function __construct()
    {
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('wp_ajax_scxct_track_click', array($this, 'track_click'));
        add_action('wp_ajax_nopriv_scxct_track_click', array($this, 'track_click'));
        add_shortcode('scxct_click_button', array($this, 'render_button_shortcode'));
    }

    public function enqueue_assets()
    {
        $settings = SCXCT_Helpers::get_settings();

        wp_enqueue_style('scxct-public', SCXCT_PLUGIN_URL . 'assets/css/public.css', array(), SCXCT_VERSION);
        wp_enqueue_script('scxct-public', SCXCT_PLUGIN_URL . 'assets/js/public.js', array(), SCXCT_VERSION, true);
        wp_localize_script(
            'scxct-public',
            'scxctTracker',
            array(
                'ajaxUrl'     => admin_url('admin-ajax.php'),
                'nonce'       => wp_create_nonce('scxct_track_click'),
                'trackAll'    => $settings['track_all_links'],
                'trackTel'    => $settings['track_tel'],
                'trackMailto' => $settings['track_mailto'],
                'trackClass'  => $settings['track_class'],
                'homeHost'    => wp_parse_url(home_url(), PHP_URL_HOST),
            )
        );
    }

    public function render_button_shortcode($atts)
    {
        $atts = shortcode_atts(
            array(
                'url'   => '',
                'label' => __('Click Here', 'scinorx-click-tracker'),
                'type'  => 'cta',
                'tag'   => '',
            ),
            $atts,
            'scxct_click_button'
        );

        $url = esc_url($atts['url']);

        if ('' === $url) {
            return '';
        }

        $label = SCXCT_Helpers::sanitize_label($atts['label']);
        $type  = SCXCT_Helpers::normalize_click_type($atts['type']);
        $tag   = SCXCT_Helpers::sanitize_tag($atts['tag']);

        return sprintf(
            '<a class="scxct-button scxct-track-click" href="%1$s" data-scxct-track="true" data-scxct-click-type="%2$s" data-scxct-click-label="%3$s" data-scxct-click-tag="%4$s">%3$s</a>',
            esc_url($url),
            esc_attr($type),
            esc_html($label),
            esc_attr($tag)
        );
    }

    public function track_click()
    {
        check_ajax_referer('scxct_track_click', 'scxct_nonce');

        $target_url = isset($_POST['scxct_target_url']) ? esc_url_raw(wp_unslash($_POST['scxct_target_url'])) : '';
        $source_url = isset($_POST['scxct_source_url']) ? esc_url_raw(wp_unslash($_POST['scxct_source_url'])) : '';
        $label      = isset($_POST['scxct_label']) ? SCXCT_Helpers::sanitize_label(sanitize_text_field(wp_unslash($_POST['scxct_label']))) : '';
        $click_type = isset($_POST['scxct_click_type']) ? SCXCT_Helpers::normalize_click_type(sanitize_key(wp_unslash($_POST['scxct_click_type']))) : 'other';
        $tag        = isset($_POST['scxct_tracking_tag']) ? SCXCT_Helpers::sanitize_tag(sanitize_key(wp_unslash($_POST['scxct_tracking_tag']))) : '';

        if ('' === $target_url) {
            wp_send_json_error(array('message' => __('Missing target URL.', 'scinorx-click-tracker')), 400);
        }

        global $wpdb;
        $scxct_table_name = esc_sql(SCXCT_Helpers::clicks_table_name());
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Click events are stored in the plugin's custom table.
        $wpdb->insert(
            $scxct_table_name,
            array(
                'click_type' => $click_type,
                'tracking_tag' => $tag,
                'label'      => $label,
                'target_url' => $target_url,
                'source_url' => $source_url,
            ),
            array('%s', '%s', '%s', '%s', '%s')
        );

        wp_send_json_success(array('tracked' => true));
    }
}
