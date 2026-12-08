<?php
/**
 * Match products UI.
 *
 * List of eBay listings imported without a WC product link (product_id = 0).
 * For each row, the user can search a WC product (jQuery autocomplete on
 * the existing AJAX lflister_search_wc_products) and click "Link" to wire it
 * via the existing AJAX lflister_link_product.
 *
 * Everything is listed flat on one screen so the user can process the
 * backlog in bulk without opening a popup per item.
 *
 * Args injected by LFLISTER_Admin::page_match_products() :
 *   $unmatched (array) - listings rows where product_id = 0 OR the linked
 *                        post does not exist.
 *   $total     (int)
 */

defined('ABSPATH') || exit;
?>
<div class="wrap lflister-admin">
    <h1>
        <?php esc_html_e('Match products', 'lafactory-lister-for-ebay'); ?>
        <span class="lflister-v2-version-badge">v<?php echo esc_html(LFLISTER_VERSION); ?></span>
    </h1>
    <p style="max-width:780px;color:#555;">
        <?php esc_html_e('eBay listings imported without a matching WooCommerce product. Type to search the WC catalog by title or SKU, pick the right product, then click "Link" to wire the listing.', 'lafactory-lister-for-ebay'); ?>
    </p>

    <?php if (empty($unmatched)): ?>
        <p style="padding:18px;color:#888;text-align:center;">
            <?php esc_html_e('All imported eBay listings are matched. Nothing to do here.', 'lafactory-lister-for-ebay'); ?>
        </p>
    <?php else: ?>
        <p style="color:#666;">
            <?php /* translators: %d: number of listings */ echo esc_html(sprintf(_n('%d unmatched listing to triage.', '%d unmatched listings to triage.', (int)$total, 'lafactory-lister-for-ebay'), (int)$total)); ?>
        </p>
        <table class="widefat striped" style="margin-top:12px;">
            <thead>
                <tr>
                    <th style="width:120px;"><?php esc_html_e('eBay ID', 'lafactory-lister-for-ebay'); ?></th>
                    <th><?php esc_html_e('eBay title', 'lafactory-lister-for-ebay'); ?></th>
                    <th style="width:100px;"><?php esc_html_e('SKU hint', 'lafactory-lister-for-ebay'); ?></th>
                    <th style="width:360px;"><?php esc_html_e('Link to WC product', 'lafactory-lister-for-ebay'); ?></th>
                    <th style="width:100px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($unmatched as $l):
                    $item_id = (string)($l['ebay_item_id'] ?? '');
                    $title   = (string)($l['title']        ?? '');
                    $sku     = (string)($l['sku']          ?? '');
                    $tpl_id  = (int)   ($l['template_id']  ?? 0);
                    $ebay_url= (string)($l['ebay_url']     ?? '');
                ?>
                    <tr data-item-id="<?php echo esc_attr($item_id); ?>" data-template-id="<?php echo esc_attr($tpl_id); ?>">
                        <td>
                            <code><?php echo esc_html($item_id); ?></code>
                            <?php if ($ebay_url): ?><br><a href="<?php echo esc_url($ebay_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('View on eBay', 'lafactory-lister-for-ebay'); ?></a><?php endif; ?>
                        </td>
                        <td><?php echo esc_html($title); ?></td>
                        <td><small><?php echo esc_html($sku); ?></small></td>
                        <td>
                            <input type="text" class="lflister-match-search regular-text" placeholder="<?php esc_attr_e('Type WC product title or SKU…', 'lafactory-lister-for-ebay'); ?>" style="width:95%;" autocomplete="off">
                            <input type="hidden" class="lflister-match-product-id" value="">
                            <div class="lflister-match-results" style="position:absolute;background:#fff;border:1px solid #ccc;border-top:0;display:none;max-width:340px;max-height:200px;overflow:auto;z-index:1000;box-shadow:0 4px 12px rgba(0,0,0,0.1);"></div>
                            <div class="lflister-match-picked" style="font-size:12px;color:#0a8a3a;margin-top:4px;display:none;"></div>
                        </td>
                        <td>
                            <button type="button" class="button button-primary lflister-match-link-btn" disabled>
                                <?php esc_html_e('Link', 'lafactory-lister-for-ebay'); ?>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php lflister_view_script('match-products-1'); ?>
