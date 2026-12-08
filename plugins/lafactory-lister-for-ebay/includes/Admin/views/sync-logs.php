<?php defined('ABSPATH') || exit; ?>
<div class="wrap lflister-wrap">

    <!-- Page Header -->
    <div class="lflister-page-header">
        <div class="lflister-page-header-left">
            <div class="lflister-page-icon" style="background:linear-gradient(135deg,var(--lflister-primary),var(--lflister-accent));">
                <span class="dashicons dashicons-list-view"></span>
            </div>
            <div>
                <h1 class="lflister-page-title"><?php esc_html_e('Sync Logs', 'lafactory-lister-for-ebay'); ?></h1>
                <?php
                $showing_count = count($result['items'] ?? []);
                $total_count   = $result['total'] ?? $showing_count;
                if ($showing_count < $total_count) {
                    /* translators: 1: number of entries shown, 2: total number of entries */
                    $subtitle = sprintf(__('Showing %1$s of %2$s log entries', 'lafactory-lister-for-ebay'), number_format_i18n($showing_count), number_format_i18n($total_count));
                } else {
                    /* translators: %s: number of log entries */
                    $subtitle = sprintf(_n('%s log entry', '%s log entries', (int)$total_count, 'lafactory-lister-for-ebay'), number_format_i18n($total_count));
                }
                ?>
                <p class="lflister-page-subtitle"><?php echo esc_html($subtitle); ?></p>
            </div>
        </div>
        <div class="lflister-page-header-right">
            <!-- Status filter, with an aria-label and a visually hidden label. -->
            <?php
            // The status filter works server-side, on the same vocabulary as
            // the counters (log_status=ok|warning|error|running).
            $cur_status = LFLISTER_View_Args::key('log_status');
            $status_opts = [
                ''                       => __('All statuses', 'lafactory-lister-for-ebay'),
                LFLISTER_Sync::STATUS_OK      => __('Success only', 'lafactory-lister-for-ebay'),
                LFLISTER_Sync::STATUS_SKIPPED => __('Nothing to do', 'lafactory-lister-for-ebay'),
                LFLISTER_Sync::STATUS_WARNING => __('Warnings only', 'lafactory-lister-for-ebay'),
                LFLISTER_Sync::STATUS_ERROR   => __('Errors only', 'lafactory-lister-for-ebay'),
                LFLISTER_Sync::STATUS_RUNNING => __('Running', 'lafactory-lister-for-ebay'),
            ];
            ?>
            <label for="lflister-logs-status-filter" class="screen-reader-text"><?php esc_html_e('Filter by status', 'lafactory-lister-for-ebay'); ?></label>
            <select id="lflister-logs-status-filter" aria-label="<?php esc_attr_e('Filter sync logs by status', 'lafactory-lister-for-ebay'); ?>" style="height:32px;font-size:12px;border-radius:6px;border:1px solid var(--lflister-border);padding:0 8px;color:var(--lflister-text);background:var(--lflister-surface);">
                <?php foreach ($status_opts as $val => $label): ?>
                    <option value="<?php echo esc_attr($val); ?>" <?php selected($cur_status, $val); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>
            <!-- Export sync logs as CSV -->
            <button type="button" id="lflister-export-logs-csv" class="lflister-btn lflister-btn-ghost lflister-btn-sm" title="<?php esc_attr_e('Download sync log as CSV', 'lafactory-lister-for-ebay'); ?>">
                <span class="dashicons dashicons-download" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Export CSV', 'lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-clean-logs">
                <span class="dashicons dashicons-clock" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Clean old logs', 'lafactory-lister-for-ebay'); ?>
            </button>
            <!-- Clear All Logs with confirmation -->
            <button type="button" id="lflister-clear-all-logs-btn" class="lflister-btn lflister-btn-ghost lflister-btn-sm" style="border-color:#dc2626;color:#dc2626;" title="<?php esc_attr_e('Delete all log entries permanently', 'lafactory-lister-for-ebay'); ?>">
                <span class="dashicons dashicons-trash" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Clear All Logs', 'lafactory-lister-for-ebay'); ?>
            </button>
            <!-- Auto-refresh toggle -->
            <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:var(--lflister-text-muted);cursor:pointer;" title="<?php esc_attr_e('Automatically refresh log every 15 seconds', 'lafactory-lister-for-ebay'); ?>">
                <input type="checkbox" id="lflister-autrefresh-toggle" style="accent-color:var(--lflister-primary);">
                <?php esc_html_e('Auto-refresh', 'lafactory-lister-for-ebay'); ?>
            </label>
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-tools')); ?>" class="lflister-btn lflister-btn-primary lflister-btn-sm">
                <span class="dashicons dashicons-update" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Run Sync', 'lafactory-lister-for-ebay'); ?>
            </a>
        </div>
    </div>

    <?php LFLISTER_Admin::show_notice(); ?>

    <?php
    // These chips point at the same server-side filter as the dropdown.
    // Hiding <tr> elements in JavaScript would only filter the rows of the
    // current page, not the errors of the whole journal. Rendered by one
    // closure, so the chips stay reachable when a filter matches nothing.
    $pills = [
        ''                       => __('All', 'lafactory-lister-for-ebay'),
        LFLISTER_Sync::STATUS_OK      => __('Success', 'lafactory-lister-for-ebay'),
        LFLISTER_Sync::STATUS_SKIPPED => __('Nothing to do', 'lafactory-lister-for-ebay'),
        LFLISTER_Sync::STATUS_WARNING => __('Warnings', 'lafactory-lister-for-ebay'),
        LFLISTER_Sync::STATUS_ERROR   => __('Errors', 'lafactory-lister-for-ebay'),
    ];
    $pill_colors = [
        LFLISTER_Sync::STATUS_OK      => 'color:var(--lflister-success);border-color:var(--lflister-success);',
        LFLISTER_Sync::STATUS_WARNING => 'color:var(--lflister-warning);border-color:var(--lflister-warning);',
        LFLISTER_Sync::STATUS_ERROR   => 'color:var(--lflister-danger);border-color:var(--lflister-danger);',
    ];
    $pill_base = LFLISTER_View_Args::sign(remove_query_arg(['log_status', 'paged']));
    $lflister_render_pills = static function () use ($pills, $pill_colors, $pill_base, $cur_status) {
        ?>
        <div style="display:flex;gap:6px;">
            <?php foreach ($pills as $val => $label): ?>
                <a class="lflister-filter-pill<?php echo $cur_status === $val ? ' active' : ''; ?>"
                   href="<?php echo esc_url($val ? add_query_arg('log_status', $val, $pill_base) : $pill_base); ?>"
                   <?php echo $cur_status === $val ? 'aria-current="page"' : ''; ?>
                   style="<?php echo esc_attr($pill_colors[$val] ?? ''); ?>"><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </div>
        <?php
    };
    ?>

    <?php if (empty($result['items']) && $cur_status !== ''): ?>
        <div class="lflister-toolbar" style="padding:10px 0;">
            <?php $lflister_render_pills(); ?>
        </div>
        <div class="lflister-card">
            <div class="lflister-empty">
                <div class="lflister-empty-icon"><span class="dashicons dashicons-filter" style="margin:0;color:#94a3b8;font-size:28px;width:28px;height:28px;"></span></div>
                <h3><?php esc_html_e('No log entries match this filter', 'lafactory-lister-for-ebay'); ?></h3>
                <p><?php esc_html_e('The sync journal holds no entry with this status. Clear the filter to see every entry.', 'lafactory-lister-for-ebay'); ?></p>
                <a href="<?php echo esc_url($pill_base); ?>" class="lflister-btn lflister-btn-primary">
                    <?php esc_html_e('Show all statuses', 'lafactory-lister-for-ebay'); ?>
                </a>
            </div>
        </div>
    <?php elseif (empty($result['items'])): ?>
        <div class="lflister-card">
            <div class="lflister-empty">
                <div class="lflister-empty-icon"><span class="dashicons dashicons-list-view" style="margin:0;color:#94a3b8;font-size:28px;width:28px;height:28px;"></span></div>
                <h3><?php esc_html_e('No sync logs yet', 'lafactory-lister-for-ebay'); ?></h3>
                <p><?php esc_html_e('Sync logs appear after the first sync runs. Use the Tools page to trigger a manual sync.', 'lafactory-lister-for-ebay'); ?></p>
                <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-tools')); ?>" class="lflister-btn lflister-btn-primary">
                    <span class="dashicons dashicons-admin-tools" style="font-size:15px;width:15px;height:15px;margin-top:1px;"></span>
                    <?php esc_html_e('Go to Tools', 'lafactory-lister-for-ebay'); ?>
                </a>
            </div>
        </div>
    <?php else: ?>

        <?php
        // Summary stats (true success = status=ok AND no errors field).
        //
        // These totals are SQL aggregates over the whole filtered journal
        // (LFLISTER_Sync::get_stats), not a loop over $result['items'], which only
        // holds the current page. $result['items'] stays reserved for the TABLE below.
        $stats = isset($stats) && is_array($stats)
            ? $stats
            : (class_exists('LFLISTER_Sync') ? LFLISTER_Sync::get_stats() : []);
        $total_ok       = (int)($stats['ok']       ?? 0);
        $total_skipped  = (int)($stats['skipped']  ?? 0);
        $total_warnings = (int)($stats['warnings'] ?? 0);
        $total_errors   = (int)($stats['errors']   ?? 0);
        $total_running  = (int)($stats['running']  ?? 0);
        $total_products = (int)($stats['products'] ?? 0);
        $total_orders   = (int)($stats['orders']   ?? 0);
        ?>

        <!-- Enhanced Summary with success rate ring -->
        <?php
        $total_runs = (int)($stats['total'] ?? ($total_ok + $total_errors + $total_running));
        // the rate is computed on the runs that DID something. Counting
        // the "nothing to do" runs in the denominator would display
        // "0% Success" to a fresh install where nothing has failed.
        $rated_runs   = $total_ok + $total_warnings + $total_errors;
        $success_rate = $rated_runs > 0 ? round($total_ok / $rated_runs * 100) : 100;
        $ring_color = $success_rate >= 90 ? '#059669' : ($success_rate >= 70 ? '#f59e0b' : '#ef4444');
        $ring_circ = 2 * M_PI * 36; // r=36
        $ring_fill = $ring_circ * ($success_rate / 100);
        ?>
        <div style="display:grid;grid-template-columns:auto 1fr;gap:24px;margin-bottom:20px;" class="lflister-card" id="lflister-logs-summary">
            <!-- Ring chart -->
            <div style="display:flex;flex-direction:column;align-items:center;justify-content:center;padding:8px 16px;border-right:1px solid var(--lflister-border);">
                <div style="position:relative;width:88px;height:88px;">
                    <svg class="lflister-ring-svg lflister-ring-animate" width="88" height="88" viewBox="0 0 88 88" data-pct="<?php echo esc_attr($success_rate); ?>">
                        <circle class="track" cx="44" cy="44" r="36"/>
                        <circle class="fill <?php echo $success_rate >= 90 ? 'green' : ($success_rate >= 70 ? 'orange' : 'red'); ?>"
                                cx="44" cy="44" r="36"
                                stroke-dasharray="<?php echo esc_attr(round($ring_circ, 2)); ?>"
                                stroke-dashoffset="<?php echo esc_attr(round($ring_circ - $ring_fill, 2)); ?>"/>
                    </svg>
                    <div style="position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;">
                        <div style="font-size:18px;font-weight:800;color:<?php echo esc_attr($ring_color); ?>;"><?php echo esc_html($success_rate); ?>%</div>
                        <div style="font-size:9px;font-weight:600;color:var(--lflister-text-muted);text-transform:uppercase;letter-spacing:.5px;"><?php esc_html_e('Success', 'lafactory-lister-for-ebay'); ?></div>
                    </div>
                </div>
                <div style="font-size:11px;color:var(--lflister-text-muted);margin-top:4px;"><?php
                    printf(
                        /* translators: %s: number of runs */
                        esc_html(_n('%s total run', '%s total runs', $total_runs, 'lafactory-lister-for-ebay')),
                        esc_html(number_format_i18n($total_runs))
                    );
                ?></div>
            </div>
            <!-- Stats grid. Strong foreground (var(--lflister-text)) on pastel backgrounds to meet AA contrast. -->
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:12px;align-content:center;padding:8px 0;">
                <div style="text-align:center;padding:10px;background:var(--lflister-success-bg);border-radius:var(--lflister-radius-sm);border:1px solid var(--lflister-success);">
                    <div style="font-size:22px;font-weight:800;color:var(--lflister-text);"><?php echo esc_html($total_ok); ?></div>
                    <div style="font-size:11px;color:var(--lflister-text);font-weight:700;"><?php esc_html_e('Successful', 'lafactory-lister-for-ebay'); ?></div>
                </div>
                <?php // A degraded run (inventory out of sync, offer
                      // partially processed) is neither a success nor a failure,
                      // so the 'warning' status has its own tile.?>
                <?php // A "nothing to do" run (no eBay account connected) has its
                      // own tile, so a fresh install does not show it as an error.?>
                <?php if ($total_skipped > 0): ?>
                <div style="text-align:center;padding:10px;background:var(--lflister-bg);border-radius:var(--lflister-radius-sm);border:1px solid var(--lflister-border);">
                    <div style="font-size:22px;font-weight:800;color:var(--lflister-text);"><?php echo esc_html(number_format_i18n($total_skipped)); ?></div>
                    <div style="font-size:11px;color:var(--lflister-text);font-weight:700;"><?php esc_html_e('Nothing to do', 'lafactory-lister-for-ebay'); ?></div>
                </div>
                <?php endif; ?>
                <?php if ($total_warnings > 0): ?>
                <div style="text-align:center;padding:10px;background:var(--lflister-warning-bg);border-radius:var(--lflister-radius-sm);border:1px solid var(--lflister-warning);">
                    <div style="font-size:22px;font-weight:800;color:var(--lflister-text);"><?php echo esc_html($total_warnings); ?></div>
                    <div style="font-size:11px;color:var(--lflister-text);font-weight:700;"><?php esc_html_e('Warnings', 'lafactory-lister-for-ebay'); ?></div>
                </div>
                <?php endif; ?>
                <?php if ($total_errors > 0): ?>
                <div style="text-align:center;padding:10px;background:var(--lflister-danger-bg);border-radius:var(--lflister-radius-sm);border:1px solid var(--lflister-danger);">
                    <div style="font-size:22px;font-weight:800;color:var(--lflister-text);"><?php echo esc_html($total_errors); ?></div>
                    <div style="font-size:11px;color:var(--lflister-text);font-weight:700;"><?php esc_html_e('Errors', 'lafactory-lister-for-ebay'); ?></div>
                </div>
                <?php endif; ?>
                <?php if ($total_running > 0): ?>
                <div style="text-align:center;padding:10px;background:var(--lflister-warning-bg);border-radius:var(--lflister-radius-sm);border:1px solid var(--lflister-warning);">
                    <div style="font-size:22px;font-weight:800;color:var(--lflister-text);"><?php echo esc_html($total_running); ?></div>
                    <div style="font-size:11px;color:var(--lflister-text);font-weight:700;"><?php esc_html_e('Running', 'lafactory-lister-for-ebay'); ?></div>
                </div>
                <?php endif; ?>
                <div style="text-align:center;padding:10px;background:var(--lflister-bg);border-radius:var(--lflister-radius-sm);border:1px solid var(--lflister-border);">
                    <div style="font-size:22px;font-weight:800;color:var(--lflister-text);"><?php echo esc_html(number_format_i18n($total_products)); ?></div>
                    <div style="font-size:11px;color:var(--lflister-text);font-weight:700;"><?php esc_html_e('Products', 'lafactory-lister-for-ebay'); ?></div>
                </div>
                <div style="text-align:center;padding:10px;background:var(--lflister-bg);border-radius:var(--lflister-radius-sm);border:1px solid var(--lflister-border);">
                    <div style="font-size:22px;font-weight:800;color:var(--lflister-text);"><?php echo esc_html(number_format_i18n($total_orders)); ?></div>
                    <div style="font-size:11px;color:var(--lflister-text);font-weight:700;"><?php esc_html_e('Orders', 'lafactory-lister-for-ebay'); ?></div>
                </div>
            </div>
        </div>

    <!-- / Sync timeline bar chart -->
    <?php
    // The series come from LFLISTER_Sync::get_daily_activity(14), an SQL aggregation
    // over the real last 14 days, not from $result['items'], which only holds the
    // rows of the current page. The ok/warning/error classification is the one
    // from LFLISTER_Sync, so 'success' and 'ok' land in the same bucket.
    $activity = isset($activity) && is_array($activity)
        ? $activity
        : (class_exists('LFLISTER_Sync') ? LFLISTER_Sync::get_daily_activity(14) : []);

    // The "nothing to do" bucket has its own colour. Without it, the ticks
    // that ran with no connected account would vanish from the chart.
    $tl_max    = 0;
    foreach ($activity as $a) {
        $tl_max = max($tl_max, (int)$a['ok'] + (int)$a['skipped'] + (int)$a['warning'] + (int)$a['error']);
    }
    ?>
    <div class="lflister-card" style="margin-top:16px;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
            <h2 style="margin:0;font-size:15px;display:flex;align-items:center;gap:8px;">
                <span class="dashicons dashicons-chart-bar" style="font-size:16px;width:16px;height:16px;color:var(--lflister-primary);"></span>
                <?php esc_html_e('Sync Activity - Last 14 Days', 'lafactory-lister-for-ebay'); ?>
            </h2>
            <div style="display:flex;gap:12px;font-size:11px;color:var(--lflister-text-muted);">
                <span style="display:flex;align-items:center;gap:4px;"><span style="width:10px;height:10px;border-radius:2px;background:#059669;display:inline-block;"></span> <?php esc_html_e('Success', 'lafactory-lister-for-ebay'); ?></span>
                <span style="display:flex;align-items:center;gap:4px;"><span style="width:10px;height:10px;border-radius:2px;background:#94a3b8;display:inline-block;"></span> <?php esc_html_e('Nothing to do', 'lafactory-lister-for-ebay'); ?></span>
                <span style="display:flex;align-items:center;gap:4px;"><span style="width:10px;height:10px;border-radius:2px;background:#f59e0b;display:inline-block;"></span> <?php esc_html_e('Warning', 'lafactory-lister-for-ebay'); ?></span>
                <span style="display:flex;align-items:center;gap:4px;"><span style="width:10px;height:10px;border-radius:2px;background:#ef4444;display:inline-block;"></span> <?php esc_html_e('Error', 'lafactory-lister-for-ebay'); ?></span>
            </div>
        </div>
        <?php if ($tl_max === 0): ?>
            <?php // No run in the window: we SAY so, we do not leave an empty frame.?>
            <div class="lflister-empty" style="padding:24px 0;">
                <p style="margin:0;color:var(--lflister-text-muted);font-size:12px;">
                    <?php esc_html_e('No sync ran in the last 14 days.', 'lafactory-lister-for-ebay'); ?>
                </p>
            </div>
        <?php else: ?>
            <div style="height:160px;position:relative;">
                <?php
                // Stacked bars drawn on the server, one per day: no chart
                // library, nothing to load, and the same picture with JS off.
                ?>
                <div id="lflister-sync-timeline" style="display:flex;align-items:flex-end;gap:4px;height:100%;padding-top:4px;">
                    <?php foreach ($activity as $a):
                        $day_total = (int)$a['ok'] + (int)$a['skipped'] + (int)$a['warning'] + (int)$a['error'];
                        $scale     = $tl_max > 0 ? 130 / $tl_max : 0;
                        $title     = sprintf(
                            /* translators: 1: date, 2: success count, 3: nothing-to-do count, 4: warning count, 5: error count */
                            __('%1$s: %2$d success, %3$d nothing to do, %4$d warning, %5$d error', 'lafactory-lister-for-ebay'), $a['label'], (int)$a['ok'], (int)$a['skipped'], (int)$a['warning'], (int)$a['error']);
                    ?>
                    <div style="flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;gap:3px;" title="<?php echo esc_attr($title); ?>">
                        <div style="width:100%;display:flex;flex-direction:column-reverse;">
                            <?php if ((int)$a['ok'] > 0): ?><div style="height:<?php echo esc_attr(max(2, (int)round($a['ok'] * $scale))); ?>px;background:#059669;border-radius:0 0 3px 3px;"></div><?php endif; ?>
                            <?php if ((int)$a['skipped'] > 0): ?><div style="height:<?php echo esc_attr(max(2, (int)round($a['skipped'] * $scale))); ?>px;background:#94a3b8;"></div><?php endif; ?>
                            <?php if ((int)$a['warning'] > 0): ?><div style="height:<?php echo esc_attr(max(2, (int)round($a['warning'] * $scale))); ?>px;background:#f59e0b;"></div><?php endif; ?>
                            <?php if ((int)$a['error'] > 0): ?><div style="height:<?php echo esc_attr(max(2, (int)round($a['error'] * $scale))); ?>px;background:#ef4444;border-radius:3px 3px 0 0;"></div><?php endif; ?>
                            <?php if ($day_total === 0): ?><div style="height:2px;background:var(--lflister-border);"></div><?php endif; ?>
                        </div>
                        <div style="font-size:9px;color:var(--lflister-text-muted);white-space:nowrap;"><?php echo esc_html($a['label']); ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

        <!-- Sync Frequency Heatmap (hour-of-day x day-of-week) -->
        <?php
        // 7x24 matrix: days Mon-Sun, hours 0-23.
        // Aggregated in the database, like the 14-day chart, so the matrix
        // covers the whole journal and not only the current page.
        $heat = class_exists('LFLISTER_Sync')
            ? LFLISTER_Sync::get_hour_heatmap(28)
            : array_fill(0, 7, array_fill(0, 24, 0));
        $heat_max  = max(1, max(array_map('max', $heat)));
        $heat_days = [
            __('Mon', 'lafactory-lister-for-ebay'), __('Tue', 'lafactory-lister-for-ebay'), __('Wed', 'lafactory-lister-for-ebay'),
            __('Thu', 'lafactory-lister-for-ebay'), __('Fri', 'lafactory-lister-for-ebay'), __('Sat', 'lafactory-lister-for-ebay'),
            __('Sun', 'lafactory-lister-for-ebay'),
        ];
        ?>
        <div class="lflister-card" style="margin-top:16px;padding:14px 20px 16px;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
                <h2 style="margin:0;font-size:14px;font-weight:700;display:flex;align-items:center;gap:8px;">
                    <span class="dashicons dashicons-clock" style="font-size:15px;width:15px;height:15px;color:var(--lflister-primary);"></span>
                    <?php esc_html_e('Sync Frequency Heatmap', 'lafactory-lister-for-ebay'); ?>
                </h2>
                <div style="display:flex;align-items:center;gap:6px;font-size:10px;color:var(--lflister-text-muted);">
                    <span><?php esc_html_e('Less', 'lafactory-lister-for-ebay'); ?></span>
                    <?php foreach ([0.1, 0.3, 0.5, 0.75, 1.0] as $op): ?>
                        <span style="width:12px;height:12px;border-radius:2px;background:rgba(37,99,235,<?php echo esc_attr($op); ?>);display:inline-block;"></span>
                    <?php endforeach; ?>
                    <span><?php esc_html_e('More', 'lafactory-lister-for-ebay'); ?></span>
                </div>
            </div>
            <div style="overflow-x:auto;">
                <table style="border-collapse:collapse;font-size:10px;" aria-label="<?php esc_attr_e('Sync activity heatmap by day and hour', 'lafactory-lister-for-ebay'); ?>">
                    <thead>
                        <tr>
                            <th scope="col" style="width:28px;"><span class="screen-reader-text"><?php esc_html_e('Day of week', 'lafactory-lister-for-ebay'); ?></span></th>
                            <?php for ($h = 0; $h < 24; $h++): ?>
                                <th scope="col" style="width:16px;text-align:center;padding:0;color:var(--lflister-text-light,#94a3b8);font-weight:500;">
                                    <?php echo ($h % 6 === 0) ? esc_html(sprintf('%02d', $h)) : '<span class="screen-reader-text">' . esc_html(sprintf('%02d', $h)) . '</span>'; ?>
                                </th>
                            <?php endfor; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($heat as $d => $hours): ?>
                        <tr>
                            <td style="padding:1px 6px 1px 0;font-size:10px;color:var(--lflister-text-muted);font-weight:500;white-space:nowrap;"><?php echo esc_html($heat_days[$d]); ?></td>
                            <?php foreach ($hours as $h => $cnt): ?>
                                <?php $intensity = $cnt > 0 ? max(0.08, round($cnt / $heat_max, 2)) : 0; ?>
                                <td style="padding:1px;" title="<?php /* translators: 1: day of the week, 2: hour, 3: number of runs */ echo esc_attr(sprintf(_n('%1$s %2$s: %3$d run', '%1$s %2$s: %3$d runs', (int)$cnt, 'lafactory-lister-for-ebay'), $heat_days[$d], sprintf('%02d:00', $h), (int)$cnt)); ?>">
                                    <div style="width:14px;height:14px;border-radius:2px;background:<?php echo $cnt > 0 ? 'rgba(37,99,235,' . esc_attr($intensity) . ')' : 'var(--lflister-bg-dark)'; ?>;"></div>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Log filter toolbar -->
        <div class="lflister-toolbar" style="padding:10px 0;">
            <?php $lflister_render_pills(); ?>
            <div class="lflister-toolbar-right">
                <button type="button" id="lflister-collapse-errors" class="lflister-btn lflister-btn-ghost lflister-btn-sm" title="<?php esc_attr_e('Open or close every detail panel', 'lafactory-lister-for-ebay'); ?>">
                    <span class="dashicons dashicons-arrow-up-alt2" style="font-size:13px;width:13px;height:13px;"></span>
                    <?php esc_html_e('Expand / collapse', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div class="lflister-search-box" role="search">
                    <label for="lflister-logs-search" class="screen-reader-text"><?php esc_html_e('Search logs', 'lafactory-lister-for-ebay'); ?></label>
                    <input type="text" id="lflister-logs-search" aria-label="<?php esc_attr_e('Search sync logs', 'lafactory-lister-for-ebay'); ?>" placeholder="<?php esc_attr_e('Search logs...', 'lafactory-lister-for-ebay'); ?>">
                    <button type="button" aria-label="<?php esc_attr_e('Submit sync logs search', 'lafactory-lister-for-ebay'); ?>"><span class="dashicons dashicons-search" style="font-size:14px;width:14px;height:14px;" aria-hidden="true"></span></button>
                </div>
            </div>
        </div>

        <div class="lflister-table-wrap">
            <table class="lflister-table" id="lflister-logs-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Action', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:110px;"><?php esc_html_e('Status', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:90px;text-align:center;"><?php esc_html_e('Products', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:80px;text-align:center;"><?php esc_html_e('Orders', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:80px;"><?php esc_html_e('Duration', 'lafactory-lister-for-ebay'); ?></th>
                        <th class="lflister-col-date" style="width:150px;"><?php esc_html_e('Started', 'lafactory-lister-for-ebay'); ?></th>
                        <?php // The column shows `details` for healthy runs
                              // and `errors` for the others, hence "Details".?>
                        <th><?php esc_html_e('Details', 'lafactory-lister-for-ebay'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($result['items'] as $log):
                    // One single judge, LFLISTER_Sync::classify(): the status badge
                    // and the row colour read the same verdict, so a row never
                    // shows two contradicting states.
                    $bucket    = LFLISTER_Sync::classify($log);
                    $has_error = ($bucket === LFLISTER_Sync::STATUS_ERROR || $bucket === LFLISTER_Sync::STATUS_WARNING)
                                 && trim((string)($log['errors'] ?? '')) !== '';
                    $badge_class = [
                        LFLISTER_Sync::STATUS_OK      => 'active',
                        LFLISTER_Sync::STATUS_SKIPPED => 'neutral',
                        LFLISTER_Sync::STATUS_RUNNING => 'running',
                        LFLISTER_Sync::STATUS_WARNING => 'pending',
                        LFLISTER_Sync::STATUS_ERROR   => 'error',
                    ][$bucket] ?? 'error';
                ?>
                    <tr <?php echo $bucket === LFLISTER_Sync::STATUS_ERROR ? 'class="lflister-row-danger"' : ''; ?>
                        data-action="<?php echo esc_attr($log['action']); ?>"
                        data-status="<?php echo esc_attr($bucket); ?>"
                        data-products="<?php echo (int)$log['products_synced']; ?>"
                        data-orders="<?php echo (int)$log['orders_imported']; ?>"
                        data-duration-ms="<?php echo (int)$log['duration_ms']; ?>"
                        data-started="<?php echo esc_attr($log['started'] ? wp_date('Y-m-d H:i:s', (int)$log['started']) : ''); ?>"
                        data-details="<?php echo esc_attr(trim((string)($has_error ? $log['errors'] : ($log['details'] ?? '')))); ?>">
                        <td style="font-weight:500;"><?php echo esc_html($log['action']); ?></td>
                        <td>
                            <?php
                            // We display the BUCKET, not the raw value: 'ok' and
                            // 'success' are the same state and must read as one word.
                            $bucket_labels = [
                                LFLISTER_Sync::STATUS_OK      => __('OK', 'lafactory-lister-for-ebay'),
                                // "nothing to do" is shown as its own state,
                                // neither a success nor a failure.
                                LFLISTER_Sync::STATUS_SKIPPED => __('Nothing to do', 'lafactory-lister-for-ebay'),
                                LFLISTER_Sync::STATUS_RUNNING => __('Running', 'lafactory-lister-for-ebay'),
                                LFLISTER_Sync::STATUS_WARNING => __('Warning', 'lafactory-lister-for-ebay'),
                                LFLISTER_Sync::STATUS_ERROR   => __('Error', 'lafactory-lister-for-ebay'),
                            ];
                            ?>
                            <span class="lflister-badge lflister-badge-<?php echo esc_attr($badge_class); ?>"
                                  title="<?php echo esc_attr(sprintf(
                                      /* translators: %s: raw status value stored in the database */
                                      __('Stored status: %s', 'lafactory-lister-for-ebay'), (string)$log['status'])); ?>">
                                <?php echo esc_html($bucket_labels[$bucket] ?? $log['status']); ?>
                            </span>
                        </td>
                        <td style="text-align:center;font-weight:<?php echo $log['products_synced'] > 0 ? '600' : 'normal'; ?>;">
                            <?php echo (int)$log['products_synced'] ?: '-'; ?>
                        </td>
                        <td style="text-align:center;font-weight:<?php echo $log['orders_imported'] > 0 ? '600;color:var(--lflister-success)' : 'normal'; ?>;">
                            <?php echo (int)$log['orders_imported'] ?: '-'; ?>
                        </td>
                        <td style="font-size:12px;">
                            <?php if ($log['duration_ms']): ?>
                                <?php
                                // Performance context for duration
                                $dur_s    = $log['duration_ms'] / 1000;
                                $dur_str  = $dur_s < 1
                                    ? sprintf(/* translators: %d: duration in milliseconds */ __('%d ms', 'lafactory-lister-for-ebay'), (int)round($log['duration_ms']))
                                    : sprintf(/* translators: %s: duration in seconds */ __('%s s', 'lafactory-lister-for-ebay'), number_format_i18n($dur_s, 1));
                                $dur_cls  = $dur_s > 30 ? 'lflister-age-critical' : ($dur_s > 10 ? 'lflister-age-warn' : '');
                                ?>
                                <span class="<?php echo esc_attr($dur_cls); ?>" title="<?php echo $dur_s > 30 ? esc_attr__('Slow sync - may indicate API issues', 'lafactory-lister-for-ebay') : ($dur_s > 10 ? esc_attr__('Moderate sync time', 'lafactory-lister-for-ebay') : esc_attr__('Fast sync', 'lafactory-lister-for-ebay')); ?>">
                                    <?php echo esc_html($dur_str); ?>
                                </span>
                            <?php else: ?>
                                <span style="color:var(--lflister-text-light);">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="lflister-col-date" style="font-size:12px;">
                            <?php if ($log['started']): ?>
                                <div><?php echo esc_html(wp_date((string)get_option('date_format'), (int)$log['started'])); ?></div>
                                <div style="color:var(--lflister-text-light);"><?php echo esc_html(wp_date('H:i:s', (int)$log['started'])); ?></div>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($has_error):
                                $err = $log['errors'];
                                $is_auth  = stripos($err,'auth')!==false||stripos($err,'token')!==false||stripos($err,'expired')!==false;
                                $is_limit = stripos($err,'limit')!==false||stripos($err,'quota')!==false||stripos($err,'throttl')!==false;
                                $err_type = $is_auth ? 'auth' : ($is_limit ? 'limit' : 'sync');
                                $err_labels = [
                                    'auth'  => __('Auth Error', 'lafactory-lister-for-ebay'),
                                    'limit' => __('Rate Limit', 'lafactory-lister-for-ebay'),
                                    'sync'  => $bucket === LFLISTER_Sync::STATUS_WARNING
                                               ? __('Sync Warning', 'lafactory-lister-for-ebay')
                                               : __('Sync Error', 'lafactory-lister-for-ebay'),
                                ];
                                $err_preview = mb_substr($err, 0, 120);
                                $err_long    = mb_strlen($err) > 120;
                                // The Details column follows the same bucket as the
                                // status badge and label, so one event never shows two
                                // verdicts on the same row.
                                //
                                // A warning is not a failure: do not paint it like
                                // one, otherwise the two cannot be told apart and the
                                // warning bucket serves no purpose.
                                $is_warn  = ($bucket === LFLISTER_Sync::STATUS_WARNING);
                                // The colours come from the tokens, not from hex
                                // codes: a hard-coded pale panel is unreadable as soon
                                // as the admin uses a dark theme.
                                $tone     = $is_warn ? 'warning' : 'danger';
                                $tone_fg  = "var(--lflister-{$tone})";
                                $tone_bg  = "var(--lflister-{$tone}-bg)";
                            ?>
                                <!-- Expandable error with modal for full text -->
                                <div style="display:flex;flex-direction:column;gap:4px;">
                                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                        <span class="lflister-badge lflister-badge-<?php echo $err_type === 'auth' ? 'ended' : (($err_type === 'limit' || $is_warn) ? 'pending' : 'error'); ?>"
                                              style="font-size:10px;">
                                            <?php echo esc_html($err_labels[$err_type]); ?>
                                        </span>
                                        <?php if ($err_long): ?>
                                        <button type="button"
                                                class="lflister-err-modal-btn"
                                                data-error="<?php echo esc_attr($err); ?>"
                                                data-errtype="<?php echo esc_attr($err_labels[$err_type]); ?>"
                                                data-authurl="<?php echo $err_type === 'auth' ? esc_attr(admin_url('admin.php?page=lflister-settings&tab=accounts')) : ''; ?>"
                                                style="font-size:10px;padding:1px 7px;background:<?php echo esc_attr($tone_bg); ?>;border:1px solid <?php echo esc_attr($tone_fg); ?>;color:<?php echo esc_attr($tone_fg); ?>;border-radius:4px;cursor:pointer;font-weight:600;display:inline-flex;align-items:center;gap:3px;">
                                            <span class="dashicons dashicons-expand" style="font-size:10px;width:10px;height:10px;"></span>
                                            <?php echo esc_html($is_warn
                                                ? __('Full warning', 'lafactory-lister-for-ebay')
                                                : __('Full error', 'lafactory-lister-for-ebay')); ?>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                    <details class="lflister-err-details">
                                        <summary style="font-size:12px;color:<?php echo esc_attr($tone_fg); ?>;cursor:pointer;list-style:none;display:flex;align-items:center;gap:4px;user-select:none;">
                                            <span class="lflister-err-chevron dashicons dashicons-arrow-right-alt2" style="font-size:11px;width:11px;height:11px;transition:transform .15s;"></span>
                                            <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:260px;" title="<?php echo esc_attr($err_preview); ?>">
                                                <?php echo esc_html($err_preview); ?><?php if($err_long): ?>&hellip;<?php endif; ?>
                                            </span>
                                        </summary>
                                        <div style="margin-top:6px;padding:8px 10px;background:<?php echo esc_attr($tone_bg); ?>;border-radius:5px;font-size:11px;color:var(--lflister-text);font-family:monospace;line-height:1.5;word-break:break-word;position:relative;max-height:200px;overflow-y:auto;">
                                            <button type="button"
                                                    class="lflister-copy-error-btn"
                                                    data-error="<?php echo esc_attr($err); ?>"
                                                    style="position:sticky;float:right;top:0;background:<?php echo esc_attr($tone_bg); ?>;border:1px solid <?php echo esc_attr($tone_fg); ?>;color:<?php echo esc_attr($tone_fg); ?>;border-radius:4px;padding:2px 6px;font-size:10px;cursor:pointer;font-family:system-ui;font-weight:600;"
                                                    title="<?php esc_attr_e('Copy error text', 'lafactory-lister-for-ebay'); ?>">
                                                <span class="dashicons dashicons-clipboard" style="font-size:10px;width:10px;height:10px;margin-right:2px;vertical-align:middle;"></span>
                                                <?php esc_html_e('Copy', 'lafactory-lister-for-ebay'); ?>
                                            </button>
                                            <div style="white-space:pre-wrap;"><?php echo esc_html($err); ?></div>
                                            <?php if ($err_type === 'auth'): ?>
                                            <div style="margin-top:8px;">
                                                <?php // This panel forces a light background (#fff5f5): the button must
                                                      // force its own contrast, otherwise `lflister-btn-danger` renders red on
                                                      // red and the label becomes unreadable.?>
                                                <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-settings&tab=accounts')); ?>"
                                                   class="lflister-btn lflister-btn-sm"
                                                   style="font-size:11px;padding:3px 8px;background:#dc2626;border:1px solid #b91c1c;color:#fff;">
                                                    <?php esc_html_e('Reconnect eBay', 'lafactory-lister-for-ebay'); ?>
                                                </a>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </details>
                                    <?php
                                    // LFLISTER Error Dictionary: show plain-language explanation
                                    if (class_exists('LFLISTER_Error_Dict')) {
                                        echo wp_kses_post(LFLISTER_Error_Dict::render_badge('', $err, false));
                                    }
                                    ?>
                                </div>
                            <?php else:
                                // The context of a healthy run lives in `details`
                                // ("template #1 stopped: 1 ended, 0 failed"). It is
                                // shown in a neutral tone, never in red.
                                $det = trim((string)($log['details'] ?? ''));
                            ?>
                                <?php if ($det !== ''): ?>
                                    <details class="lflister-err-details">
                                        <summary style="font-size:12px;color:var(--lflister-text-muted);cursor:pointer;list-style:none;display:flex;align-items:center;gap:4px;user-select:none;">
                                            <span class="lflister-err-chevron dashicons dashicons-arrow-right-alt2" style="font-size:11px;width:11px;height:11px;transition:transform .15s;"></span>
                                            <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:260px;" title="<?php echo esc_attr(mb_substr($det, 0, 300)); ?>">
                                                <?php echo esc_html(mb_substr($det, 0, 120)); ?><?php if (mb_strlen($det) > 120): ?>&hellip;<?php endif; ?>
                                            </span>
                                        </summary>
                                        <div style="margin-top:6px;padding:8px 10px;background:var(--lflister-bg);border-radius:5px;font-size:11px;color:var(--lflister-text-muted);font-family:ui-monospace,monospace;line-height:1.5;word-break:break-word;white-space:pre-wrap;max-height:200px;overflow-y:auto;"><?php echo esc_html($det); ?></div>
                                    </details>
                                <?php else: ?>
                                    <span style="color:var(--lflister-text-light);">-</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (($result['pages'] ?? 1) > 1): ?>
            <nav class="lflister-pagination" aria-label="<?php esc_attr_e('Sync logs pagination', 'lafactory-lister-for-ebay'); ?>">
                <?php
                // First, last and two pages around the current one: a log of
                // 4,000 pages printed 4,000 links. Integers on both sides, so a
                // numeric-string page still marks the current one.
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

    <?php endif; ?>
</div>
<?php lflister_view_script('sync-logs-1', [
    'headers'  => [__('Action', 'lafactory-lister-for-ebay'), __('Status', 'lafactory-lister-for-ebay'), __('Products', 'lafactory-lister-for-ebay'), __('Orders', 'lafactory-lister-for-ebay'), __('Duration (ms)', 'lafactory-lister-for-ebay'), __('Started', 'lafactory-lister-for-ebay'), __('Details', 'lafactory-lister-for-ebay')],
    'exported' => __('Sync logs exported.', 'lafactory-lister-for-ebay'),
]); ?>

<!-- Error details modal + chevron rotate on details toggle -->
<div id="lflister-err-modal" style="display:none;position:fixed;inset:0;z-index:999999;background:rgba(0,0,0,.55);align-items:center;justify-content:center;">
    <div role="dialog" aria-modal="true" aria-labelledby="lflister-err-modal-title" style="background:#fff;border-radius:10px;width:min(720px,92vw);max-height:80vh;display:flex;flex-direction:column;box-shadow:0 20px 60px rgba(0,0,0,.3);">
        <div style="display:flex;align-items:center;justify-content:space-between;padding:16px 20px;border-bottom:1px solid #e2e8f0;">
            <div style="display:flex;align-items:center;gap:10px;">
                <span class="dashicons dashicons-warning" style="color:#ef4444;font-size:18px;width:18px;height:18px;"></span>
                <strong id="lflister-err-modal-title" style="font-size:14px;color:#0f172a;"></strong>
            </div>
            <div style="display:flex;align-items:center;gap:8px;">
                <button type="button" id="lflister-err-modal-copy" style="font-size:11px;padding:3px 10px;background:#fef2f2;border:1px solid #ef4444;color:#ef4444;border-radius:5px;cursor:pointer;font-weight:600;display:flex;align-items:center;gap:4px;">
                    <span class="dashicons dashicons-clipboard" style="font-size:11px;width:11px;height:11px;"></span>
                    <?php esc_html_e('Copy', 'lafactory-lister-for-ebay'); ?>
                </button>
                <button type="button" id="lflister-err-modal-close" style="background:none;border:none;cursor:pointer;color:#64748b;padding:2px;" title="<?php esc_attr_e('Close', 'lafactory-lister-for-ebay'); ?>" aria-label="<?php esc_attr_e('Close', 'lafactory-lister-for-ebay'); ?>">
                    <span class="dashicons dashicons-no-alt" style="font-size:20px;width:20px;height:20px;"></span>
                </button>
            </div>
        </div>
        <div style="padding:16px 20px;overflow-y:auto;flex:1;">
            <pre id="lflister-err-modal-body" style="font-size:12px;font-family:ui-monospace,monospace;color:#7f1d1d;background:#fff5f5;border-radius:6px;padding:14px;white-space:pre-wrap;word-break:break-word;margin:0;line-height:1.6;border:1px solid #fecaca;"></pre>
        </div>
        <div id="lflister-err-modal-footer" style="padding:12px 20px;border-top:1px solid #e2e8f0;display:none;">
            <a id="lflister-err-modal-reconnect" href="#" class="lflister-btn lflister-btn-danger lflister-btn-sm">
                <?php esc_html_e('Reconnect eBay', 'lafactory-lister-for-ebay'); ?>
            </a>
        </div>
    </div>
</div>
<?php lflister_view_script('sync-logs-4', [
    'v0' => lflister_js_text(__('Copied!', 'lafactory-lister-for-ebay')),
    'v1' => lflister_js_text(__('Copy', 'lafactory-lister-for-ebay')),
    'error' => __('Error', 'lafactory-lister-for-ebay'),
]); ?>

<!-- Clear All Logs modal -->
<div id="lflister-clear-logs-modal" style="display:none;position:fixed;inset:0;z-index:999999;background:rgba(0,0,0,.6);align-items:center;justify-content:center;">
    <div role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Clear All Sync Logs?', 'lafactory-lister-for-ebay'); ?>" style="background:#fff;border-radius:12px;width:min(440px,92vw);box-shadow:0 24px 64px rgba(0,0,0,.4);overflow:hidden;">
        <div style="background:#fef2f2;padding:20px 24px;border-bottom:1px solid #fecaca;display:flex;align-items:center;gap:12px;">
            <div style="width:40px;height:40px;background:#fee2e2;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <span class="dashicons dashicons-warning" style="font-size:20px;width:20px;height:20px;color:#dc2626;"></span>
            </div>
            <div>
                <div style="font-size:15px;font-weight:700;color:#991b1b;"><?php esc_html_e('Clear All Sync Logs?', 'lafactory-lister-for-ebay'); ?></div>
                <div style="font-size:12px;color:#dc2626;margin-top:2px;"><?php esc_html_e('This action cannot be undone', 'lafactory-lister-for-ebay'); ?></div>
            </div>
        </div>
        <div style="padding:20px 24px;">
            <p style="font-size:13px;color:#374151;margin:0 0 8px;"><?php esc_html_e('This will permanently delete:', 'lafactory-lister-for-ebay'); ?></p>
            <ul style="font-size:12px;color:#6b7280;margin:0 0 16px 16px;line-height:1.9;">
                <li><?php esc_html_e('All sync history and log entries', 'lafactory-lister-for-ebay'); ?></li>
                <li><?php esc_html_e('All error records and diagnostics', 'lafactory-lister-for-ebay'); ?></li>
                <li><?php esc_html_e('Activity charts and timeline data', 'lafactory-lister-for-ebay'); ?></li>
            </ul>
            <div style="margin-bottom:16px;">
                <label style="font-size:12px;font-weight:600;color:#991b1b;display:block;margin-bottom:6px;">
                    <?php /* translators: %s: the word to type, DELETE */ echo wp_kses(sprintf(esc_html__('Type %s to confirm', 'lafactory-lister-for-ebay'), '<strong>DELETE</strong>'), ['strong' => []]); ?>
                </label>
                <input type="text" id="lflister-clear-logs-confirm-input" placeholder="DELETE"
                       style="width:100%;box-sizing:border-box;padding:8px 12px;border:2px solid #fca5a5;border-radius:6px;font-size:14px;font-weight:700;letter-spacing:.12em;color:#991b1b;outline:none;"
                       autocomplete="off" spellcheck="false">
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" id="lflister-clear-logs-cancel" class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                    <?php esc_html_e('Cancel', 'lafactory-lister-for-ebay'); ?>
                </button>
                <button type="button" id="lflister-clear-logs-confirm" class="lflister-btn lflister-btn-danger lflister-btn-sm" disabled>
                    <span class="dashicons dashicons-trash" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Delete All Logs', 'lafactory-lister-for-ebay'); ?>
                </button>
            </div>
            <div id="lflister-clear-logs-modal-result" style="margin-top:10px;"></div>
        </div>
    </div>
</div>
<?php lflister_view_script('sync-logs-5', [
    'v0' => lflister_js_text(wp_create_nonce('lflister_nonce')),
    'v1' => lflister_js_text(__('Logs cleared.', 'lafactory-lister-for-ebay')),
    'v2' => lflister_js_text(__('Failed to clear logs.', 'lafactory-lister-for-ebay')),
    'v3' => lflister_js_text(__('Delete All Logs', 'lafactory-lister-for-ebay')),
    'v4' => __('Deleting...', 'lafactory-lister-for-ebay'),
]); ?>
