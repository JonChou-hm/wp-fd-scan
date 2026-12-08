<?php
/**
 * The Products tab (presentation plan 7.1, 7.3): the store's products with
 * their photos, their readiness, where their 360 stands and when it was
 * made. Filters above it, a search by name or SKU, and four bulk actions:
 * Create 360s (to the confirmation card, includes/batch.php), Show on my
 * store, Hide, Scan again. Every number here is read from this website: the
 * scan, the job record, the line. Nothing is asked of Optimi to draw it.
 */

defined('ABSPATH') || exit;

if (!class_exists('WP_List_Table')) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

function optimi_360_spin_products_hooks(): void
{
    add_action('admin_post_optimi_360_spin_products', 'optimi_360_spin_products_action');
}

/** The filters, in the plan's order. */
function optimi_360_spin_products_filters(): array
{
    return [
        'all'     => __('All', 'optimi-360-spin'),
        'ready'   => __('Ready to make', 'optimi-360-spin'),
        'has'     => __('Has a 360', 'optimi-360-spin'),
        'needs'   => __('Needs photos', 'optimi-360-spin'),
        'failed'  => __('Failed', 'optimi-360-spin'),
        'credits' => __('Waiting for credits', 'optimi-360-spin'),
    ];
}

/** The meta query of one filter, for the table and its counts. "Ready to make" is the one definition of Ready for a 360. */
function optimi_360_spin_products_filter_query(string $filter): array
{
    $ready = OPTIMI_360_SPIN_READY_META;
    switch ($filter) {
        case 'ready':
            return optimi_360_spin_ready_query();
        case 'has':
            return [['relation' => 'OR', ['key' => OPTIMI_360_SPIN_SPIN_META, 'compare' => 'EXISTS'], ['key' => OPTIMI_360_SPIN_RESULTS_META, 'compare' => 'EXISTS']]];
        case 'needs':
            return [['key' => $ready, 'value' => ['not', 'one'], 'compare' => 'IN']];
        case 'failed':
            return optimi_360_spin_standing_query('failed') ?? [];
        case 'credits':
            return [['key' => OPTIMI_360_SPIN_QUEUE_META, 'value' => 's:5:"state";s:7:"credits";', 'compare' => 'LIKE']];
    }

    return [];
}

/** How many products each filter holds: the Products tab's part of the kept set (optimi_360_spin_counts()). */
function optimi_360_spin_products_counts(): array
{
    return optimi_360_spin_counts()['products'];
}

/** The six filters counted (published and drafts, as the table); only optimi_360_spin_counts() calls this. */
function optimi_360_spin_products_counted(): array
{
    $out = [];
    foreach (array_keys(optimi_360_spin_products_filters()) as $f) {
        $meta = optimi_360_spin_products_filter_query($f);
        $q    = new WP_Query(['post_type' => 'product', 'post_status' => ['publish', 'private', 'draft', 'pending', 'future'], 'post_parent' => 0,
            'posts_per_page' => 1, 'fields' => 'ids', 'update_post_meta_cache' => false, 'update_post_term_cache' => false,
            'meta_query' => $meta === [] ? [] : array_merge(['relation' => 'AND'], $meta)]);
        $out[$f] = (int) $q->found_posts;
    }

    return $out;
}

/** The chosen filter: the address's, else Ready to make when there is something to make (7.3), else All. */
function optimi_360_spin_products_filter(array $counts): string
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which rows to show, a word from a fixed list.
    $f = isset($_GET['filter']) ? sanitize_key(wp_unslash((string) $_GET['filter'])) : '';
    if (isset(optimi_360_spin_products_filters()[$f])) {
        return $f;
    }

    return ($counts['ready'] ?? 0) > 0 ? 'ready' : 'all';
}

/** "4 photos · Front, Back, Left, Right" / "3 photos · 1 not marked" / "1 photo". */
function optimi_360_spin_photos_line(int $productId, array $scan): string
{
    $n = (int) $scan['n'];
    /* translators: %s: number of photos */
    $count = sprintf(_n('%s photo', '%s photos', $n, 'optimi-360-spin'), optimi_360_spin_number($n));
    if ($n < 2) {
        return $count;
    }
    $product = wc_get_product($productId);
    if (!$product instanceof WC_Product) {
        return $count;
    }
    $views = optimi_360_spin_views($productId, optimi_360_spin_photo_ids($product))['views'];
    if ($scan['source'] !== 'owner') {
        /* translators: %s: "3 photos" */
        return sprintf(__('%s · not marked yet', 'optimi-360-spin'), $count);
    }
    $used = array_values(array_filter($views, static fn (string $v): bool => $v !== 'skip'));
    $rest = $n - count($used);

    return $count . ' · ' . implode(', ', array_map('optimi_360_spin_view_label', $used))
        /* translators: %s: number of photos not used for the 360 */
        . ($rest > 0 ? ' · ' . sprintf(_n('%s not used', '%s not used', $rest, 'optimi-360-spin'), optimi_360_spin_number($rest)) : '');
}

/**
 * Where one product's 360 stands, as the three-line row of 8.2: ['word',
 * 'tone', 'l1', 'l2', 'l3', 'elapsed']. The same words as the product's box
 * and Home; the word is what the Spin column shows, the row opens to the
 * three lines.
 */
function optimi_360_spin_state_row(int $productId): array
{
    $s   = optimi_360_spin_standing($productId);
    $job = optimi_360_spin_job($productId);
    $leave = __('You can leave this page; it continues by itself.', 'optimi-360-spin');
    $row = ['word' => $s['label'], 'tone' => $s['tone'], 'l1' => $s['line'], 'l2' => '', 'l3' => '', 'elapsed' => $s['elapsed'], 'state' => $s['state']];
    switch ($s['state']) {
        case 'line':
            return ['l1' => __('In line.', 'optimi-360-spin'), 'l2' => __('Your 360s go one at a time, in this order.', 'optimi-360-spin'), 'l3' => ''] + $row;
        case 'credits':
            return ['l1' => __('Waiting for credits.', 'optimi-360-spin'), 'l2' => __('It waits until you have credits for Optimi 360 Spin. Your 360s keep showing.', 'optimi-360-spin'),
                'l3' => __('Buy credits and it continues by itself.', 'optimi-360-spin')] + $row;
        case 'creating':
            $phase = is_array($job) ? (string) $job['phase'] : 'queued';
            $since = is_array($job) ? optimi_360_spin_span(max(0, time() - (int) ($job['submitted_at'] ?? time()))) : '';
            if ($phase === 'fetching' && is_array($job)) {
                return ['word' => __('Saving', 'optimi-360-spin'),
                    /* translators: 1: files saved, 2: files in all */
                    'l1' => sprintf(__('Saving file %1$s of %2$s.', 'optimi-360-spin'), optimi_360_spin_number(optimi_360_spin_job_files_present($job)), optimi_360_spin_number(count((array) $job['files']))),
                    'l2' => __('The frames are being saved on your website.', 'optimi-360-spin'), 'l3' => $leave] + $row;
            }
            if ($phase === 'running') {
                return ['word' => __('Creating', 'optimi-360-spin'),
                    /* translators: %s: a duration, "1 min 20" */
                    'l1' => sprintf(__('Creating (%s).', 'optimi-360-spin'), $since), 'l2' => optimi_360_spin_usual_line(), 'l3' => $leave] + $row;
            }
            return ['word' => __('Queued', 'optimi-360-spin'),
                /* translators: %s: a duration, "40 s" */
                'l1' => sprintf(__('Queued (%s).', 'optimi-360-spin'), $since),
                'l2' => __('Waiting for its turn. 360s are made one at a time for all stores.', 'optimi-360-spin'), 'l3' => $leave] + $row;
        case 'failed':
            $name = optimi_360_spin_plain_name(wc_get_product($productId));
            $why  = is_array($job) ? optimi_360_spin_fail_reason_line($job) : '';
            /* translators: %s: a product's name */
            return ['l1' => sprintf(__('Not working. The 360 for %s failed.', 'optimi-360-spin'), $name), 'l2' => __('No credit was used.', 'optimi-360-spin'),
                'l3' => $why !== '' ? $why : __('Try again. If it fails twice, a back photo on the same background usually helps most.', 'optimi-360-spin')] + $row;
        case 'expired':
            return ['l1' => __('The frames expired before your website could fetch them.', 'optimi-360-spin'),
                'l2' => __('This happens when a website is offline for days. Nothing was lost but time.', 'optimi-360-spin'), 'l3' => __('Make it again from the product. It uses no credit.', 'optimi-360-spin')] + $row;
        case 'live':
        case 'hidden':
        case 'wait':
        case 'look':
            $r = optimi_360_spin_results($productId)[0] ?? optimi_360_spin_live($productId);
            $made = is_array($r) && (int) ($r['made_seconds'] ?? 0) > 0
                /* translators: %s: a duration, "3 min 10" */
                ? sprintf(__('Ready. Made in %s.', 'optimi-360-spin'), optimi_360_spin_duration((int) $r['made_seconds'])) : __('Ready.', 'optimi-360-spin');
            return ['l1' => $made, 'l2' => $s['state'] === 'live' ? __('Shown on your store.', 'optimi-360-spin') : __('Not shown yet.', 'optimi-360-spin'), 'l3' => $s['line']] + $row;
    }

    return $row;
}

/** The second line of a running 360: this store's own times once it has three, else nothing about time. */
function optimi_360_spin_usual_line(): string
{
    $t = get_option('optimi_360_spin_times', []);
    $t = is_array($t) ? array_values(array_filter(array_map('intval', $t), static fn (int $s): bool => $s > 0)) : [];
    if (count($t) < 3) {
        return __('No credit is used until it succeeds.', 'optimi-360-spin');
    }
    sort($t);
    $lo = $t[(int) floor((count($t) - 1) * 0.5)];
    $hi = $t[(int) floor((count($t) - 1) * 0.9)];

    if ($lo === $hi) {
        /* translators: %s: a duration, "3 min 10" */
        return sprintf(__('Your recent 360s took about %s.', 'optimi-360-spin'), optimi_360_spin_duration($lo));
    }

    /* translators: 1: a duration, 2: a longer duration */
    return sprintf(__('Your recent 360s took %1$s to %2$s.', 'optimi-360-spin'), optimi_360_spin_duration($lo), optimi_360_spin_duration($hi));
}

/** "Oct 3, 2026 · 3 min 10 · 2 takes", or '' when nothing was made. */
function optimi_360_spin_made_cell(int $productId): string
{
    $r = optimi_360_spin_results($productId)[0] ?? optimi_360_spin_live($productId);
    if (!is_array($r)) {
        return '';
    }
    $parts = [optimi_360_spin_owner_date((int) ($r['made_at'] ?? 0))];
    if ((int) ($r['made_seconds'] ?? 0) > 0) {
        $parts[] = optimi_360_spin_duration((int) $r['made_seconds']);
    }
    $used = (int) (optimi_360_spin_facts($productId)['row']['takes_used'] ?? 0);
    if ($used > 0) {
        /* translators: %s: number of extra takes used */
        $parts[] = sprintf(_n('%s extra take', '%s extra takes', $used, 'optimi-360-spin'), optimi_360_spin_number($used));
    }

    return implode(' · ', array_filter($parts));
}

/** The table. */
class Optimi_360_Spin_Products_Table extends WP_List_Table
{
    private string $filter;

    public function __construct(string $filter)
    {
        $this->filter = $filter;
        parent::__construct(['singular' => 'optimi-360-spin-product', 'plural' => 'optimi-360-spin-products', 'ajax' => false, 'screen' => 'optimi-360-spin-products']);
    }

    public function get_columns(): array
    {
        return [
            'cb'        => '<input type="checkbox">',
            'product'   => __('Product', 'optimi-360-spin'),
            'photos'    => __('Photos', 'optimi-360-spin'),
            'readiness' => __('Readiness', 'optimi-360-spin'),
            'spin'      => __('360', 'optimi-360-spin'),
            'made'      => __('Made', 'optimi-360-spin'),
        ];
    }

    protected function get_primary_column_name(): string
    {
        return 'product';
    }

    protected function get_bulk_actions(): array
    {
        $actions = [
            'make'  => __('Create 360s', 'optimi-360-spin'),
            'show'  => __('Show on my store', 'optimi-360-spin'),
            'hide'  => __('Hide', 'optimi-360-spin'),
            'scan'  => __('Scan again', 'optimi-360-spin'),
        ];
        if (optimi_360_spin_settings()['key'] === '') {
            unset($actions['make']);   // making a 360 is the one action here that needs Optimi (0.5.1)
        }

        return $actions;
    }

    public function prepare_items(): void
    {
        $per  = 20;
        $page = $this->get_pagenum();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the search words, searched with WooCommerce's own product search.
        $s    = isset($_GET['s']) ? sanitize_text_field(wp_unslash((string) $_GET['s'])) : '';
        $args = ['post_type' => 'product', 'post_status' => ['publish', 'private', 'draft', 'pending', 'future'], 'post_parent' => 0,
            'posts_per_page' => $per, 'paged' => $page, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC'];
        $meta = optimi_360_spin_products_filter_query($this->filter);
        if ($meta !== []) {
            $args['meta_query'] = array_merge(['relation' => 'AND'], $meta);
        }
        if ($s !== '') {
            $found = function_exists('WC') ? optimi_360_spin_find_all($s) : [];
            $args['post__in'] = $found === [] ? [0] : $found;
        }
        $q = new WP_Query($args);
        $this->items = array_map('intval', $q->posts);
        optimi_360_spin_prime_photos($this->items);
        // The rows on screen are scanned now when their scan is missing or no longer fits (a cheap check of what it depends on).
        foreach ($this->items as $id) {
            optimi_360_spin_scan_fresh($id);
        }
        $this->set_pagination_args(['total_items' => (int) $q->found_posts, 'per_page' => $per]);
        $this->_column_headers = [$this->get_columns(), [], []];
    }

    protected function column_cb($item): string
    {
        $p = wc_get_product((int) $item);

        return '<label class="screen-reader-text" for="optimi-cb-' . (int) $item . '">' . esc_html(sprintf(
            /* translators: %s: a product's name */
            __('Select %s', 'optimi-360-spin'), $p instanceof WC_Product ? optimi_360_spin_plain_name($p) : '')) . '</label>'
            . '<input type="checkbox" id="optimi-cb-' . (int) $item . '" name="ids[]" value="' . (int) $item . '">';
    }

    protected function column_product($item): string
    {
        $p = wc_get_product((int) $item);
        if (!$p instanceof WC_Product) {
            return '';
        }
        $edit = admin_url('post.php?post=' . (int) $item . '&action=edit') . '#optimi-360-spin';
        $sku  = $p->get_sku();

        return '<div class="optimi-prod">' . optimi_360_spin_thumb($p) . '<div><a class="row-title" href="' . esc_url($edit) . '">' . esc_html(optimi_360_spin_plain_name($p)) . '</a>'
            /* translators: %s: the product's SKU */
            . ($sku !== '' ? '<span class="optimi-under">' . esc_html(sprintf(__('SKU %s', 'optimi-360-spin'), $sku)) . '</span>' : '')
            . ($p->get_status() !== 'publish' ? '<span class="optimi-under">' . esc_html__('Not published', 'optimi-360-spin') . '</span>' : '') . '</div></div>';
    }

    protected function column_photos($item): string
    {
        return esc_html(optimi_360_spin_photos_line((int) $item, optimi_360_spin_scan_fresh((int) $item)));
    }

    protected function column_readiness($item): string
    {
        $scan  = optimi_360_spin_scan_fresh((int) $item);
        $icons = ['ready' => '&#10003;', 'look' => '&#9679;', 'not' => '&#10005;'];
        $tone  = ['ready' => 'good', 'look' => 'warn', 'not' => 'bad'][$scan['v']] ?? 'none';
        $html  = '<span class="optimi-verdict is-' . esc_attr($tone) . '"><span aria-hidden="true">' . ($icons[$scan['v']] ?? '') . '</span> ' . esc_html(optimi_360_spin_scan_verdict_label($scan['v'])) . '</span>';
        $first = optimi_360_spin_scan_first($scan);
        if ($first === null) {
            return $html;
        }
        $row = optimi_360_spin_scan_row((int) $item, $first);
        $html .= '<details class="optimi-rowmore"><summary>' . esc_html($row[0]) . '</summary><p>' . esc_html($row[1]) . '</p><p>' . esc_html($row[2]) . '</p>'
            . (is_array($row[3]) ? '<p><a class="button button-small" href="' . esc_url($row[3][1]) . '">' . esc_html($row[3][0]) . '</a></p>' : '');
        foreach (array_slice($scan['rows'], 0, 4) as $other) {
            if ($other !== $first) {
                $o = optimi_360_spin_scan_row((int) $item, $other);
                $html .= '<p class="optimi-under">' . esc_html($o[0] . ' ' . $o[2]) . '</p>';
            }
        }

        return $html . '</details>';
    }

    protected function column_spin($item): string
    {
        $r = optimi_360_spin_state_row((int) $item);
        if ($r['state'] === 'ready' || $r['state'] === 'nophoto' || $r['state'] === 'back' || $r['state'] === 'fix') {
            return '<span class="optimi-under">' . esc_html__('None', 'optimi-360-spin') . '</span>';
        }
        $word = esc_html($r['word']);
        if ($r['elapsed'] !== null) {
            $word .= ' · <span data-optimi-elapsed="' . (int) $r['elapsed'] . '">' . esc_html(optimi_360_spin_span((int) $r['elapsed'])) . '</span>';
        }

        return '<details class="optimi-rowmore"><summary><span class="optimi-dot is-' . esc_attr($r['tone']) . '" aria-hidden="true"></span>' . $word . '</summary>'
            . '<p><strong>' . esc_html($r['l1']) . '</strong></p>' . ($r['l2'] !== '' ? '<p>' . esc_html($r['l2']) . '</p>' : '') . ($r['l3'] !== '' ? '<p>' . esc_html($r['l3']) . '</p>' : '')
            . '<p><a href="' . esc_url(admin_url('post.php?post=' . (int) $item . '&action=edit') . '#optimi-360-spin') . '">' . esc_html__('Open the product', 'optimi-360-spin') . '</a></p></details>';
    }

    protected function column_made($item): string
    {
        return esc_html(optimi_360_spin_made_cell((int) $item));
    }

    /** One select named "bulk", above the table only: the form's own field "action" names our handler (admin-post). */
    protected function bulk_actions($which = ''): void
    {
        if ($which !== 'top') {
            return;
        }
        echo '<label for="optimi-bulk" class="screen-reader-text">' . esc_html__('Bulk actions', 'optimi-360-spin') . '</label>';
        echo '<select name="bulk" id="optimi-bulk"><option value="">' . esc_html__('Bulk actions', 'optimi-360-spin') . '</option>';
        foreach ($this->get_bulk_actions() as $key => $label) {
            echo '<option value="' . esc_attr($key) . '">' . esc_html($label) . '</option>';
        }
        echo '</select> <button type="submit" class="button action">' . esc_html__('Apply', 'optimi-360-spin') . '</button>';
    }

    public function no_items(): void
    {
        esc_html_e('No product here.', 'optimi-360-spin');
    }
}

/** Every product id WooCommerce's search finds for these words (name, SKU), at most 200. */
function optimi_360_spin_find_all(string $term): array
{
    $statuses = static fn (): array => ['publish', 'private', 'draft', 'pending', 'future'];
    add_filter('woocommerce_search_products_post_statuses', $statuses);
    try {
        $ids = WC_Data_Store::load('product')->search_products(trim($term), '', false, false, 200);
    } catch (Exception $e) {
        $ids = [];
    } finally {
        remove_filter('woocommerce_search_products_post_statuses', $statuses);
    }

    return array_values(array_filter(array_map('intval', (array) $ids), static fn (int $id): bool => $id > 0));
}

/** The bulk actions of the table. */
function optimi_360_spin_products_action(): void
{
    if (!current_user_can('edit_products')) {
        wp_die(esc_html__('You can\'t change these products.', 'optimi-360-spin'));
    }
    check_admin_referer('bulk-optimi-360-spin-products');
    $do  = isset($_POST['bulk_now']) ? sanitize_key(wp_unslash((string) $_POST['bulk_now'])) : '';
    $do  = $do === '' && isset($_POST['bulk']) ? sanitize_key(wp_unslash((string) $_POST['bulk'])) : $do;
    $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_values(array_unique(array_filter(array_map('absint', wp_unslash($_POST['ids']))))) : [];
    $filter = isset($_POST['filter']) ? sanitize_key(wp_unslash((string) $_POST['filter'])) : '';
    $args   = $filter !== '' ? ['filter' => $filter] : [];
    switch ($do) {
        case 'make':
            if (optimi_360_spin_settings()['key'] === '') {
                break;   // no key: nothing to confirm, a 360 can't be made yet (a stale form starts nothing)
            }
            optimi_360_spin_batch_action_confirm($ids, $args);
            return;
        case 'show':
        case 'hide':
            $n = 0;
            foreach ($ids as $id) {
                $id = optimi_360_spin_spin_product($id);
                if ($id > 0 && current_user_can('edit_product', $id) && optimi_360_spin_live($id) !== null) {
                    optimi_360_spin_set_shown($id, $do === 'show');
                    $n++;
                }
            }
            $args['done'] = $do;
            $args['n']    = $n;
            break;
        case 'scan':
            $args['done'] = 'scan';
            $args['n']    = optimi_360_spin_scan_again($ids === [] ? optimi_360_spin_scan_todo(OPTIMI_360_SPIN_SCAN_BATCH) : $ids);
            break;
        default:
            $args['done'] = 'none';
    }
    wp_safe_redirect(optimi_360_spin_tab_url('products', $args));
    exit;
}

/** Make (bulk action): to the confirmation card on the Products tab, nothing sent. */
function optimi_360_spin_batch_action_confirm(array $ids, array $args): void
{
    $args['confirm'] = implode(',', array_slice($ids, 0, 500));
    if ($ids === []) {
        unset($args['confirm']);
        $args['done'] = 'none';
    }
    wp_safe_redirect(optimi_360_spin_tab_url('products', $args));
    exit;
}

/** The tab: the batch card or the confirmation card, the filters, the search, the table. */
function optimi_360_spin_render_products_tab(): void
{
    $counts = optimi_360_spin_products_counts();
    $filter = optimi_360_spin_products_filter($counts);
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only: what the last press did, and the card to confirm.
    $confirm = isset($_GET['confirm']) ? array_values(array_filter(array_map('absint', explode(',', sanitize_text_field(wp_unslash((string) $_GET['confirm'])))))) : [];
    $done    = isset($_GET['done']) ? sanitize_key(wp_unslash((string) $_GET['done'])) : '';
    $n       = isset($_GET['n']) ? absint($_GET['n']) : 0;
    $s       = isset($_GET['s']) ? sanitize_text_field(wp_unslash((string) $_GET['s'])) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    $batch = optimi_360_spin_batch();
    $keyed = optimi_360_spin_settings()['key'] !== '';
    if (!$keyed) {
        $confirm = [];   // no key: no confirmation card, a 360 can't be made yet (0.5.1)
    }
    if ($done !== '') {
        $said = [
            /* translators: %s: number of products */
            'show' => _n('%s product shows its 360 on your store.', '%s products show their 360 on your store.', $n, 'optimi-360-spin'),
            /* translators: %s: number of 360s */
            'hide' => _n('%s 360 is hidden on your store.', '%s 360s are hidden on your store.', $n, 'optimi-360-spin'),
            /* translators: %s: number of products */
            'scan' => _n('%s product scanned. Nothing was sent to Optimi.', '%s products scanned. Nothing was sent to Optimi.', $n, 'optimi-360-spin'),
        ][$done] ?? __('Choose products first, then an action.', 'optimi-360-spin');
        echo '<p class="optimi-inline-result ' . ($done === 'none' ? 'is-warn' : 'is-good') . '" role="status">' . esc_html(sprintf($said, optimi_360_spin_number($n))) . '</p>';
    }
    $reach = optimi_360_spin_check_reach();
    if ($reach['tone'] !== 'good') {
        echo '<p class="optimi-inline-result is-warn">' . esc_html($reach['text']) . '</p>';
    }

    if ($batch !== null && ($batch['done_at'] === 0 || $confirm === [])) {
        optimi_360_spin_render_batch_card('products');
    }
    if ($confirm !== [] && ($batch === null || $batch['done_at'] > 0)) {
        optimi_360_spin_render_batch_confirm($confirm, 'products');
    } elseif ($confirm !== []) {
        // One batch at a time: the press is answered, never silently dropped.
        echo '<p class="optimi-inline-result is-warn" role="status">' . esc_html__('A batch is still on its way. Start the next one when it is done, or stop it on the card above.', 'optimi-360-spin') . '</p>';
    }

    $table = new Optimi_360_Spin_Products_Table($filter);
    $table->prepare_items();
    ?>
    <div class="optimi-card optimi-products">
        <ul class="subsubsub optimi-filters">
            <?php $links = []; foreach (optimi_360_spin_products_filters() as $key => $label) {
                $links[] = '<li><a href="' . esc_url(optimi_360_spin_tab_url('products', ['filter' => $key])) . '"' . ($filter === $key ? ' class="current" aria-current="page"' : '') . '>'
                    . esc_html($label) . ' <span class="count">(' . esc_html(optimi_360_spin_number($counts[$key])) . ')</span></a></li>';
            }
            echo wp_kses(implode(' ', $links), optimi_360_spin_kses_allowed()); ?>
        </ul>
        <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>" class="optimi-find optimi-products-find" role="search">
            <input type="hidden" name="page" value="<?php echo esc_attr(OPTIMI_360_SPIN_PAGE); ?>">
            <input type="hidden" name="tab" value="products">
            <input type="hidden" name="filter" value="all">
            <label for="optimi-products-s" class="optimi-sr"><?php esc_html_e('Find a product', 'optimi-360-spin'); ?></label>
            <input type="search" id="optimi-products-s" name="s" value="<?php echo esc_attr($s); ?>" placeholder="<?php esc_attr_e('Product name or SKU…', 'optimi-360-spin'); ?>">
            <button type="submit" class="button"><?php esc_html_e('Find', 'optimi-360-spin'); ?></button>
        </form>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="optimi-products-form">
            <input type="hidden" name="action" value="optimi_360_spin_products">
            <input type="hidden" name="filter" value="<?php echo esc_attr($filter); ?>">
            <?php if ($filter === 'ready' && $counts['ready'] > 0 && !$keyed) : ?>
                <p class="optimi-products-lead"><?php
                    /* translators: %s: number of products ready for a 360 */
                    echo esc_html(sprintf(_n('%s product is ready. Connect to create its 360.', '%s products are ready. Connect to create their 360s.', $counts['ready'], 'optimi-360-spin'), optimi_360_spin_number($counts['ready']))); ?>
                    <a href="<?php echo esc_url(optimi_360_spin_tab_url('home')); ?>"><?php esc_html_e('Connect', 'optimi-360-spin'); ?></a></p>
            <?php elseif ($filter === 'ready' && $counts['ready'] > 0 && ($batch === null || $batch['done_at'] > 0) && $confirm === []) : ?>
                <p class="optimi-products-lead"><?php
                    /* translators: %s: number of products ready */
                    echo esc_html(sprintf(_n('%s product is ready. Choose the ones you want, then press Create 360s.', '%s products are ready. Choose the ones you want, then press Create 360s.', $counts['ready'], 'optimi-360-spin'), optimi_360_spin_number($counts['ready']))); ?>
                    <button type="submit" name="bulk_now" value="make" class="button button-primary"><?php esc_html_e('Create 360s for the chosen products', 'optimi-360-spin'); ?></button></p>
                <p class="optimi-under"><?php esc_html_e('You see the cost before anything is sent.', 'optimi-360-spin'); ?></p>
            <?php endif; ?>
            <?php $table->display(); ?>
        </form>
        <p class="optimi-under"><?php esc_html_e('The readiness scan runs on your own website: it reads the photos\' sides, sizes and backgrounds. It sends nothing to Optimi.', 'optimi-360-spin'); ?></p>
    </div>
    <?php
}
