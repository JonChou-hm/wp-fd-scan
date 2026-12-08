<?php
/**
 * The five states (platform-api 5), what the owner is told, and the last
 * `check`. Copied from Optimi AI Search 1.11.1 and renamed; the index and
 * search parts went, the spin counts came in. One option holds it all:
 *
 *   state         connected | try_again_later | update_module | allowance_used
 *                 | key_refused | not_connected (no key yet)
 *   code          the last error code, or null
 *   message       the sentence the app sent with it
 *   at            when that was recorded
 *   paused_until  the poller waits until this time (a 503's Retry-After)
 *   check         the last `check` answer: plan, balance, takes,
 *                 limits, service_id, nickname, site, ip, at
 *   check_result  what the last `check` answered, ok or not, with `at`
 *   site          on key_site_mismatch: the website the key is bound to
 *   release       what the last deactivation's `unbind` answered
 *   service       the service id of the last answered check
 *
 * A shopper never sees any of it: the 360s keep showing whatever it says.
 */

defined('ABSPATH') || exit;

use Optimi\Optimi360Spin\Client;

const OPTIMI_360_SPIN_DISMISS_META = 'optimi_360_spin_dismissed';

function optimi_360_spin_state(): array
{
    $stored = get_option('optimi_360_spin_state', []);

    return (is_array($stored) ? $stored : []) + [
        'state'        => 'not_connected',
        'code'         => null,
        'message'      => null,
        'site'         => null,
        'at'           => 0,
        'paused_until' => 0,
        'check'        => null,
        'check_result' => null,
        'min_version'  => null,
        'release'      => null,
        'service'      => null,
    ];
}

function optimi_360_spin_state_save(array $state): void
{
    update_option('optimi_360_spin_state', $state, true);
}

/** A new key or host: forget the pause and the refusal. The spins on the products stay (they are the service's). */
function optimi_360_spin_state_reset(): void
{
    $state = optimi_360_spin_state();

    $state['state']        = optimi_360_spin_settings()['key'] === '' ? 'not_connected' : $state['state'];
    $state['code']         = null;
    $state['message']      = null;
    $state['site']         = null;
    $state['paused_until'] = 0;
    $state['check']        = null;
    $state['check_result'] = null;
    $state['service']      = null;

    optimi_360_spin_state_save($state);
}

/**
 * Is the owner out of credits, as the newest answer says? Free use is the
 * portal's (platform-api decision 80): the free credits to start and the
 * included ones are part of `balance.credits`, so this is credits < 1.
 */
function optimi_360_spin_out_of_credits(?array $balance): bool
{
    if ($balance === null) {
        return false;
    }

    return (int) ($balance['credits'] ?? 0) < 1;
}

/**
 * Record one answer of the client. $context: `check`, `job` (a submit or a
 * poll), `file`. A connected-state refusal (bad_request, not_found) is never a
 * reason to change what the owner sees.
 */
function optimi_360_spin_record(array $answer, string $context): void
{
    $state = optimi_360_spin_state();
    $now   = time();

    if ($answer['ok']) {
        if ($answer['outdated']) {
            $state['state']       = Client::STATE_UPDATE_MODULE;
            $state['code']        = 'module_outdated';
            $state['at']          = $now;
            $state['min_version'] = $answer['min_module_version'];
            optimi_360_spin_state_save($state);
            return;
        }
        if (optimi_360_spin_out_of_credits(is_array($answer['balance'] ?? null) ? $answer['balance'] : null)) {
            $state['state'] = Client::STATE_ALLOWANCE_USED;
            $state['code']  = 'no_credits';
        } else {
            $state['state'] = Client::STATE_CONNECTED;
            $state['code']  = null;
        }
        $state['message']      = null;
        $state['site']         = null;
        $state['at']           = $now;
        $state['paused_until'] = 0;
        $state['min_version']  = $answer['min_module_version'];
        if (is_array($answer['balance'] ?? null) && is_array($state['check'])) {
            $state['check']['balance'] = $answer['balance'];   // the newest number of credits, for the button
        }
        optimi_360_spin_state_save($state);
        return;
    }

    if ($answer['state'] === Client::STATE_CONNECTED) {
        return;
    }
    // A job submit refused for no credits is the "you need 1 credit" card in the metabox, not a state.
    if ($answer['code'] === 'no_credits' && $context !== 'check') {
        if (is_array($answer['balance'] ?? null) && is_array($state['check'])) {
            $state['check']['balance'] = $answer['balance'];   // its own number: a batch's line then waits for credits, it does not send again
            optimi_360_spin_state_save($state);
        }
        return;
    }

    $state['state']   = $answer['state'];
    $state['code']    = $answer['code'];
    $state['message'] = $answer['message'];
    $state['site']    = $answer['site'] ?? null;
    $state['at']      = $now;
    if ($answer['min_module_version'] !== null) {
        $state['min_version'] = $answer['min_module_version'];
    }
    if ($answer['state'] === Client::STATE_TRY_AGAIN_LATER) {
        $state['paused_until'] = $now + max(30, min(3600, (int) ($answer['retry_after'] ?? 60)));
    }

    optimi_360_spin_state_save($state);
}

/** Keep the last `check` answer, and what it said for the inline result. */
function optimi_360_spin_record_check(array $answer): void
{
    optimi_360_spin_record($answer, 'check');

    $state = optimi_360_spin_state();
    $state['check_result'] = [
        'at'      => time(),
        'ok'      => $answer['ok'],
        'state'   => $answer['ok'] ? Client::STATE_CONNECTED : $answer['state'],
        'code'    => $answer['code'],
        'message' => $answer['message'],
    ];
    if ($answer['ok']) {
        $d = is_array($answer['data']) ? $answer['data'] : [];
        $state['check'] = [
            'service_id'    => $d['service_id'] ?? null,
            'service_state' => $d['service_state'] ?? null,
            'nickname'      => $d['nickname'] ?? null,
            'site'          => $d['site'] ?? null,
            'ip'            => $d['ip'] ?? null,
            'plan'          => is_array($d['plan'] ?? null) ? $d['plan'] : null,
            'balance'       => $answer['balance'],
            'takes'         => [
                'per_spin'  => isset($d['takes']['per_spin']) ? (int) $d['takes']['per_spin'] : 3,
                'take_days' => isset($d['takes']['take_days']) ? (int) $d['takes']['take_days'] : 14,
            ],
            'limits'        => is_array($d['limits'] ?? null) ? array_map('intval', array_filter($d['limits'], 'is_numeric')) : [],
            'data_region'   => in_array($d['data_region'] ?? null, ['eu', 'global'], true) ? $d['data_region'] : null,
            'data_region_known' => array_key_exists('data_region', $d),   // did the portal answer the field at all (0.5.1)
            'support_response_days' => isset($d['support_response_days']) && is_numeric($d['support_response_days']) ? (int) $d['support_response_days'] : null,
            'at'            => time(),
        ];
        $state['service'] = $d['service_id'] ?? null;
    } elseif ($answer['state'] === Client::STATE_KEY_REFUSED) {
        $state['check'] = null;
    }
    optimi_360_spin_state_save($state);
}

/** A limit the app names in `check`, else the mirrored constant. */
function optimi_360_spin_limit(string $name, int $fallback): int
{
    $limits = optimi_360_spin_state()['check']['limits'] ?? [];

    return isset($limits[$name]) && (int) $limits[$name] > 0 ? (int) $limits[$name] : $fallback;
}

/**
 * A date on the owner's screens, in the owner's language: "October 7, 2026",
 * "7 oktober 2026" - not the site's date_format, which writes "oktober 7, 2026"
 * in Dutch. The order is a format the translation chooses. $when: a Unix time
 * or an ISO 8601 time the app sent; '' when unreadable. $withTime adds the time.
 */
function optimi_360_spin_owner_date($when, bool $withTime = false): string
{
    $time = is_int($when) ? $when : (is_string($when) && $when !== '' ? strtotime($when) : false);
    if ($time === false || $time <= 0) {
        return '';
    }
    $format = $withTime
        // "October 8, 2026, 10:40 AM" (stijlgids 9.1.2): a new context, so the Dutch "j F Y, H:i" is asked for again.
        ? _x('F j, Y, g:i A', 'a date and time on the owner screens, PHP date format with AM/PM; Dutch: j F Y, H:i', 'optimi-360-spin')
        : _x('F j, Y', 'a date on the owner screens, PHP date format; Dutch: j F Y', 'optimi-360-spin');

    return optimi_360_spin_wp_date($format, $time);
}

/**
 * No check for ten minutes: ask again (the one freshness rule). $max: a
 * shorter window for a screen that waits for new spins (the box's Out of
 * spins, 30 s; walk W3).
 */
function optimi_360_spin_check_stale(int $max = 600): bool
{
    return time() - (int) (optimi_360_spin_state()['check_result']['at'] ?? 0) > $max;
}

/** Is the poller waiting out a 503? */
function optimi_360_spin_paused(): bool
{
    return (int) optimi_360_spin_state()['paused_until'] > time();
}

/** Is the key refused or the plugin too old, so that sending is pointless until the owner acts? */
function optimi_360_spin_blocked(): bool
{
    return in_array(optimi_360_spin_state()['state'], [Client::STATE_KEY_REFUSED, Client::STATE_UPDATE_MODULE], true);
}

/** The owner's label for a state. */
function optimi_360_spin_state_label(string $state, ?string $code = null): string
{
    if ($code === 'service_suspended') {
        return __('Service on hold', 'optimi-360-spin');
    }
    if ($code === 'service_ended') {
        return __('Service ended', 'optimi-360-spin');
    }
    switch ($state) {
        case Client::STATE_CONNECTED:
            return __('Connected', 'optimi-360-spin');
        case Client::STATE_TRY_AGAIN_LATER:
            return __('Waiting for Optimi', 'optimi-360-spin');
        case Client::STATE_UPDATE_MODULE:
            return __('Update the plugin', 'optimi-360-spin');
        case Client::STATE_ALLOWANCE_USED:
            return __('Out of credits', 'optimi-360-spin');
        case Client::STATE_KEY_REFUSED:
            return __('License key refused', 'optimi-360-spin');
        default:
            return __('Not connected', 'optimi-360-spin');
    }
}

/** What a state means for the store, in our words (presentation plan 8.11). */
function optimi_360_spin_state_explanation(string $state, ?string $code = null, ?string $site = null): string
{
    if ($code === 'key_site_mismatch') {
        return $site !== null && $site !== ''
            /* translators: %s: the website the key belongs to */
            ? sprintf(__('This license key belongs to %s. To move it here, deactivate the plugin there first, then activate it here; or add this website in the Optimi Portal for a license key of its own. Your 360s keep showing.', 'optimi-360-spin'), $site)
            : __('This license key belongs to another website. To move it here, deactivate the plugin there first, then activate it here; or add this website in the Optimi Portal for a license key of its own. Your 360s keep showing.', 'optimi-360-spin');
    }
    if ($code === 'service_suspended') {
        return __('Your Optimi 360 Spin service is on hold. Your 360s keep showing. The Optimi Portal shows what needs to happen. Your credits are kept.', 'optimi-360-spin');
    }
    if ($code === 'service_ended') {
        return __('Your Optimi 360 Spin service is no longer running. Your 360s keep showing. The Optimi Portal shows how to start again.', 'optimi-360-spin');
    }
    if ($code === 'key_rebind_limit') {
        return __('This license key was connected to a website or server too often today, so it\'s refused until tomorrow. Your 360s keep showing.', 'optimi-360-spin');
    }

    switch ($state) {
        case Client::STATE_CONNECTED:
            return __('You can create 360s from your product photos.', 'optimi-360-spin');
        case Client::STATE_TRY_AGAIN_LATER:
            return __('Optimi is busy right now. Your 360s keep showing. New ones wait, your place is saved, and nothing is used until they succeed.', 'optimi-360-spin');
        case Client::STATE_UPDATE_MODULE:
            return __('This version of the plugin is too old for the service. Update the plugin. Your 360s keep showing.', 'optimi-360-spin');
        case Client::STATE_ALLOWANCE_USED:
            return __('You are out of credits. Your 360s keep showing.', 'optimi-360-spin');
        case Client::STATE_KEY_REFUSED:
            return __('Optimi refuses this license key. Your 360s keep showing. Save a working license key to create new ones.', 'optimi-360-spin');
        default:
            return __('Connect to create 360s. Nothing is sent to Optimi before you choose where your data is processed.', 'optimi-360-spin');
    }
}

// -- the owner notice ------------------------------------------------------------

function optimi_360_spin_state_hooks(): void
{
    add_action('admin_notices', 'optimi_360_spin_admin_notice');
    add_action('wp_ajax_optimi_360_spin_dismiss', 'optimi_360_spin_dismiss_notice');
}

/** What the owner must act on, or null: a refused key or an old plugin, then spins used up. */
function optimi_360_spin_owner_action(): ?array
{
    if (optimi_360_spin_settings()['key'] === '') {
        return null;
    }
    $state = optimi_360_spin_state();
    if (!in_array($state['state'], [Client::STATE_KEY_REFUSED, Client::STATE_UPDATE_MODULE, Client::STATE_ALLOWANCE_USED], true)) {
        return null;
    }
    $text = optimi_360_spin_state_explanation((string) $state['state'], $state['code'], $state['site']);
    if (is_string($state['message']) && $state['message'] !== '' && !in_array($state['code'], ['key_site_mismatch', 'service_suspended', 'service_ended'], true)) {
        $text .= ' ' . $state['message'];
    }

    return [
        'level' => $state['state'] === Client::STATE_ALLOWANCE_USED ? 'warning' : 'error',
        'text'  => $text,
        'sig'   => (string) $state['state'] . ':' . (string) $state['code'],
    ];
}

/**
 * News for the one notice (presentation plan 2.4, 8.3): a batch that ended,
 * or a 360 that failed, said once until closed. First what happened, then
 * what to do; never a sale. Null when there is nothing new.
 */
function optimi_360_spin_owner_news(): ?array
{
    if (optimi_360_spin_settings()['key'] === '') {
        return null;
    }
    $b = optimi_360_spin_batch();
    $c = $b !== null && $b['done_at'] > time() - 7 * DAY_IN_SECONDS ? optimi_360_spin_batch_counts($b) : null;
    if ($b !== null && $c !== null && $c['made'] + $c['failed'] > 0) {   // a batch stopped before anything came back is no news
        $text = $c['failed'] > 0
            /* translators: 1: 360s ready, 2: 360s that failed */
            ? sprintf(__('A batch is done: %1$s ready, %2$s failed. No credit was used for the ones that failed.', 'optimi-360-spin'), optimi_360_spin_number($c['made']), optimi_360_spin_number($c['failed']))
            /* translators: %s: 360s ready */
            : sprintf(_n('A batch is done: %s 360 is ready. Look at it, then show it on your store.', 'A batch is done: %s 360s are ready. Look at them, then show them on your store.', $c['made'], 'optimi-360-spin'), optimi_360_spin_number($c['made']));

        return ['level' => $c['failed'] > 0 ? 'warning' : 'success', 'text' => $text, 'sig' => 'batch:' . $b['id'], 'tab' => 'products'];
    }
    $kept = get_option(OPTIMI_360_SPIN_COUNTS_OPTION);   // the kept counts say no 360 failed: nothing to look for
    foreach (is_array($kept) && ($kept['v'] ?? 0) === 2 && (int) ($kept['failed'] ?? 0) === 0 ? [] : optimi_360_spin_products_by('failed', 5) as $id) {
        $s   = optimi_360_spin_standing((int) $id);
        $job = optimi_360_spin_job((int) $id);
        if ($s['state'] !== 'failed' || $job === null || (int) ($job['phase_since'] ?? 0) < time() - 7 * DAY_IN_SECONDS) {
            continue;
        }
        $p = wc_get_product((int) $id);

        return ['level' => 'warning', 'sig' => 'failed:' . (int) $id . ':' . (string) ($job['job_id'] ?? ''), 'tab' => 'products',
            /* translators: %s: a product's name */
            'text' => sprintf(__('The 360 for %s failed. No credit was used. The product shows what to do.', 'optimi-360-spin'), $p instanceof WC_Product ? optimi_360_spin_plain_name($p) : '')];
    }

    return null;
}

/** One notice, only when the owner has to act, never on our own page, closed per user until the situation changes. */
function optimi_360_spin_admin_notice(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($screen !== null && str_contains((string) $screen->id, OPTIMI_360_SPIN_PAGE)) {
        return;
    }
    // Where the owner works on the store: the Dashboard, Plugins and the products (presentation plan 2.4), not every screen.
    if ($screen !== null && !in_array((string) $screen->id, ['dashboard', 'plugins', 'edit-product', 'product'], true)) {
        return;
    }
    $action = optimi_360_spin_owner_action() ?? optimi_360_spin_in_admin_locale('optimi_360_spin_owner_news');
    if ($action === null && optimi_360_spin_settings()['key'] === '' && $screen !== null && $screen->id === 'plugins') {
        $action = ['level' => 'info', 'text' => '', 'sig' => 'connect', 'setup' => true];
    }
    if ($action === null || get_user_meta(get_current_user_id(), OPTIMI_360_SPIN_DISMISS_META, true) === $action['sig']) {
        return;
    }
    // In the plugin's own language switch, like the product box (CLAUDE.md 19; walk W3): the words are built inside it.
    optimi_360_spin_in_admin_locale(static function () use ($action): void {
        if (empty($action['setup']) && empty($action['tab'])) {
            $action = optimi_360_spin_owner_action() ?? $action;   // its sentence again, now in the switch's language
        }
        $page = !empty($action['tab']) ? optimi_360_spin_tab_url((string) $action['tab']) : admin_url('admin.php?page=' . OPTIMI_360_SPIN_PAGE);
        ?>
        <div class="notice notice-<?php echo esc_attr($action['level']); ?> is-dismissible optimi-360-spin-notice" data-sig="<?php echo esc_attr($action['sig']); ?>">
            <p><?php
                if (!empty($action['setup'])) {
                    /* translators: %s: the plugin's name, Optimi 360 Spin */
                    printf(esc_html__('%s is active. Nothing is sent to Optimi before you choose where your data is processed.', 'optimi-360-spin'), '<strong>Optimi 360 Spin</strong>');
                } else {
                    echo '<strong>' . esc_html__('Optimi 360 Spin:', 'optimi-360-spin') . '</strong> ' . esc_html($action['text']);
                } ?></p>
            <p>
                <?php if (!empty($action['setup'])) : ?>
                    <a class="button button-primary" href="<?php echo esc_url($page); ?>"><?php esc_html_e('Connect', 'optimi-360-spin'); ?></a>
                <?php else : ?>
                    <a class="button" href="<?php echo esc_url($page); ?>"><?php esc_html_e('Open Optimi 360 Spin', 'optimi-360-spin'); ?></a>
                <?php endif; ?>
            </p>
        </div>
        <?php
    });

    wp_enqueue_script('optimi-360-spin-notice', plugins_url('assets/notice.js', OPTIMI_360_SPIN_FILE), [], optimi_360_spin_asset_version('assets/notice.js'), true);
    wp_localize_script('optimi-360-spin-notice', 'optimi360SpinNotice', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('optimi_360_spin_dismiss'),
    ]);
}

function optimi_360_spin_dismiss_notice(): void
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(null, 403);
    }
    check_ajax_referer('optimi_360_spin_dismiss', 'nonce');
    $sig = isset($_POST['sig']) ? sanitize_text_field(wp_unslash((string) $_POST['sig'])) : '';
    update_user_meta(get_current_user_id(), OPTIMI_360_SPIN_DISMISS_META, substr($sig, 0, 100));
    wp_send_json_success();
}
