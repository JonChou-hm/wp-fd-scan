<?php defined('ABSPATH') || exit;
LFLISTER_Admin::skip_nav();
// Translated labels of the listing statuses, used from the header on.
$status_labels = [
    'Active'    => __('Active', 'lafactory-lister-for-ebay'),
    'Ended'     => __('Ended', 'lafactory-lister-for-ebay'),
    'Error'     => __('Error', 'lafactory-lister-for-ebay'),
    'Pending'   => __('Pending', 'lafactory-lister-for-ebay'),
    'Syncing'   => __('Syncing', 'lafactory-lister-for-ebay'),
    'Sold'      => __('Sold', 'lafactory-lister-for-ebay'),
    'Scheduled' => __('Scheduled', 'lafactory-lister-for-ebay'),
    'Locked'    => __('Locked', 'lafactory-lister-for-ebay'),
];
$status_label = static function ($st) use ($status_labels) {
    return $status_labels[(string) $st] ?? (string) $st;
};
// One read per template, not one per row.
$tpl_cache = [];
$tpl_of = static function ($id) use (&$tpl_cache) {
    $id = (int) $id;
    if ($id <= 0) return null;
    if (!array_key_exists($id, $tpl_cache)) $tpl_cache[$id] = LFLISTER_Templates::get($id) ?: null;
    return $tpl_cache[$id];
};
?>
<div class="wrap lflister-wrap">

    <!-- Page Header -->
    <div class="lflister-page-header" id="lflister-main-content">
        <div class="lflister-page-header-left">
            <div class="lflister-page-icon" style="background:linear-gradient(135deg,var(--lflister-primary),var(--lflister-accent));">
                <span class="dashicons dashicons-store"></span>
            </div>
            <div>
                <h1 class="lflister-page-title"><?php esc_html_e('eBay Listings', 'lafactory-lister-for-ebay'); ?></h1>
                <p class="lflister-page-subtitle">
                    <?php /* translators: %d: number of listings */ printf(esc_html(_n('%d listing', '%d listings', (int)$total, 'lafactory-lister-for-ebay')), (int)$total); ?>
                    <?php if ($status): ?> &middot; <span style="color:var(--lflister-primary);font-weight:600;"><?php echo esc_html($status_label($status)); ?></span><?php endif; ?>
                </p>
            </div>
        </div>
        <div class="lflister-page-header-right">
            <!-- Bulk Actions button opens drawer -->
            <button type="button" id="lflister-open-bulk-drawer-btn" class="lflister-btn lflister-btn-ghost lflister-btn-sm"
                    title="<?php esc_attr_e('Open bulk operations panel (Alt+B)', 'lafactory-lister-for-ebay'); ?>"
                    onclick="if(window.lflisterOpenBulkDrawer) window.lflisterOpenBulkDrawer();">
                <span class="dashicons dashicons-admin-generic" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Bulk Ops', 'lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" id="lflister-export-csv-btn" class="lflister-btn lflister-btn-ghost lflister-btn-sm" title="<?php esc_attr_e('Download listings as CSV', 'lafactory-lister-for-ebay'); ?>">
                <span class="dashicons dashicons-download" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Export CSV', 'lafactory-lister-for-ebay'); ?>
            </button>
            <!-- Column visibility toggle -->
            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-col-toggle-btn" data-table="#lflister-listings-table" title="<?php esc_attr_e('Show/hide columns', 'lafactory-lister-for-ebay'); ?>" style="position:relative;">
                <span class="dashicons dashicons-visibility" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Columns', 'lafactory-lister-for-ebay'); ?>
            </button>
            <!-- View toggle (list/grid) -->
            <div class="lflister-view-toggle" style="margin-right:4px;" title="<?php esc_attr_e('Switch between list and card view', 'lafactory-lister-for-ebay'); ?>">
                <button type="button" class="lflister-view-toggle-btn active" data-view="list" title="<?php esc_attr_e('List view', 'lafactory-lister-for-ebay'); ?>">
                    <span class="dashicons dashicons-list-view" style="font-size:14px;width:14px;height:14px;"></span>
                </button>
                <button type="button" class="lflister-view-toggle-btn" data-view="grid" title="<?php esc_attr_e('Grid view', 'lafactory-lister-for-ebay'); ?>">
                    <span class="dashicons dashicons-grid-view" style="font-size:14px;width:14px;height:14px;"></span>
                </button>
            </div>
            <!-- Fix Sold Out Listings button -->
            <?php
            global $wpdb;
            $_sold_out_count = 0;
            try {
                $_sold_out_count = (int)$wpdb->get_var(
                    "SELECT COUNT(l.id)
                     FROM {$wpdb->prefix}lflister_listings l
                     INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = l.product_id AND pm.meta_key = '_stock_status'
                     WHERE l.status = 'Active' AND pm.meta_value = 'outofstock'"
                );
            } catch (Throwable $e) {}
            ?>
            <?php if ($_sold_out_count > 0): ?>
            <button type="button" id="lflister-fix-soldout-btn" class="lflister-btn lflister-btn-sm"
                    style="background:var(--lflister-danger-bg);color:var(--lflister-danger);border:1px solid color-mix(in srgb, var(--lflister-danger) 27%, transparent);"
                    title="<?php esc_attr_e('Fix active eBay listings where WooCommerce product is sold out', 'lafactory-lister-for-ebay'); ?>">
                <span class="dashicons dashicons-warning" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php /* translators: %d: number of sold-out listings */ printf(esc_html__('Fix Sold Out (%d)', 'lafactory-lister-for-ebay'), (int)$_sold_out_count); ?>
            </button>
            <?php endif; ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates')); ?>" class="lflister-btn lflister-btn-primary lflister-btn-sm">
                <span class="dashicons dashicons-plus-alt" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Export More', 'lafactory-lister-for-ebay'); ?>
            </a>
        </div>
    </div>

    <!-- Sold Out Listings Modal -->
    <div id="lflister-soldout-modal" style="display:none;position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.5);align-items:center;justify-content:center;">
        <div style="background:var(--lflister-surface);border-radius:var(--lflister-radius);box-shadow:0 20px 60px rgba(0,0,0,.3);max-width:520px;width:90%;padding:0;overflow:hidden;">
            <div style="padding:20px 24px;border-bottom:1px solid var(--lflister-border);display:flex;align-items:center;justify-content:space-between;">
                <h3 style="margin:0;font-size:16px;font-weight:700;display:flex;align-items:center;gap:8px;">
                    <span class="dashicons dashicons-warning" style="color:var(--lflister-danger);font-size:18px;width:18px;height:18px;"></span>
                    <?php esc_html_e('Sold Out Listings', 'lafactory-lister-for-ebay'); ?>
                </h3>
                <button type="button" id="lflister-soldout-modal-close" style="background:none;border:none;cursor:pointer;color:var(--lflister-text-muted);padding:4px;">
                    <span class="dashicons dashicons-no-alt" style="font-size:18px;width:18px;height:18px;"></span>
                </button>
            </div>
            <div style="padding:20px 24px;">
                <div id="lflister-soldout-modal-content">
                    <p style="font-size:13px;color:var(--lflister-text);margin:0 0 16px;">
                        <?php printf(
                            /* translators: %d: number of active eBay listings */
                            esc_html(_n('%d active eBay listing has a WooCommerce product with zero stock. Choose an action:', '%d active eBay listings have a WooCommerce product with zero stock. Choose an action:', (int)$_sold_out_count, 'lafactory-lister-for-ebay')), (int)$_sold_out_count); ?>
                    </p>
                    <div style="display:flex;flex-direction:column;gap:10px;">
                        <button type="button" id="lflister-soldout-end-all" class="lflister-btn lflister-btn-danger" style="justify-content:center;">
                            <span class="dashicons dashicons-no-alt" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                            <?php esc_html_e('End all sold-out listings on eBay', 'lafactory-lister-for-ebay'); ?>
                        </button>
                        <?php
                        // Business rule: no action here revises the quantity to 0
                        // while keeping the listing active. A listing for a product
                        // that cannot be shipped must not stay online, and billed,
                        // and eBay refuses Quantity=0 (error 515) as long as
                        // Out-of-Stock Control is not enabled.
                        ?>
                        <p style="font-size:12px;color:var(--lflister-text-muted);margin:0;line-height:1.5;">
                            <?php esc_html_e('Setting the quantity to 0 is no longer offered: eBay rejects quantity 0 (error 515) unless Out-of-Stock Control is on, and with it the listing stays online - and billable - for a product you cannot ship.', 'lafactory-lister-for-ebay'); ?>
                        </p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-listings&filter=oos')); ?>" class="lflister-btn lflister-btn-ghost" style="justify-content:center;text-decoration:none;">
                            <span class="dashicons dashicons-visibility" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                            <?php esc_html_e('Review listings manually', 'lafactory-lister-for-ebay'); ?>
                        </a>
                    </div>
                </div>
                <div id="lflister-soldout-modal-result" style="display:none;margin-top:12px;"></div>
            </div>
        </div>
    </div>
    <?php lflister_view_script('listings-1', [
    'v0' => __('Done.', 'lafactory-lister-for-ebay'),
    'v1' => __('Error. Check logs.', 'lafactory-lister-for-ebay'),
    'v2' => __('Network error. Please retry.', 'lafactory-lister-for-ebay'),
]); ?>

    <?php LFLISTER_Admin::show_notice(); ?>


    <!-- Status filter tabs, including Pending, Error and Locked -->
    <?php
    // Compute tab counts from the unfiltered total via DB; fall back to $listings for quick counts
    global $wpdb;
    $tab_counts = [];
    try {
        $rows = $wpdb->get_results("SELECT status, COUNT(*) AS cnt FROM {$wpdb->prefix}lflister_listings GROUP BY status", ARRAY_A);
        foreach ((array)$rows as $r) {
            $tab_counts[strtolower($r['status'])] = (int)$r['cnt'];
        }
        $tab_all     = array_sum($tab_counts);
        $tab_active  = $tab_counts['active']  ?? 0;
        $tab_ended   = $tab_counts['ended']   ?? 0;
        $tab_pending = $tab_counts['pending'] ?? 0;
        $tab_error   = ($tab_counts['error']  ?? 0) + ($tab_counts['4'] ?? 0);
        $tab_locked  = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings WHERE locked = 1");
    } catch (Throwable $e) {
        // Fallback: use $listings array counts (may reflect current filter only)
        $tab_all     = (int)$total;
        $tab_active  = count(array_filter((array)$listings, fn($l) => strtolower($l['status'] ?? '') === 'active'));
        $tab_ended   = count(array_filter((array)$listings, fn($l) => strtolower($l['status'] ?? '') === 'ended'));
        $tab_pending = count(array_filter((array)$listings, fn($l) => strtolower($l['status'] ?? '') === 'pending'));
        $tab_error   = count(array_filter((array)$listings, fn($l) => strtolower($l['status'] ?? '') === 'error' || ($l['status'] ?? '') == 4));
        $tab_locked  = count(array_filter((array)$listings, fn($l) => !empty($l['locked'])));
    }
    ?>

    <?php /* Header, saved views and unified toolbar (page-head /
            page-head-actions / lst-savedviews / lst-toolbar / seg / seg-btn /
            lst-search / lst-sel / lst-divider). The matching CSS sits at the end
            of admin.css and uses the tokens. */ ?>
    <?php /* The screen title, the counter and the Export CSV button live in
             the page header above, so this block only holds the row of
             actions specific to this screen. The `.lflister-page-head` container
             carries the spacing before the saved views. */ ?>
    <div class="lflister-page-head lflister-page-head--actions-only">
        <div class="lflister-page-head-actions">
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-products')); ?>" class="lflister-btn lflister-btn-primary lflister-btn-sm">
                <span class="dashicons dashicons-plus-alt"></span>
                <?php esc_html_e('Publish products', 'lafactory-lister-for-ebay'); ?>
            </a>
        </div>
    </div>

    <div class="lflister-lst-savedviews" role="group" aria-label="<?php esc_attr_e('Saved listing views', 'lafactory-lister-for-ebay'); ?>">
        <?php
        // Each view is a real query of page_listings(): a status, or one of
        // its `filter` values. A chip that only changed the URL would show the
        // same rows under another name.
        $cur_filter = LFLISTER_View_Args::key('filter');
        $views = [
            ['all',       __('All', 'lafactory-lister-for-ebay'),             'dashicons-star-filled', null,       [],                      !$status && !$cur_filter],
            ['attention', __('Errors', 'lafactory-lister-for-ebay'),          'dashicons-warning',     $tab_error, ['status' => 'Error'],  $status === 'Error' && !$cur_filter],
            ['stale',     __('Not synced >14d', 'lafactory-lister-for-ebay'), 'dashicons-clock',       null,       ['filter' => 'stale'],  $cur_filter === 'stale'],
            ['lowstock',  __('Stock <3', 'lafactory-lister-for-ebay'),        'dashicons-warning',     null,       ['filter' => 'lowstock'], $cur_filter === 'lowstock'],
            ['oos',       __('Sold out in WooCommerce', 'lafactory-lister-for-ebay'), 'dashicons-dismiss', null, ['filter' => 'oos'],    $cur_filter === 'oos'],
        ];
        $base = LFLISTER_View_Args::sign(remove_query_arg(['status', 'filter', 'paged', 'sv', 'filter_oos']));
        foreach ($views as [$slug, $label, $icon, $cnt, $args, $is_on]):
            $active = $is_on ? ' active' : '';
            $href = $args ? add_query_arg($args, $base) : $base;
        ?>
        <a class="lflister-sv-chip<?php echo esc_attr($active); ?>" href="<?php echo esc_url($href); ?>"<?php echo $active ? ' aria-current="page"' : ''; ?>>
            <span class="dashicons <?php echo esc_attr($icon); ?>"></span>
            <?php echo esc_html($label); ?>
            <?php if ($cnt): ?><span class="lflister-sv-count">(<?php echo (int)$cnt; ?>)</span><?php endif; ?>
        </a>
        <?php endforeach; ?>
    </div>

    <div class="lflister-lst-toolbar">
        <div class="lflister-seg" role="group" aria-label="<?php esc_attr_e('Listing status', 'lafactory-lister-for-ebay'); ?>">
            <?php
            $segs = [
                ['',        __('All',     'lafactory-lister-for-ebay'), $tab_all, null],
                ['Active',  __('Active',  'lafactory-lister-for-ebay'), $tab_active,  'success'],
                ['Pending', __('Pending', 'lafactory-lister-for-ebay'), $tab_pending, 'warning'],
                ['Error',   __('Error',   'lafactory-lister-for-ebay'), $tab_error,   'danger'],
                ['Ended',   __('Ended',   'lafactory-lister-for-ebay'), $tab_ended,   'muted'],
            ];
            foreach ($segs as [$st, $lbl, $cnt, $tone]):
                $is_active = ($status === $st);
                $seg_base = LFLISTER_View_Args::sign(remove_query_arg(['status', 'filter', 'paged', 'sv', 'filter_oos']));
                $href = $st ? add_query_arg('status', $st, $seg_base) : $seg_base;
                $is_active = $is_active && !$cur_filter;
                $cls = 'lflister-seg-btn' . ($is_active ? ' active' : '') . ($st === 'Error' && $cnt > 0 ? ' has-danger' : '');
            ?>
            <a class="<?php echo esc_attr($cls); ?>" href="<?php echo esc_url($href); ?>"<?php echo $is_active ? ' aria-current="page"' : ''; ?>>
                <?php if ($tone): ?><span class="lflister-seg-dot lflister-seg-dot-<?php echo esc_attr($tone); ?>"></span><?php endif; ?>
                <?php echo esc_html($lbl); ?>
                <span class="lflister-seg-count"><?php echo number_format((int)$cnt); ?></span>
            </a>
            <?php endforeach; ?>
        </div>
        <div class="lflister-lst-divider"></div>
        <label class="lflister-lst-search">
            <span class="dashicons dashicons-search"></span>
            <?php /* Wired to the client-side filter in admin.js (delegation
                     on `.lflister-lst-search input`). */ ?>
            <input type="text" id="lflister-listings-search-toolbar" placeholder="<?php esc_attr_e('Search title, SKU, listing number...', 'lafactory-lister-for-ebay'); ?>">
            <span class="lflister-kbd-hint">/</span>
        </label>
    </div>

    <?php if (empty($listings)): ?>
        <div style="margin-top:20px;">
            <div class="lflister-card" style="text-align:center;padding:48px 32px;">
                <div style="width:72px;height:72px;margin:0 auto 20px;background:linear-gradient(135deg,#e0f2fe,#dbeafe);border-radius:20px;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 16px rgba(14,165,233,.15);">
                    <span class="dashicons dashicons-store" style="margin:0;color:#0ea5e9;font-size:36px;width:36px;height:36px;"></span>
                </div>
                <h3 style="margin:0 0 8px;font-size:20px;font-weight:800;color:var(--lflister-text);">
                    <?php if ($status || $cur_filter): ?>
                        <?php esc_html_e('No listings match this view', 'lafactory-lister-for-ebay'); ?>
                    <?php else: ?>
                        <?php esc_html_e('No listings yet', 'lafactory-lister-for-ebay'); ?>
                    <?php endif; ?>
                </h3>
                <p style="color:var(--lflister-text-muted);font-size:14px;max-width:420px;margin:0 auto 24px;line-height:1.6;">
                    <?php if ($status || $cur_filter): ?>
                        <?php esc_html_e('Switch view or show all listings.', 'lafactory-lister-for-ebay'); ?>
                    <?php else: ?>
                        <?php esc_html_e('Listings appear here once you export products to eBay via a template. Create a template, assign products, and run the export.', 'lafactory-lister-for-ebay'); ?>
                    <?php endif; ?>
                </p>
                <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
                    <?php if ($status || $cur_filter): ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-listings')); ?>" class="lflister-btn lflister-btn-ghost">
                            <span class="dashicons dashicons-arrow-left-alt" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                            <?php esc_html_e('View All Listings', 'lafactory-lister-for-ebay'); ?>
                        </a>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates')); ?>" class="lflister-btn lflister-btn-primary">
                        <span class="dashicons dashicons-layout" style="font-size:15px;width:15px;height:15px;margin-top:1px;"></span>
                        <?php esc_html_e('Create a Template', 'lafactory-lister-for-ebay'); ?>
                    </a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-products')); ?>" class="lflister-btn lflister-btn-ghost">
                        <span class="dashicons dashicons-products" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                        <?php esc_html_e('Browse Products', 'lafactory-lister-for-ebay'); ?>
                    </a>
                </div>
                <div style="margin-top:28px;padding-top:20px;border-top:1px solid var(--lflister-border);display:flex;gap:24px;justify-content:center;flex-wrap:wrap;">
                    <div style="text-align:center;">
                        <div style="width:28px;height:28px;background:var(--lflister-primary-bg);border-radius:8px;display:flex;align-items:center;justify-content:center;margin:0 auto 6px;">
                            <span class="dashicons dashicons-layout" style="font-size:14px;width:14px;height:14px;color:var(--lflister-primary);"></span>
                        </div>
                        <div style="font-size:11px;font-weight:700;color:var(--lflister-text);margin-bottom:2px;"><?php esc_html_e('1. Create Template', 'lafactory-lister-for-ebay'); ?></div>
                        <div style="font-size:11px;color:var(--lflister-text-muted);"><?php esc_html_e('Define pricing, category, shipping', 'lafactory-lister-for-ebay'); ?></div>
                    </div>
                    <div style="text-align:center;color:var(--lflister-text-muted);align-self:center;font-size:18px;">&#8594;</div>
                    <div style="text-align:center;">
                        <div style="width:28px;height:28px;background:#f0fdf4;border-radius:8px;display:flex;align-items:center;justify-content:center;margin:0 auto 6px;">
                            <span class="dashicons dashicons-products" style="font-size:14px;width:14px;height:14px;color:#16a34a;"></span>
                        </div>
                        <div style="font-size:11px;font-weight:700;color:var(--lflister-text);margin-bottom:2px;"><?php esc_html_e('2. Assign Products', 'lafactory-lister-for-ebay'); ?></div>
                        <div style="font-size:11px;color:var(--lflister-text-muted);"><?php esc_html_e('Pick which products to list', 'lafactory-lister-for-ebay'); ?></div>
                    </div>
                    <div style="text-align:center;color:var(--lflister-text-muted);align-self:center;font-size:18px;">&#8594;</div>
                    <div style="text-align:center;">
                        <div style="width:28px;height:28px;background:#eff6ff;border-radius:8px;display:flex;align-items:center;justify-content:center;margin:0 auto 6px;">
                            <span class="dashicons dashicons-upload" style="font-size:14px;width:14px;height:14px;color:#2563eb;"></span>
                        </div>
                        <div style="font-size:11px;font-weight:700;color:var(--lflister-text);margin-bottom:2px;"><?php esc_html_e('3. Export to eBay', 'lafactory-lister-for-ebay'); ?></div>
                        <div style="font-size:11px;color:var(--lflister-text-muted);"><?php esc_html_e('Listings appear here instantly', 'lafactory-lister-for-ebay'); ?></div>
                    </div>
                </div>
            </div>
        </div>
    <?php else: ?>




        <?php /* The search field is the wide one in the toolbar above: the
                 page carries a single search. */ ?>
        <!-- Grid view container (hidden by default, toggled by JS) -->
        <div id="lflister-listings-grid" class="lflister-listings-grid" style="display:none;">
            <?php foreach ((array)$listings as $listing): ?>
            <div class="lflister-listing-card" data-id="<?php echo esc_attr($listing['id'] ?? ''); ?>">
                <div class="lflister-listing-card-img">🛍️</div>
                <div class="lflister-listing-card-title"><?php echo esc_html($listing['title'] ?? __('Untitled', 'lafactory-lister-for-ebay')); ?></div>
                <div class="lflister-listing-card-meta">
                    <span><?php echo esc_html($status_label($listing['status'] ?? '')); ?></span>
                    <span><?php /* translators: %d: quantity published on eBay */ echo esc_html(sprintf(__('Qty %d', 'lafactory-lister-for-ebay'), (int) ($listing['ebay_quantity'] ?? 0))); ?></span>
                </div>
                <div class="lflister-listing-card-price"><?php echo isset($listing['ebay_price']) ? esc_html(($listing['currency'] ?? '') . ' ' . number_format((float)$listing['ebay_price'], 2)) : ''; ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="lflister-table-wrap">
            <table class="lflister-table" id="lflister-listings-table" role="grid" aria-label="<?php esc_attr_e('eBay Listings', 'lafactory-lister-for-ebay'); ?>">
                <thead>
                    <tr>
                        <th style="width:38px;padding-left:16px;"><input type="checkbox" id="lflister-listings-select-all-th" aria-label="<?php esc_attr_e('Select all listings', 'lafactory-lister-for-ebay'); ?>"></th>
                        <th class="lflister-col-id lflister-sortable lflister-col-hidden" data-col="id" style="width:50px;cursor:pointer;user-select:none;display:none;">
                            ID <span class="lflister-sort-icon" style="opacity:.4;font-size:10px;">&#9651;</span>
                        </th>
                        <th class="lflister-sortable" data-col="product" style="cursor:pointer;user-select:none;">
                            <?php esc_html_e('Product', 'lafactory-lister-for-ebay'); ?> <span class="lflister-sort-icon" style="opacity:.4;font-size:10px;">&#9651;</span>
                        </th>
                        <th class="lflister-sortable" data-col="price" style="width:100px;cursor:pointer;user-select:none;">
                            <?php esc_html_e('Price', 'lafactory-lister-for-ebay'); ?> <span class="lflister-sort-icon" style="opacity:.4;font-size:10px;">&#9651;</span>
                        </th>
                        <?php /* This column carries the quantity PUBLISHED on
                                 eBay, not the WooCommerce stock, and the heading
                                 says so: a column named "Quantity" alone could be
                                 read as either. */ ?>
                        <th class="lflister-sortable" data-col="qty" style="width:70px;cursor:pointer;user-select:none;"
                            title="<?php esc_attr_e('Quantity actually published on eBay, not the WooCommerce stock', 'lafactory-lister-for-ebay'); ?>">
                            <?php esc_html_e('eBay Qty', 'lafactory-lister-for-ebay'); ?> <span class="lflister-sort-icon" style="opacity:.4;font-size:10px;">&#9651;</span>
                        </th>
                        <th style="width:110px;"><?php esc_html_e('Status', 'lafactory-lister-for-ebay'); ?></th>
                        <!-- Days Listed column -->
                        <th class="lflister-sortable" data-col="age" style="width:70px;cursor:pointer;user-select:none;text-align:center;" title="<?php esc_attr_e('Days since first listed on eBay', 'lafactory-lister-for-ebay'); ?>">
                            <?php esc_html_e('Age', 'lafactory-lister-for-ebay'); ?> <span class="lflister-sort-icon" style="opacity:.4;font-size:10px;">&#9651;</span>
                        </th>
                        <th style="width:80px;text-align:center;" title="<?php esc_attr_e('Health score: price set, qty > 0, recently synced, has eBay ID', 'lafactory-lister-for-ebay'); ?>">
                            <?php esc_html_e('Health', 'lafactory-lister-for-ebay'); ?>
                        </th>
                        <th class="lflister-sortable lflister-col-date" data-col="sync" style="width:130px;cursor:pointer;user-select:none;">
                            <?php esc_html_e('Last Sync', 'lafactory-lister-for-ebay'); ?> <span class="lflister-sort-icon" style="opacity:.4;font-size:10px;">&#9651;</span>
                        </th>
                        <th style="width:60px;text-align:center;" title="<?php esc_attr_e('Lock prevents auto-sync', 'lafactory-lister-for-ebay'); ?>">
                            <span class="dashicons dashicons-lock" style="font-size:14px;width:14px;height:14px;color:var(--lflister-text-muted);" title="<?php esc_attr_e('Lock', 'lafactory-lister-for-ebay'); ?>"></span>
                        </th>
                        <th class="lflister-col-actions" style="width:90px;"><?php esc_html_e('Actions', 'lafactory-lister-for-ebay'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($listings as $l):
                    $status_class = $l['status'] === 'Active' ? 'active' : ($l['status'] === 'Ended' ? 'ended' : 'pending');
                    $listing_title = trim((string)($l['title'] ?? ''));
                    if ($listing_title === '') {
                        $listing_title = (string)($l['product_name'] ?? ('#' . (int)$l['id']));
                    }
                ?>
                    <?php
                    $row_tpl_obj = $tpl_of($l['template_id'] ?? 0);
                    $row_tpl_name = $row_tpl_obj ? ($row_tpl_obj['name'] ?? '') : '';
                    ?>
                    <tr data-sync="<?php echo (int)($l['last_sync'] ?? 0); ?>" data-listing-id="<?php echo (int)$l['id']; ?>" data-status="<?php echo esc_attr($l['status']); ?>" data-title="<?php echo esc_attr($listing_title); ?>" data-price="<?php echo esc_attr($l['ebay_price'] ?? ''); ?>" data-ebay-id="<?php echo esc_attr($l['ebay_item_id'] ?? ''); ?>" data-ebay-url="<?php echo esc_attr($l['ebay_url'] ?? ''); ?>" data-template="<?php echo esc_attr($row_tpl_name); ?>" data-currency="<?php echo esc_attr($l['currency'] ?? 'USD'); ?>">
                        <td style="padding-left:16px;" role="gridcell">
                            <input type="checkbox" class="lflister-listing-check" value="<?php echo (int)$l['id']; ?>"
                                   aria-label="<?php /* translators: %s: listing title */ echo esc_attr(sprintf(__('Select listing %s', 'lafactory-lister-for-ebay'), $listing_title)); ?>">
                        </td>
                        <td class="lflister-col-id lflister-col-hidden" style="display:none;"><?php echo (int)$l['id']; ?></td>
                        <td>
                            <!-- Inline title edit -->
                            <div class="lflister-listing-title-wrap" style="display:flex;align-items:flex-start;gap:6px;">
                                <div style="flex:1;min-width:0;">
                                    <div class="lflister-listing-title-display">
                                        <a href="<?php echo esc_url((string) get_edit_post_link((int)$l['product_id'])); ?>"
                                           style="font-weight:600;color:var(--lflister-text);text-decoration:none;"
                                           onmouseover="this.style.color='var(--lflister-primary)'" onmouseout="this.style.color='var(--lflister-text)'">
                                            <?php echo esc_html($listing_title); ?>
                                        </a>
                                    </div>
                                    <div class="lflister-listing-title-edit" style="display:none;">
                                        <input type="text"
                                               class="lflister-inline-title-input"
                                               value="<?php echo esc_attr($listing_title); ?>"
                                               data-listing-id="<?php echo (int)$l['id']; ?>"
                                               data-original="<?php echo esc_attr($listing_title); ?>"
                                               maxlength="80"
                                               style="width:100%;font-size:13px;font-weight:600;padding:4px 8px;border:1px solid var(--lflister-primary);border-radius:6px;background:var(--lflister-bg);color:var(--lflister-text);outline:none;box-shadow:0 0 0 2px var(--lflister-primary-bg);">
                                        <div style="display:flex;align-items:center;gap:6px;margin-top:4px;">
                                            <button type="button" class="lflister-inline-title-save lflister-btn lflister-btn-primary lflister-btn-xs">
                                                <?php esc_html_e('Save', 'lafactory-lister-for-ebay'); ?>
                                            </button>
                                            <button type="button" class="lflister-inline-title-cancel lflister-btn lflister-btn-ghost lflister-btn-xs">
                                                <?php esc_html_e('Cancel', 'lafactory-lister-for-ebay'); ?>
                                            </button>
                                            <span class="lflister-inline-title-charcount" style="font-size:10px;color:var(--lflister-text-muted);margin-left:auto;"><?php esc_html_e('80 characters max', 'lafactory-lister-for-ebay'); ?></span>
                                        </div>
                                    </div>
                                </div>
                                <button type="button" class="lflister-inline-title-btn lflister-btn lflister-btn-ghost lflister-btn-xs"
                                        title="<?php esc_attr_e('Edit eBay listing title', 'lafactory-lister-for-ebay'); ?>"
                                        aria-label="<?php esc_attr_e('Edit eBay listing title', 'lafactory-lister-for-ebay'); ?>"
                                        style="opacity:0;transition:opacity .15s;flex-shrink:0;margin-top:1px;">
                                    <span class="dashicons dashicons-edit" style="font-size:12px;width:12px;height:12px;" aria-hidden="true"></span>
                                </button>
                            </div>
                            <?php if (!empty($l['ebay_item_id'])): ?>
                                <div style="font-size:11px;color:var(--lflister-text-muted);margin-top:2px;display:flex;align-items:center;gap:4px;">
                                    <span class="dashicons dashicons-store" style="font-size:10px;width:10px;height:10px;flex-shrink:0;"></span>
                                    <?php if (!empty($l['ebay_url'])): ?>
                                        <a href="<?php echo esc_url($l['ebay_url']); ?>" target="_blank" rel="noopener"
                                           style="font-family:monospace;font-size:11px;color:var(--lflister-primary);text-decoration:none;display:flex;align-items:center;gap:2px;">
                                            <?php echo esc_html($l['ebay_item_id']); ?>
                                            <span class="dashicons dashicons-external" style="font-size:10px;width:10px;height:10px;"></span>
                                        </a>
                                    <?php else: ?>
                                        <span style="font-family:monospace;font-size:11px;"><?php echo esc_html($l['ebay_item_id']); ?></span>
                                    <?php endif; ?>
                                    <span class="lflister-copy-id" data-copy="<?php echo esc_attr($l['ebay_item_id']); ?>" title="<?php esc_attr_e('Copy ID', 'lafactory-lister-for-ebay'); ?>" style="cursor:pointer;color:var(--lflister-text-muted);"><span class="dashicons dashicons-clipboard" style="font-size:10px;width:10px;height:10px;"></span></span>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($l['template_id'])): ?>
                                <?php $tpl = $row_tpl_obj; ?>
                                <div style="font-size:11px;color:var(--lflister-text-muted);margin-top:1px;display:flex;align-items:center;gap:4px;">
                                    <span class="dashicons dashicons-layout" style="font-size:10px;width:10px;height:10px;"></span>
                                    <?php if ($tpl): ?>
                                        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates&action=edit&id=' . (int)$l['template_id'])); ?>"
                                           style="color:var(--lflister-primary);text-decoration:none;">
                                            <?php echo esc_html($tpl['name']); ?>
                                        </a>
                                    <?php else: ?>
                                        <?php /* translators: %d: template ID */ echo esc_html(sprintf(__('Template #%d', 'lafactory-lister-for-ebay'), (int)$l['template_id'])); ?>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td role="gridcell" aria-haspopup="true">
                            <?php if (!empty($l['ebay_price'])): ?>
                                <span style="display:flex;align-items:center;gap:4px;">
                                    <span class="lflister-editable lflister-inline-price" tabindex="0" role="button"
                                          data-listing-id="<?php echo (int)$l['id']; ?>"
                                          data-price="<?php echo esc_attr($l['ebay_price']); ?>"
                                          data-currency="<?php echo esc_attr((string)$l['currency']); ?>"
                                          title="<?php esc_attr_e('Click to edit price', 'lafactory-lister-for-ebay'); ?>"
                                          style="font-weight:600;cursor:pointer;">
                                        <?php echo esc_html($l['currency'] . ' ' . number_format((float)$l['ebay_price'], 2)); ?>
                                    </span>
                                </span>
                                <?php /* The listing does not follow the
                                         price rule of its template. The
                                         badge carries BOTH values - what eBay holds
                                         (struck through) and what the rule expects -
                                         because an "out of sync" with no figures
                                         allows no decision. Amber and not red: this
                                         is not a failure, it is a listing to
                                         requalify. */ ?>
                                <?php if (!empty($l['price_drift'])): ?>
                                    <span class="lflister-price-drift"
                                          aria-label="<?php esc_attr_e('Price out of sync', 'lafactory-lister-for-ebay'); ?>"
                                          title="<?php esc_attr_e('Price out of sync', 'lafactory-lister-for-ebay'); ?> - <?php esc_attr_e('This listing no longer follows the price rule of its template: eBay holds the first price, the rule expects the second.', 'lafactory-lister-for-ebay'); ?>"
                                          style="display:flex;align-items:baseline;flex-wrap:wrap;gap:3px;width:fit-content;max-width:100%;margin-top:4px;padding:1px 5px;border:1px solid #e0a800;border-radius:3px;background:rgba(255,193,7,.14);color:#8a6100;font-size:11px;line-height:16px;cursor:help;">
                                        <span class="dashicons dashicons-warning" style="font-size:11px;width:11px;height:11px;margin:0;"></span>
                                        <span style="text-decoration:line-through;opacity:.75;"><?php echo esc_html(number_format((float)$l['ebay_price'], 2)); ?></span>
                                        <span aria-hidden="true" style="opacity:.7;">&rarr;</span>
                                        <span style="font-weight:600;"><?php echo esc_html(number_format((float)$l['expected_price'], 2) . ' ' . $l['price_currency']); ?></span>
                                    </span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span style="color:var(--lflister-text-light);">-</span>
                            <?php endif; ?>
                        </td>
                        <!-- Inline quantity edit -->
                        <td style="text-align:center;" role="gridcell" aria-haspopup="true">
                            <span class="lflister-editable lflister-inline-qty" tabindex="0" role="button"
                                  data-listing-id="<?php echo (int)$l['id']; ?>"
                                  data-qty="<?php echo (int)$l['ebay_quantity']; ?>"
                                  title="<?php esc_attr_e('Click to edit quantity', 'lafactory-lister-for-ebay'); ?>"
                                  style="font-weight:500;cursor:pointer;display:inline-block;min-width:28px;text-align:center;border-radius:4px;padding:1px 4px;transition:background .15s;">
                                <?php echo (int)$l['ebay_quantity']; ?>
                            </span>
                        </td>
                        <td>
                            <?php
                            $badge_map = [
                                'Active'  => 'lflister-status-active',
                                'Ended'   => 'lflister-status-ended',
                                'Error'   => 'lflister-status-error',
                                'Pending' => 'lflister-status-pending',
                                'Syncing' => 'lflister-status-syncing',
                            ];
                            $badge_cls = $badge_map[$l['status']] ?? 'lflister-status-ended';
                            ?>
                            <span class="lflister-badge <?php echo esc_attr($badge_cls); ?>"
                                  role="status"
                                  aria-label="<?php /* translators: %s: listing status */ echo esc_attr(sprintf(__('Status: %s', 'lafactory-lister-for-ebay'), $status_label($l['status']))); ?>">
                                <?php echo esc_html($status_label($l['status'])); ?>
                            </span>
                            <?php if ($l['status'] === 'Error' && !empty($l['last_error']) && class_exists('LFLISTER_Error_Dict')): ?>
                                <?php $err_info = LFLISTER_Error_Dict::lookup('', $l['last_error']); ?>
                                <?php if ($err_info): ?>
                                <span class="lflister-error-hint"
                                      title="<?php /* translators: 1: error title, 2: error description, 3: what to do */ echo esc_attr(sprintf(__('%1$s: %2$s | Fix: %3$s', 'lafactory-lister-for-ebay'), $err_info['title'], $err_info['desc'], $err_info['action'])); ?>"
                                      style="cursor:help;margin-left:4px;display:inline-flex;align-items:center;vertical-align:middle;">
                                    <span class="dashicons dashicons-editor-help" style="font-size:13px;width:13px;height:13px;color:var(--lflister-warning);"></span>
                                </span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <!-- Days Listed age badge. last_sync is not used as a fallback:
                             it is NOT the first listing date. -->
                        <?php
                        // listing_start is the unix time eBay gave as StartTime.
                        $lflister_first_listed_ts = (int) ($l['listing_start'] ?? 0);
                        if ($lflister_first_listed_ts < 1262304000) $lflister_first_listed_ts = 0;  // floor: 2010-01-01
                        ?>
                        <td style="text-align:center;" data-sort-val="<?php
                            echo (int) ($lflister_first_listed_ts ? floor((time() - $lflister_first_listed_ts) / 86400) : 9999);
                        ?>">
                            <?php
                            $listed_ts2 = $lflister_first_listed_ts;
                            if ($listed_ts2 > 0):
                                $days_listed = (int)floor((time() - $listed_ts2) / 86400);
                                $age_badge_cls = $days_listed > 30 ? 'lflister-age-warn' : '';
                                $age_badge_cls = $days_listed > 60 ? 'lflister-age-critical' : $age_badge_cls;
                            ?>
                                <div style="display:flex;flex-direction:column;align-items:center;gap:2px;">
                                    <span class="<?php echo esc_attr($age_badge_cls); ?>" style="font-size:12px;font-weight:600;"
                                          title="<?php echo esc_attr(wp_date('Y-m-d', (int) $listed_ts2)); ?>">
                                        <?php /* translators: %d: number of days, abbreviated */ echo esc_html(sprintf(__('%dd', 'lafactory-lister-for-ebay'), $days_listed)); ?>
                                    </span>
                                </div>
                            <?php else: ?>
                                <span style="color:var(--lflister-text-light);font-size:11px;">-</span>
                            <?php endif; ?>
                        </td>
                        <!-- Health score column -->
                        <td style="text-align:center;">
                            <?php
                            // Calculate listing health score (0-100)
                            $hs = 0;
                            if (!empty($l['ebay_item_id']))   $hs += 25; // has eBay ID
                            if (!empty($l['ebay_price']) && (float)$l['ebay_price'] > 0) $hs += 25; // price set
                            if (!empty($l['ebay_quantity']) && (int)$l['ebay_quantity'] > 0) $hs += 25; // qty > 0
                            if (!empty($l['last_sync']) && (time() - (int)$l['last_sync']) < 7 * 86400) $hs += 25; // synced within 7 days
                            $hs_class = $hs >= 75 ? 'high' : ($hs >= 50 ? 'mid' : 'low');
                            ?>
                            <?php
                            $hs_donut_color = $hs >= 75 ? '#059669' : ($hs >= 50 ? '#d97706' : '#dc2626');
                            $hs_donut_bg    = $hs >= 75 ? '#ecfdf5' : ($hs >= 50 ? '#fffbeb' : '#fef2f2');
                            // SVG donut: circumference of r=16 circle = 100.53; dashoffset = 100.53 * (1 - score/100)
                            $hs_circ        = 100.53;
                            $hs_offset      = round($hs_circ * (1 - $hs / 100), 2);
                            $hs_factors = [
                                !empty($l['ebay_item_id']) ? __('eBay ID: yes (+25)', 'lafactory-lister-for-ebay') : __('eBay ID: missing', 'lafactory-lister-for-ebay'),
                                (!empty($l['ebay_price']) && (float)$l['ebay_price'] > 0) ? __('Price: set (+25)', 'lafactory-lister-for-ebay') : __('Price: not set', 'lafactory-lister-for-ebay'),
                                (!empty($l['ebay_quantity']) && (int)$l['ebay_quantity'] > 0) ? __('Stock: available (+25)', 'lafactory-lister-for-ebay') : __('Stock: zero', 'lafactory-lister-for-ebay'),
                                (!empty($l['last_sync']) && (time() - (int)$l['last_sync']) < 7 * 86400) ? __('Synced within 7 days (+25)', 'lafactory-lister-for-ebay') : __('No sync in 7 days', 'lafactory-lister-for-ebay'),
                            ];
                            /* translators: %d: health score out of 100 */
                            $hs_tooltip = sprintf(__('Health score: %d/100', 'lafactory-lister-for-ebay'), $hs) . "\n" . implode("\n", $hs_factors);
                            ?>
                            <div class="lflister-health-donut-wrap" style="display:inline-flex;align-items:center;justify-content:center;cursor:help;position:relative;" title="<?php echo esc_attr($hs_tooltip); ?>">
                                <svg width="36" height="36" viewBox="0 0 36 36" style="transform:rotate(-90deg);">
                                    <circle cx="18" cy="18" r="16" fill="none" stroke="<?php echo esc_attr($hs_donut_bg); ?>" stroke-width="4"></circle>
                                    <circle cx="18" cy="18" r="16" fill="none" stroke="<?php echo esc_attr($hs_donut_color); ?>" stroke-width="4"
                                            stroke-dasharray="<?php echo esc_attr($hs_circ); ?>"
                                            stroke-dashoffset="<?php echo esc_attr($hs_offset); ?>"
                                            stroke-linecap="round"
                                            style="transition:stroke-dashoffset .4s ease;"></circle>
                                </svg>
                                <span style="position:absolute;font-size:9px;font-weight:800;color:<?php echo esc_attr($hs_donut_color); ?>;transform:rotate(0deg);"><?php echo esc_html($hs); ?></span>
                            </div>
                        </td>
                        <td class="lflister-col-date">
                            <?php if ($l['last_sync']): ?>
                                <?php
                                $age_secs  = time() - (int)$l['last_sync'];
                                $age_days  = floor($age_secs / 86400);
                                // stale sync warning
                                $age_cls   = '';
                                $age_tip   = '';
                                if ($l['status'] === 'Active') {
                                    if ($age_secs > 30 * 86400) {
                                        $age_cls = 'lflister-age-critical';
                                        $age_tip = __('30+ days without sync, the listing may be stale', 'lafactory-lister-for-ebay');
                                    } elseif ($age_secs > 7 * 86400) {
                                        $age_cls = 'lflister-age-warn';
                                        $age_tip = __('7+ days without sync', 'lafactory-lister-for-ebay');
                                    }
                                }
                                ?>
                                <span title="<?php echo esc_attr(wp_date('Y-m-d H:i:s', (int) $l['last_sync']) . ($age_tip ? ' - ' . $age_tip : '')); ?>"
                                      class="<?php echo esc_attr($age_cls); ?>"
                                      style="display:inline-flex;align-items:center;gap:3px;">
                                    <?php if ($age_cls): ?>
                                        <span class="dashicons dashicons-warning" style="font-size:12px;width:12px;height:12px;margin:0;"></span>
                                    <?php endif; ?>
                                    <?php /* translators: %s: time since the last sync, such as "3 hours" */ echo esc_html(sprintf(__('%s ago', 'lafactory-lister-for-ebay'), human_time_diff((int)$l['last_sync'], time()))); ?>
                                </span>
                            <?php else: ?>
                                <span style="color:var(--lflister-text-light);">-</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:center;">
                            <label class="lflister-toggle" title="<?php echo ($l['locked'] ?? 0) ? esc_attr__('Locked - auto-sync disabled', 'lafactory-lister-for-ebay') : esc_attr__('Unlocked - auto-sync enabled', 'lafactory-lister-for-ebay'); ?>">
                                <input type="checkbox" class="lflister-lock-toggle"
                                       data-listing-id="<?php echo (int)$l['id']; ?>"
                                       aria-label="<?php /* translators: %s: product name */ echo esc_attr(sprintf(__('Toggle automatic synchronization lock for %s', 'lafactory-lister-for-ebay'), (string) ($l['product_name'] ?? $l['id']))); ?>"
                                       <?php checked(!empty($l['locked'])); ?>>
                                <span class="lflister-toggle-slider"></span>
                            </label>
                        </td>
                        <td class="lflister-col-actions">
                            <div style="display:flex;gap:4px;justify-content:flex-end;align-items:center;flex-wrap:wrap;">
                                <?php if ($l['status'] === 'Active'): ?>
                                    <button type="button"
                                            class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-view-on-ebay"
                                            data-url="<?php echo esc_attr($l['ebay_url'] ?? ''); ?>"
                                            title="<?php esc_attr_e('View on eBay', 'lafactory-lister-for-ebay'); ?>"
                                            aria-label="<?php /* translators: %s: product name */ echo esc_attr(sprintf(__('View %s on eBay', 'lafactory-lister-for-ebay'), (string) ($l['product_name'] ?? ''))); ?>"
                                            style="padding:5px 8px;">
                                        <span class="dashicons dashicons-external" style="font-size:13px;width:13px;height:13px;margin:0;" aria-hidden="true"></span>
                                    </button>
                                    <button type="button"
                                            class="lflister-btn lflister-btn-danger lflister-btn-sm lflister-end-listing"
                                            data-product-id="<?php echo (int)$l['product_id']; ?>"
                                            data-template-id="<?php echo (int)$l['template_id']; ?>"
                                            title="<?php esc_attr_e('End this listing on eBay', 'lafactory-lister-for-ebay'); ?>"
                                            aria-label="<?php /* translators: %s: product name */ echo esc_attr(sprintf(__('End listing: %s', 'lafactory-lister-for-ebay'), (string) ($l['product_name'] ?? ''))); ?>">
                                        <?php esc_html_e('End', 'lafactory-lister-for-ebay'); ?>
                                    </button>
                                <?php elseif ($l['status'] === 'Ended' && !empty($l['template_id'])): ?>
                                    <button type="button"
                                            class="lflister-btn lflister-btn-success lflister-btn-sm lflister-relist-single"
                                            data-product-id="<?php echo (int)$l['product_id']; ?>"
                                            data-template-id="<?php echo (int)$l['template_id']; ?>"
                                            title="<?php esc_attr_e('Relist this product on eBay', 'lafactory-lister-for-ebay'); ?>"
                                            aria-label="<?php /* translators: %s: product name */ echo esc_attr(sprintf(__('Relist: %s', 'lafactory-lister-for-ebay'), (string) ($l['product_name'] ?? ''))); ?>">
                                        <span class="dashicons dashicons-update-alt" style="font-size:12px;width:12px;height:12px;margin-top:1px;" aria-hidden="true"></span>
                                        <?php esc_html_e('Relist', 'lafactory-lister-for-ebay'); ?>
                                    </button>
                                <?php endif; ?>
                                <!-- Row context menu (More actions) -->
                                <div class="lflister-row-actions-wrap" style="position:relative;">
                                    <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-row-more-btn"
                                            title="<?php esc_attr_e('More actions', 'lafactory-lister-for-ebay'); ?>"
                                            aria-label="<?php /* translators: %s: product name */ echo esc_attr(sprintf(__('More actions for %s', 'lafactory-lister-for-ebay'), (string) ($l['product_name'] ?? ''))); ?>"
                                            aria-haspopup="true"
                                            aria-expanded="false"
                                            style="padding:5px 6px;">
                                        <span class="dashicons dashicons-ellipsis" style="font-size:13px;width:13px;height:13px;margin:0;" aria-hidden="true"></span>
                                    </button>
                                    <div class="lflister-row-actions-menu" style="display:none;position:absolute;right:0;top:100%;background:var(--lflister-bg);border:1px solid var(--lflister-border);border-radius:8px;box-shadow:var(--lflister-shadow-lg);z-index:1000;min-width:160px;padding:4px;margin-top:2px;">
                                        <?php if (($l['status'] ?? '') === 'Active'): ?>
                                        <button type="button" class="lflister-row-menu-item lflister-end-product-all"
                                                data-product-id="<?php echo (int)$l['product_id']; ?>"
                                                style="display:flex;align-items:center;gap:8px;width:100%;padding:6px 10px;background:none;border:none;cursor:pointer;border-radius:5px;font-size:12px;color:#dc2626;text-align:left;">
                                            <span class="dashicons dashicons-no-alt" style="font-size:13px;width:13px;height:13px;color:#dc2626;" aria-hidden="true"></span>
                                            <span class="lflister-end-all-label"><?php esc_html_e('End on all marketplaces', 'lafactory-lister-for-ebay'); ?></span>
                                        </button>
                                        <?php endif; ?>
                                        <?php if (!empty($l['ebay_item_id'])): ?>
                                        <button type="button" class="lflister-row-menu-item"
                                                data-copy="<?php echo esc_attr($l['ebay_item_id']); ?>"
                                                style="display:flex;align-items:center;gap:8px;width:100%;padding:6px 10px;background:none;border:none;cursor:pointer;border-radius:5px;font-size:12px;color:var(--lflister-text);text-align:left;">
                                            <span class="dashicons dashicons-clipboard" style="font-size:13px;width:13px;height:13px;color:var(--lflister-text-muted);"></span>
                                            <?php esc_html_e('Copy eBay ID', 'lafactory-lister-for-ebay'); ?>
                                        </button>
                                        <?php endif; ?>
                                        <a href="<?php echo esc_url((string) get_edit_post_link((int)$l['product_id'])); ?>"
                                           style="display:flex;align-items:center;gap:8px;width:100%;padding:6px 10px;text-decoration:none;color:var(--lflister-text);border-radius:5px;font-size:12px;">
                                            <span class="dashicons dashicons-edit" style="font-size:13px;width:13px;height:13px;color:var(--lflister-text-muted);"></span>
                                            <?php esc_html_e('Edit WC Product', 'lafactory-lister-for-ebay'); ?>
                                        </a>
                                        <?php if (!empty($l['template_id'])): ?>
                                        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates&action=edit&id=' . (int)$l['template_id'])); ?>"
                                           style="display:flex;align-items:center;gap:8px;width:100%;padding:6px 10px;text-decoration:none;color:var(--lflister-text);border-radius:5px;font-size:12px;">
                                            <span class="dashicons dashicons-layout" style="font-size:13px;width:13px;height:13px;color:var(--lflister-text-muted);"></span>
                                            <?php esc_html_e('Edit Template', 'lafactory-lister-for-ebay'); ?>
                                        </a>
                                        <button type="button" class="lflister-row-menu-item lflister-verify-listing"
                                                data-product-id="<?php echo (int)$l['product_id']; ?>"
                                                data-template-id="<?php echo (int)$l['template_id']; ?>"
                                                title="<?php esc_attr_e('Run VerifyAddItem dry-run on eBay (no charge, no publish)', 'lafactory-lister-for-ebay'); ?>"
                                                style="display:flex;align-items:center;gap:8px;width:100%;padding:6px 10px;background:none;border:none;cursor:pointer;border-radius:5px;font-size:12px;color:var(--lflister-text);text-align:left;">
                                            <span class="dashicons dashicons-shield-alt" style="font-size:13px;width:13px;height:13px;color:var(--lflister-text-muted);"></span>
                                            <?php esc_html_e('Verify on eBay', 'lafactory-lister-for-ebay'); ?>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>

    <!-- Bulk Edit Button in toolbar -->
    <!-- Single id and single display declaration, so the "0 selected" bar stays hidden until a row is ticked -->
    <?php if (!empty($listings)): ?>
    <div id="lflister-float-bar-selected" style="display:none;position:fixed;bottom:56px;left:50%;transform:translateX(-50%);z-index:9000;
        background:#0f172a;color:#fff;border-radius:40px;padding:10px 20px;
        align-items:center;gap:14px;font-size:13px;font-weight:600;
        box-shadow:0 8px 32px rgba(0,0,0,.25);transition:all var(--lflister-transition-slow);">
        <span id="lflister-sel-count" style="background:var(--lflister-primary);padding:2px 10px;border-radius:20px;font-size:11px;"></span>
        <button type="button" id="lflister-bulk-edit-open" style="background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.3);color:#fff;border-radius:6px;padding:5px 14px;font-size:12px;cursor:pointer;font-weight:600;">
            <?php esc_html_e('Bulk Price Edit', 'lafactory-lister-for-ebay'); ?>
        </button>
        <button type="button" id="lflister-bulk-deselect" style="background:none;border:none;color:rgba(255,255,255,.6);cursor:pointer;font-size:20px;line-height:1;padding:0;">&times;</button>
    </div>

    <!-- Bulk Operations Drawer with step progress and confirmation -->
    <div id="lflister-bulk-drawer" aria-hidden="true" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Bulk Operations', 'lafactory-lister-for-ebay'); ?>"
         style="position:fixed;top:0;right:-420px;width:400px;height:100vh;background:var(--lflister-bg);border-left:1px solid var(--lflister-border);z-index:10000;
                box-shadow:-8px 0 32px rgba(0,0,0,.18);transition:right .3s cubic-bezier(.4,0,.2,1);display:flex;flex-direction:column;overflow:hidden;">
        <!-- Header -->
        <div style="padding:16px 20px 12px;border-bottom:1px solid var(--lflister-border);display:flex;align-items:center;gap:12px;background:var(--lflister-primary);color:#fff;flex-shrink:0;">
            <div style="width:32px;height:32px;background:rgba(255,255,255,.15);border-radius:8px;display:flex;align-items:center;justify-content:center;">
                <span class="dashicons dashicons-admin-generic" style="font-size:16px;width:16px;height:16px;color:#fff;"></span>
            </div>
            <div style="flex:1;">
                <div style="font-size:15px;font-weight:700;"><?php esc_html_e('Bulk Operations', 'lafactory-lister-for-ebay'); ?></div>
                <div style="font-size:11px;opacity:.8;" id="lflister-drawer-subtitle"><?php esc_html_e('Select listings to get started', 'lafactory-lister-for-ebay'); ?></div>
            </div>
            <button type="button" id="lflister-bulk-drawer-close" aria-label="<?php esc_attr_e('Close drawer', 'lafactory-lister-for-ebay'); ?>"
                    style="background:rgba(255,255,255,.15);border:none;border-radius:6px;width:28px;height:28px;color:#fff;cursor:pointer;font-size:16px;line-height:1;display:flex;align-items:center;justify-content:center;">&times;</button>
        </div>
        <!-- Step progress indicator -->
        <div class="lflister-drawer-step-indicator">
            <div class="lflister-drawer-step">
                <div class="lflister-drawer-step-num active" id="lflister-step-num-1">1</div>
                <span class="lflister-drawer-step-label active" id="lflister-step-lbl-1"><?php esc_html_e('Select', 'lafactory-lister-for-ebay'); ?></span>
            </div>
            <div class="lflister-drawer-step-connector"></div>
            <div class="lflister-drawer-step">
                <div class="lflister-drawer-step-num" id="lflister-step-num-2">2</div>
                <span class="lflister-drawer-step-label" id="lflister-step-lbl-2"><?php esc_html_e('Configure', 'lafactory-lister-for-ebay'); ?></span>
            </div>
            <div class="lflister-drawer-step-connector"></div>
            <div class="lflister-drawer-step">
                <div class="lflister-drawer-step-num" id="lflister-step-num-3">3</div>
                <span class="lflister-drawer-step-label" id="lflister-step-lbl-3"><?php esc_html_e('Execute', 'lafactory-lister-for-ebay'); ?></span>
            </div>
        </div>
        <!-- Selection count -->
        <div style="padding:10px 20px;border-bottom:1px solid var(--lflister-border);background:var(--lflister-primary-bg);flex-shrink:0;">
            <div style="display:flex;align-items:center;gap:8px;">
                <span class="dashicons dashicons-yes-alt" style="color:var(--lflister-primary);font-size:16px;width:16px;height:16px;"></span>
                <span id="lflister-drawer-count" style="font-weight:700;color:var(--lflister-primary);font-size:13px;"></span>
                <button type="button" id="lflister-drawer-select-all" class="lflister-btn lflister-btn-ghost lflister-btn-xs" style="margin-left:auto;"><?php esc_html_e('Select All', 'lafactory-lister-for-ebay'); ?></button>
            </div>
        </div>
        <!-- Scrollable content area -->
        <div style="flex:1;overflow-y:auto;display:flex;flex-direction:column;">
            <!-- Panel 1: operation list -->
            <div id="lflister-drawer-ops-panel" style="padding:16px 20px;">
                <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:var(--lflister-text-muted);margin-bottom:10px;"><?php esc_html_e('Actions', 'lafactory-lister-for-ebay'); ?></div>
                <div style="display:flex;flex-direction:column;gap:8px;">
                    <?php
                    $drawer_ops = [
                        ['op'=>'relist',     'icon'=>'dashicons-update',    'bg'=>'#dcfce7','ic'=>'#16a34a','label'=>__('Relist Ended','lafactory-lister-for-ebay'),    'desc'=>__('Republish ended items to eBay','lafactory-lister-for-ebay'),  'warn'=>false],
                        ['op'=>'end',        'icon'=>'dashicons-no-alt',     'bg'=>'#fee2e2','ic'=>'#dc2626','label'=>__('End Listings','lafactory-lister-for-ebay'),    'desc'=>__('Remove selected from eBay','lafactory-lister-for-ebay'),      'warn'=>true],
                        ['op'=>'price-edit', 'icon'=>'dashicons-tag',        'bg'=>'#ede9fe','ic'=>'#7c3aed','label'=>__('Bulk Price Edit','lafactory-lister-for-ebay'), 'desc'=>__('Adjust prices for selected','lafactory-lister-for-ebay'),     'warn'=>false],
                        ['op'=>'sync',       'icon'=>'dashicons-update-alt', 'bg'=>'#dbeafe','ic'=>'#2563eb','label'=>__('Force Resync','lafactory-lister-for-ebay'),    'desc'=>__('Push WC data to eBay','lafactory-lister-for-ebay'),           'warn'=>false],
                    ];
                    foreach ($drawer_ops as $dop): ?>
                    <button type="button" class="lflister-drawer-op-btn" data-op="<?php echo esc_attr($dop['op']); ?>"
                            data-label="<?php echo esc_attr($dop['label']); ?>" data-warn="<?php echo $dop['warn'] ? '1' : '0'; ?>"
                            style="display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:8px;border:1px solid var(--lflister-border);background:var(--lflister-bg);color:var(--lflister-text);cursor:pointer;text-align:left;transition:all .15s;width:100%;">
                        <div style="width:34px;height:34px;border-radius:8px;background:<?php echo esc_attr($dop['bg']); ?>;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                            <span class="dashicons <?php echo esc_attr($dop['icon']); ?>" style="color:<?php echo esc_attr($dop['ic']); ?>;font-size:16px;width:16px;height:16px;"></span>
                        </div>
                        <div>
                            <div style="font-weight:600;font-size:13px;"><?php echo esc_html($dop['label']); ?></div>
                            <div style="font-size:11px;color:var(--lflister-text-muted);"><?php echo esc_html($dop['desc']); ?></div>
                        </div>
                        <span class="dashicons dashicons-arrow-right-alt2" style="margin-left:auto;color:var(--lflister-text-muted);font-size:14px;width:14px;height:14px;flex-shrink:0;"></span>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
            <!-- Panel 2: confirmation + progress -->
            <div id="lflister-drawer-confirm-panel" style="display:none;padding:16px 20px;flex-direction:column;gap:12px;">
                <button type="button" id="lflister-drawer-back-btn" style="background:none;border:none;color:var(--lflister-primary);font-size:12px;font-weight:600;cursor:pointer;padding:0;display:flex;align-items:center;gap:4px;">
                    <span class="dashicons dashicons-arrow-left-alt2" style="font-size:13px;width:13px;height:13px;"></span>
                    <?php esc_html_e('Back', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div id="lflister-drawer-confirm-box" class="lflister-bulk-confirm-box" style="background:var(--lflister-primary-bg);border:1px solid var(--lflister-primary);">
                    <div style="font-size:13px;font-weight:700;margin-bottom:4px;" id="lflister-drawer-confirm-title"></div>
                    <div style="font-size:12px;line-height:1.5;" id="lflister-drawer-confirm-msg"></div>
                </div>
                <!-- Progress -->
                <div id="lflister-drawer-progress" style="display:none;">
                    <div style="background:var(--lflister-bg-dark);border-radius:8px;height:8px;overflow:hidden;margin-bottom:8px;">
                        <div id="lflister-drawer-progress-bar" style="height:100%;background:linear-gradient(90deg,var(--lflister-primary),#6366f1);border-radius:8px;width:0%;transition:width .5s ease;"></div>
                    </div>
                    <div id="lflister-drawer-progress-text" style="font-size:12px;color:var(--lflister-text-muted);margin-bottom:6px;"></div>
                    <div id="lflister-drawer-log" style="background:var(--lflister-bg-dark);border-radius:6px;padding:10px;max-height:120px;overflow-y:auto;font-size:11px;font-family:monospace;color:var(--lflister-text-muted);line-height:1.6;"></div>
                </div>
                <button type="button" id="lflister-drawer-execute-btn" class="lflister-btn lflister-btn-primary" style="width:100%;justify-content:center;">
                    <span class="dashicons dashicons-controls-play" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                    <span id="lflister-execute-label"><?php esc_html_e('Execute', 'lafactory-lister-for-ebay'); ?></span>
                </button>
            </div>
            <!-- Panel 3: success state -->
            <div id="lflister-drawer-success-panel" class="lflister-bulk-success-state">
                <div class="lflister-bulk-success-checkmark">
                    <span class="dashicons dashicons-yes-alt" style="font-size:28px;width:28px;height:28px;color:#16a34a;"></span>
                </div>
                <div style="font-size:16px;font-weight:700;color:var(--lflister-text);margin-bottom:6px;" id="lflister-success-title"><?php esc_html_e('Done!', 'lafactory-lister-for-ebay'); ?></div>
                <div style="font-size:13px;color:var(--lflister-text-muted);" id="lflister-success-count"></div>
                <button type="button" id="lflister-drawer-success-back" class="lflister-btn lflister-btn-ghost lflister-btn-sm" style="margin-top:16px;">
                    <?php esc_html_e('Run another operation', 'lafactory-lister-for-ebay'); ?>
                </button>
            </div>
        </div>
        <!-- Footer: keyboard hint -->
        <div style="flex-shrink:0;">
            <div style="padding:10px 20px;border-top:1px solid var(--lflister-border);background:var(--lflister-bg-dark);">
                <div style="font-size:11px;color:var(--lflister-text-muted);text-align:center;"><?php esc_html_e('Alt+B to open - Esc to close', 'lafactory-lister-for-ebay'); ?></div>
            </div>
        </div>
    </div>
    <div id="lflister-bulk-drawer-backdrop" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:9999;" aria-hidden="true"></div>
    <?php lflister_view_script('listings-4', [
    'done'          => __('Done!', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of listings */
    'selectedOne'   => __('%d listing selected', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of listings */
    'selectedMany'  => __('%d listings selected', 'lafactory-lister-for-ebay'),
    'selectNone'    => __('Select listings to get started', 'lafactory-lister-for-ebay'),
    /* translators: 1: operation name, 2: number of listings */
    'about'         => __('You are about to run "%1$s" on %2$d listing(s).', 'lafactory-lister-for-ebay'),
    'noUndo'        => __('This cannot be undone.', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of listings */
    'processed'     => __('Processed %d listing(s).', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of listings */
    'processing'    => __('Processing %d listing(s)...', 'lafactory-lister-for-ebay'),
    'completed'     => __('Completed', 'lafactory-lister-for-ebay'),
    'withErrors'    => __('Completed with errors', 'lafactory-lister-for-ebay'),
    'retry'         => __('Error, please retry', 'lafactory-lister-for-ebay'),
    'requestFailed' => __('The request failed. Reload the page and try again.', 'lafactory-lister-for-ebay'),
    /* translators: 1: listings confirmed by eBay, 2: listings selected */
    'confirmedOf'   => __('%1$d of %2$d selected listings confirmed by eBay.', 'lafactory-lister-for-ebay'),
    'notSent'       => __('Action not sent', 'lafactory-lister-for-ebay'),
    'syncMissing'   => __('The manual sync dialog is unavailable, so nothing was sent to eBay.', 'lafactory-lister-for-ebay'),
    'noneTicked'    => __('No listing is ticked. Tick at least one listing before running a bulk operation.', 'lafactory-lister-for-ebay'),
    'noOp'          => __('No bulk operation is selected, so nothing was sent to eBay.', 'lafactory-lister-for-ebay'),
    'noHandler'     => __('This bulk operation has no handler, so nothing was sent to eBay.', 'lafactory-lister-for-ebay'),
    'zeroStock'     => __('At least one selected product has zero stock. Confirm before relisting it on eBay.', 'lafactory-lister-for-ebay'),
    'zeroTitle'     => __('Confirm zero-stock relist', 'lafactory-lister-for-ebay'),
    'confirmTitle'  => __('Relist these listings anyway?', 'lafactory-lister-for-ebay'),
    'zeroConfirm'   => __('Relist selected', 'lafactory-lister-for-ebay'),
]); ?>

    <!-- Bulk Edit Modal (multi-field) -->
    <div id="lflister-bulk-edit-modal" class="lflister-bulk-edit-modal" role="dialog" aria-modal="true" aria-labelledby="lflister-bulk-modal-title" aria-hidden="true" inert>
        <div class="lflister-bulk-edit-inner" style="max-width:520px;">
            <div class="lflister-bulk-edit-header">
                <div>
                    <h3 id="lflister-bulk-modal-title" style="margin:0;font-size:18px;font-weight:700;">
                        <?php esc_html_e('Bulk Edit Listings', 'lafactory-lister-for-ebay'); ?>
                    </h3>
                    <p style="margin:4px 0 0;font-size:12px;color:var(--lflister-text-muted);">
                        <span class="lflister-bulk-edit-count"></span>
                    </p>
                </div>
                <button type="button" class="lflister-bulk-edit-close" aria-label="<?php esc_attr_e('Close', 'lafactory-lister-for-ebay'); ?>">
                    <span class="dashicons dashicons-no-alt" style="font-size:18px;width:18px;height:18px;"></span>
                </button>
            </div>
            <div class="lflister-bulk-edit-body">
                <?php
                $bulk_fields = [
                    ['id' => 'lflister-bulk-price',     'label' => __('Set Exact Price', 'lafactory-lister-for-ebay'),     'type' => 'number', 'step' => '0.01', 'placeholder' => '0.00',   'hint' => __('Leave blank to skip', 'lafactory-lister-for-ebay')],
                    ['id' => 'lflister-bulk-price-type', 'label' => __('Price Adjustment', 'lafactory-lister-for-ebay'),        'type' => 'select', 'options' => ['' => __('No adjustment', 'lafactory-lister-for-ebay'), 'percent_increase' => __('Increase by %', 'lafactory-lister-for-ebay'), 'percent_decrease' => __('Decrease by %', 'lafactory-lister-for-ebay'), 'fixed_increase' => __('Add a fixed amount', 'lafactory-lister-for-ebay'), 'fixed_decrease' => __('Subtract a fixed amount', 'lafactory-lister-for-ebay')], 'hint' => __('Applies relative to current price', 'lafactory-lister-for-ebay')],
                    ['id' => 'lflister-bulk-price-adj',  'label' => __('Adjustment Value', 'lafactory-lister-for-ebay'),        'type' => 'number', 'step' => '0.01', 'placeholder' => '10',    'hint' => __('Percentage or amount, depending on the adjustment above', 'lafactory-lister-for-ebay')],
                    ['id' => 'lflister-bulk-qty',        'label' => __('Quantity', 'lafactory-lister-for-ebay'),                'type' => 'number', 'step' => '1',    'placeholder' => '',       'hint' => __('Leave blank to skip', 'lafactory-lister-for-ebay')],
                ];
                foreach ($bulk_fields as $bf): ?>
                <div style="margin-bottom:14px;">
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
                        <input type="checkbox" id="<?php echo esc_attr($bf['id']); ?>-chk" class="lflister-bulk-field-chk" data-target="<?php echo esc_attr($bf['id']); ?>" style="accent-color:var(--lflister-primary);width:15px;height:15px;cursor:pointer;">
                        <label id="<?php echo esc_attr($bf['id']); ?>-label" for="<?php echo esc_attr($bf['id']); ?>-chk" style="font-size:13px;font-weight:600;color:var(--lflister-text);cursor:pointer;"><?php echo esc_html($bf['label']); ?></label>
                    </div>
                    <?php if ($bf['type'] === 'select'): ?>
                        <select id="<?php echo esc_attr($bf['id']); ?>" class="lflister-form-control lflister-bulk-field" aria-labelledby="<?php echo esc_attr($bf['id']); ?>-label" disabled style="opacity:.5;transition:opacity .2s;">
                            <?php foreach ($bf['options'] as $v => $l): ?>
                                <option value="<?php echo esc_attr($v); ?>"><?php echo esc_html($l); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="<?php echo esc_attr($bf['type']); ?>" id="<?php echo esc_attr($bf['id']); ?>" class="lflister-form-control lflister-bulk-field" aria-labelledby="<?php echo esc_attr($bf['id']); ?>-label" disabled
                               step="<?php echo esc_attr($bf['step']); ?>" placeholder="<?php echo esc_attr($bf['placeholder']); ?>"
                               style="opacity:.5;transition:opacity .2s;">
                    <?php endif; ?>
                    <div style="font-size:11px;color:var(--lflister-text-muted);margin-top:3px;"><?php echo esc_html($bf['hint']); ?></div>
                </div>
                <?php endforeach; ?>
                <div style="background:var(--lflister-warning-bg);border:1px solid #fcd34d;border-radius:8px;padding:10px 14px;font-size:12px;color:#78350f;margin-top:4px;">
                    <span class="dashicons dashicons-info" style="font-size:14px;width:14px;height:14px;vertical-align:middle;margin-right:4px;"></span>
                    <?php esc_html_e('The changes are sent to eBay right away: only what eBay confirms is saved.', 'lafactory-lister-for-ebay'); ?>
                </div>
            </div>
            <div class="lflister-bulk-edit-footer" style="justify-content:space-between;">
                <span style="font-size:12px;color:var(--lflister-text-muted);" id="lflister-bulk-edit-footer-count"></span>
                <div style="display:flex;gap:8px;">
                    <button type="button" class="lflister-btn lflister-btn-ghost lflister-bulk-edit-cancel"><?php esc_html_e('Cancel', 'lafactory-lister-for-ebay'); ?></button>
                    <button type="button" id="lflister-bulk-edit-apply" class="lflister-btn lflister-btn-primary">
                        <span class="dashicons dashicons-yes-alt" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                        <?php esc_html_e('Apply Changes', 'lafactory-lister-for-ebay'); ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php lflister_view_script('listings-5', [
    'v0' => lflister_js_text(__('Enable at least one field to update', 'lafactory-lister-for-ebay')),
    'v1' => lflister_js_text(__('Set the stock to zero for the selected listings? This will end their availability on eBay.', 'lafactory-lister-for-ebay')),
    'v2' => lflister_js_text(__('Confirm zero stock', 'lafactory-lister-for-ebay')),
    'v3' => lflister_js_text(__('Set stock to zero', 'lafactory-lister-for-ebay')),
    'v4' => lflister_js_text(__('Applying...', 'lafactory-lister-for-ebay')),
    'v5' => lflister_js_text(__('Error', 'lafactory-lister-for-ebay')),
    'v6' => lflister_js_text(__('Listings updated', 'lafactory-lister-for-ebay')),
    'v7' => lflister_js_text(__('The selected listings were not updated.', 'lafactory-lister-for-ebay')),
    'v8' => lflister_js_text(__('Choose either an exact price or a price adjustment, not both.', 'lafactory-lister-for-ebay')),
    /* translators: %d: number of listings */
    'selected'   => __('%d selected', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of listings */
    'willUpdate' => __('%d listing(s) will be updated', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of listings */
    'modalCount' => __('%d listing(s) selected, choose the fields to update', 'lafactory-lister-for-ebay'),
]); ?>
    <?php endif; ?>

    <?php if ($pages > 1): ?>
        <div class="lflister-pagination">
            <?php if ($page > 1): ?>
                <a href="<?php echo esc_url(LFLISTER_View_Args::sign(add_query_arg(['paged' => $page - 1, 'status' => $status]))); ?>">&laquo;</a>
            <?php endif; ?>
            <?php for ($i = 1; $i <= $pages; $i++):
                if ($i === 1 || $i === $pages || ($i >= $page - 2 && $i <= $page + 2)):
            ?>
                    <?php if ($i === $page): ?>
                        <span class="current"><?php echo esc_html($i); ?></span>
                    <?php else: ?>
                        <a href="<?php echo esc_url(LFLISTER_View_Args::sign(add_query_arg(['paged' => $i, 'status' => $status]))); ?>"><?php echo esc_html($i); ?></a>
                    <?php endif; ?>
                <?php elseif ($i === $page - 3 || $i === $page + 3): ?>
                    <span class="dots">&hellip;</span>
                <?php endif; ?>
            <?php endfor; ?>
            <?php if ($page < $pages): ?>
                <a href="<?php echo esc_url(LFLISTER_View_Args::sign(add_query_arg(['paged' => $page + 1, 'status' => $status]))); ?>">&raquo;</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>


</div>
<?php lflister_view_script('listings-6', [
    'v0' => lflister_js_text(__('Verifying...', 'lafactory-lister-for-ebay')),
    'v1' => lflister_js_text(__('Verify failed', 'lafactory-lister-for-ebay')),
    'v2' => lflister_js_text(__('Listing is valid', 'lafactory-lister-for-ebay')),
    'v3' => lflister_js_text(__('Listing has errors', 'lafactory-lister-for-ebay')),
    'v4' => lflister_js_text(__('Request failed', 'lafactory-lister-for-ebay')),
    'v5' => lflister_js_text(__('Relisting...', 'lafactory-lister-for-ebay')),
    'v6' => lflister_js_text(__('Relist', 'lafactory-lister-for-ebay')),
    'v7' => lflister_js_text(__('Product relisted on eBay', 'lafactory-lister-for-ebay')),
    'v8' => lflister_js_text(__('Relist', 'lafactory-lister-for-ebay')),
    'relistFailed' => __('The relist failed.', 'lafactory-lister-for-ebay'),
    /* translators: %s: estimated eBay fees */
    'fees'         => __('(about %s in fees)', 'lafactory-lister-for-ebay'),
    'confirmTitle' => __('Relist this listing anyway?', 'lafactory-lister-for-ebay'),
    'confirmOk'    => __('Relist anyway', 'lafactory-lister-for-ebay'),
]); ?>

<?php lflister_view_script('listings-7', [
    'exporting'    => __('Exporting...', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of listings exported */
    'exportedOne'  => __('%d listing exported.', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of listings exported */
    'exportedMany' => __('%d listings exported.', 'lafactory-lister-for-ebay'),
    'nothing'      => __('No listings to export.', 'lafactory-lister-for-ebay'),
    'failed'       => __('The export failed. Reload the page and try again.', 'lafactory-lister-for-ebay'),
]); ?>



<!-- Inline listing title editor -->
<?php lflister_view_script('listings-10', [
    /* translators: %d: characters left in the eBay title */
    'left'      => __('%d characters left', 'lafactory-lister-for-ebay'),
    'confirmed' => __('Title confirmed by eBay', 'lafactory-lister-for-ebay'),
    'partial'   => __('eBay accepted the title, but the local copy needs reconciliation.', 'lafactory-lister-for-ebay'),
    /* translators: %s: error message */
    'failed'    => __('Could not update the title: %s', 'lafactory-lister-for-ebay'),
    'netFailed' => __('The title update failed. Reload the page and try again.', 'lafactory-lister-for-ebay'),
]); ?>

<!-- Row context menu JS -->
<?php lflister_view_script('listings-12', [
    'endAllTitle'  => __('End on all marketplaces', 'lafactory-lister-for-ebay'),
    'endAllBody'   => __('End every active eBay listing of this product, on every marketplace? Buyers can no longer purchase it. You can publish it again later.', 'lafactory-lister-for-ebay'),
    'endAllButton' => __('End listings', 'lafactory-lister-for-ebay'),
    'endAllFailed' => __('eBay did not confirm the end of these listings.', 'lafactory-lister-for-ebay'),
    'notSent'      => __('The confirmation box could not open on this page, so nothing was sent to eBay. Reload the page and try again.', 'lafactory-lister-for-ebay'),
]); ?>




<?php lflister_view_script('listings-14'); ?>

<!-- Listing Preview Modal -->
<div id="lflister-listing-preview-modal" class="lflister-modal" style="display:none;position:fixed;inset:0;z-index:99999;align-items:center;justify-content:center;">
  <div class="lflister-modal-overlay" style="position:absolute;inset:0;background:rgba(0,0,0,.45);backdrop-filter:blur(2px);"></div>
  <div class="lflister-modal-dialog" style="position:relative;max-width:600px;width:calc(100% - 32px);background:var(--lflister-white);border-radius:var(--lflister-radius-lg);box-shadow:var(--lflister-shadow-xl);overflow:hidden;z-index:1;">
    <div class="lflister-modal-header" style="display:flex;align-items:center;justify-content:space-between;padding:16px 20px;border-bottom:1px solid var(--lflister-border);background:var(--lflister-gradient);color:#fff;">
      <h3 id="lflister-preview-title" style="margin:0;font-size:15px;font-weight:700;color:#fff;"><?php esc_html_e('Listing Preview', 'lafactory-lister-for-ebay'); ?></h3>
      <button type="button" class="lflister-modal-close" aria-label="<?php esc_attr_e('Close', 'lafactory-lister-for-ebay'); ?>" style="background:rgba(255,255,255,.2);border:none;color:#fff;border-radius:50%;width:28px;height:28px;cursor:pointer;font-size:18px;line-height:1;display:flex;align-items:center;justify-content:center;">&times;</button>
    </div>
    <div class="lflister-modal-body" style="padding:20px;">
      <div class="lflister-listing-preview" id="lflister-preview-content">
        <!-- Populated by JS -->
      </div>
    </div>
  </div>
</div>

<?php lflister_view_script('listings-15', [
    'labels'     => $status_labels,
    'noPrice'    => __('No price set', 'lafactory-lister-for-ebay'),
    'notListed'  => __('Not listed yet', 'lafactory-lister-for-ebay'),
    'itemId'     => __('eBay Item ID', 'lafactory-lister-for-ebay'),
    'template'   => __('Template', 'lafactory-lister-for-ebay'),
    'none'       => __('None', 'lafactory-lister-for-ebay'),
    'viewOnEbay' => __('View on eBay', 'lafactory-lister-for-ebay'),
    'preview'    => __('Preview', 'lafactory-lister-for-ebay'),
    'end'        => __('End listing', 'lafactory-lister-for-ebay'),
    'relist'     => __('Relist', 'lafactory-lister-for-ebay'),
    'lock'       => __('Lock', 'lafactory-lister-for-ebay'),
    'unlock'     => __('Unlock', 'lafactory-lister-for-ebay'),
]); ?>
