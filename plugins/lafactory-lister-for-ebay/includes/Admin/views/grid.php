<?php
/**
 * Grid editor.
 *
 * Native HTML table with inline price / qty / title edits. Reuses the
 * existing AJAX endpoints (lflister_update_listing_price / _qty / _title)
 * so no new backend code is needed, with no external CDN and no heavy
 * JS bundle.
 *
 * Args injected by LFLISTER_Admin::page_grid() :
 *   $listings (array) - rows from lflister_listings + joined wc_products.
 *   $total    (int)
 *   $pages    (int)
 *   $page     (int)
 */

defined('ABSPATH') || exit;
?>
<div class="wrap lflister-admin">
    <h1>
        <?php esc_html_e('Grid Editor', 'lafactory-lister-for-ebay'); ?>
        <span class="lflister-v2-version-badge">v<?php echo esc_html(LFLISTER_VERSION); ?></span>
    </h1>
    <p style="max-width:780px;color:#555;">
        <?php esc_html_e('Spreadsheet-style bulk editor. Click any cell to edit. Changes save on blur (Tab / click outside). Cells flash green on success, red on error, and a refused value goes back to the one on eBay.', 'lafactory-lister-for-ebay'); ?>
    </p>

    <?php if (empty($listings)): ?>
        <p style="padding:18px;color:#888;text-align:center;"><?php esc_html_e('No listings to edit yet.', 'lafactory-lister-for-ebay'); ?></p>
    <?php else: ?>
        <table class="widefat striped lflister-grid-table" style="margin-top:12px;">
            <thead>
                <tr>
                    <th style="width:120px;"><?php esc_html_e('eBay ID', 'lafactory-lister-for-ebay'); ?></th>
                    <th><?php esc_html_e('Title', 'lafactory-lister-for-ebay'); ?></th>
                    <th style="width:80px;"><?php esc_html_e('SKU', 'lafactory-lister-for-ebay'); ?></th>
                    <th style="width:100px;"><?php esc_html_e('Price', 'lafactory-lister-for-ebay'); ?></th>
                    <th style="width:80px;"><?php esc_html_e('Qty', 'lafactory-lister-for-ebay'); ?></th>
                    <th style="width:90px;"><?php esc_html_e('Status', 'lafactory-lister-for-ebay'); ?></th>
                    <th style="width:60px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($listings as $l):
                    $id    = (int)($l['id'] ?? 0);
                    $title = (string)($l['title'] ?? ($l['product_name'] ?? ''));
                    $sku   = (string)($l['sku'] ?? '');
                    $price = (float)($l['ebay_price'] ?? 0);
                    $qty   = (int)($l['ebay_quantity'] ?? 0);
                    $stat  = (string)($l['status'] ?? '');
                    $url   = (string)($l['ebay_url'] ?? '');
                ?>
                    <tr data-listing-id="<?php echo esc_attr($id); ?>" data-ebay-item-id="<?php echo esc_attr($l['ebay_item_id'] ?? ''); ?>">
                        <td>
                            <?php if (!empty($l['ebay_item_id'])): ?>
                                <code><?php echo esc_html($l['ebay_item_id']); ?></code>
                            <?php endif; ?>
                        </td>
                        <td>
                            <input type="text" class="lflister-grid-edit lflister-grid-edit-title" value="<?php echo esc_attr($title); ?>" maxlength="80" style="width:100%;background:transparent;border:1px solid transparent;padding:4px;">
                        </td>
                        <td><small><?php echo esc_html($sku); ?></small></td>
                        <td>
                            <input type="number" step="0.01" min="0" class="lflister-grid-edit lflister-grid-edit-price" value="<?php echo esc_attr(number_format($price, 2, '.', '')); ?>" style="width:100%;background:transparent;border:1px solid transparent;padding:4px;text-align:right;">
                        </td>
                        <td>
                            <input type="number" step="1" min="0" class="lflister-grid-edit lflister-grid-edit-qty" value="<?php echo esc_attr($qty); ?>" style="width:100%;background:transparent;border:1px solid transparent;padding:4px;text-align:right;">
                        </td>
                        <td>
                            <span class="lflister-grid-status"><?php echo esc_html($stat); ?></span>
                        </td>
                        <td>
                            <?php if (!empty($url)): ?>
                                <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener" title="<?php esc_attr_e('View on eBay', 'lafactory-lister-for-ebay'); ?>">&#x2197;</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if (($pages ?? 1) > 1): ?>
            <div class="tablenav" style="margin-top:12px;text-align:center;">
                <?php echo wp_kses_post(paginate_links([
                    'base'     => add_query_arg('paged', '%#%', admin_url('admin.php?page=lflister-grid')),
                    'format'   => '',
                    'current'  => (int)$page,
                    'total'    => (int)$pages,
                    'mid_size' => 2,
                ])); ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>


<?php lflister_view_script('grid-1'); ?>
