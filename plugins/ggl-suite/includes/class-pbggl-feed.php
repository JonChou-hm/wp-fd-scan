<?php
namespace PBGGL;

defined('ABSPATH') || exit;

/**
 * Free Merchant Center engine: one all-products feed, refreshed daily.
 *
 * Advanced filters, multiple feeds, destinations, locales and schedules are
 * implemented by the separately distributed premium engine.
 */
final class Feed_Engine {
    private const JOB_OPTION = 'pbggl_feed_free_job';
    private const TOKEN_OPTION = 'pbggl_feed_free_token';
    private const BATCH_SIZE = 150;

    /** @var Settings */
    private $settings;

    public function __construct(Settings $settings) {
        $this->settings = $settings;
        add_action('admin_post_pbggl_generate_free_feed', [$this, 'handle_generate']);
        add_action('pbggl_free_feed_batch', [$this, 'process_batch']);
    }

    public function register_rewrite(): void {
        add_rewrite_tag('%pbggl_feed%', '([^&]+)');
        add_rewrite_rule('^ggl-suite/feed/products\.xml$', 'index.php?pbggl_feed=products', 'top');
    }

    public function maybe_serve_feed(): void {
        if ((string)get_query_var('pbggl_feed') !== 'products') {
            return;
        }
        if ((int)$this->settings->get('feed_enabled', 0) !== 1) {
            status_header(404);
            exit;
        }
        $token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
        if ($token === '' || !hash_equals($this->token(), $token)) {
            status_header(403);
            nocache_headers();
            exit;
        }
        $file = $this->file_path();
        if (!is_file($file)) {
            status_header(404);
            exit;
        }
        nocache_headers();
        header('Content-Type: application/xml; charset=UTF-8');
        header('Content-Disposition: inline; filename="ggl-suite-products.xml"');
        header('X-Content-Type-Options: nosniff');
        $contents = pbggl_get_file_contents($file);
        if (is_string($contents)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Generated XML file is the response body.
            echo $contents;
        }
        exit;
    }

    public function cron(): void {
        if ((int)$this->settings->get('feed_enabled', 0) !== 1) {
            return;
        }
        $job = get_option(self::JOB_OPTION, []);
        if (is_array($job) && ($job['status'] ?? '') === 'running') {
            $this->schedule_batch();
            return;
        }
        $last = is_array($job) ? (int)($job['completed_at'] ?? 0) : 0;
        if ($last <= time() - DAY_IN_SECONDS) {
            $this->start_job();
        }
    }

    public function handle_generate(): void {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You are not allowed to generate this feed.', 'ggl-suite'));
        }
        check_admin_referer('pbggl_generate_free_feed');
        $this->start_job();
        wp_safe_redirect(add_query_arg(['page' => 'pbggl', 'tab' => 'feed', 'feed_job' => 'started'], admin_url('admin.php')));
        exit;
    }

    public function process_batch(): void {
        $job = get_option(self::JOB_OPTION, []);
        if (!is_array($job) || ($job['status'] ?? '') !== 'running') {
            return;
        }
        if (!$this->acquire_lock()) {
            return;
        }
        try {
        global $wpdb;
        $last_id = max(0, (int)($job['last_id'] ?? 0));
        $ids = array_map('absint', (array)$wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('product','product_variation') AND ID > %d ORDER BY ID ASC LIMIT %d",
            $last_id,
            self::BATCH_SIZE
        )));
        $xml = '';
        foreach ($ids as $id) {
            $product = function_exists('wc_get_product') ? wc_get_product($id) : null;
            if (!$product instanceof \WC_Product || !$product->is_visible()) {
                continue;
            }
            $item = $this->product_data($product);
            if (!empty($item)) {
                $xml .= $this->item_xml($item);
            }
        }
        if ($xml !== '' && !pbggl_append_file_contents((string)$job['temp_file'], $xml)) {
            $job['status'] = 'failed';
            $job['error'] = 'write_failed';
            update_option(self::JOB_OPTION, $job, false);
            return;
        }
        $job['last_id'] = !empty($ids) ? max($ids) : $last_id;
        $job['offset'] = (int)($job['processed'] ?? 0) + count($ids);
        $job['processed'] = (int)($job['processed'] ?? 0) + count($ids);
        $job['updated_at'] = time();
        if (count($ids) < self::BATCH_SIZE) {
            pbggl_append_file_contents((string)$job['temp_file'], "\n</channel>\n</rss>\n");
            if (!pbggl_move_file((string)$job['temp_file'], $this->file_path())) {
                $job['status'] = 'failed';
                $job['error'] = 'publish_failed';
            } else {
                $job['status'] = 'complete';
                $job['completed_at'] = time();
                do_action('pbggl_value_counter', 'feed_products_processed', (int)$job['processed']);
            }
        }
        update_option(self::JOB_OPTION, $job, false);
        if ($job['status'] === 'running') {
            $this->schedule_batch();
        }
        } finally {
            delete_option('pbggl_free_feed_lock');
        }
    }

    public function get_functions(): array {
        return [];
    }

    public function get_function_source_options(): array {
        return [];
    }

    public function get_attribute_select_options(): array {
        return [];
    }

    public function get_meta_key_select_options(): array {
        return [
            '_gtin' => 'GTIN (_gtin)',
            '_mpn' => 'MPN (_mpn)',
            '_wpm_gtin_code' => 'GTIN (_wpm_gtin_code)',
            '_alg_ean' => 'EAN (_alg_ean)',
        ];
    }

    public function render_admin(): void {
        $job = get_option(self::JOB_OPTION, []);
        $url = home_url('/ggl-suite/feed/products.xml');
        $url = add_query_arg('token', $this->token(), $url);
        echo '<h2>' . esc_html__('Merchant Center Product Feed', 'ggl-suite') . '</h2>';
        echo '<p>' . esc_html__('The Free edition provides one daily feed containing all eligible published products and variations, with no product quota.', 'ggl-suite') . '</p>';
        echo '<p><label><strong>' . esc_html__('Secure feed URL', 'ggl-suite') . '</strong><br><input type="text" readonly class="large-text code" value="' . esc_attr($url) . '"></label></p>';
        if (is_array($job) && !empty($job['status'])) {
            echo '<p>' . esc_html(sprintf(
                __('Status: %1$s. Products inspected: %2$d.', 'ggl-suite'),
                (string)$job['status'],
                (int)($job['processed'] ?? 0)
            )) . '</p>';
        }
        if (is_file($this->file_path())) {
            echo '<p><a class="button" href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Preview XML Feed', 'ggl-suite') . '</a> ';
            echo '<span class="description">' . esc_html(size_format((int)filesize($this->file_path()))) . '</span></p>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="pbggl_generate_free_feed">';
        wp_nonce_field('pbggl_generate_free_feed');
        submit_button(__('Generate Feed Now', 'ggl-suite'), 'secondary', 'submit', false);
        echo '</form>';
    }

    private function start_job(): void {
        $existing = get_option(self::JOB_OPTION, []);
        if (is_array($existing) && ($existing['status'] ?? '') === 'running') {
            $this->schedule_batch();
            return;
        }
        $dir = $this->directory();
        wp_mkdir_p($dir);
        $this->protect_directory($dir);
        $legacy_file = trailingslashit($dir) . 'products.xml';
        if (is_file($legacy_file)) {
            pbggl_delete_file($legacy_file);
        }
        $temp = trailingslashit($dir) . 'products-' . wp_generate_password(12, false, false) . '.tmp';
        $header = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $header .= '<rss xmlns:g="http://base.google.com/ns/1.0" version="2.0">' . "\n<channel>\n";
        $header .= '<title>' . $this->xml(get_bloginfo('name') . ' products') . "</title>\n";
        $header .= '<link>' . $this->xml(home_url('/')) . "</link>\n";
        $header .= '<description>' . $this->xml('WooCommerce product feed generated by GGL Suite') . "</description>\n";
        if (!pbggl_put_file_contents($temp, $header)) {
            update_option(self::JOB_OPTION, ['status' => 'failed', 'error' => 'initial_write_failed'], false);
            return;
        }
        update_option(self::JOB_OPTION, [
            'status' => 'running',
            'offset' => 0,
            'last_id' => 0,
            'processed' => 0,
            'started_at' => time(),
            'temp_file' => $temp,
        ], false);
        $this->schedule_batch();
    }

    private function product_data(\WC_Product $product): array {
        $id = (int)$product->get_id();
        $parent_id = $product->is_type('variation') ? (int)$product->get_parent_id() : 0;
        $context_id = $parent_id ?: $id;
        $link = get_permalink($context_id);
        if (!$link || !$product->get_price()) {
            return [];
        }
        $image_id = (int)$product->get_image_id();
        if (!$image_id && $parent_id) {
            $image_id = (int)get_post_thumbnail_id($parent_id);
        }
        $brand = $this->brand($context_id);
        $gtin_keys = array_values(array_unique(array_filter([
            (string)$this->settings->get('feed_gtin_meta_key', '_gtin'),
            '_gtin', 'gtin', '_wpm_gtin_code', '_alg_ean', 'ean',
        ])));
        $mpn_keys = array_values(array_unique(array_filter([
            (string)$this->settings->get('feed_mpn_meta_key', '_mpn'), '_mpn', 'mpn',
        ])));
        $category_keys = array_values(array_unique(array_filter([
            (string)$this->settings->get('feed_google_category_meta_key', '_google_product_category'),
            '_google_product_category', 'google_product_category', '_wc_gpf_google_product_category',
        ])));
        $gtin = $this->meta($id, $gtin_keys);
        if ($gtin === '' && $parent_id) {
            $gtin = $this->meta($parent_id, $gtin_keys);
        }
        $mpn = $this->meta($id, $mpn_keys);
        if ($mpn === '' && $parent_id) {
            $mpn = $this->meta($parent_id, $mpn_keys);
        }
        $identifier_exists = $gtin !== '' || $mpn !== '' || trim((string)$product->get_sku()) !== '';
        $gallery_ids = array_slice(array_map('absint', (array)$product->get_gallery_image_ids()), 0, 10);
        if (empty($gallery_ids) && $parent_id) {
            $parent = wc_get_product($parent_id);
            $gallery_ids = $parent instanceof \WC_Product ? array_slice(array_map('absint', $parent->get_gallery_image_ids()), 0, 10) : [];
        }
        $additional_images = [];
        foreach ($gallery_ids as $gallery_id) {
            $gallery_url = wp_get_attachment_image_url($gallery_id, 'full');
            if (is_string($gallery_url) && $gallery_url !== '') {
                $additional_images[] = $gallery_url;
            }
        }
        $availability = $product->is_in_stock() ? (
            $product->is_on_backorder() ? 'backorder' : 'in_stock'
        ) : 'out_of_stock';
        $currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD';
        $description = trim(wp_strip_all_tags((string)$product->get_description()));
        if ($description === '') {
            $description = trim(wp_strip_all_tags((string)$product->get_short_description()));
        }
        $data = [
            'id' => $product->get_sku() ?: (string)$id,
            'title' => $product->get_name(),
            'description' => $description ?: $product->get_name(),
            'link' => $link,
            'image_link' => $image_id ? wp_get_attachment_image_url($image_id, 'full') : '',
            'additional_image_link' => $additional_images,
            'availability' => $availability,
            'condition' => (string)$this->settings->get('feed_condition', 'new'),
            'price' => wc_format_decimal($product->get_regular_price() ?: $product->get_price(), wc_get_price_decimals()) . ' ' . $currency,
            'sale_price' => $product->is_on_sale() ? wc_format_decimal($product->get_sale_price(), wc_get_price_decimals()) . ' ' . $currency : '',
            'brand' => $brand,
            'gtin' => $gtin,
            'mpn' => $mpn ?: (string)$product->get_sku(),
            'identifier_exists' => $identifier_exists ? 'yes' : 'no',
            'item_group_id' => $parent_id ? (string)$parent_id : '',
            'product_type' => $this->product_type($context_id),
            'google_product_category' => $this->meta($context_id, $category_keys),
        ];
        return (array)apply_filters('pbggl_free_feed_product_data', $data, $product);
    }

    private function item_xml(array $item): string {
        $xml = "<item>\n";
        foreach ($item as $key => $value) {
            if ($value === '' || $value === null) {
                continue;
            }
            $values = is_array($value) ? $value : [$value];
            foreach ($values as $single_value) {
                if (!is_scalar($single_value) || (string)$single_value === '') {
                    continue;
                }
                $xml .= '<g:' . sanitize_key((string)$key) . '>' . $this->xml((string)$single_value) . '</g:' . sanitize_key((string)$key) . ">\n";
            }
        }
        return $xml . "</item>\n";
    }

    private function xml(string $value): string {
        return htmlspecialchars($value, ENT_XML1 | ENT_COMPAT, 'UTF-8');
    }

    private function product_type(int $product_id): string {
        $terms = get_the_terms($product_id, 'product_cat');
        return is_array($terms) ? implode(' > ', wp_list_pluck($terms, 'name')) : '';
    }

    private function brand(int $product_id): string {
        if ((string)$this->settings->get('brand_source', 'taxonomy') === 'meta') {
            $key = trim((string)$this->settings->get('brand_meta_key', ''));
            return $key ? trim((string)get_post_meta($product_id, $key, true)) : '';
        }
        $taxonomy = trim((string)$this->settings->get('brand_taxonomy', 'product_brand'));
        if ($taxonomy && taxonomy_exists($taxonomy)) {
            $terms = get_the_terms($product_id, $taxonomy);
            return is_array($terms) && !empty($terms) ? (string)$terms[0]->name : '';
        }
        return '';
    }

    private function meta(int $product_id, array $keys): string {
        foreach ($keys as $key) {
            $value = trim((string)get_post_meta($product_id, $key, true));
            if ($value !== '') {
                return $value;
            }
        }
        return '';
    }

    private function token(): string {
        $token = (string)get_option(self::TOKEN_OPTION, '');
        if (strlen($token) < 32) {
            $token = wp_generate_password(48, false, false);
            update_option(self::TOKEN_OPTION, $token, false);
        }
        return $token;
    }

    private function directory(): string {
        $upload = wp_upload_dir(null, false);
        return trailingslashit((string)$upload['basedir']) . 'pluginbros-feeds';
    }

    private function file_path(): string {
        return trailingslashit($this->directory()) . 'products-' . substr(hash('sha256', $this->token()), 0, 24) . '.xml';
    }

    private function schedule_batch(): void {
        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action('pbggl_free_feed_batch', [], 'ggl-suite');
        } elseif (!wp_next_scheduled('pbggl_free_feed_batch')) {
            wp_schedule_single_event(time() + 5, 'pbggl_free_feed_batch');
        }
    }

    private function acquire_lock(): bool {
        $key = 'pbggl_free_feed_lock';
        if (add_option($key, time(), '', 'no')) {
            return true;
        }
        $created = (int)get_option($key, 0);
        if ($created > 0 && $created < time() - 10 * MINUTE_IN_SECONDS) {
            delete_option($key);
            return add_option($key, time(), '', 'no');
        }
        return false;
    }

    private function protect_directory(string $directory): void {
        if (!is_dir($directory)) {
            return;
        }
        if (!is_file(trailingslashit($directory) . 'index.html')) {
            pbggl_put_file_contents(trailingslashit($directory) . 'index.html', '');
        }
        if (!is_file(trailingslashit($directory) . '.htaccess')) {
            pbggl_put_file_contents(
                trailingslashit($directory) . '.htaccess',
                "Require all denied\nDeny from all\n"
            );
        }
    }
}
