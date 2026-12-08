<?php
/**
 * WPL-13 : WC -> eBay category mapping viewer (list-table).
 * Variables in scope : $list, $search.
 */
defined('ABSPATH') || exit;
$items = $list['items'] ?? [];
$total = (int)($list['total'] ?? 0);
$pages = (int)($list['pages'] ?? 1);
$page  = (int)($list['page'] ?? 1);
?>
<div class="wrap lflister-page lflister-category-map">
    <h1><?php esc_html_e('Category mapping', 'lafactory-lister-for-ebay'); ?>
        <span class="title-count"><?php echo (int)$total; ?></span>
    </h1>
    <p class="description">
        <?php esc_html_e('WooCommerce categories paired with their eBay category target per marketplace. Use the Tools page buttons to export/import this mapping as CSV.', 'lafactory-lister-for-ebay'); ?>
    </p>

    <form method="get" style="margin:1em 0;"><?php LFLISTER_View_Args::field(); ?>
        <input type="hidden" name="page" value="lflister-category-map" />
        <input type="search" name="s" aria-label="<?php esc_attr_e('Search category mappings', 'lafactory-lister-for-ebay'); ?>" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search…', 'lafactory-lister-for-ebay'); ?>" />
        <button type="submit" class="button"><?php esc_html_e('Search', 'lafactory-lister-for-ebay'); ?></button>
        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-tools')); ?>" class="button button-primary" style="margin-left:1em;">
            <?php esc_html_e('Export / Import CSV in Tools', 'lafactory-lister-for-ebay'); ?>
        </a>
    </form>

    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th><?php esc_html_e('Site', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('WC category', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('eBay category ID', 'lafactory-lister-for-ebay'); ?></th>
                <th><?php esc_html_e('eBay category name', 'lafactory-lister-for-ebay'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($items)) : ?>
            <tr><td colspan="4" style="padding:2em;text-align:center;color:#666;">
                <?php esc_html_e('No mapping yet. Import one with Tools > Developer > Import category map CSV: each row pairs a WooCommerce category with an eBay category for one marketplace.', 'lafactory-lister-for-ebay'); ?>
            </td></tr>
        <?php else : foreach ($items as $r) :
            $wc_term = function_exists('get_term') ? get_term((int)$r['wc_category_id'], 'product_cat') : null;
            $wc_label = ($wc_term && !is_wp_error($wc_term)) ? $wc_term->name : ('#' . (int)$r['wc_category_id']);
        ?>
            <tr>
                <td><?php echo esc_html(LFLISTER_Categories::get_site_name((int)$r['site_id']) ?: (string)(int)$r['site_id']); ?></td>
                <td><?php echo esc_html($wc_label); ?></td>
                <td><code><?php echo (int)$r['ebay_category_id']; ?></code></td>
                <td><?php echo esc_html($r['ebay_category_name']); ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>

    <?php if ($pages > 1) : ?>
    <div class="tablenav bottom"><div class="tablenav-pages">
        <?php
        $base = LFLISTER_View_Args::sign(add_query_arg(['page' => 'lflister-category-map', 's' => $search], admin_url('admin.php')));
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
