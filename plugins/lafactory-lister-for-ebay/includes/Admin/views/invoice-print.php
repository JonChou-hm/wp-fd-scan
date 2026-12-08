<?php
/**
 * Printable invoice for an eBay order, a standalone document. Rendered by
 * LFLISTER_Admin::render_invoice() on admin_init, before any admin output, for
 * admin.php?page=lflister-orders&action=invoice&ebay_order_id=XXX.
 *
 * Variables in scope : $order (array from lflister_orders row, may be empty).
 */
defined('ABSPATH') || exit;
if (empty($order)) {
    echo '<p style="padding:2em;color:#b32d2e;">' . esc_html__('Order not found.', 'lafactory-lister-for-ebay') . '</p>';
    return;
}
$site_name = function_exists('get_bloginfo') ? get_bloginfo('name') : '';
$shipping  = !empty($order['shipping_service']) ? (string)$order['shipping_service'] : '';
$tracking  = !empty($order['tracking_number']) ? (string)$order['tracking_number'] : '';
$line_items = [];
if (!empty($order['item_count'])) {
    global $wpdb;
    $tx = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}lflister_transactions WHERE ebay_order_id = %s ORDER BY id ASC",
        (string)$order['ebay_order_id']
    ), ARRAY_A);
    $line_items = $tx ?: [];
}
?>
<!DOCTYPE html>
<html><head>
<meta charset="utf-8" />
<title><?php /* translators: %s: eBay order ID */ echo esc_html(sprintf(__('Invoice %s', 'lafactory-lister-for-ebay'), (string)$order['ebay_order_id'])); ?></title>
<?php wp_print_styles('lflister-invoice-print'); ?>
</head><body>
<div class="no-print" style="padding:8px 12px;background:#eef;border-radius:4px;margin-bottom:16px;display:flex;justify-content:space-between;">
    <span><?php esc_html_e('Print this page (Ctrl+P / Cmd+P) or save as PDF.', 'lafactory-lister-for-ebay'); ?></span>
    <button type="button" id="lflister-invoice-print-button" style="border:none;background:#2271b1;color:#fff;padding:4px 14px;border-radius:3px;cursor:pointer;"><?php esc_html_e('Print', 'lafactory-lister-for-ebay'); ?></button>
</div>

<header style="display:flex;justify-content:space-between;align-items:flex-start;">
    <div>
        <h1><?php echo esc_html($site_name); ?></h1>
        <div class="small"><?php esc_html_e('eBay order invoice', 'lafactory-lister-for-ebay'); ?></div>
    </div>
    <div style="text-align:right;">
        <strong><?php esc_html_e('Order', 'lafactory-lister-for-ebay'); ?> #<?php echo esc_html($order['ebay_order_id']); ?></strong><br/>
        <?php
        // order_date is a DATETIME written in UTC: cast to int it read as the
        // year alone, and every invoice was dated 1 January 1970.
        $lflister_order_ts = !empty($order['order_date']) ? (int)strtotime((string)$order['order_date']) : 0;
        ?>
        <span class="small"><?php echo esc_html($lflister_order_ts > 0 ? wp_date(get_option('date_format'), $lflister_order_ts) : ''); ?></span><br/>
        <span class="small"><?php esc_html_e('Status', 'lafactory-lister-for-ebay'); ?>: <?php echo esc_html($order['order_status'] ?? ''); ?></span>
    </div>
</header>

<table>
    <thead>
        <tr>
            <th><?php esc_html_e('Item', 'lafactory-lister-for-ebay'); ?></th>
            <th class="right"><?php esc_html_e('Qty', 'lafactory-lister-for-ebay'); ?></th>
            <th class="right"><?php esc_html_e('Unit price', 'lafactory-lister-for-ebay'); ?></th>
            <th class="right"><?php esc_html_e('Total', 'lafactory-lister-for-ebay'); ?></th>
        </tr>
    </thead>
    <tbody>
    <?php if (empty($line_items)): ?>
        <tr><td colspan="4" style="color:#888;text-align:center;padding:1em;">
            <?php esc_html_e('No detailed line items available (run Transactions > Sync now).', 'lafactory-lister-for-ebay'); ?>
        </td></tr>
    <?php else: foreach ($line_items as $li): ?>
        <tr>
            <td><?php echo esc_html($li['item_title']); ?><br/>
                <span class="small"><?php esc_html_e('eBay item', 'lafactory-lister-for-ebay'); ?>: <?php echo esc_html($li['ebay_item_id']); ?></span></td>
            <td class="right"><?php echo (int)$li['qty']; ?></td>
            <td class="right"><?php echo esc_html(number_format((float)$li['price'], 2) . ' ' . $li['currency']); ?></td>
            <td class="right"><?php echo esc_html(number_format((float)$li['price'] * (int)$li['qty'], 2) . ' ' . $li['currency']); ?></td>
        </tr>
    <?php endforeach; endif; ?>
    </tbody>
</table>

<table class="totals">
    <tr><td><?php esc_html_e('Subtotal', 'lafactory-lister-for-ebay'); ?></td><td class="right"><?php echo esc_html(number_format((float)($order['sale_price'] ?? $order['total_price'] ?? 0), 2) . ' ' . ($order['currency'] ?? '')); ?></td></tr>
    <tr class="grand"><td><?php esc_html_e('Total', 'lafactory-lister-for-ebay'); ?></td><td class="right"><?php echo esc_html(number_format((float)($order['total_price'] ?? 0), 2) . ' ' . ($order['currency'] ?? '')); ?></td></tr>
</table>
<div style="clear:both;"></div>

<?php if ($shipping || $tracking): ?>
<div style="margin-top:30px;padding-top:12px;border-top:1px solid #ddd;">
    <strong><?php esc_html_e('Shipping', 'lafactory-lister-for-ebay'); ?>:</strong>
    <?php echo esc_html(trim($shipping . ' ' . $tracking)); ?>
</div>
<?php endif; ?>

<footer style="margin-top:40px;color:#888;font-size:10px;text-align:center;">
    <?php /* translators: 1: date and time, 2: plugin version */ echo esc_html(sprintf(__('Generated %1$s by LaFactory Lister v%2$s', 'lafactory-lister-for-ebay'), wp_date(get_option('date_format') . ' ' . get_option('time_format')), LFLISTER_VERSION)); ?>
</footer>
<?php wp_print_inline_script_tag("document.getElementById('lflister-invoice-print-button').addEventListener('click', function () { window.print(); });"); ?>
</body></html>
<?php
exit; // page renders standalone, do not let WP admin chrome wrap it.
