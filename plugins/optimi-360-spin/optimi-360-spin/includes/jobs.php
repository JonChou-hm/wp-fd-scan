<?php
/**
 * The one poller (presentation plan 6 and 8; contract 1.9-1.11; CLAUDE.md
 * 15: polling only, results fetched file by file with resume).
 *
 * Every job of a product lives in one product meta, `_optimi_360_spin_job`,
 * written BEFORE the call that makes it (its request_id is made once per
 * press, so a retry after a crash or a 503 is the same request and the app
 * makes one job, holds once). Its `phase`:
 *
 *   submitting  the submit has not been answered yet (503, 429, no answer):
 *               sent again with the same request_id at next_poll_at
 *   queued      jobs/status says queued      -> "Queued", "Waiting for Optimi" after 5 min
 *   running     jobs/status says running     -> "Creating", "Taking longer than usual" after 4 min
 *   fetching    done; spin.json and the 72 frames come one file per request
 *               into <folder>.partial/, each checked by size and sha256
 *                                            -> "Saving to your store"
 *   ready       every file there, the folder renamed, a result to look at
 *   failed      failed, or our quality check rejected it: nothing was used
 *   needs_spin  a take with a changed photo that looks like another product:
 *               nothing was used; the owner is asked "uses 1 spin"
 *   restart     a file answered not_found after done (purged): "Download
 *               needs restarting", with Restore
 *
 * A product with an open job carries its own next poll time in a product
 * meta, `_optimi_360_spin_next_poll`, written and deleted together with the
 * job record. There is no shared list: a submit for one product and the
 * poller working on another never rewrite the same row, so no job can drop
 * out (an earlier run log: one option holding every open product, a
 * read-modify-write by both the submit and the poll loop, lost a job). The
 * list of open jobs is a query over that meta.
 *
 * The record is written before the call (above), and the record and the
 * poll time are written in a safe order (optimi_360_spin_job_save()), so no
 * repair net and no search for lost jobs exists. A product whose record is
 * gone anyway (a database restore) shows what Optimi has when its box asks
 * for its facts for its own reason; nothing is asked on a clock.
 *
 * The poller has one mechanism: one pending Action Scheduler action
 * (group optimi-360-spin; WooCommerce ships Action Scheduler) at the earliest
 * time something is due, booked by optimi_360_spin_kick(). A run books its
 * successor before it tries the lock (a run that dies, or meets another
 * run's lock, still has one) and replaces it at its end with the real next
 * time, or with nothing. Nothing is booked while no job is open and no batch
 * waits, or while the key is missing or refused; no clock runs, and nothing
 * runs on a visitor's page.
 */

defined('ABSPATH') || exit;

use Optimi\Optimi360Spin\Client;

const OPTIMI_360_SPIN_JOB_META     = '_optimi_360_spin_job';
const OPTIMI_360_SPIN_RESULTS_META = '_optimi_360_spin_results';   // finished takes to look at, newest first
const OPTIMI_360_SPIN_SPIN_META    = '_optimi_360_spin_spin';      // the spin in use on the store
const OPTIMI_360_SPIN_FACTS_META   = '_optimi_360_spin_facts';     // the app's `spins` row and when it was read
const OPTIMI_360_SPIN_SUBMIT_LOCK_META = '_optimi_360_spin_submit_lock';   // a press's read-check-write, a few ms
const OPTIMI_360_SPIN_NEXT_META    = '_optimi_360_spin_next_poll'; // next poll time, only while the job is open
const OPTIMI_360_SPIN_FIRST_META   = '_optimi_360_spin_first';     // seconds the product's first 360 took, set once
const OPTIMI_360_SPIN_LOCK_OPTION  = 'optimi_360_spin_lock';
const OPTIMI_360_SPIN_AS_GROUP     = 'optimi-360-spin';
const OPTIMI_360_SPIN_POLL_HOOK    = 'optimi_360_spin_poll_action';
const OPTIMI_360_SPIN_NET_HOOK     = 'optimi_360_spin_net';        // 0.5.1's five-minute event: only cleared now
const OPTIMI_360_SPIN_DAILY_HOOK   = 'optimi_360_spin_daily';      // the daily store check, only while it is on and a 360 is live
const OPTIMI_360_SPIN_SWEEP_HOOK   = 'optimi_360_spin_sweep';      // one event at the earliest `after` of the trash list
const OPTIMI_360_SPIN_RESULTS_MAX  = 4;

function optimi_360_spin_jobs_hooks(): void
{
    add_action(OPTIMI_360_SPIN_POLL_HOOK, 'optimi_360_spin_poll_scheduled');
    add_action(OPTIMI_360_SPIN_SWEEP_HOOK, 'optimi_360_spin_trash_sweep');
    add_action('before_delete_post', 'optimi_360_spin_product_deleted');
    add_action('save_post_product', 'optimi_360_spin_product_saved');
    add_action('transition_post_status', 'optimi_360_spin_product_status', 10, 3);
    // A photo added or removed outside a full save (the media frame, the REST API, WP-CLI, an importer writing meta).
    foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
        add_action($hook, 'optimi_360_spin_photo_meta_changed', 10, 3);
    }
}

/**
 * The product's featured image or gallery changed: its readiness verdict goes, so the next plugin page scans it
 * (includes/scan.php). During a normal save the scan on save follows at once (the photos are in its signature).
 */
function optimi_360_spin_photo_meta_changed($metaId, $objectId, $key): void
{
    if (!in_array($key, ['_thumbnail_id', '_product_image_gallery'], true) || get_post_type((int) $objectId) !== 'product') {
        return;
    }
    delete_post_meta((int) $objectId, OPTIMI_360_SPIN_READY_META);
    optimi_360_spin_counts_flush();   // the marker went: the counts read it
    optimi_360_spin_scan_todo_set();
}

/**
 * A product saved by any door: one without a verdict (a plain wp_insert_post(), no WooCommerce hook) gets one
 * at the next plugin page. One meta read from the cache; nothing written when the verdict is there.
 */
function optimi_360_spin_product_saved($postId): void
{
    if (get_post_meta((int) $postId, OPTIMI_360_SPIN_READY_META, true) === '') {
        optimi_360_spin_scan_todo_set();
    }
}

/** A product's status changed (published, drafted, trashed): the kept counts read the status, so they go. */
function optimi_360_spin_product_status($new, $old, $post): void
{
    if ($new !== $old && $post instanceof WP_Post && $post->post_type === 'product') {
        optimi_360_spin_counts_flush();
    }
}

// -- schedules -------------------------------------------------------------------

/**
 * The daily store check's event: booked only while the setting is on and at
 * least one 360 is live, cleared otherwise. $on: the setting as just saved.
 */
function optimi_360_spin_daily_book(?bool $on = null): void
{
    $on = $on ?? !empty(optimi_360_spin_settings()['daily_check']);
    if (!$on || optimi_360_spin_products_by('live', 1) === []) {
        wp_clear_scheduled_hook(OPTIMI_360_SPIN_DAILY_HOOK);
        return;
    }
    if (!wp_next_scheduled(OPTIMI_360_SPIN_DAILY_HOOK)) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', OPTIMI_360_SPIN_DAILY_HOOK);
    }
}

/** Deactivation: every schedule goes (activation books again only what already waits). */
function optimi_360_spin_unschedule_events(): void
{
    wp_clear_scheduled_hook(OPTIMI_360_SPIN_NET_HOOK);
    wp_clear_scheduled_hook(OPTIMI_360_SPIN_DAILY_HOOK);
    wp_clear_scheduled_hook(OPTIMI_360_SPIN_SWEEP_HOOK);
    wp_clear_scheduled_hook(OPTIMI_360_SPIN_POLL_HOOK);
    if (function_exists('as_unschedule_all_actions')) {
        as_unschedule_all_actions('', [], OPTIMI_360_SPIN_AS_GROUP);
    }
}

/**
 * Keep exactly one pending poll action, at the earliest time asked; book
 * nothing for jobs that cannot move. Local only (never a remote call), so it
 * is safe anywhere. A running action is not pending, so a call inside a run
 * (job_send, adopt, run_check) can only move the one pending action earlier.
 */
function optimi_360_spin_kick(?int $at = null): void
{
    if (optimi_360_spin_stopped() || optimi_360_spin_client() === null || optimi_360_spin_blocked()) {
        return;   // stopped, no key, key refused or plugin too old: a key saved or a check calls kick() again
    }
    $open = optimi_360_spin_open_jobs();
    if ($open === [] && !optimi_360_spin_batch_due()) {
        return;
    }
    $at      = max(time(), $at ?? ($open === [] ? time() : (int) min($open)));
    if (optimi_360_spin_paused()) {
        $at = max($at, (int) optimi_360_spin_state()['paused_until']);   // Optimi asked us to wait: a job or a batch's line
    }
    $pending = as_get_scheduled_actions(['hook' => OPTIMI_360_SPIN_POLL_HOOK, 'group' => OPTIMI_360_SPIN_AS_GROUP,
        'status' => ActionScheduler_Store::STATUS_PENDING, 'orderby' => 'date', 'order' => 'ASC', 'per_page' => 1]);
    $first   = $pending !== [] ? reset($pending)->get_schedule()->get_date() : null;
    if ($pending !== [] && (!$first instanceof DateTimeInterface || $first->getTimestamp() <= $at)) {
        return;   // one is due by then already (an async one from 0.5.1 counts as due now)
    }
    as_unschedule_all_actions(OPTIMI_360_SPIN_POLL_HOOK, [], OPTIMI_360_SPIN_AS_GROUP);   // pending only: a running action stays
    as_schedule_single_action($at, OPTIMI_360_SPIN_POLL_HOOK, [], OPTIMI_360_SPIN_AS_GROUP);
}

/** The scheduled run: 20 seconds of polling, then the next run is booked. */
function optimi_360_spin_poll_scheduled(): void
{
    optimi_360_spin_poll(20);
}

// -- the open list and the lock ---------------------------------------------------

/**
 * product id => next poll time, for every product with an open job: one
 * meta row per product, read straight from the table (never a cached copy
 * that another request rewrote meanwhile).
 */
function optimi_360_spin_open_jobs(): array
{
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT post_id, meta_value FROM %i WHERE meta_key = %s',
        $wpdb->postmeta,
        OPTIMI_360_SPIN_NEXT_META
    ), ARRAY_A);
    $open = [];
    foreach (is_array($rows) ? $rows : [] as $row) {
        $id = (int) $row['post_id'];
        $at = (int) $row['meta_value'];
        if ($id > 0) {
            $open[$id] = isset($open[$id]) ? min($open[$id], $at) : $at;
        }
    }

    return $open;
}

/** Set or clear one product's next poll time. Touches that product's row only. */
function optimi_360_spin_open_set(int $productId, ?int $at): void
{
    $had = get_post_meta($productId, OPTIMI_360_SPIN_NEXT_META, true) !== '';
    if ($at === null) {
        delete_post_meta($productId, OPTIMI_360_SPIN_NEXT_META);
    } else {
        update_post_meta($productId, OPTIMI_360_SPIN_NEXT_META, $at);
    }
    if ($had !== ($at !== null)) {
        optimi_360_spin_counts_flush();   // "Ready for a 360" reads whether a poll time exists, not the time itself
    }
}

function optimi_360_spin_phase_open(string $phase): bool
{
    return in_array($phase, ['submitting', 'queued', 'running', 'fetching'], true);
}

/** One poller at a time on this site: an option added when absent (a courtesy against a double run: the request id and the sha256 checks are the protection); a claim older than 2 minutes is dead. */
function optimi_360_spin_lock(): bool
{
    if (add_option(OPTIMI_360_SPIN_LOCK_OPTION, time(), '', false)) {
        return true;
    }
    $since = (int) get_option(OPTIMI_360_SPIN_LOCK_OPTION, 0);
    if (time() - $since > 120) {
        delete_option(OPTIMI_360_SPIN_LOCK_OPTION);

        return add_option(OPTIMI_360_SPIN_LOCK_OPTION, time(), '', false);
    }

    return false;
}

function optimi_360_spin_unlock(): void
{
    delete_option(OPTIMI_360_SPIN_LOCK_OPTION);
}

/** On deactivation: wait (at most 25 s) for a poller run in another request to finish. */
function optimi_360_spin_wait_for_poller(): void
{
    $until = time() + 25;
    while (time() < $until) {
        wp_cache_delete(OPTIMI_360_SPIN_LOCK_OPTION, 'options');
        wp_cache_delete('notoptions', 'options');
        if (get_option(OPTIMI_360_SPIN_LOCK_OPTION, false) === false) {
            return;
        }
        usleep(500000);
    }
}

// -- the job record ---------------------------------------------------------------

function optimi_360_spin_job(int $productId): ?array
{
    $job = get_post_meta($productId, OPTIMI_360_SPIN_JOB_META, true);

    return is_array($job) && isset($job['phase']) ? $job : null;
}

function optimi_360_spin_job_save(int $productId, ?array $job): void
{
    // The kept numbers read the job's phase and kind: they go when a record comes or goes or one of those changes,
    // not on each poll's rewrite of next_poll_at.
    $old = optimi_360_spin_job($productId);
    if ($old === null || $job === null || $old['phase'] !== $job['phase'] || ($old['kind'] ?? '') !== ($job['kind'] ?? '')) {
        if ($old !== null || $job !== null) {
            optimi_360_spin_counts_flush();
        }
    }
    if ($job === null) {
        delete_post_meta($productId, OPTIMI_360_SPIN_JOB_META);
        optimi_360_spin_open_set($productId, null);

        return;
    }
    // A safe order instead of a repair net: an open record gets its poll time first (a crash after it is still
    // polled); a closed one is written first (a crash after it leaves a poll time that clears itself in
    // poll_product()).
    if (optimi_360_spin_phase_open((string) $job['phase'])) {
        optimi_360_spin_open_set($productId, (int) ($job['next_poll_at'] ?? time()));
        update_post_meta($productId, OPTIMI_360_SPIN_JOB_META, $job);
    } else {
        update_post_meta($productId, OPTIMI_360_SPIN_JOB_META, $job);
        optimi_360_spin_open_set($productId, null);
    }
}

function optimi_360_spin_set_phase(array &$job, string $phase): void
{
    if (($job['phase'] ?? '') !== $phase) {
        $job['phase']       = $phase;
        $job['phase_since'] = time();
    }
}

/** A request id: made once per press (contract 1.11). */
function optimi_360_spin_request_id(): string
{
    return 'r_' . strtolower(wp_generate_password(16, false, false));
}

// -- submit -----------------------------------------------------------------------

/**
 * Submit one job for a product: `label`, `spin` or `take`. $payload is the
 * call's own body without request_id and product_id. The job record is
 * written first; then the call. Answers ['ok' => bool, 'code', 'message',
 * 'waiting' => bool (the submit waits for Optimi and is sent again)].
 */
function optimi_360_spin_job_submit(int $productId, string $kind, array $payload): array
{
    $client = optimi_360_spin_client();
    if ($client === null) {
        return ['ok' => false, 'code' => 'no_key', 'message' => null, 'waiting' => false];
    }
    // Two tabs or a double click: a courtesy against a double click (the read-check-write below takes a per-product
    // claim); the request id and the sha256 checks are the protection.
    if (!optimi_360_spin_submit_lock($productId)) {
        return ['ok' => false, 'code' => 'spin_in_progress', 'message' => null, 'waiting' => false];
    }
    try {
        wp_cache_delete($productId, 'post_meta');
        $existing = optimi_360_spin_job($productId);
        if ($existing !== null && optimi_360_spin_phase_open((string) $existing['phase'])) {
            return ['ok' => false, 'code' => 'spin_in_progress', 'message' => null, 'waiting' => false];
        }
        $job = optimi_360_spin_job_new($kind, $payload);
        optimi_360_spin_job_save($productId, $job);
    } finally {
        optimi_360_spin_submit_unlock($productId);
    }

    return optimi_360_spin_job_send($productId, $job, $client);
}

/** Take the per-product submit claim (add_post_meta unique: a courtesy against a double click, not an atomic lock; the request id and the sha256 checks are the protection); one older than a minute is stale. */
function optimi_360_spin_submit_lock(int $productId): bool
{
    if (add_post_meta($productId, OPTIMI_360_SPIN_SUBMIT_LOCK_META, time(), true) !== false) {
        return true;
    }
    $since = (int) get_post_meta($productId, OPTIMI_360_SPIN_SUBMIT_LOCK_META, true);
    if ($since > 0 && time() - $since < 60) {
        return false;
    }
    delete_post_meta($productId, OPTIMI_360_SPIN_SUBMIT_LOCK_META, $since);

    return add_post_meta($productId, OPTIMI_360_SPIN_SUBMIT_LOCK_META, time(), true) !== false;
}

function optimi_360_spin_submit_unlock(int $productId): void
{
    delete_post_meta($productId, OPTIMI_360_SPIN_SUBMIT_LOCK_META);
}

/** Clear the product's job record only while it is still this request's (compare-and-delete). */
function optimi_360_spin_job_clear_if(int $productId, string $requestId): void
{
    wp_cache_delete($productId, 'post_meta');
    $now = optimi_360_spin_job($productId);
    if ($now !== null && ($now['request_id'] ?? null) === $requestId) {
        optimi_360_spin_job_save($productId, null);
    }
}

/**
 * The server says a job of this product is open while this site holds no
 * record of it (a record lost to a race): ask for the product's facts and
 * follow its pending job, so its frames still reach the store.
 */
function optimi_360_spin_job_adopt(int $productId): void
{
    $facts = optimi_360_spin_facts_refresh($productId, true);
    if ($facts !== null && time() - (int) $facts['at'] < 5) {   // only a row read just now: a stale one may list a job already fetched
        optimi_360_spin_job_adopt_row($productId, (array) $facts['row']);
    }
}

/**
 * The pending job of a `spins` row that this site does not follow, or null.
 * Never while an open job is followed here (a `submitting` record finds its
 * job through its own request_id), nor a job already known: the job record,
 * the results to look at or the spin in use name it.
 */
function optimi_360_spin_job_adoptable(int $productId, array $row): ?array
{
    wp_cache_delete($productId, 'post_meta');
    $local = optimi_360_spin_job($productId);
    if ($local !== null && optimi_360_spin_phase_open((string) $local['phase'])) {
        return null;
    }
    $known = [];
    if ($local !== null && is_string($local['job_id'] ?? null)) {
        $known[] = $local['job_id'];
    }
    foreach (optimi_360_spin_results($productId) as $r) {
        $known[] = (string) $r['job_id'];
    }
    $live = optimi_360_spin_live($productId);
    if ($live !== null) {
        $known[] = (string) $live['job_id'];
    }
    foreach ((array) ($row['jobs'] ?? []) as $j) {
        if (!is_array($j) || ($j['outcome'] ?? null) !== 'pending' || !is_string($j['job_id'] ?? null)
            || !preg_match('/^[A-Za-z0-9_-]{4,64}$/', $j['job_id']) || !in_array($j['kind'] ?? null, ['spin', 'take', 'restore'], true)
            || in_array($j['job_id'], $known, true)) {
            continue;
        }

        return $j;
    }

    return null;
}

/**
 * Follow the pending job of a `spins` row read just now, when this site
 * does not. Under the product's submit lock, so it never overwrites a
 * press's record. Answers whether it did.
 */
function optimi_360_spin_job_adopt_row(int $productId, array $row): bool
{
    if (optimi_360_spin_job_adoptable($productId, $row) === null) {
        return false;
    }
    if (!optimi_360_spin_submit_lock($productId)) {
        return false;   // a press is writing this product's record right now; the next look decides
    }
    try {
        $pending = optimi_360_spin_job_adoptable($productId, $row);   // again, under the lock
        if ($pending === null) {
            return false;
        }
        $job               = optimi_360_spin_job_new(in_array($pending['kind'], ['take', 'restore'], true) ? 'take' : 'spin', []);
        $job['request_id'] = null;
        $job['job_id']     = $pending['job_id'];
        $job['funded_by']  = $pending['kind'] === 'spin' ? 'credit' : 'take';   // a spin is always a credit (platform-api decision 80)
        $job['phase']      = 'queued';
        $job['adopted']    = true;
        optimi_360_spin_job_save($productId, $job);
    } finally {
        optimi_360_spin_submit_unlock($productId);
    }
    optimi_360_spin_kick(time());

    return true;
}

/** A new job record in phase `submitting`. */
function optimi_360_spin_job_new(string $kind, array $payload): array
{
    return [
        'kind'         => $kind,
        'request_id'   => optimi_360_spin_request_id(),
        'payload'      => $payload,
        'job_id'       => null,
        'funded_by'    => null,
        'phase'        => 'submitting',
        'phase_since'  => time(),
        'submitted_at' => time(),
        'next_poll_at' => time(),
        'tries'        => 0,
        'files'        => [],
        'folder'       => null,
        'outcome'      => null,
        'qa'           => null,
        'code'         => null,
        'fail_reason'  => null,
        'waiting'      => false,
    ];
}

/** Are as many 360s of this site being made as the app allows at once (limits.max_in_flight), not counting this product? */
function optimi_360_spin_at_in_flight_limit(int $productId): bool
{
    $open = optimi_360_spin_open_jobs();
    unset($open[$productId]);

    return count($open) >= optimi_360_spin_limit('max_in_flight', 3);
}

/** "3 are being made right now. ...": the box's words for the app's limit of open 360s. */
function optimi_360_spin_in_flight_line(): string
{
    /* translators: %s: how many 360s the app makes at once for one store (3) */
    return sprintf(__('%s are being made right now. The next starts by itself when one finishes.', 'optimi-360-spin'), optimi_360_spin_number(optimi_360_spin_limit('max_in_flight', 3)));
}

/** Send (or send again) the submit of a job record in phase `submitting`. */
function optimi_360_spin_job_send(int $productId, array $job, Client $client): array
{
    $p      = $job['payload'];
    $photos = is_array($p['photos'] ?? null) ? $p['photos'] : [];
    switch ($job['kind']) {
        case 'label':
            $answer = $client->label(OPTIMI_360_SPIN_SLUG, $job['request_id'], $productId, $photos);
            break;
        case 'take':
            $answer = $client->take(OPTIMI_360_SPIN_SLUG, $job['request_id'], $productId, $photos, $p['hint'] ?? null, (string) ($p['reason'] ?? 'another_look'));
            break;
        default:
            $answer = $client->spin(OPTIMI_360_SPIN_SLUG, $job['request_id'], $productId, $photos, $p['hint'] ?? null, !empty($p['confirmed']));
    }
    // The app's own limit of open 360s per service (3) is not Optimi being busy: no site-wide state, the box says it (gate 0.4.2, POLISH 4).
    $inFlight = !$answer['ok'] && $answer['code'] === 'rate_limited' && $job['kind'] !== 'label' && optimi_360_spin_at_in_flight_limit($productId);
    if (!$inFlight) {
        optimi_360_spin_record($answer, 'job');
    }
    $job['tries'] = (int) $job['tries'] + 1;

    if ($answer['ok'] && is_string($answer['data']['job_id'] ?? null) && preg_match('/^[A-Za-z0-9_-]{4,64}$/', $answer['data']['job_id'])) {
        $job['job_id']       = $answer['data']['job_id'];
        $job['funded_by']    = is_string($answer['data']['funded_by'] ?? null) ? $answer['data']['funded_by'] : null;
        $job['waiting']      = false;
        $job['code']         = null;
        $job['next_poll_at'] = time() + max(2, min(600, (int) ($answer['data']['poll_after'] ?? 10)));
        optimi_360_spin_set_phase($job, 'queued');
        optimi_360_spin_job_save($productId, $job);
        optimi_360_spin_kick($job['next_poll_at']);

        return ['ok' => true, 'code' => null, 'message' => null, 'waiting' => false];
    }

    // Not answered, or answered "later": the same request goes again (never a second job: the request_id).
    $later = !$answer['ok'] && ($answer['state'] === Client::STATE_TRY_AGAIN_LATER || $answer['code'] === 'rate_limited');
    if ($later && (int) $job['tries'] < 200) {
        $job['waiting']      = true;
        $job['code']         = $inFlight ? 'in_flight' : $answer['code'];
        $job['next_poll_at'] = time() + max(10, min(3600, (int) ($answer['retry_after'] ?? 60)));
        optimi_360_spin_job_save($productId, $job);
        optimi_360_spin_kick($job['next_poll_at']);

        return ['ok' => true, 'code' => $inFlight ? 'in_flight' : $answer['code'], 'message' => $answer['message'], 'waiting' => true];
    }

    // A refusal: free, nothing made. The record goes - only while it is still
    // this press's record - and the owner reads why.
    optimi_360_spin_job_clear_if($productId, (string) $job['request_id']);
    // `spin_in_progress` arrives as a bad_request (its own message): when no
    // record is left here, follow the product's pending job, if it has one.
    if ($answer['code'] === 'bad_request' && $job['kind'] !== 'label') {
        optimi_360_spin_job_adopt($productId);
    }

    return ['ok' => false, 'code' => $answer['code'], 'message' => $answer['message'], 'waiting' => false];
}

// -- the poller ---------------------------------------------------------------------

/**
 * Poll every open job whose time has come, for at most $budget seconds, then
 * book the next run. A scheduled run first books its successor a minute on,
 * before it tries the lock: a run that dies (time limit, fatal) or meets
 * another run's lock, live or dead, still leaves one; a live run's end
 * replaces it, and a dead lock is taken over after 2 minutes. One run at a
 * time (the lock). A one-product poll (the product box) books no successor:
 * its end books the store's next run.
 */
function optimi_360_spin_poll(int $budget = 20, ?int $onlyProduct = null): void
{
    if (optimi_360_spin_stopped(true)) {
        return;
    }
    if ($onlyProduct === null) {
        optimi_360_spin_kick(time() + 60);
    }
    if (!optimi_360_spin_lock()) {
        return;
    }
    $deadline = microtime(true) + $budget;
    try {
        update_option('optimi_360_spin_poll_at', time(), false);
        $open = optimi_360_spin_open_jobs();
        asort($open);
        foreach ($open as $productId => $at) {
            if ($onlyProduct !== null && $productId !== $onlyProduct) {
                continue;
            }
            if ($at > time() || microtime(true) > $deadline) {
                continue;
            }
            if (optimi_360_spin_stopped(true) || optimi_360_spin_paused() || optimi_360_spin_blocked()) {
                break;
            }
            optimi_360_spin_poll_product((int) $productId, $deadline);
        }
        // A batch's line: the next product goes when the one before has ended (includes/batch.php).
        optimi_360_spin_batch_step();
    } finally {
        optimi_360_spin_unlock();
    }
    // The end: the successor booked at the start goes; the real next time is booked (kick() waits out a pause), or
    // nothing (no job open, no batch due, or a key that cannot work: kick() books nothing then).
    $open = optimi_360_spin_open_jobs();
    $next = $open !== [] ? max((int) min($open), time() + 5) : null;
    as_unschedule_all_actions(OPTIMI_360_SPIN_POLL_HOOK, [], OPTIMI_360_SPIN_AS_GROUP);
    optimi_360_spin_kick($next);
}

/** One step for one product's job. */
function optimi_360_spin_poll_product(int $productId, float $deadline): void
{
    wp_cache_delete($productId, 'post_meta');   // a long run: read what another request may have written since
    $job    = optimi_360_spin_job($productId);
    $client = optimi_360_spin_client();
    $isOpen = $job !== null && optimi_360_spin_phase_open((string) $job['phase']);
    if (!$isOpen || $client === null) {
        // No key: the job's time moves on, but kick() books no run without a key; a key saved kicks again.
        optimi_360_spin_open_set($productId, $isOpen ? time() + 300 : null);
        return;
    }
    if ($job['phase'] === 'submitting') {
        optimi_360_spin_job_send($productId, $job, $client);
        return;
    }
    if (in_array($job['phase'], ['queued', 'running'], true)) {
        optimi_360_spin_poll_status($productId, $job, $client);
        $job = optimi_360_spin_job($productId);
        if ($job === null || $job['phase'] !== 'fetching') {
            return;
        }
    }
    if ($job['phase'] === 'fetching') {
        optimi_360_spin_fetch($productId, $job, $client, $deadline);
    }
}

/** POST jobs/status and move the phase. */
function optimi_360_spin_poll_status(int $productId, array $job, Client $client): void
{
    $answer = $client->job_status(OPTIMI_360_SPIN_SLUG, (string) $job['job_id']);
    optimi_360_spin_record($answer, 'job');

    if (!$answer['ok']) {
        if ($answer['code'] === 'not_found') {
            // The app does not know the job (any more): it can't come back. Nothing was used for it.
            $job['code'] = 'not_found';
            optimi_360_spin_set_phase($job, 'failed');
            optimi_360_spin_job_save($productId, $job);
            return;
        }
        $job['next_poll_at'] = time() + max(10, min(3600, (int) ($answer['retry_after'] ?? 60)));
        optimi_360_spin_job_save($productId, $job);
        return;
    }

    $data  = (array) $answer['data'];
    $state = (string) ($data['state'] ?? '');
    switch ($state) {
        case 'queued':
        case 'running':
            if ($state === 'queued' && ($job['phase'] ?? '') === 'running') {
                $job['retried']    = true;   // the app tries a failed attempt again: the box says so (walk W3)
                $job['attempt_at'] = time(); // "Made in" counts the attempt that made it, not the failed ones (gate 0.4.2, POLISH 6)
            }
            optimi_360_spin_set_phase($job, $state);
            $job['next_poll_at'] = time() + ($state === 'queued' ? 15 : 10);
            break;
        case 'done':
        case 'settle_failed':   // shown as Ready when the files came (presentation plan 8.2)
            $files = optimi_360_spin_files_clean($data['files'] ?? []);
            if ($files === null) {
                // A list above the caps (frames.php): nothing is fetched, the job ends here.
                $job['code'] = 'bad_files';
                optimi_360_spin_set_phase($job, 'failed');
                optimi_360_spin_facts_refresh($productId, true);   // the job ended: its facts now, once (C6)
                break;
            }
            $job['files']        = $files;
            $job['done_at']      = time();
            $job['folder']       = $job['kind'] === 'label' ? null : $productId . '/' . optimi_360_spin_folder_new() . '.partial';
            $job['next_poll_at'] = time();
            optimi_360_spin_set_phase($job, 'fetching');
            break;
        default:   // failed: the hold is released by the platform; nothing was used
            $job['code'] = is_string($data['error'] ?? null) ? $data['error'] : 'failed';
            optimi_360_spin_set_phase($job, 'failed');
            // Why, when the photos decided it (contract 1.7 `fail_reason`): the box tells the owner what to do. This
            // reads the product's facts fresh: the one `spins` call for this ended job.
            $job['fail_reason'] = optimi_360_spin_fail_reason_of($productId, (string) $job['job_id']);
    }
    optimi_360_spin_job_save($productId, $job);
    if (in_array($state, ['done', 'settle_failed', 'failed', 'cancelled'], true) && $job['kind'] === 'spin') {
        // A spin ended: the balance moved on the server (used, or given back). One
        // `check` brings the button's numbers in line, the same call "Check connection" makes.
        optimi_360_spin_run_check();
    }
}

/**
 * The `fail_reason` of a job this site's `spins` row lists (platform-api
 * 13.1): fetch_blocked, fetch_refused, fetch_failed or photo_invalid when the
 * photos stopped the job, else null. One `spins` call, now - the row the
 * site holds is from before the job ended.
 */
function optimi_360_spin_fail_reason_of(int $productId, string $jobId): ?string
{
    $facts = optimi_360_spin_facts_refresh($productId, true);
    foreach ((array) ($facts['row']['jobs'] ?? []) as $j) {
        if (is_array($j) && ($j['job_id'] ?? null) === $jobId) {
            $reason = $j['fail_reason'] ?? null;

            return is_string($reason) && in_array($reason, ['fetch_blocked', 'fetch_refused', 'fetch_failed', 'photo_invalid'], true)
                ? $reason : null;
        }
    }

    return null;
}

/**
 * The status answer's file list, only names we expect: NNNN.webp, spin.json,
 * labels.json. Null (refused as a whole, nothing fetched) when it lists more
 * frames than OPTIMI_360_SPIN_FRAMES_MAX, a file above
 * OPTIMI_360_SPIN_FILE_BYTES_MAX, or a frame without a sha256.
 */
function optimi_360_spin_files_clean($files): ?array
{
    $out    = [];
    $frames = 0;
    foreach ((array) $files as $f) {
        if (!is_array($f) || !is_string($f['file_id'] ?? null) || !is_string($f['name'] ?? null)) {
            continue;
        }
        if (preg_match('/^([0-9]{4}\.webp|spin\.json|labels\.json)$/', $f['name']) !== 1 || preg_match('/^[A-Za-z0-9_.-]{1,128}$/', $f['file_id']) !== 1) {
            continue;
        }
        $bytes = max(0, (int) ($f['bytes'] ?? 0));
        $sha   = is_string($f['sha256'] ?? null) ? strtolower($f['sha256']) : '';
        $frame = str_ends_with($f['name'], '.webp');
        // A listed size of 0 would lift the per-file cap in the transport (review S1): the app always sends one.
        if ($bytes < 1 || $bytes > OPTIMI_360_SPIN_FILE_BYTES_MAX || ($frame && preg_match('/^[0-9a-f]{64}$/', $sha) !== 1)) {
            return null;
        }
        if ($frame && !isset($out[$f['name']]) && ++$frames > OPTIMI_360_SPIN_FRAMES_MAX) {
            return null;
        }
        $out[$f['name']] = ['file_id' => $f['file_id'], 'name' => $f['name'], 'bytes' => $bytes, 'sha256' => $sha];
    }
    ksort($out);
    // spin.json / labels.json first: it says what the rest is.
    uksort($out, static fn ($a, $b): int => (int) str_ends_with($b, '.json') <=> (int) str_ends_with($a, '.json') ?: strcmp($a, $b));

    return array_values($out);
}

/**
 * Fetch the result, one file per request, until the deadline. A label job's
 * labels.json goes to the product's suggestions; a spin's manifest first,
 * then the frames into <folder>.partial/, each checked; when all are there,
 * the folder is renamed and the result is Ready.
 */
function optimi_360_spin_fetch(int $productId, array $job, Client $client, float $deadline): void
{
    $files = (array) $job['files'];

    if ($job['kind'] === 'label') {
        $file = $files[0] ?? null;
        if ($file === null || $file['name'] !== 'labels.json') {
            $job['code'] = 'no_files';
            optimi_360_spin_set_phase($job, 'failed');
            optimi_360_spin_job_save($productId, $job);
            return;
        }
        // Into our own uploads folder, not wp_tempnam(): that lives in wp-admin/includes, which the
        // background poll (WP-Cron) does not load. A fresh random name: never resumed, never guessable.
        $root = optimi_360_spin_frames_root(true);
        if ($root === '' || !is_dir($root)) {
            $job['code']         = 'uploads_not_writable';
            $job['next_poll_at'] = time() + 600;
            optimi_360_spin_job_save($productId, $job);
            return;
        }
        $tmp = $root . '/labels-' . wp_generate_password(20, false) . '.json';
        $got = optimi_360_spin_fetch_one($client, $job, $file, $tmp);
        if ($got === 'ok') {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the temp file we just wrote.
            $labels = json_decode((string) file_get_contents($tmp), true);
            if (is_array($labels)) {
                optimi_360_spin_labels_store($productId, $labels);
            }
            wp_delete_file($tmp);
            optimi_360_spin_job_save($productId, null);   // a label job leaves its suggestions and nothing else
            return;
        }
        wp_delete_file($tmp);
        optimi_360_spin_fetch_trouble($productId, $job, $got);
        return;
    }

    $dir = optimi_360_spin_abs((string) $job['folder']);
    if ($dir === '' || !optimi_360_spin_make_dir(dirname($dir)) || !optimi_360_spin_make_dir($dir)) {
        $job['code']         = 'uploads_not_writable';
        $job['next_poll_at'] = time() + 600;
        optimi_360_spin_job_save($productId, $job);
        return;
    }

    foreach ($files as $file) {
        $path = $dir . '/' . $file['name'];
        if (optimi_360_spin_file_ok($path, (int) $file['bytes'], (string) $file['sha256'])) {
            if ($file['name'] === 'spin.json' && !optimi_360_spin_manifest_outcome($productId, $job, $dir)) {
                return;   // not a result with frames: the job ended here
            }
            continue;
        }
        if (microtime(true) > $deadline) {
            break;
        }
        $got = optimi_360_spin_fetch_one($client, $job, $file, $path);
        if ($got === 'bad') {
            $bad = true;   // the others go on; this one is fetched again on a later run
            continue;
        }
        if ($got !== 'ok') {
            optimi_360_spin_fetch_trouble($productId, $job, $got);
            return;
        }
        if ($file['name'] === 'spin.json' && !optimi_360_spin_manifest_outcome($productId, $job, $dir)) {
            return;
        }
    }
    if (!empty($bad)) {
        optimi_360_spin_fetch_trouble($productId, $job, 'bad');
        return;
    }

    // All there and checked? Then the manifest's own list must match too.
    foreach ($files as $file) {
        if (!optimi_360_spin_file_ok($dir . '/' . $file['name'], (int) $file['bytes'], (string) $file['sha256'])) {
            $job['next_poll_at'] = time();
            optimi_360_spin_job_save($productId, $job);
            return;
        }
    }
    optimi_360_spin_finish($productId, $job, $dir);
}

/**
 * One file into $path: 'ok' (complete, size and sha256 right, a frame a
 * WebP), 'later' (429/503/no answer: wait Retry-After), 'gone' (not_found
 * after done: purged), 'bad' (the bytes don't match: fetched again later).
 */
function optimi_360_spin_fetch_one(Client $client, array $job, array $file, string $path): string
{
    // The transport caps this download at the listed size (optimi-360-spin.php).
    // Keyed by the sink path; always cleared, whatever download() does (review S4).
    $GLOBALS['optimi_360_spin_expect'] = [$path => (int) $file['bytes']];
    try {
        $answer = $client->download(OPTIMI_360_SPIN_SLUG, (string) $job['job_id'], (string) $file['file_id'], $path, (int) $file['bytes'], 60.0);
    } finally {
        unset($GLOBALS['optimi_360_spin_expect']);
    }
    if (!$answer['ok']) {
        optimi_360_spin_record($answer, 'file');
        if ($answer['code'] === 'not_found' || (int) $answer['status'] === 404) {
            return 'gone';
        }
        $GLOBALS['optimi_360_spin_retry_after'] = (int) ($answer['retry_after'] ?? 30);

        return 'later';
    }
    if (!optimi_360_spin_file_ok($path, (int) $file['bytes'], (string) $file['sha256'])
        || (str_ends_with($file['name'], '.webp') && !optimi_360_spin_is_webp($path))) {
        wp_delete_file($path);

        return 'bad';
    }

    return 'ok';
}

/** A file did not come: wait, count a bad one, or say the download needs restarting. */
function optimi_360_spin_fetch_trouble(int $productId, array $job, string $got): void
{
    if ($got === 'gone') {
        optimi_360_spin_set_phase($job, 'restart');
        if (is_string($job['folder'] ?? null)) {
            optimi_360_spin_folder_delete((string) $job['folder']);
            $job['folder'] = null;
        }
    } elseif ($got === 'bad') {
        // A file whose bytes don't match its sha256: fetched again, slower each time, never given up
        // (a paid result is never dropped by the store; the code shows in Details).
        $job['bad']          = (int) ($job['bad'] ?? 0) + 1;
        $job['code']         = $job['bad'] >= 3 ? 'file_mismatch' : $job['code'];
        $job['next_poll_at'] = time() + min(1800, 30 * (int) $job['bad']);
    } else {
        $job['next_poll_at'] = time() + max(5, min(3600, (int) ($GLOBALS['optimi_360_spin_retry_after'] ?? 30)));
    }
    optimi_360_spin_job_save($productId, $job);
}

/**
 * spin.json is in: what kind of end is it? `ok` / `look` go on to the
 * frames (true). qa_fail, needs_spin, cancelled, orphan: the job ends here,
 * nothing was used (false).
 */
function optimi_360_spin_manifest_outcome(int $productId, array $job, string $dir): bool
{
    $manifest = optimi_360_spin_manifest_read($dir);
    $outcome  = is_array($manifest) ? (string) ($manifest['outcome'] ?? '') : '';
    if (in_array($outcome, ['ok', 'look'], true)) {
        return true;
    }
    optimi_360_spin_folder_delete((string) $job['folder']);
    $job['folder']  = null;
    $job['outcome'] = $outcome !== '' ? $outcome : 'unreadable';
    if ($outcome === 'failed' && is_string($job['job_id'] ?? null)) {
        // The app ends a job its photos stopped for good on the first attempt, as `done` with outcome failed
        // (engine 0.3.4): the box still says why, as for a `failed` job.
        $job['fail_reason'] = optimi_360_spin_fail_reason_of($productId, (string) $job['job_id']);
    }
    optimi_360_spin_set_phase($job, $outcome === 'needs_spin' ? 'needs_spin' : ($outcome === 'cancelled' ? 'cancelled' : 'failed'));
    optimi_360_spin_job_save($productId, $job);
    if ($outcome !== 'failed') {
        optimi_360_spin_facts_refresh($productId, true);   // a failed one read them above (fail_reason_of): one call per job
    }

    return false;
}

/** Every file is there: rename the folder, keep the result to look at, the job is Ready. */
function optimi_360_spin_finish(int $productId, array $job, string $dir): void
{
    $manifest = optimi_360_spin_manifest_read($dir);
    $viewer   = is_array($manifest) ? optimi_360_spin_manifest_viewer($manifest) : null;
    // Every frame the manifest lists must be in the folder, under the name the viewer asks for.
    for ($n = 0; $viewer !== null && $n < $viewer['n']; $n++) {
        if (!is_file($dir . '/' . optimi_360_spin_frame_name($n))) {
            $viewer = null;
        }
    }
    if ($viewer === null) {
        $job['code'] = 'bad_manifest';
        optimi_360_spin_folder_delete((string) $job['folder']);
        $job['folder'] = null;
        optimi_360_spin_set_phase($job, 'failed');
        optimi_360_spin_job_save($productId, $job);
        return;
    }
    $rel = optimi_360_spin_folder_finish((string) $job['folder']);
    if ($rel === null) {
        $job['next_poll_at'] = time() + 60;
        optimi_360_spin_job_save($productId, $job);
        return;
    }
    $results = optimi_360_spin_results($productId);
    array_unshift($results, [
        'path'         => $rel,
        'job_id'       => (string) $job['job_id'],
        'spin_id'      => is_string($manifest['spin_id'] ?? null) ? $manifest['spin_id'] : null,
        'kind'         => (string) $job['kind'],
        'take_no'      => (int) ($manifest['take_no'] ?? 0),
        'qa'           => (string) ($manifest['qa']['band'] ?? ($manifest['outcome'] === 'look' ? 'look' : 'pass')),
        'photos'       => count((array) ($job['payload']['photos'] ?? [])),
        'made_at'      => time(),
        'made_seconds' => optimi_360_spin_made_seconds($job),
        'viewer'       => $viewer,
    ]);
    // Older takes beyond the few kept go to the trash (DEFAULT pending Sasan: keep takes until "Use this spin").
    while (count($results) > OPTIMI_360_SPIN_RESULTS_MAX) {
        $old = array_pop($results);
        optimi_360_spin_folder_trash((string) $old['path'], 0);
    }
    update_post_meta($productId, OPTIMI_360_SPIN_RESULTS_META, $results);
    optimi_360_spin_counts_flush();   // a result kept: "Has a 360" and "Ready for a 360" read it
    if ($job['kind'] === 'spin' && $results[0]['made_seconds'] > 0) {
        add_post_meta($productId, OPTIMI_360_SPIN_FIRST_META, (int) $results[0]['made_seconds'], true);   // the first 360 only: unique
    }
    // This store's own times, for "Your recent 360s took 2 min 50 to 3 min 40." (the last 20).
    $times   = get_option('optimi_360_spin_times', []);
    $times   = is_array($times) ? $times : [];
    $times[] = (int) $results[0]['made_seconds'];
    update_option('optimi_360_spin_times', array_slice(array_map('intval', $times), -20), false);
    $job['folder']  = $rel;
    $job['outcome'] = (string) $manifest['outcome'];
    optimi_360_spin_set_phase($job, 'ready');
    optimi_360_spin_job_save($productId, $job);
    optimi_360_spin_facts_refresh($productId, true);   // the job ended: the takes left are read now, so no screen asks later
}

/**
 * How long a 360 took, in seconds. The job answer (jobs/status, platform-api
 * 14.2) carries the state and the files, no phase times, so this is the wall
 * time this site saw: from the submit, or from the moment the app started a
 * failed attempt again (attempt_at), to the answer that said done.
 */
function optimi_360_spin_made_seconds(array $job): int
{
    $from = (int) ($job['attempt_at'] ?? 0) > 0 ? (int) $job['attempt_at'] : (int) $job['submitted_at'];

    return max(0, (int) ($job['done_at'] ?? time()) - $from);
}

/** Seconds the product's first 360 took (guide step 3), or 0 when this site never saw it made. */
function optimi_360_spin_first_made(int $productId): int
{
    return max(0, (int) get_post_meta($productId, OPTIMI_360_SPIN_FIRST_META, true));
}

/** The results to look at (not yet in use), newest first; only folders that exist. */
function optimi_360_spin_results(int $productId): array
{
    $results = get_post_meta($productId, OPTIMI_360_SPIN_RESULTS_META, true);
    $out     = [];
    foreach (is_array($results) ? $results : [] as $r) {
        if (is_array($r) && optimi_360_spin_rel_ok($r['path'] ?? null) && is_array($r['viewer'] ?? null)) {
            $out[] = $r;
        }
    }

    return $out;
}

/** The spin in use on the store, or null. */
function optimi_360_spin_live(int $productId): ?array
{
    $live = get_post_meta($productId, OPTIMI_360_SPIN_SPIN_META, true);

    return is_array($live) && optimi_360_spin_rel_ok($live['path'] ?? null) && is_array($live['viewer'] ?? null) ? $live : null;
}

/**
 * "Use this spin": the result becomes the spin on the store, shown. The app
 * gets a record of it (accept: charges nothing, contract 1.8). The folder in
 * use before and the other takes go to the trash after the grace period.
 */
function optimi_360_spin_use_result(int $productId, string $jobId): bool
{
    $pick    = null;
    $results = optimi_360_spin_results($productId);
    foreach ($results as $r) {
        if ($r['job_id'] === $jobId) {
            $pick = $r;
        }
    }
    if ($pick === null) {
        return false;
    }
    $client = optimi_360_spin_client();
    if ($client !== null && !optimi_360_spin_blocked()) {
        $answer = $client->accept(OPTIMI_360_SPIN_SLUG, $productId, $jobId);
        optimi_360_spin_record($answer, 'job');
    }
    $old = optimi_360_spin_live($productId);
    update_post_meta($productId, OPTIMI_360_SPIN_SPIN_META, [
        'path'    => $pick['path'],
        'job_id'  => $pick['job_id'],
        'spin_id' => $pick['spin_id'],
        'shown'   => true,
        'viewer'  => $pick['viewer'],
        'made_at' => $pick['made_at'],
        // The look view says "Made in 37 s from 2 photos" before and after Use this 360 (walk W3).
        'made_seconds' => (int) ($pick['made_seconds'] ?? 0),
        'photos'  => (int) ($pick['photos'] ?? 0),
        'used_at' => time(),
    ]);
    if ($old !== null && $old['path'] !== $pick['path']) {
        optimi_360_spin_folder_trash($old['path']);
    }
    foreach ($results as $r) {
        if ($r['path'] !== $pick['path']) {
            optimi_360_spin_folder_trash($r['path']);
        }
    }
    delete_post_meta($productId, OPTIMI_360_SPIN_RESULTS_META);
    optimi_360_spin_counts_flush();
    $job = optimi_360_spin_job($productId);
    if ($job !== null && !optimi_360_spin_phase_open((string) $job['phase'])) {
        optimi_360_spin_job_save($productId, null);
    }
    optimi_360_spin_product_changed($productId);
    optimi_360_spin_daily_book();   // a 360 is live now: the daily store check (when on) has something to watch

    return true;
}

/** Show / Hide the spin in use. */
function optimi_360_spin_set_shown(int $productId, bool $shown): void
{
    $live = optimi_360_spin_live($productId);
    if ($live === null) {
        return;
    }
    $live['shown'] = $shown;
    update_post_meta($productId, OPTIMI_360_SPIN_SPIN_META, $live);
    optimi_360_spin_counts_flush();
    optimi_360_spin_product_changed($productId);
    if ($shown) {
        optimi_360_spin_daily_book();   // shown on the store: the daily store check (when on) has something to watch
    }
}

/** The product page changed without a product save: its caches go (presentation plan 6.1 item 6). */
function optimi_360_spin_product_changed(int $productId): void
{
    clean_post_cache($productId);
    if (function_exists('wc_delete_product_transients')) {
        wc_delete_product_transients($productId);
    }
    do_action('optimi_360_spin_product_changed', $productId);
}

// -- the app's facts per product ------------------------------------------------------

function optimi_360_spin_facts(int $productId): ?array
{
    $facts = get_post_meta($productId, OPTIMI_360_SPIN_FACTS_META, true);

    return is_array($facts) && is_array($facts['row'] ?? null) ? $facts : null;
}

/** POST spins for one product when the stored row is older than a minute (contract 1.7). */
function optimi_360_spin_facts_refresh(int $productId, bool $force = false): ?array
{
    $facts = optimi_360_spin_facts($productId);
    if (!$force && $facts !== null && time() - (int) $facts['at'] < 60) {
        return $facts;
    }
    $client = optimi_360_spin_client();
    if ($client === null || optimi_360_spin_paused() || optimi_360_spin_blocked()) {
        return $facts;
    }
    $answer = $client->spins(OPTIMI_360_SPIN_SLUG, [$productId]);
    optimi_360_spin_record($answer, 'job');
    if (!$answer['ok']) {
        return $facts;
    }
    foreach ((array) ($answer['data']['spins'] ?? []) as $row) {
        if (is_array($row) && (int) ($row['product_id'] ?? 0) === $productId) {
            $facts = ['row' => $row, 'at' => time()];
            update_post_meta($productId, OPTIMI_360_SPIN_FACTS_META, $facts);

            return $facts;
        }
    }

    return $facts;
}

// -- product lifecycle -----------------------------------------------------------------

/** A product deleted for good: its open job is cancelled, its folders go to the trash. */
function optimi_360_spin_product_deleted($postId): void
{
    $postId = (int) $postId;
    if (get_post_type($postId) !== 'product') {
        return;
    }
    $job = optimi_360_spin_job($postId);
    if ($job !== null && is_string($job['job_id'] ?? null) && in_array($job['phase'], ['queued', 'running'], true)) {
        $client = optimi_360_spin_client();
        if ($client !== null) {
            $client->cancel(OPTIMI_360_SPIN_SLUG, $job['job_id']);
        }
    }
    optimi_360_spin_open_set($postId, null);
    optimi_360_spin_counts_flush();
    if ($job !== null && is_string($job['folder'] ?? null)) {
        optimi_360_spin_folder_trash((string) $job['folder'], 0);   // a .partial still being fetched (rel_ok allows it)
    }
    $live = optimi_360_spin_live($postId);
    if ($live !== null) {
        optimi_360_spin_folder_trash($live['path'], 0);
    }
    foreach (optimi_360_spin_results($postId) as $r) {
        optimi_360_spin_folder_trash($r['path'], 0);
    }
}
