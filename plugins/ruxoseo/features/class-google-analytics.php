<?php
/**
 * Google Analytics Custom Tracking Class
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Google_Analytics class
 */
class Google_Analytics
{
    /**
     * GA4 Measurement ID
     *
     * @var string
     */
    private $ga_id = '';

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->ga_id = get_option('ruxoseo_ga_measurement_id', '');

        if (empty($this->ga_id)) {
            return;
        }

        // Output custom dimensions or configuration
        add_action('wp_head', [$this, 'output_user_id_tracking'], 10);
    }

    /**
     * Set user_id for logged in users in GA4 configuration
     *
     * @return void
     */
    public function output_user_id_tracking()
    {
        if (is_admin() || !is_user_logged_in()) {
            return;
        }

        $user = wp_get_current_user();
        if (!$user || !$user->ID) {
            return;
        }

        $config = [ 'user_id' => (string) $user->ID ];
        $inline = "window.addEventListener('load', function() {\n"
            . "    if (typeof gtag !== 'undefined') {\n"
            . "        gtag('config', " . wp_json_encode($this->ga_id) . ", " . wp_json_encode($config) . ");\n"
            . "    }\n"
            . "});";
        wp_register_script('ruxoseo-ga-userid', false, [], RUXOSEO_VERSION, false);
        wp_enqueue_script('ruxoseo-ga-userid');
        wp_add_inline_script('ruxoseo-ga-userid', $inline);
    }
}
