<?php
/**
 * COD Scale Bridge - Checkout Shortcode
 *
 * Renders the [baha_checkout_form] COD checkout form and handles submission.
 */
if (! defined('ABSPATH')) {
    exit;
}

if (! class_exists('Baha_Ecom_Woo_Order_Mirror') && defined('BAHA_ECOM_BRIDGE_PATH')) {
    require_once BAHA_ECOM_BRIDGE_PATH.'includes/class-baha-ecom-woo-order-mirror.php';
}

class Baha_Ecom_Checkout
{
    const NONCE_CHECKOUT = 'baha_ecom_checkout_submit';

    const THANK_YOU_PAGE_OPTION = 'baha_ecom_thank_you_page_id';

    const THANK_YOU_PAGE_SLUG = 'cod-scale-thank-you';

    public function __construct()
    {
        add_shortcode('baha_checkout_form', [$this, 'render_form']);
        add_shortcode('baha_checkout_thankyou', [$this, 'render_thank_you_page']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets']);
        add_action('template_redirect', [$this, 'protect_thank_you_response'], 0);
    }

    /**
     * Ensure the bridge owns one stable, merchant-editable thank-you page.
     * Existing pages are reused so plugin upgrades never duplicate content.
     *
     * @return int
     */
    public static function ensure_thank_you_page()
    {
        $page_id = absint(get_option(self::THANK_YOU_PAGE_OPTION, 0));
        $page = $page_id > 0 ? get_post($page_id) : null;

        if ($page instanceof WP_Post && $page->post_type === 'page' && $page->post_status !== 'trash') {
            return $page_id;
        }

        $existing = get_page_by_path(self::THANK_YOU_PAGE_SLUG, OBJECT, 'page');
        if ($existing instanceof WP_Post && $existing->post_status !== 'trash') {
            update_option(self::THANK_YOU_PAGE_OPTION, (int) $existing->ID, false);

            return (int) $existing->ID;
        }

        $created = wp_insert_post([
            'post_title' => __('Thank you for your order', 'cod-scale-bridge'),
            'post_name' => self::THANK_YOU_PAGE_SLUG,
            'post_content' => '[baha_checkout_thankyou]',
            'post_status' => 'publish',
            'post_type' => 'page',
            'post_author' => get_current_user_id(),
            'comment_status' => 'closed',
            'ping_status' => 'closed',
        ], true);

        if (is_wp_error($created)) {
            return 0;
        }

        update_option(self::THANK_YOU_PAGE_OPTION, (int) $created, false);

        return (int) $created;
    }

    /**
     * Return a signed URL only when the managed page can serve it.
     *
     * @param  int  $order_id
     * @param  int  $native_id
     * @return string
     */
    public static function thank_you_page_url($order_id, $native_id = 0)
    {
        $page_id = self::ensure_thank_you_page();
        $page = $page_id > 0 ? get_post($page_id) : null;
        $base_url = $page instanceof WP_Post && $page->post_type === 'page' && $page->post_status === 'publish'
            && empty($page->post_password)
            && has_shortcode($page->post_content, 'baha_checkout_thankyou') ? get_permalink($page_id) : '';
        if (! absint($order_id) || ! $base_url) {
            return '';
        }

        $order_id = absint($order_id);
        $native_id = absint($native_id);
        $params = [
            'baha_checkout_thank_you' => $order_id,
            'baha_checkout_receipt' => wp_create_nonce(self::receipt_action($order_id, $native_id)),
        ];
        if ($native_id > 0) {
            $params['baha_checkout_woo_order'] = $native_id;
        }

        return add_query_arg($params, remove_query_arg(['baha_checkout_thank_you', 'baha_checkout_receipt', 'baha_checkout_woo_order'], $base_url));
    }

    private static function receipt_action($order_id, $native_id)
    {
        return 'baha_checkout_receipt_'.$order_id.($native_id > 0 ? '_woo_'.$native_id : '');
    }

    public function protect_thank_you_response()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence opts out of caching; rendering verifies the receipt separately.
        if (! isset($_GET['baha_checkout_thank_you']) && ! isset($_GET['baha_checkout_receipt'])) {
            return;
        }
        if (! defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        do_action('litespeed_control_set_nocache', 'COD Scale order confirmation');
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0', true);
        header('Referrer-Policy: no-referrer', true);
        header('X-Robots-Tag: noindex, nofollow, noarchive', true);
    }

    /**
     * Enqueue frontend CSS only when shortcode is present.
     */
    /**
     * Register the checkout assets so both the shortcode and the Elementor
     * widget can depend on the same handles. Registration is idempotent.
     */
    public static function register_assets()
    {
        if (wp_style_is('baha-ecom-checkout-runtime', 'registered')) {
            return;
        }

        wp_register_style(
            'baha-ecom-checkout',
            BAHA_ECOM_BRIDGE_URL.'assets/css/checkout.css',
            [],
            BAHA_ECOM_BRIDGE_VERSION
        );
        wp_register_style(
            'baha-ecom-checkout-runtime',
            BAHA_ECOM_BRIDGE_URL.'assets/css/checkout-runtime.css',
            [],
            BAHA_ECOM_BRIDGE_VERSION
        );
        wp_register_script(
            'baha-ecom-checkout-runtime',
            BAHA_ECOM_BRIDGE_URL.'assets/js/checkout-runtime.js',
            [],
            BAHA_ECOM_BRIDGE_VERSION,
            true
        );
    }

    public static function enqueue_assets()
    {
        self::register_assets();
        wp_enqueue_style('baha-ecom-checkout');
        wp_enqueue_style('baha-ecom-checkout-runtime');
        wp_enqueue_script('baha-ecom-checkout-runtime');
    }

    /**
     * Enqueue frontend assets when the shortcode is present on the page. The
     * Elementor widget instead declares these handles via get_style_depends().
     */
    public function enqueue_frontend_assets()
    {
        self::register_assets();

        global $post;
        if (is_a($post, 'WP_Post') && (
            has_shortcode($post->post_content, 'baha_checkout_form')
            || has_shortcode($post->post_content, 'baha_checkout_thankyou')
        )) {
            self::enqueue_assets();
        }
    }

    /**
     * Dedicated receipt page shortcode. Invalid or expired receipt links never
     * disclose order information.
     *
     * @return string
     */
    public function render_thank_you_page()
    {
        if (! Baha_Ecom_Api::is_configured()) {
            return '<div class="baha-checkout-notice baha-checkout-notice--error">'
                .esc_html__('Order confirmation is temporarily unavailable.', 'cod-scale-bridge')
                .'</div>';
        }

        if (! $this->is_runtime_thank_you_request()) {
            return '<div class="baha-checkout-notice baha-checkout-notice--error">'
                .esc_html__('This order confirmation link is invalid or has expired.', 'cod-scale-bridge')
                .'</div>';
        }

        $schema = $this->get_render_schema([]);

        // Receipt validation above covers both IDs. Read only the matching native
        // order's server-issued snapshot; profile keys in the URL are never trusted.
        $order_id = absint($_GET['baha_checkout_thank_you'] ?? 0);
        $native_id = absint($_GET['baha_checkout_woo_order'] ?? 0);
        $design = function_exists('get_transient') ? get_transient(self::confirmation_design_key($order_id)) : null;
        $native_order = $native_id && function_exists('wc_get_order') ? wc_get_order($native_id) : null;
        if ($native_order instanceof WC_Order && absint($native_order->get_meta('_baha_laravel_order_id')) === $order_id) {
            $native_design = $native_order->get_meta('_baha_confirmation_design');
            if (is_array($native_design)) {
                $design = $native_design;
            }
        }
        if (is_array($design) && ($design['schema'] ?? null) === 1) {
            $schema['messages'] = array_replace($schema['messages'] ?? [], (array) ($design['messages'] ?? []));
            $schema['behavior'] = array_replace($schema['behavior'] ?? [], (array) ($design['behavior'] ?? []));
        }

        return $this->render_thank_you_content($schema);
    }

    public static function remember_confirmation_design($order_id, array $design)
    {
        if (absint($order_id) > 0 && ($design['schema'] ?? null) === 1 && function_exists('set_transient')) {
            $key = self::confirmation_design_key($order_id);
            if (get_transient($key) === false) {
                // Covers the receipt nonce lifetime, including sites without a Woo mirror.
                // No customer data or secret is stored in the snapshot.
                set_transient($key, $design, 172800);
            }
        }
    }

    private static function confirmation_design_key($order_id)
    {
        return 'baha_confirmation_'.hash('sha256', (string) get_option('baha_ecom_api_key', '').'|'.absint($order_id));
    }

    /**
     * Render the checkout form shortcode.
     *
     * @return string HTML output.
     */
    public function render_form($atts = [])
    {
        // Check if plugin is configured
        if (! Baha_Ecom_Api::is_configured()) {
            return '<div class="baha-checkout-notice baha-checkout-notice--error">'
                 .esc_html__('Checkout is temporarily unavailable. Please contact the store owner.', 'cod-scale-bridge')
                 .'</div>';
        }

        $schema = $this->get_render_schema($atts);
        $debug_comment = $this->debug_comment($schema);

        if ($this->is_runtime_thank_you_request()) {
            return $debug_comment.$this->render_thank_you_content($schema);
        }

        if (! empty($schema['store_checkout_deferred'])) {
            return $debug_comment.'<div class="baha-checkout-notice baha-checkout-notice--error">'
                .esc_html($this->store_checkout_deferred_message($schema))
                .'</div>';
        }

        // Handle form submission
        $result = $this->handle_submission($schema);

        ob_start();

        echo $debug_comment; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

        // Show result message
        if ($result) {
            $class = $result['success'] ? 'baha-checkout-notice--success' : 'baha-checkout-notice--error';
            $message = $result['message'];

            if ($result['success'] && ! empty($schema['messages']['success_message'])) {
                $message = $schema['messages']['success_message'];
            }

            echo '<div class="baha-checkout-notice '.esc_attr($class).'">';
            echo esc_html($message);
            echo '</div>';

            // If success, show thank-you instead of form
            if ($result['success']) {
                $this->output_pixel_conversion_script($schema, $result['data']['pixel'] ?? null, $result['data'] ?? []);

                echo '<div class="baha-checkout-thankyou baha-digital-thankyou" style="'.esc_attr($this->checkout_style_vars($schema)).'">';
                echo '<span class="baha-thankyou-mark" aria-hidden="true">✓</span>';
                echo '<h3>'.esc_html($schema['messages']['thank_you_title']).'</h3>';
                echo '<p>'.esc_html($schema['messages']['thank_you_message']).'</p>';
                echo '<div class="baha-thankyou-summary">';
                echo '<span>'.esc_html__('Order confirmed', 'cod-scale-bridge').'</span>';
                echo '<strong>'.esc_html($schema['product']['name'] ?? __('Your order', 'cod-scale-bridge')).'</strong>';
                echo '</div>';
                $this->output_whatsapp_cta($schema, $result['data'] ?? []);
                echo '</div>';

                return ob_get_clean();
            }
        }

        // Render form
        $this->output_form_html($schema);

        return ob_get_clean();
    }

    /**
     * Get a render-safe schema with hardcoded defaults as a fallback.
     *
     * @return array
     */
    private function get_render_schema($atts = [])
    {
        $context = $this->checkout_schema_context($atts);
        $remote_schema = Baha_Ecom_Api::get_checkout_schema($context);

        if (! is_array($remote_schema)) {
            $schema = $this->default_render_schema();
            $schema = $this->apply_schema_context($schema, $context);
            $schema['debug'] = $this->schema_debug($context);

            return $schema;
        }

        $schema = $this->normalize_remote_schema($remote_schema);
        $schema = $this->apply_schema_context($schema, $context);
        $schema['debug'] = $this->schema_debug($context);

        return $schema;
    }

    /**
     * Keep immutable landing-page identity inside the canonical runtime so
     * attribution works even when no ad pixel is configured.
     */
    private function apply_schema_context($schema, $context)
    {
        $landing_page_uuid = sanitize_key((string) ($context['landing_page_uuid'] ?? ''));
        if ($landing_page_uuid === '') {
            return $schema;
        }

        $schema['runtime'] = is_array($schema['runtime'] ?? null) ? $schema['runtime'] : [];
        $schema['runtime']['landingPageUuid'] = $landing_page_uuid;
        $schema['runtime']['landing_page_uuid'] = $landing_page_uuid;

        return $schema;
    }

    private function is_runtime_thank_you_request()
    {
        $order_id = absint($_GET['baha_checkout_thank_you'] ?? 0);
        $native_id = absint($_GET['baha_checkout_woo_order'] ?? 0);
        $raw_receipt = $_GET['baha_checkout_receipt'] ?? '';
        $receipt = is_string($raw_receipt) ? sanitize_text_field(wp_unslash($raw_receipt)) : '';

        return $order_id > 0 && $receipt !== '' && (bool) wp_verify_nonce($receipt, self::receipt_action($order_id, $native_id));
    }

    /**
     * @param  array  $schema
     * @return string
     */
    private function render_thank_you_content($schema)
    {
        $thank_you = is_array($schema['behavior']['thank_you'] ?? null) ? $schema['behavior']['thank_you'] : [];
        $show_summary = ! array_key_exists('show_summary', $thank_you) || ! empty($thank_you['show_summary']);

        ob_start();
        echo '<div class="baha-thankyou-page-shell" style="'.esc_attr($this->thank_you_page_style_vars($schema)).'">';
        echo '<div class="baha-checkout-thankyou baha-digital-thankyou" style="'.esc_attr($this->thank_you_style_vars($schema)).'">';
        echo '<span class="baha-thankyou-mark" aria-hidden="true">&#10003;</span>';
        echo '<h3>'.esc_html($schema['messages']['thank_you_title']).'</h3>';
        echo '<p>'.esc_html($schema['messages']['thank_you_message']).'</p>';
        if ($show_summary) {
            echo '<div class="baha-thankyou-summary"><span>'.esc_html__('Order confirmed', 'cod-scale-bridge').'</span>';
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Both IDs were verified by is_runtime_thank_you_request().
            $order_id = absint($_GET['baha_checkout_thank_you'] ?? 0);
            $native_id = absint($_GET['baha_checkout_woo_order'] ?? 0);
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            $native_order = $native_id && function_exists('wc_get_order') ? wc_get_order($native_id) : null;
            if ($native_order instanceof WC_Order && absint($native_order->get_meta('_baha_laravel_order_id')) === $order_id) {
                echo '<strong>#'.esc_html($native_order->get_order_number()).'</strong>';
                echo '<span>'.wp_kses_post(wc_price($native_order->get_total(), ['currency' => $native_order->get_currency()])).'</span>';
            } else {
                echo '<strong>#'.esc_html($order_id).'</strong>';
            }
            echo '</div>';
        }
        $this->output_whatsapp_cta($schema, []);
        $this->output_thank_you_products($thank_you);
        echo '</div>';
        echo '</div>';

        return ob_get_clean();
    }

    /**
     * Render safe WooCommerce recommendations using the canonical-to-remote
     * product mapping already maintained by the bridge sync.
     *
     * @param  array  $thank_you
     */
    private function output_thank_you_products($thank_you)
    {
        if (empty($thank_you['show_products']) || ! function_exists('wc_get_product')) {
            return;
        }

        $limit = max(1, min(12, absint($thank_you['products_count'] ?? 4)));
        $requested_ids = array_values(array_filter(array_map('absint', (array) ($thank_you['product_ids'] ?? []))));
        $external_ids = [];

        if ($requested_ids !== []) {
            $mappings = get_option('baha_ecom_product_mappings', []);
            $mappings = is_array($mappings) ? $mappings : [];
            foreach ($requested_ids as $baha_product_id) {
                $external_id = absint($mappings[(string) $baha_product_id]['external_product_id'] ?? 0);
                if ($external_id > 0) {
                    $external_ids[] = $external_id;
                }
            }
        } elseif (function_exists('wc_get_products')) {
            $external_ids = array_map('absint', (array) wc_get_products([
                'status' => 'publish',
                'limit' => $limit,
                'orderby' => 'date',
                'order' => 'DESC',
                'return' => 'ids',
            ]));
        }

        $products = [];
        foreach (array_slice(array_values(array_unique(array_filter($external_ids))), 0, $limit) as $external_id) {
            $product = wc_get_product($external_id);
            if ($product && method_exists($product, 'is_visible') && $product->is_visible()) {
                $products[] = $product;
            }
        }

        if ($products === []) {
            return;
        }

        echo '<section class="baha-thankyou-products" aria-labelledby="baha-thankyou-products-title">';
        echo '<h4 id="baha-thankyou-products-title">'.esc_html__('You may also like', 'cod-scale-bridge').'</h4>';
        echo '<div class="baha-thankyou-products-grid">';
        foreach ($products as $product) {
            $product_url = get_permalink($product->get_id());
            echo '<a class="baha-thankyou-product" href="'.esc_url($product_url).'">';
            echo wp_kses_post($product->get_image('woocommerce_thumbnail'));
            echo '<strong>'.esc_html($product->get_name()).'</strong>';
            echo '<span>'.wp_kses_post($product->get_price_html()).'</span>';
            echo '</a>';
        }
        echo '</div></section>';
    }

    /**
     * Normalize the SaaS schema into the small shape this bridge can render.
     *
     * @param  array  $remote_schema
     * @return array
     */
    private function normalize_remote_schema($remote_schema)
    {
        $defaults = $this->default_render_schema();
        $checkout = $remote_schema['data']['checkout'] ?? null;

        if (! is_array($checkout)) {
            return $defaults;
        }

        $messages = isset($checkout['messages']) && is_array($checkout['messages']) ? $checkout['messages'] : [];
        $theme = isset($checkout['theme']) && is_array($checkout['theme']) ? $checkout['theme'] : [];
        $shipping_methods = isset($checkout['shipping_methods']) && is_array($checkout['shipping_methods']) ? $checkout['shipping_methods'] : [];
        $whatsapp = isset($checkout['whatsapp']) && is_array($checkout['whatsapp']) ? $checkout['whatsapp'] : [];
        $behavior = isset($checkout['behavior']) && is_array($checkout['behavior']) ? $checkout['behavior'] : [];
        $digital_spa = isset($checkout['digital_spa']) && is_array($checkout['digital_spa']) ? $checkout['digital_spa'] : [];
        $schema = $defaults;

        $schema['title'] = ! empty($checkout['title'])
            ? sanitize_text_field($checkout['title'])
            : $schema['title'];

        $schema['button_text'] = ! empty($messages['button_text'])
            ? sanitize_text_field($messages['button_text'])
            : $schema['button_text'];

        $schema['primary_color'] = $this->sanitize_color($theme['primary_color'] ?? '', $schema['primary_color']);
        $schema['theme']['primary_color'] = $schema['primary_color'];

        foreach (['button_color', 'button_text_color', 'background_color', 'text_color', 'border_color'] as $theme_key) {
            if (! empty($theme[$theme_key])) {
                $schema['theme'][$theme_key] = $this->sanitize_color($theme[$theme_key], $schema['theme'][$theme_key]);
            }
        }

        foreach (['radius', 'layout', 'direction', 'language'] as $theme_key) {
            if (! empty($theme[$theme_key])) {
                $schema['theme'][$theme_key] = sanitize_text_field((string) $theme[$theme_key]);
            }
        }

        foreach ($schema['messages'] as $key => $default) {
            if (! empty($messages[$key])) {
                $schema['messages'][$key] = sanitize_text_field($messages[$key]);
            }
        }

        $schema['shipping_methods'] = $this->normalize_schema_shipping_methods($shipping_methods, $schema['shipping_methods']);
        $schema['whatsapp'] = $this->normalize_schema_whatsapp($whatsapp, $schema['whatsapp']);
        $schema['behavior'] = $this->normalize_schema_behavior($behavior, $schema['behavior']);
        $schema['adapter'] = $this->normalize_schema_adapter($remote_schema['data']['adapter'] ?? null, $schema['adapter']);
        $schema['order_mirroring'] = $this->normalize_schema_order_mirroring(
            $checkout['order_mirroring'] ?? ($schema['adapter']['order_mirroring'] ?? null),
            $schema['order_mirroring']
        );

        foreach (['uploads', 'upsells', 'variations_ui', 'product_forms', 'shipping_rates'] as $digital_spa_key) {
            if (isset($checkout[$digital_spa_key]) && is_array($checkout[$digital_spa_key])) {
                $digital_spa[$digital_spa_key] = $checkout[$digital_spa_key];
            }
        }

        if (isset($behavior['digital_spa']) && is_array($behavior['digital_spa'])) {
            $digital_spa = array_replace_recursive($behavior['digital_spa'], $digital_spa);
        }

        $schema['digital_spa'] = $this->normalize_schema_digital_spa($digital_spa, $schema['digital_spa']);
        $schema['uploads'] = $schema['digital_spa']['uploads'];
        $schema['upsells'] = $schema['digital_spa']['upsells'];
        $schema['variations_ui'] = $schema['digital_spa']['variations_ui'];
        $schema['product_forms'] = $schema['digital_spa']['product_forms'];
        $schema['shipping_rates'] = $schema['digital_spa']['shipping_rates'];
        $schema['runtime'] = isset($checkout['runtime']) && is_array($checkout['runtime'])
            ? $checkout['runtime']
            : [];

        if (! empty($checkout['sections']) && is_array($checkout['sections'])) {
            foreach ($checkout['sections'] as $section) {
                if (! is_array($section)) {
                    continue;
                }

                if (! empty($section['key']) && isset($schema['section_titles'][$section['key']]) && ! empty($section['title'])) {
                    $schema['section_titles'][$section['key']] = sanitize_text_field($section['title']);
                }

                if (empty($section['fields']) || ! is_array($section['fields'])) {
                    continue;
                }

                foreach ($section['fields'] as $field) {
                    if (! is_array($field) || empty($field['key']) || ! isset($schema['fields'][$field['key']])) {
                        continue;
                    }

                    $key = $field['key'];

                    if (isset($field['label']) && $field['label'] !== '') {
                        $schema['fields'][$key]['label'] = sanitize_text_field($field['label']);
                    }

                    if (isset($field['placeholder'])) {
                        $schema['fields'][$key]['placeholder'] = sanitize_text_field($field['placeholder']);
                    }

                    if (array_key_exists('visible', $field)) {
                        $schema['fields'][$key]['visible'] = (bool) $field['visible'];
                    }

                    if (array_key_exists('required', $field)) {
                        $schema['fields'][$key]['required'] = (bool) $field['required'];
                    }
                }
            }
        }

        // Preserve current order submission behavior for fields the API requires today.
        foreach (['customer_name', 'customer_phone'] as $required_key) {
            $schema['fields'][$required_key]['visible'] = true;
            $schema['fields'][$required_key]['required'] = true;
        }

        $schema['product'] = $this->normalize_schema_product($checkout['product'] ?? null);
        $schema['pixel'] = $this->normalize_schema_pixel($checkout['pixel'] ?? null);
        $schema['placement_mode'] = ! empty($checkout['placement_mode'])
            ? sanitize_key($checkout['placement_mode'])
            : $schema['placement_mode'];
        $schema['product_selection_mode'] = ! empty($checkout['product_selection_mode'])
            ? sanitize_key($checkout['product_selection_mode'])
            : $schema['product_selection_mode'];
        $schema['manual_product_allowed'] = array_key_exists('manual_product_allowed', $checkout)
            ? (bool) $checkout['manual_product_allowed']
            : empty($schema['product']);
        $schema['fallback_reason'] = ! empty($checkout['fallback_reason'])
            ? sanitize_key($checkout['fallback_reason'])
            : null;
        $schema['store_checkout_deferred'] = ! empty($checkout['store_checkout_deferred']);
        $schema['product_resolution'] = is_array($checkout['product_resolution'] ?? null) ? $checkout['product_resolution'] : [
            'status' => 'not_requested',
        ];
        $schema['fallback'] = is_array($checkout['fallback'] ?? null) ? $checkout['fallback'] : [
            'manual_product' => $schema['manual_product_allowed'],
        ];

        return $schema;
    }

    /**
     * Current hardcoded form behavior, used whenever SaaS schema is unavailable.
     *
     * @return array
     */
    private function default_render_schema()
    {
        $digital_spa = $this->default_digital_spa_schema();

        return [
            'title' => __('Order Form (Cash on Delivery)', 'cod-scale-bridge'),
            'button_text' => __('Place Order', 'cod-scale-bridge'),
            'primary_color' => '#2b6cb0',
            'theme' => [
                'primary_color' => '#2b6cb0',
                'button_color' => '#2b6cb0',
                'button_text_color' => '#ffffff',
                'background_color' => '#ffffff',
                'text_color' => '#1a202c',
                'border_color' => '#e2e8f0',
                'radius' => 'medium',
                'layout' => 'stacked',
                'direction' => 'ltr',
                'language' => 'en',
            ],
            'section_titles' => [
                'customer' => __('Your Information', 'cod-scale-bridge'),
                'delivery' => __('Delivery Address', 'cod-scale-bridge'),
                'product' => __('Product', 'cod-scale-bridge'),
            ],
            'messages' => [
                'success_message' => __('Order created successfully!', 'cod-scale-bridge'),
                'thank_you_title' => __('Thank you for your order!', 'cod-scale-bridge'),
                'thank_you_message' => __('We will contact you shortly to confirm delivery.', 'cod-scale-bridge'),
                'processing_text' => __('Processing...', 'cod-scale-bridge'),
                'price_changed_message' => __('The product price changed. Please refresh the page and review the total before ordering.', 'cod-scale-bridge'),
                'rate_limited_message' => __('Too many attempts. Please wait a moment and try again.', 'cod-scale-bridge'),
                'network_error_message' => __('Your order was not confirmed. Please check your connection and try again.', 'cod-scale-bridge'),
                'fraud_blocked_message' => __('We could not accept this order. Please contact the store owner.', 'cod-scale-bridge'),
                'unavailable_message' => __('Checkout is temporarily unavailable.', 'cod-scale-bridge'),
            ],
            'fields' => [
                'customer_name' => [
                    'label' => __('Full Name', 'cod-scale-bridge'),
                    'placeholder' => '',
                    'visible' => true,
                    'required' => true,
                ],
                'customer_phone' => [
                    'label' => __('Phone Number', 'cod-scale-bridge'),
                    'placeholder' => '05XXXXXXXX',
                    'visible' => true,
                    'required' => true,
                ],
                'customer_email' => [
                    'label' => __('Email', 'cod-scale-bridge'),
                    'placeholder' => '',
                    'visible' => false,
                    'required' => false,
                ],
                'wilaya' => [
                    'label' => __('Wilaya', 'cod-scale-bridge'),
                    'placeholder' => '',
                    'visible' => true,
                    'required' => false,
                ],
                'commune' => [
                    'label' => __('Commune', 'cod-scale-bridge'),
                    'placeholder' => '',
                    'visible' => true,
                    'required' => false,
                ],
                'address' => [
                    'label' => __('Full Address', 'cod-scale-bridge'),
                    'placeholder' => '',
                    'visible' => true,
                    'required' => false,
                ],
                'notes' => [
                    'label' => __('Notes', 'cod-scale-bridge'),
                    'placeholder' => '',
                    'visible' => false,
                    'required' => false,
                ],
            ],
            'placement_mode' => 'manual_shortcode',
            'product_selection_mode' => 'manual_fallback',
            'manual_product_allowed' => true,
            'fallback_reason' => 'product_not_requested',
            'store_checkout_deferred' => false,
            'product' => null,
            'shipping_methods' => [
                'enabled' => false,
                'methods' => [
                    ['key' => 'home', 'type' => 'home', 'label' => __('Home delivery', 'cod-scale-bridge'), 'visible' => true, 'fee' => 0, 'courier' => '', 'courier_logo_url' => '', 'requires_commune' => true, 'pickup_enabled' => false, 'sort' => 10],
                    ['key' => 'desk', 'type' => 'desk', 'label' => __('Stop desk', 'cod-scale-bridge'), 'visible' => true, 'fee' => 0, 'courier' => '', 'courier_logo_url' => '', 'requires_commune' => true, 'pickup_enabled' => true, 'sort' => 20],
                ],
            ],
            'whatsapp' => [
                'enabled' => false,
                'phone' => '',
                'button_label' => __('Contact us on WhatsApp', 'cod-scale-bridge'),
                'message_template' => __('Hello, I want to ask about my order.', 'cod-scale-bridge'),
            ],
            'behavior' => [
                'show_quantity' => true,
                'show_unit_price' => true,
                'show_total' => true,
                'allow_manual_fallback' => true,
                'quantity_min' => 1,
                'quantity_max' => 99,
                'success_display' => 'inline',
                'success_redirect_url' => '',
                'thank_you' => [
                    'show_summary' => true,
                    'show_products' => false,
                    'products_count' => 4,
                    'product_ids' => [],
                    'background_color' => '#f8fafc',
                    'text_color' => '#0f172a',
                    'accent_color' => '#f59e0b',
                    'card_background_color' => '#ffffff',
                    'border_color' => '#e2e8f0',
                ],
            ],
            'product_resolution' => [
                'status' => 'not_requested',
            ],
            'fallback' => [
                'manual_product' => true,
            ],
            'pixel' => [
                'enabled' => false,
                'platform' => 'facebook',
                'pixel_id' => '',
                'conversion_strategy' => 'standard_purchase_on_order',
                'browser_events_enabled' => false,
                'consent_mode' => 'disabled',
                'events' => [
                    'view_content' => [
                        'name' => 'ViewContent',
                        'event_id' => '',
                        'enabled' => false,
                    ],
                    'initiate_checkout' => [
                        'name' => 'InitiateCheckout',
                        'event_id' => '',
                        'enabled' => false,
                    ],
                    'lead' => [
                        'name' => 'Lead',
                        'event_id' => '',
                        'enabled' => false,
                    ],
                    'purchase' => [
                        'name' => 'Purchase',
                        'event_id' => '',
                        'enabled' => false,
                    ],
                ],
                'content' => null,
                'platforms' => [
                    'facebook' => [
                        'enabled' => false,
                        'platform' => 'facebook',
                        'pixel_id' => '',
                        'conversion_strategy' => 'standard_purchase_on_order',
                        'browser_events_enabled' => false,
                        'server_events_enabled' => false,
                        'events' => [
                            'view_content' => ['name' => 'ViewContent', 'event_id' => '', 'enabled' => false],
                            'initiate_checkout' => ['name' => 'InitiateCheckout', 'event_id' => '', 'enabled' => false],
                            'lead' => ['name' => 'Lead', 'event_id' => '', 'enabled' => false],
                            'purchase' => ['name' => 'Purchase', 'event_id' => '', 'enabled' => false],
                        ],
                        'content' => null,
                    ],
                    'tiktok' => [
                        'enabled' => false,
                        'platform' => 'tiktok',
                        'pixel_id' => '',
                        'conversion_strategy' => 'standard_purchase_on_order',
                        'browser_events_enabled' => false,
                        'server_events_enabled' => false,
                        'events' => [
                            'view_content' => ['name' => 'ViewContent', 'event_id' => '', 'enabled' => false],
                            'initiate_checkout' => ['name' => 'InitiateCheckout', 'event_id' => '', 'enabled' => false],
                            'lead' => ['name' => 'Lead', 'event_id' => '', 'enabled' => false],
                            'purchase' => ['name' => 'Purchase', 'event_id' => '', 'enabled' => false],
                        ],
                        'content' => null,
                    ],
                    'google_ads' => [
                        'enabled' => false,
                        'platform' => 'google_ads',
                        'conversion_id' => '',
                        'purchase_conversion_label' => '',
                        'lead_conversion_label' => '',
                        'conversion_strategy' => 'standard_purchase_on_order',
                        'browser_events_enabled' => false,
                        'server_events_enabled' => false,
                        'events' => [
                            'lead' => ['name' => 'Lead', 'provider_event_name' => 'conversion', 'event_id' => '', 'enabled' => false],
                            'purchase' => ['name' => 'Purchase', 'provider_event_name' => 'conversion', 'event_id' => '', 'enabled' => false],
                        ],
                        'content' => null,
                    ],
                    'ga4' => [
                        'enabled' => false,
                        'platform' => 'ga4',
                        'measurement_id' => '',
                        'conversion_strategy' => 'standard_purchase_on_order',
                        'browser_events_enabled' => false,
                        'server_events_enabled' => false,
                        'events' => [
                            'view_content' => ['name' => 'view_item', 'provider_event_name' => 'view_item', 'event_id' => '', 'enabled' => false],
                            'initiate_checkout' => ['name' => 'begin_checkout', 'provider_event_name' => 'begin_checkout', 'event_id' => '', 'enabled' => false],
                            'lead' => ['name' => 'generate_lead', 'provider_event_name' => 'generate_lead', 'event_id' => '', 'enabled' => false],
                            'purchase' => ['name' => 'purchase', 'provider_event_name' => 'purchase', 'event_id' => '', 'enabled' => false],
                        ],
                        'content' => null,
                    ],
                    'snapchat' => [
                        'enabled' => false,
                        'platform' => 'snapchat',
                        'pixel_id' => '',
                        'conversion_strategy' => 'standard_purchase_on_order',
                        'browser_events_enabled' => false,
                        'server_events_enabled' => false,
                        'future_server_events_enabled' => false,
                        'future_capi_configured' => false,
                        'events' => [
                            'view_content' => ['name' => 'VIEW_CONTENT', 'provider_event_name' => 'VIEW_CONTENT', 'event_id' => '', 'enabled' => false],
                            'initiate_checkout' => ['name' => 'START_CHECKOUT', 'provider_event_name' => 'START_CHECKOUT', 'event_id' => '', 'enabled' => false],
                            'lead' => ['name' => 'SIGN_UP', 'provider_event_name' => 'SIGN_UP', 'event_id' => '', 'enabled' => false],
                            'purchase' => ['name' => 'PURCHASE', 'provider_event_name' => 'PURCHASE', 'event_id' => '', 'enabled' => false],
                        ],
                        'content' => null,
                    ],
                ],
            ],
            'digital_spa' => $digital_spa,
            'uploads' => $digital_spa['uploads'],
            'upsells' => $digital_spa['upsells'],
            'variations_ui' => $digital_spa['variations_ui'],
            'product_forms' => $digital_spa['product_forms'],
            'shipping_rates' => $digital_spa['shipping_rates'],
            'adapter' => [
                'platform' => null,
                'kind' => 'tenant_fallback',
                'store' => null,
                'order_mirroring' => [
                    'enabled' => false,
                    'direction' => 'laravel_to_woocommerce',
                    'target' => null,
                    'supports_toggle' => false,
                    'updated_at' => null,
                ],
            ],
            'order_mirroring' => [
                'enabled' => false,
                'direction' => 'laravel_to_woocommerce',
                'target' => null,
                'supports_toggle' => false,
                'updated_at' => null,
            ],
            'debug' => [],
        ];
    }

    /**
     * Defaults mirror the Laravel Digital SPA settings payload.
     *
     * @return array
     */
    private function default_digital_spa_schema()
    {
        return [
            'uploads' => [
                'enabled' => false,
                'required' => false,
                'field_label' => __('Upload files', 'cod-scale-bridge'),
                'help_text' => __('Attach customization files, proof images, or order notes.', 'cod-scale-bridge'),
                'max_files' => 3,
                'max_file_size_mb' => 5,
                'allowed_types' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
            ],
            'upsells' => [
                'enabled' => false,
                'shipping_discount_cap' => null,
                'offers' => [],
            ],
            'variations_ui' => [
                'enabled' => true,
                'show_color_swatches' => true,
                'show_size_buttons' => true,
                'show_variant_images' => true,
                'show_stock' => true,
                'show_price_change' => true,
                'require_selection' => true,
                'variation_position' => 'top',
            ],
            'product_forms' => [
                'enabled' => false,
                'profiles' => [],
            ],
            'shipping_rates' => [
                'enabled' => false,
                'source' => 'merchant',
                'courier' => '',
                'courier_logo_url' => '',
                'rates' => [],
            ],
        ];
    }

    /**
     * Build optional product context for the SaaS checkout schema request.
     *
     * @param  array  $atts
     * @return array
     */
    private function checkout_schema_context($atts)
    {
        $atts = shortcode_atts([
            'mode' => 'auto',
            'product_id' => '',
            'external_product_id' => '',
            'external_variant_id' => '',
            'baha_product_id' => '',
            'baha_product_variant_id' => '',
            'landing_page_uuid' => '',
        ], (array) $atts, 'baha_checkout_form');

        $placement_mode = $this->normalize_placement_mode($atts['mode']);
        $explicit_external_product_id = '';
        $explicit_baha_product_id = '';
        $explicit_external_variant_id = '';
        $explicit_baha_product_variant_id = '';

        if (! empty($atts['external_product_id'])) {
            $explicit_external_product_id = $this->clean_shortcode_id($atts['external_product_id']);
        } elseif (! empty($atts['product_id'])) {
            $explicit_external_product_id = $this->clean_shortcode_id($atts['product_id']);
        }

        if (! empty($atts['baha_product_id'])) {
            $explicit_baha_product_id = $this->clean_shortcode_id($atts['baha_product_id']);
        }

        if (! empty($atts['external_variant_id'])) {
            $explicit_external_variant_id = $this->clean_shortcode_id($atts['external_variant_id']);
        }

        if (! empty($atts['baha_product_variant_id'])) {
            $explicit_baha_product_variant_id = $this->clean_shortcode_id($atts['baha_product_variant_id']);
        }

        $has_explicit_product = $explicit_external_product_id !== '' || $explicit_baha_product_id !== '';
        $detected_external_product_id = '';

        if (
            ! $has_explicit_product
            && in_array($placement_mode, ['auto', 'product_page'], true)
            && function_exists('is_product')
            && is_product()
            && function_exists('wc_get_product')
        ) {
            $product_id = get_the_ID();
            $product = $product_id ? wc_get_product($product_id) : null;

            if ($product) {
                $detected_external_product_id = (string) $product->get_id();
            }
        }

        if ($placement_mode === 'auto') {
            $placement_mode = $has_explicit_product
                ? 'inline_checkout'
                : ($detected_external_product_id !== ''
                ? 'product_page'
                : 'auto');
        }

        $context = [
            'placement_mode' => $placement_mode,
        ];

        $landing_page_uuid = sanitize_key((string) ($atts['landing_page_uuid'] ?? ''));
        if ($landing_page_uuid !== '') {
            $context['landing_page_uuid'] = $landing_page_uuid;
        }

        if ($explicit_baha_product_id !== '') {
            $context['baha_product_id'] = $explicit_baha_product_id;
        } elseif ($explicit_external_product_id !== '') {
            $context['external_product_id'] = $explicit_external_product_id;
        } elseif ($detected_external_product_id !== '') {
            $context['external_product_id'] = $detected_external_product_id;
        }

        if ($explicit_baha_product_variant_id !== '') {
            $context['baha_product_variant_id'] = $explicit_baha_product_variant_id;
        } elseif ($explicit_external_variant_id !== '') {
            $context['external_variant_id'] = $explicit_external_variant_id;
        }

        return $context;
    }

    /**
     * Normalize shortcode placement aliases.
     *
     * @param  string  $mode
     * @return string
     */
    private function normalize_placement_mode($mode)
    {
        $mode = sanitize_key((string) $mode);

        if ($mode === '' || $mode === 'auto') {
            return 'auto';
        }

        $aliases = [
            'inline' => 'inline_checkout',
            'manual' => 'manual_shortcode',
            'store' => 'store_checkout',
            'cart' => 'store_checkout',
        ];

        $mode = $aliases[$mode] ?? $mode;

        return in_array($mode, ['product_page', 'inline_checkout', 'store_checkout', 'manual_shortcode'], true)
            ? $mode
            : 'auto';
    }

    /**
     * Normalize shortcode ID values, including smart quotes pasted from editors.
     *
     * @param  mixed  $value
     * @return string
     */
    private function clean_shortcode_id($value)
    {
        $value = html_entity_decode((string) $value, ENT_QUOTES, get_bloginfo('charset') ?: 'UTF-8');
        $value = trim($value);
        $value = trim($value, "\"'“”„‟‹›«»′″` \t\n\r\0\x0B");

        return sanitize_text_field($value);
    }

    /**
     * @param  mixed  $product
     * @return array|null
     */
    private function normalize_schema_product($product)
    {
        if (! is_array($product) || empty($product['id']) || empty($product['name'])) {
            return null;
        }

        $normalized = [
            'id' => absint($product['id']),
            'name' => sanitize_text_field($product['name']),
            'sku' => isset($product['sku']) ? sanitize_text_field((string) $product['sku']) : '',
            'type' => isset($product['type']) ? sanitize_text_field((string) $product['type']) : 'simple',
            'short_description' => isset($product['short_description']) ? sanitize_text_field((string) $product['short_description']) : '',
            'image_url' => isset($product['image_url']) ? esc_url_raw((string) $product['image_url']) : '',
            'currency' => isset($product['currency']) ? sanitize_text_field((string) $product['currency']) : 'DZD',
            'price' => isset($product['price']) ? (float) $product['price'] : 0,
            'compare_at_price' => isset($product['compare_at_price']) ? (float) $product['compare_at_price'] : 0,
            'stock' => $this->normalize_stock_payload($product['stock'] ?? null),
            'options' => [],
            'variants' => [],
            'selection' => is_array($product['selection'] ?? null) ? $product['selection'] : [],
        ];

        foreach (($product['options'] ?? []) as $option) {
            if (! is_array($option) || empty($option['name'])) {
                continue;
            }

            $normalized['options'][] = [
                'name' => sanitize_text_field($option['name']),
                'values' => array_map('sanitize_text_field', (array) ($option['values'] ?? [])),
            ];
        }

        foreach (($product['variants'] ?? []) as $variant) {
            if (! is_array($variant) || empty($variant['id'])) {
                continue;
            }

            $normalized['variants'][] = [
                'id' => absint($variant['id']),
                'name' => isset($variant['name']) ? sanitize_text_field((string) $variant['name']) : '',
                'sku' => isset($variant['sku']) ? sanitize_text_field((string) $variant['sku']) : '',
                'image_url' => isset($variant['image_url']) ? esc_url_raw((string) $variant['image_url']) : '',
                'currency' => isset($variant['currency']) ? sanitize_text_field((string) $variant['currency']) : $normalized['currency'],
                'price' => isset($variant['price']) ? (float) $variant['price'] : $normalized['price'],
                'compare_at_price' => isset($variant['compare_at_price']) ? (float) $variant['compare_at_price'] : 0,
                'is_default' => ! empty($variant['is_default']),
                'stock' => $this->normalize_stock_payload($variant['stock'] ?? null),
                'options' => $this->sanitize_keyed_text_array((array) ($variant['options'] ?? [])),
            ];
        }

        return $normalized;
    }

    /**
     * @param  mixed  $shipping_methods
     * @param  array  $defaults
     * @return array
     */
    private function normalize_schema_adapter($adapter, $defaults)
    {
        if (! is_array($adapter)) {
            return $defaults;
        }

        $store = is_array($adapter['store'] ?? null) ? $adapter['store'] : null;

        return [
            'platform' => sanitize_key((string) ($adapter['platform'] ?? $defaults['platform'] ?? '')),
            'kind' => sanitize_key((string) ($adapter['kind'] ?? $defaults['kind'] ?? '')),
            'store' => $store ? [
                'id' => isset($store['id']) ? absint($store['id']) : null,
                'name' => sanitize_text_field((string) ($store['name'] ?? '')),
                'domain' => sanitize_text_field((string) ($store['domain'] ?? '')),
                'status' => sanitize_key((string) ($store['status'] ?? '')),
            ] : null,
            'order_mirroring' => $this->normalize_schema_order_mirroring($adapter['order_mirroring'] ?? null, $defaults['order_mirroring'] ?? []),
        ];
    }

    /**
     * @param  mixed  $order_mirroring
     * @param  array  $defaults
     * @return array
     */
    private function normalize_schema_order_mirroring($order_mirroring, $defaults)
    {
        $defaults = array_replace([
            'enabled' => false,
            'direction' => 'laravel_to_woocommerce',
            'target' => null,
            'supports_toggle' => false,
            'updated_at' => null,
        ], is_array($defaults) ? $defaults : []);

        if (! is_array($order_mirroring)) {
            return $defaults;
        }

        return [
            'enabled' => ! empty($order_mirroring['enabled']),
            'direction' => sanitize_key((string) ($order_mirroring['direction'] ?? $defaults['direction'])),
            'target' => sanitize_key((string) ($order_mirroring['target'] ?? $defaults['target'])),
            'supports_toggle' => ! empty($order_mirroring['supports_toggle']),
            'updated_at' => sanitize_text_field((string) ($order_mirroring['updated_at'] ?? '')),
        ];
    }

    /**
     * @param  mixed  $shipping_methods
     * @param  array  $defaults
     * @return array
     */
    private function normalize_schema_shipping_methods($shipping_methods, $defaults)
    {
        if (! is_array($shipping_methods)) {
            return $defaults;
        }

        $normalized = $defaults;
        $normalized['enabled'] = ! empty($shipping_methods['enabled']);
        $normalized['methods'] = [];

        foreach ((array) ($shipping_methods['methods'] ?? []) as $method) {
            if (! is_array($method)) {
                continue;
            }

            $key = sanitize_key((string) ($method['key'] ?? ''));

            if ($key === '') {
                continue;
            }

            $normalized['methods'][] = [
                'key' => $key,
                'type' => sanitize_key((string) ($method['type'] ?? $key)),
                'label' => sanitize_text_field((string) ($method['label'] ?? ucfirst(str_replace('_', ' ', $key)))),
                'description' => sanitize_text_field((string) ($method['description'] ?? '')),
                'visible' => array_key_exists('visible', $method) ? (bool) $method['visible'] : true,
                'fee' => isset($method['fee']) ? max(0, (float) $method['fee']) : (isset($method['price']) ? max(0, (float) $method['price']) : 0),
                'courier' => sanitize_text_field((string) ($method['courier'] ?? '')),
                'courier_logo_url' => isset($method['courier_logo_url']) ? esc_url_raw((string) $method['courier_logo_url']) : '',
                'requires_commune' => array_key_exists('requires_commune', $method) ? (bool) $method['requires_commune'] : true,
                'pickup_enabled' => ! empty($method['pickup_enabled']),
                'sort' => isset($method['sort']) ? (int) $method['sort'] : 100,
            ];
        }

        usort($normalized['methods'], function ($a, $b) {
            return ($a['sort'] <=> $b['sort']) ?: strcmp($a['key'], $b['key']);
        });

        if (empty($normalized['methods'])) {
            $normalized['enabled'] = false;
            $normalized['methods'] = $defaults['methods'];
        }

        return $normalized;
    }

    /**
     * @param  mixed  $whatsapp
     * @param  array  $defaults
     * @return array
     */
    private function normalize_schema_whatsapp($whatsapp, $defaults)
    {
        if (! is_array($whatsapp)) {
            return $defaults;
        }

        return [
            'enabled' => ! empty($whatsapp['enabled']),
            'phone' => sanitize_text_field((string) ($whatsapp['phone'] ?? $defaults['phone'])),
            'button_label' => sanitize_text_field((string) ($whatsapp['button_label'] ?? $defaults['button_label'])),
            'message_template' => sanitize_textarea_field((string) ($whatsapp['message_template'] ?? $defaults['message_template'])),
        ];
    }

    /**
     * @param  mixed  $behavior
     * @param  array  $defaults
     * @return array
     */
    private function normalize_schema_behavior($behavior, $defaults)
    {
        if (! is_array($behavior)) {
            return $defaults;
        }

        $normalized = $defaults;

        foreach (['show_quantity', 'show_unit_price', 'show_total', 'allow_manual_fallback'] as $key) {
            if (array_key_exists($key, $behavior)) {
                $normalized[$key] = (bool) $behavior[$key];
            }
        }

        if (isset($behavior['quantity_min'])) {
            $normalized['quantity_min'] = max(1, (int) $behavior['quantity_min']);
        }

        if (isset($behavior['quantity_max'])) {
            $normalized['quantity_max'] = max($normalized['quantity_min'], min(99, (int) $behavior['quantity_max']));
        }

        if (isset($behavior['success_display']) && in_array($behavior['success_display'], ['inline', 'page', 'redirect'], true)) {
            $normalized['success_display'] = $behavior['success_display'];
        }

        if (isset($behavior['success_redirect_url'])) {
            $normalized['success_redirect_url'] = esc_url_raw((string) $behavior['success_redirect_url'], ['http', 'https']);
        }

        if (isset($behavior['thank_you']) && is_array($behavior['thank_you'])) {
            $thank_you = array_replace($normalized['thank_you'], $behavior['thank_you']);
            $normalized['thank_you'] = [
                'show_summary' => ! empty($thank_you['show_summary']),
                'show_products' => ! empty($thank_you['show_products']),
                'products_count' => max(1, min(12, absint($thank_you['products_count'] ?? 4))),
                'product_ids' => array_values(array_filter(array_map('absint', (array) ($thank_you['product_ids'] ?? [])))),
                'background_color' => $this->sanitize_color($thank_you['background_color'] ?? '', '#f8fafc'),
                'text_color' => $this->sanitize_color($thank_you['text_color'] ?? '', '#0f172a'),
                'accent_color' => $this->sanitize_color($thank_you['accent_color'] ?? '', '#f59e0b'),
                'card_background_color' => $this->sanitize_color($thank_you['card_background_color'] ?? '', '#ffffff'),
                'border_color' => $this->sanitize_color($thank_you['border_color'] ?? '', '#e2e8f0'),
            ];
        }

        return $normalized;
    }

    /**
     * @param  mixed  $digital_spa
     * @param  array  $defaults
     * @return array
     */
    private function normalize_schema_digital_spa($digital_spa, $defaults)
    {
        if (! is_array($digital_spa)) {
            return $defaults;
        }

        $normalized = $defaults;
        $normalized['uploads'] = $this->normalize_schema_uploads($digital_spa['uploads'] ?? null, $normalized['uploads']);
        $normalized['upsells'] = $this->normalize_schema_upsells($digital_spa['upsells'] ?? null, $normalized['upsells']);
        $normalized['variations_ui'] = $this->normalize_schema_variations_ui($digital_spa['variations_ui'] ?? null, $normalized['variations_ui']);
        $normalized['product_forms'] = $this->normalize_schema_product_forms($digital_spa['product_forms'] ?? null, $normalized['product_forms']);
        $normalized['shipping_rates'] = $this->normalize_schema_shipping_rates($digital_spa['shipping_rates'] ?? null, $normalized['shipping_rates']);

        return $normalized;
    }

    /**
     * @param  mixed  $uploads
     * @param  array  $defaults
     * @return array
     */
    private function normalize_schema_uploads($uploads, $defaults)
    {
        if (! is_array($uploads)) {
            return $defaults;
        }

        return [
            'enabled' => ! empty($uploads['enabled']),
            'required' => ! empty($uploads['required']),
            'field_label' => sanitize_text_field((string) ($uploads['field_label'] ?? $defaults['field_label'])),
            'help_text' => sanitize_text_field((string) ($uploads['help_text'] ?? $defaults['help_text'])),
            'max_files' => max(1, min(10, (int) ($uploads['max_files'] ?? $defaults['max_files']))),
            'max_file_size_mb' => max(1, min(25, (int) ($uploads['max_file_size_mb'] ?? $defaults['max_file_size_mb']))),
            'allowed_types' => $this->sanitize_upload_types($uploads['allowed_types'] ?? $defaults['allowed_types']),
        ];
    }

    /**
     * @param  mixed  $upsells
     * @param  array  $defaults
     * @return array
     */
    private function normalize_schema_upsells($upsells, $defaults)
    {
        if (! is_array($upsells)) {
            return $defaults;
        }

        $offers = [];
        foreach ((array) ($upsells['offers'] ?? []) as $index => $offer) {
            if (! is_array($offer)) {
                continue;
            }

            $discount_type = sanitize_key((string) ($offer['discount_type'] ?? 'none'));
            if (! in_array($discount_type, ['none', 'fixed', 'percent'], true)) {
                $discount_type = 'none';
            }

            $label = sanitize_text_field((string) ($offer['label'] ?? ''));
            if ($label === '') {
                continue;
            }

            $offers[] = [
                'key' => sanitize_key((string) ($offer['key'] ?? 'offer_'.($index + 1))),
                'label' => $label,
                'description' => sanitize_text_field((string) ($offer['description'] ?? '')),
                'product_id' => isset($offer['product_id']) && $offer['product_id'] !== '' ? absint($offer['product_id']) : null,
                'active' => array_key_exists('active', $offer) ? (bool) $offer['active'] : true,
                'discount_type' => $discount_type,
                'discount_value' => max(0, (float) ($offer['discount_value'] ?? 0)),
                'free_shipping' => ! empty($offer['free_shipping']),
                'shipping_discount' => isset($offer['shipping_discount']) ? max(0, (float) $offer['shipping_discount']) : 0,
                'quantity' => max(1, min(99, (int) ($offer['quantity'] ?? 1))),
                'price' => isset($offer['price']) ? max(0, (float) $offer['price']) : 0,
                'price_html' => sanitize_text_field((string) ($offer['price_html'] ?? '')),
                'regular_total' => isset($offer['regular_total']) ? max(0, (float) $offer['regular_total']) : 0,
                'unit_price' => isset($offer['unit_price']) ? max(0, (float) $offer['unit_price']) : 0,
                'savings' => isset($offer['savings']) ? max(0, (float) $offer['savings']) : 0,
                'savings_percent' => max(0, min(100, (int) ($offer['savings_percent'] ?? 0))),
                'best_deal' => ! empty($offer['best_deal']),
                'badge_text' => sanitize_text_field((string) ($offer['badge_text'] ?? '')),
                'helper_text' => sanitize_text_field((string) ($offer['helper_text'] ?? '')),
                'color_count' => max(0, min(50, (int) ($offer['color_count'] ?? 0))),
            ];

            if (count($offers) >= 10) {
                break;
            }
        }

        return [
            'enabled' => ! empty($upsells['enabled']),
            'shipping_discount_cap' => $upsells['shipping_discount_cap'] === null || ($upsells['shipping_discount_cap'] ?? '') === ''
                ? null
                : max(0, (float) $upsells['shipping_discount_cap']),
            'offers' => $offers,
        ];
    }

    /**
     * @param  mixed  $variations_ui
     * @param  array  $defaults
     * @return array
     */
    private function normalize_schema_variations_ui($variations_ui, $defaults)
    {
        if (! is_array($variations_ui)) {
            return $defaults;
        }

        $normalized = $defaults;
        foreach (['enabled', 'show_color_swatches', 'show_size_buttons', 'show_variant_images', 'show_stock', 'show_price_change', 'require_selection'] as $key) {
            if (array_key_exists($key, $variations_ui)) {
                $normalized[$key] = (bool) $variations_ui[$key];
            }
        }

        if (isset($variations_ui['variation_position']) && in_array($variations_ui['variation_position'], ['top', 'bottom'], true)) {
            $normalized['variation_position'] = $variations_ui['variation_position'];
        }

        return $normalized;
    }

    /**
     * @param  mixed  $product_forms
     * @param  array  $defaults
     * @return array
     */
    private function normalize_schema_product_forms($product_forms, $defaults)
    {
        if (! is_array($product_forms)) {
            return $defaults;
        }

        $profiles = [];
        foreach ((array) ($product_forms['profiles'] ?? []) as $index => $profile) {
            if (! is_array($profile)) {
                continue;
            }

            $name = sanitize_text_field((string) ($profile['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $context = sanitize_key((string) ($profile['context'] ?? 'all'));
            if (! in_array($context, ['all', 'one_page', 'store', 'cart'], true)) {
                $context = 'all';
            }

            $profiles[] = [
                'key' => sanitize_key((string) ($profile['key'] ?? 'profile_'.($index + 1))),
                'name' => $name,
                'enabled' => array_key_exists('enabled', $profile) ? (bool) $profile['enabled'] : true,
                'context' => $context,
                'contexts' => array_values(array_intersect((array) ($profile['contexts'] ?? [$context]), ['all', 'one_page', 'store', 'inline', 'cart'])),
                'product_ids' => array_values(array_filter(array_map('absint', (array) ($profile['product_ids'] ?? [])))),
                'fields' => is_array($profile['fields'] ?? null) ? $profile['fields'] : [],
                'uploads' => is_array($profile['uploads'] ?? null) ? $profile['uploads'] : [],
                'checkout' => is_array($profile['checkout'] ?? null) ? $profile['checkout'] : [],
                'thank_you' => is_array($profile['thank_you'] ?? null) ? $profile['thank_you'] : [],
            ];
        }

        return [
            'enabled' => ! empty($product_forms['enabled']),
            'profiles' => $profiles,
        ];
    }

    /**
     * @param  mixed  $shipping_rates
     * @param  array  $defaults
     * @return array
     */
    private function normalize_schema_shipping_rates($shipping_rates, $defaults)
    {
        if (! is_array($shipping_rates)) {
            return $defaults;
        }

        return [
            'enabled' => ! empty($shipping_rates['enabled']),
            'source' => sanitize_text_field((string) ($shipping_rates['source'] ?? $defaults['source'])),
            'courier' => sanitize_text_field((string) ($shipping_rates['courier'] ?? $defaults['courier'] ?? '')),
            'courier_logo_url' => isset($shipping_rates['courier_logo_url']) ? esc_url_raw((string) $shipping_rates['courier_logo_url']) : ($defaults['courier_logo_url'] ?? ''),
            'rates' => $this->normalize_schema_shipping_rate_rows($shipping_rates['rates'] ?? [], $shipping_rates),
        ];
    }

    /**
     * @param  mixed  $rates
     * @param  array  $shipping_rates
     * @return array
     */
    private function normalize_schema_shipping_rate_rows($rates, $shipping_rates = [])
    {
        if (! is_array($rates)) {
            return [];
        }

        $normalized = [];

        foreach ($rates as $rate) {
            if (! is_array($rate)) {
                continue;
            }

            $wilaya = sanitize_text_field((string) ($rate['wilaya'] ?? ''));

            if ($wilaya === '') {
                continue;
            }

            $normalized[] = [
                'wilaya' => $wilaya,
                'commune' => sanitize_text_field((string) ($rate['commune'] ?? '')),
                'home' => ($rate['home'] ?? '') === '' ? null : max(0, (float) $rate['home']),
                'desk' => ($rate['desk'] ?? '') === '' ? null : max(0, (float) $rate['desk']),
                'courier' => sanitize_text_field((string) ($rate['courier'] ?? ($shipping_rates['courier'] ?? ''))),
                'courier_logo_url' => isset($rate['courier_logo_url']) && $rate['courier_logo_url'] !== ''
                    ? esc_url_raw((string) $rate['courier_logo_url'])
                    : (isset($shipping_rates['courier_logo_url']) ? esc_url_raw((string) $shipping_rates['courier_logo_url']) : ''),
                'has_stop_desk' => ! empty($rate['has_stop_desk']),
                'stop_desk_provider' => sanitize_text_field((string) ($rate['stop_desk_provider'] ?? '')),
                'stop_desk_centers_count' => isset($rate['stop_desk_centers_count']) ? max(0, (int) $rate['stop_desk_centers_count']) : 0,
                'stop_desk_center_id' => sanitize_text_field((string) ($rate['stop_desk_center_id'] ?? '')),
                'stop_desk_center_name' => sanitize_text_field((string) ($rate['stop_desk_center_name'] ?? '')),
                'stop_desk_center_address' => sanitize_text_field((string) ($rate['stop_desk_center_address'] ?? '')),
                'pickup_provider' => sanitize_text_field((string) ($rate['pickup_provider'] ?? '')),
                'pickup_centers_count' => isset($rate['pickup_centers_count']) ? max(0, (int) $rate['pickup_centers_count']) : 0,
                'pickup_center_id' => sanitize_text_field((string) ($rate['pickup_center_id'] ?? '')),
                'pickup_center_name' => sanitize_text_field((string) ($rate['pickup_center_name'] ?? '')),
                'pickup_center_address' => sanitize_text_field((string) ($rate['pickup_center_address'] ?? '')),
            ];

            if (count($normalized) >= 200) {
                break;
            }
        }

        return $normalized;
    }

    /**
     * @param  mixed  $stock
     * @return array
     */
    private function normalize_stock_payload($stock)
    {
        if (! is_array($stock)) {
            return [
                'status' => 'unknown',
                'quantity' => null,
                'display' => __('Stock status unknown', 'cod-scale-bridge'),
            ];
        }

        return [
            'status' => sanitize_key((string) ($stock['status'] ?? 'unknown')),
            'quantity' => isset($stock['quantity']) ? (int) $stock['quantity'] : null,
            'display' => sanitize_text_field((string) ($stock['display'] ?? ($stock['status'] ?? 'unknown'))),
        ];
    }

    /**
     * @param  array  $values
     * @return array
     */
    private function sanitize_keyed_text_array($values)
    {
        $sanitized = [];

        foreach ($values as $key => $value) {
            $sanitized[sanitize_text_field((string) $key)] = sanitize_text_field((string) $value);
        }

        return $sanitized;
    }

    /**
     * @param  mixed  $types
     * @return array
     */
    private function sanitize_upload_types($types)
    {
        $sanitized = [];

        foreach ((array) $types as $type) {
            $type = strtolower(trim((string) $type, " \t\n\r\0\x0B."));

            if ($type !== '' && preg_match('/^[a-z0-9]+$/', $type) === 1) {
                $sanitized[$type] = $type;
            }
        }

        return array_values($sanitized ?: ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
    }

    /**
     * @param  mixed  $pixel
     * @return array
     */
    private function normalize_schema_pixel($pixel)
    {
        $default = $this->default_render_schema()['pixel'];

        if (! is_array($pixel)) {
            return $default;
        }

        $strategy = $this->normalize_pixel_conversion_strategy($pixel['conversion_strategy'] ?? $default['conversion_strategy']);
        $events = $this->normalize_schema_pixel_events($pixel['events'] ?? [], $strategy, $default['events']);
        $facebook_enabled = ! empty($pixel['enabled']) && ! empty($pixel['browser_events_enabled']) && ! empty($pixel['pixel_id']);
        $content = is_array($pixel['content'] ?? null) ? $pixel['content'] : null;
        $platforms = is_array($pixel['platforms'] ?? null) ? $pixel['platforms'] : [];
        $facebook_platform = $platforms['facebook'] ?? [
            'enabled' => $facebook_enabled,
            'platform' => 'facebook',
            'pixel_id' => $pixel['pixel_id'] ?? '',
            'conversion_strategy' => $strategy,
            'browser_events_enabled' => ! empty($pixel['browser_events_enabled']),
            'server_events_enabled' => ! empty($pixel['server_events_enabled']),
            'events' => $events,
            'content' => $content,
        ];

        $normalized = [
            'enabled' => $facebook_enabled,
            'platform' => 'facebook',
            'pixel_id' => $facebook_enabled ? sanitize_text_field((string) $pixel['pixel_id']) : '',
            'conversion_strategy' => $strategy,
            'browser_events_enabled' => $facebook_enabled,
            'consent_mode' => sanitize_key((string) ($pixel['consent_mode'] ?? 'disabled')),
            'events' => $events,
            'content' => $facebook_enabled ? $content : null,
            'platforms' => [
                'facebook' => $this->normalize_schema_pixel_platform($facebook_platform, $default['platforms']['facebook'], $strategy),
                'tiktok' => $this->normalize_schema_pixel_platform($platforms['tiktok'] ?? [], $default['platforms']['tiktok'], $strategy),
                'google_ads' => $this->normalize_schema_google_ads_platform($platforms['google_ads'] ?? [], $default['platforms']['google_ads'], $strategy),
                'ga4' => $this->normalize_schema_ga4_platform($platforms['ga4'] ?? [], $default['platforms']['ga4'], $strategy),
                'snapchat' => $this->normalize_schema_snapchat_platform($platforms['snapchat'] ?? [], $default['platforms']['snapchat'], $strategy),
            ],
        ];

        return $normalized;
    }

    /**
     * @param  mixed  $platform
     * @param  array  $default
     * @param  string  $fallback_strategy
     * @return array
     */
    private function normalize_schema_pixel_platform($platform, $default, $fallback_strategy)
    {
        if (! is_array($platform)) {
            return $default;
        }

        $strategy = $this->normalize_pixel_conversion_strategy($platform['conversion_strategy'] ?? $fallback_strategy);
        $events = $this->normalize_schema_pixel_events($platform['events'] ?? [], $strategy, $default['events']);
        $enabled = ! empty($platform['enabled'])
            && ! empty($platform['browser_events_enabled'])
            && ! empty($platform['pixel_id']);

        return [
            'enabled' => $enabled,
            'platform' => sanitize_key((string) ($platform['platform'] ?? $default['platform'])),
            'pixel_id' => $enabled ? sanitize_text_field((string) $platform['pixel_id']) : '',
            'conversion_strategy' => $strategy,
            'browser_events_enabled' => $enabled,
            'server_events_enabled' => ! empty($platform['server_events_enabled']),
            'events' => $events,
            'content' => $enabled && is_array($platform['content'] ?? null) ? $platform['content'] : null,
        ];
    }

    /**
     * @param  mixed  $platform
     * @param  array  $default
     * @param  string  $fallback_strategy
     * @return array
     */
    private function normalize_schema_google_ads_platform($platform, $default, $fallback_strategy)
    {
        if (! is_array($platform)) {
            return $default;
        }

        $strategy = $this->normalize_pixel_conversion_strategy($platform['conversion_strategy'] ?? $fallback_strategy);
        $events = $this->normalize_schema_pixel_events($platform['events'] ?? [], $strategy, $default['events']);
        $conversion_id = sanitize_text_field((string) ($platform['conversion_id'] ?? ''));
        $enabled = ! empty($platform['enabled'])
            && ! empty($platform['browser_events_enabled'])
            && $conversion_id !== '';

        return [
            'enabled' => $enabled,
            'platform' => 'google_ads',
            'conversion_id' => $enabled ? $conversion_id : '',
            'purchase_conversion_label' => $enabled ? sanitize_text_field((string) ($platform['purchase_conversion_label'] ?? '')) : '',
            'lead_conversion_label' => $enabled ? sanitize_text_field((string) ($platform['lead_conversion_label'] ?? '')) : '',
            'conversion_strategy' => $strategy,
            'browser_events_enabled' => $enabled,
            'server_events_enabled' => false,
            'events' => $events,
            'content' => $enabled && is_array($platform['content'] ?? null) ? $platform['content'] : null,
        ];
    }

    /**
     * @param  mixed  $platform
     * @param  array  $default
     * @param  string  $fallback_strategy
     * @return array
     */
    private function normalize_schema_ga4_platform($platform, $default, $fallback_strategy)
    {
        if (! is_array($platform)) {
            return $default;
        }

        $strategy = $this->normalize_pixel_conversion_strategy($platform['conversion_strategy'] ?? $fallback_strategy);
        $events = $this->normalize_schema_pixel_events($platform['events'] ?? [], $strategy, $default['events']);
        $measurement_id = sanitize_text_field((string) ($platform['measurement_id'] ?? ''));
        $enabled = ! empty($platform['enabled'])
            && ! empty($platform['browser_events_enabled'])
            && $measurement_id !== '';

        return [
            'enabled' => $enabled,
            'platform' => 'ga4',
            'measurement_id' => $enabled ? $measurement_id : '',
            'conversion_strategy' => $strategy,
            'browser_events_enabled' => $enabled,
            'server_events_enabled' => false,
            'events' => $events,
            'content' => $enabled && is_array($platform['content'] ?? null) ? $platform['content'] : null,
        ];
    }

    /**
     * @param  mixed  $platform
     * @param  array  $default
     * @param  string  $fallback_strategy
     * @return array
     */
    private function normalize_schema_snapchat_platform($platform, $default, $fallback_strategy)
    {
        if (! is_array($platform)) {
            return $default;
        }

        $strategy = $this->normalize_pixel_conversion_strategy($platform['conversion_strategy'] ?? $fallback_strategy);
        $events = $this->normalize_schema_pixel_events($platform['events'] ?? [], $strategy, $default['events']);
        $pixel_id = sanitize_text_field((string) ($platform['pixel_id'] ?? ''));
        $enabled = ! empty($platform['enabled'])
            && ! empty($platform['browser_events_enabled'])
            && $pixel_id !== '';

        return [
            'enabled' => $enabled,
            'platform' => 'snapchat',
            'pixel_id' => $enabled ? $pixel_id : '',
            'conversion_strategy' => $strategy,
            'browser_events_enabled' => $enabled,
            'server_events_enabled' => false,
            'future_server_events_enabled' => false,
            'future_capi_configured' => false,
            'events' => $events,
            'content' => $enabled && is_array($platform['content'] ?? null) ? $platform['content'] : null,
        ];
    }

    /**
     * @param  mixed  $strategy
     * @return string
     */
    private function normalize_pixel_conversion_strategy($strategy)
    {
        $strategy = sanitize_key((string) $strategy);
        $allowed = [
            'standard_purchase_on_order',
            'delivered_purchase',
            'manual_offline_upload',
        ];

        return in_array($strategy, $allowed, true) ? $strategy : 'standard_purchase_on_order';
    }

    /**
     * @param  mixed  $events
     * @param  string  $strategy
     * @param  array  $defaults
     * @return array
     */
    private function normalize_schema_pixel_events($events, $strategy, $defaults)
    {
        $events = is_array($events) ? $events : [];
        $policy_defaults = [
            'view_content' => false,
            'initiate_checkout' => false,
            'lead' => $strategy === 'delivered_purchase',
            'purchase' => $strategy === 'standard_purchase_on_order',
        ];
        $normalized = [];

        foreach ($defaults as $key => $default) {
            $event = is_array($events[$key] ?? null) ? $events[$key] : [];
            $normalized[$key] = [
                'name' => $this->normalize_pixel_event_name($event['name'] ?? $default['name'] ?? '', $default['name'] ?? ''),
                'provider_event_name' => sanitize_text_field((string) ($event['provider_event_name'] ?? $default['provider_event_name'] ?? $event['name'] ?? $default['name'] ?? '')),
                'event_id' => sanitize_text_field((string) ($event['event_id'] ?? '')),
                'enabled' => array_key_exists('enabled', $event)
                    ? ! empty($event['enabled'])
                    : ! empty($policy_defaults[$key]),
            ];
        }

        foreach ($events as $key => $event) {
            $key = sanitize_key((string) $key);

            if (isset($normalized[$key]) || ! is_array($event) || empty($event['name'])) {
                continue;
            }

            $event_name = $this->normalize_pixel_event_name($event['name'], '');

            if ($event_name === '') {
                continue;
            }

            $normalized[$key] = [
                'name' => $event_name,
                'provider_event_name' => sanitize_text_field((string) ($event['provider_event_name'] ?? $event_name)),
                'event_id' => sanitize_text_field((string) ($event['event_id'] ?? '')),
                'enabled' => ! empty($event['enabled']),
            ];
        }

        return $normalized;
    }

    /**
     * @param  mixed  $event_name
     * @param  string  $fallback
     * @return string
     */
    private function normalize_pixel_event_name($event_name, $fallback = '')
    {
        $event_name = sanitize_text_field((string) $event_name);
        $allowed = ['ViewContent', 'InitiateCheckout', 'Lead', 'Purchase'];

        return in_array($event_name, $allowed, true) ? $event_name : $fallback;
    }

    /**
     * Safely normalize an incoming hex color.
     *
     * @param  string  $color
     * @param  string  $fallback
     * @return string
     */
    private function sanitize_color($color, $fallback)
    {
        $color = is_string($color) ? sanitize_hex_color($color) : '';

        return $color ?: $fallback;
    }

    /**
     * Build debug details for admin-only HTML comments and WP_DEBUG logs.
     *
     * @param  array  $context
     * @return array
     */
    private function schema_debug($context)
    {
        $api_debug = Baha_Ecom_Api::get_last_checkout_schema_debug();

        return [
            'placement_mode' => $context['placement_mode'] ?? '',
            'requested_product_id' => $context['external_product_id'] ?? '',
            'requested_external_product_id' => $context['external_product_id'] ?? '',
            'requested_baha_product_id' => $context['baha_product_id'] ?? '',
            'requested_external_variant_id' => $context['external_variant_id'] ?? '',
            'cache_key' => $api_debug['cache_key'] ?? '',
            'cache_hit' => ! empty($api_debug['cache_hit']),
            'request_url' => $api_debug['request_url'] ?? '',
            'response_code' => $api_debug['response_code'] ?? null,
            'error' => $api_debug['error'] ?? null,
        ];
    }

    /**
     * Return an HTML comment with render context for admins/debug mode only.
     *
     * @param  array  $schema
     * @return string
     */
    private function debug_comment($schema)
    {
        $debug_enabled = (defined('WP_DEBUG') && WP_DEBUG) || (function_exists('current_user_can') && current_user_can('manage_options'));

        if (! $debug_enabled) {
            return '';
        }

        $debug = array_merge($schema['debug'] ?? [], [
            'product_resolved' => ! empty($schema['product']),
            'fallback_reason' => $schema['fallback_reason'] ?? null,
            'product_selection_mode' => $schema['product_selection_mode'] ?? null,
            'manual_product_allowed' => ! empty($schema['manual_product_allowed']),
            'conversion_strategy' => $schema['pixel']['conversion_strategy'] ?? 'standard_purchase_on_order',
            'submit_pixel_event' => $this->schema_submit_pixel_event_name($schema),
            'tiktok_enabled' => ! empty($schema['pixel']['platforms']['tiktok']['enabled']),
            'tiktok_submit_event' => $this->schema_submit_platform_event_key($schema['pixel']['platforms']['tiktok'] ?? []),
            'google_ads_enabled' => ! empty($schema['pixel']['platforms']['google_ads']['enabled']),
            'google_ads_submit_event' => $this->schema_submit_platform_event_key($schema['pixel']['platforms']['google_ads'] ?? []),
            'ga4_enabled' => ! empty($schema['pixel']['platforms']['ga4']['enabled']),
            'ga4_submit_event' => $this->schema_submit_platform_event_key($schema['pixel']['platforms']['ga4'] ?? []),
            'snapchat_enabled' => ! empty($schema['pixel']['platforms']['snapchat']['enabled']),
            'snapchat_submit_event' => $this->schema_submit_platform_event_name($schema['pixel']['platforms']['snapchat'] ?? []),
            'snapchat_event_ids_present' => ! empty($schema['pixel']['platforms']['snapchat']['events']['purchase']['event_id'])
                || ! empty($schema['pixel']['platforms']['snapchat']['events']['lead']['event_id']),
        ]);

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[COD Scale Bridge] Checkout schema debug: '.wp_json_encode($debug)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }

        return "\n<!-- COD Scale checkout schema debug: ".esc_html(wp_json_encode($debug))." -->\n";
    }

    /**
     * Customer-safe message for deferred store/cart checkout.
     *
     * @param  array  $schema
     * @return string
     */
    private function store_checkout_deferred_message($schema)
    {
        $message = $schema['messages']['unavailable_message'] ?? '';

        return $message ?: __('Store checkout is not available yet. Please use the product checkout form.', 'cod-scale-bridge');
    }

    /**
     * Customer-safe message when no product can be rendered and manual fallback is disabled.
     *
     * @param  array  $schema
     * @return string
     */
    private function checkout_unavailable_message($schema)
    {
        $message = $schema['messages']['unavailable_message'] ?? '';

        return $message ?: __('Checkout is temporarily unavailable.', 'cod-scale-bridge');
    }

    /**
     * Render configured WhatsApp CTA after successful order creation.
     *
     * @param  array  $schema
     * @param  array  $order_data
     */
    private function output_whatsapp_cta($schema, $order_data = [])
    {
        $whatsapp = $schema['whatsapp'] ?? [];

        if (empty($whatsapp['enabled']) || empty($whatsapp['phone'])) {
            return;
        }

        $phone = preg_replace('/[^0-9]/', '', (string) $whatsapp['phone']);

        if ($phone === '') {
            return;
        }

        $message = (string) ($whatsapp['message_template'] ?? '');
        $message = str_replace(
            ['{order_id}', '{order_number}'],
            [(string) ($order_data['order_id'] ?? ''), (string) ($order_data['order_id'] ?? '')],
            $message
        );
        $url = 'https://wa.me/'.$phone;

        if ($message !== '') {
            $url .= '?text='.rawurlencode($message);
        }
        ?>
        <p class="baha-whatsapp-cta">
            <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer" class="baha-whatsapp-btn">
                <?php echo esc_html($whatsapp['button_label'] ?: __('Contact us on WhatsApp', 'cod-scale-bridge')); ?>
            </a>
        </p>
        <?php
    }

    /**
     * Handle form submission via POST.
     *
     * @param  array  $schema
     * @return array|null Result array or null if no submission.
     */
    private function handle_submission($schema)
    {
        if (! isset($_POST['baha_checkout_submit'])) {
            return null;
        }

        // Verify nonce
        if (! isset($_POST['baha_checkout_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['baha_checkout_nonce'])), self::NONCE_CHECKOUT)) {
            return [
                'success' => false,
                'message' => __('Security check failed. Please refresh and try again.', 'cod-scale-bridge'),
            ];
        }

        // Sanitize inputs
        $customer_name = isset($_POST['customer_name']) ? sanitize_text_field(wp_unslash($_POST['customer_name'])) : '';
        $customer_phone = isset($_POST['customer_phone']) ? sanitize_text_field(wp_unslash($_POST['customer_phone'])) : '';
        $customer_email = isset($_POST['customer_email']) ? sanitize_email(wp_unslash($_POST['customer_email'])) : '';
        $country_code = isset($_POST['country_code']) ? strtoupper(sanitize_text_field(wp_unslash($_POST['country_code']))) : strtoupper((string) ($schema['location']['country']['code'] ?? 'DZ'));
        $wilaya = isset($_POST['wilaya']) ? sanitize_text_field(wp_unslash($_POST['wilaya'])) : '';
        $commune = isset($_POST['commune']) ? sanitize_text_field(wp_unslash($_POST['commune'])) : '';
        $postal_code = isset($_POST['postal_code']) ? sanitize_text_field(wp_unslash($_POST['postal_code'])) : '';
        $address = isset($_POST['address']) ? sanitize_textarea_field(wp_unslash($_POST['address'])) : '';
        $notes = isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash($_POST['notes'])) : '';
        $product_name = isset($_POST['product_name']) ? sanitize_text_field(wp_unslash($_POST['product_name'])) : '';
        $baha_product_id = isset($_POST['baha_product_id']) ? absint($_POST['baha_product_id']) : 0;
        $baha_product_variant_id = isset($_POST['baha_product_variant_id']) ? absint($_POST['baha_product_variant_id']) : 0;
        $variation_label = isset($_POST['variation_label']) ? sanitize_text_field(wp_unslash($_POST['variation_label'])) : '';
        $quantity = isset($_POST['quantity']) ? absint($_POST['quantity']) : 1;
        $unit_price = isset($_POST['unit_price']) ? floatval($_POST['unit_price']) : 0;
        $shipping_method = isset($_POST['shipping_method']) ? sanitize_key(wp_unslash($_POST['shipping_method'])) : '';
        $shipping_label = isset($_POST['shipping_label']) ? sanitize_text_field(wp_unslash($_POST['shipping_label'])) : '';
        $shipping_fee = isset($_POST['shipping_fee']) ? max(0, (float) sanitize_text_field(wp_unslash($_POST['shipping_fee']))) : 0;
        $idempotency_key = isset($_POST['baha_idempotency_key']) ? sanitize_text_field(wp_unslash($_POST['baha_idempotency_key'])) : '';
        $pixel_lead_event_id = isset($_POST['baha_pixel_lead_event_id']) ? sanitize_text_field(wp_unslash($_POST['baha_pixel_lead_event_id'])) : '';
        $pixel_purchase_event_id = isset($_POST['baha_pixel_purchase_event_id']) ? sanitize_text_field(wp_unslash($_POST['baha_pixel_purchase_event_id'])) : '';
        $pixel_initiate_event_id = isset($_POST['baha_pixel_initiate_checkout_event_id']) ? sanitize_text_field(wp_unslash($_POST['baha_pixel_initiate_checkout_event_id'])) : '';
        $rendered_at = isset($_POST['baha_form_rendered_at']) ? sanitize_text_field(wp_unslash($_POST['baha_form_rendered_at'])) : '';
        $rendered_unix_ms = isset($_POST['baha_form_rendered_unix_ms']) ? absint($_POST['baha_form_rendered_unix_ms']) : 0;
        $submit_duration_ms = isset($_POST['baha_submit_duration_ms']) ? absint($_POST['baha_submit_duration_ms']) : 0;
        $honeypot = isset($_POST['baha_checkout_company']) ? sanitize_text_field(wp_unslash($_POST['baha_checkout_company'])) : '';
        $attribution_context = [];
        $platform_event_contexts = [];

        if (isset($_POST['baha_attribution_context'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Bounded JSON is sanitized and domain-allowlisted immediately below.
            $decoded_attribution = $this->decode_sanitized_json_input(wp_unslash($_POST['baha_attribution_context']), 16384);
            $attribution_context = is_array($decoded_attribution)
                ? $this->sanitize_attribution_context($decoded_attribution)
                : [];
        }

        if (isset($_POST['baha_pixel_platform_event_contexts'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Bounded JSON is sanitized and platform-allowlisted immediately below.
            $decoded_platforms = $this->decode_sanitized_json_input(wp_unslash($_POST['baha_pixel_platform_event_contexts']), 32768);
            $platform_event_contexts = is_array($decoded_platforms)
                ? $this->sanitize_pixel_platform_event_contexts($decoded_platforms)
                : [];
        }

        $selected_upsell_keys = $this->selected_upsell_keys_from_post();
        $upload_result = $this->checkout_upload_metadata($schema);

        if ($baha_product_id > 0 && $product_name === '' && ! empty($schema['product']['name'])) {
            $product_name = $schema['product']['name'];
        }

        if (empty($idempotency_key)) {
            $idempotency_key = wp_generate_uuid4();
        }

        // Basic validation
        $errors = [];
        $shipping_rate_context = [];
        if (empty($customer_name)) {
            $errors[] = __('Name is required.', 'cod-scale-bridge');
        }
        if (empty($customer_phone)) {
            $errors[] = __('Phone is required.', 'cod-scale-bridge');
        }
        if (! empty($customer_email) && ! is_email($customer_email)) {
            $errors[] = __('Email address is invalid.', 'cod-scale-bridge');
        }
        foreach (['customer_email' => $customer_email, 'country_code' => $country_code, 'wilaya' => $wilaya, 'commune' => $commune, 'postal_code' => $postal_code, 'address' => $address, 'notes' => $notes] as $field_key => $field_value) {
            if ($this->is_schema_field_required($schema, $field_key) && $field_value === '') {
                $label = $schema['fields'][$field_key]['label'] ?? $field_key;
                $errors[] = sprintf(
                    /* translators: %s: checkout field label */
                    __('%s is required.', 'cod-scale-bridge'),
                    $label
                );
            }
        }
        if (empty($product_name)) {
            $errors[] = __('Product name is required.', 'cod-scale-bridge');
        }
        if (! empty($schema['product']) && ! $this->is_product_available($schema['product'])) {
            $errors[] = __('This product is not available right now.', 'cod-scale-bridge');
        }
        if ($quantity < 1) {
            $errors[] = __('Quantity must be at least 1.', 'cod-scale-bridge');
        }
        if ($unit_price <= 0) {
            $errors[] = __('Price must be greater than 0.', 'cod-scale-bridge');
        }
        foreach ($upload_result['errors'] as $upload_error) {
            $errors[] = $upload_error;
        }
        if ($this->digital_spa_uploads_enabled($schema) && ! empty($schema['digital_spa']['uploads']['required']) && empty($upload_result['files'])) {
            $errors[] = __('Please attach the required checkout file.', 'cod-scale-bridge');
        }

        if ($this->has_visible_shipping_methods($schema)) {
            $canonical_shipping = $this->selected_shipping_method($schema, $shipping_method);

            if ($shipping_method !== '' && ($canonical_shipping['key'] ?? '') !== $shipping_method) {
                $errors[] = __('Please choose an available shipping method.', 'cod-scale-bridge');
            } else {
                $shipping_method = sanitize_key((string) ($canonical_shipping['key'] ?? ''));
                $shipping_label = sanitize_text_field((string) ($canonical_shipping['label'] ?? ''));
                $shipping_fee = max(0, (float) ($canonical_shipping['fee'] ?? 0));
                $shipping_rate_context = $this->selected_shipping_rate_context($schema, $wilaya, $commune, $shipping_method);

                if (isset($shipping_rate_context['rate_fee']) && is_numeric($shipping_rate_context['rate_fee'])) {
                    $shipping_fee = max(0, (float) $shipping_rate_context['rate_fee']);
                }
            }
        } else {
            $shipping_method = '';
            $shipping_label = '';
            $shipping_fee = 0;
        }

        if (! empty($errors)) {
            return [
                'success' => false,
                'message' => implode(' ', $errors),
            ];
        }

        $quantity = $this->quantity_for_selected_upsell($schema, $selected_upsell_keys, $quantity);

        // Calculate totals
        $total_price = $quantity * $unit_price;
        $upsell_summary = $this->selected_upsell_summary($schema, $selected_upsell_keys, $total_price, $shipping_fee, $quantity, $unit_price);
        $display_subtotal = (float) $upsell_summary['display_subtotal'];
        $display_total = max(0, (float) $upsell_summary['display_total']);
        $total_amount = $display_total;

        // Build payload matching the Laravel API
        $payload = [
            'customer_name' => $customer_name,
            'customer_phone' => $customer_phone,
            'country_code' => $country_code,
            'wilaya' => $wilaya,
            'commune' => $commune,
            'postal_code' => $postal_code,
            'address' => $address,
            'total_amount' => $total_amount,
            'source' => 'wordpress',
            'items' => [
                [
                    'product_name' => $product_name,
                    'variation_label' => $variation_label ?: null,
                    'quantity' => $quantity,
                    'unit_price' => $unit_price,
                    'total_price' => $total_price,
                ],
            ],
        ];

        $digital_spa_payload = [
            'uploads' => $upload_result['files'],
            'upsell' => $upsell_summary,
            'cart' => [
                'subtotal' => $this->decimal_string($display_subtotal),
                'shipping' => $this->decimal_string($shipping_fee),
                'discount' => $upsell_summary['discount_amount'],
                'total' => $this->decimal_string($display_total),
                'currency' => $this->schema_currency($schema),
            ],
            'source' => 'wordpress_bridge',
        ];

        if (! empty($upload_result['files'])) {
            $payload['checkout_uploads'] = $upload_result['files'];
        }

        if ($this->digital_spa_uploads_enabled($schema) || $this->digital_spa_upsells_enabled($schema)) {
            $payload['digital_spa'] = $digital_spa_payload;
            $payload['digital_spa_cart'] = $digital_spa_payload['cart'];
            $payload['oms_editor'] = [
                'shipping_total' => $this->decimal_string($shipping_fee),
                'upsell' => $upsell_summary,
            ];
        }

        if ($baha_product_id > 0) {
            $payload['items'][0]['baha_product_id'] = $baha_product_id;
        }

        if ($baha_product_variant_id > 0) {
            $payload['items'][0]['baha_product_variant_id'] = $baha_product_variant_id;
        }

        if ($customer_email !== '') {
            $payload['customer_email'] = $customer_email;
        }

        if ($notes !== '') {
            $payload['notes'] = $notes;
        }

        if ($shipping_method !== '') {
            $payload['shipping_context'] = array_filter([
                'method' => $shipping_method,
                'label' => $shipping_label,
                'fee' => $shipping_fee,
                'delivery_type' => $this->delivery_type_from_shipping_method($shipping_method),
                'source' => 'wordpress_bridge_display',
                'enforcement' => 'metadata_only',
            ] + $shipping_rate_context, static fn ($value) => $value !== '' && $value !== null && $value !== []);
        }

        $payload['client_signals'] = $this->client_signals($schema, [
            'honeypot' => $honeypot,
            'form_rendered_at' => $rendered_at,
            'rendered_unix_ms' => $rendered_unix_ms,
            'submit_duration_ms' => $submit_duration_ms,
            'shipping_method' => $shipping_method,
            'shipping_label' => $shipping_label,
            'shipping_fee' => $shipping_fee,
        ]);
        $payload['client_network'] = [
            'ip' => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '',
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '',
        ];

        $pixel_context = $this->pixel_context($schema, [
            'lead_event_id' => $pixel_lead_event_id,
            'purchase_event_id' => $pixel_purchase_event_id,
            'initiate_checkout_event_id' => $pixel_initiate_event_id,
        ], $attribution_context, $platform_event_contexts);

        if (! empty($pixel_context)) {
            $payload['pixel_context'] = $pixel_context;
        }

        if (! empty($attribution_context)) {
            $payload['attribution_context'] = $attribution_context;
        }

        $checkout_files = ! empty($upload_result['files']) && ! empty($upload_result['transport'])
            ? ['baha_upload_files' => $upload_result['transport']]
            : [];
        $result = Baha_Ecom_Api::create_order($payload, $idempotency_key, $checkout_files);

        if (! empty($result['success']) && $this->order_mirroring_enabled($schema, $result)) {
            $result['data'] = is_array($result['data'] ?? null) ? $result['data'] : [];
            $mirror = $this->mirror_order_to_woocommerce($schema, $payload, $result, $idempotency_key);
            $woocommerce_order_id = absint($mirror['woocommerce_order_id'] ?? 0);
            if ($woocommerce_order_id > 0) {
                $mirror['external_reference_link'] = Baha_Ecom_Woo_Order_Mirror::link_external_reference(
                    $result['data']['order_id'] ?? 0,
                    $woocommerce_order_id
                );
            }
            $result['data']['woocommerce_mirror'] = $mirror;
        }

        return $result;
    }

    /**
     * @param  array  $schema
     * @return bool
     */
    private function order_mirroring_enabled($schema, $accepted_result = [])
    {
        // Prefer accepted server policy to the page's potentially cached schema.
        $has_policy = array_key_exists('order_mirroring', $accepted_result['data'] ?? []);
        $mirroring = $has_policy ? $accepted_result['data']['order_mirroring'] : ($schema['order_mirroring'] ?? []);

        return is_array($mirroring)
            && ! empty($mirroring['enabled'])
            && ($mirroring['target'] ?? '') === 'woocommerce'
            && ($mirroring['direction'] ?? '') === 'laravel_to_woocommerce';
    }

    /**
     * Mirror a successful SaaS order into local WooCommerce without blocking checkout.
     *
     * @param  array  $schema
     * @param  array  $payload
     * @param  array  $result
     * @param  string  $idempotency_key
     * @return array
     */
    private function mirror_order_to_woocommerce($schema, $payload, $result, $idempotency_key)
    {
        if (class_exists('Baha_Ecom_Woo_Order_Mirror')) {
            return Baha_Ecom_Woo_Order_Mirror::mirror($payload, $result, $idempotency_key);
        }

        if (! function_exists('wc_create_order')) {
            return [
                'status' => 'skipped',
                'reason' => 'woocommerce_unavailable',
            ];
        }

        $existing_mirror = $this->existing_woocommerce_mirror($result['data']['order_id'] ?? null, $idempotency_key);

        if ($existing_mirror) {
            return [
                'status' => 'already_mirrored',
                'woocommerce_order_id' => method_exists($existing_mirror, 'get_id') ? $existing_mirror->get_id() : null,
            ];
        }

        try {
            $order = wc_create_order();

            if (function_exists('is_wp_error') && is_wp_error($order)) {
                return [
                    'status' => 'failed',
                    'reason' => 'wc_create_order_failed',
                    'message' => $order->get_error_message(),
                ];
            }

            if (! is_object($order)) {
                return [
                    'status' => 'failed',
                    'reason' => 'wc_create_order_invalid',
                ];
            }

            $item = is_array($payload['items'][0] ?? null) ? $payload['items'][0] : [];
            $shipping_fee = (float) ($payload['shipping_context']['fee'] ?? 0);
            $discount = (float) ($payload['digital_spa_cart']['discount'] ?? 0);
            $total = (float) ($payload['digital_spa_cart']['total'] ?? $payload['total_amount'] ?? 0);

            $this->add_woocommerce_mirror_item($order, $payload, $item);
            $this->set_woocommerce_mirror_address($order, $payload);

            if (method_exists($order, 'set_shipping_total')) {
                $order->set_shipping_total($shipping_fee);
            }

            if (method_exists($order, 'set_discount_total')) {
                $order->set_discount_total($discount);
            }

            if (method_exists($order, 'set_total')) {
                $order->set_total(max(0, $total));
            }

            if (method_exists($order, 'add_meta_data')) {
                $order->add_meta_data('_baha_order_mirror_source', 'baha_ecom_bridge', true);
                $order->add_meta_data('_baha_laravel_order_id', $result['data']['order_id'] ?? null, true);
                $order->add_meta_data('_baha_idempotency_key', $idempotency_key, true);
                $order->add_meta_data('_baha_shipping_context', $payload['shipping_context'] ?? [], true);
                $order->add_meta_data('_baha_digital_spa_cart', $payload['digital_spa_cart'] ?? [], true);
                $order->add_meta_data('_baha_oms_upsell', $payload['oms_editor']['upsell'] ?? [], true);
            }

            if (method_exists($order, 'update_status')) {
                $order->update_status('pending', __('Mirrored from COD Scale after Laravel order creation.', 'cod-scale-bridge'));
            }

            if (method_exists($order, 'save')) {
                $order->save();
            }

            return [
                'status' => 'mirrored',
                'woocommerce_order_id' => method_exists($order, 'get_id') ? $order->get_id() : null,
            ];
        } catch (Throwable $exception) {
            return [
                'status' => 'failed',
                'reason' => 'exception',
                'message' => $exception->getMessage(),
            ];
        }
    }

    /**
     * Find a prior mirror before creating a WooCommerce order on an API retry.
     *
     * @param  mixed  $laravel_order_id
     * @param  string  $idempotency_key
     * @return object|null
     */
    private function existing_woocommerce_mirror($laravel_order_id, $idempotency_key)
    {
        if (! function_exists('wc_get_orders')) {
            return null;
        }

        $identities = [
            '_baha_laravel_order_id' => trim((string) $laravel_order_id),
            '_baha_idempotency_key' => trim((string) $idempotency_key),
        ];

        foreach ($identities as $meta_key => $meta_value) {
            if ($meta_value === '') {
                continue;
            }

            $orders = wc_get_orders([
                'limit' => 1,
                'return' => 'objects',
                'meta_key' => $meta_key,
                'meta_value' => $meta_value,
            ]);

            if (is_array($orders) && isset($orders[0]) && is_object($orders[0])) {
                return $orders[0];
            }
        }

        return null;
    }

    /**
     * @param  object  $order
     * @param  array  $payload
     * @param  array  $item
     */
    private function add_woocommerce_mirror_item($order, $payload, $item)
    {
        $quantity = max(1, (int) ($item['quantity'] ?? 1));
        $line_total = (float) ($item['total_price'] ?? (($item['unit_price'] ?? 0) * $quantity));
        $external_variant_id = absint($payload['client_signals']['external_variant_id'] ?? 0);
        $external_product_id = absint($payload['client_signals']['external_product_id'] ?? 0);
        $wc_product_id = $external_variant_id ?: $external_product_id;

        if ($wc_product_id > 0 && function_exists('wc_get_product') && method_exists($order, 'add_product')) {
            $wc_product = wc_get_product($wc_product_id);

            if ($wc_product) {
                $order->add_product($wc_product, $quantity, [
                    'subtotal' => $line_total,
                    'total' => $line_total,
                ]);

                return;
            }
        }

        if (class_exists('WC_Order_Item_Fee') && method_exists($order, 'add_item')) {
            $fee = new WC_Order_Item_Fee;
            $fee->set_name(sanitize_text_field((string) ($item['product_name'] ?? __('COD Scale order item', 'cod-scale-bridge'))));
            $fee->set_amount($line_total);
            $fee->set_total($line_total);
            $order->add_item($fee);
        }
    }

    /**
     * @param  object  $order
     * @param  array  $payload
     */
    private function set_woocommerce_mirror_address($order, $payload)
    {
        $setters = [
            'set_billing_first_name' => $payload['customer_name'] ?? '',
            'set_billing_phone' => $payload['customer_phone'] ?? '',
            'set_billing_email' => $payload['customer_email'] ?? '',
            'set_billing_country' => $payload['country_code'] ?? '',
            'set_billing_state' => $payload['wilaya'] ?? '',
            'set_billing_city' => $payload['commune'] ?? '',
            'set_billing_postcode' => $payload['postal_code'] ?? '',
            'set_billing_address_1' => $payload['address'] ?? '',
            'set_shipping_first_name' => $payload['customer_name'] ?? '',
            'set_shipping_country' => $payload['country_code'] ?? '',
            'set_shipping_state' => $payload['wilaya'] ?? '',
            'set_shipping_city' => $payload['commune'] ?? '',
            'set_shipping_postcode' => $payload['postal_code'] ?? '',
            'set_shipping_address_1' => $payload['address'] ?? '',
            'set_customer_note' => $payload['notes'] ?? '',
        ];

        foreach ($setters as $method => $value) {
            if ($value !== '' && method_exists($order, $method)) {
                $order->{$method}(sanitize_text_field((string) $value));
            }
        }
    }

    /**
     * Output the checkout form HTML.
     */
    private function output_form_html($schema)
    {
        $valid_post = isset($_POST['baha_checkout_submit'], $_POST['baha_checkout_nonce'])
            && wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['baha_checkout_nonce'])),
                self::NONCE_CHECKOUT
            );

        // Preserve field values on validation error
        $v = [
            'customer_name' => $valid_post && isset($_POST['customer_name']) ? sanitize_text_field(wp_unslash($_POST['customer_name'])) : '',
            'customer_phone' => $valid_post && isset($_POST['customer_phone']) ? sanitize_text_field(wp_unslash($_POST['customer_phone'])) : '',
            'customer_email' => $valid_post && isset($_POST['customer_email']) ? sanitize_email(wp_unslash($_POST['customer_email'])) : '',
            'country_code' => $valid_post && isset($_POST['country_code']) ? strtoupper(sanitize_text_field(wp_unslash($_POST['country_code']))) : strtoupper((string) ($schema['location']['country']['code'] ?? 'DZ')),
            'wilaya' => $valid_post && isset($_POST['wilaya']) ? sanitize_text_field(wp_unslash($_POST['wilaya'])) : '',
            'commune' => $valid_post && isset($_POST['commune']) ? sanitize_text_field(wp_unslash($_POST['commune'])) : '',
            'postal_code' => $valid_post && isset($_POST['postal_code']) ? sanitize_text_field(wp_unslash($_POST['postal_code'])) : '',
            'address' => $valid_post && isset($_POST['address']) ? sanitize_textarea_field(wp_unslash($_POST['address'])) : '',
            'notes' => $valid_post && isset($_POST['notes']) ? sanitize_textarea_field(wp_unslash($_POST['notes'])) : '',
            'product_name' => $valid_post && isset($_POST['product_name']) ? sanitize_text_field(wp_unslash($_POST['product_name'])) : '',
            'baha_product_id' => $valid_post && isset($_POST['baha_product_id']) ? absint(wp_unslash($_POST['baha_product_id'])) : 0,
            'baha_product_variant_id' => $valid_post && isset($_POST['baha_product_variant_id']) ? absint(wp_unslash($_POST['baha_product_variant_id'])) : 0,
            'variation_label' => $valid_post && isset($_POST['variation_label']) ? sanitize_text_field(wp_unslash($_POST['variation_label'])) : '',
            'quantity' => $valid_post && isset($_POST['quantity']) ? absint(wp_unslash($_POST['quantity'])) : 1,
            'unit_price' => $valid_post && isset($_POST['unit_price']) ? (float) sanitize_text_field(wp_unslash($_POST['unit_price'])) : '',
            'idempotency_key' => $valid_post && isset($_POST['baha_idempotency_key']) ? sanitize_text_field(wp_unslash($_POST['baha_idempotency_key'])) : wp_generate_uuid4(),
            'shipping_method' => $valid_post && isset($_POST['shipping_method']) ? sanitize_key(wp_unslash($_POST['shipping_method'])) : '',
        ];
        $rendered_at = gmdate('c');
        $rendered_unix_ms = (int) round(microtime(true) * 1000);
        $location_data = $this->algeria_location_data();
        $selected_shipping = $this->selected_shipping_method($schema, $v['shipping_method']);
        $product_available = empty($schema['product']) || $this->is_product_available($schema['product']);
        $can_submit = $product_available && (! empty($schema['product']) || ! empty($schema['manual_product_allowed']));
        $pixel_lead_event_id = sanitize_text_field('baha_lead_'.$v['idempotency_key']);
        $pixel_purchase_event_id = sanitize_text_field('baha_purchase_'.$v['idempotency_key']);
        $pixel_initiate_event_id = sanitize_text_field('baha_initiate_'.$v['idempotency_key']);
        $schema = $this->with_render_pixel_event_ids($schema, [
            'view_content' => 'baha_view_content_'.wp_generate_uuid4(),
            'initiate_checkout' => $pixel_initiate_event_id,
            'lead' => $pixel_lead_event_id,
            'purchase' => $pixel_purchase_event_id,
        ]);
        $schema = $this->with_render_platform_pixel_event_ids($schema, 'tiktok', [
            'view_content' => 'baha_tiktok_view_content_'.wp_generate_uuid4(),
            'initiate_checkout' => 'baha_tiktok_initiate_'.$v['idempotency_key'],
            'lead' => 'baha_tiktok_lead_'.$v['idempotency_key'],
            'purchase' => 'baha_tiktok_purchase_'.$v['idempotency_key'],
        ]);
        $schema = $this->with_render_platform_pixel_event_ids($schema, 'google_ads', [
            'lead' => 'baha_google_ads_lead_'.$v['idempotency_key'],
            'purchase' => 'baha_google_ads_purchase_'.$v['idempotency_key'],
        ]);
        $schema = $this->with_render_platform_pixel_event_ids($schema, 'ga4', [
            'view_content' => 'baha_ga4_view_item_'.wp_generate_uuid4(),
            'initiate_checkout' => 'baha_ga4_begin_checkout_'.$v['idempotency_key'],
            'lead' => 'baha_ga4_generate_lead_'.$v['idempotency_key'],
            'purchase' => 'baha_ga4_purchase_'.$v['idempotency_key'],
        ]);
        $schema = $this->with_render_platform_pixel_event_ids($schema, 'snapchat', [
            'view_content' => 'baha_snapchat_view_content_'.wp_generate_uuid4(),
            'initiate_checkout' => 'baha_snapchat_start_checkout_'.$v['idempotency_key'],
            'lead' => 'baha_snapchat_lead_'.$v['idempotency_key'],
            'purchase' => 'baha_snapchat_purchase_'.$v['idempotency_key'],
        ]);
        $platform_event_contexts = $this->pixel_platform_event_contexts($schema);
        $has_uploads = $this->digital_spa_uploads_enabled($schema);
        $runtime_config = is_array($schema['runtime'] ?? null) ? $schema['runtime'] : [];
        $runtime_api_base = rest_url('baha-ecom/v1');
        $runtime_config['apiBase'] = rtrim($runtime_api_base, '/');
        $runtime_config['nonce'] = wp_create_nonce('wp_rest');
        $runtime_config['security'] = [
            'formStart' => time(),
            'formToken' => hash('sha256', time().'|'.$v['idempotency_key']),
            'honeypotName' => 'baha_website_url_'.mt_rand(100, 999),
        ];
        $runtime_config['preview'] = false;
        $runtime_config['tracking'] = $this->runtime_tracking_config($schema);
        $runtime_enabled = ! empty($runtime_config['productId']) || ($runtime_config['context'] ?? '') === 'cart_checkout';
        ?>
        <?php if ($runtime_enabled) { ?>
        <div
            data-baha-checkout-root
            data-baha-checkout-runtime
            data-config="<?php echo esc_attr(wp_json_encode($runtime_config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>"
            hidden
        ></div>
        <?php } ?>
        <div data-baha-checkout-fallback>
        <div class="baha-checkout-form-wrap" style="<?php echo esc_attr($this->checkout_style_vars($schema)); ?>">
            <form method="post" class="baha-checkout-form" id="baha-checkout-form" <?php echo $has_uploads ? 'enctype="multipart/form-data"' : ''; ?>>
                <?php wp_nonce_field(self::NONCE_CHECKOUT, 'baha_checkout_nonce'); ?>
                <input type="hidden" name="baha_idempotency_key" value="<?php echo esc_attr($v['idempotency_key']); ?>" />
                <input type="hidden" name="baha_pixel_lead_event_id" value="<?php echo esc_attr($pixel_lead_event_id); ?>" />
                <input type="hidden" name="baha_pixel_purchase_event_id" value="<?php echo esc_attr($pixel_purchase_event_id); ?>" />
                <input type="hidden" name="baha_pixel_initiate_checkout_event_id" value="<?php echo esc_attr($pixel_initiate_event_id); ?>" />
                <input type="hidden" name="baha_form_rendered_at" value="<?php echo esc_attr($rendered_at); ?>" />
                <input type="hidden" id="baha-form-rendered-unix-ms" name="baha_form_rendered_unix_ms" value="<?php echo esc_attr($rendered_unix_ms); ?>" />
                <input type="hidden" id="baha-submit-duration-ms" name="baha_submit_duration_ms" value="" />
                <input type="hidden" id="baha-attribution-context" name="baha_attribution_context" value="" />
                <input type="hidden" name="baha_pixel_platform_event_contexts" value="<?php echo esc_attr(wp_json_encode($platform_event_contexts)); ?>" />
                <input type="hidden" name="country_code" value="<?php echo esc_attr($v['country_code']); ?>" />
                <input type="hidden" name="postal_code" value="<?php echo esc_attr($v['postal_code']); ?>" />
                <input type="hidden" id="baha-digital-spa-cart" name="baha_digital_spa_cart" value="" />
                <input type="hidden" id="baha-oms-upsell" name="baha_oms_upsell" value="" />
                <div style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden;" aria-hidden="true">
                    <label for="baha-checkout-company"><?php esc_html_e('Company', 'cod-scale-bridge'); ?></label>
                    <input type="text" id="baha-checkout-company" name="baha_checkout_company" value="" autocomplete="off" tabindex="-1" />
                </div>

                <h3 class="baha-checkout-title"><?php echo esc_html($schema['title']); ?></h3>
                <p class="baha-checkout-intro"><?php esc_html_e('Review the product, then enter the delivery details needed to confirm the order.', 'cod-scale-bridge'); ?></p>

                <div class="baha-checkout-section baha-checkout-section--product">
                    <h4><?php echo esc_html($schema['section_titles']['product']); ?></h4>

                    <?php if (! empty($schema['product'])) { ?>
                        <?php $this->output_product_backed_fields($schema['product'], $v, $schema['variations_ui'] ?? []); ?>
                    <?php } elseif (! empty($schema['manual_product_allowed'])) { ?>
                        <?php $this->output_manual_product_fields($v); ?>
                    <?php } else { ?>
                        <div class="baha-checkout-notice baha-checkout-notice--error">
                            <?php echo esc_html($this->checkout_unavailable_message($schema)); ?>
                        </div>
                    <?php } ?>

                    <?php $this->output_digital_spa_uploads($schema); ?>
                    <?php $this->output_upsell_selector($schema); ?>
                </div>

                <div class="baha-checkout-section baha-checkout-section--customer">
                    <h4><?php echo esc_html($schema['section_titles']['customer']); ?></h4>

                    <div class="baha-checkout-row">
                        <?php $this->output_schema_field($schema, 'customer_name', $v['customer_name'], 'text', true); ?>
                        <?php $this->output_schema_field($schema, 'customer_phone', $v['customer_phone'], 'tel', true); ?>
                    </div>
                    <?php $this->output_schema_field($schema, 'customer_email', $v['customer_email'], 'email'); ?>
                </div>

                <?php if ($this->has_visible_delivery_fields($schema)) { ?>
                    <div class="baha-checkout-section baha-checkout-section--delivery">
                        <h4><?php echo esc_html($schema['section_titles']['delivery']); ?></h4>

                        <?php $this->output_location_fields($schema, $v, $location_data); ?>

                        <?php $this->output_schema_field($schema, 'address', $v['address'], 'textarea'); ?>
                        <?php $this->output_schema_field($schema, 'notes', $v['notes'], 'textarea'); ?>
                    </div>
                <?php } ?>

                <?php if ($this->has_visible_shipping_methods($schema)) { ?>
                    <div class="baha-checkout-section baha-checkout-section--shipping">
                        <h4><?php esc_html_e('Shipping Method', 'cod-scale-bridge'); ?></h4>
                        <?php $this->output_shipping_selector($schema, $selected_shipping); ?>
                    </div>
                <?php } ?>

                <div class="baha-checkout-section baha-checkout-section--summary">
                    <h4><?php esc_html_e('Order summary', 'cod-scale-bridge'); ?></h4>
                    <?php $this->output_price_summary($schema, $selected_shipping); ?>
                </div>

                <?php if ($can_submit) { ?>
                    <div class="baha-checkout-submit">
                        <button type="submit" name="baha_checkout_submit" value="1" class="baha-checkout-btn" data-processing-text="<?php echo esc_attr($schema['messages']['processing_text']); ?>">
                            <span class="baha-checkout-btn-text"><?php echo esc_html($schema['button_text']); ?></span>
                        </button>
                    </div>
                <?php } elseif (! $product_available) { ?>
                    <div class="baha-checkout-notice baha-checkout-notice--error">
                        <?php esc_html_e('This product is not available right now.', 'cod-scale-bridge'); ?>
                    </div>
                <?php } ?>
            </form>
        </div>

        <?php ob_start(); ?>
        (function() {
            var qty = document.getElementById('baha-quantity');
            var price = document.getElementById('baha-unit-price');
            var variant = document.getElementById('baha-product-variant');
            var variantButtons = document.querySelectorAll('[data-baha-variant-button]');
            var variationLabel = document.getElementById('baha-variation-label');
            var wilayaSelect = document.getElementById('baha-wilaya');
            var communeSelect = document.getElementById('baha-commune');
            var locationCommunes = <?php echo wp_json_encode(is_array($location_data) ? ($location_data['communes'] ?? []) : []); ?>;
            var shippingRates = <?php echo wp_json_encode(array_values($schema['digital_spa']['shipping_rates']['rates'] ?? [])); ?>;
            var shippingMethod = document.getElementById('baha-shipping-method');
            var shippingLabel = document.getElementById('baha-shipping-label');
            var shippingFee = document.getElementById('baha-shipping-fee');
            var shippingCards = document.querySelectorAll('[data-baha-shipping-card]');
            var subtotalEl = document.getElementById('baha-summary-subtotal');
            var quantityEl = document.getElementById('baha-summary-quantity');
            var shippingEl = document.getElementById('baha-summary-shipping');
            var discountRow = document.getElementById('baha-summary-discount-row');
            var discountEl = document.getElementById('baha-summary-discount');
            var totalEl = document.getElementById('baha-summary-total');
            var unitPriceLabel = document.getElementById('baha-unit-price-label');
            var comparePriceLabel = document.getElementById('baha-compare-price-label');
            var productImage = document.getElementById('baha-product-image');
            var stockBadge = document.getElementById('baha-stock-badge');
            var form = document.getElementById('baha-checkout-form');
            var renderedUnixMs = document.getElementById('baha-form-rendered-unix-ms');
            var submitDuration = document.getElementById('baha-submit-duration-ms');
            var digitalSpaCartInput = document.getElementById('baha-digital-spa-cart');
            var omsUpsellInput = document.getElementById('baha-oms-upsell');
            var upsellInputs = document.querySelectorAll('[data-baha-upsell]');
            var upsellOffers = <?php echo wp_json_encode(array_values($this->active_upsell_offers($schema))); ?>;
            var upsellShippingCap = <?php echo wp_json_encode($schema['digital_spa']['upsells']['shipping_discount_cap'] ?? null); ?>;
            var currency = <?php echo wp_json_encode($this->schema_currency($schema)); ?>;
            var showPriceChange = <?php echo wp_json_encode(! empty($schema['variations_ui']['show_price_change'])); ?>;
            var submitButton = form ? form.querySelector('.baha-checkout-btn') : null;
            var submitText = submitButton ? submitButton.querySelector('.baha-checkout-btn-text') : null;

            if (!qty || !price || !subtotalEl || !totalEl) {
                return;
            }

            function formatMoney(value) {
                return Number(value || 0).toLocaleString();
            }

            function decimalString(value) {
                return (Math.max(0, Number(value) || 0)).toFixed(2);
            }

            function normalizeLocation(value) {
                return String(value || '').trim().toLowerCase();
            }

            function selectedWilayaValue() {
                if (!wilayaSelect || !wilayaSelect.options || wilayaSelect.selectedIndex < 0) {
                    return '';
                }

                var option = wilayaSelect.options[wilayaSelect.selectedIndex];
                return option ? (option.value || option.textContent || '') : '';
            }

            function selectedCommuneValue() {
                return communeSelect ? communeSelect.value || '' : '';
            }

            function shippingRateForLocation() {
                if (!Array.isArray(shippingRates) || shippingRates.length === 0) {
                    return null;
                }

                var wilaya = normalizeLocation(selectedWilayaValue());
                var commune = normalizeLocation(selectedCommuneValue());
                var wilayaFallback = null;

                for (var index = 0; index < shippingRates.length; index += 1) {
                    var rate = shippingRates[index] || {};
                    var rateWilaya = normalizeLocation(rate.wilaya);
                    var rateCommune = normalizeLocation(rate.commune);

                    if (!rateWilaya || rateWilaya !== wilaya) {
                        continue;
                    }

                    if (commune) {
                        if (rateCommune === commune) {
                            return rate;
                        }
                    }

                    if (!rateCommune) {
                        if (!wilayaFallback) {
                            wilayaFallback = rate;
                        }
                    }
                }

                return wilayaFallback;
            }

            function shippingRateFeeForMethod(rate, methodKey, methodType, fallback) {
                if (!rate) {
                    return fallback;
                }

                var key = normalizeLocation(methodKey);
                var type = normalizeLocation(methodType);
                var fee = (key === 'desk' || key === 'stop_desk' || key === 'pickup' || type === 'desk' || type === 'pickup')
                    ? rate.desk
                    : rate.home;

                return fee === null || fee === undefined || fee === '' ? fallback : Number(fee) || 0;
            }

            function updateShippingCardsForLocation() {
                var rate = shippingRateForLocation();

                shippingCards.forEach(function(card) {
                    var fallbackFee = Number(card.getAttribute('data-default-fee') || card.getAttribute('data-fee') || '0') || 0;
                    var nextFee = shippingRateFeeForMethod(rate, card.getAttribute('data-key'), card.getAttribute('data-type'), fallbackFee);
                    var price = card.querySelector('[data-baha-shipping-price]');

                    card.setAttribute('data-fee', decimalString(nextFee));
                    if (price) {
                        price.textContent = formatMoney(nextFee);
                    }

                    if (card.classList.contains('is-selected')) {
                        if (shippingFee) {
                            shippingFee.value = decimalString(nextFee);
                        }
                    }
                });
            }

            function selectedUpsellState(subtotal, shipping, quantity, unitPrice) {
                var selectedMap = {};
                var selectedKeys = [];
                var selectedOffers = [];
                var discount = 0;
                var shippingDiscount = 0;
                var bundlePriceAdjustment = 0;
                var displayQuantity = Math.max(1, parseInt(quantity || '1', 10) || 1);
                var displaySubtotal = Math.max(0, subtotal);

                upsellInputs.forEach(function(input) {
                    if (input.checked) {
                        selectedMap[input.value] = true;
                    }
                });

                upsellOffers.forEach(function(offer) {
                    if (!selectedMap[offer.key]) {
                        return;
                    }

                    var offerDiscount = 0;
                    var discountValue = parseFloat(offer.discount_value || '0') || 0;
                    var selectedShippingDiscount = 0;
                    var selectedBundleAdjustment = 0;
                    var offerQuantity = Math.max(1, parseInt(offer.quantity || '1', 10) || 1);
                    var offerPrice = Math.max(0, parseFloat(offer.price || '0') || 0);
                    var regularTotal = Math.max(0, parseFloat(offer.regular_total || '0') || 0);

                    if (regularTotal <= 0) {
                        if (offerQuantity > 1) {
                            if (Number(unitPrice || 0) > 0) {
                                regularTotal = offerQuantity * (Number(unitPrice || 0) || 0);
                            }
                        }
                    }

                    if (offerPrice > 0) {
                        if (regularTotal > offerPrice) {
                            selectedBundleAdjustment = regularTotal - offerPrice;
                            offerDiscount += selectedBundleAdjustment;
                            bundlePriceAdjustment += selectedBundleAdjustment;
                            displayQuantity = Math.max(displayQuantity, offerQuantity);
                            displaySubtotal = Math.max(displaySubtotal, regularTotal);
                        }
                    }

                    if (offer.discount_type === 'fixed') {
                        offerDiscount += discountValue;
                    } else if (offer.discount_type === 'percent') {
                        offerDiscount += Math.max(0, displaySubtotal) * (discountValue / 100);
                    }

                    if (offer.free_shipping) {
                        var shippingPart = Math.max(0, shipping);
                        var offerShippingDiscount = Math.max(0, parseFloat(offer.shipping_discount || '0') || 0);
                        if (offerShippingDiscount > 0) {
                            shippingPart = Math.min(shippingPart, offerShippingDiscount);
                        }
                        if (upsellShippingCap !== null && upsellShippingCap !== '') {
                            shippingPart = Math.min(shippingPart, Math.max(0, parseFloat(upsellShippingCap) || 0));
                        }
                        shippingDiscount += shippingPart;
                        offerDiscount += shippingPart;
                        selectedShippingDiscount = shippingPart;
                    }

                    discount += offerDiscount;
                    selectedKeys.push(offer.key);
                    selectedOffers.push({
                        key: offer.key,
                        label: offer.label,
                        description: offer.description || '',
                        product_id: offer.product_id || null,
                        discount_type: offer.discount_type || 'none',
                        discount_value: decimalString(discountValue),
                        free_shipping: !!offer.free_shipping,
                        shipping_discount: decimalString(selectedShippingDiscount),
                        quantity: offerQuantity,
                        price: decimalString(offerPrice),
                        regular_total: decimalString(regularTotal),
                        unit_price: decimalString(offer.unit_price || 0),
                        savings: decimalString(offer.savings || 0),
                        savings_percent: Math.max(0, parseInt(offer.savings_percent || '0', 10) || 0),
                        best_deal: !!offer.best_deal,
                        badge_text: offer.badge_text || '',
                        helper_text: offer.helper_text || '',
                        color_count: Math.max(0, parseInt(offer.color_count || '0', 10) || 0),
                        bundle_price_adjustment: decimalString(selectedBundleAdjustment),
                        discount_amount: decimalString(offerDiscount)
                    });
                });

                return {
                    enabled: upsellOffers.length > 0,
                    selected_keys: selectedKeys,
                    selected_offers: selectedOffers,
                    discount_amount: decimalString(discount),
                    shipping_discount: decimalString(shippingDiscount),
                    bundle_price_adjustment: decimalString(bundlePriceAdjustment),
                    free_shipping: shippingDiscount > 0,
                    display_quantity: displayQuantity,
                    display_subtotal: decimalString(displaySubtotal),
                    display_shipping: decimalString(shipping),
                    display_total: decimalString(Math.max(0, displaySubtotal + shipping - discount)),
                    currency: currency,
                    source: 'wordpress_bridge'
                };
            }

            function syncDigitalSpaInputs(subtotal, shipping, upsellState) {
                var cart = {
                    subtotal: upsellState.display_subtotal || decimalString(subtotal),
                    shipping: decimalString(shipping),
                    discount: upsellState.discount_amount,
                    total: upsellState.display_total,
                    currency: currency,
                    source: 'wordpress_bridge'
                };

                if (digitalSpaCartInput) {
                    digitalSpaCartInput.value = JSON.stringify(cart);
                }
                if (omsUpsellInput) {
                    omsUpsellInput.value = JSON.stringify(upsellState);
                }
            }

            function applyVariantData(source) {
                if (!source || !price) {
                    return;
                }

                price.value = source.getAttribute('data-price') || price.value;
                if (variant) {
                    variant.value = source.getAttribute('data-variant-id') || source.value || variant.value;
                }
                if (variationLabel) {
                    variationLabel.value = source.getAttribute('data-label') || source.textContent || '';
                }
                if (unitPriceLabel) {
                    unitPriceLabel.textContent = formatMoney(price.value);
                }
                if (comparePriceLabel && showPriceChange) {
                    var comparePrice = parseFloat(source.getAttribute('data-compare-price') || '0') || 0;
                    comparePriceLabel.textContent = comparePrice > parseFloat(price.value || '0') ? formatMoney(comparePrice) : '';
                    comparePriceLabel.style.display = comparePrice > parseFloat(price.value || '0') ? 'inline' : 'none';
                } else if (comparePriceLabel) {
                    comparePriceLabel.textContent = '';
                    comparePriceLabel.style.display = 'none';
                }
                if (productImage && source.getAttribute('data-image')) {
                    productImage.setAttribute('src', source.getAttribute('data-image'));
                }
                if (stockBadge) {
                    var stock = source.getAttribute('data-stock') || '';
                    stockBadge.textContent = stock.replace(/_/g, ' ') || stockBadge.textContent;
                    stockBadge.className = 'baha-stock-badge baha-stock-badge--' + stock.replace(/[^a-z0-9_-]/g, '');
                }
                if (submitButton && form.getAttribute('data-submitting') !== '1') {
                    submitButton.disabled = source.getAttribute('data-stock') === 'out_of_stock';
                }
                if (source.getAttribute('data-max-qty')) {
                    qty.setAttribute('max', source.getAttribute('data-max-qty'));
                    if (parseInt(qty.value, 10) > parseInt(source.getAttribute('data-max-qty'), 10)) {
                        qty.value = source.getAttribute('data-max-qty');
                    }
                }
            }

            function syncVariant() {
                if (!variant || !price) {
                    return;
                }

                if (variant.tagName === 'SELECT') {
                    applyVariantData(variant.options[variant.selectedIndex]);
                }
            }

            function updateTotal() {
                syncVariant();
                var q = parseInt(qty.value) || 0;
                var p = parseFloat(price.value) || 0;
                var shipping = parseFloat(shippingFee ? shippingFee.value : '0') || 0;
                var subtotal = q * p;
                var upsellState = selectedUpsellState(subtotal, shipping, q, p);
                var displayQuantity = parseInt(upsellState.display_quantity || q, 10) || q;
                var displaySubtotal = parseFloat(upsellState.display_subtotal || subtotal) || subtotal;
                if (quantityEl) {
                    quantityEl.textContent = String(displayQuantity);
                }
                subtotalEl.textContent = formatMoney(displaySubtotal);
                if (shippingEl) {
                    shippingEl.textContent = formatMoney(shipping);
                }
                var discount = parseFloat(upsellState.discount_amount || '0') || 0;
                if (discountEl) {
                    discountEl.textContent = formatMoney(discount);
                }
                if (discountRow) {
                    discountRow.style.display = discount > 0 ? 'flex' : 'none';
                }
                totalEl.textContent = formatMoney(Math.max(0, displaySubtotal + shipping - discount));
                syncDigitalSpaInputs(subtotal, shipping, upsellState);
            }

            function clampQuantity() {
                var min = parseInt(qty.getAttribute('min'), 10) || 1;
                var max = parseInt(qty.getAttribute('max'), 10) || 99;
                var value = parseInt(qty.value, 10) || min;
                qty.value = Math.max(min, Math.min(max, value));
            }

            qty.addEventListener('input', function() {
                clampQuantity();
                updateTotal();
            });

            document.querySelectorAll('[data-baha-qty]').forEach(function(button) {
                button.addEventListener('click', function() {
                    var delta = parseInt(button.getAttribute('data-baha-qty'), 10) || 0;
                    qty.value = (parseInt(qty.value, 10) || 1) + delta;
                    clampQuantity();
                    updateTotal();
                });
            });

            if (price.type !== 'hidden') {
                price.addEventListener('input', updateTotal);
            }
            if (variant) {
                variant.addEventListener('change', updateTotal);
            }
            upsellInputs.forEach(function(input) {
                input.addEventListener('change', function() {
                    var card = input.closest('[data-baha-upsell-card]');
                    if (card) {
                        card.classList.toggle('is-selected', input.checked);
                        card.setAttribute('aria-checked', input.checked ? 'true' : 'false');
                    }
                    updateTotal();
                });
            });
            if (wilayaSelect && communeSelect && locationCommunes) {
                wilayaSelect.addEventListener('change', function() {
                    syncCommunes('');
                    updateShippingCardsForLocation();
                    updateTotal();
                });
                communeSelect.addEventListener('change', function() {
                    updateShippingCardsForLocation();
                    updateTotal();
                });
                syncCommunes(communeSelect.getAttribute('data-selected') || '');
            }
            variantButtons.forEach(function(button) {
                button.addEventListener('click', function() {
                    variantButtons.forEach(function(other) {
                        other.classList.remove('is-selected');
                        other.setAttribute('aria-pressed', 'false');
                    });
                    button.classList.add('is-selected');
                    button.setAttribute('aria-pressed', 'true');
                    applyVariantData(button);
                    updateTotal();
                });
            });
            shippingCards.forEach(function(card) {
                card.addEventListener('click', function() {
                    shippingCards.forEach(function(other) {
                        other.classList.remove('is-selected');
                        other.setAttribute('aria-pressed', 'false');
                    });
                    card.classList.add('is-selected');
                    card.setAttribute('aria-pressed', 'true');
                    if (shippingMethod) {
                        shippingMethod.value = card.getAttribute('data-key') || '';
                    }
                    if (shippingLabel) {
                        shippingLabel.value = card.getAttribute('data-label') || '';
                    }
                    if (shippingFee) {
                        shippingFee.value = card.getAttribute('data-fee') || '0';
                    }
                    updateTotal();
                });
            });
            if (form && renderedUnixMs && submitDuration) {
                form.addEventListener('submit', function(event) {
                    if (form.getAttribute('data-submitting') === '1') {
                        event.preventDefault();
                        return false;
                    }
                    var rendered = parseInt(renderedUnixMs.value, 10) || Date.now();
                    submitDuration.value = Math.max(0, Date.now() - rendered);
                    form.setAttribute('data-submitting', '1');
                    if (submitButton) {
                        submitButton.disabled = true;
                        submitButton.classList.add('is-loading');
                        if (submitText) {
                            submitText.textContent = submitButton.getAttribute('data-processing-text') || 'Processing...';
                        }
                    }
                });
            }
            var selectedVariantButton = document.querySelector('[data-baha-variant-button].is-selected');
            if (selectedVariantButton) {
                applyVariantData(selectedVariantButton);
            }
            updateShippingCardsForLocation();
            updateTotal();

            function syncCommunes(preferred) {
                var selected = wilayaSelect.options[wilayaSelect.selectedIndex];
                var code = selected ? selected.getAttribute('data-code') : '';
                var communes = code && locationCommunes[code] ? locationCommunes[code] : [];
                communeSelect.innerHTML = '';

                var placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = communeSelect.getAttribute('data-placeholder') || '';
                communeSelect.appendChild(placeholder);

                communes.forEach(function(name) {
                    var option = document.createElement('option');
                    option.value = name;
                    option.textContent = name;
                    if (preferred && preferred === name) {
                        option.selected = true;
                    }
                    communeSelect.appendChild(option);
                });

                if (preferred && communes.indexOf(preferred) === -1) {
                    var preserved = document.createElement('option');
                    preserved.value = preferred;
                    preserved.textContent = preferred;
                    preserved.selected = true;
                    communeSelect.appendChild(preserved);
                }

                communeSelect.disabled = communes.length === 0;
            }
        })();
        <?php $this->enqueue_inline_script(ob_get_clean()); ?>
        <?php if (! $runtime_enabled) { ?>
            <?php $this->output_attribution_collector_script($schema); ?>
            <?php $this->output_pixel_bootstrap_script($schema); ?>
            <?php $this->output_tiktok_pixel_bootstrap_script($schema); ?>
            <?php $this->output_google_tag_bootstrap_script($schema); ?>
            <?php $this->output_snapchat_pixel_bootstrap_script($schema); ?>
        <?php } ?>
        </div>
        <?php
    }

    /**
     * Render SaaS product-backed checkout controls.
     *
     * @param  array  $product
     * @param  array  $v
     * @param  array  $variations_ui
     */
    private function output_product_backed_fields($product, $v, $variations_ui = [])
    {
        $variations_ui = array_replace($this->default_digital_spa_schema()['variations_ui'], is_array($variations_ui) ? $variations_ui : []);
        $selected_variant_id = absint($v['baha_product_variant_id'] ?: ($product['selection']['selected_variant_id'] ?? 0));
        $selected_variant = $this->selected_variant($product, $selected_variant_id);
        $unit_price = $selected_variant ? (float) $selected_variant['price'] : (float) $product['price'];
        $compare_at_price = $selected_variant ? (float) ($selected_variant['compare_at_price'] ?? 0) : (float) ($product['compare_at_price'] ?? 0);
        $currency = $selected_variant['currency'] ?? $product['currency'];
        $image_url = ! empty($variations_ui['show_variant_images'])
            ? ($selected_variant['image_url'] ?? $product['image_url'])
            : $product['image_url'];
        $stock = $selected_variant['stock'] ?? $product['stock'];
        $bounds = $this->quantity_bounds($stock);
        $show_price_change = ! empty($variations_ui['show_price_change']);
        $show_stock = ! empty($variations_ui['show_stock']);
        $render_variant_buttons = ! empty($variations_ui['enabled']) && count($product['variants'] ?? []) <= 20;
        ?>
        <div class="baha-checkout-product-card <?php echo ! $this->is_product_available($product) ? 'is-unavailable' : ''; ?>">
            <?php if (! empty($image_url)) { ?>
                <img id="baha-product-image" class="baha-checkout-product-image" src="<?php echo esc_url($image_url); ?>" alt="<?php echo esc_attr($product['name']); ?>" />
            <?php } else { ?>
                <div id="baha-product-image-placeholder" class="baha-checkout-product-image baha-checkout-product-image--placeholder" aria-hidden="true">
                    <span><?php esc_html_e('No image', 'cod-scale-bridge'); ?></span>
                </div>
            <?php } ?>
            <div class="baha-checkout-product-details">
                <strong class="baha-checkout-product-name"><?php echo esc_html($product['name']); ?></strong>
                <?php if (! empty($product['short_description'])) { ?>
                    <p><?php echo esc_html($product['short_description']); ?></p>
                <?php } ?>
                <div class="baha-checkout-product-meta">
                    <span class="baha-checkout-product-price">
                        <span id="baha-unit-price-label"><?php echo esc_html(number_format($unit_price)); ?></span>
                        <?php echo esc_html($currency); ?>
                    </span>
                    <span id="baha-compare-price-label" class="baha-checkout-compare-price" style="<?php echo $show_price_change && $compare_at_price > $unit_price ? '' : 'display:none;'; ?>">
                        <?php echo $show_price_change ? esc_html(number_format($compare_at_price)) : ''; ?>
                    </span>
                    <?php if ($show_stock) { ?>
                        <span id="baha-stock-badge" class="baha-stock-badge baha-stock-badge--<?php echo esc_attr($stock['status']); ?>">
                            <?php echo esc_html($this->stock_label($stock)); ?>
                        </span>
                    <?php } ?>
                </div>
            </div>
        </div>

        <input type="hidden" name="baha_product_id" value="<?php echo esc_attr($product['id']); ?>" />
        <input type="hidden" id="baha-product-name" name="product_name" value="<?php echo esc_attr($product['name']); ?>" />
        <input type="hidden" id="baha-unit-price" name="unit_price" value="<?php echo esc_attr($unit_price); ?>" />
        <input type="hidden" id="baha-variation-label" name="variation_label" value="<?php echo esc_attr($selected_variant ? $this->variant_label($selected_variant) : ''); ?>" />

        <?php if (! empty($product['variants'])) { ?>
            <div class="baha-checkout-field">
                <span class="baha-checkout-label"><?php esc_html_e('Options', 'cod-scale-bridge'); ?> <span class="required">*</span></span>
                <?php if ($render_variant_buttons) { ?>
                    <input type="hidden" id="baha-product-variant" name="baha_product_variant_id" value="<?php echo esc_attr($selected_variant['id'] ?? ''); ?>" required />
                    <div class="baha-variant-options" role="group" aria-label="<?php esc_attr_e('Product options', 'cod-scale-bridge'); ?>">
                        <?php foreach ($product['variants'] as $variant) { ?>
                            <?php $label = $this->variant_label($variant); ?>
                            <button type="button"
                                class="baha-variant-pill <?php echo (int) $variant['id'] === (int) ($selected_variant['id'] ?? 0) ? 'is-selected' : ''; ?>"
                                data-baha-variant-button="1"
                                data-variant-id="<?php echo esc_attr($variant['id']); ?>"
                                data-price="<?php echo esc_attr((float) $variant['price']); ?>"
                                data-compare-price="<?php echo esc_attr((float) ($variant['compare_at_price'] ?? 0)); ?>"
                                data-label="<?php echo esc_attr($label); ?>"
                                data-image="<?php echo ! empty($variations_ui['show_variant_images']) ? esc_url($variant['image_url'] ?? '') : ''; ?>"
                                data-stock="<?php echo esc_attr($variant['stock']['status'] ?? 'unknown'); ?>"
                                data-max-qty="<?php echo esc_attr($this->quantity_bounds($variant['stock'] ?? [])['max']); ?>"
                                aria-pressed="<?php echo (int) $variant['id'] === (int) ($selected_variant['id'] ?? 0) ? 'true' : 'false'; ?>">
                                <span><?php echo esc_html($label); ?></span>
                                <?php if ($show_price_change) { ?>
                                    <small><?php echo esc_html(number_format((float) $variant['price']).' '.$variant['currency']); ?></small>
                                <?php } ?>
                            </button>
                        <?php } ?>
                    </div>
                <?php } else { ?>
                    <select id="baha-product-variant" name="baha_product_variant_id" required>
                        <?php foreach ($product['variants'] as $variant) { ?>
                            <?php $label = $this->variant_label($variant); ?>
                            <option value="<?php echo esc_attr($variant['id']); ?>"
                                data-variant-id="<?php echo esc_attr($variant['id']); ?>"
                                data-price="<?php echo esc_attr((float) $variant['price']); ?>"
                                data-compare-price="<?php echo esc_attr((float) ($variant['compare_at_price'] ?? 0)); ?>"
                                data-label="<?php echo esc_attr($label); ?>"
                                data-image="<?php echo ! empty($variations_ui['show_variant_images']) ? esc_url($variant['image_url'] ?? '') : ''; ?>"
                                data-stock="<?php echo esc_attr($variant['stock']['status'] ?? 'unknown'); ?>"
                                data-max-qty="<?php echo esc_attr($this->quantity_bounds($variant['stock'] ?? [])['max']); ?>"
                                <?php selected((int) $variant['id'], $selected_variant_id); ?>>
                                <?php echo esc_html($show_price_change ? $label.' - '.number_format((float) $variant['price']).' '.$variant['currency'] : $label); ?>
                            </option>
                        <?php } ?>
                    </select>
                <?php } ?>
            </div>
        <?php } ?>

        <?php $this->output_quantity_stepper($v['quantity'], $bounds); ?>
        <?php
    }

    /**
     * Render the original manual product fields.
     *
     * @param  array  $v
     */
    private function output_manual_product_fields($v)
    {
        ?>
        <div class="baha-checkout-field">
            <label for="baha-product-name"><?php esc_html_e('Product Name', 'cod-scale-bridge'); ?> <span class="required">*</span></label>
            <input type="text" id="baha-product-name" name="product_name" value="<?php echo esc_attr($v['product_name']); ?>" required />
        </div>

        <div class="baha-checkout-row baha-checkout-row--product">
            <?php $this->output_quantity_stepper($v['quantity'], ['min' => 1, 'max' => 99], true); ?>
            <div class="baha-checkout-field baha-checkout-field--half">
                <label for="baha-unit-price"><?php esc_html_e('Unit Price (DZD)', 'cod-scale-bridge'); ?> <span class="required">*</span></label>
                <input type="number" id="baha-unit-price" name="unit_price" value="<?php echo esc_attr($v['unit_price']); ?>" min="0" step="0.01" required />
            </div>
        </div>
        <?php
    }

    /**
     * Render accessible quantity controls.
     *
     * @param  int  $quantity
     * @param  array  $bounds
     * @param  bool  $half_width
     */
    private function output_quantity_stepper($quantity, $bounds, $half_width = false)
    {
        $min = max(1, (int) ($bounds['min'] ?? 1));
        $max = max($min, min(99, (int) ($bounds['max'] ?? 99)));
        $quantity = max($min, min($max, (int) $quantity ?: $min));
        $class = 'baha-checkout-field baha-quantity-field'.($half_width ? ' baha-checkout-field--half' : '');
        ?>
        <div class="<?php echo esc_attr($class); ?>">
            <label for="baha-quantity"><?php esc_html_e('Quantity', 'cod-scale-bridge'); ?> <span class="required">*</span></label>
            <div class="baha-quantity-stepper">
                <button type="button" class="baha-quantity-btn" data-baha-qty="-1" aria-label="<?php esc_attr_e('Decrease quantity', 'cod-scale-bridge'); ?>">-</button>
                <input type="number" id="baha-quantity" name="quantity" value="<?php echo esc_attr($quantity); ?>" min="<?php echo esc_attr($min); ?>" max="<?php echo esc_attr($max); ?>" required />
                <button type="button" class="baha-quantity-btn" data-baha-qty="1" aria-label="<?php esc_attr_e('Increase quantity', 'cod-scale-bridge'); ?>">+</button>
            </div>
        </div>
        <?php
    }

    /**
     * Render schema-driven shipping cards.
     *
     * @param  array  $schema
     * @param  array|null  $selected
     */
    private function output_shipping_selector($schema, $selected)
    {
        $selected = $selected ?: ['key' => '', 'label' => '', 'fee' => 0];
        ?>
        <input type="hidden" id="baha-shipping-method" name="shipping_method" value="<?php echo esc_attr($selected['key']); ?>" />
        <input type="hidden" id="baha-shipping-label" name="shipping_label" value="<?php echo esc_attr($selected['label']); ?>" />
        <input type="hidden" id="baha-shipping-fee" name="shipping_fee" value="<?php echo esc_attr((float) $selected['fee']); ?>" />
        <div class="baha-shipping-options" role="group" aria-label="<?php esc_attr_e('Shipping methods', 'cod-scale-bridge'); ?>">
            <?php foreach ($this->visible_shipping_methods($schema) as $method) { ?>
                <?php $logo_url = $this->shipping_method_logo($schema, $method); ?>
                <button type="button"
                    class="baha-shipping-card <?php echo $method['key'] === $selected['key'] ? 'is-selected' : ''; ?>"
                    data-baha-shipping-card="1"
                    data-key="<?php echo esc_attr($method['key']); ?>"
                    data-type="<?php echo esc_attr($method['type'] ?? $method['key']); ?>"
                    data-label="<?php echo esc_attr($method['label']); ?>"
                    data-fee="<?php echo esc_attr((float) $method['fee']); ?>"
                    data-default-fee="<?php echo esc_attr((float) $method['fee']); ?>"
                    aria-pressed="<?php echo $method['key'] === $selected['key'] ? 'true' : 'false'; ?>">
                    <span class="baha-shipping-card-header">
                        <?php if ($logo_url !== '') { ?>
                            <img class="baha-shipping-card-logo" src="<?php echo esc_url($logo_url); ?>" alt="<?php echo esc_attr($method['courier'] ?: $method['label']); ?>" />
                        <?php } ?>
                        <span class="baha-shipping-card-title"><?php echo esc_html($method['label']); ?></span>
                    </span>
                    <?php if (! empty($method['description'])) { ?>
                        <span class="baha-shipping-card-description"><?php echo esc_html($method['description']); ?></span>
                    <?php } ?>
                    <?php if (! empty($method['courier'])) { ?>
                        <span class="baha-shipping-card-description"><?php echo esc_html($method['courier']); ?></span>
                    <?php } ?>
                    <strong><span data-baha-shipping-price="1"><?php echo esc_html(number_format((float) $method['fee'])); ?></span> <?php echo esc_html($this->schema_currency($schema)); ?></strong>
                </button>
            <?php } ?>
        </div>
        <p class="baha-checkout-help"><?php esc_html_e('Shipping is shown for checkout clarity. Final delivery handling remains managed in COD Scale.', 'cod-scale-bridge'); ?></p>
        <?php
    }

    /**
     * @param  array  $schema
     * @param  array  $method
     * @return string
     */
    private function shipping_method_logo($schema, $method)
    {
        if (! empty($method['courier_logo_url'])) {
            return (string) $method['courier_logo_url'];
        }

        return (string) ($schema['digital_spa']['shipping_rates']['courier_logo_url'] ?? '');
    }

    /**
     * Render Digital SPA upload controls.
     *
     * @param  array  $schema
     */
    private function output_digital_spa_uploads($schema)
    {
        if (! $this->digital_spa_uploads_enabled($schema)) {
            return;
        }

        $uploads = $schema['digital_spa']['uploads'];
        $allowed_types = $this->sanitize_upload_types($uploads['allowed_types'] ?? []);
        $accept = implode(',', array_map(fn ($type) => '.'.$type, $allowed_types));
        ?>
        <div class="baha-checkout-field baha-upload-field">
            <label for="baha-upload-files">
                <?php echo esc_html($uploads['field_label']); ?>
                <?php if (! empty($uploads['required'])) { ?>
                    <span class="required">*</span>
                <?php } ?>
            </label>
            <div class="baha-upload-dropzone">
                <input
                    type="file"
                    id="baha-upload-files"
                    name="baha_upload_files[]"
                    class="baha-upload-input"
                    accept="<?php echo esc_attr($accept); ?>"
                    multiple
                    <?php echo ! empty($uploads['required']) ? 'required' : ''; ?>
                    data-max-files="<?php echo esc_attr((int) $uploads['max_files']); ?>"
                    data-max-size-mb="<?php echo esc_attr((int) $uploads['max_file_size_mb']); ?>"
                />
                <span class="baha-upload-dropzone-title"><?php esc_html_e('Choose files to attach', 'cod-scale-bridge'); ?></span>
                <span class="baha-upload-dropzone-meta">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: 1: max file count, 2: max file size, 3: allowed file extensions */
                        __('Up to %1$d files, %2$d MB each. Accepted: %3$s', 'cod-scale-bridge'),
                        (int) $uploads['max_files'],
                        (int) $uploads['max_file_size_mb'],
                        implode(', ', $allowed_types)
                    ));
        ?>
                </span>
            </div>
            <?php if (! empty($uploads['help_text'])) { ?>
                <p class="baha-checkout-help"><?php echo esc_html($uploads['help_text']); ?></p>
            <?php } ?>
        </div>
        <?php
    }

    /**
     * Render Digital SPA upsell controls.
     *
     * @param  array  $schema
     */
    private function output_upsell_selector($schema)
    {
        $offers = $this->active_upsell_offers($schema);

        if (empty($offers)) {
            return;
        }
        ?>
        <div class="baha-checkout-field baha-upsell-field baha-upsell-container" id="baha-upsell-container">
            <div class="baha-upsell-header">
                <span class="baha-checkout-label baha-upsell-header-title"><?php esc_html_e('Recommended add-ons', 'cod-scale-bridge'); ?></span>
                <span class="baha-upsell-header-subtitle"><?php esc_html_e('Choose bundle offers and shipping savings before confirming.', 'cod-scale-bridge'); ?></span>
            </div>
            <div class="baha-upsell-grid baha-upsell-offers-grid" role="group" aria-label="<?php esc_attr_e('Recommended add-ons', 'cod-scale-bridge'); ?>">
                <?php foreach ($offers as $offer) { ?>
                    <label class="baha-upsell-card baha-upsell-offer" data-baha-upsell-card="1" aria-checked="false">
                        <input
                            type="checkbox"
                            name="baha_upsells[]"
                            value="<?php echo esc_attr($offer['key']); ?>"
                            data-baha-upsell="1"
                            data-key="<?php echo esc_attr($offer['key']); ?>"
                        />
                        <span class="baha-upsell-card-main">
                            <span class="baha-upsell-title"><?php echo esc_html($offer['label']); ?></span>
                            <?php $offer_details = $this->upsell_detail_label($schema, $offer); ?>
                            <?php if ($offer_details !== '') { ?>
                                <span class="baha-upsell-description"><?php echo esc_html($offer_details); ?></span>
                            <?php } ?>
                            <?php if (! empty($offer['description'])) { ?>
                                <span class="baha-upsell-description"><?php echo esc_html($offer['description']); ?></span>
                            <?php } ?>
                            <?php if (! empty($offer['helper_text'])) { ?>
                                <span class="baha-upsell-helper"><?php echo esc_html($offer['helper_text']); ?></span>
                            <?php } ?>
                        </span>
                        <span class="baha-upsell-badge"><?php echo esc_html($this->upsell_badge_label($schema, $offer)); ?></span>
                    </label>
                <?php } ?>
            </div>
        </div>
        <?php
    }

    /**
     * @param  array  $schema
     * @param  array  $offer
     * @return string
     */
    private function upsell_badge_label($schema, $offer)
    {
        $currency = $this->schema_currency($schema);

        if (! empty($offer['badge_text'])) {
            return $offer['badge_text'];
        }

        if (! empty($offer['best_deal'])) {
            return __('Best deal', 'cod-scale-bridge');
        }

        if ((float) ($offer['savings_percent'] ?? 0) > 0) {
            return sprintf(
                /* translators: %s: savings percent */
                __('Save %s%%', 'cod-scale-bridge'),
                (int) $offer['savings_percent']
            );
        }

        if (! empty($offer['free_shipping'])) {
            return __('Shipping discount', 'cod-scale-bridge');
        }

        if ($offer['discount_type'] === 'fixed' && (float) $offer['discount_value'] > 0) {
            return sprintf(
                /* translators: 1: discount amount, 2: currency */
                __('Save %1$s %2$s', 'cod-scale-bridge'),
                number_format((float) $offer['discount_value']),
                $currency
            );
        }

        if ($offer['discount_type'] === 'percent' && (float) $offer['discount_value'] > 0) {
            return sprintf(
                /* translators: %s: discount percent */
                __('Save %s%%', 'cod-scale-bridge'),
                rtrim(rtrim(number_format((float) $offer['discount_value'], 2, '.', ''), '0'), '.')
            );
        }

        return __('Add to order', 'cod-scale-bridge');
    }

    /**
     * @param  array  $schema
     * @param  array  $offer
     * @return string
     */
    private function upsell_detail_label($schema, $offer)
    {
        $currency = $this->schema_currency($schema);
        $details = [];
        $quantity = max(1, (int) ($offer['quantity'] ?? 1));

        if ($quantity > 1) {
            $details[] = sprintf(
                /* translators: %d: quantity */
                _n('%d piece', '%d pieces', $quantity, 'cod-scale-bridge'),
                $quantity
            );
        }

        if ((int) ($offer['color_count'] ?? 0) > 0) {
            $details[] = sprintf(
                /* translators: %d: color count */
                _n('%d color', '%d colors', (int) $offer['color_count'], 'cod-scale-bridge'),
                (int) $offer['color_count']
            );
        }

        if ((float) ($offer['price'] ?? 0) > 0) {
            $details[] = number_format((float) $offer['price']).' '.$currency;
        }

        if (! empty($offer['free_shipping'])) {
            $shipping_discount = (float) ($offer['shipping_discount'] ?? 0);
            $details[] = $shipping_discount > 0
                ? sprintf(
                    /* translators: 1: shipping discount amount, 2: currency */
                    __('Shipping discount %1$s %2$s', 'cod-scale-bridge'),
                    number_format($shipping_discount),
                    $currency
                )
                : __('Shipping discount', 'cod-scale-bridge');
        }

        return implode(' - ', $details);
    }

    /**
     * Render subtotal, shipping, and total summary.
     *
     * @param  array  $schema
     * @param  array|null  $selected_shipping
     */
    private function output_price_summary($schema, $selected_shipping)
    {
        $currency = $this->schema_currency($schema);
        ?>
        <div class="baha-price-summary" id="baha-price-summary" aria-live="polite">
            <div class="baha-price-summary-row">
                <span><?php esc_html_e('Quantity', 'cod-scale-bridge'); ?></span>
                <strong><span id="baha-summary-quantity">1</span></strong>
            </div>
            <div class="baha-price-summary-row">
                <span><?php esc_html_e('Subtotal', 'cod-scale-bridge'); ?></span>
                <strong><span id="baha-summary-subtotal">0</span> <?php echo esc_html($currency); ?></strong>
            </div>
            <?php if ($this->has_visible_shipping_methods($schema)) { ?>
                <div class="baha-price-summary-row">
                    <span><?php esc_html_e('Shipping', 'cod-scale-bridge'); ?></span>
                    <strong><span id="baha-summary-shipping"><?php echo esc_html(number_format((float) ($selected_shipping['fee'] ?? 0))); ?></span> <?php echo esc_html($currency); ?></strong>
                </div>
            <?php } else { ?>
                <span id="baha-summary-shipping" style="display:none;">0</span>
            <?php } ?>
            <div class="baha-price-summary-row baha-price-summary-row--discount" id="baha-summary-discount-row" style="display:none;">
                <span><?php esc_html_e('Offer savings', 'cod-scale-bridge'); ?></span>
                <strong>-<span id="baha-summary-discount">0</span> <?php echo esc_html($currency); ?></strong>
            </div>
            <div class="baha-price-summary-row baha-price-summary-row--total">
                <span><?php esc_html_e('Total COD', 'cod-scale-bridge'); ?></span>
                <strong><span id="baha-summary-total">0</span> <?php echo esc_html($currency); ?></strong>
            </div>
            <?php if ($this->has_visible_shipping_methods($schema)) { ?>
                <p class="baha-price-summary-note"><?php esc_html_e('Displayed shipping is checkout context until server-side shipping rules are added.', 'cod-scale-bridge'); ?></p>
            <?php } ?>
        </div>
        <?php
    }

    /**
     * @param  array  $schema
     * @return bool
     */
    private function digital_spa_uploads_enabled($schema)
    {
        return ! empty($schema['digital_spa']['uploads']['enabled']);
    }

    /**
     * @param  array  $schema
     * @return bool
     */
    private function digital_spa_upsells_enabled($schema)
    {
        return ! empty($schema['digital_spa']['upsells']['enabled']) && ! empty($this->active_upsell_offers($schema));
    }

    /**
     * @param  array  $schema
     * @return array
     */
    private function active_upsell_offers($schema)
    {
        if (empty($schema['digital_spa']['upsells']['enabled'])) {
            return [];
        }

        $offers = [];
        foreach ((array) ($schema['digital_spa']['upsells']['offers'] ?? []) as $offer) {
            if (! is_array($offer) || empty($offer['active']) || empty($offer['key']) || empty($offer['label'])) {
                continue;
            }

            $offers[$offer['key']] = $offer;
        }

        return $offers;
    }

    /**
     * @return array
     */
    private function selected_upsell_keys_from_post()
    {
        if (! isset($_POST['baha_checkout_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['baha_checkout_nonce'])), self::NONCE_CHECKOUT)) {
            return [];
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each array value is reduced with sanitize_key() below.
        $posted = isset($_POST['baha_upsells']) ? wp_unslash($_POST['baha_upsells']) : [];
        $posted = is_array($posted) ? $posted : [$posted];
        $selected = [];

        foreach ($posted as $key) {
            $key = sanitize_key($key);
            if ($key !== '') {
                $selected[$key] = $key;
            }
        }

        return array_values($selected);
    }

    /**
     * @param  array  $schema
     * @param  array  $selected_keys
     * @param  int  $quantity
     * @return int
     */
    private function quantity_for_selected_upsell($schema, $selected_keys, $quantity)
    {
        $offers = $this->active_upsell_offers($schema);
        $resolved_quantity = max(1, (int) $quantity);

        foreach ((array) $selected_keys as $key) {
            if (! isset($offers[$key])) {
                continue;
            }

            $offer = $offers[$key];
            $offer_quantity = max(1, (int) ($offer['quantity'] ?? 1));
            $offer_price = max(0, (float) ($offer['price'] ?? 0));

            if ($offer_price > 0 && $offer_quantity > $resolved_quantity) {
                $resolved_quantity = $offer_quantity;
            }
        }

        return $resolved_quantity;
    }

    /**
     * @param  array  $schema
     * @param  array  $selected_keys
     * @param  float  $subtotal
     * @param  float  $shipping
     * @param  int  $quantity
     * @param  float  $unit_price
     * @return array
     */
    private function selected_upsell_summary($schema, $selected_keys, $subtotal, $shipping, $quantity = 1, $unit_price = 0.0)
    {
        $offers = $this->active_upsell_offers($schema);
        $selected = [];
        $discount = 0.0;
        $shipping_discount = 0.0;
        $bundle_price_adjustment = 0.0;
        $display_quantity = max(1, (int) $quantity);
        $display_subtotal = max(0, (float) $subtotal);
        $cap = $schema['digital_spa']['upsells']['shipping_discount_cap'] ?? null;

        foreach ((array) $selected_keys as $key) {
            if (! isset($offers[$key])) {
                continue;
            }

            $offer = $offers[$key];
            $offer_discount = 0.0;
            $selected_shipping_discount = 0.0;
            $selected_bundle_adjustment = 0.0;
            $offer_quantity = max(1, (int) ($offer['quantity'] ?? 1));
            $offer_price = max(0, (float) ($offer['price'] ?? 0));
            $regular_total = max(0, (float) ($offer['regular_total'] ?? 0));

            if ($regular_total <= 0 && $offer_quantity > 1 && (float) $unit_price > 0) {
                $regular_total = $offer_quantity * (float) $unit_price;
            }

            if ($offer_price > 0 && $regular_total > $offer_price) {
                $selected_bundle_adjustment = $regular_total - $offer_price;
                $offer_discount += $selected_bundle_adjustment;
                $bundle_price_adjustment += $selected_bundle_adjustment;
                $display_quantity = max($display_quantity, $offer_quantity);
                $display_subtotal = max($display_subtotal, $regular_total);
            }

            if ($offer['discount_type'] === 'fixed') {
                $offer_discount += (float) $offer['discount_value'];
            } elseif ($offer['discount_type'] === 'percent') {
                $offer_discount += max(0, $display_subtotal) * ((float) $offer['discount_value'] / 100);
            }

            if (! empty($offer['free_shipping'])) {
                $shipping_part = max(0, (float) $shipping);
                $offer_shipping_discount = max(0, (float) ($offer['shipping_discount'] ?? 0));
                if ($offer_shipping_discount > 0) {
                    $shipping_part = min($shipping_part, $offer_shipping_discount);
                }
                if ($cap !== null && $cap !== '') {
                    $shipping_part = min($shipping_part, max(0, (float) $cap));
                }
                $shipping_discount += $shipping_part;
                $offer_discount += $shipping_part;
                $selected_shipping_discount = $shipping_part;
            }

            $discount += $offer_discount;
            $selected[] = [
                'key' => $offer['key'],
                'label' => $offer['label'],
                'description' => $offer['description'] ?? '',
                'product_id' => $offer['product_id'] ?? null,
                'discount_type' => $offer['discount_type'] ?? 'none',
                'discount_value' => $this->decimal_string($offer['discount_value'] ?? 0),
                'free_shipping' => ! empty($offer['free_shipping']),
                'shipping_discount' => $this->decimal_string($selected_shipping_discount),
                'quantity' => $offer_quantity,
                'price' => $this->decimal_string($offer_price),
                'regular_total' => $this->decimal_string($regular_total),
                'unit_price' => $this->decimal_string($offer['unit_price'] ?? 0),
                'savings' => $this->decimal_string($offer['savings'] ?? 0),
                'savings_percent' => max(0, (int) ($offer['savings_percent'] ?? 0)),
                'best_deal' => ! empty($offer['best_deal']),
                'badge_text' => $offer['badge_text'] ?? '',
                'helper_text' => $offer['helper_text'] ?? '',
                'color_count' => max(0, (int) ($offer['color_count'] ?? 0)),
                'bundle_price_adjustment' => $this->decimal_string($selected_bundle_adjustment),
                'discount_amount' => $this->decimal_string($offer_discount),
            ];
        }

        $display_total = max(0, (float) $display_subtotal + (float) $shipping - $discount);

        return [
            'enabled' => $this->digital_spa_upsells_enabled($schema),
            'selected_keys' => array_values(array_map(fn ($offer) => $offer['key'], $selected)),
            'selected_offers' => $selected,
            'discount_amount' => $this->decimal_string($discount),
            'shipping_discount' => $this->decimal_string($shipping_discount),
            'bundle_price_adjustment' => $this->decimal_string($bundle_price_adjustment),
            'free_shipping' => $shipping_discount > 0,
            'display_quantity' => $display_quantity,
            'display_subtotal' => $this->decimal_string($display_subtotal),
            'display_shipping' => $this->decimal_string($shipping),
            'display_total' => $this->decimal_string($display_total),
            'currency' => $this->schema_currency($schema),
            'source' => 'wordpress_bridge',
        ];
    }

    /**
     * @param  array  $schema
     * @return array{files: array, errors: array, transport?: array}
     */
    private function checkout_upload_metadata($schema)
    {
        if (! isset($_POST['baha_checkout_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['baha_checkout_nonce'])), self::NONCE_CHECKOUT)) {
            return ['files' => [], 'errors' => []];
        }

        if (! $this->digital_spa_uploads_enabled($schema) || empty($_FILES['baha_upload_files'])) {
            return ['files' => [], 'errors' => []];
        }

        $settings = $schema['digital_spa']['uploads'];
        $max_files = max(1, (int) ($settings['max_files'] ?? 3));
        $max_bytes = max(1, (int) ($settings['max_file_size_mb'] ?? 5)) * 1024 * 1024;
        $allowed_types = $this->sanitize_upload_types($settings['allowed_types'] ?? []);
        // The file array cannot be sanitized as a scalar. Every field is validated
        // below, and only the bounded, accepted subset is forwarded to COD Scale.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $files = wp_unslash($_FILES['baha_upload_files']);
        $names = is_array($files['name'] ?? null) ? $files['name'] : [$files['name'] ?? ''];
        $types = is_array($files['type'] ?? null) ? $files['type'] : [$files['type'] ?? ''];
        $tmp_names = is_array($files['tmp_name'] ?? null) ? $files['tmp_name'] : [$files['tmp_name'] ?? ''];
        $sizes = is_array($files['size'] ?? null) ? $files['size'] : [$files['size'] ?? 0];
        $errors = is_array($files['error'] ?? null) ? $files['error'] : [$files['error'] ?? UPLOAD_ERR_NO_FILE];
        $normalized = [];
        $transport = [
            'name' => [],
            'type' => [],
            'tmp_name' => [],
            'error' => [],
            'size' => [],
        ];
        $validation_errors = [];
        $seen_files = 0;

        foreach ($names as $index => $name) {
            $error = (int) ($errors[$index] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE || trim((string) $name) === '') {
                continue;
            }

            $seen_files++;
            if ($seen_files > $max_files) {
                $validation_errors[] = sprintf(
                    /* translators: %d: maximum number of upload files */
                    __('You can attach up to %d files.', 'cod-scale-bridge'),
                    $max_files
                );
                break;
            }

            if ($error !== UPLOAD_ERR_OK) {
                $validation_errors[] = __('One attached file could not be read. Please choose it again.', 'cod-scale-bridge');

                continue;
            }

            $clean_name = $this->sanitize_upload_filename($name);
            $extension = strtolower(pathinfo($clean_name, PATHINFO_EXTENSION));
            $size = max(0, (int) ($sizes[$index] ?? 0));
            $tmp_name = sanitize_text_field((string) ($tmp_names[$index] ?? ''));

            if ($extension === '' || ! in_array($extension, $allowed_types, true)) {
                $validation_errors[] = sprintf(
                    /* translators: %s: comma-separated allowed file extensions */
                    __('Allowed upload types are: %s.', 'cod-scale-bridge'),
                    implode(', ', $allowed_types)
                );

                continue;
            }

            if ($tmp_name === '' || ! is_uploaded_file($tmp_name) || ! is_readable($tmp_name)) {
                $validation_errors[] = __('One attached file could not be verified. Please choose it again.', 'cod-scale-bridge');

                continue;
            }

            $checked = function_exists('wp_check_filetype_and_ext')
                ? wp_check_filetype_and_ext($tmp_name, $clean_name)
                : [];
            $checked_extension = strtolower((string) ($checked['ext'] ?? $extension));
            $checked_mime = sanitize_mime_type((string) ($checked['type'] ?? ($types[$index] ?? 'application/octet-stream')));

            if ($checked_extension === '' || ! in_array($checked_extension, $allowed_types, true) || $checked_mime === '') {
                $validation_errors[] = __('One attached file type could not be verified.', 'cod-scale-bridge');

                continue;
            }

            if ($size > $max_bytes) {
                $validation_errors[] = sprintf(
                    /* translators: %d: maximum file size in megabytes */
                    __('Each upload must be %d MB or smaller.', 'cod-scale-bridge'),
                    (int) ($settings['max_file_size_mb'] ?? 5)
                );

                continue;
            }

            $normalized[] = [
                'original_name' => $clean_name,
                'extension' => $checked_extension,
                'mime_type' => $checked_mime,
                'size' => $size,
                'stored' => false,
                'source' => 'wordpress_bridge_pending_private_storage',
            ];
            $transport['name'][] = $clean_name;
            $transport['type'][] = $checked_mime;
            $transport['tmp_name'][] = $tmp_name;
            $transport['error'][] = UPLOAD_ERR_OK;
            $transport['size'][] = $size;
        }

        return [
            'files' => $normalized,
            'errors' => array_values(array_unique($validation_errors)),
            'transport' => $normalized === [] ? [] : $transport,
        ];
    }

    /**
     * @param  mixed  $filename
     * @return string
     */
    private function sanitize_upload_filename($filename)
    {
        if (function_exists('sanitize_file_name')) {
            return sanitize_file_name((string) $filename);
        }

        return preg_replace('/[^A-Za-z0-9._-]/', '-', basename((string) $filename)) ?: 'upload';
    }

    /**
     * @param  mixed  $value
     * @return string
     */
    private function decimal_string($value)
    {
        return number_format(max(0, (float) $value), 2, '.', '');
    }

    /**
     * @param  array  $schema
     * @return bool
     */
    private function has_visible_shipping_methods($schema)
    {
        return ! empty($schema['shipping_methods']['enabled']) && ! empty($this->visible_shipping_methods($schema));
    }

    /**
     * @param  array  $schema
     * @return array
     */
    private function visible_shipping_methods($schema)
    {
        $methods = [];

        foreach ((array) ($schema['shipping_methods']['methods'] ?? []) as $method) {
            if (! is_array($method) || empty($method['visible'])) {
                continue;
            }

            $methods[] = $method;
        }

        return $methods;
    }

    /**
     * @param  array  $schema
     * @param  string  $requested_key
     * @return array|null
     */
    private function selected_shipping_method($schema, $requested_key = '')
    {
        $methods = $this->visible_shipping_methods($schema);

        if (empty($methods)) {
            return null;
        }

        foreach ($methods as $method) {
            if ($requested_key !== '' && $method['key'] === $requested_key) {
                return $method;
            }
        }

        return $methods[0];
    }

    /**
     * @param  array  $schema
     * @return string
     */
    private function schema_currency($schema)
    {
        if (! empty($schema['product']['currency'])) {
            return sanitize_text_field((string) $schema['product']['currency']);
        }

        return 'DZD';
    }

    /**
     * @param  array  $schema
     * @return string
     */
    private function checkout_style_vars($schema)
    {
        $theme = $schema['theme'] ?? [];
        $font_family = $this->theme_font_family_value($theme['font_family'] ?? 'cairo');
        $vars = [
            '--baha-primary-color' => $schema['primary_color'] ?? '#2b6cb0',
            '--baha-button-color' => $theme['button_color'] ?? ($schema['primary_color'] ?? '#2b6cb0'),
            '--baha-button-text-color' => $theme['button_text_color'] ?? '#ffffff',
            '--baha-form-background' => $theme['background_color'] ?? '#ffffff',
            '--baha-text-color' => $theme['text_color'] ?? '#1a202c',
            '--baha-border-color' => $theme['border_color'] ?? '#e2e8f0',
            '--baha-radius' => $this->theme_radius_value($theme['radius'] ?? 'medium'),
            '--baha-font-family' => $font_family,
        ];
        $style = [];

        foreach ($vars as $key => $value) {
            $style[] = $key.': '.$value;
        }

        $style[] = 'font-family: '.$font_family;

        if (! empty($theme['direction']) && in_array($theme['direction'], ['rtl', 'ltr'], true)) {
            $style[] = 'direction: '.$theme['direction'];
        }

        return implode('; ', $style).';';
    }

    /**
     * @param  array  $schema
     * @return string
     */
    private function thank_you_style_vars($schema)
    {
        $thank_you = is_array($schema['behavior']['thank_you'] ?? null) ? $schema['behavior']['thank_you'] : [];
        $style = $this->checkout_style_vars($schema);
        $vars = [
            '--baha-form-background' => $thank_you['card_background_color'] ?? '#ffffff',
            '--baha-text-color' => $thank_you['text_color'] ?? '#0f172a',
            '--baha-primary-color' => $thank_you['accent_color'] ?? '#f59e0b',
            '--baha-border-color' => $thank_you['border_color'] ?? '#e2e8f0',
        ];

        foreach ($vars as $key => $value) {
            $style .= $key.': '.$value.';';
        }

        return $style;
    }

    /**
     * @param  array  $schema
     * @return string
     */
    private function thank_you_page_style_vars($schema)
    {
        $thank_you = is_array($schema['behavior']['thank_you'] ?? null) ? $schema['behavior']['thank_you'] : [];

        return 'background: '.($thank_you['background_color'] ?? '#f8fafc').'; color: '.($thank_you['text_color'] ?? '#0f172a').';';
    }

    /**
     * @param  string  $font_family
     * @return string
     */
    private function theme_font_family_value($font_family)
    {
        $font_family = sanitize_key((string) $font_family);
        $map = [
            'cairo' => "system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Tahoma, sans-serif",
            'tajawal' => "system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Tahoma, sans-serif",
            'almarai' => "system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Tahoma, sans-serif",
            'ibm-plex-arabic' => "system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Tahoma, sans-serif",
            'noto-sans-arabic' => "system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Tahoma, sans-serif",
            'system' => "system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif",
        ];

        return $map[$font_family] ?? $map['system'];
    }

    /**
     * @param  string  $radius
     * @return string
     */
    private function theme_radius_value($radius)
    {
        $radius = sanitize_key((string) $radius);
        $map = [
            'none' => '0px',
            'small' => '6px',
            'medium' => '8px',
            'large' => '12px',
            'pill' => '999px',
        ];

        return $map[$radius] ?? $map['medium'];
    }

    /**
     * @param  array  $stock
     * @return array
     */
    private function quantity_bounds($stock)
    {
        $max = 99;

        if (is_array($stock) && isset($stock['quantity']) && (int) $stock['quantity'] > 0) {
            $max = min($max, (int) $stock['quantity']);
        }

        return [
            'min' => 1,
            'max' => max(1, $max),
        ];
    }

    /**
     * @param  array  $product
     * @return bool
     */
    private function is_product_available($product)
    {
        $stock = $product['stock'] ?? [];

        if (is_array($stock) && ($stock['status'] ?? '') === 'out_of_stock') {
            return false;
        }

        return true;
    }

    /**
     * @param  array  $stock
     * @return string
     */
    private function stock_label($stock)
    {
        if (! is_array($stock)) {
            return __('Stock status unknown', 'cod-scale-bridge');
        }

        $status = $stock['status'] ?? 'unknown';
        $quantity = $stock['quantity'] ?? null;

        if ($status === 'in_stock' && $quantity !== null) {
            return sprintf(
                /* translators: %d: stock quantity */
                __('In stock (%d)', 'cod-scale-bridge'),
                (int) $quantity
            );
        }

        if ($status === 'in_stock') {
            return __('In stock', 'cod-scale-bridge');
        }

        if ($status === 'out_of_stock') {
            return __('Out of stock', 'cod-scale-bridge');
        }

        if ($status === 'on_backorder') {
            return __('Available on backorder', 'cod-scale-bridge');
        }

        return sanitize_text_field((string) ($stock['display'] ?? __('Stock status unknown', 'cod-scale-bridge')));
    }

    /**
     * @param  array  $product
     * @param  int  $selected_variant_id
     * @return array|null
     */
    private function selected_variant($product, $selected_variant_id)
    {
        foreach (($product['variants'] ?? []) as $variant) {
            if ((int) $variant['id'] === (int) $selected_variant_id) {
                return $variant;
            }
        }

        return $product['variants'][0] ?? null;
    }

    /**
     * @param  array  $variant
     * @return string
     */
    private function variant_label($variant)
    {
        if (! empty($variant['name'])) {
            return $variant['name'];
        }

        if (! empty($variant['options'])) {
            return implode(' / ', array_values($variant['options']));
        }

        return __('Default option', 'cod-scale-bridge');
    }

    /**
     * Render Algerian wilaya/commune selectors when local data is available.
     *
     * @param  array  $schema
     * @param  array  $values
     * @param  array|null  $location_data
     */
    private function output_location_fields($schema, $values, $location_data)
    {
        $wilaya_visible = ! empty($schema['fields']['wilaya']['visible']);
        $commune_visible = ! empty($schema['fields']['commune']['visible']);

        if (! $wilaya_visible && ! $commune_visible) {
            return;
        }

        if (! is_array($location_data) || empty($location_data['wilayas']) || empty($location_data['communes'])) {
            ?>
            <div class="baha-checkout-row">
                <?php $this->output_schema_field($schema, 'wilaya', $values['wilaya'], 'text', true); ?>
                <?php $this->output_schema_field($schema, 'commune', $values['commune'], 'text', true); ?>
            </div>
            <?php

            return;
        }

        $selected_code = $this->selected_wilaya_code($location_data, $values['wilaya']);
        ?>
        <div class="baha-checkout-row baha-checkout-row--location">
            <?php if ($wilaya_visible) { ?>
                <?php $this->output_wilaya_select($schema, $values['wilaya'], $location_data, $selected_code); ?>
            <?php } ?>
            <?php if ($commune_visible) { ?>
                <?php $this->output_commune_select($schema, $values['commune'], $location_data, $selected_code, $wilaya_visible); ?>
            <?php } ?>
        </div>
        <?php
    }

    /**
     * @param  array  $schema
     * @param  string  $selected_value
     * @param  array  $location_data
     * @param  string  $selected_code
     */
    private function output_wilaya_select($schema, $selected_value, $location_data, $selected_code)
    {
        $field = $schema['fields']['wilaya'];
        $required = ! empty($field['required']);
        ?>
        <div class="baha-checkout-field baha-checkout-field--half">
            <label for="baha-wilaya">
                <?php echo esc_html($field['label']); ?>
                <?php if ($required) { ?>
                    <span class="required">*</span>
                <?php } ?>
            </label>
            <select id="baha-wilaya" name="wilaya" <?php echo $required ? 'required' : ''; ?>>
                <option value=""><?php echo esc_html($field['placeholder'] ?: __('Select wilaya', 'cod-scale-bridge')); ?></option>
                <?php foreach ($location_data['wilayas'] as $wilaya) { ?>
                    <option value="<?php echo esc_attr($wilaya['value']); ?>"
                        data-code="<?php echo esc_attr($wilaya['code']); ?>"
                        <?php selected($wilaya['code'], $selected_code); ?>>
                        <?php echo esc_html($wilaya['label']); ?>
                    </option>
                <?php } ?>
                <?php if ($selected_value !== '' && $selected_code === '') { ?>
                    <option value="<?php echo esc_attr($selected_value); ?>" selected>
                        <?php echo esc_html($selected_value); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <?php
    }

    /**
     * @param  array  $schema
     * @param  string  $selected_value
     * @param  array  $location_data
     * @param  string  $selected_code
     * @param  bool  $wilaya_visible
     */
    private function output_commune_select($schema, $selected_value, $location_data, $selected_code, $wilaya_visible)
    {
        if (! $wilaya_visible) {
            $this->output_schema_field($schema, 'commune', $selected_value, 'text', true);

            return;
        }

        $field = $schema['fields']['commune'];
        $required = ! empty($field['required']);
        $communes = $selected_code ? ($location_data['communes'][$selected_code] ?? []) : [];
        ?>
        <div class="baha-checkout-field baha-checkout-field--half">
            <label for="baha-commune">
                <?php echo esc_html($field['label']); ?>
                <?php if ($required) { ?>
                    <span class="required">*</span>
                <?php } ?>
            </label>
            <select id="baha-commune"
                name="commune"
                data-selected="<?php echo esc_attr($selected_value); ?>"
                data-placeholder="<?php echo esc_attr($field['placeholder'] ?: __('Select commune', 'cod-scale-bridge')); ?>"
                <?php echo $required ? 'required' : ''; ?>
                <?php echo empty($communes) ? 'disabled' : ''; ?>>
                <option value=""><?php echo esc_html($field['placeholder'] ?: __('Select commune', 'cod-scale-bridge')); ?></option>
                <?php foreach ($communes as $commune) { ?>
                    <option value="<?php echo esc_attr($commune); ?>" <?php selected($commune, $selected_value); ?>>
                        <?php echo esc_html($commune); ?>
                    </option>
                <?php } ?>
                <?php if ($selected_value !== '' && ! in_array($selected_value, $communes, true)) { ?>
                    <option value="<?php echo esc_attr($selected_value); ?>" selected>
                        <?php echo esc_html($selected_value); ?>
                    </option>
                <?php } ?>
            </select>
        </div>
        <?php
    }

    /**
     * @return array|null
     */
    private function algeria_location_data()
    {
        $wilayas = $this->load_location_json('wilayas.json');
        $communes = $this->load_location_json('communes.json');

        if (! is_array($wilayas) || ! is_array($communes)) {
            return null;
        }

        $normalized_wilayas = [];

        foreach ($wilayas as $wilaya) {
            if (! is_array($wilaya) || empty($wilaya['code']) || empty($wilaya['name_fr'])) {
                continue;
            }

            $number = isset($wilaya['number']) ? str_pad((string) (int) $wilaya['number'], 2, '0', STR_PAD_LEFT) : '';
            $normalized_wilayas[] = [
                'code' => sanitize_text_field((string) $wilaya['code']),
                'value' => sanitize_text_field((string) $wilaya['name_fr']),
                'label' => trim($number.' - '.sanitize_text_field((string) $wilaya['name_fr'])),
            ];
        }

        $normalized_communes = [];

        foreach ($communes as $code => $items) {
            $normalized_communes[sanitize_text_field((string) $code)] = array_values(array_filter(array_map('sanitize_text_field', (array) $items)));
        }

        return [
            'wilayas' => $normalized_wilayas,
            'communes' => $normalized_communes,
        ];
    }

    /**
     * @param  string  $filename
     * @return mixed
     */
    private function load_location_json($filename)
    {
        $path = BAHA_ECOM_BRIDGE_PATH.'assets/data/'.$filename;

        if (! file_exists($path) || ! is_readable($path)) {
            return null;
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            return null;
        }

        $data = json_decode($contents, true);

        return json_last_error() === JSON_ERROR_NONE ? $data : null;
    }

    /**
     * @param  array  $location_data
     * @param  string  $selected_value
     * @return string
     */
    private function selected_wilaya_code($location_data, $selected_value)
    {
        $selected_value = trim((string) $selected_value);

        if ($selected_value === '') {
            return '';
        }

        foreach ($location_data['wilayas'] as $wilaya) {
            if (
                strcasecmp($selected_value, $wilaya['value']) === 0
                || strcasecmp($selected_value, $wilaya['code']) === 0
                || strcasecmp($selected_value, $wilaya['label']) === 0
            ) {
                return $wilaya['code'];
            }
        }

        return '';
    }

    /**
     * Output one SaaS schema-controlled field.
     *
     * @param  array  $schema
     * @param  string  $key
     * @param  mixed  $value
     * @param  string  $type
     * @param  bool  $half_width
     */
    private function output_schema_field($schema, $key, $value, $type = 'text', $half_width = false)
    {
        if (empty($schema['fields'][$key]) || empty($schema['fields'][$key]['visible'])) {
            return;
        }

        $field = $schema['fields'][$key];
        $required = ! empty($field['required']);
        $id = 'baha-'.str_replace('_', '-', $key);
        $class = 'baha-checkout-field'.($half_width ? ' baha-checkout-field--half' : '');
        ?>
        <div class="<?php echo esc_attr($class); ?>">
            <label for="<?php echo esc_attr($id); ?>">
                <?php echo esc_html($field['label']); ?>
                <?php if ($required) { ?>
                    <span class="required">*</span>
                <?php } ?>
            </label>

            <?php if ($type === 'textarea') { ?>
                <textarea id="<?php echo esc_attr($id); ?>"
                    name="<?php echo esc_attr($key); ?>"
                    rows="3"
                    placeholder="<?php echo esc_attr($field['placeholder']); ?>"
                    <?php echo $required ? 'required' : ''; ?>><?php echo esc_textarea($value); ?></textarea>
            <?php } else { ?>
                <input type="<?php echo esc_attr($type); ?>"
                    id="<?php echo esc_attr($id); ?>"
                    name="<?php echo esc_attr($key); ?>"
                    value="<?php echo esc_attr($value); ?>"
                    placeholder="<?php echo esc_attr($field['placeholder']); ?>"
                    <?php echo $required ? 'required' : ''; ?> />
            <?php } ?>
        </div>
        <?php
    }

    /**
     * Check whether any delivery field should be displayed.
     *
     * @param  array  $schema
     * @return bool
     */
    private function has_visible_delivery_fields($schema)
    {
        foreach (['wilaya', 'commune', 'address', 'notes'] as $key) {
            if (! empty($schema['fields'][$key]['visible'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether a schema-controlled field is visible and required.
     *
     * @param  array  $schema
     * @param  string  $key
     * @return bool
     */
    private function is_schema_field_required($schema, $key)
    {
        return ! empty($schema['fields'][$key]['visible']) && ! empty($schema['fields'][$key]['required']);
    }

    /**
     * Replace cached schema event IDs with per-render IDs.
     *
     * @param  array  $schema
     * @param  array  $event_ids
     * @return array
     */
    private function with_render_pixel_event_ids($schema, $event_ids)
    {
        foreach ($event_ids as $event_key => $event_id) {
            if (isset($schema['pixel']['events'][$event_key])) {
                $schema['pixel']['events'][$event_key]['event_id'] = sanitize_text_field((string) $event_id);
            }
        }

        return $schema;
    }

    /**
     * Replace cached per-platform browser event IDs with per-render IDs.
     *
     * @param  array  $schema
     * @param  string  $platform
     * @param  array  $event_ids
     * @return array
     */
    private function with_render_platform_pixel_event_ids($schema, $platform, $event_ids)
    {
        foreach ($event_ids as $event_key => $event_id) {
            if (isset($schema['pixel']['platforms'][$platform]['events'][$event_key])) {
                $schema['pixel']['platforms'][$platform]['events'][$event_key]['event_id'] = sanitize_text_field((string) $event_id);
            }
        }

        return $schema;
    }

    /**
     * Decode an untrusted form JSON field only after WordPress sanitization and
     * strict payload/depth limits. Domain-specific allowlists are applied by
     * the caller after decoding.
     *
     * @param  mixed  $value
     * @param  int  $max_bytes
     * @return array
     */
    private function decode_sanitized_json_input($value, $max_bytes = 32768)
    {
        $raw = sanitize_textarea_field((string) $value);

        if ($raw === '' || strlen($raw) > max(1, (int) $max_bytes)) {
            return [];
        }

        $decoded = json_decode($raw, true, 8);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Sanitize bridge-captured attribution before sending it to Laravel.
     *
     * @param  array  $context
     * @return array
     */
    private function sanitize_attribution_context($context)
    {
        if (! is_array($context)) {
            return [];
        }

        $normalized = [
            'source_platform' => $this->sanitize_attribution_text($context['source_platform'] ?? '', 80),
            'landing_page_uuid' => sanitize_key((string) ($context['landing_page_uuid'] ?? '')),
            'placement_mode' => sanitize_key((string) ($context['placement_mode'] ?? '')),
            'click_ids' => $this->sanitize_attribution_map($context['click_ids'] ?? [], ['fbclid', 'ttclid', 'gclid', 'gbraid', 'wbraid', 'sclid'], 512),
            'cookies' => $this->sanitize_attribution_map($context['cookies'] ?? [], ['fbp', 'fbc', 'ttp', 'ga'], 255),
            'utm' => $this->sanitize_attribution_map($context['utm'] ?? [], ['source', 'medium', 'campaign', 'content', 'term'], 255),
            'landing_page' => [
                'path' => $this->sanitize_attribution_path($context['landing_page']['path'] ?? ''),
            ],
            'referrer' => [
                'host' => $this->sanitize_attribution_host($context['referrer']['host'] ?? ''),
                'path' => $this->sanitize_attribution_path($context['referrer']['path'] ?? ''),
            ],
            'captured_at' => $this->sanitize_attribution_text($context['captured_at'] ?? '', 80),
            'expires_at' => $this->sanitize_attribution_text($context['expires_at'] ?? '', 80),
            'attribution_source' => $this->sanitize_attribution_text($context['attribution_source'] ?? 'wordpress_bridge', 80),
            'storage_version' => $this->sanitize_attribution_text($context['storage_version'] ?? '2026-05', 40),
            'creator' => $this->sanitize_creator_code($context['creator'] ?? ''),
            'ref' => $this->sanitize_creator_code($context['ref'] ?? ''),
            'affiliate' => $this->sanitize_creator_code($context['affiliate'] ?? ''),
            'partner' => $this->sanitize_creator_code($context['partner'] ?? ''),
        ];

        foreach (['click_ids', 'cookies', 'utm', 'landing_page', 'referrer'] as $key) {
            $normalized[$key] = array_filter((array) $normalized[$key], static fn ($value) => $value !== '' && $value !== null && $value !== []);
        }

        return array_filter($normalized, static fn ($value) => $value !== '' && $value !== null && $value !== []);
    }

    /**
     * @param  mixed  $value
     * @return string
     */
    private function sanitize_creator_code($value)
    {
        $value = strtolower($this->sanitize_attribution_text($value, 80));
        $value = preg_replace('/[^a-z0-9_-]+/', '_', $value) ?: '';

        return trim($value, '_');
    }

    /**
     * @param  mixed  $values
     * @param  array  $allowed_keys
     * @param  int  $max_length
     * @return array
     */
    private function sanitize_attribution_map($values, $allowed_keys, $max_length)
    {
        if (! is_array($values)) {
            return [];
        }

        $clean = [];

        foreach ($allowed_keys as $key) {
            $value = $this->sanitize_attribution_text($values[$key] ?? '', $max_length);

            if ($value !== '') {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    /**
     * @param  mixed  $value
     * @param  int  $max_length
     * @return string
     */
    private function sanitize_attribution_text($value, $max_length)
    {
        if (! is_scalar($value)) {
            return '';
        }

        $value = sanitize_text_field((string) $value);

        return substr($value, 0, $max_length);
    }

    /**
     * @param  mixed  $value
     * @return string
     */
    private function sanitize_attribution_path($value)
    {
        $value = $this->sanitize_attribution_text($value, 2048);

        if ($value === '') {
            return '';
        }

        $path = wp_parse_url($value, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            $path = strtok($value, '?#') ?: '';
        }

        if ($path === '') {
            return '';
        }

        return substr('/'.ltrim(sanitize_text_field($path), '/'), 0, 2048);
    }

    /**
     * @param  mixed  $value
     * @return string
     */
    private function sanitize_attribution_host($value)
    {
        $value = strtolower($this->sanitize_attribution_text($value, 255));
        $value = preg_replace('/[^a-z0-9.\-]/', '', $value);

        return is_string($value) ? substr($value, 0, 255) : '';
    }

    /**
     * @param  mixed  $contexts
     * @return array
     */
    private function sanitize_pixel_platform_event_contexts($contexts)
    {
        if (! is_array($contexts)) {
            return [];
        }

        $sanitized = [];

        foreach ($contexts as $platform_key => $context) {
            if (! is_array($context)) {
                continue;
            }

            $platform_key = sanitize_key((string) $platform_key);
            $events = is_array($context['event_ids'] ?? null) ? $context['event_ids'] : [];
            $event_ids = [];

            foreach ($events as $event_key => $event_id) {
                $event_key = sanitize_key((string) $event_key);
                $event_id = sanitize_text_field((string) $event_id);

                if ($event_key === '' || $event_id === '') {
                    continue;
                }

                $event_ids[$event_key] = $event_id;
            }

            if ($platform_key !== '' && $event_ids !== []) {
                $sanitized[$platform_key] = [
                    'event_ids' => $event_ids,
                ];
            }
        }

        return $sanitized;
    }

    /**
     * Build browser-safe Pixel context for the SaaS order API.
     *
     * @param  array  $schema
     * @param  array  $events
     * @return array
     */
    private function pixel_context($schema, $events, $attribution_context = [], $posted_platform_contexts = [])
    {
        $platform_contexts = ! empty($posted_platform_contexts)
            ? $posted_platform_contexts
            : $this->pixel_platform_event_contexts($schema);

        if (empty($schema['pixel']['enabled']) && empty($platform_contexts)) {
            return [];
        }

        $tracking_allowed = ($schema['pixel']['consent_mode'] ?? 'disabled') !== 'required';
        $request_uri = isset($_SERVER['REQUEST_URI'])
            ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']))
            : '';
        $attribution_cookies = is_array($attribution_context['cookies'] ?? null) ? $attribution_context['cookies'] : [];

        return [
            'platform' => 'facebook',
            'event_ids' => [
                'lead' => sanitize_text_field((string) ($events['lead_event_id'] ?? '')),
                'purchase' => sanitize_text_field((string) ($events['purchase_event_id'] ?? '')),
                'initiate_checkout' => sanitize_text_field((string) ($events['initiate_checkout_event_id'] ?? '')),
            ],
            'platforms' => $platform_contexts,
            'browser' => [
                'fbp' => $tracking_allowed ? ($this->pixel_cookie('_fbp') ?: sanitize_text_field((string) ($attribution_cookies['fbp'] ?? ''))) : '',
                'fbc' => $tracking_allowed ? ($this->pixel_cookie('_fbc') ?: sanitize_text_field((string) ($attribution_cookies['fbc'] ?? ''))) : '',
                'ttp' => $tracking_allowed ? ($this->pixel_cookie('_ttp') ?: sanitize_text_field((string) ($attribution_cookies['ttp'] ?? ''))) : '',
                'page_path' => sanitize_text_field(wp_parse_url(home_url($request_uri), PHP_URL_PATH) ?: ''),
            ],
            'consent' => [
                'tracking_allowed' => $tracking_allowed,
            ],
        ];
    }

    /**
     * @param  array  $schema
     * @return array
     */
    private function pixel_platform_event_contexts($schema)
    {
        $platforms = is_array($schema['pixel']['platforms'] ?? null) ? $schema['pixel']['platforms'] : [];
        $context = [];

        foreach ($platforms as $platform_key => $platform) {
            if (! is_array($platform) || empty($platform['events'])) {
                continue;
            }

            $event_ids = [];

            foreach ((array) $platform['events'] as $event_key => $event) {
                if (! is_array($event) || empty($event['event_id'])) {
                    continue;
                }

                $event_ids[sanitize_key((string) $event_key)] = sanitize_text_field((string) $event['event_id']);
            }

            if ($event_ids !== []) {
                $context[sanitize_key((string) $platform_key)] = [
                    'event_ids' => $event_ids,
                ];
            }
        }

        return $context;
    }

    /**
     * Build a browser-safe runtime tracking contract from the checkout schema.
     *
     * @param  array  $schema
     * @return array
     */
    private function runtime_tracking_config($schema)
    {
        $pixel = is_array($schema['pixel'] ?? null) ? $schema['pixel'] : [];

        if ($pixel === []) {
            return [
                'enabled' => false,
                'preview' => false,
                'attribution_source' => 'wordpress_bridge',
            ];
        }

        $tracking = [
            'enabled' => ! empty($pixel['enabled']) || ! empty($pixel['platforms']),
            'pixel_id' => sanitize_text_field((string) ($pixel['pixel_id'] ?? '')),
            'browser_events_enabled' => ! empty($pixel['browser_events_enabled']),
            'consent_mode' => sanitize_key((string) ($pixel['consent_mode'] ?? 'disabled')),
            'conversion_strategy' => sanitize_key((string) ($pixel['conversion_strategy'] ?? 'standard_purchase_on_order')),
            'events' => $this->sanitize_runtime_event_map($pixel['events'] ?? []),
            'content' => is_array($pixel['content'] ?? null) ? $pixel['content'] : null,
            'platforms' => [],
            'preview' => false,
            'attribution_source' => 'wordpress_bridge',
        ];

        foreach ((array) ($pixel['platforms'] ?? []) as $platform_key => $platform) {
            if (! is_array($platform)) {
                continue;
            }

            $key = sanitize_key((string) $platform_key);
            $tracking['platforms'][$key] = [
                'enabled' => ! empty($platform['enabled']),
                'platform' => sanitize_key((string) ($platform['platform'] ?? $key)),
                'pixel_id' => sanitize_text_field((string) ($platform['pixel_id'] ?? '')),
                'measurement_id' => sanitize_text_field((string) ($platform['measurement_id'] ?? '')),
                'conversion_id' => sanitize_text_field((string) ($platform['conversion_id'] ?? '')),
                'purchase_conversion_label' => sanitize_text_field((string) ($platform['purchase_conversion_label'] ?? '')),
                'lead_conversion_label' => sanitize_text_field((string) ($platform['lead_conversion_label'] ?? '')),
                'lead_event_name' => sanitize_text_field((string) ($platform['lead_event_name'] ?? '')),
                'browser_events_enabled' => ! empty($platform['browser_events_enabled']),
                'server_events_enabled' => ! empty($platform['server_events_enabled']),
                'future_server_events_enabled' => ! empty($platform['future_server_events_enabled']),
                'future_capi_configured' => ! empty($platform['future_capi_configured']),
                'conversion_strategy' => sanitize_key((string) ($platform['conversion_strategy'] ?? $tracking['conversion_strategy'])),
                'allowed_events' => array_values(array_map('sanitize_text_field', (array) ($platform['allowed_events'] ?? []))),
                'events' => $this->sanitize_runtime_event_map($platform['events'] ?? []),
                'content' => is_array($platform['content'] ?? null) ? $platform['content'] : null,
            ];
        }

        return $tracking;
    }

    /**
     * @param  mixed  $events
     * @return array
     */
    private function sanitize_runtime_event_map($events)
    {
        if (! is_array($events)) {
            return [];
        }

        $sanitized = [];

        foreach ($events as $event_key => $event) {
            if (! is_array($event)) {
                continue;
            }

            $key = sanitize_key((string) $event_key);
            $sanitized[$key] = [
                'name' => sanitize_text_field((string) ($event['name'] ?? '')),
                'provider_event_name' => sanitize_text_field((string) ($event['provider_event_name'] ?? '')),
                'event_id' => sanitize_text_field((string) ($event['event_id'] ?? '')),
                'enabled' => ! empty($event['enabled']),
            ];
        }

        return $sanitized;
    }

    /**
     * @param  string  $method
     * @return string
     */
    private function delivery_type_from_shipping_method($method)
    {
        if ($method === 'home') {
            return 'home_delivery';
        }

        if (in_array($method, ['desk', 'stop_desk', 'pickup'], true)) {
            return 'stop_desk';
        }

        return sanitize_key((string) $method);
    }

    /**
     * @param  array  $schema
     * @param  string  $wilaya
     * @param  string  $commune
     * @param  string  $method
     * @return array
     */
    private function selected_shipping_rate_context($schema, $wilaya, $commune, $method)
    {
        $rate = $this->matching_shipping_rate($schema, $wilaya, $commune);

        if (! $rate) {
            return [];
        }

        $fee_key = in_array($method, ['desk', 'stop_desk', 'pickup'], true) ? 'desk' : 'home';

        return [
            'rate_source' => $schema['digital_spa']['shipping_rates']['source'] ?? 'merchant',
            'rate_fee' => $rate[$fee_key] ?? null,
            'courier' => $rate['courier'] ?? ($schema['digital_spa']['shipping_rates']['courier'] ?? ''),
            'courier_logo_url' => $rate['courier_logo_url'] ?? ($schema['digital_spa']['shipping_rates']['courier_logo_url'] ?? ''),
            'has_stop_desk' => ! empty($rate['has_stop_desk']),
            'stop_desk_provider' => $rate['stop_desk_provider'] ?? '',
            'stop_desk_centers_count' => $rate['stop_desk_centers_count'] ?? 0,
            'stop_desk_center_id' => $rate['stop_desk_center_id'] ?? '',
            'stop_desk_center_name' => $rate['stop_desk_center_name'] ?? '',
            'stop_desk_center_address' => $rate['stop_desk_center_address'] ?? '',
            'pickup_provider' => $rate['pickup_provider'] ?? '',
            'pickup_centers_count' => $rate['pickup_centers_count'] ?? 0,
            'pickup_center_id' => $rate['pickup_center_id'] ?? '',
            'pickup_center_name' => $rate['pickup_center_name'] ?? '',
            'pickup_center_address' => $rate['pickup_center_address'] ?? '',
        ];
    }

    /**
     * @param  array  $schema
     * @param  string  $wilaya
     * @param  string  $commune
     * @return array|null
     */
    private function matching_shipping_rate($schema, $wilaya, $commune)
    {
        $rates = $schema['digital_spa']['shipping_rates']['rates'] ?? [];
        $wilaya = strtolower(trim((string) $wilaya));
        $commune = strtolower(trim((string) $commune));
        $fallback = null;

        foreach ((array) $rates as $rate) {
            if (! is_array($rate)) {
                continue;
            }

            $rate_wilaya = strtolower(trim((string) ($rate['wilaya'] ?? '')));
            $rate_commune = strtolower(trim((string) ($rate['commune'] ?? '')));

            if ($rate_wilaya === '' || $rate_wilaya !== $wilaya) {
                continue;
            }

            if ($commune !== '' && $rate_commune === $commune) {
                return $rate;
            }

            if ($rate_commune === '' && $fallback === null) {
                $fallback = $rate;
            }
        }

        return $fallback;
    }

    /**
     * @param  string  $name
     * @return string
     */
    /**
     * Register dynamic fallback behavior through WordPress's script API.
     *
     * The marketplace package never emits executable script tags from PHP.
     * Dynamic values are JSON encoded inside the captured script before it is
     * attached to the already registered checkout runtime handle.
     *
     * @param  string  $script  JavaScript generated from trusted plugin code.
     */
    private function enqueue_inline_script($script)
    {
        $script = trim((string) $script);

        if ($script === '' || ! function_exists('wp_add_inline_script')) {
            return;
        }

        self::register_assets();
        wp_enqueue_script('baha-ecom-checkout-runtime');
        wp_add_inline_script('baha-ecom-checkout-runtime', $script, 'after');
    }

    private function pixel_cookie($name)
    {
        return isset($_COOKIE[$name]) ? sanitize_text_field(wp_unslash($_COOKIE[$name])) : '';
    }

    /**
     * Capture first-party attribution values and attach them to the checkout form.
     *
     * @param  array  $schema
     */
    private function output_attribution_collector_script($schema)
    {
        $tracking_allowed = ($schema['pixel']['consent_mode'] ?? 'disabled') !== 'required';

        if (! $tracking_allowed) {
            return;
        }
        ?>
        <?php ob_start(); ?>
        (function() {
            try {
                var field = document.getElementById('baha-attribution-context');
                if (!field) {
                    return;
                }

                var storageKey = 'baha_attribution';
                var storageVersion = '2026-05';
                var ttlDays = 14;
                var clickKeys = ['fbclid', 'ttclid', 'gclid', 'gbraid', 'wbraid', 'sclid'];
                var creatorKeys = ['creator', 'ref', 'affiliate', 'partner'];
                var clickAliases = {
                    ScCid: 'sclid',
                    sccid: 'sclid',
                    sc_click_id: 'sclid'
                };
                var utmMap = {
                    utm_source: 'source',
                    utm_medium: 'medium',
                    utm_campaign: 'campaign',
                    utm_content: 'content',
                    utm_term: 'term'
                };

                function clean(value, max) {
                    value = String(value || '').replace(/[\u0000-\u001f\u007f]/g, '').trim();
                    return value.substring(0, max || 255);
                }

                function cleanPath(value) {
                    try {
                        return new URL(value || window.location.href, window.location.origin).pathname || '/';
                    } catch (error) {
                        return clean(value, 2048).split(/[?#]/)[0] || '/';
                    }
                }

                function readCookie(name) {
                    var prefix = name + '=';
                    var cookies = document.cookie ? document.cookie.split(';') : [];
                    for (var i = 0; i < cookies.length; i++) {
                        var cookie = cookies[i].trim();
                        if (cookie.indexOf(prefix) === 0) {
                            return decodeURIComponent(cookie.substring(prefix.length));
                        }
                    }
                    return '';
                }

                function writeCookie(name, value) {
                    var secure = window.location.protocol === 'https:' ? '; Secure' : '';
                    document.cookie = name + '=' + encodeURIComponent(value)
                        + '; Max-Age=' + (ttlDays * 24 * 60 * 60)
                        + '; Path=/; SameSite=Lax' + secure;
                }

                function readStored() {
                    var value = '';
                    try {
                        value = window.localStorage ? window.localStorage.getItem(storageKey) : '';
                    } catch (error) {}

                    if (!value) {
                        value = readCookie(storageKey);
                    }

                    if (!value) {
                        return null;
                    }

                    try {
                        var parsed = JSON.parse(value);
                        if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
                            return null;
                        }
                        return parsed;
                    } catch (error) {
                        return null;
                    }
                }

                function writeStored(value) {
                    var encoded = JSON.stringify(value);
                    try {
                        if (window.localStorage) {
                            window.localStorage.setItem(storageKey, encoded);
                        }
                    } catch (error) {}
                    writeCookie(storageKey, encoded);
                }

                function referrer() {
                    if (!document.referrer) {
                        return {};
                    }

                    try {
                        var url = new URL(document.referrer);
                        return {
                            host: clean(url.host.toLowerCase(), 255),
                            path: cleanPath(url.href)
                        };
                    } catch (error) {
                        return {};
                    }
                }

                function inferSource(attribution) {
                    var clicks = attribution.click_ids || {};
                    var cookies = attribution.cookies || {};
                    var utm = attribution.utm || {};

                    if (clicks.fbclid || cookies.fbc) {
                        return 'facebook';
                    }
                    if (clicks.ttclid) {
                        return 'tiktok';
                    }
                    if (clicks.gclid || clicks.gbraid || clicks.wbraid) {
                        return 'google';
                    }
                    if (clicks.sclid) {
                        return 'snapchat';
                    }
                    if (attribution.creator || attribution.ref || attribution.affiliate || attribution.partner) {
                        return 'creator';
                    }
                    if (utm.source) {
                        return clean(utm.source.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, ''), 80) || 'campaign';
                    }
                    if (attribution.referrer) {
                        if (attribution.referrer.host) {
                            return 'referral';
                        }
                    }
                    return 'direct';
                }

                function shouldPruneObject(value) {
                    if (!value || typeof value !== 'object') {
                        return false;
                    }
                    if (Array.isArray(value)) {
                        return false;
                    }
                    return true;
                }

                function prune(value) {
                    Object.keys(value).forEach(function(key) {
                        if (shouldPruneObject(value[key])) {
                            prune(value[key]);
                            if (Object.keys(value[key]).length === 0) {
                                delete value[key];
                            }
                        } else if (value[key] === '' || value[key] === null || value[key] === undefined) {
                            delete value[key];
                        }
                    });
                    return value;
                }

                var params = new URLSearchParams(window.location.search || '');
                var incomingClicks = {};
                var incomingUtm = {};
                var incomingCreators = {};

                clickKeys.forEach(function(key) {
                    var value = clean(params.get(key), 512);
                    if (value) {
                        incomingClicks[key] = value;
                    }
                });
                Object.keys(clickAliases).forEach(function(param) {
                    var normalizedKey = clickAliases[param];
                    var value = clean(params.get(param), 512);
                    if (value) {
                        if (!incomingClicks[normalizedKey]) {
                            incomingClicks[normalizedKey] = value;
                        }
                    }
                });

                Object.keys(utmMap).forEach(function(param) {
                    var value = clean(params.get(param), 255);
                    if (value) {
                        incomingUtm[utmMap[param]] = value;
                    }
                });
                creatorKeys.forEach(function(key) {
                    var value = clean(params.get(key), 80)
                        .toLowerCase()
                        .replace(/[^a-z0-9_-]+/g, '_')
                        .replace(/^_+|_+$/g, '');
                    if (value) {
                        incomingCreators[key] = value;
                    }
                });

                var existing = readStored();
                var now = new Date();
                var expiresAt = new Date(now.getTime() + ttlDays * 24 * 60 * 60 * 1000);
                var currentLandingPage = {path: cleanPath(window.location.href)};
                var expired = false;
                if (existing) {
                    if (existing.expires_at) {
                        expired = new Date(existing.expires_at).getTime() < now.getTime();
                    }
                }
                var hasNewClick = Object.keys(incomingClicks).length > 0;
                var hasCreatorSignal = Object.keys(incomingCreators).length > 0;
                var campaignChanged = false;

                if (existing) {
                    if (Object.keys(incomingUtm).length > 0) {
                        campaignChanged = ['source', 'medium', 'campaign'].some(function(key) {
                            if (!incomingUtm[key]) {
                                return false;
                            }
                            return !existing.utm || incomingUtm[key] !== existing.utm[key];
                        });
                    }
                }

                var attribution = (!existing || expired || hasNewClick || hasCreatorSignal || campaignChanged)
                    ? {
                        click_ids: incomingClicks,
                        utm: incomingUtm,
                        landing_page: currentLandingPage,
                        referrer: referrer(),
                        captured_at: now.toISOString(),
                        expires_at: expiresAt.toISOString(),
                        attribution_source: 'wordpress_bridge',
                        storage_version: storageVersion
                    }
                    : existing;
                creatorKeys.forEach(function(key) {
                    if (incomingCreators[key]) {
                        attribution[key] = incomingCreators[key];
                    }
                });

                // Preserve campaign/click attribution for the configured TTL,
                // while binding this order to the page where it actually
                // converted instead of a stale URL from an earlier visit.
                attribution.landing_page = currentLandingPage;

                attribution.cookies = attribution.cookies || {};
                var fbp = clean(readCookie('_fbp'), 255);
                var fbc = clean(readCookie('_fbc'), 255);
                var ttp = clean(readCookie('_ttp'), 255);

                if (!fbc) {
                    if (attribution.click_ids) {
                        if (attribution.click_ids.fbclid) {
                            fbc = 'fb.1.' + now.getTime() + '.' + attribution.click_ids.fbclid;
                        }
                    }
                }

                if (fbp) {
                    attribution.cookies.fbp = fbp;
                }
                if (fbc) {
                    attribution.cookies.fbc = fbc;
                }
                if (ttp) {
                    attribution.cookies.ttp = ttp;
                }

                attribution.source_platform = inferSource(attribution);
                attribution.expires_at = attribution.expires_at || expiresAt.toISOString();
                attribution.attribution_source = attribution.attribution_source || 'wordpress_bridge';
                attribution.storage_version = attribution.storage_version || storageVersion;
                attribution = prune(attribution);

                field.value = JSON.stringify(attribution);
                writeStored(attribution);
            } catch (error) {
                if (window.console) {
                    if (window.console.debug) {
                        window.console.debug('Baha attribution skipped', error);
                    }
                }
            }
        })();
        <?php $this->enqueue_inline_script(ob_get_clean()); ?>
        <?php
    }

    /**
     * Output Meta Pixel bootstrap and non-purchase browser events.
     *
     * @param  array  $schema
     */
    private function output_pixel_bootstrap_script($schema)
    {
        if (empty($schema['pixel']['enabled']) || empty($schema['pixel']['browser_events_enabled']) || empty($schema['pixel']['pixel_id'])) {
            return;
        }

        $tracking_allowed = ($schema['pixel']['consent_mode'] ?? 'disabled') !== 'required';

        if (! $tracking_allowed) {
            return;
        }

        $content = is_array($schema['pixel']['content'] ?? null) ? $schema['pixel']['content'] : [];
        $view_event = $schema['pixel']['events']['view_content'] ?? [];
        $initiate_event = $schema['pixel']['events']['initiate_checkout'] ?? [];
        $view_payload = [
            'content_ids' => $content['content_ids'] ?? [],
            'content_type' => $content['content_type'] ?? 'product',
            'contents' => $content['contents'] ?? [],
            'value' => $content['value'] ?? null,
            'currency' => $content['currency'] ?? 'DZD',
        ];
        $script = strtr(<<<'JAVASCRIPT'
(function() {
            try {
                var pixelId = __PIXEL_ID__;
                if (!pixelId) {
                    return;
                }
                !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
                n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
                n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
                t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,
                document,'script','https://connect.facebook.net/en_US/fbevents.js');
                fbq('init', pixelId);

                var viewEvent = __VIEW_EVENT__;
                var viewPayload = __VIEW_PAYLOAD__;
                if (viewEvent && viewEvent.enabled && viewEvent.event_id && viewPayload.content_ids && viewPayload.content_ids.length) {
                    fbq('track', 'ViewContent', viewPayload, {eventID: viewEvent.event_id});
                }

                var form = document.getElementById('baha-checkout-form');
                var initiateEvent = __INITIATE_EVENT__;
                var fired = false;
                function fireInitiateCheckout() {
                    if (fired || !initiateEvent || !initiateEvent.enabled || !initiateEvent.event_id) {
                        return;
                    }
                    fired = true;
                    fbq('track', 'InitiateCheckout', viewPayload, {eventID: initiateEvent.event_id});
                }
                if (form) {
                    form.addEventListener('focusin', fireInitiateCheckout, {once: true});
                    form.addEventListener('submit', fireInitiateCheckout, {once: true});
                }
            } catch (error) {
                if (window.console && window.console.debug) {
                    window.console.debug('Baha Pixel skipped', error);
                }
            }
        })();
JAVASCRIPT, [
            '__PIXEL_ID__' => wp_json_encode($schema['pixel']['pixel_id']),
            '__VIEW_EVENT__' => wp_json_encode($view_event),
            '__VIEW_PAYLOAD__' => wp_json_encode($view_payload),
            '__INITIATE_EVENT__' => wp_json_encode($initiate_event),
        ]);

        $this->enqueue_inline_script($script);
    }

    /**
     * Output Google tag bootstrap plus GA4 render and checkout-start browser events.
     *
     * @param  array  $schema
     */
    private function output_google_tag_bootstrap_script($schema)
    {
        $google_ads = $schema['pixel']['platforms']['google_ads'] ?? [];
        $ga4 = $schema['pixel']['platforms']['ga4'] ?? [];
        $google_ads_enabled = ! empty($google_ads['enabled'])
            && ! empty($google_ads['browser_events_enabled'])
            && ! empty($google_ads['conversion_id']);
        $ga4_enabled = ! empty($ga4['enabled'])
            && ! empty($ga4['browser_events_enabled'])
            && ! empty($ga4['measurement_id']);

        if (! $google_ads_enabled && ! $ga4_enabled) {
            return;
        }

        $tracking_allowed = ($schema['pixel']['consent_mode'] ?? 'disabled') !== 'required';

        if (! $tracking_allowed) {
            return;
        }

        $script_id = $ga4_enabled ? $ga4['measurement_id'] : $google_ads['conversion_id'];
        $ga4_content = is_array($ga4['content'] ?? null) ? $ga4['content'] : [];
        $ga4_view_event = $ga4['events']['view_content'] ?? [];
        $ga4_begin_event = $ga4['events']['initiate_checkout'] ?? [];
        $ga4_payload = $this->ga4_event_payload($schema, $ga4_content, []);
        ?>
        <?php ob_start(); ?>
        (function() {
            try {
                var scriptId = <?php echo wp_json_encode($script_id); ?>;
                var googleAdsId = <?php echo wp_json_encode($google_ads_enabled ? $google_ads['conversion_id'] : ''); ?>;
                var ga4Id = <?php echo wp_json_encode($ga4_enabled ? $ga4['measurement_id'] : ''); ?>;
                if (!scriptId) {
                    return;
                }

                window.dataLayer = window.dataLayer || [];
                window.gtag = window.gtag || function(){ window.dataLayer.push(arguments); };
                window.__bahaGoogleTagConfigured = window.__bahaGoogleTagConfigured || {};

                if (!window.__bahaGoogleTagLoaded) {
                    window.__bahaGoogleTagLoaded = true;
                    var tag = document.createElement('script');
                    tag.async = true;
                    tag.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(scriptId);
                    var firstScript = document.getElementsByTagName('script')[0];
                    if (firstScript && firstScript.parentNode) {
                        firstScript.parentNode.insertBefore(tag, firstScript);
                    }
                    gtag('js', new Date());
                }

                if (ga4Id && !window.__bahaGoogleTagConfigured[ga4Id]) {
                    window.__bahaGoogleTagConfigured[ga4Id] = true;
                    gtag('config', ga4Id);
                }
                if (googleAdsId && !window.__bahaGoogleTagConfigured[googleAdsId]) {
                    window.__bahaGoogleTagConfigured[googleAdsId] = true;
                    gtag('config', googleAdsId);
                }

                var ga4ViewEvent = <?php echo wp_json_encode($ga4_view_event); ?>;
                var ga4BeginEvent = <?php echo wp_json_encode($ga4_begin_event); ?>;
                var ga4Payload = <?php echo wp_json_encode($ga4_payload); ?>;

                function withEventId(payload, event) {
                    var output = {};
                    Object.keys(payload || {}).forEach(function(key) {
                        output[key] = payload[key];
                    });
                    if (event && event.event_id) {
                        output.event_id = event.event_id;
                    }
                    return output;
                }

                if (ga4Id && ga4ViewEvent && ga4ViewEvent.enabled && ga4Payload.items && ga4Payload.items.length) {
                    gtag('event', ga4ViewEvent.provider_event_name || ga4ViewEvent.name || 'view_item', withEventId(ga4Payload, ga4ViewEvent));
                }

                var form = document.getElementById('baha-checkout-form');
                var firedBeginCheckout = false;
                function fireBeginCheckout() {
                    if (firedBeginCheckout || !ga4Id || !ga4BeginEvent || !ga4BeginEvent.enabled) {
                        return;
                    }
                    firedBeginCheckout = true;
                    gtag('event', ga4BeginEvent.provider_event_name || ga4BeginEvent.name || 'begin_checkout', withEventId(ga4Payload, ga4BeginEvent));
                }
                if (form) {
                    form.addEventListener('focusin', fireBeginCheckout, {once: true});
                    form.addEventListener('submit', fireBeginCheckout, {once: true});
                }
            } catch (error) {
                if (window.console && window.console.debug) {
                    window.console.debug('Baha Google tag skipped', error);
                }
            }
        })();
        <?php $this->enqueue_inline_script(ob_get_clean()); ?>
        <?php
    }

    /**
     * Output Snap Pixel bootstrap and non-conversion browser events.
     *
     * @param  array  $schema
     */
    private function output_snapchat_pixel_bootstrap_script($schema)
    {
        $platform = $schema['pixel']['platforms']['snapchat'] ?? [];

        if (empty($platform['enabled']) || empty($platform['browser_events_enabled']) || empty($platform['pixel_id'])) {
            return;
        }

        $tracking_allowed = ($schema['pixel']['consent_mode'] ?? 'disabled') !== 'required';

        if (! $tracking_allowed) {
            return;
        }

        $content = is_array($platform['content'] ?? null) ? $platform['content'] : [];
        $view_event = $platform['events']['view_content'] ?? [];
        $initiate_event = $platform['events']['initiate_checkout'] ?? [];
        $view_payload = $this->snapchat_event_payload($content);
        ?>
        <?php ob_start(); ?>
        (function() {
            try {
                var pixelId = <?php echo wp_json_encode($platform['pixel_id']); ?>;
                if (!pixelId) {
                    return;
                }

                function ensureSnaptr() {
                    window.__bahaSnapPixelInitialized = window.__bahaSnapPixelInitialized || {};
                    window.__bahaSnapPixelFired = window.__bahaSnapPixelFired || {};
                    if (!window.snaptr) {
                        (function(e,t,n){
                            if(e.snaptr){return;}
                            var a=e.snaptr=function(){a.handleRequest?a.handleRequest.apply(a,arguments):a.queue.push(arguments);};
                            a.queue=[];
                            var s='script';
                            var r=t.createElement(s);
                            r.async=true;
                            r.src=n;
                            var u=t.getElementsByTagName(s)[0];
                            if (u && u.parentNode) {
                                u.parentNode.insertBefore(r,u);
                            }
                        })(window,document,'https://sc-static.net/scevent.min.js');
                    }
                    if (!window.__bahaSnapPixelInitialized[pixelId]) {
                        window.__bahaSnapPixelInitialized[pixelId] = true;
                        snaptr('init', pixelId);
                    }
                }

                function trackOnce(eventName, payload, eventId) {
                    if (!eventName || !eventId) {
                        return;
                    }
                    ensureSnaptr();
                    var key = pixelId + ':' + eventName + ':' + eventId;
                    if (window.__bahaSnapPixelFired[key]) {
                        return;
                    }
                    window.__bahaSnapPixelFired[key] = true;
                    payload = payload || {};
                    payload.client_dedup_id = eventId;
                    payload.event_id = eventId;
                    snaptr('track', eventName, payload);
                }

                var viewEvent = <?php echo wp_json_encode($view_event); ?>;
                var viewPayload = <?php echo wp_json_encode($view_payload); ?>;
                if (viewEvent && viewEvent.enabled && viewEvent.event_id && viewPayload.item_ids && viewPayload.item_ids.length) {
                    trackOnce(viewEvent.provider_event_name || viewEvent.name || 'VIEW_CONTENT', viewPayload, viewEvent.event_id);
                }

                var form = document.getElementById('baha-checkout-form');
                var initiateEvent = <?php echo wp_json_encode($initiate_event); ?>;
                function fireStartCheckout() {
                    if (!initiateEvent || !initiateEvent.enabled || !initiateEvent.event_id) {
                        return;
                    }
                    trackOnce(initiateEvent.provider_event_name || initiateEvent.name || 'START_CHECKOUT', viewPayload, initiateEvent.event_id);
                }
                if (form) {
                    form.addEventListener('focusin', fireStartCheckout, {once: true});
                    form.addEventListener('submit', fireStartCheckout, {once: true});
                }
            } catch (error) {
                if (window.console && window.console.debug) {
                    window.console.debug('Baha Snapchat Pixel skipped', error);
                }
            }
        })();
        <?php $this->enqueue_inline_script(ob_get_clean()); ?>
        <?php
    }

    /**
     * Fire the browser conversion event selected by the SaaS order response and schema policy.
     *
     * @param  array  $schema
     * @param  mixed  $pixel_response
     * @param  array  $order_data
     */
    private function output_pixel_conversion_script($schema, $pixel_response, $order_data = [])
    {
        $this->output_tiktok_pixel_conversion_script($schema, $pixel_response);
        $this->output_google_tag_conversion_script($schema, $pixel_response, $order_data);
        $this->output_snapchat_pixel_conversion_script($schema, $pixel_response, $order_data);

        $conversion = $this->schema_submit_pixel_event($schema, $pixel_response);

        if (
            empty($schema['pixel']['enabled'])
            || empty($schema['pixel']['browser_events_enabled'])
            || empty($schema['pixel']['pixel_id'])
            || ! is_array($conversion)
            || empty($conversion['event_id'])
        ) {
            return;
        }

        $tracking_allowed = ($schema['pixel']['consent_mode'] ?? 'disabled') !== 'required';

        if (! $tracking_allowed) {
            return;
        }

        $payload = [
            'content_ids' => $conversion['content_ids'] ?? [],
            'content_type' => $conversion['content_type'] ?? 'product',
            'contents' => $conversion['contents'] ?? [],
            'value' => $conversion['value'] ?? null,
            'currency' => $conversion['currency'] ?? 'DZD',
        ];
        ?>
        <?php ob_start(); ?>
        (function() {
            try {
                var pixelId = <?php echo wp_json_encode($schema['pixel']['pixel_id']); ?>;
                var eventName = <?php echo wp_json_encode($conversion['event_name']); ?>;
                var eventId = <?php echo wp_json_encode($conversion['event_id']); ?>;
                var payload = <?php echo wp_json_encode($payload); ?>;
                if (!pixelId || !eventName || !eventId) {
                    return;
                }
                if (!window.fbq) {
                    !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
                    n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;
                    n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;
                    t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,
                    document,'script','https://connect.facebook.net/en_US/fbevents.js');
                    fbq('init', pixelId);
                }
                fbq('track', eventName, payload, {eventID: eventId});
            } catch (error) {
                if (window.console && window.console.debug) {
                    window.console.debug('Baha conversion Pixel skipped', error);
                }
            }
        })();
        <?php $this->enqueue_inline_script(ob_get_clean()); ?>
        <?php
    }

    /**
     * Output TikTok Pixel bootstrap and non-purchase browser events.
     *
     * @param  array  $schema
     */
    private function output_tiktok_pixel_bootstrap_script($schema)
    {
        $platform = $schema['pixel']['platforms']['tiktok'] ?? [];

        if (empty($platform['enabled']) || empty($platform['browser_events_enabled']) || empty($platform['pixel_id'])) {
            return;
        }

        $tracking_allowed = ($schema['pixel']['consent_mode'] ?? 'disabled') !== 'required';

        if (! $tracking_allowed) {
            return;
        }

        $content = is_array($platform['content'] ?? null) ? $platform['content'] : [];
        $view_event = $platform['events']['view_content'] ?? [];
        $initiate_event = $platform['events']['initiate_checkout'] ?? [];
        $view_payload = $this->tiktok_event_payload($content);
        ?>
        <?php ob_start(); ?>
        (function() {
            try {
                var pixelId = <?php echo wp_json_encode($platform['pixel_id']); ?>;
                if (!pixelId) {
                    return;
                }
                !function (w, d, t) {
                    w.TiktokAnalyticsObject = t;
                    var ttq = w[t] = w[t] || [];
                    ttq.methods = ['page','track','identify','instances','debug','on','off','once','ready','alias','group','enableCookie','disableCookie'];
                    ttq.setAndDefer = function(t, e) { t[e] = function() { t.push([e].concat(Array.prototype.slice.call(arguments, 0))); }; };
                    for (var i = 0; i < ttq.methods.length; i++) { ttq.setAndDefer(ttq, ttq.methods[i]); }
                    ttq.instance = function(t) {
                        var e = ttq._i[t] || [];
                        for (var n = 0; n < ttq.methods.length; n++) { ttq.setAndDefer(e, ttq.methods[n]); }
                        return e;
                    };
                    ttq.load = function(e, n) {
                        var i = 'https://analytics.tiktok.com/i18n/pixel/events.js';
                        ttq._i = ttq._i || {};
                        ttq._i[e] = [];
                        ttq._i[e]._u = i;
                        ttq._t = ttq._t || {};
                        ttq._t[e] = +new Date();
                        ttq._o = ttq._o || {};
                        ttq._o[e] = n || {};
                        var o = document.createElement('script');
                        o.type = 'text/javascript';
                        o.async = true;
                        o.src = i + '?sdkid=' + e + '&lib=' + t;
                        var a = document.getElementsByTagName('script')[0];
                        a.parentNode.insertBefore(o, a);
                    };
                    ttq.load(pixelId);
                    ttq.page();
                }(window, document, 'ttq');

                var viewEvent = <?php echo wp_json_encode($view_event); ?>;
                var viewPayload = <?php echo wp_json_encode($view_payload); ?>;
                if (viewEvent && viewEvent.enabled && viewEvent.event_id && viewPayload.content_id) {
                    ttq.track(viewEvent.name || 'ViewContent', viewPayload, {event_id: viewEvent.event_id});
                }

                var form = document.getElementById('baha-checkout-form');
                var initiateEvent = <?php echo wp_json_encode($initiate_event); ?>;
                var fired = false;
                function fireInitiateCheckout() {
                    if (fired || !initiateEvent || !initiateEvent.enabled || !initiateEvent.event_id) {
                        return;
                    }
                    fired = true;
                    ttq.track(initiateEvent.name || 'InitiateCheckout', viewPayload, {event_id: initiateEvent.event_id});
                }
                if (form) {
                    form.addEventListener('focusin', fireInitiateCheckout, {once: true});
                    form.addEventListener('submit', fireInitiateCheckout, {once: true});
                }
            } catch (error) {
                if (window.console && window.console.debug) {
                    window.console.debug('Baha TikTok Pixel skipped', error);
                }
            }
        })();
        <?php $this->enqueue_inline_script(ob_get_clean()); ?>
        <?php
    }

    /**
     * Fire the TikTok browser conversion event selected by schema policy.
     *
     * @param  array  $schema
     * @param  mixed  $pixel_response
     */
    private function output_tiktok_pixel_conversion_script($schema, $pixel_response)
    {
        $platform = $schema['pixel']['platforms']['tiktok'] ?? [];
        $conversion = $this->schema_submit_platform_event($platform, $pixel_response);

        if (
            empty($platform['enabled'])
            || empty($platform['browser_events_enabled'])
            || empty($platform['pixel_id'])
            || ! is_array($conversion)
            || empty($conversion['event_id'])
        ) {
            return;
        }

        $tracking_allowed = ($schema['pixel']['consent_mode'] ?? 'disabled') !== 'required';

        if (! $tracking_allowed) {
            return;
        }

        $payload = $this->tiktok_event_payload($conversion);
        $script = strtr(<<<'JAVASCRIPT'
(function() {
            try {
                var pixelId = __PIXEL_ID__;
                var eventName = __EVENT_NAME__;
                var eventId = __EVENT_ID__;
                var payload = __PAYLOAD__;
                if (!pixelId || !eventName || !eventId) {
                    return;
                }
                if (!window.ttq) {
                    !function (w, d, t) {
                        w.TiktokAnalyticsObject = t;
                        var ttq = w[t] = w[t] || [];
                        ttq.methods = ['page','track','identify','instances','debug','on','off','once','ready','alias','group','enableCookie','disableCookie'];
                        ttq.setAndDefer = function(t, e) { t[e] = function() { t.push([e].concat(Array.prototype.slice.call(arguments, 0))); }; };
                        for (var i = 0; i < ttq.methods.length; i++) { ttq.setAndDefer(ttq, ttq.methods[i]); }
                        ttq.load = function(e, n) {
                            var i = 'https://analytics.tiktok.com/i18n/pixel/events.js';
                            ttq._i = ttq._i || {};
                            ttq._i[e] = [];
                            ttq._i[e]._u = i;
                            ttq._t = ttq._t || {};
                            ttq._t[e] = +new Date();
                            ttq._o = ttq._o || {};
                            ttq._o[e] = n || {};
                            var o = document.createElement('script');
                            o.type = 'text/javascript';
                            o.async = true;
                            o.src = i + '?sdkid=' + e + '&lib=' + t;
                            var a = document.getElementsByTagName('script')[0];
                            a.parentNode.insertBefore(o, a);
                        };
                        ttq.load(pixelId);
                        ttq.page();
                    }(window, document, 'ttq');
                }
                ttq.track(eventName, payload, {event_id: eventId});
            } catch (error) {
                if (window.console && window.console.debug) {
                    window.console.debug('Baha TikTok conversion Pixel skipped', error);
                }
            }
        })();
JAVASCRIPT, [
            '__PIXEL_ID__' => wp_json_encode($platform['pixel_id']),
            '__EVENT_NAME__' => wp_json_encode($conversion['event_name']),
            '__EVENT_ID__' => wp_json_encode($conversion['event_id']),
            '__PAYLOAD__' => wp_json_encode($payload),
        ]);

        $this->enqueue_inline_script($script);
    }

    /**
     * Fire the Snap Pixel submit conversion selected by schema policy.
     *
     * @param  array  $schema
     * @param  mixed  $pixel_response
     * @param  array  $order_data
     */
    private function output_snapchat_pixel_conversion_script($schema, $pixel_response, $order_data = [])
    {
        $platform = $schema['pixel']['platforms']['snapchat'] ?? [];
        $conversion = $this->schema_submit_platform_event($platform, $pixel_response);

        if (
            empty($platform['enabled'])
            || empty($platform['browser_events_enabled'])
            || empty($platform['pixel_id'])
            || ! is_array($conversion)
            || empty($conversion['event_id'])
        ) {
            return;
        }

        $tracking_allowed = ($schema['pixel']['consent_mode'] ?? 'disabled') !== 'required';

        if (! $tracking_allowed) {
            return;
        }

        $payload = $this->snapchat_event_payload($conversion, $order_data);
        $script = strtr(<<<'JAVASCRIPT'
(function() {
            try {
                var pixelId = __PIXEL_ID__;
                var eventName = __EVENT_NAME__;
                var eventId = __EVENT_ID__;
                var payload = __PAYLOAD__;
                if (!pixelId || !eventName || !eventId) {
                    return;
                }

                window.__bahaSnapPixelInitialized = window.__bahaSnapPixelInitialized || {};
                window.__bahaSnapPixelFired = window.__bahaSnapPixelFired || {};
                if (!window.snaptr) {
                    (function(e,t,n){
                        if(e.snaptr){return;}
                        var a=e.snaptr=function(){a.handleRequest?a.handleRequest.apply(a,arguments):a.queue.push(arguments);};
                        a.queue=[];
                        var s='script';
                        var r=t.createElement(s);
                        r.async=true;
                        r.src=n;
                        var u=t.getElementsByTagName(s)[0];
                        if (u && u.parentNode) {
                            u.parentNode.insertBefore(r,u);
                        }
                    })(window,document,'https://sc-static.net/scevent.min.js');
                }
                if (!window.__bahaSnapPixelInitialized[pixelId]) {
                    window.__bahaSnapPixelInitialized[pixelId] = true;
                    snaptr('init', pixelId);
                }

                var key = pixelId + ':' + eventName + ':' + eventId;
                if (window.__bahaSnapPixelFired[key]) {
                    return;
                }
                window.__bahaSnapPixelFired[key] = true;
                payload = payload || {};
                payload.client_dedup_id = eventId;
                payload.event_id = eventId;
                snaptr('track', eventName, payload);
            } catch (error) {
                if (window.console && window.console.debug) {
                    window.console.debug('Baha Snapchat conversion Pixel skipped', error);
                }
            }
        })();
JAVASCRIPT, [
            '__PIXEL_ID__' => wp_json_encode($platform['pixel_id']),
            '__EVENT_NAME__' => wp_json_encode($conversion['event_name']),
            '__EVENT_ID__' => wp_json_encode($conversion['event_id']),
            '__PAYLOAD__' => wp_json_encode($payload),
        ]);

        $this->enqueue_inline_script($script);
    }

    /**
     * Fire Google Ads and GA4 browser conversion events selected by schema policy.
     *
     * @param  array  $schema
     * @param  mixed  $pixel_response
     * @param  array  $order_data
     */
    private function output_google_tag_conversion_script($schema, $pixel_response, $order_data = [])
    {
        $google_ads = $schema['pixel']['platforms']['google_ads'] ?? [];
        $ga4 = $schema['pixel']['platforms']['ga4'] ?? [];
        $google_ads_conversion = $this->schema_submit_platform_event($google_ads, $pixel_response);
        $ga4_conversion = $this->schema_submit_platform_event($ga4, $pixel_response);
        $google_ads_event_key = $this->schema_submit_platform_event_key($google_ads);
        $ga4_event_key = $this->schema_submit_platform_event_key($ga4);
        $google_ads_label = '';

        if ($google_ads_event_key === 'purchase') {
            $google_ads_label = sanitize_text_field((string) ($google_ads['purchase_conversion_label'] ?? ''));
        } elseif ($google_ads_event_key === 'lead') {
            $google_ads_label = sanitize_text_field((string) ($google_ads['lead_conversion_label'] ?? ''));
        }

        $google_ads_enabled = is_array($google_ads_conversion)
            && ! empty($google_ads['conversion_id'])
            && $google_ads_label !== '';
        $ga4_enabled = is_array($ga4_conversion)
            && ! empty($ga4['measurement_id']);

        if (! $google_ads_enabled && ! $ga4_enabled) {
            return;
        }

        $tracking_allowed = ($schema['pixel']['consent_mode'] ?? 'disabled') !== 'required';

        if (! $tracking_allowed) {
            return;
        }

        $script_id = $ga4_enabled ? $ga4['measurement_id'] : $google_ads['conversion_id'];
        $google_ads_payload = $google_ads_enabled
            ? $this->google_ads_conversion_payload($google_ads, $google_ads_label, $google_ads_conversion, $order_data)
            : [];
        $ga4_payload = $ga4_enabled
            ? $this->ga4_event_payload($schema, $ga4_conversion, $order_data)
            : [];
        ?>
        <?php ob_start(); ?>
        (function() {
            try {
                var scriptId = <?php echo wp_json_encode($script_id); ?>;
                var googleAdsId = <?php echo wp_json_encode($google_ads_enabled ? $google_ads['conversion_id'] : ''); ?>;
                var ga4Id = <?php echo wp_json_encode($ga4_enabled ? $ga4['measurement_id'] : ''); ?>;
                if (!scriptId) {
                    return;
                }

                window.dataLayer = window.dataLayer || [];
                window.gtag = window.gtag || function(){ window.dataLayer.push(arguments); };
                window.__bahaGoogleTagConfigured = window.__bahaGoogleTagConfigured || {};

                if (!window.__bahaGoogleTagLoaded) {
                    window.__bahaGoogleTagLoaded = true;
                    var tag = document.createElement('script');
                    tag.async = true;
                    tag.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(scriptId);
                    var firstScript = document.getElementsByTagName('script')[0];
                    if (firstScript && firstScript.parentNode) {
                        firstScript.parentNode.insertBefore(tag, firstScript);
                    }
                    gtag('js', new Date());
                }

                if (ga4Id && !window.__bahaGoogleTagConfigured[ga4Id]) {
                    window.__bahaGoogleTagConfigured[ga4Id] = true;
                    gtag('config', ga4Id);
                }
                if (googleAdsId && !window.__bahaGoogleTagConfigured[googleAdsId]) {
                    window.__bahaGoogleTagConfigured[googleAdsId] = true;
                    gtag('config', googleAdsId);
                }

                var googleAdsPayload = <?php echo wp_json_encode($google_ads_payload); ?>;
                if (googleAdsId && googleAdsPayload && googleAdsPayload.send_to) {
                    gtag('event', 'conversion', googleAdsPayload);
                }

                var ga4EventName = <?php echo wp_json_encode($ga4_enabled ? ($ga4_conversion['event_name'] ?? '') : ''); ?>;
                var ga4Payload = <?php echo wp_json_encode($ga4_payload); ?>;
                if (ga4Id && ga4EventName) {
                    gtag('event', ga4EventName, ga4Payload || {});
                }
            } catch (error) {
                if (window.console && window.console.debug) {
                    window.console.debug('Baha Google conversion skipped', error);
                }
            }
        })();
        <?php $this->enqueue_inline_script(ob_get_clean()); ?>
        <?php
    }

    /**
     * @param  array  $platform
     * @param  string  $label
     * @param  array  $conversion
     * @param  array  $order_data
     * @return array
     */
    private function google_ads_conversion_payload($platform, $label, $conversion, $order_data)
    {
        $payload = [
            'send_to' => sanitize_text_field((string) ($platform['conversion_id'] ?? '')).'/'.sanitize_text_field($label),
            'value' => $this->conversion_value($order_data, $conversion),
            'currency' => $this->conversion_currency($order_data, $conversion),
            'transaction_id' => $this->conversion_transaction_id($order_data, $conversion),
        ];

        return array_filter($payload, function ($value) {
            return $value !== '' && $value !== null && $value !== [];
        });
    }

    /**
     * @param  array  $schema
     * @param  array  $content
     * @param  array  $order_data
     * @return array
     */
    private function ga4_event_payload($schema, $content, $order_data = [])
    {
        $event_name = sanitize_text_field((string) ($content['event_name'] ?? $content['name'] ?? ''));
        $items = $event_name === 'generate_lead' ? [] : $this->ga4_items_payload($schema, $content);
        $payload = [
            'currency' => $this->conversion_currency($order_data, $content),
            'value' => $this->conversion_value($order_data, $content),
            'items' => $items,
            'event_id' => sanitize_text_field((string) ($content['event_id'] ?? '')),
        ];

        if ($event_name === 'purchase') {
            $payload['transaction_id'] = $this->conversion_transaction_id($order_data, $content);
        }

        return array_filter($payload, function ($value) {
            return $value !== '' && $value !== null && $value !== [];
        });
    }

    /**
     * @param  array  $schema
     * @param  array  $content
     * @return array
     */
    private function ga4_items_payload($schema, $content)
    {
        $content_ids = is_array($content['content_ids'] ?? null) ? array_values($content['content_ids']) : [];
        $contents = is_array($content['contents'] ?? null) ? array_values($content['contents']) : [];
        $first_content = is_array($contents[0] ?? null) ? $contents[0] : [];
        $product = is_array($schema['product'] ?? null) ? $schema['product'] : [];
        $item_id = sanitize_text_field((string) ($content_ids[0] ?? ($product['id'] ?? '')));

        if ($item_id === '') {
            return [];
        }

        $item = [
            'item_id' => $item_id,
            'item_name' => sanitize_text_field((string) ($product['name'] ?? __('Checkout item', 'cod-scale-bridge'))),
            'quantity' => max(1, absint($first_content['quantity'] ?? 1)),
        ];

        if (isset($first_content['item_price']) && $first_content['item_price'] !== null && $first_content['item_price'] !== '') {
            $item['price'] = (float) $first_content['item_price'];
        }

        if (! empty($content['variant_id'])) {
            $item['item_variant'] = sanitize_text_field((string) $content['variant_id']);
        }

        return [$item];
    }

    /**
     * @param  array  $order_data
     * @param  array  $conversion
     * @return float|null
     */
    private function conversion_value($order_data, $conversion)
    {
        $value = $order_data['total_amount'] ?? ($conversion['value'] ?? null);

        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }

    /**
     * @param  array  $order_data
     * @param  array  $conversion
     * @return string
     */
    private function conversion_currency($order_data, $conversion)
    {
        return sanitize_text_field((string) ($order_data['currency'] ?? ($conversion['currency'] ?? 'DZD')));
    }

    /**
     * @param  array  $order_data
     * @param  array  $conversion
     * @return string
     */
    private function conversion_transaction_id($order_data, $conversion)
    {
        $order_id = sanitize_text_field((string) ($order_data['order_id'] ?? ''));

        if ($order_id !== '') {
            return $order_id;
        }

        return sanitize_text_field((string) ($conversion['event_id'] ?? ''));
    }

    /**
     * @param  array  $schema
     * @param  mixed  $pixel_response
     * @return array|null
     */
    private function schema_submit_pixel_event($schema, $pixel_response)
    {
        if (! is_array($pixel_response)) {
            return null;
        }

        $expected_event_name = $this->schema_submit_pixel_event_name($schema);

        if ($expected_event_name === 'none') {
            return null;
        }

        $expected_key = strtolower($expected_event_name);
        $candidate = isset($pixel_response['event_name']) ? $pixel_response : null;

        if (! $candidate) {
            $candidate = is_array($pixel_response[$expected_key] ?? null) ? $pixel_response[$expected_key] : null;
        }

        if (! $candidate) {
            foreach ($pixel_response as $event) {
                if (! is_array($event)) {
                    continue;
                }

                $event_name = $this->normalize_pixel_event_name($event['event_name'] ?? '', '');

                if ($event_name === $expected_event_name) {
                    $candidate = $event;
                    break;
                }
            }
        }

        if (! is_array($candidate)) {
            return null;
        }

        $event_name = $this->normalize_pixel_event_name($candidate['event_name'] ?? $expected_event_name, '');

        if ($event_name !== $expected_event_name) {
            return null;
        }

        return [
            'event_name' => $event_name,
            'event_id' => sanitize_text_field((string) ($candidate['event_id'] ?? '')),
            'content_ids' => is_array($candidate['content_ids'] ?? null) ? $candidate['content_ids'] : [],
            'content_type' => sanitize_text_field((string) ($candidate['content_type'] ?? 'product')),
            'contents' => is_array($candidate['contents'] ?? null) ? $candidate['contents'] : [],
            'value' => $candidate['value'] ?? null,
            'currency' => sanitize_text_field((string) ($candidate['currency'] ?? 'DZD')),
        ];
    }

    /**
     * @param  array  $platform
     * @param  mixed  $pixel_response
     * @return array|null
     */
    private function schema_submit_platform_event($platform, $pixel_response = null)
    {
        if (! is_array($platform) || empty($platform['enabled']) || empty($platform['browser_events_enabled'])) {
            return null;
        }

        $event_key = $this->schema_submit_platform_event_key($platform);

        if ($event_key === 'none') {
            return null;
        }

        $event = is_array($platform['events'][$event_key] ?? null) ? $platform['events'][$event_key] : [];

        if (empty($event['enabled']) || empty($event['event_id'])) {
            return null;
        }

        $candidate = null;

        if (is_array($pixel_response)) {
            $expected_name = $this->normalize_pixel_event_name($event['name'] ?? '', '');
            $expected_key = $expected_name ? strtolower($expected_name) : '';
            $candidate = isset($pixel_response['event_name']) ? $pixel_response : null;

            if (! $candidate && $expected_key !== '') {
                $candidate = is_array($pixel_response[$expected_key] ?? null) ? $pixel_response[$expected_key] : null;
            }
        }

        $content = is_array($candidate) ? $candidate : (is_array($platform['content'] ?? null) ? $platform['content'] : []);

        return [
            'event_name' => $this->normalize_pixel_event_name($event['name'] ?? '', $event['name'] ?? ''),
            'event_id' => sanitize_text_field((string) $event['event_id']),
            'content_ids' => is_array($content['content_ids'] ?? null) ? $content['content_ids'] : [],
            'content_type' => sanitize_text_field((string) ($content['content_type'] ?? 'product')),
            'contents' => is_array($content['contents'] ?? null) ? $content['contents'] : [],
            'value' => $content['value'] ?? null,
            'currency' => sanitize_text_field((string) ($content['currency'] ?? 'DZD')),
        ];
    }

    /**
     * @param  array  $platform
     * @return string
     */
    private function schema_submit_platform_event_key($platform)
    {
        $strategy = $this->normalize_pixel_conversion_strategy($platform['conversion_strategy'] ?? 'standard_purchase_on_order');
        $events = is_array($platform['events'] ?? null) ? $platform['events'] : [];

        if ($strategy === 'delivered_purchase') {
            return ! empty($events['lead']['enabled']) ? 'lead' : 'none';
        }

        if ($strategy === 'manual_offline_upload') {
            return ! empty($events['lead']['enabled']) ? 'lead' : 'none';
        }

        return ! empty($events['purchase']['enabled']) ? 'purchase' : 'none';
    }

    /**
     * @param  array  $platform
     * @return string
     */
    private function schema_submit_platform_event_name($platform)
    {
        $event_key = $this->schema_submit_platform_event_key($platform);

        if ($event_key === 'none') {
            return 'none';
        }

        $event = is_array($platform['events'][$event_key] ?? null) ? $platform['events'][$event_key] : [];

        return sanitize_text_field((string) ($event['provider_event_name'] ?? $event['name'] ?? $event_key));
    }

    /**
     * @param  array  $content
     * @return array
     */
    private function tiktok_event_payload($content)
    {
        $content_ids = is_array($content['content_ids'] ?? null) ? array_values($content['content_ids']) : [];
        $contents = is_array($content['contents'] ?? null) ? array_values($content['contents']) : [];
        $payload = [
            'content_id' => $content_ids[0] ?? '',
            'content_type' => sanitize_text_field((string) ($content['content_type'] ?? 'product')),
            'content_ids' => $content_ids,
            'contents' => $contents,
            'currency' => sanitize_text_field((string) ($content['currency'] ?? 'DZD')),
        ];

        if (isset($content['value']) && $content['value'] !== null && $content['value'] !== '') {
            $payload['value'] = (float) $content['value'];
        }

        return array_filter($payload, function ($value) {
            return $value !== '' && $value !== [] && $value !== null;
        });
    }

    /**
     * @param  array  $content
     * @param  array  $order_data
     * @return array
     */
    private function snapchat_event_payload($content, $order_data = [])
    {
        $content_ids = is_array($content['content_ids'] ?? null) ? array_values($content['content_ids']) : [];
        $contents = is_array($content['contents'] ?? null) ? array_values($content['contents']) : [];
        $quantity = 1;

        if (isset($contents[0]) && is_array($contents[0])) {
            $quantity = max(1, absint($contents[0]['quantity'] ?? 1));
        }

        $payload = [
            'item_ids' => $content_ids,
            'item_category' => sanitize_text_field((string) ($content['content_type'] ?? 'product')),
            'currency' => $this->conversion_currency($order_data, $content),
            'price' => $this->conversion_value($order_data, $content),
            'number_items' => $quantity,
            'transaction_id' => $this->conversion_transaction_id($order_data, $content),
        ];

        return array_filter($payload, function ($value) {
            return $value !== '' && $value !== [] && $value !== null;
        });
    }

    /**
     * @param  array  $schema
     * @return string
     */
    private function schema_submit_pixel_event_name($schema)
    {
        $strategy = $this->normalize_pixel_conversion_strategy($schema['pixel']['conversion_strategy'] ?? 'standard_purchase_on_order');
        $events = is_array($schema['pixel']['events'] ?? null) ? $schema['pixel']['events'] : [];

        if ($strategy === 'delivered_purchase') {
            return ! empty($events['lead']['enabled']) ? 'Lead' : 'none';
        }

        if ($strategy === 'manual_offline_upload') {
            return ! empty($events['lead']['enabled']) ? 'Lead' : 'none';
        }

        return ! empty($events['purchase']['enabled']) ? 'Purchase' : 'none';
    }

    /**
     * Build privacy-safe fraud client signals for Laravel.
     *
     * @param  array  $schema
     * @param  array  $timing
     * @return array
     */
    private function client_signals($schema, $timing)
    {
        $submit_duration_ms = absint($timing['submit_duration_ms'] ?? 0);
        $rendered_unix_ms = absint($timing['rendered_unix_ms'] ?? 0);

        if ($submit_duration_ms === 0 && $rendered_unix_ms > 0) {
            $submit_duration_ms = max(0, (int) round(microtime(true) * 1000) - $rendered_unix_ms);
        }

        $salt = wp_salt('nonce');
        $client_ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        $request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $referrer = wp_get_referer();
        $referrer_host = $referrer ? wp_parse_url($referrer, PHP_URL_HOST) : '';

        return [
            'honeypot' => sanitize_text_field((string) ($timing['honeypot'] ?? '')),
            'form_rendered_at' => sanitize_text_field((string) ($timing['form_rendered_at'] ?? '')),
            'submit_duration_ms' => $submit_duration_ms,
            'client_ip_hash' => $client_ip ? hash_hmac('sha256', $client_ip, $salt) : '',
            'user_agent_hash' => $user_agent ? hash_hmac('sha256', $user_agent, $salt) : '',
            'page_path' => sanitize_text_field(wp_parse_url(home_url($request_uri), PHP_URL_PATH) ?: ''),
            'referrer_host' => sanitize_text_field((string) $referrer_host),
            'placement_mode' => sanitize_key($schema['placement_mode'] ?? ''),
            'product_selection_mode' => sanitize_key($schema['product_selection_mode'] ?? ''),
            'external_product_id' => sanitize_text_field((string) ($schema['debug']['requested_external_product_id'] ?? '')),
            'external_variant_id' => sanitize_text_field((string) ($schema['debug']['requested_external_variant_id'] ?? '')),
            'shipping_method' => sanitize_key((string) ($timing['shipping_method'] ?? '')),
            'shipping_label' => sanitize_text_field((string) ($timing['shipping_label'] ?? '')),
            'shipping_fee' => max(0, (float) ($timing['shipping_fee'] ?? 0)),
        ];
    }
}
