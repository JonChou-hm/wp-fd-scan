<?php
/**
 * AJAX handlers for admin operations.
 *
 * Contract of the policy creation handler (lflister_create_policy):
 *   sanitize tab / name / description from the POST payload.
 *   validate the tab is one of {fulfillment, return, payment, custom}.
 *   dispatch to LFLISTER_Policies::create_*_policy() - existing DAO, no direct SQL.
 *   return the new policyId, or a structured error if the DAO reports one.
 */

defined('ABSPATH') || exit;

class LFLISTER_Ajax
{
    private const RECONCILE_PREVIEW_TTL = 600;

    public static function register(): void
    {
        foreach (self::registered_actions() as $action) {
            add_action('wp_ajax_' . $action, [self::class, 'handle']);
        }
    }

    /**
     * The list of the plugin's AJAX actions, readable by something other than
     * `register()`, so a check can confirm that a button calls a registered
     * action. `LFLISTER_Tools::danger_zone_audit()` reads it.
     */
    public static function registered_actions(): array
    {
        return [
            'lflister_test_connection',
            'lflister_search_categories',
            'lflister_get_category_path',
            'lflister_get_category_aspects',
            'lflister_suggest_categories',
            'lflister_sync_categories',
            'lflister_sync_shipping',
            'lflister_export_products',
            'lflister_end_products',
            'lflister_import_orders',
            // Persists the "Look back (days)" field.
            'lflister_set_import_days',
            // Reconcile workflow.
            'lflister_reconcile_preview',
            'lflister_queue_items',
            'lflister_process_queue',
            'lflister_assign_template',
            'lflister_unassign_product',
            'lflister_validate_product',
            'lflister_run_sync',
            // Settings JSON I/O. The handlers export and import only the
            // explicit non-secret whitelist; credentials and tokens never
            // enter the document.
            'lflister_export_config',
            'lflister_import_config',
            // The "Push quantities to eBay now" button of the product page.
            'lflister_push_product_stock',
            'lflister_clean_logs',
            'lflister_get_dashboard',
            // Policies, messages, offers and orders.
            'lflister_get_policies',
            'lflister_reply_message',
            'lflister_mark_message_read',
            'lflister_mark_shipped',
            'lflister_cancel_order',
            // Refund from the Orders screen.
            'lflister_refund_order',
            'lflister_link_product',
            'lflister_lock_all',
            'lflister_unlock_all',
            'lflister_check_stock',
            'lflister_check_sold_in_stock',
            'lflister_check_small_images',
            // Read-only comparison of the local listings with live eBay.
            'lflister_audit_sync',
            // Templates and listings.
            'lflister_clone_template',
            'lflister_bulk_templates',
            // STOPPING a template is a first-class action, not a mere column
            // change.
            'lflister_stop_template',
            'lflister_resume_template',
            'lflister_search_wc_products',
            'lflister_tool_action',
            // Tool actions.
            // Template export/import.
            'lflister_export_template',
            'lflister_import_template',
            // Immediate token refresh.
            'lflister_refresh_token_now',
            'lflister_tool_optimize_logs',
            'lflister_tool_clean_archive',
            'lflister_tool_env_checks',
            'lflister_tool_specifics_conflicts',
            // Revision queue and eBay reference data.
            'lflister_tool_revision_queue',
            'lflister_tool_process_revisions',
            'lflister_tool_sync_reference',
            'lflister_tool_export_category_map',
            'lflister_tool_import_category_map',
            'lflister_delete_policy',
            // Business policy creation.
            'lflister_create_policy',
            // Inline editing and relist.
            'lflister_update_listing_price',
            'lflister_update_listing_qty',   //
            'lflister_publish_product',
            // VerifyAddItem dry run on a draft.
            'lflister_verify_listing',
            // Listing lock, bulk relist and end, stock checks, notice dismissal.
            'lflister_lock_listing',
            'lflister_bulk_relist',
            'lflister_bulk_end_listings',
            // Global end: every marketplace of a product.
            'lflister_end_product_all',
            'lflister_check_price_stock',
            'lflister_check_oos',
            // Bulk price update.
            'lflister_bulk_price_update',
            // Inline edit from the quick grid and the CSV export of the listings.
            'lflister_quickgrid_update',
            'lflister_export_listings_csv',
            // inline listing title edit
            'lflister_update_listing_title',
            // db optimizer
            'lflister_optimize_db',
            // API ping
            'lflister_ping_api',
            // bulk mark shipped
            'lflister_bulk_mark_shipped',
            // clear cache button
            'lflister_clear_cache',
            // Migration from another eBay listing plugin.
            'lflister_wplister_detect',
            'lflister_wplister_migrate',
            'lflister_wplister_cleanup',
            // Item Specifics of a template (get / set / auto_fill).
            'lflister_get_template_specifics',
            'lflister_save_template_specifics',
            'lflister_auto_fill_template_specifics',
            // Sold-out modal of the Listings screen ("End all sold-out" and
            // "Revise qty to 0").
            'lflister_bulk_action',
            // Notification snapshot for the periodic refresh.
            // One single source for the three display surfaces, including when
            // they update themselves.
            'lflister_notif_snapshot',
            // The "Clear All Sync Logs" card of the Tools and Sync Logs screens.
            'lflister_clear_all_logs',
            // The "Admin Tools" card of the Developer tab. An action missing
            // from this list never reaches the switch: WordPress answers `0`
            // first. These actions go through handle(), so the `lflister_nonce`
            // nonce + `manage_woocommerce` check applies like everywhere else.
            // lflister_purge_api_log purges the API call journal, the table that
            // grows by one row per eBay call.
            'lflister_purge_api_log',
            'lflister_tool_clear_cache',
            'lflister_tool_drop_tables',
            'lflister_tool_run_cron',
            'lflister_reconcile_template_drift',
        ];
    }

    /**
     * The lflister_listings row of a (product, template) pair.
     *
     * The manual publish/relist path only knows those two ids; the relist
     * accounting (relist_attempts, last_relist_at) lives on the listings row.
     * Returns 0 if the listing does not exist yet: a first publication is not a
     * relist and has nothing to increment.
     */
    private static function listing_id_for(int $product_id, int $template_id): int
    {
        global $wpdb;
        if ($product_id <= 0 || $template_id <= 0) return 0;
        return (int)$wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}lflister_listings
              WHERE product_id = %d AND template_id = %d
              ORDER BY id DESC LIMIT 1",
            $product_id, $template_id
        ));
    }


    /**
     * Settings that can cross the JSON configuration boundary.
     *
     * Tokens, API keys and every eBay application credential are deliberately
     * excluded. Import uses this same list, so a crafted document cannot turn
     * the backup feature into a credential writer.
     */
    private static function exportable_setting_keys(): array
    {
        $excluded = array_merge(LFLISTER_Settings::SECRET_KEYS, [
            'dev_id',
            'app_id',
            'cert_id',
            'sandbox_app_id',
            'sandbox_cert_id',
        ]);
        return array_values(array_diff(array_keys(LFLISTER_Settings::DEFAULTS), $excluded));
    }

    /**
     * Normalize ItemIDs posted by the manual reconciliation UI.
     *
     * Invalid values are reported separately so a mixed request cannot run on
     * a silently reduced scope.
     */
    private static function posted_item_ids(
        string $key = 'ebay_item_ids',
        ?array &$invalid_item_ids = null
    ): array {
        $ids = [];
        $invalid_item_ids = [];
        foreach ((array) (self::posted_field($key) ?? []) as $raw_item_id) {
            if (!is_scalar($raw_item_id)) {
                $invalid_item_ids[] = '';
                continue;
            }
            $item_id = trim((string)$raw_item_id);
            if (!preg_match('/^[0-9]{1,32}$/D', $item_id)) {
                $invalid_item_ids[] = $item_id;
                continue;
            }
            $ids[$item_id] = $item_id;
        }
        return array_values($ids);
    }

    // phpcs:disable WordPress.Security.NonceVerification -- read only from dispatch(), which handle() calls after check_ajax_referer('lflister_nonce', 'nonce') and current_user_can('manage_woocommerce').
    /**
     * One field of the AJAX request, unslashed and passed through
     * sanitize_text_field() at every depth of an array.
     *
     * Null when the field is absent, so the optional ID parsers still tell a
     * field that was not sent from a field sent empty, and an array posted
     * where one ID is expected still reaches the parser as an array, which
     * refuses it.
     *
     * @return mixed
     */
    private static function posted_field(string $key)
    {
        check_ajax_referer('lflister_nonce', 'nonce');
        if (!isset($_POST[$key])) {
            return null;
        }
        return map_deep(wp_unslash($_POST[$key]), 'sanitize_text_field');
    }

    /**
     * A JSON or CSV document posted as one field, unslashed and otherwise
     * untouched: sanitize_text_field() would strip its line breaks and its
     * percent sequences. Every caller decodes it and checks its shape; the
     * values it keeps are sanitized one by one, or sent to the eBay API as JSON.
     */
    private static function posted_document(string $key): string
    {
        check_ajax_referer('lflister_nonce', 'nonce');
        if (!isset($_POST[$key]) || !is_string($_POST[$key])) {
            return '';
        }
        return (string) filter_var(wp_unslash($_POST[$key]), FILTER_UNSAFE_RAW);
    }
    // phpcs:enable WordPress.Security.NonceVerification

    /** Stable environment marker used by the preview authorization snapshot. */
    private static function account_listing_mode(array $account): string
    {
        return strtoupper((string)($account['listing_mode'] ?? 'P')) === 'S' ? 'S' : 'P';
    }

    /** Keep the raw authorization secret out of the transient option name. */
    private static function reconcile_preview_transient_key(string $token): string
    {
        return 'lflister_reconcile_preview_' . hash('sha256', $token);
    }

    /**
     * Issue one short-lived authorization for the exact completed preview.
     *
     * Public for the standalone server contract. The AJAX endpoint remains the
     * only production caller and only invokes it after a clean full preview.
     */
    public static function issue_reconcile_preview_token(
        int $account_id,
        string $listing_mode,
        array $eligible_item_ids
    ): string {
        $user_id = (int)get_current_user_id();
        $listing_mode = strtoupper($listing_mode);
        $eligible_item_ids = LFLISTER_Sync::strict_ebay_item_ids($eligible_item_ids);
        sort($eligible_item_ids, SORT_STRING);
        if ($user_id <= 0 || $account_id <= 0 || !in_array($listing_mode, ['S', 'P'], true)) {
            throw new \UnexpectedValueException(
                esc_html__('The reconciliation preview scope is invalid.', 'lafactory-lister-for-ebay')
            );
        }

        $token = bin2hex(random_bytes(32));
        $stored = set_transient(
            self::reconcile_preview_transient_key($token),
            [
                'user_id'           => $user_id,
                'account_id'        => $account_id,
                'listing_mode'      => $listing_mode,
                'eligible_item_ids' => $eligible_item_ids,
            ],
            self::RECONCILE_PREVIEW_TTL
        );
        if (!$stored) {
            throw new \RuntimeException(
                esc_html__('The reconciliation preview could not be secured. Run the preview again.', 'lafactory-lister-for-ebay')
            );
        }
        return $token;
    }

    /**
     * Validate and consume a preview authorization before mutation.
     * Every requested ItemID must be a member of the clean preview snapshot.
     */
    public static function consume_reconcile_preview_token(
        string $token,
        int $account_id,
        string $listing_mode,
        array $requested_item_ids
    ): array {
        $token = trim($token);
        $listing_mode = strtoupper($listing_mode);
        $requested_item_ids = LFLISTER_Sync::strict_ebay_item_ids($requested_item_ids);
        sort($requested_item_ids, SORT_STRING);
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new LFLISTER_Reconcile_Preview_Exception(
                esc_html__('Run the reconciliation preview again before confirming synchronization.', 'lafactory-lister-for-ebay'),
                'reconcile_preview_required',
                422
            );
        }

        $transient_key = self::reconcile_preview_transient_key($token);
        $snapshot = get_transient($transient_key);
        $eligible_item_ids = is_array($snapshot)
            ? LFLISTER_Sync::strict_ebay_item_ids((array)($snapshot['eligible_item_ids'] ?? []))
            : [];
        sort($eligible_item_ids, SORT_STRING);
        $scope_matches = is_array($snapshot)
            && (int)($snapshot['user_id'] ?? 0) === (int)get_current_user_id()
            && (int)($snapshot['account_id'] ?? 0) === $account_id
            && (string)($snapshot['listing_mode'] ?? '') === $listing_mode
            && empty(array_diff($requested_item_ids, $eligible_item_ids));
        if (!$scope_matches) {
            throw new LFLISTER_Reconcile_Preview_Exception(
                esc_html__('The reconciliation preview no longer matches this synchronization scope. Run it again.', 'lafactory-lister-for-ebay'),
                is_array($snapshot) ? 'reconcile_preview_stale' : 'reconcile_preview_required',
                is_array($snapshot) ? 409 : 422
            );
        }
        if (!delete_transient($transient_key)) {
            throw new LFLISTER_Reconcile_Preview_Exception(
                esc_html__('Run the reconciliation preview again before confirming synchronization.', 'lafactory-lister-for-ebay'),
                'reconcile_preview_required',
                422
            );
        }
        return $snapshot;
    }

    /** Read the exact preview authorization field without scalar coercion. */
    private static function posted_reconcile_preview_token(): string
    {
        $raw_token = self::posted_field('reconcile_preview_token') ?? '';
        return is_scalar($raw_token) ? trim((string)$raw_token) : '';
    }

    /**
     * Convert one raw reconciliation detail to stable user-facing text.
     *
     * The structured detail remains available under reports.reconcile. This
     * helper protects the top-level details contract from arrays that render as
     * "[object Object]" in the modal.
     */
    private static function reconciliation_detail_message(array $detail): string
    {
        $item_id = trim((string)($detail['ebay_item_id'] ?? ''));
        $reason = trim((string)($detail['reason'] ?? ''));
        $action = trim((string)($detail['action'] ?? ''));

        if ($reason === '') {
            if ($action === 'reactivate') {
                $description = __('listing was reactivated in the local mirror', 'lafactory-lister-for-ebay');
            } elseif ($action === 'insert') {
                $description = __('listing was inserted into the local mirror', 'lafactory-lister-for-ebay');
            } else {
                $description = __('reconciliation completed', 'lafactory-lister-for-ebay');
            }
        } elseif (strpos($reason, 'title_ambiguous') === 0) {
            $description = __('the title matches more than one WooCommerce product', 'lafactory-lister-for-ebay');
        } else {
            $descriptions = [
                'not_active'               => __('listing is not active on eBay', 'lafactory-lister-for-ebay'),
                'get_item_failed'           => __('GetItem could not verify the listing', 'lafactory-lister-for-ebay'),
                'missing_from_active_list'  => __('listing was not returned in the active-listing scope', 'lafactory-lister-for-ebay'),
                'already_active'            => __('listing is already active locally', 'lafactory-lister-for-ebay'),
                'get_item_mismatch'         => __('GetItem returned a different listing', 'lafactory-lister-for-ebay'),
                'no_product_match'          => __('no WooCommerce product match was found', 'lafactory-lister-for-ebay'),
                'no_template'               => __('no eBay template could be resolved', 'lafactory-lister-for-ebay'),
                'product_template_conflict' => __('the product and template are already associated with another listing', 'lafactory-lister-for-ebay'),
                'persistence_failed'        => __('the verified listing could not be saved locally', 'lafactory-lister-for-ebay'),
            ];
            $description = $descriptions[$reason]
                ?? ucfirst(str_replace('_', ' ', $reason));
        }

        $subject = $item_id !== ''
            ? sprintf(
                /* translators: %s: eBay ItemID */
                __('eBay item %s', 'lafactory-lister-for-ebay'), esc_html($item_id))
            : __('eBay listing', 'lafactory-lister-for-ebay');
        $message = sprintf(
            /* translators: 1: listing identifier, 2: reconciliation result */
            __('%1$s: %2$s.', 'lafactory-lister-for-ebay'), esc_html($subject),
            esc_html($description));

        $error = trim((string)($detail['error'] ?? ''));
        if ($error !== '') {
            $message .= ' ' . sprintf(
                /* translators: %s: remote or persistence failure reason */
                __('Reason: %s', 'lafactory-lister-for-ebay'), esc_html($error));
        }
        return $message;
    }

    /**
     * Whether at least one end operation changed eBay, even if its local mirror
     * proof failed. This is a partial effect, never a clean failure.
     */
    private static function has_remote_end_effect(array $results): bool
    {
        foreach ($results as $result) {
            if (is_array($result) && !empty($result['remote_ended'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Send a migration summary in an envelope that matches its outcome.
     *
     * The summary is sent in full (the Tools card prints it verbatim); the
     * envelope and the HTTP status carry the result: LFLISTER_HTTP_UPSTREAM_FAILED (424) when nothing ran,
     * 207 when some rows failed, 200 only when every row read was written or
     * skipped on purpose.
     */
    private static function send_migration_summary(array $summary): void
    {
        if (!empty($summary['error'])) {
            $summary['message'] = (string)$summary['error'];
            wp_send_json_error($summary, LFLISTER_HTTP_UPSTREAM_FAILED);
        }
        $failed = 0;
        foreach (['templates', 'listings', 'orders'] as $section) {
            $failed += count((array)($summary[$section]['errors'] ?? []));
        }
        if ($failed > 0) {
            $summary['failed']  = $failed;
            $summary['message'] = sprintf(
                /* translators: %d: number of rows that failed to migrate */
                __('%d rows failed to migrate. See the errors below.', 'lafactory-lister-for-ebay'), (int)$failed);
            wp_send_json_error($summary, 207);
        }
        wp_send_json_success($summary);
    }

    /**
     * Emit a truthful HTTP/JSON contract for one remote mutation.
     *
     * A domain result containing ok=false must never be wrapped in WordPress
     * success=true. Conflicts stay retryable (409), invalid input is 422, and
     * remote/API failures are LFLISTER_HTTP_UPSTREAM_FAILED (424, not 502: a CDN
     * replaces an origin 502 with its own page and the reason is lost).
     */
    private static function send_mutation_result(array $result, string $fallback, string $success = ''): void
    {
        // $fallback names the failure; a success without its own message
        // takes $success, never the failure text.
        if (!empty($result['ok'])) {
            $result['ok'] = true;
            if (empty($result['message'])) {
                $result['message'] = $success !== '' ? $success : __('Done.', 'lafactory-lister-for-ebay');
            }
            wp_send_json_success($result, 200);
        }

        $code = sanitize_key((string)($result['code'] ?? 'remote_error'));
        $message = trim((string)($result['message'] ?? $result['error'] ?? $fallback));
        if ($message === '') {
            $message = $fallback;
        }
        $result['ok'] = false;
        $result['code'] = $code;
        $result['message'] = $message;
        $http_status = isset($result['http_status']) ? (int)$result['http_status'] : 0;
        if ($http_status < 400 || $http_status > 599) {
            if (in_array($code, ['mutation_busy', 'selection_conflict', 'domain_conflict'], true)) {
                $http_status = 409;
            } elseif (in_array($code, ['invalid_request', 'missing_account', 'missing_token'], true)) {
                $http_status = 422;
            } else {
                $http_status = LFLISTER_HTTP_UPSTREAM_FAILED;
            }
        }
        wp_send_json_error($result, $http_status);
    }
    /**
     * Stable reconciliation result used by both the standalone endpoint and
     * the combined manual-sync endpoint.
     */
    private static function reconciliation_payload(array $report, array $requested_item_ids): array
    {
        $inserted = 0;
        $reactivated = 0;
        $errors = array_values((array)($report['errors'] ?? []));
        $changed_item_ids = array_values((array)($report['changed_item_ids'] ?? []));
        $unchanged_item_ids = array_values((array)($report['unchanged_item_ids'] ?? []));
        $unresolved_item_ids = array_values((array)($report['unresolved_item_ids'] ?? []));
        $failed_item_ids = array_values((array)($report['failed_item_ids'] ?? []));
        $verified_item_ids = array_values((array)($report['verified_item_ids'] ?? []));

        foreach ((array)($report['accounts'] ?? []) as $account) {
            $inserted += (int)($account['inserted'] ?? 0);
            $reactivated += (int)($account['reactivated'] ?? 0);
            $errors = array_merge($errors, (array)($account['errors'] ?? []));
            $changed_item_ids = array_merge(
                $changed_item_ids,
                (array)($account['changed_item_ids'] ?? [])
            );
            $unchanged_item_ids = array_merge(
                $unchanged_item_ids,
                (array)($account['unchanged_item_ids'] ?? [])
            );
            $unresolved_item_ids = array_merge(
                $unresolved_item_ids,
                (array)($account['unresolved_item_ids'] ?? [])
            );
            $failed_item_ids = array_merge(
                $failed_item_ids,
                (array)($account['failed_item_ids'] ?? [])
            );
            $verified_item_ids = array_merge(
                $verified_item_ids,
                (array)($account['verified_item_ids'] ?? [])
            );
        }

        $requested_item_ids = array_values(array_unique(array_map('strval', $requested_item_ids)));
        $changed_item_ids = array_values(array_unique(array_map('strval', $changed_item_ids)));
        $unchanged_item_ids = array_values(array_unique(array_map('strval', $unchanged_item_ids)));
        $unresolved_item_ids = array_values(array_unique(array_map('strval', $unresolved_item_ids)));
        $failed_item_ids = array_values(array_unique(array_map('strval', $failed_item_ids)));
        $verified_item_ids = array_values(array_unique(array_map('strval', $verified_item_ids)));
        $errors = array_values(array_unique(array_filter(array_map('strval', $errors))));

        $status = (string)($report['status'] ?? '');
        if (!in_array($status, [LFLISTER_Sync::STATUS_OK, LFLISTER_Sync::STATUS_WARNING, LFLISTER_Sync::STATUS_ERROR], true)) {
            $satisfied_item_ids = array_values(array_unique(array_merge($changed_item_ids, $unchanged_item_ids)));
            $has_problem = !empty($errors) || !empty($unresolved_item_ids) || !empty($failed_item_ids)
                || count($satisfied_item_ids) !== count($requested_item_ids);
            $status = $has_problem
                ? (!empty($satisfied_item_ids) ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_ERROR)
                : LFLISTER_Sync::STATUS_OK;
        }

        return [
            'status'              => $status,
            'ok'                  => $status === LFLISTER_Sync::STATUS_OK,
            'partial'             => $status === LFLISTER_Sync::STATUS_WARNING,
            'report'              => $report,
            'requested'           => count($requested_item_ids),
            'requested_item_ids'  => $requested_item_ids,
            'verified_item_ids'   => $verified_item_ids,
            'changed_item_ids'    => $changed_item_ids,
            'unchanged_item_ids'  => $unchanged_item_ids,
            'unresolved_item_ids' => $unresolved_item_ids,
            'failed_item_ids'     => $failed_item_ids,
            'inserted'            => $inserted,
            'reactivated'         => $reactivated,
            'errors'              => $errors,
            'message'             => sprintf(
                /* translators: 1: inserted listings, 2: reactivated listings */
                __('Reconciliation finished: %1$d inserted, %2$d reactivated.', 'lafactory-lister-for-ebay'), (int)$inserted,
                (int)$reactivated),
        ];
    }

    public static function handle(): void
    {
        check_ajax_referer('lflister_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => __('Permission denied.', 'lafactory-lister-for-ebay')], 403);
        }

        $action = sanitize_text_field(wp_unslash($_POST['action'] ?? $_GET['action'] ?? ''));

        // A failure of the eBay API is a NORMAL case, not a server failure.
        // Without this net, an ApiException would travel up to WordPress and
        // come out as HTTP 500: the browser would receive no JSON, so no
        // reason to display.
        //
        // The net is set on handle() and not on a case: EVERY case (queue_items,
        // process_queue, export, sync...) talks to eBay and shares exactly the
        // same risk.
        try {
            self::dispatch($action);
        } catch (\Throwable $e) {
            // wp_send_json_*() ends with wp_die(), which can THROW a
            // WPDieException instead of killing the process when a die handler
            // is set. Catching it here would turn every normal response into
            // an error, so it is let through.
            if ($e instanceof \WPDieException) {
                throw $e;
            }
            $busy = $e instanceof \LFLISTER_Mutation_Busy_Exception;
            $conflict = $e instanceof \LFLISTER_Selection_Conflict_Exception;
            $preview_conflict = $e instanceof \LFLISTER_Reconcile_Preview_Exception;
            lflister_log('[LaFactory Lister WC][ajax] ' . $action . ' FAILED: ' . $e->getMessage());
            wp_send_json_error([
                'message' => $e->getMessage(),
                'action'  => $action,
                'code'    => $preview_conflict
                    ? $e->ajax_code()
                    : ($busy ? 'mutation_busy' : ($conflict ? 'selection_conflict' : 'exception')),
                'status'  => class_exists('LFLISTER_Sync')
                    ? ($busy || $conflict ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_ERROR)
                    : ($busy || $conflict ? 'warning' : 'error'),
            ], $preview_conflict
                ? $e->http_status()
                : ($e instanceof \UnexpectedValueException ? 422 : ($busy || $conflict ? 409 : 500)));
        }
    }

    /**
     * The action switch. Kept apart from handle() so that the latter can
     * wrap it in a try/catch: the wp_send_json_*() calls do exit(), so the code
     * after the switch is only reached if no case answered.
     */
    // phpcs:disable WordPress.Security.NonceVerification -- handle() is the only caller and it verifies the nonce first: check_ajax_referer('lflister_nonce', 'nonce') then current_user_can('manage_woocommerce'). The sniff does not follow a call across a method boundary, so it reports every $_POST read of the switch.
    private static function dispatch(string $action): void
    {
        // Every field below is read in this function: the request is checked here too.
        check_ajax_referer('lflister_nonce', 'nonce');
        switch ($action) {

            // test_connection() records the connection history itself, from
            // its own $result['ok'].
            //
            // A caller that does not explicitly ask for `live=1` receives the
            // KNOWN state, without touching eBay: a health check is not
            // relaunched every time a dashboard chip refreshes. The safeguard
            // is here, on the server side, so that no display surface can
            // bypass it.
            case 'lflister_test_connection':
                $live = !empty($_POST['live']) || !empty($_GET['live']);
                if (!$live) {
                    wp_send_json_success(LFLISTER_Tools::connection_status());
                }
                $connection = LFLISTER_Tools::test_connection(
                    LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'))
                );
                if (!empty($connection['ok'])) {
                    wp_send_json_success($connection, 200);
                }
                wp_send_json_error(
                    $connection,
                    ($connection['state'] ?? '') === 'no_account' ? 422 : LFLISTER_HTTP_UPSTREAM_FAILED
                );
                break;

            case 'lflister_search_categories':
                $query   = sanitize_text_field(wp_unslash($_POST['query'] ?? $_POST['q'] ?? ''));
                $site_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('site_id'));
                wp_send_json_success(LFLISTER_Categories::search($query, $site_id));
                break;

            case 'lflister_get_category_path':
                $cat_id  = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('category_id'));
                $site_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('site_id'));
                wp_send_json_success(['path' => LFLISTER_Categories::get_path($cat_id, $site_id)]);
                break;

            case 'lflister_get_category_aspects':
                $cat_id  = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('category_id'));
                $site_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('site_id'));
                wp_send_json_success(LFLISTER_Categories::get_aspects($cat_id, $site_id));
                break;

            // Item Specifics of a template: read, write and auto-fill.
            case 'lflister_get_template_specifics': {
                $tid = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                if (!$tid) { wp_send_json_error(['message' => __('template_id required', 'lafactory-lister-for-ebay')]); }
                $tpl = LFLISTER_Templates::get($tid);
                if (!$tpl) { wp_send_json_error(['message' => sprintf(
                    /* translators: %d: template ID */
                    __('Template #%d not found', 'lafactory-lister-for-ebay'), (int)$tid)]); }
                $raw = (string)($tpl['item_specifics'] ?? '');
                $arr = json_decode($raw, true);
                wp_send_json_success([
                    'template_id'    => $tid,
                    'name'           => $tpl['name'] ?? '',
                    'item_specifics' => is_array($arr) ? $arr : [],
                ]);
                break;
            }

            case 'lflister_save_template_specifics': {
                $tid = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                $raw = self::posted_document('specifics_json');
                if (!$tid) { wp_send_json_error(['message' => __('template_id required', 'lafactory-lister-for-ebay')]); }
                if ($raw === '') { wp_send_json_error(['message' => __('specifics_json required', 'lafactory-lister-for-ebay')]); }
                $decoded = json_decode($raw, true);
                if (!is_array($decoded)) { wp_send_json_error(['message' => __('Invalid JSON', 'lafactory-lister-for-ebay')]); }
                $norm = [];
                foreach ($decoded as $k => $v) {
                    if (is_array($v) && isset($v['name'])) {
                        $norm[] = ['name' => sanitize_text_field((string)$v['name']), 'value' => sanitize_text_field((string)($v['value'] ?? ''))];
                    } else {
                        $norm[] = ['name' => sanitize_text_field((string)$k), 'value' => sanitize_text_field(is_scalar($v) ? (string)$v : '')];
                    }
                }
                $saved_template_id = LFLISTER_Templates::save(['item_specifics' => wp_json_encode($norm, JSON_UNESCAPED_UNICODE)], $tid);
                if ($saved_template_id <= 0) {
                    wp_send_json_error([
                        'code' => 'local_write_failed',
                        'message' => __('The template specifics could not be saved.', 'lafactory-lister-for-ebay'),
                    ], 500);
                }
                wp_send_json_success(['saved' => count($norm), 'specifics' => $norm]);
                break;
            }

            case 'lflister_auto_fill_template_specifics': {
                $tid = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                $pid = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('product_id'));
                $save = !empty($_POST['save']);
                if (!$tid) { wp_send_json_error(['message' => __('template_id required', 'lafactory-lister-for-ebay')]); }
                $tpl = LFLISTER_Templates::get($tid);
                if (!$tpl) { wp_send_json_error(['message' => sprintf(
                    /* translators: %d: template ID */
                    __('Template #%d not found', 'lafactory-lister-for-ebay'), (int)$tid)]); }
                if (!$pid) {
                    // First product assigned to the template
                    global $wpdb;
                    $pid = (int)$wpdb->get_var($wpdb->prepare(
                        "SELECT product_id FROM {$wpdb->prefix}lflister_template_products WHERE template_id = %d ORDER BY product_id LIMIT 1",
                        $tid
                    ));
                }
                if (!$pid) { wp_send_json_error(['message' => __('No product available (assign one or pass product_id)', 'lafactory-lister-for-ebay')]); }
                $merged = method_exists('LFLISTER_Advanced', 'auto_map_specifics')
                    ? LFLISTER_Advanced::auto_map_specifics($pid, (int)($tpl['category'] ?? 0), (int)($tpl['site_id'] ?? 0))
                    : (function() use ($tpl) {
                        // Minimal fallback: return the existing ones
                        $arr = json_decode((string)($tpl['item_specifics'] ?? ''), true);
                        return is_array($arr) ? $arr : [];
                    })();
                $arr_merged = [];
                foreach ($merged as $k => $v) {
                    // auto_map_specifics() writes Name/Value, the stored form is name/value.
                    if (is_array($v) && (isset($v['name']) || isset($v['Name']))) {
                        $value = $v['value'] ?? $v['Value'] ?? '';
                        $arr_merged[] = [
                            'name'  => sanitize_text_field((string)($v['name'] ?? $v['Name'])),
                            'value' => sanitize_text_field(is_array($value) ? implode(', ', array_map('strval', $value)) : (string)$value),
                        ];
                    } elseif (is_scalar($v)) {
                        $arr_merged[] = ['name' => sanitize_text_field((string)$k), 'value' => sanitize_text_field((string)$v)];
                    }
                }
                $saved = false;
                if ($save && $arr_merged) {
                    $saved = LFLISTER_Templates::save(['item_specifics' => wp_json_encode($arr_merged, JSON_UNESCAPED_UNICODE)], $tid) > 0;
                    if (!$saved) {
                        wp_send_json_error([
                            'code' => 'local_write_failed',
                            'message' => __('The generated specifics could not be saved.', 'lafactory-lister-for-ebay'),
                        ], 500);
                    }
                }
                wp_send_json_success([
                    'generated' => count($arr_merged),
                    'saved'     => $saved,
                    'specifics' => $arr_merged,
                ]);
                break;
            }

            case 'lflister_suggest_categories': {
                $query   = sanitize_text_field(wp_unslash($_POST['query'] ?? ''));
                $site_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('site_id'));
                $sugg    = LFLISTER_Categories::suggest($query, $site_id);
                // A failure does not disguise itself as an empty list. If the
                // eBay call crashed, the UI receives an error with its reason
                // instead of a misleading "no suggestion".
                $sugg_err = LFLISTER_Categories::suggest_last_error();
                if (empty($sugg) && $sugg_err !== '') {
                    wp_send_json_error([
                        'code'    => 'suggest_failed',
                        'message' => sprintf(
                            /* translators: %s: reason returned by the eBay API */
                            __('Category suggestions unavailable: %s', 'lafactory-lister-for-ebay'), esc_html($sugg_err)),
                    ]);
                }
                wp_send_json_success($sugg);
                break;
            }

            case 'lflister_sync_categories':
                $site_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('site_id'));
                // A refusal from eBay never comes out green with "0", nor
                // does an empty tree: LFLISTER_Categories::sync() fills $cat_error
                // in that case too.
                $cat_error = null;
                $count = LFLISTER_Categories::sync($site_id, $cat_error);
                if ($cat_error !== null || $count < 1) {
                    wp_send_json_error([
                        'message' => $cat_error !== null ? $cat_error : __('The category sync imported nothing and gave no reason.', 'lafactory-lister-for-ebay'),
                        'synced'  => 0,
                        'site_id' => $site_id,
                    ]);
                }
                wp_send_json_success(['synced' => $count, 'site_id' => $site_id]);
                break;

            case 'lflister_sync_shipping':
                $site_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('site_id'));
                // Success only when shipping services were actually synced.
                $ship_error = null;
                $count = LFLISTER_Shipping::sync($site_id, 0, $ship_error);
                if ($ship_error !== null || $count < 1) {
                    wp_send_json_error([
                        'message' => $ship_error !== null ? $ship_error : __('The shipping sync imported nothing and gave no reason.', 'lafactory-lister-for-ebay'),
                        'synced'  => 0,
                        'site_id' => $site_id,
                    ]);
                }
                wp_send_json_success(['synced' => $count, 'site_id' => $site_id]);
                break;

            case 'lflister_export_products':
                $template_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                $product_ids = LFLISTER_Sync::strict_positive_ids(
                    (self::posted_field('product_ids') ?? [])
                );
                if (empty($product_ids)) {
                    throw new \UnexpectedValueException(esc_html__('Select at least one product.', 'lafactory-lister-for-ebay'));
                }

                $template = LFLISTER_Templates::get($template_id);
                if (!$template) {
                    wp_send_json_error(['message' => __('Template not found', 'lafactory-lister-for-ebay')]);
                }

                // A click in the admin is an EXPLICIT
                // request. A product at stock 0 therefore comes back as
                // "confirmation required", not as a flat refusal; the refusal
                // stays absolute if the template is stopped.
                $result = LFLISTER_Export::export_products($template, $product_ids, [
                    'origin'    => 'manual',
                    'confirmed' => !empty($_POST['confirm_zero_stock']),
                ]);
                $requested = count($product_ids);
                $published = (int)($result['success'] ?? 0);
                $needs_confirmation = (array)($result['needs_confirmation'] ?? []);
                $failed = (int)($result['failed'] ?? 0);
                $held = (int)($result['held'] ?? 0);
                $warnings = (array)($result['warnings'] ?? []);
                $errors = array_values(array_unique(array_filter(array_map(
                    'strval',
                    (array)($result['errors'] ?? [])
                ))));
                $fatal = trim((string)($result['fatal'] ?? ''));
                $complete = $published === $requested
                    && empty($needs_confirmation)
                    && $failed === 0
                    && $held === 0
                    && $fatal === ''
                    && empty($warnings)
                    && empty($errors);
                $partial = $published > 0 && !$complete;
                $result = array_merge($result, [
                    'status' => $complete
                        ? LFLISTER_Sync::STATUS_OK
                        : ($partial || !empty($needs_confirmation)
                            ? LFLISTER_Sync::STATUS_WARNING
                            : LFLISTER_Sync::STATUS_ERROR),
                    'ok' => $complete,
                    'partial' => $partial,
                    'requested' => $requested,
                    'published' => $published,
                    'message' => sprintf(
                        /* translators: 1: published products, 2: requested products */
                        __('Publish operation: %1$d of %2$d product(s) confirmed by eBay.', 'lafactory-lister-for-ebay'), (int)$published,
                        (int)$requested),
                ]);
                // Confirmation is a deliberate handshake, not an API failure.
                // Keep wp_json success=true so the client opens its confirmation
                // dialog, while status/ok still describe the mutation truthfully.
                if (!empty($needs_confirmation)) {
                    wp_send_json_success($result, $partial ? 207 : 200);
                }
                if ($complete) {
                    wp_send_json_success($result, 200);
                }
                if ($partial) {
                    wp_send_json_success($result, 207);
                }
                $result['code'] = (string)($result['code'] ?? '');
                if ($result['code'] === '') {
                    $result['code'] = $held > 0 && $failed === 0 && $fatal === ''
                        ? 'publication_held'
                        : 'remote_error';
                }
                wp_send_json_error($result, in_array($result['code'], ['publication_held', 'mutation_busy'], true) ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED);
                break;

            case 'lflister_end_products':
                $template_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                $product_ids = LFLISTER_Sync::strict_positive_ids(
                    (self::posted_field('product_ids') ?? [])
                );
                if ($template_id <= 0 || empty($product_ids)) {
                    $message = __('Select a template and at least one product.', 'lafactory-lister-for-ebay');
                    wp_send_json_error([
                        'status' => LFLISTER_Sync::STATUS_ERROR,
                        'ok' => false,
                        'partial' => false,
                        'requested_product_ids' => $product_ids,
                        'ended' => [],
                        'errors' => [$message],
                        'results' => [],
                        'message' => $message,
                    ], 422);
                }
                $result = LFLISTER_Export::end_products($product_ids, $template_id);
                $ended_product_ids = array_values(array_unique(array_map(
                    'intval',
                    (array)($result['ended'] ?? [])
                )));
                $errors = array_values(array_unique(array_filter(array_map(
                    'strval',
                    (array)($result['errors'] ?? [])
                ))));
                $complete = count($ended_product_ids) === count($product_ids) && empty($errors);
                $has_remote_effect = self::has_remote_end_effect((array)($result['results'] ?? []));
                $status = $complete
                    ? LFLISTER_Sync::STATUS_OK
                    : (!empty($ended_product_ids) || $has_remote_effect
                        ? LFLISTER_Sync::STATUS_WARNING
                        : LFLISTER_Sync::STATUS_ERROR);
                $payload = array_merge($result, [
                    'status'                => $status,
                    'ok'                    => $status === LFLISTER_Sync::STATUS_OK,
                    'partial'               => $status === LFLISTER_Sync::STATUS_WARNING,
                    'template_id'           => $template_id,
                    'requested_product_ids' => $product_ids,
                    'ended'                 => $ended_product_ids,
                    'errors'                => $errors,
                    'message'               => sprintf(
                        /* translators: 1: ended products, 2: requested products */
                        __('End operation: %1$d of %2$d product listing(s) confirmed.', 'lafactory-lister-for-ebay'),
                        count($ended_product_ids),
                        count($product_ids)
                    ),
                ]);
                if ($status === LFLISTER_Sync::STATUS_ERROR) {
                    $result_rows = (array)($payload['results'] ?? []);
                    $busy_only = !empty($result_rows)
                        && count(array_filter($result_rows, static function (array $row): bool {
                            return ($row['code'] ?? '') === 'mutation_busy';
                        })) === count($result_rows);
                    wp_send_json_error($payload, $busy_only ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED);
                }
                wp_send_json_success($payload, $status === LFLISTER_Sync::STATUS_WARNING ? 207 : 200);
                break;

            // The badge refresh reads THIS handler, so exactly
            // the same source as the initial server rendering.
            case 'lflister_notif_snapshot':
                wp_send_json_success(LFLISTER_Notifications::snapshot(true));
                break;

            // "Imported: 0, Skipped: 0" in green would not say what happened.
            // Green must mean "I managed to ask", not "I have nothing to say":
            // the server writes the verdict (it is the only one that knows
            // whether the call succeeded), and the JS merely displays it.
            case 'lflister_import_orders':
                // Same bound as the field and as LFLISTER_Import::set_lookback_days()
                // (1-90), so the window announced to the merchant is the one
                // that goes out to eBay.
                $account_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'));
                if ($account_id <= 0 || !LFLISTER_OAuth::get_account($account_id)) {
                    wp_send_json_error([
                        'code'    => 'invalid_account',
                        'message' => __('Select an existing eBay account before importing orders.', 'lafactory-lister-for-ebay'),
                        'status'  => LFLISTER_Sync::STATUS_ERROR,
                        'ok'      => false,
                    ], 422);
                }
                // Only the Import screen's look-back field is the merchant's
                // saved choice (persist_days); the Orders screen imports the
                // period it shows without overwriting that choice.
                $days = !empty($_POST['persist_days'])
                    ? LFLISTER_Import::set_lookback_days(absint($_POST['days'] ?? 30))
                    : max(1, min(90, absint($_POST['days'] ?? LFLISTER_Import::lookback_days_display())));
                $result = LFLISTER_Import::import_orders($days, 'manual', $account_id);
                $result['days'] = $days;
                $result['account_id'] = $account_id;

                $errors  = (array)($result['errors'] ?? []);
                if (!empty($errors)) {
                    $partial = (int)($result['accounts_succeeded'] ?? 0) > 0;
                    $result['message'] = $partial
                        /* translators: %s: first error message */
                        ? sprintf(__('Order import partially completed: %s', 'lafactory-lister-for-ebay'), esc_html((string)reset($errors)))
                        : sprintf(
                            /* translators: 1: number of days, 2: first error message */
                            __('Import failed over the last %1$d days: %2$s', 'lafactory-lister-for-ebay'), (int)$days, esc_html((string)reset($errors)));
                    $result['status'] = $partial ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_ERROR;
                    if ($partial) {
                        wp_send_json_success($result, 207);
                    }
                    wp_send_json_error($result, LFLISTER_HTTP_UPSTREAM_FAILED);
                }
                // "No account" is a run that reached no account at all. The
                // other notices are informational ("order X cancelled on eBay,
                // WooCommerce order closed") and travel with a success.
                if ((int)($result['accounts_total'] ?? 0) === 0) {
                    $result['status'] = LFLISTER_Sync::STATUS_SKIPPED;
                    $result['message'] = __('No eBay account is connected yet, so nothing could be imported. Connect an account first.', 'lafactory-lister-for-ebay');
                    wp_send_json_error($result, 422);
                }
                $result['status'] = LFLISTER_Sync::STATUS_OK;
                if ((int)$result['imported'] === 0 && (int)$result['skipped'] === 0) {
                    $result['message'] = sprintf(
                        /* translators: %d: number of days */
                        _n('eBay answered: no order in the last %d day.',
                           'eBay answered: no order in the last %d days.', $days, 'lafactory-lister-for-ebay'), (int)$days);
                } else {
                    $result['message'] = sprintf(
                        /* translators: 1: imported count, 2: already present count, 3: number of days */
                        __('%1$d order(s) imported, %2$d already present (last %3$d days).', 'lafactory-lister-for-ebay'), (int)$result['imported'], (int)$result['skipped'], (int)$days);
                }
                wp_send_json_success($result);
                break;

            // The window choice is an act in its own right - it is step 2
            // of the wizard. It is persisted as soon as the merchant makes it,
            // without waiting for them to launch an import.
            case 'lflister_set_import_days':
                $days = LFLISTER_Import::set_lookback_days(absint($_POST['days'] ?? 30));
                wp_send_json_success(['days' => $days]);
                break;

            // Reconcile preview (dry run).
            // Returns a full report with details (ItemID + SKU + product_id +
            // template_id + title) so the UI can show the user a checkbox table
            // of what WOULD be imported. No DB writes.
            case 'lflister_reconcile_preview':
                // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- an eBay batch runs for minutes; without this the host's default kills the request mid-write and leaves the queue half-processed.
                @set_time_limit(300);
                $account_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'));
                $account = $account_id > 0 ? LFLISTER_OAuth::get_account($account_id) : null;
                if (!$account) {
                    wp_send_json_error([
                        'message' => __('Select an existing eBay account before reconciliation.', 'lafactory-lister-for-ebay'),
                        'status'  => LFLISTER_Sync::STATUS_ERROR,
                        'ok'      => false,
                    ], 422);
                }
                $report = LFLISTER_Sync::reconcile_live_listings($account_id, true);
                $preview_errors = [];
                $candidate_count = 0;
                $covered_account_ids = [];
                foreach ((array)($report['accounts'] ?? []) as $preview_account) {
                    $covered_account_ids[] = (int)($preview_account['account_id'] ?? 0);
                    $preview_errors = array_merge(
                        $preview_errors,
                        (array)($preview_account['errors'] ?? [])
                    );
                    foreach ((array)($preview_account['details'] ?? []) as $detail) {
                        if (empty($detail['reason'])) {
                            $candidate_count++;
                        }
                    }
                }
                $covered_account_ids = array_values(array_unique($covered_account_ids));
                if ($covered_account_ids !== [$account_id]) {
                    $preview_errors[] = __('The selected eBay account was not fully covered by the reconciliation preview.', 'lafactory-lister-for-ebay');
                }
                $preview_errors = array_values(array_unique(array_filter(array_map(
                    'strval',
                    $preview_errors
                ))));
                $report['errors'] = $preview_errors;
                $report['candidate_count'] = $candidate_count;
                $report['status'] = empty($preview_errors)
                    ? LFLISTER_Sync::STATUS_OK
                    : ($candidate_count > 0 ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_ERROR);
                $report['ok'] = $report['status'] === LFLISTER_Sync::STATUS_OK;
                $report['partial'] = $report['status'] === LFLISTER_Sync::STATUS_WARNING;
                if ($report['status'] === LFLISTER_Sync::STATUS_ERROR) {
                    $report['message'] = __('eBay reconciliation preview failed.', 'lafactory-lister-for-ebay');
                    wp_send_json_error($report, LFLISTER_HTTP_UPSTREAM_FAILED);
                }
                if ($report['status'] === LFLISTER_Sync::STATUS_OK) {
                    $candidate_item_ids = [];
                    foreach ((array)($report['accounts'] ?? []) as $preview_account) {
                        foreach ((array)($preview_account['details'] ?? []) as $detail) {
                            if (empty($detail['reason']) && isset($detail['ebay_item_id'])) {
                                $candidate_item_ids[] = (string)$detail['ebay_item_id'];
                            }
                        }
                    }
                    $report['reconcile_preview_token'] = self::issue_reconcile_preview_token(
                        $account_id,
                        self::account_listing_mode($account),
                        $candidate_item_ids
                    );
                }
                wp_send_json_success(
                    $report,
                    $report['status'] === LFLISTER_Sync::STATUS_WARNING ? 207 : 200
                );
                break;

            case 'lflister_queue_items':
                $page = max(1, absint($_POST['page'] ?? 1));
                $window = absint($_POST['window'] ?? 0);
                $offset = min(absint($_POST['offset'] ?? 0), LFLISTER_Import::QUEUE_PAGE_SIZE);
                $account_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'));
                if ($account_id <= 0 || !LFLISTER_OAuth::get_account($account_id)) {
                    wp_send_json_error(['code' => 'invalid_account', 'message' => __('Select an existing eBay account.', 'lafactory-lister-for-ebay')], 422);
                }
                $result = LFLISTER_Import::queue_items($page, LFLISTER_Import::QUEUE_PAGE_SIZE, $window,
                    LFLISTER_Import::QUEUE_LOOKBACK_DAYS, $account_id, $offset, LFLISTER_Import::QUEUE_REQUEST_BUDGET);
                if (($result['status'] ?? '') === LFLISTER_Sync::STATUS_ERROR) {
                    wp_send_json_error($result, LFLISTER_HTTP_UPSTREAM_FAILED);
                }
                wp_send_json_success($result, ($result['status'] ?? '') === LFLISTER_Sync::STATUS_WARNING ? 207 : 200);
                break;

            case 'lflister_process_queue':
                $batch = absint($_POST['batch_size'] ?? 50);
                $account_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'));
                if ($account_id <= 0 || !LFLISTER_OAuth::get_account($account_id)) {
                    wp_send_json_error(['code' => 'invalid_account', 'message' => __('Select an existing eBay account.', 'lafactory-lister-for-ebay')], 422);
                }
                $result = LFLISTER_Import::process_queue($batch, $account_id);
                if (($result['status'] ?? '') === LFLISTER_Sync::STATUS_ERROR) {
                    wp_send_json_error($result, LFLISTER_HTTP_UPSTREAM_FAILED);
                }
                wp_send_json_success($result, ($result['status'] ?? '') === LFLISTER_Sync::STATUS_WARNING ? 207 : 200);
                break;

            case 'lflister_assign_template':
                $template_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                $product_ids = LFLISTER_Sync::strict_positive_ids(
                    (self::posted_field('product_ids') ?? [])
                );
                if ($template_id <= 0 || empty($product_ids)) {
                    throw new \UnexpectedValueException(esc_html__('Select a template and at least one product.', 'lafactory-lister-for-ebay'));
                }
                $count = LFLISTER_Templates::assign_products($template_id, $product_ids);
                wp_send_json_success(['assigned' => $count]);
                break;

            case 'lflister_unassign_product':
                $product_id  = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('product_id'));
                $template_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                LFLISTER_Templates::unassign_product($product_id, $template_id);
                wp_send_json_success();
                break;

            case 'lflister_validate_product':
                $product_id  = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('product_id'));
                $template_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                $template = LFLISTER_Templates::get($template_id);
                $product = wc_get_product($product_id);

                if (!$template || !$product) {
                    wp_send_json_error(['message' => __('Template or product not found', 'lafactory-lister-for-ebay')]);
                }

                $product_data = LFLISTER_Export::build_product_data($product, $template);
                $warnings = [];

                if (empty($template['category'])) {
                    $warnings[] = __('No eBay category set', 'lafactory-lister-for-ebay');
                }
                if (empty($product_data['images'])) {
                    $warnings[] = __('No product images', 'lafactory-lister-for-ebay');
                }
                // amount is 0 for a product that does not manage stock, which
                // is still sellable: the stock status is the judge.
                if (!$product->is_in_stock()) {
                    $warnings[] = __('Product is out of stock', 'lafactory-lister-for-ebay');
                }
                if (mb_strlen((string)$product_data['product'], 'UTF-8') > 80) {
                    $warnings[] = __('Title exceeds 80 characters', 'lafactory-lister-for-ebay');
                }

                wp_send_json_success([
                    'ok'       => empty($warnings),
                    'warnings' => $warnings,
                    'title'    => $product_data['product'],
                    'price'    => LFLISTER_Pricing::calculate((float)$product_data['price'], $template),
                    'qty'      => $product_data['amount'],
                ]);
                break;

            case 'lflister_export_config':
                $safe_settings = [];
                foreach (self::exportable_setting_keys() as $setting_key) {
                    $safe_settings[$setting_key] = LFLISTER_Settings::get($setting_key);
                }
                wp_send_json_success([
                    'schema'           => 'lflister-settings-safe',
                    'version'          => 1,
                    'plugin_version'   => defined('LFLISTER_VERSION') ? LFLISTER_VERSION : '',
                    'exported_at'      => gmdate('c'),
                    'secrets_included' => false,
                    'settings'         => $safe_settings,
                ]);
                break;

            case 'lflister_import_config':
                $raw_config = self::posted_document('config');
                if ($raw_config === '' || strlen($raw_config) > 65536) {
                    wp_send_json_error([
                        'message' => __('The configuration file is empty or exceeds 64 KB.', 'lafactory-lister-for-ebay'),
                        'status'  => LFLISTER_Sync::STATUS_ERROR,
                        'ok'      => false,
                    ], 422);
                }
                $document = json_decode($raw_config, true);
                if (!is_array($document) || json_last_error() !== JSON_ERROR_NONE) {
                    wp_send_json_error([
                        'message' => __('The configuration file is not valid JSON.', 'lafactory-lister-for-ebay'),
                        'status'  => LFLISTER_Sync::STATUS_ERROR,
                        'ok'      => false,
                    ], 422);
                }
                if (($document['schema'] ?? '') !== 'lflister-settings-safe'
                    || (int)($document['version'] ?? 0) !== 1
                    || !isset($document['settings'])
                    || !is_array($document['settings'])
                ) {
                    wp_send_json_error([
                        'message' => __('Unsupported LaFactory Lister configuration schema.', 'lafactory-lister-for-ebay'),
                        'status'  => LFLISTER_Sync::STATUS_ERROR,
                        'ok'      => false,
                    ], 422);
                }

                $allowed_keys = self::exportable_setting_keys();
                $provided_keys = array_map('strval', array_keys($document['settings']));
                $excluded_keys = array_values(array_diff(
                    array_keys(LFLISTER_Settings::DEFAULTS),
                    $allowed_keys
                ));
                $forbidden_keys = array_values(array_intersect($provided_keys, $excluded_keys));
                if (!empty($forbidden_keys)) {
                    wp_send_json_error([
                        'message' => sprintf(
                            /* translators: %s: comma-separated setting names */
                            __('Secrets and credentials cannot be imported. Remove these keys: %s.', 'lafactory-lister-for-ebay'), esc_html(implode(', ', $forbidden_keys))),
                        'status' => LFLISTER_Sync::STATUS_ERROR,
                        'ok'     => false,
                    ], 422);
                }
                $unknown_keys = array_values(array_diff($provided_keys, $allowed_keys));
                if (!empty($unknown_keys)) {
                    wp_send_json_error([
                        'message' => sprintf(
                            /* translators: %s: comma-separated setting names */
                            __('The configuration contains unsupported settings: %s.', 'lafactory-lister-for-ebay'), esc_html(implode(', ', $unknown_keys))),
                        'status' => LFLISTER_Sync::STATUS_ERROR,
                        'ok'     => false,
                    ], 422);
                }

                $settings_to_import = [];
                foreach ($document['settings'] as $setting_key => $setting_value) {
                    if (!is_scalar($setting_value)) {
                        wp_send_json_error([
                            'message' => sprintf(
                                /* translators: %s: setting name */
                                __('Setting %s must contain a scalar value.', 'lafactory-lister-for-ebay'), esc_html((string)$setting_key)),
                            'status' => LFLISTER_Sync::STATUS_ERROR,
                            'ok'     => false,
                        ], 422);
                    }
                    $setting_value = sanitize_text_field((string)$setting_value);
                    if (strlen($setting_value) > 4096) {
                        wp_send_json_error([
                            'message' => sprintf(
                                /* translators: %s: setting name */
                                __('Setting %s is too long.', 'lafactory-lister-for-ebay'), esc_html((string)$setting_key)),
                            'status' => LFLISTER_Sync::STATUS_ERROR,
                            'ok'     => false,
                        ], 422);
                    }
                    $settings_to_import[(string)$setting_key] = $setting_value;
                }
                if (empty($settings_to_import)) {
                    wp_send_json_error([
                        'message' => __('The configuration contains no importable settings.', 'lafactory-lister-for-ebay'),
                        'status'  => LFLISTER_Sync::STATUS_ERROR,
                        'ok'      => false,
                    ], 422);
                }

                LFLISTER_Settings::save_from_post($settings_to_import);
                $failed_keys = [];
                foreach ($settings_to_import as $setting_key => $setting_value) {
                    $expected = LFLISTER_Settings::sanitize_value($setting_key, $setting_value);
                    if ((string)LFLISTER_Settings::get($setting_key) !== (string)$expected) {
                        $failed_keys[] = $setting_key;
                    }
                }
                if (!empty($failed_keys)) {
                    wp_send_json_error([
                        'message'     => __('Some settings could not be confirmed after import.', 'lafactory-lister-for-ebay'),
                        'status'      => LFLISTER_Sync::STATUS_ERROR,
                        'ok'          => false,
                        'failed_keys' => $failed_keys,
                    ], 500);
                }
                wp_send_json_success([
                    'status'           => LFLISTER_Sync::STATUS_OK,
                    'ok'               => true,
                    'imported'         => count($settings_to_import),
                    'imported_keys'    => array_keys($settings_to_import),
                    'secrets_imported' => false,
                    'message'          => sprintf(
                        /* translators: %d: number of settings imported */
                        __('Configuration imported: %d setting(s). Credentials and tokens were not touched.', 'lafactory-lister-for-ebay'),
                        count($settings_to_import)
                    ),
                ]);
                break;

            // The first call only loads the confirmation scope. The
            // execution then requires an account + products, and the server
            // recomputes the exact listings. A request posted with no
            // selection cannot start the global cycle.
            case 'lflister_run_sync':
                if (!empty($_POST['preview'])) {
                    wp_send_json_success(array_merge(
                        ['confirmation_required' => true],
                        LFLISTER_Sync::manual_sync_options()
                    ));
                }

                $account_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'));
                $raw_product_ids = isset($_POST['product_ids']) && is_array($_POST['product_ids'])
                    ? self::posted_field('product_ids')
                    : [];
                $product_ids = [];
                $invalid_product_ids = [];
                foreach ($raw_product_ids as $raw_product_id) {
                    $valid = is_int($raw_product_id)
                        ? $raw_product_id > 0
                        : (is_string($raw_product_id)
                            && preg_match('/^[1-9][0-9]*$/D', $raw_product_id)
                            && strlen($raw_product_id) <= 19
                            && (string)(int)$raw_product_id === $raw_product_id);
                    if (!$valid) {
                        $invalid_product_ids[] = true;
                        continue;
                    }
                    $product_ids[(int)$raw_product_id] = (int)$raw_product_id;
                }
                $product_ids = array_values($product_ids);
                $invalid_item_ids = [];
                $ebay_item_ids = self::posted_item_ids('ebay_item_ids', $invalid_item_ids);
                $account = $account_id > 0 ? LFLISTER_OAuth::get_account($account_id) : null;
                $base_payload = [
                    'status'       => LFLISTER_Sync::STATUS_ERROR,
                    'ok'           => false,
                    'partial'      => false,
                    'account_id'   => $account_id,
                    'account_mode' => $account
                        && strtoupper((string)($account['listing_mode'] ?? 'P')) === 'S' ? 'S' : 'P',
                    'requested'    => [
                        'product_ids'   => $product_ids,
                        'ebay_item_ids' => $ebay_item_ids,
                    ],
                    'reports'      => ['sync' => null, 'reconcile' => null],
                    'errors'       => [],
                    'details'      => [],
                    'inserted'     => 0,
                    'reactivated'  => 0,
                ];
                if (!empty($invalid_product_ids)) {
                    $base_payload['message'] = __('Every selected product ID must be a positive integer.', 'lafactory-lister-for-ebay');
                    $base_payload['errors'] = [$base_payload['message']];
                    wp_send_json_error($base_payload, 422);
                }
                if (!$account) {
                    $base_payload['message'] = __('Select an existing eBay account.', 'lafactory-lister-for-ebay');
                    $base_payload['errors'] = [$base_payload['message']];
                    wp_send_json_error($base_payload, 422);
                }
                if (!empty($invalid_item_ids)) {
                    $base_payload['message'] = __('Every eBay ItemID must contain 1 to 32 digits.', 'lafactory-lister-for-ebay');
                    $base_payload['errors'] = [$base_payload['message']];
                    wp_send_json_error($base_payload, 422);
                }
                if (empty($product_ids) && empty($ebay_item_ids)) {
                    $base_payload['message'] = __('Select at least one product or eBay listing.', 'lafactory-lister-for-ebay');
                    $base_payload['errors'] = [$base_payload['message']];
                    wp_send_json_error($base_payload, 422);
                }
                if (count($ebay_item_ids) > 200) {
                    $base_payload['message'] = __('Reconcile at most 200 listings at a time.', 'lafactory-lister-for-ebay');
                    $base_payload['errors'] = [$base_payload['message']];
                    wp_send_json_error($base_payload, 422);
                }
                self::consume_reconcile_preview_token(
                    self::posted_reconcile_preview_token(),
                    $account_id,
                    self::account_listing_mode($account),
                    $ebay_item_ids
                );
                if (LFLISTER_Sync::claim_mutation_lock('account:' . $account_id) === null) {
                    $base_payload['message'] = __('Another eBay mutation is already running for this account.', 'lafactory-lister-for-ebay');
                    $base_payload['details'] = [$base_payload['message']];
                    wp_send_json_error($base_payload, 409);
                }

                // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- an eBay batch runs for minutes; without this the host's default kills the request mid-write and leaves the queue half-processed.
                @set_time_limit(600);
                $sync_report = null;
                $reconcile_payload = null;
                $operation_statuses = [];
                $errors = [];
                $details = [];
                $conflict_message = '';
                $conflict_code = '';

                if (!empty($product_ids)) {
                    try {
                        $sync_report = LFLISTER_Sync::manual_sync_selected($account_id, $product_ids);
                        $sync_status = (string)($sync_report['status'] ?? LFLISTER_Sync::STATUS_ERROR);
                        if (!in_array($sync_status, [LFLISTER_Sync::STATUS_OK, LFLISTER_Sync::STATUS_WARNING, LFLISTER_Sync::STATUS_ERROR], true)) {
                            $sync_status = empty($sync_report['errors'])
                                ? LFLISTER_Sync::STATUS_OK
                                : (!empty($sync_report['verified_listing_ids'])
                                    ? LFLISTER_Sync::STATUS_WARNING
                                    : LFLISTER_Sync::STATUS_ERROR);
                            $sync_report['status'] = $sync_status;
                        }
                    } catch (LFLISTER_Mutation_Busy_Exception | LFLISTER_Selection_Conflict_Exception $e) {
                        $sync_status = LFLISTER_Sync::STATUS_ERROR;
                        $conflict_message = $e->getMessage();
                        $conflict_code = $e instanceof LFLISTER_Mutation_Busy_Exception
                            ? 'mutation_busy'
                            : 'selection_conflict';
                        $sync_report = [
                            'status'               => $sync_status,
                            'code'                 => $conflict_code,
                            'products_requested'   => count($product_ids),
                            'products_processed'   => 0,
                            'products_synced'      => 0,
                            'listings_requested'   => 0,
                            'listings_processed'   => 0,
                            'verified_listing_ids' => [],
                            'ended_listing_ids'    => [],
                            'failed_listing_ids'   => [],
                            'errors'               => [],
                            'details'              => [$conflict_message],
                        ];
                    } catch (\InvalidArgumentException $e) {
                        $sync_status = LFLISTER_Sync::STATUS_ERROR;
                        $conflict_message = $e->getMessage();
                        $conflict_code = 'domain_conflict';
                        $sync_report = [
                            'status'               => $sync_status,
                            'products_requested'   => count($product_ids),
                            'products_processed'   => 0,
                            'products_synced'      => 0,
                            'listings_requested'   => 0,
                            'listings_processed'   => 0,
                            'verified_listing_ids' => [],
                            'ended_listing_ids'    => [],
                            'failed_listing_ids'   => [],
                            'errors'               => [],
                            'details'              => [$conflict_message],
                        ];
                    } catch (\Throwable $e) {
                        $sync_status = LFLISTER_Sync::STATUS_ERROR;
                        $sync_report = [
                            'status'               => $sync_status,
                            'products_requested'   => count($product_ids),
                            'products_processed'   => 0,
                            'products_synced'      => 0,
                            'listings_requested'   => 0,
                            'listings_processed'   => 0,
                            'verified_listing_ids' => [],
                            'ended_listing_ids'    => [],
                            'failed_listing_ids'   => [],
                            'errors'               => [$e->getMessage()],
                            'details'              => [],
                        ];
                    }
                    $operation_statuses[] = $sync_status;
                    $errors = array_merge($errors, (array)($sync_report['errors'] ?? []));
                    foreach ((array)($sync_report['details'] ?? []) as $sync_detail) {
                        if (is_scalar($sync_detail) && trim((string)$sync_detail) !== '') {
                            $details[] = trim((string)$sync_detail);
                        }
                    }
                }

                if (!empty($ebay_item_ids)) {
                    try {
                        $reconcile_payload = self::reconciliation_payload(
                            LFLISTER_Sync::reconcile_live_listings($account_id, false, $ebay_item_ids),
                            $ebay_item_ids
                        );
                    } catch (\Throwable $e) {
                        $reconcile_payload = self::reconciliation_payload([
                            'status'              => LFLISTER_Sync::STATUS_ERROR,
                            'requested_item_ids'  => $ebay_item_ids,
                            'verified_item_ids'   => [],
                            'changed_item_ids'    => [],
                            'unresolved_item_ids' => [],
                            'failed_item_ids'     => $ebay_item_ids,
                            'errors'              => [$e->getMessage()],
                            'accounts'            => [],
                        ], $ebay_item_ids);
                    }
                    $operation_statuses[] = $reconcile_payload['status'];
                    $errors = array_merge($errors, (array)$reconcile_payload['errors']);
                    foreach ((array)($reconcile_payload['report']['accounts'] ?? []) as $reconcile_account) {
                        foreach ((array)($reconcile_account['details'] ?? []) as $reconcile_detail) {
                            if (is_array($reconcile_detail)) {
                                $details[] = self::reconciliation_detail_message($reconcile_detail);
                            } elseif (is_scalar($reconcile_detail) && trim((string)$reconcile_detail) !== '') {
                                $details[] = trim((string)$reconcile_detail);
                            }
                        }
                    }
                }

                $errors = array_values(array_unique(array_filter(array_map('strval', $errors))));
                $details = array_values(array_unique(array_filter(array_map(
                    static fn($detail): string => is_scalar($detail) ? trim((string)$detail) : '',
                    $details
                ))));
                $all_ok = !empty($operation_statuses)
                    && empty(array_diff($operation_statuses, [LFLISTER_Sync::STATUS_OK]));
                $has_success = in_array(LFLISTER_Sync::STATUS_OK, $operation_statuses, true)
                    || in_array(LFLISTER_Sync::STATUS_WARNING, $operation_statuses, true);
                $status = $all_ok
                    ? LFLISTER_Sync::STATUS_OK
                    : ($has_success ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_ERROR);
                $unresolved_count = count((array)($reconcile_payload['unresolved_item_ids'] ?? []));
                $failed_item_count = count((array)($reconcile_payload['failed_item_ids'] ?? []));
                $summary_message = $conflict_message !== ''
                    ? $conflict_message
                    : sprintf(
                        /* translators: 1: products processed, 2: inserted listings, 3: reactivated listings, 4: errors, 5: unresolved listings */
                        __('Manual eBay operation finished: %1$d product(s) processed, %2$d listing(s) inserted, %3$d reactivated, %4$d error(s), %5$d unresolved.', 'lafactory-lister-for-ebay'), (int)($sync_report['products_processed'] ?? 0),
                        (int)($reconcile_payload['inserted'] ?? 0),
                        (int)($reconcile_payload['reactivated'] ?? 0),
                        count($errors),
                        (int)$unresolved_count + $failed_item_count);
                $payload = array_merge($base_payload, [
                    'status'               => $status,
                    'ok'                   => $status === LFLISTER_Sync::STATUS_OK,
                    'partial'              => $status === LFLISTER_Sync::STATUS_WARNING,
                    'code'                 => $conflict_code !== '' ? $conflict_code : ($status === LFLISTER_Sync::STATUS_ERROR ? 'downstream_error' : ''),
                    'message'              => $summary_message,
                    'reports'              => [
                        'sync'      => $sync_report,
                        'reconcile' => $reconcile_payload,
                    ],
                    'errors'               => $errors,
                    'details'              => $details,
                    'inserted'             => (int)($reconcile_payload['inserted'] ?? 0),
                    'reactivated'          => (int)($reconcile_payload['reactivated'] ?? 0),
                    'products_requested'   => (int)($sync_report['products_requested'] ?? count($product_ids)),
                    'products_processed'   => (int)($sync_report['products_processed'] ?? 0),
                    'products_synced'      => (int)($sync_report['products_synced'] ?? 0),
                    'listings_requested'   => (int)($sync_report['listings_requested'] ?? 0),
                    'listings_processed'   => (int)($sync_report['listings_processed'] ?? 0),
                    'verified_listing_ids' => array_values((array)($sync_report['verified_listing_ids'] ?? [])),
                    'ended_listing_ids'    => array_values((array)($sync_report['ended_listing_ids'] ?? [])),
                    'failed_listing_ids'   => array_values((array)($sync_report['failed_listing_ids'] ?? [])),
                    'orders_imported'      => (int)($sync_report['orders_imported'] ?? 0),
                    'duration_ms'          => (int)($sync_report['duration_ms'] ?? 0),
                    'log_id'               => (int)($sync_report['log_id'] ?? 0),
                    'account_mode'         => (string)($sync_report['account_mode'] ?? $base_payload['account_mode']),
                    'listings_scoped'      => (int)($sync_report['listings_scoped'] ?? 0),
                    'changes'              => (array)($sync_report['changes'] ?? []),
                ]);
                if ($status === LFLISTER_Sync::STATUS_ERROR) {
                    wp_send_json_error($payload, $conflict_code !== '' ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED);
                }
                wp_send_json_success($payload, $status === LFLISTER_Sync::STATUS_WARNING ? 207 : 200);
                break;

            // Push the quantities of a single product NOW, from its own
            // page. 'manual': the merchant has just clicked, and the
            // AUTOMATIC sync switches of the template have no business refusing
            // a send they are asking for.
            case 'lflister_push_product_stock':
                $push_pid = LFLISTER_Sync::strict_single_positive_id(self::posted_field('product_id'));
                if ($push_pid <= 0) {
                    $message = __('No product given.', 'lafactory-lister-for-ebay');
                    wp_send_json_error([
                        'status' => LFLISTER_Sync::STATUS_ERROR, 'ok' => false, 'partial' => false,
                        'pushed' => false, 'noop' => false, 'product_id' => 0, 'stock' => null,
                        'pending' => 0, 'pending_ids' => [], 'report' => null,
                        'errors' => [$message], 'message' => $message,
                    ], 422);
                }
                $push_product = wc_get_product($push_pid);
                if (!$push_product) {
                    $message = __('Product not found.', 'lafactory-lister-for-ebay');
                    wp_send_json_error([
                        'status' => LFLISTER_Sync::STATUS_ERROR, 'ok' => false, 'partial' => false,
                        'pushed' => false, 'noop' => false, 'product_id' => $push_pid, 'stock' => null,
                        'pending' => 0, 'pending_ids' => [], 'report' => null,
                        'errors' => [$message], 'message' => $message,
                    ], 404);
                }
                $push_stock = LFLISTER_Export::effective_stock($push_product);
                if ($push_stock === null) {
                    $message = __('This product does not manage stock, there is no quantity to push.', 'lafactory-lister-for-ebay');
                    wp_send_json_error([
                        'status' => LFLISTER_Sync::STATUS_ERROR, 'ok' => false, 'partial' => false,
                        'pushed' => false, 'noop' => false, 'product_id' => $push_pid, 'stock' => null,
                        'pending' => 0, 'pending_ids' => [], 'report' => null,
                        'errors' => [$message], 'message' => $message,
                    ], 409);
                }
                $operation_report = [];
                try {
                    LFLISTER_Sync::sync_product_stock(
                        $push_pid,
                        (int)$push_stock,
                        'manual',
                        0,
                        [],
                        $operation_report
                    );
                } catch (\Throwable $e) {
                    $operation_report = [
                        'attempted' => 0, 'changed' => 0, 'failed' => 1, 'busy' => 0,
                        'noop' => 0, 'skipped' => 0,
                        'changed_listing_ids' => [], 'failed_listing_ids' => [],
                        'busy_listing_ids' => [], 'noop_listing_ids' => [], 'skipped_listing_ids' => [],
                        'remote_changed_local_failed_listing_ids' => [],
                        'errors' => [$e->getMessage()],
                    ];
                }
                $push_left = LFLISTER_Sync::pending_stock_push($push_pid);
                $pending_ids = [];
                foreach ($push_left as $pending_row) {
                    $pending_id = trim((string)($pending_row['ebay_item_id'] ?? ''));
                    if ($pending_id !== '') {
                        $pending_ids[$pending_id] = $pending_id;
                    }
                }
                $pending_ids = array_values($pending_ids);
                $changed = (int)($operation_report['changed'] ?? 0);
                $failed = (int)($operation_report['failed'] ?? 0);
                $busy = (int)($operation_report['busy'] ?? 0);
                $noop_count = (int)($operation_report['noop'] ?? 0);
                $errors = array_values(array_unique(array_filter(array_map(
                    'strval',
                    (array)($operation_report['errors'] ?? [])
                ))));
                $remote_changed_local_failed = count((array)(
                    $operation_report['remote_changed_local_failed_listing_ids'] ?? []
                ));
                $has_success = $changed > 0 || $noop_count > 0 || $remote_changed_local_failed > 0;
                $has_problem = $failed > 0 || $busy > 0 || !empty($errors) || !empty($pending_ids);
                $status = !$has_problem && $has_success
                    ? LFLISTER_Sync::STATUS_OK
                    : ($has_problem && $has_success ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_ERROR);
                if ($status === LFLISTER_Sync::STATUS_OK && $changed > 0) {
                    $message = __('Quantities pushed to eBay. Every active listing is up to date.', 'lafactory-lister-for-ebay');
                } elseif ($status === LFLISTER_Sync::STATUS_OK) {
                    $message = __('Every active eBay listing was already up to date.', 'lafactory-lister-for-ebay');
                } elseif ($status === LFLISTER_Sync::STATUS_WARNING) {
                    $message = sprintf(
                        /* translators: 1: changed listings, 2: failed listings, 3: pending listings */
                        __('Quantity push partially completed: %1$d changed, %2$d failed, %3$d still out of date.', 'lafactory-lister-for-ebay'), (int)$changed,
                        (int)$failed,
                        count($pending_ids));
                } elseif ($busy > 0 && $failed === 0) {
                    $message = __('Another eBay mutation is already running for this account.', 'lafactory-lister-for-ebay');
                } elseif ($failed > 0 || !empty($errors)) {
                    $message = __('The quantity push failed. No listing update was confirmed locally.', 'lafactory-lister-for-ebay');
                } else {
                    $message = __('Nothing was pushed: no active eBay listing for this product.', 'lafactory-lister-for-ebay');
                }
                $payload = [
                    'status'      => $status,
                    'ok'          => $status === LFLISTER_Sync::STATUS_OK,
                    'partial'     => $status === LFLISTER_Sync::STATUS_WARNING,
                    'pushed'      => $changed > 0,
                    'noop'        => $status === LFLISTER_Sync::STATUS_OK && $changed === 0 && $noop_count > 0,
                    'busy'        => $busy,
                    'product_id'  => $push_pid,
                    'stock'       => (int)$push_stock,
                    'pending'     => count($pending_ids),
                    'pending_ids' => $pending_ids,
                    'report'      => $operation_report,
                    'errors'      => $errors,
                    'message'     => $message,
                ];
                if ($status === LFLISTER_Sync::STATUS_ERROR) {
                    wp_send_json_error($payload, $busy > 0 && $failed === 0 ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED);
                }
                wp_send_json_success($payload, $status === LFLISTER_Sync::STATUS_WARNING ? 207 : 200);
                break;

            case 'lflister_clean_logs':
                // At least one day: days=0 would delete the whole sync log for
                // any manage_woocommerce user, around the manage_options check
                // and the confirmation token of lflister_clear_all_logs.
                $days = max(1, absint($_POST['days'] ?? 30));
                $deleted = LFLISTER_Sync::clean_logs($days);
                wp_send_json_success(['deleted' => $deleted]);
                break;


            // Admin tools.
            case 'lflister_tool_clear_cache':
                wp_send_json_success(LFLISTER_Tools::clear_cache());
                break;

            case 'lflister_tool_drop_tables':
                if (!current_user_can('manage_options')) { wp_send_json_error(['message' => __('forbidden', 'lafactory-lister-for-ebay')], 403); }
                $confirm = sanitize_text_field(wp_unslash($_POST['confirm'] ?? ''));
                $result  = LFLISTER_Tools::drop_addon_tables($confirm);
                // A token mismatch drops nothing, and the refusal travels as
                // an error, not as a success.
                if (empty($result['ok'])) {
                    wp_send_json_error(['message' => __('Confirmation token missing or wrong. Nothing was deleted.', 'lafactory-lister-for-ebay')] + $result, 422);
                }
                wp_send_json_success($result);
                break;

            // The handler behind the "Clear All Sync Logs" card of the
            // Danger Zone.
            case 'lflister_clear_all_logs':
                if (!current_user_can('manage_options')) { wp_send_json_error(['message' => __('forbidden', 'lafactory-lister-for-ebay')], 403); }
                $confirm = sanitize_text_field(wp_unslash($_POST['confirm'] ?? ''));
                $res     = LFLISTER_Tools::clear_sync_logs($confirm);
                if (empty($res['ok'])) {
                    wp_send_json_error(['message' => __('Confirmation token missing or wrong. Nothing was deleted.', 'lafactory-lister-for-ebay')]);
                }
                wp_send_json_success($res);
                break;

            // Dated purge of the API call journal.
            // The token is verified on the server side: the modal is a courtesy
            // towards the user, not an access control.
            case 'lflister_purge_api_log':
                if (!current_user_can('manage_options')) { wp_send_json_error(['message' => __('forbidden', 'lafactory-lister-for-ebay')], 403); }
                if (sanitize_text_field(wp_unslash($_POST['confirm'] ?? '')) !== 'PURGE LFLISTER API LOG') {
                    wp_send_json_error(['message' => __('Confirmation token missing or wrong. Nothing was deleted.', 'lafactory-lister-for-ebay')]);
                }
                $days = absint($_POST['days'] ?? 0);
                $res  = LFLISTER_Tools::purge_api_log($days);
                if (empty($res['ok'])) {
                    wp_send_json_error(['message' => $res['error'] ?? __('Purge failed.', 'lafactory-lister-for-ebay')]);
                }
                wp_send_json_success($res);
                break;

            case 'lflister_tool_run_cron':
                $result = LFLISTER_Tools::run_cron_now();
                if (!empty($result['ok'])) wp_send_json_success($result, 200);
                wp_send_json_error($result, !empty($result['partial']) ? 207 : LFLISTER_HTTP_UPSTREAM_FAILED);
                break;

            // Maintenance tool actions.
            case 'lflister_tool_optimize_logs':
                wp_send_json_success(LFLISTER_Tools::optimize_log_tables());
                break;

            // Deleting Ended rows removes the product-to-ItemID history and the
            // relist chains for good: the same bar as the other row-deleting
            // tools (manage_options and a token the modal sends). The dry run
            // tells the modal how many rows the click would delete.
            case 'lflister_tool_clean_archive':
                if (!current_user_can('manage_options')) { wp_send_json_error(['message' => __('forbidden', 'lafactory-lister-for-ebay')], 403); }
                $days = absint($_POST['days'] ?? 90);
                if (!empty($_POST['dry_run'])) {
                    wp_send_json_success(LFLISTER_Tools::clean_listing_archive($days, true));
                }
                if (sanitize_text_field(wp_unslash($_POST['confirm'] ?? '')) !== 'DELETE ENDED LISTINGS') {
                    wp_send_json_error(['message' => __('Confirmation token missing or wrong. Nothing was deleted.', 'lafactory-lister-for-ebay')], 422);
                }
                $res = LFLISTER_Tools::clean_listing_archive($days);
                $res['message'] = sprintf(
                    /* translators: %d: number of deleted listing rows */
                    _n('%d ended listing deleted.', '%d ended listings deleted.', (int)$res['deleted'], 'lafactory-lister-for-ebay'),
                    (int)$res['deleted']
                );
                wp_send_json_success($res);
                break;

            case 'lflister_tool_env_checks':
                wp_send_json_success(['checks' => LFLISTER_Tools::php_environment_checks()]);
                break;


            // Item specifics conflict detection.
            case 'lflister_tool_specifics_conflicts':
                wp_send_json_success(['issues' => LFLISTER_Tools::item_specifics_conflicts()]);
                break;

            // Revision queue.
            case 'lflister_tool_revision_queue':
                wp_send_json_success(['queue' => LFLISTER_Tools::revision_queue_list(50)]);
                break;
            case 'lflister_tool_process_revisions':
                $result = LFLISTER_Tools::revision_queue_process(25);
                if (!empty($result['ok'])) wp_send_json_success($result, 200);
                if (!empty($result['partial'])) wp_send_json_error($result, 207);
                wp_send_json_error($result, ($result['code'] ?? '') === 'mutation_busy' ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED);
                break;

            // Sync reference data from eBay.
            case 'lflister_tool_sync_reference':
                $site_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('site_id'));
                $result = LFLISTER_Tools::sync_reference_data($site_id);
                if (!empty($result['ok'])) wp_send_json_success($result, 200);
                $has_progress = (int)($result['shipping_services'] ?? 0) > 0
                    || (int)($result['categories'] ?? 0) > 0;
                wp_send_json_error($result, $has_progress ? 207 : LFLISTER_HTTP_UPSTREAM_FAILED);
                break;


            case 'lflister_tool_export_category_map':
                $csv = LFLISTER_Tools::export_category_map_csv();
                wp_send_json_success([
                    'csv'      => $csv,
                    'filename' => 'lflister-category-map-' . gmdate('Ymd-His') . '.csv',
                ]);
                break;

            case 'lflister_tool_import_category_map':
                $csv = self::posted_document('csv');
                $result = LFLISTER_Tools::import_category_map_csv($csv);
                // An invalid header imports zero rows; that is a failure, not
                // a success.
                if (empty($result['ok'])) {
                    wp_send_json_error(['message' => (string)($result['error'] ?? __('Import failed.', 'lafactory-lister-for-ebay'))] + $result, 422);
                }
                wp_send_json_success($result);
                break;

            // Reconcile template drift.
            case 'lflister_reconcile_template_drift':
                $tid = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                $dry_run = sanitize_text_field(wp_unslash($_POST['dry_run'] ?? '1')) !== '0';
                if ($tid <= 0) wp_send_json_error(['message' => __('Invalid template.', 'lafactory-lister-for-ebay')], 422);
                $result = LFLISTER_Sync::reconcile_template_drift($tid, $dry_run);
                if (!empty($result['error'])) {
                    $result['ok'] = false;
                    $result['code'] = 'invalid_request';
                    wp_send_json_error($result, 422);
                }
                $errors = array_values(array_filter(array_map('strval', (array)($result['errors'] ?? []))));
                $revised = (int)($result['revised'] ?? 0);
                $revision = (array)($result['revision'] ?? []);
                $result['ok'] = empty($errors) && (empty($revision) || !empty($revision['ok']));
                $result['partial'] = $revised > 0 && !$result['ok'];
                if ($result['ok']) wp_send_json_success($result, 200);
                if ($result['partial']) wp_send_json_error($result, 207);
                wp_send_json_error($result, ($revision['code'] ?? '') === 'mutation_busy' ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED);
                break;

            case 'lflister_get_dashboard':
                wp_send_json_success(LFLISTER_Sync::get_dashboard_data());
                break;



            // ── Policies ──
            case 'lflister_get_policies':
                $type = sanitize_text_field(wp_unslash($_POST['type'] ?? 'fulfillment'));
                $allowed_policy_types = ['fulfillment', 'return', 'payment'];
                if (!in_array($type, $allowed_policy_types, true)) {
                    wp_send_json_error(['message' => __('Invalid policy type', 'lafactory-lister-for-ebay')], 422);
                }
                $account_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'));
                if (sanitize_key(wp_unslash($_POST['refresh'] ?? '')) === '1') {
                    LFLISTER_Policies::polcache_invalidate(0, $account_id);
                }
                $fn = "get_{$type}_policies";
                $policies = method_exists('LFLISTER_Policies', $fn) ? LFLISTER_Policies::$fn(0, $account_id) : [];
                if (!empty($policies['error']) || !empty($policies['state'])) {
                    wp_send_json_error([
                        'message' => !empty($policies['error'])
                            ? (string)$policies['error']
                            : __('Connect an eBay account, or reconnect it, to read its policies.', 'lafactory-lister-for-ebay'),
                    // Never 502: a CDN replaces it with its own page and the
                    // reason is lost. A missing connection is the merchant's
                    // to fix (422), a refusal from eBay is upstream.
                    ], !empty($policies['error']) ? LFLISTER_HTTP_UPSTREAM_FAILED : 422);
                }
                wp_send_json_success($policies);
                break;

            // - Messages --
            // Period, status and account follow the screen, so an AJAX refresh
            // returns the same list as the one displayed.
            case 'lflister_reply_message':
                self::send_mutation_result(
                    LFLISTER_Messages::reply(
                        sanitize_text_field(wp_unslash($_POST['parent_id'] ?? '')),
                        sanitize_text_field(wp_unslash($_POST['recipient'] ?? '')),
                        sanitize_textarea_field(wp_unslash($_POST['body'] ?? '')),
                        LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'))
                    ),
                    __('eBay did not confirm the message.', 'lafactory-lister-for-ebay'),
                    __('Message sent.', 'lafactory-lister-for-ebay')
                );
                break;
            case 'lflister_mark_message_read':
                self::send_mutation_result(
                    LFLISTER_Messages::mark_read(
                        sanitize_text_field(wp_unslash($_POST['message_id'] ?? '')),
                        LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'))
                    ),
                    __('eBay did not confirm the read status.', 'lafactory-lister-for-ebay'),
                    __('Message marked as read.', 'lafactory-lister-for-ebay')
                );
                break;




            // - Orders --
            //
            // The three handlers send what the method answered: a CompleteSale
            // refused by eBay must never come back as a success on the browser
            // side, where the merchant would believe their parcel announced.
            case 'lflister_mark_shipped':
                // Both `tracking` and `tracking_number` are accepted, so the
                // number typed by the merchant always reaches the <Shipment>
                // block of the CompleteSale, whichever name the caller posts.
                $res = LFLISTER_Orders::mark_shipped(
                    sanitize_text_field(wp_unslash($_POST['order_id'] ?? '')),
                    sanitize_text_field(wp_unslash($_POST['tracking'] ?? $_POST['tracking_number'] ?? '')),
                    sanitize_text_field(wp_unslash($_POST['carrier'] ?? '')),
                    // The account the Orders screen listed the order from.
                    LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'))
                );
                self::send_mutation_result(
                    $res,
                    __('eBay did not confirm the shipment.', 'lafactory-lister-for-ebay'),
                    __('Order marked as shipped.', 'lafactory-lister-for-ebay')
                );
                break;
            case 'lflister_cancel_order':
                $res = LFLISTER_Orders::cancel(
                    sanitize_text_field(wp_unslash($_POST['order_id'] ?? '')),
                    sanitize_text_field(wp_unslash($_POST['reason'] ?? 'BUYER_ASKED_CANCEL')),
                    LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'))
                );
                self::send_mutation_result(
                    $res,
                    __('eBay did not confirm the cancellation.', 'lafactory-lister-for-ebay'),
                    __('Order cancelled.', 'lafactory-lister-for-ebay')
                );
                break;
            case 'lflister_refund_order':
                // A FULL refund is asked for explicitly (full_refund=1). Any
                // other amount must be a number above 0, judged before any
                // cast: (float) of "abc" or "" is 0, and 0 meant "refund
                // everything" on eBay. The SERVER decides, the browser is
                // never the only bound.
                $full_refund = !empty($_POST['full_refund']);
                $raw_amount = str_replace(',', '.', trim((string) self::posted_field('amount')));
                if ($full_refund) {
                    $amount = 0.0;
                } elseif (is_numeric($raw_amount) && is_finite((float)$raw_amount) && (float)$raw_amount > 0) {
                    $amount = round((float)$raw_amount, 2);
                } else {
                    throw new UnexpectedValueException(esc_html__('Invalid amount', 'lafactory-lister-for-ebay'));
                }
                $res = LFLISTER_Orders::refund(
                    sanitize_text_field(wp_unslash($_POST['order_id'] ?? '')),
                    $amount,
                    sanitize_text_field(wp_unslash($_POST['reason'] ?? 'CustomersRemorse')),
                    LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'))
                );
                self::send_mutation_result(
                    $res,
                    __('eBay did not confirm the refund.', 'lafactory-lister-for-ebay'),
                    __('Refund issued.', 'lafactory-lister-for-ebay')
                );
                break;



            // ── Product linking ──
            case 'lflister_link_product':
                $link = LFLISTER_Advanced::link_product(
                    LFLISTER_Sync::strict_optional_positive_id(self::posted_field('product_id')),
                    sanitize_text_field(wp_unslash($_POST['item_id'] ?? '')),
                    LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'))
                );
                if (empty($link['ok'])) {
                    wp_send_json_error(['message' => (string)($link['error'] ?? '')], 422);
                }
                wp_send_json_success($link);
                break;

            // ── Tools extended ──
            case 'lflister_lock_all':
                wp_send_json_success(['locked' => LFLISTER_Tools::lock_all()]);
                break;
            case 'lflister_unlock_all':
                wp_send_json_success(['unlocked' => LFLISTER_Tools::unlock_all()]);
                break;
            case 'lflister_check_stock':
                wp_send_json_success(LFLISTER_Tools::check_stock(sanitize_text_field(wp_unslash($_POST['status'] ?? 'Active'))));
                break;
            case 'lflister_check_sold_in_stock':
                wp_send_json_success(LFLISTER_Tools::check_sold_in_stock());
                break;
            case 'lflister_check_small_images':
                wp_send_json_success(LFLISTER_Tools::check_small_images());
                break;

            // Template cloning.
            case 'lflister_clone_template':
                $id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                $custom_name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
                $new_id = LFLISTER_Templates::clone($id);
                if ($new_id && $custom_name) {
                    // Apply custom name from modal
                    global $wpdb;
                    LFLISTER_DB::update(LFLISTER_DB::table('templates'), ['name' => $custom_name], ['template_id' => $new_id]);
                }
                if ($new_id) {
                    wp_send_json_success(['id' => $new_id, 'redirect' => admin_url('admin.php?page=lflister-templates&action=edit&id=' . $new_id . '&lflister_notice=saved')]);
                } else {
                    wp_send_json_error(['message' => __('The template could not be duplicated.', 'lafactory-lister-for-ebay')]);
                }
                break;

            // Trigger an immediate OAuth token refresh for a given account.
            case 'lflister_refresh_token_now':
                $account_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'));
                if ($account_id <= 0) { wp_send_json_error(['message' => __('Invalid account.', 'lafactory-lister-for-ebay')]); }
                if (!class_exists('LFLISTER_OAuth') || !method_exists('LFLISTER_OAuth', 'refresh_token')) {
                    wp_send_json_error(['message' => __('Token refresh is not available.', 'lafactory-lister-for-ebay')]);
                }
                $ok = (bool)LFLISTER_OAuth::refresh_token($account_id);
                if ($ok) {
                    global $wpdb;
                    $row = $wpdb->get_row($wpdb->prepare(
                        "SELECT token_expires_at, refresh_token_expires_at FROM {$wpdb->prefix}lflister_accounts WHERE account_id = %d",
                        $account_id
                    ), ARRAY_A);
                    wp_send_json_success([
                        'token_expires_at' => (int)($row['token_expires_at'] ?? 0),
                        'refresh_expires'  => (int)($row['refresh_token_expires_at'] ?? 0),
                    ]);
                } else {
                    wp_send_json_error(['message' => __('eBay rejected the refresh request', 'lafactory-lister-for-ebay')]);
                }
                break;

            // Template export/import as JSON.
            case 'lflister_export_template':
                $id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                if ($id <= 0) { wp_send_json_error(['message' => __('Invalid template.', 'lafactory-lister-for-ebay')]); }
                global $wpdb;
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}lflister_templates WHERE template_id = %d",
                    $id
                ), ARRAY_A);
                if (!$row) { wp_send_json_error(['message' => __('Template not found.', 'lafactory-lister-for-ebay')]); }
                unset($row['template_id'], $row['created_at'], $row['updated_at'], $row['deleted_at']);
                wp_send_json_success([
                    'json'     => wp_json_encode([
                        'version' => 'lflister-template-v1',
                        'plugin'  => LFLISTER_VERSION,
                        'data'    => $row,
                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                    'filename' => 'lflister-template-' . sanitize_file_name($row['name'] ?? ('t' . $id)) . '.json',
                ]);
                break;

            case 'lflister_import_template':
                $raw = self::posted_document('json'); // WordPress slashes $_POST, and slashed JSON does not decode.
                $decoded = json_decode($raw, true);
                if (!is_array($decoded) || empty($decoded['data']) || !is_array($decoded['data']) || ($decoded['version'] ?? '') !== 'lflister-template-v1') {
                    wp_send_json_error(['message' => __('This file is not a LaFactory Lister template export.', 'lafactory-lister-for-ebay')]);
                }
                $data = $decoded['data'];
                /* translators: 1: template name, 2: import date and time */
                $data['name'] = sprintf(__('%1$s (imported %2$s)', 'lafactory-lister-for-ebay'), is_scalar($data['name'] ?? null) ? sanitize_text_field((string)$data['name']) : __('Imported template', 'lafactory-lister-for-ebay'), wp_date('Y-m-d H:i'));
                // strip any id remnants
                unset($data['template_id'], $data['created_at'], $data['updated_at'], $data['deleted_at']);
                // The keys of the export are attacker-chosen; only the
                // whitelisted template fields may reach the table.
                $new_id = (int) LFLISTER_Templates::save($data, 0);
                if ($new_id <= 0) {
                    wp_send_json_error(['message' => __('The template could not be imported.', 'lafactory-lister-for-ebay')]);
                }
                wp_send_json_success([
                    'id'       => $new_id,
                    'redirect' => admin_url('admin.php?page=lflister-templates&action=edit&id=' . $new_id),
                ]);
                break;

            case 'lflister_bulk_templates':
                global $wpdb;
                $ids = LFLISTER_Sync::strict_positive_ids((self::posted_field('ids') ?? []));
                if (empty($ids)) {
                    wp_send_json_error(['message' => __('Select at least one template.', 'lafactory-lister-for-ebay')], 422);
                }
                $action_bulk = sanitize_text_field(wp_unslash($_POST['bulk_action'] ?? ''));
                $count = 0;
                if ($action_bulk === 'enable') {
                    $reports = [];
                    foreach ($ids as $tid) {
                        $report = LFLISTER_Templates::resume($tid);
                        $reports[] = $report;
                        if (!empty($report['ok'])) $count++;
                    }
                    $payload = ['ok' => $count === count($ids), 'count' => $count, 'reports' => $reports];
                    if ($payload['ok']) wp_send_json_success($payload, 200);
                    wp_send_json_error($payload, $count > 0 ? 207 : LFLISTER_HTTP_UPSTREAM_FAILED);
                } elseif ($action_bulk === 'disable') {
                    $ended = 0;
                    $failed = 0;
                    $reports = [];
                    $codes = [];
                    foreach ($ids as $tid) {
                        $report = LFLISTER_Templates::stop($tid, false);
                        $reports[] = $report;
                        $ended += (int)($report['ended'] ?? 0);
                        $failed += (int)($report['failed'] ?? 0);
                        if (!empty($report['ok'])) $count++;
                        if (!empty($report['code'])) $codes[] = (string)$report['code'];
                    }
                    $payload = [
                        'ok' => $count === count($ids),
                        'count' => $count,
                        'requested' => count($ids),
                        'ended' => $ended,
                        'failed' => $failed,
                        'reports' => $reports,
                    ];
                    if ($payload['ok']) wp_send_json_success($payload, 200);
                    $only_busy = !empty($codes) && empty(array_diff($codes, ['mutation_busy']));
                    wp_send_json_error($payload, $count > 0 || $ended > 0 ? 207 : ($only_busy ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED));
                } elseif ($action_bulk === 'export') {
                    $published = 0;
                    $errors = [];
                    $refused = [];
                    $reports = [];
                    foreach ($ids as $tid) {
                        $template = LFLISTER_Templates::get($tid);
                        if (!$template) {
                            /* translators: %d: template ID */
                            $errors[] = sprintf(__('Template #%d does not exist.', 'lafactory-lister-for-ebay'), (int)$tid);
                            continue;
                        }
                        $pids = $wpdb->get_col($wpdb->prepare(
                            "SELECT DISTINCT product_id FROM {$wpdb->prefix}lflister_template_products WHERE template_id = %d AND product_id > 0", $tid
                        ));
                        if (empty($pids)) {
                            /* translators: %d: template ID */
                            $errors[] = sprintf(__('Template #%d has no products.', 'lafactory-lister-for-ebay'), (int)$tid);
                            continue;
                        }
                        $report = LFLISTER_Export::export_products($template, array_map('intval', $pids), [
                            'origin' => 'manual',
                            'confirmed' => !empty($_POST['confirm_zero_stock']),
                        ]);
                        $reports[] = ['template_id' => $tid, 'result' => $report];
                        $published += (int)($report['success'] ?? 0);
                        foreach ((array)($report['refused'] ?? []) as $item) {
                            $message = trim((string)($item['message'] ?? ''));
                            if ($message !== '') $refused[] = $message;
                        }
                        foreach ((array)($report['errors'] ?? []) as $message) {
                            $message = trim((string)$message);
                            if ($message !== '') $errors[] = $message;
                        }
                        $fatal = trim((string)($report['fatal'] ?? ''));
                        if ($fatal !== '') $errors[] = $fatal;
                        $count++;
                    }
                    $errors = array_values(array_unique($errors));
                    $refused = array_values(array_unique($refused));
                    $payload = [
                        'ok' => empty($errors) && empty($refused),
                        'count' => $count,
                        'published' => $published,
                        'refused' => count($refused),
                        'errors' => array_slice(array_merge($errors, $refused), 0, 20),
                        'reports' => $reports,
                    ];
                    if ($payload['ok']) wp_send_json_success($payload, 200);
                    if ($published > 0) wp_send_json_error($payload, 207);
                    wp_send_json_error($payload, !empty($refused) && empty($errors) ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED);
                } elseif ($action_bulk === 'delete') {
                    foreach ($ids as $tid) {
                        if (LFLISTER_Templates::delete($tid)) $count++;
                    }
                    // Success only when every template went: a refused delete
                    // reported as "ok" left the merchant believing it was gone.
                    $payload = ['ok' => $count === count($ids), 'count' => $count, 'requested' => count($ids)];
                    if ($payload['ok']) wp_send_json_success($payload, 200);
                    $payload['message'] = sprintf(
                        /* translators: 1: templates deleted, 2: templates selected */
                        __('%1$d of %2$d template(s) deleted. The others were refused.', 'lafactory-lister-for-ebay'),
                        $count,
                        count($ids)
                    );
                    wp_send_json_error($payload, $count > 0 ? 207 : 422);
                } else {
                    wp_send_json_error(['message' => __('Unsupported bulk action.', 'lafactory-lister-for-ebay')], 422);
                }
                break;

            // Stop means status plus exact EndItem confirmation for every live row.
            case 'lflister_stop_template':
                $tid = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                if ($tid <= 0) wp_send_json_error(['message' => __('Invalid template.', 'lafactory-lister-for-ebay')], 422);
                $dry = !empty($_POST['dry_run']);
                $report = LFLISTER_Templates::stop($tid, $dry);
                if (!empty($report['ok'])) wp_send_json_success($report, 200);
                $http_status = ((int)($report['ended'] ?? 0) > 0) ? 207 : (($report['code'] ?? '') === 'mutation_busy' ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED);
                wp_send_json_error($report, $http_status);
                break;

            case 'lflister_resume_template':
                $tid = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                if ($tid <= 0) wp_send_json_error(['message' => __('Invalid template.', 'lafactory-lister-for-ebay')], 422);
                $report = LFLISTER_Templates::resume($tid);
                if (!empty($report['ok'])) wp_send_json_success($report, 200);
                wp_send_json_error($report, LFLISTER_HTTP_UPSTREAM_FAILED);
                break;

            case 'lflister_search_wc_products':
                $query       = sanitize_text_field(wp_unslash($_POST['query'] ?? ''));
                $template_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                wp_send_json_success(LFLISTER_Templates::search_wc_products($query, $template_id));
                break;

            case 'lflister_tool_action':
                $tool = sanitize_text_field(wp_unslash($_POST['tool'] ?? ''));
                if ($tool === 'archive_ended') {
                    global $wpdb;
                    $result = $wpdb->query("UPDATE {$wpdb->prefix}lflister_listings SET status = 'Archived' WHERE status = 'Ended'");
                    if ($result === false) {
                        wp_send_json_error(['message' => __('Ended listings could not be archived.', 'lafactory-lister-for-ebay')], 500);
                    }
                    wp_send_json_success(['archived' => (int)$result], 200);
                } else {
                    wp_send_json_error(['message' => __('Unknown tool', 'lafactory-lister-for-ebay')], 422);
                }
                break;


            // Policy deletion, for the per-row trash button and the bulk
            // delete of the Policies screen.
            // Contract:
            // type + id mandatory, type restricted to the 4 eBay REST
            // segments the DAO really supports.
            // delegation to the DAO, LFLISTER_Policies::delete_policy()
            // (rest_delete + cache invalidation).
            // the eBay error comes back as is, never masked.
            case 'lflister_delete_policy': {
                $pol_type = sanitize_text_field(wp_unslash($_POST['type'] ?? $_POST['policy_type'] ?? ''));
                $pol_id   = sanitize_text_field(wp_unslash($_POST['id'] ?? $_POST['policy_id'] ?? ''));
                $account_id = LFLISTER_OAuth::resolve_account_id(
                    LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id')),
                    'delete policy'
                );
                if ($account_id < 0) {
                    self::send_mutation_result(['ok' => false, 'code' => 'missing_account'], __('Select an eBay account.', 'lafactory-lister-for-ebay'));
                }
                if ($pol_id === '') {
                    wp_send_json_error(['message' => __('Policy id is required', 'lafactory-lister-for-ebay')], 422);
                }
                // No custom_policy: the eBay Account API cannot delete one.
                $pol_allowed = ['fulfillment_policy', 'return_policy', 'payment_policy'];
                if ($pol_type === 'custom_policy') {
                    wp_send_json_error(['message' => __('eBay offers no way to delete a custom policy through its API. Edit or retire it in Seller Hub.', 'lafactory-lister-for-ebay')], 422);
                }
                if (!in_array($pol_type, $pol_allowed, true)) {
                    wp_send_json_error([
                        'message' => sprintf(
                            /* translators: %s: policy type received from the browser */
                            __('Unsupported policy type "%s"', 'lafactory-lister-for-ebay'), esc_html($pol_type)),
                    ], 422);
                }
                $pol_res = LFLISTER_Policies::delete_policy($pol_type, $pol_id, $account_id);
                if (!empty($pol_res['ok'])) {
                    $pol_res['deleted'] = true;
                    $pol_res['id'] = $pol_id;
                    $pol_res['type'] = $pol_type;
                }
                self::send_mutation_result($pol_res, __('Policy deletion was not confirmed by eBay.', 'lafactory-lister-for-ebay'));
                break;
            }

            // Create a business policy (fulfillment / return / payment / custom).
            // Contract:
            // sanitize tab, name, description.
            // validate tab is one of the allowed policy kinds.
            // dispatch to LFLISTER_Policies::create_*_policy() - existing DAO, no direct SQL.
            // return policyId or a structured error.
            case 'lflister_create_policy':
                // sanitize input
                $ptype = sanitize_key(wp_unslash($_POST['type'] ?? 'fulfillment'));
                $pname = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
                $pdesc = sanitize_textarea_field(wp_unslash($_POST['description'] ?? ''));
                $account_id = LFLISTER_OAuth::resolve_account_id(
                    LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id')),
                    'create policy'
                );
                if ($account_id < 0) {
                    self::send_mutation_result(['ok' => false, 'code' => 'missing_account'], __('Select an eBay account.', 'lafactory-lister-for-ebay'));
                }
                if ($pname === '') {
                    wp_send_json_error(['message' => __('Policy name is required', 'lafactory-lister-for-ebay')], 422);
                }
                // validate type
                $allowed = ['fulfillment', 'return', 'payment', 'custom'];
                if (!in_array($ptype, $allowed, true)) {
                    wp_send_json_error(['message' => __('Unsupported policy type', 'lafactory-lister-for-ebay')], 422);
                }
                $base = [
                    'name' => mb_substr($pname, 0, 64),
                    'description' => mb_substr($pdesc, 0, 250),
                ];
                // call existing DAO with minimal-but-valid payloads
                // (eBay sandbox rejects partial bodies with Invalid/Internal error)
                $result = null;
                try {
                    switch ($ptype) {
                        case 'fulfillment':
                            // A fulfillment policy carries shipping services, and
                            // their codes depend on the marketplace: it is created on
                            // eBay, never from a hard-coded carrier and currency.
                            wp_send_json_error([
                                'ok'      => false,
                                'code'    => 'create_on_ebay',
                                'created' => false,
                                'type'    => 'fulfillment',
                                'message' => __('Create fulfillment policies on eBay: their shipping services depend on your marketplace. Then refresh this page.', 'lafactory-lister-for-ebay'),
                            ], 422);
                            break;
                        case 'return':
                            // eBay's createReturnPolicy rejects `returnMethod: REPLACEMENT`
                            // when the seller account is not pre-configured with replacement
                            // inventory (always the case in sandbox). Omit returnMethod so
                            // eBay defaults to refund-only. The terms are the ones the
                            // merchant picked in the form.
                            $returns_accepted = sanitize_key(wp_unslash($_POST['returns_accepted'] ?? '1')) !== '0';
                            $return_days      = absint($_POST['return_days'] ?? 30);
                            if (!in_array($return_days, [14, 30, 60], true)) {
                                $return_days = 30;
                            }
                            $return_payer = sanitize_key(wp_unslash($_POST['return_payer'] ?? 'buyer')) === 'seller' ? 'SELLER' : 'BUYER';
                            $return_body  = [
                                'categoryTypes'   => [['name' => 'ALL_EXCLUDING_MOTORS_VEHICLES', 'default' => true]],
                                'returnsAccepted' => $returns_accepted,
                            ];
                            if ($returns_accepted) {
                                $return_body['returnPeriod']            = ['value' => $return_days, 'unit' => 'DAY'];
                                $return_body['returnShippingCostPayer'] = $return_payer;
                                $return_body['refundMethod']            = 'MONEY_BACK';
                            }
                            $result = LFLISTER_Policies::create_return_policy(array_merge($base, $return_body), 0, $account_id);
                            break;
                        case 'payment':
                            // Managed Payments markets (EBAY_US, EBAY_GB, EBAY_AU, EBAY_FR, etc.)
                            // reject any `paymentMethods` field. immediatePay must be a real
                            // bool, not null. categoryTypes is REQUIRED. Sandbox often returns
                            // "Internal error" for partial bodies, so include all three required
                            // top-level keys.
                            $result = LFLISTER_Policies::create_payment_policy(array_merge($base, [
                                'categoryTypes' => [['name' => 'ALL_EXCLUDING_MOTORS_VEHICLES', 'default' => true]],
                                'immediatePay'  => sanitize_key(wp_unslash($_POST['immediate_pay'] ?? '0')) === '1',
                            ]), 0, $account_id);
                            break;
                        default: // 'custom': its type and label are chosen on eBay
                            wp_send_json_error([
                                'ok'      => false,
                                'code'    => 'not_implemented',
                                'created' => false,
                                'type'    => 'custom',
                                'message' => __('Create custom policies on eBay, then refresh this page.', 'lafactory-lister-for-ebay'),
                            ], 501);
                            break;
                    }
                } catch (\Throwable $e) {
                    self::send_mutation_result([
                        'ok' => false,
                        'code' => 'remote_error',
                        'error' => $e->getMessage(),
                    ], __('Policy creation failed.', 'lafactory-lister-for-ebay'));
                }
                // return the normalized DAO identifier and preserve
                // mutation_busy / remote_error instead of wrapping them in success.
                if (!is_array($result)) {
                    $result = ['ok' => false, 'code' => 'remote_error'];
                }
                if (!empty($result['ok'])) {
                    $result['created'] = true;
                    $result['type'] = $ptype;
                    $result['id'] = (string)($result['policy_id'] ?? '');
                }
                self::send_mutation_result($result, __('Policy creation failed.', 'lafactory-lister-for-ebay'));
                break;

            // Inline price update: revise the exact selected listing on eBay,
            // then persist the mirror only after the remote ACK.
            case 'lflister_update_listing_price':
                $listing_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('listing_id'));
                $price_raw = self::posted_field('price');
                if ($listing_id <= 0 || !is_numeric($price_raw) || (float)$price_raw <= 0) {
                    wp_send_json_error([
                        'ok' => false,
                        'code' => 'invalid_request',
                        'message' => __('Select a listing and enter a positive price.', 'lafactory-lister-for-ebay'),
                    ], 422);
                }
                $report = LFLISTER_Sync::bulk_revise_inventory([[
                    'id' => $listing_id,
                    'price' => round((float)$price_raw, 2),
                ]]);
                $report['listing_id'] = $listing_id;
                $report['price'] = round((float)$price_raw, 2);
                $report['message'] = !empty($report['ok'])
                    ? __('The price was confirmed by eBay.', 'lafactory-lister-for-ebay')
                    : implode(' | ', (array)($report['errors'] ?? []));
                if (!empty($report['ok'])) {
                    wp_send_json_success($report, 200);
                }
                if (!empty($report['partial'])) {
                    $report['status'] = LFLISTER_Sync::STATUS_WARNING;
                    wp_send_json_error($report, 207);
                }
                self::send_mutation_result($report, __('eBay did not confirm the selected price.', 'lafactory-lister-for-ebay'));
                break;
            // Inline title update: the exact account signs under its mutex,
            // and the local mirror is written only after eBay acknowledged it.
            case 'lflister_update_listing_title':
                $listing_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('listing_id'));
                $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
                $result = LFLISTER_Sync::revise_listing_title($listing_id, $title);
                if (!empty($result['partial'])) {
                    $result['message'] = (string)($result['error'] ?? __('eBay accepted the title, but the local mirror needs reconciliation.', 'lafactory-lister-for-ebay'));
                    wp_send_json_error($result, 207);
                }
                self::send_mutation_result($result, __('eBay did not confirm the selected title.', 'lafactory-lister-for-ebay'));
                break;

            // Inline quantity update: zero ends an eBay listing and therefore
            // requires an explicit replay carrying confirm_zero_stock=1.
            case 'lflister_update_listing_qty':
                $listing_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('listing_id'));
                $qty_raw = self::posted_field('qty');
                if ($listing_id <= 0 || filter_var($qty_raw, FILTER_VALIDATE_INT) === false || (int)$qty_raw < 0) {
                    wp_send_json_error([
                        'ok' => false,
                        'code' => 'invalid_request',
                        'message' => __('Select a listing and enter a non-negative integer quantity.', 'lafactory-lister-for-ebay'),
                    ], 422);
                }
                $qty = (int)$qty_raw;
                if ($qty === 0 && empty($_POST['confirm_zero_stock'])) {
                    wp_send_json_error([
                        'ok' => false,
                        'code' => 'needs_confirmation',
                        'needs_confirmation' => true,
                        'listing_id' => $listing_id,
                        'qty' => 0,
                        'message' => __('Confirm before setting this listing stock to zero on eBay.', 'lafactory-lister-for-ebay'),
                    ], 409);
                }
                $report = LFLISTER_Sync::bulk_revise_inventory([[
                    'id' => $listing_id,
                    'quantity' => $qty,
                ]]);
                $report['listing_id'] = $listing_id;
                $report['qty'] = $qty;
                $report['message'] = !empty($report['ok'])
                    ? ($qty === 0
                        ? __('The listing end was confirmed by eBay.', 'lafactory-lister-for-ebay')
                        : __('The quantity was confirmed by eBay.', 'lafactory-lister-for-ebay'))
                    : implode(' | ', (array)($report['errors'] ?? []));
                if (!empty($report['ok'])) {
                    wp_send_json_success($report, 200);
                }
                if (!empty($report['partial'])) {
                    $report['status'] = LFLISTER_Sync::STATUS_WARNING;
                    wp_send_json_error($report, 207);
                }
                self::send_mutation_result($report, __('eBay did not confirm the selected quantity.', 'lafactory-lister-for-ebay'));
                break;
            // VerifyAddItem dry run.
            // Validates a product against the template / category / policies
            // without publishing. Returns errors, warnings, estimated fees.
            case 'lflister_verify_listing':
                $product_id  = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('product_id'));
                $template_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id'));
                if ($product_id <= 0 || $template_id <= 0) {
                    wp_send_json_error(['message' => __('Invalid parameters', 'lafactory-lister-for-ebay')]);
                }
                $template = LFLISTER_Templates::get($template_id);
                if (!$template) wp_send_json_error(['message' => __('Template not found', 'lafactory-lister-for-ebay')]);
                if (!LFLISTER_Settings::has_token()) {
                    wp_send_json_error(['message' => __('No eBay API token configured', 'lafactory-lister-for-ebay')]);
                }
                $wc_product = wc_get_product($product_id);
                if (!$wc_product) wp_send_json_error(['message' => __('Product not found', 'lafactory-lister-for-ebay')]);

                // No "otherwise the default account" fallback: it would verify
                // in the name of the wrong seller as soon as a template has no
                // account_id. The request is refused rather than guessed.
                $tpl_account_id = \LFLISTER_OAuth::resolve_account_id(
                    (int)($template['account_id'] ?? 0),
                    'AddItem (template #' . (int)($template['template_id'] ?? 0) . ')'
                );
                if ($tpl_account_id < 0) {
                    wp_send_json_error(['message' => $GLOBALS['_lflister_last_ebay_error']]);
                }
                $client = \LFLister\Api\ApiClient::fromSettings((int)$template['site_id'], null, $tpl_account_id);
                $currency    = LFLISTER_Pricing::get_currency($template);
                $credentials = $client->credentialsXml();

                $product_data = LFLISTER_Export::build_product_data($wc_product, $template);
                $batch = [$product_id => $product_data];
                $images_map = LFLISTER_Export::upload_images($batch, $client, $template);

                try {
                    $verify = LFLISTER_Export::verify_items($batch, $template, $images_map, $credentials, $currency, $client);
                } catch (\Exception $e) {
                    wp_send_json_error(['message' => $e->getMessage()]);
                }

                $has_errors = !empty($verify['errors'][$product_id]);
                wp_send_json_success([
                    'product_id' => $product_id,
                    'ok'         => !$has_errors,
                    'errors'     => $verify['errors'][$product_id]   ?? null,
                    'warnings'   => $verify['warnings'][$product_id] ?? null,
                    'fees'       => $verify['fees'][$product_id]     ?? null,
                ]);
                break;


            // Publish or relist a single product.
            case 'lflister_publish_product':
                $product_id  = LFLISTER_Sync::strict_single_positive_id(self::posted_field('product_id'));
                $template_id = LFLISTER_Sync::strict_single_positive_id(self::posted_field('template_id'));
                if ($product_id <= 0 || $template_id <= 0) {
                    wp_send_json_error(['message' => __('Invalid parameters', 'lafactory-lister-for-ebay')]);
                }
                $template = LFLISTER_Templates::get($template_id);
                if (!$template) wp_send_json_error(['message' => __('Template not found', 'lafactory-lister-for-ebay')]);
                // LFLISTER_Export exposes only a static API (export_products).
                // Explicit origin + possible confirmation.
                // The eBay round trip is timed, otherwise the Duration column
                // of Sync Logs would display 0 ms for a call that takes
                // several seconds.
                $t0     = microtime(true);
                $result = LFLISTER_Export::export_products($template, [$product_id], [
                    'origin'    => 'manual',
                    'confirmed' => !empty($_POST['confirm_zero_stock']),
                ]);
                $relist_ms = (int)round((microtime(true) - $t0) * 1000);
                if (is_wp_error($result)) {
                    LFLISTER_Sync::record_relist_outcome(
                        self::listing_id_for($product_id, $template_id), false, 'manual',
                        $result->get_error_message(), true, $relist_ms);
                    wp_send_json_error(['message' => $result->get_error_message()]);
                }
                // The front end must be able to ask for confirmation and replay
                // the call: the request is passed back as is, without drowning
                // it in a mute "success".
                if (!empty($result['needs_confirmation'])) {
                    wp_send_json_error([
                        'message'            => $result['needs_confirmation'][0]['message'] ?? '',
                        'needs_confirmation' => true,
                        'product_id'         => $product_id,
                        'template_id'        => $template_id,
                    ]);
                }
                if (empty($result['success']) && !empty($result['errors'])) {
                    // A manual failure must raise relist_attempts,
                    // otherwise the max_relist_attempts safeguard of the
                    // auto-relist stays at zero while a human replays ten times a
                    // listing eBay refuses.
                    LFLISTER_Sync::record_relist_outcome(
                        self::listing_id_for($product_id, $template_id), false, 'manual',
                        implode(' ', array_map('strval', $result['errors'])), true, $relist_ms);
                    wp_send_json_error([
                        'message'     => implode(' ', array_map('strval', $result['errors'])),
                        'product_id'  => $product_id,
                        'template_id' => $template_id,
                    ]);
                }
                // The MANUAL path writes the same columns as the automatic one
                // (relist_attempts, last_relist_at) and leaves a dated row in
                // lflister_sync_log with its origin.
                LFLISTER_Sync::record_relist_outcome(
                    self::listing_id_for($product_id, $template_id), true, 'manual', '', true, $relist_ms);
                wp_send_json_success(['product_id' => $product_id, 'result' => $result]);
                break;


            // Local synchronization lock. The exact row must exist and every
            // database failure is surfaced instead of being labelled success.
            case 'lflister_lock_listing':
                global $wpdb;
                $listing_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('listing_id'));
                $locked = absint($_POST['locked'] ?? 0) ? 1 : 0;
                if ($listing_id <= 0) {
                    wp_send_json_error(['message' => __('Select a listing.', 'lafactory-lister-for-ebay')], 422);
                }
                $table = LFLISTER_DB::table('listings');
                $exists = (int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings WHERE id = %d",
                    $listing_id
                ));
                if ($exists !== 1) {
                    wp_send_json_error(['message' => __('The selected listing no longer exists.', 'lafactory-lister-for-ebay')], 409);
                }
                $updated = $wpdb->update(
                    $table,
                    ['locked' => $locked],
                    ['id' => $listing_id],
                    ['%d'],
                    ['%d']
                );
                if ($updated === false) {
                    wp_send_json_error(['message' => __('The listing lock could not be saved.', 'lafactory-lister-for-ebay')], 500);
                }
                wp_send_json_success([
                    'listing_id' => $listing_id,
                    'locked' => $locked,
                    'changed' => $updated === 1,
                ], 200);
                break;
            case 'lflister_bulk_relist':
                $listing_ids = LFLISTER_Sync::strict_positive_ids((self::posted_field('listing_ids') ?? []));
                if (empty($listing_ids)) {
                    wp_send_json_error(['message' => __('Select at least one listing.', 'lafactory-lister-for-ebay')], 422);
                }
                global $wpdb;
                $relisted = 0;
                $errors = [];
                $results = [];
                foreach ($listing_ids as $listing_id) {
                    $row = $wpdb->get_row($wpdb->prepare(
                        "SELECT id, product_id, template_id FROM {$wpdb->prefix}lflister_listings WHERE id = %d",
                        $listing_id
                    ), ARRAY_A);
                    if (!$row || empty($row['product_id']) || empty($row['template_id'])) {
                        /* translators: %d: listing ID */
                        $message = sprintf(__('Listing #%d no longer exists or has no template.', 'lafactory-lister-for-ebay'), (int)$listing_id);
                        $errors[] = $message;
                        $results[] = ['ok' => false, 'listing_id' => $listing_id, 'code' => 'selection_conflict', 'error' => $message];
                        continue;
                    }
                    $template = LFLISTER_Templates::get((int)$row['template_id']);
                    if (!$template) {
                        /* translators: %d: template ID */
                        $message = sprintf(__('Template #%d does not exist.', 'lafactory-lister-for-ebay'), (int)$row['template_id']);
                        $errors[] = $message;
                        $results[] = ['ok' => false, 'listing_id' => $listing_id, 'code' => 'selection_conflict', 'error' => $message];
                        continue;
                    }

                    $started = microtime(true);
                    $result = LFLISTER_Export::export_products($template, [(int)$row['product_id']], [
                        'origin' => 'manual',
                        'confirmed' => !empty($_POST['confirm_zero_stock']),
                    ]);
                    $duration_ms = (int)round((microtime(true) - $started) * 1000);
                    $one_errors = array_values(array_filter(array_map('strval', (array)($result['errors'] ?? []))));
                    foreach ((array)($result['refused'] ?? []) as $refusal) {
                        $message = trim((string)($refusal['message'] ?? ''));
                        if ($message !== '') $one_errors[] = $message;
                    }
                    $fatal = trim((string)($result['fatal'] ?? ''));
                    if ($fatal !== '') $one_errors[] = $fatal;
                    $one_ok = (int)($result['success'] ?? 0) === 1
                        && empty($one_errors)
                        && empty($result['needs_confirmation'])
                        && (int)($result['held'] ?? 0) === 0;
                    $code = (string)($result['code'] ?? '');
                    if (!$one_ok && $code === '') {
                        $code = !empty($result['needs_confirmation']) || !empty($result['refused']) || (int)($result['held'] ?? 0) > 0
                            ? 'domain_conflict'
                            : 'remote_error';
                    }
                    if ($one_ok) $relisted++;
                    else $errors = array_merge($errors, $one_errors ?: [__('Relist was not confirmed by eBay.', 'lafactory-lister-for-ebay')]);
                    $results[] = [
                        'ok' => $one_ok,
                        'listing_id' => $listing_id,
                        'product_id' => (int)$row['product_id'],
                        'code' => $one_ok ? 'relisted' : $code,
                        'result' => $result,
                    ];
                    LFLISTER_Sync::record_relist_outcome(
                        $listing_id,
                        $one_ok,
                        'manual',
                        $one_ok ? '' : implode(' ', $one_errors),
                        true,
                        $duration_ms
                    );
                }
                $errors = array_values(array_unique(array_filter(array_map('strval', $errors))));
                $failed = count($listing_ids) - $relisted;
                $payload = [
                    'ok' => $failed === 0,
                    'partial' => $relisted > 0 && $failed > 0,
                    'requested' => count($listing_ids),
                    'relisted' => $relisted,
                    'refused' => $failed,
                    'errors' => array_slice($errors, 0, 20),
                    'results' => $results,
                ];
                if ($payload['ok']) wp_send_json_success($payload, 200);
                if ($payload['partial']) wp_send_json_error($payload, 207);
                $codes = array_values(array_filter(array_map(static function (array $result): string {
                    return empty($result['ok']) ? (string)($result['code'] ?? 'remote_error') : '';
                }, $results)));
                $conflict_only = !empty($codes) && empty(array_diff($codes, ['mutation_busy', 'domain_conflict', 'selection_conflict']));
                wp_send_json_error($payload, $conflict_only ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED);
                break;
            case 'lflister_bulk_end_listings':
                $listing_ids = LFLISTER_Sync::strict_positive_ids(
                    (self::posted_field('listing_ids') ?? [])
                );
                if (empty($listing_ids)) {
                    $message = __('Select at least one listing.', 'lafactory-lister-for-ebay');
                    wp_send_json_error([
                        'status' => LFLISTER_Sync::STATUS_ERROR,
                        'ok' => false,
                        'partial' => false,
                        'requested_ids' => [],
                        'ended_ids' => [],
                        'failed_ids' => [],
                        'ended' => 0,
                        'errors' => [$message],
                        'results' => [],
                        'message' => $message,
                    ], 422);
                }
                $ended_ids = [];
                $failed_ids = [];
                $end_errors = [];
                $end_results = [];
                foreach ($listing_ids as $listing_id) {
                    try {
                        $end_result = LFLISTER_Export::end_listing_by_id($listing_id);
                    } catch (\Throwable $e) {
                        $end_result = [
                            'ok' => false,
                            'code' => 'end_listing_exception',
                            'listing_id' => $listing_id,
                            'ebay_item_id' => '',
                            'remote_ended' => false,
                            'local_ended' => false,
                            'errors' => [$e->getMessage()],
                        ];
                    }
                    $end_results[] = $end_result;
                    if (!empty($end_result['ok'])) {
                        $ended_ids[] = $listing_id;
                    } else {
                        $failed_ids[] = $listing_id;
                        foreach ((array)($end_result['errors'] ?? []) as $end_error) {
                            $end_errors[] = sprintf(
                                /* translators: 1: listing ID, 2: error */
                                __('Listing #%1$d: %2$s', 'lafactory-lister-for-ebay'), (int)$listing_id,
                                esc_html((string)$end_error));
                        }
                    }
                    LFLISTER_Sync::log_event(
                        'end_manual',
                        !empty($end_result['ok']) ? LFLISTER_Sync::STATUS_OK : LFLISTER_Sync::STATUS_ERROR,
                        sprintf(
                            'listing #%d item %s end %s [origin=manual]',
                            $listing_id,
                            (string)($end_result['ebay_item_id'] ?? ''),
                            !empty($end_result['ok']) ? 'succeeded' : 'failed'
                        )
                    );
                }
                $ended_ids = array_values(array_unique($ended_ids));
                $failed_ids = array_values(array_unique($failed_ids));
                $end_errors = array_values(array_unique(array_filter(array_map('strval', $end_errors))));
                $complete = count($ended_ids) === count($listing_ids) && empty($end_errors);
                $has_remote_effect = self::has_remote_end_effect($end_results);
                $status = $complete
                    ? LFLISTER_Sync::STATUS_OK
                    : (!empty($ended_ids) || $has_remote_effect
                        ? LFLISTER_Sync::STATUS_WARNING
                        : LFLISTER_Sync::STATUS_ERROR);
                $payload = [
                    'status'        => $status,
                    'ok'            => $status === LFLISTER_Sync::STATUS_OK,
                    'partial'       => $status === LFLISTER_Sync::STATUS_WARNING,
                    'requested_ids' => $listing_ids,
                    'ended_ids'     => $ended_ids,
                    'failed_ids'    => $failed_ids,
                    'ended'         => count($ended_ids),
                    'errors'        => $end_errors,
                    'results'       => $end_results,
                    'message'       => sprintf(
                        /* translators: 1: ended listings, 2: requested listings */
                        __('Bulk end operation: %1$d of %2$d listing(s) confirmed.', 'lafactory-lister-for-ebay'),
                        count($ended_ids),
                        count($listing_ids)
                    ),
                ];
                if ($status === LFLISTER_Sync::STATUS_ERROR) {
                    $busy_only = !empty($end_results)
                        && count(array_filter($end_results, static function (array $result): bool {
                            return ($result['code'] ?? '') === 'mutation_busy';
                        })) === count($end_results);
                    wp_send_json_error($payload, $busy_only ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED);
                }
                wp_send_json_success($payload, $status === LFLISTER_Sync::STATUS_WARNING ? 207 : 200);
                break;

            // Global end: end EVERY Active listing of a product,
            // across all marketplaces and templates, in a single call.
            case 'lflister_end_product_all':
                $pid = LFLISTER_Sync::strict_single_positive_id(self::posted_field('product_id'));
                if ($pid <= 0) {
                    $message = __('product_id required', 'lafactory-lister-for-ebay');
                    wp_send_json_error([
                        'status' => LFLISTER_Sync::STATUS_ERROR,
                        'ok' => false,
                        'partial' => false,
                        'product_id' => 0,
                        'ended' => 0,
                        'groups' => 0,
                        'errors' => [$message],
                        'results' => [],
                        'message' => $message,
                    ], 422);
                }
                $end_report = LFLISTER_Export::end_product_everywhere($pid);
                $ended = (int)($end_report['ended'] ?? 0);
                $groups = (int)($end_report['groups'] ?? 0);
                $errors = array_values(array_unique(array_filter(array_map(
                    'strval',
                    (array)($end_report['errors'] ?? [])
                ))));
                $complete = $groups > 0 && $ended === $groups && empty($errors);
                $has_remote_effect = self::has_remote_end_effect((array)($end_report['results'] ?? []));
                $status = $complete
                    ? LFLISTER_Sync::STATUS_OK
                    : ($ended > 0 || $has_remote_effect
                        ? LFLISTER_Sync::STATUS_WARNING
                        : LFLISTER_Sync::STATUS_ERROR);
                if ($status === LFLISTER_Sync::STATUS_OK) {
                    $message = sprintf(
                        /* translators: %d: ended listings */
                        __('All %d active eBay listing(s) were ended and confirmed locally.', 'lafactory-lister-for-ebay'), (int)$ended);
                } elseif ($status === LFLISTER_Sync::STATUS_WARNING) {
                    $message = sprintf(
                        /* translators: 1: ended listings, 2: attempted groups */
                        __('The end operation was partial: %1$d of %2$d listing group(s) confirmed.', 'lafactory-lister-for-ebay'), (int)$ended,
                        (int)$groups);
                } else {
                    $message = __('No eBay listing end was confirmed.', 'lafactory-lister-for-ebay');
                }
                $payload = array_merge($end_report, [
                    'status'     => $status,
                    'ok'         => $status === LFLISTER_Sync::STATUS_OK,
                    'partial'    => $status === LFLISTER_Sync::STATUS_WARNING,
                    'product_id' => $pid,
                    'ended'      => $ended,
                    'groups'     => $groups,
                    'errors'     => $errors,
                    'message'    => $message,
                ]);
                if ($status === LFLISTER_Sync::STATUS_ERROR) {
                    $result_rows = (array)($payload['results'] ?? []);
                    $busy_only = !empty($result_rows)
                        && count(array_filter($result_rows, static function (array $row): bool {
                            return ($row['code'] ?? '') === 'mutation_busy';
                        })) === count($result_rows);
                    wp_send_json_error($payload, $busy_only ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED);
                }
                wp_send_json_success($payload, $status === LFLISTER_Sync::STATUS_WARNING ? 207 : 200);
                break;

            case 'lflister_check_price_stock':
                wp_send_json_success(LFLISTER_Tools::check_price_stock());
                break;

            // The comparison of the database with live eBay, rendered on
            // screen so a merchant can find out why their sync is drifting.
            // Read-only, no write call to eBay.
            case 'lflister_audit_sync':
                wp_send_json_success(LFLISTER_Sync::audit_sync());
                break;

            case 'lflister_check_oos':
                wp_send_json_success(LFLISTER_Tools::check_out_of_stock());
                break;

            // Migration from another eBay listing plugin.
            case 'lflister_wplister_detect':
                wp_send_json_success(LFLISTER_WpListerMigrator::detect());
                break;

            case 'lflister_wplister_migrate':
                $dry       = !empty($_POST['dry_run']);
                $overwrite = !empty($_POST['overwrite_existing']);
                $site_id   = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('site_id'));
                self::send_migration_summary(LFLISTER_WpListerMigrator::migrate([
                    'dry_run'            => $dry,
                    'overwrite_existing' => $overwrite,
                    'site_id'            => $site_id,
                ]));
                break;

            case 'lflister_wplister_cleanup':
                // Drops the tables of the migration source. Same bar as
                // dropping this plugin's own tables (lflister_tool_drop_tables).
                if (!current_user_can('manage_options')) { wp_send_json_error(['message' => __('forbidden', 'lafactory-lister-for-ebay')], 403); }
                wp_send_json_success(LFLISTER_WpListerMigrator::cleanup_source());
                break;

            case 'lflister_bulk_price_update':
                $legacy_type = sanitize_key(wp_unslash((string)($_POST['type'] ?? '')));
                $legacy_modes = [
                    'set' => 'set',
                    'percent_increase' => 'pct_up',
                    'percent_decrease' => 'pct_down',
                    'pct_increase' => 'pct_up',
                    'pct_decrease' => 'pct_down',
                    'fixed_increase' => 'fixed_up',
                    'fixed_decrease' => 'fixed_down',
                ];
                $mode = sanitize_key(wp_unslash((string)($_POST['mode'] ?? '')));
                if ($mode === '' && $legacy_type !== '') {
                    $mode = (string)($legacy_modes[$legacy_type] ?? '');
                }
                $price_modes = ['pct_up', 'pct_down', 'fixed_up', 'fixed_down', 'set'];
                $has_price = in_array($mode, $price_modes, true);
                $has_quantity = isset($_POST['new_qty']) && (string)$_POST['new_qty'] !== '';
                if (!$has_price && !$has_quantity) {
                    wp_send_json_error(['code' => 'invalid_request', 'message' => __('Choose a price or quantity operation.', 'lafactory-lister-for-ebay')], 422);
                }
                if ($mode !== '' && !$has_price) {
                    wp_send_json_error(['code' => 'invalid_mode', 'message' => __('Unsupported price operation.', 'lafactory-lister-for-ebay')], 422);
                }

                $ids = LFLISTER_Sync::strict_positive_ids((self::posted_field('ids') ?? []));
                if (empty($ids)) {
                    wp_send_json_error(['code' => 'empty_selection', 'message' => __('Select at least one listing.', 'lafactory-lister-for-ebay')], 422);
                }
                // The raw value is judged before any cast: floatval('') is 0,
                // and a blank "Set Exact Price" became 0.01 on every selected
                // listing. A set price must be above 0, an adjustment at least
                // 0, and a percentage decrease below 100.
                $raw_value = $has_price ? self::posted_field('value') : null;
                $value = 0.0;
                if ($has_price) {
                    $raw_value = is_scalar($raw_value) ? trim((string)$raw_value) : '';
                    $value = is_numeric($raw_value) ? (float)$raw_value : NAN;
                    if (!is_finite($value) || $value < 0
                        || ($mode === 'set' && $value <= 0)
                        || ($mode === 'pct_down' && $value >= 100)) {
                        wp_send_json_error(['code' => 'invalid_price', 'message' => __('Invalid price value.', 'lafactory-lister-for-ebay')], 422);
                    }
                }
                $quantity = $has_quantity ? (int)$_POST['new_qty'] : null;
                if ($has_quantity && (!preg_match('/^[0-9]+$/D', (string) self::posted_field('new_qty')) || $quantity < 0)) {
                    wp_send_json_error(['code' => 'invalid_quantity', 'message' => __('Quantity must be zero or a positive integer.', 'lafactory-lister-for-ebay')], 422);
                }
                if ($has_quantity && $quantity === 0 && empty($_POST['confirm_zero_stock'])) {
                    wp_send_json_error([
                        'code' => 'confirmation_required',
                        'needs_confirmation' => true,
                        'message' => __('Setting quantity to zero will end every selected eBay listing. Confirm to continue.', 'lafactory-lister-for-ebay'),
                    ], 409);
                }

                global $wpdb;
                $table = LFLISTER_DB::table('listings');
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, ebay_item_id, ebay_price, ebay_quantity
                     FROM {$wpdb->prefix}lflister_listings
                     WHERE id IN ("
                     . implode(',', array_fill(0, count($ids), '%d'))
                     . ") AND status = 'Active'",
                    $ids
                ), ARRAY_A) ?: [];
                if (count($rows) !== count($ids)) {
                    wp_send_json_error([
                        'code' => 'selection_conflict',
                        'message' => __('At least one selected listing is missing or inactive. Nothing was changed.', 'lafactory-lister-for-ebay'),
                    ], 409);
                }

                $round_99 = !empty($_POST['round_99']);
                $updates = [];
                foreach ($rows as $row) {
                    $update = [
                        'id' => (int)$row['id'],
                        'ebay_item_id' => (string)$row['ebay_item_id'],
                    ];
                    $changed = false;
                    if ($has_price) {
                        $old_price = (float)$row['ebay_price'];
                        if ($old_price <= 0) {
                            wp_send_json_error([
                                'code' => 'selection_conflict',
                                'message' => __('At least one selected listing has no current eBay price. Nothing was changed.', 'lafactory-lister-for-ebay'),
                            ], 409);
                        }
                        $new_price = $mode === 'pct_up' ? $old_price * (1 + $value / 100)
                            : ($mode === 'pct_down' ? $old_price * (1 - $value / 100)
                            : ($mode === 'fixed_up' ? $old_price + $value
                            : ($mode === 'fixed_down' ? $old_price - $value : $value)));
                        if ($round_99 && $mode !== 'set') $new_price = floor($new_price) + 0.99;
                        // A decrease larger than the price is refused, never
                        // floored to 0.01 and sent to eBay.
                        if (round($new_price, 2) < 0.01) {
                            wp_send_json_error([
                                'code' => 'invalid_price',
                                'message' => __('This adjustment would bring at least one selected listing to zero or below. Nothing was changed.', 'lafactory-lister-for-ebay'),
                            ], 422);
                        }
                        $new_price = round($new_price, 2);
                        if (abs($new_price - $old_price) > 0.001) {
                            $update['price'] = $new_price;
                            $changed = true;
                        }
                    }
                    if ($has_quantity && $quantity !== (int)$row['ebay_quantity']) {
                        $update['quantity'] = $quantity;
                        $changed = true;
                    }
                    if ($changed) $updates[] = $update;
                }
                if (empty($updates)) {
                    wp_send_json_success([
                        'ok' => true,
                        'updated' => 0,
                        'total' => count($ids),
                        'message' => __('All selected values are already correct.', 'lafactory-lister-for-ebay'),
                    ], 200);
                }

                $sync_report = LFLISTER_Sync::bulk_revise_inventory($updates);
                $payload = array_merge($sync_report, [
                    'updated' => (int)($sync_report['confirmed'] ?? 0),
                    'total' => count($updates),
                ]);
                if (!empty($sync_report['ok'])) {
                    wp_send_json_success($payload, 200);
                }
                if (!empty($sync_report['partial'])) {
                    $payload['status'] = LFLISTER_Sync::STATUS_WARNING;
                    wp_send_json_success($payload, 207);
                }
                $code = (string)($sync_report['code'] ?? 'remote_error');
                wp_send_json_error($payload, $code === 'mutation_busy' ? 409 : (in_array($code, ['invalid_request', 'missing_account', 'variation_listing'], true) ? 422 : LFLISTER_HTTP_UPSTREAM_FAILED));
                break;

            case 'lflister_quickgrid_update':
                // Inline price/stock edit from products quickgrid
                $product_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('product_id'));
                if (!$product_id) { wp_send_json_error(['message' => __('Invalid product ID', 'lafactory-lister-for-ebay')]); }

                $product = wc_get_product($product_id);
                if (!$product) { wp_send_json_error(['message' => __('Product not found', 'lafactory-lister-for-ebay')]); }

                // The same rules as the cells the screen makes editable.
                if (isset($_POST['price']) && !LFLISTER_Templates::quickgrid_price_editable($product)) {
                    wp_send_json_error(['message' => sprintf(
                        /* translators: %s: product name */
                        __('%s: the price of a product on sale or of a variable product is edited in WooCommerce.', 'lafactory-lister-for-ebay'),
                        $product->get_name()
                    )], 422);
                }
                if (isset($_POST['stock']) && !LFLISTER_Templates::quickgrid_stock_editable($product)) {
                    wp_send_json_error(['message' => sprintf(
                        /* translators: %s: product name */
                        __('%s: WooCommerce does not manage the stock of this product. Enable stock management in WooCommerce first.', 'lafactory-lister-for-ebay'),
                        $product->get_name()
                    )], 422);
                }
                // The raw cell is judged before any cast: a cleared cell, or
                // "12,50" which a number input reports as empty, posts '' and
                // (float)'' is 0, a free product in the shop.
                $updated = [];
                if (isset($_POST['price'])) {
                    $raw_price = trim((string) self::posted_field('price'));
                    if (!is_numeric($raw_price) || !is_finite((float)$raw_price) || round((float)$raw_price, 2) <= 0) {
                        wp_send_json_error(['code' => 'invalid_price', 'message' => sprintf(
                            /* translators: %s: product name */
                            __('%s: the price must be a number above 0. Nothing was saved.', 'lafactory-lister-for-ebay'),
                            $product->get_name()
                        )], 422);
                    }
                    $new_price = round((float)$raw_price, 2);
                    $product->set_regular_price($new_price);
                    $updated['price'] = $new_price;
                }
                if (isset($_POST['stock'])) {
                    $raw_stock = trim((string) self::posted_field('stock'));
                    if (!preg_match('/^[0-9]+$/D', $raw_stock)) {
                        wp_send_json_error(['code' => 'invalid_quantity', 'message' => sprintf(
                            /* translators: %s: product name */
                            __('%s: the stock must be zero or a positive whole number. Nothing was saved.', 'lafactory-lister-for-ebay'),
                            $product->get_name()
                        )], 422);
                    }
                    $new_stock = (int)$raw_stock;
                    // A stock of 0 ends the product's eBay listings, so it needs
                    // the same explicit confirmation as every other quantity path.
                    if ($new_stock === 0 && empty($_POST['confirm_zero_stock'])) {
                        wp_send_json_error([
                            'code' => 'confirmation_required',
                            'needs_confirmation' => true,
                            'message' => sprintf(
                                /* translators: %s: product name */
                                __('%s: a stock of 0 ends its eBay listings. Confirm to continue.', 'lafactory-lister-for-ebay'),
                                $product->get_name()
                            ),
                        ], 409);
                    }
                    // WooCommerce derives the stock status on save, backorders
                    // included: forcing "outofstock" at 0 ignored them.
                    $product->set_stock_quantity($new_stock);
                    $updated['stock'] = $new_stock;
                }
                $product->save();
                wp_send_json_success(['product_id' => $product_id, 'updated' => $updated]);
                break;


            case 'lflister_export_listings_csv':
                // Export current listings as CSV
                global $wpdb;
                $template_filter_id = isset($_POST['template_id']) ? LFLISTER_Sync::strict_optional_positive_id(self::posted_field('template_id')) : 0;
                $template_filter_id = max(0, (int) $template_filter_id);
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT l.ebay_item_id, l.title, l.ebay_price, l.status, l.ebay_quantity, l.last_sync,
                            p.post_title as product_name
                     FROM {$wpdb->prefix}lflister_listings l
                     LEFT JOIN {$wpdb->posts} p ON p.ID = l.product_id
                     WHERE (%d = 0 OR template_id = %d)
                     ORDER BY l.last_sync DESC LIMIT 2000",
                    $template_filter_id,
                    $template_filter_id
                ), ARRAY_A);

                if (empty($rows)) {
                    wp_send_json_success(['csv' => '', 'count' => 0]);
                    break;
                }

                $csv_lines = ['eBay Item ID,Title,Price,Status,Quantity,Last Sync,Product Name'];
                foreach ($rows as $r) {
                    $csv_lines[] = implode(',', array_map(function($v) {
                        return '"' . str_replace('"', '""', (string)$v) . '"';
                    }, $r));
                }
                wp_send_json_success([
                    'csv'   => implode("\n", $csv_lines),
                    'count' => count($rows),
                ]);
                break;

            // DB optimizer (exposed as separate AJAX for Tools page)
            case 'lflister_optimize_db':
                global $wpdb;
                // No second nonce check here: handle() has just validated the
                // `nonce` parameter against 'lflister_nonce', and one nonce cannot
                // satisfy two actions. Access control is done above
                // (check_ajax_referer + current_user_can).
                // Every plugin table: the confirmation announces the count and
                // size of all of them (LFLISTER_Tools::danger_zone_counts()).
                $lflister_opt_tables = $wpdb->get_col($wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $wpdb->esc_like($wpdb->prefix . 'lflister_') . '%'
                )) ?: [];
                $opt_count = 0;
                foreach ($lflister_opt_tables as $tbl) {
                    if ($wpdb->query($wpdb->prepare('OPTIMIZE TABLE %i', $tbl)) !== false) { $opt_count++; }
                }
                /* translators: %d: number of optimized tables */
                wp_send_json_success(['message' => sprintf(__('%d tables optimized', 'lafactory-lister-for-ebay'), (int)$opt_count)]);
                break;

            // Bulk mark orders as shipped
            //
            // Each order goes through LFLISTER_Orders::mark_shipped(), which calls
            // eBay, writes locally only on acceptance, and logs. The counter
            // reports what eBay accepted, and a refusal is never shown as a
            // success.
            case 'lflister_bulk_mark_shipped':
                $order_ids = LFLISTER_Sync::strict_opaque_ids(
                    (self::posted_field('ids') ?? [])
                );
                if (empty($order_ids)) {
                    throw new \UnexpectedValueException(esc_html__('Select at least one order.', 'lafactory-lister-for-ebay'));
                }
                $tracking  = sanitize_text_field(wp_unslash($_POST['tracking'] ?? ''));
                $carrier   = sanitize_text_field(wp_unslash($_POST['carrier'] ?? ''));
                // The account the Orders screen listed these orders from.
                $orders_account = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'));

                $updated = 0;
                $busy    = 0;
                $failed  = [];
                foreach ($order_ids as $oid) {
                    $res = LFLISTER_Orders::mark_shipped($oid, $tracking, $carrier, $orders_account);
                    if (!empty($res['ok'])) {
                        $updated++;
                    } else {
                        if (($res['code'] ?? '') === 'mutation_busy') {
                            $busy++;
                        }
                        $failed[] = sprintf(
                            /* translators: 1: eBay order ID, 2: reason given by eBay */
                            __('%1$s: %2$s', 'lafactory-lister-for-ebay'),
                            $oid,
                            (string)($res['error'] ?? __('eBay gave no reason.', 'lafactory-lister-for-ebay'))
                        );
                    }
                }

                $message = sprintf(
                    /* translators: %d: number of orders */
                    _n('%d order marked shipped', '%d orders marked shipped', $updated, 'lafactory-lister-for-ebay'), (int)$updated);
                // A partial batch is not a success: it says so, with the detail.
                if ($failed) {
                    $failed_count = count($failed);
                    $http_status = $updated > 0
                        ? 207
                        : ($busy === $failed_count ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED);
                    wp_send_json_error([
                        'message' => $message . ' - ' . sprintf(
                            /* translators: %d: number of orders */
                            _n('%d refused by eBay', '%d refused by eBay', $failed_count, 'lafactory-lister-for-ebay'), (int)$failed_count),
                        'code'    => $busy === $failed_count ? 'mutation_busy' : ($updated > 0 ? 'partial_failure' : 'remote_error'),
                        'status'  => $updated > 0 || $busy > 0 ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_ERROR,
                        'updated' => $updated,
                        'busy'    => $busy,
                        'failed'  => $failed,
                    ], $http_status);
                }
                wp_send_json_success(['message' => $message, 'updated' => $updated]);
                break;

            // API ping against the exact configured account and its own
            // Sandbox/Production endpoint.
            case 'lflister_ping_api':
                $requested_account_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'));
                $account = $requested_account_id > 0
                    ? LFLISTER_OAuth::get_account($requested_account_id)
                    : LFLISTER_OAuth::get_default_account();
                $account_id = (int)($account['account_id'] ?? 0);
                if ($account_id <= 0) {
                    wp_send_json_error([
                        'ok' => false,
                        'code' => 'missing_account',
                        'message' => __('Select or configure an eBay account before testing the API.', 'lafactory-lister-for-ebay'),
                    ], 422);
                }

                $t0 = microtime(true);
                try {
                    $client = \LFLister\Api\ApiClient::fromAccount(
                        $account_id,
                        null,
                        (int)($account['site_id'] ?? 0),
                        4
                    );
                    $client->request('GeteBayOfficialTime', []);
                } catch (\Throwable $e) {
                    $ms = (int)round((microtime(true) - $t0) * 1000);
                    wp_send_json_error([
                        'ok' => false,
                        'code' => 'remote_error',
                        'account_id' => $account_id,
                        'ms' => $ms,
                        'status' => 'error',
                        'message' => $e->getMessage(),
                    ], LFLISTER_HTTP_UPSTREAM_FAILED);
                }
                $ms = (int)round((microtime(true) - $t0) * 1000);
                $hist = get_option('lflister_ping_history', []);
                if (!is_array($hist)) $hist = [];
                $hist[] = ['ms' => $ms, 'ts' => time(), 'account_id' => $account_id];
                if (count($hist) > 10) $hist = array_slice($hist, -10);
                update_option('lflister_ping_history', $hist);
                wp_send_json_success([
                    'ok' => true,
                    'account_id' => $account_id,
                    'ms' => $ms,
                    'status' => 'ok',
                ], 200);
                break;
            // Clear the eBay data cache: categories, shipping services and
            // category aspects.
            case 'lflister_clear_cache':
                if (!current_user_can('manage_options')) { wp_send_json_error(['message' => __('forbidden', 'lafactory-lister-for-ebay')], 403); }
                global $wpdb;
                $deleted = 0;
                $cache_tables = [
                    $wpdb->prefix . 'lflister_categories',
                    $wpdb->prefix . 'lflister_shipping_services',
                    $wpdb->prefix . 'lflister_category_aspects',
                ];
                foreach ($cache_tables as $tbl) {
                    $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $tbl));
                    if ($exists) {
                        $rows = $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $tbl));
                        $wpdb->query($wpdb->prepare('TRUNCATE TABLE %i', $tbl));
                        $deleted += (int)$rows;
                    }
                }
                // Also delete WP transient-based caches
                $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_lflister\_%' OR option_name LIKE '\_transient\_timeout\_lflister\_%'");
                wp_send_json_success(['message' => sprintf(
                    /* translators: %d: number of cached rows removed */
                    _n('Cache cleared: %d row removed', 'Cache cleared: %d rows removed', $deleted, 'lafactory-lister-for-ebay'), $deleted), 'rows' => $deleted]);
                break;

            // Sold-out modal of the Listings screen. end_oos ends, one by one
            // through EndItem, every Active listing whose WooCommerce product
            // is out of stock. Any other operation is refused.
            case 'lflister_bulk_action': {
                global $wpdb;
                $bulk = sanitize_text_field(wp_unslash($_POST['bulk_action'] ?? ''));
                $only_oos = !empty($_POST['filter_oos']);
                if (!$only_oos || $bulk !== 'end_oos') {
                    wp_send_json_error(['message' => __('Unsupported bulk action.', 'lafactory-lister-for-ebay')], 422);
                }
                // No account named: every account's sold-out listings, each
                // ended under its own account by end_listing_by_id(). The
                // screen sends none, and asking for a choice it cannot make
                // left the listings live on every two-account install.
                $account_id = LFLISTER_Sync::strict_optional_positive_id(self::posted_field('account_id'));
                if ($account_id > 0 && !LFLISTER_OAuth::get_account($account_id)) {
                    wp_send_json_error([
                        'ok' => false,
                        'code' => 'missing_account',
                        'message' => __('Select an eBay account.', 'lafactory-lister-for-ebay'),
                    ], 422);
                }

                $account_filter_id = max(0, (int) $account_id);
                // LEFT JOIN: a listing adopted without a template (import,
                // reconcile, Match products) is counted by "Fix Sold Out (N)"
                // and must be ended by it too.
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT l.id
                     FROM {$wpdb->prefix}lflister_listings l
                     LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
                     INNER JOIN {$wpdb->postmeta} pm
                             ON pm.post_id = l.product_id AND pm.meta_key = '_stock_status'
                     WHERE l.status = 'Active' AND pm.meta_value = 'outofstock' AND (%d = 0 OR t.account_id = %d)
                     ORDER BY l.id",
                    $account_filter_id,
                    $account_filter_id
                ), ARRAY_A);
                if ($rows === null) {
                    wp_send_json_error(['message' => __('Sold-out listings could not be loaded.', 'lafactory-lister-for-ebay')], 500);
                }
                if (empty($rows)) {
                    wp_send_json_success([
                        'ok' => true,
                        'message' => __('No sold-out listings to update for this account.', 'lafactory-lister-for-ebay'),
                        'requested' => 0,
                        'ended' => 0,
                        'failed' => 0,
                        'results' => [],
                    ], 200);
                }

                $ended = 0;
                $failed = 0;
                $errors = [];
                $results = [];
                foreach ($rows as $row) {
                    try {
                        $result = LFLISTER_Export::end_listing_by_id((int)$row['id']);
                    } catch (\Throwable $e) {
                        $result = [
                            'ok' => false,
                            'code' => 'remote_error',
                            'listing_id' => (int)$row['id'],
                            'errors' => [$e->getMessage()],
                        ];
                    }
                    $results[] = $result;
                    if (!empty($result['ok']) && !empty($result['local_ended'])) {
                        $ended++;
                        continue;
                    }
                    $failed++;
                    foreach ((array)($result['errors'] ?? []) as $message) {
                        $message = trim((string)$message);
                        if ($message !== '') $errors[] = $message;
                    }
                }
                $errors = array_values(array_unique($errors));
                $message = sprintf(
                    /* translators: 1: ended listings, 2: requested listings */
                    __('Sold-out end operation: %1$d of %2$d listing(s) confirmed.', 'lafactory-lister-for-ebay'), (int)$ended,
                    count($rows));
                $payload = [
                    'ok' => $failed === 0,
                    'partial' => $ended > 0 && $failed > 0,
                    'account_id' => $account_id,
                    'requested' => count($rows),
                    'ended' => $ended,
                    'failed' => $failed,
                    'errors' => $errors,
                    'results' => $results,
                    'message' => $message,
                ];
                if ($payload['ok']) wp_send_json_success($payload, 200);
                if ($payload['partial']) wp_send_json_error($payload, 207);
                $busy_only = !empty($results)
                    && count(array_filter($results, static function (array $result): bool {
                        return ($result['code'] ?? '') === 'mutation_busy';
                    })) === count($results);
                wp_send_json_error($payload, $busy_only ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED);
                break;
            }
            default:
                wp_send_json_error(['message' => __('Unknown action', 'lafactory-lister-for-ebay')]);
        }
    }
    // phpcs:enable WordPress.Security.NonceVerification
}
