<?php
/**
 * Cron Manager - Scheduled tasks management
 *
 * Manages all plugin cron jobs:
 * - Drift detection every 15 minutes (marks products with has_changes)
 * - Auto-retry of products with error every 5 minutes
 *
 * Uses Action Scheduler (WooCommerce) if available, WP Cron as fallback.
 *
 * @package Neuroon_Search
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Neuroon_Cron_Manager {

    /**
     * Drift detection hook
     */
    const DRIFT_DETECTION_HOOK = 'neuroon_drift_detection_cron';

    /**
     * Auto-retry hook
     */
    const AUTO_RETRY_HOOK = 'neuroon_auto_retry_cron';

    /**
     * Auto-sync hook
     */
    const AUTO_SYNC_HOOK = 'neuroon_auto_sync_cron';

    const REMOTE_AUDIT_HOOK = 'neuroon_remote_audit_cron';

    const GEM_OBSERVATION_HOOK = 'neuroon_gem_observation_cron';

    const GEM_OBSERVATION_REQUESTED_TRANSIENT = 'neuroon_gem_observation_requested';

    const GEM_OBSERVATION_MIN_INTERVAL_SECONDS = 300;

    const PRODUCT_SYNC_MANAGER_FILE = 'includes/product-sync-manager.php';

    const FAMILIES_DRAIN_HOOK = 'neuroon_families_drain_cron';

    const FAMILIES_DRAIN_LOCK_OPTION = 'neuroon_families_drain_lock';

    const FAMILIES_DRAIN_LOCK_TTL = 600;

    const FAMILIES_DRAIN_MAX_PASSES = 20;

    const FAMILIES_DRAIN_BUDGET_SECONDS = 25;

    const FAMILIES_DRAIN_RETRY_SECONDS = 300;

    const RELEASE_OPTION = 'neuroon_families_release_states';

    const DRAIN_STATE_OPTION = 'neuroon_families_drain_state';

    const DRAIN_SCHEMA_VERSION = 2;

    /**
     * Initialize cron manager
     */
    public static function init() {
        add_action(self::DRIFT_DETECTION_HOOK, array(__CLASS__, 'run_drift_detection'));
        add_action(self::AUTO_RETRY_HOOK, array(__CLASS__, 'run_auto_retry'));
        add_action(self::AUTO_SYNC_HOOK, array(__CLASS__, 'run_auto_sync'));
        add_action(self::REMOTE_AUDIT_HOOK, array(__CLASS__, 'run_remote_audit'));
        add_action(self::GEM_OBSERVATION_HOOK, array(__CLASS__, 'observe_gem_state_for_cron'));
        add_action(self::FAMILIES_DRAIN_HOOK, array(__CLASS__, 'run_pending_drain'));

        add_action('init', array(__CLASS__, 'schedule_crons'));
    }

    /**
     * Schedule crons (called on init)
     * Optimized to avoid redundant scheduling checks (v3.8.0)
     */
    public static function schedule_crons() {
        // Only run once per request to avoid redundant checks
        static $scheduled = false;
        if ($scheduled) {
            return;
        }
        $scheduled = true;

        if (!is_admin() && !wp_doing_cron() && !(defined('WP_CLI') && WP_CLI)) {
            return;
        }

        // Only schedule if plugin is verified
        $verified = get_option('neuroon_verified', false);
        if (!$verified) {
            return;
        }

        self::schedule_drift_detection();

        self::schedule_auto_retry();

        self::schedule_auto_sync();

        self::schedule_remote_audit();

        self::settle_pending_drain_schedule();
    }

    public static function settle_pending_drain_schedule() {
        $state = self::drain_state();

        if ($state['schema'] < self::DRAIN_SCHEMA_VERSION) {
            self::save_drain_state($state);
        }

        if (!$state['pending']) {
            return;
        }

        if (!self::pending_work_remains()) {
            self::finish_pending_work($state);

            return;
        }

        self::kick_pending_drain(self::next_attempt_time($state));
    }

    public static function kick_pending_drain_if_work() {
        if (self::pending_work_remains()) {
            $state = self::mark_pending_work();

            self::kick_pending_drain(self::next_attempt_time($state));
        }
    }

    public static function mark_pending_work() {
        $state = self::drain_state();

        if (!$state['pending']) {
            $state['pending'] = true;
            self::save_drain_state($state);
        }

        return $state;
    }

    private static function kick_pending_drain($timestamp) {
        if (!wp_next_scheduled(self::FAMILIES_DRAIN_HOOK)) {
            wp_schedule_single_event($timestamp, self::FAMILIES_DRAIN_HOOK);
        }
    }

    private static function next_attempt_time(array $state) {
        return max(time(), $state['retry_at']);
    }

    private static function finish_pending_work(array $state) {
        $state['pending'] = false;
        $state['retry_at'] = 0;
        self::save_drain_state($state);
    }

    private static function drain_state() {
        $state = get_option(self::DRAIN_STATE_OPTION, array());

        if (!is_array($state)) {
            $state = array();
        }

        return array(
            'schema' => isset($state['schema']) ? (int) $state['schema'] : 0,
            'pending' => !empty($state['pending']),
            'retry_at' => isset($state['retry_at']) ? (int) $state['retry_at'] : 0,
        );
    }

    private static function save_drain_state(array $state) {
        if ($state['schema'] < self::DRAIN_SCHEMA_VERSION) {
            self::clear_drain_event();
            $state['schema'] = self::DRAIN_SCHEMA_VERSION;
        }

        update_option(self::DRAIN_STATE_OPTION, $state, false);
    }

    private static function clear_drain_event() {
        $timestamp = wp_next_scheduled(self::FAMILIES_DRAIN_HOOK);

        if ($timestamp) {
            wp_unschedule_event($timestamp, self::FAMILIES_DRAIN_HOOK);
        }
    }

    public static function run_pending_drain() {
        $state = self::drain_state();

        if (!$state['pending']) {
            return 0;
        }

        if (!self::pending_work_remains()) {
            self::finish_pending_work($state);

            return 0;
        }

        return self::drain_under_lock($state);
    }

    private static function drain_under_lock(array $state) {
        if (!self::acquire_pending_drain_lock()) {
            return 0;
        }

        $started = microtime(true);

        try {
            self::release_marked_states();
            $progress = self::advance_pending_work($started);
        } finally {
            delete_option(self::FAMILIES_DRAIN_LOCK_OPTION);
        }

        if (!self::pending_work_remains()) {
            self::finish_pending_work($state);

            return $progress;
        }

        $state['retry_at'] = $progress > 0 ? 0 : time() + self::FAMILIES_DRAIN_RETRY_SECONDS;
        self::save_drain_state($state);
        self::kick_pending_drain(self::next_attempt_time($state));

        return $progress;
    }

    private static function release_marked_states() {
        $states = self::marked_release_states();

        if (empty($states)) {
            return;
        }

        foreach ($states as $state) {
            Neuroon_Families_Reconciler::release_abandoned($state);
        }

        delete_option(self::RELEASE_OPTION);
    }

    private static function advance_pending_work($started) {
        $budget = (float) apply_filters('neuroon_families_drain_budget_seconds', self::FAMILIES_DRAIN_BUDGET_SECONDS);
        $progress = 0;

        for ($pass = 0; $pass < self::FAMILIES_DRAIN_MAX_PASSES && self::pending_work_remains(); $pass++) {
            $advanced = Neuroon_Families_Reconciler::advance() ? 1 : 0;
            $deleted  = Neuroon_Combination_Index::drain();
            $progress += $advanced + $deleted;

            if (0 === $advanced + $deleted || microtime(true) - $started >= $budget) {
                break;
            }
        }

        return $progress;
    }

    private static function pending_work_remains() {
        return null !== Neuroon_Families_Reconciler::pending_job()
            || !empty(Neuroon_Combination_Index::queued())
            || !empty(self::marked_release_states());
    }

    private static function marked_release_states() {
        $states = get_option(self::RELEASE_OPTION, array());

        return is_array($states) ? array_values(array_unique(array_map('strval', $states))) : array();
    }

    public static function mark_release_state($state) {
        $states = self::marked_release_states();

        if (!in_array((string) $state, $states, true)) {
            $states[] = (string) $state;
            update_option(self::RELEASE_OPTION, $states, false);
        }

        self::mark_pending_work();
    }

    private static function acquire_pending_drain_lock() {
        if (add_option(self::FAMILIES_DRAIN_LOCK_OPTION, time(), '', 'no')) {
            return true;
        }

        $held_since = (int) get_option(self::FAMILIES_DRAIN_LOCK_OPTION, 0);

        if ($held_since > 0 && time() - $held_since > self::FAMILIES_DRAIN_LOCK_TTL) {
            delete_option(self::FAMILIES_DRAIN_LOCK_OPTION);

            return add_option(self::FAMILIES_DRAIN_LOCK_OPTION, time(), '', 'no');
        }

        return false;
    }

    public static function schedule_remote_audit() {
        if (!get_option('neuroon_autosync_enabled', true)) {
            return;
        }

        if (self::use_action_scheduler()) {
            if (!as_next_scheduled_action(self::REMOTE_AUDIT_HOOK)) {
                as_schedule_recurring_action(
                    time() + HOUR_IN_SECONDS,
                    DAY_IN_SECONDS,
                    self::REMOTE_AUDIT_HOOK,
                    array(),
                    'neuroon-search'
                );
            }
        } else {
            if (!wp_next_scheduled(self::REMOTE_AUDIT_HOOK)) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::REMOTE_AUDIT_HOOK);
            }
        }
    }

    /**
     * Schedule drift detection (every 15 minutes)
     */
    public static function schedule_drift_detection() {
        if (self::use_action_scheduler()) {
            // Use Action Scheduler (WooCommerce)
            if (!as_next_scheduled_action(self::DRIFT_DETECTION_HOOK)) {
                as_schedule_recurring_action(
                    time(),
                    15 * MINUTE_IN_SECONDS,
                    self::DRIFT_DETECTION_HOOK,
                    array(),
                    'neuroon-search'
                );
            }
        } else {
            // Use WP Cron
            if (!wp_next_scheduled(self::DRIFT_DETECTION_HOOK)) {
                wp_schedule_event(
                    time(),
                    'neuroon_15min',
                    self::DRIFT_DETECTION_HOOK
                );
            }
        }
    }

    /**
     * Schedule auto-retry (every 5 minutes)
     */
    const AUTO_RETRY_OFFSET_SECONDS = 150;

    public static function schedule_auto_retry() {
        if (self::use_action_scheduler()) {
            wp_clear_scheduled_hook(self::AUTO_RETRY_HOOK);
            if (!as_next_scheduled_action(self::AUTO_RETRY_HOOK)) {
                as_schedule_recurring_action(
                    time() + self::AUTO_RETRY_OFFSET_SECONDS,
                    5 * MINUTE_IN_SECONDS,
                    self::AUTO_RETRY_HOOK,
                    array(),
                    'neuroon-search',
                    true
                );
            }
        } else {
            if (!wp_next_scheduled(self::AUTO_RETRY_HOOK)) {
                wp_schedule_event(
                    time() + self::AUTO_RETRY_OFFSET_SECONDS,
                    'neuroon_5min',
                    self::AUTO_RETRY_HOOK
                );
            }
        }
    }

    /**
     * Programar auto-sync con intervalo configurable
     */
    public static function schedule_auto_sync() {
        // Only schedule if auto-sync is enabled (default: true)
        if (!get_option('neuroon_autosync_enabled', true)) {
            return;
        }

        // Get configured interval (v3.4.0)
        $interval_minutes = self::get_autosync_interval();
        $interval_seconds = $interval_minutes * MINUTE_IN_SECONDS;
        $schedule_name = 'neuroon_' . $interval_minutes . 'min';

        if (self::use_action_scheduler()) {
            wp_clear_scheduled_hook(self::AUTO_SYNC_HOOK);
            if (!as_next_scheduled_action(self::AUTO_SYNC_HOOK)) {
                as_schedule_recurring_action(
                    time(),
                    $interval_seconds,
                    self::AUTO_SYNC_HOOK,
                    array(),
                    'neuroon-search',
                    true
                );
            }
        } else {
            // Use WP Cron
            if (!wp_next_scheduled(self::AUTO_SYNC_HOOK)) {
                wp_schedule_event(
                    time(),
                    $schedule_name,
                    self::AUTO_SYNC_HOOK
                );
            }
        }
    }

    /**
     * Unschedule all crons
     * Alias: unschedule_all_crons()
     */
    public static function unschedule_all() {
        if (self::use_action_scheduler()) {
            // Cancel with Action Scheduler
            as_unschedule_all_actions(self::DRIFT_DETECTION_HOOK);
            as_unschedule_all_actions(self::AUTO_RETRY_HOOK);
            as_unschedule_all_actions(self::AUTO_SYNC_HOOK);
            as_unschedule_all_actions(self::REMOTE_AUDIT_HOOK);
            as_unschedule_all_actions(self::GEM_OBSERVATION_HOOK);

            self::clear_drain_event();
        } else {
            // Cancel with WP Cron
            $timestamp = wp_next_scheduled(self::DRIFT_DETECTION_HOOK);
            if ($timestamp) {
                wp_unschedule_event($timestamp, self::DRIFT_DETECTION_HOOK);
            }

            $timestamp = wp_next_scheduled(self::AUTO_RETRY_HOOK);
            if ($timestamp) {
                wp_unschedule_event($timestamp, self::AUTO_RETRY_HOOK);
            }

            $timestamp = wp_next_scheduled(self::AUTO_SYNC_HOOK);
            if ($timestamp) {
                wp_unschedule_event($timestamp, self::AUTO_SYNC_HOOK);
            }

            $timestamp = wp_next_scheduled(self::REMOTE_AUDIT_HOOK);
            if ($timestamp) {
                wp_unschedule_event($timestamp, self::REMOTE_AUDIT_HOOK);
            }

            self::clear_drain_event();

            $timestamp = wp_next_scheduled(self::GEM_OBSERVATION_HOOK);
            if ($timestamp) {
                wp_unschedule_event($timestamp, self::GEM_OBSERVATION_HOOK);
            }
        }
    }

    public static function run_remote_audit() {
        if (!get_option('neuroon_verified', false)) {
            return;
        }

        if (!class_exists('Neuroon_Product_Sync_DB')) {
            require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-db.php';
        }
        if (!class_exists('Neuroon_Auto_Sync_Manager')) {
            require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-auto-sync-manager.php';
        }
        if (!class_exists('Neuroon_Product_Sync_Manager')) {
            require_once NEUROON_PLUGIN_DIR . self::PRODUCT_SYNC_MANAGER_FILE;
        }

        if (!Neuroon_Product_Sync_DB::acquire_process_lock('autosync', Neuroon_Constants::LOCK_TIMEOUT_LONG)) {
            neuroon_log('Neuroon: Remote audit skipped - sync pipeline busy');
            return;
        }

        try {
            Neuroon_Auto_Sync_Manager::reconcile_remote_index();
        } finally {
            Neuroon_Product_Sync_DB::release_process_lock('autosync');
        }
    }

    /**
     * Alias for unschedule_all() for naming consistency
     */
    public static function unschedule_all_crons() {
        self::unschedule_all();
    }

    /**
     * Run drift detection with Delta Sync (v3.4.0)
     *
     * Uses modifiedAfter endpoint to only check products that changed in Neuroon
     * since the last successful sync. Much more efficient for large catalogs.
     *
     * @param bool $force_refresh Force bypass cache (default: false for cron, true for manual)
     */
    public static function run_drift_detection($force_refresh = false) {
        $verified = get_option('neuroon_verified', false);
        if (!$verified) {
            return;
        }

        self::observe_gem_state_for_cron();

        if (Neuroon_Product_Sync_DB::is_sync_pipeline_busy()) {
            neuroon_log('Neuroon v3.7: Drift detection skipped - sync pipeline is running');
            return;
        }

        if (!Neuroon_Product_Sync_DB::acquire_process_lock('drift')) {
            neuroon_log('Neuroon v3.7: Drift detection skipped - another drift run is in progress');
            return;
        }

        try {
            self::run_drift_detection_internal($force_refresh);
        } finally {
            Neuroon_Product_Sync_DB::release_process_lock('drift');
        }
    }

    public static function observe_gem_state_for_cron() {
        if (!class_exists('Neuroon_Product_Sync_Manager')) {
            require_once NEUROON_PLUGIN_DIR . self::PRODUCT_SYNC_MANAGER_FILE;
        }

        Neuroon_Product_Sync_Manager::observe_gem_state();
    }

    public static function request_gem_observation() {
        if (get_transient(self::GEM_OBSERVATION_REQUESTED_TRANSIENT)) {
            return;
        }

        set_transient(self::GEM_OBSERVATION_REQUESTED_TRANSIENT, 1, self::GEM_OBSERVATION_MIN_INTERVAL_SECONDS);

        if (function_exists('as_schedule_single_action')) {
            if (!as_next_scheduled_action(self::GEM_OBSERVATION_HOOK, array(), 'neuroon-search')) {
                as_schedule_single_action(time(), self::GEM_OBSERVATION_HOOK, array(), 'neuroon-search');
            }
            return;
        }

        if (!wp_next_scheduled(self::GEM_OBSERVATION_HOOK)) {
            wp_schedule_single_event(time(), self::GEM_OBSERVATION_HOOK);
        }
    }

    /**
     * Internal drift detection logic (called with lock held)
     *
     * @param bool $force_refresh Force bypass cache
     */
    private static function run_drift_detection_internal($force_refresh) {
        self::refresh_cursor_when_price_rules_changed();
        self::load_drift_dependencies();

        if (!self::sync_allows_drift()) {
            return;
        }

        $context = self::drift_run_context();
        if (null === $context) {
            return;
        }

        $drift_detector = new Neuroon_Drift_Detector_Facade($context['shop_id'], $context['api_key']);

        $review = Neuroon_Sync_Drift::get_full_review();
        if (null !== $review) {
            self::run_full_review_pass($drift_detector, $context['api_key'], $context['shop_id'], $review);
            return;
        }

        self::run_normal_drift_pass($drift_detector, $context);
    }

    private static function load_drift_dependencies() {
        if (!class_exists('Neuroon_Rate_Limit_Handler')) {
            require_once NEUROON_PLUGIN_DIR . 'includes/rate-limit-handler.php';
        }

        if (!class_exists('Neuroon_Drift_Detector_Facade')) {
            require_once NEUROON_PLUGIN_DIR . 'includes/drift/class-neuroon-drift-detector-facade.php';
        }
    }

    private static function sync_allows_drift() {
        if (!Neuroon_Product_Sync_DB::is_sync_in_progress()) {
            return true;
        }

        if (Neuroon_Product_Sync_DB::count_stuck_syncing(10) > 0) {
            $recovered = Neuroon_Product_Sync_DB::recover_stuck_syncing(10);
            neuroon_log(sprintf('Neuroon v3.6: Recovered %d products stuck in SYNCING before drift detection', $recovered));
            return true;
        }

        neuroon_log('Neuroon v3.4: Drift detection skipped - sync in progress');
        return false;
    }

    private static function drift_run_context() {
        $last_check = Neuroon_Product_Sync_DB::get_last_drift_detection_date();
        if (!$last_check) {
            neuroon_log('Neuroon v3.5: Drift detection skipped - waiting for first sync to complete');
            return null;
        }

        neuroon_log('Neuroon v3.4: Starting drift detection (delta sync since ' . $last_check . ')');

        $api_key = neuroon_get_api_key();
        $shop_id = get_option('neuroon_shop_id', '');

        if (empty($api_key) || empty($shop_id)) {
            neuroon_log('Neuroon: API not configured for drift detection');
            return null;
        }

        return array('last_check' => $last_check, 'api_key' => $api_key, 'shop_id' => $shop_id);
    }

    private static function run_normal_drift_pass($drift_detector, $context) {
        $last_check      = $context['last_check'];
        $endpoint        = neuroon_get_api_url() . '/plugin/shops/' . rawurlencode($context['shop_id']) . '/products';
        $cursor_candidate = gmdate(self::UTC_DATETIME_FORMAT);
        $counts          = array('checked' => 0, 'with_changes' => 0, 'errors' => 0);
        $resume_page     = self::get_drift_resume_page($last_check);
        $page            = $resume_page;
        $pages_processed = 0;
        $total_elements  = 0;
        $complete        = false;

        while ($pages_processed < Neuroon_Constants::DRIFT_MAX_PAGES_PER_RUN) {
            $api_response = self::request_drift_page($context['api_key'], $endpoint, $last_check, $page);
            if (null === $api_response) {
                break;
            }

            $modified_products = isset($api_response['products']) ? $api_response['products'] : array();
            $total_pages       = isset($api_response['totalPages']) ? (int) $api_response['totalPages'] : 1;
            $total_elements    = isset($api_response['totalElements']) ? (int) $api_response['totalElements'] : $total_elements;

            if (self::resume_page_is_past_end($resume_page, $page, $total_pages)) {
                $resume_page = 0;
                $page        = 0;
                continue;
            }

            self::compare_modified_products($drift_detector, $modified_products, $counts);
            $pages_processed++;

            $has_more = isset($api_response['totalPages'])
                ? ($page + 1) < $total_pages
                : count($modified_products) >= Neuroon_Constants::DRIFT_PAGE_SIZE;
            if (!$has_more) {
                $complete = true;
                break;
            }
            $page++;
        }

        self::finish_normal_drift_pass($complete, $counts, $pages_processed, $total_elements, $last_check, $page, $cursor_candidate);
    }

    private static function request_drift_page($api_key, $endpoint, $last_check, $page) {
        $api_url = add_query_arg(
            array(
                'modifiedAfter' => $last_check,
                'page' => $page,
                'size' => Neuroon_Constants::DRIFT_PAGE_SIZE,
            ),
            $endpoint
        );
        if (defined('WP_DEBUG') && WP_DEBUG) {
            neuroon_log('Neuroon DEBUG: Calling API URL: ' . $api_url);
        }

        $response = Neuroon_Rate_Limit_Handler::request(
            $api_url,
            array(
                'method' => 'GET',
                'headers' => array(
                    'X-Shop-API-Key' => $api_key,
                    'Origin' => get_site_url(),
                    'Accept' => 'application/json',
                ),
                'timeout' => 30,
            ),
            'drift-detection'
        );

        if (is_wp_error($response)) {
            neuroon_log('Neuroon v3.4: API error - ' . $response->get_error_message());
            return null;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        if ($status_code !== 200) {
            neuroon_log('Neuroon v3.4: API returned status ' . $status_code);
            return null;
        }

        return self::decode_drift_page($response);
    }

    private static function decode_drift_page($response) {
        $api_response = json_decode(wp_remote_retrieve_body($response), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            neuroon_log('Neuroon v3.4: JSON parse error: ' . json_last_error_msg());
            return null;
        }

        return $api_response;
    }

    private static function resume_page_is_past_end($resume_page, $page, $total_pages) {
        if ($resume_page > 0 && $page === $resume_page && $total_pages > 0 && $resume_page >= $total_pages) {
            neuroon_log(sprintf(
                'Neuroon: Drift resume page %d is past the end of the delta (%d pages) - restarting the delta at page 0',
                $resume_page,
                $total_pages
            ));
            self::clear_drift_resume_page();
            return true;
        }

        return false;
    }

    private static function compare_modified_products($drift_detector, $modified_products, &$counts) {
        foreach ($modified_products as $neuroon_product) {
            if (!isset($neuroon_product['externalId'])) {
                continue;
            }

            $external_id = $neuroon_product['externalId'];
            $product_row = Neuroon_Product_Sync_DB::get_product_status($external_id);

            if (!$product_row || $product_row->status !== 'SYNCED') {
                continue;
            }

            $drift_result = $drift_detector->detect_drift_from_api_data($external_id, $neuroon_product);

            if (is_wp_error($drift_result)) {
                $counts['errors']++;
                neuroon_log(sprintf('Neuroon: Drift error for product %s: %s', $external_id, $drift_result->get_error_message()));
                continue;
            }

            $counts['checked']++;

            if ($drift_result['hasDrift']) {
                Neuroon_Product_Sync_DB::set_has_changes($external_id, true);
                $counts['with_changes']++;

                neuroon_log(sprintf(
                    'Neuroon: Product %s has %d field(s) with changes: %s',
                    $external_id,
                    $drift_result['driftCount'],
                    implode(', ', array_column($drift_result['differences'], 'field'))
                ));
            }
        }
    }

    private static function finish_normal_drift_pass($complete, $counts, $pages_processed, $total_elements, $last_check, $page, $cursor_candidate) {
        if ($complete) {
            Neuroon_Product_Sync_DB::set_last_drift_detection_date($cursor_candidate);
            self::clear_drift_resume_page();
            neuroon_log(sprintf(
                'Neuroon v3.4: Drift detection completed - %d products reviewed, %d with changes, %d errors (%d pages)',
                $counts['checked'],
                $counts['with_changes'],
                $counts['errors'],
                $pages_processed
            ));
        } else {
            self::save_drift_resume_page($last_check, $page);
            neuroon_log(sprintf(
                'Neuroon v3.4: Drift detection incomplete (%d pages processed, totalElements: %d) - cursor not advanced, next run resumes at page %d',
                $pages_processed,
                $total_elements,
                $page
            ));
        }

        set_transient('neuroon_last_drift_check_stats', array(
            'timestamp' => gmdate(self::UTC_DATETIME_FORMAT),
            'checked' => $counts['checked'],
            'with_changes' => $counts['with_changes'],
            'errors' => $counts['errors'],
            'pages' => $pages_processed,
            'complete' => $complete
        ), HOUR_IN_SECONDS);
    }

    const UTC_DATETIME_FORMAT = 'Y-m-d H:i:s';

    const FULL_REVIEW_EMPTY_BATCHES_BEFORE_ABSENT = 3;

    const FULL_REVIEW_EMPTY_BATCH_RECOUNT_SECONDS = 600;

    private static function run_full_review_pass($drift_detector, $api_key, $shop_id, $review) {
        $budget   = Neuroon_Constants::DRIFT_MAX_PAGES_PER_RUN * Neuroon_Constants::DRIFT_PAGE_SIZE;
        $rows     = Neuroon_Product_Sync_DB::get_review_rows_after((int) $review['after_id'], $budget);
        $fetcher  = new Neuroon_Product_Fetcher($shop_id, $api_key);
        $progress = array(
            'stats'         => self::review_stats($review),
            'empty_batches' => self::review_counter($review, 'empty_batches'),
            'empty_at'      => self::review_counter($review, 'empty_at'),
            'cursor'        => (int) $review['after_id'],
            'stopped'       => false,
        );

        foreach (array_chunk($rows, Neuroon_Product_Fetcher::MAX_BATCH_SIZE) as $chunk) {
            if (!self::run_full_review_chunk($drift_detector, $fetcher, $chunk, $progress)) {
                break;
            }
        }

        $stats             = $progress['stats'];
        $stats['stopped']  = $progress['stopped'];
        $stats['complete'] = !$progress['stopped'] && count($rows) < $budget;
        if ($stats['complete']) {
            Neuroon_Sync_Drift::finish_full_review();
            neuroon_log(sprintf('Neuroon: full review completed - %d products reviewed, %d with changes, %d absent from the API, %d errors', $stats['checked'], $stats['with_changes'], $stats['absent'], $stats['errors']));
        }

        set_transient('neuroon_last_drift_check_stats', array_merge(array('timestamp' => gmdate(self::UTC_DATETIME_FORMAT)), $stats), HOUR_IN_SECONDS);
    }

    private static function review_stats($review) {
        return array(
            'checked'      => self::review_counter($review, 'checked'),
            'with_changes' => self::review_counter($review, 'with_changes'),
            'errors'       => self::review_counter($review, 'errors'),
            'absent'       => self::review_counter($review, 'absent'),
            'pages'        => 0,
            'complete'     => false,
        );
    }

    private static function run_full_review_chunk($drift_detector, $fetcher, $chunk, &$progress) {
        $batch = self::review_ids_to_compare($chunk);
        $progress['stats']['pages']++;

        if (!empty($batch)) {
            $remote = self::fetch_review_remote($fetcher, $batch, $progress);
            if (null === $remote) {
                $progress['stopped'] = true;
                self::save_review_progress($progress);
                return false;
            }
            self::compare_full_review_batch($drift_detector, $batch, $remote, $progress['stats']);
        }

        $progress['cursor'] = (int) end($chunk)->product_id;
        self::save_review_progress($progress);
        return true;
    }

    private static function save_review_progress($progress) {
        Neuroon_Sync_Drift::save_full_review_cursor($progress['cursor'], self::review_totals($progress['stats'], $progress));
    }

    private static function review_ids_to_compare($chunk) {
        $ids = array();
        foreach ($chunk as $row) {
            if ('SYNCING' === $row->status) {
                Neuroon_Product_Sync_DB::set_has_changes((int) $row->product_id, true);
                neuroon_log(sprintf('Neuroon: product %d is being sent now; flagged to be sent again once the send ends', (int) $row->product_id));
                continue;
            }
            $ids[] = (int) $row->product_id;
        }

        return $ids;
    }

    private static function fetch_review_remote($fetcher, $batch, &$progress) {
        $remote = $fetcher->fetch_batch($batch);
        if (is_wp_error($remote)) {
            $progress['stats']['errors']++;
            neuroon_log(sprintf('Neuroon: full review stopped, the API batch failed: %s', $remote->get_error_message()));
            return null;
        }

        if (!empty($remote) || count($batch) <= 1) {
            $progress['empty_batches'] = 0;
            $progress['empty_at'] = 0;
            return $remote;
        }

        return self::remote_answer_for_empty_batch($batch, $progress);
    }

    private static function remote_answer_for_empty_batch($batch, &$progress) {
        if (self::empty_batch_may_be_counted($progress)) {
            $progress['empty_batches']++;
            $progress['empty_at'] = time();
        }

        if ($progress['empty_batches'] < self::FULL_REVIEW_EMPTY_BATCHES_BEFORE_ABSENT) {
            $progress['stats']['errors']++;
            neuroon_log(sprintf('Neuroon: full review stopped, the API answered an empty batch of %d products (%d counted so far); it is retried in the next pass', count($batch), $progress['empty_batches']));
            return null;
        }

        neuroon_log(sprintf('Neuroon: %d products came back empty %d times; they are taken as not in Neuroon and marked for resend', count($batch), $progress['empty_batches']));
        return array();
    }

    private static function empty_batch_may_be_counted($progress) {
        $last_counted_at = (int) $progress['empty_at'];
        $clock_went_back = $last_counted_at > time();

        return 0 === $last_counted_at || $clock_went_back || time() - $last_counted_at >= self::FULL_REVIEW_EMPTY_BATCH_RECOUNT_SECONDS;
    }

    private static function review_counter($review, $key) {
        return isset($review[$key]) ? (int) $review[$key] : 0;
    }

    private static function review_totals($stats, $progress) {
        return array(
            'checked'       => $stats['checked'],
            'with_changes'  => $stats['with_changes'],
            'absent'        => $stats['absent'],
            'errors'        => $stats['errors'],
            'empty_batches' => $progress['empty_batches'],
            'empty_at'      => $progress['empty_at'],
        );
    }

    private static function covered_by_combinations($product_id) {
        $parent_id = (int) get_post_field('post_parent', (int) $product_id);

        return $parent_id > 0 && !empty(Neuroon_Combination_Index::owned_ids($parent_id, (int) $product_id));
    }

    private static function compare_full_review_batch($drift_detector, $batch, $remote, &$stats) {
        $by_external_id = array();
        foreach ((array) $remote as $item) {
            if (is_array($item) && isset($item['externalId'])) {
                $by_external_id[(string) $item['externalId']] = $item;
            }
        }

        foreach ($batch as $product_id) {
            $key = (string) $product_id;
            if (!isset($by_external_id[$key])) {
                if (self::covered_by_combinations($product_id)) {
                    continue;
                }
                Neuroon_Product_Sync_DB::set_has_changes($product_id, true);
                $stats['absent']++;
                neuroon_log(sprintf('Neuroon: product %d is SYNCED on this site but the API did not return it; marked for resend', $product_id));
                continue;
            }

            $drift = $drift_detector->detect_drift_from_api_data($product_id, $by_external_id[$key]);
            if (is_wp_error($drift)) {
                $stats['errors']++;
                neuroon_log(sprintf('Neuroon: Drift error for product %s: %s', $key, $drift->get_error_message()));
                continue;
            }

            $stats['checked']++;
            if ($drift['hasDrift']) {
                Neuroon_Product_Sync_DB::set_has_changes($product_id, true);
                $stats['with_changes']++;
            }
        }
    }

    private static function refresh_cursor_when_price_rules_changed() {
        if (!class_exists('Neuroon_Price_Rules_Fingerprint')) {
            require_once NEUROON_PLUGIN_DIR . 'includes/drift/class-neuroon-price-rules-fingerprint.php';
        }

        $current = Neuroon_Price_Rules_Fingerprint::compute();
        if (get_option(Neuroon_Price_Rules_Fingerprint::OPTION_NAME) === $current) {
            return;
        }

        Neuroon_Sync_Drift::request_full_drift_check();
        update_option(Neuroon_Price_Rules_Fingerprint::OPTION_NAME, $current, false);
        neuroon_log('Neuroon: price rules changed since the last pass, the next pass compares the whole catalogue');
    }

    private static function get_drift_resume_page($cursor) {
        $stored = get_option('neuroon_drift_resume_page', null);
        if (!is_array($stored) || !isset($stored['cursor'], $stored['page'])) {
            return 0;
        }
        if ($stored['cursor'] !== $cursor) {
            return 0;
        }
        $page = (int) $stored['page'];
        return $page > 0 ? $page : 0;
    }

    private static function save_drift_resume_page($cursor, $page) {
        $page = (int) $page;
        if ($page <= 0) {
            self::clear_drift_resume_page();
            return;
        }
        update_option('neuroon_drift_resume_page', array(
            'cursor' => $cursor,
            'page' => $page
        ), false);
    }

    private static function clear_drift_resume_page() {
        delete_option('neuroon_drift_resume_page');
    }

    /**
     * Run auto-retry (v2.0)
     *
     * Automatically retries products with ERROR status using exponential backoff.
     * Replaces auto-sync functionality from v1.x.
     */
    public static function run_auto_retry() {
        $verified = get_option('neuroon_verified', false);
        if (!$verified) {
            return;
        }

        if (!class_exists('Neuroon_Product_Sync_DB')) {
            require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-db.php';
        }

        if (!Neuroon_Product_Sync_DB::acquire_process_lock('autoretry')) {
            neuroon_log('Neuroon v3.7: Auto-retry skipped - another process is running');
            return;
        }

        try {
            self::run_auto_retry_internal();
        } finally {
            Neuroon_Product_Sync_DB::release_process_lock('autoretry');
        }
    }

    private static function run_auto_retry_internal() {
        neuroon_log('Neuroon v2.0: Starting auto-retry cron');

        if (!class_exists('Neuroon_Product_Sync_Manager')) {
            require_once NEUROON_PLUGIN_DIR . self::PRODUCT_SYNC_MANAGER_FILE;
        }

        $stats = Neuroon_Product_Sync_Manager::auto_retry_failed_products();

        neuroon_log(sprintf(
            'Neuroon v2.0: Auto-retry completed - %d products retried, %d recovered, %d still failing',
            $stats['retried'],
            $stats['fixed'],
            $stats['still_failing']
        ));

        set_transient('neuroon_last_autoretry_stats', array(
            'timestamp' => gmdate(self::UTC_DATETIME_FORMAT),
            'retried' => $stats['retried'],
            'fixed' => $stats['fixed'],
            'still_failing' => $stats['still_failing']
        ), HOUR_IN_SECONDS);
    }

    private static function autosync_may_run() {
        if (!get_option('neuroon_autosync_enabled', true)) {
            return false;
        }

        if (!get_option('neuroon_verified', false)) {
            return false;
        }

        if (!class_exists('Neuroon_Product_Sync_Manager')) {
            require_once NEUROON_PLUGIN_DIR . self::PRODUCT_SYNC_MANAGER_FILE;
        }

        return Neuroon_Product_Sync_Manager::GEM_INACTIVE !== Neuroon_Product_Sync_Manager::observe_gem_state();
    }

    /**
     * Run auto-sync (v3.3.0)
     *
     * Automatically syncs:
     * 1. New products (untracked in sync table)
     * 2. Products with PENDING status
     * 3. Products with has_changes flag
     *
     * Runs every 5 minutes, enabled by default.
     */
    public static function run_auto_sync() {
        if (!self::autosync_may_run()) {
            return;
        }

        // Block auto-sync while reconciliation is pending (v3.6.0)
        // User must complete or discard reconciliation first
        if (!class_exists('Neuroon_Product_Sync_DB')) {
            require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-db.php';
        }

        if (Neuroon_Product_Sync_DB::is_reconciliation_pending()) {
            neuroon_log('Neuroon: Auto-sync BLOCKED — reconciliation pending. Admin must open the Products tab and either complete or dismiss reconciliation. To unblock via SQL: UPDATE wp_options SET option_value="1" WHERE option_name="neuroon_reconciliation_discarded";');
            return;
        }

        // B.3.2: Try to acquire autosync lock, skip if drift is running
        if (!Neuroon_Product_Sync_DB::acquire_process_lock('autosync')) {
            neuroon_log('Neuroon v3.7: Auto-sync skipped - another process is running');
            return;
        }

        try {
            self::run_auto_sync_internal();
        } finally {
            Neuroon_Product_Sync_DB::release_process_lock('autosync');
        }
    }

    /**
     * Internal auto-sync logic (called with lock held)
     */
    private static function run_auto_sync_internal() {
        // Log start
        neuroon_log('Neuroon v3.3: Starting auto-sync cron');

        if (!class_exists('Neuroon_Product_Sync_Manager')) {
            require_once NEUROON_PLUGIN_DIR . self::PRODUCT_SYNC_MANAGER_FILE;
        }

        if (!class_exists('Neuroon_Product_Sync_DB')) {
            require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-db.php';
        }

        $queued = 0;
        $synced = 0;
        $failed = 0;
        $deleted = 0;

        $deletion_stats = Neuroon_Product_Sync_Manager::process_pending_deletions();
        $deleted = isset($deletion_stats['deleted']) ? $deletion_stats['deleted'] : 0;

        if ($deleted > 0 || (isset($deletion_stats['failed']) && $deletion_stats['failed'] > 0)) {
            neuroon_log(sprintf(
                'Neuroon v3.3: Deletions processed - %d deleted, %d failed',
                $deleted,
                isset($deletion_stats['failed']) ? $deletion_stats['failed'] : 0
            ));
        }

        // 1. Queue new untracked products (with proper variation metadata)
        $untracked = Neuroon_Product_Sync_DB::get_untracked_product_ids(500);
        if (!empty($untracked)) {
            _prime_post_caches($untracked, true, true);
        }
        foreach ($untracked as $product_id) {
            $product = wc_get_product($product_id);
            if (!$product) {
                continue;
            }
            $is_var = $product->is_type('variation');
            $parent = $is_var ? $product->get_parent_id() : null;
            if ($is_var && (!$parent || !wc_get_product($parent))) {
                continue; // orphan variation — parent deleted, skip
            }
            Neuroon_Product_Sync_DB::upsert_product_with_parent($product_id, 'PENDING', $parent, $is_var);
            Neuroon_Product_Sync_DB::update_product_type($product_id, $product->get_type());
            $queued++;
        }

        if ($queued > 0) {
            neuroon_log(sprintf('Neuroon v3.3: Queued %d new products for sync', $queued));
        }

        // 2. Queue products with has_changes flag (detected by drift detection)
        $with_changes = Neuroon_Product_Sync_DB::get_products_with_changes(100);
        $queued_changes = 0;
        foreach ($with_changes as $product_id) {
            Neuroon_Product_Sync_DB::upsert_product($product_id, 'PENDING');
            Neuroon_Product_Sync_DB::set_has_changes($product_id, false);
            $queued_changes++;
        }

        if ($queued_changes > 0) {
            neuroon_log(sprintf('Neuroon v3.6: Queued %d products with detected changes for sync', $queued_changes));
        }

        // 3. Process all pending products
        $stats = Neuroon_Product_Sync_Manager::sync_pending_products(10);
        $synced = isset($stats['products_synced']) ? $stats['products_synced'] : 0;
        $failed = isset($stats['products_failed']) ? $stats['products_failed'] : 0;

        // Log results
        neuroon_log(sprintf(
            'Neuroon v3.3: Auto-sync completed - %d new queued, %d synced, %d failed',
            $queued,
            $synced,
            $failed
        ));

        Neuroon_Product_Sync_Manager::record_last_send($stats, 'automatic', $queued);

        // A.7.1: Track consecutive failures (v3.7.0)
        $consecutive_failures = (int) get_option('neuroon_autosync_consecutive_batch_failures', 0);
        if (get_transient('neuroon_autosync_circuit_open')) {
            $consecutive_failures = max($consecutive_failures, Neuroon_Product_Sync_Manager::CIRCUIT_TRIP_AFTER_RUNS);
        }
        update_option('neuroon_autosync_consecutive_failures', $consecutive_failures);
        if ($consecutive_failures >= 5) {
            neuroon_log(sprintf(
                '[Neuroon WARNING] Auto-sync has failed %d consecutive times. Please check your API key, network connection, and Neuroon service status.',
                $consecutive_failures
            ));
        }
    }

    /**
     * Check if Action Scheduler is available
     *
     * @return bool True if Action Scheduler is available
     */
    private static function use_action_scheduler() {
        return function_exists('as_schedule_recurring_action');
    }

    /**
     * Register custom cron intervals
     */
    public static function add_cron_intervals($schedules) {
        // Dynamic intervals for auto-sync (5, 10, 15, 20, 25, 30, 35, 40, 45, 50, 55, 60 minutes)
        for ($minutes = 5; $minutes <= 60; $minutes += 5) {
            $key = 'neuroon_' . $minutes . 'min';
            $schedules[$key] = array(
                'interval' => $minutes * MINUTE_IN_SECONDS,
                'display' => self::cron_interval_label($minutes)
            );
        }

        return $schedules;
    }

    private static function cron_interval_label($minutes) {
        if (did_action('init') || doing_action('init')) {
            /* translators: %d: number of minutes between cron runs */
            return sprintf(esc_html__('Every %d minutes (Neuroon)', 'neuroon-search'), $minutes);
        }

        return sprintf('Every %d minutes (Neuroon)', $minutes);
    }

    /**
     * Get configured auto-sync interval in minutes
     *
     * @return int Interval in minutes (5-60, default 5)
     */
    public static function get_autosync_interval() {
        $interval = (int) get_option('neuroon_autosync_interval', 5);
        // Validate: must be 5-60 in steps of 5
        if ($interval < 5 || $interval > 60 || $interval % 5 !== 0) {
            $interval = 5;
        }
        return $interval;
    }

    /**
     * Reschedule auto-sync cron with new interval
     *
     * Call this when auto-sync settings change.
     */
    public static function reschedule_auto_sync() {
        // First unschedule existing auto-sync
        if (self::use_action_scheduler()) {
            as_unschedule_all_actions(self::AUTO_SYNC_HOOK);
        } else {
            $timestamp = wp_next_scheduled(self::AUTO_SYNC_HOOK);
            if ($timestamp) {
                wp_unschedule_event($timestamp, self::AUTO_SYNC_HOOK);
            }
        }

        // Re-schedule with new interval (if enabled)
        self::schedule_auto_sync();
    }

    /**
     * Get cron status (for debug/admin)
     *
     * @return array Cron status
     */
    public static function get_cron_status() {
        $status = array();
        $autosync_interval = self::get_autosync_interval();
        $scheduler_type = self::use_action_scheduler() ? 'Action Scheduler' : 'WP Cron';

        if (self::use_action_scheduler()) {
            // Status with Action Scheduler
            $drift_next = as_next_scheduled_action(self::DRIFT_DETECTION_HOOK);
            $retry_next = as_next_scheduled_action(self::AUTO_RETRY_HOOK);
            $sync_next = as_next_scheduled_action(self::AUTO_SYNC_HOOK);
        } else {
            // Status with WP Cron
            $drift_next = wp_next_scheduled(self::DRIFT_DETECTION_HOOK);
            $retry_next = wp_next_scheduled(self::AUTO_RETRY_HOOK);
            $sync_next = wp_next_scheduled(self::AUTO_SYNC_HOOK);
        }

        $status['drift_detection'] = array(
            'scheduled' => (bool) $drift_next,
            'next_run' => $drift_next ? gmdate(self::UTC_DATETIME_FORMAT, $drift_next) : null,
            'scheduler' => $scheduler_type,
            'interval' => '15 minutes'
        );

        $status['auto_retry'] = array(
            'scheduled' => (bool) $retry_next,
            'next_run' => $retry_next ? gmdate(self::UTC_DATETIME_FORMAT, $retry_next) : null,
            'scheduler' => $scheduler_type,
            'interval' => '5 minutes'
        );

        $status['auto_sync'] = array(
            'scheduled' => (bool) $sync_next,
            'next_run' => $sync_next ? gmdate(self::UTC_DATETIME_FORMAT, $sync_next) : null,
            'scheduler' => $scheduler_type,
            'interval' => sprintf('%d minutes', $autosync_interval),
            'enabled' => get_option('neuroon_autosync_enabled', true)
        );

        return $status;
    }

    /**
     * Run drift detection manually (for testing)
     */
    public static function run_manual_drift_detection() {
        $last_drift_date = Neuroon_Product_Sync_DB::get_last_drift_detection_date();
        if (!$last_drift_date) {
            return array(
                'success' => false,
                'message' => __('No products to sync.', 'neuroon-search'),
                'requires_sync' => true
            );
        }

        delete_transient('neuroon_last_drift_check_stats');
        if (null === Neuroon_Sync_Drift::get_full_review()) {
            Neuroon_Sync_Drift::request_full_drift_check();
        }
        self::run_drift_detection(true);

        $stats = get_transient('neuroon_last_drift_check_stats');
        if (!$stats || !empty($stats['stopped'])) {
            return array(
                'success' => false,
                'message' => __('The check could not run right now. Try again in a few minutes.', 'neuroon-search')
            );
        }

        return array(
            'success' => true,
            'message' => self::manual_check_message($stats),
            'stats' => $stats
        );
    }

    private static function manual_check_message($stats) {
        if (empty($stats['complete'])) {
            $message = sprintf(
                /* translators: %d: number of products checked in this pass */
                __('%d checked so far; the rest is checked automatically in the next passes', 'neuroon-search'),
                $stats['checked']
            );
        } else {
            $message = sprintf(
                /* translators: %1$d: number of products checked, %2$d: number of products with detected changes */
                __('Verification completed: %1$d products checked, %2$d with detected changes', 'neuroon-search'),
                $stats['checked'],
                isset($stats['with_changes']) ? $stats['with_changes'] : 0
            );
        }

        $absent = isset($stats['absent']) ? (int) $stats['absent'] : 0;
        if ($absent > 0) {
            $message .= ', ' . sprintf(
                /* translators: %d: number of products the API did not return, which are queued to be sent again */
                _n('%d product missing in Neuroon and queued to be sent again', '%d products missing in Neuroon and queued to be sent again', $absent, 'neuroon-search'),
                $absent
            );
        }

        return $message;
    }
}

// phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- We deliberately register sub-15min intervals (5/10/15/...) for auto-sync; the admin opts into them and a fail-safe lock prevents overlap. See add_cron_intervals() above.
add_filter('cron_schedules', array('Neuroon_Cron_Manager', 'add_cron_intervals'));

Neuroon_Cron_Manager::init();
