<?php defined('ABSPATH') || exit; ?>
<div class="wrap lflister-wrap">

    <!-- Page Header -->
    <div class="lflister-page-header">
        <div class="lflister-page-header-left">
            <div class="lflister-page-icon" style="background:linear-gradient(135deg,var(--lflister-primary),var(--lflister-accent));">
                <span class="dashicons dashicons-products"></span>
            </div>
            <div>
                <h1 class="lflister-page-title"><?php esc_html_e('Product Assignment', 'lafactory-lister-for-ebay'); ?></h1>
                <p class="lflister-page-subtitle"><?php esc_html_e('Select a template to manage its assigned products', 'lafactory-lister-for-ebay'); ?></p>
            </div>
        </div>
        <div class="lflister-page-header-right">
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates&action=new')); ?>" class="lflister-btn lflister-btn-primary lflister-btn-sm">
                <span class="dashicons dashicons-plus-alt" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('New Template', 'lafactory-lister-for-ebay'); ?>
            </a>
        </div>
    </div>

    <?php $templates = $all_templates['items'] ?? []; ?>

    <?php if (empty($templates)): ?>
        <div class="lflister-card" style="margin-top:20px;">
            <div class="lflister-empty">
                <div class="lflister-empty-icon">
                    <span class="dashicons dashicons-layout" style="margin:0;color:#94a3b8;font-size:32px;width:32px;height:32px;"></span>
                </div>
                <h3><?php esc_html_e('No templates yet', 'lafactory-lister-for-ebay'); ?></h3>
                <p><?php esc_html_e('Create a template first, then assign products to it for export to eBay.', 'lafactory-lister-for-ebay'); ?></p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates&action=new')); ?>" class="lflister-btn lflister-btn-primary">
                    <span class="dashicons dashicons-plus-alt" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                    <?php esc_html_e('Create First Template', 'lafactory-lister-for-ebay'); ?>
                </a>
            </div>
        </div>
    <?php else: ?>

        <div class="lflister-card" style="margin-top:20px;margin-bottom:24px;">
            <h2><span class="dashicons dashicons-layout"></span> <?php esc_html_e('Choose a Template', 'lafactory-lister-for-ebay'); ?></h2>
            <p><?php esc_html_e('Click on a template below to manage the products assigned to it.', 'lafactory-lister-for-ebay'); ?></p>

            <!-- Quick search. v1.20.8 a11y: label + aria-label on the filter. -->
            <div style="margin-bottom:16px;">
                <div style="position:relative;max-width:380px;">
                    <label for="lflister-tpl-picker-search" class="screen-reader-text"><?php esc_html_e('Filter templates', 'lafactory-lister-for-ebay'); ?></label>
                    <input type="text" id="lflister-tpl-picker-search"
                           aria-label="<?php esc_attr_e('Filter templates by name', 'lafactory-lister-for-ebay'); ?>"
                           placeholder="<?php esc_attr_e('Filter templates...', 'lafactory-lister-for-ebay'); ?>"
                           class="lflister-form-control" style="padding-left:34px;">
                    <span class="dashicons dashicons-search"
                          style="position:absolute;left:10px;top:50%;transform:translateY(-50%);color:#475569;font-size:15px;width:15px;height:15px;" aria-hidden="true"></span>
                </div>
            </div>
        </div>

        <div class="lflister-grid-3" id="lflister-tpl-picker-grid" style="margin-top:0;">
            <?php foreach ($templates as $tpl): ?>
            <?php
            // The one table of eBay sites: ten names here left Belgium, the
            // Netherlands or Ireland as "Site 23".
            $site_label = LFLISTER_Categories::get_site_name((int)$tpl['site_id'])
                /* translators: %d: eBay site ID */
                ?: sprintf(__('Site %d', 'lafactory-lister-for-ebay'), (int)$tpl['site_id']);
            $is_active = ($tpl['status'] ?? 'A') === 'A';
            $product_count = $tpl['product_count'] ?? 0;
            ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-products&template_id=' . (int)$tpl['template_id'])); ?>"
               class="lflister-tpl-picker-card"
               data-name="<?php echo esc_attr(strtolower($tpl['name'])); ?>">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                    <div style="width:38px;height:38px;background:var(--lflister-primary-bg);border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                        <span class="dashicons dashicons-layout" style="color:var(--lflister-primary);font-size:18px;width:18px;height:18px;"></span>
                    </div>
                    <span class="lflister-badge <?php echo $is_active ? 'lflister-badge-active' : 'lflister-badge-ended'; ?>">
                        <?php echo $is_active ? esc_html__('Active', 'lafactory-lister-for-ebay') : esc_html__('Inactive', 'lafactory-lister-for-ebay'); ?>
                    </span>
                </div>
                <div>
                    <div style="font-weight:700;font-size:14px;color:var(--lflister-text);margin-bottom:3px;line-height:1.3;">
                        <?php echo esc_html($tpl['name']); ?>
                    </div>
                    <div style="font-size:12px;color:var(--lflister-text-muted);">
                        <?php echo esc_html($site_label); ?>
                        <?php if ($tpl['category'] ?? 0): ?> &bull; <?php esc_html_e('Category set', 'lafactory-lister-for-ebay'); ?><?php endif; ?>
                    </div>
                </div>
                <div style="display:flex;align-items:center;justify-content:space-between;padding-top:8px;border-top:1px solid var(--lflister-border-light);">
                    <div style="font-size:13px;color:var(--lflister-text-muted);">
                        <?php
                        /* translators: %s: number of products, wrapped in a bold span */
                        $lflister_assigned = _n('%s product assigned', '%s products assigned', (int)$product_count, 'lafactory-lister-for-ebay');
                        echo wp_kses(
                            sprintf(esc_html($lflister_assigned), '<span style="font-weight:700;color:var(--lflister-text);">' . (int)$product_count . '</span>'),
                            ['span' => ['style' => []]]
                        );
                        ?>
                    </div>
                    <span style="color:var(--lflister-primary);font-size:12px;font-weight:600;">
                        <?php esc_html_e('Manage', 'lafactory-lister-for-ebay'); ?> &rarr;
                    </span>
                </div>
            </a>
            <?php endforeach; ?>
        </div>

        <?php lflister_view_script('products-pick-template-1'); ?>

    <?php endif; ?>

</div>
