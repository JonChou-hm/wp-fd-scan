<?php
/*
Onboarding wizard. Shown once per user (lflister_onboarding_done != '1'); every
step saves as it goes. The Connect eBay button starts the OAuth flow through
the nonced lflister_action=oauth_connect_get fallback of LFLISTER_Admin.
*/
defined('ABSPATH') || exit;

if (!current_user_can('manage_lflister') && !current_user_can('manage_options')) {
    wp_die(esc_html__('Permission denied.', 'lafactory-lister-for-ebay'));
}

// `lflister_from=onboarding` lets a wizard link through the onboarding redirect.
$accounts_url = esc_url(admin_url('admin.php?page=lflister-settings&tab=accounts&lflister_from=onboarding'));

// build the nonced GET URL that boots the OAuth flow (contrat v1.19.8).
$oauth_start_url = wp_nonce_url(
    admin_url('admin.php?page=lflister-settings&tab=accounts&lflister_action=oauth_connect_get'),
    'lflister_oauth_connect_get'
);

// exit URLs for the wizard (dashboard, and skipping onboarding).
$dashboard_url = esc_url(admin_url('admin.php?page=lflister-dashboard'));
$skip_url = esc_url(wp_nonce_url(
    admin_url('admin.php?page=lflister-dashboard&skip_onboarding=1'),
    LFLISTER_Onboarding_V2::SKIP_NONCE_ACTION
));
$woo_active = function_exists('is_plugin_active') ? is_plugin_active('woocommerce/woocommerce.php') : class_exists('WooCommerce');

// the fields are pre-filled with what the plugin really
// APPLIES (the lflister_sync_* options and the stored choices), not with the
// template defaults. Without this, coming back to an
// already validated step offered the defaults again and the next click on
// "Next" overwrote the merchant's choice.
$summary       = LFLISTER_Onboarding_V2::get_summary();
$state         = get_user_meta(get_current_user_id(), 'lflister_onboarding_state', true);
if (!is_array($state)) $state = [];
$sample_max    = LFLISTER_Onboarding_V2::SAMPLE_MAX;
$sample_count  = isset($state['step_4']['count']) ? (int) $state['step_4']['count'] : 10;
$sample_count  = max(0, min($sample_max, $sample_count));
$sample_accounts = class_exists('LFLISTER_OAuth') ? (LFLISTER_OAuth::get_accounts() ?: []) : [];
$sample_account_id = isset($state['step_4']['account_id']) ? (int)$state['step_4']['account_id'] : 0;
if ($sample_account_id <= 0 || !class_exists('LFLISTER_OAuth') || LFLISTER_OAuth::get_account($sample_account_id) === null) {
    $sample_default = class_exists('LFLISTER_OAuth') ? LFLISTER_OAuth::get_default_account() : null;
    $sample_account_id = (int)($sample_default['account_id'] ?? $sample_accounts[0]['account_id'] ?? 0);
}
$has_account   = !empty($summary['has_account']);
$settings_url  = esc_url(admin_url('admin.php?page=lflister-settings&lflister_from=onboarding'));

$cadence_labels = [
    'disabled' => __('Disabled', 'lafactory-lister-for-ebay'),
    '15m'      => __('Every 30 minutes', 'lafactory-lister-for-ebay'),
    '1h'       => __('Every hour', 'lafactory-lister-for-ebay'),
    '6h'       => __('Every 6 hours', 'lafactory-lister-for-ebay'),
    'daily'    => __('Daily', 'lafactory-lister-for-ebay'),
];
$direction_labels = [
    'woo_to_ebay'   => __('Woo → eBay', 'lafactory-lister-for-ebay'),
    'ebay_to_woo'   => __('eBay → Woo', 'lafactory-lister-for-ebay'),
    'bidirectional' => __('Both ways', 'lafactory-lister-for-ebay'),
];
$lflister_step_no = 0;
?>
<div class="wrap lflister-v2-onboarding">

    <header class="lflister-v2-onb-header">
        <h1 class="lflister-v2-title">
            <?php esc_html_e('Welcome to LaFactory Lister', 'lafactory-lister-for-ebay'); ?>
            <span class="lflister-v2-version-badge">v<?php echo esc_html(LFLISTER_VERSION); ?></span>
        </h1>
        <a class="lflister-v2-link" href="<?php echo esc_url($skip_url); ?>"><?php esc_html_e('Skip for now', 'lafactory-lister-for-ebay'); ?></a>
    </header>

    <nav class="lflister-v2-onb-progress" aria-label="<?php echo esc_attr(__('Onboarding progress', 'lafactory-lister-for-ebay')); ?>">
        <ol class="lflister-v2-onb-steps">
            <li class="lflister-v2-onb-step lflister-v2-onb-step--active" data-step="1"><span class="lflister-v2-onb-step-num"><?php echo (int) ++$lflister_step_no; ?></span> <span class="lflister-v2-onb-step-label"><?php esc_html_e('Welcome', 'lafactory-lister-for-ebay'); ?></span></li>
            <li class="lflister-v2-onb-step" data-step="2"><span class="lflister-v2-onb-step-num"><?php echo (int) ++$lflister_step_no; ?></span> <span class="lflister-v2-onb-step-label"><?php esc_html_e('WooCommerce', 'lafactory-lister-for-ebay'); ?></span></li>
            <li class="lflister-v2-onb-step" data-step="3"><span class="lflister-v2-onb-step-num"><?php echo (int) ++$lflister_step_no; ?></span> <span class="lflister-v2-onb-step-label"><?php esc_html_e('Sync', 'lafactory-lister-for-ebay'); ?></span></li>
            <li class="lflister-v2-onb-step" data-step="4"><span class="lflister-v2-onb-step-num"><?php echo (int) ++$lflister_step_no; ?></span> <span class="lflister-v2-onb-step-label"><?php esc_html_e('Sample', 'lafactory-lister-for-ebay'); ?></span></li>
            <li class="lflister-v2-onb-step" data-step="6"><span class="lflister-v2-onb-step-num"><?php echo (int) ++$lflister_step_no; ?></span> <span class="lflister-v2-onb-step-label"><?php esc_html_e('Done', 'lafactory-lister-for-ebay'); ?></span></li>
        </ol>
    </nav>

    <main class="lflister-v2-onb-main">

        <?php
        // emit pane-1 with primary OAuth CTA + secondary "Manage existing accounts" link (contrat v1.19.8).
        ?>
        <section class="lflister-v2-onb-pane lflister-v2-onb-pane--active" data-pane="1">
            <h2 class="lflister-v2-onb-pane-title"><?php esc_html_e('Connect your eBay account', 'lafactory-lister-for-ebay'); ?></h2>
            <p class="lflister-v2-onb-pane-lead"><?php esc_html_e('Sync products, orders and messages between WooCommerce and eBay. We will guide you through the essentials in under five minutes.', 'lafactory-lister-for-ebay'); ?></p>
            <?php
            // Two ways to connect, each with its limits stated before the
            // merchant chooses. The button below takes whichever applies: the
            // LaFactory connection while no own Cert ID is saved, the
            // merchant's own keys once they are.
            $lflister_keys_tab = 'api';
            $lflister_keys_url = admin_url('admin.php?page=lflister-settings&tab=' . $lflister_keys_tab . '&lflister_from=onboarding');
            $lflister_own_keys = class_exists('LFLISTER_OAuth') && method_exists('LFLISTER_OAuth', 'mints_through_broker')
                && !LFLISTER_OAuth::mints_through_broker(LFLISTER_Plugin::is_sandbox());
            $lflister_broker_quota_note = true;
            ?>
            <div class="lflister-v2-onb-connect-modes">
                <div class="lflister-v2-onb-connect-mode<?php echo $lflister_own_keys ? '' : ' is-current'; ?>">
                    <h3><?php esc_html_e('Option 1: LaFactory connection (recommended)', 'lafactory-lister-for-ebay'); ?></h3>
                    <p><?php esc_html_e('One click, no eBay developer account. You sign in on eBay\'s own page and approve access.', 'lafactory-lister-for-ebay'); ?></p>
                    <ul>
                        <li><?php esc_html_e('lafactory.com issues and renews the access tokens of your connection (a renewal every two hours). Your eBay password never reaches us, and your listings and orders go straight between your shop and eBay.', 'lafactory-lister-for-ebay'); ?></li>
                        <li><?php esc_html_e('If lafactory.com cannot be reached, synchronization pauses within about two hours and resumes on its own when the service is back.', 'lafactory-lister-for-ebay'); ?></li>
                        <li><?php esc_html_e('Your shop shares the daily eBay API call allowance of the LaFactory application with the other shops that use it.', 'lafactory-lister-for-ebay'); ?></li>
                        <?php if ($lflister_broker_quota_note) : ?>
                            <li><?php esc_html_e('Each site may connect and renew its connection a limited number of times per day, far above normal use.', 'lafactory-lister-for-ebay'); ?></li>
                        <?php endif; ?>
                    </ul>
                </div>
                <div class="lflister-v2-onb-connect-mode<?php echo $lflister_own_keys ? ' is-current' : ''; ?>">
                    <h3><?php esc_html_e('Option 2: your own eBay developer keys', 'lafactory-lister-for-ebay'); ?></h3>
                    <p><?php esc_html_e('No dependency on lafactory.com, and your own eBay API call allowance.', 'lafactory-lister-for-ebay'); ?></p>
                    <ul>
                        <li><?php esc_html_e('Requires a free account on developer.ebay.com, a production keyset (Dev ID, App ID, Cert ID) and a RuName that points back to this site.', 'lafactory-lister-for-ebay'); ?></li>
                        <li><?php esc_html_e('eBay may ask you to set up its account deletion notifications, or to request an exemption, before it activates production keys.', 'lafactory-lister-for-ebay'); ?></li>
                        <li><?php esc_html_e('Once all four are saved, the Connect eBay button uses your keys. Delete them to come back to option 1.', 'lafactory-lister-for-ebay'); ?></li>
                    </ul>
                    <a class="lflister-v2-btn lflister-v2-btn--ghost" href="<?php echo esc_url($lflister_keys_url); ?>"><?php esc_html_e('Enter my eBay keys', 'lafactory-lister-for-ebay'); ?></a>
                </div>
            </div>
            <div class="lflister-v2-onb-actions">
                <a class="lflister-v2-btn lflister-v2-btn--primary" href="<?php echo esc_url($oauth_start_url); ?>"><?php echo esc_html($lflister_own_keys ? __('Connect eBay with my keys', 'lafactory-lister-for-ebay') : __('Connect eBay', 'lafactory-lister-for-ebay')); ?></a>
                <a class="lflister-v2-btn lflister-v2-btn--ghost" href="<?php echo esc_url($accounts_url); ?>"><?php esc_html_e('Manage existing accounts', 'lafactory-lister-for-ebay'); ?></a>
                <button type="button" class="lflister-v2-btn" data-onb-next><?php esc_html_e('Next', 'lafactory-lister-for-ebay'); ?></button>
            </div>
        </section>

        <section class="lflister-v2-onb-pane" data-pane="2" hidden>
            <h2 class="lflister-v2-onb-pane-title"><?php esc_html_e('Confirm WooCommerce', 'lafactory-lister-for-ebay'); ?></h2>
            <p class="lflister-v2-onb-pane-lead">
                <?php if ($woo_active): ?>
                    <span class="lflister-v2-onb-pill lflister-v2-onb-pill--ok"><?php esc_html_e('WooCommerce is active', 'lafactory-lister-for-ebay'); ?></span>
                <?php else: ?>
                    <span class="lflister-v2-onb-pill lflister-v2-onb-pill--warn"><?php esc_html_e('WooCommerce is not active', 'lafactory-lister-for-ebay'); ?></span>
                <?php endif; ?>
            </p>
            <div class="lflister-v2-onb-actions">
                <button type="button" class="lflister-v2-btn" data-onb-prev><?php esc_html_e('Previous', 'lafactory-lister-for-ebay'); ?></button>
                <button type="button" class="lflister-v2-btn lflister-v2-btn--primary" data-onb-next><?php esc_html_e('Next', 'lafactory-lister-for-ebay'); ?></button>
            </div>
        </section>

        <section class="lflister-v2-onb-pane" data-pane="3" hidden>
            <h2 class="lflister-v2-onb-pane-title"><?php esc_html_e('Sync direction and cadence', 'lafactory-lister-for-ebay'); ?></h2>
            <fieldset class="lflister-v2-onb-fieldset">
                <legend class="lflister-v2-onb-legend"><?php esc_html_e('Direction', 'lafactory-lister-for-ebay'); ?></legend>
                <?php foreach (LFLISTER_Onboarding_V2::directions() as $dir) : ?>
                    <label class="lflister-v2-radio">
                        <input type="radio" name="direction" value="<?php echo esc_attr($dir); ?>" <?php checked($summary['direction'], $dir); ?>/>
                        <span><?php echo esc_html($direction_labels[$dir] ?? $dir); ?></span>
                    </label>
                <?php endforeach; ?>
                <p class="lflister-v2-onb-hint">
                    <?php esc_html_e('This drives the scheduled sync: "Woo → eBay" stops pulling eBay orders into WooCommerce, "eBay → Woo" stops pushing stock and prices to eBay.', 'lafactory-lister-for-ebay'); ?>
                </p>
            </fieldset>
            <label class="lflister-v2-field">
                <span class="lflister-v2-field-label"><?php esc_html_e('Cadence', 'lafactory-lister-for-ebay'); ?></span>
                <select name="cadence" id="lflister-v2-onb-cadence">
                    <?php foreach (LFLISTER_Onboarding_V2::cadence_choices() as $cad) : ?>
                        <option value="<?php echo esc_attr($cad); ?>" <?php selected($summary['cadence'], $cad); ?>><?php echo esc_html($cadence_labels[$cad] ?? $cad); ?></option>
                    <?php endforeach; ?>
                    <?php if (!in_array($summary['cadence'], LFLISTER_Onboarding_V2::cadence_choices(), true)) : ?>
                        <?php // Cadence set from the Settings page (15m for instance): we show
                              // it rather than quietly replacing it with a default.?>
                        <option value="<?php echo esc_attr($summary['cadence']); ?>" selected><?php echo esc_html($cadence_labels[$summary['cadence']] ?? $summary['cadence']); ?></option>
                    <?php endif; ?>
                </select>
            </label>
            <div class="lflister-v2-onb-actions">
                <button type="button" class="lflister-v2-btn" data-onb-prev><?php esc_html_e('Previous', 'lafactory-lister-for-ebay'); ?></button>
                <button type="button" class="lflister-v2-btn lflister-v2-btn--primary" data-onb-next><?php esc_html_e('Next', 'lafactory-lister-for-ebay'); ?></button>
            </div>
        </section>

        <section class="lflister-v2-onb-pane" data-pane="4" hidden>
            <h2 class="lflister-v2-onb-pane-title"><?php esc_html_e('Pick a starting sample', 'lafactory-lister-for-ebay'); ?></h2>
            <p class="lflister-v2-onb-pane-lead"><?php esc_html_e('Import a small batch first so you can see how everything fits before scaling up.', 'lafactory-lister-for-ebay'); ?></p>
            <?php if (!$has_account) : ?>
                <p class="lflister-v2-onb-pane-lead">
                    <span class="lflister-v2-onb-pill lflister-v2-onb-pill--warn"><?php esc_html_e('No eBay account connected', 'lafactory-lister-for-ebay'); ?></span>
                    <?php esc_html_e('Nothing can be imported until an account is connected. Your choice is kept, the import will not run.', 'lafactory-lister-for-ebay'); ?>
                </p>
            <?php endif; ?>
            <label class="lflister-v2-field">
                <span class="lflister-v2-field-label"><?php esc_html_e('eBay account', 'lafactory-lister-for-ebay'); ?></span>
                <select name="account_id" id="lflister-v2-onb-account" <?php disabled(!$sample_accounts); ?>>
                    <?php if (!$sample_accounts) : ?>
                        <option value=""><?php esc_html_e('No account connected', 'lafactory-lister-for-ebay'); ?></option>
                    <?php else : ?>
                        <?php foreach ($sample_accounts as $sample_account) : ?>
                            <?php
                            $sample_option_id = (int)($sample_account['account_id'] ?? 0);
                            $sample_option_name = trim((string)($sample_account['label'] ?? ''))
                                ?: trim((string)($sample_account['seller_id'] ?? ''))
                                ?: ('#' . $sample_option_id);
                            $sample_option_mode = (string)($sample_account['listing_mode'] ?? 'P') === 'S'
                                ? __('Sandbox', 'lafactory-lister-for-ebay')
                                : __('Production', 'lafactory-lister-for-ebay');
                            ?>
                            <option value="<?php echo esc_attr((string)$sample_option_id); ?>" <?php selected($sample_account_id, $sample_option_id); ?>>
                                <?php echo esc_html(sprintf('%s - %s', $sample_option_name, $sample_option_mode)); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </label>
            <label class="lflister-v2-field">
                <span class="lflister-v2-field-label"><?php esc_html_e('Listings to import', 'lafactory-lister-for-ebay'); ?></span>
                <input type="number" name="count" id="lflister-v2-onb-count" min="0" max="<?php echo esc_attr($sample_max); ?>" value="<?php echo esc_attr($sample_count); ?>"/>
            </label>
            <p class="lflister-v2-onb-hint" id="lflister-v2-onb-count-hint">
                <?php
                printf(
                    /* translators: %d is the maximum number of listings for the starting batch. */
                    esc_html__('Up to %d listings. The import starts in the background right after this wizard, it does not block this page.', 'lafactory-lister-for-ebay'),
                    (int) $sample_max
                );
                ?>
            </p>
            <div class="lflister-v2-onb-actions">
                <button type="button" class="lflister-v2-btn" data-onb-prev><?php esc_html_e('Previous', 'lafactory-lister-for-ebay'); ?></button>
                <button type="button" class="lflister-v2-btn lflister-v2-btn--primary" data-onb-next><?php esc_html_e('Next', 'lafactory-lister-for-ebay'); ?></button>
            </div>
        </section>


        <section class="lflister-v2-onb-pane" data-pane="6" hidden>
            <h2 class="lflister-v2-onb-pane-title"><?php esc_html_e('You are all set', 'lafactory-lister-for-ebay'); ?></h2>
            <p class="lflister-v2-onb-pane-lead">
                <?php
                echo wp_kses(sprintf(
                    /* translators: %1$s and %2$s are the opening and closing tags of a link to the Settings page. */
                    esc_html__('Here is what is actually applied. The same values are on the %1$sSettings page%2$s, and you can change them there at any time.', 'lafactory-lister-for-ebay'),
                    '<a class="lflister-v2-link" href="' . esc_url($settings_url) . '">',
                    '</a>'
                ), ['a' => ['class' => [], 'href' => []]]);
                ?>
            </p>
            <?php
            // this recap reads the REAL stores (the lflister_sync_* options,
            // the import status), never the
            // wizard's own log. That is what stops the final screen from
            // promising anything other than what the Settings page will show.
            $sample_state  = is_array($summary['sample_import'] ?? null) ? $summary['sample_import'] : [];
            $sample_status = (string) ($sample_state['status'] ?? '');
            $sample_labels = [
                'queued'             => __('Queued, runs in the background', 'lafactory-lister-for-ebay'),
                'running'            => __('Running', 'lafactory-lister-for-ebay'),
                'done'               => __('Done', 'lafactory-lister-for-ebay'),
                'error'              => __('Failed', 'lafactory-lister-for-ebay'),
                'blocked_no_account' => __('Not scheduled: no eBay account connected', 'lafactory-lister-for-ebay'),
                'skipped_zero'       => __('Not requested', 'lafactory-lister-for-ebay'),
                'skipped'            => __('Not requested', 'lafactory-lister-for-ebay'),
                'partial'            => __('Partially completed', 'lafactory-lister-for-ebay'),
                'blocked_account_required' => __('Not scheduled: select one eBay account', 'lafactory-lister-for-ebay'),
            ];
            ?>
            <dl class="lflister-v2-onb-summary" id="lflister-v2-onb-summary">
                <dt><?php esc_html_e('Sync cadence', 'lafactory-lister-for-ebay'); ?></dt>
                <dd data-onb-sum="cadence"><?php echo esc_html($cadence_labels[$summary['cadence']] ?? $summary['cadence']); ?></dd>

                <dt><?php esc_html_e('Scheduled task', 'lafactory-lister-for-ebay'); ?></dt>
                <dd data-onb-sum="cron"><?php echo esc_html((string) $summary['cron_next_display']); ?></dd>

                <dt><?php esc_html_e('Direction', 'lafactory-lister-for-ebay'); ?></dt>
                <dd data-onb-sum="direction"><?php echo esc_html($direction_labels[$summary['direction']] ?? $summary['direction']); ?></dd>


                <dt><?php esc_html_e('Starting sample import', 'lafactory-lister-for-ebay'); ?></dt>
                <dd data-onb-sum="sample">
                    <?php
                    if ($sample_status === '') {
                        esc_html_e('Not requested', 'lafactory-lister-for-ebay');
                    } else {
                        printf(
                            /* translators: %1$d is a number of listings, %2$s is a status label. */
                            esc_html__('%1$d listings: %2$s', 'lafactory-lister-for-ebay'),
                            (int) ($sample_state['requested'] ?? 0),
                            esc_html($sample_labels[$sample_status] ?? $sample_status)
                        );
                    }
                    ?>
                </dd>
            </dl>
            <div class="lflister-v2-onb-actions">
                <button type="button" class="lflister-v2-btn" data-onb-prev><?php esc_html_e('Previous', 'lafactory-lister-for-ebay'); ?></button>
                <button type="button" class="lflister-v2-btn lflister-v2-btn--primary" id="lflister-v2-onb-finish"><?php esc_html_e('Go to dashboard', 'lafactory-lister-for-ebay'); ?></button>
            </div>
        </section>

    </main>

    <p class="lflister-v2-onb-status" id="lflister-v2-onb-status" aria-live="polite"></p>
</div>
