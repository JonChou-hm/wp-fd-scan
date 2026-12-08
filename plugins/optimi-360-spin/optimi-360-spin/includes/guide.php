<?php
/**
 * The Setup guide (presentation plan 4), in the pattern of Optimi AI Search
 * and Optimi AI Product Reviews: the steps as a list on the left, the current step's
 * panel on the right; on a phone one line "Step 3 of 7 · First spin" that
 * opens the list. Seven steps, each ending in something the owner sees
 * working, none blocking the next once the store is connected. Step 2 is
 * done only by the owner's own press ("These are right"), even when our
 * guess already makes a product ready (review of 0.3.0, plan 4.2: the owner
 * looks; the guess only pre-fills). Step 7 is the Products tab's bulk 360s,
 * the same card and the same code (includes/batch.php):
 *
 *   connect  1. Connect          the license key works (before a key the page is the onboarding screen)
 *   photos   2. Mark your photos  which photo is the front and the back, on one product
 *   spin     3. First spin        a real 360 of the owner's own product, beside its photo (costs a spin, said first)
 *   place    4. Place it          the Placement cards (includes/placement.php)
 *   look     5. Make it yours     the Look screen (includes/look.php)
 *   check    6. Check your store  the store check (includes/check.php)
 *   spins    7. Make spins        the other ready products in one press, the sum said first
 *
 * DONE IS READ FROM THE STORE, NOT FROM CLICKS (4.0): on every load the guide
 * asks the facts - a working key, a product ready, a 360 made, a placement
 * chosen, a look saved, a check without "Not working", a batch finished - so
 * a step done on its own tab is ticked here too. The guide's own memory is
 * one option for the whole store, optimi_360_spin_guide: when a step was set
 * aside or first seen done, the product the guide works on, the batch of
 * step 7, when the guide was finished or closed. Nothing is kept in the
 * browser.
 */

defined('ABSPATH') || exit;

use Optimi\Optimi360Spin\Client;

const OPTIMI_360_SPIN_GUIDE_OPTION = 'optimi_360_spin_guide';
const OPTIMI_360_SPIN_GUIDE_STEPS  = ['connect', 'photos', 'spin', 'place', 'look', 'check', 'spins'];

function optimi_360_spin_guide_hooks(): void
{
    add_action('admin_post_optimi_360_spin_guide', 'optimi_360_spin_guide_action');
    add_action('wp_ajax_optimi_360_spin_guide_ready', 'optimi_360_spin_guide_ready_ajax');
}

// -- the guide's memory ----------------------------------------------------------------------

function optimi_360_spin_guide(): array
{
    $g = get_option(OPTIMI_360_SPIN_GUIDE_OPTION, []);
    $g = is_array($g) ? $g : [];

    return [
        'done'        => is_array($g['done'] ?? null) ? array_map('intval', $g['done']) : [],
        'later'       => is_array($g['later'] ?? null) ? array_map('intval', $g['later']) : [],
        'product'     => (int) ($g['product'] ?? 0),
        'batch'       => is_array($g['batch'] ?? null) ? $g['batch'] : [],
        'confirmed'   => (int) ($g['confirmed'] ?? 0),
        'finished_at' => (int) ($g['finished_at'] ?? 0),
        'closed_at'   => (int) ($g['closed_at'] ?? 0),
    ];
}

function optimi_360_spin_guide_save(array $g): void
{
    update_option(OPTIMI_360_SPIN_GUIDE_OPTION, $g, false);
    optimi_360_spin_guide_steps(true);
}

/** A step that is done on its own screen (the look saved, the check without a red row): its time, no longer set aside. */
function optimi_360_spin_guide_mark(string $step): void
{
    if (!in_array($step, OPTIMI_360_SPIN_GUIDE_STEPS, true)) {
        return;
    }
    $g = optimi_360_spin_guide();
    $g['done'][$step] = $g['done'][$step] ?? time();
    unset($g['later'][$step]);
    optimi_360_spin_guide_save($g);
}

function optimi_360_spin_guide_names(): array
{
    return [
        'connect' => __('Connect', 'optimi-360-spin'),
        'photos'  => __('Mark your photos', 'optimi-360-spin'),
        'spin'    => __('Your first 360', 'optimi-360-spin'),
        'place'   => __('Place it', 'optimi-360-spin'),
        'look'    => __('Make it yours', 'optimi-360-spin'),
        'check'   => __('Check your store', 'optimi-360-spin'),
        'spins'   => __('Create 360s', 'optimi-360-spin'),
    ];
}

/** The owner looked at a product's photos and said they are right (step 2's press, or the product box's): step 2 is done. */
function optimi_360_spin_guide_confirmed(): void
{
    $g = optimi_360_spin_guide();
    if ($g['confirmed'] === 0) {
        $g['confirmed'] = time();
        optimi_360_spin_guide_save($g);
    }
}

/**
 * Step 7's batch and where it stands: [total, open, ready, failed, done].
 * The batch of includes/batch.php; a 0.3.0 store's own step-7 record counts
 * too, so an update never un-ticks a step.
 */
function optimi_360_spin_guide_batch_counts(array $legacy): array
{
    $b = optimi_360_spin_batch();
    if ($b !== null) {
        $c = optimi_360_spin_batch_counts($b);

        return ['total' => $c['total'] - $c['skipped'], 'open' => $c['open'] + $c['line'] + $c['credits'], 'ready' => $c['made'], 'failed' => $c['failed'], 'done' => $b['done_at'] > 0];
    }
    $ids = array_map('intval', (array) ($legacy['ids'] ?? []));
    $out = ['total' => count($ids), 'open' => 0, 'ready' => 0, 'failed' => 0, 'done' => false];
    foreach ($ids as $id) {
        $s = optimi_360_spin_standing($id)['state'];
        if (in_array($s, ['failed', 'needs'], true)) {
            $out['failed']++;
        } elseif (in_array($s, ['live', 'hidden', 'wait', 'look'], true)) {
            $out['ready']++;
        } else {
            $out['open']++;
        }
    }
    $out['done'] = $out['total'] > 0 && $out['open'] === 0;

    return $out;
}

/** Is there a 360 of the store made at all (in use, or a result to look at)? The newest such product, or 0. */
function optimi_360_spin_guide_made(): int
{
    foreach (optimi_360_spin_products_by('live', 1) as $id) {
        return (int) $id;
    }
    foreach (optimi_360_spin_products_by('wait', 5) as $id) {
        if (optimi_360_spin_results((int) $id) !== []) {
            return (int) $id;
        }
    }

    return 0;
}

/**
 * The steps' states: [step => ['done', 'at', 'later', 'line' => the tick's words]].
 * $fresh forgets what this request read.
 */
function optimi_360_spin_guide_steps(bool $fresh = false): array
{
    static $steps = null;
    if ($fresh) {
        $steps = null;
        return [];
    }
    if ($steps !== null) {
        return $steps;
    }
    $g      = optimi_360_spin_guide();
    $keyed  = optimi_360_spin_settings()['key'] !== '';
    $state  = optimi_360_spin_state();
    $counts = optimi_360_spin_counts();
    $made   = optimi_360_spin_guide_made();
    $check  = optimi_360_spin_store_check_last();
    $batch  = optimi_360_spin_guide_batch_counts($g['batch']);

    $done = [
        'connect' => $keyed && !in_array($state['state'], [Client::STATE_KEY_REFUSED, 'not_connected'], true),
        'photos'  => $g['confirmed'] > 0,   // the owner's press, never our guess alone (review of 0.3.0)
        'spin'    => $made > 0,
        'place'   => optimi_360_spin_placement() !== '',
        'look'    => optimi_360_spin_look()['saved_at'] > 0,
        'check'   => $check !== null && (int) $check['bad'] === 0 && empty($check['rows']['browser']['pending']),
        'spins'   => $batch['total'] >= 2 && $batch['done'],
    ];
    $changed = false;
    $steps   = [];
    foreach (OPTIMI_360_SPIN_GUIDE_STEPS as $step) {
        if ($done[$step] && !isset($g['done'][$step])) {
            $g['done'][$step] = time();   // the first time it was seen done: the tick's date
            $changed = true;
        }
        $steps[$step] = [
            'done'  => $done[$step],
            'at'    => $done[$step] ? (int) ($g['done'][$step] ?? 0) : 0,
            'later' => !$done[$step] && isset($g['later'][$step]),
            'line'  => $done[$step] ? optimi_360_spin_guide_line($step, $made, $batch) : '',
        ];
    }
    if ($changed) {
        update_option(OPTIMI_360_SPIN_GUIDE_OPTION, $g, false);
    }

    return $steps;
}

/** A done step's ticked line (presentation plan 4.1-4.7). */
function optimi_360_spin_guide_line(string $step, int $made, array $batch): string
{
    switch ($step) {
        case 'connect':
            $check = optimi_360_spin_state()['check'];
            $plan  = is_string($check['plan']['name'] ?? null) ? $check['plan']['name'] : '';
            /* translators: %s: the plan's name, as the Optimi Portal names it */
            return $plan !== '' ? sprintf(__('Connected. %s plan.', 'optimi-360-spin'), $plan) : __('Connected.', 'optimi-360-spin');
        case 'photos':
            $ready = optimi_360_spin_counts()['ready'];
            /* translators: %s: number of products ready for a 360 */
            return $ready > 0 ? sprintf(_n('%s product is ready for a 360.', '%s products are ready for a 360.', $ready, 'optimi-360-spin'), optimi_360_spin_number($ready))
                : __('Your photos are marked.', 'optimi-360-spin');
        case 'spin':
            // This product's FIRST 360 - the one step 3 made - not a later take's time (gate 0.4.2, POLISH 6).
            $pid  = optimi_360_spin_guide_product();
            $secs = $pid > 0 ? optimi_360_spin_first_made($pid) : 0;
            if ($secs === 0 && $made > 0) {
                $secs = optimi_360_spin_first_made($made);
            }
            if ($secs === 0) {
                // A 360 made before 0.4.3 kept no first time: the oldest take this site still holds.
                foreach ([$pid, $made] as $id) {
                    $all = $id > 0 ? array_filter(array_merge(optimi_360_spin_results($id), [optimi_360_spin_live($id)])) : [];
                    usort($all, static fn (array $a, array $b): int => (int) ($a['made_at'] ?? 0) <=> (int) ($b['made_at'] ?? 0));
                    if ($all !== [] && (int) ($all[0]['made_seconds'] ?? 0) > 0) {
                        $secs = (int) $all[0]['made_seconds'];
                        break;
                    }
                }
            }
            if ($secs > 0) {
                /* translators: %s: a duration, "3 min 10" */
                return sprintf(__('Your first 360 is ready. Made in %s.', 'optimi-360-spin'), optimi_360_spin_duration($secs));
            }

            return __('Your first 360 is ready.', 'optimi-360-spin');
        case 'place':
            return optimi_360_spin_placement_where();
        case 'look':
            return optimi_360_spin_look_line();
        case 'check':
            return optimi_360_spin_store_check_line();
        case 'spins':
            $live = optimi_360_spin_counts()['live'];
            /* translators: %s: 360s made in the batch */
            return sprintf(_n('%s 360 made.', '%s 360s made.', $batch['ready'], 'optimi-360-spin'), optimi_360_spin_number($batch['ready'])) . ' '
                /* translators: %s: products whose 360 shows on the store */
                . sprintf(_n('%s product turns on your store.', '%s products turn on your store.', $live, 'optimi-360-spin'), optimi_360_spin_number($live));
    }

    return '';
}

/** The first step that is neither done nor set aside, or null. */
function optimi_360_spin_guide_now(): ?string
{
    foreach (optimi_360_spin_guide_steps() as $step => $s) {
        if (!$s['done'] && !$s['later']) {
            return $step;
        }
    }

    return null;
}

/** [done, all] */
function optimi_360_spin_guide_progress(): array
{
    $steps = optimi_360_spin_guide_steps();

    return [count(array_filter($steps, static fn (array $s): bool => $s['done'])), count($steps)];
}

/** Over: every step done or set aside, or the owner closed it. */
function optimi_360_spin_guide_over(): bool
{
    $g = optimi_360_spin_guide();
    if ($g['closed_at'] > 0) {
        return true;
    }
    if (optimi_360_spin_guide_now() === null) {
        if ($g['finished_at'] === 0) {
            $g['finished_at'] = time();
            update_option(OPTIMI_360_SPIN_GUIDE_OPTION, $g, false);
        }
        return true;
    }

    return false;
}

/** The tab shows while the guide runs and for seven days after (4.0). */
function optimi_360_spin_guide_tab_shown(): bool
{
    if (!optimi_360_spin_guide_over()) {
        return true;
    }
    $g = optimi_360_spin_guide();

    return max($g['finished_at'], $g['closed_at']) > time() - 7 * DAY_IN_SECONDS;
}

/** The step the page shows: the one asked for, or the first open one, or "done". */
function optimi_360_spin_guide_current(): string
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which step to show, compared with a fixed list.
    $asked = isset($_GET['step']) ? sanitize_key(wp_unslash((string) $_GET['step'])) : '';
    if (in_array($asked, OPTIMI_360_SPIN_GUIDE_STEPS, true) || $asked === 'done') {
        return $asked;
    }

    return optimi_360_spin_guide_now() ?? 'done';
}

/** The step after this one, or null after the last. */
function optimi_360_spin_guide_after(string $step): ?string
{
    $i = array_search($step, OPTIMI_360_SPIN_GUIDE_STEPS, true);

    return $i === false ? null : (OPTIMI_360_SPIN_GUIDE_STEPS[$i + 1] ?? null);
}

// -- the product the guide works on ------------------------------------------------------------

/**
 * Steps 2 and 3 work on one product: the one the owner chose, else the best
 * candidate - a product ready for a 360 with the best photos, else a product
 * with two photos or more, else one with a single photo. 0 when the store has
 * no product with a photo.
 */
function optimi_360_spin_guide_product(): int
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which product to show; checked below.
    $asked = isset($_GET['product']) ? absint($_GET['product']) : 0;
    foreach ([$asked, optimi_360_spin_guide()['product']] as $id) {
        if ($id > 0 && get_post_type($id) === 'product' && current_user_can('edit_product', $id)) {
            return optimi_360_spin_spin_product($id);
        }
    }
    $made = optimi_360_spin_guide_made();
    if ($made > 0) {
        return $made;
    }
    foreach (array_keys(optimi_360_spin_open_jobs()) as $id) {
        $job = optimi_360_spin_job((int) $id);
        if ($job !== null && $job['kind'] !== 'label') {
            return (int) $id;
        }
    }
    $pick = optimi_360_spin_picks(1);
    if ($pick !== []) {
        return (int) $pick[0]['id'];
    }
    // The newest Not ready product that has photos (Ready ones were offered by the picks just before), else the newest
    // one waiting for a back photo: one indexed query each, no photo ids.
    $q = new WP_Query(['post_type' => 'product', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => 1, 'orderby' => 'ID',
        'order' => 'DESC', 'no_found_rows' => true, 'update_post_meta_cache' => false, 'update_post_term_cache' => false,
        'meta_query' => [['key' => OPTIMI_360_SPIN_READY_META, 'value' => 'not'],
            ['key' => OPTIMI_360_SPIN_SCAN_META, 'value' => 's:1:"n";i:0;', 'compare' => 'NOT LIKE']]]);
    if ($q->posts !== []) {
        return (int) $q->posts[0];
    }
    $back = optimi_360_spin_products_by('back', 1);

    return $back !== [] ? (int) $back[0] : 0;
}

// -- the guide's presses ----------------------------------------------------------------------------

/**
 * later (Skip for now), close, reopen, product (choose another), views
 * (These are right), show (Use this 360). Step 7's presses are the
 * batch's own (includes/batch.php).
 */
function optimi_360_spin_guide_action(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Only an administrator can do this.', 'optimi-360-spin'));
    }
    check_admin_referer('optimi_360_spin_guide');
    $do   = isset($_POST['do']) ? sanitize_key(wp_unslash((string) $_POST['do'])) : '';
    $step = isset($_POST['step']) ? sanitize_key(wp_unslash((string) $_POST['step'])) : '';
    $pid  = isset($_POST['product']) ? absint($_POST['product']) : 0;
    $g    = optimi_360_spin_guide();
    $go   = ['step' => $step];

    switch ($do) {
        case 'later':
            if (in_array($step, OPTIMI_360_SPIN_GUIDE_STEPS, true) && $step !== 'connect') {
                $g['later'][$step] = time();
                if ($step === 'spins') {
                    $g['closed_at'] = time();   // "I'll do this later" closes the guide (4.7)
                }
                optimi_360_spin_guide_save($g);
                $go = ['step' => optimi_360_spin_guide_now() ?? 'done'];
            }
            break;
        case 'close':
            $g['closed_at'] = time();
            optimi_360_spin_guide_save($g);
            wp_safe_redirect(optimi_360_spin_tab_url('home'));
            exit;
        case 'reopen':
            $g['closed_at']   = 0;
            $g['finished_at'] = 0;
            $g['later']       = [];
            optimi_360_spin_guide_save($g);
            $go = [];
            break;
        case 'product':
            if ($pid > 0 && get_post_type($pid) === 'product' && current_user_can('edit_product', $pid)) {
                $g['product'] = optimi_360_spin_spin_product($pid);
                optimi_360_spin_guide_save($g);
            }
            $go = ['step' => 'photos'];
            break;
        case 'views':
            $pid = optimi_360_spin_spin_product($pid);
            $product = $pid > 0 && current_user_can('edit_product', $pid) ? wc_get_product($pid) : null;
            if ($product instanceof WC_Product) {
                $ids    = optimi_360_spin_photo_ids($product);
                $posted = isset($_POST['views']) && is_array($_POST['views']) ? map_deep(wp_unslash($_POST['views']), 'sanitize_key') : [];
                $views  = optimi_360_spin_views_save($pid, $posted, $ids);
                optimi_360_spin_scan_product($pid);   // flushes the kept counts when its verdict changed
                $g['product'] = $pid;
                if (optimi_360_spin_readiness($views)['ok'] && $g['confirmed'] === 0) {
                    $g['confirmed'] = time();   // "These are right": the owner looked (plan 4.2)
                }
                optimi_360_spin_guide_save($g);
                $go = optimi_360_spin_readiness($views)['ok'] ? ['step' => 'spin'] : ['step' => 'photos', 'saved' => 1];
            }
            break;
        case 'show':
            $pid     = optimi_360_spin_spin_product($pid);
            $results = $pid > 0 && current_user_can('edit_product', $pid) ? optimi_360_spin_results($pid) : [];
            if ($results !== [] && optimi_360_spin_use_result($pid, (string) $results[0]['job_id'])) {
                $go = optimi_360_spin_placement() === '' ? ['step' => 'place', 'first' => 1] : ['step' => 'spin', 'shown' => 1];
            }
            break;
    }
    wp_safe_redirect(optimi_360_spin_tab_url('guide', $go));
    exit;
}

/** Step 2's readiness line, live as the owner marks (nothing is saved, nothing is sent). */
function optimi_360_spin_guide_ready_ajax(): void
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(null, 403);
    }
    check_ajax_referer('optimi_360_spin_guide_ready', 'nonce');
    $pid     = isset($_POST['product']) ? optimi_360_spin_spin_product(absint($_POST['product'])) : 0;
    $product = $pid > 0 ? wc_get_product($pid) : null;
    if (!$product instanceof WC_Product) {
        wp_send_json_error(null, 400);
    }
    $ids    = optimi_360_spin_photo_ids($product);
    $posted = isset($_POST['views']) && is_array($_POST['views']) ? map_deep(wp_unslash($_POST['views']), 'sanitize_key') : [];
    $views  = [];
    foreach ($ids as $id) {
        $v = (string) ($posted[$id] ?? 'skip');
        $views[$id] = in_array($v, OPTIMI_360_SPIN_VIEWS, true) ? $v : 'skip';
    }

    wp_send_json_success(optimi_360_spin_readiness($views));
}

/** One small form with one guide button. */
function optimi_360_spin_guide_button(string $do, string $step, string $label, string $class = 'button optimi-btn-quiet', array $extra = []): void
{
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="optimi-inline-form">
        <?php wp_nonce_field('optimi_360_spin_guide'); ?>
        <input type="hidden" name="action" value="optimi_360_spin_guide">
        <input type="hidden" name="do" value="<?php echo esc_attr($do); ?>">
        <input type="hidden" name="step" value="<?php echo esc_attr($step); ?>">
        <?php foreach ($extra as $name => $value) : ?>
            <input type="hidden" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr((string) $value); ?>">
        <?php endforeach; ?>
        <button type="submit" class="<?php echo esc_attr($class); ?>"><?php echo esc_html($label); ?></button>
    </form>
    <?php
}

// -- the page ------------------------------------------------------------------------------------

/** Home's line while the guide is unfinished: "Setup: 4 of 7 done. Next: Place it." (4.0) */
function optimi_360_spin_render_guide_line(): void
{
    if (optimi_360_spin_guide_over()) {
        return;
    }
    [$done, $all] = optimi_360_spin_guide_progress();
    $now = optimi_360_spin_guide_now();
    if ($now === null) {
        return;
    }
    ?>
    <div class="optimi-card optimi-guide-line">
        <p><?php
            /* translators: 1: steps done, 2: all steps, 3: the next step's name */
            echo esc_html(sprintf(__('Setup: %1$s of %2$s done. Next: %3$s.', 'optimi-360-spin'), optimi_360_spin_number($done), optimi_360_spin_number($all), optimi_360_spin_guide_names()[$now])); ?></p>
        <a class="button" href="<?php echo esc_url(optimi_360_spin_tab_url('guide', ['step' => $now])); ?>"><?php esc_html_e('Continue setup', 'optimi-360-spin'); ?></a>
    </div>
    <?php
}

function optimi_360_spin_render_guide(): void
{
    $steps   = optimi_360_spin_guide_steps();
    $names   = optimi_360_spin_guide_names();
    $current = optimi_360_spin_guide_current();
    $now     = optimi_360_spin_guide_now();
    $over    = optimi_360_spin_guide_over();
    [$done, $all] = optimi_360_spin_guide_progress();
    $index   = array_search($current, OPTIMI_360_SPIN_GUIDE_STEPS, true);
    optimi_360_spin_render_tab_head('guide');
    ?>
    <div class="optimi-guide">
        <nav class="optimi-guide-list" aria-label="<?php esc_attr_e('Setup guide', 'optimi-360-spin'); ?>">
            <details class="optimi-guide-nav" open data-optimi-guide-nav>
                <summary><?php
                    if ($index !== false) {
                        /* translators: 1: the step's number, 2: how many steps, 3: the step's name */
                        echo esc_html(sprintf(__('Step %1$s of %2$s · %3$s', 'optimi-360-spin'), optimi_360_spin_number($index + 1), optimi_360_spin_number($all), $names[$current]));
                    } else {
                        esc_html_e('Setup is done.', 'optimi-360-spin');
                    } ?></summary>
                <ol>
                    <?php foreach ($steps as $step => $s) :
                        $mark  = $s['done'] ? 'done' : ($s['later'] ? 'later' : ($step === $now ? 'now' : 'todo'));
                        $words = ['done' => __('Done', 'optimi-360-spin'), 'later' => __('Later', 'optimi-360-spin'), 'now' => __('Now', 'optimi-360-spin'), 'todo' => __('Not started', 'optimi-360-spin')][$mark]; ?>
                        <li class="optimi-guide-step is-<?php echo esc_attr($mark); ?><?php echo $step === $current ? ' is-current' : ''; ?>">
                            <a class="optimi-guide-row" href="<?php echo esc_url(optimi_360_spin_tab_url('guide', ['step' => $step])); ?>"<?php echo $step === $current ? ' aria-current="step"' : ''; ?>>
                                <span class="optimi-guide-mark" aria-hidden="true"><?php echo $mark === 'done' ? '&#10003;' : ($mark === 'later' ? '&#9719;' : ($mark === 'now' ? '&#9679;' : '&#9675;')); ?></span>
                                <span class="optimi-guide-name"><?php echo esc_html($names[$step]); ?></span>
                                <span class="optimi-guide-state"><span class="optimi-sr"><?php echo esc_html($words); ?>: </span><?php echo esc_html($s['done'] && $s['line'] !== '' ? $s['line'] : $words); ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <?php if (!$over) : ?>
                    <p class="optimi-under"><?php
                        /* translators: 1: steps done, 2: all steps */
                        echo esc_html(sprintf(__('%1$s of %2$s done.', 'optimi-360-spin'), optimi_360_spin_number($done), optimi_360_spin_number($all))); ?></p>
                    <?php optimi_360_spin_guide_button('close', '', __('Close the guide', 'optimi-360-spin'), 'button-link'); ?>
                    <p class="optimi-under"><?php esc_html_e('After you close it, you\'ll find it at the foot of every tab.', 'optimi-360-spin'); ?></p>
                <?php endif; ?>
            </details>
        </nav>
        <div class="optimi-guide-panel">
            <?php
            switch ($current) {
                case 'connect':
                    optimi_360_spin_render_step_connect();
                    break;
                case 'photos':
                    optimi_360_spin_render_step_photos();
                    break;
                case 'spin':
                    optimi_360_spin_render_step_spin();
                    break;
                case 'place':
                    optimi_360_spin_render_step_head('place', __('Choose where the 360 shows.', 'optimi-360-spin'),
                        __('Nothing shows on your store until you choose. Your theme stays as it is.', 'optimi-360-spin'));
                    optimi_360_spin_render_placement('guide');
                    optimi_360_spin_render_step_foot('place');
                    break;
                case 'look':
                    optimi_360_spin_render_step_head('look', __('Make it look like your store.', 'optimi-360-spin'),
                        __('The 360 should look like part of your store, not like a plugin.', 'optimi-360-spin'));
                    optimi_360_spin_render_look('guide');
                    optimi_360_spin_render_step_foot('look');
                    break;
                case 'check':
                    optimi_360_spin_render_step_head('check', __('Check your store.', 'optimi-360-spin'),
                        __('One check. You see what works and what to do.', 'optimi-360-spin'));
                    optimi_360_spin_render_store_check('guide');
                    optimi_360_spin_render_step_foot('check');
                    break;
                case 'spins':
                    optimi_360_spin_render_step_spins();
                    break;
                default:
                    optimi_360_spin_render_guide_done();
            }
            ?>
        </div>
    </div>
    <?php
}

/** A step's heading, its one sentence, and its tick with the day it was done. */
function optimi_360_spin_render_step_head(string $step, string $heading, string $lede): void
{
    $s = optimi_360_spin_guide_steps()[$step];
    ?>
    <div class="optimi-step-intro">
        <h3 class="optimi-step-title"><?php echo esc_html($heading); ?></h3>
        <p class="optimi-lede"><?php echo esc_html($lede); ?></p>
        <?php if ($s['done']) : ?>
            <p class="optimi-inline-result is-good" role="status"><span aria-hidden="true">&#10003;</span> <?php echo esc_html($s['line']); ?></p>
        <?php endif; ?>
    </div>
    <?php
}

/** A step's foot: the next step once it is done, "Skip for now" before. */
function optimi_360_spin_render_step_foot(string $step, string $skipLabel = ''): void
{
    $s    = optimi_360_spin_guide_steps()[$step];
    $next = optimi_360_spin_guide_after($step);
    $names = optimi_360_spin_guide_names();
    ?>
    <div class="optimi-step-foot">
        <?php if ($s['done']) : ?>
            <a class="button button-primary" href="<?php echo esc_url(optimi_360_spin_tab_url('guide', ['step' => $next ?? 'done'])); ?>"><?php
                /* translators: %s: the next step's name */
                echo esc_html($next !== null ? sprintf(__('Next: %s', 'optimi-360-spin'), $names[$next]) : __('Finish setup', 'optimi-360-spin')); ?></a>
        <?php elseif ($step !== 'connect') : ?>
            <?php optimi_360_spin_guide_button('later', $step, $skipLabel !== '' ? $skipLabel : __('Skip for now', 'optimi-360-spin')); ?>
        <?php endif; ?>
    </div>
    <?php
}

/** Steps 2 to 7 need a working key: the one sentence and the button to the fix (4.0). */
function optimi_360_spin_render_needs_connect(): bool
{
    if (optimi_360_spin_guide_steps()['connect']['done']) {
        return false;
    }
    echo '<p class="optimi-inline-result is-warn">' . esc_html__('This step needs a working license key first.', 'optimi-360-spin') . ' <a href="'
        . esc_url(optimi_360_spin_tab_url('guide', ['step' => 'connect'])) . '">' . esc_html__('Go to step 1', 'optimi-360-spin') . '</a></p>';

    return true;
}

// -- step 1 -----------------------------------------------------------------------------------------

function optimi_360_spin_render_step_connect(): void
{
    $state = optimi_360_spin_state();
    optimi_360_spin_render_step_head('connect', __('Connect your store.', 'optimi-360-spin'), __('A license key connects this website to your Optimi 360 Spin service.', 'optimi-360-spin'));
    if (!optimi_360_spin_guide_steps()['connect']['done']) {
        echo '<p class="optimi-inline-result is-bad">' . esc_html(optimi_360_spin_state_explanation((string) $state['state'], $state['code'], $state['site'])) . '</p>';
        if (optimi_360_spin_settings()['key'] === '') {
            // No key (0.5.1): the connect screen on Home, where EU or Global is chosen before anything is sent.
            echo '<p class="optimi-button-row"><a class="button button-primary" href="' . esc_url(optimi_360_spin_tab_url('home')) . '">' . esc_html__('Connect', 'optimi-360-spin') . '</a></p>';
        } else {
            optimi_360_spin_render_settings_form(true, '', 'guide');
        }
    } else {
        echo '<p class="optimi-under">' . esc_html__('Nothing else is needed here. Your license key, your plan and your credits are on the Plan and credits tab.', 'optimi-360-spin') . '</p>';
    }
    optimi_360_spin_render_step_foot('connect');
}

// -- step 2 -----------------------------------------------------------------------------------------

function optimi_360_spin_render_step_photos(): void
{
    optimi_360_spin_render_step_head('photos', __('Which photo is the front, which is the back?', 'optimi-360-spin'),
        __('A 360 needs a front and a back photo. Sides help. We fill in everything between them.', 'optimi-360-spin'));
    // Marking the sides runs on the store alone: it works without a key (0.5.1, how-to-build 5.2).
    $pid     = optimi_360_spin_guide_product();
    $product = $pid > 0 ? wc_get_product($pid) : null;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the finder's word, searched with WooCommerce's own search.
    $find    = isset($_GET['find']) ? sanitize_text_field(wp_unslash((string) $_GET['find'])) : '';
    ?>
    <div class="optimi-card">
        <?php if (!$product instanceof WC_Product) : ?>
            <p><?php esc_html_e('No product has a photo yet. Add a front and a back photo to a product, then come back here.', 'optimi-360-spin'); ?></p>
            <p><a class="button button-primary" href="<?php echo esc_url(admin_url('edit.php?post_type=product')); ?>"><?php esc_html_e('Go to your products', 'optimi-360-spin'); ?></a></p>
        <?php else :
            $ids   = optimi_360_spin_photo_ids($product);
            $info  = optimi_360_spin_views($pid, $ids);
            $views = $info['views'];
            $ready = optimi_360_spin_readiness($views);
            $name  = optimi_360_spin_plain_name($product);
            ?>
            <p class="optimi-under"><?php
                /* translators: 1: a product's name, 2: number of photos */
                echo esc_html(sprintf(_n('We picked %1$s: %2$s photo.', 'We picked %1$s: %2$s photos.', count($ids), 'optimi-360-spin'), $name, optimi_360_spin_number(count($ids)))); ?>
                <a href="#optimi-guide-find"><?php esc_html_e('Choose another product', 'optimi-360-spin'); ?></a></p>
            <?php if (count($ids) < 2) : ?>
                <p class="optimi-inline-result is-warn"><?php
                    /* translators: %s: a product's name */
                    echo esc_html(sprintf(__('%s has 1 photo. Add a back photo to the product\'s gallery, then mark it here.', 'optimi-360-spin'), $name)); ?></p>
                <p><a class="button button-primary" href="<?php echo esc_url((string) get_edit_post_link($pid, 'raw')); ?>"><?php esc_html_e('Open the product', 'optimi-360-spin'); ?></a></p>
            <?php else : ?>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-optimi-views data-product="<?php echo (int) $pid; ?>"
                      data-nonce="<?php echo esc_attr(wp_create_nonce('optimi_360_spin_guide_ready')); ?>">
                    <?php wp_nonce_field('optimi_360_spin_guide'); ?>
                    <input type="hidden" name="action" value="optimi_360_spin_guide">
                    <input type="hidden" name="do" value="views">
                    <input type="hidden" name="step" value="photos">
                    <input type="hidden" name="product" value="<?php echo (int) $pid; ?>">
                    <ul class="optimi-photos">
                        <?php foreach ($ids as $i => $id) : ?>
                            <li>
                                <?php echo wp_kses(wp_get_attachment_image($id, 'thumbnail', false, ['alt' => '', 'loading' => 'lazy']), optimi_360_spin_kses_allowed()); ?>
                                <label for="optimi-view-<?php echo (int) $id; ?>"><?php
                                    /* translators: %s: the photo's number, "2" */
                                    echo esc_html(sprintf(__('Photo %s', 'optimi-360-spin'), optimi_360_spin_number($i + 1))); ?></label>
                                <select id="optimi-view-<?php echo (int) $id; ?>" name="views[<?php echo (int) $id; ?>]">
                                    <?php foreach (OPTIMI_360_SPIN_VIEWS as $v) : ?>
                                        <option value="<?php echo esc_attr($v); ?>"<?php selected($views[$id] ?? 'skip', $v); ?>><?php echo esc_html($v === 'skip' ? __('Not for the 360', 'optimi-360-spin') : optimi_360_spin_view_label($v)); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="optimi-under"><?php esc_html_e('A photo taken from a corner: say which corner.', 'optimi-360-spin'); ?>
                        <?php if ($info['source'] !== 'owner') : ?> <strong><?php esc_html_e('We guessed. Check it.', 'optimi-360-spin'); ?></strong><?php endif; ?></p>
                    <p class="optimi-under"><?php esc_html_e('Right side: turn the product a quarter so the side on your right in the front photo faces you. Its front now points to your left. Left side: the same the other way round.', 'optimi-360-spin'); ?></p>
                    <p class="optimi-inline-result <?php echo $ready['ok'] ? 'is-good' : 'is-warn'; ?>" role="status" data-optimi-ready><?php echo esc_html($ready['text']); ?></p>
                    <p class="optimi-under"><?php esc_html_e('Look at each photo and its side. Pressing These are right saves your choice on the product; nothing is sent to Optimi.', 'optimi-360-spin'); ?></p>
                    <div class="optimi-step-foot">
                        <button type="submit" class="button button-primary"><?php esc_html_e('These are right', 'optimi-360-spin'); ?></button>
                    </div>
                </form>
            <?php endif; ?>
            <details class="optimi-fold" id="optimi-guide-find"<?php echo $find !== '' ? ' open' : ''; ?>>
                <summary><?php esc_html_e('Choose another product', 'optimi-360-spin'); ?></summary>
                <div class="optimi-fold-body">
                    <form class="optimi-find" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" role="search">
                        <input type="hidden" name="page" value="<?php echo esc_attr(OPTIMI_360_SPIN_PAGE); ?>">
                        <input type="hidden" name="tab" value="guide">
                        <input type="hidden" name="step" value="photos">
                        <label for="optimi-guide-find-q" class="optimi-sr"><?php esc_html_e('Find a product', 'optimi-360-spin'); ?></label>
                        <input type="search" id="optimi-guide-find-q" name="find" value="<?php echo esc_attr($find); ?>" placeholder="<?php esc_attr_e('Product name or SKU…', 'optimi-360-spin'); ?>">
                        <button type="submit" class="button"><?php esc_html_e('Find', 'optimi-360-spin'); ?></button>
                    </form>
                    <?php if ($find !== '') : $found = optimi_360_spin_find($find); ?>
                        <?php if ($found === []) : ?>
                            <p><?php
                                /* translators: %s: what the owner typed */
                                echo esc_html(sprintf(__('No product matches "%s".', 'optimi-360-spin'), $find)); ?></p>
                        <?php else : ?>
                            <ul class="optimi-rows">
                                <?php foreach ($found as $fid) : $fp = wc_get_product($fid); if (!$fp instanceof WC_Product) { continue; } ?>
                                    <li class="optimi-row"><?php echo wp_kses(optimi_360_spin_thumb($fp), optimi_360_spin_kses_allowed()); ?>
                                        <div class="optimi-row-t"><strong><?php echo esc_html(optimi_360_spin_plain_name($fp)); ?></strong><span><?php echo esc_html(optimi_360_spin_standing($fid)['label']); ?></span></div>
                                        <?php optimi_360_spin_guide_button('product', 'photos', __('Choose', 'optimi-360-spin'), 'button', ['product' => $fid]); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </details>
        <?php endif; ?>
    </div>
    <?php
    optimi_360_spin_render_step_foot('photos');
}

// -- step 3 -----------------------------------------------------------------------------------------

/** What Create the 360 costs, on its button: "(1 credit, 24 left)". */
function optimi_360_spin_guide_cost_label(array $left, int $count = 1): string
{
    if ($count === 1) {
        /* translators: %s: credits the owner has */
        return sprintf(__('Create the 360 (1 credit, %s left)', 'optimi-360-spin'), optimi_360_spin_number((int) $left['credits']));
    }

    /* translators: 1: number of 360s, 2: the credits they use, 3: the credits the owner has */
    return sprintf(_n('Create %1$s 360 (%2$s credit, %3$s left)', 'Create %1$s 360s (%2$s credits, %3$s left)', $count, 'optimi-360-spin'),
        optimi_360_spin_number($count), optimi_360_spin_number($count), optimi_360_spin_number((int) $left['credits']));
}

/** No spins: the card that says so, with the way to buy (never a greyed-out button; 4.3). */
function optimi_360_spin_render_no_spins(int $need): void
{
    ?>
    <div class="optimi-credits-card">
        <p><strong><?php
            /* translators: %s: credits needed */
            echo esc_html(sprintf(_n('This uses %s credit. You have 0.', 'This uses %s credits. You have 0.', $need, 'optimi-360-spin'), optimi_360_spin_number($need))); ?></strong></p>
        <p><a class="button button-primary" href="<?php echo esc_url(optimi_360_spin_app_url()); ?>" target="_blank" rel="noopener"><?php esc_html_e('Buy credits in the Optimi Portal', 'optimi-360-spin'); ?><span class="optimi-sr"> <?php esc_html_e('(opens in a new tab)', 'optimi-360-spin'); ?></span></a></p>
        <p class="optimi-under"><?php esc_html_e('One credit makes one 360. Checkout is in the Optimi Portal. Your new credits show here when you press Check connection on the Plan and credits tab.', 'optimi-360-spin'); ?></p>
    </div>
    <?php
}

function optimi_360_spin_render_step_spin(): void
{
    optimi_360_spin_render_step_head('spin', __('Your first 360.', 'optimi-360-spin'),
        __('One click, on one of your own products. You see it here, beside the photo it was made from.', 'optimi-360-spin'));
    if (optimi_360_spin_render_needs_connect()) {
        return;
    }
    $pid     = optimi_360_spin_guide_product();
    $product = $pid > 0 ? wc_get_product($pid) : null;
    $ready   = false;
    if ($product instanceof WC_Product) {
        $ready = optimi_360_spin_readiness(optimi_360_spin_views($pid, optimi_360_spin_photo_ids($product))['views'])['ok'];
    }
    $job     = $pid > 0 ? optimi_360_spin_job($pid) : null;
    $results = $pid > 0 ? optimi_360_spin_results($pid) : [];
    $live    = $pid > 0 ? optimi_360_spin_live($pid) : null;
    $open    = $job !== null && $job['kind'] !== 'label' && optimi_360_spin_phase_open((string) $job['phase']);
    $nonce   = $pid > 0 ? wp_create_nonce('optimi_360_spin_box_' . $pid) : '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: the 360 was just put in use.
    $shown   = !empty($_GET['shown']);

    echo '<div class="optimi-card">';
    if (!$product instanceof WC_Product || (!$ready && !$open && $results === [] && $live === null)) {
        echo '<p>' . esc_html__('No product is ready for a 360 yet. Mark the photos of one product first.', 'optimi-360-spin') . '</p>';
        echo '<p><a class="button button-primary" href="' . esc_url(optimi_360_spin_tab_url('guide', ['step' => 'photos'])) . '">' . esc_html__('Mark your photos', 'optimi-360-spin') . '</a></p>';
        echo '</div>';
        optimi_360_spin_render_step_foot('spin');
        return;
    }
    $name = optimi_360_spin_plain_name($product);
    if ($open) {
        $elapsed = max(0, time() - (int) ($job['submitted_at'] ?? time()));
        ?>
        <div class="optimi-making" data-optimi-wait data-product="<?php echo (int) $pid; ?>" data-nonce="<?php echo esc_attr($nonce); ?>"
             data-back="<?php echo esc_url(optimi_360_spin_tab_url('guide', ['step' => 'spin', 'product' => $pid])); ?>">
            <?php echo wp_kses(optimi_360_spin_thumb($product, 160), optimi_360_spin_kses_allowed()); ?>
            <div>
                <h4><?php echo esc_html($name); ?></h4>
                <p class="optimi-making-phase"><span class="optimi-dot is-busy is-pulse" aria-hidden="true"></span><span data-optimi-phase><?php echo esc_html(optimi_360_spin_box_status($pid)); ?></span>
                    · <span data-optimi-elapsed="<?php echo (int) $elapsed; ?>"><?php echo esc_html(optimi_360_spin_span($elapsed)); ?></span></p>
                <p class="optimi-under"><?php esc_html_e('You can leave this page. The 360 continues by itself; it shows here and on the Products tab when it is ready. If it fails, no credit is used.', 'optimi-360-spin'); ?></p>
            </div>
        </div>
        <?php
    } elseif ($results !== [] || $live !== null) {
        $r     = $results[0] ?? $live;
        $front = 0;
        foreach (optimi_360_spin_views_stored($pid) as $aid => $v) {
            if ($v === 'front') {
                $front = (int) $aid;
            }
        }
        $made = (int) ($r['made_seconds'] ?? 0) > 0
            /* translators: 1: a duration, "3 min 10", 2: number of photos */
            ? sprintf(_n('Made in %1$s from %2$s photo.', 'Made in %1$s from %2$s photos.', max(1, (int) ($r['photos'] ?? 2)), 'optimi-360-spin'), optimi_360_spin_duration((int) $r['made_seconds']), optimi_360_spin_number(max(1, (int) ($r['photos'] ?? 2))))
            : optimi_360_spin_made_line($r);
        ?>
        <?php if ($shown) : ?>
            <p class="optimi-inline-result is-good" role="status"><span aria-hidden="true">&#10003;</span> <?php echo esc_html(__('In use.', 'optimi-360-spin') . ' ' . optimi_360_spin_placement_where()); ?></p>
        <?php endif; ?>
        <div class="optimi-proof">
            <figure><figcaption><?php esc_html_e('Your photo', 'optimi-360-spin'); ?></figcaption>
                <?php echo wp_kses($front > 0 ? wp_get_attachment_image($front, 'large', false, ['alt' => '']) : optimi_360_spin_thumb($product, 300), optimi_360_spin_kses_allowed()); ?></figure>
            <figure><figcaption><?php esc_html_e('Your 360: drag it around', 'optimi-360-spin'); ?></figcaption>
                <?php echo wp_kses(optimi_360_spin_viewer_html($pid, 'preview', ['path' => $r['path'], 'viewer' => $r['viewer']]), optimi_360_spin_kses_allowed()); ?></figure>
        </div>
        <p class="optimi-under"><?php echo esc_html($made); ?></p>
        <?php if (($r['qa'] ?? 'pass') === 'look') : ?>
            <p class="optimi-inline-result is-warn"><?php esc_html_e('Our check saw a possible flaw. Turn it all the way around before you use it.', 'optimi-360-spin'); ?></p>
        <?php endif; ?>
        <div class="optimi-button-row">
            <?php if ($results !== []) : ?>
                <?php optimi_360_spin_guide_button('show', 'spin', __('Use this 360', 'optimi-360-spin'), 'button button-primary', ['product' => $pid]); ?>
            <?php endif; ?>
            <?php
            $offer = optimi_360_spin_offer(optimi_360_spin_facts($pid)['row'] ?? null, optimi_360_spin_views($pid, optimi_360_spin_photo_ids($product))['views']);
            if (in_array($offer['mode'], ['take', 'reshoot'], true) && optimi_360_spin_can_spend($pid)) : ?>
                <button type="button" class="button" data-optimi-create="<?php echo (int) $pid; ?>" data-do="take" data-nonce="<?php echo esc_attr($nonce); ?>"><?php
                    /* translators: 1: extra takes left, 2: extra takes per spin */
                    echo esc_html(sprintf(__('Try another take (%1$s of %2$s left)', 'optimi-360-spin'), optimi_360_spin_number($offer['left']), optimi_360_spin_number($offer['per']))); ?></button>
            <?php endif; ?>
            <a class="button optimi-btn-quiet" href="<?php echo esc_url((string) get_edit_post_link($pid, 'raw') . '#optimi-360-spin'); ?>"><?php esc_html_e('Open the product', 'optimi-360-spin'); ?></a>
            <p class="optimi-pick-msg" role="status"></p>
        </div>
        <?php if (in_array($offer['mode'], ['take', 'reshoot'], true)) : ?>
            <p class="optimi-under"><?php esc_html_e('An extra take uses no credit: a new 360 from the same photos, with a different result. You pick the one you like.', 'optimi-360-spin'); ?></p>
        <?php endif; ?>
        <?php if ($results !== []) : ?>
            <p class="optimi-under"><?php esc_html_e('Nothing shows on your store until you press Use this 360.', 'optimi-360-spin'); ?></p>
        <?php endif; ?>
        <?php
    } else {
        $left    = optimi_360_spin_credits_left();
        $have    = (int) $left['credits'];
        $failed  = $job !== null && $job['kind'] !== 'label' && $job['phase'] === 'failed';
        $offer   = optimi_360_spin_offer(optimi_360_spin_facts($pid)['row'] ?? null, optimi_360_spin_views($pid, optimi_360_spin_photo_ids($product))['views']);
        ?>
        <?php if ($failed) : ?>
            <p class="optimi-inline-result is-bad" role="status"><?php
                /* translators: %s: a product's name */
                echo esc_html(sprintf(__('Not working. The 360 for %s failed. No credit was used.', 'optimi-360-spin'), $name) . ' ' . optimi_360_spin_fail_reason_line($job)); ?></p>
        <?php endif; ?>
        <div class="optimi-first-spin">
            <div class="optimi-first-spin-own">
                <?php echo wp_kses(optimi_360_spin_thumb($product, 160), optimi_360_spin_kses_allowed()); ?>
                <div>
                    <h4><?php echo esc_html($name); ?></h4>
                    <p class="optimi-under"><?php esc_html_e('Ready for a 360.', 'optimi-360-spin'); ?> <a href="<?php echo esc_url(optimi_360_spin_tab_url('guide', ['step' => 'photos'])); ?>"><?php esc_html_e('Choose another product', 'optimi-360-spin'); ?></a></p>
                    <?php if ($offer['mode'] !== 'spin') : ?>
                        <p><a class="button button-primary" href="<?php echo esc_url((string) get_edit_post_link($pid, 'raw') . '#optimi-360-spin'); ?>"><?php esc_html_e('Open the product', 'optimi-360-spin'); ?></a></p>
                    <?php elseif ($left['credits'] !== null && $have <= 0) : ?>
                        <?php optimi_360_spin_render_no_spins(1); ?>
                    <?php elseif (optimi_360_spin_can_spend($pid)) : ?>
                        <div class="optimi-button-row">
                            <button type="button" class="button button-primary button-hero" data-optimi-create="<?php echo (int) $pid; ?>" data-nonce="<?php echo esc_attr($nonce); ?>"><?php echo esc_html($left['credits'] === null ? __('Create the 360', 'optimi-360-spin') : optimi_360_spin_guide_cost_label($left)); ?></button>
                            <p class="optimi-pick-msg" role="status"></p>
                        </div>
                        <p class="optimi-under"><?php esc_html_e('It takes a few minutes. A 360 that fails uses no credit. Nothing shows on your store until you say so.', 'optimi-360-spin'); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <figure class="optimi-first-spin-sample"><figcaption><?php esc_html_e('Our sample, made the same way from two photos. Drag it.', 'optimi-360-spin'); ?></figcaption>
                <?php echo wp_kses(optimi_360_spin_sample_viewer_html(), optimi_360_spin_kses_allowed()); ?></figure>
        </div>
        <?php
    }
    echo '</div>';
    optimi_360_spin_render_step_foot('spin');
}

// -- step 7 -----------------------------------------------------------------------------------------

function optimi_360_spin_render_step_spins(): void
{
    optimi_360_spin_render_step_head('spins', __('Make 360s for your ready products.', 'optimi-360-spin'),
        __('From one 360 to your whole catalog. You see the cost once, before anything is sent.', 'optimi-360-spin'));
    if (optimi_360_spin_render_needs_connect()) {
        return;
    }
    $left  = optimi_360_spin_credits_left();
    $have  = (int) $left['credits'];
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: the card to confirm (nothing is sent before its own press).
    $confirm = isset($_GET['confirm']) ? array_values(array_filter(array_map('absint', explode(',', sanitize_text_field(wp_unslash((string) $_GET['confirm'])))))) : [];
    $batch = optimi_360_spin_batch();

    // The same cards as the Products tab (includes/batch.php): one implementation.
    if ($batch !== null && ($batch['done_at'] === 0 || $confirm === [])) {
        optimi_360_spin_render_batch_card('guide');
    }
    if ($confirm !== [] && ($batch === null || $batch['done_at'] > 0)) {
        optimi_360_spin_render_batch_confirm($confirm, 'guide');
        optimi_360_spin_render_step_foot('spins', __('I\'ll do this later', 'optimi-360-spin'));
        return;
    }
    if ($batch !== null && $batch['done_at'] === 0) {
        optimi_360_spin_render_step_foot('spins', __('I\'ll do this later', 'optimi-360-spin'));
        return;
    }

    // The number is the kept one Home shows; the rows are the first 50 of them. The confirmation card judges each
    // product when the owner presses (batch.php), so nothing is read here beyond the rows on screen.
    $total = (int) optimi_360_spin_counts()['ready'];
    $ready = $total > 0 ? optimi_360_spin_products_by('ready', OPTIMI_360_SPIN_BATCH_CAP) : [];
    echo '<div class="optimi-card">';
    if ($ready === []) {
        echo '<p>' . esc_html__('No other product is ready for a 360 right now. A product needs a front and a back photo; the Products tab shows which ones need what.', 'optimi-360-spin') . '</p>';
        echo '<p><a class="button" href="' . esc_url(optimi_360_spin_tab_url('products')) . '">' . esc_html__('Open the Products tab', 'optimi-360-spin') . '</a></p>';
    } elseif ($left['credits'] !== null && $have <= 0) {
        /* translators: %s: number of products ready */
        echo '<p>' . esc_html(sprintf(_n('%s product is ready for a 360.', '%s products are ready for a 360.', $total, 'optimi-360-spin'), optimi_360_spin_number($total))) . '</p>';
        optimi_360_spin_render_no_spins($total);
    } else {
        optimi_360_spin_prime_photos($ready);
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php wp_nonce_field('optimi_360_spin_batch'); ?>
            <input type="hidden" name="action" value="optimi_360_spin_batch">
            <input type="hidden" name="do" value="confirm">
            <input type="hidden" name="back" value="guide">
            <p><?php
                /* translators: %s: number of products ready */
                echo esc_html(sprintf(_n('%s product is ready. 360s are made one at a time; you can leave in the meantime.', '%s products are ready. 360s are made one at a time; you can leave in the meantime.', $total, 'optimi-360-spin'), optimi_360_spin_number($total))); ?></p>
            <ul class="optimi-rows optimi-pick-list">
                <?php foreach ($ready as $id) : $p = wc_get_product($id); if (!$p instanceof WC_Product) { continue; } ?>
                    <li class="optimi-row"><label class="optimi-row-check"><input type="checkbox" name="ids[]" value="<?php echo (int) $id; ?>" checked>
                        <span class="optimi-sr"><?php echo esc_html(optimi_360_spin_plain_name($p)); ?></span></label>
                        <?php echo wp_kses(optimi_360_spin_thumb($p), optimi_360_spin_kses_allowed()); ?>
                        <div class="optimi-row-t"><strong><?php echo esc_html(optimi_360_spin_plain_name($p)); ?></strong><span><?php echo esc_html(optimi_360_spin_standing($id)['line']); ?></span></div></li>
                <?php endforeach; ?>
            </ul>
            <?php if ($total > OPTIMI_360_SPIN_BATCH_CAP) : ?>
                <p class="optimi-under"><?php esc_html_e('The first 50 are listed. The Products tab has the rest.', 'optimi-360-spin'); ?></p>
            <?php endif; ?>
            <div class="optimi-step-foot">
                <button type="submit" class="button button-primary"><?php echo esc_html($left['credits'] === null ? __('Next', 'optimi-360-spin') : optimi_360_spin_guide_cost_label($left, count($ready))); ?></button>
                <span class="optimi-under"><?php esc_html_e('You see the cost once more before anything is sent.', 'optimi-360-spin'); ?></span>
            </div>
        </form>
        <p class="optimi-under"><a href="<?php echo esc_url(optimi_360_spin_tab_url('products')); ?>"><?php esc_html_e('Open the Products tab', 'optimi-360-spin'); ?></a></p>
        <?php
    }
    echo '</div>';
    optimi_360_spin_render_step_foot('spins', __('I\'ll do this later', 'optimi-360-spin'));
}

/** All seven done or set aside. */
function optimi_360_spin_render_guide_done(): void
{
    ?>
    <div class="optimi-card optimi-guide-done">
        <h3 class="optimi-step-title"><?php esc_html_e('Setup is done.', 'optimi-360-spin'); ?></h3>
        <p><?php esc_html_e('Your products turn. You\'ll find the guide at the foot of every tab.', 'optimi-360-spin'); ?></p>
        <p><a class="button button-primary" href="<?php echo esc_url(optimi_360_spin_tab_url('home')); ?>"><?php esc_html_e('Go to Home', 'optimi-360-spin'); ?></a>
            <?php if (optimi_360_spin_guide()['later'] !== []) : ?>
                <?php optimi_360_spin_guide_button('reopen', '', __('Show the skipped steps again', 'optimi-360-spin'), 'button optimi-btn-quiet'); ?>
            <?php endif; ?></p>
    </div>
    <?php
}
