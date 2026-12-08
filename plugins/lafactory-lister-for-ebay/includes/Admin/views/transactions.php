<?php
/**
 * WPL-05 : transactions log viewer.
 * Variables in scope : $list (array), $search (string).
 */
defined('ABSPATH') || exit;
$items = $list['items'] ?? [];
$total = (int)($list['total'] ?? 0);
$pages = (int)($list['pages'] ?? 1);
$page  = (int)($list['page'] ?? 1);
?>
<div class="wrap lflister-page lflister-transactions">
    <h1><?php esc_html_e('eBay Transactions', 'lafactory-lister-for-ebay'); ?>
        <span class="title-count"><?php echo (int)$total; ?></span>
    </h1>
    <p class="description">
        <?php esc_html_e('One row per sold line item. Source: the line items of the Fulfillment API orders.', 'lafactory-lister-for-ebay'); ?>
    </p>

    <form method="post" style="display:inline-block;margin-right:1em;">
        <?php wp_nonce_field('lflister_tx_sync'); ?>
        <label>
            <?php esc_html_e('Window (days):', 'lafactory-lister-for-ebay'); ?>
            <input type="number" name="days" value="30" min="1" max="90" style="width:80px;" />
        </label>
        <button type="submit" name="lflister_tx_sync" value="1" class="button button-primary">
            <?php esc_html_e('Sync now', 'lafactory-lister-for-ebay'); ?>
        </button>
    </form>

    <form method="get" style="display:inline-block;"><?php LFLISTER_View_Args::field(); ?>
        <input type="hidden" name="page" value="lflister-transactions" />
        <input type="search" name="s" aria-label="<?php esc_attr_e('Search transactions', 'lafactory-lister-for-ebay'); ?>" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search ID, item, buyer…', 'lafactory-lister-for-ebay'); ?>" />
        <button type="submit" class="button"><?php esc_html_e('Search', 'lafactory-lister-for-ebay'); ?></button>
    </form>

    <table class="wp-list-table widefat fixed striped" style="margin-top:1em;">
        <thead>
            <tr>
                <th><?php esc_html_e('Transaction ID', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('Order ID', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('Item ID', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('Title', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('Buyer', 'lafactory-lister-for-ebay'); ?></th>
                <th style="text-align:right;"><?php esc_html_e('Qty', 'lafactory-lister-for-ebay'); ?></th>
                <th style="text-align:right;"><?php esc_html_e('Price', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('Date', 'lafactory-lister-for-ebay'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($items)) : ?>
            <tr><td colspan="8" style="padding:2em;text-align:center;color:#666;">
                <?php esc_html_e('No transactions yet. Click "Sync now" to pull from eBay.', 'lafactory-lister-for-ebay'); ?>
            </td></tr>
        <?php else : foreach ($items as $r) : ?>
            <tr>
                <td><code><?php echo esc_html($r['transaction_id']); ?></code></td>
                <td><?php echo esc_html($r['ebay_order_id']); ?></td>
                <td>
                    <a href="<?php echo esc_url(LFLISTER_Export::item_url((string)$r['ebay_item_id'], (int)($r['site_id'] ?? 0))); ?>" target="_blank" rel="noopener">
                        <?php echo esc_html($r['ebay_item_id']); ?>
                    </a>
                </td>
                <td><?php echo esc_html($r['item_title']); ?></td>
                <td><?php echo esc_html($r['buyer']); ?></td>
                <td style="text-align:right;"><?php echo (int)$r['qty']; ?></td>
                <td style="text-align:right;"><?php echo esc_html(number_format((float)$r['price'], 2) . ' ' . $r['currency']); ?></td>
                <td><?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int)$r['transaction_date'])); ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>

    <?php if ($pages > 1) : ?>
    <div class="tablenav bottom"><div class="tablenav-pages">
        <?php
        $base = LFLISTER_View_Args::sign(add_query_arg(['page' => 'lflister-transactions', 's' => $search], admin_url('admin.php')));
        // A bounded pager: a log of thousands of pages printed every link.
        echo wp_kses_post(paginate_links([
            'base'      => add_query_arg('paged', '%#%', $base),
            'format'    => '',
            'current'   => $page,
            'total'     => $pages,
            'mid_size'  => 2,
        ]));
        ?>
    </div></div>
    <?php endif; ?>
</div>
