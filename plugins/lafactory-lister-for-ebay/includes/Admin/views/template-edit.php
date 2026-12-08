<?php defined('ABSPATH') || exit;
$tpl = $template ?: [];
$is_new = empty($tpl['template_id']);
LFLISTER_Admin::skip_nav();
?>
<div class="wrap lflister-wrap">

    <!-- Breadcrumb navigation -->
    <nav class="lflister-breadcrumb" aria-label="<?php esc_attr_e('Breadcrumb', 'lafactory-lister-for-ebay'); ?>">
        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates')); ?>"><?php esc_html_e('Templates', 'lafactory-lister-for-ebay'); ?></a>
        <span class="lflister-breadcrumb-sep">/</span>
        <span class="lflister-breadcrumb-current">
            <?php echo !$is_new ? esc_html($tpl['name'] ?? __('Edit Template', 'lafactory-lister-for-ebay')) : esc_html__('New Template', 'lafactory-lister-for-ebay'); ?>
        </span>
    </nav>



    <!-- Page Header -->
    <div class="lflister-page-header">
        <div class="lflister-page-header-left">
            <div class="lflister-page-icon" style="background:linear-gradient(135deg,var(--lflister-primary),var(--lflister-accent));">
                <span class="dashicons <?php echo $is_new ? 'dashicons-plus-alt' : 'dashicons-edit'; ?>"></span>
            </div>
            <div>
                <!-- Breadcrumb -->
                <div style="font-size:12px;color:var(--lflister-text-muted);margin-bottom:3px;">
                    <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates')); ?>" style="color:var(--lflister-primary);text-decoration:none;"><?php esc_html_e('Templates', 'lafactory-lister-for-ebay'); ?></a>
                    <span style="margin:0 5px;opacity:.5;">›</span>
                    <span><?php echo $is_new ? esc_html__('New Template', 'lafactory-lister-for-ebay') : esc_html($tpl['name']); ?></span>
                </div>
                <h1 class="lflister-page-title">
                    <?php echo $is_new ? esc_html__('New Template', 'lafactory-lister-for-ebay') : esc_html__('Edit Template', 'lafactory-lister-for-ebay'); ?>
                </h1>
                <p class="lflister-page-subtitle">
                    <?php echo $is_new
                        ? esc_html__('Configure listing settings for a group of products', 'lafactory-lister-for-ebay')
                        : esc_html($tpl['name']); ?>
                </p>
            </div>
        </div>
        <?php if (!$is_new): ?>
        <div class="lflister-page-header-right">
            <?php $product_count = LFLISTER_Templates::count_products((int)$tpl['template_id']); ?>
            <!-- Preview on eBay - link to first active listing in this template -->
            <?php
            global $wpdb;
            $first_live = $wpdb->get_row($wpdb->prepare(
                "SELECT ebay_item_id, ebay_url, site_id FROM {$wpdb->prefix}lflister_listings WHERE template_id = %d AND status = 'Active' AND ebay_item_id != '' ORDER BY id ASC LIMIT 1",
                (int)$tpl['template_id']
            ), ARRAY_A);
            if ($first_live && !empty($first_live['ebay_item_id'])):
                /* The host follows the account mode: a sandbox listing does
                   not exist on www.ebay.com. */
                $preview_url = !empty($first_live['ebay_url'])
                    ? $first_live['ebay_url']
                    : LFLISTER_Export::item_url((string) $first_live['ebay_item_id'], (int) ($first_live['site_id'] ?? 0));
            ?>
            <a href="<?php echo esc_url($preview_url); ?>" target="_blank" rel="noopener noreferrer" class="lflister-btn lflister-btn-ghost lflister-btn-sm"
               title="<?php esc_attr_e('Preview a live listing on eBay', 'lafactory-lister-for-ebay'); ?>">
                <span class="dashicons dashicons-external" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Preview on eBay', 'lafactory-lister-for-ebay'); ?>
            </a>
            <?php endif; ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-products&template_id=' . $tpl['template_id'])); ?>" class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                <span class="dashicons dashicons-products" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php /* translators: %d: number of products */ printf(esc_html__('Products (%d)', 'lafactory-lister-for-ebay'), (int)$product_count); ?>
            </a>
        </div>
        <?php endif; ?>
    </div>

    <?php LFLISTER_Admin::show_notice(); ?>

    <?php if (!$is_new): ?>
    <!-- Template completeness score -->
    <?php
    // The same checks and score as the templates list.
    $quality_checks = LFLISTER_Templates::completeness_checks($tpl);
    $score_pct = LFLISTER_Templates::completeness_score($quality_checks);
    $grade = $score_pct >= 90 ? 'A+' : ($score_pct >= 80 ? 'A' : ($score_pct >= 70 ? 'B' : ($score_pct >= 60 ? 'C' : ($score_pct >= 50 ? 'D' : 'F'))));
    $grade_color = $score_pct >= 80 ? '#059669' : ($score_pct >= 60 ? '#d97706' : '#dc2626');
    $grade_bg = $score_pct >= 80 ? '#ecfdf5' : ($score_pct >= 60 ? '#fffbeb' : '#fef2f2');
    $incomplete = array_filter($quality_checks, fn($c) => !$c['done']);
    ?>
    <div class="lflister-card" style="margin-bottom:16px;padding:16px 20px;background:<?php echo esc_attr($grade_bg); ?>;border-color:<?php echo esc_attr($grade_color); ?>44;">
        <div style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;">
            <!-- Grade circle -->
            <div style="flex-shrink:0;width:72px;height:72px;border-radius:50%;background:<?php echo esc_attr($grade_color); ?>18;border:3px solid <?php echo esc_attr($grade_color); ?>;display:flex;flex-direction:column;align-items:center;justify-content:center;">
                <span style="font-size:24px;font-weight:900;color:<?php echo esc_attr($grade_color); ?>;line-height:1;"><?php echo esc_html($grade); ?></span>
                <span style="font-size:10px;color:<?php echo esc_attr($grade_color); ?>;font-weight:600;"><?php echo esc_html($score_pct); ?>%</span>
            </div>
            <!-- Score details -->
            <div style="flex:1;min-width:220px;">
                <div style="font-size:14px;font-weight:700;color:var(--lflister-text);margin-bottom:6px;">
                    <?php esc_html_e('Template completeness', 'lafactory-lister-for-ebay'); ?>
                </div>
                <div style="height:8px;background:rgba(0,0,0,.08);border-radius:99px;overflow:hidden;margin-bottom:10px;">
                    <div style="height:100%;width:<?php echo esc_attr($score_pct); ?>%;background:<?php echo esc_attr($grade_color); ?>;border-radius:99px;transition:width 1.2s ease;"></div>
                </div>
                <!-- Factor checklist -->
                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:4px;">
                    <?php foreach ($quality_checks as $check): ?>
                    <div style="display:flex;align-items:center;gap:6px;font-size:11px;color:<?php echo $check['done'] ? 'var(--lflister-text)' : 'var(--lflister-text-muted)'; ?>;"
                         title="<?php echo esc_attr($check['tip']); ?>">
                        <span class="dashicons dashicons-<?php echo $check['done'] ? 'yes-alt' : 'minus'; ?>"
                              style="font-size:13px;width:13px;height:13px;flex-shrink:0;color:<?php echo $check['done'] ? 'var(--lflister-success)' : 'var(--lflister-text-light)'; ?>;"></span>
                        <?php echo esc_html($check['label']); ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <!-- Next recommended action -->
            <?php if (!empty($incomplete)): $next = reset($incomplete); ?>
            <div style="flex-shrink:0;min-width:180px;background:var(--lflister-white);border-radius:var(--lflister-radius-sm);padding:12px 14px;border:1px solid <?php echo esc_attr($grade_color); ?>33;">
                <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--lflister-text-muted);margin-bottom:6px;"><?php esc_html_e('Next: Improve quality', 'lafactory-lister-for-ebay'); ?></div>
                <div style="font-size:12px;color:var(--lflister-text);font-weight:600;margin-bottom:4px;"><?php echo esc_html($next['label']); ?></div>
                <div style="font-size:11px;color:var(--lflister-text-muted);line-height:1.4;"><?php echo esc_html($next['tip']); ?></div>
            </div>
            <?php elseif ($score_pct >= 90): ?>
            <div style="flex-shrink:0;min-width:180px;background:#ecfdf5;border-radius:var(--lflister-radius-sm);padding:12px 14px;border:1px solid #059669;">
                <div style="font-size:13px;font-weight:700;color:#059669;display:flex;align-items:center;gap:6px;">
                    <span class="dashicons dashicons-awards" style="font-size:16px;width:16px;height:16px;"></span>
                    <?php esc_html_e('Excellent quality!', 'lafactory-lister-for-ebay'); ?>
                </div>
                <div style="font-size:11px;color:#047857;margin-top:4px;"><?php esc_html_e('Every recommended field of this template is filled in.', 'lafactory-lister-for-ebay'); ?></div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <form method="post" id="lflister-template-form">
        <?php wp_nonce_field('lflister_admin_action'); ?>
        <input type="hidden" name="lflister_action" value="save_template">
        <input type="hidden" name="template_id" value="<?php echo (int)($tpl['template_id'] ?? 0); ?>">
        <input type="submit" id="lflister-hidden-submit" value="" style="font-size:1px;line-height:1px;padding:0;border:0;background:transparent;color:transparent;cursor:default;width:1px;height:1px;min-width:1px;min-height:1px;display:inline-block;vertical-align:middle;" tabindex="-1" aria-hidden="true">

        <!-- Two-column layout: form + live preview sidebar -->
        <div style="display:grid;grid-template-columns:1fr 320px;gap:20px;align-items:start;" id="lflister-template-layout">

        <div> <!-- Left: all form cards -->

        <div class="lflister-form-grid" style="margin-top:0;">

            <!-- General Card -->
            <div class="lflister-card lflister-card-collapsible" data-collapsible-id="tpl-general" data-collapsible-default="open">
                <h2><span class="dashicons dashicons-admin-settings"></span><?php esc_html_e('General', 'lafactory-lister-for-ebay'); ?></h2>

                <div class="lflister-form-row">
                    <label class="lflister-form-label" for="name"><?php esc_html_e('Template Name', 'lafactory-lister-for-ebay'); ?> <span class="lflister-required" aria-label="required">*</span></label>
                    <input type="text" id="name" name="name" value="<?php echo esc_attr($tpl['name'] ?? ''); ?>"
                           class="lflister-form-control" required
                           aria-required="true"
                           aria-describedby="hint-name"
                           placeholder="<?php esc_attr_e('e.g. US Electronics Fixed Price', 'lafactory-lister-for-ebay'); ?>">
                    <span class="lflister-form-hint" id="hint-name"><?php esc_html_e('Choose a name that reflects the product type and market, e.g. "CA Clothing - Auction". Used only internally.', 'lafactory-lister-for-ebay'); ?></span>
                </div>

                <div class="lflister-form-row" style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                    <div>
                        <label class="lflister-form-label" for="tpl-status"><?php esc_html_e('Status', 'lafactory-lister-for-ebay'); ?></label>
                        <select id="tpl-status" name="status" class="lflister-form-control">
                            <option value="A" <?php selected($tpl['status'] ?? 'A', 'A'); ?>><?php esc_html_e('Active', 'lafactory-lister-for-ebay'); ?></option>
                            <option value="D" <?php selected($tpl['status'] ?? 'A', 'D'); ?>><?php esc_html_e('Disabled', 'lafactory-lister-for-ebay'); ?></option>
                        </select>
                        <p class="description" style="margin-top:4px;"><?php esc_html_e('Disabled templates skip auto-sync.', 'lafactory-lister-for-ebay'); ?></p>
                    </div>
                    <div>
                        <label class="lflister-form-label" for="site_id"><?php esc_html_e('eBay Site', 'lafactory-lister-for-ebay'); ?></label>
                        <select id="site_id" name="site_id" class="lflister-form-control">
                            <?php foreach ($sites as $site): ?>
                                <option value="<?php echo (int)$site['site_id']; ?>" <?php selected($tpl['site_id'] ?? 0, $site['site_id']); ?>>
                                    <?php echo esc_html($site['site']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <?php
                // eBay account of the template. `templates.account_id` is read on every
                // publish and saved by sanitize_fields(). With account_id=0 and a single
                // connected account, resolve_account_id() uses that account; once a second
                // account is connected it refuses to publish ("Ambiguous eBay account"), so
                // the merchant needs this menu to settle it.
                $lflister_accounts = class_exists('LFLISTER_OAuth') ? LFLISTER_OAuth::get_accounts() : [];
                ?>
                <?php if ($lflister_accounts): ?>
                <div class="lflister-form-row">
                    <label class="lflister-form-label" for="tpl-account-id"><?php esc_html_e('eBay Account', 'lafactory-lister-for-ebay'); ?></label>
                    <?php /* Auto width: at the default grid width the label would wrap just before "Sandbox)", the only word that matters. */ ?>
                    <select id="tpl-account-id" name="account_id" class="lflister-form-control" style="width:auto;max-width:100%">
                        <option value="0" <?php selected((int)($tpl['account_id'] ?? 0), 0); ?>>
                            <?php echo esc_html(LFLISTER_OAuth::default_account_label()); ?>
                        </option>
                        <?php foreach ($lflister_accounts as $lflister_acc): ?>
                            <?php
                            $lflister_who = trim((string)($lflister_acc['seller_id'] ?? '')) ?: trim((string)($lflister_acc['label'] ?? ''));
                            $lflister_sfx = '';
                            if (($lflister_acc['is_default'] ?? 'N') === 'Y') {
                                $lflister_sfx .= ' (' . __('Default', 'lafactory-lister-for-ebay') . ')';
                            }
                            if (($lflister_acc['listing_mode'] ?? 'P') === 'S') {
                                $lflister_sfx .= ' [' . __('Sandbox', 'lafactory-lister-for-ebay') . ']';
                            }
                            ?>
                            <option value="<?php echo (int)$lflister_acc['account_id']; ?>"
                                <?php selected((int)($tpl['account_id'] ?? 0), (int)$lflister_acc['account_id']); ?>>
                                <?php echo esc_html($lflister_who . $lflister_sfx); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description" style="margin-top:4px;">
                        <?php esc_html_e('The eBay seller this template publishes as. With more than one account connected, leaving it on the default is refused at publish time.', 'lafactory-lister-for-ebay'); ?>
                    </p>
                </div>
                <?php endif; ?>

                <div class="lflister-form-row" style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                    <div>
                        <label class="lflister-form-label" for="listing_type"><?php esc_html_e('Listing Type', 'lafactory-lister-for-ebay'); ?></label>
                        <select id="listing_type" name="listing_type" class="lflister-form-control">
                            <option value="FixedPriceItem" <?php selected($tpl['listing_type'] ?? '', 'FixedPriceItem'); ?>><?php esc_html_e('Fixed Price', 'lafactory-lister-for-ebay'); ?></option>
                            <option value="Chinese" <?php selected($tpl['listing_type'] ?? '', 'Chinese'); ?>><?php esc_html_e('Auction (Chinese)', 'lafactory-lister-for-ebay'); ?></option>
                            <!-- Extended ListingType set. -->
                            <option value="ClassifiedAd" <?php selected($tpl['listing_type'] ?? '', 'ClassifiedAd'); ?>><?php esc_html_e('Classified Ad', 'lafactory-lister-for-ebay'); ?></option>
                        </select>
                    </div>
                    <div>
                        <label class="lflister-form-label" for="ebay_duration"><?php esc_html_e('Duration', 'lafactory-lister-for-ebay'); ?></label>
                        <select id="ebay_duration" name="ebay_duration" class="lflister-form-control">
                            <option value="GTC" <?php selected($tpl['ebay_duration'] ?? '', 'GTC'); ?>><?php esc_html_e('Good \'Til Cancelled', 'lafactory-lister-for-ebay'); ?></option>
                            <?php
                            // Full listing duration set (1/3/5/7/10/14/21/30/60/90/120 days).
                            foreach ([1, 3, 5, 7, 10, 14, 21, 30, 60, 90, 120] as $_d):
                                $_val = 'Days_' . $_d;
                            ?>
                            <option value="<?php echo esc_attr($_val); ?>" <?php selected($tpl['ebay_duration'] ?? '', $_val); ?>><?php /* translators: %d: listing duration in days */ echo esc_html(sprintf(_n('%d day', '%d days', $_d, 'lafactory-lister-for-ebay'), $_d)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- Inline listing fields. -->
                    <div>
                        <label class="lflister-form-label" for="excluded_locations"><?php esc_html_e('Excluded ship-to locations', 'lafactory-lister-for-ebay'); ?></label>
                        <input type="text" id="excluded_locations" name="excluded_locations"
                               class="lflister-form-control"
                               value="<?php echo esc_attr($tpl['excluded_locations'] ?? ''); ?>"
                               placeholder="Africa, MiddleEast, RU" />
                        <small style="color:#888;"><?php esc_html_e('Comma-separated eBay region codes.', 'lafactory-lister-for-ebay'); ?></small>
                    </div>
                    <div>
                        <label class="lflister-form-label" for="counter_style"><?php esc_html_e('Hit counter style', 'lafactory-lister-for-ebay'); ?></label>
                        <select id="counter_style" name="counter_style" class="lflister-form-control">
                            <?php foreach (['' => __('Not set', 'lafactory-lister-for-ebay'), 'BasicStyle' => __('Basic', 'lafactory-lister-for-ebay'), 'RetroStyle' => __('Retro', 'lafactory-lister-for-ebay'), 'GreenLED' => __('Green LED', 'lafactory-lister-for-ebay'), 'HiddenStyle' => __('Hidden', 'lafactory-lister-for-ebay'), 'NoHitCounter' => __('No counter', 'lafactory-lister-for-ebay')] as $_cv => $_cl): ?>
                            <option value="<?php echo esc_attr($_cv); ?>" <?php selected($tpl['counter_style'] ?? '', $_cv); ?>><?php echo esc_html($_cl); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- Sales tax / VAT / B2B. -->
                    <div>
                        <label class="lflister-form-label" for="sales_tax_pct"><?php esc_html_e('Sales tax %', 'lafactory-lister-for-ebay'); ?></label>
                        <input type="number" step="0.01" min="0" max="30" id="sales_tax_pct" name="sales_tax_pct"
                               class="lflister-form-control" value="<?php echo esc_attr($tpl['sales_tax_pct'] ?? 0); ?>" />
                    </div>
                    <div>
                        <label class="lflister-form-label" for="vat_pct"><?php esc_html_e('VAT %', 'lafactory-lister-for-ebay'); ?></label>
                        <input type="number" step="0.01" min="0" max="30" id="vat_pct" name="vat_pct"
                               class="lflister-form-control" value="<?php echo esc_attr($tpl['vat_pct'] ?? 0); ?>" />
                    </div>
                    <div>
                        <label class="lflister-form-label">
                            <input type="hidden" name="b2b_listing" value="N">
                            <input type="checkbox" name="b2b_listing" value="Y" <?php checked($tpl['b2b_listing'] ?? 'N', 'Y'); ?> />
                            <?php esc_html_e('B2B business seller listing', 'lafactory-lister-for-ebay'); ?>
                        </label>
                    </div>
                    <!-- EPS upload toggle. -->
                    <div>
                        <label class="lflister-form-label">
                            <input type="hidden" name="use_eps_upload" value="N">
                            <input type="checkbox" name="use_eps_upload" value="Y" <?php checked($tpl['use_eps_upload'] ?? 'N', 'Y'); ?> />
                            <?php esc_html_e('Upload images to eBay Picture Services (EPS)', 'lafactory-lister-for-ebay'); ?>
                        </label>
                        <small style="color:#888;display:block;"><?php esc_html_e('Off = use direct image URLs (cheaper, may fail if your CDN blocks eBay).', 'lafactory-lister-for-ebay'); ?></small>
                    </div>
                </div>

                <!-- CompatibilityList editor (Motors fitment). -->
                <div class="lflister-form-row" style="margin-top:18px;">
                    <label class="lflister-form-label">
                        <?php esc_html_e('Compatibility list (Motors fitment)', 'lafactory-lister-for-ebay'); ?>
                    </label>
                    <small style="color:#888;display:block;margin-bottom:8px;">
                        <?php esc_html_e('One row per vehicle. Applied to Parts & Accessories categories only. Fields left blank are skipped.', 'lafactory-lister-for-ebay'); ?>
                    </small>
                    <?php
                    $compat_rows = [];
                    if (!empty($tpl['compatibility_list'])) {
                        $decoded = is_array($tpl['compatibility_list']) ? $tpl['compatibility_list'] : json_decode((string)$tpl['compatibility_list'], true);
                        if (is_array($decoded)) $compat_rows = $decoded;
                    }
                    if (empty($compat_rows)) $compat_rows = [['Year'=>'','Make'=>'','Model'=>'','Trim'=>'','Engine'=>'']];
                    ?>
                    <table id="lflister-compat-table" class="widefat" style="max-width:920px;">
                        <thead>
                            <tr>
                                <th><?php esc_html_e('Year', 'lafactory-lister-for-ebay'); ?></th>
                                <th><?php esc_html_e('Make', 'lafactory-lister-for-ebay'); ?></th>
                                <th><?php esc_html_e('Model', 'lafactory-lister-for-ebay'); ?></th>
                                <th><?php esc_html_e('Trim', 'lafactory-lister-for-ebay'); ?></th>
                                <th><?php esc_html_e('Engine', 'lafactory-lister-for-ebay'); ?></th>
                                <th style="width:30px;"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($compat_rows as $i => $row): ?>
                            <tr class="lflister-compat-row">
                                <td><input type="text" name="compatibility_list[<?php echo (int)$i; ?>][Year]" value="<?php echo esc_attr($row['Year'] ?? ''); ?>" style="width:100%;" /></td>
                                <td><input type="text" name="compatibility_list[<?php echo (int)$i; ?>][Make]" value="<?php echo esc_attr($row['Make'] ?? ''); ?>" style="width:100%;" /></td>
                                <td><input type="text" name="compatibility_list[<?php echo (int)$i; ?>][Model]" value="<?php echo esc_attr($row['Model'] ?? ''); ?>" style="width:100%;" /></td>
                                <td><input type="text" name="compatibility_list[<?php echo (int)$i; ?>][Trim]" value="<?php echo esc_attr($row['Trim'] ?? ''); ?>" style="width:100%;" /></td>
                                <td><input type="text" name="compatibility_list[<?php echo (int)$i; ?>][Engine]" value="<?php echo esc_attr($row['Engine'] ?? ''); ?>" style="width:100%;" /></td>
                                <td><button type="button" class="button-link lflister-compat-del" style="color:#b32d2e;">&times;</button></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <button type="button" id="lflister-compat-add" class="button" style="margin-top:6px;">
                        + <?php esc_html_e('Add row', 'lafactory-lister-for-ebay'); ?>
                    </button>
                    <?php lflister_view_script('template-edit-1'); ?>
                </div>

                <div class="lflister-form-row">
                    <label class="lflister-form-label" for="condition_id"><?php esc_html_e('Condition', 'lafactory-lister-for-ebay'); ?> <span class="lflister-required" aria-label="required">*</span></label>
                    <select id="condition_id" name="condition_id" class="lflister-form-control" required aria-required="true">
                        <option value="1000" <?php selected($tpl['condition_id'] ?? 0, 1000); ?>><?php esc_html_e('New', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="1500" <?php selected($tpl['condition_id'] ?? 0, 1500); ?>><?php esc_html_e('New other', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="2000" <?php selected($tpl['condition_id'] ?? 0, 2000); ?>><?php esc_html_e('Certified refurbished', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="2500" <?php selected($tpl['condition_id'] ?? 0, 2500); ?>><?php esc_html_e('Seller refurbished', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="3000" <?php selected($tpl['condition_id'] ?? 0, 3000); ?>><?php esc_html_e('Used', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="7000" <?php selected($tpl['condition_id'] ?? 0, 7000); ?>><?php esc_html_e('For parts', 'lafactory-lister-for-ebay'); ?></option>
                    </select>
                </div>
            </div>

            <!-- Category strategy. Automapping assigns a category to every
                 product, so a template offers two choices: keep the category
                 already mapped to each product (auto), or force one (manual).
                 In auto mode the export falls back to
                 LFLISTER_Categories::get_mapped_category for each product, which
                 scales to 10k+ products because the WooCommerce categories are
                 mapped once, not per product. -->
            <div class="lflister-card lflister-card-collapsible" data-collapsible-id="tpl-category-mode" data-collapsible-default="open">
                <h2><span class="dashicons dashicons-yes-alt"></span><?php esc_html_e('Category strategy', 'lafactory-lister-for-ebay'); ?></h2>
                <div class="lflister-form-row">
                    <?php
                    // With no mapping at all for the marketplace, the mapping
                    // mode could only refuse every product: the forced
                    // category is offered first.
                    $is_manual = !empty($tpl['category']) || !LFLISTER_Categories::has_mappings((int)($tpl['site_id'] ?? 0));
                    ?>
                    <label style="display:block;padding:10px 12px;border:1px solid var(--lflister-border-light);border-radius:8px;margin-bottom:8px;cursor:pointer;">
                        <input type="radio" name="_lflister_category_mode" value="auto" id="lflister-cat-mode-auto" <?php checked(!$is_manual); ?> style="margin-right:8px;">
                        <strong><?php esc_html_e('Use the WooCommerce category mapping', 'lafactory-lister-for-ebay'); ?></strong>
                        <span style="display:block;margin-left:24px;font-size:11px;color:var(--lflister-text-muted);">
                            <?php esc_html_e("Each product publishes to the eBay category mapped to its WooCommerce category for this marketplace. The mapping is imported as a CSV with Tools > Developer > Import category map CSV and listed on the Category map screen; a product whose categories are not mapped is refused before anything is sent to eBay.", 'lafactory-lister-for-ebay'); ?>
                        </span>
                    </label>
                    <label style="display:block;padding:10px 12px;border:1px solid var(--lflister-border-light);border-radius:8px;cursor:pointer;">
                        <input type="radio" name="_lflister_category_mode" value="manual" id="lflister-cat-mode-manual" <?php checked($is_manual); ?> style="margin-right:8px;">
                        <strong><?php esc_html_e('Force one eBay category for ALL products in this template', 'lafactory-lister-for-ebay'); ?></strong>
                        <span style="display:block;margin-left:24px;font-size:11px;color:var(--lflister-text-muted);">
                            <?php esc_html_e("Useful when this template targets a single eBay leaf (e.g. a Storefront category). Overrides the WooCommerce category mapping for every product assigned here.", 'lafactory-lister-for-ebay'); ?>
                        </span>
                    </label>
                </div>
            </div>

            <!-- Category Card -->
            <div id="lflister-cat-manual-block" class="lflister-card lflister-card-collapsible" data-collapsible-id="tpl-category" data-collapsible-default="open"<?php echo $is_manual ? '' : ' style="display:none"'; ?>>
                <h2><span class="dashicons dashicons-category"></span><?php esc_html_e('Category', 'lafactory-lister-for-ebay'); ?></h2>

                <div class="lflister-form-row">
                    <label class="lflister-form-label" for="lflister-cat-search"><?php esc_html_e('eBay Category', 'lafactory-lister-for-ebay'); ?></label>
                    <input type="hidden" id="category" name="category" value="<?php echo (int)($tpl['category'] ?? 0); ?>">
                    <?php /* One column for every control of the row: .lflister-form-row is a flex row, and siblings would squeeze the search field. */ ?>
                    <div style="flex:1;min-width:0;">
                    <?php
                    // A fresh install has no local category tree: the search
                    // could only answer "No categories found". Say why, and
                    // offer the download right here.
                    $lflister_tree_site = (int)($tpl['site_id'] ?? 0);
                    if (LFLISTER_Categories::count($lflister_tree_site) === 0) : ?>
                    <div class="lflister-cat-tree-missing" style="margin-bottom:8px;padding:10px 12px;border:1px solid var(--lflister-border-light);border-radius:8px;font-size:12px;color:var(--lflister-text-muted);">
                        <span class="lflister-cat-tree-missing-text"><?php esc_html_e('The eBay category list of this marketplace is not downloaded yet, so the search cannot find anything.', 'lafactory-lister-for-ebay'); ?></span>
                        <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-cat-tree-download" style="margin-left:8px;"><?php esc_html_e('Download categories', 'lafactory-lister-for-ebay'); ?></button>
                    </div>
                    <?php endif; ?>
                    <div style="display:flex;gap:8px;align-items:flex-start;">
                        <div class="lflister-category-search" style="position:relative;flex:1;">
                            <input type="text" id="lflister-cat-search" class="lflister-form-control"
                                   placeholder="<?php esc_attr_e('Search eBay categories...', 'lafactory-lister-for-ebay'); ?>">
                            <div id="lflister-cat-results" class="lflister-dropdown-results" style="position:absolute;z-index:100;width:100%;"></div>
                        </div>
                        <!-- Category Browser button -->
                        <button type="button" id="lflister-cat-browser-btn" class="lflister-btn lflister-btn-ghost lflister-btn-sm" style="white-space:nowrap;flex-shrink:0;">
                            <span class="dashicons dashicons-networking" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                            <?php esc_html_e('Browse', 'lafactory-lister-for-ebay'); ?>
                        </button>
                    </div>
                    <!-- Breadcrumb path display -->
                    <div id="lflister-cat-path" style="margin-top:8px;font-size:12px;color:var(--lflister-text-muted);display:flex;align-items:center;gap:4px;flex-wrap:wrap;">
                        <?php echo (int)($tpl['category'] ?? 0) ? '<span class="dashicons dashicons-category" style="font-size:12px;width:12px;height:12px;color:var(--lflister-primary);"></span><span>' . esc_html__('Category ID: ', 'lafactory-lister-for-ebay') . (int)$tpl['category'] . '</span>' : ''; ?>
                    </div>
                    <span class="lflister-form-hint"><?php esc_html_e('eBay requires a leaf (final) category, not a top-level one. A wrong category causes listing rejection. Use Browse to drill down to the most specific sub-category.', 'lafactory-lister-for-ebay'); ?></span>
                    <!-- Recent categories -->
                    <div id="lflister-recent-cats" style="margin-top:8px;display:none;">
                        <div style="font-size:11px;font-weight:600;color:var(--lflister-text-muted);text-transform:uppercase;letter-spacing:.4px;margin-bottom:5px;"><?php esc_html_e('Recent categories', 'lafactory-lister-for-ebay'); ?></div>
                        <div id="lflister-recent-cats-list" style="display:flex;gap:6px;flex-wrap:wrap;"></div>
                    </div>
                    </div>
                </div>
            </div>

            <!-- Category Browser Modal -->
            <div id="lflister-cat-modal" style="display:none;position:fixed;inset:0;z-index:100001;background:rgba(15,23,42,.6);backdrop-filter:blur(4px);align-items:center;justify-content:center;padding:20px;">
                <div style="background:var(--lflister-white,#fff);border-radius:16px;width:100%;max-width:600px;max-height:80vh;display:flex;flex-direction:column;box-shadow:0 20px 60px rgba(0,0,0,.25);overflow:hidden;">
                    <!-- Modal header -->
                    <div style="padding:20px 24px 16px;border-bottom:1px solid var(--lflister-border);display:flex;align-items:center;justify-content:space-between;flex-shrink:0;">
                        <div>
                            <div style="font-size:16px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('Category Browser', 'lafactory-lister-for-ebay'); ?></div>
                            <div style="font-size:12px;color:var(--lflister-text-muted);margin-top:2px;" id="lflister-modal-breadcrumb"><?php esc_html_e('Search or browse eBay categories', 'lafactory-lister-for-ebay'); ?></div>
                        </div>
                        <button type="button" id="lflister-cat-modal-close" style="background:none;border:none;cursor:pointer;color:var(--lflister-text-muted);padding:6px;border-radius:8px;line-height:1;font-size:20px;">&times;</button>
                    </div>
                    <!-- Modal search -->
                    <div style="padding:14px 24px;border-bottom:1px solid var(--lflister-border-light);flex-shrink:0;">
                        <div class="lflister-search-box" style="width:100%;">
                            <input type="text" id="lflister-modal-search" placeholder="<?php esc_attr_e('Search categories...', 'lafactory-lister-for-ebay'); ?>" style="width:100%;">
                            <button type="button"><span class="dashicons dashicons-search" style="font-size:14px;width:14px;height:14px;"></span></button>
                        </div>
                    </div>
                    <!-- Modal results -->
                    <div id="lflister-modal-results" style="flex:1;overflow-y:auto;padding:12px 24px;">
                        <div style="text-align:center;padding:30px;color:var(--lflister-text-muted);font-size:13px;">
                            <span class="dashicons dashicons-search" style="font-size:24px;width:24px;height:24px;display:block;margin:0 auto 8px;opacity:.3;"></span>
                            <?php esc_html_e('Type at least 2 characters to search categories', 'lafactory-lister-for-ebay'); ?>
                        </div>
                    </div>
                    <!-- Modal footer -->
                    <div style="padding:14px 24px;border-top:1px solid var(--lflister-border);flex-shrink:0;display:flex;align-items:center;justify-content:space-between;gap:12px;">
                        <div id="lflister-modal-selected-path" style="font-size:12px;color:var(--lflister-text-muted);flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                            <?php esc_html_e('No category selected', 'lafactory-lister-for-ebay'); ?>
                        </div>
                        <div style="display:flex;gap:8px;flex-shrink:0;">
                            <button type="button" id="lflister-cat-modal-cancel" class="lflister-btn lflister-btn-ghost lflister-btn-sm"><?php esc_html_e('Cancel', 'lafactory-lister-for-ebay'); ?></button>
                            <button type="button" id="lflister-cat-modal-confirm" class="lflister-btn lflister-btn-primary lflister-btn-sm" disabled><?php esc_html_e('Select Category', 'lafactory-lister-for-ebay'); ?></button>
                        </div>
                    </div>
                </div>
            </div>
            <?php lflister_view_script('template-edit-2', [
    'v0' => lflister_js_text(__('No category selected', 'lafactory-lister-for-ebay')),
    'v1' => lflister_js_text(__('Recent Categories', 'lafactory-lister-for-ebay')),
    'v2' => lflister_js_text(__('Type at least 2 characters to search categories', 'lafactory-lister-for-ebay')),
    'v3' => lflister_js_text(__('Searching...', 'lafactory-lister-for-ebay')),
    'v4' => lflister_js_text(__('No categories found.', 'lafactory-lister-for-ebay')),
    'v5' => __('The search failed. Check your connection and try again.', 'lafactory-lister-for-ebay'),
]); ?>

            <!-- Pricing Card -->
            <div class="lflister-card lflister-card-collapsible" data-collapsible-id="tpl-pricing" data-collapsible-default="open">
                <h2>
                    <span class="dashicons dashicons-money-alt"></span>
                    <?php esc_html_e('Pricing', 'lafactory-lister-for-ebay'); ?>
                    <span class="lflister-tooltip-wrap" style="margin-left:6px;">
                        <span class="lflister-tooltip-icon">?</span>
                        <span class="lflister-tooltip-text"><?php esc_html_e('eBay price = WooCommerce price + markup. Rounding is applied after markup calculation.', 'lafactory-lister-for-ebay'); ?></span>
                    </span>
                </h2>

                <div class="lflister-form-row">
                    <label class="lflister-form-label"><?php esc_html_e('Currency', 'lafactory-lister-for-ebay'); ?></label>
                    <select name="currency" class="lflister-form-control">
                        <option value=""><?php esc_html_e('Auto (from site)', 'lafactory-lister-for-ebay'); ?></option>
                        <?php foreach (LFLISTER_Settings::currencies() as $c): ?>
                            <option value="<?php echo esc_attr($c); ?>" <?php selected($tpl['currency'] ?? '', $c); ?>><?php echo esc_html($c); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="lflister-form-row">
                    <label class="lflister-form-label"><?php esc_html_e('Price Markup', 'lafactory-lister-for-ebay'); ?></label>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <select name="price_markup_type" class="lflister-form-control" style="width:100px;">
                            <option value="none" <?php selected($tpl['price_markup_type'] ?? '', 'none'); ?>><?php esc_html_e('None', 'lafactory-lister-for-ebay'); ?></option>
                            <option value="percent" <?php selected($tpl['price_markup_type'] ?? '', 'percent'); ?>>%</option>
                            <option value="fixed" <?php selected($tpl['price_markup_type'] ?? '', 'fixed'); ?>><?php esc_html_e('Fixed', 'lafactory-lister-for-ebay'); ?></option>
                        </select>
                        <input type="number" name="price_markup_value" value="<?php echo esc_attr($tpl['price_markup_value'] ?? 0); ?>"
                               step="0.01" class="lflister-form-control" style="width:90px;">
                    </div>
                    <span class="lflister-form-hint"><?php esc_html_e('Enter 15 for +15% over the WooCommerce price. Fixed adds the exact amount in the store currency. Set the markup from your own eBay fee report so that it covers your fees.', 'lafactory-lister-for-ebay'); ?></span>
                </div>

                <div class="lflister-form-row">
                    <label class="lflister-form-label"><?php esc_html_e('Price Rounding', 'lafactory-lister-for-ebay'); ?></label>
                    <select name="price_rounding" class="lflister-form-control">
                        <option value="none" <?php selected($tpl['price_rounding'] ?? 'none', 'none'); ?>><?php esc_html_e('None', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="up_99" <?php selected($tpl['price_rounding'] ?? '', 'up_99'); ?>>X.99</option>
                        <option value="up_cent" <?php selected($tpl['price_rounding'] ?? '', 'up_cent'); ?>><?php esc_html_e('Round up (cent)', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="floor" <?php selected($tpl['price_rounding'] ?? '', 'floor'); ?>><?php esc_html_e('Floor', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="ceil" <?php selected($tpl['price_rounding'] ?? '', 'ceil'); ?>><?php esc_html_e('Ceil', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="nearest" <?php selected($tpl['price_rounding'] ?? '', 'nearest'); ?>><?php esc_html_e('Nearest', 'lafactory-lister-for-ebay'); ?></option>
                    </select>
                    <span class="lflister-form-hint"><?php esc_html_e('X.99 keeps the whole amount and ends the price in .99 (e.g. 21.49 becomes 21.99). Applied after markup.', 'lafactory-lister-for-ebay'); ?></span>
                </div>

                <?php /* Changing the markup above only affects future
                         publications, unless this setting realigns the listings
                         already online. The hidden field is what makes it
                         possible to UNTICK it (an unticked checkbox is not
                         posted). */ ?>
                <?php /* The synchronisation switches let a template leave the
                         loop; otherwise sync_all_inventory() would push the
                         quantity of ALL active listings.

                         The hierarchy is visible: "Automatic sync" is the master,
                         the three channels are indented under it behind a rule and
                         greyed out when it is unticked.

                         No `disabled` on the three boxes: a disabled input is not
                         posted, but the hidden field facing it always is, so
                         saving a template whose master is unticked would write N
                         on all three and SILENTLY ERASE the merchant's choices. */ ?>
                <div class="lflister-form-row">
                    <label class="lflister-form-label"><?php esc_html_e('Automatic sync', 'lafactory-lister-for-ebay'); ?></label>
                    <div>
                        <input type="hidden" name="sync_enabled" value="N">
                        <label>
                            <input type="checkbox" name="sync_enabled" value="Y" id="lflister-sync-enabled"
                                   <?php checked(($tpl['sync_enabled'] ?? 'Y') !== 'N'); ?>>
                            <?php esc_html_e('Keep this template in the automatic sync', 'lafactory-lister-for-ebay'); ?>
                        </label>
                        <span class="lflister-form-hint"><?php esc_html_e('Governs the three options below: what the scheduled sync is allowed to push from WooCommerce to eBay. Your manual actions (Publish, Revise, Sync buttons, WP-CLI) are never blocked by it, and the inbound status refresh keeps running so listing states stay true.', 'lafactory-lister-for-ebay'); ?></span>
                    </div>
                </div>

                <div class="lflister-form-row" id="lflister-sync-options" style="margin-left:20px;border-left:3px solid var(--lflister-border,#d9d9d9);padding-left:14px;">
                    <label class="lflister-form-label"><?php esc_html_e('Sync options', 'lafactory-lister-for-ebay'); ?></label>
                    <div>
                        <p id="lflister-sync-master-off" style="margin:0 0 8px;color:var(--lflister-danger,#b32d2e);font-size:12px;<?php echo (($tpl['sync_enabled'] ?? 'Y') !== 'N') ? 'display:none;' : ''; ?>">
                            <?php esc_html_e('Automatic sync is off for this template: none of the three below is pushed automatically.', 'lafactory-lister-for-ebay'); ?>
                        </p>
                        <input type="hidden" name="sync_price" value="N">
                        <label style="display:block;margin-bottom:4px;">
                            <input type="checkbox" name="sync_price" value="Y"
                                   <?php checked(($tpl['sync_price'] ?? 'Y') !== 'N'); ?>>
                            <?php esc_html_e('Price - push the price to listings that are already live', 'lafactory-lister-for-ebay'); ?>
                        </label>
                        <input type="hidden" name="sync_stock" value="N">
                        <label style="display:block;margin-bottom:4px;">
                            <input type="checkbox" name="sync_stock" value="Y"
                                   <?php checked(($tpl['sync_stock'] ?? 'Y') !== 'N'); ?>>
                            <?php esc_html_e('Quantity - push the WooCommerce stock to live listings', 'lafactory-lister-for-ebay'); ?>
                        </label>
                        <input type="hidden" name="sync_title" value="N">
                        <label style="display:block;">
                            <input type="checkbox" name="sync_title" value="Y"
                                   <?php checked(($tpl['sync_title'] ?? 'N') === 'Y'); ?>>
                            <?php esc_html_e('Title - realign the eBay title on the WooCommerce product name', 'lafactory-lister-for-ebay'); ?>
                        </label>
                        <span class="lflister-form-hint"><?php esc_html_e('When the markup or the WooCommerce price changes, listings already published are repriced on eBay at the next sync. Leave a box off to freeze that field on live listings.', 'lafactory-lister-for-ebay'); ?></span>
                    </div>
                </div>

                <?php lflister_view_script('template-edit-3'); ?>

                <div class="lflister-form-row">
                    <label class="lflister-form-label"><?php esc_html_e('Price Preview', 'lafactory-lister-for-ebay'); ?></label>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <input type="number" id="lflister-sample-wc-price" min="0" step="0.01" value="10"
                               style="width:90px;" class="lflister-form-control" placeholder="<?php esc_attr_e('Test price', 'lafactory-lister-for-ebay'); ?>">
                        <span style="font-size:12px;color:var(--lflister-text-muted);"><?php esc_html_e('WC price', 'lafactory-lister-for-ebay'); ?></span>
                    </div>
                    <div id="lflister-price-preview" style="margin-top:8px;padding:10px;background:#f0fdf4;border:1px solid #86efac;border-radius:6px;font-size:13px;color:#14532d;display:none;">
                        <strong><?php esc_html_e('Preview:', 'lafactory-lister-for-ebay'); ?></strong>
                        <?php esc_html_e('WooCommerce price:', 'lafactory-lister-for-ebay'); ?> <span id="lflister-base-price">10.00</span> &rarr;
                        <?php esc_html_e('eBay price:', 'lafactory-lister-for-ebay'); ?> <strong id="lflister-calc-price" style="color:#15803d;">10.00</strong>
                    </div>
                    <!-- Pricing intelligence tip -->
                    <div style="margin-top:10px;padding:10px 14px;background:var(--lflister-info-bg,#eff6ff);border-radius:var(--lflister-radius-sm);border:1px solid var(--lflister-info-border,#bfdbfe);display:flex;align-items:flex-start;gap:10px;">
                        <span class="dashicons dashicons-lightbulb" style="font-size:16px;width:16px;height:16px;color:var(--lflister-info,#0284c7);flex-shrink:0;margin-top:1px;"></span>
                        <div>
                            <div style="font-size:11px;font-weight:700;color:var(--lflister-info,#0284c7);margin-bottom:3px;"><?php esc_html_e('Pricing Tip', 'lafactory-lister-for-ebay'); ?></div>
                            <div style="font-size:11px;color:var(--lflister-text-muted);line-height:1.5;">
                                <?php esc_html_e('eBay fees depend on the category, your seller level and the marketplace. Read your own fee report in Seller Hub before choosing a markup.', 'lafactory-lister-for-ebay'); ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="lflister-form-row">
                    <label class="lflister-form-label"><?php esc_html_e('Title Prefix', 'lafactory-lister-for-ebay'); ?></label>
                    <input type="text" name="title_prefix" id="lflister-title-prefix" value="<?php echo esc_attr($tpl['title_prefix'] ?? ''); ?>"
                           maxlength="40" class="lflister-form-control"
                           placeholder="<?php esc_attr_e('Added before title (max 40 chars)', 'lafactory-lister-for-ebay'); ?>">
                    <span class="lflister-char-counter" data-max="40">0/40</span>
                    <span class="lflister-form-hint"><?php esc_html_e('Prepended to the WooCommerce product title on eBay. Use keywords buyers search for, e.g. "NEW Sealed".', 'lafactory-lister-for-ebay'); ?></span>
                </div>

                <div class="lflister-form-row">
                    <label class="lflister-form-label"><?php esc_html_e('Title Suffix', 'lafactory-lister-for-ebay'); ?></label>
                    <input type="text" name="title_suffix" id="lflister-title-suffix" value="<?php echo esc_attr($tpl['title_suffix'] ?? ''); ?>"
                           maxlength="40" class="lflister-form-control"
                           placeholder="<?php esc_attr_e('Added after title (max 40 chars)', 'lafactory-lister-for-ebay'); ?>">
                    <span class="lflister-char-counter" data-max="40">0/40</span>
                    <span class="lflister-form-hint"><?php esc_html_e('Appended after the product title on eBay. Useful for condition or shipping keywords, e.g. "Fast Ship".', 'lafactory-lister-for-ebay'); ?></span>
                </div>

                <!-- Live title preview -->
                <div class="lflister-title-preview-wrap" id="lflister-title-preview-wrap" style="display:none">
                    <div class="lflister-form-hint">
                        <strong><?php esc_html_e('Live preview:', 'lafactory-lister-for-ebay'); ?></strong>
                        <span id="lflister-title-preview" class="lflister-code-inline"></span>
                        <span id="lflister-title-preview-len" style="margin-left:6px;font-size:11px;"></span>
                    </div>
                </div>
                <?php lflister_view_script('template-edit-4', [
                    'sample'  => __('Blue Wireless Headphones', 'lafactory-lister-for-ebay'),
                    'empty'   => __('(empty)', 'lafactory-lister-for-ebay'),
                    /* translators: %d: number of characters of the title */
                    'count'   => __('%d/80 characters', 'lafactory-lister-for-ebay'),
                    /* translators: %d: number of characters of the title */
                    'tooLong' => __('%d/80 characters, too long for eBay', 'lafactory-lister-for-ebay'),
                ]); ?>

            </div>

            <!-- Shipping Card -->
            <div class="lflister-card lflister-card-collapsible" data-collapsible-id="tpl-shipping" data-collapsible-default="open">
                <h2><span class="dashicons dashicons-car"></span><?php esc_html_e('Shipping', 'lafactory-lister-for-ebay'); ?></h2>

                <div class="lflister-form-row" style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                    <div>
                        <label class="lflister-form-label"><?php esc_html_e('Shipping Cost', 'lafactory-lister-for-ebay'); ?></label>
                        <input type="number" name="shipping_cost" value="<?php echo esc_attr($tpl['shipping_cost'] ?? 0); ?>"
                               step="0.01" class="lflister-form-control">
                        <span class="lflister-form-hint"><?php esc_html_e('Enter 0 and enable Free Shipping below to offer free delivery. Overridden if Business Policies are enabled.', 'lafactory-lister-for-ebay'); ?></span>
                    </div>
                    <div>
                        <label class="lflister-form-label"><?php esc_html_e('Dispatch Days', 'lafactory-lister-for-ebay'); ?> <span class="lflister-required" aria-label="required">*</span></label>
                        <input type="number" name="dispatch_days" value="<?php echo esc_attr($tpl['dispatch_days'] ?? 1); ?>"
                               min="0" max="30" class="lflister-form-control" required aria-required="true">
                        <span class="lflister-form-hint"><?php esc_html_e('Business days to ship after payment. Lower values improve search ranking.', 'lafactory-lister-for-ebay'); ?></span>
                    </div>
                </div>

                <?php
                // The domestic service the listing ships with when Business
                // Policies are off. Offered from the marketplace's cached
                // services; typed as an eBay code when the cache is empty.
                $lflister_ship_site     = (int)($tpl['site_id'] ?? LFLISTER_Settings::get('site_id', 0));
                $lflister_ship_services = LFLISTER_Shipping::get_services($lflister_ship_site, 'Flat', false);
                $lflister_ship_current  = trim((string)strtok((string)($tpl['shippings'] ?? ''), ','));
                $lflister_ship_codes    = array_column($lflister_ship_services, 'service_id');
                ?>
                <div class="lflister-form-row">
                    <label class="lflister-form-label" for="lflister_shippings"><?php esc_html_e('Shipping Service', 'lafactory-lister-for-ebay'); ?></label>
                    <?php if ($lflister_ship_services): ?>
                        <select id="lflister_shippings" name="shippings" class="lflister-form-control">
                            <option value=""><?php esc_html_e('- Select a shipping service -', 'lafactory-lister-for-ebay'); ?></option>
                            <?php if ($lflister_ship_current !== '' && !in_array($lflister_ship_current, $lflister_ship_codes, true)): ?>
                                <option value="<?php echo esc_attr($lflister_ship_current); ?>" selected><?php echo esc_html($lflister_ship_current); ?></option>
                            <?php endif; ?>
                            <?php foreach ($lflister_ship_services as $lflister_svc): ?>
                                <option value="<?php echo esc_attr($lflister_svc['service_id']); ?>" <?php selected($lflister_ship_current, $lflister_svc['service_id']); ?>>
                                    <?php echo esc_html($lflister_svc['description'] . ' (' . $lflister_svc['service_id'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="text" id="lflister_shippings" name="shippings" value="<?php echo esc_attr($lflister_ship_current); ?>"
                               class="lflister-form-control" placeholder="<?php esc_attr_e('e.g. USPSPriority', 'lafactory-lister-for-ebay'); ?>">
                    <?php endif; ?>
                    <span class="lflister-form-hint"><?php esc_html_e('The eBay shipping service of the listing when Business Policies are off. The list holds the services of this marketplace imported with Tools > Developer > Sync eBay reference data; without it, type the eBay service code.', 'lafactory-lister-for-ebay'); ?></span>
                </div>

                <div class="lflister-form-row">
                    <label class="lflister-form-label"><?php esc_html_e('Postal Code', 'lafactory-lister-for-ebay'); ?> <span class="lflister-required" aria-label="required">*</span></label>
                    <input type="text" name="postal_code" value="<?php echo esc_attr($tpl['postal_code'] ?? ''); ?>"
                           class="lflister-form-control" placeholder="<?php esc_attr_e('e.g. 90210', 'lafactory-lister-for-ebay'); ?>" required aria-required="true">
                </div>

                <div class="lflister-form-row">
                    <div style="display:flex;align-items:center;justify-content:space-between;">
                        <div>
                            <div style="font-size:13px;font-weight:500;"><?php esc_html_e('Free Shipping', 'lafactory-lister-for-ebay'); ?></div>
                            <div style="font-size:12px;color:var(--lflister-text-muted);"><?php esc_html_e('Override cost with free shipping', 'lafactory-lister-for-ebay'); ?></div>
                        </div>
                        <label class="lflister-toggle">
                            <input type="hidden" name="free_shipping" value="N">
                            <input type="checkbox" name="free_shipping" value="Y" <?php checked($tpl['free_shipping'] ?? 'N', 'Y'); ?>>
                            <span class="lflister-toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="lflister-form-row">
                    <div style="display:flex;align-items:center;justify-content:space-between;">
                        <div>
                            <div style="font-size:13px;font-weight:500;"><?php esc_html_e('Use Business Policies', 'lafactory-lister-for-ebay'); ?></div>
                            <div style="font-size:12px;color:var(--lflister-text-muted);"><?php esc_html_e('Apply eBay fulfillment/payment/return policies', 'lafactory-lister-for-ebay'); ?></div>
                        </div>
                        <label class="lflister-toggle">
                            <input type="hidden" name="use_business_policies" value="N">
                            <input type="checkbox" id="lflister_use_business_policies" name="use_business_policies" value="Y" <?php checked($tpl['use_business_policies'] ?? 'N', 'Y'); ?>>
                            <span class="lflister-toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <?php
                /*
                 * The 3 menus that make "Use Business Policies" usable: without
                 * them a template in Business Policies mode would go out to eBay
                 * with profiles at 0, which the API refuses. The options are the
                 * policies of the TEMPLATE's account, and a saved identifier can
                 * never fall back to 0 (cf. LFLISTER_Policies::options_for_template).
                 */
                $lflister_pol      = LFLISTER_Policies::options_for_template($tpl);
                $lflister_pol_bind = [
                    'shipping' => ['shipping_profile_id', __('Shipping Profile', 'lafactory-lister-for-ebay')],
                    'return'   => ['return_profile_id',   __('Return Profile', 'lafactory-lister-for-ebay')],
                    'payment'  => ['payment_profile_id',  __('Payment Profile', 'lafactory-lister-for-ebay')],
                ];
                ?>
                <div id="lflister_biz_policy_fields"
                     style="<?php echo (($tpl['use_business_policies'] ?? 'N') === 'Y') ? '' : 'display:none;'; ?>margin-top:8px;padding:14px;border:1px solid var(--lflister-border-light);border-radius:6px;">
                    <?php if (in_array($lflister_pol['state'], ['no_account', 'token_expired', 'error'], true)): ?>
                        <p style="font-size:12px;color:var(--lflister-text-muted);margin:0 0 12px;">
                            <?php esc_html_e('eBay did not return the policy list for this template account. Any profile already saved is kept below and will not be cleared on save.', 'lafactory-lister-for-ebay'); ?>
                        </p>
                    <?php endif; ?>
                    <?php foreach ($lflister_pol_bind as $lflister_kind => list($lflister_field, $lflister_label)):
                        $lflister_stored = trim((string)($tpl[$lflister_field] ?? '')); ?>
                        <div style="margin-bottom:12px;">
                            <label class="lflister-form-label" style="display:block;margin-bottom:4px;"
                                   for="lflister_<?php echo esc_attr($lflister_field); ?>"><?php echo esc_html($lflister_label); ?></label>
                            <select id="lflister_<?php echo esc_attr($lflister_field); ?>" name="<?php echo esc_attr($lflister_field); ?>"
                                    class="lflister-form-control" style="width:100%;max-width:520px;">
                                <option value="0"><?php esc_html_e('- Select a profile -', 'lafactory-lister-for-ebay'); ?></option>
                                <?php foreach ($lflister_pol[$lflister_kind] as $lflister_opt): ?>
                                    <option value="<?php echo esc_attr($lflister_opt['id']); ?>" <?php selected($lflister_stored, $lflister_opt['id']); ?>>
                                        <?php echo esc_html($lflister_opt['label']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endforeach; ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-policies')); ?>" style="font-size:12px;">
                        <?php esc_html_e('Manage eBay Policies', 'lafactory-lister-for-ebay'); ?> &rarr;
                    </a>
                </div>
                <?php lflister_view_script('template-edit-5'); ?>
            </div>

            <!-- Options Card -->
            <div class="lflister-card lflister-card-collapsible" data-collapsible-id="tpl-options" data-collapsible-default="closed">
                <h2><span class="dashicons dashicons-admin-generic"></span><?php esc_html_e('Options', 'lafactory-lister-for-ebay'); ?></h2>

                <div class="lflister-form-row">
                    <div style="display:flex;align-items:center;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--lflister-border-light);">
                        <div>
                            <div style="font-size:13px;font-weight:500;"><?php esc_html_e('Best Offer', 'lafactory-lister-for-ebay'); ?></div>
                            <div style="font-size:12px;color:var(--lflister-text-muted);"><?php esc_html_e('Allow buyers to submit offers', 'lafactory-lister-for-ebay'); ?></div>
                        </div>
                        <label class="lflister-toggle">
                            <input type="hidden" name="enable_best_offer" value="N">
                            <input type="checkbox" name="enable_best_offer" value="Y" <?php checked($tpl['enable_best_offer'] ?? 'N', 'Y'); ?>>
                            <span class="lflister-toggle-slider"></span>
                        </label>
                    </div>
                    <div style="display:flex;align-items:center;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--lflister-border-light);">
                        <div>
                            <div style="font-size:13px;font-weight:500;"><?php esc_html_e('Use Variations', 'lafactory-lister-for-ebay'); ?></div>
                            <div style="font-size:12px;color:var(--lflister-text-muted);"><?php esc_html_e('For variable WooCommerce products', 'lafactory-lister-for-ebay'); ?></div>
                        </div>
                        <label class="lflister-toggle">
                            <input type="hidden" name="use_variations" value="N">
                            <input type="checkbox" name="use_variations" value="Y" <?php checked($tpl['use_variations'] ?? 'N', 'Y'); ?>>
                            <span class="lflister-toggle-slider"></span>
                        </label>
                    </div>
                    <div style="display:flex;align-items:center;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--lflister-border-light);">
                        <div>
                            <div style="font-size:13px;font-weight:500;"><?php esc_html_e('Auto Relist', 'lafactory-lister-for-ebay'); ?></div>
                            <div style="font-size:12px;color:var(--lflister-text-muted);"><?php esc_html_e('Automatically relist when listing ends', 'lafactory-lister-for-ebay'); ?></div>
                        </div>
                        <label class="lflister-toggle">
                            <input type="hidden" name="auto_relist" value="N">
                            <input type="checkbox" name="auto_relist" value="Y" <?php checked($tpl['auto_relist'] ?? 'N', 'Y'); ?>>
                            <span class="lflister-toggle-slider"></span>
                        </label>
                    </div>
                    <div style="display:flex;align-items:center;justify-content:space-between;padding:8px 0;">
                        <div>
                            <div style="font-size:13px;font-weight:500;"><?php esc_html_e('Immediate Payment Required', 'lafactory-lister-for-ebay'); ?></div>
                            <div style="font-size:12px;color:var(--lflister-text-muted);"><?php esc_html_e('Force buyer to pay before checkout completes (eBay AutoPay)', 'lafactory-lister-for-ebay'); ?></div>
                        </div>
                        <label class="lflister-toggle">
                            <input type="hidden" name="auto_pay" value="N">
                            <input type="checkbox" name="auto_pay" value="Y" <?php checked($tpl['auto_pay'] ?? 'N', 'Y'); ?>>
                            <span class="lflister-toggle-slider"></span>
                        </label>
                    </div>
                </div>

                <div class="lflister-form-row" style="margin-top:8px;">
                    <label class="lflister-form-label" for="lflister_schedule_offset_hours"><?php esc_html_e('Schedule Listing (hours from now)', 'lafactory-lister-for-ebay'); ?></label>
                    <input type="number" id="lflister_schedule_offset_hours" name="schedule_offset_hours"
                           value="<?php echo esc_attr((int)($tpl['schedule_offset_hours'] ?? 0)); ?>"
                           min="0" max="504" step="1" class="lflister-form-control"
                           placeholder="<?php esc_attr_e('0 = publish immediately', 'lafactory-lister-for-ebay'); ?>">
                    <small style="color:var(--lflister-text-muted);">
                        <?php esc_html_e('0 = publish immediately. 1-504 = delay publication by that many hours (max 21 days, eBay limit). Listing stays in "Scheduled" status on eBay until then.', 'lafactory-lister-for-ebay'); ?>
                    </small>
                </div>


                <div class="lflister-form-row" style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:8px;">
                    <div>
                        <label class="lflister-form-label"><?php esc_html_e('Max Images', 'lafactory-lister-for-ebay'); ?></label>
                        <input type="number" name="max_images" value="<?php echo esc_attr($tpl['max_images'] ?? 12); ?>"
                               min="1" max="24" class="lflister-form-control">
                    </div>
                    <div>
                        <label class="lflister-form-label"><?php esc_html_e('Qty Mode', 'lafactory-lister-for-ebay'); ?></label>
                        <select name="qty_mode" class="lflister-form-control">
                            <option value="auto" <?php selected($tpl['qty_mode'] ?? '', 'auto'); ?>><?php esc_html_e('Auto (WC stock)', 'lafactory-lister-for-ebay'); ?></option>
                            <option value="fixed" <?php selected($tpl['qty_mode'] ?? '', 'fixed'); ?>><?php esc_html_e('Fixed', 'lafactory-lister-for-ebay'); ?></option>
                        </select>
                    </div>
                </div>
                <div class="lflister-form-row" style="display:none;" id="lflister-qty-fixed-row">
                    <label class="lflister-form-label"><?php esc_html_e('Fixed Quantity', 'lafactory-lister-for-ebay'); ?></label>
                    <input type="number" name="qty_fixed" value="<?php echo esc_attr($tpl['qty_fixed'] ?? 1); ?>"
                           min="1" class="lflister-form-control" style="width:90px;">
                </div>
            </div>

            <!-- Return Policy Card -->
            <div class="lflister-card lflister-card-collapsible" data-collapsible-id="tpl-return" data-collapsible-default="closed">
                <h2><span class="dashicons dashicons-undo"></span><?php esc_html_e('Return Policy', 'lafactory-lister-for-ebay'); ?></h2>

                <div class="lflister-form-row">
                    <label class="lflister-form-label"><?php esc_html_e('Returns Accepted', 'lafactory-lister-for-ebay'); ?></label>
                    <select name="return_policy" class="lflister-form-control">
                        <option value="ReturnsNotAccepted" <?php selected($tpl['return_policy'] ?? '', 'ReturnsNotAccepted'); ?>><?php esc_html_e('Not accepted', 'lafactory-lister-for-ebay'); ?></option>
                        <?php foreach ([14, 30, 60] as $_days): ?>
                        <option value="<?php echo esc_attr('Days_' . $_days); ?>" <?php selected($tpl['return_policy'] ?? '', 'Days_' . $_days); ?>><?php /* translators: %d: number of days to return the item */ echo esc_html(sprintf(_n('%d day', '%d days', $_days, 'lafactory-lister-for-ebay'), $_days)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="lflister-form-row">
                    <label class="lflister-form-label"><?php esc_html_e('Refund Method', 'lafactory-lister-for-ebay'); ?></label>
                    <select name="refund_method" class="lflister-form-control">
                        <option value="MoneyBack" <?php selected($tpl['refund_method'] ?? '', 'MoneyBack'); ?>><?php esc_html_e('Money Back', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="MoneyBackOrExchange" <?php selected($tpl['refund_method'] ?? '', 'MoneyBackOrExchange'); ?>><?php esc_html_e('Money Back or Exchange', 'lafactory-lister-for-ebay'); ?></option>
                    </select>
                </div>

                <div class="lflister-form-row">
                    <label class="lflister-form-label"><?php esc_html_e('Return Shipping Paid By', 'lafactory-lister-for-ebay'); ?></label>
                    <select name="cost_paid_by" class="lflister-form-control">
                        <option value="Buyer" <?php selected($tpl['cost_paid_by'] ?? '', 'Buyer'); ?>><?php esc_html_e('Buyer', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="Seller" <?php selected($tpl['cost_paid_by'] ?? '', 'Seller'); ?>><?php esc_html_e('Seller', 'lafactory-lister-for-ebay'); ?></option>
                    </select>
                </div>
            </div>

        </div><!-- /.lflister-form-grid -->

            <!-- Description Template Card -->
            <div class="lflister-card lflister-card-collapsible" style="margin-top:0;" data-collapsible-id="tpl-description" data-collapsible-default="closed">
                <h2>
                    <span class="dashicons dashicons-editor-code"></span>
                    <?php esc_html_e('Description Template', 'lafactory-lister-for-ebay'); ?>
                    <span class="lflister-tooltip-wrap" style="margin-left:6px;">
                        <span class="lflister-tooltip-icon">?</span>
                        <span class="lflister-tooltip-text"><?php esc_html_e('HTML template for the eBay listing description. Use {product_name}, {description}, {price}, {sku}, {category}, {condition}, {images} as placeholders.', 'lafactory-lister-for-ebay'); ?></span>
                    </span>
                </h2>

                <!-- Template variable hint buttons -->
                <div class="lflister-form-row">
                    <label class="lflister-form-label"><?php esc_html_e('Insert Variable', 'lafactory-lister-for-ebay'); ?></label>
                    <div id="lflister-desc-var-chips" style="display:flex;flex-wrap:wrap;gap:6px;">
                        <?php
                        $tpl_vars = [
                            '{product_name}'  => __('Product Name', 'lafactory-lister-for-ebay'),
                            '{description}'   => __('Description', 'lafactory-lister-for-ebay'),
                            '{short_desc}'    => __('Short Desc', 'lafactory-lister-for-ebay'),
                            '{price}'         => __('Price', 'lafactory-lister-for-ebay'),
                            '{sku}'           => __('SKU', 'lafactory-lister-for-ebay'),
                            '{brand}'         => __('Brand', 'lafactory-lister-for-ebay'),
                            '{condition}'     => __('Condition', 'lafactory-lister-for-ebay'),
                            '{category}'      => __('Category', 'lafactory-lister-for-ebay'),
                            '{images}'        => __('Images', 'lafactory-lister-for-ebay'),
                            '{store_name}'    => __('Store Name', 'lafactory-lister-for-ebay'),
                            '{return_policy}' => __('Return Policy', 'lafactory-lister-for-ebay'),
                            '{shipping_info}' => __('Shipping Info', 'lafactory-lister-for-ebay'),
                        ];
                        foreach ($tpl_vars as $var => $label): ?>
                        <button type="button" class="lflister-desc-var-chip"
                                data-var="<?php echo esc_attr($var); ?>"
                                style="padding:3px 10px;border-radius:12px;background:#f0fdf4;border:1px solid #86efac;color:#15803d;font-size:11px;cursor:pointer;font-family:monospace;">
                            <?php echo esc_html($var); ?>
                        </button>
                        <?php endforeach; ?>
                    </div>
                    <span class="lflister-form-hint"><?php esc_html_e('Click a variable to insert it at the cursor position in the description editor.', 'lafactory-lister-for-ebay'); ?></span>
                </div>

                <!-- Toolbar: Default Template button -->
                <div class="lflister-form-row" style="margin-bottom:8px;">
                    <div style="display:flex;align-items:center;gap:8px;">
                        <button type="button" id="lflister-load-default-tpl" class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                            <span class="dashicons dashicons-download" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                            <?php esc_html_e('Load Default Template', 'lafactory-lister-for-ebay'); ?>
                        </button>
                        <button type="button" id="lflister-refresh-preview-btn" class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                            <span class="dashicons dashicons-visibility" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                            <?php esc_html_e('Update Preview', 'lafactory-lister-for-ebay'); ?>
                        </button>
                        <span style="font-size:11px;color:var(--lflister-text-muted);"><?php esc_html_e('HTML editor - eBay accepts most HTML4/CSS2 inline styles.', 'lafactory-lister-for-ebay'); ?></span>
                    </div>
                </div>

                <!-- Description textarea with code styling -->
                <div class="lflister-form-row">
                    <textarea id="lflister-description-template" name="description_template"
                              rows="14"
                              class="lflister-form-control"
                              style="font-family:'Courier New',Courier,monospace;font-size:12px;line-height:1.6;background:#0f172a;color:#e2e8f0;border-color:#334155;border-radius:var(--lflister-radius-sm);resize:vertical;tab-size:2;"
                              placeholder="<?php esc_attr_e('<h2>{product_name}</h2>\n<p>{description}</p>', 'lafactory-lister-for-ebay'); ?>"
                              spellcheck="false"><?php echo esc_textarea($tpl['description_template'] ?? ''); ?></textarea>
                    <span class="lflister-form-hint"><?php esc_html_e('Write HTML that will wrap the product description on eBay. Keep CSS inline - eBay strips external stylesheets.', 'lafactory-lister-for-ebay'); ?></span>
                </div>
            </div>

            <!-- Profit Estimator Card -->
            <div class="lflister-profit-estimator-card lflister-card lflister-card-collapsible" style="margin-top:0;" data-collapsible-id="tpl-profit" data-collapsible-default="closed">
                <h2>
                    <span class="dashicons dashicons-chart-line"></span>
                    <?php esc_html_e('Profit Estimator', 'lafactory-lister-for-ebay'); ?>
                </h2>
                <p style="font-size:13px;color:var(--lflister-text-muted);margin-bottom:12px;"><?php esc_html_e('Based on your pricing settings, estimated fees for a typical sale:', 'lafactory-lister-for-ebay'); ?></p>

                <div style="display:flex;align-items:center;gap:8px;margin-bottom:12px;">
                    <label for="lflister-profit-wc-price" style="font-size:13px;font-weight:500;"><?php esc_html_e('Test WC Price:', 'lafactory-lister-for-ebay'); ?></label>
                    <input type="number" id="lflister-profit-wc-price" value="50"
                           min="0" step="0.01" style="width:90px;" class="lflister-form-control"
                           placeholder="50.00">
                    <span style="font-size:12px;color:var(--lflister-text-muted);"><?php esc_html_e('(WooCommerce product price for estimation)', 'lafactory-lister-for-ebay'); ?></span>
                </div>

                <div style="display:flex;align-items:center;gap:8px;margin-bottom:12px;flex-wrap:wrap;">
                    <label for="lflister-profit-fee-rate" style="font-size:13px;font-weight:500;"><?php esc_html_e('Final value fee rate (%):', 'lafactory-lister-for-ebay'); ?></label>
                    <input type="number" id="lflister-profit-fee-rate" value="13.25" min="0" max="100" step="0.01" style="width:90px;" class="lflister-form-control">
                    <label for="lflister-profit-fee-fixed" style="font-size:13px;font-weight:500;"><?php esc_html_e('Fixed fee per order:', 'lafactory-lister-for-ebay'); ?></label>
                    <input type="number" id="lflister-profit-fee-fixed" value="0.30" min="0" step="0.01" style="width:90px;" class="lflister-form-control">
                </div>

                <table class="lflister-fee-breakdown-table" style="width:100%;border-collapse:collapse;font-size:13px;">
                    <tr style="border-bottom:1px solid var(--lflister-border-light);">
                        <td style="padding:8px 4px;color:var(--lflister-text-muted);"><?php esc_html_e('Sale Price (eBay)', 'lafactory-lister-for-ebay'); ?></td>
                        <td style="padding:8px 4px;text-align:right;font-weight:600;color:var(--lflister-text);" id="est-sale-price">--</td>
                    </tr>
                    <tr style="border-bottom:1px solid var(--lflister-border-light);">
                        <td style="padding:8px 4px;color:var(--lflister-text-muted);"><?php esc_html_e('Final value fee', 'lafactory-lister-for-ebay'); ?></td>
                        <td style="padding:8px 4px;text-align:right;color:#dc2626;" id="est-fvf">--</td>
                    </tr>
                    <tr style="border-bottom:1px solid var(--lflister-border-light);">
                        <td style="padding:8px 4px;color:var(--lflister-text-muted);"><?php esc_html_e('Fixed fee per order', 'lafactory-lister-for-ebay'); ?></td>
                        <td style="padding:8px 4px;text-align:right;color:#dc2626;" id="est-fixed">--</td>
                    </tr>
                    <tr style="background:var(--lflister-bg-alt);border-top:2px solid var(--lflister-border);">
                        <td style="padding:10px 4px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('Estimated Net', 'lafactory-lister-for-ebay'); ?></td>
                        <td style="padding:10px 4px;text-align:right;font-weight:700;font-size:15px;" id="est-net">--</td>
                    </tr>
                    <tr>
                        <td style="padding:8px 4px;color:var(--lflister-text-muted);"><?php esc_html_e('Margin over the WooCommerce price', 'lafactory-lister-for-ebay'); ?></td>
                        <td style="padding:8px 4px;text-align:right;font-weight:600;" id="est-margin">0%</td>
                    </tr>
                </table>
                <p style="font-size:11px;color:var(--lflister-text-muted);margin-top:8px;">
                    <?php esc_html_e('Both fee rates are assumptions: replace them with those of your category, read in your eBay fee report. Fees vary by category, seller level and marketplace.', 'lafactory-lister-for-ebay'); ?>
                </p>
            </div>

        <!-- Save / Cancel -->
        <div style="display:flex;align-items:center;gap:12px;margin-top:20px;padding-top:20px;border-top:1px solid var(--lflister-border-light);">
            <button type="submit" class="lflister-btn lflister-btn-primary lflister-save-tpl-btn" id="lflister-save-tpl-main">
                <span class="dashicons dashicons-saved" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php echo $is_new ? esc_html__('Create Template', 'lafactory-lister-for-ebay') : esc_html__('Save Template', 'lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" id="lflister-preview-listing-btn" class="lflister-btn lflister-btn-ghost">
                <span class="dashicons dashicons-visibility" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Preview', 'lafactory-lister-for-ebay'); ?>
            </button>
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates')); ?>" class="lflister-btn lflister-btn-ghost">
                <?php esc_html_e('Cancel', 'lafactory-lister-for-ebay'); ?>
            </a>
            <div id="lflister-tpl-auto-save-indicator" style="display:none;font-size:12px;color:var(--lflister-text-muted);align-items:center;gap:5px;">
                <span class="dashicons dashicons-edit" style="font-size:12px;width:12px;height:12px;"></span>
                <?php esc_html_e('Unsaved changes', 'lafactory-lister-for-ebay'); ?>
            </div>
        </div>

        </div><!-- /Left column -->

        <!-- Right sidebar -->
        <div style="position:sticky;top:32px;display:flex;flex-direction:column;gap:16px;">

            <!-- Live eBay Preview -->
            <div class="lflister-card" style="border:2px dashed var(--lflister-border);background:var(--lflister-bg);padding:16px 16px 12px;">
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
                    <h3 style="margin:0;font-size:13px;font-weight:600;color:var(--lflister-text);display:flex;align-items:center;gap:6px;">
                        <span class="dashicons dashicons-visibility" style="color:var(--lflister-primary);font-size:14px;width:14px;height:14px;"></span>
                        <?php esc_html_e('Live Preview', 'lafactory-lister-for-ebay'); ?>
                    </h3>
                    <span style="font-size:10px;color:var(--lflister-text-muted);padding:2px 6px;background:var(--lflister-bg-alt);border-radius:4px;border:1px solid var(--lflister-border);">eBay</span>
                </div>
                <div class="lflister-listing-preview" style="font-size:12px;">
                    <span class="lflister-listing-preview-badge">
                        <?php echo LFLISTER_Plugin::is_sandbox() ? esc_html__('SANDBOX', 'lafactory-lister-for-ebay') : esc_html__('eBay', 'lafactory-lister-for-ebay'); ?>
                    </span>
                    <div class="lflister-listing-preview-title" id="lflister-preview-title-sidebar" style="font-size:13px;">
                        <?php
                        $preview_title = '';
                        if (!empty($tpl['title_prefix'])) $preview_title .= $tpl['title_prefix'] . ' ';
                        $preview_title .= __('Your Product Name', 'lafactory-lister-for-ebay');
                        if (!empty($tpl['title_suffix'])) $preview_title .= ' ' . $tpl['title_suffix'];
                        echo esc_html($preview_title);
                        ?>
                    </div>
                    <div class="lflister-listing-preview-price" id="lflister-preview-price-sidebar">
                        --
                    </div>
                    <div class="lflister-listing-preview-condition">
                        <?php
                        $cond_labels = [
                            1000 => __('New', 'lafactory-lister-for-ebay'),
                            1500 => __('New other', 'lafactory-lister-for-ebay'),
                            2000 => __('Certified refurbished', 'lafactory-lister-for-ebay'),
                            2500 => __('Seller refurbished', 'lafactory-lister-for-ebay'),
                            3000 => __('Used', 'lafactory-lister-for-ebay'),
                            7000 => __('For parts or not working', 'lafactory-lister-for-ebay'),
                        ];
                        echo esc_html($cond_labels[(int) ($tpl['condition_id'] ?? 1000)] ?? $cond_labels[1000]);
                        ?>
                    </div>
                    <div class="lflister-listing-preview-shipping">
                        <span style="color:#228822;">&#10003;</span>
                        <?php
                        if (!empty($tpl['free_shipping']) && $tpl['free_shipping'] === 'Y') {
                            esc_html_e('Free shipping', 'lafactory-lister-for-ebay');
                        } elseif (!empty($tpl['shipping_cost']) && (float)$tpl['shipping_cost'] > 0) {
                            /* translators: %s: shipping cost with two decimals */
                            printf(esc_html__('+ %s shipping', 'lafactory-lister-for-ebay'), esc_html(number_format((float)$tpl['shipping_cost'], 2)));
                        } else {
                            esc_html_e('Shipping TBD', 'lafactory-lister-for-ebay');
                        }
                        ?>
                    </div>
                    <?php if (!empty($tpl['enable_best_offer']) && $tpl['enable_best_offer'] === 'Y'): ?>
                    <div style="font-size:11px;color:#555;font-family:Arial,sans-serif;margin-bottom:6px;">
                        <strong><?php esc_html_e('Best Offer:', 'lafactory-lister-for-ebay'); ?></strong> <?php esc_html_e('Make an Offer', 'lafactory-lister-for-ebay'); ?>
                    </div>
                    <?php endif; ?>
                    <div class="lflister-listing-preview-seller">
                        <?php esc_html_e('Seller:', 'lafactory-lister-for-ebay'); ?> <a href="#" style="color:#3665f3;" onclick="return false;"><?php echo esc_html(get_bloginfo('name')); ?></a>
                    </div>
                    <button type="button" class="lflister-listing-preview-btn" onclick="return false;"><?php esc_html_e('Buy It Now', 'lafactory-lister-for-ebay'); ?></button>
                    <!-- Preview competitive analysis tip -->
                    <div style="margin-top:12px;padding:10px 12px;background:rgba(255,255,255,.05);border-radius:6px;font-size:10px;color:rgba(255,255,255,.6);line-height:1.5;">
                        <span class="dashicons dashicons-lightbulb" style="font-size:11px;width:11px;height:11px;color:#fbbf24;"></span>
                        <?php esc_html_e('Clear photos and a complete description help buyers decide.', 'lafactory-lister-for-ebay'); ?>
                    </div>
                </div>
                <p style="font-size:10px;color:var(--lflister-text-muted);margin:8px 0 0;text-align:center;">
                    <?php esc_html_e('Approximate preview only.', 'lafactory-lister-for-ebay'); ?>
                </p>
            </div>

            <!-- Live Listing Preview Panel -->
            <div class="lflister-template-preview-panel" id="lflister-tpl-preview-panel" style="background:var(--lflister-bg-alt);border:1px solid var(--lflister-border);border-radius:var(--lflister-radius);overflow:hidden;">
                <div class="lflister-preview-toolbar" style="display:flex;align-items:center;justify-content:space-between;padding:10px 14px;background:var(--lflister-bg);border-bottom:1px solid var(--lflister-border);">
                    <span class="lflister-preview-label" style="font-size:12px;font-weight:600;color:var(--lflister-text);display:flex;align-items:center;gap:6px;">
                        <span class="dashicons dashicons-media-document" style="font-size:13px;width:13px;height:13px;color:var(--lflister-primary);"></span>
                        <?php esc_html_e('Listing Preview', 'lafactory-lister-for-ebay'); ?>
                    </span>
                    <div style="display:flex;align-items:center;gap:6px;">
                        <div class="lflister-preview-toggles" style="display:flex;gap:4px;">
                            <button type="button" class="lflister-preview-toggle active" data-size="desktop"
                                    style="padding:3px 8px;font-size:11px;border-radius:4px;border:1px solid var(--lflister-primary);color:var(--lflister-primary);background:rgba(96,165,250,.15);cursor:pointer;font-family:inherit;"
                                    title="<?php esc_attr_e('Desktop view', 'lafactory-lister-for-ebay'); ?>">
                                &#128421; <?php esc_html_e('Desktop', 'lafactory-lister-for-ebay'); ?>
                            </button>
                            <button type="button" class="lflister-preview-toggle" data-size="mobile"
                                    style="padding:3px 8px;font-size:11px;border-radius:4px;border:1px solid var(--lflister-border);color:var(--lflister-text-muted);background:transparent;cursor:pointer;font-family:inherit;"
                                    title="<?php esc_attr_e('Mobile view', 'lafactory-lister-for-ebay'); ?>">
                                &#128241; <?php esc_html_e('Mobile', 'lafactory-lister-for-ebay'); ?>
                            </button>
                        </div>
                        <button type="button" id="lflister-preview-refresh-btn"
                                style="padding:3px 8px;font-size:11px;border-radius:4px;border:1px solid var(--lflister-border);color:var(--lflister-text-muted);background:transparent;cursor:pointer;font-family:inherit;"
                                title="<?php esc_attr_e('Refresh preview', 'lafactory-lister-for-ebay'); ?>">
                            &#8635; <?php esc_html_e('Refresh', 'lafactory-lister-for-ebay'); ?>
                        </button>
                    </div>
                </div>
                <div class="lflister-preview-frame-wrap" style="background:#f0f0f0;transition:all .3s;">
                    <iframe id="lflister-preview-iframe"
                            style="width:100%;height:480px;border:none;display:block;background:#fff;transition:width .3s;"
                            srcdoc=""
                            sandbox="allow-same-origin"></iframe>
                </div>
            </div>

            <!-- Tips sidebar card -->
            <div class="lflister-tips">
                <h3>
                    <span class="dashicons dashicons-lightbulb" style="font-size:15px;width:15px;height:15px;color:var(--lflister-success);"></span>
                    <?php esc_html_e('Tips', 'lafactory-lister-for-ebay'); ?>
                </h3>
                <?php
                $tips_sidebar = [
                    __('Use buyer search keywords in title prefix/suffix. Check eBay completed listings for winning formulas.', 'lafactory-lister-for-ebay'),
                    __('Set the markup from your own eBay fee report so that it covers fees and shipping.', 'lafactory-lister-for-ebay'),
                    __('Always assign fulfillment, return, and payment policies - missing policies cause API rejections.', 'lafactory-lister-for-ebay'),
                    __('Enable Best Offer to let buyers send you offers; you accept, counter or decline each one on eBay.', 'lafactory-lister-for-ebay'),
                ];
                foreach ($tips_sidebar as $tip): ?>
                <div class="lflister-tip-item">
                    <div class="lflister-tip-dot"></div>
                    <?php echo esc_html($tip); ?>
                </div>
                <?php endforeach; ?>
            </div>

        </div><!-- /Right sidebar -->

        </div><!-- /#lflister-template-layout grid -->

    </form>

    <!-- Sticky save bar (appears on scroll) -->
    <div id="lflister-sticky-save" style="position:fixed;bottom:0;left:0;right:0;background:rgba(15,23,42,.95);backdrop-filter:blur(8px);padding:12px 24px;display:flex;align-items:center;justify-content:space-between;z-index:9990;transform:translateY(100%);transition:transform .25s cubic-bezier(.4,0,.2,1);box-shadow:0 -4px 20px rgba(0,0,0,.15);">
        <div style="color:#e2e8f0;font-size:13px;font-weight:500;display:flex;align-items:center;gap:8px;">
            <span class="dashicons dashicons-edit" style="font-size:15px;width:15px;height:15px;color:#94a3b8;"></span>
            <span id="lflister-sticky-tpl-name"><?php echo esc_html($is_new ? __('New Template', 'lafactory-lister-for-ebay') : ($tpl['name'] ?? '')); ?></span>
            <span style="font-size:11px;color:#64748b;padding:2px 8px;background:rgba(255,255,255,.08);border-radius:4px;" id="lflister-sticky-unsaved"><?php esc_html_e('Unsaved', 'lafactory-lister-for-ebay'); ?></span>
        </div>
        <div style="display:flex;gap:8px;align-items:center;">
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates')); ?>" style="font-size:13px;color:#94a3b8;text-decoration:none;padding:6px 12px;border-radius:6px;border:1px solid rgba(255,255,255,.1);transition:all .15s;" onmouseover="this.style.color='#fff'" onmouseout="this.style.color='#94a3b8'">
                <?php esc_html_e('Discard', 'lafactory-lister-for-ebay'); ?>
            </a>
            <button type="button" onclick="document.getElementById('lflister-save-tpl-main').click();"
                    style="padding:8px 20px;background:var(--lflister-primary);color:#fff;border:none;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;display:flex;align-items:center;gap:6px;transition:all .15s;"
                    onmouseover="this.style.background='var(--lflister-primary-dark)'" onmouseout="this.style.background='var(--lflister-primary)'">
                <span class="dashicons dashicons-saved" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php echo $is_new ? esc_html__('Create Template', 'lafactory-lister-for-ebay') : esc_html__('Save Changes', 'lafactory-lister-for-ebay'); ?>
            </button>
        </div>
    </div>
    <?php lflister_view_script('template-edit-7', [
    'v0' => __('Saving...', 'lafactory-lister-for-ebay'),
]); ?>

    <?php if (!$is_new): ?>
        <!-- Danger Zone -->
        <div class="lflister-danger-zone" style="margin-top:32px;">
            <h3>
                <span class="dashicons dashicons-warning" style="font-size:16px;width:16px;height:16px;margin-top:1px;"></span>
                <?php esc_html_e('Danger Zone', 'lafactory-lister-for-ebay'); ?>
            </h3>
            <p style="color:#991b1b;font-size:13px;margin-bottom:16px;">
                <?php
                $trash_days = (int) LFLISTER_Settings::get('template_trash_days', 30);
                if ($trash_days > 0) {
                    /* translators: %d: number of days a deleted template stays in the trash */
                    printf(esc_html(_n('Deleting a template moves it to the trash, where it is permanently deleted after %d day with its product assignments. Its active eBay listings stay online but are no longer synced.', 'Deleting a template moves it to the trash, where it is permanently deleted after %d days with its product assignments. Its active eBay listings stay online but are no longer synced.', $trash_days, 'lafactory-lister-for-ebay')), (int) $trash_days);
                } else {
                    esc_html_e('Deleting a template moves it to the trash, where it is kept. Its active eBay listings stay online but are no longer synced.', 'lafactory-lister-for-ebay');
                }
                ?>
            </p>
            <form method="post" id="lflister-delete-tpl-form-edit">
                <?php wp_nonce_field('lflister_admin_action'); ?>
                <input type="hidden" name="lflister_action" value="delete_template">
                <input type="hidden" name="template_id" value="<?php echo (int)$tpl['template_id']; ?>">
                <button type="button" class="lflister-btn lflister-btn-danger lflister-btn-sm" id="lflister-delete-tpl-edit-btn">
                    <span class="dashicons dashicons-trash" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Delete Template', 'lafactory-lister-for-ebay'); ?>
                </button>
            </form>
            <?php lflister_view_script('template-edit-8', [
    // lflisterConfirm() writes these as HTML: the template name is escaped.
    /* translators: %s: template name */
    'message' => lflister_js_text(sprintf(__('Delete "%s"? It moves to the trash and its active eBay listings are no longer synced.', 'lafactory-lister-for-ebay'), (string) ($tpl['name'] ?? ''))),
    'title'   => lflister_js_text(__('Delete Template', 'lafactory-lister-for-ebay')),
    'confirm' => lflister_js_text(__('Delete', 'lafactory-lister-for-ebay')),
]); ?>
        </div>
    <?php endif; ?>
</div>

<?php lflister_view_script('template-edit-9', [
]); ?>

<!-- Listing Preview Modal -->
<div id="lflister-listing-preview-modal" style="display:none;position:fixed;inset:0;z-index:99999;background:rgba(15,23,42,.7);backdrop-filter:blur(4px);align-items:flex-start;justify-content:center;padding:40px 20px;overflow-y:auto;" onclick="if(event.target===this)this.style.display='none';">
    <div style="background:#fff;border-radius:12px;width:100%;max-width:680px;box-shadow:0 24px 80px rgba(0,0,0,.25);overflow:hidden;position:relative;">
        <!-- Preview header -->
        <div style="background:var(--lflister-primary);padding:12px 20px;display:flex;align-items:center;justify-content:space-between;">
            <div style="display:flex;align-items:center;gap:10px;">
                <span style="color:#fff;font-size:15px;font-weight:700;"><?php esc_html_e('Listing preview', 'lafactory-lister-for-ebay'); ?></span>
                <span style="font-size:11px;color:rgba(255,255,255,.8);background:rgba(255,255,255,.2);border-radius:20px;padding:2px 8px;"><?php esc_html_e('Preview Mode', 'lafactory-lister-for-ebay'); ?></span>
            </div>
            <button type="button" onclick="document.getElementById('lflister-listing-preview-modal').style.display='none';"
                    style="background:rgba(255,255,255,.2);border:none;color:#fff;cursor:pointer;border-radius:6px;padding:4px 8px;font-size:12px;">
                <?php esc_html_e('Close', 'lafactory-lister-for-ebay'); ?> &#10005;
            </button>
        </div>
        <!-- Breadcrumb -->
        <div style="padding:8px 20px;background:#f3f3f3;border-bottom:1px solid #e5e5e5;font-size:11px;color:#555;">
            <span id="lflister-prev-cat"><?php esc_html_e('Category', 'lafactory-lister-for-ebay'); ?></span>
        </div>
        <!-- Main content -->
        <div style="padding:20px;display:grid;grid-template-columns:1fr 1.2fr;gap:20px;align-items:start;">
            <!-- Left: Image -->
            <div>
                <div style="width:100%;aspect-ratio:1;background:linear-gradient(135deg,#f1f5f9,#e2e8f0);border-radius:8px;border:1px solid #e5e5e5;display:flex;align-items:center;justify-content:center;overflow:hidden;" id="lflister-prev-img-wrap">
                    <span class="dashicons dashicons-format-image" style="font-size:48px;width:48px;height:48px;color:#94a3b8;"></span>
                </div>
                <div style="display:flex;gap:6px;margin-top:8px;" id="lflister-prev-thumbs"></div>
            </div>
            <!-- Right: Details -->
            <div>
                <div id="lflister-prev-condition" style="font-size:11px;color:#666;margin-bottom:4px;"><?php esc_html_e('New', 'lafactory-lister-for-ebay'); ?></div>
                <h3 id="lflister-prev-title" style="margin:0 0 10px;font-size:16px;font-weight:400;color:#191919;line-height:1.4;"></h3>
                <div style="font-size:26px;font-weight:700;color:#191919;margin-bottom:4px;" id="lflister-prev-price">--</div>
                <div style="font-size:12px;color:#555;margin-bottom:12px;" id="lflister-prev-shipping"><?php esc_html_e('Free shipping', 'lafactory-lister-for-ebay'); ?></div>
                <div style="background:#f7f7f7;border:1px solid #e5e5e5;border-radius:6px;padding:12px;margin-bottom:12px;">
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
                        <span style="font-size:12px;color:#555;"><?php esc_html_e('Quantity:', 'lafactory-lister-for-ebay'); ?></span>
                        <div style="display:flex;align-items:center;border:1px solid #ccc;border-radius:4px;overflow:hidden;">
                            <button style="padding:4px 10px;background:#f7f7f7;border:none;cursor:pointer;font-size:14px;">-</button>
                            <span style="padding:4px 12px;font-size:13px;font-weight:600;" id="lflister-prev-qty">1</span>
                            <button style="padding:4px 10px;background:#f7f7f7;border:none;cursor:pointer;font-size:14px;">+</button>
                        </div>
                        <span style="font-size:12px;color:#555;" id="lflister-prev-stock"></span>
                    </div>
                </div>
                <button style="width:100%;padding:12px;background:#3665f3;color:#fff;border:none;border-radius:24px;font-size:14px;font-weight:600;cursor:pointer;margin-bottom:8px;"><?php esc_html_e('Buy It Now', 'lafactory-lister-for-ebay'); ?></button>
                <button style="width:100%;padding:12px;background:#fff;color:#3665f3;border:2px solid #3665f3;border-radius:24px;font-size:14px;font-weight:600;cursor:pointer;"><?php esc_html_e('Add to Watchlist', 'lafactory-lister-for-ebay'); ?></button>
                <div style="margin-top:12px;padding:10px;background:#f7f7f7;border-radius:6px;font-size:11px;color:#555;">
                    <strong><?php esc_html_e('Returns:', 'lafactory-lister-for-ebay'); ?></strong> <span id="lflister-prev-returns"></span><br>
                    <strong><?php esc_html_e('Seller:', 'lafactory-lister-for-ebay'); ?></strong> <?php echo esc_html(get_bloginfo('name')); ?>
                </div>
            </div>
        </div>
        <!-- Description -->
        <div style="padding:0 20px 20px;border-top:1px solid #e5e5e5;margin-top:8px;">
            <h4 style="font-size:13px;color:#555;margin:14px 0 8px;"><?php esc_html_e('Item description from seller', 'lafactory-lister-for-ebay'); ?></h4>
            <div id="lflister-prev-desc" style="font-size:13px;color:#333;line-height:1.7;background:#f7f7f7;border-radius:6px;padding:12px;"></div>
        </div>
    </div>
</div>

<?php lflister_view_script('template-edit-10', [
    'v0' => __('Product Title', 'lafactory-lister-for-ebay'),
    'v1' => __('No description added yet.', 'lafactory-lister-for-ebay'),
    'v2' => __('eBay category', 'lafactory-lister-for-ebay'),
    'v3' => __('Free shipping', 'lafactory-lister-for-ebay'),
    /* translators: %s: shipping cost with two decimals */
    'v4' => __('+ %s shipping', 'lafactory-lister-for-ebay'),
    'v5' => __('Calculated at checkout', 'lafactory-lister-for-ebay'),
]); ?>

<!-- Live Preview iframe, Description Editor, Profit Estimator JS -->
<?php lflister_view_script('template-edit-11', [
    'previewCss' => LFLISTER_URL . 'assets/css/listing-preview.css?ver=' . rawurlencode(LFLISTER_VERSION),
    'v0' => lflister_js_text(__('Default template loaded.', 'lafactory-lister-for-ebay')),
    'v1' => lflister_js_text(__('Replace current template with the default? This cannot be undone.', 'lafactory-lister-for-ebay')),
    'v2' => lflister_js_text(__('Load Default Template', 'lafactory-lister-for-ebay')),
    'v3' => lflister_js_text(__('Replace', 'lafactory-lister-for-ebay')),
    'siteCurrency' => (string) get_option('woocommerce_currency', 'USD'),
    'storeName'    => (string) get_bloginfo('name'),
    'conditions'   => $cond_labels,
    't' => [
        'notReplacedTitle' => __('Template not replaced', 'lafactory-lister-for-ebay'),
        'notReplacedBody'  => __('The confirmation box could not open on this page, so the current template was kept. Reload the page and try again.', 'lafactory-lister-for-ebay'),
        'tplCondition'     => __('Condition: {condition} | SKU: {sku}', 'lafactory-lister-for-ebay'),
        'tplDescription'   => __('Product Description', 'lafactory-lister-for-ebay'),
        'tplShipping'      => __('Shipping', 'lafactory-lister-for-ebay'),
        'tplReturns'       => __('Returns', 'lafactory-lister-for-ebay'),
        'tplFooter'        => __('Listed by {store_name} | Category: {category}', 'lafactory-lister-for-ebay'),
        'yourProduct'      => __('Your Product Name', 'lafactory-lister-for-ebay'),
        'sampleTitle'      => __('Blue Wireless Headphones', 'lafactory-lister-for-ebay'),
        'sampleDesc'       => __('Wireless headphones with Bluetooth and a long battery life, for commuting, workouts or everyday use.', 'lafactory-lister-for-ebay'),
        'sampleShort'      => __('Wireless Bluetooth headphones.', 'lafactory-lister-for-ebay'),
        'sampleBrand'      => __('YourBrand', 'lafactory-lister-for-ebay'),
        'sampleCategory'   => __('Electronics > Headphones', 'lafactory-lister-for-ebay'),
        'sampleImage'      => __('Product image', 'lafactory-lister-for-ebay'),
        'previewTop'       => __('Listing preview', 'lafactory-lister-for-ebay'),
        'price'            => __('Price:', 'lafactory-lister-for-ebay'),
        'condition'        => __('Condition:', 'lafactory-lister-for-ebay'),
        'freeShipping'     => __('Free shipping', 'lafactory-lister-for-ebay'),
        /* translators: %s: shipping cost with its currency */
        'shippingCost'     => __('+ %s shipping', 'lafactory-lister-for-ebay'),
        'shippingCalc'     => __('Calculated at checkout', 'lafactory-lister-for-ebay'),
        'buyNow'           => __('Buy It Now', 'lafactory-lister-for-ebay'),
        'makeOffer'        => __('Make Offer', 'lafactory-lister-for-ebay'),
        'soldBy'           => __('Sold by:', 'lafactory-lister-for-ebay'),
        'returns'          => __('Returns:', 'lafactory-lister-for-ebay'),
        'returnsNone'      => __('Returns not accepted.', 'lafactory-lister-for-ebay'),
        /* translators: %s: return period, such as 30 days */
        'returnsWithin'    => __('Returns accepted within %s.', 'lafactory-lister-for-ebay'),
        'descHead'         => __('Item description from seller', 'lafactory-lister-for-ebay'),
        'footer'           => __('Approximate preview. The page on eBay can differ.', 'lafactory-lister-for-ebay'),
        'noDesc'           => __('No description template set. Click "Load Default Template" or write your own HTML above.', 'lafactory-lister-for-ebay'),
    ],
]); ?>
