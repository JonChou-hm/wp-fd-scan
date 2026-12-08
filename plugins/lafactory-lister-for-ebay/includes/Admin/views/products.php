<?php defined('ABSPATH') || exit;
// Defensive guard - ensure required variables exist and are safe
if (!isset($template_id) || !(int)$template_id) {
    echo '<div class="notice notice-error"><p>' . esc_html__('Invalid template ID.', 'lafactory-lister-for-ebay') . '</p></div>';
    return;
}
if (!isset($template) || !is_array($template)) {
    $template = [];
}
if (!isset($result) || !is_array($result)) {
    $result = ['items' => [], 'total' => 0];
}
if (!isset($result['items']) || !is_array($result['items'])) {
    $result['items'] = [];
}
if (!isset($result['total'])) {
    $result['total'] = count($result['items']);
}
// A STOPPED template publishes nothing. The Publish action gives way to
// "Resume selling" on this screen (row and bulk), and a status banner says
// why: a button the server would refuse would be a click trap.
$lflister_tpl_stopped = isset($template['status']) && (string)$template['status'] !== 'A';
?>
<div class="wrap lflister-wrap">

    <!-- Page Header -->
    <div class="lflister-page-header">
        <div class="lflister-page-header-left">
            <div class="lflister-page-icon" style="background:linear-gradient(135deg,var(--lflister-primary),var(--lflister-accent));">
                <span class="dashicons dashicons-products"></span>
            </div>
            <div>
                <!-- Breadcrumb -->
                <div style="font-size:12px;color:var(--lflister-text-muted);margin-bottom:3px;">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates')); ?>" style="color:var(--lflister-primary);text-decoration:none;"><?php esc_html_e('Templates', 'lafactory-lister-for-ebay'); ?></a>
                    <span style="margin:0 5px;opacity:.5;">›</span>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates&action=edit&id=' . $template_id)); ?>" style="color:var(--lflister-primary);text-decoration:none;"><?php echo esc_html($template['name'] ?? ''); ?></a>
                    <span style="margin:0 5px;opacity:.5;">›</span>
                    <span><?php esc_html_e('Products', 'lafactory-lister-for-ebay'); ?></span>
                </div>
                <h1 class="lflister-page-title"><?php /* translators: %s: template name */ printf(esc_html__('Products - %s', 'lafactory-lister-for-ebay'), esc_html($template['name'] ?? '')); ?></h1>
                <p class="lflister-page-subtitle">
                    <?php /* translators: %d: number of products */ printf(esc_html(_n('%d product assigned to this template', '%d products assigned to this template', (int)$result['total'], 'lafactory-lister-for-ebay')), (int)$result['total']); ?>
                </p>
            </div>
        </div>
        <div class="lflister-page-header-right">
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates&action=edit&id=' . $template_id)); ?>" class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                <span class="dashicons dashicons-edit" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Edit Template', 'lafactory-lister-for-ebay'); ?>
            </a>
        </div>
    </div>

    <?php LFLISTER_Admin::show_notice(); ?>

    <?php if ($lflister_tpl_stopped): ?>
    <!-- A system status, so a StatusStrip and not a toast. -->
    <div class="lflister-status-strip lflister-status-strip-danger" role="status"
         style="display:flex;align-items:center;gap:10px;padding:12px 16px;margin:0 0 16px;border-radius:var(--lflister-radius-sm);background:var(--lflister-danger-bg,#fee2e2);border:1px solid var(--lflister-danger);">
        <span class="dashicons dashicons-controls-pause" style="color:var(--lflister-danger);" aria-hidden="true"></span>
        <div style="flex:1;font-size:13px;color:var(--lflister-text);">
            <strong><?php esc_html_e('Selling is stopped on this template.', 'lafactory-lister-for-ebay'); ?></strong>
            <?php esc_html_e('Nothing is published from it and its listings stay offline. Resume selling to publish again.', 'lafactory-lister-for-ebay'); ?>
        </div>
        <button type="button" class="lflister-btn lflister-btn-primary lflister-btn-sm lflister-resume-template"
                data-template-id="<?php echo (int)$template_id; ?>">
            <span class="dashicons dashicons-controls-play" style="font-size:13px;width:13px;height:13px;margin-top:1px;" aria-hidden="true"></span>
            <?php esc_html_e('Resume selling', 'lafactory-lister-for-ebay'); ?>
        </button>
    </div>
    <?php endif; ?>

    <!-- Coverage bar -->
    <?php
    global $wpdb;
    // Both counts cover the published products only: an assignment left on a
    // draft or a deleted product would push the ratio above 100%.
    $total_wc = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='product' AND post_status='publish'");
    $assigned_wc = (int)$wpdb->get_var(
        "SELECT COUNT(DISTINCT tp.product_id) FROM {$wpdb->prefix}lflister_template_products tp
         INNER JOIN {$wpdb->posts} p ON p.ID = tp.product_id AND p.post_type = 'product' AND p.post_status = 'publish'"
    );
    $coverage = $total_wc > 0 ? round($assigned_wc / $total_wc * 100) : 0;
    $gap = max(0, $total_wc - $assigned_wc);
    ?>
    <div class="lflister-card" style="margin-bottom:16px;padding:14px 20px;">
        <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
            <div style="flex:1;min-width:200px;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
                    <span style="font-size:12px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('Catalog coverage, all templates', 'lafactory-lister-for-ebay'); ?></span>
                    <span style="font-size:12px;font-weight:800;color:<?php echo $coverage >= 80 ? 'var(--lflister-success)' : 'var(--lflister-warning)'; ?>;"><?php echo esc_html($coverage); ?>%</span>
                </div>
                <div style="height:8px;background:var(--lflister-border);border-radius:99px;overflow:hidden;">
                    <div style="height:100%;width:<?php echo esc_attr($coverage); ?>%;background:<?php echo $coverage >= 80 ? 'var(--lflister-success)' : ($coverage >= 50 ? 'var(--lflister-warning)' : 'var(--lflister-danger)'); ?>;border-radius:99px;transition:width 1.5s ease;"></div>
                </div>
            </div>
            <div style="display:flex;gap:20px;flex-shrink:0;">
                <div style="text-align:center;">
                    <div style="font-size:20px;font-weight:800;color:var(--lflister-text);"><?php echo esc_html(number_format_i18n($total_wc)); ?></div>
                    <div style="font-size:10px;color:var(--lflister-text-muted);font-weight:600;"><?php esc_html_e('Total Products', 'lafactory-lister-for-ebay'); ?></div>
                </div>
                <div style="text-align:center;">
                    <div style="font-size:20px;font-weight:800;color:var(--lflister-success);"><?php echo esc_html(number_format_i18n($assigned_wc)); ?></div>
                    <?php /* Counts products assigned to a template, listed on eBay or not. */ ?>
                    <div style="font-size:10px;color:var(--lflister-text-muted);font-weight:600;"><?php esc_html_e('Assigned', 'lafactory-lister-for-ebay'); ?></div>
                </div>
                <?php if ($gap > 0): ?>
                <div style="text-align:center;">
                    <div style="font-size:20px;font-weight:800;color:var(--lflister-warning);"><?php echo esc_html(number_format_i18n($gap)); ?></div>
                    <div style="font-size:10px;color:var(--lflister-text-muted);font-weight:600;"><?php esc_html_e('Unassigned', 'lafactory-lister-for-ebay'); ?></div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Products at Risk - items with active eBay listings but price=0 OR stock=0 -->
    <?php
    global $wpdb;
    $at_risk = [];
    // Active listings of this template, then the price and stock read from
    // the WooCommerce product itself.
    try {
        $risk_rows = (array)$wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT l.product_id, l.ebay_item_id
             FROM {$wpdb->prefix}lflister_listings l
             WHERE l.template_id = %d AND l.status = 'Active'
             LIMIT 200",
            $template_id
        ), ARRAY_A);
        foreach ($risk_rows as $rr) {
            $wc = function_exists('wc_get_product') ? wc_get_product((int)$rr['product_id']) : null;
            if (!$wc) continue;
            $price = (float)$wc->get_price();
            // Unmanaged stock = unlimited, NOT zero: converting it to 0 would
            // report every product without stock management as "out of stock".
            $stock = $wc->managing_stock() ? (int)$wc->get_stock_quantity() : null;
            if ($price > 0 && ($stock === null || $stock > 0)) continue;
            $at_risk[] = [
                'product_name'  => $wc->get_name(),
                'product_price' => $price,
                'product_stock' => $stock,
                'product_sku'   => $wc->get_sku(),
                'ebay_item_id'  => $rr['ebay_item_id'],
            ];
            if (count($at_risk) >= 10) break;
        }
    } catch (Throwable $e) {
        $at_risk = [];
        lflister_log('[LaFactory Lister WC][products-at-risk] query FAILED tpl=' . (int)$template_id . ': ' . $e->getMessage());
    }
    if (!empty($at_risk)):
    ?>
    <div class="lflister-card" style="margin-bottom:16px;border-left:4px solid var(--lflister-danger);background:var(--lflister-danger-bg);">
        <div style="padding:12px 20px;display:flex;align-items:flex-start;gap:12px;">
            <span class="dashicons dashicons-warning" style="color:var(--lflister-danger);font-size:22px;width:22px;height:22px;flex-shrink:0;margin-top:2px;"></span>
            <div style="flex:1;">
                <div style="font-weight:700;font-size:13px;color:var(--lflister-danger);margin-bottom:6px;">
                    <?php printf(
                        /* translators: %d: number of products */
                        esc_html(_n('%d product has an active eBay listing but no price or no stock', '%d products have an active eBay listing but no price or no stock', count($at_risk), 'lafactory-lister-for-ebay')),
                        (int)count($at_risk)
                    ); ?>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                <?php foreach ($at_risk as $r):
                    $issues = [];
                    if ((float)($r['product_price'] ?? 0) <= 0) $issues[] = __('No price', 'lafactory-lister-for-ebay');
                    // null = unmanaged stock (unlimited), this is not a shortage.
                    if ($r['product_stock'] !== null && (int)$r['product_stock'] <= 0) $issues[] = __('Out of stock', 'lafactory-lister-for-ebay');
                    $label = $r['product_name'] ?: ($r['product_sku'] ?: '#' . $r['ebay_item_id']);
                ?>
                    <span style="background:#fff;border:1px solid var(--lflister-danger);border-radius:6px;padding:3px 9px;font-size:11px;color:var(--lflister-danger);font-weight:600;">
                        <?php echo esc_html($label); ?>
                        <span style="opacity:.65;font-weight:400;"> - <?php echo esc_html(implode(', ', $issues)); ?></span>
                    </span>
                <?php endforeach; ?>
                </div>
            </div>
            <a href="<?php echo esc_url(admin_url('edit.php?post_type=product')); ?>" class="lflister-btn lflister-btn-sm" style="background:var(--lflister-danger);color:#fff;white-space:nowrap;flex-shrink:0;">
                <?php esc_html_e('Fix in WooCommerce', 'lafactory-lister-for-ebay'); ?>
            </a>
        </div>
    </div>
    <?php endif; ?>

    <!-- Assign Products Panel -->
    <div class="lflister-card lflister-card-primary lflister-card-collapsible" style="margin-bottom:20px;" data-collapsible-id="prod-assign" data-collapsible-default="open">
        <h2>
            <span class="dashicons dashicons-plus-alt"></span>
            <?php esc_html_e('Assign Products', 'lafactory-lister-for-ebay'); ?>
        </h2>
        <p><?php esc_html_e('Search for WooCommerce products to assign to this template. Assigned products can be exported to eBay.', 'lafactory-lister-for-ebay'); ?></p>
        <div style="display:flex;gap:8px;align-items:flex-start;flex-wrap:wrap;margin-top:8px;">
            <div style="flex:1;min-width:280px;position:relative;">
                <label for="lflister-assign-search" class="screen-reader-text"><?php esc_html_e('Search products by name or SKU', 'lafactory-lister-for-ebay'); ?></label>
                <input type="text" id="lflister-assign-search"
                       aria-label="<?php esc_attr_e('Search products by name or SKU', 'lafactory-lister-for-ebay'); ?>"
                       placeholder="<?php esc_attr_e('Search products by name or SKU...', 'lafactory-lister-for-ebay'); ?>"
                       class="lflister-form-control" style="padding-left:32px;">
                <span class="dashicons dashicons-search" style="position:absolute;left:10px;top:50%;transform:translateY(-50%);color:var(--lflister-text-muted);font-size:14px;width:14px;height:14px;" aria-hidden="true"></span>
                <div id="lflister-assign-results" class="lflister-dropdown-results" style="position:absolute;z-index:100;width:100%;"></div>
            </div>
            <button type="button" class="lflister-btn lflister-btn-primary lflister-assign-selected-btn" id="lflister-do-assign" data-template-id="<?php echo esc_attr($template_id); ?>" disabled>
                <span class="dashicons dashicons-plus-alt2" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Assign Selected', 'lafactory-lister-for-ebay'); ?>
            </button>
        </div>
        <div id="lflister-assign-staged" style="margin-top:10px;display:flex;flex-wrap:wrap;gap:6px;"></div>
        <div id="lflister-assign-result" style="margin-top:8px;"></div>
    </div>

    <?php if (empty($result['items'])): ?>
        <div class="lflister-card">
            <div class="lflister-empty">
                <div class="lflister-empty-icon"><span class="dashicons dashicons-products" style="margin:0;color:#94a3b8;font-size:28px;width:28px;height:28px;"></span></div>
                <h3><?php esc_html_e('No products assigned yet', 'lafactory-lister-for-ebay'); ?></h3>
                <p><?php esc_html_e('Use the search above to assign WooCommerce products to this template. Once assigned, you can export them to eBay.', 'lafactory-lister-for-ebay'); ?></p>
            </div>
        </div>
    <?php else: ?>

        <!-- Search + pagination bar -->
    <?php
    $lflister_search     = LFLISTER_View_Args::text('lflister_search');
    $lflister_page       = max(1, LFLISTER_View_Args::absint('paged', 1));
    $lflister_total_pages = (int)($result['pages'] ?? 1);
    $lflister_base_url   = admin_url('admin.php?page=lflister-products&template_id=' . $template_id);
    ?>
    <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" style="margin-bottom:12px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;"><?php LFLISTER_View_Args::field(); ?>
        <input type="hidden" name="page" value="lflister-products">
        <input type="hidden" name="template_id" value="<?php echo esc_attr($template_id); ?>">
        <div style="flex:1;min-width:220px;position:relative;">
            <label for="lflister-products-filter-search" class="screen-reader-text"><?php esc_html_e('Filter products by name or SKU', 'lafactory-lister-for-ebay'); ?></label>
            <input type="text" id="lflister-products-filter-search" name="lflister_search" value="<?php echo esc_attr($lflister_search); ?>"
                   aria-label="<?php esc_attr_e('Filter products by name or SKU', 'lafactory-lister-for-ebay'); ?>"
                   placeholder="<?php esc_attr_e('Filter by name or SKU...', 'lafactory-lister-for-ebay'); ?>"
                   class="lflister-form-control" style="padding-left:32px;width:100%;">
            <span class="dashicons dashicons-search" style="position:absolute;left:10px;top:50%;transform:translateY(-50%);color:var(--lflister-text-muted);font-size:14px;width:14px;height:14px;" aria-hidden="true"></span>
        </div>
        <button type="submit" class="lflister-btn lflister-btn-primary lflister-btn-sm"><?php esc_html_e('Search', 'lafactory-lister-for-ebay'); ?></button>
        <?php if ($lflister_search): ?>
            <a href="<?php echo esc_url($lflister_base_url); ?>" class="lflister-btn lflister-btn-ghost lflister-btn-sm"><?php esc_html_e('Clear', 'lafactory-lister-for-ebay'); ?></a>
        <?php endif; ?>
        <span style="font-size:12px;color:var(--lflister-text-muted);margin-left:4px;">
            <?php /* translators: 1: number of products, 2: current page, 3: number of pages */ printf(esc_html(_n('%1$d product - page %2$d / %3$d', '%1$d products - page %2$d / %3$d', (int)$result['total'], 'lafactory-lister-for-ebay')), (int)$result['total'], (int)$lflister_page, (int)max(1, $lflister_total_pages)); ?>
        </span>
    </form>

    <!-- Bulk action toolbar -->
        <div class="lflister-toolbar" style="margin-bottom:0;border-bottom:none;border-radius:8px 8px 0 0;background:var(--lflister-bg);padding:10px 16px;">
            <label style="font-size:13px;font-weight:500;display:flex;align-items:center;gap:6px;cursor:pointer;">
                <input type="checkbox" id="lflister-select-all" style="margin:0;">
                <?php esc_html_e('Select All', 'lafactory-lister-for-ebay'); ?>
            </label>
            <span style="color:var(--lflister-text-muted);font-size:12px;">
                <?php /* translators: %d: number of products */ printf(esc_html(_n('%d assigned', '%d assigned', (int)$result['total'], 'lafactory-lister-for-ebay')), (int)$result['total']); ?>
            </span>
            <span id="lflister-selection-count" style="font-size:12px;font-weight:600;color:var(--lflister-primary);" aria-live="polite"></span>
            <div class="lflister-toolbar-right">
                <!-- Multi-Edit (Quickgrid) toggle -->
                <button type="button" id="lflister-quickgrid-toggle" class="lflister-btn lflister-btn-ghost lflister-btn-sm" title="<?php esc_attr_e('Edit the WooCommerce price and stock in the table', 'lafactory-lister-for-ebay'); ?>">
                    <span class="dashicons dashicons-editor-table" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Multi-Edit', 'lafactory-lister-for-ebay'); ?>
                </button>
                <?php if ($lflister_tpl_stopped): ?>
                    <button type="button" class="lflister-btn lflister-btn-primary lflister-btn-sm lflister-resume-template"
                            data-template-id="<?php echo (int)$template_id; ?>">
                        <span class="dashicons dashicons-controls-play" style="font-size:13px;width:13px;height:13px;margin-top:1px;" aria-hidden="true"></span>
                        <?php esc_html_e('Resume selling', 'lafactory-lister-for-ebay'); ?>
                    </button>
                <?php else: ?>
                    <button type="button" class="lflister-btn lflister-btn-primary lflister-btn-sm lflister-export-selected" data-template-id="<?php echo esc_attr($template_id); ?>">
                        <span class="dashicons dashicons-upload" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                        <?php esc_html_e('Export Selected', 'lafactory-lister-for-ebay'); ?>
                    </button>
                <?php endif; ?>
                <button type="button" class="lflister-btn lflister-btn-warning lflister-btn-sm lflister-end-selected" data-template-id="<?php echo esc_attr($template_id); ?>">
                    <?php esc_html_e('End Selected', 'lafactory-lister-for-ebay'); ?>
                </button>
            </div>
        </div>
        <!-- Quickgrid notice bar -->
        <div id="lflister-quickgrid-bar" style="display:none;background:linear-gradient(90deg,#1e40af,#3b82f6);color:#fff;padding:8px 16px;font-size:12px;align-items:center;gap:10px;border-top:1px solid rgba(255,255,255,.15);">
            <span class="dashicons dashicons-editor-table" style="font-size:14px;width:14px;height:14px;"></span>
            <strong><?php esc_html_e('Multi-Edit Mode Active', 'lafactory-lister-for-ebay'); ?></strong>
            <span style="opacity:.8;"><?php esc_html_e('Edit the WooCommerce price and stock, then save. Products on sale, variable products and products without managed stock are edited in WooCommerce.', 'lafactory-lister-for-ebay'); ?></span>
            <button type="button" id="lflister-quickgrid-save-all" class="lflister-btn lflister-btn-sm" style="background:rgba(255,255,255,.2);color:#fff;border:1px solid rgba(255,255,255,.3);margin-left:auto;">
                <span class="dashicons dashicons-saved" style="font-size:12px;width:12px;height:12px;margin-top:1px;"></span>
                <?php esc_html_e('Save All Changes', 'lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" id="lflister-quickgrid-cancel" class="lflister-btn lflister-btn-sm" style="background:rgba(255,255,255,.1);color:rgba(255,255,255,.7);border:1px solid rgba(255,255,255,.2);">
                <?php esc_html_e('Exit', 'lafactory-lister-for-ebay'); ?>
            </button>
        </div>

        <div class="lflister-table-wrap" style="border-radius:0 0 8px 8px;margin-top:0;">
            <table class="lflister-table" id="lflister-products-table">
                <thead>
                    <tr>
                        <th style="width:36px;"><input type="checkbox" id="lflister-select-all-foot" aria-label="<?php esc_attr_e('Select all products', 'lafactory-lister-for-ebay'); ?>"></th>
                        <th style="width:52px;"><?php esc_html_e('Image', 'lafactory-lister-for-ebay'); ?></th>
                        <th><?php esc_html_e('Product', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:110px;"><?php esc_html_e('SKU', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:100px;"><?php esc_html_e('WC Price', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:70px;text-align:center;"><?php esc_html_e('Stock', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:110px;"><?php esc_html_e('eBay Status', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:100px;"><?php esc_html_e('eBay Price', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:70px;text-align:center;"><?php esc_html_e('eBay Qty', 'lafactory-lister-for-ebay'); ?></th>
                        <!-- Export Readiness column -->
                        <th style="width:70px;text-align:center;" title="<?php esc_attr_e('Export readiness score: title, price, stock, image, SKU', 'lafactory-lister-for-ebay'); ?>"><?php esc_html_e('Ready', 'lafactory-lister-for-ebay'); ?></th>
                        <!-- Markup column -->
                        <th style="width:70px;text-align:center;" title="<?php esc_attr_e('eBay price compared with the WooCommerce price, before eBay fees', 'lafactory-lister-for-ebay'); ?>">
                            <?php esc_html_e('Markup', 'lafactory-lister-for-ebay'); ?>
                            <span class="dashicons dashicons-info" style="font-size:10px;width:10px;height:10px;color:var(--lflister-text-muted);cursor:help;vertical-align:middle;"></span>
                        </th>
                        <th class="lflister-col-actions" style="width:140px;"><?php esc_html_e('Actions', 'lafactory-lister-for-ebay'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $lflister_qa_templates = LFLISTER_Templates::get_list(['page' => 1, 'per_page' => 50])['items'] ?? [];
                foreach ($result['items'] as $row):
                    // Normalize missing keys to avoid undefined index warnings
                    $row = array_merge([
                        'product_id'    => 0,
                        'product_name'  => '',
                        'product_sku'   => '',
                        'product_price' => 0,
                        'product_stock' => 0,
                        'product_image' => '',
                        'listing_status'=> '',
                        'ebay_item_id'  => '',
                        'ebay_price'    => null,
                        'ebay_quantity' => null,
                        'last_error'    => '',
                    ], (array)$row);
                ?>
                    <tr>
                        <td><input type="checkbox" class="lflister-product-check" value="<?php echo (int)$row['product_id']; ?>" aria-label="<?php /* translators: %s: product name */ echo esc_attr(sprintf(__('Select %s', 'lafactory-lister-for-ebay'), $row['product_name'] ?: '#' . $row['product_id'])); ?>"></td>
                        <td>
                            <?php if (!empty($row['product_image'])): ?>
                                <?php /* Deferred loading for the
                                         listing thumbnail. */ ?>
                                <img src="<?php echo esc_url($row['product_image']); ?>" width="40" height="40"
                                     loading="lazy" decoding="async" alt=""
                                     style="object-fit:cover;border-radius:6px;border:1px solid var(--lflister-border);">
                            <?php else: ?>
                                <div style="width:40px;height:40px;border-radius:6px;background:var(--lflister-bg);border:1px solid var(--lflister-border);display:flex;align-items:center;justify-content:center;">
                                    <span class="dashicons dashicons-format-image" style="color:var(--lflister-border);font-size:18px;width:18px;height:18px;"></span>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div>
                                <a href="<?php echo esc_url((string) get_edit_post_link((int)$row['product_id'])); ?>"
                                   style="font-weight:600;font-size:13px;color:var(--lflister-text);text-decoration:none;">
                                    <?php echo esc_html($row['product_name'] ?: '#' . $row['product_id']); ?>
                                </a>
                            </div>
                            <?php if (!empty($row['ebay_item_id'])): ?>
                                <a href="<?php echo esc_url(LFLISTER_Export::item_url((string)$row['ebay_item_id'], (int)($row['site_id'] ?? 0))); ?>" target="_blank" rel="noopener noreferrer"
                                   style="font-size:11px;color:var(--lflister-primary);font-family:monospace;">
                                    #<?php echo esc_html($row['ebay_item_id']); ?> <span style="font-size:10px;">↗</span>
                                </a>
                            <?php endif; ?>
                        </td>
                        <td style="font-family:monospace;font-size:11px;color:var(--lflister-text-muted);">
                            <?php echo esc_html($row['product_sku'] ?? ''); ?>
                        </td>
                        <?php
                        // Multi-Edit writes only what a plain field can carry: the
                        // regular price of a simple product not on sale, and a stock
                        // WooCommerce manages. The rest is edited in WooCommerce.
                        $qg_price_ok = !empty($row['product_editable_price']);
                        $qg_stock_ok = !empty($row['product_editable_stock']);
                        ?>
                        <td class="lflister-qg-price-cell" data-product-id="<?php echo (int)$row['product_id']; ?>" data-original="<?php echo esc_attr($row['product_price'] ?? 0); ?>" style="font-weight:600;cursor:default;">
                            <span class="lflister-qg-display"><?php echo wp_kses_post(wc_price($row['product_price'] ?? 0)); ?></span>
                            <?php if ($qg_price_ok): ?>
                            <input type="number" class="lflister-qg-input lflister-qg-price-input" step="0.01" min="0"
                                   aria-label="<?php esc_attr_e('WooCommerce price', 'lafactory-lister-for-ebay'); ?>"
                                   value="<?php echo esc_attr(number_format((float)($row['product_price'] ?? 0), 2, '.', '')); ?>"
                                   style="display:none;width:80px;padding:3px 6px;border:1.5px solid var(--lflister-primary);border-radius:4px;font-size:13px;font-weight:600;"
                                   data-field="price">
                            <?php endif; ?>
                        </td>
                        <td class="lflister-qg-stock-cell" data-product-id="<?php echo (int)$row['product_id']; ?>" data-original="<?php echo esc_attr((int)($row['product_stock'] ?? 0)); ?>" style="text-align:center;cursor:default;">
                            <?php
                            $stock = (int)($row['product_stock'] ?? 0);
                            // Unmanaged stock = UNLIMITED, not zero. A red 0 on
                            // a product without stock management would make it
                            // look out of stock when it is perfectly publishable.
                            $stock_unmanaged = array_key_exists('product_stock_managed', $row)
                                && !$row['product_stock_managed'];
                            ?>
                            <span class="lflister-qg-display" style="font-weight:700;color:<?php echo ($stock_unmanaged || $stock > 0) ? 'var(--lflister-success)' : 'var(--lflister-danger)'; ?>;"
                                  <?php if ($stock_unmanaged): ?>title="<?php esc_attr_e('Stock not managed by WooCommerce (unlimited)', 'lafactory-lister-for-ebay'); ?>"<?php endif; ?>>
                                <?php echo $stock_unmanaged ? '&infin;' : (int)$stock; ?>
                            </span>
                            <?php if ($qg_stock_ok): ?>
                            <input type="number" class="lflister-qg-input lflister-qg-stock-input" step="1" min="0"
                                   aria-label="<?php esc_attr_e('WooCommerce stock', 'lafactory-lister-for-ebay'); ?>"
                                   value="<?php echo esc_attr($stock); ?>"
                                   style="display:none;width:60px;padding:3px 6px;border:1.5px solid var(--lflister-primary);border-radius:4px;font-size:13px;font-weight:700;text-align:center;"
                                   data-field="stock">
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($row['listing_status'])): ?>
                                <span class="lflister-badge lflister-badge-<?php echo $row['listing_status'] === 'Active' ? 'active' : ($row['listing_status'] === 'Pending' ? 'pending' : 'ended'); ?>">
                                    <?php if ($row['listing_status'] === 'Active'): ?>
                                        <span class="lflister-pulse" style="margin-right:4px;"></span>
                                    <?php endif; ?>
                                    <?php echo esc_html($row['listing_status']); ?>
                                </span>
                                <?php if ((string)$row['last_error'] !== ''): ?>
                                    <?php /* eBay's own refusal stays on the row: the toast that announced it is not the only place it lives. */ ?>
                                    <div class="lflister-row-error" style="margin-top:4px;max-width:260px;font-size:11px;line-height:1.35;color:var(--lflister-danger);white-space:normal;"><?php echo esc_html((string)$row['last_error']); ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="lflister-badge lflister-badge-unlisted"><?php esc_html_e('Not listed', 'lafactory-lister-for-ebay'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td style="font-weight:600;">
                            <?php echo $row['ebay_price'] ? esc_html(number_format_i18n((float)$row['ebay_price'], 2)) : '<span style="color:var(--lflister-text-muted);">-</span>'; ?>
                        </td>
                        <td style="text-align:center;">
                            <?php echo $row['ebay_quantity'] !== null ? (int)$row['ebay_quantity'] : '<span style="color:var(--lflister-text-muted);">-</span>'; ?>
                        </td>
                        <!-- Export Readiness badge -->
                        <td style="text-align:center;">
                            <?php
                            $rs = 0;
                            $rs_missing = [];
                            if (!empty($row['product_name']))  { $rs += 20; } else { $rs_missing[] = __('title', 'lafactory-lister-for-ebay'); }
                            if ((float)($row['product_price'] ?? 0) > 0) { $rs += 20; } else { $rs_missing[] = __('price', 'lafactory-lister-for-ebay'); }
                            // Same rule as the Stock cell: a product with
                            // unmanaged stock loses no readiness points for a
                            // stock it has no business having.
                            $rs_unmanaged = array_key_exists('product_stock_managed', $row)
                                && !$row['product_stock_managed'];
                            if ($rs_unmanaged || (int)($row['product_stock'] ?? 0) > 0) { $rs += 20; } else { $rs_missing[] = __('stock', 'lafactory-lister-for-ebay'); }
                            if (!empty($row['product_image']))  { $rs += 20; } else { $rs_missing[] = __('image', 'lafactory-lister-for-ebay'); }
                            if (!empty($row['product_sku']))    { $rs += 20; } else { $rs_missing[] = __('SKU', 'lafactory-lister-for-ebay'); }
                            $rs_cls  = $rs >= 80 ? 'high' : ($rs >= 60 ? 'mid' : 'low');
                            $rs_tip  = $rs === 100
                                ? __('Ready to publish', 'lafactory-lister-for-ebay')
                                : sprintf(/* translators: %s: comma-separated list of what is missing */ __('Missing: %s', 'lafactory-lister-for-ebay'), implode(', ', $rs_missing));
                            ?>
                            <span class="lflister-health-score lflister-health-score-<?php echo esc_attr($rs_cls); ?>"
                                  title="<?php echo esc_attr($rs_tip); ?>"
                                  style="font-size:11px;cursor:help;">
                                <?php if ($rs === 100): ?>
                                    <span class="dashicons dashicons-yes" style="font-size:11px;width:11px;height:11px;margin:0;"></span>
                                <?php else: ?>
                                    <?php echo esc_html($rs); ?>%
                                <?php endif; ?>
                            </span>
                        </td>
                        <!-- Markup cell -->
                        <td style="text-align:center;">
                            <?php
                            // What the eBay price adds to the WooCommerce price.
                            // No fee is assumed: eBay fees depend on the category,
                            // the seller level and the marketplace.
                            $ebay_p = (float)($row['ebay_price'] ?? 0);
                            $wc_p   = (float)($row['product_price'] ?? 0);
                            if ($ebay_p > 0 && $wc_p > 0) {
                                $markup  = (int)round(($ebay_p - $wc_p) / $wc_p * 100);
                                $m_color = $markup >= 0 ? 'var(--lflister-success)' : 'var(--lflister-danger)';
                                $m_tip   = sprintf(
                                    /* translators: 1: eBay price, 2: WooCommerce price */
                                    __('eBay: %1$s | WooCommerce: %2$s', 'lafactory-lister-for-ebay'),
                                    number_format_i18n($ebay_p, 2), number_format_i18n($wc_p, 2)
                                );
                            ?>
                            <span style="font-size:11px;font-weight:700;color:<?php echo esc_attr($m_color); ?>;cursor:help;"
                                  title="<?php echo esc_attr($m_tip); ?>">
                                <?php echo esc_html(($markup > 0 ? '+' : '') . $markup); ?>%
                            </span>
                            <?php } else { ?>
                            <span style="color:var(--lflister-text-muted);font-size:11px;">-</span>
                            <?php } ?>
                        </td>
                        <td class="lflister-col-actions">
                            <div style="display:flex;gap:4px;justify-content:flex-end;flex-wrap:wrap;">
                                <?php if (!empty($row['listing_status']) && $row['listing_status'] === 'Active'): ?>
                                    <button type="button" class="lflister-btn lflister-btn-warning lflister-btn-sm lflister-end-listing"
                                            data-product-id="<?php echo (int)$row['product_id']; ?>"
                                            data-template-id="<?php echo esc_attr($template_id); ?>">
                                        <?php esc_html_e('End', 'lafactory-lister-for-ebay'); ?>
                                    </button>
                                <?php elseif ($lflister_tpl_stopped): ?>
                                    <!-- Stopped template: Publish gives way
                                         to Resume selling. -->
                                    <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-resume-template"
                                            data-template-id="<?php echo (int)$template_id; ?>"
                                            title="<?php esc_attr_e('Selling is stopped on this template', 'lafactory-lister-for-ebay'); ?>">
                                        <span class="dashicons dashicons-controls-play" style="font-size:12px;width:12px;height:12px;margin-top:1px;" aria-hidden="true"></span>
                                        <?php esc_html_e('Resume selling', 'lafactory-lister-for-ebay'); ?>
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="lflister-btn lflister-btn-primary lflister-btn-sm lflister-export-one"
                                            data-product-id="<?php echo (int)$row['product_id']; ?>"
                                            data-template-id="<?php echo esc_attr($template_id); ?>">
                                        <span class="dashicons dashicons-upload" style="font-size:12px;width:12px;height:12px;margin-top:1px;"></span>
                                        <?php esc_html_e('Publish', 'lafactory-lister-for-ebay'); ?>
                                    </button>
                                <?php endif; ?>
                                <!-- Quick Assign dropdown: also assign the product to another template -->
                                <?php if (count($lflister_qa_templates) > 1): ?>
                                <div class="lflister-qa-wrap" style="position:relative;display:inline-block;">
                                    <button type="button"
                                            class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-qa-toggle"
                                            title="<?php esc_attr_e('Also assign to another template', 'lafactory-lister-for-ebay'); ?>"
                                            style="padding:3px 7px;">
                                        <span class="dashicons dashicons-move" style="font-size:12px;width:12px;height:12px;margin-top:1px;"></span>
                                    </button>
                                    <div class="lflister-qa-dropdown" style="display:none;position:absolute;right:0;top:100%;z-index:200;background:var(--lflister-card-bg);border:1px solid var(--lflister-border);border-radius:var(--lflister-radius-sm);min-width:180px;box-shadow:0 4px 16px rgba(0,0,0,.12);padding:4px 0;">
                                        <div style="padding:5px 10px 4px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--lflister-text-muted);"><?php esc_html_e('Also assign to', 'lafactory-lister-for-ebay'); ?></div>
                                        <?php foreach ($lflister_qa_templates as $qt):
                                            if ((int)$qt['template_id'] === (int)$template_id) continue;
                                        ?>
                                        <button type="button"
                                                class="lflister-qa-option"
                                                data-product-id="<?php echo (int)$row['product_id']; ?>"
                                                data-from-template="<?php echo esc_attr($template_id); ?>"
                                                data-to-template="<?php echo (int)$qt['template_id']; ?>"
                                                style="display:block;width:100%;text-align:left;padding:6px 12px;background:none;border:none;cursor:pointer;font-size:12px;color:var(--lflister-text);transition:background .1s;"
                                                onmouseover="this.style.background='var(--lflister-bg)'"
                                                onmouseout="this.style.background='none'">
                                            <?php echo esc_html(($qt['name'] ?? '') !== '' ? $qt['name'] : sprintf(/* translators: %d: template ID */ __('Template #%d', 'lafactory-lister-for-ebay'), (int)$qt['template_id'])); ?>
                                        </button>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                                <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-unassign"
                                        data-product-id="<?php echo (int)$row['product_id']; ?>"
                                        data-template-id="<?php echo esc_attr($template_id); ?>"
                                        title="<?php esc_attr_e('Remove from template', 'lafactory-lister-for-ebay'); ?>"
                                        style="color:var(--lflister-danger);">
                                    <span class="dashicons dashicons-no" style="font-size:12px;width:12px;height:12px;margin-top:1px;"></span>
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php if ($lflister_total_pages > 1): ?>
        <div style="display:flex;align-items:center;justify-content:center;gap:8px;padding:16px 0;flex-wrap:wrap;">
            <?php if ($lflister_page > 1): ?>
                <a href="<?php echo esc_url(add_query_arg(['paged' => $lflister_page - 1, 'lflister_search' => $lflister_search], $lflister_base_url)); ?>"
                   class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                    <span class="dashicons dashicons-arrow-left-alt2" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Previous', 'lafactory-lister-for-ebay'); ?>
                </a>
            <?php endif; ?>

            <?php
            $lflister_range_start = max(1, $lflister_page - 2);
            $lflister_range_end   = min($lflister_total_pages, $lflister_page + 2);
            if ($lflister_range_start > 1): ?>
                <a href="<?php echo esc_url(add_query_arg(['paged' => 1, 'lflister_search' => $lflister_search], $lflister_base_url)); ?>" class="lflister-btn lflister-btn-ghost lflister-btn-sm">1</a>
                <?php if ($lflister_range_start > 2): ?><span style="color:var(--lflister-text-muted);">…</span><?php endif; ?>
            <?php endif; ?>

            <?php for ($lflister_i = $lflister_range_start; $lflister_i <= $lflister_range_end; $lflister_i++): ?>
                <?php if ($lflister_i === $lflister_page): ?>
                    <span class="lflister-btn lflister-btn-primary lflister-btn-sm" style="cursor:default;"><?php echo esc_html($lflister_i); ?></span>
                <?php else: ?>
                    <a href="<?php echo esc_url(add_query_arg(['paged' => $lflister_i, 'lflister_search' => $lflister_search], $lflister_base_url)); ?>"
                       class="lflister-btn lflister-btn-ghost lflister-btn-sm"><?php echo esc_html($lflister_i); ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($lflister_range_end < $lflister_total_pages): ?>
                <?php if ($lflister_range_end < $lflister_total_pages - 1): ?><span style="color:var(--lflister-text-muted);">…</span><?php endif; ?>
                <a href="<?php echo esc_url(add_query_arg(['paged' => $lflister_total_pages, 'lflister_search' => $lflister_search], $lflister_base_url)); ?>"
                   class="lflister-btn lflister-btn-ghost lflister-btn-sm"><?php echo esc_html($lflister_total_pages); ?></a>
            <?php endif; ?>

            <?php if ($lflister_page < $lflister_total_pages): ?>
                <a href="<?php echo esc_url(add_query_arg(['paged' => $lflister_page + 1, 'lflister_search' => $lflister_search], $lflister_base_url)); ?>"
                   class="lflister-btn lflister-btn-primary lflister-btn-sm">
                    <?php esc_html_e('Next', 'lafactory-lister-for-ebay'); ?>
                    <span class="dashicons dashicons-arrow-right-alt2" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

    <?php endif; ?>
</div>

<?php lflister_view_script('products-1', [
    'v0' => html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8'),
    'v1' => get_option('woocommerce_currency_pos', 'left'),
    'v2' => (int) wc_get_price_decimals(),
    'v3' => wc_get_price_decimal_separator(),
    'v4' => wc_get_price_thousand_separator(),
    'qgOn'        => __('Multi-Edit on: edit the price and stock, then save.', 'lafactory-lister-for-ebay'),
    'noChanges'   => __('No change to save.', 'lafactory-lister-for-ebay'),
    'saving'      => __('Saving...', 'lafactory-lister-for-ebay'),
    'saveAll'     => __('Save All Changes', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of products */
    'saved'       => __('Products saved: %d', 'lafactory-lister-for-ebay'),
    /* translators: 1: number of products refused, 2: number of products sent, 3: first reason */
    'saveFailed'  => __('Refused: %1$d of %2$d. %3$s', 'lafactory-lister-for-ebay'),
    'requestFail' => __('The request failed. Reload the page and try again.', 'lafactory-lister-for-ebay'),
    'badPrice'    => __('A price must be a number above 0, with a dot for decimals. Nothing was saved.', 'lafactory-lister-for-ebay'),
    'badStock'    => __('A stock must be zero or a positive whole number. Nothing was saved.', 'lafactory-lister-for-ebay'),
    'zeroStock'   => __('A stock of 0 ends the eBay listings of these products. Save anyway?', 'lafactory-lister-for-ebay'),
    'zeroStockTitle' => __('Confirm zero stock', 'lafactory-lister-for-ebay'),
    'zeroStockOk' => __('Set stock to zero', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of selected products */
    'selected'    => __('Selected: %d', 'lafactory-lister-for-ebay'),
    'assigning'   => __('Assigning...', 'lafactory-lister-for-ebay'),
    'assignedToo' => __('Product also assigned to that template.', 'lafactory-lister-for-ebay'),
    'assignFail'  => __('The assignment failed.', 'lafactory-lister-for-ebay'),
]); ?>

