<?php
/**
 * Frontend integration: "Listed on eBay" badge on product page + catalog.
 *
 * Renders a small badge with a link to the live eBay listing when the
 * product has an Active row in lflister_listings. Toggled via option
 * lflister_frontend_badge ('on' default, 'off' disables).
 *
 * Hookable:
 *   - filter lflister_frontend_badge_enabled(bool, product_id)
 *   - filter lflister_frontend_badge_html(string, listing_row, product)
 *   - filter lflister_frontend_badge_label(string $label, product)
 */

defined('ABSPATH') || exit;

class LFLISTER_Frontend
{
    // Both switches live on Settings > Sync (Storefront). The badge reads 'on'
    // when the option was never written, so an existing install keeps showing
    // it; a fresh install writes 'off' at activation.
    const OPTION              = 'lflister_frontend_badge';
    const OPTION_BUY_BUTTON   = 'lflister_frontend_buy_button'; // Opt-in.

    public static function init(): void
    {
        if (self::globally_enabled()) {
            // Single product page: after title block, before short description.
            add_action('woocommerce_single_product_summary', [__CLASS__, 'render_on_single'], 25);
            // Catalog/shop loop: right under product title.
            add_action('woocommerce_after_shop_loop_item_title', [__CLASS__, 'render_on_loop'], 12);
            add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_styles']);
        }
        if (self::buy_button_enabled()) {
            // Append a "Buy on eBay" button next to add-to-cart on single product.
            add_action('woocommerce_after_add_to_cart_button', [__CLASS__, 'render_buy_on_ebay_button']);
            // Replace catalog add-to-cart link when WC stock = 0 but eBay listing has stock.
            add_filter('woocommerce_loop_add_to_cart_link', [__CLASS__, 'maybe_swap_loop_button'], 10, 2);
        }
    }


    public static function globally_enabled(): bool
    {
        return get_option(self::OPTION, 'on') === 'on';
    }

    public static function buy_button_enabled(): bool
    {
        return get_option(self::OPTION_BUY_BUTTON, 'off') === 'on';
    }

    public static function enqueue_styles(): void
    {
        if (!function_exists('is_product') || !function_exists('is_shop')) return;
        if (!is_product() && !is_shop() && !is_product_category() && !is_product_tag()) return;
        $css = "
            .lflister-frontend-badge{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;"
            ."background:#0654ba;color:#fff;border-radius:3px;font-size:12px;font-weight:600;"
            ."line-height:1.4;text-decoration:none;margin:6px 0;}"
            ."\n.lflister-frontend-badge:hover{background:#053f8a;color:#fff;text-decoration:none;}"
            ."\n.lflister-frontend-badge::before{content:'';display:inline-block;width:14px;height:14px;"
            ."background-image:url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' "
            ."viewBox='0 0 24 24' fill='%23fff'%3E%3Cpath d='M3 12l2-7h14l2 7v7H3v-7zm2 0v5h14v-5l-1.5-5h-11L5 12zm7 1a2 2 0 100-4 2 2 0 000 4z'/%3E%3C/svg%3E\");"
            ."background-size:contain;background-repeat:no-repeat;}";
        wp_register_style('lflister-frontend', false, [], LFLISTER_VERSION);
        wp_enqueue_style('lflister-frontend');
        wp_add_inline_style('lflister-frontend', $css);
    }

    public static function render_on_single(): void
    {
        global $product;
        if (!$product instanceof \WC_Product) return;
        // The lflister_frontend_badge_html filter may return any markup: it is escaped here, at output.
        echo wp_kses_post(self::badge_html_for($product));
    }

    public static function render_on_loop(): void
    {
        global $product;
        if (!$product instanceof \WC_Product) return;
        // The lflister_frontend_badge_html filter may return any markup: it is escaped here, at output.
        echo wp_kses_post(self::badge_html_for($product));
    }

    public static function badge_html_for(\WC_Product $product): string
    {
        $enabled = apply_filters('lflister_frontend_badge_enabled', true, $product->get_id());
        if (!$enabled) return '';

        $listing = self::get_active_listing($product->get_id());
        if (!$listing) return '';

        $label = apply_filters(
            'lflister_frontend_badge_label',
            __('Listed on eBay', 'lafactory-lister-for-ebay'),
            $product
        );

        $url = !empty($listing['ebay_url'])
            ? $listing['ebay_url']
            : LFLISTER_Export::item_url((string)$listing['ebay_item_id'], (int)($listing['site_id'] ?? 0));

        $html = sprintf(
            '<a class="lflister-frontend-badge" href="%s" target="_blank" rel="noopener nofollow" data-ebay-item-id="%s">%s</a>',
            esc_url($url),
            esc_attr((string)$listing['ebay_item_id']),
            esc_html($label)
        );

        return apply_filters('lflister_frontend_badge_html', $html, $listing, $product);
    }

    /**
     * "Buy on eBay" button rendered next to the WC add-to-cart on
     * the single product page when an Active listing exists.
     */
    public static function render_buy_on_ebay_button(): void
    {
        global $product;
        if (!$product instanceof \WC_Product) return;
        $listing = self::get_active_listing($product->get_id());
        if (!$listing) return;
        $url = !empty($listing['ebay_url'])
            ? $listing['ebay_url']
            : LFLISTER_Export::item_url((string)$listing['ebay_item_id'], (int)($listing['site_id'] ?? 0));
        $label = apply_filters('lflister_frontend_buy_button_label', __('Buy on eBay', 'lafactory-lister-for-ebay'), $product);
        printf(
            '<a href="%s" target="_blank" rel="noopener nofollow" '
            . 'class="button alt lflister-buy-on-ebay" '
            . 'style="background:#0654ba;color:#fff;margin-left:8px;">%s</a>',
            esc_url($url),
            esc_html($label)
        );
    }

    /**
     * On the shop/catalog loop, when the WC product is out of stock and a
     * listing is Active, replace the add-to-cart link with a "Buy on eBay"
     * external link. Leaves in-stock products untouched (WC stays primary).
     */
    public static function maybe_swap_loop_button(string $html, $product): string
    {
        if (!$product instanceof \WC_Product) return $html;
        if ($product->is_in_stock()) return $html;
        $listing = self::get_active_listing($product->get_id());
        if (!$listing) return $html;
        $url = !empty($listing['ebay_url'])
            ? $listing['ebay_url']
            : LFLISTER_Export::item_url((string)$listing['ebay_item_id'], (int)($listing['site_id'] ?? 0));
        $label = apply_filters('lflister_frontend_buy_button_label', __('Buy on eBay', 'lafactory-lister-for-ebay'), $product);
        return sprintf(
            '<a href="%s" target="_blank" rel="noopener nofollow" '
            . 'class="button lflister-buy-on-ebay" data-product_id="%d">%s</a>',
            esc_url($url),
            $product->get_id(),
            esc_html($label)
        );
    }


    /**
     * Returns the most-recent Active listing row for the product, or null.
     * Variations resolve to the parent variable product id. $public = false
     * (the admin product list) keeps the sandbox listings the shop hides.
     */
    public static function get_active_listing(int $product_id, bool $public = true): ?array
    {
        global $wpdb;
        $product = wc_get_product($product_id);
        if ($product instanceof \WC_Product_Variation) {
            $product_id = $product->get_parent_id();
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.ebay_item_id, l.ebay_url, l.site_id, l.status, l.listing_end,
                    COALESCE(t.account_id, 0) AS account_id, a.listing_mode
               FROM {$wpdb->prefix}lflister_listings l
               LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
               LEFT JOIN {$wpdb->prefix}lflister_accounts a ON a.account_id = t.account_id
              WHERE l.product_id = %d AND l.status = 'Active'
              ORDER BY l.listing_start DESC
              LIMIT 5",
            $product_id
        ), ARRAY_A) ?: [];
        // A listing published through a sandbox account is a test: a shop
        // visitor must never be sent to www.sandbox.ebay.com, nor see the
        // add-to-cart button replaced by it.
        foreach ($rows as $row) {
            if ($public && (string)($row['listing_mode'] ?? '') === 'S') continue;
            $url = !empty($row['ebay_url'])
                ? (string)$row['ebay_url']
                : LFLISTER_Export::item_url((string)$row['ebay_item_id'], (int)($row['site_id'] ?? 0), (int)$row['account_id']);
            if ($public && stripos($url, 'sandbox.ebay.') !== false) continue;
            $row['ebay_url'] = $url;
            return $row;
        }
        return null;
    }
}
