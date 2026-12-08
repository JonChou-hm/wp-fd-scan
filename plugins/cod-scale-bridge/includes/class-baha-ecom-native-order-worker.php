<?php
/** Gated historical COD replication. Queue/options contain IDs, never PII. */
if (! defined('ABSPATH')) {
    exit;
}

class Baha_Ecom_Native_Order_Worker
{
    const GROUP = 'cod-scale-bridge';
    const SCAN = 'baha_ecom_native_order_scan';
    const ORDER = 'baha_ecom_native_order_import';
    const RECOVERY = 'baha_ecom_native_order_recovery';
    const STATE = 'baha_ecom_native_order_worker';
    const PREFIX = 'baha_ecom_native_order_dirty_';
    const PAGE_SIZE = 10;
    private static $saving_link = false;

    public static function register_hooks()
    {
        add_action('init', [self::class, 'recover'], 25);
        add_action(self::RECOVERY, [self::class, 'recover']);
        add_action(self::SCAN, [self::class, 'scan'], 10, 3);
        add_action(self::ORDER, [self::class, 'import'], 10, 2);
        foreach (['woocommerce_new_order', 'woocommerce_update_order', 'woocommerce_saved_order_items'] as $hook) {
            add_action($hook, [self::class, 'changed'], 30, 1);
        }
    }

    private static function available()
    {
        return defined('BAHA_ECOM_NATIVE_ORDER_IMPORT_ENABLED') && BAHA_ECOM_NATIVE_ORDER_IMPORT_ENABLED === true
            && Baha_Ecom_Api::is_configured() && PHP_INT_SIZE >= 8
            && function_exists('wc_get_orders') && function_exists('wc_get_order')
            && function_exists('as_schedule_single_action') && function_exists('as_next_scheduled_action')
            && function_exists('as_get_scheduled_actions')
            && function_exists('as_schedule_recurring_action')
            && (! class_exists('Action_Scheduler') || (is_callable(['Action_Scheduler', 'is_initialized']) && Action_Scheduler::is_initialized()));
    }

    private static function fingerprint()
    {
        return hash('sha256', Baha_Ecom_Api::get_base_url()."\n".Baha_Ecom_Api::get_api_key());
    }

    private static function schedule($hook, $args, $delay = 1)
    {
        // as_next_scheduled_action/unique scheduling also see the running
        // action. Checking PENDING only allows that action to queue its retry.
        if (as_get_scheduled_actions(['hook' => $hook, 'args' => $args,
            'group' => self::GROUP, 'status' => 'pending', 'per_page' => 1], 'ids')) {
            return;
        }
        try {
            if (! as_schedule_single_action(time() + max(1, $delay), $hook, $args, self::GROUP, false)) {
                self::activity('schedule_failed');
            }
        } catch (Throwable $exception) {
            self::activity('schedule_failed');
        }
    }

    public static function changed($id)
    {
        if (self::$saving_link || ! self::available() || ! is_numeric($id) || (int) $id < 1) {
            return;
        }
        try {
            self::intent((int) $id, self::fingerprint(), true);
        } catch (Throwable $exception) {
            // Replication must never break a native checkout/admin save.
            self::activity('intent_write_failed');
        }
    }

    private static function intent($id, $fp, $new_revision)
    {
        if (! hash_equals(self::fingerprint(), (string) $fp)) {
            return;
        }
        $key = self::PREFIX.$id;
        $dirty = get_option($key, []);
        if ($new_revision || ! is_array($dirty) || ($dirty['connection'] ?? '') !== $fp) {
            $dirty = ['connection' => $fp, 'revision' => wp_generate_uuid4(), 'attempts' => 0, 'blocked' => false, 'not_before' => 0, 'code' => null];
            update_option($key, $dirty, false);
            if (get_option($key) !== $dirty) {
                throw new RuntimeException('native_order_intent_write_failed');
            }
        }
        if (empty($dirty['blocked'])) {
            self::schedule(self::ORDER, [$fp, $id], max(5, (int) ($dirty['not_before'] ?? 0) - time()));
        }
    }

    public static function recover()
    {
        if (! self::available()) {
            return;
        }
        $owner = self::lock('recovery');
        if (! $owner) {
            return;
        }
        try {
            if (! as_next_scheduled_action(self::RECOVERY, [], self::GROUP)) {
                if (! as_schedule_recurring_action(time() + 60, 900, self::RECOVERY, [], self::GROUP, true)) {
                    self::activity('schedule_failed');
                }
            }
            $fp = self::fingerprint();
            $state = get_option(self::STATE, []);
            if (! is_array($state) || ($state['connection'] ?? '') !== $fp
                || (! empty($state['enqueued_at']) && time() - $state['enqueued_at'] >= DAY_IN_SECONDS)) {
                $state = ['connection' => $fp, 'run' => wp_generate_uuid4(), 'page' => 1,
                    'started_at' => time(), 'enqueued_at' => null, 'orders_enqueued' => 0];
                update_option(self::STATE, $state, false);
            }
            if (empty($state['enqueued_at'])) {
                self::schedule(self::SCAN, [$fp, $state['run'], (int) $state['page']]);
            }
            global $wpdb;
            $cursor = (string) get_option('baha_ecom_native_order_recovery_cursor', '');
            $names = $wpdb->get_col($wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name > %s ORDER BY option_name ASC LIMIT 50",
                $wpdb->esc_like(self::PREFIX).'%', $cursor
            ));
            foreach ($names ?: [] as $name) {
                $id = (int) substr($name, strlen(self::PREFIX));
                $dirty = get_option($name, []);
                if (! is_array($dirty) || $id < 1) {
                    continue;
                }
                if (($dirty['connection'] ?? '') !== $fp) {
                    self::replace($name, $dirty, null);
                } elseif (! empty($dirty['blocked'])
                    && in_array($dirty['code'] ?? '', ['native_order_http_401', 'native_order_http_403', 'native_order_http_404', 'native_order_http_423'], true)
                    && (int) ($dirty['not_before'] ?? 0) <= time()) {
                    // Plan/credential/pilot availability can recover without a
                    // source edit. Data-policy/conflict errors never auto-clear.
                    $retry = $dirty;
                    $retry['blocked'] = false;
                    if (self::replace($name, $dirty, $retry)) {
                        self::intent($id, $fp, false);
                    }
                } elseif (empty($dirty['blocked'])) {
                    self::intent($id, $fp, false);
                }
            }
            update_option('baha_ecom_native_order_recovery_cursor', $names ? end($names) : '', false);
        } catch (Throwable $exception) {
            self::activity('recovery_failed');
        } finally {
            self::unlock('recovery', $owner);
        }
    }

    public static function scan($fp, $run, $page)
    {
        if (! self::available() || ! hash_equals(self::fingerprint(), (string) $fp)) {
            return;
        }
        $owner = self::lock('scan');
        if (! $owner) {
            return;
        }
        try {
            $state = get_option(self::STATE, []);
            if (($state['connection'] ?? '') !== $fp || ($state['run'] ?? '') !== $run
                || (int) ($state['page'] ?? 0) !== (int) $page || ! empty($state['enqueued_at'])) {
                return;
            }
            // Woo CRUD, never posts/HPOS table SQL. Includes custom/prepaid
            // orders so unsupported data remains visible, not silently absent.
            $query = wc_get_orders(['type' => 'shop_order', 'limit' => self::PAGE_SIZE, 'paged' => (int) $page,
                'paginate' => true, 'orderby' => 'ID', 'order' => 'ASC', 'return' => 'ids']);
            if (! is_object($query) || ! is_array($query->orders ?? null)
                || ! isset($query->max_num_pages) || count($query->orders) > self::PAGE_SIZE) {
                throw new RuntimeException('native_order_query_incomplete');
            }
            if (! self::owns('scan', $owner) || ! hash_equals(self::fingerprint(), (string) $fp)) {
                return;
            }
            foreach ($query->orders as $id) {
                if (! is_numeric($id) || (int) $id < 1) {
                    throw new RuntimeException('native_order_query_incomplete');
                }
                self::intent((int) $id, $fp, false);
            }
            if (! self::owns('scan', $owner) || ! hash_equals(self::fingerprint(), (string) $fp)) {
                return;
            }
            $expected = $state;
            $state['orders_enqueued'] += count($query->orders);
            $state['page'] = (int) $page + 1;
            if ((int) $page >= max(1, (int) $query->max_num_pages)) {
                $state['enqueued_at'] = time(); // Enqueued is NOT synchronized.
            }
            if (! self::replace(self::STATE, $expected, $state)) {
                return;
            }
            if (empty($state['enqueued_at'])) {
                self::schedule(self::SCAN, [$fp, $run, $state['page']]);
            }
        } catch (Throwable $exception) {
            self::activity('scan_failed');
            self::schedule(self::SCAN, [$fp, $run, (int) $page], 300);
        } finally {
            self::unlock('scan', $owner);
        }
    }

    public static function import($fp, $id)
    {
        if (! self::available() || ! hash_equals(self::fingerprint(), (string) $fp)) {
            return;
        }
        $owner = self::lock('transport');
        if (! $owner) {
            self::schedule(self::ORDER, [$fp, (int) $id], 30);
            return;
        }
        $key = self::PREFIX.(int) $id;
        $dirty = get_option($key, []);
        try {
            if (($dirty['connection'] ?? '') !== $fp || ! empty($dirty['blocked'])) {
                return;
            }
            if ((int) ($dirty['not_before'] ?? 0) > time()) {
                self::schedule(self::ORDER, [$fp, (int) $id], $dirty['not_before'] - time());
                return;
            }
            $order = wc_get_order((int) $id);
            if (! $order) {
                throw new RuntimeException('native_order_missing_requires_reconciliation');
            }
            $payload = Baha_Ecom_Woo_Order_Snapshot::build($order);
            if (! self::owns('transport', $owner)) {
                return;
            }
            $response = Baha_Ecom_Api::import_native_order($payload);
            if (! self::owns('transport', $owner) || ! hash_equals(self::fingerprint(), (string) $fp)) {
                return;
            }
            $http = (int) ($response['status'] ?? 0);
            if ($http !== 200 || empty($response['body']['success'])) {
                $blocked = in_array($http, [400, 401, 403, 404, 409, 413, 422, 423], true);
                self::failure($key, $dirty, 'native_order_http_'.$http, $blocked, $fp, (int) $id);
                return;
            }
            $data = $response['body']['data'] ?? [];
            $canonical = filter_var($data['order_id'] ?? null, FILTER_VALIDATE_INT);
            if (! $canonical || $canonical < 1 || (string) ($data['external_order_id'] ?? '') !== (string) $id
                || ($data['operational_effects_suppressed'] ?? null) !== true
                || ! in_array($data['reason'] ?? '', ['imported', 'unchanged', 'canonical_details_preserved', 'stale_snapshot'], true)) {
                throw new RuntimeException('native_order_response_invalid');
            }
            if ($data['reason'] === 'stale_snapshot') {
                throw new RuntimeException('native_order_stale_requires_resolution');
            }
            if (! $payload['order']['mirrored'] && ! empty($data['local_edit_preserved'])) {
                throw new RuntimeException('native_order_local_edit_requires_resolution');
            }
            $fresh = wc_get_order((int) $id);
            if (! $fresh || Baha_Ecom_Woo_Order_Snapshot::build($fresh) !== $payload) {
                self::failure($key, $dirty, 'native_order_changed_during_transport', false, $fp, (int) $id);
                return;
            }
            $existing = $fresh->get_meta('_baha_laravel_order_id', true, 'edit');
            if ($existing !== '' && (string) $existing !== (string) $canonical) {
                throw new RuntimeException('native_order_link_requires_resolution');
            }
            if (! self::owns('transport', $owner) || ! hash_equals(self::fingerprint(), (string) $fp)) {
                return;
            }
            self::$saving_link = true;
            try {
                // Woo CRUD works with HPOS and legacy storage. No mirror marker
                // is added to a native order; no financial/status field changed.
                $fresh->update_meta_data('_baha_laravel_order_id', $canonical);
                $fresh->update_meta_data('_baha_native_import_connection', $fp);
                if (! $fresh->save()) {
                    throw new RuntimeException('native_order_link_write_failed');
                }
            } finally {
                self::$saving_link = false;
            }
            $linked = wc_get_order((int) $id);
            if (! $linked || (string) $linked->get_meta('_baha_laravel_order_id', true, 'edit') !== (string) $canonical
                || $linked->get_meta('_baha_native_import_connection', true, 'edit') !== $fp) {
                throw new RuntimeException('native_order_link_write_failed');
            }
            if (! self::owns('transport', $owner) || ! hash_equals(self::fingerprint(), (string) $fp)) {
                return;
            }
            if (! self::replace($key, $dirty, null)) {
                self::schedule(self::ORDER, [$fp, (int) $id]);
            }
            self::activity('import_acknowledged');
        } catch (Throwable $exception) {
            $code = preg_match('/^native_order_[a-z_]+$/D', $exception->getMessage())
                ? $exception->getMessage() : 'native_order_worker_failed';
            $transient = in_array($code, ['native_order_snapshot_changed', 'native_order_link_write_failed', 'native_order_worker_failed', 'native_order_read_failed', 'native_order_response_invalid'], true);
            if (is_array($dirty) && ($dirty['connection'] ?? '') === $fp && hash_equals(self::fingerprint(), (string) $fp) && self::owns('transport', $owner)) {
                self::failure($key, $dirty, $code, ! $transient, $fp, (int) $id);
            }
        } finally {
            self::unlock('transport', $owner);
        }
    }

    private static function failure($key, $dirty, $code, $blocked, $fp, $id)
    {
        $retry = $dirty;
        $retry['attempts'] = min(6, (int) ($dirty['attempts'] ?? 0) + 1);
        $retry['blocked'] = $blocked;
        $retry['code'] = $code;
        $retry['not_before'] = time() + min(900, 30 * 2 ** $retry['attempts']);
        self::replace($key, $dirty, $retry);
        self::activity($blocked ? 'blocked' : 'retrying', $code);
        if (! $blocked) {
            self::schedule(self::ORDER, [$fp, $id], $retry['not_before'] - time());
        }
    }

    private static function replace($name, array $expected, $replacement)
    {
        global $wpdb;
        $sql = $replacement === null
            ? $wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, maybe_serialize($expected))
            : $wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", maybe_serialize($replacement), $name, maybe_serialize($expected));
        $changed = (int) $wpdb->query($sql) === 1;
        wp_cache_delete($name, 'options');

        return $changed;
    }

    private static function lock($lane)
    {
        $key = 'baha_ecom_native_order_lock_'.$lane;
        $owner = ['token' => wp_generate_uuid4(), 'expires' => time() + 900];
        if (add_option($key, $owner, '', false)) {
            return $owner;
        }
        $previous = get_option($key, []);
        if (is_array($previous) && (int) ($previous['expires'] ?? 0) < time()
            && self::replace($key, $previous, null) && add_option($key, $owner, '', false)) {
            return $owner;
        }

        return null;
    }

    private static function owns($lane, $owner)
    {
        global $wpdb;

        return $owner['expires'] > time() && (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            'baha_ecom_native_order_lock_'.$lane, maybe_serialize($owner)
        )) === 1;
    }

    private static function unlock($lane, $owner)
    {
        self::replace('baha_ecom_native_order_lock_'.$lane, $owner, null);
    }

    private static function activity($status, $code = null)
    {
        update_option('baha_ecom_native_order_activity', ['status' => $status, 'code' => $code,
            'at' => time(), 'connection' => self::fingerprint()], false);
    }

    public static function health()
    {
        $state = get_option(self::STATE, []);
        $activity = get_option('baha_ecom_native_order_activity', []);
        if (($state['connection'] ?? '') !== self::fingerprint()) {
            $state = [];
        }
        if (($activity['connection'] ?? '') !== self::fingerprint()) {
            $activity = [];
        }

        global $wpdb;
        $prefix = $wpdb->esc_like(self::PREFIX).'%';
        $connection = '%'.$wpdb->esc_like('s:10:"connection";s:64:"'.self::fingerprint().'"').'%';
        $pending = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s", $prefix, $connection
        ));
        $blocked = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value LIKE %s AND option_value LIKE %s",
            $prefix, $connection, '%'.$wpdb->esc_like('s:7:"blocked";b:1').'%'
        ));

        return ['enabled' => self::available(), 'status' => ! self::available() ? 'disabled_or_unavailable'
            : ($blocked > 0 ? 'blocked' : ($pending > 0 ? 'pending' : ($activity['status'] ?? 'not_started'))),
            'pending_intents' => $pending, 'blocked_intents' => $blocked,
            'scan_page' => (int) ($state['page'] ?? 0), 'orders_enqueued' => (int) ($state['orders_enqueued'] ?? 0),
            'scan_enqueued_at' => $state['enqueued_at'] ?? null, 'last_activity_at' => $activity['at'] ?? null,
            'last_error_code' => $activity['code'] ?? null, 'history_only' => true,
            'full_sync_certified' => false];
    }

    public static function deactivate()
    {
        if (function_exists('as_unschedule_all_actions')) {
            foreach ([self::SCAN, self::ORDER, self::RECOVERY] as $hook) {
                as_unschedule_all_actions($hook, null, self::GROUP);
            }
        }
    }
}
