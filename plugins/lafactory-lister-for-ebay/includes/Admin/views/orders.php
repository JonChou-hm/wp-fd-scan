<?php defined('ABSPATH') || exit;

// The list comes live from eBay (GetOrders) for one account and one period.
// eBay's OrderStatus is read as the merchant needs it: "Completed" means paid,
// "Active" means the buyer has not paid yet.
$orders = (array)($data['orders'] ?? []);
$order_state = static function (array $o): string {
    $status = (string)($o['status'] ?? '');
    if ($status === 'Cancelled' || $status === 'CancelPending') return 'cancelled';
    if (!empty($o['shipped'])) return 'shipped';
    if ($status === 'Completed') return 'paid';
    if ($status === 'InProcess') return 'processing';
    if ($status === 'Active') return 'unpaid';
    return 'other';
};
$state_labels = [
    'unpaid'     => __('Awaiting payment', 'lafactory-lister-for-ebay'),
    'processing' => __('Payment processing', 'lafactory-lister-for-ebay'),
    'paid'       => __('Paid, to ship', 'lafactory-lister-for-ebay'),
    'shipped'    => __('Shipped', 'lafactory-lister-for-ebay'),
    'cancelled'  => __('Cancelled', 'lafactory-lister-for-ebay'),
];
$state_badges = [
    'unpaid' => 'pending', 'processing' => 'pending', 'paid' => 'info',
    'shipped' => 'active', 'cancelled' => 'ended', 'other' => 'inactive',
];
$state_counts = array_fill_keys(['unpaid', 'processing', 'paid', 'shipped', 'cancelled', 'other'], 0);
$revenue = [];
foreach ($orders as $o) {
    $st = $order_state($o);
    $state_counts[$st]++;
    // Revenue counts the money received: paid and shipped orders only.
    if ($st === 'paid' || $st === 'shipped') {
        $cur = (string)($o['currency'] ?? '');
        $revenue[$cur] = ($revenue[$cur] ?? 0) + (float)$o['total'];
    }
}
$money = static function (float $amount, string $currency): string {
    return trim($currency . ' ' . number_format_i18n($amount, 2));
};
$total_orders = (int)($data['total'] ?? count($orders));
?>
<div class="wrap lflister-wrap">

    <!-- Page Header -->
    <div class="lflister-page-header">
        <div class="lflister-page-header-left">
            <div class="lflister-page-icon" style="background:linear-gradient(135deg,var(--lflister-primary),var(--lflister-accent));">
                <span class="dashicons dashicons-cart"></span>
            </div>
            <div>
                <h1 class="lflister-page-title"><?php esc_html_e('eBay Orders', 'lafactory-lister-for-ebay'); ?></h1>
                <p class="lflister-page-subtitle">
                    <?php /* translators: %d: number of days */ printf(esc_html(_n('Last %d day', 'Last %d days', (int)$days, 'lafactory-lister-for-ebay')), (int)$days); ?>
                    <?php if ($orders): ?>
                        - <?php /* translators: %d: number of orders */ printf(esc_html(_n('%d order', '%d orders', $total_orders, 'lafactory-lister-for-ebay')), (int)$total_orders); ?>
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <?php // The account THIS list was loaded for: every action on its rows signs with it, whatever the select below says before Apply. ?>
        <input type="hidden" id="lflister-orders-loaded-account" value="<?php echo (int)$order_account_id; ?>">
        <div class="lflister-page-header-right">
            <form method="get" style="display:flex;gap:6px;align-items:center;"><?php LFLISTER_View_Args::field(); ?>
                <input type="hidden" name="page" value="lflister-orders">
                <label class="screen-reader-text" for="lflister-orders-account"><?php esc_html_e('eBay account', 'lafactory-lister-for-ebay'); ?></label>
                <select name="lflister_account_id" id="lflister-orders-account" style="height:34px;font-size:13px;border-radius:6px;border:1px solid var(--lflister-border);padding:0 8px;">
                    <?php if (!$order_accounts): ?>
                        <option value=""><?php esc_html_e('No account connected', 'lafactory-lister-for-ebay'); ?></option>
                    <?php else: ?>
                        <?php foreach ($order_accounts as $order_account): ?>
                            <?php
                            $order_option_id = (int)($order_account['account_id'] ?? 0);
                            $order_option_name = trim((string)($order_account['label'] ?? ''))
                                ?: trim((string)($order_account['seller_id'] ?? ''))
                                ?: ('#' . $order_option_id);
                            $order_option_mode = (string)($order_account['listing_mode'] ?? 'P') === 'S'
                                ? __('Sandbox', 'lafactory-lister-for-ebay')
                                : __('Production', 'lafactory-lister-for-ebay');
                            ?>
                            <option value="<?php echo esc_attr((string)$order_option_id); ?>" <?php selected($order_account_id, $order_option_id); ?>>
                                <?php echo esc_html(sprintf('%s - %s', $order_option_name, $order_option_mode)); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
                <label class="screen-reader-text" for="lflister-orders-days"><?php esc_html_e('Order period', 'lafactory-lister-for-ebay'); ?></label>
                <select name="days" id="lflister-orders-days" style="height:34px;font-size:13px;border-radius:6px;border:1px solid var(--lflister-border);padding:0 8px;">
                    <?php foreach ([7, 14, 30, 60, 90] as $d): ?>
                        <option value="<?php echo esc_attr($d); ?>" <?php selected($days, $d); ?>><?php /* translators: %d: number of days */ printf(esc_html(_n('%d day', '%d days', $d, 'lafactory-lister-for-ebay')), (int)$d); ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="lflister-btn lflister-btn-ghost lflister-btn-sm"><?php esc_html_e('Filter', 'lafactory-lister-for-ebay'); ?></button>
            </form>
            <?php if ($orders): ?>
            <button type="button" id="lflister-orders-export" class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                <span class="dashicons dashicons-media-spreadsheet" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Export CSV', 'lafactory-lister-for-ebay'); ?>
            </button>
            <?php endif; ?>
            <div style="position:relative;">
                <button type="button" class="lflister-btn lflister-btn-primary lflister-btn-sm lflister-import-orders"
                        title="<?php esc_attr_e('Copy the eBay orders of this account into WooCommerce', 'lafactory-lister-for-ebay'); ?>">
                    <span class="dashicons dashicons-download" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                    <?php esc_html_e('Import Orders', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div class="lflister-import-result" style="position:absolute;right:0;top:40px;min-width:280px;z-index:10;"></div>
            </div>
        </div>
    </div>

    <?php LFLISTER_Admin::show_notice(); ?>

    <?php // The environment of the account this list was loaded for, not the global mode: a production account's orders are real. ?>
    <?php if ((string)((LFLISTER_OAuth::get_account((int)$order_account_id) ?? [])['listing_mode'] ?? '') === 'S'): ?>
    <div class="lflister-card" style="background:linear-gradient(135deg,#fef3c7,#fef9c3);border:1px solid #fcd34d;padding:14px 20px;margin-bottom:16px;display:flex;align-items:center;gap:14px;">
        <span class="dashicons dashicons-info" style="color:#d97706;font-size:20px;width:20px;height:20px;flex-shrink:0;"></span>
        <div>
            <div style="font-weight:700;font-size:13px;color:#92400e;margin-bottom:2px;"><?php esc_html_e('Sandbox Mode Active', 'lafactory-lister-for-ebay'); ?></div>
            <div style="font-size:12px;color:#78350f;line-height:1.5;">
                <?php esc_html_e('You are connected to the eBay Sandbox environment: the orders shown are test orders only.', 'lafactory-lister-for-ebay'); ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-settings&tab=api')); ?>" style="color:#92400e;font-weight:700;margin-left:4px;"><?php esc_html_e('Switch to Production', 'lafactory-lister-for-ebay'); ?> &rarr;</a>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($data['error'])): ?>
        <?php
        $is_auth_error = stripos($data['error'], 'auth') !== false
                      || stripos($data['error'], 'token') !== false
                      || stripos($data['error'], 'expired') !== false;
        ?>
        <div class="lflister-card" style="border-left:4px solid var(--lflister-danger);padding:18px 24px;margin-bottom:20px;background:var(--lflister-danger-bg);">
            <div style="display:flex;align-items:flex-start;gap:14px;">
                <div style="width:40px;height:40px;background:#fecaca;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                    <span class="dashicons dashicons-warning" style="color:var(--lflister-danger);font-size:20px;width:20px;height:20px;"></span>
                </div>
                <div style="flex:1;">
                    <div style="font-weight:700;font-size:14px;color:#991b1b;margin-bottom:4px;">
                        <?php echo $is_auth_error ? esc_html__('Authentication Error', 'lafactory-lister-for-ebay') : esc_html__('eBay API Error', 'lafactory-lister-for-ebay'); ?>
                    </div>
                    <div style="font-size:13px;color:#7f1d1d;margin-bottom:12px;line-height:1.5;">
                        <?php echo esc_html(mb_substr($data['error'], 0, 200)); ?>
                    </div>
                    <?php if ($is_auth_error): ?>
                    <details style="margin-bottom:14px;">
                        <summary style="cursor:pointer;font-size:12px;font-weight:700;color:#991b1b;margin-bottom:6px;text-transform:uppercase;letter-spacing:.4px;">
                            <?php esc_html_e('Steps to Reconnect', 'lafactory-lister-for-ebay'); ?>
                        </summary>
                        <div style="padding:12px 14px;background:#fff5f5;border:1px solid #fecaca;border-radius:var(--lflister-radius-sm);">
                            <ol style="margin:0;padding-left:18px;font-size:12px;color:#7f1d1d;line-height:1.8;">
                                <li><?php esc_html_e('Go to Settings > Accounts', 'lafactory-lister-for-ebay'); ?></li>
                                <li><?php esc_html_e('Click "Connect eBay Account" and authorize', 'lafactory-lister-for-ebay'); ?></li>
                                <li><?php esc_html_e('Return to this page: the orders are read from eBay again', 'lafactory-lister-for-ebay'); ?></li>
                            </ol>
                        </div>
                    </details>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                        <a href="<?php echo esc_url(LFLISTER_View_Args::sign(add_query_arg([]))); ?>" class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                            <span class="dashicons dashicons-update" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                            <?php esc_html_e('Retry Connection', 'lafactory-lister-for-ebay'); ?>
                        </a>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-settings&tab=accounts')); ?>"
                           class="lflister-btn lflister-btn-danger lflister-btn-sm">
                            <span class="dashicons dashicons-admin-network" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                            <?php esc_html_e('Reconnect eBay Account', 'lafactory-lister-for-ebay'); ?>
                        </a>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-settings&tab=api')); ?>"
                           class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                            <?php esc_html_e('Check API Settings', 'lafactory-lister-for-ebay'); ?>
                        </a>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$orders && empty($data['error'])): ?>
        <div class="lflister-card" style="margin-bottom:20px;">
            <div class="lflister-empty" style="padding:10px 0 0;">
                <div class="lflister-empty-icon"><span class="dashicons dashicons-cart" style="margin:0;color:#94a3b8;font-size:28px;width:28px;height:28px;"></span></div>
                <h3><?php esc_html_e('No orders found', 'lafactory-lister-for-ebay'); ?></h3>
                <p><?php /* translators: %d: number of days */ printf(esc_html(_n('eBay returned no order for this account in the last %d day.', 'eBay returned no order for this account in the last %d days.', (int)$days, 'lafactory-lister-for-ebay')), (int)$days); ?></p>
                <?php
                $last_checked = (int)get_option('lflister_orders_last_checked', 0);
                ?>
                <p style="font-size:12px;color:var(--lflister-text-muted);">
                    <?php
                    if ($last_checked > 0) {
                        /* translators: %s: time since the last order import, such as "3 hours" */
                        printf(esc_html__('Last import into WooCommerce: %s ago', 'lafactory-lister-for-ebay'), esc_html(human_time_diff($last_checked, time())));
                    } else {
                        esc_html_e('No order has been imported into WooCommerce yet.', 'lafactory-lister-for-ebay');
                    }
                    ?>
                </p>
                <button type="button" class="lflister-btn lflister-btn-primary lflister-import-orders lflister-import-now-btn" style="margin-top:4px;">
                    <span class="lflister-btn-label">
                        <span class="dashicons dashicons-download" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                        <?php esc_html_e('Import Now', 'lafactory-lister-for-ebay'); ?>
                    </span>
                    <span class="lflister-btn-loading" style="display:none;">
                        <span class="lflister-spinner"></span>
                        <?php esc_html_e('Importing...', 'lafactory-lister-for-ebay'); ?>
                    </span>
                </button>
                <div class="lflister-import-result" style="margin-top:12px;min-width:300px;"></div>
            </div>
        </div>
    <?php elseif ($orders): ?>

        <!-- Order KPIs -->
        <div class="lflister-grid-4" style="margin-bottom:<?php echo ($data['pages'] ?? 1) > 1 ? '6px' : '20px'; ?>;">
            <div class="lflister-kpi-card lflister-animate-in">
                <div class="lflister-kpi-icon lflister-kpi-icon-blue"><span class="dashicons dashicons-cart"></span></div>
                <div class="lflister-kpi-value"><?php echo esc_html(number_format_i18n($total_orders)); ?></div>
                <div class="lflister-kpi-label"><?php esc_html_e('Orders', 'lafactory-lister-for-ebay'); ?></div>
            </div>
            <div class="lflister-kpi-card kpi-success lflister-animate-in">
                <div class="lflister-kpi-icon lflister-kpi-icon-green"><span class="dashicons dashicons-money-alt"></span></div>
                <div class="lflister-kpi-value" style="color:var(--lflister-success);<?php echo count($revenue) > 1 ? 'font-size:15px;' : ''; ?>">
                    <?php
                    $revenue_parts = [];
                    foreach ($revenue as $cur => $amount) {
                        $revenue_parts[] = $money((float)$amount, (string)$cur);
                    }
                    echo esc_html($revenue_parts ? implode(' + ', $revenue_parts) : number_format_i18n(0, 2));
                    ?>
                </div>
                <div class="lflister-kpi-label" title="<?php esc_attr_e('Paid and shipped orders', 'lafactory-lister-for-ebay'); ?>"><?php esc_html_e('Revenue', 'lafactory-lister-for-ebay'); ?></div>
            </div>
            <div class="lflister-kpi-card kpi-warning lflister-animate-in">
                <div class="lflister-kpi-icon lflister-kpi-icon-yellow"><span class="dashicons dashicons-archive"></span></div>
                <div class="lflister-kpi-value" style="color:var(--lflister-warning);"><?php echo esc_html(number_format_i18n($state_counts['paid'])); ?></div>
                <div class="lflister-kpi-label"><?php esc_html_e('Paid, to ship', 'lafactory-lister-for-ebay'); ?></div>
            </div>
            <div class="lflister-kpi-card lflister-animate-in">
                <div class="lflister-kpi-icon lflister-kpi-icon-yellow"><span class="dashicons dashicons-clock"></span></div>
                <div class="lflister-kpi-value"><?php echo esc_html(number_format_i18n($state_counts['unpaid'] + $state_counts['processing'])); ?></div>
                <div class="lflister-kpi-label"><?php esc_html_e('Awaiting payment', 'lafactory-lister-for-ebay'); ?></div>
            </div>
        </div>
        <?php if (($data['pages'] ?? 1) > 1): ?>
            <p style="font-size:11px;color:var(--lflister-text-muted);margin:0 0 16px;">
                <?php /* translators: %d: number of orders on the current page */ printf(esc_html(_n('Revenue and status counts cover the %d order on this page.', 'Revenue and status counts cover the %d orders on this page.', count($orders), 'lafactory-lister-for-ebay')), (int)count($orders)); ?>
            </p>
        <?php endif; ?>

        <!-- Shipping urgency strip -->
        <?php
        // The handling time lives on the templates: the strip takes the
        // longest one the shop actually publishes with, because that is the
        // promise it has to keep. Two days when no active template sets one.
        global $wpdb;
        $lflister_handling_days = (int)$wpdb->get_var(
            "SELECT MAX(dispatch_days) FROM {$wpdb->prefix}lflister_templates WHERE deleted_at IS NULL AND status = 'A'"
        );
        if ($lflister_handling_days < 1) {
            $lflister_handling_days = 2;
        }
        // Only a PAID order waits for its parcel: an unpaid one is not shipped.
        $urgent_orders = array_filter($orders, function ($o) use ($order_state, $lflister_handling_days) {
            if ($order_state($o) !== 'paid') return false;
            $created_ts = !empty($o['created']) ? (int)strtotime((string)$o['created']) : 0;
            return $created_ts > 0 && time() > ($created_ts + ($lflister_handling_days - 1) * DAY_IN_SECONDS);
        });
        if (!empty($urgent_orders)):
        ?>
        <div style="background:linear-gradient(135deg,#fef3c7,#fef9c3);border:1px solid #fcd34d;border-radius:var(--lflister-radius);padding:12px 18px;margin-bottom:16px;display:flex;align-items:center;gap:12px;">
            <div style="width:34px;height:34px;background:#fde68a;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <span class="dashicons dashicons-flag" style="color:#d97706;font-size:16px;width:16px;height:16px;"></span>
            </div>
            <div>
                <div style="font-size:13px;font-weight:700;color:#92400e;"><?php /* translators: %d: number of paid orders */ printf(esc_html(_n('%d paid order is due for shipment within a day', '%d paid orders are due for shipment within a day', count($urgent_orders), 'lafactory-lister-for-ebay')), (int)count($urgent_orders)); ?></div>
                <div style="font-size:11px;color:#78350f;margin-top:2px;">
                    <?php /* translators: %d: handling time in days */ printf(esc_html(_n('Counted from the order date with a handling time of %d day, the longest set on your active templates. Late shipments affect your eBay seller performance.', 'Counted from the order date with a handling time of %d days, the longest set on your active templates. Late shipments affect your eBay seller performance.', $lflister_handling_days, 'lafactory-lister-for-ebay')), (int)$lflister_handling_days); ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Bulk action bar (shown when orders selected) -->
        <div id="lflister-orders-bulk-bar" style="display:none;background:var(--lflister-primary);color:#fff;border-radius:8px;padding:10px 16px;margin-bottom:10px;align-items:center;gap:12px;animation:lflister-slidedown .2s ease;">
            <span id="lflister-orders-selected-count" style="font-weight:700;font-size:13px;"></span>
            <button type="button" id="lflister-bulk-mark-shipped" class="lflister-btn lflister-btn-sm" style="background:rgba(255,255,255,.2);color:#fff;border-color:rgba(255,255,255,.3);">
                <span class="dashicons dashicons-airplane" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                <?php esc_html_e('Mark Shipped', 'lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" id="lflister-orders-deselect" style="background:none;border:none;color:rgba(255,255,255,.7);font-size:12px;cursor:pointer;margin-left:auto;">
                <?php esc_html_e('Cancel', 'lafactory-lister-for-ebay'); ?>
            </button>
        </div>

        <!-- Orders toolbar: search + status filter -->
        <div class="lflister-toolbar" style="padding:12px 0;">
            <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                <button type="button" class="lflister-filter-pill active" data-filter="all"><?php esc_html_e('All', 'lafactory-lister-for-ebay'); ?> <span class="lflister-tab-count"><?php echo esc_html(count($orders)); ?></span></button>
                <?php foreach (['paid', 'unpaid', 'shipped', 'cancelled'] as $pill): ?>
                    <?php
                    $pill_count = $state_counts[$pill] + ($pill === 'unpaid' ? $state_counts['processing'] : 0);
                    if ($pill_count === 0) continue;
                    ?>
                    <button type="button" class="lflister-filter-pill" data-filter="<?php echo esc_attr($pill); ?>"><?php echo esc_html($state_labels[$pill]); ?> <span class="lflister-tab-count"><?php echo esc_html($pill_count); ?></span></button>
                <?php endforeach; ?>
            </div>
            <div class="lflister-toolbar-right">
                <div class="lflister-search-box">
                    <label for="lflister-orders-search" class="screen-reader-text"><?php esc_html_e('Search orders', 'lafactory-lister-for-ebay'); ?></label>
                    <input type="text" id="lflister-orders-search" placeholder="<?php esc_attr_e('Search orders, buyers...', 'lafactory-lister-for-ebay'); ?>">
                    <span class="dashicons dashicons-search" style="font-size:14px;width:14px;height:14px;" aria-hidden="true"></span>
                </div>
                <button type="button" class="lflister-print-btn">
                    <span class="dashicons dashicons-printer" style="font-size:14px;width:14px;height:14px;"></span>
                    <?php esc_html_e('Print', 'lafactory-lister-for-ebay'); ?>
                </button>
            </div>
        </div>

        <div class="lflister-table-wrap">
            <table class="lflister-table" id="lflister-orders-table">
                <thead>
                    <tr>
                        <th style="width:36px;padding-left:12px;"><input type="checkbox" id="lflister-orders-select-all" aria-label="<?php esc_attr_e('Select every paid order to ship', 'lafactory-lister-for-ebay'); ?>" title="<?php esc_attr_e('Select every paid order to ship', 'lafactory-lister-for-ebay'); ?>"></th>
                        <th><?php esc_html_e('Order ID', 'lafactory-lister-for-ebay'); ?></th>
                        <th><?php esc_html_e('Buyer', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:110px;"><?php esc_html_e('Total', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:60px;text-align:center;"><?php esc_html_e('Items', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:130px;"><?php esc_html_e('Status', 'lafactory-lister-for-ebay'); ?></th>
                        <th class="lflister-col-date" style="width:120px;"><?php esc_html_e('Date', 'lafactory-lister-for-ebay'); ?></th>
                        <th class="lflister-col-actions" style="width:140px;"><?php esc_html_e('Actions', 'lafactory-lister-for-ebay'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($orders as $order):
                    $state = $order_state($order);
                    $status_label = $state_labels[$state] ?? (string)$order['status'];
                    if ((string)$order['status'] === 'CancelPending') {
                        $status_label = __('Cancellation pending', 'lafactory-lister-for-ebay');
                    }
                    $created_ts = !empty($order['created']) ? (int)strtotime((string)$order['created']) : 0;
                    $created_label = $created_ts > 0 ? wp_date((string)get_option('date_format'), $created_ts) : '';
                    $currency = (string)($order['currency'] ?? '');
                    $total_label = $money((float)$order['total'], $currency);
                ?>
                    <tr data-order-id="<?php echo esc_attr($order['order_id']); ?>"
                        data-state="<?php echo esc_attr($state === 'processing' ? 'unpaid' : $state); ?>"
                        data-buyer="<?php echo esc_attr($order['buyer']); ?>"
                        data-total="<?php echo esc_attr(number_format((float)$order['total'], 2, '.', '')); ?>"
                        data-currency="<?php echo esc_attr($currency); ?>"
                        data-items="<?php echo (int)$order['items_count']; ?>"
                        data-status="<?php echo esc_attr($status_label); ?>"
                        data-date="<?php echo esc_attr($created_ts > 0 ? wp_date('Y-m-d', $created_ts) : ''); ?>"
                        data-tracking="<?php echo esc_attr($order['tracking_number'] ?? ''); ?>">
                        <td style="padding-left:12px;">
                            <?php if ($state === 'paid'): ?>
                                <input type="checkbox" class="lflister-order-check" value="<?php echo esc_attr($order['order_id']); ?>"
                                       aria-label="<?php /* translators: %s: eBay order ID */ echo esc_attr(sprintf(__('Select order %s', 'lafactory-lister-for-ebay'), $order['order_id'])); ?>">
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="font-family:monospace;font-size:12px;color:var(--lflister-text-muted);" title="<?php echo esc_attr($order['order_id']); ?>">
                                #<?php echo esc_html(substr($order['order_id'], -10)); ?>
                            </div>
                            <?php
                            $wc_order_id = LFLISTER_DB::get_wc_order_by_ebay_id($order['order_id'], (int)$order_account_id);
                            $wc_order = $wc_order_id && function_exists('wc_get_order') ? wc_get_order($wc_order_id) : null;
                            if ($wc_order): ?>
                                <a href="<?php echo esc_url($wc_order->get_edit_order_url()); ?>"
                                   style="font-size:11px;color:var(--lflister-primary);" target="_blank" rel="noopener noreferrer">
                                    <?php /* translators: %d: WooCommerce order number */ printf(esc_html__('WooCommerce #%d', 'lafactory-lister-for-ebay'), (int)$wc_order_id); ?> <span class="dashicons dashicons-external" style="font-size:10px;width:10px;height:10px;"></span>
                                </a>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="font-weight:600;font-size:13px;"><?php echo esc_html($order['buyer']); ?></div>
                        </td>
                        <td style="font-weight:700;font-size:14px;">
                            <?php echo esc_html($total_label); ?>
                            <?php if (!empty($order['tracking_number'])): ?>
                            <div style="display:flex;align-items:center;gap:4px;margin-top:3px;">
                                <span class="dashicons dashicons-location-alt" style="font-size:10px;width:10px;height:10px;color:var(--lflister-success);"></span>
                                <span style="font-family:monospace;font-size:10px;color:var(--lflister-success);font-weight:600;" title="<?php echo esc_attr($order['carrier'] ?? ''); ?>"><?php echo esc_html(substr($order['tracking_number'], 0, 20)); ?></span>
                                <button type="button" class="lflister-copy-tracking" data-tracking="<?php echo esc_attr($order['tracking_number']); ?>" style="background:none;border:none;cursor:pointer;padding:0;" title="<?php esc_attr_e('Copy tracking number', 'lafactory-lister-for-ebay'); ?>" aria-label="<?php esc_attr_e('Copy tracking number', 'lafactory-lister-for-ebay'); ?>">
                                    <span class="dashicons dashicons-clipboard" style="font-size:10px;width:10px;height:10px;color:var(--lflister-text-muted);"></span>
                                </button>
                            </div>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:center;"><?php echo (int)$order['items_count']; ?></td>
                        <td>
                            <span class="lflister-badge lflister-badge-<?php echo esc_attr($state_badges[$state]); ?>">
                                <?php echo esc_html($status_label); ?>
                            </span>
                        </td>
                        <td class="lflister-col-date" style="font-size:12px;color:var(--lflister-text-muted);">
                            <?php echo esc_html($created_label); ?>
                        </td>
                        <td class="lflister-col-actions">
                            <div style="display:flex;gap:4px;justify-content:flex-end;flex-wrap:wrap;">
                                <?php if ($state === 'paid'): ?>
                                    <!-- Ship with tracking number inline: only a paid order is shipped. -->
                                    <div class="lflister-ship-wrap" style="display:contents;">
                                        <button type="button"
                                                class="lflister-btn lflister-btn-success lflister-btn-sm lflister-ship-open"
                                                data-order-id="<?php echo esc_attr($order['order_id']); ?>"
                                                title="<?php esc_attr_e('Mark as shipped (with tracking)', 'lafactory-lister-for-ebay'); ?>">
                                            <span class="dashicons dashicons-airplane" style="font-size:12px;width:12px;height:12px;margin-top:1px;"></span>
                                            <?php esc_html_e('Ship', 'lafactory-lister-for-ebay'); ?>
                                        </button>
                                        <div class="lflister-tracking-form" data-order-id="<?php echo esc_attr($order['order_id']); ?>"
                                             style="display:none;position:absolute;right:0;z-index:50;background:var(--lflister-white);border:1px solid var(--lflister-border);border-radius:var(--lflister-radius);padding:12px;box-shadow:var(--lflister-shadow-lg);min-width:260px;">
                                            <div style="font-size:12px;font-weight:600;margin-bottom:8px;color:var(--lflister-text);">
                                                <span class="dashicons dashicons-airplane" style="font-size:13px;width:13px;height:13px;color:var(--lflister-success);"></span>
                                                <?php esc_html_e('Mark Shipped', 'lafactory-lister-for-ebay'); ?>
                                            </div>
                                            <input type="text" class="lflister-form-control lflister-tracking-number"
                                                   aria-label="<?php esc_attr_e('Tracking number', 'lafactory-lister-for-ebay'); ?>"
                                                   placeholder="<?php esc_attr_e('Tracking number (optional)', 'lafactory-lister-for-ebay'); ?>"
                                                   style="font-size:12px;height:32px;margin-bottom:8px;">
                                            <select class="lflister-form-control lflister-tracking-carrier" aria-label="<?php esc_attr_e('Carrier', 'lafactory-lister-for-ebay'); ?>" style="font-size:12px;height:32px;margin-bottom:8px;">
                                                <option value=""><?php esc_html_e('Carrier (optional)', 'lafactory-lister-for-ebay'); ?></option>
                                                <?php foreach (($carriers ?: ['USPS', 'UPS', 'FedEx', 'DHL']) as $carrier_name): ?>
                                                    <option value="<?php echo esc_attr($carrier_name); ?>"><?php echo esc_html($carrier_name); ?></option>
                                                <?php endforeach; ?>
                                                <option value="Other"><?php esc_html_e('Other', 'lafactory-lister-for-ebay'); ?></option>
                                            </select>
                                            <div style="display:flex;gap:6px;">
                                                <button type="button" class="lflister-btn lflister-btn-success lflister-btn-sm lflister-mark-shipped-confirm"
                                                        data-order-id="<?php echo esc_attr($order['order_id']); ?>"
                                                        style="flex:1;">
                                                    <?php esc_html_e('Confirm Ship', 'lafactory-lister-for-ebay'); ?>
                                                </button>
                                                <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-tracking-cancel" style="padding:5px 8px;" aria-label="<?php esc_attr_e('Close', 'lafactory-lister-for-ebay'); ?>">
                                                    <span class="dashicons dashicons-no-alt" style="font-size:13px;width:13px;height:13px;margin:0;"></span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <?php if (in_array($state, ['unpaid', 'processing', 'paid'], true)): ?>
                                    <?php /* The cancel reason is chosen explicitly: the
                                            server default would be "OutOfStock", the only
                                            reason that leaves a DEFECT against the seller on
                                            their eBay rating, and cancelling for a polite
                                            customer must not cost a penalty. A shipped order
                                            is not cancelled, it is refunded. */ ?>
                                    <div class="lflister-cancel-wrap" style="display:contents;">
                                        <button type="button"
                                                class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-cancel-open"
                                                data-order-id="<?php echo esc_attr($order['order_id']); ?>"
                                                title="<?php esc_attr_e('Cancel order', 'lafactory-lister-for-ebay'); ?>">
                                            <?php esc_html_e('Cancel', 'lafactory-lister-for-ebay'); ?>
                                        </button>
                                        <div class="lflister-cancel-form" data-order-id="<?php echo esc_attr($order['order_id']); ?>"
                                             style="display:none;position:absolute;right:0;z-index:50;background:var(--lflister-white);border:1px solid var(--lflister-border);border-radius:var(--lflister-radius);padding:12px;box-shadow:var(--lflister-shadow-lg);min-width:280px;">
                                            <div style="font-size:12px;font-weight:600;margin-bottom:8px;color:var(--lflister-text);">
                                                <?php esc_html_e('Cancel order', 'lafactory-lister-for-ebay'); ?>
                                            </div>
                                            <select class="lflister-form-control lflister-cancel-reason" aria-label="<?php esc_attr_e('Cancellation reason', 'lafactory-lister-for-ebay'); ?>" style="font-size:12px;height:32px;margin-bottom:6px;">
                                                <option value="BUYER_ASKED_CANCEL"><?php esc_html_e('The buyer asked to cancel', 'lafactory-lister-for-ebay'); ?></option>
                                                <option value="ADDRESS_ISSUES"><?php esc_html_e('Problem with the shipping address', 'lafactory-lister-for-ebay'); ?></option>
                                                <?php if ($state !== 'paid'): ?>
                                                <option value="ORDER_UNPAID"><?php esc_html_e('The buyer has not paid', 'lafactory-lister-for-ebay'); ?></option>
                                                <?php endif; ?>
                                                <option value="OUT_OF_STOCK_OR_CANNOT_FULFILL"><?php esc_html_e('Out of stock or cannot be fulfilled', 'lafactory-lister-for-ebay'); ?></option>
                                            </select>
                                            <div style="font-size:11px;color:var(--lflister-text-muted);margin-bottom:8px;">
                                                <?php esc_html_e('Only "Out of stock or cannot be fulfilled" leaves a defect on your seller record.', 'lafactory-lister-for-ebay'); ?>
                                            </div>
                                            <div style="display:flex;gap:6px;">
                                                <button type="button" class="lflister-btn lflister-btn-danger lflister-btn-sm lflister-cancel-confirm"
                                                        data-order-id="<?php echo esc_attr($order['order_id']); ?>"
                                                        style="flex:1;">
                                                    <?php esc_html_e('Cancel on eBay', 'lafactory-lister-for-ebay'); ?>
                                                </button>
                                                <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-cancel-close" style="padding:5px 8px;" aria-label="<?php esc_attr_e('Close', 'lafactory-lister-for-ebay'); ?>">
                                                    <span class="dashicons dashicons-no-alt" style="font-size:13px;width:13px;height:13px;margin:0;"></span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                <?php if ($state === 'paid' || $state === 'shipped'): ?>
                                <?php /* Refund from the admin through LFLISTER_Orders::refund(),
                                        for an order the buyer has paid. The amount is
                                        optional: empty = full refund. */ ?>
                                <div class="lflister-refund-wrap" style="display:contents;">
                                    <button type="button"
                                            class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-refund-open"
                                            data-order-id="<?php echo esc_attr($order['order_id']); ?>"
                                            title="<?php esc_attr_e('Refund order', 'lafactory-lister-for-ebay'); ?>">
                                        <?php esc_html_e('Refund', 'lafactory-lister-for-ebay'); ?>
                                    </button>
                                    <div class="lflister-refund-form" data-order-id="<?php echo esc_attr($order['order_id']); ?>"
                                         style="display:none;position:absolute;right:0;z-index:50;background:var(--lflister-white);border:1px solid var(--lflister-border);border-radius:var(--lflister-radius);padding:12px;box-shadow:var(--lflister-shadow-lg);min-width:260px;">
                                        <div style="font-size:12px;font-weight:600;margin-bottom:8px;color:var(--lflister-text);">
                                            <?php esc_html_e('Refund order', 'lafactory-lister-for-ebay'); ?>
                                        </div>
                                        <input type="text" class="lflister-form-control lflister-refund-amount" inputmode="decimal"
                                               aria-label="<?php esc_attr_e('Refund amount', 'lafactory-lister-for-ebay'); ?>"
                                               placeholder="<?php esc_attr_e('Leave empty to refund the full order', 'lafactory-lister-for-ebay'); ?>"
                                               style="font-size:12px;height:32px;margin-bottom:8px;">
                                        <select class="lflister-form-control lflister-refund-reason" aria-label="<?php esc_attr_e('Refund reason', 'lafactory-lister-for-ebay'); ?>" style="font-size:12px;height:32px;margin-bottom:8px;">
                                            <option value="CustomersRemorse"><?php esc_html_e('The buyer changed their mind', 'lafactory-lister-for-ebay'); ?></option>
                                            <option value="ItemNotReceived"><?php esc_html_e('Item not received', 'lafactory-lister-for-ebay'); ?></option>
                                            <option value="ItemNotAsDescribed"><?php esc_html_e('Item not as described', 'lafactory-lister-for-ebay'); ?></option>
                                            <option value="Other"><?php esc_html_e('Other', 'lafactory-lister-for-ebay'); ?></option>
                                        </select>
                                        <div style="font-size:11px;color:var(--lflister-text-muted);margin-bottom:8px;">
                                            <?php /* translators: %s: order total with currency */ printf(esc_html__('Order total: %s', 'lafactory-lister-for-ebay'), esc_html($total_label)); ?>
                                        </div>
                                        <div style="display:flex;gap:6px;">
                                            <button type="button" class="lflister-btn lflister-btn-danger lflister-btn-sm lflister-refund-confirm"
                                                    data-order-id="<?php echo esc_attr($order['order_id']); ?>"
                                                    data-order-total="<?php echo esc_attr(number_format((float)$order['total'], 2, '.', '')); ?>"
                                                    data-currency="<?php echo esc_attr($currency); ?>"
                                                    style="flex:1;">
                                                <?php esc_html_e('Confirm refund', 'lafactory-lister-for-ebay'); ?>
                                            </button>
                                            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-refund-cancel" style="padding:5px 8px;" aria-label="<?php esc_attr_e('Close', 'lafactory-lister-for-ebay'); ?>">
                                                <span class="dashicons dashicons-no-alt" style="font-size:13px;width:13px;height:13px;margin:0;"></span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (($data['pages'] ?? 1) > 1): ?>
            <nav class="lflister-pagination" aria-label="<?php esc_attr_e('Orders pagination', 'lafactory-lister-for-ebay'); ?>">
                <?php for ($i = 1; $i <= $data['pages']; $i++): ?>
                    <?php if ($i === (int)$page): ?>
                        <span class="current" aria-current="page"><?php echo esc_html($i); ?></span>
                    <?php else: ?>
                        <a href="<?php echo esc_url(LFLISTER_View_Args::sign(add_query_arg('paged', $i))); ?>" aria-label="<?php /* translators: %d: page number */ echo esc_attr(sprintf(__('Go to page %d', 'lafactory-lister-for-ebay'), (int)$i)); ?>"><?php echo esc_html($i); ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>

    <?php endif; ?>

</div>

<?php lflister_view_script('orders-1', [
    'shipped'  => __('Orders marked as shipped.', 'lafactory-lister-for-ebay'),
    'failed'   => __('The action failed.', 'lafactory-lister-for-ebay'),
    'request'  => __('The request failed. Reload the page and try again.', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of selected orders */
    'selected' => __('Selected: %d', 'lafactory-lister-for-ebay'),
]); ?>

<?php lflister_view_script('orders-3', [
    'headers'  => [
        __('Order ID', 'lafactory-lister-for-ebay'),
        __('Date', 'lafactory-lister-for-ebay'),
        __('Buyer', 'lafactory-lister-for-ebay'),
        __('Status', 'lafactory-lister-for-ebay'),
        __('Items', 'lafactory-lister-for-ebay'),
        __('Total', 'lafactory-lister-for-ebay'),
        __('Currency', 'lafactory-lister-for-ebay'),
        __('Tracking', 'lafactory-lister-for-ebay'),
    ],
    'exported' => __('Orders exported to CSV.', 'lafactory-lister-for-ebay'),
]); ?>
