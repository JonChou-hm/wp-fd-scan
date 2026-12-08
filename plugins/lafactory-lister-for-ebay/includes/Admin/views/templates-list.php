<?php defined('ABSPATH') || exit; ?>
<div class="wrap lflister-wrap">

    <!-- Page Header -->
    <div class="lflister-page-header">
        <div class="lflister-page-header-left">
            <div class="lflister-page-icon" style="background:linear-gradient(135deg,var(--lflister-primary),var(--lflister-accent));">
                <span class="dashicons dashicons-layout"></span>
            </div>
            <div>
                <h1 class="lflister-page-title"><?php esc_html_e('eBay Templates', 'lafactory-lister-for-ebay'); ?></h1>
                <p class="lflister-page-subtitle"><?php /* translators: %d: number of templates */ printf(esc_html(_n('%d template: pricing, shipping and category rules', '%d templates: pricing, shipping and category rules', (int)$result['total'], 'lafactory-lister-for-ebay')), (int)$result['total']); ?></p>
            </div>
        </div>
        <div class="lflister-page-header-right">
            <div class="lflister-col-chooser" style="position:relative;">
                <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-col-chooser-btn">
                    <span class="dashicons dashicons-visibility" style="font-size:13px;width:13px;height:13px;"></span>
                    <?php esc_html_e('Columns', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div class="lflister-col-chooser-panel">
                    <label class="lflister-col-chooser-item"><input type="checkbox" value="site" checked> <?php esc_html_e('Site', 'lafactory-lister-for-ebay'); ?></label>
                    <label class="lflister-col-chooser-item"><input type="checkbox" value="category" checked> <?php esc_html_e('Category', 'lafactory-lister-for-ebay'); ?></label>
                    <label class="lflister-col-chooser-item"><input type="checkbox" value="type" checked> <?php esc_html_e('Type', 'lafactory-lister-for-ebay'); ?></label>
                    <label class="lflister-col-chooser-item"><input type="checkbox" value="products" checked> <?php esc_html_e('Products', 'lafactory-lister-for-ebay'); ?></label>
                </div>
            </div>
            <div class="lflister-search-box">
                <form method="get" style="display:contents;" role="search"><?php LFLISTER_View_Args::field(); ?>
                    <input type="hidden" name="page" value="lflister-templates">
                    <label for="lflister-tpl-search-form" class="screen-reader-text"><?php esc_html_e('Search templates', 'lafactory-lister-for-ebay'); ?></label>
                    <input type="search" id="lflister-tpl-search-form" name="s" value="<?php echo esc_attr($params['search'] ?? ''); ?>"
                           aria-label="<?php esc_attr_e('Search templates', 'lafactory-lister-for-ebay'); ?>"
                           placeholder="<?php esc_attr_e('Search templates...', 'lafactory-lister-for-ebay'); ?>">
                    <button type="submit" aria-label="<?php esc_attr_e('Submit template search', 'lafactory-lister-for-ebay'); ?>">
                        <span class="dashicons dashicons-search" style="font-size:16px;width:16px;height:16px;" aria-hidden="true"></span>
                    </button>
                </form>
            </div>
            <button type="button" id="lflister-new-tpl-btn" class="lflister-btn lflister-btn-primary lflister-btn-sm">
                <span class="dashicons dashicons-plus-alt" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('New Template', 'lafactory-lister-for-ebay'); ?>
            </button>
            <!-- Template import. -->
            <button type="button" id="lflister-import-template-btn" class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                <span class="dashicons dashicons-upload" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Import template', 'lafactory-lister-for-ebay'); ?>
            </button>
            <input type="file" id="lflister-import-template-input" accept=".json" style="display:none;" />
        </div>
    </div>

    <?php LFLISTER_Admin::show_notice(); ?>

    <?php
    // Starter presets, shared by the gallery and the "New Template" modal:
    // a card opens the editor with a name and a suggested markup. No eBay
    // category is preset: eBay refuses a top-level category at publish time,
    // so the merchant picks the leaf in the editor.
    $tpl_presets = [
        ['icon' => '📱', 'name' => __('Electronics',     'lafactory-lister-for-ebay'), 'desc' => __('Smartphones, tablets, computers',  'lafactory-lister-for-ebay'), 'color' => '#2563eb', 'markup' => 15],
        ['icon' => '👗', 'name' => __('Clothing',        'lafactory-lister-for-ebay'), 'desc' => __('Fashion, shoes, accessories',       'lafactory-lister-for-ebay'), 'color' => '#ec4899', 'markup' => 20],
        ['icon' => '🏆', 'name' => __('Collectibles',    'lafactory-lister-for-ebay'), 'desc' => __('Coins, cards, memorabilia',          'lafactory-lister-for-ebay'), 'color' => '#d97706', 'markup' => 25],
        ['icon' => '🏠', 'name' => __('Home & Garden',   'lafactory-lister-for-ebay'), 'desc' => __('Furniture, tools, decor',            'lafactory-lister-for-ebay'), 'color' => '#059669', 'markup' => 18],
        ['icon' => '⚽', 'name' => __('Sports',          'lafactory-lister-for-ebay'), 'desc' => __('Equipment, memorabilia, fitness',    'lafactory-lister-for-ebay'), 'color' => '#0ea5e9', 'markup' => 20],
        ['icon' => '🎮', 'name' => __('Toys & Games',    'lafactory-lister-for-ebay'), 'desc' => __('Video games, dolls, puzzles',        'lafactory-lister-for-ebay'), 'color' => '#7c3aed', 'markup' => 22],
        ['icon' => '🚗', 'name' => __('Auto Parts',      'lafactory-lister-for-ebay'), 'desc' => __('Car parts, accessories, tools',      'lafactory-lister-for-ebay'), 'color' => '#64748b', 'markup' => 12],
        ['icon' => '💎', 'name' => __('Jewelry',         'lafactory-lister-for-ebay'), 'desc' => __('Rings, necklaces, watches',          'lafactory-lister-for-ebay'), 'color' => '#b45309', 'markup' => 30],
        ['icon' => '📚', 'name' => __('Books & Media',   'lafactory-lister-for-ebay'), 'desc' => __('Books, DVDs, music, games',          'lafactory-lister-for-ebay'), 'color' => '#0284c7', 'markup' => 10],
        ['icon' => '💊', 'name' => __('Health & Beauty', 'lafactory-lister-for-ebay'), 'desc' => __('Supplements, skincare, hair',        'lafactory-lister-for-ebay'), 'color' => '#dc2626', 'markup' => 25],
        ['icon' => '🔧', 'name' => __('Tools & DIY',     'lafactory-lister-for-ebay'), 'desc' => __('Power tools, hardware, plumbing',    'lafactory-lister-for-ebay'), 'color' => '#475569', 'markup' => 15],
        ['icon' => '🐾', 'name' => __('Pet Supplies',    'lafactory-lister-for-ebay'), 'desc' => __('Food, toys, grooming, beds',         'lafactory-lister-for-ebay'), 'color' => '#7c3aed', 'markup' => 20],
    ];
    foreach ($tpl_presets as $k => $p) {
        $tpl_presets[$k]['url'] = add_query_arg([
            'preset_name'   => rawurlencode($p['name']),
            'preset_markup' => (int)$p['markup'],
        ], admin_url('admin.php?page=lflister-templates&action=new'));
    }
    ?>

    <?php if ((int)($result['total'] ?? 0) < 3): ?>
    <!-- Template Gallery (shown when user has few templates) -->
    <div class="lflister-card" style="margin-bottom:20px;background:linear-gradient(135deg,#f8fafc,#f0f9ff);">
        <h2 style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
            <span style="display:flex;align-items:center;gap:8px;">
                <span class="dashicons dashicons-art" style="color:var(--lflister-primary);"></span>
                <?php esc_html_e('Template Gallery', 'lafactory-lister-for-ebay'); ?>
                <span style="font-size:11px;font-weight:500;color:var(--lflister-text-muted);background:var(--lflister-bg-dark);border-radius:20px;padding:2px 8px;"><?php esc_html_e('Quick Start', 'lafactory-lister-for-ebay'); ?></span>
            </span>
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates&action=new')); ?>" class="lflister-btn lflister-btn-primary lflister-btn-sm">
                <span class="dashicons dashicons-plus-alt" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                <?php esc_html_e('Custom Template', 'lafactory-lister-for-ebay'); ?>
            </a>
        </h2>

        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px;">
            <?php foreach ($tpl_presets as $tpl_preset): ?>
            <a class="lflister-gallery-card" href="<?php echo esc_url($tpl_preset['url']); ?>"
                 style="display:block;text-decoration:none;background:var(--lflister-white);border:1.5px solid var(--lflister-border);border-radius:var(--lflister-radius);padding:14px;cursor:pointer;transition:all var(--lflister-transition);position:relative;overflow:hidden;"
                 onmouseover="this.style.borderColor='<?php echo esc_js($tpl_preset['color']); ?>';this.style.boxShadow='0 4px 16px <?php echo esc_js($tpl_preset['color']); ?>22';"
                 onmouseout="this.style.borderColor='var(--lflister-border)';this.style.boxShadow='none';"
                 title="<?php /* translators: %s: preset name, such as Electronics */ printf(esc_attr__('Create %s template', 'lafactory-lister-for-ebay'), esc_attr($tpl_preset['name'])); ?>">
                <div style="position:absolute;top:0;left:0;width:4px;height:100%;background:<?php echo esc_attr($tpl_preset['color']); ?>;"></div>
                <div style="margin-left:6px;">
                    <div style="font-size:20px;margin-bottom:6px;"><?php echo esc_html($tpl_preset['icon']); ?></div>
                    <div style="font-size:13px;font-weight:700;color:var(--lflister-text);"><?php echo esc_html($tpl_preset['name']); ?></div>
                    <div style="font-size:11px;color:var(--lflister-text-muted);line-height:1.4;margin-top:3px;"><?php echo esc_html($tpl_preset['desc']); ?></div>
                    <div style="margin-top:8px;display:flex;align-items:center;justify-content:space-between;">
                        <span style="font-size:11px;background:<?php echo esc_attr($tpl_preset['color']); ?>18;color:var(--lflister-text);border-radius:20px;padding:2px 8px;font-weight:600;">
                            <?php /* translators: %d: suggested markup percentage */ printf(esc_html__('+%d%% markup', 'lafactory-lister-for-ebay'), (int)$tpl_preset['markup']); ?>
                        </span>
                        <span class="dashicons dashicons-arrow-right-alt2" style="font-size:14px;width:14px;height:14px;color:var(--lflister-text-muted);"></span>
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>

        <div style="margin-top:14px;padding-top:12px;border-top:1px solid var(--lflister-border-light);font-size:12px;color:var(--lflister-text-muted);">
            <span class="dashicons dashicons-info" style="font-size:14px;width:14px;height:14px;vertical-align:middle;color:var(--lflister-primary);"></span>
            <?php esc_html_e('Click a card to start a template with that name and a suggested markup, then pick the eBay category and the rest in the editor.', 'lafactory-lister-for-ebay'); ?>
        </div>
    </div>

    <?php endif; ?>

    <?php if (empty($result['items'])): ?>
        <div style="margin-top:20px;">
            <?php if (!empty($params['search'])): ?>
                <div class="lflister-card">
                    <div class="lflister-empty">
                        <div class="lflister-empty-icon"><span class="dashicons dashicons-search" style="margin:0;color:#94a3b8;font-size:28px;width:28px;height:28px;"></span></div>
                        <h3><?php /* translators: %s: search term */ printf(esc_html__('No results for "%s"', 'lafactory-lister-for-ebay'), esc_html($params['search'])); ?></h3>
                        <p><?php esc_html_e('Try a different search term or clear the search.', 'lafactory-lister-for-ebay'); ?></p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates')); ?>" class="lflister-btn lflister-btn-ghost"><?php esc_html_e('Clear Search', 'lafactory-lister-for-ebay'); ?></a>
                    </div>
                </div>
            <?php else: ?>
                <!-- Onboarding highlight -->
                <div class="lflister-highlight-card" style="margin-bottom:20px;">
                    <h2><?php esc_html_e('Create your first listing template', 'lafactory-lister-for-ebay'); ?></h2>
                    <p><?php esc_html_e('Templates define how your WooCommerce products are listed on eBay - pricing rules, category, shipping policy, and more. One template can manage hundreds of listings.', 'lafactory-lister-for-ebay'); ?></p>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates&action=new')); ?>" class="lflister-btn">
                        <span class="dashicons dashicons-plus-alt" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                        <?php esc_html_e('Create First Template', 'lafactory-lister-for-ebay'); ?>
                    </a>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>

        <!-- Sticky bulk bar (shown when rows selected) -->
        <div id="lflister-tpl-bulk-bar" class="lflister-bulk-sticky-bar" style="display:none;">
            <div class="lflister-bulk-sticky-inner">
                <span class="lflister-bulk-count-label"></span>
                <select id="lflister-tpl-bulk-action-sticky" class="lflister-bulk-action-select" aria-label="<?php esc_attr_e('Bulk action for selected templates (sticky bar)', 'lafactory-lister-for-ebay'); ?>">
                    <option value=""><?php esc_html_e('Bulk Actions', 'lafactory-lister-for-ebay'); ?></option>
                    <option value="export"><?php esc_html_e('Publish All Products', 'lafactory-lister-for-ebay'); ?></option>
                    <option value="enable"><?php esc_html_e('Resume selling', 'lafactory-lister-for-ebay'); ?></option>
                    <option value="disable"><?php esc_html_e('Stop selling (ends listings)', 'lafactory-lister-for-ebay'); ?></option>
                    <option value="delete"><?php esc_html_e('Delete', 'lafactory-lister-for-ebay'); ?></option>
                </select>
                <button type="button" class="lflister-btn lflister-btn-primary lflister-btn-sm lflister-tpl-bulk-apply-sticky">
                    <?php esc_html_e('Apply', 'lafactory-lister-for-ebay'); ?>
                </button>
                <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-bulk-bar-dismiss" aria-label="<?php esc_attr_e('Dismiss bulk bar', 'lafactory-lister-for-ebay'); ?>">
                    <span class="dashicons dashicons-no-alt" style="font-size:13px;width:13px;height:13px;" aria-hidden="true"></span>
                </button>
                <div id="lflister-bulk-result-sticky" style="font-size:13px;color:#fff;"></div>
            </div>
        </div>

        <!-- Bulk toolbar + quick filters -->
        <div class="lflister-toolbar" style="padding:14px 0 10px;flex-wrap:wrap;gap:8px;">
            <label style="display:flex;align-items:center;gap:6px;font-size:13px;font-weight:500;cursor:pointer;">
                <input type="checkbox" id="lflister-tpl-select-all">
                <?php esc_html_e('Select All', 'lafactory-lister-for-ebay'); ?>
            </label>
            <select id="lflister-tpl-bulk-action" aria-label="<?php esc_attr_e('Bulk action for selected templates', 'lafactory-lister-for-ebay'); ?>" style="height:34px;font-size:13px;border-radius:6px;border:1px solid var(--lflister-border);padding:0 8px;">
                <option value=""><?php esc_html_e('Bulk Actions', 'lafactory-lister-for-ebay'); ?></option>
                <option value="export"><?php esc_html_e('Publish All Products', 'lafactory-lister-for-ebay'); ?></option>
                <option value="enable"><?php esc_html_e('Resume selling', 'lafactory-lister-for-ebay'); ?></option>
                <option value="disable"><?php esc_html_e('Stop selling (ends listings)', 'lafactory-lister-for-ebay'); ?></option>
                <option value="delete"><?php esc_html_e('Delete', 'lafactory-lister-for-ebay'); ?></option>
            </select>
            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-tpl-bulk-apply">
                <?php esc_html_e('Apply', 'lafactory-lister-for-ebay'); ?>
            </button>
            <div id="lflister-bulk-result" style="margin-left:4px;font-size:13px;"></div>

            <!-- Spacer -->
            <div style="flex:1;"></div>

            <!-- Quick filters -->
            <div style="display:flex;align-items:center;gap:6px;">
                <span style="font-size:12px;color:var(--lflister-text-muted);font-weight:500;"><?php esc_html_e('Filter:', 'lafactory-lister-for-ebay'); ?></span>
                <button type="button" class="lflister-filter-pill active" data-filter="all" style="padding:4px 12px;border-radius:9999px;font-size:12px;font-weight:600;border:1px solid var(--lflister-border);background:var(--lflister-white);color:var(--lflister-text);cursor:pointer;transition:all .15s;"><?php esc_html_e('All', 'lafactory-lister-for-ebay'); ?></button>
                <button type="button" class="lflister-filter-pill" data-filter="active" style="padding:4px 12px;border-radius:9999px;font-size:12px;font-weight:600;border:1px solid var(--lflister-border);background:var(--lflister-white);color:var(--lflister-text);cursor:pointer;transition:all .15s;"><?php esc_html_e('Active', 'lafactory-lister-for-ebay'); ?></button>
                <button type="button" class="lflister-filter-pill" data-filter="stopped" style="padding:4px 12px;border-radius:9999px;font-size:12px;font-weight:600;border:1px solid var(--lflister-border);background:var(--lflister-white);color:var(--lflister-text);cursor:pointer;transition:all .15s;"><?php esc_html_e('Stopped', 'lafactory-lister-for-ebay'); ?></button>
                <button type="button" class="lflister-filter-pill" data-filter="no-products" style="padding:4px 12px;border-radius:9999px;font-size:12px;font-weight:600;border:1px solid var(--lflister-border);background:var(--lflister-white);color:var(--lflister-text);cursor:pointer;transition:all .15s;"><?php esc_html_e('No Products', 'lafactory-lister-for-ebay'); ?></button>
            </div>
        </div>

        <!-- Smart filter row -->
        <div class="lflister-smart-filter-row">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <span style="font-size:12px;color:var(--lflister-text-muted);font-weight:600;text-transform:uppercase;letter-spacing:.4px;"><?php esc_html_e('Smart Filters:', 'lafactory-lister-for-ebay'); ?></span>
                <label for="lflister-tpl-filter-site" class="screen-reader-text"><?php esc_html_e('Filter by site', 'lafactory-lister-for-ebay'); ?></label>
                <select id="lflister-tpl-filter-site" class="lflister-smart-filter-select" aria-label="<?php esc_attr_e('Filter templates by eBay site', 'lafactory-lister-for-ebay'); ?>">
                    <option value=""><?php esc_html_e('All Sites', 'lafactory-lister-for-ebay'); ?></option>
                    <?php
                    $all_sites = array_unique(array_column($result['items'], 'site_id'));
                    foreach ($all_sites as $sid): ?>
                        <option value="<?php echo esc_attr($sid); ?>"><?php echo esc_html(LFLISTER_Categories::get_site_name((int)$sid)); ?></option>
                    <?php endforeach; ?>
                </select>
                <label for="lflister-tpl-filter-products" class="screen-reader-text"><?php esc_html_e('Filter by product count', 'lafactory-lister-for-ebay'); ?></label>
                <select id="lflister-tpl-filter-products" class="lflister-smart-filter-select" aria-label="<?php esc_attr_e('Filter templates by product count', 'lafactory-lister-for-ebay'); ?>">
                    <option value=""><?php esc_html_e('Any Product Count', 'lafactory-lister-for-ebay'); ?></option>
                    <option value="0"><?php esc_html_e('0 products', 'lafactory-lister-for-ebay'); ?></option>
                    <option value="1-10"><?php esc_html_e('1-10 products', 'lafactory-lister-for-ebay'); ?></option>
                    <option value="10+"><?php esc_html_e('10+ products', 'lafactory-lister-for-ebay'); ?></option>
                </select>
                <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm" id="lflister-tpl-filter-reset" aria-label="<?php esc_attr_e('Reset filters', 'lafactory-lister-for-ebay'); ?>">
                    <span class="dashicons dashicons-dismiss" style="font-size:12px;width:12px;height:12px;" aria-hidden="true"></span>
                    <?php esc_html_e('Reset', 'lafactory-lister-for-ebay'); ?>
                </button>
            </div>
        </div>

        <?php lflister_view_script('templates-list-2', [
            'deleteTitle'   => lflister_js_text(__('Delete template', 'lafactory-lister-for-ebay')),
            'deleteConfirm' => lflister_js_text(__('Move to trash', 'lafactory-lister-for-ebay')),
            /* translators: %s: template name */
            'deleteBody'    => lflister_js_text(__('Move the template "%s" to the trash? Its live eBay listings stay online but are no longer synced.', 'lafactory-lister-for-ebay')),
        ]); ?>

        <!-- Top templates by live listings -->
        <?php
        global $wpdb;
        $tpl_stats = (array)$wpdb->get_results(
            "SELECT l.template_id, t.name, COUNT(*) AS active_cnt
             FROM {$wpdb->prefix}lflister_listings l
             INNER JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id AND t.deleted_at IS NULL
             WHERE l.status = 'Active'
             GROUP BY l.template_id, t.name
             ORDER BY active_cnt DESC
             LIMIT 3",
            ARRAY_A
        );

        if (!empty($tpl_stats)):
            $max_live = max(array_map('intval', array_column($tpl_stats, 'active_cnt')));
            $colors = ['#2563eb','#059669','#7c3aed'];
            $bgs    = ['#eff6ff','#ecfdf5','#f5f3ff'];
        ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin-bottom:16px;">
            <?php foreach ($tpl_stats as $i => $ts):
                $live = (int)$ts['active_cnt'];
                $pct = $max_live > 0 ? round($live / $max_live * 100) : 0;
            ?>
            <div style="background:<?php echo esc_attr($bgs[$i % 3]); ?>;border:1px solid <?php echo esc_attr($colors[$i % 3]); ?>22;border-radius:10px;padding:12px 14px;position:relative;overflow:hidden;">
                <div style="position:absolute;bottom:0;left:0;height:3px;width:<?php echo esc_attr($pct); ?>%;background:<?php echo esc_attr($colors[$i % 3]); ?>;border-radius:0 0 0 10px;transition:width .8s;"></div>
                <div style="font-size:11px;font-weight:700;color:<?php echo esc_attr($colors[$i % 3]); ?>;text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px;">
                    <?php /* translators: %d: rank of the template, 1 to 3 */ printf(esc_html__('#%d by live listings', 'lafactory-lister-for-ebay'), (int)$i + 1); ?>
                </div>
                <?php // The card background is ALWAYS a light pastel ($bgs above),
                      // so the ink is fixed dark: var(--lflister-text) would turn almost
                      // white in dark mode.?>
                <div style="font-size:13px;font-weight:700;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?php echo esc_attr($ts['name']); ?>">
                    <?php echo esc_html($ts['name']); ?>
                </div>
                <div style="margin-top:6px;font-size:12px;font-weight:700;color:<?php echo esc_attr($colors[$i % 3]); ?>;">
                    <?php /* translators: %d: number of live eBay listings */ printf(esc_html(_n('%d live listing', '%d live listings', $live, 'lafactory-lister-for-ebay')), (int)$live); ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Drag-reorder toolbar -->
        <div id="lflister-tpl-reorder-bar" style="display:none;align-items:center;gap:10px;padding:8px 14px;background:var(--lflister-primary);border:1px solid var(--lflister-primary);border-radius:8px;margin-bottom:10px;font-size:13px;color:var(--lflister-white);font-weight:600;">
            <span class="dashicons dashicons-move" style="font-size:16px;width:16px;height:16px;"></span>
            <?php esc_html_e('Drag rows, or press Alt+Up / Alt+Down on a row, to reorder the templates. The order is kept in this browser.', 'lafactory-lister-for-ebay'); ?>
            <button type="button" id="lflister-tpl-reset-order" class="lflister-btn lflister-btn-ghost lflister-btn-sm" style="margin-left:auto;">
                <span class="dashicons dashicons-image-rotate" style="font-size:13px;width:13px;height:13px;"></span>
                <?php esc_html_e('Reset order', 'lafactory-lister-for-ebay'); ?>
            </button>
        </div>


        <!-- Client-side search for templates, with a label and an aria-label on the textbox. -->
        <div class="lflister-table-filter-bar">
            <div class="lflister-table-search-input" style="max-width:300px;">
                <span class="dashicons dashicons-search" aria-hidden="true"></span>
                <label for="lflister-tpl-search" class="screen-reader-text"><?php esc_html_e('Search templates', 'lafactory-lister-for-ebay'); ?></label>
                <input type="text" id="lflister-tpl-search" aria-label="<?php esc_attr_e('Search templates', 'lafactory-lister-for-ebay'); ?>" placeholder="<?php esc_attr_e('Search templates...', 'lafactory-lister-for-ebay'); ?>" autocomplete="off">
            </div>
        </div>
        <div class="lflister-table-wrap">
            <table class="lflister-table" id="lflister-tpl-table">
                <thead>
                    <tr>
                        <th scope="col" style="width:30px;padding-left:12px;" title="<?php esc_attr_e('Drag to reorder', 'lafactory-lister-for-ebay'); ?>"><span class="screen-reader-text"><?php esc_html_e('Drag handle', 'lafactory-lister-for-ebay'); ?></span></th>
                        <th scope="col" style="width:38px;padding-left:4px;">
                            <label for="lflister-tpl-select-all-th" class="screen-reader-text"><?php esc_html_e('Select all templates', 'lafactory-lister-for-ebay'); ?></label>
                            <input type="checkbox" id="lflister-tpl-select-all-th" aria-label="<?php esc_attr_e('Select all templates', 'lafactory-lister-for-ebay'); ?>">
                        </th>
                        <th scope="col" class="lflister-col-id" style="width:50px;" aria-sort="none"><span class="lflister-sortable-th">ID <span class="lflister-sort-icon" aria-hidden="true">&#8597;</span></span></th>
                        <th scope="col" aria-sort="none"><span class="lflister-sortable-th"><?php esc_html_e('Template Name', 'lafactory-lister-for-ebay'); ?> <span class="lflister-sort-icon" aria-hidden="true">&#8597;</span></span></th>
                        <th scope="col" data-col="site" style="width:100px;" aria-sort="none"><span class="lflister-sortable-th"><?php esc_html_e('Site', 'lafactory-lister-for-ebay'); ?> <span class="lflister-sort-icon" aria-hidden="true">&#8597;</span></span></th>
                        <th scope="col" data-col="category" style="width:110px;"><?php esc_html_e('Category', 'lafactory-lister-for-ebay'); ?></th>
                        <th scope="col" data-col="type" style="width:110px;"><?php esc_html_e('Type', 'lafactory-lister-for-ebay'); ?></th>
                        <th scope="col" style="width:100px;" aria-sort="none"><span class="lflister-sortable-th"><?php esc_html_e('Status', 'lafactory-lister-for-ebay'); ?> <span class="lflister-sort-icon" aria-hidden="true">&#8597;</span></span></th>
                        <th scope="col" data-col="products" style="width:80px;" aria-sort="none"><span class="lflister-sortable-th"><?php esc_html_e('Products', 'lafactory-lister-for-ebay'); ?> <span class="lflister-sort-icon" aria-hidden="true">&#8597;</span></span></th>
                        <th style="width:130px;"><?php esc_html_e('Quick Stats', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:80px;text-align:center;" title="<?php esc_attr_e('Live listings / Products assigned. High % = template is converting products to live listings.', 'lafactory-lister-for-ebay'); ?>"><?php esc_html_e('Coverage', 'lafactory-lister-for-ebay'); ?> <span class="dashicons dashicons-info" style="font-size:11px;width:11px;height:11px;color:var(--lflister-text-muted);cursor:help;"></span></th>
                        <!-- Template Performance Score column -->
                        <th style="width:70px;text-align:center;" title="<?php esc_attr_e('Performance score: completeness + coverage + activity (A-F)', 'lafactory-lister-for-ebay'); ?>"><?php esc_html_e('Score', 'lafactory-lister-for-ebay'); ?></th>
                        <th class="lflister-col-actions" style="width:180px;"><?php esc_html_e('Actions', 'lafactory-lister-for-ebay'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php
                // Product and live-listing counts for the whole page, in two
                // queries instead of two per row.
                global $wpdb;
                $page_ids = array_values(array_filter(array_map('intval', array_column($result['items'], 'template_id'))));
                $product_counts = [];
                $live_counts = [];
                if ($page_ids) {
                    foreach ((array)$wpdb->get_results($wpdb->prepare(
                        "SELECT template_id, COUNT(*) AS n FROM {$wpdb->prefix}lflister_template_products WHERE template_id IN (" . implode(',', array_fill(0, count($page_ids), '%d')) . ") GROUP BY template_id",
                        ...$page_ids
                    ), ARRAY_A) as $r) {
                        $product_counts[(int)$r['template_id']] = (int)$r['n'];
                    }
                    foreach ((array)$wpdb->get_results($wpdb->prepare(
                        "SELECT template_id, COUNT(*) AS n FROM {$wpdb->prefix}lflister_listings WHERE status = 'Active' AND template_id IN (" . implode(',', array_fill(0, count($page_ids), '%d')) . ") GROUP BY template_id",
                        ...$page_ids
                    ), ARRAY_A) as $r) {
                        $live_counts[(int)$r['template_id']] = (int)$r['n'];
                    }
                }
                foreach ($result['items'] as $tpl):
                    $product_count = $product_counts[(int)$tpl['template_id']] ?? 0;
                    $active_listings_count = $live_counts[(int)$tpl['template_id']] ?? 0;
                    $is_fixed = $tpl['listing_type'] === 'FixedPriceItem';
                    $type_label = $is_fixed ? __('Fixed Price', 'lafactory-lister-for-ebay') : __('Auction', 'lafactory-lister-for-ebay');
                    $is_active = $tpl['status'] === 'A';

                    // Completeness: the same checks and score as the editor.
                    $score_checks = LFLISTER_Templates::completeness_checks($tpl);
                    $score = LFLISTER_Templates::completeness_score($score_checks);
                    $score_color = $score >= 80 ? 'var(--lflister-success)' : ($score >= 50 ? 'var(--lflister-warning)' : 'var(--lflister-danger)');
                    $missing_readable = array_column(array_filter($score_checks, fn($c) => !$c['done']), 'missing');
                    $missing_title = $missing_readable
                        ? sprintf(/* translators: %s: comma-separated list of the settings still missing */ __('Missing: %s', 'lafactory-lister-for-ebay'), implode(', ', $missing_readable))
                        : __('Template complete', 'lafactory-lister-for-ebay');
                ?>
                    <tr class="lflister-tpl-row" data-id="<?php echo (int)$tpl['template_id']; ?>"
                        data-status="<?php echo $is_active ? 'active' : 'stopped'; ?>"
                        data-products="<?php echo (int)$product_count; ?>"
                        data-site="<?php echo (int)$tpl['site_id']; ?>"
                        data-name="<?php echo esc_attr($tpl['name']); ?>">
                        <td style="padding-left:12px;cursor:grab;color:var(--lflister-text-muted);" class="lflister-drag-handle" title="<?php esc_attr_e('Drag to reorder', 'lafactory-lister-for-ebay'); ?>">
                            <span class="dashicons dashicons-menu" style="font-size:16px;width:16px;height:16px;vertical-align:middle;"></span>
                        </td>
                        <td style="padding-left:4px;">
                            <label for="lflister-tpl-check-<?php echo (int)$tpl['template_id']; ?>" class="screen-reader-text">
                                <?php /* translators: %s: template name */ printf(esc_html__('Select template %s', 'lafactory-lister-for-ebay'), esc_html($tpl['name'] ?? '')); ?>
                            </label>
                            <input type="checkbox" class="lflister-tpl-check" id="lflister-tpl-check-<?php echo (int)$tpl['template_id']; ?>" value="<?php echo (int)$tpl['template_id']; ?>">
                        </td>
                        <td class="lflister-col-id"><?php echo (int)$tpl['template_id']; ?></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <div style="width:34px;height:34px;background:<?php echo $is_active ? 'var(--lflister-primary-bg)' : 'var(--lflister-bg-dark)'; ?>;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                                    <span class="dashicons dashicons-layout" style="color:<?php echo $is_active ? 'var(--lflister-primary)' : 'var(--lflister-text-muted)'; ?>;font-size:16px;width:16px;height:16px;"></span>
                                </div>
                                <div>
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates&action=edit&id=' . $tpl['template_id'])); ?>"
                                       style="font-weight:600;color:var(--lflister-text);text-decoration:none;font-size:14px;"
                                       onmouseover="this.style.color='var(--lflister-primary)'" onmouseout="this.style.color='var(--lflister-text)'">
                                        <?php echo esc_html($tpl['name']); ?>
                                    </a>
                                    <!-- Completeness mini-bar -->
                                    <div style="display:flex;align-items:center;gap:6px;margin-top:3px;">
                                        <div style="flex:1;max-width:80px;height:3px;background:var(--lflister-border);border-radius:99px;overflow:hidden;" title="<?php echo esc_attr($missing_title); ?>">
                                            <div style="height:100%;width:<?php echo esc_attr($score); ?>%;background:<?php echo esc_attr($score_color); ?>;border-radius:99px;transition:width .5s ease;"></div>
                                        </div>
                                        <span style="font-size:10px;font-weight:600;color:<?php echo esc_attr($score_color); ?>;"><?php echo esc_html($score); ?>%</span>
                                        <?php if ($score < 100 && !empty($missing_readable)): ?>
                                            <span title="<?php echo esc_attr($missing_title); ?>" style="cursor:help;" class="lflister-completeness-hint">
                                                <span class="dashicons dashicons-warning" style="font-size:11px;width:11px;height:11px;color:<?php echo esc_attr($score_color); ?>;"></span>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($tpl['description'])): ?>
                                        <div style="font-size:11px;color:var(--lflister-text-muted);margin-top:1px;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?php echo esc_html($tpl['description']); ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td style="font-size:12px;color:var(--lflister-text-muted);">
                            <?php echo esc_html(LFLISTER_Categories::get_site_name((int)$tpl['site_id'])); ?>
                        </td>
                        <td>
                            <?php if ((int)$tpl['category'] > 0): ?>
                                <span class="lflister-badge lflister-badge-info" style="font-size:11px;">#<?php echo (int)$tpl['category']; ?></span>
                            <?php else: ?>
                                <span style="color:var(--lflister-text-light);font-size:12px;"><?php esc_html_e('Not set', 'lafactory-lister-for-ebay'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span style="display:inline-flex;align-items:center;gap:4px;font-size:12px;font-weight:500;color:var(--lflister-text-muted);">
                                <span class="dashicons <?php echo $is_fixed ? 'dashicons-tag' : 'dashicons-hammer'; ?>" style="font-size:13px;width:13px;height:13px;"></span>
                                <?php echo esc_html($type_label); ?>
                            </span>
                        </td>
                        <td>
                            <?php
                            // A stopped template publishes NOTHING and keeps
                            // no listing online: the badge carries that
                            // consequence, not a lukewarm adjective like "Off".
                            ?>
                            <span class="lflister-badge lflister-badge-<?php echo $is_active ? 'active' : 'inactive'; ?>"
                                  <?php if (!$is_active): ?>style="background:var(--lflister-danger-bg,#fee2e2);color:var(--lflister-danger);border-color:var(--lflister-danger);font-weight:700;letter-spacing:.03em;"
                                  title="<?php esc_attr_e('Selling is stopped: nothing is published from this template and its listings stay offline.', 'lafactory-lister-for-ebay'); ?>"<?php endif; ?>>
                                <?php echo $is_active ? esc_html__('Active', 'lafactory-lister-for-ebay') : esc_html__('STOPPED', 'lafactory-lister-for-ebay'); ?>
                            </span>
                            <?php if (!$is_active && $active_listings_count > 0): ?>
                                <div style="font-size:10px;color:var(--lflister-danger);font-weight:700;margin-top:3px;"
                                     title="<?php esc_attr_e('These listings should have been ended when the template was stopped. Tick the template and apply the bulk action "Stop selling (ends listings)" to end them.', 'lafactory-lister-for-ebay'); ?>">
                                    <?php /* translators: %d: number of listings still online */ printf(esc_html(_n('%d still online', '%d still online', $active_listings_count, 'lafactory-lister-for-ebay')), (int)$active_listings_count); ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:center;">
                            <?php if ($product_count > 0): ?>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-products&template_id=' . $tpl['template_id'])); ?>"
                                   style="font-weight:700;font-size:14px;color:var(--lflister-primary);text-decoration:none;"
                                   title="<?php esc_attr_e('View products', 'lafactory-lister-for-ebay'); ?>">
                                    <?php echo (int)$product_count; ?>
                                </a>
                            <?php else: ?>
                                <span style="color:var(--lflister-text-light);">0</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display:flex;flex-direction:column;gap:4px;font-size:11px;">
                                <div style="display:flex;align-items:center;gap:5px;" title="<?php esc_attr_e('Products assigned', 'lafactory-lister-for-ebay'); ?>">
                                    <span class="dashicons dashicons-products" style="font-size:12px;width:12px;height:12px;color:var(--lflister-primary);"></span>
                                    <span style="font-weight:600;color:var(--lflister-text);"><?php echo (int)$product_count; ?></span>
                                    <span style="color:var(--lflister-text-muted);"><?php echo esc_html(_n('product', 'products', $product_count, 'lafactory-lister-for-ebay')); ?></span>
                                </div>
                                <div style="display:flex;align-items:center;gap:5px;" title="<?php esc_attr_e('Active listings on eBay', 'lafactory-lister-for-ebay'); ?>">
                                    <span class="dashicons dashicons-yes-alt" style="font-size:12px;width:12px;height:12px;color:<?php echo $active_listings_count > 0 ? 'var(--lflister-success)' : 'var(--lflister-text-light)'; ?>;"></span>
                                    <span style="font-weight:600;color:<?php echo $active_listings_count > 0 ? 'var(--lflister-success)' : 'var(--lflister-text-light)'; ?>;"><?php echo esc_html($active_listings_count); ?></span>
                                    <span style="color:var(--lflister-text-muted);"><?php esc_html_e('live', 'lafactory-lister-for-ebay'); ?></span>
                                </div>
                            </div>
                        </td>
                        <!-- Coverage rate (live / assigned) -->
                        <td style="text-align:center;">
                            <?php
                            // coverage = active_listings / product_count * 100
                            $cov_pct = ($product_count > 0) ? min(100, round($active_listings_count / $product_count * 100)) : 0;
                            $cov_color = $cov_pct >= 80 ? 'var(--lflister-success)' : ($cov_pct >= 40 ? 'var(--lflister-warning)' : 'var(--lflister-danger)');
                            if ($product_count === 0):
                            ?>
                                <span style="font-size:11px;color:var(--lflister-text-muted);">-</span>
                            <?php else: ?>
                                <div style="display:flex;flex-direction:column;align-items:center;gap:3px;">
                                    <svg width="36" height="36" viewBox="0 0 36 36" style="transform:rotate(-90deg);">
                                        <circle cx="18" cy="18" r="14" fill="none" stroke="var(--lflister-bg-dark)" stroke-width="4"/>
                                        <circle cx="18" cy="18" r="14" fill="none"
                                            stroke="<?php echo esc_attr($cov_color); ?>"
                                            stroke-width="4"
                                            stroke-dasharray="<?php echo esc_attr(round($cov_pct * 0.879)); ?> 87.9"
                                            stroke-linecap="round"/>
                                    </svg>
                                    <span style="font-size:10px;font-weight:700;color:<?php echo esc_attr($cov_color); ?>;margin-top:-2px;"><?php echo esc_html($cov_pct); ?>%</span>
                                </div>
                            <?php endif; ?>
                        </td>
                        <!-- Performance Score cell -->
                        <td style="text-align:center;">
                            <?php
                            // Score = average of: completeness (score), coverage (cov_pct), activity (1 if has live listings)
                            $perf_score = (int)(($score + $cov_pct + ($active_listings_count > 0 ? 100 : 0)) / 3);
                            $perf_grade = $perf_score >= 90 ? 'A' : ($perf_score >= 80 ? 'B' : ($perf_score >= 70 ? 'C' : ($perf_score >= 60 ? 'D' : 'F')));
                            $perf_color = $perf_score >= 80 ? '#059669' : ($perf_score >= 60 ? '#d97706' : '#dc2626');
                            $perf_bg    = $perf_score >= 80 ? '#dcfce7' : ($perf_score >= 60 ? '#fef9c3' : '#fee2e2');
                            ?>
                            <div style="display:inline-flex;flex-direction:column;align-items:center;gap:1px;" title="<?php /* translators: 1: completeness percentage, 2: coverage percentage, 3: yes or no */ echo esc_attr(sprintf(__('Completeness: %1$d%% | Coverage: %2$d%% | Live listings: %3$s', 'lafactory-lister-for-ebay'), $score, $cov_pct, $active_listings_count > 0 ? __('yes', 'lafactory-lister-for-ebay') : __('no', 'lafactory-lister-for-ebay'))); ?>">
                                <span style="width:28px;height:28px;border-radius:50%;background:<?php echo esc_attr($perf_bg); ?>;color:<?php echo esc_attr($perf_color); ?>;font-weight:900;font-size:13px;display:flex;align-items:center;justify-content:center;border:2px solid <?php echo esc_attr($perf_color); ?>22;"><?php echo esc_html($perf_grade); ?></span>
                                <span style="font-size:9px;color:var(--lflister-text-muted);font-weight:600;"><?php echo esc_html($perf_score); ?></span>
                            </div>
                        </td>
                        <td class="lflister-col-actions">
                            <div style="display:flex;gap:4px;justify-content:flex-end;flex-wrap:nowrap;">
                                <?php
                                // On a stopped template the listing action gives
                                // way to "Resume selling". On an active template we
                                // expose the explicit stop (status + EndItem,
                                // inseparable), so stopping a template never leaves
                                // paid listings online.
                                ?>
                                <?php if ($is_active): ?>
                                    <button type="button"
                                            class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-stop-template"
                                            data-template-id="<?php echo (int)$tpl['template_id']; ?>"
                                            style="color:var(--lflister-danger);"
                                            aria-label="<?php /* translators: %s: template name */ echo esc_attr(sprintf(__('Stop selling on template %s', 'lafactory-lister-for-ebay'), $tpl['name'] ?? '')); ?>"
                                            title="<?php esc_attr_e('Stop selling: end every listing still online and forbid publishing', 'lafactory-lister-for-ebay'); ?>">
                                        <span class="dashicons dashicons-controls-pause" style="font-size:13px;width:13px;height:13px;margin-top:1px;" aria-hidden="true"></span>
                                    </button>
                                <?php else: ?>
                                    <button type="button"
                                            class="lflister-btn lflister-btn-primary lflister-btn-sm lflister-resume-template"
                                            data-template-id="<?php echo (int)$tpl['template_id']; ?>"
                                            aria-label="<?php /* translators: %s: template name */ echo esc_attr(sprintf(__('Resume selling on template %s', 'lafactory-lister-for-ebay'), $tpl['name'] ?? '')); ?>"
                                            title="<?php esc_attr_e('Resume selling (republishes nothing)', 'lafactory-lister-for-ebay'); ?>">
                                        <span class="dashicons dashicons-controls-play" style="font-size:13px;width:13px;height:13px;margin-top:1px;" aria-hidden="true"></span>
                                        <?php esc_html_e('Resume selling', 'lafactory-lister-for-ebay'); ?>
                                    </button>
                                <?php endif; ?>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-products&template_id=' . $tpl['template_id'])); ?>"
                                   class="lflister-btn lflister-btn-ghost lflister-btn-sm" title="<?php esc_attr_e('View products', 'lafactory-lister-for-ebay'); ?>">
                                    <span class="dashicons dashicons-products" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                                </a>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates&action=edit&id=' . $tpl['template_id'])); ?>"
                                   class="lflister-btn lflister-btn-ghost lflister-btn-sm" title="<?php esc_attr_e('Edit template', 'lafactory-lister-for-ebay'); ?>">
                                    <span class="dashicons dashicons-edit" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                                </a>
                                <!-- Open clone modal instead of direct clone -->
                                <button type="button"
                                        class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-clone-template"
                                        data-id="<?php echo (int)$tpl['template_id']; ?>"
                                        data-clone-modal-id="<?php echo (int)$tpl['template_id']; ?>"
                                        data-clone-modal-name="<?php echo esc_attr($tpl['name']); ?>"
                                        title="<?php esc_attr_e('Duplicate template', 'lafactory-lister-for-ebay'); ?>">
                                    <span class="dashicons dashicons-admin-page" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                                </button>
                                <button type="button"
                                        class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-reconcile-drift"
                                        data-id="<?php echo (int)$tpl['template_id']; ?>"
                                        aria-label="<?php /* translators: %s: template name */ echo esc_attr(sprintf(__('Reconcile drift for template %s', 'lafactory-lister-for-ebay'), $tpl['name'] ?? '')); ?>"
                                        title="<?php esc_attr_e('Detect drift between this template and its published listings', 'lafactory-lister-for-ebay'); ?>">
                                    <span class="dashicons dashicons-update" style="font-size:13px;width:13px;height:13px;margin-top:1px;" aria-hidden="true"></span>
                                </button>
                                <!-- Template export. -->
                                <button type="button"
                                        class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-export-tpl"
                                        data-id="<?php echo (int)$tpl['template_id']; ?>"
                                        title="<?php esc_attr_e('Download this template as JSON', 'lafactory-lister-for-ebay'); ?>">
                                    <span class="dashicons dashicons-download" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                                </button>
                                <form method="post" style="display:inline;" class="lflister-delete-tpl-form">
                                    <?php wp_nonce_field('lflister_admin_action'); ?>
                                    <input type="hidden" name="lflister_action" value="delete_template">
                                    <input type="hidden" name="template_id" value="<?php echo (int)$tpl['template_id']; ?>">
                                    <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-delete-tpl-btn" style="color:var(--lflister-danger);"
                                            data-name="<?php echo esc_attr($tpl['name']); ?>"
                                            title="<?php esc_attr_e('Delete template', 'lafactory-lister-for-ebay'); ?>">
                                        <span class="dashicons dashicons-trash" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>

    <?php if (($result['pages'] ?? 1) > 1): ?>
        <nav class="lflister-pagination" aria-label="<?php esc_attr_e('Templates pagination', 'lafactory-lister-for-ebay'); ?>">
            <?php
            // First, last and two pages around the current one, as on the
            // Sync Logs pager: one link per page grows with the template count.
            $lflister_pages   = (int)$result['pages'];
            $lflister_current = (int)($result['page'] ?? 1);
            $lflister_shown   = array_unique(array_filter(
                array_merge([1, $lflister_pages], range(max(1, $lflister_current - 2), min($lflister_pages, $lflister_current + 2))),
                static function ($n) use ($lflister_pages) { return $n >= 1 && $n <= $lflister_pages; }
            ));
            sort($lflister_shown);
            $lflister_prev = 0;
            foreach ($lflister_shown as $i):
                if ($lflister_prev && $i > $lflister_prev + 1): ?>
                    <span class="dots" aria-hidden="true">&hellip;</span>
                <?php endif;
                $lflister_prev = $i; ?>
                <?php if ($i === $lflister_current): ?>
                    <span class="current" aria-current="page" aria-label="<?php /* translators: %d: page number */ echo esc_attr(sprintf(__('Current page, page %d', 'lafactory-lister-for-ebay'), (int)$i)); ?>"><?php echo esc_html($i); ?></span>
                <?php else: ?>
                    <a href="<?php echo esc_url(LFLISTER_View_Args::sign(add_query_arg('paged', $i))); ?>" aria-label="<?php /* translators: %d: page number */ echo esc_attr(sprintf(__('Go to page %d', 'lafactory-lister-for-ebay'), (int)$i)); ?>"><?php echo esc_html($i); ?></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

</div>
<?php lflister_view_script('templates-list-3', [
    'nonce'        => wp_create_nonce('lflister_nonce'),
    'noDrift'      => __('No drift: every live listing matches this template.', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of listings */
    'drift'        => lflister_js_text(__('Live listings whose price or quantity differs from this template: %d. Update them on eBay now?', 'lafactory-lister-for-ebay')),
    /* translators: %d: number of listings */
    'titleOnly'    => __('Live listings whose title differs from this template: %d. Titles are not changed from here: revise those listings to update them.', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of listings */
    'revised'      => __('Listings updated on eBay: %d', 'lafactory-lister-for-ebay'),
    'driftTitle'   => lflister_js_text(__('Reconcile drift', 'lafactory-lister-for-ebay')),
    'driftApply'   => lflister_js_text(__('Update on eBay', 'lafactory-lister-for-ebay')),
    'failed'       => __('The request failed. Reload the page and try again.', 'lafactory-lister-for-ebay'),
    'notSentTitle' => __('Action not sent', 'lafactory-lister-for-ebay'),
    'notSentBody'  => __('The confirmation box could not open on this page, so nothing was sent to eBay. Reload the page and try again.', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of selected templates */
    'selected'     => __('Selected: %d', 'lafactory-lister-for-ebay'),
]); ?>

<!-- Template Starter Modal -->
<div id="lflister-starter-modal" style="display:none;position:fixed;inset:0;z-index:100200;background:rgba(15,23,42,.65);backdrop-filter:blur(4px);align-items:center;justify-content:center;padding:20px;">
    <div role="dialog" aria-modal="true" aria-labelledby="lflister-starter-title" style="background:#fff;border-radius:16px;width:100%;max-width:780px;max-height:90vh;overflow:hidden;box-shadow:0 24px 64px rgba(0,0,0,.28);display:flex;flex-direction:column;">

        <!-- Header -->
        <div style="padding:22px 28px 18px;border-bottom:1px solid var(--lflister-border);flex-shrink:0;">
            <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;">
                <div>
                    <div id="lflister-starter-title" style="font-size:18px;font-weight:800;color:var(--lflister-text);margin-bottom:4px;">
                        <?php esc_html_e('Start from a Template', 'lafactory-lister-for-ebay'); ?>
                    </div>
                    <div style="font-size:13px;color:var(--lflister-text-muted);">
                        <?php esc_html_e('Pick a starter to pre-fill the name and a suggested markup, or start from scratch.', 'lafactory-lister-for-ebay'); ?>
                    </div>
                </div>
                <button type="button" id="lflister-starter-close" style="background:none;border:none;cursor:pointer;color:var(--lflister-text-muted);padding:4px;border-radius:6px;line-height:1;font-size:20px;font-weight:700;" title="<?php esc_attr_e('Close', 'lafactory-lister-for-ebay'); ?>" aria-label="<?php esc_attr_e('Close', 'lafactory-lister-for-ebay'); ?>">&times;</button>
            </div>
        </div>

        <!-- Body -->
        <div style="padding:24px 28px;overflow-y:auto;flex:1;">
            <div id="lflister-starter-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;">
                <?php foreach ($tpl_presets as $s): ?>
                <a class="lflister-starter-card" href="<?php echo esc_url($s['url']); ?>"
                     style="display:block;text-decoration:none;border:2px solid var(--lflister-border);border-radius:12px;padding:16px 12px;cursor:pointer;transition:all .15s ease;text-align:center;position:relative;overflow:hidden;background:#fff;"
                     onmouseover="this.style.borderColor='<?php echo esc_js($s['color']); ?>';this.style.boxShadow='0 4px 20px <?php echo esc_js($s['color']); ?>33';this.style.transform='translateY(-2px)';"
                     onmouseout="this.style.borderColor='var(--lflister-border)';this.style.boxShadow='none';this.style.transform='';"
                     onfocus="this.style.borderColor='<?php echo esc_js($s['color']); ?>';this.style.outline='none';"
                     onblur="this.style.borderColor='var(--lflister-border)';">
                    <div style="position:absolute;top:0;left:0;right:0;height:3px;background:<?php echo esc_attr($s['color']); ?>;"></div>
                    <div style="font-size:28px;margin-bottom:8px;line-height:1;"><?php echo esc_html($s['icon']); ?></div>
                    <div style="font-size:13px;font-weight:700;color:var(--lflister-text);margin-bottom:4px;"><?php echo esc_html($s['name']); ?></div>
                    <div style="font-size:11px;color:var(--lflister-text-muted);line-height:1.4;margin-bottom:10px;"><?php echo esc_html($s['desc']); ?></div>
                    <span style="display:inline-block;font-size:11px;font-weight:600;background:<?php echo esc_attr($s['color']); ?>18;color:<?php echo esc_attr($s['color']); ?>;border-radius:20px;padding:2px 10px;">
                        <?php /* translators: %d: suggested markup percentage */ printf(esc_html__('+%d%% markup', 'lafactory-lister-for-ebay'), (int)$s['markup']); ?>
                    </span>
                </a>
                <?php endforeach; ?>
            </div>

            <!-- Start Blank option -->
            <div style="margin-top:16px;padding-top:16px;border-top:1px solid var(--lflister-border-light);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
                <div style="font-size:13px;color:var(--lflister-text-muted);">
                    <span class="dashicons dashicons-edit-page" style="font-size:14px;width:14px;height:14px;vertical-align:middle;margin-right:4px;"></span>
                    <?php esc_html_e('Prefer full control?', 'lafactory-lister-for-ebay'); ?>
                </div>
                <a id="lflister-starter-blank" href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates&action=new')); ?>"
                   class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                    <?php esc_html_e('Start Blank', 'lafactory-lister-for-ebay'); ?>
                </a>
            </div>
        </div>

    </div>
</div>
<?php lflister_view_script('templates-list-4'); ?>

<!-- Template Clone Modal -->
<div id="lflister-clone-modal" style="display:none;position:fixed;inset:0;z-index:100100;background:rgba(15,23,42,.6);backdrop-filter:blur(4px);align-items:center;justify-content:center;padding:20px;">
    <div role="dialog" aria-modal="true" aria-labelledby="lflister-clone-title" style="background:#fff;border-radius:14px;width:100%;max-width:420px;box-shadow:0 20px 60px rgba(0,0,0,.25);overflow:hidden;">
        <div style="padding:20px 24px 16px;border-bottom:1px solid var(--lflister-border);">
            <div id="lflister-clone-title" style="font-size:16px;font-weight:800;color:var(--lflister-text);margin-bottom:2px;"><?php esc_html_e('Duplicate Template', 'lafactory-lister-for-ebay'); ?></div>
            <div style="font-size:12px;color:var(--lflister-text-muted);"><?php esc_html_e('Choose a name for the new copy. All settings will be duplicated.', 'lafactory-lister-for-ebay'); ?></div>
        </div>
        <div style="padding:20px 24px;">
            <label style="display:block;font-size:12px;font-weight:600;color:var(--lflister-text);margin-bottom:6px;"><?php esc_html_e('New Template Name', 'lafactory-lister-for-ebay'); ?></label>
            <input type="text" id="lflister-clone-name-input" class="lflister-input-accent" placeholder="<?php esc_attr_e('Copy of Template Name', 'lafactory-lister-for-ebay'); ?>" style="width:100%;margin-bottom:14px;" maxlength="100">
            <div id="lflister-clone-error" style="display:none;font-size:12px;color:var(--lflister-danger);margin-bottom:10px;"></div>
            <div style="display:flex;gap:8px;justify-content:flex-end;">
                <button type="button" id="lflister-clone-cancel" class="lflister-btn lflister-btn-ghost lflister-btn-sm"><?php esc_html_e('Cancel', 'lafactory-lister-for-ebay'); ?></button>
                <button type="button" id="lflister-clone-confirm" class="lflister-btn lflister-btn-primary lflister-btn-sm" data-template-id="">
                    <span class="dashicons dashicons-media-document" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Create Copy', 'lafactory-lister-for-ebay'); ?>
                </button>
            </div>
        </div>
    </div>
</div>
<?php lflister_view_script('templates-list-5', [
    'v0' => __('Copy of', 'lafactory-lister-for-ebay'),
    'v1' => __('Please enter a name for the new template.', 'lafactory-lister-for-ebay'),
    'v2' => lflister_js_text(__("Creating...","lafactory-lister-for-ebay")),
    'v4' => __('Template duplicated successfully', 'lafactory-lister-for-ebay'),
    'v5' => __('Failed to duplicate template', 'lafactory-lister-for-ebay'),
    'v6' => __('Request failed. Please try again.', 'lafactory-lister-for-ebay'),
    'v7' => __('Export failed', 'lafactory-lister-for-ebay'),
    'v8' => __('Import failed', 'lafactory-lister-for-ebay'),
]); ?>
