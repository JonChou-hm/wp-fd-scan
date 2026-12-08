<?php
/**
 * LaFactory Lister Dashboard - WP-native widget system.
 *
 * A widget grid built on top of WordPress' native meta_boxes + postboxes API
 * (the same mechanism as the WP admin Dashboard at wp-admin/index.php). Users
 * get drag/drop reordering, collapse/expand, and an in-page picker to add
 * the widgets they want.
 *
 * Default selection:
 * revenue : Sales 30 days chart + KPIs     (normal column, wide)
 * msgs    : Buyer messages                 (normal column)
 * alerts  : Attention required             (normal column)
 * gs      : Getting started progress       (side column)
 * top     : Top sales 7 days               (side column)
 * health  : Seller health stats            (side column)
 *
 * Additional widgets are registered but hidden by default; the user adds
 * them through the "Add a widget" picker (see OPT_IN_WIDGETS).
 */

defined('ABSPATH') || exit;

final class LFLISTER_Dashboard_Widgets
{
    /** Screen id for the LaFactory Lister dashboard page (set by WP for add_menu_page slug lflister-dashboard). */
    public const SCREEN_ID = 'toplevel_page_lflister-dashboard';

    /** Cached widget data payload (shared across all render_* callbacks for one request). */
    private static ?array $data = null;

    /**
     * Account the strip tiles relate to (0 = all). Set by
     * LFLISTER_Admin::page_dashboard() before the first call to data().
     *
     * `render_hero()` reads its counters through this scope, so a tile such
     * as "Active listings" matches the account named in the header.
     */
    private static int $scope_account_id = 0;

    public static function set_scope(int $account_id): void
    {
        $account_id = max(0, $account_id);
        if ($account_id !== self::$scope_account_id) {
            // The memo belongs to a scope: changing one invalidates the other.
            self::$data = null;
        }
        self::$scope_account_id = $account_id;
    }

    /** Widgets that ship hidden by default (opt-in via the "Add a widget" picker). */
    private const OPT_IN_WIDGETS = [
        'lflister-widget-sync-activity',
        'lflister-widget-errors',
        'lflister-widget-coverage',
        'lflister-widget-insights',
        'lflister-widget-summary30',
        'lflister-widget-token-health',
    ];

    public static function init(): void
    {
        add_action('load-toplevel_page_lflister-dashboard', [self::class, 'on_load']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        // The in-page "+ Add a widget" picker is the only widget toggle
        // surface. The AJAX handler re-shows a hidden box.
        add_action('wp_ajax_lflister_show_widget', [self::class, 'ajax_show_widget']);
        // First-render seed: hide opt-in widgets so the picker has content.
        add_filter('default_hidden_meta_boxes', [self::class, 'default_hidden'], 10, 2);
        // Hide the top-right WP Screen Options tab on this screen via the
        // official filter, so only the in-page picker remains.
        add_filter('screen_options_show_screen', [self::class, 'hide_options_tab'], 10, 2);
    }

    public static function hide_options_tab($show, $screen)
    {
        $sid = is_object($screen) ? ($screen->id ?? '') : (string)$screen;
        if ($sid === self::SCREEN_ID) {
            return false;
        }
        return $show;
    }

    public static function default_hidden(array $hidden, $screen): array
    {
        $sid = is_object($screen) ? ($screen->id ?? '') : (string)$screen;
        if ($sid !== self::SCREEN_ID) return $hidden;
        return array_values(array_unique(array_merge($hidden, self::OPT_IN_WIDGETS)));
    }

    public static function on_load(): void
    {
        self::register_widgets();
    }

    /**
     * AJAX: reveal a hidden widget by removing it from the metaboxhidden_*
     * user meta. The picker reload then renders the postbox in place.
     */
    public static function ajax_show_widget(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['msg' => 'cap'], 403);
        }
        check_ajax_referer('lflister_show_widget');
        $wid = isset($_POST['widget_id']) ? sanitize_key(wp_unslash((string)$_POST['widget_id'])) : '';
        if (!$wid) {
            wp_send_json_error(['msg' => 'no widget_id'], 400);
        }
        // Only the dashboard screen: the picker never writes another screen's list.
        $screen = self::SCREEN_ID;
        // Start from the EFFECTIVE hidden list. While the user has saved no
        // choice, the raw user meta is empty and WordPress applies
        // default_hidden_meta_boxes; saving the empty meta minus one id would
        // have revealed every opt-in widget at once.
        $hidden = (array) get_hidden_meta_boxes($screen);
        $hidden = array_values(array_diff($hidden, [$wid]));
        // The same option WordPress writes from the Screen Options tab.
        update_user_option(get_current_user_id(), 'metaboxhidden_' . $screen, $hidden, true);
        wp_send_json_success(['hidden_after' => $hidden]);
    }

    public static function enqueue(string $hook): void
    {
        if ($hook !== 'toplevel_page_lflister-dashboard') {
            return;
        }
        wp_enqueue_script('postbox');
        wp_enqueue_script('common');
        wp_enqueue_script('wp-lists');
    }

    /** Register every widget via add_meta_box(). */
    private static function register_widgets(): void
    {
        $screen = self::SCREEN_ID;

        // Default-visible, left column
        add_meta_box('lflister-widget-revenue', __('Sales · 30 days', 'lafactory-lister-for-ebay'),
            [self::class, 'render_revenue'], $screen, 'normal', 'high');
        add_meta_box('lflister-widget-msgs', __('Buyer messages', 'lafactory-lister-for-ebay'),
            [self::class, 'render_messages'], $screen, 'normal', 'default');
        add_meta_box('lflister-widget-alerts', __('Attention required', 'lafactory-lister-for-ebay'),
            [self::class, 'render_alerts'], $screen, 'normal', 'default');

        // Default-visible, right column
        add_meta_box('lflister-widget-gs', __('Getting started', 'lafactory-lister-for-ebay'),
            [self::class, 'render_getting_started'], $screen, 'side', 'high');
        add_meta_box('lflister-widget-top', __('Top sales · 7 days', 'lafactory-lister-for-ebay'),
            [self::class, 'render_top_sales'], $screen, 'side', 'default');
        add_meta_box('lflister-widget-health', __('Seller health', 'lafactory-lister-for-ebay'),
            [self::class, 'render_health'], $screen, 'side', 'default');

        // Quick actions: default-visible in the side column so the common
        // actions (sync, new template, listings, products, import, messages)
        // stay one click away.
        add_meta_box('lflister-widget-quick-actions', __('Quick actions', 'lafactory-lister-for-ebay'),
            [self::class, 'render_quick_actions'], $screen, 'side', 'high');

        // Extra widgets users can add through the in-page picker, so every
        // dashboard feature stays reachable without crowding the default view.
        add_meta_box('lflister-widget-sync-activity', __('Sync activity · 7 days', 'lafactory-lister-for-ebay'),
            [self::class, 'render_sync_activity'], $screen, 'normal', 'low');
        add_meta_box('lflister-widget-errors', __('Sync errors · 7 days', 'lafactory-lister-for-ebay'),
            [self::class, 'render_errors'], $screen, 'side', 'low');
        add_meta_box('lflister-widget-coverage', __('Store coverage', 'lafactory-lister-for-ebay'),
            [self::class, 'render_coverage'], $screen, 'normal', 'low');
        add_meta_box('lflister-widget-insights', __('Seller insights', 'lafactory-lister-for-ebay'),
            [self::class, 'render_insights'], $screen, 'normal', 'low');
        add_meta_box('lflister-widget-summary30', __('30 days at a glance', 'lafactory-lister-for-ebay'),
            [self::class, 'render_summary30'], $screen, 'normal', 'low');
        add_meta_box('lflister-widget-token-health', __('Token · cron health', 'lafactory-lister-for-ebay'),
            [self::class, 'render_token_health'], $screen, 'side', 'low');

        // Import hub: a visible entry point to the import and migration
        // flows. Default-visible in the side column so it surfaces right away.
        add_meta_box('lflister-widget-import-hub', __('Import & migrate', 'lafactory-lister-for-ebay'),
            [self::class, 'render_import_hub'], $screen, 'side', 'default');
    }

    /**
     * Lazy-loaded widget data payload.
     * Extends LFLISTER_Sync::get_dashboard_data() with GMV, top sales, messages preview.
     */
    public static function data(): array
    {
        if (self::$data !== null) {
            return self::$data;
        }
        global $wpdb;

        $base = LFLISTER_Sync::get_dashboard_data(self::$scope_account_id);

        $orders_tbl = LFLISTER_DB::table('orders');
        $msgs_tbl   = LFLISTER_DB::table('messages');
        $has_orders = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $orders_tbl)) === $orders_tbl);
        $has_msgs   = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $msgs_tbl)) === $msgs_tbl);

        // Every figure below obeys the account the header names ("Figures
        // for: A"), as the counts of get_dashboard_data() do; mixing one
        // account's counts with every account's sales gave ratios of nothing.
        $scope        = (int) self::$scope_account_id;
        // Sales are what was sold and kept: a cancelled or refunded order is
        // not GMV. And one total is one currency: the sums run in the
        // currency most of the period's orders carry, shown with its symbol.
        $gmv_currency = strtoupper((string) get_option('lflister_default_currency', 'USD'));
        if ($has_orders) {
            $top_currency = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT currency FROM {$wpdb->prefix}lflister_orders
                 WHERE order_date >= %s AND (%d = 0 OR account_id = %d)
                 AND LOWER(COALESCE(order_status,'')) NOT IN ('cancelled','canceled','cancelledbybuyer','refunded')
                 GROUP BY currency ORDER BY COUNT(*) DESC LIMIT 1",
                gmdate('Y-m-d H:i:s', strtotime('-60 days')), $scope, $scope
            ));
            if ($top_currency !== '') {
                $gmv_currency = strtoupper($top_currency);
            }
        }

        // GMV 30 days + previous 30 days for delta
        $gmv_30  = 0.0;
        $gmv_prev = 0.0;
        $orders_30 = 0;
        $avg_basket = 0.0;
        $to_ship = 0;
        if ($has_orders) {
            $start = gmdate('Y-m-d H:i:s', strtotime('-30 days'));
            $prev  = gmdate('Y-m-d H:i:s', strtotime('-60 days'));
            $gmv_30 = (float)$wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(total_price),0) FROM {$wpdb->prefix}lflister_orders
                 WHERE order_date >= %s AND (%d = 0 OR account_id = %d)
                 AND LOWER(COALESCE(order_status,'')) NOT IN ('cancelled','canceled','cancelledbybuyer','refunded')
                 AND currency = %s",
                $start, $scope, $scope, $gmv_currency));
            $gmv_prev = (float)$wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(total_price),0) FROM {$wpdb->prefix}lflister_orders
                 WHERE order_date >= %s AND order_date < %s AND (%d = 0 OR account_id = %d)
                 AND LOWER(COALESCE(order_status,'')) NOT IN ('cancelled','canceled','cancelledbybuyer','refunded')
                 AND currency = %s",
                $prev, $start, $scope, $scope, $gmv_currency));
            $orders_30 = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_orders
                 WHERE order_date >= %s AND (%d = 0 OR account_id = %d)
                 AND LOWER(COALESCE(order_status,'')) NOT IN ('cancelled','canceled','cancelledbybuyer','refunded')
                 AND currency = %s",
                $start, $scope, $scope, $gmv_currency));
            $avg_basket = $orders_30 > 0 ? ($gmv_30 / $orders_30) : 0.0;
            // The bell's own definition, so the tile and the bell agree.
            $to_ship = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_orders
                 WHERE shipped_at IS NULL
                 AND LOWER(COALESCE(order_status,'')) NOT IN ('shipped','fulfilled','cancelled','canceled','cancelledbybuyer','completed','complete','refunded')
                 AND (%d = 0 OR account_id = %d)",
                $scope, $scope));
        }

        // Top sales 7 days (grouping by item_title would need order items;
        // lflister_orders stores one row per order, so this approximates with recent orders)
        $top_sales = [];
        if ($has_orders) {
            $start = gmdate('Y-m-d H:i:s', strtotime('-7 days'));
            $top_sales = $wpdb->get_results($wpdb->prepare(
                "SELECT buyer, total_price, currency, order_date
                 FROM {$wpdb->prefix}lflister_orders
                 WHERE order_date >= %s AND (%d = 0 OR account_id = %d)
                 AND LOWER(COALESCE(order_status,'')) NOT IN ('cancelled','canceled','cancelledbybuyer','refunded')
                 ORDER BY total_price DESC LIMIT 4", $start, $scope, $scope), ARRAY_A) ?: [];
        }

        // Buyer messages preview
        $msgs = [];
        $unread = 0;
        if ($has_msgs) {
            $msgs = $wpdb->get_results($wpdb->prepare(
                "SELECT sender, subject, message_date, is_read
                 FROM {$wpdb->prefix}lflister_messages
                 WHERE (%d = 0 OR account_id = %d)
                 ORDER BY message_date DESC LIMIT 4", $scope, $scope), ARRAY_A) ?: [];
            $unread = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_messages WHERE is_read = 0 AND (%d = 0 OR account_id = %d)",
                $scope, $scope));
        }

        // Listings with error status (for alerts widget)
        $err_listings = $wpdb->get_results($wpdb->prepare(
            "SELECT ebay_item_id, title FROM {$wpdb->prefix}lflister_listings
             WHERE status = 'Error'
             AND (%d = 0 OR template_id IN (SELECT template_id FROM {$wpdb->prefix}lflister_templates WHERE account_id = %d))
             LIMIT 3", $scope, $scope), ARRAY_A) ?: [];
        // "Listing health" is measured on the listings themselves: the
        // number of listings in error over the number of listings. Sync
        // errors are a different quantity and have their own counter.
        $err_listings_count = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings
             WHERE status = 'Error'
             AND (%d = 0 OR template_id IN (SELECT template_id FROM {$wpdb->prefix}lflister_templates WHERE account_id = %d))",
            $scope, $scope));

        // Stale listings (not synced in 14 days) - capped at SUM below
        $stale_count = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings
             WHERE status = 'Active' AND last_sync < %d
             AND (%d = 0 OR template_id IN (SELECT template_id FROM {$wpdb->prefix}lflister_templates WHERE account_id = %d))",
            time() - 14 * DAY_IN_SECONDS, $scope, $scope));

        // Getting started progress
        $steps = self::gs_steps();
        $steps_done = count(array_filter($steps, static fn($s) => $s['done']));
        $gs_pct = (int)round($steps_done / max(count($steps), 1) * 100);

        $delta_pct = $gmv_prev > 0 ? round(($gmv_30 - $gmv_prev) / $gmv_prev * 100, 1) : 0;

        // Store coverage.
        // Counts come from the listings table: total, assigned (linked via template_products),
        // exported (listings row exists with any status), active (status=Active).
        $wc_products_total = (int)$wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'");
        $assigned = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT product_id) FROM {$wpdb->prefix}lflister_template_products
             WHERE (%d = 0 OR template_id IN (SELECT template_id FROM {$wpdb->prefix}lflister_templates WHERE account_id = %d))",
            $scope, $scope));
        $exported = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings
             WHERE (%d = 0 OR template_id IN (SELECT template_id FROM {$wpdb->prefix}lflister_templates WHERE account_id = %d))",
            $scope, $scope));
        $active   = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings
             WHERE status = 'Active'
             AND (%d = 0 OR template_id IN (SELECT template_id FROM {$wpdb->prefix}lflister_templates WHERE account_id = %d))",
            $scope, $scope));
        $needs_export = max($assigned - $exported, 0);
        $coverage_pct = $wc_products_total > 0
            ? (int)round($active / max($wc_products_total, 1) * 100) : 0;

        // Daily GMV for the Sales 30d sparkline: sales, not sync activity,
        // are the signal this chart shows.
        $gmv_daily = [];
        if ($has_orders) {
            for ($i = 29; $i >= 0; $i--) {
                $day_start = gmdate('Y-m-d 00:00:00', strtotime("-$i days"));
                $day_end   = gmdate('Y-m-d 23:59:59', strtotime("-$i days"));
                $gmv_daily[] = (float)$wpdb->get_var($wpdb->prepare(
                    "SELECT COALESCE(SUM(total_price), 0) FROM {$wpdb->prefix}lflister_orders
                     WHERE order_date BETWEEN %s AND %s AND (%d = 0 OR account_id = %d)
                     AND LOWER(COALESCE(order_status,'')) NOT IN ('cancelled','canceled','cancelledbybuyer','refunded')
                     AND currency = %s",
                    $day_start, $day_end, $scope, $scope, $gmv_currency));
            }
        } else {
            $gmv_daily = array_fill(0, 30, 0.0);
        }

        // Summary 30 days.
        //
        // One single aggregated query with the same vocabulary as the Sync
        // Logs page, so 'ok' and 'success' rows both count as successes and a
        // success message stored in the errors column is not an error.
        $start_30      = strtotime('-30 days');
        $stats_30      = LFLISTER_Sync::get_stats(['date_from' => $start_30]);
        $total_syncs   = (int)$stats_30['total'];
        $ok_syncs      = (int)$stats_30['ok'];
        $errored_syncs = (int)$stats_30['errors'];
        // "Nothing to do" runs (no account connected) leave the
        // denominator. Counting them would amount to showing "0% success" to a
        // fresh install where nothing has failed.
        $rated_syncs   = $ok_syncs + (int)$stats_30['warnings'] + $errored_syncs;
        $success_rate  = $rated_syncs > 0
            ? round($ok_syncs / $rated_syncs * 100, 1) : 0.0;

        // Token + cron health snapshot.
        $token_state = 'err';
        $token_label = __('Missing', 'lafactory-lister-for-ebay');
        if (LFLISTER_OAuth::is_connected()) {
            // The refresh token keeps an account connected: the soonest one
            // to expire decides, a month ahead.
            $token_state = 'ok';
            $token_label = __('Valid', 'lafactory-lister-for-ebay');
            $soonest = 0;
            foreach (LFLISTER_OAuth::get_accounts() as $account) {
                $expires = (int)($account['refresh_token_expires_at'] ?? 0);
                if ($expires > 0 && ($soonest === 0 || $expires < $soonest)) {
                    $soonest = $expires;
                }
            }
            if ($soonest > 0 && $soonest <= time()) {
                $token_state = 'err';
                $token_label = __('Expired, reconnect the account', 'lafactory-lister-for-ebay');
            } elseif ($soonest > 0 && $soonest - time() < 30 * DAY_IN_SECONDS) {
                $token_state = 'warn';
                $token_label = sprintf(
                    /* translators: %s: time left, such as "12 days" */
                    __('Expires in %s', 'lafactory-lister-for-ebay'),
                    human_time_diff(time(), $soonest)
                );
            }
        }
        $next_cron = wp_next_scheduled('lflister_cron_sync');
        $cron_scheduled = (bool)$next_cron;

        self::$data = $base + [
            'gmv_30'       => $gmv_30,
            'gmv_delta'    => $delta_pct,
            'orders_30'    => $orders_30,
            'avg_basket'   => $avg_basket,
            'to_ship'      => $to_ship,
            'top_sales'    => $top_sales,
            'messages'     => $msgs,
            'unread_msgs'  => $unread,
            'err_listings' => $err_listings,
            'err_listings_count' => $err_listings_count,
            'stale_count'  => $stale_count,
            'gs_steps'     => $steps,
            'gs_done'      => $steps_done,
            'gs_total'     => count($steps),
            'gs_pct'       => $gs_pct,
            // Coverage, summary and health payload
            'wc_total'     => $wc_products_total,
            'assigned'     => $assigned,
            'exported'     => $exported,
            'active'       => $active,
            'needs_export' => $needs_export,
            'coverage_pct' => $coverage_pct,
            'total_syncs'  => $total_syncs,
            'ok_syncs'     => $ok_syncs,
            'err_syncs'    => $errored_syncs,
            'success_rate' => $success_rate,
            'token_state'  => $token_state,
            'token_label'  => $token_label,
            'next_cron'    => $next_cron,
            'cron_scheduled' => $cron_scheduled,
            'gmv_daily'    => $gmv_daily,
            'cur_sym'      => self::currency_symbol($gmv_currency),
            'gmv_currency' => $gmv_currency,
        ];
        return self::$data;
    }

    /**
     * Display symbol for the merchant's configured default currency.
     * Falls back to the ISO code when no symbol is known.
     */
    private static function currency_symbol(string $code = ''): string
    {
        $code = strtoupper($code !== '' ? $code : (string) get_option('lflister_default_currency', 'USD'));
        // The ISO-4217 symbol map is a static constant.
        $map  = ['EUR' => '€', 'USD' => '$', 'GBP' => '£', 'JPY' => '¥', 'CHF' => 'CHF', 'CAD' => 'CA$', 'AUD' => 'A$'];
        return $map[$code] ?? $code;
    }

    /**
     * An amount, written in the store's own conventions.
     *
     * Separators and symbol position depend on the store, never on a
     * hard-coded convention: an en_US store writes "$0" and "+0.0%".
     *
     * `wc_price()` applies the symbol position (`woocommerce_currency_pos`)
     * and the two separators configured in the shop. It returns HTML; the
     * tiles escape their value, so the text is extracted from it. Without
     * WooCommerce, fall back on the WordPress locale through
     * `number_format_i18n()`.
     *
     * @param float  $amount   amount
     * @param int    $decimals number of decimals
     * @param string $code     ISO currency of the amount, the default one when empty
     * @return string text ready to be escaped
     */
    private static function money(float $amount, int $decimals = 0, string $code = ''): string
    {
        $code = strtoupper($code !== '' ? $code : (string) get_option('lflister_default_currency', 'USD'));

        if (function_exists('wc_price')) {
            $html = wc_price($amount, ['currency' => $code, 'decimals' => $decimals]);
            $text = trim(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES, 'UTF-8'));
            if ($text !== '') {
                return $text;
            }
        }

        // Fallback: the WordPress locale gives the separators, the symbol stays
        // in front for lack of a store setting to decide otherwise.
        return self::currency_symbol($code) . number_format_i18n($amount, $decimals);
    }

    /**
     * A signed percentage, in the conventions of the locale.
     * "+0.0%" in English, "+0,0 %" in French, never one for the other.
     */
    private static function signed_pct(float $value, int $decimals = 1): string
    {
        return ($value >= 0 ? '+' : '-') . number_format_i18n(abs($value), $decimals) . '%';
    }

    /**
     * Getting-started checklist. Each step derives its 'done' state from real plugin config
     * so the widget reflects actual onboarding progress, not a dummy flag.
     */
    private static function gs_steps(): array
    {
        global $wpdb;
        return [
            [
                'key' => 'connect',
                'label' => __('Connect your eBay account', 'lafactory-lister-for-ebay'),
                'done' => LFLISTER_OAuth::is_connected(),
                'url' => admin_url('admin.php?page=lflister-settings&tab=accounts'),
            ],
            [
                'key' => 'template',
                'label' => __('Create your first template', 'lafactory-lister-for-ebay'),
                'done' => (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_templates WHERE deleted_at IS NULL") > 0,
                'url' => admin_url('admin.php?page=lflister-templates&action=new'),
            ],
            [
                'key' => 'assign',
                'label' => __('Assign products to a template', 'lafactory-lister-for-ebay'),
                'done' => (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_template_products") > 0,
                'url' => admin_url('admin.php?page=lflister-products'),
            ],
            [
                'key' => 'sync',
                'label' => __('Enable automatic sync', 'lafactory-lister-for-ebay'),
                'done' => LFLISTER_Settings::get('sync_interval') !== 'disabled',
                'url' => admin_url('admin.php?page=lflister-settings&tab=sync'),
            ],
        ];
    }

    // =====================================================================
    // Widget renderers
    // =====================================================================

    public static function render_revenue(): void
    {
        $d = self::data();
        $delta = (float)$d['gmv_delta'];
        $delta_class = $delta >= 0 ? 'lflister-w-delta-up' : 'lflister-w-delta-down';
        $delta_str = self::signed_pct($delta);
        ?>
        <div class="lflister-w-revenue">
            <?php
            /* The curve is only drawn when there is a non-zero value to draw:
               30 points at zero would render an empty frame above a flat line.
               A shop with no sales gets an empty state in plain words, like the
               neighbouring blocks ("Top sales", "Buyer messages"). */
            $has_series = false;
            foreach ((array)$d['gmv_daily'] as $point) {
                if ((float)$point > 0) { $has_series = true; break; }
            }
            if ($has_series) {
                echo wp_kses(self::sparkline_svg($d['gmv_daily'], '#5b8cff', 600, 120), self::svg_allowed_html());
            } else {
                echo '<p class="lflister-w-empty">' . esc_html__('No sales in the last 30 days.', 'lafactory-lister-for-ebay') . '</p>';
            }
            ?>
            <div class="lflister-w-kpi-row">
                <div><div class="lflister-w-kpi-lbl"><?php esc_html_e('GMV', 'lafactory-lister-for-ebay'); ?></div>
                    <div class="lflister-w-kpi-val"><?php echo esc_html(self::money((float)$d['gmv_30'], 0, (string)($d['gmv_currency'] ?? ''))); ?></div></div>
                <div><div class="lflister-w-kpi-lbl"><?php esc_html_e('Orders', 'lafactory-lister-for-ebay'); ?></div>
                    <div class="lflister-w-kpi-val"><?php echo esc_html(number_format_i18n((int)$d['orders_30'])); ?></div></div>
                <div><div class="lflister-w-kpi-lbl"><?php esc_html_e('Avg basket', 'lafactory-lister-for-ebay'); ?></div>
                    <div class="lflister-w-kpi-val"><?php echo esc_html(self::money((float)$d['avg_basket'], 2, (string)($d['gmv_currency'] ?? ''))); ?></div></div>
            </div>
            <div class="lflister-w-delta <?php echo esc_attr($delta_class); ?>">
                <?php echo esc_html($delta_str); ?>
                <span class="lflister-w-delta-sub"><?php esc_html_e('vs. previous 30 days', 'lafactory-lister-for-ebay'); ?></span>
            </div>
        </div>
        <?php
    }

    public static function render_getting_started(): void
    {
        $d = self::data();
        ?>
        <div class="lflister-w-gs">
            <div class="lflister-w-gs-head">
                <div class="lflister-w-gs-ring" style="--pct: <?php echo (int)$d['gs_pct']; ?>;">
                    <svg width="44" height="44" viewBox="0 0 44 44">
                        <circle cx="22" cy="22" r="18" fill="none" stroke="rgba(0,0,0,.08)" stroke-width="3"/>
                        <circle cx="22" cy="22" r="18" fill="none" stroke="#22c55e" stroke-width="3"
                            stroke-dasharray="113" stroke-dashoffset="<?php echo esc_attr((string)(113 - 113 * $d['gs_pct'] / 100)); ?>"
                            stroke-linecap="round" transform="rotate(-90 22 22)"/>
                    </svg>
                    <span class="lflister-w-gs-pct"><?php echo (int)$d['gs_pct']; ?>%</span>
                </div>
                <div class="lflister-w-gs-lbl">
                    <strong><?php /* translators: %1$d: steps done, %2$d: total number of steps */ printf(esc_html__('%1$d of %2$d steps done', 'lafactory-lister-for-ebay'), (int)$d['gs_done'], (int)$d['gs_total']); ?></strong>
                </div>
            </div>
            <ul class="lflister-w-gs-steps">
                <?php foreach ($d['gs_steps'] as $s): ?>
                    <li class="<?php echo $s['done'] ? 'done' : ''; ?>">
                        <span class="lflister-w-gs-dot"></span>
                        <?php if ($s['done']): ?>
                            <span class="lflister-w-gs-label"><?php echo esc_html($s['label']); ?></span>
                        <?php else: ?>
                            <a href="<?php echo esc_url($s['url']); ?>"><?php echo esc_html($s['label']); ?></a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php
    }

    public static function render_top_sales(): void
    {
        $d = self::data();
        if (empty($d['top_sales'])) {
            echo '<p class="lflister-w-empty">' . esc_html__('No sales in the last 7 days.', 'lafactory-lister-for-ebay') . '</p>';
            return;
        }
        echo '<ul class="lflister-w-list">';
        foreach ($d['top_sales'] as $s) {
            $price = number_format_i18n((float)$s['total_price'], 2);
            $cur = $s['currency'] === 'EUR' ? '€' : esc_html($s['currency']);
            $when = human_time_diff(strtotime($s['order_date']), time());
            echo '<li class="lflister-w-list-row">';
            echo '<div class="lflister-w-list-main">';
            echo '<div class="lflister-w-list-title">' . esc_html($s['buyer']) . '</div>';
            echo '<div class="lflister-w-list-sub">' . esc_html($when) . ' ' . esc_html__('ago', 'lafactory-lister-for-ebay') . '</div>';
            echo '</div>';
            echo '<div class="lflister-w-list-val">' . esc_html($price) . ' ' . esc_html($cur) . '</div>';
            echo '</li>';
        }
        echo '</ul>';
    }

    public static function render_alerts(): void
    {
        $d = self::data();
        $rows = [];
        if (!empty($d['err_listings'])) {
            $rows[] = [
                'icon' => 'warning',
                /* translators: %d: number of listings in error */
                'title' => sprintf(_n('%d listing in error', '%d listings in error', (int)$d['err_listings_count'], 'lafactory-lister-for-ebay'), (int)$d['err_listings_count']),
                'sub'   => __('Check sync logs for details', 'lafactory-lister-for-ebay'),
                'url'   => admin_url('admin.php?page=lflister-sync-logs'),
                'btn'   => __('Fix', 'lafactory-lister-for-ebay'),
                'cls'   => 'danger',
            ];
        }
        if (!empty($d['stale_count'])) {
            $rows[] = [
                'icon' => 'clock',
                'title' => sprintf(
                    /* translators: %d: number of active listings not synced for 14 days */
                    _n('%d listing not synced', '%d listings not synced', (int)$d['stale_count'], 'lafactory-lister-for-ebay'), (int)$d['stale_count']),
                'sub'   => __('Not seen in the last 14 days', 'lafactory-lister-for-ebay'),
                'url'   => admin_url('admin.php?page=lflister-listings&filter=stale'),
                'btn'   => __('View', 'lafactory-lister-for-ebay'),
                'cls'   => 'warn',
            ];
        }
        if (!empty($d['errors_7d'])) {
            $rows[] = [
                'icon' => 'dismiss',
                'title' => sprintf(
                    /* translators: %s: number of failed sync runs in the last 7 days */
                    esc_html(_n('%s sync error this week', '%s sync errors this week', (int)$d['errors_7d'], 'lafactory-lister-for-ebay')),
                    number_format_i18n((int)$d['errors_7d'])),
                'sub'   => __('Review logs', 'lafactory-lister-for-ebay'),
                'url'   => admin_url('admin.php?page=lflister-sync-logs'),
                'btn'   => __('Logs', 'lafactory-lister-for-ebay'),
                'cls'   => 'danger',
            ];
        }
        if (!$rows) {
            echo '<p class="lflister-w-empty lflister-w-empty-ok">' . esc_html__('All good - nothing needs your attention right now.', 'lafactory-lister-for-ebay') . '</p>';
            return;
        }
        echo '<ul class="lflister-w-list">';
        foreach ($rows as $r) {
            echo '<li class="lflister-w-list-row lflister-w-alert lflister-w-alert-' . esc_attr($r['cls']) . '">';
            echo '<div class="lflister-w-list-main">';
            echo '<div class="lflister-w-list-title">' . esc_html($r['title']) . '</div>';
            echo '<div class="lflister-w-list-sub">' . esc_html($r['sub']) . '</div>';
            echo '</div>';
            echo '<a class="button button-small" href="' . esc_url($r['url']) . '">' . esc_html($r['btn']) . '</a>';
            echo '</li>';
        }
        echo '</ul>';
    }

    public static function render_messages(): void
    {
        $d = self::data();
        if (empty($d['messages'])) {
            echo '<p class="lflister-w-empty">' . esc_html__('No buyer messages yet.', 'lafactory-lister-for-ebay') . '</p>';
            return;
        }
        echo '<ul class="lflister-w-list">';
        foreach ($d['messages'] as $m) {
            $initials = strtoupper(mb_substr((string) preg_replace('/\s+/u', '', $m['sender']), 0, 2, 'UTF-8'));
            $when = $m['message_date'] ? human_time_diff((int)$m['message_date'], time()) : '';
            $unread_cls = empty($m['is_read']) ? ' lflister-w-msg-unread' : '';
            echo '<li class="lflister-w-list-row' . esc_html($unread_cls) . '">';
            echo '<span class="lflister-w-avatar">' . esc_html($initials) . '</span>';
            echo '<div class="lflister-w-list-main">';
            echo '<div class="lflister-w-list-title">' . esc_html($m['sender']) . '</div>';
            echo '<div class="lflister-w-list-sub">' . esc_html($m['subject']) . '</div>';
            echo '</div>';
            echo '<div class="lflister-w-list-meta">' . esc_html($when) . '</div>';
            echo '</li>';
        }
        echo '</ul>';
        echo '<a class="lflister-w-footer-link" href="' . esc_url(admin_url('admin.php?page=lflister-messages')) . '">'
            . esc_html__('View all messages', 'lafactory-lister-for-ebay') . ' &rarr;</a>';
    }

    public static function render_health(): void
    {
        // The share of listings that are not in error. The sync error
        // counter has its own line just below and is not part of this ratio.
        $d = self::data();
        $err_rate = $d['total_listings'] > 0
            ? round((int)$d['err_listings_count'] / max((int)$d['total_listings'], 1) * 100, 1)
            : 0.0;
        $ok_rate = 100 - min($err_rate, 100);
        $rows = [
            [__('Listing health', 'lafactory-lister-for-ebay'), number_format_i18n($ok_rate, 1) . '%'],
            [__('Total listings', 'lafactory-lister-for-ebay'), number_format_i18n((int)$d['total_listings'])],
            [__('Assigned products', 'lafactory-lister-for-ebay'), number_format_i18n((int)$d['total_assigned'])],
            [__('Sync errors (7d)', 'lafactory-lister-for-ebay'), number_format_i18n((int)$d['errors_7d'])],
        ];
        echo '<ul class="lflister-w-list">';
        foreach ($rows as [$lbl, $val]) {
            echo '<li class="lflister-w-list-row">';
            echo '<div class="lflister-w-list-main">' . esc_html($lbl) . '</div>';
            echo '<div class="lflister-w-list-val">' . esc_html($val) . '</div>';
            echo '</li>';
        }
        echo '</ul>';
    }

    public static function render_sync_activity(): void
    {
        $d = self::data();
        echo wp_kses(self::sparkline_svg($d['sync_daily'], '#22c55e', 560, 80), self::svg_allowed_html());
        echo '<p class="lflister-w-empty" style="text-align:center;margin-top:8px">'
            . esc_html__('Products synced per day, last 7 days.', 'lafactory-lister-for-ebay') . '</p>';
    }

    public static function render_errors(): void
    {
        $d = self::data();
        echo '<div class="lflister-w-big-num">' . esc_html(number_format_i18n((int)$d['errors_7d'])) . '</div>';
        echo '<p class="lflister-w-empty">' . esc_html__('Sync errors in the last 7 days.', 'lafactory-lister-for-ebay')
            . ' <a href="' . esc_url(admin_url('admin.php?page=lflister-sync-logs')) . '">'
            . esc_html__('Open logs', 'lafactory-lister-for-ebay') . '</a></p>';
    }

    /**
     * Quick actions grid: 8 shortcut buttons to the most common actions.
     */
    public static function render_quick_actions(): void
    {
        $actions = [
            ['icon' => 'update',           'label' => __('Sync now', 'lafactory-lister-for-ebay'),          'url' => admin_url('admin.php?page=lflister-dashboard#sync'), 'class' => 'lflister-run-sync'],
            ['icon' => 'plus-alt2',        'label' => __('New template', 'lafactory-lister-for-ebay'),      'url' => admin_url('admin.php?page=lflister-templates&action=new')],
            ['icon' => 'store',            'label' => __('View listings', 'lafactory-lister-for-ebay'),     'url' => admin_url('admin.php?page=lflister-listings')],
            ['icon' => 'products',         'label' => __('Assign products', 'lafactory-lister-for-ebay'),   'url' => admin_url('admin.php?page=lflister-products')],
            ['icon' => 'download',         'label' => __('Import', 'lafactory-lister-for-ebay'),            'url' => admin_url('admin.php?page=lflister-import')],
            ['icon' => 'migrate',          'label' => __('Migrate', 'lafactory-lister-for-ebay'),           'url' => admin_url('admin.php?page=lflister-tools') . '#import'],
            ['icon' => 'email-alt',        'label' => __('Messages', 'lafactory-lister-for-ebay'),          'url' => admin_url('admin.php?page=lflister-messages')],
        ];
        echo '<div class="lflister-w-qa-grid">';
        foreach ($actions as $a) {
            $cls = 'lflister-w-qa-btn' . (!empty($a['class']) ? ' ' . esc_attr($a['class']) : '');
            echo '<a class="' . esc_attr($cls) . '" href="' . esc_url($a['url']) . '">';
            echo '<span class="dashicons dashicons-' . esc_attr($a['icon']) . '"></span>';
            echo '<span class="lflister-w-qa-lbl">' . esc_html($a['label']) . '</span>';
            echo '</a>';
        }
        echo '</div>';
    }

    /**
     * Store coverage: how much of the WooCommerce catalog is on eBay.
     */
    public static function render_coverage(): void
    {
        $d = self::data();
        $cells = [
            [__('WooCommerce products', 'lafactory-lister-for-ebay'), (int)$d['wc_total']],
            [__('Assigned to templates', 'lafactory-lister-for-ebay'), (int)$d['assigned']],
            [__('Exported to eBay', 'lafactory-lister-for-ebay'), (int)$d['exported']],
            [__('Active on eBay', 'lafactory-lister-for-ebay'), (int)$d['active']],
            [__('Needs export', 'lafactory-lister-for-ebay'), (int)$d['needs_export']],
        ];
        echo '<div class="lflister-w-cov-head">';
        echo '<div class="lflister-w-cov-pct">' . (int)esc_html($d['coverage_pct']) . '%</div>';
        echo '<div class="lflister-w-cov-lbl">' . esc_html__('of your catalog is live on eBay', 'lafactory-lister-for-ebay') . '</div>';
        echo '</div>';
        echo '<ul class="lflister-w-list">';
        foreach ($cells as [$lbl, $val]) {
            echo '<li class="lflister-w-list-row">';
            echo '<div class="lflister-w-list-main">' . esc_html($lbl) . '</div>';
            echo '<div class="lflister-w-list-val">' . esc_html(number_format_i18n((int)$val)) . '</div>';
            echo '</li>';
        }
        echo '</ul>';
        if ((int)$d['needs_export'] > 0) {
            echo '<a class="lflister-w-footer-link" href="' . esc_url(admin_url('admin.php?page=lflister-products')) . '">'
                . esc_html__('Export the remaining products', 'lafactory-lister-for-ebay') . ' &rarr;</a>';
        }
    }

    /**
     * Seller insights: short alerts derived from the dashboard data.
     */
    public static function render_insights(): void
    {
        $d = self::data();
        $rows = [];
        if ((int)$d['stale_count'] > 0) {
            $rows[] = [
                'icon' => 'clock',
                /* translators: %d: number of listings */
                'title' => sprintf(esc_html__('%d listings not synced in 14 days', 'lafactory-lister-for-ebay'), (int)$d['stale_count']),
                'desc' => __('Stale listings may show outdated prices or stock. Run a sync to refresh them.', 'lafactory-lister-for-ebay'),
                'url' => admin_url('admin.php?page=lflister-listings&filter=stale'),
                'btn' => __('View stale listings', 'lafactory-lister-for-ebay'),
            ];
        }
        if ((int)$d['ended_count'] > 0) {
            $rows[] = [
                'icon' => 'update-alt',
                /* translators: %d: number of ended listings */
                'title' => sprintf(esc_html__('%d ended listings ready to relist', 'lafactory-lister-for-ebay'), (int)$d['ended_count']),
                'desc' => __('Re-activate ended listings to recover lost visibility.', 'lafactory-lister-for-ebay'),
                'url' => admin_url('admin.php?page=lflister-listings&status=Ended'),
                'btn' => __('Relist now', 'lafactory-lister-for-ebay'),
            ];
        }
        if ((int)$d['needs_export'] > 0) {
            $rows[] = [
                'icon' => 'upload',
                /* translators: %d: number of products */
                'title' => sprintf(esc_html__('%d products assigned but not yet on eBay', 'lafactory-lister-for-ebay'), (int)$d['needs_export']),
                'desc' => __('Exporting pushes them live with your configured template.', 'lafactory-lister-for-ebay'),
                'url' => admin_url('admin.php?page=lflister-products'),
                'btn' => __('Export now', 'lafactory-lister-for-ebay'),
            ];
        }
        if (!$rows) {
            echo '<p class="lflister-w-empty lflister-w-empty-ok">' . esc_html__('No improvement opportunities right now.', 'lafactory-lister-for-ebay') . '</p>';
            return;
        }
        echo '<ul class="lflister-w-list">';
        foreach ($rows as $r) {
            echo '<li class="lflister-w-list-row" style="align-items:flex-start">';
            echo '<span class="dashicons dashicons-' . esc_attr($r['icon']) . '" style="color:var(--lflister-primary);margin-top:2px"></span>';
            echo '<div class="lflister-w-list-main">';
            echo '<div class="lflister-w-list-title">' . esc_html($r['title']) . '</div>';
            echo '<div class="lflister-w-list-sub">' . esc_html($r['desc']) . '</div>';
            echo '<a class="lflister-w-footer-link" style="margin:4px 0 0;text-align:left" href="' . esc_url($r['url']) . '">' . esc_html($r['btn']) . ' &rarr;</a>';
            echo '</div>';
            echo '</li>';
        }
        echo '</ul>';
    }

    /**
     * 30-day summary: sync results, templates and assigned products at a glance.
     */
    public static function render_summary30(): void
    {
        $d = self::data();
        $cells = [
            [__('Total syncs', 'lafactory-lister-for-ebay'), number_format_i18n((int)$d['total_syncs'])],
            [__('Success rate', 'lafactory-lister-for-ebay'), number_format_i18n((float)$d['success_rate'], 1) . '%'],
            [__('Sync errors', 'lafactory-lister-for-ebay'), number_format_i18n((int)$d['err_syncs'])],
            [__('Templates', 'lafactory-lister-for-ebay'), number_format_i18n((int)$d['templates_count'])],
            [__('Assigned products', 'lafactory-lister-for-ebay'), number_format_i18n((int)$d['total_assigned'])],
        ];
        echo '<div class="lflister-w-summary">';
        foreach ($cells as [$lbl, $val]) {
            echo '<div class="lflister-w-summary-cell">';
            echo '<div class="lflister-w-summary-val">' . esc_html($val) . '</div>';
            echo '<div class="lflister-w-summary-lbl">' . esc_html($lbl) . '</div>';
            echo '</div>';
        }
        echo '</div>';
    }

    /**
     * Token + cron health: connection state and next scheduled sync.
     */
    public static function render_token_health(): void
    {
        $d = self::data();
        $tok_cls = $d['token_state'] === 'ok' ? 'ok' : ($d['token_state'] === 'warn' ? 'warn' : 'err');
        echo '<ul class="lflister-w-list">';
        echo '<li class="lflister-w-list-row">';
        echo '<div class="lflister-w-list-main">' . esc_html__('Auth token', 'lafactory-lister-for-ebay') . '</div>';
        echo '<div class="lflister-w-list-val"><span class="lflister-sync-dot lflister-sync-dot-' . esc_attr($tok_cls) . '" style="display:inline-block;margin-right:6px"></span>'
            . esc_html($d['token_label']) . '</div>';
        echo '</li>';
        echo '<li class="lflister-w-list-row">';
        echo '<div class="lflister-w-list-main">' . esc_html__('Next scheduled sync', 'lafactory-lister-for-ebay') . '</div>';
        $nx = $d['next_cron'] ? esc_html(human_time_diff(time(), (int)$d['next_cron'])) : esc_html__('Not scheduled', 'lafactory-lister-for-ebay');
        echo '<div class="lflister-w-list-val">' . esc_html($nx) . '</div>';
        echo '</li>';
        echo '<li class="lflister-w-list-row">';
        echo '<div class="lflister-w-list-main">' . esc_html__('Sync interval', 'lafactory-lister-for-ebay') . '</div>';
        echo '<div class="lflister-w-list-val">' . esc_html((string)$d['sync_interval']) . '</div>';
        echo '</li>';
        echo '</ul>';
        if ($d['token_state'] !== 'ok') {
            echo '<a class="lflister-w-footer-link" href="' . esc_url(admin_url('admin.php?page=lflister-settings&tab=accounts')) . '">'
                . esc_html__('Reconnect eBay account', 'lafactory-lister-for-ebay') . ' &rarr;</a>';
        }
    }

    /**
     * Import & migrate hub: direct links to the import / migration flows.
     * Import from eBay (existing items on the seller account)
     * Import a full eBay store (bulk import of a seller catalog)
     * Migrate from another listing plugin
     */
    public static function render_import_hub(): void
    {
        $rows = [
            [
                'icon'  => 'download',
                'title' => __('Import from eBay', 'lafactory-lister-for-ebay'),
                'desc'  => __('Pull existing listings into WooCommerce.', 'lafactory-lister-for-ebay'),
                'url'   => admin_url('admin.php?page=lflister-import&tab=products'),
            ],
            [
                'icon'  => 'store',
                'title' => __('Import an eBay store', 'lafactory-lister-for-ebay'),
                'desc'  => __('Bulk import a whole seller catalog.', 'lafactory-lister-for-ebay'),
                'url'   => admin_url('admin.php?page=lflister-import&tab=queue'),
            ],
            [
                'icon'  => 'migrate',
                'title' => __('Migrate from WP-Lister', 'lafactory-lister-for-ebay'),
                'desc'  => __('Pull templates, listings and orders from WP-Lister.', 'lafactory-lister-for-ebay'),
                'url'   => admin_url('admin.php?page=lflister-tools') . '#import',
            ],
        ];
        echo '<ul class="lflister-w-list lflister-w-import-hub">';
        foreach ($rows as $r) {
            echo '<li class="lflister-w-list-row" style="align-items:flex-start">';
            echo '<span class="dashicons dashicons-' . esc_attr($r['icon']) . '" style="color:var(--lflister-primary);margin-top:2px"></span>';
            echo '<div class="lflister-w-list-main">';
            echo '<div class="lflister-w-list-title">' . esc_html($r['title']) . '</div>';
            echo '<div class="lflister-w-list-sub">' . esc_html($r['desc']) . '</div>';
            echo '</div>';
            echo '<a class="button button-small" href="' . esc_url($r['url']) . '">' . esc_html__('Start', 'lafactory-lister-for-ebay') . '</a>';
            echo '</li>';
        }
        echo '</ul>';
    }


    // =====================================================================
    // Hero renderer - called directly from the view
    // =====================================================================

    public static function render_hero(): void
    {
        $d = self::data();
        ?>

        <div class="lflister-status-strip">
            <?php
            // Tile values follow the locale and store conventions: an en_US
            // store reads "1,234" and "$0".
            self::tile(
                __('Active listings', 'lafactory-lister-for-ebay'),
                number_format_i18n((int)$d['active_count']),
                sprintf(
                    /* translators: 1: pending listings count, 2: ended listings count */
                    esc_html__('%1$s pending · %2$s ended', 'lafactory-lister-for-ebay'),
                    number_format_i18n((int)$d['pending_count']),
                    number_format_i18n((int)$d['ended_count'])),
                'store', ''); ?>

            <?php self::tile(
                __('GMV · 30 days', 'lafactory-lister-for-ebay'),
                self::money((float)$d['gmv_30'], 0, (string)($d['gmv_currency'] ?? '')),
                sprintf(
                    /* translators: %s: signed variation, already formatted (e.g. +12.4%) */
                    esc_html__('vs. previous 30 days: %s', 'lafactory-lister-for-ebay'), esc_html(self::signed_pct((float)$d['gmv_delta']))),
                'money-alt', $d['gmv_delta'] < 0 ? 'warn' : ''); ?>

            <?php self::tile(
                __('To ship', 'lafactory-lister-for-ebay'),
                number_format_i18n((int)$d['to_ship']),
                esc_html__('Awaiting shipment', 'lafactory-lister-for-ebay'),
                'cart',
                $d['to_ship'] > 0 ? 'warn' : '',
                $d['to_ship'] > 0
                    ? ['label' => __('Process orders', 'lafactory-lister-for-ebay'), 'url' => admin_url('admin.php?page=lflister-orders')]
                    : []
            ); ?>

            <?php
            // The button label says what it does: it opens the Sync Logs
            // page, it does not repair anything by itself.
            self::tile(
                __('Attention', 'lafactory-lister-for-ebay'),
                number_format_i18n((int)$d['errors_7d']),
                // The number sits above the words: "1" over "Sync errors" read wrong.
                esc_html(_n('Sync error this week', 'Sync errors this week', (int)$d['errors_7d'], 'lafactory-lister-for-ebay')),
                'warning',
                $d['errors_7d'] > 0 ? 'danger' : '',
                $d['errors_7d'] > 0
                    ? ['label' => __('View sync logs', 'lafactory-lister-for-ebay'),
                       'url'   => admin_url('admin.php?page=lflister-sync-logs&log_status=error')]
                    : []
            ); ?>
        </div>
        <?php
    }

    private static function tile(string $label, string $value, string $sub, string $icon, string $state, array $cta = []): void
    {
        $cls = 'lflister-stat-tile' . ($state ? ' lflister-stat-' . $state : '');
        echo '<div class="' . esc_attr($cls) . '">';
        echo '<div class="lflister-stat-tile-top"><span class="dashicons dashicons-' . esc_attr($icon) . '"></span>'
            . esc_html($label) . '</div>';
        echo '<div class="lflister-stat-tile-val">' . esc_html($value) . '</div>';
        echo '<div class="lflister-stat-tile-sub">' . esc_html($sub) . '</div>';
        if (!empty($cta['label']) && !empty($cta['url'])) {
            echo '<a class="lflister-stat-tile-cta" href="' . esc_url($cta['url']) . '">'
                . esc_html($cta['label']) . ' &rarr;</a>';
        }
        echo '</div>';
    }

    /**
     * The elements and attributes sparkline_svg() writes, for wp_kses() at
     * output: wp_kses_post() has no SVG in its list.
     */
    private static function svg_allowed_html(): array
    {
        return [
            'svg'            => ['viewbox' => true, 'preserveaspectratio' => true, 'class' => true],
            'defs'           => [],
            'lineargradient' => ['id' => true, 'x1' => true, 'x2' => true, 'y1' => true, 'y2' => true],
            'stop'           => ['offset' => true, 'stop-color' => true, 'stop-opacity' => true],
            'path'           => ['d' => true, 'fill' => true],
            'polyline'       => ['points' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linejoin' => true, 'stroke-linecap' => true],
        ];
    }

    /** Minimal SVG sparkline/area chart. */
    public static function sparkline_svg(array $values, string $color = '#5b8cff', int $width = 600, int $height = 120): string
    {
        if (empty($values)) return '';
        $n = count($values);
        $max = max($values) ?: 1;
        $pts = [];
        foreach ($values as $i => $v) {
            $x = (int)round($i / max($n - 1, 1) * $width);
            $y = (int)round($height - ($v / $max) * ($height - 8) - 4);
            $pts[] = "$x,$y";
        }
        $poly = implode(' ', $pts);
        $first = explode(',', $pts[0]);
        $last  = explode(',', end($pts));
        $area  = "M{$pts[0]} " . implode(' L', array_slice($pts, 1)) . " L{$last[0]},{$height} L{$first[0]},{$height} Z";
        $gid   = 'lflister-spark-' . wp_rand(1000, 9999);
        return '<svg viewBox="0 0 ' . $width . ' ' . $height . '" preserveAspectRatio="none" class="lflister-w-spark">'
            . '<defs><linearGradient id="' . $gid . '" x1="0" x2="0" y1="0" y2="1">'
            . '<stop offset="0%" stop-color="' . esc_attr($color) . '" stop-opacity=".4"/>'
            . '<stop offset="100%" stop-color="' . esc_attr($color) . '" stop-opacity="0"/>'
            . '</linearGradient></defs>'
            . '<path d="' . $area . '" fill="url(#' . $gid . ')"/>'
            . '<polyline points="' . $poly . '" fill="none" stroke="' . esc_attr($color) . '" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>'
            . '</svg>';
    }
}
