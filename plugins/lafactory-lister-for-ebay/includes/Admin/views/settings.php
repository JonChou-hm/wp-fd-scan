<?php defined('ABSPATH') || exit;
// Classic Settings view.
/*
1. Render a fieldset.lflister-sandbox-mode with 2 radios name="listing_mode"
   value="S|P" on the API tab, plus a visual-aid toggle checkbox carrying
   aria-label="Enable sandbox mode". The real state sent to the backend is
   listing_mode=S|P through the radios.
2. Keep checkbox <-> radios in sync through a small inline script scoped to
   the API tab (no extra JS file), with no jQuery dependency, and honouring
   prefers-reduced-motion.

Accounts tab:
- Render the table data-section="accounts" class="lflister-accounts-table" visible.
- When the list is empty, display a neutral row in the tbody.
*/
// show_notice() is invoked inline below, inside the .lflister-wrap. Calling it
// here at the top of the file would print a second banner outside the
// dark-mode scope, with pale text on a white background (unreadable).

?>

<div class="wrap lflister-wrap">



    <!-- Page Header -->

    <?php

    $is_conn   = LFLISTER_OAuth::is_connected();

    $conn_mode = LFLISTER_Settings::get('listing_mode', 'S');

    ?>

    <div class="lflister-page-header">

        <div class="lflister-page-header-left">

            <div class="lflister-page-icon" style="background:linear-gradient(135deg,var(--lflister-primary),var(--lflister-accent));">

                <span class="dashicons dashicons-admin-settings"></span>

            </div>

            <div>

                <h1 class="lflister-page-title"><?php esc_html_e('Settings', 'lafactory-lister-for-ebay'); ?></h1>

                <p class="lflister-page-subtitle"><?php esc_html_e('Configure your eBay connection, pricing, sync and import preferences', 'lafactory-lister-for-ebay'); ?></p>

            </div>

        </div>

        <div class="lflister-page-header-right">

            <!-- Live connection indicator -->

            <div style="display:flex;align-items:center;gap:8px;background:var(--lflister-bg);border:1px solid var(--lflister-border);border-radius:20px;padding:6px 14px;">

                <span class="lflister-sync-dot <?php echo $is_conn ? 'lflister-sync-dot-ok' : 'lflister-sync-dot-error'; ?>"></span>

                <span style="font-size:12px;font-weight:600;color:var(--lflister-text);">

                    <?php if ($is_conn): ?>

                        <?php esc_html_e('Connected', 'lafactory-lister-for-ebay'); ?> &bull;

                        <span style="color:<?php echo $conn_mode === 'P' ? 'var(--lflister-success)' : 'var(--lflister-warning)'; ?>;">

                            <?php echo $conn_mode === 'P' ? esc_html__('Production', 'lafactory-lister-for-ebay') : esc_html__('Sandbox', 'lafactory-lister-for-ebay'); ?>

                        </span>

                    <?php else: ?>

                        <span style="color:var(--lflister-danger);"><?php esc_html_e('Not Connected', 'lafactory-lister-for-ebay'); ?></span>

                    <?php endif; ?>

                </span>

            </div>

            <?php if (!$is_conn): ?>

            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-settings&tab=accounts')); ?>"

               class="lflister-btn lflister-btn-primary lflister-btn-sm">

                <span class="dashicons dashicons-admin-network" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>

                <?php esc_html_e('Connect eBay', 'lafactory-lister-for-ebay'); ?>

            </a>

            <?php endif; ?>

        </div>

    </div>



    <?php LFLISTER_Admin::show_notice(); ?>

    <?php
    /* The accounts table is rendered on the Accounts tab, further down in
       this view. */
    ?>

    <!-- Config import/export -->

    <div class="lflister-config-io">

        <span class="dashicons dashicons-database" style="color:var(--lflister-primary);font-size:16px;width:16px;height:16px;"></span>

        <span style="font-size:12px;color:var(--lflister-text-muted);flex:1;"><?php esc_html_e('Backup or restore your plugin configuration as a JSON file.', 'lafactory-lister-for-ebay'); ?></span>

        <button type="button" id="lflister-config-export" class="lflister-btn lflister-btn-ghost lflister-btn-sm">

            <span class="dashicons dashicons-download" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>

            <?php esc_html_e('Export Config', 'lafactory-lister-for-ebay'); ?>

        </button>

        <button type="button" id="lflister-config-import" class="lflister-btn lflister-btn-ghost lflister-btn-sm">

            <span class="dashicons dashicons-upload" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>

            <?php esc_html_e('Import Config', 'lafactory-lister-for-ebay'); ?>

        </button>

        <input type="file" id="lflister-config-import-file" accept=".json" style="display:none;">

    </div>



    <!-- Auto-trigger toast on settings saved -->

    <?php if (LFLISTER_View_Args::key('lflister_notice') === 'saved'): ?>

    <?php lflister_view_script('settings-1', [
    'v0' => lflister_js_text(__('Settings saved successfully', 'lafactory-lister-for-ebay')),
]); ?>

    <?php endif; ?>



    <!-- Two-column settings layout with sidebar navigation (Stripe/Linear style) -->

    <?php

    $tab_defs = [

        'api'      => ['label' => __('API & Auth', 'lafactory-lister-for-ebay'),    'icon' => 'dashicons-admin-network',   'desc' => __('eBay credentials & OAuth', 'lafactory-lister-for-ebay')],

        'accounts' => ['label' => __('Accounts', 'lafactory-lister-for-ebay'),      'icon' => 'dashicons-admin-users',     'desc' => __('Manage connected eBay accounts', 'lafactory-lister-for-ebay')],

        'pricing'  => ['label' => __('Pricing', 'lafactory-lister-for-ebay'),       'icon' => 'dashicons-money-alt',       'desc' => __('Markup rules & rounding', 'lafactory-lister-for-ebay')],

        'sync'     => ['label' => __('Sync', 'lafactory-lister-for-ebay'),          'icon' => 'dashicons-update',          'desc' => __('Schedule & sync options', 'lafactory-lister-for-ebay')],

        'import'   => ['label' => __('Import', 'lafactory-lister-for-ebay'),        'icon' => 'dashicons-download',        'desc' => __('Order import preferences', 'lafactory-lister-for-ebay')],


    ];

    // The tab comes from the URL: only a known tab is ever rendered or
    // printed, anything else falls back to the first one.
    if (!isset($tab_defs[$tab])) {
        $tab = 'api';
    }

    ?>

    <div class="lflister-settings-shell" style="display:grid;grid-template-columns:220px 1fr;gap:20px;margin-top:16px;align-items:start;">



    <!-- Left: Settings sidebar nav -->

    <div class="lflister-card" style="padding:8px;position:sticky;top:32px;">

        <div style="padding:6px 10px 8px;font-size:10px;font-weight:700;color:var(--lflister-text-muted);text-transform:uppercase;letter-spacing:.08em;"><?php esc_html_e('Settings', 'lafactory-lister-for-ebay'); ?></div>

        <?php foreach ($tab_defs as $k => $def): ?>

        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-settings&tab=' . $k)); ?>"

           style="display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:6px;text-decoration:none;color:<?php echo $tab === $k ? 'var(--lflister-primary)' : 'var(--lflister-text)'; ?>;background:<?php echo $tab === $k ? 'var(--lflister-primary-bg)' : 'transparent'; ?>;font-size:13px;font-weight:<?php echo $tab === $k ? '600' : '500'; ?>;transition:all .15s;margin-bottom:2px;"

           <?php if ($tab !== $k): // static handlers: no value is ever printed into JavaScript ?>
           onmouseover="this.style.background='var(--lflister-bg)'"

           onmouseout="this.style.background='transparent'"
           <?php endif; ?>>

            <span class="dashicons <?php echo esc_attr($def['icon']); ?>" style="font-size:15px;width:15px;height:15px;color:<?php echo $tab === $k ? 'var(--lflister-primary)' : 'var(--lflister-text-muted)'; ?>;flex-shrink:0;"></span>

            <span><?php echo esc_html($def['label']); ?></span>

            <?php if ($tab === $k): ?>

            <span class="dashicons dashicons-arrow-right-alt2" style="font-size:13px;width:13px;height:13px;margin-left:auto;color:var(--lflister-primary);"></span>

            <?php endif; ?>

        </a>

        <?php endforeach; ?>



        <!-- Divider + Help link -->

        <div style="border-top:1px solid var(--lflister-border);margin:8px 0;"></div>


        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-sync-logs')); ?>"

           style="display:flex;align-items:center;gap:8px;padding:7px 10px;border-radius:6px;text-decoration:none;color:var(--lflister-text-muted);font-size:12px;transition:all .15s;"

           onmouseover="this.style.background='var(--lflister-bg)'" onmouseout="this.style.background='transparent'">

            <span class="dashicons dashicons-list-view" style="font-size:13px;width:13px;height:13px;flex-shrink:0;"></span>

            <?php esc_html_e('View Sync Logs', 'lafactory-lister-for-ebay'); ?>

        </a>

        <!-- System Status mini widget in sidebar -->

        <?php

        global $wpdb;

        // Read the token state from the account table (LFLISTER_OAuth), not from the
        // lflister_ebay_token* options, which are not kept up to date.
        $_sb_acc = class_exists('LFLISTER_OAuth') ? LFLISTER_OAuth::get_default_account() : null;
        $sidebar_token_ok  = $_sb_acc && !empty($_sb_acc['access_token'])
            && ((int)($_sb_acc['refresh_token_expires_at'] ?? 0) > time() || (int)($_sb_acc['token_expires_at'] ?? 0) > time());

        $sidebar_cron_ok   = (bool)wp_next_scheduled('lflister_cron_sync');

        $sidebar_last_cron = (int)get_option('lflister_last_cron_run', 0);

        $sidebar_cron_age  = $sidebar_last_cron > 0 ? round((time() - $sidebar_last_cron) / 3600) : null;

        $sidebar_db_ok     = (bool)$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->prefix . 'lflister_listings'));

        ?>

        <div style="border-top:1px solid var(--lflister-border);margin:8px 0;padding-top:8px;">

            <div style="padding:4px 10px 6px;font-size:10px;font-weight:700;color:var(--lflister-text-muted);text-transform:uppercase;letter-spacing:.08em;"><?php esc_html_e('System Status', 'lafactory-lister-for-ebay'); ?></div>

            <div style="padding:0 10px;display:flex;flex-direction:column;gap:5px;">

                <div style="display:flex;align-items:center;justify-content:space-between;font-size:11px;">

                    <span style="color:var(--lflister-text-muted);"><?php esc_html_e('eBay Token', 'lafactory-lister-for-ebay'); ?></span>

                    <span style="font-weight:600;color:<?php echo $sidebar_token_ok ? 'var(--lflister-success)' : 'var(--lflister-danger)'; ?>;">

                        <?php echo $sidebar_token_ok ? esc_html__('Valid', 'lafactory-lister-for-ebay') : esc_html__('Expired', 'lafactory-lister-for-ebay'); ?>

                    </span>

                </div>

                <div style="display:flex;align-items:center;justify-content:space-between;font-size:11px;">

                    <span style="color:var(--lflister-text-muted);"><?php esc_html_e('Auto-Sync', 'lafactory-lister-for-ebay'); ?></span>

                    <span style="font-weight:600;color:<?php echo $sidebar_cron_ok ? 'var(--lflister-success)' : 'var(--lflister-warning)'; ?>;">

                        <?php echo $sidebar_cron_ok ? esc_html__('Scheduled', 'lafactory-lister-for-ebay') : esc_html__('Off', 'lafactory-lister-for-ebay'); ?>

                    </span>

                </div>

                <?php if ($sidebar_last_cron > 0): ?>

                <div style="display:flex;align-items:center;justify-content:space-between;font-size:11px;">

                    <span style="color:var(--lflister-text-muted);"><?php esc_html_e('Last Sync', 'lafactory-lister-for-ebay'); ?></span>

                    <span style="font-weight:600;color:<?php echo $sidebar_cron_age !== null && $sidebar_cron_age > 24 ? 'var(--lflister-danger)' : 'var(--lflister-success)'; ?>;">

                        <?php /* translators: %s: time since the last sync, such as "3 hours" */ echo $sidebar_cron_age !== null ? esc_html(sprintf(__('%s ago', 'lafactory-lister-for-ebay'), human_time_diff($sidebar_last_cron))) : '-'; ?>

                    </span>

                </div>

                <?php endif; ?>

                <div style="display:flex;align-items:center;justify-content:space-between;font-size:11px;">

                    <span style="color:var(--lflister-text-muted);"><?php esc_html_e('DB Tables', 'lafactory-lister-for-ebay'); ?></span>

                    <span style="font-weight:600;color:<?php echo $sidebar_db_ok ? 'var(--lflister-success)' : 'var(--lflister-danger)'; ?>;">

                        <?php echo $sidebar_db_ok ? esc_html__('OK', 'lafactory-lister-for-ebay') : esc_html__('Missing', 'lafactory-lister-for-ebay'); ?>

                    </span>

                </div>

            </div>

        </div>

    </div>



    <!-- Right: Settings content -->

    <div>



    <div style="">



    <?php if (!$is_conn): ?>

    <!-- Setup Guide for disconnected users -->

    <div class="lflister-card" style="margin-bottom:20px;padding:20px 24px;border-left:4px solid var(--lflister-primary);">

        <h3 style="margin:0 0 14px;font-size:14px;font-weight:700;display:flex;align-items:center;gap:8px;">

            <span class="dashicons dashicons-welcome-learn-more" style="color:var(--lflister-primary);font-size:16px;width:16px;height:16px;"></span>

            <?php esc_html_e('Quick Setup Guide', 'lafactory-lister-for-ebay'); ?>

        </h3>

        <div style="display:flex;flex-direction:column;gap:10px;">

            <?php

            $setup_steps = [

                ['done' => false, 'step' => '1', 'title' => __('Get eBay API credentials',   'lafactory-lister-for-ebay'), 'desc' => __('Go to developer.ebay.com - My Account - Application Keys', 'lafactory-lister-for-ebay'), 'url' => 'https://developer.ebay.com/my/keys', 'cta' => __('eBay Developer Portal', 'lafactory-lister-for-ebay')],

                ['done' => false, 'step' => '2', 'title' => __('Enter App ID and Cert ID',   'lafactory-lister-for-ebay'), 'desc' => __('Paste your Sandbox or Production keys in the fields below', 'lafactory-lister-for-ebay'), 'url' => admin_url('admin.php?page=lflister-settings&tab=api'),  'cta' => __('Go to the API tab', 'lafactory-lister-for-ebay')],

                ['done' => false, 'step' => '3', 'title' => __('Connect OAuth account',      'lafactory-lister-for-ebay'), 'desc' => __('Go to the Accounts tab and click Connect eBay Account', 'lafactory-lister-for-ebay'), 'url' => admin_url('admin.php?page=lflister-settings&tab=accounts'), 'cta' => __('Go to Accounts', 'lafactory-lister-for-ebay')],

                ['done' => false, 'step' => '4', 'title' => __('Sync eBay categories',       'lafactory-lister-for-ebay'), 'desc' => __('Go to Tools and click Sync Categories to populate the category picker', 'lafactory-lister-for-ebay'), 'url' => admin_url('admin.php?page=lflister-tools'), 'cta' => __('Go to Tools', 'lafactory-lister-for-ebay')],

            ];
            // A site the token broker serves owns no eBay application: minting
            // happens on lafactory.com. Telling that merchant to go and create
            // keys on developer.ebay.com sends them after something they do not
            // need, on the very first screen they open (2026-09-20). Their own
            // keys stay possible: a merchant who saves a Cert ID gets the
            // credentials guide above, like anyone who holds the secret.
            if (class_exists('LFLISTER_OAuth') && method_exists('LFLISTER_OAuth', 'mints_through_broker')
                && LFLISTER_OAuth::mints_through_broker(LFLISTER_Plugin::is_sandbox())) {
                $setup_steps = [
                    ['done' => false, 'step' => '1', 'title' => __('Connect your eBay account', 'lafactory-lister-for-ebay'), 'desc' => __('Go to the Accounts tab and click Connect eBay Account. No eBay application to create, no API keys to enter.', 'lafactory-lister-for-ebay'), 'url' => admin_url('admin.php?page=lflister-settings&tab=accounts'), 'cta' => __('Go to Accounts', 'lafactory-lister-for-ebay')],
                    ['done' => false, 'step' => '2', 'title' => __('Sync eBay categories', 'lafactory-lister-for-ebay'), 'desc' => __('Go to Tools and click Sync Categories to populate the category picker', 'lafactory-lister-for-ebay'), 'url' => admin_url('admin.php?page=lflister-tools'), 'cta' => __('Go to Tools', 'lafactory-lister-for-ebay')],
                ];
            }

            foreach ($setup_steps as $s): ?>

            <div style="display:flex;align-items:flex-start;gap:12px;padding:10px 14px;background:var(--lflister-bg);border-radius:var(--lflister-radius-sm);">

                <div style="width:24px;height:24px;border-radius:50%;background:var(--lflister-primary);color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;flex-shrink:0;">

                    <?php echo esc_html($s['step']); ?>

                </div>

                <div style="flex:1;">

                    <div style="font-size:13px;font-weight:600;color:var(--lflister-text);"><?php echo esc_html($s['title']); ?></div>

                    <div style="font-size:11px;color:var(--lflister-text-muted);margin-top:2px;"><?php echo esc_html($s['desc']); ?></div>

                </div>

                <?php $lflister_external = strpos($s['url'], admin_url()) !== 0; ?>
                <a href="<?php echo esc_url($s['url']); ?>"<?php echo $lflister_external ? ' target="_blank" rel="noopener noreferrer"' : ''; ?> style="font-size:11px;color:var(--lflister-primary);text-decoration:none;white-space:nowrap;flex-shrink:0;margin-top:2px;">

                    <?php echo esc_html($s['cta']); ?> &rarr;

                </a>

            </div>

            <?php endforeach; ?>

        </div>

    </div>

    <?php endif; ?>



    <?php if ($tab === 'accounts'): ?>



        <!-- Accounts tab - outside the form -->

        <?php /* always render the accounts table, with an explicit
                 empty-state row when no account is connected. */ ?>

        <div class="lflister-card lflister-card-flush" style="margin-bottom:20px;" data-section="accounts">

            <h2 style="padding:18px 26px 14px;">

                <span class="dashicons dashicons-admin-users"></span>

                <?php esc_html_e('Connected Accounts', 'lafactory-lister-for-ebay'); ?>

            </h2>

            <div class="lflister-table-wrap" style="border:none;border-radius:0;box-shadow:none;border-top:1px solid var(--lflister-border);">

                <table class="lflister-table lflister-accounts-table" data-section="accounts">

                    <thead><tr>

                        <th><?php esc_html_e('Seller ID', 'lafactory-lister-for-ebay'); ?></th>

                        <th><?php esc_html_e('Mode', 'lafactory-lister-for-ebay'); ?></th>

                        <th><?php esc_html_e('Status', 'lafactory-lister-for-ebay'); ?></th>

                        <th><?php esc_html_e('Default', 'lafactory-lister-for-ebay'); ?></th>

                        <th><?php esc_html_e('Connected', 'lafactory-lister-for-ebay'); ?></th>

                        <th class="lflister-col-actions"><?php esc_html_e('Actions', 'lafactory-lister-for-ebay'); ?></th>

                    </tr></thead>

                    <tbody>

                    <?php if (empty($accounts)): ?>

                        <tr class="lflister-accounts-empty-row" data-empty="1">

                            <td colspan="6" style="text-align:center;color:var(--lflister-text-muted);padding:18px;">

                                <span class="dashicons dashicons-info-outline" style="vertical-align:middle;margin-right:6px;"></span>

                                <?php esc_html_e('No eBay accounts connected yet. Use Connect eBay Account below.', 'lafactory-lister-for-ebay'); ?>


                            </td>

                        </tr>

                    <?php else: foreach ($accounts as $acc): ?>

                        <tr>

                            <td>

                                <div style="display:flex;align-items:center;gap:10px;">

                                    <div style="width:34px;height:34px;background:var(--lflister-primary-bg);border-radius:8px;display:flex;align-items:center;justify-content:center;">

                                        <span class="dashicons dashicons-admin-users" style="color:var(--lflister-primary);font-size:16px;width:16px;height:16px;"></span>

                                    </div>

                                    <div>

                                        <div style="font-weight:600;"><?php echo esc_html($acc['seller_id'] ?: $acc['label'] ?: sprintf(/* translators: %d: account number */ __('Account #%d', 'lafactory-lister-for-ebay'), (int)$acc['account_id'])); ?></div>

                                    </div>

                                </div>

                            </td>

                            <td>

                                <span class="lflister-badge <?php echo $acc['listing_mode'] === 'P' ? 'lflister-badge-active' : 'lflister-badge-warning'; ?>">

                                    <?php echo $acc['listing_mode'] === 'P' ? esc_html__('Production', 'lafactory-lister-for-ebay') : esc_html__('Sandbox', 'lafactory-lister-for-ebay'); ?>

                                </span>

                            </td>

                            <td class="lflister-account-status">

                                <?php
                                /**
                                 * Connection status: the screen must
                                 * say whether the account is connected or not.
                                 * 4 states derived from the tokens:
                                 * disconnected : no access_token
                                 * hard_expired : refresh_token expired -> manual reconnect
                                 * refresh_due  : access expired but refresh still valid
                                 * connected    : access valid
                                 */
                                $now = time();
                                $rt_exp = (int)($acc['refresh_token_expires_at'] ?? 0);
                                $at_exp = (int)($acc['token_expires_at'] ?? 0);
                                if (empty($acc['access_token'])):
                                    ?>
                                    <span class="lflister-badge lflister-badge-error" title="<?php esc_attr_e('No access token. Click Connect eBay Account to authorize it.', 'lafactory-lister-for-ebay'); ?>">
                                        <?php esc_html_e('Disconnected', 'lafactory-lister-for-ebay'); ?>
                                    </span>
                                <?php elseif ($rt_exp > 0 && $rt_exp < $now): ?>
                                    <span class="lflister-badge lflister-badge-error" title="<?php esc_attr_e('Refresh token expired: click Connect eBay Account to authorize it again through eBay.', 'lafactory-lister-for-ebay'); ?>">
                                        <?php esc_html_e('Reconnect required', 'lafactory-lister-for-ebay'); ?>
                                    </span>
                                <?php elseif ($at_exp > 0 && $at_exp < $now): ?>
                                    <span class="lflister-badge lflister-badge-warning" title="<?php esc_attr_e('Access token expired but refresh token still valid; auto-renew at next call.', 'lafactory-lister-for-ebay'); ?>">
                                        <?php esc_html_e('Refresh due', 'lafactory-lister-for-ebay'); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="lflister-badge lflister-badge-active" title="<?php esc_attr_e('Token valid, ready to publish.', 'lafactory-lister-for-ebay'); ?>">
                                        &#9679; <?php esc_html_e('Connected', 'lafactory-lister-for-ebay'); ?>
                                    </span>
                                <?php endif; ?>

                                <?php
                                // Detailed breakdown of the token expiration (days remaining).
                                if (!empty($acc['access_token'])):
                                    $at_days  = $at_exp > $now ? max(0, (int)floor(($at_exp - $now) / 86400)) : -1;
                                    $at_hours = $at_exp > $now ? max(0, (int)floor(($at_exp - $now) / 3600)) : -1;
                                    $rt_days  = $rt_exp > $now ? max(0, (int)floor(($rt_exp - $now) / 86400)) : -1;
                                    ?>
                                    <div style="margin-top:6px;font-size:11px;color:var(--lflister-text-muted);line-height:1.4;">
                                        <?php if ($at_hours >= 0): ?>
                                            <?php esc_html_e('Access token', 'lafactory-lister-for-ebay'); ?>:
                                            <strong style="color:<?php echo $at_hours < 2 ? '#b86f00' : '#0a8a3a'; ?>;">
                                                <?php
                                                if ($at_hours < 1) {
                                                    $mins = max(0, (int)floor(($at_exp - $now) / 60));
                                                    /* translators: %d: number of minutes */
                                                    echo esc_html(sprintf(_n('%d min', '%d mins', $mins, 'lafactory-lister-for-ebay'), (int)$mins));
                                                } elseif ($at_hours < 24) {
                                                    /* translators: %d: number of hours */
                                                    echo esc_html(sprintf(_n('%d hour', '%d hours', $at_hours, 'lafactory-lister-for-ebay'), (int)$at_hours));
                                                } else {
                                                    /* translators: %d: number of days */
                                                    echo esc_html(sprintf(_n('%d day', '%d days', $at_days, 'lafactory-lister-for-ebay'), (int)$at_days));
                                                }
                                                ?>
                                            </strong>
                                        <?php endif; ?>
                                        <?php if ($rt_days >= 0): ?>
                                            <br/><?php esc_html_e('Refresh token', 'lafactory-lister-for-ebay'); ?>:
                                            <strong style="color:<?php echo $rt_days < 30 ? '#b86f00' : '#0a8a3a'; ?>;">
                                                <?php /* translators: %d: number of days */ echo esc_html(sprintf(_n('%d day', '%d days', $rt_days, 'lafactory-lister-for-ebay'), (int)$rt_days)); ?>
                                            </strong>
                                        <?php endif; ?>
                                        <button type="button"
                                                class="lflister-btn-link lflister-refresh-token-now"
                                                data-account-id="<?php echo (int)$acc['account_id']; ?>"
                                                style="background:none;border:none;color:var(--lflister-primary);cursor:pointer;padding:0;font-size:11px;text-decoration:underline;margin-left:6px;">
                                            <?php esc_html_e('Refresh now', 'lafactory-lister-for-ebay'); ?>
                                        </button>
                                    </div>
                                <?php endif; ?>

                            </td>

                            <td>

                                <?php if ($acc['is_default'] === 'Y'): ?>

                                    <span class="lflister-badge lflister-badge-info"><?php esc_html_e('Default', 'lafactory-lister-for-ebay'); ?></span>

                                <?php endif; ?>

                            </td>

                            <td style="color:var(--lflister-text-muted);font-size:13px;">

                                <?php echo $acc['connected_at'] ? esc_html(wp_date(get_option('date_format'), (int) $acc['connected_at'])) : '-'; ?>

                            </td>

                            <td class="lflister-col-actions">

                                <form method="post" style="display:inline;" class="lflister-disconnect-form">

                                    <?php wp_nonce_field('lflister_admin_action'); ?>

                                    <input type="hidden" name="lflister_action" value="oauth_disconnect">

                                    <input type="hidden" name="account_id" value="<?php echo (int)$acc['account_id']; ?>">

                                    <button type="button" class="lflister-btn lflister-btn-danger lflister-btn-sm lflister-disconnect-btn"

                                            data-seller="<?php echo esc_attr($acc['seller_id'] ?: sprintf(/* translators: %d: account number */ __('Account #%d', 'lafactory-lister-for-ebay'), (int)$acc['account_id'])); ?>">

                                        <span class="dashicons dashicons-no-alt" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>

                                        <?php esc_html_e('Disconnect', 'lafactory-lister-for-ebay'); ?>

                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; endif; ?>

                    </tbody>

                </table>

            </div>

        </div>




        <!-- Connect new account -->

        <div class="lflister-card">

            <h2><span class="dashicons dashicons-plus-alt"></span> <?php esc_html_e('Connect eBay Account', 'lafactory-lister-for-ebay'); ?></h2>

            <?php if (empty($accounts)): ?>

                <div class="lflister-status lflister-status-warning" style="margin-bottom:16px;">

                    <span class="dashicons dashicons-warning"></span>

                    <?php esc_html_e('No accounts connected. Connect your eBay account to start listing products.', 'lafactory-lister-for-ebay'); ?>

                </div>

            <?php endif; ?>

            <p style="margin-bottom:16px;"><?php esc_html_e('Authorize LaFactory Lister to access your eBay seller account via OAuth 2.0. You will be redirected to eBay to complete authorization.', 'lafactory-lister-for-ebay'); ?></p>
            <p class="description" style="margin:-8px 0 16px;"><?php esc_html_e('One production account and one sandbox account are kept: connecting a different seller replaces the account of the same environment.', 'lafactory-lister-for-ebay'); ?></p>

            <form method="post" id="lflister-oauth-connect-form">

                <?php wp_nonce_field('lflister_admin_action'); ?>

                <input type="hidden" name="lflister_action" value="oauth_connect">

                <button type="submit" class="lflister-btn lflister-btn-primary" id="lflister-oauth-connect-btn" style="font-size:14px;padding:10px 22px;">

                    <span class="dashicons dashicons-admin-network" style="font-size:16px;width:16px;height:16px;margin-top:1px;"></span>

                    <?php esc_html_e('Connect eBay Account', 'lafactory-lister-for-ebay'); ?>

                </button>

            </form>

            <?php
            /* GET-fallback anchor. The primary path is the POST form
               above. If something on the client side eats the form submission
               (browser extension, jQuery error in another component breaking
               the global submit handlers, sticky topbar covering the
               button, beforeunload dialog cancelled by the user, etc.) this
               nonced GET link calls LFLISTER_Admin::handle_actions() through the
               same LFLISTER_OAuth::get_auth_url() path, so the user can still
               start the OAuth round-trip in one click. */
            $lflister_oauth_get_url = wp_nonce_url(
                admin_url('admin.php?page=lflister-settings&tab=accounts&lflister_action=oauth_connect_get'),
                'lflister_oauth_connect_get'
            );
            ?>
            <p style="margin-top:10px;font-size:12px;color:var(--lflister-text-muted);">
                <?php esc_html_e('Button not responding?', 'lafactory-lister-for-ebay'); ?>
                <a href="<?php echo esc_url($lflister_oauth_get_url); ?>"
                   id="lflister-oauth-connect-fallback"
                   class="lflister-link"
                   data-saves-form>
                    <?php esc_html_e('Use direct connect link', 'lafactory-lister-for-ebay'); ?>
                </a>
            </p>

        </div>



    <?php else: ?>



        <form method="post" action="">

            <?php wp_nonce_field('lflister_admin_action'); ?>

            <input type="hidden" name="lflister_action" value="save_settings">

            <!-- Sticky top action bar - always in viewport -->
            <div id="lflister-settings-topbar" style="display:flex;align-items:center;gap:10px;background:var(--lflister-card-bg);border:1px solid var(--lflister-border);border-radius:var(--lflister-radius);padding:10px 16px;margin-bottom:16px;position:sticky;top:32px;z-index:40;box-shadow:0 2px 8px rgba(0,0,0,.08);">
                <button type="submit" class="lflister-btn lflister-btn-primary lflister-btn-sm">
                    <span class="dashicons dashicons-saved" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>
                    <?php esc_html_e('Save Settings', 'lafactory-lister-for-ebay'); ?>
                </button>
                <?php if (current_user_can('manage_options')): // lflister_clear_cache refuses anyone else ?>
                <button type="button" id="lflister-clear-cache-top" class="lflister-btn lflister-btn-ghost lflister-btn-sm"
                        title="<?php esc_attr_e('Clear eBay category and shipping cache to force a fresh fetch', 'lafactory-lister-for-ebay'); ?>">
                    <span class="dashicons dashicons-trash" style="font-size:13px;width:13px;height:13px;margin-top:1px;color:var(--lflister-warning);"></span>
                    <?php esc_html_e('Clear Cache', 'lafactory-lister-for-ebay'); ?>
                </button>
                <span style="font-size:11px;color:var(--lflister-text-muted);margin-left:2px;">
                    <?php esc_html_e('Category, shipping and aspects cache', 'lafactory-lister-for-ebay'); ?>
                </span>
                <?php endif; ?>
                <span id="lflister-cache-status" style="font-size:11px;font-weight:600;display:none;margin-left:auto;"></span>
            </div>
            <?php lflister_view_script('settings-2', [
                'clearing' => __('Clearing...', 'lafactory-lister-for-ebay'),
                'cleared'  => __('Cache cleared.', 'lafactory-lister-for-ebay'),
                'failed'   => __('The cache could not be cleared. Reload the page and try again.', 'lafactory-lister-for-ebay'),
            ]); ?>

            <div class="lflister-form-grid" style="margin-top:0;">



            <?php if ($tab === 'api'): ?>



                <!-- Visual Connection Status card -->

                <?php

                $token_val = $settings['token'] ?? '';

                $token_exp = null;

                $oauth_accounts = LFLISTER_OAuth::get_accounts() ?: [];

                $first_acc = !empty($oauth_accounts) ? $oauth_accounts[0] : null;

                // The access token lives two hours and renews itself: the expiry
                // shown is the refresh token's, the one that asks for a reconnect.
                $token_exp = $first_acc && !empty($first_acc['refresh_token_expires_at']) ? (int)$first_acc['refresh_token_expires_at'] : null;

                $seller_id = $first_acc ? ($first_acc['seller_id'] ?: sprintf(/* translators: %d: account number */ __('Account #%d', 'lafactory-lister-for-ebay'), (int)$first_acc['account_id'])) : null;

                $site_name = LFLISTER_Categories::get_site_name((int)($settings['site_id'] ?? 0)) ?: 'US';

                $env_label = ($settings['listing_mode'] ?? 'S') === 'P' ? __('Production', 'lafactory-lister-for-ebay') : __('Sandbox', 'lafactory-lister-for-ebay');

                ?>

                <div class="lflister-card" style="grid-column:1/-1;margin-bottom:4px;">

                    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;">

                        <div style="display:flex;align-items:center;gap:14px;">

                            <!-- Animated pulse indicator -->

                            <div style="position:relative;width:44px;height:44px;flex-shrink:0;">

                                <div style="position:absolute;inset:0;border-radius:50%;background:<?php echo $is_conn ? 'var(--lflister-success)' : 'var(--lflister-danger)'; ?>;opacity:.15;animation:lflister-conn-pulse 2s ease infinite;"></div>

                                <div style="position:absolute;inset:6px;border-radius:50%;background:<?php echo $is_conn ? 'var(--lflister-success)' : 'var(--lflister-danger)'; ?>;display:flex;align-items:center;justify-content:center;">

                                    <span class="dashicons <?php echo $is_conn ? 'dashicons-yes' : 'dashicons-no'; ?>" style="color:#fff;font-size:16px;width:16px;height:16px;"></span>

                                </div>

                            </div>

                            <div>

                                <div style="font-size:16px;font-weight:700;color:<?php echo $is_conn ? 'var(--lflister-success)' : 'var(--lflister-danger)'; ?>;">

                                    <?php echo $is_conn ? esc_html__('Connected to eBay', 'lafactory-lister-for-ebay') : esc_html__('Not Connected', 'lafactory-lister-for-ebay'); ?>

                                </div>

                                <div style="font-size:12px;color:var(--lflister-text-muted);margin-top:2px;">

                                    <?php if ($is_conn && $seller_id): ?>

                                        <?php echo esc_html($seller_id); ?> &bull;

                                    <?php endif; ?>

                                    <?php echo esc_html($site_name); ?> &bull;

                                    <span style="color:<?php echo ($settings['listing_mode'] ?? 'S') === 'P' ? 'var(--lflister-success)' : 'var(--lflister-warning)'; ?>;"><?php echo esc_html($env_label); ?></span>

                                </div>

                            </div>

                        </div>

                        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">

                            <?php if ($token_exp && $token_exp > time()): ?>

                            <div style="text-align:center;background:var(--lflister-bg);border:1px solid var(--lflister-border);border-radius:var(--lflister-radius-sm);padding:8px 14px;">

                                <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:var(--lflister-text-muted);margin-bottom:2px;"><?php esc_html_e('Reconnect due in', 'lafactory-lister-for-ebay'); ?></div>

                                <div style="font-size:13px;font-weight:700;color:<?php echo ($token_exp - time()) < 30 * DAY_IN_SECONDS ? 'var(--lflister-warning)' : 'var(--lflister-success)'; ?>;">

                                    <?php echo esc_html(human_time_diff(time(), $token_exp)); ?>

                                </div>

                            </div>

                            <?php endif; ?>

                            <?php if ($is_conn && $first_acc): ?>

                            <div style="text-align:center;background:var(--lflister-bg);border:1px solid var(--lflister-border);border-radius:var(--lflister-radius-sm);padding:8px 14px;">

                                <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;color:var(--lflister-text-muted);margin-bottom:2px;"><?php esc_html_e('Connected', 'lafactory-lister-for-ebay'); ?></div>

                                <div style="font-size:13px;font-weight:700;color:var(--lflister-text);">

                                    <?php echo $first_acc['connected_at'] ? esc_html(wp_date(get_option('date_format'), (int) $first_acc['connected_at'])) : esc_html__('Active', 'lafactory-lister-for-ebay'); ?>

                                </div>

                            </div>

                            <?php endif; ?>

                            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-test-connection">

                                <span class="dashicons dashicons-update" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>

                                <?php esc_html_e('Test Connection', 'lafactory-lister-for-ebay'); ?>

                            </button>

                        </div>

                    </div>

                    <div class="lflister-test-result" style="margin-top:10px;"></div>

                </div>




                <div class="lflister-card">

                    <h2><span class="dashicons dashicons-admin-network"></span> <?php esc_html_e('Environment', 'lafactory-lister-for-ebay'); ?></h2>



                    <?php
                    // Render the sandbox toggle and radios. The toggle is a
                    // visual aid with no name attribute: LFLISTER_Settings::save_from_post()
                    // reads the real value, listing_mode=S|P, from the radios.
                    $lflister_is_sandbox = (($settings['listing_mode'] ?? 'S') === 'S');
                    ?>
                    <div class="lflister-form-group">

                        <label class="lflister-form-label" for="lflister-sandbox-toggle"><?php esc_html_e('Mode', 'lafactory-lister-for-ebay'); ?></label>

                        <label class="lflister-toggle-row" style="display:inline-flex;align-items:center;gap:10px;margin-bottom:10px;cursor:pointer;font-weight:600;color:var(--lflister-text);">

                            <span class="lflister-toggle">

                                <input type="checkbox" id="lflister-sandbox-toggle" data-lflister-sandbox-toggle="1" aria-label="<?php esc_attr_e('Enable sandbox mode', 'lafactory-lister-for-ebay'); ?>" <?php checked($lflister_is_sandbox); ?>>

                                <span class="lflister-toggle-slider" aria-hidden="true"></span>

                            </span>

                            <span class="lflister-sandbox-label-text">

                                <?php esc_html_e('Enable sandbox mode', 'lafactory-lister-for-ebay'); ?>

                            </span>

                        </label>

                        <fieldset class="lflister-sandbox-mode" style="border:1px solid var(--lflister-border);border-radius:var(--lflister-radius-sm);padding:10px 14px;display:flex;gap:18px;flex-wrap:wrap;">

                            <legend class="screen-reader-text"><?php esc_html_e('eBay environment', 'lafactory-lister-for-ebay'); ?></legend>

                            <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:13px;color:var(--lflister-text);">

                                <input type="radio" name="listing_mode" value="S" data-lflister-sandbox-radio="S" aria-label="<?php esc_attr_e('Use Sandbox (testing) eBay environment', 'lafactory-lister-for-ebay'); ?>" <?php checked($settings['listing_mode'], 'S'); ?>>

                                <?php esc_html_e('Sandbox (testing)', 'lafactory-lister-for-ebay'); ?>

                            </label>

                            <label style="display:flex;align-items:center;gap:6px;cursor:pointer;font-size:13px;color:var(--lflister-text);">

                                <input type="radio" name="listing_mode" value="P" data-lflister-sandbox-radio="P" aria-label="<?php esc_attr_e('Use Production (live) eBay environment', 'lafactory-lister-for-ebay'); ?>" <?php checked($settings['listing_mode'], 'P'); ?>>

                                <?php esc_html_e('Production (live)', 'lafactory-lister-for-ebay'); ?>

                            </label>

                        </fieldset>

                        <p class="lflister-form-hint"><?php esc_html_e('Use Sandbox for testing before going live.', 'lafactory-lister-for-ebay'); ?></p>

                    </div>

                    <?php
                    // Sync checkbox <-> radios on the DOM side. No jQuery, strict
                    // scope through data-* selectors, no extra animation
                    // (prefers-reduced-motion safe).
                    ?>
                    <?php lflister_view_script('settings-3'); ?>



                    <div class="lflister-form-group">

                        <label class="lflister-form-label" for="lflister-site-id"><?php esc_html_e('eBay Marketplace', 'lafactory-lister-for-ebay'); ?></label>

                        <select name="site_id" id="lflister-site-id" style="min-width:200px;">

                            <?php foreach ($sites as $site): ?>

                                <option value="<?php echo (int)$site['site_id']; ?>" <?php selected($settings['site_id'], $site['site_id']); ?>>

                                    <?php echo esc_html($site['site'] . ' (' . $site['site_id'] . ')'); ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </div>



                <!-- Enhanced credential card -->

                <div class="lflister-card">

                    <h2 style="display:flex;align-items:center;justify-content:space-between;">
                        <span><span class="dashicons dashicons-lock"></span> <?php esc_html_e('OAuth Credentials', 'lafactory-lister-for-ebay'); ?></span>
                        <?php
                        $settings_saved_ts = get_option('lflister_settings_api_saved_ts', 0);
                        if ($settings_saved_ts): ?>
                        <span style="font-size:11px;font-weight:400;color:var(--lflister-text-muted);display:flex;align-items:center;gap:4px;">
                            <span class="dashicons dashicons-yes-alt" style="font-size:12px;width:12px;height:12px;color:var(--lflister-success);"></span>
                            <?php /* translators: %s: time since the save, such as "3 hours" */ printf(esc_html__('Saved %s ago', 'lafactory-lister-for-ebay'), esc_html(human_time_diff($settings_saved_ts, time()))); ?>
                        </span>
                        <?php endif; ?>
                    </h2>

                    <?php
                    $lflister_credential_groups = [
                        [
                            'legend' => __('Production application', 'lafactory-lister-for-ebay'),
                            'values' => LFLISTER_Plugin::get_credentials(false),
                            'fields' => [
                                'dev_id'  => __('Dev ID', 'lafactory-lister-for-ebay'),
                                'app_id'  => __('App ID', 'lafactory-lister-for-ebay'),
                                'cert_id' => __('Cert ID', 'lafactory-lister-for-ebay'),
                            ],
                        ],
                        [
                            'legend' => __('Sandbox application', 'lafactory-lister-for-ebay'),
                            'values' => LFLISTER_Plugin::get_credentials(true),
                            'fields' => [
                                'sandbox_dev_id'  => __('Dev ID', 'lafactory-lister-for-ebay'),
                                'sandbox_app_id'  => __('App ID', 'lafactory-lister-for-ebay'),
                                'sandbox_cert_id' => __('Cert ID', 'lafactory-lister-for-ebay'),
                            ],
                        ],
                    ];
                    foreach ($lflister_credential_groups as $lflister_group) : ?>
                        <fieldset class="lflister-form-group" style="border:1px solid var(--lflister-border-light);border-radius:8px;padding:12px 14px;">
                            <legend class="lflister-form-label" style="padding:0 5px;"><?php echo esc_html($lflister_group['legend']); ?></legend>
                            <?php foreach ($lflister_group['fields'] as $lflister_key => $lflister_label) :
                                $lflister_lookup = str_replace('sandbox_', '', $lflister_key);
                                $lflister_is_set = trim((string)($lflister_group['values'][$lflister_lookup] ?? '')) !== '';
                                $lflister_saved = trim((string)get_option('lflister_' . $lflister_key, '')) !== '';
                                $lflister_input_id = 'lflister-' . str_replace('_', '-', $lflister_key);
                            ?>
                                <div class="lflister-form-group" style="margin-bottom:10px;">
                                    <label class="lflister-form-label" for="<?php echo esc_attr($lflister_input_id); ?>" style="display:flex;align-items:center;gap:6px;">
                                        <?php echo esc_html($lflister_label); ?>
                                        <span style="color:<?php echo $lflister_is_set ? 'var(--lflister-success)' : 'var(--lflister-danger)'; ?>;font-size:11px;font-weight:400;">
                                            <?php echo esc_html($lflister_is_set ? __('Configured', 'lafactory-lister-for-ebay') : __('Missing', 'lafactory-lister-for-ebay')); ?>
                                        </span>
                                    </label>
                                    <div style="display:flex;gap:8px;align-items:center;">
                                        <input type="password" name="<?php echo esc_attr($lflister_key); ?>" id="<?php echo esc_attr($lflister_input_id); ?>" value=""
                                               class="lflister-cred-field" style="flex:1;" autocomplete="new-password" autocapitalize="off" autocorrect="off" spellcheck="false"
                                               placeholder="<?php echo esc_attr($lflister_is_set
                                                   ? __('Saved - leave blank to keep it', 'lafactory-lister-for-ebay')
                                                   : __('Enter this application credential', 'lafactory-lister-for-ebay')); ?>">
                                        <?php if ($lflister_saved) : ?>
                                            <button type="submit" name="lflister_remove_secret" value="<?php echo esc_attr($lflister_key); ?>"
                                                    class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-remove-secret"
                                                    data-confirm-clear="<?php esc_attr_e('Delete this saved application credential?', 'lafactory-lister-for-ebay'); ?>">
                                                <?php esc_html_e('Remove', 'lafactory-lister-for-ebay'); ?>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endforeach; ?>


                    <div class="lflister-form-group">

                        <label class="lflister-form-label" for="lflister-ru-name-prod" style="display:flex;align-items:center;gap:6px;">

                            <?php esc_html_e('RuName (Production)', 'lafactory-lister-for-ebay'); ?>

                            <?php if (!empty($settings['ru_name'])): ?>

                            <span style="color:var(--lflister-success);display:flex;align-items:center;gap:2px;font-size:11px;font-weight:400;">

                                <span class="dashicons dashicons-yes-alt" style="font-size:11px;width:11px;height:11px;"></span>

                                <?php esc_html_e('Set', 'lafactory-lister-for-ebay'); ?>

                            </span>

                            <?php endif; ?>

                        </label>

                        <div style="display:flex;gap:8px;align-items:center;">

                            <input type="text" name="ru_name" id="lflister-ru-name-prod" value="<?php echo esc_attr($settings['ru_name']); ?>" style="flex:1;" class="lflister-cred-field">

                            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-copy-field" data-target="lflister-ru-name-prod" title="<?php esc_attr_e('Copy to clipboard', 'lafactory-lister-for-ebay'); ?>">

                                <span class="dashicons dashicons-clipboard" style="font-size:13px;width:13px;height:13px;"></span>

                            </button>

                        </div>

                    </div>



                    <div class="lflister-form-group">

                        <label class="lflister-form-label" for="lflister-ru-name-sandbox" style="display:flex;align-items:center;gap:6px;">

                            <?php esc_html_e('RuName (Sandbox)', 'lafactory-lister-for-ebay'); ?>

                            <?php if (!empty($settings['sandbox_ru_name'])): ?>

                            <span style="color:var(--lflister-success);display:flex;align-items:center;gap:2px;font-size:11px;font-weight:400;">

                                <span class="dashicons dashicons-yes-alt" style="font-size:11px;width:11px;height:11px;"></span>

                                <?php esc_html_e('Set', 'lafactory-lister-for-ebay'); ?>

                            </span>

                            <?php endif; ?>

                        </label>

                        <div style="display:flex;gap:8px;align-items:center;">

                            <input type="text" name="sandbox_ru_name" id="lflister-ru-name-sandbox" value="<?php echo esc_attr($settings['sandbox_ru_name']); ?>" style="flex:1;" class="lflister-cred-field">

                            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-copy-field" data-target="lflister-ru-name-sandbox" title="<?php esc_attr_e('Copy to clipboard', 'lafactory-lister-for-ebay'); ?>">

                                <span class="dashicons dashicons-clipboard" style="font-size:13px;width:13px;height:13px;"></span>

                            </button>

                        </div>

                    </div>
                    <p class="description" style="margin:-4px 0 14px;font-size:12px;color:var(--lflister-text-muted);">
                        <?php esc_html_e('In your eBay developer account, set the "Your auth accepted URL" of each RuName to:', 'lafactory-lister-for-ebay'); ?>
                        <code style="user-select:all;"><?php echo esc_html(admin_url('admin.php?page=lflister-settings&lflister_action=oauth_callback')); ?></code>
                    </p>



                    <div class="lflister-form-group" style="margin-bottom:0;">

                        <label class="lflister-form-label" for="lflister-legacy-token" style="display:flex;align-items:center;gap:6px;">

                            <?php esc_html_e('Legacy Token (optional)', 'lafactory-lister-for-ebay'); ?>

                            <?php if (!empty($settings['token'])): ?>

                            <span style="color:var(--lflister-success);display:flex;align-items:center;gap:2px;font-size:11px;font-weight:400;">

                                <span class="dashicons dashicons-yes-alt" style="font-size:11px;width:11px;height:11px;"></span>

                                <?php esc_html_e('Set', 'lafactory-lister-for-ebay'); ?>

                            </span>

                            <?php endif; ?>

                        </label>

                        <div style="display:flex;gap:8px;align-items:flex-start;">

                            <div style="flex:1;position:relative;">

                                <?php
                                /* Write-only field, like the AI API keys: this token
                                   acts on the merchant's eBay shop, so it is never
                                   printed into the <textarea>, where it would sit
                                   in the page source despite the visual masking.
                                   LFLISTER_Settings::save_from_post ignores an empty
                                   value on `token`, and deletion goes through
                                   "Remove token". */
                                ?>
                                <textarea name="token" id="lflister-legacy-token" rows="3" style="width:100%;font-family:monospace;font-size:11px;" class="lflister-cred-field"
                                          autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false"
                                          placeholder="<?php echo esc_attr(!empty($settings['token'])
                                              ? __('Saved - leave blank to keep it, or paste a new token to replace it', 'lafactory-lister-for-ebay')
                                              : __('Paste a legacy Auth\'n\'Auth token', 'lafactory-lister-for-ebay')); ?>"></textarea>

                                <button type="button" class="lflister-token-toggle lflister-btn lflister-btn-ghost lflister-btn-sm" id="lflister-token-toggle-btn"

                                        style="position:absolute;top:6px;right:6px;padding:2px 6px;font-size:11px;"

                                        title="<?php esc_attr_e('Show/Hide token', 'lafactory-lister-for-ebay'); ?>">

                                    <span class="dashicons dashicons-visibility" style="font-size:12px;width:12px;height:12px;"></span>

                                </button>

                            </div>

                        </div>

                        <?php if (!empty($settings['token'])): ?>

                        <div style="margin-top:6px;font-size:11px;">

                            <button type="submit" name="lflister_remove_secret" value="token"
                                    class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-remove-secret"
                                    style="font-size:11px;padding:1px 8px;line-height:1.7;"
                                    data-confirm-clear="<?php esc_attr_e('Delete the saved legacy token? Any sync still relying on it will fail until an OAuth account is connected.', 'lafactory-lister-for-ebay'); ?>">

                                <span class="dashicons dashicons-trash" style="font-size:12px;width:12px;height:12px;vertical-align:text-bottom;"></span>

                                <?php esc_html_e('Remove token', 'lafactory-lister-for-ebay'); ?>

                            </button>

                        </div>

                        <?php endif; ?>

                        <p class="lflister-form-hint"><?php esc_html_e('Legacy tokens are deprecated. Use OAuth accounts instead.', 'lafactory-lister-for-ebay'); ?></p>

                    </div>



                    <!-- Real-time validation indicator row -->

                    <div id="lflister-cred-validation-row" style="margin-top:14px;padding-top:12px;border-top:1px solid var(--lflister-border-light);display:flex;gap:12px;flex-wrap:wrap;">

                        <div style="display:flex;align-items:center;gap:5px;font-size:12px;" id="lflister-val-prod">

                            <span class="dashicons <?php echo !empty($settings['ru_name']) ? 'dashicons-yes-alt' : 'dashicons-minus'; ?>"

                                  style="font-size:13px;width:13px;height:13px;color:<?php echo !empty($settings['ru_name']) ? 'var(--lflister-success)' : 'var(--lflister-text-muted)'; ?>;"></span>

                            <span style="color:var(--lflister-text-muted);"><?php esc_html_e('RuName (Prod)', 'lafactory-lister-for-ebay'); ?></span>

                        </div>

                        <div style="display:flex;align-items:center;gap:5px;font-size:12px;" id="lflister-val-sandbox">

                            <span class="dashicons <?php echo !empty($settings['sandbox_ru_name']) ? 'dashicons-yes-alt' : 'dashicons-minus'; ?>"

                                  style="font-size:13px;width:13px;height:13px;color:<?php echo !empty($settings['sandbox_ru_name']) ? 'var(--lflister-success)' : 'var(--lflister-text-muted)'; ?>;"></span>

                            <span style="color:var(--lflister-text-muted);"><?php esc_html_e('RuName (Sandbox)', 'lafactory-lister-for-ebay'); ?></span>

                        </div>

                        <div style="display:flex;align-items:center;gap:5px;font-size:12px;" id="lflister-val-token">

                            <span class="dashicons <?php echo !empty($settings['token']) ? 'dashicons-yes-alt' : 'dashicons-minus'; ?>"

                                  style="font-size:13px;width:13px;height:13px;color:<?php echo !empty($settings['token']) ? 'var(--lflister-success)' : 'var(--lflister-text-muted)'; ?>;"></span>

                            <span style="color:var(--lflister-text-muted);"><?php esc_html_e('Legacy Token', 'lafactory-lister-for-ebay'); ?></span>

                        </div>

                    </div>

                </div>

                <?php lflister_view_script('settings-4'); ?>



                <!-- Connection test -->

                <div class="lflister-card lflister-card-collapsible" style="grid-column:1/-1;" data-collapsible-id="set-connection-test" data-collapsible-default="closed">

                    <h2><span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e('Connection Test', 'lafactory-lister-for-ebay'); ?></h2>

                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px;margin-bottom:16px;">

                        <?php

                        $mode = $settings['listing_mode'] ?? 'S';

                        $has_token = !empty($settings['token']);

                        $has_oauth = !empty(LFLISTER_OAuth::get_accounts());

                        $health_items = [

                            ['label' => __('Mode', 'lafactory-lister-for-ebay'), 'value' => $mode === 'P' ? __('Production', 'lafactory-lister-for-ebay') : __('Sandbox', 'lafactory-lister-for-ebay'), 'ok' => true, 'badge' => $mode === 'P' ? 'active' : 'info'],

                            ['label' => __('OAuth Accounts', 'lafactory-lister-for-ebay'), 'value' => $has_oauth
                                /* translators: %d: number of connected eBay accounts */
                                ? sprintf(_n('%d connected', '%d connected', count(LFLISTER_OAuth::get_accounts() ?: []), 'lafactory-lister-for-ebay'), count(LFLISTER_OAuth::get_accounts() ?: []))
                                : __('None', 'lafactory-lister-for-ebay'), 'ok' => $has_oauth, 'badge' => $has_oauth ? 'active' : 'error'],

                            ['label' => __('Legacy Token', 'lafactory-lister-for-ebay'), 'value' => $has_token ? __('Present', 'lafactory-lister-for-ebay') : __('Not set', 'lafactory-lister-for-ebay'), 'ok' => $has_token, 'badge' => $has_token ? 'active' : 'neutral'],

                            ['label' => __('eBay Marketplace', 'lafactory-lister-for-ebay'), 'value' => LFLISTER_Categories::get_site_name((int)($settings['site_id'] ?? 0)) ?: 'US', 'ok' => true, 'badge' => 'info'],

                        ];

                        foreach ($health_items as $item):

                        ?>

                        <div style="background:var(--lflister-bg);border-radius:var(--lflister-radius-sm);padding:10px 14px;border:1px solid var(--lflister-border);">

                            <div style="font-size:11px;font-weight:600;color:var(--lflister-text-muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:5px;">

                                <?php echo esc_html($item['label']); ?>

                            </div>

                            <span class="lflister-badge lflister-badge-<?php echo esc_attr($item['badge']); ?>" style="font-size:12px;">

                                <?php echo esc_html($item['value']); ?>

                            </span>

                        </div>

                        <?php endforeach; ?>

                    </div>

                    <div style="display:flex;gap:10px;align-items:center;">

                        <button type="button" class="lflister-btn lflister-btn-ghost lflister-test-connection">

                            <span class="dashicons dashicons-admin-network" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>

                            <?php esc_html_e('Test Connection', 'lafactory-lister-for-ebay'); ?>

                        </button>

                    </div>

                    <div class="lflister-test-result" style="margin-top:10px;"></div>



                    <!-- Connection Test History -->

                    <?php

                    // LFLISTER_Tools::connection_history() is the ONLY source, the same as
                    // the System Status strip of the Diagnostics tab and the dashboard
                    // chip, so the three always agree.

                    $conn_history = LFLISTER_Tools::connection_history(8);

                    ?>

                    <div style="margin-top:20px;border-top:1px solid var(--lflister-border);padding-top:16px;">

                        <div style="font-size:12px;font-weight:700;color:var(--lflister-text);margin-bottom:10px;display:flex;align-items:center;gap:8px;">

                            <span class="dashicons dashicons-clock" style="font-size:14px;width:14px;height:14px;color:var(--lflister-text-muted);"></span>

                            <?php esc_html_e('Recent Connection Tests', 'lafactory-lister-for-ebay'); ?>

                        </div>

                        <ul class="lflister-conn-history">

                            <?php if (empty($conn_history)): ?>

                            <li class="lflister-conn-history-item">

                                <span class="lflister-conn-history-dot" style="background:var(--lflister-text-light);"></span>

                                <span style="flex:1;color:var(--lflister-text-muted);">

                                    <?php esc_html_e('No connection test run yet. Use the button above.', 'lafactory-lister-for-ebay'); ?>

                                </span>

                            </li>

                            <?php endif; ?>

                            <?php foreach ($conn_history as $test): $t_ok = !empty($test['ok']); ?>

                            <li class="lflister-conn-history-item">

                                <span class="lflister-conn-history-dot <?php echo $t_ok ? 'ok' : 'fail'; ?>"></span>

                                <span style="font-weight:600;color:<?php echo $t_ok ? 'var(--lflister-success)' : 'var(--lflister-danger)'; ?>;">

                                    <?php echo $t_ok ? esc_html__('OK', 'lafactory-lister-for-ebay') : esc_html__('Failed', 'lafactory-lister-for-ebay'); ?>

                                </span>

                                <span style="flex:1;color:<?php echo $t_ok ? 'var(--lflister-text-muted)' : 'var(--lflister-danger)'; ?>;">

                                    <?php echo esc_html($test['message'] ?? ''); ?>

                                    <?php if (!$t_ok && !empty($test['http_code'])): ?>

                                        <?php echo esc_html(sprintf(' (HTTP %d)', (int)$test['http_code'])); ?>

                                    <?php endif; ?>

                                </span>

                                <span class="lflister-conn-history-time">

                                    <?php

                                    echo !empty($test['ts'])

                                        /* translators: %s: human readable duration, such as "2 hours" */
                                        ? esc_html(sprintf(__('%s ago', 'lafactory-lister-for-ebay'), human_time_diff((int)$test['ts'], time())))

                                        : '-';

                                    ?>

                                </span>

                            </li>

                            <?php endforeach; ?>

                        </ul>

                    </div>

                </div>



                    
            <?php elseif ($tab === 'pricing'): ?>



                <div class="lflister-card lflister-card-collapsible" data-collapsible-id="set-pricing" data-collapsible-default="open">

                    <h2><span class="dashicons dashicons-money-alt"></span> <?php esc_html_e('Currency & Markup', 'lafactory-lister-for-ebay'); ?></h2>



                    <div class="lflister-form-group">

                        <label class="lflister-form-label"><?php esc_html_e('Default Currency', 'lafactory-lister-for-ebay'); ?></label>

                        <select name="default_currency">

                            <?php foreach (LFLISTER_Settings::currencies() as $c): ?>

                                <option value="<?php echo esc_attr($c); ?>" <?php selected($settings['default_currency'], $c); ?>><?php echo esc_html($c); ?></option>

                            <?php endforeach; ?>

                        </select>

                    </div>



                    <div class="lflister-form-group">

                        <label class="lflister-form-label"><?php esc_html_e('Price Markup Type', 'lafactory-lister-for-ebay'); ?></label>

                        <select name="price_markup_type">

                            <option value="none"    <?php selected($settings['price_markup_type'], 'none'); ?>><?php esc_html_e('None', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="percent" <?php selected($settings['price_markup_type'], 'percent'); ?>><?php esc_html_e('Percentage (%)', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="fixed"   <?php selected($settings['price_markup_type'], 'fixed'); ?>><?php esc_html_e('Fixed Amount', 'lafactory-lister-for-ebay'); ?></option>

                        </select>

                    </div>



                    <div class="lflister-form-group">

                        <label class="lflister-form-label"><?php esc_html_e('Markup Value', 'lafactory-lister-for-ebay'); ?></label>

                        <div class="lflister-input-group" style="max-width:160px;">

                            <input type="number" name="price_markup_value" value="<?php echo esc_attr($settings['price_markup_value']); ?>" step="0.01" min="0">

                            <span class="lflister-input-addon">%/$</span>

                        </div>

                        <p class="lflister-form-hint"><?php esc_html_e('Applied on top of WooCommerce price when exporting to eBay.', 'lafactory-lister-for-ebay'); ?></p>

                    </div>

                </div>



                <div class="lflister-card lflister-card-collapsible" data-collapsible-id="set-price-rounding" data-collapsible-default="closed">

                    <h2><span class="dashicons dashicons-calculator"></span> <?php esc_html_e('Price Rounding', 'lafactory-lister-for-ebay'); ?></h2>



                    <div class="lflister-form-group" style="margin-bottom:0;">

                        <label class="lflister-form-label"><?php esc_html_e('Rounding Mode', 'lafactory-lister-for-ebay'); ?></label>

                        <select name="price_rounding" style="min-width:200px;">

                            <option value="none"    <?php selected($settings['price_rounding'], 'none'); ?>><?php esc_html_e('None', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="up_cent" <?php selected($settings['price_rounding'], 'up_cent'); ?>><?php esc_html_e('Round up to cent', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="up_99"   <?php selected($settings['price_rounding'], 'up_99'); ?>><?php esc_html_e('X.99 (e.g. $9.99)', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="floor"   <?php selected($settings['price_rounding'], 'floor'); ?>><?php esc_html_e('Floor', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="ceil"    <?php selected($settings['price_rounding'], 'ceil'); ?>><?php esc_html_e('Ceiling', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="nearest" <?php selected($settings['price_rounding'], 'nearest'); ?>><?php esc_html_e('Nearest whole amount', 'lafactory-lister-for-ebay'); ?></option>

                        </select>

                        <p class="lflister-form-hint"><?php esc_html_e('Applied after markup to produce cleaner prices on eBay.', 'lafactory-lister-for-ebay'); ?></p>

                    </div>

                </div>



            <?php elseif ($tab === 'sync'): ?>



                <div class="lflister-card lflister-card-collapsible" data-collapsible-id="set-sync" data-collapsible-default="open">

                    <h2><span class="dashicons dashicons-update"></span> <?php esc_html_e('Auto-Sync Schedule', 'lafactory-lister-for-ebay'); ?></h2>



                    <div class="lflister-form-group">

                        <label class="lflister-form-label"><?php esc_html_e('Sync Frequency', 'lafactory-lister-for-ebay'); ?></label>

                        <?php
                        // Normalise the stored interval: '15m' (V2 page, REST) and
                        // 'twicedaily' (wizard) match no option below, so the select would
                        // fall on "Disabled" and the next save would turn the sync off.
                        $settings['sync_interval'] = LFLISTER_Settings::canonical_sync_interval($settings['sync_interval']);
                        ?>
                        <select name="sync_interval" style="min-width:200px;">

                            <option value="disabled" <?php selected($settings['sync_interval'], 'disabled'); ?>><?php esc_html_e('Disabled', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="30min"    <?php selected($settings['sync_interval'], '30min'); ?>><?php esc_html_e('Every 30 minutes', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="1h"       <?php selected($settings['sync_interval'], '1h'); ?>><?php esc_html_e('Every hour', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="2h"       <?php selected($settings['sync_interval'], '2h'); ?>><?php esc_html_e('Every 2 hours', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="4h"       <?php selected($settings['sync_interval'], '4h'); ?>><?php esc_html_e('Every 4 hours', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="6h"       <?php selected($settings['sync_interval'], '6h'); ?>><?php esc_html_e('Every 6 hours', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="12h"      <?php selected($settings['sync_interval'], '12h'); ?>><?php esc_html_e('Every 12 hours', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="daily"    <?php selected($settings['sync_interval'], 'daily'); ?>><?php esc_html_e('Daily', 'lafactory-lister-for-ebay'); ?></option>

                        </select>

                        <p class="lflister-form-hint"><?php esc_html_e('How often to push price/stock updates to eBay automatically.', 'lafactory-lister-for-ebay'); ?></p>

                    </div>



                    <!-- Next sync countdown -->

                    <?php

                    $next_sync_scheduled = wp_next_scheduled('lflister_cron_sync');

                    $last_sync_ts_setting = (int)get_option('lflister_last_cron_run', 0);

                    ?>

                    <div class="lflister-form-group" style="background:var(--lflister-bg);border-radius:var(--lflister-radius-sm);padding:14px 16px;margin-top:4px;">

                        <div style="display:flex;align-items:center;gap:20px;flex-wrap:wrap;">

                            <div style="text-align:center;">

                                <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--lflister-text-muted);margin-bottom:4px;"><?php esc_html_e('Last Sync', 'lafactory-lister-for-ebay'); ?></div>

                                <div style="font-size:14px;font-weight:700;color:var(--lflister-text);">

                                    <?php if ($last_sync_ts_setting): ?>

                                        <?php /* translators: %s: time since the last sync, such as "3 hours" */ printf(esc_html__('%s ago', 'lafactory-lister-for-ebay'), esc_html(human_time_diff($last_sync_ts_setting, time()))); ?>

                                    <?php else: ?>

                                        <span style="color:var(--lflister-text-muted);"><?php esc_html_e('Never', 'lafactory-lister-for-ebay'); ?></span>

                                    <?php endif; ?>

                                </div>

                            </div>

                            <div style="width:1px;height:36px;background:var(--lflister-border);flex-shrink:0;"></div>

                            <div style="text-align:center;">

                                <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--lflister-text-muted);margin-bottom:4px;"><?php esc_html_e('Next Sync', 'lafactory-lister-for-ebay'); ?></div>

                                <?php if ($next_sync_scheduled && $next_sync_scheduled > time()): ?>

                                <div id="lflister-next-sync-countdown" style="font-size:14px;font-weight:700;color:var(--lflister-primary);"

                                     data-ts="<?php echo (int)$next_sync_scheduled; ?>">

                                    <?php echo esc_html(human_time_diff(time(), $next_sync_scheduled)); ?>

                                </div>

                                <div style="font-size:10px;color:var(--lflister-text-muted);margin-top:1px;">

                                    <?php /* translators: %s: time of the next sync */ printf(esc_html__('at %s', 'lafactory-lister-for-ebay'), esc_html(wp_date(get_option('time_format'), $next_sync_scheduled))); ?>

                                </div>

                                <?php lflister_view_script('settings-5', [
                                    'running' => __('Running...', 'lafactory-lister-for-ebay'),
                                    /* translators: 1: minutes, 2: seconds */
                                    'minSec'  => __('%1$d min %2$d s', 'lafactory-lister-for-ebay'),
                                    /* translators: %d: seconds */
                                    'sec'     => __('%d s', 'lafactory-lister-for-ebay'),
                                ]); ?>

                                <?php else: ?>

                                <div style="font-size:13px;font-weight:600;color:var(--lflister-text-muted);">

                                    <?php echo $settings['sync_interval'] === 'disabled' ? esc_html__('Disabled', 'lafactory-lister-for-ebay') : esc_html__('Not scheduled', 'lafactory-lister-for-ebay'); ?>

                                </div>

                                <?php endif; ?>

                            </div>

                            <div style="width:1px;height:36px;background:var(--lflister-border);flex-shrink:0;"></div>

                            <div style="text-align:center;">

                                <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:var(--lflister-text-muted);margin-bottom:4px;"><?php esc_html_e('Schedule', 'lafactory-lister-for-ebay'); ?></div>

                                <div style="font-size:13px;font-weight:700;color:var(--lflister-text);">

                                    <?php

                                    echo esc_html(LFLISTER_Settings::sync_interval_label($settings['sync_interval']));

                                    ?>

                                </div>

                            </div>

                            <div style="margin-left:auto;">

                                <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-run-sync">

                                    <span class="dashicons dashicons-update" style="font-size:13px;width:13px;height:13px;margin-top:1px;"></span>

                                    <?php esc_html_e('Sync Now', 'lafactory-lister-for-ebay'); ?>

                                </button>

                            </div>

                        </div>

                    </div>



                    <div class="lflister-form-group">

                        <label class="lflister-form-label" style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="hidden" name="sync_inventory" value="N">
                            <input type="checkbox" name="sync_inventory" value="Y" <?php checked($settings['sync_inventory'], 'Y'); ?>>

                            <?php esc_html_e('Sync inventory to eBay', 'lafactory-lister-for-ebay'); ?>

                        </label>

                        <p class="lflister-form-hint"><?php esc_html_e('When WooCommerce stock changes, push the update to eBay.', 'lafactory-lister-for-ebay'); ?></p>

                    </div>

                    <?php
                    // The detail written into the debug log is decided by this field,
                    // not by WP_DEBUG: a development flag does not answer "may I copy a
                    // buyer's name and address into a file?".
                    //
                    // It lives on this screen and not only in the V2 view, which sits
                    // behind a feature flag: a setting no screen displays is not a switch.
                    $lflister_log_level = isset($settings['debug_log_level'])
                        && in_array($settings['debug_log_level'], ['off', 'events', 'full'], true)
                        ? $settings['debug_log_level'] : 'events';
                    ?>
                    <div class="lflister-form-group" style="margin-bottom:0;">

                        <label class="lflister-form-label"><?php esc_html_e('eBay debug log detail', 'lafactory-lister-for-ebay'); ?></label>

                        <select name="debug_log_level" style="min-width:200px;">

                            <option value="off"    <?php selected($lflister_log_level, 'off'); ?>><?php esc_html_e('Off', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="events" <?php selected($lflister_log_level, 'events'); ?>><?php esc_html_e('Events only (no XML)', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="full"   <?php selected($lflister_log_level, 'full'); ?>><?php esc_html_e('Full (buyer data)', 'lafactory-lister-for-ebay'); ?></option>

                        </select>

                        <p class="lflister-form-hint"><?php esc_html_e('Full request and response bodies contain buyer names and addresses. Turn it on for a diagnosis, not for everyday use.', 'lafactory-lister-for-ebay'); ?></p>

                    </div>

                </div>



                <div class="lflister-card lflister-card-collapsible" data-collapsible-id="set-order-sync" data-collapsible-default="closed">

                    <h2><span class="dashicons dashicons-cart"></span> <?php esc_html_e('Order Sync', 'lafactory-lister-for-ebay'); ?></h2>



                    <div class="lflister-form-group">

                        <label class="lflister-form-label" style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="hidden" name="sync_orders_cron" value="N">
                            <input type="checkbox" name="sync_orders_cron" value="Y" <?php checked($settings['sync_orders_cron'], 'Y'); ?>>

                            <?php esc_html_e('Auto-import eBay orders', 'lafactory-lister-for-ebay'); ?>

                        </label>

                        <p class="lflister-form-hint"><?php esc_html_e('Automatically pull new eBay orders into WooCommerce.', 'lafactory-lister-for-ebay'); ?></p>

                    </div>



                    <div class="lflister-form-group">

                        <label class="lflister-form-label"><?php esc_html_e('Order Import Period (days)', 'lafactory-lister-for-ebay'); ?></label>

                        <input type="number" name="orders_import_days" value="<?php echo esc_attr($settings['orders_import_days']); ?>" min="1" max="90" style="width:100px;">

                    </div>



                    <div class="lflister-form-group" style="margin-bottom:0;">

                        <label class="lflister-form-label"><?php esc_html_e('Out-of-Stock Action', 'lafactory-lister-for-ebay'); ?></label>

                        <select name="oos_action" style="min-width:200px;">

                            <option value="keep"     <?php selected($settings['oos_action'], 'keep'); ?>><?php esc_html_e('Keep listing active', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="zero_qty" <?php selected($settings['oos_action'], 'zero_qty'); ?>><?php esc_html_e('Set quantity to 0 (deprecated - ends the listing)', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="end"      <?php selected($settings['oos_action'], 'end'); ?>><?php esc_html_e('End listing on eBay (recommended)', 'lafactory-lister-for-ebay'); ?></option>

                        </select>

                        <p class="lflister-form-hint"><?php esc_html_e('What to do when a WooCommerce product runs out of stock.', 'lafactory-lister-for-ebay'); ?></p>

                        <p class="lflister-form-hint"><?php esc_html_e('"Set quantity to 0" no longer does that: eBay rejects quantity 0 (error 515) unless Out-of-Stock Control is enabled, and with it the listing stays online - and billable - for something you cannot ship. That option now ends the listing, exactly like the one below.', 'lafactory-lister-for-ebay'); ?></p>

                    </div>

                </div>

                <?php // Links to eBay on the shop front, each one the merchant's choice. A hidden field posts "off", the ticked box replaces it with "on". ?>
                <div class="lflister-card lflister-card-collapsible" data-collapsible-id="set-storefront" data-collapsible-default="closed">

                    <h2><span class="dashicons dashicons-store"></span> <?php esc_html_e('Storefront', 'lafactory-lister-for-ebay'); ?></h2>

                    <p class="lflister-form-hint" style="margin-top:0;"><?php esc_html_e('Shown on the WooCommerce pages of a product that has an active eBay listing, and linking to that listing.', 'lafactory-lister-for-ebay'); ?></p>

                    <div class="lflister-form-group">

                        <input type="hidden" name="frontend_badge" value="off">

                        <label class="lflister-form-label" style="display:flex;align-items:center;gap:8px;cursor:pointer;">

                            <input type="checkbox" name="frontend_badge" value="on" <?php checked(LFLISTER_Frontend::globally_enabled()); ?>>

                            <?php esc_html_e('Show a "Listed on eBay" badge', 'lafactory-lister-for-ebay'); ?>

                        </label>

                    </div>

                    <div class="lflister-form-group" style="margin-bottom:0;">

                        <input type="hidden" name="frontend_buy_button" value="off">

                        <label class="lflister-form-label" style="display:flex;align-items:center;gap:8px;cursor:pointer;">

                            <input type="checkbox" name="frontend_buy_button" value="on" <?php checked(LFLISTER_Frontend::buy_button_enabled()); ?>>

                            <?php esc_html_e('Show a "Buy on eBay" button next to Add to cart', 'lafactory-lister-for-ebay'); ?>

                        </label>

                        <p class="lflister-form-hint"><?php esc_html_e('On the shop pages, a product out of stock in WooCommerce shows this button instead of Add to cart.', 'lafactory-lister-for-ebay'); ?></p>

                    </div>

                </div>



            <?php elseif ($tab === 'import'): ?>



                <div class="lflister-card lflister-card-collapsible" data-collapsible-id="set-import" data-collapsible-default="open">

                    <h2><span class="dashicons dashicons-download"></span> <?php esc_html_e('Import Settings', 'lafactory-lister-for-ebay'); ?></h2>



                    <div class="lflister-form-group">

                        <label class="lflister-form-label"><?php esc_html_e('Default Product Status', 'lafactory-lister-for-ebay'); ?></label>

                        <select name="import_default_status">

                            <option value="publish" <?php selected($settings['import_default_status'], 'publish'); ?>><?php esc_html_e('Published', 'lafactory-lister-for-ebay'); ?></option>

                            <option value="draft"   <?php selected($settings['import_default_status'], 'draft'); ?>><?php esc_html_e('Draft', 'lafactory-lister-for-ebay'); ?></option>

                        </select>

                        <p class="lflister-form-hint"><?php esc_html_e('Status assigned to products created from eBay imports.', 'lafactory-lister-for-ebay'); ?></p>

                    </div>



                    <div class="lflister-form-group">

                        <label class="lflister-form-label" style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="hidden" name="import_images" value="N">
                            <input type="checkbox" name="import_images" value="Y" <?php checked($settings['import_images'], 'Y'); ?>>

                            <?php esc_html_e('Download product images from eBay', 'lafactory-lister-for-ebay'); ?>

                        </label>

                    </div>



                    <div class="lflister-form-group">

                        <label class="lflister-form-label" style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="hidden" name="import_only_unique" value="N">
                            <input type="checkbox" name="import_only_unique" value="Y" <?php checked($settings['import_only_unique'], 'Y'); ?>>

                            <?php esc_html_e('Skip already-imported items', 'lafactory-lister-for-ebay'); ?>

                        </label>

                        <p class="lflister-form-hint"><?php esc_html_e('Prevents duplicate products when re-importing.', 'lafactory-lister-for-ebay'); ?></p>

                    </div>



                    <div class="lflister-form-group" style="margin-bottom:0;">

                        <label class="lflister-form-label" style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="hidden" name="import_use_ebay_sku" value="N">
                            <input type="checkbox" name="import_use_ebay_sku" value="Y" <?php checked($settings['import_use_ebay_sku'], 'Y'); ?>>

                            <?php esc_html_e('Use eBay Item ID as product SKU', 'lafactory-lister-for-ebay'); ?>

                        </label>

                    </div>

                </div>



            <?php endif; ?>



            </div><!-- /.lflister-form-grid -->



            <div style="margin-top:24px;padding-top:20px;border-top:1px solid var(--lflister-border);display:flex;gap:10px;align-items:center;">

                <button type="submit" class="lflister-btn lflister-btn-primary" style="font-size:14px;padding:10px 24px;">

                    <span class="dashicons dashicons-saved" style="font-size:15px;width:15px;height:15px;margin-top:1px;"></span>

                    <?php esc_html_e('Save Settings', 'lafactory-lister-for-ebay'); ?>

                    <kbd class="lflister-kbd" style="margin-left:8px;opacity:.8;">Ctrl+S</kbd>

                </button>

                <span style="font-size:13px;color:var(--lflister-text-muted);"><?php esc_html_e('Changes are applied immediately after saving.', 'lafactory-lister-for-ebay'); ?></span>

            </div>

        </form>



    <?php endif; ?>



    </div><!-- /<div style=""> inner wrap -->



    </div><!-- /Right content column -->

    </div><!-- /Settings sidebar grid -->



</div><!-- /lflister-wrap -->

<?php lflister_view_script('settings-8', [
    'v0' => lflister_js_text(__('this account', 'lafactory-lister-for-ebay')),
    'v1' => lflister_js_text(__('Disconnect eBay Account', 'lafactory-lister-for-ebay')),
    'v2' => /* translators: %s: eBay seller name */ lflister_js_text(__('Are you sure you want to disconnect %s? You will need to reconnect to use eBay features.', 'lafactory-lister-for-ebay')),
    'v3' => lflister_js_text(__('Disconnect', 'lafactory-lister-for-ebay')),
    'v4' => /* translators: %s: eBay seller name */ lflister_js_text(__('Disconnect %s?', 'lafactory-lister-for-ebay')),
    'v5' => lflister_js_text(__('Disconnect eBay Account', 'lafactory-lister-for-ebay')),
    'v6' => lflister_js_text(__('Disconnect', 'lafactory-lister-for-ebay')),
    'refreshing'    => __('Refreshing...', 'lafactory-lister-for-ebay'),
    'refreshed'     => __('Token refreshed.', 'lafactory-lister-for-ebay'),
    'refreshFailed' => __('The token could not be refreshed. Reconnect the account if this persists.', 'lafactory-lister-for-ebay'),
]); ?>



<!-- API Rate Limit Monitor (settings sidebar) -->

<?php

// The monitor counts the rows of lflister_api_log, one row per API call.
// A counter that is not fed by the real calls would stay at zero and
// never warn before eBay throttles the shop.

$api_quota        = LFLISTER_DB::api_quota();

$api_calls_today  = (int)$api_quota['used'];

$api_limit_daily  = (int)$api_quota['limit'];

$api_pct          = (int)$api_quota['pct'];

$api_status_color = $api_pct >= 90 ? '#dc2626' : ($api_pct >= 70 ? '#d97706' : '#059669');

$api_reset_time   = (string)$api_quota['reset_label'];

?>

<div class="wrap lflister-wrap" style="padding-top:0;">

<div class="lflister-card" style="margin-top:0;padding:16px 20px;">

    <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;">

        <span class="dashicons dashicons-admin-generic" style="color:var(--lflister-primary);font-size:16px;width:16px;height:16px;"></span>

        <h3 style="margin:0;font-size:14px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('API Usage Monitor','lafactory-lister-for-ebay'); ?></h3>

        <span class="lflister-badge" style="margin-left:auto;background:<?php echo esc_attr($api_status_color); ?>22;color:<?php echo esc_attr($api_status_color); ?>;border:1px solid <?php echo esc_attr($api_status_color); ?>44;font-size:10px;">

            <?php /* translators: %d: share of the daily eBay API quota used */ echo esc_html(sprintf(__('%d%% used', 'lafactory-lister-for-ebay'), $api_pct)); ?>

        </span>

    </div>

    <div style="margin-bottom:10px;">

        <div style="display:flex;justify-content:space-between;margin-bottom:4px;">

            <span style="font-size:11px;color:var(--lflister-text-muted);"><?php esc_html_e('API calls today','lafactory-lister-for-ebay'); ?></span>

            <span style="font-size:11px;font-weight:700;color:var(--lflister-text);"><?php echo number_format($api_calls_today); ?> / <?php echo number_format($api_limit_daily); ?></span>

        </div>

        <div style="height:8px;background:var(--lflister-bg-dark,#f1f5f9);border-radius:99px;overflow:hidden;">

            <div style="height:100%;width:<?php echo esc_attr($api_pct); ?>%;background:<?php echo esc_attr($api_status_color); ?>;border-radius:99px;transition:width .5s ease;"></div>

        </div>

    </div>

    <div style="display:flex;gap:16px;flex-wrap:wrap;">

        <div>

            <div style="font-size:10px;color:var(--lflister-text-muted);"><?php esc_html_e('Remaining','lafactory-lister-for-ebay'); ?></div>

            <div style="font-size:16px;font-weight:800;color:var(--lflister-text);"><?php echo esc_html(number_format_i18n(max(0, $api_limit_daily - $api_calls_today))); ?></div>

        </div>

        <div>

            <div style="font-size:10px;color:var(--lflister-text-muted);"><?php esc_html_e('Resets at','lafactory-lister-for-ebay'); ?></div>

            <div style="font-size:13px;font-weight:700;color:var(--lflister-text);" title="<?php esc_attr_e('eBay resets its call counters at midnight Pacific time.','lafactory-lister-for-ebay'); ?>">

                <?php echo esc_html($api_reset_time); ?>

            </div>

        </div>

        <div>

            <div style="font-size:10px;color:var(--lflister-text-muted);"><?php esc_html_e('Counted from','lafactory-lister-for-ebay'); ?></div>

            <div style="font-size:13px;font-weight:700;color:var(--lflister-text);">

                <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-api-log')); ?>"><?php esc_html_e('API log','lafactory-lister-for-ebay'); ?></a>

            </div>

        </div>

    </div>

</div>

</div>



<!-- eBay API Response Time Ping Widget -->

<div class="wrap lflister-wrap" style="padding-top:0;">

<div class="lflister-card" style="margin-top:0;padding:16px 20px;">

    <div style="display:flex;align-items:center;gap:8px;margin-bottom:14px;">

        <span class="dashicons dashicons-performance" style="color:var(--lflister-primary);font-size:16px;width:16px;height:16px;"></span>

        <h3 style="margin:0;font-size:14px;font-weight:700;color:var(--lflister-text);"><?php esc_html_e('API Response Time','lafactory-lister-for-ebay'); ?></h3>

        <button type="button" id="lflister-ping-btn" class="lflister-btn lflister-btn-sm" style="margin-left:auto;font-size:11px;padding:3px 10px;">

            <span class="dashicons dashicons-update" style="font-size:11px;width:11px;height:11px;"></span>

            <?php esc_html_e('Ping','lafactory-lister-for-ebay'); ?>

        </button>

    </div>

    <div id="lflister-ping-result" style="display:none;margin-bottom:12px;padding:10px 14px;border-radius:8px;background:var(--lflister-bg-dark,#f1f5f9);font-size:13px;">

        <div style="display:flex;align-items:center;gap:8px;">

            <span id="lflister-ping-dot" style="width:8px;height:8px;border-radius:50%;background:#059669;flex-shrink:0;"></span>

            <span id="lflister-ping-ms" style="font-weight:700;color:var(--lflister-text);"></span>

            <span style="color:var(--lflister-text-muted);font-size:11px;"><?php esc_html_e('eBay API endpoint','lafactory-lister-for-ebay'); ?></span>

        </div>

    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;" id="lflister-ping-history">

        <?php

        $ping_history = get_option('lflister_ping_history', []);

        if (empty($ping_history)) {

            $ping_history = [['ms' => 0, 'ts' => 0], ['ms' => 0, 'ts' => 0], ['ms' => 0, 'ts' => 0]];

        }

        foreach (array_slice($ping_history, -3) as $ph):

            $color = !$ph['ms'] ? '#94a3b8' : ($ph['ms'] < 300 ? '#059669' : ($ph['ms'] < 700 ? '#d97706' : '#dc2626'));

        ?>

        <div style="text-align:center;padding:8px;border-radius:6px;background:var(--lflister-bg-dark,#f1f5f9);">

            <div style="font-size:16px;font-weight:800;color:<?php echo esc_attr($color); ?>;"><?php /* translators: %d: response time in milliseconds */ echo $ph['ms'] ? esc_html(sprintf(__('%d ms', 'lafactory-lister-for-ebay'), (int) $ph['ms'])) : '--'; ?></div>

            <div style="font-size:9px;color:var(--lflister-text-muted);"><?php /* translators: %s: time since the ping, such as "3 hours" */ echo $ph['ts'] ? esc_html(sprintf(__('%s ago', 'lafactory-lister-for-ebay'), human_time_diff((int) $ph['ts']))) : esc_html__('No data', 'lafactory-lister-for-ebay'); ?></div>

        </div>

        <?php endforeach; ?>

    </div>

    <div style="margin-top:10px;font-size:10px;color:var(--lflister-text-muted);">

        <?php esc_html_e('Green < 300ms  |  Yellow < 700ms  |  Red > 700ms','lafactory-lister-for-ebay'); ?>

    </div>

</div>

</div>

<?php lflister_view_script('settings-9', [
    'v0' => lflister_js_text(__('Confirm', 'lafactory-lister-for-ebay')),
    'v1' => lflister_js_text(__('Continue', 'lafactory-lister-for-ebay')),
    /* translators: %d: response time in milliseconds */
    'ms'          => __('%d ms', 'lafactory-lister-for-ebay'),
    /* translators: %d: response time in milliseconds */
    'ping'        => __('Ping: %d ms', 'lafactory-lister-for-ebay'),
    'pingFailed'  => __('No answer', 'lafactory-lister-for-ebay'),
    'notRunTitle' => __('Action not run', 'lafactory-lister-for-ebay'),
    'notRunBody'  => __('The confirmation box could not open on this page, so nothing was deleted. Reload the page and try again.', 'lafactory-lister-for-ebay'),
]); ?>
