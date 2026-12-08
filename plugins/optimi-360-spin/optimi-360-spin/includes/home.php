<?php
/**
 * Home (presentation plan 5) and where a product stands. Home reads the
 * Setup guide's progress, the status sentence under the tabs, the spins
 * left, what is on its way, what needs a look and the last 360s; it asks
 * Optimi nothing (optimi_360_spin_render_home_tab(), at the end).
 *
 * Where a product stands (optimi_360_spin_standing()) is read from the
 * plugin's own product meta only - the job, the line, the results, the spin
 * in use - and from the product's photos; nothing is asked of Optimi for it.
 * The Products tab (includes/products.php), the WooCommerce Products list
 * (includes/list.php), the product's box and Home show the same word.
 */

defined('ABSPATH') || exit;

use Optimi\Optimi360Spin\Client;

const OPTIMI_360_SPIN_COUNTS_OPTION = 'optimi_360_spin_counts';   // every number the plugin shows, kept until a counted value changes

// -- where a product stands -----------------------------------------------------------

/**
 * One product's standing, from its own meta and its photos:
 *
 *   state    live | hidden | creating | look | wait | failed | needs | ready | fix | back | nophoto
 *   tone     good | busy | warn | bad | none      (the dot and the chip)
 *   label    the word: "Live", "Ready for a 360", ...
 *   line     one sentence under the name (the home's rows)
 *   action   [text, url] the one button of a row, or null
 *   quiet    the quiet link's text in the Products list, or null (its url is action's)
 *   elapsed  seconds since the job began, while creating; else null
 *   photos   how many photos the product has
 *   sub, attention  (live only) the second state beside "Live": a new take to
 *            look at (wait), a question (needs) or a failed take (failed); else null
 */
function optimi_360_spin_standing(int $postId): array
{
    $out = ['state' => 'nophoto', 'tone' => 'none', 'label' => __('No photo', 'optimi-360-spin'), 'line' => '', 'action' => null, 'quiet' => null, 'elapsed' => null, 'photos' => 0];
    $productId = optimi_360_spin_spin_product($postId);
    $product   = $productId > 0 ? wc_get_product($productId) : null;
    if (!$product instanceof WC_Product) {
        return $out;
    }
    $edit    = admin_url('post.php?post=' . $productId . '&action=edit') . '#optimi-360-spin';
    $job     = optimi_360_spin_job($productId);
    $live    = optimi_360_spin_live($productId);
    $results = optimi_360_spin_results($productId);
    $ids     = optimi_360_spin_photo_ids($product);
    $out['photos'] = count($ids);
    $open    = $job !== null && in_array($job['phase'], ['submitting', 'queued', 'running', 'fetching'], true);

    if ($open && $job['kind'] !== 'label') {
        return ['state' => 'creating', 'tone' => 'busy', 'label' => __('Creating', 'optimi-360-spin'),
            'line' => optimi_360_spin_box_status($productId), 'action' => [_x('Open', 'button', 'optimi-360-spin'), $edit], 'quiet' => null,
            'elapsed' => max(0, time() - (int) ($job['submitted_at'] ?? time())), 'photos' => count($ids)];
    }
    // In a batch's line (includes/batch.php): not sent yet, or waiting for credits (presentation plan 8.2).
    $queued = optimi_360_spin_queued($productId);
    if ($queued !== null) {
        return $queued['state'] === 'line'
            ? ['state' => 'line', 'tone' => 'busy', 'label' => __('In line', 'optimi-360-spin'), 'line' => __('Your 360s go one at a time, in this order.', 'optimi-360-spin'),
                'action' => [_x('Open', 'button', 'optimi-360-spin'), $edit], 'quiet' => null, 'elapsed' => null, 'photos' => count($ids)]
            : ['state' => 'credits', 'tone' => 'warn', 'label' => __('Waiting for credits', 'optimi-360-spin'), 'line' => __('It waits until you have credits for Optimi 360 Spin. Your 360s keep showing.', 'optimi-360-spin'),
                'action' => [_x('Open', 'button', 'optimi-360-spin'), $edit], 'quiet' => null, 'elapsed' => null, 'photos' => count($ids)];
    }
    if ($job !== null && $job['kind'] !== 'label' && $job['phase'] === 'restart' && ($live === null || empty($live['shown']))) {
        return ['state' => 'expired', 'tone' => 'warn', 'label' => __('Expired', 'optimi-360-spin'), 'line' => __('The frames expired before your website could fetch them.', 'optimi-360-spin'),
            'action' => [_x('Open', 'button', 'optimi-360-spin'), $edit], 'quiet' => _x('Open', 'button', 'optimi-360-spin'), 'elapsed' => null, 'photos' => count($ids)];
    }
    // "Live" means one thing everywhere (the chip, "360 live" in the list, the strip's count): the store shows a 360.
    // A newer take to look at, or a take that failed, is said beside it ('sub'), never instead of it (walk W3).
    // A product that is not published (draft, pending, private, scheduled) shows nothing to a shopper (plan 8.2,
    // the viewer's gate): its 360 is Ready, never Live, and there is no store page to link to. 'public' tells the
    // Products list which icon to draw; the state stays 'live' so the counts and the batch see a 360 in use.
    if ($live !== null && !empty($live['shown'])) {
        $public = get_post_status($productId) === 'publish';
        $url    = $public ? get_permalink($productId) : false;
        $view   = is_string($url) ? [__('View on my store', 'optimi-360-spin'), $url] : null;
        $base   = ['state' => 'live', 'tone' => $public ? 'good' : 'none', 'label' => $public ? __('Live', 'optimi-360-spin') : __('Ready', 'optimi-360-spin'),
            'sub' => null, 'attention' => null, 'public' => $public,
            'line' => $public ? __('Turns on your store.', 'optimi-360-spin') : __('Ready. It shows on your store once the product is published.', 'optimi-360-spin'),
            'action' => $view ?? ($public ? null : [_x('Open', 'button', 'optimi-360-spin'), $edit]), 'quiet' => $view !== null ? __('View on my store', 'optimi-360-spin') : null,
            'elapsed' => null, 'photos' => count($ids)];
        if ($job !== null && $job['phase'] === 'ready' && $results !== []) {
            return ['sub' => __('New take to look at', 'optimi-360-spin'), 'attention' => 'wait',
                'line' => __('A new take is ready to look at. Your store keeps showing the current 360.', 'optimi-360-spin'),
                'action' => [__('Look at it', 'optimi-360-spin'), $edit], 'quiet' => __('New take to look at', 'optimi-360-spin')] + $base;
        }
        if ($job !== null && $job['kind'] !== 'label' && in_array($job['phase'], ['failed', 'needs_spin', 'restart'], true)) {
            $failed = $job['phase'] === 'failed';
            return ['sub' => $failed ? __('Last take failed', 'optimi-360-spin') : __('Waiting for you', 'optimi-360-spin'), 'attention' => $failed ? 'failed' : 'needs',
                'line' => optimi_360_spin_box_status($productId), 'action' => [_x('Open', 'button', 'optimi-360-spin'), $edit],
                'quiet' => $failed ? __('Last take failed', 'optimi-360-spin') : __('Waiting for you', 'optimi-360-spin')] + $base;
        }

        return $base;
    }
    if ($job !== null && $job['phase'] === 'ready' && $results !== []) {
        if (($results[0]['qa'] ?? 'pass') === 'look') {
            return ['state' => 'look', 'tone' => 'warn', 'label' => __('Take a closer look', 'optimi-360-spin'),
                'line' => __('Our check saw a possible flaw. Turn it all the way around before you use it.', 'optimi-360-spin'),
                'action' => [__('Take a closer look', 'optimi-360-spin'), $edit], 'quiet' => __('Look at your 360', 'optimi-360-spin'), 'elapsed' => null, 'photos' => count($ids)];
        }

        return ['state' => 'wait', 'tone' => 'none', 'label' => __('Ready to look', 'optimi-360-spin'),
            'line' => __('Your 360 is ready. Look at it, then decide.', 'optimi-360-spin'),
            'action' => [__('Look at it', 'optimi-360-spin'), $edit], 'quiet' => __('Look at your 360', 'optimi-360-spin'), 'elapsed' => null, 'photos' => count($ids)];
    }
    if ($job !== null && $job['kind'] !== 'label' && in_array($job['phase'], ['failed', 'needs_spin', 'restart'], true)) {
        $failed = $job['phase'] === 'failed';

        return ['state' => $failed ? 'failed' : 'needs', 'tone' => $failed ? 'bad' : 'warn',
            'label' => $failed ? __('Failed', 'optimi-360-spin') : __('Waiting for you', 'optimi-360-spin'),
            'line' => optimi_360_spin_box_status($productId), 'action' => [_x('Open', 'button', 'optimi-360-spin'), $edit], 'quiet' => _x('Open', 'button', 'optimi-360-spin'), 'elapsed' => null, 'photos' => count($ids)];
    }
    if ($live !== null) {
        return ['state' => 'hidden', 'tone' => 'none', 'label' => __('Hidden on the store', 'optimi-360-spin'), 'line' => __('The 360 is hidden on your store.', 'optimi-360-spin'),
            'action' => [_x('Open', 'button', 'optimi-360-spin'), $edit], 'quiet' => __('Show on my store', 'optimi-360-spin'), 'elapsed' => null, 'photos' => count($ids)];
    }
    if ($ids === []) {
        return $out;
    }
    if (count($ids) === 1) {
        return ['state' => 'back', 'tone' => 'none', 'label' => __('Needs a back photo', 'optimi-360-spin'),
            'line' => __('Has a front photo. Needs a back photo for a 360.', 'optimi-360-spin'),
            'action' => [__('Add a back photo', 'optimi-360-spin'), $edit], 'quiet' => null, 'elapsed' => null, 'photos' => 1];
    }
    $views = optimi_360_spin_views($productId, $ids)['views'];
    $ready = optimi_360_spin_readiness($views);
    if ($ready['ok']) {
        return ['state' => 'ready', 'tone' => 'none', 'label' => __('Ready for a 360', 'optimi-360-spin'),
            /* translators: %s: number of photos */
            'line' => sprintf(_n('%s photo · front and back', '%s photos · front and back', count($ids), 'optimi-360-spin'), optimi_360_spin_number(count($ids))),
            'action' => [__('Create 360', 'optimi-360-spin'), $edit], 'quiet' => __('Create 360', 'optimi-360-spin'), 'elapsed' => null, 'photos' => count($ids)];
    }

    return ['state' => 'fix', 'tone' => 'none', 'label' => __('Check the photos', 'optimi-360-spin'), 'line' => $ready['text'],
        'action' => [__('Check the photos', 'optimi-360-spin'), $edit], 'quiet' => __('Check the photos', 'optimi-360-spin'), 'elapsed' => null, 'photos' => count($ids)];
}

/**
 * The meta query that finds the products of one standing, or null for a
 * standing that is not a query (fix, nophoto). `ready` and `back` read the
 * readiness scan's verdict (includes/scan.php), the one definition every
 * screen counts and filters by; the box checks the sides and sizes for real
 * before anything is sent.
 */
function optimi_360_spin_standing_query(string $state): ?array
{
    $spin = OPTIMI_360_SPIN_SPIN_META;
    $next = OPTIMI_360_SPIN_NEXT_META;
    $job  = OPTIMI_360_SPIN_JOB_META;
    switch ($state) {
        case 'live':
            return [['key' => $spin, 'value' => 's:5:"shown";b:1;', 'compare' => 'LIKE']];
        case 'hidden':
            return [['key' => $spin, 'value' => 's:5:"shown";b:0;', 'compare' => 'LIKE']];
        case 'creating':
            // An open job that is not a label job (Optimi looking at the photos is not a 360 being made).
            return [['key' => $next, 'compare' => 'EXISTS'], ['key' => $job, 'value' => 's:4:"kind";s:5:"label";', 'compare' => 'NOT LIKE']];
        case 'wait':
            // Waiting for the owner: a result to look at, or a question to answer (not a label job).
            return [['relation' => 'OR', ['key' => $job, 'value' => 's:5:"phase";s:5:"ready";', 'compare' => 'LIKE'],
                    ['key' => $job, 'value' => 's:5:"phase";s:10:"needs_spin";', 'compare' => 'LIKE']],
                ['key' => $job, 'value' => 's:4:"kind";s:5:"label";', 'compare' => 'NOT LIKE']];
        case 'failed':
            return [['key' => $job, 'value' => 's:5:"phase";s:6:"failed";', 'compare' => 'LIKE'],
                ['key' => $job, 'value' => 's:4:"kind";s:5:"label";', 'compare' => 'NOT LIKE']];
        case 'look':
            return [['key' => $job, 'value' => 's:5:"phase";s:5:"ready";', 'compare' => 'LIKE'],
                ['key' => OPTIMI_360_SPIN_RESULTS_META, 'value' => 's:2:"qa";s:4:"look";', 'compare' => 'LIKE']];
        case 'ready':
            return optimi_360_spin_ready_query();
        case 'back':
            // Not ready with exactly one photo (the verdict's marker `one`), no 360 in use.
            return [['key' => OPTIMI_360_SPIN_READY_META, 'value' => 'one'], ['key' => $spin, 'compare' => 'NOT EXISTS']];
    }

    return null;
}

/**
 * "Ready for a 360", one definition for Home, the WooCommerce list, the
 * Products tab and the guide: the readiness scan says Ready or Look at this,
 * no 360 in use, nothing being made, not in the line, no result kept and no
 * result waiting for the owner.
 */
function optimi_360_spin_ready_query(): array
{
    $job = OPTIMI_360_SPIN_JOB_META;

    return [['key' => OPTIMI_360_SPIN_READY_META, 'value' => ['ready', 'look'], 'compare' => 'IN'],
        ['key' => OPTIMI_360_SPIN_SPIN_META, 'compare' => 'NOT EXISTS'], ['key' => OPTIMI_360_SPIN_NEXT_META, 'compare' => 'NOT EXISTS'],
        ['key' => OPTIMI_360_SPIN_QUEUE_META, 'compare' => 'NOT EXISTS'], ['key' => OPTIMI_360_SPIN_RESULTS_META, 'compare' => 'NOT EXISTS'],
        ['relation' => 'OR', ['key' => $job, 'compare' => 'NOT EXISTS'], ['key' => $job, 'value' => 's:5:"phase";s:5:"ready";', 'compare' => 'NOT LIKE']]];
}

/**
 * The ids of the products in one standing (newest first), or their number.
 * "360 live" counts published products only (a draft shows nothing on the
 * store); the Products list's filter narrows to the same status
 * (optimi_360_spin_list_query()).
 */
function optimi_360_spin_products_by(string $state, int $limit = 12, bool $count = false)
{
    $meta = optimi_360_spin_standing_query($state);
    if ($meta === null) {
        return $count ? 0 : [];
    }
    $query = new WP_Query([
        'post_type'              => 'product',
        'post_status'            => $state === 'live' ? 'publish' : 'any',
        'posts_per_page'         => $count ? 1 : $limit,
        'fields'                 => 'ids',
        'orderby'                => 'date',
        'order'                  => 'DESC',
        'meta_query'             => array_merge(['relation' => 'AND'], $meta),
        'no_found_rows'          => !$count,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ]);

    return $count ? (int) $query->found_posts : array_map('intval', $query->posts);
}

/**
 * Every number the plugin shows, in one kept set: live on the store, ready
 * for a 360, waiting for a back photo, waiting for the owner (a result to
 * look at or a question), a failed 360; the Products tab's six filters;
 * `published` and `hidden` (Home's first tile); and `changed`, one product
 * with a 360 whose photos changed since (0: none).
 * Counted once and kept, with no expiry, until a counted value changes:
 * optimi_360_spin_counts_flush() is called only where one does (a verdict,
 * a job's phase or kind, a result, the 360 in use, the line, a product's
 * status, a product deleted).
 */
function optimi_360_spin_counts(): array
{
    $kept = get_option(OPTIMI_360_SPIN_COUNTS_OPTION);
    if (is_array($kept) && ($kept['v'] ?? 0) === 2) {
        return $kept;
    }
    global $wpdb;
    $counts = [
        'v'        => 2,   // 2: published and hidden joined (a set kept as 1 lacks them)
        'live'     => optimi_360_spin_products_by('live', 1, true),
        'ready'    => optimi_360_spin_products_by('ready', 1, true),
        'back'     => optimi_360_spin_products_by('back', 1, true),
        'wait'     => optimi_360_spin_products_by('wait', 1, true),
        'failed'   => optimi_360_spin_products_by('failed', 1, true),
        'published' => (int) (wp_count_posts('product')->publish ?? 0),
        'hidden'   => optimi_360_spin_products_by('hidden', 1, true),
        'products' => optimi_360_spin_products_counted(),
        // Only a product with a 360 can hold a `changed` row (scan.php), so the look starts from those.
        'changed'  => (int) $wpdb->get_var($wpdb->prepare(
            'SELECT s.post_id FROM %i s JOIN %i c ON c.post_id = s.post_id AND c.meta_key = %s AND c.meta_value LIKE %s WHERE s.meta_key = %s LIMIT 1',
            $wpdb->postmeta, $wpdb->postmeta, OPTIMI_360_SPIN_SCAN_META, '%' . $wpdb->esc_like('s:1:"c";s:7:"changed";') . '%', OPTIMI_360_SPIN_SPIN_META)),
    ];
    update_option(OPTIMI_360_SPIN_COUNTS_OPTION, $counts, true);   // autoloaded: the admin notice reads it on every screen

    return $counts;
}

/** A counted value changed: the kept numbers go; the next look counts again, once. */
function optimi_360_spin_counts_flush(): void
{
    update_option(OPTIMI_360_SPIN_COUNTS_OPTION, [], true);   // emptied, not deleted: a missing option costs a query on every read
}

/**
 * The products and their photos (featured image and gallery) in a few queries
 * up front, so that the rows after it read every post and its meta from the
 * cache instead of one lookup per photo. Ids may be ids or WP_Post objects.
 */
function optimi_360_spin_prime_photos(array $products): void
{
    $ids = [];
    foreach ($products as $p) {
        $id = $p instanceof WP_Post ? (int) $p->ID : (int) $p;
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    if ($ids === []) {
        return;
    }
    _prime_post_caches($ids, false, true);
    $photos = [];
    foreach ($ids as $id) {
        $photos[] = (int) get_post_meta($id, '_thumbnail_id', true);
        foreach (explode(',', (string) get_post_meta($id, '_product_image_gallery', true)) as $g) {
            $photos[] = (int) $g;
        }
    }
    $photos = array_values(array_unique(array_filter($photos)));
    if ($photos !== []) {
        _prime_post_caches($photos, false, true);
    }
}

/**
 * Up to $n products ready for a 360, best photos first (the larger short side
 * of front and back wins). A product whose last try failed is offered again
 * here (nothing was used; the box's own `create` clears the old record) -
 * unless it failed on this website after Optimi finished, which used the spin
 * and is the box's to explain.
 */
function optimi_360_spin_picks(int $n = 3): array
{
    $rows = [];
    $ids  = optimi_360_spin_products_by('ready', 12);
    optimi_360_spin_prime_photos($ids);
    foreach ($ids as $id) {
        $s = optimi_360_spin_standing($id);
        if (!in_array($s['state'], ['ready', 'failed'], true)) {
            continue;
        }
        $job = optimi_360_spin_job($id);
        if ($s['state'] === 'failed' && $job !== null && optimi_360_spin_failed_after_done($job)) {
            continue;
        }
        $product = wc_get_product($id);
        $score   = PHP_INT_MAX;
        foreach (optimi_360_spin_photo_ids($product) as $photo) {
            [$w, $h] = optimi_360_spin_photo_size($photo);
            $score   = min($score, min($w, $h));
        }
        // 0.4.0: the readiness scan's verdict first ("ready" before "look at this"), then the largest photos.
        // A published product before a draft or a private one: the guide's first 360 is then one a shopper can see,
        // so "Use this 360" and "View on my store" lead to a real product page.
        $rows[] = ['id' => $id, 'product' => $product, 'standing' => $s, 'score' => $score,
                   'public' => get_post_status($id) === 'publish' ? 1 : 0,
                   'clean' => get_post_meta($id, '_optimi_360_spin_ready', true) === 'ready' ? 1 : 0];
    }
    usort($rows, static fn (array $a, array $b): int => [$b['public'], $b['clean'], $b['score']] <=> [$a['public'], $a['clean'], $a['score']]);

    return array_slice($rows, 0, $n);
}

/** The products the finder finds: WooCommerce's own product search (name, SKU), at most 10, drafts included like the picks. */
function optimi_360_spin_find(string $term): array
{
    $term = trim($term);
    if ($term === '' || !function_exists('WC')) {
        return [];
    }
    $ids = [];
    // WooCommerce searches published (and private) products only; the picks also offer drafts, so the finder
    // finds them too. Its own "all statuses" would bring the trash along, so the list is widened for this call.
    $statuses = static fn (): array => ['publish', 'private', 'draft', 'pending', 'future'];
    add_filter('woocommerce_search_products_post_statuses', $statuses);
    try {
        $ids = WC_Data_Store::load('product')->search_products($term, '', false, false, 10);
    } catch (Exception $e) {
        $ids = [];
    } finally {
        remove_filter('woocommerce_search_products_post_statuses', $statuses);
    }

    return array_values(array_filter(array_map('intval', (array) $ids), static fn (int $id): bool => $id > 0));
}

// -- the screen -------------------------------------------------------------------------

/** One product as a 40 px thumbnail, or the placeholder. */
function optimi_360_spin_thumb(WC_Product $product, int $size = 40): string
{
    $id = (int) $product->get_image_id();
    if ($id <= 0) {
        $gallery = $product->get_gallery_image_ids();   // gallery photos without a featured image (walk W3, product 152)
        $id      = (int) ($gallery[0] ?? 0);
    }
    if ($id > 0) {
        $html = wp_get_attachment_image($id, $size > 100 ? 'medium' : 'thumbnail', false, ['alt' => '', 'loading' => 'lazy']);
        if ($html !== '') {
            return $html;
        }
    }

    return '<span class="optimi-ph" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" focusable="false"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-8 8"/></svg></span>';
}

/** A product's name as plain text (entities decoded, tags gone). */
function optimi_360_spin_plain_name(WC_Product $product): string
{
    return trim(wp_strip_all_tags(html_entity_decode($product->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

/** The chip of a standing: a dot and the word (and its second state, for a live 360); while creating, the elapsed time ticks beside it. */
function optimi_360_spin_chip(array $s): string
{
    $html = '<span class="optimi-chip is-' . esc_attr($s['tone']) . '"><span class="optimi-dot is-' . esc_attr($s['tone']) . ($s['state'] === 'creating' ? ' is-pulse' : '') . '"></span>' . esc_html($s['label']);
    if (is_string($s['sub'] ?? null) && $s['sub'] !== '') {
        $html .= ' · ' . esc_html($s['sub']);   // "Live · New take to look at": the main word stays (walk W3)
    }
    if ($s['elapsed'] !== null) {
        $html .= ' · <span data-optimi-elapsed="' . (int) $s['elapsed'] . '">' . esc_html(optimi_360_spin_span((int) $s['elapsed'])) . '</span>';
    }

    return $html . '</span>';
}

/** One row: thumbnail, name, line, and the one button (or the chip). */
function optimi_360_spin_row(int $id, array $s, bool $withChip): void
{
    $product = wc_get_product($id);
    if (!$product instanceof WC_Product) {
        return;
    }
    $edit = admin_url('post.php?post=' . $id . '&action=edit') . '#optimi-360-spin';
    echo '<li class="optimi-row">' . wp_kses(optimi_360_spin_thumb($product), optimi_360_spin_kses_allowed());
    echo '<div class="optimi-row-t"><strong>' . esc_html(optimi_360_spin_plain_name($product)) . '</strong><span>';
    if ($withChip) {
        $sku = $product->get_sku();
        /* translators: %s: number of photos */
        $line = sprintf(_n('%s photo', '%s photos', $s['photos'], 'optimi-360-spin'), optimi_360_spin_number($s['photos']));
        echo esc_html($sku !== '' ? sprintf(/* translators: 1: the SKU, 2: "2 photos" */ __('SKU %1$s · %2$s', 'optimi-360-spin'), $sku, $line) : $line);
    } else {
        echo esc_html($s['line']);
    }
    echo '</span></div>';
    if ($withChip) {
        echo wp_kses(optimi_360_spin_chip($s), optimi_360_spin_kses_allowed());
        echo '<a class="button optimi-btn-quiet" href="' . esc_url($edit) . '">' . esc_html_x('Open', 'button', 'optimi-360-spin') . '</a>';
    } elseif (is_array($s['action'])) {
        $quiet = in_array($s['state'], ['back', 'hidden'], true) || ($s['state'] === 'live' && ($s['attention'] ?? null) === null);
        echo '<a class="button' . ($quiet ? ' optimi-btn-quiet' : '') . '" href="' . esc_url($s['action'][1]) . '">' . esc_html($s['action'][0]) . '</a>';
    }
    echo '</li>';
}

/**
 * Home (presentation plan 5.1), top to bottom: the store check's time beside
 * the status sentence (the sentence itself is under the tabs, on every tab),
 * four tiles, "Waiting for you" (at most three rows, the most urgent first,
 * one button each, the first one primary), the last 360s, and how credits
 * work. Nothing of 5.2: no buy line while the spins cover what is ready, no
 * percentage, no other product, no code, no countdown, no second primary
 * button, no review request. Everything is read from this website and the
 * last `check`; opening Home asks Optimi nothing.
 */
function optimi_360_spin_render_home_tab(array $counts): void
{
    $left    = optimi_360_spin_credits_left();
    $have    = $left['credits'];
    $pcounts = optimi_360_spin_products_counts();
    $check   = optimi_360_spin_store_check_last();
    ?>
    <p class="optimi-home-check"><?php
        if ($check !== null) {
            /* translators: %s: a date and time */
            echo esc_html(optimi_360_spin_sprintf(__('Store check: %s.', 'optimi-360-spin'), optimi_360_spin_owner_date((int) ($check['at'] ?? 0), true)));
        } else {
            esc_html_e('Your store has not been checked yet.', 'optimi-360-spin');
        } ?>
        <a href="<?php echo esc_url(optimi_360_spin_tab_url('plan') . '#optimi-store-check'); ?>"><?php esc_html_e('Check my store', 'optimi-360-spin'); ?></a></p>
    <?php
    optimi_360_spin_render_home_tiles($counts, $pcounts, $left, $have);
    optimi_360_spin_render_home_waiting($counts, $pcounts, $have, $check);
    optimi_360_spin_render_home_last();
    optimi_360_spin_render_home_credits();
}

/** The four tiles: a number, what it is in a few words, one quiet line of context. */
function optimi_360_spin_render_home_tiles(array $counts, array $pcounts, array $left, ?int $have): void
{
    $all     = $counts['published'];
    $notShown = $counts['wait'] + $counts['hidden'];
    $batch   = optimi_360_spin_batch();
    $open    = 0;
    foreach (array_keys(optimi_360_spin_open_jobs()) as $pid) {
        $job = optimi_360_spin_job((int) $pid);
        $open += $job !== null && $job['kind'] !== 'label' ? 1 : 0;
    }
    $expires = is_string($left['credits'] !== null ? (optimi_360_spin_state()['check']['balance']['credits_expire_soonest'] ?? null) : null)
        ? (string) optimi_360_spin_state()['check']['balance']['credits_expire_soonest'] : '';
    $tiles = [];

    /* translators: %s: number of published products */
    $ctx = sprintf(_n('of %s product.', 'of %s products.', $all, 'optimi-360-spin'), optimi_360_spin_number($all));
    if ($notShown > 0) {
        /* translators: %s: number of products with a 360 that does not show yet */
        $ctx .= ' ' . sprintf(_n('%s more is ready but not shown yet.', '%s more are ready but not shown yet.', $notShown, 'optimi-360-spin'), optimi_360_spin_number($notShown));
    }
    $tiles[] = [optimi_360_spin_number($counts['live']), __('Products that turn', 'optimi-360-spin'), $ctx, null];

    $ctx = __('One credit makes one 360.', 'optimi-360-spin');
    if ($left['included'] > 0 && $left['included_end'] !== null) {
        /* translators: 1: credits included with the plan, 2: a date */
        $ctx .= ' ' . optimi_360_spin_sprintf(_n('%1$s of them is included until %2$s.', '%1$s of them are included until %2$s.', $left['included'], 'optimi-360-spin'),
            optimi_360_spin_number($left['included']), optimi_360_spin_owner_date($left['included_end']));
    }
    if ($expires !== '' && strtotime($expires) !== false && strtotime($expires) - time() < 60 * DAY_IN_SECONDS) {
        /* translators: %s: a date */
        $ctx .= ' ' . optimi_360_spin_sprintf(__('Some of your credits expire on %s.', 'optimi-360-spin'), optimi_360_spin_owner_date($expires));
    }
    $tiles[] = [$have === null ? '–' : optimi_360_spin_number($have), __('Credits left', 'optimi-360-spin'), $have === null ? __('Shown after the next connection check.', 'optimi-360-spin') : $ctx, null];

    $tiles[] = [optimi_360_spin_number($pcounts['ready']), __('Ready for a 360', 'optimi-360-spin'), __('Products with a front and a back photo, no 360 yet.', 'optimi-360-spin'),
        $pcounts['ready'] > 0 ? [__('See them', 'optimi-360-spin'), optimi_360_spin_tab_url('products', ['filter' => 'ready'])] : null];

    if ($batch !== null && $batch['done_at'] === 0) {
        $c = optimi_360_spin_batch_counts($batch);
        $pace = optimi_360_spin_batch_pace($c);
        $waiting = $c['open'] + $c['line'] === 0;
        /* translators: 1: 360s ready, 2: 360s in the batch */
        $tiles[] = [sprintf(__('%1$s of %2$s', 'optimi-360-spin'), optimi_360_spin_number($c['made']), optimi_360_spin_number($c['total'] - $c['skipped'])),
            $waiting ? __('Waiting for credits', 'optimi-360-spin') : __('Making now', 'optimi-360-spin'),
            $waiting ? __('Buy credits and it continues by itself.', 'optimi-360-spin') : ($pace !== '' ? $pace : __('You can leave this page.', 'optimi-360-spin')),
            [__('See the batch', 'optimi-360-spin'), optimi_360_spin_tab_url('products')]];
    } elseif ($open > 0) {
        $tiles[] = [optimi_360_spin_number($open), __('Making now', 'optimi-360-spin'), __('You can leave this page.', 'optimi-360-spin'), null];
    } elseif ($batch !== null) {
        $c = optimi_360_spin_batch_counts($batch);
        $tiles[] = [optimi_360_spin_owner_date($batch['done_at']), __('Last batch', 'optimi-360-spin'),
            /* translators: 1: 360s made, 2: a duration, 3: 360s failed */
            sprintf(__('%1$s made in %2$s, %3$s failed.', 'optimi-360-spin'),
            optimi_360_spin_number($c['made']), optimi_360_spin_span(max(0, $batch['done_at'] - $batch['at'])), optimi_360_spin_number($c['failed'])), null];
    } else {
        $tiles[] = ['0', __('Making now', 'optimi-360-spin'), __('Nothing is being made right now.', 'optimi-360-spin'), null];
    }
    ?>
    <div class="optimi-tiles optimi-tiles-4">
        <?php foreach ($tiles as [$value, $label, $context, $link]) : ?>
            <div class="optimi-tile">
                <span class="optimi-tile-value"><?php echo esc_html($value); ?></span>
                <span class="optimi-tile-label"><?php echo esc_html($label); ?></span>
                <span class="optimi-tile-ctx"><?php echo esc_html($context); ?>
                    <?php if (is_array($link)) : ?> <a href="<?php echo esc_url($link[1]); ?>"><?php echo esc_html($link[0]); ?></a><?php endif; ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
}

/** "Waiting for you": [fact, [button, url, external?]] rows, most urgent first, at most three. */
function optimi_360_spin_home_waiting_rows(array $counts, array $pcounts, ?int $have, ?array $check): array
{
    $rows = [];
    $buy  = [__('Buy credits in the Optimi Portal', 'optimi-360-spin'), optimi_360_spin_app_url(), true];
    $failed = 0;
    foreach (optimi_360_spin_products_by('failed', 50) as $id) {
        $failed += optimi_360_spin_standing((int) $id)['state'] === 'failed' ? 1 : 0;
    }
    if ($failed > 0) {
        /* translators: %s: number of 360s */
        $rows[] = [sprintf(_n('%s 360 failed. No credit was used.', '%s 360s failed. No credit was used.', $failed, 'optimi-360-spin'), optimi_360_spin_number($failed)),
            [__('See them', 'optimi-360-spin'), optimi_360_spin_tab_url('products', ['filter' => 'failed'])]];
    }
    if ($pcounts['credits'] > 0) {
        /* translators: %s: number of products */
        $rows[] = [sprintf(_n('%s product waits for credits.', '%s products wait for credits.', $pcounts['credits'], 'optimi-360-spin'), optimi_360_spin_number($pcounts['credits'])), $buy];
    }
    if ($counts['wait'] > 0) {
        /* translators: %s: number of 360s */
        $rows[] = [sprintf(_n('%s 360 is ready. Look at it and show it.', '%s 360s are ready. Look at them and show them.', $counts['wait'], 'optimi-360-spin'), optimi_360_spin_number($counts['wait'])),
            [_n('Look at it', 'Look at them', $counts['wait'], 'optimi-360-spin'), optimi_360_spin_tab_url('products', ['filter' => 'has'])]];
    }
    if ($counts['live'] > 0 && optimi_360_spin_placement() === '') {
        $rows[] = [__('Your 360 is ready but not placed yet.', 'optimi-360-spin'), [__('Choose where it shows', 'optimi-360-spin'), optimi_360_spin_tab_url('placement')]];
    }
    if ($have !== null && $have > 0 && $have < $pcounts['ready']) {
        /* translators: 1: credits left, 2: products ready */
        $rows[] = [sprintf(__('Credits left: %1$s. %2$s products are ready for a 360.', 'optimi-360-spin'), optimi_360_spin_number($have), optimi_360_spin_number($pcounts['ready'])), $buy];
    }
    // "The photos of X changed since its 360": the kept set names one (optimi_360_spin_counts()); it is checked against
    // its photos now before it is said, and a stale hit is scanned again, which flushes the set.
    $pid = (int) ($counts['changed'] ?? 0);
    if ($pid > 0 && in_array('changed', array_column(optimi_360_spin_scan_fresh($pid)['rows'], 'c'), true)) {
        $p   = wc_get_product($pid);
        /* translators: %s: a product's name */
        $rows[] = [sprintf(__('The photos of %s changed since its 360.', 'optimi-360-spin'), $p instanceof WC_Product ? optimi_360_spin_plain_name($p) : ''),
            [__('Open the product', 'optimi-360-spin'), admin_url('post.php?post=' . $pid . '&action=edit') . '#optimi-360-spin']];
    }
    if (!optimi_360_spin_guide_over() && ($now = optimi_360_spin_guide_now()) !== null) {
        [$done, $all] = optimi_360_spin_guide_progress();
        /* translators: 1: steps done, 2: all steps, 3: the next step's name */
        $rows[] = [sprintf(__('Setup: %1$s of %2$s done. Next: %3$s.', 'optimi-360-spin'), optimi_360_spin_number($done), optimi_360_spin_number($all), optimi_360_spin_guide_names()[$now]),
            [__('Continue setup', 'optimi-360-spin'), optimi_360_spin_tab_url('guide', ['step' => $now])]];
    }
    $look = is_array($check) ? (int) ($check['bad'] ?? 0) + (int) ($check['warn'] ?? 0) : 0;
    if ($look > 0) {
        /* translators: %s: number of rows of the store check that need a look */
        $rows[] = [sprintf(_n('Your store check found %s thing to look at.', 'Your store check found %s things to look at.', $look, 'optimi-360-spin'), optimi_360_spin_number($look)),
            [__('See them', 'optimi-360-spin'), optimi_360_spin_tab_url('plan') . '#optimi-store-check']];
    }

    return $rows;
}

function optimi_360_spin_render_home_waiting(array $counts, array $pcounts, ?int $have, ?array $check): void
{
    $rows  = optimi_360_spin_home_waiting_rows($counts, $pcounts, $have, $check);
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: show every row, a word from a fixed list.
    $all   = isset($_GET['waiting']) && sanitize_key(wp_unslash((string) $_GET['waiting'])) === 'all';
    $shown = $all ? $rows : array_slice($rows, 0, 3);
    ?>
    <div class="optimi-card" id="optimi-waiting">
        <div class="optimi-card-h"><h2><?php esc_html_e('Waiting for you', 'optimi-360-spin'); ?><?php if ($rows !== []) : ?> <span class="optimi-count"><?php echo esc_html(optimi_360_spin_number(count($rows))); ?></span><?php endif; ?></h2></div>
        <?php if ($rows === []) : ?>
            <p class="optimi-under"><?php esc_html_e('Nothing waits for you. Nice and quiet.', 'optimi-360-spin'); ?></p>
        <?php else : ?>
            <ul class="optimi-rows optimi-waiting">
                <?php foreach ($shown as $i => [$fact, $button]) : ?>
                    <li class="optimi-row"><div class="optimi-row-t"><strong><?php echo esc_html($fact); ?></strong></div>
                        <a class="button<?php echo $i === 0 ? ' button-primary' : ' optimi-btn-quiet'; ?>" href="<?php echo esc_url($button[1]); ?>"<?php echo !empty($button[2]) ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html($button[0]); ?><?php if (!empty($button[2])) : ?><span class="optimi-sr"> <?php esc_html_e('(opens in a new tab)', 'optimi-360-spin'); ?></span><?php endif; ?></a></li>
                <?php endforeach; ?>
            </ul>
            <?php if (!$all && count($rows) > 3) : ?>
                <p class="optimi-under"><a href="<?php echo esc_url(optimi_360_spin_tab_url('home', ['waiting' => 'all']) . '#optimi-waiting'); ?>"><?php
                    // The rows after the first 3 are one press away (gate 0.4.2, POLISH 3).
                    /* translators: %s: number of further rows */
                    echo esc_html(sprintf(_n('Show %s more', 'Show %s more', count($rows) - 3, 'optimi-360-spin'), optimi_360_spin_number(count($rows) - 3))); ?></a></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php
}

/** The last 360s: up to four products whose 360 was made most recently, with where each stands. */
function optimi_360_spin_render_home_last(): void
{
    $ids = array_values(array_unique(array_merge(optimi_360_spin_products_by('wait', 4), optimi_360_spin_products_by('live', 4), optimi_360_spin_products_by('hidden', 2))));
    $rows = [];
    foreach ($ids as $id) {
        $r = optimi_360_spin_results($id)[0] ?? optimi_360_spin_live($id);
        if (is_array($r)) {
            $rows[$id] = (int) ($r['made_at'] ?? 0);
        }
    }
    arsort($rows);
    $rows = array_slice($rows, 0, 4, true);
    ?>
    <div class="optimi-card">
        <div class="optimi-card-h"><h2><?php esc_html_e('Your last 360s', 'optimi-360-spin'); ?></h2>
            <a class="button optimi-btn-quiet" href="<?php echo esc_url(optimi_360_spin_tab_url('products', ['filter' => 'has'])); ?>"><?php esc_html_e('All products with a 360', 'optimi-360-spin'); ?></a></div>
        <?php if ($rows === []) : ?>
            <p class="optimi-under"><?php esc_html_e('No 360 made yet. The Setup guide makes your first one with you.', 'optimi-360-spin'); ?></p>
        <?php else : ?>
            <ul class="optimi-rows">
                <?php optimi_360_spin_prime_photos(array_keys($rows)); foreach (array_keys($rows) as $id) { optimi_360_spin_row((int) $id, optimi_360_spin_standing((int) $id), true); } ?>
            </ul>
        <?php endif; ?>
    </div>
    <?php
}

/** "How credits work": one card, folded. */
function optimi_360_spin_render_home_credits(): void
{
    $takes = optimi_360_spin_state()['check']['takes'] ?? ['per_spin' => 3, 'take_days' => 14];
    ?>
    <details class="optimi-fold optimi-card">
        <summary><?php esc_html_e('How credits work', 'optimi-360-spin'); ?></summary>
        <div class="optimi-fold-body">
            <p><?php esc_html_e('One credit makes one 360 of one product. A 360 that fails uses no credit.', 'optimi-360-spin'); ?></p>
            <p><?php
                /* translators: 1: extra takes per 360, 2: days */
                echo esc_html(sprintf(__('Each 360 comes with up to %1$s extra takes within %2$s days of the first one: a new result from the same photos, without a credit.', 'optimi-360-spin'),
                    optimi_360_spin_number((int) ($takes['per_spin'] ?? 3)), optimi_360_spin_number((int) ($takes['take_days'] ?? 14)))); ?></p>
            <p><?php esc_html_e('Your credits, your plan and the way to buy more are on the Plan and credits tab. You pay in the Optimi Portal.', 'optimi-360-spin'); ?></p>
        </div>
    </details>
    <?php
}
