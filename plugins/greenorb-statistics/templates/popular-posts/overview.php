<?php
/**
 * Template: Overview (main landing page)
 *
 * Philosophy: this is a control-centre / morning-dashboard — quick reads and
 * links out to specialist pages.  Deep analysis lives in Reports, Visitors,
 * Geography, Devices, Referrers, and Media Report.
 *
 * Expected $data keys:
 *   ov_range (string), from, to, range_label, ov_base_url
 *   nav_sections  (array)  [ ['label', 'url', 'desc'], … ]
 *   cards         (array)  [ ['icon', 'label', 'val', 'trend_str', 'trend_color', 'url'], … ]
 *   (today_views, today_trend_str, today_trend_class passed but now folded into cards[])
 *   line_chart    (array)  Sparkline Chart.js config (no axes/legend)
 *   chart_header  (string)
 *   top_content   (array)  pre-processed: title, link, type, bg, fc, recent, detail_url
 *   referrers     (array)  rows + ref_detail_url pre-attached
 *   countries     (array)  rows + flag, geo_detail_url pre-attached
 *   ov_media      (array)  pre-processed: filename, target, label, bg, fc, media_type, unique_visitors
 *   full_report_url, ref_report_url, geo_report_url, media_report_url
 *   visitors_url, devices_url  (string)  — for stat card links
 *   ov_mobile_pct  (int)    Mobile share of views 0-100
 *   ov_top_source  (object|null)  Top referrer row (referrer_host, unique_visitors)
 *   ref_type_labels (array)
 *   layout_order (array), layout_hidden (array), layout_registry (array)
 *
 * Override: copy to {theme}/greenorb-statistics/popular-posts/overview.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">

    <div class="greenorb-header">
        <div>
            <h1>📊 Overview</h1>
            <p class="greenorb-subtitle">What's happening on your site right now.</p>
        </div>
        <button type="button" id="greenorb-customize-btn" class="greenorb-customize-btn" aria-expanded="false" aria-controls="greenorb-layout-drawer">
            ⚙ Customize Layout
        </button>
    </div>

    <?php GreenOrbStatistics_Layout_Helper::render_drawer( $data['layout_order'], $data['layout_registry'], $data['layout_hidden'], $data['layout_widths'] ); ?>

    <?php
    foreach ( $data['layout_visible_rows'] as $greenorb_row ) :
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        <div class="greenorb-panel-row greenorb-panel-row--<?php echo esc_attr( $greenorb_row['type'] ); ?>">
        <?php endif;
        foreach ( $greenorb_row['panels'] as $panel_id ) :
            switch ( $panel_id ) :

            /* ── NAVIGATION HUB ── */
            case 'nav_hub': ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">🧭 Quick Navigation</h2>
                    <p class="greenorb-panel-desc">Jump to any section of your analytics.</p>
                </div>
                <div class="greenorb-nav-grid">
                    <?php foreach ( $data['nav_sections'] as $sec ) : ?>
                    <a href="<?php echo esc_url( $sec['url'] ); ?>" class="greenorb-nav-card">
                        <div class="greenorb-nav-card__title"><?php echo esc_html( $sec['label'] ); ?></div>
                        <div class="greenorb-nav-card__desc"><?php echo esc_html( $sec['desc'] ); ?></div>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php break;

            /* ── PERIOD SUMMARY CARDS ── */
            case 'stat_cards': ?>
            <div class="greenorb-period-cards greenorb-cards--mb">
                <?php foreach ( $data['periods'] as $per ) :
                    $vp = $per['views_pct'];
                    $up = $per['visitors_pct'];
                ?>
                <a href="<?php echo esc_url( $per['report_url'] ); ?>" class="greenorb-period-card">
                    <div class="greenorb-period-card__label"><?php echo esc_html( $per['label'] ); ?></div>
                    <div class="greenorb-period-card__primary">
                        <div class="greenorb-period-card__headline">
                            <span class="greenorb-period-card__views"><?php echo number_format( $per['views'] ); ?></span>
                            <span class="greenorb-period-card__metric">👁 views</span>
                        </div>
                        <?php if ( $vp !== null ) : ?>
                        <div class="greenorb-period-card__trend <?php echo $vp >= 0 ? 'greenorb-trend--positive' : 'greenorb-trend--negative'; ?>">
                            <?php echo esc_html( ( $vp >= 0 ? '↑' : '↓' ) . abs( $vp ) . '% ' . $per['comp_label'] ); ?>
                        </div>
                        <?php elseif ( $per['comp_label'] ) : ?>
                        <div class="greenorb-period-card__trend"><?php echo esc_html( $per['comp_label'] ); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="greenorb-period-card__visitors">👤 <?php echo number_format( $per['visitors'] ); ?> visitors<?php if ( ! empty( $per['sessions'] ) ) : ?> &nbsp;·&nbsp; 🔁 <?php echo number_format( $per['sessions'] ); ?> sessions<?php if ( $per['engaged'] !== null ) : ?>, <span class="greenorb-period-card__engaged" title="Sessions with 2+ pages, 15+ seconds of real time on page, or a scroll half way down. The rest bounced. Sessions → Engaged only lists them."><?php echo number_format( (int) $per['engaged'] ); ?> engaged</span><?php endif; ?><?php endif; ?></div>
                    <?php if ( $per['has_sessions'] ) :
                        $br_now   = $per['bounce_rate'];
                        $br_prev  = $per['comp_bounce'];
                        $br_dir   = ( $br_prev !== null && $br_now !== null )
                            ? ( $br_now < $br_prev ? '↓' : ( $br_now > $br_prev ? '↑' : '' ) )
                            : '';
                        $br_cls   = ( $br_prev !== null && $br_now !== null )
                            ? ( $br_now < $br_prev ? 'greenorb-sess-good' : ( $br_now > $br_prev ? 'greenorb-sess-bad' : '' ) )
                            : '';
                        // Duration formatting helper
                        $fmt_dur  = function( ?int $s ): string {
                            if ( $s === null || $s <= 0 ) return '—';
                            if ( $s < 60 )  return $s . 's';
                            $m = floor( $s / 60 ); $sec = $s % 60;
                            return $m . 'm' . ( $sec > 0 ? ' ' . $sec . 's' : '' );
                        };
                        $dur_now  = $per['avg_duration'];
                        $dur_prev = $per['comp_avg_duration'] ?? null;
                        $dur_dir  = ( $dur_prev !== null && $dur_now !== null && $dur_prev > 0 )
                            ? ( $dur_now > $dur_prev ? '↑' : ( $dur_now < $dur_prev ? '↓' : '' ) )
                            : '';
                        $dur_cls  = ( $dur_prev !== null && $dur_now !== null && $dur_prev > 0 )
                            ? ( $dur_now > $dur_prev ? 'greenorb-sess-good' : ( $dur_now < $dur_prev ? 'greenorb-sess-bad' : '' ) )
                            : '';
                    ?>
                    <div class="greenorb-period-card__session-stats">
                        <span class="greenorb-sess-label">🔄 Bounce rate</span>
                        <span class="greenorb-sess-value <?php echo esc_attr( $br_cls ); ?>"><?php echo esc_html( $br_now . '%' . ( $br_dir ? ' ' . $br_dir : '' ) ); ?></span>
                        <?php if ( $per['avg_pages'] !== null ) : ?>
                        <span class="greenorb-sess-label">📄 Pages/session</span>
                        <span class="greenorb-sess-value"><?php echo esc_html( number_format( (float) $per['avg_pages'], 1 ) ); ?></span>
                        <?php endif; ?>
                        <?php if ( $dur_now !== null && $dur_now > 0 ) : ?>
                        <span class="greenorb-sess-label">⏱ Avg. time</span>
                        <span class="greenorb-sess-value <?php echo esc_attr( $dur_cls ); ?>"><?php echo esc_html( $fmt_dur( $dur_now ) . ( $dur_dir ? ' ' . $dur_dir : '' ) ); ?></span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </a>
                <?php endforeach; ?>
            </div>
            <?php if ( array_filter( array_column( $data['periods'], 'has_sessions' ) ) ) : ?>
            <p class="greenorb-metric-note">ℹ️ Avg. time reflects only sessions with a measured activity beacon. Session count and bounce rate include all sessions — even no-activity visits typical of automated traffic.</p>
            <?php endif; ?>
            <?php if ( ! empty( $data['ov_filtered_week'] ) ) : ?>
            <p class="greenorb-metric-note" title="Hits rejected by bot detection (crawlers, headless browsers, rate limits) before being counted. Privacy-based exclusions such as Do Not Track are not included in this number.">🛡 <?php echo number_format( $data['ov_filtered_week'] ); ?> hits were filtered as automated traffic in the last 7 days and are not counted above.<?php if ( ! empty( $data['ov_filtered_url'] ) ) : ?> <a href="<?php echo esc_url( $data['ov_filtered_url'] ); ?>">See what was filtered →</a><?php endif; ?></p>
            <?php endif; ?>
            <?php break;

            /* ── TRAFFIC SPARKLINE ── */
            case 'traffic_chart': ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">📈 Traffic Trend — Last 30 Days</h2>
                    <a href="<?php echo esc_url( $data['full_report_url'] ); ?>" class="button button-secondary greenorb-btn-sm">Full traffic report →</a>
                </div>
                <p class="greenorb-chart-meta">Page views over the selected period. Open the full report for per-day breakdowns, unique visitors, and CSV export.</p>
                <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-ov-sparkline', $data['line_chart'], '120px' ); ?>
            </div>
            <?php break;

            /* ── DEVICE BREAKDOWN ── */
            case 'mobile_share': ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">📱 Device Breakdown</h2>
                    <span class="greenorb-panel-range-label">Last 30 days</span>
                </div>
                <?php
                $dev_mobile  = (int) $data['ov_mobile_pct'];
                $dev_tablet  = (int) $data['ov_tablet_pct'];
                $dev_desktop = (int) $data['ov_desktop_pct'];
                ?>
                <div class="greenorb-device-bar-track">
                    <div class="greenorb-device-bar-fill greenorb-device-bar-fill--mobile" style="--greenorb-mobile-bar-w:<?php echo esc_attr( $dev_mobile ); ?>%;"></div>
                    <div class="greenorb-device-bar-fill greenorb-device-bar-fill--tablet" style="--greenorb-mobile-bar-w:<?php echo esc_attr( $dev_tablet ); ?>%;"></div>
                    <div class="greenorb-device-bar-fill greenorb-device-bar-fill--desktop" style="--greenorb-mobile-bar-w:<?php echo esc_attr( $dev_desktop ); ?>%;"></div>
                </div>
                <div class="greenorb-device-legend">
                    <span class="greenorb-device-legend__item greenorb-device-legend__item--mobile">
                        <span class="greenorb-device-legend__dot"></span>
                        <?php echo esc_html( $dev_mobile ); ?>% mobile
                    </span>
                    <span class="greenorb-device-legend__item greenorb-device-legend__item--tablet">
                        <span class="greenorb-device-legend__dot"></span>
                        <?php echo esc_html( $dev_tablet ); ?>% tablet
                    </span>
                    <span class="greenorb-device-legend__item greenorb-device-legend__item--desktop">
                        <span class="greenorb-device-legend__dot"></span>
                        <?php echo esc_html( $dev_desktop ); ?>% desktop
                    </span>
                </div>
                <a href="<?php echo esc_url( $data['devices_url'] ); ?>" class="button button-secondary greenorb-btn-sm">Full devices report →</a>
            </div>
            <?php break;

            /* ── TOP CONTENT (top 5, compact) ── */
            case 'top_content': ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">🏆 Top 5 Most Visited</h2>
                    <span class="greenorb-panel-range-label">Last 30 days</span>
                </div>
                <?php if ( empty( $data['top_content'] ) ) : ?>
                    <p class="greenorb-empty">No data yet — views will appear after your first visitors.</p>
                <?php else : ?>
                <table class="widefat striped greenorb-table greenorb-table--mt">
                    <thead>
                        <tr>
                            <th class="greenorb-th-num">#</th>
                            <th>Title</th>
                            <th class="greenorb-th-type">Type</th>
                            <th class="greenorb-th-visits greenorb-th-center">Visits</th>
                            <th class="greenorb-th-visitors greenorb-th-center">Visitors</th>
                            <th class="greenorb-col-70 greenorb-th-center">Avg. time</th>
                            <th class="greenorb-th-action">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $data['top_content'] as $i => $row ) : ?>
                    <tr>
                        <td class="greenorb-td-row-num"><?php echo esc_html( $i + 1 ); ?></td>
                        <td>
                            <?php if ( ! empty( $row['link'] ) ) : ?>
                                <a class="greenorb-ext-link" href="<?php echo esc_url( $row['link'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $row['title'] ); ?></a>
                            <?php else : ?>
                                <?php echo esc_html( $row['title'] ); ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="greenorb-content-badge <?php echo esc_attr( $row['type_class'] ); ?>">
                                <?php echo esc_html( $row['type'] ); ?>
                            </span>
                        </td>
                        <td class="greenorb-td-center--bold"><?php echo number_format( $row['visits'] ); ?></td>
                        <td class="greenorb-td-center--bold"><?php echo number_format( $row['recent'] ); ?></td>
                        <td class="greenorb-td-muted greenorb-td-center"><?php echo esc_html( GreenOrbStatistics_Reports_Module::format_duration_plain( (int) ( $row['avg_duration'] ?? 0 ) ) ); ?></td>
                        <td><a href="<?php echo esc_url( $row['detail_url'] ); ?>" class="button button-small">View →</a></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="greenorb-panel-btn-row">
                    <a href="<?php echo esc_url( $data['posts_report_url'] ); ?>" class="button button-secondary">View all posts →</a>
                    <a href="<?php echo esc_url( $data['pages_report_url'] ); ?>" class="button button-secondary">View all pages →</a>
                </p>
                <?php endif; ?>
            </div>
            <?php break;

            /* ── TRAFFIC SOURCES (top 5, compact) ── */
            case 'traffic_sources':
                if ( ! empty( $data['referrers'] ) ) : ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">🔗 Top 5 Referrers</h2>
                    <span class="greenorb-panel-range-label">Last 30 days</span>
                </div>
                <table class="widefat striped greenorb-table greenorb-table--mt">
                    <thead>
                        <tr>
                            <th>Source</th>
                            <th class="greenorb-th-type">Type</th>
                            <th class="greenorb-th-visits greenorb-th-center">Visits</th>
                            <th class="greenorb-th-visitors greenorb-th-center">Visitors</th>
                            <th class="greenorb-th-action">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $data['referrers'] as $ref ) : ?>
                    <tr>
                        <td><a class="greenorb-ext-link" href="<?php echo esc_url( 'https://' . $ref['referrer_host'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $ref['referrer_host'] ); ?></a></td>
                        <td class="greenorb-td-type-muted"><?php echo esc_html( $data['ref_type_labels'][ $ref['referrer_type'] ] ?? ucfirst( $ref['referrer_type'] ) ); ?></td>
                        <td class="greenorb-td-center--bold"><?php echo number_format( $ref['view_count'] ); ?></td>
                        <td class="greenorb-td-center--bold"><?php echo number_format( (int) $ref['unique_visitors'] ); ?></td>
                        <td><a href="<?php echo esc_url( $ref['ref_detail_url'] ); ?>" class="button button-small">View →</a></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="greenorb-mt-sm">
                    <a href="<?php echo esc_url( $data['ref_report_url'] ); ?>" class="button button-secondary">Full traffic sources →</a>
                </p>
            </div>
            <?php endif; ?>
            <?php break;

            /* ── TOP COUNTRIES ── */
            case 'countries': ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">🌍 Top 5 Countries</h2>
                    <span class="greenorb-panel-range-label">Last 30 days</span>
                </div>
                <?php if ( empty( $data['countries'] ) ) : ?>
                    <p class="greenorb-empty greenorb-empty--mt">No geographic data yet — make sure a GeoIP database is installed in Settings.</p>
                <?php else : ?>
                <table class="widefat striped greenorb-table greenorb-table--mt">
                    <thead>
                        <tr>
                            <th>Country</th>
                            <th class="greenorb-th-visits greenorb-th-center">Visits</th>
                            <th class="greenorb-th-visitors greenorb-th-center">Visitors</th>
                            <th class="greenorb-th-action">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $data['countries'] as $ctry ) : ?>
                    <tr>
                        <td><?php echo $ctry->flag ? esc_html( $ctry->flag ) . ' ' : ''; ?><?php echo esc_html( GreenOrbStatistics_Geo_Detector::get_country_name( $ctry->country_code ?? '' ) ?: $ctry->country_code ); ?></td>
                        <td class="greenorb-td-center--bold"><?php echo number_format( (int) $ctry->view_count ); ?></td>
                        <td class="greenorb-td-center--bold"><?php echo number_format( (int) $ctry->unique_visitors ); ?></td>
                        <td><a href="<?php echo esc_url( $ctry->geo_detail_url ); ?>" class="button button-small">View →</a></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="greenorb-mt-sm">
                    <a href="<?php echo esc_url( $data['geo_report_url'] ); ?>" class="button button-secondary">Full geography report →</a>
                </p>
                <?php endif; ?>
            </div>
            <?php break;

            /* ── MEDIA & DOWNLOADS ── */
            case 'media':
                if ( ! empty( $data['ov_media'] ) ) : ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">🎵 Top 5 Tracks &amp; Downloads</h2>
                    <span class="greenorb-panel-range-label">Last 30 days</span>
                </div>
                <table class="widefat striped greenorb-table greenorb-table--mt">
                    <thead>
                        <tr>
                            <th class="greenorb-th-num">#</th>
                            <th>Track / File</th>
                            <th class="greenorb-col-110">Type</th>
                            <th class="greenorb-th-visits greenorb-th-center">Visits</th>
                            <th class="greenorb-th-visitors greenorb-th-center">Visitors</th>
                            <th class="greenorb-th-action">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ( $data['ov_media'] as $i => $row ) : ?>
                    <tr>
                        <td class="greenorb-td-row-num"><?php echo esc_html( $i + 1 ); ?></td>
                        <td class="greenorb-td-break">
                            <?php
                            $ov_media_link  = ! empty( $row['page_url'] ) ? $row['page_url'] : $row['target'];
                            $ov_media_title = ! empty( $row['page_url'] ) ? 'Played/downloaded most on: ' . $row['page_url'] : $row['target'];
                            ?>
                            <a class="greenorb-ext-link" href="<?php echo esc_url( $ov_media_link ); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr( $ov_media_title ); ?>">
                                <?php echo esc_html( $row['filename'] ); ?>
                            </a>
                        </td>
                        <td>
                            <span class="greenorb-content-badge <?php echo esc_attr( $row['type_class'] ); ?>">
                                <?php echo esc_html( $row['label'] ); ?>
                            </span>
                        </td>
                        <td class="greenorb-td-center--bold"><?php echo number_format( $row['visits'] ); ?></td>
                        <td class="greenorb-td-center--bold"><?php echo number_format( (int) $row['unique_visitors'] ); ?></td>
                        <td><a href="<?php echo esc_url( $row['detail_url'] ); ?>" class="button button-small">View →</a></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ( ! empty( $data['show_media_report'] ) ) : ?>
                <p class="greenorb-mt-sm">
                    <a href="<?php echo esc_url( $data['media_report_url'] ); ?>" class="button button-secondary">Full media report →</a>
                </p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php break;

            /* ── NEW VS RETURNING ── */
            case 'nvr': ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">🔄 New vs Returning</h2>
                    <span class="greenorb-panel-range-label">Last 30 days</span>
                </div>
                <?php
                $nvr_new_pct = (int) $data['nvr_new_pct'];
                $nvr_ret_pct = (int) $data['nvr_ret_pct'];
                $nvr_new     = (int) $data['nvr_new'];
                $nvr_ret     = (int) $data['nvr_ret'];
                $nvr_total   = (int) $data['nvr_total'];
                ?>
                <div class="greenorb-nvr-bar-track">
                    <div class="greenorb-nvr-bar-fill greenorb-nvr-bar-fill--new" style="--greenorb-nvr-new-w:<?php echo esc_attr( $nvr_new_pct ); ?>%;"></div>
                    <div class="greenorb-nvr-bar-fill greenorb-nvr-bar-fill--ret" style="--greenorb-nvr-ret-w:<?php echo esc_attr( $nvr_ret_pct ); ?>%;"></div>
                </div>
                <div class="greenorb-nvr-legend">
                    <span class="greenorb-nvr-legend__item greenorb-nvr-legend__item--new">
                        <span class="greenorb-nvr-legend__dot"></span>
                        <strong><?php echo esc_html( $nvr_new_pct ); ?>%</strong> new
                        <span class="greenorb-nvr-legend__count">(<?php echo number_format( $nvr_new ); ?>)</span>
                    </span>
                    <span class="greenorb-nvr-legend__item greenorb-nvr-legend__item--ret">
                        <span class="greenorb-nvr-legend__dot"></span>
                        <strong><?php echo esc_html( $nvr_ret_pct ); ?>%</strong> returning
                        <span class="greenorb-nvr-legend__count">(<?php echo number_format( $nvr_ret ); ?>)</span>
                    </span>
                </div>
                <?php if ( $nvr_total === 0 ) : ?>
                <p class="greenorb-empty">No visitor data yet for this period.</p>
                <?php endif; ?>
            </div>
            <?php break;

            /* ── LIVE VISITORS (full table) ── */
            case 'live_count': ?>
            <div class="greenorb-panel greenorb-panel--mb greenorb-live-panel" id="greenorb-live-panel">
                <div class="greenorb-panel-header greenorb-panel-header--live">
                    <h2 class="greenorb-panel-h2">
                        <span class="greenorb-live-dot"></span>
                        🟢 Live Visitors
                        <span id="greenorb-live-count" class="greenorb-live-badge">0</span>
                    </h2>
                    <span id="greenorb-live-updated" class="greenorb-live-updated"></span>
                </div>
                <div id="greenorb-ov-live-sessions-bar" class="greenorb-live-sessions-bar" style="display:none">
                    <span class="greenorb-live-sessions-label">🔴 Active sessions:</span>
                    <strong id="greenorb-ov-live-sessions-count">—</strong>
                    <span class="greenorb-live-sessions-note">(open, not yet timed out)</span>
                </div>
                <div id="greenorb-live-body">
                    <p class="greenorb-empty greenorb-empty--live">Loading&hellip;</p>
                </div>
            </div>
            <?php
            // Values arrive pre-encoded from the module; decode so they travel as
            // one config object rather than several splices into a script tag.
            GreenOrbStatistics_Inline_Script::data( 'liveVisitors', array(
                'ajaxUrl' => json_decode( $data['ajax_url_json'], true ),
                'liveNonce' => json_decode( $data['live_nonce_json'], true ),
            ) );
            GreenOrbStatistics_Inline_Script::add( <<<'JS'
var cfg = ( window.greenorbStatisticsInline || {} ).liveVisitors || {};
var ajaxUrl = cfg.ajaxUrl;
var liveNonce = cfg.liveNonce;
var liveBody    = document.getElementById('greenorb-live-body');
var liveCount   = document.getElementById('greenorb-live-count');
var liveUpdated = document.getElementById('greenorb-live-updated');
var sessBar     = document.getElementById('greenorb-ov-live-sessions-bar');
var sessCount   = document.getElementById('greenorb-ov-live-sessions-count');
function escHtml(t) {
    var d = document.createElement('div');
    d.appendChild(document.createTextNode(String(t)));
    return d.innerHTML;
}
function deviceIcon(d) { return (d === 'mobile' || d === 'tablet') ? '📱' : '🖥'; }
function fetchLive() {
    var fd = new FormData();
    fd.append('action', 'greenorb_statistics_live_visitors');
    fd.append('_wpnonce', liveNonce);
    fetch(ajaxUrl, {method:'POST',body:fd})
        .then(function(r){return r.json();})
        .then(function(resp){
            if(!resp||!resp.success) return;
            var d = resp.data;
            liveCount.textContent = d.count;
            liveUpdated.textContent = 'Updated ' + new Date().toLocaleTimeString();
            if (sessBar && sessCount && typeof d.active_sessions !== 'undefined') {
                sessBar.style.display = '';
                sessCount.textContent = d.active_sessions;
            }
            if(!d.visitors||!d.visitors.length){
                liveBody.innerHTML = '<p class="greenorb-empty greenorb-empty--live">No active visitors right now.</p>';
                return;
            }
            var html = '<table class="widefat striped greenorb-table greenorb-live-table"><thead><tr>'
                + '<th>Current Page</th><th>Pages</th><th>Device</th><th>Location</th><th>Referrer</th>'
                + '</tr></thead><tbody>';
            d.visitors.forEach(function(v){
                var page = v.page_url
                    ? '<a class="greenorb-ext-link" href="'+escHtml(v.page_url)+'" target="_blank">'+escHtml(v.page_title)+'</a>'
                    : escHtml(v.page_title);
                var loc  = v.country_name ? escHtml(v.country_name) : '<span class="greenorb-live-muted">—</span>';
                var ref  = v.referrer     ? escHtml(v.referrer)      : '<span class="greenorb-live-muted">Direct</span>';
                var pgs  = v.pages_viewed > 1
                    ? '<span class="greenorb-live-pages-badge">'+v.pages_viewed+'</span>'
                    : '<span class="greenorb-live-muted">1</span>';
                html += '<tr>'
                    + '<td>'+page+'</td>'
                    + '<td class="greenorb-td-center-align">'+pgs+'</td>'
                    + '<td>'+deviceIcon(v.device)+' '+escHtml(v.browser)+'</td>'
                    + '<td>'+loc+'</td>'
                    + '<td>'+ref+'</td>'
                    + '</tr>';
            });
            html += '</tbody></table>';
            liveBody.innerHTML = html;
        })
        .catch(function(){});
}
fetchLive();
setInterval(fetchLive, 30000);
JS );
            ?>
            <?php break;

            /* ── RECENT PAGE VIEWS ── */
            case 'recent_views': ?>
            <div class="greenorb-panel greenorb-panel--mb" id="greenorb-recent-views-panel">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">🕐 Recent Page Views</h2>
                    <div class="greenorb-top-live" title="Visitors active in the last 5 minutes">
                        <span class="greenorb-top-live-dot" aria-hidden="true"></span>
                        <span class="greenorb-top-live-count" id="greenorb-rv-live-count">--</span>
                        <span class="greenorb-top-live-label">live</span>
                    </div>
                </div>
                <?php if ( empty( $data['recent_views'] ) ) : ?>
                    <p class="greenorb-empty greenorb-empty--mt">No page views recorded yet.</p>
                <?php else : ?>
                <table class="widefat striped greenorb-table greenorb-table--mt" id="greenorb-recent-views-table">
                    <thead>
                        <tr>
                            <th class="greenorb-col-70">Time</th>
                            <th class="greenorb-col-90">Visitor</th>
                            <th>Country</th>
                            <th>Referrer</th>
                            <th class="greenorb-col-80">Device</th>
                            <th class="greenorb-col-90">Browser</th>
                            <th>Page</th>
                        </tr>
                    </thead>
                    <tbody id="greenorb-recent-views-body">
                    <?php foreach ( $data['recent_views'] as $rv ) : ?>
                    <tr>
                        <td class="greenorb-td-muted greenorb-rv-time"><?php echo esc_html( $rv['time'] ); ?></td>
                        <td><?php echo $rv['visitor_chip']; // phpcs:ignore -- pre-escaped HTML from visitor_chip_html() ?></td>
                        <td class="greenorb-rv-flag"><?php echo esc_html( $rv['flag'] ); ?><?php if ( $rv['country'] ) echo ' ' . esc_html( $rv['country'] ); ?></td>
                        <td class="greenorb-td-muted"><?php echo $rv['referrer']; // phpcs:ignore -- pre-escaped HTML from recent_referrer_html() ?></td>
                        <td class="greenorb-td-muted"><?php echo esc_html( $rv['device'] ); ?></td>
                        <td class="greenorb-td-muted"><?php echo esc_html( $rv['browser'] ); ?></td>
                        <td>
                            <?php if ( $rv['url'] ) : ?>
                            <a class="greenorb-ext-link" href="<?php echo esc_url( $rv['url'] ); ?>" target="_blank"><?php echo esc_html( $rv['title'] ); ?></a>
                            <?php else : ?>
                            <?php echo esc_html( $rv['title'] ); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
            <?php
            // Values arrive pre-encoded from the module; decode so they travel as
            // one config object rather than several splices into a script tag.
            GreenOrbStatistics_Inline_Script::data( 'recentViews', array(
                'ajaxUrl' => json_decode( $data['ajax_url_json'], true ),
                'nonce' => json_decode( $data['rv_nonce_json'], true ),
                'liveNonce' => json_decode( $data['live_nonce_json'], true ),
            ) );
            GreenOrbStatistics_Inline_Script::add( <<<'JS'
var cfg = ( window.greenorbStatisticsInline || {} ).recentViews || {};
var ajaxUrl = cfg.ajaxUrl;
var nonce = cfg.nonce;
var liveNonce = cfg.liveNonce;
var body      = document.getElementById( 'greenorb-recent-views-body' );
var liveEl    = document.getElementById( 'greenorb-rv-live-count' );
function fetchLiveCount() {
    if ( ! liveEl ) return;
    var fd = new FormData();
    fd.append( 'action', 'greenorb_statistics_live_visitors' );
    fd.append( '_wpnonce', liveNonce );
    fetch( ajaxUrl, { method: 'POST', body: fd } )
        .then( function(r) { return r.json(); } )
        .then( function(d) { if ( d && d.success ) liveEl.textContent = d.data.count; } )
        .catch( function() {} );
}
fetchLiveCount();
if ( ! body ) return;
function escHtml( s ) {
    return String( s )
        .replace( /&/g, '&amp;' )
        .replace( /</g, '&lt;' )
        .replace( />/g, '&gt;' )
        .replace( /"/g, '&quot;' );
}
function refresh() {
    var fd = new FormData();
    fd.append( 'action', 'greenorb_statistics_recent_views' );
    fd.append( '_wpnonce', nonce );
    fetch( ajaxUrl, { method: 'POST', body: fd } )
        .then( function(r) { return r.json(); } )
        .then( function(d) {
            if ( ! d || ! d.success || ! Array.isArray( d.data ) ) return;
            var html = '';
            d.data.forEach( function( rv ) {
                var page = rv.url
                    ? '<a class="greenorb-ext-link" href="' + escHtml( rv.url ) + '" target="_blank">' + escHtml( rv.title ) + '</a>'
                    : escHtml( rv.title );
                html += '<tr>'
                    + '<td class="greenorb-td-muted greenorb-rv-time">' + escHtml( rv.time ) + '</td>'
                    + '<td>' + ( rv.visitor_chip || '' ) + '</td>'
                    + '<td class="greenorb-rv-flag">' + escHtml( rv.flag ) + ( rv.country ? ' ' + escHtml( rv.country ) : '' ) + '</td>'
                    + '<td class="greenorb-td-muted">' + ( rv.referrer || '' ) + '</td>'
                    + '<td class="greenorb-td-muted">' + escHtml( rv.device ) + '</td>'
                    + '<td class="greenorb-td-muted">' + escHtml( rv.browser ) + '</td>'
                    + '<td>' + page + '</td>'
                    + '</tr>';
            } );
            body.innerHTML = html;
        } )
        .catch( function() {} );
}
setInterval( function() { refresh(); fetchLiveCount(); }, 30000 );
JS );
            ?>
            <?php break;

            /* ── ENGAGEMENT SNAPSHOT ── */
            case 'engagement_snapshot': ?>
            <?php
            $es_conv    = $data['ov_conversion'];
            $es_loyalty = $data['ov_loyalty'];
            $es_has     = ( $es_conv->total_sessions > 0 || $es_loyalty->total_visitors > 0 );
            if ( $es_has ) :
            ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">💡 Engagement Snapshot</h2>
                    <span class="greenorb-panel-range-label">Last 30 days</span>
                </div>
                <div class="greenorb-es-grid">

                    <?php if ( $es_conv->total_sessions > 0 ) : ?>
                    <div class="greenorb-es-block">
                        <div class="greenorb-es-block__title">🎵 Media Conversion</div>
                        <p class="greenorb-es-block__desc">% of sessions that included a play or download</p>
                        <?php if ( $es_conv->sessions_with_play > 0 ) : ?>
                        <div class="greenorb-es-row">
                            <span class="greenorb-es-label">▶️ Sessions with a play</span>
                            <span class="greenorb-es-val"><?php echo number_format( $es_conv->sessions_with_play ); ?> <span class="greenorb-es-pct">(<?php echo (int) $es_conv->play_conv_pct; ?>%)</span></span>
                        </div>
                        <?php endif; ?>
                        <?php if ( $es_conv->sessions_with_download > 0 ) : ?>
                        <div class="greenorb-es-row">
                            <span class="greenorb-es-label">⬇️ Sessions with a download</span>
                            <span class="greenorb-es-val"><?php echo number_format( $es_conv->sessions_with_download ); ?> <span class="greenorb-es-pct">(<?php echo (int) $es_conv->download_conv_pct; ?>%)</span></span>
                        </div>
                        <?php endif; ?>
                        <?php if ( $es_conv->any_conv_pct > 0 ) : ?>
                        <p class="greenorb-es-summary"><strong><?php echo (int) $es_conv->any_conv_pct; ?>%</strong> of sessions converted on media</p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <?php if ( $es_loyalty->total_visitors > 0 ) : ?>
                    <div class="greenorb-es-block">
                        <div class="greenorb-es-block__title">🏆 Visitor Loyalty</div>
                        <p class="greenorb-es-block__desc">Lifetime session count for visitors active this month</p>
                        <?php
                        $es_loyalty_bands = array(
                            array( 'icon' => '🆕', 'label' => 'New',      'count' => $es_loyalty->new_visitors,       'total' => $es_loyalty->total_visitors ),
                            array( 'icon' => '↩️', 'label' => 'Returning', 'count' => $es_loyalty->returning_visitors, 'total' => $es_loyalty->total_visitors ),
                            array( 'icon' => '⭐', 'label' => 'Loyal',     'count' => $es_loyalty->loyal_visitors,     'total' => $es_loyalty->total_visitors ),
                        );
                        foreach ( $es_loyalty_bands as $es_band ) :
                            $es_pct = $es_band['total'] > 0 ? (int) round( $es_band['count'] / $es_band['total'] * 100 ) : 0;
                        ?>
                        <div class="greenorb-es-row">
                            <span class="greenorb-es-label"><?php echo esc_html( $es_band['icon'] . ' ' . $es_band['label'] ); ?></span>
                            <span class="greenorb-es-val"><?php echo number_format( $es_band['count'] ); ?> <span class="greenorb-es-pct">(<?php echo esc_html( $es_pct ); ?>%)</span></span>
                        </div>
                        <?php endforeach; ?>
                        <?php if ( $es_loyalty->loyal_visitors > 0 ) : ?>
                        <p class="greenorb-es-summary"><strong><?php echo number_format( $es_loyalty->loyal_visitors ); ?></strong> loyal visitor<?php echo $es_loyalty->loyal_visitors !== 1 ? 's' : ''; ?> with 5+ lifetime sessions</p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                </div>
            </div>
            <?php endif; ?>
            <?php break;

            /* ── BOT ACTIVITY ── */
            case 'bot_activity': ?>
            <?php
            $ba_filtered = (int) ( $data['ov_filtered_week'] ?? 0 );
            $ba_flagged  = (int) ( $data['ov_bot_flagged'] ?? 0 );
            $ba_reasons  = $data['ov_bot_breakdown'] ?? array();
            $ba_scan     = (int) ( $data['ov_bot_last_scan'] ?? 0 );
            // Nothing filtered and nobody flagged → hide the panel entirely.
            if ( $ba_filtered > 0 || $ba_flagged > 0 ) :
            ?>
            <div class="greenorb-panel greenorb-panel--mb">
                <div class="greenorb-panel-header">
                    <h2 class="greenorb-panel-h2">🛡 Bot Activity</h2>
                    <span class="greenorb-panel-range-label">Last 7 days</span>
                </div>
                <p class="greenorb-ba-headline"><strong><?php echo number_format( $ba_filtered ); ?></strong> hit<?php echo $ba_filtered === 1 ? '' : 's'; ?> filtered as automated traffic before counting</p>
                <?php if ( ! empty( $ba_reasons ) ) : ?>
                <div class="greenorb-ba-reasons">
                    <?php foreach ( $ba_reasons as $ba_r ) : ?>
                    <div class="greenorb-ba-row">
                        <span class="greenorb-ba-label"><?php echo esc_html( $ba_r['label'] ); ?></span>
                        <span class="greenorb-ba-count"><?php echo number_format( $ba_r['count'] ); ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <p class="greenorb-ba-foot">
                    <?php if ( $ba_flagged > 0 ) : ?>
                    <a href="<?php echo esc_url( $data['ov_visitors_url'] ); ?>">🤖 <?php echo number_format( $ba_flagged ); ?> visitor<?php echo $ba_flagged === 1 ? '' : 's'; ?> flagged by the behaviour scan</a>
                    <?php else : ?>
                    🤖 No visitors currently flagged by the behaviour scan
                    <?php endif; ?>
                    <?php if ( $ba_scan > 0 ) : ?>
                    <span class="greenorb-ba-scan">&middot; last scan <?php echo esc_html( human_time_diff( $ba_scan ) ); ?> ago</span>
                    <?php endif; ?>
                </p>
                <?php if ( ! empty( $data['ov_filtered_url'] ) ) : ?>
                <p class="greenorb-ba-link"><a href="<?php echo esc_url( $data['ov_filtered_url'] ); ?>">See the full filtered-traffic breakdown &rarr;</a></p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php break;

        endswitch;
        endforeach;
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        </div>
        <?php endif;
    endforeach; ?>

</div>
