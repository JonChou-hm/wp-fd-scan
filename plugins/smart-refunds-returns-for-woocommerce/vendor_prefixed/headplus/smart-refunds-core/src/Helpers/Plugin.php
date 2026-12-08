<?php

namespace SrwVendor\Core\Helpers;

class Plugin
{
    /**
     * URL of the plugin's product page.
     *
     * @return string
     */
    public static function get_url_to_pro(string $source = ''): string
    {
        switch ($source) {
            case 'email':
                return self::get_url_with_suffix('plugin-email');
            default:
                return self::get_url_with_suffix('plugin');
        }
    }
    /**
     * Direct, externally-hosted Freemius checkout URL for the Pro plan.
     *
     * The SDK's own get_upgrade_url()/checkout_url()/pricing_url() all resolve to
     * the *in-dashboard* pricing page, which renders the checkout in an iframe
     * inside the merchant's wp-admin. A theme/plugin conflict on the customer's
     * site can leave that page blank - and a customer who cannot reach checkout
     * cannot upgrade (and may leave a bad review). This URL instead points at the
     * checkout page hosted entirely on checkout.freemius.com, so it always loads
     * regardless of the customer's site. The upsell links open it in a new tab.
     *
     * Everything in the URL is public (plugin id, public key, plan id) and is
     * already present in the main plugin file. Overridable via filter if the plan
     * ever changes.
     *
     * @return string
     */
    public static function get_upgrade_url(): string
    {
        $url = 'https://checkout.freemius.com/plugin/35180/plan/57838/?public_key=pk_522b613f7ac7bbf40ccede6347b0d';
        return (string) apply_filters('wpsp_srw/upgrade_url', $url);
    }
    /**
     * Get URL to the docs page.
     *
     * @return string
     */
    public static function get_url_to_docs(): string
    {
        return self::get_url_with_suffix('docs');
    }
    public static function get_support_url(): string
    {
        return self::get_url_with_suffix('support');
    }
    public static function get_homepage_url(): string
    {
        return self::get_url_with_suffix('homepage');
    }
    /**
     * Class on the "add rule" link in the conditions table.
     */
    public static function add_row_class(): string
    {
        return 'add_row';
    }
    public static function get_current_plugin_slug(): string
    {
        return 'smart-refunds-returns-for-woocommerce';
    }
    /**
     * Base URLs for docs / support / product pages.
     */
    public static function get_url_with_suffix(string $suffix): string
    {
        $product = 'https://wpsolutionsplus.com/product/smart-refunds-returns-for-woocommerce/';
        $urls = ['docs' => $product, 'support' => 'https://wpsolutionsplus.com/support/', 'homepage' => $product, 'plugin' => $product, 'plugin-email' => $product];
        return $urls[$suffix] ?? $product;
    }
}
