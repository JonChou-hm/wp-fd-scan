<?php
/**
 * Links to LaFactory: the plugin row entries, one admin screen and one line on
 * the settings screen. Shown on this plugin's own screens and on its row of the
 * Plugins list. Every string is a local literal.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class LFLISTER_Free_Promo
{
    /** Company home page. */
    public const HOME = 'https://lafactory.com/';

    /** Product page on the LaFactory site. */
    public const PAGE = 'https://lafactory.com/produits/lafactory-marketplace-lister-woocommerce/';

    /** Store listing of LaFactory Lister Pro. */
    public const STORE = 'https://lafactory.com/produits/lafactory-marketplace-lister-woocommerce/';

    /** Support entry point. */
    public const SUPPORT = 'https://lafactory.com/contact/';

    /** Price shown on our own screens, in the currency of the store. */
    public const PRICE = '$129';

    public const PAGE_SLUG = 'lflister-upgrade';

    public static function boot(): void
    {
        add_filter('plugin_action_links_' . LFLISTER_BASENAME, [self::class, 'action_links']);
        add_filter('plugin_row_meta', [self::class, 'row_meta'], 10, 2);
        // After every working screen of the menu (registered at the default priority).
        add_action('admin_menu', [self::class, 'register_page'], 50);
        add_action('admin_notices', [self::class, 'settings_line']);
    }

    /** A link tagged with the screen that sent the visitor. */
    public static function tagged(string $url, string $campaign): string
    {
        return add_query_arg([
            'utm_source'   => 'plugin',
            'utm_medium'   => 'lafactory-lister',
            'utm_campaign' => $campaign,
        ], $url);
    }

    public static function page_url(): string
    {
        return admin_url('admin.php?page=' . self::PAGE_SLUG);
    }

    /**
     * @param array<int|string,string> $links
     * @return array<int|string,string>
     */
    public static function action_links(array $links): array
    {
        // Settings stay in the admin menu; the row points at the store listing,
        // after the links WordPress puts there.
        $links[] = '<a href="' . esc_url(self::tagged(self::STORE, 'plugin-row')) . '" target="_blank" rel="noopener">'
            . esc_html__('Upgrade to Pro', 'lafactory-lister-for-ebay') . '</a>';
        return $links;
    }

    /**
     * @param array<int|string,string> $meta
     * @return array<int|string,string>
     */
    public static function row_meta(array $meta, string $file): array
    {
        if ($file !== LFLISTER_BASENAME) {
            return $meta;
        }
        // "Visit plugin site" already comes from the Plugin URI header.
        $meta[] = '<a href="' . esc_url(self::tagged(self::SUPPORT, 'row-meta')) . '" target="_blank" rel="noopener">'
            . esc_html__('Support', 'lafactory-lister-for-ebay') . '</a>';
        return $meta;
    }

    public static function register_page(): void
    {
        add_submenu_page(
            'lflister-dashboard',
            __('LaFactory Lister Pro', 'lafactory-lister-for-ebay'),
            __('Upgrade to Pro', 'lafactory-lister-for-ebay'),
            'manage_woocommerce',
            self::PAGE_SLUG,
            [self::class, 'render']
        );
    }

    /** One sentence at the top of this plugin's settings screen, and nowhere else. */
    public static function settings_line(): void
    {
        $page = class_exists('LFLISTER_View_Args') ? LFLISTER_View_Args::page() : '';
        if ($page !== 'lflister-settings' || !current_user_can('manage_woocommerce')) {
            return;
        }
        echo '<div class="notice notice-info is-dismissible"><p>';
        echo esc_html__('Several seller accounts, Promoted Listings, Best Offers, returns, pricing rules and reports come with LaFactory Lister Pro.', 'lafactory-lister-for-ebay');
        echo ' <a href="' . esc_url(self::page_url()) . '">' . esc_html__('See what it adds', 'lafactory-lister-for-ebay') . '</a>';
        echo '</p></div>';
    }

    /** @return array<int,array{0:string,1:string}> */
    private static function cards(): array
    {
        return [
            [__('Several seller accounts', 'lafactory-lister-for-ebay'), __('Run more than one eBay account per environment from the same shop.', 'lafactory-lister-for-ebay')],
            [__('Promoted Listings and promotions', 'lafactory-lister-for-ebay'), __('Campaigns with a return-on-ad-spend calculator, markdown sales and coupons.', 'lafactory-lister-for-ebay')],
            [__('AI listing tools', 'lafactory-lister-for-ebay'), __('Title and description suggestions you review before anything is sent.', 'lafactory-lister-for-ebay')],
            [__('Best Offers and returns', 'lafactory-lister-for-ebay'), __('Answer offers by rule, and handle returns from the dashboard.', 'lafactory-lister-for-ebay')],
            [__('Pricing rules and shipping rate tables', 'lafactory-lister-for-ebay'), __('Adjust eBay prices by rule, and ship with eBay rate tables.', 'lafactory-lister-for-ebay')],
            [__('Reports, feedback and product safety', 'lafactory-lister-for-ebay'), __('Sales reports, buyer feedback, and EU product safety (GPSR) details on each listing.', 'lafactory-lister-for-ebay')],
        ];
    }

    /** @return array<int,array{0:string,1:bool}> */
    private static function rows(): array
    {
        return [
            [__('Listing templates, publish, revise, end and relist', 'lafactory-lister-for-ebay'), true],
            [__('Import eBay listings and orders into WooCommerce', 'lafactory-lister-for-ebay'), true],
            [__('Two-way stock and price synchronisation', 'lafactory-lister-for-ebay'), true],
            [__('Buyer messages, category mapping, grid editor, logs', 'lafactory-lister-for-ebay'), true],
            [__('One-click eBay connection', 'lafactory-lister-for-ebay'), true],
            [__('Several seller accounts in one environment', 'lafactory-lister-for-ebay'), false],
            [__('Promoted Listings campaigns, promotions and coupons', 'lafactory-lister-for-ebay'), false],
            [__('AI title and description tools', 'lafactory-lister-for-ebay'), false],
            [__('Best Offers, returns, pricing rules, rate tables', 'lafactory-lister-for-ebay'), false],
            [__('Reports, feedback, EU product safety (GPSR)', 'lafactory-lister-for-ebay'), false],
        ];
    }

    public static function render(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Permission denied.', 'lafactory-lister-for-ebay'));
        }
        $handle = 'lflister-free-promo';
        wp_register_style($handle, false, [], LFLISTER_VERSION);
        wp_enqueue_style($handle);
        wp_add_inline_style($handle, self::css());

        $buy = self::tagged(self::STORE, 'upgrade-screen');
        echo '<div class="wrap lflister-upg">';
        echo '<h1>' . esc_html__('LaFactory Lister Pro', 'lafactory-lister-for-ebay') . '</h1>';
        echo '<p class="lflister-upg-lead">' . esc_html__('A separate plugin for shops that sell seriously on eBay. To switch, deactivate this plugin without deleting it, then install and activate Pro: it picks up your listings, templates and settings. Deleting this plugin erases its data.', 'lafactory-lister-for-ebay') . '</p>';

        echo '<div class="lflister-upg-cards">';
        foreach (self::cards() as $card) {
            echo '<div class="lflister-upg-card"><h2>' . esc_html($card[0]) . '</h2><p>' . esc_html($card[1]) . '</p></div>';
        }
        echo '</div>';

        echo '<table class="widefat striped lflister-upg-table"><thead><tr><th>' . esc_html__('Feature', 'lafactory-lister-for-ebay') . '</th><th>'
            . esc_html__('Installed', 'lafactory-lister-for-ebay') . '</th><th>' . esc_html__('Pro', 'lafactory-lister-for-ebay') . '</th></tr></thead><tbody>';
        foreach (self::rows() as $row) {
            echo '<tr><td>' . esc_html($row[0]) . '</td><td>' . ($row[1] ? '&#10003;' : '&ndash;') . '</td><td>&#10003;</td></tr>';
        }
        echo '</tbody></table>';

        echo '<p class="lflister-upg-cta"><a class="button button-primary button-hero" href="' . esc_url($buy) . '" target="_blank" rel="noopener">'
            /* translators: %s: price, for example $129 */
            . esc_html(sprintf(__('Get Pro, %s, one site', 'lafactory-lister-for-ebay'), self::PRICE)) . '</a> ';
        echo '<a class="button button-hero" href="' . esc_url(self::tagged(self::PAGE, 'upgrade-screen')) . '" target="_blank" rel="noopener">'
            . esc_html__('Read the product page', 'lafactory-lister-for-ebay') . '</a></p>';
        echo '<p class="description">' . esc_html__('Questions before buying:', 'lafactory-lister-for-ebay') . ' <a href="' . esc_url(self::tagged(self::SUPPORT, 'upgrade-screen')) . '" target="_blank" rel="noopener">lafactory.com/contact</a></p>';
        echo '</div>';
    }

    private static function css(): string
    {
        return '.lflister-upg{max-width:1100px}'
            . '.lflister-upg-lead{font-size:15px;max-width:760px}'
            . '.lflister-upg-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;margin:18px 0}'
            . '.lflister-upg-card{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:12px 16px}'
            . '.lflister-upg-card h2{font-size:14px;margin:0 0 6px}'
            . '.lflister-upg-card p{margin:0;color:#50575e}'
            . '.lflister-upg-table{max-width:760px}'
            . '.lflister-upg-table td:nth-child(n+2),.lflister-upg-table th:nth-child(n+2){text-align:center;width:90px}'
            . '.lflister-upg-cta{margin-top:20px}';
    }
}

LFLISTER_Free_Promo::boot();
