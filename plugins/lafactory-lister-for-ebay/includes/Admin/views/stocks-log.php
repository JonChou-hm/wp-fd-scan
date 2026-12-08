<?php
/**
 * WPL-06 : stocks log viewer.
 * Variables in scope : $list, $search.
 */
defined('ABSPATH') || exit;
$items = $list['items'] ?? [];
$total = (int)($list['total'] ?? 0);
$pages = (int)($list['pages'] ?? 1);
$page  = (int)($list['page'] ?? 1);
?>
<div class="wrap lflister-page lflister-stocks-log">
    <h1><?php esc_html_e('Stock change log', 'lafactory-lister-for-ebay'); ?>
        <span class="title-count"><?php echo (int)$total; ?></span>
    </h1>
    <p class="description">
        <?php esc_html_e('Every quantity pushed to eBay is recorded here. Source field shows whether the change came from cron, manual edit, or an order.', 'lafactory-lister-for-ebay'); ?>
    </p>

    <form method="get" style="margin:1em 0;"><?php LFLISTER_View_Args::field(); ?>
        <input type="hidden" name="page" value="lflister-stocks-log" />
        <input type="search" name="s" aria-label="<?php esc_attr_e('Search stock logs', 'lafactory-lister-for-ebay'); ?>" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search product ID, item ID, source…', 'lafactory-lister-for-ebay'); ?>" />
        <button type="submit" class="button"><?php esc_html_e('Search', 'lafactory-lister-for-ebay'); ?></button>
    </form>

    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th><?php esc_html_e('When', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('Product', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('eBay item', 'lafactory-lister-for-ebay'); ?></th>
                <th style="text-align:right;"><?php esc_html_e('Before', 'lafactory-lister-for-ebay'); ?></th>
                <th style="text-align:right;"><?php esc_html_e('After', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('Source', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('Note', 'lafactory-lister-for-ebay'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($items)) : ?>
            <tr><td colspan="7" style="padding:2em;text-align:center;color:#666;">
                <?php esc_html_e('No stock changes logged yet.', 'lafactory-lister-for-ebay'); ?>
            </td></tr>
        <?php else : foreach ($items as $r) : ?>
            <?php
            $diff = (int)$r['qty_after'] - (int)$r['qty_before'];
            $color = $diff > 0 ? '#0a8a3a' : ($diff < 0 ? '#f87171' : '#94a3b8');
            ?>
            <tr>
                <td><?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int)$r['logged_at'])); ?></td>
                <td>
                    <a href="<?php echo esc_url((string) get_edit_post_link((int)$r['product_id'])); ?>">
                        #<?php echo (int)$r['product_id']; ?>
                    </a>
                </td>
                <td>
                    <a href="<?php echo esc_url(LFLISTER_Export::item_url((string)$r['ebay_item_id'], (int)($r['site_id'] ?? 0))); ?>" target="_blank" rel="noopener">
                        <?php echo esc_html($r['ebay_item_id']); ?>
                    </a>
                </td>
                <td style="text-align:right;"><?php echo (int)$r['qty_before']; ?></td>
                <td style="text-align:right;color:<?php echo esc_attr($color); ?>;font-weight:600;">
                    <?php echo (int)$r['qty_after']; ?>
                    <small>(<?php echo $diff >= 0 ? '+' : ''; echo (int)$diff; ?>)</small>
                </td>
                <td><code><?php echo esc_html($r['source']); ?></code></td>
                <td><?php echo esc_html($r['note']); ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>

    <?php if ($pages > 1) : ?>
    <div class="tablenav bottom"><div class="tablenav-pages">
        <?php
        $base = LFLISTER_View_Args::sign(add_query_arg(['page' => 'lflister-stocks-log', 's' => $search], admin_url('admin.php')));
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
