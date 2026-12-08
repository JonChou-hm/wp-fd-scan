<?php
/**
 * Facebook Pixel Tracking Class
 *
 * @package RuxoSEO\Features
 * @since 16.1.0
 */

namespace RuxoSEO\Features;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Facebook_Pixel class
 */
class Facebook_Pixel
{
    /**
     * FB Pixel ID
     *
     * @var string
     */
    private $pixel_id = '';

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->pixel_id = get_option('ruxoseo_facebook_pixel_id', '');

        if (empty($this->pixel_id)) {
            return;
        }

        // Load FB Pixel Base Script
        add_action('wp_head', [$this, 'output_pixel_base'], 10);

        // Product page ViewContent
        add_action('wp_head', [$this, 'output_view_content'], 15);

        // Purchase event
        add_action('wp_head', [$this, 'output_purchase'], 15);

        // Lead event
        add_action('wp_head', [$this, 'output_lead'], 16);
    }

    /**
     * Output standard FB Pixel JS and noscript tags in <head>
     *
     * @return void
     */
    public function output_pixel_base()
    {
        $exclude_admins = get_option('ruxoseo_ga_exclude_admins', true);
        if ($exclude_admins && current_user_can('manage_options')) {
            return;
        }

        $pixel_id = $this->pixel_id;
        $inline = "!function(f,b,e,v,n,t,s)"
            . "{if(f.fbq)return;n=f.fbq=function(){n.callMethod?"
            . "n.callMethod.apply(n,arguments):n.queue.push(arguments)};"
            . "if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';"
            . "n.queue=[];t=b.createElement(e);t.async=!0;"
            . "t.src=v;s=b.getElementsByTagName(e)[0];"
            . "s.parentNode.insertBefore(t,s)}(window, document,'script',"
            . "'https://connect.facebook.net/en_US/fbevents.js');\n"
            . "fbq('init', " . wp_json_encode($pixel_id) . ");\n"
            . "fbq('track', 'PageView');";

        wp_register_script('ruxoseo-fb-pixel', false, [], RUXOSEO_VERSION, false);
        wp_enqueue_script('ruxoseo-fb-pixel');
        wp_add_inline_script('ruxoseo-fb-pixel', $inline);
        ?>
<noscript><img height="1" width="1" style="display:none"
src="https://www.facebook.com/tr?id=<?php echo esc_attr($this->pixel_id); ?>&ev=PageView&noscript=1"
/></noscript>
        <?php
    }

    /**
     * Output ViewContent event on singular product page
     *
     * @return void
     */
    public function output_view_content()
    {
        if (!function_exists('is_product') || !is_product()) {
            return;
        }

        $exclude_admins = get_option('ruxoseo_ga_exclude_admins', true);
        if ($exclude_admins && current_user_can('manage_options')) {
            return;
        }

        global $post;
        $product = wc_get_product($post->ID);
        if (!$product) {
            return;
        }

        $data = [
            'content_name' => $product->get_name(),
            'content_category' => $this->get_product_category_name($product),
            'content_ids' => [(string)$product->get_id()],
            'content_type' => 'product',
            'value' => (float)$product->get_price(),
            'currency' => get_woocommerce_currency()
        ];
        $inline = "if (typeof fbq !== 'undefined') { fbq('track', 'ViewContent', " . wp_json_encode($data) . "); }";
        wp_register_script('ruxoseo-fb-viewcontent', false, [], RUXOSEO_VERSION, false);
        wp_enqueue_script('ruxoseo-fb-viewcontent');
        wp_add_inline_script('ruxoseo-fb-viewcontent', $inline);
    }

    /**
     * Output Purchase event on thank you page
     *
     * @return void
     */
    public function output_purchase()
    {
        if (!function_exists('is_order_received_page') || !is_order_received_page()) {
            return;
        }

        $exclude_admins = get_option('ruxoseo_ga_exclude_admins', true);
        if ($exclude_admins && current_user_can('manage_options')) {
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
        if ($order->get_meta('_ruxoseo_fb_purchase_sent')) {
            return;
        }
        $order->update_meta_data('_ruxoseo_fb_purchase_sent', '1');
        $order->save();

        $content_ids = [];
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if ($product) {
                $content_ids[] = (string)$product->get_id();
            }
        }

        $data = [
            'content_ids' => $content_ids,
            'content_type' => 'product',
            'value' => (float)$order->get_total(),
            'currency' => $order->get_currency()
        ];
        $inline = "if (typeof fbq !== 'undefined') { fbq('track', 'Purchase', " . wp_json_encode($data) . "); }";
        wp_register_script('ruxoseo-fb-purchase', false, [], RUXOSEO_VERSION, false);
        wp_enqueue_script('ruxoseo-fb-purchase');
        wp_add_inline_script('ruxoseo-fb-purchase', $inline);
    }

    /**
     * Get primary category name
     *
     * @param \WC_Product $product
     * @return string
     */
    private function get_product_category_name($product)
    {
        $cats = wp_get_post_terms($product->get_id(), 'product_cat', ['fields' => 'names']);
        return !empty($cats) && !is_wp_error($cats) ? $cats[0] : '';
    }

    /**
     * Output Lead event on the selected lead thank you page
     *
     * @return void
     */
    public function output_lead()
    {
        if (!is_page()) {
            return;
        }

        $exclude_admins = get_option('ruxoseo_ga_exclude_admins', true);
        if ($exclude_admins && current_user_can('manage_options')) {
            return;
        }

        $lead_page_id = (int) get_option('ruxoseo_lead_page_id', 0);
        if (!$lead_page_id || get_the_ID() !== $lead_page_id) {
            return;
        }

        $inline = "if (typeof fbq !== 'undefined') { fbq('track', 'Lead'); }";
        wp_register_script('ruxoseo-fb-lead', false, [], RUXOSEO_VERSION, false);
        wp_enqueue_script('ruxoseo-fb-lead');
        wp_add_inline_script('ruxoseo-fb-lead', $inline);
    }
}
