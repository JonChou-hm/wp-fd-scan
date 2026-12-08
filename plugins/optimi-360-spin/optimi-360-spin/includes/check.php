<?php
/**
 * The store check, "Check my store" (presentation plan 11.3): one button, rows
 * that each end in Works / Look at this / Not working, with what happened,
 * what it means and what to do. Built like Optimi AI Search's check.php.
 *
 * TWO PARTS. The server part runs on the owner's press and once a day by
 * itself while a 360 is live (Settings, "Run the store check daily"): it
 * fetches one product page of the store from the store's own server (a
 * loopback, as Site Health does), looks at the frames on disk and at the
 * plugins that are active. The
 * browser part runs on the press only (LESSONS Q28, the default): the same
 * product page in a hidden frame of the owner's browser at 1280 and 390 px
 * wide, whether the 360 is visible and not covered, and whether its full
 * screen opens (assets/check.js). The daily run keeps the browser rows of the
 * last press.
 *
 * WHAT IS SENT. The press refreshes `check` (the connection row), and says so
 * on its button. The daily run sends nothing to Optimi: the connection row
 * reads the plugin's last `check`: from a press, or from a plugin page opened
 * more than ten minutes after the last one (optimi_360_spin_refresh_check).
 * Whether the render service can reach the photos is checked here
 * only from the address of the photos (a local or private address cannot be
 * reached); a check by our server needs an endpoint the host does not have
 * (presentation plan Appendix B2) and is not built.
 *
 * The result is one option, optimi_360_spin_store_check: ['at', 'by'
 * (press | daily), 'page' => what the server fetch found, 'view' and 'full'
 * => what the browser found, 'pending']. The rows are built when shown
 * (optimi_360_spin_store_check_last), so they speak the reader's language.
 * A row: ['tone' (good | warn | bad), 'title', 'text', 'button' => [label, url] | null].
 */

defined('ABSPATH') || exit;

use Optimi\Optimi360Spin\Client;

const OPTIMI_360_SPIN_CHECK_OPTION = 'optimi_360_spin_store_check';

function optimi_360_spin_check_hooks(): void
{
    add_action(OPTIMI_360_SPIN_DAILY_HOOK, 'optimi_360_spin_store_check_daily', 20);
    if (is_admin()) {
        add_action('admin_post_optimi_360_spin_check', 'optimi_360_spin_store_check_action');
        add_action('wp_ajax_optimi_360_spin_check_browser', 'optimi_360_spin_store_check_browser');
    }
}

/**
 * The last check, its rows built now: in the language of whoever looks, and
 * with today's facts for the rows that cost nothing to read (the connection
 * as last checked, the spins, the frames on disk, the plugins). The rows that
 * took a fetch - the product page from the server, the page in the browser -
 * keep what that fetch found ('page', 'view', 'full'). null before a first check.
 */
function optimi_360_spin_store_check_last(bool $fresh = false): ?array
{
    static $memo = false;
    if ($fresh) {
        $memo = false;
    }
    if ($memo !== false) {
        return $memo;
    }
    $c = get_option(OPTIMI_360_SPIN_CHECK_OPTION, null);
    if (!is_array($c) || !is_array($c['page'] ?? null)) {
        return $memo = null;
    }
    $rows = [
        'connection' => optimi_360_spin_check_connection(),
        'spins'      => optimi_360_spin_check_spins(),
        'page'       => optimi_360_spin_check_page($c['page']),
        'reach'      => optimi_360_spin_check_reach(),
        'frames'     => optimi_360_spin_check_frames(),
        'tasks'      => optimi_360_spin_check_tasks(),
        'other'      => optimi_360_spin_check_other(),
        'optimizers' => optimi_360_spin_check_optimizers(),
    ];
    if (!empty($c['pending'])) {
        $rows['browser'] = ['tone' => 'warn', 'title' => __('The 360 in a browser', 'optimi-360-spin'),
            'text' => __('Being checked in your browser now. Keep this page open for a few seconds.', 'optimi-360-spin'), 'button' => null, 'pending' => true];
    } elseif (is_string($c['view'] ?? null) && $c['view'] !== '') {
        $rows += optimi_360_spin_check_browser_rows((string) $c['view'], (string) ($c['full'] ?? ''));
    }
    $c['rows'] = $rows;
    $c['bad']  = count(array_filter($rows, static fn (array $r): bool => $r['tone'] === 'bad'));
    $c['warn'] = count(array_filter($rows, static fn (array $r): bool => $r['tone'] === 'warn'));

    return $memo = $c;
}

/**
 * The daily run: the server part only, nothing sent to Optimi, the last browser rows kept. Also without a key
 * (0.5.1). Its event exists only while the setting is on and a 360 is live: when either is no longer true, the
 * event goes (one products_by('live', 1) a day) and is booked again by the setting or the next live 360.
 */
function optimi_360_spin_store_check_daily(): void
{
    if (!optimi_360_spin_settings()['daily_check'] || optimi_360_spin_products_by('live', 1) === []) {
        wp_clear_scheduled_hook(OPTIMI_360_SPIN_DAILY_HOOK);
        return;
    }
    if (optimi_360_spin_stopped()) {
        return;
    }
    optimi_360_spin_store_check_run('daily');
}

/** "Run the check": the server part now, then the page runs the browser part. */
function optimi_360_spin_store_check_action(): void
{
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Only an administrator can do this.', 'optimi-360-spin'));
    }
    check_admin_referer('optimi_360_spin_check');
    $back = isset($_POST['back']) ? sanitize_key(wp_unslash((string) $_POST['back'])) : 'guide';
    optimi_360_spin_store_check_run('press');
    wp_safe_redirect($back === 'plan' ? optimi_360_spin_tab_url('plan', ['checked' => 1]) . '#optimi-store-check'
        : optimi_360_spin_tab_url('guide', ['step' => 'check', 'checked' => 1]));
    exit;
}

/** Fetch what needs fetching and keep it; the browser result of an earlier press stays unless this is a press. */
function optimi_360_spin_store_check_run(string $by): ?array
{
    if ($by === 'press') {
        optimi_360_spin_run_check();   // with a key the button says it asks Optimi whether the license key works; without one run_check() sends nothing
    }
    $old = get_option(OPTIMI_360_SPIN_CHECK_OPTION, []);
    $old = is_array($old) ? $old : [];
    $c   = ['at' => time(), 'by' => $by, 'page' => optimi_360_spin_check_page_fact(), 'pending' => $by === 'press',
            'view' => $by === 'press' ? '' : (string) ($old['view'] ?? ''), 'full' => $by === 'press' ? '' : (string) ($old['full'] ?? '')];

    return optimi_360_spin_store_check_save($c);
}

function optimi_360_spin_store_check_save(array $c): ?array
{
    update_option(OPTIMI_360_SPIN_CHECK_OPTION, $c, false);
    $last = optimi_360_spin_store_check_last(true);
    if ($last !== null && $last['bad'] === 0 && empty($last['pending'])) {
        optimi_360_spin_guide_mark('check');
    }

    return $last;
}

/** The product page the check looks at: one product whose 360 is in use and shown. [id, url] or null. */
function optimi_360_spin_check_product(): ?array
{
    foreach (optimi_360_spin_products_by('live', 1) as $id) {
        $url = get_permalink((int) $id);
        if (is_string($url) && $url !== '') {
            return [(int) $id, $url];
        }
    }

    return null;
}

// -- the rows -------------------------------------------------------------------------

function optimi_360_spin_check_connection(): array
{
    $state = optimi_360_spin_state();
    $title = __('Connection', 'optimi-360-spin');
    if ($state['state'] === Client::STATE_CONNECTED || $state['state'] === Client::STATE_ALLOWANCE_USED) {
        return ['tone' => 'good', 'title' => $title, 'text' => __('Connected. The license key works.', 'optimi-360-spin'), 'button' => null];
    }
    $text = optimi_360_spin_state_explanation((string) $state['state'], $state['code'], $state['site']);
    if (optimi_360_spin_settings()['key'] === '') {
        // No key (0.5.1): not a fault of the store, so the check can still pass; Connect leads to the Home tab.
        return ['tone' => 'warn', 'title' => $title, 'text' => $text, 'button' => [__('Connect', 'optimi-360-spin'), optimi_360_spin_tab_url('home')]];
    }
    $tone = $state['state'] === Client::STATE_TRY_AGAIN_LATER ? 'warn' : 'bad';

    return ['tone' => $tone, 'title' => $title, 'text' => $text, 'button' => [__('Plan and credits', 'optimi-360-spin'), optimi_360_spin_tab_url('plan') . '#optimi-connection']];
}

function optimi_360_spin_check_spins(): array
{
    $left  = optimi_360_spin_credits_left();
    $title = __('Credits', 'optimi-360-spin');
    if ($left['credits'] === null) {
        return ['tone' => 'warn', 'title' => $title, 'text' => __('Not known right now. The connection row says why.', 'optimi-360-spin'), 'button' => null];
    }
    $have  = (int) $left['credits'];
    $ready = $have <= 0 ? (int) optimi_360_spin_counts()['ready'] : 0;   // the kept count, read only when it is said
    if ($have <= 0 && $ready > 0) {
        return ['tone' => 'warn', 'title' => $title,
            /* translators: %s: number of products ready for a 360 */
            'text' => sprintf(_n('No credits left, and %s product is ready for a 360. Your 360s keep showing. Buy credits in the Optimi Portal to make new ones.', 'No credits left, and %s products are ready for a 360. Your 360s keep showing. Buy credits in the Optimi Portal to make new ones.', $ready, 'optimi-360-spin'), optimi_360_spin_number($ready)),
            'button' => [__('Plan and credits', 'optimi-360-spin'), optimi_360_spin_tab_url('plan')]];
    }

    /* translators: %s: credits left */
    return ['tone' => 'good', 'title' => $title, 'text' => sprintf(_n('%s credit left.', '%s credits left.', $have, 'optimi-360-spin'), optimi_360_spin_number($have)), 'button' => null];
}

/**
 * Row 3a, the fetch: a product page fetched from the store's own server - is
 * the 360 there, does its first frame load. ['code', 'id', 'where'].
 */
function optimi_360_spin_check_page_fact(): array
{
    $where = optimi_360_spin_placement();
    if ($where === '') {
        return ['code' => 'unplaced', 'id' => 0, 'where' => $where];
    }
    $p = optimi_360_spin_check_product();
    if ($p === null) {
        return ['code' => 'nothing', 'id' => 0, 'where' => $where];
    }
    [$id, $url] = $p;
    // A loopback, as Site Health and WP-Cron make it: core's own filter decides whether the store's certificate is verified.
    $verify = (bool) apply_filters('https_local_ssl_verify', false); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's filter, not ours.
    $page = wp_remote_get(add_query_arg('optimi-check', (string) time(), $url), ['timeout' => 15, 'redirection' => 3, 'sslverify' => $verify, 'user-agent' => OPTIMI_360_SPIN_MODULE . '/' . OPTIMI_360_SPIN_VERSION,
        'headers' => ['Cache-Control' => 'no-cache'], 'limit_response_size' => 4 * 1024 * 1024]);
    if (is_wp_error($page) || (int) wp_remote_retrieve_response_code($page) !== 200) {
        return ['code' => 'unreachable', 'id' => $id, 'where' => $where];
    }
    if (!str_contains((string) wp_remote_retrieve_body($page), 'optimi-360-spin-viewer')) {
        return ['code' => 'absent', 'id' => $id, 'where' => $where];
    }
    $live  = optimi_360_spin_live($id);
    $frame = $live !== null ? optimi_360_spin_frames_url() . '/' . $live['path'] . '/' . optimi_360_spin_frame_name((int) ($live['viewer']['poster'] ?? 0)) : '';
    $got   = $frame !== '' ? wp_remote_head($frame, ['timeout' => 10, 'sslverify' => $verify, 'user-agent' => OPTIMI_360_SPIN_MODULE . '/' . OPTIMI_360_SPIN_VERSION]) : null;
    if ($got === null || is_wp_error($got) || (int) wp_remote_retrieve_response_code($got) !== 200) {
        return ['code' => 'frame', 'id' => $id, 'where' => $where];
    }

    return ['code' => 'ok', 'id' => $id, 'where' => $where];
}

/** Row 3a, the words for what the fetch found. */
function optimi_360_spin_check_page(array $fact): array
{
    $title = __('The 360 on a product page', 'optimi-360-spin');
    $place = [__('Choose a placement', 'optimi-360-spin'), optimi_360_spin_tab_url('placement')];
    $id    = (int) ($fact['id'] ?? 0);
    $name  = $id > 0 ? (string) get_the_title($id) : '';
    $url   = $id > 0 ? (string) get_permalink($id) : '';
    $open  = [__('Open the product page', 'optimi-360-spin'), $url];
    $where = (string) ($fact['where'] ?? '');
    switch ((string) ($fact['code'] ?? '')) {
        case 'unplaced':
            return ['tone' => 'warn', 'title' => $title, 'text' => __('Nothing is placed yet, so shoppers see no 360. Choose where it shows.', 'optimi-360-spin'), 'button' => $place];
        case 'nothing':
            return ['tone' => 'warn', 'title' => $title, 'text' => __('No product shows a 360 yet. Make one and press Use this 360; then check again.', 'optimi-360-spin'),
                'button' => [__('Create your first 360', 'optimi-360-spin'), optimi_360_spin_tab_url('guide', ['step' => 'spin'])]];
        case 'unreachable':
            return ['tone' => 'warn', 'title' => $title,
                /* translators: %s: a product's name */
                'text' => sprintf(__('We couldn\'t open the page of %s from your website itself. Shoppers may still see it. Open it yourself and look.', 'optimi-360-spin'), $name), 'button' => $open];
        case 'absent':
            if ($where === 'gallery') {
                $text = __('The 360 isn\'t on the page. Your theme\'s gallery didn\'t take the slide. Choose Below the product, or the shortcode.', 'optimi-360-spin');
            } elseif ($where === 'own') {
                $text = __('The 360 isn\'t on this product\'s page. If you put the block or the shortcode on other pages only, that is fine; for every product page, choose a placement.', 'optimi-360-spin');
            } else {
                $text = __('The 360 isn\'t on the page. Your product page may be built with blocks or a page builder: use the block or the shortcode. Or your page cache shows an older page: clear it, then check again.', 'optimi-360-spin');
            }

            return ['tone' => $where === 'own' ? 'warn' : 'bad', 'title' => $title, 'text' => $text, 'button' => $place];
        case 'frame':
            return ['tone' => 'bad', 'title' => $title,
                'text' => __('The 360 is on the page, but its first frame doesn\'t load. Shoppers see an empty box. A security plugin or the server may block the folder optimi-360-spin in your uploads.', 'optimi-360-spin'), 'button' => $open];
    }

    /* translators: %s: a product's name */
    return ['tone' => 'good', 'title' => $title, 'text' => sprintf(__('Found on the page of %s, and its frames load. Checked from your website.', 'optimi-360-spin'), $name), 'button' => null];
}

/** Row 4, the local part: an address of the photos the internet cannot reach. */
function optimi_360_spin_check_reach(): array
{
    $title = __('Photos reachable from the internet', 'optimi-360-spin');
    $host  = strtolower((string) wp_parse_url((string) (wp_upload_dir(null, false)['baseurl'] ?? ''), PHP_URL_HOST));
    $local = $host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.test') || str_ends_with($host, '.localhost')
        || (filter_var($host, FILTER_VALIDATE_IP) !== false && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false);
    if ($local) {
        return ['tone' => 'warn', 'title' => $title,
            /* translators: %s: the host name of the photos, "localhost" */
            'text' => sprintf(__('Your photos are on %s, an address the internet can\'t reach. The render service needs the public links of your photos: make 360s from your live website.', 'optimi-360-spin'), $host !== '' ? $host : '-'),
            'button' => null];
    }

    return ['tone' => 'good', 'title' => $title, 'text' => __('Your photos are on a public address. A password or a firewall can still block them; a 360 that fails for that says so, and uses no credit.', 'optimi-360-spin'), 'button' => null];
}

/** Row 5: the frames of at most 20 shown 360s are on disk (the first and the middle frame). */
function optimi_360_spin_check_frames(): array
{
    $title   = __('Frames on your website', 'optimi-360-spin');
    $checked = 0;
    $missing = 0;
    foreach (optimi_360_spin_products_by('live', 20) as $id) {
        $live = optimi_360_spin_live((int) $id);
        if ($live === null) {
            continue;
        }
        $checked++;
        $n   = max(1, (int) ($live['viewer']['n'] ?? OPTIMI_360_SPIN_FRAMES));
        $dir = optimi_360_spin_abs((string) $live['path']);
        if (!is_file($dir . '/' . optimi_360_spin_frame_name(0)) || !is_file($dir . '/' . optimi_360_spin_frame_name(intdiv($n, 2)))) {
            $missing++;
        }
    }
    if ($checked === 0) {
        return ['tone' => 'good', 'title' => $title, 'text' => __('No 360 on your store yet, so nothing to check.', 'optimi-360-spin'), 'button' => null];
    }
    if ($missing > 0) {
        return ['tone' => 'bad', 'title' => $title,
            /* translators: %s: number of 360s */
            'text' => sprintf(_n('%s 360 is missing frames. Shoppers see it stop or jump. A plugin or a move of your website may have removed them: make it again from the product.', '%s 360s are missing frames. Shoppers see them stop or jump. A plugin or a move of your website may have removed them: make them again from the products.', $missing, 'optimi-360-spin'), optimi_360_spin_number($missing)),
            'button' => [__('See the products', 'optimi-360-spin'), add_query_arg(['post_type' => 'product', 'optimi_360_spin' => 'live'], admin_url('edit.php'))]];
    }

    /* translators: %s: number of 360s checked */
    return ['tone' => 'good', 'title' => $title, 'text' => sprintf(_n('All frames are there (%s 360 checked).', 'All frames are there (%s 360s checked).', $checked, 'optimi-360-spin'), optimi_360_spin_number($checked)), 'button' => null];
}

/** Row 6: the website's background tasks save finished 360s. */
function optimi_360_spin_check_tasks(): array
{
    $title   = __('Background tasks', 'optimi-360-spin');
    $open    = optimi_360_spin_open_jobs();
    $lastRun = (int) get_option('optimi_360_spin_poll_at', 0);
    if ($open !== [] && $lastRun > 0 && time() - $lastRun > 900) {
        return ['tone' => 'warn', 'title' => $title,
            /* translators: %s: a date and time */
            'text' => optimi_360_spin_sprintf(__('Your website last saved finished 360s at %s. Its background tasks run late. Finished 360s are saved when someone opens your store or wp-admin.', 'optimi-360-spin'), optimi_360_spin_owner_date($lastRun, true)),
            'button' => null];
    }
    if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON && !function_exists('as_enqueue_async_action')) {
        return ['tone' => 'warn', 'title' => $title, 'text' => __('WP-Cron is switched off on your website. Finished 360s are saved when you open wp-admin, or when you press Save now.', 'optimi-360-spin'), 'button' => null];
    }

    return ['tone' => 'good', 'title' => $title, 'text' => __('Your website runs its background tasks. Finished 360s are saved by themselves.', 'optimi-360-spin'), 'button' => null];
}

/** Row 7: another plugin that shows 360° views on product pages. Not named: the owner finds it under Plugins. */
function optimi_360_spin_check_other(): array
{
    $title = __('Another 360° viewer', 'optimi-360-spin');
    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $ours  = plugin_basename(OPTIMI_360_SPIN_FILE);
    $found = 0;
    foreach ((array) get_option('active_plugins', []) as $file) {
        if ($file === $ours) {
            continue;
        }
        $data = get_plugins()[$file] ?? null;
        if (is_array($data) && preg_match('/\b360\b/i', (string) ($data['Name'] ?? '')) === 1) {
            $found++;
        }
    }
    if ($found > 0) {
        return ['tone' => 'warn', 'title' => $title, 'text' => __('Another plugin that shows 360° views is active. Two viewers on one product confuse shoppers: keep one.', 'optimi-360-spin'),
            'button' => [__('Go to Plugins', 'optimi-360-spin'), admin_url('plugins.php')]];
    }

    return ['tone' => 'good', 'title' => $title, 'text' => __('No other 360° viewer is active.', 'optimi-360-spin'), 'button' => null];
}

/** Row 8: an image optimizer that re-compresses what is in the uploads folder. Named by its own header. */
function optimi_360_spin_check_optimizers(): array
{
    $title  = __('Image optimizers', 'optimi-360-spin');
    $known  = ['ewww-image-optimizer', 'shortpixel-image-optimiser', 'wp-smushit', 'imagify', 'optimole-wp', 'tiny-compress-images', 'robin-image-optimizer', 'webp-converter-for-media', 'converter-for-media', 'compress-jpeg-png-images'];
    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $names = [];
    foreach ((array) get_option('active_plugins', []) as $file) {
        if (in_array(strtok((string) $file, '/'), $known, true)) {
            $names[] = (string) (get_plugins()[$file]['Name'] ?? $file);
        }
    }
    if ($names !== []) {
        return ['tone' => 'warn', 'title' => $title,
            /* translators: %s: the name of an image optimizer plugin as it calls itself */
            'text' => sprintf(__('%s may re-compress images in your uploads. The frames of a 360 are already small: exclude the folder optimi-360-spin in that plugin\'s settings, so they stay sharp.', 'optimi-360-spin'), implode(', ', $names)),
            'button' => null];
    }

    return ['tone' => 'good', 'title' => $title, 'text' => __('No image optimizer that touches the frames.', 'optimi-360-spin'), 'button' => null];
}

/** The browser part's answer (assets/check.js), after a press: kept until the next press. */
function optimi_360_spin_store_check_browser(): void
{
    if (!current_user_can('manage_options')) {
        wp_send_json_error(null, 403);
    }
    check_ajax_referer('optimi_360_spin_check_browser', 'nonce');
    $view = isset($_POST['view']) ? sanitize_key(wp_unslash((string) $_POST['view'])) : '';
    $full = isset($_POST['full']) ? sanitize_key(wp_unslash((string) $_POST['full'])) : '';
    $c    = get_option(OPTIMI_360_SPIN_CHECK_OPTION, null);
    if (!is_array($c) || !is_array($c['page'] ?? null)) {
        wp_send_json_error(null, 400);
    }
    $c['view']    = in_array($view, ['ok', 'gallery', 'covered_phone', 'covered', 'hidden', 'missing', 'none', 'refused'], true) ? $view : 'refused';
    $c['full']    = in_array($full, ['ok', 'failed'], true) ? $full : '';
    $c['pending'] = false;
    $last = optimi_360_spin_store_check_save($c);
    ob_start();
    optimi_360_spin_render_store_check_rows($last);

    wp_send_json_success(['html' => (string) ob_get_clean()]);
}

/** The browser rows for what the browser part found. */
function optimi_360_spin_check_browser_rows(string $view, string $full): array
{
    $p     = optimi_360_spin_check_product();
    $open  = $p !== null ? [__('Open the product page', 'optimi-360-spin'), $p[1]] : null;
    $place = [__('Choose a placement', 'optimi-360-spin'), optimi_360_spin_tab_url('placement')];
    $title = __('The 360 in a browser', 'optimi-360-spin');
    switch ($view) {
        case 'ok':
            $row = ['tone' => 'good', 'title' => $title, 'text' => __('Visible and not covered, on a desktop and on a phone.', 'optimi-360-spin'), 'button' => null];
            break;
        case 'gallery':
            $row = ['tone' => 'good', 'title' => $title, 'text' => __('In the product gallery, on a desktop and on a phone. Shoppers swipe or click to it.', 'optimi-360-spin'), 'button' => null];
            break;
        case 'covered_phone':
            $row = ['tone' => 'bad', 'title' => $title, 'text' => __('On phones another element covers the 360, such as a sticky add-to-cart bar. Choose Below the product.', 'optimi-360-spin'), 'button' => $place];
            break;
        case 'covered':
            $row = ['tone' => 'bad', 'title' => $title, 'text' => __('Another element of your theme covers the 360. Choose another placement.', 'optimi-360-spin'), 'button' => $place];
            break;
        case 'hidden':
            $row = ['tone' => 'bad', 'title' => $title, 'text' => __('The 360 is in the page, but your theme hides it. Choose Below the product, or the shortcode.', 'optimi-360-spin'), 'button' => $place];
            break;
        case 'missing':
            $row = ['tone' => 'bad', 'title' => $title, 'text' => __('Your browser got the page without the 360. Your page cache may show an older page: clear it, then check again.', 'optimi-360-spin'), 'button' => $open];
            break;
        case 'none':
            $row = ['tone' => 'warn', 'title' => $title, 'text' => __('Nothing to look at in a browser yet: no product shows a 360.', 'optimi-360-spin'), 'button' => null];
            break;
        default:
            $row = ['tone' => 'warn', 'title' => $title, 'text' => __('We couldn\'t open your product page in the check. Open it yourself and look.', 'optimi-360-spin'), 'button' => $open];
    }
    $rows = ['browser' => $row];
    if ($full === 'ok') {
        $rows['fullscreen'] = ['tone' => 'good', 'title' => __('Full screen', 'optimi-360-spin'), 'text' => __('The full screen opens and Escape closes it.', 'optimi-360-spin'), 'button' => null];
    } elseif ($full === 'failed') {
        $rows['fullscreen'] = ['tone' => 'bad', 'title' => __('Full screen', 'optimi-360-spin'),
            'text' => __('The full screen didn\'t open on your product page. Shoppers can still turn the 360 on the page. Ask a question in the Optimi Portal, and we\'ll look at your theme.', 'optimi-360-spin'),
            'button' => [__('Ask a question in the Optimi Portal', 'optimi-360-spin'), optimi_360_spin_app_url()]];
    }

    return $rows;
}

/** The guide's tick for step 6 and the store check's headline: "Checked on Oct 3, 2026. Your 360s show correctly." */
function optimi_360_spin_store_check_line(): string
{
    $c = optimi_360_spin_store_check_last();
    if ($c === null) {
        return '';
    }
    $date = optimi_360_spin_owner_date((int) $c['at']);
    $look = (int) $c['bad'] + (int) $c['warn'];
    if ($look === 0) {
        // What the check proves, no more: a failed 360 elsewhere is not "everything" (gate 0.4.2, POLISH 8).
        /* translators: %s: a date */
        return optimi_360_spin_sprintf(__('Checked on %s.', 'optimi-360-spin'), $date) . ' ' . __('Your 360s show correctly.', 'optimi-360-spin');
    }

    /* translators: 1: a date, 2: number of things to look at */
    return optimi_360_spin_sprintf(_n('Checked on %1$s. %2$s thing to look at.', 'Checked on %1$s. %2$s things to look at.', $look, 'optimi-360-spin'), $date, optimi_360_spin_number($look));
}

// -- the screen -----------------------------------------------------------------------------

/** The rows, each with its mark and word. */
function optimi_360_spin_render_store_check_rows(?array $c): void
{
    if ($c === null) {
        return;
    }
    $words = ['good' => __('Works', 'optimi-360-spin'), 'warn' => __('Look at this', 'optimi-360-spin'), 'bad' => __('Not working', 'optimi-360-spin')];
    $icons = ['good' => '&#10003;', 'warn' => '&#9679;', 'bad' => '&#10005;'];
    echo '<ul class="optimi-check-rows">';
    foreach ($c['rows'] as $id => $row) {
        $tone = in_array($row['tone'] ?? '', ['good', 'warn', 'bad'], true) ? $row['tone'] : 'warn';
        echo '<li class="optimi-check-row is-' . esc_attr($tone) . '" data-row="' . esc_attr((string) $id) . '">';
        echo '<span class="optimi-check-mark" aria-hidden="true">' . esc_html($icons[$tone]) . '</span>';
        echo '<div class="optimi-check-t"><strong>' . esc_html((string) $row['title']) . '</strong> <span class="optimi-check-word">' . esc_html($words[$tone]) . '</span>';
        echo '<p>' . esc_html((string) $row['text']) . '</p>';
        if (is_array($row['button'] ?? null)) {
            $external = !str_starts_with((string) $row['button'][1], admin_url());
            echo '<a class="button button-small" href="' . esc_url((string) $row['button'][1]) . '"' . ($external ? ' target="_blank" rel="noopener"' : '') . '>' . esc_html((string) $row['button'][0])
                . ($external ? '<span class="optimi-sr"> ' . esc_html__('(opens in a new tab)', 'optimi-360-spin') . '</span>' : '') . '</a>';
        }
        echo '</div></li>';
    }
    echo '</ul>';
}

/** The check: the button, the last result, the browser part's frame. $back: 'guide' or 'plan'. */
function optimi_360_spin_render_store_check(string $back): void
{
    $c = optimi_360_spin_store_check_last();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: the check just ran, so the browser part runs now.
    $just = !empty($_GET['checked']);
    $p    = optimi_360_spin_check_product();
    ?>
    <div class="optimi-store-check" id="optimi-store-check"
        <?php if ($just && !empty($c['pending'])) : ?>
            data-optimi-browser-check="<?php echo esc_attr($p !== null ? (string) $p[1] : ''); ?>"
            data-placement="<?php echo esc_attr(optimi_360_spin_placement()); ?>"
            data-nonce="<?php echo esc_attr(wp_create_nonce('optimi_360_spin_check_browser')); ?>"
        <?php endif; ?>>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="optimi-button-row">
            <?php wp_nonce_field('optimi_360_spin_check'); ?>
            <input type="hidden" name="action" value="optimi_360_spin_check">
            <input type="hidden" name="back" value="<?php echo esc_attr($back); ?>">
            <button type="submit" class="button<?php echo $c === null && $back === 'guide' ? ' button-primary' : ''; ?>"><?php echo esc_html($c === null ? __('Run the check', 'optimi-360-spin') : __('Check again', 'optimi-360-spin')); ?></button>
            <span class="optimi-under"><?php
                if (optimi_360_spin_settings()['key'] === '') {
                    esc_html_e('Runs on your own website and in this browser. It sends nothing to Optimi.', 'optimi-360-spin');
                } else {
                    esc_html_e('Runs on your own website and in this browser. It asks Optimi one thing: whether your license key works.', 'optimi-360-spin');
                } ?></span>
        </form>
        <?php if ($c !== null) : ?>
            <p class="optimi-under optimi-check-when" role="status"><?php echo esc_html(optimi_360_spin_store_check_line()); ?>
                <?php if ($c['by'] === 'daily') : ?> <?php esc_html_e('This was the daily check; the browser rows are from the last time you ran it yourself.', 'optimi-360-spin'); ?><?php endif; ?></p>
            <div data-optimi-check-rows><?php optimi_360_spin_render_store_check_rows($c); ?></div>
        <?php endif; ?>
    </div>
    <?php
}
