<?php
/**
 * Tam Rank™ — the Kansen & Signalen section.
 *
 * The dashboard's second list. The first one, Je SEO-taken, is the queue: what
 * to fix, in what order, at what cost, with a checkbox on every row. This one
 * is the radar: what moved in Google and among your visitors, with a number
 * and a window on every row and never a checkbox. The test that decides which
 * list something belongs to is in the spec: can the plugin name the fix per
 * page without the user looking? Yes is a task, no is a signal.
 *
 * The observation painted here comes out of payload.card, through
 * TamRank_Signal_Card, escaped on the way out. This class never opens
 * payload.detail and holds no arithmetic of its own — no window, no lag, no
 * CTR curve — because the free plugin has no consumer for any of that.
 * Optional read-only task links are supplied separately by an add-on and
 * constrained to local dashboard anchors; they never alter the stored card.
 *
 * @package TamRank
 * @since 1.3.10
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Signals_Section
{
    /** Cards on the board at once (spec §5.3). */
    const MAX_CARDS = 3;

    /** Days of Search Console history before two 28-day windows plus the lag fit. */
    const HISTORY_DAYS = 35;

    /** Option stamped the moment Search Console is connected. */
    const CONNECTED_AT_OPTION = 'tam_rank_gsc_connected_at';

    /**
     * Wire the section: the AJAX endpoint and the connect stamp.
     *
     * The stamp rides on core's own option hooks, so the GSC connector needs no
     * edit and nothing fires unless a connection genuinely changes.
     *
     * @return void
     */
    public static function init()
    {
        add_action('wp_ajax_tam_rank_signal_dismiss', array(__CLASS__, 'ajax_dismiss'));
        add_action('add_option_tam_rank_gsc_connected', array(__CLASS__, 'stamp_connected'), 10, 2);
        add_action('update_option_tam_rank_gsc_connected', array(__CLASS__, 'stamp_connected_update'), 10, 2);
    }

    /**
     * Remember when Search Console was connected, so the "not enough history
     * yet" state can say how many days are left instead of guessing.
     *
     * @param string $option Option name.
     * @param mixed  $value  Stored value.
     * @return void
     */
    public static function stamp_connected($option, $value)
    {
        if ($value && !get_option(self::CONNECTED_AT_OPTION, '')) {
            update_option(self::CONNECTED_AT_OPTION, current_time('mysql'), false);
        }
    }

    /**
     * update_option_* passes (old, new); route it to the same stamp.
     *
     * @param mixed $old Previous value.
     * @param mixed $new New value.
     * @return void
     */
    public static function stamp_connected_update($old, $new)
    {
        if (!$old && $new) {
            update_option(self::CONNECTED_AT_OPTION, current_time('mysql'), false);
        }
    }

    /**
     * The cards this render will paint, already normalised and capped.
     *
     * Rules, in this order (spec §5.3):
     *   - dismissed and tasked never appear (the store already filters them);
     *   - only types with a registered detector appear: a row an add-on left
     *     behind after it stopped registering stays in the table, off the board;
     *   - a payload the card contract rejects is skipped, not half-painted;
     *   - at most one card per type;
     *   - score descending;
     *   - on a free install, at least one genuine free card if one exists.
     *
     * @param string[]|null $types Registered types, when the caller already has them;
     *                             null reads them from the registry.
     * @return array[] Rows of array{id:int,type:string,tier:string,card:array}.
     */
    public static function get_cards($types = null)
    {
        if (null === $types) {
            $types = self::registered_types();
        }

        $rows  = TamRank_Signal_Store::get_open(40, $types);
        $cards = array();
        $types = array();

        foreach ($rows as $row) {
            if (!apply_filters('tamrank_signal_card_visible', true, $row)) continue;
            $type = (string) $row['type'];

            if (isset($types[$type])) {
                continue;
            }

            // Add-ons may attach a read-only destination using the stored ID.
            // The card contract still validates the result; FREE does not open detail.
            $payload = apply_filters('tamrank_signal_display_payload', $row['payload'], $row);
            $card = TamRank_Signal_Card::normalise($payload);
            if (null === $card) {
                continue;
            }

            $types[$type] = true;
            $cards[]      = array(
                'id'   => (int) $row['id'],
                'type' => $type,
                'tier' => (string) $row['tier'],
                'card' => $card,
            );
        }

        if (count($cards) <= self::MAX_CARDS) {
            return $cards;
        }

        $kept = array_slice($cards, 0, self::MAX_CARDS);

        // On a free install the board must never be all add-on rows while a
        // genuine free card sits just below the cut.
        $is_pro = function_exists('tam_rank_license_active') && tam_rank_license_active();

        if (!$is_pro) {
            $has_free = false;
            foreach ($kept as $row) {
                if ('free' === $row['tier']) {
                    $has_free = true;
                    break;
                }
            }

            if (!$has_free) {
                foreach ($cards as $row) {
                    if ('free' === $row['tier']) {
                        array_pop($kept);
                        $kept[] = $row;
                        break;
                    }
                }
            }
        }

        return $kept;
    }

    /**
     * Render the section.
     *
     * @return void
     */
    public static function render()
    {
        if (!tam_rank_signals_enabled()) {
            return;
        }

        // One registry read per render, shared by the cards and the count, so
        // the "View all N" label never counts rows the board will not show.
        $types = self::registered_types();
        $cards = self::get_cards($types);
        $total = TamRank_Signal_Store::count_open($types);
        ?>
        <div class="tam-section tam-ks-section">
            <div class="tam-ks-head-row">
                <div class="tam-ks-head">
                    <h3><?php tamrank_e('signals_section_title', 'Opportunities & signals'); ?></h3>
                    <p class="tam-ks-subtitle"><?php tamrank_e('signals_section_subtitle', 'What is moving in Google and among your visitors.'); ?></p>
                </div>
                <a class="tam-ks-all" href="<?php echo esc_url(self::all_insights_url()); ?>">
                    <?php
                    echo esc_html(
                        apply_filters('tamrank_signals_all_label', $total > count($cards) && $total > 1
                            ? sprintf(tamrank__('signals_view_all_n', 'View all %d insights'), $total)
                            : tamrank__('signals_view_all', 'View all insights'))
                    );
                    ?> &rarr;
                </a>
            </div>

            <?php
            if (!empty($cards)) {
                self::render_board($cards);
            } else {
                self::render_empty_state();
            }
            ?>
        </div>
        <?php
    }

    /**
     * The board: one row per card, the highest score carrying the filled
     * button and the rest a quiet link.
     *
     * @param array[] $cards Rows from get_cards().
     * @return void
     */
    private static function render_board(array $cards)
    {
        $nonce = wp_create_nonce('tam_rank_signals');
        ?>
        <div class="tam-ks-board">
            <?php foreach ($cards as $index => $row):
                $card = $row['card'];
                // Renderer hook, not payload HTML. FREE never reads detail; the output is
                // passed through wp_kses_post() where it is echoed below.
                ob_start();
                do_action('tamrank_signal_card_details', $row);
                $details = trim(ob_get_clean());
                $details_id = 'tam-signal-details-' . (int) $row['id'];
                ?>
                <div class="tam-ks-row" data-signal-id="<?php echo esc_attr($row['id']); ?>">
                    <div class="tam-ks-tile tam-ks-tile--<?php echo esc_attr($card['tone']); ?>">
                        <?php echo wp_kses(TamRank_Signal_Card::icon_svg($card['icon']), tam_rank_kses_svg()); ?>
                    </div>

                    <div class="tam-ks-main">
                        <?php if ($card['label'] !== '' || $card['source'] !== ''): ?>
                        <div class="tam-ks-meta">
                            <?php if ($card['label'] !== ''): ?>
                                <span class="tam-ks-tag tam-ks-tag--<?php echo esc_attr($card['tone']); ?>"><?php echo esc_html($card['label']); ?></span>
                            <?php endif; ?>
                            <?php if ($card['source'] !== ''): ?>
                                <span class="tam-ks-source"><?php echo esc_html($card['source']); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <h4 class="tam-ks-title<?php echo $details !== '' ? ' tam-ks-title--disclosure' : ''; ?>">
                            <?php if ($details !== ''): ?>
                                <button type="button" class="tam-ks-details-toggle" data-signal-details aria-expanded="false" aria-controls="<?php echo esc_attr($details_id); ?>">
                                    <span><?php echo esc_html($card['headline']); ?></span>
                                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
                                </button>
                            <?php else: ?>
                                <?php echo esc_html($card['headline']); ?>
                            <?php endif; ?>
                        </h4>

                        <?php if ($card['explain'] !== ''): ?>
                            <p class="tam-ks-explain"><?php echo esc_html($card['explain']); ?></p>
                        <?php endif; ?>

                        <?php self::render_task_links($row); ?>

                        <div class="tam-ks-quiet">
                            <?php do_action('tamrank_signal_card_actions', $row); ?>
                            <button type="button" class="tam-ks-quiet-btn" data-signal-dismiss="<?php echo esc_attr($row['id']); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
                                <?php tamrank_e('signals_dismiss', 'Not relevant'); ?>
                            </button>
                        </div>
                    </div>

                    <?php if (!empty($card['evidence'])): ?>
                    <div class="tam-ks-stats">
                        <?php foreach ($card['evidence'] as $item): ?>
                            <div class="tam-ks-stat">
                                <span class="tam-ks-stat-label"><?php echo esc_html($item['label']); ?></span>
                                <strong class="tam-ks-stat-value tam-ks-stat-value--<?php echo esc_attr($item['tone']); ?>"><?php echo esc_html($item['value']); ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <div class="tam-ks-stats"></div>
                    <?php endif; ?>

                    <div class="tam-ks-action">
                        <?php if (!empty($card['cta']) && self::cta_target_exists($card['cta']['url'])): ?>
                            <a class="<?php echo 0 === $index ? 'tam-ks-btn' : 'tam-ks-link'; ?>" href="<?php echo esc_url($card['cta']['url']); ?>">
                                <?php echo esc_html($card['cta']['label']); ?> &rarr;
                            </a>
                        <?php endif; ?>
                    </div>
                    <?php if ($details !== ''): ?>
                        <div class="tam-ks-details" id="<?php echo esc_attr($details_id); ?>" hidden>
                            <?php
                            // The details hook renders visitor-driven data (404 paths). Its callback
                            // escapes them, but this is where the HTML leaves FREE, so it is filtered
                            // here as well: post-level tags pass, scripts and event handlers do not.
                            echo wp_kses_post($details);
                            ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <p class="tam-ks-footnote"><?php echo esc_html(self::footnote()); ?></p>
        <?php

        // shown_count counts what the user was actually shown, so it is bumped
        // here and only here — never from an MCP read or an API consumer.
        TamRank_Signal_Store::mark_shown(wp_list_pluck($cards, 'id'));
    }

    /**
     * The signal types the board may show: the keys of the registered detectors.
     *
     * A type whose detector is gone (PRO deactivated, or no longer registering
     * for lack of a licence or Search Console) keeps its rows, so they return
     * the moment the detector does; they just do not reach the board meanwhile.
     *
     * @return string[]|null Null when there is no registry to ask (no filtering).
     */
    private static function registered_types()
    {
        if (!class_exists('TamRank_Signal_Registry') || !method_exists('TamRank_Signal_Registry', 'detectors')) {
            return null;
        }

        return array_map('strval', array_keys(TamRank_Signal_Registry::detectors()));
    }

    /**
     * Does the screen a card button points at exist in this install?
     *
     * Only admin.php?page=<slug> is checked; every other admin URL is left as
     * it is. A plugin screen exists when its hook name is in core's
     * $_registered_pages, which add_menu_page()/add_submenu_page() fill during
     * admin_menu and only for screens the current user may open. That is the
     * same list core consults before answering "Sorry, you are not allowed to
     * access this page." Outside a request that ran admin_menu (WP-CLI, cron,
     * AJAX, REST) the list is empty and the answer is no: without proof that
     * the screen exists, the button is left off rather than risk a dead link.
     *
     * @param string $url Button URL, already through TamRank_Signal_Card.
     * @return bool
     */
    private static function cta_target_exists($url)
    {
        $admin_php = admin_url('admin.php');
        if (strpos($url, $admin_php) !== 0) {
            return true;
        }

        $rest = substr($url, strlen($admin_php));
        if ($rest === '' || $rest[0] !== '?') {
            return true;
        }

        $query = (string) wp_parse_url($url, PHP_URL_QUERY);
        parse_str($query, $args);
        if (!isset($args['page']) || !is_string($args['page']) || $args['page'] === '') {
            return true;
        }

        global $_registered_pages;
        if (empty($_registered_pages) || !is_array($_registered_pages)) {
            return false;
        }

        // Hook names are "<parent type>_page_<slug>", the slug as admin.php
        // reads it from the request (plugin_basename, .php stripped).
        $suffix = '_page_' . preg_replace('!\.php!', '', plugin_basename($args['page']));
        foreach (array_keys($_registered_pages) as $hookname) {
            $hookname = (string) $hookname;
            if (strlen($hookname) > strlen($suffix) && substr($hookname, -strlen($suffix)) === $suffix) {
                return true;
            }
        }

        return false;
    }

    /** Optional read-only links; separate from the stored card contract. */
    private static function render_task_links(array $row)
    {
        $related = apply_filters('tamrank_signal_task_links', array(), $row);
        if (!is_array($related) || empty($related['links']) || !is_array($related['links'])) return;
        $links = array();
        foreach ($related['links'] as $link) {
            if (!is_array($link) || !is_string($link['group'] ?? null)
                || !preg_match('/^[a-z0-9_]+$/D', $link['group'])
                || !is_string($link['label'] ?? null) || $link['label'] === '') continue;
            $links[] = $link;
        }
        if (!$links) return;
        ?>
        <div class="tam-ks-related">
            <?php if (is_string($related['note'] ?? null)): ?>
                <p><?php echo esc_html($related['note']); ?></p>
            <?php endif; ?>
            <?php foreach ($links as $link): ?>
                <a data-related-task href="#tam-task-<?php echo esc_attr($link['group']); ?>"><?php echo esc_html($link['label']); ?> &rarr;</a>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /**
     * Which empty state applies, and paint it.
     *
     * Nothing open is the quiet one-liner. The Search Console cards (not
     * connected, too little history) only apply when a detector beyond the
     * free 404 one is registered; the baseline card covers the first run.
     * None of them is an upsell.
     *
     * @return void
     */
    private static function render_empty_state()
    {
        // The two Search Console states only exist once a detector joins the
        // free one through the tamrank_signal_detectors filter (PRO S2, or a
        // site's own). FREE on its own has exactly one detector, the 404
        // delta, and does no Search Console arithmetic: a card that waits for
        // Search Console history there promises a comparison FREE never
        // makes. So FREE alone goes straight to the baseline card or the quiet
        // line, whatever the connection status (spec-v2 5.5, Sam 18 Sep 2026:
        // "alleen de 404"). The Search Console block right below has its own
        // connect card. stamp_connected() keeps stamping, so the history
        // count is right the moment a detector does join.
        if (class_exists('TamRank_Signal_Registry') && TamRank_Signal_Registry::has_added_detectors()) {
            if (self::render_search_console_state()) {
                return;
            }
        }

        // Nothing open, but that can mean two different things and the
        // difference is exactly what confused the first reader: a dashboard
        // showing "9 new 404s" next to "No new signals". Every detector compares
        // one daily run with the one before it, so the very first run only sets
        // the baseline and has nothing to compare against yet. Say so, instead
        // of a reassuring sentence that reads as a contradiction.
        if (0 === self::completed_scans()) {
            self::render_wait_card(
                'clock',
                tamrank__('signals_empty_baseline_title', 'The first run is setting the baseline'),
                tamrank__('signals_empty_baseline_body', 'Signals are the difference between two daily runs. The first run has nothing to compare against yet, so the first cards appear after the next one.'),
                null
            );
            return;
        }

        ?>
        <p class="tam-ks-empty">
            <?php tamrank_e('signals_empty_none', 'No new signals need your attention right now.'); ?>
            <?php tamrank_e('signals_empty_none_baseline', 'TamRank compares each daily run with the previous one; anything new shows up here.'); ?>
            <a href="<?php echo esc_url(self::admin_link('audit')); ?>"><?php tamrank_e('signals_empty_none_link', 'Open the audit'); ?> &rarr;</a>
        </p>
        <?php
    }

    /**
     * The two empty states that depend on Search Console: not connected, and
     * connected for fewer than HISTORY_DAYS days. Only reached when a detector
     * beyond the free one is registered.
     *
     * @return bool True when a card was rendered.
     */
    private static function render_search_console_state()
    {
        $connected = class_exists('TamRank_GSC_Connector')
            && TamRank_GSC_Connector::is_connected()
            && !empty(TamRank_GSC_Connector::get_property());

        if (!$connected) {
            // The Search Console block right below this one already offers a
            // connect card, unless the user dismissed it. Two green buttons
            // saying the same thing is one too many, so the radar drops its
            // button and keeps only the sentence that explains the emptiness.
            $cta = get_user_meta(get_current_user_id(), 'tam_rank_gsc_connect_dismissed', true)
                ? array(
                    'label' => tamrank__('signals_empty_connect_cta', 'Connect Search Console'),
                    'url'   => self::admin_link('settings', array('tab' => 'integrations')),
                )
                : null;

            self::render_wait_card(
                'link',
                tamrank__('signals_empty_connect_title', 'Search Console is not connected yet'),
                tamrank__('signals_empty_connect_body', 'Signals come from your search traffic. Connect Search Console to see what is moving.'),
                $cta
            );
            return true;
        }

        $days = self::history_days();

        if (null !== $days && $days < self::HISTORY_DAYS) {
            self::render_wait_card(
                'clock',
                tamrank__('signals_empty_history_title', 'Not enough Search Console history yet'),
                sprintf(
                    tamrank__('signals_empty_history_body', 'Search Console has been connected for %1$d of the %2$d days the first comparison needs. %3$d days to go.'),
                    $days,
                    self::HISTORY_DAYS,
                    self::HISTORY_DAYS - $days
                ),
                null
            );
            return true;
        }

        return false;
    }

    /**
     * How many daily signal runs have finished.
     *
     * TamRank_Signal_Registry writes the moment of the last run and nothing
     * else, so this is 0 or 1-or-more and not an exact count -- which is all
     * the empty state needs: "has anything ever been compared against?".
     *
     * @return int
     */
    private static function completed_scans()
    {
        if (!class_exists('TamRank_Signal_Registry')) {
            return 0;
        }
        $last = get_option(TamRank_Signal_Registry::LAST_SCAN_OPTION, '');
        return (is_string($last) && '' !== $last) ? 1 : 0;
    }

    /**
     * Admin link through the dashboard's URL builder.
     *
     * The section sits on the dashboard and its links have to land where the
     * dashboard tasks land -- on a tab, not on the top of a page. Guarded, so
     * the section still renders if it is ever loaded without the dashboard.
     *
     * @param string $kind Kind understood by TamRank_Dashboard::task_url().
     * @param array  $args Kind arguments.
     * @return string
     */
    private static function admin_link($kind, $args = array())
    {
        if (class_exists('TamRank_Dashboard')) {
            return TamRank_Dashboard::task_url($kind, $args);
        }
        return admin_url('admin.php?page=tam-rank-dashboard');
    }

    /**
     * One functional card for the two waiting states.
     *
     * @param string     $icon  Whitelisted icon key.
     * @param string     $title Heading.
     * @param string     $body  Explanation.
     * @param array|null $cta   Optional array{label:string,url:string}.
     * @return void
     */
    private static function render_wait_card($icon, $title, $body, $cta)
    {
        ?>
        <div class="tam-ks-wait">
            <div class="tam-ks-tile"><?php echo wp_kses(TamRank_Signal_Card::icon_svg($icon), tam_rank_kses_svg()); ?></div>
            <div class="tam-ks-wait-body">
                <h4><?php echo esc_html($title); ?></h4>
                <p><?php echo esc_html($body); ?></p>
            </div>
            <?php if ($cta): ?>
                <a class="tam-ks-btn" href="<?php echo esc_url($cta['url']); ?>"><?php echo esc_html($cta['label']); ?></a>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Days since Search Console was connected, or null when the install
     * predates the stamp — in which case it has been connected long enough.
     *
     * @return int|null
     */
    private static function history_days()
    {
        $since = get_option(self::CONNECTED_AT_OPTION, '');

        if (empty($since)) {
            return null;
        }

        $seconds = current_time('timestamp') - strtotime($since);

        return max(0, (int) floor($seconds / DAY_IN_SECONDS));
    }

    /**
     * The provenance line under the board. Factual, no causal claim, and no
     * dead link: it says when the radar last looked, nothing more.
     *
     * @return string
     */
    private static function footnote()
    {
        $last = get_option(TamRank_Signal_Registry::LAST_SCAN_OPTION, '');

        if (empty($last)) {
            return tamrank__('signals_footnote_never', 'TamRank checks daily what changed.');
        }

        // Same formatter as the "Last scan" chip in the header card, so the two
        // dates on this screen can never drift apart in format or in locale.
        return sprintf(
            tamrank__('signals_footnote', 'TamRank checks daily what changed. Last check: %s.'),
            tam_rank_format_date($last)
        );
    }

    /**
     * Where "view all insights" points. Free goes to the audit; the add-on
     * repoints it at Page Insights through this filter.
     *
     * @return string
     */
    private static function all_insights_url()
    {
        /**
         * Destination of the section's "view all insights" link.
         *
         * @since 1.3.10
         * @param string $url Admin URL.
         */
        return apply_filters('tamrank_signals_all_url', self::admin_link('audit'));
    }

    /**
     * "Not relevant": park this fingerprint for thirty days.
     *
     * @return void
     */
    public static function ajax_dismiss()
    {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'tam_rank_signals')) {
            wp_send_json_error(array('message' => tamrank__('error_nonce_invalid', 'Invalid security token. Please refresh the page.'), 'code' => 'nonce_invalid'));
            return;
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
            return;
        }

        $id = isset($_POST['signal_id']) ? absint(wp_unslash($_POST['signal_id'])) : 0;

        if (!$id || !TamRank_Signal_Store::dismiss($id)) {
            wp_send_json_error(array('code' => 'not_found'));
            return;
        }

        wp_send_json_success(array('id' => $id));
    }
}
