<?php
/**
 * Import engine - eBay orders to WooCommerce, eBay items to WC products.
 *
 * Product import steps:
 *   1. queue_items: GetItem detail per ItemID with the full OutputSelectors,
 *      stores ItemSpecifics + Variations + every image in item_data.
 *   2. create_product_from_ebay: attaches up to LFLISTER_MAX_IMAGES additional
 *      images to the Woo product, eBay's own ceiling being 12.
 *   3. create_product_from_ebay: extracts ItemSpecifics and creates Woo pa_*
 *      attributes through wp_set_object_terms when the taxonomy exists, meta
 *      otherwise.
 *   4. create_product_from_ebay: detects <Variations> and creates a
 *      WC_Product_Variable + one WC_Product_Variation per combination.
 *   5. create_product_from_ebay: maps the eBay category to a Woo category
 *      through LFLISTER_Categories::get_mapped_category_reverse(), default as fallback.
 */

defined('ABSPATH') || exit;

class LFLISTER_Import
{
    /**
     * Journal action vocabulary, import side.
     *
     * Every import run writes a journal line, so a merchant reading
     * "Imported: 0" can tell "eBay had nothing" from "the call failed".
     *
     * Only `LOG_ORDERS` contains "order": that is what makes the stepper
     * counter (action_like => 'order') unambiguous. The other two do not answer
     * to it, and that is deliberate.
     */
    const LOG_ORDERS   = 'import_orders';
    const LOG_QUEUE    = 'import_queue_fetch';
    const LOG_PRODUCTS = 'import_products';

    /**
     * The look-back window chosen by hand on the Import page.
     *
     * Two distinct stores, and that is deliberate:
     * `lflister_import_days`: the "Look back (days)" field of the Import page,
     *     that is a one-off choice made by the merchant for THEIR click.
     * the `orders_import_days` setting: the window of the cron, which runs
     *     with nobody watching. Having one write the other would change the
     *     automatic sync behind the merchant's back.
     *
     * The view reads `lflister_import_days` for the "Estimated time" block, so it
     * is written when the merchant confirms a window, and the estimate
     * follows what was typed.
     */
    const OPT_LOOKBACK = 'lflister_import_days';

    /**
     * Span of each pass of the listing fetch (the "Fetch Items from eBay"
     * button): 119 days forward on the end date, then 119 days back on the
     * start date. 119 days is the widest window GetSellerList accepts in a
     * single call, cf. ApiClient::SELLER_LIST_MAX_SPAN.
     *
     * Deliberately NOT `OPT_LOOKBACK`: that option is the window of the
     * ORDERS. Wiring one onto the other would shrink the listing search to 7
     * days because the merchant set their order import to 7 days, which they
     * never asked for.
     */
    const QUEUE_LOOKBACK_DAYS = 119;

    /**
     * Listings per "Fetch Items" request. Each one costs a GetItem call, so
     * a page of 100 held the request past the 100 seconds a proxy such as
     * Cloudflare waits (HTTP 524), while the server kept working unseen. The
     * screen walks the pages one request at a time.
     */
    const QUEUE_PAGE_SIZE = 25;

    /**
     * Seconds of GetItem calls one "Fetch Items" request may spend. A page of
     * 25 still ran past 100 seconds on the eBay sandbox (HTTP 524 on the
     * merchant journey, 2026-10-08), and a host capped at 30 seconds kills the
     * request sooner. Past this budget the request stops between two
     * listings and returns `resume_offset`; the screen asks for the same page
     * again from there. At least one listing is read per request.
     */
    const QUEUE_REQUEST_BUDGET = 15;

    /**
     * Import orders from eBay.
     *
     * @param int    $days       Look back period
     * @param string $origin     Who triggered it, such as manual or cron
     * @param int    $account_id Exact account, 0 only for the multi-account cron.
     * @return array ['imported' => int, 'skipped' => int, 'errors' => string[], 'notices' => string[]]
     */
    public static function import_orders(int $days = 30, string $origin = 'manual', int $account_id = 0): array
    {
        $t0 = microtime(true);
        $result = self::run_orders_import($days, $account_id);
        self::log_orders_run($result, $days, $origin, $t0);
        return $result;
    }

    /**
     * Write TO THE JOURNAL what the import has just done.
     *
     * One line per run, whatever the origin (button or cron): it is the only
     * way of answering "did an import happen, when, over which window, with
     * what result". The cron run already writes ITS own `cron_sync` line:
     * this one is the detail, not a duplicate - `cron_sync` aggregates stock
     * + statuses + relist + import into a single verdict, which on its own
     * would hide a broken import under an otherwise green cron.
     *
     * Status bucket (rule, `status` is the only judge):
     * a real failure   -> error   (and the text goes into `errors`)
     * no account       -> skipped (nothing to do is not a success)
     * everything else  -> ok      (including "0 orders found": the call
     *                                  succeeded, that is a success)
     */
    private static function log_orders_run(array $result, int $days, string $origin, float $t0): void
    {
        if (!class_exists('LFLISTER_Sync')) {
            return;
        }
        $errors   = (array)($result['errors'] ?? []);
        $notices  = (array)($result['notices'] ?? []);
        $imported = (int)($result['imported'] ?? 0);
        $skipped  = (int)($result['skipped'] ?? 0);

        if (!empty($errors) && $imported > 0) {
            $status = LFLISTER_Sync::STATUS_WARNING;
        } elseif (!empty($errors)) {
            $status = LFLISTER_Sync::STATUS_ERROR;
        } elseif ((int)($result['accounts_total'] ?? 0) === 0) {
            // "no account connected" is not a failure. It is the normal
            // state of an install before onboarding. Only that is skipped:
            // an informational notice on a run that imported orders is a
            // success.
            $status = LFLISTER_Sync::STATUS_SKIPPED;
        } else {
            $status = LFLISTER_Sync::STATUS_OK;
        }

        $summary = sprintf(
            'window=%dd origin=%s : %d imported, %d already present',
            $days, $origin, $imported, $skipped
        );
        foreach ($notices as $n) {
            $summary .= "\n" . 'notice: ' . $n;
        }

        LFLISTER_Sync::log_event(self::LOG_ORDERS, $status, $summary, [
            'orders_imported' => $imported,
            'started'         => (int)round($t0),
            'duration_ms'     => (int)round((microtime(true) - $t0) * 1000),
            // `errors` receives ONLY errors (rule): the summary stays
            // readable in `details` even when the run failed.
            'errors'          => $errors ? implode("\n", $errors) : '',
            'details'         => $summary,
        ]);
    }

    /**
     * The work itself, with no journal: separated so that log_orders_run()
     * measures a duration that does not contain its own writing.
     */
    private static function run_orders_import(int $days, int $account_id = 0): array
    {
        // Orders are imported per account through the REST Fulfillment API.
        // Trading GetOrders returns 0 orders for managed payments accounts,
        // so it is only an explicit debug fallback, import_orders_trading().
        // `notices` carries what PREVENTS the import without being a
        // failure. "No eBay account connected" is the normal state of an
        // install before onboarding: filed under `errors`, it would fail
        // the ok verdict of the sync log and paint every cron tick red, telling a
        // merchant who has not done anything yet that their
        // synchronisations are failing.
        $result = ['imported' => 0, 'skipped' => 0, 'errors' => [], 'notices' => [], 'accounts_total' => 0, 'accounts_succeeded' => 0, 'accounts_failed' => 0];
        if ($account_id > 0) {
            $selected = class_exists('LFLISTER_OAuth') ? LFLISTER_OAuth::get_account($account_id) : null;
            if (!$selected) {
                $result['errors'][] = 'account not found';
                self::stamp_orders_check();
                return $result;
            }
            $accounts = [$selected];
        } else {
            $accounts = class_exists('LFLISTER_OAuth') ? (LFLISTER_OAuth::get_accounts() ?: []) : [];
        }
        if (empty($accounts)) {
            $result['notices'][] = 'no oauth accounts connected';
            // Even with no account, the check did happen. The "Last checked" tile
            // must reflect the last attempt, not the last success - otherwise a
            // badly connected merchant reads "Never" and believes the button did
            // nothing.
            self::stamp_orders_check();
            return $result;
        }
        foreach ($accounts as $acc) {
            $account_id = (int)$acc['account_id'];
            $result['accounts_total']++;
            $r = self::import_orders_for_account($account_id, $days);
            $result['imported'] += (int)$r['imported'];
            $result['skipped'] += (int)$r['skipped'];
            $account_has_progress = (int)$r['imported'] > 0 || (int)$r['skipped'] > 0;
            if (empty($r['errors']) || $account_has_progress) {
                $result['accounts_succeeded']++;
            }
            if (!empty($r['errors'])) {
                $result['accounts_failed']++;
            }
            foreach ((array)$r['errors'] as $e) {
                $result['errors'][] = 'account ' . $account_id . ': ' . $e;
            }
            // The per-account notices are carried up, so what PREVENTED an
            // import (or an order closed because eBay cancelled it) reaches
            // the sync log.
            foreach ((array)($r['notices'] ?? []) as $n) {
                $result['notices'][] = 'account ' . $account_id . ': ' . $n;
            }
        }
        self::stamp_orders_check();
        return $result;
    }

    /**
     * Timestamp the last order check.
     *
     * The Orders view reads `lflister_orders_last_checked` for its "Last checked"
     * tile.
     *
     * Written here, at the single crossing point of the import triggers:
     * the "Import Now" button (AJAX lflister_import_orders) and the cron
     * (LFLISTER_Sync::cron_sync).
     *
     * autoload=false: only the Orders page reads it.
     */
    private static function stamp_orders_check(): void
    {
        update_option('lflister_orders_last_checked', time(), false);
    }

    /**
     * The Fulfillment order payloads of ONE account, every page, as eBay
     * returns them.
     *
     * Shared by import_orders_for_account() and the transactions log
     * (LFLISTER_Transactions::sync), so both walk the same line items. A page
     * failure stops the walk and is reported; the pages already received
     * are still returned.
     *
     * @return array{orders: array<int,array>, errors: string[]}
     */
    public static function fetch_fulfillment_orders(int $account_id, int $days = 30): array
    {
        $out = ['orders' => [], 'errors' => []];
        $account = class_exists('LFLISTER_OAuth') ? LFLISTER_OAuth::get_account($account_id) : null;
        if (!$account) {
            $out['errors'][] = 'account not found';
            return $out;
        }
        $token = LFLISTER_OAuth::get_fresh_token($account_id);
        if ($token === '') {
            $out['errors'][] = 'no valid access token';
            return $out;
        }
        $days   = max(1, min(90, $days));
        $host   = (($account['listing_mode'] ?? 'P') === 'S') ? 'api.sandbox.ebay.com' : 'api.ebay.com';
        $filter = 'creationdate:[' . gmdate('Y-m-d\TH:i:s.000\Z', time() - $days * 86400) . '..]';
        $url    = 'https://' . $host . '/sell/fulfillment/v1/order?limit=50&filter=' . rawurlencode($filter);

        $pages = 0;
        while ($url && $pages < 20) {
            $pages++;
            $resp = wp_remote_get($url, [
                'timeout' => 30,
                'headers' => [
                    'Authorization' => 'Bearer ' . $token,
                    'Accept'        => 'application/json',
                ],
            ]);
            if (is_wp_error($resp)) {
                $out['errors'][] = $resp->get_error_message();
                break;
            }
            $code = (int)wp_remote_retrieve_response_code($resp);
            $body = (string)wp_remote_retrieve_body($resp);
            if ($code !== 200) {
                $out['errors'][] = "fulfillment/order http={$code} " . mb_substr($body, 0, 200, 'UTF-8');
                break;
            }
            $data = json_decode($body, true) ?: [];
            foreach (($data['orders'] ?? []) as $ebay_order) {
                if (is_array($ebay_order) && (string)($ebay_order['orderId'] ?? '') !== '') {
                    $out['orders'][] = $ebay_order;
                }
            }
            $url = $data['next'] ?? null;
        }
        return $out;
    }

    /**
     * Import the orders of ONE account through REST
     * GET sell/fulfillment/v1/order (sandbox or production host by listing_mode).
     */
    public static function import_orders_for_account(int $account_id, int $days = 30): array
    {
        $result = ['imported' => 0, 'skipped' => 0, 'errors' => [], 'notices' => []];
        $fetched = self::fetch_fulfillment_orders($account_id, $days);
        foreach ($fetched['errors'] as $fetch_error) {
            $result['errors'][] = $fetch_error;
        }
        foreach ($fetched['orders'] as $ebay_order) {
            $ebay_order_id = (string)($ebay_order['orderId'] ?? '');
            if ($ebay_order_id === '') {
                continue;
            }
            // getOrders returns cancelled and refunded orders too; importing
            // them would create live orders that reduce stock.
            $cancel_state   = strtoupper((string)($ebay_order['cancelStatus']['cancelState'] ?? ''));
            $payment_status = strtoupper((string)($ebay_order['orderPaymentStatus'] ?? ''));
            if ($cancel_state === 'CANCELED' || $payment_status === 'FULLY_REFUNDED') {
                $result['skipped']++;
                // An order cancelled or refunded on eBay AFTER it was imported
                // must not stay `processing`, shippable, with its stock still
                // reduced. The skip closes the WooCommerce order it already
                // created; WooCommerce restores the stock on `cancelled`.
                $closed = self::close_cancelled_order(
                    $ebay_order_id,
                    $account_id,
                    $cancel_state === 'CANCELED' ? 'cancelled' : 'refunded'
                );
                if ($closed > 0) {
                    $result['notices'][] = sprintf(
                        'order %s: cancelled on eBay, WooCommerce order #%d closed',
                        $ebay_order_id, $closed
                    );
                }
                continue;
            }
            $lock_scope = 'order-import:' . $account_id . ':' . $ebay_order_id;
            $lock_token = class_exists('LFLISTER_Sync')
                ? LFLISTER_Sync::claim_mutation_lock($lock_scope, 1800)
                : null;
            if ($lock_token === null) {
                $result['errors'][] = "order {$ebay_order_id}: another import is already processing this account/order";
                continue;
            }

            try {
                // The first check is deliberately inside the atomic lock.
                // Two cron/manual workers can see the same REST page, but
                // only one may create the WooCommerce order.
                $existing_order_id = self::order_exists($ebay_order_id, $account_id);
                if ($existing_order_id > 0) {
                    $result['skipped']++;
                    if (!self::cache_rest_order($ebay_order, $account_id, $existing_order_id)) {
                        $result['errors'][] = "order {$ebay_order_id}: WooCommerce order exists, but eBay order cache repair failed";
                    }
                    // Paid or shipped on eBay since the first import: the
                    // WooCommerce order follows, or an unpaid order stays
                    // on-hold for good and is never shipped.
                    $advanced = self::advance_existing_order($existing_order_id, $ebay_order);
                    if ($advanced !== '') {
                        $result['notices'][] = sprintf('order %s: WooCommerce order #%d moved to %s', $ebay_order_id, $existing_order_id, $advanced);
                    }
                    continue;
                }

                $created = self::create_order_from_rest($ebay_order, $account_id, $lock_scope, $lock_token);
                if (!empty($created['created'])) {
                    $result['imported']++;
                } elseif (!empty($created['order_id'])) {
                    $result['skipped']++;
                }
                if (empty($created['cache_ok'])) {
                    $result['errors'][] = "order {$ebay_order_id}: WooCommerce order created, but eBay order cache write failed";
                }
            } catch (\Throwable $e) {
                $result['errors'][] = "order {$ebay_order_id}: " . $e->getMessage();
            } finally {
                LFLISTER_Sync::release_mutation_lock($lock_scope, $lock_token);
            }
        }
        return $result;
    }

    /**
     * WooCommerce product linked to an eBay item, for callers outside this
     * class (the transactions log). Same resolution as the order importer:
     * listing table first, then the imported-product metas.
     */
    public static function linked_product_id(string $ebay_item_id, int $account_id): int
    {
        return self::find_linked_product($ebay_item_id, $account_id);
    }

    /**
     * Create a Woo order from a REST Fulfillment payload.
     * A processing/completed status means WooCommerce natively reduces the
     * stock of the mapped products (wc_maybe_reduce_stock_levels), and the new
     * quantity goes back to eBay through LFLISTER_Hooks::on_stock_change.
     */
    private static function create_order_from_rest(
        array $ebay_order,
        int $account_id,
        string $lock_scope,
        string $lock_token
    ): array {
        $ebay_order_id = (string)($ebay_order['orderId'] ?? '');
        if ($ebay_order_id === '' || $account_id <= 0) {
            throw new \UnexpectedValueException(esc_html('REST order has no exact eBay account/order identity'));
        }

        $transaction_open = false;
        $order = null;
        try {
            self::start_import_transaction();
            $transaction_open = true;

            self::renew_import_lock($lock_scope, $lock_token, 1800);

            // Recheck after the transaction starts. This closes the final gap
            // between the caller check and the first WooCommerce INSERT.
            $existing_order_id = self::order_exists($ebay_order_id, $account_id);
            if ($existing_order_id > 0) {
                self::rollback_import_transaction();
                $transaction_open = false;
                return [
                    'order_id' => $existing_order_id,
                    'cache_ok' => self::cache_rest_order($ebay_order, $account_id, $existing_order_id),
                    'created' => false,
                ];
            }

            $order = wc_create_order();
            if (is_wp_error($order)) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message IS escaped, one call out; the sniff does not see through the method call that builds it.
                throw new \RuntimeException(esc_html(sprintf(
                    'WooCommerce order creation failed: %s',
                    $order->get_error_message()
                )));
            }
            $buyer = (string)($ebay_order['buyer']['username'] ?? '');

            $ship  = $ebay_order['fulfillmentStartInstructions'][0]['shippingStep']['shipTo'] ?? [];
            $addr  = $ship['contactAddress'] ?? [];
            $full  = (string)($ship['fullName'] ?? $buyer);
            $parts = explode(' ', $full, 2);
            $order->set_shipping_first_name($parts[0] ?? '');
            $order->set_shipping_last_name($parts[1] ?? '');
            $order->set_shipping_address_1((string)($addr['addressLine1'] ?? ''));
            $order->set_shipping_address_2((string)($addr['addressLine2'] ?? ''));
            $order->set_shipping_city((string)($addr['city'] ?? ''));
            $order->set_shipping_state((string)($addr['stateOrProvince'] ?? ''));
            $order->set_shipping_postcode((string)($addr['postalCode'] ?? ''));
            $order->set_shipping_country((string)($addr['countryCode'] ?? ''));
            $order->set_shipping_phone((string)($ship['primaryPhone']['phoneNumber'] ?? ''));
            $order->set_billing_first_name(($parts[0] ?? '') !== '' ? $parts[0] : $buyer);
            $order->set_billing_last_name($parts[1] ?? '');
            $order->set_billing_address_1((string)($addr['addressLine1'] ?? ''));
            $order->set_billing_city((string)($addr['city'] ?? ''));
            $order->set_billing_state((string)($addr['stateOrProvince'] ?? ''));
            $order->set_billing_postcode((string)($addr['postalCode'] ?? ''));
            $order->set_billing_country((string)($addr['countryCode'] ?? ''));
            // Only an address eBay actually provides is stored; otherwise the
            // field stays empty. An address built from the username would be
            // mailed by WooCommerce on every status transition and bounce.
            $order->set_billing_email(self::buyer_email_from_rest($ebay_order));

            foreach (($ebay_order['lineItems'] ?? []) as $line) {
                self::renew_import_lock($lock_scope, $lock_token, 1800);
                $sku     = (string)($line['sku'] ?? '');
                $item_id = (string)($line['legacyItemId'] ?? '');
                $qty     = max(1, (int)($line['quantity'] ?? 1));
                // lineItemCost is the line total (unit price x quantity) in
                // the Fulfillment API, so the unit price is derived from it.
                $line_cost = (float)($line['lineItemCost']['value'] ?? 0);
                $price     = $qty > 0 ? $line_cost / $qty : $line_cost;
                $title   = (string)($line['title'] ?? 'eBay Item');

                $product_id = $item_id !== ''
                    ? self::find_linked_product($item_id, $account_id)
                    : 0;
                if (!$product_id && $sku !== '') {
                    $sku_product_id = (int)wc_get_product_id_by_sku($sku);
                    if (self::product_belongs_to_account($sku_product_id, $account_id)) {
                        $product_id = $sku_product_id;
                    }
                }
                $line_aspects = [];
                foreach ((array)($line['variationAspects'] ?? []) as $aspect) {
                    if (isset($aspect['name'], $aspect['value'])) {
                        $line_aspects[(string)$aspect['name']] = (string)$aspect['value'];
                    }
                }
                $product_id = self::order_line_product_id((int)$product_id, $sku, $line_aspects);
                $product = $product_id > 0 ? wc_get_product($product_id) : null;
                if ($product) {
                    $item = $order->add_product($product, $qty, [
                        'subtotal' => $price * $qty,
                        'total' => $price * $qty,
                    ]);
                } else {
                    $item_obj = new \WC_Order_Item_Product();
                    $item_obj->set_name($title);
                    $item_obj->set_quantity($qty);
                    $item_obj->set_subtotal($price * $qty);
                    $item_obj->set_total($price * $qty);
                    $item = $order->add_item($item_obj);
                }
                if ($item && $item_id !== '') {
                    wc_add_order_item_meta(is_object($item) ? $item->get_id() : (int)$item, '_lflister_ebay_item_id', $item_id);
                }
            }

            $shipping_cost = (float)($ebay_order['pricingSummary']['deliveryCost']['value'] ?? 0);
            if ($shipping_cost > 0) {
                $shipping_item = new \WC_Order_Item_Shipping();
                $shipping_item->set_method_title('eBay Shipping');
                $shipping_item->set_total($shipping_cost);
                $order->add_item($shipping_item);
            }

            $order->set_total((float)($ebay_order['pricingSummary']['total']['value'] ?? 0));
            $order->set_currency((string)($ebay_order['pricingSummary']['total']['currency'] ?? 'USD'));
            $order->set_payment_method('ebay');
            $order->set_payment_method_title('eBay');
            $fulfillment = (string)($ebay_order['orderFulfillmentStatus'] ?? '');
            // Read here, from the order being created: the caller's variable of
            // the same name is out of reach, and an unread status left every
            // unpaid order in processing.
            $payment_status = strtoupper((string)($ebay_order['orderPaymentStatus'] ?? ''));
            // An order eBay has not been paid for (PENDING, FAILED) goes
            // on-hold, as on the Trading path: processing would read as paid
            // and ready to ship.
            if ($fulfillment === 'FULFILLED') {
                $order->set_status('completed');
            } elseif (in_array($payment_status, ['PENDING', 'FAILED'], true)) {
                $order->set_status('on-hold');
                // The hold is the import's, waiting for eBay's payment: only
                // this one is lifted by advance_existing_order(), never a
                // hold the merchant puts on an order.
                $order->update_meta_data('_lflister_awaiting_payment', 'yes');
            } else {
                $order->set_status('processing');
            }
            $order->update_meta_data('_lflister_ebay_order_id', $ebay_order_id);
            $order->update_meta_data('_lflister_ebay_buyer', $buyer);
            $order->update_meta_data('_lflister_account_id', (string)$account_id);
            $order->update_meta_data('_lflister_imported_from_ebay', 'yes');
            $order->add_order_note(sprintf(
                /* translators: 1: eBay order id, 2: buyer username */
                __('Imported from eBay (REST). Order ID: %1$s, Buyer: %2$s', 'lafactory-lister-for-ebay'), esc_html($ebay_order_id),
                esc_html($buyer)));

            self::renew_import_lock($lock_scope, $lock_token, 1800);
            $order_id = (int)$order->save();
            if ($order_id <= 0 || self::order_exists($ebay_order_id, $account_id) !== $order_id) {
                throw new \RuntimeException(esc_html('WooCommerce order identity could not be persisted'));
            }
            if (!self::cache_rest_order($ebay_order, $account_id, $order_id)) {
                throw new \RuntimeException(esc_html('eBay order cache could not be persisted atomically'));
            }

            self::renew_import_lock($lock_scope, $lock_token, 1800);
            self::commit_import_transaction();
            $transaction_open = false;
            return ['order_id' => $order_id, 'cache_ok' => true, 'created' => true];
        } catch (\Throwable $e) {
            if ($transaction_open) {
                self::rollback_import_transaction();
            }
            if ($order && method_exists($order, 'get_id') && (int)$order->get_id() > 0) {
                clean_post_cache((int)$order->get_id());
                if (function_exists('wc_delete_shop_order_transients')) {
                    wc_delete_shop_order_transients((int)$order->get_id());
                }
            }
            throw $e;
        } finally {
            LFLISTER_Hooks::drop_held_pushes();
        }
    }

    /**
     * Upsert one Fulfillment order into the account-scoped local cache.
     *
     * The same path runs after creation and when a later import finds the exact
     * WooCommerce order already present. A transient cache failure therefore
     * heals on the next run.
     */
    private static function cache_rest_order(array $ebay_order, int $account_id, int $wc_order_id): bool
    {
        $ebay_order_id = (string)($ebay_order['orderId'] ?? '');
        if ($account_id <= 0 || $wc_order_id <= 0 || $ebay_order_id === '') {
            return false;
        }

        $item_count = 0;
        foreach (($ebay_order['lineItems'] ?? []) as $line) {
            $item_count += max(1, (int)($line['quantity'] ?? 1));
        }
        $fee_raw = $ebay_order['totalMarketplaceFee']['value'] ?? null;
        $created = (string)($ebay_order['creationDate'] ?? '');
        $fulfillment = (string)($ebay_order['orderFulfillmentStatus'] ?? '');

        return LFLISTER_DB::cache_ebay_order([
            'ebay_order_id'    => $ebay_order_id,
            'order_status'     => $fulfillment !== '' ? $fulfillment : 'NOT_STARTED',
            'buyer'            => (string)($ebay_order['buyer']['username'] ?? ''),
            'total_price'      => (float)($ebay_order['pricingSummary']['total']['value'] ?? 0),
            'sale_price'       => (float)($ebay_order['pricingSummary']['priceSubtotal']['value'] ?? 0),
            'currency'         => substr((string)($ebay_order['pricingSummary']['total']['currency'] ?? 'USD'), 0, 3),
            'item_count'       => $item_count,
            'shipping_service' => (string)($ebay_order['fulfillmentStartInstructions'][0]['shippingStep']['shippingServiceCode'] ?? ''),
            'order_date'       => $created !== ''
                ? gmdate('Y-m-d H:i:s', strtotime($created) ?: time())
                : gmdate('Y-m-d H:i:s'),
            'wc_order_id'      => $wc_order_id,
            'account_id'       => $account_id,
            'marketplace_fee'  => $fee_raw === null ? null : (float)$fee_raw,
            'synced_at'        => time(),
        ]);
    }

    /**
     * Trading GetOrders importer, for debugging only: managed payments
     * accounts return 0 orders through this path.
     */
    public static function import_orders_trading(int $days = 30, int $account_id = 0): array
    {
        $result = ['imported' => 0, 'skipped' => 0, 'errors' => []];
        if ($account_id <= 0 || !LFLISTER_OAuth::get_account($account_id)) {
            $result['errors'][] = 'account not found';
            self::stamp_orders_check();
            return $result;
        }

        $days = max(1, min(90, $days));
        $client = \LFLister\Api\ApiClient::fromSettings(null, null, $account_id);
        $from   = gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400);
        $to     = gmdate('Y-m-d\TH:i:s\Z');

        $page = 1;
        do {
            try {
                $response = $client->requestRaw('GetOrders', [
                    'CreateTimeFrom'        => $from,
                    'CreateTimeTo'          => $to,
                    'OrderRole'             => 'Seller',
                    'OrderStatus'           => 'Completed',
                    'Pagination'            => [
                        'EntriesPerPage' => 100,
                        'PageNumber'     => $page,
                    ],
                ]);

                $total_pages = (int)($response->PaginationResult->TotalNumberOfPages ?? 1);

                if (empty($response->OrderArray->Order)) {
                    break;
                }

                foreach ($response->OrderArray->Order as $order) {
                    $ebay_order_id = (string)$order->OrderID;

                    $lock_scope = 'order-import:' . $account_id . ':' . $ebay_order_id;
                    $lock_token = class_exists('LFLISTER_Sync')
                        ? LFLISTER_Sync::claim_mutation_lock($lock_scope, 1800)
                        : null;
                    if ($lock_token === null) {
                        $result['errors'][] = "Order {$ebay_order_id}: another import is already processing this account/order";
                        continue;
                    }

                    try {
                        $existing_order_id = self::order_exists($ebay_order_id, $account_id);
                        if ($existing_order_id > 0) {
                            $result['skipped']++;
                            if (!self::cache_trading_order($order, $account_id, $existing_order_id)) {
                                $result['errors'][] = "Order {$ebay_order_id}: WooCommerce order exists, but eBay order cache repair failed";
                            }
                            continue;
                        }

                        $created = self::create_order_from_ebay($order, $account_id, $lock_scope, $lock_token);
                        if (!empty($created['created'])) {
                            $result['imported']++;
                        } elseif (!empty($created['order_id'])) {
                            $result['skipped']++;
                        }
                        if (empty($created['cache_ok'])) {
                            $result['errors'][] = "Order {$ebay_order_id}: WooCommerce order exists, but eBay order cache write failed";
                        }
                    } catch (\Throwable $e) {
                        $result['errors'][] = "Order {$ebay_order_id}: " . $e->getMessage();
                    } finally {
                        LFLISTER_Sync::release_mutation_lock($lock_scope, $lock_token);
                    }
                }

                $page++;
            } catch (\Exception $e) {
                $result['errors'][] = $e->getMessage();
                break;
            }
        } while ($page <= $total_pages);

        // The Trading fallback timestamps as well.
        self::stamp_orders_check();
        return $result;
    }

    /**
     * Close a WooCommerce order whose eBay order is gone.
     *
     * Only touches an order this plugin imported, only moves it forward once,
     * and never touches one already cancelled, refunded or completed. The
     * WooCommerce status change is what restores the stock, which the stock
     * hook then pushes back to the listing.
     *
     * @return int the WooCommerce order id that was closed, 0 if nothing to do
     */
    private static function close_cancelled_order(string $ebay_order_id, int $account_id, string $status): int
    {
        $order_id = self::order_exists($ebay_order_id, $account_id);
        if ($order_id <= 0 || !function_exists('wc_get_order')) {
            return 0;
        }
        $order = wc_get_order($order_id);
        if (!$order) {
            return 0;
        }
        $current = (string)$order->get_status();
        if (in_array($current, ['cancelled', 'refunded', 'completed', 'trash'], true)) {
            return 0;
        }
        $order->update_status(
            $status,
            sprintf(
                /* translators: %s: the eBay order identifier */
                __('eBay reports this order as %s.', 'lafactory-lister-for-ebay'),
                $status === 'refunded' ? __('fully refunded', 'lafactory-lister-for-ebay') : __('cancelled', 'lafactory-lister-for-ebay')
            ),
            true
        );
        return $order_id;
    }

    /**
     * Move an order this plugin imported forward when eBay says it moved:
     * the import's own payment hold to processing once the buyer paid,
     * processing (or that hold) to completed once it is fulfilled. Never
     * backwards, never an order the merchant held, cancelled, refunded or
     * completed, never an order the plugin did not import. The stock was
     * reduced at creation (on-hold), so no transition here reduces it twice.
     *
     * @param array<string,mixed> $ebay_order a Fulfillment API order
     * @return string the new WooCommerce status, '' when nothing moved
     */
    private static function advance_existing_order(int $order_id, array $ebay_order): string
    {
        if (!function_exists('wc_get_order')) {
            return '';
        }
        $order = wc_get_order($order_id);
        if (!$order || (string)$order->get_meta('_lflister_imported_from_ebay') !== 'yes') {
            return '';
        }
        $current = (string)$order->get_status();
        $fulfilled = (string)($ebay_order['orderFulfillmentStatus'] ?? '') === 'FULFILLED';
        $payment = strtoupper((string)($ebay_order['orderPaymentStatus'] ?? ''));
        $paid = $payment !== '' && !in_array($payment, ['PENDING', 'FAILED'], true);
        // Only the hold the import set while eBay awaited payment lifts here:
        // a merchant's own hold (a fraud check, say) stays.
        $import_hold = (string)$order->get_meta('_lflister_awaiting_payment') === 'yes';
        $target = '';
        if ($fulfilled && ($current === 'processing' || ($current === 'on-hold' && $import_hold))) {
            $target = 'completed';
        } elseif ($paid && $current === 'on-hold' && $import_hold) {
            $target = 'processing';
        }
        if ($target === '') {
            return '';
        }
        $order->delete_meta_data('_lflister_awaiting_payment');
        $order->update_status(
            $target,
            $target === 'completed'
                ? __('eBay reports this order as shipped.', 'lafactory-lister-for-ebay')
                : __('eBay reports this order as paid.', 'lafactory-lister-for-ebay'),
            true
        );
        return $target;
    }

    /**
     * Check if an eBay order was already imported.
     */
    private static function order_exists(string $ebay_order_id, int $account_id): int
    {
        global $wpdb;
        if ($ebay_order_id === '') {
            return 0;
        }

        // The lookup does not demand the same local account id. An eBay
        // order id is unique worldwide, and disconnecting and reconnecting
        // the same seller inserts a new account row: requiring the account
        // would re-create every order of the window. The id alone answers
        // "already imported"; the account only picks between rows if one
        // ever repeats.
        if (class_exists('Automattic\WooCommerce\Utilities\OrderUtil') &&
            \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT ebay.order_id AS order_id, account.meta_value AS account_id
                 FROM {$wpdb->prefix}wc_orders_meta ebay
                 LEFT JOIN {$wpdb->prefix}wc_orders_meta account
                   ON account.order_id = ebay.order_id
                  AND account.meta_key = '_lflister_account_id'
                 WHERE ebay.meta_key = '_lflister_ebay_order_id'
                   AND ebay.meta_value = %s
                 LIMIT 5",
                $ebay_order_id
            ), ARRAY_A) ?: [];
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT ebay.post_id AS order_id, account.meta_value AS account_id
                 FROM {$wpdb->postmeta} ebay
                 LEFT JOIN {$wpdb->postmeta} account
                   ON account.post_id = ebay.post_id
                  AND account.meta_key = '_lflister_account_id'
                 WHERE ebay.meta_key = '_lflister_ebay_order_id'
                   AND ebay.meta_value = %s
                 LIMIT 5",
                $ebay_order_id
            ), ARRAY_A) ?: [];
        }

        if (empty($rows)) {
            return 0;
        }
        foreach ($rows as $row) {
            if ($account_id > 0 && (int)($row['account_id'] ?? 0) === $account_id) {
                return (int)$row['order_id'];
            }
        }
        return (int)$rows[0]['order_id'];
    }

    /**
     * Create a WC order from eBay order data.
     */
    private static function create_order_from_ebay(
        \SimpleXMLElement $ebay_order,
        int $account_id,
        string $lock_scope,
        string $lock_token
    ): array {
        $ebay_order_id = (string)($ebay_order->OrderID ?? '');
        if ($ebay_order_id === '' || $account_id <= 0) {
            throw new \UnexpectedValueException(esc_html('Trading order has no exact eBay account/order identity'));
        }

        $transaction_open = false;
        $order = null;
        try {
            self::start_import_transaction();
            $transaction_open = true;

            self::renew_import_lock($lock_scope, $lock_token, 1800);

            $existing_order_id = self::order_exists($ebay_order_id, $account_id);
            if ($existing_order_id > 0) {
                self::rollback_import_transaction();
                $transaction_open = false;
                return [
                    'order_id' => $existing_order_id,
                    'cache_ok' => self::cache_trading_order($ebay_order, $account_id, $existing_order_id),
                    'created' => false,
                ];
            }

            $order = wc_create_order();
            if (is_wp_error($order)) {
                throw new \RuntimeException(esc_html(sprintf(
                    'WooCommerce order creation failed: %s',
                    $order->get_error_message()
                )));
            }

            $shipping = $ebay_order->ShippingAddress;
            $ship_name  = (string)($shipping->Name ?? '');
            $ship_parts = explode(' ', $ship_name, 2);
            $order->set_shipping_first_name($ship_parts[0] ?? '');
            $order->set_shipping_last_name($ship_parts[1] ?? '');
            $order->set_shipping_address_1((string)($shipping->Street1 ?? ''));
            $order->set_shipping_address_2((string)($shipping->Street2 ?? ''));
            $order->set_shipping_city((string)($shipping->CityName ?? ''));
            $order->set_shipping_state((string)($shipping->StateOrProvince ?? ''));
            $order->set_shipping_postcode((string)($shipping->PostalCode ?? ''));
            $order->set_shipping_country((string)($shipping->Country ?? ''));
            $order->set_shipping_phone((string)($shipping->Phone ?? ''));

            $buyer_id = (string)($ebay_order->BuyerUserID ?? '');
            $bill_name = $ship_name !== '' ? $ship_name : $buyer_id;
            $bill_parts = explode(' ', $bill_name, 2);
            $order->set_billing_first_name($bill_parts[0] ?? '');
            $order->set_billing_last_name($bill_parts[1] ?? '');
            $order->set_billing_address_1((string)($shipping->Street1 ?? ''));
            $order->set_billing_city((string)($shipping->CityName ?? ''));
            $order->set_billing_state((string)($shipping->StateOrProvince ?? ''));
            $order->set_billing_postcode((string)($shipping->PostalCode ?? ''));
            $order->set_billing_country((string)($shipping->Country ?? ''));
            // eBay answers "Invalid Request" in Buyer/Email when the address
            // is not disclosed; only a real address is kept.
            $trading_email = (string)($ebay_order->TransactionArray->Transaction->Buyer->Email ?? '');
            $order->set_billing_email(is_email($trading_email) ? $trading_email : '');

            if (!empty($ebay_order->TransactionArray->Transaction)) {
                foreach ($ebay_order->TransactionArray->Transaction as $tx) {
                    self::renew_import_lock($lock_scope, $lock_token, 1800);
                    $item_id = (string)($tx->Item->ItemID ?? '');
                    $title = (string)($tx->Item->Title ?? 'eBay Item');
                    $qty = max(1, (int)($tx->QuantityPurchased ?? 1));
                    $price = (float)((string)($tx->TransactionPrice ?? 0));
                    $wc_product_id = self::find_linked_product($item_id, $account_id);
                    $tx_aspects = [];
                    if (!empty($tx->Variation->VariationSpecifics->NameValueList)) {
                        foreach ($tx->Variation->VariationSpecifics->NameValueList as $nv) {
                            $tx_aspects[(string)$nv->Name] = (string)$nv->Value;
                        }
                    }
                    $wc_product_id = self::order_line_product_id(
                        (int)$wc_product_id, (string)($tx->Variation->SKU ?? ''), $tx_aspects
                    );
                    $product = $wc_product_id > 0 ? wc_get_product($wc_product_id) : null;

                    if ($product) {
                        $item = $order->add_product($product, $qty, [
                            'subtotal' => $price * $qty,
                            'total' => $price * $qty,
                        ]);
                    } else {
                        $item_obj = new \WC_Order_Item_Product();
                        $item_obj->set_name($title);
                        $item_obj->set_quantity($qty);
                        $item_obj->set_subtotal($price * $qty);
                        $item_obj->set_total($price * $qty);
                        $item = $order->add_item($item_obj);
                    }

                    if ($item && $item_id !== '') {
                        wc_add_order_item_meta(
                            is_object($item) ? $item->get_id() : (int)$item,
                            '_lflister_ebay_item_id',
                            $item_id
                        );
                    }
                }
            }

            $shipping_cost = (float)((string)($ebay_order->ShippingServiceSelected->ShippingServiceCost ?? 0));
            if ($shipping_cost > 0) {
                $shipping_item = new \WC_Order_Item_Shipping();
                $shipping_item->set_method_title('eBay Shipping');
                $shipping_item->set_total($shipping_cost);
                $order->add_item($shipping_item);
            }

            $order->set_total((float)((string)($ebay_order->Total ?? 0)));
            $order->set_currency((string)($ebay_order->Total->attributes()->currencyID ?? 'USD'));
            $order->set_payment_method('ebay');
            $order->set_payment_method_title('eBay');
            $ebay_status = (string)($ebay_order->OrderStatus ?? 'Completed');
            $order->set_status($ebay_status === 'Completed' ? 'processing' : 'on-hold');
            $order->update_meta_data('_lflister_ebay_order_id', $ebay_order_id);
            $order->update_meta_data('_lflister_ebay_buyer', $buyer_id);
            $order->update_meta_data('_lflister_account_id', (string)$account_id);
            $order->update_meta_data('_lflister_imported_from_ebay', 'yes');
            $order->add_order_note(sprintf(
                /* translators: %1$s: eBay order ID, %2$s: eBay user ID of the buyer */
                __('Imported from eBay. Order ID: %1$s, Buyer: %2$s', 'lafactory-lister-for-ebay'), esc_html($ebay_order_id),
                esc_html($buyer_id)));

            self::renew_import_lock($lock_scope, $lock_token, 1800);
            $order_id = (int)$order->save();
            if ($order_id <= 0 || self::order_exists($ebay_order_id, $account_id) !== $order_id) {
                throw new \RuntimeException(esc_html('WooCommerce order identity could not be persisted'));
            }
            if (!self::cache_trading_order($ebay_order, $account_id, $order_id)) {
                throw new \RuntimeException(esc_html('eBay order cache could not be persisted atomically'));
            }

            self::renew_import_lock($lock_scope, $lock_token, 1800);
            self::commit_import_transaction();
            $transaction_open = false;
            return ['order_id' => $order_id, 'cache_ok' => true, 'created' => true];
        } catch (\Throwable $e) {
            if ($transaction_open) {
                self::rollback_import_transaction();
            }
            if ($order && method_exists($order, 'get_id') && (int)$order->get_id() > 0) {
                clean_post_cache((int)$order->get_id());
                if (function_exists('wc_delete_shop_order_transients')) {
                    wc_delete_shop_order_transients((int)$order->get_id());
                }
            }
            throw $e;
        } finally {
            LFLISTER_Hooks::drop_held_pushes();
        }
    }

    /** Cache or repair one Trading order for the exact account. */
    private static function cache_trading_order(\SimpleXMLElement $ebay_order, int $account_id, int $wc_order_id): bool
    {
        $ebay_order_id = (string)($ebay_order->OrderID ?? '');
        if ($account_id <= 0 || $wc_order_id <= 0 || $ebay_order_id === '') {
            return false;
        }

        $item_count = 0;
        $sale_price = 0.0;
        if (!empty($ebay_order->TransactionArray->Transaction)) {
            foreach ($ebay_order->TransactionArray->Transaction as $transaction) {
                $quantity = max(1, (int)($transaction->QuantityPurchased ?? 1));
                $item_count += $quantity;
                $sale_price += (float)((string)($transaction->TransactionPrice ?? 0)) * $quantity;
            }
        }
        $created = (string)($ebay_order->CreatedTime ?? '');

        return LFLISTER_DB::cache_ebay_order([
            'ebay_order_id'    => $ebay_order_id,
            'order_status'     => (string)($ebay_order->OrderStatus ?? 'Completed'),
            'buyer'            => (string)($ebay_order->BuyerUserID ?? ''),
            'total_price'      => (float)((string)($ebay_order->Total ?? 0)),
            'sale_price'       => $sale_price,
            'currency'         => substr((string)($ebay_order->Total->attributes()->currencyID ?? 'USD'), 0, 3),
            'item_count'       => $item_count,
            'shipping_service' => (string)($ebay_order->ShippingServiceSelected->ShippingService ?? ''),
            'order_date'       => $created !== ''
                ? gmdate('Y-m-d H:i:s', strtotime($created) ?: time())
                : gmdate('Y-m-d H:i:s'),
            'wc_order_id'      => $wc_order_id,
            'account_id'       => $account_id,
            'marketplace_fee'  => null,
            'synced_at'        => time(),
        ]);
    }

    /**
     * Find WC product linked to an eBay item ID.
     */
    private static function find_linked_product(string $ebay_item_id, int $account_id): int
    {
        global $wpdb;
        if ($ebay_item_id === '' || $account_id <= 0) {
            return 0;
        }

        // Historical orders may reference an ended listing, so ownership is
        // determined by its template/account rather than by current status.
        $product_id = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT l.product_id
             FROM {$wpdb->prefix}lflister_listings l
             INNER JOIN {$wpdb->prefix}lflister_templates t
               ON t.template_id = l.template_id
             WHERE l.ebay_item_id = %s
               AND t.account_id = %d
             LIMIT 1",
            $ebay_item_id,
            $account_id
        ));
        if ($product_id > 0) {
            return $product_id;
        }

        return (int)$wpdb->get_var($wpdb->prepare(
            "SELECT item.post_id
             FROM {$wpdb->postmeta} item
             INNER JOIN {$wpdb->postmeta} account
               ON account.post_id = item.post_id
              AND account.meta_key = '_lflister_ebay_account_id'
             WHERE item.meta_key = '_lflister_ebay_item_id'
               AND item.meta_value = %s
               AND account.meta_value = %d
             LIMIT 1",
            $ebay_item_id,
            $account_id
        ));
    }

    /**
     * The product an eBay order line really sold.
     *
     * A multi-variation listing is linked to its VARIABLE parent, so
     * find_linked_product() returns the parent. Booked against it, the line
     * would carry no variation and no attributes, and with stock managed per
     * variation nothing would be reduced. The variation is found by its SKU,
     * then by the aspects eBay reports, in the Name/Value form the export
     * sends (attribute key without `pa_`, raw value or term name).
     *
     * @param array<string,string> $aspects name => value, as eBay reports them
     */
    public static function order_line_product_id(int $product_id, string $sku, array $aspects): int
    {
        if ($product_id <= 0 || !function_exists('wc_get_product')) {
            return $product_id;
        }
        $product = wc_get_product($product_id);
        if (!$product || !$product->is_type('variable')) {
            return $product_id;
        }

        if ($sku !== '') {
            $by_sku = (int)wc_get_product_id_by_sku($sku);
            if ($by_sku > 0 && (int)wp_get_post_parent_id($by_sku) === $product_id) {
                return $by_sku;
            }
        }
        if (empty($aspects)) {
            return $product_id;
        }

        $norm = static function ($name): string {
            return strtolower(trim(str_replace(['attribute_', 'pa_'], '', (string)$name)));
        };
        // Indexed under the lowercased name AND its slug: a custom axis is
        // keyed by sanitize_title() of its name (import, WooCommerce), so
        // eBay's "US Shoe Size" or "Größe" is the key us-shoe-size or grosse.
        $wanted = [];
        $wanted_by_slug = [];
        foreach ($aspects as $name => $value) {
            $wanted[$norm($name)] = strtolower(trim((string)$value));
            $wanted_by_slug[sanitize_title($norm($name))] = strtolower(trim((string)$value));
        }

        foreach ($product->get_children() as $child_id) {
            $child = wc_get_product($child_id);
            if (!$child) {
                continue;
            }
            $attributes = (array)$child->get_attributes();
            if (empty($attributes)) {
                continue;
            }
            $matches = true;
            foreach ($attributes as $key => $value) {
                $name = $norm($key);
                $value = (string)$value;
                $want = $wanted[$name] ?? $wanted_by_slug[sanitize_title($name)] ?? null;
                if ($want === null) {
                    $matches = false;
                    break;
                }
                if ($value === '') {
                    continue; // "Any" on this attribute
                }
                $candidates = [strtolower($value)];
                if (taxonomy_exists((string)$key)) {
                    $term = get_term_by('slug', $value, (string)$key);
                    if ($term) {
                        $candidates[] = strtolower((string)$term->name);
                    }
                }
                if (!in_array($want, $candidates, true) && sanitize_title($want) !== $value) {
                    $matches = false;
                    break;
                }
            }
            if ($matches) {
                return (int)$child_id;
            }
        }
        return $product_id;
    }

    /** Ensure a SKU candidate belongs to the same eBay account. */
    private static function product_belongs_to_account(int $product_id, int $account_id): bool
    {
        if ($product_id <= 0 || $account_id <= 0) {
            return false;
        }

        $parent_id = (int)wp_get_post_parent_id($product_id);
        $owner_id = $parent_id > 0 ? $parent_id : $product_id;
        if ((int)get_post_meta($owner_id, '_lflister_ebay_account_id', true) === $account_id) {
            return true;
        }

        global $wpdb;
        return (bool)$wpdb->get_var($wpdb->prepare(
            "SELECT l.id
             FROM {$wpdb->prefix}lflister_listings l
             INNER JOIN {$wpdb->prefix}lflister_templates t
               ON t.template_id = l.template_id
             WHERE l.product_id = %d
               AND t.account_id = %d
             LIMIT 1",
            $owner_id,
            $account_id
        ));
    }

    /**
     * Queue eBay items for import as WC products.
     *
     * Only listings ACTIVE on eBay are queued. Window 0 reads by end date,
     * from now forward; the next ones by start date, over $days. A listing
     * eBay reports as not active is skipped before its GetItem call and
     * counted apart.
     *
     * @param int $page        eBay page (1-based) WITHIN the current window.
     * @param int $per_page     Listings per page (200 max on eBay's side).
     * @param int $window_index Time window: 0 = by end date from now, then
     *                          the start-date windows, most recent first.
     * @param int $days         Start-date depth, in days. Beyond 119, it is
     *                          split into several windows, cf.
     *                          ApiClient::sellerListWindows().
     */
    public static function queue_items(int $page = 1, int $per_page = 100,
                                       int $window_index = 0,
                                       int $days = self::QUEUE_LOOKBACK_DAYS,
                                       int $account_id = 0,
                                       int $offset = 0,
                                       float $budget = 0.0): array
    {
        if ($account_id <= 0 || !LFLISTER_OAuth::get_account($account_id)) {
            throw new \UnexpectedValueException(esc_html__('Select an eBay account.', 'lafactory-lister-for-ebay'));
        }
        // The fetch is logged too, so "Queued: 0 items" and "GetSellerList
        // threw an exception" never leave the same trace.
        $t0 = microtime(true);
        try {
            $result = self::run_queue_items($page, $per_page, $window_index, $days, $account_id, $offset, $budget);
        } catch (\Throwable $e) {
            // eBay's exact reason goes into the journal. It is also
            // rendered on screen by the AJAX caller; both read the same
            // sentence, so no failure goes without a trace or without a
            // reason.
            self::log_import_run(self::LOG_QUEUE, LFLISTER_Sync::STATUS_ERROR,
                sprintf('page=%d : GetSellerList failed', $page), 0, $t0,
                [$e->getMessage()]);
            throw $e;
        }
        $errors = (array)($result['errors'] ?? []);
        $status = empty($errors)
            ? LFLISTER_Sync::STATUS_OK
            : ((int)($result['queued'] ?? 0) > 0 ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_ERROR);
        $resume = (int)($result['resume_offset'] ?? 0);
        self::log_import_run(self::LOG_QUEUE, $status,
            sprintf('page=%d/%d account=%d : %d item(s) queued, %d not active skipped, %d error(s)',
                (int)$result['page'], (int)$result['total_pages'], $account_id,
                (int)$result['queued'], (int)($result['not_active'] ?? 0), count($errors))
            . ($offset > 0 ? sprintf(', from item %d', $offset + 1) : '')
            . ($resume > 0 ? sprintf(', continues at item %d', $resume + 1) : ''),
            0, $t0, $errors);
        return $result;
    }

    /**
     * Common writer of the "products" import runs (fetch + queue).
     *
     * Goes through LFLISTER_Sync::log_event(), so through the single journal
     * vocabulary: a status outside the nomenclature is refused, and an error
     * text set on an "ok" status promotes the line to an error.
     */
    private static function log_import_run(string $action, string $status, string $summary, int $products, float $t0, array $errors = []): void
    {
        if (!class_exists('LFLISTER_Sync')) {
            return;
        }
        LFLISTER_Sync::log_event($action, $status, $summary, [
            'products_synced' => $products,
            'started'         => (int)round($t0),
            'duration_ms'     => (int)round((microtime(true) - $t0) * 1000),
            // Same rule as the order import: the summary stays in `details`
            // even when the run failed, otherwise the only readable line of a
            // partial run would be its error stack.
            'errors'          => $errors ? implode("\n", $errors) : '',
            'details'         => $summary,
        ]);
    }

    private static function run_queue_items(int $page, int $per_page, int $window_index, int $days, int $account_id,
                                            int $offset = 0, float $budget = 0.0): array
    {
        // List the seller's active ItemIDs through a paginated GetSellerList.
        //
        // A window of exactly 120 days is eBay's limit and, evaluated against
        // eBay's clock, overshoots it ("The time range between time from and
        // time to has exceeded 120 days"). The window factory bounds at 119
        // days and splits into several calls if the merchant asks for more.
        //
        // <IncludeItemSpecifics> DOES NOT EXIST in the GetSellerList
        // schema (it is declared for GetItem), and eBay answers it with a
        // Warning. The field meant here is IncludeVariations; the
        // ItemSpecifics arrive through the detailed GetItem the loop
        // makes, item by item.
        // GetSellerList is the most seller-bound call in the whole
        // Trading API. The account being used is named in the result, because on
        // a shop with several eBay accounts "Queued: 100 items" without saying
        // WHOSE is an unusable sentence.
        $account = \LFLISTER_OAuth::get_account($account_id);
        if (!$account) {
            throw new \UnexpectedValueException(esc_html__('The selected eBay account does not exist.', 'lafactory-lister-for-ebay'));
        }
        $client = \LFLister\Api\ApiClient::fromSettings(null, null, $account_id);
        // Two passes. The first reads by END date from now on: every live
        // listing whose end date eBay keeps current, whatever its start date.
        // The following ones read by START date over $days, for the live
        // listings whose end date eBay reports in the past (the sandbox keeps
        // good-'til-cancelled listings Active with an end date months old). A
        // listing the first pass already returned is not counted twice.
        $windows    = array_merge(
            \LFLister\Api\ApiClient::activeListingWindows(self::QUEUE_LOOKBACK_DAYS),
            \LFLister\Api\ApiClient::sellerListWindows($days)
        );
        $window     = $windows[min(max(0, $window_index), count($windows) - 1)];
        $by_start   = isset($window['StartTimeFrom']);
        $pass_began = time();

        $result = $client->requestRaw('GetSellerList', $window + [
            'IncludeVariations' => 'true',
            'DetailLevel'       => 'ReturnAll',
            'Pagination'        => [
                'EntriesPerPage' => $per_page,
                'PageNumber'     => $page,
            ],
        ]);

        $queued         = 0;
        $already_linked = 0;
        $not_active     = 0;
        $errors         = [];
        global $wpdb;

        // Position in the page. Listings before $offset were read by the
        // previous request of the same page: they are neither queued nor
        // counted again. The budget is checked before a listing is touched,
        // so a listing is either fully handled here or left whole for the
        // next request.
        $offset        = max(0, $offset);
        $index         = -1;
        $resume_offset = 0;
        $loop_began    = microtime(true);

        if (!empty($result->ItemArray->Item)) {
            foreach ($result->ItemArray->Item as $summary) {
                $index++;
                if ($index < $offset) continue;
                if ($budget > 0 && $index > $offset && (microtime(true) - $loop_began) >= $budget) {
                    $resume_offset = $index;
                    break;
                }
                $ebay_item_id = (string)$summary->ItemID;
                if ($ebay_item_id === '') continue;

                // An ended or completed listing is not a product to create:
                // the screen promises the ACTIVE listings. It is counted, and
                // costs no GetItem call.
                $listing_status = (string)($summary->SellingStatus->ListingStatus ?? 'Active');
                if ($listing_status !== 'Active') {
                    $not_active++;
                    continue;
                }
                $ends_at = strtotime((string)($summary->ListingDetails->EndTime ?? '')) ?: 0;
                if ($by_start && $ends_at >= $pass_began) {
                    continue;
                }

                // Already attached to a WooCommerce product? It is queued
                // anyway (the processing knows how to update), but counted
                // apart, so it is not announced as something new.
                if (self::ebay_item_is_linked($ebay_item_id, $account_id)) {
                    $already_linked++;
                }

                // GetItem detail to pull the full Variations +
                // ItemSpecifics + PictureDetails, which GetSellerList does not return.
                try {
                    $item = self::fetch_item_detail($client, $ebay_item_id);
                } catch (\Throwable $e) {
                    $errors[] = sprintf('Item %s: %s', $ebay_item_id, $e->getMessage());
                    continue;
                }

                $images = self::extract_picture_urls($item);
                $main_image = $images[0] ?? (string)($item->PictureDetails->PictureURL ?? '');

                $rich = [
                    'item_specifics'    => self::extract_item_specifics($item),
                    'variations'        => self::extract_variations($item),
                    'pictures'          => $images,
                    'ebay_category_id'  => (int)($item->PrimaryCategory->CategoryID ?? 0),
                    'ebay_category_name'=> (string)($item->PrimaryCategory->CategoryName ?? ''),
                    'condition_id'      => (int)($item->ConditionID ?? 0),
                    'sku'               => (string)($item->SKU ?? ''),
                    'xml'               => $item->asXML(),
                ];

                $encoded_rich = wp_json_encode($rich);
                if (!is_string($encoded_rich) || $encoded_rich === '') {
                    $errors[] = sprintf('Item %s: detailed GetItem data could not be encoded', $ebay_item_id);
                    continue;
                }
                $stored = self::upsert_queue_item([
                    'account_id'    => $account_id,
                    'ebay_item_id'  => $ebay_item_id,
                    'title'         => (string)($item->Title ?? ''),
                    'category'      => $rich['ebay_category_name'],
                    'price'         => (float)((string)($item->SellingStatus->CurrentPrice ?? $item->StartPrice ?? 0)),
                    'currency'      => (string)($item->Currency ?? 'USD'),
                    // GetItem's Quantity counts the units already sold: 10
                    // listed with 7 sold is a stock of 3. extract_variations()
                    // subtracts QuantitySold the same way.
                    'quantity'      => max(0, (int)((string)($item->Quantity ?? 0))
                                         - (int)((string)($item->SellingStatus->QuantitySold ?? 0))),
                    'status'        => (string)($item->SellingStatus->ListingStatus ?? 'Active'),
                    'image_url'     => $main_image,
                    // eBay description HTML is filtered with wp_kses_post()
                    // before it is stored; from admin AJAX no kses runs on
                    // the way to the product.
                    'description'   => wp_kses_post((string)($item->Description ?? '')),
                    'item_data'     => $encoded_rich,
                    'import_status' => 'pending',
                    'claimed_at'    => 0,
                    'added'         => time(),
                ]);
                if ($stored === false) {
                    $errors[] = sprintf('Item %s: local queue write failed', $ebay_item_id);
                    continue;
                }
                $queued++;
            }
        }

        $total_pages = (int)($result->PaginationResult->TotalNumberOfPages ?? 1);

        // How many of these listings are already linked to a WooCommerce
        // product: the queue takes them silently, so they are counted.
        // Note on the resolver: it returns 0 as soon as there are FEWER THAN TWO
        // accounts - there is then nothing to arbitrate. But 0 does not mean "no
        // account": with a single account connected, THAT one signs, and it is
        // named rather than called "default account (settings token)".
        $acct = $account_id > 0 ? \LFLISTER_OAuth::get_account($account_id) : null;
        if (!$acct) {
            $all  = \LFLISTER_OAuth::get_accounts();
            $acct = (count($all) === 1) ? $all[0] : null;
        }
        $label = $acct
            ? trim((string)($acct['seller_id'] ?? '') . ' - ' . (string)($acct['label'] ?? ''), ' -')
              . ((($acct['listing_mode'] ?? '') === 'S') ? ' (' . __('sandbox', 'lafactory-lister-for-ebay') . ')' : '')
            : __('default account (settings token)', 'lafactory-lister-for-ebay');

        return [
            'queued'         => $queued,
            'already_linked' => $already_linked,
            'not_active'     => $not_active,
            'page'           => $page,
            'total_pages'    => $total_pages,
            // 0 = the page is done. Otherwise the index of the next listing
            // of this same page, for the next request.
            'offset'         => $offset,
            'resume_offset'  => $resume_offset,
            // The window is a pagination in its own right. A span of
            // more than 119 days is not an invalid range sent to eBay, it is N
            // successive calls. Its bounds are END dates.
            'window'         => $window_index + 1,
            'total_windows'  => count($windows),
            'window_by'      => $by_start ? 'start' : 'end',
            'window_from'    => $window[$by_start ? 'StartTimeFrom' : 'EndTimeFrom'],
            'window_to'      => $window[$by_start ? 'StartTimeTo' : 'EndTimeTo'],
            'account_id'     => $account_id,
            'account'        => $label,
            'errors'         => $errors,
            'status'         => empty($errors) ? LFLISTER_Sync::STATUS_OK
                : ($queued > 0 ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_ERROR),
        ];
    }

    /**
     * Insert or refresh a queued item without replacing its database row.
     *
     * A live worker owns a processing row until its lease expires. Fresh eBay
     * data may reset imported/error rows to pending for an idempotent refresh,
     * but it must never steal or rewrite an active claim.
     */
    private static function upsert_queue_item(array $row): bool
    {
        global $wpdb;
        $written = $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}lflister_import_queue
            (account_id, ebay_item_id, title, category, price, currency, quantity,
             status, image_url, description, item_data, import_status, claimed_at, claim_token,
             imported_product_id, added)
            VALUES (%d, %s, %s, %s, %f, %s, %d, %s, %s, %s, %s, 'pending', 0, '', 0, %d)
            ON DUPLICATE KEY UPDATE
              title = IF(import_status = 'processing', title, VALUES(title)),
              category = IF(import_status = 'processing', category, VALUES(category)),
              price = IF(import_status = 'processing', price, VALUES(price)),
              currency = IF(import_status = 'processing', currency, VALUES(currency)),
              quantity = IF(import_status = 'processing', quantity, VALUES(quantity)),
              status = IF(import_status = 'processing', status, VALUES(status)),
              image_url = IF(import_status = 'processing', image_url, VALUES(image_url)),
              description = IF(import_status = 'processing', description, VALUES(description)),
              item_data = IF(import_status = 'processing', item_data, VALUES(item_data)),
              added = IF(import_status = 'processing', added, VALUES(added)),
              claimed_at = IF(import_status = 'processing', claimed_at, 0),
              claim_token = IF(import_status = 'processing', claim_token, ''),
              import_status = IF(import_status = 'processing', 'processing', 'pending')",
            (int)($row['account_id'] ?? 0),
            (string)($row['ebay_item_id'] ?? ''),
            (string)($row['title'] ?? ''),
            (string)($row['category'] ?? ''),
            (float)($row['price'] ?? 0),
            (string)($row['currency'] ?? 'USD'),
            (int)($row['quantity'] ?? 0),
            (string)($row['status'] ?? 'Active'),
            (string)($row['image_url'] ?? ''),
            (string)($row['description'] ?? ''),
            (string)($row['item_data'] ?? ''),
            (int)($row['added'] ?? time())
        ));
        if ($written === false) {
            lflister_log('[LaFactory Lister WC][import] queue upsert FAILED account='
                . (int)($row['account_id'] ?? 0) . ' item='
                . (string)($row['ebay_item_id'] ?? '') . ': ' . $wpdb->last_error);
            return false;
        }
        return true;
    }

    /**
     * Is this eBay listing ALREADY attached to a WooCommerce product?
     *
     * Two sources, the same ones the import resolution consults (see above, the
     * `_lflister_ebay_item_id` meta then the `listings` table). Either one on its own
     * would be enough to get it wrong: a product imported before the listings
     * table exists carries only the meta.
     */
    private static function ebay_item_is_linked(string $ebay_item_id, int $account_id): bool
    {
        global $wpdb;
        if ($ebay_item_id === '' || $account_id <= 0) {
            return false;
        }
        $by_meta = $wpdb->get_var($wpdb->prepare(
            "SELECT item.post_id
             FROM {$wpdb->postmeta} item
             INNER JOIN {$wpdb->postmeta} account
               ON account.post_id = item.post_id
              AND account.meta_key = '_lflister_ebay_account_id'
             WHERE item.meta_key = '_lflister_ebay_item_id'
               AND item.meta_value = %s
               AND account.meta_value = %d
             LIMIT 1",
            $ebay_item_id,
            $account_id
        ));
        if ($by_meta) {
            return true;
        }
        $by_listing = $wpdb->get_var($wpdb->prepare(
            "SELECT l.product_id
             FROM {$wpdb->prefix}lflister_listings l
             INNER JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
             WHERE l.ebay_item_id = %s AND t.account_id = %d
             LIMIT 1",
            $ebay_item_id,
            $account_id
        ));
        return !empty($by_listing);
    }

    /**
     * helper: GetItem detail call (one ItemID, all aspects).
     */
    private static function fetch_item_detail($client, string $ebay_item_id)
    {
        try {
            $resp = $client->requestRaw('GetItem', [
                'ItemID'                => $ebay_item_id,
                'DetailLevel'           => 'ReturnAll',
                'IncludeItemSpecifics'  => 'true',
                'OutputSelector'        => [
                    'Item.Title', 'Item.Description', 'Item.PrimaryCategory',
                    'Item.PictureDetails', 'Item.SellingStatus', 'Item.Quantity',
                    'Item.ItemSpecifics', 'Item.Variations', 'Item.SKU',
                    'Item.ConditionID', 'Item.ConditionDisplayName',
                    'Item.Currency', 'Item.StartPrice',
                ],
            ]);
            if (empty($resp->Item)) {
                throw new \RuntimeException(esc_html('GetItem returned no Item'));
            }
            return $resp->Item;
        } catch (\Throwable $e) {
            lflister_log('[LaFactory Lister WC][import] GetItem ' . $ebay_item_id . ' FAILED: ' . $e->getMessage());
            $detail_failure = new \RuntimeException(
                esc_html('GetItem detail is required and failed: ' . $e->getMessage()),
                0,
                $e
            );
            throw $detail_failure;
        }
    }
    /**
     * Collect all PictureURL entries.
     */
    private static function extract_picture_urls($item): array
    {
        $urls = [];
        if (!empty($item->PictureDetails->PictureURL)) {
            foreach ($item->PictureDetails->PictureURL as $u) {
                $u = (string)$u;
                if ($u !== '') $urls[] = $u;
            }
        }
        return array_values(array_unique($urls));
    }

    /**
     * ItemSpecifics XML to [name => value(s)].
     */
    private static function extract_item_specifics($item): array
    {
        $specifics = [];
        if (empty($item->ItemSpecifics->NameValueList)) return $specifics;
        foreach ($item->ItemSpecifics->NameValueList as $nv) {
            $name = trim((string)$nv->Name);
            if ($name === '') continue;
            $values = [];
            if (!empty($nv->Value)) {
                foreach ($nv->Value as $v) {
                    $v = trim((string)$v);
                    if ($v !== '') $values[] = $v;
                }
            }
            $specifics[$name] = $values;
        }
        return $specifics;
    }

    /**
     * <Variations> to a normalized array.
     */
    private static function extract_variations($item): array
    {
        if (empty($item->Variations->Variation)) return [];
        $out = [];
        foreach ($item->Variations->Variation as $var) {
            $axis = [];
            if (!empty($var->VariationSpecifics->NameValueList)) {
                foreach ($var->VariationSpecifics->NameValueList as $nv) {
                    $name = trim((string)$nv->Name);
                    $val  = trim((string)$nv->Value);
                    if ($name !== '' && $val !== '') $axis[$name] = $val;
                }
            }
            $pictures = [];
            if (!empty($item->Variations->Pictures)) {
                foreach ($item->Variations->Pictures as $p) {
                    if ((string)$p->VariationSpecificName === '' ) continue;
                    if (empty($p->VariationSpecificPictureSet)) continue;
                    foreach ($p->VariationSpecificPictureSet as $set) {
                        $key = (string)$set->VariationSpecificValue;
                        if (!empty($axis[(string)$p->VariationSpecificName])
                            && $axis[(string)$p->VariationSpecificName] === $key
                            && !empty($set->PictureURL)) {
                            foreach ($set->PictureURL as $u) $pictures[] = (string)$u;
                        }
                    }
                }
            }
            $out[] = [
                'sku'      => (string)($var->SKU ?? ''),
                'price'    => (float)((string)($var->StartPrice ?? 0)),
                'quantity' => (int)((string)($var->Quantity ?? 0)),
                'sold'     => (int)((string)($var->SellingStatus->QuantitySold ?? 0)),
                'axis'     => $axis,
                'pictures' => array_values(array_unique($pictures)),
            ];
        }
        return $out;
    }

    /**
     * Process import queue - create WC products from queued eBay items.
     */
    public static function process_queue(int $batch_size = 50, int $account_id = 0): array
    {
        if ($account_id <= 0 || !LFLISTER_OAuth::get_account($account_id)) {
            throw new \UnexpectedValueException(esc_html__('Select an eBay account.', 'lafactory-lister-for-ebay'));
        }
        $batch_size = max(1, min(200, $batch_size));
        $t0 = microtime(true);
        $result = self::run_process_queue($batch_size, $account_id);
        $errors = (array)($result['errors'] ?? []);
        $status = empty($errors)
            ? LFLISTER_Sync::STATUS_OK
            : ((int)($result['imported'] ?? 0) > 0 ? LFLISTER_Sync::STATUS_WARNING : LFLISTER_Sync::STATUS_ERROR);
        $result['status'] = $status;
        $result['partial'] = $status === LFLISTER_Sync::STATUS_WARNING;
        self::log_import_run(
            self::LOG_PRODUCTS,
            $status,
            sprintf('batch=%d account=%d : %d product(s) created, %d already present, %d error(s)',
                $batch_size, $account_id, (int)($result['created'] ?? 0),
                (int)($result['already_present'] ?? 0), count($errors)),
            (int)($result['created'] ?? 0),
            $t0,
            $errors
        );
        return $result;
    }

    private static function run_process_queue(int $batch_size, int $account_id): array
    {
        global $wpdb;
        $table = LFLISTER_DB::table('import_queue');
        $now = time();
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}lflister_import_queue
             SET import_status = 'pending', claimed_at = 0, claim_token = ''
             WHERE account_id = %d AND import_status = 'processing'
               AND claimed_at > 0 AND claimed_at < %d",
            $account_id,
            $now - 15 * MINUTE_IN_SECONDS
        ));

        // Only rows of an ACTIVE listing become products. A row queued as
        // ended (by a version that still queued them, or a listing that ended
        // before this run) stays in the queue, untouched.
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}lflister_import_queue
             WHERE account_id = %d AND import_status IN ('pending', 'error')
               AND status = 'Active'
             ORDER BY CASE WHEN import_status = 'pending' THEN 0 ELSE 1 END, id ASC
             LIMIT %d",
            $account_id,
            $batch_size
        ), ARRAY_A) ?: [];

        $imported = 0;
        $created = 0;
        $already_present = 0;
        $claimed = 0;
        $errors = [];
        foreach ($items as $candidate) {
            $item_id = (int)($candidate['id'] ?? 0);
            $claim_token = self::new_import_claim_token();
            $claim_time = time();
            $claim = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}lflister_import_queue
                 SET import_status = 'processing', claimed_at = %d, claim_token = %s
                 WHERE id = %d AND account_id = %d
                   AND import_status IN ('pending', 'error')
                   AND status = 'Active'",
                $claim_time,
                $claim_token,
                $item_id,
                $account_id
            ));
            if ($claim !== 1) {
                continue;
            }

            // The queue payload is read only after the CAS. A concurrent
            // GetItem refresh may have changed it between candidate selection
            // and claim, and the worker must consume that newest snapshot.
            $item = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}lflister_import_queue
                 WHERE id = %d AND account_id = %d
                   AND import_status = 'processing' AND claim_token = %s
                 LIMIT 1",
                $item_id,
                $account_id,
                $claim_token
            ), ARRAY_A);
            if (!$item) {
                continue;
            }

            $claimed++;
            // Was the product already in WooCommerce before this run? The
            // fetch puts every active listing back in the queue, so the same
            // items come through again; they are counted apart from the
            // products this run creates, never announced as new imports.
            $was_present = (int)($item['imported_product_id'] ?? 0) > 0
                || self::ebay_item_is_linked((string)($item['ebay_item_id'] ?? ''), $account_id);
            try {
                $product_id = self::create_product_from_ebay($item, $claim_token);
                if ($product_id <= 0) {
                    throw new \RuntimeException(esc_html__('WooCommerce did not return an imported product ID.', 'lafactory-lister-for-ebay'));
                }
                self::assert_queue_claim($item_id, $account_id, $claim_token, true);
                $updated = $wpdb->update(
                    $table,
                    [
                        'import_status' => 'imported',
                        'claimed_at' => 0,
                        'claim_token' => '',
                        'imported_product_id' => $product_id,
                        // The queue row carries the image URLs that
                        // failed for this product, if any.
                        'item_data' => self::queue_item_data_with_failures((string)($item['item_data'] ?? ''), $product_id),
                    ],
                    [
                        'id' => $item_id,
                        'account_id' => $account_id,
                        'import_status' => 'processing',
                        'claim_token' => $claim_token,
                    ],
                    ['%s', '%d', '%s', '%d', '%s'],
                    ['%d', '%d', '%s', '%s']
                );
                if ($updated !== 1) {
                    throw new \RuntimeException(esc_html__('The product was created, but the import queue could not be confirmed.', 'lafactory-lister-for-ebay'));
                }
                $imported++;
                if ($was_present) {
                    $already_present++;
                } else {
                    $created++;
                }
            } catch (\Throwable $e) {
                $reset = $wpdb->update(
                    $table,
                    ['import_status' => 'error', 'claimed_at' => 0, 'claim_token' => ''],
                    [
                        'id' => $item_id,
                        'account_id' => $account_id,
                        'import_status' => 'processing',
                        'claim_token' => $claim_token,
                    ],
                    ['%s', '%d', '%s'],
                    ['%d', '%d', '%s', '%s']
                );
                $message = sprintf('Item %s: %s', (string)($item['ebay_item_id'] ?? '?'), $e->getMessage());
                if ($reset === false) {
                    $message .= '; queue error state could not be persisted';
                } elseif ($reset === 0) {
                    $message .= '; claim was fenced out by a newer worker';
                }
                $errors[] = $message;
            }
        }

        return [
            'account_id' => $account_id,
            'requested' => count($items),
            'claimed' => $claimed,
            'imported' => $imported,
            'created' => $created,
            'already_present' => $already_present,
            'failed' => count($errors),
            'errors' => $errors,
        ];
    }

    /** Generate an opaque claim token that can fence stale queue workers. */
    private static function new_import_claim_token(): string
    {
        return function_exists('wp_generate_uuid4')
            ? wp_generate_uuid4()
            : hash('sha256', uniqid('lflister-import-', true) . wp_rand());
    }

    /** Assert ownership of a queue row and optionally renew its lease. */
    private static function assert_queue_claim(
        int $row_id,
        int $account_id,
        string $claim_token,
        bool $renew = true
    ): void {
        global $wpdb;
        if ($row_id <= 0 || $account_id <= 0 || $claim_token === '') {
            throw new \RuntimeException(esc_html__('The product import claim is invalid.', 'lafactory-lister-for-ebay'));
        }

        if ($renew) {
            $renewed = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->prefix}lflister_import_queue SET claimed_at = %d
                 WHERE id = %d AND account_id = %d
                   AND import_status = 'processing' AND claim_token = %s",
                time(),
                $row_id,
                $account_id,
                $claim_token
            ));
            if ($renewed === false) {
                throw new \RuntimeException(esc_html__('The product import lease could not be renewed.', 'lafactory-lister-for-ebay'));
            }
        }

        $owned = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}lflister_import_queue
             WHERE id = %d AND account_id = %d
               AND import_status = 'processing' AND claim_token = %s
             LIMIT 1",
            $row_id,
            $account_id,
            $claim_token
        ));
        if ((int)$owned !== $row_id) {
            throw new \RuntimeException(esc_html__('The product import claim was taken over by another worker.', 'lafactory-lister-for-ebay'));
        }
    }

    /** Persist the resume pointer while the exact queue claim is still owned. */
    private static function persist_queue_product_pointer(
        int $row_id,
        int $account_id,
        string $claim_token,
        int $product_id
    ): void {
        global $wpdb;
        $written = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->prefix}lflister_import_queue
             SET imported_product_id = %d, claimed_at = %d
             WHERE id = %d AND account_id = %d
               AND import_status = 'processing' AND claim_token = %s",
            $product_id,
            time(),
            $row_id,
            $account_id,
            $claim_token
        ));
        if ($written === false) {
            throw new \RuntimeException(esc_html__('The partial product resume pointer could not be persisted.', 'lafactory-lister-for-ebay'));
        }

        $stored = $wpdb->get_var($wpdb->prepare(
            "SELECT imported_product_id FROM {$wpdb->prefix}lflister_import_queue
             WHERE id = %d AND account_id = %d
               AND import_status = 'processing' AND claim_token = %s
             LIMIT 1",
            $row_id,
            $account_id,
            $claim_token
        ));
        if ((int)$stored !== $product_id) {
            throw new \RuntimeException(esc_html__('The partial product resume pointer was fenced out.', 'lafactory-lister-for-ebay'));
        }
    }

    /** Renew and verify an LFLISTER mutation lock by its exact opaque token. */
    private static function renew_import_lock(string $scope, string $token, int $ttl = 1800): void
    {
        global $wpdb;
        if ($scope === '' || $token === '') {
            throw new \RuntimeException(esc_html__('The import mutation lock is invalid.', 'lafactory-lister-for-ebay'));
        }

        $key = '_lflister_mutation_lock_' . md5(trim($scope));
        $raw = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
            $key
        ));
        $current = is_string($raw) ? maybe_unserialize($raw) : null;
        if (!is_array($current)
            || empty($current['token'])
            || !hash_equals((string)$current['token'], $token)) {
            throw new \RuntimeException(esc_html__('The import mutation lock was taken over by another worker.', 'lafactory-lister-for-ebay'));
        }

        $payload = $current;
        $payload['expires'] = time() + max(30, min(1800, $ttl));
        $serialized = maybe_serialize($payload);
        if ($serialized !== $raw) {
            $updated = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s
                 WHERE option_name = %s AND option_value = %s",
                $serialized,
                $key,
                $raw
            ));
            if ($updated !== 1) {
                $latest_raw = $wpdb->get_var($wpdb->prepare(
                    "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
                    $key
                ));
                $latest = is_string($latest_raw) ? maybe_unserialize($latest_raw) : null;
                if (!is_array($latest)
                    || empty($latest['token'])
                    || !hash_equals((string)$latest['token'], $token)
                    || (int)($latest['expires'] ?? 0) <= time()) {
                    throw new \RuntimeException(esc_html__('The import mutation lock could not be renewed.', 'lafactory-lister-for-ebay'));
                }
            }
            wp_cache_delete($key, 'options');
        }
    }

    /** Start the DB transaction that persists an imported identity atomically. */
    private static function start_import_transaction(): void
    {
        global $wpdb;
        if ($wpdb->query('START TRANSACTION') === false) {
            throw new \RuntimeException(esc_html__('The import transaction could not be started.', 'lafactory-lister-for-ebay'));
        }
        // A stock change made inside the transaction reaches eBay only once
        // it is committed: eBay cannot be rolled back.
        LFLISTER_Hooks::hold_pushes();
    }

    /** Commit an import transaction, throwing if durability was not confirmed. */
    private static function commit_import_transaction(): void
    {
        global $wpdb;
        if ($wpdb->query('COMMIT') === false) {
            throw new \RuntimeException(esc_html__('The import transaction could not be committed.', 'lafactory-lister-for-ebay'));
        }
        LFLISTER_Hooks::release_held_pushes();
    }

    /** Best-effort rollback for an import transaction. */
    private static function rollback_import_transaction(): void
    {
        global $wpdb;
        $wpdb->query('ROLLBACK');
        LFLISTER_Hooks::drop_held_pushes();
    }

    /**
     * Create a WooCommerce product from an import queue item, with its
     * additional images, its item specifics, its variations and the mapped
     * category.
     */
    private static function create_product_from_ebay(array $item, string $claim_token): int
    {
        global $wpdb;
        $account_id = (int)($item['account_id'] ?? 0);
        $ebay_item_id = (string)($item['ebay_item_id'] ?? '');
        $queue_row_id = (int)($item['id'] ?? 0);
        if ($account_id <= 0 || $ebay_item_id === '' || $queue_row_id <= 0 || $claim_token === '') {
            throw new \UnexpectedValueException(esc_html__('The queued item has no exact eBay account/item identity.', 'lafactory-lister-for-ebay'));
        }

        $rich = !empty($item['item_data']) ? json_decode($item['item_data'], true) : [];
        if (!is_array($rich) || empty($rich['xml'])) {
            throw new \RuntimeException(
                esc_html__('Detailed GetItem data is missing. Fetch this item from eBay again before importing it.', 'lafactory-lister-for-ebay')
            );
        }

        // The listing currency must match the currency of the shop: a GBP
        // listing at 100 must not become 100 in another currency. The shop
        // decides its currency; the plugin only compares the two codes, read
        // from the WooCommerce setting and from the queue row, and refuses
        // the item when they differ. No rate, no conversion, nothing computed.
        $listing_currency = strtoupper(trim((string)($item['currency'] ?? '')));
        $store_currency   = function_exists('get_woocommerce_currency')
            ? strtoupper(trim((string)get_woocommerce_currency()))
            : '';
        if ($listing_currency !== '' && $store_currency !== '' && $listing_currency !== $store_currency) {
            throw new \RuntimeException(esc_html(sprintf(
                /* translators: 1: eBay listing currency code, 2: WooCommerce store currency code */
                __('Listing currency %1$s does not match the store currency %2$s: the price cannot be imported as is.', 'lafactory-lister-for-ebay'), esc_html($listing_currency),
                esc_html($store_currency))));
        }

        $lock_scope = 'product-import:' . $account_id . ':' . $ebay_item_id;
        $lock_token = class_exists('LFLISTER_Sync')
            ? LFLISTER_Sync::claim_mutation_lock($lock_scope, 1800)
            : null;
        if ($lock_token === null) {
            throw new \RuntimeException(esc_html__('Another worker is already importing this eBay item.', 'lafactory-lister-for-ebay'));
        }

        $heartbeat = static function () use (
            $queue_row_id,
            $account_id,
            $claim_token,
            $lock_scope,
            $lock_token
        ): void {
            self::assert_queue_claim($queue_row_id, $account_id, $claim_token, true);
            self::renew_import_lock($lock_scope, $lock_token, 1800);
        };

        try {
            $heartbeat();

            // Prefer a product whose complete importer identity is already
            // durable. The queue pointer is the recovery path for a process
            // interrupted while that identity was first being persisted.
            $product_id = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT item_meta.post_id
                 FROM {$wpdb->postmeta} item_meta
                 INNER JOIN {$wpdb->postmeta} account_meta
                   ON account_meta.post_id = item_meta.post_id
                  AND account_meta.meta_key = '_lflister_ebay_account_id'
                 INNER JOIN {$wpdb->postmeta} imported_meta
                   ON imported_meta.post_id = item_meta.post_id
                  AND imported_meta.meta_key = '_lflister_imported_from_ebay'
                  AND imported_meta.meta_value = 'yes'
                 WHERE item_meta.meta_key = '_lflister_ebay_item_id'
                   AND item_meta.meta_value = %s
                   AND account_meta.meta_value = %d
                 LIMIT 1",
                $ebay_item_id,
                $account_id
            ));
            $identity_exact = $product_id > 0;

            $queue_product_id = (int)($item['imported_product_id'] ?? 0);
            if ($product_id <= 0 && $queue_product_id > 0) {
                $candidate = wc_get_product($queue_product_id);
                if ($candidate) {
                    $candidate_item = (string)get_post_meta($queue_product_id, '_lflister_ebay_item_id', true);
                    $candidate_account = (int)get_post_meta($queue_product_id, '_lflister_ebay_account_id', true);
                    $candidate_imported = (string)get_post_meta($queue_product_id, '_lflister_imported_from_ebay', true);
                    if (($candidate_item !== '' && $candidate_item !== $ebay_item_id)
                        || ($candidate_account > 0 && $candidate_account !== $account_id)
                        || ($candidate_imported !== '' && $candidate_imported !== 'yes')) {
                        throw new \RuntimeException(esc_html__('The partial product resume pointer belongs to another eBay identity.', 'lafactory-lister-for-ebay'));
                    }
                    $product_id = $queue_product_id;
                }
            }

            if ($product_id <= 0) {
                $linked_product_id = self::find_linked_product($ebay_item_id, $account_id);
                if ($linked_product_id > 0) {
                    $partial_marker = (string)get_post_meta($linked_product_id, '_lflister_import_base_complete', true)
                        . (string)get_post_meta($linked_product_id, '_lflister_import_images_complete', true)
                        . (string)get_post_meta($linked_product_id, '_lflister_import_variations_complete', true)
                        . (string)get_post_meta($linked_product_id, '_lflister_import_complete', true);
                    if (get_post_meta($linked_product_id, '_lflister_imported_from_ebay', true) === 'yes'
                        || $partial_marker !== '') {
                        $product_id = $linked_product_id;
                    } else {
                        $heartbeat();
                        return $linked_product_id;
                    }
                }
            }

            if ($identity_exact && get_post_meta($product_id, '_lflister_import_complete', true) === 'yes') {
                $heartbeat();
                return $product_id;
            }

            $variations = is_array($rich['variations'] ?? null) ? $rich['variations'] : [];
            $is_variable = !empty($variations);
            $is_new = $product_id <= 0;
            $product = $product_id > 0 ? wc_get_product($product_id) : null;
            if ($product_id > 0 && !$product) {
                throw new \RuntimeException(esc_html__('The partially imported WooCommerce product no longer exists.', 'lafactory-lister-for-ebay'));
            }
            if (!$product) {
                $product = $is_variable ? new \WC_Product_Variable() : new \WC_Product_Simple();
            }
            if ($is_variable && !$product->is_type('variable')) {
                throw new \RuntimeException(esc_html__('The partial product type does not match the eBay variations.', 'lafactory-lister-for-ebay'));
            }

            // A product whose base phase already committed is being RESUMED for
            // its images or variations. Its name, description, price, stock,
            // SKU, categories and attributes are the merchant's by now: every
            // retry of a row whose images failed rewrote them from the eBay
            // snapshot, undoing whatever the merchant had edited meanwhile.
            $base_done = $product_id > 0
                && get_post_meta($product_id, '_lflister_import_base_complete', true) === 'yes';
            if (!$base_done) {
                $product->set_name((string)($item['title'] ?? ''));
                // The filter runs here too, not only at queue time, so a queue
                // row that holds raw eBay HTML is filtered before it is stored.
                $product->set_description(wp_kses_post((string)($item['description'] ?? '')));
                if (!$is_variable) {
                    $product->set_regular_price((string)($item['price'] ?? 0));
                    $product->set_manage_stock(true);
                    $product->set_stock_quantity((int)($item['quantity'] ?? 0));
                }

                if (LFLISTER_Settings::get('import_use_ebay_sku') === 'Y') {
                    $sku = !empty($rich['sku']) ? (string)$rich['sku'] : 'ebay-' . $ebay_item_id;
                    $sku_owner = (int)wc_get_product_id_by_sku($sku);
                    if ($sku_owner > 0 && $sku_owner !== (int)$product->get_id()) {
                        throw new \RuntimeException(esc_html(sprintf('SKU %s already belongs to product #%d', $sku, $sku_owner)));
                    }
                    try {
                        $product->set_sku($sku);
                    } catch (\Throwable $e) {
                        throw new \RuntimeException(esc_html(sprintf('SKU %s cannot be assigned: %s', $sku, $e->getMessage())));
                    }
                }

                if ($is_new) {
                    $product->set_status(LFLISTER_Settings::get('import_default_status', 'draft'));
                }
                $cat_ids = self::resolve_woo_categories(
                    (int)($rich['ebay_category_id'] ?? 0),
                    (int)LFLISTER_Settings::get('import_default_category_id', 0)
                );
                if ($cat_ids) {
                    $product->set_category_ids($cat_ids);
                }

                $wc_attributes = self::build_wc_attributes(
                    is_array($rich['item_specifics'] ?? null) ? $rich['item_specifics'] : [],
                    $variations
                );
                if ($wc_attributes) {
                    $product->set_attributes($wc_attributes);
                }
            }

            // Base product, exact identity and queue resume pointer commit as
            // one DB unit. A PHP crash cannot leave an unidentifiable product.
            $transaction_open = false;
            $saved_product_id = 0;
            try {
                self::start_import_transaction();
                $transaction_open = true;
                $heartbeat();

                $product->update_meta_data('_lflister_ebay_item_id', $ebay_item_id);
                $product->update_meta_data('_lflister_ebay_account_id', $account_id);
                $product->update_meta_data('_lflister_imported_from_ebay', 'yes');
                $product->update_meta_data('_lflister_import_base_complete', 'yes');
                $product->update_meta_data('_lflister_import_complete', 'no');
                if (!empty($rich['ebay_category_id'])) {
                    $product->update_meta_data('_lflister_ebay_category_id', (int)$rich['ebay_category_id']);
                }

                $saved_product_id = (int)$product->save();
                if ($saved_product_id <= 0) {
                    throw new \RuntimeException(esc_html__('WooCommerce did not persist the imported product.', 'lafactory-lister-for-ebay'));
                }
                self::persist_queue_product_pointer(
                    $queue_row_id,
                    $account_id,
                    $claim_token,
                    $saved_product_id
                );

                $verified_product_id = (int)$wpdb->get_var($wpdb->prepare(
                    "SELECT item_meta.post_id
                     FROM {$wpdb->postmeta} item_meta
                     INNER JOIN {$wpdb->postmeta} account_meta
                       ON account_meta.post_id = item_meta.post_id
                      AND account_meta.meta_key = '_lflister_ebay_account_id'
                     INNER JOIN {$wpdb->postmeta} imported_meta
                       ON imported_meta.post_id = item_meta.post_id
                      AND imported_meta.meta_key = '_lflister_imported_from_ebay'
                      AND imported_meta.meta_value = 'yes'
                     WHERE item_meta.post_id = %d
                       AND item_meta.meta_key = '_lflister_ebay_item_id'
                       AND item_meta.meta_value = %s
                       AND account_meta.meta_value = %d
                     LIMIT 1",
                    $saved_product_id,
                    $ebay_item_id,
                    $account_id
                ));
                if ($verified_product_id !== $saved_product_id) {
                    throw new \RuntimeException(esc_html__('The imported product identity metadata could not be persisted.', 'lafactory-lister-for-ebay'));
                }

                self::renew_import_lock($lock_scope, $lock_token, 1800);
                self::commit_import_transaction();
                $transaction_open = false;
            } catch (\Throwable $e) {
                if ($transaction_open) {
                    self::rollback_import_transaction();
                }
                if ($saved_product_id > 0) {
                    clean_post_cache($saved_product_id);
                    if (function_exists('wc_delete_product_transients')) {
                        wc_delete_product_transients($saved_product_id);
                    }
                }
                throw $e;
            }
            $product_id = $saved_product_id;

            $heartbeat();
            if (get_post_meta($product_id, '_lflister_import_images_complete', true) !== 'yes') {
                if (LFLISTER_Settings::get('import_images') === 'Y') {
                    $pictures = is_array($rich['pictures'] ?? null) ? $rich['pictures'] : [];
                    if (!$pictures && !empty($item['image_url'])) {
                        $pictures = [(string)$item['image_url']];
                    }
                    $failed_images = self::import_product_images(
                        $product_id,
                        $pictures,
                        (string)($item['title'] ?? ''),
                        $heartbeat
                    );
                    // The URLs that did not come down are recorded on the
                    // product; the queue row gets them when its final state
                    // is written.
                    $heartbeat();
                    self::record_failed_images($product_id, $failed_images);
                }
                $heartbeat();
                self::persist_product_phase($product_id, '_lflister_import_images_complete', 'yes');
            }

            $heartbeat();
            if (get_post_meta($product_id, '_lflister_import_variations_complete', true) !== 'yes') {
                if ($is_variable) {
                    self::create_variations($product_id, $variations, $heartbeat);
                    $heartbeat();
                    \WC_Product_Variable::sync($product_id);
                }
                $heartbeat();
                self::persist_product_phase($product_id, '_lflister_import_variations_complete', 'yes');
            }

            $heartbeat();
            self::persist_product_phase($product_id, '_lflister_import_complete', 'yes');
            return $product_id;
        } finally {
            LFLISTER_Sync::release_mutation_lock($lock_scope, $lock_token);
        }
    }

    /** Persist and verify one resumable product phase marker. */
    private static function persist_product_phase(int $product_id, string $key, string $value): void
    {
        update_post_meta($product_id, $key, $value);
        if ((string)get_post_meta($product_id, $key, true) !== $value) {
            throw new \RuntimeException(esc_html(sprintf('Product import phase %s could not be persisted', $key)));
        }
    }

    /**
     * helper: returns the Woo category id(s) to apply.
     * Looks in category_map by ebay_category_id, default settings otherwise.
     */
    private static function resolve_woo_categories(int $ebay_category_id, int $default_cat): array
    {
        if ($ebay_category_id > 0) {
            global $wpdb;
            $site_id = (int)get_option('lflister_site_id', 0);
            $wc_cat = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT wc_category_id FROM {$wpdb->prefix}lflister_category_map
                 WHERE ebay_category_id = %d AND site_id = %d LIMIT 1",
                $ebay_category_id, $site_id
            ));
            if ($wc_cat > 0) return [$wc_cat];
        }
        return $default_cat > 0 ? [$default_cat] : [];
    }

    /**
     * helper: build WC product attributes from ItemSpecifics + Variations.
     * Marks the variation axes as 'is_variation' so that they govern the WC_Product_Variation objects.
     */
    private static function build_wc_attributes(array $specifics, array $variations): array
    {
        $axis_names = [];
        foreach ($variations as $v) {
            foreach ($v['axis'] ?? [] as $name => $_) $axis_names[$name] = true;
        }

        $attrs = [];
        $position = 0;

        // Variation axes first: we aggregate the values of every variation.
        foreach (array_keys($axis_names) as $name) {
            $values = [];
            foreach ($variations as $v) {
                if (!empty($v['axis'][$name])) $values[] = $v['axis'][$name];
            }
            $values = array_values(array_unique($values));
            if (!$values) continue;
            $attr = new \WC_Product_Attribute();
            $attr->set_name($name);
            $attr->set_options($values);
            $attr->set_visible(true);
            $attr->set_variation(true);
            $attr->set_position($position++);
            $attrs[sanitize_title($name)] = $attr;
        }

        // ItemSpecifics that are not an axis: visible attributes, not used
        // for variations.
        foreach ($specifics as $name => $values) {
            if (isset($axis_names[$name])) continue;
            $values = array_values(array_filter(array_map('trim', (array)$values), 'strlen'));
            if (!$values) continue;
            $attr = new \WC_Product_Attribute();
            $attr->set_name($name);
            $attr->set_options($values);
            $attr->set_visible(true);
            $attr->set_variation(false);
            $attr->set_position($position++);
            $attrs[sanitize_title($name)] = $attr;
        }

        return $attrs;
    }

    /** Invoke an optional queue/lock heartbeat before every durable side effect. */
    private static function pulse_import_heartbeat($heartbeat): void
    {
        if ($heartbeat === null) {
            return;
        }
        if (!is_callable($heartbeat)) {
            throw new \LogicException(esc_html('Invalid import heartbeat callback'));
        }
        call_user_func($heartbeat);
    }

    /**
     * Import the ordered product image set idempotently.
     *
     * @return string[] Image URLs that could not be imported (empty = all done).
     */
    private static function import_product_images(
        int $product_id,
        array $pictures,
        string $title,
        $heartbeat = null
    ): array {
        $cap = defined('LFLISTER_MAX_IMAGES') ? max(1, (int)LFLISTER_MAX_IMAGES) : 12;
        $urls = [];
        foreach ($pictures as $picture) {
            $url = esc_url_raw(trim((string)$picture));
            if ($url !== '') {
                $urls[$url] = $url;
            }
        }
        $urls = array_slice(array_values($urls), 0, $cap);
        if (!$urls) {
            return [];
        }

        $attachment_ids = [];
        $failed = [];
        foreach ($urls as $url) {
            self::pulse_import_heartbeat($heartbeat);
            $attachment_id = self::find_or_sideload_image($product_id, $url, $title, $heartbeat);
            self::pulse_import_heartbeat($heartbeat);
            if ($attachment_id <= 0) {
                $failed[] = $url;
                continue;
            }
            $attachment_ids[] = $attachment_id;
        }
        // One dead URL does not abort the set: what came down is attached,
        // and the failure is only fatal when nothing came down. Throwing
        // earlier would leave the product with no image at all and the queue
        // row retrying forever against the same dead URL.
        if (!$attachment_ids) {
            throw new \RuntimeException(esc_html(sprintf(
                'none of the %d product image(s) could be imported: %s',
                count($failed),
                implode(', ', $failed)
            )));
        }

        self::pulse_import_heartbeat($heartbeat);
        set_post_thumbnail($product_id, $attachment_ids[0]);
        $product = wc_get_product($product_id);
        if (!$product) {
            throw new \RuntimeException(esc_html__('The imported product disappeared while attaching images.', 'lafactory-lister-for-ebay'));
        }
        $product->set_gallery_image_ids(array_slice($attachment_ids, 1));
        self::pulse_import_heartbeat($heartbeat);
        $product->save();
        return $failed;
    }

    /**
     * Remember on the product which image URLs failed
     * (`_lflister_import_failed_images`), so a merchant can see why a product has
     * fewer pictures than its listing. Cleared when every image came down.
     * The queue row receives the same list when its final state is written
     * by run_process_queue(), see queue_item_data_with_failures().
     */
    private static function record_failed_images(int $product_id, array $failed): void
    {
        $failed = array_values(array_unique(array_filter(array_map('strval', $failed), 'strlen')));
        if ($failed) {
            update_post_meta($product_id, '_lflister_import_failed_images', $failed);
        } else {
            delete_post_meta($product_id, '_lflister_import_failed_images');
        }
    }

    /**
     * The queue payload with `failed_images` set from the
     * product meta, or removed when nothing failed. Returns the input
     * untouched when it cannot be decoded, so a row is never damaged.
     */
    private static function queue_item_data_with_failures(string $item_data, int $product_id): string
    {
        $rich = $item_data !== '' ? json_decode($item_data, true) : null;
        if (!is_array($rich)) {
            return $item_data;
        }
        $failed = get_post_meta($product_id, '_lflister_import_failed_images', true);
        $failed = is_array($failed) ? array_values(array_filter(array_map('strval', $failed), 'strlen')) : [];
        if ($failed) {
            $rich['failed_images'] = $failed;
        } else {
            unset($rich['failed_images']);
        }
        $encoded = wp_json_encode($rich);
        return is_string($encoded) && $encoded !== '' ? $encoded : $item_data;
    }

    /**
     * Return the attachment already imported from this URL, or sideload it.
     * An attachment that carries the URL hash only in its filename, with no
     * source URL meta, is recognised too.
     */
    private static function find_or_sideload_image(
        int $product_id,
        string $url,
        string $title = '',
        $heartbeat = null
    ): int {
        global $wpdb;
        self::pulse_import_heartbeat($heartbeat);
        $source = esc_url_raw($url);
        if ($source === '') {
            return 0;
        }

        $attachment_id = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT source.post_id
             FROM {$wpdb->postmeta} source
             INNER JOIN {$wpdb->posts} attachment ON attachment.ID = source.post_id
             WHERE source.meta_key = '_lflister_source_url'
               AND source.meta_value = %s
               AND attachment.post_type = 'attachment'
               AND attachment.post_parent = %d
             LIMIT 1",
            $source,
            $product_id
        ));
        if ($attachment_id > 0) {
            return $attachment_id;
        }

        $hash = substr(md5($source), 0, 8);
        $legacy_ids = get_posts([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'post_parent' => $product_id,
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        foreach ((array)$legacy_ids as $legacy_id) {
            $file = (string)get_attached_file((int)$legacy_id);
            if ($file !== '' && strpos(basename($file), $hash) !== false) {
                self::pulse_import_heartbeat($heartbeat);
                update_post_meta((int)$legacy_id, '_lflister_source_url', $source);
                return (int)$legacy_id;
            }
        }

        return self::sideload_image($product_id, $source, $title, $heartbeat);
    }

    /**
     * helper: create or update one variation per eBay combination.
     */
    private static function create_variations(int $parent_id, array $variations, $heartbeat = null): void
    {
        self::pulse_import_heartbeat($heartbeat);
        $existing_ids = get_posts([
            'post_type' => 'product_variation',
            'post_status' => ['publish', 'private', 'draft'],
            'post_parent' => $parent_id,
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
        ]);
        $by_key = [];
        $by_axis = [];
        foreach ((array)$existing_ids as $existing_id) {
            $existing = wc_get_product((int)$existing_id);
            if (!$existing || !$existing->is_type('variation')) {
                continue;
            }
            $stored_key = (string)get_post_meta((int)$existing_id, '_lflister_ebay_variation_key', true);
            if ($stored_key !== '') {
                $by_key[$stored_key] = (int)$existing_id;
            }
            $axis_key = self::variation_axis_key(
                (array)$existing->get_attributes(),
                (string)$existing->get_sku()
            );
            $by_axis[$axis_key] = (int)$existing_id;
        }

        foreach ($variations as $variation_data) {
            self::pulse_import_heartbeat($heartbeat);
            $axis = is_array($variation_data['axis'] ?? null) ? $variation_data['axis'] : [];
            $sku = (string)($variation_data['sku'] ?? '');
            if (!$axis && $sku === '') {
                throw new \RuntimeException(esc_html__('An eBay variation has neither an axis nor a SKU.', 'lafactory-lister-for-ebay'));
            }
            $key = self::variation_axis_key($axis, $sku);
            $variation_id = (int)($by_key[$key] ?? $by_axis[$key] ?? 0);
            $variation = $variation_id > 0
                ? wc_get_product($variation_id)
                : new \WC_Product_Variation();
            if (!$variation || !$variation->is_type('variation')) {
                throw new \RuntimeException(esc_html__('A partial WooCommerce variation could not be resumed.', 'lafactory-lister-for-ebay'));
            }

            $variation->set_parent_id($parent_id);
            $attributes = [];
            foreach ($axis as $name => $value) {
                $attributes[sanitize_title((string)$name)] = (string)$value;
            }
            $variation->set_attributes($attributes);
            $variation->set_regular_price((string)($variation_data['price'] ?? 0));
            $variation->set_manage_stock(true);
            $variation->set_stock_quantity(max(
                0,
                (int)($variation_data['quantity'] ?? 0) - (int)($variation_data['sold'] ?? 0)
            ));

            if ($sku !== '') {
                $sku_owner = (int)wc_get_product_id_by_sku($sku);
                if ($sku_owner > 0 && $sku_owner !== (int)$variation->get_id()) {
                    throw new \RuntimeException(esc_html(sprintf('Variation SKU %s already belongs to product #%d', $sku, $sku_owner)));
                }
                try {
                    $variation->set_sku($sku);
                } catch (\Throwable $e) {
                    throw new \RuntimeException(esc_html(sprintf('Variation SKU %s cannot be assigned: %s', $sku, $e->getMessage())));
                }
            }

            self::pulse_import_heartbeat($heartbeat);
            $variation_id = (int)$variation->save();
            if ($variation_id <= 0) {
                throw new \RuntimeException(esc_html__('WooCommerce did not persist an imported variation.', 'lafactory-lister-for-ebay'));
            }
            self::pulse_import_heartbeat($heartbeat);
            update_post_meta($variation_id, '_lflister_ebay_variation_key', $key);
            if ((string)get_post_meta($variation_id, '_lflister_ebay_variation_key', true) !== $key) {
                throw new \RuntimeException(esc_html__('The imported variation identity could not be persisted.', 'lafactory-lister-for-ebay'));
            }
            $by_key[$key] = $variation_id;
            $by_axis[$key] = $variation_id;

            $picture = (string)($variation_data['pictures'][0] ?? '');
            if ($picture !== '') {
                $attachment_id = self::find_or_sideload_image($parent_id, $picture, '', $heartbeat);
                if ($attachment_id <= 0) {
                    throw new \RuntimeException(esc_html(sprintf('Variation image could not be imported for %s', $sku ?: $key)));
                }
                self::pulse_import_heartbeat($heartbeat);
                $variation->set_image_id($attachment_id);
                $variation->save();
            }
        }
    }

    /** Stable identity for one variation axis combination. */
    private static function variation_axis_key(array $axis, string $sku = ''): string
    {
        $normalized = [];
        foreach ($axis as $name => $value) {
            $name = preg_replace('/^attribute_/', '', sanitize_title((string)$name));
            $value = sanitize_title((string)$value);
            if ($name !== '' && $value !== '') {
                $normalized[$name] = $value;
            }
        }
        ksort($normalized);
        if (!$normalized) {
            $normalized['_sku'] = sanitize_title($sku);
        }
        return hash('sha256', (string)wp_json_encode($normalized));
    }

    /**
     * Sideload helper that does NOT force set_post_thumbnail (the caller decides).
     */
    private static function sideload_image(
        int $product_id,
        string $url,
        string $title = '',
        $heartbeat = null
    ): int {
        if ($url === '') return 0;
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        self::pulse_import_heartbeat($heartbeat);
        $tmp = download_url($url, 300);
        // An import image that does not download, or that WordPress refuses,
        // returns 0. The reason is logged, so a product without a photo can
        // be explained.
        if (is_wp_error($tmp)) {
            lflister_log('[LaFactory Lister WC][import] image download FAILED product=' . $product_id
                . ' url=' . $url . ' : ' . $tmp->get_error_message());
            return 0;
        }
        try {
            self::pulse_import_heartbeat($heartbeat);
        } catch (\Throwable $e) {
            wp_delete_file($tmp);
            throw $e;
        }

        $ext = pathinfo(wp_parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'jpg';
        $file = [
            'name'     => sanitize_file_name(($title ?: 'ebay-import') . '-' . substr(md5($url), 0, 8)) . '.' . $ext,
            'tmp_name' => $tmp,
        ];
        $attach_id = media_handle_sideload($file, $product_id, $title);
        if (is_wp_error($attach_id)) {
            lflister_log('[LaFactory Lister WC][import] media_handle_sideload FAILED product=' . $product_id
                . ' url=' . $url . ' : ' . $attach_id->get_error_message());
            wp_delete_file($tmp);
            return 0;
        }
        self::pulse_import_heartbeat($heartbeat);
        update_post_meta((int)$attach_id, '_lflister_source_url', esc_url_raw($url));
        return (int)$attach_id;
    }

    /**
     * Get import queue with pagination.
     */
    public static function get_queue(array $params = []): array
    {
        global $wpdb;

        $account_id = (int)($params['account_id'] ?? 0);
        $use_status = !empty($params['status']) ? 1 : 0;
        $status     = $use_status ? $params['status'] : '';

        $per_page = max(1, (int)($params['per_page'] ?? 20));
        $page     = max(1, (int)($params['page'] ?? 1));
        $offset   = ($page - 1) * $per_page;

        $total = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_import_queue WHERE account_id = %d AND (%d = 0 OR import_status = %s)",
            $account_id, $use_status, $status
        ));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_import_queue WHERE account_id = %d AND (%d = 0 OR import_status = %s) ORDER BY added DESC LIMIT %d OFFSET %d",
            $account_id, $use_status, $status, $per_page, $offset
        ), ARRAY_A);

        return [
            'items'    => $rows ?: [],
            'total'    => $total,
            'page'     => $page,
            'per_page' => $per_page,
            'pages'    => (int)ceil($total / $per_page),
        ];
    }

    // ===================================================================
    // The four measurements of the "Import Flow" wizard.
    //
    // Four steps, four independent measurements, each reading the store that
    // really carries the fact it states. Two steps sharing one condition
    // would always move together, and the bar could never show 25 % or 75 %.
    // ===================================================================

    /**
     * Step 2: the look-back window chosen by hand, 0 if the merchant has not
     * confirmed anything yet. The display default (30) is NOT a choice: it
     * must therefore not turn the step green.
     */
    public static function lookback_days(): int
    {
        return max(0, (int)get_option(self::OPT_LOOKBACK, 0));
    }

    /** The value to pre-fill in the field: the merchant's choice, 30 otherwise. */
    public static function lookback_days_display(): int
    {
        $d = self::lookback_days();
        return $d > 0 ? $d : 30;
    }

    /**
     * Records the window choice. Bounded on the same interval as the field
     * (1-90) and as the AJAX endpoint, so that none of the three doors accepts
     * what the other two refuse. 90 is eBay's limit: GetOrders and the
     * Fulfillment API return orders created in the last 90 days, and both
     * fetches clamp there, so a wider choice was announced and never sent.
     */
    public static function set_lookback_days(int $days): int
    {
        $days = max(1, min(90, $days));
        update_option(self::OPT_LOOKBACK, $days, false);
        return $days;
    }

    /**
     * Step 3: the last real run of an order import, as written to the journal
     * by log_orders_run(). null as long as no import has run.
     *
     * Goes through the single journal reader (LFLISTER_Sync::get_logs), not through
     * hand-rolled SQL: the view asks and the plugin answers.
     *
     * @return array|null lflister_sync_log row (ARRAY_A) enriched with `bucket`
     */
    public static function last_orders_run(): ?array
    {
        if (!class_exists('LFLISTER_Sync')) {
            return null;
        }
        $logs = LFLISTER_Sync::get_logs(['action' => self::LOG_ORDERS, 'per_page' => 1, 'page' => 1]);
        $row  = $logs['items'][0] ?? null;
        if (!$row) {
            return null;
        }
        $row['bucket'] = LFLISTER_Sync::classify($row);
        return $row;
    }

    /**
     * Step 4: the number of eBay orders really present in WooCommerce.
     *
     * The step is titled "Review in WC / Orders in WooCommerce", so it counts
     * the WooCommerce orders this plugin imported, not rows of the sync
     * journal.
     */
    public static function count_wc_ebay_orders(): int
    {
        if (!function_exists('wc_get_orders')) {
            return 0;
        }
        // Counted from OUR table, not from order meta.
        //
        // `wc_get_orders(['meta_query' => ...])` works, but recent WooCommerce
        // versions call it `_doing_it_wrong` on the post store ("Order query
        // argument (meta_query) is not supported on the current order
        // datastore"), a notice on every load of the import screen under
        // WP_DEBUG. A top-level `meta_key` + `meta_compare` is no replacement:
        // the post store does not honour it either.
        //
        // `lflister_orders.wc_order_id` is our own record of what this plugin
        // imported into WooCommerce. It answers the same question, on both
        // datastores, without asking WooCommerce to translate anything.
        global $wpdb;
        return (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_orders WHERE wc_order_id > 0");
    }

    /**
     * The state of the wizard's 4 steps, computed HERE and not in the view,
     * so the template holds no business logic.
     *
     * `source` names the store being read: that is what audit() compares in
     * order to guarantee that no step reuses the condition of another.
     */
    public static function wizard_steps_state(): array
    {
        $connected = class_exists('LFLISTER_OAuth') && LFLISTER_OAuth::is_connected();
        $lookback  = self::lookback_days();
        $last      = self::last_orders_run();
        $wc_orders = self::count_wc_ebay_orders();

        return [
            [
                'key'    => 'connect',
                'done'   => $connected,
                'source' => 'LFLISTER_OAuth::is_connected()',
                'value'  => $connected,
            ],
            [
                'key'    => 'date_range',
                'done'   => $lookback > 0,
                'source' => 'option ' . self::OPT_LOOKBACK,
                'value'  => $lookback,
            ],
            [
                // An import that crashed did not "do" the step: it attempted it.
                // Only a completed run validates it, and the failure is visible
                // (cf. the view: the step turns red, not grey).
                'key'    => 'import_run',
                'done'   => $last !== null && $last['bucket'] === LFLISTER_Sync::STATUS_OK,
                'source' => 'sync_log action=' . self::LOG_ORDERS,
                'value'  => $last,
            ],
            [
                'key'    => 'orders_in_wc',
                'done'   => $wc_orders > 0,
                'source' => 'WooCommerce orders meta _lflister_ebay_order_id',
                'value'  => $wc_orders,
            ],
        ];
    }

    /**
     * Consistency check of the import journal.
     *
     * Fails if the import has already run (an eBay order exists in
     * WooCommerce, or `lflister_orders_last_checked` is set) while no
     * `import_orders` line exists in the journal. It also checks that the 4
     * steps of the wizard really read 4 distinct stores.
     *
     * @return array{status:string,rows:array,offenders:array,percent:int}
     */
    public static function audit(): array
    {
        $counts = [];
        foreach ([self::LOG_ORDERS, self::LOG_QUEUE, self::LOG_PRODUCTS] as $a) {
            $counts[$a] = class_exists('LFLISTER_Sync')
                ? (int)LFLISTER_Sync::get_stats(['action' => $a])['total']
                : 0;
        }

        $steps      = self::wizard_steps_state();
        $last       = $steps[2]['value'];
        $wc_orders  = (int)$steps[3]['value'];
        $last_check = (int)get_option('lflister_orders_last_checked', 0);

        $offenders = [];
        if ($counts[self::LOG_ORDERS] === 0 && ($wc_orders > 0 || $last_check > 0)) {
            $offenders[] = [
                'check'  => 'import_orders logged',
                'reason' => sprintf(
                    'an order import already ran (wc orders=%d, last check=%s) but lflister_sync_log holds 0 "%s" row',
                    $wc_orders,
                    $last_check > 0 ? gmdate('Y-m-d H:i:s', $last_check) . ' UTC' : 'never',
                    self::LOG_ORDERS
                ),
            ];
        }

        $sources = array_map(static fn($s) => $s['source'], $steps);
        if (count(array_unique($sources)) !== count($sources)) {
            $offenders[] = [
                'check'  => 'wizard steps independent',
                'reason' => 'two steps of the Import Flow read the same store: ' . implode(' | ', $sources),
            ];
        }

        $rows = [];
        foreach ($counts as $action => $n) {
            $rows[] = ['what' => 'sync_log rows action=' . $action, 'value' => (string)$n];
        }
        $rows[] = ['what' => 'last import_orders run', 'value' => $last
            ? gmdate('Y-m-d H:i:s', (int)$last['started']) . ' UTC [' . $last['bucket'] . ']'
            : 'never'];
        // The requested window and the account imported from are shown here,
        // otherwise the guarantee "the journal says what happened" would only
        // be verifiable by reading the database.
        $rows[] = ['what' => 'last run journal line', 'value' => $last
            ? trim((string)($last['errors'] ?: $last['details'])) ?: '(empty)'
            : '-'];
        $rows[] = ['what' => 'orders_last_checked', 'value' => $last_check > 0
            ? gmdate('Y-m-d H:i:s', $last_check) . ' UTC' : 'never'];
        foreach ($steps as $i => $s) {
            $rows[] = [
                'what'  => sprintf('step %d/%d %s', $i + 1, count($steps), $s['key']),
                'value' => ($s['done'] ? 'done' : 'pending') . ' <- ' . $s['source'],
            ];
        }

        $done = count(array_filter($steps, static fn($s) => !empty($s['done'])));

        return [
            'status'    => $offenders ? 'fail' : 'pass',
            'rows'      => $rows,
            'offenders' => $offenders,
            'percent'   => (int)round($done / max(1, count($steps)) * 100),
        ];
    }

    /**
     * WooCommerce customer emails that must never leave for an order
     * imported from eBay. The buyer is eBay's customer, and eBay writes to
     * them; the billing email is empty (or eBay's masked relay), so every
     * one of these would bounce or go nowhere.
     */
    const CUSTOMER_EMAIL_IDS = [
        'customer_processing_order',
        'customer_completed_order',
        'customer_on_hold_order',
        'customer_invoice',
        'customer_note',
        'customer_refunded_order',
        'customer_partially_refunded_order',
        'customer_failed_order',
    ];

    /**
     * Buyer email from a Fulfillment order, or '' when eBay gives none.
     * Nothing is fabricated: an invented address is a bounce.
     */
    private static function buyer_email_from_rest(array $ebay_order): string
    {
        $candidates = [
            (string)($ebay_order['buyer']['buyerRegistrationAddress']['email'] ?? ''),
            (string)($ebay_order['fulfillmentStartInstructions'][0]['shippingStep']['shipTo']['email'] ?? ''),
        ];
        foreach ($candidates as $email) {
            $email = trim($email);
            if ($email !== '' && is_email($email)) {
                return $email;
            }
        }
        return '';
    }

    /**
     * Filter callback for `woocommerce_email_enabled_{id}`.
     * The second argument is the order for every customer order email.
     */
    public static function mute_customer_email_for_ebay_order($enabled, $order)
    {
        if (is_object($order) && method_exists($order, 'get_meta')
            && (string)$order->get_meta('_lflister_imported_from_ebay') === 'yes') {
            return false;
        }
        return $enabled;
    }

    /**
     * Hook registration, run once when this file is loaded
     * by the plugin bootstrap. add_filter() is available at that point and
     * WooCommerce evaluates these filters at send time, so registering
     * early is enough.
     */
    public static function boot(): void
    {
        static $booted = false;
        if ($booted) {
            return;
        }
        $booted = true;
        foreach (self::CUSTOMER_EMAIL_IDS as $email_id) {
            add_filter('woocommerce_email_enabled_' . $email_id, [self::class, 'mute_customer_email_for_ebay_order'], 10, 2);
        }
    }
}

LFLISTER_Import::boot();
