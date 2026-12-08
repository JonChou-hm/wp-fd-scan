<?php
/**
 * Product Sync AJAX Handlers
 *
 * @package Neuroon_Search
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

require_once NEUROON_PLUGIN_DIR . 'includes/functions-ui.php';
require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-db.php';
require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-manager.php';
require_once NEUROON_PLUGIN_DIR . 'includes/drift/class-neuroon-drift-detector-facade.php';

class Neuroon_Product_Sync_Ajax {

    /**
     * Get drift detector facade instance (lazy initialization).
     *
     * @return Neuroon_Drift_Detector_Facade|WP_Error Facade instance or WP_Error if not configured
     */
    private static function get_drift_detector() {
        $api_key = neuroon_get_api_key();
        $shop_id = get_option('neuroon_shop_id', '');
        $verified = get_option('neuroon_verified', false);

        if (empty($api_key) || empty($shop_id) || !$verified) {
            return new WP_Error('not_configured', __('Store not connected. Please verify your API Key in Settings.', 'neuroon-search'));
        }

        return new Neuroon_Drift_Detector_Facade($shop_id, $api_key);
    }

    /**
     * Register AJAX actions
     */
    public static function register_actions() {
        // Unified sync endpoint (replaces queue_products, process_batch, get_failed_products)
        add_action('wp_ajax_neuroon_unified_sync', array(__CLASS__, 'unified_sync'));

        add_action('wp_ajax_neuroon_get_ghost_list', array(__CLASS__, 'get_ghost_list'));
        add_action('wp_ajax_neuroon_get_unpublished_list', array(__CLASS__, 'get_unpublished_list'));

        // Get sync stats (for refreshing stats cards)
        add_action('wp_ajax_neuroon_get_sync_stats', array(__CLASS__, 'get_sync_stats'));

        add_action('wp_ajax_neuroon_get_shop_info', array(__CLASS__, 'get_shop_info_ajax'));


        // Manual drift check (background task - sets has_changes flag)
        add_action('wp_ajax_neuroon_manual_drift_check', array(__CLASS__, 'manual_drift_check'));


        // Resolve conflict: Keep WooCommerce (sync to Neuroon)
        add_action('wp_ajax_neuroon_resolve_keep_wc', array(__CLASS__, 'resolve_keep_wc'));

        // Get all product IDs with changes
        add_action('wp_ajax_neuroon_get_products_with_changes', array(__CLASS__, 'get_products_with_changes'));


        // View description from Neuroon API (read-only)
        add_action('wp_ajax_neuroon_view_description', array(__CLASS__, 'view_description'));

        add_action('wp_ajax_neuroon_get_diff', array(__CLASS__, 'get_product_diff'));

        add_action('wp_ajax_neuroon_reconcile_products', array(__CLASS__, 'reconcile_batch'));

        add_action('wp_ajax_neuroon_save_reconciliation_done', array(__CLASS__, 'save_reconciliation_done'));

        add_action('wp_ajax_neuroon_dismiss_reconciliation', array(__CLASS__, 'discard_reconciliation'));

        // Check reconciliation status (async verification on page load)
        add_action('wp_ajax_neuroon_check_reconciliation_status', array(__CLASS__, 'check_reconciliation_status'));

        // Check orphan detection status (v3.8.0 - async polling)
        add_action('wp_ajax_neuroon_check_detection_status', array(__CLASS__, 'check_detection_status'));

        // Dismiss orphan detection notice (v4.2.1 - clear transient on dismiss)
        add_action('wp_ajax_neuroon_dismiss_detection_notice', array(__CLASS__, 'dismiss_detection_notice'));

        // Cancel sync in progress
        add_action('wp_ajax_neuroon_cancel_sync', array(__CLASS__, 'cancel_sync'));

        add_action('wp_ajax_neuroon_retry_errors', array(__CLASS__, 'retry_errors'));
        add_action('wp_ajax_neuroon_get_error_details', array(__CLASS__, 'get_error_details'));

    }

    /**
     * Cancel sync in progress
     * Reverts products in SYNCING state back to PENDING
     */
    public static function cancel_sync() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        global $wpdb;
        $table_name = $wpdb->prefix . Neuroon_Product_Sync_DB::TABLE_NAME;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $reverted = $wpdb->query(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- internal table/state, validated input
                "UPDATE {$table_name} SET status = %s WHERE status = %s",
                'PENDING',
                'SYNCING'
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        neuroon_log(sprintf('Neuroon: Sync cancelled by user. Reverted %d products from SYNCING to PENDING.', $reverted));

        wp_send_json_success(array(
            'reverted' => (int) $reverted,
            'message' => sprintf(
                /* translators: %d: number of products reverted from SYNCING to PENDING */
                __('Sync cancelled. %d products reverted to pending.', 'neuroon-search'),
                $reverted
            )
        ));
    }

    /**
     * Get sync stats (for stats cards refresh)
     */
    public static function get_sync_stats() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        try {
            $stats = Neuroon_Product_Sync_DB::get_sync_stats();

            wp_send_json_success(self::sync_stats_payload($stats));
        } catch (Exception $e) {
            neuroon_log('Neuroon: get_sync_stats error - ' . $e->getMessage());
            wp_send_json_error(array('message' => __('Could not load statistics. Please refresh the page.', 'neuroon-search')));
        }
    }

    public static function sync_stats_payload(array $stats) {
        return array(
            'total' => $stats['total'],
            'synced' => $stats['sent'],
            'syncing' => $stats['syncing'],
            'error' => $stats['error'],
            'has_changes' => $stats['has_changes'],
            'resending' => $stats['queued_ever_sent'],
            'resending_note' => Neuroon_Sync_Stats::resending_note($stats['queued_ever_sent']),
            'pending' => $stats['pending'],
            'processing' => $stats['processing'],
            'failed' => $stats['failed']
        );
    }

    /**
     * Get shop info (for quota refresh)
     */
    public static function get_shop_info_ajax() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        try {
            $shop_info = Neuroon_Product_Sync_Manager::get_shop_info(true);

            if (is_wp_error($shop_info)) {
                wp_send_json_error(array('message' => $shop_info->get_error_message()));
                return;
            }

            wp_send_json_success(array(
                'productsCount' => isset($shop_info['productsCount']) ? $shop_info['productsCount'] : 0,
                'maxProducts' => isset($shop_info['maxProducts']) ? $shop_info['maxProducts'] : 0,
                'remainingProducts' => isset($shop_info['remainingProducts']) ? $shop_info['remainingProducts'] : 0,
                'plan' => !empty($shop_info['subscriptionPlanDisplayName']) ? $shop_info['subscriptionPlanDisplayName'] : (!empty($shop_info['subscriptionPlan']) ? $shop_info['subscriptionPlan'] : __('Unknown', 'neuroon-search')),
                'isUnlimited' => isset($shop_info['maxProducts']) && $shop_info['maxProducts'] === -1
            ));
        } catch (Exception $e) {
            neuroon_log('Neuroon: get_shop_info error - ' . $e->getMessage());
            wp_send_json_error(array('message' => __('Could not retrieve your shop settings. Check your connection and try refreshing the page.', 'neuroon-search')));
        }
    }

    /**
     * Manual drift check (for dashboard widget button)
     */
    public static function manual_drift_check() {
        check_ajax_referer('neuroon_manual_drift_check', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'neuroon-search')
            ));
        }

        if (!class_exists('Neuroon_Cron_Manager')) {
            wp_send_json_error(array(
                'message' => __('Cron Manager not available', 'neuroon-search')
            ));
            return;
        }

        $result = Neuroon_Cron_Manager::run_manual_drift_detection();

        if ($result['success']) {
            wp_send_json_success(array(
                'message' => $result['message'],
                'stats' => $result['stats']
            ));
        } else {
            wp_send_json_error(array(
                'message' => $result['message']
            ));
        }
    }

    public static function get_ghost_list() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        $page = isset($_POST['page']) ? max(1, absint(wp_unslash($_POST['page']))) : 1;
        $per_page = isset($_POST['per_page']) ? max(1, min(100, absint(wp_unslash($_POST['per_page'])))) : 25;
        $offset = ($page - 1) * $per_page;

        $total = count((array) Neuroon_Product_Sync_DB::get_ghost_product_ids(5000));
        $details = Neuroon_Product_Sync_DB::get_ghost_product_details($per_page, $offset);

        $rows = array();
        foreach ((array) $details as $row) {
            $rows[] = array(
                'product_id'      => (int) $row->product_id,
                'is_variation'    => (int) $row->is_variation,
                'parent_product_id' => $row->parent_product_id ? (int) $row->parent_product_id : null,
                'status'          => (string) $row->status,
                'last_synced_at'  => $row->last_synced_at ? neuroon_fecha_absoluta_desde_utc($row->last_synced_at) : null,
            );
        }

        wp_send_json_success(array(
            'rows'        => $rows,
            'page'        => $page,
            'per_page'    => $per_page,
            'total'       => $total,
            'total_pages' => max(1, (int) ceil($total / $per_page)),
        ));
    }

    public static function get_unpublished_list() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        $page = isset($_POST['page']) ? max(1, absint(wp_unslash($_POST['page']))) : 1;
        $per_page = isset($_POST['per_page']) ? max(1, min(100, absint(wp_unslash($_POST['per_page'])))) : 25;
        $offset = ($page - 1) * $per_page;

        $total = Neuroon_Product_Sync_DB::get_unpublished_indexed_count();
        $details = Neuroon_Product_Sync_DB::get_unpublished_indexed_details($per_page, $offset);

        $rows = array();
        foreach ((array) $details as $row) {
            $is_variation = !empty($row->is_variation);
            $blocking_status = $row->post_status !== 'publish'
                ? (string) $row->post_status
                : (string) (isset($row->parent_post_status) && $row->parent_post_status ? $row->parent_post_status : $row->post_status);
            $status_object = get_post_status_object($blocking_status);
            $edit_target = ($is_variation && !empty($row->parent_product_id)) ? (int) $row->parent_product_id : (int) $row->product_id;
            $rows[] = array(
                'product_id'    => (int) $row->product_id,
                'post_title'    => (string) ($row->post_title ?: ('#' . $row->product_id)),
                'edit_url'      => get_edit_post_link($edit_target, 'raw'),
                'post_status'   => $blocking_status,
                'status_label'  => ($status_object && !empty($status_object->label)) ? (string) $status_object->label : $blocking_status,
                'is_variation'  => $is_variation,
                'last_synced_at' => $row->last_synced_at ? neuroon_fecha_absoluta_desde_utc($row->last_synced_at) : null,
            );
        }

        wp_send_json_success(array(
            'rows'        => $rows,
            'page'        => $page,
            'per_page'    => $per_page,
            'total'       => (int) $total,
            'total_pages' => max(1, (int) ceil($total / $per_page)),
        ));
    }

    /**
     * Unified sync endpoint - replaces multiple sync endpoints
     * Supports 4 sync modes: all, changes, errors, selected
     */
    public static function unified_sync() {
        try {
            self::unified_sync_internal();
        } catch (\Throwable $e) {
            // Always log the full trace server-side for diagnostics.
            neuroon_log(sprintf(
                'Neuroon unified_sync FATAL: %s at %s:%d | Trace: %s',
                $e->getMessage(),
                $e->getFile(),
                $e->getLine(),
                $e->getTraceAsString()
            ));

            // Production: send only a generic message + the exception
            // class. Never leak server file paths, line numbers, or
            // stack traces to the browser. The Activity Log + WP debug
            // log still has full diagnostics for admins.
            //
            // Debug only (WP_DEBUG=true): include the previous-rich
            // payload so developers can troubleshoot locally without
            // tailing the log.
            $is_debug = defined('WP_DEBUG') && WP_DEBUG;
            $payload = array(
                'message' => __('A sync request failed. Please try again. If the problem persists, check the WP debug log.', 'neuroon-search'),
                'type'    => get_class($e),
            );
            if ($is_debug) {
                $payload['debug_message'] = $e->getMessage();
                $payload['debug_file']    = basename($e->getFile());
                $payload['debug_line']    = $e->getLine();
                $payload['debug_trace']   = array_slice(explode("\n", $e->getTraceAsString()), 0, 8);
            }
            wp_send_json_error($payload, 500);
        }
    }

    /**
     * Per-user transient that remembers the IDs of the "Send selected"
     * operation in progress, so the subsequent process_batch chain calls
     * only drain that subset. TTL 10 minutes — longer than any realistic
     * batch sync sequence.
     */
    public static function search_not_active_message() {
        return __('Search is not active on this store yet. Activate it to send products.', 'neuroon-search');
    }

    private static function refuse_send_without_gem($mode) {
        if (in_array($mode, array('ghost_cleanup', 'unpublished_remove'), true) || !Neuroon_Product_Sync_Manager::store_lacks_gem()) {
            return;
        }

        if ('process_batch' === $mode) {
            wp_send_json_success(array(
                'synced' => 0,
                'successful' => 0,
                'indexed' => 0,
                'updated' => 0,
                'errors' => 0,
                'failed' => 0,
                'skipped' => 0,
                'recovered' => 0,
                'deleted' => 0,
                'hasMore' => false,
                'notFitting' => 0,
                'notFittingMeasured' => true,
                'message' => self::search_not_active_message(),
                'stats' => array()
            ));
        }

        wp_send_json_error(array(
            'message' => self::search_not_active_message(),
            'type' => 'search_not_active',
        ));
    }

    private static function pending_selection_key() {
        return 'neuroon_sync_selection_' . get_current_user_id();
    }

    private static function set_pending_selection($ids) {
        if (!is_array($ids) || empty($ids)) {
            self::clear_pending_selection();
            return;
        }
        set_transient(self::pending_selection_key(), array_map('intval', $ids), 10 * MINUTE_IN_SECONDS);
    }

    private static function get_pending_selection() {
        $val = get_transient(self::pending_selection_key());
        return (is_array($val) && !empty($val)) ? $val : null;
    }

    private static function clear_pending_selection() {
        delete_transient(self::pending_selection_key());
    }

    private static function unified_sync_internal() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        // Safety check: WooCommerce must be active
        if (!function_exists('wc_get_product')) {
            wp_send_json_error(array('message' => __('WooCommerce is not active', 'neuroon-search')));
        }

        $raw_mode = isset($_POST['sync_action']) ? sanitize_text_field(wp_unslash($_POST['sync_action'])) : '';
        if (empty($raw_mode)) {
            $raw_mode = isset($_POST['mode']) ? sanitize_text_field(wp_unslash($_POST['mode'])) : 'selected';
        }

        $mode_map = array(
            'sync_all' => 'all',
            'sync_changes' => 'changes',
            'sync_selected' => 'selected',
            'sync_errors' => 'errors',
            'process_batch' => 'process_batch',
        );
        $mode = isset($mode_map[$raw_mode]) ? $mode_map[$raw_mode] : $raw_mode;
        self::refuse_send_without_gem($mode);

        $product_ids = isset($_POST['product_ids']) ? array_map('intval', wp_unslash($_POST['product_ids'])) : array();

        try {
            if ($mode === 'ghost_cleanup') {
                $explicit_ids = isset($_POST['ghost_ids'])
                    ? array_values(array_filter(array_map('absint', (array) wp_unslash($_POST['ghost_ids']))))
                    : array();

                $candidates = !empty($explicit_ids)
                    ? array_intersect($explicit_ids, (array) Neuroon_Product_Sync_DB::get_ghost_product_ids(500))
                    : (array) Neuroon_Product_Sync_DB::get_ghost_product_ids(500);

                $marked = 0;
                foreach ($candidates as $ghost_id) {
                    if (Neuroon_Product_Sync_DB::update_status((int) $ghost_id, 'PENDING_DELETE')) {
                        $marked++;
                    }
                }
                delete_transient('neuroon_ghost_check_done');
                /* translators: %d: number of ghost products marked for deletion */
                $neuroon_ghost_done_msg = _n(
                    '%d product deleted successfully.',
                    '%d products deleted successfully.',
                    $marked,
                    'neuroon-search'
                );
                wp_send_json_success(array(
                    'marked' => $marked,
                    'message' => sprintf(esc_html($neuroon_ghost_done_msg), $marked),
                ));
                return;
            }

            if ($mode === 'unpublished_remove') {
                $explicit_ids = isset($_POST['unpublished_ids'])
                    ? array_values(array_filter(array_map('absint', (array) wp_unslash($_POST['unpublished_ids']))))
                    : array();

                $marked = 0;
                if (!empty($explicit_ids)) {
                    $valid = Neuroon_Product_Sync_DB::filter_unpublished_synced_ids($explicit_ids);
                    foreach ($valid as $unp_id) {
                        if (Neuroon_Product_Sync_DB::update_status((int) $unp_id, 'PENDING_DELETE')) {
                            $marked++;
                        }
                    }
                }

                /* translators: %d: number of unpublished products removed from Neuroon */
                $neuroon_unpublished_done_msg = _n(
                    '%d product removed from Neuroon successfully.',
                    '%d products removed from Neuroon successfully.',
                    $marked,
                    'neuroon-search'
                );
                wp_send_json_success(array(
                    'marked' => $marked,
                    'message' => sprintf(esc_html($neuroon_unpublished_done_msg), $marked),
                ));
                return;
            }

            if ($mode === 'process_batch') {
                // If the user is in the middle of a "selected" run, the
                // initial sync_selected handler stored the selection in a
                // user-scoped transient. Subsequent process_batch
                // continuations must keep respecting that selection —
                // otherwise the queue drainer picks up other PENDING rows
                // (autosync leftovers, drift detection, post_save hooks)
                // that the user never selected.
                $continuation_ids = self::get_pending_selection();
                $stats = Neuroon_Product_Sync_Manager::sync_pending_products(1, true, $continuation_ids);
                // Clean up the transient when the selected queue is drained
                // (no more matching IDs in PENDING/SYNCING).
                if (is_array($continuation_ids) && !empty($continuation_ids)) {
                    $still_queued = Neuroon_Product_Sync_DB::count_selection_in_progress($continuation_ids);
                    if ($still_queued === 0) {
                        self::clear_pending_selection();
                    }
                }
                $message = self::format_sync_message('all', $stats);

                // hasMore must reflect the SELECTION when the user opted
                // into mode=selected — otherwise the JS chain re-queues
                // OTHER PENDING rows the user never selected.
                if (is_array($continuation_ids) && !empty($continuation_ids)) {
                    $syncing_count = Neuroon_Product_Sync_DB::count_selection_by_status($continuation_ids, 'SYNCING');
                    $pending_count = Neuroon_Product_Sync_DB::count_selection_by_status($continuation_ids, 'PENDING');
                    $processing_count = Neuroon_Product_Sync_DB::count_selection_by_status($continuation_ids, 'PROCESSING');
                } else {
                    $syncing_count = Neuroon_Product_Sync_DB::count_by_status('SYNCING');
                    $pending_count = Neuroon_Product_Sync_DB::count_by_status('PENDING');
                    $processing_count = Neuroon_Product_Sync_DB::count_by_status('PROCESSING');
                }

                wp_send_json_success(array(
                    'synced' => $stats['products_synced'],
                    'successful' => $stats['products_synced'],
                    'indexed' => $stats['products_indexed'],
                    'updated' => $stats['products_updated'],
                    'errors' => $stats['products_failed'],
                    'failed' => $stats['products_failed'],
                    'skipped' => $stats['products_skipped'],
                    'recovered' => isset($stats['products_recovered']) ? $stats['products_recovered'] : 0,
                    'deleted' => 0,
                    'hasMore' => ($syncing_count + $pending_count + $processing_count) > 0,
                    'notFitting' => $stats['products_not_fitting'],
                    'notFittingMeasured' => $stats['not_fitting_measured'],
                    'message' => $message,
                    'stats' => $stats
                ));
                return;
            }

            $products_to_sync = array();

            switch ($mode) {
                case 'all':
                    global $wpdb;
                    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                    $all_products = $wpdb->get_col(
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- internal table/state, validated input
                        $wpdb->prepare(
                            "SELECT ID FROM {$wpdb->posts} WHERE post_status = %s AND post_type IN (%s, %s) ORDER BY ID ASC",
                            'publish',
                            'product',
                            'product_variation'
                        )
                    );
                    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                    $products_to_sync = array_map('intval', $all_products);
                    break;

                case 'changes':
                    $products_to_sync = Neuroon_Product_Sync_DB::get_products_with_changes(999999);
                    break;

                case 'errors':
                    $products_to_sync = Neuroon_Product_Sync_DB::get_persistent_errors(100);
                    break;

                case 'selected':
                    if (empty($product_ids)) {
                        wp_send_json_error(array('message' => __('No products provided for sync', 'neuroon-search')));
                        return;
                    }
                    $products_to_sync = $product_ids;
                    break;

                default:
                    wp_send_json_error(array('message' => __('Invalid sync mode', 'neuroon-search')));
                    return;
            }

            if (empty($products_to_sync)) {
                wp_send_json_success(array(
                    'synced' => 0,
                    'errors' => 0,
                    'message' => __('No products to sync', 'neuroon-search')
                ));
                return;
            }

            $deletion_stats = Neuroon_Product_Sync_Manager::process_pending_deletions();

            Neuroon_Product_Sync_Manager::queue_products($products_to_sync);

            // When the user picks specific products (mode=selected), the
            // batch drainer MUST restrict itself to those IDs. Otherwise
            // any pre-existing PENDING rows (from autosync, post_save
            // hooks, drift detection) sort BEFORE the freshly-queued ones
            // by last_modified_at and get processed instead.
            //
            // Persist the selection in a user-scoped transient so that the
            // continuation process_batch calls keep filtering — the JS
            // chains process_batch until hasMore is false.
            $only_ids = ($mode === 'selected') ? $products_to_sync : null;
            if ($only_ids !== null) {
                self::set_pending_selection($only_ids);
            } else {
                self::clear_pending_selection();
            }
            $stats = Neuroon_Product_Sync_Manager::sync_pending_products(1, true, $only_ids);

            $circuit_error = isset($stats['error_message']) ? $stats['error_message'] : '';
            if (empty($circuit_error) && isset($stats['products_failed']) && $stats['products_failed'] > 0) {
                $last_err = Neuroon_Product_Sync_DB::get_last_error_message();
                if (!empty($last_err)) {
                    $circuit_error = $last_err;
                }
            }
            if (!empty($circuit_error) && (strpos($circuit_error, 'consecutive failures') !== false || strpos($circuit_error, 'automatically retry') !== false)) {
                $retry_minutes = 5;
                if (preg_match('/(\d+)\s*min/', $circuit_error, $matches)) {
                    $retry_minutes = (int) $matches[1];
                }
                wp_send_json_error(array(
                    'type' => 'circuit_breaker',
                    'message' => $circuit_error,
                    'retryMinutes' => $retry_minutes,
                ));
                return;
            }

            if ($stats['products_synced'] > 0 || $stats['products_failed'] > 0 || $deletion_stats['deleted'] > 0 || !empty($stats['products_unconfirmed']) || !empty($stats['products_deferred'])) {
                Neuroon_Product_Sync_Manager::record_last_send($stats, 'manual');
            }

            if ($deletion_stats['deleted'] > 0 && file_exists(NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-logger.php')) {
                require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-activity-logger.php';
                /* translators: 1: sync mode label, 2: number of products removed from Neuroon */
                $neuroon_mensaje_borrado = esc_html__('Batch (%1$s): %2$d products removed from Neuroon', 'neuroon-search');
                Neuroon_Activity_Logger::log(
                    'sync_batch',
                    sprintf($neuroon_mensaje_borrado, $mode, $deletion_stats['deleted']),
                    array('mode' => $mode, 'synced' => $stats['products_synced'], 'failed' => $stats['products_failed'], 'deleted' => $deletion_stats['deleted'], 'mensaje_autogenerado' => true)
                );
            }

            $message = self::format_sync_message($mode, $stats);

            $queue_pending = Neuroon_Product_Sync_DB::count_by_status('PENDING');
            $queue_syncing = Neuroon_Product_Sync_DB::count_by_status('SYNCING');
            $queue_processing = Neuroon_Product_Sync_DB::count_by_status('PROCESSING');
            $count = $stats['products_synced'] + $stats['products_failed'] + $stats['products_skipped'] + $queue_pending + $queue_syncing + $queue_processing;

            wp_send_json_success(array(
                'synced' => $stats['products_synced'],
                'indexed' => $stats['products_indexed'],
                'updated' => $stats['products_updated'],
                'errors' => $stats['products_failed'],
                'skipped' => $stats['products_skipped'],
                'recovered' => isset($stats['products_recovered']) ? $stats['products_recovered'] : 0,
                'deleted' => $deletion_stats['deleted'],
                'count' => $count,
                'notFitting' => $stats['products_not_fitting'],
                'notFittingMeasured' => $stats['not_fitting_measured'],
                'message' => $message,
                'stats' => $stats
            ));

        } catch (Exception $e) {
            neuroon_log('Neuroon: unified_sync error - ' . $e->getMessage());
            wp_send_json_error(array('message' => __('Could not send products. Please try again.', 'neuroon-search')));
        }
    }

    /**
     * Format sync result message based on mode
     */
    private static function format_sync_message($mode, $stats) {
        $synced = isset($stats['products_synced']) ? (int) $stats['products_synced'] : 0;
        $failed = isset($stats['products_failed']) ? (int) $stats['products_failed'] : 0;
        $skipped = isset($stats['products_skipped']) ? (int) $stats['products_skipped'] : 0;
        $total = $synced + $failed + $skipped;

        switch ($mode) {
            case 'all':
                if ($failed > 0) {
                    /* translators: %1$d: number of products synced, %2$d: number of products with errors */
                    return sprintf( esc_html__('%1$d products synced, %2$d with errors', 'neuroon-search'), $synced, $failed);
                }
                /* translators: %d: total number of products synced */
                return sprintf( esc_html__('All products synced (%d products)', 'neuroon-search'), $synced);

            case 'changes':
                if ($failed > 0) {
                    /* translators: %1$d: number of changes synced, %2$d: number of changes with errors */
                    return sprintf( esc_html__('%1$d changes synced, %2$d with errors', 'neuroon-search'), $synced, $failed);
                }
                /* translators: %d: total number of products with synced changes */
                return sprintf( esc_html__('All changes synced (%d products)', 'neuroon-search'), $synced);

            case 'errors':
                if ($failed > 0) {
                    /* translators: %1$d: number of products fixed, %2$d: number of products still with errors */
                    return sprintf( esc_html__('%1$d products fixed, %2$d still with errors', 'neuroon-search'), $synced, $failed);
                }
                /* translators: %d: total number of products with resolved errors */
                return sprintf( esc_html__('All errors resolved (%d products)', 'neuroon-search'), $synced);

            case 'selected':
                if ($failed > 0) {
                    /* translators: %1$d: number of products synced, %2$d: total selected products */
                    return sprintf( esc_html__('%1$d/%2$d products synced', 'neuroon-search'), $synced, $total);
                }
                /* translators: %d: number of products synced successfully */
                return sprintf( esc_html__('%d products synced successfully', 'neuroon-search'), $synced);

            default:
                /* translators: %d: number of products synced */
                return sprintf( esc_html__('%d products synced', 'neuroon-search'), $synced);
        }
    }


    /**
     * Resolve conflict: Keep WooCommerce (sync to Neuroon)
     * This is now the ONLY resolution option - WC always wins.
     */
    public static function resolve_keep_wc() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        self::refuse_send_without_gem('resolve_keep_wc');

        $product_ids = isset($_POST['product_ids']) ? array_map('intval', (array) wp_unslash($_POST['product_ids'])) : array();

        if (empty($product_ids)) {
            wp_send_json_error(array('message' => __('No products to synchronize', 'neuroon-search')));
        }

        try {
            Neuroon_Product_Sync_Manager::queue_products($product_ids);

            // Process immediately (force=true to bypass circuit breaker for user-initiated action)
            $stats = Neuroon_Product_Sync_Manager::sync_pending_products(1, true);

            // Invalidate drift cache and clear has_changes flag
            $drift_detector = self::get_drift_detector();
            if (!is_wp_error($drift_detector)) {
                $drift_detector->invalidate_cache(array_map('strval', $product_ids));
            }
            foreach ($product_ids as $pid) {
                Neuroon_Product_Sync_DB::set_has_changes($pid, false);
            }

            wp_send_json_success(array(
                'synced' => $stats['products_synced'],
                'errors' => $stats['products_failed'],
                'message' => sprintf(
                    /* translators: %d: number of products synced to Neuroon */
                    _n('%d product synced to Neuroon', '%d products synced to Neuroon', $stats['products_synced'], 'neuroon-search'),
                    $stats['products_synced']
                )
            ));
        } catch (Exception $e) {
            neuroon_log('Neuroon: resolve_keep_wc error - ' . $e->getMessage());
            wp_send_json_error(array('message' => __('Could not send products to Neuroon. Please try again.', 'neuroon-search')));
        }
    }

    /**
     * Get all product IDs with changes
     */
    public static function get_products_with_changes() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        // Get products with has_changes = 1
        $product_ids = Neuroon_Product_Sync_DB::get_products_with_changes(1000);

        wp_send_json_success(array_map('intval', $product_ids));
    }

    /**
     * View description from Neuroon API (read-only)
     *
     * Fetches the product from Neuroon API and returns description.
     * This is read-only - editing is done in Neuroon Dashboard.
     */
    public static function view_description() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        // Safety check: WooCommerce must be active
        if (!function_exists('wc_get_product')) {
            wp_send_json_error(array('message' => __('WooCommerce is not active', 'neuroon-search')));
        }

        $product_id = isset($_POST['product_id']) ? intval(wp_unslash($_POST['product_id'])) : 0;

        if ($product_id <= 0) {
            wp_send_json_error(array('message' => __('Invalid product ID', 'neuroon-search')));
        }

        $wc_product = wc_get_product($product_id);
        if (!$wc_product) {
            wp_send_json_error(array('message' => __('Product not found in WooCommerce', 'neuroon-search')));
        }

        // Get API credentials
        $api_key = neuroon_get_api_key();
        $shop_id = get_option('neuroon_shop_id', '');

        if (empty($api_key) || empty($shop_id)) {
            wp_send_json_error(array('message' => __('API not configured', 'neuroon-search')));
        }

        $response = Neuroon_Rate_Limit_Handler::request(
            neuroon_get_api_url() . '/plugin/shops/' . rawurlencode($shop_id) . '/products?externalIds=' . rawurlencode($product_id),
            array(
                'method' => 'GET',
                'headers' => array(
                    'X-Shop-API-Key' => $api_key,
                    'Origin' => get_site_url()
                ),
                'timeout' => 15
            ),
            'view-description'
        );

        if (is_wp_error($response)) {
            wp_send_json_error(array('message' => $response->get_error_message()));
        }

        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code !== 200) {
            /* translators: %d: HTTP status code returned by the API */
            wp_send_json_error(array('message' => sprintf( esc_html__('API error: %d', 'neuroon-search'), $status_code)));
        }

        $response_data = json_decode(wp_remote_retrieve_body($response), true);

        // API returns array of products - check if empty (product not found)
        if (!is_array($response_data) || empty($response_data)) {
            // Product not synced yet
            wp_send_json_success(array(
                'product_id' => $product_id,
                'product_name' => html_entity_decode($wc_product->get_name(), ENT_QUOTES, 'UTF-8'),
                'description' => '',
                'not_synced' => true,
                'message' => __('This product has not yet been synchronized with Neuroon.', 'neuroon-search'),
                'dashboard_url' => neuroon_panel_url('/dashboard', neuroon_get_api_url()),
                'is_read_only' => true
            ));
            return;
        }

        $product_data = $response_data[0];

        $internal_id = isset($product_data['id']) ? $product_data['id'] : '';
        $dashboard_url = neuroon_panel_url('/dashboard/products', neuroon_get_api_url()) . '?productId=' . rawurlencode($internal_id) . '&shopId=' . rawurlencode($shop_id);

        wp_send_json_success(array(
            'product_id' => $product_id,
            'product_name' => html_entity_decode($wc_product->get_name(), ENT_QUOTES, 'UTF-8'),
            'description' => isset($product_data['description']) ? $product_data['description'] : '',
            'not_synced' => false,
            'dashboard_url' => $dashboard_url,
            'is_read_only' => true
        ));
    }

    /**
     * Get product differences (WC vs Neuroon) for diff modal
     */
    public static function get_product_diff() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        // Safety check: WooCommerce must be active
        if (!function_exists('wc_get_product')) {
            wp_send_json_error(array('message' => __('WooCommerce is not active', 'neuroon-search')));
        }

        $product_id = isset($_POST['product_id']) ? intval(wp_unslash($_POST['product_id'])) : 0;

        if ($product_id <= 0) {
            wp_send_json_error(array('message' => __('Invalid product ID', 'neuroon-search')));
        }

        // Check product exists
        $product = wc_get_product($product_id);
        if (!$product) {
            wp_send_json_error(array('message' => __('Product not found', 'neuroon-search')));
        }

        $drift_detector = self::get_drift_detector();
        if (is_wp_error($drift_detector)) {
            wp_send_json_error(array('message' => $drift_detector->get_error_message()));
            return;
        }

        $drift_result = $drift_detector->detect_drift(strval($product_id), true);

        if (is_wp_error($drift_result)) {
            wp_send_json_error(array('message' => $drift_result->get_error_message()));
            return;
        }

        wp_send_json_success(array(
            'product_id' => $product_id,
            'product_name' => html_entity_decode($product->get_name(), ENT_QUOTES, 'UTF-8'),
            'edit_url' => admin_url('post.php?post=' . $product_id . '&action=edit'),
            'hasDrift' => $drift_result['hasDrift'],
            'driftCount' => $drift_result['driftCount'],
            'differences' => $drift_result['differences']
        ));
    }

    /**
     * Reconcile one batch of products from Neuroon API.
     *
     * Used after plugin reinstall to recover local state from Neuroon.
     * Processes one page at a time for progress tracking.
     */
    public static function reconcile_batch() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        // Safety check: WooCommerce must be active
        if (!function_exists('wc_get_product')) {
            wp_send_json_error(array('message' => __('WooCommerce is not active', 'neuroon-search')));
        }

        $page = isset($_POST['page']) ? intval(wp_unslash($_POST['page'])) : 0;
        $size = 100; // Products per batch

        // Get API credentials
        $api_key = neuroon_get_api_key();
        $shop_id = get_option('neuroon_shop_id', '');

        if (empty($api_key) || empty($shop_id)) {
            wp_send_json_error(array('message' => __('API not configured', 'neuroon-search')));
        }

        $response = Neuroon_Rate_Limit_Handler::request(
            neuroon_get_api_url() . '/plugin/shops/' . rawurlencode($shop_id) . '/products?page=' . intval($page) . '&size=' . intval($size),
            array(
                'method' => 'GET',
                'headers' => array(
                    'X-Shop-API-Key' => $api_key,
                    'Origin' => get_site_url()
                ),
                'timeout' => 30
            ),
            'reconcile-batch'
        );

        if (is_wp_error($response)) {
            wp_send_json_error(array(
                'message' => __('Could not connect to Neuroon. Check your internet connection.', 'neuroon-search'),
                'error' => $response->get_error_message()
            ));
        }

        $status_code = wp_remote_retrieve_response_code($response);
        if ($status_code !== 200) {
            wp_send_json_error(array(
                /* translators: %d: HTTP status code returned by the API */
                'message' => sprintf( esc_html__('API error: %d', 'neuroon-search'), $status_code)
            ));
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);

        if (!is_array($data)) {
            wp_send_json_error(array('message' => __('Unexpected response from Neuroon. Please try again.', 'neuroon-search')));
        }

        $neuroon_page_items = null;
        if (isset($data['products']) && is_array($data['products'])) {
            $neuroon_page_items = $data['products'];
        } elseif (isset($data['content']) && is_array($data['content'])) {
            $neuroon_page_items = $data['content'];
        }

        if (null !== $neuroon_page_items) {
            $neuroon_products = $neuroon_page_items;
            $total_elements = isset($data['totalElements']) ? (int) $data['totalElements'] : count($neuroon_page_items);
            $total_pages = isset($data['totalPages']) ? (int) $data['totalPages'] : 1;
            $has_more_pages = ($page + 1) < $total_pages;
        } else {
            // Fallback for simple array response (backward compatibility)
            $neuroon_products = $data;
            $total_elements = count($data);
            $total_pages = ($total_elements > 0) ? ceil($total_elements / $size) : 1;
            $has_more_pages = (count($data) >= $size);
        }

        $reconciled = 0;
        $with_changes = 0;
        $skipped = 0;
        $not_in_wc = 0;

        require_once NEUROON_PLUGIN_DIR . 'includes/drift/class-neuroon-drift-detection-engine.php';

        foreach ($neuroon_products as $neuroon_product) {
            $external_id = isset($neuroon_product['externalId']) ? intval($neuroon_product['externalId']) : 0;

            if ($external_id <= 0) {
                $skipped++;
                continue;
            }

            $wc_product = wc_get_product($external_id);
            if (!$wc_product) {
                $not_in_wc++;
                continue; // Product only in Neuroon, skip (user's responsibility)
            }

            $sync_status = Neuroon_Product_Sync_DB::get_product_status($external_id);
            if ($sync_status) {
                $skipped++; // Already tracked locally
                continue;
            }

            // Create SYNCED record with variation metadata
            $last_synced = isset($neuroon_product['modifiedAt']) ? $neuroon_product['modifiedAt'] : null;
            $parent_id = null;
            $is_variation = false;
            $product_type = $wc_product->get_type();

            if ($wc_product->is_type('variation')) {
                $is_variation = true;
                $parent_id = $wc_product->get_parent_id();
            }

            Neuroon_Product_Sync_DB::insert_as_synced($external_id, $last_synced, $parent_id, $is_variation, $product_type);
            $reconciled++;

            $has_drift = Neuroon_Drift_Detection_Engine::compare_with_neuroon_data($external_id, $neuroon_product);
            if ($has_drift) {
                Neuroon_Product_Sync_DB::set_has_changes($external_id, true);
                $with_changes++;
            }
        }

        wp_send_json_success(array(
            'page' => $page,
            'size' => $size,
            'processedInPage' => count($neuroon_products),
            'totalElements' => $total_elements,
            'totalPages' => $total_pages,
            'reconciled' => $reconciled,
            'withChanges' => $with_changes,
            'skipped' => $skipped,
            'notInWc' => $not_in_wc,
            'hasMore' => $has_more_pages
        ));
    }

    /**
     * Save reconciliation completed flag.
     *
     * Called after reconciliation process finishes to prevent re-running.
     */
    public static function save_reconciliation_done() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        update_option('neuroon_reconciliation_done', true);

        wp_send_json_success(array(
            'message' => __('Reconciliation completed', 'neuroon-search')
        ));
    }

    /**
     * Discard reconciliation (user chose to skip it).
     *
     * Marks reconciliation as discarded, allowing normal auto-sync to proceed.
     * WARNING: This may cause duplicate products in Neuroon if the plugin was reinstalled.
     */
    public static function discard_reconciliation() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        // Mark reconciliation as discarded (different from "done" - user explicitly skipped)
        update_option('neuroon_reconciliation_discarded', true);

        // Log the decision for debugging
        neuroon_log('Neuroon v3.6: User discarded reconciliation. Auto-sync will now be allowed. Warning: this may cause duplicate products.');

        wp_send_json_success(array(
            'message' => __('Reconciliation discarded. Automatic synchronization has been reactivated.', 'neuroon-search')
        ));
    }

    /**
     * Check reconciliation status (async verification on page load).
     *
     * This endpoint is called via AJAX when the product sync page loads,
     * allowing the page to render immediately while verification happens in background.
     */
    public static function check_reconciliation_status() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        $needs_reconciliation = false;
        $neuroon_products_count = 0;

        $reconciliation_done = get_option('neuroon_reconciliation_done', false);
        $reconciliation_discarded = get_option('neuroon_reconciliation_discarded', false);

        if (!$reconciliation_done && !$reconciliation_discarded) {
            $shop_info = Neuroon_Product_Sync_Manager::get_shop_info();
            $local_sync_count = Neuroon_Product_Sync_DB::get_total_synced_count();

            if ($shop_info && !is_wp_error($shop_info)) {
                $neuroon_products_count = isset($shop_info['productsCount']) ? intval($shop_info['productsCount']) : 0;

                // Reinstall scenario: Neuroon has products but local table is empty
                $needs_reconciliation = ($neuroon_products_count > 0 && $local_sync_count === 0);
            }
        }

        wp_send_json_success(array(
            'needs_reconciliation' => $needs_reconciliation,
            'neuroon_products_count' => $neuroon_products_count
        ));
    }

    /**
     * Check orphan detection status (for AJAX polling)
     *
     * Returns the current status of async orphan detection.
     * Used by admin UI to show progress and results.
     */
    public static function check_detection_status() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        if (!class_exists('Neuroon_Auto_Sync_Manager')) {
            wp_send_json_error(array('message' => __('Auto Sync Manager not available', 'neuroon-search')));
        }

        $status = Neuroon_Auto_Sync_Manager::get_detection_status();
        wp_send_json_success($status);
    }

    /**
     * Dismiss orphan detection notice (clear transient)
     *
     * Called when user clicks the dismiss button on the detection result notice.
     * Clears the transient so the notice won't reappear on page reload.
     */
    public static function dismiss_detection_notice() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        delete_transient('neuroon_orphan_detection_result');

        // Also clean up related options
        delete_option('neuroon_orphan_detection_completed_at');

        neuroon_log('Neuroon: Orphan detection notice dismissed by user');

        wp_send_json_success(array(
            'message' => __('Notice dismissed', 'neuroon-search')
        ));
    }

    public static function retry_errors() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        if (Neuroon_Product_Sync_Manager::store_lacks_gem()) {
            wp_send_json_error(array(
                'message' => self::search_not_active_message(),
                'type' => 'search_not_active',
            ));
        }

        // 1. Reset ERROR rows back to PENDING.
        $requeued = Neuroon_Product_Sync_DB::retry_all_errors();
        Neuroon_Product_Sync_DB::reset_sync_blocks();

        // 2. Drain one batch immediately (synchronous). The result tells
        //    us how many of the requeued products actually recovered vs.
        //    failed again.
        $stats = Neuroon_Product_Sync_Manager::sync_pending_products(1, true);

        $fixed = isset($stats['products_synced']) ? (int) $stats['products_synced'] : 0;
        $still_failing = isset($stats['products_failed']) ? (int) $stats['products_failed'] : 0;
        $pending_after = (int) Neuroon_Product_Sync_DB::count_by_status('PENDING');

        // 3. Build a composite message that surfaces ALL four operational
        //    counters. The previous message ("%d re-queued") hid the
        //    outcome of the synchronous batch — users saw "20 re-queued"
        //    and then a panel still showing 13 errors and thought the
        //    action did nothing.
        /* translators: 1: total products re-queued, 2: how many were fixed in this run, 3: how many failed again, 4: how many still pending */
        $tpl = __(
            '%1$d re-queued — %2$d fixed, %3$d still failing, %4$d pending in queue.',
            'neuroon-search'
        );
        $message = sprintf($tpl, $requeued, $fixed, $still_failing, $pending_after);

        wp_send_json_success(array(
            'count' => $requeued,
            'requeued' => $requeued,
            'fixed' => $fixed,
            'still_failing' => $still_failing,
            'pending' => $pending_after,
            'synced' => $fixed,
            'errors' => $still_failing,
            'stats' => $stats,
            'message' => $message,
        ));
    }

    public static function get_error_details() {
        check_ajax_referer('neuroon_sync_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'neuroon-search')));
        }

        $limit = isset($_POST['limit']) ? absint(wp_unslash($_POST['limit'])) : 50;
        $limit = min($limit, 500);
        $offset = isset($_POST['offset']) ? absint(wp_unslash($_POST['offset'])) : 0;

        $errors = Neuroon_Product_Sync_DB::get_error_products($limit, $offset);
        $total = Neuroon_Product_Sync_DB::count_by_status('ERROR');

        $items = array();
        foreach ($errors as $error) {
            $product_name = '';
            if (function_exists('wc_get_product')) {
                $product = wc_get_product($error->product_id);
                if ($product) {
                    $product_name = $product->get_name();
                }
            }
            if (empty($product_name)) {
                $product_name = '#' . $error->product_id;
            }

            $items[] = array(
                'id' => (int) $error->product_id,
                'name' => $product_name,
                'error' => $error->error_message,
                'retries' => (int) $error->retry_count,
                'lastRetry' => $error->last_retry_at,
            );
        }

        wp_send_json_success(array(
            'items' => $items,
            'total' => (int) $total,
        ));
    }
}
