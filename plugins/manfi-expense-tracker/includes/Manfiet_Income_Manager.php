<?php
if (!defined('ABSPATH')) {
    exit;
}

class Manfiet_Income_Manager {
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Income and category queries operate strictly on plugin-owned tables using trusted $wpdb prefix.
    private const REST_NAMESPACE = 'manfi-expense-tracker/v1';

    public function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
        add_action('wp_trash_post', [$this, 'on_trash_invoice']);
        add_action('before_delete_post', [$this, 'on_delete_invoice']);
    }

    private function can_manage_income() {
        return current_user_can('manage_expenses') || current_user_can('manage_options');
    }

    public function require_manage_permission() {
        if (!$this->can_manage_income()) {
            return new WP_Error(
                'manfiet_income_forbidden',
                __('You do not have permission to manage income.', 'manfi-expense-tracker'),
                ['status' => 403]
            );
        }
        return true;
    }

    public function register_routes() {
        // Income CRUD
        register_rest_route(self::REST_NAMESPACE, '/income', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'rest_list_income'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
            [
                'methods' => 'POST',
                'callback' => [$this, 'rest_add_income'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/income/batch', [
            [
                'methods' => 'POST',
                'callback' => [$this, 'rest_add_income_batch'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/income/(?P<id>\d+)', [
            [
                'methods' => 'PUT',
                'callback' => [$this, 'rest_update_income'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
            [
                'methods' => 'DELETE',
                'callback' => [$this, 'rest_delete_income'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/income/sync-invoices', [
            [
                'methods' => 'POST',
                'callback' => [$this, 'rest_sync_all_invoices'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
        ]);

        // Income Categories CRUD
        register_rest_route(self::REST_NAMESPACE, '/income-categories', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'rest_list_income_categories'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
            [
                'methods' => 'POST',
                'callback' => [$this, 'rest_add_income_category'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/income-categories/(?P<id>\d+)', [
            [
                'methods' => 'PUT',
                'callback' => [$this, 'rest_update_income_category'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
            [
                'methods' => 'DELETE',
                'callback' => [$this, 'rest_delete_income_category'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
        ]);

        // Income Tags CRUD
        register_rest_route(self::REST_NAMESPACE, '/income-tags', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'rest_list_income_tags'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
            [
                'methods' => 'POST',
                'callback' => [$this, 'rest_add_income_tag'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/income-tags/(?P<id>\d+)', [
            [
                'methods' => 'PUT',
                'callback' => [$this, 'rest_update_income_tag'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
            [
                'methods' => 'DELETE',
                'callback' => [$this, 'rest_delete_income_tag'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
        ]);

        // Financial GAAP Reports
        register_rest_route(self::REST_NAMESPACE, '/reports/profit-loss', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'rest_profit_and_loss_report'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/reports/cash-flow', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'rest_cash_flow_report'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
        ]);

        register_rest_route(self::REST_NAMESPACE, '/reports/financial-summary', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'rest_financial_summary'],
                'permission_callback' => [$this, 'require_manage_permission'],
            ],
        ]);
    }

    /* =========================================================================
     * INVOICE SYNC STATIC HELPERS
     * ========================================================================= */

    public static function get_or_create_invoice_category_id($user_id) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income_categories');

        $cat = $wpdb->get_row($wpdb->prepare(
            "SELECT id, category_name FROM {$table} WHERE account_code = %s OR category_name = %s LIMIT 1",
            '4300',
            'Invoice Payments'
        ));

        if ($cat) {
            return (int) $cat->id;
        }

        $wpdb->insert(
            $table,
            [
                'user_id' => $user_id ?: 1,
                'category_name' => 'Invoice Payments',
                'account_code' => '4300',
                'description' => 'Client payments received against invoices',
                'parent_id' => 0,
            ],
            ['%d', '%s', '%s', '%s', '%d']
        );

        return (int) $wpdb->insert_id;
    }

    public static function sync_all_invoice_payments($invoice_id, array $payments, array $invoice_meta = []) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income');
        $invoice_id = absint($invoice_id);

        if (!$invoice_id) {
            return;
        }

        $invoice_no = sanitize_text_field((string) ($invoice_meta['invoice_no'] ?? get_post_meta($invoice_id, '_manfiet_invoice_no', true)));
        $client_name = sanitize_text_field((string) ($invoice_meta['client_name'] ?? get_post_meta($invoice_id, '_manfiet_invoice_client_name', true)));
        $user_id = (int) get_post_field('post_author', $invoice_id) ?: get_current_user_id() ?: 1;
        $cat_id = self::get_or_create_invoice_category_id($user_id);

        $active_payment_ids = [];

        foreach ($payments as $p) {
            $amt = round(max(0, (float) ($p['amount'] ?? 0)), 2);
            if ($amt <= 0) {
                continue;
            }

            $p_id = sanitize_text_field((string) ($p['id'] ?? ''));
            if (!$p_id) {
                continue;
            }
            $active_payment_ids[] = $p_id;

            $raw_date = (string) ($p['date'] ?? current_time('Y-m-d'));
            $date_ts = strtotime($raw_date);
            $date = $date_ts ? gmdate('Y-m-d', $date_ts) : current_time('Y-m-d');
            $method = sanitize_text_field((string) ($p['method'] ?? ''));
            $note = sanitize_textarea_field((string) ($p['note'] ?? ''));

            $remark_parts = [];
            if ($invoice_no) {
                $remark_parts[] = "Invoice #{$invoice_no}";
            }
            if ($client_name) {
                $remark_parts[] = $client_name;
            }
            if ($method) {
                $remark_parts[] = "via {$method}";
            }
            if ($note) {
                $remark_parts[] = "({$note})";
            }
            $remark = implode(' — ', $remark_parts);

            $tags = ['Invoice Payment'];
            if ($method) {
                $tags[] = $method;
            }
            $this->ensure_income_tags_exist($tags, 0);

            // Check if record exists for this payment ID
            $existing_id = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$table} WHERE source_type = 'invoice_payment' AND source_ref_id = %d AND source_item_id = %s LIMIT 1",
                $invoice_id,
                $p_id
            ));

            if ($existing_id) {
                $wpdb->update(
                    $table,
                    [
                        'amount' => $amt,
                        'date' => $date,
                        'remark' => $remark,
                        'tags' => wp_json_encode($tags),
                        'category_id' => $cat_id,
                        'category' => 'Invoice Payments',
                    ],
                    ['id' => (int) $existing_id],
                    ['%f', '%s', '%s', '%s', '%d', '%s'],
                    ['%d']
                );
            } else {
                $wpdb->insert(
                    $table,
                    [
                        'user_id' => $user_id,
                        'source_type' => 'invoice_payment',
                        'source_ref_id' => $invoice_id,
                        'source_item_id' => $p_id,
                        'category_id' => $cat_id,
                        'category' => 'Invoice Payments',
                        'amount' => $amt,
                        'date' => $date,
                        'tags' => wp_json_encode($tags),
                        'remark' => $remark,
                    ],
                    ['%d', '%s', '%d', '%s', '%d', '%s', '%f', '%s', '%s', '%s']
                );
            }
        }

        // Clean up any income rows whose payment was removed from the invoice
        if (!empty($active_payment_ids)) {
            $placeholders = implode(',', array_fill(0, count($active_payment_ids), '%s'));
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$table} WHERE source_type = 'invoice_payment' AND source_ref_id = %d AND source_item_id NOT IN ($placeholders)",
                array_merge([$invoice_id], $active_payment_ids)
            ));
        } else {
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$table} WHERE source_type = 'invoice_payment' AND source_ref_id = %d",
                $invoice_id
            ));
        }
    }

    public static function delete_invoice_incomes($invoice_id) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income');
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table} WHERE source_type = 'invoice_payment' AND source_ref_id = %d",
            absint($invoice_id)
        ));
    }

    public function on_trash_invoice($post_id) {
        if (get_post_type($post_id) === 'manfiet_invoice') {
            self::delete_invoice_incomes($post_id);
        }
    }

    public function on_delete_invoice($post_id) {
        if (get_post_type($post_id) === 'manfiet_invoice') {
            self::delete_invoice_incomes($post_id);
        }
    }

    public static function sync_all_existing_invoices() {
        $posts = get_posts([
            'post_type' => 'manfiet_invoice',
            'post_status' => ['publish', 'draft', 'pending', 'private'],
            'numberposts' => -1,
        ]);

        $synced_count = 0;
        foreach ($posts as $post) {
            $raw_payments = get_post_meta($post->ID, '_manfiet_invoice_payments', true);
            $payments = json_decode((string) $raw_payments, true);
            if (!is_array($payments) || empty($payments)) {
                $raw_amt = (float) get_post_meta($post->ID, '_manfiet_invoice_payment_received_amount', true);
                if ($raw_amt > 0) {
                    $date = (string) get_post_meta($post->ID, '_manfiet_invoice_date', true) ?: current_time('Y-m-d');
                    $payments = [
                        [
                            'id' => 'legacy_' . $post->ID,
                            'date' => $date,
                            'amount' => $raw_amt,
                            'method' => 'Recorded Payment',
                            'note' => 'Synced from existing invoice payment',
                        ],
                    ];
                }
            }

            if (is_array($payments) && !empty($payments)) {
                self::sync_all_invoice_payments($post->ID, $payments);
                $synced_count++;
            }
        }

        return $synced_count;
    }

    public function rest_sync_all_invoices() {
        $count = self::sync_all_existing_invoices();
        return rest_ensure_response([
            'success' => true,
            /* translators: %d: count of synced invoices */
            'message' => sprintf(__('Synced payments from %d invoices into income records.', 'manfi-expense-tracker'), $count),
            'synced_invoices' => $count,
        ]);
    }

    /* =========================================================================
     * INCOME REST ENDPOINTS (CRUD)
     * ========================================================================= */

    public function rest_list_income(WP_REST_Request $request) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income');

        $page = max(1, (int) $request->get_param('page') ?: 1);
        $per_page = max(1, min(100, (int) $request->get_param('per_page') ?: 20));
        $offset = ($page - 1) * $per_page;

        $where = ['1=1'];
        $params = [];

        $start_date = sanitize_text_field((string) $request->get_param('start_date'));
        if ($start_date) {
            $where[] = 'date >= %s';
            $params[] = $start_date;
        }

        $end_date = sanitize_text_field((string) $request->get_param('end_date'));
        if ($end_date) {
            $where[] = 'date <= %s';
            $params[] = $end_date;
        }

        $source_type = sanitize_key((string) $request->get_param('source_type'));
        if ($source_type && $source_type !== 'all') {
            $where[] = 'source_type = %s';
            $params[] = $source_type;
        }

        $category_id = (int) $request->get_param('category_id');
        if ($category_id > 0) {
            $where[] = 'category_id = %d';
            $params[] = $category_id;
        }

        $search = sanitize_text_field((string) $request->get_param('search'));
        if ($search) {
            $where[] = '(category LIKE %s OR remark LIKE %s OR tags LIKE %s)';
            $like = '%' . $wpdb->esc_like($search) . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $tag = sanitize_text_field((string) $request->get_param('tag'));
        if ($tag) {
            $where[] = 'tags LIKE %s';
            $params[] = '%' . $wpdb->esc_like($tag) . '%';
        }

        $where_sql = implode(' AND ', $where);

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where_sql is assembled from sanitized internal conditions; query values are passed to prepare().
        $total_query = "SELECT COUNT(*), COALESCE(SUM(amount), 0) FROM {$table} WHERE {$where_sql}";
        if (!empty($params)) {
            $total_row = $wpdb->get_row($wpdb->prepare($total_query, $params), ARRAY_N);
        } else {
            $total_row = $wpdb->get_row($total_query, ARRAY_N);
        }

        $total = (int) ($total_row[0] ?? 0);
        $total_amount = round((float) ($total_row[1] ?? 0), 2);

        $orderby = sanitize_key((string) $request->get_param('orderby') ?: 'date');
        $allowed_orders = ['date', 'amount', 'created_at', 'id'];
        if (!in_array($orderby, $allowed_orders, true)) {
            $orderby = 'date';
        }
        $order = strtoupper((string) $request->get_param('order') ?: 'DESC') === 'ASC' ? 'ASC' : 'DESC';

        $items_query = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d";
        $p = array_merge($params, [$per_page, $offset]);
        $rows = $wpdb->get_results($wpdb->prepare($items_query, $p), ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        $formatted = array_map(function ($row) {
            $row['amount'] = (float) $row['amount'];
            $row['category_id'] = (int) $row['category_id'];
            $row['source_ref_id'] = $row['source_ref_id'] ? (int) $row['source_ref_id'] : null;
            $decoded_tags = json_decode((string) $row['tags'], true);
            $row['tags'] = is_array($decoded_tags) ? $decoded_tags : [];
            return $row;
        }, $rows ?: []);

        return rest_ensure_response([
            'items' => $formatted,
            'total' => $total,
            'total_amount' => $total_amount,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => ceil($total / $per_page) ?: 1,
        ]);
    }

    public function rest_add_income(WP_REST_Request $request) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income');
        $data = $request->get_json_params() ?: [];

        $amount = round(max(0, (float) ($data['amount'] ?? 0)), 2);
        if ($amount <= 0) {
            return new WP_Error('manfiet_income_amount_required', __('Amount must be greater than zero.', 'manfi-expense-tracker'), ['status' => 400]);
        }

        $date = sanitize_text_field((string) ($data['date'] ?? current_time('Y-m-d')));
        if (!strtotime($date)) {
            $date = current_time('Y-m-d');
        }

        $category_id = (int) ($data['category_id'] ?? 0);
        $category = sanitize_text_field((string) ($data['category'] ?? ''));

        if ($category_id > 0 && empty($category)) {
            $cat_table = esc_sql($wpdb->prefix . 'manfiet_income_categories');
            $cat_name = $wpdb->get_var($wpdb->prepare("SELECT category_name FROM {$cat_table} WHERE id = %d", $category_id));
            if ($cat_name) {
                $category = $cat_name;
            }
        }

        if (empty($category)) {
            $category = 'General Revenue';
        }

        $raw_tags = $data['tags'] ?? [];
        $tags = is_array($raw_tags) ? array_values(array_filter(array_map('sanitize_text_field', $raw_tags))) : [];
        if (!empty($tags)) {
            $this->ensure_income_tags_exist($tags, get_current_user_id() ?: 1);
        }
        $remark = sanitize_textarea_field((string) ($data['remark'] ?? ''));
        $recurring = sanitize_text_field((string) ($data['recurring_interval'] ?? ''));

        $insert_data = [
            'user_id' => get_current_user_id() ?: 1,
            'source_type' => 'manual',
            'category_id' => $category_id,
            'category' => $category,
            'amount' => $amount,
            'date' => $date,
            'tags' => wp_json_encode($tags),
            'remark' => $remark,
            'recurring_interval' => $recurring ?: null,
        ];

        $res = $wpdb->insert($table, $insert_data, ['%d', '%s', '%d', '%s', '%f', '%s', '%s', '%s', '%s']);
        if (!$res) {
            return new WP_Error('manfiet_income_insert_failed', __('Failed to create income record.', 'manfi-expense-tracker'), ['status' => 500]);
        }

        $new_id = (int) $wpdb->insert_id;
        $created = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $new_id), ARRAY_A);
        $created['tags'] = $tags;
        $created['amount'] = (float) $created['amount'];

        return rest_ensure_response($created);
    }

    public function rest_add_income_batch(WP_REST_Request $request) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income');
        $data = $request->get_json_params() ?: [];
        $items = $data['income'] ?? $data['items'] ?? [];

        if (!is_array($items) || empty($items)) {
            return new WP_Error('manfiet_income_batch_empty', __('Provide a valid list of income items.', 'manfi-expense-tracker'), ['status' => 400]);
        }

        $wpdb->query('START TRANSACTION');
        $inserted = [];
        $user_id = get_current_user_id() ?: 1;

        foreach ($items as $idx => $item) {
            $amount = round(max(0, (float) ($item['amount'] ?? 0)), 2);
            if ($amount <= 0) {
                $wpdb->query('ROLLBACK');
                /* translators: %d: batch row index number */
                return new WP_Error('manfiet_income_invalid_amount', sprintf(__('Row #%d: Amount must be greater than zero.', 'manfi-expense-tracker'), $idx + 1), ['status' => 400]);
            }

            $date = sanitize_text_field((string) ($item['date'] ?? current_time('Y-m-d')));
            if (!strtotime($date)) {
                $wpdb->query('ROLLBACK');
                /* translators: %d: batch row index number */
                return new WP_Error('manfiet_income_invalid_date', sprintf(__('Row #%d: Invalid date.', 'manfi-expense-tracker'), $idx + 1), ['status' => 400]);
            }

            $category_id = (int) ($item['category_id'] ?? 0);
            $category = sanitize_text_field((string) ($item['category'] ?? ''));
            if ($category_id > 0 && empty($category)) {
                $cat_table = esc_sql($wpdb->prefix . 'manfiet_income_categories');
                $cat_name = $wpdb->get_var($wpdb->prepare("SELECT category_name FROM {$cat_table} WHERE id = %d", $category_id));
                if ($cat_name) {
                    $category = $cat_name;
                }
            }
            if (empty($category)) {
                $category = 'General Revenue';
            }

            $raw_tags = $item['tags'] ?? [];
            $tags = is_array($raw_tags) ? array_values(array_filter(array_map('sanitize_text_field', $raw_tags))) : [];
            if (!empty($tags)) {
                $this->ensure_income_tags_exist($tags, $user_id);
            }
            $remark = sanitize_textarea_field((string) ($item['remark'] ?? ''));
            $recurring = sanitize_text_field((string) ($item['recurring_interval'] ?? ''));

            $ins = $wpdb->insert(
                $table,
                [
                    'user_id' => $user_id,
                    'source_type' => 'manual',
                    'category_id' => $category_id,
                    'category' => $category,
                    'amount' => $amount,
                    'date' => $date,
                    'tags' => wp_json_encode($tags),
                    'remark' => $remark,
                    'recurring_interval' => $recurring ?: null,
                ],
                ['%d', '%s', '%d', '%s', '%f', '%s', '%s', '%s', '%s']
            );

            if (!$ins) {
                $wpdb->query('ROLLBACK');
                return new WP_Error('manfiet_income_insert_failed', __('Failed to insert batch rows.', 'manfi-expense-tracker'), ['status' => 500]);
            }

            $inserted[] = (int) $wpdb->insert_id;
        }

        $wpdb->query('COMMIT');

        return rest_ensure_response([
            'success' => true,
            'count' => count($inserted),
            'ids' => $inserted,
        ]);
    }

    public function rest_update_income(WP_REST_Request $request) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income');
        $id = absint($request['id']);

        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
        if (!$existing) {
            return new WP_Error('manfiet_income_not_found', __('Income record not found.', 'manfi-expense-tracker'), ['status' => 404]);
        }

        $data = $request->get_json_params() ?: [];
        $update_data = [];
        $formats = [];

        if (isset($data['amount'])) {
            $amt = round(max(0, (float) $data['amount']), 2);
            if ($amt <= 0) {
                return new WP_Error('manfiet_income_amount_required', __('Amount must be greater than zero.', 'manfi-expense-tracker'), ['status' => 400]);
            }
            $update_data['amount'] = $amt;
            $formats[] = '%f';
        }

        if (isset($data['date'])) {
            $d = sanitize_text_field((string) $data['date']);
            if (strtotime($d)) {
                $update_data['date'] = $d;
                $formats[] = '%s';
            }
        }

        if (isset($data['category'])) {
            $update_data['category'] = sanitize_text_field((string) $data['category']);
            $formats[] = '%s';
        }

        if (isset($data['category_id'])) {
            $update_data['category_id'] = (int) $data['category_id'];
            $formats[] = '%d';
        }

        if (isset($data['tags'])) {
            $tags = is_array($data['tags']) ? array_values(array_filter(array_map('sanitize_text_field', $data['tags']))) : [];
            $update_data['tags'] = wp_json_encode($tags);
            $formats[] = '%s';
            if (!empty($tags)) {
                $this->ensure_income_tags_exist($tags, get_current_user_id() ?: 1);
            }
        }

        if (isset($data['remark'])) {
            $update_data['remark'] = sanitize_textarea_field((string) $data['remark']);
            $formats[] = '%s';
        }

        if (isset($data['recurring_interval'])) {
            $update_data['recurring_interval'] = sanitize_text_field((string) $data['recurring_interval']) ?: null;
            $formats[] = '%s';
        }

        if (!empty($update_data)) {
            $wpdb->update($table, $update_data, ['id' => $id], $formats, ['%d']);
        }

        $updated = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
        $updated['tags'] = json_decode((string) $updated['tags'], true) ?: [];
        $updated['amount'] = (float) $updated['amount'];

        return rest_ensure_response($updated);
    }

    public function rest_delete_income(WP_REST_Request $request) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income');
        $id = absint($request['id']);

        $deleted = $wpdb->delete($table, ['id' => $id], ['%d']);
        if (!$deleted) {
            return new WP_Error('manfiet_income_not_found', __('Income record not found.', 'manfi-expense-tracker'), ['status' => 404]);
        }

        return rest_ensure_response(['deleted' => true, 'id' => $id]);
    }

    /* =========================================================================
     * INCOME CATEGORIES REST ENDPOINTS
     * ========================================================================= */

    public function rest_list_income_categories() {
        global $wpdb;
        $cat_table = esc_sql($wpdb->prefix . 'manfiet_income_categories');
        $inc_table = esc_sql($wpdb->prefix . 'manfiet_income');

        $query = "SELECT c.*, COALESCE(COUNT(i.id), 0) AS income_count, COALESCE(SUM(i.amount), 0) AS total_amount
                  FROM {$cat_table} c
                  LEFT JOIN {$inc_table} i ON i.category_id = c.id
                  GROUP BY c.id
                  ORDER BY c.account_code ASC, c.category_name ASC";

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $rows = $wpdb->get_results($query, ARRAY_A);
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $formatted = array_map(function ($r) {
            $r['id'] = (int) $r['id'];
            $r['parent_id'] = (int) $r['parent_id'];
            $r['income_count'] = (int) $r['income_count'];
            $r['total_amount'] = (float) $r['total_amount'];
            return $r;
        }, $rows ?: []);

        return rest_ensure_response($formatted);
    }

    public function rest_add_income_category(WP_REST_Request $request) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income_categories');
        $data = $request->get_json_params() ?: [];

        $name = sanitize_text_field((string) ($data['category_name'] ?? ''));
        if (empty($name)) {
            return new WP_Error('manfiet_income_cat_name_required', __('Category name is required.', 'manfi-expense-tracker'), ['status' => 400]);
        }

        $code = sanitize_text_field((string) ($data['account_code'] ?? ''));
        $desc = sanitize_textarea_field((string) ($data['description'] ?? ''));
        $parent = (int) ($data['parent_id'] ?? 0);

        $res = $wpdb->insert(
            $table,
            [
                'user_id' => get_current_user_id() ?: 1,
                'category_name' => $name,
                'account_code' => $code ?: null,
                'description' => $desc,
                'parent_id' => $parent,
            ],
            ['%d', '%s', '%s', '%s', '%d']
        );

        if (!$res) {
            return new WP_Error('manfiet_income_cat_failed', __('Failed to create category.', 'manfi-expense-tracker'), ['status' => 500]);
        }

        $new_id = (int) $wpdb->insert_id;
        $cat = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $new_id), ARRAY_A);
        return rest_ensure_response($cat);
    }

    public function rest_update_income_category(WP_REST_Request $request) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income_categories');
        $id = absint($request['id']);

        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
        if (!$existing) {
            return new WP_Error('manfiet_income_cat_not_found', __('Category not found.', 'manfi-expense-tracker'), ['status' => 404]);
        }

        $data = $request->get_json_params() ?: [];
        $update_data = [];
        $formats = [];

        if (isset($data['category_name'])) {
            $name = sanitize_text_field((string) $data['category_name']);
            if (empty($name)) {
                return new WP_Error('manfiet_income_cat_name_required', __('Category name cannot be empty.', 'manfi-expense-tracker'), ['status' => 400]);
            }
            $update_data['category_name'] = $name;
            $formats[] = '%s';
        }

        if (isset($data['account_code'])) {
            $update_data['account_code'] = sanitize_text_field((string) $data['account_code']) ?: null;
            $formats[] = '%s';
        }

        if (isset($data['description'])) {
            $update_data['description'] = sanitize_textarea_field((string) $data['description']);
            $formats[] = '%s';
        }

        if (isset($data['parent_id'])) {
            $update_data['parent_id'] = (int) $data['parent_id'];
            $formats[] = '%d';
        }

        if (!empty($update_data)) {
            $wpdb->update($table, $update_data, ['id' => $id], $formats, ['%d']);

            // If category name was updated, optionally sync with income rows
            if (isset($update_data['category_name'])) {
                $inc_table = esc_sql($wpdb->prefix . 'manfiet_income');
                $wpdb->update($inc_table, ['category' => $update_data['category_name']], ['category_id' => $id], ['%s'], ['%d']);
            }
        }

        $updated = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
        return rest_ensure_response($updated);
    }

    public function rest_delete_income_category(WP_REST_Request $request) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income_categories');
        $id = absint($request['id']);

        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
        if (!$existing) {
            return new WP_Error('manfiet_income_cat_not_found', __('Category not found.', 'manfi-expense-tracker'), ['status' => 404]);
        }

        // Dissociate income rows from this category so they are not deleted
        $inc_table = esc_sql($wpdb->prefix . 'manfiet_income');
        $wpdb->update($inc_table, ['category_id' => 0], ['category_id' => $id], ['%d'], ['%d']);

        $wpdb->delete($table, ['id' => $id], ['%d']);
        return rest_ensure_response(['deleted' => true, 'id' => $id]);
    }

    /* =========================================================================
     * INCOME TAGS CRUD & HELPERS
     * ========================================================================= */

    public function ensure_income_tags_exist(array $tags, $user_id = 0) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income_tags');
        foreach ($tags as $tag_name) {
            $tag_name = sanitize_text_field(trim((string) $tag_name));
            if ($tag_name === '') {
                continue;
            }
            $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE LOWER(tag_name) = LOWER(%s)", $tag_name));
            if (!$exists) {
                $wpdb->insert($table, [
                    'user_id' => (int) $user_id,
                    'tag_name' => $tag_name,
                ], ['%d', '%s']);
            }
        }
    }

    public function rest_list_income_tags() {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income_tags');
        $rows = $wpdb->get_results("SELECT id, user_id, tag_name FROM {$table} ORDER BY tag_name ASC", ARRAY_A);
        $formatted = array_map(function ($r) {
            return [
                'id' => (int) $r['id'],
                'user_id' => (int) $r['user_id'],
                'tag_name' => (string) $r['tag_name'],
                'is_global' => (int) $r['user_id'] === 0,
            ];
        }, $rows ?: []);

        return rest_ensure_response($formatted);
    }

    public function rest_add_income_tag(WP_REST_Request $request) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income_tags');
        $data = $request->get_json_params() ?: [];

        $name = sanitize_text_field((string) ($data['tag_name'] ?? ''));
        if (empty($name)) {
            return new WP_Error('manfiet_tag_empty', __('Tag name cannot be empty.', 'manfi-expense-tracker'), ['status' => 400]);
        }

        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE LOWER(tag_name) = LOWER(%s)", $name));
        if ($exists) {
            return new WP_Error('manfiet_tag_exists', __('Tag already exists.', 'manfi-expense-tracker'), ['status' => 400]);
        }

        $is_global = !empty($data['is_global']);
        $user_id = $is_global ? 0 : (get_current_user_id() ?: 1);

        $res = $wpdb->insert($table, [
            'user_id' => $user_id,
            'tag_name' => $name,
        ], ['%d', '%s']);

        if (!$res) {
            return new WP_Error('manfiet_tag_insert_failed', __('Failed to create income tag.', 'manfi-expense-tracker'), ['status' => 500]);
        }

        $new_id = (int) $wpdb->insert_id;
        return rest_ensure_response([
            'id' => $new_id,
            'user_id' => $user_id,
            'tag_name' => $name,
            'is_global' => $is_global,
        ]);
    }

    public function rest_update_income_tag(WP_REST_Request $request) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income_tags');
        $id = absint($request['id']);

        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
        if (!$existing) {
            return new WP_Error('manfiet_tag_not_found', __('Tag not found.', 'manfi-expense-tracker'), ['status' => 404]);
        }

        $data = $request->get_json_params() ?: [];
        $name = sanitize_text_field((string) ($data['tag_name'] ?? ''));
        if (empty($name)) {
            return new WP_Error('manfiet_tag_empty', __('Tag name cannot be empty.', 'manfi-expense-tracker'), ['status' => 400]);
        }

        $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE LOWER(tag_name) = LOWER(%s) AND id != %d", $name, $id));
        if ($exists) {
            return new WP_Error('manfiet_tag_exists', __('Tag name already exists.', 'manfi-expense-tracker'), ['status' => 400]);
        }

        $wpdb->update($table, ['tag_name' => $name], ['id' => $id], ['%s'], ['%d']);
        return rest_ensure_response([
            'id' => $id,
            'user_id' => (int) $existing['user_id'],
            'tag_name' => $name,
            'is_global' => (int) $existing['user_id'] === 0,
        ]);
    }

    public function rest_delete_income_tag(WP_REST_Request $request) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'manfiet_income_tags');
        $id = absint($request['id']);

        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
        if (!$existing) {
            return new WP_Error('manfiet_tag_not_found', __('Tag not found.', 'manfi-expense-tracker'), ['status' => 404]);
        }

        $wpdb->delete($table, ['id' => $id], ['%d']);
        return rest_ensure_response(['deleted' => true, 'id' => $id]);
    }

    /* =========================================================================
     * GAAP FINANCIAL REPORTS (PROFIT & LOSS, CASH FLOW, SUMMARY)
     * ========================================================================= */

    public function rest_profit_and_loss_report(WP_REST_Request $request) {
        global $wpdb;
        $inc_table = esc_sql($wpdb->prefix . 'manfiet_income');
        $exp_table = esc_sql($wpdb->prefix . 'manfiet_expenses');

        $start_date = sanitize_text_field((string) $request->get_param('start_date') ?: gmdate('Y-01-01'));
        $end_date = sanitize_text_field((string) $request->get_param('end_date') ?: gmdate('Y-12-31'));

        // Income breakdown by category
        $inc_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT category, category_id, COALESCE(SUM(amount), 0) AS total_amount, COUNT(id) AS count
             FROM {$inc_table}
             WHERE date BETWEEN %s AND %s
             GROUP BY category, category_id
             ORDER BY total_amount DESC",
            $start_date,
            $end_date
        ), ARRAY_A);

        $total_income = 0.0;
        foreach ($inc_rows as &$r) {
            $r['total_amount'] = (float) $r['total_amount'];
            $r['count'] = (int) $r['count'];
            $total_income += $r['total_amount'];
        }
        unset($r);

        // Expense breakdown by category
        $exp_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT category, COALESCE(SUM(amount), 0) AS total_amount, COUNT(id) AS count
             FROM {$exp_table}
             WHERE date BETWEEN %s AND %s
             GROUP BY category
             ORDER BY total_amount DESC",
            $start_date,
            $end_date
        ), ARRAY_A);

        $total_expense = 0.0;
        foreach ($exp_rows as &$r) {
            $r['total_amount'] = (float) $r['total_amount'];
            $r['count'] = (int) $r['count'];
            $total_expense += $r['total_amount'];
        }
        unset($r);

        $net_profit = round($total_income - $total_expense, 2);
        $profit_margin = $total_income > 0 ? round(($net_profit / $total_income) * 100, 2) : 0.0;

        // Monthly breakdown
        $inc_monthly = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE_FORMAT(date, '%%Y-%%m') AS ym, COALESCE(SUM(amount), 0) AS total
             FROM {$inc_table}
             WHERE date BETWEEN %s AND %s
             GROUP BY ym ORDER BY ym ASC",
            $start_date,
            $end_date
        ), ARRAY_A);

        $exp_monthly = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE_FORMAT(date, '%%Y-%%m') AS ym, COALESCE(SUM(amount), 0) AS total
             FROM {$exp_table}
             WHERE date BETWEEN %s AND %s
             GROUP BY ym ORDER BY ym ASC",
            $start_date,
            $end_date
        ), ARRAY_A);

        $monthly_map = [];
        foreach ($inc_monthly as $m) {
            $ym = $m['ym'];
            if (!isset($monthly_map[$ym])) {
                $monthly_map[$ym] = ['period' => $ym, 'revenue' => 0.0, 'expenses' => 0.0, 'net_profit' => 0.0];
            }
            $monthly_map[$ym]['revenue'] = (float) $m['total'];
        }
        foreach ($exp_monthly as $m) {
            $ym = $m['ym'];
            if (!isset($monthly_map[$ym])) {
                $monthly_map[$ym] = ['period' => $ym, 'revenue' => 0.0, 'expenses' => 0.0, 'net_profit' => 0.0];
            }
            $monthly_map[$ym]['expenses'] = (float) $m['total'];
        }
        ksort($monthly_map);
        foreach ($monthly_map as &$m) {
            $m['net_profit'] = round($m['revenue'] - $m['expenses'], 2);
        }
        unset($m);

        // Prior period calculation for comparison
        $diff_days = max(1, (int) round((strtotime($end_date) - strtotime($start_date)) / 86400));
        $prior_end = gmdate('Y-m-d', strtotime($start_date . ' - 1 day'));
        $prior_start = gmdate('Y-m-d', strtotime($prior_end . " - {$diff_days} days"));

        $prior_income = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$inc_table} WHERE date BETWEEN %s AND %s",
            $prior_start,
            $prior_end
        ));
        $prior_expense = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$exp_table} WHERE date BETWEEN %s AND %s",
            $prior_start,
            $prior_end
        ));
        $prior_net = round($prior_income - $prior_expense, 2);

        return rest_ensure_response([
            'date_range' => [
                'start_date' => $start_date,
                'end_date' => $end_date,
            ],
            'summary' => [
                'total_revenue' => round($total_income, 2),
                'total_expenses' => round($total_expense, 2),
                'net_profit' => $net_profit,
                'profit_margin' => $profit_margin,
            ],
            'prior_period' => [
                'start_date' => $prior_start,
                'end_date' => $prior_end,
                'total_revenue' => round($prior_income, 2),
                'total_expenses' => round($prior_expense, 2),
                'net_profit' => $prior_net,
                'revenue_change_pct' => $prior_income > 0 ? round((($total_income - $prior_income) / $prior_income) * 100, 2) : 0,
                'expense_change_pct' => $prior_expense > 0 ? round((($total_expense - $prior_expense) / $prior_expense) * 100, 2) : 0,
                'profit_change_pct' => $prior_net != 0 ? round((($net_profit - $prior_net) / abs($prior_net)) * 100, 2) : 0,
            ],
            'revenue_by_category' => $inc_rows,
            'expenses_by_category' => $exp_rows,
            'periods' => array_values($monthly_map),
        ]);
    }

    public function rest_cash_flow_report(WP_REST_Request $request) {
        global $wpdb;
        $inc_table = esc_sql($wpdb->prefix . 'manfiet_income');
        $exp_table = esc_sql($wpdb->prefix . 'manfiet_expenses');

        $start_date = sanitize_text_field((string) $request->get_param('start_date') ?: gmdate('Y-m-01'));
        $end_date = sanitize_text_field((string) $request->get_param('end_date') ?: gmdate('Y-m-t'));

        // Inflows by source
        $inflows_by_source = $wpdb->get_results($wpdb->prepare(
            "SELECT source_type, COALESCE(SUM(amount), 0) AS total_amount, COUNT(id) AS count
             FROM {$inc_table}
             WHERE date BETWEEN %s AND %s
             GROUP BY source_type",
            $start_date,
            $end_date
        ), ARRAY_A);

        $total_inflows = 0.0;
        foreach ($inflows_by_source as &$r) {
            $r['total_amount'] = (float) $r['total_amount'];
            $r['count'] = (int) $r['count'];
            $total_inflows += $r['total_amount'];
        }
        unset($r);

        // Outflows total
        $total_outflows = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$exp_table} WHERE date BETWEEN %s AND %s",
            $start_date,
            $end_date
        ));

        // Outflows by category
        $outflows_by_category = $wpdb->get_results($wpdb->prepare(
            "SELECT category, COALESCE(SUM(amount), 0) AS total_amount, COUNT(id) AS count
             FROM {$exp_table}
             WHERE date BETWEEN %s AND %s
             GROUP BY category
             ORDER BY total_amount DESC",
            $start_date,
            $end_date
        ), ARRAY_A);

        foreach ($outflows_by_category as &$r) {
            $r['total_amount'] = (float) $r['total_amount'];
            $r['count'] = (int) $r['count'];
        }
        unset($r);

        $net_cash_flow = round($total_inflows - $total_outflows, 2);

        // Monthly cash trend
        $inc_trend = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE_FORMAT(date, '%%Y-%%m') AS ym, COALESCE(SUM(amount), 0) AS inflow
             FROM {$inc_table}
             WHERE date BETWEEN %s AND %s
             GROUP BY ym ORDER BY ym ASC",
            $start_date,
            $end_date
        ), ARRAY_A);

        $exp_trend = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE_FORMAT(date, '%%Y-%%m') AS ym, COALESCE(SUM(amount), 0) AS outflow
             FROM {$exp_table}
             WHERE date BETWEEN %s AND %s
             GROUP BY ym ORDER BY ym ASC",
            $start_date,
            $end_date
        ), ARRAY_A);

        $trend_map = [];
        foreach ($inc_trend as $m) {
            $ym = $m['ym'];
            if (!isset($trend_map[$ym])) {
                $trend_map[$ym] = ['month' => $ym, 'inflow' => 0.0, 'outflow' => 0.0, 'net' => 0.0];
            }
            $trend_map[$ym]['inflow'] = (float) $m['inflow'];
        }
        foreach ($exp_trend as $m) {
            $ym = $m['ym'];
            if (!isset($trend_map[$ym])) {
                $trend_map[$ym] = ['month' => $ym, 'inflow' => 0.0, 'outflow' => 0.0, 'net' => 0.0];
            }
            $trend_map[$ym]['outflow'] = (float) $m['outflow'];
        }
        ksort($trend_map);
        foreach ($trend_map as &$t) {
            $t['net'] = round($t['inflow'] - $t['outflow'], 2);
        }
        unset($t);

        return rest_ensure_response([
            'date_range' => [
                'start_date' => $start_date,
                'end_date' => $end_date,
            ],
            'operating_activities' => [
                'cash_inflows' => round($total_inflows, 2),
                'inflows_by_source' => $inflows_by_source,
                'cash_outflows' => round($total_outflows, 2),
                'outflows_by_category' => $outflows_by_category,
                'net_cash_flow' => $net_cash_flow,
            ],
            'monthly_trend' => array_values($trend_map),
        ]);
    }

    public function rest_financial_summary(WP_REST_Request $request) {
        global $wpdb;
        $inc_table = esc_sql($wpdb->prefix . 'manfiet_income');
        $exp_table = esc_sql($wpdb->prefix . 'manfiet_expenses');

        $period = sanitize_key((string) $request->get_param('period') ?: 'this_month');

        switch ($period) {
            case 'today':
                $start = current_time('Y-m-d');
                $end = current_time('Y-m-d');
                break;
            case 'this_week':
                $start = gmdate('Y-m-d', strtotime('monday this week', current_time('timestamp')));
                $end = gmdate('Y-m-d', strtotime('sunday this week', current_time('timestamp')));
                break;
            case 'last_month':
                $start = gmdate('Y-m-01', strtotime('first day of last month', current_time('timestamp')));
                $end = gmdate('Y-m-t', strtotime('last day of last month', current_time('timestamp')));
                break;
            case 'this_year':
                $start = gmdate('Y-01-01', current_time('timestamp'));
                $end = gmdate('Y-12-31', current_time('timestamp'));
                break;
            case 'this_month':
            default:
                $start = gmdate('Y-m-01', current_time('timestamp'));
                $end = gmdate('Y-m-t', current_time('timestamp'));
                break;
        }

        $income = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$inc_table} WHERE date BETWEEN %s AND %s",
            $start,
            $end
        ));

        $expense = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM {$exp_table} WHERE date BETWEEN %s AND %s",
            $start,
            $end
        ));

        $net = round($income - $expense, 2);
        $margin = $income > 0 ? round(($net / $income) * 100, 2) : 0.0;

        return rest_ensure_response([
            'period' => $period,
            'start_date' => $start,
            'end_date' => $end,
            'total_income' => round($income, 2),
            'total_expense' => round($expense, 2),
            'net_profit' => $net,
            'profit_margin' => $margin,
        ]);
    }
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}
