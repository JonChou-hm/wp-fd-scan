<?php
/**
 * The plugin's own page (one menu entry, as Optimi AI Search; presentation
 * plan 2.1 and 11): the tabs of includes/admin-tabs.php, with or without a
 * key (0.5.1: everything that runs on the store alone works without one).
 * Without a key the Home tab is the connect screen: the first page that asks
 * where the data is processed, then the onboarding screen (includes/
 * onboarding.php). Here: the key, the Settings tab and the Plan and credits
 * tab (11.1, 11.2). Settings beyond the key are listed in the app README
 * (CLAUDE.md 15) and, for the ones this version adds, in the release note for
 * Carlos: all of them are work done on the store itself, free on every plan.
 */

defined('ABSPATH') || exit;

use Optimi\Optimi360Spin\Client;

/** Uninstall deletes the frames and the product data only when this is '1' (off by default; LESSONS "Copy" 8). */
const OPTIMI_360_SPIN_DELETE_OPTION = 'optimi_360_spin_delete_on_uninstall';

function optimi_360_spin_settings_hooks(): void
{
    add_action('admin_menu', 'optimi_360_spin_admin_menu');
    add_action('admin_init', 'optimi_360_spin_register_settings');
    add_action('admin_enqueue_scripts', 'optimi_360_spin_admin_assets');
    add_action('admin_post_optimi_360_spin_action', 'optimi_360_spin_admin_action');
    add_action('wp_ajax_optimi_360_spin_credits', 'optimi_360_spin_credits_ajax');
    add_filter('plugin_action_links_' . plugin_basename(OPTIMI_360_SPIN_FILE), 'optimi_360_spin_plugin_links');
}

function optimi_360_spin_admin_menu(): void
{
    add_menu_page(
        __('Optimi 360 Spin', 'optimi-360-spin'),
        __('Optimi 360 Spin', 'optimi-360-spin'),
        'manage_options',
        OPTIMI_360_SPIN_PAGE,
        'optimi_360_spin_render_page',
        optimi_360_spin_menu_icon(),
        58
    );
}

/**
 * The menu's icon: the 360 mark (the ring with its arrow) as filled shapes in
 * an inline SVG, so WordPress's own painter colours it with the admin scheme
 * like a Dashicon (it rewrites every fill="…").
 */
function optimi_360_spin_menu_icon(): string
{
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
        . '<path fill="#a7aaad" fill-rule="evenodd" d="M12 6.5c-4.9 0-9 2.4-9 5.5s4.1 5.5 9 5.5 9-2.4 9-5.5-4.1-5.5-9-5.5zm0 2c4.1 0 7 1.9 7 3.5s-2.9 3.5-7 3.5-7-1.9-7-3.5 2.9-3.5 7-3.5z"/>'
        . '<path fill="#a7aaad" d="M16.2 9.4 19.7 12l-3.5 2.6-1.2-1.6 1.4-1-1.4-1z"/>'
        . '</svg>';

    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

function optimi_360_spin_plugin_links(array $links): array
{
    array_unshift($links, '<a href="' . esc_url(admin_url('admin.php?page=' . OPTIMI_360_SPIN_PAGE)) . '">'
        . esc_html__('Settings', 'optimi-360-spin') . '</a>');

    return $links;
}

function optimi_360_spin_register_settings(): void
{
    register_setting('optimi_360_spin', 'optimi_360_spin_settings', [
        'type'              => 'array',
        'sanitize_callback' => 'optimi_360_spin_sanitize_settings',
    ]);
}

/**
 * The key form and the settings form post to the same option. The key form
 * carries `key` (and `remove_key`); the settings form carries
 * `settings_form` with the checkboxes. A field a form does not carry keeps
 * its stored value.
 */
function optimi_360_spin_sanitize_settings($input): array
{
    $out   = optimi_360_spin_settings();
    $input = is_array($input) ? $input : [];

    $key   = isset($input['key']) && is_string($input['key']) ? trim($input['key']) : '';
    $saved = '';
    if (!empty($input['remove_key'])) {
        $out['key'] = '';
        $saved      = 'remove';
    } elseif ($key !== '') {
        if (Client::key_well_formed($key)) {
            $out['key'] = $key;
            $saved      = 'key';
        } else {
            add_settings_error('optimi_360_spin_settings', 'key', __('That doesn\'t look like an Optimi license key. Paste the whole key as the Optimi Portal showed it. Lost it? Create a new license key in the Optimi Portal.', 'optimi-360-spin'));
        }
    }

    if (array_key_exists('note', $input) && empty($input['settings_form'])) {
        // The Look tab saves the note under the 360 through update_option(): keep what it set (wporg scan W5).
        $out['note'] = !empty($input['note']);
    }
    if (!empty($input['settings_form'])) {
        $saved = 'settings';
        $out['credit']      = !empty($input['credit']);
        $out['daily_check'] = !empty($input['daily_check']);
        $out['batch_email'] = !empty($input['batch_email']);
        // The uninstall choice is an option of its own: uninstall.php reads it without the plugin.
        update_option(OPTIMI_360_SPIN_DELETE_OPTION, !empty($input['delete_on_uninstall']) ? '1' : '0', false);
    }
    if ($saved !== '' && is_user_logged_in()) {
        // options.php files its "Settings saved." under 'general', which this page never prints: our own line says it (walk W3).
        set_transient('optimi_360_spin_saved_' . get_current_user_id(), $saved, MINUTE_IN_SECONDS);
    }

    return $out;
}

/** "Saved." once after a save on this page, with what the save did; nothing when the save was refused. */
function optimi_360_spin_render_saved_once(array $state): void
{
    $key   = 'optimi_360_spin_saved_' . get_current_user_id();
    $saved = get_transient($key);
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: WordPress's own flag after options.php.
    if (!is_string($saved) || empty($_GET['settings-updated'])) {
        return;
    }
    delete_transient($key);
    if (get_settings_errors('optimi_360_spin_settings') !== []) {
        return;   // the refusal says what went wrong
    }
    $tone = '';
    if ($saved === 'remove' && is_array($state['release'])) {
        return;   // the release line says it, with what the unbind answered (gate 0.4.2, WRONG 3)
    }
    if ($saved === 'remove') {
        $text = __('The license key is removed. This website is disconnected from Optimi. Your 360s keep showing.', 'optimi-360-spin');
    } elseif ($saved === 'key') {
        $result = is_array($state['check_result']) ? $state['check_result'] : null;
        if ($result !== null && $result['ok']) {
            $text = __('Saved. The license key works.', 'optimi-360-spin');
        } else {
            $tone = ' optimi-tone-bad';
            $text = __('Saved.', 'optimi-360-spin') . ' ' . optimi_360_spin_state_explanation((string) $state['state'], $state['code'], $state['site']);
        }
    } else {
        $text = __('Saved.', 'optimi-360-spin');
    }
    echo '<p class="optimi-strip' . esc_attr($tone) . '" role="status">' . esc_html($text) . '</p>';
}

/**
 * A key saved, changed or removed. A removed key: the poller stops, the site
 * is released with that key as the last call made with it. A new key: the
 * state is reset and `check` runs at once. What the products hold (views,
 * spins, frames) is never touched: it belongs to the service, and the same
 * service with a new key keeps all of it (rule of 2026-10-07).
 */
function optimi_360_spin_settings_updated($old, $new): void
{
    $old    = is_array($old) ? $old : [];
    $new    = is_array($new) ? $new : [];
    if (!empty($old['daily_check']) !== !empty($new['daily_check'])) {
        optimi_360_spin_daily_book(!empty($new['daily_check']));   // the store check's event follows the setting
    }
    $oldKey = is_string($old['key'] ?? null) ? $old['key'] : '';
    $newKey = is_string($new['key'] ?? null) ? $new['key'] : '';
    if ($oldKey === $newKey) {
        return;
    }
    if ($oldKey !== '' && $newKey === '') {
        // First, before the state is reset: keep the EU or Global choice the service held, so the next screen
        // does not ask again what this website already chose (as AI Product Reviews). A next service that holds
        // a region drops this copy; one that holds none receives it (optimi_360_spin_data_region_follow()).
        $checked = optimi_360_spin_data_region_checked();
        if (optimi_360_spin_data_region_stored() === null && $checked['value'] !== null) {
            update_option(OPTIMI_360_SPIN_DATA_REGION_OPTION, $checked['value'], false);
            delete_option(OPTIMI_360_SPIN_DATA_REGION_SENT);
        }
        optimi_360_spin_stop(false);
        optimi_360_spin_release_site($oldKey, [], 'removed');
        delete_option('optimi_360_spin_stopped');
        optimi_360_spin_state_reset();
        return;
    }
    optimi_360_spin_state_reset();
    optimi_360_spin_run_check();
    optimi_360_spin_kick();   // jobs that waited for a working key continue
}

/** A key saved by any door (the page, the signup, WP-CLI): registered outside is_admin(). */
function optimi_360_spin_key_hooks(): void
{
    add_action('update_option_optimi_360_spin_settings', 'optimi_360_spin_settings_updated', 10, 2);
    add_action('add_option_optimi_360_spin_settings', static function ($name, $value): void {
        optimi_360_spin_settings_updated([], $value);
    }, 10, 2);
}

/** `check`, and the state it leaves. Every check declares where this site's photos live (platform-api 13.1). */
function optimi_360_spin_run_check(): ?array
{
    $client = optimi_360_spin_client();
    if ($client === null) {
        return null;
    }
    $answer = $client->check_with(OPTIMI_360_SPIN_SLUG, optimi_360_spin_origins());
    optimi_360_spin_record_check($answer);
    if ($answer['ok']) {
        // The manual door (how-to-build 5.14): a choice answered drops the kept one; none answered posts it.
        optimi_360_spin_data_region_follow($answer);
    }
    // Local: credits that came back let a waiting batch continue; a job that waited for a working key moves again.
    optimi_360_spin_kick();

    return $answer;
}

/**
 * The hosts this site's photos may be fetched from (platform-api 13.1): the
 * site's own host and the host of the uploads URL, which an offload or CDN
 * plugin points elsewhere. Bare lower-case hostnames, without duplicates;
 * never a scheme, a port or a path. Our server fetches a photo only from a
 * host on this list, so a product photo on a host not declared here fails
 * with `fetch_refused` (metabox.php, the failed state).
 */
function optimi_360_spin_origins(): array
{
    $hosts = [];
    foreach ([optimi_360_spin_site(), (string) (wp_upload_dir(null, false)['baseurl'] ?? '')] as $url) {
        $host = $url === '' ? false : wp_parse_url($url, PHP_URL_HOST);
        if (is_string($host) && $host !== '') {
            $hosts[strtolower($host)] = true;
        }
    }

    return array_keys($hosts);
}

/** The check again when the page opens and the last one is older than ten minutes ($max: a shorter window, in seconds). */
function optimi_360_spin_refresh_check(int $max = 600): void
{
    if (optimi_360_spin_settings()['key'] !== '' && !optimi_360_spin_stopped() && optimi_360_spin_check_stale($max)) {
        optimi_360_spin_run_check();
    }
}

/** The Plan tab's credits, read again (at most every 30 s) when the owner comes back after pressing Buy credits; the page reloads on a change. */
function optimi_360_spin_credits_ajax(): void
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(null, 403);
    }
    check_ajax_referer('optimi_360_spin_credits', 'nonce');
    optimi_360_spin_refresh_check(30);   // posted once per return after Buy credits (assets/admin.js credits()), never on a timer
    wp_send_json_success(['credits' => optimi_360_spin_credits_left()['credits']]);
}

/** "Check connection" and "Save now". */
function optimi_360_spin_admin_action(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Only an administrator can do this.', 'optimi-360-spin'));
    }
    check_admin_referer('optimi_360_spin_action');
    $do   = isset($_POST['do']) ? sanitize_key(wp_unslash($_POST['do'])) : '';
    $back = isset($_POST['back']) ? sanitize_key(wp_unslash($_POST['back'])) : '';
    if ($do === 'check') {
        optimi_360_spin_run_check();
    } elseif ($do === 'poll') {
        optimi_360_spin_poll(20);
    }
    // Back to the tab the button sits on: Check connection on Plan and credits, Save now where it was pressed.
    $tab = $do === 'check' ? 'plan' : (in_array($back, OPTIMI_360_SPIN_TABS, true) ? $back : 'home');
    wp_safe_redirect(optimi_360_spin_tab_url($tab, ['done' => $do]) . ($do === 'check' ? '#optimi-connection' : ''));
    exit;
}

/** OPTIMI_360_SPIN_HOST is defined but not allowed: said on the plugin's own page (every tab) until it is fixed. */
function optimi_360_spin_host_notice(): void
{
    if (!current_user_can('manage_options') || !optimi_360_spin_host_refused()) {
        return;
    }
    printf(
        '<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
        esc_html__('Optimi 360 Spin:', 'optimi-360-spin'),
        esc_html(sprintf(
            /* translators: 1: the constant's name, 2: the default host */
            __('%1$s in wp-config.php isn\'t used. A host must start with https://, or with http:// for 127.0.0.1 or localhost. The plugin talks to %2$s instead.', 'optimi-360-spin'),
            'OPTIMI_360_SPIN_HOST',
            OPTIMI_360_SPIN_BASE_URL
        ))
    );
}

function optimi_360_spin_admin_assets(string $hook): void
{
    if ($hook !== 'toplevel_page_' . OPTIMI_360_SPIN_PAGE) {
        return;
    }
    wp_enqueue_style('optimi-360-spin-admin', plugins_url('assets/admin.css', OPTIMI_360_SPIN_FILE), [], optimi_360_spin_asset_version('assets/admin.css'));
    wp_enqueue_script('optimi-360-spin-admin', plugins_url('assets/admin.js', OPTIMI_360_SPIN_FILE), [], optimi_360_spin_asset_version('assets/admin.js'), true);
    wp_localize_script('optimi-360-spin-admin', 'optimi360SpinAdmin', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'failed'  => __('Optimi couldn\'t answer just now. Nothing was used. Try again in a few minutes.', 'optimi-360-spin'),
        'guard'   => __('Hard to see on these buttons.', 'optimi-360-spin'),
        'checkFailed' => __('The browser part of the check couldn\'t run. The rows above are from your website.', 'optimi-360-spin'),
        'elapsed' => [
            /* translators: 1: minutes, 2: seconds, as in "3 min 10" */
            'min' => __('%1$s min %2$s', 'optimi-360-spin'),
            /* translators: %s: seconds */
            'sec' => __('%s s', 'optimi-360-spin'),
        ],
    ]);
    // The first screen's sample 360, the guide's proof and the Look preview are the shop's own viewer.
    optimi_360_spin_viewer_enqueue();
}

/// -- the page --------------------------------------------------------------------

/**
 * The page: the title with the language switch and "An Optimi app" (D1),
 * then the home with its tabs (includes/admin-tabs.php), with or without a
 * key; without one the Home tab is the connect screen. A key whose service
 * has no EU or Global choice yet gets the first page once instead of the
 * tabs (how-to-build 5.14 "Who sees it"). The pieces of the Spins &
 * connection and Settings tabs are below, as they were, reshaped to the
 * Wave 2 mockup.
 */
function optimi_360_spin_render_page(): void
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $settings = optimi_360_spin_settings();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, a word from a fixed list.
    $done = isset($_GET['done']) ? sanitize_key(wp_unslash($_GET['done'])) : '';
    optimi_360_spin_refresh_check();
    $state = optimi_360_spin_state();
    ?>
    <div class="wrap optimi-360-spin">
        <div class="optimi-head">
            <h1><?php esc_html_e('Optimi 360 Spin', 'optimi-360-spin'); ?></h1>
            <?php optimi_360_spin_render_lang_switch(); ?>
        </div>
        <p class="optimi-app-line"><?php esc_html_e('An Optimi app', 'optimi-360-spin'); ?></p>
        <?php settings_errors('optimi_360_spin_settings'); ?>
        <?php optimi_360_spin_host_notice(); ?>
        <?php optimi_360_spin_render_data_flash(optimi_360_spin_data_region_flash_take()); ?>
        <?php optimi_360_spin_render_saved_once($state); ?>
        <?php optimi_360_spin_render_release_once($state); ?>
        <?php
        if ($settings['key'] !== '' && optimi_360_spin_data_page_due()) {
            optimi_360_spin_render_data_page();   // once, instead of the tabs: a key whose service has no choice yet
        } else {
            optimi_360_spin_render_home($state, $done, $settings);   // with or without a key (0.5.1)
        }
        ?>
    </div>
    <?php
}

/** What the last `unbind` answered, once, with why the key went: removed, deactivated or revoked (gate 0.4.2, WRONG 3). */
function optimi_360_spin_render_release_once(array $state): void
{
    $release = $state['release'];
    if (!is_array($release)) {
        return;
    }
    $state['release'] = null;
    optimi_360_spin_state_save($state);
    $why = ($release['code'] ?? null) === 'key_revoked' ? 'revoked' : (string) ($release['why'] ?? 'deactivated');
    if ($why === 'revoked') {
        echo '<p class="optimi-strip optimi-tone-warn">' . esc_html(optimi_360_spin_state_explanation(Client::STATE_KEY_REFUSED, 'key_revoked')) . '</p>';
    } elseif ($why === 'removed') {
        echo $release['ok']
            ? '<p class="optimi-strip">' . esc_html__('You removed the license key. Paste it, or a new one, to connect again.', 'optimi-360-spin') . '</p>'
            : '<p class="optimi-strip optimi-tone-warn">' . esc_html__('You removed the license key, but Optimi couldn\'t disconnect this website from it. You can disconnect it on the Connection tab of your service in the Optimi Portal.', 'optimi-360-spin') . '</p>';
    } elseif ($release['ok']) {
        echo '<p class="optimi-strip">' . esc_html__('When the plugin was deactivated, this website was disconnected from its license key.', 'optimi-360-spin') . '</p>';
    } else {
        echo '<p class="optimi-strip optimi-tone-warn">' . esc_html__('When the plugin was deactivated, Optimi couldn\'t disconnect this website from its license key. You can disconnect it on the Connection tab of your service in the Optimi Portal.', 'optimi-360-spin') . '</p>';
    }
}

/**
 * Plan and credits (presentation plan 11.1): the credits meter - what one
 * credit buys, how many are left, how many of them are included until when
 * (balance.included_left, platform-api decision 80) - the credits as the Optimi
 * Portal names them, the plan, the connection, and Troubleshooting, the one
 * place a code may show. No amount of money is printed here: the packs are
 * named as the portal names them and bought in the portal.
 */
function optimi_360_spin_render_plan(array $state, bool $justChecked): void
{
    if (optimi_360_spin_settings()['key'] === '') {
        // No key (0.5.1): nothing is asked of Optimi here - no packs, no connection card. The store check runs on
        // the store alone and stays.
        ?>
        <div class="optimi-card">
            <h2><?php esc_html_e('Your credits', 'optimi-360-spin'); ?></h2>
            <p class="optimi-under"><?php esc_html_e('Connect Optimi 360 Spin to see your credits.', 'optimi-360-spin'); ?></p>
            <p class="optimi-button-row"><a class="button button-primary" href="<?php echo esc_url(optimi_360_spin_tab_url('home')); ?>"><?php esc_html_e('Connect', 'optimi-360-spin'); ?></a></p>
        </div>
        <div class="optimi-card">
            <h2><?php esc_html_e('Check my store', 'optimi-360-spin'); ?></h2>
            <p class="optimi-under"><?php esc_html_e('Whether the 360 shows on your product pages, its frames load, and nothing of your theme or your plugins gets in the way.', 'optimi-360-spin'); ?></p>
            <?php optimi_360_spin_render_store_check('plan'); ?>
        </div>
        <?php
        optimi_360_spin_render_troubleshooting($state);
        return;
    }
    $check   = is_array($state['check']) ? $state['check'] : null;
    $left    = optimi_360_spin_credits_left();
    $takes   = $check['takes'] ?? ['per_spin' => 3, 'take_days' => 14];
    $plans   = optimi_360_spin_plans_for_links();
    $portal  = optimi_360_spin_app_url($plans);
    $expires = is_string($check['balance']['credits_expire_soonest'] ?? null) ? (string) $check['balance']['credits_expire_soonest'] : '';
    ?>
    <div class="optimi-card">
        <h2><?php esc_html_e('Your credits', 'optimi-360-spin'); ?></h2>
        <?php if ($check === null || $left['credits'] === null) : ?>
            <p class="optimi-under"><?php esc_html_e('Not known right now. Press Check connection below.', 'optimi-360-spin'); ?></p>
        <?php else : $have = (int) $left['credits']; ?>
            <p class="optimi-meter"><span class="optimi-meter-n"><?php echo esc_html(optimi_360_spin_number($have)); ?></span>
                <span><?php echo esc_html(_n('credit left', 'credits left', $have, 'optimi-360-spin')); ?></span></p>
            <ul class="optimi-plain">
                <li><?php esc_html_e('One credit makes the 360 of one product.', 'optimi-360-spin'); ?></li>
                <?php if ($left['included'] > 0 && $left['included_end'] !== null) : ?>
                    <li><?php
                        /* translators: 1: credits the owner has, 2: of those, the credits included with the plan, 3: the day they expire */
                        echo esc_html(optimi_360_spin_sprintf(_n('%1$s credit, of which %2$s included until %3$s.', '%1$s credits, of which %2$s included until %3$s.', $have, 'optimi-360-spin'), optimi_360_spin_number($have), optimi_360_spin_number($left['included']), optimi_360_spin_owner_date($left['included_end']))); ?></li>
                <?php endif; ?>
                <li><?php
                    /* translators: 1: extra takes per spin, "3", 2: days, "14" */
                    echo esc_html(sprintf(__('Each 360 comes with up to %1$s extra takes, for %2$s days after it is first made. An extra take uses no credit.', 'optimi-360-spin'), optimi_360_spin_number((int) $takes['per_spin']), optimi_360_spin_number((int) $takes['take_days']))); ?></li>
                <li><?php esc_html_e('A 360 that fails, or that our check rejects, uses no credit.', 'optimi-360-spin'); ?></li>
                <?php if ($expires !== '') : ?>
                    <li><?php
                        /* translators: %s: a date */
                        echo esc_html(optimi_360_spin_sprintf(__('Some of your credits expire on %s.', 'optimi-360-spin'), optimi_360_spin_owner_date($expires))); ?></li>
                <?php endif; ?>
            </ul>
        <?php endif; ?>
        <?php
        // The credits the portal sells, as it names them ("10 spins"); no price in the plugin (Sasan, 2026-10-27).
        $packs = [];
        foreach (is_array($plans['packs'] ?? null) ? $plans['packs'] : [] as $pack) {
            if (is_array($pack) && isset($pack['name'])) {
                $packs[] = optimi_360_spin_pack_name($pack);
            }
        }
        ?>
        <div class="optimi-button-row" style="margin-top:12px">
            <?php
            // The one primary of this tab is Check connection, unless the spins are fewer than the products ready (2.2).
            $short = $left['credits'] !== null && (int) $left['credits'] < max(1, optimi_360_spin_counts()['ready']);
            ?>
            <a class="button<?php echo $short ? ' button-primary' : ''; ?>" href="<?php echo esc_url($portal); ?>" target="_blank" rel="noopener" data-optimi-buy="1"><?php esc_html_e('Buy credits in the Optimi Portal', 'optimi-360-spin'); ?><span class="optimi-sr"> <?php esc_html_e('(opens in a new tab)', 'optimi-360-spin'); ?></span></a>
            <?php if ($packs !== []) : ?>
                <span class="optimi-under"><?php
                    /* translators: %s: the credits the portal sells, as it names them: "10 credits, 40 credits" */
                    echo esc_html(sprintf(__('Available in the Optimi Portal: %s.', 'optimi-360-spin'), implode(', ', $packs))); ?></span>
            <?php endif; ?>
        </div>
        <p class="optimi-under" style="margin-top:8px"<?php
            // After Buy credits and the return to this tab, the credits are read once (assets/admin.js credits()).
            if ($left['credits'] !== null) {
                echo ' data-optimi-credits="' . (int) $left['credits'] . '" data-nonce="' . esc_attr(wp_create_nonce('optimi_360_spin_credits')) . '"';
            }
            ?>><?php esc_html_e('Checkout is in the Optimi Portal.', 'optimi-360-spin'); ?></p>
    </div>
    <?php $plan = is_array($check['plan'] ?? null) ? $check['plan'] : null; if ($plan !== null && is_string($plan['name'] ?? null)) : ?>
        <div class="optimi-card">
            <h2><?php esc_html_e('Your plan', 'optimi-360-spin'); ?></h2>
            <p><?php
                /* translators: %s: the plan's name, as the Optimi Portal names it */
                echo esc_html(sprintf(__('%s plan.', 'optimi-360-spin'), (string) $plan['name']));
                if (!empty($plan['trial']) && is_string($plan['trial_until'] ?? null)) {
                    /* translators: %s: a date */
                    echo ' ' . esc_html(optimi_360_spin_sprintf(__('Your trial runs through %s.', 'optimi-360-spin'), optimi_360_spin_owner_date((string) $plan['trial_until'])));
                } ?></p>
            <p class="optimi-under"><a href="<?php echo esc_url($portal); ?>" target="_blank" rel="noopener"><?php esc_html_e('Manage your plan in the Optimi Portal', 'optimi-360-spin'); ?><span class="optimi-sr"> <?php esc_html_e('(opens in a new tab)', 'optimi-360-spin'); ?></span></a></p>
        </div>
    <?php endif; ?>
    <div class="optimi-card">
        <h2><?php esc_html_e('Check my store', 'optimi-360-spin'); ?></h2>
        <p class="optimi-under"><?php esc_html_e('Whether the 360 shows on your product pages, its frames load, and nothing of your theme or your plugins gets in the way.', 'optimi-360-spin'); ?></p>
        <?php optimi_360_spin_render_store_check('plan'); ?>
    </div>
    <?php optimi_360_spin_render_connection($state, $justChecked); ?>
    <?php optimi_360_spin_render_troubleshooting($state); ?>
    <?php
}

/** Troubleshooting, folded: the last answers' codes, the poller's last run, the store check. The only place a code shows (2.5). */
function optimi_360_spin_render_troubleshooting(array $state): void
{
    $result  = is_array($state['check_result']) ? $state['check_result'] : null;
    $lastRun = (int) get_option('optimi_360_spin_poll_at', 0);
    $check   = optimi_360_spin_store_check_last();
    ?>
    <div class="optimi-card">
        <details class="optimi-fold">
            <summary><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg><span><?php esc_html_e('Troubleshooting', 'optimi-360-spin'); ?></span></summary>
            <div class="optimi-fold-body">
                <dl class="optimi-facts">
                    <dt><?php esc_html_e('State', 'optimi-360-spin'); ?></dt><dd><code class="optimi-code"><?php echo esc_html((string) $state['state']); ?></code></dd>
                    <dt><?php esc_html_e('Last code', 'optimi-360-spin'); ?></dt><dd><code class="optimi-code"><?php echo esc_html((string) ($state['code'] ?? '-')); ?></code></dd>
                    <?php if ($result !== null && (int) $result['at'] > 0) : ?>
                        <dt><?php esc_html_e('Last connection check', 'optimi-360-spin'); ?></dt><dd><?php echo esc_html(optimi_360_spin_owner_date((int) $result['at'], true) . ' · ' . ($result['ok'] ? 'ok' : (string) $result['code'])); ?></dd>
                    <?php endif; ?>
                    <dt><?php esc_html_e('Finished 360s last saved', 'optimi-360-spin'); ?></dt><dd><?php echo esc_html($lastRun > 0 ? optimi_360_spin_owner_date($lastRun, true) : '-'); ?></dd>
                    <dt><?php esc_html_e('360s in progress', 'optimi-360-spin'); ?></dt><dd><?php echo esc_html(optimi_360_spin_number(count(optimi_360_spin_open_jobs()))); ?></dd>
                    <dt><?php esc_html_e('Placement', 'optimi-360-spin'); ?></dt><dd><code class="optimi-code"><?php echo esc_html(optimi_360_spin_placement() !== '' ? optimi_360_spin_placement() : '-'); ?></code></dd>
                    <?php if ($check !== null) : ?>
                        <dt><?php esc_html_e('Store check', 'optimi-360-spin'); ?></dt><dd><?php
                            $raw = [];
                            foreach ($check['rows'] as $id => $row) {
                                $raw[] = $id . ':' . $row['tone'];
                            }
                            echo esc_html(optimi_360_spin_owner_date((int) $check['at'], true) . ' (' . $check['by'] . ') ' . implode(' ', $raw)); ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </details>
    </div>
    <?php
}

/** The connection: the facts, Check connection, the key fold, the details fold. */
function optimi_360_spin_render_connection(array $state, bool $justChecked): void
{
    $check  = is_array($state['check']) ? $state['check'] : null;
    $result = is_array($state['check_result']) ? $state['check_result'] : null;
    ?>
    <div class="optimi-card" id="optimi-connection">
        <h2><?php esc_html_e('Connection', 'optimi-360-spin'); ?></h2>
        <?php if ($justChecked && $result !== null) : ?>
            <p class="optimi-strip<?php echo $result['ok'] ? '' : ' optimi-tone-bad'; ?>" role="status"><?php
                echo esc_html($result['ok'] ? __('Connected. The license key works.', 'optimi-360-spin')
                    : optimi_360_spin_state_explanation((string) $result['state'], $result['code'], $state['site'])); ?></p>
        <?php endif; ?>
        <dl class="optimi-facts">
            <?php if (is_string($check['site'] ?? null) && $check['site'] !== '') : ?>
                <dt><?php esc_html_e('Website', 'optimi-360-spin'); ?></dt><dd><?php echo esc_html($check['site']); ?></dd>
            <?php endif; ?>
            <dt><?php esc_html_e('Your photos', 'optimi-360-spin'); ?></dt>
            <dd><?php
                // Only what the app's code guarantees (apps/360-spin: lib/photos.php never stores a photo; every end of
                // a job deletes it from the worker), never by whom (CLAUDE.md 18, how-to-build 4.5; sprint copy 3).
                esc_html_e('Processed in the EU. Your photos are deleted from our side as soon as the work on them is done. The finished 360 is deleted 14 days after your website collects it.', 'optimi-360-spin'); ?></dd>
            <?php if ($result !== null && (int) $result['at'] > 0) : ?>
                <dt><?php esc_html_e('Last checked', 'optimi-360-spin'); ?></dt><dd><?php echo esc_html(optimi_360_spin_owner_date((int) $result['at'], true)); ?></dd>
            <?php endif; ?>
        </dl>
        <?php optimi_360_spin_render_data_line(optimi_360_spin_app_url()); // what `check` answers, and the door to change it (how-to-build 5.14) ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="optimi-button-row" style="margin-top:12px">
            <?php wp_nonce_field('optimi_360_spin_action'); ?>
            <input type="hidden" name="action" value="optimi_360_spin_action">
            <button type="submit" class="button button-primary" name="do" value="check"><?php esc_html_e('Check connection', 'optimi-360-spin'); ?></button>
        </form>
        <details class="optimi-fold">
            <summary><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg><span><?php esc_html_e('License key', 'optimi-360-spin'); ?></span></summary>
            <div class="optimi-fold-body"><?php optimi_360_spin_render_settings_form(false, '', 'plan'); ?></div>
        </details>
        <details class="optimi-fold">
            <summary><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg><span><?php esc_html_e('Details', 'optimi-360-spin'); ?></span></summary>
            <div class="optimi-fold-body">
                <dl class="optimi-facts">
                    <?php
                    // For an admin who looks for them, never as the page's first line (sprint copy 6).
                    $nickname = is_string($check['nickname'] ?? null) ? $check['nickname'] : '';
                    if ($nickname !== '') : ?>
                        <dt><?php esc_html_e('Service', 'optimi-360-spin'); ?></dt><dd><?php echo esc_html($nickname); ?></dd>
                    <?php endif; ?>
                    <dt><?php esc_html_e('Plugin', 'optimi-360-spin'); ?></dt><dd><?php echo esc_html('Optimi 360 Spin ' . OPTIMI_360_SPIN_VERSION); ?></dd>
                    <?php if (optimi_360_spin_host_override() !== null) : ?>
                        <dt><?php esc_html_e('Host', 'optimi-360-spin'); ?></dt><dd><?php
                            /* translators: %s: the host the plugin talks to */
                            printf(esc_html__('%s (set in wp-config.php)', 'optimi-360-spin'), esc_html(optimi_360_spin_host())); ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </details>
    </div>
    <?php
}

/**
 * The key form, also used by the first screen. $label: the
 * button's word, "Save license key" unless the screen says "Connect"; $tab:
 * the tab to land on after the save. A key that is stored is never printed:
 * the field stays empty and says one is saved.
 */
function optimi_360_spin_render_settings_form(bool $primary = true, string $label = '', string $tab = ''): void
{
    $hasKey = optimi_360_spin_settings()['key'] !== '';
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>" class="optimi-key-form">
        <?php settings_fields('optimi_360_spin'); ?>
        <?php if ($tab !== '') : ?>
            <input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr(optimi_360_spin_tab_url($tab)); ?>">
        <?php endif; ?>
        <label for="optimi-360-spin-key"><?php esc_html_e('License key', 'optimi-360-spin'); ?></label>
        <div class="optimi-key-row">
            <input type="password" id="optimi-360-spin-key" name="optimi_360_spin_settings[key]" autocomplete="off" spellcheck="false"
                   placeholder="<?php echo esc_attr($hasKey ? __('A license key is saved. Paste a new one to replace it.', 'optimi-360-spin') : 'k360-spin_…'); ?>">
            <?php $word = $label !== '' ? $label : __('Save license key', 'optimi-360-spin'); // With "Remove" ticked the button says so (assets/admin.js; walk W3). ?>
            <button type="submit" class="button<?php echo $primary ? ' button-primary' : ''; ?>" data-optimi-label="<?php echo esc_attr($word); ?>"
                    data-optimi-remove-label="<?php esc_attr_e('Remove license key', 'optimi-360-spin'); ?>"><?php echo esc_html($word); ?></button>
        </div>
        <?php if ($hasKey) : ?>
            <?php // Removing the key disconnects the website: said under the box, and asked once more on submit (assets/admin.js; walk W3). ?>
            <label class="optimi-key-remove"><input type="checkbox" name="optimi_360_spin_settings[remove_key]" value="1" aria-describedby="optimi-360-spin-remove-help"
                data-optimi-confirm="<?php esc_attr_e('Remove the license key and disconnect this website from Optimi?', 'optimi-360-spin'); ?>"> <?php esc_html_e('Remove the saved license key', 'optimi-360-spin'); ?></label>
            <p class="optimi-help" id="optimi-360-spin-remove-help"><?php esc_html_e('This disconnects this website from Optimi. Your 360s keep showing; you can\'t create new ones until you connect again.', 'optimi-360-spin'); ?></p>
        <?php endif; ?>
    </form>
    <?php
}

/**
 * The Settings tab (presentation plan 11.2): the few things the owner
 * decides, all done by the plugin on the store, free on every plan. What
 * shows where and how it looks are the Placement and Look tabs.
 */
function optimi_360_spin_render_settings_section(array $settings): void
{
    $delete = (string) get_option(OPTIMI_360_SPIN_DELETE_OPTION, '0') === '1';
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('options.php')); ?>">
        <?php settings_fields('optimi_360_spin'); ?>
        <input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr(optimi_360_spin_tab_url('settings')); ?>">
        <input type="hidden" name="optimi_360_spin_settings[settings_form]" value="1">
        <div class="optimi-card">
            <h2><?php esc_html_e('On your product page', 'optimi-360-spin'); ?></h2>
            <label class="optimi-check"><input type="checkbox" name="optimi_360_spin_settings[credit]" value="1" <?php checked($settings['credit']); ?>>
                <span><?php
                    printf(
                        /* translators: %s: the line shoppers read under the 360 */
                        esc_html__('Show "%s" under the 360', 'optimi-360-spin'),
                        /* translators: the opt-in line under the 360° view on the product page, read by shoppers */
                        esc_html__('360 by Optimi', 'optimi-360-spin')
                    ); ?>
                    <span class="optimi-help"><?php esc_html_e('A small line of text under the 360, without a link. Off unless you want it.', 'optimi-360-spin'); ?></span></span></label>
            <p class="optimi-under"><?php
                /* translators: 1: a link to the Placement tab, 2: a link to the Look tab */
                printf(esc_html__('Where the 360 shows is on the %1$s tab; its colors, size and the note under it are on the %2$s tab.', 'optimi-360-spin'),
                    '<a href="' . esc_url(optimi_360_spin_tab_url('placement')) . '">' . esc_html__('Placement', 'optimi-360-spin') . '</a>',
                    '<a href="' . esc_url(optimi_360_spin_tab_url('look')) . '">' . esc_html__('Look', 'optimi-360-spin') . '</a>'); ?></p>
        </div>
        <div class="optimi-card">
            <h2><?php esc_html_e('The store check', 'optimi-360-spin'); ?></h2>
            <label class="optimi-check"><input type="checkbox" name="optimi_360_spin_settings[daily_check]" value="1" <?php checked($settings['daily_check']); ?>>
                <span><?php esc_html_e('Run the store check once a day', 'optimi-360-spin'); ?>
                    <span class="optimi-help"><?php esc_html_e('Runs on your own website and sends nothing to Optimi. You see the result on the Plan and credits tab, and in the line under the tabs when something doesn\'t work.', 'optimi-360-spin'); ?></span></span></label>
        </div>
        <div class="optimi-card">
            <h2><?php esc_html_e('When a batch is done', 'optimi-360-spin'); ?></h2>
            <label class="optimi-check"><input type="checkbox" name="optimi_360_spin_settings[batch_email]" value="1" <?php checked($settings['batch_email']); ?>>
                <span><?php esc_html_e('Email me when a batch of 360s is done', 'optimi-360-spin'); ?>
                    <span class="optimi-help"><?php esc_html_e('One email per batch, to the person who started it, sent by your own website. It says how many are ready and how many failed, with a link to the Products tab. Off unless you want it.', 'optimi-360-spin'); ?></span></span></label>
        </div>
        <div class="optimi-card">
            <h2><?php esc_html_e('When you delete the plugin', 'optimi-360-spin'); ?></h2>
            <label class="optimi-check"><input type="checkbox" name="optimi_360_spin_settings[delete_on_uninstall]" value="1" <?php checked($delete); ?>>
                <span><?php esc_html_e('Delete all Optimi 360 Spin data when I delete the plugin', 'optimi-360-spin'); ?>
                    <span class="optimi-help"><?php esc_html_e('Off: deleting the plugin keeps your 360s and the photo choices on your products, so a reinstall shows them again. Your product photos are never deleted.', 'optimi-360-spin'); ?></span></span></label>
        </div>
        <div class="optimi-button-row"><button type="submit" class="button button-primary"><?php esc_html_e('Save', 'optimi-360-spin'); ?></button></div>
    </form>
    <?php
}
