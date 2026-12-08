<?php
/**
 * Google Merchant Center API Integration
 *
 * @package RuxoSEO\API
 * @since 16.1.0
 */

namespace RuxoSEO\API;

if (!defined('ABSPATH')) { exit; }

class Google_Merchant_Center
{
    const API_ENDPOINT = 'https://shoppingcontent.googleapis.com/content/v2.1/';

    private $oauth;
    private $merchant_id;

    public function __construct()
    {
        $this->oauth       = new Google_OAuth();
        $this->merchant_id = get_option('ruxoseo_google_merchant_id', '');

        if ($this->is_active()) {
            add_action('woocommerce_update_product', [$this, 'sync_product'], 10, 1);
            add_action('woocommerce_new_product',    [$this, 'sync_product'], 10, 1);
        }
    }

    public function is_active()
    {
        return !empty($this->merchant_id) && $this->oauth->is_authenticated();
    }

    /**
     * Sync product to GMC
     * Returns: true on success | array ['success'=>false, 'error'=>'...'] on failure
     */
    public function sync_product($product_id)
    {
        $product = wc_get_product($product_id);

        if (!$product) {
            return $this->err("Produsul #{$product_id} nu exista.");
        }
        if ($product->get_status() !== 'publish') {
            return $this->err("Produs #{$product_id}: status '{$product->get_status()}' — nu este publicat.");
        }

        if (get_option('ruxoseo_gmc_exclude_zero_price', true)) {
            if ((float) $product->get_price() <= 0) {
                return $this->err("Produs #{$product_id} \"{$product->get_name()}\": pret 0 — exclus.");
            }
        }
        if (get_option('ruxoseo_gmc_exclude_no_image', true)) {
            if (!$product->get_image_id()) {
                return $this->err("Produs #{$product_id} \"{$product->get_name()}\": fara imagine — exclus.");
            }
        }

        $access_token = $this->oauth->get_access_token();
        if (empty($access_token)) {
            return $this->err("Token Google invalid. Reconecteaza contul in Setari >> Google.");
        }

        $data     = $this->build_product_payload($product);
        $url      = self::API_ENDPOINT . $this->merchant_id . '/products';
        
        $response = $this->perform_gmc_request('POST', $url, [
            'body'    => wp_json_encode($data),
            'timeout' => 20,
        ]);

        if (is_wp_error($response)) {
            $msg = "WP_Error: " . $response->get_error_message();
            $this->log_gmc('ERROR', $msg);
            return $this->err($msg, $product_id);
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code >= 200 && $code < 300) {
            update_post_meta($product_id, '_ruxoseo_gmc_synced', time());
            $this->log_gmc('INFO', "OK Produs #{$product_id} \"{$product->get_name()}\" sincronizat.");
            return true;
        }

        $google_error = $this->extract_google_error($body, $code);
        $this->log_gmc('ERROR', "FAIL Produs #{$product_id} \"{$product->get_name()}\": {$google_error}");
        return $this->err($google_error, $product_id);
    }

    private function build_product_payload(\WC_Product $product)
    {
        $currency       = get_woocommerce_currency();
        $target_country = get_option('ruxoseo_gmc_target_country', 'RO');
        $lang           = get_option('ruxoseo_global_language', 'ro');
        $content_lang   = ($lang === 'ro') ? 'ro' : 'en';

        // Title
        $seo_title = get_post_meta($product->get_id(), '_ruxoseo_title', true);
        $title     = !empty($seo_title) ? wp_strip_all_tags($seo_title) : $product->get_name();
        $title     = mb_substr($title, 0, 150);

        // Description
        $desc_sources = [
            wp_strip_all_tags(get_post_meta($product->get_id(), '_ruxoseo_long_desc', true) ?? ''),
            wp_strip_all_tags($product->get_description()),
            wp_strip_all_tags($product->get_short_description()),
        ];
        $description = '';
        foreach ($desc_sources as $d) {
            if (!empty(trim($d))) { $description = $d; break; }
        }
        if (empty($description)) $description = $product->get_name();
        $description = mb_substr($description, 0, 5000);

        // Image
        $image_url  = $product->get_image_id() ? wp_get_attachment_url($product->get_image_id()) : '';
        $add_images = [];
        foreach (array_slice($product->get_gallery_image_ids(), 0, 10) as $gid) {
            $u = wp_get_attachment_url($gid);
            if ($u) $add_images[] = $u;
        }

        // Availability
        $avail_map    = ['instock' => 'in_stock', 'outofstock' => 'out_of_stock', 'onbackorder' => 'preorder'];
        $availability = $avail_map[$product->get_stock_status()] ?? 'in_stock';

        // Price
        $price = (string) number_format((float) $product->get_price(), 2, '.', '');

        // Brand
        $brand = $product->get_attribute('pa_brand')
              ?: $product->get_attribute('brand')
              ?: $product->get_attribute('marca')
              ?: get_option('ruxoseo_local_name', get_bloginfo('name'));
        $brand = mb_substr(wp_strip_all_tags($brand), 0, 70);

        // Category breadcrumb
        $cat_names = [];
        foreach ($product->get_category_ids() as $cid) {
            $t = get_term($cid, 'product_cat');
            if ($t && !is_wp_error($t)) $cat_names[] = $t->name;
        }

        // Identifiers
        $gtin = get_post_meta($product->get_id(), '_ruxoseo_gtin', true)
             ?: get_post_meta($product->get_id(), '_gtin', true)
             ?: get_post_meta($product->get_id(), 'gtin', true);
        $sku  = $product->get_sku();
        $mpn  = get_post_meta($product->get_id(), '_ruxoseo_mpn', true) ?: $sku;

        // Google category
        $google_cat_id = get_post_meta($product->get_id(), '_ruxoseo_google_category_id', true);
        $google_cat    = get_post_meta($product->get_id(), '_ruxoseo_google_category', true);

        $payload = [
            'offerId'         => (string) $product->get_id(),
            'title'           => $title,
            'description'     => $description,
            'link'            => get_permalink($product->get_id()),
            'imageLink'       => $image_url,
            'contentLanguage' => $content_lang,
            'targetCountry'   => $target_country,
            'feedLabel'       => $target_country,
            'channel'         => 'online',
            'availability'    => $availability,
            'condition'       => 'new',
            'brand'           => $brand,
            'price'           => ['value' => $price, 'currency' => $currency],
        ];

        if (!empty($add_images))          $payload['additionalImageLinks'] = $add_images;
        if (!empty($cat_names))           $payload['productTypes']         = [implode(' > ', $cat_names)];
        if (!empty($google_cat_id))       $payload['googleProductCategory'] = (string) $google_cat_id;
        elseif (!empty($google_cat))      $payload['googleProductCategory'] = $google_cat;

        if ($product->is_on_sale() && !empty($product->get_sale_price())) {
            $sale = (string) number_format((float) $product->get_sale_price(), 2, '.', '');
            $payload['salePrice'] = ['value' => $sale, 'currency' => $currency];
        }

        if (!empty($gtin)) {
            $payload['gtin'] = $gtin;
            $payload['identifierExists'] = 'true';
        } elseif (!empty($mpn)) {
            $payload['mpn']  = $mpn;
            $payload['identifierExists'] = 'true';
        } else {
            $payload['identifierExists'] = 'false';
        }

        if (!empty($sku)) $payload['mpn'] = $sku;

        $shipping_cost = get_option('ruxoseo_schema_shipping_cost', '');
        if ($shipping_cost !== '' && is_numeric($shipping_cost)) {
            $payload['shipping'] = [[
                'country' => $target_country,
                'price'   => ['value' => number_format((float)$shipping_cost, 2, '.', ''), 'currency' => $currency],
            ]];
        }

        return array_filter($payload, fn($v) => $v !== '' && $v !== null && $v !== []);
    }

    /**
     * Test connection & merchant account
     */
    public function test_connection()
    {
        if (!$this->oauth->is_authenticated()) {
            return ['success' => false, 'error' => 'Contul Google nu este autentificat.'];
        }
        if (empty($this->merchant_id)) {
            return ['success' => false, 'error' => 'Merchant ID lipsa.'];
        }

        $url      = self::API_ENDPOINT . $this->merchant_id;
        $response = $this->perform_gmc_request('GET', $url);

        if (is_wp_error($response)) {
            return ['success' => false, 'error' => $response->get_error_message()];
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200) {
            return [
                'success'     => true,
                'merchant_id' => $this->merchant_id,
                'name'        => $body['name'] ?? '',
                'website_url' => $body['websiteUrl'] ?? '',
            ];
        }

        return ['success' => false, 'error' => $this->extract_google_error($body, $code)];
    }

    private function extract_google_error($body, $code)
    {
        if (isset($body['error']['errors'][0]['message'])) {
            return "HTTP {$code}: " . $body['error']['errors'][0]['message']
                 . " (reason: " . ($body['error']['errors'][0]['reason'] ?? '?') . ")";
        }
        if (isset($body['error']['message'])) return "HTTP {$code}: " . $body['error']['message'];
        if (isset($body['message']))           return "HTTP {$code}: " . $body['message'];
        return "HTTP {$code}: Eroare necunoscuta Google API.";
    }

    private function err($message, $product_id = null)
    {
        return ['success' => false, 'error' => $message, 'product_id' => $product_id];
    }

    private function log_gmc($level, $message, $context = [])
    {
        if (class_exists('RuxoSEO\\Includes\\Logger')) {
            \RuxoSEO\Includes\Logger::instance()->log($level, '[GMC] ' . $message, $context);
        } else {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions
            error_log('[Ruxo SEO GMC ' . $level . '] ' . $message);
        }
    }

    /**
     * Get statuses of products from Google Merchant Center
     *
     * @return array|false Statuses or false on error
     */
    public function get_product_statuses()
    {
        if (!$this->is_active()) {
            return false;
        }

        $url = self::API_ENDPOINT . $this->merchant_id . '/productstatuses';
        $response = $this->perform_gmc_request('GET', $url);

        if (is_wp_error($response)) {
            return false;
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && isset($body['resources'])) {
            return $body['resources'];
        }

        return false;
    }

    /**
     * Perform a Google Merchant Center API request with automatic token refresh and retry
     */
    private function perform_gmc_request($method, $url, $args = [], $retry = true)
    {
        $access_token = $this->oauth->get_access_token();
        if (empty($access_token)) {
            return new \WP_Error('oauth_error', 'Token Google invalid.');
        }

        $default_args = [
            'method'  => $method,
            'headers' => [
                'Authorization' => 'Bearer ' . $access_token,
                'Content-Type'  => 'application/json',
            ],
            'timeout' => 15,
        ];

        if (isset($args['headers'])) {
            $args['headers'] = array_merge($default_args['headers'], $args['headers']);
        }

        $request_args = wp_parse_args($args, $default_args);
        $response = wp_remote_request($url, $request_args);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code($response);

        if ($code === 401 && $retry) {
            $new_access_token = $this->oauth->refresh_token();
            if ($new_access_token) {
                $request_args['headers']['Authorization'] = 'Bearer ' . $new_access_token;
                return $this->perform_gmc_request($method, $url, $request_args, false);
            } else {
                return new \WP_Error('oauth_error', 'Session expired. Please reconnect to Google.');
            }
        }

        return $response;
    }
}
