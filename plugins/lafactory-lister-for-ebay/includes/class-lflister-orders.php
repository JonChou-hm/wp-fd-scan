<?php
/**
 * Actions on eBay orders: mark an order as shipped, cancel or refund it,
 * and list the carriers that are available for a shipment.
 */

defined('ABSPATH') || exit;

class LFLISTER_Orders
{
    /**
     * The local row of an eBay order.
     *
     * @return array<string,mixed>
     */
    private static function row(string $ebay_order_id): array
    {
        global $wpdb;
        if ($ebay_order_id === '') {
            return [];
        }
        // wc_order_id is selected because mark_shipped() needs the linked
        // WooCommerce order to complete it.
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, account_id, currency, order_status, total_price, wc_order_id FROM {$wpdb->prefix}lflister_orders WHERE ebay_order_id = %s LIMIT 1",
            $ebay_order_id
        ), ARRAY_A);
        return is_array($row) ? $row : [];
    }

    /**
     * Mirror an accepted shipment onto the WooCommerce order.
     *
     * Writes `_lflister_carrier` and `_lflister_tracking` on the WC order, which the
     * orders screen reads, and completes the order once eBay has confirmed
     * the parcel is on its way.
     * Runs only after eBay accepted CompleteSale. A WC-side failure never
     * turns the eBay success into an error: it is reported in the context.
     */
    private static function complete_linked_wc_order(string $ebay_order_id, string $tracking, string $carrier, array &$ctx): void
    {
        if (!function_exists('wc_get_order')) {
            return;
        }
        $row = self::row($ebay_order_id);
        $wc_order_id = (int)($row['wc_order_id'] ?? 0);
        if ($wc_order_id <= 0 && method_exists('LFLISTER_DB', 'get_wc_order_by_ebay_id')) {
            $wc_order_id = (int)LFLISTER_DB::get_wc_order_by_ebay_id($ebay_order_id, (int)($row['account_id'] ?? 0));
        }
        if ($wc_order_id <= 0) {
            return;
        }
        try {
            $wc_order = wc_get_order($wc_order_id);
            if (!$wc_order) {
                return;
            }
            $wc_order->update_meta_data('_lflister_carrier', $carrier);
            $wc_order->update_meta_data('_lflister_tracking', $tracking);
            if (!$wc_order->has_status(['completed', 'cancelled', 'refunded', 'failed'])) {
                $wc_order->set_status(
                    'completed',
                    sprintf(
                        /* translators: 1: carrier, 2: tracking number */
                        __('Shipment confirmed on eBay (carrier: %1$s, tracking: %2$s).', 'lafactory-lister-for-ebay'), esc_html($carrier !== '' ? $carrier : '-'),
                        esc_html($tracking !== '' ? $tracking : '-'))
                );
            }
            $wc_order->save();
            $ctx['wc_order_id'] = $wc_order_id;
        } catch (\Throwable $e) {
            $ctx['wc_order_id'] = $wc_order_id;
            $ctx['wc_order_error'] = $e->getMessage();
        }
    }

    /**
     * The seller account of THIS order.
     *
     * `lflister_orders` carries an `account_id` column filled at import time.
     * Signing with the default account instead would ship, cancel or refund
     * under the wrong seller name on a multi-account install.
     */
    private static function account_for(string $ebay_order_id, string $context, int $explicit_account_id = 0): int
    {
        // The account the Orders screen loaded the order from wins: it lists
        // live eBay orders, some not imported yet, so the cache row may not
        // exist, and a row at account 0 resolves to the wrong seller on a
        // two-account install.
        if ($explicit_account_id > 0 && \LFLISTER_OAuth::get_account($explicit_account_id)) {
            return $explicit_account_id;
        }
        $row = self::row($ebay_order_id);
        return \LFLISTER_OAuth::resolve_account_id_for_seller_api(
            (int)($row['account_id'] ?? 0), $context
        );
    }

    /**
     * Log an order action.
     *
     * Every order action that writes to eBay leaves an entry on the Sync logs
     * screen, so a merchant can read back what went out.
     */
    private static function log_action(string $action, bool $ok, string $error, array $context, float $t0): void
    {
        if (!class_exists('LFLISTER_Sync')) {
            return;
        }
        $label = (string)($context['ebay_order_id'] ?? '');
        \LFLISTER_Sync::log_event(
            $action,
            $ok ? \LFLISTER_Sync::STATUS_OK : \LFLISTER_Sync::STATUS_ERROR,
            $ok ? $action . ' ' . $label : ($error !== '' ? $error : $action . ' failed ' . $label),
            [
                'details'     => wp_json_encode($context),
                'duration_ms' => (int)round((microtime(true) - $t0) * 1000),
            ]
        );
    }

    /**
     * Mark an eBay order as shipped with tracking info.
     *
     * Signs with the order's own account, writes the tracking to the local
     * row once eBay accepted (the Orders screen displays it from there), and
     * logs the action.
     */
    public static function mark_shipped(string $ebay_order_id, string $tracking = '', string $carrier = '', int $account_id = 0): array
    {
        global $wpdb;
        $t0  = microtime(true);
        $ctx = [
            'ebay_order_id' => $ebay_order_id,
            'tracking'      => $tracking,
            'carrier'       => $carrier,
        ];

        if ($ebay_order_id === '') {
            $err = 'Missing eBay order ID';
            self::log_action('mark_shipped', false, $err, $ctx, $t0);
            return ['ok' => false, 'error' => $err];
        }

        try {
            $account_id  = self::account_for($ebay_order_id, 'CompleteSale ' . $ebay_order_id, $account_id);
            $ctx['account_id'] = $account_id;
            $had_local_row = self::row($ebay_order_id) !== [];
            $client = \LFLister\Api\ApiClient::fromSettings(null, null, $account_id);
            $body = [
                'OrderID' => $ebay_order_id,
                'Paid' => 'true',
                'Shipped' => 'true',
            ];
            if ($tracking) {
                $body['Shipment'] = [
                    'ShipmentTrackingDetails' => [
                        'ShipmentTrackingNumber' => $tracking,
                        'ShippingCarrierUsed' => $carrier ?: 'Other',
                    ],
                ];
            }
            $client->request('CompleteSale', $body);

            // An order not imported yet has no local copy to mirror: eBay's
            // acceptance is the whole result, never a "local update failed".
            if (!$had_local_row) {
                self::complete_linked_wc_order($ebay_order_id, $tracking, $carrier, $ctx);
                $ctx['local_row'] = false;
                self::log_action('mark_shipped', true, '', $ctx, $t0);
                return ['ok' => true, 'local_row' => false, 'wc_order_id' => (int)($ctx['wc_order_id'] ?? 0)];
            }

            // eBay accepted, and ONLY then is it written locally. The order
            // matters: an order marked shipped that eBay ignores is worse
            // than an order left open.
            //
            // The lflister_orders table has no `shipped` column, only shipped_date
            // and shipped_at. wpdb::update returns false without writing
            // anything as soon as a field does not exist in the table.
            $now = LFLISTER_Time::now();
            $updated = $wpdb->update(
                LFLISTER_DB::table('orders'),
                [
                    'order_status'    => 'Shipped',
                    'shipped_at'      => $now,
                    'shipped_date'    => $now,
                    'tracking_number' => $tracking,
                    'carrier'         => $carrier,
                ],
                ['ebay_order_id' => $ebay_order_id]
            );
            $local = $wpdb->get_row($wpdb->prepare(
                "SELECT order_status, tracking_number, carrier FROM {$wpdb->prefix}lflister_orders WHERE ebay_order_id = %s",
                $ebay_order_id
            ), ARRAY_A);
            $local_ok = is_array($local)
                && (string) ($local['order_status'] ?? '') === 'Shipped'
                && (string) ($local['tracking_number'] ?? '') === $tracking
                && (string) ($local['carrier'] ?? '') === $carrier;
            if ($updated === false || !$local_ok) {
                $error = __('eBay accepted the shipment, but the local order mirror could not be updated.', 'lafactory-lister-for-ebay');
                self::log_action('mark_shipped', false, $error, $ctx, $t0);
                return [
                    'ok' => false,
                    'code' => 'local_update_failed',
                    'http_status' => 207,
                    'error' => $error,
                    'remote_updated' => true,
                ];
            }

            // The WooCommerce order gets the carrier and tracking metas and
            // is completed, since eBay has accepted.
            self::complete_linked_wc_order($ebay_order_id, $tracking, $carrier, $ctx);

            self::log_action('mark_shipped', true, '', $ctx, $t0);
            return ['ok' => true, 'wc_order_id' => (int)($ctx['wc_order_id'] ?? 0)];
        } catch (\Exception $e) {
            $busy = (int)$e->getCode() === 409;
            self::log_action('mark_shipped', false, $e->getMessage(), $ctx, $t0);
            return [
                'ok'          => false,
                'code'        => $busy ? 'mutation_busy' : 'remote_error',
                'http_status' => $busy ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED,
                'error'       => $e->getMessage(),
            ];
        }
    }

    /**
     * Cancel an eBay order.
     *
     * Signs with the order's own account, writes the local row on success
     * only, and logs the action.
     */
    public static function cancel(string $ebay_order_id, string $reason = 'OutOfStock', int $account_id = 0): array
    {
        global $wpdb;
        $t0  = microtime(true);
        $ctx = ['ebay_order_id' => $ebay_order_id, 'reason' => $reason];

        if ($ebay_order_id === '') {
            $err = 'Missing eBay order ID';
            self::log_action('cancel_order', false, $err, $ctx, $t0);
            return ['ok' => false, 'error' => $err];
        }

        // ------------------------------------------------------------------
        // The Trading API does not support CancelOrder, in sandbox as in
        // production. eBay answers:
        //     The API call "CancelOrder" is invalid or not supported in this release.
        //
        // Cancellation lives in the Post-Order API: POST
        // /post-order/v2/cancellation, header "Authorization: IAF <token>"
        // (not Bearer), JSON body { legacyOrderId, cancelReason }. The
        // legacyOrderId IS the Trading API OrderID.
        // Reference: developer.ebay.com/devzone/post-order/post-order_v2_cancellation__post.html
        // ------------------------------------------------------------------
        $enum = self::cancel_reason_enum($reason);
        if ($enum === '') {
            $err = 'Unsupported cancel reason: ' . $reason;
            self::log_action('cancel_order', false, $err, $ctx, $t0);
            return ['ok' => false, 'error' => $err];
        }
        $ctx['cancelReason'] = $enum;

        try {
            $account_id = self::account_for($ebay_order_id, 'CancelOrder ' . $ebay_order_id, $account_id);
            $ctx['account_id'] = $account_id;

            // The resolver returns 0 when the install is single-account: that
            // is the legacy path, not a missing seller. ApiClient falls back on
            // get_default_account, get_fresh_token does not, so the default
            // account is resolved here before asking for a token.
            $token_account = $account_id > 0
                ? $account_id
                : (int)(\LFLISTER_OAuth::get_default_account()['account_id'] ?? 0);
            // get_fresh_token: the Post-Order API refuses a stale token just as
            // surely as the others, and this path has no retry.
            $token = $token_account > 0 ? \LFLISTER_OAuth::get_fresh_token($token_account) : '';
            $ctx['token_account'] = $token_account;
            if (!$token) {
                $err = __('No eBay token for this account.', 'lafactory-lister-for-ebay');
                self::log_action('cancel_order', false, $err, $ctx, $t0);
                return ['ok' => false, 'error' => $err];
            }

            $account = \LFLISTER_OAuth::get_account($token_account);
            if (!$account) {
                $err = __('The eBay account for this order no longer exists.', 'lafactory-lister-for-ebay');
                self::log_action('cancel_order', false, $err, $ctx, $t0);
                return ['ok' => false, 'code' => 'selection_conflict', 'http_status' => 409, 'error' => $err];
            }
            $sandbox = ($account['listing_mode'] ?? 'S') === 'S';
            $ctx['environment'] = $sandbox ? 'sandbox' : 'production';
            if (\LFLISTER_Sync::claim_account_mutation($token_account, $sandbox) === null) {
                $busy = \LFLISTER_Sync::mutation_busy_result();
                self::log_action('cancel_order', false, (string)$busy['error'], $ctx, $t0);
                return $busy;
            }

            $host = $sandbox
                ? 'https://api.sandbox.ebay.com'
                : 'https://api.ebay.com';
            $resp = wp_remote_post($host . '/post-order/v2/cancellation', [
                'timeout' => 30,
                'headers' => [
                    // "IAF", not "Bearer": the Post-Order API does not use the
                    // same scheme as the /sell/ APIs.
                    'Authorization'           => 'IAF ' . $token,
                    'Content-Type'            => 'application/json',
                    'Accept'                  => 'application/json',
                    'X-EBAY-C-MARKETPLACE-ID' => self::marketplace_id(),
                ],
                'body' => wp_json_encode([
                    'legacyOrderId' => $ebay_order_id,
                    'cancelReason'  => $enum,
                ]),
            ]);

            if (is_wp_error($resp)) {
                $err = $resp->get_error_message();
                self::log_action('cancel_order', false, $err, $ctx, $t0);
                return ['ok' => false, 'error' => $err];
            }

            $code = (int)wp_remote_retrieve_response_code($resp);
            $body = json_decode((string)wp_remote_retrieve_body($resp), true);
            // Success is read on cancelId: eBay's own documentation contradicts
            // itself between 200 and 201 for this operation.
            $ok = in_array($code, [200, 201], true) && !empty($body['cancelId']);
            if (!$ok) {
                // The Post-Order API files its errors under `error` (singular,
                // holding an array), not under `errors` like the /sell/ APIs:
                // {"error":[{"errorId":10004,"message":"Validation Error -
                // ..."}]}. Reading `error` first keeps eBay's exact reason.
                $err = $body['error'][0]['message']
                    ?? $body['errors'][0]['message']
                    ?? $body['orderEligibilityResult']['failureReason']
                    ?? ('HTTP ' . $code);
                self::log_action('cancel_order', false, (string)$err, $ctx, $t0);
                return ['ok' => false, 'error' => (string)$err];
            }

            // An order not imported yet has no local copy to mirror.
            if (self::row($ebay_order_id) === []) {
                $ctx['local_row'] = false;
                self::log_action('cancel_order', true, '', $ctx, $t0);
                return ['ok' => true, 'local_row' => false, 'cancel_id' => $body['cancelId']];
            }
            $updated = $wpdb->update(
                LFLISTER_DB::table('orders'),
                ['order_status' => 'Cancelled'],
                ['ebay_order_id' => $ebay_order_id]
            );
            $local_status = $wpdb->get_var($wpdb->prepare(
                "SELECT order_status FROM {$wpdb->prefix}lflister_orders WHERE ebay_order_id = %s",
                $ebay_order_id
            ));
            if ($updated === false || (string) $local_status !== 'Cancelled') {
                $error = __('eBay accepted the cancellation, but the local order mirror could not be updated.', 'lafactory-lister-for-ebay');
                self::log_action('cancel_order', false, $error, $ctx, $t0);
                return [
                    'ok' => false,
                    'code' => 'local_update_failed',
                    'http_status' => 207,
                    'error' => $error,
                    'remote_updated' => true,
                ];
            }
            self::log_action('cancel_order', true, '', $ctx, $t0);
            return ['ok' => true, 'cancel_id' => $body['cancelId']];
        } catch (\Exception $e) {
            self::log_action('cancel_order', false, $e->getMessage(), $ctx, $t0);
            $busy = $e instanceof LFLISTER_Mutation_Busy_Exception || (int)$e->getCode() === 409;
            return [
                'ok' => false,
                'code' => $busy ? 'mutation_busy' : 'remote_error',
                'http_status' => $busy ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Cancellation reason in the Post-Order API vocabulary.
     *
     * The Post-Order API has its own enumeration: ORDER_MISTAKE,
     * PRICE_TOO_HIGH, BUYER_CANCEL_OR_ADDRESS_ISSUE and OTHER are not part of
     * it. Only one of its four reasons, OUT_OF_STOCK_OR_CANNOT_FULFILL, leaves
     * a defect on the seller's record: this is not a naming detail, and the
     * plugin never guesses on the merchant's behalf. An unknown reason is
     * REFUSED.
     *
     * The Trading API labels are accepted as input so that a caller using
     * them keeps working.
     */
    public static function cancel_reason_enum(string $reason): string
    {
        $reason = trim($reason);
        $valid = [
            'OUT_OF_STOCK_OR_CANNOT_FULFILL',
            'BUYER_ASKED_CANCEL',
            'ADDRESS_ISSUES',
            'ORDER_UNPAID',
        ];
        if (in_array($reason, $valid, true)) {
            return $reason;
        }
        $legacy = [
            'OutOfStock'       => 'OUT_OF_STOCK_OR_CANNOT_FULFILL',
            'BuyerCancelOrder' => 'BUYER_ASKED_CANCEL',
            'AddressIssue'     => 'ADDRESS_ISSUES',
            // ORDER_MISTAKE is not in the enumeration: a seller
            // cancelling because of their customer's buying mistake cancels "at
            // the buyer's request". The only honest equivalent, and defect free.
            'OrderMistake'     => 'BUYER_ASKED_CANCEL',
            'BuyerNoShow'      => 'ORDER_UNPAID',
        ];
        return $legacy[$reason] ?? '';
    }

    /**
     * Current marketplace, for the REST headers.
     */
    private static function marketplace_id(): string
    {
        $site_id = (int)get_option('lflister_site_id', 0);
        if (class_exists('LFLISTER_Categories') && method_exists('LFLISTER_Categories', 'get_marketplace_id')) {
            return (string)LFLISTER_Categories::get_marketplace_id($site_id);
        }
        return 'EBAY_US';
    }

    /**
     * Refund an eBay order, fully or partially.
     *
     * Uses the order's own account and the ORDER currency, and logs the
     * action.
     *
     * Refunds live in the Fulfillment API: POST
     * /sell/fulfillment/v1/order/{orderId}/issue_refund with the account
     * Bearer token and a JSON body { reasonForRefund,
     * orderLevelRefundAmount: { value, currency } }. The Trading call
     * `IssueRefund` is a Half.com-only call and is refused for eBay orders.
     *
     * The currency is READ from the local order cache row, never computed:
     * a partial refund of 12.00 on an SGD order must ask for 12.00 SGD. An
     * amount of 0 means the full order total (same contract as the screen).
     */
    public static function refund(string $ebay_order_id, float $amount = 0.0, string $reason = 'CustomersRemorse', int $account_id = 0): array
    {
        global $wpdb;
        $t0  = microtime(true);
        $ctx = ['ebay_order_id' => $ebay_order_id, 'amount' => $amount, 'reason' => $reason];

        if ($ebay_order_id === '') {
            $err = 'Missing eBay order ID';
            self::log_action('refund_order', false, $err, $ctx, $t0);
            return ['ok' => false, 'error' => $err];
        }

        $enum = self::refund_reason_enum($reason);
        if ($enum === '') {
            $err = 'Unsupported refund reason: ' . $reason;
            self::log_action('refund_order', false, $err, $ctx, $t0);
            return ['ok' => false, 'error' => $err];
        }
        $ctx['reasonForRefund'] = $enum;

        // The cache row carries the currency and the total that eBay charged.
        // Without it there is nothing to read the currency from, and a refund
        // never guesses a currency.
        $local = self::row($ebay_order_id);
        if (!$local) {
            $err = __('This order is not in the local eBay order cache. Import orders first.', 'lafactory-lister-for-ebay');
            self::log_action('refund_order', false, $err, $ctx, $t0);
            return ['ok' => false, 'error' => $err];
        }
        $currency = strtoupper(trim((string)($local['currency'] ?? '')));
        if ($currency === '') {
            $err = __('The local order cache carries no currency for this order.', 'lafactory-lister-for-ebay');
            self::log_action('refund_order', false, $err, $ctx, $t0);
            return ['ok' => false, 'error' => $err];
        }
        $total = (float)($local['total_price'] ?? 0);
        // The browser checks it too; the server never relies on that.
        if ($amount > 0 && $total > 0 && $amount > $total + 0.001) {
            $err = __('The refund is larger than the order total.', 'lafactory-lister-for-ebay');
            self::log_action('refund_order', false, $err, $ctx, $t0);
            return ['ok' => false, 'error' => $err];
        }
        $value = $amount > 0 ? $amount : $total;
        if ($value <= 0) {
            $err = __('Nothing to refund: the order total is unknown and no amount was given.', 'lafactory-lister-for-ebay');
            self::log_action('refund_order', false, $err, $ctx, $t0);
            return ['ok' => false, 'error' => $err];
        }
        $ctx['currency'] = $currency;
        $ctx['value']    = number_format($value, 2, '.', '');

        try {
            $account_id = self::account_for($ebay_order_id, 'issueRefund ' . $ebay_order_id, $account_id);
            $ctx['account_id'] = $account_id;

            // Same account and token resolution as cancel() : 0 is the legacy
            // single-account path, not a missing seller.
            $token_account = $account_id > 0
                ? $account_id
                : (int)(\LFLISTER_OAuth::get_default_account()['account_id'] ?? 0);
            $token = $token_account > 0 ? \LFLISTER_OAuth::get_fresh_token($token_account) : '';
            $ctx['token_account'] = $token_account;
            if (!$token) {
                $err = __('No eBay token for this account.', 'lafactory-lister-for-ebay');
                self::log_action('refund_order', false, $err, $ctx, $t0);
                return ['ok' => false, 'error' => $err];
            }

            $account = \LFLISTER_OAuth::get_account($token_account);
            if (!$account) {
                $err = __('The eBay account for this order no longer exists.', 'lafactory-lister-for-ebay');
                self::log_action('refund_order', false, $err, $ctx, $t0);
                return ['ok' => false, 'code' => 'selection_conflict', 'http_status' => 409, 'error' => $err];
            }
            $sandbox = ($account['listing_mode'] ?? 'S') === 'S';
            $ctx['environment'] = $sandbox ? 'sandbox' : 'production';
            if (\LFLISTER_Sync::claim_account_mutation($token_account, $sandbox) === null) {
                $busy = \LFLISTER_Sync::mutation_busy_result();
                self::log_action('refund_order', false, (string)$busy['error'], $ctx, $t0);
                return $busy;
            }

            $host = $sandbox
                ? 'https://api.sandbox.ebay.com'
                : 'https://api.ebay.com';
            $resp = wp_remote_post($host . '/sell/fulfillment/v1/order/' . rawurlencode($ebay_order_id) . '/issue_refund', [
                'timeout' => 30,
                'headers' => [
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                ],
                'body' => wp_json_encode([
                    'reasonForRefund'       => $enum,
                    'orderLevelRefundAmount' => [
                        'value'    => number_format($value, 2, '.', ''),
                        'currency' => $currency,
                    ],
                ]),
            ]);

            if (is_wp_error($resp)) {
                $err = $resp->get_error_message();
                self::log_action('refund_order', false, $err, $ctx, $t0);
                return ['ok' => false, 'error' => $err];
            }

            $code = (int)wp_remote_retrieve_response_code($resp);
            $raw  = (string)wp_remote_retrieve_body($resp);
            $body = json_decode($raw, true);
            $body = is_array($body) ? $body : [];
            // Success is a refundId (or a refundStatus) on a 2xx : an empty
            // 200 proves nothing.
            $ok = in_array($code, [200, 201], true)
                && (!empty($body['refundId']) || !empty($body['refundStatus']));
            if (!$ok) {
                // Surface what eBay said (errorId, message, longMessage), not
                // a bare HTTP code.
                $err = \LFLISTER_DB::api_errors_to_text($raw, $code);
                if ($err === '') {
                    $err = 'HTTP ' . $code;
                }
                self::log_action('refund_order', false, $err, $ctx, $t0);
                return ['ok' => false, 'error' => $err];
            }
            $ctx['refund_id']     = (string)($body['refundId'] ?? '');
            $ctx['refund_status'] = (string)($body['refundStatus'] ?? '');

            // Local cache: a full refund changes the order status, a partial
            // one does not. eBay accepted, so the mirror follows.
            // A full refund is one asked for in full, or one that covers a
            // known total: with an unknown total (0), `$value >= $total` would
            // hold for every partial refund.
            $full = $amount <= 0 || ($total > 0 && $value >= $total);
            $ctx['full_refund'] = $full ? 'yes' : 'no';
            if ($full) {
                $updated = $wpdb->update(
                    LFLISTER_DB::table('orders'),
                    ['order_status' => 'Refunded'],
                    ['ebay_order_id' => $ebay_order_id]
                );
                if ($updated === false) {
                    $error = __('eBay accepted the refund, but the local order mirror could not be updated.', 'lafactory-lister-for-ebay');
                    self::log_action('refund_order', false, $error, $ctx, $t0);
                    return [
                        'ok' => false,
                        'code' => 'local_update_failed',
                        'http_status' => 207,
                        'error' => $error,
                        'remote_updated' => true,
                    ];
                }
            }

            self::log_action('refund_order', true, '', $ctx, $t0);
            return [
                'ok'            => true,
                'refund_id'     => $ctx['refund_id'],
                'refund_status' => $ctx['refund_status'],
            ];
        } catch (\Exception $e) {
            self::log_action('refund_order', false, $e->getMessage(), $ctx, $t0);
            $busy = $e instanceof LFLISTER_Mutation_Busy_Exception || (int)$e->getCode() === 409;
            return [
                'ok' => false,
                'code' => $busy ? 'mutation_busy' : 'remote_error',
                'http_status' => $busy ? 409 : LFLISTER_HTTP_UPSTREAM_FAILED,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Refund reason in the Fulfillment API vocabulary.
     *
     * The Trading reason codes the screen sends are mapped; the Fulfillment
     * values are accepted as is; anything else is REFUSED rather than
     * guessed, as cancel_reason_enum() does.
     */
    public static function refund_reason_enum(string $reason): string
    {
        $reason = trim($reason);
        $valid = [
            'BUYER_CANCEL',
            'ITEM_NOT_RECEIVED',
            'ITEM_NOT_AS_DESCRIBED',
            'OTHER_ADJUSTMENT',
        ];
        if (in_array($reason, $valid, true)) {
            return $reason;
        }
        $legacy = [
            'CustomersRemorse'      => 'BUYER_CANCEL',
            'BuyerCancel'           => 'BUYER_CANCEL',
            'ItemNotReceived'       => 'ITEM_NOT_RECEIVED',
            'ItemNotAsDescribed'    => 'ITEM_NOT_AS_DESCRIBED',
            'ProductNotAsDescribed' => 'ITEM_NOT_AS_DESCRIBED',
            'Other'                 => 'OTHER_ADJUSTMENT',
        ];
        return $legacy[$reason] ?? '';
    }

    /**
     * Get list of shipping carriers from cached shipping services.
     */
    public static function get_carriers(int $site_id = 0): array
    {
        global $wpdb;
        $site_id = $site_id ?: (int)get_option('lflister_site_id', 0);
        $carriers = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT carrier FROM {$wpdb->prefix}lflister_shipping_services WHERE site_id = %d AND carrier != '' ORDER BY carrier",
            $site_id
        ));
        return $carriers ?: [];
    }

    /**
     * Get eBay orders list.
     */
    public static function get_list(int $days = 30, int $page = 1, int $per_page = 50, int $account_id = 0): array
    {
        try {
            if ($account_id <= 0 || \LFLISTER_OAuth::get_account($account_id) === null) {
                return [
                    'orders' => [],
                    'total' => 0,
                    'pages' => 0,
                    'page' => 1,
                    'account_id' => $account_id,
                    'code' => 'missing_account',
                    'error' => __('Select an eBay account.', 'lafactory-lister-for-ebay'),
                ];
            }
            $client = \LFLister\Api\ApiClient::fromSettings(null, null, $account_id);
            $resp = $client->request('GetOrders', [
                'CreateTimeFrom' => gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400),
                'CreateTimeTo' => gmdate('Y-m-d\TH:i:s\Z'),
                'OrderRole' => 'Seller',
                'OrderStatus' => 'All',
                'Pagination' => [
                    'EntriesPerPage' => $per_page,
                    'PageNumber' => $page,
                ],
            ]);

            $orders = [];
            $raw = $resp['OrderArray']['Order'] ?? [];
            if (!empty($raw)) {
                if (isset($raw['OrderID'])) $raw = [$raw]; // single order
                foreach ($raw as $o) {
                    // The Orders screen displays the tracking number with a
                    // "copy" button. eBay returns the tracking on the order.
                    // A parcel can carry several trackings: the first one is
                    // taken, which is what the row displays.
                    $ship = $o['ShippingDetails']['ShipmentTrackingDetails'] ?? [];
                    if (isset($ship['ShipmentTrackingNumber'])) {
                        $ship = [$ship];
                    }
                    $first = is_array($ship) && $ship ? reset($ship) : [];
                    // Same shape rule for the line items: a single
                    // Transaction comes back as the transaction itself, and
                    // counting its keys would report a dozen items.
                    $lines = $o['TransactionArray']['Transaction'] ?? [];
                    if (is_array($lines) && $lines && !isset($lines[0])) {
                        $lines = [$lines];
                    }

                    $orders[] = [
                        'order_id' => $o['OrderID'] ?? '',
                        'buyer' => $o['BuyerUserID'] ?? '',
                        'total' => (float)($o['Total'] ?? 0),
                        // The parser exposes leaf attributes beside the
                        // value; `Total` itself is the amount, so the
                        // (float) above reads it directly.
                        'currency' => $o['Total@attributes']['currencyID'] ?? 'USD',
                        'status' => $o['OrderStatus'] ?? '',
                        'created' => $o['CreatedTime'] ?? '',
                        'shipped' => ($o['ShippedTime'] ?? '') !== '',
                        'tracking_number' => (string)($first['ShipmentTrackingNumber'] ?? ''),
                        'carrier' => (string)($first['ShippingCarrierUsed'] ?? ''),
                        'items_count' => is_array($lines) ? count($lines) : 0,
                    ];
                }
            }

            return [
                'orders' => $orders,
                'total' => (int)($resp['PaginationResult']['TotalNumberOfEntries'] ?? 0),
                'pages' => (int)($resp['PaginationResult']['TotalNumberOfPages'] ?? 1),
                'page' => $page,
                'account_id' => $account_id,
            ];
        } catch (\Exception $e) {
            return [
                'orders' => [],
                'total' => 0,
                'pages' => 0,
                'page' => 1,
                'account_id' => $account_id,
                'code' => 'ebay_request_failed',
                'error' => $e->getMessage(),
            ];
        }
    }
}
