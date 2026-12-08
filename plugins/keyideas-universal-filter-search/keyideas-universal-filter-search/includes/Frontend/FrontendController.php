<?php
/**
 * Frontend WooCommerce filter rendering and query integration.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Frontend;

use KeyideasUniversalFilterSearch\Core\Installer;
use KeyideasUniversalFilterSearch\Core\ShopAssignment;

defined('ABSPATH') || exit;

/**
 * Renders assigned filter sets and applies selected values to product archives.
 */
class FrontendController
{
    /**
     * Cached query parameter keys the plugin reads.
     *
     * @var array<int,string>|null
     */
    private $filter_param_keys = null;

    /**
     * Cached active filter set for the current archive.
     *
     * @var array<string,mixed>|null
     */
    private $active_filter_set = null;

    /**
     * Cached filter items.
     *
     * @var array<int,array<string,mixed>>|null
     */
    private $active_items = null;

    /**
     * Cached keyword search matches, keyed by term and fields.
     *
     * @var array<string,array<int,int>>
     */
    private $search_ids_cache = array();
/**
     * Register frontend hooks.
     *
     * @return void
     */
    public function register()
    {
        _deprecated_function(__METHOD__, '0.1.11', 'includes/hooks.php');
    }

    /**
     * Enqueue frontend assets only when a filter set can render.
     *
     * @return void
     */
    public function enqueue_assets()
    {
        if (! $this->get_active_filter_set()) {
            return;
        }

        $frontend_css_path = KUFS_PLUGIN_PATH . 'assets/frontend/css/frontend.min.css';
        $frontend_css_ver  = file_exists($frontend_css_path) ? (string) filemtime($frontend_css_path) : KUFS_VERSION;
        $frontend_js_path  = KUFS_PLUGIN_PATH . 'assets/frontend/js/frontend.js';
        $frontend_js_ver   = file_exists($frontend_js_path) ? (string) filemtime($frontend_js_path) : KUFS_VERSION;

        wp_enqueue_style(
            'kufs-frontend',
            KUFS_PLUGIN_URL . 'assets/frontend/css/frontend.min.css',
            array(),
            $frontend_css_ver
        );

        wp_enqueue_script(
            'kufs-frontend',
            KUFS_PLUGIN_URL . 'assets/frontend/js/frontend.js',
            array(),
            $frontend_js_ver,
            true
        );

        $script_data = array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('kufs_frontend_filter'),
            'i18n'    => array(
                'updating' => __('Updating products', 'keyideas-universal-filter-search'),
            ),
        );
wp_localize_script('kufs-frontend', 'kufsFrontend', $script_data);
    }

    /**
     * Adjust WooCommerce archive toolbar when KUFS is active.
     *
     * @return void
     */
    public function prepare_archive_toolbar()
    {
        $filter_set = $this->get_active_filter_set();

        if (! $filter_set) {
            return;
        }

        remove_action('woocommerce_before_shop_loop', 'woocommerce_result_count', 20);
        remove_action('woocommerce_before_shop_loop', 'woocommerce_result_count', 30);

        // Keep WooCommerce sorting unless the filter set brings its own sort filter.
        if ($this->has_sort_filter($filter_set)) {
            remove_action('woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 20);
            remove_action('woocommerce_before_shop_loop', 'woocommerce_catalog_ordering', 30);
        }

        remove_action('woocommerce_after_shop_loop', 'woocommerce_pagination', 10);
        remove_action('woocommerce_after_shop_loop', 'woocommerce_pagination', 30);

        // Plugin pagination replaces the theme's: Storefront also prints one above the grid.
        if ($this->is_filter_set_plugin_pagination_enabled($filter_set)) {
            remove_action('woocommerce_before_shop_loop', 'woocommerce_pagination', 30);
            remove_action('woocommerce_before_shop_loop', 'storefront_woocommerce_pagination', 30);
        }
    }

    /**
     * Render assigned filters before the WooCommerce product loop.
     *
     * @return void
     */
    public function render_archive_filters()
    {
        $filter_set = $this->get_active_filter_set();

        if (! $filter_set) {
            return;
        }

        echo wp_kses($this->render_filter_set($filter_set), kufs_get_allowed_html());
}
/**
     * Open the AJAX product replacement target around the product loop.
     *
     * @return void
     */
    public function render_product_target_open()
    {
        $filter_set = $this->get_active_filter_set();

        if (! $filter_set || 'ajax' !== $this->get_filter_set_frontend_behavior($filter_set)) {
            return;
        }

        echo '<div class="kufs-products-target" data-kufs-products-target>';
    }

    /**
     * Close the AJAX product replacement target around the product loop.
     *
     * @return void
     */
    public function render_product_target_close()
    {
        $filter_set = $this->get_active_filter_set();

        if (! $filter_set || 'ajax' !== $this->get_filter_set_frontend_behavior($filter_set)) {
            return;
        }

        echo '</div>';
    }

    /**
     * Render plugin-owned product pagination when enabled for the active filter set.
     *
     * @return void
     */
    public function render_plugin_pagination()
    {
        echo wp_kses($this->get_current_query_pagination_markup(), kufs_get_allowed_html());
    }

    /**
     * Hide theme/block pagination when plugin pagination is active.
     *
     * @param string $block_content Block HTML.
     * @param array  $block Block data.
     * @return string
     */
    public function filter_pagination_block($block_content, $block)
    {
        $block_name = isset($block['blockName']) ? (string) $block['blockName'] : '';
        $filter_set = $this->get_active_filter_set();

        if (! $filter_set || ! $block_name) {
            return $block_content;
        }

        // Hide the block theme's sorting control only where the filter set has its own sort filter.
        if ('woocommerce/catalog-sorting' === $block_name) {
            return $this->has_sort_filter($filter_set) ? '' : $block_content;
        }

        if (in_array($block_name, array( 'core/query-pagination', 'woocommerce/product-pagination', 'woocommerce/product-collection-pagination' ), true)) {
            return $this->is_filter_set_plugin_pagination_enabled($filter_set) ? $this->get_current_query_pagination_markup() : '';
        }

        if (false !== strpos($block_name, 'pagination') && (0 === strpos($block_name, 'woocommerce/') || 0 === strpos($block_name, 'core/query-pagination'))) {
            return '';
        }

        return $block_content;
    }

    /**
     * Render filter set shortcode.
     *
     * @param array<string,mixed> $atts Shortcode attributes.
     * @return string
     */
    public function render_shortcode($atts)
    {
        $atts = shortcode_atts(
            array(
                'id' => 0,
            ),
            $atts,
            'kufs_filter_set'
        );

        $filter_set = absint($atts['id']) ? $this->get_filter_set_by_id(absint($atts['id'])) : $this->get_active_filter_set();

        if (! $filter_set) {
            return '';
        }

        $this->enqueue_assets();

        return $this->render_filter_set($filter_set);
    }

    /**
     * Apply filters over AJAX and return refreshed product grid, count label, and pagination markup.
     *
     * Public/nopriv: the response is always a read-only, publicly-visible product listing,
     * the same as anyone could reach by loading the archive URL directly.
     *
     * @return void
     */
    public function handle_ajax_apply_filters()
    {
        check_ajax_referer('kufs_frontend_filter');

        $filter_set_id = isset($_POST['kufs_filter_set_id']) ? absint($_POST['kufs_filter_set_id']) : 0;
        $filter_set    = $filter_set_id ? $this->get_filter_set_by_id($filter_set_id) : null;

        if (! $filter_set) {
            wp_send_json_error(array( 'message' => __('This filter set is no longer available.', 'keyideas-universal-filter-search') ), 404);
        }

        $param_keys = $this->get_filter_param_keys();

        // WooCommerce's own sorting stays available when the filter set has no sort filter.
        if (! $this->has_sort_filter($filter_set)) {
            $param_keys[] = 'orderby';
        }

        FilterRequest::load_ajax_values($param_keys);
        $fragments = $this->render_ajax_product_fragments($filter_set);

        if (! $fragments) {
            wp_send_json_error(array( 'message' => __('Could not read the refreshed product listing.', 'keyideas-universal-filter-search') ), 500);
        }

        wp_send_json_success($fragments);
    }

    
    
    /**
     * Return the query parameter keys the filters and Smart Search use.
     *
     * @return array<int,string>
     */
    private function get_filter_param_keys()
    {
        if (null !== $this->filter_param_keys) {
            return $this->filter_param_keys;
        }

        global $wpdb;

        $filter_items_table = esc_sql(Installer::get_table_names()['filter_items']);
        $source_keys        = $wpdb->get_col("SELECT DISTINCT source_key FROM {$filter_items_table} WHERE status = 'active'"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $keys               = array( SearchResults::TERM_PARAM, SearchResults::FORM_PARAM, 'kufs_sort', 'kufs_price_min', 'kufs_price_max' );

        foreach ((array) $source_keys as $source_key) {
            $param_key = $this->get_param_key((string) $source_key);
            $keys[]    = $param_key;
            $keys[]    = $param_key . '_min';
            $keys[]    = $param_key . '_max';
        }

        $this->filter_param_keys = array_values(array_unique($keys));

        return $this->filter_param_keys;
    }

    /**
     * Return the WordPress and WooCommerce query parameter keys kept when filters change.
     *
     * @return array<int,string>
     */
    private function get_preserved_param_keys()
    {
        $keys = array( 's', 'post_type', 'page_id', 'p', 'product_cat', 'product_tag', 'product_brand', 'orderby', 'order', 'min_price', 'max_price', 'rating_filter', 'filter_stock_status', 'lang', 'currency', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid' );

        if (function_exists('wc_get_attribute_taxonomies')) {
            foreach (wc_get_attribute_taxonomies() as $attribute) {
                $keys[] = 'filter_' . sanitize_key($attribute->attribute_name);
                $keys[] = 'query_type_' . sanitize_key($attribute->attribute_name);
            }
        }

        /**
         * Filter the non-plugin query parameters kept in filter forms, pagination links and chip links.
         *
         * @param array<int,string> $keys Query parameter keys.
         */
        $keys = apply_filters('kufs_preserved_query_params', $keys);

        return is_array($keys) ? array_values(array_unique(array_filter(array_map('sanitize_key', $keys)))) : array();
    }

    /**
     * Read the named request parameters, sanitized.
     *
     * @param array<int,string> $keys Query parameter keys.
     * @return array<string,string|array<int,string>>
     */
    private function get_query_values($keys)
    {
        $values = array();

        foreach ($keys as $key) {
            $value = FilterRequest::get($key);

            if (null !== $value) {
                $values[ $key ] = $value;
            }
        }

        return $values;
    }

    /**
     * Whether a filter set has an active sort filter, which replaces WooCommerce sorting.
     *
     * @param array<string,mixed> $filter_set Filter set row.
     * @return bool
     */
    private function has_sort_filter($filter_set)
    {
        foreach ((array) $this->get_filter_items((int) $filter_set['id']) as $item) {
            if ('system' === (string) $item['source_type'] && 'sort' === (string) $item['source_key']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Render filtered products directly for AJAX responses.
     *
     * @param array<string,mixed> $filter_set Filter set row.
     * @return array<string,string>|null
     */
    private function render_ajax_product_fragments($filter_set)
    {
        if (! class_exists('\WP_Query') || ! function_exists('wc_get_template_part') || ! function_exists('woocommerce_product_loop_start')) {
            return null;
        }

        $items         = $this->get_filter_items((int) $filter_set['id']);
        $tax_query     = $this->get_ajax_archive_tax_query();
        $meta_query    = array();
        $overrides     = $this->build_query_overrides($items, $tax_query, $meta_query);
        // No sort picked ("Default sorting" too): use the store's WooCommerce catalog order, as a page load does.
        $uses_catalog_order = empty($overrides['sort']);
        $products_args      = array_merge(
            array(
                'post_type'           => 'product',
                'post_status'         => 'publish',
                'paged'               => $this->get_ajax_page_number(),
                'posts_per_page'      => $this->get_ajax_products_per_page($filter_set),
                'ignore_sticky_posts' => true,
            ),
            $uses_catalog_order ? $this->get_catalog_ordering_query_args(FilterRequest::get_string('orderby')) : $overrides['sort']
        );

        if (! empty($overrides['tax_query'])) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required for WooCommerce archive filtering.
            $products_args['tax_query'] = $overrides['tax_query'];
        }

        if (! empty($overrides['meta_query'])) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required for WooCommerce archive filtering.
            $products_args['meta_query'] = $overrides['meta_query'];
        }

        if (null !== $overrides['post__in']) {
            $products_args['post__in'] = $overrides['post__in'];

            // Smart Search results stay best first unless the shopper picked a sort.
            if (\KeyideasUniversalFilterSearch\Frontend\SearchResults::is_active() && ! \KeyideasUniversalFilterSearch\Frontend\SearchResults::has_chosen_sort()) {
                $products_args['orderby'] = 'post__in';
                $products_args['order']   = 'ASC';
            }
        }

        $products = new \WP_Query($products_args);

        // Catalog ordering by price, popularity or rating adds posts_clauses filters; drop them after this query.
        if ($uses_catalog_order && function_exists('WC') && WC()->query) {
            WC()->query->remove_ordering_args();
        }

        if (function_exists('wc_set_loop_prop')) {
            wc_set_loop_prop('total', $products->found_posts);
            wc_set_loop_prop('total_pages', $products->max_num_pages);
            wc_set_loop_prop('current_page', max(1, (int) $products_args['paged']));
            wc_set_loop_prop('per_page', (int) $products_args['posts_per_page']);
        }

        ob_start();
        echo '<div class="kufs-products-target" data-kufs-products-target>';
        if ($products->have_posts()) {
            // Standard WooCommerce loop: the templates print and escape their own output.
            woocommerce_product_loop_start();

            while ($products->have_posts()) {
                $products->the_post();
                wc_get_template_part('content', 'product');
            }

            woocommerce_product_loop_end();
        } else {
            echo '<div class="woocommerce-no-products-found">';
            if (function_exists('wc_print_notice')) {
                wc_print_notice(__('No products were found matching your selection.', 'keyideas-universal-filter-search'), 'notice');
            } else {
                echo '<p>' . esc_html__('No products were found matching your selection.', 'keyideas-universal-filter-search') . '</p>';
            }
            echo '</div>';
        }
        echo '</div>';
        $products_html = trim((string) ob_get_clean());

        $pagination_html = $this->render_ajax_pagination($products, $filter_set);
        $total           = absint($products->found_posts);
wp_reset_postdata();

        return array(
            'productsHtml'      => $products_html,
            'paginationHtml'    => $pagination_html,
            'productCountLabel' => $this->format_product_count_label($total),
            'activeFiltersHtml' => $this->get_active_filter_chip_links_html($items, $this->get_ajax_archive_url()),
        );
    }

    /**
     * Return the archive URL the AJAX request came from, used as the base for chip remove links.
     *
     * @return string
     */
    private function get_ajax_archive_url()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_ajax_apply_filters().
        $taxonomy = isset($_POST['kufs_archive_taxonomy']) ? sanitize_key(wp_unslash($_POST['kufs_archive_taxonomy'])) : '';
        $term_id  = isset($_POST['kufs_archive_term_id']) ? absint($_POST['kufs_archive_term_id']) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if ($taxonomy && $term_id && taxonomy_exists($taxonomy)) {
            $link = get_term_link($term_id, $taxonomy);

            if (! is_wp_error($link)) {
                return $link;
            }
        }

        if (function_exists('wc_get_page_permalink')) {
            return wc_get_page_permalink('shop');
        }

        return get_post_type_archive_link('product') ? get_post_type_archive_link('product') : home_url('/');
    }

    /**
     * Return taxonomy constraints for the archive where AJAX filtering was triggered.
     *
     * @return array<int|string,mixed>
     */
    private function get_ajax_archive_tax_query()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_ajax_apply_filters().
        $tax_query = array();
        $taxonomy  = isset($_POST['kufs_archive_taxonomy']) ? sanitize_key(wp_unslash($_POST['kufs_archive_taxonomy'])) : '';
        $term_id   = isset($_POST['kufs_archive_term_id']) ? absint($_POST['kufs_archive_term_id']) : 0;

        if ($taxonomy && $term_id && taxonomy_exists($taxonomy) && term_exists($term_id, $taxonomy)) {
            $tax_query[] = array(
                'taxonomy' => $taxonomy,
                'field'    => 'term_id',
                'terms'    => array( $term_id ),
            );
        }

        if (function_exists('wc_get_product_visibility_term_ids')) {
            $visibility_terms = wc_get_product_visibility_term_ids();

            if (! empty($visibility_terms['exclude-from-catalog'])) {
                $tax_query[] = array(
                    'taxonomy' => 'product_visibility',
                    'field'    => 'term_taxonomy_id',
                    'terms'    => array( absint($visibility_terms['exclude-from-catalog']) ),
                    'operator' => 'NOT IN',
                );
            }
        }

        if (! empty($tax_query)) {
            $tax_query['relation'] = 'AND';
        }

        // phpcs:enable WordPress.Security.NonceVerification.Missing

        return $tax_query;
    }

    /**
     * Return the requested AJAX result page.
     *
     * @return int
     */
    private function get_ajax_page_number()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_ajax_apply_filters().
        $page = 1;

        if (isset($_POST['product-page'])) {
            $page = absint($_POST['product-page']);
        } elseif (isset($_POST['paged'])) {
            $page = absint($_POST['paged']);
        }

        // phpcs:enable WordPress.Security.NonceVerification.Missing

        return max(1, $page);
    }

    /**
     * Return WooCommerce products-per-page setting.
     *
     * @return int
     */
    private function get_ajax_products_per_page($filter_set = null)
    {
        if ($filter_set && $this->is_filter_set_plugin_pagination_enabled($filter_set)) {
            return $this->get_filter_set_pagination_per_page($filter_set);
        }

        if (function_exists('wc_get_default_products_per_page')) {
            return max(1, absint(wc_get_default_products_per_page()));
        }

        return max(1, absint(get_option('posts_per_page', 12)));
    }

    /**
     * Render WooCommerce pagination for an AJAX product query.
     *
     * @param \WP_Query $products Product query.
     * @return string
     */
    private function render_ajax_pagination(\WP_Query $products, $filter_set = null)
    {
        if ($products->max_num_pages <= 1) {
            return '';
        }

        $current    = max(1, $this->get_ajax_page_number());
        $target_url = remove_query_arg(array( 'product-page', 'paged' ), $this->build_ajax_target_url());

        if ($filter_set && $this->is_filter_set_plugin_pagination_enabled($filter_set)) {
            if ('infinite' === $this->get_filter_set_pagination_mode($filter_set)) {
                return $this->render_infinite_pagination_markup((int) $products->max_num_pages, $current, $target_url);
            }

            return $this->render_pagination_markup((int) $products->max_num_pages, $current, $target_url);
        }

        // Mode "off" = plugin pagination off, theme pagination stays (as on page load), so send it over AJAX too.
        $links      = paginate_links(
            array(
                'base'      => esc_url_raw(add_query_arg('product-page', '%#%', $target_url)),
                'format'    => '',
                'current'   => $current,
                'total'     => (int) $products->max_num_pages,
                'type'      => 'list',
                'prev_text' => '&larr;',
                'next_text' => '&rarr;',
            )
        );

        return $links ? '<nav class="woocommerce-pagination">' . $links . '</nav>' : '';
    }

    /**
     * Format product count text.
     *
     * @param int $total Product count.
     * @return string
     */
    private function format_product_count_label($total)
    {
        return sprintf(
            /* translators: %d: Product count. */
            _n('%d product', '%d products', $total, 'keyideas-universal-filter-search'),
            absint($total)
        );
    }

    /**
     * Render KUFS pagination links.
     *
     * @param int    $total_pages Total page count.
     * @param int    $current Current page number.
     * @param string $target_url Archive URL with current non-page query args.
     * @return string
     */
    private function render_pagination_markup($total_pages, $current, $target_url)
    {
        if ($total_pages <= 1) {
            return '';
        }

        $target_url = remove_query_arg(array( 'product-page', 'paged' ), $target_url);
        $links      = paginate_links(
            array(
                'base'      => esc_url_raw(add_query_arg('product-page', '%#%', $target_url)),
                'format'    => '',
                'current'   => max(1, absint($current)),
                'total'     => max(1, absint($total_pages)),
                'type'      => 'array',
                'prev_text' => __('Previous', 'keyideas-universal-filter-search'),
                'next_text' => __('Next', 'keyideas-universal-filter-search'),
            )
        );

        if (empty($links) || ! is_array($links)) {
            return '';
        }

        ob_start();
        ?>
		<nav class="kufs-pagination" data-kufs-pagination aria-label="<?php esc_attr_e('Product pagination', 'keyideas-universal-filter-search'); ?>">
			<ul>
				<?php foreach ($links as $link) : ?>
					<li><?php echo wp_kses_post($link); ?></li>
				<?php endforeach; ?>
			</ul>
		</nav>
		<?php
        return trim((string) ob_get_clean());
    }

    /**
     * Render KUFS infinite pagination loader.
     *
     * @param int    $total_pages Total page count.
     * @param int    $current Current page number.
     * @param string $target_url Archive URL with current non-page query args.
     * @return string
     */
    private function render_infinite_pagination_markup($total_pages, $current, $target_url)
    {
        $total_pages = max(1, absint($total_pages));
        $current     = max(1, absint($current));

        if ($total_pages <= 1 || $current >= $total_pages) {
            return '';
        }

        $next_page  = $current + 1;
        $target_url = remove_query_arg(array( 'product-page', 'paged' ), $target_url);
        $next_url   = esc_url(add_query_arg('product-page', $next_page, $target_url));

        ob_start();
        ?>
		<nav class="kufs-infinite-pagination" data-kufs-pagination data-kufs-infinite-pagination data-kufs-current-page="<?php echo esc_attr((string) $current); ?>" data-kufs-total-pages="<?php echo esc_attr((string) $total_pages); ?>" data-kufs-next-page="<?php echo esc_attr((string) $next_page); ?>" data-kufs-next-url="<?php echo esc_url($next_url); ?>" aria-label="<?php esc_attr_e('Product pagination', 'keyideas-universal-filter-search'); ?>">
			<div class="kufs-infinite-pagination__loader" role="status" aria-live="polite" aria-label="<?php esc_attr_e('Loading more products', 'keyideas-universal-filter-search'); ?>">
				<span aria-hidden="true"></span>
				<span aria-hidden="true"></span>
				<span aria-hidden="true"></span>
			</div>
		</nav>
		<?php
        return trim((string) ob_get_clean());
    }

    /**
     * Return plugin pagination for the current main query.
     *
     * @return string
     */
    private function get_current_query_pagination_markup()
    {
        static $already_rendered = false;

        global $wp_query;

        $filter_set = $this->get_active_filter_set();

        if (! $filter_set || ! $this->is_filter_set_plugin_pagination_enabled($filter_set) || ! $wp_query instanceof \WP_Query) {
            return '';
        }

        if ($already_rendered) {
            return '';
        }

        $already_rendered = true;

        if ('infinite' === $this->get_filter_set_pagination_mode($filter_set)) {
            return $this->render_infinite_pagination_markup((int) $wp_query->max_num_pages, $this->get_current_page_number(), $this->get_current_pagination_url());
        }

        return $this->render_pagination_markup((int) $wp_query->max_num_pages, $this->get_current_page_number(), $this->get_current_pagination_url());
    }

    /**
     * Build the filtered archive URL used for history and pagination links.
     *
     * @return string
     */
    private function build_ajax_target_url()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_ajax_apply_filters().
        $taxonomy = isset($_POST['kufs_archive_taxonomy']) ? sanitize_key(wp_unslash($_POST['kufs_archive_taxonomy'])) : '';
        $term_id  = isset($_POST['kufs_archive_term_id']) ? absint($_POST['kufs_archive_term_id']) : 0;
        $base_url = home_url('/');

        if ($taxonomy && $term_id && taxonomy_exists($taxonomy) && term_exists($term_id, $taxonomy)) {
            $link = get_term_link($term_id, $taxonomy);

            if (! is_wp_error($link)) {
                $base_url = $link;
            }
        } elseif (function_exists('wc_get_page_permalink')) {
            $base_url = wc_get_page_permalink('shop');
        }

        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $query_args = array_map(array( $this, 'sanitize_query_arg_value' ), $this->get_query_values(array_merge($this->get_filter_param_keys(), array( 'orderby' ))));

        return $query_args ? add_query_arg($query_args, $base_url) : $base_url;
    }

    /**
     * Sanitize and URL-encode a value (recursively for arrays) before it reaches add_query_arg().
     *
     * add_query_arg() does not encode its values, so anything containing `&`, `#`, or `%` would
     * otherwise corrupt the query string or inject extra parameters.
     *
     * @param mixed $value Raw request value.
     * @return mixed
     */
    private function sanitize_query_arg_value($value)
    {
        if (is_array($value)) {
            return array_map(array( $this, 'sanitize_query_arg_value' ), $value);
        }

        return rawurlencode(sanitize_text_field((string) $value));
    }

    /**
     * Extract the product grid, pagination, and result-count fragments from a rendered archive page.
     *
     * Tries the WooCommerce Blocks markup first, then the classic shortcode/template markup, so this
     * works regardless of whether the active theme uses block templates or classic ones.
     *
     * @param string $html Rendered archive page HTML.
     * @return array<string,string>|null
     */
    private function extract_archive_fragments($html)
    {
        if ('' === trim((string) $html)) {
            return null;
        }

        $dom      = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($dom);

        $grid = $this->find_first_fragment(
            $xpath,
            array(
                array( 'ul', 'wc-block-product-template' ),
                array( '', 'wc-block-product-template' ),
                array( '', 'wp-block-woocommerce-product-template' ),
                array( 'ul', 'products' ),
                array( '', 'wp-block-woocommerce-product-collection' ),
                array( '', 'wc-block-product-collection' ),
                array( '', 'wp-block-post-template' ),
                array( '', 'wp-block-query' ),
            )
        );

        if (! $grid) {
            // No matching products: WooCommerce renders a "no results" notice in place of the
            // grid instead, on both classic and block themes. That's a valid, successful state,
            // not an error.
            $grid = $this->find_first_fragment(
                $xpath,
                array(
                    array( '', 'wp-block-woocommerce-product-collection-no-results' ),
                    array( '', 'wc-block-product-collection-no-results' ),
                    array( '', 'wc-block-components-notice-banner' ),
                    array( '', 'woocommerce-no-products-found' ),
                )
            );
        }

        if (! $grid) {
            return null;
        }

        $pagination = $this->find_first_fragment(
            $xpath,
            array(
                array( 'nav', 'woocommerce-pagination' ),
                array( '', 'wc-block-pagination' ),
                array( '', 'wp-block-query-pagination' ),
                array( '', 'wp-block-woocommerce-product-collection-pagination' ),
            )
        );

        $count_nodes = $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' kufs-product-count ')]");

        return array(
            'productsHtml'      => $grid,
            'paginationHtml'    => $pagination ? $pagination : '',
            'productCountLabel' => $count_nodes && $count_nodes->length ? trim($count_nodes->item(0)->textContent) : '',
        );
    }

    /**
     * Return the first matching node's outer HTML, or null.
     *
     * @param \DOMXPath                            $xpath DOM xpath instance.
     * @param array<int,array{0:string,1:string}> $candidates List of [tag, class] pairs, tag may be empty for any tag.
     * @return string|null
     */
    private function find_first_fragment(\DOMXPath $xpath, $candidates)
    {
        foreach ($candidates as $candidate) {
            list($tag, $class) = $candidate;
            $tag_xpath = $tag ? $tag : '*';
            $nodes     = $xpath->query("//{$tag_xpath}[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]");

            if ($nodes && $nodes->length) {
                $node = $nodes->item(0);

                return $node->ownerDocument->saveHTML($node);
            }
        }

        return null;
    }

    /**
     * Apply selected filter values to the main WooCommerce query.
     *
     * @param \WP_Query $query Query instance.
     * @return void
     */
    public function apply_archive_filters($query)
    {
        if (is_admin() || ! $query->is_main_query() || ! $this->is_product_archive_query($query)) {
            return;
        }

        $filter_set = $this->get_active_filter_set();
        $items      = $filter_set ? $this->get_filter_items((int) $filter_set['id']) : array();

        if (! $filter_set || empty($items)) {
            return;
        }

        if ($this->is_filter_set_plugin_pagination_enabled($filter_set)) {
            $query->set('posts_per_page', $this->get_filter_set_pagination_per_page($filter_set));
            $query->set('paged', $this->get_current_page_number());
        }

        $overrides = $this->build_query_overrides($items, (array) $query->get('tax_query'), (array) $query->get('meta_query'));

        if (! empty($overrides['tax_query'])) {
            $query->set('tax_query', $overrides['tax_query']); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
        }

        if (! empty($overrides['meta_query'])) {
            $query->set('meta_query', $overrides['meta_query']); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        }

        foreach ($overrides['sort'] as $key => $value) {
            $query->set($key, $value);
        }

        // WC_Query::product_query() (also pre_get_posts, priority 10) resets the order; reapply_archive_overrides() restores it.
        if (! empty($overrides['sort'])) {
            $query->set('kufs_sort', $overrides['sort']);
        }

        if (null !== $overrides['post__in']) {
            $existing_post_in = array_filter(array_map('absint', (array) $query->get('post__in')));
            $post_in          = empty($existing_post_in) ? $overrides['post__in'] : array_values(array_intersect($existing_post_in, $overrides['post__in']));

            $query->set('post__in', empty($post_in) ? array( 0 ) : $post_in);
            // WC_Query::product_query() (also pre_get_posts, priority 10) resets post__in; reapply_archive_overrides() restores it.
            $query->set('kufs_post__in', empty($post_in) ? array( 0 ) : $post_in);
        }
    }

    /**
     * Put the filters' product ID limit and sort back after WooCommerce reset them on the main shop query.
     *
     * Runs on pre_get_posts after WooCommerce (priority 15). Without it, filters that limit by product IDs
     * (collections, keyword search, discount, variation meta) and the Sort filter had no effect on a page load.
     *
     * @param \WP_Query $query Query instance.
     * @return void
     */
    public function reapply_archive_overrides($query)
    {
        if (is_admin() || ! $query->is_main_query()) {
            return;
        }

        $kufs_sort = $query->get('kufs_sort');

        if (is_array($kufs_sort) && ! empty($kufs_sort)) {
            // WooCommerce may have added its own ORDER BY (price, popularity, rating) through posts_clauses.
            if (function_exists('WC') && WC()->query) {
                WC()->query->remove_ordering_args();
            }

            foreach ($kufs_sort as $key => $value) {
                $query->set($key, $value);
            }
        }

        $kufs_post_in = $query->get('kufs_post__in');

        if (! is_array($kufs_post_in) || empty($kufs_post_in)) {
            return;
        }

        $kufs_post_in = array_map('absint', $kufs_post_in);
        $existing     = array_filter(array_map('absint', (array) $query->get('post__in')));
        $post_in      = empty($existing) ? $kufs_post_in : array_values(array_intersect($existing, $kufs_post_in));

        $query->set('post__in', empty($post_in) ? array( 0 ) : $post_in);
    }

    /**
     * Return the WooCommerce catalog order as WP_Query args: the shopper's choice, or the store's default.
     *
     * @param string $orderby Chosen order, such as "price-desc", or '' for the default.
     * @return array<string,mixed>
     */
    private function get_catalog_ordering_query_args($orderby = '')
    {
        if (! function_exists('WC') || ! WC()->query || ! method_exists(WC()->query, 'get_catalog_ordering_args')) {
            return array(
                'orderby' => 'menu_order title',
                'order'   => 'ASC',
            );
        }

        $parts    = explode('-', $orderby, 2);
        $ordering = WC()->query->get_catalog_ordering_args($parts[0], isset($parts[1]) ? $parts[1] : '');
        $args     = array(
            'orderby' => isset($ordering['orderby']) ? $ordering['orderby'] : 'menu_order title',
            'order'   => isset($ordering['order']) ? $ordering['order'] : 'ASC',
        );

        if (! empty($ordering['meta_key'])) {
            $args['meta_key'] = $ordering['meta_key']; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        }

        return $args;
    }

    /**
     * Build tax_query/meta_query/sort overrides for a filter set's items from the current request data.
     *
     * Shared by the normal pre_get_posts path and the AJAX filter endpoint, so both read
     * filter selections through the exact same rules (only the request source differs).
     *
     * @param array<int,array<string,mixed>> $items Active filter items.
     * @param array<int|string,mixed>        $base_tax_query Existing tax_query to build on top of.
     * @param array<int|string,mixed>        $base_meta_query Existing meta_query to build on top of.
     * @return array{tax_query: array<int|string,mixed>, meta_query: array<int|string,mixed>, sort: array<string,string>, post__in: array<int,int>|null}
     */
    private function build_query_overrides($items, $base_tax_query = array(), $base_meta_query = array())
    {
        $tax_query  = $base_tax_query;
        $meta_query = $base_meta_query;
        $sort       = array();
        $post_in    = null;

        foreach ($items as $item) {
            $source_key = (string) $item['source_key'];
            $param_key  = $this->get_param_key($source_key);
if ('system' === $item['source_type'] && 'sort' === $source_key) {
                $sort = $this->get_sort_overrides($this->map_selected_value_to_source($this->get_scalar_request_value($param_key), $item));
                continue;
            }

            if ('_price' === $source_key) {
                // Both price UIs share kufs_price_min/max; the full default range means "no filter".
                $this->apply_price_filter($meta_query, $item);
                continue;
            }

            if ('range_nonlinear' === (string) $item['ui_type']) {
                $this->apply_nonlinear_range_filter($meta_query, $item, $param_key);
                continue;
            }

            if ('stepper' === (string) $item['ui_type']) {
                $stepper_config  = $this->decode_json(isset($item['config_json']) ? $item['config_json'] : '');
                $stepper_options = $this->sort_options_by_config($this->get_filter_options($item), $stepper_config);

                if (count($stepper_options) < 2) {
                    continue;
                }

                $stepper_max_index = count($stepper_options);
                $stepper_min       = FilterRequest::get_int($param_key . '_min', 0);
                $stepper_max       = FilterRequest::get_int($param_key . '_max', $stepper_max_index);
                $stepper_min       = max(0, min($stepper_min, $stepper_max_index));
                $stepper_max       = max(0, min($stepper_max, $stepper_max_index));

                if ($stepper_min > $stepper_max) {
                    $stepper_min = $stepper_max;
                }

                if (0 === $stepper_min && $stepper_max_index === $stepper_max) {
                    continue;
                }

                $selected_values = wp_list_pluck(array_slice($stepper_options, $stepper_min, $stepper_max - $stepper_min), 'value');
            } else {
                $selected_values = $this->get_array_request_value($param_key);

                if (empty($selected_values)) {
                    continue;
                }

                $selected_values = $this->map_selected_values_to_source($selected_values, $item);
            }
if ('_stock_status' === $source_key) {
                $meta_query[] = array(
                    'key'     => '_stock_status',
                    'value'   => array_map('sanitize_key', $selected_values),
                    'compare' => 'IN',
                );
                continue;
            }

            if ('_wc_average_rating' === $source_key) {
                $rating = max(array_map('absint', $selected_values));
                if ($rating > 0) {
                    $meta_query[] = array(
                        'key'     => '_wc_average_rating',
                        'value'   => $rating,
                        'type'    => 'DECIMAL',
                        'compare' => '>=',
                    );
                }
                continue;
            }

            
            if ('meta' === $item['source_type']) {
                // Meta keys and values are matched as stored ("11.05", "Yellow Gold"), never as slugs.
                $meta_key    = trim(sanitize_text_field($source_key));
                $meta_values = array_values(array_unique(array_filter(array_map('sanitize_text_field', $selected_values), 'strlen')));

                if ('' === $meta_key || empty($meta_values)) {
                    continue;
                }

                $variation_parents = $this->get_meta_variation_parent_ids($meta_key, $meta_values);

                if (empty($variation_parents)) {
                    $meta_query[] = array(
                        'key'     => $meta_key,
                        'value'   => $meta_values,
                        'compare' => 'IN',
                    );
                    continue;
                }

                // Some values live only on variations: match the product itself or any of its variations.
                $meta_ids = array_values(array_unique(array_merge($this->get_meta_product_ids($meta_key, $meta_values), $variation_parents)));
                $post_in  = null === $post_in ? $meta_ids : array_values(array_intersect($post_in, $meta_ids));
                $post_in  = empty($post_in) ? array( 0 ) : $post_in;
                continue;
            }
            

            if (taxonomy_exists($source_key)) {
                $tax_query[] = array(
                    'taxonomy' => $source_key,
                    'field'    => 'slug',
                    'terms'    => array_map('sanitize_title', $selected_values),
                    'operator' => 'IN',
                );
            }
        }

        // On a Smart Search results page, filters only narrow the search results, also over AJAX.
        $smart_ids = \KeyideasUniversalFilterSearch\Frontend\SearchResults::get_ids();

        if (null !== $smart_ids) {
            $post_in = null === $post_in ? $smart_ids : array_values(array_intersect($smart_ids, $post_in));
            $post_in = empty($post_in) ? array( 0 ) : $post_in;
        }

        if (! empty($tax_query)) {
            $tax_query['relation'] = isset($tax_query['relation']) ? $tax_query['relation'] : 'AND';
        }

        if (! empty($meta_query)) {
            $meta_query['relation'] = isset($meta_query['relation']) ? $meta_query['relation'] : 'AND';
        }

        return array(
            'tax_query'  => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
            'meta_query' => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            'sort'       => $sort,
            'post__in'   => $post_in,
        );
    }

    /**
     * Render filter set HTML.
     *
     * @param array<string,mixed> $filter_set Filter set row.
     * @return string
     */
    private function render_filter_set($filter_set)
    {
        $items = $this->get_filter_items((int) $filter_set['id']);

        if (empty($items)) {
            return '';
        }

        $active_count      = $this->get_active_filter_count($items);
        $action_url        = $this->get_current_archive_url();
        $frontend_behavior = $this->get_filter_set_frontend_behavior($filter_set);
        $apply_button_mode = $this->get_filter_set_apply_button_mode($filter_set);
        $archive_context   = $this->get_current_archive_taxonomy_context();
        $top_items         = array();
        $drawer_items      = array();
        $set_placement     = 'sidebar';
$floating_filter_button = false;
foreach ($items as $item) {
            $config    = $this->decode_json(isset($item['config_json']) ? $item['config_json'] : '');
            $placement = isset($config['placement']) ? $config['placement'] : 'sidebar';
            $placement = 'default' === $placement ? $set_placement : $placement;
            $placement = in_array($placement, array( 'sidebar', 'top', 'both' ), true) ? $placement : 'sidebar';

            if ('top' === $placement || 'both' === $placement) {
                $top_items[] = $item;
            }

            if ('sidebar' === $placement || 'both' === $placement) {
                $drawer_items[] = $item;
            }
        }

        ob_start();
        ?>
		<div class="kufs-frontend<?php echo $floating_filter_button && ! empty($drawer_items) ? ' kufs-frontend--floating-filter-button' : ''; ?>" data-kufs-frontend data-kufs-apply-mode="<?php echo esc_attr($apply_button_mode); ?>" data-kufs-pagination-mode="<?php echo esc_attr($this->get_filter_set_pagination_mode($filter_set)); ?>" <?php echo 'ajax' === $frontend_behavior ? 'data-kufs-frontend-behavior="ajax"' : ''; ?>>
			<?php
?>

			<?php if (! empty($top_items)) : ?>
				<form method="get" action="<?php echo esc_url($action_url); ?>" class="kufs-top-filter-form" data-kufs-top-filter-form>
					<?php $this->render_ajax_context_inputs($filter_set, $frontend_behavior, $archive_context); ?>
					<?php $this->render_preserved_query_inputs(); ?>
					<?php $this->render_cross_filter_query_inputs($this->get_item_param_keys($top_items)); ?>
					<div class="kufs-top-filter-groups">
						<?php foreach ($top_items as $item) : ?>
							<?php $this->render_filter_item($item, true); ?>
						<?php endforeach; ?>
					</div>
					<div class="kufs-top-filter-actions">
						<div class="kufs-filter-bar">
							<button type="button" class="kufs-filter-toggle" data-kufs-open-filters aria-expanded="false">
								<span class="kufs-filter-toggle__icon" aria-hidden="true"></span>
								<span><?php esc_html_e('Filters', 'keyideas-universal-filter-search'); ?></span>
								<?php if ($active_count) : ?>
									<strong><?php echo esc_html((string) $active_count); ?></strong>
								<?php endif; ?>
							</button>
							<span class="kufs-product-count"><?php echo esc_html($this->get_product_count_label()); ?></span>
						</div>
						<div class="kufs-top-filter-action-buttons">
							<a href="<?php echo esc_url($action_url); ?>" class="kufs-filter-reset"><?php esc_html_e('Clear all', 'keyideas-universal-filter-search'); ?></a>
							<?php if ('show' === $apply_button_mode) : ?>
								<button type="submit" class="kufs-filter-apply"><?php esc_html_e('Apply filters', 'keyideas-universal-filter-search'); ?></button>
							<?php endif; ?>
						</div>
					</div>
					<?php $this->render_active_filter_chips($items, $action_url); ?>
				</form>
			<?php endif; ?>

			<?php if (empty($top_items)) : ?>
				<div class="kufs-filter-bar kufs-filter-bar--standalone">
					<button type="button" class="kufs-filter-toggle" data-kufs-open-filters aria-expanded="false">
						<span class="kufs-filter-toggle__icon" aria-hidden="true"></span>
						<span><?php esc_html_e('Filters', 'keyideas-universal-filter-search'); ?></span>
						<?php if ($active_count) : ?>
							<strong><?php echo esc_html((string) $active_count); ?></strong>
						<?php endif; ?>
					</button>
					<span class="kufs-product-count"><?php echo esc_html($this->get_product_count_label()); ?></span>
				</div>
				<?php $this->render_active_filter_chips($items, $action_url); ?>
			<?php endif; ?>

			<?php
?>

			<div class="kufs-filter-shell" data-kufs-filter-shell aria-hidden="true">
				<div class="kufs-filter-overlay" data-kufs-close-filters></div>
				<aside class="kufs-filter-drawer" aria-label="<?php esc_attr_e('Product filters', 'keyideas-universal-filter-search'); ?>">
					<form method="get" action="<?php echo esc_url($action_url); ?>" class="kufs-filter-form">
						<div class="kufs-filter-drawer__head">
							<div>
								<h2><?php esc_html_e('Filters', 'keyideas-universal-filter-search'); ?></h2>
								<p><?php echo esc_html($filter_set['name']); ?></p>
							</div>
							<button type="button" class="kufs-filter-close" data-kufs-close-filters aria-label="<?php esc_attr_e('Close filters', 'keyideas-universal-filter-search'); ?>">×</button>
							<?php
?>
						</div>

						<?php $this->render_ajax_context_inputs($filter_set, $frontend_behavior, $archive_context); ?>
						<?php $this->render_preserved_query_inputs(); ?>
						<?php $this->render_cross_filter_query_inputs($this->get_item_param_keys($drawer_items)); ?>

						<div class="kufs-filter-groups">
							<?php foreach ($drawer_items as $item) : ?>
								<?php $this->render_filter_item($item, false); ?>
							<?php endforeach; ?>
						</div>

						<div class="kufs-filter-actions">
							<a href="<?php echo esc_url($action_url); ?>" class="kufs-filter-reset"><?php esc_html_e('Clear all', 'keyideas-universal-filter-search'); ?></a>
							<?php if ('show' === $apply_button_mode) : ?>
								<button type="submit" class="kufs-filter-apply"><?php esc_html_e('Apply filters', 'keyideas-universal-filter-search'); ?></button>
							<?php endif; ?>
						</div>
					</form>
				</aside>
			</div>

			<?php
?>
		</div>
		<?php
        return (string) ob_get_clean();
    }

    
    
    
    
    /**
     * Return how a filter group opens and how many options it shows before "Show more".
     *
     * @param array<string,mixed> $config Decoded item config.
     * @param bool                $is_top Whether the filter sits in the top bar.
     * @param bool                $has_active Whether the shopper has a value set in this group.
     * @param array<int,mixed>    $values Option values in display order.
     * @param array<int,string>   $selected Selected values.
     * @return array{open: bool, limit: int, hidden: int, expanded: bool}
     */
    private function get_group_display($config, $is_top, $has_active, $values = array(), $selected = array())
    {
        $group = array(
            'open'     => true,
            'limit'    => 0,
            'hidden'   => 0,
            'expanded' => false,
        );
return $group;
    }
/**
     * Render one filter control.
     *
     * @param array<string,mixed> $item Filter item row.
     * @return void
     */
    private function render_filter_item($item, $is_top = false)
    {
        $source_key = (string) $item['source_key'];
        $param_key  = $this->get_param_key($source_key);
        $ui_type    = (string) $item['ui_type'];
        $selected   = $this->get_array_request_value($param_key);
        $config     = $this->decode_json(isset($item['config_json']) ? $item['config_json'] : '');
        $options    = $this->sort_options_by_config($this->get_filter_options($item), $config);
        $selection_mode = ! empty($item['selection_mode']) ? (string) $item['selection_mode'] : 'multiple';
        $icon_set   = \kufs_normalize_icon_set(! empty($config['iconSet']) ? $config['iconSet'] : '');
        $icon_overrides = ! empty($config['iconOverrides']) && is_array($config['iconOverrides']) ? $config['iconOverrides'] : array();

        if (\kufs_ui_type_forces_single_selection($ui_type) || 'sort' === $source_key) {
            $selection_mode = 'single';
        }

        if ('_price' === $source_key) {
            if ('range_nonlinear' === $ui_type) {
                $this->render_nonlinear_range_filter($item, 'kufs_price');
            } else {
                $this->render_price_filter($item);
            }
            return;
        }

        if ('range_nonlinear' === $ui_type) {
            $this->render_nonlinear_range_filter($item);
            return;
        }

        if ('stepper' === $ui_type) {
            $this->render_stepper_filter($item, $options);
            return;
        }
if (empty($options) && 'sort' !== $source_key) {
            return;
        }
$options = array_values($options);
        $group   = $this->get_group_display($config, $is_top, ! empty($selected), wp_list_pluck($options, 'value'), $selected);
        ?>
		<details class="kufs-filter-group<?php echo $is_top ? ' kufs-filter-group--top' : ''; ?>"<?php echo $group['open'] ? ' open' : ''; ?>>
			<summary><?php echo esc_html($item['label']); ?></summary>
			<div class="kufs-filter-group__body">
				<?php if ('select' === $ui_type || 'dropdown' === $ui_type || 'sort' === $source_key) : ?>
					<select name="<?php echo esc_attr($param_key); ?><?php echo 'multiple' === $selection_mode ? '[]' : ''; ?>" <?php echo 'multiple' === $selection_mode ? 'multiple size="' . esc_attr((string) min(6, max(3, count($options)))) . '"' : ''; ?>>
						<?php if ('single' === $selection_mode) : ?>
							<option value=""><?php esc_html_e('Select an option', 'keyideas-universal-filter-search'); ?></option>
						<?php endif; ?>
						<?php foreach ($options as $option) : ?>
							<option value="<?php echo esc_attr($option['value']); ?>" <?php selected(in_array((string) $option['value'], $selected, true)); ?>><?php echo esc_html($option['label']); ?></option>
						<?php endforeach; ?>
					</select>
				<?php elseif (\kufs_is_icon_ui_type($ui_type)) : ?>
					<?php $show_icon_labels = 'icon_circles' !== $ui_type; ?>
					<div class="kufs-filter-icons-scroller" data-kufs-icon-scroller<?php echo $this->get_icon_size_style_attr($config); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the helper. ?>>
						<button type="button" class="kufs-filter-icons-nav kufs-filter-icons-nav--prev" data-kufs-icon-scroll="prev" aria-label="<?php esc_attr_e('Show previous filter options', 'keyideas-universal-filter-search'); ?>"></button>
						<div class="kufs-filter-icons<?php echo $show_icon_labels ? ' kufs-filter-icons--labels' : ''; ?>" data-kufs-icon-row>
							<?php foreach ($options as $index => $option) : ?>
								<?php $icon_name = \kufs_get_filter_option_icon_name($option['value'], $option['label'], $icon_set, $index, $icon_overrides); ?>
								<label title="<?php echo esc_attr($option['label']); ?>">
									<input type="<?php echo 'single' === $selection_mode ? 'radio' : 'checkbox'; ?>" name="<?php echo esc_attr($param_key); ?><?php echo 'multiple' === $selection_mode ? '[]' : ''; ?>" value="<?php echo esc_attr($option['value']); ?>" <?php checked(in_array((string) $option['value'], $selected, true)); ?> aria-label="<?php echo esc_attr($option['label']); ?>" />
									<span class="kufs-filter-icons__circle"><?php echo wp_kses_post(\kufs_get_icon_asset_markup($icon_set, $icon_name)); ?></span>
									<?php if ($show_icon_labels) : ?><span class="kufs-filter-icons__label"><?php echo esc_html($option['label']); ?></span><?php endif; ?>
								</label>
							<?php endforeach; ?>
						</div>
						<button type="button" class="kufs-filter-icons-nav kufs-filter-icons-nav--next" data-kufs-icon-scroll="next" aria-label="<?php esc_attr_e('Show next filter options', 'keyideas-universal-filter-search'); ?>"></button>
					</div>
				<?php else : ?>
					<div class="<?php echo 'pills' === $ui_type || 'icon_pills' === $ui_type ? 'kufs-filter-pills' : 'kufs-filter-options'; ?><?php
?>"<?php
?>>
						<?php foreach ($options as $option_index => $option) : ?>
							<label<?php
?>>
								<input type="<?php echo 'single' === $selection_mode ? 'radio' : 'checkbox'; ?>" name="<?php echo esc_attr($param_key); ?><?php echo 'multiple' === $selection_mode ? '[]' : ''; ?>" value="<?php echo esc_attr($option['value']); ?>" <?php checked(in_array((string) $option['value'], $selected, true)); ?> />
								<span><?php echo esc_html($option['label']); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
					<?php
?>
				<?php endif; ?>
			</div>
		</details>
		<?php
    }
/**
     * Return the inline style that applies a filter's saved icon / color swatch size, or ''.
     *
     * @param array<string,mixed> $config Decoded item config.
     * @return string
     */
    private function get_icon_size_style_attr($config)
    {
return '';
    }

    /**
     * Return compact product count label for the archive toolbar.
     *
     * @return string
     */
    private function get_product_count_label()
    {
        $total = function_exists('wc_get_loop_prop') ? absint(wc_get_loop_prop('total')) : 0;

        if (! $total) {
            global $wp_query;
            $total = $wp_query instanceof \WP_Query ? absint($wp_query->found_posts) : 0;
        }

        return sprintf(
            /* translators: %d: Product count. */
            _n('%d product', '%d products', $total, 'keyideas-universal-filter-search'),
            $total
        );
    }

    /**
     * Return the configured floor/ceiling for the plain price filter.
     *
     * @param array<string,mixed> $item Filter item.
     * @return array{floor: int, ceiling: int}
     */
    private function get_price_filter_bounds($item)
    {
        $config  = ! empty($item['config_json']) ? json_decode((string) $item['config_json'], true) : array();
        $range   = isset($config['range']) && is_array($config['range']) ? $config['range'] : array();
        $floor   = isset($range['min']) ? absint($range['min']) : 0;
        $ceiling = isset($range['max']) ? absint($range['max']) : 10000;

        if ($ceiling <= $floor) {
            $ceiling = $floor + 10000;
        }

        return array(
            'floor'   => $floor,
            'ceiling' => $ceiling,
        );
    }

    /**
     * Return the submitted price range, but only when it differs from the filter's full
     * default range — the min/max text fields always submit a value (defaulting to the
     * floor/ceiling), so an untouched price filter must not be mistaken for an active one.
     *
     * @param array<string,mixed> $item Filter item.
     * @return array{min: int, max: int}|null
     */
    private function get_active_price_selection($item)
    {
        $bounds  = $this->get_price_filter_bounds($item);
        $floor   = $bounds['floor'];
        $ceiling = $bounds['ceiling'];

        $min = FilterRequest::get_int('kufs_price_min', $floor);
        $max = FilterRequest::get_int('kufs_price_max', $ceiling);
        $min = max($floor, min($min, $ceiling));
        $max = max($floor, min($max, $ceiling));

        if ($min > $max) {
            $min = $max;
        }

        if ($floor === $min && $ceiling === $max) {
            return null;
        }

        return array(
            'min' => $min,
            'max' => $max,
        );
    }

    /**
     * Render price min/max fields.
     *
     * @param array<string,mixed> $item Filter item.
     * @return void
     */
    private function render_price_filter($item)
    {
        $bounds  = $this->get_price_filter_bounds($item);
        $floor   = $bounds['floor'];
        $ceiling = $bounds['ceiling'];

        $selected_min = FilterRequest::get_int('kufs_price_min', $floor);
        $selected_max = FilterRequest::get_int('kufs_price_max', $ceiling);
        $selected_min = max($floor, min($selected_min, $ceiling));
        $selected_max = max($floor, min($selected_max, $ceiling));

        if ($selected_min > $selected_max) {
            $selected_min = $selected_max;
        }

        $span          = max(1, $ceiling - $floor);
        $range_start   = (($selected_min - $floor) / $span) * 100;
        $range_end     = (($selected_max - $floor) / $span) * 100;
        $group         = $this->get_group_display($this->decode_json(isset($item['config_json']) ? $item['config_json'] : ''), false, $selected_min > $floor || $selected_max < $ceiling);
        ?>
		<details class="kufs-filter-group"<?php echo $group['open'] ? ' open' : ''; ?>>
			<summary><?php echo esc_html($item['label']); ?></summary>
			<div class="kufs-range-slider" data-kufs-price-range>
				<div class="kufs-range-slider__track" style="--kufs-range-start: <?php echo esc_attr((string) $range_start); ?>%; --kufs-range-end: <?php echo esc_attr((string) $range_end); ?>%;">
					<span></span>
					<input type="range" min="<?php echo esc_attr((string) $floor); ?>" max="<?php echo esc_attr((string) $ceiling); ?>" value="<?php echo esc_attr((string) $selected_min); ?>" data-kufs-price-range-input="min" aria-label="<?php esc_attr_e('Minimum price', 'keyideas-universal-filter-search'); ?>" />
					<input type="range" min="<?php echo esc_attr((string) $floor); ?>" max="<?php echo esc_attr((string) $ceiling); ?>" value="<?php echo esc_attr((string) $selected_max); ?>" data-kufs-price-range-input="max" aria-label="<?php esc_attr_e('Maximum price', 'keyideas-universal-filter-search'); ?>" />
				</div>
				<div class="kufs-range-slider__fields">
					<label>
						<span class="screen-reader-text"><?php esc_html_e('Minimum price', 'keyideas-universal-filter-search'); ?></span>
						<input type="text" inputmode="numeric" pattern="[0-9,.$ ]*" name="kufs_price_min" value="<?php echo esc_attr('$' . number_format_i18n($selected_min)); ?>" data-kufs-price-number="min" data-kufs-price-raw="<?php echo esc_attr((string) $selected_min); ?>" />
					</label>
					<label>
						<span class="screen-reader-text"><?php esc_html_e('Maximum price', 'keyideas-universal-filter-search'); ?></span>
						<input type="text" inputmode="numeric" pattern="[0-9,.$ ]*" name="kufs_price_max" value="<?php echo esc_attr('$' . number_format_i18n($selected_max)); ?>" data-kufs-price-number="max" data-kufs-price-raw="<?php echo esc_attr((string) $selected_max); ?>" />
					</label>
				</div>
			</div>
		</details>
		<?php
    }

    /**
     * Convert a value into its slider position percent under a power curve.
     *
     * Exponent > 1 compresses low values into the low end of the track and expands high
     * values into a fast jump near the ceiling.
     *
     * @param float $value Value within the floor/ceiling range.
     * @param float $floor Range floor.
     * @param float $ceiling Range ceiling.
     * @param float $exponent Curve exponent.
     * @return float Position percent (0-100).
     */
    private function nonlinear_value_to_percent($value, $floor, $ceiling, $exponent)
    {
        $span = max(1, $ceiling - $floor);
        $t    = max(0, min(1, ($value - $floor) / $span));

        return pow($t, 1 / $exponent) * 100;
    }

    /**
     * Render a non-linear (power-curve) numeric range slider for any numeric meta filter.
     *
     * @param array<string,mixed> $item Filter item.
     * @param string|null         $param_key Request param key override; derived from the source key when omitted.
     * @return void
     */
    private function render_nonlinear_range_filter($item, $param_key = null)
    {
        $source_key = (string) $item['source_key'];
        $param_key  = null !== $param_key ? $param_key : $this->get_param_key($source_key);
        $min_param  = $param_key . '_min';
        $max_param  = $param_key . '_max';

        $config  = ! empty($item['config_json']) ? json_decode((string) $item['config_json'], true) : array();
        $range   = isset($config['range']) && is_array($config['range']) ? $config['range'] : array();
        $floor   = isset($range['min']) ? absint($range['min']) : 0;
        $ceiling = isset($range['max']) ? absint($range['max']) : 10000;

        if ($ceiling <= $floor) {
            $ceiling = $floor + 10000;
        }

        $exponent = isset($config['curveStrength']) ? (float) $config['curveStrength'] : 2.0;
        $exponent = max(1.0, min(5.0, $exponent));

        $selected_min = FilterRequest::get_int($min_param, $floor);
        $selected_max = FilterRequest::get_int($max_param, $ceiling);
        $selected_min = max($floor, min($selected_min, $ceiling));
        $selected_max = max($floor, min($selected_max, $ceiling));

        if ($selected_min > $selected_max) {
            $selected_min = $selected_max;
        }

        $range_start = $this->nonlinear_value_to_percent($selected_min, $floor, $ceiling, $exponent);
        $range_end   = $this->nonlinear_value_to_percent($selected_max, $floor, $ceiling, $exponent);
        $group       = $this->get_group_display(is_array($config) ? $config : array(), false, $selected_min > $floor || $selected_max < $ceiling);
        ?>
		<details class="kufs-filter-group"<?php echo $group['open'] ? ' open' : ''; ?>>
			<summary><?php echo esc_html($item['label']); ?></summary>
			<div class="kufs-range-slider" data-kufs-nonlinear-range data-kufs-nonlinear-range-curve="<?php echo esc_attr((string) $exponent); ?>" data-kufs-nonlinear-range-floor="<?php echo esc_attr((string) $floor); ?>" data-kufs-nonlinear-range-ceiling="<?php echo esc_attr((string) $ceiling); ?>">
				<div class="kufs-range-slider__track" style="--kufs-range-start: <?php echo esc_attr((string) $range_start); ?>%; --kufs-range-end: <?php echo esc_attr((string) $range_end); ?>%;">
					<span></span>
					<input type="range" min="0" max="100" step="any" value="<?php echo esc_attr((string) $range_start); ?>" data-kufs-nonlinear-range-input="min" aria-label="<?php esc_attr_e('Minimum value', 'keyideas-universal-filter-search'); ?>" />
					<input type="range" min="0" max="100" step="any" value="<?php echo esc_attr((string) $range_end); ?>" data-kufs-nonlinear-range-input="max" aria-label="<?php esc_attr_e('Maximum value', 'keyideas-universal-filter-search'); ?>" />
				</div>
				<div class="kufs-range-slider__fields">
					<label>
						<span class="screen-reader-text"><?php esc_html_e('Minimum value', 'keyideas-universal-filter-search'); ?></span>
						<input type="text" inputmode="numeric" pattern="[0-9,.\- ]*" name="<?php echo esc_attr($min_param); ?>" value="<?php echo esc_attr(number_format_i18n($selected_min)); ?>" data-kufs-nonlinear-range-number="min" data-kufs-nonlinear-range-raw="<?php echo esc_attr((string) $selected_min); ?>" />
					</label>
					<label>
						<span class="screen-reader-text"><?php esc_html_e('Maximum value', 'keyideas-universal-filter-search'); ?></span>
						<input type="text" inputmode="numeric" pattern="[0-9,.\- ]*" name="<?php echo esc_attr($max_param); ?>" value="<?php echo esc_attr(number_format_i18n($selected_max)); ?>" data-kufs-nonlinear-range-number="max" data-kufs-nonlinear-range-raw="<?php echo esc_attr((string) $selected_max); ?>" />
					</label>
				</div>
			</div>
		</details>
		<?php
    }
/**
     * Render a dual-handle stepper control over discrete, ordered options.
     *
     * @param array<string,mixed>             $item Filter item.
     * @param array<int,array<string,string>> $options Ordered option list (already sorted by term order).
     * @return void
     */
    private function render_stepper_filter($item, $options)
    {
        if (count($options) < 2) {
            return;
        }

        $param_key = $this->get_param_key((string) $item['source_key']);
        $min_param = $param_key . '_min';
        $max_param = $param_key . '_max';
        $max_index = count($options);

        $selected_min = FilterRequest::get_int($min_param, 0);
        $selected_max = FilterRequest::get_int($max_param, $max_index);
        $selected_min = max(0, min($selected_min, $max_index));
        $selected_max = max(0, min($selected_max, $max_index));

        if ($selected_min > $selected_max) {
            $selected_min = $selected_max;
        }

        $group = $this->get_group_display($this->decode_json(isset($item['config_json']) ? $item['config_json'] : ''), false, $selected_min > 0 || $selected_max < $max_index);
        ?>
		<details class="kufs-filter-group"<?php echo $group['open'] ? ' open' : ''; ?>>
			<summary><?php echo esc_html($item['label']); ?></summary>
			<div class="kufs-stepper-range" data-kufs-stepper-range>
				<div class="kufs-stepper-range__track">
					<?php for ($segment_index = 0; $segment_index < $max_index; $segment_index++) : ?>
						<span class="kufs-stepper-range__segment<?php echo ($segment_index >= $selected_min && $segment_index < $selected_max) ? ' is-active' : ''; ?>" data-kufs-stepper-segment-index="<?php echo esc_attr((string) $segment_index); ?>"></span>
					<?php endfor; ?>
					<input type="range" min="0" max="<?php echo esc_attr((string) $max_index); ?>" step="1" name="<?php echo esc_attr($min_param); ?>" value="<?php echo esc_attr((string) $selected_min); ?>" data-kufs-stepper-range-input="min" aria-label="<?php esc_attr_e('Minimum step', 'keyideas-universal-filter-search'); ?>" />
					<input type="range" min="0" max="<?php echo esc_attr((string) $max_index); ?>" step="1" name="<?php echo esc_attr($max_param); ?>" value="<?php echo esc_attr((string) $selected_max); ?>" data-kufs-stepper-range-input="max" aria-label="<?php esc_attr_e('Maximum step', 'keyideas-universal-filter-search'); ?>" />
				</div>
				<div class="kufs-stepper-range__labels">
					<?php foreach ($options as $index => $option) : ?>
						<span class="kufs-stepper-range__label<?php echo ($index >= $selected_min && $index < $selected_max) ? ' is-active' : ''; ?>" data-kufs-stepper-label-index="<?php echo esc_attr((string) $index); ?>"><?php echo esc_html($option['label']); ?></span>
					<?php endforeach; ?>
				</div>
			</div>
		</details>
		<?php
    }

    /**
     * Return options for a filter item.
     *
     * @param array<string,mixed> $item Filter item.
     * @return array<int,array<string,string>>
     */
    private function get_filter_options($item)
    {
        $source_key = (string) $item['source_key'];
if ('sort' === $source_key) {
            return $this->apply_configured_option_overrides(array(
                array( 'value' => 'menu_order', 'label' => __('Default sorting', 'keyideas-universal-filter-search') ),
                array( 'value' => 'newest', 'label' => __('Newest', 'keyideas-universal-filter-search') ),
                array( 'value' => 'price_asc', 'label' => __('Price: low to high', 'keyideas-universal-filter-search') ),
                array( 'value' => 'price_desc', 'label' => __('Price: high to low', 'keyideas-universal-filter-search') ),
                array( 'value' => 'rating', 'label' => __('Highest rated', 'keyideas-universal-filter-search') ),
            ), $item);
        }

        if ('_stock_status' === $source_key) {
            return $this->apply_configured_option_overrides(array(
                array( 'value' => 'instock', 'label' => __('In stock', 'keyideas-universal-filter-search') ),
                array( 'value' => 'onbackorder', 'label' => __('On backorder', 'keyideas-universal-filter-search') ),
                array( 'value' => 'outofstock', 'label' => __('Out of stock', 'keyideas-universal-filter-search') ),
            ), $item);
        }

        if ('_wc_average_rating' === $source_key) {
            return $this->apply_configured_option_overrides(array(
                array( 'value' => '5', 'label' => __('5 stars', 'keyideas-universal-filter-search') ),
                array( 'value' => '4', 'label' => __('4 stars and up', 'keyideas-universal-filter-search') ),
                array( 'value' => '3', 'label' => __('3 stars and up', 'keyideas-universal-filter-search') ),
            ), $item);
        }

        if (! taxonomy_exists($source_key)) {
            return $this->get_configured_term_options($item);
        }

        $terms = get_terms(
            array(
                'taxonomy'   => $source_key,
                'hide_empty' => true,
                'orderby'    => 'name',
                'order'      => 'ASC',
            )
        );

        if (is_wp_error($terms)) {
            return array();
        }

        return $this->apply_configured_option_overrides(array_map(
            static function ($term) {
                return array(
                    'value' => $term->slug,
                    'label' => $term->name,
                );
            },
            $terms
        ), $item);
    }

    /**
     * Return options stored in item config JSON.
     *
     * @param array<string,mixed> $item Filter item.
     * @return array<int,array<string,string>>
     */
    private function get_configured_term_options($item)
    {
        $config = ! empty($item['config_json']) ? json_decode((string) $item['config_json'], true) : array();
        $term_options = isset($config['termOptions']) && is_array($config['termOptions']) ? $config['termOptions'] : array();

        if (! empty($term_options)) {
            return array_values(
                array_filter(
                    array_map(
                        static function ($option) {
                            if (! is_array($option) || empty($option['label'])) {
                                return null;
                            }

                            $label = sanitize_text_field((string) $option['label']);
                            $value = ! empty($option['value']) ? sanitize_title((string) $option['value']) : sanitize_title($label);

                            return array(
                                'value' => $value,
                                'label' => $label,
                            );
                        },
                        $term_options
                    )
                )
            );
        }

        $terms  = isset($config['termValues']) && is_array($config['termValues']) ? $config['termValues'] : array();

        return array_map(
            static function ($term) {
                $value = sanitize_title((string) $term);
                return array(
                    'value' => $value,
                    'label' => (string) $term,
                );
            },
            $terms
        );
    }

    /**
     * Apply saved option label/value overrides to source-backed options.
     *
     * @param array<int,array<string,string>> $options Source options.
     * @param array<string,mixed>             $item Filter item.
     * @return array<int,array<string,string>>
     */
    private function apply_configured_option_overrides($options, $item)
    {
        $config       = ! empty($item['config_json']) ? json_decode((string) $item['config_json'], true) : array();
        $term_options = isset($config['termOptions']) && is_array($config['termOptions']) ? $config['termOptions'] : array();
        $overrides    = array();

        if (empty($term_options)) {
            return $options;
        }

        foreach ($term_options as $option) {
            if (! is_array($option) || empty($option['label'])) {
                continue;
            }

            $source_value = ! empty($option['source_value']) ? sanitize_title((string) $option['source_value']) : (! empty($option['value']) ? sanitize_title((string) $option['value']) : sanitize_title((string) $option['label']));
            $value        = ! empty($option['value']) ? sanitize_title((string) $option['value']) : sanitize_title((string) $option['label']);
            $label        = sanitize_text_field((string) $option['label']);

            if ('' === $source_value || '' === $value || '' === $label) {
                continue;
            }

            $overrides[ $source_value ] = array(
                'value' => $value,
                'label' => $label,
            );
        }

        foreach ($options as $index => $option) {
            $source_value = isset($option['value']) ? sanitize_title((string) $option['value']) : '';

            if (isset($overrides[ $source_value ])) {
                $options[ $index ] = $overrides[ $source_value ];
            }
        }

        return $options;
    }

    /**
     * Map a submitted option value back to the real source value.
     *
     * @param string              $selected_value Submitted value.
     * @param array<string,mixed> $item Filter item.
     * @return string
     */
    private function map_selected_value_to_source($selected_value, $item)
    {
        $mapped = $this->map_selected_values_to_source(array( $selected_value ), $item);

        return isset($mapped[0]) ? $mapped[0] : $selected_value;
    }

    
    /**
     * Map submitted option values to the meta values to match, as stored (not slugs).
     *
     * Older saves stored the source value as a slug ("11-05" for "11.05"); the option label then
     * still holds the real value, so both are matched.
     *
     * @param array<int,string>   $selected_values Submitted values.
     * @param array<int,mixed>    $term_options Saved option rows.
     * @return array<int,string>
     */
    private function map_selected_values_to_meta_values($selected_values, $term_options)
    {
        $map = array();

        foreach ($term_options as $option) {
            if (! is_array($option) || ! isset($option['label']) || '' === trim((string) $option['label'])) {
                continue;
            }

            $label  = trim(sanitize_text_field((string) $option['label']));
            $value  = isset($option['value']) && '' !== trim((string) $option['value']) ? sanitize_title((string) $option['value']) : sanitize_title($label);
            $source = isset($option['source_value']) && '' !== trim((string) $option['source_value']) ? trim(sanitize_text_field((string) $option['source_value'])) : $label;

            if ('' === $value) {
                continue;
            }

            $targets = array( $source );

            if ($source === sanitize_title($source) && sanitize_title($label) === $source && $label !== $source) {
                $targets[] = $label;
            }

            $map[ $value ] = isset($map[ $value ]) ? array_merge($map[ $value ], $targets) : $targets;
        }

        $values = array();

        foreach ($selected_values as $selected_value) {
            $raw = trim(sanitize_text_field((string) $selected_value));
            $key = sanitize_title($raw);

            if (isset($map[ $key ])) {
                $values = array_merge($values, $map[ $key ]);
            } elseif (isset($map[ $raw ])) {
                $values = array_merge($values, $map[ $raw ]);
            } elseif ('' !== $raw) {
                $values[] = $raw;
            }
        }

        return array_values(array_unique(array_filter($values, 'strlen')));
    }

    /**
     * Return published products that have one of the meta values themselves.
     *
     * @param string            $meta_key Meta key.
     * @param array<int,string> $meta_values Meta values.
     * @return array<int,int>
     */
    private function get_meta_product_ids($meta_key, $meta_values)
    {
        global $wpdb;

        $placeholders = implode(', ', array_fill(0, count($meta_values), '%s'));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $ids = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID WHERE p.post_type = 'product' AND pm.meta_key = %s AND pm.meta_value IN ({$placeholders})", array_merge(array( $meta_key ), $meta_values)));

        return array_map('absint', (array) $ids);
    }

    /**
     * Return parent products of published variations that have one of the meta values.
     *
     * @param string            $meta_key Meta key.
     * @param array<int,string> $meta_values Meta values.
     * @return array<int,int>
     */
    private function get_meta_variation_parent_ids($meta_key, $meta_values)
    {
        global $wpdb;

        $placeholders = implode(', ', array_fill(0, count($meta_values), '%s'));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $ids = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT v.post_parent FROM {$wpdb->posts} v INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = v.ID WHERE v.post_type = 'product_variation' AND v.post_status = 'publish' AND v.post_parent > 0 AND pm.meta_key = %s AND pm.meta_value IN ({$placeholders})", array_merge(array( $meta_key ), $meta_values)));

        return array_values(array_filter(array_map('absint', (array) $ids)));
    }
    

    /**
     * Map submitted option values back to real source values.
     *
     * @param array<int,string>   $selected_values Submitted values.
     * @param array<string,mixed> $item Filter item.
     * @return array<int,string>
     */
    private function map_selected_values_to_source($selected_values, $item)
    {
        $config       = ! empty($item['config_json']) ? json_decode((string) $item['config_json'], true) : array();
        $term_options = isset($config['termOptions']) && is_array($config['termOptions']) ? $config['termOptions'] : array();
        $map          = array();

        
        if (isset($item['source_type']) && 'meta' === $item['source_type']) {
            return $this->map_selected_values_to_meta_values($selected_values, $term_options);
        }
        

        foreach ($term_options as $option) {
            if (! is_array($option) || empty($option['label'])) {
                continue;
            }

            $value        = ! empty($option['value']) ? sanitize_title((string) $option['value']) : sanitize_title((string) $option['label']);
            $source_value = ! empty($option['source_value']) ? sanitize_title((string) $option['source_value']) : $value;

            if ('' !== $value && '' !== $source_value) {
                $map[ $value ] = $source_value;
            }
        }

        return array_values(
            array_map(
                static function ($selected_value) use ($map) {
                    $key = sanitize_title((string) $selected_value);
                    return isset($map[ $key ]) ? $map[ $key ] : $key;
                },
                $selected_values
            )
        );
    }

    /**
     * Sort rendered options by saved config order.
     *
     * @param array<int,array<string,string>> $options Filter options.
     * @param array<string,mixed>             $config Item config.
     * @return array<int,array<string,string>>
     */
    private function sort_options_by_config($options, $config)
    {
        if (empty($options) || empty($config['termOrder']) || ! is_array($config['termOrder'])) {
            return $options;
        }

        $rank = array();
        foreach ($config['termOrder'] as $index => $term) {
            $rank[ \kufs_get_icon_override_key((string) $term, (string) $term) ] = $index;
        }

        usort(
            $options,
            static function ($a, $b) use ($rank) {
                $a_value = isset($a['value']) ? (string) $a['value'] : '';
                $a_label = isset($a['label']) ? (string) $a['label'] : '';
                $b_value = isset($b['value']) ? (string) $b['value'] : '';
                $b_label = isset($b['label']) ? (string) $b['label'] : '';
                $a_key   = \kufs_get_icon_override_key($a_label, $a_value);
                $b_key   = \kufs_get_icon_override_key($b_label, $b_value);
                $a_pos   = isset($rank[ $a_key ]) ? $rank[ $a_key ] : PHP_INT_MAX;
                $b_pos   = isset($rank[ $b_key ]) ? $rank[ $b_key ] : PHP_INT_MAX;

                if ($a_pos === $b_pos) {
                    return strcasecmp($a_label, $b_label);
                }

                return $a_pos <=> $b_pos;
            }
        );

        return array_values($options);
    }

    /**
     * Return query parameter keys used by a set of items.
     *
     * @param array<int,array<string,mixed>> $items Filter items.
     * @return array<int,string>
     */
    private function get_item_param_keys($items)
    {
        $keys = array();

        foreach ($items as $item) {
            $source_key = isset($item['source_key']) ? (string) $item['source_key'] : '';

            if ('_price' === $source_key) {
                $keys[] = 'kufs_price_min';
                $keys[] = 'kufs_price_max';
                continue;
            }

            $ui_type = isset($item['ui_type']) ? (string) $item['ui_type'] : '';

            if ('' !== $source_key && 'stepper' === $ui_type) {
                $param_key = $this->get_param_key($source_key);
                $keys[]    = $param_key . '_min';
                $keys[]    = $param_key . '_max';
                continue;
            }

            if ('' !== $source_key) {
                $keys[] = $this->get_param_key($source_key);
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * Apply price query pieces.
     *
     * @param array<int|string,mixed> $meta_query Meta query.
     * @param array<string,mixed>     $item Filter item.
     * @return void
     */
    private function apply_price_filter(&$meta_query, $item)
    {
        $selection = $this->get_active_price_selection($item);

        if (! $selection) {
            return;
        }

        $meta_query[] = array(
            'key'     => '_price',
            'type'    => 'NUMERIC',
            'value'   => array( $selection['min'], $selection['max'] ),
            'compare' => 'BETWEEN',
        );
    }

    /**
     * Apply a non-linear range filter's query pieces for a numeric meta field.
     *
     * @param array<int|string,mixed> $meta_query Meta query.
     * @param array<string,mixed>     $item Filter item.
     * @param string                  $param_key Request param key for this filter.
     * @return void
     */
    private function apply_nonlinear_range_filter(&$meta_query, $item, $param_key)
    {
        $min = FilterRequest::get_int($param_key . '_min', 0);
        $max = FilterRequest::get_int($param_key . '_max', 0);

        if (! $min && ! $max) {
            return;
        }

        $clause = array(
            'key'  => sanitize_key((string) $item['source_key']),
            'type' => 'NUMERIC',
        );

        if ($min && $max) {
            $clause['value']   = array( $min, $max );
            $clause['compare'] = 'BETWEEN';
        } elseif ($min) {
            $clause['value']   = $min;
            $clause['compare'] = '>=';
        } else {
            $clause['value']   = $max;
            $clause['compare'] = '<=';
        }

        $meta_query[] = $clause;
    }

    /**
     * Return query var overrides for a sort request value.
     *
     * @param string $sort Sort key.
     * @return array<string,string>
     */
    private function get_sort_overrides($sort)
    {
        switch ($sort) {
            // Each sort ends with a fixed tie-breaker, so equal values keep one order on AJAX and page load.
            case 'newest':
                return array(
                    'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ),
                    'order'   => 'DESC',
                );
            case 'price_asc':
                return array(
                    'meta_key' => '_price', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    'orderby'  => array( 'meta_value_num' => 'ASC', 'title' => 'ASC' ),
                    'order'    => 'ASC',
                );
            case 'price_desc':
                return array(
                    'meta_key' => '_price', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    'orderby'  => array( 'meta_value_num' => 'DESC', 'title' => 'ASC' ),
                    'order'    => 'DESC',
                );
            case 'rating':
                return array(
                    'meta_key' => '_wc_average_rating', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    'orderby'  => array( 'meta_value_num' => 'DESC', 'title' => 'ASC' ),
                    'order'    => 'DESC',
                );
        }

        return array();
    }

    /**
     * Preserve non-filter query parameters.
     *
     * @return void
     */
    private function render_preserved_query_inputs()
    {
        foreach ($this->get_query_values($this->get_preserved_param_keys()) as $key => $value) {
            if (is_array($value)) {
                continue;
            }
            ?>
			<input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>" />
			<?php
        }
    }

    /**
     * Preserve active filter parameters that are not rendered in the current form.
     *
     * @param array<int,string> $current_param_keys Parameter keys rendered in current form.
     * @return void
     */
    private function render_cross_filter_query_inputs($current_param_keys)
    {
        foreach ($this->get_query_values(array_diff($this->get_filter_param_keys(), $current_param_keys)) as $key => $value) {
            foreach ((array) $value as $single_value) {
                ?>
				<input type="hidden" name="<?php echo esc_attr($key); ?><?php echo is_array($value) ? '[]' : ''; ?>" value="<?php echo esc_attr($single_value); ?>" />
				<?php
            }
        }
    }

    /**
     * Return the active filter set for the current WooCommerce archive.
     *
     * @return array<string,mixed>|null
     */
    private function get_active_filter_set($query = null)
    {
        if (null !== $this->active_filter_set) {
            return $this->active_filter_set;
        }

        $this->active_filter_set = false;

        if (! function_exists('is_shop') || (! $query && ! $this->is_product_archive())) {
            return null;
        }

        $sets = $this->get_active_filter_sets();
        if (empty($sets)) {
            return null;
        }

        $current_category_ids = $this->get_current_product_category_scope($query);
        $all_category_ids     = $this->get_all_product_category_ids();

        if (empty($current_category_ids)) {
            $shop_set                = ShopAssignment::resolve_shop_set($sets, $all_category_ids);
            $this->active_filter_set = $shop_set ? $shop_set : false;

            return $shop_set;
        }

        foreach ($sets as $set) {
            $assigned_ids = $this->get_filter_set_assigned_category_ids($set, $all_category_ids);

            if (array_intersect($assigned_ids, $current_category_ids)) {
                $this->active_filter_set = $set;
                return $this->active_filter_set;
            }
        }

        return null;
    }

    /**
     * Return filter set by ID.
     *
     * @param int $filter_set_id Filter set ID.
     * @return array<string,mixed>|null
     */
    private function get_filter_set_by_id($filter_set_id)
    {
        global $wpdb;

        $tables            = Installer::get_table_names();
        $filter_sets_table = esc_sql($tables['filter_sets']);
        $row               = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT * FROM {$filter_sets_table} WHERE id = %d AND status = 'active'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $filter_set_id
            ),
            ARRAY_A
        );

        return $row ? $row : null;
    }

    /**
     * Return active product filter sets.
     *
     * @return array<int,array<string,mixed>>
     */
    private function get_active_filter_sets()
    {
        global $wpdb;

        $tables            = Installer::get_table_names();
        $filter_sets_table = esc_sql($tables['filter_sets']);

        return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            "SELECT * FROM {$filter_sets_table} WHERE status = 'active' AND post_type = 'product' ORDER BY updated_at DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );
    }

    /**
     * Return category IDs controlled by a filter set.
     *
     * @param array<string,mixed> $set Filter set row.
     * @param array<int>         $all_category_ids All product category IDs.
     * @return array<int>
     */
    private function get_filter_set_assigned_category_ids($set, $all_category_ids)
    {
        return ShopAssignment::get_category_ids($set, $all_category_ids);
    }

    /**
     * Return every product category ID.
     *
     * @return array<int>
     */
    private function get_all_product_category_ids()
    {
        if (! taxonomy_exists('product_cat')) {
            return array();
        }

        $terms = get_terms(
            array(
                'taxonomy'   => 'product_cat',
                'hide_empty' => false,
                'fields'     => 'ids',
            )
        );

        if (is_wp_error($terms) || ! is_array($terms)) {
            return array();
        }

        return array_values(array_unique(array_map('absint', $terms)));
    }

    /**
     * Return active filter items.
     *
     * @param int $filter_set_id Filter set ID.
     * @return array<int,array<string,mixed>>
     */
    private function get_filter_items($filter_set_id)
    {
        if (null !== $this->active_items && $this->active_filter_set && (int) $this->active_filter_set['id'] === $filter_set_id) {
            return $this->active_items;
        }

        global $wpdb;

        $tables             = Installer::get_table_names();
        $filter_items_table = esc_sql($tables['filter_items']);
        $items              = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT * FROM {$filter_items_table} WHERE filter_set_id = %d AND status = 'active' ORDER BY order_no ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $filter_set_id
            ),
            ARRAY_A
        );

        if ($this->active_filter_set && (int) $this->active_filter_set['id'] === $filter_set_id) {
            $this->active_items = $items;
        }

        return $items;
    }
/**
     * Return current product category term and ancestors.
     *
     * @return array<int,int>
     */
    private function get_current_product_category_scope($query = null)
    {
        if ($query && ! $query->is_tax('product_cat')) {
            return array();
        }

        if (! $query && ! is_tax('product_cat')) {
            return array();
        }

        $term = $query && method_exists($query, 'get_queried_object') ? $query->get_queried_object() : get_queried_object();

        if ((! $term || empty($term->term_id)) && $query) {
            $slug = $query->get('product_cat');
            $term = $slug ? get_term_by('slug', $slug, 'product_cat') : null;
        }

        if (! $term || empty($term->term_id)) {
            return array();
        }

        $ids       = array( absint($term->term_id) );
        $ancestors = get_ancestors(absint($term->term_id), 'product_cat', 'taxonomy');

        return array_values(array_unique(array_merge($ids, array_map('absint', $ancestors))));
    }

    /**
     * Determine if current view can render filters.
     *
     * @return bool
     */
    private function is_product_archive()
    {
        return is_shop() || is_post_type_archive('product') || is_product_taxonomy();
    }

    /**
     * Determine if query is a product archive query.
     *
     * @param \WP_Query $query Query instance.
     * @return bool
     */
    private function is_product_archive_query($query)
    {
        if ($query->is_post_type_archive('product') || $query->is_tax('product_cat') || $query->is_tax('product_tag')) {
            return true;
        }

        $taxonomies = get_object_taxonomies('product');

        foreach ($taxonomies as $taxonomy) {
            if ($query->is_tax($taxonomy)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return current archive URL without filter params.
     *
     * @return string
     */
    private function get_current_archive_url()
    {
        $queried = get_queried_object();

        if ($queried && ! empty($queried->term_id) && ! empty($queried->taxonomy)) {
            $link = get_term_link($queried);
            return is_wp_error($link) ? home_url('/') : $link;
        }

        if (function_exists('wc_get_page_permalink') && is_shop()) {
            return wc_get_page_permalink('shop');
        }

        return get_post_type_archive_link('product') ? get_post_type_archive_link('product') : home_url('/');
    }

    /**
     * Return current archive URL with active filter query args for pagination links.
     *
     * @return string
     */
    private function get_current_pagination_url()
    {
        $query_args = array_map(array( $this, 'sanitize_query_arg_value' ), $this->get_query_values(array_merge($this->get_preserved_param_keys(), $this->get_filter_param_keys())));

        return $query_args ? add_query_arg($query_args, $this->get_current_archive_url()) : $this->get_current_archive_url();
    }

    /**
     * Return requested product page number.
     *
     * @return int
     */
    private function get_current_page_number()
    {
        if (isset($_GET['product-page'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return max(1, absint(wp_unslash($_GET['product-page']))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }

        if (isset($_GET['paged'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return max(1, absint(wp_unslash($_GET['paged']))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }

        return max(1, absint(get_query_var('paged')));
    }

    /**
     * Return the current taxonomy archive's taxonomy/term, if any, for the AJAX handler to re-scope its query by.
     *
     * @return array{taxonomy: string, term_id: int}|null
     */
    private function get_current_archive_taxonomy_context()
    {
        $queried = get_queried_object();

        if (! $queried || empty($queried->term_id) || empty($queried->taxonomy)) {
            return null;
        }

        return array(
            'taxonomy' => $queried->taxonomy,
            'term_id'  => (int) $queried->term_id,
        );
    }

    /**
     * Return frontend behaviour for filter sets.
     *
     * @param array<string,mixed> $filter_set Filter set row.
     * @return string
     */
    private function get_filter_set_frontend_behavior($filter_set)
    {

        // AJAX fragments render via wc_get_template_part(), which doesn't match block-theme shop pages.
        return wp_is_block_theme() ? 'page_load' : 'ajax';
    }

    /**
     * Return Apply button mode from a filter set's saved settings.
     *
     * @param array<string,mixed> $filter_set Filter set row.
     * @return string
     */
    private function get_filter_set_apply_button_mode($filter_set)
    {

        $settings = $this->decode_json(isset($filter_set['settings_json']) ? $filter_set['settings_json'] : '');

        return ! empty($settings['applyButtonMode']) && 'instant' === $settings['applyButtonMode'] ? 'instant' : 'show';
    }

    /**
     * Return whether plugin-owned pagination is enabled for a filter set.
     *
     * @param array<string,mixed> $filter_set Filter set row.
     * @return bool
     */
    private function is_filter_set_plugin_pagination_enabled($filter_set)
    {
        return in_array($this->get_filter_set_pagination_mode($filter_set), array( 'plugin', 'infinite' ), true);
    }

    /**
     * Return plugin pagination mode from a filter set.
     *
     * @param array<string,mixed> $filter_set Filter set row.
     * @return string
     */
    private function get_filter_set_pagination_mode($filter_set)
    {
        $settings = $this->decode_json(isset($filter_set['settings_json']) ? $filter_set['settings_json'] : '');
        $mode     = ! empty($settings['paginationMode']) ? sanitize_key($settings['paginationMode']) : 'off';

        if ('infinite' === $mode && 'ajax' !== $this->get_filter_set_frontend_behavior($filter_set)) {
            return 'off';
        }

        return in_array($mode, array( 'plugin', 'infinite' ), true) ? $mode : 'off';
    }

    /**
     * Return plugin pagination page size.
     *
     * @param array<string,mixed> $filter_set Filter set row.
     * @return int
     */
    private function get_filter_set_pagination_per_page($filter_set)
    {
        $settings = $this->decode_json(isset($filter_set['settings_json']) ? $filter_set['settings_json'] : '');
        $per_page = ! empty($settings['paginationPerPage']) ? absint($settings['paginationPerPage']) : 12;

        return max(1, min(96, $per_page));
    }

    /**
     * Render hidden fields the AJAX handler needs to identify the filter set and archive context.
     *
     * @param array<string,mixed>            $filter_set Filter set row.
     * @param string                         $frontend_behavior Resolved frontend behaviour.
     * @param array{taxonomy: string, term_id: int}|null $archive_context Current taxonomy archive context, if any.
     * @return void
     */
    private function render_ajax_context_inputs($filter_set, $frontend_behavior, $archive_context)
    {
        if ('ajax' !== $frontend_behavior) {
            return;
        }
        ?>
		<input type="hidden" name="kufs_filter_set_id" value="<?php echo esc_attr((string) $filter_set['id']); ?>" />
		<?php if ($archive_context) : ?>
			<input type="hidden" name="kufs_archive_taxonomy" value="<?php echo esc_attr($archive_context['taxonomy']); ?>" />
			<input type="hidden" name="kufs_archive_term_id" value="<?php echo esc_attr((string) $archive_context['term_id']); ?>" />
		<?php endif; ?>
		<?php
    }

    /**
     * Render a removable chip for every currently active filter value.
     *
     * @param array<int,array<string,mixed>> $items Filter items.
     * @param string                         $action_url Base archive URL (no query string).
     * @return void
     */
    private function render_active_filter_chips($items, $action_url)
    {
        $chips_html = $this->get_active_filter_chip_links_html($items, $action_url);

        // Always render the container (hidden when empty) so AJAX filtering can fill it in place.
        ?>
		<div class="kufs-active-filters" data-kufs-active-filters<?php echo '' === $chips_html ? ' hidden' : ''; ?>>
			<?php echo wp_kses($chips_html, kufs_get_allowed_html()); ?>
		</div>
		<?php
    }

    /**
     * Return the chip links markup for currently active filter values, or '' when none are active.
     *
     * @param array<int,array<string,mixed>> $items Filter items.
     * @param string                         $action_url Base archive URL (no query string).
     * @return string
     */
    private function get_active_filter_chip_links_html($items, $action_url)
    {
        $chips = $this->get_active_filter_chips($items, $action_url);

        if (empty($chips)) {
            return '';
        }

        ob_start();
        ?>
			<?php foreach ($chips as $chip) : ?>
				<a
					href="<?php echo esc_url($chip['url']); ?>"
					class="kufs-chip"
					<?php if (! empty($chip['js_keys'])) : ?>
						data-kufs-chip-remove
						data-kufs-chip-params="<?php echo esc_attr(implode(',', $chip['js_keys'])); ?>"
						data-kufs-chip-value="<?php echo esc_attr((string) $chip['js_value']); ?>"
					<?php endif; ?>
				>
					<span><?php echo esc_html($chip['label']); ?></span>
					<span class="kufs-chip__remove" aria-hidden="true">&times;</span>
				</a>
			<?php endforeach; ?>
		<?php
        return trim((string) ob_get_clean());
    }

    /**
     * Build the removable-chip list for currently active filter values.
     *
     * @param array<int,array<string,mixed>> $items Filter items.
     * @param string                         $action_url Base archive URL (no query string).
     * @return array<int,array<string,mixed>>
     */
    private function get_active_filter_chips($items, $action_url)
    {
        $chips = array();

        foreach ($items as $item) {
            $source_key  = isset($item['source_key']) ? (string) $item['source_key'] : '';
            $source_type = isset($item['source_type']) ? (string) $item['source_type'] : '';
            $ui_type     = isset($item['ui_type']) ? (string) $item['ui_type'] : '';
            $label       = isset($item['label']) ? (string) $item['label'] : '';

            if ('system' === $source_type && 'sort' === $source_key) {
                continue;
            }

            if ('_price' === $source_key) {
                $selection = $this->get_active_price_selection($item);

                if (! $selection) {
                    continue;
                }

                $chips[] = array(
                    'label'    => $label . ': ' . $this->format_price_chip_label($selection['min'], $selection['max']),
                    'url'      => $this->build_chip_remove_url($action_url, array( 'kufs_price_min', 'kufs_price_max' )),
                    'js_keys'  => array( 'kufs_price_min', 'kufs_price_max' ),
                    'js_value' => '',
                );
                continue;
            }

            $param_key = $this->get_param_key($source_key);
if ('stepper' === $ui_type) {
                $chip = $this->get_stepper_chip($item, $param_key, $label, $action_url);

                if ($chip) {
                    $chips[] = $chip;
                }
                continue;
            }

            if ('range_nonlinear' === $ui_type) {
                $chip = $this->get_range_chip($param_key, $label, $action_url);

                if ($chip) {
                    $chips[] = $chip;
                }
                continue;
            }

            $selected = $this->get_array_request_value($param_key);

            if (empty($selected)) {
                continue;
            }

            $options_by_value = array();
            foreach ($this->get_filter_options($item) as $option) {
                $options_by_value[ (string) $option['value'] ] = (string) $option['label'];
            }

            $value_labels = array();
            foreach ($selected as $value) {
                $value_labels[] = isset($options_by_value[ $value ]) ? $options_by_value[ $value ] : $value;
            }

            $chips[] = array(
                'label'    => $label . ': ' . implode(', ', $value_labels),
                'url'      => $this->build_chip_remove_url($action_url, array( $param_key )),
                'js_keys'  => array( $param_key ),
                'js_value' => '',
            );
        }

        return $chips;
    }

    /**
     * Format a "$min – $max" style label for the active price chip.
     *
     * @param int $min Selected minimum price (0 if unset).
     * @param int $max Selected maximum price (0 if unset).
     * @return string
     */
    private function format_price_chip_label($min, $max)
    {
        if ($min && $max) {
            return '$' . number_format_i18n($min) . ' – $' . number_format_i18n($max);
        }

        if ($min) {
            return '$' . number_format_i18n($min) . '+';
        }

        return __('Up to', 'keyideas-universal-filter-search') . ' $' . number_format_i18n($max);
    }

    /**
     * Build the chip for an active stepper filter, using its option labels (not raw step indexes).
     *
     * @param array<string,mixed> $item Filter item.
     * @param string              $param_key Request parameter key for this item.
     * @param string              $label Filter group label.
     * @param string              $action_url Base archive URL (no query string).
     * @return array<string,mixed>|null
     */
    private function get_stepper_chip($item, $param_key, $label, $action_url)
    {
        $min_key = $param_key . '_min';
        $max_key = $param_key . '_max';

        if (! FilterRequest::has($min_key) && ! FilterRequest::has($max_key)) {
            return null;
        }

        $stepper_config  = $this->decode_json(isset($item['config_json']) ? $item['config_json'] : '');
        $stepper_options = $this->sort_options_by_config($this->get_filter_options($item), $stepper_config);
        $max_index       = count($stepper_options);

        if ($max_index < 2) {
            return null;
        }

        $min_index = FilterRequest::get_int($min_key, 0);
        $max_selected = FilterRequest::get_int($max_key, $max_index);
        $min_index    = max(0, min($min_index, $max_index));
        $max_selected = max(0, min($max_selected, $max_index));

        if ($min_index > $max_selected) {
            $min_index = $max_selected;
        }

        if (0 === $min_index && $max_index === $max_selected) {
            return null;
        }

        $selected_labels = wp_list_pluck(array_slice($stepper_options, $min_index, $max_selected - $min_index), 'label');

        if (empty($selected_labels)) {
            return null;
        }

        $value_label = count($selected_labels) > 1 ? (reset($selected_labels) . ' – ' . end($selected_labels)) : reset($selected_labels);

        return array(
            'label'    => $label . ': ' . $value_label,
            'url'      => $this->build_chip_remove_url($action_url, array( $min_key, $max_key )),
            'js_keys'  => array(),
            'js_value' => null,
        );
    }

    /**
     * Build the chip for an active non-price numeric range filter.
     *
     * @param string $param_key Request parameter key for this item.
     * @param string $label Filter group label.
     * @param string $action_url Base archive URL (no query string).
     * @return array<string,mixed>|null
     */
    private function get_range_chip($param_key, $label, $action_url)
    {
        $min_key = $param_key . '_min';
        $max_key = $param_key . '_max';

        if (! FilterRequest::has($min_key) && ! FilterRequest::has($max_key)) {
            return null;
        }

        $min = FilterRequest::get_int($min_key, null);
        $max = FilterRequest::get_int($max_key, null);

        $value_label = (null !== $min && null !== $max)
            ? (number_format_i18n($min) . ' – ' . number_format_i18n($max))
            : number_format_i18n((int) (null !== $min ? $min : $max));

        return array(
            'label'    => $label . ': ' . $value_label,
            'url'      => $this->build_chip_remove_url($action_url, array( $min_key, $max_key )),
            'js_keys'  => array( $min_key, $max_key ),
            'js_value' => null,
        );
    }

    /**
     * Build the archive URL with one filter value (or a whole param pair) removed.
     *
     * @param string                    $action_url Base archive URL (no query string).
     * @param array<int,string>         $strip_keys Param keys to remove entirely.
     * @param array<string,string>      $strip_key_value One param key => single value to remove from an array param.
     * @return string
     */
    private function build_chip_remove_url($action_url, array $strip_keys = array(), array $strip_key_value = array())
    {
        $args = array_map(array( $this, 'sanitize_query_arg_value' ), $this->get_query_values(array_merge($this->get_preserved_param_keys(), $this->get_filter_param_keys())));

        foreach ($strip_keys as $key) {
            unset($args[ $key ]);
        }

        foreach ($strip_key_value as $key => $value) {
            if (isset($args[ $key ]) && is_array($args[ $key ])) {
                $args[ $key ] = array_values(array_diff($args[ $key ], array( $value )));

                if (empty($args[ $key ])) {
                    unset($args[ $key ]);
                }
            } else {
                unset($args[ $key ]);
            }
        }

        unset($args['paged'], $args['product-page']);

        return empty($args) ? $action_url : add_query_arg($args, $action_url);
    }

    /**
     * Return active selected values count.
     *
     * @param array<int,array<string,mixed>> $items Filter items.
     * @return int
     */
    private function get_active_filter_count($items)
    {
        $count = 0;

        foreach ($items as $item) {
            $source_key = (string) $item['source_key'];

            if ('_price' === $source_key) {
                $count += $this->get_active_price_selection($item) ? 1 : 0;
                continue;
            }
if ('stepper' === (string) $item['ui_type']) {
                $param_key = $this->get_param_key($source_key);
                $count    += FilterRequest::has($param_key . '_min') || FilterRequest::has($param_key . '_max') ? 1 : 0;
                continue;
            }

            $count += count($this->get_array_request_value($this->get_param_key($source_key)));
        }

        return $count;
    }

    /**
     * Create request parameter key from a source key.
     *
     * @param string $source_key Source key.
     * @return string
     */
    private function get_param_key($source_key)
    {
        return 'kufs_' . sanitize_key($source_key);
    }

    /**
     * Return request value as array.
     *
     * @param string $key Request key.
     * @return array<int,string>
     */
    private function get_array_request_value($key)
    {
        $value = FilterRequest::get($key);

        if (null === $value) {
            return array();
        }

        $items = is_array($value) ? $value : explode(',', $value);

        return array_values(
            array_filter(
                array_map(
                    static function ($item) {
                        return sanitize_text_field((string) $item);
                    },
                    $items
                )
            )
        );
    }

    /**
     * Return request value as string.
     *
     * @param string $key Request key.
     * @return string
     */
    private function get_scalar_request_value($key)
    {
        return sanitize_key(FilterRequest::get_string($key));
    }

    /**
     * Decode JSON safely.
     *
     * @param string|null $json JSON string.
     * @return array<string,mixed>
     */
    private function decode_json($json)
    {
        if (empty($json)) {
            return array();
        }

        $decoded = json_decode((string) $json, true);

        return is_array($decoded) ? $decoded : array();
    }
}
