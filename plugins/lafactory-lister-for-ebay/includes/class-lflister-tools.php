<?php
/**
 * Tools - price/stock audits, bulk operations, maintenance and diagnostics.
 */

defined('ABSPATH') || exit;

class LFLISTER_Tools
{
    /**
     * Check price/stock consistency between WC and eBay.
     */
    public static function check_price_stock(): array
    {
        global $wpdb;
        $listings = $wpdb->get_results(
            "SELECT l.*, l.ebay_quantity_override AS listing_override, t.qty_mode, t.qty_fixed, t.ebay_quantity_override AS tpl_override FROM {$wpdb->prefix}lflister_listings l LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id WHERE l.status = 'Active'",
            ARRAY_A
        );

        $issues = [];
        foreach ($listings as $listing) {
            $product = wc_get_product((int)$listing['product_id']);
            if (!$product) {
                $issues[] = [
                    'product_id'    => $listing['product_id'],
                    'ebay_item_id'  => $listing['ebay_item_id'],
                    'issue'         => 'Product not found in WooCommerce',
                    'message'       => __('The WooCommerce product no longer exists.', 'lafactory-lister-for-ebay'),
                    'type'          => 'missing',
                ];
                continue;
            }

            // Unmanaged stock means unlimited. Comparing it to the eBay
            // quantity would report a permanent, false "Stock mismatch".
            $wc_stock = LFLISTER_Export::effective_stock($product);
            if ($wc_stock === null) continue;
            $ebay_qty   = (int)$listing['ebay_quantity'];

            // A template can cap the eBay quantity on purpose: the gap that
            // counts is with the quantity the sync would push.
            $expected_qty = self::expected_ebay_qty($listing, (int)$wc_stock);
            if ($expected_qty !== $ebay_qty) {
                $issues[] = [
                    'product_id'    => $listing['product_id'],
                    'product_name'  => $product->get_name(),
                    'ebay_item_id'  => $listing['ebay_item_id'],
                    'issue'         => "Stock mismatch: expected={$expected_qty} (WC={$wc_stock}), eBay={$ebay_qty}",
                    'message'       => sprintf(
                        /* translators: 1: quantity the sync would push, 2: shop stock, 3: quantity on eBay */
                        __('Stock: %1$d expected on eBay (shop stock %2$d), eBay shows %3$d.', 'lafactory-lister-for-ebay'),
                        $expected_qty, (int)$wc_stock, $ebay_qty
                    ),
                    'type'          => 'stock',
                    'wc_value'      => $wc_stock,
                    'ebay_value'    => $ebay_qty,
                ];
            }
        }

        // Price: the rule of the price sync (template markup, rounding,
        // marketplace currency), read only, so the audit compares the price
        // eBay shows with the price the sync would send.
        foreach (LFLISTER_Sync::price_drift_rows(['drifted_only' => true, 'manual' => true]) as $row) {
            $currency = (string)($row['currency'] ?: $row['site_currency']);
            $issues[] = [
                'product_id'   => $row['product_id'],
                'product_name' => $row['product_name'],
                'ebay_item_id' => $row['ebay_item_id'],
                'issue'        => sprintf('Price mismatch: expected=%.2f, eBay=%.2f', (float)$row['expected'], (float)$row['actual']),
                'message'      => sprintf(
                    /* translators: 1: price the rule expects, 2: price on eBay, both with their currency */
                    __('Price: %1$s expected on eBay, eBay shows %2$s.', 'lafactory-lister-for-ebay'),
                    trim($currency . ' ' . number_format_i18n((float)$row['expected'], 2)),
                    trim($currency . ' ' . number_format_i18n((float)$row['actual'], 2))
                ),
                'type'         => 'price',
                'wc_value'     => $row['expected'],
                'ebay_value'   => $row['actual'],
            ];
        }

        return $issues;
    }

    /** The quantity the stock sync pushes for this listing row. */
    private static function expected_ebay_qty(array $listing, int $wc_stock): int
    {
        return LFLISTER_Sync::cap_qty_by_template(
            ['ebay_quantity_override' => $listing['listing_override'] ?? 0],
            [
                'qty_mode'               => $listing['qty_mode'] ?? 'auto',
                'qty_fixed'              => $listing['qty_fixed'] ?? 1,
                'ebay_quantity_override' => $listing['tpl_override'] ?? 0,
            ],
            max(0, $wc_stock)
        );
    }

    /**
     * Find active listings with out-of-stock WC products.
     */
    public static function check_out_of_stock(): array
    {
        global $wpdb;
        $listings = $wpdb->get_results(
            "SELECT l.* FROM {$wpdb->prefix}lflister_listings l WHERE l.status = 'Active' AND l.ebay_quantity > 0",
            ARRAY_A
        );

        $issues = [];
        foreach ($listings as $listing) {
            $product = wc_get_product((int)$listing['product_id']);
            if (!$product) continue;

            // This screen offers to END the listings it returns. A product
            // without stock management is not out of stock by quantity: only
            // is_in_stock() decides, so sellable listings are never offered.
            $wc_stock = LFLISTER_Export::effective_stock($product);
            $oos = ($wc_stock === null) ? !$product->is_in_stock() : ($wc_stock <= 0);
            if ($oos) {
                $issues[] = [
                    'product_id'   => $listing['product_id'],
                    'product_name' => $product->get_name(),
                    'ebay_item_id' => $listing['ebay_item_id'],
                    'ebay_qty'     => (int)$listing['ebay_quantity'],
                    'message'      => sprintf(
                        /* translators: %d: quantity still offered on eBay */
                        __('Out of stock in the shop, %d still offered on eBay.', 'lafactory-lister-for-ebay'),
                        (int)$listing['ebay_quantity']
                    ),
                ];
            }
        }

        return $issues;
    }

    /**
     * Check stock consistency for a given listing status (Active or Ended).
     */
    public static function check_stock(string $status = 'Active'): array
    {
        global $wpdb;
        $listings = $wpdb->get_results($wpdb->prepare(
            "SELECT l.*, l.ebay_quantity_override AS listing_override, t.qty_mode, t.qty_fixed, t.ebay_quantity_override AS tpl_override, t.name AS template_name
             FROM {$wpdb->prefix}lflister_listings l
             LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
             WHERE l.status = %s",
            $status
        ), ARRAY_A);

        $issues = [];
        foreach ($listings as $listing) {
            $product = wc_get_product((int)$listing['product_id']);
            if (!$product) continue;

            // Same as check_price_stock: a product without stock management
            // has no quantity to compare.
            $wc_stock = LFLISTER_Export::effective_stock($product);
            if ($wc_stock === null) continue;
            $ebay_qty = (int)$listing['ebay_quantity'];

            $expected = self::expected_ebay_qty($listing, (int)$wc_stock);
            if ($expected !== $ebay_qty) {
                $issues[] = [
                    'product_id'    => $listing['product_id'],
                    'product_name'  => $product->get_name(),
                    'product_code'  => $product->get_sku(),
                    'ebay_item_id'  => $listing['ebay_item_id'],
                    'template_name' => $listing['template_name'] ?? '',
                    'ebay_quantity' => $ebay_qty,
                    'wc_stock'      => $wc_stock,
                    'message'       => sprintf(
                        /* translators: 1: quantity the sync would push, 2: shop stock, 3: quantity on eBay */
                        __('Stock: %1$d expected on eBay (shop stock %2$d), eBay shows %3$d.', 'lafactory-lister-for-ebay'),
                        $expected, (int)$wc_stock, $ebay_qty
                    ),
                ];
            }
        }

        return $issues;
    }

    /**
     * Find ended listings where WC product still has stock > 0.
     */
    public static function check_sold_in_stock(): array
    {
        global $wpdb;
        $listings = $wpdb->get_results(
            "SELECT l.*, t.name AS template_name
             FROM {$wpdb->prefix}lflister_listings l
             LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
             WHERE l.status = 'Ended'",
            ARRAY_A
        );

        $issues = [];
        foreach ($listings as $listing) {
            $product = wc_get_product((int)$listing['product_id']);
            if (!$product) continue;

            // "Sold but still in stock" includes products without stock
            // management that remain available, the most common case for
            // services or made-to-order goods.
            $wc_stock_raw = LFLISTER_Export::effective_stock($product);
            $wc_stock     = ($wc_stock_raw === null) ? ($product->is_in_stock() ? 1 : 0) : $wc_stock_raw;
            if ($wc_stock > 0) {
                $issues[] = [
                    'product_id'    => $listing['product_id'],
                    'product_name'  => $product->get_name(),
                    'product_code'  => $product->get_sku(),
                    'ebay_item_id'  => $listing['ebay_item_id'],
                    'template_name' => $listing['template_name'] ?? '',
                    'ebay_quantity' => (int)$listing['ebay_quantity'],
                    'wc_stock'      => $wc_stock,
                    'message'       => $wc_stock_raw === null
                        ? __('Ended on eBay, still available in the shop.', 'lafactory-lister-for-ebay')
                        : sprintf(
                            /* translators: %d: shop stock */
                            __('Ended on eBay, %d in stock in the shop.', 'lafactory-lister-for-ebay'),
                            (int)$wc_stock
                        ),
                ];
            }
        }

        return $issues;
    }

    /**
     * Find active listings with small or missing product images (< 500px).
     */
    public static function check_small_images(): array
    {
        global $wpdb;
        $listings = $wpdb->get_results(
            "SELECT l.*, t.name AS template_name
             FROM {$wpdb->prefix}lflister_listings l
             LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
             WHERE l.status = 'Active'",
            ARRAY_A
        );

        $issues = [];
        foreach ($listings as $listing) {
            $product = wc_get_product((int)$listing['product_id']);
            if (!$product) continue;

            $image_id = $product->get_image_id();
            if (!$image_id) {
                $issues[] = [
                    'product_id'    => $listing['product_id'],
                    'product_name'  => $product->get_name(),
                    'product_code'  => $product->get_sku(),
                    'ebay_item_id'  => $listing['ebay_item_id'],
                    'template_name' => $listing['template_name'] ?? '',
                    'width'         => 0,
                    'height'        => 0,
                    'issue'         => 'no_image',
                    'message'       => __('No product image.', 'lafactory-lister-for-ebay'),
                ];
                continue;
            }

            $meta = wp_get_attachment_metadata($image_id);
            $w = (int)($meta['width'] ?? 0);
            $h = (int)($meta['height'] ?? 0);
            if (max($w, $h) < 500) {
                $issues[] = [
                    'product_id'    => $listing['product_id'],
                    'product_name'  => $product->get_name(),
                    'product_code'  => $product->get_sku(),
                    'ebay_item_id'  => $listing['ebay_item_id'],
                    'template_name' => $listing['template_name'] ?? '',
                    'width'         => $w,
                    'height'        => $h,
                    'issue'         => 'small_image',
                    'message'       => sprintf(
                        /* translators: 1: width in pixels, 2: height in pixels */
                        __('Main image %1$d x %2$d px: eBay asks for at least 500 px on the longest side.', 'lafactory-lister-for-ebay'),
                        $w, $h
                    ),
                ];
            }
        }

        return $issues;
    }

    /**
     * Lock all active listings (prevent auto-sync).
     */
    public static function lock_all(): int
    {
        global $wpdb;
        return (int)$wpdb->query(
            "UPDATE {$wpdb->prefix}lflister_listings SET locked = 1 WHERE status = 'Active'"
        );
    }

    /**
     * Unlock all listings.
     */
    public static function unlock_all(): int
    {
        global $wpdb;
        return (int)$wpdb->query(
            "UPDATE {$wpdb->prefix}lflister_listings SET locked = 0"
        );
    }



    /**
     * Purge every lflister_* transient and the category aspects cache.
     */
    public static function clear_cache(): array
    {
        global $wpdb;
        $count = (int)$wpdb->query(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_lflister\_%'
             OR option_name LIKE '\_transient\_timeout\_lflister\_%'
             OR option_name LIKE '\_site\_transient\_lflister\_%'
             OR option_name LIKE '\_site\_transient\_timeout\_lflister\_%'"
        );
        $aspects = (int)$wpdb->query("DELETE FROM {$wpdb->prefix}lflister_category_aspects");
        return [
            'ok'                 => true,
            'transients_deleted' => $count,
            'aspects_purged'     => $aspects,
        ];
    }

    /**
     * Delete sync and API log rows older than N days.
     */
    public static function clean_logs(int $days = 30): array
    {
        global $wpdb;
        $cutoff = time() - max(1, $days) * 86400;

        $sync = (int)$wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}lflister_sync_log WHERE finished > 0 AND finished < %d",
            $cutoff
        ));

        // `lflister_api_log` gains a row on every eBay call and is usually the
        // largest log, so Clean Logs purges it too.
        $api = self::purge_api_log($days);
        self::flush_diag_cache();
        return [
            'ok'        => true,
            'sync_rows' => $sync,
            'api_rows'  => (int)($api['deleted'] ?? 0),
            'days'      => $days,
        ];
    }

    /**
     * Drop every lflister_* table. Destructive: the UI asks for a double
     * confirmation, and $confirm must be the string 'DROP LFLISTER'.
     */
    public static function drop_addon_tables(string $confirm): array
    {
        if ($confirm !== 'DROP LFLISTER') {
            return ['ok' => false, 'error' => 'confirmation token mismatch'];
        }
        global $wpdb;
        $prefix = $wpdb->prefix . 'lflister_';
        $tables = $wpdb->get_col($wpdb->prepare("SHOW TABLES LIKE %s", $prefix . '%'));
        $dropped = [];
        foreach ($tables as $t) {
            if ($wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $t)) !== false) $dropped[] = $t;
        }
        // Purge plugin options too.
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'lflister\_%'");
        // The memoized diagnostics snapshot is a transient outside the lflister_
        // tables: flush it so the Database card does not report dropped tables.
        self::flush_diag_cache();
        return ['ok' => true, 'dropped' => $dropped, 'count' => count($dropped)];
    }


    /**
     * OPTIMIZE TABLE on the heavy log/cache tables. Reclaims
     * fragmented space after long-running cron history.
     */
    public static function optimize_log_tables(): array
    {
        global $wpdb;
        $targets = [
            'sync_log', 'orders', 'messages', 'api_log', 'stocks_log', 'transactions',
        ];
        $out = [];
        foreach ($targets as $key) {
            $t = LFLISTER_DB::table($key);
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $t)) === $t) {
                $r = $wpdb->get_row($wpdb->prepare('OPTIMIZE TABLE %i', $t), ARRAY_A);
                $out[$t] = $r['Msg_text'] ?? 'ok';
            }
        }
        return ['ok' => true, 'tables' => $out];
    }

    /**
     * Purge `lflister_listings` rows with status=Ended older than
     * $days. Keeps Active/Pending/Error rows intact. $dry_run counts what a
     * purge would remove before running it.
     *
     * The report separates three populations, so that "0 deleted" is not
     * ambiguous between "nothing to purge" and "nothing datable":
     * `deleted`        : rows deleted (or candidates in dry-run)
     * `ended_total`    : all Ended rows
     * `ended_undated`  : Ended rows without an end date, which the purge
     *                    cannot reach until the date is filled in.
     */
    public static function clean_listing_archive(int $days = 90, bool $dry_run = false): array
    {
        global $wpdb;
        $cutoff = time() - max(1, $days) * 86400;

        $ended_total   = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings WHERE status = 'Ended'");
        $ended_undated = (int)$wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings WHERE status = 'Ended' AND (listing_end IS NULL OR listing_end = 0)"
        );
        $eligible = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings WHERE status = 'Ended' AND (listing_end > 0 AND listing_end < %d)",
            $cutoff
        ));

        $deleted = $eligible;
        if (!$dry_run) {
            $deleted = (int)$wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->prefix}lflister_listings WHERE status = 'Ended' AND (listing_end > 0 AND listing_end < %d)",
                $cutoff
            ));
        }

        lflister_log(sprintf(
            '[LaFactory Lister WC][clean_listing_archive] days=%d dry_run=%s : %d row(s) %s, %d ended total, %d ended without an end date (out of reach)',
            $days, $dry_run ? 'yes' : 'no', $deleted,
            $dry_run ? 'would be deleted' : 'deleted', $ended_total, $ended_undated
        ));

        return [
            'ok'            => true,
            'deleted'       => $deleted,
            'dry_run'       => $dry_run,
            'days'          => $days,
            'cutoff'        => $cutoff,
            'ended_total'   => $ended_total,
            'ended_undated' => $ended_undated,
        ];
    }

    /**
     * Run PHP/server environment checks. One row per
     * requirement, status = pass/warn/fail.
     */
    public static function php_environment_checks(): array
    {
        $checks = [];

        $php = PHP_VERSION;
        $checks[] = [
            'name'    => 'PHP version',
            'value'   => $php,
            'status'  => version_compare($php, '7.4', '>=') ? 'pass' : 'fail',
            'detail'  => 'Requires PHP 7.4+',
        ];

        $checks[] = [
            'name'    => 'cURL extension',
            'value'   => extension_loaded('curl') ? 'available' : 'missing',
            'status'  => extension_loaded('curl') ? 'pass' : 'fail',
            'detail'  => 'Used for every eBay API call',
        ];

        $checks[] = [
            'name'    => 'OpenSSL',
            'value'   => extension_loaded('openssl') ? 'available' : 'missing',
            'status'  => extension_loaded('openssl') ? 'pass' : 'fail',
            'detail'  => 'Required for HTTPS to api.ebay.com',
        ];

        $checks[] = [
            'name'    => 'allow_url_fopen',
            'value'   => ini_get('allow_url_fopen') ? 'on' : 'off',
            'status'  => 'pass',
            'detail'  => 'Not required, cURL is preferred',
        ];

        $mem = ini_get('memory_limit');
        $mem_bytes = wp_convert_hr_to_bytes((string)$mem);
        $checks[] = [
            'name'    => 'memory_limit',
            'value'   => $mem,
            'status'  => $mem_bytes >= 134217728 ? 'pass' : 'warn',
            'detail'  => 'Recommended 128M+ for batch imports',
        ];

        $max_exec = (int)ini_get('max_execution_time');
        $checks[] = [
            'name'    => 'max_execution_time',
            'value'   => $max_exec ?: 'unlimited',
            'status'  => ($max_exec === 0 || $max_exec >= 60) ? 'pass' : 'warn',
            'detail'  => 'Imports may need >30s',
        ];

        $checks[] = [
            'name'    => 'simplexml',
            'value'   => extension_loaded('SimpleXML') ? 'available' : 'missing',
            'status'  => extension_loaded('SimpleXML') ? 'pass' : 'fail',
            'detail'  => 'Required to parse eBay XML responses',
        ];

        $upload_max = ini_get('upload_max_filesize');
        $checks[] = [
            'name'    => 'upload_max_filesize',
            'value'   => $upload_max,
            'status'  => 'pass',
            'detail'  => 'CSV imports stay well under default',
        ];

        $checks[] = [
            'name'    => 'WP cron',
            'value'   => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON ? 'disabled (server cron required)' : 'enabled',
            'status'  => 'pass',
            'detail'  => 'Auto-sync uses wp-cron',
        ];

        return $checks;
    }

    /**
     * List listings pending an asynchronous revision: Active listings that
     * have never been synced. The UI shows them, and a "Process now" button
     * calls `LFLISTER_Hooks::on_product_save` for each, which forces a ReviseItem
     * cycle.
     */
    public static function revision_queue_list(int $limit = 50): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, ebay_item_id, product_id, template_id, title, last_sync, revision_hash
               FROM {$wpdb->prefix}lflister_listings
              WHERE status = 'Active' AND (last_sync = 0 OR last_sync IS NULL)
              ORDER BY id DESC LIMIT %d",
            $limit
        ), ARRAY_A);
        return $rows ?: [];
    }

    /**
     * Process up to N items from the revision queue. Returns the
     * count of dispatched revises.
     */
    public static function revision_queue_process(int $limit = 25): array
    {
        $items = self::revision_queue_list($limit);
        $report = [
            'ok' => true,
            'partial' => false,
            'code' => '',
            'requested' => count($items),
            'products_attempted' => 0,
            'processed' => 0,
            'failed' => 0,
            'errors' => [],
            'results' => [],
        ];
        $seen_products = [];
        foreach ($items as $item) {
            $product_id = (int)($item['product_id'] ?? 0);
            if ($product_id <= 0 || isset($seen_products[$product_id])) continue;
            $seen_products[$product_id] = true;
            $report['products_attempted']++;
            try {
                if (!class_exists('LFLISTER_Hooks') || !method_exists('LFLISTER_Hooks', 'on_product_save')) {
                    throw new \RuntimeException(esc_html__('The product revision hook is unavailable.', 'lafactory-lister-for-ebay'));
                }
                $result = LFLISTER_Hooks::on_product_save($product_id, 'manual'); // An operator asked for this push.
            } catch (\Throwable $e) {
                $result = [
                    'ok' => false,
                    'code' => 'remote_error',
                    'product_id' => $product_id,
                    'confirmed' => 0,
                    'failed' => 1,
                    'errors' => [$e->getMessage()],
                ];
            }
            $report['results'][] = $result;
            $report['processed'] += (int)($result['confirmed'] ?? 0);
            $report['failed'] += (int)($result['failed'] ?? (empty($result['ok']) ? 1 : 0));
            foreach ((array)($result['errors'] ?? []) as $message) {
                $message = trim((string)$message);
                if ($message !== '') $report['errors'][] = $message;
            }
        }
        $report['errors'] = array_values(array_unique($report['errors']));
        $report['ok'] = $report['failed'] === 0;
        $report['partial'] = $report['processed'] > 0 && !$report['ok'];
        if (!$report['ok']) {
            $codes = array_values(array_filter(array_map(
                static function (array $result): string { return empty($result['ok']) ? (string)($result['code'] ?? 'remote_error') : ''; },
                $report['results']
            )));
            $report['code'] = !empty($codes) && empty(array_diff($codes, ['mutation_busy'])) ? 'mutation_busy' : 'remote_error';
        }
        return $report;
    }
    /**
     * Refresh the eBay shipping services and categories of the given
     * marketplace.
     */
    public static function sync_reference_data(int $site_id = 0): array
    {
        // Both sync methods catch their own exceptions and return 0, so the
        // failure reason is read from their by-reference error argument, and
        // `ok` is false when either sync was refused.
        $out = [];
        $failures = [];

        if (class_exists('LFLISTER_Shipping') && method_exists('LFLISTER_Shipping', 'sync')) {
            $ship_error = null;
            $out['shipping_services'] = (int)LFLISTER_Shipping::sync($site_id, 0, $ship_error);
            if ($ship_error !== null) {
                $out['shipping_services_error'] = $ship_error;
                $failures[] = 'shipping_services';
            }
        }
        if (class_exists('LFLISTER_Categories') && method_exists('LFLISTER_Categories', 'sync')) {
            $cat_error = null;
            $out['categories'] = (int)LFLISTER_Categories::sync($site_id, $cat_error);
            if ($cat_error !== null) {
                $out['categories_error'] = $cat_error;
                $failures[] = 'categories';
            }
        }

        $out['ok']       = empty($failures);
        $out['failed']   = $failures;
        $out['site_id']  = $site_id;
        return $out;
    }


    /**
     * Detect Item Specifics conflicts across templates:
     * same eBay aspect mapped to different WC attributes in 2 templates
     *    for the same eBay category.
     * aspect marked Disabled (mode = "FreeText" with required=false in
     *    the category aspects cache) but forced in a template.
     *
     * Heavy-ish read-only scan. Returns an array of {template_id, aspect,
     *   issue, suggestion}.
     */
    public static function item_specifics_conflicts(): array
    {
        global $wpdb;
        $issues = [];

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT template_id, name, category, site_id, item_specifics FROM {$wpdb->prefix}lflister_templates WHERE deleted_at IS NULL AND status = %s",
            'A'
        ), ARRAY_A);
        if (!is_array($rows)) return $issues;

        // index : (category, aspect) -> [{template_id, value}]
        $idx = [];
        foreach ($rows as $r) {
            $cat = (int)$r['category'];
            if ($cat <= 0) continue;
            $specs = !empty($r['item_specifics']) ? json_decode($r['item_specifics'], true) : [];
            if (!is_array($specs)) continue;
            foreach ($specs as $entry) {
                $aspect = (string)($entry['name'] ?? '');
                $value  = (string)($entry['value'] ?? '');
                if ($aspect === '') continue;
                $idx[$cat][$aspect][] = [
                    'template_id' => (int)$r['template_id'],
                    'name'        => (string)$r['name'],
                    'value'       => $value,
                    'site_id'     => (int)$r['site_id'],
                ];
            }
        }

        // detect divergence : 2+ templates set different values for the same aspect.
        foreach ($idx as $cat => $aspects) {
            foreach ($aspects as $aspect => $rows_for_aspect) {
                $unique_values = array_unique(array_filter(array_column($rows_for_aspect, 'value')));
                if (count($unique_values) > 1) {
                    foreach ($rows_for_aspect as $row) {
                        $issues[] = [
                            'template_id' => $row['template_id'],
                            'template'    => $row['name'],
                            'category'    => $cat,
                            'aspect'      => $aspect,
                            'value'       => $row['value'],
                            'issue'       => 'divergent_value',
                            'suggestion'  => 'Multiple templates set different values for "' . $aspect . '" in category ' . $cat,
                        ];
                    }
                }
            }
        }

        // Detect aspects eBay does not list for the category. The cache holds
        // the category's known aspects, `required` being 'Y' or 'N': an
        // optional aspect is supported all the same. An aspect is flagged
        // only when the category HAS cached aspects and this name is not
        // among them; a category never cached says nothing.
        $cache = $wpdb->get_results(
            "SELECT category_id, site_id, aspect_name FROM {$wpdb->prefix}lflister_category_aspects",
            ARRAY_A
        );
        $cache_idx = [];
        foreach ($cache ?: [] as $c) {
            $cache_idx[(int)$c['site_id']][(int)$c['category_id']][strtolower((string)$c['aspect_name'])] = true;
        }
        foreach ($idx as $cat => $aspects) {
            foreach ($aspects as $aspect => $rows_for_aspect) {
                foreach ($rows_for_aspect as $row) {
                    $site_id = (int)$row['site_id'];
                    $category_cached = !empty($cache_idx[$site_id][$cat]);
                    $listed = isset($cache_idx[$site_id][$cat][strtolower($aspect)]);
                    if ($category_cached && !$listed && (string)$row['value'] !== '') {
                        $issues[] = [
                            'template_id' => $row['template_id'],
                            'template'    => $row['name'],
                            'category'    => $cat,
                            'aspect'      => $aspect,
                            'value'       => $row['value'],
                            'issue'       => 'aspect_not_supported',
                            'suggestion'  => 'eBay lists no aspect "' . $aspect . '" for this category: check its spelling against the category aspects (a custom specific is allowed, a misspelled required one is not).',
                        ];
                    }
                }
            }
        }

        return $issues;
    }

    /**
     * Export the WC->eBay category map as CSV.
     */
    // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.WP.AlternativeFunctions.file_system_operations_fclose,WordPress.WP.AlternativeFunctions.file_system_operations_fwrite,WordPress.WP.AlternativeFunctions.file_system_operations_fread,WordPress.WP.AlternativeFunctions.file_get_contents_fread -- php://temp and php://memory are in-memory streams, not files; WP_Filesystem has no equivalent and never touches a disk here.
    public static function export_category_map_csv(): string
    {
        global $wpdb;
        $rows = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}lflister_category_map ORDER BY site_id, wc_category_id", ARRAY_A);
        $fh = fopen('php://temp', 'w+');
        fputcsv($fh, ['site_id', 'wc_category_id', 'ebay_category_id', 'ebay_category_name'], ',', '"', '\\');
        foreach ($rows ?: [] as $r) {
            fputcsv($fh, [$r['site_id'], $r['wc_category_id'], $r['ebay_category_id'], $r['ebay_category_name']], ',', '"', '\\');
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);
        return $csv;
    }
    // phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.WP.AlternativeFunctions.file_system_operations_fclose,WordPress.WP.AlternativeFunctions.file_system_operations_fwrite,WordPress.WP.AlternativeFunctions.file_system_operations_fread,WordPress.WP.AlternativeFunctions.file_get_contents_fread

    /**
     * Import a CSV blob into lflister_category_map (REPLACE INTO).
     */
    // phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.WP.AlternativeFunctions.file_system_operations_fclose,WordPress.WP.AlternativeFunctions.file_system_operations_fwrite,WordPress.WP.AlternativeFunctions.file_system_operations_fread,WordPress.WP.AlternativeFunctions.file_get_contents_fread -- php://temp and php://memory are in-memory streams, not files; WP_Filesystem has no equivalent and never touches a disk here.
    public static function import_category_map_csv(string $csv): array
    {
        global $wpdb;
        $fh = fopen('php://memory', 'w+');
        fwrite($fh, $csv);
        rewind($fh);
        $header = fgetcsv($fh, 0, ',', '"', '\\');
        if (!$header || !in_array('wc_category_id', $header, true)) {
            fclose($fh);
            return ['ok' => false, 'error' => __('Invalid header. Expected: site_id,wc_category_id,ebay_category_id,ebay_category_name', 'lafactory-lister-for-ebay')];
        }
        $tbl = LFLISTER_DB::table('category_map');
        $imported = 0;
        $skipped = 0;
        while (($row = fgetcsv($fh, 0, ',', '"', '\\')) !== false) {
            if ($row === [null]) {
                continue; // A blank line.
            }
            // array_combine() throws on PHP 8 when the counts differ.
            if (count($row) !== count($header)) {
                $skipped++;
                continue;
            }
            $data = array_combine($header, $row);
            if (empty($data['wc_category_id']) || empty($data['ebay_category_id'])) continue;
            $saved = $wpdb->replace($tbl, [
                'site_id'           => (int)($data['site_id'] ?? 0),
                'wc_category_id'    => (int)$data['wc_category_id'],
                'ebay_category_id'  => (int)$data['ebay_category_id'],
                'ebay_category_name'=> sanitize_text_field((string)($data['ebay_category_name'] ?? '')),
            ]);
            if ($saved === false) {
                $skipped++;
                continue;
            }
            $imported++;
        }
        fclose($fh);
        return ['ok' => true, 'imported' => $imported, 'skipped' => $skipped];
    }
    // phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.WP.AlternativeFunctions.file_system_operations_fclose,WordPress.WP.AlternativeFunctions.file_system_operations_fwrite,WordPress.WP.AlternativeFunctions.file_system_operations_fread,WordPress.WP.AlternativeFunctions.file_get_contents_fread

    /**
     * Run the lflister_* scheduled jobs immediately.
     */
    public static function run_cron_now(): array
    {
        $out = [
            'ok'       => true,
            'partial'  => false,
            'fired'    => [],
            'errors'   => [],
            'warnings' => [],
            'succeeded'=> [],
            'sync'     => null,
            'traffic'  => null,
            'tokens_refreshed' => 0,
        ];

        try {
            if (!class_exists('LFLISTER_Sync')) {
                throw new RuntimeException(esc_html('LFLISTER_Sync is not loaded'));
            }
            $out['sync'] = LFLISTER_Sync::cron_sync('manual_tool');
            $out['fired'][] = 'lflister_cron_sync';
            $status = (string)($out['sync']['status'] ?? '');
            if ($status === LFLISTER_Sync::STATUS_OK) {
                $out['succeeded'][] = 'lflister_cron_sync';
            } elseif ($status === LFLISTER_Sync::STATUS_SKIPPED) {
                $details = array_values(array_filter(array_map('strval', (array)($out['sync']['details'] ?? []))));
                $out['warnings'] = array_merge($out['warnings'], $details ?: ['Main synchronization skipped']);
            } elseif ($status === LFLISTER_Sync::STATUS_WARNING) {
                $warnings = array_values(array_filter(array_map('strval', (array)($out['sync']['warnings'] ?? []))));
                $out['warnings'] = array_merge($out['warnings'], $warnings ?: ['Main synchronization completed with warnings']);
            } else {
                $errors = array_values(array_filter(array_map('strval', (array)($out['sync']['errors'] ?? []))));
                $out['errors'] = array_merge($out['errors'], $errors ?: ['Main synchronization failed']);
            }
        } catch (Throwable $e) {
            $out['errors'][] = 'Main synchronization: ' . $e->getMessage();
        }


        try {
            if (class_exists('LFLISTER_OAuth') && method_exists('LFLISTER_OAuth', 'refresh_all_due_tokens')) {
                $out['tokens_refreshed'] = (int)LFLISTER_OAuth::refresh_all_due_tokens();
                $out['fired'][] = 'lflister_token_refresh_cron';
                $out['succeeded'][] = 'lflister_token_refresh_cron';
            }
        } catch (Throwable $e) {
            $out['errors'][] = 'Token refresh: ' . $e->getMessage();
        }

        $out['warnings'] = array_values(array_unique($out['warnings']));
        $out['errors'] = array_values(array_unique($out['errors']));
        $out['ok'] = empty($out['errors']) && empty($out['warnings']);
        $out['partial'] = !$out['ok'] && !empty($out['succeeded']);
        return $out;
    }

    // ═══════════════════════════════════════════════════════════════════
    // CONNECTION HEALTH: ONE SOURCE
    //
    // The System Status strip, the Test Connection button and the API tab
    // history all read the same probe and the same log, so they cannot give
    // three different verdicts on the same event.
    //
    // The probe calls REST GET /sell/account/v1/privilege: one call, no retry,
    // 12 s total. A health probe must not rely on a call that nothing else
    // uses, since eBay can retire such a call (the Trading
    // GeteBayOfficialTime call answers HTTP 410 Gone with an empty body).
    // The HTTP status is read and reported, not only the response body.
    // ═══════════════════════════════════════════════════════════════════

    /** The only place the connection test history lives. One writer. */
    const CONN_LOG_OPTION = 'lflister_connection_test_log';

    /** Number of entries kept in that history. */
    const CONN_LOG_KEEP = 20;

    /**
     * eBay connectivity probe.
     *
     * Always returns an array: no exception leaves this method, it is a
     * diagnostic, not an operation.
     *
     * @param  int $account_id 0 = default account.
     * @return array{ok:bool,state:string,account_id:int,seller_id:string,label:string,
     *               sandbox:bool,site_id:int,site:string,latency_ms:int,http_code:int,
     *               error:string,probe:string,time:string}
     */
    public static function probe_connection(int $account_id = 0, string $mode = 'rest'): array
    {
        $started = microtime(true);
        $out = [
            'ok'         => false,
            'state'      => 'error',
            'account_id' => 0,
            'seller_id'  => '',
            'label'      => '',
            'sandbox'    => LFLISTER_Plugin::is_sandbox(),
            'site_id'    => (int) \get_option('lflister_site_id', 0),
            'site'       => '',
            'latency_ms' => 0,
            'http_code'  => 0,
            'error'      => '',
            'probe'      => 'rest:sell/account/v1/privilege',
            'time'       => '',
        ];
        $done = static function (array $o, float $t0): array {
            $o['latency_ms'] = (int) round((microtime(true) - $t0) * 1000);
            // A probe consumes quota like any call, so it must appear in the
            // log the quota monitor counts. Only the REST probe is logged here;
            // Trading probes go through ApiClient::request(), which writes its
            // own row. 'ok', 'http' and 'unreachable' are the only states set
            // AFTER sending; the others ('no_account', 'token') sent nothing.
            $rest = ($o['probe'] === 'rest:sell/account/v1/privilege')
                 && in_array($o['state'], ['ok', 'http', 'unreachable'], true);
            if ($rest && class_exists('LFLISTER_DB') && method_exists('LFLISTER_DB', 'log_api_call')) {
                \LFLISTER_DB::log_api_call(
                    'getPrivileges',
                    $o['ok'] ? 'ok' : 'error',
                    $o['latency_ms'],
                    $o['error'],
                    'connection-probe'
                );
            }
            return $o;
        };

        $account = $account_id > 0
            ? \LFLISTER_OAuth::get_account($account_id)
            : \LFLISTER_OAuth::get_default_account();

        // No OAuth account: a setup with a static token in the settings.
        // It keeps the Trading probe, as a single call.
        if (!$account) {
            $token = (string) \get_option($out['sandbox'] ? 'lflister_sandbox_token' : 'lflister_token', '');
            if ($token === '') {
                // A missing account is a state, not an error.
                $out['state'] = 'no_account';
                return $done($out, $started);
            }
            $out['probe'] = 'trading:GeteBayOfficialTime';
            try {
                $client = \LFLister\Api\ApiClient::fromSettings(null, 12);
                $result = $client->request('GeteBayOfficialTime', []);
                $out['ok']    = true;
                $out['state'] = 'ok';
                $out['time']  = (string) ($result['Timestamp'] ?? '');
            } catch (\Throwable $e) {
                $out['error'] = $e->getMessage();
            }
            return $done($out, $started);
        }

        $out['account_id'] = (int) ($account['account_id'] ?? 0);
        $out['seller_id']  = (string) ($account['seller_id'] ?? '');
        $out['label']      = (string) ($account['label'] ?? '');

        // fromAccount() handles token renewal AND the account environment
        // (listing_mode P/S). Real calls take this path, so the probe tests
        // this path and no other.
        try {
            $client = \LFLister\Api\ApiClient::fromAccount($out['account_id'], null, null, 12);
        } catch (\Throwable $e) {
            $out['state'] = 'token';
            $out['error'] = $e->getMessage();
            return $done($out, $started);
        }
        $out['sandbox'] = $client->isSandbox();
        $out['site_id'] = $client->getSiteId() ?: $out['site_id'];
        $out['site']    = class_exists('LFLISTER_Categories')
            ? (string) (\LFLISTER_Categories::get_site_name($out['site_id']) ?: ('site ' . $out['site_id']))
            : ('site ' . $out['site_id']);

        // Comparison probe ($mode = 'trading'): same account, token and
        // environment, but the Trading call. It shows whether a failure comes
        // from that call rather than from the connection.
        if ($mode === 'trading') {
            $out['probe'] = 'trading:GeteBayOfficialTime';
            try {
                $result = $client->request('GeteBayOfficialTime', []);
                $out['ok']    = true;
                $out['state'] = 'ok';
                $out['time']  = (string) ($result['Timestamp'] ?? '');
            } catch (\Throwable $e) {
                $out['state']     = 'http';
                $out['error']     = $e->getMessage();
                $out['http_code'] = $client->last_http_code;
            }
            return $done($out, $started);
        }

        $token = $client->getToken();
        if ($token === '') {
            $out['state'] = 'token';
            $out['error'] = __('No usable eBay token for this account. Reconnect it.', 'lafactory-lister-for-ebay');
            return $done($out, $started);
        }

        $base = $out['sandbox'] ? 'https://api.sandbox.ebay.com' : 'https://api.ebay.com';
        // eBay's official time is the Date header of the response.
        // The WordPress HTTP API rather than a raw cURL handle: a shop behind a
        // proxy, or one that pins its own transport, configures that once for
        // WordPress, and a handle opened here would ignore all of it. Reading
        // the header from the result works whatever the transport.
        $response = wp_remote_get($base . '/sell/account/v1/privilege', [
            'timeout'     => 12,
            'sslverify'   => true,
            'redirection' => 0,
            'headers'     => [
                'Authorization' => 'Bearer ' . $token,
                'Accept'        => 'application/json',
            ],
        ]);

        if (is_wp_error($response)) {
            $body  = '';
            $errno = 1;
            $cerr  = $response->get_error_message();
            $out['http_code'] = 0;
            $out['time'] = '';
        } else {
            $body  = (string) wp_remote_retrieve_body($response);
            $errno = 0;
            $cerr  = '';
            $out['http_code'] = (int) wp_remote_retrieve_response_code($response);
            $out['time'] = (string) wp_remote_retrieve_header($response, 'date');
        }

        if ($out['http_code'] === 200) {
            $out['ok']    = true;
            $out['state'] = 'ok';
            return $done($out, $started);
        }

        // One reason per case, so an empty response is never reported as
        // invalid XML.
        if ($errno !== 0 || $out['http_code'] === 0) {
            $out['state'] = 'unreachable';
            $out['error'] = sprintf(
                /* translators: %1$s = eBay host, %2$s = network error detail. */
                __('No response from %1$s (%2$s).', 'lafactory-lister-for-ebay'), (string) wp_parse_url($base, PHP_URL_HOST),
                $cerr !== '' ? $cerr : __('connection closed with no body', 'lafactory-lister-for-ebay'));
        } elseif ($out['http_code'] === 401 || $out['http_code'] === 403) {
            $out['state'] = 'token';
            $out['error'] = sprintf(
                /* translators: %d = HTTP status code returned by eBay. */
                __('eBay refused the token (HTTP %d). Reconnect the account.', 'lafactory-lister-for-ebay'), (int)$out['http_code']);
        } else {
            // Report eBay's errorId and longMessage: on a connection probe the
            // exact reason matters most. The message is plain text, escaped by
            // whatever displays it.
            $msg = LFLISTER_DB::api_errors_to_text((string) $body);
            $out['state'] = 'http';
            $out['error'] = $msg !== ''
                ? sprintf(
                    /* translators: %1$d = HTTP status code, %2$s = message returned by eBay. */
                    __('eBay answered HTTP %1$d: %2$s', 'lafactory-lister-for-ebay'), (int)$out['http_code'],
                    $msg)
                : sprintf(
                    /* translators: %1$d = HTTP status code, %2$s = first bytes of the body. */
                    __('eBay answered HTTP %1$d with no usable body: %2$s', 'lafactory-lister-for-ebay'), (int)$out['http_code'],
                    $body === '' ? __('(empty)', 'lafactory-lister-for-ebay') : mb_substr(trim($body), 0, 200, 'UTF-8'));
        }

        return $done($out, $started);
    }

    /**
     * The result of a probe as one readable, translated line.
     */
    public static function probe_detail(array $probe): string
    {
        $bits = [];
        $user = ($probe['seller_id'] ?? '') ?: ($probe['label'] ?? '');
        if ($user !== '') {
            /* translators: %s: eBay seller ID */
            $bits[] = sprintf(__('Seller: %s', 'lafactory-lister-for-ebay'), $user);
        }
        if (($probe['site'] ?? '') !== '') {
            /* translators: %s: eBay marketplace, for example EBAY_US */
            $bits[] = sprintf(__('Site: %s', 'lafactory-lister-for-ebay'), $probe['site']);
        }
        $bits[] = !empty($probe['sandbox'])
            ? __('Environment: Sandbox', 'lafactory-lister-for-ebay')
            : __('Environment: Production', 'lafactory-lister-for-ebay');
        /* translators: %d: round trip of the probe in milliseconds */
        $bits[] = sprintf(__('Latency: %d ms', 'lafactory-lister-for-ebay'), (int) ($probe['latency_ms'] ?? 0));

        return implode(' - ', $bits);
    }

    /**
     * Test API connection.
     *
     * The result is recorded HERE, not by the caller, so the history stores
     * the real verdict from $result['ok'].
     *
     * @param int  $account_id 0 = default account.
     * @param bool $record     false to probe without touching the history.
     */
    public static function test_connection(int $account_id = 0, bool $record = true): array
    {
        $probe  = self::probe_connection($account_id);
        $detail = self::probe_detail($probe);

        $result = [
            'ok'         => (bool) $probe['ok'],
            'mode'       => $probe['sandbox'] ? 'Sandbox' : 'Production',
            'state'      => $probe['state'],
            'probe'      => $probe['probe'],
            'http_code'  => $probe['http_code'],
            'latency_ms' => $probe['latency_ms'],
            'account_id' => $probe['account_id'],
            'seller_id'  => $probe['seller_id'],
            'site'       => $probe['site'],
            'time'       => $probe['time'],
            'detail'     => $detail,
            'cached'     => false,
        ];

        if ($probe['state'] === 'no_account') {
            // No 'error' key: a missing account is a state, not a failure.
            // The message is shown to the merchant, so it is translated.
            $result['message'] = __('Connect an eBay account first', 'lafactory-lister-for-ebay');
        } elseif ($probe['ok']) {
            $result['message'] = $detail;
            $result['error']   = '';
        } else {
            $result['message'] = $probe['error'];
            $result['error']   = $probe['error'];
        }

        if ($record) {
            self::record_connection_test($result);
        }

        return $result;
    }

    /**
     * The only writer of the connection test history.
     */
    public static function record_connection_test(array $result): void
    {
        $log = \get_option(self::CONN_LOG_OPTION, []);
        if (!is_array($log)) $log = [];

        $log[] = [
            'ok'         => !empty($result['ok']),
            'message'    => mb_substr((string) ($result['message'] ?? ''), 0, 160),
            'state'      => (string) ($result['state'] ?? ''),
            'mode'       => (string) ($result['mode'] ?? ''),
            'http_code'  => (int) ($result['http_code'] ?? 0),
            'latency_ms' => (int) ($result['latency_ms'] ?? 0),
            'ts'         => time(),
        ];
        if (count($log) > self::CONN_LOG_KEEP) {
            $log = array_slice($log, -self::CONN_LOG_KEEP);
        }
        \update_option(self::CONN_LOG_OPTION, $log, false);
    }

    /**
     * The history, most recent first.
     *
     * @return array<int, array{ok:bool,message:string,state:string,mode:string,
     *                          http_code:int,latency_ms:int,ts:int}>
     */
    public static function connection_history(int $limit = 8): array
    {
        $log = \get_option(self::CONN_LOG_OPTION, []);
        if (!is_array($log)) return [];
        $log = array_values(array_filter($log, 'is_array'));
        if ($limit > 0) $log = array_slice($log, -$limit);
        return array_reverse($log);
    }

    /**
     * The KNOWN connection state, without ever calling eBay.
     *
     * This is the single source read by the System Status strip, the
     * dashboard badge and the settings history. Three screens, one verdict:
     * the last test actually run.
     *
     * @return array{tested:bool,ok:bool,ts:int,age:int,message:string,state:string,
     *               mode:string,http_code:int,latency_ms:int,connected:bool,cached:bool}
     */
    public static function connection_status(): array
    {
        $connected = class_exists('LFLISTER_OAuth') ? \LFLISTER_OAuth::is_connected() : false;
        $history   = self::connection_history(1);
        $last      = $history[0] ?? null;

        if (!$last) {
            return [
                'tested'     => false,
                'ok'         => false,
                'ts'         => 0,
                'age'        => 0,
                'message'    => $connected
                    ? __('Never tested', 'lafactory-lister-for-ebay')
                    : __('Connect an eBay account first', 'lafactory-lister-for-ebay'),
                'state'      => $connected ? 'untested' : 'no_account',
                'mode'       => LFLISTER_Plugin::is_sandbox() ? 'Sandbox' : 'Production',
                'http_code'  => 0,
                'latency_ms' => 0,
                'connected'  => $connected,
                'cached'     => true,
            ];
        }

        $ts = (int) ($last['ts'] ?? 0);
        return [
            'tested'     => true,
            'ok'         => !empty($last['ok']),
            'ts'         => $ts,
            'age'        => $ts > 0 ? max(0, time() - $ts) : 0,
            'message'    => (string) ($last['message'] ?? ''),
            'state'      => (string) ($last['state'] ?? ''),
            'mode'       => (string) ($last['mode'] ?? (LFLISTER_Plugin::is_sandbox() ? 'Sandbox' : 'Production')),
            'http_code'  => (int) ($last['http_code'] ?? 0),
            'latency_ms' => (int) ($last['latency_ms'] ?? 0),
            'connected'  => $connected,
            'cached'     => true,
        ];
    }


    // ═══════════════════════════════════════════════════════════════════
    // CATEGORY CATALOG: CAN STEP 2 OF THE GETTING STARTED GUIDE BE COMPLETED
    //
    // The Help page documents five steps. The second imports the eBay category
    // tree through Tools > Sync categories. Without categories there is no
    // mapping, and without mapping no publishable template, so a sync that
    // reports success with 0 categories must show up as a failure.
    //
    // This check judges the SAME data as the screen, so the two cannot
    // contradict each other.
    // ═══════════════════════════════════════════════════════════════════










    /* =====================================================================
     * Danger Zone: the confirmation ceremony matches the damage level
     * ===================================================================== */

    /**
     * EXACT count of what a destructive action will destroy.
     *
     * Destructive actions state in figures what they will destroy. One
     * COUNT(*) per table, not `information_schema.TABLE_ROWS`: on InnoDB that
     * column is an ESTIMATE from optimizer sampling and can drift by tens of
     * percent. "84 rows will be deleted" must not rest on an estimate.
     *
     * Missing tables return 0 (a site that never migrated, or one whose
     * tables were just dropped).
     */
    public static function danger_zone_counts(): array
    {
        global $wpdb;

        $count = static function (string $key) use ($wpdb): int {
            $table = LFLISTER_DB::table($key);
            $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
            if ($found !== $table) return 0;
            return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $table));
        };

        $tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix . 'lflister\_%'));

        $size_kb = 0.0;
        if ($tables) {
            $size_kb = (float) $wpdb->get_var($wpdb->prepare(
                "SELECT ROUND(SUM(data_length + index_length) / 1024, 1)
                   FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (" . implode(',', array_fill(0, count($tables), '%s')) . ")",
                $tables
            ));
        }

        return [
            'listings'   => $count('listings'),
            'templates'  => $count('templates'),
            'sync_log'   => $count('sync_log'),
            'orders'     => $count('orders'),
            'messages'   => $count('messages'),
            'categories' => $count('categories'),
            'accounts'   => $count('accounts'),
            'tables'     => count($tables),
            'size_kb'    => $size_kb,
        ];
    }

    /**
     * The cards of the Advanced zone, declared once.
     *
     * The same ceremony (typing CONFIRM, "This action cannot be undone") for
     * recompacting tables and for erasing everything teaches only one thing:
     * typing CONFIRM by reflex.
     *
     * The level (`tier`) therefore lives here, with the action, not in the
     * template:
     * `destructive`: irreversible data loss -> red modal, irreversibility
     *     stated, CONFIRM typed, real counts.
     * `routine`    : maintenance -> simple confirmation, no typing, and above
     *     all no claim of irreversibility, which would be false.
     *
     * `ajax` names the REAL handler; danger_zone_audit() checks that each one
     * is registered.
     */
    public static function danger_actions(): array
    {
        $c = self::danger_zone_counts();
        $api = self::api_log_stats();

        $log_rows = $c['sync_log'];
        // Dropping the tables also takes the API call log, usually the largest.
        $all_log_rows = $log_rows + (int) $api['rows'];

        return [
            'drop-tables' => [
                'tier'    => 'destructive',
                'ajax'    => 'lflister_tool_drop_tables',
                'payload' => ['confirm' => 'DROP LFLISTER'],
                'title'   => __('Drop All Plugin Tables?', 'lafactory-lister-for-ebay'),
                'button'  => __('Drop All Tables', 'lafactory-lister-for-ebay'),
                'confirm_label' => __('Drop Tables', 'lafactory-lister-for-ebay'),
                // The handler also deletes every lflister_* option, so the settings
                // and the eBay connections are named; eBay itself is untouched.
                'body'    => __('All listings, templates, orders, messages, sync logs, categories and shipping data are deleted from the database, with the plugin settings and the eBay account connections. Nothing changes on eBay or in WooCommerce: your listings stay online, your products and orders stay in the shop.', 'lafactory-lister-for-ebay'),
                'counts'  => [
                    /* translators: %s: number of listings */
                    sprintf(_n('%s listing', '%s listings', $c['listings'], 'lafactory-lister-for-ebay'), number_format_i18n($c['listings'])),
                    /* translators: %s: number of templates */
                    sprintf(_n('%s template', '%s templates', $c['templates'], 'lafactory-lister-for-ebay'), number_format_i18n($c['templates'])),
                    /* translators: %s: number of orders */
                    sprintf(_n('%s order', '%s orders', $c['orders'], 'lafactory-lister-for-ebay'), number_format_i18n($c['orders'])),
                    /* translators: %s: number of buyer messages */
                    sprintf(_n('%s message', '%s messages', $c['messages'], 'lafactory-lister-for-ebay'), number_format_i18n($c['messages'])),
                    /* translators: %s: number of log rows */
                    sprintf(_n('%s log row', '%s log rows', $all_log_rows, 'lafactory-lister-for-ebay'), number_format_i18n($all_log_rows)),
                    /* translators: %s: number of eBay accounts */
                    sprintf(_n('%s eBay account', '%s eBay accounts', $c['accounts'], 'lafactory-lister-for-ebay'), number_format_i18n($c['accounts'])),
                ],
                'scope'   => sprintf(
                    /* translators: 1: number of database tables, 2: size in KB. */
                    _n('%1$s table (%2$s KB)', '%1$s tables (%2$s KB)', $c['tables'], 'lafactory-lister-for-ebay'),
                    number_format_i18n($c['tables']),
                    number_format_i18n($c['size_kb'], 1)
                ),
            ],
            'clear-logs' => [
                'tier'    => 'destructive',
                'ajax'    => 'lflister_clear_all_logs',
                'payload' => ['confirm' => 'CLEAR LFLISTER LOGS'],
                'title'   => __('Clear All Sync Logs?', 'lafactory-lister-for-ebay'),
                'button'  => __('Clear All Logs', 'lafactory-lister-for-ebay'),
                'confirm_label' => __('Clear Logs', 'lafactory-lister-for-ebay'),
                'body'    => __('Every row of the sync history, errors included, is deleted permanently. The API call log is kept: it has its own purge on the Developer tab.', 'lafactory-lister-for-ebay'),
                'counts'  => [
                    /* translators: %s: number of sync log rows */
                    sprintf(_n('%s sync log row', '%s sync log rows', $c['sync_log'], 'lafactory-lister-for-ebay'), number_format_i18n($c['sync_log'])),
                ],
                'scope'   => sprintf(
                    /* translators: %s = number of rows. */
                    _n('%s row in total', '%s rows in total', $log_rows, 'lafactory-lister-for-ebay'),
                    number_format_i18n($log_rows)
                ),
            ],
            // The purge path for the only table with unbounded growth. It is
            // `destructive` (rows are gone for good) but BOUNDED: the modal
            // states the exact number of rows past retention, not "all
            // history". The count separates what goes from what stays,
            // otherwise the ceremony would suggest a full reset.
            'purge-api-log' => [
                'tier'    => 'destructive',
                'ajax'    => 'lflister_purge_api_log',
                'payload' => ['confirm' => 'PURGE LFLISTER API LOG'],
                'title'   => __('Purge old API log rows?', 'lafactory-lister-for-ebay'),
                'button'  => __('Purge API Log', 'lafactory-lister-for-ebay'),
                'confirm_label' => __('Purge Log', 'lafactory-lister-for-ebay'),
                // The body does NOT state the window: it is chosen on the
                // card, and the count below names it. A text fixed at
                // "30 days" would be wrong as soon as 7 is chosen.
                'body'    => __('One row is written for every eBay API call. The rows counted below are deleted permanently. Newer rows, and rows with no timestamp, are kept.', 'lafactory-lister-for-ebay'),
                'counts'  => [
                    sprintf(
                        /* translators: 1: number of rows, 2: retention in days. */
                        _n('%1$s row older than %2$s days', '%1$s rows older than %2$s days', $api['stale'], 'lafactory-lister-for-ebay'),
                        number_format_i18n($api['stale']),
                        number_format_i18n($api['retention_days'])
                    ),
                    sprintf(
                        /* translators: %s = number of rows kept. */
                        _n('%s row kept', '%s rows kept', max(0, $api['rows'] - $api['stale']), 'lafactory-lister-for-ebay'),
                        number_format_i18n(max(0, $api['rows'] - $api['stale']))
                    ),
                ],
                'scope'   => sprintf(
                    /* translators: 1: table name, 2: size in KB. */
                    __('%1$s (%2$s KB)', 'lafactory-lister-for-ebay'), esc_html($api['table']),
                    number_format_i18n($api['size_kb'], 1)),
            ],
            'optimize-db' => [
                'tier'    => 'routine',
                'ajax'    => 'lflister_optimize_db',
                'payload' => [],
                'title'   => __('Optimize database tables?', 'lafactory-lister-for-ebay'),
                'button'  => __('Optimize Tables', 'lafactory-lister-for-ebay'),
                'confirm_label' => __('Optimize Tables', 'lafactory-lister-for-ebay'),
                // No mention of irreversibility: OPTIMIZE TABLE destroys
                // nothing, and the card already says "Safe".
                'body'    => __('OPTIMIZE TABLE recompacts the plugin tables and reclaims unused space. No data is deleted. Tables are locked for the few seconds the operation takes.', 'lafactory-lister-for-ebay'),
                'counts'  => [],
                'scope'   => sprintf(
                    /* translators: 1: number of database tables, 2: size in KB. */
                    _n('%1$s table (%2$s KB)', '%1$s tables (%2$s KB)', $c['tables'], 'lafactory-lister-for-ebay'),
                    number_format_i18n($c['tables']),
                    number_format_i18n($c['size_kb'], 1)
                ),
            ],
        ];
    }

    /**
     * Erase ALL sync history.
     *
     * `clean_logs($days)` only deletes rows older than N days AND with
     * `finished > 0`: it cannot serve as "erase everything", since it would
     * leave running rows and today's rows behind.
     *
     * The token is checked server-side: the modal ceremony is a courtesy to
     * the user, not an access control. A forged POST that skips the interface
     * must fail here.
     */
    public static function clear_sync_logs(string $confirm): array
    {
        if ($confirm !== 'CLEAR LFLISTER LOGS') {
            return ['ok' => false, 'error' => 'confirmation token mismatch'];
        }

        global $wpdb;

        $before = self::danger_zone_counts();

        $sync = (int) $wpdb->query("DELETE FROM {$wpdb->prefix}lflister_sync_log");

        // The dashboard and log counters read transients: without this purge
        // the screen keeps announcing the deleted rows. flush_diag_cache()
        // clears the memoized snapshot and its fallback option.
        self::flush_diag_cache();
        delete_transient('lflister_sync_stats');
        delete_transient('lflister_dashboard_stats');

        return [
            'ok'        => true,
            'sync_rows' => $sync,
            'announced' => $before['sync_log'],
            'message'   => sprintf(
                /* translators: %s = number of deleted rows. */
                _n('%s log row deleted', '%s log rows deleted', $sync, 'lafactory-lister-for-ebay'),
                number_format_i18n($sync)
            ),
        ];
    }

    /**
     * Guard: does the ceremony still match the damage?
     *
     * Main checks:
     *
     *  1. Each declared action has a REALLY registered handler, so no card
     *     asks the user to type CONFIRM to call nothing.
     *  2. The ceremony level follows the damage level. A `routine` action
     *     that demands a token, or a `destructive` one that does not, fails.
     *  3. The templates render only ONE button per action. A hidden duplicate
     *     would let a change applied to the wrong one of the two go unnoticed.
     */
    public static function danger_zone_audit(string $dir = '', array $probe = []): array
    {
        // The directory to inspect. Defaults to the installed plugin; an
        // explicit path runs the check on ANOTHER copy of the code, so it can
        // be seen failing without putting a defect into the plugin itself.
        $root = $dir !== '' ? rtrim($dir, '/\\') . '/' : LFLISTER_DIR;

        // When checking another copy, the registered actions must come from
        // THAT copy, not from the class loaded in memory.
        $registered = $dir !== ''
            ? self::parse_registered_actions($root . 'includes/class-lflister-ajax.php')
            : LFLISTER_Ajax::registered_actions();

        $actions  = $probe ?: self::danger_actions();
        $problems = [];
        $rows     = [];

        foreach ($actions as $id => $a) {
            $live = in_array($a['ajax'], $registered, true);
            if (!$live) {
                $problems[] = sprintf('%s : no handler registered for AJAX action "%s"', $id, $a['ajax']);
            }

            $needs_token = $a['tier'] === 'destructive';
            $has_token   = !empty($a['payload']['confirm']);
            if ($needs_token && !$has_token) {
                $problems[] = sprintf('%s : destructive but carries no confirmation token', $id);
            }
            if (!$needs_token && $has_token) {
                $problems[] = sprintf('%s : routine but demands a confirmation token', $id);
            }

            // A maintenance action must never announce data loss.
            if ($a['tier'] === 'routine') {
                foreach (['cannot be undone', 'permanently delete', 'irreversible'] as $needle) {
                    if (stripos($a['body'] . ' ' . $a['title'], $needle) !== false) {
                        $problems[] = sprintf('%s : routine action claims "%s"', $id, $needle);
                    }
                }
            }
            if ($a['tier'] === 'destructive' && !$a['counts']) {
                $problems[] = sprintf('%s : destructive but announces no figures', $id);
            }

            $rows[] = [
                'action'  => $id,
                'tier'    => $a['tier'],
                'handler' => $a['ajax'],
                'live'    => $live ? 'yes' : 'NO',
                'token'   => $has_token ? ($a['payload']['confirm']) : '(none)',
                'figures' => $a['counts'] ? implode(', ', $a['counts']) : '(none)',
            ];
        }

        // Check 3: the templates. Count HAND-WRITTEN buttons that carry one of
        // the labels: a duplicate survives a redesign in that form, since the
        // button rendered from danger_actions() cannot duplicate itself. ALL
        // views are scanned.
        $views      = glob($root . 'includes/Admin/views/*.php') ?: [];
        $duplicates = [];
        $labels     = [];
        $legacy     = [];
        foreach ($views as $view) {
            if (!is_readable($view)) continue;
            $src  = (string) file_get_contents($view);
            $name = basename($view);

            if (preg_match_all('/<button\b[^>]*>(.*?)<\/button>/s', $src, $m)) {
                foreach ($m[1] as $inner) {
                    if (preg_match_all("/esc_html_e\(\s*'([^']+)'/", $inner, $lm)) {
                        foreach ($lm[1] as $label) {
                            $labels[$label] = ($labels[$label] ?? 0) + 1;
                        }
                    }
                }
            }

            // An attribute pointing to a GET target, while
            // `LFLISTER_Admin::handle_actions()` reads POST only: such a button
            // does nothing.
            //
            // The ATTRIBUTE is matched, not the bare name: names can appear in
            // code comments, and a check that fires on its own footnotes ends
            // up ignored.
            if (preg_match('/data-danger-href\s*=/', $src)) {
                $legacy[]   = $name . ' : data-danger-href';
                $problems[] = sprintf('%s still carries data-danger-href (GET target, handle_actions() reads POST only)', $name);
            }
            // The class of a hidden 0 x 0 px button that calls the action
            // without any confirmation.
            if (preg_match('/class\s*=\s*"[^"]*\blflister-optimize-db\b/', $src)) {
                $legacy[]   = $name . ' : .lflister-optimize-db';
                $problems[] = sprintf('%s still renders the legacy .lflister-optimize-db button (bypasses confirmation)', $name);
            }
        }
        foreach ($actions as $a) {
            $label = $a['button'];
            if (($labels[$label] ?? 0) > 1) {
                $duplicates[] = sprintf('%s x%d', $label, $labels[$label]);
                $problems[]   = sprintf('views render %d hand-written buttons labelled "%s"', $labels[$label], $label);
            }
        }
        if (!$views) {
            $problems[] = 'no view file readable, template checks skipped';
        }

        // Check 4: the general form of the same defect. An AJAX switch `case`
        // whose action is not registered is unreachable: with no
        // `wp_ajax_<action>` hook, WordPress answers `0` before reaching the
        // switch, and nothing else reports it.
        $orphans = [];
        $ajax_src = $root . 'includes/class-lflister-ajax.php';
        if (is_readable($ajax_src)) {
            $src = (string) file_get_contents($ajax_src);
            preg_match_all("/case\s+'(lflister_[a-z0-9_]+)'\s*:/", $src, $cm);
            foreach (array_unique($cm[1]) as $case) {
                if (!in_array($case, $registered, true)) {
                    $orphans[]  = $case;
                    $problems[] = sprintf('AJAX case "%s" is never registered (unreachable)', $case);
                }
            }
        } else {
            $problems[] = 'class-lflister-ajax.php not readable, handler checks skipped';
        }

        return [
            'status'     => $problems ? 'fail' : 'pass',
            'dir'        => $root,
            'actions'    => $rows,
            'duplicates' => $duplicates,
            'legacy'     => $legacy,
            'orphans'    => $orphans,
            'counts'     => self::danger_zone_counts(),
            'problems'   => $problems,
        ];
    }

    /**
     * Read the AJAX action list from a FILE, without loading it.
     *
     * This serves to check another copy of the code, where
     * `LFLISTER_Ajax::registered_actions()` would only return what the current
     * process has in memory. Reading is bounded to the body of the declaration
     * (`registered_actions()`, or `register()`), so action names cited in the switch or
     * in comments are not picked up.
     */
    private static function parse_registered_actions(string $file): array
    {
        if (!is_readable($file)) return [];
        $src = (string) file_get_contents($file);

        $start = strpos($src, 'function registered_actions');
        if ($start === false) $start = strpos($src, 'function register(');
        if ($start === false) return [];

        $open = strpos($src, '[', $start);
        if ($open === false) return [];
        $close = strpos($src, '];', $open);
        if ($close === false) return [];

        preg_match_all("/'(lflister_[a-z0-9_]+)'/", substr($src, $open, $close - $open), $m);
        return array_values(array_unique($m[1]));
    }


    /**
     * The REAL inventory of the plugin tables.
     *
     * The plugin creates its tables, so it can name them. The list comes from
     * the database itself (`SHOW TABLES LIKE '<prefix>lflister\_%'`), not from a
     * hand-written subset, which gives three guarantees:
     *
     *  1. The largest table is shown. `lflister_api_log` is also the only table
     *     with UNBOUNDED growth: one row per eBay call. Nobody thinks of
     *     purging what no screen shows.
     *  2. A table created by a future migration enters the inventory without
     *     anyone having to add it.
     *  3. A PHANTOM table cannot be listed: the inventory starts from what the
     *     database contains, so it never names a table that is not there.
     *
     * The COUNT(*) values are exact, never the `TABLE_ROWS` estimates of
     * information_schema: on InnoDB those come from optimizer sampling and can
     * be off by tens of percent. The caller (the card) memoizes the result for
     * 600 s, so these COUNT queries run once per cache cycle, not on every
     * display.
     */
    public static function database_inventory(): array
    {
        global $wpdb;

        $prefix = $wpdb->prefix . 'lflister_';
        $like   = $wpdb->esc_like($prefix) . '%';
        $names  = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $like)) ?: [];
        sort($names);

        // Sizes in ONE query: one query per table would cost a round trip each
        // for data that information_schema returns grouped.
        $sizes = [];
        if ($names) {
            $rows  = $wpdb->get_results($wpdb->prepare(
                "SELECT TABLE_NAME AS t,
                        ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024, 1) AS size_kb,
                        ENGINE AS engine
                   FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (" . implode(',', array_fill(0, count($names), '%s')) . ")",
                $names
            ), ARRAY_A) ?: [];
            foreach ($rows as $r) {
                $sizes[$r['t']] = ['size_kb' => (float) $r['size_kb'], 'engine' => (string) $r['engine']];
            }
        }

        // Tables written automatically, event after event. They grow without
        // the merchant doing anything, so they are flagged as such.
        $log_tables = [
            'api_log', 'sync_log',
            'stocks_log', 'transactions', 'jobs',
        ];
        $api_log_table = LFLISTER_DB::table('api_log');

        $tables     = [];
        $total_rows = 0;
        $total_size = 0.0;
        foreach ($names as $t) {
            $suffix = substr($t, strlen($prefix));
            $rows   = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $t));
            $size   = (float) ($sizes[$t]['size_kb'] ?? 0);

            $tables[] = [
                'table'     => $t,
                'suffix'    => $suffix,
                'label'     => self::humanize_table_name($suffix),
                'rows'      => $rows,
                'size_kb'   => $size,
                'engine'    => (string) ($sizes[$t]['engine'] ?? ''),
                'kind'      => in_array($suffix, $log_tables, true) ? 'log' : 'data',
                // The only table with unbounded growth that is purgeable from
                // this screen. The sync log has its own path (Clear All
                // Sync Logs).
                'purgeable' => ($t === $api_log_table),
            ];
            $total_rows += $rows;
            $total_size += $size;
        }

        // Sort by volume: the heaviest table is the first thing read.
        usort($tables, static function (array $a, array $b): int {
            return $b['rows'] <=> $a['rows'] ?: strcmp($a['table'], $b['table']);
        });

        return [
            'prefix'        => $prefix,
            'tables'        => $tables,
            'table_count'   => count($tables),
            'total_rows'    => $total_rows,
            'total_size_kb' => round($total_size, 1),
            'api_log'       => self::api_log_stats(),
        ];
    }

    /**
     * `lflister_api_log` -> `API log`.
     *
     * The raw table name stays displayed next to it: the readable label
     * accompanies it, it does not replace it. A developer wants the exact name
     * to paste into an SQL client.
     */
    private static function humanize_table_name(string $suffix): string
    {
        $acronyms = [
            'api' => 'API',
            'id' => 'ID', 'sku' => 'SKU', 'url' => 'URL', 'db' => 'DB',
        ];
        $words = explode('_', $suffix);
        foreach ($words as $i => $w) {
            $words[$i] = $acronyms[$w] ?? $w;
        }
        $out = implode(' ', $words);
        return ucfirst($out);
    }

    /**
     * Retention of the API call log, in days. 30 by default.
     */
    public static function api_log_retention_days(): int
    {
        $days = (int) get_option('lflister_api_log_retention_days', 30);
        return $days > 0 ? $days : 30;
    }

    /**
     * State of the API call log: its size, and what a purge would remove.
     *
     * `undated` counts rows with `logged_at = 0`. The column defaults to 0, so
     * a badly written row would be OUT of reach of any dated purge, forever.
     * It is counted rather than left to skew the before/after figures (same
     * as `ended_undated` in clean_listing_archive()).
     */
    public static function api_log_stats(): array
    {
        global $wpdb;

        $t    = LFLISTER_DB::table('api_log');
        $days = self::api_log_retention_days();

        $out = [
            'table'          => $t,
            'exists'         => false,
            'rows'           => 0,
            'size_kb'        => 0.0,
            'retention_days' => $days,
            'stale'          => 0,
            'undated'        => 0,
            'oldest'         => 0,
            'newest'         => 0,
            'windows'        => [],
        ];
        if (!LFLISTER_DB::table_exists($t)) return $out;

        $cutoff = time() - $days * 86400;
        $out['exists']  = true;
        $out['rows']    = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$wpdb->prefix}lflister_api_log`");
        $out['size_kb'] = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024, 1)
               FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s",
            $t
        ));
        $out['stale']   = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$wpdb->prefix}lflister_api_log` WHERE logged_at > 0 AND logged_at < %d", $cutoff
        ));
        $out['undated'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$wpdb->prefix}lflister_api_log` WHERE logged_at = 0");
        $out['oldest']  = (int) $wpdb->get_var("SELECT MIN(logged_at) FROM `{$wpdb->prefix}lflister_api_log` WHERE logged_at > 0");
        $out['newest']  = (int) $wpdb->get_var("SELECT MAX(logged_at) FROM `{$wpdb->prefix}lflister_api_log` WHERE logged_at > 0");

        // Counts for SEVERAL windows, not only the default retention. The
        // screen lets the user choose, and the figure announced for each
        // choice comes from here: a purge button must never guess what it
        // will remove. It also makes the purge usable on a new site where no
        // row is 30 days old yet.
        $windows = array_unique([7, 30, 90, $days]);
        sort($windows);
        $out['windows'] = [];
        foreach ($windows as $w) {
            $out['windows'][$w] = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM `{$wpdb->prefix}lflister_api_log` WHERE logged_at > 0 AND logged_at < %d",
                time() - $w * 86400
            ));
        }

        return $out;
    }

    /**
     * Purge the API call log beyond the retention period.
     *
     * This table grows without end: one row per eBay call.
     *
     * The report separates what goes from what stays, and cites the undated
     * rows: otherwise "0 deleted" would be ambiguous between "nothing to
     * purge" and "nothing datable".
     */
    public static function purge_api_log(int $days = 0, bool $dry_run = false): array
    {
        global $wpdb;

        $days = $days > 0 ? $days : self::api_log_retention_days();
        $t    = LFLISTER_DB::table('api_log');

        if (!LFLISTER_DB::table_exists($t)) {
            return [
                'ok'      => false,
                'error'   => sprintf(
                    /* translators: %s = database table name. */
                    __('Table %s does not exist on this install.', 'lafactory-lister-for-ebay'), esc_html($t)),
            ];
        }

        $cutoff  = time() - $days * 86400;
        $before  = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$wpdb->prefix}lflister_api_log`");
        $undated = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$wpdb->prefix}lflister_api_log` WHERE logged_at = 0");
        $stale   = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM `{$wpdb->prefix}lflister_api_log` WHERE logged_at > 0 AND logged_at < %d", $cutoff
        ));

        $deleted = 0;
        if (!$dry_run && $stale > 0) {
            $deleted = (int) $wpdb->query($wpdb->prepare(
                "DELETE FROM `{$wpdb->prefix}lflister_api_log` WHERE logged_at > 0 AND logged_at < %d", $cutoff
            ));
            // The card reads a memoized snapshot: without this flush, the
            // screen would keep announcing the rows that were just deleted.
            self::flush_diag_cache();
        }

        return [
            'ok'         => true,
            'dry_run'    => $dry_run,
            'days'       => $days,
            'candidates' => $stale,
            'deleted'    => $deleted,
            'remaining'  => $before - $deleted,
            'undated'    => $undated,
            'message'    => $dry_run
                ? sprintf(
                    /* translators: 1: number of rows, 2: number of days. */
                    _n('%1$s row is older than %2$s days (dry run, nothing deleted)',
                       '%1$s rows are older than %2$s days (dry run, nothing deleted)',
                       $stale, 'lafactory-lister-for-ebay'),
                    number_format_i18n($stale), number_format_i18n($days)
                )
                : sprintf(
                    /* translators: 1: number of deleted rows, 2: number of remaining rows. */
                    _n('%1$s API log row deleted, %2$s kept',
                       '%1$s API log rows deleted, %2$s kept',
                       $deleted, 'lafactory-lister-for-ebay'),
                    number_format_i18n($deleted), number_format_i18n($before - $deleted)
                ),
        ];
    }

    /**
     * Daily purge, hooked to `lflister_api_log_cron`.
     *
     * A log without retention is a leak. A manual purge is not enough: it
     * relies on someone remembering a table they rarely look at.
     */
    public static function cron_purge_api_log(): void
    {
        $res = self::purge_api_log();
        if (!empty($res['deleted'])) {
            lflister_log('[LaFactory Lister WC] api_log retention: ' . (int) $res['deleted'] . ' row(s) purged, keeping '
                . (int) $res['days'] . ' day(s)');
        }
    }

    /**
     * Invalidate the memoized snapshot of the Tools tab.
     *
     * The snapshot is stored under several keys (transient plus fallback
     * option). One method, called by everything that deletes rows, clears
     * them all.
     */
    public static function flush_diag_cache(): void
    {
        foreach (['v1', 'v2', 'v3'] as $v) {
            delete_transient('lflister_tools_diag_stats_' . $v);
            delete_option('lflister_tools_diag_stats_' . $v . '_fallback');
        }
    }

    /**
     * The REAL scheduled tasks of the plugin.
     *
     * The source is the WP-cron queue itself, not a hand-written list of hook
     * names, so the WP-Cron Health card can neither show tasks that do not
     * exist nor miss tasks that do.
     *
     * `has_handler` flags the reverse case, a scheduled task that no
     * `add_action` listens to, which is a real anomaly.
     */
    public static function cron_inventory(): array
    {
        $labels = [
            'lflister_cron_sync'            => __('eBay sync', 'lafactory-lister-for-ebay'),
            'lflister_token_refresh_cron'   => __('OAuth token refresh', 'lafactory-lister-for-ebay'),
            'lflister_template_trash_cron'  => __('Template trash purge', 'lafactory-lister-for-ebay'),
            'lflister_api_log_cron'         => __('API log retention', 'lafactory-lister-for-ebay'),
            'lflister_cron_inventory_check' => __('Background inventory check', 'lafactory-lister-for-ebay'),
        ];

        $jobs  = [];
        $crons = function_exists('_get_cron_array') ? (_get_cron_array() ?: []) : [];
        foreach ($crons as $ts => $hooks) {
            if (!is_array($hooks)) continue;
            foreach ($hooks as $hook => $events) {
                if (strpos((string) $hook, 'lflister_') !== 0) continue;
                // A later occurrence of the same hook does not overwrite the
                // first: the NEXT run is what matters.
                if (isset($jobs[$hook])) continue;
                $ev = is_array($events) ? reset($events) : [];
                $jobs[$hook] = [
                    'hook'        => (string) $hook,
                    'label'       => $labels[$hook] ?? self::humanize_table_name(
                        preg_replace('/^lflister_(cron_)?|_cron$/', '', (string) $hook)
                    ),
                    'next_ts'     => (int) $ts,
                    'recurrence'  => (string) ($ev['schedule'] ?? '') ?: 'once',
                    'has_handler' => has_action((string) $hook) !== false,
                ];
            }
        }

        usort($jobs, static function (array $a, array $b): int {
            return $a['next_ts'] <=> $b['next_ts'];
        });

        return $jobs;
    }


}
