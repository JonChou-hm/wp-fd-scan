<?php
/**
 * Auto-Sync Manager - Sincronización automática de productos
 *
 * Detecta productos huérfanos después de reinstalar el plugin y los sincroniza
 * automáticamente o muestra un mensaje al usuario según la configuración.
 *
 * @package Neuroon_Search
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Auto_Sync_Manager {

    /**
     * Maximum pages to fetch from API (safety limit to prevent infinite loops)
     */
    const MAX_PAGES = 1000;

    /**
     * Hook name for async orphan detection
     */
    const ORPHAN_DETECTION_HOOK = 'neuroon_async_orphan_detection';

    const PRODUCT_SYNC_MANAGER_FILE = 'includes/product-sync-manager.php';

    /**
     * Check if auto-sync should run after verification
     * Now schedules async detection instead of running synchronously
     *
     * @deprecated 3.8.0 Use schedule_orphan_detection() for new implementations
     */
    public static function check_after_verification() {
        $verified = get_option('neuroon_verified', false);

        if (!$verified) {
            return; // Not verified yet
        }

        $already_checked = get_transient('neuroon_autosync_checked');
        if ($already_checked || self::is_detection_pending()) {
            return; // Already checked this session
        }

        set_transient('neuroon_autosync_checked', true, HOUR_IN_SECONDS);

        self::schedule_orphan_detection();
    }

    /**
     * Schedule async orphan detection (called after verification)
     * Runs detection in background using Action Scheduler or WP Cron
     */
    public static function schedule_orphan_detection() {
        if (!class_exists('Neuroon_Product_Sync_Manager')) {
            require_once NEUROON_PLUGIN_DIR . self::PRODUCT_SYNC_MANAGER_FILE;
        }
        if (Neuroon_Product_Sync_Manager::GEM_INACTIVE === Neuroon_Product_Sync_Manager::observe_gem_state()) {
            return;
        }

        if (self::is_detection_pending()) {
            neuroon_log('Neuroon: Orphan detection already pending, skipping schedule');
            return;
        }

        update_option('neuroon_orphan_detection_pending', true);
        update_option('neuroon_orphan_detection_started_at', time());

        if (function_exists('as_schedule_single_action')) {
            // Use Action Scheduler (WooCommerce) - preferred
            if (!as_next_scheduled_action(self::ORPHAN_DETECTION_HOOK)) {
                as_schedule_single_action(
                    time(),
                    self::ORPHAN_DETECTION_HOOK,
                    array(),
                    'neuroon-search'
                );
                neuroon_log('Neuroon: Scheduled async orphan detection via Action Scheduler');
            }
        } else {
            // Fallback to WP Cron
            if (!wp_next_scheduled(self::ORPHAN_DETECTION_HOOK)) {
                wp_schedule_single_event(time(), self::ORPHAN_DETECTION_HOOK);
                neuroon_log('Neuroon: Scheduled async orphan detection via WP Cron');
            }
        }
    }

    /**
     * Run async orphan detection (called by Action Scheduler/WP Cron)
     */
    public static function run_async_orphan_detection() {
        if (self::store_has_no_gem()) {
            delete_option('neuroon_orphan_detection_pending');

            return;
        }

        neuroon_log('Neuroon: Starting async orphan detection');

        // Acquire lock to prevent concurrent runs
        if (class_exists('Neuroon_Product_Sync_DB') && method_exists('Neuroon_Product_Sync_DB', 'acquire_process_lock')) {
            if (!Neuroon_Product_Sync_DB::acquire_process_lock('orphan_detection', Neuroon_Constants::LOCK_TIMEOUT_LONG)) {
                neuroon_log('Neuroon: Orphan detection skipped - lock held');
                return;
            }
        }

        try {
            // Run the actual detection
            self::check_after_verification_internal();

            delete_option('neuroon_orphan_detection_pending');
            update_option('neuroon_orphan_detection_completed_at', time());

            neuroon_log('Neuroon: Async orphan detection completed');
        } catch (\Throwable $e) {
            neuroon_log('Neuroon: Async orphan detection failed: ' . $e->getMessage());

            set_transient('neuroon_orphan_detection_result', array(
                'status' => 'error',
                'message' => $e->getMessage()
            ), HOUR_IN_SECONDS);

            delete_option('neuroon_orphan_detection_pending');
        } finally {
            if (class_exists('Neuroon_Product_Sync_DB') && method_exists('Neuroon_Product_Sync_DB', 'release_process_lock')) {
                Neuroon_Product_Sync_DB::release_process_lock('orphan_detection');
            }
        }
    }

    /**
     * Internal verification check (contains actual detection logic)
     */
    private static function check_after_verification_internal() {
        $autosync_enabled = get_option('neuroon_autosync_enabled', true);

        // Detect orphaned products
        $detection = self::detect_orphaned_products();

        if ($detection['total'] === 0) {
            set_transient('neuroon_orphan_detection_result', array(
                'status' => 'completed',
                'message' => __('No products found to sync.', 'neuroon-search'),
                'total' => 0,
                'detection' => $detection
            ), HOUR_IN_SECONDS);
            return;
        }

        if ($autosync_enabled) {
            // Run auto-sync
            self::run_auto_sync($detection);
        } else {
            // Show manual confirmation notice
            self::show_manual_confirmation_notice($detection);
        }

        set_transient('neuroon_orphan_detection_result', array(
            'status' => 'completed',
            'total' => $detection['total'],
            'in_both' => $detection['in_both'],
            'only_neuroon' => $detection['only_neuroon'],
            'only_wc' => $detection['only_wc'],
            'autosync_enabled' => $autosync_enabled
        ), HOUR_IN_SECONDS);
    }

    /**
     * Check if orphan detection is currently running
     *
     * @return bool
     */
    public static function is_detection_pending() {
        return (bool) get_option('neuroon_orphan_detection_pending', false);
    }

    /**
     * Get detection status for admin display
     *
     * @return array Status information
     */
    public static function get_detection_status() {
        $pending = self::is_detection_pending();
        $started_at = get_option('neuroon_orphan_detection_started_at', 0);
        $completed_at = get_option('neuroon_orphan_detection_completed_at', 0);
        $result = get_transient('neuroon_orphan_detection_result');

        return array(
            'pending' => $pending,
            'started_at' => $started_at,
            'completed_at' => $completed_at,
            'result' => $result ? $result : null,
            'timeout_exceeded' => $pending && $started_at && (time() - $started_at) > Neuroon_Constants::LOCK_TIMEOUT_LONG
        );
    }

    /**
     * Detect orphaned products (exist in both systems but no sync record)
     *
     * Logic:
     * - in_both: WC products that have externalId in Neuroon but no sync record (ORPHANED after reinstall)
     * - only_neuroon: Products created in Neuroon dashboard (no externalId)
     * - only_wc: WC products not in Neuroon at all
     *
     * @return array {
     *     'in_both': int,        // Products in WC and Neuroon (orphaned)
     *     'only_neuroon': int,   // Products only in Neuroon (native products)
     *     'only_wc': int,        // Products only in WooCommerce
     *     'total': int,         // Total products needing sync
     *     'neuroon_native_ids': array  // Neuroon internal IDs to import
     * }
     */
    public static function detect_orphaned_products() {
        $api_key = neuroon_get_api_key();
        $shop_id = get_option('neuroon_shop_id');

        $empty_result = array(
            'in_both' => 0,
            'only_neuroon' => 0,
            'only_wc' => 0,
            'total' => 0,
            'neuroon_native_ids' => array(),
        );

        if (!$api_key || !$shop_id) {
            $empty_result['error'] = 'No API key or shop ID';
            return $empty_result;
        }

        $neuroon_data = self::get_neuroon_product_ids($api_key, $shop_id);

        if (is_wp_error($neuroon_data)) {
            $empty_result['error'] = $neuroon_data->get_error_message();
            return $empty_result;
        }

        $neuroon_with_external = array_flip($neuroon_data['with_external_id']);
        $neuroon_without_external = $neuroon_data['without_external_id'];

        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $synced_map = array_flip($wpdb->get_col("SELECT product_id FROM {$wpdb->prefix}neuroon_product_sync"));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

        $in_both = 0;
        $only_wc = 0;
        $page = 0;
        $per_page = Neuroon_Constants::MAX_PER_PAGE;

        while (true) {
            $wc_batch = self::get_woocommerce_product_ids_paginated($page, $per_page);

            if (empty($wc_batch)) {
                break;
            }

            foreach ($wc_batch as $wc_id) {
                $exists_in_neuroon = isset($neuroon_with_external[(string) $wc_id]);
                $has_sync_record = isset($synced_map[$wc_id]);

                if ($exists_in_neuroon && !$has_sync_record) {
                    $in_both++;
                } elseif (!$exists_in_neuroon && !$has_sync_record) {
                    $only_wc++;
                }
            }

            if (count($wc_batch) < $per_page) {
                break;
            }
            $page++;
        }

        $only_neuroon = count($neuroon_without_external);

        return array(
            'in_both' => $in_both,
            'only_neuroon' => $only_neuroon,
            'only_wc' => $only_wc,
            'total' => $in_both + $only_neuroon + $only_wc,
            'neuroon_native_ids' => $neuroon_without_external,
        );
    }

    private static function get_woocommerce_product_ids_paginated($page = 0, $per_page = null) {
        if ($per_page === null) {
            $per_page = Neuroon_Constants::MAX_PER_PAGE;
        }
        global $wpdb;
        $offset = $page * $per_page;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts}
             WHERE post_type = 'product' AND post_status = 'publish'
             ORDER BY ID ASC
             LIMIT %d OFFSET %d",
            $per_page,
            $offset
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    private static function get_woocommerce_product_count() {
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->posts}
             WHERE post_type = 'product' AND post_status = 'publish'"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    public static function audit_remote_index() {
        $api_key = neuroon_get_api_key();
        $shop_id = get_option('neuroon_shop_id');

        if (!$api_key || !$shop_id) {
            return new WP_Error('not_configured', __('No API key or shop ID', 'neuroon-search'));
        }

        $remote = self::get_neuroon_product_ids($api_key, $shop_id);
        if (is_wp_error($remote)) {
            return $remote;
        }

        $external_ids = array();
        foreach ($remote['with_external_id'] as $raw_external_id) {
            $wc_id = self::base_external_id($raw_external_id);
            if ($wc_id > 0) {
                $external_ids[$wc_id] = $wc_id;
            }
        }
        $external_ids = array_values($external_ids);

        $post_rows = self::get_storefront_visibility_rows($external_ids);
        if (is_wp_error($post_rows)) {
            return $post_rows;
        }

        $stale_deleted_ids = array();
        $stale_hidden = array();
        $tracked_ok = 0;
        foreach ($external_ids as $wc_id) {
            if (!isset($post_rows[$wc_id])) {
                $stale_deleted_ids[] = $wc_id;
                continue;
            }
            $row = $post_rows[$wc_id];
            if (self::row_is_storefront_visible($row)) {
                $tracked_ok++;
            } else {
                $stale_hidden[] = array(
                    'id' => $wc_id,
                    'is_variation' => ('product_variation' === $row->post_type),
                    'parent_id' => (int) $row->post_parent,
                );
            }
        }

        return array(
            'remote_total' => count($remote['with_external_id']) + count($remote['without_external_id']),
            'native_count' => count($remote['without_external_id']),
            'tracked_ok' => $tracked_ok,
            'combinations_extra' => self::count_combination_extras($remote['with_external_id']),
            'stale_deleted_ids' => $stale_deleted_ids,
            'stale_hidden' => $stale_hidden,
        );
    }

    private static function count_combination_extras($raw_external_ids) {
        $combination_rows = 0;
        $base_ids = array();
        foreach ($raw_external_ids as $raw_external_id) {
            if (false === strpos((string) $raw_external_id, ':')) {
                continue;
            }
            $combination_rows++;
            $base_ids[self::base_external_id($raw_external_id)] = true;
        }

        return $combination_rows - count($base_ids);
    }

    private static function base_external_id($raw_external_id) {
        return (int) (explode(':', (string) $raw_external_id, 2)[0]);
    }

    private static function get_storefront_visibility_rows($post_ids) {
        global $wpdb;

        $rows = array();
        foreach (array_chunk($post_ids, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
            $wpdb->last_error = '';
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $results = $wpdb->get_results($wpdb->prepare(
                "SELECT p.ID, p.post_status, p.post_password, p.post_type, p.post_parent,
                        parent_p.ID AS parent_exists, parent_p.post_status AS parent_status,
                        parent_p.post_password AS parent_password
                 FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->posts} parent_p
                   ON p.post_type = 'product_variation' AND p.post_parent = parent_p.ID
                 WHERE p.ID IN ($placeholders)
                   AND p.post_type IN ('product', 'product_variation')",
                $chunk
            ));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,PluginCheck.Security.DirectDB.UnescapedDBParameter
            if (!empty($wpdb->last_error)) {
                return new WP_Error(
                    'visibility_query_failed',
                    __('Could not read product visibility from the database', 'neuroon-search'),
                    array('db_error' => $wpdb->last_error)
                );
            }

            foreach ($results as $row) {
                $rows[(int) $row->ID] = $row;
            }
        }

        return $rows;
    }

    private static function row_is_storefront_visible($row) {
        if ('publish' !== $row->post_status || '' !== (string) $row->post_password) {
            return false;
        }
        if ('product_variation' !== $row->post_type) {
            return true;
        }
        return !empty($row->parent_exists)
            && 'publish' === $row->parent_status
            && '' === (string) $row->parent_password;
    }

    public static function should_hold_stale_removal($stale_total, $remote_total) {
        if ($remote_total <= 0 || ($stale_total * 5) <= $remote_total) {
            return false;
        }
        if ($stale_total < 3) {
            return false;
        }
        return $stale_total > 25 || ($stale_total * 2) >= $remote_total;
    }

    public static function reconcile_remote_index() {
        $audit = self::audit_remote_index();
        if (is_wp_error($audit)) {
            neuroon_log('Neuroon: Remote index audit failed: ' . $audit->get_error_message());
            return $audit;
        }

        $stale_total = count($audit['stale_deleted_ids']) + count($audit['stale_hidden']);
        $queued = 0;
        $held = 0;

        if ($stale_total > 0 && apply_filters('neuroon_auto_remove_stale_remote', true)) {
            if (self::should_hold_stale_removal($stale_total, $audit['remote_total'])) {
                $held = $stale_total;
            } else {
                foreach (array_slice($audit['stale_deleted_ids'], 0, 500) as $wc_id) {
                    Neuroon_Product_Sync_DB::upsert_product($wc_id, 'PENDING_DELETE');
                    $queued++;
                }
                foreach (array_slice($audit['stale_hidden'], 0, 500) as $hidden) {
                    if ($hidden['is_variation']) {
                        Neuroon_Product_Sync_DB::upsert_product_with_parent($hidden['id'], 'PENDING_DELETE', $hidden['parent_id'], true);
                    } else {
                        Neuroon_Product_Sync_DB::upsert_product($hidden['id'], 'PENDING_DELETE');
                    }
                    $queued++;
                }
            }
        }

        update_option('neuroon_remote_audit_last', array(
            'audited_at' => gmdate('Y-m-d H:i:s'),
            'remote_total' => $audit['remote_total'],
            'native_count' => $audit['native_count'],
            'tracked_ok' => $audit['tracked_ok'],
            'combinations_extra' => $audit['combinations_extra'],
            'stale_deleted' => count($audit['stale_deleted_ids']),
            'stale_hidden' => count($audit['stale_hidden']),
            'queued' => $queued,
            'held' => $held,
        ), false);

        if (($held > 0 || $queued > 0) && file_exists(NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-logger.php')) {
            require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-logger.php';
            if ($held > 0) {
                /* translators: %d: number of stale remote items still in the Neuroon index */
                $held_msg = __('Remote audit held: %d stale items exceed the safety threshold. Nothing was removed.', 'neuroon-search');
                Neuroon_Activity_Logger::log(
                    'remote_index_audited',
                    sprintf($held_msg, $held),
                    array('held' => $held, 'mensaje_autogenerado' => true),
                    'warning'
                );
            } else {
                /* translators: 1: number of deleted-product ghosts queued for removal, 2: number of hidden products queued for removal */
                $audit_msg = __('Remote index audited: %1$d deleted-product ghosts and %2$d hidden products queued for removal from Neuroon', 'neuroon-search');
                Neuroon_Activity_Logger::log(
                    'remote_index_audited',
                    sprintf($audit_msg, count($audit['stale_deleted_ids']), count($audit['stale_hidden'])),
                    array(
                        'stale_deleted' => count($audit['stale_deleted_ids']),
                        'stale_hidden' => count($audit['stale_hidden']),
                        'mensaje_autogenerado' => true,
                    ),
                    ($queued * 5) > $audit['remote_total'] ? 'warning' : 'info'
                );
            }
        }

        if ($queued > 0 && class_exists('Neuroon_Product_Sync_Manager')) {
            Neuroon_Product_Sync_Manager::process_pending_deletions();
        }

        return array(
            'audit' => $audit,
            'queued' => $queued,
            'held' => $held,
        );
    }

    /**
     * Get all Neuroon product IDs (paginated fetch)
     *
     * Returns array with two types of products:
     * - Products with externalId: synced from WooCommerce (identified by WC Product ID)
     * - Products without externalId: created in Neuroon (identified by Neuroon internal ID)
     *
     * @param string $api_key API key
     * @param string $shop_id Shop ID
     * @return array|WP_Error Array of product info or error
     *   Format: [
     *     'with_external_id' => ['123', '456'],  // externalId (WC Product IDs)
     *     'without_external_id' => ['uuid-1', 'uuid-2'],  // Neuroon internal IDs
     *   ]
     */
    private static function get_neuroon_product_ids($api_key, $shop_id) {
        $endpoint = neuroon_get_api_url() . '/plugin/shops/' . rawurlencode($shop_id) . '/products';

        $products_with_external_id = array();
        $products_without_external_id = array();
        $page = 0;
        $size = 100;

        while ($page < self::MAX_PAGES) {
            $url = add_query_arg(array('page' => $page, 'size' => $size), $endpoint);

            $response = Neuroon_Rate_Limit_Handler::request(
                $url,
                array(
                    'method' => 'GET',
                    'headers' => array(
                        'X-Shop-API-Key' => $api_key,
                        'Origin' => get_site_url(),
                        'Accept' => 'application/json',
                    ),
                    'timeout' => 30,
                ),
                'products-list'
            );

            if (is_wp_error($response)) {
                return $response;
            }

            $status_code = wp_remote_retrieve_response_code($response);
            if ($status_code !== 200) {
                /* translators: %d: HTTP status code returned by the API */
                return new WP_Error('api_error', sprintf( esc_html__('API returned code %d', 'neuroon-search'), $status_code));
            }

            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            if (!is_array($data)) {
                break;
            }

            if (isset($data['products']) && is_array($data['products'])) {
                $products = $data['products'];
            } elseif (isset($data['content']) && is_array($data['content'])) {
                $products = $data['content'];
            } else {
                $products = $data;
            }
            $has_more = isset($data['totalPages']) ? ($page + 1) < $data['totalPages'] : (count($products) >= $size);

            foreach ($products as $product) {
                if (isset($product['externalId']) && !empty($product['externalId'])) {
                    $products_with_external_id[] = $product['externalId'];
                } elseif (isset($product['id'])) {
                    $products_without_external_id[] = $product['id'];
                }
            }

            if (!$has_more) {
                break;
            }

            $page++;
        }

        return array(
            'with_external_id' => $products_with_external_id,
            'without_external_id' => $products_without_external_id,
        );
    }

    /**
     * Run automatic synchronization
     *
     * @param array $detection Detection results
     */
    private static function run_auto_sync($detection) {
        $api_key = neuroon_get_api_key();
        $shop_id = get_option('neuroon_shop_id');

        $results = array(
            'reconnected' => 0,
            'imported' => 0,
            'synced' => 0,
            'errors' => array()
        );

        if ($detection['in_both'] > 0 || $detection['only_wc'] > 0) {
            $batch_results = self::process_wc_products_batched($api_key, $shop_id);
            $results['reconnected'] = $batch_results['reconnected'];
            $results['synced'] = $batch_results['synced'];
            $results['errors'] = array_merge($results['errors'], $batch_results['errors']);
        }

        if ($detection['only_neuroon'] > 0 && !empty($detection['neuroon_native_ids'])) {
            if (class_exists('Neuroon_Product_Importer')) {
                $import_result = Neuroon_Product_Importer::import_batch(
                    $detection['neuroon_native_ids'],
                    $api_key,
                    $shop_id
                );
                $results['imported'] = $import_result['imported'];
                $results['errors'] = array_merge($results['errors'], $import_result['errors']);
            }
        }

        if (!self::has_something_to_report($results)) {
            return;
        }

        $message = sprintf(
            /* translators: %1$d: count of reconnected products, %2$d: count of imported products, %3$d: count of synced products */
            __('Synchronization complete! %1$d products reconnected, %2$d imported, %3$d synced.', 'neuroon-search'),
            $results['reconnected'],
            $results['imported'],
            $results['synced']
        );

        if (!empty($results['errors'])) {
            $error_count = count($results['errors']);
            $message .= ' ' . sprintf(
                /* translators: %d: number of errors */
                _n('(%d error)', '(%d errors)', $error_count, 'neuroon-search'),
                $error_count
            );
        }

        self::publish_sync_notice($results['errors'], $message);
    }

    public static function has_something_to_report(array $results) {
        $counted = (int) $results['reconnected'] + (int) $results['imported'] + (int) $results['synced'];

        return $counted > 0 || !empty($results['errors']);
    }

    public static function publish_sync_notice(array $errors, $message) {
        set_transient('neuroon_admin_notice', array(
            'type' => self::sync_notice_type($errors),
            'message' => $message
        ), Neuroon_Constants::ADMIN_NOTICE_DURATION);
    }

    private static function sync_notice_type(array $errors) {
        return empty($errors) ? 'success' : 'warning';
    }

    private static function store_has_no_gem() {
        if (!class_exists('Neuroon_Product_Sync_Manager')) {
            require_once NEUROON_PLUGIN_DIR . self::PRODUCT_SYNC_MANAGER_FILE;
        }

        return Neuroon_Product_Sync_Manager::store_lacks_gem();
    }

    private static function process_wc_products_batched($api_key, $shop_id) {
        $neuroon_data = self::get_neuroon_product_ids($api_key, $shop_id);

        if (is_wp_error($neuroon_data)) {
            return array('reconnected' => 0, 'synced' => 0, 'errors' => array($neuroon_data->get_error_message()));
        }

        $neuroon_with_external = array_flip($neuroon_data['with_external_id']);

        global $wpdb;
        $table_name = $wpdb->prefix . 'neuroon_product_sync';
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $synced_map = array_flip($wpdb->get_col("SELECT product_id FROM {$wpdb->prefix}neuroon_product_sync"));
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $reconnected = 0;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- internal table/state, validated input
        $to_sync = array();
        $page = 0;
        $per_page = Neuroon_Constants::MAX_PER_PAGE;

        while (true) {
            $wc_batch = self::get_woocommerce_product_ids_paginated($page, $per_page);

            if (empty($wc_batch)) {
                break;
            }

            foreach ($wc_batch as $wc_id) {
                $exists_in_neuroon = isset($neuroon_with_external[(string) $wc_id]);
                $has_sync_record = isset($synced_map[$wc_id]);

                if ($exists_in_neuroon && !$has_sync_record) {
                    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
                    $inserted = $wpdb->insert(
                        $table_name,
                        array(
                            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- internal table/state, validated input
                            'product_id' => $wc_id,
                            'status' => 'SYNCED',
                            'last_synced_at' => gmdate('Y-m-d H:i:s'),
                            'last_modified_at' => gmdate('Y-m-d H:i:s'),
                            'created_at' => gmdate('Y-m-d H:i:s')
                        ),
                        array('%d', '%s', '%s', '%s', '%s')
                    );
                    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
                    if ($inserted !== false) {
                        $reconnected++;
                        $synced_map[$wc_id] = true;
                    }
                } elseif (!$exists_in_neuroon && !$has_sync_record) {
                    $to_sync[] = $wc_id;
                }
            }

            if (count($wc_batch) < $per_page) {
                break;
            }
            $page++;
        }

        $sync_result = array('synced' => 0, 'errors' => array());
        if (!empty($to_sync)) {
            $sync_result = self::sync_wc_products_to_neuroon($to_sync, $api_key, $shop_id);
        }

        return array(
            'reconnected' => $reconnected,
            'synced' => $sync_result['synced'],
            'errors' => $sync_result['errors']
        );
    }

    /**
     * Show manual confirmation notice
     *
     * @param array $detection Detection results
     */
    private static function show_manual_confirmation_notice($detection) {
        $message = sprintf(
            /* translators: 1: total products needing sync, 2: products to reconnect, 3: products to import from Neuroon, 4: products to send to Neuroon, 5: URL to sync all, 6: URL to review manually */
            __('<strong>Products Found</strong><br><br>We found %1$d products that need synchronization:<br>• %2$d products you already had (reconnect)<br>• %3$d new products in Neuroon (import)<br>• %4$d new products in WooCommerce (send)<br><br><a href="%5$s" class="neuroon-btn-v2 neuroon-btn-v2--primary">Sync All</a> <a href="%6$s" class="neuroon-btn-v2 neuroon-btn-v2--secondary">Review Manually</a>', 'neuroon-search'),
            $detection['total'],
            $detection['in_both'],
            $detection['only_neuroon'],
            $detection['only_wc'],
            wp_nonce_url(admin_url('admin-post.php?action=neuroon_sync_all'), 'neuroon_sync_all'),
            esc_url(admin_url('admin.php?page=neuroon-search&tab=products'))
        );

        set_transient('neuroon_admin_notice', array(
            'type' => 'info',
            'message' => $message
        ), 3600); // 1 hour
    }

    /**
     * Sync WooCommerce products to Neuroon
     *
     * @param array $wc_product_ids WooCommerce product IDs
     * @param string $api_key API key
     * @param string $shop_id Shop ID
     * @return array {
     *     'synced': int,
     *     'errors': array
     * }
     */
    private static function sync_wc_products_to_neuroon($wc_product_ids, $api_key, $shop_id) {
        // Use existing sync manager
        if (!class_exists('Neuroon_Product_Sync_Manager')) {
            require_once NEUROON_PLUGIN_DIR . self::PRODUCT_SYNC_MANAGER_FILE;
        }

        if (empty($wc_product_ids)) {
            return array('synced' => 0, 'errors' => array());
        }

        Neuroon_Product_Sync_Manager::queue_products($wc_product_ids);

        // Process the pending products
        $stats = Neuroon_Product_Sync_Manager::sync_pending_products(10);

        $errors = array();
        if (!empty($stats['errors'])) {
            foreach ($stats['errors'] as $error) {
                if (isset($error['errors'])) {
                    foreach ($error['errors'] as $e) {
                        $errors[] = array(
                            'product_id' => isset($e['externalId']) ? $e['externalId'] : 'unknown',
                            'message' => isset($e['error']) ? $e['error'] : __('Unknown error', 'neuroon-search')
                        );
                    }
                } elseif (isset($error['error'])) {
                    $errors[] = array(
                        'product_id' => 'batch',
                        'message' => $error['error']
                    );
                }
            }
        }

        return array(
            'synced' => $stats['products_synced'],
            'errors' => $errors
        );
    }
}

add_action(Neuroon_Auto_Sync_Manager::ORPHAN_DETECTION_HOOK, array('Neuroon_Auto_Sync_Manager', 'run_async_orphan_detection'));
