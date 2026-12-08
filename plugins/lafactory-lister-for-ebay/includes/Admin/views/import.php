<?php defined('ABSPATH') || exit;
// The import page renders the direct eBay import flow (Orders / Products /
// Queue) unconditionally.
// Items still waiting in the queue of this account, for the header and the banner.
global $wpdb;
$queue_count = 0;
try {
    $queue_count = (int)$wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_import_queue WHERE account_id = %d AND import_status = 'pending'",
        $import_account_id
    ));
} catch(Throwable $e) {}
?>
<div class="wrap lflister-wrap">

    <!-- Page Header -->
    <div class="lflister-page-header">
        <div class="lflister-page-header-left">
            <div class="lflister-page-icon" style="background:linear-gradient(135deg,var(--lflister-primary),var(--lflister-accent));">
                <span class="dashicons dashicons-download"></span>
            </div>
            <div>
                <h1 class="lflister-page-title"><?php esc_html_e('Import from eBay', 'lafactory-lister-for-ebay'); ?></h1>
                <p class="lflister-page-subtitle"><?php esc_html_e('Pull orders and products from your eBay account into WooCommerce', 'lafactory-lister-for-ebay'); ?></p>
            </div>
        </div>
        <div class="lflister-page-header-right" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <form method="get" style="display:flex;align-items:center;gap:8px;"><?php LFLISTER_View_Args::field(); ?>
                <input type="hidden" name="page" value="lflister-import" />
                <input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>" />
                <label for="lflister-import-account" class="screen-reader-text"><?php esc_html_e('eBay account', 'lafactory-lister-for-ebay'); ?></label>
                <select id="lflister-import-account" name="lflister_account_id" onchange="this.form.submit()"
                        style="min-height:38px;border:1px solid var(--lflister-border);border-radius:6px;background:var(--lflister-bg);color:var(--lflister-text);">
                    <?php foreach ($import_accounts as $import_account): ?>
                        <?php
                        $account_option_id = (int)($import_account['account_id'] ?? 0);
                        $account_option_name = trim((string)($import_account['label'] ?? '')) ?: trim((string)($import_account['seller_id'] ?? ''));
                        $account_option_mode = (string)($import_account['listing_mode'] ?? 'P') === 'S' ? __('Sandbox', 'lafactory-lister-for-ebay') : __('Production', 'lafactory-lister-for-ebay');
                        ?>
                        <option value="<?php echo esc_attr((string)$account_option_id); ?>" <?php selected($import_account_id, $account_option_id); ?>>
                            <?php echo esc_html(sprintf('%s - %s', $account_option_name ?: ('#' . $account_option_id), $account_option_mode)); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php if ($queue_count > 0): ?>
            <span class="lflister-badge lflister-badge-warning" style="font-size:12px;padding:5px 12px;">
                <span class="dashicons dashicons-update-alt" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                <?php /* translators: %d: number of items */ printf(esc_html(_n('%d item waiting in the queue', '%d items waiting in the queue', $queue_count, 'lafactory-lister-for-ebay')), (int)$queue_count); ?>
            </span>
            <?php endif; ?>
        </div>
    </div>

    <?php LFLISTER_Admin::show_notice(); ?>

    <!-- Import Status Banner -->
    <?php if ($queue_count > 0): ?>
    <div class="lflister-card" style="margin-bottom:16px;padding:12px 20px;background:var(--lflister-info-bg);border-color:var(--lflister-info-border,#bfdbfe);">
        <div style="display:flex;align-items:center;gap:12px;">
            <span class="dashicons dashicons-download" style="font-size:20px;width:20px;height:20px;color:var(--lflister-info,#0284c7);flex-shrink:0;"></span>
            <div style="flex:1;">
                <strong style="font-size:13px;color:var(--lflister-info,#0284c7);">
                    <?php /* translators: %d: number of items */ printf(esc_html(_n('%d item waiting in the import queue', '%d items waiting in the import queue', $queue_count, 'lafactory-lister-for-ebay')), (int)$queue_count); ?>
                </strong>
            </div>
            <button type="button" class="lflister-btn lflister-btn-primary lflister-btn-sm lflister-process-queue">
                <?php esc_html_e('Process Queue Now', 'lafactory-lister-for-ebay'); ?>
            </button>
        </div>
    </div>
    <?php endif; ?>
    <div class="lflister-test-result" style="margin-bottom:10px;"></div>

    <!-- Tab Navigation -->
    <ul class="lflister-tabs" style="margin-top:0;">
        <li>
            <a href="<?php echo esc_url(add_query_arg('lflister_account_id', $import_account_id, admin_url('admin.php?page=lflister-import&tab=orders'))); ?>"
               <?php echo $tab === 'orders' ? 'class="lflister-tab-active"' : ''; ?>>
                <span class="dashicons dashicons-cart" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Orders', 'lafactory-lister-for-ebay'); ?>
            </a>
        </li>
        <li>
            <a href="<?php echo esc_url(add_query_arg('lflister_account_id', $import_account_id, admin_url('admin.php?page=lflister-import&tab=products'))); ?>"
               <?php echo $tab === 'products' ? 'class="lflister-tab-active"' : ''; ?>>
                <span class="dashicons dashicons-products" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Products', 'lafactory-lister-for-ebay'); ?>
            </a>
        </li>
        <li>
            <a href="<?php echo esc_url(add_query_arg('lflister_account_id', $import_account_id, admin_url('admin.php?page=lflister-import&tab=queue'))); ?>"
               <?php echo $tab === 'queue' ? 'class="lflister-tab-active"' : ''; ?>>
                <span class="dashicons dashicons-list-view" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Queue', 'lafactory-lister-for-ebay'); ?>
                <?php if ($queue['total'] > 0): ?>
                    <span class="lflister-tab-count"><?php echo (int)$queue['total']; ?></span>
                <?php endif; ?>
            </a>
        </li>
    </ul>

    <div style="margin-top:24px;">

    <?php if ($tab === 'orders'): ?>

        <!-- Import wizard stepper - improved visual design with numbered circles -->
        <div class="lflister-card lflister-import-stepper-card" style="margin-bottom:20px;padding:20px 24px;background:linear-gradient(135deg,#f8faff,#f0f4ff);border:1px solid var(--lflister-border);">
            <?php
            // Four steps, four measurements: each step checks its own condition
            // (a connected account does not mean a period was chosen).
            //
            // The state is computed by LFLISTER_Import::wizard_steps_state(): the
            // view asks, the plugin answers.
            $_steps      = LFLISTER_Import::wizard_steps_state();
            $_last_run   = $_steps[2]['value'];
            $_wc_orders  = (int) $_steps[3]['value'];
            $_lookback   = (int) $_steps[1]['value'];
            // An import that failed is not "to do": it is BROKEN, and the
            // wizard must say so instead of putting the step back to grey.
            $_run_failed = is_array($_last_run) && $_last_run['bucket'] !== LFLISTER_Sync::STATUS_OK;

            $import_steps = [
                [
                    'label' => __('Connect eBay', 'lafactory-lister-for-ebay'),
                    'desc'  => $_steps[0]['done'] ? __('OAuth token active', 'lafactory-lister-for-ebay') : __('No account connected', 'lafactory-lister-for-ebay'),
                    'done'  => (bool) $_steps[0]['done'],
                    'icon'  => 'dashicons-admin-network',
                ],
                [
                    'label' => __('Select Date Range', 'lafactory-lister-for-ebay'),
                    'desc'  => $_lookback > 0
                        /* translators: %d: number of days */
                        ? sprintf(_n('Lookback: %d day', 'Lookback: %d days', $_lookback, 'lafactory-lister-for-ebay'), (int)$_lookback)
                        : __('No period chosen yet', 'lafactory-lister-for-ebay'),
                    'done'  => (bool) $_steps[1]['done'],
                    'icon'  => 'dashicons-calendar-alt',
                ],
                [
                    'label'  => __('Import Orders', 'lafactory-lister-for-ebay'),
                    'desc'   => is_array($_last_run)
                        /* translators: %s: human readable time difference, e.g. "5 mins" */
                        ? sprintf(__('Last run %s ago', 'lafactory-lister-for-ebay'), human_time_diff((int) $_last_run['started'], time()))
                        : __('Never run', 'lafactory-lister-for-ebay'),
                    'done'   => (bool) $_steps[2]['done'],
                    'failed' => $_run_failed,
                    'icon'   => 'dashicons-download',
                ],
                [
                    'label' => __('Review in WC', 'lafactory-lister-for-ebay'),
                    'desc'  => $_wc_orders > 0
                        /* translators: %d: number of WooCommerce orders */
                        ? sprintf(_n('%d order in WooCommerce', '%d orders in WooCommerce', $_wc_orders, 'lafactory-lister-for-ebay'), (int)$_wc_orders)
                        : __('No eBay order in WooCommerce', 'lafactory-lister-for-ebay'),
                    'done'  => (bool) $_steps[3]['done'],
                    'icon'  => 'dashicons-cart',
                ],
            ];
            $steps_total = count($import_steps);
            $done_count  = count(array_filter($import_steps, fn($s) => $s['done']));
            $pct         = (int)(($done_count / $steps_total) * 100);
            ?>
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
                <div style="font-size:12px;font-weight:700;color:var(--lflister-text-muted);text-transform:uppercase;letter-spacing:.5px;"><?php esc_html_e('Import Flow', 'lafactory-lister-for-ebay'); ?></div>
                <div style="display:flex;align-items:center;gap:6px;">
                    <div style="font-size:11px;color:var(--lflister-text-muted);"><?php echo esc_html($done_count); ?>/<?php echo esc_html($steps_total); ?></div>
                    <div style="font-size:12px;font-weight:700;color:var(--lflister-primary);background:var(--lflister-primary-bg);padding:2px 8px;border-radius:99px;"><?php echo esc_html($pct); ?>%</div>
                </div>
            </div>
            <!-- Progress bar -->
            <div style="height:3px;background:var(--lflister-border);border-radius:99px;margin-bottom:22px;overflow:hidden;">
                <div style="height:100%;width:<?php echo esc_attr($pct); ?>%;background:var(--lflister-gradient);border-radius:99px;transition:width .6s ease;"></div>
            </div>
            <!-- Steps with numbered circles + connectors -->
            <div style="display:flex;align-items:flex-start;gap:0;position:relative;">
                <?php foreach ($import_steps as $si => $step):
                    $is_active = !$step['done'] && ($si === 0 || $import_steps[$si-1]['done']);
                    // a step attempted and missed is visible. Without
                    // this, a failing import renders exactly the same grey as an
                    // import never launched.
                    $has_failed = !empty($step['failed']) && !$step['done'];
                    $dot_bg    = $step['done'] ? 'var(--lflister-success)' : ($has_failed ? 'var(--lflister-danger)' : ($is_active ? 'var(--lflister-primary)' : '#fff'));
                    $dot_border= $step['done'] ? 'var(--lflister-success)' : ($has_failed ? 'var(--lflister-danger)' : ($is_active ? 'var(--lflister-primary)' : 'var(--lflister-border)'));
                    $lbl_color = $step['done'] ? 'var(--lflister-success)' : ($has_failed ? 'var(--lflister-danger)' : ($is_active ? 'var(--lflister-text)' : 'var(--lflister-text-muted)'));
                    $lbl_weight= $is_active ? '700' : '600';
                ?>
                <div class="lflister-import-step<?php echo $step['done'] ? ' done' : ''; ?><?php echo $is_active ? ' active' : ''; ?>"
                     style="flex:1;display:flex;flex-direction:column;align-items:center;gap:8px;position:relative;z-index:1;">
                    <?php if ($si < $steps_total - 1): ?>
                    <div class="lflister-step-connector" style="background:<?php echo $step['done'] ? 'var(--lflister-success)' : 'var(--lflister-border)'; ?>;"></div>
                    <?php endif; ?>
                    <!-- Numbered circle -->
                    <div style="width:36px;height:36px;border-radius:50%;background:<?php echo esc_attr($dot_bg); ?>;border:2px solid <?php echo esc_attr($dot_border); ?>;display:flex;align-items:center;justify-content:center;box-shadow:<?php echo $is_active ? '0 0 0 4px rgba(99,102,241,.15)' : 'none'; ?>;transition:all .25s;">
                        <?php if ($step['done']): ?>
                            <span class="dashicons dashicons-yes" style="color:#fff;font-size:17px;width:17px;height:17px;"></span>
                        <?php elseif ($has_failed): ?>
                            <span class="dashicons dashicons-warning" style="color:#fff;font-size:14px;width:14px;height:14px;"></span>
                        <?php elseif ($is_active): ?>
                            <span class="dashicons <?php echo esc_attr($step['icon']); ?>" style="color:#fff;font-size:14px;width:14px;height:14px;"></span>
                        <?php else: ?>
                            <span style="font-size:12px;font-weight:700;color:var(--lflister-text-muted);"><?php echo esc_html($si + 1); ?></span>
                        <?php endif; ?>
                    </div>
                    <div style="text-align:center;padding:0 4px;">
                        <div style="font-size:11px;font-weight:<?php echo esc_attr($lbl_weight); ?>;color:<?php echo esc_attr($lbl_color); ?>;line-height:1.3;"><?php echo esc_html($step['label']); ?></div>
                        <div style="font-size:10px;color:var(--lflister-text-light);margin-top:2px;white-space:nowrap;"><?php echo esc_html($step['desc']); ?></div>
                    </div>
                    <?php if ($is_active): ?>
                    <span style="display:inline-block;width:6px;height:6px;border-radius:50%;background:var(--lflister-primary);animation:lflister-pulse 1.4s ease infinite;"></span>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Import History Timeline -->
        <?php
        // Goes through the single journal reader, which orders on `started`
        // (`created_at` is NULL on older rows) and knows every status bucket
        // ('success' is a synonym of 'ok').
        $recent_imports = LFLISTER_Sync::get_logs([
            'action_like' => 'import_',
            'per_page'    => 5,
            'page'        => 1,
        ])['items'];
        if (!empty($recent_imports)):
        ?>
        <div class="lflister-card" style="margin-bottom:20px;padding:16px 20px;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
                <div style="font-size:12px;font-weight:700;color:var(--lflister-text-muted);text-transform:uppercase;letter-spacing:.5px;"><?php esc_html_e('Import History', 'lafactory-lister-for-ebay'); ?></div>
                <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-sync-logs')); ?>" style="font-size:11px;color:var(--lflister-primary);text-decoration:none;"><?php esc_html_e('Full log', 'lafactory-lister-for-ebay'); ?></a>
            </div>
            <!-- Timeline -->
            <div style="position:relative;padding-left:32px;">
                <!-- Vertical line -->
                <div style="position:absolute;left:11px;top:6px;bottom:6px;width:2px;background:var(--lflister-border-light);border-radius:1px;"></div>
                <?php
                // The timeline reads the journal as it is:
                // the status through its 5 buckets ('success' is a synonym of
                // 'ok', and 'skipped' is not an error);
                // the error text from `errors` / `details`, since lflister_sync_log
                // has no `message` column;
                // the date and duration from `started` and `duration_ms`, since
                // `created_at` is NULL on older rows.
                $_bucket_ui = [
                    LFLISTER_Sync::STATUS_OK      => ['var(--lflister-success)', 'var(--lflister-success-bg)', 'dashicons-yes-alt',      __('Success', 'lafactory-lister-for-ebay')],
                    LFLISTER_Sync::STATUS_SKIPPED => ['var(--lflister-text-muted)', 'var(--lflister-bg)',      'dashicons-minus',        __('Nothing to do', 'lafactory-lister-for-ebay')],
                    LFLISTER_Sync::STATUS_WARNING => ['var(--lflister-warning)', 'var(--lflister-warning-bg)', 'dashicons-warning',      __('Warning', 'lafactory-lister-for-ebay')],
                    LFLISTER_Sync::STATUS_RUNNING => ['var(--lflister-primary)', 'var(--lflister-primary-bg)', 'dashicons-update',       __('Running', 'lafactory-lister-for-ebay')],
                    LFLISTER_Sync::STATUS_ERROR   => ['var(--lflister-danger)',  'var(--lflister-danger-bg)',  'dashicons-dismiss',      __('Error', 'lafactory-lister-for-ebay')],
                ];
                $_action_label = [
                    LFLISTER_Import::LOG_ORDERS   => __('Order import', 'lafactory-lister-for-ebay'),
                    LFLISTER_Import::LOG_QUEUE    => __('Listing fetch', 'lafactory-lister-for-ebay'),
                    LFLISTER_Import::LOG_PRODUCTS => __('Product import', 'lafactory-lister-for-ebay'),
                ];
                ?>
                <?php foreach ($recent_imports as $ri => $rimport):
                    $bucket       = LFLISTER_Sync::classify($rimport);
                    [$dot_color, $dot_bg, $icon, $status_label] = $_bucket_ui[$bucket] ?? $_bucket_ui[LFLISTER_Sync::STATUS_ERROR];
                    $is_ok        = ($bucket === LFLISTER_Sync::STATUS_OK);
                    $orders_count = (int)($rimport['orders_imported'] ?? 0);
                    $ms           = (int)($rimport['duration_ms'] ?? 0);
                    $duration     = $ms > 0
                        ? ($ms < 1000
                            ? sprintf(/* translators: %d: duration in milliseconds */ __('%d ms', 'lafactory-lister-for-ebay'), $ms)
                            : sprintf(/* translators: %s: duration in seconds */ __('%s s', 'lafactory-lister-for-ebay'), number_format_i18n($ms / 1000, 1)))
                        : '';
                    $ran_at       = (int)($rimport['started'] ?? 0);
                    $error_text   = trim((string)($rimport['errors'] ?? ''));
                    $detail_text  = trim((string)($rimport['details'] ?? ''));
                    $action_label = $_action_label[$rimport['action']] ?? $rimport['action'];
                    $is_first     = ($ri === 0);
                ?>
                <div style="position:relative;margin-bottom:<?php echo $ri < count($recent_imports) - 1 ? '16' : '0'; ?>px;display:flex;align-items:flex-start;gap:12px;">
                    <!-- Dot -->
                    <div style="position:absolute;left:-32px;top:2px;width:24px;height:24px;border-radius:50%;background:<?php echo esc_attr($dot_bg); ?>;border:2px solid <?php echo esc_attr($dot_color); ?>;display:flex;align-items:center;justify-content:center;flex-shrink:0;<?php echo $is_first ? 'box-shadow:0 0 0 3px ' . ($is_ok ? '#dcfce7' : '#fee2e2') . ';' : ''; ?>">
                        <span class="dashicons <?php echo esc_attr($icon); ?>" style="font-size:12px;width:12px;height:12px;color:<?php echo esc_attr($dot_color); ?>;"></span>
                    </div>
                    <!-- Content -->
                    <div style="flex:1;min-width:0;background:<?php echo $is_first ? 'var(--lflister-bg)' : 'transparent'; ?>;border:<?php echo $is_first ? '1px solid var(--lflister-border-light)' : 'none'; ?>;border-radius:var(--lflister-radius-sm);padding:<?php echo $is_first ? '10px 12px' : '0'; ?>;">
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                            <span style="font-size:12px;font-weight:<?php echo $is_first ? '700' : '600'; ?>;color:var(--lflister-text);">
                                <?php echo esc_html($action_label); ?>
                            </span>
                            <?php if ($orders_count > 0): ?>
                                <span style="font-size:11px;font-weight:700;background:var(--lflister-primary-bg);color:var(--lflister-primary);padding:1px 7px;border-radius:20px;">
                                    <?php /* translators: %d: number of orders */ printf(esc_html(_n('%d order', '%d orders', $orders_count, 'lafactory-lister-for-ebay')), (int)$orders_count); ?>
                                </span>
                            <?php endif; ?>
                            <?php if ($duration): ?>
                                <span style="font-size:10px;color:var(--lflister-text-muted);">
                                    <span class="dashicons dashicons-clock" style="font-size:10px;width:10px;height:10px;margin-top:1px;"></span>
                                    <?php echo esc_html($duration); ?>
                                </span>
                            <?php endif; ?>
                            <span style="font-size:11px;padding:1px 7px;border-radius:20px;font-weight:600;background:<?php echo esc_attr($dot_bg); ?>;color:<?php echo esc_attr($dot_color); ?>;">
                                <?php echo esc_html($status_label); ?>
                            </span>
                        </div>
                        <div style="font-size:11px;color:var(--lflister-text-muted);margin-top:3px;display:flex;align-items:center;gap:8px;">
                            <span><?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $ran_at)); ?></span>
                            <span style="color:var(--lflister-text-light);">&bull; <?php /* translators: %s: time since the run, such as "3 hours" */ printf(esc_html__('%s ago', 'lafactory-lister-for-ebay'), esc_html(human_time_diff($ran_at, time()))); ?></span>
                        </div>
                        <?php if ($error_text !== ''): ?>
                            <div style="font-size:11px;color:var(--lflister-danger);margin-top:4px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?php echo esc_attr($error_text); ?>">
                                <?php echo esc_html(wp_trim_words($error_text, 14)); ?>
                            </div>
                        <?php elseif ($detail_text !== ''): ?>
                            <div style="font-size:11px;color:var(--lflister-text-muted);margin-top:4px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="<?php echo esc_attr($detail_text); ?>">
                                <?php echo esc_html(wp_trim_words($detail_text, 14)); ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="lflister-grid-2">
            <div class="lflister-card lflister-card-primary">
                <h2><span class="dashicons dashicons-cart"></span><?php esc_html_e('Import eBay Orders', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Fetch completed orders from eBay and create them in WooCommerce. Existing orders are skipped automatically.', 'lafactory-lister-for-ebay'); ?></p>

                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:16px;">
                    <div>
                        <label class="lflister-form-label" style="margin-bottom:4px;" for="lflister-import-days"><?php esc_html_e('Look back (days)', 'lafactory-lister-for-ebay'); ?></label>
                        <?php // the field starts from the persisted choice, and persists it on every change.?>
                        <input type="number" id="lflister-import-days" value="<?php echo esc_attr(LFLISTER_Import::lookback_days_display()); ?>" min="1" max="90"
                               style="width:90px;height:34px;font-size:13px;border-radius:6px;border:1px solid var(--lflister-border);padding:0 8px;">
                    </div>
                </div>

                <button type="button" class="lflister-btn lflister-btn-primary lflister-import-orders">
                    <span class="dashicons dashicons-download" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                    <?php esc_html_e('Import Orders Now', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div class="lflister-import-result" style="margin-top:12px;"></div>
                <!-- Error troubleshooting card (shown on JS error) -->
                <div class="lflister-import-error-card" style="display:none;margin-top:14px;padding:14px 16px;background:var(--lflister-danger-bg);border:1px solid #fecaca;border-radius:var(--lflister-radius);border-left:4px solid var(--lflister-danger);">
                    <div style="font-weight:700;font-size:13px;color:#991b1b;margin-bottom:8px;"><?php esc_html_e('Import Failed - Troubleshooting Steps', 'lafactory-lister-for-ebay'); ?></div>
                    <ol style="margin:0;padding-left:18px;font-size:12px;color:#7f1d1d;line-height:1.9;">
                        <li><?php esc_html_e('Verify eBay account is connected (Settings > Accounts)', 'lafactory-lister-for-ebay'); ?></li>
                        <li><?php esc_html_e('Check API credentials are valid (Settings > API & Auth)', 'lafactory-lister-for-ebay'); ?></li>
                        <li><?php esc_html_e('Try reducing the lookback period to 7 days', 'lafactory-lister-for-ebay'); ?></li>
                        <li><?php esc_html_e('Check PHP max_execution_time (recommend: 120s+)', 'lafactory-lister-for-ebay'); ?></li>
                    </ol>
                    <div style="margin-top:10px;display:flex;gap:8px;">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-settings&tab=accounts')); ?>" class="lflister-btn lflister-btn-danger lflister-btn-sm"><?php esc_html_e('Check Account', 'lafactory-lister-for-ebay'); ?></a>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-sync-logs')); ?>" class="lflister-btn lflister-btn-ghost lflister-btn-sm"><?php esc_html_e('View Logs', 'lafactory-lister-for-ebay'); ?></a>
                    </div>
                </div>
            </div>

            <div class="lflister-card" style="background:var(--lflister-bg);">
                <h2><span class="dashicons dashicons-info"></span><?php esc_html_e('How It Works', 'lafactory-lister-for-ebay'); ?></h2>
                <ul style="margin:0;padding:0;list-style:none;">
                    <?php
                    $steps = [
                        ['icon' => 'dashicons-download', 'text' => __('Orders are fetched from eBay via the Fulfillment API', 'lafactory-lister-for-ebay')],
                        ['icon' => 'dashicons-tag',       'text' => __('Matched to WooCommerce products by SKU or eBay item ID', 'lafactory-lister-for-ebay')],
                        ['icon' => 'dashicons-cart',      'text' => __('New WooCommerce orders are created with eBay metadata', 'lafactory-lister-for-ebay')],
                        ['icon' => 'dashicons-yes-alt',   'text' => __('Duplicate imports are automatically skipped', 'lafactory-lister-for-ebay')],
                    ];
                    foreach ($steps as $i => $step):
                    ?>
                    <li style="display:flex;align-items:flex-start;gap:10px;padding:10px 0;<?php echo $i > 0 ? 'border-top:1px solid var(--lflister-border-light);' : ''; ?>">
                        <div style="width:28px;height:28px;background:var(--lflister-primary-bg);border-radius:6px;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;">
                            <span class="dashicons <?php echo esc_attr($step['icon']); ?>" style="color:var(--lflister-primary);font-size:14px;width:14px;height:14px;"></span>
                        </div>
                        <span style="font-size:13px;color:var(--lflister-text);line-height:1.5;"><?php echo esc_html($step['text']); ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

    <?php elseif ($tab === 'products'): ?>

        <div class="lflister-grid-2">
            <div class="lflister-card lflister-card-primary">
                <h2><span class="dashicons dashicons-products"></span><?php esc_html_e('Import eBay Products', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Fetch your active eBay listings and create them as WooCommerce products. Two-step process: first queue, then import.', 'lafactory-lister-for-ebay'); ?></p>
                <p style="font-size:12px;color:var(--lflister-text-muted);margin-top:-6px;">
                    <span class="dashicons dashicons-info-outline" style="font-size:13px;width:13px;height:13px;"></span>
                    <?php esc_html_e('Scope: the listings active on eBay now, found by end date (next 119 days) and by start date (last 119 days), page by page. Ended listings are skipped.', 'lafactory-lister-for-ebay'); ?>
                </p>

                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px;">
                    <div>
                        <div style="font-size:12px;font-weight:600;color:var(--lflister-text-muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;"><?php esc_html_e('Step 1', 'lafactory-lister-for-ebay'); ?></div>
                        <button type="button" class="lflister-btn lflister-btn-outline-primary lflister-queue-items">
                            <span class="dashicons dashicons-download" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                            <?php esc_html_e('Fetch Items from eBay', 'lafactory-lister-for-ebay'); ?>
                        </button>
                    </div>
                    <div>
                        <div style="font-size:12px;font-weight:600;color:var(--lflister-text-muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;"><?php esc_html_e('Step 2', 'lafactory-lister-for-ebay'); ?></div>
                        <button type="button" class="lflister-btn lflister-btn-primary lflister-process-queue">
                            <span class="dashicons dashicons-update" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                            <?php esc_html_e('Process Import Queue', 'lafactory-lister-for-ebay'); ?>
                        </button>
                    </div>
                </div>
                <div class="lflister-import-result"></div>
            </div>

            <div class="lflister-card" style="background:var(--lflister-bg);">
                <h2><span class="dashicons dashicons-chart-bar"></span><?php esc_html_e('Queue Status', 'lafactory-lister-for-ebay'); ?></h2>
                <?php if ($queue['total'] > 0): ?>
                    <div style="margin-bottom:12px;">
                        <div style="font-size:32px;font-weight:800;color:var(--lflister-text);letter-spacing:-0.03em;"><?php echo (int)$queue['total']; ?></div>
                        <div style="font-size:12px;font-weight:600;color:var(--lflister-text-muted);text-transform:uppercase;letter-spacing:.6px;"><?php esc_html_e('Items in Queue', 'lafactory-lister-for-ebay'); ?></div>
                    </div>
                    <a href="<?php echo esc_url(add_query_arg('lflister_account_id', $import_account_id, admin_url('admin.php?page=lflister-import&tab=queue'))); ?>" class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                        <?php esc_html_e('View Queue', 'lafactory-lister-for-ebay'); ?> &rarr;
                    </a>
                <?php else: ?>
                    <div class="lflister-empty" style="padding:20px;">
                        <div class="lflister-empty-icon"><span class="dashicons dashicons-list-view" style="margin:0;color:#94a3b8;font-size:24px;width:24px;height:24px;"></span></div>
                        <p style="font-size:13px;"><?php esc_html_e('Queue is empty. Click "Fetch Items from eBay" to populate it.', 'lafactory-lister-for-ebay'); ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    <?php elseif ($tab === 'queue'): ?>

        <?php if (empty($queue['items'])): ?>
            <div class="lflister-card">
                <div class="lflister-empty">
                    <div class="lflister-empty-icon"><span class="dashicons dashicons-list-view" style="margin:0;color:#94a3b8;font-size:28px;width:28px;height:28px;"></span></div>
                    <h3><?php esc_html_e('Queue is empty', 'lafactory-lister-for-ebay'); ?></h3>
                    <p><?php esc_html_e('Use the Products tab to fetch items from eBay first.', 'lafactory-lister-for-ebay'); ?></p>
                    <a href="<?php echo esc_url(add_query_arg('lflister_account_id', $import_account_id, admin_url('admin.php?page=lflister-import&tab=products'))); ?>" class="lflister-btn lflister-btn-primary">
                        <?php esc_html_e('Go to Products', 'lafactory-lister-for-ebay'); ?>
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="lflister-table-wrap">
                <table class="lflister-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('eBay Item ID', 'lafactory-lister-for-ebay'); ?></th>
                            <th><?php esc_html_e('Title', 'lafactory-lister-for-ebay'); ?></th>
                            <th style="width:100px;"><?php esc_html_e('Price', 'lafactory-lister-for-ebay'); ?></th>
                            <th style="width:60px;text-align:center;"><?php esc_html_e('Qty', 'lafactory-lister-for-ebay'); ?></th>
                            <th style="width:100px;"><?php esc_html_e('Status', 'lafactory-lister-for-ebay'); ?></th>
                            <th style="width:120px;"><?php esc_html_e('Import Status', 'lafactory-lister-for-ebay'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($queue['items'] as $item): ?>
                        <tr>
                            <td><span style="font-family:monospace;font-size:12px;color:var(--lflister-text-muted);"><?php echo esc_html($item['ebay_item_id']); ?></span></td>
                            <td class="lflister-truncate"><?php echo esc_html($item['title']); ?></td>
                            <td style="font-weight:600;"><?php echo esc_html($item['currency'] . ' ' . number_format_i18n((float)$item['price'], 2)); ?></td>
                            <td style="text-align:center;"><?php echo (int)$item['quantity']; ?></td>
                            <td><span class="lflister-badge lflister-badge-active"><?php echo esc_html($item['status']); ?></span></td>
                            <td>
                                <?php
                                $import_labels = [
                                    'imported' => __('Imported', 'lafactory-lister-for-ebay'),
                                    'pending'  => __('Waiting', 'lafactory-lister-for-ebay'),
                                    'error'    => __('Error', 'lafactory-lister-for-ebay'),
                                ];
                                ?>
                                <span class="lflister-badge lflister-badge-<?php echo esc_attr($item['import_status'] === 'imported' ? 'active' : ($item['import_status'] === 'pending' ? 'pending' : 'error')); ?>">
                                    <?php echo esc_html($import_labels[$item['import_status']] ?? $item['import_status']); ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (($queue['pages'] ?? 1) > 1): ?>
                <nav class="lflister-pagination" aria-label="<?php esc_attr_e('Queue pagination', 'lafactory-lister-for-ebay'); ?>">
                    <?php echo wp_kses_post(paginate_links([
                        'base'     => LFLISTER_View_Args::sign(add_query_arg('paged', '%#%')),
                        'format'   => '',
                        'current'  => (int)($queue['page'] ?? 1),
                        'total'    => (int)$queue['pages'],
                        'mid_size' => 2,
                    ])); ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>

    <?php endif; ?>

    </div>
</div>
