<?php
/**
 * The products of a shop or category page as an ItemList (1.3.15).
 *
 * WooCommerce and the SEO plugins print no list on these pages, so a machine
 * reading the page gets its breadcrumb and nothing about what is for sale.
 * Google's summary-page form: every product the page shows, each with position,
 * name, url and image, and a price where there is one.
 *
 * Another party's ItemList cannot be seen from inside a visitor's request and an
 * archive has no post to hang the per-post scan on, so one background scan
 * answers for the whole site. No answer means no list: nothing is lost, because
 * the list did not exist before, and a double one can never appear.
 *
 * @package TamRank
 * @since   1.3.15
 */

if (!defined('ABSPATH')) {
    exit;
}

class TAMRANK_Schema_Product_List
{
    /** Cron hook of the site-wide scan. */
    const SCAN_HOOK = 'tamrank_product_list_scan';

    /** The scan's answer: 'free' or 'taken'. Absent: not known yet. */
    const OPTION = 'tamrank_product_list_scan';

    /** Google's floor for a summary page. */
    const MIN_ITEMS = 3;

    /** @var TAMRANK_Schema_Render */
    private $renderer;

    /**
     * @param TAMRANK_Schema_Render $renderer Holds the JSON-LD parser.
     */
    public function __construct($renderer)
    {
        $this->renderer = $renderer;

        add_action(self::SCAN_HOOK, array($this, 'scan'));
        $this->schedule();

        // Whoever could print a list changed: the old answer says nothing.
        add_action('activated_plugin', array($this, 'forget'));
        add_action('deactivated_plugin', array($this, 'forget'));
        add_action('switch_theme', array($this, 'forget'));
    }

    /**
     * Keep the weekly scan planned. Never from a visitor's request. Called
     * directly: this class is built during init, too late to hook into it.
     */
    private function schedule()
    {
        if (!class_exists('WooCommerce') || (!is_admin() && !wp_doing_cron())) {
            return;
        }

        if (!wp_next_scheduled(self::SCAN_HOOK)) {
            wp_schedule_event(time() + 60, 'weekly', self::SCAN_HOOK);
        }
    }

    /**
     * Drop the answer and ask again soon. TamRank itself changing says nothing
     * about who prints a list, and its own deactivation just cleared the cron.
     *
     * @param string $plugin Plugin basename, or the new theme's name.
     */
    public function forget($plugin = '')
    {
        if (TAM_RANK_PLUGIN_BASENAME === $plugin) {
            // A bulk deactivation goes on after TamRank cleared its cron.
            remove_action('deactivated_plugin', array($this, 'forget'));
            return;
        }

        delete_option(self::OPTION);

        if (class_exists('WooCommerce')) {
            wp_schedule_single_event(time() + 60, self::SCAN_HOOK);
        }
    }

    /**
     * Look at the shop and the largest category without our own graph. A fetch
     * that fails answers nothing, so whatever was known stays. Without anything
     * known, the next day asks again.
     */
    public function scan()
    {
        if (!class_exists('WooCommerce')) {
            return;
        }

        $urls = $this->scan_urls();
        if (empty($urls)) {
            return;
        }

        foreach ($urls as $url) {
            $taken = $this->page_has_list($url);
            if (null === $taken) {
                // No answer means no list, and the weekly run is far off.
                if (false === get_option(self::OPTION)) {
                    wp_schedule_single_event(time() + DAY_IN_SECONDS, self::SCAN_HOOK);
                }
                return;
            }
            if ($taken) {
                update_option(self::OPTION, 'taken', true);
                return;
            }
        }

        update_option(self::OPTION, 'free', true);
    }

    /**
     * The pages that speak for the site: the shop and the largest category.
     *
     * @return string[]
     */
    private function scan_urls()
    {
        $urls = array();

        $shop = get_post_type_archive_link('product');
        if ($shop) {
            $urls[] = $shop;
        }

        $terms = get_terms(array(
            'taxonomy' => 'product_cat',
            'orderby'  => 'count',
            'order'    => 'DESC',
            'number'   => 1,
        ));
        if (!empty($terms) && !is_wp_error($terms)) {
            $link = get_term_link($terms[0]);
            if (!is_wp_error($link)) {
                $urls[] = $link;
            }
        }

        return $urls;
    }

    /**
     * Does this page carry someone else's ItemList?
     *
     * @param string $url Page on this site.
     * @return bool|null Null when the page could not be read to its end.
     */
    private function page_has_list($url)
    {
        $response = tam_rank_self_fetch(add_query_arg('tamrank_skip_schema', '1', $url), array('timeout' => 10));

        if (is_wp_error($response) || 200 !== (int) wp_remote_retrieve_response_code($response)) {
            return null;
        }

        // The fetch stops at its size cap, and a list can sit in the footer.
        $html = wp_remote_retrieve_body($response);
        if (false === stripos($html, '</html>')) {
            return null;
        }

        // A cache that ignores the query string hands back our own page, list
        // and all, and that says nothing about anyone else.
        if (preg_match('~"@id":\s*"[^"]*#itemlist"~', $html)) {
            return null;
        }

        foreach ($this->renderer->collect_json_ld_types($html) as $type) {
            if (0 === strcasecmp($type, 'ItemList')) {
                return true;
            }
        }

        return 1 === preg_match('~itemtype=["\']https?://schema\.org/ItemList["\']~i', $html);
    }

    /**
     * The ItemList for this request.
     *
     * @return array|null Node, or null when this page gets none.
     */
    public function node()
    {
        if (!$this->is_product_listing() || 'free' !== get_option(self::OPTION)) {
            return null;
        }

        /**
         * Filter whether a shop or category page carries its product list.
         *
         * @since 1.3.15
         * @param bool $enabled Default true.
         */
        if (!apply_filters('tamrank_product_list_enabled', true)) {
            return null;
        }

        $items = $this->items($GLOBALS['wp_query']->posts);
        if (count($items) < self::MIN_ITEMS) {
            return null;
        }

        return array(
            '@type'           => 'ItemList',
            '@id'             => strtok(get_pagenum_link(max(1, (int) get_query_var('paged')), false), '?') . '#itemlist',
            'numberOfItems'   => count($items),
            'itemListElement' => $items,
        );
    }

    /**
     * Is this a shop or category page that shows products?
     *
     * @return bool
     */
    private function is_product_listing()
    {
        if (!function_exists('is_shop') || !(is_shop() || is_product_category()) || is_search()) {
            return false;
        }

        // woocommerce_products_will_display() reads the loop, which is not set up in wp_head.
        return 'subcategories' !== woocommerce_get_loop_display_mode();
    }

    /**
     * The list items of this page, in the order it shows them.
     *
     * @param array $posts The main query's posts.
     * @return array
     */
    private function items($posts)
    {
        $products = array_filter(array_map('wc_get_product', (array) $posts));

        // One query for all photos instead of two for each.
        _prime_post_caches(array_filter(array_map(function ($product) {
            return (int) $product->get_image_id();
        }, $products)), false, true);

        $items = array();
        foreach ($products as $product) {
            $item = $this->item($product);
            if ($item) {
                $items[] = array(
                    '@type'    => 'ListItem',
                    'position' => count($items) + 1,
                    'item'     => $item,
                );
            }
        }

        return $items;
    }

    /**
     * One product. Google requires an image, and a Product needs an offer or a
     * rating to mean anything, so a product with neither stays out.
     *
     * @param WC_Product $product The product.
     * @return array|null
     */
    private function item($product)
    {
        $image = wp_get_attachment_url((int) $product->get_image_id());
        if (!$image) {
            return null;
        }

        $item = array(
            '@type' => 'Product',
            'name'  => wp_strip_all_tags($product->get_name()),
            'url'   => $product->get_permalink(),
            'image' => $image,
        );

        $offer = $this->offer($product);
        if ($offer) {
            $item['offers'] = $offer;
        }

        if (wc_review_ratings_enabled() && $product->get_rating_count() > 0) {
            $item['aggregateRating'] = array(
                '@type'       => 'AggregateRating',
                'ratingValue' => $product->get_average_rating(),
                'reviewCount' => $product->get_review_count(),
            );
        }

        return (isset($item['offers']) || isset($item['aggregateRating'])) ? $item : null;
    }

    /**
     * The price the page shows, in WooCommerce's own form.
     *
     * @param WC_Product $product The product.
     * @return array|null
     */
    private function offer($product)
    {
        $decimals = wc_get_price_decimals();
        $currency = get_woocommerce_currency();

        if ($product->is_type('variable')) {
            $low  = $product->get_variation_price('min', true);
            $high = $product->get_variation_price('max', true);
            // False without a variation that has a price, and false formats as 0.00.
            if (!is_numeric($low)) {
                return null;
            }
            if ($low !== $high) {
                return array(
                    '@type'         => 'AggregateOffer',
                    'lowPrice'      => wc_format_decimal($low, $decimals),
                    'highPrice'     => wc_format_decimal($high, $decimals),
                    'priceCurrency' => $currency,
                );
            }
        } elseif ('' === $product->get_price()) {
            return null;
        } else {
            $low = wc_get_price_to_display($product);
        }

        return array(
            '@type'         => 'Offer',
            'price'         => wc_format_decimal($low, $decimals),
            'priceCurrency' => $currency,
        );
    }
}
