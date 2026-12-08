<?php
/*
View: the Business Policies screen (Fulfillment / Return / Payment / Custom).

1. Render the page header with a visible `.page-title-action` button "Add New ... policy", a direct entry point to creation from the page title (WP admin convention).
2. Show the sandbox notice, the policy coverage chips and the tabs.
3. Normalise the two "no data" signals: state=no_account and state=token_expired show the same faded sample and Connect prompt (pol_signed_out), and $data['error'] is reserved for real API errors (pol_has_error). The signed-out state and the error card never cross wires.
4. Render the "Create policy" modal at the bottom of the view (hidden by default).
5. Inline script that POSTs the minimal create payload to the lflister_create_policy AJAX action and reloads on success.
*/
defined('ABSPATH') || exit;
// Normalise the two possible "no data" signals into a single boolean
// so the rest of the view only branches on `$pol_signed_out` (no account connected
// or token expired: the Connect prompt) vs `$pol_has_error` (real API failure).
$pol_signed_out    = isset($data['state']) && in_array($data['state'], ['no_account', 'token_expired'], true);
$pol_has_error = !empty($data['error']);
// Return and payment policies are created here with the fields the merchant
// chooses. Fulfillment (shipping services depend on the marketplace) and
// custom policies are created on eBay.
$pol_creatable  = in_array($tab, ['return', 'payment'], true);
$pol_manage_url = LFLISTER_Policies::manage_url();
// The inline JS at the bottom of the page POSTs lflister_create_policy from the modal, then reloads.
?>
<div class="wrap lflister-wrap">

    <!-- Page Header -->
    <div class="lflister-page-header">
        <div class="lflister-page-header-left">
            <div class="lflister-page-icon" style="background:linear-gradient(135deg,var(--lflister-primary),var(--lflister-accent));">
                <span class="dashicons dashicons-shield"></span>
            </div>
            <div>
                <?php
                /* The "Add New ... policy" button is a SIBLING of the <h1>, not a
                   child. Inside the heading, the accessible name of the title would
                   be the concatenation of both, and a link nested in a heading
                   breaks the document outline. This is the WordPress convention:
                   `<h1 class="wp-heading-inline">` then `<a class="page-title-action">`.

                   `lflister-page-title--inline` makes the title inline-block, as core's
                   `wp-heading-inline` does, so the link stays on the same line
                   instead of slipping between the title and its subtitle. */
                ?>
                <h1 class="lflister-page-title lflister-page-title--inline"><?php esc_html_e('Business Policies', 'lafactory-lister-for-ebay'); ?></h1>
                <?php
                // Tab-aware label so the button names exactly the policy type
                // the user is looking at (fulfillment / return / payment / custom).
                $btn_labels = [
                    'fulfillment' => __('Add New fulfillment policy', 'lafactory-lister-for-ebay'),
                    'return'      => __('Add New return policy', 'lafactory-lister-for-ebay'),
                    'payment'     => __('Add New payment policy', 'lafactory-lister-for-ebay'),
                    'custom'      => __('Add New custom policy', 'lafactory-lister-for-ebay'),
                ];
                ?>
                <?php if ($pol_creatable): ?>
                <a href="#" id="lflister-new-policy-btn"
                   class="page-title-action lflister-new-policy-btn"
                   data-tab="<?php echo esc_attr($tab); ?>"
                   style="margin-left:8px;vertical-align:middle;">
                    <span class="dashicons dashicons-plus-alt" style="font-size:14px;width:14px;height:14px;margin-top:3px;"></span>
                    <?php echo esc_html($btn_labels[$tab]); ?>
                </a>
                <?php else: ?>
                <a href="<?php echo esc_url($pol_manage_url); ?>" target="_blank" rel="noopener noreferrer"
                   class="page-title-action" style="margin-left:8px;vertical-align:middle;">
                    <span class="dashicons dashicons-external" style="font-size:14px;width:14px;height:14px;margin-top:3px;"></span>
                    <?php esc_html_e('Create on eBay', 'lafactory-lister-for-ebay'); ?>
                </a>
                <?php endif; ?>
                <p class="lflister-page-subtitle"><?php esc_html_e('Fulfillment, return, and payment policies from your eBay account', 'lafactory-lister-for-ebay'); ?></p>
            </div>
        </div>
    </div>

    <?php LFLISTER_Admin::show_notice(); ?>

    <?php
    $lflister_accounts = is_array($data['lflister_accounts'] ?? null) ? $data['lflister_accounts'] : [];
    $lflister_account_id = (int)($data['lflister_account_id'] ?? 0);
    ?>
    <?php if (count($lflister_accounts) > 1): ?>
        <form method="get" class="lflister-card lflister-account-context" style="padding:12px 18px;margin-bottom:16px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;"><?php LFLISTER_View_Args::field(); ?>
            <input type="hidden" name="page" value="lflister-policies" />
            <input type="hidden" name="tab" value="<?php echo esc_attr($tab); ?>" />
            <label for="lflister_account_id" style="font-weight:600;font-size:13px;"><?php esc_html_e('eBay account', 'lafactory-lister-for-ebay'); ?></label>
            <select name="lflister_account_id" id="lflister_account_id">
                <?php foreach ($lflister_accounts as $lflister_account): ?>
                    <option value="<?php echo (int)$lflister_account['account_id']; ?>" <?php selected($lflister_account_id, (int)$lflister_account['account_id']); ?>>
                        <?php
                        echo esc_html((string)($lflister_account['seller_id'] ?: $lflister_account['label']));
                        echo (string)($lflister_account['listing_mode'] ?? 'P') === 'S'
                            ? ' - ' . esc_html__('Sandbox', 'lafactory-lister-for-ebay')
                            : ' - ' . esc_html__('Production', 'lafactory-lister-for-ebay');
                        ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="lflister-btn"><?php esc_html_e('Apply', 'lafactory-lister-for-ebay'); ?></button>
            <span style="color:var(--lflister-text-muted);font-size:12px;"><?php esc_html_e('Every policy action targets only the selected seller account.', 'lafactory-lister-for-ebay'); ?></span>
        </form>
    <?php else: ?>
        <input type="hidden" id="lflister_account_id" value="<?php echo (int)$lflister_account_id; ?>" />
    <?php endif; ?>

    <?php if (LFLISTER_Plugin::is_sandbox()): ?>
    <div style="background:linear-gradient(135deg,#fef3c7,#fef9c3);border:1px solid #fcd34d;border-radius:12px;padding:12px 18px;margin-bottom:16px;display:flex;align-items:center;gap:12px;">
        <span class="dashicons dashicons-info" style="color:#d97706;font-size:18px;width:18px;height:18px;flex-shrink:0;"></span>
        <div style="font-size:12px;color:#78350f;">
            <strong><?php esc_html_e('Sandbox Mode:', 'lafactory-lister-for-ebay'); ?></strong>
            <?php esc_html_e('The policies shown and created here belong to your sandbox seller account. Production policies appear once you switch to production mode.', 'lafactory-lister-for-ebay'); ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-settings&tab=api')); ?>" style="color:#92400e;font-weight:700;margin-left:4px;"><?php esc_html_e('Switch to Production', 'lafactory-lister-for-ebay'); ?> &rarr;</a>
        </div>
    </div>
    <?php endif; ?>

    <!-- Policy coverage mini-summary + refresh button -->
    <?php
    // $data carries ONLY the open tab (LFLISTER_Admin::page_policies calls a single
    // getter), so a count is only displayed when it is KNOWN: the current tab
    // (fresh data) or the transient cache of another type (set by an earlier
    // visit, no extra API call). Unknown = no parentheses, neutral icon, and the
    // title says so, rather than a 0 that would read as "no policy".
    $pol_data_keys = [
        'fulfillment' => 'fulfillmentPolicies',
        'return'      => 'returnPolicies',
        'payment'     => 'paymentPolicies',
        'custom'      => 'customPolicies',
    ];
    $pol_counts = [];
    foreach ($pol_data_keys as $ptype => $dkey) {
        if ($ptype === $tab) {
            // Open tab: the list is right under the merchant's eyes. Absent from
            // the payload = zero policies, unless the call failed (then we do not know).
            $rows = $data[$dkey] ?? ($ptype === 'custom' ? ($data['custom_policies'] ?? null) : null);
            $pol_counts[$ptype] = ($pol_signed_out || $pol_has_error) ? null : (is_array($rows) ? count($rows) : 0);
        } else {
            // Custom policies (LFLISTER_Advanced) have no transient cache:
            // cached_count() returns null for that type, hence "unknown".
            // The cache is keyed by account: the count is read for the account
            // this page shows, never the default one.
            $pol_counts[$ptype] = LFLISTER_Policies::cached_count($ptype, 0, $lflister_account_id);
        }
    }
    ?>
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px;flex-wrap:wrap;">
        <div style="display:flex;gap:6px;flex-wrap:wrap;">
            <?php
            $pol_labels = ['fulfillment' => __('Fulfillment','lafactory-lister-for-ebay'), 'return' => __('Return','lafactory-lister-for-ebay'), 'payment' => __('Payment','lafactory-lister-for-ebay'), 'custom' => __('Custom','lafactory-lister-for-ebay')];
            foreach ($pol_labels as $ptype => $plabel):
                $cnt     = $pol_counts[$ptype];      // known int, or null = unknown
                $known   = $cnt !== null;
                $covered = $known && $cnt > 0;
                // An unknown count never disguises itself as zero:
                // neutral icon, no parentheses, and the title explains why.
                $chip_title = $known
                    ? sprintf(/* translators: %d: number of policies */ _n('%d policy', '%d policies', (int)$cnt, 'lafactory-lister-for-ebay'), (int)$cnt)
                    : __('Not loaded yet - open this tab to count', 'lafactory-lister-for-ebay');
            ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-policies&tab=' . rawurlencode((string)$ptype) . '&lflister_account_id=' . (int)$lflister_account_id)); ?>"
               title="<?php echo esc_attr($chip_title); ?>"
               style="display:flex;align-items:center;gap:5px;padding:5px 12px;border-radius:20px;font-size:12px;font-weight:600;text-decoration:none;
                      background:<?php echo $tab===$ptype ? 'var(--lflister-primary)' : ($covered ? 'var(--lflister-success-bg)' : 'var(--lflister-bg)'); ?>;
                      color:<?php echo $tab===$ptype ? '#fff' : ($covered ? 'var(--lflister-success)' : 'var(--lflister-text-muted)'); ?>;
                      border:1px solid <?php echo $tab===$ptype ? 'var(--lflister-primary)' : ($covered ? 'var(--lflister-success)' : 'var(--lflister-border)'); ?>;">
                <?php if ($covered): ?>
                    <span class="dashicons dashicons-yes" style="font-size:12px;width:12px;height:12px;" aria-hidden="true"></span>
                <?php elseif ($known): ?>
                    <span class="dashicons dashicons-minus" style="font-size:12px;width:12px;height:12px;" aria-hidden="true"></span>
                <?php else: ?>
                    <span class="dashicons dashicons-ellipsis" style="font-size:12px;width:12px;height:12px;" aria-hidden="true"></span>
                <?php endif; ?>
                <?php echo esc_html($plabel); ?>
                <?php if ($known): ?><span style="font-weight:400;">(<?php echo (int)$cnt; ?>)</span><?php endif; ?>
            </a>
            <?php endforeach; ?>
        </div>
        <button type="button" id="lflister-policies-refresh-btn" class="lflister-btn lflister-btn-ghost lflister-btn-sm" style="margin-left:auto;"
                title="<?php esc_attr_e('Refresh policies from eBay', 'lafactory-lister-for-ebay'); ?>">
            <span class="dashicons dashicons-update" id="lflister-policies-refresh-icon" style="font-size:13px;width:13px;height:13px;"></span>
            <?php esc_html_e('Refresh', 'lafactory-lister-for-ebay'); ?>
        </button>
        <?php lflister_view_script('policies-1', [
    'v0' => lflister_js_text(__('Policies refreshed from eBay', 'lafactory-lister-for-ebay')),
    'v1' => lflister_js_text(__('Could not refresh policies', 'lafactory-lister-for-ebay')),
    'v2' => lflister_js_text(__('Refresh failed - reloading page', 'lafactory-lister-for-ebay')),
    'account' => (int)$lflister_account_id,
]); ?>
        <a href="<?php echo esc_url($pol_manage_url); ?>" target="_blank" rel="noopener noreferrer"
           class="lflister-btn lflister-btn-ghost lflister-btn-sm">
            <span class="dashicons dashicons-external" style="font-size:13px;width:13px;height:13px;"></span>
            <?php esc_html_e('Manage on eBay', 'lafactory-lister-for-ebay'); ?>
        </a>
    </div>

    <!-- Tab Navigation -->
    <ul class="lflister-tabs" style="margin-top:0;">
        <li>
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-policies&tab=fulfillment&lflister_account_id=' . (int)$lflister_account_id)); ?>" <?php echo $tab === 'fulfillment' ? 'class="lflister-tab-active"' : ''; ?>>
                <span class="dashicons dashicons-car" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Fulfillment', 'lafactory-lister-for-ebay'); ?>
            </a>
        </li>
        <li>
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-policies&tab=return&lflister_account_id=' . (int)$lflister_account_id)); ?>" <?php echo $tab === 'return' ? 'class="lflister-tab-active"' : ''; ?>>
                <span class="dashicons dashicons-undo" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Return', 'lafactory-lister-for-ebay'); ?>
            </a>
        </li>
        <li>
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-policies&tab=payment&lflister_account_id=' . (int)$lflister_account_id)); ?>" <?php echo $tab === 'payment' ? 'class="lflister-tab-active"' : ''; ?>>
                <span class="dashicons dashicons-money-alt" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Payment', 'lafactory-lister-for-ebay'); ?>
            </a>
        </li>
        <li>
            <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-policies&tab=custom&lflister_account_id=' . (int)$lflister_account_id)); ?>" <?php echo $tab === 'custom' ? 'class="lflister-tab-active"' : ''; ?>>
                <span class="dashicons dashicons-admin-generic" style="font-size:14px;width:14px;height:14px;margin-top:1px;"></span>
                <?php esc_html_e('Custom', 'lafactory-lister-for-ebay'); ?>
            </a>
        </li>
    </ul>

    <div style="margin-top:24px;">

    <?php if ($pol_has_error): ?>
        <?php $is_auth_err = stripos($data['error'], 'auth') !== false || stripos($data['error'], 'token') !== false || stripos($data['error'], 'OAuth') !== false; ?>
        <div class="lflister-card" style="border-left:4px solid var(--lflister-warning);background:var(--lflister-warning-bg);padding:16px 22px;margin-bottom:20px;">
            <div style="display:flex;align-items:flex-start;gap:14px;">
                <div style="width:38px;height:38px;background:#fde68a;border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                    <span class="dashicons dashicons-shield" style="color:var(--lflister-warning);font-size:19px;width:19px;height:19px;"></span>
                </div>
                <div style="flex:1;">
                    <div style="font-weight:700;font-size:14px;color:#92400e;margin-bottom:3px;">
                        <?php echo $is_auth_err ? esc_html__('OAuth Required for Policies', 'lafactory-lister-for-ebay') : esc_html__('Could Not Load Policies', 'lafactory-lister-for-ebay'); ?>
                    </div>
                    <div style="font-size:12px;color:#78350f;margin-bottom:10px;"><?php echo esc_html(mb_substr($data['error'], 0, 180)); ?></div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-settings&tab=accounts')); ?>"
                           class="lflister-btn lflister-btn-sm" style="background:var(--lflister-warning);color:#fff;border:none;">
                            <span class="dashicons dashicons-admin-network" style="font-size:12px;width:12px;height:12px;margin-top:1px;"></span>
                            <?php esc_html_e('Connect eBay Account', 'lafactory-lister-for-ebay'); ?>
                        </a>
                        <a href="<?php echo esc_url($pol_manage_url); ?>" target="_blank" rel="noopener noreferrer" class="lflister-btn lflister-btn-ghost lflister-btn-sm">
                            <span class="dashicons dashicons-external" style="font-size:12px;width:12px;height:12px;margin-top:1px;"></span>
                            <?php esc_html_e('Manage on eBay', 'lafactory-lister-for-ebay'); ?>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php
    $policies = $data['fulfillmentPolicies'] ?? $data['returnPolicies'] ?? $data['paymentPolicies'] ?? $data['customPolicies'] ?? $data['custom_policies'] ?? [];
    ?>

    <?php
    // The signed-out state also triggers on the explicit `state=no_account` sentinel
    // emitted by LFLISTER_Policies::get_*_policies() when no OAuth account is connected;
    // that path never goes through $data['error'].
    $pol_is_auth_err = $pol_signed_out || ($pol_has_error && (stripos($data['error'], 'auth') !== false || stripos($data['error'], 'token') !== false || stripos($data['error'], 'OAuth') !== false));
    $pol_empty_titles = [
        'fulfillment' => __('No fulfillment policy on this eBay account yet', 'lafactory-lister-for-ebay'),
        'return'      => __('No return policy on this eBay account yet', 'lafactory-lister-for-ebay'),
        'payment'     => __('No payment policy on this eBay account yet', 'lafactory-lister-for-ebay'),
        'custom'      => __('No custom policy on this eBay account yet', 'lafactory-lister-for-ebay'),
    ];
    ?>

    <?php if ((empty($policies) && $pol_is_auth_err) || (empty($policies) && !$pol_has_error && !$pol_signed_out)): ?>

        <?php if ($pol_is_auth_err): ?>
        <!-- No eBay account connected, or its token expired -->
        <div class="lflister-card" style="text-align:center;padding:48px 32px;">
            <div style="width:64px;height:64px;background:linear-gradient(135deg,#2563eb,#7c3aed);border-radius:16px;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;box-shadow:0 8px 24px rgba(37,99,235,.25);">
                <span class="dashicons dashicons-admin-network" style="font-size:28px;width:28px;height:28px;color:#fff;"></span>
            </div>
            <h2 style="font-size:22px;font-weight:800;color:var(--lflister-text);margin:0 0 8px;"><?php esc_html_e('Connect eBay to Manage Policies', 'lafactory-lister-for-ebay'); ?></h2>
            <p style="color:var(--lflister-text-muted);font-size:14px;max-width:480px;margin:0 auto 24px;line-height:1.6;">
                <?php esc_html_e('Business policies let you standardize shipping, returns, and payment terms across all your eBay listings. Connect your eBay account to import and manage them here.', 'lafactory-lister-for-ebay'); ?>
            </p>
            <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
                <a href="<?php echo esc_url(admin_url('admin.php?page=lflister-settings&tab=accounts')); ?>" class="lflister-btn lflister-btn-primary">
                    <span class="dashicons dashicons-admin-users" style="font-size:15px;width:15px;height:15px;margin-top:1px;"></span>
                    <?php esc_html_e('Connect eBay Account', 'lafactory-lister-for-ebay'); ?>
                </a>
                <a href="<?php echo esc_url($pol_manage_url); ?>" target="_blank" rel="noopener noreferrer" class="lflister-btn lflister-btn-ghost">
                    <span class="dashicons dashicons-external" style="font-size:15px;width:15px;height:15px;margin-top:1px;"></span>
                    <?php esc_html_e('Manage on eBay', 'lafactory-lister-for-ebay'); ?>
                </a>
            </div>
        </div>

        <?php else: ?>
        <!-- Connected account, no policy of this type yet -->
        <div class="lflister-card">
            <div class="lflister-empty">
                <div class="lflister-empty-icon"><span class="dashicons dashicons-shield" style="margin:0;color:#94a3b8;font-size:28px;width:28px;height:28px;"></span></div>
                <h3><?php echo esc_html($pol_empty_titles[$tab] ?? $pol_empty_titles['fulfillment']); ?></h3>
                <p>
                    <?php if ($pol_creatable): ?>
                        <?php esc_html_e('Create one here or on eBay. A policy created on eBay shows here after a refresh.', 'lafactory-lister-for-ebay'); ?>
                    <?php else: ?>
                        <?php esc_html_e('Create it on eBay, then refresh this page.', 'lafactory-lister-for-ebay'); ?>
                    <?php endif; ?>
                </p>
                <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
                    <?php if ($pol_creatable): ?>
                        <button type="button" class="lflister-btn lflister-btn-primary lflister-new-policy-btn" data-tab="<?php echo esc_attr($tab); ?>">
                            <span class="dashicons dashicons-plus-alt" style="font-size:14px;width:14px;height:14px;margin-top:2px;"></span>
                            <?php echo esc_html($btn_labels[$tab]); ?>
                        </button>
                    <?php endif; ?>
                    <a href="<?php echo esc_url($pol_manage_url); ?>" target="_blank" rel="noopener noreferrer" class="lflister-btn lflister-btn-ghost">
                        <span class="dashicons dashicons-external" style="font-size:14px;width:14px;height:14px;margin-top:2px;"></span>
                        <?php esc_html_e('Manage on eBay', 'lafactory-lister-for-ebay'); ?>
                    </a>
                </div>
            </div>
        </div>
        <?php endif; ?>


        <!-- Policy Types Explained section -->
        <div class="lflister-card lflister-card-collapsible" style="margin-top:20px;" data-collapsible-id="pol-types" data-collapsible-default="closed">
            <h2 style="font-size:14px;font-weight:700;margin:0 0 18px;display:flex;align-items:center;gap:8px;">
                <span class="dashicons dashicons-info" style="color:var(--lflister-primary);"></span>
                <?php esc_html_e('Policy Types Explained', 'lafactory-lister-for-ebay'); ?>
            </h2>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px;">

                <!-- Fulfillment -->
                <div style="border:1px solid var(--lflister-border);border-radius:var(--lflister-radius);overflow:hidden;">
                    <div style="padding:14px 16px;background:linear-gradient(135deg,#0ea5e922,#0ea5e908);border-bottom:1px solid var(--lflister-border-light);display:flex;align-items:center;gap:10px;">
                        <div style="width:36px;height:36px;background:linear-gradient(135deg,#0ea5e9,#0284c7);border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                            <span class="dashicons dashicons-car" style="font-size:17px;width:17px;height:17px;color:#fff;"></span>
                        </div>
                        <div>
                            <div style="font-size:13px;font-weight:800;color:var(--lflister-text);"><?php esc_html_e('Fulfillment Policy', 'lafactory-lister-for-ebay'); ?></div>
                            <div style="font-size:11px;color:var(--lflister-text-muted);"><?php esc_html_e('Shipping and delivery settings', 'lafactory-lister-for-ebay'); ?></div>
                        </div>
                    </div>
                    <div style="padding:14px 16px;">
                        <?php
                        $ff = [
                            ['dashicons-car',     __('Shipping method', 'lafactory-lister-for-ebay'),      __('Which carrier and service level (Standard, Express, Economy).', 'lafactory-lister-for-ebay')],
                            ['dashicons-clock',   __('Handling time', 'lafactory-lister-for-ebay'),         __('How many business days to package the item before dispatch.', 'lafactory-lister-for-ebay')],
                            ['dashicons-money-alt',__('Shipping cost', 'lafactory-lister-for-ebay'),          __('Free, flat or calculated, for each shipping service the policy offers.', 'lafactory-lister-for-ebay')],
                        ];
                        foreach ($ff as $fi): ?>
                        <div style="display:flex;align-items:flex-start;gap:10px;padding:8px 0;<?php echo $fi !== end($ff) ? 'border-bottom:1px solid var(--lflister-border-light);' : ''; ?>">
                            <span class="dashicons <?php echo esc_attr($fi[0]); ?>" style="font-size:14px;width:14px;height:14px;color:#0ea5e9;margin-top:2px;flex-shrink:0;"></span>
                            <div>
                                <div style="font-size:12px;font-weight:700;color:var(--lflister-text);"><?php echo esc_html($fi[1]); ?></div>
                                <div style="font-size:11px;color:var(--lflister-text-muted);line-height:1.5;"><?php echo esc_html($fi[2]); ?></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Return -->
                <div style="border:1px solid var(--lflister-border);border-radius:var(--lflister-radius);overflow:hidden;">
                    <div style="padding:14px 16px;background:linear-gradient(135deg,#f59e0b22,#f59e0b08);border-bottom:1px solid var(--lflister-border-light);display:flex;align-items:center;gap:10px;">
                        <div style="width:36px;height:36px;background:linear-gradient(135deg,#f59e0b,#d97706);border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                            <span class="dashicons dashicons-undo" style="font-size:17px;width:17px;height:17px;color:#fff;"></span>
                        </div>
                        <div>
                            <div style="font-size:13px;font-weight:800;color:var(--lflister-text);"><?php esc_html_e('Return Policy', 'lafactory-lister-for-ebay'); ?></div>
                            <div style="font-size:11px;color:var(--lflister-text-muted);"><?php esc_html_e('After-sale return rules', 'lafactory-lister-for-ebay'); ?></div>
                        </div>
                    </div>
                    <div style="padding:14px 16px;">
                        <?php
                        $rf = [
                            ['dashicons-calendar', __('Return period', 'lafactory-lister-for-ebay'),         __('14, 30, or 60 days after item received. Longer = more buyer confidence.', 'lafactory-lister-for-ebay')],
                            ['dashicons-car',       __('Who pays return shipping', 'lafactory-lister-for-ebay'),__('Seller-paid returns increase conversions. Buyer-paid keeps costs lower.', 'lafactory-lister-for-ebay')],
                        ];
                        foreach ($rf as $fi): ?>
                        <div style="display:flex;align-items:flex-start;gap:10px;padding:8px 0;<?php echo $fi !== end($rf) ? 'border-bottom:1px solid var(--lflister-border-light);' : ''; ?>">
                            <span class="dashicons <?php echo esc_attr($fi[0]); ?>" style="font-size:14px;width:14px;height:14px;color:#f59e0b;margin-top:2px;flex-shrink:0;"></span>
                            <div>
                                <div style="font-size:12px;font-weight:700;color:var(--lflister-text);"><?php echo esc_html($fi[1]); ?></div>
                                <div style="font-size:11px;color:var(--lflister-text-muted);line-height:1.5;"><?php echo esc_html($fi[2]); ?></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Payment -->
                <div style="border:1px solid var(--lflister-border);border-radius:var(--lflister-radius);overflow:hidden;">
                    <div style="padding:14px 16px;background:linear-gradient(135deg,#10b98122,#10b98108);border-bottom:1px solid var(--lflister-border-light);display:flex;align-items:center;gap:10px;">
                        <div style="width:36px;height:36px;background:linear-gradient(135deg,#10b981,#059669);border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                            <span class="dashicons dashicons-money-alt" style="font-size:17px;width:17px;height:17px;color:#fff;"></span>
                        </div>
                        <div>
                            <div style="font-size:13px;font-weight:800;color:var(--lflister-text);"><?php esc_html_e('Payment Policy', 'lafactory-lister-for-ebay'); ?></div>
                            <div style="font-size:11px;color:var(--lflister-text-muted);"><?php esc_html_e('Accepted payment methods', 'lafactory-lister-for-ebay'); ?></div>
                        </div>
                    </div>
                    <div style="padding:14px 16px;">
                        <?php
                        $pf = [
                            ['dashicons-money-alt',   __('Accepted payment methods', 'lafactory-lister-for-ebay'), __('With eBay managed payments, eBay chooses the payment methods offered to buyers on your marketplace.', 'lafactory-lister-for-ebay')],
                            ['dashicons-admin-network',__('Immediate payment', 'lafactory-lister-for-ebay'),          __('Require buyers to pay at time of purchase. Reduces unpaid items.', 'lafactory-lister-for-ebay')],
                        ];
                        foreach ($pf as $fi): ?>
                        <div style="display:flex;align-items:flex-start;gap:10px;padding:8px 0;<?php echo $fi !== end($pf) ? 'border-bottom:1px solid var(--lflister-border-light);' : ''; ?>">
                            <span class="dashicons <?php echo esc_attr($fi[0]); ?>" style="font-size:14px;width:14px;height:14px;color:#10b981;margin-top:2px;flex-shrink:0;"></span>
                            <div>
                                <div style="font-size:12px;font-weight:700;color:var(--lflister-text);"><?php echo esc_html($fi[1]); ?></div>
                                <div style="font-size:11px;color:var(--lflister-text-muted);line-height:1.5;"><?php echo esc_html($fi[2]); ?></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

            </div>
        </div>

    <?php elseif (!empty($policies)): ?>

        <!-- Bulk action bar ('N Selected · Delete selected') -->
        <div id="lflister-policies-bulkbar" class="lflister-policies-bulkbar" hidden>
            <span class="lflister-policies-bulk-count">
                <strong id="lflister-policies-bulk-n">0</strong>
                <?php esc_html_e('Selected', 'lafactory-lister-for-ebay'); ?>
            </span>
            <button type="button" class="lflister-policies-bulk-delete" id="lflister-policies-bulk-delete-btn">
                <span class="dashicons dashicons-trash"></span>
                <?php esc_html_e('Delete selected', 'lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" class="lflister-policies-bulk-deselect" id="lflister-policies-bulk-deselect-btn">
                <?php esc_html_e('Deselect all', 'lafactory-lister-for-ebay'); ?>
            </button>
        </div>

        <?php
        // PERSISTENT failure report for the bulk delete. A toast lives in the
        // DOM and nothing persists it, so a reload would wipe the reason returned
        // by eBay before the merchant could read it. This block stays on screen
        // until they click "Reload".
        ?>
        <div id="lflister-policies-bulk-errors" class="lflister-card" role="alert" tabindex="-1" hidden
             style="border-left:4px solid var(--lflister-danger);background:var(--lflister-danger-bg);padding:16px 20px;margin-bottom:16px;"></div>

        <input type="hidden" id="lflister-policies-account" value="<?php echo (int)$lflister_account_id; ?>">
        <?php
        // The eBay Account API has no DELETE for custom policies (create,
        // read and update only): offering one made every click fail.
        $lflister_policy_deletable = ($tab !== 'custom');
        if (!$lflister_policy_deletable): ?>
            <p class="description" style="margin:0 0 12px;"><?php esc_html_e('eBay offers no way to delete a custom policy through its API. Edit or retire it in Seller Hub.', 'lafactory-lister-for-ebay'); ?></p>
        <?php endif; ?>
        <div class="lflister-table-wrap">
            <table class="lflister-table">
                <thead>
                    <tr>
                        <th class="lflister-col-check" style="width:36px;">
                            <?php if ($lflister_policy_deletable): ?>
                            <input type="checkbox" id="lflister-policies-check-all" aria-label="<?php esc_attr_e('Select all policies', 'lafactory-lister-for-ebay'); ?>">
                            <?php endif; ?>
                        </th>
                        <th><?php esc_html_e('Policy Name', 'lafactory-lister-for-ebay'); ?></th>
                        <th><?php esc_html_e('Description', 'lafactory-lister-for-ebay'); ?></th>
                        <th style="width:140px;font-family:monospace;"><?php esc_html_e('Policy ID', 'lafactory-lister-for-ebay'); ?></th>
                        <th class="lflister-col-actions" style="width:80px;"><span class="screen-reader-text"><?php esc_html_e('Actions', 'lafactory-lister-for-ebay'); ?></span></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($policies as $p):
                    $pid  = $p['fulfillmentPolicyId'] ?? $p['returnPolicyId'] ?? $p['paymentPolicyId'] ?? $p['customPolicyId'] ?? '';
                    $name = $p['name'] ?? '-';
                    // The "Description" column shows the description (or
                    // nothing), never the marketplaceId: a marketplace is not a
                    // description, and it is displayed next to the policy name.
                    $desc = trim((string)($p['description'] ?? ''));
                    $mkid = trim((string)($p['marketplaceId'] ?? ''));
                ?>
                    <tr data-policy-id="<?php echo esc_attr($pid); ?>" data-policy-type="<?php echo esc_attr($tab === 'custom' ? 'custom_policy' : $tab . '_policy'); ?>">
                        <td>
                            <?php if ($lflister_policy_deletable): ?>
                            <input type="checkbox" class="lflister-policy-check"
                                   value="<?php echo esc_attr($pid); ?>"
                                   aria-label="<?php /* translators: %s: policy name */ echo esc_attr(sprintf(__('Select %s', 'lafactory-lister-for-ebay'), $name)); ?>">
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="font-weight:600;font-size:13px;display:flex;align-items:center;gap:8px;">
                                <?php if ($tab === 'fulfillment'): ?>
                                    <span class="dashicons dashicons-car" style="color:var(--lflister-primary);font-size:14px;width:14px;height:14px;"></span>
                                <?php elseif ($tab === 'return'): ?>
                                    <span class="dashicons dashicons-undo" style="color:var(--lflister-primary);font-size:14px;width:14px;height:14px;"></span>
                                <?php elseif ($tab === 'payment'): ?>
                                    <span class="dashicons dashicons-money-alt" style="color:var(--lflister-primary);font-size:14px;width:14px;height:14px;"></span>
                                <?php else: ?>
                                    <span class="dashicons dashicons-admin-generic" style="color:var(--lflister-primary);font-size:14px;width:14px;height:14px;"></span>
                                <?php endif; ?>
                                <?php echo esc_html($name); ?>
                                <?php if ($mkid !== ''): ?>
                                    <span class="lflister-chip" title="<?php esc_attr_e('eBay marketplace', 'lafactory-lister-for-ebay'); ?>"
                                          style="font-weight:500;font-size:10px;color:var(--lflister-text-muted);border:1px solid var(--lflister-border);border-radius:9999px;padding:1px 7px;">
                                        <?php echo esc_html($mkid); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td class="lflister-truncate" style="max-width:260px;color:var(--lflister-text-muted);font-size:13px;">
                            <?php if ($desc !== ''): ?>
                                <?php echo esc_html($desc); ?>
                            <?php else: ?>
                                <span style="font-style:italic;opacity:.7;"><?php esc_html_e('No description', 'lafactory-lister-for-ebay'); ?></span>
                            <?php endif; ?>
                        </td>
                        <td style="font-family:monospace;font-size:11px;color:var(--lflister-text-muted);">
                            <?php echo esc_html(substr($pid, 0, 16)); ?>
                        </td>
                        <td class="lflister-col-actions">
                            <?php if ($lflister_policy_deletable): ?>
                            <button type="button" class="lflister-btn lflister-btn-ghost lflister-btn-sm lflister-delete-policy"
                                    data-type="<?php echo esc_attr($tab . '_policy'); ?>"
                                    data-id="<?php echo esc_attr($pid); ?>"
                                    style="color:var(--lflister-danger);"
                                    title="<?php esc_attr_e('Delete policy', 'lafactory-lister-for-ebay'); ?>">
                                <span class="dashicons dashicons-trash" style="font-size:12px;width:12px;height:12px;margin-top:1px;"></span>
                            </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>

    </div>
</div>

<?php // Create-policy modal (minimal form). Hidden by default, opens via `.lflister-new-policy-btn`.?>
<div id="lflister-new-policy-modal" class="lflister-modal" role="dialog" aria-modal="true" aria-labelledby="lflister-new-policy-title">
    <div class="lflister-modal-backdrop"></div>
    <div class="lflister-modal-dialog" style="max-width:520px;">
        <div class="lflister-modal-header">
            <h3 id="lflister-new-policy-title" class="lflister-modal-title" style="display:flex;align-items:center;gap:8px;">
                <span class="dashicons dashicons-shield" style="color:var(--lflister-primary);font-size:18px;width:18px;height:18px;"></span>
                <span id="lflister-new-policy-modal-label"><?php esc_html_e('New policy', 'lafactory-lister-for-ebay'); ?></span>
            </h3>
            <button type="button" class="lflister-modal-close" aria-label="<?php esc_attr_e('Close', 'lafactory-lister-for-ebay'); ?>">
                <span class="dashicons dashicons-no-alt" style="font-size:18px;width:18px;height:18px;"></span>
            </button>
        </div>
        <div class="lflister-modal-body">
            <?php if (LFLISTER_Plugin::is_sandbox()): ?>
            <div style="background:#fef3c7;border:1px solid #fcd34d;border-radius:6px;padding:10px 12px;margin-bottom:12px;font-size:12px;color:#78350f;line-height:1.5;">
                <strong><?php esc_html_e('Sandbox mode:', 'lafactory-lister-for-ebay'); ?></strong>
                <?php esc_html_e('The policy is created on your sandbox seller account, which must be opted in to business policies: otherwise eBay refuses the creation.', 'lafactory-lister-for-ebay'); ?>
            </div>
            <?php endif; ?>
            <div class="lflister-form-group">
                <label class="lflister-form-label" for="lflister-new-policy-name"><?php esc_html_e('Policy name', 'lafactory-lister-for-ebay'); ?> <span style="color:var(--lflister-danger);">*</span></label>
                <input type="text" id="lflister-new-policy-name" class="lflister-form-control" maxlength="64"
                       placeholder="<?php esc_attr_e('e.g. 30 Day Free Returns', 'lafactory-lister-for-ebay'); ?>">
            </div>
            <div class="lflister-form-group">
                <label class="lflister-form-label" for="lflister-new-policy-desc"><?php esc_html_e('Description', 'lafactory-lister-for-ebay'); ?></label>
                <textarea id="lflister-new-policy-desc" class="lflister-form-control" rows="3" maxlength="250"
                          placeholder="<?php esc_attr_e('Short description shown on eBay', 'lafactory-lister-for-ebay'); ?>"></textarea>
            </div>
            <div class="lflister-new-policy-fields" data-type="return" hidden>
                <div class="lflister-form-group">
                    <label class="lflister-form-label" for="lflister-new-policy-returns"><?php esc_html_e('Returns', 'lafactory-lister-for-ebay'); ?></label>
                    <select id="lflister-new-policy-returns" class="lflister-form-control">
                        <option value="1"><?php esc_html_e('Returns accepted', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="0"><?php esc_html_e('No returns', 'lafactory-lister-for-ebay'); ?></option>
                    </select>
                </div>
                <div class="lflister-form-group lflister-new-policy-returns-on">
                    <label class="lflister-form-label" for="lflister-new-policy-return-days"><?php esc_html_e('Return period', 'lafactory-lister-for-ebay'); ?></label>
                    <select id="lflister-new-policy-return-days" class="lflister-form-control">
                        <?php foreach ([14, 30, 60] as $rd): ?>
                            <option value="<?php echo (int)$rd; ?>" <?php selected($rd, 30); ?>><?php /* translators: %d: number of days */ printf(esc_html(_n('%d day', '%d days', $rd, 'lafactory-lister-for-ebay')), (int)$rd); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="lflister-form-group lflister-new-policy-returns-on">
                    <label class="lflister-form-label" for="lflister-new-policy-return-payer"><?php esc_html_e('Return shipping paid by', 'lafactory-lister-for-ebay'); ?></label>
                    <select id="lflister-new-policy-return-payer" class="lflister-form-control">
                        <option value="BUYER"><?php esc_html_e('The buyer', 'lafactory-lister-for-ebay'); ?></option>
                        <option value="SELLER"><?php esc_html_e('The seller', 'lafactory-lister-for-ebay'); ?></option>
                    </select>
                </div>
            </div>
            <div class="lflister-new-policy-fields" data-type="payment" hidden>
                <label style="display:flex;align-items:center;gap:8px;font-size:13px;">
                    <input type="checkbox" id="lflister-new-policy-immediate">
                    <?php esc_html_e('Require immediate payment', 'lafactory-lister-for-ebay'); ?>
                </label>
            </div>
            <input type="hidden" id="lflister-new-policy-type" value="<?php echo esc_attr($tab); ?>">
        </div>
        <div class="lflister-modal-footer" style="display:flex;gap:8px;justify-content:flex-end;">
            <button type="button" class="lflister-btn lflister-btn-ghost lflister-modal-close"><?php esc_html_e('Cancel', 'lafactory-lister-for-ebay'); ?></button>
            <button type="button" class="lflister-btn lflister-btn-primary" id="lflister-new-policy-submit">
                <span class="dashicons dashicons-yes" style="font-size:14px;width:14px;height:14px;margin-top:2px;"></span>
                <?php esc_html_e('Create policy', 'lafactory-lister-for-ebay'); ?>
            </button>
        </div>
    </div>
</div>

<?php lflister_view_script('policies-2', [
    'v0' => __('New fulfillment policy', 'lafactory-lister-for-ebay'),
    'v1' => __('New return policy', 'lafactory-lister-for-ebay'),
    'v2' => __('New payment policy', 'lafactory-lister-for-ebay'),
    'v3' => __('New custom policy', 'lafactory-lister-for-ebay'),
    'v4' => __('Policy name is required', 'lafactory-lister-for-ebay'),
    'v6' => lflister_js_text(__('Creating...', 'lafactory-lister-for-ebay')),
    'v7' => lflister_js_text(__('jQuery unavailable', 'lafactory-lister-for-ebay')),
    'v8' => (int)$lflister_account_id,
    'v9' => lflister_js_text(__('Policy created', 'lafactory-lister-for-ebay')),
    'v10' => lflister_js_text(__('Create failed', 'lafactory-lister-for-ebay')),
    'v11' => lflister_js_text(__('Network error - please retry', 'lafactory-lister-for-ebay')),
]); ?>

<!-- Bulk batch select for Policies with an inline modal confirmation
     (window.confirm, alert and prompt are not used here). -->
<div id="lflister-policies-bulk-modal" role="dialog" aria-modal="true" aria-labelledby="lflister-policies-bulk-modal-title" hidden>
    <div class="lflister-modal-backdrop"></div>
    <div class="lflister-modal-box">
        <h2 id="lflister-policies-bulk-modal-title"><?php esc_html_e('Delete selected policies?', 'lafactory-lister-for-ebay'); ?></h2>
        <p class="lflister-modal-desc" id="lflister-policies-bulk-modal-text"></p>
        <div class="lflister-modal-actions">
            <button type="button" class="lflister-btn lflister-btn-ghost" id="lflister-policies-bulk-modal-cancel">
                <?php esc_html_e('Cancel', 'lafactory-lister-for-ebay'); ?>
            </button>
            <button type="button" class="lflister-btn lflister-btn-danger" id="lflister-policies-bulk-modal-confirm">
                <span class="dashicons dashicons-trash"></span>
                <?php esc_html_e('Delete', 'lafactory-lister-for-ebay'); ?>
            </button>
        </div>
    </div>
</div>

<?php lflister_view_script('policies-3', [
    'v0' => __('Deleting...', 'lafactory-lister-for-ebay'),
    'v1' => __('Selected policies deleted', 'lafactory-lister-for-ebay'),
    'v2' => wp_create_nonce('lflister_nonce'),
    'v3' => (int)$lflister_account_id,
    'v4' => __('Some policies failed to delete:', 'lafactory-lister-for-ebay'),
    'v6' => __('Deleted successfully:', 'lafactory-lister-for-ebay'),
    'v7' => __('Reload', 'lafactory-lister-for-ebay'),
    /* translators: %d: number of selected policies */
    'confirmText' => __('Policies to delete on eBay: %d. This cannot be undone.', 'lafactory-lister-for-ebay'),
]); ?>

