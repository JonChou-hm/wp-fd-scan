<?php
/**
 * Safe, Decoupled WooCommerce Integration for Mobile Footer Builder.
 *
 * Provides WooCommerce page link resolvers, cart count fragment syncing,
 * and smart visibility rules without requiring WooCommerce to be active.
 *
 * @package    Mobile_Footer_Builder
 * @subpackage Mobile_Footer_Builder/includes/integrations
 */

defined('ABSPATH') || exit;

class DesignMatra_Mobile_Footer_Builder_WooCommerce {

    /**
     * Check if WooCommerce is installed and active.
     *
     * @return bool
     */
    public static function is_active(): bool {
        return class_exists('WooCommerce', false) && function_exists('WC');
    }

    /**
     * Register WooCommerce integration hooks.
     *
     * @param DesignMatra_Mobile_Footer_Builder_Loader $loader
     * @return void
     */
    public function init_hooks(DesignMatra_Mobile_Footer_Builder_Loader $loader): void {
        // Always register filters for link types and badge types (they check is_active internally)
        $loader->add_filter('designmatra_mobile_footer_builder_allowed_link_types', $this, 'filter_allowed_link_types');
        $loader->add_filter('designmatra_mobile_footer_builder_allowed_badge_types', $this, 'filter_allowed_badge_types');

        // Only hook WooCommerce fragments if WooCommerce is active
        if (self::is_active()) {
            $loader->add_filter('woocommerce_add_to_cart_fragments', $this, 'filter_cart_fragments');
        }
    }

    /**
     * Append WooCommerce link types to the allowed list.
     *
     * @param array<string> $types
     * @return array<string>
     */
    public function filter_allowed_link_types(array $types): array {
        $wc_types = [
            'wc_shop',
            'wc_cart',
            'wc_checkout',
            'wc_account',
            'wc_orders',
            'wc_categories',
        ];
        return array_unique(array_merge($types, $wc_types));
    }

    /**
     * Append WooCommerce cart count badge type to the allowed list.
     *
     * @param array<string> $types
     * @return array<string>
     */
    public function filter_allowed_badge_types(array $types): array {
        $types[] = 'wc_cart_count';
        return array_unique($types);
    }

    /**
     * Safely resolve WooCommerce target URLs.
     *
     * @param string $type
     * @return string Validated URL or fallback to home URL.
     */
    public static function resolve_url(string $type): string {
        if (! self::is_active()) {
            return home_url('/');
        }

        switch ($type) {
            case 'wc_shop':
                $shop_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('shop') : 0;
                if ($shop_page_id > 0) {
                    $permalink = get_permalink($shop_page_id);
                    if (! empty($permalink)) {
                        return $permalink;
                    }
                }
                if (function_exists('get_post_type_archive_link')) {
                    $archive = get_post_type_archive_link('product');
                    if (! empty($archive) && ! is_wp_error($archive)) {
                        return $archive;
                    }
                }
                return home_url('/');

            case 'wc_cart':
                if (function_exists('wc_get_cart_url')) {
                    $cart_url = wc_get_cart_url();
                    if (! empty($cart_url)) {
                        return $cart_url;
                    }
                }
                $cart_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('cart') : 0;
                if ($cart_page_id > 0) {
                    $permalink = get_permalink($cart_page_id);
                    if (! empty($permalink)) {
                        return $permalink;
                    }
                }
                return home_url('/');

            case 'wc_checkout':
                if (function_exists('wc_get_checkout_url')) {
                    $checkout_url = wc_get_checkout_url();
                    if (! empty($checkout_url)) {
                        return $checkout_url;
                    }
                }
                $checkout_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('checkout') : 0;
                if ($checkout_page_id > 0) {
                    $permalink = get_permalink($checkout_page_id);
                    if (! empty($permalink)) {
                        return $permalink;
                    }
                }
                return home_url('/');

            case 'wc_account':
                $account_page_id = function_exists('wc_get_page_id') ? wc_get_page_id('myaccount') : 0;
                if ($account_page_id > 0) {
                    $permalink = get_permalink($account_page_id);
                    if (! empty($permalink)) {
                        return $permalink;
                    }
                }
                if (function_exists('wc_get_page_permalink')) {
                    $permalink = wc_get_page_permalink('myaccount');
                    if (! empty($permalink)) {
                        return $permalink;
                    }
                }
                return is_user_logged_in() ? admin_url('profile.php') : wp_login_url();

            case 'wc_orders':
                if (function_exists('wc_get_endpoint_url') && function_exists('wc_get_page_permalink')) {
                    $account_permalink = wc_get_page_permalink('myaccount');
                    if (! empty($account_permalink)) {
                        return wc_get_endpoint_url('orders', '', $account_permalink);
                    }
                }
                return self::resolve_url('wc_account');

            case 'wc_categories':
                return '#mfb-categories-panel';

            default:
                return home_url('/');
        }
    }

    /**
     * Safely retrieve the current cart item count without database queries.
     *
     * @return int
     */
    public static function get_cart_count(): int {
        if (! self::is_active()) {
            return 0;
        }

        $wc = WC();
        if (! $wc || ! isset($wc->cart) || ! is_object($wc->cart)) {
            return 0;
        }

        return (int) $wc->cart->get_cart_contents_count();
    }

    /**
     * Render the dynamic WooCommerce cart count badge HTML.
     *
     * @param array<string, mixed> $settings
     * @return string
     */
    public static function render_cart_badge_html(array $settings): string {
        $count = self::get_cart_count();
        $wc_settings = $settings['woocommerce'] ?? [];
        $zero_behavior = $wc_settings['cart_zero_behavior'] ?? 'hide';

        $is_hidden = ($count === 0 && $zero_behavior === 'hide');
        $classes   = ['mfb-badge', 'mfb-wc-cart-badge'];
        if ($is_hidden) {
            $classes[] = 'mfb-badge-hidden';
        }

        $output = sprintf(
            '<span class="%s" data-zero-behavior="%s">',
            esc_attr(implode(' ', $classes)),
            esc_attr($zero_behavior)
        );

        $output .= sprintf(
            '<span class="mfb-badge-text">%s</span>',
            esc_html($count)
        );

        $output .= sprintf(
            '<span class="screen-reader-text">%s</span>',
            sprintf(
                esc_html(
                    /* translators: %d: number of items in shopping cart */
                    _n('%d item in shopping cart', '%d items in shopping cart', $count, 'dm-mobile-footer-builder')
                ),
                $count
            )
        );

        $output .= '</span>';

        return $output;
    }

    /**
     * Update cart badge fragment dynamically during AJAX add/remove to cart.
     *
     * @param array<string, string> $fragments
     * @return array<string, string>
     */
    public function filter_cart_fragments(array $fragments): array {
        $settings = DesignMatra_Mobile_Footer_Builder_Settings::get_all();
        $badge_html = self::render_cart_badge_html($settings);

        // Replace the badge selector in WooCommerce AJAX response
        $fragments['span.mfb-wc-cart-badge'] = $badge_html;

        return $fragments;
    }

    /**
     * Determine if mobile footer should be suppressed on store pages.
     *
     * @param array<string, mixed> $settings
     * @return bool True if footer should be hidden on current WooCommerce page.
     */
    public static function should_hide_on_store_page(array $settings): bool {
        if (! self::is_active()) {
            return false;
        }

        $wc_settings = $settings['woocommerce'] ?? [];

        // Hide on Checkout if enabled (prevents distraction)
        if (! empty($wc_settings['hide_on_checkout']) && function_exists('is_checkout') && is_checkout()) {
            // But don't hide on order received (thank you) page
            if (function_exists('is_order_received_page') && is_order_received_page()) {
                return false;
            }
            return true;
        }

        // Hide on Cart if enabled
        if (! empty($wc_settings['hide_on_cart']) && function_exists('is_cart') && is_cart()) {
            return true;
        }

        return false;
    }
}
