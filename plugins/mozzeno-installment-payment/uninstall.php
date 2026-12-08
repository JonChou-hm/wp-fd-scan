<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}
$mozzeno_options = array(
    'woocommerce_mozzeno_settings',
    'mozzeno_branch_id', 'mozzeno_webhook_secret', 'mozzeno_live_mode',
    'mozzeno_payment_method_enabled', 'mozzeno_product_widget_enabled',
    'mozzeno_basket_widget_enabled', 'mozzeno_show_payment_info',
    'mozzeno_excluded_categories', 'mozzeno_allowed_countries',
    'mozzeno_stock_reservation_hours', 'mozzeno_auto_release_stock',
    'mozzeno_stock_release_statuses', 'mozzeno_shipment_notify_statuses',
    'mozzeno_min_amount', 'mozzeno_max_amount', 'mozzeno_cron_last_execution',
);
foreach ($mozzeno_options as $mozzeno_opt) {
    delete_option($mozzeno_opt);
    delete_site_option($mozzeno_opt);
}
