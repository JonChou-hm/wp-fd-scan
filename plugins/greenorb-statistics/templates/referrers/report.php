<?php
/**
 * Template: Referrers Report
 *
 * Expected $data keys:
 *   range         (string)  Active range key
 *   from          (string)  Period start date (Y-m-d)
 *   to            (string)  Period end date (Y-m-d)
 *   range_label   (string)  Human-readable range label
 *   comp_label    (string)  Comparison period label, or ''
 *   by_type       (array)   rows: referrer_type, view_count
 *   top_refs      (array)   rows: referrer_host, referrer_type, view_count
 *   trend_chart   (array)   Chart.js config for trend line
 *   type_chart    (array)   Chart.js config for doughnut
 *   base_url      (string)  Base admin URL for date picker
 *   total_ref     (int)     Total referral views
 *   ref_pct       (int)     Referral % of total traffic
 *   search_total  (int)     Views from search engines
 *   social_total  (int)     Views from social networks
 *   ai_total      (int)     Views from AI tools
 *   other_total   (int)     Views from other referrers
 *   max_views     (int)     Highest view_count in top_refs (for bar widths)
 *   engines       (array)   rows: search_engine_name, view_count, unique_visitors
 *   engine_chart  (array)   Chart.js doughnut config for search engines
 *
 * Override: copy to {theme}/greenorb-statistics/referrers/report.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'] ?? [], 'Referrers' ); ?>
        <div>
            <h1>🔗 Referrers</h1>
            <p class="greenorb-subtitle">Where your visitors come from — <?php echo esc_html( $data['range_label'] ); ?><?php
                if ( $data['comp_label'] ) {
                    echo ' <span class="greenorb-comp-vs">vs <strong>' . esc_html( $data['comp_label'] ) . '</strong></span>';
                } ?></p>
        </div>
        <button type="button" id="greenorb-customize-btn" class="greenorb-customize-btn" aria-expanded="false" aria-controls="greenorb-layout-drawer">
            ⚙ Customize Layout
        </button>
    </div>

    <?php GreenOrbStatistics_Layout_Helper::render_drawer( $data['layout_order'], $data['layout_registry'], $data['layout_hidden'], $data['layout_widths'] ); ?>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['base_url'] ); ?>

    <?php
    foreach ( $data['layout_visible_rows'] as $greenorb_row ) :
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        <div class="greenorb-panel-row greenorb-panel-row--<?php echo esc_attr( $greenorb_row['type'] ); ?>">
        <?php endif;
        foreach ( $greenorb_row['panels'] as $panel_id ) :
            switch ( $panel_id ) :

            case 'stat_cards': ?>
            <div class="greenorb-cards">
                <div class="greenorb-card">
                    <div class="greenorb-card-label">🔗 Referral Views</div>
                    <div class="greenorb-card-value"><?php echo number_format( $data['total_ref'] ); ?></div>
                    <div class="greenorb-card-sub"><?php echo (int) $data['ref_pct']; ?>% of total traffic</div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">🔍 Search Traffic</div>
                    <div class="greenorb-card-value"><?php echo number_format( $data['search_total'] ); ?></div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">📣 Social Traffic</div>
                    <div class="greenorb-card-value"><?php echo number_format( $data['social_total'] ); ?></div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">🤖 AI Traffic</div>
                    <div class="greenorb-card-value"><?php echo number_format( $data['ai_total'] ); ?></div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">🌐 Other Referrals</div>
                    <div class="greenorb-card-value"><?php echo number_format( $data['other_total'] ); ?></div>
                </div>
            </div>
            <?php break;

            case 'channel_split': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>Channel Mix</h2>
                    <p class="greenorb-panel-desc">Proportion of referral traffic by channel type — search, social, AI, and other.</p>
                </div>
                <?php
                $total_ref_all = max( 1, $data['search_total'] + $data['social_total'] + $data['ai_total'] + $data['other_total'] );
                $channels = array(
                    array( 'label' => '🔍 Search',  'value' => $data['search_total'], 'color' => '#2271b1' ),
                    array( 'label' => '📣 Social',  'value' => $data['social_total'], 'color' => '#c64d2f' ),
                    array( 'label' => '🤖 AI',      'value' => $data['ai_total'],     'color' => '#7c3aed' ),
                    array( 'label' => '🌐 Other',   'value' => $data['other_total'],  'color' => '#646970' ),
                );
                ?>
                <div class="greenorb-channel-bar">
                    <?php foreach ( $channels as $ch ) :
                        $pct = $total_ref_all > 0 ? round( $ch['value'] / $total_ref_all * 100, 1 ) : 0;
                        if ( $pct < 0.5 ) continue;
                    ?>
                    <div class="greenorb-channel-segment" style="--greenorb-seg-color:<?php echo esc_attr( $ch['color'] ); ?>; --greenorb-seg-w:<?php echo esc_attr( $pct ); ?>%" title="<?php echo esc_attr( $ch['label'] . ': ' . number_format($ch['value']) . ' views (' . $pct . '%)' ); ?>"></div>
                    <?php endforeach; ?>
                </div>
                <div class="greenorb-channel-legend">
                    <?php foreach ( $channels as $ch ) :
                        $pct = $total_ref_all > 0 ? round( $ch['value'] / $total_ref_all * 100, 1 ) : 0;
                    ?>
                    <span class="greenorb-channel-legend__item">
                        <span class="greenorb-channel-dot" style="--greenorb-dot-color:<?php echo esc_attr( $ch['color'] ); ?>;"></span>
                        <strong><?php echo esc_html( $ch['label'] ); ?></strong>
                        <?php echo number_format( $ch['value'] ); ?> views
                        <span class="greenorb-channel-legend__pct">(<?php echo esc_html( $pct ); ?>%)</span>
                    </span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php break;

            case 'search_engines': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>🔍 Search Engine Breakdown</h2>
                    <p class="greenorb-panel-desc">Which search engines are sending traffic to your site.</p>
                </div>
                <?php if ( empty( $data['engines'] ) ) : ?>
                    <p class="greenorb-empty">No search engine traffic recorded for this period.</p>
                <?php else :
                    $engine_total = array_sum( array_map( fn( $r ) => (int) $r->view_count, $data['engines'] ) );
                    $engine_total = max( 1, $engine_total );
                ?>
                <div class="greenorb-breakdown-row">
                    <?php if ( ! empty( $data['engine_chart'] ) ) : ?>
                    <div class="greenorb-chart-col-220">
                        <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-engine-chart', $data['engine_chart'], '220px' ); ?>
                    </div>
                    <?php endif; ?>
                    <div class="greenorb-breakdown-table-col--260">
                        <table class="widefat striped greenorb-table greenorb-cs-sortable greenorb-table--no-top-margin">
                            <thead>
                                <tr>
                                    <th data-sort="none" class="greenorb-col-36">#</th>
                                    <th data-sort="text">Search Engine</th>
                                    <th data-sort="number" class="greenorb-col-80 greenorb-th-center">Views</th>
                                    <th data-sort="number" class="greenorb-col-80 greenorb-th-center">Visitors</th>
                                    <th data-sort="none" class="greenorb-th-share">Share</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ( $data['engines'] as $i => $eng ) :
                                $name    = (string) $eng->search_engine_name;
                                $views   = (int) $eng->view_count;
                                $visitors = (int) $eng->unique_visitors;
                                $pct     = round( $views / $engine_total * 100, 1 );
                                $color   = class_exists( 'GreenOrbStatistics_Search_Engines' )
                                    ? GreenOrbStatistics_Search_Engines::get_color( $name )
                                    : '#888';
                            ?>
                            <tr>
                                <td><?php echo esc_html( $i + 1 ); ?></td>
                                <td>
                                    <span class="greenorb-legend-item">
                                        <span class="greenorb-color-dot" style="--greenorb-dot-color:<?php echo esc_attr( $color ); ?>;"></span>
                                        <strong><?php echo esc_html( $name ); ?></strong>
                                    </span>
                                </td>
                                <td class="greenorb-td-center"><?php echo number_format( $views ); ?></td>
                                <td class="greenorb-td-center"><?php echo number_format( $visitors ); ?></td>
                                <td>
                                    <div class="greenorb-share-bar-row">
                                        <div class="greenorb-bar-track">
                                            <div class="greenorb-bar-fill" style="--greenorb-bar-color:<?php echo esc_attr( $color ); ?>; --greenorb-bar-w:<?php echo esc_attr( $pct ); ?>%"></div>
                                        </div>
                                        <span class="greenorb-pct-label"><?php echo esc_html( $pct ); ?>%</span>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <?php break;

            case 'ai_breakdown': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>🤖 AI Traffic Breakdown</h2>
                    <p class="greenorb-panel-desc">Visits originating from AI assistants and chatbot referrals.</p>
                </div>
                <?php if ( empty( $data['ai_tools'] ) ) : ?>
                    <p class="greenorb-empty">No AI assistant traffic recorded for this period.</p>
                <?php else :
                    $ai_total = array_sum( array_map( fn( $r ) => (int) $r->view_count, $data['ai_tools'] ) );
                    $ai_total = max( 1, $ai_total );
                ?>
                <div class="greenorb-breakdown-row">
                    <?php if ( ! empty( $data['ai_chart'] ) ) : ?>
                    <div class="greenorb-chart-col-220">
                        <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-ai-tool-chart', $data['ai_chart'], '220px' ); ?>
                    </div>
                    <?php endif; ?>
                    <div class="greenorb-breakdown-table-col--260">
                        <table class="widefat striped greenorb-table greenorb-cs-sortable greenorb-table--no-top-margin">
                            <thead>
                                <tr>
                                    <th data-sort="none" class="greenorb-col-36">#</th>
                                    <th data-sort="text">AI Tool</th>
                                    <th data-sort="number" class="greenorb-col-80 greenorb-th-center">Views</th>
                                    <th data-sort="number" class="greenorb-col-80 greenorb-th-center">Visitors</th>
                                    <th data-sort="none" class="greenorb-th-share">Share</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ( $data['ai_tools'] as $i => $tool ) :
                                $name     = (string) $tool->ai_tool_name;
                                $views    = (int) $tool->view_count;
                                $visitors = (int) $tool->unique_visitors;
                                $pct      = round( $views / $ai_total * 100, 1 );
                                $color    = class_exists( 'GreenOrbStatistics_AI_Tools' )
                                    ? GreenOrbStatistics_AI_Tools::get_color( $name )
                                    : '#888';
                            ?>
                            <tr>
                                <td><?php echo esc_html( $i + 1 ); ?></td>
                                <td>
                                    <span class="greenorb-legend-item">
                                        <span class="greenorb-color-dot" style="--greenorb-dot-color:<?php echo esc_attr( $color ); ?>;"></span>
                                        <strong><?php echo esc_html( $name ); ?></strong>
                                    </span>
                                </td>
                                <td class="greenorb-td-center"><?php echo number_format( $views ); ?></td>
                                <td class="greenorb-td-center"><?php echo number_format( $visitors ); ?></td>
                                <td>
                                    <div class="greenorb-share-bar-row">
                                        <div class="greenorb-bar-track">
                                            <div class="greenorb-bar-fill" style="--greenorb-bar-color:<?php echo esc_attr( $color ); ?>; --greenorb-bar-w:<?php echo esc_attr( $pct ); ?>%"></div>
                                        </div>
                                        <span class="greenorb-pct-label"><?php echo esc_html( $pct ); ?>%</span>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <?php break;

            case 'social_breakdown': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>📣 Social Platform Breakdown</h2>
                    <p class="greenorb-panel-desc">Which social media platforms are driving traffic to your site.</p>
                </div>
                <?php if ( empty( $data['social_plats'] ) ) : ?>
                    <p class="greenorb-empty">No social media traffic recorded for this period.</p>
                <?php else :
                    $social_total = array_sum( array_map( fn( $r ) => (int) $r->view_count, $data['social_plats'] ) );
                    $social_total = max( 1, $social_total );
                ?>
                <div class="greenorb-breakdown-row">
                    <?php if ( ! empty( $data['social_chart'] ) ) : ?>
                    <div class="greenorb-chart-col-220">
                        <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-social-plat-chart', $data['social_chart'], '220px' ); ?>
                    </div>
                    <?php endif; ?>
                    <div class="greenorb-breakdown-table-col--260">
                        <table class="widefat striped greenorb-table greenorb-cs-sortable greenorb-table--no-top-margin">
                            <thead>
                                <tr>
                                    <th data-sort="none" class="greenorb-col-36">#</th>
                                    <th data-sort="text">Platform</th>
                                    <th data-sort="number" class="greenorb-col-80 greenorb-th-center">Views</th>
                                    <th data-sort="number" class="greenorb-col-80 greenorb-th-center">Visitors</th>
                                    <th data-sort="none" class="greenorb-th-share">Share</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ( $data['social_plats'] as $i => $plat ) :
                                $name     = (string) $plat->social_platform_name;
                                $views    = (int) $plat->view_count;
                                $visitors = (int) $plat->unique_visitors;
                                $pct      = round( $views / $social_total * 100, 1 );
                                $color    = class_exists( 'GreenOrbStatistics_Social_Platforms' )
                                    ? GreenOrbStatistics_Social_Platforms::get_color( $name )
                                    : '#888';
                            ?>
                            <tr>
                                <td><?php echo esc_html( $i + 1 ); ?></td>
                                <td>
                                    <span class="greenorb-legend-item">
                                        <span class="greenorb-color-dot" style="--greenorb-dot-color:<?php echo esc_attr( $color ); ?>;"></span>
                                        <strong><?php echo esc_html( $name ); ?></strong>
                                    </span>
                                </td>
                                <td class="greenorb-td-center"><?php echo number_format( $views ); ?></td>
                                <td class="greenorb-td-center"><?php echo number_format( $visitors ); ?></td>
                                <td>
                                    <div class="greenorb-share-bar-row">
                                        <div class="greenorb-bar-track">
                                            <div class="greenorb-bar-fill" style="--greenorb-bar-color:<?php echo esc_attr( $color ); ?>; --greenorb-bar-w:<?php echo esc_attr( $pct ); ?>%"></div>
                                        </div>
                                        <span class="greenorb-pct-label"><?php echo esc_html( $pct ); ?>%</span>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <?php break;

            case 'traffic_chart': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>📈 <?php echo ! empty( $data['is_single_day'] ) ? 'Hourly' : 'Daily'; ?> Traffic by Channel</h2>
                    <p class="greenorb-panel-desc"><?php echo ! empty( $data['is_single_day'] ) ? 'Hourly' : 'Daily'; ?> referral views broken down by channel — Search, AI, Social, and Other. Click a legend item to show or hide a channel.</p>
                </div>
                <?php if ( $data['daily_empty'] ) : ?>
                    <p class="greenorb-empty">No referral traffic recorded for this period.</p>
                <?php else : ?>
                    <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-ref-daily', $data['daily_chart'], '260px' ); ?>
                <?php endif; ?>
            </div>
            <?php break;

            case 'top_domains': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>Top Referring Domains</h2>
                    <?php GreenOrbStatistics_CSV_Export::render_export_form( $data['from'], $data['to'], 'referrers' ); ?>
                </div>
                <?php if ( empty( $data['top_refs'] ) ) : ?>
                    <p class="greenorb-empty">No referral data for this period. Referrers are tracked when visitors arrive from external sites.</p>
                <?php else : ?>
                    <?php
                    $type_colors = array(
                        'search' => '#2271b1',
                        'social' => '#c64d2f',
                        'ai'     => '#7c3aed',
                        'other'  => '#646970',
                    );
                    $type_labels = array(
                        'search' => 'Search',
                        'social' => 'Social',
                        'ai'     => 'AI',
                        'other'  => 'Other',
                    );
                    ?>
                    <table class="widefat striped greenorb-table greenorb-cs-sortable">
                        <thead>
                            <tr>
                                <th data-sort="none" class="greenorb-col-36">#</th>
                                <th data-sort="text">Referrer</th>
                                <th data-sort="text" class="greenorb-col-70">Type</th>
                                <th data-sort="number" class="greenorb-col-80 greenorb-th-center">Views</th>
                                <th data-sort="none" class="greenorb-th-share">Share</th>
                                <th data-sort="none" class="greenorb-col-70">Details</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ( $data['top_refs'] as $i => $ref ) :
                            $pct         = $data['max_views'] > 0 ? round( $ref->view_count / $data['max_views'] * 100 ) : 0;
                            $type_color  = $type_colors[ $ref->referrer_type ] ?? '#646970';
                            $type_label  = $type_labels[ $ref->referrer_type ] ?? ucfirst( $ref->referrer_type );
                            // Stamp the Referrers trail so the drill-down pages show
                            // Overview › Referrers › … (and can link back here with the
                            // same date range), instead of starting a fresh trail.
                            $ref_trail = GreenOrbStatistics_Breadcrumbs::append(
                                $data['breadcrumbs'] ?? array(),
                                'greenorb-referrers',
                                'Referrers',
                                admin_url( 'admin.php?page=greenorb-referrers&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'] )
                            );
                            // The "View →" button drills into the Visits log (individual hits
                            // from this referrer), matching the Overview's Top Referrers button.
                            $visits_url = GreenOrbStatistics_Breadcrumbs::stamp(
                                admin_url( 'admin.php?page=greenorb-visits&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'] . '&referrer_host=' . urlencode( $ref->referrer_host ) ),
                                $ref_trail
                            );
                        ?>
                        <tr>
                            <td><?php echo esc_html( $i + 1 ); ?></td>
                            <td>
                                <a class="greenorb-ext-link" href="<?php echo esc_url( 'https://' . $ref->referrer_host ); ?>" target="_blank" rel="noopener noreferrer">
                                    <?php echo esc_html( $ref->referrer_host ); ?>
                                </a>
                            </td>
                            <td>
                                <span class="greenorb-ref-type-label" style="--greenorb-ref-type-color:<?php echo esc_attr( $type_color ); ?>;">
                                    <?php echo esc_html( $type_label ); ?>
                                </span>
                            </td>
                            <td class="greenorb-td-center"><?php echo number_format( (int) $ref->view_count ); ?></td>
                            <td>
                                <div class="greenorb-ref-bar-track">
                                    <div class="greenorb-ref-bar-fill" style="--greenorb-bar-color:<?php echo esc_attr( $type_color ); ?>; --greenorb-bar-w:<?php echo esc_attr( $pct ); ?>%"></div>
                                </div>
                            </td>
                            <td class="greenorb-td-nowrap">
                                <a href="<?php echo esc_url( $visits_url ); ?>" class="button button-small">View →</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
            <?php break;

            case 'top_pages': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>Top Referring Pages</h2>
                    <p class="greenorb-panel-desc">The exact external pages linking to you (path only — query strings are never stored).</p>
                </div>
                <?php if ( empty( $data['referrer_url_enabled'] ) ) : ?>
                    <p class="greenorb-empty">Referrer page paths aren&rsquo;t being recorded. Turn on <strong>&ldquo;Record referrer page paths&rdquo;</strong> under <strong>Settings &rarr; Privacy &amp; Data</strong> to collect the exact pages linking to you. Paths only — query strings are always stripped.</p>
                <?php elseif ( empty( $data['top_pages'] ) ) : ?>
                    <p class="greenorb-empty">No referring-page data for this period yet. Most external sites send only their domain (browser referrer policy), so this fills in gradually from sites that pass the full path.</p>
                <?php else : ?>
                    <table class="widefat striped greenorb-table greenorb-cs-sortable">
                        <thead>
                            <tr>
                                <th data-sort="none" class="greenorb-col-36">#</th>
                                <th data-sort="text">Referring page</th>
                                <th data-sort="number" class="greenorb-col-80 greenorb-th-center">Views</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ( $data['top_pages'] as $i => $greenorb_pg ) :
                            $greenorb_full = $greenorb_pg->referrer_host . $greenorb_pg->referrer_path;
                        ?>
                        <tr>
                            <td><?php echo esc_html( $i + 1 ); ?></td>
                            <td>
                                <a class="greenorb-ext-link" href="<?php echo esc_url( 'https://' . $greenorb_full ); ?>" target="_blank" rel="noopener noreferrer">
                                    <?php echo esc_html( $greenorb_full ); ?>
                                </a>
                            </td>
                            <td class="greenorb-td-center"><?php echo number_format( (int) $greenorb_pg->view_count ); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
            <?php break;

        endswitch;
        endforeach;
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        </div>
        <?php endif;
    endforeach; ?>

</div>
