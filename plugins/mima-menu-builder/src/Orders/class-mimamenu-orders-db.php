<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table names are built from $wpdb->prefix and sanitized ID lists.
if (!defined('ABSPATH')) {
    exit;
}

class MimaMenu_Orders_DB {

    /**
     * Returns the timezone string used for scheduled orders.
     * Prefers the timezone selected in Working Hours settings.
     *
     * @return string
     */
    private static function get_order_timezone() {
        // Prefer plugin-defined timezone.
        if ( class_exists( 'MimaMenu_Working_Hours' ) && is_callable( array( 'MimaMenu_Working_Hours', 'get_timezone_string' ) ) ) {
            $tz = MimaMenu_Working_Hours::get_timezone_string();
            if ( is_string( $tz ) && $tz !== '' ) {
                return $tz;
            }
        }

        // Fall back to WP timezone.
        if ( function_exists( 'wp_timezone_string' ) ) {
            $tz = wp_timezone_string();
            if ( is_string( $tz ) && $tz !== '' ) {
                return $tz;
            }
        }

        return 'UTC';
    }

    public static function tables() {
        global $wpdb;
        return [
            'orders'      => $wpdb->prefix . 'mimamenu_orders',
            'order_items' => $wpdb->prefix . 'mimamenu_order_items',
            'order_log'   => $wpdb->prefix . 'mimamenu_order_status_log',
            'zones'       => $wpdb->prefix . 'mimamenu_delivery_zones',
        ];
    }

    public static function now_mysql() {
        return gmdate('Y-m-d H:i:s');
    }

    public static function get_order($order_id) {
        global $wpdb;
        $t = self::tables();
        $order_id = absint($order_id);
        if (!$order_id) return null;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['orders']} WHERE id = %d", $order_id));
    }

    public static function get_order_items($order_id) {
        global $wpdb;
        $t = self::tables();
        $order_id = absint($order_id);
        if (!$order_id) return [];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['order_items']} WHERE order_id = %d ORDER BY id ASC", $order_id));
    }

    public static function insert_order($order) {
        global $wpdb;
        $t = self::tables();

        $defaults = [
            'order_key'           => wp_generate_password(32, false, false),
            'status'              => 'pending',
            'order_type'          => 'delivery',
            'currency'            => 'USD',
            'subtotal'            => 0,
            'tax_amount'          => 0,
            'delivery_fee'        => 0,
            'tip_amount'          => 0,
            'total'               => 0,
            'customer_name'       => null,
            'customer_phone'      => null,
            'customer_email'      => null,
            'address_json'        => null,
            'checkout_fields_json'=> null,
            'payment_method'      => 'cod',
            'payment_status'      => 'unpaid',
            'is_preorder'          => 0,
            'scheduled_for'        => null,
            'created_at'          => self::now_mysql(),
            'updated_at'          => self::now_mysql(),
        ];

        $row = wp_parse_args($order, $defaults);

        $data = [
            'order_key'            => sanitize_text_field($row['order_key']),
            'status'               => sanitize_key($row['status']),
            'order_type'           => sanitize_key($row['order_type']),
            'currency'             => sanitize_text_field($row['currency']),
            'subtotal'             => (float) $row['subtotal'],
            'tax_amount'           => (float) $row['tax_amount'],
            'delivery_fee'         => (float) $row['delivery_fee'],
            'tip_amount'           => (float) $row['tip_amount'],
            'total'                => (float) $row['total'],
            'customer_name'        => $row['customer_name'] !== null ? sanitize_text_field($row['customer_name']) : null,
            'customer_phone'       => $row['customer_phone'] !== null ? sanitize_text_field($row['customer_phone']) : null,
            'customer_email'       => $row['customer_email'] !== null ? sanitize_email($row['customer_email']) : null,
            'address_json'         => $row['address_json'] !== null ? wp_json_encode($row['address_json']) : null,
            'checkout_fields_json' => $row['checkout_fields_json'] !== null ? wp_json_encode($row['checkout_fields_json']) : null,
            'payment_method'       => sanitize_key($row['payment_method']),
            'payment_status'       => sanitize_key($row['payment_status']),
            'is_preorder'           => !empty($row['is_preorder']) ? 1 : 0,
            'scheduled_for'         => $row['scheduled_for'] !== null ? sanitize_text_field($row['scheduled_for']) : null,
            'created_at'           => sanitize_text_field($row['created_at']),
            'updated_at'           => sanitize_text_field($row['updated_at']),
        ];

        $formats = [
            '%s','%s','%s','%s',
            '%f','%f','%f','%f','%f',
            '%s','%s','%s','%s','%s',
            '%s','%s','%d','%s','%s','%s'
        ];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert($t['orders'], $data, $formats);
        if (!$ok) return 0;

        return (int) $wpdb->insert_id;
    }

    public static function insert_order_item($order_id, $item) {
        global $wpdb;
        $t = self::tables();

        $order_id = absint($order_id);
        if (!$order_id) return 0;

        $data = [
            'order_id'           => $order_id,
            'item_id'            => isset($item['item_id']) ? absint($item['item_id']) : 0,
            'item_name_snapshot' => isset($item['item_name_snapshot']) ? sanitize_text_field($item['item_name_snapshot']) : '',
            'qty'                => isset($item['qty']) ? max(1, absint($item['qty'])) : 1,
            'unit_price'         => isset($item['unit_price']) ? (float) $item['unit_price'] : 0,
            'line_total'         => isset($item['line_total']) ? (float) $item['line_total'] : 0,
            'addons_json'        => isset($item['addons']) ? wp_json_encode($item['addons']) : null,
            'notes'              => isset($item['notes']) ? sanitize_textarea_field($item['notes']) : null,
        ];

        $formats = ['%d','%d','%s','%d','%f','%f','%s','%s'];

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $ok = $wpdb->insert($t['order_items'], $data, $formats);
        return $ok ? (int) $wpdb->insert_id : 0;
    }

    public static function log_status($order_id, $old, $new, $changed_by = 0, $note = '') {
        global $wpdb;
        $t = self::tables();
        $order_id = absint($order_id);
        if (!$order_id) return;

        $data = [
            'order_id'   => $order_id,
            'old_status' => $old !== null ? sanitize_key($old) : null,
            'new_status' => sanitize_key($new),
            'changed_by' => absint($changed_by),
            'note'       => $note ? sanitize_textarea_field($note) : null,
            'created_at' => self::now_mysql(),
        ];
        $formats = ['%d','%s','%s','%d','%s','%s'];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert($t['order_log'], $data, $formats);
    }

    public static function update_order_status($order_id, $new_status, $note = '') {
        global $wpdb;
        $t = self::tables();
        $order_id = absint($order_id);
        if (!$order_id) return false;

        $order = self::get_order($order_id);
        if (!$order) return false;

        $old = $order->status;
        $new_status = sanitize_key($new_status);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $ok = $wpdb->update(
            $t['orders'],
            ['status' => $new_status, 'updated_at' => self::now_mysql()],
            ['id' => $order_id],
            ['%s','%s'],
            ['%d']
        );

        if ($ok !== false) {
            self::log_status($order_id, $old, $new_status, get_current_user_id(), $note);
            return true;
        }

        return false;
    }

    public static function get_new_orders_count($since_id = 0) {
        global $wpdb;
        $t = self::tables();
        $since_id = absint($since_id);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$t['orders']} WHERE id > %d",
            $since_id
        ));
    }

    public static function get_pending_orders_count() {
        global $wpdb;
        $t = self::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$t['orders']} WHERE LOWER(status) = %s",
                'pending'
            )
        );
    }

	/**
	 * Count orders by a given status.
	 *
	 * @param string $status
	 * @return int
	 */
	public static function get_status_orders_count($status) {
		$status = strtolower((string) $status);
		if ($status === '') {
			return 0;
		}
		global $wpdb;
		$t = self::tables();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t['orders']} WHERE LOWER(status) = %s",
				$status
			)
		);
	}


	/**
	 * Return all Live Orders tab counters with one database query.
	 *
	 * @return array<string,int>
	 */
	public static function get_live_status_counts() {
		global $wpdb;
		$t = self::tables();
		$counts = [
			'pending_count' => 0,
			'preparing_count' => 0,
			'ready_count' => 0,
			'out_for_delivery_count' => 0,
			'scheduled_count' => 0,
		];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
		$rows = $wpdb->get_results(
			"SELECT status AS order_status, COUNT(*) AS order_count FROM {$t['orders']} WHERE status IN ('pending','preparing','ready','out_for_delivery','scheduled') GROUP BY status",
			ARRAY_A
		);

		if (is_array($rows)) {
			foreach ($rows as $row) {
				$status = isset($row['order_status']) ? sanitize_key((string) $row['order_status']) : '';
				$count = isset($row['order_count']) ? (int) $row['order_count'] : 0;
				if ($status === 'pending') { $counts['pending_count'] = $count; }
				if ($status === 'preparing') { $counts['preparing_count'] = $count; }
				if ($status === 'ready') { $counts['ready_count'] = $count; }
				if ($status === 'out_for_delivery') { $counts['out_for_delivery_count'] = $count; }
				if ($status === 'scheduled') { $counts['scheduled_count'] = $count; }
			}
		}

		return $counts;
	}

	/**
	 * Return Live Orders counters and max id in one lightweight database query.
	 *
	 * @return array<string,int>
	 */
	public static function get_live_meta() {
		global $wpdb;
		$t = self::tables();
		$defaults = [
			'pending_count' => 0,
			'preparing_count' => 0,
			'ready_count' => 0,
			'out_for_delivery_count' => 0,
			'scheduled_count' => 0,
			'max_id' => 0,
		];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
		$row = $wpdb->get_row(
			"SELECT
				COALESCE(MAX(id), 0) AS max_id,
				SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
				SUM(CASE WHEN status = 'preparing' THEN 1 ELSE 0 END) AS preparing_count,
				SUM(CASE WHEN status = 'ready' THEN 1 ELSE 0 END) AS ready_count,
				SUM(CASE WHEN status = 'out_for_delivery' THEN 1 ELSE 0 END) AS out_for_delivery_count,
				SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) AS scheduled_count
			 FROM {$t['orders']}",
			ARRAY_A
		);

		if (!is_array($row)) {
			return $defaults;
		}

		foreach ($defaults as $key => $value) {
			$defaults[$key] = isset($row[$key]) ? (int) $row[$key] : 0;
		}

		return $defaults;
	}

	/**
	 * Return Live Orders polling data in one database query.
	 *
	 * @param int $since_id Last known order id.
	 * @return array<string,int>
	 */
	public static function get_live_poll_summary($since_id = 0) {
		global $wpdb;
		$t = self::tables();
		$since_id = absint($since_id);
		$defaults = [
			'pending_count' => 0,
			'preparing_count' => 0,
			'ready_count' => 0,
			'out_for_delivery_count' => 0,
			'scheduled_count' => 0,
			'max_id' => 0,
			'count_new' => 0,
		];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COALESCE(MAX(id), 0) AS max_id,
					SUM(CASE WHEN id > %d THEN 1 ELSE 0 END) AS count_new,
					SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_count,
					SUM(CASE WHEN status = 'preparing' THEN 1 ELSE 0 END) AS preparing_count,
					SUM(CASE WHEN status = 'ready' THEN 1 ELSE 0 END) AS ready_count,
					SUM(CASE WHEN status = 'out_for_delivery' THEN 1 ELSE 0 END) AS out_for_delivery_count,
					SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) AS scheduled_count
				 FROM {$t['orders']}",
				$since_id
			),
			ARRAY_A
		);

		if (!is_array($row)) {
			return $defaults;
		}

		foreach ($defaults as $key => $value) {
			$defaults[$key] = isset($row[$key]) ? (int) $row[$key] : 0;
		}

		return $defaults;
	}

	/**
	 * Lightweight list for Live Orders cards. Does not run a separate total count.
	 *
	 * @param string $status Order status.
	 * @param int    $per    Maximum rows.
	 * @return array<int,object>
	 */
	public static function list_live_orders($status, $per = 50) {
		global $wpdb;
		$t = self::tables();
		$status = sanitize_key(strtolower((string) $status));
		$per = max(1, min(100, absint($per)));
		if ($status === '') {
			return [];
		}

		$sql = "SELECT id, status, order_type, currency, total, customer_name, customer_phone, created_at, is_preorder, scheduled_for FROM {$t['orders']} WHERE status = %s ORDER BY id DESC LIMIT %d";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
		$orders = $wpdb->get_results($wpdb->prepare($sql, $status, $per));

		return is_array($orders) ? $orders : [];
	}

    
	/**
	 * Move scheduled pre-orders into pending when they are within the preparation window.
	 *
	 * @param int $prep_minutes Minutes before scheduled time to release into Needs Action.
	 * @return int Number of affected rows.
	 */
	public static function release_scheduled_orders($prep_minutes = 30) {
		$prep_minutes = absint($prep_minutes);
		if ($prep_minutes < 0) { $prep_minutes = 0; }
		if (!class_exists('MimaMenu_Working_Hours')) {
			$tz = wp_timezone();
		} else {
			// MimaMenu_Working_Hours::get_timezone() may return a DateTimeZone.
			$tz_raw = MimaMenu_Working_Hours::get_timezone();
			if ($tz_raw instanceof DateTimeZone) {
				$tz = $tz_raw;
			} else {
				$tz_name = is_string($tz_raw) ? $tz_raw : '';
				$tz = $tz_name ? new DateTimeZone($tz_name) : wp_timezone();
			}
		}
		$now = new DateTime('now', $tz);
		$threshold = clone $now;
		$threshold->modify('+' . $prep_minutes . ' minutes');
		$threshold_str = $threshold->format('Y-m-d H:i:s');
		global $wpdb;
		$t = self::tables();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared
		$sql = $wpdb->prepare(
			"UPDATE {$t['orders']} SET status = %s, updated_at = %s WHERE LOWER(status) = %s AND is_preorder = 1 AND scheduled_for IS NOT NULL AND scheduled_for <= %s",
			'pending',
			self::now_mysql(),
			'scheduled',
			$threshold_str
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
		$wpdb->query($sql);
		return (int) $wpdb->rows_affected;
	}

public static function get_max_order_id() {
        global $wpdb;
        $t = self::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        return (int) $wpdb->get_var("SELECT MAX(id) FROM {$t['orders']}");
    }

    public static function list_orders($args = []) {
        global $wpdb;
        $t = self::tables();

        $defaults = [
            'status' => '',
            's'      => '',
            'date_from' => '',
            'date_to'   => '',
            'page'   => 1,
            'per'    => 20,
        ];
        $args = wp_parse_args($args, $defaults);

        $page = max(1, absint($args['page']));
        $per  = max(1, min(100, absint($args['per'])));
        $offset = ($page - 1) * $per;

        $where = '1=1';
        $params = [];

        if (!empty($args['status'])) {
            $where .= ' AND LOWER(status) = %s';
            $params[] = sanitize_key($args['status']);
        }

        if (!empty($args['s'])) {
            $like = '%' . $wpdb->esc_like(sanitize_text_field($args['s'])) . '%';
            $where .= " AND (customer_name LIKE %s OR customer_phone LIKE %s OR customer_email LIKE %s)";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        // Date filtering (admin Order History).
        // Expects YYYY-MM-DD strings. We convert to a safe datetime range.
        $date_from = isset($args['date_from']) ? sanitize_text_field((string) $args['date_from']) : '';
        $date_to = isset($args['date_to']) ? sanitize_text_field((string) $args['date_to']) : '';

        if ($date_from && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
            $where .= ' AND created_at >= %s';
            $params[] = $date_from . ' 00:00:00';
        }

        if ($date_to && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to)) {
            $where .= ' AND created_at <= %s';
            $params[] = $date_to . ' 23:59:59';
        }

        // Total count (for pagination)
        $count_sql = "SELECT COUNT(1) FROM {$t['orders']} WHERE {$where}";
        $count_params = $params;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $total = (int) $wpdb->get_var($wpdb->prepare($count_sql, $count_params));

        // Paged results
        $sql = "SELECT * FROM {$t['orders']} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d";
        $params[] = $per;
        $params[] = $offset;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $orders = $wpdb->get_results($wpdb->prepare($sql, $params));

        return [
            'orders' => is_array($orders) ? $orders : [],
            'total'  => $total,
        ];
    }

    public static function get_zones() {
        global $wpdb;
        $t = self::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        return $wpdb->get_results("SELECT * FROM {$t['zones']} WHERE is_active = 1 ORDER BY sort_order ASC, id ASC");
    }

    public static function upsert_zone($zone_name, $fee, $id = 0) {
        global $wpdb;
        $t = self::tables();

        $id = absint($id);
        $zone_name = sanitize_text_field($zone_name);
        $fee = (float) $fee;

        if ($id) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
            return (bool) $wpdb->update($t['zones'], ['zone_name' => $zone_name, 'fee' => $fee], ['id' => $id], ['%s','%f'], ['%d']);
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        return (bool) $wpdb->insert($t['zones'], ['zone_name' => $zone_name, 'fee' => $fee, 'is_active' => 1, 'sort_order' => 0], ['%s','%f','%d','%d']);
    }
}
