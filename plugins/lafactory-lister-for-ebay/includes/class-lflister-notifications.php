<?php
/**
 * The single source of merchant notifications.
 *
 * One definition per bucket, one query per bucket, and every display surface
 * (admin bar, side menu, bell, REST) reads the same snapshot, so the counters
 * shown on one screen always agree with each other.
 *
 * The counts come from the database, never from browser storage: storage is
 * shared by every site on the same origin, so it cannot describe one install.
 */

defined('ABSPATH') || exit;

class LFLISTER_Notifications
{
    /**
     * Beyond this threshold the badge displays "N+" instead of the exact
     * figure, the same convention as the other badges of the admin screens.
     */
    const BADGE_CAP = 99;

    /** A token expiring in less than N seconds deserves a warning. */
    const TOKEN_WARN_WINDOW = 3 * DAY_IN_SECONDS;

    /** Observation window for synchronisation failures. */
    const SYNC_WINDOW = DAY_IN_SECONDS;

    /**
     * Full snapshot: counters + displayable items.
     *
     * Memoised for the duration of the PHP request: `enqueue_base_assets()`,
     * `render_admin_bar()` and `register_menus()` all three call it on the same
     * page load.
     *
     * @param bool $fresh Ignore the memoisation.
     * @return array{counts: array<string,int>, total: int, badge: string, items: array<int,array<string,mixed>>}
     */
    public static function snapshot(bool $fresh = false): array
    {
        static $memo = null;
        if ($memo !== null && !$fresh) {
            return $memo;
        }

        $counts = [
            'errors'   => self::count_listing_errors(),
            'to_ship'  => self::count_orders_to_ship(),
            'unread'   => self::count_unread_messages(),
            'sync'     => self::count_failed_syncs(),
            'accounts' => self::count_expiring_tokens(),
        ];
        $total = array_sum($counts);

        $snap = [
            'counts' => $counts,
            'total'  => $total,
            'badge'  => self::badge($total),
            'items'  => self::items($counts),
        ];

        if (!$fresh) {
            $memo = $snap;
        }
        return $snap;
    }

    /**
     * Badge rendering. "0" is not displayed (the caller tests `total`), and
     * beyond the ceiling we say "99+" rather than lie with "99".
     */
    public static function badge(int $total): string
    {
        return $total > self::BADGE_CAP ? self::BADGE_CAP . '+' : (string)$total;
    }

    // ── Buckets ──────────────────────────────────────────────────────────────

    /** Listings whose publication failed. */
    public static function count_listing_errors(): int
    {
        global $wpdb;
        if (!self::table('lflister_listings')) return 0;
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is $wpdb->prefix plus a fixed plugin table name, checked with SHOW TABLES; prepare() cannot bind an identifier.
        return (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$wpdb->prefix}lflister_listings` WHERE status IN ('Error','error')");
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
     * The one definition of an order still to ship, for every counter (bell,
     * admin bar, dashboard tile, sync figures). The cache holds two
     * vocabularies: the Fulfillment API's (NOT_STARTED, IN_PROGRESS,
     * FULFILLED) from the REST importer, and the Trading one (Shipped,
     * Completed...) from the older writers. An order shipped from Seller Hub
     * reads FULFILLED with no shipped_at; it is shipped all the same.
     */
    const TO_SHIP_SQL = "shipped_at IS NULL AND LOWER(COALESCE(order_status,'')) NOT IN ('shipped','fulfilled','cancelled','canceled','cancelledbybuyer','completed','complete','refunded')";

    /**
     * Orders to ship.
     *
     * Single definition: the order has no shipping date and its status is
     * neither shipped, cancelled, completed nor refunded. The status is
     * compared in lower case because eBay reports it under several spellings,
     * and a cancelled order also has no shipping date.
     */
    public static function count_orders_to_ship(): int
    {
        global $wpdb;
        if (!self::table('lflister_orders')) return 0;
        return (int)$wpdb->get_var(
            "SELECT COUNT(*) FROM `{$wpdb->prefix}lflister_orders` WHERE shipped_at IS NULL AND LOWER(COALESCE(order_status,'')) NOT IN ('shipped','fulfilled','cancelled','canceled','cancelledbybuyer','completed','complete','refunded')"
        );
    }

    /** Unread buyer messages. */
    public static function count_unread_messages(): int
    {
        global $wpdb;
        if (!self::table('lflister_messages')) return 0;
        return (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$wpdb->prefix}lflister_messages` WHERE is_read = 0");
    }

    /**
     * Failed synchronisation runs over the last 24 h.
     *
     * Same error verdict as the "Sync Logs" page (LFLISTER_Sync::SQL_TRUE_ERROR,
     * written out here), so the bell never announces errors the log does not
     * show. `started` is a unix integer, not a datetime: no DATE()/NOW() here.
     */
    public static function count_failed_syncs(): int
    {
        global $wpdb;
        if (!self::table('lflister_sync_log') || !class_exists('LFLISTER_Sync')) return 0;
        $since = time() - self::SYNC_WINDOW;
        return (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$wpdb->prefix}lflister_sync_log` WHERE started >= %d AND (NOT (COALESCE(status,'') = 'running') AND NOT (COALESCE(status,'') IN ('ok','success')) AND NOT (COALESCE(status,'') IN ('skipped','noop')) AND NOT (COALESCE(status,'') = 'warning'))",
            $since
        ));
    }

    /** eBay accounts that will really have to be reconnected within 3 days. */
    public static function count_expiring_tokens(): int
    {
        global $wpdb;
        if (!self::table('lflister_accounts')) return 0;
        $accounts = $wpdb->get_results(
            "SELECT refresh_token, refresh_token_expires_at, token_expires_at FROM `{$wpdb->prefix}lflister_accounts`",
            ARRAY_A
        );
        $count = 0;
        foreach ((array)$accounts as $account) {
            if (self::token_needs_reconnect($account)) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * The eBay access token lives about two hours and renews itself. As long
     * as a valid refresh token exists, its own expiry is the only one that
     * forces a human reconnection.
     *
     * @param array<string,mixed> $account
     */
    public static function token_needs_reconnect(array $account, ?int $now = null): bool
    {
        $now = $now ?? time();
        $has_refresh = trim((string)($account['refresh_token'] ?? '')) !== '';
        $expires = $has_refresh
            ? (int)($account['refresh_token_expires_at'] ?? 0)
            : (int)($account['token_expires_at'] ?? 0);

        // Zero means "expiry unknown" or "never connected", not a proven
        // imminent reconnection.
        return $expires > 0 && $expires <= $now + self::TOKEN_WARN_WINDOW;
    }

    // ── Displayable items ────────────────────────────────────────────────────

    /**
     * One item per non-empty bucket. With no data there is no item, and the
     * panel shows its empty state.
     *
     * @param array<string,int> $counts
     * @return array<int,array<string,mixed>>
     */
    public static function items(array $counts): array
    {
        $items = [];

        if (!empty($counts['errors'])) {
            $n = (int)$counts['errors'];
            $items[] = [
                'id'    => 'listing-errors',
                'kind'  => 'errors',
                'level' => 'error',
                'count' => $n,
                'text'  => sprintf(
                    /* translators: %d = number of listings in error */
                    _n('%d listing failed to publish on eBay',
                       '%d listings failed to publish on eBay', $n, 'lafactory-lister-for-ebay'), (int)$n),
                'href'  => admin_url('admin.php?page=lflister-listings&status=Error'),
                'cta'   => __('Review', 'lafactory-lister-for-ebay'),
            ];
        }

        if (!empty($counts['to_ship'])) {
            $n = (int)$counts['to_ship'];
            $items[] = [
                'id'    => 'orders-to-ship',
                'kind'  => 'orders',
                'level' => 'warning',
                'count' => $n,
                'text'  => sprintf(
                    /* translators: %d = number of orders awaiting shipment */
                    _n('%d eBay order is waiting to be shipped',
                       '%d eBay orders are waiting to be shipped', $n, 'lafactory-lister-for-ebay'), (int)$n),
                'href'  => admin_url('admin.php?page=lflister-orders'),
                'cta'   => __('Open orders', 'lafactory-lister-for-ebay'),
            ];
        }

        if (!empty($counts['unread'])) {
            $n = (int)$counts['unread'];
            $items[] = [
                'id'    => 'unread-messages',
                'kind'  => 'messages',
                'level' => 'info',
                'count' => $n,
                'text'  => sprintf(
                    /* translators: %d = number of unread buyer messages */
                    _n('%d unread buyer message',
                       '%d unread buyer messages', $n, 'lafactory-lister-for-ebay'), (int)$n),
                'href'  => admin_url('admin.php?page=lflister-messages'),
                'cta'   => __('Read', 'lafactory-lister-for-ebay'),
            ];
        }

        if (!empty($counts['sync'])) {
            $n = (int)$counts['sync'];
            $items[] = [
                'id'    => 'sync-failures',
                'kind'  => 'system',
                'level' => 'error',
                'count' => $n,
                'text'  => sprintf(
                    /* translators: %d = number of failed sync runs in the last 24 hours */
                    _n('%d sync run failed in the last 24 hours',
                       '%d sync runs failed in the last 24 hours', $n, 'lafactory-lister-for-ebay'), (int)$n),
                'href'  => admin_url('admin.php?page=lflister-sync-logs'),
                'cta'   => __('View logs', 'lafactory-lister-for-ebay'),
            ];
        }

        if (!empty($counts['accounts'])) {
            $n = (int)$counts['accounts'];
            $items[] = [
                'id'    => 'token-expiry',
                'kind'  => 'account',
                'level' => 'warning',
                'count' => $n,
                'text'  => sprintf(
                    /* translators: %d = number of eBay accounts whose token expires soon */
                    _n('%d eBay account needs to be reconnected soon',
                       '%d eBay accounts need to be reconnected soon', $n, 'lafactory-lister-for-ebay'), (int)$n),
                'href'  => admin_url('admin.php?page=lflister-settings&tab=accounts'),
                'cta'   => __('Reconnect', 'lafactory-lister-for-ebay'),
            ];
        }

        return $items;
    }

    // ── Payload JS ───────────────────────────────────────────────────────────

    /**
     * What `wp_localize_script` sets under `window.LFLISTER_NOTIF`. It is the only
     * source of the bell panel on the client side.
     */
    public static function js_payload(): array
    {
        $snap = self::snapshot();
        return [
            'counts' => $snap['counts'],
            'total'  => $snap['total'],
            'badge'  => $snap['badge'],
            'items'  => $snap['items'],
            'i18n'   => [
                'title'         => __('Notifications', 'lafactory-lister-for-ebay'),
                'close'         => __('Close notifications', 'lafactory-lister-for-ebay'),
                'bell'          => __('Notifications', 'lafactory-lister-for-ebay'),
                'empty_title'   => __('Nothing needs your attention', 'lafactory-lister-for-ebay'),
                'empty_lead'    => __('Listing errors, orders to ship and unread buyer messages show up here.', 'lafactory-lister-for-ebay'),
                'session_title' => __('This session', 'lafactory-lister-for-ebay'),
                'clear'         => __('Clear session activity', 'lafactory-lister-for-ebay'),
                /* translators: %s = notification count, e.g. "3" or "99+" */
                'badge_label'   => __('%s notifications', 'lafactory-lister-for-ebay'),
            ],
        ];
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Full table name if it exists, empty string otherwise. A plugin that has
     * just been activated does not have all its tables yet: a COUNT on a
     * missing table returns a MySQL warning and a wrong badge.
     *
     * @return string
     */
    private static function table(string $suffix): string
    {
        global $wpdb;
        static $cache = [];
        if (!$wpdb) return '';
        if (isset($cache[$suffix])) return $cache[$suffix];

        $full = $wpdb->prefix . $suffix;
        $seen = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $full));
        return $cache[$suffix] = ($seen === $full ? $full : '');
    }
}
