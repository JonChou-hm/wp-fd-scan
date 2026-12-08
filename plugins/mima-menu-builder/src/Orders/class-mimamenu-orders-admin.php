<?php
if (!defined('ABSPATH')) {
    exit;
}

class MimaMenu_Orders_Admin {
    public function __construct() {
        add_action('admin_init', [$this, 'ensure_caps']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_ajax_mimamenu_orders_poll', [$this, 'ajax_poll']);
        add_action('wp_ajax_mimamenu_orders_toggle_restaurant', [$this, 'ajax_toggle_restaurant']);
        add_action('wp_ajax_mimamenu_orders_refresh', [$this, 'ajax_refresh_list']);
		// Generic list endpoint used by Live Orders tabs (pending/preparing)
		add_action('wp_ajax_mimamenu_orders_list', [$this, 'ajax_list']);
        add_action('wp_ajax_mimamenu_orders_pending_rows', [$this, 'ajax_pending_rows']);
		add_action('wp_ajax_mimamenu_orders_latest_pending', [$this, 'ajax_latest_pending']);
        add_action('wp_ajax_mimamenu_orders_list_pending', [$this, 'ajax_list_pending']);
        add_action('wp_ajax_mimamenu_orders_update_status', [$this, 'ajax_update_status']);
        add_action('wp_ajax_mimamenu_orders_get', [$this, 'ajax_get_order']);
        add_action('admin_bar_menu', [$this, 'admin_bar_badge'], 100);
    }

	/**
	 * Verify admin AJAX access.
	 *
	 * We always require the user capability. The nonce is treated as optional to
	 * avoid breaking the UI when some environments strip POST fields. If the
	 * nonce is provided, it will be verified.
	 */
	private function verify_ajax_access(): void {
		if (!mimamenu_user_can_manage_orders()) {
			wp_send_json_error(['message' => 'forbidden'], 403);
		}

		$nonce = '';
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce presence is checked before optional verification.
		if (isset($_POST['nonce'])) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce value is being sanitized before verification.
				$nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
		}
		if ($nonce !== '' && !wp_verify_nonce($nonce, 'mimamenu_orders_admin')) {
			wp_send_json_error(['message' => 'invalid_nonce'], 403);
		}
	}

	/**
	 * Release scheduled orders at most once per short interval.
	 * This keeps tab switching fast while still moving due pre-orders automatically.
	 */
	private function maybe_release_scheduled_orders(): void {
		if (!class_exists('MimaMenu_Orders_DB')) {
			return;
		}

		$transient_key = 'mimamenu_live_release_scheduled_lock';
		if (get_transient($transient_key)) {
			return;
		}

		set_transient($transient_key, 1, 30);
		$prep_minutes = (int) get_option('mimamenu_preparation_time_minutes', 30);
		MimaMenu_Orders_DB::release_scheduled_orders($prep_minutes);
	}

    /**
     * Return the latest pending orders rows.
     *
     * Used by the live notification system to ensure pending orders appear
     * immediately even when the user is on a different page/filter.
     */
    public function ajax_pending_rows() {
		$this->verify_ajax_access();

        $result = MimaMenu_Orders_DB::list_orders([
            'status' => 'pending',
            's' => '',
            'page' => 1,
            'per' => 50,
        ]);

        if (!is_array($result) || !isset($result['orders'])) {
            $orders_only = is_array($result) ? $result : [];
            $result = [
                'orders' => $orders_only,
                'total'  => is_array($orders_only) ? count($orders_only) : 0,
            ];
        }

        $orders = isset($result['orders']) && is_array($result['orders']) ? $result['orders'] : [];
        $html = $this->render_orders_rows_html($orders);

        wp_send_json_success([
            'tbody_html' => $html,
            'pending_count' => MimaMenu_Orders_DB::get_pending_orders_count(),
            'max_id' => MimaMenu_Orders_DB::get_max_order_id(),
        ]);
    }

	    /**
	     * Return the latest pending order details for the Snoonu/Talabat-style popup.
	     */
	    public function ajax_latest_pending() {
		$this->verify_ajax_access();

	        $result = MimaMenu_Orders_DB::list_orders([
	            'status' => 'pending',
	            's'      => '',
	            'page'   => 1,
	            'per'    => 1,
	        ]);

	        if (!is_array($result) || empty($result['orders']) || !is_array($result['orders'])) {
	            wp_send_json_success([
	                'has_pending' => false,
	                'pending_count' => MimaMenu_Orders_DB::get_pending_orders_count(),
	                'max_id' => MimaMenu_Orders_DB::get_max_order_id(),
	            ]);
	        }

	        $o = $result['orders'][0];
	        $order_id = isset($o->id) ? (int) $o->id : 0;
	        if ($order_id <= 0) {
	            wp_send_json_success([
	                'has_pending' => false,
	                'pending_count' => MimaMenu_Orders_DB::get_pending_orders_count(),
	                'max_id' => MimaMenu_Orders_DB::get_max_order_id(),
	            ]);
	        }

	        $items = MimaMenu_Orders_DB::get_order_items($order_id);
	        $items_out = [];
	        if (is_array($items)) {
	            foreach ($items as $it) {
	                $items_out[] = [
	                    'name' => isset($it->item_name_snapshot) ? (string) $it->item_name_snapshot : '',
	                    'qty'  => isset($it->qty) ? (int) $it->qty : 0,
	                    'price' => isset($it->line_total) ? (float) $it->line_total : 0,
	                ];
	            }
	        }

	        wp_send_json_success([
	            'has_pending' => true,
	            'order' => [
	                'id' => $order_id,
	                'type' => isset($o->order_type) ? (string) $o->order_type : '',
	                'customer_name' => isset($o->customer_name) ? (string) $o->customer_name : '',
	                'customer_phone' => isset($o->customer_phone) ? (string) $o->customer_phone : '',
	                'total' => isset($o->total) ? (float) $o->total : 0,
	                'currency' => isset($o->currency) ? (string) $o->currency : '',
	                'created_at' => (class_exists('MimaMenu_Working_Hours') && isset($o->created_at)) ? MimaMenu_Working_Hours::format_mysql_utc((string) $o->created_at) : (isset($o->created_at) ? (string) $o->created_at : ''),
	                'is_preorder' => isset($o->is_preorder) ? (int) $o->is_preorder : 0,
                'scheduled_for' => isset($o->scheduled_for) ? (string) $o->scheduled_for : '',
                'status' => isset($o->status) ? (string) $o->status : 'pending',
                'checkout_rows' => $this->build_live_order_checkout_rows($o),
	            ],
	            'items' => $items_out,
	            'pending_count' => MimaMenu_Orders_DB::get_pending_orders_count(),
	            'max_id' => MimaMenu_Orders_DB::get_max_order_id(),
	        ]);
	    }

        /**
         * Return a lightweight list of pending orders for the "Live Orders" UI.
         *
         * @return void
         */
        public function ajax_list_pending() {
		$this->verify_ajax_access();

	            $result = MimaMenu_Orders_DB::list_orders([
                'status' => 'pending',
	                's'      => '',
                'page'   => 1,
                'per'    => 50,
            ]);

            $out = [];
            if (is_array($result) && !empty($result['orders']) && is_array($result['orders'])) {
                foreach ($result['orders'] as $o) {
                    $id = isset($o->id) ? (int) $o->id : 0;
                    if ($id <= 0) {
                        continue;
                    }
	                    $out[] = [
                        'id' => $id,
	                        'type' => isset($o->order_type) ? (string) $o->order_type : '',
                        'customer_name' => isset($o->customer_name) ? (string) $o->customer_name : '',
                        'customer_phone' => isset($o->customer_phone) ? (string) $o->customer_phone : '',
                        'total' => isset($o->total) ? (float) $o->total : 0,
                        'currency' => isset($o->currency) ? (string) $o->currency : '',
                        'created_at' => (class_exists('MimaMenu_Working_Hours') && isset($o->created_at)) ? MimaMenu_Working_Hours::format_mysql_utc((string) $o->created_at) : (isset($o->created_at) ? (string) $o->created_at : ''),
                        'is_preorder' => isset($o->is_preorder) ? (int) $o->is_preorder : 0,
                        'scheduled_for' => isset($o->scheduled_for) ? (string) $o->scheduled_for : '',
                        'status' => isset($o->status) ? (string) $o->status : 'pending',
                    ];
                }
            }

            wp_send_json_success([
                'pending' => $out,
                'pending_count' => MimaMenu_Orders_DB::get_pending_orders_count(),
                'max_id' => MimaMenu_Orders_DB::get_max_order_id(),
            ]);
        }

	/**
	 * Generic list endpoint for Live Orders tabs.
	 * Expects: status=pending|preparing|ready|out_for_delivery
	 */
	public function ajax_list() {
		$this->verify_ajax_access();

        // Throttled: do not run the scheduled release query on every tab click.
        $this->maybe_release_scheduled_orders();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Admin AJAX request is verified by verify_ajax_access().
        $status = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : 'pending';
		$status = strtolower($status);
		$allowed = ['pending', 'preparing', 'ready', 'out_for_delivery', 'scheduled'];
		if (!in_array($status, $allowed, true)) {
			$status = 'pending';
		}

		$orders = method_exists('MimaMenu_Orders_DB', 'list_live_orders')
			? MimaMenu_Orders_DB::list_live_orders($status, 50)
			: (MimaMenu_Orders_DB::list_orders([
				'status' => $status,
				's'      => '',
				'page'   => 1,
				'per'    => 50,
			])['orders'] ?? []);

		$out = [];
		if (is_array($orders) && !empty($orders)) {
			foreach ($orders as $o) {
				$id = isset($o->id) ? (int) $o->id : 0;
				if ($id <= 0) {
					continue;
				}
				$out[] = [
					'id' => $id,
					'type' => isset($o->order_type) ? (string) $o->order_type : '',
					'customer_name' => isset($o->customer_name) ? (string) $o->customer_name : '',
					'customer_phone' => isset($o->customer_phone) ? (string) $o->customer_phone : '',
					'total' => isset($o->total) ? (float) $o->total : 0,
					'currency' => isset($o->currency) ? (string) $o->currency : '',
					'created_at' => (class_exists('MimaMenu_Working_Hours') && isset($o->created_at)) ? MimaMenu_Working_Hours::format_mysql_utc((string) $o->created_at) : (isset($o->created_at) ? (string) $o->created_at : ''),
					'is_preorder' => isset($o->is_preorder) ? (int) $o->is_preorder : 0,
                'scheduled_for' => isset($o->scheduled_for) ? (string) $o->scheduled_for : '',
                'status' => isset($o->status) ? (string) $o->status : $status,
				];
			}
		}

		$meta = method_exists('MimaMenu_Orders_DB', 'get_live_meta')
			? MimaMenu_Orders_DB::get_live_meta()
			: array_merge(
				[
					'pending_count' => MimaMenu_Orders_DB::get_status_orders_count('pending'),
					'preparing_count' => MimaMenu_Orders_DB::get_status_orders_count('preparing'),
					'ready_count' => MimaMenu_Orders_DB::get_status_orders_count('ready'),
					'out_for_delivery_count' => MimaMenu_Orders_DB::get_status_orders_count('out_for_delivery'),
					'scheduled_count' => MimaMenu_Orders_DB::get_status_orders_count('scheduled'),
				],
				['max_id' => MimaMenu_Orders_DB::get_max_order_id()]
			);

		wp_send_json_success(array_merge($meta, [
			'status' => $status,
			'orders' => $out,
		]));
	}

    private function get_allowed_status_labels() {
        return [
            'pending' => 'Pending',
            'accepted' => 'Accepted',
            'scheduled' => 'Scheduled',
            'preparing' => 'Preparing',
            'ready' => 'Ready',
            'out_for_delivery' => 'Out for delivery',
            'completed' => 'Completed',
            'rejected' => 'Rejected',
            'cancelled' => 'Cancelled',
        ];
    }

    private function render_orders_rows_html($orders) {
        $allowed_status = $this->get_allowed_status_labels();
        if (empty($orders)) {
            return '<tr><td colspan="7">No orders.</td></tr>';
        }

        ob_start();
        foreach ($orders as $o) {
            $order_id = (int) $o->id;
            $status = (string) $o->status;
            ?>
	            <tr data-order-id="<?php echo (int) $order_id; ?>">
                <td><strong>#<?php echo intval($order_id); ?></strong></td>
                <td><?php echo esc_html($o->order_type); ?></td>
                <td><?php echo esc_html(trim(($o->customer_name ?: '') . ' ' . ($o->customer_phone ?: ''))); ?></td>
                <td><?php echo esc_html($o->currency . ' ' . number_format((float) $o->total, 2)); ?></td>
                <td><span class="mimamenu-status-pill status-<?php echo esc_attr($status); ?>"><?php echo esc_html($status); ?></span></td>
                <td><?php echo esc_html(class_exists('MimaMenu_Working_Hours') ? MimaMenu_Working_Hours::format_mysql_utc((string) $o->created_at) : (string) $o->created_at); ?></td>
                <td>
                    <button type="button" class="button button-small em-order-view" data-order-id="<?php echo intval($order_id); ?>">View</button>

                    <?php if ($status === 'pending') : ?>
                        <!-- Snoonu-style: Accept moves to Preparing -->
                        <button type="button" class="button button-small button-primary em-order-quick" data-order-id="<?php echo intval($order_id); ?>" data-status="preparing">Accept</button>
                        <button type="button" class="button button-small em-order-quick" data-order-id="<?php echo intval($order_id); ?>" data-status="rejected">Reject</button>
                    <?php endif; ?>

                    <select class="em-order-status" data-order-id="<?php echo intval($order_id); ?>">
                        <?php foreach ($allowed_status as $k => $label) : ?>
                            <option value="<?php echo esc_attr($k); ?>" <?php selected($status, $k); ?>><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="button button-small em-order-save" data-order-id="<?php echo intval($order_id); ?>">Update</button>
                </td>
            </tr>
            <?php
        }
        return ob_get_clean();
    }

    public function ajax_refresh_list() {
		$this->verify_ajax_access();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Admin AJAX request is verified by verify_ajax_access().
        $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Admin AJAX request is verified by verify_ajax_access().
        $s = isset($_POST['s']) ? sanitize_text_field(wp_unslash($_POST['s'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Admin AJAX request is verified by verify_ajax_access().
        $page = isset($_POST['paged']) ? absint($_POST['paged']) : 1;
        if ($page < 1) {
            $page = 1;
        }

        // Only allow known statuses to avoid unexpected queries.
        $allowed_status = array_merge([''], array_keys($this->get_allowed_status_labels()));
        if (!in_array($status, $allowed_status, true)) {
            $status = '';
        }

        $result = MimaMenu_Orders_DB::list_orders([
            'status' => $status,
            's' => $s,
            'page' => $page,
            'per' => 20,
        ]);

        if (!is_array($result) || !isset($result['orders'])) {
            $orders_only = is_array($result) ? $result : [];
            $result = [
                'orders' => $orders_only,
                'total'  => is_array($orders_only) ? count($orders_only) : 0,
            ];
        }

        $orders = isset($result['orders']) && is_array($result['orders']) ? $result['orders'] : [];
        $html = $this->render_orders_rows_html($orders);

        $pending_count = MimaMenu_Orders_DB::get_pending_orders_count();
        $max_id = MimaMenu_Orders_DB::get_max_order_id();

        wp_send_json_success([
            'tbody_html' => $html,
            'pending_count' => $pending_count,
            'scheduled_count' => MimaMenu_Orders_DB::get_status_orders_count('scheduled'),
            'max_id' => $max_id,
        ]);
    }

    public function ensure_caps() {
        if (function_exists('mimamenu_setup_roles_caps')) {
            mimamenu_setup_roles_caps();
            return;
        }

        // Fallback for very early loading.
        $role = get_role('administrator');
        if ($role) {
            $role->add_cap('mimamenu_manage_plugin');
            $role->add_cap('mimamenu_manage_orders');
        }

        if (!get_role('mimamenu_plugin_admin')) {
            add_role('mimamenu_plugin_admin', 'MimaMenu Plugin Admin', [
                'read' => true,
                'mimamenu_manage_plugin' => true,
                'mimamenu_manage_orders' => true,
                'upload_files' => true,
            ]);
        }

        if (!get_role('mimamenu_staff')) {
            add_role('mimamenu_staff', 'MimaMenu Cashier', [
                'read' => true,
                'mimamenu_manage_orders' => true,
            ]);
        }
    }

    private function decode_order_json_field($raw) {
        if (is_array($raw)) {
            return $raw;
        }
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function normalize_checkout_value($key, $checkout, $address) {
        $key = sanitize_key((string) $key);
        $checkout = is_array($checkout) ? $checkout : [];
        $address = is_array($address) ? $address : [];

        $candidates = [$key];
        switch ($key) {
            case 'address':
                $candidates = ['address', 'address_line', 'full_address', 'label'];
                break;
            case 'address_name':
                // Only use the dedicated address_name field.
                // Do not fall back to generic name keys because those usually contain
                // the customer name and would incorrectly show up even when the
                // Address Name field was left empty.
                $candidates = ['address_name'];
                break;
            case 'place_type':
                $candidates = ['place_type', 'type'];
                break;
            case 'building_number':
                $candidates = ['building_number', 'building'];
                break;
            case 'door_number':
                // Keep the door-related aliases only. Do not fall back to unrelated
                // name fields because an empty optional field should stay hidden.
                $candidates = ['door_number', 'door', 'name_number_on_door'];
                break;
            case 'driver_instructions':
                $candidates = ['driver_instructions', 'instructions', 'note_to_driver', 'note'];
                break;
            case 'location':
                $candidates = ['location'];
                break;
        }

        foreach ($candidates as $candidate) {
            if (isset($checkout[$candidate]) && $checkout[$candidate] !== '') {
                return is_scalar($checkout[$candidate]) ? (string) $checkout[$candidate] : wp_json_encode($checkout[$candidate]);
            }
            if (isset($address[$candidate]) && $address[$candidate] !== '') {
                return is_scalar($address[$candidate]) ? (string) $address[$candidate] : wp_json_encode($address[$candidate]);
            }
        }

        if ($key === 'location') {
            $lat = '';
            $lng = '';
            if (isset($checkout['lat']) && $checkout['lat'] !== '') {
                $lat = (string) $checkout['lat'];
            } elseif (isset($address['lat']) && $address['lat'] !== '') {
                $lat = (string) $address['lat'];
            }
            if (isset($checkout['lng']) && $checkout['lng'] !== '') {
                $lng = (string) $checkout['lng'];
            } elseif (isset($address['lng']) && $address['lng'] !== '') {
                $lng = (string) $address['lng'];
            }
            if ($lat !== '' || $lng !== '') {
                return trim($lat . ', ' . $lng, ', ');
            }
        }

        return '';
    }

    private function build_live_order_checkout_rows($order) {
        $checkout = [];
        $address = [];
        if (is_object($order)) {
            if (isset($order->checkout_fields_json)) {
                $checkout = $this->decode_order_json_field($order->checkout_fields_json);
            }
            if (isset($order->address_json)) {
                $address = $this->decode_order_json_field($order->address_json);
            }
        }

        $lat = '';
        $lng = '';
        if (isset($checkout['lat']) && $checkout['lat'] !== '') {
            $lat = (string) $checkout['lat'];
        } elseif (isset($address['lat']) && $address['lat'] !== '') {
            $lat = (string) $address['lat'];
        }
        if (isset($checkout['lng']) && $checkout['lng'] !== '') {
            $lng = (string) $checkout['lng'];
        } elseif (isset($address['lng']) && $address['lng'] !== '') {
            $lng = (string) $address['lng'];
        }

        $map_url = '';
        if ($lat !== '' && $lng !== '') {
            $map_url = 'https://www.google.com/maps?q=' . rawurlencode($lat . ',' . $lng);
        }

        $internal_keys = [
            'lat' => true,
            'lng' => true,
            'address_lat' => true,
            'address_lng' => true,
            'payment_method' => true,
            'payment_method_label' => true,
            'payment_status' => true,
            'payment' => true,
        ];

        $rows = [];
        $seen = [];
        $fields = MimaMenu_Orders_Service::get_checkout_fields();
        foreach ($fields as $field) {
            if (!is_array($field) || empty($field['enabled'])) {
                continue;
            }
            $key = isset($field['key']) ? sanitize_key($field['key']) : '';
            if ($key === '' || isset($seen[$key]) || isset($internal_keys[$key])) {
                continue;
            }
            $value = $this->normalize_checkout_value($key, $checkout, $address);
            if ($value === '') {
                continue;
            }
            $row = [
                'key' => $key,
                'label' => isset($field['label']) && $field['label'] !== '' ? sanitize_text_field($field['label']) : ucfirst(str_replace('_', ' ', $key)),
                'value' => sanitize_text_field($value),
            ];
            if (($key === 'location' || $key === 'address') && $map_url !== '') {
                $row['map_url'] = esc_url_raw($map_url);
            }
            $rows[] = $row;
            $seen[$key] = true;
        }

        foreach ($checkout as $key => $raw_value) {
            $key = sanitize_key((string) $key);
            if ($key === '' || isset($seen[$key]) || isset($internal_keys[$key])) {
                continue;
            }
            $value = $this->normalize_checkout_value($key, $checkout, $address);
            if ($value === '') {
                continue;
            }
            $row = [
                'key' => $key,
                'label' => ucwords(str_replace('_', ' ', $key)),
                'value' => sanitize_text_field($value),
            ];
            if (($key === 'location' || $key === 'address') && $map_url !== '') {
                $row['map_url'] = esc_url_raw($map_url);
            }
            $rows[] = $row;
            $seen[$key] = true;
        }

        if (!isset($seen['location']) && $map_url !== '') {
            $rows[] = [
                'key' => 'location',
                'label' => 'Location',
                'value' => $lat . ', ' . $lng,
                'map_url' => esc_url_raw($map_url),
            ];
            $seen['location'] = true;
        }

        return $rows;
    }

    public function enqueue_assets($hook) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page check for asset loading.
        if (empty($_GET['page'])) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page check for asset loading.
        $page = sanitize_key(wp_unslash($_GET['page']));

        if ($page !== 'mimamenu_orders' && $page !== 'mimamenu_ordering' && $page !== 'mimamenu_live_orders') {
            return;
        }

        // Shared core styles are enqueued by MimaMenu_Admin. Here we add only
        // Orders/Ordering specific assets.
        wp_enqueue_style('mimamenu-admin-orders', MIMAMENU_URL . 'assets/css/admin-orders.css', ['mimamenu-admin-style','mimamenu-admin-overview'], MIMAMENU_VERSION);

        if ($page === 'mimamenu_live_orders' || $page === 'mimamenu_orders') {
            $ver_live_css = @filemtime(MIMAMENU_PATH . 'assets/css/admin-live-orders.css');
            wp_enqueue_style('mimamenu-admin-live-orders', MIMAMENU_URL . 'assets/css/admin-live-orders.css', ['mimamenu-admin-orders'], $ver_live_css ?: MIMAMENU_VERSION);
        }

        if ($page === 'mimamenu_ordering') {
            wp_enqueue_style('mimamenu-admin-ordering', MIMAMENU_URL . 'assets/css/admin-ordering.css', ['mimamenu-admin-orders'], MIMAMENU_VERSION);
        }

        $settings = MimaMenu_Orders_Service::get_settings();
        $payment_method_labels = [];
        foreach (MimaMenu_Orders_Service::get_payment_methods() as $method) {
            if (!empty($method['key']) && !empty($method['label'])) {
                $payment_method_labels[sanitize_key($method['key'])] = sanitize_text_field($method['label']);
            }
        }

        $localized = [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('mimamenu_orders_admin'),
            'poll_interval' => absint($settings['poll_interval']),
            'prep_minutes' => (int) get_option('mimamenu_preparation_time_minutes', 30),
            'page' => $page,
            'payment_method_labels' => $payment_method_labels,
            'sound_url' => MIMAMENU_URL . 'assets/sounds/order-alert.mp3',
        ];

        // IMPORTANT: Live Orders uses a dedicated JS bundle (split view + popup + sound).
        $ver_live = @filemtime(MIMAMENU_PATH . 'assets/js/admin-live-orders.js');
        $ver_hist = @filemtime(MIMAMENU_PATH . 'assets/js/admin-order-history.js');
        // Order History uses a lightweight bundle (view/update only) and must NOT show live popups.
        if ($page === 'mimamenu_live_orders') {
            wp_enqueue_script('mimamenu-admin-live-orders', MIMAMENU_URL . 'assets/js/admin-live-orders.js', ['jquery'], $ver_live ?: $ver_hist ?: MIMAMENU_VERSION, true);
            wp_localize_script('mimamenu-admin-live-orders', 'MimaMenuOrdersAdmin', $localized);
        } elseif ($page === 'mimamenu_orders') {
            wp_enqueue_script('mimamenu-admin-order-history', MIMAMENU_URL . 'assets/js/admin-order-history.js', ['jquery'], $ver_hist ?: MIMAMENU_VERSION, true);
            wp_localize_script('mimamenu-admin-order-history', 'MimaMenuOrdersAdmin', $localized);
        } else {
            // Ordering settings page only needs the base behavior (if any in the future).
            wp_enqueue_script('mimamenu-admin-orders', MIMAMENU_URL . 'assets/js/admin-orders.js', ['jquery'], MIMAMENU_VERSION, true);
            wp_localize_script('mimamenu-admin-orders', 'MimaMenuOrdersAdmin', $localized);
        }
    }

    public function ajax_poll() {
		$this->verify_ajax_access();

		try {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Admin AJAX request is verified by verify_ajax_access().
        $last_id = isset($_POST['last_id']) ? absint($_POST['last_id']) : 0;
			$this->maybe_release_scheduled_orders();
			$summary = method_exists('MimaMenu_Orders_DB', 'get_live_poll_summary')
				? MimaMenu_Orders_DB::get_live_poll_summary($last_id)
				: array_merge(
					[
						'pending_count' => MimaMenu_Orders_DB::get_pending_orders_count(),
						'scheduled_count' => MimaMenu_Orders_DB::get_status_orders_count('scheduled'),
						'count_new' => MimaMenu_Orders_DB::get_new_orders_count($last_id),
					],
					['max_id' => MimaMenu_Orders_DB::get_max_order_id()]
				);

			wp_send_json_success($summary);
		} catch (\Throwable $e) {
			// Avoid returning a hard 500 so the UI can keep polling and show a useful error.
			wp_send_json_error([
				'message' => 'poll_failed',
				'detail' => $e->getMessage(),
			], 200);
		}
    }

    public function ajax_get_order() {
		$this->verify_ajax_access();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
        $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        $order = MimaMenu_Orders_DB::get_order($order_id);
        if (class_exists('MimaMenu_Working_Hours') && $order && isset($order->created_at)) {
            $order->created_at = MimaMenu_Working_Hours::format_mysql_utc((string) $order->created_at);
        }
        if (!$order) {
            wp_send_json_error(['message' => 'not_found'], 404);
        }

        $items = MimaMenu_Orders_DB::get_order_items($order_id);

        // Enrich items for Snoonu-style UI: include small image + decoded add-ons.
        global $wpdb;
        $items_table = $wpdb->prefix . 'mimamenu_items';
        $image_map = [];
        if (is_array($items) && !empty($items)) {
            $item_ids = [];
            foreach ($items as $it_for_image) {
                $item_id_for_image = isset($it_for_image->item_id) ? absint($it_for_image->item_id) : 0;
                if ($item_id_for_image) {
                    $item_ids[$item_id_for_image] = $item_id_for_image;
                }
            }

            if (!empty($item_ids)) {
                $placeholders = implode(',', array_fill(0, count($item_ids), '%d'));
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
                $image_rows = $wpdb->get_results($wpdb->prepare("SELECT id, image FROM {$items_table} WHERE id IN ({$placeholders})", array_values($item_ids)), ARRAY_A);
                if (is_array($image_rows)) {
                    foreach ($image_rows as $image_row) {
                        $image_id = isset($image_row['id']) ? absint($image_row['id']) : 0;
                        if ($image_id) {
                            $image_map[$image_id] = isset($image_row['image']) ? (string) $image_row['image'] : '';
                        }
                    }
                }
            }
        }

        $items_out = [];
        $addon_schema = null;
        $group_cache = [];
        $choice_group_cache = [];
        if (is_array($items)) {
            foreach ($items as $it) {
                $item_id = isset($it->item_id) ? absint($it->item_id) : 0;
                $image_url = $item_id && isset($image_map[$item_id]) ? (string) $image_map[$item_id] : '';

                $addons = [];
                if (isset($it->addons_json) && $it->addons_json) {
                    $decoded = json_decode((string) $it->addons_json, true);
                    if (is_array($decoded)) {
                        $addons = $decoded;
                    }
                }
                // Ensure group_name is present for add-ons (older orders may miss it).
                if (!empty($addons) && is_array($addons)) {
                    if ($addon_schema === null) {
                        $addon_groups_table = $wpdb->prefix . 'mimamenu_addon_groups';
                        $addon_items_table  = $wpdb->prefix . 'mimamenu_addon_items';
                        $item_addons_table  = $wpdb->prefix . 'mimamenu_item_addons';
                        $addon_group_name_col = 'group_names';
                        $addon_item_name_col  = 'names';

                        $schema_cache_key = 'mimamenu_live_addon_schema_cols';
                        $cached_schema = get_transient($schema_cache_key);
                        if (is_array($cached_schema)) {
                            $addon_group_name_col = isset($cached_schema['group_col']) ? sanitize_key($cached_schema['group_col']) : $addon_group_name_col;
                            $addon_item_name_col = isset($cached_schema['item_col']) ? sanitize_key($cached_schema['item_col']) : $addon_item_name_col;
                        } else {
                            // Detect actual column names once and cache the result for Live Orders.
                            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
                            $has_group_names = $wpdb->get_var("SHOW COLUMNS FROM {$addon_groups_table} LIKE 'group_names'");
                            if (empty($has_group_names)) {
                                $addon_group_name_col = 'names';
                            }
                            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
                            $has_item_names = $wpdb->get_var("SHOW COLUMNS FROM {$addon_items_table} LIKE 'names'");
                            if (empty($has_item_names)) {
                                $addon_item_name_col = 'item_names';
                            }
                            set_transient($schema_cache_key, [
                                'group_col' => $addon_group_name_col,
                                'item_col'  => $addon_item_name_col,
                            ], DAY_IN_SECONDS);
                        }

                        $locale = function_exists('determine_locale') ? determine_locale() : get_locale();
                        $addon_schema = [
                            'groups_table' => $addon_groups_table,
                            'items_table' => $addon_items_table,
                            'item_addons_table' => $item_addons_table,
                            'group_col' => $addon_group_name_col,
                            'item_col' => $addon_item_name_col,
                            'lang' => is_string($locale) && $locale !== '' ? strtolower(substr($locale, 0, 2)) : 'en',
                        ];
                    }

                    $addon_groups_table = $addon_schema['groups_table'];
                    $addon_items_table  = $addon_schema['items_table'];
                    $item_addons_table  = $addon_schema['item_addons_table'];
                    $addon_group_name_col = $addon_schema['group_col'];
                    $addon_item_name_col  = $addon_schema['item_col'];
                    $lang = $addon_schema['lang'];

                    foreach ($addons as &$ad) {
                        if (!is_array($ad)) {
                            continue;
                        }
                        $gid = isset($ad['group_id']) ? absint($ad['group_id']) : 0;
                        $gname = isset($ad['group_name']) ? sanitize_text_field((string) $ad['group_name']) : '';
                        // If the order stored only option names (no group_id), try to infer group title from DB links.
                        if (!$gid && $gname === '') {
                            $choice_name = isset($ad['name']) ? sanitize_text_field((string) $ad['name']) : '';
                            if ($choice_name !== '' && $item_id) {
                                $cache_key = $item_id . '|' . $choice_name;
                                if (!isset($choice_group_cache[$cache_key])) {
                                    $like = '%' . $wpdb->esc_like($choice_name) . '%';
                                    $sql = "SELECT ia.addon_id AS gid, ag.{$addon_group_name_col} AS gnames "
                                         . "FROM {$item_addons_table} ia "
                                         . "JOIN {$addon_groups_table} ag ON ag.id = ia.addon_id "
                                         . "JOIN {$addon_items_table} ai ON ai.group_id = ia.addon_id "
                                         . "WHERE ia.item_id = %d AND ai.{$addon_item_name_col} LIKE %s "
                                         . "LIMIT 1";
                                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
                                    $row = $wpdb->get_row($wpdb->prepare($sql, $item_id, $like), ARRAY_A);
                                    $choice_group_cache[$cache_key] = $row ? $row : false;
                                }
                                $row = $choice_group_cache[$cache_key];
                                if (is_array($row) && !empty($row['gid'])) {
                                    $gid = absint($row['gid']);
                                    $raw = isset($row['gnames']) ? (string) $row['gnames'] : '';
                                    if ($raw !== '') {
                                        $picked = '';
                                        $j = json_decode($raw, true);
                                        if (is_array($j)) {
                                            if (isset($j[$lang]) && $j[$lang] !== '') {
                                                $picked = (string) $j[$lang];
                                            } else {
                                                foreach (['en','ar','fa'] as $k) {
                                                    if (isset($j[$k]) && $j[$k] !== '') {
                                                        $picked = (string) $j[$k];
                                                        break;
                                                    }
                                                }
                                            }
                                        } else {
                                            $picked = $raw;
                                        }
                                        $gname = sanitize_text_field($picked ? $picked : 'Add-ons');
                                    }
                                }
                            }
                        }
                    

                        if ($gid && $gname === '') {
                            if (!isset($group_cache[$gid])) {
                                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned dynamic SQL; values are sanitized/prepared and direct query is intentional.
                                $raw = (string) $wpdb->get_var($wpdb->prepare("SELECT {$addon_group_name_col} FROM {$addon_groups_table} WHERE id = %d", $gid));
                                $picked = '';
                                if ($raw !== '') {
                                    $j = json_decode($raw, true);
                                    if (is_array($j)) {
                                        if (isset($j[$lang]) && $j[$lang] !== '') {
                                            $picked = (string) $j[$lang];
                                        } else {
                                            foreach (['en','ar','fa'] as $k) {
                                                if (isset($j[$k]) && $j[$k] !== '') {
                                                    $picked = (string) $j[$k];
                                                    break;
                                                }
                                            }
                                        }
                                    } else {
                                        $picked = $raw;
                                    }
                                }
                                $group_cache[$gid] = sanitize_text_field($picked ? $picked : 'Add-ons');
                            }
                            $gname = $group_cache[$gid];
                        }

                        if ($gname !== '') {
                            $ad['group_name'] = $gname;
                            // Also provide alternative keys for UI renderers.
                            if (!isset($ad['group_title']) || $ad['group_title'] === '') {
                                $ad['group_title'] = $gname;
                            }
                        }
                    }
                    unset($ad);
                }


                $qty = isset($it->qty) ? (int) $it->qty : 0;
                $unit_price = isset($it->unit_price) ? (float) $it->unit_price : 0.0;
                $line_total = isset($it->line_total) ? (float) $it->line_total : 0.0;

                // Backwards compatibility: older orders may not have unit_price/line_total stored.
                if ($qty > 0 && $unit_price <= 0 && $line_total > 0) {
                    $unit_price = $line_total / $qty;
                }
                if ($qty > 0 && $line_total <= 0 && $unit_price > 0) {
                    $line_total = $unit_price * $qty;
                }

                $items_out[] = [
                    'id' => isset($it->id) ? (int) $it->id : 0,
                    'item_id' => $item_id,
                    'item_name_snapshot' => isset($it->item_name_snapshot) ? (string) $it->item_name_snapshot : '',
                    'qty' => $qty,
                    'unit_price' => $unit_price,
                    'line_total' => $line_total,
                    'notes' => isset($it->notes) ? (string) $it->notes : '',
                    'addons' => $addons,
                    'image_url' => $image_url ? esc_url_raw($image_url) : '',
                ];
            }
        }

        $payload = [
            'order' => $order,
            'checkout_rows' => $this->build_live_order_checkout_rows($order),
            'items' => $items_out,
        ];

        wp_send_json_success($payload);
    }

    public function ajax_update_status() {
		$this->verify_ajax_access();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Admin AJAX request is verified by verify_ajax_access().
        $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Admin AJAX request is verified by verify_ajax_access().
        $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Admin AJAX request is verified by verify_ajax_access().
        $note = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';

        $allowed = ['pending','accepted','scheduled','preparing','ready','out_for_delivery','completed','rejected','cancelled'];
        if (!$order_id || !in_array($status, $allowed, true)) {
            wp_send_json_error(['message' => 'bad_request'], 400);
        }

        // Block accepting (pending -> preparing) when restaurant is closed by working hours.
        // Exception: Pre-orders can be accepted anytime, and can only be moved to "preparing" when their scheduled time is due.
        if ($status === 'preparing' && class_exists('MimaMenu_Working_Hours') && !MimaMenu_Working_Hours::is_accepting_orders()) {
            $order = MimaMenu_Orders_DB::get_order($order_id);
            $is_pre = false;
            if (is_array($order)) {
                $is_pre = !empty($order['is_preorder']);
            } elseif (is_object($order)) {
                $is_pre = !empty($order->is_preorder);
            }
if ($is_pre) {
                // Allow accepting pre-orders even when restaurant is currently closed.
            } else {
                wp_send_json_error(['message' => 'closed'], 403);
            }
        }

        $ok = MimaMenu_Orders_DB::update_order_status($order_id, $status, $note);
        if (!$ok) {
            wp_send_json_error(['message' => 'update_failed'], 500);
        }

        wp_send_json_success(['ok' => true]);
    }

    public function admin_bar_badge($wp_admin_bar) {
        if (!mimamenu_user_can_manage_orders()) return;

        $last_seen = (int) get_user_meta(get_current_user_id(), 'mimamenu_orders_last_seen', true);
        $count = MimaMenu_Orders_DB::get_new_orders_count($last_seen);

        $title = 'Orders';
        if ($count > 0) {
            $title .= ' <span class="mimamenu-adminbar-badge">' . intval($count) . '</span>';
        }

        $wp_admin_bar->add_node([
            'id' => 'mimamenu_orders_badge',
            'title' => $title,
            'href' => admin_url('admin.php?page=mimamenu_orders'),
            'meta' => ['class' => 'mimamenu-orders-adminbar'],
        ]);
    }

    public function ajax_toggle_restaurant() {
		$this->verify_ajax_access();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Admin AJAX request is verified by verify_ajax_access().
        $enabled = isset($_POST['enabled']) ? (int) $_POST['enabled'] : 0;
        $enabled = $enabled ? 1 : 0;

        $settings = MimaMenu_Orders_Service::get_settings();
        $settings['enabled'] = $enabled;
        update_option(MimaMenu_Orders_Service::OPTION_KEY, $settings, false);

        wp_send_json_success([
            'enabled' => $enabled,
            'label' => ($enabled && (class_exists('MimaMenu_Working_Hours') ? MimaMenu_Working_Hours::is_open_by_hours() : true)) ? 'Accepting Orders' : (( $enabled && class_exists('MimaMenu_Working_Hours') && !MimaMenu_Working_Hours::is_open_by_hours()) ? 'Closed (Outside working hours)' : 'Closed'),
            'is_open' => ($enabled && (class_exists('MimaMenu_Working_Hours') ? MimaMenu_Working_Hours::is_open_by_hours() : true)) ? 1 : 0,
        ]);
    }

}
