<?php defined('ABSPATH') || exit;
/**
 * LaFactory Lister Dashboard - widget grid view.
 *
 * Thin wrapper: renders the page header and the status strip hero, then lets
 * WordPress render the two-column postbox grid built from meta_boxes registered
 * in LFLISTER_Dashboard_Widgets. All drag/drop, collapse/expand and show/hide logic
 * comes from WP core (the postbox script and the Screen Options tab, as on the
 * WordPress dashboard).
 *
 * $data is populated by LFLISTER_Admin::page_dashboard() (LFLISTER_Sync::get_dashboard_data()).
 * Extended KPIs (GMV, top sales, messages) are loaded lazily by
 * LFLISTER_Dashboard_Widgets::data() which extends the base payload.
 */

$screen        = LFLISTER_Dashboard_Widgets::SCREEN_ID;
$last_sync_ts  = (int)get_option('lflister_last_cron_run', 0);
$is_connected  = !empty($data['is_connected']);
$is_sandbox    = LFLISTER_Plugin::is_sandbox();
// Token health: a banner at the top if the account is missing or its OAuth
// refresh token has expired, never stacked on top of the hero. Only shows when
// there is something to act on. An expired refresh token keeps its access
// token row, so is_connected stays true: the expiry is read on the accounts.
$_token_missing = !$is_connected;
$_token_expired = false;
if ($is_connected) {
    foreach (LFLISTER_OAuth::get_accounts() as $_lflister_token_row) {
        $_lflister_rt = (int)($_lflister_token_row['refresh_token_expires_at'] ?? 0);
        if ($_lflister_rt > 0 && $_lflister_rt <= time()) {
            $_token_expired = true;
            break;
        }
    }
    unset($_lflister_token_row, $_lflister_rt);
}
?>
<div class="wrap lflister-wrap lflister-dashboard-v2">

    <?php
    // Sub-label: "Connected - Shop name - Sync - 4 min ago".
    //
    // The subtitle names the scope of the counters below it: if an account is
    // filtered, we name THAT one; otherwise we name every connected account.
    $_lflister_accounts = isset($lflister_dash_accounts) ? $lflister_dash_accounts : [];
    $_lflister_scope_id = isset($lflister_dash_account_id) ? (int)$lflister_dash_account_id : 0;
    $_shop_label   = '';
    if ($is_connected) {
        $_lflister_named = $_lflister_scope_id > 0
            ? array_values(array_filter($_lflister_accounts, static fn($a) => (int)($a['account_id'] ?? 0) === $_lflister_scope_id))
            : $_lflister_accounts;
        if (empty($_lflister_named)) {
            $_primary = LFLISTER_OAuth::get_default_account();
            $_lflister_named = $_primary ? [$_primary] : [];
        }
        $_shop_label = implode(' · ', array_map(
            static function ($a) {
                $name = (string)($a['seller_id'] ?? ($a['label'] ?? ''));
                return (($a['listing_mode'] ?? '') === 'S' ? '[SBX] ' : '') . $name;
            },
            $_lflister_named
        ));
    }
    ?>
    <div class="lflister-page-header">
        <div class="lflister-page-header-left">
            <div class="lflister-page-icon"><span class="dashicons dashicons-store"></span></div>
            <div>
                <h1 class="lflister-page-title">
                    <?php esc_html_e('Dashboard', 'lafactory-lister-for-ebay'); ?>
                    <span class="lflister-page-version" title="<?php esc_attr_e('Plugin version', 'lafactory-lister-for-ebay'); ?>">v<?php echo esc_html(LFLISTER_VERSION); ?></span>
                </h1>
                <p class="lflister-page-subtitle">
                    <?php if ($is_connected): ?>
                        <span class="lflister-sync-dot lflister-sync-dot-ok"></span>
                        <?php esc_html_e('Account connected', 'lafactory-lister-for-ebay'); ?>
                        <?php if ($_shop_label): ?>
                            &middot; <span class="lflister-subtitle-shop"><?php echo esc_html($_shop_label); ?></span>
                        <?php endif; ?>
                        <?php if ($is_sandbox): ?>
                            &middot; <span class="lflister-badge-sandbox"><?php esc_html_e('Sandbox', 'lafactory-lister-for-ebay'); ?></span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="lflister-sync-dot lflister-sync-dot-error"></span>
                        <?php esc_html_e('Not connected to eBay', 'lafactory-lister-for-ebay'); ?>
                    <?php endif; ?>
                    <?php if ($last_sync_ts): ?>
                        &middot; <?php /* translators: %s: time since the last sync, such as "4 mins" */ printf(esc_html__('Sync · %s ago', 'lafactory-lister-for-ebay'), esc_html(human_time_diff($last_sync_ts, time()))); ?>
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <div class="lflister-page-header-right">
            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm" id="lflister-open-palette" title="<?php esc_attr_e('Command palette', 'lafactory-lister-for-ebay'); ?>" aria-label="<?php esc_attr_e('Open command palette', 'lafactory-lister-for-ebay'); ?>">
                <span class="dashicons dashicons-search" aria-hidden="true"></span>
                <?php esc_html_e('Actions', 'lafactory-lister-for-ebay'); ?>
                <span class="lflister-kbd" aria-hidden="true">Ctrl K</span>
            </button>
            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-run-sync" aria-label="<?php esc_attr_e('Run eBay sync now', 'lafactory-lister-for-ebay'); ?>">
                <span class="dashicons dashicons-update" aria-hidden="true"></span>
                <?php esc_html_e('Sync', 'lafactory-lister-for-ebay'); ?>
            </button>
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-templates&action=new')); ?>"
               class="lflister-btn lflister-btn-primary lflister-btn-sm">
                <span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
                <?php esc_html_e('New template', 'lafactory-lister-for-ebay'); ?>
            </a>
        </div>
    </div>

    <?php if ($_token_missing || $_token_expired): ?>
        <div class="lflister-token-critical" role="alert">
            <span class="dashicons dashicons-warning"></span>
            <div class="lflister-token-critical-body">
                <div class="lflister-token-critical-title">
                    <?php echo $_token_missing
                        ? esc_html__('eBay account not connected', 'lafactory-lister-for-ebay')
                        : esc_html__('eBay auth token expired', 'lafactory-lister-for-ebay'); ?>
                </div>
                <div class="lflister-token-critical-desc">
                    <?php echo $_token_missing
                        ? esc_html__('Connect your eBay seller account to start syncing listings and orders.', 'lafactory-lister-for-ebay')
                        : esc_html__('Your OAuth token is no longer valid. Reconnect to resume syncing.', 'lafactory-lister-for-ebay'); ?>
                </div>
            </div>
            <a class="lflister-btn lflister-btn-primary lflister-btn-sm" href="<?php echo esc_url(admin_url('admin.php?page=lflister-settings&tab=accounts')); ?>">
                <span class="dashicons dashicons-admin-network"></span>
                <?php echo $_token_missing
                    ? esc_html__('Connect eBay', 'lafactory-lister-for-ebay')
                    : esc_html__('Reconnect eBay', 'lafactory-lister-for-ebay'); ?>
            </a>
        </div>
    <?php endif; ?>

    <?php
    // Account selector for the indicators: a menu of accounts by
    // eBay seller id, plus an "all accounts" option.
    //
    // It only appears from TWO connected accounts up: with a single one the
    // scope is not ambiguous and a one-entry menu would be decoration.
    if ($is_connected && count($_lflister_accounts) > 1): ?>
        <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="lflister-dash-scope"><?php LFLISTER_View_Args::field(); ?>
            <input type="hidden" name="page" value="lflister-dashboard" />
            <label for="lflister-dash-account"><?php esc_html_e('Figures for:', 'lafactory-lister-for-ebay'); ?></label>
            <select name="account_id" id="lflister-dash-account">
                <option value="0"><?php esc_html_e('All accounts', 'lafactory-lister-for-ebay'); ?></option>
                <?php foreach ($_lflister_accounts as $_lflister_acc):
                    $_aid = (int)($_lflister_acc['account_id'] ?? 0); ?>
                    <option value="<?php echo esc_attr($_aid); ?>" <?php selected($_lflister_scope_id, $_aid); ?>>
                        <?php echo esc_html((($_lflister_acc['listing_mode'] ?? '') === 'S' ? '[SBX] ' : '')
                            . (string)($_lflister_acc['seller_id'] ?? ($_lflister_acc['label'] ?? ''))); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="lflister-btn lflister-btn-sm"><?php esc_html_e('Apply', 'lafactory-lister-for-ebay'); ?></button>
        </form>
    <?php endif; ?>

    <?php LFLISTER_Dashboard_Widgets::render_hero(); ?>

    <form name="lflister-dashboard" id="lflister-dashboard-form" method="post"
          data-screen="<?php echo esc_attr($screen); ?>">
        <?php
        wp_nonce_field('meta-box-order', 'meta-box-order-nonce', false);
        wp_nonce_field('closedpostboxes', 'closedpostboxesnonce', false);
        ?>
        <div id="dashboard-widgets-wrap">
            <div id="dashboard-widgets" class="metabox-holder columns-2">
                <div id="postbox-container-1" class="postbox-container">
                    <?php do_meta_boxes($screen, 'normal', null); ?>
                </div>
                <div id="postbox-container-2" class="postbox-container">
                    <?php do_meta_boxes($screen, 'side', null); ?>
                </div>
            </div>
        </div>
        <?php
        // "Add a widget" placeholder: the picker lists every hidden
        // meta_box and re-enables it inline, without the Screen Options tab.
        // get_hidden_meta_boxes() applies the default_hidden_meta_boxes
        // filter while the user has saved no choice: the raw user meta is
        // empty then, and the opt-in widgets would vanish from the picker.
        $hidden_meta = (array) get_hidden_meta_boxes($screen);
        global $wp_meta_boxes;
        $available = [];
        foreach (($wp_meta_boxes[$screen] ?? []) as $context => $prio_groups) {
            foreach ($prio_groups as $prio => $boxes) {
                foreach ((array)$boxes as $id => $box) {
                    if (in_array($id, $hidden_meta, true)) {
                        $available[$id] = $box['title'] ?? $id;
                    }
                }
            }
        }
        ?>
        <div class="lflister-add-widget-wrap">
            <button type="button" class="lflister-add-widget-btn" id="lflister-add-widget-btn"
                    aria-haspopup="true" aria-expanded="false">
                <span class="dashicons dashicons-plus-alt"></span>
                <strong><?php esc_html_e('Add a widget', 'lafactory-lister-for-ebay'); ?></strong>
                <span class="lflister-add-widget-hint"><?php esc_html_e('Bring back a hidden widget', 'lafactory-lister-for-ebay'); ?></span>
            </button>
            <div class="lflister-add-widget-popover" id="lflister-add-widget-popover" hidden>
                <?php if ($available): ?>
                    <ul>
                        <?php foreach ($available as $id => $title): ?>
                            <li>
                                <button type="button" class="lflister-add-widget-item" data-widget-id="<?php echo esc_attr($id); ?>">
                                    <span class="dashicons dashicons-plus"></span>
                                    <?php echo esc_html(wp_strip_all_tags((string)$title)); ?>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="lflister-add-widget-empty"><?php esc_html_e('All available widgets are already on the board.', 'lafactory-lister-for-ebay'); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </form>

</div>

<!-- Command palette overlay -->
<div id="lflister-palette" class="lflister-palette" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e('Command palette', 'lafactory-lister-for-ebay'); ?>" hidden>
    <div class="lflister-palette-backdrop"></div>
    <div class="lflister-palette-box">
        <div class="lflister-palette-input">
            <span class="dashicons dashicons-search" aria-hidden="true"></span>
            <input type="text" id="lflister-palette-q" role="combobox" aria-expanded="true" aria-controls="lflister-palette-list" aria-autocomplete="list"
                   aria-label="<?php esc_attr_e('Go to a page or run an action', 'lafactory-lister-for-ebay'); ?>"
                   placeholder="<?php esc_attr_e('Go to a page or run an action…', 'lafactory-lister-for-ebay'); ?>" autocomplete="off" spellcheck="false">
            <span class="lflister-kbd" aria-hidden="true">Esc</span>
        </div>
        <ul id="lflister-palette-list" class="lflister-palette-list" role="listbox" aria-label="<?php esc_attr_e('Pages and actions', 'lafactory-lister-for-ebay'); ?>"></ul>
        <div class="lflister-palette-footer">
            <span><span class="lflister-kbd">&#8593;</span><span class="lflister-kbd">&#8595;</span> <?php esc_html_e('navigate', 'lafactory-lister-for-ebay'); ?></span>
            <span><span class="lflister-kbd">&crarr;</span> <?php esc_html_e('select', 'lafactory-lister-for-ebay'); ?></span>
            <span><span class="lflister-kbd">Esc</span> <?php esc_html_e('close', 'lafactory-lister-for-ebay'); ?></span>
        </div>
    </div>
</div>

<?php lflister_view_script('dashboard-1', [
    'v0' => $screen,
    'v2' => wp_create_nonce('lflister_show_widget'),
    'v3' => __('Dashboard', 'lafactory-lister-for-ebay'),
    'v4' => admin_url('admin.php?page=lflister-dashboard'),
    'v5' => __('Listings', 'lafactory-lister-for-ebay'),
    'v6' => admin_url('admin.php?page=lflister-listings'),
    'v7' => __('Orders', 'lafactory-lister-for-ebay'),
    'v8' => admin_url('admin.php?page=lflister-orders'),
    'v9' => __('Messages', 'lafactory-lister-for-ebay'),
    'v10' => admin_url('admin.php?page=lflister-messages'),
    'v13' => __('Templates', 'lafactory-lister-for-ebay'),
    'v14' => admin_url('admin.php?page=lflister-templates'),
    'v15' => __('Products', 'lafactory-lister-for-ebay'),
    'v16' => admin_url('admin.php?page=lflister-products'),
    'v17' => __('Policies', 'lafactory-lister-for-ebay'),
    'v18' => admin_url('admin.php?page=lflister-policies'),
    'v19' => __('Tools', 'lafactory-lister-for-ebay'),
    'v20' => admin_url('admin.php?page=lflister-tools'),
    'v21' => __('Settings', 'lafactory-lister-for-ebay'),
    'v22' => admin_url('admin.php?page=lflister-settings'),
    'v23' => __('Sync Logs', 'lafactory-lister-for-ebay'),
    'v24' => admin_url('admin.php?page=lflister-sync-logs'),
    'v25' => __('Sync now', 'lafactory-lister-for-ebay'),
    'v26' => __('New template', 'lafactory-lister-for-ebay'),
    'v27' => admin_url('admin.php?page=lflister-templates&action=new'),
    'v35' => __('The widget could not be added. Reload the page and try again.', 'lafactory-lister-for-ebay'),
]); ?>
