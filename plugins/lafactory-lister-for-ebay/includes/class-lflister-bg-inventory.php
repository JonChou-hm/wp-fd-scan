<?php
/**
 * Background inventory check.
 *
 * A cron separate from the main sync, comparing WC stock against eBay
 * listing by listing, paginated in batches so the API is never saturated.
 * Reported in lflister_sync_log with action="inventory_check".
 *
 * Hook: `lflister_cron_inventory_check` (every 12h).
 */

defined('ABSPATH') || exit;

class LFLISTER_BG_Inventory
{
    const HOOK     = 'lflister_cron_inventory_check';
    const BATCH    = 100;
    const OPT_RUN  = 'lflister_bg_inventory_last_run';

    public static function init(): void
    {
        add_action(self::HOOK, [__CLASS__, 'run']);
        // Scheduling waits for `init`. This method runs on `plugins_loaded`,
        // and wp_schedule_event() asks wp_get_schedules(), which runs every
        // `cron_schedules` filter, WooCommerce's included, and that one
        // translates. A translation before `init` is the WordPress 6.7
        // `_load_textdomain_just_in_time` notice, reported under the
        // `woocommerce` domain on the first request after a fresh activation.
        add_action('init', [__CLASS__, 'schedule']);
    }

    public static function schedule(): void
    {
        if (!wp_next_scheduled(self::HOOK)) {
            // every 12h, offset by an hour from cron_sync so we don't pile up.
            wp_schedule_event(time() + 3600, 'twicedaily', self::HOOK);
        }
    }

    /**
     * Compare WC stock vs eBay quantity for all Active listings and report.
     * Lightweight (DB only, no eBay API call) - relies on the regular sync
     * to have pulled the latest eBay quantity into lflister_listings.ebay_quantity.
     */
    public static function run(): void
    {
        global $wpdb;
        $t0 = microtime(true);
        // The template cap travels with the row, so the expected eBay quantity
        // is computed the way the sync computes it.
        $rows  = $wpdb->get_results(
            "SELECT l.id, l.product_id, l.ebay_item_id, l.ebay_quantity,
                    l.ebay_quantity_override AS listing_override,
                    t.qty_mode, t.qty_fixed, t.ebay_quantity_override AS tpl_override
               FROM {$wpdb->prefix}lflister_listings l
               LEFT JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id
              WHERE l.status = 'Active'",
            ARRAY_A
        ) ?: [];

        $mismatched = 0;
        $oos        = 0;
        $checked    = 0;
        foreach ($rows as $r) {
            $checked++;
            $product = function_exists('wc_get_product') ? wc_get_product((int)$r['product_id']) : null;
            if (!$product) continue;
            // Unmanaged stock means unlimited, not out of stock. Counting it
            // as zero would report shortages that do not exist and prompt the
            // merchant to end listings that are perfectly sellable.
            $eff       = class_exists('LFLISTER_Export') ? LFLISTER_Export::effective_stock($product) : null;
            $unmanaged = ($eff === null);
            $ebay_qty  = (int)$r['ebay_quantity'];
            if ($unmanaged) {
                // No quantity to compare: only availability counts.
                if (!$product->is_in_stock()) { $oos++; }
            } else {
                $wc_qty = (int)$eff;
                // Compare against the quantity the sync would push, not the
                // raw shop stock. A qty_fixed template (stock 100, eBay 1) is
                // in sync, not a mismatch.
                $expected = LFLISTER_Sync::cap_qty_by_template(
                    ['ebay_quantity_override' => $r['listing_override'] ?? null],
                    [
                        'qty_mode'               => $r['qty_mode'] ?? 'auto',
                        'qty_fixed'              => $r['qty_fixed'] ?? 1,
                        'ebay_quantity_override' => $r['tpl_override'] ?? null,
                    ],
                    $wc_qty
                );
                if ($expected !== $ebay_qty) { $mismatched++; }
                if ($wc_qty === 0)           { $oos++; }
            }
            // Every BATCH iterations, drop the in-request runtime cache to keep
            // memory flat. wp_cache_flush() would empty the persistent object
            // cache (Redis, Memcached) of the entire site.
            if (($checked % self::BATCH) === 0) {
                // The function exists in core whatever the drop-in supports ;
                // wp_cache_supports() is what answers for the drop-in itself.
                if (function_exists('wp_cache_supports') && wp_cache_supports('flush_runtime')
                    && function_exists('wp_cache_flush_runtime')) {
                    wp_cache_flush_runtime();
                }
            }
        }

        $duration_ms = (int)round((microtime(true) - $t0) * 1000);
        update_option(self::OPT_RUN, [
            'when'        => time(),
            'checked'     => $checked,
            'mismatched'  => $mismatched,
            'oos'         => $oos,
            'duration_ms' => $duration_ms,
        ], false);

        // Reuse lflister_sync_log for visibility in the Sync Logs UI. The status
        // uses LFLISTER_Sync::STATUS_*, the vocabulary every reader of the log
        // (dashboard, Reports, Sync Logs) understands.
        LFLISTER_Sync::log_event(
            'inventory_check',
            $mismatched > 0 ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_OK,
            sprintf('%d product(s) checked, %d mismatched, %d out of stock',
                $checked, $mismatched, $oos),
            [
                // A read-only check pushes nothing: the dashboard sums
                // products_synced as products pushed to eBay.
                'products_synced' => 0,
                'details'         => wp_json_encode(['checked' => $checked, 'mismatched' => $mismatched, 'oos' => $oos]),
                'errors'          => $mismatched > 0
                    ? sprintf('%d listing(s) out of sync with WooCommerce stock', $mismatched)
                    : '',
                'started'         => time() - (int)round($duration_ms / 1000),
                'finished'        => time(),
                'duration_ms'     => $duration_ms,
            ]
        );
    }

    public static function last_run(): ?array
    {
        $r = get_option(self::OPT_RUN, null);
        return is_array($r) ? $r : null;
    }
}
