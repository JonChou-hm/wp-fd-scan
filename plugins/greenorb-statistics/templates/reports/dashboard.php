<?php
/**
 * Template: Dashboard / Reports Overview
 *
 * Expected $data keys:
 *   range, from, to, range_label, comp_label, current_url, is_single_day (bool)
 *   total_views, prev_total_views (int)
 *   unique_visitors, prev_unique_visitors (int)
 *   ref_pct, prev_ref_pct (int)
 *   mob_pct, prev_mob_pct (int)
 *   new_pct (int), nvr_total (int), nvr_new (int), nvr_ret (int)
 *   has_sessions (bool)
 *   total_sessions, prev_total_sessions (int)
 *   bounce_rate, prev_bounce_rate (int)
 *   views_per_session, prev_views_per_session (float)
 *   line_config, hourly_config, top_config (array)
 *   hourly_is_empty (bool)
 *   ajax_url_json (string)  — wp_json_encoded URL
 *   ann_nonce_json (string)  — wp_json_encoded nonce
 *   can_manage (bool)
 *   annotations (array) pre-processed: id, date_label, color, label
 *   first_group (string|null), group_keys (array), top_by_type (array)
 *   peak_hour (string|null), peak_count (int)
 *   show_authors_panel (bool) true only on multi-author sites (>1 distinct author in GreenOrb data)
 *   top_authors (array) pre-processed: rank, author_id, display_name, avatar, total_views, visitors, avg_duration, trend_class, trend_label, bar_pct, detail_url
 *   categories (array) pre-processed: rank, name, url, total_views, unique_visitors
 *   tags       (array) same shape
 *   cpt_panels (array) pre-processed: label, singular_label, manage_url, rows[]
 *   has_utm (bool), utm_total_visits (int)
 *   utm_source, utm_medium, utm_campaign (raw rows)
 *   search_terms (raw rows)
 *   plays      (array) pre-processed: rank, name, target, count
 *   downloads  (array) pre-processed: rank, name, target, count
 *   outbound_hosts (raw rows)
 *   affiliates (array) pre-processed: rank, label, target, count
 *   scroll_any (bool), scroll_dist (array), scroll_base (int)
 *   session_depth          (object)  depth_1/2_3/4_6/7plus counts + pct_* + total
 *   session_duration_bands (object)  instant/brief/engaged/deep counts + total + avg_duration_seconds
 *   entry_bounce_rows      (array)   post_id, page_type, post_title, total_sessions, bounce_sessions, bounce_rate_pct
 *   loyalty_segments       (object)  new_visitors, returning_visitors, loyal_visitors, total_visitors
 *   session_conversion     (object)  total_sessions, sessions_with_play, sessions_with_download, *_conv_pct
 *   active_session_count   (int)     currently open sessions (not yet timed out)
 *   layout_order    (array)  Panel IDs in user-defined order
 *   layout_hidden   (array)  Panel IDs currently hidden
 *   layout_registry (array)  id => [label, can_hide, default_order]
 *
 * Override: copy to {theme}/greenorb-statistics/reports/dashboard.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$db_milestones = array(
    25  => array( 'label' => '25%',  'color' => '#2271b1', 'title' => 'Scrolled at least ¼ of the page' ),
    50  => array( 'label' => '50%',  'color' => '#1d7917', 'title' => 'Scrolled at least half the page'  ),
    75  => array( 'label' => '75%',  'color' => '#c64d2f', 'title' => 'Scrolled at least ¾ of the page'  ),
    100 => array( 'label' => '100%', 'color' => '#6d3fc0', 'title' => 'Reached the bottom of the page'   ),
);

// (UTM combinations built in module — no local variable needed)

?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'] ?? [], 'Reports' ); ?>
        <div>
            <h1>Reports</h1>
            <p class="greenorb-subtitle">Showing data for <strong><?php echo esc_html( $data['range_label'] ); ?></strong><?php if ( $data['comp_label'] ) echo ' <span class="greenorb-comp-vs">vs <strong>' . esc_html( $data['comp_label'] ) . '</strong></span>'; ?></p>
        </div>
        <button type="button" id="greenorb-customize-btn" class="greenorb-customize-btn" aria-expanded="false" aria-controls="greenorb-layout-drawer">
            ⚙ Customize Layout
        </button>
    </div>

    <?php /* ── LAYOUT CUSTOMISER DRAWER ── */ ?>
    <div id="greenorb-layout-drawer" class="greenorb-layout-drawer" role="region" aria-label="Layout customiser">
        <div class="greenorb-layout-drawer-header">
            <div>
                <h3>Customize Dashboard Layout</h3>
                <p class="description greenorb-layout-drawer-desc">Drag panels to reorder. Click the eye to show or hide. Use the width buttons to place panels side by side. Saved per-user.</p>
            </div>
        </div>
        <ul id="greenorb-layout-list">
            <?php
            $dash_hidden_map = array_flip( $data['layout_hidden'] );
            $dash_widths     = $data['layout_widths'] ?? array();
            foreach ( $data['layout_order'] as $panel_id ) :
                $panel_meta = $data['layout_registry'][ $panel_id ] ?? null;
                if ( ! $panel_meta ) continue;
                $is_hidden  = isset( $dash_hidden_map[ $panel_id ] );
                $can_hide   = $panel_meta['can_hide'];
                $item_width = $dash_widths[ $panel_id ] ?? 'full';
            ?>
            <li class="greenorb-layout-item<?php echo $is_hidden ? ' is-hidden' : ''; ?>"
                data-panel="<?php echo esc_attr( $panel_id ); ?>"
                data-can-hide="<?php echo $can_hide ? 'true' : 'false'; ?>"
                data-width="<?php echo esc_attr( $item_width ); ?>">
                <span class="greenorb-layout-drag" aria-hidden="true" title="Drag to reorder">⠿</span>
                <span class="greenorb-layout-label"><?php echo esc_html( $panel_meta['label'] ); ?></span>
                <div class="greenorb-layout-widths" role="group" aria-label="Panel width">
                    <button type="button" class="greenorb-layout-width-btn<?php echo $item_width === 'full'  ? ' is-active' : ''; ?>" data-width="full"  title="Full width">▰</button>
                    <button type="button" class="greenorb-layout-width-btn<?php echo $item_width === 'half'  ? ' is-active' : ''; ?>" data-width="half"  title="Half width — 2 columns">▰▰</button>
                    <button type="button" class="greenorb-layout-width-btn<?php echo $item_width === 'third' ? ' is-active' : ''; ?>" data-width="third" title="One third — 3 columns">▰▰▰</button>
                </div>
                <?php if ( $can_hide ) : ?>
                <button type="button" class="greenorb-layout-eye" title="<?php echo $is_hidden ? 'Show panel' : 'Hide panel'; ?>">
                    <?php echo $is_hidden ? '🙈' : '👁'; ?>
                </button>
                <?php else : ?>
                <span class="greenorb-layout-lock" title="This panel is always visible">🔒</span>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
        <div class="greenorb-layout-actions">
            <button type="button" id="greenorb-layout-save" class="button button-primary">Save Layout</button>
            <button type="button" id="greenorb-layout-reset" class="greenorb-layout-reset-link">Reset to defaults</button>
        </div>
    </div>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['current_url'] ); ?>

    <?php /* ── PANEL LOOP: renders each panel in the user's chosen order ── */ ?>
    <?php foreach ( $data['layout_visible_rows'] as $greenorb_row ) :
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        <div class="greenorb-panel-row greenorb-panel-row--<?php echo esc_attr( $greenorb_row['type'] ); ?>">
        <?php endif;
        foreach ( $greenorb_row['panels'] as $panel_id ) :
            switch ( $panel_id ) :

            /* ────────────────────────────── STAT CARDS ─────────────────────── */
            case 'stat_cards':
                $sc_qs         = '&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'];
                $sc_trail      = $data['crumb_trail'] ?? array();
                $sc_visitors   = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-visitors'   . $sc_qs ), $sc_trail );
                $sc_sessions   = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-sessions'   . $sc_qs ), $sc_trail );
                $sc_referrers  = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-referrers'  . $sc_qs ), $sc_trail );
                $sc_devices    = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-devices'    . $sc_qs ), $sc_trail );
                $sc_entry_exit = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-entry-exit' . $sc_qs ), $sc_trail );
                ?>
            <div class="greenorb-card-groups">
                <div class="greenorb-card-group" style="--greenorb-group-cols:3">
                    <div class="greenorb-card-group__label">Traffic</div>
                    <div class="greenorb-cards">
                        <?php
                        GreenOrbStatistics_Reports_Module::stat_card( '👁 Total Views',      $data['total_views'],        $data['prev_total_views'],    '',  true,  '',                                          $sc_visitors );
                        GreenOrbStatistics_Reports_Module::stat_card( '👤 Unique Visitors',  $data['unique_visitors'],    $data['prev_unique_visitors'], '',  true,  '',                                          $sc_visitors );
                        GreenOrbStatistics_Reports_Module::stat_card( '🆕 New Visitors',     $data['nvr_new'],            0,                            '',  true,  number_format( $data['nvr_ret'] ) . ' returning', $sc_visitors );
                        ?>
                    </div>
                </div>
                <div class="greenorb-card-group" style="--greenorb-group-cols:3">
                    <div class="greenorb-card-group__label">Sources &amp; Devices</div>
                    <div class="greenorb-cards">
                        <?php
                        GreenOrbStatistics_Reports_Module::stat_card( '🔗 Referral Views',   $data['referrer_views'],     $data['prev_referrer_views'],  '',  true,  '',                                          $sc_referrers );
                        GreenOrbStatistics_Reports_Module::stat_card( '🚪 Direct Traffic',   $data['direct_views'],       $data['prev_direct_views'],    '',  true,  '',                                          $sc_referrers );
                        GreenOrbStatistics_Reports_Module::stat_card( '📱 Mobile %',         $data['mob_pct'],            $data['prev_mob_pct'],         '%', false, '',                                          $sc_devices );
                        ?>
                    </div>
                </div>
                <?php if ( $data['has_sessions'] ) :
                    $rpt_avg_dur_cur  = (int) ( $data['avg_session_duration'] ?? 0 );
                    $rpt_avg_dur_prev = (int) ( $data['prev_avg_session_duration'] ?? 0 );
                    $rpt_dur_trend    = '';
                    if ( $rpt_avg_dur_prev > 0 ) {
                        $rpt_dur_pct   = round( ( $rpt_avg_dur_cur - $rpt_avg_dur_prev ) / $rpt_avg_dur_prev * 100 );
                        $rpt_dur_color = $rpt_dur_pct >= 0 ? 'var(--greenorb-color-success)' : 'var(--greenorb-color-danger)';
                        $rpt_dur_arrow = $rpt_dur_pct >= 0 ? '▲' : '▼';
                        $rpt_dur_trend = sprintf(
                            '<span class="greenorb-trend-badge" style="--greenorb-trend-c:%s;">%s %d%%</span>',
                            esc_attr( $rpt_dur_color ), esc_html( $rpt_dur_arrow ), abs( (int) $rpt_dur_pct )
                        );
                    }
                    ?>
                <div class="greenorb-card-group" style="--greenorb-group-cols:4">
                    <div class="greenorb-card-group__label">Engagement</div>
                    <div class="greenorb-cards">
                        <?php
                        GreenOrbStatistics_Reports_Module::stat_card( '📊 Sessions',       $data['total_sessions'],    $data['prev_total_sessions'],                    '', true,  '',              $sc_sessions );
                        GreenOrbStatistics_Reports_Module::stat_card( '🔄 Bounce Rate',    $data['bounce_rate'],       $data['prev_bounce_rate'],                        '%', false, 'lower is better', $sc_entry_exit );
                        GreenOrbStatistics_Reports_Module::stat_card_decimal( '📄 Views / Session', $data['views_per_session'], $data['prev_views_per_session'], '', 'higher is better', $sc_sessions );
                        GreenOrbStatistics_View::component( 'stat-card', array(
                            'label'     => '⏱ Avg Session',
                            'display'   => GreenOrbStatistics_Reports_Module::format_duration_plain( $rpt_avg_dur_cur ),
                            'trend'     => $rpt_dur_trend,
                            'sub_label' => 'higher is better',
                            'link'      => $sc_sessions,
                        ) );
                        ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <?php if ( $data['has_sessions'] ) : ?>
            <p class="greenorb-metric-note">ℹ️ Avg. time reflects only sessions with a measured activity beacon. Session count and bounce rate include all sessions — even no-activity visits typical of automated traffic.</p>
            <?php endif; ?>
            <?php break;

            /* ────────────────────────────── MAIN CHART ─────────────────────── */
            case 'main_chart': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>
                        <?php if ( $data['is_single_day'] ) : ?>
                            Views &amp; Unique Visitors by Hour
                        <?php else : ?>
                            Views &amp; Unique Visitors Over Time
                        <?php endif; ?>
                    </h2>
                    <div class="greenorb-chart-header-controls">
                        <?php if ( $data['comp_label'] ) : ?>
                        <label class="greenorb-comp-toggle-label">
                            <input type="checkbox" id="greenorb-comp-toggle" checked class="greenorb-comp-toggle-input">
                            Show <?php echo esc_html( $data['comp_label'] ); ?>
                        </label>
                        <?php endif; ?>
                        <?php GreenOrbStatistics_CSV_Export::render_export_form( $data['from'], $data['to'], 'summary' ); ?>
                    </div>
                </div>
                <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-main-chart', $data['line_config'], '320px' ); ?>
            </div>
            <?php GreenOrbStatistics_Inline_Script::comparison_toggle( 'greenorb-comp-toggle', 'greenorb-main-chart' ); ?>
            <?php break;

            /* ────────────────────────── PLAYS & DOWNLOADS ──────────────────── */
            case 'plays': ?>
            <?php if ( ! empty( $data['plays'] ) ) : ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>🎵 Top Played Tracks</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="description">Audio and video elements played on your site. Each row counts individual play events — including resumes after pause.</p>
                <table class="widefat striped greenorb-table">
                    <thead><tr>
                        <th class="greenorb-col-36">#</th>
                        <th>Track</th>
                        <th class="greenorb-col-120 greenorb-th-center">Plays</th>
                        <th class="greenorb-col-120 greenorb-th-center">👤 Listeners</th>
                        <?php if ( ! empty( $data['show_media_report'] ) ) : ?><th class="greenorb-col-70">Details</th><?php endif; ?>
                    </tr></thead>
                    <tbody>
                    <?php foreach ( $data['plays'] as $row ) : ?>
                        <tr>
                            <td><?php echo (int) $row['rank']; ?></td>
                            <td>
                                <?php if ( ! empty( $row['page_url'] ) ) : ?>
                                    <a class="greenorb-ext-link" href="<?php echo esc_url( $row['page_url'] ); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr( 'Played most on: ' . $row['page_url'] ); ?>"><?php echo esc_html( $row['name'] ); ?></a>
                                <?php else : ?>
                                    <span title="<?php echo esc_attr( $row['target'] ); ?>"><?php echo esc_html( $row['name'] ); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="greenorb-td-center"><?php echo (int) $row['count']; ?></td>
                            <td class="greenorb-td-center"><?php echo (int) $row['listeners']; ?></td>
                            <?php if ( ! empty( $data['show_media_report'] ) ) : ?><td><a href="<?php echo esc_url( $row['detail_url'] ); ?>" class="button button-small">View →</a></td><?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ( ! empty( $data['show_media_report'] ) ) : ?>
                <p class="greenorb-panel-btn-row">
                    <a href="<?php echo esc_url( GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-media-plays', 'range' => $data['range'], 'from' => $data['from'], 'to' => $data['to'] ), admin_url( 'admin.php' ) ), $data['crumb_trail'] ?? [] ) ); ?>" class="button button-secondary">All played tracks →</a>
                </p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php break;

            /* ──────────────────────── TOP DOWNLOADS ────────────────────────── */
            case 'downloads': ?>
            <?php if ( ! empty( $data['downloads'] ) ) : ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>⬇️ Top Downloads</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="description">Most-downloaded files in this period.</p>
                <table class="widefat striped greenorb-table">
                    <thead><tr>
                        <th class="greenorb-col-36">#</th>
                        <th>File</th>
                        <th class="greenorb-col-120 greenorb-th-center">Downloads</th>
                        <?php if ( ! empty( $data['show_media_report'] ) ) : ?><th class="greenorb-col-70">Details</th><?php endif; ?>
                    </tr></thead>
                    <tbody>
                    <?php foreach ( $data['downloads'] as $row ) : ?>
                        <tr>
                            <td><?php echo (int) $row['rank']; ?></td>
                            <td title="<?php echo esc_attr( $row['target'] ); ?>"><?php echo esc_html( $row['name'] ); ?></td>
                            <td class="greenorb-td-center"><?php echo (int) $row['count']; ?></td>
                            <?php if ( ! empty( $data['show_media_report'] ) ) : ?><td><a href="<?php echo esc_url( $row['detail_url'] ); ?>" class="button button-small">View →</a></td><?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ( ! empty( $data['show_media_report'] ) ) : ?>
                <p class="greenorb-panel-btn-row">
                    <a href="<?php echo esc_url( GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-media-downloads', 'range' => $data['range'], 'from' => $data['from'], 'to' => $data['to'] ), admin_url( 'admin.php' ) ), $data['crumb_trail'] ?? [] ) ); ?>" class="button button-secondary">All downloaded files →</a>
                </p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php break;

            /* ──────────────────────────── TOP CONTENT ──────────────────────── */
            case 'top_content': ?>
            <?php if ( $data['first_group'] && ! in_array( $data['first_group'], array( 'Categories', 'Tags' ), true ) && ! empty( $data['top_by_type'][ $data['first_group'] ] ) ) : ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>Top 10 <?php echo esc_html( $data['first_group'] ); ?></h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <?php GreenOrbStatistics_Reports_Module::render_top_table( $data['top_by_type'][ $data['first_group'] ], $data['from'], $data['to'], $data['first_group'], $data['crumb_trail'] ?? [], $data['prev_views_map'] ?? [], $data['avg_duration_map'] ?? [], $data['range'], $data['unique_visitors_map'] ?? [] ); ?>
            </div>
            <?php endif; ?>
            <?php /* Remaining content type groups — skip category/tag archive groups (shown in dedicated panels) */ ?>
            <?php foreach ( $data['group_keys'] as $gk ) :
                if ( $gk === $data['first_group'] ) continue;
                if ( in_array( $gk, array( 'Categories', 'Tags' ), true ) ) continue;
                $gk_items = $data['top_by_type'][ $gk ] ?? array();
                if ( empty( $gk_items ) ) continue;
            ?>
            <div class="greenorb-panel greenorb-panel--mt">
                <div class="greenorb-panel-header">
                    <h2>Top <?php echo count( $gk_items ); ?> <?php echo esc_html( $gk ); ?></h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <?php GreenOrbStatistics_Reports_Module::render_top_table( $gk_items, $data['from'], $data['to'], $gk, $data['crumb_trail'] ?? [], $data['prev_views_map'] ?? [], $data['avg_duration_map'] ?? [], $data['range'], $data['unique_visitors_map'] ?? [] ); ?>
            </div>
            <?php endforeach; ?>
            <?php break;

            /* ───────────────────────────── BY AUTHOR ───────────────────────── */
            case 'top_authors': ?>
            <?php if ( $data['show_authors_panel'] ) : ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>✍️ Top Authors</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="description">Views on posts grouped by author — see which writers drive the most traffic and how their performance has shifted.</p>
                <?php if ( empty( $data['top_authors'] ) ) : ?>
                    <p class="greenorb-empty">No author data for this period.</p>
                <?php else : ?>
                    <table class="widefat striped greenorb-table">
                        <thead><tr>
                            <th class="greenorb-col-36">#</th>
                            <th>Author</th>
                            <th class="greenorb-col-90 greenorb-th-center">Views</th>
                            <th class="greenorb-col-90 greenorb-th-center">Visitors</th>
                            <th class="greenorb-col-70">Trend</th>
                            <th class="greenorb-col-90 greenorb-th-center">Avg. time</th>
                            <th class="greenorb-col-70">Details</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ( $data['top_authors'] as $au ) : ?>
                        <tr>
                            <td><?php echo (int) $au['rank']; ?></td>
                            <td class="greenorb-au-name-cell">
                                <?php echo $au['avatar']; // phpcs:ignore WordPress.Security.EscapeOutput ?>
                                <?php echo esc_html( $au['display_name'] ); ?>
                            </td>
                            <td class="greenorb-td-center"><?php echo number_format( $au['total_views'] ); ?></td>
                            <td class="greenorb-td-center"><?php echo number_format( $au['visitors'] ); ?></td>
                            <td class="greenorb-td-trend <?php echo esc_attr( $au['trend_class'] ); ?>"><?php echo esc_html( $au['trend_label'] ); ?></td>
                            <td class="greenorb-td-center greenorb-td-muted"><?php echo esc_html( $au['avg_duration'] ); ?></td>
                            <td><a href="<?php echo esc_url( $au['detail_url'] ); ?>" class="button button-small">View →</a></td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="greenorb-panel-btn-row">
                        <a href="<?php echo esc_url( GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-authors&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'] ), $data['crumb_trail'] ) ); ?>" class="button button-secondary">All authors analytics →</a>
                    </p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php break;

            /* ──────────────────────────── BY CATEGORY ──────────────────────── */
            case 'categories': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>🗂 Top 10 Categories</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="description">Views on singular posts grouped by category — see which topics drive the most traffic and how engagement has shifted.</p>
                <?php if ( empty( $data['categories'] ) ) : ?>
                    <p class="greenorb-empty">No category data for this period.</p>
                <?php else : ?>
                    <table class="widefat striped greenorb-table">
                        <thead><tr>
                            <th class="greenorb-col-36">#</th>
                            <th>Category</th>
                            <th class="greenorb-col-90 greenorb-th-center">Views</th>
                            <th class="greenorb-col-90 greenorb-th-center">Visitors</th>
                            <th class="greenorb-col-70">Trend</th>
                            <th class="greenorb-col-90 greenorb-th-center">Avg. time</th>
                            <th class="greenorb-col-70">Details</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ( $data['categories'] as $cat ) : ?>
                        <tr>
                            <td><?php echo (int) $cat['rank']; ?></td>
                            <td>
                                <?php if ( $cat['url'] ) : ?>
                                    <a class="greenorb-ext-link" href="<?php echo esc_url( $cat['url'] ); ?>" target="_blank"><?php echo esc_html( $cat['name'] ); ?></a>
                                <?php else : ?>
                                    <?php echo esc_html( $cat['name'] ); ?>
                                <?php endif; ?>
                            </td>
                            <td class="greenorb-td-center"><?php echo number_format( $cat['total_views'] ); ?></td>
                            <td class="greenorb-td-center"><?php echo number_format( $cat['unique_visitors'] ); ?></td>
                            <td class="greenorb-td-trend <?php echo esc_attr( $cat['trend_class'] ); ?>"><?php echo esc_html( $cat['trend_label'] ); ?></td>
                            <td class="greenorb-td-center greenorb-td-muted"><?php echo esc_html( $cat['avg_duration'] !== null ? GreenOrbStatistics_Reports_Module::format_duration_plain( (int) $cat['avg_duration'] ) : '—' ); ?></td>
                            <td><a href="<?php echo esc_url( $cat['detail_url'] ); ?>" class="button button-small">View →</a></td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="greenorb-panel-btn-row">
                        <a href="<?php echo esc_url( GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-categories&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'] ), $data['crumb_trail'] ) ); ?>" class="button button-secondary">All categories analytics →</a>
                    </p>
                <?php endif; ?>
            </div>
            <?php /* CPT custom taxonomy panels rendered alongside categories */ ?>
            <?php if ( ! empty( $data['cpt_panels'] ) ) : ?>
            <?php foreach ( $data['cpt_panels'] as $panel ) : ?>
            <div class="greenorb-panel greenorb-panel--mt">
                <div class="greenorb-panel-header">
                    <h2><?php echo esc_html( $panel['label'] ); ?></h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="description">Views on singular posts grouped by <?php echo esc_html( strtolower( $panel['label'] ) ); ?>.</p>
                <table class="widefat striped greenorb-table">
                    <thead><tr>
                        <th class="greenorb-col-36">#</th>
                        <th><?php echo esc_html( $panel['singular_label'] ); ?></th>
                        <th class="greenorb-col-90 greenorb-th-center">Views</th>
                        <th class="greenorb-col-90 greenorb-th-center">Visitors</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ( $panel['rows'] as $row ) : ?>
                    <tr>
                        <td><?php echo (int) $row['rank']; ?></td>
                        <td>
                            <?php if ( $row['url'] ) : ?>
                                <a class="greenorb-ext-link" href="<?php echo esc_url( $row['url'] ); ?>" target="_blank"><?php echo esc_html( $row['name'] ); ?></a>
                            <?php else : ?>
                                <?php echo esc_html( $row['name'] ); ?>
                            <?php endif; ?>
                        </td>
                        <td class="greenorb-td-center"><?php echo number_format( $row['total_views'] ); ?></td>
                        <td class="greenorb-td-center"><?php echo number_format( $row['unique_visitors'] ); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
            <?php break;

            /* ───────────────────────────── BY TAG ──────────────────────────── */
            case 'tags': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>🏷 Top 10 Tags</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="description">Views on singular posts grouped by tag — identify which topics attract the most readers and how engagement has shifted.</p>
                <?php if ( empty( $data['tags'] ) ) : ?>
                    <p class="greenorb-empty">No tag data for this period.</p>
                <?php else : ?>
                    <table class="widefat striped greenorb-table">
                        <thead><tr>
                            <th class="greenorb-col-36">#</th>
                            <th>Tag</th>
                            <th class="greenorb-col-90 greenorb-th-center">Views</th>
                            <th class="greenorb-col-90 greenorb-th-center">Visitors</th>
                            <th class="greenorb-col-70">Trend</th>
                            <th class="greenorb-col-90 greenorb-th-center">Avg. time</th>
                            <th class="greenorb-col-70">Details</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ( $data['tags'] as $tag ) : ?>
                        <tr>
                            <td><?php echo (int) $tag['rank']; ?></td>
                            <td>
                                <?php if ( $tag['url'] ) : ?>
                                    <a class="greenorb-ext-link" href="<?php echo esc_url( $tag['url'] ); ?>" target="_blank"><?php echo esc_html( $tag['name'] ); ?></a>
                                <?php else : ?>
                                    <?php echo esc_html( $tag['name'] ); ?>
                                <?php endif; ?>
                            </td>
                            <td class="greenorb-td-center"><?php echo number_format( $tag['total_views'] ); ?></td>
                            <td class="greenorb-td-center"><?php echo number_format( $tag['unique_visitors'] ); ?></td>
                            <td class="greenorb-td-trend <?php echo esc_attr( $tag['trend_class'] ); ?>"><?php echo esc_html( $tag['trend_label'] ); ?></td>
                            <td class="greenorb-td-center greenorb-td-muted"><?php echo esc_html( $tag['avg_duration'] !== null ? GreenOrbStatistics_Reports_Module::format_duration_plain( (int) $tag['avg_duration'] ) : '—' ); ?></td>
                            <td><a href="<?php echo esc_url( $tag['detail_url'] ); ?>" class="button button-small">View →</a></td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="greenorb-panel-btn-row">
                        <a href="<?php echo esc_url( GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-tags&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'] ), $data['crumb_trail'] ) ); ?>" class="button button-secondary">All tags analytics →</a>
                    </p>
                <?php endif; ?>
            </div>
            <?php break;

            /* ──────────────────── CAMPAIGN ATTRIBUTION (UTM) ───────────────── */
            case 'utm': ?>
            <?php if ( $data['has_utm'] ) : ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>🎯 Campaign Attribution (UTM)</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="description">
                    <?php echo (int) $data['utm_total_visits']; ?>
                    visit<?php echo $data['utm_total_visits'] === 1 ? '' : 's'; ?>
                    in this period carried UTM parameters. Each row is a unique source / medium / campaign combination.
                </p>
                <table class="widefat striped greenorb-table">
                    <thead>
                        <tr>
                            <th class="greenorb-col-36">#</th>
                            <th>Source</th>
                            <th>Medium</th>
                            <th>Campaign</th>
                            <th class="greenorb-col-80 greenorb-th-center">Visits</th>
                            <th class="greenorb-col-80 greenorb-th-center">Visitors</th>
                            <th class="greenorb-col-70">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $data['utm_combinations'] as $i => $combo ) : ?>
                        <tr>
                            <td class="greenorb-utm-rank"><?php echo esc_html( $i + 1 ); ?></td>
                            <td><?php echo $combo['utm_source'] !== '' ? esc_html( $combo['utm_source'] ) : '<span class="greenorb-muted-dash">—</span>'; // phpcs:ignore ?></td>
                            <td><?php echo $combo['utm_medium'] !== '' ? esc_html( $combo['utm_medium'] ) : '<span class="greenorb-muted-dash">—</span>'; // phpcs:ignore ?></td>
                            <td><?php echo $combo['utm_campaign'] !== '' ? esc_html( $combo['utm_campaign'] ) : '<span class="greenorb-muted-dash">—</span>'; // phpcs:ignore ?></td>
                            <td class="greenorb-cell-visits"><?php echo number_format( $combo['visit_count'] ); ?></td>
                            <td class="greenorb-td-center"><?php echo number_format( (int) $combo['unique_visitors'] ); ?></td>
                            <td><a href="<?php echo esc_url( $combo['detail_url'] ); ?>" class="button button-small">View →</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="greenorb-panel-btn-row">
                    <a href="<?php echo esc_url( GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-utm-list&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'] ), $data['crumb_trail'] ) ); ?>" class="button button-secondary">All UTM campaigns →</a>
                </p>
            </div>
            <?php endif; ?>
            <?php break;

            /* ───────────────────── ON-SITE SEARCH TERMS ────────────────────── */
            case 'search_terms': ?>
            <?php if ( ! empty( $data['search_terms'] ) ) : ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>🔍 Top On-Site Search Terms</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="description">What visitors searched for on your site — useful for content planning.</p>
                <table class="widefat striped greenorb-table">
                    <thead><tr>
                        <th class="greenorb-col-36">#</th>
                        <th>Search term</th>
                        <th class="greenorb-col-120 greenorb-th-center">Searches</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ( $data['search_terms'] as $i => $row ) : ?>
                        <tr>
                            <td><?php echo (int) ( $i + 1 ); ?></td>
                            <td><?php echo esc_html( $row->value ); ?></td>
                            <td class="greenorb-td-center"><?php echo (int) $row->views; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="greenorb-panel-btn-row">
                    <a href="<?php echo esc_url( GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-search-terms&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'] ), $data['crumb_trail'] ) ); ?>" class="button button-secondary">All search terms →</a>
                </p>
            </div>
            <?php endif; ?>
            <?php break;

            /* ──────────────────── OUTBOUND DESTINATIONS ───────────────────── */
            case 'outbound': ?>
            <?php if ( ! empty( $data['outbound_hosts'] ) ) : ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>🔗 Top Outbound Destinations</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="description">External domains visitors clicked away to — useful for spotting partnership or exit-traffic patterns.</p>
                <table class="widefat striped greenorb-table">
                    <thead><tr>
                        <th class="greenorb-col-36">#</th>
                        <th>Domain</th>
                        <th class="greenorb-col-90 greenorb-th-center">Clicks</th>
                        <th class="greenorb-col-90 greenorb-th-center">Visitors</th>
                        <th class="greenorb-col-70">Details</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ( $data['outbound_hosts'] as $row ) : ?>
                        <tr>
                            <td><?php echo (int) $row['rank']; ?></td>
                            <td><a class="greenorb-ext-link" href="<?php echo esc_url( 'https://' . $row['host'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $row['host'] ); ?></a></td>
                            <td class="greenorb-td-center"><?php echo number_format( (int) $row['count'] ); ?></td>
                            <td class="greenorb-td-center"><?php echo number_format( (int) $row['visitors'] ); ?></td>
                            <td><a href="<?php echo esc_url( $row['detail_url'] ); ?>" class="button button-small">View →</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="greenorb-panel-btn-row">
                    <a href="<?php echo esc_url( GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-outbound&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'] ), $data['crumb_trail'] ) ); ?>" class="button button-secondary">All outbound destinations →</a>
                </p>
            </div>
            <?php endif; ?>
            <?php break;

            /* ──────────────────────── AFFILIATE LINKS ──────────────────────── */
            case 'affiliates': ?>
            <?php if ( ! empty( $data['affiliates'] ) ) : ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>💰 Top Affiliate Links</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="description">Most-clicked cloaked affiliate links in this period.</p>
                <table class="widefat striped greenorb-table">
                    <thead><tr>
                        <th class="greenorb-col-36">#</th>
                        <th>Link</th>
                        <th class="greenorb-col-90 greenorb-th-center">Clicks</th>
                        <th class="greenorb-col-90 greenorb-th-center">Visitors</th>
                        <th class="greenorb-col-70">Details</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ( $data['affiliates'] as $row ) : ?>
                        <tr>
                            <td><?php echo (int) $row['rank']; ?></td>
                            <td title="<?php echo esc_attr( $row['target'] ); ?>"><?php echo esc_html( $row['label'] ); ?></td>
                            <td class="greenorb-td-center"><?php echo number_format( (int) $row['count'] ); ?></td>
                            <td class="greenorb-td-center"><?php echo number_format( (int) $row['visitors'] ); ?></td>
                            <td><a href="<?php echo esc_url( $row['detail_url'] ); ?>" class="button button-small">View →</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="greenorb-panel-btn-row">
                    <a href="<?php echo esc_url( GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-affiliates&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'] ), $data['crumb_trail'] ) ); ?>" class="button button-secondary">All affiliate links →</a>
                </p>
            </div>
            <?php endif; ?>
            <?php break;

            /* ──────────────────────── TOP TRACKED CLICKS ───────────────────── */
            case 'clicks': ?>
            <?php if ( ! empty( $data['clicks'] ) || ! empty( $data['clicks_enabled'] ) ) : ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>👆 Top Tracked Clicks</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <?php if ( empty( $data['clicks'] ) ) : ?>
                    <p class="greenorb-empty">No tracked clicks in this period yet. Add a <code>data-greenorb-track</code> attribute to any element, or list CSS selectors under <strong>Settings &rarr; Tracking &rarr; Click tracking</strong>.</p>
                <?php else : ?>
                <p class="description">Clicks on the elements you opted into tracking (CSS selectors or a <code>data-greenorb-track</code> attribute).</p>
                <table class="widefat striped greenorb-table">
                    <thead><tr>
                        <th class="greenorb-col-36">#</th>
                        <th>Element</th>
                        <th class="greenorb-col-90 greenorb-th-center">Clicks</th>
                        <th class="greenorb-col-90 greenorb-th-center">Visitors</th>
                    </tr></thead>
                    <tbody>
                    <?php $greenorb_click_i = 0; foreach ( $data['clicks'] as $greenorb_click ) : $greenorb_click_i++; ?>
                        <tr>
                            <td><?php echo (int) $greenorb_click_i; ?></td>
                            <td><?php echo esc_html( $greenorb_click->event_target ); ?></td>
                            <td class="greenorb-td-center"><?php echo number_format( (int) $greenorb_click->count ); ?></td>
                            <td class="greenorb-td-center"><?php echo number_format( (int) $greenorb_click->unique_visitors ); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php break;

            /* ─────────────────────── SCROLL DEPTH FUNNEL ───────────────────── */
            case 'scroll_depth': ?>
            <?php if ( $data['scroll_any'] ) : ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>📜 Scroll Depth Funnel</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="description">
                    How far visitors scroll through your pages — each bar shows the number of page views where the visitor reached that depth.
                    A visitor who scrolled 75% is also counted at 25% and 50%.
                </p>
                <?php // --wide lifts the shared 640px cap: on this full-width
                      // panel the bars should span the whole panel. The
                      // post-detail funnel keeps its --narrow variant. ?>
                <div class="greenorb-scroll-funnel greenorb-scroll-funnel--wide">
                <?php foreach ( $db_milestones as $pct => $meta ) :
                    $count   = (int) ( $data['scroll_dist'][ $pct ] ?? 0 );
                    $bar_pct = $data['scroll_base'] > 0 ? round( $count / $data['scroll_base'] * 100 ) : 0;
                    $retain  = $pct > 25 && ! empty( $data['scroll_dist'][25] )
                               ? round( $count / $data['scroll_dist'][25] * 100 ) . '% of 25%'
                               : '';
                ?>
                <div title="<?php echo esc_attr( $meta['title'] ); ?>">
                    <div class="greenorb-scroll-row-header">
                        <span class="greenorb-scroll-milestone-label"><?php echo esc_html( $meta['label'] ); ?></span>
                        <span class="greenorb-scroll-count">
                            <?php echo number_format( $count ); ?> page view<?php echo $count !== 1 ? 's' : ''; ?>
                            <?php if ( $retain ) echo ' <span class="greenorb-scroll-retain">(' . esc_html( $retain ) . ')</span>'; ?>
                        </span>
                    </div>
                    <div class="greenorb-scroll-track">
                        <div class="greenorb-scroll-fill" style="--greenorb-scroll-color:<?php echo esc_attr( $meta['color'] ); ?>; --greenorb-scroll-width:<?php echo esc_attr( $bar_pct ); ?>%;"></div>
                    </div>
                </div>
                <?php endforeach; ?>
                </div>
                <?php if ( ! empty( $data['scroll_dist'][25] ) ) :
                    $db_completion_pct = round( ( $data['scroll_dist'][100] ?? 0 ) / $data['scroll_dist'][25] * 100 ); ?>
                <p class="greenorb-insight greenorb-insight--mt">
                    📌 <strong><?php echo esc_html( $db_completion_pct ); ?>%</strong> of engaged visitors (those who reached 25%) read all the way to the bottom.
                </p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php break;

            /* ──────────────────────── CHART ANNOTATIONS ────────────────────── */
            case 'annotations': ?>
            <div class="greenorb-panel greenorb-annotations-panel">
                <div class="greenorb-panel-header">
                    <h2>📌 Chart Annotations</h2>
                </div>
                <p class="description greenorb-ann-desc">Mark events on your charts to correlate traffic changes with real-world happenings — e.g. &ldquo;Published new album&rdquo;, &ldquo;Price changed&rdquo;, &ldquo;Google algorithm update&rdquo;.</p>

                <?php if ( $data['can_manage'] ) : ?>
                <form id="greenorb-annotation-form" class="greenorb-ann-form-row">
                    <div class="greenorb-ann-field">
                        <label for="greenorb-ann-date">Date</label>
                        <input type="date" id="greenorb-ann-date" name="date" required>
                    </div>
                    <div class="greenorb-ann-field greenorb-ann-field-note">
                        <label for="greenorb-ann-label">Note</label>
                        <input type="text" id="greenorb-ann-label" name="label" placeholder="e.g. Published new album" maxlength="200" required>
                    </div>
                    <div class="greenorb-ann-field">
                        <label for="greenorb-ann-color">Color</label>
                        <input type="color" id="greenorb-ann-color" name="color" value="#e87200">
                    </div>
                    <button type="submit" class="button button-primary" id="greenorb-ann-submit">Add Annotation</button>
                    <span id="greenorb-ann-msg" class="greenorb-ann-msg"></span>
                </form>
                <?php endif; ?>

                <div id="greenorb-annotations-list">
                    <?php if ( empty( $data['annotations'] ) ) : ?>
                    <p class="greenorb-empty">No annotations yet. <?php if ( $data['can_manage'] ) echo 'Add one above to mark events on your charts.'; ?></p>
                    <?php else : ?>
                    <table class="widefat striped greenorb-table">
                        <thead><tr>
                            <th class="greenorb-th-ann-date">Date</th>
                            <th>Note</th>
                            <th class="greenorb-th-ann-color">Color</th>
                            <?php if ( $data['can_manage'] ) : ?><th class="greenorb-th-ann-actions"></th><?php endif; ?>
                        </tr></thead>
                        <tbody id="greenorb-annotations-tbody">
                        <?php foreach ( $data['annotations'] as $ann ) : ?>
                        <tr id="greenorb-ann-row-<?php echo (int) $ann['id']; ?>">
                            <td><?php echo esc_html( $ann['date_label'] ); ?></td>
                            <td>
                                <span class="greenorb-ann-swatch" style="--greenorb-swatch-bg:<?php echo esc_attr( $ann['color'] ); ?>;"></span>
                                <?php echo esc_html( $ann['label'] ); ?>
                            </td>
                            <td class="greenorb-ann-color-cell"><?php echo esc_html( $ann['color'] ); ?></td>
                            <?php if ( $data['can_manage'] ) : ?>
                            <td><button type="button" class="button button-small greenorb-ann-delete" data-id="<?php echo (int) $ann['id']; ?>">Delete</button></td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
            </div>
            <?php
            // ajax_url_json / ann_nonce_json arrive pre-encoded; decode so the whole
            // config travels as one object instead of three splices into a script tag.
            GreenOrbStatistics_Inline_Script::data( 'annotations', array(
                'ajaxUrl'   => json_decode( $data['ajax_url_json'], true ),
                'nonce'     => json_decode( $data['ann_nonce_json'], true ),
                'canManage' => (bool) $data['can_manage'],
            ) );
            GreenOrbStatistics_Inline_Script::add( <<<'JS'
var cfg     = ( window.greenorbStatisticsInline || {} ).annotations || {};
var ajaxUrl = cfg.ajaxUrl || '';
var nonce   = cfg.nonce   || '';
var form    = document.getElementById('greenorb-annotation-form');
var msg     = document.getElementById('greenorb-ann-msg');

if (form) {
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        var date  = document.getElementById('greenorb-ann-date').value;
        var label = document.getElementById('greenorb-ann-label').value.trim();
        var color = document.getElementById('greenorb-ann-color').value;
        if (!date || !label) { showMsg('Date and note are required.', false); return; }
        var btn = document.getElementById('greenorb-ann-submit');
        btn.disabled = true; btn.textContent = 'Saving…';
        post('greenorb_statistics_annotation_save',
            'date=' + enc(date) + '&label=' + enc(label) + '&color=' + enc(color),
            function(resp) {
                btn.disabled = false; btn.textContent = 'Add Annotation';
                if (resp.success) {
                    showMsg('Saved. Reload page to see it on the chart.', true);
                    form.reset();
                    document.getElementById('greenorb-ann-color').value = '#e87200';
                    addRow(resp.data.id, date, label, color);
                } else {
                    showMsg((resp.data && resp.data.message) || 'Error saving.', false);
                }
            }
        );
    });
}

document.addEventListener('click', function(e) {
    if (!e.target.classList.contains('greenorb-ann-delete')) return;
    var id = e.target.getAttribute('data-id');
    if (!id || !confirm('Delete this annotation?')) return;
    e.target.disabled = true;
    post('greenorb_statistics_annotation_delete', 'id=' + enc(id), function(resp) {
        e.target.disabled = false;
        if (resp.success) { var row = document.getElementById('greenorb-ann-row-' + id); if (row) row.remove(); }
    });
});

function post(action, body, cb) {
    var xhr = new XMLHttpRequest();
    xhr.open('POST', ajaxUrl, true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onreadystatechange = function() { if (xhr.readyState !== 4) return; try { cb(JSON.parse(xhr.responseText)); } catch(e) {} };
    xhr.send('action=' + action + '&_wpnonce=' + enc(nonce) + '&' + body);
}

function enc(v) { return encodeURIComponent(v); }
function showMsg(text, ok) { if (!msg) return; msg.textContent = text; msg.style.color = ok ? '#1d7917' : '#d63638'; }
function fmtDate(iso) {
    var d = new Date(iso + 'T00:00:00');
    return d.toLocaleDateString(undefined, {year:'numeric', month:'short', day:'numeric'});
}
function esc(str) { var d = document.createElement('div'); d.appendChild(document.createTextNode(str)); return d.innerHTML; }
function addRow(id, date, label, color) {
    var tbody     = document.getElementById('greenorb-annotations-tbody');
    var canManage = !! cfg.canManage;
    if (!tbody) return;
    var tr = document.createElement('tr');
    tr.id  = 'greenorb-ann-row-' + id;
    tr.innerHTML = '<td>' + esc(fmtDate(date)) + '</td>'
        + '<td><span class="greenorb-ann-swatch" style="--greenorb-swatch-bg:' + esc(color) + ';"></span>' + esc(label) + '</td>'
        + '<td class="greenorb-ann-color-cell">' + esc(color) + '</td>'
        + (canManage ? '<td><button type="button" class="button button-small greenorb-ann-delete" data-id="' + id + '">Delete</button></td>' : '');
    tbody.insertBefore(tr, tbody.firstChild);
    var empty = document.querySelector('#greenorb-annotations-list .greenorb-empty');
    if (empty) empty.style.display = 'none';
}
JS );
            ?>
            <?php break;

            /* ──────────────────────── SESSION DEPTH ───────────────────────── */
            case 'session_depth': ?>
            <?php if ( $data['has_sessions'] && $data['session_depth']->total > 0 ) :
                $sd = $data['session_depth']; ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">📊 Session Depth</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="greenorb-chart-meta">How many pages do visitors view per session? Deeper sessions signal stronger content engagement.</p>
                <div class="greenorb-depth-bars">
                    <?php
                    $sd_bands = array(
                        array( 'label' => '1 page (bounced)', 'count' => $sd->depth_1,     'pct' => $sd->pct_1,     'color' => '#d63638', 'title' => 'Visitors who left after viewing just one page' ),
                        array( 'label' => '2–3 pages',        'count' => $sd->depth_2_3,   'pct' => $sd->pct_2_3,   'color' => '#e87200', 'title' => 'Light exploration — viewed 2 or 3 pages' ),
                        array( 'label' => '4–6 pages',        'count' => $sd->depth_4_6,   'pct' => $sd->pct_4_6,   'color' => '#1d7917', 'title' => 'Moderate engagement — viewed 4 to 6 pages' ),
                        array( 'label' => '7+ pages',         'count' => $sd->depth_7plus, 'pct' => $sd->pct_7plus, 'color' => '#2271b1', 'title' => 'Deep engagement — viewed 7 or more pages' ),
                    );
                    foreach ( $sd_bands as $band ) : ?>
                    <div class="greenorb-depth-row" title="<?php echo esc_attr( $band['title'] ); ?>">
                        <div class="greenorb-depth-row-header">
                            <span class="greenorb-depth-label"><?php echo esc_html( $band['label'] ); ?></span>
                            <span class="greenorb-depth-count"><?php echo number_format( $band['count'] ); ?> <span class="greenorb-depth-pct">(<?php echo (int) $band['pct']; ?>%)</span></span>
                        </div>
                        <div class="greenorb-depth-track">
                            <div class="greenorb-depth-fill" style="--greenorb-depth-color:<?php echo esc_attr( $band['color'] ); ?>; width:<?php echo (int) $band['pct']; ?>%;"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php if ( $sd->pct_1 < 40 ) : ?>
                <p class="greenorb-insight greenorb-insight--mt">📌 Only <strong><?php echo (int) $sd->pct_1; ?>%</strong> of sessions are single-page — your content is keeping visitors engaged.</p>
                <?php elseif ( $sd->pct_1 > 70 ) : ?>
                <p class="greenorb-insight greenorb-insight--mt greenorb-insight--warn">⚠️ <strong><?php echo (int) $sd->pct_1; ?>%</strong> of sessions are single-page. Consider improving internal linking or related content to encourage exploration.</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php break;

            /* ──────────────────────── SESSION DURATION BANDS ──────────────── */
            case 'session_duration_bands': ?>
            <?php if ( $data['has_sessions'] && $data['session_duration_bands']->total > 0 ) :
                $sdb = $data['session_duration_bands'];
                $sdb_total = $sdb->total; ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">⏱ Session Duration</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="greenorb-chart-meta">How long do visitors stay? Average session duration: <strong><?php
                    $sdb_avg = $sdb->avg_duration_seconds;
                    if ( $sdb_avg < 60 ) echo esc_html( $sdb_avg . 's' );
                    else { $m = floor( $sdb_avg / 60 ); $s = $sdb_avg % 60; echo esc_html( $m . 'm' . ( $s > 0 ? ' ' . $s . 's' : '' ) ); }
                ?></strong>.</p>
                <div class="greenorb-depth-bars">
                    <?php
                    $sdb_bands = array(
                        array( 'label' => '< 30 seconds',  'count' => $sdb->instant, 'color' => '#d63638', 'title' => 'Very short sessions — likely immediate exits' ),
                        array( 'label' => '30s – 2 mins',  'count' => $sdb->brief,   'color' => '#e87200', 'title' => 'Brief sessions — some engagement' ),
                        array( 'label' => '2 – 5 mins',    'count' => $sdb->engaged, 'color' => '#1d7917', 'title' => 'Engaged sessions — reading or listening' ),
                        array( 'label' => '5+ minutes',    'count' => $sdb->deep,    'color' => '#2271b1', 'title' => 'Deep sessions — strong engagement' ),
                    );
                    foreach ( $sdb_bands as $band ) :
                        $pct = $sdb_total > 0 ? (int) round( $band['count'] / $sdb_total * 100 ) : 0;
                    ?>
                    <div class="greenorb-depth-row" title="<?php echo esc_attr( $band['title'] ); ?>">
                        <div class="greenorb-depth-row-header">
                            <span class="greenorb-depth-label"><?php echo esc_html( $band['label'] ); ?></span>
                            <span class="greenorb-depth-count"><?php echo number_format( $band['count'] ); ?> <span class="greenorb-depth-pct">(<?php echo esc_html( $pct ); ?>%)</span></span>
                        </div>
                        <div class="greenorb-depth-track">
                            <div class="greenorb-depth-fill" style="--greenorb-depth-color:<?php echo esc_attr( $band['color'] ); ?>; width:<?php echo esc_attr( $pct ); ?>%;"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            <?php break;

            /* ──────────────────────── ENTRY PAGE BOUNCE RATES ─────────────── */
            case 'entry_bounce': ?>
            <?php if ( $data['has_sessions'] && ! empty( $data['entry_bounce_rows'] ) ) : ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">🚪 Entry Page Bounce Rates</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="greenorb-chart-meta">Which pages are losing visitors immediately after they land? Lower bounce rate = more engaging entry.</p>
                <table class="widefat striped greenorb-table greenorb-entry-bounce-table greenorb-cs-sortable">
                    <thead>
                        <tr>
                            <th class="greenorb-ebt-col-rank">#</th>
                            <th class="greenorb-ebt-col-page" data-sort="text">Entry Page</th>
                            <th class="greenorb-ebt-col-num" data-sort="number">Sessions</th>
                            <th class="greenorb-ebt-col-num" data-sort="number">Bounced</th>
                            <th class="greenorb-ebt-col-num" data-sort="percent">Bounce Rate</th>
                            <th class="greenorb-ebt-col-bar">Engagement</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $data['entry_bounce_rows'] as $ebr_i => $ebr ) :
                        $ebr_br  = (int) $ebr->bounce_rate_pct;
                        $ebr_cls = $ebr_br >= 70 ? 'greenorb-val--danger' : ( $ebr_br <= 30 ? 'greenorb-val--good' : '' );
                        $ebr_bar_color = $ebr_br >= 70 ? '#d63638' : ( $ebr_br <= 30 ? '#1d7917' : '#e87200' );
                        if ( $ebr->page_type === 'single' && (int) $ebr->post_id > 0 ) {
                            $ebr_post  = get_post( (int) $ebr->post_id );
                            $ebr_title = $ebr_post ? $ebr_post->post_title : ( ! empty( $ebr->post_title ) ? $ebr->post_title : '(deleted)' );
                            $ebr_url   = $ebr_post ? get_permalink( $ebr_post ) : '';
                        } else {
                            $ebr_title = class_exists( 'GreenOrbStatistics_PageType' ) ? GreenOrbStatistics_PageType::get_label( $ebr->page_type ) : $ebr->page_type;
                            $ebr_url   = '';
                        }
                    ?>
                    <tr>
                        <td class="greenorb-ebt-col-rank"><?php echo esc_html( $ebr_i + 1 ); ?></td>
                        <td class="greenorb-ebt-col-page greenorb-ebt-title"><?php echo $ebr_url ? '<a class="greenorb-ext-link" href="' . esc_url( $ebr_url ) . '" target="_blank">' . esc_html( $ebr_title ) . '</a>' : esc_html( $ebr_title ); ?></td>
                        <td class="greenorb-ebt-col-num"><?php echo number_format( (int) $ebr->total_sessions ); ?></td>
                        <td class="greenorb-ebt-col-num"><?php echo number_format( (int) $ebr->bounce_sessions ); ?></td>
                        <td class="greenorb-ebt-col-num <?php echo esc_attr( $ebr_cls ); ?>"><?php echo esc_html( $ebr_br ); ?>%</td>
                        <td class="greenorb-ebt-col-bar">
                            <div class="greenorb-mini-bar-track">
                                <div class="greenorb-mini-bar-fill" style="width:<?php echo esc_attr( max( 0, 100 - $ebr_br ) ); ?>%; background:<?php echo esc_attr( $ebr_bar_color ); ?>;"></div>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
            <?php break;

            /* ──────────────────────── VISITOR LOYALTY ──────────────────────── */
            case 'visitor_loyalty': ?>
            <?php if ( $data['has_sessions'] && $data['loyalty_segments']->total_visitors > 0 ) :
                $ls = $data['loyalty_segments'];
                $ls_pct = function( int $n ) use ( $ls ): int {
                    return $ls->total_visitors > 0 ? (int) round( $n / $ls->total_visitors * 100 ) : 0;
                };
            ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">🏆 Visitor Loyalty</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="greenorb-chart-meta">How often do visitors come back? Based on lifetime session count for visitors active in this period.</p>
                <div class="greenorb-depth-bars">
                    <?php
                    $ls_bands = array(
                        array( 'label' => '🆕 New (1 session ever)',        'count' => $ls->new_visitors,       'pct' => $ls_pct( $ls->new_visitors ),       'color' => '#2271b1', 'title' => 'Visitors with only one session in their entire history' ),
                        array( 'label' => '↩️ Returning (2–4 sessions)',    'count' => $ls->returning_visitors, 'pct' => $ls_pct( $ls->returning_visitors ), 'color' => '#1d7917', 'title' => 'Visitors who have come back at least once' ),
                        array( 'label' => '⭐ Loyal (5+ sessions)',          'count' => $ls->loyal_visitors,     'pct' => $ls_pct( $ls->loyal_visitors ),     'color' => '#e87200', 'title' => 'Highly loyal visitors — 5 or more sessions' ),
                    );
                    foreach ( $ls_bands as $band ) : ?>
                    <div class="greenorb-depth-row" title="<?php echo esc_attr( $band['title'] ); ?>">
                        <div class="greenorb-depth-row-header">
                            <span class="greenorb-depth-label"><?php echo esc_html( $band['label'] ); ?></span>
                            <span class="greenorb-depth-count"><?php echo number_format( $band['count'] ); ?> <span class="greenorb-depth-pct">(<?php echo (int) $band['pct']; ?>%)</span></span>
                        </div>
                        <div class="greenorb-depth-track">
                            <div class="greenorb-depth-fill" style="--greenorb-depth-color:<?php echo esc_attr( $band['color'] ); ?>; width:<?php echo (int) $band['pct']; ?>%;"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php if ( $ls->loyal_visitors > 0 ) : ?>
                <p class="greenorb-insight greenorb-insight--mt">⭐ <strong><?php echo number_format( $ls->loyal_visitors ); ?></strong> loyal visitor<?php echo $ls->loyal_visitors !== 1 ? 's' : ''; ?> (<?php echo esc_html( $ls_pct( $ls->loyal_visitors ) ); ?>%) have visited 5 or more times — your most engaged audience.</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php break;

            /* ──────────────────────── SESSION CONVERSION ───────────────────── */
            case 'session_conversion': ?>
            <?php if ( $data['has_sessions'] && $data['session_conversion']->total_sessions > 0 && ( $data['session_conversion']->sessions_with_play > 0 || $data['session_conversion']->sessions_with_download > 0 ) ) :
                $sc = $data['session_conversion']; ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">🎵 Media Conversion</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="greenorb-chart-meta">What percentage of sessions resulted in a media action? Out of <strong><?php echo number_format( $sc->total_sessions ); ?></strong> sessions.</p>
                <div class="greenorb-depth-bars">
                    <?php
                    $sc_bands = array();
                    if ( $sc->sessions_with_play > 0 ) {
                        $sc_bands[] = array( 'label' => '▶️ Sessions with a play',     'count' => $sc->sessions_with_play,     'pct' => $sc->play_conv_pct,     'color' => '#1d7917', 'title' => 'Sessions that included at least one track play' );
                    }
                    if ( $sc->sessions_with_download > 0 ) {
                        $sc_bands[] = array( 'label' => '⬇️ Sessions with a download', 'count' => $sc->sessions_with_download, 'pct' => $sc->download_conv_pct, 'color' => '#2271b1', 'title' => 'Sessions that included at least one download' );
                    }
                    foreach ( $sc_bands as $band ) : ?>
                    <div class="greenorb-depth-row" title="<?php echo esc_attr( $band['title'] ); ?>">
                        <div class="greenorb-depth-row-header">
                            <span class="greenorb-depth-label"><?php echo esc_html( $band['label'] ); ?></span>
                            <span class="greenorb-depth-count"><?php echo number_format( $band['count'] ); ?> <span class="greenorb-depth-pct">(<?php echo (int) $band['pct']; ?>%)</span></span>
                        </div>
                        <div class="greenorb-depth-track">
                            <div class="greenorb-depth-fill" style="--greenorb-depth-color:<?php echo esc_attr( $band['color'] ); ?>; width:<?php echo (int) $band['pct']; ?>%;"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <p class="greenorb-insight greenorb-insight--mt">📌 <strong><?php echo (int) $sc->any_conv_pct; ?>%</strong> of sessions included at least one play or download.</p>
            </div>
            <?php endif; ?>
            <?php break;

            /* ── BUSIEST HOUR OF DAY ── */
            case 'busiest_hours': ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">⏰ Busiest Hour of Day</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="greenorb-chart-meta">When during the day do your visitors arrive? Times are in server local time.</p>
                <?php if ( $data['hourly_is_empty'] ) : ?>
                <p class="greenorb-no-data">No data for this period.</p>
                <?php else : ?>
                <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-rpt-hourly-dist', $data['hourly_config'], '220px' ); ?>
                <?php if ( $data['peak_hour'] !== null ) : ?>
                <p class="greenorb-chart-meta" style="margin-top:.5em;">
                    📌 Peak activity around <strong><?php echo esc_html( $data['peak_hour'] ); ?></strong>
                    (<?php echo number_format( $data['peak_count'] ); ?> views)
                </p>
                <?php endif; ?>
                <?php endif; ?>
            </div>
            <?php break;

            /* ── BUSIEST DAY OF WEEK ── */
            case 'busiest_dow': ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">📅 Busiest Day of Week</h2>
                    <span class="greenorb-panel-range-label"><?php echo esc_html( $data['range_label'] ); ?></span>
                </div>
                <p class="greenorb-chart-meta">Which day brings the most traffic? Use this to plan your publishing schedule.</p>
                <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-rpt-dow-dist', $data['dow_dist_chart'], '220px' ); ?>
            </div>
            <?php break;

            endswitch;
        endforeach;
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        </div>
        <?php endif;
    endforeach; ?>

</div>
