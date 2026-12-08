<?php
/**
 * The WooCommerce Products list (design sprint Wave 2, mockup
 * products-list.html): a "360" column with one icon and one word per
 * product, and a quiet link; three views in the views line (360 live, Ready
 * for a 360, Needs a back photo); "Filter by 360" in the filter row.
 *
 * Everything here is read-only: the column and the filters read the
 * plugin's own product meta and the product's photos
 * (optimi_360_spin_standing() and optimi_360_spin_standing_query(),
 * includes/home.php); nothing is changed and nothing is asked of Optimi. A
 * bulk "Create 360" is not here on purpose: it would spend a spin per
 * product in one click, outside the product box's own per-product nonce
 * and confirm step (design sprint NOTES open question 5: later).
 *
 * The column, the views and the dropdown are in the plugin's own language
 * switch (optimi_360_spin_in_admin_locale()), like the product box; the rest
 * of the list keeps the user's WordPress language.
 */

defined('ABSPATH') || exit;

/** The filter's words, in the order the dropdown lists them (the views line uses the first three). */
function optimi_360_spin_list_filters(): array
{
    return [
        'live'     => __('360 live', 'optimi-360-spin'),
        'ready'    => __('Ready for a 360', 'optimi-360-spin'),
        'back'     => __('Needs a back photo', 'optimi-360-spin'),
        'wait'     => __('Waiting for you', 'optimi-360-spin'),
        'creating' => __('Creating', 'optimi-360-spin'),
        'look'     => __('Take a closer look', 'optimi-360-spin'),
        'hidden'   => __('Hidden on the store', 'optimi-360-spin'),
        'failed'   => __('Failed', 'optimi-360-spin'),   // the strip's link to a failed 360 or a failed extra take (walk W3)
    ];
}

function optimi_360_spin_list_hooks(): void
{
    add_filter('manage_edit-product_columns', 'optimi_360_spin_list_columns', 20);
    add_action('manage_product_posts_custom_column', 'optimi_360_spin_list_cell', 10, 2);
    add_filter('views_edit-product', 'optimi_360_spin_list_views');
    add_action('restrict_manage_posts', 'optimi_360_spin_list_dropdown', 20);
    add_action('pre_get_posts', 'optimi_360_spin_list_query');
    add_action('admin_enqueue_scripts', 'optimi_360_spin_list_assets');
}

/** The chosen filter, a word from the fixed list, or ''. */
function optimi_360_spin_list_filter(): string
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which rows to show, a word from a fixed list (as WordPress's own post_status).
    $value = isset($_GET['optimi_360_spin']) ? sanitize_key(wp_unslash((string) $_GET['optimi_360_spin'])) : '';

    return isset(optimi_360_spin_list_filters()[$value]) ? $value : '';
}

/** On the Products list only. */
function optimi_360_spin_list_assets(string $hook): void
{
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if ($hook !== 'edit.php' || $screen === null || $screen->post_type !== 'product') {
        return;
    }
    wp_enqueue_style('optimi-360-spin-list', plugins_url('assets/list.css', OPTIMI_360_SPIN_FILE), [], optimi_360_spin_asset_version('assets/list.css'));
}

/**
 * The "360" column, before the date. The mark is decoration with a size of its
 * own; the word is the column's text, so Screen Options and the phone layout
 * (both strip the tags) read "360".
 */
function optimi_360_spin_list_columns(array $columns): array
{
    $mark = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 12c0-2.5 3.6-4.5 8-4.5s8 2 8 4.5-3.6 4.5-8 4.5-8-2-8-4.5"/><path d="m17.5 10 2.5 2-2.5 2"/></svg>';
    $cell = '<span class="optimi-360-spin-th">' . $mark . '<span>' . optimi_360_spin_in_admin_locale(static fn (): string => esc_html__('360', 'optimi-360-spin')) . '</span></span>';
    $out  = [];
    foreach ($columns as $key => $label) {
        if ($key === 'date') {
            $out['optimi_360_spin'] = $cell;
        }
        $out[$key] = $label;
    }
    if (!isset($out['optimi_360_spin'])) {
        $out['optimi_360_spin'] = $cell;
    }

    return $out;
}

/** The icons of the standings: check = live, the mark = ready, a dashed ring = needs a photo, an arc = creating, a triangle = look. */
function optimi_360_spin_list_icon(string $state): string
{
    $open = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">';
    switch ($state) {
        case 'live':
            return $open . '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/></svg>';
        case 'creating':
        case 'line':
            return $open . '<path d="M21 12a9 9 0 1 1-9-9"/></svg>';
        case 'look':
        case 'failed':
        case 'needs':
        case 'credits':
        case 'expired':
            return $open . '<path d="M12 3 2 21h20L12 3z"/><path d="M12 10v5"/><path d="M12 18h.01"/></svg>';
        case 'ready':
        case 'wait':
        case 'hidden':
            return $open . '<path d="M4 12c0-2.5 3.6-4.5 8-4.5s8 2 8 4.5-3.6 4.5-8 4.5-8-2-8-4.5"/><path d="m17.5 10 2.5 2-2.5 2"/></svg>';
        default:
            return $open . '<circle cx="12" cy="12" r="8" stroke-dasharray="4 4"/></svg>';
    }
}

/** One cell: the icon and the word, and under it the quiet link or the elapsed time. */
function optimi_360_spin_list_cell(string $column, int $postId): void
{
    static $primed = false;
    if ($column !== 'optimi_360_spin') {
        return;
    }
    if (!$primed) {
        // The list's rows and their photos in a few queries, not one lookup per photo per row.
        $primed = true;
        optimi_360_spin_prime_photos(isset($GLOBALS['wp_query']->posts) && is_array($GLOBALS['wp_query']->posts) ? $GLOBALS['wp_query']->posts : []);
    }
    optimi_360_spin_in_admin_locale(static function () use ($postId): void {
        $s    = optimi_360_spin_standing($postId);
        $draw = $s['state'] === 'live' && empty($s['public']) ? 'ready' : $s['state'];   // a 360 on a product that is not published: Ready, never Live
        echo '<span class="optimi-360-spin-cell is-' . esc_attr($draw) . '">' . wp_kses(optimi_360_spin_list_icon($draw), optimi_360_spin_kses_allowed()) . esc_html($s['label']) . '</span>';
        if ($draw !== $s['state'] && $s['quiet'] === null) {
            echo '<span class="optimi-360-spin-sub">' . esc_html__('Not published', 'optimi-360-spin') . '</span>';
        } elseif ($s['elapsed'] !== null) {
            echo '<span class="optimi-360-spin-sub">' . esc_html(optimi_360_spin_span((int) $s['elapsed'])) . '</span>';
        } elseif ($s['quiet'] !== null && is_array($s['action'])) {
            echo '<span class="optimi-360-spin-sub"><a href="' . esc_url($s['action'][1]) . '">' . esc_html($s['quiet']) . '</a></span>';
        }
    });
}

/** Three views after "Published": 360 live, Ready for a 360, Needs a back photo, each with its count. */
function optimi_360_spin_list_views(array $views): array
{
    $current = optimi_360_spin_list_filter();
    $ours    = [];
    $counts  = optimi_360_spin_counts();   // the kept set, shared with the plugin's home
    foreach (array_slice(optimi_360_spin_in_admin_locale('optimi_360_spin_list_filters'), 0, 3, true) as $key => $label) {
        $url    = add_query_arg(['post_type' => 'product', 'optimi_360_spin' => $key], admin_url('edit.php'));
        $n      = (int) ($counts[$key] ?? 0);
        $ours['optimi_360_spin_' . $key] = '<a href="' . esc_url($url) . '"' . ($current === $key ? ' class="current" aria-current="page"' : '') . '>'
            . esc_html($label) . ' <span class="count">(' . esc_html(number_format_i18n($n)) . ')</span></a>';
    }
    if ($current !== '' && isset($views['all'])) {
        // WordPress marks "All" as current whenever no post status is chosen; with our filter on, it is not.
        $views['all'] = str_replace([' class="current"', ' aria-current="page"'], '', $views['all']);
    }
    $out = [];
    foreach ($views as $key => $view) {
        $out[$key] = $view;
        if ($key === 'publish') {
            $out += $ours;
        }
    }

    return $out + $ours;
}

/** "Filter by 360" in the filter row, after WooCommerce's own dropdowns. */
function optimi_360_spin_list_dropdown(string $postType): void
{
    if ($postType !== 'product') {
        return;
    }
    optimi_360_spin_in_admin_locale('optimi_360_spin_list_dropdown_html');
}

/** The dropdown itself, printed in the switch's language. */
function optimi_360_spin_list_dropdown_html(): void
{
    $current = optimi_360_spin_list_filter();
    ?>
    <label for="optimi-360-spin-filter" class="screen-reader-text"><?php esc_html_e('Filter by 360', 'optimi-360-spin'); ?></label>
    <select name="optimi_360_spin" id="optimi-360-spin-filter">
        <option value=""><?php esc_html_e('Filter by 360', 'optimi-360-spin'); ?></option>
        <?php foreach (optimi_360_spin_list_filters() as $key => $label) : ?>
            <option value="<?php echo esc_attr($key); ?>"<?php selected($current, $key); ?>><?php echo esc_html($label); ?></option>
        <?php endforeach; ?>
    </select>
    <?php
}

/** The list's own query, narrowed to the chosen standing. */
function optimi_360_spin_list_query(WP_Query $query): void
{
    global $pagenow;
    if (!is_admin() || !$query->is_main_query() || $pagenow !== 'edit.php' || $query->get('post_type') !== 'product') {
        return;
    }
    $filter = optimi_360_spin_list_filter();
    if ($filter === '') {
        return;
    }
    $meta = optimi_360_spin_standing_query($filter);
    if ($meta === null) {
        return;
    }
    if ($filter === 'live') {
        // "360 live" is on the store: published products only, as its count (optimi_360_spin_products_by()).
        $query->set('post_status', 'publish');
    }
    $existing = $query->get('meta_query');
    $combined = ['relation' => 'AND'];
    if (is_array($existing) && $existing !== []) {
        $combined[] = $existing;
    }
    foreach ($meta as $clause) {
        $combined[] = $clause;
    }
    $query->set('meta_query', $combined);
}
