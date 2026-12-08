<?php
/**
 * WP-Lister for eBay -> LaFactory Lister migrator.
 *
 * Scope (v1.9.0) :
 *   - ebay_profiles  -> lflister_templates      (listing templates)
 *   - ebay_auctions  -> lflister_listings       (active/ended items)
 *   - ebay_orders    -> lflister_orders         (order headers, best-effort)
 *
 * Out of scope for now :
 *   - ebay_categories / ebay_store_categories (re-synced from eBay API anyway)
 *   - ebay_shipping   (same)
 *   - ebay_messages   (re-pulled live from eBay)
 *   - ebay_log        (history, not needed)
 *   - ebay_payment    (irrelevant on Managed Payments marketplaces)
 *
 * Public API :
 *   LFLISTER_WpListerMigrator::detect()          : returns info about source tables
 *   LFLISTER_WpListerMigrator::migrate($options) : performs migration, returns summary
 *
 * All writes go through $wpdb->insert/update so standard WP sanitation applies.
 * No direct SQL to production tables outside this class.
 */

defined('ABSPATH') || exit;

class LFLISTER_WpListerMigrator
{
    /** Source table names assumed equal to {prefix}{suffix} (e.g. wp_ebay_profiles). */
    private const SRC = [
        'profiles' => 'ebay_profiles',
        'auctions' => 'ebay_auctions',
        'orders'   => 'ebay_orders',
    ];

    /** All WP-Lister tables (for optional cleanup after migration). */
    private const ALL_SRC_TABLES = [
        'ebay_profiles', 'ebay_auctions', 'ebay_orders',
        'ebay_categories', 'ebay_store_categories',
        'ebay_shipping', 'ebay_payment', 'ebay_transactions',
        'ebay_messages', 'ebay_accounts', 'ebay_sites',
        'ebay_jobs', 'ebay_log', 'ebay_stocks_log',
    ];

    /**
     * Drop all residual WP-Lister tables after a confirmed migration.
     * Caller is responsible for making sure migrate() was run (the UI enforces
     * this via a post-migration confirm dialog).
     */
    public static function cleanup_source(): array
    {
        global $wpdb;
        $dropped = [];
        $errors  = [];
        foreach (self::ALL_SRC_TABLES as $t) {
            $table = $wpdb->prefix . $t;
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
            if ($wpdb->last_error) {
                $errors[] = "{$t}: {$wpdb->last_error}";
            } else {
                $dropped[] = $table;
            }
        }
        // Also wipe options the WP-Lister plugin scattered in wp_options
        $opt_like = $wpdb->esc_like('wplister_') . '%';
        $opt_count = (int)$wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $opt_like
        ));
        return [
            'dropped'        => $dropped,
            'errors'         => $errors,
            'options_wiped'  => $opt_count,
        ];
    }

    /** Detect WP-Lister source data availability. */
    public static function detect(): array
    {
        global $wpdb;
        $out = ['available' => false, 'tables' => []];
        foreach (self::SRC as $key => $suffix) {
            $table  = $wpdb->prefix . $suffix;
            $exists = (bool)$wpdb->get_var($wpdb->prepare(
                "SHOW TABLES LIKE %s", $table
            ));
            $count = $exists ? (int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $table)) : 0;
            $out['tables'][$key] = ['table' => $table, 'exists' => $exists, 'rows' => $count];
            if ($exists && $count > 0) $out['available'] = true;
        }
        return $out;
    }

    /**
     * Run the migration.
     *
     * @param array $options  [
     *   'dry_run'            => bool  default true,
     *   'site_id'            => int   default 0 (EBAY_US) - used for templates without site info
     *   'overwrite_existing' => bool  default false (skip when same source_id already migrated)
     * ]
     */
    public static function migrate(array $options = []): array
    {
        $opts = array_merge([
            'dry_run'            => true,
            'site_id'            => 0,
            'overwrite_existing' => false,
        ], $options);

        $summary = [
            'dry_run'   => (bool)$opts['dry_run'],
            'templates' => ['read' => 0, 'written' => 0, 'skipped' => 0, 'errors' => []],
            'listings'  => ['read' => 0, 'written' => 0, 'skipped' => 0, 'errors' => []],
            'orders'    => ['read' => 0, 'written' => 0, 'skipped' => 0, 'errors' => []],
            'mapping'   => ['profile_id_to_template_id' => []],
        ];

        $detect = self::detect();
        if (!$detect['available']) {
            $summary['error'] = 'No WP-Lister source tables found.';
            return $summary;
        }

        self::migrate_profiles($summary, $opts);
        self::migrate_auctions($summary, $opts);
        self::migrate_orders($summary, $opts);

        return $summary;
    }

    // ── Profiles -> Templates ────────────────────────────────────────────

    private static function migrate_profiles(array &$summary, array $opts): void
    {
        global $wpdb;
        $src = $wpdb->prefix . self::SRC['profiles'];
        if (!$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $src))) return;

        $rows = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}ebay_profiles", ARRAY_A);
        $summary['templates']['read'] = count($rows ?: []);
        $tpl_table = $wpdb->prefix . 'lflister_templates';

        foreach ($rows as $row) {
            try {
                // Another plugin's column: arrays only, never an object.
                // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- WP-Lister stores PHP-serialized profiles; allowed_classes => false keeps any object out.
                $details = unserialize((string)$row['details'], ['allowed_classes' => false]);
                $details = is_array($details) ? $details : [];
                $existing = $wpdb->get_var($wpdb->prepare(
                    "SELECT template_id FROM `{$wpdb->prefix}lflister_templates` WHERE name = %s AND deleted_at IS NULL LIMIT 1",
                    $row['profile_name']
                ));
                if ($existing && !$opts['overwrite_existing']) {
                    $summary['templates']['skipped']++;
                    $summary['mapping']['profile_id_to_template_id'][(int)$row['profile_id']] = (int)$existing;
                    continue;
                }

                $data = self::map_profile_to_template($row, $details, $opts['site_id']);

                if ($opts['dry_run']) {
                    $summary['templates']['written']++;
                    continue;
                }

                if ($existing) {
                    $new_id = LFLISTER_DB::update($tpl_table, $data, ['template_id' => (int)$existing]) === false
                        ? 0 : (int)$existing;
                } else {
                    $new_id = LFLISTER_DB::insert($tpl_table, $data) === false ? 0 : (int)$wpdb->insert_id;
                }
                if ($new_id > 0) {
                    $summary['mapping']['profile_id_to_template_id'][(int)$row['profile_id']] = $new_id;
                    $summary['templates']['written']++;
                } else {
                    $summary['templates']['errors'][] = "profile_id={$row['profile_id']}: insert failed - " . ($wpdb->last_error ?: 'unknown');
                }
            } catch (\Throwable $e) {
                $summary['templates']['errors'][] = "profile_id={$row['profile_id']}: " . $e->getMessage();
            }
        }
    }

    private static function map_profile_to_template(array $row, array $details, int $default_site_id): array
    {
        // WPL profile details contain flat-ish keys we can map directly.
        // Unknown keys fall back to the LFLISTER defaults (see class-lflister-settings.php).
        $site_id = (int)($details['site_id'] ?? $default_site_id);
        $type    = strtolower((string)$row['type']);
        $listing_type = $type === 'chinese' ? 'Chinese' : 'FixedPriceItem';

        return [
            'name'                    => (string)($row['profile_name'] ?: 'Imported from WP-Lister'),
            'status'                  => 'A',
            'site_id'                 => $site_id,
            // The insert bypasses LFLISTER_Templates::save(), which resolves
            // "default account" 0: order lines are matched on t.account_id,
            // so a template left at 0 books every sale without a product.
            'account_id'              => class_exists('LFLISTER_OAuth') ? LFLISTER_OAuth::listing_account_id(0) : 0,
            'listing_type'            => $listing_type,
            'ebay_duration'           => (string)($row['listing_duration'] ?: ($details['listing_duration'] ?? 'GTC')),
            'category'                => (int)($details['ebay_category_1_id'] ?? $details['primary_category_id'] ?? 0),
            'sec_category'            => (int)($details['ebay_category_2_id'] ?? 0),
            'store_category_id'       => (int)($details['ebay_store_category_1_id'] ?? 0),
            'store_category2_id'      => (int)($details['ebay_store_category_2_id'] ?? 0),
            'condition_id'            => (int)($details['condition_id'] ?? 0),
            'condition_description'   => (string)($details['condition_description'] ?? ''),
            'currency'                => (string)($details['currency'] ?? 'USD'),
            'postal_code'             => (string)($details['postal_code'] ?? ''),
            'item_location_city'      => (string)($details['location'] ?? ''),
            'item_location_country'   => (string)($details['country'] ?? 'US'),
            'dispatch_days'           => (int)($details['dispatch_time_max'] ?? 1),
            'shipping_type'           => (string)(substr((string)($details['shipping_type'] ?? 'F'), 0, 1)),
            'free_shipping'           => !empty($details['domestic_free_shipping']) ? 'Y' : 'N',
            'shipping_cost'           => (float)($details['shipping_cost'] ?? 0),
            'shipping_cost_additional'=> (float)($details['shipping_cost_additional'] ?? 0),
            'international_shipping_cost'=> (float)($details['intl_shipping_cost'] ?? 0),
            'price_markup_type'       => (string)($details['markup_type'] ?? 'none'),
            'price_markup_value'      => (float)($details['markup'] ?? 0),
            'price_rounding'          => (string)($details['rounding'] ?? 'none'),
            'oos_action'              => (string)($details['oos_action'] ?? 'zero_qty'),
            'enable_best_offer'       => !empty($details['best_offer_enabled']) ? 'Y' : 'N',
            'best_offer_auto_accept'  => isset($details['best_offer_auto_accept']) ? (float)$details['best_offer_auto_accept'] : null,
            'best_offer_auto_decline' => isset($details['best_offer_auto_reject']) ? (float)$details['best_offer_auto_reject'] : null,
            'auto_relist'             => !empty($details['auto_relist']) ? 'Y' : 'N',
            'subtitle'                => (string)($details['subtitle'] ?? ''),
            'private_listing'         => !empty($details['private_listing']) ? 'Y' : 'N',
            'max_images'              => (int)($details['max_images'] ?? 12),
            'item_specifics'          => isset($details['item_specifics']) ? maybe_serialize($details['item_specifics']) : '',
            'description_template'    => (string)($details['post_content'] ?? ''),
        ];
    }

    // ── Auctions -> Listings ─────────────────────────────────────────────

    private static function migrate_auctions(array &$summary, array $opts): void
    {
        global $wpdb;
        $src = $wpdb->prefix . self::SRC['auctions'];
        if (!$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $src))) return;

        $rows = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}ebay_auctions", ARRAY_A);
        $summary['listings']['read'] = count($rows ?: []);
        $dst = $wpdb->prefix . 'lflister_listings';
        $tpl_map = $summary['mapping']['profile_id_to_template_id'];

        foreach ($rows as $row) {
            try {
                // lflister_listings.ebay_item_id is bigint unsigned. WP-Lister stores
                // numeric-as-string but any non-digit source id would silently
                // collapse to 0 on insert. Extract digits; skip if empty.
                $raw_id       = (string)($row['ebay_id'] ?? '');
                $ebay_item_id = preg_replace('/\D+/', '', $raw_id);
                if ($ebay_item_id === '') { $summary['listings']['skipped']++; continue; }
                $existing = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM `{$wpdb->prefix}lflister_listings` WHERE ebay_item_id = %d LIMIT 1",
                    (int)$ebay_item_id
                ));
                if ($existing && !$opts['overwrite_existing']) {
                    $summary['listings']['skipped']++;
                    continue;
                }

                $start_ts = strtotime((string)($row['date_published'] ?? $row['date_created'] ?? '')) ?: 0;

                $data = [
                    'ebay_item_id'  => (int)$ebay_item_id,
                    'product_id'    => (int)($row['post_id'] ?? 0),
                    'template_id'   => (int)($tpl_map[(int)$row['profile_id']] ?? 0),
                    'listing_type'  => (string)(($row['auction_type'] ?? '') ?: 'FixedPriceItem'),
                    'title'         => (string)($row['auction_title'] ?? ''),
                    'ebay_price'    => number_format((float)($row['price'] ?? 0), 2, '.', ''),
                    'ebay_quantity' => (int)($row['quantity'] ?? 0),
                    'status'        => self::map_listing_status((string)($row['status'] ?? '')),
                    'ebay_url'      => (string)($row['ViewItemURL'] ?? ''),
                    'listing_start' => $start_ts,
                    'last_sync'     => time(),
                ];

                if ($opts['dry_run']) { $summary['listings']['written']++; continue; }

                $written = $existing
                    ? $wpdb->update($dst, $data, ['id' => (int)$existing])
                    : LFLISTER_DB::insert($dst, $data);
                if ($written === false) {
                    $summary['listings']['errors'][] = "ebay_id={$row['ebay_id']}: write failed - " . ($wpdb->last_error ?: 'unknown');
                    continue;
                }
                $summary['listings']['written']++;
            } catch (\Throwable $e) {
                $summary['listings']['errors'][] = "ebay_id={$row['ebay_id']}: " . $e->getMessage();
            }
        }
    }

    private static function map_listing_status(string $wpl): string
    {
        switch (strtolower($wpl)) {
            case 'published':
            case 'active':
                return 'Active';
            case 'ended':
            case 'completed':
                return 'Ended';
            case 'sold':
                return 'Sold';
            case 'error':
            case 'failed':
                return 'Error';
            default:
                return ucfirst($wpl) ?: 'Unknown';
        }
    }

    // ── Orders (best-effort header import) ───────────────────────────────

    private static function migrate_orders(array &$summary, array $opts): void
    {
        global $wpdb;
        $src = $wpdb->prefix . self::SRC['orders'];
        if (!$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $src))) return;

        $rows = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}ebay_orders", ARRAY_A);
        $summary['orders']['read'] = count($rows ?: []);
        $dst = $wpdb->prefix . 'lflister_orders';
        if (!$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $dst))) {
            // lflister_orders may not exist on older LFLISTER schemas - skip silently
            return;
        }

        foreach ($rows as $row) {
            try {
                $order_id = (string)($row['order_id'] ?? '');
                if ($order_id === '') { $summary['orders']['skipped']++; continue; }

                $existing = $wpdb->get_var($wpdb->prepare(
                    "SELECT id FROM `{$wpdb->prefix}lflister_orders` WHERE ebay_order_id = %s LIMIT 1",
                    $order_id
                ));
                $wc_order_id = (int)($row['post_id'] ?? 0);
                if ($existing && !$opts['overwrite_existing']) {
                    // Migrated by an earlier run: the WooCommerce order may
                    // still lack the meta the importer looks for.
                    if (!$opts['dry_run']) {
                        self::stamp_wc_order($wc_order_id, $order_id);
                    }
                    $summary['orders']['skipped']++;
                    continue;
                }

                $data = [
                    'ebay_order_id'    => $order_id,
                    'buyer'            => (string)(($row['buyer_userid'] ?? '') ?: ($row['buyer_name'] ?? '')),
                    'total_price'      => number_format((float)($row['total'] ?? 0), 2, '.', ''),
                    'sale_price'       => number_format((float)($row['total'] ?? 0), 2, '.', ''),
                    'order_status'     => (string)(($row['CompleteStatus'] ?? '') ?: (($row['status'] ?? '') ?: 'AwaitingShipment')),
                    'shipping_service' => (string)($row['ShippingService'] ?? ''),
                    'order_date'       => self::valid_dt((string)($row['date_created'] ?? '')),
                    'wc_order_id'      => $wc_order_id,
                    // The importer keys its cache on (account_id, order): a
                    // row left at 0 sits next to the one the next import
                    // writes for the real account.
                    'account_id'       => class_exists('LFLISTER_OAuth') ? LFLISTER_OAuth::listing_account_id(0) : 0,
                ];

                if ($opts['dry_run']) { $summary['orders']['written']++; continue; }

                $written = $existing
                    ? LFLISTER_DB::update($dst, $data, ['id' => (int)$existing])
                    : LFLISTER_DB::insert($dst, $data);
                if ($written === false) {
                    $summary['orders']['errors'][] = "order_id={$order_id}: write failed - " . ($wpdb->last_error ?: 'unknown');
                    continue;
                }
                self::stamp_wc_order($wc_order_id, $order_id);
                $summary['orders']['written']++;
            } catch (\Throwable $e) {
                $summary['orders']['errors'][] = "order_id={$row['order_id']}: " . $e->getMessage();
            }
        }
    }

    /**
     * Mark a WooCommerce order created by WP-Lister as the eBay order it is.
     *
     * LFLISTER_Import::order_exists() recognises an eBay order by this meta.
     * Without it, the next import creates a second WooCommerce order for every
     * order WP-Lister had already created, and reduces the stock again.
     */
    private static function stamp_wc_order(int $wc_order_id, string $ebay_order_id): void
    {
        if ($wc_order_id <= 0 || $ebay_order_id === '' || !function_exists('wc_get_order')) {
            return;
        }
        $wc_order = wc_get_order($wc_order_id);
        if ($wc_order && (string)$wc_order->get_meta('_lflister_ebay_order_id') === '') {
            $wc_order->update_meta_data('_lflister_ebay_order_id', $ebay_order_id);
            $wc_order->save();
        }
    }

    private static function valid_dt(string $dt): ?string
    {
        $t = strtotime($dt);
        return $t ? gmdate('Y-m-d H:i:s', $t) : null;
    }
}
