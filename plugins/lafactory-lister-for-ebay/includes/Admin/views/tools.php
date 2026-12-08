<?php defined('ABSPATH') || exit; ?>
<?php
/*
Diagnostics stats, cached so the Tools page keeps a sub-3s render budget:
1. Static in-request short circuit: a static variable memoises the array for the same PHP request, avoiding any double call if the page is rendered several times in one process.
2. Warm path transient + option fallback: get_transient('lflister_tools_diag_stats_v3'), 600s TTL. If an array comes back, return immediately with no SQL and no network. Double storage in a non-autoloaded option ('lflister_tools_diag_stats_v3_fallback') to survive a broken external object cache that would swallow the transients.
3. Cold path SQL: groups the information_schema SELECTs + the plugin table COUNTs into a single pass. The results are pure scalars (int, string, array of floats), entirely serialisable (no resource, no closure, no WP_Error).
4. Cold path network: 1s timeouts. The HEAD on api.ebay.com is purely informative; if eBay production answers in more than 1s it is fine to display 'Slow' rather than block the render.
5. Cache write: set_transient + update_option autoload=no.
*/
// static in-request memo (safe against multiple includes in one request)
// transient warm path + option-table fallback if the object cache is down
// cold path - every plugin and information_schema query grouped together
// cold path - the eBay API curl bounded to 1s so the sub-3s budget always holds
// write the transient + the non-autoloaded option
if (!function_exists('lflister_tools_get_diag_stats')) {
    function lflister_tools_get_diag_stats(): array
    {
        static $memo = null;
        // static in-request memo
        if (is_array($memo)) {
            return $memo;
        }

        // transient warm path + option fallback
        $cached = get_transient('lflister_tools_diag_stats_v3');
        if (is_array($cached)) {
            $memo = $cached;
            return $memo;
        }
        $fallback = get_option('lflister_tools_diag_stats_v3_fallback', null);
        if (is_array($fallback) && isset($fallback['_expires_at']) && $fallback['_expires_at'] > time()) {
            unset($fallback['_expires_at']);
            $memo = $fallback;
            // Re-seed the transient so the next hit gets it faster
            set_transient('lflister_tools_diag_stats_v3', $fallback, 600);
            return $memo;
        }

        global $wpdb;
        $out = [];
        // plugin-table COUNTs + information_schema existence in ONE cold pass
        // Templates are soft-deleted (deleted_at set), never hard-deleted, so the
        // COUNT filters on deleted_at IS NULL, like Store Intelligence below and the
        // Templates screen.
        $out['template_cnt']    = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_templates WHERE deleted_at IS NULL");
        $out['listing_cnt']     = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings WHERE status='Active'");
        $out['last_sync_row']   = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}lflister_sync_log ORDER BY id DESC LIMIT 1", ARRAY_A);

        // Plugin-table existence via information_schema (Store Intelligence).
        $required_tables = ['lflister_listings','lflister_templates','lflister_sync_log','lflister_template_products','lflister_categories'];
        $missing = [];
        foreach ($required_tables as $tbl) {
            $full = $wpdb->prefix . $tbl;
            $exists = (int)$wpdb->get_var(
                $wpdb->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s", $full)
            );
            if (!$exists) $missing[] = $full;
        }
        $out['plugin_tables_ok'] = empty($missing);
        $out['missing_tables']   = $missing;
        $out['categories_count'] = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_categories");
        $out['templates_count']  = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_templates WHERE deleted_at IS NULL");
        $out['listings_count']   = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings");
        $out['sync_count_7d']    = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}lflister_sync_log WHERE started > %d", time() - 7 * 86400));

        // MySQL version.
        $out['mysql_version']    = (string)$wpdb->get_var('SELECT VERSION()');

        // eBay API reachability - 1s hard timeout.
        // Even if the HEAD fails we carry on: the panel displays 'Slow'
        // rather than burning seconds on every cold path.
        $ebay_api_ok = false;
        $ebay_api_msg = __('Not tested', 'lafactory-lister-for-ebay');
        // A HEAD through the WordPress HTTP API. The probe only asks whether
        // the host answers at all, so the short timeout stays and the body is
        // never fetched.
        $ebay_probe = wp_remote_head('https://api.ebay.com', [
            'timeout'     => 1,
            'sslverify'   => true,
            'redirection' => 0,
        ]);
        {
            $ebay_http_code = is_wp_error($ebay_probe)
                ? 0 : (int) wp_remote_retrieve_response_code($ebay_probe);
            $ebay_err = is_wp_error($ebay_probe) ? $ebay_probe->get_error_message() : '';
            if ($ebay_http_code >= 200 && $ebay_http_code < 500) {
                $ebay_api_ok  = true;
                // The reassuring word comes BEFORE the code.
                // The probe is a HEAD on the root https://api.ebay.com, which
                // legitimately answers 404: there is no page at that address,
                // and it is the reachability of the host we are testing, not an
                // endpoint. The narrow card truncates long labels, and with the
                // word first the truncation keeps "Reachable" instead of showing
                // a 404 next to a green tick.
                /* translators: %d: HTTP status code */
                $ebay_api_msg = sprintf(__('Reachable (HTTP %d)', 'lafactory-lister-for-ebay'), $ebay_http_code);
            } else {
                $ebay_api_msg = $ebay_err
                    /* translators: %s: start of the network error message */
                    ? sprintf(__('Slow (%s)', 'lafactory-lister-for-ebay'), mb_substr($ebay_err, 0, 40, 'UTF-8'))
                    : sprintf('HTTP %d', $ebay_http_code);
            }
        }
        $out['ebay_api_ok']  = $ebay_api_ok;
        $out['ebay_api_msg'] = $ebay_api_msg;

        // Section E: the REAL inventory of the database.
        //
        // The list comes from the database, not from table names written by hand.
        // The plugin creates its tables, so it knows how to name them, and every
        // table is counted, including `lflister_api_log`, the only one with unbounded
        // growth: nobody purges what no screen shows.
        $out['db_inventory'] = LFLISTER_Tools::database_inventory();

        // Section F : DB Optimizer card sizes.
        $optimizer_tables = [
            $wpdb->prefix . 'lflister_listings',
            $wpdb->prefix . 'lflister_sync_log',
            $wpdb->prefix . 'lflister_orders',
            $wpdb->prefix . 'lflister_messages',
        ];
        $db_sizes = [];
        foreach ($optimizer_tables as $tbl) {
            try {
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024, 1) AS size_kb FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s",
                    $tbl
                ), ARRAY_A);
                if ($row) $db_sizes[$tbl] = (float)$row['size_kb'];
            } catch (Throwable $e) {}
        }
        $out['db_sizes'] = $db_sizes;

        // Persist the cache, TTL 600s to absorb bursts of page loads.
        set_transient('lflister_tools_diag_stats_v3', $out, 600);
        $fallback_payload = $out;
        $fallback_payload['_expires_at'] = time() + 600;
        update_option('lflister_tools_diag_stats_v3_fallback', $fallback_payload, false);
        $memo = $out;
        return $memo;
    }
}
$lflister_diag = lflister_tools_get_diag_stats();
?>
<div class="wrap lflister-wrap">

    <!-- Page Header -->
    <div class="lflister-page-header">
        <div class="lflister-page-header-left">
            <div class="lflister-page-icon" style="background:linear-gradient(135deg,var(--lflister-primary),var(--lflister-accent));">
                <span class="dashicons dashicons-admin-tools"></span>
            </div>
            <div>
                <h1 class="lflister-page-title"><?php esc_html_e('LaFactory Lister Tools', 'lafactory-lister-for-ebay'); ?></h1>
                <p class="lflister-page-subtitle"><?php esc_html_e('Run audits, sync operations, and maintenance tasks', 'lafactory-lister-for-ebay'); ?></p>
            </div>
        </div>
    </div>

    <!-- Tab navigation. The Import tab groups the migration cards. -->
    <div class="lflister-tools-tabs" style="display:flex;gap:4px;margin-bottom:24px;border-bottom:2px solid var(--lflister-border);padding-bottom:0;">
        <button type="button" class="lflister-tab-btn active" data-tab="diagnostics"
                style="padding:8px 18px;font-size:13px;font-weight:600;border:none;background:none;cursor:pointer;color:var(--lflister-primary);border-bottom:2px solid var(--lflister-primary);margin-bottom:-2px;border-radius:0;display:flex;align-items:center;gap:6px;">
            <span class="dashicons dashicons-search" style="font-size:13px;width:13px;height:13px;"></span>
            <?php esc_html_e('Diagnostics', 'lafactory-lister-for-ebay'); ?>
        </button>
        <button type="button" class="lflister-tab-btn" data-tab="import"
                style="padding:8px 18px;font-size:13px;font-weight:600;border:none;background:none;cursor:pointer;color:var(--lflister-text-muted);border-bottom:2px solid transparent;margin-bottom:-2px;border-radius:0;display:flex;align-items:center;gap:6px;">
            <span class="dashicons dashicons-migrate" style="font-size:13px;width:13px;height:13px;"></span>
            <?php esc_html_e('Import', 'lafactory-lister-for-ebay'); ?>
        </button>
        <button type="button" class="lflister-tab-btn" data-tab="maintenance"
                style="padding:8px 18px;font-size:13px;font-weight:600;border:none;background:none;cursor:pointer;color:var(--lflister-text-muted);border-bottom:2px solid transparent;margin-bottom:-2px;border-radius:0;display:flex;align-items:center;gap:6px;">
            <span class="dashicons dashicons-admin-generic" style="font-size:13px;width:13px;height:13px;"></span>
            <?php esc_html_e('Maintenance', 'lafactory-lister-for-ebay'); ?>
        </button>
        <button type="button" class="lflister-tab-btn" data-tab="developer"
                style="padding:8px 18px;font-size:13px;font-weight:600;border:none;background:none;cursor:pointer;color:var(--lflister-text-muted);border-bottom:2px solid transparent;margin-bottom:-2px;border-radius:0;display:flex;align-items:center;gap:6px;">
            <span class="dashicons dashicons-code-standards" style="font-size:13px;width:13px;height:13px;"></span>
            <?php esc_html_e('Developer', 'lafactory-lister-for-ebay'); ?>
        </button>
        <button type="button" class="lflister-tab-btn" data-tab="advanced"
                style="padding:8px 18px;font-size:13px;font-weight:600;border:none;background:none;cursor:pointer;color:var(--lflister-text-muted);border-bottom:2px solid transparent;margin-bottom:-2px;border-radius:0;display:flex;align-items:center;gap:6px;">
            <span class="dashicons dashicons-warning" style="font-size:13px;width:13px;height:13px;color:#dc2626;"></span>
            <span style="color:#dc2626;"><?php esc_html_e('Advanced', 'lafactory-lister-for-ebay'); ?></span>
        </button>
    </div>
    <?php lflister_view_script('tools-1'); ?>

    <!-- ============================================================ -->
    <!-- TAB: DIAGNOSTICS                                             -->
    <!-- ============================================================ -->
    <div class="lflister-tab-panel" data-tab="diagnostics">

    <!-- Visual system status dashboard -->
    <?php
    $connected    = LFLISTER_OAuth::is_connected();
    $sandbox_mode = LFLISTER_Plugin::is_sandbox();
    $sync_interval= get_option('lflister_sync_interval', 'disabled');
    // Read from the cached diag stats instead of re-running SQL here.
    $template_cnt = (int)($lflister_diag['template_cnt'] ?? 0);
    $listing_cnt  = (int)($lflister_diag['listing_cnt'] ?? 0);
    $last_sync_row= $lflister_diag['last_sync_row'] ?? null;
    $last_sync_ts = $last_sync_row ? ($last_sync_row['started'] ?? 0) : 0;
    $sync_ok      = $last_sync_row && LFLISTER_Sync::classify($last_sync_row) === LFLISTER_Sync::STATUS_OK;

    // "eBay Connection" does not say "Connected" on the mere presence of a
    // token: it reads the same source as the connection test button and the
    // settings history, the last test actually run.
    $conn_status = LFLISTER_Tools::connection_status();
    if (!$connected) {
        $conn_item = [
            'ok'        => false,
            'ok_text'   => __('Connected', 'lafactory-lister-for-ebay'),
            'fail_text' => __('Not connected', 'lafactory-lister-for-ebay'),
        ];
    } elseif (!$conn_status['tested']) {
        // Never tested: neither green nor red. We do not know, and we say so.
        $conn_item = [
            'ok'        => false,
            'warn'      => true,
            'ok_text'   => __('Connected', 'lafactory-lister-for-ebay'),
            'fail_text' => __('Not tested yet', 'lafactory-lister-for-ebay'),
        ];
    } elseif ($conn_status['ok']) {
        $conn_item = [
            'ok'      => true,
            // The card truncates to one line: the label has to fit. "tested" is
            // carried by the title on hover, not by the box.
            /* translators: %s = human readable duration, e.g. "5 minutes". */
            'ok_text' => sprintf(__('Connected (%s ago)', 'lafactory-lister-for-ebay'), human_time_diff($conn_status['ts'], time())),
        ];
    } else {
        $conn_item = [
            'ok'        => false,
            'ok_text'   => __('Connected', 'lafactory-lister-for-ebay'),
            /* translators: %s = human readable duration, e.g. "5 minutes". */
            'fail_text' => sprintf(__('Test failed %s ago', 'lafactory-lister-for-ebay'), human_time_diff($conn_status['ts'], time())),
        ];
    }

    /* translators: %s: time since the last sync, such as "3 hours" */
    $last_sync_text = $last_sync_ts ? sprintf(__('%s ago', 'lafactory-lister-for-ebay'), human_time_diff((int)$last_sync_ts)) : __('Never', 'lafactory-lister-for-ebay');
    $status_items = [
        array_merge(['label' => __('eBay Connection', 'lafactory-lister-for-ebay'), 'link' => admin_url('admin.php?page=lflister-settings&tab=api')], $conn_item),
        ['label' => __('eBay Mode', 'lafactory-lister-for-ebay'),         'ok' => !$sandbox_mode,      'ok_text' => __('Production', 'lafactory-lister-for-ebay'),      'fail_text' => __('Sandbox', 'lafactory-lister-for-ebay'),           'warn' => true, 'link' => admin_url('admin.php?page=lflister-settings&tab=api')],
        ['label' => __('Auto Sync', 'lafactory-lister-for-ebay'),         'ok' => LFLISTER_Settings::canonical_sync_interval($sync_interval) !== 'disabled', 'ok_text' => LFLISTER_Settings::sync_interval_label($sync_interval),         'fail_text' => __('Disabled', 'lafactory-lister-for-ebay'),          'link' => admin_url('admin.php?page=lflister-settings&tab=sync')],
        ['label' => __('Last Sync', 'lafactory-lister-for-ebay'),         'ok' => $sync_ok,            'ok_text' => $last_sync_text, 'fail_text' => $last_sync_text, 'link' => admin_url('admin.php?page=lflister-sync-logs')],
        ['label' => __('Templates', 'lafactory-lister-for-ebay'),         'ok' => $template_cnt > 0,
            /* translators: %d: number of templates */
            'ok_text' => sprintf(_n('%d template', '%d templates', $template_cnt, 'lafactory-lister-for-ebay'), (int)$template_cnt),
            'fail_text' => __('No templates', 'lafactory-lister-for-ebay'), 'link' => admin_url('admin.php?page=lflister-templates')],
        ['label' => __('Active Listings', 'lafactory-lister-for-ebay'),   'ok' => $listing_cnt > 0,
            /* translators: %s: number of active listings */
            'ok_text' => sprintf(_n('%s active', '%s active', $listing_cnt, 'lafactory-lister-for-ebay'), number_format_i18n($listing_cnt)),
            'fail_text' => __('None', 'lafactory-lister-for-ebay'), 'link' => admin_url('admin.php?page=lflister-listings')],
    ];
    ?>
    <div class="lflister-card" style="margin-bottom:24px;">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;">
            <div style="width:28px;height:28px;background:var(--lflister-primary-bg);border-radius:7px;display:flex;align-items:center;justify-content:center;">
                <span class="dashicons dashicons-dashboard" style="color:var(--lflister-primary);font-size:15px;width:15px;height:15px;"></span>
            </div>
            <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('System Status', 'lafactory-lister-for-ebay'); ?></h2>
            <?php
            // Three states, not two: "All Systems OK" only when the checks ran
            // and passed, never when nothing has been checked yet.
            $all_ok  = array_reduce($status_items, fn($carry, $item) => $carry && ($item['ok'] || !empty($item['warn'])), true);
            $pending = $all_ok && $connected && !$conn_status['tested'];
            ?>
            <span class="lflister-badge lflister-badge-<?php echo !$all_ok ? 'error' : ($pending ? 'warning' : 'active'); ?>" style="margin-left:auto;">
                <?php if (!$all_ok): ?>
                    <span class="dashicons dashicons-warning" style="font-size:11px;width:11px;height:11px;margin-top:1px;"></span> <?php esc_html_e('Action Required', 'lafactory-lister-for-ebay'); ?>
                <?php elseif ($pending): ?>
                    <span class="dashicons dashicons-clock" style="font-size:11px;width:11px;height:11px;margin-top:1px;"></span> <?php esc_html_e('Connection not tested yet', 'lafactory-lister-for-ebay'); ?>
                <?php else: ?>
                    <span class="lflister-pulse" style="margin-right:4px;"></span><?php esc_html_e('All Systems OK', 'lafactory-lister-for-ebay'); ?>
                <?php endif; ?>
            </span>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px;">
            <?php foreach ($status_items as $si): ?>
            <a href="<?php echo esc_url($si['link']); ?>"
               style="display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:var(--lflister-radius-sm);border:1px solid var(--lflister-border);background:var(--lflister-bg);text-decoration:none;transition:box-shadow .15s;">
                <div style="width:8px;height:8px;border-radius:50%;flex-shrink:0;background:<?php echo $si['ok'] ? 'var(--lflister-success)' : (!empty($si['warn']) ? 'var(--lflister-warning)' : 'var(--lflister-danger)'); ?>;<?php echo $si['ok'] ? 'box-shadow:0 0 0 3px rgba(5,150,105,.2);' : ''; ?>"></div>
                <div style="flex:1;min-width:0;">
                    <div style="font-size:11px;color:var(--lflister-text-muted);font-weight:500;margin-bottom:1px;"><?php echo esc_html($si['label']); ?></div>
                    <div style="font-size:13px;font-weight:700;color:<?php echo $si['ok'] ? 'var(--lflister-text)' : (!empty($si['warn']) ? 'var(--lflister-warning)' : 'var(--lflister-danger)'); ?>;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                        <?php echo esc_html($si['ok'] ? $si['ok_text'] : $si['fail_text']); ?>
                    </div>
                </div>
                <span class="dashicons dashicons-arrow-right-alt2" style="font-size:13px;width:13px;height:13px;color:var(--lflister-text-light);flex-shrink:0;"></span>
            </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Diagnostics section -->
    <div style="margin-bottom:10px;">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:16px;">
            <div style="width:28px;height:28px;background:var(--lflister-primary-bg);border-radius:7px;display:flex;align-items:center;justify-content:center;">
                <span class="dashicons dashicons-search" style="color:var(--lflister-primary);font-size:15px;width:15px;height:15px;"></span>
            </div>
            <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('Diagnostics', 'lafactory-lister-for-ebay'); ?></h2>
            <!-- One-click diagnostics export -->
            <button type="button" id="lflister-diag-export-btn" class="lflister-btn lflister-btn-ghost lflister-btn-sm" style="margin-left:auto;"
                    title="<?php esc_attr_e('Export diagnostics report as JSON', 'lafactory-lister-for-ebay'); ?>">
                <span class="dashicons dashicons-download" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Export Diagnostics', 'lafactory-lister-for-ebay'); ?>
            </button>
        </div>
        <div class="lflister-tools-grid">

            <div class="lflister-card lflister-card-primary">
                <h2><span class="dashicons dashicons-admin-network"></span><?php esc_html_e('Connection Test', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Verify your eBay API credentials and OAuth token are valid.', 'lafactory-lister-for-ebay'); ?></p>
                <button type="button" class="lflister-btn lflister-btn-primary lflister-test-connection">
                    <span class="dashicons dashicons-admin-network" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                    <?php esc_html_e('Test Connection', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div class="lflister-test-result" style="margin-top:10px;"></div>
            </div>

            <?php // The same audit is available in REST and WP-CLI. It takes the full
            // width: its two reason columns ("On eBay only" / "In database only")
            // carry lists of identifiers, not numbers.?>
            <div class="lflister-card" style="grid-column:1/-1;">
                <h2><span class="dashicons dashicons-update"></span><?php esc_html_e('Sync audit (database vs eBay live)', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Read-only, all accounts. Compares what eBay reports as active with what this database holds, and names every difference. No write is sent to eBay.', 'lafactory-lister-for-ebay'); ?></p>
                <button type="button" class="lflister-btn lflister-btn-outline-primary lflister-btn-sm" id="lflister-run-sync-audit">
                    <span class="dashicons dashicons-search" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Run Audit', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div id="lflister-sync-audit-result" style="margin-top:10px;overflow-x:auto;"></div>
            </div>

            <div class="lflister-card">
                <h2><span class="dashicons dashicons-money-alt"></span><?php esc_html_e('Price/Stock Audit', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Find active listings where WooCommerce price or stock differs from eBay.', 'lafactory-lister-for-ebay'); ?></p>
                <button type="button" class="lflister-btn lflister-btn-outline-primary lflister-btn-sm lflister-run-audit" data-tool="check_price_stock">
                    <span class="dashicons dashicons-search" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Run Audit', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div class="lflister-audit-result" style="margin-top:10px;"></div>
            </div>

            <div class="lflister-card">
                <h2><span class="dashicons dashicons-store"></span><?php esc_html_e('Stock Consistency', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Check stock sync between WooCommerce and eBay for active listings.', 'lafactory-lister-for-ebay'); ?></p>
                <button type="button" class="lflister-btn lflister-btn-outline-primary lflister-btn-sm lflister-run-audit" data-tool="check_stock">
                    <span class="dashicons dashicons-search" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Run Check', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div class="lflister-audit-result" style="margin-top:10px;"></div>
            </div>

            <div class="lflister-card">
                <h2><span class="dashicons dashicons-warning" style="color:var(--lflister-warning);"></span><?php esc_html_e('Out-of-Stock Active', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Find active eBay listings where the WooCommerce product is out of stock.', 'lafactory-lister-for-ebay'); ?></p>
                <button type="button" class="lflister-btn lflister-btn-sm lflister-run-audit" data-tool="check_oos"
                        style="background:var(--lflister-warning-bg);color:var(--lflister-warning);border:1px solid #fde68a;">
                    <span class="dashicons dashicons-search" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Find Issues', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div class="lflister-audit-result" style="margin-top:10px;"></div>
            </div>

            <div class="lflister-card">
                <h2><span class="dashicons dashicons-cart"></span><?php esc_html_e('Sold but In Stock', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Find ended listings where WooCommerce product still has stock available.', 'lafactory-lister-for-ebay'); ?></p>
                <button type="button" class="lflister-btn lflister-btn-sm lflister-run-audit" data-tool="check_sold_in_stock"
                        style="background:var(--lflister-warning-bg);color:var(--lflister-warning);border:1px solid #fde68a;">
                    <?php esc_html_e('Find Issues', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div class="lflister-audit-result" style="margin-top:10px;"></div>
            </div>

            <div class="lflister-card">
                <h2><span class="dashicons dashicons-format-image"></span><?php esc_html_e('Image Quality Check', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Find active listings with images smaller than 500px or missing images.', 'lafactory-lister-for-ebay'); ?></p>
                <button type="button" class="lflister-btn lflister-btn-sm lflister-run-audit" data-tool="check_small_images"
                        style="background:var(--lflister-warning-bg);color:var(--lflister-warning);border:1px solid #fde68a;">
                    <?php esc_html_e('Check Images', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div class="lflister-audit-result" style="margin-top:10px;"></div>
            </div>

        </div>
    </div>

    <!-- System Intelligence Panel (reads cached diag stats) -->
    <?php
    $plugin_tables_ok = (bool)($lflister_diag['plugin_tables_ok'] ?? false);
    $missing_tables   = (array)($lflister_diag['missing_tables'] ?? []);
    $categories_count = (int)($lflister_diag['categories_count'] ?? 0);
    $templates_count  = (int)($lflister_diag['templates_count'] ?? 0);
    $listings_count   = (int)($lflister_diag['listings_count'] ?? 0);
    $sync_count_7d    = (int)($lflister_diag['sync_count_7d'] ?? 0);
    ?>
    <div class="lflister-card lflister-card-collapsible" style="margin-top:20px;" data-collapsible-id="tools-intel" data-collapsible-default="open">
        <h2 style="display:flex;align-items:center;gap:8px;margin-bottom:16px;font-size:15px;">
            <span class="dashicons dashicons-analytics" style="color:var(--lflister-primary);font-size:17px;width:17px;height:17px;"></span>
            <?php esc_html_e('Store Intelligence', 'lafactory-lister-for-ebay'); ?>
        </h2>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:12px;margin-bottom:16px;">
            <div style="padding:14px;background:<?php echo $plugin_tables_ok ? 'var(--lflister-success-bg)' : '#fef2f2'; ?>;border-radius:var(--lflister-radius-sm);border:1px solid <?php echo $plugin_tables_ok ? 'var(--lflister-success)' : 'var(--lflister-danger)'; ?>33;">
                <div style="font-size:22px;font-weight:900;color:<?php echo $plugin_tables_ok ? 'var(--lflister-success)' : 'var(--lflister-danger)'; ?>;">
                    <?php echo $plugin_tables_ok ? '&#10003;' : count($missing_tables); ?>
                </div>
                <div style="font-size:11px;font-weight:700;color:var(--lflister-text);margin-top:2px;"><?php esc_html_e('DB Tables', 'lafactory-lister-for-ebay'); ?></div>
                <div style="font-size:10px;color:var(--lflister-text-muted);">
                    <?php /* translators: %d: number of missing tables */ echo $plugin_tables_ok ? esc_html__('All present', 'lafactory-lister-for-ebay') : sprintf(esc_html__('%d missing', 'lafactory-lister-for-ebay'), count($missing_tables)); ?>
                </div>
            </div>
            <div style="padding:14px;background:var(--lflister-bg);border-radius:var(--lflister-radius-sm);border:1px solid var(--lflister-border);">
                <div style="font-size:22px;font-weight:900;color:var(--lflister-text);"><?php echo number_format($categories_count); ?></div>
                <div style="font-size:11px;font-weight:700;color:var(--lflister-text);margin-top:2px;"><?php esc_html_e('eBay Categories', 'lafactory-lister-for-ebay'); ?></div>
                <div style="font-size:10px;color:var(--lflister-text-muted);"><?php echo $categories_count > 0 ? esc_html__('Synced', 'lafactory-lister-for-ebay') : esc_html__('Run the category sync', 'lafactory-lister-for-ebay'); ?></div>
            </div>
            <div style="padding:14px;background:var(--lflister-bg);border-radius:var(--lflister-radius-sm);border:1px solid var(--lflister-border);">
                <div style="font-size:22px;font-weight:900;color:var(--lflister-secondary);"><?php echo number_format($templates_count); ?></div>
                <div style="font-size:11px;font-weight:700;color:var(--lflister-text);margin-top:2px;"><?php esc_html_e('Templates', 'lafactory-lister-for-ebay'); ?></div>
                <div style="font-size:10px;color:var(--lflister-text-muted);"><?php esc_html_e('Active templates', 'lafactory-lister-for-ebay'); ?></div>
            </div>
            <div style="padding:14px;background:var(--lflister-bg);border-radius:var(--lflister-radius-sm);border:1px solid var(--lflister-border);">
                <div style="font-size:22px;font-weight:900;color:var(--lflister-primary);"><?php echo number_format($listings_count); ?></div>
                <div style="font-size:11px;font-weight:700;color:var(--lflister-text);margin-top:2px;"><?php esc_html_e('Listings', 'lafactory-lister-for-ebay'); ?></div>
                <div style="font-size:10px;color:var(--lflister-text-muted);"><?php esc_html_e('Total in DB', 'lafactory-lister-for-ebay'); ?></div>
            </div>
            <div style="padding:14px;background:var(--lflister-bg);border-radius:var(--lflister-radius-sm);border:1px solid var(--lflister-border);">
                <div style="font-size:22px;font-weight:900;color:var(--lflister-info);"><?php echo number_format($sync_count_7d); ?></div>
                <div style="font-size:11px;font-weight:700;color:var(--lflister-text);margin-top:2px;"><?php esc_html_e('Syncs (7d)', 'lafactory-lister-for-ebay'); ?></div>
                <div style="font-size:10px;color:var(--lflister-text-muted);"><?php esc_html_e('Last 7 days', 'lafactory-lister-for-ebay'); ?></div>
            </div>
        </div>
        <?php if (!empty($missing_tables)): ?>
        <div style="padding:10px 14px;background:#fef2f2;border:1px solid #fca5a5;border-radius:var(--lflister-radius-sm);font-size:12px;color:#991b1b;">
            <strong><?php esc_html_e('Missing tables:', 'lafactory-lister-for-ebay'); ?></strong>
            <?php echo esc_html(implode(', ', $missing_tables)); ?>
            - <?php esc_html_e('Run plugin deactivation/reactivation to recreate.', 'lafactory-lister-for-ebay'); ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- System Health Check card -->
    <?php
    global $wpdb;
    $lflister_version = defined('LFLISTER_VERSION') ? LFLISTER_VERSION : '?';
    $wc_version  = defined('WC_VERSION')  ? WC_VERSION  : false;
    $php_version = PHP_VERSION;
    // mysql_version + eBay API reachability come from the cached diag stats, so the
    // page never waits on a synchronous request to api.ebay.com on every render.
    $mysql_version = (string)($lflister_diag['mysql_version'] ?? '');
    $php_exts_required = ['curl', 'json', 'mbstring', 'openssl', 'xml'];
    $php_ext_status = [];
    foreach ($php_exts_required as $ext) {
        $php_ext_status[$ext] = extension_loaded($ext);
    }
    $cron_ok = !(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON);
    $ebay_api_ok  = (bool)($lflister_diag['ebay_api_ok'] ?? false);
    $ebay_api_msg = (string)($lflister_diag['ebay_api_msg'] ?? __('Not tested', 'lafactory-lister-for-ebay'));
    $health_items = [
        ['label' => __('Plugin Version', 'lafactory-lister-for-ebay'),    'value' => 'v'.$lflister_version,                         'ok' => true],
        ['label' => __('WooCommerce',    'lafactory-lister-for-ebay'),    'value' => $wc_version ? 'v'.$wc_version : __('Missing', 'lafactory-lister-for-ebay'), 'ok' => (bool)$wc_version],
        ['label' => __('PHP Version',    'lafactory-lister-for-ebay'),    'value' => $php_version,                              'ok' => version_compare($php_version, '7.4', '>=')],
        ['label' => __('MySQL Version',  'lafactory-lister-for-ebay'),    'value' => $mysql_version ?: __('Unknown', 'lafactory-lister-for-ebay'),               'ok' => (bool)$mysql_version],
        ['label' => __('eBay API',       'lafactory-lister-for-ebay'),    'value' => $ebay_api_msg,                             'ok' => $ebay_api_ok],
        ['label' => __('WP Cron',        'lafactory-lister-for-ebay'),    'value' => $cron_ok ? __('Active', 'lafactory-lister-for-ebay') : __('Disabled', 'lafactory-lister-for-ebay'), 'ok' => $cron_ok],
        ['label' => __('cURL',           'lafactory-lister-for-ebay'),    'value' => $php_ext_status['curl']     ? __('Loaded', 'lafactory-lister-for-ebay') : __('Missing', 'lafactory-lister-for-ebay'), 'ok' => $php_ext_status['curl']],
        ['label' => __('JSON',           'lafactory-lister-for-ebay'),    'value' => $php_ext_status['json']     ? __('Loaded', 'lafactory-lister-for-ebay') : __('Missing', 'lafactory-lister-for-ebay'), 'ok' => $php_ext_status['json']],
        ['label' => __('mbstring',       'lafactory-lister-for-ebay'),    'value' => $php_ext_status['mbstring'] ? __('Loaded', 'lafactory-lister-for-ebay') : __('Missing', 'lafactory-lister-for-ebay'), 'ok' => $php_ext_status['mbstring']],
        ['label' => __('OpenSSL',        'lafactory-lister-for-ebay'),    'value' => $php_ext_status['openssl']  ? __('Loaded', 'lafactory-lister-for-ebay') : __('Missing', 'lafactory-lister-for-ebay'), 'ok' => $php_ext_status['openssl']],
        ['label' => __('XML',            'lafactory-lister-for-ebay'),    'value' => $php_ext_status['xml']      ? __('Loaded', 'lafactory-lister-for-ebay') : __('Missing', 'lafactory-lister-for-ebay'), 'ok' => $php_ext_status['xml']],
    ];
    $health_failures = count(array_filter($health_items, fn($i) => !$i['ok']));
    ?>
    <div class="lflister-card" style="margin-top:20px;">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:16px;">
            <div style="width:28px;height:28px;background:<?php echo $health_failures ? '#fee2e2' : '#dcfce7'; ?>;border-radius:7px;display:flex;align-items:center;justify-content:center;">
                <span class="dashicons dashicons-shield" style="color:<?php echo $health_failures ? '#dc2626' : '#059669'; ?>;font-size:15px;width:15px;height:15px;"></span>
            </div>
            <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('System Health Check', 'lafactory-lister-for-ebay'); ?></h2>
            <?php if ($health_failures): ?>
                <span class="lflister-badge" style="background:#fee2e2;color:#dc2626;border:1px solid #fca5a5;margin-left:auto;font-size:11px;">
                    <?php /* translators: %d: number of failing health checks */ printf(esc_html(_n('%d issue', '%d issues', $health_failures, 'lafactory-lister-for-ebay')), (int)$health_failures); ?>
                </span>
            <?php else: ?>
                <span class="lflister-badge lflister-badge-active" style="margin-left:auto;font-size:11px;">
                    <span class="lflister-pulse" style="margin-right:4px;"></span><?php esc_html_e('All checks pass', 'lafactory-lister-for-ebay'); ?>
                </span>
            <?php endif; ?>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:8px;">
            <?php foreach ($health_items as $hi): ?>
            <div style="display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:8px;background:<?php echo $hi['ok'] ? '#f0fdf4' : '#fef2f2'; ?>;border:1px solid <?php echo $hi['ok'] ? '#6ee7b7' : '#fca5a5'; ?>;">
                <span class="dashicons <?php echo $hi['ok'] ? 'dashicons-yes-alt' : 'dashicons-dismiss'; ?>"
                      style="font-size:16px;width:16px;height:16px;color:<?php echo $hi['ok'] ? '#059669' : '#dc2626'; ?>;flex-shrink:0;"></span>
                <div style="min-width:0;">
                    <div style="font-size:10px;color:#64748b;font-weight:600;text-transform:uppercase;letter-spacing:.04em;"><?php echo esc_html($hi['label']); ?></div>
                    <div style="font-size:12px;font-weight:700;color:<?php echo $hi['ok'] ? '#059669' : '#dc2626'; ?>;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?php echo esc_attr($hi['value']); ?>"><?php echo esc_html($hi['value']); ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    </div><!-- /lflister-tab-panel diagnostics -->

    <!-- ============================================================ -->
    <!-- TAB: MAINTENANCE                                             -->
    <!-- ============================================================ -->
    <div class="lflister-tab-panel" data-tab="maintenance">

    <!-- Actions section -->
    <div style="margin-top:0;margin-bottom:10px;">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:16px;">
            <div style="width:28px;height:28px;background:var(--lflister-success-bg);border-radius:7px;display:flex;align-items:center;justify-content:center;">
                <span class="dashicons dashicons-admin-generic" style="color:var(--lflister-success);font-size:15px;width:15px;height:15px;"></span>
            </div>
            <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('Actions', 'lafactory-lister-for-ebay'); ?></h2>
        </div>
        <div class="lflister-tools-grid">

            <div class="lflister-card lflister-card-success">
                <h2><span class="dashicons dashicons-update"></span><?php esc_html_e('Manual Sync', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Run a full synchronization cycle now.', 'lafactory-lister-for-ebay'); ?></p>
                <button type="button" class="lflister-btn lflister-btn-primary lflister-run-sync">
                    <span class="dashicons dashicons-update" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                    <?php esc_html_e('Run Sync Now', 'lafactory-lister-for-ebay'); ?>
                </button>
            </div>

            <div class="lflister-card">
                <h2><span class="dashicons dashicons-category"></span><?php esc_html_e('Sync Categories & Shipping', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Download the eBay category tree and shipping services for the selected marketplace.', 'lafactory-lister-for-ebay'); ?></p>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:4px;">
                    <?php
                    // The menu selects the working marketplace, lflister_site_id.
                    // Without `selected` the browser would keep the FIRST option
                    // (get_sites() sorts by name), and a click on "Categories"
                    // would download the category tree of another marketplace.
                    $lflister_sync_site_id  = (int) LFLISTER_Settings::get('site_id', 0);
                    $lflister_sync_sites    = LFLISTER_Settings::get_sites();
                    $lflister_sync_site_hit = false;
                    foreach ($lflister_sync_sites as $s) {
                        if ((int)$s['site_id'] === $lflister_sync_site_id) { $lflister_sync_site_hit = true; break; }
                    }
                    ?>
                    <select id="lflister-sync-site" aria-label="<?php esc_attr_e('eBay marketplace to sync', 'lafactory-lister-for-ebay'); ?>" style="height:34px;font-size:13px;border-radius:6px;border:1px solid var(--lflister-border);padding:0 8px;">
                        <?php if (!$lflister_sync_site_hit): ?>
                            <?php // The sites table does not know the configured marketplace
                                  // (partial seed). We expose it at the top anyway, selected,
                                  // otherwise the menu would fall back to the 1st row.?>
                            <option value="<?php echo esc_attr($lflister_sync_site_id); ?>" selected>
                                <?php /* translators: %d: eBay site ID */ echo esc_html(LFLISTER_Categories::get_site_name($lflister_sync_site_id) ?: sprintf(__('Site %d', 'lafactory-lister-for-ebay'), (int)$lflister_sync_site_id)); ?>
                            </option>
                        <?php endif; ?>
                        <?php foreach ($lflister_sync_sites as $site): ?>
                            <option value="<?php echo (int)$site['site_id']; ?>" <?php selected((int)$site['site_id'], $lflister_sync_site_id); ?>><?php echo esc_html($site['site']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-sync-cats">
                        <span class="dashicons dashicons-category" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                        <?php esc_html_e('Categories', 'lafactory-lister-for-ebay'); ?>
                    </button>
                    <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-sync-ship">
                        <span class="dashicons dashicons-car" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                        <?php esc_html_e('Shipping', 'lafactory-lister-for-ebay'); ?>
                    </button>
                </div>
                <div class="lflister-sync-result" style="margin-top:10px;"></div>
            </div>

            <div class="lflister-card">
                <h2><span class="dashicons dashicons-lock"></span><?php esc_html_e('Lock / Unlock Listings', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Prevent or allow auto-sync for all active listings at once.', 'lafactory-lister-for-ebay'); ?></p>
                <div style="display:flex;gap:8px;">
                    <button type="button" class="lflister-btn lflister-btn-warning lflister-btn-sm lflister-tool-action" data-action="lflister_lock_all">
                        <span class="dashicons dashicons-lock" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                        <?php esc_html_e('Lock All', 'lafactory-lister-for-ebay'); ?>
                    </button>
                    <button type="button" class="lflister-btn lflister-btn-success lflister-btn-sm lflister-tool-action" data-action="lflister_unlock_all">
                        <span class="dashicons dashicons-unlock" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                        <?php esc_html_e('Unlock All', 'lafactory-lister-for-ebay'); ?>
                    </button>
                </div>
                <div class="lflister-action-result" style="margin-top:10px;"></div>
            </div>

            <div class="lflister-card">
                <h2><span class="dashicons dashicons-archive"></span><?php esc_html_e('Archive Ended Listings', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Move all ended listings to Archived status to keep your listings list clean.', 'lafactory-lister-for-ebay'); ?></p>
                <button type="button" class="lflister-btn lflister-btn-sm lflister-archive-ended" style="background:var(--lflister-bg-dark);border:1px solid var(--lflister-border);color:var(--lflister-text);">
                    <span class="dashicons dashicons-archive" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Archive Ended', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div class="lflister-action-result" style="margin-top:10px;"></div>
            </div>

            <!-- Export Settings Backup -->
            <div class="lflister-card">
                <h2><span class="dashicons dashicons-backup"></span><?php esc_html_e('Export Settings Backup', 'lafactory-lister-for-ebay'); ?></h2>
                <p><?php esc_html_e('Download the plugin settings as a JSON file that Settings > Import Config restores. Credentials and tokens are left out, and templates stay in the database.', 'lafactory-lister-for-ebay'); ?></p>
                <button type="button" id="lflister-backup-btn" class="lflister-btn lflister-btn-ghost lflister-btn-sm" style="border-color:var(--lflister-primary);color:var(--lflister-primary);">
                    <span class="dashicons dashicons-download" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Download Backup', 'lafactory-lister-for-ebay'); ?>
                </button>
                <div id="lflister-backup-result" style="margin-top:8px;"></div>
            </div>

        </div>
    </div>

    <!-- Bulk price operations are intentionally routed to the Listings page:
         every remote mutation must carry an explicit, reviewable selection. -->
    <div style="margin-top:32px;margin-bottom:10px;">
        <div class="lflister-card" style="max-width:680px;">
            <h2><span class="dashicons dashicons-money-alt"></span> <?php esc_html_e('Bulk Price Operations', 'lafactory-lister-for-ebay'); ?></h2>
            <p style="color:var(--lflister-text-muted);font-size:13px;margin-bottom:16px;">
                <?php esc_html_e('Choose the exact listings first, review the selected count, then confirm the price or stock change before it is sent to eBay.', 'lafactory-lister-for-ebay'); ?>
            </p>
            <a class="lflister-btn lflister-btn-primary" href="<?php echo esc_url(admin_url('admin.php?page=lflister-listings')); ?>">
                <span class="dashicons dashicons-list-view" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Choose listings', 'lafactory-lister-for-ebay'); ?>
            </a>
        </div>
    </div>

    <!--
        DB Optimizer card (reads cached diag stats).
        This is the only place where "Optimize Tables" exists. OPTIMIZE TABLE
        destroys nothing, so it uses the routine confirmation level.
    -->
    <?php
    global $wpdb;
    $db_sizes = (array)($lflister_diag['db_sizes'] ?? []);
    $total_kb = array_sum($db_sizes);
    // danger_actions() counts rows in several tables: computed once per
    // render, then reused by every card and the script payload.
    $lflister_danger ??= LFLISTER_Tools::danger_actions();
    $lflister_opt  = $lflister_danger['optimize-db'];
    ?>
    <div class="lflister-card" style="margin-top:20px;" id="lflister-db-optimizer-card">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:16px;">
            <div style="width:28px;height:28px;background:#ecfdf5;border-radius:7px;display:flex;align-items:center;justify-content:center;">
                <span class="dashicons dashicons-database" style="color:#059669;font-size:14px;width:14px;height:14px;"></span>
            </div>
            <h3 style="margin:0;font-size:14px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('Database Optimizer','lafactory-lister-for-ebay'); ?></h3>
            <span style="margin-left:auto;font-size:13px;font-weight:700;color:var(--lflister-text-muted);"><?php echo number_format($total_kb, 1); ?> KB</span>
        </div>
        <p style="font-size:12px;color:var(--lflister-text-muted);margin-top:0;margin-bottom:14px;">
            <?php esc_html_e('Runs OPTIMIZE TABLE on the plugin tables to reclaim unused space. Nothing is deleted; tables are locked for the few seconds it takes.', 'lafactory-lister-for-ebay'); ?>
        </p>
        <?php if (!empty($db_sizes)): ?>
        <div style="display:flex;flex-direction:column;gap:6px;margin-bottom:16px;">
            <?php foreach ($db_sizes as $tbl => $kb):
                $short = str_replace($wpdb->prefix . 'lflister_', '', $tbl);
                $pct   = $total_kb > 0 ? round($kb / $total_kb * 100) : 0;
            ?>
            <div>
                <div style="display:flex;justify-content:space-between;margin-bottom:2px;">
                    <span style="font-size:11px;color:var(--lflister-text-muted);font-weight:500;"><?php echo esc_html($short); ?></span>
                    <span style="font-size:11px;font-weight:700;color:var(--lflister-text);"><?php echo number_format($kb, 1); ?> KB</span>
                </div>
                <div style="height:4px;background:var(--lflister-bg-dark,#f1f5f9);border-radius:99px;overflow:hidden;">
                    <div style="height:100%;width:<?php echo esc_attr($pct); ?>%;background:var(--lflister-primary);border-radius:99px;"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" class="lflister-btn lflister-btn-sm lflister-btn-ghost lflister-danger-confirm-btn"
                    data-confirm-id="optimize-db">
                <span class="dashicons dashicons-performance" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                <?php esc_html_e('Optimize Tables','lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" class="lflister-btn lflister-btn-sm lflister-btn-ghost lflister-clean-logs">
                <span class="dashicons dashicons-trash" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                <?php esc_html_e('Clean Old Logs','lafactory-lister-for-ebay'); ?>
            </button>
        </div>
        <div id="lflister-result-optimize-db" style="margin-top:10px;"></div>
    </div>

    </div><!-- /lflister-tab-panel maintenance -->

    <!-- ============================================================ -->
    <!-- TAB: DEVELOPER                                               -->
    <!-- ============================================================ -->
    <div class="lflister-tab-panel" data-tab="developer">

    <!-- System Info Export -->
    <div class="lflister-card lflister-card-primary lflister-card-collapsible" style="margin-top:0;" data-collapsible-id="tools-sysinfo" data-collapsible-default="open">
        <h2>
            <span class="dashicons dashicons-info"></span>
            <?php esc_html_e('System Information', 'lafactory-lister-for-ebay'); ?>
        </h2>
        <p style="margin-bottom:14px;"><?php esc_html_e('Copy system information for support tickets. This includes plugin version, PHP version, and configuration (no passwords).', 'lafactory-lister-for-ebay'); ?></p>
        <?php
        $sysinfo = [
            'Plugin Version'   => defined('LFLISTER_VERSION') ? LFLISTER_VERSION : 'unknown',
            'WordPress'        => get_bloginfo('version'),
            'PHP'              => PHP_VERSION,
            'WooCommerce'      => defined('WC_VERSION') ? WC_VERSION : 'N/A',
            'eBay Mode'        => LFLISTER_Plugin::is_sandbox() ? 'Sandbox' : 'Production',
            'Connected'        => LFLISTER_OAuth::is_connected() ? 'Yes' : 'No',
            'Sync Interval'    => get_option('lflister_sync_interval', 'disabled'),
            // Measured, not listed: the diagnostics already checked every table.
            'DB Tables'        => !empty($lflister_diag['plugin_tables_ok'])
                ? 'all present'
                : 'missing: ' . implode(', ', array_map('strval', (array)($lflister_diag['missing_tables'] ?? []))),
            'Multisite'        => is_multisite() ? 'Yes' : 'No',
            'SSL'              => is_ssl() ? 'Yes' : 'No',
            'Memory Limit'     => WP_MEMORY_LIMIT,
            'Max Execution'    => ini_get('max_execution_time') . 's',
        ];
        $info_str = "--- LaFactory Lister System Info ---
";
        foreach ($sysinfo as $k => $v) {
            $info_str .= sprintf("%-20s %s
", $k . ':', $v);
        }
        ?>
        <textarea id="lflister-sysinfo-text" readonly rows="8"
                  style="width:100%;font-family:monospace;font-size:12px;padding:12px;border:1px solid var(--lflister-border);border-radius:8px;background:var(--lflister-bg);resize:vertical;color:var(--lflister-text);"
        ><?php echo esc_textarea($info_str); ?></textarea>
        <div style="margin-top:10px;display:flex;gap:8px;">
            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm" id="lflister-copy-sysinfo">
                <span class="dashicons dashicons-clipboard" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Copy to Clipboard', 'lafactory-lister-for-ebay'); ?>
            </button>
        </div>
        <?php lflister_view_script('tools-2', ['copied' => __('Copied!', 'lafactory-lister-for-ebay')]); ?>
    </div>

    <!-- Backup JS -->
    <?php lflister_view_script('tools-3', [
        'preparing' => __('Preparing...', 'lafactory-lister-for-ebay'),
        'done'      => __('Backup downloaded.', 'lafactory-lister-for-ebay'),
        'failed'    => __('The backup failed. Reload the page and try again.', 'lafactory-lister-for-ebay'),
    ]); ?>

    <!--
        Database Stats Card.

        The table list comes from the database itself, the announced total is
        the sum of what is really counted, and the API call journal, the only
        table with unbounded growth, has its own purge path.
    -->
    <?php
    $lflister_inv     = (array)($lflister_diag['db_inventory'] ?? []);
    $lflister_inv_tbl = (array)($lflister_inv['tables'] ?? []);
    $lflister_api     = (array)($lflister_inv['api_log'] ?? []);
    $lflister_kb      = static function (float $kb): string {
        return $kb >= 1024
            /* translators: %s: size in megabytes */
            ? sprintf(__('%s MB', 'lafactory-lister-for-ebay'), number_format_i18n($kb / 1024, 1))
            /* translators: %s: size in kilobytes */
            : sprintf(__('%s KB', 'lafactory-lister-for-ebay'), number_format_i18n($kb, 1));
    };
    ?>
    <div class="lflister-card" style="margin-top:24px;margin-bottom:0;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;gap:12px;flex-wrap:wrap;">
            <div style="display:flex;align-items:center;gap:8px;">
                <div style="width:28px;height:28px;background:var(--lflister-primary-bg);border-radius:7px;display:flex;align-items:center;justify-content:center;">
                    <span class="dashicons dashicons-database" style="color:var(--lflister-primary);font-size:15px;width:15px;height:15px;"></span>
                </div>
                <h2 style="margin:0;font-size:15px;font-weight:700;"><?php esc_html_e('Database', 'lafactory-lister-for-ebay'); ?></h2>
            </div>
            <span style="font-size:12px;color:var(--lflister-text-muted);">
                <?php
                // The announced figure IS the sum of what is displayed below:
                // both come from the same inventory, row by row.
                $lflister_n_rows  = (int)($lflister_inv['total_rows'] ?? 0);
                $lflister_n_tabs  = (int)($lflister_inv['table_count'] ?? 0);
                printf(
                    /* translators: 1: "2,385 rows", 2: "28 tables", 3: total size. */
                    esc_html__('%1$s across %2$s, %3$s', 'lafactory-lister-for-ebay'),
                    esc_html(sprintf(
                        /* translators: %s = number of database rows. */
                        _n('%s row', '%s rows', $lflister_n_rows, 'lafactory-lister-for-ebay'),
                        number_format_i18n($lflister_n_rows)
                    )),
                    esc_html(sprintf(
                        /* translators: %s = number of database tables. */
                        _n('%s table', '%s tables', $lflister_n_tabs, 'lafactory-lister-for-ebay'),
                        number_format_i18n($lflister_n_tabs)
                    )),
                    esc_html($lflister_kb((float)($lflister_inv['total_size_kb'] ?? 0)))
                );
                ?>
            </span>
        </div>

        <?php if (!$lflister_inv_tbl): ?>
        <!-- Empty state: no plugin table in the database. That is not "0 rows",
             it is a broken install, and the screen must say so instead of showing
             an empty table that looks like a healthy database. -->
        <div class="lflister-status lflister-status-error" style="font-size:12px;">
            <span class="dashicons dashicons-warning"></span>
            <span><?php printf(
                /* translators: %s: table name pattern */
                esc_html__('No table matching %s exists in this database. The plugin recreates them on the next page load.', 'lafactory-lister-for-ebay'),
                esc_html(($lflister_inv['prefix'] ?? '') . '*')
            ); ?></span>
        </div>
        <?php else: ?>

        <?php if (!empty($lflister_api['exists'])): ?>
        <!-- The API call journal: the only table that fills itself with no
             bound. The retention is announced, and the purge is available
             right here. -->
        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;background:var(--lflister-bg-dark);border:1px solid var(--lflister-border);border-radius:8px;padding:12px 14px;margin-bottom:14px;">
            <div style="font-size:12px;color:var(--lflister-text-muted);line-height:1.6;">
                <strong style="color:var(--lflister-text);"><?php echo esc_html($lflister_api['table']); ?></strong>
                <?php esc_html_e('One row is written for every eBay API call.', 'lafactory-lister-for-ebay'); ?>
                <?php
                printf(
                    /* translators: 1: number of rows, 2: size, 3: retention in days. */
                    esc_html__('%1$s rows, %2$s. Retention: %3$s days.', 'lafactory-lister-for-ebay'),
                    esc_html(number_format_i18n((int)$lflister_api['rows'])),
                    esc_html($lflister_kb((float)$lflister_api['size_kb'])),
                    esc_html(number_format_i18n((int)$lflister_api['retention_days']))
                );
                if ((int)$lflister_api['oldest'] > 0) {
                    echo '<br>';
                    printf(
                        /* translators: 1: number of rows beyond retention, 2: date of the oldest row. */
                        esc_html__('%1$s rows are beyond retention. Oldest entry: %2$s.', 'lafactory-lister-for-ebay'),
                        esc_html(number_format_i18n((int)$lflister_api['stale'])),
                        esc_html(wp_date(get_option('date_format') . ' H:i', (int)$lflister_api['oldest']))
                    );
                }
                if ((int)$lflister_api['undated'] > 0) {
                    echo '<br>';
                    printf(
                        /* translators: %s = number of rows with no timestamp. */
                        esc_html__('%s rows carry no timestamp and are never purged.', 'lafactory-lister-for-ebay'),
                        esc_html(number_format_i18n((int)$lflister_api['undated']))
                    );
                }
                ?>
            </div>
            <div style="text-align:right;">
                <div style="display:flex;align-items:center;gap:8px;justify-content:flex-end;">
                    <label for="lflister-api-log-days" style="font-size:11px;color:var(--lflister-text-muted);font-weight:600;">
                        <?php esc_html_e('Delete rows older than', 'lafactory-lister-for-ebay'); ?>
                    </label>
                    <select id="lflister-api-log-days" class="lflister-form-control" style="height:30px;font-size:12px;width:auto;">
                        <?php foreach ((array)($lflister_api['windows'] ?? []) as $lflister_w => $lflister_w_rows): ?>
                        <option value="<?php echo (int)$lflister_w; ?>" <?php selected((int)$lflister_w, (int)$lflister_api['retention_days']); ?>>
                            <?php
                            printf(
                                /* translators: 1: number of days, 2: number of matching rows. */
                                esc_html__('%1$s days (%2$s rows)', 'lafactory-lister-for-ebay'),
                                esc_html(number_format_i18n((int)$lflister_w)),
                                esc_html(number_format_i18n((int)$lflister_w_rows))
                            );
                            ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" id="lflister-api-log-purge-btn"
                            class="lflister-btn lflister-btn-sm lflister-btn-ghost lflister-danger-confirm-btn"
                            data-confirm-id="purge-api-log">
                        <span class="dashicons dashicons-trash" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                        <?php echo esc_html(($lflister_danger ??= LFLISTER_Tools::danger_actions())['purge-api-log']['button']); ?>
                    </button>
                </div>
                <div id="lflister-result-purge-api-log" style="margin-top:6px;"></div>
            </div>
        </div>
        <?php
                $lflister_w_js = [];
                foreach ((array)($lflister_api['windows'] ?? []) as $lflister_w => $lflister_w_rows) {
                    $lflister_w_js[(int)$lflister_w] = [
                        'days'   => (int)$lflister_w,
                        'counts' => [
                            sprintf(
                                /* translators: 1: number of rows, 2: number of days. */
                                _n('%1$s row older than %2$s days', '%1$s rows older than %2$s days', (int)$lflister_w_rows, 'lafactory-lister-for-ebay'),
                                number_format_i18n((int)$lflister_w_rows),
                                number_format_i18n((int)$lflister_w)
                            ),
                            sprintf(
                                /* translators: %s = number of rows kept. */
                                _n('%s row kept', '%s rows kept', max(0, (int)$lflister_api['rows'] - (int)$lflister_w_rows), 'lafactory-lister-for-ebay'),
                                number_format_i18n(max(0, (int)$lflister_api['rows'] - (int)$lflister_w_rows))
                            ),
                        ],
                    ];
                }
        lflister_view_script('tools-api-log-purge', ['windows' => $lflister_w_js]);
        ?>
        <?php endif; ?>

        <div class="lflister-table-wrap" style="margin:0;">
            <table class="lflister-table" style="margin:0;">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Table', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:100px;text-align:right;"><?php esc_html_e('Rows', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:100px;text-align:right;"><?php esc_html_e('Size', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:160px;"><?php esc_html_e('Fill', 'lafactory-lister-for-ebay'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $lflister_max_rows = max(1, max(array_column($lflister_inv_tbl, 'rows')));
                foreach ($lflister_inv_tbl as $lflister_stat):
                    $lflister_fill  = min(100, (int)round($lflister_stat['rows'] / $lflister_max_rows * 100));
                    $lflister_color = $lflister_fill > 75 ? 'var(--lflister-primary)' : ($lflister_fill > 40 ? 'var(--lflister-success)' : 'var(--lflister-text-muted)');
                ?>
                <tr>
                    <td style="font-size:12px;font-family:monospace;color:var(--lflister-text-muted);">
                        <span style="font-weight:700;color:var(--lflister-text);font-family:inherit;"><?php echo esc_html($lflister_stat['label']); ?></span>
                        <?php if ($lflister_stat['kind'] === 'log'): ?>
                        <span style="font-size:9px;font-family:inherit;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--lflister-warning);border:1px solid var(--lflister-warning);border-radius:3px;padding:0 4px;margin-left:6px;vertical-align:1px;"><?php esc_html_e('log', 'lafactory-lister-for-ebay'); ?></span>
                        <?php endif; ?>
                        <span style="font-size:10px;margin-left:4px;opacity:.6;"><?php echo esc_html($lflister_stat['table']); ?></span>
                    </td>
                    <td style="text-align:right;font-weight:700;"><?php echo esc_html(number_format_i18n((int)$lflister_stat['rows'])); ?></td>
                    <td style="text-align:right;color:var(--lflister-text-muted);font-size:12px;"><?php echo $lflister_stat['size_kb'] > 0 ? esc_html($lflister_kb((float)$lflister_stat['size_kb'])) : '-'; ?></td>
                    <td>
                        <div style="height:6px;background:var(--lflister-border);border-radius:3px;overflow:hidden;">
                            <div style="height:100%;width:<?php echo (int)$lflister_fill; ?>%;background:<?php echo esc_attr($lflister_color); ?>;border-radius:3px;transition:width .5s ease;"></div>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p style="font-size:11px;color:var(--lflister-text-muted);margin:10px 0 0;">
            <?php esc_html_e('Every table whose name starts with the plugin prefix is listed, with an exact COUNT(*) - never an information_schema estimate. Rows are counted raw: a soft-deleted template still occupies a row.', 'lafactory-lister-for-ebay'); ?>
        </p>
        <?php endif; ?>
    </div>

    <!-- Schedule Sync & Quick Shortcut cards -->
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:24px;margin-bottom:0;">

        <!-- Schedule Sync Card -->
        <div class="lflister-card" style="margin:0;">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;">
                <div style="width:28px;height:28px;background:var(--lflister-primary-bg);border-radius:7px;display:flex;align-items:center;justify-content:center;">
                    <span class="dashicons dashicons-clock" style="color:var(--lflister-primary);font-size:15px;width:15px;height:15px;"></span>
                </div>
                <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('Sync Schedule', 'lafactory-lister-for-ebay'); ?></h2>
            </div>
            <?php
            $sync_interval_val = get_option('lflister_sync_interval', 'disabled');
            $next_sync_ts = wp_next_scheduled('lflister_cron_sync');
            ?>
            <div style="display:flex;flex-direction:column;gap:12px;">
                <div style="display:flex;align-items:center;gap:10px;">
                    <div style="flex:1;">
                        <div style="font-size:11px;color:var(--lflister-text-muted);font-weight:600;margin-bottom:4px;"><?php esc_html_e('Current interval', 'lafactory-lister-for-ebay'); ?></div>
                        <div style="font-size:16px;font-weight:800;color:<?php echo LFLISTER_Settings::canonical_sync_interval($sync_interval_val) === 'disabled' ? 'var(--lflister-danger)' : 'var(--lflister-success)'; ?>;">
                            <?php echo esc_html(LFLISTER_Settings::sync_interval_label($sync_interval_val)); ?>
                        </div>
                    </div>
                    <?php if ($next_sync_ts): ?>
                    <div style="text-align:right;">
                        <div style="font-size:11px;color:var(--lflister-text-muted);font-weight:600;margin-bottom:4px;"><?php esc_html_e('Next run', 'lafactory-lister-for-ebay'); ?></div>
                        <div style="font-size:13px;font-weight:700;color:var(--lflister-primary);">
                            <?php /* translators: %s: time until the next sync, such as "20 minutes" */ echo esc_html(sprintf(__('in %s', 'lafactory-lister-for-ebay'), human_time_diff(time(), $next_sync_ts))); ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                <?php if (LFLISTER_Settings::canonical_sync_interval($sync_interval_val) !== 'disabled' && $next_sync_ts): ?>
                <div style="background:var(--lflister-bg-dark);border-radius:6px;padding:10px 12px;">
                    <div style="font-size:11px;color:var(--lflister-text-muted);margin-bottom:4px;"><?php esc_html_e('Next sync at', 'lafactory-lister-for-ebay'); ?></div>
                    <div style="font-size:12px;font-weight:600;color:var(--lflister-text);">
                        <?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $next_sync_ts)); ?>
                    </div>
                </div>
                <?php elseif (LFLISTER_Settings::canonical_sync_interval($sync_interval_val) === 'disabled'): ?>
                <div style="background:var(--lflister-danger-bg);border-radius:6px;padding:10px 12px;border:1px solid var(--lflister-danger-border);">
                    <div style="font-size:12px;color:var(--lflister-danger);font-weight:600;display:flex;align-items:center;gap:6px;">
                        <span class="dashicons dashicons-warning" style="font-size:13px;width:13px;height:13px;"></span>
                        <?php esc_html_e('Auto-sync is disabled. Products won\'t update automatically.', 'lafactory-lister-for-ebay'); ?>
                    </div>
                </div>
                <?php endif; ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-settings&tab=sync')); ?>"
                   class="lflister-btn lflister-btn-ghost lflister-btn-sm" style="align-self:flex-start;">
                    <span class="dashicons dashicons-admin-settings" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Configure', 'lafactory-lister-for-ebay'); ?>
                </a>
            </div>
        </div>

        <!-- Quick Navigation Card -->
        <div class="lflister-card" style="margin:0;">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;">
                <div style="width:28px;height:28px;background:var(--lflister-primary-bg);border-radius:7px;display:flex;align-items:center;justify-content:center;">
                    <span class="dashicons dashicons-arrow-right-alt2" style="color:var(--lflister-primary);font-size:15px;width:15px;height:15px;"></span>
                </div>
                <h2 style="margin:0;font-size:15px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('Quick Navigation', 'lafactory-lister-for-ebay'); ?></h2>
            </div>
            <?php
            $quick_nav = [
                ['url' => admin_url('admin.php?page=lflister-listings'), 'icon' => 'dashicons-store', 'label' => __('All Listings', 'lafactory-lister-for-ebay'), 'color' => '#059669'],
                ['url' => admin_url('admin.php?page=lflister-templates'), 'icon' => 'dashicons-layout', 'label' => __('Templates', 'lafactory-lister-for-ebay'), 'color' => '#2563eb'],
                ['url' => admin_url('admin.php?page=lflister-sync-logs'), 'icon' => 'dashicons-list-view', 'label' => __('Sync Logs', 'lafactory-lister-for-ebay'), 'color' => '#0ea5e9'],
                ['url' => admin_url('admin.php?page=lflister-settings'), 'icon' => 'dashicons-admin-settings', 'label' => __('Settings', 'lafactory-lister-for-ebay'), 'color' => '#64748b'],
                ['url' => admin_url('admin.php?page=lflister-orders'), 'icon' => 'dashicons-cart', 'label' => __('Orders', 'lafactory-lister-for-ebay'), 'color' => '#d97706'],
            ];
            ?>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;">
                <?php foreach ($quick_nav as $qn): ?>
                <a href="<?php echo esc_url($qn['url']); ?>"
                   style="display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:7px;border:1px solid var(--lflister-border);background:var(--lflister-bg);text-decoration:none;transition:all .15s;"
                   onmouseenter="this.style.background='var(--lflister-primary-bg)';this.style.borderColor='var(--lflister-primary)';"
                   onmouseleave="this.style.background='var(--lflister-bg)';this.style.borderColor='var(--lflister-border)';">
                    <span class="dashicons <?php echo esc_attr($qn['icon']); ?>" style="font-size:14px;width:14px;height:14px;color:<?php echo esc_attr($qn['color']); ?>;"></span>
                    <span style="font-size:12px;font-weight:600;color:var(--lflister-text);"><?php echo esc_html($qn['label']); ?></span>
                </a>
                <?php endforeach; ?>
            </div>
        </div>

    </div>


    <!-- Admin tools: cache, cron tick, archive and log upkeep, reference data. -->
    <div class="lflister-card" style="margin-top:20px;" id="lflister-v120-admin-tools">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;">
            <div style="width:28px;height:28px;background:#f5f3ff;border-radius:7px;display:flex;align-items:center;justify-content:center;">
                <span class="dashicons dashicons-admin-tools" style="color:var(--lflister-primary);font-size:14px;width:14px;height:14px;"></span>
            </div>
            <h3 style="margin:0;font-size:14px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('Admin Tools', 'lafactory-lister-for-ebay'); ?></h3>
        </div>
        <p style="font-size:12px;color:var(--lflister-text-muted);margin-top:0;margin-bottom:14px;">
            <?php esc_html_e('Maintenance utilities for the listing, sync and cache subsystems.', 'lafactory-lister-for-ebay'); ?>
        </p>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" class="lflister-btn lflister-btn-sm lflister-btn-ghost" id="lflister-v120-clear-cache">
                <span class="dashicons dashicons-trash" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                <?php esc_html_e('Clear Cache', 'lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" class="lflister-btn lflister-btn-sm lflister-btn-ghost" id="lflister-v120-run-cron">
                <span class="dashicons dashicons-update" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                <?php esc_html_e('Run Cron Now', 'lafactory-lister-for-ebay'); ?>
            </button>
            <!-- Additional maintenance tools. -->
            <button type="button" class="lflister-btn lflister-btn-sm lflister-btn-ghost" id="lflister-wpl-optimize-logs">
                <?php esc_html_e('Optimize log tables', 'lafactory-lister-for-ebay'); ?>
            </button>
            <?php if (current_user_can('manage_options')): // the handler refuses anyone else ?>
            <button type="button" class="lflister-btn lflister-btn-sm lflister-btn-ghost lflister-btn-danger" id="lflister-wpl-clean-archive">
                <?php esc_html_e('Delete ended listings (90d)', 'lafactory-lister-for-ebay'); ?>
            </button>
            <?php endif; ?>
            <button type="button" class="lflister-btn lflister-btn-sm lflister-btn-ghost" id="lflister-wpl-env-checks">
                <?php esc_html_e('PHP environment checks', 'lafactory-lister-for-ebay'); ?>
            </button>
            <!-- Item specifics conflict detection -->
            <button type="button" class="lflister-btn lflister-btn-sm lflister-btn-ghost" id="lflister-wpl-specifics-conflicts">
                <?php esc_html_e('Item Specifics conflicts', 'lafactory-lister-for-ebay'); ?>
            </button>
            <!-- Revision queue -->
            <button type="button" class="lflister-btn lflister-btn-sm lflister-btn-ghost" id="lflister-wpl-revision-queue">
                <?php esc_html_e('Revision queue', 'lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" class="lflister-btn lflister-btn-sm lflister-btn-ghost" id="lflister-wpl-process-revisions">
                <?php esc_html_e('Process revisions now', 'lafactory-lister-for-ebay'); ?>
            </button>
            <!-- Sync reference data: for the marketplace picked here, the
                 shop's own by default, never eBay US for everyone. -->
            <?php $lflister_sync_site_default = (int) LFLISTER_Settings::get('site_id', 0); ?>
            <label class="screen-reader-text" for="lflister-wpl-sync-site"><?php esc_html_e('eBay marketplace to sync', 'lafactory-lister-for-ebay'); ?></label>
            <select id="lflister-wpl-sync-site" class="lflister-form-control" style="width:auto;display:inline-block;">
                <?php foreach (LFLISTER_Settings::get_sites() as $lflister_sync_site): ?>
                    <option value="<?php echo (int) $lflister_sync_site['site_id']; ?>" <?php selected((int) $lflister_sync_site['site_id'], $lflister_sync_site_default); ?>><?php echo esc_html((string) $lflister_sync_site['site']); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="lflister-btn lflister-btn-sm lflister-btn-ghost" id="lflister-wpl-sync-reference">
                <?php esc_html_e('Sync eBay reference data', 'lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" class="lflister-btn lflister-btn-sm lflister-btn-ghost" id="lflister-wpl-export-catmap">
                <?php esc_html_e('Export category map CSV', 'lafactory-lister-for-ebay'); ?>
            </button>
            <label class="lflister-btn lflister-btn-sm lflister-btn-ghost" style="cursor:pointer;">
                <?php esc_html_e('Import category map CSV', 'lafactory-lister-for-ebay'); ?>
                <input type="file" id="lflister-wpl-import-catmap" accept=".csv" style="display:none;" />
            </label>
        </div>
        <div id="lflister-v120-tools-result" style="margin-top:10px;font-size:12px;color:var(--lflister-text-muted);"></div>
        <div id="lflister-wpl-env-grid" style="margin-top:10px;font-size:12px;display:none;"></div>
    </div>
    <?php lflister_view_script('tools-5', [
    'v0' => lflister_js_text(wp_create_nonce('lflister_nonce')),
    'v1' => lflister_js_text(__('Working...', 'lafactory-lister-for-ebay')),
    'v7' => lflister_js_text(__('Running checks...', 'lafactory-lister-for-ebay')),
    'v8' => lflister_js_text(__('Check', 'lafactory-lister-for-ebay')),
    'v9' => lflister_js_text(__('Value', 'lafactory-lister-for-ebay')),
    'v10' => lflister_js_text(__('Status', 'lafactory-lister-for-ebay')),
    'v11' => lflister_js_text(__('Detail', 'lafactory-lister-for-ebay')),
    'v21' => lflister_js_text(__('expired', 'lafactory-lister-for-ebay')),
    'v22' => lflister_js_text(__('live on eBay, missing from its active list', 'lafactory-lister-for-ebay')),
    'v23' => lflister_js_text(__('gone from eBay', 'lafactory-lister-for-ebay')),
    'v24' => lflister_js_text(__('not verified', 'lafactory-lister-for-ebay')),
    'v25' => lflister_js_text(__('Asking eBay for the active list of every account...', 'lafactory-lister-for-ebay')),
    'v26' => lflister_js_text(__('Account', 'lafactory-lister-for-ebay')),
    'v27' => lflister_js_text(__('eBay user', 'lafactory-lister-for-ebay')),
    'v28' => lflister_js_text(__('Listings eBay currently reports as active for this account. In brackets: the sum of their quantities on eBay.', 'lafactory-lister-for-ebay')),
    'v29' => lflister_js_text(__('Live (total qty)', 'lafactory-lister-for-ebay')),
    'v30' => lflister_js_text(__('DB Active', 'lafactory-lister-for-ebay')),
    'v31' => lflister_js_text(__('On eBay only', 'lafactory-lister-for-ebay')),
    'v32' => lflister_js_text(__('In database only', 'lafactory-lister-for-ebay')),
    'v33' => lflister_js_text(__('Qty mismatches', 'lafactory-lister-for-ebay')),
    'v34' => lflister_js_text(__('Price mismatches', 'lafactory-lister-for-ebay')),
    'v35' => lflister_js_text(__('Errors', 'lafactory-lister-for-ebay')),
    'v36' => lflister_js_text(__('On eBay only: active on eBay but not Active in this database. A listing published by another tool under the same eBay account looks exactly like a listing this plugin has lost - the audit cannot tell them apart, so check the item before acting on it.', 'lafactory-lister-for-ebay')),
    'v52' => lflister_js_text(__('Loading queue...', 'lafactory-lister-for-ebay')),
    'v53' => lflister_js_text(__('Revision queue is empty.', 'lafactory-lister-for-ebay')),
    'v54' => lflister_js_text(__('Scanning...', 'lafactory-lister-for-ebay')),
    'v55' => lflister_js_text(__('No item specifics conflict detected.', 'lafactory-lister-for-ebay')),
    'v56' => lflister_js_text(__('Exported.', 'lafactory-lister-for-ebay')),
    'done'      => __('Done.', 'lafactory-lister-for-ebay'),
    /* translators: %d: HTTP status code */
    'httpError' => __('The request failed (HTTP %d).', 'lafactory-lister-for-ebay'),
    'cols'      => [
        'listing'  => __('Listing', 'lafactory-lister-for-ebay'),
        'item'     => __('Item', 'lafactory-lister-for-ebay'),
        'product'  => __('Product', 'lafactory-lister-for-ebay'),
        'template' => __('Template', 'lafactory-lister-for-ebay'),
        'lastSync' => __('Last sync', 'lafactory-lister-for-ebay'),
        'category' => __('Category', 'lafactory-lister-for-ebay'),
        'aspect'   => __('Aspect', 'lafactory-lister-for-ebay'),
        'value'    => __('Value', 'lafactory-lister-for-ebay'),
        'issue'    => __('Issue', 'lafactory-lister-for-ebay'),
    ],
    'archiveNone'  => __('No ended listing older than 90 days: nothing to delete.', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of ended listing rows the cleanup would delete */
    'archiveAsk'   => __('Delete %d ended listing(s) older than 90 days? Their link between the product and its eBay ItemID, and their relist history, are deleted for good.', 'lafactory-lister-for-ebay'),
    'archiveTitle' => __('Delete old ended listings', 'lafactory-lister-for-ebay'),
    'archiveOk'    => __('Delete', 'lafactory-lister-for-ebay'),
    'notSentTitle' => __('Action not run', 'lafactory-lister-for-ebay'),
    'notSentBody'  => __('The confirmation box could not open on this page, so nothing was changed. Reload the page and try again.', 'lafactory-lister-for-ebay'),
]); ?>

    <!--
        WP-Cron Health Card.

        The card reads the WP-cron queue itself, so it lists the plugin tasks
        that are really scheduled: OAuth token refresh, template trash purge,
        background inventory check, API journal retention.
    -->
    <?php
    $cron_jobs = LFLISTER_Tools::cron_inventory();
    $alt_cron = defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON;
    $disable_cron = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
    ?>
    <div class="lflister-card" style="margin-top:20px;">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;">
            <div style="width:28px;height:28px;background:#f0f9ff;border-radius:7px;display:flex;align-items:center;justify-content:center;">
                <span class="dashicons dashicons-backup" style="color:var(--lflister-info);font-size:14px;width:14px;height:14px;"></span>
            </div>
            <h3 style="margin:0;font-size:14px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('WP-Cron Health', 'lafactory-lister-for-ebay'); ?></h3>
            <?php if ($disable_cron): ?>
                <span class="lflister-badge lflister-badge-error" style="margin-left:auto;"><?php esc_html_e('DISABLE_WP_CRON is set', 'lafactory-lister-for-ebay'); ?></span>
            <?php elseif ($alt_cron): ?>
                <span class="lflister-badge lflister-badge-warning" style="margin-left:auto;"><?php esc_html_e('Alternate Cron', 'lafactory-lister-for-ebay'); ?></span>
            <?php else: ?>
                <span class="lflister-badge lflister-badge-active" style="margin-left:auto;"><?php esc_html_e('WP-Cron Active', 'lafactory-lister-for-ebay'); ?></span>
            <?php endif; ?>
        </div>
        <?php if ($disable_cron): ?>
        <div style="background:var(--lflister-danger-bg);border:1px solid var(--lflister-danger);border-radius:8px;padding:12px 16px;margin-bottom:14px;font-size:12px;color:var(--lflister-danger);">
            <strong><?php esc_html_e('Warning:', 'lafactory-lister-for-ebay'); ?></strong>
            <?php esc_html_e('DISABLE_WP_CRON is set in wp-config.php. Scheduled syncs will not run automatically. Set up a real server cron or remove this constant.', 'lafactory-lister-for-ebay'); ?>
        </div>
        <?php endif; ?>
        <?php if (!$cron_jobs): ?>
        <!-- Empty state: no plugin task in the queue. That is not "nothing to
             show", it is an install that will never sync on its own, and the
             screen must say so. -->
        <div class="lflister-status lflister-status-error" style="font-size:12px;">
            <span class="dashicons dashicons-warning"></span>
            <span><?php esc_html_e('No LaFactory Lister job is in the WP-Cron queue. Nothing will run automatically. Open Settings > Sync to schedule one.', 'lafactory-lister-for-ebay'); ?></span>
        </div>
        <?php else: ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px;">
            <?php foreach ($cron_jobs as $job): ?>
            <div style="background:var(--lflister-bg);border:1px solid var(--lflister-border);border-radius:8px;padding:12px;display:flex;align-items:center;gap:10px;">
                <div style="width:8px;height:8px;border-radius:50%;flex-shrink:0;background:<?php echo $job['has_handler'] ? 'var(--lflister-success)' : 'var(--lflister-warning)'; ?>;<?php echo $job['has_handler'] ? 'box-shadow:0 0 0 3px rgba(5,150,105,.2);' : ''; ?>"></div>
                <div style="flex:1;min-width:0;">
                    <div style="font-size:12px;font-weight:700;color:var(--lflister-text);"><?php echo esc_html($job['label']); ?></div>
                    <div style="font-size:10px;color:var(--lflister-text-muted);margin-top:1px;">
                        <?php
                        printf(
                            /* translators: 1: relative time until the next run, 2: recurrence. */
                            esc_html__('Next: %1$s (%2$s)', 'lafactory-lister-for-ebay'),
                            esc_html(human_time_diff(time(), $job['next_ts'])),
                            esc_html($job['recurrence'])
                        );
                        ?>
                    </div>
                    <?php if (!$job['has_handler']): ?>
                    <!-- The REAL anomaly: a scheduled task with no listener.
                         It will fire and do nothing. -->
                    <div style="font-size:10px;color:var(--lflister-warning);margin-top:1px;">
                        <?php esc_html_e('Scheduled, but no handler is listening', 'lafactory-lister-for-ebay'); ?>
                    </div>
                    <?php endif; ?>
                    <div style="font-size:9px;color:var(--lflister-text-muted);opacity:.7;font-family:monospace;margin-top:1px;"><?php echo esc_html($job['hook']); ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div style="margin-top:12px;font-size:11px;color:var(--lflister-text-muted);">
            <?php /* translators: %s: server date and time */ printf(esc_html__('Server time: %s', 'lafactory-lister-for-ebay'), esc_html(date_i18n('Y-m-d H:i:s T'))); ?>
        </div>
    </div>

    </div><!-- /lflister-tab-panel developer -->

    <!-- ============================================================ -->
    <!-- TAB: ADVANCED (Danger Zone)                                  -->
    <!-- ============================================================ -->
    <div class="lflister-tab-panel" data-tab="advanced">

    <!--
        Enhanced Danger Zone with confirmation dialogs.

        The cards are rendered from LFLISTER_Tools::danger_actions(), which carries
        the ceremony level AND the name of the real handler, so
        `wp ebay danger_audit` can refuse a button without a handler. Each card
        announces the REAL count of what is about to disappear. OPTIMIZE TABLE
        destroys nothing, so it lives on the "Database Optimizer" card of the
        Maintenance tab.
    -->
    <?php
    $lflister_danger ??= LFLISTER_Tools::danger_actions();
    $lflister_dz_meta = [
        'drop-tables' => [
            'icon'  => 'dashicons-trash',
            'label' => __('Drop All Tables', 'lafactory-lister-for-ebay'),
            'lead'  => __('Permanently deletes all plugin database tables. Right now that is:', 'lafactory-lister-for-ebay'),
        ],
        'clear-logs'  => [
            'icon'  => 'dashicons-list-view',
            'label' => __('Clear All Sync Logs', 'lafactory-lister-for-ebay'),
            'lead'  => __('Permanently deletes the whole sync history. Right now that is:', 'lafactory-lister-for-ebay'),
        ],
    ];
    ?>
    <div class="lflister-danger-zone" style="margin-top:0;">
        <h3>
            <span class="dashicons dashicons-warning" style="font-size:16px;width:16px;height:16px;margin-top:1px;"></span>
            <?php esc_html_e('Danger Zone', 'lafactory-lister-for-ebay'); ?>
        </h3>
        <p style="color:#991b1b;font-size:13px;margin-bottom:16px;"><?php esc_html_e('These actions delete data permanently and cannot be undone. Maintenance operations live under the Maintenance tab.', 'lafactory-lister-for-ebay'); ?></p>

        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px;">

            <?php foreach ($lflister_dz_meta as $lflister_dz_id => $lflister_dz): $lflister_a = $lflister_danger[$lflister_dz_id]; ?>
            <div style="background:#fff5f5;border:1px solid #fca5a5;border-radius:10px;padding:20px;">
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px;">
                    <span class="dashicons <?php echo esc_attr($lflister_dz['icon']); ?>" style="font-size:18px;width:18px;height:18px;color:#dc2626;"></span>
                    <strong style="font-size:14px;color:#991b1b;"><?php echo esc_html($lflister_dz['label']); ?></strong>
                </div>
                <p style="font-size:12px;color:#7f1d1d;margin-bottom:12px;"><?php echo esc_html($lflister_dz['lead']); ?></p>
                <ul style="font-size:11px;color:#7f1d1d;margin:0 0 14px 16px;line-height:1.8;">
                    <?php foreach ($lflister_a['counts'] as $lflister_line): ?>
                    <li><?php echo esc_html($lflister_line); ?></li>
                    <?php endforeach; ?>
                </ul>
                <button type="button" class="lflister-btn lflister-btn-danger lflister-btn-sm lflister-danger-confirm-btn"
                        data-confirm-id="<?php echo esc_attr($lflister_dz_id); ?>">
                    <span class="dashicons dashicons-trash" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php echo esc_html($lflister_a['button']); ?>
                </button>
                <div id="lflister-result-<?php echo esc_attr($lflister_dz_id); ?>" style="margin-top:8px;"></div>
            </div>
            <?php endforeach; ?>

        </div>
    </div>


<!-- Tips Panel -->
<?php
$tips = [
    ['icon' => 'dashicons-update', 'color' => '#2563eb', 'title' => __('Schedule syncs', 'lafactory-lister-for-ebay'), 'text' => __('Set up cron-based auto-sync in Settings > Sync for hands-free listing updates.', 'lafactory-lister-for-ebay')],
    ['icon' => 'dashicons-layout', 'color' => '#7c3aed', 'title' => __('Use templates', 'lafactory-lister-for-ebay'), 'text' => __('Group products into templates by category to apply consistent pricing rules and eBay settings.', 'lafactory-lister-for-ebay')],
    ['icon' => 'dashicons-chart-bar', 'color' => '#059669', 'title' => __('Monitor errors', 'lafactory-lister-for-ebay'), 'text' => __('Check the Sync Logs weekly and fix the errors they list.', 'lafactory-lister-for-ebay')],
    ['icon' => 'dashicons-admin-users', 'color' => '#d97706', 'title' => __('Respond fast', 'lafactory-lister-for-ebay'), 'text' => __('Answer buyer messages quickly: check Messages every day.', 'lafactory-lister-for-ebay')],
];
?>
<div class="lflister-card" style="margin-top:24px;">
    <div style="display:flex;align-items:center;gap:8px;margin-bottom:16px;">
        <div style="width:28px;height:28px;background:#fef3c7;border-radius:7px;display:flex;align-items:center;justify-content:center;">
            <span class="dashicons dashicons-lightbulb" style="color:#d97706;font-size:15px;width:15px;height:15px;"></span>
        </div>
        <h3 style="margin:0;font-size:14px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('Tips', 'lafactory-lister-for-ebay'); ?></h3>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:12px;">
        <?php foreach ($tips as $tip): ?>
        <div style="background:var(--lflister-bg);border-radius:var(--lflister-radius-sm);padding:14px;border:1px solid var(--lflister-border);">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                <div style="width:28px;height:28px;background:<?php echo esc_attr($tip['color']); ?>18;border-radius:7px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                    <span class="dashicons <?php echo esc_attr($tip['icon']); ?>" style="color:<?php echo esc_attr($tip['color']); ?>;font-size:14px;width:14px;height:14px;"></span>
                </div>
                <span style="font-size:12px;font-weight:700;color:var(--lflister-text);"><?php echo esc_html($tip['title']); ?></span>
            </div>
            <p style="font-size:12px;color:var(--lflister-text-muted);margin:0;line-height:1.5;"><?php echo esc_html($tip['text']); ?></p>
        </div>
        <?php endforeach; ?>
    </div>
</div>


<!-- Diagnostic export tool -->
<div class="lflister-card lflister-card-collapsible" style="margin-top:20px;" data-collapsible-id="tools-diag" data-collapsible-default="open">
    <h2><span class="dashicons dashicons-media-text"></span> <?php esc_html_e('Diagnostic Export', 'lafactory-lister-for-ebay'); ?></h2>
    <p style="font-size:13px;color:var(--lflister-text-light);margin:0 0 14px;"><?php esc_html_e('Copy a short diagnostic summary for support: plugin, WordPress and PHP versions, eBay mode, connection and sync cadence. No password or token is included.', 'lafactory-lister-for-ebay'); ?></p>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <button type="button" id="lflister-copy-diagnostics" class="lflister-btn lflister-btn-ghost lflister-btn-sm">
            <span class="dashicons dashicons-clipboard" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
            <?php esc_html_e('Copy to Clipboard', 'lafactory-lister-for-ebay'); ?>
        </button>
    </div>
</div>

<?php lflister_view_script('tools-6', [
    'v0' => lflister_js_text(LFLISTER_VERSION),
    'v1' => lflister_js_text(get_bloginfo('version')),
    'v2' => lflister_js_text(PHP_VERSION),
    'v3' => (bool) (LFLISTER_Plugin::is_sandbox()),
    'v4' => (bool) (LFLISTER_OAuth::is_connected()),
    'v5' => lflister_js_text(get_option('lflister_sync_interval', 'disabled')),
    'v6' => lflister_js_text(__('Copied!', 'lafactory-lister-for-ebay')),
    'v7' => lflister_js_text(__('Copy to Clipboard', 'lafactory-lister-for-ebay')),
]); ?>

    </div><!-- /lflister-tab-panel advanced -->

    <!-- ============================================================ -->
    <!-- TAB: IMPORT (migration cards)                              -->
    <!-- ============================================================ -->
    <div class="lflister-tab-panel" data-tab="import" style="display:none;">

    <!-- Migration card: import listings created by another eBay plugin -->
    <div class="lflister-card" style="margin-top:16px;" id="lflister-wplister-migrate-card">
        <h2 style="margin:0 0 6px;">
            <span class="dashicons dashicons-migrate" aria-hidden="true"></span>
            <?php esc_html_e('Import from WP-Lister for eBay', 'lafactory-lister-for-ebay'); ?>
        </h2>
        <p style="margin:0 0 14px;color:var(--lflister-text-muted);">
            <?php esc_html_e('Detected WP-Lister tables (wp_ebay_profiles / wp_ebay_auctions / wp_ebay_orders) will be copied into LaFactory Lister templates, listings, and orders. Run a dry-run first to preview.', 'lafactory-lister-for-ebay'); ?>
        </p>

        <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm" id="lflister-wplister-detect">
                <span class="dashicons dashicons-search" style="font-size:13px;width:13px;height:13px;"></span>
                <?php esc_html_e('Detect source', 'lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" class="lflister-btn lflister-btn-outline-primary lflister-btn-sm" id="lflister-wplister-dryrun">
                <span class="dashicons dashicons-visibility" style="font-size:13px;width:13px;height:13px;"></span>
                <?php esc_html_e('Dry run', 'lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" class="lflister-btn lflister-btn-primary lflister-btn-sm" id="lflister-wplister-run">
                <span class="dashicons dashicons-migrate" style="font-size:13px;width:13px;height:13px;"></span>
                <?php esc_html_e('Run migration', 'lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm" id="lflister-wplister-cleanup" style="color:#b91c1c;">
                <span class="dashicons dashicons-trash" style="font-size:13px;width:13px;height:13px;"></span>
                <?php esc_html_e('Drop source tables', 'lafactory-lister-for-ebay'); ?>
            </button>
            <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:var(--lflister-text-muted);">
                <input type="checkbox" id="lflister-wplister-overwrite">
                <?php esc_html_e('Overwrite existing entries', 'lafactory-lister-for-ebay'); ?>
            </label>
        </div>
        <p style="margin:8px 0 0;font-size:11px;color:var(--lflister-text-muted);">
            <?php esc_html_e('The migration copies data into LaFactory Lister tables. Migrated rows persist even if you uninstall WP-Lister. Use "Drop source tables" only AFTER confirming the migration - it removes wp_ebay_* tables and wplister_* options irreversibly.', 'lafactory-lister-for-ebay'); ?>
        </p>

        <pre id="lflister-wplister-result" style="margin-top:14px;max-height:320px;overflow:auto;background:var(--lflister-bg-dark,#0f172a);color:#e2e8f0;padding:12px;border-radius:8px;font-size:12px;font-family:ui-monospace,Menlo,Consolas,monospace;white-space:pre-wrap;display:none;"></pre>

        <?php lflister_view_script('tools-7', [
    'v0' => lflister_js_text(__('Run Migration', 'lafactory-lister-for-ebay')),
    'v1' => lflister_js_text(__('Run Migration', 'lafactory-lister-for-ebay')),
    'v2' => lflister_js_text(__('Drop Source Tables', 'lafactory-lister-for-ebay')),
    'v3' => lflister_js_text(__('Drop Tables', 'lafactory-lister-for-ebay')),
    // lflisterConfirm() writes the message as HTML: plain sentences, escaped.
    'runOverwrite' => lflister_js_text(__('Run the real migration now? Existing rows with matching source IDs will be OVERWRITTEN.', 'lafactory-lister-for-ebay')),
    'runSkip'      => lflister_js_text(__('Run the real migration now? Existing rows with matching source IDs will be SKIPPED.', 'lafactory-lister-for-ebay')),
    'dropAsk'      => lflister_js_text(__('Drop ALL wp_ebay_* tables and wplister_* options? This is irreversible. Run this only AFTER you verified the migration.', 'lafactory-lister-for-ebay')),
    'detecting'    => __('Detecting...', 'lafactory-lister-for-ebay'),
    'dryRunning'   => __('Dry run in progress...', 'lafactory-lister-for-ebay'),
    'migrating'    => __('Migration in progress...', 'lafactory-lister-for-ebay'),
    'dropping'     => __('Dropping the source tables...', 'lafactory-lister-for-ebay'),
    'failed'       => __('The request failed. Reload the page and try again.', 'lafactory-lister-for-ebay'),
    'notSentTitle' => __('Action not run', 'lafactory-lister-for-ebay'),
    'notSentBody'  => __('The confirmation box could not open on this page, so nothing was changed. Reload the page and try again.', 'lafactory-lister-for-ebay'),
]); ?>
    </div>

    </div><!-- /lflister-tab-panel import -->

<!-- ============================================================ -->
<!-- Confirmation modal with TWO ceremony levels                -->
<!--                                                              -->
<!-- When the ceremony is the same for a harmless gesture and for -->
<!-- a catastrophic one, it stops meaning anything. The level     -->
<!-- comes from the server (LFLISTER_Tools::danger_actions()), it is   -->
<!-- not retyped here:                                            -->
<!--   destructive -> red, irreversibility announced, real count, -->
<!--                  typing CONFIRM required.                    -->
<!--   routine     -> neutral, no typing, and NO promise of       -->
<!--                  irreversibility (it would be false).        -->
<!-- The modal sits at page level, after every tab panel: inside  -->
<!-- a hidden panel (display:none) it could not show.             -->
<!-- ============================================================ -->
<div id="lflister-danger-modal" role="dialog" aria-modal="true" aria-labelledby="lflister-danger-modal-title"
     style="display:none;position:fixed;inset:0;z-index:999999;background:rgba(0,0,0,.6);align-items:center;justify-content:center;">
    <!--
        The card background and the body text follow the tokens, so the card,
        the input field and the Cancel button share one background in the dark
        theme.
    -->
    <div style="background:var(--lflister-white,#fff);border-radius:12px;width:min(480px,92vw);box-shadow:0 24px 64px rgba(0,0,0,.4);overflow:hidden;">
        <div id="lflister-danger-modal-head" style="padding:20px 24px;border-bottom:1px solid #fecaca;display:flex;align-items:center;gap:12px;">
            <div id="lflister-danger-modal-badge" style="width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <span id="lflister-danger-modal-icon" class="dashicons dashicons-warning" style="font-size:20px;width:20px;height:20px;"></span>
            </div>
            <div>
                <div id="lflister-danger-modal-title" style="font-size:16px;font-weight:700;"></div>
                <div id="lflister-danger-modal-sub" style="font-size:12px;margin-top:2px;"></div>
            </div>
        </div>
        <div style="padding:20px 24px;">
            <p id="lflister-danger-modal-body" style="font-size:13px;color:var(--lflister-text,#374151);margin:0 0 16px;"></p>
            <div id="lflister-danger-modal-figures" style="display:none;margin:0 0 16px;background:#fff5f5;border:1px solid #fecaca;border-radius:8px;padding:12px 14px;">
                <div style="font-size:12px;font-weight:700;color:#991b1b;margin-bottom:6px;">
                    <?php esc_html_e('Will be permanently deleted', 'lafactory-lister-for-ebay'); ?>
                </div>
                <ul id="lflister-danger-modal-counts" style="margin:0 0 0 16px;font-size:12px;color:#7f1d1d;line-height:1.7;"></ul>
                <div id="lflister-danger-modal-scope" style="font-size:11px;color:#b91c1c;margin-top:8px;"></div>
            </div>
            <div id="lflister-danger-confirm-field" style="margin-bottom:16px;">
                <label for="lflister-danger-confirm-input" style="font-size:12px;font-weight:600;color:#991b1b;display:block;margin-bottom:6px;">
                    <?php /* translators: %s: the word to type, CONFIRM */ echo wp_kses(sprintf(esc_html__('Type %s to confirm', 'lafactory-lister-for-ebay'), '<strong>CONFIRM</strong>'), ['strong' => []]); ?>
                </label>
                <input type="text" id="lflister-danger-confirm-input" placeholder="CONFIRM"
                       style="width:100%;box-sizing:border-box;padding:8px 12px;border:2px solid #fca5a5;border-radius:6px;font-size:14px;font-weight:700;letter-spacing:.1em;color:#991b1b;outline:none;"
                       autocomplete="off" spellcheck="false">
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" id="lflister-danger-modal-cancel" class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                    <?php esc_html_e('Cancel', 'lafactory-lister-for-ebay'); ?>
                </button>
                <button type="button" id="lflister-danger-modal-confirm" class="lflister-btn lflister-btn-danger lflister-btn-sm">
                    <span id="lflister-danger-modal-confirm-icon" class="dashicons dashicons-trash" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <span id="lflister-danger-modal-confirm-label"><?php esc_html_e('Confirm', 'lafactory-lister-for-ebay'); ?></span>
                </button>
            </div>
        </div>
    </div>
</div>
<?php lflister_view_script('tools-8', [
    'v0' => $lflister_danger ??= LFLISTER_Tools::danger_actions(),
    'v1' => lflister_js_text(wp_create_nonce('lflister_nonce')),
    'v2' => lflister_js_text(admin_url('admin-ajax.php')),
    'v3' => lflister_js_text(__('This action cannot be undone', 'lafactory-lister-for-ebay')),
    'v4' => lflister_js_text(__('Maintenance operation, nothing is deleted', 'lafactory-lister-for-ebay')),
    'v5' => lflister_js_text(__('Working...', 'lafactory-lister-for-ebay')),
    'v6' => lflister_js_text(__('Done', 'lafactory-lister-for-ebay')),
    'v7' => lflister_js_text(__('Failed', 'lafactory-lister-for-ebay')),
    'v8' => lflister_js_text(__('Request failed', 'lafactory-lister-for-ebay')),
    'v9' => /* translators: %d: number of dropped tables */ lflister_js_text(__('%d tables dropped. The plugin rebuilds them on the next page load.', 'lafactory-lister-for-ebay')),
]); ?>

</div><!-- /wrap lflister-wrap -->
