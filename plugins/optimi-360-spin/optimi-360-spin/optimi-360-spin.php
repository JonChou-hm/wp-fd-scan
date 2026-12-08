<?php
/**
 * Plugin Name:       Optimi 360 Spin
 * Plugin URI:        https://optimi.nl/360
 * Description:       Turn your front and back product photos into a 360° view shoppers can drag. No photo shoot. Processed in the EU, hosted on your own website.
 * Version:           0.5.4
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:  11.1
 * Author:            Optimi
 * Author URI:        https://optimi.nl
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       optimi-360-spin
 * Domain Path:       /languages
 *
 * The plugin header and the hooks, nothing else (how-to-build 6). Copied from
 * Optimi AI Search 1.11.1 and renamed (how-to-build 5.x: the onboarding, the
 * states, the settings and the deactivation order are copied, then nothing
 * else changes). What it does lives in includes/, one file per subject:
 *
 *   client.php     the shared Optimi client, stamped with Optimi\Optimi360Spin
 *                  (php bin/build-module.php 360-spin --client; never edited)
 *   app-client.php this app's own calls: label, spin, take, spins, accept,
 *                  cancel, report (the 360 app's contract 1.4-1.8)
 *   kses.php       the one kses list for every print of our own markup
 *   state.php      the five states, the owner notice
 *   languages.php  EN + NL, the translation group's original product
 *   admin-lang.php the per-user language switch of the plugin's screens
 *   onboarding.php the screen before a key: the data page, plans, signup, the key fold
 *   settings.php   the plugin's page, the Settings tab, Plan and credits
 *   admin-tabs.php the tabs, the status sentence on every tab, their foot
 *   guide.php      the Setup guide: seven steps
 *   placement.php  where the 360 shows (the Placement tab, the widget)
 *   look.php       how the 360 looks (the Look tab)
 *   check.php      the store check
 *   leave.php      "Before you go" on the Plugins page
 *   views.php      which photo is the front and the back: heuristics, the
 *                  labeller's suggestions, the readiness line
 *   frames.php     the frames folder and its manifest on this website
 *   jobs.php       the one poller: job states, file-by-file fetch, resume
 *   metabox.php    the product's own box: Create 360, states, the result
 *   scan.php       the readiness scan: local, free, nothing sent
 *   batch.php      bulk 360s: the confirmation card, the line, the batch
 *                  card and its opt-in email (Products tab and guide step 7)
 *   products.php   the Products tab: the table, its filters and bulk actions
 *   viewer.php     one renderer for the gallery slide, the block and the
 *                  shortcode; viewer.js / viewer.css are loaded only there
 *
 * Nothing is sent before the owner presses something that says so: Choose EU
 * or Global on the first page, a pasted key or the signup. Activation, the
 * redirect after it, opening the plugin's pages and cron send nothing before
 * that. Every request carries the site's home URL (X-Optimi-Site), which binds
 * the key to this one site.
 */

defined('ABSPATH') || exit;

use Optimi\Optimi360Spin\AppClient;
use Optimi\Optimi360Spin\Client;

define('OPTIMI_360_SPIN_VERSION', '0.5.4');
define('OPTIMI_360_SPIN_VERSION_OPTION', 'optimi_360_spin_version');
define('OPTIMI_360_SPIN_FILE', __FILE__);
define('OPTIMI_360_SPIN_DIR', plugin_dir_path(__FILE__));
define('OPTIMI_360_SPIN_SLUG', '360-spin');                    // the app on the host
define('OPTIMI_360_SPIN_MODULE', '360-spin-wordpress');        // X-Optimi-Module: <name>/<version>
define('OPTIMI_360_SPIN_BASE_URL', 'https://apps.optimi.nl');   // the host, unless OPTIMI_360_SPIN_HOST
define('OPTIMI_360_SPIN_HOST_OPTION', 'optimi_360_spin_host');
define('OPTIMI_360_SPIN_PORTAL_URL', 'https://portal.optimi.nl');
define('OPTIMI_360_SPIN_PAGE', 'optimi-360-spin');             // admin.php?page=
// Mirrors of manifest limits (apps/360-spin/manifest.php `limits`), used only
// until a `check` answer names them (check.data.limits).
define('OPTIMI_360_SPIN_FRAMES', 72);              // limits.frames
define('OPTIMI_360_SPIN_PHOTOS_MAX', 8);           // limits.photos_max
define('OPTIMI_360_SPIN_PHOTO_MIN', 800);          // limits.photo_min_short_side
define('OPTIMI_360_SPIN_PHOTO_MAX_MB', 10);        // limits.photo_max_mb
define('OPTIMI_360_SPIN_LABEL_MIN', 384);          // contract 1.4: the labeller's intermediate size
// The free credits a new store starts with, for the first page's words only. The
// number is the portal's `apps.signup_credits` for 360 (a bonus grant,
// once per website; platform-api decision 80); the `plans` answer does not
// carry it (platform-api 19.2), so it is mirrored here. Change both together.
define('OPTIMI_360_SPIN_SIGNUP_CREDITS', 3);       // apps.signup_credits

require_once OPTIMI_360_SPIN_DIR . 'includes/client.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/app-client.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/kses.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/languages.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/state.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/admin-lang.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/onboarding.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/settings.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/home.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/admin-tabs.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/guide.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/placement.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/look.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/check.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/list.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/leave.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/views.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/frames.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/jobs.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/metabox.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/scan.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/batch.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/products.php';
require_once OPTIMI_360_SPIN_DIR . 'includes/viewer.php';

// -- settings ------------------------------------------------------------------

/**
 * The stored settings, with every key present:
 *
 *   key          the license key ('' until the owner connects)
 *   note         the disclosure under the 360 on the product page,
 *                "360° view created from this product's photos" (on by default,
 *                LESSONS 2026-10-07 decision 4; set on the Look tab)
 *   credit       the opt-in line "360 by Optimi" under the 360 (off by default;
 *                presentation plan 11.2, wordpress.org guideline 10)
 *   daily_check  the store check's server part once a day (on by default;
 *                presentation plan 11.2; it sends nothing to Optimi)
 *   batch_email  one email from this website when a batch of 360s is done
 *                (off by default; presentation plan 13.2)
 *
 * Where the 360 shows and how it looks are options of their own
 * (includes/placement.php, includes/look.php).
 */
function optimi_360_spin_settings(): array
{
    $stored = get_option('optimi_360_spin_settings', []);
    $stored = is_array($stored) ? $stored : [];

    return [
        'key'  => isset($stored['key']) && is_string($stored['key']) ? $stored['key'] : '',
        'note' => !array_key_exists('note', $stored) || !empty($stored['note']),
        'credit'      => !empty($stored['credit']),
        'daily_check' => !array_key_exists('daily_check', $stored) || !empty($stored['daily_check']),
        'batch_email' => !empty($stored['batch_email']),
    ];
}

/**
 * The host the plugin talks to: https://apps.optimi.nl, unless a developer
 * defines OPTIMI_360_SPIN_HOST in wp-config.php and it passes
 * Client::base_url_allowed() (https, or http on 127.0.0.1 / localhost).
 */
function optimi_360_spin_host(): string
{
    return optimi_360_spin_host_override() ?? OPTIMI_360_SPIN_BASE_URL;
}

function optimi_360_spin_host_override(): ?string
{
    if (!defined('OPTIMI_360_SPIN_HOST')) {
        return null;
    }
    $url = rtrim(trim((string) constant('OPTIMI_360_SPIN_HOST')), '/');

    return Client::base_url_allowed($url) ? $url : null;
}

function optimi_360_spin_host_refused(): bool
{
    return defined('OPTIMI_360_SPIN_HOST') && optimi_360_spin_host_override() === null;
}

/** A new host: nothing recorded about the old one holds; the key is checked there at once. */
function optimi_360_spin_host_follow(): void
{
    $host  = optimi_360_spin_host();
    $known = (string) get_option(OPTIMI_360_SPIN_HOST_OPTION, '');
    if ($known === $host) {
        return;
    }
    update_option(OPTIMI_360_SPIN_HOST_OPTION, $host, true);
    if ($known === '' || optimi_360_spin_settings()['key'] === '' || optimi_360_spin_stopped()) {
        return;
    }
    optimi_360_spin_state_reset();
}

/** The portal's base URL: links.portal of `plans`, else a wp-config constant, else production. */
function optimi_360_spin_portal_url(?array $plans = null): string
{
    $url = defined('OPTIMI_360_SPIN_PORTAL') ? (string) constant('OPTIMI_360_SPIN_PORTAL') : OPTIMI_360_SPIN_PORTAL_URL;
    $plans ??= optimi_360_spin_plans_cached();
    if (optimi_360_spin_link_ok($plans['links']['portal'] ?? null)) {
        $url = $plans['links']['portal'];
    }

    return rtrim((string) apply_filters('optimi_360_spin_portal_url', $url), '/');
}

/** The portal's door for this app (links.app), never the page of one service (how-to-build 6). */
function optimi_360_spin_app_url(?array $plans = null): string
{
    $plans ??= optimi_360_spin_plans_cached();
    if (optimi_360_spin_link_ok($plans['links']['app'] ?? null)) {
        return $plans['links']['app'];
    }

    return optimi_360_spin_portal_url($plans);
}

function optimi_360_spin_link_ok($url): bool
{
    return is_string($url) && preg_match('#^https?://[^/\s]+#i', $url) === 1;
}

/** The version we announce. A filter, so a test can walk `module_outdated`. */
function optimi_360_spin_module_version(): string
{
    return (string) apply_filters('optimi_360_spin_module_version', OPTIMI_360_SPIN_VERSION);
}

/** Our asset's version: the plugin's, plus the file's time, so a changed file is never served from a cache. */
function optimi_360_spin_asset_version(string $file): string
{
    return OPTIMI_360_SPIN_VERSION . '.' . (is_file(OPTIMI_360_SPIN_DIR . $file) ? (int) filemtime(OPTIMI_360_SPIN_DIR . $file) : 0);
}

// -- the client ----------------------------------------------------------------

/** X-Optimi-Site: the stored home option, the same string on every request (platform-api 13). */
function optimi_360_spin_site(): string
{
    $home = (string) get_option('home');

    return (string) apply_filters('optimi_360_spin_site', $home !== '' ? $home : home_url());
}

/** The client for the stored key; null without a key or while stopped. Every call with the key goes through here. */
function optimi_360_spin_client(): ?AppClient
{
    $settings = optimi_360_spin_settings();
    if ($settings['key'] === '' || optimi_360_spin_stopped()) {
        return null;
    }

    return optimi_360_spin_client_for($settings['key']);
}

function optimi_360_spin_client_for(string $key): AppClient
{
    return new AppClient(optimi_360_spin_host(), $key, OPTIMI_360_SPIN_MODULE,
        optimi_360_spin_module_version(), 'optimi_360_spin_transport', optimi_360_spin_site());
}

/** The stop flag: set first on deactivation, so nothing sends with the key after the unbind. */
function optimi_360_spin_stopped(bool $fresh = false): bool
{
    if ($fresh) {
        // The flag is not autoloaded: only its own cache key (and the misses list) is read again, not every option.
        wp_cache_delete('optimi_360_spin_stopped', 'options');
        wp_cache_delete('notoptions', 'options');
    }

    return (string) get_option('optimi_360_spin_stopped', '') === '1';
}

/** A client with no key, for `plans` and `signup`: no Authorization, no X-Optimi-Site. */
function optimi_360_spin_keyless_client(): Client
{
    return new Client(optimi_360_spin_host(), '', OPTIMI_360_SPIN_MODULE,
        optimi_360_spin_module_version(), 'optimi_360_spin_transport');
}

/**
 * The client's transport, on WordPress's HTTP layer. Never a redirect: the
 * key must not follow one. A file download streams to $sinkPath; a resume
 * ($sinkOffset > 0, a Range request) streams into a temporary file and
 * appends it on 206, because WordPress cannot append to a file itself. A
 * 200 to a Range request is the whole file again: it replaces what was there.
 * An error answer never stays in the sink: its JSON body is read back.
 * Every answer is capped (limit_response_size): a file at the size its
 * fetcher listed for it (jobs.php sets it) plus a little, anything else at
 * OPTIMI_360_SPIN_DOWNLOAD_MAX, so no answer can fill the disk. A file cut
 * short fails its size and sha256 check and is never used.
 */
function optimi_360_spin_transport(string $method, string $url, array $headers, ?string $body, float $timeout, ?string $sinkPath, int $sinkOffset): array
{
    $args = [
        'method'      => $method,
        'headers'     => $headers,
        'timeout'     => $timeout,
        'redirection' => 0,
        'sslverify'   => true,
        'user-agent'  => OPTIMI_360_SPIN_MODULE . '/' . OPTIMI_360_SPIN_VERSION,   // never WordPress's default, which carries the home URL
    ];
    $expected = (int) ($GLOBALS['optimi_360_spin_expect'][(string) $sinkPath] ?? 0);
    // $GLOBALS['optimi_360_spin_expect'] is keyed by the sink path (jobs.php, optimi_360_spin_fetch_one()).
    $args['limit_response_size'] = $expected > 0 ? min($expected, OPTIMI_360_SPIN_FILE_BYTES_MAX) + 1024 : OPTIMI_360_SPIN_DOWNLOAD_MAX;
    if ($body !== null) {
        $args['body'] = $body;
    }
    $target = null;
    if ($sinkPath !== null) {
        $target           = $sinkOffset > 0 ? $sinkPath . '.part' : $sinkPath;
        $args['stream']   = true;
        $args['filename'] = $target;
    }

    $response = wp_remote_request($url, $args);
    if (is_wp_error($response)) {
        if ($target !== null && $target !== $sinkPath) {
            wp_delete_file($target);
        }

        return ['status' => 0, 'headers' => [], 'body' => '', 'error' => $response->get_error_message()];
    }

    $status     = (int) wp_remote_retrieve_response_code($response);
    $headersOut = wp_remote_retrieve_headers($response);
    if (is_object($headersOut) && method_exists($headersOut, 'getAll')) {
        $headersOut = $headersOut->getAll();
    }
    $bodyOut = (string) wp_remote_retrieve_body($response);

    if ($target !== null) {
        if ($status === 200 || $status === 206) {
            if ($target !== $sinkPath) {
                optimi_360_spin_sink_join($sinkPath, $target, $status === 206);
            }
        } else {
            // The JSON envelope of an error landed in the file: read it, then drop the file.
            $bodyOut = is_readable($target) ? (string) file_get_contents($target, false, null, 0, 65536) : '';
            wp_delete_file($target);
        }
    }

    return [
        'status'  => $status,
        'headers' => is_array($headersOut) ? $headersOut : [],
        'body'    => $bodyOut,
        'error'   => null,
    ];
}

/** Append (206) or replace (200) the sink with the part just fetched, then drop the part. */
function optimi_360_spin_sink_join(string $sinkPath, string $part, bool $append): void
{
    if (!$append) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- a file inside our own uploads folder.
        @rename($part, $sinkPath);

        return;
    }
    // phpcs:disable WordPress.WP.AlternativeFunctions -- streaming a part onto a file inside our own uploads folder.
    $in  = @fopen($part, 'rb');
    $out = @fopen($sinkPath, 'ab');
    if ($in !== false && $out !== false) {
        stream_copy_to_stream($in, $out);
    }
    if ($in !== false) {
        fclose($in);
    }
    if ($out !== false) {
        fclose($out);
    }
    // phpcs:enable WordPress.WP.AlternativeFunctions
    wp_delete_file($part);
}

// -- lifecycle -----------------------------------------------------------------

register_activation_hook(__FILE__, 'optimi_360_spin_activate');
add_action('admin_init', 'optimi_360_spin_activation_redirect');
add_action('admin_init', 'optimi_360_spin_privacy_content');
register_deactivation_hook(__FILE__, 'optimi_360_spin_deactivate');

/**
 * Activation: keep what a previous install left (the key, the spins on the
 * products), clear the stop flag, book again only what waits. NOTHING is sent
 * to Optimi here (wordpress.org guideline 7): the opt-in is a press - Choose
 * EU or Global on the first page, a pasted key or the signup. A reactivation
 * with a key checks the key on the next admin page,
 * through the ten-minute rule (optimi_360_spin_check_stale()).
 */
function optimi_360_spin_activate(): void
{
    add_option('optimi_360_spin_settings', ['key' => '', 'note' => true]);
    update_option(OPTIMI_360_SPIN_HOST_OPTION, optimi_360_spin_host(), true);
    delete_option('optimi_360_spin_stopped');
    // The same service keeps everything: the state is not reset here (rule of
    // 2026-10-07: a reactivation for the same service keeps data). The last
    // check's time is cleared so the next admin page asks again.
    $state = optimi_360_spin_state();
    if (is_array($state['check_result'])) {
        $state['check_result']['at'] = 0;
        optimi_360_spin_state_save($state);
    }
    optimi_360_spin_upgrade();   // an update while deactivated: the old version's choices are kept first
    // After the upgrade (its 0.3.0 step still sees a missing option): empty and autoloaded, no query per request.
    add_option(OPTIMI_360_SPIN_PLACEMENT_OPTION, ['where' => '', 'at' => 0], '', true);
    // No clock: only what already waits is booked again (deactivation cleared every schedule). On a fresh install
    // all four find nothing. Activation runs after `init`, so Action Scheduler can book.
    optimi_360_spin_daily_book();               // the daily store check, when on and a 360 is live
    optimi_360_spin_sweep_book_from_list();     // the trash list's earliest folder
    optimi_360_spin_kick();                     // an open job or a due batch
    optimi_360_spin_scan_todo_set();            // products added while the plugin was off get their verdict
    optimi_360_spin_frames_root(true);   // uploads/optimi-360-spin/ with its index.php

    if (optimi_360_spin_settings()['key'] === '') {
        set_transient('optimi_360_spin_welcome', get_current_user_id(), 60);
    }
}

/** After a single activation without a key, once, for the activating user: to the plugin's page. */
function optimi_360_spin_activation_redirect(): void
{
    $who = get_transient('optimi_360_spin_welcome');
    if ($who === false) {
        return;
    }
    delete_transient('optimi_360_spin_welcome');
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress's own marker of a bulk activation, only read.
    if ((int) $who !== get_current_user_id() || isset($_GET['activate-multi']) || is_network_admin() || wp_doing_ajax()
        || (defined('WP_CLI') && WP_CLI) || !current_user_can('manage_options') || optimi_360_spin_settings()['key'] !== '') {
        return;
    }
    wp_safe_redirect(admin_url('admin.php?page=' . OPTIMI_360_SPIN_PAGE));
    exit;
}

/** Once per version, idempotent: the stored version is written before the work. */
function optimi_360_spin_upgrade(): void
{
    $stored = (string) get_option(OPTIMI_360_SPIN_VERSION_OPTION, '');
    if ($stored !== '' && version_compare($stored, OPTIMI_360_SPIN_VERSION, '>=')) {
        return;
    }
    // Autoloaded (0.5.2): it is read on every request; the new value makes WordPress take the flag.
    update_option(OPTIMI_360_SPIN_VERSION_OPTION, OPTIMI_360_SPIN_VERSION, true);
    // 0.3.0: where the 360 shows became the owner's choice, and nothing shows until one is made. A store that
    // ran an earlier version had the gallery slide: it keeps it, so no product page changes by the update.
    if ($stored !== '' && version_compare($stored, '0.3.0', '<') && get_option(OPTIMI_360_SPIN_PLACEMENT_OPTION, null) === null) {
        update_option(OPTIMI_360_SPIN_PLACEMENT_OPTION, ['where' => 'gallery', 'at' => time()], true);
    }
    // 0.4.0: step 2 of the guide is done by the owner's press only. A store that went past it and made its first
    // 360 under 0.3.0 keeps the tick (the owner moved on with those photos); one that only had our guess does not.
    if ($stored !== '' && version_compare($stored, '0.4.0', '<')) {
        $g = get_option('optimi_360_spin_guide', []);
        $g = is_array($g) ? $g : [];
        // A 360 already live under 0.3.0 counts as photos the owner looked at (they pressed Use this 360 on them).
        $made = !empty($g['done']['spin']) || optimi_360_spin_products_by('live', 1) !== [];
        if (empty($g['confirmed']) && $made) {
            $g['confirmed'] = (int) ($g['done']['photos'] ?? time());
            update_option('optimi_360_spin_guide', $g, false);
        }
    }
    // 0.5.1: the recorded check now says whether the portal answered `data_region` at all (data_region_known). A
    // keyed store's check from before has no such flag: it is made stale, so the next admin page asks again before
    // it draws, and a service with no EU or Global choice gets the first page once (how-to-build 5.14).
    if ($stored !== '' && version_compare($stored, '0.5.1', '<')) {
        $state = optimi_360_spin_state();
        if (is_array($state['check_result'])) {
            $state['check_result']['at'] = 0;
            optimi_360_spin_state_save($state);
        }
    }
    // 0.5.2: the plugin works only when something happens. The clocks of 0.5.1 go, their leftovers with them; what
    // waits (an open job, a batch, the store check with a 360 live, the trash list) is booked again. Each step is
    // idempotent.
    if ($stored !== '' && version_compare($stored, '0.5.2', '<')) {
        wp_clear_scheduled_hook('optimi_360_spin_net');                    // the five-minute net (C4)
        wp_clear_scheduled_hook('optimi_360_spin_daily');                  // booked again below when needed (C5)
        delete_transient('optimi_360_spin_resumed');                       // the watchdog's minute (C4)
        delete_transient('optimi_360_spin_counts');                        // the two-minute counts (C2)
        delete_option('optimi_360_spin_discover_at');                      // the lost-job search (C3)
        delete_option('optimi_360_spin_open');                             // the old shared list (C3)
        delete_post_meta_by_key('_optimi_360_spin_sent');                  // the submit stamps (C3)
        add_option(OPTIMI_360_SPIN_PLACEMENT_OPTION, ['where' => '', 'at' => 0], '', true);   // no query per request
        optimi_360_spin_upgrade_open_records();                            // an open record without a poll time gets one, once (C3)
        optimi_360_spin_upgrade_marks_one();                               // the one-photo verdicts, one UPDATE (C1)
        update_option(OPTIMI_360_SPIN_SCAN_RULES_OPTION, optimi_360_spin_scan_rules_now(), false);   // no wipe (C1)
        optimi_360_spin_scan_todo_set();                                   // a product added while the plugin was off (C1)
        // The store check (only when the setting is on and a 360 is live), the sweep (only when the trash list is
        // not empty) and an open job or batch's action (C5, C4). Neither Action Scheduler nor wp_schedule_event()
        // may run before `init` (Action Scheduler's data store; the `cron_schedules` filter translates) and this
        // runs on plugins_loaded: wait for it. A closure: do_action() passes ''.
        $book = static function (): void {
            optimi_360_spin_daily_book();
            optimi_360_spin_sweep_book_from_list();
            optimi_360_spin_kick();
        };
        if (did_action('action_scheduler_init')) {
            $book();
        } else {
            add_action('action_scheduler_init', $book);
        }
    }
}

/** 0.5.2 upgrade: every job record with an open phase and no poll time gets one, due now (once; no repair net). */
function optimi_360_spin_upgrade_open_records(): void
{
    global $wpdb;
    $ids = $wpdb->get_col($wpdb->prepare(
        'SELECT j.post_id FROM %i j LEFT JOIN %i n ON n.post_id = j.post_id AND n.meta_key = %s WHERE j.meta_key = %s AND n.meta_id IS NULL',
        $wpdb->postmeta, $wpdb->postmeta, OPTIMI_360_SPIN_NEXT_META, OPTIMI_360_SPIN_JOB_META));
    foreach (is_array($ids) ? $ids : [] as $id) {
        $job = optimi_360_spin_job((int) $id);
        if ($job !== null && optimi_360_spin_phase_open((string) $job['phase'])) {
            optimi_360_spin_open_set((int) $id, time());
        }
    }
}

/** 0.5.2 upgrade: "Needs a back photo" is read from the verdict: a Not ready product with exactly one photo is marked `one`. */
function optimi_360_spin_upgrade_marks_one(): void
{
    global $wpdb;
    $wpdb->query($wpdb->prepare(
        'UPDATE %i r JOIN %i s ON s.post_id = r.post_id AND s.meta_key = %s SET r.meta_value = %s WHERE r.meta_key = %s AND r.meta_value = %s AND s.meta_value LIKE %s',
        $wpdb->postmeta, $wpdb->postmeta, OPTIMI_360_SPIN_SCAN_META, 'one', OPTIMI_360_SPIN_READY_META, 'not',
        '%' . $wpdb->esc_like('s:1:"n";i:1;') . '%'));
    if (function_exists('wp_cache_flush_group')) {
        wp_cache_flush_group('post_meta');   // else nothing: the meta cache of these rows is cold on the next request
    }
}

/**
 * Deactivation, in this order (how-to-build 5.x, ai-search 1.11.1): the
 * "Before you go" answer, the stop flag, every scheduled hook, then `unbind`
 * as the very last call with the key. Nothing is deleted: the frames, the
 * spins on the products and the key stay; the store shows its normal
 * gallery because our hooks are gone.
 */
function optimi_360_spin_deactivate(): void
{
    $leave = optimi_360_spin_leave_take();
    optimi_360_spin_stop();
    optimi_360_spin_release_site(null, $leave);
}

/** Stop every sender: the flag, the schedules, and a wait for a poller run in flight. */
function optimi_360_spin_stop(bool $unschedule = true): void
{
    update_option('optimi_360_spin_stopped', '1', false);
    if ($unschedule) {
        optimi_360_spin_unschedule_events();
    }
    optimi_360_spin_wait_for_poller();
}

/**
 * The suggested text for the store's privacy policy (Settings > Privacy):
 * what this plugin sends, to whom, where it is processed, what comes back.
 * Never by whom (how-to-build 4.5): "processed in the EU" and the purpose.
 */
function optimi_360_spin_privacy_content(): void
{
    if (!function_exists('wp_add_privacy_policy_content')) {
        return;
    }
    $text = '<p><strong>' . esc_html__('External services', 'optimi-360-spin') . '</strong></p>'
        . '<p>' . esc_html__('When you create a 360° view of a product with Optimi 360 Spin, this website sends that product\'s photos (the front and the back, sometimes the sides) and the product\'s ID to Optimi. Optimi processes them in the EU and sends back the finished 360° view, which is stored on this website. Nothing about the visitors of this website is sent: the 360° view plays from this website itself.', 'optimi-360-spin') . '</p>';
    wp_add_privacy_policy_content('Optimi 360 Spin', wp_kses_post($text));
}

add_action('plugins_loaded', 'optimi_360_spin_boot');

function optimi_360_spin_boot(): void
{
    if (!class_exists('WooCommerce')) {
        return;   // every plugin file is loaded by now: without WooCommerce nothing of ours runs (no wc_get_product())
    }
    optimi_360_spin_upgrade();   // before the hooks: the placement it may keep decides which hooks are added
    add_action('init', 'optimi_360_spin_load_textdomain', 1);
    add_filter('load_textdomain_mofile', 'optimi_360_spin_mofile', 10, 2);
    add_action('init', 'optimi_360_spin_host_follow', 21);
    optimi_360_spin_state_hooks();
    optimi_360_spin_key_hooks();
    optimi_360_spin_jobs_hooks();
    optimi_360_spin_viewer_hooks();
    optimi_360_spin_check_hooks();
    optimi_360_spin_scan_hooks();
    optimi_360_spin_batch_hooks();

    if (is_admin()) {
        optimi_360_spin_admin_lang_hooks();
        optimi_360_spin_settings_hooks();
        optimi_360_spin_onboarding_hooks();
        optimi_360_spin_list_hooks();
        optimi_360_spin_leave_hooks();
        optimi_360_spin_metabox_hooks();
        optimi_360_spin_guide_hooks();
        optimi_360_spin_look_hooks();
        optimi_360_spin_products_hooks();
    }
}

/** The bundled languages/ directory (a wp.org language pack, once there is one, wins). */
function optimi_360_spin_load_textdomain(): void
{
    // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- the bundled languages/ directory is found through this call only; a language pack still wins.
    load_plugin_textdomain('optimi-360-spin', false, dirname(plugin_basename(OPTIMI_360_SPIN_FILE)) . '/languages');
}

// WooCommerce: nothing is stored in orders (HPOS compatible); the block-based
// product editor is not supported in this version (the metabox is classic).
add_action('before_woocommerce_init', static function (): void {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('product_block_editor', __FILE__, false);
    }
});
