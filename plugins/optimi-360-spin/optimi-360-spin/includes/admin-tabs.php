<?php
/**
 * The frame of the plugin's page (presentation plan 2), with or without a
 * key (0.5.1: everything that runs on the store alone works without one):
 * the tab strip, the status sentence under it on every tab, a heading and
 * one purpose line per tab, and the foot of every tab (help in the Optimi
 * Portal, the Setup guide). Each tab is its own address (?tab=) and only the
 * open tab is drawn: a tab is a link, never a hidden panel. Without a key the
 * Home tab is the connect screen: the first page (where the data is
 * processed), then the onboarding screen with the packs.
 *
 *   home       Home (includes/home.php, presentation plan 5)
 *   guide      Setup guide, seven steps (includes/guide.php)
 *   products   Products: the readiness scan and bulk 360s (includes/products.php, 7)
 *   placement  Placement (includes/placement.php)
 *   look       Look (includes/look.php)
 *   settings   Settings (includes/settings.php)
 *   plan       Plan and credits (includes/settings.php)
 *
 * THE STATUS SENTENCE (2.3) has two halves: the state, and what shows on the
 * store. Colour is never the only sign: every tone has its icon and its first
 * word. "Your 360s keep showing." is said in every refused state, because
 * the frames and the viewer are on the store itself.
 */

defined('ABSPATH') || exit;

use Optimi\Optimi360Spin\Client;

const OPTIMI_360_SPIN_TABS = ['home', 'guide', 'products', 'placement', 'look', 'settings', 'plan'];

/** Older addresses: the tab names of 0.2.0. */
const OPTIMI_360_SPIN_TAB_ALIASES = ['create' => 'home', 'spins' => 'plan'];

/** The tab the address names, else Home (or the guide while it is unfinished and there is a key). */
function optimi_360_spin_home_tab(): string
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which tab to show, a word from a fixed list.
    $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash((string) $_GET['tab'])) : '';
    $tab = OPTIMI_360_SPIN_TAB_ALIASES[$tab] ?? $tab;
    if (in_array($tab, OPTIMI_360_SPIN_TABS, true)) {
        return $tab;
    }
    if (optimi_360_spin_settings()['key'] === '') {
        return 'home';   // without a key the first thing seen is the connect screen (0.5.1)
    }

    // The first screen after connecting is the guide until it is over (presentation plan 4.0, 0 rule 3).
    return optimi_360_spin_guide_over() ? 'home' : 'guide';
}

/** The address of one tab, with extra query arguments. */
function optimi_360_spin_tab_url(string $tab, array $args = []): string
{
    return add_query_arg(array_merge(['page' => OPTIMI_360_SPIN_PAGE, 'tab' => $tab], $args), admin_url('admin.php'));
}

function optimi_360_spin_tab_labels(): array
{
    return [
        'home'      => __('Home', 'optimi-360-spin'),
        'guide'     => __('Setup guide', 'optimi-360-spin'),
        'products'  => __('Products', 'optimi-360-spin'),
        'placement' => __('Placement', 'optimi-360-spin'),
        'look'      => __('Look', 'optimi-360-spin'),
        'settings'  => __('Settings', 'optimi-360-spin'),
        'plan'      => __('Plan and credits', 'optimi-360-spin'),
    ];
}

/** The one line under a tab's heading: what the screen is for (how-to-build 13.2 point 8). */
function optimi_360_spin_tab_purpose(string $tab): string
{
    $purpose = [
        'home'      => __('Whether it works, and what is waiting for you.', 'optimi-360-spin'),
        'guide'     => __('Seven steps, each ending in something you see working. The tab stays while you set up and for seven days after.', 'optimi-360-spin'),
        'products'  => __('Which products can get a 360, and which have one.', 'optimi-360-spin'),
        'placement' => __('Where the 360 shows on your product page.', 'optimi-360-spin'),
        'look'      => __('Make the 360 look like your store.', 'optimi-360-spin'),
        'settings'  => __('The few things you decide yourself. Everything here works on your own website and is free on every plan.', 'optimi-360-spin'),
        'plan'      => __('What you have, how many credits are left, and whether your license key works.', 'optimi-360-spin'),
    ];

    return $purpose[$tab] ?? '';
}

/** The tab strip: WordPress's nav-tab look, one row that scrolls on a phone. The guide leaves seven days after it is over. */
function optimi_360_spin_render_tabs(string $current, array $counts): void
{
    $guide = $current === 'guide' || optimi_360_spin_guide_tab_shown();
    $badge = $counts['wait'] + $counts['failed'];
    ?>
    <nav class="nav-tab-wrapper optimi-tabs" aria-label="<?php esc_attr_e('Optimi 360 Spin', 'optimi-360-spin'); ?>">
        <?php foreach (optimi_360_spin_tab_labels() as $tab => $label) :
            if ($tab === 'guide' && !$guide) {
                continue;
            } ?>
            <a class="nav-tab<?php echo $tab === $current ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url(optimi_360_spin_tab_url($tab)); ?>"<?php echo $tab === $current ? ' aria-current="page"' : ''; ?>><?php
                echo esc_html($label);
                if ($tab === 'products' && $badge > 0) {
                    echo ' <span class="optimi-count">' . esc_html(optimi_360_spin_number($badge)) . '</span>';
                }
                if ($tab === 'guide' && !optimi_360_spin_guide_over()) {
                    [$done, $all] = optimi_360_spin_guide_progress();
                    /* translators: 1: steps done, 2: all steps */
                    echo ' <span class="optimi-count">' . esc_html(sprintf(__('%1$s/%2$s', 'optimi-360-spin'), optimi_360_spin_number($done), optimi_360_spin_number($all))) . '</span>';
                } ?></a>
        <?php endforeach; ?>
    </nav>
    <?php
}

/** A tab's heading and its purpose line. */
function optimi_360_spin_render_tab_head(string $tab): void
{
    $labels = optimi_360_spin_tab_labels();
    ?>
    <div class="optimi-tab-head">
        <h2><?php echo esc_html($labels[$tab] ?? ''); ?></h2>
        <p class="optimi-under"><?php echo esc_html(optimi_360_spin_tab_purpose($tab)); ?></p>
    </div>
    <?php
}

/** The foot of every tab (presentation plan 2.2): help is a question in the Optimi Portal, and the guide is one link away. */
function optimi_360_spin_render_tab_foot(string $tab): void
{
    $portal = optimi_360_spin_app_url();
    ?>
    <p class="optimi-foot">
        <a href="<?php echo esc_url($portal); ?>" target="_blank" rel="noopener"><?php esc_html_e('Ask a question in the Optimi Portal', 'optimi-360-spin'); ?><span class="optimi-sr"> <?php esc_html_e('(opens in a new tab)', 'optimi-360-spin'); ?></span></a>
        <?php if ($tab !== 'guide') : ?>
            <span aria-hidden="true">·</span>
            <a href="<?php echo esc_url(optimi_360_spin_tab_url('guide')); ?>"><?php esc_html_e('Setup guide', 'optimi-360-spin'); ?></a>
        <?php endif; ?>
    </p>
    <?php
}

/** The page: the tabs, the status sentence, the open tab, its foot. Without a key Home is the connect screen. */
function optimi_360_spin_render_home(array $state, string $done, array $settings): void
{
    $tab    = optimi_360_spin_home_tab();
    if (in_array($tab, ['home', 'guide', 'products'], true)) {
        optimi_360_spin_scan_rules();   // after this request's connection check: new limits are known by now
        if (get_option(OPTIMI_360_SPIN_SCAN_TODO_OPTION) === '1') {
            optimi_360_spin_scan_batch_run();   // products without a verdict: 50 now, the rest in the background (local, nothing sent)
        }
    }
    $counts = optimi_360_spin_counts();
    optimi_360_spin_render_tabs($tab, $counts);
    optimi_360_spin_render_strip($state, $counts, $done);
    echo '<div class="optimi-tab optimi-tab-' . esc_attr($tab) . '">';
    switch ($tab) {
        case 'guide':
            optimi_360_spin_render_guide();
            break;
        case 'products':
            optimi_360_spin_render_tab_head('products');
            optimi_360_spin_render_products_tab();
            break;
        case 'placement':
            optimi_360_spin_render_tab_head('placement');
            optimi_360_spin_render_placement('placement');
            break;
        case 'look':
            optimi_360_spin_render_tab_head('look');
            optimi_360_spin_render_look('look');
            break;
        case 'settings':
            optimi_360_spin_render_tab_head('settings');
            optimi_360_spin_render_settings_section($settings);
            break;
        case 'plan':
            optimi_360_spin_render_tab_head('plan');
            optimi_360_spin_render_plan($state, $done === 'check');
            break;
        default:
            if ($settings['key'] === '') {
                // The connect screen (0.5.1): the first page until EU or Global is chosen - its press is the
                // consent, nothing before it asks Optimi anything - then the screen with the packs and the signup.
                if (optimi_360_spin_data_page_due()) {
                    optimi_360_spin_render_data_page();
                } else {
                    optimi_360_spin_render_onboarding();
                }
                break;
            }
            optimi_360_spin_render_tab_head('home');
            optimi_360_spin_render_home_tab($counts);
    }
    optimi_360_spin_render_tab_foot($tab);
    echo '</div>';
}

// -- the status sentence -------------------------------------------------------------------

/**
 * The status sentence of 2.3, as data: tone (good | busy | warn | bad | none),
 * html (escaped; it may hold a link), and the one action [label, url] or null.
 * What needs the owner comes first; "works" only when nothing is missing
 * (how-to-build 13.2 point 4).
 */
function optimi_360_spin_status(array $state, array $counts): array
{
    $keep = __('Your 360s keep showing.', 'optimi-360-spin');
    if ($state['state'] !== Client::STATE_CONNECTED) {
        $code = $state['code'];
        $text = ($state['state'] === Client::STATE_ALLOWANCE_USED ? '' : optimi_360_spin_state_label((string) $state['state'], $code) . '. ')   // "Out of spins. You are out of spins." said once
            . optimi_360_spin_state_explanation((string) $state['state'], $code, $state['site']);
        if ($state['state'] === Client::STATE_TRY_AGAIN_LATER && (int) $state['paused_until'] > time()) {
            /* translators: %s: a time of day */
            $text .= ' ' . sprintf(__('The plugin tries again at %s.', 'optimi-360-spin'), wp_date(get_option('time_format') ?: 'H:i', (int) $state['paused_until']));
        }
        if (is_string($state['message']) && $state['message'] !== '' && !in_array($code, ['key_site_mismatch', 'service_suspended', 'service_ended'], true)) {
            $text .= ' ' . $state['message'];
        }
        $waiting = count(optimi_360_spin_queue_ids('credits'));
        if ($state['state'] === Client::STATE_ALLOWANCE_USED && $waiting > 0) {
            /* translators: %s: number of products waiting for credits */
            $text .= ' ' . sprintf(_n('%s product waits. Buy credits and it continues by itself.', '%s products wait. Buy credits and they continue by themselves.', $waiting, 'optimi-360-spin'), optimi_360_spin_number($waiting));
        }
        $bad = in_array($state['state'], [Client::STATE_KEY_REFUSED, Client::STATE_UPDATE_MODULE], true) || $code === 'service_suspended' || $code === 'service_ended';
        $action = null;
        if ($state['state'] === Client::STATE_ALLOWANCE_USED) {
            $action = [__('Plan and credits', 'optimi-360-spin'), optimi_360_spin_tab_url('plan')];
        } elseif ($state['state'] === Client::STATE_KEY_REFUSED) {
            $action = [__('Check connection', 'optimi-360-spin'), optimi_360_spin_tab_url('plan') . '#optimi-connection'];
        } elseif ($state['state'] === Client::STATE_UPDATE_MODULE) {
            $action = [__('Go to Plugins', 'optimi-360-spin'), admin_url('plugins.php')];
        } elseif ($state['state'] === 'not_connected') {
            // No key (0.5.1): the 360s already on the store keep showing, and Connect leads to the Home tab.
            if ($counts['live'] > 0) {
                $text .= ' ' . $keep;
            }
            $action = optimi_360_spin_home_tab() === 'home' ? null : [__('Connect', 'optimi-360-spin'), optimi_360_spin_tab_url('home')];
        }

        return ['tone' => $bad ? 'bad' : 'warn', 'html' => esc_html($text), 'action' => $action];
    }

    $open = 0;
    foreach (array_keys(optimi_360_spin_open_jobs()) as $productId) {
        $job = optimi_360_spin_job((int) $productId);
        if ($job !== null && $job['kind'] !== 'label') {
            $open++;
        }
    }
    $attention = optimi_360_spin_strip_attention($counts);
    $placed    = optimi_360_spin_placement() !== '';
    $check     = optimi_360_spin_store_check_last();
    $notWorking = is_array($check) ? (int) ($check['bad'] ?? 0) : 0;

    $batch = optimi_360_spin_batch();
    if ($batch !== null && $batch['done_at'] === 0) {
        $c    = optimi_360_spin_batch_counts($batch);
        $pace = optimi_360_spin_batch_pace($c);
        /* translators: 1: 360s ready, 2: 360s in the batch */
        $text = sprintf(__('Making 360s. %1$s of %2$s ready.', 'optimi-360-spin'), optimi_360_spin_number($c['made']), optimi_360_spin_number($c['total'] - $c['skipped']))
            . ($pace !== '' ? ' ' . $pace : '') . ' ' . __('You can leave this page.', 'optimi-360-spin');
        if ($c['credits'] > 0 && $c['open'] + $c['line'] === 0) {
            /* translators: %s: number of products */
            $text = sprintf(_n('%s product waits for credits.', '%s products wait for credits.', $c['credits'], 'optimi-360-spin'), optimi_360_spin_number($c['credits'])) . ' ' . __('Your 360s keep showing.', 'optimi-360-spin');
            return ['tone' => 'warn', 'html' => esc_html($text), 'action' => [__('Products', 'optimi-360-spin'), optimi_360_spin_tab_url('products')]];
        }

        return ['tone' => 'busy', 'html' => esc_html($text) . ($attention !== [] ? ' · ' . implode(' · ', $attention) : ''), 'action' => null];
    }
    if ($open > 0) {
        $text = $open === 1
            ? __('Making 360s. One is being made right now. You can leave this page; it continues by itself.', 'optimi-360-spin')
            /* translators: %s: number of 360s, 2 or more */
            : sprintf(_n('Making 360s. %s is being made right now. You can leave this page; it continues by itself.', 'Making 360s. %s are being made right now. You can leave this page; it continues by itself.', $open, 'optimi-360-spin'), optimi_360_spin_number($open));

        return ['tone' => 'busy', 'html' => esc_html($text) . ($attention !== [] ? ' · ' . implode(' · ', $attention) : ''), 'action' => null];
    }
    if ($attention !== []) {
        return ['tone' => 'warn', 'html' => implode(' · ', $attention), 'action' => null];
    }
    if ($counts['live'] > 0 && !$placed) {
        return ['tone' => 'warn', 'html' => esc_html__('Almost. Your 360 is ready but not placed yet. Choose where it shows.', 'optimi-360-spin'),
            'action' => [__('Choose a placement', 'optimi-360-spin'), optimi_360_spin_tab_url('placement')]];
    }
    if ($notWorking > 0) {
        /* translators: %s: number of rows of the store check that say Not working */
        return ['tone' => 'warn', 'html' => esc_html(sprintf(_n('The store check found %s thing that doesn\'t work.', 'The store check found %s things that don\'t work.', $notWorking, 'optimi-360-spin'), optimi_360_spin_number($notWorking))),
            'action' => [__('See the store check', 'optimi-360-spin'), optimi_360_spin_tab_url('guide', ['step' => 'check'])]];
    }
    if ($counts['live'] > 0) {
        $works = __('Optimi 360 Spin works.', 'optimi-360-spin');
        /* translators: %s: number of products whose 360 shows on the store */
        $turns = sprintf(_n('%s product turns on your store.', '%s products turn on your store.', $counts['live'], 'optimi-360-spin'), optimi_360_spin_number($counts['live']));
        $text  = $works . ' ' . $turns;

        return ['tone' => 'good', 'html' => esc_html($text), 'action' => null];
    }

    return ['tone' => 'none', 'html' => esc_html__('Connected. No 360 shows on your store yet.', 'optimi-360-spin'),
        'action' => [__('Create your first 360', 'optimi-360-spin'), optimi_360_spin_tab_url('guide', ['step' => 'spin'])]];
}

/**
 * What needs the owner, for the sentence: escaped sentences, each with a link
 * to where it is. A failed extra take on a product whose 360 is live is said
 * as that, never as "a failed 360": the store still shows a good one.
 */
function optimi_360_spin_strip_attention(array $counts): array
{
    $out  = [];
    $link = static function (array $ids, string $filter): string {
        $url = count($ids) === 1
            ? get_edit_post_link($ids[0], 'raw')
            : add_query_arg(['post_type' => 'product', 'optimi_360_spin' => $filter], admin_url('edit.php'));
        $words = count($ids) === 1 ? __('Open it', 'optimi-360-spin') : __('See them', 'optimi-360-spin');

        return is_string($url) && $url !== '' ? ' <a href="' . esc_url($url) . '">' . esc_html($words) . '</a>' : '';
    };
    if ($counts['wait'] > 0) {
        $ids   = optimi_360_spin_products_by('wait', 2);
        /* translators: %s: number of products */
        $out[] = esc_html(sprintf(_n('%s product waits for you.', '%s products wait for you.', $counts['wait'], 'optimi-360-spin'), optimi_360_spin_number($counts['wait'])))
            . $link($counts['wait'] === 1 ? $ids : [0, 0], 'wait');
    }
    if ($counts['failed'] > 0) {
        $live = [];
        $dead = [];
        foreach (optimi_360_spin_products_by('failed', min(50, $counts['failed'])) as $id) {
            if (optimi_360_spin_standing($id)['state'] === 'live') {
                $live[] = $id;
            } else {
                $dead[] = $id;
            }
        }
        $more = max(0, $counts['failed'] - count($live) - count($dead));
        if ($dead !== [] || $more > 0) {
            $n     = count($dead) + $more;
            /* translators: %s: number of products */
            $out[] = esc_html(sprintf(_n('%s product has a failed 360. No credit was used.', '%s products have a failed 360. No credit was used.', $n, 'optimi-360-spin'), optimi_360_spin_number($n)))
                . $link($n === 1 ? $dead : [0, 0], 'failed');
        }
        if ($live !== []) {
            /* translators: %s: number of extra takes, on products whose 360 stays live */
            $out[] = esc_html(sprintf(_n('%s extra take failed. Your store keeps showing the current 360.', '%s extra takes failed. Your store keeps showing the current 360s.', count($live), 'optimi-360-spin'), optimi_360_spin_number(count($live))))
                . $link(count($live) === 1 ? $live : [0, 0], 'failed');
        }
    }

    return $out;
}

/** The sentence under the tabs, on every tab: an icon and a first word, the tone colour, its one button; Save now when the store's cron is late. */
function optimi_360_spin_render_strip(array $state, array $counts, string $done = ''): void
{
    $s       = optimi_360_spin_status($state, $counts);
    $icons   = ['good' => '&#10003;', 'busy' => '&#9679;', 'warn' => '&#9679;', 'bad' => '&#10005;', 'none' => '&#9675;'];
    $open    = optimi_360_spin_open_jobs();
    $lastRun = (int) get_option('optimi_360_spin_poll_at', 0);
    ?>
    <div class="optimi-strip optimi-tone-<?php echo esc_attr($s['tone']); ?>">
        <div class="optimi-strip-says" role="status">
            <p class="optimi-strip-text"><span class="optimi-status-icon is-<?php echo esc_attr($s['tone']); ?>" aria-hidden="true"><?php echo esc_html($icons[$s['tone']]); ?></span><span><?php echo wp_kses($s['html'], ['a' => ['href' => []]]); ?></span></p>
            <?php if ($open !== [] && $lastRun > 0 && time() - $lastRun > 900) : ?>
                <p class="optimi-strip-more"><?php
                    /* translators: %s: a date and time */
                    echo esc_html(optimi_360_spin_sprintf(__('Your website last saved finished 360s at %s. The next ones are saved when someone opens your store or wp-admin, or when you press Save now.', 'optimi-360-spin'), optimi_360_spin_owner_date($lastRun, true))); ?></p>
            <?php endif; ?>
        </div>
        <?php if (is_array($s['action'])) : ?>
            <a class="button" href="<?php echo esc_url($s['action'][1]); ?>"><?php echo esc_html($s['action'][0]); ?></a>
        <?php endif; ?>
        <?php if ($open !== []) : ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('optimi_360_spin_action'); ?>
                <input type="hidden" name="action" value="optimi_360_spin_action">
                <input type="hidden" name="back" value="<?php echo esc_attr(optimi_360_spin_home_tab()); ?>">
                <button type="submit" class="button" name="do" value="poll"><?php esc_html_e('Save now', 'optimi-360-spin'); ?></button>
            </form>
        <?php endif; ?>
    </div>
    <?php
}
