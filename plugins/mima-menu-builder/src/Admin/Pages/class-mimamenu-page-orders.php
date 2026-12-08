<?php
if (!defined('ABSPATH')) exit;

class MimaMenu_Page_Orders {

    private function get_date_button_label($date_from, $date_to) {
        if (empty($date_from) || empty($date_to)) {
            return __('Today', 'mima-menu-builder');
        }

        $today = wp_date('Y-m-d');
        $yesterday = wp_date('Y-m-d', strtotime('-1 day'));
        $week_start = wp_date('Y-m-d', strtotime('monday this week'));
        $month_start = wp_date('Y-m-01');
        $month_end = wp_date('Y-m-t');
        $last_month_start = wp_date('Y-m-01', strtotime('first day of last month'));
        $last_month_end = wp_date('Y-m-t', strtotime('last day of last month'));

        if ($date_from === $today && $date_to === $today) {
            return sprintf(
                /* translators: %s: formatted date for today's orders. */
                __('Today: %s', 'mima-menu-builder'),
                wp_date('M j, Y', strtotime($date_from))
            );
        }
        if ($date_from === $yesterday && $date_to === $yesterday) {
            return sprintf(
                /* translators: %s: formatted date for yesterday's orders. */
                __('Yesterday: %s', 'mima-menu-builder'),
                wp_date('M j, Y', strtotime($date_from))
            );
        }
        if ($date_from === $week_start && $date_to === $today) {
            return __('This week', 'mima-menu-builder');
        }
        if ($date_from === $month_start && $date_to === $month_end) {
            return __('This month', 'mima-menu-builder');
        }
        if ($date_from === $last_month_start && $date_to === $last_month_end) {
            return __('Last month', 'mima-menu-builder');
        }

        return wp_date('M j, Y', strtotime($date_from)) . ' - ' . wp_date('M j, Y', strtotime($date_to));
    }

    public function render() {
        if (!mimamenu_user_can_manage_orders()) {
            echo '<div class="notice notice-error"><p>' . esc_html__('Access denied.', 'mima-menu-builder') . '</p></div>';
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only orders status filter.
        $status = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only orders search filter.
        $s = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only orders date filter.
        $date_from = isset($_GET['date_from']) ? sanitize_text_field(wp_unslash($_GET['date_from'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only orders date filter.
        $date_to = isset($_GET['date_to']) ? sanitize_text_field(wp_unslash($_GET['date_to'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only orders pagination parameter.
        $page = isset($_GET['paged']) ? absint($_GET['paged']) : 1;

        if ($date_from === '' && $date_to === '' && $status === '' && $s === '') {
            $today = wp_date('Y-m-d');
            $date_from = $today;
            $date_to = $today;
        }

        $result = MimaMenu_Orders_DB::list_orders([
            'status' => $status,
            's' => $s,
            'date_from' => $date_from,
            'date_to' => $date_to,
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
        if (!isset($result['total'])) {
            $result['total'] = is_array($result['orders']) ? count($result['orders']) : 0;
        }

        if (!empty($result['orders'][0]->id)) {
            update_user_meta(get_current_user_id(), 'mimamenu_orders_last_seen', (int) $result['orders'][0]->id);
        }

        $total_count = isset($result['total']) ? (int) $result['total'] : 0;
        $total_pages = (int) ceil(max(1, $total_count) / 20);

        $allowed_status = [
            '' => __('All statuses', 'mima-menu-builder'),
            'pending' => __('Pending', 'mima-menu-builder'),
            'accepted' => __('Accepted', 'mima-menu-builder'),
            'preparing' => __('Preparing', 'mima-menu-builder'),
            'ready' => __('Ready', 'mima-menu-builder'),
            'out_for_delivery' => __('On the way', 'mima-menu-builder'),
            'completed' => __('Completed', 'mima-menu-builder'),
            'rejected' => __('Rejected', 'mima-menu-builder'),
            'cancelled' => __('Cancelled', 'mima-menu-builder'),
        ];

        $date_button_label = $this->get_date_button_label($date_from, $date_to);
        $today = wp_date('Y-m-d');
        $week_start = wp_date('Y-m-d', strtotime('monday this week'));
        $month_start = wp_date('Y-m-01');
        $month_end = wp_date('Y-m-t');
        $last_month_start = wp_date('Y-m-01', strtotime('first day of last month'));
        $last_month_end = wp_date('Y-m-t', strtotime('last day of last month'));
        ?>
        <div class="wrap mimamenu-page-wrap ezm-admin ezm-order-history-page">
            <div class="mimamenu-page-header ezm-order-history-header">
                <div>
                    <h1 class="mimamenu-page-title"><?php echo esc_html__('Order History', 'mima-menu-builder'); ?></h1>
                    <div class="mimamenu-subhint"><?php echo esc_html__('Search, filter, and update past orders in one place.', 'mima-menu-builder'); ?></div>
                </div>
                <div class="ezm-order-history-summary">
                    <span class="ezm-order-history-summary-label"><?php echo esc_html__('Orders found', 'mima-menu-builder'); ?></span>
                    <strong><?php echo esc_html(number_format_i18n($total_count)); ?></strong>
                </div>
            </div>

            <div class="mimamenu-card ezm-order-filters-card">
                <form method="get" class="ezm-order-filters-form" id="ezm-order-filters-form">
                    <input type="hidden" name="page" value="mimamenu_orders">
                    <input type="hidden" name="date_from" id="ezm-date-from" value="<?php echo esc_attr($date_from); ?>">
                    <input type="hidden" name="date_to" id="ezm-date-to" value="<?php echo esc_attr($date_to); ?>">

                    <div class="ezm-filter-row ezm-filter-row-top">
                        <div class="ezm-filter-date-wrap">
                            <button type="button" class="ezm-date-trigger" id="ezm-date-trigger" aria-expanded="false" aria-controls="ezm-date-panel">
                                <span class="dashicons dashicons-calendar-alt"></span>
                                <span class="ezm-date-trigger-text"><?php echo esc_html($date_button_label); ?></span>
                                <span class="dashicons dashicons-arrow-down-alt2"></span>
                            </button>

                            <div class="ezm-date-panel" id="ezm-date-panel" hidden>
                                <div class="ezm-date-tabs">
                                    <button type="button" class="ezm-date-tab is-active" data-range="today"><?php echo esc_html__('Today', 'mima-menu-builder'); ?></button>
                                    <button type="button" class="ezm-date-tab" data-range="yesterday"><?php echo esc_html__('Yesterday', 'mima-menu-builder'); ?></button>
                                    <button type="button" class="ezm-date-tab" data-range="this_week"><?php echo esc_html__('This week', 'mima-menu-builder'); ?></button>
                                    <button type="button" class="ezm-date-tab" data-range="this_month"><?php echo esc_html__('This month', 'mima-menu-builder'); ?></button>
                                    <button type="button" class="ezm-date-tab" data-range="last_month"><?php echo esc_html__('Last month', 'mima-menu-builder'); ?></button>
                                    <button type="button" class="ezm-date-tab" data-range="custom"><?php echo esc_html__('Custom', 'mima-menu-builder'); ?></button>
                                </div>

                                <div class="ezm-date-fields">
                                    <div class="ezm-date-field">
                                        <label for="ezm-date-from-picker"><?php echo esc_html__('From', 'mima-menu-builder'); ?></label>
                                        <input type="date" id="ezm-date-from-picker" value="<?php echo esc_attr($date_from); ?>">
                                    </div>
                                    <div class="ezm-date-field">
                                        <label for="ezm-date-to-picker"><?php echo esc_html__('To', 'mima-menu-builder'); ?></label>
                                        <input type="date" id="ezm-date-to-picker" value="<?php echo esc_attr($date_to); ?>">
                                    </div>
                                </div>

                                <div class="ezm-date-actions">
                                    <button type="button" class="em-btn em-btn-ghost ezm-date-cancel"><?php echo esc_html__('Cancel', 'mima-menu-builder'); ?></button>
                                    <button type="button" class="em-btn em-btn-primary ezm-date-apply"><?php echo esc_html__('Apply', 'mima-menu-builder'); ?></button>
                                </div>
                            </div>
                        </div>

                        <div class="ezm-filter-grid">
                            <div class="ezm-filter-field ezm-filter-field-status">
                                <label for="ezm-order-status-filter"><?php echo esc_html__('Status', 'mima-menu-builder'); ?></label>
                                <div class="ezm-select-wrap">
                                    <select name="status" id="ezm-order-status-filter">
                                        <?php foreach ($allowed_status as $k => $label): ?>
                                            <option value="<?php echo esc_attr($k); ?>" <?php selected($status, $k); ?>><?php echo esc_html($label); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="dashicons dashicons-arrow-down-alt2"></span>
                                </div>
                            </div>

                            <div class="ezm-filter-field ezm-filter-field-search">
                                <label for="ezm-order-search"><?php echo esc_html__('Search', 'mima-menu-builder'); ?></label>
                                <input type="search" name="s" id="ezm-order-search" value="<?php echo esc_attr($s); ?>" placeholder="<?php echo esc_attr__('Search name, phone, or email', 'mima-menu-builder'); ?>">
                            </div>
                        </div>

                        <div class="ezm-filter-actions">
                            <button class="em-btn em-btn-primary" type="submit"><?php echo esc_html__('Apply Filters', 'mima-menu-builder'); ?></button>
                            <a class="em-btn em-btn-ghost" href="<?php echo esc_url(admin_url('admin.php?page=mimamenu_orders')); ?>"><?php echo esc_html__('Reset', 'mima-menu-builder'); ?></a>
                        </div>
                    </div>
                </form>
            </div>

            <div class="mimamenu-card" id="em-orders-table-card">
                <div class="mimamenu-card-title"><?php echo esc_html__('Orders', 'mima-menu-builder'); ?></div>

                <div class="mimamenu-table-wrap ezm-order-history-table-wrap">
                    <table class="wp-list-table widefat striped">
                        <thead>
                            <tr>
                                <th><?php echo esc_html__('ID', 'mima-menu-builder'); ?></th>
                                <th><?php echo esc_html__('Type', 'mima-menu-builder'); ?></th>
                                <th><?php echo esc_html__('Customer', 'mima-menu-builder'); ?></th>
                                <th><?php echo esc_html__('Total', 'mima-menu-builder'); ?></th>
                                <th><?php echo esc_html__('Status', 'mima-menu-builder'); ?></th>
                                <th><?php echo esc_html__('Created', 'mima-menu-builder'); ?></th>
                                <th><?php echo esc_html__('Actions', 'mima-menu-builder'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($result['orders'])): ?>
                            <tr><td colspan="7" class="ezm-empty-cell"><?php echo esc_html__('No orders found for this filter.', 'mima-menu-builder'); ?></td></tr>
                        <?php else: foreach ($result['orders'] as $o): ?>
                            <tr data-order-id="<?php echo (int) $o->id; ?>">
                                <td><strong>#<?php echo intval($o->id); ?></strong></td>
                                <td><?php echo esc_html(ucfirst((string) $o->order_type)); ?></td>
                                <td><?php echo esc_html(trim(($o->customer_name ?: '') . ' ' . ($o->customer_phone ?: ''))); ?></td>
                                <td><?php echo esc_html($o->currency . ' ' . number_format((float) $o->total, 2)); ?></td>
                                <td><span class="mimamenu-status-pill status-<?php echo esc_attr($o->status); ?>"><?php echo esc_html($allowed_status[$o->status] ?? ucfirst((string) $o->status)); ?></span></td>
                                <td><?php echo esc_html(class_exists('MimaMenu_Working_Hours') ? MimaMenu_Working_Hours::format_mysql_utc((string) $o->created_at) : (string) $o->created_at); ?></td>
                                <td>
                                    <div class="em-order-actions">
                                        <div class="em-order-actions-row">
                                            <button type="button" class="em-btn em-btn-sm em-blue em-order-view" data-order-id="<?php echo intval($o->id); ?>"><?php echo esc_html__('View', 'mima-menu-builder'); ?></button>
                                            <div class="ezm-select-wrap ezm-select-wrap-inline">
                                                <select class="em-order-status" data-order-id="<?php echo intval($o->id); ?>">
                                                    <?php foreach ($allowed_status as $k => $label): if ($k === '') continue; ?>
                                                        <option value="<?php echo esc_attr($k); ?>" <?php selected($o->status, $k); ?>><?php echo esc_html($label); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <span class="dashicons dashicons-arrow-down-alt2"></span>
                                            </div>
                                            <button type="button" class="em-btn em-btn-sm em-btn-primary em-order-save" data-order-id="<?php echo intval($o->id); ?>"><?php echo esc_html__('Update', 'mima-menu-builder'); ?></button>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php
                if ($total_pages > 1) {
                    $base = add_query_arg([
                        'page' => 'mimamenu_orders',
                        'status' => $status,
                        's' => $s,
                        'date_from' => $date_from,
                        'date_to' => $date_to,
                        'paged' => '%#%'
                    ], admin_url('admin.php'));

                    $pagination_links = paginate_links([
                        'base' => $base,
                        'format' => '',
                        'current' => max(1, $page),
                        'total' => $total_pages,
                        'prev_text' => '&laquo;',
                        'next_text' => '&raquo;',
                    ]);
                    if ($pagination_links) {
                        echo '<div class="ezm-order-pagination">' . wp_kses_post($pagination_links) . '</div>';
                    }
                }
                ?>
            </div>
        </div>

        <script>
            window.MimaMenuOrderHistoryRanges = <?php echo wp_json_encode([
                'today' => ['from' => $today, 'to' => $today],
                'yesterday' => ['from' => wp_date('Y-m-d', strtotime('-1 day')), 'to' => wp_date('Y-m-d', strtotime('-1 day'))],
                'this_week' => ['from' => $week_start, 'to' => $today],
                'this_month' => ['from' => $month_start, 'to' => $month_end],
                'last_month' => ['from' => $last_month_start, 'to' => $last_month_end],
            ]); ?>;
        </script>

        <div id="em-order-modal" class="em-order-modal" style="display:none;">
            <div class="em-order-modal-card">
                <button type="button" class="em-order-modal-close">×</button>
                <div id="em-order-modal-body"></div>
            </div>
        </div>
        <?php
    }
}
