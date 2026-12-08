<?php
/**
 * Tam Rank™ Dashboard Page - Focus Flow Design
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/../includes/class-tamrank-task-source-provider.php';

class TamRank_Dashboard
{

    public function __construct()
    {
        // Dashboard will be called from settings-page.php
    }

    /**
     * Render dashboard page
     */
    public static function render_dashboard()
    {
        $dashboard_data = self::get_dashboard_data();
        $last_update = get_option('tam_rank_last_scan', false);
        $focus_actions = self::get_focus_actions($dashboard_data);

        // Compute grouped tasks once for header chip + tasks section
        $task_data = TamRank_Task_Source_Provider::get_page(array(), $dashboard_data);

        // PRO may refine which detected items belong in the dashboard work
        // overview (for example, suppressing one-off 404 noise). The source
        // provider itself remains complete: monitors, APIs and history retain
        // every observation. FREE has no listener and renders unchanged.
        $task_data = apply_filters('tamrank_dashboard_task_data', $task_data);

        // Priority Engine (impact-ranked top-3 cards) moved to tam-rank-pro
        // (cluster-10 strip). PRO answers this filter with the ranked card data
        // when the priority_actions feature is licensed; FREE-only returns the
        // empty default and the render below degrades to the plain task list.
        $priority_data = apply_filters('tamrank_priority_data', array(), $task_data);
        // Read-only add-on context for links into the cards rendered below.
        do_action('tamrank_dashboard_tasks_ready', $task_data, $priority_data);
        ?>
        <div class="tam-focus-dashboard">
            <?php self::render_styles(); ?>

            <?php
            // The headline score averages pages with a focus keyword only; pages
            // without one have no meaningful score (tam_rank_post_has_focus_keyword()).
            // tam_rank_get_average_seo_score() ($dashboard_data['avg_score'], PRO's MCP) averages the same set.
            $kw_stats      = TamRank_Audit_Page::get_keyword_score_stats();
            $header_scored = $kw_stats['scored_pages'] > 0;
            $header_score  = $header_scored ? (int) $kw_stats['average_score'] : 0;
            ?>
            <!-- Nieuwe Dashboard Header Widget -->
            <div class="tam-header-widget">
                <div class="tam-header-top">
                    <div class="tam-header-score-section">
                        <div class="tam-header-score-circle-wrapper">
                            <svg class="tam-header-score-circle" viewBox="0 0 120 120">
                                <circle class="tam-score-bg" cx="60" cy="60" r="54" fill="none"
                                    stroke="var(--tr-color-slate-200)" stroke-width="12" />
                                <circle class="tam-score-fill" cx="60" cy="60" r="54" fill="none"
                                    stroke="<?php echo esc_attr(self::get_score_color($header_score)); ?>"
                                    stroke-width="12" stroke-linecap="round" stroke-dasharray="339.292"
                                    stroke-dashoffset="<?php echo esc_attr(339.292 - (339.292 * $header_score / 100)); ?>"
                                    transform="rotate(-90 60 60)" />
                            </svg>
                            <div class="tam-header-score-value">
                                <?php if ($header_scored): ?>
                                <span class="tam-header-score-number"><?php echo esc_html($header_score); ?></span>
                                <?php else: ?>
                                <span class="tam-header-score-number tam-header-score-number--none" tabindex="0" data-tr-tooltip="<?php echo esc_attr(tamrank__('audit_no_scored_pages', 'No page has a focus keyword yet, so there is no average.')); ?>" data-tr-tooltip-size="md" aria-label="<?php echo esc_attr(tamrank__('audit_no_scored_pages', 'No page has a focus keyword yet, so there is no average.')); ?>">&ndash;</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <span class="tam-header-score-label"><?php tamrank_e('seo_score', 'SEO-score'); ?></span>
                    </div>

                    <div class="tam-header-stats-section">
                        <?php
                        // Aantal *daadwerkelijk geanalyseerde* pagina's: dezelfde
                        // telling als de "X van Y"-regel van de SEO Audit (posts +
                        // taxonomie-archieven), zodat beide UI's nooit uit elkaar
                        // lopen. 0 als er nog geen bulk audit heeft gedraaid.
                        $total_pages_analyzed = tam_rank_get_analyzed_page_count();

                        // Tel openstaande taken via grouped task data
                        $open_tasks_count = 0;
                        foreach ($task_data['grouped'] as $_grp) {
                            $open_tasks_count += $_grp['total_count'] - $_grp['completed_count'];
                        }
                        foreach ($task_data['singletons'] as $_sng) {
                            if (!$_sng['completed']) $open_tasks_count++;
                        }
                        ?>
                        <div class="tam-header-chips-row">
                            <span class="tam-header-chip"><?php echo esc_html(sprintf(1 === (int) $total_pages_analyzed ? tamrank__('pages_analyzed_one', '%d page analyzed') : tamrank__('pages_analyzed', '%d pages analyzed'), $total_pages_analyzed)); ?></span>
                            <span class="tam-header-chip" data-chip="open-tasks"><?php echo esc_html(sprintf(self::open_tasks_chip_template($priority_data, $open_tasks_count), $open_tasks_count)); ?></span>
                            <?php
                            // Same definition as the SEO Audit breakdown line: the pages without a
                            // focus keyword that were analyzed, so both screens say the same number.
                            $unscored_analyzed = (int) $kw_stats['analyzed_without_keyword'];
                            if ($unscored_analyzed > 0): ?>
                            <a class="tam-header-chip tam-header-chip--link" data-chip="unscored" href="<?php echo esc_url(self::task_url('audit', array('issue' => 'missing_keyword'))); ?>"><?php
                                echo esc_html(sprintf(
                                    1 === $unscored_analyzed
                                        ? tamrank__('audit_unscored_one', '1 page without a focus keyword is not scored.')
                                        : tamrank__('audit_unscored_many', '%d pages without a focus keyword are not scored.'),
                                    $unscored_analyzed
                                ));
                            ?></a>
                            <?php endif; ?>
                        </div>
                        <div class="tam-header-chips-row">
                            <?php
                            // tam_rank_format_date() geeft sinds de guard '' terug bij een datum
                            // die niet te lezen is, in plaats van stilletjes de huidige tijd. Die
                            // lege uitkomst valt hier op dezelfde zin terug als een ontbrekende
                            // scan: we weten het niet, en dat is hetzelfde verhaal voor de lezer.
                            // Paginascores die bij opslaan ontstaan kunnen de cache hierboven
                            // vullen voordat er ooit een volledige scan afliep. "Nog geen scan"
                            // spreekt dan de chip met geanalyseerde pagina's ernaast tegen.
                            $last_scan_label = $last_update ? tam_rank_format_date($last_update) : '';
                            if (!$last_update && $total_pages_analyzed > 0) {
                                $last_scan_label = tamrank__('no_full_scan_yet', 'No full scan yet');
                            } elseif ('' === $last_scan_label) {
                                $last_scan_label = tamrank__('no_scan_yet', 'No scan performed yet');
                            }
                            ?>
                            <span class="tam-header-chip"><?php echo esc_html(tamrank__('last_scan', 'Last scan')); ?>: <?php echo esc_html($last_scan_label); ?></span>
                        </div>
                    </div>

                    <div class="tam-header-action-section">
                        <a class="tam-btn-scan-refresh" href="<?php echo esc_url(self::task_url('audit')); ?>">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 2v6h-6" />
                                <path d="M3 12a9 9 0 0 1 15-6.7L21 8" />
                                <path d="M3 22v-6h6" />
                                <path d="M21 12a9 9 0 0 1-15 6.7L3 16" />
                            </svg>
                            <?php tamrank_e('rescan', 'Run scan again'); ?>
                        </a>
                    </div>
                </div>

                <?php
                // While the "Next step" card below asks to connect, this bar
                // would say the same thing twice. It stays in the markup,
                // hidden, so closing the card brings its "Connect" line back
                // as the way back (gsc-dashboard.js), and from then on it is
                // rendered visible.
                $next_step_shown = tam_rank_can_use_feature('gsc_dashboard_basic')
                    && class_exists('TamRank_GSC_Connector')
                    && TamRank_GSC_Connector::next_step_visible();
                ?>
                <div class="tam-header-bottom"<?php echo $next_step_shown ? ' id="tam-header-gsc-connect" hidden' : ''; ?>>
                    <?php if (!tam_rank_can_use_feature('gsc_dashboard_basic')): ?>
                        <div class="tam-header-gsc-metrics">
                            <span style="color: var(--tr-color-slate-500); font-size: 13px;"><?php tamrank_e('gsc_pro_upsell', 'Search Console insights are available with PRO.'); ?></span>
                        </div>
                        <a href="<?php echo esc_url(tam_rank_get_upgrade_url('dashboard', 'gsc_widget')); ?>" class="tam-header-gsc-link" target="_blank" rel="noopener"><?php tamrank_e('discover_pro', 'Discover PRO'); ?> →</a>
                    <?php else:
                        $gsc_connected = class_exists('TamRank_GSC_Connector') && TamRank_GSC_Connector::is_connected() && !empty(TamRank_GSC_Connector::get_property());
                        if ($gsc_connected):
                            $gsc = TamRank_GSC_Connector::get_instance();
                            $summary = $gsc->get_cached_summary();
                            $has_error = $summary['error'] ?? false;
                            if (!$has_error):
                                ?>
                                <?php
                                // Server-rendered on the SUMMARY_DAYS window, which is
                                // also where the period selector further down opens.
                                // gsc-dashboard.js rewrites the figures whenever that
                                // selector loads another window, so the strip and the
                                // chart never show different periods side by side.
                                ?>
                                <div class="tam-header-gsc-metrics" id="tam-header-gsc-strip">
                                    <div class="tam-header-gsc-metric">
                                        <strong data-tr-strip-value="clicks"><?php echo esc_html(number_format($summary['clicks'])); ?></strong> <?php tamrank_e('gsc_metric_clicks_lc', 'clicks'); ?>
                                        <?php if (isset($summary['clicks_change'])): ?>
                                            <span data-tr-strip-change="clicks"
                                                class="tam-gsc-trend <?php echo $summary['clicks_change'] >= 0 ? 'tam-trend-up' : 'tam-trend-down'; ?>">
                                                <?php echo $summary['clicks_change'] >= 0 ? '↑' : '↓'; ?>
                                                <?php echo esc_html(abs($summary['clicks_change'])); ?>%
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="tam-header-gsc-separator"></div>

                                    <div class="tam-header-gsc-metric">
                                        <strong data-tr-strip-value="impressions"><?php echo esc_html(number_format($summary['impressions'] / 1000, 1)); ?>K</strong> <?php tamrank_e('impressions', 'impressions'); ?>
                                        <?php if (isset($summary['impressions_change'])): ?>
                                            <span data-tr-strip-change="impressions"
                                                class="tam-gsc-trend <?php echo $summary['impressions_change'] >= 0 ? 'tam-trend-up' : 'tam-trend-down'; ?>">
                                                <?php echo $summary['impressions_change'] >= 0 ? '↑' : '↓'; ?>
                                                <?php echo esc_html(abs($summary['impressions_change'])); ?>%
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="tam-header-gsc-separator"></div>

                                    <div class="tam-header-gsc-metric">
                                        <span class="tam-gsc-label-text"><?php tamrank_e('gsc_avg_position', 'Avg. Position'); ?></span>
                                        <strong data-tr-strip-value="position"><?php echo esc_html(number_format($summary['position'], 1)); ?></strong>
                                        <?php if (isset($summary['position_change'])): ?>
                                            <span data-tr-strip-change="position"
                                                class="tam-gsc-trend <?php echo $summary['position_change'] <= 0 ? 'tam-trend-up' : 'tam-trend-down'; ?>">
                                                <?php echo $summary['position_change'] <= 0 ? '↑' : '↓'; ?>
                                                <?php echo esc_html(abs($summary['position_change'])); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <a href="#gsc-performance" class="tam-header-gsc-link">Search Console →</a>
                            <?php else: ?>
                                <div class="tam-header-gsc-metrics">
                                    <span style="color: var(--tr-color-slate-500); font-size: 13px;"><?php tamrank_e('gsc_data_error', 'GSC data could not be loaded.'); ?></span>
                                </div>
                            <?php endif; else: ?>
                            <div class="tam-header-gsc-metrics">
                                <span style="color: var(--tr-color-slate-500); font-size: 13px;"><?php tamrank_e('gsc_connect_prompt', 'Connect Google Search Console for live results.'); ?></span>
                            </div>
                            <a href="<?php echo esc_url(self::task_url('settings', array('tab' => 'integrations'))); ?>" class="tam-header-gsc-link"><?php tamrank_e('gsc_connect_link', 'Connect'); ?> →</a>
                        <?php endif;
                    endif; ?>
                </div>

            </div>



            <?php self::render_gsc_next_step(); ?>

            <?php
            // Background check of the content-based schema (1.3.11).
            if (class_exists('TAMRANK_Inhoud_Beheer')) {
                TAMRANK_Inhoud_Beheer::print_dashboard_melding();
            }
            self::render_seo_tasks_section($task_data, $priority_data);

            // Kansen & Signalen: the radar, on the spot where the category grid
            // stood until 1.3.9. Emits nothing at all when the section is off,
            // right down to the whitespace: leaving it out has to be a merge
            // that does not happen, not an operation.
            if (class_exists('TamRank_Signals_Section')) {
                TamRank_Signals_Section::render();
            }
            ?>

            <?php self::render_gsc_section(); ?>

            <?php self::render_add_task_modal(); ?>

            <?php self::render_footer(); ?>

            <?php self::render_scripts($priority_data); ?>
        </div>
        <?php
    }

    /**
     * Get score color based on value
     */
    private static function get_score_color($score)
    {
        // Hergebruik exact dezelfde drempels als get_score_color_for_category(),
        // zodat de gauge nooit een andere kleur toont dan de rest van de UI.
        // (Was een afwijkende 3-tier schaal die de 'good'-tier oversloeg en
        // 60-79 oranje kleurde i.p.v. teal — terwijl de audit-pagina 60-79 als
        // groen/'Good' toont. De status-CSS-variabelen heten precies gelijk aan
        // de teruggegeven klassenamen, dus dit mapt 1-op-1.)
        return 'var(--tr-color-status-' . self::get_score_color_for_category($score) . ')';
    }

    /**
     * DOM id of the TamRank meta box, used as the editor deep-link anchor.
     *
     * add_meta_box() in admin/meta-boxes.php registers the box under this id,
     * so it is the id of the .postbox wrapper in both the classic editor and
     * the Gutenberg meta-box area.
     */
    const META_BOX_ANCHOR = 'tam-rank-seo';

    /**
     * Destination of one dashboard task.
     *
     * Every task link on this page is built here, so "does this target exist?"
     * has exactly one place to be answered. Four rules live in this method and
     * nowhere else:
     *
     *  - a plugin page that is switched off (SEO Audit, 404 Monitor) is not a
     *    registered admin page, so its link falls back to the dashboard instead
     *    of the bare "Sorry, you are not allowed to access this page" screen;
     *  - a PRO-only page (PageSpeed, Page Insights) that FREE never registers
     *    becomes the upgrade link, never admin.php?page=tam-rank-pagespeed;
     *  - the audit and settings pages take their view from the URL fragment,
     *    so a target inside one of them is a hash, not a &tab= query argument
     *    (there is no &tab= reader on either page and there never was);
     *  - an editor link carries the field the task is about (tr_focus) plus the
     *    meta-box anchor, so "Fix" lands on the field instead of at the top of
     *    a long edit screen.
     *
     * @param string $kind One of: audit, orphans, settings, schema, 404, edit,
     *                     pagespeed, page_insights, pro, dashboard.
     * @param array  $args Kind-specific arguments; see the switch below.
     * @return string Admin URL to a page that exists on this install, or ''
     *                when there is no post to link to.
     */
    public static function task_url($kind, $args = array())
    {
        switch ($kind) {
            case 'audit':
            case 'orphans':
                // The audit page is registered behind the seo_audit feature
                // toggle (settings-page.php::add_admin_menu).
                if (class_exists('TamRank_Features') && !TamRank_Features::is_enabled('seo_audit')) {
                    return admin_url('admin.php?page=tam-rank-dashboard');
                }
                $url   = admin_url('admin.php?page=tam-rank-audit');
                $query = array();
                if (!empty($args['issue'])) {
                    $query['issue'] = (string) $args['issue'];
                }
                if (!empty($args['post'])) {
                    $query['tr_post'] = (int) $args['post'];
                }
                if (!empty($query)) {
                    $url = add_query_arg($query, $url);
                }
                $hash = ('orphans' === $kind) ? 'orphans' : (isset($args['hash']) ? $args['hash'] : 'overview');
                return $url . '#' . $hash;

            case '404':
                if (class_exists('TamRank_Features') && !TamRank_Features::is_enabled('404_monitoring')) {
                    return admin_url('admin.php?page=tam-rank-dashboard');
                }
                $url = admin_url('admin.php?page=tam-rank-404');
                if (!empty($args['url'])) {
                    // One row: the monitor lifts it to the top and highlights it.
                    // Encoded by hand, because add_query_arg() does not encode
                    // its values (build_query() passes $urlencode = false) and a
                    // logged 404 regularly carries its own query string --
                    // "/page/?utm=x" would end the tr_url value at the '?' and
                    // hand the rest to the monitor as separate parameters.
                    return add_query_arg('tr_url', rawurlencode((string) $args['url']), $url);
                }
                if (!empty($args['since'])) {
                    // The whole window since that scan, same parameter the
                    // signal card uses.
                    return add_query_arg('tr_since', (string) (int) $args['since'], $url);
                }
                return $url;

            case 'settings':
                // Settings switches panels on the fragment. A second '#' names
                // an anchor inside the panel; assets/js/admin.js activates the
                // tab first and scrolls to the anchor after.
                $hash = '#' . (isset($args['tab']) ? $args['tab'] : 'general');
                if (!empty($args['anchor'])) {
                    $hash .= '#' . $args['anchor'];
                }
                return admin_url('admin.php?page=tam-rank-settings') . $hash;

            case 'schema':
                // The Schema Builder activates a tab from the ?tab= parameter
                // (assets/js/tamrank-schema-builder.js::bindTabs), and the one
                // task that links here -- "Set up your Schema business details"
                // -- is about the business identity, which lives behind Global
                // Settings. Landing on the bare page drops the user on Overview
                // with nothing to fill in.
                $tab = isset($args['tab']) ? (string) $args['tab'] : 'instellingen';
                return add_query_arg('tab', $tab, admin_url('admin.php?page=tam-rank-schema'));

            case 'edit':
                $post_id = isset($args['post']) ? (int) $args['post'] : 0;
                if ($post_id < 1) {
                    return '';
                }
                $url = get_edit_post_link($post_id, 'raw');
                if (empty($url)) {
                    return '';
                }
                // No field means no anchor: attachments carry no TamRank meta
                // box (add_meta_boxes() excludes them), so an anchor there
                // would point at nothing.
                if (empty($args['focus'])) {
                    return $url;
                }
                return add_query_arg('tr_focus', (string) $args['focus'], $url) . '#' . self::META_BOX_ANCHOR;

            case 'pagespeed':
                if (tam_rank_can_use_feature('pagespeed_analysis')) {
                    return admin_url('admin.php?page=tam-rank-pagespeed');
                }
                return tam_rank_get_upgrade_url('dashboard', 'pagespeed');

            case 'page_insights':
                if (tam_rank_can_use_feature('gsc_page_insights')) {
                    return admin_url('admin.php?page=tam-rank-page-insights');
                }
                return tam_rank_get_upgrade_url('dashboard', 'page_insights');

            case 'pro':
                return tam_rank_get_upgrade_url(
                    isset($args['source']) ? $args['source'] : 'dashboard',
                    isset($args['campaign']) ? $args['campaign'] : ''
                );

            case 'dashboard':
            default:
                return admin_url('admin.php?page=tam-rank-dashboard');
        }
    }

    /**
     * Unix timestamp of the previous signal scan, 0 when none ran yet.
     *
     * The 404 tasks link into the window since that moment, exactly like the
     * 404 signal card does, so both sides of the dashboard point at the same
     * set of rows.
     *
     * @return int
     */
    private static function last_signal_scan_ts()
    {
        if (!class_exists('TamRank_Signal_Registry')) {
            return 0;
        }
        $last = get_option(TamRank_Signal_Registry::LAST_SCAN_OPTION, '');
        if (!is_string($last) || '' === $last) {
            return 0;
        }
        $ts = strtotime($last);
        return $ts ? (int) $ts : 0;
    }

    /**
     * Turn the free-text "Related page" of a manual task into an edit link.
     *
     * The modal accepts anything the user types, so this only produces a link
     * when the text actually points at a post: a bare post ID, a permalink, or
     * a path. Anything else keeps the task link-less, exactly as before.
     *
     * @param mixed $page_ref Raw value of the manual task's `page` field.
     * @return string Edit URL, or '' when the text names no post.
     */
    public static function manual_task_url($page_ref)
    {
        $page_ref = is_string($page_ref) ? trim($page_ref) : '';
        if ('' === $page_ref) {
            return '';
        }

        if (ctype_digit($page_ref)) {
            $post_id = (int) $page_ref;
        } else {
            $candidate = (0 === strpos($page_ref, 'http'))
                ? $page_ref
                : home_url('/' . ltrim($page_ref, '/'));
            $post_id = url_to_postid($candidate);
        }

        if ($post_id < 1 || !get_post($post_id)) {
            return '';
        }

        return self::task_url('edit', array('post' => $post_id));
    }

    /**
     * Get focus actions based on dashboard data
     */
    private static function get_focus_actions($data)
    {
        $actions = array();

        // Missing meta descriptions - High priority (homepage first)
        // Missing meta titles - Highest priority
        if ($data['missing_titles'] > 0) {
            $actions[] = array(
                'title' => sprintf(tamrank__('optimize_pages_no_title', 'Optimize %d pages without meta title'), $data['missing_titles']),
                'description' => tamrank__('optimize_pages_no_title_desc', 'Meta titles are crucial for SEO. Pages without a title rank up to 40% worse in search results.'),
                'count' => $data['missing_titles'],
                'url' => self::task_url('audit', array('issue' => 'missing_title')),
                'priority' => 'high',
                'points' => 20 * (int) $data['missing_titles'],
                'time' => 5,
            );
        }

        // Missing meta descriptions - High priority (but lower than title)
        // Check specifically for homepage first
        if (!empty($data['homepage_missing_description'])) {
            $actions[] = array(
                'title' => tamrank__('add_meta_desc_homepage', 'Add meta description to Homepage'),
                'description' => tamrank__('add_meta_desc_homepage_desc', 'Your homepage is missing a meta description. This can increase your click-through rate by an average of 5.8%.'),
                'count' => 1,
                'url' => self::task_url('edit', array('post' => get_option('page_on_front'), 'focus' => 'meta_description')),
                'priority' => 'high',
                'points' => 10,
                'time' => 2,
            );
        } elseif ($data['missing_descriptions'] > 0) {
            // Generic missing descriptions
            $actions[] = array(
                'title' => sprintf(tamrank__('add_meta_desc_pages', 'Add meta description to %d pages'), $data['missing_descriptions']),
                'description' => tamrank__('add_meta_desc_pages_desc', 'Meta descriptions are crucial for CTR. Add them to improve your organic traffic.'),
                'count' => $data['missing_descriptions'],
                'url' => self::task_url('audit', array('issue' => 'missing_description')),
                'priority' => 'high',
                'points' => 10 * (int) $data['missing_descriptions'],
                'time' => 5 * min($data['missing_descriptions'], 5), // Est. time matches action count capped at 5
            );
        }

        // Orphan pages surface via the "Internal links" health card, the audit
        // orphans tab and -- since 1.3.10 -- their own grouped task further
        // down (grp_orphans). Deliberately NO priority action here: this list
        // is the older singleton feed, and a third place saying the same thing
        // reads as duplication. The two link tasks are not the same task:
        // grp_no_internal_links counts pages that link nowhere, grp_orphans
        // counts pages nothing links to.

        // Duplicate H1s - Medium priority
        if ($data['duplicate_h1s'] > 0) {
            $actions[] = array(
                'title' => sprintf(tamrank__('improve_h1_structure', 'Improve H1 structure on %d pages'), $data['duplicate_h1s']),
                'description' => tamrank__('improve_h1_structure_desc', 'Each page should have exactly one H1 tag. Duplicate H1s confuse search engines.'),
                'count' => $data['duplicate_h1s'],
                'url' => self::task_url('audit', array('issue' => 'duplicate_h1')),
                'priority' => 'medium',
                'points' => 5 * (int) $data['duplicate_h1s'],
                'time' => 10,
            );
        }

        // Slow pages - Low priority.
        // PageSpeed lives in the PRO add-on: FREE registers no
        // admin.php?page=tam-rank-pagespeed, so without this gate the task
        // would point at a page that is not there. (The counter itself is a
        // hardcoded 0 placeholder in get_dashboard_data(), so this branch is
        // unreachable today either way -- the gate keeps it honest for the
        // moment a real slow-page count arrives.)
        if ($data['slow_pages'] > 0 && tam_rank_can_use_feature('pagespeed_analysis')) {
            $actions[] = array(
                'title' => sprintf(tamrank__('optimize_slow_pages', 'Optimize %d slow pages'), $data['slow_pages']),
                'description' => tamrank__('optimize_slow_pages_desc', 'These pages load slower than 3 seconds. This hurts your SEO and conversion.'),
                'count' => $data['slow_pages'],
                'url' => self::task_url('pagespeed'),
                'priority' => 'low',
                'points' => 20,
                'time' => 20,
            );
        }

        // An empty source is valid. Do not manufacture work to fill three slots.

        return $actions;
    }

    /**
     * Get CSS score class for category score
     */
    private static function get_score_color_for_category($score)
    {
        if ($score >= 80)
            return 'excellent';
        if ($score >= 60)
            return 'good';
        if ($score >= 40)
            return 'attention';
        return 'improve';
    }

    /**
     * Get quick wins checklist items based on dashboard data
     * Returns dynamic items that can be checked off
     */
    private static function get_quick_wins_checklist($data, $singletons_only = false)
    {
        global $wpdb;
        $wins = array();

        // Homepage title/keyword work belongs to the same paginated groups as
        // every other managed page. Legacy checkbox IDs are read as aliases below.

        // 3. Alt-tekst toevoegen aan afbeeldingen zonder alt
        // Same scope as the grp_alt_images group below (alt_task_scope()).
        list($alt_scope_sql, $alt_scope_args) = $singletons_only ? array('', array()) : self::alt_task_scope();
        // Direct query on core posts/postmeta tables; admin-context read, caching not applicable. Only table identifiers and the scope fragment (fixed SQL plus a runtime-built %s list) are interpolated; post types go through prepare(). ReplacementsWrongNumber cannot count that runtime-built list.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $images_without_alt = $singletons_only ? 0 : $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wp_attachment_image_alt'
             WHERE p.post_type = 'attachment'
             AND p.post_mime_type LIKE %s
             AND (pm.meta_value IS NULL OR pm.meta_value = '')
             AND {$alt_scope_sql}",
                ...array_merge(array($wpdb->esc_like('image/') . '%'), $alt_scope_args)
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ($images_without_alt > 0) {
            $wins[] = array(
                'id' => 'alt_text_images',
                'title' => sprintf(tamrank__('add_alt_text_images', 'Add alt text to %d image(s)'), min($images_without_alt, 10)),
                'category' => tamrank__('category_image', 'IMAGE'),
                'time' => 1,
                'points' => 5,
                'url' => self::task_url('settings', array('tab' => 'technical', 'anchor' => 'tr-alt-bulk-panel'))
            );
        }

        // Internal-link work is supplied by the outbound/orphan groups. A count
        // of pages without links cannot establish a specific /services target.

        // 6. Meta description toevoegen aan pagina's zonder
        if (!$singletons_only && $data['missing_descriptions'] > 0) {
            // Build config-driven post type IN clause
            $qw_slugs = TamRank_Content_Type_Config::get_enabled_audit_slugs();
            if (empty($qw_slugs)) {
                $qw_slugs = array('post', 'page');
            }
            $qw_placeholders = implode(', ', array_fill(0, count($qw_slugs), '%s'));
            // Same exclusions as the audit/dashboard counters: don't suggest fixing a
            // noindex or audit-excluded page that won't show up in the audit anyway.
            $qw_excl = tam_rank_audit_exclusion_clauses('p');
            // Haal eerste pagina zonder description op
            // Direct query on core posts/postmeta tables; admin-context read, caching not applicable; only table identifiers, a runtime-built %s placeholder list and the $qw_excl clause (intval'd IDs) are interpolated; user values use prepare() placeholders. ReplacementsWrongNumber cannot count a runtime-built IN() list, so the spread argument always looks short to it.
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table/placeholder identifiers and the $qw_excl clause (built from intval'd IDs) are interpolated; user values bound via prepare()
            $page_without_desc = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT p.ID FROM {$wpdb->posts} p
                     LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_tam_rank_meta_description'
                     WHERE p.post_type IN ({$qw_placeholders}) AND p.post_status = 'publish'
                     {$qw_excl}
                     AND (pm.meta_value IS NULL OR pm.meta_value = '')
                     ORDER BY p.post_date DESC LIMIT 1",
                    ...$qw_slugs
                )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
            if ($page_without_desc) {
                $page_title = get_the_title($page_without_desc);
                $wins[] = array(
                    'id' => 'meta_desc_' . $page_without_desc,
                    'title' => sprintf(tamrank__('add_meta_desc_to', 'Add meta description to "%s"'), wp_trim_words($page_title, 4, '...')),
                    'category' => 'META',
                    'time' => 2,
                    'points' => 10,
                    'url' => self::task_url('edit', array('post' => $page_without_desc, 'focus' => 'meta_description'))
                );
            }
        }

        // 8. Schema-identiteit instellen.
        // The old condition read tam_rank_enable_schema, an option nothing in
        // the plugin ever writes -- get_option() always returned the `true`
        // default, so the task could never appear. Schema has no site-wide
        // on/off switch at all (it is per post, meta key tamrank_schema_enabled),
        // so the honest live condition is the one thing the Schema Builder does
        // store site-wide: the business identity behind every Organization /
        // LocalBusiness graph. Empty means the user never saved that screen.
        $schema_identity = get_option('tamrank_schema_global_settings', array());
        if (empty($schema_identity)) {
            $wins[] = array(
                'id' => 'enable_schema',
                'title' => tamrank__('configure_schema_identity', 'Set up your Schema business details'),
                'category' => tamrank__('category_technical', 'TECHNICAL'),
                'time' => 3,
                'points' => 10,
                'url' => self::task_url('schema')
            );
        }

        // Sitemap settings remain available in Technical settings. Neither an
        // absent physical XML file (TamRank serves XML dynamically) nor an
        // intentionally disabled provider proves a fault. A future sitemap task
        // must consume a measured failure, not a file_exists() heuristic.

        // 10. PageSpeed test uitvoeren (PRO only)
        $last_pagespeed_test = get_option('tam_rank_last_pagespeed_test', 0);
        $one_week_ago = time() - (7 * 24 * 60 * 60);
        if (tam_rank_can_use_feature('pagespeed_analysis') && $last_pagespeed_test < $one_week_ago) {
            $wins[] = array(
                'id' => 'run_pagespeed',
                'title' => tamrank__('run_pagespeed_test', 'Run PageSpeed test'),
                'category' => tamrank__('category_speed', 'SPEED'),
                'time' => 2,
                'points' => 10,
                'url' => self::task_url('pagespeed')
            );
        }

        // Limiteer tot max 12 items
        return array_slice($wins, 0, 12);
    }

    /**
     * Get dashboard data
     */
    private static function get_dashboard_data()
    {
        // Light cache to avoid heavy queries on each admin load
        $cache_key = 'tam_rank_dashboard_data';
        $cached = get_transient($cache_key);
        if ($cached && is_array($cached)) {
            return $cached;
        }

        global $wpdb;

        // Get basic stats
        $stats = tam_rank_get_statistics();

        // Average SEO score
        $avg_score = tam_rank_get_average_seo_score();

        // Indexed pages (not noindex)
        $indexed_pages = tam_rank_get_indexed_pages_count();

        // Build config-driven post type IN clause for this method
        $dash_slugs = TamRank_Content_Type_Config::get_enabled_audit_slugs();
        if (empty($dash_slugs)) {
            $dash_slugs = array('post', 'page');
        }
        $dash_placeholders = implode(', ', array_fill(0, count($dash_slugs), '%s'));

        // Exclusions mirror the SEO Audit page so the dashboard counts the same set:
        // skip noindex pages and audit-excluded posts. Queries below alias posts as `p`.
        $dash_excl = tam_rank_audit_exclusion_clauses('p');

        // Missing meta titles
        // Direct query on core posts/postmeta tables; admin-context read, caching not applicable; only table identifiers and a runtime-built %s placeholder list are interpolated; user values use prepare() placeholders. ReplacementsWrongNumber cannot count a runtime-built IN() list, so the spread argument always looks short to it.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table/placeholder identifiers and the $dash_excl clause (built from intval'd IDs) are interpolated; user values bound via prepare()
        $missing_titles = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_tam_rank_meta_title'
                 WHERE p.post_type IN ({$dash_placeholders}) AND p.post_status = 'publish'
                 {$dash_excl}
                 AND (pm.meta_value IS NULL OR pm.meta_value = '')",
                ...$dash_slugs
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Missing meta descriptions
        // Direct query on core posts/postmeta tables; admin-context read, caching not applicable; only table identifiers and a runtime-built %s placeholder list are interpolated; user values use prepare() placeholders. ReplacementsWrongNumber cannot count a runtime-built IN() list, so the spread argument always looks short to it.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table/placeholder identifiers and the $dash_excl clause (built from intval'd IDs) are interpolated; user values bound via prepare()
        $missing_descriptions = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_tam_rank_meta_description'
                 WHERE p.post_type IN ({$dash_placeholders}) AND p.post_status = 'publish'
                 {$dash_excl}
                 AND (pm.meta_value IS NULL OR pm.meta_value = '')",
                ...$dash_slugs
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // Check specifically for homepage
        $homepage_missing_description = false;
        $front_page_id = get_option('page_on_front');
        if ($front_page_id) {
            $home_desc = get_post_meta($front_page_id, '_tam_rank_meta_description', true);
            if (empty($home_desc)) {
                $homepage_missing_description = true;
            }
        }

        // 404 errors
        $error_404s = tam_rank_get_404_count();

        // Calculate metrics
        $critical_errors = $missing_titles + $missing_descriptions;
        $warnings = $error_404s;
        $duplicate_h1s = 0; // Placeholder - would need content analysis
        $slow_pages = 0; // Placeholder - would need PageSpeed data
        $improvements = $duplicate_h1s + $slow_pages;

        // Afbeeldingen statistieken - haal uit SEO audit data indien beschikbaar
        $missing_alt = 0;
        $total_images = 0;
        // TODO: 'tam_rank_audit_data' wordt nergens geschreven (onafgemaakte
        // image-audit -> dashboard koppeling); deze read geeft nu altijd de lege
        // default. Bewust niet verwijderd: markeert een onaffe feature.
        $audit_data = get_option('tam_rank_audit_data', array());
        if (!empty($audit_data) && isset($audit_data['images'])) {
            $missing_alt = isset($audit_data['images']['missing_alt']) ? (int) $audit_data['images']['missing_alt'] : 0;
            $total_images = isset($audit_data['images']['total']) ? (int) $audit_data['images']['total'] : 0;
        }

        $data = array(
            'avg_score' => $avg_score,
            'indexed_pages' => $indexed_pages,
            'critical_errors' => $critical_errors,
            'warnings' => $warnings,
            'improvements' => $improvements,
            'missing_titles' => (int) $missing_titles,
            'missing_descriptions' => (int) $missing_descriptions,
            'duplicate_h1s' => $duplicate_h1s,
            'slow_pages' => $slow_pages,
            '404_errors' => $error_404s,
            'missing_alt' => $missing_alt,
            'total_images' => $total_images,
            'homepage_missing_description' => $homepage_missing_description,
        );

        // Cache for 10 minutes to keep admin responsive
        set_transient($cache_key, $data, MINUTE_IN_SECONDS * 10);
        return $data;
    }

    /**
     * Render styles
     */

    /**
     * Headless warm-up for the priority-actions cache.
     *
     * Runs the exact same chain as render_dashboard() (get_dashboard_data ->
     * get_grouped_tasks -> tamrank_priority_data filter), but without rendering
     * any markup. The PRO priority engine hangs on that filter and writes the
     * tamrank_priority_actions transient as a side-effect, so calling this from
     * a headless context (e.g. the MCP get_priority_actions endpoint on a cold
     * cache) warms the same cache a browser dashboard-view would. Returns the
     * filtered priority data so callers can use it directly if wanted.
     *
     * @return array Priority data (empty array on FREE-only / no PRO engine).
     */
    public static function compute_priority_actions()
    {
        $dashboard_data = self::get_dashboard_data();
        $task_data      = TamRank_Task_Source_Provider::get_page(array(), $dashboard_data);
        $task_data      = apply_filters('tamrank_dashboard_task_data', $task_data);
        return apply_filters('tamrank_priority_data', array(), $task_data);
    }

    /**
     * Public implementation seam behind TamRank_Task_Source_Provider.
     *
     * @param array      $args           page + per_page.
     * @param array|null $dashboard_data Optional already-computed counters.
     * @return array
     */
    public static function get_task_source_page(array $args = array(), $dashboard_data = null)
    {
        if (!empty($args['read_only'])) {
            // Direct source queries decide membership. Do not warm statistics,
            // read/expire transients, run filters, or start source synchronisation.
            $dashboard_data = array();
        } elseif (!is_array($dashboard_data)) {
            $dashboard_data = self::get_dashboard_data();
        }

        return self::get_grouped_tasks($dashboard_data, $args);
    }

    /**
     * Retired homepage checkboxes used unscoped IDs for the current front page.
     * Resolve them into existing per-page IDs without rewriting saved history.
     *
     * @return array<string,string> Legacy ID => grouped ID.
     */
    private static function homepage_task_aliases()
    {
        $front_page_id = (int) get_option('page_on_front', 0);
        if ($front_page_id < 1) {
            return array();
        }
        return array(
            'meta_title_homepage' => 'grp_missing_titles_' . $front_page_id,
            'focus_keyword_homepage' => 'grp_missing_keyword_' . $front_page_id,
        );
    }

    /** @return array Completed IDs, including read-only compatibility aliases. */
    private static function completed_task_ids()
    {
        $ids = get_option('tam_rank_completed_quick_wins', array());
        $ids = is_array($ids) ? $ids : array();
        foreach (self::homepage_task_aliases() as $legacy => $grouped) {
            if (in_array($legacy, $ids, true) && !in_array($grouped, $ids, true)) {
                $ids[] = $grouped;
            }
        }
        return $ids;
    }

    /**
     * Change one checkbox and its legacy alias, preserving unrelated IDs.
     * Pure helper for the nonce/capability-checked AJAX handler and the front-page
     * settings hook. New writes use the per-page ID; reopening clears a legacy
     * alias as well so the next render cannot resurrect the checkmark.
     *
     * @param array  $ids Saved completed IDs.
     * @param string $task_id Checkbox ID.
     * @param bool   $completed Requested state.
     * @return array Updated completed IDs.
     */
    public static function with_task_completion(array $ids, $task_id, $completed)
    {
        $related = array($task_id);
        foreach (self::homepage_task_aliases() as $legacy => $grouped) {
            if ($task_id === $legacy || $task_id === $grouped) {
                $related = array($legacy, $grouped);
                $task_id = $grouped;
                break;
            }
        }
        $ids = array_values(array_diff($ids, $related));
        if ($completed) {
            $ids[] = $task_id;
        }
        return $ids;
    }

    /**
     * Build grouped + singleton task data for SEO tasks section.
     */
    private static function get_grouped_tasks($dashboard_data, array $args = array())
    {
        global $wpdb;
        $completed_ids = self::completed_task_ids();
        $page           = isset($args['page']) ? max(1, (int) $args['page']) : 1;
        $per_page       = isset($args['per_page']) ? max(1, min(200, (int) $args['per_page'])) : 50;
        $offset         = ($page - 1) * $per_page;
        $fetch_limit    = $per_page + 1;
        $read_only      = !empty($args['read_only']);
        $source_has_more = array();

        // Build config-driven post type IN clause (reused across queries in this method)
        $gt_slugs = TamRank_Content_Type_Config::get_enabled_audit_slugs();
        if (empty($gt_slugs)) {
            $gt_slugs = array('post', 'page');
        }
        $gt_placeholders = implode(', ', array_fill(0, count($gt_slugs), '%s'));
        // Same exclusions as the audit/dashboard counters: skip noindex + audit-excluded
        // posts so these task lists match the headline counts that gate them.
        $gt_excl = tam_rank_audit_exclusion_clauses('p');

        // A read-only reader (PRO's task sync) walks page 1, 2, 3... in one
        // request. Within that walk each list is read once and sliced, instead
        // of one LIMIT/OFFSET query per page that re-scans every earlier row
        // (150 pages at 20k posts: 47 s, of which 32 s re-scanned post_content
        // for the internal-links list). Same rows, same order, same types: see
        // task_pass_begin(). The dashboard (not read-only) is unchanged.
        $pass    = $read_only && self::task_pass_begin($page, $per_page, md5(wp_json_encode(array($gt_slugs, $gt_excl, self::alt_task_parent_types()))));
        // Posts this read-only call pulled into the object cache, released
        // again before it returns: a full walk otherwise keeps every post and
        // its meta of the whole site in memory (405 MB at 20k posts).
        $release = $read_only ? array('posts' => array(), 'post_meta' => array()) : null;

        $grouped = array();
        $singletons = array();

        // --- GROUPED: Missing meta titles ---
        if ($read_only || $dashboard_data['missing_titles'] > 0) {
            // Direct query on core posts/postmeta tables; admin-context read, caching not applicable; only table identifiers, a runtime-built %s placeholder list and the $gt_excl clause (intval'd IDs) are interpolated; user values use prepare() placeholders. ReplacementsWrongNumber cannot count a runtime-built IN() list, so the spread argument always looks short to it.
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table/placeholder identifiers and the $gt_excl clause (built from intval'd IDs) are interpolated; user values bound via prepare()
            $posts = self::task_list_rows(
                'titles',
                "SELECT DISTINCT p.ID, p.post_date FROM {$wpdb->posts} p
                     LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_tam_rank_meta_title'
                     WHERE p.post_type IN ({$gt_placeholders}) AND p.post_status = 'publish'
                     {$gt_excl}
                     AND (pm.meta_value IS NULL OR pm.meta_value = '')
                     ORDER BY p.post_date DESC, p.ID DESC",
                $gt_slugs, $offset, $fetch_limit, $pass
            );
            if ($read_only && null === $posts) return self::task_read_error();
            list($posts, $posts_has_more) = self::paginate_task_rows((array) $posts, $per_page);
            $source_has_more[] = $posts_has_more;
            // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
            if (!empty($posts)) {
                // Titles plus post and meta caches in two batched queries, so
                // the get_permalink() calls below hit cache instead of firing a
                // get_post() per row (N+1 at 1000 posts).
                $posts = self::with_task_titles($posts, $release);
                $pages = array();
                $completed_count = 0;
                foreach ($posts as $p) {
                    $task_id = 'grp_missing_titles_' . $p->ID;
                    $is_done = in_array($task_id, $completed_ids);
                    if ($is_done) $completed_count++;
                    $pages[] = array(
                        'post_id'   => $p->ID,
                        'title'     => $p->post_title,
                        'path'      => str_replace(home_url(), '', get_permalink($p->ID)),
                        'edit_url'  => self::task_url('edit', array('post' => $p->ID, 'focus' => 'meta_title')),
                        'task_id'   => $task_id,
                        'completed' => $is_done,
                    );
                }
                $grouped[] = array(
                    'group_id'        => 'grp_missing_titles',
                    'title'           => tamrank__('task_missing_title', 'Missing meta title'),
                    'description'     => tamrank__('task_missing_title_desc', 'Pages without a meta title rank up to 40% lower in search results. Add a unique meta title to each page.'),
                    'category'        => 'META SEO',
                    'cat_slug'        => 'meta-seo',
                    'priority'        => tamrank__('priority_high', 'high'),
                    'time'            => 2,
                    'url'             => self::task_url('audit', array('issue' => 'missing_title')),
                    'source'          => 'tamrank',
                    'pages'           => $pages,
                    'completed_count' => $completed_count,
                    'total_count'     => count($pages),
                    'all_completed'   => $completed_count >= count($pages),
                    'pagination'      => array('page' => $page, 'per_page' => $per_page, 'has_more' => $posts_has_more),
                );
            }
        }

        // --- GROUPED: Missing meta descriptions ---
        if ($read_only || $dashboard_data['missing_descriptions'] > 0) {
            // Direct query on core posts/postmeta tables; admin-context read, caching not applicable; only table identifiers, a runtime-built %s placeholder list and the $gt_excl clause (intval'd IDs) are interpolated; user values use prepare() placeholders. ReplacementsWrongNumber cannot count a runtime-built IN() list, so the spread argument always looks short to it.
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table/placeholder identifiers and the $gt_excl clause (built from intval'd IDs) are interpolated; user values bound via prepare()
            $posts = self::task_list_rows(
                'descs',
                "SELECT DISTINCT p.ID, p.post_date FROM {$wpdb->posts} p
                     LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_tam_rank_meta_description'
                     WHERE p.post_type IN ({$gt_placeholders}) AND p.post_status = 'publish'
                     {$gt_excl}
                     AND (pm.meta_value IS NULL OR pm.meta_value = '')
                     ORDER BY p.post_date DESC, p.ID DESC",
                $gt_slugs, $offset, $fetch_limit, $pass
            );
            if ($read_only && null === $posts) return self::task_read_error();
            list($posts, $descs_has_more) = self::paginate_task_rows((array) $posts, $per_page);
            $source_has_more[] = $descs_has_more;
            // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
            if (!empty($posts)) {
                $posts = self::with_task_titles($posts, $release);
                $pages = array();
                $completed_count = 0;
                foreach ($posts as $p) {
                    $task_id = 'grp_missing_descs_' . $p->ID;
                    $is_done = in_array($task_id, $completed_ids);
                    if ($is_done) $completed_count++;
                    $pages[] = array(
                        'post_id'   => $p->ID,
                        'title'     => $p->post_title,
                        'path'      => str_replace(home_url(), '', get_permalink($p->ID)),
                        'edit_url'  => self::task_url('edit', array('post' => $p->ID, 'focus' => 'meta_description')),
                        'task_id'   => $task_id,
                        'completed' => $is_done,
                    );
                }
                $grouped[] = array(
                    'group_id'        => 'grp_missing_descs',
                    'title'           => tamrank__('task_missing_desc', 'Missing meta description'),
                    'description'     => tamrank__('task_missing_desc_desc', 'A good meta description increases your click-through rate (CTR) by an average of 5.8%. Add a description to each page.'),
                    'category'        => 'META SEO',
                    'cat_slug'        => 'meta-seo',
                    'priority'        => tamrank__('priority_high', 'high'),
                    'time'            => 2,
                    'url'             => self::task_url('audit', array('issue' => 'missing_description')),
                    'source'          => 'tamrank',
                    'pages'           => $pages,
                    'completed_count' => $completed_count,
                    'total_count'     => count($pages),
                    'all_completed'   => $completed_count >= count($pages),
                    'pagination'      => array('page' => $page, 'per_page' => $per_page, 'has_more' => $descs_has_more),
                );
            }
        }

        // --- GROUPED: Outdated content ---
        if ($pass && isset(self::$task_pass['memo']['flagged'])) {
            $flagged_ids = self::$task_pass['memo']['flagged'];
        } else {
            $flagged_ids = TamRank_Outdated_Scanner::get_flagged_post_ids();
            if ($read_only && (!is_array($flagged_ids) || !empty($wpdb->last_error))) return self::task_read_error();
            if ($pass) self::$task_pass['memo']['flagged'] = $flagged_ids;
        }
        if (!empty($flagged_ids)) {
            // Stable across source batches, even when SQL returns equal dates.
            sort($flagged_ids, SORT_NUMERIC);
            $flagged_ids = array_slice($flagged_ids, $offset, $fetch_limit);
            list($flagged_ids, $outdated_has_more) = self::paginate_task_rows($flagged_ids, $per_page);
            $source_has_more[] = $outdated_has_more;
            self::prime_task_posts($flagged_ids, $release);
            $field_labels = array(
                'title' => tamrank__('field_title', 'Title'), 'meta_title' => tamrank__('field_meta_title', 'Meta title'),
                'description' => tamrank__('field_meta_description', 'Meta description'), 'slug' => 'URL', 'content' => tamrank__('field_content', 'Content'),
            );
            $pages = array();
            $completed_count = 0;
            foreach ($flagged_ids as $post_id) {
                $task_id = 'outdated_' . $post_id;
                $is_done = in_array($task_id, $completed_ids);
                if ($is_done) $completed_count++;

                $detections = TamRank_Outdated_Scanner::get_detections($post_id);
                $by_field = array();
                foreach ($detections as $det) {
                    $by_field[$det['field']][] = (int) $det['year'];
                }
                $parts = array();
                foreach ($by_field as $field => $years) {
                    $label = isset($field_labels[$field]) ? $field_labels[$field] : $field;
                    $parts[] = $label . ': ' . implode(', ', array_unique($years));
                }

                // Land on the field that carries the stale year. The scanner
                // names its own fields, so the map is a translation and not a
                // guess; anything unexpected falls back to the post title,
                // where an outdated year most often sits.
                $focus_map = array(
                    'title'       => 'title',
                    'meta_title'  => 'meta_title',
                    'description' => 'meta_description',
                    'slug'        => 'slug',
                    'content'     => 'content',
                );
                $first_field = key($by_field);
                $focus_field = isset($focus_map[$first_field]) ? $focus_map[$first_field] : 'title';
                $pages[] = array(
                    'post_id'   => $post_id,
                    'title'     => get_the_title($post_id),
                    'path'      => str_replace(home_url(), '', get_permalink($post_id)),
                    'edit_url'  => self::task_url('edit', array('post' => $post_id, 'focus' => $focus_field)),
                    'task_id'   => $task_id,
                    'completed' => $is_done,
                    'detail'    => implode(' · ', $parts),
                );
            }
            $grouped[] = array(
                'group_id'        => 'grp_outdated',
                'action_label'    => tamrank__('view', 'Review'),
                'title'           => tamrank__('task_outdated_content', 'Review older year references'),
                'description'     => tamrank__('task_outdated_content_desc', 'Older year references were found. Check whether they are still correct before updating them; historical references may be intentional.'),
                'category'        => tamrank__('category_outdated', 'OUTDATED'),
                'cat_slug'        => 'verouderd',
                'priority'        => tamrank__('priority_high', 'high'),
                'time'            => 3,
                'url'             => self::task_url('audit', array('issue' => 'outdated')),
                'source'          => 'tamrank',
                'pages'           => $pages,
                'completed_count' => $completed_count,
                'total_count'     => count($pages),
                'all_completed'   => $completed_count >= count($pages),
                'pagination'      => array('page' => $page, 'per_page' => $per_page, 'has_more' => $outdated_has_more),
            );
        }

        // --- GROUPED: Broken links (404) ---
        // A 404 the user already fixed with an active redirect is not a task any
        // more, so it is filtered out of the list *and* out of the count in the
        // title. Filtered, never deleted: the log stays complete as history, and
        // switching the rule off brings the task straight back.
        $table_404 = $wpdb->prefix . 'tam_rank_404_log';
        $unresolved_404 = class_exists('TamRank_404_Resolution')
            ? ' WHERE ' . TamRank_404_Resolution::unresolved_sql_for_column('url')
            : '';
        // Flagged scanner noise (TamRank_404_Noise) is never a task.
        if (class_exists('TamRank_404_Noise')) {
            $unresolved_404 .= ('' === $unresolved_404 ? ' WHERE ' : ' AND ') . TamRank_404_Noise::real_sql();
        }
        // Direct query on a custom plugin table (wp_tam_rank_404_log); admin-context read, caching not applicable; only the prefix-built table identifier and the plugin's own resolution predicate are interpolated and there is no user input to bind via prepare().
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- prefix-built table identifier only; no user input to bind
        // Within a read-only pass a list that already ended stays ended: the
        // aggregate over the whole log is not re-run for every later page.
        $skip_404     = $pass && !empty(self::$task_pass['done']['404']);
        $broken_links = $skip_404 ? array() : $wpdb->get_results(
            $wpdb->prepare(
                "SELECT url, COUNT(*) as hits, MAX(timestamp) as last_hit
             FROM {$table_404}{$unresolved_404}
             GROUP BY url
             ORDER BY hits DESC, url ASC
             LIMIT %d OFFSET %d",
                $fetch_limit,
                $offset
            )
        );
        // A skipped query leaves last_error from whatever ran before; only check a query that ran.
        if ($read_only && !$skip_404 && (!is_array($broken_links) || $wpdb->last_error !== '')) return self::task_read_error();
        list($broken_links, $broken_has_more) = self::paginate_task_rows((array) $broken_links, $per_page);
        $source_has_more[] = $broken_has_more;
        if ($pass && !$broken_has_more) self::$task_pass['done']['404'] = true;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // A pattern rule cannot be resolved in SQL, so the regex step runs here
        // over the rows we are about to show — at most 50, and only on a site
        // that actually has active regex rules.
        if (!empty($broken_links) && class_exists('TamRank_404_Resolution')) {
            $urls = wp_list_pluck($broken_links, 'url');
            $open_urls = $read_only ? TamRank_404_Resolution::drop_regex_resolved_read_only($urls)
                : TamRank_404_Resolution::drop_regex_resolved($urls);
            if ($read_only && is_wp_error($open_urls)) return $open_urls;
            $still_broken = array_flip($open_urls);
            $broken_links = array_values(array_filter($broken_links, function ($link) use ($still_broken) {
                return isset($still_broken[$link->url]);
            }));
        }

        if (!empty($broken_links)) {
            $pages = array();
            $completed_count = 0;
            foreach ($broken_links as $link) {
                $task_id = 'grp_404_' . md5($link->url);
                $is_done = in_array($task_id, $completed_ids);
                if ($is_done) $completed_count++;
                $pages[] = array(
                    'post_id'   => 0,
                    'title'     => $link->url,
                    'url'       => $link->url,
                    'path'      => $link->hits . 'x ' . tamrank__('seen', 'seen'),
                    'edit_url'  => self::task_url('404', array('url' => $link->url)),
                    'task_id'   => $task_id,
                    'completed' => $is_done,
                );
            }
            $grouped[] = array(
                'group_id'        => 'grp_404',
                'title_format'    => tamrank__('task_broken_links', 'Review and fix %d broken link(s)'),
                'description'     => tamrank__('task_broken_links_desc', 'Broken links create a bad user experience and hurt your SEO. Set up redirects or remove the links.'),
                'category'        => tamrank__('category_technical', 'TECHNICAL'),
                'cat_slug'        => 'technisch',
                'priority'        => tamrank__('priority_high', 'high'),
                'time'            => 3,
                'url'             => self::task_url('404', array('since' => self::last_signal_scan_ts())),
                'source'          => 'tamrank',
                'pages'           => $pages,
                'completed_count' => $completed_count,
                'total_count'     => count($pages),
                'all_completed'   => $completed_count >= count($pages),
                'pagination'      => array('page' => $page, 'per_page' => $per_page, 'has_more' => $broken_has_more),
            );
        }

        // --- GROUPED: Images missing alt text ---
        // The mime prefix rides along as a placeholder rather than sitting in
        // the query text. Until 1.3.10 this query ran without prepare(), so the
        // literal LIKE 'image/%' was fine; the moment paging added %d/%s it
        // became a wildcard inside a prepared statement, which Plugin Check
        // flags. esc_like() is a no-op on 'image/' (it holds no wildcards), so
        // the pattern MySQL sees is unchanged.
        // Only images the site owner can actually change: see alt_task_scope().
        list($alt_scope_sql, $alt_scope_args) = self::alt_task_scope();
        // Direct query on core posts/postmeta tables; admin-context read, caching not applicable. Only table identifiers and the scope fragment (fixed SQL plus a runtime-built %s list) are interpolated; post types go through prepare(). ReplacementsWrongNumber cannot count that runtime-built list.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $images_no_alt = self::task_list_rows(
            'alt',
            "SELECT DISTINCT p.ID, p.post_title, p.guid, p.post_date FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_wp_attachment_image_alt'
             WHERE p.post_type = 'attachment'
             AND p.post_mime_type LIKE %s
             AND (pm.meta_value IS NULL OR pm.meta_value = '')
             AND {$alt_scope_sql}
             ORDER BY p.post_date DESC, p.ID DESC",
            array_merge(array($wpdb->esc_like('image/') . '%'), $alt_scope_args), $offset, $fetch_limit, $pass
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ($read_only && null === $images_no_alt) return self::task_read_error();
        list($images_no_alt, $images_has_more) = self::paginate_task_rows((array) $images_no_alt, $per_page);
        $source_has_more[] = $images_has_more;
        if (!empty($images_no_alt)) {
            // Prime caches so get_attached_file() (reads _wp_attached_file meta)
            // hits cache instead of one meta query per image row.
            self::prime_task_posts(wp_list_pluck($images_no_alt, 'ID'), $release);
            $pages = array();
            $completed_count = 0;
            foreach ($images_no_alt as $img) {
                if (!isset($img->guid)) {
                    // A pass row carries the ID only: title and guid come from
                    // the post just primed, the same raw columns.
                    $img_post = get_post((int) $img->ID);
                    $img->post_title = $img_post instanceof WP_Post ? $img_post->post_title : '';
                    $img->guid = $img_post instanceof WP_Post ? $img_post->guid : '';
                }
                $task_id = 'grp_alt_' . $img->ID;
                $is_done = in_array($task_id, $completed_ids);
                if ($is_done) $completed_count++;
                $filename = basename(get_attached_file($img->ID) ?: $img->guid);
                $pages[] = array(
                    'post_id'   => $img->ID,
                    'title'     => $img->post_title ?: $filename,
                    'path'      => $filename,
                    'edit_url'  => self::task_url('edit', array('post' => $img->ID)),
                    'task_id'   => $task_id,
                    'completed' => $is_done,
                );
            }
            $grouped[] = array(
                'group_id'        => 'grp_alt_images',
                'title_format'    => tamrank__('task_missing_alt', 'Alt text missing on %d image(s)'),
                'description'     => tamrank__('task_missing_alt_desc', 'Images without alt text are bad for accessibility and SEO. Add a descriptive alt text to each image.'),
                'category'        => tamrank__('category_image', 'IMAGE'),
                'cat_slug'        => 'afbeelding',
                'priority'        => tamrank__('priority_medium', 'medium'),
                'time'            => 1,
                'url'             => self::task_url('settings', array('tab' => 'technical', 'anchor' => 'tr-alt-bulk-panel')),
                'source'          => 'tamrank',
                'pages'           => $pages,
                'completed_count' => $completed_count,
                'total_count'     => count($pages),
                'all_completed'   => $completed_count >= count($pages),
                'pagination'      => array('page' => $page, 'per_page' => $per_page, 'has_more' => $images_has_more),
            );
        }

        // --- GROUPED: Missing focus keyword ---
        // Direct query on core posts/postmeta tables; admin-context read, caching not applicable; only table identifiers, a runtime-built %s placeholder list and the $gt_excl clause (intval'd IDs) are interpolated; user values use prepare() placeholders. ReplacementsWrongNumber cannot count a runtime-built IN() list, so the spread argument always looks short to it.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table/placeholder identifiers and the $gt_excl clause (built from intval'd IDs) are interpolated; user values bound via prepare()
        $posts_no_keyword = self::task_list_rows(
            'keyword',
            "SELECT DISTINCT p.ID, p.post_date FROM {$wpdb->posts} p
                 LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_tam_rank_focus_keyword'
                 WHERE p.post_type IN ({$gt_placeholders}) AND p.post_status = 'publish'
                 {$gt_excl}
                 AND (pm.meta_value IS NULL OR pm.meta_value = '')
                 ORDER BY p.post_date DESC, p.ID DESC",
            $gt_slugs, $offset, $fetch_limit, $pass
        );
        if ($read_only && null === $posts_no_keyword) return self::task_read_error();
        list($posts_no_keyword, $keyword_has_more) = self::paginate_task_rows((array) $posts_no_keyword, $per_page);
        $source_has_more[] = $keyword_has_more;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if (!empty($posts_no_keyword)) {
            $posts_no_keyword = self::with_task_titles($posts_no_keyword, $release);
            $pages = array();
            $completed_count = 0;
            foreach ($posts_no_keyword as $p) {
                $task_id = 'grp_missing_keyword_' . $p->ID;
                $is_done = in_array($task_id, $completed_ids);
                if ($is_done) $completed_count++;
                $pages[] = array(
                    'post_id'   => $p->ID,
                    'title'     => $p->post_title,
                    'path'      => str_replace(home_url(), '', get_permalink($p->ID)),
                    'edit_url'  => self::task_url('edit', array('post' => $p->ID, 'focus' => 'focus_keyword')),
                    'task_id'   => $task_id,
                    'completed' => $is_done,
                );
            }
            $grouped[] = array(
                'group_id'        => 'grp_missing_keyword',
                'title_format'    => tamrank__('task_missing_keyword', 'Missing focus keyword on %d page(s)'),
                'description'     => tamrank__('task_missing_keyword_desc', 'A focus keyword helps TamRank check content against your chosen topic. It is an internal analysis setting, not a Google ranking factor.'),
                'category'        => 'META SEO',
                'cat_slug'        => 'meta-seo',
                'priority'        => tamrank__('priority_medium', 'medium'),
                'time'            => 1,
                'url'             => self::task_url('audit', array('issue' => 'missing_keyword')),
                'source'          => 'tamrank',
                'pages'           => $pages,
                'completed_count' => $completed_count,
                'total_count'     => count($posts_no_keyword),
                'all_completed'   => $completed_count >= count($posts_no_keyword),
                'pagination'      => array('page' => $page, 'per_page' => $per_page, 'has_more' => $keyword_has_more),
            );
        }

        // --- GROUPED: Missing internal links ---
        $site_url = home_url();
        // A link counts as internal when it names the site host OR is
        // root-relative (href="/pad/"). Root-relative links are the norm in
        // hand-written and AI content and never carry the host, so without the
        // second and third pattern every such page landed on this list. Same
        // three patterns as TamRank_Audit_Page::posts_without_internal_links().
        // Known looseness: a protocol-relative external link (href="//cdn...")
        // also matches href="/ and keeps a page off the list.
        // Direct query on the core posts table; admin-context read, caching not applicable; only the table identifier and a runtime-built %s placeholder list are interpolated; user values use prepare() placeholders. ReplacementsWrongNumber cannot count a runtime-built IN() list, so the spread argument always looks short to it.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table/placeholder identifiers only; user values bound via prepare()
        $posts_no_links = self::task_list_rows(
            'links',
            "SELECT DISTINCT p.ID, p.post_title, p.post_date FROM {$wpdb->posts} p
                 WHERE p.post_type IN ({$gt_placeholders}) AND p.post_status = 'publish'
                 AND p.post_content NOT LIKE %s
                 AND p.post_content NOT LIKE %s
                 AND p.post_content NOT LIKE %s
                 AND CHAR_LENGTH(p.post_content) > 300
                 ORDER BY p.post_date DESC, p.ID DESC",
            array_merge($gt_slugs, array('%<a %href=%' . $wpdb->esc_like(wp_parse_url($site_url, PHP_URL_HOST)) . '%', '%<a %href="/%', "%<a %href='/%")), $offset, $fetch_limit, $pass
        );
        if ($read_only && null === $posts_no_links) return self::task_read_error();
        list($posts_no_links, $links_has_more) = self::paginate_task_rows((array) $posts_no_links, $per_page);
        $source_has_more[] = $links_has_more;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if (!empty($posts_no_links)) {
            // A pass row carries the ID only; its title comes from the same
            // batched post load the permalinks below need (raw post_title).
            $posts_no_links = isset($posts_no_links[0]->post_title) ? $posts_no_links : self::with_task_titles($posts_no_links, $release);
            self::prime_task_posts(wp_list_pluck($posts_no_links, 'ID'), $release);
            $pages = array();
            $completed_count = 0;
            foreach ($posts_no_links as $p) {
                $task_id = 'grp_no_internal_links_' . $p->ID;
                $is_done = in_array($task_id, $completed_ids);
                if ($is_done) $completed_count++;
                $pages[] = array(
                    'post_id'   => $p->ID,
                    'title'     => $p->post_title,
                    'path'      => str_replace(home_url(), '', get_permalink($p->ID)),
                    'edit_url'  => self::task_url('edit', array('post' => $p->ID, 'focus' => 'content')),
                    'task_id'   => $task_id,
                    'completed' => $is_done,
                );
            }
            $grouped[] = array(
                'group_id'        => 'grp_no_internal_links',
                'title_format'    => tamrank__('task_no_internal_links', 'Add internal links to %d page(s)'),
                'description'     => tamrank__('task_no_internal_links_desc', 'These pages link nowhere on your own site. Add links to your other pages so Google and visitors can click through.'),
                'category'        => tamrank__('category_content', 'CONTENT'),
                'cat_slug'        => 'content',
                'priority'        => tamrank__('priority_high', 'high'),
                'time'            => 2,
                'url'             => self::task_url('audit', array('issue' => 'no_internal_links')),
                'source'          => 'tamrank',
                'pages'           => $pages,
                'completed_count' => $completed_count,
                'total_count'     => count($posts_no_links),
                'all_completed'   => $completed_count >= count($posts_no_links),
                'pagination'      => array('page' => $page, 'per_page' => $per_page, 'has_more' => $links_has_more),
            );
        }

        // --- GROUPED: Orphan pages (no incoming internal links) ---
        // The mirror image of the task above. That one is about pages that
        // link nowhere; this one is about pages nothing links to -- a page can
        // be either, both, or neither, and the fix is the other way round (you
        // edit some other page). Counted straight off the link-graph snapshot,
        // the same source the audit's Orphans tab renders, so the number on the
        // card and the number in the table cannot drift.
        //
        // Only real orphans (0 inbound), never the weak ones the tab also
        // lists, and never the ones the user parked -- get_orphans() applies
        // exactly that filter. Uncertain ones (builder pages not read yet may
        // link there) stay out too: get_certain_orphans(). No snapshot means no card at all: an unscanned
        // site is not a site with zero orphans, and a task list is the wrong
        // place to start a scan from.
        // One read of the snapshot for the profiles below: get_link_profile()
        // unserializes the whole graph per call (9.6 ms at 30k posts, up to
        // 51 calls per render; 1.3.14 P7).
        // Within a read-only pass the graph is unpacked once (3 MB serialized
        // at 20k posts, twice per page before) and only the orphans' own
        // profiles are kept for the later pages.
        if ($pass && isset(self::$task_pass['memo']['orphans'])) {
            list($lg_orphan_ids, $lg_profiles) = self::$task_pass['memo']['orphans'];
        } else {
            $lg_snapshot   = class_exists('TamRank_Link_Graph') ? TamRank_Link_Graph::get_snapshot() : null;
            $lg_profiles   = ($lg_snapshot && isset($lg_snapshot['link_profiles']) && is_array($lg_snapshot['link_profiles'])) ? $lg_snapshot['link_profiles'] : array();
            $lg_orphan_ids = null !== $lg_snapshot
                ? TamRank_Link_Graph::get_certain_orphans()
                : array();
            unset($lg_snapshot);
            if ($pass) {
                $lg_profiles = array_intersect_key($lg_profiles, array_flip(array_map('intval', $lg_orphan_ids)));
                self::$task_pass['memo']['orphans'] = array($lg_orphan_ids, $lg_profiles);
            }
        }
        $lg_profile_of = function ($id) use ($lg_profiles) {
            $id = (int) $id;
            return (isset($lg_profiles[$id]) && is_array($lg_profiles[$id])) ? $lg_profiles[$id] : null;
        };
        if (!empty($lg_orphan_ids)) {
            // Lower urgency only when every orphan is reachable via the menu,
            // footer or sidebar. Decided on the whole list, not on this
            // page of it, so every page of the task source agrees.
            $orphans_priority = tamrank__('priority_high', 'high');
            $lg_all_navigation = true;
            foreach ($lg_orphan_ids as $orphan_id) {
                $orphan_profile = $lg_profile_of($orphan_id);
                if (!$orphan_profile || 'navigation_only' !== $orphan_profile['kind']) {
                    $lg_all_navigation = false;
                    break;
                }
            }
            if ($lg_all_navigation) {
                $orphans_priority = tamrank__('priority_low', 'Low');
            }
            $lg_orphan_ids = array_slice($lg_orphan_ids, $offset, $fetch_limit);
            list($lg_orphan_ids, $orphans_has_more) = self::paginate_task_rows($lg_orphan_ids, $per_page);
            $source_has_more[] = $orphans_has_more;
            self::prime_task_posts($lg_orphan_ids, $release);
            $orphan_pages   = array();
            $completed_count = 0;
            foreach ($lg_orphan_ids as $orphan_id) {
                $orphan_post = get_post($orphan_id);
                // The snapshot is a scan result and can outlive the post it
                // names: skip anything unpublished, exactly as the tab does.
                if (!$orphan_post || 'publish' !== $orphan_post->post_status) {
                    continue;
                }
                $task_id = 'grp_orphans_' . $orphan_id;
                $is_done = in_array($task_id, $completed_ids);
                if ($is_done) $completed_count++;
                // orphan_kind / orphan_urgency / orphan_reason are additive:
                // null on a snapshot from before scan_version 4.
                $orphan_profile = $lg_profile_of($orphan_id);
                $orphan_pages[] = array(
                    'post_id'        => (int) $orphan_id,
                    'title'          => get_the_title($orphan_post),
                    'path'           => str_replace(home_url(), '', get_permalink($orphan_id)),
                    'edit_url'       => self::task_url('edit', array('post' => $orphan_id)),
                    'task_id'        => $task_id,
                    'completed'      => $is_done,
                    'orphan_kind'    => $orphan_profile ? $orphan_profile['kind'] : null,
                    'orphan_urgency' => $orphan_profile ? $orphan_profile['urgency'] : null,
                    'orphan_reason'  => $orphan_profile ? TamRank_Link_Graph::describe_profile($orphan_profile) : null,
                );
            }
            if (!empty($orphan_pages)) {
                $grouped[] = array(
                    'group_id'        => 'grp_orphans',
                    'title_format'    => tamrank__('task_orphans', '%d page(s) with no incoming links'),
                    'description'     => tamrank__('task_orphans_desc', 'No other page on your site links to these. Add a link from a related page so Google and visitors can reach them.'),
                    'category'        => tamrank__('category_content', 'CONTENT'),
                    'cat_slug'        => 'content',
                    'priority'        => $orphans_priority,
                    'time'            => 2,
                    'url'             => self::task_url('orphans'),
                    'source'          => 'tamrank',
                    'pages'           => $orphan_pages,
                    'completed_count' => $completed_count,
                    'total_count'     => count($orphan_pages),
                    'all_completed'   => $completed_count >= count($orphan_pages),
                    'pagination'      => array('page' => $page, 'per_page' => $per_page, 'has_more' => $orphans_has_more),
                );
            }
        }

        // --- SINGLETONS ---
        $descriptions = array(
            'meta_title_homepage'    => tamrank__('task_desc_meta_title_homepage', 'Go to your homepage in the editor and fill in a meta title in the TamRank SEO panel.'),
            'focus_keyword_homepage' => tamrank__('task_desc_focus_keyword_homepage', 'Choose a focus keyword for your homepage in the TamRank SEO panel.'),
            'enable_schema'          => tamrank__('task_desc_configure_schema', 'Fill in your business details on the Schema page so TamRank can build a complete Organization graph.'),
            'check_sitemap'          => tamrank__('task_desc_check_sitemap', 'Check if your XML sitemap is correctly configured.'),
            'run_pagespeed'          => tamrank__('task_desc_run_pagespeed', 'Run a PageSpeed test to measure load times.'),
            'internal_links'         => tamrank__('task_desc_internal_links', 'Add internal links to important pages.'),
        );

        $quick_wins = self::get_quick_wins_checklist($dashboard_data, $read_only);
        foreach ($quick_wins as $win) {
            // Skip items that are now grouped tasks
            if ($win['id'] === 'alt_text_images') continue;
            if (strpos($win['id'], 'meta_desc_') === 0) continue;

            $cat_raw = $win['category'];
            $cat_slug = sanitize_title(strtolower($cat_raw));
            if ($cat_slug === 'meta') $cat_slug = 'meta-seo';
            if ($cat_slug === 'image') $cat_slug = 'afbeelding';
            if ($cat_slug === 'speed') $cat_slug = 'snelheid';
            if ($cat_slug === 'technical') $cat_slug = 'technisch';

            $singletons[] = array(
                'id'          => $win['id'],
                'title'       => $win['title'],
                'description' => isset($descriptions[$win['id']]) ? $descriptions[$win['id']] : '',
                'category'    => $cat_raw,
                'cat_slug'    => $cat_slug,
                'priority'    => 'middel',
                'time'        => $win['time'],
                'url'         => $win['url'] ?? '',
                'source'      => 'tamrank',
                'completed'   => in_array($win['id'], $completed_ids),
            );
        }

        // Manual tasks
        $manual_tasks = get_option('tam_rank_manual_tasks', array());
        foreach ($manual_tasks as $manual) {
            $prio = in_array($manual['priority'] ?? '', array('hoog', 'middel', 'laag')) ? $manual['priority'] : 'middel';
            $singletons[] = array(
                'id'          => $manual['id'],
                'title'       => $manual['title'],
                'description' => $manual['description'] ?? '',
                'category'    => __('TASK', 'tam-rank'),
                'cat_slug'    => 'taak',
                'priority'    => $prio,
                'time'        => 0,
                'url'         => self::manual_task_url($manual['page'] ?? ''),
                'source'      => 'manual',
                'page_ref'    => $manual['page'] ?? '',
                'completed'   => in_array($manual['id'], $completed_ids),
            );
        }

        foreach ($grouped as &$group) {
            if (isset($group['title_format'])) $group['title'] = sprintf($group['title_format'], $group['total_count']);
        }
        unset($group);
        foreach ((array) $release as $group => $released_ids) {
            // Plain cache deletes, not clean_post_cache(): nothing changed, so
            // no hooks fire; only the entries this call added go, per group.
            foreach ((array) $released_ids as $released_id) {
                wp_cache_delete((int) $released_id, $group);
            }
        }
        $has_more = in_array(true, $source_has_more, true);
        if ($pass) {
            // The walk is over after its last page; until then the next page
            // continues it. Anything else starts over (task_pass_begin()).
            if ($has_more) {
                self::$task_pass['next'] = $page + 1;
            } else {
                self::$task_pass = null;
            }
        }
        return array(
            'grouped'    => $grouped,
            'singletons' => $singletons,
            'page'       => $page,
            'per_page'   => $per_page,
            'has_more'   => $has_more,
        );
    }

    /**
     * State of the read-only walk in this request, or null. Holds per list the
     * full ordered ID list (strings, as $wpdb returns them), which lists already
     * ended, and the outdated/orphan inputs that do not depend on the page.
     *
     * @var array|null
     */
    private static $task_pass = null;

    /**
     * Join or start a read-only walk over the task source.
     *
     * Page 1 starts a walk; page n continues one only when the previous call in
     * this request was page n-1 of a walk with the same page size and the same
     * list definition (post types, exclusions, image scope). Any other request
     * (a page out of turn, a different page size, changed exclusions) drops the
     * walk and is answered by the plain LIMIT/OFFSET queries, exactly as before.
     *
     * Each list keeps ORDER BY post_date DESC, ID DESC, a total order, so slicing
     * the full list gives the same rows as LIMIT/OFFSET on unchanged data. A
     * walk is one request; data written in between pages is not seen by the
     * later pages of that walk (PRO already treats a walk as one snapshot).
     *
     * @param int    $page     Requested page.
     * @param int    $per_page Page size.
     * @param string $key      Hash of the list definition.
     * @return bool Whether this call is part of a walk.
     */
    private static function task_pass_begin($page, $per_page, $key)
    {
        $key .= ':' . $per_page;
        if (1 === $page) {
            self::$task_pass = array('key' => $key, 'next' => 1, 'ids' => array(), 'done' => array(), 'memo' => array());
        }
        if (!is_array(self::$task_pass) || self::$task_pass['key'] !== $key || self::$task_pass['next'] !== $page) {
            self::$task_pass = null;
            return false;
        }
        return true;
    }

    /**
     * One page (per_page + 1 rows) of a post-list task source.
     *
     * Outside a walk: the query with LIMIT/OFFSET appended, as before. Inside a
     * walk: the same query without the limit, once, as an ID list; later pages
     * slice it. Rows inside a walk carry ID only; callers add titles from the
     * primed posts (with_task_titles()).
     *
     * @param string $source   List key within the walk.
     * @param string $sql      Query with placeholders, ending in its ORDER BY; first column ID.
     * @param array  $sql_args prepare() arguments for $sql.
     * @param int    $offset   Row offset of the page.
     * @param int    $limit    per_page + 1.
     * @param bool   $pass     Whether this call is part of a walk.
     * @return array|null Rows, or null when the query failed.
     */
    private static function task_list_rows($source, $sql, array $sql_args, $offset, $limit, $pass)
    {
        global $wpdb;
        // $sql is built by get_grouped_tasks() from table identifiers, runtime-built %s lists and the intval'd exclusion clause; every value goes through prepare() here.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql holds identifiers and placeholders only; values bound via prepare()
        if (!$pass) {
            $rows = $wpdb->get_results($wpdb->prepare($sql . ' LIMIT %d OFFSET %d', ...array_merge($sql_args, array($limit, $offset))));
            return (!is_array($rows) || $wpdb->last_error !== '') ? null : $rows;
        }
        if (!isset(self::$task_pass['ids'][$source])) {
            $ids = $wpdb->get_col($wpdb->prepare($sql, ...$sql_args));
            if (!is_array($ids) || $wpdb->last_error !== '') {
                return null;
            }
            self::$task_pass['ids'][$source] = $ids;
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $rows = array();
        foreach (array_slice(self::$task_pass['ids'][$source], $offset, $limit) as $id) {
            $rows[] = (object) array('ID' => $id);
        }
        return $rows;
    }

    /**
     * Prime posts and their meta; with $release (read-only calls) remember,
     * per cache group, the IDs that were not cached yet, so the caller can let
     * exactly those go again. A post can have its meta cached without the
     * post itself (an earlier get_post_meta()), or the other way round, so
     * each group is checked on its own.
     *
     * @param array      $ids     Post IDs.
     * @param array|null $release array('posts' => IDs, 'post_meta' => IDs) to release, or null to keep everything cached.
     */
    private static function prime_task_posts(array $ids, &$release)
    {
        $ids = array_map('intval', $ids);
        if (is_array($release) && $ids) {
            foreach (array('posts', 'post_meta') as $group) {
                $release[$group] = array_merge(isset($release[$group]) ? (array) $release[$group] : array(), _get_non_cached_ids($ids, $group));
            }
        }
        _prime_post_caches($ids, false, true);
    }

    /**
     * Which attachments the alt-text task may offer: only images whose alt the
     * owner (or an assistant over MCP) can actually change. Mirrors PRO's
     * TamRank_Workflow_Image_Source, so the work queue never lists an image
     * that the image read then refuses:
     *   - the attachment itself is public (inherit/publish, no password);
     *   - it is unattached (parent 0), or its parent is a published, unprotected
     *     post of a type the audit manages.
     * That leaves out a cropped site icon or logo (its parent is another
     * attachment), media on a draft/pending/private/trashed or protected page,
     * and media on an unmanaged type (template, disabled type, gone type).
     *
     * An empty alt stays "IS NULL OR = ''", the comparison PRO uses as well: the
     * column collation decides about trailing spaces (PAD SPACE: '  ' = ''),
     * and both plugins then count the same images.
     *
     * @return array{0:string,1:array} SQL fragment over alias p, and its prepare() args.
     */
    private static function alt_task_scope()
    {
        global $wpdb;
        $types = self::alt_task_parent_types();
        $parent = 'p.post_parent = 0';
        if ($types) {
            $parent .= " OR EXISTS (SELECT 1 FROM {$wpdb->posts} par
                 WHERE par.ID = p.post_parent AND par.post_status = 'publish' AND par.post_password = ''
                 AND par.post_type IN (" . implode(', ', array_fill(0, count($types), '%s')) . '))';
        }
        return array("p.post_status IN ('inherit', 'publish') AND p.post_password = '' AND ({$parent})", $types);
    }

    /**
     * Post types the audit manages, as PRO's workflow page source reads them:
     * only types that are registered now (a saved setting for a type that is
     * gone does not count), and post + page when none is switched on.
     *
     * @return string[]
     */
    private static function alt_task_parent_types()
    {
        $live = array_keys(TamRank_Content_Type_Config::build_defaults()['general']['post_types']);
        $types = array_values(array_intersect(TamRank_Content_Type_Config::get_enabled_audit_slugs(), $live));
        if (!$types) {
            $types = array_values(array_intersect(array('page', 'post'), $live));
        }
        sort($types, SORT_STRING);
        return $types;
    }

    private static function task_read_error()
    {
        return new WP_Error('task_source_read_failed', __('The stored task sources could not be read.', 'tam-rank'), array('status' => 503));
    }

    /**
     * Split a per_page+1 detector result into its public page and has-more bit.
     *
     * @param array $rows     Detector rows.
     * @param int   $per_page Public page size.
     * @return array{0:array,1:bool}
     */
    private static function paginate_task_rows(array $rows, $per_page)
    {
        $has_more = count($rows) > $per_page;
        if ($has_more) {
            $rows = array_slice($rows, 0, $per_page);
        }
        return array($rows, $has_more);
    }

    /**
     * Deferred join for the task lists: their query selects ID and post_date
     * only, which the type_status_date index holds, so the sort over every
     * published post never reads a wp_posts row (1.44 s to 0.69 s per list at
     * 50k posts). The titles of the page that is shown come from one batched
     * post load, which the rows needed anyway for get_permalink().
     *
     * @param array      $rows    Rows with ID (and post_date), in display order.
     * @param array|null $release See prime_task_posts().
     * @return array Same rows, same order, with post_title.
     */
    private static function with_task_titles(array $rows, &$release = null)
    {
        if (empty($rows)) {
            return $rows;
        }
        self::prime_task_posts(wp_list_pluck($rows, 'ID'), $release);
        foreach ($rows as $row) {
            $post            = get_post((int) $row->ID);
            $row->post_title = $post instanceof WP_Post ? $post->post_title : '';
        }
        return $rows;
    }

    /**
     * Render unified SEO Tasks section — priority cards + other tasks
     */
    private static function render_seo_tasks_section($task_data, $priority_data = array())
    {
        $grouped    = $task_data['grouped'];
        $singletons = $task_data['singletons'];

        $priority_cards      = $priority_data['cards'] ?? array();
        $has_gsc             = $priority_data['has_gsc'] ?? false;

        // A priority card is the same underlying issue as one of the grouped
        // tasks, so its "View all" belongs on that group's filtered list. PRO's
        // priority engine sets fix_url to the top page's editor, which is right
        // for a one-page card but drops the user in a single post when the card
        // covers many; look the group up by group_id and keep fix_url as the
        // fallback for cards without a matching group.
        $group_urls = array();
        foreach ($grouped as $g) {
            if (!empty($g['group_id']) && !empty($g['url'])) {
                $group_urls[$g['group_id']] = $g['url'];
            }
        }

        $layout = TamRank_Task_Source_Provider::layout($task_data, $priority_data);
        $active_grouped = $layout['active_grouped'];
        $done_grouped = $layout['done_grouped'];
        $active_singletons = $layout['active_singletons'];
        $done_singletons = $layout['done_singletons'];

        $other_count = count($active_grouped) + count($active_singletons);
        // The rows the list shows: priority cards plus every group and
        // singleton that is not folded into one. A group promoted to a card
        // is that card, and a card without a group (a PRO-own source) is a
        // row of its own, so counting $grouped + $singletons missed it.
        $total_cards = count($priority_cards) + count($active_grouped) + count($done_grouped)
            + count($active_singletons) + count($done_singletons);

        // The header chip counts the open pages of every group, but groups
        // promoted to a priority card are left out of the list below, so the
        // client-side recount cannot see them. Carry their open count on the
        // list (same formula as the chip) for updateOpenTasksChip() to add.
        $excluded_group_ids = $priority_data['excluded_group_ids'] ?? array();
        $unlisted_open_count = 0;
        // The open page task IDs of those same groups. A priority card is the
        // group's open pages under another heading, so ticking the card
        // completes exactly these through the same store the per-page
        // checkboxes write to.
        $group_open_ids = array();
        foreach ($grouped as $g) {
            if (in_array($g['group_id'], $excluded_group_ids, true)) {
                $unlisted_open_count += $g['total_count'] - $g['completed_count'];
                foreach ($g['pages'] as $gp) {
                    if (empty($gp['completed']) && !empty($gp['task_id'])) {
                        $group_open_ids[$g['group_id']][] = (string) $gp['task_id'];
                    }
                }
            }
        }

        $gsc_is_connected = class_exists('TamRank_GSC_Connector') && TamRank_GSC_Connector::is_connected();
        // The "Next step" card owns the connect prompt wherever it exists:
        // while it shows, this bar would repeat it, and closing the card hides
        // both for good (Sam, 27 Oct 2026). The grey line in the score card
        // stays as the one quiet way in. Only a dashboard without the card
        // still gets the bar.
        $next_step_owns_gsc = tam_rank_can_use_feature('gsc_dashboard_basic') && class_exists('TamRank_GSC_Connector');
        $show_gsc_hint = !$gsc_is_connected && !empty($priority_cards) && !$next_step_owns_gsc;
        $show_tasks_divider = !empty($priority_cards) && ($other_count > 0 || !empty($done_grouped) || !empty($done_singletons));

        // Collapsed, the list shows its first 8 children, hint and divider
        // included (.tam-task-card:nth-child(n+9) in tamrank-dashboard.css).
        // "View all tasks" only belongs there when a card falls past them;
        // the JS keeps the same rule after a task is added.
        $list_children = count($priority_cards) + ($show_gsc_hint ? 1 : 0) + ($show_tasks_divider ? 1 : 0)
            + count($active_grouped) + count($active_singletons) + count($done_grouped) + count($done_singletons);
        $has_hidden_tasks = $list_children > 8;

        $icon_check   = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6.5 9 17.5 4 12.5"/></svg>';
        $icon_chevron = '<svg class="tam-task-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>';
        $icon_tr      = '<svg width="12" height="12" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="4" y="4" width="32" height="32" rx="8" fill="currentColor" opacity="0.2"/><rect x="10" y="10" width="20" height="5" rx="2" fill="currentColor"/><rect x="15" y="10" width="5" height="20" rx="2" fill="currentColor"/></svg>';
        $icon_pencil  = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>';
        ?>
        <?php
        // The change-tracker count badge + timeline are a PRO feature. FREE ships the
        // tab and the upsell; the PRO change tracker fills the count (filter) and the
        // panel body (action) when it is active.
        $is_pro = function_exists('tam_rank_license_active') && tam_rank_license_active();
        $change_count = (int) apply_filters('tamrank_dashboard_changes_count', 0);
        ?>
        <div class="tam-section tam-seo-tasks-section">
            <div class="tam-section-header">
                <div class="tam-section-title-group">
                    <div class="tam-tasks-tabs">
                        <button class="tam-tasks-tab is-active" data-tab="tasks">
                            <?php tamrank_e('seo_tasks', 'Your SEO Tasks'); ?>
                            <span class="tam-tasks-tab-count"><?php echo esc_html($total_cards); ?></span>
                        </button>
                        <button class="tam-tasks-tab" data-tab="changes">
                            <?php tamrank_e('change_recent', 'Recent Changes'); ?>
                            <?php if ($change_count > 0): ?>
                            <span class="tam-tasks-tab-count"><?php echo esc_html($change_count); ?></span>
                            <?php endif; ?>
                        </button>
                    </div>
                </div>
                <div class="tam-seo-tasks-header-actions">
                    <button class="tam-btn-add-task" id="tam-open-add-task">
                        + <?php tamrank_e('add_task', 'Add task'); ?>
                    </button>
                    <a href="#" class="tam-seo-tasks-view-all"<?php echo $has_hidden_tasks ? '' : ' hidden'; ?>>
                        <?php echo esc_html(sprintf(tamrank__('view_all_tasks', 'View all tasks (%d) →'), $total_cards)); ?>
                    </a>
                </div>
            </div>
<?php
            // The pair of subtitles is what makes the two lists read as two
            // different things: a queue you work through, and a radar you read.
            // It arrives with Kansen & Signalen and leaves with it, whitespace
            // and all, so the dashboard without the section is unchanged.
            // "Weighed on real traffic" is only true when PRO's priority engine
            // answered with cards AND ranked them on Search Console impressions;
            // FREE gets the empty default and weighs nothing, and PRO without
            // GSC weighs on page weight, not traffic.
            if (function_exists('tam_rank_signals_enabled') && tam_rank_signals_enabled()) : ?>
<?php           if (!empty($priority_cards) && $has_gsc) : ?>
            <p class="tam-tasks-subtitle"><?php tamrank_e('tasks_section_subtitle_weighted', 'Your weekly queue, weighed on real traffic.'); ?></p>
<?php           else : ?>
            <p class="tam-tasks-subtitle"><?php tamrank_e('tasks_section_subtitle', 'Your weekly queue.'); ?></p>
<?php           endif; ?>
<?php       endif; ?>

            <!-- Tab: Tasks -->
            <div class="tam-tasks-panel is-active" data-panel="tasks">
            <div class="tam-seo-tasks-list" id="tam-seo-tasks-list" data-unlisted-open-count="<?php echo esc_attr($unlisted_open_count); ?>">
                <?php if (empty($grouped) && empty($singletons) && empty($priority_cards)): ?>
                    <div class="tam-no-tasks">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="var(--tr-color-primary)" stroke-width="1.5">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
                            <polyline points="22 4 12 14.01 9 11.01" />
                        </svg>
                        <h4><?php tamrank_e('looking_good', 'Looking good!'); ?></h4>
                        <p><?php tamrank_e('looking_good_desc', 'No critical issues found. Keep publishing quality content and monitoring your performance.'); ?></p>
                        <a href="<?php echo esc_url(self::task_url('audit')); ?>" class="tr-btn tr-btn--primary tr-btn--sm tam-no-tasks-action">
                            <?php tamrank_e('looking_good_action', 'Run a new SEO audit'); ?> &rarr;
                        </a>
                    </div>
                <?php else: ?>

                    <?php
                    // ── 1. Priority cards (emerald border-left) ──
                    foreach ($priority_cards as $card):
                        $prio_label = $card['priority'] === 'high'
                            ? tamrank__('priority_high', 'High')
                            : tamrank__('priority_medium', 'Medium');
                        $prio_class = $card['priority'] === 'high' ? 'high' : 'medium';
                        // Only a card backed by one of FREE's grouped tasks has
                        // something to complete. Cards PRO builds from its own
                        // sources (PageSpeed, index status, low CTR) carry no
                        // task ID, so they get no checkbox that could not save.
                        $card_task_ids = (!empty($card['group_id']) && !empty($group_open_ids[$card['group_id']]))
                            ? $group_open_ids[$card['group_id']]
                            : array();
                    ?>
                    <div id="tam-task-<?php echo esc_attr($card['group_id'] ?: $card['type']); ?>" tabindex="-1" class="tam-task-card tam-task-card--priority" data-group-id="<?php echo esc_attr($card['group_id']); ?>" data-type="priority"<?php if ($card_task_ids): ?> data-task-ids="<?php echo esc_attr(implode(',', $card_task_ids)); ?>" data-open-count="<?php echo esc_attr(count($card_task_ids)); ?>"<?php endif; ?>>
                        <div class="tam-task-card-header">
                            <div class="tam-task-checkbox-wrap">
                                <?php if ($card_task_ids): ?>
                                <label class="tam-task-checkbox">
                                    <input type="checkbox">
                                    <span class="tam-task-checkbox-icon"><?php echo wp_kses($icon_check, tam_rank_kses_svg()); ?></span>
                                </label>
                                <?php endif; ?>
                            </div>
                            <div class="tam-task-card-body">
                                <span class="tam-task-category-badge tam-cat-<?php echo esc_attr($card['cat_slug']); ?>"><?php echo esc_html($card['category']); ?></span>
                                <h4 class="tam-task-title"><?php echo esc_html($card['title']); ?></h4>
                            </div>
                            <div class="tam-task-card-meta">
                                <span class="tam-task-priority tam-priority-<?php echo esc_attr($prio_class); ?>"><?php echo esc_html(ucfirst($prio_label)); ?></span>
                                <?php echo wp_kses($icon_chevron, tam_rank_kses_svg()); ?>
                            </div>
                        </div>
                        <div class="tam-task-card-panel">
                            <p class="tam-task-card-desc"><?php echo esc_html($card['description']); ?></p>
                            <?php do_action('tamrank_dashboard_task_origin', $card['group_id'] ?: $card['type']); ?>
                            <?php if (!empty($card['evidence_summary'])): ?>
                            <div class="tam-task-card-meta-info tam-task-card-evidence">
                                <?php if (!empty($card['evidence_label'])): ?>
                                <strong><?php echo esc_html($card['evidence_label']); ?>:</strong>
                                <?php endif; ?>
                                <span><?php echo esc_html($card['evidence_summary']); ?></span>
                            </div>
                            <?php elseif ($card['has_gsc'] && !empty($card['top_item']['impressions'])): ?>
                            <div class="tam-task-card-meta-info">
                                <span><?php echo esc_html(sprintf(tamrank__('impressions_per_month', '%s impressions/month'), number_format($card['top_item']['impressions']))); ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if ($card['count'] > 1 && !empty($card['page_list'])): ?>
                            <div class="tam-task-page-list">
                                <?php foreach ($card['page_list'] as $page): ?>
                                <div class="tam-task-page-item">
                                    <div class="tam-task-page-info">
                                        <span class="tam-task-page-name"><?php echo esc_html($page['title']); ?></span>
                                        <?php if (!empty($page['detail'])): ?>
                                        <span class="tam-task-page-path"><?php echo esc_html($page['detail']); ?></span>
                                        <?php elseif ($card['has_gsc'] && $page['impressions'] > 0): ?>
                                        <span class="tam-task-page-path"><?php echo esc_html(number_format($page['impressions'])); ?> impr</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($page['insights_url'])): ?>
                                    <a href="<?php echo esc_url($page['insights_url']); ?>" class="tam-task-page-fix" aria-label="<?php echo esc_attr(($page['insights_label'] ?? tamrank__('view', 'Review')) . ': ' . $page['title']); ?>"><?php echo esc_html($page['insights_label'] ?? tamrank__('view', 'Review')); ?> →</a>
                                    <?php elseif (!empty($page['edit_url'])): ?>
                                    <a href="<?php echo esc_url($page['edit_url']); ?>" class="tam-task-page-fix"><?php echo esc_html(!empty($card['action_label']) ? $card['action_label'] : tamrank__('fix', 'Fix')); ?> →</a>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?php
                            // Shown for every multi-page card, not only the ones
                            // whose list is truncated: a card of two to four
                            // pages otherwise has no route to the filtered list.
                            $view_all_url = $group_urls[$card['group_id']] ?? $card['fix_url'];
                            ?>
                            <a href="<?php echo esc_url($view_all_url); ?>" class="tam-fix-link">
                                <?php echo esc_html(sprintf(tamrank__('view_all_pages', 'View all %d pages'), $card['count'])); ?> →
                            </a>
                            <?php else: ?>
                            <div class="tam-task-card-footer">
                                <span class="tam-task-card-source"><?php echo wp_kses($icon_tr, tam_rank_kses_svg()); ?> <?php tamrank_e('found_by_tamrank', 'Found by TamRank'); ?></span>
                                <a href="<?php echo esc_url($card['fix_url']); ?>" class="tam-task-card-fix-all"><?php echo esc_html(!empty($card['action_label']) ? $card['action_label'] : tamrank__('fix_this', 'Fix this')); ?> →</a>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <?php
                    // ── GSC upsell hint (only when GSC not connected at all) ──
                    if ($show_gsc_hint):
                    ?>
                    <div class="tam-gsc-hint">
                        <span><?php tamrank_e('connect_gsc_priority_hint', 'Connect Search Console to prioritize tasks by actual search traffic.'); ?></span>
                        <a href="<?php echo esc_url(self::task_url('settings', array('tab' => 'integrations'))); ?>"><?php tamrank_e('gsc_connect_link', 'Connect'); ?> →</a>
                    </div>
                    <?php endif; ?>

                    <?php
                    // ── Divider between priority and other tasks ──
                    if ($show_tasks_divider):
                    ?>
                    <div class="tam-tasks-divider">
                        <span class="tam-tasks-divider-line"></span>
                        <span class="tam-tasks-divider-label"><?php echo esc_html(sprintf(tamrank__('other_tasks', 'Other tasks (%d)'), $other_count)); ?></span>
                        <span class="tam-tasks-divider-line"></span>
                    </div>
                    <?php endif; ?>

                    <?php
                    // ── 2. Remaining active grouped cards ──
                    foreach ($active_grouped as $group): ?>
                    <div id="tam-task-<?php echo esc_attr($group['group_id']); ?>" tabindex="-1" class="tam-task-card" data-group-id="<?php echo esc_attr($group['group_id']); ?>" data-type="grouped">
                        <div class="tam-task-card-header">
                            <span class="tam-task-progress"><?php echo esc_html($group['completed_count']); ?> / <?php echo esc_html($group['total_count']); ?></span>
                            <div class="tam-task-card-body">
                                <span class="tam-task-category-badge tam-cat-<?php echo esc_attr($group['cat_slug']); ?>"><?php echo esc_html($group['category']); ?></span>
                                <h4 class="tam-task-title"><?php echo esc_html($group['title']); ?></h4>
                            </div>
                            <div class="tam-task-card-meta">
                                <span class="tam-task-priority tam-priority-<?php echo esc_attr($group['priority']); ?>"><?php echo esc_html(ucfirst($group['priority'])); ?></span>
                                <?php if ($group['time']): ?>
                                <span class="tam-task-time"><?php echo esc_html($group['time']); ?> min</span>
                                <?php endif; ?>
                                <?php echo wp_kses($icon_chevron, tam_rank_kses_svg()); ?>
                            </div>
                        </div>
                        <div class="tam-task-card-panel">
                            <p class="tam-task-card-desc"><?php echo esc_html($group['description']); ?></p>
                            <?php do_action('tamrank_dashboard_task_origin', $group['group_id']); ?>
                            <div class="tam-task-page-list">
                                <?php foreach ($group['pages'] as $page): ?>
                                <div class="tam-task-page-item<?php echo $page['completed'] ? ' is-completed' : ''; ?>" data-task-id="<?php echo esc_attr($page['task_id']); ?>">
                                    <label class="tam-task-checkbox">
                                        <input type="checkbox" <?php checked($page['completed']); ?>>
                                        <span class="tam-task-checkbox-icon"><?php echo wp_kses($icon_check, tam_rank_kses_svg()); ?></span>
                                    </label>
                                    <div class="tam-task-page-info">
                                        <span class="tam-task-page-name"><?php echo esc_html($page['title']); ?></span>
                                        <span class="tam-task-page-path"><?php echo esc_html($page['path']); ?></span>
                                    </div>
                                    <?php if (!empty($page['detail'])): ?>
                                    <span class="tam-task-page-detail"><?php echo esc_html($page['detail']); ?></span>
                                    <?php endif; ?>
                                    <a href="<?php echo esc_url($page['edit_url']); ?>" class="tam-task-page-fix"><?php echo esc_html(!empty($group['action_label']) ? $group['action_label'] : tamrank__('fix', 'Fix')); ?> →</a>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="tam-task-card-footer">
                                <span class="tam-task-card-source"><?php echo wp_kses($icon_tr, tam_rank_kses_svg()); ?> <?php tamrank_e('found_by_tamrank', 'Found by TamRank'); ?></span>
                                <a href="<?php echo esc_url($group['url']); ?>" class="tam-task-card-fix-all"><?php echo esc_html(!empty($group['action_label']) ? $group['action_label'] : tamrank__('fix_all_pages', 'Fix all pages')); ?> →</a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <?php
                    // ── 3. Active singletons ──
                    foreach ($active_singletons as $task): ?>
                    <div id="tam-task-<?php echo esc_attr($task['id']); ?>" tabindex="-1" class="tam-task-card" data-task-id="<?php echo esc_attr($task['id']); ?>" data-type="singleton">
                        <div class="tam-task-card-header">
                            <div class="tam-task-checkbox-wrap">
                                <label class="tam-task-checkbox">
                                    <input type="checkbox">
                                    <span class="tam-task-checkbox-icon"><?php echo wp_kses($icon_check, tam_rank_kses_svg()); ?></span>
                                </label>
                            </div>
                            <div class="tam-task-card-body">
                                <span class="tam-task-category-badge tam-cat-<?php echo esc_attr($task['cat_slug']); ?>"><?php echo esc_html($task['category']); ?></span>
                                <h4 class="tam-task-title"><?php echo esc_html($task['title']); ?></h4>
                            </div>
                            <div class="tam-task-card-meta">
                                <span class="tam-task-priority tam-priority-<?php echo esc_attr($task['priority']); ?>"><?php echo esc_html(tamrank_priority_label($task['priority'])); ?></span>
                                <?php if ($task['time']): ?>
                                <span class="tam-task-time"><?php echo esc_html($task['time']); ?> min</span>
                                <?php endif; ?>
                                <?php echo wp_kses($icon_chevron, tam_rank_kses_svg()); ?>
                            </div>
                        </div>
                        <div class="tam-task-card-panel">
                            <?php if (!empty($task['description'])): ?>
                            <p class="tam-task-card-desc"><?php echo esc_html($task['description']); ?></p>
                            <?php endif; ?>
                            <?php do_action('tamrank_dashboard_task_origin', $task['id']); ?>
                            <div class="tam-task-card-footer">
                                <span class="tam-task-card-source">
                                    <?php if (!empty($task['source_label'])): ?>
                                        <?php echo esc_html($task['source_label']); ?>
                                    <?php elseif ($task['source'] === 'tamrank'): ?>
                                        <?php echo wp_kses($icon_tr, tam_rank_kses_svg()); ?> <?php tamrank_e('found_by_tamrank', 'Found by TamRank'); ?>
                                    <?php else: ?>
                                        <?php echo wp_kses($icon_pencil, tam_rank_kses_svg()); ?> <?php tamrank_e('added_manually', 'Added manually'); ?>
                                    <?php endif; ?>
                                </span>
                                <?php if (!empty($task['url'])): ?>
                                <a href="<?php echo esc_url($task['url']); ?>" class="tam-task-card-fix-all"><?php echo esc_html($task['action_label'] ?? tamrank__('fix_it', 'Fix it')); ?> →</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <?php
                    // ── 4. Completed grouped cards ──
                    foreach ($done_grouped as $group): ?>
                    <div class="tam-task-card is-completed" data-group-id="<?php echo esc_attr($group['group_id']); ?>" data-type="grouped">
                        <div class="tam-task-card-header">
                            <span class="tam-task-progress"><?php echo esc_html($group['completed_count']); ?> / <?php echo esc_html($group['total_count']); ?></span>
                            <div class="tam-task-card-body">
                                <span class="tam-task-category-badge tam-cat-<?php echo esc_attr($group['cat_slug']); ?>"><?php echo esc_html($group['category']); ?></span>
                                <h4 class="tam-task-title"><?php echo esc_html($group['title']); ?></h4>
                            </div>
                            <div class="tam-task-card-meta">
                                <span class="tam-task-priority tam-priority-<?php echo esc_attr($group['priority']); ?>"><?php echo esc_html(ucfirst($group['priority'])); ?></span>
                                <?php echo wp_kses($icon_chevron, tam_rank_kses_svg()); ?>
                            </div>
                        </div>
                        <div class="tam-task-card-panel">
                            <p class="tam-task-card-desc"><?php echo esc_html($group['description']); ?></p>
                            <div class="tam-task-page-list">
                                <?php foreach ($group['pages'] as $page): ?>
                                <div class="tam-task-page-item is-completed" data-task-id="<?php echo esc_attr($page['task_id']); ?>">
                                    <label class="tam-task-checkbox">
                                        <input type="checkbox" checked>
                                        <span class="tam-task-checkbox-icon"><?php echo wp_kses($icon_check, tam_rank_kses_svg()); ?></span>
                                    </label>
                                    <div class="tam-task-page-info">
                                        <span class="tam-task-page-name"><?php echo esc_html($page['title']); ?></span>
                                        <span class="tam-task-page-path"><?php echo esc_html($page['path']); ?></span>
                                    </div>
                                    <a href="<?php echo esc_url($page['edit_url']); ?>" class="tam-task-page-fix">Fix →</a>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <?php
                    // ── 5. Completed singletons ──
                    foreach ($done_singletons as $task): ?>
                    <div id="tam-task-<?php echo esc_attr($task['id']); ?>" tabindex="-1" class="tam-task-card is-completed" data-task-id="<?php echo esc_attr($task['id']); ?>" data-type="singleton">
                        <div class="tam-task-card-header">
                            <div class="tam-task-checkbox-wrap">
                                <label class="tam-task-checkbox">
                                    <input type="checkbox" checked>
                                    <span class="tam-task-checkbox-icon"><?php echo wp_kses($icon_check, tam_rank_kses_svg()); ?></span>
                                </label>
                            </div>
                            <div class="tam-task-card-body">
                                <span class="tam-task-category-badge tam-cat-<?php echo esc_attr($task['cat_slug']); ?>"><?php echo esc_html($task['category']); ?></span>
                                <h4 class="tam-task-title"><?php echo esc_html($task['title']); ?></h4>
                            </div>
                            <div class="tam-task-card-meta">
                                <span class="tam-task-priority tam-priority-<?php echo esc_attr($task['priority']); ?>"><?php echo esc_html(tamrank_priority_label($task['priority'])); ?></span>
                                <?php echo wp_kses($icon_chevron, tam_rank_kses_svg()); ?>
                            </div>
                        </div>
                        <div class="tam-task-card-panel">
                            <?php if (!empty($task['description'])): ?>
                            <p class="tam-task-card-desc"><?php echo esc_html($task['description']); ?></p>
                            <?php endif; ?>
                            <?php do_action('tamrank_dashboard_task_origin', $task['id']); ?>
                            <div class="tam-task-card-footer">
                                <span class="tam-task-card-source">
                                    <?php if (!empty($task['source_label'])): ?>
                                        <?php echo esc_html($task['source_label']); ?>
                                    <?php elseif ($task['source'] === 'tamrank'): ?>
                                        <?php echo wp_kses($icon_tr, tam_rank_kses_svg()); ?> <?php tamrank_e('found_by_tamrank', 'Found by TamRank'); ?>
                                    <?php else: ?>
                                        <?php echo wp_kses($icon_pencil, tam_rank_kses_svg()); ?> <?php tamrank_e('added_manually', 'Added manually'); ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            </div><!-- /.tam-tasks-panel[tasks] -->

            <!-- Tab: Recent Changes -->
            <div class="tam-tasks-panel" data-panel="changes">
                <?php if ( ! $is_pro ): ?>
                    <div class="tam-change-pro-gate">
                        <div class="tam-change-pro-icon">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <h4><?php tamrank_e('change_pro_title', 'Track your SEO changes'); ?></h4>
                        <p><?php tamrank_e('change_pro_desc', 'See what you changed and how much your score improved. Automatically.'); ?></p>
                        <a href="<?php echo esc_url(tam_rank_get_upgrade_url('dashboard', 'change_tracker')); ?>" class="tam-change-pro-btn" target="_blank" rel="noopener"><?php tamrank_e('activate_pro', 'Upgrade to PRO'); ?> &rarr;</a>
                    </div>
                <?php else: ?>
                    <?php
                    /**
                     * Renders the change-tracker timeline on the dashboard "Recent
                     * Changes" tab. The PRO change tracker hooks this; FREE ships only
                     * the upsell shown above.
                     */
                    do_action('tamrank_dashboard_changes_panel');
                    ?>
                <?php endif; ?>
            </div><!-- /.tam-tasks-panel[changes] -->

        </div>
        <?php
    }

    /**
     * Render "Add Task" modal
     */
    private static function render_add_task_modal()
    {
        ?>
        <div class="tam-modal-overlay" id="tam-add-task-modal" hidden>
            <div class="tam-modal">

                <!-- Header -->
                <div class="tam-modal-header">
                    <h4><?php tamrank_e('add_task_modal_title', 'Add new task'); ?></h4>
                    <button class="tam-modal-close" id="tam-close-add-task" aria-label="<?php echo esc_attr__('Close', 'tam-rank'); ?>">×</button>
                </div>

                <!-- Form -->
                <form id="tam-add-task-form">
                    <?php wp_nonce_field('tam_rank_manual_task_nonce', 'tam_task_nonce'); ?>

                    <div class="tam-modal-body">

                        <?php do_action('tamrank_task_form_context'); ?>

                        <!-- Titel -->
                        <div class="tam-form-group">
                            <label class="tam-form-label" for="tam-task-title">
                                <?php tamrank_e('task_title', 'Title'); ?>
                                <span class="tam-required">*</span>
                            </label>
                            <input type="text" id="tam-task-title" name="title" class="tam-form-input"
                                placeholder="<?php echo esc_attr(tamrank__('task_title_placeholder', 'Describe the task...')); ?>" required>
                        </div>

                        <!-- Prioriteit -->
                        <div class="tam-form-group">
                            <label class="tam-form-label"><?php tamrank_e('task_priority', 'Priority'); ?></label>
                            <div class="tam-priority-toggle">
                                <button type="button" class="tam-prio-btn" data-value="laag">
                                    <?php tamrank_e('priority_low', 'Low'); ?>
                                </button>
                                <button type="button" class="tam-prio-btn is-active" data-value="middel">
                                    <?php tamrank_e('priority_medium', 'Medium'); ?>
                                </button>
                                <button type="button" class="tam-prio-btn" data-value="hoog">
                                    <?php tamrank_e('priority_high', 'High'); ?>
                                </button>
                                <input type="hidden" name="priority" value="middel">
                            </div>
                        </div>

                        <!-- Meer opties toggle -->
                        <button type="button" class="tam-more-options-toggle" id="tam-more-options-toggle" aria-controls="tam-more-options-body" aria-expanded="false">
                            <span><?php tamrank_e('more_options', 'More options'); ?></span>
                            <svg class="tam-more-options-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2">
                                <polyline points="6 9 12 15 18 9" />
                            </svg>
                        </button>

                        <!-- Meer opties inhoud -->
                        <div class="tam-more-options-body" id="tam-more-options-body" hidden>
                            <div class="tam-form-group">
                                <label class="tam-form-label" for="tam-task-note">
                                    <?php tamrank_e('task_note', 'Note'); ?>
                                </label>
                                <textarea id="tam-task-note" name="note" class="tam-form-textarea"
                                    placeholder="<?php echo esc_attr(tamrank__('add_note_placeholder', 'Add a note...')); ?>"
                                    rows="4"></textarea>
                            </div>
                            <div class="tam-form-group">
                                <label class="tam-form-label" for="tam-task-page">
                                    <?php tamrank_e('task_page', 'Related page'); ?>
                                </label>
                                <input type="text" id="tam-task-page" name="page" class="tam-form-input"
                                    placeholder="<?php echo esc_attr(tamrank__('search_page_placeholder', 'Search a page...')); ?>">
                            </div>
                            <div class="tam-form-group">
                                <label class="tam-form-label" for="tam-task-deadline">
                                    <?php tamrank_e('task_deadline', 'Deadline'); ?>
                                </label>
                                <div class="tam-date-input-wrap">
                                    <svg class="tam-date-icon" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="2">
                                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2" />
                                        <line x1="16" y1="2" x2="16" y2="6" />
                                        <line x1="8" y1="2" x2="8" y2="6" />
                                        <line x1="3" y1="10" x2="21" y2="10" />
                                    </svg>
                                    <input type="date" id="tam-task-deadline" name="deadline"
                                        class="tam-form-input tam-date-input">
                                </div>
                            </div>
                        </div>

                    </div><!-- /.tam-modal-body -->

                    <!-- Footer -->
                    <div class="tam-modal-footer">
                        <button type="button" id="tam-cancel-add-task" class="tam-btn-modal-cancel">
                            <?php tamrank_e('cancel', 'Cancel'); ?>
                        </button>
                        <button type="submit" class="tam-btn-modal-submit">
                            <?php tamrank_e('add_task_submit', 'Add task'); ?>
                        </button>
                    </div>
                </form>

            </div>
        </div>
        <?php
    }

    /**
     * Text of the "open tasks" chip in the header card.
     *
     * Kansen & Signalen renames it: the number is what TamRank found, not a
     * to-do count, and on PRO the priority-action count goes in front of it.
     * Both halves live in one template with a single %d, because the inline
     * script re-renders this chip on every checkbox and only the task count
     * changes while the page is open.
     *
     * With the section switched off the chip keeps the exact string it had
     * before, so the dashboard renders unchanged.
     *
     * @param array $priority_data Output of the tamrank_priority_data filter.
     * @param int   $count         Open tasks, to choose singular or plural.
     * @return string sprintf template with one %d.
     */
    private static function open_tasks_chip_template($priority_data = array(), $count = 2)
    {
        if (!function_exists('tam_rank_signals_enabled') || !tam_rank_signals_enabled()) {
            return tamrank__('open_tasks_count', '%d open tasks');
        }

        // Open tasks, not score points: the count is the task list below.
        $points = 1 === (int) $count
            ? tamrank__('signals_chip_open_task_one', '%d open task')
            : tamrank__('signals_chip_open_tasks', '%d open tasks');
        $cards  = isset($priority_data['cards']) ? count($priority_data['cards']) : 0;

        if ($cards < 1) {
            return $points;
        }

        return sprintf(tamrank__('signals_chip_priority', '%d priority actions'), $cards) . ' · ' . $points;
    }

    private static function render_styles()
    {
        // Styles are now enqueued via assets/css/tamrank-dashboard.css
    }

    /**
     * Render scripts
     */
    private static function render_scripts($priority_data = array())
    {
        $quick_win_nonce = wp_create_nonce('tam_rank_quick_win_nonce');
        $manual_task_nonce = wp_create_nonce('tam_rank_manual_task_nonce');
        $outdated_scan_nonce = wp_create_nonce( TamRank_Outdated_Scanner::NONCE_KEY );
        $needs_outdated_scan = ! get_transient( 'tamrank_outdated_scan_done' );
        ob_start();
        ?>
            jQuery(document).ready(function ($) {
                // Animate score circle on load
                setTimeout(function () {
                    $('.tam-score-fill').css('transition', 'stroke-dashoffset 1.5s ease-out');
                }, 100);

                // -------------------------------------------------------
                // Outdated content — auto-scan on dashboard load
                // -------------------------------------------------------
                <?php if ( $needs_outdated_scan ) : ?>
                (function runOutdatedScan(offset) {
                    $.post(ajaxurl, {
                        action: 'tam_rank_scan_outdated',
                        nonce: '<?php echo esc_js($outdated_scan_nonce); ?>',
                        offset: offset
                    }, function (res) {
                        if (res.success && res.data.has_more) {
                            runOutdatedScan(res.data.next_offset);
                        } else if (res.success) {
                            location.reload();
                        }
                    });
                })(0);
                <?php endif; ?>

                // -------------------------------------------------------
                // SEO Taken — Checkbox toggle
                // -------------------------------------------------------
                // taskId is one ID, or an array of IDs (a priority card stands
                // for every open page of its group) sent in a single request.
                function saveTaskStatus(taskId, isCompleted) {
                    var data = {
                        action: 'tam_rank_toggle_quick_win',
                        completed: isCompleted ? 1 : 0,
                        nonce: '<?php echo esc_js($quick_win_nonce); ?>'
                    };
                    if ($.isArray(taskId)) {
                        data.win_ids = taskId;
                    } else {
                        data.win_id = taskId;
                    }
                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: data,
                        error: function (xhr, status, error) {
                            console.error('TamRank: AJAX error', error);
                        }
                    });
                }

                // -------------------------------------------------------
                // SEO Taken — Expand/collapse card
                // -------------------------------------------------------
                $(document).on('click', '.tam-task-card-header', function (e) {
                    if ($(e.target).is('input[type="checkbox"]') || $(e.target).closest('.tam-task-checkbox').length) {
                        return;
                    }
                    $(this).closest('.tam-task-card').toggleClass('is-open');
                });

                // -------------------------------------------------------
                // SEO Taken — Toast bij afronding van een hele kaart
                // (piek-moment, Branding §Motion & Feedback)
                // -------------------------------------------------------
                var taskDoneTitle = <?php echo wp_json_encode(tamrank__('task_completed', 'Task completed'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                function celebrateCardDone($card) {
                    if (!window.TamRankToast) return;
                    var cardTitle = $card.find('.tam-task-title').first().text().trim();
                    TamRankToast.show(taskDoneTitle, cardTitle, 'success');
                }

                // -------------------------------------------------------
                // SEO Taken — Per-page checkbox (grouped cards)
                // -------------------------------------------------------
                $(document).on('change', '.tam-task-page-item .tam-task-checkbox input[type="checkbox"]', function () {
                    var $page = $(this).closest('.tam-task-page-item');
                    var $card = $(this).closest('.tam-task-card');
                    var taskId = $page.data('task-id');
                    var isCompleted = $(this).prop('checked');
                    var wasCardCompleted = $card.hasClass('is-completed');

                    $page.toggleClass('is-completed', isCompleted);
                    saveTaskStatus(taskId, isCompleted);

                    // Update progress counter
                    var total = $card.find('.tam-task-page-item').length;
                    var done = $card.find('.tam-task-page-item.is-completed').length;
                    $card.find('.tam-task-progress').text(done + ' / ' + total);

                    if (done >= total) {
                        $card.addClass('is-completed');
                        if (!wasCardCompleted) {
                            celebrateCardDone($card);
                        }
                    } else {
                        $card.removeClass('is-completed');
                    }
                    updateOpenTasksChip();
                });

                // -------------------------------------------------------
                // SEO Taken — Singleton checkbox
                // -------------------------------------------------------
                $(document).on('change', '.tam-task-card[data-type="singleton"] .tam-task-card-header .tam-task-checkbox input[type="checkbox"]', function () {
                    var $card = $(this).closest('.tam-task-card');
                    var taskId = $card.data('task-id');
                    var isCompleted = $(this).prop('checked');
                    var statusEvent = new CustomEvent('tamrank:task-status', { cancelable: true, detail: { taskId: taskId, completed: isCompleted, checkbox: this } });
                    if (!document.dispatchEvent(statusEvent)) return;
                    var wasCompleted = $card.hasClass('is-completed');
                    $card.toggleClass('is-completed', isCompleted);
                    saveTaskStatus(taskId, isCompleted);
                    if (isCompleted && !wasCompleted) {
                        celebrateCardDone($card);
                    }
                    updateOpenTasksChip();
                });

                // -------------------------------------------------------
                // SEO Taken — Priority card checkbox
                // -------------------------------------------------------
                // The card is its group's open pages (data-task-ids, rendered
                // only when there are any); ticking it completes all of them,
                // unticking reopens the same ones.
                $(document).on('change', '.tam-task-card[data-type="priority"] .tam-task-card-header .tam-task-checkbox input[type="checkbox"]', function () {
                    var $card = $(this).closest('.tam-task-card');
                    var taskIds = String($card.attr('data-task-ids') || '').split(',').filter(function (id) { return id !== ''; });
                    if (!taskIds.length) return;
                    var isCompleted = $(this).prop('checked');
                    var wasCompleted = $card.hasClass('is-completed');
                    $card.toggleClass('is-completed', isCompleted);
                    saveTaskStatus(taskIds, isCompleted);
                    if (isCompleted && !wasCompleted) {
                        celebrateCardDone($card);
                    }
                    updateOpenTasksChip();
                });

                // -------------------------------------------------------
                // SEO Taken — Update header chip
                // -------------------------------------------------------
                function updateOpenTasksChip() {
                    var count = 0;
                    $('.tam-task-card[data-type="grouped"]').each(function () {
                        count += $(this).find('.tam-task-page-item:not(.is-completed)').length;
                    });
                    count += $('.tam-task-card[data-type="singleton"]:not(.is-completed)').length;
                    // Pages of groups shown as a priority card instead (see
                    // $unlisted_open_count), minus the cards ticked off here.
                    count += parseInt($('#tam-seo-tasks-list').attr('data-unlisted-open-count'), 10) || 0;
                    $('.tam-task-card[data-type="priority"].is-completed').each(function () {
                        count -= parseInt($(this).attr('data-open-count'), 10) || 0;
                    });
                    var tmplOne = <?php echo wp_json_encode(self::open_tasks_chip_template($priority_data, 1), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                    var tmplMany = <?php echo wp_json_encode(self::open_tasks_chip_template($priority_data, 2), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
                    var tmpl = 1 === count ? tmplOne : tmplMany;
                    $('.tam-header-chip[data-chip="open-tasks"]').text(tmpl.replace('%d', count));
                }

                // -------------------------------------------------------
                // SEO Taken — Modal open/close
                // -------------------------------------------------------
                function openTaskModal() {
                    $('#tam-add-task-modal').removeAttr('hidden');
                    $('#tam-task-title').focus();
                }
                function closeTaskModal() {
                    if ($('#tam-add-task-modal').attr('hidden')) return;
                    $('#tam-add-task-modal').attr('hidden', true);
                    $('#tam-add-task-form')[0].reset();
                    $('.tam-prio-btn').removeClass('is-active');
                    $('.tam-prio-btn[data-value="middel"]').addClass('is-active');
                    $('input[name="priority"]').val('middel');
                    $('#tam-more-options-body').attr('hidden', true);
                    $('#tam-more-options-toggle').removeClass('is-open').attr('aria-expanded', 'false');
                    document.dispatchEvent(new Event('tamrank:task-modal-closed'));
                }

                // Tab switching: Tasks / Recent Changes
                $(document).on('click', '.tam-tasks-tab', function () {
                    var tab = $(this).data('tab');
                    $('.tam-tasks-tab').removeClass('is-active');
                    $(this).addClass('is-active');
                    $('.tam-tasks-panel').removeClass('is-active');
                    $('.tam-tasks-panel[data-panel="' + tab + '"]').addClass('is-active');
                    // Hide/show add task button (only for tasks tab)
                    if (tab === 'tasks') {
                        $('.tam-seo-tasks-header-actions').show();
                    } else {
                        $('.tam-seo-tasks-header-actions').hide();
                    }
                });

                $('#tam-open-add-task').on('click', openTaskModal);
                $('#tam-close-add-task, #tam-cancel-add-task').on('click', closeTaskModal);
                $('#tam-add-task-modal').on('click', function (e) {
                    if ($(e.target).is('#tam-add-task-modal')) closeTaskModal();
                });
                $(document).on('keydown', function (e) {
                    if (e.key === 'Escape') closeTaskModal();
                });

                // -------------------------------------------------------
                // SEO Taken — "Bekijk alle taken" toggle
                // -------------------------------------------------------
                // Same format string as the server-rendered label: the nl/de/fr
                // translations carry "(%d) →" themselves, so appending the count
                // here gave "Bekijk alle taken (%d) → (6) →".
                var viewAllTasksFormat = '<?php echo esc_js(tamrank__('view_all_tasks', 'View all tasks (%d) →')); ?>';
                function viewAllTasksLabel(count) {
                    return viewAllTasksFormat.replace('%d', count);
                }
                // Same rule as the PHP render: collapsed, the list shows its
                // first 8 children, so the toggle is only there when a card
                // sits past them.
                function syncViewAllTasks() {
                    var $list = $('#tam-seo-tasks-list');
                    var $link = $('.tam-seo-tasks-view-all');
                    var hasHidden = $list.children().slice(8).filter('.tam-task-card').length > 0;

                    if (!hasHidden) $list.removeClass('is-expanded');
                    $link.prop('hidden', !hasHidden);
                    $link.text($list.hasClass('is-expanded')
                        ? '<?php echo esc_js(tamrank__('collapse_tasks', 'Collapse')); ?> ↑'
                        : viewAllTasksLabel($list.find('.tam-task-card').length));
                }
                $(document).on('click', '.tam-seo-tasks-view-all', function (e) {
                    e.preventDefault();
                    $('#tam-seo-tasks-list').toggleClass('is-expanded');
                    syncViewAllTasks();
                });

                // -------------------------------------------------------
                // Read-only deep links from the radar: reuse tabs and expansion.
                // Never trigger a checkbox, save, or task creation.
                function revealRelatedTask(hash) {
                    if (!/^#tam-task-[a-z0-9_]+$/.test(hash)) return;
                    var card = document.getElementById(hash.slice(1));
                    if (!card || !card.matches('.tam-task-card') || card.classList.contains('is-completed')) return;
                    $('.tam-tasks-tab[data-tab="tasks"]').trigger('click');
                    if (!$('#tam-seo-tasks-list').hasClass('is-expanded')) {
                        $('.tam-seo-tasks-view-all').trigger('click');
                    }
                    card.classList.add('is-open');
                    card.focus({ preventScroll: true });
                    card.scrollIntoView({ block: 'center', behavior: 'auto' });
                }
                $(document).on('click', 'a[data-related-task]', function () {
                    revealRelatedTask(this.hash);
                });
                $(window).on('hashchange', function () { revealRelatedTask(window.location.hash); });
                revealRelatedTask(window.location.hash);
                // A checkbox changes the local task view. Hide its now-stale
                // overlap count until the next server render recomputes it.
                $(document).on('change', '.tam-task-card .tam-task-checkbox input', function () {
                    var id = $(this).closest('.tam-task-card').attr('id');
                    if (!id) return;
                    $('.tam-ks-related a[data-related-task]').filter(function () {
                        return this.hash === '#' + id;
                    }).each(function () {
                        var $related = $(this).closest('.tam-ks-related');
                        $(this).remove();
                        if (!$related.find('a[data-related-task]').length) $related.remove();
                    });
                });

                // Background check — "Site live? Check again now": the failed
                // checks go back in the queue, then the audit page starts the
                // full scan (or, with the audit off, the dashboard reloads).
                // -------------------------------------------------------
                $(document).on('click', '#tamrank-inhoud-opnieuw', function () {
                    var $btn = $(this);
                    var $label = $btn.find('span');
                    var $status = $btn.siblings('.tamrank-inhoud-melding__status');
                    var origineel = $label.text();
                    $btn.prop('disabled', true).attr('aria-busy', 'true');
                    $label.text($btn.data('bezig'));
                    $status.text('');
                    function mislukt(bericht) {
                        $btn.prop('disabled', false).removeAttr('aria-busy');
                        $label.text(origineel);
                        $status.text(bericht || $btn.data('fout'));
                    }
                    // One portion per call (1.3.14): call again while posts
                    // are left, and show how far it is.
                    var gedaan = 0;
                    var totaal = null;
                    function stap() {
                        $.post(ajaxurl, { action: 'tamrank_inhoud_opnieuw', nonce: $btn.attr('data-nonce') })
                            .done(function (response) {
                                if (!response || !response.success) {
                                    mislukt(response && response.data && response.data.message);
                                    return;
                                }
                                var aantal = parseInt(response.data.aantal, 10) || 0;
                                var over = parseInt(response.data.over, 10) || 0;
                                gedaan += aantal;
                                if (totaal === null) totaal = gedaan + over;
                                if (over > 0 && aantal > 0) {
                                    $label.text(String($btn.data('voortgang')).replace('%1$d', gedaan).replace('%2$d', Math.max(totaal, gedaan + over)));
                                    stap();
                                    return;
                                }
                                $btn.removeAttr('aria-busy');
                                $label.text(String($btn.data('gestart')).replace('%d', gedaan));
                                setTimeout(function () {
                                    if (response.data.scan_url) {
                                        window.location.href = response.data.scan_url;
                                    } else {
                                        window.location.reload();
                                    }
                                }, 1200);
                            })
                            .fail(function () { mislukt(); });
                    }
                    stap();
                });

                // SEO Taken — "Meer opties" toggle
                // -------------------------------------------------------
                $('#tam-more-options-toggle').on('click', function () {
                    var $toggle = $(this);
                    var $body = $('#tam-more-options-body');
                    var isOpen = !$body.attr('hidden');
                    $toggle.attr('aria-expanded', String(!isOpen));
                    if (isOpen) {
                        $body.attr('hidden', true);
                        $toggle.removeClass('is-open');
                    } else {
                        $body.removeAttr('hidden');
                        $toggle.addClass('is-open');
                    }
                });

                // -------------------------------------------------------
                // SEO Taken — Priority toggle
                // -------------------------------------------------------
                $(document).on('click', '.tam-prio-btn', function () {
                    var $btn = $(this);
                    $btn.closest('.tam-priority-toggle').find('.tam-prio-btn').removeClass('is-active');
                    $btn.addClass('is-active');
                    $btn.closest('.tam-priority-toggle').find('input[type="hidden"]').val($btn.data('value'));
                });

                // -------------------------------------------------------
                // SEO Taken — Form submit (add manual task)
                // -------------------------------------------------------
                $('#tam-add-task-form').on('submit', function (e) {
                    e.preventDefault();
                    var submitEvent = new CustomEvent('tamrank:task-submit', { cancelable: true, detail: { form: this } });
                    if (!document.dispatchEvent(submitEvent)) return;
                    var $form = $(this);
                    var $btn = $form.find('.tam-btn-modal-submit');
                    $btn.prop('disabled', true);

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'tam_rank_add_manual_task',
                            title: $form.find('input[name="title"]').val(),
                            priority: $form.find('input[name="priority"]').val(),
                            note: $form.find('textarea[name="note"]').val(),
                            page: $form.find('input[name="page"]').val(),
                            deadline: $form.find('input[name="deadline"]').val(),
                            nonce: '<?php echo esc_js($manual_task_nonce); ?>'
                        },
                        success: function (response) {
                            if (response.success && response.data.task_html) {
                                var $list = $('#tam-seo-tasks-list');
                                $list.find('.tam-no-tasks').remove();
                                $list.prepend(response.data.task_html);
                                syncViewAllTasks();
                                updateOpenTasksChip();
                                closeTaskModal();
                            } else {
                                console.error('TamRank: Failed to add task', response);
                            }
                            $btn.prop('disabled', false);
                        },
                        error: function (xhr, status, error) {
                            console.error('TamRank: AJAX error', error);
                            $btn.prop('disabled', false);
                        }
                    });
                });
            });
        <?php
        wp_add_inline_script('tam-rank-admin', ob_get_clean());
    }

    /**
     * Render footer
     */
    private static function render_footer()
    {
        tam_rank_render_footer();
    }

    /**
     * Render full GSC section with chart
     */
    /**
     * Labels of the Search Console date windows, keyed by number of days.
     *
     * Lived inside render_gsc_section(). Only the period selector reads it; the
     * header strip above it shows its figures without a period label, as in
     * 1.3.10.
     *
     * @since 1.3.11
     * @return array<int,string>
     */
    private static function gsc_period_labels()
    {
        return array(
            7   => tamrank__('gsc_range_7d', 'Last 7 days'),
            28  => tamrank__('gsc_range_28d', 'Last 28 days'),
            90  => tamrank__('gsc_range_90d', 'Last 3 months'),
            180 => tamrank__('gsc_range_180d', 'Last 6 months'),
            365 => tamrank__('gsc_range_365d', 'Last 12 months'),
            480 => tamrank__('gsc_range_480d', 'Last 16 months'),
        );
    }

    private static function render_gsc_section()
    {
        // GSC dashboard is a FREE feature; if it is somehow unavailable, render nothing.
        if (!tam_rank_can_use_feature('gsc_dashboard_basic')) {
            return;
        }

        // Not connected, or no property selected yet → show the connect empty-state
        // instead of leaving a blank gap where the chart belongs.
        $gsc_connected = class_exists('TamRank_GSC_Connector')
            && TamRank_GSC_Connector::is_connected()
            && !empty(TamRank_GSC_Connector::get_property());

        if (!$gsc_connected) {
            // Respect a per-user dismissal of the connect prompt.
            if (get_user_meta(get_current_user_id(), 'tam_rank_gsc_connect_dismissed', true)) {
                return;
            }
            // Same as the Next step card: no connect offer where connecting
            // cannot work; Settings → Integrations explains why.
            if (class_exists('TamRank_GSC_Connector') && TamRank_GSC_Connector::connect_blocked()) {
                return;
            }
            self::render_gsc_connect_card();
            return;
        }

        $property = TamRank_GSC_Connector::get_property();

        // Strip sc-domain: prefix for display
        $property_display = (strpos($property, 'sc-domain:') === 0) ? substr($property, 10) : $property;
        ?>
        <div class="tam-section tam-gsc-section" id="gsc-performance">
            <div class="tam-section-header">
                <div class="tam-section-title-group">
                    <div>
                        <div class="tam-gsc-title-row">
                            <h3>Search Console</h3>
                            <span class="tam-gsc-connected-badge"><?php tamrank_e('gsc_connected', 'Connected'); ?></span>
                        </div>
                        <span class="tam-gsc-property"><?php echo esc_html($property_display); ?></span>
                    </div>
                </div>
                <?php
                // Date windows available to this install. The PRO add-on extends
                // this list via the tamrank_gsc_available_periods filter; the free
                // plugin ships the base windows (no locked or disabled controls).
                $gsc_periods = apply_filters('tamrank_gsc_available_periods', array(7, 28));
                $gsc_period_labels = self::gsc_period_labels();
                // The strip in the page header is server-rendered and always shows
                // the SUMMARY_DAYS window. Open on that same window when it is on
                // offer, so the two numbers on this screen are never over different
                // days without saying so. Falls back to the first option otherwise.
                $gsc_default_days = class_exists('TamRank_GSC_Connector') ? (int) TamRank_GSC_Connector::SUMMARY_DAYS : 7;
                $gsc_has_default  = in_array($gsc_default_days, array_map('intval', (array) $gsc_periods), true);
                $gsc_first        = true;
                ?>
                <select id="gsc-date-range" class="tam-date-select">
                    <?php foreach ($gsc_periods as $gsc_days):
                        $gsc_days = (int) $gsc_days;
                        if (!isset($gsc_period_labels[$gsc_days])) {
                            continue;
                        }
                        $gsc_selected = $gsc_has_default ? ($gsc_days === $gsc_default_days) : $gsc_first;
                        $gsc_first = false;
                        ?>
                        <option value="<?php echo esc_attr($gsc_days); ?>"<?php echo $gsc_selected ? ' selected' : ''; ?>><?php echo esc_html($gsc_period_labels[$gsc_days]); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Metric Cards -->
            <div class="tam-gsc-metrics-grid">
                <div class="tam-gsc-metric-card">
                    <span class="tam-gsc-metric-value" id="gsc-clicks">--</span>
                    <span class="tam-gsc-metric-label"><?php tamrank_e('gsc_metric_clicks', 'Clicks'); ?></span>
                    <span class="tam-gsc-metric-change" id="gsc-clicks-change">--</span>
                </div>

                <div class="tam-gsc-metric-card">
                    <span class="tam-gsc-metric-value" id="gsc-impressions">--</span>
                    <span class="tam-gsc-metric-label"><?php tamrank_e('gsc_metric_impressions', 'Impressions'); ?></span>
                    <span class="tam-gsc-metric-change" id="gsc-impressions-change">--</span>
                </div>

                <div class="tam-gsc-metric-card">
                    <span class="tam-gsc-metric-value" id="gsc-ctr">--</span>
                    <span class="tam-gsc-metric-label">CTR</span>
                    <span class="tam-gsc-metric-change" id="gsc-ctr-change">--</span>
                </div>

                <div class="tam-gsc-metric-card">
                    <span class="tam-gsc-metric-value" id="gsc-position">--</span>
                    <span class="tam-gsc-metric-label"><?php tamrank_e('gsc_avg_position', 'Avg. Position'); ?></span>
                    <span class="tam-gsc-metric-change" id="gsc-position-change">--</span>
                </div>
            </div>

            <!-- Chart Container -->
            <div id="gsc-chart" class="tam-gsc-chart">
                <div class="tam-gsc-chart-loading">
                    <div class="tam-spinner"></div>
                    <span><?php tamrank_e('gsc_loading', 'Loading data...'); ?></span>
                </div>
            </div>

            <!-- Footer CTA -->
            <?php if (tam_rank_can_use_feature('gsc_page_insights')): ?>
                <div class="tam-gsc-section-footer">
                    <a href="<?php echo esc_url(self::task_url('page_insights')); ?>" class="tam-gsc-full-report-link">
                        <?php tamrank_e('page_insights', 'Page Insights'); ?> &rarr;
                    </a>
                </div>
            <?php endif; ?>
            <?php // FREE: no Page Insights teaser under the chart; the dashboard keeps one PRO mention, the Recent changes tab (1.3.14, Sam 1 nov). ?>
        </div>
        <?php
    }

    /**
     * The "Next step" card: connect Search Console.
     *
     * Stays at the top of the dashboard for as long as Search Console is not
     * connected, until the user closes it (per user, see
     * TamRank_GSC_Connector::next_step_visible()). The button is the same nonce click as on the Integrations tab,
     * marked to come back here. Nothing is sent on render (wp.org guideline
     * 7): registration and the auth URL wait for the click in handle_connect().
     *
     * Also where a connect started here reports back: an error, a cancelled
     * confirmation or a successful connect.
     *
     * @since 1.3.14
     */
    private static function render_gsc_next_step()
    {
        if (!tam_rank_can_use_feature('gsc_dashboard_basic') || !class_exists('TamRank_GSC_Connector')) {
            return;
        }

        $connected = TamRank_GSC_Connector::is_connected();
        $property  = TamRank_GSC_Connector::get_property();

        if ($connected && !empty($property)) {
            if (get_transient('tam_rank_gsc_connected')) {
                delete_transient('tam_rank_gsc_connected');
                ?>
                <div class="tr-alert tr-alert--success tam-next-step-notice" role="status">
                    <span class="tr-alert__icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6.5L9 17.5l-5-5"/></svg></span>
                    <div class="tr-alert__content"><p class="tr-alert__desc"><?php tamrank_e('gsc_connected_success', 'Google Search Console successfully connected!'); ?></p></div>
                </div>
                <?php
            }
            return;
        }

        if (!TamRank_GSC_Connector::next_step_visible()) {
            return;
        }

        // Where connecting cannot work (http, a subfolder, a refused address)
        // the card stays out; Settings → Integrations explains why. Checked
        // before the reports below are read, so that tab still gets them.
        if (!$connected && TamRank_GSC_Connector::connect_blocked()) {
            return;
        }

        $error = get_transient('tam_rank_gsc_connect_error');
        if ($error) {
            delete_transient('tam_rank_gsc_connect_error');
        }
        $failed = get_transient('tam_rank_gsc_connect_failed');
        if ($failed) {
            delete_transient('tam_rank_gsc_connect_failed');
        }

        $message = '';
        if (is_array($error)) {
            $message = !empty($error['msg']) ? (string) $error['msg'] : (string) ($error['code'] ?? '');
            if ('verify_failed' === ($error['code'] ?? '')) {
                $message = tamrank__('gsc_verify_failed', "We couldn't verify your site");
            }
        } elseif ($failed) {
            $message = tamrank__('gsc_connect_not_confirmed', 'The connection could not be confirmed with the server, so Search Console has not been switched on. Please try connecting again.');
        }

        $needs_property = $connected && empty($property);
        ?>
        <div class="tam-next-step" id="tam-next-step-gsc">
            <div class="tam-next-step__body">
                <span class="tam-next-step__eyebrow"><?php tamrank_e('gsc_next_step_eyebrow', 'Next step'); ?></span>
                <?php if ($needs_property): ?>
                    <h3 class="tam-next-step__title"><?php tamrank_e('gsc_next_step_select_title', 'Choose your Search Console property'); ?></h3>
                    <p class="tam-next-step__desc"><?php tamrank_e('gsc_next_step_select_desc', 'Your Google account has several properties. Pick the one for this site and your data starts flowing.'); ?></p>
                <?php else: ?>
                    <h3 class="tam-next-step__title"><?php tamrank_e('gsc_next_step_title', 'Connect Google Search Console'); ?></h3>
                    <p class="tam-next-step__desc"><?php tamrank_e('gsc_next_step_desc', 'See how often Google shows your site and how often people click, right here on your dashboard. Free, with your Google account.'); ?></p>
                    <?php if ('' !== $message): ?>
                        <p class="tam-next-step__error" role="alert"><strong><?php tamrank_e('gsc_auth_error', 'Could not initialize Google connection.'); ?></strong> <?php echo esc_html($message); ?></p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <?php if ($needs_property): ?>
                <a href="<?php echo esc_url(self::task_url('settings', array('tab' => 'integrations'))); ?>" class="tr-btn tr-btn--primary tr-btn--sm tam-next-step__cta">
                    <?php tamrank_e('gsc_next_step_select_cta', 'Choose property'); ?>
                    <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </a>
            <?php else: ?>
                <a href="<?php echo esc_url(TamRank_GSC_Connector::connect_url('dashboard')); ?>" class="tr-btn tr-btn--primary tr-btn--sm tam-next-step__cta">
                    <svg width="16" height="16" viewBox="0 0 48 48" fill="none" aria-hidden="true"><path d="M43.611 20.083H42V20H24v8h11.303c-1.649 4.657-6.08 8-11.303 8-6.627 0-12-5.373-12-12s5.373-12 12-12c3.059 0 5.842 1.154 7.961 3.039l5.657-5.657C34.046 6.053 29.268 4 24 4 12.955 4 4 12.955 4 24s8.955 20 20 20 20-8.955 20-20c0-1.341-.138-2.65-.389-3.917z" fill="currentColor"/></svg>
                    <?php tamrank_e('gsc_next_step_cta', 'Connect with Google'); ?>
                </a>
            <?php endif; ?>
            <button type="button" class="tam-next-step__dismiss" data-nonce="<?php echo esc_attr(wp_create_nonce(TamRank_GSC_Connector::NONCE_NEXT_STEP_DISMISS)); ?>" aria-label="<?php echo esc_attr(tamrank__('gsc_next_step_dismiss', 'Close')); ?>" data-tr-tooltip="<?php echo esc_attr(tamrank__('gsc_next_step_dismiss', 'Close')); ?>">
                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>
        <?php
    }

    /**
     * Render the Search Console "connect" empty-state.
     *
     * Shown when the GSC dashboard (a FREE feature) is available but no property
     * is connected yet — so the chart area guides the user to connect instead of
     * leaving a blank gap. Replaces the old PRO-upsell guide card, which became
     * dead code when gsc_dashboard_basic moved to the FREE tier.
     */
    private static function render_gsc_connect_card()
    {
        $connect_url = self::task_url('settings', array('tab' => 'integrations'));
        ?>
        <div class="tam-section tam-gsc-section tam-gsc-section--connect" id="gsc-performance">
            <!-- Widget header -->
            <div class="tam-gsc-connect-header">
                <h3>Search Console</h3>
                <span class="tam-gsc-status-pill"><span class="tam-gsc-status-dot"></span><?php tamrank_e('gsc_status_not_connected', 'Not connected'); ?></span>
                <button type="button" class="tam-gsc-connect-dismiss" aria-label="<?php echo esc_attr(tamrank__('gsc_connect_dismiss', 'Hide this until later')); ?>" data-tr-tooltip="<?php echo esc_attr(tamrank__('gsc_connect_dismiss', 'Hide this until later')); ?>">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>

            <!-- Two-column body: connect card + blurred preview teaser -->
            <div class="tam-gsc-connect-body">
                <!-- Left: connect card -->
                <div class="tam-gsc-connect-info">
                    <div class="tr-guide-card tr-guide-card--connect">
                        <div class="tr-guide-card__top">
                            <div class="tr-guide-card__icon">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            </div>
                            <div class="tr-guide-card__info">
                                <h4 class="tr-guide-card__title"><?php tamrank_e('gsc_connect_card_title', 'Connect Google Search Console'); ?></h4>
                                <p class="tr-guide-card__desc"><?php tamrank_e('gsc_connect_card_desc', 'See your real clicks, impressions, CTR and average position from Google, right in your dashboard.'); ?></p>
                            </div>
                        </div>
                        <div class="tr-guide-card__benefits">
                            <div class="tr-guide-card__benefit"><span class="tr-guide-card__check">&check;</span> <?php tamrank_e('gsc_benefit_clicks', 'Clicks & impressions'); ?></div>
                            <div class="tr-guide-card__benefit"><span class="tr-guide-card__check">&check;</span> <?php tamrank_e('gsc_benefit_avg_position', 'Average position'); ?></div>
                            <div class="tr-guide-card__benefit"><span class="tr-guide-card__check">&check;</span> <?php tamrank_e('gsc_benefit_site_ctr', 'Site-wide CTR'); ?></div>
                            <div class="tr-guide-card__benefit"><span class="tr-guide-card__check">&check;</span> <?php tamrank_e('gsc_benefit_periods', 'Last 7 and 28 days'); ?></div>
                        </div>
                        <p class="tr-guide-card__pro-note"><?php tamrank_e('gsc_connect_pro_note', 'Keywords per page and longer periods (3-16 months) are part of PRO.'); ?></p>
                        <div class="tr-guide-card__action">
                            <span class="tr-guide-card__action-label"><?php tamrank_e('gsc_connect_microcopy', 'Free · about 1 minute'); ?></span>
                            <a href="<?php echo esc_url($connect_url); ?>" class="tr-btn tr-btn--primary tr-btn--md">
                                <?php tamrank_e('gsc_connect_cta', 'Connect Search Console'); ?>
                                <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Right: blurred preview teaser -->
                <div class="tam-gsc-connect-preview">
                    <div class="tam-gsc-connect-preview-inner">
                        <div class="tam-gsc-preview-metrics">
                            <div class="tam-gsc-preview-metric">
                                <span class="tam-gsc-preview-value">2.847</span>
                                <span class="tam-gsc-preview-label"><?php tamrank_e('gsc_metric_clicks', 'Clicks'); ?></span>
                            </div>
                            <div class="tam-gsc-preview-metric">
                                <span class="tam-gsc-preview-value">48.2K</span>
                                <span class="tam-gsc-preview-label"><?php tamrank_e('gsc_metric_impressions', 'Impressions'); ?></span>
                            </div>
                            <div class="tam-gsc-preview-metric">
                                <span class="tam-gsc-preview-value">5.9%</span>
                                <span class="tam-gsc-preview-label">CTR</span>
                            </div>
                            <div class="tam-gsc-preview-metric">
                                <span class="tam-gsc-preview-value">8.4</span>
                                <span class="tam-gsc-preview-label"><?php tamrank_e('gsc_avg_position', 'Avg. Position'); ?></span>
                            </div>
                        </div>
                        <!-- SVG line chart mockup -->
                        <div class="tam-gsc-preview-chart">
                            <svg viewBox="0 0 300 100" preserveAspectRatio="none" fill="none">
                                <defs>
                                    <linearGradient id="gsc-connect-gradient" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="var(--tr-color-primary)" stop-opacity="0.15"/>
                                        <stop offset="100%" stop-color="var(--tr-color-primary)" stop-opacity="0"/>
                                    </linearGradient>
                                </defs>
                                <path d="M0 70 Q30 65 60 55 T120 45 T180 35 T240 25 T300 15" stroke="var(--tr-color-primary)" stroke-width="2" stroke-linecap="round"/>
                                <path d="M0 70 Q30 65 60 55 T120 45 T180 35 T240 25 T300 15 L300 100 L0 100 Z" fill="url(#gsc-connect-gradient)"/>
                            </svg>
                        </div>
                    </div>
                    <span class="tam-gsc-preview-tag">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                        <?php tamrank_e('gsc_preview_teaser', 'Preview - this is what you see after connecting'); ?>
                    </span>
                </div>
            </div>
        </div>
        <?php
    }
}

/**
 * AJAX Handler: dismiss the Search Console connect prompt (per user).
 */
add_action('wp_ajax_tamrank_gsc_dismiss_connect', 'tam_rank_gsc_dismiss_connect_ajax');
function tam_rank_gsc_dismiss_connect_ajax()
{
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'tamrank_gsc_nonce')) {
        wp_send_json_error(array('message' => tamrank__('error_nonce_invalid', 'Invalid security token. Please refresh the page.'), 'code' => 'nonce_invalid'));
        return;
    }

    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        return;
    }

    update_user_meta(get_current_user_id(), 'tam_rank_gsc_connect_dismissed', 1);
    wp_send_json_success();
}

/**
 * AJAX Handler voor Quick Wins toggle
 */
add_action('wp_ajax_tam_rank_toggle_quick_win', 'tam_rank_toggle_quick_win_ajax');
function tam_rank_toggle_quick_win_ajax()
{
    // Check nonce
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'tam_rank_quick_win_nonce')) {
        wp_send_json_error(array('message' => tamrank__('error_nonce_invalid', 'Invalid security token. Please refresh the page.'), 'code' => 'nonce_invalid'));
        return;
    }

    // Check permissions
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        return;
    }

    $win_id = isset($_POST['win_id']) ? sanitize_text_field(wp_unslash($_POST['win_id'])) : '';
    $completed = isset($_POST['completed']) ? (bool) intval($_POST['completed']) : false;

    // A priority card on the dashboard stands for every open page of its
    // group and sends them as win_ids[] in one request. Each ID goes through
    // the same store call as a single tick; the cap only bounds one request.
    $win_ids = array();
    if (isset($_POST['win_ids']) && is_array($_POST['win_ids'])) {
        $win_ids = array_values(array_unique(array_filter(
            array_map('sanitize_text_field', wp_unslash($_POST['win_ids'])), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every element goes through sanitize_text_field via array_map
            'strlen'
        )));
    }
    if (empty($win_ids) && !empty($win_id)) {
        $win_ids = array($win_id);
    }

    if (empty($win_ids) || count($win_ids) > 500) {
        wp_send_json_error(array('message' => tamrank__('error_missing_parameter', 'A required parameter is missing.'), 'code' => 'missing_parameter'));
        return;
    }

    $completed_wins = array();
    foreach ($win_ids as $one_id) {
        $completed_wins = TamRank_Manual_Task_Source::complete($one_id, $completed);
        if (is_wp_error($completed_wins)) {
            wp_send_json_error(array('message' => $completed_wins->get_error_message(), 'code' => $completed_wins->get_error_code()));
            return;
        }
    }
    if ('' === $win_id) {
        $win_id = implode(',', $win_ids);
    }

    wp_send_json_success(array(
        'message' => tamrank__('quick_win_status_updated', 'Quick win status updated'),
        'win_id' => $win_id,
        'completed' => $completed,
        'completed_count' => count($completed_wins)
    ));
}

/**
 * AJAX Handler voor handmatige taak toevoegen
 */
add_action('wp_ajax_tam_rank_add_manual_task', 'tam_rank_add_manual_task_ajax');
function tam_rank_add_manual_task_ajax()
{
    if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'tam_rank_manual_task_nonce')) {
        wp_send_json_error(array('message' => tamrank__('error_nonce_invalid', 'Invalid security token. Please refresh the page.'), 'code' => 'nonce_invalid'));
        return;
    }

    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => tamrank__('error_permission_denied', 'You do not have permission for this action.'), 'code' => 'permission_denied'));
        return;
    }

    $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
    if (empty($title)) {
        wp_send_json_error(array('message' => tamrank__('error_missing_parameter', 'A required parameter is missing.'), 'code' => 'missing_parameter'));
        return;
    }

    $priority_raw = sanitize_text_field(wp_unslash($_POST['priority'] ?? 'middel'));
    $priority = in_array($priority_raw, array('laag', 'middel', 'hoog')) ? $priority_raw : 'middel';

    $task = array(
        'id' => 'manual_' . uniqid(),
        'title' => $title,
        'description' => sanitize_textarea_field(wp_unslash($_POST['note'] ?? '')),
        'priority' => $priority,
        'page' => sanitize_text_field(wp_unslash($_POST['page'] ?? '')),
        'deadline' => sanitize_text_field(wp_unslash($_POST['deadline'] ?? '')),
        'source' => 'manual',
        'created_at' => current_time('mysql'),
    );

    $saved = TamRank_Manual_Task_Source::add($task);
    if (is_wp_error($saved)) {
        wp_send_json_error(array('message' => $saved->get_error_message(), 'code' => $saved->get_error_code()));
        return;
    }

    // Build HTML for the new task card
    $icon_check   = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6.5 9 17.5 4 12.5"/></svg>';
    $icon_pencil  = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>';
    $icon_chevron = '<svg class="tam-task-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>';

    ob_start();
    ?>
    <div class="tam-task-card" data-task-id="<?php echo esc_attr($task['id']); ?>" data-type="singleton">
        <div class="tam-task-card-header">
            <div class="tam-task-checkbox-wrap">
                <label class="tam-task-checkbox">
                    <input type="checkbox">
                    <span class="tam-task-checkbox-icon"><?php echo wp_kses($icon_check, tam_rank_kses_svg()); ?></span>
                </label>
            </div>
            <div class="tam-task-card-body">
                <span class="tam-task-category-badge tam-cat-taak"><?php echo esc_html(__('TASK', 'tam-rank')); ?></span>
                <h4 class="tam-task-title"><?php echo esc_html($task['title']); ?></h4>
            </div>
            <div class="tam-task-card-meta">
                <span class="tam-task-priority tam-priority-<?php echo esc_attr($task['priority']); ?>">
                    <?php echo esc_html(tamrank_priority_label($task['priority'])); ?>
                </span>
                <?php echo wp_kses($icon_chevron, tam_rank_kses_svg()); ?>
            </div>
        </div>
        <div class="tam-task-card-panel">
            <?php if (!empty($task['description'])): ?>
            <p class="tam-task-card-desc"><?php echo esc_html($task['description']); ?></p>
            <?php endif; ?>
            <div class="tam-task-card-footer">
                <span class="tam-task-card-source"><?php echo wp_kses($icon_pencil, tam_rank_kses_svg()); ?> <?php echo esc_html(tamrank__('added_manually', 'Added manually')); ?></span>
                <?php
                // Same resolver the task list uses, so the card that appears
                // without a reload carries the same link as the one after it.
                $manual_url = TamRank_Dashboard::manual_task_url($task['page']);
                if ('' !== $manual_url): ?>
                <a href="<?php echo esc_url($manual_url); ?>" class="tam-task-card-fix-all"><?php echo esc_html(tamrank__('fix_it', 'Fix it')); ?> &rarr;</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
    $task_html = ob_get_clean();

    wp_send_json_success(array(
        'task' => $task,
        'task_html' => $task_html,
    ));
}
