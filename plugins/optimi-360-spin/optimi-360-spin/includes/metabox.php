<?php
/**
 * The product's own box, "Optimi 360 Spin" (presentation plan 4.3-4.6, 6, 8; design
 * sprint Wave 2, mockup product-box.html): a status chip in the header, the
 * photo pair or the 360's poster, one status line, one button, one quiet line
 * and a Details fold - one state at a time. "Look at your 360" opens the
 * full-width look view: the owner's photo left, the turnable 360 right (the
 * shop's own viewer), the disclosure note as shoppers see it, Use this 360 /
 * Try another take, the earlier takes.
 *
 * The box is drawn here, on the server, and redrawn by its script through
 * one admin-ajax action (optimi_360_spin_metabox) every 15 s while a job is
 * open; that same request lets the one poller take this product's next step
 * when it is due, so a store whose cron is dead still sees progress while the
 * owner looks (LESSONS round 4). Every action: a nonce for this product, the
 * capability for this product, the product id re-checked here.
 *
 * Who may do what (presentation plan 6, DEFAULT pending Sasan): looking,
 * the views and Show / Hide need edit_product; anything that asks Optimi to
 * make something (a label job, a spin, a take) needs manage_woocommerce too.
 *
 * Never a "Not good" or refund button (LESSONS 2026-10-07 decision 2): a
 * failed render or one our check rejects uses nothing by itself; a valid
 * result the owner dislikes is "Try another take"; real breakage is a
 * question in the portal.
 */

defined('ABSPATH') || exit;

use Optimi\Optimi360Spin\Client;

function optimi_360_spin_metabox_hooks(): void
{
    add_action('add_meta_boxes_product', 'optimi_360_spin_add_metabox', 40);
    add_filter('get_user_option_meta-box-order_product', 'optimi_360_spin_box_order');
    add_action('admin_enqueue_scripts', 'optimi_360_spin_metabox_assets');
    add_action('wp_ajax_optimi_360_spin_metabox', 'optimi_360_spin_metabox_ajax');
}

/**
 * Directly under Publish (Wave 2). WordPress has no priority for that: 'high'
 * lands above Publish, 'core' after every core side box (Publish, the
 * taxonomies). So: 'core', then moved to the place right after Publish in
 * the registered order. An owner who dragged boxes keeps their own order.
 */
function optimi_360_spin_add_metabox($post): void
{
    global $wp_meta_boxes;
    add_meta_box('optimi-360-spin', __('Optimi 360 Spin', 'optimi-360-spin'), 'optimi_360_spin_render_metabox', 'product', 'side', 'core');
    $core = $wp_meta_boxes['product']['side']['core'] ?? null;
    if (!is_array($core) || !isset($core['submitdiv'], $core['optimi-360-spin'])) {
        return;
    }
    $ours = $core['optimi-360-spin'];
    unset($core['optimi-360-spin']);
    $ordered = [];
    foreach ($core as $id => $box) {
        $ordered[$id] = $box;
        if ($id === 'submitdiv') {
            $ordered['optimi-360-spin'] = $ours;
        }
    }
    $wp_meta_boxes['product']['side']['core'] = $ordered;
}

/**
 * WooCommerce writes a default box order for every user who opens a product
 * (meta-box-order_product: Publish, Product image, Product gallery, ...), and
 * WordPress puts a box missing from that list after every listed one. So the
 * order is read with our box right after Publish whenever it is not in the
 * list yet. Once the owner drags it, WordPress saves the list with our id in
 * it, and that order is theirs. Nothing is written here.
 */
function optimi_360_spin_box_order($order)
{
    if (!is_array($order) || !is_string($order['side'] ?? null)) {
        return $order;
    }
    $ids = array_values(array_filter(array_map('trim', explode(',', $order['side']))));   // reindexed: splice counts positions
    if (in_array('optimi-360-spin', $ids, true)) {
        return $order;
    }
    $at = array_search('submitdiv', $ids, true);
    if ($at === false) {
        return $order;   // no Publish in the saved order: WordPress's own placement stands
    }
    array_splice($ids, $at + 1, 0, ['optimi-360-spin']);
    $order['side'] = implode(',', $ids);

    return $order;
}

/** On the product edit screen only. */
function optimi_360_spin_metabox_assets(string $hook): void
{
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!in_array($hook, ['post.php', 'post-new.php'], true) || $screen === null || $screen->post_type !== 'product') {
        return;
    }
    wp_enqueue_style('optimi-360-spin-metabox', plugins_url('assets/metabox.css', OPTIMI_360_SPIN_FILE), [], optimi_360_spin_asset_version('assets/metabox.css'));
    wp_enqueue_script('optimi-360-spin-metabox', plugins_url('assets/metabox.js', OPTIMI_360_SPIN_FILE), [], optimi_360_spin_asset_version('assets/metabox.js'), true);
    wp_localize_script('optimi-360-spin-metabox', 'optimi360SpinBox', optimi_360_spin_in_admin_locale(static fn (): array => [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'every'   => 15000,
        'failed'  => __('The box couldn\'t be refreshed. It tries again by itself.', 'optimi-360-spin'),
        'expired' => __('This page has been open too long to save changes. Reload the page to go on.', 'optimi-360-spin'),
        'reload'  => __('Reload the page', 'optimi-360-spin'),
        // The elapsed time ticks in the browser between two refreshes; the server's number wins at every refresh.
        'span'    => [
            /* translators: %d: seconds */
            's'  => __('%d s', 'optimi-360-spin'),
            /* translators: 1: minutes, 2: seconds, as in "3 min 10" */
            'ms' => __('%1$d min %2$d', 'optimi-360-spin'),
            /* translators: %d: minutes */
            'm'  => __('%d min', 'optimi-360-spin'),
            /* translators: 1: hours, 2: minutes, as in "1 h 4 min" */
            'hm' => __('%1$d h %2$d min', 'optimi-360-spin'),
        ],
    ]));
    // Any press in the box (Create 360, a take, Restore) can bring a 360 in by a refresh, and a script
    // enqueued during admin-ajax is never printed: so the viewer's files load whenever the store is connected
    // (review B1 over security L5). Here its words are the owner's, like the box around it.
    $post      = get_post();
    $productId = $post instanceof WP_Post ? optimi_360_spin_spin_product((int) $post->ID) : 0;
    if ($productId > 0 && (optimi_360_spin_client() !== null || optimi_360_spin_live($productId) !== null || optimi_360_spin_results($productId) !== [])) {
        optimi_360_spin_in_admin_locale(static fn () => optimi_360_spin_viewer_enqueue());
    }
}

/**
 * The box: a status line and a message slot that stay put (the script changes
 * only their text, so a screen reader hears a change once), and the body the
 * server draws and the script replaces.
 */
function optimi_360_spin_render_metabox($post): void
{
    $id = (int) $post->ID;
    printf('<div class="optimi-360-spin-box" data-product="%d" data-nonce="%s">', (int) $id, esc_attr(wp_create_nonce('optimi_360_spin_box_' . $id)));
    $status = '';
    $body   = optimi_360_spin_in_admin_locale(static function () use ($id, &$status): string {
        $html   = optimi_360_spin_box_html($id);
        $status = optimi_360_spin_box_status($id);
        return $html;
    });
    echo '<p class="optimi-360-spin-status screen-reader-text" role="status">' . esc_html($status) . '</p>';
    echo '<div class="optimi-360-spin-alert" role="alert"></div>';
    echo wp_kses('<div class="optimi-360-spin-body">' . $body . '</div>', optimi_360_spin_kses_allowed());
    echo '</div>';
}

/**
 * What the owner can do about a failure the photos caused (platform-api 13.1,
 * `fail_reason` in `spins`), or '' when the failure was not theirs. The
 * minimum size is the one `check` answered, 800 until it did.
 */
function optimi_360_spin_fail_reason_line(array $job): string
{
    switch ((string) ($job['fail_reason'] ?? '')) {
        case 'fetch_blocked':
            return __('Your shop blocked our request for the photos. Allow requests from Optimi (user agent Optimi-apps/1) in your firewall or Cloudflare settings, then try again.', 'optimi-360-spin');
        case 'fetch_refused':
            return __('We could not reach your photos. Your shop must be reachable from the internet over https, and the photos must be on your own site.', 'optimi-360-spin');
        case 'fetch_failed':
            return __('Your photos could not be fetched. Try again later.', 'optimi-360-spin');
        case 'photo_invalid':
            $limits = optimi_360_spin_state()['check']['limits'] ?? [];
            $min    = (int) ($limits['photo_min_short_side'] ?? 800);
            $maxMb  = (int) ($limits['photo_max_mb'] ?? 10);
            /* translators: 1: the minimum number of pixels on the short side of a photo, 2: the most megabytes one photo may be */
            return sprintf(__('One of the photos is not usable: it must be a JPEG, PNG or WebP, at least %1$s pixels on the short side and at most %2$s MB.', 'optimi-360-spin'), optimi_360_spin_number($min > 0 ? $min : 800), optimi_360_spin_number($maxMb > 0 ? $maxMb : 10));
    }

    return '';
}

/** Did Optimi finish this job and this website refuse the files (our own caps or manifest check)? Then it was used. */
function optimi_360_spin_failed_after_done(array $job): bool
{
    return in_array((string) ($job['code'] ?? ''), ['bad_files', 'bad_manifest'], true);
}

/**
 * The box's state in a few words, for the status line: the phase only, never
 * the elapsed time, so a refresh that changes only the time says nothing new.
 */
function optimi_360_spin_box_status(int $postId): string
{
    $productId = optimi_360_spin_spin_product($postId);
    $job       = $productId > 0 ? optimi_360_spin_job($productId) : null;
    if ($job === null) {
        return '';
    }
    $open = in_array($job['phase'], ['submitting', 'queued', 'running', 'fetching'], true);
    if ($job['kind'] === 'label') {
        return $open ? __('Optimi is looking at your photos.', 'optimi-360-spin') : '';
    }
    if ($open && !empty($job['cancel_asked'])) {
        return __('Canceling.', 'optimi-360-spin');
    }
    switch ($job['phase']) {
        case 'submitting':
        case 'queued':
            if (!empty($job['retried'])) {
                return __('Trying again.', 'optimi-360-spin');
            }
            // The app's limit of open 360s is a queue of this store's own, not Optimi being away (gate 0.4.2, POLISH 4).
            return !empty($job['waiting']) && ($job['code'] ?? null) !== 'in_flight' ? __('Waiting for Optimi.', 'optimi-360-spin') : __('Queued.', 'optimi-360-spin');
        case 'running':
            return __('Creating your 360.', 'optimi-360-spin');
        case 'fetching':
            return __('Saving to your website.', 'optimi-360-spin');
        case 'ready':
            return __('Your 360 is ready.', 'optimi-360-spin');
        case 'failed':
            if (optimi_360_spin_failed_after_done($job)) {
                return __('Failed on your website.', 'optimi-360-spin');
            }
            return ($job['outcome'] ?? null) === 'qa_fail' ? __('Rejected. No credit was used.', 'optimi-360-spin') : __('Failed. No credit was used.', 'optimi-360-spin');
        case 'cancelled':
            return __('Canceled. No credit was used.', 'optimi-360-spin');
        case 'needs_spin':
            return __('This looks like a different product, so it will use 1 credit.', 'optimi-360-spin');
        case 'restart':
            return __('Download needs restarting.', 'optimi-360-spin');
    }

    return '';
}

/** May this user ask Optimi to make something (a spin, a take, a label job)? */
function optimi_360_spin_can_spend(int $productId): bool
{
    return current_user_can('edit_product', $productId) && current_user_can('manage_woocommerce');
}

// -- the action and what it uses ---------------------------------------------------

/**
 * What the next press makes, from the app's facts and the views now
 * (presentation plan 8.5, 8.6; contract 3.4, 3.5). The plugin never decides
 * what is charged; the app checks all of it again and refuses what is wrong.
 *
 *   mode  spin        no spin yet, or its first render never succeeded: Create 360
 *         take        same photos, takes left, inside the 14 days
 *         reshoot     one photo changed (not the front), takes left, inside the 14 days
 *         paid_again  otherwise: "Try again using 1 spin", asked first
 */
function optimi_360_spin_offer(?array $row, array $views): array
{
    $out = ['mode' => 'spin', 'left' => 0, 'per' => 3, 'until' => null, 'why' => ''];
    if ($row === null || !is_string($row['spin_id'] ?? null) || !is_string($row['first_render_at'] ?? null)) {
        return $out;
    }
    $per          = (int) (optimi_360_spin_state()['check']['takes']['per_spin'] ?? 3);
    $out['per']   = $per > 0 ? $per : 3;
    $out['left']  = max(0, (int) ($row['takes_left'] ?? 0));
    $out['until'] = is_string($row['takes_until'] ?? null) ? $row['takes_until'] : null;
    $untilTime    = $out['until'] !== null ? strtotime($out['until']) : false;

    $out['mode'] = 'paid_again';
    if ($out['left'] <= 0) {
        /* translators: %s: extra takes per spin, "3" */
        $out['why'] = sprintf(__('You\'ve used the %s extra takes of this 360.', 'optimi-360-spin'), optimi_360_spin_number($out['per']));
        return $out;
    }
    if ($untilTime === false || $untilTime < time()) {
        $out['why'] = $untilTime === false ? __('The extra takes of this 360 have ended.', 'optimi-360-spin')
            /* translators: %s: a date */
            : optimi_360_spin_sprintf(__('The extra takes of this 360 ended on %s.', 'optimi-360-spin'), optimi_360_spin_owner_date($out['until']));
        return $out;
    }

    // The photos then (the app's fingerprints) and now (the views the owner confirmed).
    $then = [];
    foreach ((array) ($row['photos'] ?? []) as $p) {
        if (is_array($p) && is_string($p['view'] ?? null)) {
            $then[$p['view']] = [(int) ($p['attachment_id'] ?? 0), (int) ($p['width'] ?? 0), (int) ($p['height'] ?? 0)];
        }
    }
    $now = [];
    foreach ($views as $id => $view) {
        if ($view !== 'skip') {
            [$w, $h]    = optimi_360_spin_photo_size((int) $id);
            $now[$view] = [(int) $id, $w, $h];
        }
    }
    ksort($then);
    ksort($now);
    if (array_keys($then) !== array_keys($now)) {
        $out['why'] = __('The photos used for this 360 changed.', 'optimi-360-spin');
        return $out;
    }
    $changed = array_keys(array_filter($now, static fn ($v, $k): bool => $then[$k] !== $v, ARRAY_FILTER_USE_BOTH));
    if ($changed === []) {
        $out['mode'] = 'take';
    } elseif (in_array('front', $changed, true)) {
        $out['why'] = __('The front photo changed.', 'optimi-360-spin');
    } elseif (count($changed) > 1) {
        $out['why'] = __('More than one photo changed.', 'optimi-360-spin');
    } else {
        $out['mode'] = 'reshoot';
        $out['why']  = (string) $changed[0];
    }

    return $out;
}

/**
 * The credits the owner has, from the newest answer: `balance.credits` (null
 * before any `check`), and of those the ones included with the current
 * period, with the day they expire. Free use is the portal's (platform-api
 * decision 80): the free credits to start are part of `credits`, and the
 * plugin keeps no count of its own.
 */
function optimi_360_spin_credits_left(): array
{
    $balance = optimi_360_spin_state()['check']['balance'] ?? null;
    $balance = is_array($balance) ? $balance : [];
    $end     = $balance['included_period_end'] ?? null;

    return [
        'credits'      => isset($balance['credits']) ? (int) $balance['credits'] : null,
        'included'     => max(0, (int) ($balance['included_left'] ?? 0)),
        'included_end' => is_string($end) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) ? $end : null,
    ];
}

/** The quiet line under Create 360 / Try again: what the press uses, and that a failure uses nothing. */
function optimi_360_spin_cost_line(array $left): string
{
    if ($left['credits'] !== null) {
        /* translators: %s: credits left */
        return sprintf(__('1 credit · %s left. A failure uses no credit.', 'optimi-360-spin'), optimi_360_spin_number((int) $left['credits']));
    }

    return __('1 credit. A failure uses no credit.', 'optimi-360-spin');
}

/** What another try uses, after a failure already said "No spin was used.": "Another try uses 1 spin if it succeeds (12 left)." */
function optimi_360_spin_retry_cost(array $left): string
{
    if ($left['credits'] !== null) {
        /* translators: %s: credits left */
        return sprintf(__('Another try uses 1 credit if it succeeds (%s left).', 'optimi-360-spin'), optimi_360_spin_number((int) $left['credits']));
    }

    return __('Another try uses 1 credit if it succeeds.', 'optimi-360-spin');
}

// -- small parts -------------------------------------------------------------------------

/** The status chip (tone: none | busy | accent | good | warn | bad). The script lifts it into the box's header. */
function optimi_360_spin_box_chip(string $tone, string $text): string
{
    $dot = in_array($tone, ['busy', 'good', 'warn', 'bad'], true) ? '<span class="optimi-360-spin-dot is-' . esc_attr($tone) . ($tone === 'busy' ? ' is-pulse' : '') . '" aria-hidden="true"></span>' : '';

    return '<div class="optimi-360-spin-chipslot"><span class="optimi-360-spin-chip is-' . esc_attr($tone) . '">' . $dot . '<span>' . esc_html($text) . '</span></span></div>';
}

/** The status line: a dot (tone), a spinning ring (wait), or nothing before the words. $html is escaped by the caller. */
function optimi_360_spin_box_line(string $html, string $lead = ''): string
{
    $before = '';
    if ($lead === 'wait') {
        $before = '<span class="optimi-360-spin-ring" aria-hidden="true"></span>';
    } elseif ($lead !== '') {
        $before = '<span class="optimi-360-spin-dot is-' . esc_attr($lead) . '" aria-hidden="true"></span>';
    }

    return '<p class="optimi-360-spin-line">' . $before . '<span>' . $html . '</span></p>';
}

/**
 * One button. $kind: primary | secondary | quiet | link. $attrs: data-* and
 * the like, already safe values. An href makes it a link styled as a button.
 */
function optimi_360_spin_box_button(string $label, string $kind, array $attrs = [], ?string $href = null): string
{
    $class = ['link' => 'button-link', 'quiet' => 'button optimi-360-spin-quiet-btn', 'primary' => 'button button-primary'][$kind] ?? 'button';
    $a     = ' class="' . esc_attr($class) . '"';
    foreach ($attrs as $k => $v) {
        $a .= $v === true ? ' ' . esc_attr($k) : ' ' . esc_attr($k) . '="' . esc_attr((string) $v) . '"';
    }
    if ($href !== null) {
        return '<a href="' . esc_url($href) . '"' . $a . '>' . esc_html($label) . '</a>';
    }

    return '<button type="button"' . $a . '>' . esc_html($label) . '</button>';
}

/** The inline SVG icons of the box (stroke, currentColor, hidden from AT). */
function optimi_360_spin_box_icon(string $name): string
{
    $paths = [
        'check'   => '<path d="M5 12l4 4 10-10"/>',
        'chevron' => '<path d="m9 6 6 6-6 6"/>',
        'close'   => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'external' => '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'warn'    => '<path d="M12 3 2 21h20L12 3z"/><path d="M12 10v5"/><path d="M12 18h.01"/>',
        'mark'    => '<path class="optimi-360-spin-mark__ring" d="M4 12c0-2.5 3.6-4.5 8-4.5s8 2 8 4.5-3.6 4.5-8 4.5-8-2-8-4.5"/><path class="optimi-360-spin-mark__arrow" d="m17.5 10 2.5 2-2.5 2"/>',
    ];
    $width = $name === 'mark' ? '2' : '1.8';

    return '<svg class="optimi-360-spin-icon optimi-360-spin-icon--' . esc_attr($name) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' . $width . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ($paths[$name] ?? '') . '</svg>';
}

/** A Details fold. $items: escaped HTML, each a paragraph's content, or a whole block that brings its own <p> or <div>. */
function optimi_360_spin_box_details(array $items): string
{
    $items = array_filter($items, static fn ($i): bool => is_string($i) && $i !== '');
    if ($items === []) {
        return '';
    }

    return '<details class="optimi-360-spin-details"><summary>' . optimi_360_spin_box_icon('chevron') . '<span>' . esc_html__('Details', 'optimi-360-spin') . '</span></summary><div class="optimi-360-spin-details__body">'
        . implode('', array_map(static fn (string $i): string => str_starts_with($i, '<p') || str_starts_with($i, '<div') ? $i : '<p>' . $i . '</p>', $items)) . '</div></details>';
}

/**
 * Buy spins: the portal opens in a new tab, and the button says so (an icon,
 * and words for a screen reader). $kind: primary | secondary | link.
 */
function optimi_360_spin_box_buy(string $kind): string
{
    $class = ['link' => 'button-link', 'primary' => 'button button-primary'][$kind] ?? 'button';

    return '<a href="' . esc_url(optimi_360_spin_app_url()) . '" class="' . esc_attr($class) . ' optimi-360-spin-ext" target="_blank" rel="noopener">'
        . esc_html__('Buy credits', 'optimi-360-spin') . optimi_360_spin_box_icon('external')
        . '<span class="screen-reader-text">' . esc_html__('(opens in a new tab)', 'optimi-360-spin') . '</span></a>';
}

/** "Made on October 7, 2026 from 2 photos." for a result or the 360 in use. */
function optimi_360_spin_made_line(array $r): string
{
    return optimi_360_spin_sprintf(
        /* translators: 1: a date, "October 7, 2026", 2: number of photos */
        _n('Made on %1$s from %2$s photo.', 'Made on %1$s from %2$s photos.', max(1, (int) ($r['photos'] ?? 2)), 'optimi-360-spin'),
        optimi_360_spin_owner_date((int) ($r['made_at'] ?? 0)), optimi_360_spin_number(max(1, (int) ($r['photos'] ?? 2))));
}

/** "Extra takes: 2 of 3 left, until October 21, 2026." or why there are none; '' before the first 360. */
function optimi_360_spin_takes_line(array $offer): string
{
    if ($offer['mode'] === 'spin') {
        return '';
    }
    if ($offer['mode'] === 'paid_again') {
        return $offer['why'];
    }

    /* translators: 1: extra takes left, 2: extra takes per spin, 3: a date */
    return optimi_360_spin_sprintf(__('Extra takes: %1$s of %2$s left, until %3$s.', 'optimi-360-spin'), optimi_360_spin_number($offer['left']), optimi_360_spin_number($offer['per']), optimi_360_spin_owner_date($offer['until']));
}

// -- the box ---------------------------------------------------------------------------

// Every part below is built by the optimi_360_spin_box_* helpers, which escape what they print, and every
// echo of their HTML goes through wp_kses() with the module's own list (includes/kses.php).

/**
 * The box's body for one product, as HTML: one state at a time, the one that
 * matters most first. The line from the last action is not in it: the script
 * puts it in the box's one message slot.
 */
function optimi_360_spin_box_html(int $postId): string
{
    $productId = optimi_360_spin_spin_product($postId);
    $product   = $productId > 0 ? wc_get_product($productId) : null;
    ob_start();

    if (!$product instanceof WC_Product) {
        echo wp_kses(optimi_360_spin_box_chip('none', __('Not started', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
        echo wp_kses(optimi_360_spin_box_line(esc_html__('Save the product first.', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
        return (string) ob_get_clean();
    }
    if ($productId !== $postId) {
        echo '<p class="optimi-360-spin-quiet">' . esc_html__('This 360 belongs to the main product: its translations and variations show the same one.', 'optimi-360-spin') . '</p>';
    }

    $ids       = optimi_360_spin_photo_ids($product);
    $viewsInfo = optimi_360_spin_views($productId, $ids);
    $views     = $viewsInfo['views'];
    $spend     = optimi_360_spin_can_spend($productId);

    // 1. Not connected (0.5.1): everything that runs on the store alone works - the sides are marked here, a 360 in
    // use is shown or hidden, a finished take already on the store is put in use. Only making a 360 needs Optimi.
    if (optimi_360_spin_settings()['key'] === '') {
        $live    = optimi_360_spin_live($productId);
        $results = optimi_360_spin_results($productId);
        if ($live !== null) {
            $liveState = optimi_360_spin_live_state($productId, $live);
            echo wp_kses(optimi_360_spin_box_chip($liveState === 'live' ? 'good' : ($liveState === 'hidden' ? 'none' : 'accent'),
                $liveState === 'live' ? __('Live', 'optimi-360-spin') : ($liveState === 'hidden' ? __('Hidden', 'optimi-360-spin') : __('In use', 'optimi-360-spin'))), optimi_360_spin_kses_allowed());
            optimi_360_spin_box_poster($live);
        } elseif ($results !== []) {
            echo wp_kses(optimi_360_spin_box_chip('accent', __('Ready', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
            optimi_360_spin_box_poster($results[0]);
        } else {
            echo wp_kses(optimi_360_spin_box_chip('none', __('Not connected', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
        }
        optimi_360_spin_box_photos($productId, $ids, $viewsInfo, true, false);   // "Let Optimi find the sides" is Optimi's: not here
        if ($live !== null || $results !== []) {   // the look view is the store's own: turn, compare, put a take in use
            echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('Look at your 360', 'optimi-360-spin'), 'primary', ['data-look' => '1', 'aria-haspopup' => 'dialog'])
                . ($live !== null ? optimi_360_spin_live_buttons($productId, !empty($live['shown'])) : '') . '</div>', optimi_360_spin_kses_allowed());
        }
        echo wp_kses(optimi_360_spin_box_line(esc_html__('Connect Optimi 360 Spin to make a 360 of this product.', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
        echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('Connect', 'optimi-360-spin'), $live === null && $results === [] ? 'primary' : 'secondary', [], admin_url('admin.php?page=' . OPTIMI_360_SPIN_PAGE)) . '</div>', optimi_360_spin_kses_allowed());
        echo '<p class="optimi-360-spin-quiet">' . esc_html__('Nothing is sent to Optimi before you choose where your data is processed.', 'optimi-360-spin') . '</p>';
        optimi_360_spin_look_view($productId, $product, $results, $live, [], ['credits' => null], false, false);   // $spend false: nothing of Optimi's is drawn
        return (string) ob_get_clean();
    }

    $state = optimi_360_spin_state();
    // 2. The key refused or the plugin too old: nothing can be made until the owner acts on the plugin's page.
    if (in_array($state['state'], [Client::STATE_KEY_REFUSED, Client::STATE_UPDATE_MODULE], true)) {
        echo wp_kses(optimi_360_spin_box_chip('bad', optimi_360_spin_state_label((string) $state['state'], $state['code'])), optimi_360_spin_kses_allowed());
        // What runs on the store alone still works here, as in branch 1: the sides, Show/Hide, Use this 360.
        $live    = optimi_360_spin_live($productId);
        $results = optimi_360_spin_results($productId);
        if ($live !== null || $results !== []) {
            optimi_360_spin_box_poster($live ?? $results[0]);
        }
        optimi_360_spin_box_photos($productId, $ids, $viewsInfo, true, false);   // "Let Optimi find the sides" is Optimi's: not here
        if ($live !== null || $results !== []) {   // Look is secondary here: "Open Optimi 360 Spin" stays the box's one primary
            echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('Look at your 360', 'optimi-360-spin'), 'secondary', ['data-look' => '1', 'aria-haspopup' => 'dialog'])
                . ($live !== null ? optimi_360_spin_live_buttons($productId, !empty($live['shown'])) : '') . '</div>', optimi_360_spin_kses_allowed());
        }
        echo wp_kses(optimi_360_spin_box_line(esc_html(optimi_360_spin_state_explanation((string) $state['state'], $state['code'], $state['site'])), 'bad'), optimi_360_spin_kses_allowed());
        echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('Open Optimi 360 Spin', 'optimi-360-spin'), 'primary', [], admin_url('admin.php?page=' . OPTIMI_360_SPIN_PAGE)) . '</div>', optimi_360_spin_kses_allowed());
        optimi_360_spin_look_view($productId, $product, $results, $live, [], ['credits' => null], false, false);   // $spend false: nothing of Optimi's is drawn
        return (string) ob_get_clean();
    }

    $ready   = optimi_360_spin_readiness($views);
    $job     = optimi_360_spin_job($productId);
    $results = optimi_360_spin_results($productId);
    $live    = optimi_360_spin_live($productId);
    $facts   = optimi_360_spin_facts($productId);
    $offer   = optimi_360_spin_offer($facts['row'] ?? null, $views);
    $left    = optimi_360_spin_credits_left();
    $have    = (int) $left['credits'];
    $noSpins = $left['credits'] !== null && $have <= 0;
    $open    = $job !== null && in_array($job['phase'], ['submitting', 'queued', 'running', 'fetching'], true);

    // 3. A label job: Optimi is looking at the photos.
    if ($job !== null && $job['kind'] === 'label') {
        if ($open) {
            echo wp_kses(optimi_360_spin_box_chip('busy', __('Checking photos', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
            optimi_360_spin_box_photos($productId, $ids, $viewsInfo, false, false);
            echo wp_kses(optimi_360_spin_box_line(esc_html__('Optimi is looking at your photos', 'optimi-360-spin') . ' · ' . optimi_360_spin_elapsed((int) $job['submitted_at']), 'wait'), optimi_360_spin_kses_allowed());
            echo '<p class="optimi-360-spin-quiet">' . esc_html__('A few seconds. The suggestion replaces the guess when it\'s done.', 'optimi-360-spin') . '</p>';
            echo '<span class="optimi-360-spin-poll" hidden></span>';
            return (string) ob_get_clean();
        }
        $job = null;   // a finished label job says nothing here: the captions show its answer
    }

    // 4. A spin or take job, open or just ended.
    if ($job !== null && in_array($job['phase'], ['submitting', 'queued', 'running', 'fetching', 'needs_spin', 'restart', 'failed', 'cancelled'], true)) {
        optimi_360_spin_box_job($productId, $job, $spend, $offer, $left, $noSpins, $ids, $viewsInfo, $results, $live);
        return (string) ob_get_clean();
    }

    // 5. A result to look at (the newest take, not in use yet).
    if ($results !== []) {
        optimi_360_spin_box_result($productId, $product, $results, $live, $offer, $left, $noSpins, $spend);
        return (string) ob_get_clean();
    }

    // 6. The 360 in use: live or hidden.
    if ($live !== null) {
        optimi_360_spin_box_live($productId, $product, $live, $offer, $left, $noSpins, $spend);
        return (string) ob_get_clean();
    }

    // 6b. In a batch's line, or waiting for credits (includes/batch.php; presentation plan 8.2).
    $queued = optimi_360_spin_queued($productId);
    if ($queued !== null) {
        optimi_360_spin_box_photos($productId, $ids, $viewsInfo, false, false);
        if ($queued['state'] === 'line') {
            echo wp_kses(optimi_360_spin_box_chip('busy', __('In line', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
            echo wp_kses(optimi_360_spin_box_line('<strong>' . esc_html__('In line.', 'optimi-360-spin') . '</strong> ' . esc_html__('Your 360s go one at a time, in this order.', 'optimi-360-spin'), 'wait'), optimi_360_spin_kses_allowed());
            echo '<p class="optimi-360-spin-quiet">' . esc_html__('You can leave this page; it continues by itself.', 'optimi-360-spin') . '</p>';
        } else {
            echo wp_kses(optimi_360_spin_box_chip('warn', __('Waiting for credits', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
            echo wp_kses(optimi_360_spin_box_line('<strong>' . esc_html__('Waiting for credits.', 'optimi-360-spin') . '</strong> ' . esc_html__('It waits until you have credits for Optimi 360 Spin. Your 360s keep showing.', 'optimi-360-spin'), 'warn'), optimi_360_spin_kses_allowed());
            echo wp_kses('<div class="optimi-360-spin-actions">' . ($spend ? optimi_360_spin_box_buy('primary') : '') . '</div>', optimi_360_spin_kses_allowed());
            echo '<p class="optimi-360-spin-quiet">' . esc_html__('Buy credits and it continues by itself.', 'optimi-360-spin') . '</p>';
        }
        if ($spend) {
            echo wp_kses('<p class="optimi-360-spin-actions optimi-360-spin-actions--small">' . optimi_360_spin_box_button(__('Take it out of the line', 'optimi-360-spin'), 'link', ['data-do' => 'unqueue']) . '</p>', optimi_360_spin_kses_allowed());
        }
        echo '<span class="optimi-360-spin-poll" hidden></span>';
        return (string) ob_get_clean();
    }

    // 7. Out of spins, and the next press would need one.
    if ($noSpins && $spend) {
        echo wp_kses(optimi_360_spin_box_chip('none', __('Out of credits', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
        optimi_360_spin_box_photos($productId, $ids, $viewsInfo, true, false);
        echo wp_kses(optimi_360_spin_box_line(esc_html__('You\'re out of credits. Your 360s keep showing.', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
        echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_buy('primary') . '</div>', optimi_360_spin_kses_allowed());
        // After Buy credits and the return to this tab, the box asks once for the new numbers (assets/metabox.js).
        // 0.4.0: no pack or price here (no money amount in the module); the Optimi Portal says what credits cost.
        echo '<p class="optimi-360-spin-quiet">' . esc_html(__('One credit makes one 360.', 'optimi-360-spin') . ' ' . __('Checkout is in the Optimi Portal.', 'optimi-360-spin')) . '</p>';
        return (string) ob_get_clean();
    }

    // 8. Ready (or nearly): the photos with their sides, Create 360. The chip says what the line says (walk W3).
    echo wp_kses(optimi_360_spin_box_chip('none', $ready['ok'] ? __('Ready for a 360', 'optimi-360-spin') : __('Not started', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
    optimi_360_spin_box_photos($productId, $ids, $viewsInfo, true, $spend && count($ids) >= 2);
    if ($ids === []) {
        echo wp_kses(optimi_360_spin_box_line(esc_html__('Add a front and a back photo to the product images first.', 'optimi-360-spin'), 'warn'), optimi_360_spin_kses_allowed());
        return (string) ob_get_clean();
    }
    echo wp_kses(optimi_360_spin_box_line(esc_html($ready['text']), $ready['ok'] ? 'good' : 'warn'), optimi_360_spin_kses_allowed());
    if (count($ids) < 2 && current_user_can('edit_product', $productId)) {
        // One photo: the way to the second is right here (WooCommerce's own gallery frame; the box's script opens it).
        echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('Add a photo', 'optimi-360-spin'), 'quiet', ['data-gallery' => '1']) . '</div>', optimi_360_spin_kses_allowed());
        echo '<p class="optimi-360-spin-quiet">' . esc_html__('Then press Update to save the product.', 'optimi-360-spin') . '</p>';
        return (string) ob_get_clean();
    }
    if (!$spend) {
        echo '<p class="optimi-360-spin-quiet">' . esc_html__('Only a shop manager or administrator can create 360s.', 'optimi-360-spin') . '</p>';
        return (string) ob_get_clean();
    }
    optimi_360_spin_box_create($offer, $left, $have, $ready['ok'], __('Create 360', 'optimi-360-spin'));

    return (string) ob_get_clean();
}

/** "1 min 20", ticking in the browser from the server's number. */
function optimi_360_spin_elapsed(int $since): string
{
    $s = max(0, time() - $since);

    return '<span data-elapsed="' . (int) $s . '">' . esc_html(optimi_360_spin_span($s)) . '</span>';
}

/**
 * The photos with their sides as captions; "Change" reveals the side
 * dropdowns (saved at once) and, when allowed, "Let Optimi find the sides".
 * $editable: the owner may change the sides now (no job open).
 */
function optimi_360_spin_box_photos(int $productId, array $ids, array $viewsInfo, bool $editable, bool $canLabel): void
{
    if ($ids === []) {
        return;
    }
    $editable = $editable && current_user_can('edit_product', $productId);
    echo '<div class="optimi-360-spin-photos">';
    echo '<div class="optimi-360-spin-photos__grid">';
    foreach (array_values($ids) as $i => $id) {
        $view  = $viewsInfo['views'][$id] ?? 'skip';
        $title = trim(wp_strip_all_tags(html_entity_decode((string) get_the_title($id), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $n     = optimi_360_spin_number($i + 1);
        // A name per photo (sprint a11y 3): the select says which photo it is for, the thumbnail what it shows.
        $alt   = $title !== ''
            /* translators: 1: the photo's place among the product's images, "2", 2: the photo's title */
            ? sprintf(__('Photo %1$s: %2$s', 'optimi-360-spin'), $n, $title)
            /* translators: %s: the photo's place among the product's images, "2" */
            : sprintf(__('Photo %s', 'optimi-360-spin'), $n);
        $name  = $title !== ''
            /* translators: 1: the photo's place among the product's images, "2", 2: the photo's title */
            ? sprintf(__('Side of photo %1$s: %2$s', 'optimi-360-spin'), $n, $title)
            /* translators: %s: the photo's place among the product's images, "2" */
            : sprintf(__('Side of photo %s', 'optimi-360-spin'), $n);
        echo '<figure class="optimi-360-spin-photo' . ($view === 'skip' ? ' is-skip' : '') . '">';
        echo wp_kses(wp_get_attachment_image($id, 'thumbnail', false, ['class' => 'optimi-360-spin-thumb', 'alt' => $alt]), optimi_360_spin_kses_allowed());
        echo wp_kses('<figcaption class="optimi-360-spin-photo__side">' . ($view === 'skip' ? '' : optimi_360_spin_box_icon('check')) . '<span>' . esc_html(optimi_360_spin_view_label($view)) . '</span></figcaption>', optimi_360_spin_kses_allowed());
        if ($editable) {
            echo '<select name="optimi_360_spin_view[' . (int) $id . ']" data-attachment="' . (int) $id . '" aria-label="' . esc_attr($name) . '" hidden>';
            foreach (OPTIMI_360_SPIN_VIEWS as $v) {
                printf('<option value="%s"%s>%s</option>', esc_attr($v), selected($view, $v, false), esc_html(optimi_360_spin_view_label($v)));
            }
            echo '</select>';
        }
        echo '</figure>';
    }
    echo '</div>';
    if ($editable) {
        $labels = get_post_meta($productId, OPTIMI_360_SPIN_LABELS_META, true);
        if ($viewsInfo['source'] === 'owner') {
            $text = __('You set the sides.', 'optimi-360-spin');
        } elseif ($viewsInfo['source'] === 'labeller') {
            $text = is_array($labels) && !empty($labels['sure']) ? __('Optimi found the front and the back.', 'optimi-360-spin') : __('Optimi isn\'t sure which photo is the back. Check it.', 'optimi-360-spin');
        } else {
            $text = __('Our guess from the photo order and file names.', 'optimi-360-spin');
        }
        echo wp_kses('<p class="optimi-360-spin-roles"><span class="optimi-360-spin-quiet">' . esc_html($text) . '</span>'
            . optimi_360_spin_box_button(__('Change', 'optimi-360-spin'), 'link', ['data-edit' => '1', 'data-done' => __('Done', 'optimi-360-spin'), 'aria-expanded' => 'false']) . '</p>', optimi_360_spin_kses_allowed());
        if ($viewsInfo['source'] !== 'owner') {
            // The suggestion pre-fills; the owner's own press makes it theirs (presentation plan 6.1 item 1).
            echo wp_kses('<p class="optimi-360-spin-actions optimi-360-spin-actions--small">' . optimi_360_spin_box_button(__('These are right', 'optimi-360-spin'), 'quiet', ['data-do' => 'confirm_views']) . '</p>', optimi_360_spin_kses_allowed());
        }
        echo '<div class="optimi-360-spin-photos__tools" hidden>';
        echo '<p class="optimi-360-spin-quiet">' . esc_html__('A change is saved at once.', 'optimi-360-spin') . '</p>';
        // Which photo is Right and which is Left, in the engine's sense (0.4.4; REPORT-3 2: the kettle's spout).
        echo '<p class="optimi-360-spin-quiet">' . esc_html__('Right side: turn the product a quarter so the side on your right in the front photo faces you. Its front now points to your left. Left side: the same the other way round.', 'optimi-360-spin') . '</p>';
        if ($canLabel) {
            echo wp_kses('<p>' . optimi_360_spin_box_button(__('Let Optimi find the sides', 'optimi-360-spin'), 'quiet', ['data-do' => 'label']) . '</p>', optimi_360_spin_kses_allowed());
        }
        echo '</div>';
    }
    echo '</div>';
}

/** The 360's poster (one frame) with the 360° chip: the box's picture when a 360 exists. The turnable one is in the look view. */
function optimi_360_spin_box_poster(array $r): void
{
    $viewer = is_array($r['viewer'] ?? null) ? $r['viewer'] : [];
    $n      = max(1, (int) ($viewer['n'] ?? OPTIMI_360_SPIN_FRAMES));
    $poster = max(0, min($n - 1, (int) ($viewer['poster'] ?? 0)));
    $src    = optimi_360_spin_frames_url() . '/' . $r['path'] . '/' . optimi_360_spin_frame_name($poster);
    $w      = max(1, (int) ($viewer['w'] ?? 960));
    $h      = max(1, (int) ($viewer['h'] ?? 960));
    echo '<div class="optimi-360-spin-poster" style="aspect-ratio:' . esc_attr($w . '/' . $h) . '">';
    echo '<img src="' . esc_url($src) . '" width="' . (int) $w . '" height="' . (int) $h . '" alt="" decoding="async">';
    echo wp_kses('<span class="optimi-360-spin-poster__chip" aria-hidden="true">' . optimi_360_spin_box_icon('mark') . '360°</span>', optimi_360_spin_kses_allowed());
    echo '</div>';
}

/** Create 360 / Try again: the one button and the cost line; a confirm panel when it is a paid second try. */
function optimi_360_spin_box_create(array $offer, array $left, int $have, bool $ready, string $label): void
{
    $dis = $ready ? [] : ['disabled' => true];
    if ($offer['mode'] === 'take' || $offer['mode'] === 'reshoot') {
        /* translators: 1: extra takes left, 2: extra takes per spin */
        $takes = sprintf(__('An extra take uses no credit (%1$s of %2$s left).', 'optimi-360-spin'), optimi_360_spin_number($offer['left']), optimi_360_spin_number($offer['per']));
        echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button($label, 'primary', ['data-do' => 'take'] + $dis) . '</div>', optimi_360_spin_kses_allowed());
        if ($ready) {
            echo '<p class="optimi-360-spin-quiet">' . esc_html($takes) . ($offer['mode'] === 'reshoot' ? ' ' . esc_html__('If the new photo looks like another product, we ask you first. No credit is used before that.', 'optimi-360-spin') : '') . '</p>';
        }
        return;
    }
    if ($offer['mode'] === 'paid_again') {
        echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('Try again using 1 credit', 'optimi-360-spin'), 'primary', ['data-confirm' => 'again'] + $dis) . '</div>', optimi_360_spin_kses_allowed());
        echo '<p class="optimi-360-spin-quiet">' . esc_html($offer['why']) . '</p>';
        optimi_360_spin_box_confirm('again', $offer, $have);
        return;
    }
    // The cost is on the button (CLAUDE.md 14): "Create the 360 (1 spin, you have 24)", as in the Setup guide.
    if ($left['credits'] !== null) {
        $label = optimi_360_spin_guide_cost_label($left);
    }
    echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button($label, 'primary', ['data-do' => 'create'] + $dis) . '</div>', optimi_360_spin_kses_allowed());
    if ($ready) {
        // What a press uses, only while there is something to press (walk W3). The button says the count; the line says the rule.
        echo '<p class="optimi-360-spin-quiet">' . esc_html($left['credits'] !== null ? __('A 360 that fails uses no credit.', 'optimi-360-spin') : optimi_360_spin_cost_line($left)) . '</p>';
    }
}

/** The confirm panel of a paid second try: asked first, nothing is sent before "Use 1 spin". */
function optimi_360_spin_box_confirm(string $key, array $offer, int $have): void
{
    echo '<div class="optimi-360-spin-confirm" data-panel="' . esc_attr($key) . '" hidden>';
    echo '<p><strong>' . esc_html__('Try again using 1 credit?', 'optimi-360-spin') . '</strong></p>';
    echo '<p>' . esc_html($offer['why']) . ' ' . esc_html(sprintf(
        /* translators: 1: extra takes per spin, 2: credits the owner has */
        __('Another try uses 1 credit and comes with %1$s new extra takes for 14 days. You have %2$s credits.', 'optimi-360-spin'),
        optimi_360_spin_number($offer['per']), optimi_360_spin_number($have))) . '</p>';
    echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('Use 1 credit', 'optimi-360-spin'), 'primary', ['data-do' => 'create_confirmed'])
        . optimi_360_spin_box_button(__('Never mind', 'optimi-360-spin'), 'quiet', ['data-cancel' => $key]) . '</div>', optimi_360_spin_kses_allowed());
    echo '</div>';
}

/** A spin or take job: queued, creating, saving, a question, or how it ended (presentation plan 8.2). */
function optimi_360_spin_box_job(int $productId, array $job, bool $spend, array $offer, array $left, bool $noSpins, array $ids, array $viewsInfo, array $results, ?array $live): void
{
    $since  = time() - (int) ($job['phase_since'] ?? time());
    $global = optimi_360_spin_state()['state'] === Client::STATE_TRY_AGAIN_LATER;
    $have   = (int) $left['credits'];
    // The job's reference is for a question to Optimi about how a job ended: only an end state shows it, quietly
    // with its time (failed, canceled). While it runs, Details say what it uses, and nothing after a cancel (walk W3).
    $details   = [];
    $canceling = !empty($job['cancel_asked']) && in_array($job['phase'], ['submitting', 'queued', 'running'], true);
    if (!$canceling && is_string($job['funded_by'] ?? null) && in_array($job['phase'], ['submitting', 'queued', 'running', 'fetching'], true)) {
        $funded = ['credit' => __('1 credit', 'optimi-360-spin'), 'take' => __('an extra take', 'optimi-360-spin')];
        /* translators: %s: what this job uses when it succeeds, e.g. "1 credit" */
        $details[] = esc_html(sprintf(__('Uses %s when it succeeds.', 'optimi-360-spin'), $funded[$job['funded_by']] ?? $job['funded_by']));
    }

    // A take on a live product: the store goes on showing the 360 in use (walk W3).
    $keeps = $live !== null && !empty($live['shown']) && in_array($job['phase'], ['submitting', 'queued', 'running', 'fetching'], true)
        ? '<p class="optimi-360-spin-quiet">' . esc_html__('Your store keeps showing the current 360.', 'optimi-360-spin') . '</p>' : '';

    switch ($canceling ? 'canceling' : $job['phase']) {
        case 'canceling':
            // Optimi accepted the cancel; the job ends as Canceled (or, if it had already started, as it ends).
            optimi_360_spin_box_photos($productId, $ids, $viewsInfo, false, false);
            echo wp_kses(optimi_360_spin_box_chip('busy', __('Canceling', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
            echo wp_kses(optimi_360_spin_box_line(esc_html__('Canceling', 'optimi-360-spin') . ' · ' . optimi_360_spin_elapsed((int) $job['cancel_asked']), 'wait'), optimi_360_spin_kses_allowed());
            echo '<p class="optimi-360-spin-quiet">' . esc_html__('Optimi is stopping it. This box shows how it ends.', 'optimi-360-spin') . '</p>';
            echo wp_kses($keeps, optimi_360_spin_kses_allowed());
            break;

        case 'submitting':
        case 'queued':
            optimi_360_spin_box_photos($productId, $ids, $viewsInfo, false, false);
            echo wp_kses(optimi_360_spin_box_stepper('queued'), optimi_360_spin_kses_allowed());
            if (!empty($job['retried'])) {
                // The app tries a failed attempt again (walk W3: "Queued" with "Usually starts within a minute" at 4 min 42 read false).
                echo wp_kses(optimi_360_spin_box_chip('busy', __('Trying again', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
                echo wp_kses(optimi_360_spin_box_line(esc_html__('Trying again', 'optimi-360-spin') . ' · ' . optimi_360_spin_elapsed((int) $job['submitted_at']), 'wait'), optimi_360_spin_kses_allowed());
                echo '<p class="optimi-360-spin-quiet">' . esc_html__('The first try didn\'t work, so Optimi is trying again. Nothing is used until it succeeds. You can leave this page.', 'optimi-360-spin') . '</p>';
            } elseif (!empty($job['waiting']) && ($job['code'] ?? null) === 'in_flight') {
                // The app makes 3 at once for a store; this one waits its turn (gate 0.4.2, POLISH 4).
                echo wp_kses(optimi_360_spin_box_chip('busy', __('Queued', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
                echo wp_kses(optimi_360_spin_box_line(esc_html__('Queued', 'optimi-360-spin') . ' · ' . optimi_360_spin_elapsed((int) $job['submitted_at']), 'wait'), optimi_360_spin_kses_allowed());
                echo '<p class="optimi-360-spin-quiet">' . esc_html(optimi_360_spin_in_flight_line()) . ' ' . esc_html__('You can leave this page.', 'optimi-360-spin') . '</p>';
            } elseif (!empty($job['waiting']) || $global || ($job['phase'] === 'queued' && $since > 60)) {
                echo wp_kses(optimi_360_spin_box_chip('busy', __('Waiting for Optimi', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
                echo wp_kses(optimi_360_spin_box_line(esc_html__('Waiting for Optimi', 'optimi-360-spin') . ' · ' . optimi_360_spin_elapsed((int) $job['submitted_at']), 'wait'), optimi_360_spin_kses_allowed());
                echo '<p class="optimi-360-spin-quiet">' . esc_html__('Optimi is busy right now. Your place is saved, and nothing is used until it succeeds. You can leave this page.', 'optimi-360-spin') . '</p>';
            } else {
                echo wp_kses(optimi_360_spin_box_chip('busy', __('Queued', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
                echo wp_kses(optimi_360_spin_box_line(esc_html__('Queued', 'optimi-360-spin') . ' · ' . optimi_360_spin_elapsed((int) $job['submitted_at']), 'wait'), optimi_360_spin_kses_allowed());
                echo '<p class="optimi-360-spin-quiet">' . esc_html__('Usually starts within a minute. You can leave this page.', 'optimi-360-spin') . '</p>';
            }
            echo wp_kses($keeps, optimi_360_spin_kses_allowed());
            if ($job['phase'] === 'queued' && $spend) {
                echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('Cancel', 'optimi-360-spin'), 'quiet', ['data-do' => 'cancel']) . '</div>', optimi_360_spin_kses_allowed());
            }
            break;

        case 'running':
            optimi_360_spin_box_photos($productId, $ids, $viewsInfo, false, false);
            echo wp_kses(optimi_360_spin_box_stepper('running'), optimi_360_spin_kses_allowed());
            echo wp_kses(optimi_360_spin_box_chip('busy', __('Creating', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
            if ($since > 240) {
                echo wp_kses(optimi_360_spin_box_line(esc_html__('Taking longer than usual', 'optimi-360-spin') . ' · ' . optimi_360_spin_elapsed((int) $job['submitted_at']), 'wait'), optimi_360_spin_kses_allowed());
                echo '<p class="optimi-360-spin-quiet">' . esc_html__('Nothing is wrong yet. Nothing is used until it succeeds. You can leave this page.', 'optimi-360-spin') . '</p>';
            } else {
                echo wp_kses(optimi_360_spin_box_line(esc_html__('Creating', 'optimi-360-spin') . ' · ' . optimi_360_spin_elapsed((int) $job['submitted_at']), 'wait'), optimi_360_spin_kses_allowed());
                echo '<p class="optimi-360-spin-quiet">' . esc_html__('Usually 2 to 4 minutes. You can leave this page.', 'optimi-360-spin') . '</p>';
            }
            echo wp_kses($keeps, optimi_360_spin_kses_allowed());
            break;

        case 'fetching':
            optimi_360_spin_box_photos($productId, $ids, $viewsInfo, false, false);
            echo wp_kses(optimi_360_spin_box_stepper('fetching'), optimi_360_spin_kses_allowed());
            $got = optimi_360_spin_job_files_present($job);
            $all = count((array) $job['files']);
            echo wp_kses(optimi_360_spin_box_chip('busy', __('Saving', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
            echo wp_kses(optimi_360_spin_box_line(esc_html__('Saving to your website', 'optimi-360-spin') . ' · ' . esc_html(sprintf(
                /* translators: 1: files saved, 2: files in all */
                __('%1$s of %2$s files', 'optimi-360-spin'), optimi_360_spin_number($got), optimi_360_spin_number($all))), 'wait'), optimi_360_spin_kses_allowed());
            $slow = time() - (int) get_option('optimi_360_spin_poll_at', 0) > 900;
            echo '<p class="optimi-360-spin-quiet">' . esc_html($slow
                ? __('Your website is saving it more slowly than usual; it continues while this page is open.', 'optimi-360-spin')
                : __('Nearly there. You can leave this page.', 'optimi-360-spin')) . '</p>';
            echo wp_kses($keeps, optimi_360_spin_kses_allowed());
            break;

        case 'needs_spin':
            optimi_360_spin_box_photos($productId, $ids, $viewsInfo, false, false);
            echo wp_kses(optimi_360_spin_box_chip('warn', __('Waiting for you', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
            echo wp_kses(optimi_360_spin_box_line('<strong>' . esc_html__('A different product?', 'optimi-360-spin') . '</strong> ' . esc_html__('The new photo doesn\'t look like the same product, so this would use 1 credit. Nothing was used.', 'optimi-360-spin'), 'warn'), optimi_360_spin_kses_allowed());
            echo '<div class="optimi-360-spin-actions">';
            if ($spend) {
                echo wp_kses(optimi_360_spin_box_button(__('Use 1 credit', 'optimi-360-spin'), 'primary', ['data-do' => 'create_confirmed']), optimi_360_spin_kses_allowed());
            }
            echo wp_kses(optimi_360_spin_box_button(__('Never mind', 'optimi-360-spin'), 'quiet', ['data-do' => 'dismiss']) . '</div>', optimi_360_spin_kses_allowed());
            echo '<p class="optimi-360-spin-quiet">' . esc_html(optimi_360_spin_cost_line($left)) . '</p>';
            break;

        case 'restart':
            optimi_360_spin_box_photos($productId, $ids, $viewsInfo, false, false);
            // Expired (presentation plan 8.2): the frames were gone before this website fetched them all.
            echo wp_kses(optimi_360_spin_box_chip('warn', __('Expired', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
            echo wp_kses(optimi_360_spin_box_line('<strong>' . esc_html__('The frames expired before your website could fetch them.', 'optimi-360-spin') . '</strong> ' . esc_html__('This happens when a website is offline for days. Nothing was lost but time.', 'optimi-360-spin'), 'warn'), optimi_360_spin_kses_allowed());
            if ($spend) {
                echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('Make it again (uses no credit)', 'optimi-360-spin'), 'primary', ['data-do' => 'restore']) . '</div>', optimi_360_spin_kses_allowed());
            }
            break;

        case 'cancelled':
            optimi_360_spin_box_photos($productId, $ids, $viewsInfo, false, false);
            echo wp_kses(optimi_360_spin_box_chip('none', __('Canceled', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
            echo wp_kses(optimi_360_spin_box_line('<strong>' . esc_html__('Canceled.', 'optimi-360-spin') . '</strong> ' . esc_html__('No credit was used.', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
            echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('OK', 'optimi-360-spin'), 'primary', ['data-do' => 'dismiss']) . '</div>', optimi_360_spin_kses_allowed());
            $details = optimi_360_spin_reference_detail($job);
            break;

        case 'failed':
            optimi_360_spin_box_photos($productId, $ids, $viewsInfo, false, false);
            $afterDone = optimi_360_spin_failed_after_done($job);
            $qa        = ($job['outcome'] ?? null) === 'qa_fail';
            // One word per state (walk W3): the chip says what the line says.
            // On a live product only an extra take failed: the chip says it as the list does (walk W3, O7).
            echo wp_kses($live !== null && !empty($live['shown'])
                ? optimi_360_spin_box_chip('warn', __('Live', 'optimi-360-spin') . ' · ' . __('Last take failed', 'optimi-360-spin'))
                : optimi_360_spin_box_chip('bad', $qa && !$afterDone ? __('Rejected', 'optimi-360-spin') : __('Failed', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
            // A failure can hide a 360 the owner has: the button says where it goes, the quiet line says it is there.
            $earlier = $results !== [] || $live !== null;
            $back    = $earlier ? __('Back to my 360', 'optimi-360-spin') : __('OK', 'optimi-360-spin');
            $kept    = $earlier ? '<p class="optimi-360-spin-quiet">' . esc_html__('Your earlier 360 is still here.', 'optimi-360-spin') . '</p>' : '';
            // "Ask a question" as a link to the portal (walk W3).
            $ask     = '<a href="' . esc_url(optimi_360_spin_app_url()) . '" target="_blank" rel="noopener">' . esc_html__('Ask a question', 'optimi-360-spin')
                . '<span class="screen-reader-text"> ' . esc_html__('(opens in a new tab)', 'optimi-360-spin') . '</span></a>';
            if ($afterDone) {
                // A result Optimi finished but this website refused (review S3) was used: never "try again" for it.
                echo wp_kses(optimi_360_spin_box_line('<strong>' . esc_html__('Failed on your website.', 'optimi-360-spin') . '</strong> ' . esc_html__('Your website couldn\'t use what Optimi sent. No credit was used.', 'optimi-360-spin'), 'bad'), optimi_360_spin_kses_allowed());
                echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button($back, 'primary', ['data-do' => 'dismiss']) . '</div>', optimi_360_spin_kses_allowed());
                echo wp_kses($kept, optimi_360_spin_kses_allowed());
                /* translators: %s: the link "Ask a question" */
                echo wp_kses('<p class="optimi-360-spin-quiet">' . sprintf(esc_html__('%s in the Optimi Portal and we\'ll sort it out.', 'optimi-360-spin'), $ask) . '</p>', optimi_360_spin_kses_allowed());
            } else {
                // A failure the photos caused says what to do (platform-api 13.1); any other render fault is ours.
                $why = $qa ? '' : optimi_360_spin_fail_reason_line($job);
                echo wp_kses(optimi_360_spin_box_line($qa
                    ? '<strong>' . esc_html__('Rejected.', 'optimi-360-spin') . '</strong> ' . esc_html__('Our check rejected the 360.', 'optimi-360-spin')
                    : '<strong>' . esc_html__('Not working.', 'optimi-360-spin') . '</strong> ' . esc_html($why !== '' ? $why : __('This 360 could not be made.', 'optimi-360-spin')), 'bad'), optimi_360_spin_kses_allowed());
                // Photo advice only when our quality check rejected it; a render fault is ours, not the photos' (smoke F4).
                $tip = $qa
                    ? esc_html__('Fails twice? A back photo with the same light and distance as the front helps most.', 'optimi-360-spin')
                    /* translators: %s: the link "Ask a question" */
                    : ($why !== '' ? sprintf(esc_html__('Keeps failing? %s in the Optimi Portal.', 'optimi-360-spin'), $ask)
                        : esc_html__('Try again. If it fails twice, a back photo on the same background usually helps most.', 'optimi-360-spin') . ' '
                        /* translators: %s: the link "Ask a question" */
                        . sprintf(esc_html__('Keeps failing? %s in the Optimi Portal.', 'optimi-360-spin'), $ask));
                $cost = __('No credit was used.', 'optimi-360-spin');
                if (!$spend) {
                    echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button($back, 'primary', ['data-do' => 'dismiss']) . '</div>', optimi_360_spin_kses_allowed());
                } elseif ($noSpins && in_array($offer['mode'], ['spin', 'paid_again'], true)) {
                    echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_buy('primary')
                        . optimi_360_spin_box_button($back, 'quiet', ['data-do' => 'dismiss']) . '</div>', optimi_360_spin_kses_allowed());
                    $cost .= ' ' . __('You need 1 credit to try again.', 'optimi-360-spin');
                } elseif ($offer['mode'] === 'paid_again') {
                    // Try again: the same press as Create 360 (a paid second try is asked first).
                    echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('Try again using 1 credit', 'optimi-360-spin'), 'primary', ['data-confirm' => 'again'])
                        . optimi_360_spin_box_button($back, 'quiet', ['data-do' => 'dismiss']) . '</div>', optimi_360_spin_kses_allowed());
                } else {
                    $do = in_array($offer['mode'], ['take', 'reshoot'], true) ? 'take' : 'create';
                    echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(optimi_360_spin_try_label($left, $offer, $do), 'primary', ['data-do' => $do])
                        . optimi_360_spin_box_button($back, 'quiet', ['data-do' => 'dismiss']) . '</div>', optimi_360_spin_kses_allowed());
                    // Said once (walk W3): "No spin was used." and what another try uses, without "A failure uses no spin." again.
                    $cost .= ' ' . ($do === 'take'
                        /* translators: 1: extra takes left, 2: extra takes per spin */
                        ? sprintf(__('An extra take uses no credit (%1$s of %2$s left).', 'optimi-360-spin'), optimi_360_spin_number($offer['left']), optimi_360_spin_number($offer['per']))
                        : optimi_360_spin_retry_cost($left));
                }
                // The cost and the help on lines of their own (walk W3).
                echo '<p class="optimi-360-spin-quiet">' . esc_html($cost) . '</p>';
                echo wp_kses($kept, optimi_360_spin_kses_allowed());
                echo wp_kses('<p class="optimi-360-spin-quiet">' . $tip . '</p>', optimi_360_spin_kses_allowed());
                if ($spend && !$noSpins && $offer['mode'] === 'paid_again') {
                    optimi_360_spin_box_confirm('again', $offer, $have);
                }
            }
            // The reference with the time; engineer codes (qa_fail, internal) stay out of the owner's view (walk W3).
            $details = optimi_360_spin_reference_detail($job);
            break;
    }
    if (in_array($job['phase'], ['submitting', 'queued', 'running', 'fetching'], true)) {
        echo '<span class="optimi-360-spin-poll" hidden></span>';
    }
    echo wp_kses(optimi_360_spin_box_details($details), optimi_360_spin_kses_allowed());
}

/** An ended job's Details line: "{date} · reference {id}", or nothing. Escaped HTML in a list. */
function optimi_360_spin_reference_detail(array $job): array
{
    $when = optimi_360_spin_owner_date((int) ($job['phase_since'] ?? 0), true);
    if ($when === '' || !is_string($job['job_id'] ?? null)) {
        return [];
    }

    /* translators: 1: a date and time, 2: the job's reference */
    return [esc_html(optimi_360_spin_sprintf(__('%1$s · reference %2$s', 'optimi-360-spin'), $when, $job['job_id']))];
}

/** The newest take to look at: its poster, "Look at your 360", and the look view (hidden until opened). */
function optimi_360_spin_box_result(int $productId, WC_Product $product, array $results, ?array $live, array $offer, array $left, bool $noSpins, bool $spend): void
{
    $new   = $results[0];
    $look  = ($new['qa'] ?? 'pass') === 'look';
    $shown = $live !== null && !empty($live['shown']);
    // "Live" means one thing everywhere (walk W3, O7): a live product with a new take says so as the list does;
    // a draft or an unplaced 360 is "In use" (gate 0.4.2).
    $state = $live !== null ? optimi_360_spin_live_state($productId, $live) : 'hidden';
    echo wp_kses($shown
        ? optimi_360_spin_box_chip($state === 'live' ? 'good' : 'accent', ($state === 'live' ? __('Live', 'optimi-360-spin') : __('In use', 'optimi-360-spin')) . ' · ' . __('New take to look at', 'optimi-360-spin'))
        : optimi_360_spin_box_chip($look ? 'warn' : 'accent', $look ? __('Take a closer look', 'optimi-360-spin') : __('Ready', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
    optimi_360_spin_box_poster($new);
    echo wp_kses(optimi_360_spin_box_line($look
        ? esc_html__('Our check saw a possible flaw. Turn it all the way around before you use it.', 'optimi-360-spin')
        : esc_html__('Your 360 is ready. Look at it, then decide.', 'optimi-360-spin'), $look ? 'warn' : ''), optimi_360_spin_kses_allowed());
    echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('Look at your 360', 'optimi-360-spin'), 'primary', ['data-look' => '1', 'aria-haspopup' => 'dialog']) . '</div>', optimi_360_spin_kses_allowed());
    if ($shown) {
        echo '<p class="optimi-360-spin-quiet">' . esc_html__('Your store keeps showing the current 360.', 'optimi-360-spin') . '</p>';
    } else {
        echo '<p class="optimi-360-spin-quiet">' . esc_html__('Nothing shows on your store yet.', 'optimi-360-spin') . '</p>';
    }
    echo wp_kses(optimi_360_spin_takes_ending($offer), optimi_360_spin_kses_allowed());
    $details = [esc_html(optimi_360_spin_made_line($new)), esc_html(optimi_360_spin_takes_line($offer))];
    if ($live !== null) {
        $details[] = optimi_360_spin_live_items($productId, $live, false);
    }
    // The same "Not happy?" button as the Live state (walk W3), and one form of "Something broken?".
    $details[] = optimi_360_spin_not_happy($offer, $noSpins, $spend);
    $details[] = optimi_360_spin_report_block($productId);
    echo wp_kses(optimi_360_spin_box_details($details), optimi_360_spin_kses_allowed());
    optimi_360_spin_look_view($productId, $product, $results, $live, $offer, $left, $noSpins, $spend);
}

/**
 * What shoppers get from a 360 in use: 'live' (published and placed), 'draft' (the product is not published:
 * a draft, pending, scheduled or private), 'unplaced' (no placement chosen) or 'hidden' (the owner hid it).
 */
function optimi_360_spin_live_state(int $productId, array $live): string
{
    if (empty($live['shown'])) {
        return 'hidden';
    }
    if (get_post_status($productId) !== 'publish') {
        return 'draft';
    }

    return optimi_360_spin_placement() === '' ? 'unplaced' : 'live';
}

/** The 360 in use: live (View, Hide) or hidden (Show); another take from the Details fold through the look view. */
function optimi_360_spin_box_live(int $productId, WC_Product $product, array $live, array $offer, array $left, bool $noSpins, bool $spend): void
{
    $shown = !empty($live['shown']);
    $state = optimi_360_spin_live_state($productId, $live);
    // "Live" only when shoppers can see it: a draft or a missing placement says "In use" (gate 0.4.2, WRONG 1 and 2).
    echo wp_kses(optimi_360_spin_box_chip($state === 'live' ? 'good' : ($state === 'hidden' ? 'none' : 'accent'),
        $state === 'live' ? __('Live', 'optimi-360-spin') : ($state === 'hidden' ? __('Hidden', 'optimi-360-spin') : __('In use', 'optimi-360-spin'))), optimi_360_spin_kses_allowed());
    optimi_360_spin_box_poster($live);
    // The sides stay editable on a live 360 (0.4.4; REPORT-2 WRONG 2): add or correct left/right here, then
    // remake from the Details fold. Collapsed behind "Change", as in the other states.
    $ids = optimi_360_spin_photo_ids($product);
    optimi_360_spin_box_photos($productId, $ids, optimi_360_spin_views($productId, $ids), true, $spend && count($ids) >= 2);
    if ($shown) {
        // Where it shows follows the owner's placement (includes/placement.php); none chosen yet is said, never hidden.
        if ($state === 'draft') {
            echo wp_kses(optimi_360_spin_box_line(get_post_status($productId) === 'private'
                ? esc_html__('In use, not visible yet: the product is private. Shoppers see the 360 when you publish it.', 'optimi-360-spin')
                : esc_html__('In use, not visible yet: the product is a draft. Shoppers see the 360 when you publish it.', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
        } elseif ($state === 'unplaced') {
            echo wp_kses(optimi_360_spin_box_line(esc_html__('In use, but not placed yet: choose where it shows on the Placement tab.', 'optimi-360-spin')
                . ' <a href="' . esc_url(optimi_360_spin_tab_url('placement')) . '">' . esc_html__('Placement', 'optimi-360-spin') . '</a>'), optimi_360_spin_kses_allowed());
        } else {
            echo wp_kses(optimi_360_spin_box_line(esc_html(__('Live on your store.', 'optimi-360-spin') . ' ' . optimi_360_spin_placement_where()), 'good'), optimi_360_spin_kses_allowed());
        }
        echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_live_buttons($productId, true) . '</div>', optimi_360_spin_kses_allowed());
    } else {
        echo wp_kses(optimi_360_spin_box_line(esc_html__('Hidden on your store. Your 360 is kept.', 'optimi-360-spin')), optimi_360_spin_kses_allowed());
        echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('Show on my store', 'optimi-360-spin'), 'primary', ['data-do' => 'show']) . '</div>', optimi_360_spin_kses_allowed());
    }
    echo wp_kses(optimi_360_spin_takes_ending($offer), optimi_360_spin_kses_allowed());
    $details   = [esc_html(optimi_360_spin_made_line($live))];
    $takes     = optimi_360_spin_takes_line($offer);
    $details[] = $takes !== '' ? esc_html($takes) : '';
    $details[] = esc_html__('Shortcode for another place:', 'optimi-360-spin')
 . '<br><code class="optimi-360-spin-code">[optimi_360_spin id="' . (int) $productId . '"]</code>';
    $details[] = optimi_360_spin_not_happy($offer, $noSpins, $spend);
    $details[] = optimi_360_spin_report_block($productId);
    echo wp_kses(optimi_360_spin_box_details($details), optimi_360_spin_kses_allowed());
    optimi_360_spin_look_view($productId, $product, [], $live, $offer, $left, $noSpins, $spend);
}

/** "Not happy?" in the Details fold: another take, a paid try, or Buy spins; '' for someone who can't spend. Escaped HTML. */
function optimi_360_spin_not_happy(array $offer, bool $noSpins, bool $spend): string
{
    if (!$spend) {
        return '';
    }
    if (in_array($offer['mode'], ['take', 'reshoot'], true)) {
        /* translators: 1: extra takes left, 2: extra takes per 360 */
        $label = sprintf(__('Try another take (%1$s of %2$s left)', 'optimi-360-spin'), optimi_360_spin_number($offer['left']), optimi_360_spin_number($offer['per']));
        return esc_html__('Not happy?', 'optimi-360-spin') . ' ' . optimi_360_spin_box_button($label, 'link', ['data-look' => 'take', 'aria-haspopup' => 'dialog']);
    }
    if ($noSpins) {
        return esc_html__('Not happy? Another try uses 1 credit.', 'optimi-360-spin') . ' ' . optimi_360_spin_box_buy('link');
    }

    return esc_html__('Not happy?', 'optimi-360-spin') . ' ' . optimi_360_spin_box_button(__('Try again using 1 credit', 'optimi-360-spin'), 'link', ['data-look' => 'again', 'aria-haspopup' => 'dialog']);
}

/** View on my store + Hide (or Show), for the actions row ($primaryShow: Show is the box's primary) and the fold. */
function optimi_360_spin_live_buttons(int $productId, bool $shown): string
{
    $url = get_permalink($productId);
    $out = '';
    if ($shown) {
        if (is_string($url)) {
            $out .= optimi_360_spin_box_button(__('View on my store', 'optimi-360-spin'), 'secondary', ['target' => '_blank', 'rel' => 'noopener'], $url);
        }
        $out .= optimi_360_spin_box_button(__('Hide', 'optimi-360-spin'), 'quiet', ['data-do' => 'hide']);
    } else {
        $out .= optimi_360_spin_box_button(__('Show on my store', 'optimi-360-spin'), 'quiet', ['data-do' => 'show']);
    }

    return $out;
}

/** In the fold of the result state: what the store shows now, with its switch. */
function optimi_360_spin_live_items(int $productId, array $live, bool $unused): string
{
    $shown = !empty($live['shown']);
    /* translators: %s: a date */
    $text  = $shown ? optimi_360_spin_sprintf(__('On your store now: the 360 of %s.', 'optimi-360-spin'), optimi_360_spin_owner_date((int) ($live['made_at'] ?? 0)))
        /* translators: %s: a date */
        : optimi_360_spin_sprintf(__('Hidden on your store: the 360 of %s.', 'optimi-360-spin'), optimi_360_spin_owner_date((int) ($live['made_at'] ?? 0)));

    // A whole block with its own paragraphs (optimi_360_spin_box_details() leaves it as it is).
    return '<p>' . esc_html($text) . '</p><p class="optimi-360-spin-actions optimi-360-spin-actions--small">' . optimi_360_spin_live_buttons($productId, $shown) . '</p>';
}


/**
 * The look view: a dialog, hidden in the body until "Look at your 360". The
 * script moves it to <body> while open. Every take has its own viewer block
 * (the shop's own viewer, with the disclosure note as shoppers see it) so the
 * owner can switch between them; the 360 in use is one of them.
 */
function optimi_360_spin_look_view(int $productId, WC_Product $product, array $results, ?array $live, array $offer, array $left, bool $noSpins, bool $spend): void
{
    $takes = [];
    foreach ($results as $r) {
        $takes[] = $r + ['in_use' => false];
    }
    if ($live !== null) {
        $takes[] = $live + ['in_use' => true, 'qa' => 'pass'];
    }
    if ($takes === []) {
        return;
    }
    $name  = trim(wp_strip_all_tags(html_entity_decode($product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $id    = 'optimi-360-spin-look-' . (int) $productId;
    $front = 0;
    foreach (optimi_360_spin_views_stored($productId) as $pid => $v) {
        if ($v === 'front') {
            $front = (int) $pid;
        }
    }
    $have  = (int) $left['credits'];
    $count = count($takes);
    // The photos as a take would send them: a take refused for a photo is said here, before the press (walk W3).
    $ready = optimi_360_spin_readiness(optimi_360_spin_views($productId, optimi_360_spin_photo_ids($product))['views']);

    // Header / scrolling body / footer (walk W3: at 1280x900 the actions fell below the fold): the take switch,
    // the actions, the take panel and the view's own message line stay in the footer, always in view.
    echo '<div class="optimi-360-spin-look" role="dialog" aria-modal="true" aria-labelledby="' . esc_attr($id) . '-title" data-look-view hidden>';
    echo '<div class="optimi-360-spin-look__box">';
    echo wp_kses('<div class="optimi-360-spin-look__head"><h2 id="' . esc_attr($id) . '-title">' . optimi_360_spin_box_icon('mark') . '<span>' . esc_html__('Your 360', 'optimi-360-spin') . '</span><span class="optimi-360-spin-look__name">' . esc_html($name) . '</span></h2>'
        . '<button type="button" class="optimi-360-spin-look__close" data-look-close aria-label="' . esc_attr__('Close', 'optimi-360-spin') . '">' . optimi_360_spin_box_icon('close') . '</button></div>', optimi_360_spin_kses_allowed());

    echo '<div class="optimi-360-spin-look__body"><div class="optimi-360-spin-look__grid">';
    echo '<figure class="optimi-360-spin-look__photo"><figcaption><span>' . esc_html__('Your photo', 'optimi-360-spin') . '</span><span>' . esc_html__('front, as you shot it', 'optimi-360-spin') . '</span></figcaption>';
    if ($front > 0) {
        /* translators: %s: the product's name */
        echo wp_kses(wp_get_attachment_image($front, 'large', false, ['alt' => sprintf(__('Your front photo of %s', 'optimi-360-spin'), $name), 'class' => '']), optimi_360_spin_kses_allowed());
    } else {
        echo '<div class="optimi-360-spin-look__nophoto">' . esc_html__('No front photo marked.', 'optimi-360-spin') . '</div>';
    }
    echo '</figure>';
    echo '<div class="optimi-360-spin-look__takes">';
    foreach ($takes as $i => $t) {
        $isLook = ($t['qa'] ?? 'pass') === 'look';
        echo '<div class="optimi-360-spin-look__take" data-take-job="' . esc_attr((string) $t['job_id']) . '"' . (!empty($t['in_use']) ? ' data-in-use="1"' : '') . ($i > 0 ? ' hidden' : '') . '>';
        if ($isLook) {
            echo wp_kses('<p class="optimi-360-spin-look__warn">' . optimi_360_spin_box_icon('warn') . '<span><strong>' . esc_html__('Take a closer look.', 'optimi-360-spin') . '</strong> ' . esc_html__('Our check saw a possible flaw. Turn it all the way around before you use it.', 'optimi-360-spin') . '</span></p>', optimi_360_spin_kses_allowed());
        }
        echo '<figure><figcaption><span>' . esc_html__('Your 360', 'optimi-360-spin') . '</span><span>' . esc_html__('drag it around', 'optimi-360-spin') . '</span></figcaption>';
        echo wp_kses(optimi_360_spin_viewer_html($productId, 'preview', ['path' => $t['path'], 'viewer' => $t['viewer']]), optimi_360_spin_kses_allowed());
        echo '</figure>';
        $made = isset($t['made_seconds']) && (int) $t['made_seconds'] > 0
            /* translators: 1: a duration, "21 minutes", 2: number of photos */
            ? sprintf(_n('Made in %1$s from %2$s photo.', 'Made in %1$s from %2$s photos.', max(1, (int) ($t['photos'] ?? 2)), 'optimi-360-spin'), optimi_360_spin_duration((int) $t['made_seconds']), optimi_360_spin_number(max(1, (int) ($t['photos'] ?? 2))))
            : optimi_360_spin_made_line($t);
        echo '<p class="optimi-360-spin-look__facts"><span>' . esc_html($made) . '</span><span>' . esc_html((!empty($t['in_use'])
            ? __('This is what shoppers see.', 'optimi-360-spin')
            : __('This is how shoppers would see it.', 'optimi-360-spin')) . ' ' . optimi_360_spin_placement_where()) . '</span></p>';
        echo '</div>';
    }
    echo '</div></div></div>';

    echo '<div class="optimi-360-spin-look__foot">';
    // The view's own message line: the box's alert sits behind this dialog and is inert while it is open (walk W3).
    echo '<p class="optimi-360-spin-look__alert" role="alert" data-look-alert></p>';
    if ($count > 1) {
        echo '<div class="optimi-360-spin-look__list" role="group" aria-label="' . esc_attr__('Takes', 'optimi-360-spin') . '">';
        foreach ($takes as $i => $t) {
            if (!empty($t['in_use'])) {
                $label = __('On your store now', 'optimi-360-spin');
            } elseif ($i === 0) {
                $label = __('Newest take', 'optimi-360-spin');
            } else {
                /* translators: %s: a take's number, "2" */
                $label = sprintf(__('Take %s', 'optimi-360-spin'), optimi_360_spin_number(count($results) - $i));
            }
            echo '<button type="button" data-pick="' . esc_attr((string) $t['job_id']) . '" aria-pressed="' . ($i === 0 ? 'true' : 'false') . '">' . esc_html($label) . '</button>';
        }
        echo '</div>';
    }

    echo '<div class="optimi-360-spin-look__actions" data-look-actions>';
    $canUse = $spend || current_user_can('edit_product', $productId);
    if ($canUse) {
        echo wp_kses(optimi_360_spin_box_button(__('Use this 360', 'optimi-360-spin'), 'primary', ['data-do' => 'use', 'data-job' => (string) $takes[0]['job_id']] + (!empty($takes[0]['in_use']) ? ['hidden' => true] : [])), optimi_360_spin_kses_allowed());
    }
    if ($spend) {
        if (in_array($offer['mode'], ['take', 'reshoot'], true)) {
            /* translators: 1: extra takes left, 2: extra takes per spin */
            echo wp_kses(optimi_360_spin_box_button(sprintf(__('Try another take (%1$s of %2$s left)', 'optimi-360-spin'), optimi_360_spin_number($offer['left']), optimi_360_spin_number($offer['per'])), 'secondary', ['data-take' => '1', 'aria-expanded' => 'false', 'aria-controls' => $id . '-take']), optimi_360_spin_kses_allowed());
            echo '<span class="optimi-360-spin-look__spacer"></span><span class="optimi-360-spin-quiet">' . esc_html__('An extra take uses no credit.', 'optimi-360-spin') . '</span>';
        } elseif ($noSpins) {
            echo wp_kses(optimi_360_spin_box_buy('secondary'), optimi_360_spin_kses_allowed());
            echo '<span class="optimi-360-spin-look__spacer"></span><span class="optimi-360-spin-quiet">' . esc_html__('Another try uses 1 credit. You have no credits left.', 'optimi-360-spin') . '</span>';
        } else {
            echo wp_kses(optimi_360_spin_box_button(__('Try again using 1 credit', 'optimi-360-spin'), 'secondary', ['data-confirm' => 'look-again']), optimi_360_spin_kses_allowed());
            echo '<span class="optimi-360-spin-look__spacer"></span><span class="optimi-360-spin-quiet">' . esc_html($offer['why']) . '</span>';
        }
    }
    echo '</div>';

    if ($spend && in_array($offer['mode'], ['take', 'reshoot'], true)) {
        // "What should be better?": one report about the take the owner looked at (contract 1.8), optional.
        echo '<div class="optimi-360-spin-take" id="' . esc_attr($id) . '-take" hidden>';
        echo '<p class="optimi-360-spin-take__q" id="' . esc_attr($id) . '-q">' . esc_html__('What should be better?', 'optimi-360-spin') . '</p>';
        echo '<div class="optimi-360-spin-pills" role="group" aria-labelledby="' . esc_attr($id) . '-q">';
        $chips = ['shape' => __('The shape', 'optimi-360-spin'), 'colour' => __('The colors', 'optimi-360-spin'), 'flicker' => __('Flicker between frames', 'optimi-360-spin'), 'seam' => __('The seam', 'optimi-360-spin'), 'other' => __('Something else', 'optimi-360-spin')];
        foreach ($chips as $k => $v) {
            echo '<button type="button" data-chip="' . esc_attr($k) . '" aria-pressed="false">' . esc_html($v) . '</button>';
        }
        echo '</div>';
        if (!$ready['ok']) {
            echo wp_kses('<p class="optimi-360-spin-look__warn">' . optimi_360_spin_box_icon('warn') . '<span>' . esc_html($ready['text']) . '</span></p>', optimi_360_spin_kses_allowed());
        }
        echo wp_kses('<div class="optimi-360-spin-actions">' . optimi_360_spin_box_button(__('Start the take', 'optimi-360-spin'), 'primary', ['data-do' => 'take'] + ($ready['ok'] ? [] : ['disabled' => true]))
            . optimi_360_spin_box_button(__('Never mind', 'optimi-360-spin'), 'quiet', ['data-take-cancel' => '1'])
            . '<span class="optimi-360-spin-quiet">' . esc_html($offer['mode'] === 'reshoot'
                ? __('This take is kept; you pick the best one later. If the new photo looks like another product, we ask you first. No credit is used before that.', 'optimi-360-spin')
                : __('This take is kept; you pick the best one later.', 'optimi-360-spin')) . '</span></div>', optimi_360_spin_kses_allowed());
        echo '</div>';
    } elseif ($spend && !$noSpins && $offer['mode'] === 'paid_again') {
        optimi_360_spin_box_confirm('look-again', $offer, $have);
    }
    echo '</div></div></div>';
}


/** How many of a fetching job's files are on disk already. */

function optimi_360_spin_job_files_present(array $job): int
{
    $dir = is_string($job['folder'] ?? null) ? optimi_360_spin_abs($job['folder']) : '';
    if ($dir === '' || !is_dir($dir)) {
        return 0;
    }
    $n = 0;
    foreach ((array) $job['files'] as $f) {
        if (is_file($dir . '/' . $f['name']) && (int) filesize($dir . '/' . $f['name']) === (int) $f['bytes']) {
            $n++;
        }
    }

    return $n;
}

// -- the one ajax action ----------------------------------------------------------------

function optimi_360_spin_metabox_ajax(): void
{
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked right below, per product.
    $postId = isset($_POST['product']) ? absint($_POST['product']) : 0;
    $do     = isset($_POST['do']) ? sanitize_key(wp_unslash($_POST['do'])) : 'state';
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    if ($postId === 0 || get_post_type($postId) !== 'product' || !current_user_can('edit_product', $postId)) {
        wp_send_json_error(['message' => __('You can\'t change this product.', 'optimi-360-spin')], 403);
    }
    check_ajax_referer('optimi_360_spin_box_' . $postId, 'nonce');
    $productId = optimi_360_spin_spin_product($postId);
    if ($productId === 0 || !current_user_can('edit_product', $productId)) {
        wp_send_json_error(['message' => __('You can\'t change this product.', 'optimi-360-spin')], 403);
    }
    $product = wc_get_product($productId);
    $ids     = $product instanceof WC_Product ? optimi_360_spin_photo_ids($product) : [];
    $spend   = optimi_360_spin_can_spend($productId);
    $message = '';

    $spending = ['label', 'create', 'create_confirmed', 'take', 'restore', 'cancel', 'unqueue'];
    if (in_array($do, $spending, true) && !$spend) {
        wp_send_json_error(['message' => __('Only a shop manager or administrator can create 360s.', 'optimi-360-spin')], 403);
    }

    switch ($do) {
        case 'views':
            $posted = isset($_POST['views']) && is_array($_POST['views']) ? map_deep(wp_unslash($_POST['views']), 'sanitize_key') : [];
            if ($posted === []) {
                // A request that names no photo changes nothing; it never wipes the sides (0.4.4).
                wp_send_json_error(['message' => __('Nothing to change.', 'optimi-360-spin')], 400);
            }
            optimi_360_spin_views_save($productId, $posted, $ids);
            optimi_360_spin_scan_product($productId);
            optimi_360_spin_guide_confirmed();   // the owner marked the photos themselves (guide step 2)
            break;
        case 'confirm_views':
            // "These are right": the sides on screen become the owner's.
            optimi_360_spin_views_save($productId, optimi_360_spin_views($productId, $ids)['views'], $ids);
            optimi_360_spin_scan_product($productId);
            optimi_360_spin_guide_confirmed();
            break;
        case 'unqueue':
            optimi_360_spin_batch_unqueue($productId);
            break;
        case 'report':
            $message = optimi_360_spin_report_send($productId);
            break;
        case 'label':
            $photos = optimi_360_spin_label_photos($ids);
            if (count($photos) < 2) {
                $message = __('Optimi needs at least 2 photos of 384 px or more to suggest the sides.', 'optimi-360-spin');
                break;
            }
            $message = optimi_360_spin_submit_message(optimi_360_spin_job_submit($productId, 'label', ['photos' => $photos]));
            break;
        case 'create':
        case 'create_confirmed':
            $views = optimi_360_spin_views($productId, $ids)['views'];
            optimi_360_spin_views_save($productId, $views, $ids);   // what is sent is what was confirmed
            $ready = optimi_360_spin_readiness($views);
            if (!$ready['ok']) {
                $message = $ready['text'];
                break;
            }
            $old = optimi_360_spin_job($productId);
            if ($old !== null && !in_array($old['phase'], ['submitting', 'queued', 'running', 'fetching'], true)) {
                optimi_360_spin_job_save($productId, null);
            }
            $result  = optimi_360_spin_job_submit($productId, 'spin', ['photos' => optimi_360_spin_spin_photos($views), 'hint' => null, 'confirmed' => $do === 'create_confirmed']);
            $message = optimi_360_spin_submit_message($result);
            if (!$result['ok']) {
                optimi_360_spin_facts_refresh($productId, true);
            }
            break;
        case 'take':
        case 'restore':
            $views = optimi_360_spin_views($productId, $ids)['views'];
            optimi_360_spin_views_save($productId, $views, $ids);
            // The photos are checked here first, as for Create 360: a refusal names the photo (walk W3).
            $ready = optimi_360_spin_readiness($views);
            if (!$ready['ok']) {
                $message = $ready['text'];
                break;
            }
            $old = optimi_360_spin_job($productId);
            if ($old !== null && !in_array($old['phase'], ['submitting', 'queued', 'running', 'fetching'], true)) {
                optimi_360_spin_job_save($productId, null);
            }
            $result  = optimi_360_spin_job_submit($productId, 'take', ['photos' => optimi_360_spin_spin_photos($views), 'hint' => null,
                'reason' => $do === 'restore' ? 'restore' : 'another_look']);
            $message = optimi_360_spin_submit_message($result);
            if (!$result['ok']) {
                // The app's take refusal carries no reason we can read (contract 1.6): read the facts again; the button then says what fits.
                optimi_360_spin_facts_refresh($productId, true);
            } elseif ($do === 'take') {
                optimi_360_spin_report_chip($productId);
            }
            break;
        case 'use':
            $jobId = isset($_POST['job']) ? sanitize_text_field(wp_unslash($_POST['job'])) : '';
            if (!optimi_360_spin_use_result($productId, $jobId)) {
                $message = __('That result is no longer here.', 'optimi-360-spin');
            }
            break;
        case 'show':
        case 'hide':
            optimi_360_spin_set_shown($productId, $do === 'show');
            break;
        case 'cancel':
            $job = optimi_360_spin_job($productId);
            $client = optimi_360_spin_client();
            if ($job !== null && is_string($job['job_id'] ?? null) && $client !== null) {
                $answer = $client->cancel(OPTIMI_360_SPIN_SLUG, $job['job_id']);
                optimi_360_spin_record($answer, 'job');
                if ($answer['ok']) {
                    // The box says Canceling until the job ends (walk W3), never "Creating" after an accepted cancel.
                    $job['cancel_asked'] = time();
                    optimi_360_spin_job_save($productId, $job);
                }
                if (!$answer['ok']) {
                    // The app refuses a cancel only as too late (bad_request, its message key cancel_too_late; contract 1.8).
                    // Anything else (unreachable, busy, a 503) is worth another press.
                    $message = ($answer['code'] ?? '') === 'bad_request'
                        ? __('It already started, so it can\'t be canceled any more. A credit is only used if it succeeds.', 'optimi-360-spin')
                        : __('Optimi couldn\'t stop it just now. Try again in a minute.', 'optimi-360-spin');
                }
            }
            break;
        case 'dismiss':
            $job = optimi_360_spin_job($productId);
            if ($job !== null && !in_array($job['phase'], ['submitting', 'queued', 'running', 'fetching'], true)) {
                optimi_360_spin_job_save($productId, null);
            }
            break;
        default:   // state: the poller's step for this product when due; the stored facts
            $open = optimi_360_spin_open_jobs();
            if (isset($open[$productId]) && $open[$productId] <= time()) {
                optimi_360_spin_poll(8, $productId);
            }
            if (!empty($_POST['bought']) && sanitize_key(wp_unslash((string) $_POST['bought'])) === '1') {
                optimi_360_spin_refresh_check(30);   // the owner pressed Buy credits on this page and came back to it
            }
            // Facts once for a product that has a 360 or a result and none stored yet (one made before 0.5.2, or by
            // a batch whose facts call failed); never for a product without one, never on a timer.
            if (optimi_360_spin_facts($productId) === null
                && (optimi_360_spin_live($productId) !== null || optimi_360_spin_results($productId) !== [])) {
                $facts = optimi_360_spin_facts_refresh($productId, true);
                // The app lists a pending job this site does not follow (a record lost to a race):
                // read the row fresh and follow it, so its frames still reach the store.
                if ($facts !== null && optimi_360_spin_job_adoptable($productId, (array) $facts['row']) !== null) {
                    optimi_360_spin_job_adopt($productId);
                }
            }
    }

    $job = optimi_360_spin_job($productId);
    wp_send_json_success([
        'html'    => optimi_360_spin_box_html($postId),
        'status'  => optimi_360_spin_box_status($postId),
        'message' => $message,
        // The box asks again only while something moves: a job open or the product in a batch's line.
        'poll'    => ($job !== null && in_array($job['phase'], ['submitting', 'queued', 'running', 'fetching'], true))
            || optimi_360_spin_queued($productId) !== null,
    ]);
}

/** The owner's sentence for a submit's answer. */
function optimi_360_spin_submit_message(array $result): string
{
    if ($result['ok']) {
        if ($result['waiting'] && ($result['code'] ?? null) === 'in_flight') {
            // The box's own Queued block prints optimi_360_spin_in_flight_line() (box_job); a message here
            // would put the same sentence in the box twice (0.4.4; gate POLISH 1).
            return '';
        }

        return $result['waiting'] ? __('Waiting for Optimi. Your place is saved; it starts by itself.', 'optimi-360-spin') : '';
    }
    switch ((string) $result['code']) {
        case 'no_credits':
            return __('You need 1 credit to create this.', 'optimi-360-spin');
        case 'spin_in_progress':
            return __('A 360 for this product is already being made.', 'optimi-360-spin');
        case 'no_key':
            return __('Connect Optimi 360 Spin first.', 'optimi-360-spin');
        case 'bad_request':
            $msg = (string) ($result['message'] ?? '');
            return $msg !== '' ? $msg : __('Optimi couldn\'t use these photos. Check the sides and the photo sizes.', 'optimi-360-spin');
        default:
            $msg = (string) ($result['message'] ?? '');
            return $msg !== '' ? $msg : __('Optimi couldn\'t answer just now. Nothing was used. Try again in a few minutes.', 'optimi-360-spin');
    }
}

/** "What should be better?": one report about the result the owner looked at (contract 1.8). Never gives anything back. */
function optimi_360_spin_report_chip(int $productId): void
{
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce.
    $chip = isset($_POST['chip']) ? sanitize_key(wp_unslash($_POST['chip'])) : '';
    if (!in_array($chip, ['shape', 'colour', 'flicker', 'seam', 'other'], true)) {
        return;
    }
    $results = optimi_360_spin_results($productId);
    $live    = optimi_360_spin_live($productId);
    $jobId   = $results[0]['job_id'] ?? ($live['job_id'] ?? null);
    $client  = optimi_360_spin_client();
    if (is_string($jobId) && $client !== null) {
        $client->report(OPTIMI_360_SPIN_SLUG, optimi_360_spin_request_id(), $productId, $jobId, $chip, null);
    }
}


/** The status stepper while a 360 is being made (presentation plan 6.1 item 4): Queued · Creating · Saving · Ready. */
function optimi_360_spin_box_stepper(string $phase): string
{
    $steps = ['queued' => __('Queued', 'optimi-360-spin'), 'running' => __('Creating', 'optimi-360-spin'), 'fetching' => __('Saving', 'optimi-360-spin'), 'ready' => __('Ready', 'optimi-360-spin')];
    $keys  = array_keys($steps);
    $at    = (int) array_search($phase, $keys, true);
    $out   = '<ol class="optimi-360-spin-steps" aria-label="' . esc_attr__('Steps', 'optimi-360-spin') . '">';
    foreach ($keys as $i => $k) {
        $cls  = $i < $at ? 'is-done' : ($i === $at ? 'is-now' : '');
        $out .= '<li class="' . esc_attr($cls) . '"' . ($i === $at ? ' aria-current="step"' : '') . '>' . esc_html($steps[$k]) . '</li>';
    }

    return $out . '</ol>';
}

/** "Try again" with what it uses on the button: an extra take, or 1 credit of the ones the owner has. */
function optimi_360_spin_try_label(array $left, array $offer, string $do): string
{
    if ($do === 'take') {
        /* translators: 1: extra takes left, 2: extra takes per 360 */
        return sprintf(__('Try again (extra take, %1$s of %2$s left)', 'optimi-360-spin'), optimi_360_spin_number($offer['left']), optimi_360_spin_number($offer['per']));
    }
    if ($left['credits'] !== null) {
        /* translators: %s: credits the owner has */
        return sprintf(__('Try again (1 credit, %s left)', 'optimi-360-spin'), optimi_360_spin_number((int) $left['credits']));
    }

    return __('Try again', 'optimi-360-spin');
}

/** The extra takes of this 360 end within three days: said in the box itself, not only in Details (plan 8: expiring). */
function optimi_360_spin_takes_ending(array $offer): string
{
    if (!in_array($offer['mode'], ['take', 'reshoot'], true) || !is_string($offer['until'])) {
        return '';
    }
    $until = strtotime($offer['until']);
    if ($until === false || $until - time() > 3 * DAY_IN_SECONDS) {
        return '';
    }

    /* translators: %s: a date */
    return '<p class="optimi-360-spin-quiet">' . esc_html(optimi_360_spin_sprintf(__('Your extra takes for this 360 end on %s.', 'optimi-360-spin'), optimi_360_spin_owner_date($offer['until']))) . '</p>';
}

/**
 * "Report a problem" in Details: what is wrong, one press, sent to Optimi as a
 * report about the 360 shown (contract 1.8). It changes nothing on the store
 * and uses nothing; the button says it sends. Escaped HTML.
 */
function optimi_360_spin_report_block(int $productId): string
{
    if (!current_user_can('edit_product', $productId)) {
        return '';
    }
    $chips = ['shape' => __('The shape', 'optimi-360-spin'), 'colour' => __('The colors', 'optimi-360-spin'), 'flicker' => __('Flicker between frames', 'optimi-360-spin'), 'seam' => __('The seam', 'optimi-360-spin'), 'other' => __('Something else', 'optimi-360-spin')];
    $out   = '<div class="optimi-360-spin-report"><p class="optimi-360-spin-take__q">' . esc_html__('Report a problem with this 360', 'optimi-360-spin') . '</p><div class="optimi-360-spin-pills" role="group" aria-label="' . esc_attr__('What is wrong?', 'optimi-360-spin') . '">';
    foreach ($chips as $k => $v) {
        $out .= '<button type="button" data-chip="' . esc_attr($k) . '" aria-pressed="false">' . esc_html($v) . '</button>';
    }
    $out .= '</div><p class="optimi-360-spin-actions optimi-360-spin-actions--small">' . optimi_360_spin_box_button(__('Send the report to Optimi', 'optimi-360-spin'), 'quiet', ['data-do' => 'report']) . '</p>';
    $out .= '<p class="optimi-360-spin-quiet">' . esc_html__('It changes nothing on your store and uses no credit. Have a question? Ask it in the Optimi Portal.', 'optimi-360-spin') . '</p></div>';

    return $out;
}

/** The report's press: one `report` call about the 360 shown (the newest take, else the one in use). Answers the owner's sentence. */
function optimi_360_spin_report_send(int $productId): string
{
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller checked the nonce.
    $chip = isset($_POST['chip']) ? sanitize_key(wp_unslash($_POST['chip'])) : '';
    if (!in_array($chip, ['shape', 'colour', 'flicker', 'seam', 'other'], true)) {
        return __('Choose what is wrong first.', 'optimi-360-spin');
    }
    $jobId  = optimi_360_spin_results($productId)[0]['job_id'] ?? (optimi_360_spin_live($productId)['job_id'] ?? null);
    $client = optimi_360_spin_client();
    if (!is_string($jobId) || $client === null) {
        return __('There is no 360 here to report.', 'optimi-360-spin');
    }
    $answer = $client->report(OPTIMI_360_SPIN_SLUG, optimi_360_spin_request_id(), $productId, $jobId, $chip, null);
    optimi_360_spin_record($answer, 'job');

    return $answer['ok'] ? __('Thank you. Your report went to Optimi. Nothing changed on your store.', 'optimi-360-spin')
        : __('Optimi couldn\'t take the report just now. Try again in a few minutes.', 'optimi-360-spin');
}
