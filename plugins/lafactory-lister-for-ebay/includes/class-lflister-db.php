<?php
/**
 * Database schema and migrations for LaFactory Lister.
 */

defined('ABSPATH') || exit;

class LFLISTER_DB
{
    /**
     * Table names (without prefix).
     */
    const TABLES = [
        'templates'          => 'lflister_templates',
        'template_products'  => 'lflister_template_products',
        'listings'           => 'lflister_listings',
        'import_queue'       => 'lflister_import_queue',
        'sync_log'           => 'lflister_sync_log',
        'categories'         => 'lflister_categories',
        'sites'              => 'lflister_sites',
        'accounts'           => 'lflister_accounts',
        'category_aspects'   => 'lflister_category_aspects',
        'category_map'       => 'lflister_category_map',
        'price_rules'        => 'lflister_price_rules',
        'stock_reservations' => 'lflister_stock_reservations',
        'shipping_services'  => 'lflister_shipping_services',
        'schema_version'     => 'lflister_schema_version',
        'messages'           => 'lflister_messages',
        'orders'             => 'lflister_orders',
        'shipping'           => 'lflister_shipping',
        'jobs'               => 'lflister_jobs',
        // Item-level transaction log (separate from orders).
        'transactions'       => 'lflister_transactions',
        // Stock change history (push to eBay).
        'stocks_log'         => 'lflister_stocks_log',
        // Raw API call log (lightweight, no XML bodies).
        'api_log'            => 'lflister_api_log',
        // Register of the UTC calibration. A TABLE rather than an option,
        // because an option can be lost (see normalize_datetime_columns).
        'time_calibration'   => 'lflister_time_calibration',
    ];

    /**
     * Get prefixed table name.
     */
    public static function table(string $key): string
    {
        global $wpdb;

        // A strict WHITELIST. The phpcs annotations that describe table names
        // as coming from "a fixed whitelist" rely on this: the method never
        // returns a name that is not declared in self::TABLES.
        //
        // An unknown key (a typo such as `product_templates`) returns an
        // empty string, which makes the query fail loudly, and says so under
        // WP_DEBUG instead of resolving to a table that does not exist.
        if (!isset(self::TABLES[$key])) {
            _doing_it_wrong(
                __METHOD__,
                esc_html('Unknown table key: ' . $key),
                '1.111.22'
            );
            return '';
        }

        return $wpdb->prefix . self::TABLES[$key];
    }

    /*
     * No utf8mb4 connection wrapper is needed. A connection in utf8mb3 writing
     * into a utf8mb4 column would replace every 4-byte character (emoji) with
     * '?', but WordPress promotes 'utf8' to 'utf8mb4' in
     * wpdb::determine_charset() whenever the server supports it, and
     * get_charset_collate() only creates utf8mb4 columns in that same case.
     * The connection and the columns always agree.
     */

    /**
     * Does this column exist? This belongs to the schema layer, not to the
     * callers: an up-to-date install and an install that has not yet run the
     * migration must behave differently, and this is where that is known.
     */
    public static function column_exists(string $table, string $column): bool
    {
        global $wpdb;
        return (bool)$wpdb->get_var($wpdb->prepare(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s",
            $table, $column
        ));
    }

    /**
     * Does this table exist?
     */
    public static function table_exists(string $table): bool
    {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    /**
     * The ONLY write path that stamps dates.
     *
     * A MySQL default (`DEFAULT current_timestamp()`) would use the database
     * server timezone while PHP uses the site timezone: two clocks in one
     * table. These three methods replace direct calls to
     * `$wpdb->insert/update/replace` on timestamped tables: the date is
     * written by PHP, in UTC, once, in one place.
     *
     * A caller that supplies `created_at` itself keeps control (an import,
     * where the original date matters more than the import date).
     *
     * @param string     $table PREFIXED table name.
     * @param array      $data  Columns to write.
     * @param array|null $fmt   wpdb formats, extended when columns are added.
     * @return int|false Number of rows written, false on failure.
     */
    public static function insert(string $table, array $data, ?array $fmt = null)
    {
        global $wpdb;
        [$data, $added] = LFLISTER_Time::stamp($table, $data, false);
        $fmt = self::extend_format($fmt, $added);
        return $fmt === null ? $wpdb->insert($table, $data) : $wpdb->insert($table, $data, $fmt);
    }

    /**
     * Same for an UPDATE: only the `updated_at` column is refreshed.
     *
     * The schema has no `ON UPDATE current_timestamp()` clause (it would use
     * the wrong timezone), so without this `updated_at` would stay at the
     * creation date.
     */
    public static function update(string $table, array $data, array $where, ?array $fmt = null, ?array $where_fmt = null)
    {
        global $wpdb;
        [$data, $added] = LFLISTER_Time::stamp($table, $data, true);
        $fmt = self::extend_format($fmt, $added);
        if ($fmt === null) {
            return $wpdb->update($table, $data, $where);
        }
        return $where_fmt === null
            ? $wpdb->update($table, $data, $where, $fmt)
            : $wpdb->update($table, $data, $where, $fmt, $where_fmt);
    }

    /** Same for a REPLACE (insert-or-replace: the row is new every time). */
    public static function replace(string $table, array $data, ?array $fmt = null)
    {
        global $wpdb;
        [$data, $added] = LFLISTER_Time::stamp($table, $data, false);
        $fmt = self::extend_format($fmt, $added);
        return $fmt === null ? $wpdb->replace($table, $data) : $wpdb->replace($table, $data, $fmt);
    }

    /**
     * Extend a list of wpdb formats by the number of columns just added.
     * Otherwise a caller passing POSITIONAL formats would see its values
     * shifted by one, and a date written into the next column is worse than
     * no date at all.
     */
    private static function extend_format(?array $fmt, int $added): ?array
    {
        if ($fmt === null || $added <= 0) {
            return $fmt;
        }
        // Named formats: wpdb finds them by key, nothing to extend.
        if (array_keys($fmt) !== range(0, count($fmt) - 1)) {
            return $fmt;
        }
        return array_merge($fmt, array_fill(0, $added, '%s'));
    }

    /**
     * Write an eBay order into the `lflister_orders` cache.
     *
     * This table is read by the dashboard widget, the pending orders counter
     * and the order detail, among others. This is the method that fills it.
     *
     * `marketplace_fee` carries the ACTUAL amount charged by eBay
     * (`totalMarketplaceFee` from the Fulfillment API) and stays NULL when the
     * order does not provide it. That NULL / 0 distinction lets the P&L card
     * show NO fee line rather than a plausible-looking figure.
     *
     * @param array $row Columns already normalised by the caller.
     * @return bool True when the row is written.
     */
    public static function cache_ebay_order(array $row): bool
    {
        global $wpdb;

        $table = self::table('orders');
        if (!self::table_exists($table)) {
            return false;
        }

        $formats = [
            'ebay_order_id'    => '%s',
            'order_status'     => '%s',
            'buyer'            => '%s',
            'total_price'      => '%f',
            'sale_price'       => '%f',
            'currency'         => '%s',
            'item_count'       => '%d',
            'shipping_service' => '%s',
            'order_date'       => '%s',
            'wc_order_id'      => '%d',
            'account_id'       => '%d',
            'marketplace_fee'  => '%f',
            'synced_at'        => '%d',
        ];

        $data = [];
        foreach ($formats as $column => $format) {
            if (!array_key_exists($column, $row)) {
                continue;
            }
            if (in_array($column, ['account_id', 'marketplace_fee'], true)
                && !self::column_exists($table, $column)) {
                continue;
            }
            $data[$column] = $row[$column];
        }

        if (empty($data['ebay_order_id']) || (int)($data['account_id'] ?? 0) <= 0) {
            return false;
        }

        $now = gmdate('Y-m-d H:i:s');
        if (self::column_exists($table, 'created_at')) {
            $data['created_at'] = $now;
            $formats['created_at'] = '%s';
        }
        if (self::column_exists($table, 'updated_at')) {
            $data['updated_at'] = $now;
            $formats['updated_at'] = '%s';
        }

        // The identity columns and the creation date are never rewritten.
        $changes = array_diff_key($data, ['ebay_order_id' => true, 'account_id' => true, 'created_at' => true]);
        if (!$changes) {
            return false;
        }
        $insert_formats = [];
        foreach (array_keys($data) as $column) {
            $insert_formats[] = $formats[$column] ?? '%s';
        }
        $change_formats = [];
        foreach (array_keys($changes) as $column) {
            $change_formats[] = $formats[$column] ?? '%s';
        }

        // Migration 060 added account_id with DEFAULT 0 and no backfill: a
        // row cached before it is (0, order). The same order imported again
        // is (account, order), a second row, and GMV and order counts double
        // until it leaves the import window. The legacy row is adopted by
        // the account eBay just returned it for instead.
        $legacy_id = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}lflister_orders WHERE account_id = 0 AND ebay_order_id = %s LIMIT 1",
            (string)$data['ebay_order_id']
        ));
        if ($legacy_id > 0) {
            $owned_id = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}lflister_orders WHERE account_id = %d AND ebay_order_id = %s LIMIT 1",
                (int)$data['account_id'],
                (string)$data['ebay_order_id']
            ));
            if ($owned_id === 0) {
                $wpdb->update($table, ['account_id' => (int)$data['account_id']], ['id' => $legacy_id], ['%d'], ['%d']);
            } else {
                // Already doubled: keep the account's row, with the shop
                // order link the legacy row may be the only one to carry.
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$wpdb->prefix}lflister_orders o JOIN {$wpdb->prefix}lflister_orders legacy ON legacy.id = %d
                        SET o.wc_order_id = legacy.wc_order_id
                      WHERE o.id = %d AND COALESCE(o.wc_order_id, 0) = 0 AND COALESCE(legacy.wc_order_id, 0) > 0",
                    $legacy_id,
                    $owned_id
                ));
                $wpdb->delete($table, ['id' => $legacy_id], ['%d']);
            }
        }

        $account_key = (int)$data['account_id'];
        $order_key = (string)$data['ebay_order_id'];
        $existing_id = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}lflister_orders WHERE account_id = %d AND ebay_order_id = %s LIMIT 1",
            $account_key,
            $order_key
        ));
        $written = false;
        if ($existing_id === 0) {
            $written = $wpdb->insert($table, $data, $insert_formats) !== false;
            if (!$written) {
                // A concurrent request may have created the row first.
                $existing_id = (int)$wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM {$wpdb->prefix}lflister_orders WHERE account_id = %d AND ebay_order_id = %s LIMIT 1",
                    $account_key,
                    $order_key
                ));
            }
        }
        if ($existing_id > 0) {
            $written = $wpdb->update($table, $changes, ['id' => $existing_id], $change_formats, ['%d']) !== false;
        }
        if (!$written) {
            lflister_log('[LaFactory Lister WC][db] lflister_orders cache upsert FAILED for eBay order '
                . $data['ebay_order_id'] . ' account=' . (int)$data['account_id'] . ': ' . $wpdb->last_error);
            return false;
        }

        // A pre-migration global unique key could conflict with another account.
        // Never report success unless the exact composite identity now exists.
        $verified = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}lflister_orders WHERE account_id = %d AND ebay_order_id = %s LIMIT 1",
            (int)$data['account_id'],
            (string)$data['ebay_order_id']
        ));
        return !empty($verified);
    }

    /**
     * Plugin activation: create all tables.
     */
    public static function activate(): void
    {
        self::create_tables();
        self::seed_sites();
        self::run_migrations();
        // `lflister_version` is NOT written here, in the first activation hook: a
        // fatal in a later hook would leave a half-written database with a
        // version stamp that disables maybe_update(). The stamp is written by
        // mark_install_complete(), the last hook to run.
        // Default auto-sync interval on first install, so the "Auto-sync cron
        // is not scheduled" warning does not greet every new install. Do NOT
        // overwrite an existing value on updates.
        if (get_option('lflister_sync_interval', null) === null) {
            update_option('lflister_sync_interval', '6h');
        }
        // A shop installs this plugin to SELL, so a new install starts in
        // production. Sandbox is eBay's test environment: nothing listed there
        // is real and nothing sells, which makes it a poor place to land
        // without asking for it.
        //
        // Stamped on a FRESH install only: `lflister_install_complete` is absent
        // exactly once, at the first activation. A merchant deliberately
        // working in sandbox is therefore never flipped into production by a
        // plain deactivate and reactivate.
        if (get_option('lflister_install_complete', '') === ''
            && get_option('lflister_listing_mode', null) === null) {
            update_option('lflister_listing_mode', 'P');
        }
        // The shop front links to eBay only once the merchant asks for it: a
        // fresh install starts with the badge and the button off. add_option()
        // never overwrites, and an existing shop keeps what it already shows.
        if (get_option('lflister_install_complete', '') === '') {
            add_option('lflister_frontend_badge', 'off');
            add_option('lflister_frontend_buy_button', 'off');
        }
        // Schedule cron if configured (always true on a fresh install).
        $schedule = LFLISTER_Settings::cron_schedule_for_interval(get_option('lflister_sync_interval', 'disabled'));
        if ($schedule !== '' && !wp_next_scheduled('lflister_cron_sync')) {
            wp_schedule_event(time(), $schedule, 'lflister_cron_sync');
        }
    }

    /**
     * Last activation hook to run.
     *
     * `lflister_install_complete` can only be written from here, that is once the
     * four previous hooks have run without a fatal error. maybe_update()
     * requires both options, so an interrupted activation is completed on
     * the next load, even without a version change.
     */
    public static function mark_install_complete(): void
    {
        update_option('lflister_version', LFLISTER_VERSION);
        update_option('lflister_install_complete', LFLISTER_VERSION);
    }

    /**
     * Find the WooCommerce order linked to an exact eBay account/order pair.
     * Returns 0 if not found.
     */
    public static function get_wc_order_by_ebay_id(string $ebay_order_id, int $account_id): int
    {
        if ($ebay_order_id === '' || $account_id <= 0) {
            return 0;
        }

        // Our own mapping first. `wc_get_orders(['meta_query' => ...])` is
        // answered with `_doing_it_wrong` by WooCommerce 9.2 on the post store,
        // and the notice repeats on every imported order.
        global $wpdb;
        $mapped = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT wc_order_id FROM {$wpdb->prefix}lflister_orders WHERE ebay_order_id = %s AND account_id = %d AND wc_order_id > 0 LIMIT 1",
            $ebay_order_id,
            $account_id
        ));
        if ($mapped > 0) {
            return $mapped;
        }

        // Fallback for an order whose mapping row has no `wc_order_id`.
        // Returning 0 here would let the importer create a SECOND WooCommerce
        // order for an eBay order it already holds, so the meta still has to
        // be consulted, through the order store actually in use, since
        // neither query works on both.
        if (class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class)
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $orders = wc_get_orders([
                'limit'      => 1,
                'return'     => 'ids',
                'meta_query' => [
                    'relation' => 'AND',
                    [
                        'key'     => '_lflister_ebay_order_id',
                        'value'   => $ebay_order_id,
                        'compare' => '=',
                    ],
                    [
                        'key'     => '_lflister_account_id',
                        'value'   => $account_id,
                        'compare' => '=',
                        'type'    => 'NUMERIC',
                    ],
                ],
            ]);
            return !empty($orders) ? (int)reset($orders) : 0;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the post store keeps order meta in postmeta and exposes no supported query for two keys at once; the alternative is a notice on every imported order.
        $found = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT pm.post_id FROM {$wpdb->postmeta} pm
               INNER JOIN {$wpdb->postmeta} acc
                       ON acc.post_id = pm.post_id AND acc.meta_key = '_lflister_account_id'
              WHERE pm.meta_key = '_lflister_ebay_order_id' AND pm.meta_value = %s
                AND acc.meta_value = %d
              LIMIT 1",
            $ebay_order_id,
            $account_id
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $found;
    }
    /**
     * Plugin deactivation: clear cron.
     */
    public static function deactivate(): void
    {
        wp_clear_scheduled_hook('lflister_cron_sync');
        // A deactivated plugin must not delete anything any more.
        wp_clear_scheduled_hook('lflister_template_trash_cron');
        // Same for the API call log retention.
        wp_clear_scheduled_hook('lflister_api_log_cron');
        // Every other scheduled hook of the plugin is cleared as well.
        wp_clear_scheduled_hook('lflister_token_refresh_cron');
        wp_clear_scheduled_hook('lflister_cron_inventory_check');
        // These two are single events scheduled WITH arguments, which
        // wp_clear_scheduled_hook() without the same arguments leaves in place.
        wp_unschedule_hook('lflister_retry_stock_push');
        wp_unschedule_hook('lflister_onboarding_sample_import');
    }

    /**
     * Create all custom tables using dbDelta.
     */
    private static function create_tables(): void
    {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        // The `lflister_schema_version` table is not created: version tracking is
        // the `lflister_version` option, and each migration checks
        // information_schema itself before acting. The key stays declared in
        // self::TABLES so drop_all_tables() and dead_storage_audit() can still
        // remove it on installs that already have it.

        // eBay sites reference
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_sites (
            site_id int(11) unsigned NOT NULL,
            site varchar(64) NOT NULL DEFAULT '',
            PRIMARY KEY (site_id)
        ) {$charset_collate};");

        // Templates
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_templates (
            template_id int(11) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(255) NOT NULL DEFAULT '',
            status char(1) NOT NULL DEFAULT 'A',
            site_id int(11) unsigned NOT NULL DEFAULT 0,
            use_as_default char(1) NOT NULL DEFAULT 'N',
            root_category int(11) unsigned NOT NULL DEFAULT 0,
            category int(11) unsigned NOT NULL DEFAULT 0,
            root_sec_category int(11) unsigned NOT NULL DEFAULT 0,
            sec_category int(11) unsigned NOT NULL DEFAULT 0,
            ebay_duration varchar(255) NOT NULL DEFAULT '',
            payment_methods varchar(255) NOT NULL DEFAULT '',
            condition_id int(11) unsigned NOT NULL DEFAULT 0,
            dispatch_days smallint(3) unsigned NOT NULL DEFAULT 0,
            shipping_type char(1) NOT NULL DEFAULT 'F',
            shippings varchar(255) NOT NULL DEFAULT '',
            international_shippings varchar(255) NOT NULL DEFAULT '',
            free_shipping char(1) NOT NULL DEFAULT 'Y',
            shipping_cost double NOT NULL DEFAULT 0,
            shipping_cost_additional double NOT NULL DEFAULT 0,
            international_shipping_cost double NOT NULL DEFAULT 0,
            international_shipping_cost_additional double NOT NULL DEFAULT 0,
            international_shipping_locations text,
            return_policy varchar(255) DEFAULT NULL,
            contact_time varchar(255) DEFAULT NULL,
            refund_method varchar(255) DEFAULT NULL,
            cost_paid_by varchar(255) DEFAULT NULL,
            return_policy_descr text,
            currency char(3) NOT NULL DEFAULT '',
            price_markup_type varchar(10) NOT NULL DEFAULT 'none',
            price_markup_value decimal(10,2) NOT NULL DEFAULT 0.00,
            price_rounding varchar(20) NOT NULL DEFAULT 'none',
            oos_action varchar(20) NOT NULL DEFAULT 'zero_qty',
            enable_best_offer char(1) NOT NULL DEFAULT 'N',
            best_offer_auto_accept decimal(12,2) DEFAULT NULL,
            best_offer_auto_decline decimal(12,2) DEFAULT NULL,
            auto_relist char(1) NOT NULL DEFAULT 'N',
            listing_type varchar(32) NOT NULL DEFAULT 'FixedPriceItem',
            auction_start_price decimal(12,2) DEFAULT NULL,
            auction_reserve_price decimal(12,2) DEFAULT NULL,
            postal_code varchar(20) NOT NULL DEFAULT '',
            max_images tinyint(2) NOT NULL DEFAULT 12,
            private_listing char(1) NOT NULL DEFAULT 'N',
            subtitle varchar(55) NOT NULL DEFAULT '',
            store_category_id int(11) unsigned NOT NULL DEFAULT 0,
            store_category2_id int(11) unsigned NOT NULL DEFAULT 0,
            use_business_policies char(1) NOT NULL DEFAULT 'N',
            shipping_profile_id bigint(20) unsigned NOT NULL DEFAULT 0,
            shipping_profile_tiers text,
            return_profile_id bigint(20) unsigned NOT NULL DEFAULT 0,
            payment_profile_id bigint(20) unsigned NOT NULL DEFAULT 0,
            condition_description text,
            item_specifics text,
            schedule_offset_hours smallint(6) NOT NULL DEFAULT 0,
            use_variations char(1) NOT NULL DEFAULT 'N',
            title_prefix varchar(40) NOT NULL DEFAULT '',
            title_suffix varchar(40) NOT NULL DEFAULT '',
            item_location_city varchar(100) NOT NULL DEFAULT '',
            item_location_country char(2) NOT NULL DEFAULT '',
            qty_mode varchar(10) NOT NULL DEFAULT 'auto',
            qty_fixed smallint(5) unsigned NOT NULL DEFAULT 1,
            description_template mediumtext,
            promoted_listings_enabled char(1) NOT NULL DEFAULT 'N',
            promoted_listings_bid_pct decimal(5,2) NOT NULL DEFAULT 0.00,
            promoted_listings_model varchar(32) NOT NULL DEFAULT 'COST_PER_SALE',
            auto_relist_qty smallint(5) unsigned NOT NULL DEFAULT 1,
            relist_min_stock smallint(5) unsigned NOT NULL DEFAULT 0,
            sync_price char(1) NOT NULL DEFAULT 'Y',
            sync_enabled char(1) NOT NULL DEFAULT 'Y',
            sync_stock char(1) NOT NULL DEFAULT 'Y',
            sync_title char(1) NOT NULL DEFAULT 'N',
            deleted_at datetime DEFAULT NULL,
            created_at datetime DEFAULT NULL,
            updated_at datetime DEFAULT NULL,
            PRIMARY KEY (template_id)
        ) {$charset_collate};");

        // Template-product associations
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_template_products (
            ebay_item_id bigint(12) unsigned NOT NULL DEFAULT 0,
            template_id int(11) unsigned NOT NULL DEFAULT 0,
            product_id bigint(20) unsigned NOT NULL DEFAULT 0,
            product_hash varchar(255) NOT NULL DEFAULT '',
            pictures text,
            combinations blob,
            item_specifics text,
            PRIMARY KEY (template_id,product_id),
            KEY product_id (product_id)
        ) {$charset_collate};");

        // Listings tracking
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_listings (
            id int(11) unsigned NOT NULL AUTO_INCREMENT,
            ebay_item_id bigint(16) unsigned NOT NULL DEFAULT 0,
            product_id bigint(20) unsigned NOT NULL DEFAULT 0,
            template_id int(11) unsigned NOT NULL DEFAULT 0,
            site_id int(11) unsigned DEFAULT NULL,
            status varchar(32) NOT NULL DEFAULT 'Active',
            listing_type varchar(32) NOT NULL DEFAULT 'FixedPriceItem',
            currency char(3) NOT NULL DEFAULT 'USD',
            ebay_price decimal(12,2) DEFAULT NULL,
            ebay_quantity int(11) NOT NULL DEFAULT 0,
            listing_start int(11) unsigned NOT NULL DEFAULT 0,
            listing_end int(11) unsigned NOT NULL DEFAULT 0,
            last_sync int(11) unsigned NOT NULL DEFAULT 0,
            ebay_url varchar(512) NOT NULL DEFAULT '',
            title varchar(255) NOT NULL DEFAULT '',
            revision_hash text,
            PRIMARY KEY (id),
            UNIQUE KEY product_template (product_id,template_id),
            KEY ebay_item_id (ebay_item_id),
            KEY status (status),
            KEY site_id (site_id)
        ) {$charset_collate};");

        // Import queue
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_import_queue (
            id int(11) unsigned NOT NULL AUTO_INCREMENT,
            account_id int(11) unsigned NOT NULL DEFAULT 0,
            ebay_item_id bigint(16) NOT NULL DEFAULT 0,
            title varchar(255) NOT NULL DEFAULT '',
            category varchar(255) NOT NULL DEFAULT '',
            price decimal(12,2) DEFAULT NULL,
            currency char(3) NOT NULL DEFAULT 'USD',
            quantity int(11) NOT NULL DEFAULT 0,
            status varchar(32) NOT NULL DEFAULT 'Active',
            image_url text,
            description mediumtext,
            item_data mediumtext,
            import_status varchar(16) NOT NULL DEFAULT 'pending',
            claimed_at int(11) unsigned NOT NULL DEFAULT 0,
            claim_token varchar(64) NOT NULL DEFAULT '',
            imported_product_id bigint(20) unsigned NOT NULL DEFAULT 0,
            added int(11) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY account_item (account_id,ebay_item_id),
            KEY item_lookup (ebay_item_id)
        ) {$charset_collate};");

        // Sync log
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_sync_log (
            id int(11) unsigned NOT NULL AUTO_INCREMENT,
            action varchar(64) NOT NULL DEFAULT '',
            status varchar(16) NOT NULL DEFAULT 'ok',
            products_synced int(11) NOT NULL DEFAULT 0,
            orders_imported int(11) NOT NULL DEFAULT 0,
            errors text,
            details text,
            started int(11) unsigned NOT NULL DEFAULT 0,
            finished int(11) unsigned NOT NULL DEFAULT 0,
            duration_ms int(11) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY action (action)
        ) {$charset_collate};");

        // eBay category cache
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_categories (
            id int(11) unsigned NOT NULL AUTO_INCREMENT,
            category_id int(11) unsigned NOT NULL DEFAULT 0,
            parent_id int(11) unsigned NOT NULL DEFAULT 0,
            site_id int(11) unsigned NOT NULL DEFAULT 0,
            name varchar(255) NOT NULL DEFAULT '',
            leaf char(1) NOT NULL DEFAULT 'N',
            PRIMARY KEY (id),
            UNIQUE KEY site_cat (site_id,category_id),
            KEY parent_idx (site_id,parent_id)
        ) {$charset_collate};");

        // Accounts (multi-account OAuth2)
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_accounts (
            account_id int(11) unsigned NOT NULL AUTO_INCREMENT,
            listing_mode char(1) NOT NULL DEFAULT 'P',
            seller_id varchar(128) NOT NULL DEFAULT '',
            email varchar(255) NOT NULL DEFAULT '',
            label varchar(128) NOT NULL DEFAULT '',
            is_default char(1) NOT NULL DEFAULT 'N',
            access_token text,
            refresh_token text,
            token_expires_at int(11) unsigned NOT NULL DEFAULT 0,
            refresh_token_expires_at int(11) unsigned NOT NULL DEFAULT 0,
            connected_at int(11) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY (account_id),
            KEY seller_id (seller_id)
        ) {$charset_collate};");

        // Category aspects (item specifics requirements)
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_category_aspects (
            id int(11) unsigned NOT NULL AUTO_INCREMENT,
            site_id int(11) unsigned NOT NULL DEFAULT 0,
            category_id int(11) unsigned NOT NULL DEFAULT 0,
            aspect_name varchar(255) NOT NULL DEFAULT '',
            required char(1) NOT NULL DEFAULT 'N',
            selection_mode varchar(32) NOT NULL DEFAULT 'FREE_TEXT',
            value_options text,
            cached_at int(11) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY site_cat_aspect (site_id,category_id,aspect_name(191))
        ) {$charset_collate};");

        // Mapping of a WC category to an eBay category
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_category_map (
            id int(11) unsigned NOT NULL AUTO_INCREMENT,
            wc_category_id bigint(20) unsigned NOT NULL DEFAULT 0,
            site_id int(11) unsigned NOT NULL DEFAULT 0,
            ebay_category_id int(11) unsigned NOT NULL DEFAULT 0,
            ebay_category_name varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (id),
            UNIQUE KEY wc_site (wc_category_id,site_id)
        ) {$charset_collate};");

        // Price rules
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_price_rules (
            rule_id int(11) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(128) NOT NULL DEFAULT '',
            type varchar(20) NOT NULL DEFAULT 'percent',
            value decimal(10,2) NOT NULL DEFAULT 0.00,
            min_price decimal(12,2) DEFAULT NULL,
            max_price decimal(12,2) DEFAULT NULL,
            priority smallint(5) NOT NULL DEFAULT 0,
            PRIMARY KEY (rule_id)
        ) {$charset_collate};");

        // Stock reservations
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_stock_reservations (
            reservation_id int(11) unsigned NOT NULL AUTO_INCREMENT,
            product_id bigint(20) unsigned NOT NULL DEFAULT 0,
            qty int(11) NOT NULL DEFAULT 0,
            reason varchar(255) NOT NULL DEFAULT '',
            created_at int(11) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY (reservation_id),
            KEY product_id (product_id)
        ) {$charset_collate};");

        // Shipping services cache
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_shipping_services (
            id int(11) unsigned NOT NULL AUTO_INCREMENT,
            site_id int(11) unsigned NOT NULL DEFAULT 0,
            service_id varchar(64) NOT NULL DEFAULT '',
            description varchar(255) NOT NULL DEFAULT '',
            shipping_type varchar(32) NOT NULL DEFAULT 'Flat',
            international char(1) NOT NULL DEFAULT 'N',
            carrier varchar(64) NOT NULL DEFAULT '',
            time_min smallint(5) unsigned NOT NULL DEFAULT 0,
            time_max smallint(5) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY site_service (site_id,service_id)
        ) {$charset_collate};");
    }

    /**
     * Seed eBay sites table.
     */
    private static function seed_sites(): void
    {
        global $wpdb;
        $t = self::table('sites');

        $sites = [
            [0, 'US'], [2, 'Canada'], [3, 'UK'], [15, 'Australia'],
            [16, 'Austria'], [23, 'Belgium (French)'], [71, 'France'],
            [77, 'Germany'], [100, 'eBay Motors'], [101, 'Italy'],
            [123, 'Belgium (Dutch)'], [146, 'Netherlands'], [186, 'Spain'],
            [193, 'Switzerland'], [201, 'Hong Kong'], [203, 'India'],
            [205, 'Ireland'], [207, 'Malaysia'], [210, 'Canada (French)'],
            [211, 'Philippines'], [212, 'Poland'], [216, 'Singapore'],
        ];

        foreach ($sites as [$id, $name]) {
            $wpdb->replace($t, ['site_id' => $id, 'site' => $name], ['%d', '%s']);
        }
    }

    /**
     * Short ISO-style code for a site_id ("SG", "FR", "US"...). Empty string
     * for an unknown id: no "US" fallback, which would show a phantom US
     * badge.
     */
    public static function site_code($site_id): string
    {
        static $map = [
            0 => 'US', 2 => 'CA', 3 => 'GB', 15 => 'AU', 16 => 'AT',
            23 => 'BE', 71 => 'FR', 77 => 'DE', 100 => 'US', 101 => 'IT',
            123 => 'BE', 146 => 'NL', 186 => 'ES', 193 => 'CH', 201 => 'HK',
            203 => 'IN', 205 => 'IE', 207 => 'MY', 210 => 'CA', 211 => 'PH',
            212 => 'PL', 216 => 'SG',
        ];
        if ($site_id === null || $site_id === '') return '';
        return $map[(int)$site_id] ?? '';
    }

    /**
     * Reverse map : Trading API SiteCodeType token (GetItem <Site>) -> numeric
     * site_id. NULL for empty/unknown input so callers store "marketplace
     * unknown" instead of silently defaulting to 0 (US).
     */
    public static function site_id_from_name($site_name): ?int
    {
        static $map = [
            'US' => 0, 'eBayMotors' => 100,
            'Canada' => 2, 'CanadaFrench' => 210,
            'UK' => 3, 'Australia' => 15, 'Austria' => 16,
            'Belgium_French' => 23, 'Belgium_Dutch' => 123,
            'France' => 71, 'Germany' => 77,
            'Italy' => 101, 'Netherlands' => 146, 'Spain' => 186,
            'Switzerland' => 193, 'HongKong' => 201, 'India' => 203,
            'Ireland' => 205, 'Malaysia' => 207, 'Philippines' => 211,
            'Poland' => 212, 'Singapore' => 216,
        ];
        $key = trim((string)$site_name);
        return ($key !== '' && isset($map[$key])) ? $map[$key] : null;
    }

    /**
     * Run pending schema migrations.
     */
    public static function run_migrations(): void
    {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // Migration 055: site_id PER LISTING. Deriving the marketplace from
        // template.site_id alone would file a listing that is really on
        // another site under the template's site (often 0 = US), out of reach
        // of the "per marketplace" actions.
        // NULL = unknown marketplace (distinct from 0 = US, a valid value):
        // the GetItem backfill during sync resolves it, since
        // GetMyeBaySelling does not return <Site>.
        $listings = self::table('listings');
        $col = self::column_exists($listings, 'site_id');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_listings ADD COLUMN site_id int(11) unsigned DEFAULT NULL AFTER template_id");
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_listings ADD KEY site_id (site_id)");
        }

        // Migration 062: refresh_token_expires_at on the accounts table,
        // read by LFLISTER_Notifications::count_expiring_tokens() on `admin_menu`
        // among others. An install created without it would log an "Unknown
        // column" error on every admin page load.
        $accounts = self::table('accounts');
        $col = self::column_exists($accounts, 'refresh_token_expires_at');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_accounts ADD COLUMN refresh_token_expires_at int(11) unsigned NOT NULL DEFAULT 0 AFTER token_expires_at");
        }

        // Migration 025: shipping_profile_tiers column
        $templates = self::table('templates');
        $col = self::column_exists($templates, 'shipping_profile_tiers');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN shipping_profile_tiers TEXT AFTER shipping_profile_id");
        }


        // Migration 027a: locked column on listings
        $listings = self::table('listings');
        $col = self::column_exists($listings, 'locked');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_listings ADD COLUMN locked tinyint(1) unsigned NOT NULL DEFAULT 0 AFTER revision_hash");
        }

        // Migration 027b: scheduled_at column on listings
        $col = self::column_exists($listings, 'scheduled_at');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_listings ADD COLUMN scheduled_at int(11) unsigned NOT NULL DEFAULT 0 AFTER locked");
        }


        // Migration 028: revenue + created_at columns on sync_log
        $sync_log = self::table('sync_log');
        $col = self::column_exists($sync_log, 'revenue');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_sync_log ADD COLUMN revenue decimal(12,2) NOT NULL DEFAULT 0.00");
        }
        $col = self::column_exists($sync_log, 'created_at');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_sync_log ADD COLUMN created_at datetime DEFAULT NULL");
        }


        // Migration 030: lflister_messages table (buyer messages cache)
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the only interpolation is the charset clause from $wpdb->get_charset_collate(), which prepare() cannot bind.
        $t = self::table('messages');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) !== $t) {
            dbDelta("CREATE TABLE {$wpdb->prefix}lflister_messages (
                id int(11) unsigned NOT NULL AUTO_INCREMENT,
                message_id varchar(64) NOT NULL DEFAULT '',
                parent_id varchar(64) NOT NULL DEFAULT '',
                sender varchar(128) NOT NULL DEFAULT '',
                subject varchar(255) NOT NULL DEFAULT '',
                body text,
                item_id varchar(32) NOT NULL DEFAULT '',
                item_title varchar(255) NOT NULL DEFAULT '',
                is_read tinyint(1) NOT NULL DEFAULT 0,
                replied tinyint(1) NOT NULL DEFAULT 0,
                message_date int(11) unsigned NOT NULL DEFAULT 0,
                replied_at datetime DEFAULT NULL,
                created_at datetime DEFAULT NULL,
                synced_at int(11) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                UNIQUE KEY message_id (message_id),
                KEY is_read (is_read),
                KEY replied (replied),
                KEY created_at (created_at)
            ) {$charset_collate};");
        } else {
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
            // Add columns to existing messages table if missing
            $msgs = self::table('messages');
            if (!self::column_exists($msgs, 'replied_at')) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_messages ADD COLUMN replied_at datetime DEFAULT NULL");
            }
            if (!self::column_exists($msgs, 'created_at')) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_messages ADD COLUMN created_at datetime DEFAULT NULL");
            }
        }

        // Migration 031: lflister_orders table (eBay orders cache)
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the only interpolation is the charset clause from $wpdb->get_charset_collate(), which prepare() cannot bind.
        $t = self::table('orders');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) !== $t) {
            dbDelta("CREATE TABLE {$wpdb->prefix}lflister_orders (
                id int(11) unsigned NOT NULL AUTO_INCREMENT,
                ebay_order_id varchar(64) NOT NULL DEFAULT '',
                order_status varchar(32) NOT NULL DEFAULT 'AwaitingShipment',
                buyer varchar(128) NOT NULL DEFAULT '',
                total_price decimal(12,2) NOT NULL DEFAULT 0.00,
                sale_price decimal(12,2) NOT NULL DEFAULT 0.00,
                currency char(3) NOT NULL DEFAULT 'USD',
                item_count smallint(5) unsigned NOT NULL DEFAULT 0,
                shipping_service varchar(128) NOT NULL DEFAULT '',
                tracking_number varchar(64) NOT NULL DEFAULT '',
                carrier varchar(64) NOT NULL DEFAULT '',
                order_date datetime DEFAULT NULL,
                shipped_date datetime DEFAULT NULL,
                wc_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
                account_id int(11) unsigned NOT NULL DEFAULT 0,
                /* Real eBay fees. NULL = eBay did not give them,
                   0.00 = eBay charged nothing. The P&L card needs both
                   states so that it never invents a flat rate. */
                marketplace_fee decimal(12,2) DEFAULT NULL,
                status varchar(32) NOT NULL DEFAULT 'active',
                synced_at int(11) unsigned NOT NULL DEFAULT 0,
                created_at datetime DEFAULT NULL,
                updated_at datetime DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY account_order (account_id,ebay_order_id),
                KEY order_lookup (ebay_order_id),
                KEY order_status (order_status),
                KEY wc_order_id (wc_order_id),
                KEY order_date (order_date)
            ) {$charset_collate};");
        }
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter


        // Migration 033: created_at column on listings
        $col = self::column_exists($listings, 'created_at');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_listings ADD COLUMN created_at datetime DEFAULT NULL AFTER scheduled_at");
        }

        // Migration 034: shipped_at column on orders (alias for shipped_date, used by views)
        $orders = self::table('orders');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $orders)) === $orders) {
            $col = self::column_exists($orders, 'shipped_at');
            if (!$col) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_orders ADD COLUMN shipped_at datetime DEFAULT NULL AFTER shipped_date");
            }
        }

        // Migration 036: lflister_shipping (deprecated alias for shipping_services - kept for diagnostic tools)
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the only interpolation is the charset clause from $wpdb->get_charset_collate(), which prepare() cannot bind.
        $t = self::table('shipping');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) !== $t) {
            dbDelta("CREATE TABLE {$wpdb->prefix}lflister_shipping (
                id int(11) unsigned NOT NULL AUTO_INCREMENT,
                site_id int(11) unsigned NOT NULL DEFAULT 0,
                service_id varchar(64) NOT NULL DEFAULT '',
                description varchar(255) NOT NULL DEFAULT '',
                shipping_type varchar(32) NOT NULL DEFAULT 'Flat',
                international char(1) NOT NULL DEFAULT 'N',
                PRIMARY KEY (id),
                UNIQUE KEY site_service (site_id,service_id)
            ) {$charset_collate};");
        }
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Migration 037: last_error column on listings (stores raw API error message for per-listing error display)
        $col = self::column_exists($listings, 'last_error');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_listings ADD COLUMN last_error TEXT NULL DEFAULT NULL AFTER status");
        }


        // Migration 040: lflister_jobs table (background jobs tracking)
        $t_jobs = self::table('jobs');
        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t_jobs));
        if (!$exists) {
            dbDelta("CREATE TABLE {$wpdb->prefix}lflister_jobs (
                id int(11) unsigned NOT NULL AUTO_INCREMENT,
                job_type varchar(64) NOT NULL DEFAULT '',
                status varchar(16) NOT NULL DEFAULT 'pending',
                total_tasks int(11) unsigned NOT NULL DEFAULT 0,
                done_tasks int(11) unsigned NOT NULL DEFAULT 0,
                tasks longtext NULL DEFAULT NULL,
                context longtext NULL DEFAULT NULL,
                last_result longtext NULL DEFAULT NULL,
                last_step_ms int(11) unsigned NOT NULL DEFAULT 0,
                error text NULL DEFAULT NULL,
                created_at int(11) unsigned NOT NULL DEFAULT 0,
                updated_at int(11) unsigned NOT NULL DEFAULT 0,
                finished_at int(11) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                KEY job_type (job_type),
                KEY status (status),
                KEY created_at (created_at)
            ) {$charset_collate};");
        }

        // Migration 041: lflister_transactions table.
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the only interpolation is the charset clause from $wpdb->get_charset_collate(), which prepare() cannot bind.
        $t = self::table('transactions');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) !== $t) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta("CREATE TABLE {$wpdb->prefix}lflister_transactions (
                id int(11) unsigned NOT NULL AUTO_INCREMENT,
                transaction_id varchar(64) NOT NULL DEFAULT '',
                ebay_order_id varchar(64) NOT NULL DEFAULT '',
                ebay_item_id varchar(32) NOT NULL DEFAULT '',
                product_id bigint(20) unsigned NOT NULL DEFAULT 0,
                buyer varchar(128) NOT NULL DEFAULT '',
                qty int(11) unsigned NOT NULL DEFAULT 0,
                price decimal(13,4) NOT NULL DEFAULT 0,
                currency varchar(8) NOT NULL DEFAULT 'USD',
                item_title varchar(255) NOT NULL DEFAULT '',
                site_id int(11) unsigned NOT NULL DEFAULT 0,
                account_id int(11) unsigned NOT NULL DEFAULT 0,
                transaction_date int(11) unsigned NOT NULL DEFAULT 0,
                synced_at int(11) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                UNIQUE KEY transaction_id (transaction_id),
                KEY ebay_order_id (ebay_order_id),
                KEY ebay_item_id (ebay_item_id),
                KEY product_id (product_id),
                KEY transaction_date (transaction_date)
            ) {$charset_collate};");
        }
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Migration 042: lflister_stocks_log table.
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the only interpolation is the charset clause from $wpdb->get_charset_collate(), which prepare() cannot bind.
        $t = self::table('stocks_log');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) !== $t) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta("CREATE TABLE {$wpdb->prefix}lflister_stocks_log (
                id int(11) unsigned NOT NULL AUTO_INCREMENT,
                product_id bigint(20) unsigned NOT NULL DEFAULT 0,
                ebay_item_id varchar(32) NOT NULL DEFAULT '',
                qty_before int(11) NOT NULL DEFAULT 0,
                qty_after int(11) NOT NULL DEFAULT 0,
                source varchar(32) NOT NULL DEFAULT '',
                note varchar(255) NOT NULL DEFAULT '',
                logged_at int(11) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                KEY product_id (product_id),
                KEY ebay_item_id (ebay_item_id),
                KEY logged_at (logged_at)
            ) {$charset_collate};");
        }
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Migration 048: compatibility_list TEXT on templates (JSON
        // array of {Year, Make, Model, Trim, Engine} for Motors fitment).
        $templates = self::table('templates');
        $col = self::column_exists($templates, 'compatibility_list');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN compatibility_list TEXT NULL");
        }

        // Migration 049: auto_pay flag on templates.
        // Maps to <AutoPay>true</AutoPay> in AddItem XML (eBay "immediate
        // payment required").
        $templates = self::table('templates');
        $col = self::column_exists($templates, 'auto_pay');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN auto_pay char(1) NOT NULL DEFAULT 'N'");
        }


        // Migration 047: sales_tax_pct + vat_pct + b2b_listing on templates.
        $templates = self::table('templates');
        if (!self::column_exists($templates, 'sales_tax_pct')) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN sales_tax_pct DECIMAL(5,2) NOT NULL DEFAULT 0");
        }
        if (!self::column_exists($templates, 'vat_pct')) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN vat_pct DECIMAL(5,2) NOT NULL DEFAULT 0");
        }
        if (!self::column_exists($templates, 'b2b_listing')) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN b2b_listing VARCHAR(1) NOT NULL DEFAULT 'N'");
        }
        if (!self::column_exists($templates, 'use_eps_upload')) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN use_eps_upload VARCHAR(1) NOT NULL DEFAULT 'N'");
        }

        // Migration 046: relist_attempts column on listings (auto-relist
        // backoff + failure detection).
        $listings = self::table('listings');
        $col = self::column_exists($listings, 'relist_attempts');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_listings ADD COLUMN relist_attempts tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER scheduled_at");
        }
        $col = self::column_exists($listings, 'last_relist_at');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_listings ADD COLUMN last_relist_at int(11) unsigned NOT NULL DEFAULT 0 AFTER relist_attempts");
        }

        // Migration 045: excluded_locations + counter_style on templates.
        $templates = self::table('templates');
        if (!self::column_exists($templates, 'excluded_locations')) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN excluded_locations TEXT NULL");
        }
        if (!self::column_exists($templates, 'counter_style')) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN counter_style VARCHAR(32) NOT NULL DEFAULT ''");
        }

        // Migration 044: item_id_history column on listings.
        $listings = self::table('listings');
        $col = self::column_exists($listings, 'item_id_history');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_listings ADD COLUMN item_id_history TEXT NULL AFTER revision_hash");
        }

        // Migration 043: lflister_api_log table.
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the only interpolation is the charset clause from $wpdb->get_charset_collate(), which prepare() cannot bind.
        $t = self::table('api_log');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) !== $t) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta("CREATE TABLE {$wpdb->prefix}lflister_api_log (
                id int(11) unsigned NOT NULL AUTO_INCREMENT,
                callname varchar(64) NOT NULL DEFAULT '',
                status varchar(16) NOT NULL DEFAULT '',
                duration_ms int(11) unsigned NOT NULL DEFAULT 0,
                error varchar(500) NOT NULL DEFAULT '',
                context varchar(255) NOT NULL DEFAULT '',
                logged_at int(11) unsigned NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                KEY callname (callname),
                KEY status (status),
                KEY logged_at (logged_at)
            ) {$charset_collate};");
        }
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter


        // Migration 054: multi-account schema. The multi-account code
        // (sync_listing_statuses JOIN on t.account_id,
        // cleanup_duplicate_listings, reconcile) reads templates.account_id
        // and listings.seller_id.
        $templates = self::table('templates');
        $col = self::column_exists($templates, 'account_id');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN account_id INT(11) UNSIGNED NOT NULL DEFAULT 0 AFTER site_id");
        }
        $listings = self::table('listings');
        $col = self::column_exists($listings, 'seller_id');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_listings ADD COLUMN seller_id VARCHAR(128) NOT NULL DEFAULT '' AFTER template_id");
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_listings ADD KEY seller_id (seller_id)");
        }
        // Migration 054b: ebay_quantity_override on templates AND listings,
        // read by cap_qty_by_template, sync_all_inventory and
        // sync_product_stock. Without it the stock push fails on an
        // "Unknown column" error.
        $col = self::column_exists($templates, 'ebay_quantity_override');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN ebay_quantity_override INT(11) UNSIGNED NOT NULL DEFAULT 0 AFTER qty_fixed");
        }
        $col = self::column_exists($listings, 'ebay_quantity_override');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_listings ADD COLUMN ebay_quantity_override INT(11) UNSIGNED NOT NULL DEFAULT 0 AFTER ebay_quantity");
        }

        // Backfill OUTSIDE the column creation guard, so it still runs on a
        // later pass once the columns exist. Idempotent: account_id=0 /
        // seller_id='' mean "default account", and they are pinned
        // explicitly as soon as a default account exists.
        //
        // This runs at plugins_loaded:5 while the OAuth class is required by
        // LFLISTER_Plugin::includes() at priority 10, so the dependency is loaded
        // on demand, as for
        // ensure_templates_dependency() below.
        if (!class_exists('LFLISTER_OAuth') && defined('LFLISTER_DIR')) {
            $oauth_file = LFLISTER_DIR . 'includes/class-lflister-oauth.php';
            if (is_readable($oauth_file)) {
                require_once $oauth_file;
            }
        }
        if (class_exists('LFLISTER_OAuth')) {
            $def = LFLISTER_OAuth::get_default_account();
            if (!empty($def['account_id'])) {
                $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}lflister_templates SET account_id = %d WHERE account_id = 0", (int)$def['account_id']));
            }
            if (!empty($def['seller_id'])) {
                $wpdb->query($wpdb->prepare("UPDATE {$wpdb->prefix}lflister_listings SET seller_id = %s WHERE seller_id = ''", (string)$def['seller_id']));
            }
        }

        // Migration 055: deduplicate OAuth accounts. Reconnecting the same
        // seller can leave several rows, each with is_default='Y'. Each
        // (seller_id, listing_mode) group is merged into its oldest row,
        // keeping the most recent tokens, then exactly ONE default is
        // guaranteed. What the duplicates own goes to the kept row: without
        // LFLISTER_OAuth to hand it over, the duplicates are left in place.
        $accounts = self::table('accounts');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $accounts)) === $accounts && class_exists('LFLISTER_OAuth')) {
            $groups = $wpdb->get_results(
                "SELECT seller_id, listing_mode, COUNT(*) c, MIN(account_id) keeper
                 FROM {$wpdb->prefix}lflister_accounts WHERE seller_id != ''
                 GROUP BY seller_id, listing_mode HAVING c > 1",
                ARRAY_A
            ) ?: [];
            foreach ($groups as $g) {
                $keeper = (int)$g['keeper'];
                $best = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}lflister_accounts WHERE seller_id = %s AND listing_mode = %s ORDER BY token_expires_at DESC, account_id DESC LIMIT 1",
                    $g['seller_id'], $g['listing_mode']
                ), ARRAY_A);
                if ($best && (int)$best['account_id'] !== $keeper) {
                    $merged = [
                        'access_token'     => $best['access_token'],
                        'refresh_token'    => $best['refresh_token'],
                        'token_expires_at' => (int)$best['token_expires_at'],
                        'connected_at'     => (int)$best['connected_at'],
                    ];
                    // The refresh token's lifetime travels with the refresh
                    // token, or the "reconnect required" notice reads the
                    // expiry of the token that was replaced.
                    if (array_key_exists('refresh_token_expires_at', $best)) {
                        $merged['refresh_token_expires_at'] = (int)($best['refresh_token_expires_at'] ?? 0);
                    }
                    $wpdb->update($accounts, $merged, ['account_id' => $keeper]);
                }
                LFLISTER_OAuth::retire_duplicates(array_map('intval', (array)$wpdb->get_col($wpdb->prepare(
                    "SELECT account_id FROM {$wpdb->prefix}lflister_accounts WHERE seller_id = %s AND listing_mode = %s AND account_id != %d",
                    $g['seller_id'], $g['listing_mode'], $keeper
                ))), $keeper);
            }
            $ndef = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_accounts WHERE is_default = 'Y'");
            if ($ndef !== 1) {
                $first = (int)$wpdb->get_var("SELECT MIN(account_id) FROM {$wpdb->prefix}lflister_accounts");
                if ($first) {
                    $wpdb->query("UPDATE {$wpdb->prefix}lflister_accounts SET is_default = 'N'");
                    $wpdb->update($accounts, ['is_default' => 'Y'], ['account_id' => $first]);
                }
            }
        }

        // Migration 056: Pricing V2 columns. The price_rules table holds the
        // V1 columns (rule_id/type/min_price/max_price/priority), and the
        // Pricing V2 module (REST lflister/v1/pricing/rules + admin view) reads
        // and writes scope/scope_value/strategy/floor/ceiling/status/created_at.
        // The table becomes a SUPERSET: V1 and V2 rows share it.
        $pr = self::table('price_rules');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $pr)) === $pr) {
            if (!self::column_exists($pr, 'scope')) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_price_rules ADD COLUMN scope varchar(20) NOT NULL DEFAULT ''");
            }
            if (!self::column_exists($pr, 'scope_value')) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_price_rules ADD COLUMN scope_value varchar(190) NOT NULL DEFAULT ''");
            }
            if (!self::column_exists($pr, 'strategy')) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_price_rules ADD COLUMN strategy varchar(20) NOT NULL DEFAULT ''");
            }
            if (!self::column_exists($pr, 'floor')) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_price_rules ADD COLUMN floor decimal(12,2) DEFAULT NULL");
            }
            if (!self::column_exists($pr, 'ceiling')) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_price_rules ADD COLUMN ceiling decimal(12,2) DEFAULT NULL");
            }
            if (!self::column_exists($pr, 'status')) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_price_rules ADD COLUMN status varchar(20) NOT NULL DEFAULT 'draft'");
            }
            if (!self::column_exists($pr, 'created_at')) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_price_rules ADD COLUMN created_at datetime DEFAULT NULL");
            }

            // V1 price rule status realignment. The column default 'draft'
            // (migration 056) lands on V1 rows written without a status. The
            // V1 engine honours status ('' or 'active' only, so a V2 draft
            // never reprices anything): without this realignment those V1
            // rules would go silent. A V1 row has a V1 type, no strategy and
            // no created_at (only the V2 REST layer writes created_at).
            // One-shot, flagged, so a rule paused later is never re-armed.
            if (!get_option('lflister_migration_price_rules_v1_status')
                && self::column_exists($pr, 'status')
                && self::column_exists($pr, 'strategy')
                && self::column_exists($pr, 'created_at')) {
                $wpdb->query(
                    "UPDATE {$wpdb->prefix}lflister_price_rules SET status = 'active'
                     WHERE type IN ('percent', 'fixed')
                       AND (strategy = '' OR strategy IS NULL)
                       AND created_at IS NULL
                       AND status = 'draft'"
                );
                // The V2 REST layer writes type 'v2'; V2 rows still carrying
                // the column default 'percent' are retyped. Only V2 writes
                // created_at, so it identifies them without ambiguity.
                $wpdb->query("UPDATE {$wpdb->prefix}lflister_price_rules SET type = 'v2' WHERE created_at IS NOT NULL");
                update_option('lflister_migration_price_rules_v1_status', '1', false);
            }
        }

        // Migration 057: Orders V2 columns. The orders V2 module reads
        // buyer_country and shipping_deadline, which have no equivalent in the
        // original table (the other V2 fields are ALIASES of existing columns:
        // buyer/total_price/carrier/tracking_number/order_status).
        $ord = self::table('orders');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $ord)) === $ord) {
            if (!self::column_exists($ord, 'buyer_country')) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_orders ADD COLUMN buyer_country char(2) NOT NULL DEFAULT ''");
            }
            if (!self::column_exists($ord, 'shipping_deadline')) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_orders ADD COLUMN shipping_deadline datetime DEFAULT NULL");
            }
        }

        // Migration 058: re-attach ORPHAN listings to their template.
        $rep = self::repair_orphan_listings(false);
        if (!empty($rep['repaired'])) {
            lflister_log(sprintf('[LaFactory Lister WC][migration-058] %d orphan listing(s) re-attached to their template',
                (int)$rep['repaired']));
        }

        // Migration 059: the `errors` column of the sync log holds ERRORS only.
        //
        // Success messages of template stop/resume stored in `errors` would
        // be shown in red with a "SYNC ERROR" badge next to an "OK" status.
        // log_event writes them to `details`; this migration moves existing
        // rows there.
        //
        // Idempotent: it only moves stop/resume_template rows whose status is
        // a success AND whose `details` is still empty.
        $rc = self::reclassify_sync_log_success_messages();
        if ($rc > 0) {
            lflister_log(sprintf('[LaFactory Lister WC][migration-059] %d success message(s) moved from sync_log.errors to sync_log.details', $rc));
        }

        // Migration 060: ACTUAL eBay fees and owning account on orders.
        //
        // eBay provides the real fee amount in each Fulfillment order
        // (`totalMarketplaceFee`), so the Reports P&L card uses it instead of
        // an estimated flat rate.
        //
        // marketplace_fee is NULLable on purpose. NULL = "eBay did not say",
        // 0.00 = "eBay charged nothing". The view shows the fee line only when
        // the amount is known; without this distinction it could not tell
        // free from unknown.
        $ord = self::table('orders');
        if (self::table_exists($ord)) {
            if (!self::column_exists($ord, 'marketplace_fee')) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_orders ADD COLUMN marketplace_fee decimal(12,2) DEFAULT NULL");
            }
            if (!self::column_exists($ord, 'account_id')) {
                $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_orders ADD COLUMN account_id int(11) unsigned NOT NULL DEFAULT 0");
            }
        }

        // Clear listing URLs whose host contradicts the account mode.
        //
        // On a multi-account install, a URL built from the GLOBAL
        // `listing_mode` setting can point a production listing at the
        // sandbox host (or the reverse), and such links return 404. They are
        // cleared rather than rebuilt: the right value comes from the next
        // ViewItemURL written by the sync.
        $l = self::table('listings');
        $t = self::table('templates');
        $a = self::table('accounts');
        if (self::table_exists($l) && self::table_exists($t) && self::table_exists($a)) {
            $wpdb->query(
                "UPDATE {$wpdb->prefix}lflister_listings l LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id LEFT JOIN {$wpdb->prefix}lflister_accounts a ON a.account_id  = t.account_id SET l.ebay_url = '' WHERE l.ebay_url <> ''   AND (        (a.listing_mode = 'S' AND l.ebay_url NOT LIKE '%sandbox.ebay.%')     OR (a.listing_mode = 'P' AND l.ebay_url LIKE '%sandbox.ebay.%')   )"
            );
        }

        // Migration 061: a single clock, in UTC.
        self::normalize_datetime_columns();

        // Migration 062: "no eBay account connected" leaves the errors column.
        // See the method's comment: otherwise a new install counts its cron
        // ticks as failed syncs, and the notification bell repeats it to the
        // merchant.
        $rn = self::reclassify_sync_log_no_account_notice();
        if ($rn > 0) {
            lflister_log(sprintf('[LaFactory Lister WC][migration-062] %d "no account" notice(s) moved from sync_log.errors to sync_log.details', $rn));
        }

        // Migration 063: the STATUS of existing rows is realigned with what
        // they report.
        //
        // `status` is the only source of truth for classification: nothing
        // reads the `errors` column to decide whether a run failed. The
        // history must therefore be right in its `status` column, otherwise a
        // real failure recorded as 'ok' (such as "no valid access token")
        // would count as a success.
        //
        // ORDER MATTERS: this migration runs AFTER 059 and 062, which have
        // already moved out of `errors` the messages that did not belong
        // there. Whatever remains in `errors` under a success status is
        // therefore, except for known informational patterns, a real error.
        $re = self::realign_sync_log_status();
        if (array_sum($re) > 0) {
            lflister_log(sprintf(
                '[LaFactory Lister WC][migration-063] sync_log status realigned : %d promoted to error, %d marked skipped, %d note(s) moved to details',
                $re['promoted'], $re['skipped'], $re['notes_moved']
            ));
        }

        // Migration 064: drop unverifiable connection test history entries.
        //
        // A valid entry carries a `state`. Entries without one have no
        // recorded verdict (they all read ok=true whatever the probe
        // returned) and cannot be corrected, so they are removed rather than
        // displayed as successes.
        $conn_log = get_option('lflister_connection_test_log', []);
        if (is_array($conn_log) && $conn_log) {
            $kept = array_values(array_filter($conn_log, static function ($e) {
                return is_array($e) && array_key_exists('state', $e);
            }));
            if (count($kept) !== count($conn_log)) {
                update_option('lflister_connection_test_log', $kept, false);
                lflister_log(sprintf(
                    '[LaFactory Lister WC][migration-064] %d unverifiable connection-test entry/entries dropped (written by the pre-1.77.0 logger, all forced to ok=true)',
                    count($conn_log) - count($kept)
                ));
            }
        }

        // Migration 065: the flag that authorises realigning published
        // prices, so a changed template markup reaches the listings already
        // online.
        //
        // Default 'Y': existing installs get the behaviour the interface
        // describes ("Sends stock and price changes to the listings already
        // published"), not a silent opt-in.
        $templates = self::table('templates');
        $col = self::column_exists($templates, 'sync_price');
        if (!$col) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN sync_price CHAR(1) NOT NULL DEFAULT 'Y' AFTER relist_min_stock");
        }

        // Migration 066: the three other sync switches of a template, so a
        // template can be excluded from the sync.
        //
        // `sync_enabled` defaults to 'Y'. A 'N' default on a column added to
        // an existing table would switch off the sync of every install in
        // service without anyone unticking anything. Adding a column must
        // never change the observed behaviour: it must carry it over.
        $existing = $wpdb->get_col($wpdb->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s", $templates)) ?: [];
        if (!in_array('sync_enabled', $existing, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN sync_enabled CHAR(1) NOT NULL DEFAULT 'Y' AFTER sync_price");
        }
        if (!in_array('sync_stock', $existing, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN sync_stock CHAR(1) NOT NULL DEFAULT 'Y' AFTER sync_enabled");
        }
        if (!in_array('sync_title', $existing, true)) {
            $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_templates ADD COLUMN sync_title CHAR(1) NOT NULL DEFAULT 'N' AFTER sync_stock");
        }

        // Migration 067: the response body in the API call log.
        //
        // `error` in `lflister_api_log` holds our summary of a refusal. When that
        // summary is not enough ("Internal error" never is), `response` keeps
        // what eBay actually answered. It holds 1000 characters and is only
        // filled for failed calls.
        $api_log = self::table('api_log');
        if (!self::column_exists($api_log, 'response')) {
            if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_api_log ADD COLUMN response VARCHAR(1000) NOT NULL DEFAULT '' AFTER context") === false) {
                throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 067 could not add api_log.response'));
            }
            if (!self::column_exists($api_log, 'response')) {
                throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 067 did not persist api_log.response'));
            }
        }

        // Migration 069: buyer messages belong to one seller account. Legacy
        // rows stay on account_id=0 because their owner cannot be proved.
        $messages = self::table('messages');
        if (self::table_exists($messages)) {
            if (!self::column_exists($messages, 'account_id')) {
                if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_messages ADD COLUMN account_id INT(11) UNSIGNED NOT NULL DEFAULT 0 AFTER id") === false) {
                    throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 069 could not add messages.account_id'));
                }
            }
            if (!self::column_exists($messages, 'reply_text')) {
                if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_messages ADD COLUMN reply_text LONGTEXT NULL AFTER body") === false) {
                    throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 069 could not add messages.reply_text'));
                }
            }

            $message_index_rows = $wpdb->get_results("SHOW INDEX FROM {$wpdb->prefix}lflister_messages", ARRAY_A) ?: [];
            $message_indexes = [];
            foreach ($message_index_rows as $message_index_row) {
                $message_index_name = (string)($message_index_row['Key_name'] ?? '');
                if ($message_index_name === '') continue;
                if (!isset($message_indexes[$message_index_name])) {
                    $message_indexes[$message_index_name] = [
                        'non_unique' => (int)($message_index_row['Non_unique'] ?? 1),
                        'columns' => [],
                    ];
                }
                $message_indexes[$message_index_name]['columns'][(int)($message_index_row['Seq_in_index'] ?? 0)] = (string)($message_index_row['Column_name'] ?? '');
            }
            foreach ($message_indexes as &$message_index) {
                ksort($message_index['columns']);
                $message_index['columns'] = array_values($message_index['columns']);
            }
            unset($message_index);

            foreach (array_keys($message_indexes) as $message_index_name) {
                $message_index = $message_indexes[$message_index_name];
                if ($message_index_name === 'PRIMARY'
                    || $message_index['non_unique'] !== 0
                    || $message_index['columns'] !== ['message_id']) {
                    continue;
                }
                if ($wpdb->query($wpdb->prepare("ALTER TABLE {$wpdb->prefix}lflister_messages DROP INDEX %i", $message_index_name)) === false) {
                    throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 069 could not drop legacy message index ' . $message_index_name));
                }
                unset($message_indexes[$message_index_name]);
            }
            if (!isset($message_indexes['account_message'])
                || $message_indexes['account_message']['non_unique'] !== 0
                || $message_indexes['account_message']['columns'] !== ['account_id', 'message_id']) {
                if (isset($message_indexes['account_message'])) {
                    if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_messages DROP INDEX account_message") === false) {
                        throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 069 could not replace account_message'));
                    }
                }
                if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_messages ADD UNIQUE KEY account_message (account_id,message_id)") === false) {
                    throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 069 could not create account_message'));
                }
            }
            if (!isset($message_indexes['message_lookup'])) {
                if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_messages ADD KEY message_lookup (message_id)") === false) {
                    throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 069 could not create message_lookup'));
                }
            }
        }

        // Migration 070: every queued item is owned by one eBay account.
        // Unscoped legacy rows stay on account_id=0 and are never consumed by
        // an explicit account run.
        $import_queue = self::table('import_queue');
        if (self::table_exists($import_queue)) {
            if (!self::column_exists($import_queue, 'account_id')) {
                if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_import_queue ADD COLUMN account_id INT(11) UNSIGNED NOT NULL DEFAULT 0 AFTER id") === false) {
                    throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 070 could not add import_queue.account_id'));
                }
            }
            if (!self::column_exists($import_queue, 'claimed_at')) {
                if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_import_queue ADD COLUMN claimed_at INT(11) UNSIGNED NOT NULL DEFAULT 0 AFTER import_status") === false) {
                    throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 070 could not add import_queue.claimed_at'));
                }
            }
            $queue_index_rows = $wpdb->get_results("SHOW INDEX FROM {$wpdb->prefix}lflister_import_queue", ARRAY_A) ?: [];
            $queue_indexes = [];
            foreach ($queue_index_rows as $queue_index_row) {
                $queue_index_name = (string)($queue_index_row['Key_name'] ?? '');
                if ($queue_index_name === '') continue;
                if (!isset($queue_indexes[$queue_index_name])) {
                    $queue_indexes[$queue_index_name] = [
                        'non_unique' => (int)($queue_index_row['Non_unique'] ?? 1),
                        'columns' => [],
                    ];
                }
                $queue_indexes[$queue_index_name]['columns'][(int)($queue_index_row['Seq_in_index'] ?? 0)] = (string)($queue_index_row['Column_name'] ?? '');
            }
            foreach ($queue_indexes as &$queue_index) {
                ksort($queue_index['columns']);
                $queue_index['columns'] = array_values($queue_index['columns']);
            }
            unset($queue_index);
            foreach (array_keys($queue_indexes) as $queue_index_name) {
                $queue_index = $queue_indexes[$queue_index_name];
                if ($queue_index_name === 'PRIMARY'
                    || $queue_index['non_unique'] !== 0
                    || $queue_index['columns'] !== ['ebay_item_id']) {
                    continue;
                }
                if ($wpdb->query($wpdb->prepare("ALTER TABLE {$wpdb->prefix}lflister_import_queue DROP INDEX %i", $queue_index_name)) === false) {
                    throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 070 could not drop legacy queue index ' . $queue_index_name));
                }
                unset($queue_indexes[$queue_index_name]);
            }
            if (!isset($queue_indexes['account_item'])
                || $queue_indexes['account_item']['non_unique'] !== 0
                || $queue_indexes['account_item']['columns'] !== ['account_id', 'ebay_item_id']) {
                if (isset($queue_indexes['account_item'])) {
                    if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_import_queue DROP INDEX account_item") === false) {
                        throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 070 could not replace account_item'));
                    }
                }
                if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_import_queue ADD UNIQUE KEY account_item (account_id,ebay_item_id)") === false) {
                    throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 070 could not create account_item'));
                }
            }
            if (!isset($queue_indexes['item_lookup'])) {
                if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_import_queue ADD KEY item_lookup (ebay_item_id)") === false) {
                    throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 070 could not create item_lookup'));
                }
            }
        }

        // Migration 071: an eBay order identity is scoped by seller account.
        // Sandbox and Production may expose the same textual OrderID, so the
        // historical global unique key must not merge their local cache rows.
        $orders = self::table('orders');
        if (self::table_exists($orders) && self::column_exists($orders, 'account_id')) {
            $duplicate_order = $wpdb->get_row(
                "SELECT account_id, ebay_order_id, COUNT(*) AS n FROM {$wpdb->prefix}lflister_orders GROUP BY account_id, ebay_order_id HAVING COUNT(*) > 1 LIMIT 1",
                ARRAY_A
            );
            if ($duplicate_order) {
                throw new \RuntimeException(esc_html(sprintf(
                    '[LaFactory Lister WC] migration 071 refused: order %s occurs %d times in account #%d',
                    (string)$duplicate_order['ebay_order_id'],
                    (int)$duplicate_order['n'],
                    (int)$duplicate_order['account_id']
                )));
            }

            $order_index_rows = $wpdb->get_results("SHOW INDEX FROM {$wpdb->prefix}lflister_orders", ARRAY_A) ?: [];
            $order_indexes = [];
            foreach ($order_index_rows as $order_index_row) {
                $order_index_name = (string)($order_index_row['Key_name'] ?? '');
                if ($order_index_name === '') {
                    continue;
                }
                if (!isset($order_indexes[$order_index_name])) {
                    $order_indexes[$order_index_name] = [
                        'non_unique' => (int)($order_index_row['Non_unique'] ?? 1),
                        'columns' => [],
                    ];
                }
                $order_indexes[$order_index_name]['columns'][(int)($order_index_row['Seq_in_index'] ?? 0)] =
                    (string)($order_index_row['Column_name'] ?? '');
            }
            foreach ($order_indexes as &$order_index) {
                ksort($order_index['columns']);
                $order_index['columns'] = array_values($order_index['columns']);
            }
            unset($order_index);

            foreach (array_keys($order_indexes) as $order_index_name) {
                $order_index = $order_indexes[$order_index_name];
                if ($order_index_name === 'PRIMARY'
                    || $order_index['non_unique'] !== 0
                    || $order_index['columns'] !== ['ebay_order_id']) {
                    continue;
                }
                if (!preg_match('/^[A-Za-z0-9_]+$/D', $order_index_name)
                    || $wpdb->query($wpdb->prepare("ALTER TABLE {$wpdb->prefix}lflister_orders DROP INDEX %i", $order_index_name)) === false) {
                    throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 071 could not drop legacy order index ' . $order_index_name));
                }
                unset($order_indexes[$order_index_name]);
            }

            $account_order_ok = isset($order_indexes['account_order'])
                && $order_indexes['account_order']['non_unique'] === 0
                && $order_indexes['account_order']['columns'] === ['account_id', 'ebay_order_id'];
            if (isset($order_indexes['account_order']) && !$account_order_ok) {
                if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_orders DROP INDEX account_order") === false) {
                    throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 071 could not replace account_order'));
                }
            }
            if (!$account_order_ok
                && $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_orders ADD UNIQUE KEY account_order (account_id,ebay_order_id)") === false) {
                throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 071 could not create account_order'));
            }

            $order_lookup_ok = isset($order_indexes['order_lookup'])
                && $order_indexes['order_lookup']['non_unique'] === 1
                && $order_indexes['order_lookup']['columns'] === ['ebay_order_id'];
            if (isset($order_indexes['order_lookup']) && !$order_lookup_ok) {
                if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_orders DROP INDEX order_lookup") === false) {
                    throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 071 could not replace order_lookup'));
                }
            }
            if (!$order_lookup_ok
                && $wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_orders ADD KEY order_lookup (ebay_order_id)") === false) {
                throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 071 could not create order_lookup'));
            }
        }

        // Migration 072: durable fencing token for long-running product imports.
        $import_queue = self::table('import_queue');
        if (self::table_exists($import_queue) && !self::column_exists($import_queue, 'claim_token')) {
            if ($wpdb->query("ALTER TABLE {$wpdb->prefix}lflister_import_queue ADD COLUMN claim_token VARCHAR(64) NOT NULL DEFAULT '' AFTER claimed_at") === false) {
                throw new \RuntimeException(esc_html('[LaFactory Lister WC] migration 072 could not add import_queue.claim_token'));
            }
        }
    }

    /**
     * Realign `lflister_sync_log.status` with what the run actually did.
     *
     * Three steps, in this order, on rows whose status is 'ok' or 'success':
     *
     *   1. Rows carrying a known INFORMATIONAL message in `errors` have it
     *      moved to `details`. Three patterns:
     *      "no oauth accounts connected" (order import),
     *      "Status pull: N listing(s) marked Ended" (cron_sync),
     *      the stop/resume_template report ("... stopped : 1 ended,
     *      0 failed"), when migration 059 skipped it because `details` was
     *      not empty.
     *   2. Whatever REMAINS in `errors` after that is a real failure: the row
     *      gets `status = 'error'`.
     *   3. A cron run that touched nothing and whose only note says no
     *      account is connected gets the 'skipped' status.
     *
     * Idempotent: on a second pass no row matches the conditions.
     *
     * Statuses are written as literals and NOT through LFLISTER_Sync::STATUS_*:
     * during activation only the time and database classes are loaded (see
     * the register_activation_hook comment in the main file), so a reference
     * to LFLISTER_Sync here would be a fatal error on a new install.
     *
     * @return array{promoted:int,skipped:int,notes_moved:int}
     */
    public static function realign_sync_log_status(): array
    {
        global $wpdb;
        $out = ['promoted' => 0, 'skipped' => 0, 'notes_moved' => 0];

        $t = self::table('sync_log');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) !== $t) {
            return $out;
        }

        $rows = $wpdb->get_results(
            "SELECT id, action, status, errors, details, products_synced, orders_imported
               FROM {$wpdb->prefix}lflister_sync_log
              WHERE COALESCE(status,'') IN ('ok','success')
                AND errors IS NOT NULL AND TRIM(errors) <> ''",
            ARRAY_A
        ) ?: [];

        foreach ($rows as $row) {
            $action = (string)$row['action'];
            $keep   = [];
            $notes  = [];
            foreach (preg_split('/\r\n|\r|\n/', (string)$row['errors']) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (self::is_informational_sync_note($action, $line)) {
                    $notes[] = $line;
                } else {
                    $keep[] = $line;
                }
            }

            $update = [];
            if ($notes) {
                $details = trim((string)$row['details']);
                $update['details'] = trim($details . "\n" . implode("\n", $notes));
                $update['errors']  = implode("\n", $keep);
                $out['notes_moved']++;
            }
            if ($keep) {
                $update['status'] = 'error'; // LFLISTER_Sync::STATUS_ERROR
                $out['promoted']++;
            }
            if ($update) {
                $wpdb->update($t, $update, ['id' => (int)$row['id']]);
            }
        }

        // 3. "Nothing to do" gets its own status. Deliberately narrow: a cron
        // run that synced nothing, imported nothing, has no error left, and
        // whose notes say no account was connected. The condition covers
        // both the rows the loop above just cleaned and those migration 062
        // already handled.
        $out['skipped'] = (int)$wpdb->query(
            "UPDATE {$wpdb->prefix}lflister_sync_log
                SET status = 'skipped'
              WHERE COALESCE(status,'') IN ('ok','success')
                AND action = 'cron_sync'
                AND TRIM(COALESCE(errors,'')) = ''
                AND COALESCE(products_synced,0) = 0
                AND COALESCE(orders_imported,0) = 0
                AND COALESCE(details,'') LIKE '%no oauth accounts connected%'"
        );

        return $out;
    }

    /**
     * Is this line of `errors` a NOTE rather than a failure?
     *
     * A closed list of known informational patterns. Everything else is
     * treated as a real error: when in doubt, reporting wrongly is better
     * than hiding.
     */
    private static function is_informational_sync_note(string $action, string $line): bool
    {
        if (stripos($line, 'no oauth accounts connected') !== false) {
            return true;
        }
        // A cron_sync note such as "Status pull: 3 listing(s) marked Ended".
        if (preg_match('/^Status pull:\s*\d+\s+listing\(s\) marked Ended$/i', $line)) {
            return true;
        }
        // The report of a successful template stop or resume.
        if (in_array($action, ['stop_template', 'resume_template'], true)
            && preg_match('/\b(stopped|resumed)\b/i', $line)) {
            return true;
        }
        return false;
    }

    /**
     * Take away from MySQL the right to write a date, then convert the
     * existing dates to UTC.
     *
     * Two steps, and the ORDER matters:
     *
     *   1. ALTER. While `updated_at` carries `ON UPDATE current_timestamp()`,
     *      any UPDATE in step 2 would reset that column to MySQL local time.
     *      The schema is disarmed first.
     *   2. Conversion, once per column. A second pass would subtract the
     *      offset twice.
     *
     * Two distinct offsets, because there are two legacy writers:
     * columns in LFLISTER_Time::STAMPED were written by MySQL
     *     (`DEFAULT current_timestamp()`) -> MySQL/UTC offset;
     * columns in LFLISTER_Time::SITE_LOCAL_LEGACY were written by PHP with
     *     `current_time('mysql')` -> SITE/UTC offset (`gmt_offset`).
     * Either can be zero while the other is not, so both are measured,
     * neither is assumed.
     *
     * "Once" is a property of the DATA (table `lflister_time_calibration`), not
     * of an option: a later pass only applies the difference, which is zero.
     *
     * @return array{altered:array<string,string[]>, shifted:array<string,int>, already:array<string,int>, lock_lost:bool, unclassified:array, db_offset:int, site_offset:int, skipped:bool}
     */
    public static function normalize_datetime_columns(): array
    {
        global $wpdb;

        $report = [
            'altered'      => [],
            'shifted'      => [],
            'already'      => [],
            'lock_lost'    => false,
            'unclassified' => [],
            'db_offset'    => 0,
            'site_offset'  => 0,
            'skipped'      => false,
        ];

        // -- 1. Disarm the schema ---------------------------------------
        $all = LFLISTER_Time::STAMPED;
        foreach (LFLISTER_Time::SITE_LOCAL_LEGACY as $key => $cols) {
            foreach ($cols as $c) {
                $all[$key]['legacy_' . $c] = $c;
            }
        }

        foreach ($all as $key => $cols) {
            $table = $wpdb->prefix . $key;
            if (!self::table_exists($table)) {
                continue;
            }
            foreach ($cols as $col) {
                if (!self::column_exists($table, $col)) {
                    continue;
                }
                $meta = $wpdb->get_row($wpdb->prepare(
                    "SELECT COLUMN_DEFAULT, EXTRA, IS_NULLABLE FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s",
                    $table, $col
                ), ARRAY_A);
                if (!$meta) {
                    continue;
                }
                $has_default  = stripos((string)$meta['COLUMN_DEFAULT'], 'current_timestamp') !== false;
                $has_on_update = stripos((string)$meta['EXTRA'], 'current_timestamp') !== false;
                $not_nullable = strtoupper((string)$meta['IS_NULLABLE']) === 'NO';
                if (!$has_default && !$has_on_update && !$not_nullable) {
                    continue;
                }
                // NULL is allowed: a row without a date must be able to SAY
                // so. A NULL can be counted; a silent '0000-00-00' cannot.
                $wpdb->query($wpdb->prepare('ALTER TABLE %i MODIFY COLUMN %i datetime DEFAULT NULL', $table, $col));
                if ($wpdb->last_error === '') {
                    $report['altered'][$key][] = $col;
                }
            }
        }

        // -- 2. Convert existing dates, once ---------------------------
        //
        // "Once" cannot rest on an option. The UPDATE's `WHERE` only checks
        // "not null and not zero": NOTHING in a row says whether it was
        // already converted, and every extra pass would shift the dates again,
        // irreversibly. An option can be lost: a database cleanup plugin, a
        // partial restore of `wp_options` over up-to-date files, an
        // accidental deletion.
        //
        // The calibration ledger therefore lives in a PLUGIN TABLE. Each
        // column records the offset ALREADY removed; a later pass only applies
        // the DIFFERENCE, which is zero. The `lflister_time_utc_normalized` option
        // remains as a marker only: its absence authorises nothing, it
        // TRIGGERS a warning.
        self::ensure_time_calibration_table();
        $ledger = self::time_calibration_ledger();
        $lock   = (string)get_option('lflister_time_utc_normalized', '');

        $db_offset   = LFLISTER_Time::db_offset_seconds();
        $site_offset = LFLISTER_Time::site_offset_seconds();
        $report['db_offset']   = $db_offset;
        $report['site_offset'] = $site_offset;

        // An install that converted its dates before the ledger existed has
        // the marker option as its only proof, and an empty ledger. Without
        // the seeding below, every column would read "never calibrated" and
        // the offset would be applied a second time.
        //
        // The marker is therefore read as evidence that a conversion took
        // place, and transcribed into the ledger.
        //
        // The recorded offset is the one measured NOW, since the original one
        // was not kept: `source` says so (":seeded") and `applied_in` keeps
        // the version stored in the marker. That value is informational; what
        // matters is that the column is ALREADY converted.
        // Column by column rather than "empty ledger": a resumed run leaves a
        // half-filled ledger, and only the missing columns must be seeded.
        $plan   = [];
        $seeded = 0;
        foreach (LFLISTER_Time::recalibration_plan($db_offset, $site_offset) as [$key, $col, $wanted, $origin]) {
            $table = $wpdb->prefix . $key;
            if (!self::table_exists($table) || !self::column_exists($table, $col)) {
                continue;
            }
            $plan[] = [$key, $col, $wanted, $origin];

            if ($lock !== '' && !isset($ledger[$key . '.' . $col])) {
                self::record_time_calibration($key, $col, $wanted, 0, $origin . ':seeded', $lock);
                $ledger[$key . '.' . $col] = ['applied_seconds' => $wanted, 'rows_shifted' => 0];
                $seeded++;
            }
        }
        if ($seeded > 0) {
            lflister_log(sprintf(
                '[LaFactory Lister WC][migration-065] time calibration ledger seeded from the legacy `lflister_time_utc_normalized` option (set in %s): %d column(s) recorded as already converted. Nothing was shifted.',
                $lock, $seeded
            ));
        }

        foreach ($plan as [$key, $col, $wanted, $origin]) {
            $table = $wpdb->prefix . $key;
            $id    = $key . '.' . $col;
            $done  = $ledger[$id] ?? null;

            // The correction the DATA already carries. A column never
            // calibrated is still in local time: zero seconds removed.
            $applied = $done === null ? 0 : (int)$done['applied_seconds'];

            // The TOTAL that must have been removed for the column to be UTC.
            // For a column already converted, it is what was removed, NOT a
            // fresh measurement. Otherwise a daylight saving change (the MySQL
            // offset dropping from +7200 to +3600) would shift correct data by
            // one hour.
            $target    = $done === null ? $wanted : $applied;
            $remaining = $target - $applied;

            if ($remaining === 0) {
                if ($done !== null) {
                    $report['already'][$id] = $applied;
                    continue;
                }
                // First visit of a column that owed nothing (offset measured
                // at zero: server in UTC, or site in UTC). It still enters the
                // LEDGER, with a zero offset.
                //
                // Otherwise the column would stay "never seen": if the
                // merchant later changes the site timezone from UTC to
                // Europe/Paris, `site_offset` becomes +7200 and the next pass
                // would shift correct data by two hours. The ledger says
                // "considered, nothing owed"; a LATER timezone change does not
                // reopen it.
                self::record_time_calibration($key, $col, 0, 0, (string)$origin);
                $ledger[$id] = ['applied_seconds' => 0, 'rows_shifted' => 0];
                continue;
            }

            $n = (int)$wpdb->query($wpdb->prepare(
                "UPDATE %i SET %i = DATE_SUB(%i, INTERVAL %d SECOND)
                  WHERE %i IS NOT NULL AND %i <> '0000-00-00 00:00:00'",
                $table,
                $col,
                $col,
                $remaining,
                $col,
                $col
            ));
            if ($n > 0) {
                $report['shifted'][$id] = $n;
            }

            // The ledger is written COLUMN BY COLUMN, right after its UPDATE,
            // not in one block at the end. An interruption in the middle (PHP
            // timeout, killed process) must not leave converted columns
            // without a trace, or the next pass would convert them a SECOND
            // time.
            self::record_time_calibration($key, $col, $target, $n, (string)$origin);
            $ledger[$id] = ['applied_seconds' => $target, 'rows_shifted' => $n];
        }

        // -- 2bis. The THIRD representation of time --------------------
        //
        // Run AFTER step 2, never before: a row rebuilt in UTC here and
        // then shifted by the ledger pass of the same run lost the offset
        // twice. Step 2 skips the zero dates, so they come out right.
        //
        // `lflister_sync_log` carries both `started` (unix integer) and
        // `created_at` (datetime, added by migration 028). An ALTER adding a
        // NOT NULL datetime column fills existing rows with
        // `0000-00-00 00:00:00`, a date that is neither null nor valid and
        // silently falls out of every period filter.
        //
        // Those rows have a valid `started`, so it is copied over. Idempotent
        // by construction (the condition cannot match afterwards), hence
        // outside the ledger above.
        $slog = self::table('sync_log');
        if (self::table_exists($slog) && self::column_exists($slog, 'created_at')) {
            // FROM_UNIXTIME returns the MySQL SESSION timezone: the offset is
            // subtracted in the SAME query to land in UTC, like the rest of
            // the column.
            $healed = (int)$wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}lflister_sync_log
                    SET created_at = DATE_SUB(FROM_UNIXTIME(started), INTERVAL %d SECOND)
                  WHERE started > 0
                    AND (created_at IS NULL OR created_at < '1971-01-01 00:00:00')",
                LFLISTER_Time::db_offset_seconds()
            ));
            if ($healed > 0) {
                $report['shifted']['lflister_sync_log.created_at (rebuilt from `started`)'] = $healed;
                lflister_log(sprintf(
                    '[LaFactory Lister WC][migration-061] %d sync_log row(s) carried a 0000-00-00 created_at, rebuilt from the unix `started` column',
                    $healed
                ));
            }
        }

        // The marker keeps its original value: it must say in WHICH version
        // the conversion took place, not which version ran the last
        // migration.
        if ($lock === '') {
            update_option('lflister_time_utc_normalized', LFLISTER_VERSION, false);
        }

        // "Nothing to do": every column of the plan already carried its
        // correction. This is the NORMAL case for every later pass.
        $report['skipped'] = ($report['already'] && !$report['shifted']);

        // -- 3. Report what happened ON SCREEN, not only in the log ----
        //
        // A mass date shift must not be silent: the merchant does not read
        // the PHP log, so the change is also written to the sync log.
        if ($report['shifted']) {
            $detail = implode(', ', array_map(
                static fn($k, $v) => $k . '=' . $v,
                array_keys($report['shifted']),
                $report['shifted']
            ));
            lflister_log(sprintf(
                '[LaFactory Lister WC][migration-061] UTC normalisation: MySQL offset %+ds, site offset %+ds, rows recalibrated: %s',
                $db_offset, $site_offset, $detail
            ));
            self::warn_in_sync_log('time_calibration', static fn(): string => sprintf(
                /* translators: 1: MySQL offset in seconds, 2: site offset in seconds, 3: list of table.column=rows */
                __('Timestamps were converted to UTC (MySQL offset %1$+d s, site offset %2$+d s). Rows recalibrated: %3$s', 'lafactory-lister-for-ebay'), esc_html($db_offset), esc_html($site_offset), esc_html($detail)));
        }

        // The marker is gone although the conversion did take place. The
        // data is safe thanks to the ledger, but the disappearance itself
        // signals a problem (partial restore, options cleaner) and must be
        // visible.
        $report['lock_lost'] = ($lock === '' && $report['already'] && !$report['shifted']);
        if ($report['lock_lost']) {
            $applied_list = implode(', ', array_map(
                static fn($k, $v) => $k . '=' . sprintf('%+d', $v) . 's',
                array_keys($report['already']),
                $report['already']
            ));
            lflister_log(sprintf(
                '[LaFactory Lister WC][migration-061] UTC normalisation asked to run again, refused: offset already applied on %d column(s) (%s). Nothing was shifted. The `lflister_time_utc_normalized` option had disappeared.',
                count($report['already']), $applied_list
            ));
            self::warn_in_sync_log('time_calibration', static fn(): string => sprintf(
                /* translators: 1: number of columns, 2: list of table.column=offset */
                __('The UTC conversion was asked to run a second time. Nothing was changed: the offset is already applied on %1$d column(s) (%2$s). The marker option was missing, which usually means a partial database restore.', 'lafactory-lister-for-ebay'), count($report['already']), esc_html($applied_list)));
        }

        // -- 4. A PARTIAL conversion is worse than none ----------------
        //
        // A datetime column missing from the three LFLISTER_Time lists stays in
        // local time while its neighbours move to UTC: two columns of the
        // SAME table stop being comparable. The check runs on what the
        // database actually contains, not on what the code declares.
        $coverage = LFLISTER_Time::coverage();
        if ($coverage['unclassified']) {
            $report['unclassified'] = $coverage['unclassified'];
            $names = implode(', ', array_map(
                static fn($c) => $c['table'] . '.' . $c['column'],
                $coverage['unclassified']
            ));
            lflister_log(sprintf(
                '[LaFactory Lister WC][migration-061] %d datetime column(s) are in NONE of LFLISTER_Time::STAMPED / SITE_LOCAL_LEGACY / EXTERNAL_UTC: %s. They keep the local clock while their neighbours moved to UTC.',
                count($coverage['unclassified']), $names
            ));
            self::warn_in_sync_log('time_coverage', static fn(): string => sprintf(
                /* translators: 1: number of columns, 2: list of table.column */
                __('%1$d date column(s) are not covered by the UTC conversion: %2$s. Dates in the same table may no longer be comparable.', 'lafactory-lister-for-ebay'), count($coverage['unclassified']), esc_html($names)));
        }

        return $report;
    }

    /**
     * The calibration ledger, one row per converted column.
     *
     * A TABLE rather than an option: a non-autoloaded option is invisible,
     * looks orphaned to a database cleaner, and is overwritten by a restore
     * of `wp_options`. A plugin table survives all three.
     */
    private static function ensure_time_calibration_table(): void
    {
        global $wpdb;

        $t = self::table('time_calibration');
        if (self::table_exists($t)) {
            return;
        }

        $charset_collate = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE {$wpdb->prefix}lflister_time_calibration (
            id int(11) unsigned NOT NULL AUTO_INCREMENT,
            table_key varchar(64) NOT NULL DEFAULT '',
            column_name varchar(64) NOT NULL DEFAULT '',
            applied_seconds int(11) NOT NULL DEFAULT 0,
            rows_shifted int(11) unsigned NOT NULL DEFAULT 0,
            source varchar(16) NOT NULL DEFAULT '',
            applied_in varchar(20) NOT NULL DEFAULT '',
            applied_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY tbl_col (table_key, column_name)
        ) {$charset_collate};");
    }

    /**
     * The ledger, indexed by "table.column".
     *
     * @return array<string, array{applied_seconds:int, rows_shifted:int, source:string, applied_in:string, applied_at:string}>
     */
    public static function time_calibration_ledger(): array
    {
        global $wpdb;

        $t = self::table('time_calibration');
        if (!self::table_exists($t)) {
            return [];
        }

        $out = [];
        foreach ((array)$wpdb->get_results("SELECT * FROM {$wpdb->prefix}lflister_time_calibration", ARRAY_A) as $r) {
            $out[$r['table_key'] . '.' . $r['column_name']] = [
                'applied_seconds' => (int)$r['applied_seconds'],
                'rows_shifted'    => (int)$r['rows_shifted'],
                'source'          => (string)$r['source'],
                'applied_in'      => (string)$r['applied_in'],
                'applied_at'      => (string)$r['applied_at'],
            ];
        }
        return $out;
    }

    /**
     * Record in the ledger the TOTAL offset a column now carries.
     *
     * `ON DUPLICATE KEY UPDATE` rather than a plain INSERT: a conversion
     * resumed after an interruption must replace its own row, not add a
     * second one.
     *
     * @param string $applied_in version to record; empty = the current
     *                           version. Seeding from the marker option passes
     *                           the version stored in the marker, so the
     *                           conversion is attributed to the version that
     *                           performed it.
     */
    private static function record_time_calibration(string $table_key, string $column, int $applied, int $rows, string $source, string $applied_in = ''): void
    {
        global $wpdb;

        $t = self::table('time_calibration');
        if (!self::table_exists($t)) {
            return;
        }

        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}lflister_time_calibration (table_key, column_name, applied_seconds, rows_shifted, source, applied_in, applied_at)
                  VALUES (%s, %s, %d, %d, %s, %s, %s)
             ON DUPLICATE KEY UPDATE applied_seconds = VALUES(applied_seconds),
                                     rows_shifted    = VALUES(rows_shifted),
                                     source          = VALUES(source),
                                     applied_in      = VALUES(applied_in),
                                     applied_at      = VALUES(applied_at)",
            $table_key, $column, $applied, $rows, $source,
            $applied_in !== '' ? $applied_in : LFLISTER_VERSION,
            LFLISTER_Time::now()
        ));
    }

    /**
     * Write a `status='warning'` row into the sync log.
     *
     * `LFLISTER_Sync::log_event` is the single writer of the log and is not
     * duplicated here. Migrations run on `plugins_loaded` priority 5, before
     * LFLISTER_Plugin::instance() has loaded anything, and during activation
     * outside any loading, so the class may not exist yet. It is loaded on
     * demand: that file only declares a class and has no side effect.
     *
     * @param callable():string $message
     */
    private static function warn_in_sync_log(string $action, callable $message): void
    {
        // The message is translated, and a translation asked for before `init`
        // makes WordPress 6.7+ log `_load_textdomain_just_in_time` on every
        // update of the plugin. Build it once `init` has run.
        if (!did_action('init')) {
            add_action('init', static function () use ($action, $message): void {
                self::warn_in_sync_log($action, $message);
            }, 20);
            return;
        }
        if (!class_exists('LFLISTER_Sync')) {
            $f = LFLISTER_DIR . 'includes/class-lflister-sync.php';
            if (!is_readable($f)) {
                return;
            }
            require_once $f;
        }
        if (!class_exists('LFLISTER_Sync') || !method_exists('LFLISTER_Sync', 'log_event')) {
            return;
        }
        LFLISTER_Sync::log_event($action, LFLISTER_Sync::STATUS_WARNING, (string) $message());
    }

    /**
     * Move SUCCESS messages stored in the `errors` column of the sync log
     * to `details`.
     *
     * Deliberately narrow: only the stop_template / resume_template actions,
     * and only when the status is a success. A real error recorded under
     * status='ok' (such as "account 1: no valid access token") is NOT
     * touched: it must stay visible as an error.
     *
     * @return int number of rows moved
     */
    public static function reclassify_sync_log_success_messages(): int
    {
        global $wpdb;
        $t = self::table('sync_log');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) !== $t) {
            return 0;
        }

        return (int)$wpdb->query(
            "UPDATE {$wpdb->prefix}lflister_sync_log
                SET details = errors, errors = ''
              WHERE action IN ('stop_template','resume_template')
                AND COALESCE(status,'') IN ('ok','success')
                AND errors IS NOT NULL AND TRIM(errors) <> ''
                AND (details IS NULL OR TRIM(details) = '')"
        );
    }

    /**
     * "No eBay account connected" is not a failure.
     *
     * A run is classified as successful only when `errors` is empty, so this
     * notice stored in `errors` would count every cron tick of an install
     * that has not connected an account yet (any install between activation
     * and onboarding) as a failed sync, and the notification badge would
     * report them to the merchant.
     *
     * The notice belongs in `details`, prefixed "Order import:". This
     * migration moves existing rows there.
     *
     * Deliberately narrow: it only touches rows whose `errors` column is
     * EXACTLY this known sentinel. A row mixing this message with a real
     * error stays an error. Idempotent.
     *
     * @return int Number of rows reclassified.
     */
    public static function reclassify_sync_log_no_account_notice(): int
    {
        global $wpdb;
        $t = self::table('sync_log');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) !== $t) {
            return 0;
        }

        $sentinel = 'no oauth accounts connected';

        return (int)$wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}lflister_sync_log
                SET details = TRIM(CONCAT(COALESCE(details,''), '\nOrder import: ', %s)),
                    errors  = ''
              WHERE COALESCE(status,'') IN ('ok','success')
                AND TRIM(COALESCE(errors,'')) = %s",
            $sentinel,
            $sentinel
        ));
    }

    /**
     * Load the dependency used by the orphan listing repair.
     *
     * `run_migrations()` can start from `plugins_loaded:5` or from an
     * activation hook, before `LFLISTER_Plugin::includes()`. In both sequences
     * LFLISTER_Templates is not loaded yet. The dependency is checked before the
     * first write so an incomplete package fails explicitly, without leaving
     * a partial repair in the database.
     */
    private static function ensure_templates_dependency(): void
    {
        if (class_exists('LFLISTER_Templates', false)) {
            return;
        }

        $file = defined('LFLISTER_DIR') ? LFLISTER_DIR . 'includes/class-lflister-templates.php' : '';
        if ($file === '' || !is_readable($file)) {
            throw new \RuntimeException(esc_html('[LaFactory Lister WC] LFLISTER_Templates dependency file is missing or unreadable'));
        }

        require_once $file;
        if (!class_exists('LFLISTER_Templates', false)) {
            throw new \RuntimeException(esc_html('[LaFactory Lister WC] LFLISTER_Templates dependency did not declare the expected class'));
        }
    }

    /**
     * Re-attach ORPHAN listings to their template.
     *
     * An orphan listing is a listing published from a template while the
     * (template, product) pair is missing from lflister_template_products. The
     * listing exists and costs fees at eBay, but NO template-scoped operation
     * covers it: neither bulk publish, nor relist candidates, nor the
     * inventory sync.
     *
     * It invents nothing: the listings row already carries the template that
     * published it, and only the missing link is written. Idempotent, safe to
     * call at any time.
     *
     * @param  bool $dry_run true = write nothing, only return the list
     * @return array{dry_run:bool,repaired:int,pairs:array}
     */
    public static function repair_orphan_listings(bool $dry_run = true): array
    {
        global $wpdb;
        $out = ['dry_run' => $dry_run, 'repaired' => 0, 'pairs' => []];

        $l  = self::table('listings');
        $tp = self::table('template_products');
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $l)) !== $l
            || $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tp)) !== $tp) {
            return $out;
        }

        $orphans = $wpdb->get_results(
            "SELECT DISTINCT l.template_id, l.product_id
               FROM {$wpdb->prefix}lflister_listings l
               LEFT JOIN {$wpdb->prefix}lflister_template_products tp
                      ON tp.template_id = l.template_id AND tp.product_id = l.product_id
              WHERE l.ebay_item_id > 0 AND l.template_id > 0 AND l.product_id > 0
                AND tp.product_id IS NULL",
            ARRAY_A
        );

        if (!$dry_run && !empty($orphans)) {
            self::ensure_templates_dependency();
        }

        foreach ((array)$orphans as $o) {
            $out['pairs'][] = [
                'template_id' => (int)$o['template_id'],
                'product_id'  => (int)$o['product_id'],
                'action'      => $dry_run ? 'WOULD ATTACH' : 'ATTACHED',
            ];
            if ($dry_run) continue;
            $wpdb->replace($tp, [
                'template_id' => (int)$o['template_id'],
                'product_id'  => (int)$o['product_id'],
            ], ['%d', '%d']);
            // Cache recomputed from the table: a product can have several
            // templates, so writing the last repaired value would overwrite
            // the others.
            LFLISTER_Templates::refresh_product_template_cache((int)$o['product_id']);
            $out['repaired']++;
        }
        return $out;
    }

    /**
     * Log one API call for the API log viewer.
     */
    public static function log_api_call(string $callname, string $status, int $duration_ms = 0, string $error = '', string $context = '', string $response = ''): void
    {
        global $wpdb;
        $row = [
            'callname'    => substr($callname, 0, 64),
            'status'      => substr($status, 0, 16),
            'duration_ms' => $duration_ms,
            'error'       => mb_substr($error, 0, 500, 'UTF-8'),
            'context'     => mb_substr($context, 0, 255, 'UTF-8'),
            'logged_at'   => time(),
        ];
        // The response body: `error` holds our summary of the refusal,
        // `response` what eBay ACTUALLY answered. The column is added by
        // migration 067, so it is only written when it exists: an install
        // not yet migrated must not lose its log row.
        if ($response !== '' && self::api_log_has_response()) {
            $row['response'] = mb_substr($response, 0, 1000, 'UTF-8');
        }
        $wpdb->insert(self::table('api_log'), $row);
    }

    /**
     * Does the `response` column exist? The answer is cached for the request.
     */
    private static function api_log_has_response(): bool
    {
        static $has = null;
        if ($has !== null) { return $has; }
        global $wpdb;
        $t = self::table('api_log');
        $has = (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'response'",
            $t
        ));
        return $has;
    }

    /**
     * EVERYTHING eBay said, as one line of text.
     *
     * Keeping only `errors[0]['message']` would lose three things:
     *
     *   1. `errorId`, the only field searchable in the eBay documentation
     *      (38204 seller not eligible, 38248 discount out of bounds, 345056
     *      SKU and listingIds mixed).
     *   2. `longMessage`: `message` is the title, `longMessage` names the
     *      faulty field.
     *   3. Errors 2..n: eBay often refuses for several reasons at once.
     *
     * @param  string|array $body Raw body, or an already decoded response
     * @param  int          $code HTTP code, for the fallback
     */
    public static function api_errors_to_text($body, int $code = 0): string
    {
        if (is_array($body)) {
            $data = $body;
            $raw_body = '';
        } else {
            $raw_body = (string) $body;
            $data = json_decode($raw_body, true);
        }
        $parts = [];

        foreach (['errors', 'warnings'] as $node) {
            foreach ((array) ($data[$node] ?? []) as $e) {
                if (!is_array($e)) { continue; }
                $id      = trim((string) ($e['errorId'] ?? ''));
                $message = trim((string) ($e['message'] ?? ''));
                $long    = trim((string) ($e['longMessage'] ?? ''));

                $line = $id !== '' ? '[' . $id . ']' : '';
                if ($message !== '') { $line .= ($line !== '' ? ' ' : '') . $message; }
                if ($long !== '' && $long !== $message) {
                    $line .= ($line !== '' ? ' : ' : '') . $long;
                }

                $params = [];
                foreach ((array) ($e['parameters'] ?? []) as $p) {
                    if (!is_array($p)) { continue; }
                    $name = trim((string) ($p['name'] ?? ''));
                    $val  = trim((string) ($p['value'] ?? ''));
                    if ($name !== '' || $val !== '') {
                        $params[] = ($name !== '' ? $name . '=' : '') . $val;
                    }
                }
                if (!empty($params)) { $line .= ' (' . implode(', ', $params) . ')'; }

                if (trim($line) !== '') { $parts[] = trim($line); }
            }
        }

        if (!empty($parts)) { return implode(' | ', $parts); }

        // No usable error node: eBay answered something else (HTML portal,
        // empty body, gateway). Return what we have rather than a bare
        // "HTTP 500", since this is exactly the case that needs to be seen.
        $clean = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($raw_body)));
        if ($clean !== '') {
            return mb_substr($clean, 0, 400) . ($code > 0 ? " (HTTP {$code})" : '');
        }
        return $code > 0 ? "HTTP {$code}" : '';
    }

    /**
     * Actual consumption of the eBay API call quota.
     *
     * The data is the call log: one row per call in lflister_api_log. Calls are
     * counted since eBay's last reset, that is midnight Pacific time, not
     * midnight in the store's timezone. A counter stuck at zero would never
     * warn before eBay throttles the store.
     *
     * The ceiling: 5,000 calls/day is eBay's default application-level limit
     * for the Trading API, granted to any application that has not been
     * through the App Check. It is not universal: a validated application
     * can go much higher, and some calls have their own ceiling. Hence the
     * `lflister_api_limit_daily` option (and filter), to be set with the real
     * figure returned by Trading GetApiAccessRules.
     *
     * @return array{used:int,limit:int,pct:int,remaining:int,window_start:int,
     *               reset_ts:int,reset_label:string,source:string}
     */
    public static function api_quota(): array
    {
        $window_start = self::ebay_quota_window_start();
        $limit        = (int) apply_filters('lflister_api_limit_daily', (int) get_option('lflister_api_limit_daily', 5000));
        if ($limit < 1) $limit = 5000;

        $used = self::count_api_calls_since($window_start);
        $pct  = (int) min(100, round($used / $limit * 100));

        return [
            'used'         => $used,
            'limit'        => $limit,
            'pct'          => $pct,
            'remaining'    => max(0, $limit - $used),
            'window_start' => $window_start,
            'reset_ts'     => $window_start + 86400,
            'reset_label'  => self::ebay_quota_reset_label($window_start + 86400),
            'source'       => self::table('api_log'),
        ];
    }

    /** Number of eBay calls logged since $ts (inclusive). */
    public static function count_api_calls_since(int $ts): int
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_api_log WHERE logged_at >= %d",
            $ts
        ));
    }

    /**
     * Midnight Pacific time, as a UTC timestamp. This is when eBay resets its
     * counters, whatever the store's timezone.
     */
    public static function ebay_quota_window_start(?int $now = null): int
    {
        $now = $now ?? time();
        try {
            $tz  = new \DateTimeZone('America/Los_Angeles');
            $dt  = new \DateTime('@' . $now);
            $dt->setTimezone($tz);
            $dt->setTime(0, 0, 0);
            return (int) $dt->format('U');
        } catch (\Throwable $e) {
            // No timezone database: fall back to local midnight, which is
            // still better than a counter stuck at zero.
            return (int) strtotime('today midnight', $now);
        }
    }

    /**
     * The reset time, expressed in the store's timezone.
     *
     * wp_date() converts to the site timezone; date_i18n() expects an
     * already shifted timestamp, hence the explicit offset in the fallback.
     */
    public static function ebay_quota_reset_label(int $reset_ts): string
    {
        $format = (string) get_option('time_format', 'H:i');
        return function_exists('wp_date')
            ? (string) wp_date($format, $reset_ts)
            : (string) date_i18n($format, $reset_ts + (int) ((float) get_option('gmt_offset', 0) * HOUR_IN_SECONDS));
    }

    /**
     * Log a stock change push for the stock log viewer.
     */
    public static function log_stock_change(int $product_id, string $ebay_item_id, int $qty_before, int $qty_after, string $source = 'sync', string $note = ''): void
    {
        global $wpdb;
        $wpdb->insert(self::table('stocks_log'), [
            'product_id'   => $product_id,
            'ebay_item_id' => $ebay_item_id,
            'qty_before'   => $qty_before,
            'qty_after'    => $qty_after,
            'source'       => substr($source, 0, 32),
            'note'         => mb_substr($note, 0, 255, 'UTF-8'),
            'logged_at'    => time(),
        ]);
    }

    /**
     * Check if plugin needs database update.
     */
    public static function maybe_update(): void
    {
        $db_version = get_option('lflister_version', '0.0.0');
        // The version comparison alone would miss an installation STOPPED
        // HALFWAY. `lflister_install_complete` is only written at the very end by
        // mark_install_complete(): as long as it differs from LFLISTER_VERSION, the
        // migration path runs again (idempotent: dbDelta and the migrations
        // check information_schema before acting).
        $install_done = get_option('lflister_install_complete', '');
        if (version_compare($db_version, LFLISTER_VERSION, '<') || $install_done !== LFLISTER_VERSION) {
            // A migration that throws must not take the whole site down: the
            // error is stored and shown to admins. It is retried after a
            // five-minute backoff, or at once on an administrator's admin
            // page: a failing ALTER replayed on every front-end request
            // loaded the database for nothing.
            $admin_retry = is_admin() && current_user_can('manage_options');
            if (get_transient('lflister_migration_backoff') && !$admin_retry) {
                return;
            }
            try {
                self::create_tables();
                self::seed_sites();
                self::run_migrations();
                delete_option('lflister_migration_error');
                delete_transient('lflister_migration_backoff');
            } catch (\Throwable $e) {
                $message = $e->getMessage();
                update_option('lflister_migration_error', $message, false);
                set_transient('lflister_migration_backoff', 1, 5 * MINUTE_IN_SECONDS);
                lflister_log('[LaFactory Lister WC] migration failed: ' . $message);
                add_action('admin_notices', static function () use ($message) {
                    echo '<div class="notice notice-error"><p><strong>LaFactory Lister</strong>: '
                        . esc_html__('database migration failed. It is retried at the next admin page load, and every five minutes otherwise.', 'lafactory-lister-for-ebay') . ' '
                        . esc_html($message) . '</p></div>';
                });
                return;
            }
            // These options are only read by the cron, so they must not be
            // autoloaded on every request. update_option does not change the
            // autoload flag of an existing option: it is set explicitly.
            global $wpdb;
            $wpdb->query(
                "UPDATE {$wpdb->options} SET autoload = 'off'
                  WHERE option_name IN ('lflister_last_cron_run', 'lflister_last_status_sync', 'lflister_ai_provider')
                    AND autoload NOT IN ('off', 'no')"
            );
            // Remove an obsolete diagnostics cache key. The cleanup lives here
            // rather than in the activation hook, because a file update never
            // re-activates the plugin.
            delete_option('lflister_tools_diag_stats_v1_fallback');
            delete_transient('lflister_tools_diag_stats_v1');

            wp_cache_delete('alloptions', 'options');
            self::mark_install_complete();
        }
    }

}
