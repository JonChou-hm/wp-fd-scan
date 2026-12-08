<?php
/**
 * Item-level transactions (one row per sold line item).
 *
 * Separate from `lflister_orders`, which holds the order header. A single eBay
 * order can contain several line items; each one is mirrored here so users
 * can browse "what sold, when, for how much" without unpacking the order
 * payload.
 *
 * Sync source: the same Fulfillment order payloads the order importer reads.
 */

defined('ABSPATH') || exit;

class LFLISTER_Transactions
{
    /**
     * Persist a single transaction row.
     */
    public static function insert_or_update(array $row): int
    {
        global $wpdb;
        $now  = time();
        $data = [
            'transaction_id'   => (string)($row['transaction_id'] ?? ''),
            'ebay_order_id'    => (string)($row['ebay_order_id'] ?? ''),
            'ebay_item_id'     => (string)($row['ebay_item_id'] ?? ''),
            'product_id'       => (int)($row['product_id'] ?? 0),
            'buyer'            => (string)($row['buyer'] ?? ''),
            'qty'              => (int)($row['qty'] ?? 0),
            'price'            => (float)($row['price'] ?? 0),
            'currency'         => (string)($row['currency'] ?? 'USD'),
            'item_title'       => mb_substr((string)($row['item_title'] ?? ''), 0, 255, 'UTF-8'),
            'site_id'          => (int)($row['site_id'] ?? 0),
            'account_id'       => (int)($row['account_id'] ?? 0),
            'transaction_date' => (int)($row['transaction_date'] ?? $now),
            'synced_at'        => $now,
        ];
        if (empty($data['transaction_id'])) {
            return 0;
        }
        $table = LFLISTER_DB::table('transactions');
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}lflister_transactions WHERE transaction_id = %s",
            $data['transaction_id']
        ));
        if ($existing) {
            $wpdb->update($table, $data, ['id' => (int)$existing]);
            return (int)$existing;
        }
        $wpdb->insert($table, $data);
        return (int)$wpdb->insert_id;
    }

    /**
     * Pull the sold line items of the last $days days into the table.
     *
     * The line items come from the same Fulfillment order payloads the order
     * importer uses (LFLISTER_Import::fetch_fulfillment_orders), one connected
     * account after the other. A Fulfillment line item carries
     * lineItemCost { value, currency } as plain fields, so the currency is
     * read, never guessed.
     *
     * @param int $days       Window in days
     * @param int $account_id One account, 0 = every connected account
     */
    public static function sync(int $days = 30, int $account_id = 0): array
    {
        $imported = 0;
        $errors   = [];
        if (!class_exists('LFLISTER_Import') || !method_exists('LFLISTER_Import', 'fetch_fulfillment_orders')) {
            return ['imported' => 0, 'errors' => ['LFLISTER_Import::fetch_fulfillment_orders not available']];
        }

        $accounts = [];
        if ($account_id > 0) {
            $accounts = [$account_id];
        } elseif (class_exists('LFLISTER_OAuth')) {
            foreach ((array)(LFLISTER_OAuth::get_accounts() ?: []) as $account) {
                $id = (int)($account['account_id'] ?? 0);
                if ($id > 0) {
                    $accounts[] = $id;
                }
            }
        }
        if (!$accounts) {
            return ['imported' => 0, 'errors' => ['no eBay account connected']];
        }

        foreach ($accounts as $acc_id) {
            try {
                $fetched = LFLISTER_Import::fetch_fulfillment_orders($acc_id, $days);
            } catch (\Throwable $e) {
                $errors[] = 'account ' . $acc_id . ': ' . $e->getMessage();
                continue;
            }
            foreach ((array)($fetched['errors'] ?? []) as $error) {
                $errors[] = 'account ' . $acc_id . ': ' . (string)$error;
            }
            $account = class_exists('LFLISTER_OAuth') ? LFLISTER_OAuth::get_account($acc_id) : null;
            $site_id = (int)($account['site_id'] ?? 0);
            foreach ((array)($fetched['orders'] ?? []) as $order) {
                if (is_array($order)) {
                    $imported += self::persist_order_line_items($order, $acc_id, $site_id);
                }
            }
        }
        return ['imported' => $imported, 'errors' => $errors];
    }

    /**
     * One row per Fulfillment line item of one order.
     *
     * @return int Rows written (inserted or refreshed)
     */
    private static function persist_order_line_items(array $order, int $account_id, int $site_id): int
    {
        $ebay_order_id = (string)($order['orderId'] ?? '');
        $buyer         = (string)($order['buyer']['username'] ?? '');
        $created       = (string)($order['creationDate'] ?? '');
        $order_time    = $created !== '' ? (int)strtotime($created) : 0;
        $written       = 0;
        foreach ((array)($order['lineItems'] ?? []) as $line) {
            if (!is_array($line)) {
                continue;
            }
            $line_id = (string)($line['lineItemId'] ?? '');
            if ($line_id === '') {
                continue;
            }
            $item_id = (string)($line['legacyItemId'] ?? '');
            $qty     = max(1, (int)($line['quantity'] ?? 1));
            // lineItemCost is the line total (unit price x quantity), as in
            // the order importer.
            $line_cost = (float)($line['lineItemCost']['value'] ?? 0);
            $currency  = (string)($line['lineItemCost']['currency']
                ?? ($order['pricingSummary']['total']['currency'] ?? ''));
            $row_id = self::insert_or_update([
                'transaction_id'   => $line_id,
                'ebay_order_id'    => $ebay_order_id,
                'ebay_item_id'     => $item_id,
                'product_id'       => $item_id !== '' ? LFLISTER_Import::linked_product_id($item_id, $account_id) : 0,
                'buyer'            => $buyer,
                'qty'              => $qty,
                'price'            => $line_cost / $qty,
                'currency'         => $currency,
                'item_title'       => (string)($line['title'] ?? ''),
                'site_id'          => $site_id,
                'account_id'       => $account_id,
                'transaction_date' => $order_time > 0 ? $order_time : time(),
            ]);
            if ($row_id > 0) {
                $written++;
            }
        }
        return $written;
    }

    /**
     * Paginated list for admin viewer.
     */
    public static function get_list(array $args = []): array
    {
        global $wpdb;
        $page     = max(1, (int)($args['page'] ?? 1));
        $per_page = min(200, max(10, (int)($args['per_page'] ?? 25)));
        $search   = trim((string)($args['search'] ?? ''));
        $offset   = ($page - 1) * $per_page;

        $use_search = $search !== '' ? 1 : 0;
        $like       = $use_search ? '%' . $wpdb->esc_like($search) . '%' : '';

        $total = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_transactions
             WHERE (%d = 0 OR (transaction_id LIKE %s OR ebay_order_id LIKE %s OR ebay_item_id LIKE %s OR buyer LIKE %s OR item_title LIKE %s))",
            $use_search, $like, $like, $like, $like, $like
        ));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_transactions
             WHERE (%d = 0 OR (transaction_id LIKE %s OR ebay_order_id LIKE %s OR ebay_item_id LIKE %s OR buyer LIKE %s OR item_title LIKE %s))
             ORDER BY transaction_date DESC LIMIT %d OFFSET %d",
            $use_search, $like, $like, $like, $like, $like, $per_page, $offset
        ), ARRAY_A);
        return [
            'items'    => $rows ?: [],
            'total'    => $total,
            'page'     => $page,
            'per_page' => $per_page,
            'pages'    => $per_page ? (int)ceil($total / $per_page) : 1,
        ];
    }
}
