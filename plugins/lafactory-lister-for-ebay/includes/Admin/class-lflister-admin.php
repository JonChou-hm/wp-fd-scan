<?php
/**
 * Admin UI: menus, pages and assets.
 */

/*
Every lflister_action POST checks the capability and the nonce before it acts, then
redirects to its screen with an lflister_notice carrying the outcome.
*/

defined('ABSPATH') || exit;

class LFLISTER_Admin
{
    /**
     * Order IDs flagged as eBay-imported while the orders list table renders.
     * Populated by collect_ebay_order() (one entry per displayed eBay order),
     * consumed once by render_ebay_markers() in admin_footer.
     *
     * @var int[]
     */
    private static $ebay_order_ids = [];

    public static function init(): void
    {
        // Bind the core admin lifecycle hooks: menus, assets and POST handlers.
        add_action('admin_menu', [self::class, 'register_menus']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);
        add_action('admin_init', [self::class, 'handle_actions']);
        add_action('admin_init', [self::class, 'render_invoice']);

        // Support and store footer, so a merchant can reach the store and a
        // support address from their own admin: the `Plugin URI` and
        // `Author URI` headers only show on the plugin list. It goes through
        // `admin_footer_text`, the hook meant for exactly this, and only on our
        // own screens.
        add_filter('admin_footer_text', [self::class, 'render_support_footer']);

        // Check for DB updates
        LFLISTER_DB::maybe_update();

        // Dashboard widgets (WP-native meta_boxes and postboxes).
        // Separate class so the dashboard stays decoupled from the rest of admin.
        require_once LFLISTER_DIR . 'includes/Admin/class-lflister-dashboard-widgets.php';
        LFLISTER_Dashboard_Widgets::init();

        // Tag only plugin screens. The persisted client preference decides
        // whether the optional dark palette is active.
        add_filter('admin_body_class', static function ($classes) {
            $page = LFLISTER_View_Args::page();
            $is_plugin_page = strpos($page, 'lflister-') === 0;
            if (!$is_plugin_page) {
                return $classes;
            }
            $classes .= ' lflister-admin';
            return $classes;
        });

        // Consolidated admin-bar entry and AI pill.
        add_action('admin_bar_menu', [self::class, 'render_admin_bar'], 85);

        // eBay origin marker on the WooCommerce orders list, rendered BELOW the
        // order number (no extra column), in the muted WP-admin subtitle
        // style. WC esc_html's the buyer name, so HTML cannot be injected inline;
        // instead we COLLECT the eBay order IDs as the table renders (the
        // buyer-name filter fires once per displayed order, we return it untouched)
        // then decorate the rows ONCE in admin_footer - a single post-render pass,
        // no per-row scripts. Detection via order meta _lflister_imported_from_ebay = yes
        // / _lflister_ebay_order_id (set by LFLISTER_Import). Works for HPOS + legacy.
        add_filter('woocommerce_admin_order_buyer_name', [self::class, 'collect_ebay_order'], 10, 2);
        add_action('admin_footer', [self::class, 'render_ebay_markers']);

        // Document <title> on every LaFactory Lister screen.
        add_filter('admin_title', [self::class, 'filter_admin_title'], 10, 2);
    }

    /**
     * Restore the document <title> on the LaFactory Lister screens
     * registered with parent_slug = null.
     *
     * WP core builds the admin title in the admin header with
     * `get_admin_page_title()`. That helper resolves the page label by walking
     * the global `$submenu`, but only after `get_admin_page_parent()` returned a
     * non-empty parent. Pages registered via `add_submenu_page(null, ...)` land
     * in the `$submenu['']` bucket, so their parent resolves to '' and
     * get_admin_page_title() falls into the top-level `$menu` branch, finds
     * nothing, and returns an empty string. Every hidden page (Settings,
     * Templates, Policies, Tools...) would get a title with no page name at
     * all, unlike the daily pages, which are real children of lflister-dashboard.
     *
     * When core hands us an empty $title, the string it built already starts
     * with " &lsaquo; " - prepending the resolved page title reproduces the
     * exact core format without re-deriving the site name.
     *
     * @param string $admin_title Full document title built by core.
     * @param string $title       Page title core resolved (empty on a hidden page).
     * @return string
     */
    public static function filter_admin_title($admin_title, $title): string
    {
        if (trim((string)$title) !== '') {
            return (string)$admin_title;
        }

        $page = LFLISTER_View_Args::page();
        if ($page === '' || strpos($page, 'lflister-') !== 0) {
            return (string)$admin_title;
        }

        // Resolve the registered page title from the global $submenu. Index 3 is
        // the $page_title passed to add_submenu_page (index 0 is the menu label,
        // which carries the count badge markup on Listings / Orders / Messages).
        $page_title = '';
        foreach ((array)($GLOBALS['submenu'] ?? []) as $items) {
            foreach ((array)$items as $item) {
                if (isset($item[2]) && $item[2] === $page) {
                    $page_title = (string)($item[3] ?? $item[0] ?? '');
                    break 2;
                }
            }
        }

        // Fallback: a screen the current user cannot see lands in
        // $_wp_submenu_nopriv, not in $submenu. Never leave the tab nameless.
        if (trim(wp_strip_all_tags($page_title)) === '') {
            $page_title = __('LaFactory Lister', 'lafactory-lister-for-ebay');
        }

        return esc_html(wp_strip_all_tags($page_title)) . (string)$admin_title;
    }

    /**
     * Record an eBay-imported order while the orders list table renders, WITHOUT
     * touching the displayed buyer name (WC esc_html's it, so it must stay plain).
     * The buyer-name filter is the only hook that fires per displayed order in the
     * first cell; we use it purely as a per-row callback to collect IDs.
     * WC_Order::get_meta abstracts HPOS vs postmeta storage.
     *
     * @param string          $buyer
     * @param \WC_Order|mixed  $order
     * @return string
     */
    public static function collect_ebay_order($buyer, $order): string
    {
        if ($order instanceof \WC_Order) {
            $is_ebay = $order->get_meta('_lflister_imported_from_ebay') === 'yes'
                || (string) $order->get_meta('_lflister_ebay_order_id') !== '';
            if ($is_ebay) {
                self::$ebay_order_ids[] = (int) $order->get_id();
            }
        }
        return $buyer;
    }

    /**
     * Support and store footer on the plugin's own admin screens.
     *
     * It lets a merchant reach the store and a support address from their own
     * admin. `Plugin URI` and `Author URI` only ever show up on the Plugins
     * list, which is not where they are when something goes wrong.
     *
     * The mailto pre-fills the product, the installed version and the site
     * host: the three things support otherwise has to ask for on every single
     * ticket.
     *
     * Returns $text untouched on every screen that is not ours, so the
     * WordPress default ("Thank you for creating with WordPress") survives
     * elsewhere.
     */
    public static function render_support_footer($text)
    {
        $page = LFLISTER_View_Args::page();
        if (strpos($page, 'lflister-') !== 0) {
            return $text;
        }

        // The plugin name exactly as its header spells it, and the store page at
        // its canonical address.
        $product = 'LaFactory Lister';
        $store   = 'https://lafactory.com/';
        $support = 'support@lafactory.com';
        $subject = rawurlencode($product . ' ' . LFLISTER_VERSION . ' - ' . wp_parse_url(home_url(), PHP_URL_HOST));

        return sprintf(
            '<span class="lflister-admin-footer"><strong>%1$s</strong> v%2$s &nbsp;·&nbsp; '
            . '<a href="%3$s" target="_blank" rel="noopener">%4$s</a> &nbsp;·&nbsp; '
            . '<a href="mailto:%5$s?subject=%6$s">%5$s</a></span>',
            esc_html($product),
            esc_html(LFLISTER_VERSION),
            esc_url($store),
            esc_html__('Store & documentation', 'lafactory-lister-for-ebay'),
            esc_html($support),
            $subject
        );
    }

    /**
     * Decorate the orders list, once, in admin_footer: insert a muted "eBay" line
     * BELOW the order-number link of each eBay-imported row collected during the
     * table render. No-op on every other admin screen (the ID list stays empty
     * because the buyer-name filter never fires there). One pass, no per-row
     * scripts, no MutationObserver - WP admin has no DOM re-scan framework, so a
     * single post-render decoration is safe.
     */
    public static function render_ebay_markers(): void
    {
        if (empty(self::$ebay_order_ids)) {
            return;
        }
        $ids   = array_values(array_unique(array_map('intval', self::$ebay_order_ids)));
        lflister_view_script('admin-1', ['ids' => $ids, 'label' => __('eBay', 'lafactory-lister-for-ebay')]);
    }


    /**
     * Consolidated LaFactory Lister entry in the WP admin bar and separate
     * AI pill. One top-level dropdown with a status row, deep-links to the 4
     * daily destinations, and a quick-action bar; the AI pill is a sibling
     * node, not a child.
     */
    public static function render_admin_bar(WP_Admin_Bar $bar): void
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        // Only on this plugin's own screens: the admin bar of every other
        // page, front end included, is not ours to fill.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads which admin screen is open.
        $page = LFLISTER_View_Args::page();
        if (!is_admin() || strpos($page, 'lflister-') !== 0) {
            return;
        }

        // Other code may also inject a LaFactory Lister admin-bar node (an
        // assistant panel or a stale add_menu_page auto-node). Remove any
        // colliding node before adding the consolidated one, so the bar shows
        // exactly ONE LaFactory Lister entry.
        foreach ([
            'lflister-dashboard',
            'lflister-notifications',       // legacy bell
        ] as $collision) {
            $bar->remove_node($collision);
        }

        // The counts come from LFLISTER_Notifications, the single source shared
        // with the sidebar menu badge and the bell, so every surface agrees on
        // what "to ship" means.
        $snap    = LFLISTER_Notifications::snapshot();
        $err_cnt = (int)$snap['counts']['errors'];
        $ord_cnt = (int)$snap['counts']['to_ship'];
        $msg_cnt = (int)$snap['counts']['unread'];

        $badge = $snap['total'] > 0
            ? '<span class="lflister-ab-badge">' . esc_html($snap['badge']) . '</span>'
            : '';
        // An inline SVG rather than the .dashicons-store font glyph: WP core's
        // admin-bar CSS forces a white background on the dashicon wrapper
        // regardless of our overrides. A raw SVG inside a gradient-background
        // span has no such interference.
        $logo_style = 'width:20px;height:20px;border-radius:4px;'
            . 'background:linear-gradient(135deg,var(--lflister-primary,#5b8cff),var(--lflister-accent,#a78bfa));'
            . 'display:inline-flex;align-items:center;justify-content:center;margin-right:3px;';
        $store_svg = '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            . '<path d="M3 9l2-5h14l2 5"/>'
            . '<path d="M5 9v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V9"/>'
            . '<path d="M9 22V12h6v10"/>'
            . '</svg>';
        $chev_svg = '<svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="opacity:.6;margin-left:2px">'
            . '<path d="M6 9l6 6 6-6"/>'
            . '</svg>';
        $bar->add_node([
            'id'    => 'lflister-root',
            'title' => '<span class="ebay-ab-logo" style="' . esc_attr($logo_style) . '">' . $store_svg . '</span>'
                     . '<span class="ab-label">LaFactory Lister</span>'
                     . $badge
                     . $chev_svg,
            'href'  => admin_url('admin.php?page=lflister-dashboard'),
            'meta'  => ['class' => 'lflister-adminbar-root ebay-shortcut'],
        ]);

        // Status row
        $bar->add_node([
            'id' => 'lflister-ab-status', 'parent' => 'lflister-root',
            'title' => sprintf(
                /* translators: %1$d = listing errors, %2$d = orders to ship, %3$d = unread messages */
                esc_html__('%1$d errors · %2$d to ship · %3$d unread', 'lafactory-lister-for-ebay'), (int)$err_cnt, (int)$ord_cnt, (int)$msg_cnt),
            'href' => admin_url('admin.php?page=lflister-dashboard'),
        ]);

        // Deep links
        $deep = [
            ['lflister-ab-dashboard', __('Dashboard', 'lafactory-lister-for-ebay'), 'lflister-dashboard'],
            ['lflister-ab-listings',  __('Listings',  'lafactory-lister-for-ebay'), 'lflister-listings'],
            ['lflister-ab-orders',    __('Orders',    'lafactory-lister-for-ebay'), 'lflister-orders'],
            ['lflister-ab-messages',  __('Messages',  'lafactory-lister-for-ebay'), 'lflister-messages'],
        ];
        foreach ($deep as [$id, $title, $page]) {
            $bar->add_node([
                'id' => $id, 'parent' => 'lflister-root',
                'title' => esc_html($title),
                'href'  => admin_url('admin.php?page=' . $page),
            ]);
        }

        // Quick actions bar
        $bar->add_node([
            'id' => 'lflister-ab-sync', 'parent' => 'lflister-root',
            'title' => '<span class="dashicons dashicons-update"></span> ' . esc_html__('Sync now', 'lafactory-lister-for-ebay'),
            'href'  => admin_url('admin.php?page=lflister-dashboard&lflister_action=sync'),
        ]);
        $bar->add_node([
            'id' => 'lflister-ab-new', 'parent' => 'lflister-root',
            'title' => '<span class="dashicons dashicons-plus-alt2"></span> ' . esc_html__('New template', 'lafactory-lister-for-ebay'),
            'href'  => admin_url('admin.php?page=lflister-templates&action=new'),
        ]);
        $bar->add_node([
            'id' => 'lflister-ab-settings', 'parent' => 'lflister-root',
            'title' => '<span class="dashicons dashicons-admin-generic"></span> ' . esc_html__('Settings', 'lafactory-lister-for-ebay'),
            'href'  => admin_url('admin.php?page=lflister-settings'),
        ]);

    }

    public static function register_menus(): void
    {
        // Sidebar badges, counted from the real tables.
        //
        // The error, order and message counters come from LFLISTER_Notifications,
        // the same source as the admin bar and the bell.
        global $wpdb;
        $snap        = LFLISTER_Notifications::snapshot();
        $error_cnt   = (int)$snap['counts']['errors'];
        $order_cnt   = (int)$snap['counts']['to_ship'];
        $msg_cnt     = (int)$snap['counts']['unread'];
        $listing_cnt = $return_cnt = 0;
        try {
            $listing_cnt = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings WHERE status IN ('Active','active')");
        } catch (Throwable $e) {}

        $mk_badge = function(int $n, string $cls = 'update-plugins'): string {
            if ($n <= 0) return '';
            return ' <span class="' . esc_attr($cls) . ' count-' . $n . '"><span class="update-count">' . $n . '</span></span>';
        };

        $menu_label     = __('LaFactory Lister', 'lafactory-lister-for-ebay');
        $listings_label = __('Listings', 'lafactory-lister-for-ebay') . $mk_badge($listing_cnt);
        $orders_label   = __('Orders',   'lafactory-lister-for-ebay') . $mk_badge($order_cnt);
        $messages_label = __('Messages', 'lafactory-lister-for-ebay') . $mk_badge($msg_cnt);
        $returns_label  = __('Returns',  'lafactory-lister-for-ebay') . $mk_badge($return_cnt);
        if ($error_cnt > 0) {
            $menu_label .= $mk_badge($error_cnt);
        }

        add_menu_page(
            __('LaFactory Lister', 'lafactory-lister-for-ebay'),
            $menu_label,
            'manage_woocommerce',
            'lflister-dashboard',
            [self::class, 'page_dashboard'],
            'dashicons-store',
            56
        );

        // The sidebar condenses to 5 daily items (Dashboard, Listings, Orders,
        // Messages, Reports). Everything else is registered with parent=null
        // so the URL still routes (no broken links anywhere in the plugin or
        // in bookmarks), but the entry is hidden from the WP sidebar and
        // reachable through the "More..." hub.
        $daily = [
            ['lflister-dashboard', __('Dashboard', 'lafactory-lister-for-ebay'), __('Dashboard', 'lafactory-lister-for-ebay'), 'page_dashboard'],
            ['lflister-listings',  __('Listings',  'lafactory-lister-for-ebay'), $listings_label,                 'page_listings'],
            ['lflister-orders',    __('Orders',    'lafactory-lister-for-ebay'), $orders_label,                   'page_orders'],
            ['lflister-messages',  __('Messages',  'lafactory-lister-for-ebay'), $messages_label,                 'page_messages'],
        ];
        foreach ($daily as [$slug, $title, $menu_label_i, $cb]) {
            add_submenu_page('lflister-dashboard', $title, $menu_label_i,
                'manage_woocommerce', $slug, [self::class, $cb]);
        }

        // Hidden pages: parent=null keeps the URL routable without a sidebar entry.
        $hidden = [
            ['lflister-templates',  __('Templates',  'lafactory-lister-for-ebay'), 'page_templates'],
            ['lflister-products',   __('Products',   'lafactory-lister-for-ebay'), 'page_products'],
            ['lflister-import',     __('Import',     'lafactory-lister-for-ebay'), 'page_import'],
            ['lflister-sync-logs',  __('Sync Logs',  'lafactory-lister-for-ebay'), 'page_sync_logs'],
            ['lflister-policies',   __('Policies',   'lafactory-lister-for-ebay'), 'page_policies'],
            ['lflister-tools',      __('Tools',      'lafactory-lister-for-ebay'), 'page_tools'],
            ['lflister-settings',   __('Settings',   'lafactory-lister-for-ebay'), 'page_settings'],
            // Transactions log.
            ['lflister-transactions', __('Transactions', 'lafactory-lister-for-ebay'), 'page_transactions'],
            // Stock change log.
            ['lflister-stocks-log', __('Stocks Log', 'lafactory-lister-for-ebay'), 'page_stocks_log'],
            // API call log.
            ['lflister-api-log', __('API Log', 'lafactory-lister-for-ebay'), 'page_api_log'],
            // Help and documentation.
            ['lflister-help', __('Help', 'lafactory-lister-for-ebay'), 'page_help'],
            // Category map viewer.
            ['lflister-category-map', __('Category map', 'lafactory-lister-for-ebay'), 'page_category_map'],
            // Grid editor for bulk inline editing.
            ['lflister-grid', __('Grid editor', 'lafactory-lister-for-ebay'), 'page_grid'],
            // Match imported eBay items to WC products.
            ['lflister-match-products', __('Match products', 'lafactory-lister-for-ebay'), 'page_match_products'],
            // Tutorial, and the overview of the eBay sites.
            ['lflister-tutorial', __('Tutorial', 'lafactory-lister-for-ebay'), 'page_tutorial'],
            ['lflister-sites',    __('eBay Sites', 'lafactory-lister-for-ebay'), 'page_sites'],
        ];
        foreach ($hidden as [$slug, $title, $cb]) {
            self::add_hidden_page($title, 'manage_woocommerce', $slug, [self::class, $cb]);
        }


    }

    /**
     * Register a screen that routes by URL but has no sidebar entry.
     *
     * A null parent keeps `admin.php?page=<slug>` routable, keeps the hook name
     * `admin_page_<slug>` and leaves the sidebar and its highlighting untouched.
     * It also lands the page in `$submenu['']`, where get_admin_page_title()
     * never looks: the global `$title` would stay null and the admin header
     * would call strip_tags( null ), a PHP 8.1 deprecation written to
     * debug.log on every open of a hidden screen.
     *
     * `load-{$hook}` fires in admin.php before that header is included, and
     * get_admin_page_title() returns a title that is already set, so the
     * screen gets the same page title core gives a registered submenu page.
     *
     * @param string   $title      Page title, already translated.
     * @param string   $capability
     * @param string   $slug
     * @param callable $callback
     * @return string|false Hook name, as add_submenu_page() returns it.
     */
    public static function add_hidden_page(string $title, string $capability, string $slug, callable $callback)
    {
        $hook = add_submenu_page(null, $title, $title, $capability, $slug, $callback);
        if (is_string($hook) && $hook !== '') {
            add_action('load-' . $hook, static function () use ($title): void {
                if (empty($GLOBALS['title'])) {
                    $GLOBALS['title'] = $title;
                }
            });
        }
        return $hook;
    }

    /**
     * True only on the admin screens belonging to the plugin.
     *
     * The hook check covers the registered pages. The page parameter covers the
     * hidden routes with a null parent, and the redirects.
     */
    private static function is_plugin_screen(string $hook = ''): bool
    {
        if (strpos($hook, 'lflister-') !== false || strpos($hook, 'lflister_') !== false) {
            return true;
        }

        $page = LFLISTER_View_Args::page();
        return strpos($page, 'lflister-') === 0 || strpos($page, 'lflister_') === 0;
    }

    public static function enqueue_assets(string $hook): void
    {
        // The full bundle recolours the WordPress canvas. It must never leave
        // the LaFactory Lister surface.
        if (!self::is_plugin_screen($hook)) return;

        self::enqueue_base_assets();


        // Live menu badge refresh every 30s (lflister-* pages only).
        add_action('admin_footer', [self::class, 'render_menu_badge_refresh']);
    }

    /**
     * Base assets of the plugin, loaded on its own screens only.
     *
     * The assistant assets declare `lflister-admin` as a dependency. Without it,
     * WordPress raises "Doing it Wrong" notices and refuses to output them, so
     * window.lflister and window.lflisterAI would stay undefined. lflister-admin also carries
     * window.lflisterConfirm (assets/js/admin.js), which the assistant's "Clear
     * conversation" modal uses.
     *
     * Idempotent: WP already dedupes by handle, and the static flag additionally
     * avoids replaying the wp_localize_script calls if the hook fires twice.
     */
    private static function enqueue_base_assets(): void
    {
        static $done = false;
        if ($done) return;
        $done = true;

        wp_enqueue_style('lflister-tokens', LFLISTER_URL . 'assets/css/tokens.css', [], LFLISTER_VERSION);
        // charter-baseline tokenises the native WP elements (.wrap,
        // .form-table, .button, .notice, inputs) for the legacy views. Loaded
        // AFTER tokens and BEFORE admin.css so a targeted v2 override in
        // admin.css can still win.
        wp_enqueue_style('lflister-charter-baseline', LFLISTER_URL . 'assets/css/v2/charter-baseline.css', ['lflister-tokens'], LFLISTER_VERSION);
        wp_enqueue_style('lflister-admin', LFLISTER_URL . 'assets/css/admin.css', ['lflister-tokens', 'lflister-charter-baseline'], LFLISTER_VERSION);
        wp_enqueue_style('lflister-views', LFLISTER_URL . 'assets/css/views.css', ['lflister-admin'], LFLISTER_VERSION);
        wp_enqueue_script('lflister-admin', LFLISTER_URL . 'assets/js/admin.js', ['jquery'], LFLISTER_VERSION, true);

        wp_localize_script('lflister-admin', 'lflister', [
            'ajax_url'  => admin_url('admin-ajax.php'),
            'admin_url' => admin_url(),
            'nonce'     => wp_create_nonce('lflister_nonce'),
            'version'   => LFLISTER_VERSION,
            'i18n'      => [
                'confirm_delete'  => __('Are you sure?', 'lafactory-lister-for-ebay'),
                'confirm_end_listing'  => __('End this listing on eBay? It stops selling right away. You can publish the product again later.', 'lafactory-lister-for-ebay'),
                'confirm_end_listings' => __('End the selected listings on eBay? They stop selling right away. You can publish the products again later.', 'lafactory-lister-for-ebay'),
                'export_success'  => __('Products exported successfully', 'lafactory-lister-for-ebay'),
                'export_error'    => __('Export failed', 'lafactory-lister-for-ebay'),
                'syncing'         => __('Syncing...', 'lafactory-lister-for-ebay'),
                'sync_done'       => __('Sync complete', 'lafactory-lister-for-ebay'),
                // A failure must be readable, not guessed at.
                'sync_failed'     => __('The sync did not run. Nothing was changed on eBay.', 'lafactory-lister-for-ebay'),
                'manual_sync_title'       => __('Synchronize selected products and eBay listings', 'lafactory-lister-for-ebay'),
                'manual_sync_intro'       => __('Choose one eBay account and the products to synchronize. No local or eBay listing is changed before you confirm this selection.', 'lafactory-lister-for-ebay'),
                'manual_sync_intro_confirmation' => __('Review the exact account, environment, products and eBay listings below. Synchronization starts only after your final confirmation.', 'lafactory-lister-for-ebay'),
                'manual_sync_intro_running' => __('Synchronization is running for the confirmed scope. Keep this window open until the result appears.', 'lafactory-lister-for-ebay'),
                'manual_sync_intro_result' => __('Review the outcome for the confirmed scope. You can close this window when finished.', 'lafactory-lister-for-ebay'),
                'manual_sync_account'     => __('eBay account', 'lafactory-lister-for-ebay'),
                'manual_sync_products'    => __('Products to synchronize', 'lafactory-lister-for-ebay'),
                'manual_sync_search'      => __('Search products', 'lafactory-lister-for-ebay'),
                'manual_sync_select_all'  => __('Select all visible products', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of selected products */
                'manual_sync_selected'    => __('%d product(s) selected', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of selected eBay listings */
                'manual_sync_reconcile_selected' => __('%d eBay listing(s) selected', 'lafactory-lister-for-ebay'),
                'manual_sync_sandbox'     => __('Sandbox account selected. No Production listing is in this scope.', 'lafactory-lister-for-ebay'),
                'manual_sync_production'  => __('Production account selected. Confirmed products are real eBay listings.', 'lafactory-lister-for-ebay'),
                'manual_sync_no_account'  => __('No eBay account is connected. Connect one before starting a synchronization.', 'lafactory-lister-for-ebay'),
                'manual_sync_empty'       => __('No active product is available for this account.', 'lafactory-lister-for-ebay'),
                'manual_sync_loading'     => __('Loading the available products...', 'lafactory-lister-for-ebay'),
                'manual_sync_cancel'      => __('Cancel', 'lafactory-lister-for-ebay'),
                'manual_sync_confirm'     => __('Confirm synchronization', 'lafactory-lister-for-ebay'),
                'manual_sync_close'       => __('Close', 'lafactory-lister-for-ebay'),
                'manual_sync_running'     => __('Synchronizing the confirmed scope...', 'lafactory-lister-for-ebay'),
                /* translators: %s: quantity, or the word for unmanaged stock */
                'manual_sync_qty'         => __('Qty: %s', 'lafactory-lister-for-ebay'),
                'manual_sync_unmanaged'   => __('unmanaged', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of eBay listings */
                'manual_sync_listings'    => __('Listings: %d', 'lafactory-lister-for-ebay'),
                'manual_sync_sequence'          => __('Synchronization sequence', 'lafactory-lister-for-ebay'),
                'manual_sync_step_selection'     => __('1. Selection', 'lafactory-lister-for-ebay'),
                'manual_sync_step_confirmation'  => __('2. Confirmation', 'lafactory-lister-for-ebay'),
                'manual_sync_step_running'       => __('3. Synchronization', 'lafactory-lister-for-ebay'),
                'manual_sync_step_result'        => __('4. Result', 'lafactory-lister-for-ebay'),
                'manual_sync_continue'           => __('Continue', 'lafactory-lister-for-ebay'),
                'manual_sync_back'               => __('Back', 'lafactory-lister-for-ebay'),
                'manual_sync_reconcile_title'    => __('Listings found on eBay to recover locally', 'lafactory-lister-for-ebay'),
                'manual_sync_reconcile_loading'  => __('Checking eBay for post-hoc differences...', 'lafactory-lister-for-ebay'),
                'manual_sync_reconcile_retry'    => __('Retry the eBay check', 'lafactory-lister-for-ebay'),
                'manual_sync_reconcile_unavailable' => __('The eBay reconciliation preview could not be loaded.', 'lafactory-lister-for-ebay'),
                'manual_sync_reconcile_empty'    => __('No missing or locally ended listing was found on eBay.', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of recoverable eBay listings */
                'manual_sync_reconcile_found'    => __('%d recoverable listing(s) found. Nothing is selected automatically.', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of eBay listings without a product and template mapping */
                'manual_sync_reconcile_blocked'  => __('%d listing(s) require a product and template mapping before recovery.', 'lafactory-lister-for-ebay'),
                'manual_sync_reconcile_blocked_reason' => __('Product or template mapping is missing.', 'lafactory-lister-for-ebay'),
                'manual_sync_reconcile_reactivate' => __('reactivate the local mirror', 'lafactory-lister-for-ebay'),
                'manual_sync_reconcile_insert'   => __('create the local mirror', 'lafactory-lister-for-ebay'),
                /* translators: %1$d: number of listings to recover, %2$s: their eBay item IDs */
                'manual_sync_reconcile_summary'  => __('Recover %1$d listing(s) from eBay: %2$s', 'lafactory-lister-for-ebay'),
                /* translators: %1$d: listings inserted, %2$d: listings reactivated, %3$d: listings already synchronized, %4$d: listings left unresolved */
                'manual_sync_reconcile_done'     => __('Reconciliation: %1$d inserted, %2$d reactivated, %3$d already synchronized, %4$d unresolved.', 'lafactory-lister-for-ebay'),
                /* translators: %d: WooCommerce product ID */
                'manual_sync_product_ref'        => __('Product #%d', 'lafactory-lister-for-ebay'),
                /* translators: %s: eBay item ID */
                'manual_sync_item_ref'           => __('ItemID %s', 'lafactory-lister-for-ebay'),
                /* translators: %s: eBay item ID */
                'manual_sync_item_title'         => __('eBay listing %s', 'lafactory-lister-for-ebay'),
                'manual_sync_environment_sandbox' => __('Sandbox', 'lafactory-lister-for-ebay'),
                'manual_sync_environment_production' => __('Production', 'lafactory-lister-for-ebay'),
                'theme_light_mode' => __('Light mode', 'lafactory-lister-for-ebay'),
                'theme_dark_mode'  => __('Dark mode', 'lafactory-lister-for-ebay'),
                'theme_toggle'     => __('Switch between light and dark mode', 'lafactory-lister-for-ebay'),
                'loading'         => __('Loading...', 'lafactory-lister-for-ebay'),
                'exporting'       => __('Exporting...', 'lafactory-lister-for-ebay'),
                'select_products_first' => __('Select products first.', 'lafactory-lister-for-ebay'),
                /* translators: %d: HTTP status code of the failed request */
                'request_failed'  => __('The request failed (HTTP %d). Reload the page and try again.', 'lafactory-lister-for-ebay'),
                'price_updated'   => __('Price updated', 'lafactory-lister-for-ebay'),
                'relisting'       => __('Relisting...', 'lafactory-lister-for-ebay'),
                'relisted'        => __('Product relisted on eBay', 'lafactory-lister-for-ebay'),
                // Translated here: the badge shows on every page of the plugin.
                'unsaved_changes' => __('Unsaved changes', 'lafactory-lister-for-ebay'),
                'leave_unsaved'   => __('You have unsaved changes. Leave page?', 'lafactory-lister-for-ebay'),
                // Button label during the import.
                'importing'       => __('Importing...', 'lafactory-lister-for-ebay'),
                'unknown_error' => __('No reason was returned.', 'lafactory-lister-for-ebay'),
                'clean_logs_body' => lflister_js_text(__('Delete the log entries older than 30 days?', 'lafactory-lister-for-ebay')),
                'clean_logs_title' => lflister_js_text(__('Clean old logs', 'lafactory-lister-for-ebay')),
                'delete' => lflister_js_text(__('Delete', 'lafactory-lister-for-ebay')),
                'cleaning' => __('Cleaning...', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of log entries */
                'logs_cleaned' => __('Old log entries deleted: %d', 'lafactory-lister-for-ebay'),
                'running' => __('Running...', 'lafactory-lister-for-ebay'),
                'done' => __('Done.', 'lafactory-lister-for-ebay'),
                'failed' => __('The action failed.', 'lafactory-lister-for-ebay'),
                'copied' => lflister_js_text(__('Copied!', 'lafactory-lister-for-ebay')),
                'copy' => lflister_js_text(__('Copy', 'lafactory-lister-for-ebay')),
                'autorefresh_on' => __('Auto-refresh on: the log reloads every 15 seconds.', 'lafactory-lister-for-ebay'),
                'autorefresh_off' => __('Auto-refresh off.', 'lafactory-lister-for-ebay'),
                'policy_delete_body' => lflister_js_text(__('Delete this policy on eBay? This cannot be undone.', 'lafactory-lister-for-ebay')),
                'policy_delete_title' => lflister_js_text(__('Delete policy', 'lafactory-lister-for-ebay')),
                'policy_deleted' => __('Policy deleted.', 'lafactory-lister-for-ebay'),
                'publishing' => __('Publishing...', 'lafactory-lister-for-ebay'),
                'stop_template_confirm' => lflister_js_text(__('Stop selling on this template? Every listing still online will be ended on eBay, and nothing will be published from it until you resume.', 'lafactory-lister-for-ebay')),
                'publish_anyway_title' => lflister_js_text(__('Publish anyway?', 'lafactory-lister-for-ebay')),
                'publish_anyway' => lflister_js_text(__('Publish anyway', 'lafactory-lister-for-ebay')),
                /* translators: %d: number of products */
                'exported_count' => __('Exported: %d', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of products */
                'refused_count' => __('Refused: %d', 'lafactory-lister-for-ebay'),
                'published_badge' => __('Published', 'lafactory-lister-for-ebay'),
                'published_one' => __('Product published to eBay.', 'lafactory-lister-for-ebay'),
                'refused_badge' => __('Refused', 'lafactory-lister-for-ebay'),
                'stop_title' => lflister_js_text(__('Stop selling', 'lafactory-lister-for-ebay')),
                'stop_button' => lflister_js_text(__('Stop and end listings', 'lafactory-lister-for-ebay')),
                'stopping' => __('Stopping...', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of listings */
                'template_stopped' => __('Template stopped. Listings ended: %d', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of listings */
                'end_failed_count' => __('Not ended: %d', 'lafactory-lister-for-ebay'),
                'resuming' => __('Resuming...', 'lafactory-lister-for-ebay'),
                'selling_resumed' => __('Selling resumed. No listing was republished: publish them when you are ready.', 'lafactory-lister-for-ebay'),
                'end_listings_title' => lflister_js_text(__('End listings', 'lafactory-lister-for-ebay')),
                'end_listing_title' => lflister_js_text(__('End listing', 'lafactory-lister-for-ebay')),
                'end_button' => lflister_js_text(__('End', 'lafactory-lister-for-ebay')),
                'listings_ended' => __('Listings ended.', 'lafactory-lister-for-ebay'),
                'listing_ended' => __('Listing ended.', 'lafactory-lister-for-ebay'),
                'unassign_body' => lflister_js_text(__('Remove this product from the template? Its eBay listing, if any, stays online.', 'lafactory-lister-for-ebay')),
                'unassign_title' => lflister_js_text(__('Remove from template', 'lafactory-lister-for-ebay')),
                'unassign_button' => lflister_js_text(__('Remove', 'lafactory-lister-for-ebay')),
                /* translators: %s: product SKU */
                'sku_label' => __('SKU: %s', 'lafactory-lister-for-ebay'),
                'click_to_remove' => __('Click to remove', 'lafactory-lister-for-ebay'),
                'assigning' => __('Assigning...', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of products */
                'assigned_count' => __('Products assigned: %d', 'lafactory-lister-for-ebay'),
                'reply_empty' => __('The message cannot be empty.', 'lafactory-lister-for-ebay'),
                'sending' => __('Sending...', 'lafactory-lister-for-ebay'),
                'reply_sent' => __('Reply sent.', 'lafactory-lister-for-ebay'),
                'reply_to' => __('To:', 'lafactory-lister-for-ebay'),
                'import_no_account' => __('Select an eBay account before importing orders.', 'lafactory-lister-for-ebay'),
                'import_finished' => __('Import finished.', 'lafactory-lister-for-ebay'),
                'import_failed' => __('The import failed.', 'lafactory-lister-for-ebay'),
                /* translators: 1: eBay order ID, 2: cancellation reason */
                'cancel_body' => lflister_js_text(__('eBay will cancel order %1$s for the buyer, reason: %2$s. This cannot be undone.', 'lafactory-lister-for-ebay')),
                'cancel_defect' => lflister_js_text(__('This reason leaves a defect on your seller record.', 'lafactory-lister-for-ebay')),
                'cancel_title' => lflister_js_text(__('Cancel order', 'lafactory-lister-for-ebay')),
                'cancel_confirm' => lflister_js_text(__('Cancel on eBay', 'lafactory-lister-for-ebay')),
                'keep_order' => lflister_js_text(__('Keep order', 'lafactory-lister-for-ebay')),
                'order_cancelled' => __('Order cancelled.', 'lafactory-lister-for-ebay'),
                /* translators: %s: reason returned by eBay */
                'cancel_failed' => __('The cancellation failed: %s', 'lafactory-lister-for-ebay'),
                /* translators: %s: tracking number */
                'shipped_tracking' => __('Marked as shipped. Tracking: %s', 'lafactory-lister-for-ebay'),
                'shipped_done' => __('Marked as shipped.', 'lafactory-lister-for-ebay'),
                'shipped_badge' => __('Shipped', 'lafactory-lister-for-ebay'),
                /* translators: %s: reason returned by eBay */
                'ship_failed' => __('The order could not be marked as shipped: %s', 'lafactory-lister-for-ebay'),
                'refund_invalid' => __('Invalid amount.', 'lafactory-lister-for-ebay'),
                /* translators: %s: order total with currency */
                'refund_too_high' => __('The amount is higher than the order total (%s).', 'lafactory-lister-for-ebay'),
                /* translators: %s: order total with currency */
                'refund_full' => __('%s (full order)', 'lafactory-lister-for-ebay'),
                /* translators: 1: amount with currency, 2: eBay order ID */
                'refund_body' => lflister_js_text(__('eBay will refund the buyer %1$s on order %2$s. The money leaves your seller account immediately and this cannot be undone.', 'lafactory-lister-for-ebay')),
                'refund_title' => lflister_js_text(__('Refund order', 'lafactory-lister-for-ebay')),
                /* translators: %s: amount with currency */
                'refund_button' => lflister_js_text(__('Refund %s', 'lafactory-lister-for-ebay')),
                'keep_money' => lflister_js_text(__('Keep the money', 'lafactory-lister-for-ebay')),
                /* translators: %s: amount with currency */
                'refund_issued' => __('Refund issued: %s', 'lafactory-lister-for-ebay'),
                /* translators: %s: reason returned by eBay */
                'refund_failed' => __('The refund failed: %s', 'lafactory-lister-for-ebay'),
                // Messages of admin.js (lflT).
                'action_not_sent'     => __('Action not sent', 'lafactory-lister-for-ebay'),
                'confirm_box_missing' => __('The LaFactory Lister confirmation box could not open on this page, so nothing was sent to eBay. Reload the page and try again.', 'lafactory-lister-for-ebay'),
                'toast_region'        => __('LaFactory Lister notifications', 'lafactory-lister-for-ebay'),
                'dismiss'             => __('Dismiss', 'lafactory-lister-for-ebay'),
                'testing'             => __('Testing...', 'lafactory-lister-for-ebay'),
                /* translators: %s: eBay environment, production or sandbox */
                'connected_mode'      => __('Connected: %s', 'lafactory-lister-for-ebay'),
                'connection_failed'   => __('Connection failed', 'lafactory-lister-for-ebay'),
                'stock_push_failed'   => __('The stock push to eBay failed.', 'lafactory-lister-for-ebay'),
                'stock_push_partial'  => __('The stock push was only partly accepted by eBay.', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of categories */
                'categories_synced'   => __('Synced %d categories', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of shipping services */
                'shipping_synced'     => __('Synced %d shipping services', 'lafactory-lister-for-ebay'),
                'cat_sync_failed'     => __('The category sync failed and eBay gave no reason.', 'lafactory-lister-for-ebay'),
                'ship_sync_failed'    => __('The shipping services sync failed and eBay gave no reason.', 'lafactory-lister-for-ebay'),
                'downloading'         => __('Downloading...', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of categories */
                'categories_downloaded' => __('Downloaded %d categories. You can search now.', 'lafactory-lister-for-ebay'),
                'cat_download_failed' => __('The category download failed.', 'lafactory-lister-for-ebay'),
                /* translators: %d: page number */
                'fetching_page'       => __('Fetching page %d...', 'lafactory-lister-for-ebay'),
                'fetch_failed'        => __('The fetch failed and eBay gave no reason.', 'lafactory-lister-for-ebay'),
                /* translators: 1: items queued, 2: pages read */
                'queued_before'       => __('%1$d item(s) were queued before, from %2$d page(s)', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of listings */
                'queue_summary'       => __('Queued: %d active listing(s)', 'lafactory-lister-for-ebay'),
                /* translators: %s: eBay seller ID */
                'queue_account'       => __('account: %s', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of pages */
                'queue_pages'         => __('%d page(s) read', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of listings */
                'queue_linked'        => __('%d already linked to a product', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of listings */
                'queue_inactive'      => __('%d not active on eBay, skipped', 'lafactory-lister-for-ebay'),
                /* translators: %s: error messages from eBay */
                'queue_errors'        => __('Errors: %s', 'lafactory-lister-for-ebay'),
                'processing'          => __('Processing...', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of products */
                'queue_created'       => __('Created: %d new product(s)', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of products */
                'queue_present'       => __('%d already in WooCommerce', 'lafactory-lister-for-ebay'),
                'import_failed_noreason' => __('The import failed and no reason was returned.', 'lafactory-lister-for-ebay'),
                'checking'            => __('Checking...', 'lafactory-lister-for-ebay'),
                'no_issues'           => __('No issues found', 'lafactory-lister-for-ebay'),
                'check_failed'        => __('The check did not run.', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of listings */
                'audit_found'         => __('Listings to review: %d', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of listings left out */
                'audit_more'          => __('Only the first 50 are listed. Not listed: %d.', 'lafactory-lister-for-ebay'),
                'audit_col_product'   => __('Product', 'lafactory-lister-for-ebay'),
                'audit_col_item'      => __('eBay item', 'lafactory-lister-for-ebay'),
                'audit_col_issue'     => __('Issue', 'lafactory-lister-for-ebay'),
                'archive_body'        => __('Archive all ended listings?', 'lafactory-lister-for-ebay'),
                'archive_title'       => __('Archive ended listings', 'lafactory-lister-for-ebay'),
                'archive_button'      => __('Archive', 'lafactory-lister-for-ebay'),
                'archiving'           => __('Archiving...', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of listings */
                'archived_count'      => __('Ended listings archived: %d', 'lafactory-lister-for-ebay'),
                'archive_failed'      => __('The ended listings were not archived.', 'lafactory-lister-for-ebay'),
                'clone_body'          => __('Duplicate this template?', 'lafactory-lister-for-ebay'),
                'clone_title'         => __('Duplicate template', 'lafactory-lister-for-ebay'),
                'clone_button'        => __('Duplicate', 'lafactory-lister-for-ebay'),
                'cloning'             => __('Duplicating...', 'lafactory-lister-for-ebay'),
                'cloned'              => __('Template duplicated', 'lafactory-lister-for-ebay'),
                'clone_failed'        => __('The template was not duplicated.', 'lafactory-lister-for-ebay'),
                'tpl_bulk_select'     => __('Select templates and an action first.', 'lafactory-lister-for-ebay'),
                'bulk_failed'         => __('The bulk action failed.', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of listings */
                'tpl_published'       => __('Published: %d', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of products */
                'tpl_refused'         => __('Refused: %d', 'lafactory-lister-for-ebay'),
                /* translators: 1: templates, 2: listings */
                'tpl_stopped'         => __('%1$d template(s) stopped, %2$d listing(s) ended', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of templates */
                'tpl_updated'         => __('Templates updated: %d', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of templates */
                'tpl_delete_body'     => __('Delete %d template(s)? This cannot be undone.', 'lafactory-lister-for-ebay'),
                'tpl_delete_title'    => __('Delete templates', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of templates */
                'tpl_stop_body'       => __('Stop selling on %d template(s)? Every listing still online will be ended on eBay, and nothing will be published from them until you resume.', 'lafactory-lister-for-ebay'),
                'tpl_stop_title'      => __('Stop selling', 'lafactory-lister-for-ebay'),
                'tpl_stop_button'     => __('Stop and end listings', 'lafactory-lister-for-ebay'),
                /* translators: %d: number of templates */
                'tpl_publish_body'    => __('Publish every assigned product of %d template(s)? eBay listings cost insertion fees.', 'lafactory-lister-for-ebay'),
                'tpl_publish_title'   => __('Publish all products', 'lafactory-lister-for-ebay'),
                'publish'             => __('Publish', 'lafactory-lister-for-ebay'),
                'lock_on'             => __('Listing locked: the automatic sync leaves it alone.', 'lafactory-lister-for-ebay'),
                'lock_off'            => __('Listing unlocked: the automatic sync updates it again.', 'lafactory-lister-for-ebay'),
                'lock_failed'         => __('The lock was not changed.', 'lafactory-lister-for-ebay'),
                'save'                => __('Save', 'lafactory-lister-for-ebay'),
                'cancel'              => __('Cancel', 'lafactory-lister-for-ebay'),
                'price_invalid'       => __('Enter a price above zero.', 'lafactory-lister-for-ebay'),
                /* translators: %s: price with its currency */
                'price_updated_to'    => __('Price updated to %s', 'lafactory-lister-for-ebay'),
                'update_failed'       => __('The update failed.', 'lafactory-lister-for-ebay'),
                'qty_confirmed'       => __('Quantity confirmed by eBay', 'lafactory-lister-for-ebay'),
                'qty_zero_body'       => __('Set this listing stock to zero on eBay? This ends its availability.', 'lafactory-lister-for-ebay'),
                'qty_zero_title'      => __('Confirm zero stock', 'lafactory-lister-for-ebay'),
                'qty_zero_button'     => __('Set stock to zero', 'lafactory-lister-for-ebay'),
                'qty_partial'         => __('eBay accepted the change, but the local copy still has to be reconciled.', 'lafactory-lister-for-ebay'),
                'qty_invalid'         => __('Enter a whole quantity, 0 or more.', 'lafactory-lister-for-ebay'),
                'confirm_title'       => __('Are you sure?', 'lafactory-lister-for-ebay'),
                'confirm'             => __('Confirm', 'lafactory-lister-for-ebay'),
                'prompt_title'        => __('Enter a value', 'lafactory-lister-for-ebay'),
                'ok'                  => __('OK', 'lafactory-lister-for-ebay'),
                'no_results'          => __('No results found', 'lafactory-lister-for-ebay'),
                /* translators: %s: the copied text */
                'copied_value'        => __('Copied: %s', 'lafactory-lister-for-ebay'),
                'copy_failed'         => __('The browser refused to copy.', 'lafactory-lister-for-ebay'),
                'tracking_copied'     => __('Tracking number copied', 'lafactory-lister-for-ebay'),
                'visible_columns'     => __('Visible columns', 'lafactory-lister-for-ebay'),
                'config_exported'     => __('Settings exported', 'lafactory-lister-for-ebay'),
                'export_failed'       => __('The export failed.', 'lafactory-lister-for-ebay'),
                'invalid_json'        => __('This file is not valid JSON.', 'lafactory-lister-for-ebay'),
                'config_imported'     => __('Settings imported, reloading...', 'lafactory-lister-for-ebay'),
                'import_failed_plain' => __('The import failed.', 'lafactory-lister-for-ebay'),
                /* translators: %s: name of the WooCommerce product */
                'linked_to'           => __('Linked: %s', 'lafactory-lister-for-ebay'),
                'link_failed'         => __('The listing was not linked.', 'lafactory-lister-for-ebay'),
                'diag_exported'       => __('Diagnostics exported', 'lafactory-lister-for-ebay'),
                // Keyboard shortcuts dialog.
                'close'            => __('Close', 'lafactory-lister-for-ebay'),
                'sc_title'         => __('Keyboard shortcuts', 'lafactory-lister-for-ebay'),
                'sc_show'          => __('Show this list', 'lafactory-lister-for-ebay'),
                'sc_close'         => __('Close the open dialog', 'lafactory-lister-for-ebay'),
                'sc_save'          => __('Save the form being edited', 'lafactory-lister-for-ebay'),
                'sc_palette'       => __('Open the command palette', 'lafactory-lister-for-ebay'),
                /* translators: %s: name of an admin page, such as "Orders" */
                'sc_go'            => __('Go to %s', 'lafactory-lister-for-ebay'),
                'nav_dashboard'    => __('Dashboard', 'lafactory-lister-for-ebay'),
                'nav_listings'     => __('Listings', 'lafactory-lister-for-ebay'),
                'nav_templates'    => __('Templates', 'lafactory-lister-for-ebay'),
                'nav_products'     => __('Products', 'lafactory-lister-for-ebay'),
                'nav_orders'       => __('Orders', 'lafactory-lister-for-ebay'),
                'nav_messages'     => __('Messages', 'lafactory-lister-for-ebay'),
                'nav_settings'     => __('Settings', 'lafactory-lister-for-ebay'),
            ],
        ]);

        // The bell panel reads this server payload, and nothing else: its
        // notifications and its badge come from LFLISTER_Notifications, never from
        // hard-coded samples or from localStorage, which every install on the
        // same origin shares.
        wp_localize_script('lflister-admin', 'LFLISTER_NOTIF', LFLISTER_Notifications::js_payload());

        // Exposes a global `lflisterAdminConfig` object carrying the REST nonce.
        // Without it, /wp-json/lflister/v1/* answers 403 (the v2 submodules each have
        // their own nonce but there is no global object).
        wp_localize_script('lflister-admin', 'lflisterAdminConfig', [
            'rest_root' => esc_url_raw(rest_url()),
            'rest_url'  => esc_url_raw(rest_url('lflister/v1/')),
            'nonce'     => wp_create_nonce('wp_rest'),
            'version'   => LFLISTER_VERSION,
        ]);
    }

    /**
     * Periodic badge refresh, every 30 s.
     *
     * It reads `lflister_notif_snapshot`, that is LFLISTER_Notifications, the same source
     * as the badges the server renders, and updates in one gesture the three
     * surfaces that must agree: the chip of the top-level menu, the admin bar
     * badge and the bell badge.
     *
     * It never touches the submenu badges: the "Listings" badge carries the
     * number of ACTIVE listings, and the orders and messages badges are not
     * about errors at all.
     */
    public static function render_menu_badge_refresh(): void
    {
        if (!current_user_can('manage_woocommerce')) return;
        $nonce = wp_create_nonce('lflister_nonce');
        $ajax  = admin_url('admin-ajax.php');
        ?>
        <?php lflister_view_script('admin-2', [
    'v0' => $ajax,
    'v1' => $nonce,
]); ?>
        <?php
    }

    /**
     * Sends the browser to eBay's consent screen, the one off-site address
     * this plugin redirects to. wp_safe_redirect() accepts the two eBay
     * sign-in hosts for this call only; any other address, including the
     * settings URL get_auth_url() returns on failure, is followed only when it
     * belongs to this site.
     */
    private static function redirect_to_ebay_consent(string $url): void
    {
        $allow = static function (array $hosts): array {
            $hosts[] = 'auth.ebay.com';
            $hosts[] = 'auth.sandbox.ebay.com';
            return $hosts;
        };
        add_filter('allowed_redirect_hosts', $allow);
        wp_safe_redirect($url, 302, 'LaFactory Lister');
        remove_filter('allowed_redirect_hosts', $allow);
        exit;
    }

    /**
     * The named fields of the current form POST, unslashed. Each value is
     * sanitized by the save routine that owns the key (LFLISTER_Settings and
     * LFLISTER_Templates), by its kind: text, number, Y/N or HTML. Called by
     * handle_actions() after current_user_can() and check_admin_referer().
     *
     * @param string[] $keys
     */
    private static function posted_subset(array $keys, array $rich = [], array $multiline = []): array
    {
        // The form nonce is checked here as well, so this reader never runs
        // on a request handle_actions() has not verified.
        check_admin_referer('lflister_admin_action');
        $data = [];
        foreach ($keys as $key) {
            if (!isset($_POST[$key])) {
                continue;
            }
            // Each field is read with the sanitizer its save routine applies,
            // so the stored value is the same and nothing is read raw.
            if (is_array($_POST[$key])) {
                $data[$key] = map_deep(wp_unslash($_POST[$key]), 'sanitize_text_field');
            } elseif (in_array($key, $rich, true)) {
                $data[$key] = wp_kses_post(wp_unslash((string) $_POST[$key]));
            } elseif (in_array($key, $multiline, true)) {
                $data[$key] = sanitize_textarea_field(wp_unslash((string) $_POST[$key]));
            } else {
                $data[$key] = sanitize_text_field(wp_unslash((string) $_POST[$key]));
            }
        }
        return $data;
    }

    /**
     * GET fallback of the Connect eBay button: a link signed with its own
     * nonce. Nothing happens unless the nonce verifies and the user can
     * manage the shop.
     */
    private static function maybe_oauth_connect_get(): void
    {
        if (!isset($_GET['_wpnonce'])) {
            return;
        }
        $nonce = sanitize_text_field(wp_unslash((string) $_GET['_wpnonce']));
        if (!wp_verify_nonce($nonce, 'lflister_oauth_connect_get')) {
            return;
        }
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        if (LFLISTER_View_Args::key('lflister_action') !== 'oauth_connect_get') {
            return;
        }
        lflister_log('[LaFactory Lister WC] handle_actions(): oauth_connect_get fallback fired user=' . get_current_user_id());
        self::redirect_to_ebay_consent(LFLISTER_OAuth::get_auth_url());
    }

    /**
     * Handle admin POST actions (form submissions).
     *
     * No gate fails silently, otherwise a button such as "Connect eBay Account"
     * would read as "the button does nothing":
     * every incoming POST action is logged with user, capability and
     *     referer;
     * a failed gate calls wp_die() with a back_link, so the user sees
     *     exactly which gate failed (capability or nonce);
     * a GET fallback, the nonced anchor `?lflister_action=oauth_connect_get`,
     *     starts OAuth when something on the client side eats the form
     *     submission (browser extension, jQuery error in another component,
     *     sticky topbar covering the button, etc.).
     */
    public static function handle_actions(): void
    {
        // The return from eBay's consent screen lands on the Settings screen
        // with the `state` it was given. It is handled here, on admin_init,
        // because it ends in a redirect, which must leave before the admin
        // header is printed. handle_callback() reads nothing else before it
        // has verified the one-time flow record that `state` names.
        if (LFLISTER_View_Args::page() === 'lflister-settings' && current_user_can('manage_woocommerce')) {
            LFLISTER_OAuth::handle_callback();
        }

        // POST-driven entry (the form path)
        if (empty($_POST['lflister_action'])) {
            // GET fallback for oauth_connect, nonce-protected.
            // The anchor lives next to the form button in views/settings.php.
            self::maybe_oauth_connect_get();
            return;
        }

        $action = sanitize_text_field(wp_unslash((string)$_POST['lflister_action']));

        // Log every incoming POST action, BEFORE the gates, so a failure shows
        // which gate stopped the user.
        lflister_log(sprintf(
            '[LaFactory Lister WC] handle_actions(): action=%s user=%d cap_woo=%s referer=%s',
            $action,
            get_current_user_id(),
            current_user_can('manage_woocommerce') ? '1' : '0',
            (string)wp_get_referer()
        ));

        if (!current_user_can('manage_woocommerce')) {
            // Loud failure: a silent return would re-render the page, and the
            // user would conclude "the button does nothing".
            wp_die(
                esc_html__(
                    'You need the manage_woocommerce capability to perform this action. Make sure WooCommerce is active and that your account has the Shop Manager or Administrator role, then retry.',
                    'lafactory-lister-for-ebay'
                ),
                esc_html__('LaFactory Lister - insufficient permissions', 'lafactory-lister-for-ebay'),
                ['response' => 403, 'back_link' => true]
            );
        }
        // check_admin_referer wp_dies internally on hard mismatch; we keep
        // an explicit guard for the soft (return-zero) path.
        if (!check_admin_referer('lflister_admin_action')) {
            wp_die(
                esc_html__('Security check failed (nonce mismatch or expired). Reload the page and try again.', 'lafactory-lister-for-ebay'),
                esc_html__('LaFactory Lister - nonce mismatch', 'lafactory-lister-for-ebay'),
                ['response' => 403, 'back_link' => true]
            );
        }

        switch ($action) {
            case 'save_settings':
                LFLISTER_Settings::save_from_post(self::posted_subset(LFLISTER_Settings::posted_keys()));
                // Read by the "Saved ... ago" line of the credentials card.
                update_option('lflister_settings_api_saved_ts', time(), false);
                $tab = LFLISTER_View_Args::key('tab');
                $redirect = 'admin.php?page=lflister-settings' . ($tab ? '&tab=' . $tab : '') . '&lflister_notice=saved';
                wp_safe_redirect(admin_url($redirect));
                exit;

            case 'save_template':
                $template_id = absint($_POST['template_id'] ?? 0);
                $id = LFLISTER_Templates::save(self::posted_subset(
                    LFLISTER_Templates::field_names(),
                    LFLISTER_Templates::rich_text_fields(),
                    ['hazmat_pictograms', 'hazmat_statements']
                ), $template_id);
                if ($id <= 0) {
                    // A refused save goes back to the editor with a failure
                    // notice, never to a success notice on an empty editor.
                    $back = $template_id > 0
                        ? 'admin.php?page=lflister-templates&action=edit&id=' . $template_id . '&lflister_notice=save_failed'
                        : 'admin.php?page=lflister-templates&action=new&lflister_notice=save_failed';
                    wp_safe_redirect(admin_url($back));
                    exit;
                }
                wp_safe_redirect(admin_url('admin.php?page=lflister-templates&action=edit&id=' . $id . '&lflister_notice=saved'));
                exit;

            case 'delete_template':
                $template_id = absint($_POST['template_id'] ?? 0);
                LFLISTER_Templates::delete($template_id);
                wp_safe_redirect(admin_url('admin.php?page=lflister-templates&lflister_notice=deleted'));
                exit;

            case 'oauth_connect':
                $url = LFLISTER_OAuth::get_auth_url();
                self::redirect_to_ebay_consent($url);

            case 'oauth_disconnect':
                $account_id = absint($_POST['account_id'] ?? 0);
                LFLISTER_OAuth::disconnect($account_id);
                wp_safe_redirect(admin_url('admin.php?page=lflister-settings&tab=accounts&lflister_notice=disconnected'));
                exit;

        }
    }

    // ------------------------------------------------------------------------
    // Page renderers
    // ------------------------------------------------------------------------

    /**
     * Output the skip-navigation link for screen reader / keyboard users.
     */
    public static function skip_nav(): void
    {
        echo '<a href="#lflister-main-content" class="lflister-skip-nav">' . esc_html__('Skip to main content', 'lafactory-lister-for-ebay') . '</a>';
    }

    /**
     * The printable invoice of an eBay order, a standalone HTML document.
     * It runs on admin_init so that nothing of the admin screen is printed
     * before it, and it exits once the document is sent.
     */
    public static function render_invoice(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only document reached by a link of the Orders screen; the capability check below gates it.
        $page = LFLISTER_View_Args::page();
        $action = LFLISTER_View_Args::key('action');
        if ($page !== 'lflister-orders' || $action !== 'invoice') {
            return;
        }
        $ebay_order_id = LFLISTER_View_Args::text('ebay_order_id');
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'lafactory-lister-for-ebay'), '', ['response' => 403]);
        }
        global $wpdb;
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_orders WHERE ebay_order_id = %s",
            $ebay_order_id
        ), ARRAY_A) ?: [];
        if (!$order) {
            wp_die(esc_html__('Order not found.', 'lafactory-lister-for-ebay'), '', ['response' => 404, 'back_link' => true]);
        }
        wp_register_style('lflister-invoice-print', LFLISTER_URL . 'assets/css/invoice-print.css', [], LFLISTER_VERSION);
        include LFLISTER_DIR . 'includes/Admin/views/invoice-print.php';
        exit;
    }


    public static function page_dashboard(): void
    {
        // The requested account drives the indicators. 0 = all
        // accounts (default). An unknown identifier in the URL would render KPIs
        // at 0 under a mute header: we fall back on the global scope.
        $lflister_dash_account_id = LFLISTER_View_Args::absint('account_id');
        $lflister_dash_accounts   = class_exists('LFLISTER_OAuth') ? (LFLISTER_OAuth::get_accounts() ?: []) : [];
        $lflister_dash_known      = array_map(static fn($a) => (int)($a['account_id'] ?? 0), $lflister_dash_accounts);
        if ($lflister_dash_account_id > 0 && !in_array($lflister_dash_account_id, $lflister_dash_known, true)) {
            $lflister_dash_account_id = 0;
        }

        // The tile strip recomputes its own counters through
        // LFLISTER_Dashboard_Widgets::data(): without this relay it would stay global
        // under a header that names one account.
        if (class_exists('LFLISTER_Dashboard_Widgets')) {
            LFLISTER_Dashboard_Widgets::set_scope($lflister_dash_account_id);
        }

        $data = LFLISTER_Sync::get_dashboard_data($lflister_dash_account_id);
        include LFLISTER_DIR . 'includes/Admin/views/dashboard.php';
    }

    public static function page_templates(): void
    {
        $action = LFLISTER_View_Args::text('action', 'list');

        if ($action === 'edit' || $action === 'new') {
            $template_id = LFLISTER_View_Args::absint('id');
            $template = $template_id ? LFLISTER_Templates::get($template_id) : [];
            // Check for gallery preset
            $preset_name = LFLISTER_View_Args::text('preset_name');
            if ($preset_name !== '' && $action === 'new') {
                // The card promises a markup, so the preset fills the two
                // fields the editor reads for it. `preset_cat` names a
                // top-level eBay category, which eBay refuses at publish time,
                // so it is not forced: the merchant picks the leaf.
                $template['name']               = $preset_name;
                $template['price_markup_type']  = 'percent';
                $template['price_markup_value'] = (string)max(0, (float)LFLISTER_View_Args::text('preset_markup', '10'));
            }
            $sites = LFLISTER_Settings::get_sites();
            include LFLISTER_DIR . 'includes/Admin/views/template-edit.php';
        } else {
            $params = [
                'page'     => LFLISTER_View_Args::absint('paged', 1),
                'per_page' => 20,
                'search'   => LFLISTER_View_Args::text('s'),
            ];
            $result = LFLISTER_Templates::get_list($params);
            include LFLISTER_DIR . 'includes/Admin/views/templates-list.php';
        }
    }

    public static function page_listings(): void
    {
        global $wpdb;
        $status = LFLISTER_View_Args::text('status');
        $page = max(1, LFLISTER_View_Args::absint('paged', 1));
        // 50 listings per page by default, filterable through lflister_listings_per_page.
        $per_page = max(1, (int) apply_filters('lflister_listings_per_page', 50));
        $offset = ($page - 1) * $per_page;

        // One filter applies at most: each flag below is 1 only for the filter in effect.
        $filter   = LFLISTER_View_Args::key('filter');
        $f_stale  = $filter === 'stale' ? 1 : 0;
        $f_low    = (!$f_stale && $filter === 'lowstock') ? 1 : 0;
        $f_oos    = (!$f_stale && !$f_low && $filter === 'oos') ? 1 : 0;
        $f_none   = !$f_stale && !$f_low && !$f_oos;
        $f_locked = ($f_none && $status === 'Locked') ? 1 : 0;
        $f_status = ($f_none && !$f_locked && $status) ? 1 : 0;
        $stale_before = time() - 14 * DAY_IN_SECONDS;
        $status_value = $f_status ? (string) $status : '';

        // stale: the dashboard's "not synced in 14 days", Active rows only.
        // lowstock: Active listings with fewer than three units left on eBay.
        // oos: Active listings whose WooCommerce product is out of stock, the rows the sold-out modal acts on.
        // locked: a flag of the listing, not one of its statuses.
        $total = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings l
             WHERE (%d = 0 OR (l.status = 'Active' AND l.last_sync < %d))
             AND (%d = 0 OR (l.status = 'Active' AND l.ebay_quantity < 3))
             AND (%d = 0 OR (l.status = 'Active' AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm
                 WHERE pm.post_id = l.product_id AND pm.meta_key = '_stock_status' AND pm.meta_value = 'outofstock')))
             AND (%d = 0 OR l.locked = 1)
             AND (%d = 0 OR l.status = %s)",
            $f_stale, $stale_before, $f_low, $f_oos, $f_locked, $f_status, $status_value
        ));

        $listings = $wpdb->get_results($wpdb->prepare(
            "SELECT l.* FROM {$wpdb->prefix}lflister_listings l
             WHERE (%d = 0 OR (l.status = 'Active' AND l.last_sync < %d))
             AND (%d = 0 OR (l.status = 'Active' AND l.ebay_quantity < 3))
             AND (%d = 0 OR (l.status = 'Active' AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm
                 WHERE pm.post_id = l.product_id AND pm.meta_key = '_stock_status' AND pm.meta_value = 'outofstock')))
             AND (%d = 0 OR l.locked = 1)
             AND (%d = 0 OR l.status = %s)
             ORDER BY l.last_sync DESC LIMIT %d OFFSET %d",
            $f_stale, $stale_before, $f_low, $f_oos, $f_locked, $f_status, $status_value, $per_page, $offset
        ), ARRAY_A);

        // Enrich with product names
        foreach ($listings as &$l) {
            $product = wc_get_product((int)$l['product_id']);
            $l['product_name'] = $product ? $product->get_name() : '#' . $l['product_id'];
        }
        unset($l);

        // The price gap, said on screen: a published listing that does not
        // follow the price rule of its template is flagged. Otherwise the
        // merchant cuts their margin, the sync reports OK, and the listings stay
        // too expensive.
        // One single SELECT for the whole page, restricted to the displayed rows.
        $page_ids = array_map(static fn($r) => (int)$r['id'], $listings);
        $drift_by_id = [];
        if ($page_ids && class_exists('LFLISTER_Sync')) {
            foreach (LFLISTER_Sync::price_drift_rows(['listing_ids' => $page_ids, 'drifted_only' => true]) as $d) {
                $drift_by_id[(int)$d['id']] = $d;
            }
        }
        foreach ($listings as &$l) {
            $d = $drift_by_id[(int)$l['id']] ?? null;
            $l['price_drift']    = (bool)$d;
            $l['expected_price'] = $d ? (float)$d['expected'] : 0.0;
            $l['price_currency'] = $d ? (string)$d['site_currency'] : '';
        }
        unset($l);

        $pages = (int)ceil($total / $per_page);
        include LFLISTER_DIR . 'includes/Admin/views/listings.php';
    }

    public static function page_products(): void
    {
        $template_id = LFLISTER_View_Args::absint('template_id');
        if (!$template_id) {
            // Show template picker with product counts
            $all_templates = LFLISTER_Templates::get_list(['page' => 1, 'per_page' => 200]);
            foreach ($all_templates['items'] as &$_tpl) {
                $_tpl['product_count'] = LFLISTER_Templates::count_products((int)$_tpl['template_id']);
            }
            unset($_tpl);
            include LFLISTER_DIR . 'includes/Admin/views/products-pick-template.php';
            return;
        }

        $template = LFLISTER_Templates::get($template_id);
        $params = [
            'page'     => max(1, LFLISTER_View_Args::absint('paged', 1)),
            'per_page' => 24,
            'search'   => LFLISTER_View_Args::text('lflister_search'),
        ];
        $result = LFLISTER_Templates::get_products($template_id, $params);
        include LFLISTER_DIR . 'includes/Admin/views/products.php';
    }

    public static function page_import(): void
    {
        $tab = LFLISTER_View_Args::text('tab', 'orders');
        $import_accounts = LFLISTER_OAuth::get_accounts() ?: [];
        $requested_account = LFLISTER_View_Args::absint('lflister_account_id');
        $import_account_id = empty($import_accounts)
            ? 0
            : LFLISTER_OAuth::resolve_account_id_for_seller_api($requested_account, 'product import admin'); // @i18n-ok technical
        // The resolver answers 0 below two accounts ("nothing to choose"),
        // while queue rows always carry the real account: 0 is the single
        // connected account here, or the Queue tab reads empty right after a
        // fetch.
        if ($import_account_id <= 0 && !empty($import_accounts)) {
            $import_account_id = LFLISTER_OAuth::listing_account_id(0);
        }
        $queue = LFLISTER_Import::get_queue([
            'page' => LFLISTER_View_Args::absint('paged', 1),
            'account_id' => $import_account_id,
        ]);
        include LFLISTER_DIR . 'includes/Admin/views/import.php';
    }

    public static function page_sync_logs(): void
    {
        // The server-side filters are shared between the paginated table
        // and the aggregates of the ring. get_stats() sweeps the WHOLE filtered
        // set, not the current page, otherwise "65% - 20 total runs" contradicts
        // "Showing 20 of 62 log entries" just above it and moves on every page.
        $filters = [];
        $status  = LFLISTER_View_Args::key('log_status');
        // 'skipped' is a bucket in its own right. Without it here, the link on
        // the "Skipped" chip would fall back on the full list.
        if (in_array($status, [LFLISTER_Sync::STATUS_OK, LFLISTER_Sync::STATUS_SKIPPED,
                               LFLISTER_Sync::STATUS_WARNING, LFLISTER_Sync::STATUS_ERROR,
                               LFLISTER_Sync::STATUS_RUNNING], true)) {
            $filters['status'] = $status;
        }
        $params = $filters + ['page' => LFLISTER_View_Args::absint('paged', 1), 'per_page' => 20];
        $result = LFLISTER_Sync::get_logs($params);
        $stats  = LFLISTER_Sync::get_stats($filters);
        // The 14-day chart is aggregated IN THE DATABASE, not built from
        // $result['items'], which only holds the 20 rows of the current page.
        $activity = LFLISTER_Sync::get_daily_activity(14);
        include LFLISTER_DIR . 'includes/Admin/views/sync-logs.php';
    }

    public static function page_orders(): void
    {
        $days = LFLISTER_View_Args::absint('days', 30);
        $page = LFLISTER_View_Args::absint('paged', 1);
        $order_accounts = LFLISTER_OAuth::get_accounts() ?: [];
        $requested_account = LFLISTER_View_Args::absint('lflister_account_id');
        $order_account_id = 0;
        if ($requested_account > 0 && LFLISTER_OAuth::get_account($requested_account) !== null) {
            $order_account_id = $requested_account;
        } elseif ($order_accounts) {
            $default_account = LFLISTER_OAuth::get_default_account();
            $order_account_id = (int)($default_account['account_id'] ?? $order_accounts[0]['account_id'] ?? 0);
        }
        $data = LFLISTER_Orders::get_list($days, $page, 50, $order_account_id);
        $carriers = LFLISTER_Orders::get_carriers();
        include LFLISTER_DIR . 'includes/Admin/views/orders.php';
    }

    public static function page_messages(): void
    {
        $page = LFLISTER_View_Args::absint('paged', 1);
        // This page queries eBay LIVE (GetMemberMessages), in the name of ONE
        // account, over a limited period. The view must say so: otherwise
        // "Inbox is empty" could just as well mean "the inbox is empty" as "we
        // queried the sandbox", and unseen buyer messages directly degrade the
        // eBay seller metrics.
        //
        // The three criteria really applied (account, period, status) leave
        // from here and come back identical in the view, where they can be
        // changed.
        $requested_account = LFLISTER_View_Args::absint('lflister_account_id');
        $msg_days   = LFLISTER_Messages::window_days(LFLISTER_View_Args::absint('days'));
        $msg_status = LFLISTER_Messages::normalize_status(LFLISTER_View_Args::text('msg_status'));
        $data = LFLISTER_Messages::get_list($page, 20, $msg_days, $msg_status, $requested_account);
        $msg_account_id = LFLISTER_OAuth::resolve_account_id_for_seller_api($requested_account, 'member messages'); // @i18n-ok technical
        $msg_account    = $msg_account_id > 0
            ? LFLISTER_OAuth::get_account($msg_account_id)
            : LFLISTER_OAuth::get_default_account();
        $data['lflister_account_name'] = trim((string)($msg_account['seller_id'] ?? ''))
            ?: trim((string)($msg_account['label'] ?? ''));
        $data['lflister_account_sandbox'] = ((string)($msg_account['listing_mode'] ?? 'P') === 'S');
        $data['lflister_accounts']   = LFLISTER_OAuth::get_accounts();
        $data['lflister_account_id'] = $msg_account_id;
        $data['lflister_days']       = $msg_days;
        $data['lflister_status']     = $msg_status;
        $data['lflister_windows']    = LFLISTER_Messages::windows();
        // The date displayed is the one the request REALLY carried: it comes
        // from the return value of get_list(), not from a second computation.
        $data['lflister_since'] = gmdate('Y-m-d', (int) strtotime((string)($data['since'] ?? 'now')));
        include LFLISTER_DIR . 'includes/Admin/views/messages.php';
    }





    public static function page_policies(): void
    {
        $tab = LFLISTER_View_Args::text('tab', 'fulfillment');
        $requested = LFLISTER_Sync::strict_optional_positive_id(
            (LFLISTER_View_Args::has('lflister_account_id') ? LFLISTER_View_Args::text('lflister_account_id') : null)
        );
        $account_id = LFLISTER_OAuth::resolve_account_id_for_seller_api($requested, 'Policies admin');
        $data = [];
        if ($tab === 'fulfillment') $data = LFLISTER_Policies::get_fulfillment_policies(0, $account_id);
        elseif ($tab === 'return') $data = LFLISTER_Policies::get_return_policies(0, $account_id);
        elseif ($tab === 'payment') $data = LFLISTER_Policies::get_payment_policies(0, $account_id);
        elseif ($tab === 'custom') $data = LFLISTER_Advanced::get_custom_policies(0, $account_id);
        $data['lflister_accounts'] = LFLISTER_OAuth::get_accounts();
        $data['lflister_account_id'] = $account_id;
        include LFLISTER_DIR . 'includes/Admin/views/policies.php';
    }



    public static function page_tools(): void
    {
        include LFLISTER_DIR . 'includes/Admin/views/tools.php';
    }

    /**
     * Transactions log viewer.
     */
    public static function page_transactions(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'lafactory-lister-for-ebay'));
        }
        $page    = max(1, LFLISTER_View_Args::absint('paged', 1));
        $search  = LFLISTER_View_Args::text('s');
        if (isset($_POST['lflister_tx_sync']) && check_admin_referer('lflister_tx_sync')) {
            // The order fetch stops at eBay's 90 days: the notice names that window.
            $days = max(1, min(90, absint($_POST['days'] ?? 30)));
            $res = LFLISTER_Transactions::sync($days);
            // A failed sync is reported as an error, not as a green "Imported 0".
            if (!empty($res['errors'])) {
                echo '<div class="notice notice-error is-dismissible"><p>'
                    . esc_html__('Transactions sync failed:', 'lafactory-lister-for-ebay') . ' '
                    . esc_html(implode(' ; ', array_map('strval', (array)$res['errors'])))
                    . '</p></div>';
            } else {
                echo '<div class="notice notice-success is-dismissible"><p>'
                    /* translators: %1$d: number of imported transactions, %2$d: number of days */
                    . sprintf(esc_html__('Imported %1$d transactions over %2$d days.', 'lafactory-lister-for-ebay'), (int)$res['imported'], (int)$days)
                    . '</p></div>';
            }
        }
        $list = LFLISTER_Transactions::get_list(['page' => $page, 'per_page' => 25, 'search' => $search]);
        include LFLISTER_DIR . 'includes/Admin/views/transactions.php';
    }

    /**
     * Stock change log viewer.
     */
    public static function page_stocks_log(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'lafactory-lister-for-ebay'));
        }
        global $wpdb;
        $page    = max(1, LFLISTER_View_Args::absint('paged', 1));
        $search  = LFLISTER_View_Args::text('s');
        $per     = 30;
        $offset  = ($page - 1) * $per;

        $has_search = $search !== '' ? 1 : 0;
        $like       = $has_search ? '%' . $wpdb->esc_like($search) . '%' : '';

        $total = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_stocks_log
             WHERE (%d = 0 OR (product_id LIKE %s OR ebay_item_id LIKE %s OR source LIKE %s))",
            $has_search, $like, $like, $like
        ));
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_stocks_log
                 WHERE (%d = 0 OR (product_id LIKE %s OR ebay_item_id LIKE %s OR source LIKE %s))
                 ORDER BY logged_at DESC LIMIT %d OFFSET %d",
                $has_search, $like, $like, $like, $per, $offset
            ),
            ARRAY_A
        ) ?: [];

        $list = [
            'items'    => $rows,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $per,
            'pages'    => $per ? (int)ceil($total / $per) : 1,
        ];
        include LFLISTER_DIR . 'includes/Admin/views/stocks-log.php';
    }

    /**
     * API call log viewer.
     */
    public static function page_api_log(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'lafactory-lister-for-ebay'));
        }
        global $wpdb;
        $page          = max(1, LFLISTER_View_Args::absint('paged', 1));
        $search        = LFLISTER_View_Args::text('s');
        $status_filter = LFLISTER_View_Args::key('status');
        if (!in_array($status_filter, ['ok', 'error'], true)) {
            $status_filter = '';
        }
        $per     = 50;
        $offset  = ($page - 1) * $per;

        $has_search = $search !== '' ? 1 : 0;
        $like       = $has_search ? '%' . $wpdb->esc_like($search) . '%' : '';

        $total = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_api_log
             WHERE (%s = '' OR status = %s) AND (%d = 0 OR (callname LIKE %s OR error LIKE %s))",
            $status_filter, $status_filter, $has_search, $like, $like
        ));
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_api_log
                 WHERE (%s = '' OR status = %s) AND (%d = 0 OR (callname LIKE %s OR error LIKE %s))
                 ORDER BY logged_at DESC LIMIT %d OFFSET %d",
                $status_filter, $status_filter, $has_search, $like, $like, $per, $offset
            ),
            ARRAY_A
        ) ?: [];

        $list = [
            'items'    => $rows,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $per,
            'pages'    => $per ? (int)ceil($total / $per) : 1,
        ];
        include LFLISTER_DIR . 'includes/Admin/views/api-log.php';
    }

    /**
     * Help page.
     */
    public static function page_help(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'lafactory-lister-for-ebay'));
        }
        include LFLISTER_DIR . 'includes/Admin/views/help.php';
    }


    /**
     * Tutorial: the onboarding walkthrough.
     */
    public static function page_tutorial(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'lafactory-lister-for-ebay'));
        }
        include LFLISTER_DIR . 'includes/Admin/views/tutorial.php';
    }

    /**
     * Overview of the eBay sites: every marketplace, the accounts that use it
     * and the per-site counters.
     */
    public static function page_sites(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'lafactory-lister-for-ebay'));
        }
        global $wpdb;
        // lflister_accounts holds (account_id, listing_mode, seller_id, email,
        // label, is_default, ...) and has no site column: the site comes from
        // the lflister_site_id option below.
        $sites    = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}lflister_sites ORDER BY site_id ASC", ARRAY_A);
        $accounts = $wpdb->get_results("SELECT account_id, seller_id, label, is_default FROM {$wpdb->prefix}lflister_accounts", ARRAY_A);
        // Single default site for the install: it flags which site the
        // accounts publish to in the absence of per-account site mapping.
        $default_site_id = (int)get_option('lflister_site_id', 0);
        include LFLISTER_DIR . 'includes/Admin/views/sites.php';
    }

    /**
     * Match unmatched eBay listings to WC products.
     */
    public static function page_match_products(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'lafactory-lister-for-ebay'));
        }
        global $wpdb;
        // Unmatched = product_id = 0 OR product_id points to a non-existent / non-product post.
        $unmatched = $wpdb->get_results(
            "SELECT l.*
               FROM {$wpdb->prefix}lflister_listings l
              WHERE l.product_id = 0
                 OR l.product_id NOT IN (SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation'))
              ORDER BY l.id DESC
              LIMIT 200",
            ARRAY_A
        );
        // SKU hint enrich.
        foreach ($unmatched as &$l) {
            $l['sku'] = '';
            if (!empty($l['product_id'])) {
                $sku = get_post_meta((int)$l['product_id'], '_sku', true);
                if ($sku) $l['sku'] = (string)$sku;
            }
        }
        unset($l);
        $total = count($unmatched);
        include LFLISTER_DIR . 'includes/Admin/views/match-products.php';
    }

    /**
     * Grid editor for bulk inline editing of listings.
     */
    public static function page_grid(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'lafactory-lister-for-ebay'));
        }
        global $wpdb;
        $page = max(1, LFLISTER_View_Args::absint('paged', 1));
        $per_page = max(1, (int)apply_filters('lflister_grid_per_page', 50));
        $offset = ($page - 1) * $per_page;
        $total = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings");
        $listings = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_listings ORDER BY id DESC LIMIT %d OFFSET %d",
            $per_page, $offset
        ), ARRAY_A);
        // Enrich with WC product name + sku.
        foreach ($listings as &$l) {
            $product = !empty($l['product_id']) ? wc_get_product((int)$l['product_id']) : null;
            $l['product_name'] = $product ? $product->get_name() : '#' . (int)($l['product_id'] ?? 0);
            $l['sku']          = $product ? (string)$product->get_sku() : '';
        }
        unset($l);
        $pages = (int)ceil($total / $per_page);
        include LFLISTER_DIR . 'includes/Admin/views/grid.php';
    }

    /**
     * Category map viewer (list table).
     */
    public static function page_category_map(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Insufficient permissions.', 'lafactory-lister-for-ebay'));
        }
        global $wpdb;
        $page    = max(1, LFLISTER_View_Args::absint('paged', 1));
        $search  = LFLISTER_View_Args::text('s');
        $per     = 50;
        $offset  = ($page - 1) * $per;

        $has_search = $search !== '' ? 1 : 0;
        $like       = $has_search ? '%' . $wpdb->esc_like($search) . '%' : '';
        $total = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_category_map
             WHERE (%d = 0 OR (ebay_category_name LIKE %s OR ebay_category_id LIKE %s OR wc_category_id LIKE %s))",
            $has_search, $like, $like, $like
        ));
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_category_map
                 WHERE (%d = 0 OR (ebay_category_name LIKE %s OR ebay_category_id LIKE %s OR wc_category_id LIKE %s))
                 ORDER BY site_id, wc_category_id LIMIT %d OFFSET %d",
                $has_search, $like, $like, $like, $per, $offset
            ),
            ARRAY_A
        ) ?: [];
        $list = [
            'items'    => $rows,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $per,
            'pages'    => $per ? (int)ceil($total / $per) : 1,
        ];
        include LFLISTER_DIR . 'includes/Admin/views/category-map.php';
    }

    // What's New page - mark seen version on visit


    public static function page_settings(): void
    {
        // A tab is a slug; the view also checks it against its known tabs.
        $tab = LFLISTER_View_Args::key('tab', 'api');
        $settings = LFLISTER_Settings::all();
        $sites = LFLISTER_Settings::get_sites();
        $accounts = LFLISTER_OAuth::get_accounts();

        include LFLISTER_DIR . 'includes/Admin/views/settings.php';
    }

    /**
     * Show admin notices.
     */
    public static function show_notice(): void
    {
        $notice = LFLISTER_View_Args::text('lflister_notice');
        if (!$notice) return;

        $messages = [
            'saved'              => __('Settings saved.', 'lafactory-lister-for-ebay'),
            'deleted'            => __('Template deleted.', 'lafactory-lister-for-ebay'),
            'save_failed'        => __('The template could not be saved. Nothing was changed.', 'lafactory-lister-for-ebay'),
            'connected'          => __('Successfully connected to eBay!', 'lafactory-lister-for-ebay'),
            'disconnected'       => __('eBay account disconnected.', 'lafactory-lister-for-ebay'),
            'error'              => __('An error occurred. Check the logs.', 'lafactory-lister-for-ebay'),
            'oauth_config_missing'=> __('eBay OAuth credentials are missing. Configure the account credentials before connecting.', 'lafactory-lister-for-ebay'),
            // get_auth_url() has always been able to return this one, and it
            // rendered nothing at all: an unmapped code falls through silently.
            'oauth_state_store_failed'=> __('The connection could not be started because this site could not store a temporary value. Check that object caching and transients work, then try again.', 'lafactory-lister-for-ebay'),
            // Refusals from the token broker, which mints eBay tokens for a
            // site that holds no application secret of its own.
            'broker_unreachable'           => __('The eBay connection service could not be reached. Try again in a few minutes.', 'lafactory-lister-for-ebay'),
            'broker_refused'               => __('eBay refused the connection. Check the logs, then try again.', 'lafactory-lister-for-ebay'),
            'broker_quota'                 => __('This site reached the daily limit of the LaFactory eBay connection. Try again tomorrow, or enter your own eBay developer keys in the settings.', 'lafactory-lister-for-ebay'),
        ];

        if (isset($messages[$notice])) {
            $error_notices = [
                'error', 'save_failed', 'oauth_config_missing', 'oauth_state_store_failed',
                'broker_unreachable', 'broker_refused', 'broker_quota',
            ];
            $type = in_array($notice, $error_notices, true) ? 'error' : 'success';
            printf('<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr($type), esc_html($messages[$notice]));
        }
    }
}
