<?php
/**
 * Google Ads Tracking Class
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Google_Ads class
 */
class Google_Ads
{
    /**
     * Google Ads ID (AW-XXXXX)
     *
     * @var string
     */
    private $ads_id = '';

    /**
     * Google Ads Conversion Label
     *
     * @var string
     */
    private $ads_label = '';

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->ads_id = get_option('ruxoseo_google_ads_id', '');
        $this->ads_label = get_option('ruxoseo_google_ads_label', '');

        if (empty($this->ads_id)) {
            return;
        }

        // Output global site tag or config
        add_action('wp_enqueue_scripts', [$this, 'output_global_tag'], 5);

        // Output conversion tracking on order thank you page
        add_action('wp_head', [$this, 'output_conversion_tracking'], 25);

        // Output lead tracking on lead thank you page
        add_action('wp_head', [$this, 'output_lead_tracking'], 26);
    }

    /**
     * Output Gtag script or AW config in <head>
     *
     * @return void
     */
    public function output_global_tag()
    {
        $load_global = get_option('ruxoseo_google_ads_global', true);
        $ga_id = get_option('ruxoseo_ga_measurement_id', '');

        $ads_id = $this->ads_id;

        if ($load_global && empty($ga_id)) {
            // Load the official gtag.js library (async) via the enqueue system.
            wp_enqueue_script(
                'ruxoseo-gtag',
                'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode($ads_id),
                [],
                RUXOSEO_VERSION,
                ['strategy' => 'async', 'in_footer' => false]
            );
            $inline = "window.dataLayer = window.dataLayer || [];\n"
                . "function gtag(){dataLayer.push(arguments);}\n"
                . "gtag('js', new Date());\n"
                . "gtag('config', " . wp_json_encode($ads_id) . ");";
            wp_add_inline_script('ruxoseo-gtag', $inline, 'after');
        } else {
            // gtag.js is already loaded elsewhere (GA4); just push the Ads config.
            wp_register_script('ruxoseo-ads-config', false, [], RUXOSEO_VERSION, true);
            wp_enqueue_script('ruxoseo-ads-config');
            $inline = "window.dataLayer = window.dataLayer || [];\n"
                . "function gtag(){dataLayer.push(arguments);}\n"
                . "gtag('config', " . wp_json_encode($ads_id) . ");";
            wp_add_inline_script('ruxoseo-ads-config', $inline);
        }
    }

    /**
     * Output Conversion tag on order confirmation page
     *
     * @return void
     */
    public function output_conversion_tracking()
    {
        if (!function_exists('is_order_received_page') || !is_order_received_page()) {
            return;
        }

        $order_id = get_query_var('order-received');
        if (!$order_id) {
            return;
        }

        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }

        // Avoid double-sending
        if ($order->get_meta('_ruxoseo_ads_conversion_sent')) {
            return;
        }
        $order->update_meta_data('_ruxoseo_ads_conversion_sent', '1');
        $order->save();

        $value = (float) $order->get_total();
        $currency = $order->get_currency();
        $transaction_id = $order->get_order_number();

        $enhanced_enabled = get_option('ruxoseo_google_ads_enhanced', false);
        $user_data_js = '';

        if ($enhanced_enabled) {
            $email = $order->get_billing_email();
            $phone = $order->get_billing_phone();
            $first_name = $order->get_billing_first_name();
            $last_name = $order->get_billing_last_name();
            $city = $order->get_billing_city();
            $state = $order->get_billing_state();
            $postcode = $order->get_billing_postcode();
            $country = $order->get_billing_country();

            $user_data = [
                'email' => $email,
                'phone_number' => $phone,
                'address' => [
                    'first_name' => $first_name,
                    'last_name' => $last_name,
                    'city' => $city,
                    'region' => $state,
                    'postal_code' => $postcode,
                    'country' => $country,
                ]
            ];
            $user_data_json = wp_json_encode($user_data);
            $user_data_js = "gtag('set', 'user_data', {$user_data_json});\n";
        }

        $send_to = $this->ads_id;
        if (!empty($this->ads_label)) {
            $send_to .= '/' . $this->ads_label;
        }

        $conversion = [
            'send_to'        => $send_to,
            'value'          => $value,
            'currency'       => $currency,
            'transaction_id' => $transaction_id,
        ];

        $guard = "window.dataLayer = window.dataLayer || [];\n"
            . "if (typeof gtag !== 'function') { function gtag(){dataLayer.push(arguments);} }\n";
        $inline = $guard . $user_data_js
            . "gtag('event', 'conversion', " . wp_json_encode($conversion) . ");";

        wp_register_script('ruxoseo-ads-conversion', false, [], RUXOSEO_VERSION, true);
        wp_enqueue_script('ruxoseo-ads-conversion');
        wp_add_inline_script('ruxoseo-ads-conversion', $inline);
    }

    /**
     * Output Lead conversion tag on selected lead page
     *
     * @return void
     */
    public function output_lead_tracking()
    {
        if (!is_page()) {
            return;
        }

        $lead_page_id = (int) get_option('ruxoseo_lead_page_id', 0);
        if (!$lead_page_id || get_the_ID() !== $lead_page_id) {
            return;
        }

        $lead_label = get_option('ruxoseo_google_ads_lead_label', '');
        if (empty($lead_label)) {
            $lead_label = $this->ads_label; // Fallback to main label if empty
        }

        $send_to = $this->ads_id;
        if (!empty($lead_label)) {
            $send_to .= '/' . $lead_label;
        }

        $inline = "window.dataLayer = window.dataLayer || [];\n"
            . "if (typeof gtag !== 'function') { function gtag(){dataLayer.push(arguments);} }\n"
            . "gtag('event', 'conversion', " . wp_json_encode(['send_to' => $send_to]) . ");";
        wp_register_script('ruxoseo-ads-lead', false, [], RUXOSEO_VERSION, true);
        wp_enqueue_script('ruxoseo-ads-lead');
        wp_add_inline_script('ruxoseo-ads-lead', $inline);
    }
}
