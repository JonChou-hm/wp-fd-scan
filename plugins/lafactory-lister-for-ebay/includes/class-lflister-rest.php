<?php
defined('ABSPATH') || exit;

class LFLISTER_REST {
    const NS = 'lflister/v1';

    public static function init(): void {
        add_action('rest_api_init', [self::class, 'register_routes']);
    }

    /**
     * Build the route table. Each entry includes its inline permission_callback
     * which calls current_user_can() so static analyzers can verify cap-gating.
     */
    private static function routes(): array {
        return [
            [
                'route'   => '/listings',
                'methods' => 'GET',
                'cb'      => [self::class, 'get_listings'],
                'permission_callback' => static function () {
                    return current_user_can('lflister_edit_listings')
                        ? true
                        : new WP_Error('lflister_auth_cap_missing', __('Permission denied.', 'lafactory-lister-for-ebay'), ['status' => 403]);
                },
            ],
            [
                'route'   => '/listings/sync',
                'methods' => 'POST',
                'cb'      => [self::class, 'sync_listings'],
                'permission_callback' => static function () {
                    return current_user_can('lflister_sync_listings')
                        ? true
                        : new WP_Error('lflister_auth_cap_missing', __('Permission denied.', 'lafactory-lister-for-ebay'), ['status' => 403]);
                },
            ],
            [
                'route'   => '/listings/(?P<id>[\w-]+)',
                'methods' => 'PATCH',
                'cb'      => [self::class, 'patch_listing'],
                'permission_callback' => static function () {
                    return current_user_can('lflister_edit_listings')
                        ? true
                        : new WP_Error('lflister_auth_cap_missing', __('Permission denied.', 'lafactory-lister-for-ebay'), ['status' => 403]);
                },
            ],
            [
                'route'   => '/listings/(?P<id>[\w-]+)/end',
                'methods' => 'POST',
                'cb'      => [self::class, 'end_listing'],
                'permission_callback' => static function () {
                    return current_user_can('lflister_edit_listings')
                        ? true
                        : new WP_Error('lflister_auth_cap_missing', __('Permission denied.', 'lafactory-lister-for-ebay'), ['status' => 403]);
                },
            ],
            [
                'route'   => '/orders',
                'methods' => 'GET',
                'cb'      => [self::class, 'get_orders'],
                'permission_callback' => static function () {
                    return current_user_can('lflister_manage_orders')
                        ? true
                        : new WP_Error('lflister_auth_cap_missing', __('Permission denied.', 'lafactory-lister-for-ebay'), ['status' => 403]);
                },
            ],
            [
                'route'   => '/messages',
                'methods' => 'GET',
                'cb'      => [self::class, 'get_messages'],
                'permission_callback' => static function () {
                    return current_user_can('lflister_manage_messages')
                        ? true
                        : new WP_Error('lflister_auth_cap_missing', __('Permission denied.', 'lafactory-lister-for-ebay'), ['status' => 403]);
                },
            ],
            [
                'route'   => '/accounts',
                'methods' => 'GET',
                'cb'      => [self::class, 'get_accounts'],
                'permission_callback' => static function () {
                    return current_user_can('lflister_connect_account')
                        ? true
                        : new WP_Error('lflister_auth_cap_missing', __('Permission denied.', 'lafactory-lister-for-ebay'), ['status' => 403]);
                },
            ],
            [
                'route'   => '/accounts/(?P<id>[\w-]+)/reconnect',
                'methods' => 'POST',
                'cb'      => [self::class, 'reconnect_account'],
                'permission_callback' => static function () {
                    return current_user_can('lflister_connect_account')
                        ? true
                        : new WP_Error('lflister_auth_cap_missing', __('Permission denied.', 'lafactory-lister-for-ebay'), ['status' => 403]);
                },
            ],
            [
                'route'   => '/system/status',
                'methods' => 'GET',
                'cb'      => [self::class, 'get_system_status'],
                'permission_callback' => static function () {
                    return current_user_can('manage_lflister')
                        ? true
                        : new WP_Error('lflister_auth_cap_missing', __('Permission denied.', 'lafactory-lister-for-ebay'), ['status' => 403]);
                },
            ],
            [
                // DB <-> live eBay audit (multi-account, read-only). Exposes
                // LFLISTER_Sync::audit_sync over REST for users without a CLI
                // terminal. POST on purpose: server side it is read-only, but
                // the audit fires a heavy external API call, so we want a CSRF
                // nonce closed by POST + permission_callback.
                'route'   => '/sync/audit',
                'methods' => 'POST',
                'cb'      => [self::class, 'sync_audit'],
                'permission_callback' => static function () {
                    return current_user_can('manage_lflister')
                        ? true
                        : new WP_Error('lflister_auth_cap_missing', __('Permission denied.', 'lafactory-lister-for-ebay'), ['status' => 403]);
                },
            ],
            [
                'route'   => '/prefs',
                'methods' => 'GET',
                'cb'      => [self::class, 'get_prefs'],
                'permission_callback' => static function () {
                    return current_user_can('manage_lflister')
                        ? true
                        : new WP_Error('lflister_auth_cap_missing', __('Permission denied.', 'lafactory-lister-for-ebay'), ['status' => 403]);
                },
            ],
            [
                'route'   => '/prefs',
                'methods' => 'PATCH',
                'cb'      => [self::class, 'patch_prefs'],
                'permission_callback' => static function () {
                    return current_user_can('manage_lflister')
                        ? true
                        : new WP_Error('lflister_auth_cap_missing', __('Permission denied.', 'lafactory-lister-for-ebay'), ['status' => 403]);
                },
            ],
        ];
    }

    public static function register_routes(): void {
        foreach (self::routes() as $r) {
            register_rest_route(self::NS, $r['route'], [
                'methods'             => $r['methods'],
                'callback'            => $r['cb'],
                'permission_callback' => $r['permission_callback'],
            ]);
        }
    }

    public static function get_listings(WP_REST_Request $request) {
        return new WP_REST_Response([
            'ok' => false,
            'code' => 'not_implemented',
            'error' => __('The listings REST collection is not implemented.', 'lafactory-lister-for-ebay'),
        ], 501);
    }

    public static function sync_listings(WP_REST_Request $request) {
        global $wpdb;
        $body = $request->get_json_params();
        $raw_ids = (is_array($body) && isset($body['ids']) && is_array($body['ids']))
            ? $body['ids']
            : [];
        if (empty($raw_ids)) {
            return new WP_REST_Response([
                'status' => LFLISTER_Sync::STATUS_ERROR,
                'ok'     => false,
                'error'  => __('Select at least one listing.', 'lafactory-lister-for-ebay'),
            ], 422);
        }
        try {
            $ids = LFLISTER_Sync::strict_positive_ids($raw_ids);
        } catch (\UnexpectedValueException $e) {
            return new WP_REST_Response([
                'status' => LFLISTER_Sync::STATUS_ERROR,
                'ok'     => false,
                'error'  => __('Every selected listing ID must be a positive integer.', 'lafactory-lister-for-ebay'),
            ], 422);
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.id, l.product_id, l.status, l.ebay_item_id, t.account_id
               FROM {$wpdb->prefix}lflister_listings l
               INNER JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
              WHERE l.id IN (" . implode(',', array_fill(0, count($ids), '%d')) . ")
              ORDER BY l.id ASC",
            ...array_map('intval', $ids)
        ), ARRAY_A) ?: [];
        if (count($rows) !== count($ids)) {
            return new WP_REST_Response([
                'status' => LFLISTER_Sync::STATUS_ERROR,
                'ok'     => false,
                'error'  => __('At least one selected listing no longer exists.', 'lafactory-lister-for-ebay'),
            ], 404);
        }
        foreach ($rows as $row) {
            if ((string)$row['status'] !== 'Active' || (int)$row['account_id'] <= 0) {
                return new WP_REST_Response([
                    'status' => LFLISTER_Sync::STATUS_ERROR,
                    'ok'     => false,
                    'error'  => __('Only active listings linked to an exact eBay account can be synchronized.', 'lafactory-lister-for-ebay'),
                ], 409);
            }
        }

        $groups = [];
        foreach ($rows as $row) {
            $account_id = (int)$row['account_id'];
            $groups[$account_id]['products'][] = (int)$row['product_id'];
            $groups[$account_id]['listings'][] = (int)$row['id'];
        }

        $reports = [];
        $errors = [];
        $operation_statuses = [];
        $verified_ids = [];
        $ended_ids = [];
        $failed_ids = [];
        $conflict_groups = 0;
        $downstream_error_groups = 0;
        foreach ($groups as $account_id => $scope) {
            $group_listing_ids = array_values(array_unique(array_map('intval', $scope['listings'])));
            try {
                $report = LFLISTER_Sync::manual_sync_selected(
                    (int)$account_id,
                    array_values(array_unique(array_map('intval', $scope['products']))),
                    $group_listing_ids
                );
                $report_status = (string)($report['status'] ?? LFLISTER_Sync::STATUS_ERROR);
                if (!in_array($report_status, [LFLISTER_Sync::STATUS_OK, LFLISTER_Sync::STATUS_WARNING, LFLISTER_Sync::STATUS_ERROR], true)) {
                    $report_status = empty($report['errors'])
                        ? LFLISTER_Sync::STATUS_OK
                        : (!empty($report['verified_listing_ids'])
                            ? LFLISTER_Sync::STATUS_WARNING
                            : LFLISTER_Sync::STATUS_ERROR);
                }
                $report['status'] = $report_status;
                $report['requested_listing_ids'] = $group_listing_ids;
                $verified_ids = array_merge(
                    $verified_ids,
                    (array)($report['verified_listing_ids'] ?? [])
                );
                $ended_ids = array_merge(
                    $ended_ids,
                    (array)($report['ended_listing_ids'] ?? [])
                );
                $failed_ids = array_merge(
                    $failed_ids,
                    (array)($report['failed_listing_ids'] ?? [])
                );
                if ($report_status === LFLISTER_Sync::STATUS_ERROR) {
                    $downstream_error_groups++;
                    $failed_ids = array_merge(
                        $failed_ids,
                        array_diff($group_listing_ids, (array)($report['verified_listing_ids'] ?? []))
                    );
                }
                foreach ((array)($report['errors'] ?? []) as $error) {
                    $errors[] = sprintf('Account #%1$d: %2$s', (int)$account_id, (string)$error);
                }
            } catch (LFLISTER_Mutation_Busy_Exception | LFLISTER_Selection_Conflict_Exception $e) {
                $report_status = LFLISTER_Sync::STATUS_ERROR;
                $conflict_groups++;
                $failed_ids = array_merge($failed_ids, $group_listing_ids);
                $error = sprintf('Account #%1$d: %2$s', (int)$account_id, $e->getMessage());
                $errors[] = $error;
                $report = [
                    'status'                 => $report_status,
                    'code'                   => $e instanceof LFLISTER_Mutation_Busy_Exception
                        ? 'mutation_busy'
                        : 'selection_conflict',
                    'account_id'             => (int)$account_id,
                    'requested_listing_ids'  => $group_listing_ids,
                    'verified_listing_ids'   => [],
                    'ended_listing_ids'      => [],
                    'failed_listing_ids'     => $group_listing_ids,
                    'products_processed'     => 0,
                    'products_synced'        => 0,
                    'listings_processed'     => 0,
                    'errors'                 => [$e->getMessage()],
                    'details'                => [],
                ];
            } catch (\InvalidArgumentException $e) {
                $report_status = LFLISTER_Sync::STATUS_ERROR;
                $conflict_groups++;
                $failed_ids = array_merge($failed_ids, $group_listing_ids);
                $error = sprintf('Account #%1$d: %2$s', (int)$account_id, $e->getMessage());
                $errors[] = $error;
                $report = [
                    'status'                 => $report_status,
                    'code'                   => 'domain_conflict',
                    'account_id'             => (int)$account_id,
                    'requested_listing_ids'  => $group_listing_ids,
                    'verified_listing_ids'   => [],
                    'ended_listing_ids'      => [],
                    'failed_listing_ids'     => $group_listing_ids,
                    'products_processed'     => 0,
                    'products_synced'        => 0,
                    'listings_processed'     => 0,
                    'errors'                 => [$e->getMessage()],
                    'details'                => [],
                ];
            } catch (\Throwable $e) {
                $report_status = LFLISTER_Sync::STATUS_ERROR;
                $downstream_error_groups++;
                $failed_ids = array_merge($failed_ids, $group_listing_ids);
                $error = sprintf('Account #%1$d: %2$s', (int)$account_id, $e->getMessage());
                $errors[] = $error;
                $report = [
                    'status'                 => $report_status,
                    'code'                   => 'downstream_error',
                    'account_id'             => (int)$account_id,
                    'requested_listing_ids'  => $group_listing_ids,
                    'verified_listing_ids'   => [],
                    'ended_listing_ids'      => [],
                    'failed_listing_ids'     => $group_listing_ids,
                    'products_processed'     => 0,
                    'products_synced'        => 0,
                    'listings_processed'     => 0,
                    'errors'                 => [$e->getMessage()],
                    'details'                => [],
                ];
            }
            $operation_statuses[] = $report_status;
            $reports[] = $report;
        }

        $verified_ids = array_values(array_unique(array_map('intval', $verified_ids)));
        $ended_ids = array_values(array_unique(array_map('intval', $ended_ids)));
        $failed_ids = array_values(array_unique(array_map('intval', $failed_ids)));
        $errors = array_values(array_unique(array_filter(array_map('strval', $errors))));
        $all_ok = !empty($operation_statuses)
            && empty(array_diff($operation_statuses, [LFLISTER_Sync::STATUS_OK]))
            && empty($errors);
        $has_success = in_array(LFLISTER_Sync::STATUS_OK, $operation_statuses, true)
            || in_array(LFLISTER_Sync::STATUS_WARNING, $operation_statuses, true);
        $status_name = $all_ok
            ? LFLISTER_Sync::STATUS_OK
            : ($has_success ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_ERROR);
        if ($status_name === LFLISTER_Sync::STATUS_OK) {
            $http_status = 200;
        } elseif ($status_name === LFLISTER_Sync::STATUS_WARNING) {
            $http_status = 207;
        } else {
            $http_status = $conflict_groups > 0 && $downstream_error_groups === 0 ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED;
        }

        return new WP_REST_Response([
            'status'        => $status_name,
            'ok'            => $status_name === LFLISTER_Sync::STATUS_OK,
            'partial'       => $status_name === LFLISTER_Sync::STATUS_WARNING,
            'requested_ids' => $ids,
            'verified_ids'  => $verified_ids,
            'ended_ids'     => $ended_ids,
            'failed_ids'    => $failed_ids,
            'processed'     => count($verified_ids),
            'reports'       => $reports,
            'errors'        => $errors,
            'request_id'    => wp_generate_uuid4(),
        ], $http_status);
    }

    public static function patch_listing(WP_REST_Request $request) {
        return new WP_REST_Response([
            'error' => __('This generic listing patch endpoint is not implemented. Use a supported price, quantity, title or status action.', 'lafactory-lister-for-ebay'),
        ], 501);
    }

    public static function end_listing(WP_REST_Request $request) {
        global $wpdb;
        try {
            $ids = LFLISTER_Sync::strict_positive_ids([$request->get_param('id')]);
            $id = $ids[0];
        } catch (\UnexpectedValueException $e) {
            return new WP_REST_Response([
                'status' => LFLISTER_Sync::STATUS_ERROR,
                'ok'     => false,
                'error'  => __('Invalid listing ID.', 'lafactory-lister-for-ebay'),
            ], 422);
        }
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status, ebay_item_id
               FROM {$wpdb->prefix}lflister_listings
              WHERE id = %d",
            $id
        ), ARRAY_A);
        if (!$row) {
            return new WP_REST_Response([
                'status' => LFLISTER_Sync::STATUS_ERROR,
                'ok'     => false,
                'error'  => __('Listing not found.', 'lafactory-lister-for-ebay'),
            ], 404);
        }
        $row_status = (string)$row['status'];
        if (!in_array($row_status, ['Active', 'Ended'], true)
            || ($row_status === 'Active' && empty($row['ebay_item_id']))
        ) {
            return new WP_REST_Response([
                'status' => LFLISTER_Sync::STATUS_ERROR,
                'ok'     => false,
                'error'  => __('The listing is not active on eBay.', 'lafactory-lister-for-ebay'),
            ], 409);
        }

        try {
            $result = LFLISTER_Export::end_listing_by_id($id);
        } catch (\Throwable $e) {
            $result = [
                'ok'           => false,
                'code'         => 'end_listing_exception',
                'listing_id'   => $id,
                'ebay_item_id' => (string)$row['ebay_item_id'],
                'remote_ended' => false,
                'local_ended'  => false,
                'errors'       => [$e->getMessage()],
            ];
        }
        $result['id'] = $id;
        $already_ended = !empty($result['ok'])
            && (string)($result['code'] ?? '') === 'already_ended'
            && !empty($result['local_ended']);
        $fully_ended = !empty($result['ok'])
            && ((!empty($result['remote_ended']) && !empty($result['local_ended']))
                || $already_ended);
        $remote_only = !empty($result['remote_ended']) && empty($result['local_ended']);
        $result['status'] = $fully_ended
            ? LFLISTER_Sync::STATUS_OK
            : ($remote_only ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_ERROR);
        $result['partial'] = $remote_only;
        if ($fully_ended) {
            $result['message'] = __('The exact eBay listing was ended and the local mirror was confirmed.', 'lafactory-lister-for-ebay');
        } elseif ($remote_only) {
            $result['message'] = __('eBay ended the exact listing, but the local mirror could not be confirmed.', 'lafactory-lister-for-ebay');
        } else {
            $result['message'] = __('The listing end operation was not confirmed by eBay.', 'lafactory-lister-for-ebay');
        }

        if ($fully_ended) {
            return new WP_REST_Response($result, 200);
        }
        if (($result['code'] ?? '') === 'mutation_busy') {
            return new WP_REST_Response($result, 409);
        }
        return new WP_REST_Response($result, $remote_only ? 207 : LFLISTER_HTTP_UPSTREAM_FAILED);
    }

    public static function get_orders(WP_REST_Request $request) {
        return new WP_REST_Response([
            'ok' => false,
            'code' => 'not_implemented',
            'error' => __('The orders REST collection is not implemented.', 'lafactory-lister-for-ebay'),
        ], 501);
    }

    public static function get_messages(WP_REST_Request $request) {
        return new WP_REST_Response([
            'ok' => false,
            'code' => 'not_implemented',
            'error' => __('The messages REST collection is not implemented.', 'lafactory-lister-for-ebay'),
        ], 501);
    }

    public static function get_accounts(WP_REST_Request $request) {
        $items = [];
        foreach (LFLISTER_OAuth::get_accounts() as $account) {
            $items[] = [
                'account_id' => (int)($account['account_id'] ?? 0),
                'seller_id' => (string)($account['seller_id'] ?? ''),
                'label' => (string)($account['label'] ?? ''),
                'listing_mode' => (string)($account['listing_mode'] ?? 'P'),
                'is_default' => (string)($account['is_default'] ?? 'N') === 'Y',
                'connected_at' => (int)($account['connected_at'] ?? 0),
                'token_expires_at' => (int)($account['token_expires_at'] ?? 0),
            ];
        }
        return new WP_REST_Response(['ok' => true, 'items' => $items], 200);
    }

    public static function reconnect_account(WP_REST_Request $request) {
        return new WP_REST_Response([
            'ok' => false,
            'code' => 'not_implemented',
            'error' => __('Account reconnection through REST is not implemented. Use the Accounts screen.', 'lafactory-lister-for-ebay'),
        ], 501);
    }

    public static function get_system_status(WP_REST_Request $request) {
        // Measured values only: a run that never happened has no date, and a
        // state is derived from the journal, never assumed.
        $next_scheduled = wp_next_scheduled('lflister_cron_sync');
        $last_run       = (int)get_option('lflister_last_cron_run', 0);
        $failed_24h     = LFLISTER_Notifications::count_failed_syncs();
        $payload = [
            'sync' => [
                'state'           => $failed_24h > 0 ? 'error' : ($last_run > 0 ? 'ok' : 'unknown'),
                'last_run_at'     => $last_run > 0 ? wp_date('c', $last_run) : null,
                'next_run_at'     => $next_scheduled ? wp_date('c', (int)$next_scheduled) : null,
                'failed_runs_24h' => $failed_24h,
            ],
            'cron' => [
                'wp_cron_disabled'  => (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON),
            ],
            // Real counts for the "Orders to ship" and "Unread messages"
            // dashboard tiles, read from the lflister_* tables and WC orders.
            'orders' => [
                'to_ship' => self::_count_orders_to_ship(),
            ],
            'messages' => [
                'unread' => self::_count_unread_messages(),
            ],
        ];
        return new WP_REST_Response($payload, 200);
    }

    /**
     * Orders to ship, from the same source as the sidebar badge
     * (LFLISTER_Notifications), so the dashboard tile and the badge agree.
     */
    private static function _count_orders_to_ship(): int {
        return LFLISTER_Notifications::count_orders_to_ship();
    }

    /**
     * Unread buyer messages, from the same source as the sidebar badge.
     */
    private static function _count_unread_messages(): int {
        return LFLISTER_Notifications::count_unread_messages();
    }

    /**
     * POST /lflister/v1/sync/audit
     * Cf. LFLISTER_Sync::audit_sync (multi-account, read-only, dry-run).
     * Lets users without a terminal audit the DB against live eBay.
     */
    public static function sync_audit(WP_REST_Request $request) {
        if (!class_exists('LFLISTER_Sync')) {
            return new WP_REST_Response(['code' => 'lflister_sync_unavailable',
                'message' => __('Sync module unavailable.', 'lafactory-lister-for-ebay')], 500);
        }
        try {
            $report = LFLISTER_Sync::audit_sync();
        } catch (\Throwable $e) {
            return new WP_REST_Response(['code' => 'lflister_sync_audit_error',
                'message' => $e->getMessage()], 500);
        }
        $verdict = strtoupper((string)($report['verdict'] ?? 'ERROR'));
        $http = $verdict === 'OK' ? 200 : ($verdict === 'WARNING' ? 207 : LFLISTER_HTTP_UPSTREAM_FAILED);
        return new WP_REST_Response($report, $http);
    }

    public static function get_prefs(WP_REST_Request $request) {
        return new WP_REST_Response(LFLISTER_Prefs::get(), 200);
    }

    public static function patch_prefs(WP_REST_Request $request) {
        $body = $request->get_json_params();
        if (!is_array($body)) $body = [];
        return new WP_REST_Response(LFLISTER_Prefs::patch($body), 200);
    }


}
