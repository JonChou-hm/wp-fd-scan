<?php
/**
 * Bulk 360s (presentation plan 4.7, 7.4, 8.4, 13.2): ONE implementation for
 * the Products tab and step 7 of the Setup guide - the same confirmation
 * card, the same press, the same line, the same batch card.
 *
 * THE LINE. Pressing "Create N 360s" on the card puts the products in a line
 * on this website (product meta `_optimi_360_spin_queue`, state `line`, in
 * the order shown) and sends the first one. The rest go one at a time: the
 * next is sent only when the one before has ended (ready or failed), by the
 * one poller (includes/jobs.php) or by the batch card while it is open. Never
 * more are sent than the owner holds spins for: the card already marks the
 * rest `credits` ("Waiting for credits"), and before every send the newest
 * balance is read again - at 0 the rest of the line moves to `credits` too,
 * with its sentence, never dropped in silence. When credits come back (a pack
 * bought in the Optimi Portal shows on the next `check`), the waiting
 * products go back in the line and continue by themselves, as the card said.
 *
 * THE BATCH is one option, `optimi_360_spin_batch`: its products, who
 * pressed, in which language, when it started, stopped and finished, and
 * whether its email went. One batch at a time; a finished batch card stays
 * until the owner closes it or presses for a new one.
 *
 * THE EMAIL (13.2) is off by default (Settings), one per batch, sent by this
 * website's own wp_mail to the person who pressed, in the language of their
 * plugin screens. No price, no upgrade line, no link to Optimi.
 */

defined('ABSPATH') || exit;

const OPTIMI_360_SPIN_BATCH_OPTION = 'optimi_360_spin_batch';
const OPTIMI_360_SPIN_QUEUE_META   = '_optimi_360_spin_queue';
const OPTIMI_360_SPIN_BATCH_CAP    = 50;    // at most this many in one batch (plan 7.4: "We take 50 at a time.")

function optimi_360_spin_batch_hooks(): void
{
    if (is_admin()) {
        add_action('admin_post_optimi_360_spin_batch', 'optimi_360_spin_batch_action');
        add_action('wp_ajax_optimi_360_spin_batch_tick', 'optimi_360_spin_batch_tick');
    }
}

// -- the record -------------------------------------------------------------------------------

/** The batch, running or finished and not closed yet; null when there is none. */
function optimi_360_spin_batch(): ?array
{
    $b = get_option(OPTIMI_360_SPIN_BATCH_OPTION, null);
    if (!is_array($b) || !is_array($b['ids'] ?? null) || $b['ids'] === []) {
        return null;
    }

    return [
        'id'      => (string) ($b['id'] ?? ''),
        'ids'     => array_values(array_map('intval', $b['ids'])),
        'at'      => (int) ($b['at'] ?? 0),
        'user'    => (int) ($b['user'] ?? 0),
        'locale'  => is_string($b['locale'] ?? null) ? $b['locale'] : 'en_US',
        'stopped' => (int) ($b['stopped'] ?? 0),
        'done_at' => (int) ($b['done_at'] ?? 0),
        'mailed'  => (int) ($b['mailed'] ?? 0),
        'skipped' => array_values(array_map('intval', (array) ($b['skipped'] ?? []))),
        'over'    => (int) ($b['over'] ?? 0),
    ];
}

function optimi_360_spin_batch_save(?array $b): void
{
    if ($b === null) {
        delete_option(OPTIMI_360_SPIN_BATCH_OPTION);
        return;
    }
    update_option(OPTIMI_360_SPIN_BATCH_OPTION, $b, false);
}

/** A product's place in the line: ['state' => line|credits, 'batch', 'pos', 'at'], or null. */
function optimi_360_spin_queued(int $productId): ?array
{
    $q = get_post_meta($productId, OPTIMI_360_SPIN_QUEUE_META, true);

    return is_array($q) && in_array($q['state'] ?? null, ['line', 'credits'], true) ? $q : null;
}

function optimi_360_spin_queue_set(int $productId, ?array $q): void
{
    if ($q === null) {
        delete_post_meta($productId, OPTIMI_360_SPIN_QUEUE_META);
    } else {
        update_post_meta($productId, OPTIMI_360_SPIN_QUEUE_META, $q);
    }
    optimi_360_spin_counts_flush();
}

/** The products in one state of the line, in their order. Read from the table: the poller and a press may both write. */
function optimi_360_spin_queue_ids(string $state): array
{
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT post_id, meta_value FROM %i WHERE meta_key = %s',
        $wpdb->postmeta,
        OPTIMI_360_SPIN_QUEUE_META
    ), ARRAY_A);
    $out = [];
    foreach (is_array($rows) ? $rows : [] as $row) {
        $q = maybe_unserialize($row['meta_value']);
        if (is_array($q) && ($q['state'] ?? null) === $state) {
            $out[(int) $row['post_id']] = (int) ($q['pos'] ?? 0);
        }
    }
    asort($out);

    return array_keys($out);
}

/** The credits the owner holds, from the newest answer; null before any `check`. */
function optimi_360_spin_credits_have(): ?int
{
    return optimi_360_spin_credits_left()['credits'];
}

// -- what a press would do ----------------------------------------------------------------------

/**
 * May this product go in a line now? It needs a ready verdict (or Look at
 * this), no 360 being made or waiting, no place in a line, and photos the
 * app would take. A failed first try may go again (nothing was used).
 */
function optimi_360_spin_batch_eligible(int $productId): bool
{
    $product = wc_get_product($productId);
    if (!$product instanceof WC_Product || optimi_360_spin_queued($productId) !== null) {
        return false;
    }
    $state = optimi_360_spin_standing($productId)['state'];
    if (!in_array($state, ['ready', 'failed'], true)) {
        return false;
    }
    $job = optimi_360_spin_job($productId);
    if ($job !== null && (optimi_360_spin_phase_open((string) $job['phase']) || optimi_360_spin_failed_after_done($job))) {
        return false;
    }
    if (optimi_360_spin_results($productId) !== [] || optimi_360_spin_live($productId) !== null) {
        return false;   // a product with a 360 gets its next one in its own box (a take, or a paid try asked first)
    }

    return optimi_360_spin_readiness(optimi_360_spin_views($productId, optimi_360_spin_photo_ids($product))['views'])['ok'];
}

/**
 * The card's numbers for a set of chosen products: ['ids' => the products
 * that go, in order, at most the cap; 'out' => chosen but not ready;
 * 'over' => beyond the cap; 'have' => spins held or null; 'make' => sent
 * now; 'wait' => wait for credits; 'guessed' => sides not marked by the owner].
 */
function optimi_360_spin_batch_plan(array $chosen): array
{
    $ids = [];
    $out = 0;
    $guessed = 0;
    foreach (array_values(array_unique(array_map('intval', $chosen))) as $id) {
        $id = optimi_360_spin_spin_product($id);
        if ($id <= 0 || in_array($id, $ids, true)) {
            continue;
        }
        if (!optimi_360_spin_batch_eligible($id) || !optimi_360_spin_can_spend($id)) {
            $out++;
            continue;
        }
        $ids[] = $id;
    }
    $over = max(0, count($ids) - OPTIMI_360_SPIN_BATCH_CAP);
    $ids  = array_slice($ids, 0, OPTIMI_360_SPIN_BATCH_CAP);
    foreach ($ids as $id) {
        $product = wc_get_product($id);
        if ($product instanceof WC_Product && optimi_360_spin_views($id, optimi_360_spin_photo_ids($product))['source'] !== 'owner') {
            $guessed++;
        }
    }
    $have = optimi_360_spin_credits_have();
    $make = $have === null ? count($ids) : min(count($ids), max(0, $have));

    return ['ids' => $ids, 'out' => $out, 'over' => $over, 'have' => $have, 'make' => $make, 'wait' => count($ids) - $make, 'guessed' => $guessed];
}

// -- the press, the line, the end -----------------------------------------------------------------

/** "Create N 360s" on the card: the line is made, the first is sent. Answers the plan it acted on. */
function optimi_360_spin_batch_start(array $chosen): array
{
    optimi_360_spin_refresh_check(60);   // the sum is said on fresh numbers (A.3)
    $plan = optimi_360_spin_batch_plan($chosen);
    if ($plan['ids'] === []) {
        return $plan;
    }
    $old = optimi_360_spin_batch();
    if ($old !== null && $old['done_at'] === 0) {
        return ['ids' => []] + $plan;   // one batch at a time: the card is only offered when none runs
    }
    $id = 'b' . time();
    foreach ($plan['ids'] as $i => $pid) {
        optimi_360_spin_queue_set($pid, ['state' => $i < $plan['make'] ? 'line' : 'credits', 'batch' => $id, 'pos' => $i, 'at' => time()]);
    }
    optimi_360_spin_batch_save([
        'id' => $id, 'ids' => $plan['ids'], 'at' => time(), 'user' => get_current_user_id(), 'locale' => optimi_360_spin_admin_locale(),
        'stopped' => 0, 'done_at' => 0, 'mailed' => 0, 'skipped' => [], 'over' => $plan['over'],
    ]);
    optimi_360_spin_batch_step();
    optimi_360_spin_kick(time());

    return $plan;
}

/** Is the line waiting for its next send? Local reads only: safe on any page load. */
function optimi_360_spin_batch_due(): bool
{
    $b = optimi_360_spin_batch();
    if ($b === null || $b['done_at'] > 0) {
        return false;
    }
    foreach ($b['ids'] as $id) {
        $job = optimi_360_spin_job($id);
        if ($job !== null && $job['kind'] !== 'label' && optimi_360_spin_phase_open((string) $job['phase'])) {
            return false;   // one at a time: the open one first
        }
    }
    if (optimi_360_spin_queue_ids('line') !== []) {
        return true;
    }
    $have = optimi_360_spin_credits_have();

    return optimi_360_spin_queue_ids('credits') !== [] && $have !== null && $have > 0;
}

/**
 * One step of the line: when nothing of the batch is being made, send the
 * next product; when the spins ran out, the rest waits for credits; when
 * credits came back, the waiting products go back in the line; when all is
 * done, the batch ends (and its email goes, when the owner asked for it).
 */
function optimi_360_spin_batch_step(): void
{
    $b = optimi_360_spin_batch();
    if ($b === null || $b['done_at'] > 0 || optimi_360_spin_stopped() || optimi_360_spin_client() === null) {
        return;
    }
    foreach ($b['ids'] as $id) {
        wp_cache_delete($id, 'post_meta');
        $job = optimi_360_spin_job($id);
        if ($job !== null && $job['kind'] !== 'label' && optimi_360_spin_phase_open((string) $job['phase'])) {
            return;   // one at a time
        }
    }
    if (optimi_360_spin_paused() || optimi_360_spin_blocked()) {
        return;   // Optimi asked us to wait: the line waits too, nothing is dropped
    }
    $line    = optimi_360_spin_queue_ids('line');
    $credits = optimi_360_spin_queue_ids('credits');
    $have    = optimi_360_spin_credits_have();

    if ($line === [] && $credits !== [] && $have !== null && $have > 0) {
        // Credits came back: the waiting products continue by themselves (the card said so).
        foreach (array_slice($credits, 0, $have) as $id) {
            $q = optimi_360_spin_queued($id);
            if ($q !== null) {
                $q['state'] = 'line';
                optimi_360_spin_queue_set($id, $q);
            }
        }
        $line = optimi_360_spin_queue_ids('line');
    }
    while ($line !== []) {
        $id = (int) array_shift($line);
        if ($have !== null && $have <= 0) {
            // Out of spins: this one and the rest wait for credits, each with its sentence.
            foreach (array_merge([$id], $line) as $wait) {
                $q = optimi_360_spin_queued((int) $wait);
                if ($q !== null) {
                    $q['state'] = 'credits';
                    optimi_360_spin_queue_set((int) $wait, $q);
                }
            }
            break;
        }
        $sent = optimi_360_spin_batch_send($id, $b);
        if ($sent === 'sent') {
            return;
        }
        if ($sent === 'credits') {
            $have = 0;
            array_unshift($line, $id);
            continue;
        }
        $b = optimi_360_spin_batch() ?? $b;   // skipped: recorded by the send, the next one goes
    }
    $b = optimi_360_spin_batch();
    if ($b !== null && optimi_360_spin_queue_ids('line') === [] && optimi_360_spin_queue_ids('credits') === []) {
        optimi_360_spin_batch_finish($b);
    }
}

/**
 * Send one product of the line, as its box's Create 360 does (the views
 * saved, the photos checked, the same submit). 'sent', 'credits' (refused
 * for credits: it waits) or 'skipped' (it can't go: out of the line, said
 * on the batch card).
 */
function optimi_360_spin_batch_send(int $productId, array $b): string
{
    $product = wc_get_product($productId);
    $ok      = $product instanceof WC_Product;
    if ($ok) {
        $ids   = optimi_360_spin_photo_ids($product);
        $views = optimi_360_spin_views($productId, $ids)['views'];
        $ok    = optimi_360_spin_readiness($views)['ok'];
    }
    if ($ok) {
        $old = optimi_360_spin_job($productId);
        if ($old !== null && !optimi_360_spin_phase_open((string) $old['phase'])) {
            optimi_360_spin_job_save($productId, null);   // a failed first try goes again: its record goes first, as in the box
        }
        optimi_360_spin_views_save($productId, $views, $ids);
        $result = optimi_360_spin_job_submit($productId, 'spin', ['photos' => optimi_360_spin_spin_photos($views), 'hint' => null, 'confirmed' => false]);
        if ($result['ok']) {
            optimi_360_spin_queue_set($productId, null);
            return 'sent';
        }
        if ((string) $result['code'] === 'no_credits') {
            return 'credits';
        }
    }
    optimi_360_spin_queue_set($productId, null);
    $b['skipped'][] = $productId;
    optimi_360_spin_batch_save($b);

    return 'skipped';
}

/** "Stop after this one": nothing more is sent; the one being made finishes; nothing already held is lost. */
function optimi_360_spin_batch_stop(): void
{
    $b = optimi_360_spin_batch();
    if ($b === null) {
        return;
    }
    foreach (array_merge(optimi_360_spin_queue_ids('line'), optimi_360_spin_queue_ids('credits')) as $id) {
        optimi_360_spin_queue_set((int) $id, null);
    }
    $b['stopped'] = time();
    optimi_360_spin_batch_save($b);
    if (optimi_360_spin_open_jobs() === []) {
        optimi_360_spin_batch_finish($b);   // nothing is being made: the batch ends now, with what it made
    }
}

/** Take one product out of the line (its box): nothing was sent for it. */
function optimi_360_spin_batch_unqueue(int $productId): void
{
    optimi_360_spin_queue_set($productId, null);
    $b = optimi_360_spin_batch();
    if ($b !== null) {
        $b['ids'] = array_values(array_diff($b['ids'], [$productId]));
        optimi_360_spin_batch_save($b['ids'] === [] ? null : $b);
    }
}

/** Where the batch's products stand: total, made, open, line, credits, failed, skipped, and the times of the made ones. */
function optimi_360_spin_batch_counts(array $b): array
{
    $c = ['total' => count($b['ids']), 'made' => 0, 'open' => 0, 'line' => 0, 'credits' => 0, 'failed' => 0, 'skipped' => 0, 'refused' => 0, 'shown' => 0,
          'times' => [], 'elapsed' => 0, 'failed_ids' => []];
    foreach ($b['ids'] as $id) {
        if (in_array($id, $b['skipped'], true)) {
            $c['skipped']++;
            $c['refused']++;   // could not be sent: the product says why (a product put back by a stop is skipped, not refused)
            continue;
        }
        $s = optimi_360_spin_standing($id);
        switch ($s['state']) {
            case 'line':
                $c['line']++;
                break;
            case 'credits':
                $c['credits']++;
                break;
            case 'creating':
                $c['open']++;
                $c['elapsed'] = max($c['elapsed'], (int) $s['elapsed']);
                break;
            case 'failed':
            case 'needs':
                $c['failed']++;
                $c['failed_ids'][] = $id;
                break;
            case 'live':
            case 'hidden':
            case 'wait':
            case 'look':
                $c['made']++;
                if ($s['state'] === 'live') {
                    $c['shown']++;
                }
                $r = optimi_360_spin_results($id)[0] ?? optimi_360_spin_live($id);
                if (is_array($r) && (int) ($r['made_seconds'] ?? 0) > 0) {
                    $c['times'][] = (int) $r['made_seconds'];
                }
                break;
            default:
                // Back to ready (taken out of the line, or the owner dismissed a failure): not part of the count any more.
                $c['skipped']++;
        }
    }

    return $c;
}

/** The batch is over: its end is recorded once, and the owner's email goes when they asked for it. */
function optimi_360_spin_batch_finish(array $b): void
{
    if ($b['done_at'] > 0) {
        return;
    }
    $b['done_at'] = time();
    optimi_360_spin_batch_save($b);
    if (!$b['mailed'] && !empty(optimi_360_spin_settings()['batch_email'])) {
        $b['mailed'] = optimi_360_spin_batch_mail($b) ? time() : -1;
        optimi_360_spin_batch_save($b);
    }
}

/** "About 20 minutes left at this pace.": after two made, the batch's own middle time x what is left; never below what runs now. '' before. */
function optimi_360_spin_batch_pace(array $c): string
{
    if (count($c['times']) < 2 || $c['open'] + $c['line'] === 0) {
        return '';
    }
    $times = $c['times'];
    sort($times);
    $mid  = $times[intdiv(count($times), 2)];
    $left = max($c['elapsed'], $mid * ($c['open'] + $c['line']) - min($mid, $c['elapsed']));

    /* translators: %s: a duration, "20 min" */
    return sprintf(__('About %s left at this pace.', 'optimi-360-spin'), optimi_360_spin_span(max(60, (int) $left)));
}

// -- the email (13.2) -------------------------------------------------------------------------------

/** The batch email, in the presser's language, from this website's own mail. Answers whether wp_mail took it. */
function optimi_360_spin_batch_mail(array $b, ?array $c = null): bool
{
    $c    ??= optimi_360_spin_batch_counts($b);
    $user   = $b['user'] > 0 ? get_userdata($b['user']) : false;
    $to     = $user instanceof WP_User && is_email($user->user_email) ? $user->user_email : (string) get_option('admin_email');
    if ($to === '' || $c['made'] + $c['failed'] === 0) {
        return false;
    }
    // Our domain only, not switch_to_locale(): that one switches only to a locale whose WordPress core pack the
    // site has, so a German owner on an English WordPress would get an English email (as the reference module).
    [$subject, $body] = optimi_360_spin_in_locale((string) $b['locale'], static function () use ($c): array {
        $store   = wp_strip_all_tags(html_entity_decode((string) get_bloginfo('name'), ENT_QUOTES, 'UTF-8'));
        /* translators: %s: number of 360s */
        $subject = sprintf(_n('Optimi 360 Spin: %s 360 is ready', 'Optimi 360 Spin: %s 360s are ready', $c['made'], 'optimi-360-spin'), optimi_360_spin_number($c['made']));
        $lines   = [__('Hi there,', 'optimi-360-spin'), ''];
        if ($c['failed'] > 0) {
            /* translators: 1: number of 360s ready, 2: number that failed */
            $lines[] = sprintf(_n('%1$s 360 is ready, %2$s failed. No credit was used for the ones that failed.', '%1$s 360s are ready, %2$s failed. No credit was used for the ones that failed.', $c['made'], 'optimi-360-spin'),
                optimi_360_spin_number($c['made']), optimi_360_spin_number($c['failed']));
        } else {
            /* translators: 1: number of 360s, 2: the store's name */
            $lines[] = sprintf(_n('%1$s 360 for %2$s is ready.', '%1$s 360s for %2$s are ready.', $c['made'], 'optimi-360-spin'), optimi_360_spin_number($c['made']), $store);
        }
        $lines[] = $c['made'] === 1 ? __('Look at it, then press Use this 360 to show it on your store.', 'optimi-360-spin')
            : __('Look at each one, then press Use this 360 to show it on your store.', 'optimi-360-spin');
        /* translators: %s: a link to the plugin's Products tab */
        $lines[] = sprintf(__('Look at them: %s', 'optimi-360-spin'), optimi_360_spin_tab_url('products'));
        $lines[] = '';
        $lines[] = __('This email comes from your own website. Switch it off under Optimi 360 Spin, Settings.', 'optimi-360-spin');
        $body    = implode("\n", $lines);

        return [$subject, $body];
    });

    return (bool) wp_mail($to, $subject, $body);
}

// -- the presses ------------------------------------------------------------------------------------

/** Where a card goes back to: the Products tab, or step 7 of the guide. */
function optimi_360_spin_batch_back(string $back, array $args = []): string
{
    return $back === 'guide' ? optimi_360_spin_tab_url('guide', ['step' => 'spins'] + $args) : optimi_360_spin_tab_url('products', $args);
}

/** confirm (to the card), start (the card's button), stop, close (a finished card). */
function optimi_360_spin_batch_action(): void
{
    if (!current_user_can('manage_woocommerce')) {
        wp_die(esc_html__('Only a shop manager or administrator can create 360s.', 'optimi-360-spin'));
    }
    check_admin_referer('optimi_360_spin_batch');
    $do   = isset($_POST['do']) ? sanitize_key(wp_unslash((string) $_POST['do'])) : '';
    $back = isset($_POST['back']) && sanitize_key(wp_unslash((string) $_POST['back'])) === 'guide' ? 'guide' : 'products';
    $ids  = [];
    if (isset($_POST['ids']) && is_array($_POST['ids'])) {
        $ids = array_map('absint', wp_unslash($_POST['ids']));
    } elseif (isset($_POST['ids'])) {
        $ids = array_map('absint', explode(',', sanitize_text_field(wp_unslash((string) $_POST['ids']))));
    }
    $ids  = array_values(array_unique(array_filter($ids)));
    $args = [];
    switch ($do) {
        case 'confirm':
            $args = ['confirm' => implode(',', array_slice($ids, 0, 500))];
            break;
        case 'start':
            if (optimi_360_spin_settings()['key'] === '') {
                break;   // no key (0.5.1): a stale form starts nothing that could never run
            }
            $plan = optimi_360_spin_batch_start($ids);
            $args = ['started' => count($plan['ids'])];
            break;
        case 'stop':
            optimi_360_spin_batch_stop();
            break;
        case 'close':
            $b = optimi_360_spin_batch();
            if ($b !== null && $b['done_at'] > 0) {
                optimi_360_spin_batch_save(null);
            }
            break;
    }
    wp_safe_redirect(optimi_360_spin_batch_back($back, $args));
    exit;
}

/** The batch card's own refresh: the poller's step when due, the line's step, the card again. */
function optimi_360_spin_batch_tick(): void
{
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(null, 403);
    }
    check_ajax_referer('optimi_360_spin_batch', 'nonce');
    $back = isset($_POST['back']) && sanitize_key(wp_unslash((string) $_POST['back'])) === 'guide' ? 'guide' : 'products';
    if (!empty($_POST['bought']) && sanitize_key(wp_unslash((string) $_POST['bought'])) === '1') {
        // The owner pressed Buy credits on this card and came back to the page: the new credits once, never on a timer.
        optimi_360_spin_refresh_check(30);
    }
    $open = optimi_360_spin_open_jobs();
    if ($open !== [] && (int) min($open) <= time()) {
        optimi_360_spin_poll(8);
    } else {
        optimi_360_spin_batch_step();
    }
    $b = optimi_360_spin_batch();
    ob_start();
    optimi_360_spin_in_admin_locale(static fn () => optimi_360_spin_render_batch_card($back, false));
    wp_send_json_success(['html' => (string) ob_get_clean(), 'done' => $b === null || $b['done_at'] > 0]);
}

// -- the cards ----------------------------------------------------------------------------------------

/** One small form with one batch button. */
function optimi_360_spin_batch_button(string $do, string $back, string $label, string $class, array $extra = []): void
{
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="optimi-inline-form">
        <?php wp_nonce_field('optimi_360_spin_batch'); ?>
        <input type="hidden" name="action" value="optimi_360_spin_batch">
        <input type="hidden" name="do" value="<?php echo esc_attr($do); ?>">
        <input type="hidden" name="back" value="<?php echo esc_attr($back); ?>">
        <?php foreach ($extra as $name => $value) : ?>
            <input type="hidden" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr((string) $value); ?>">
        <?php endforeach; ?>
        <button type="submit" class="<?php echo esc_attr($class); ?>"><?php echo esc_html($label); ?></button>
    </form>
    <?php
}

/**
 * The confirmation card (7.4), before anything is sent: how many, what it
 * costs, what is left after, what waits, what is left out. The one press
 * that sends is on it; "Never mind" goes back.
 */
function optimi_360_spin_render_batch_confirm(array $chosen, string $back): void
{
    optimi_360_spin_refresh_check(60);   // a button that costs a credit asks when it opens (A.3)
    $plan = optimi_360_spin_batch_plan($chosen);
    $left = optimi_360_spin_credits_left();
    $make = $plan['make'];
    ?>
    <div class="optimi-card optimi-confirm" role="group" aria-labelledby="optimi-confirm-h">
        <h3 id="optimi-confirm-h"><?php
            echo esc_html($plan['ids'] !== [] && $make === 0 ? __('You are out of credits.', 'optimi-360-spin') : ($make === 1 ? __('Create this 360?', 'optimi-360-spin') : sprintf(
                /* translators: %s: number of 360s */
                _n('Create %s 360?', 'Create %s 360s?', max(1, $make), 'optimi-360-spin'), optimi_360_spin_number($make)))); ?></h3>
        <?php if ($plan['ids'] !== [] && $make === 0) : ?>
            <p><?php
                /* translators: %s: number of products chosen */
                echo esc_html(sprintf(_n('%s product is ready for a 360. Each 360 uses 1 credit; a 360 that fails uses no credit.', '%s products are ready for a 360. Each 360 uses 1 credit; a 360 that fails uses no credit.', count($plan['ids']), 'optimi-360-spin'), optimi_360_spin_number(count($plan['ids'])))); ?></p>
        <?php elseif ($plan['ids'] === []) : ?>
            <p><?php esc_html_e('None of the products you chose can get a 360 now. A product needs a front and a back photo, and no 360 of its own yet.', 'optimi-360-spin'); ?></p>
        <?php else : ?>
            <?php // One count: the button below says what this uses and what you have (optimi_360_spin_guide_cost_label). ?>
            <p><?php esc_html_e('360s are made one at a time, in this order. You can leave this page; they continue by themselves.', 'optimi-360-spin'); ?>
                <?php esc_html_e('A 360 that fails uses no credit.', 'optimi-360-spin'); ?>
                <?php esc_html_e('Items may wait behind other 360s that are already being made.', 'optimi-360-spin'); ?></p>
            <?php if ($plan['wait'] > 0) : ?>
                <p class="optimi-inline-result is-warn"><?php
                    /* translators: 1: credits the owner has, 2: products selected, 3: products that wait */
                    echo esc_html(sprintf(_n('You chose %2$s products and have credits for %1$s. Those are made now; the other %3$s waits until you buy more.', 'You chose %2$s products and have credits for %1$s. Those are made now; the other %3$s wait until you buy more.', $plan['wait'], 'optimi-360-spin'),
                        optimi_360_spin_number((int) $plan['have']), optimi_360_spin_number(count($plan['ids'])), optimi_360_spin_number($plan['wait']))); ?>
                    <?php esc_html_e('When your new credits show here, they continue by themselves.', 'optimi-360-spin'); ?></p>
            <?php endif; ?>
            <?php if ($plan['guessed'] > 0) : ?>
                <p class="optimi-under"><?php
                    /* translators: %s: number of products */
                    echo esc_html(sprintf(_n('For %s of them we guessed which photo is the front and which is the back.', 'For %s of them we guessed which photo is the front and which is the back.', $plan['guessed'], 'optimi-360-spin'), optimi_360_spin_number($plan['guessed']))); ?></p>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($plan['out'] > 0) : ?>
            <p class="optimi-under"><?php
                /* translators: %s: number of products */
                echo esc_html(sprintf(_n('%s product you chose is not ready, or has its 360 already. It is left out.', '%s products you chose are not ready, or have their 360 already. They are left out.', $plan['out'], 'optimi-360-spin'), optimi_360_spin_number($plan['out']))); ?></p>
        <?php endif; ?>
        <?php if ($plan['over'] > 0) : ?>
            <p class="optimi-under"><?php
                /* translators: 1: the most products in one batch, 2: products left for later */
                echo esc_html(sprintf(__('We take %1$s at a time. Start the other %2$s when these are done.', 'optimi-360-spin'), optimi_360_spin_number(OPTIMI_360_SPIN_BATCH_CAP), optimi_360_spin_number($plan['over']))); ?></p>
        <?php endif; ?>
        <div class="optimi-button-row">
            <?php if ($plan['ids'] !== [] && $make > 0) : ?>
                <?php optimi_360_spin_batch_button('start', $back, $plan['have'] === null ? ($make === 1 ? __('Create the 360', 'optimi-360-spin') : __('Create 360s', 'optimi-360-spin')) : optimi_360_spin_guide_cost_label($left, $make), 'button button-primary', ['ids' => implode(',', $plan['ids'])]); ?>
            <?php elseif ($plan['ids'] !== []) : ?>
                <?php optimi_360_spin_render_no_spins(count($plan['ids'])); ?>
            <?php endif; ?>
            <a class="button optimi-btn-quiet" href="<?php echo esc_url(optimi_360_spin_batch_back($back)); ?>"><?php esc_html_e('Never mind', 'optimi-360-spin'); ?></a>
        </div>
    </div>
    <?php
}

/**
 * The batch card (8.4) while a batch runs, and once when it is done: where
 * it stands in one sentence, the pace, "You can leave this page.", one
 * button. $wrap: the outer element that the card's script refreshes.
 */
function optimi_360_spin_render_batch_card(string $back, bool $wrap = true): void
{
    $b = optimi_360_spin_batch();
    if ($b === null) {
        return;
    }
    $c    = optimi_360_spin_batch_counts($b);
    $done = $b['done_at'] > 0;
    if ($wrap) {
        echo '<div class="optimi-card optimi-batch" data-optimi-batch="' . esc_attr($done ? '' : '1') . '" data-back="' . esc_attr($back) . '" data-nonce="' . esc_attr(wp_create_nonce('optimi_360_spin_batch')) . '" aria-live="polite">';
    }
    $products = $back === 'guide' ? optimi_360_spin_tab_url('products') : '';
    if (!$done) {
        // The heading counts what is being made in this batch; the products that wait for credits are not in it
        // (the sentence under it says how many wait): 8 chosen with spins for 5 reads "Making 5 360s.", not 8.
        $count   = $c['made'] + $c['open'] + $c['line'] + $c['failed'];
        $waiting = $c['open'] + $c['line'] === 0;   // only products waiting for credits are left: nothing is being made
        echo '<h3>' . esc_html($waiting ? __('Waiting for credits.', 'optimi-360-spin') : sprintf(
            /* translators: %s: number of 360s in the batch */
            _n('Making %s 360.', 'Making %s 360s.', $count, 'optimi-360-spin'), optimi_360_spin_number($count))) . '</h3>';
        // Only the parts that are not zero: "2 ready, 1 being made." (8.4: one sentence, no table).
        $parts = [];
        foreach ([
            /* translators: %s: number of 360s */
            'made'   => _n('%s ready', '%s ready', $c['made'], 'optimi-360-spin'),
            /* translators: %s: number of 360s */
            'open'   => _n('%s being made', '%s being made', $c['open'], 'optimi-360-spin'),
            /* translators: %s: number of 360s */
            'line'   => _n('%s in line', '%s in line', $c['line'], 'optimi-360-spin'),
            /* translators: %s: number of 360s */
            'failed' => _n('%s failed', '%s failed', $c['failed'], 'optimi-360-spin'),
        ] as $k => $f) {
            if ($c[$k] > 0) {
                $parts[] = sprintf($f, optimi_360_spin_number($c[$k]));
            }
        }
        echo '<p>' . ($parts !== [] ? esc_html(implode(', ', $parts) . '.') : '');
        $pace = $waiting ? '' : optimi_360_spin_batch_pace($c);
        echo $pace !== '' ? ' ' . esc_html($pace) : '';
        echo $waiting ? '' : ' ' . esc_html__('You can leave this page.', 'optimi-360-spin');
        echo '</p>';
        if ($c['credits'] > 0) {
            echo '<p class="optimi-inline-result is-warn">' . esc_html(sprintf(
                /* translators: %s: number of products */
                _n('%s product waits for credits. Buy credits and it continues by itself. Your 360s keep showing.', '%s products wait for credits. Buy credits and they continue by themselves. Your 360s keep showing.', $c['credits'], 'optimi-360-spin'),
                optimi_360_spin_number($c['credits']))) . '</p>';
        }
        if ($c['failed'] > 0) {
            echo '<p class="optimi-under">' . esc_html__('A 360 that fails uses no credit.', 'optimi-360-spin') . '</p>';
        }
        echo '<div class="optimi-button-row">';
        if ($c['credits'] > 0 && $c['open'] + $c['line'] === 0) {
            echo '<a class="button button-primary" href="' . esc_url(optimi_360_spin_app_url()) . '" target="_blank" rel="noopener" data-optimi-buy="1">' . esc_html__('Buy credits in the Optimi Portal', 'optimi-360-spin')
                . '<span class="optimi-sr"> ' . esc_html__('(opens in a new tab)', 'optimi-360-spin') . '</span></a>';
        }
        optimi_360_spin_batch_button('stop', $back, $waiting ? __('Stop this batch', 'optimi-360-spin') : __('Stop after this one', 'optimi-360-spin'), 'button optimi-btn-quiet');
        echo '</div>';
        echo '<p class="optimi-under">' . esc_html($waiting
            ? __('Stop this batch: the products that wait are not sent. Your 360s and credits stay as they are.', 'optimi-360-spin')
            : __('Stop after this one: the 360 being made now finishes, the rest is not sent. You lose nothing.', 'optimi-360-spin')) . '</p>';
    } else {
        $took    = max(0, $b['done_at'] - $b['at']);
        $stopped = $b['stopped'] > 0;
        if ($stopped && $c['made'] === 0 && $c['failed'] === 0) {
            // A batch stopped before anything came back is not a result: say what happened and that nothing was used.
            echo '<h3>' . esc_html__('Stopped. No 360 was made.', 'optimi-360-spin') . '</h3>';
            echo '<p class="optimi-under">' . esc_html__('No credit was used. The products that were not sent are ready for the next one.', 'optimi-360-spin') . '</p>';
        } elseif ($c['failed'] > 0) {
            echo '<h3>' . esc_html(sprintf($stopped
                /* translators: 1: 360s made, 2: 360s that failed */
                ? __('Stopped. %1$s made, %2$s failed.', 'optimi-360-spin')
                /* translators: 1: 360s made, 2: 360s that failed */
                : __('Done. %1$s made, %2$s failed.', 'optimi-360-spin'), optimi_360_spin_number($c['made']), optimi_360_spin_number($c['failed']))) . '</h3>';
            echo '<p>' . esc_html(sprintf(
                /* translators: %s: number of 360s that failed */
                _n('No credit was used for the %s that failed.', 'No credit was used for the %s that failed.', $c['failed'], 'optimi-360-spin'), optimi_360_spin_number($c['failed']))) . '</p>';
        } elseif ($stopped) {
            echo '<h3>' . esc_html(sprintf(
                /* translators: 1: 360s made, 2: a duration, "31 min" */
                _n('Stopped. %1$s 360 made in %2$s.', 'Stopped. %1$s 360s made in %2$s.', $c['made'], 'optimi-360-spin'), optimi_360_spin_number($c['made']), optimi_360_spin_span($took))) . '</h3>';
        } else {
            echo '<h3>' . esc_html(sprintf(
                /* translators: 1: 360s made, 2: a duration, "31 min" */
                _n('Done. %1$s 360 in %2$s, 0 failed.', 'Done. %1$s 360s in %2$s, 0 failed.', $c['made'], 'optimi-360-spin'), optimi_360_spin_number($c['made']), optimi_360_spin_span($took))) . '</h3>';
        }
        if ($stopped && ($c['made'] > 0 || $c['failed'] > 0)) {
            echo '<p class="optimi-under">' . esc_html__('You stopped this batch. The products that were not sent are ready for the next one.', 'optimi-360-spin') . '</p>';
        }
        if ($c['made'] > 0) {
            echo '<p>' . esc_html($c['made'] === 1 ? __('Look at it, then press Use this 360 to show it on your store.', 'optimi-360-spin')
                : __('Look at each one, then press Use this 360 to show it on your store.', 'optimi-360-spin')) . '</p>';
        }
        echo '<div class="optimi-button-row">';
        if ($c['failed'] > 0) {
            echo '<a class="button button-primary" href="' . esc_url(optimi_360_spin_tab_url('products', ['filter' => 'failed'])) . '">' . esc_html(sprintf(
                /* translators: %s: number of 360s that failed */
                __('See the %s that failed', 'optimi-360-spin'), optimi_360_spin_number($c['failed']))) . '</a>';
        } elseif ($c['made'] > 0) {
            echo '<a class="button button-primary" href="' . esc_url(optimi_360_spin_tab_url('products', ['filter' => 'has'])) . '">' . esc_html__('See them', 'optimi-360-spin') . '</a>';
        }
        optimi_360_spin_batch_button('close', $back, __('Close', 'optimi-360-spin'), 'button optimi-btn-quiet');
        echo '</div>';
    }
    if ($c['refused'] > 0) {
        echo '<p class="optimi-under">' . esc_html(sprintf(
            /* translators: %s: number of products */
            _n('%s product was not sent: open it to see why.', '%s products were not sent: open them to see why.', $c['refused'], 'optimi-360-spin'), optimi_360_spin_number($c['refused']))) . '</p>';
    }
    if ($back === 'guide') {
        echo '<ul class="optimi-rows">';
        optimi_360_spin_prime_photos($b['ids']);
        foreach (array_slice($b['ids'], 0, OPTIMI_360_SPIN_BATCH_CAP) as $id) {
            optimi_360_spin_row($id, optimi_360_spin_standing($id), true);
        }
        echo '</ul>';
        echo '<p class="optimi-under"><a href="' . esc_url($products) . '">' . esc_html__('Open the Products tab', 'optimi-360-spin') . '</a></p>';
    }
    if ($wrap) {
        echo '</div>';
    }
}
