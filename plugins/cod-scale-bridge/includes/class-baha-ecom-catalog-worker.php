<?php
/**
 * Unattended, bounded WooCommerce catalog upserts. No inferred deletions.
 * Action Scheduler is supplied by WooCommerce; no scheduler is bundled here.
 */
if (! defined('ABSPATH')) {
    exit;
}

class Baha_Ecom_Catalog_Worker
{
    const GROUP = 'cod-scale-bridge';
    const SCAN_HOOK = 'baha_ecom_catalog_scan';
    const PRODUCT_HOOK = 'baha_ecom_catalog_product';
    const RECOVERY_HOOK = 'baha_ecom_catalog_recovery';
    const DIRTY_RECOVERY_HOOK = 'baha_ecom_catalog_dirty_recovery';
    const STATE = 'baha_ecom_catalog_worker';
    const PAGE_SIZE = 10;
    const LOCK_TTL = 900;

    public static function register_hooks()
    {
        add_action('init', [self::class, 'bootstrap'], 20);
        add_action(self::SCAN_HOOK, [self::class, 'scan'], 10, 3);
        add_action(self::PRODUCT_HOOK, [self::class, 'sync_product'], 10, 2);
        add_action(self::RECOVERY_HOOK, [self::class, 'recover']);
        add_action(self::DIRTY_RECOVERY_HOOK, [self::class, 'recover_dirty']);
        foreach (['woocommerce_new_product', 'woocommerce_update_product', 'woocommerce_new_product_variation', 'woocommerce_update_product_variation', 'woocommerce_delete_product_variation'] as $hook) {
            add_action($hook, [self::class, 'changed'], 20, 1);
        }
        foreach (['woocommerce_product_set_stock', 'woocommerce_variation_set_stock'] as $hook) {
            add_action($hook, [self::class, 'changed'], 20, 1);
        }
        add_action('trashed_post', [self::class, 'changed'], 20, 1);
        add_action('untrashed_post', [self::class, 'changed'], 20, 1);
        // Capture a variation's parent while the variation still exists.
        add_action('before_delete_post', [self::class, 'before_delete'], 20, 1);
    }

    private static function available()
    {
        return Baha_Ecom_Api::is_configured()
            && function_exists('wc_get_products') && function_exists('wc_get_product')
            && function_exists('as_schedule_single_action') && function_exists('as_next_scheduled_action')
            && function_exists('as_schedule_recurring_action')
            && (! class_exists('Action_Scheduler')
                || (is_callable(['Action_Scheduler', 'is_initialized']) && Action_Scheduler::is_initialized()));
    }

    private static function fingerprint()
    {
        return hash('sha256', Baha_Ecom_Api::get_base_url()."\n".Baha_Ecom_Api::get_api_key());
    }

    private static function schedule($hook, array $args, $delay = 1, $unique = true)
    {
        // DBStore uniqueness ignores args. Product callers already coalesce by
        // connection/product; group-wide uniqueness would suppress other edits.
        $unique = $unique && $hook !== self::PRODUCT_HOOK;
        try {
            $id = as_schedule_single_action(time() + max(1, (int) $delay), $hook, $args, self::GROUP, $unique);
        } catch (Throwable $exception) {
            $id = 0;
        }
        if (! $id) {
            self::activity('schedule_failed');
        }
        return $id;
    }

    public static function bootstrap()
    {
        if (! self::available()) {
            return;
        }
        try {
            foreach ([self::RECOVERY_HOOK, self::DIRTY_RECOVERY_HOOK] as $hook) {
                if (! as_next_scheduled_action($hook, [], self::GROUP)
                    && ! as_schedule_recurring_action(time() + 60, 15 * MINUTE_IN_SECONDS, $hook, [], self::GROUP, true)) {
                    self::activity('schedule_failed');
                }
            }
            self::recover();
        } catch (Throwable $exception) {
            // Scheduler outages must not crash the shop's public page load.
            self::activity('schedule_failed');
        }
    }

    public static function recover()
    {
        if (! self::available()) {
            return;
        }
        $state = get_option(self::STATE, []);
        $fingerprint = self::fingerprint();
        if (! is_array($state) || ($state['connection'] ?? '') !== $fingerprint
            || (! empty($state['completed_at']) && time() - (int) $state['completed_at'] >= DAY_IN_SECONDS)) {
            $state = ['connection' => $fingerprint, 'run_id' => wp_generate_uuid4(), 'page' => 1,
                'started_at' => time(), 'completed_at' => null, 'processed' => 0, 'attempts' => 0];
            update_option(self::STATE, $state, false);
        }
        if (empty($state['completed_at']) && ! empty($state['run_id'])) {
            $args = [$fingerprint, $state['run_id'], max(1, (int) ($state['page'] ?? 1))];
            if (! as_next_scheduled_action(self::SCAN_HOOK, $args, self::GROUP)) {
                self::schedule(self::SCAN_HOOK, $args);
            }
        }
    }

    public static function changed($product)
    {
        if (! self::available()) {
            return;
        }
        $product = is_object($product) ? $product : wc_get_product(absint($product));
        if (! is_object($product) || ! is_callable([$product, 'get_id'])) {
            return;
        }
        $id = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
        if (! $id) {
            return;
        }
        $fp = self::fingerprint();
        update_option(self::dirty_key($id), ['connection' => $fp, 'revision' => wp_generate_uuid4(), 'attempts' => 0], false);
        if (! as_next_scheduled_action(self::PRODUCT_HOOK, [$fp, (int) $id], self::GROUP)) {
            self::schedule(self::PRODUCT_HOOK, [$fp, (int) $id], 5);
        }
    }

    public static function before_delete($id)
    {
        if (! function_exists('wc_get_product')) {
            return;
        }
        $product = wc_get_product(absint($id));
        if (is_object($product) && $product->is_type('variation')) {
            self::changed($product);
        } elseif (is_object($product)) {
            // A complete durable membership contract is needed before removal.
            self::activity('removed_product_needs_reconciliation');
        }
    }

    public static function recover_dirty()
    {
        if (! self::available()) {
            return;
        }
        global $wpdb;
        $cursor = (string) get_option('baha_ecom_catalog_recovery_cursor', '');
        $names = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name > %s ORDER BY option_name ASC LIMIT 50",
            $wpdb->esc_like('baha_ecom_catalog_dirty_').'%', $cursor
        ));
        if (! $names) {
            update_option('baha_ecom_catalog_recovery_cursor', '', false);
            return;
        }
        $fp = self::fingerprint();
        foreach ($names as $name) {
            $id = absint(substr($name, strlen('baha_ecom_catalog_dirty_')));
            $dirty = get_option($name, []);
            if (! $id || ! is_array($dirty) || ($dirty['connection'] ?? '') !== $fp) {
                continue;
            }
            if (! as_next_scheduled_action(self::PRODUCT_HOOK, [$fp, $id], self::GROUP)) {
                self::schedule(self::PRODUCT_HOOK, [$fp, $id], 1);
            }
        }
        update_option('baha_ecom_catalog_recovery_cursor', end($names), false);
    }

    public static function scan($fp, $run, $page)
    {
        if (! self::available() || ! hash_equals(self::fingerprint(), (string) $fp)) {
            return;
        }
        $owner = self::lock('catalog');
        if (! $owner) {
            return; // Recovery checks persisted progress; no overlapping writer.
        }
        try {
            $state = get_option(self::STATE, []);
            if (($state['connection'] ?? '') !== $fp || ($state['run_id'] ?? '') !== $run
                || (int) ($state['page'] ?? 0) !== (int) $page || ! empty($state['completed_at'])) {
                return;
            }
            $query = wc_get_products(['limit' => self::PAGE_SIZE, 'page' => (int) $page, 'paginate' => true,
                'orderby' => 'ID', 'order' => 'ASC', 'status' => ['publish', 'draft', 'pending', 'private', 'trash'], 'return' => 'objects']);
            $normalizer = new Baha_Ecom_Woo_Catalog();
            $products = array_map([$normalizer, 'normalize'], $query->products);
            if (! self::owns_lock('catalog', $owner)) {
                return;
            }
            $result = Baha_Ecom_Api::bulk_sync_products(['platform' => 'wordpress', 'source' => 'woocommerce', 'sync_origin' => 'background_scan',
                'batch_id' => 'wp-auto-'.$run, 'cursor' => 'page-'.(int) $page,
                'is_full_sync' => false, 'archive_missing_products' => false, 'products' => $products]);
            if (! hash_equals(self::fingerprint(), (string) $fp) || ! self::owns_lock('catalog', $owner)) {
                return; // Re-pairing must not adopt old mappings/cursors.
            }
            if (empty($result['success'])) {
                $state['attempts'] = min(6, (int) ($state['attempts'] ?? 0) + 1);
                $state['last_failure_at'] = time();
                update_option(self::STATE, $state, false);
                self::activity('transport_failed');
                self::schedule(self::SCAN_HOOK, [$fp, $run, (int) $page], min(900, 30 * 2 ** $state['attempts']), false);
                return;
            }
            $normalizer->persist_mappings($result['data']['mappings'] ?? []);
            Baha_Ecom_Api::clear_checkout_schema_cache();
            $state['processed'] = (int) ($state['processed'] ?? 0) + count($products);
            $state['attempts'] = 0;
            $state['last_success_at'] = time();
            $state['page'] = (int) $page + 1;
            if ((int) $page >= max(1, (int) $query->max_num_pages)) {
                $state['completed_at'] = time();
            }
            update_option(self::STATE, $state, false);
            self::activity('success');
            if (empty($state['completed_at'])) {
                self::schedule(self::SCAN_HOOK, [$fp, $run, $state['page']], 1, false);
            }
        } catch (Throwable $exception) {
            self::activity('worker_failed'); // Never persist provider bodies or secrets.
            self::schedule(self::SCAN_HOOK, [$fp, $run, (int) $page], 300, false);
        } finally {
            self::unlock('catalog', $owner);
        }
    }

    public static function sync_product($fp, $id)
    {
        if (! self::available() || ! hash_equals(self::fingerprint(), (string) $fp)) {
            return;
        }
        $owner = self::lock('catalog');
        if (! $owner) {
            self::schedule(self::PRODUCT_HOOK, [$fp, (int) $id], 30, false);
            return;
        }
        try {
            $dirty = get_option(self::dirty_key($id), []);
            if (($dirty['connection'] ?? '') !== $fp) {
                return;
            }
            $product = wc_get_product((int) $id);
            if (! $product) {
                self::activity('removed_product_needs_reconciliation');
                return;
            }
            $normalizer = new Baha_Ecom_Woo_Catalog();
            $normalized = $normalizer->normalize($product);
            if (! self::owns_lock('catalog', $owner)) {
                return;
            }
            $result = Baha_Ecom_Api::bulk_sync_products(['platform' => 'wordpress', 'source' => 'woocommerce', 'sync_origin' => 'background_event',
                'is_full_sync' => false, 'archive_missing_products' => false, 'products' => [$normalized]]);
            if (! hash_equals(self::fingerprint(), (string) $fp) || ! self::owns_lock('catalog', $owner)) {
                return;
            }
            if (empty($result['success'])) {
                self::activity('transport_failed');
                $retry = $dirty;
                $retry['attempts'] = min(6, (int) ($dirty['attempts'] ?? 0) + 1);
                self::replace_dirty($id, $dirty, $retry);
                self::schedule(self::PRODUCT_HOOK, [$fp, (int) $id], min(900, 30 * 2 ** $retry['attempts']), false);
                return;
            }
            $normalizer->persist_mappings($result['data']['mappings'] ?? []);
            Baha_Ecom_Api::clear_checkout_schema_cache();
            self::activity('success');
            // A cached read followed by delete_option can consume an edit from
            // another PHP request. Acknowledge exactly the persisted revision.
            if (! self::replace_dirty($id, $dirty, null)) {
                self::schedule(self::PRODUCT_HOOK, [$fp, (int) $id], 1, false);
            }
        } catch (Throwable $exception) {
            self::activity('worker_failed');
            self::schedule(self::PRODUCT_HOOK, [$fp, (int) $id], 300, false);
        } finally {
            self::unlock('catalog', $owner);
        }
    }

    private static function dirty_key($id)
    {
        return 'baha_ecom_catalog_dirty_'.absint($id);
    }

    private static function replace_dirty($id, array $expected, ?array $replacement)
    {
        global $wpdb;
        $name = self::dirty_key($id);
        $query = $replacement === null
            ? $wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, maybe_serialize($expected))
            : $wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", maybe_serialize($replacement), $name, maybe_serialize($expected));
        $changed = (int) $wpdb->query($query) === 1;
        wp_cache_delete($name, 'options');
        return $changed;
    }

    private static function activity($status)
    {
        if ($status === 'removed_product_needs_reconciliation') {
            update_option('baha_ecom_catalog_requires_reconciliation', self::fingerprint(), false);
        }
        update_option('baha_ecom_catalog_activity', ['status' => $status, 'at' => time(), 'connection' => self::fingerprint()], false);
    }

    public static function lock($key)
    {
        $name = 'baha_ecom_catalog_lock_'.$key;
        $owner = ['token' => wp_generate_uuid4(), 'expires' => time() + self::LOCK_TTL];
        if (add_option($name, $owner, '', false)) {
            return $owner;
        }
        $previous = get_option($name);
        if (is_array($previous) && (int) ($previous['expires'] ?? 0) < time()) {
            self::unlock($key, $previous);
            if (add_option($name, $owner, '', false)) {
                return $owner;
            }
        }
        return null;
    }

    private static function owns_lock($key, $owner)
    {
        global $wpdb;
        // Inspect persistent ownership, not WordPress's per-request option cache.
        return $owner['expires'] > time() && (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            'baha_ecom_catalog_lock_'.$key, maybe_serialize($owner)
        )) === 1;
    }

    public static function unlock($key, $owner)
    {
        global $wpdb;
        $name = 'baha_ecom_catalog_lock_'.$key;
        // Compare-and-delete: a late worker cannot remove a newer lease.
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, maybe_serialize($owner)));
        wp_cache_delete($name, 'options');
    }

    public static function health()
    {
        $state = get_option(self::STATE, []);
        $activity = get_option('baha_ecom_catalog_activity', []);
        if (! is_array($state) || ($state['connection'] ?? '') !== self::fingerprint()) {
            $state = [];
        }
        if (! is_array($activity) || ($activity['connection'] ?? '') !== self::fingerprint()) {
            $activity = [];
        }
        $status = ! self::available() ? 'unavailable' : (empty($state) ? 'not_started' : 'pending');
        if ($status === 'pending' && ! empty($state['completed_at'])) {
            $status = 'traversed';
        }
        if ($status !== 'unavailable' && in_array($activity['status'] ?? '', ['transport_failed', 'worker_failed', 'schedule_failed'], true)) {
            $status = 'retrying';
        }
        $progressAt = max((int) ($state['started_at'] ?? 0), (int) ($state['last_success_at'] ?? 0));
        if ($status === 'pending' && $progressAt && time() - $progressAt > 900) {
            $status = 'stalled';
        }
        return [
            'status' => $status,
            'scheduler_available' => self::available(),
            'scan_page' => (int) ($state['page'] ?? 0),
            'products_processed' => (int) ($state['processed'] ?? 0),
            'scan_started_at' => $state['started_at'] ?? null,
            'scan_completed_at' => $state['completed_at'] ?? null,
            'last_success_at' => $state['last_success_at'] ?? null,
            'last_activity_status' => $activity['status'] ?? null,
            'last_activity_at' => $activity['at'] ?? null,
            'archive_missing_supported' => false,
            'native_order_import_supported' => false,
            'removed_product_reconciliation_required' => get_option('baha_ecom_catalog_requires_reconciliation') === self::fingerprint(),
            'runner_dependency' => 'action_scheduler_and_site_cron',
        ];
    }

    public static function deactivate()
    {
        if (function_exists('as_unschedule_all_actions')) {
            foreach ([self::SCAN_HOOK, self::PRODUCT_HOOK, self::RECOVERY_HOOK, self::DIRTY_RECOVERY_HOOK] as $hook) {
                as_unschedule_all_actions($hook, null, self::GROUP);
            }
        }
    }
}
