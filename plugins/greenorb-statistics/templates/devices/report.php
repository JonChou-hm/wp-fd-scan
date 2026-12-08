<?php
/**
 * Template: Devices, Browsers & Operating Systems Report
 *
 * Expected $data keys:
 *   range              (string)  Active range key
 *   from               (string)  Period start date (Y-m-d)
 *   to                 (string)  Period end date (Y-m-d)
 *   range_label        (string)  Human-readable range label
 *   comp_label         (string)  Comparison period label, or ''
 *   devices            (array)   rows: device_type, view_count
 *   browsers           (array)   rows: browser, view_count
 *   operating_systems  (array)   rows: os_name, view_count, os_label
 *   total_views        (int)     Total views in period
 *   mobile_views       (int)     Mobile view count
 *   desktop_views      (int)     Desktop + tablet view count
 *   mobile_pct         (int)     Mobile percentage
 *   desktop_pct        (int)     Desktop percentage
 *   top_browser        (string)  Name of most-used browser
 *   top_os             (string)  Name of most-used OS
 *   device_chart       (array)   Chart.js config for device doughnut
 *   browser_chart      (array)   Chart.js config for browser doughnut
 *   os_chart           (array)   Chart.js config for OS doughnut
 *   mobile_chart       (array)   Chart.js config for mobile trend line
 *   base_url           (string)  Base admin URL for date picker
 *
 * Override: copy to {theme}/greenorb-statistics/devices/report.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'] ?? [], 'Devices' ); ?>
        <div>
            <h1>📱 Devices, Browsers &amp; Operating Systems</h1>
            <p class="greenorb-subtitle">How visitors access your site — <?php echo esc_html( $data['range_label'] ); ?><?php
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
                    <div class="greenorb-card-label">📱 Mobile Views</div>
                    <div class="greenorb-card-value"><?php echo number_format( $data['mobile_views'] ); ?></div>
                    <div class="greenorb-card-sub"><?php echo esc_html( $data['mobile_pct'] ); ?>% of traffic</div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">🖥 Desktop Views</div>
                    <div class="greenorb-card-value"><?php echo number_format( $data['desktop_views'] ); ?></div>
                    <div class="greenorb-card-sub"><?php echo esc_html( $data['desktop_pct'] ); ?>% of traffic</div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">🌐 Top Browser</div>
                    <div class="greenorb-card-value greenorb-card-value--text-lg"><?php echo esc_html( $data['top_browser'] ); ?></div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">💻 Top OS</div>
                    <div class="greenorb-card-value greenorb-card-value--text-lg"><?php echo esc_html( $data['top_os'] ); ?></div>
                </div>
            </div>
            <?php break;

            case 'mobile_trend': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2><?php echo $data['is_single_day'] ? 'Mobile Views by Hour' : 'Mobile Views Over Time'; ?></h2>
                    <div class="greenorb-chart-header-controls">
                        <?php if ( $data['comp_label'] ) : ?>
                        <label class="greenorb-comp-toggle-label">
                            <input type="checkbox" id="greenorb-mobile-comp-toggle" checked class="greenorb-comp-toggle-input">
                            Show <?php echo esc_html( $data['comp_label'] ); ?>
                        </label>
                        <?php endif; ?>
                        <?php GreenOrbStatistics_CSV_Export::render_export_form( $data['from'], $data['to'], 'devices' ); ?>
                    </div>
                </div>
                <?php if ( empty( $data['total_views'] ) ) : ?>
                    <p class="greenorb-empty">No data for this period.</p>
                <?php else : ?>
                    <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-mobile-trend', $data['mobile_chart'], '280px' ); ?>
                    <?php if ( $data['mobile_pct'] > 60 ) : ?>
                    <p class="greenorb-insight">
                        📌 Over <?php echo esc_html( $data['mobile_pct'] ); ?>% of your visitors use mobile. Make sure your theme is fully responsive.
                    </p>
                    <?php elseif ( $data['mobile_pct'] < 20 ) : ?>
                    <p class="greenorb-insight">
                        📌 Most of your visitors (<?php echo esc_html( $data['desktop_pct'] ); ?>%) use desktop. Your content may have a professional or technical audience.
                    </p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <?php GreenOrbStatistics_Inline_Script::comparison_toggle( 'greenorb-mobile-comp-toggle', 'greenorb-mobile-trend' ); ?>
            <?php break;

            case 'device_types': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>Device Types</h2>
                    <p class="greenorb-panel-desc">Breakdown of page views by device category — mobile, desktop, and tablet.</p>
                </div>
                <?php if ( empty( $data['devices'] ) ) : ?>
                    <p class="greenorb-empty">No device data for this period.</p>
                <?php else :
                    $palette   = GreenOrbStatistics_Chart_Helper::PALETTE;
                    $dev_total = max( 1, array_sum( array_map( fn( $r ) => (int) $r->view_count, $data['devices'] ) ) );
                ?>
                <div class="greenorb-breakdown-row">
                    <div class="greenorb-chart-col-220">
                        <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-device-chart', $data['device_chart'], '220px' ); ?>
                    </div>
                    <div class="greenorb-breakdown-table-col">
                        <table class="widefat striped greenorb-table greenorb-cs-sortable greenorb-table--no-top-margin">
                            <thead>
                                <tr>
                                    <th data-sort="none">#</th>
                                    <th data-sort="text">Device</th>
                                    <th data-sort="number">Views</th>
                                    <th data-sort="none" class="greenorb-th-share-30">Share</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ( $data['devices'] as $i => $row ) :
                                $pct   = round( $row->view_count / $dev_total * 100, 1 );
                                $color = $palette[ $i % count( $palette ) ];
                            ?>
                            <tr>
                                <td><?php echo esc_html( $i + 1 ); ?></td>
                                <td>
                                    <span class="greenorb-legend-item">
                                        <span class="greenorb-color-dot" style="--greenorb-dot-color:<?php echo esc_attr( $color ); ?>;"></span>
                                        <strong><?php echo esc_html( ucfirst( $row->device_type ) ); ?></strong>
                                    </span>
                                </td>
                                <td><?php echo number_format( (int) $row->view_count ); ?></td>
                                <td>
                                    <div class="greenorb-share-bar-row">
                                        <div class="greenorb-bar-track">
                                            <div class="greenorb-device-bar-fill" style="--greenorb-bar-color:<?php echo esc_attr( $color ); ?>; --greenorb-bar-w:<?php echo esc_attr( $pct ); ?>%"></div>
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

            case 'browsers': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>Browsers</h2>
                    <p class="greenorb-panel-desc">Which web browsers your visitors are using.</p>
                </div>
                <?php if ( empty( $data['browsers'] ) ) : ?>
                    <p class="greenorb-empty">No browser data for this period.</p>
                <?php else :
                    $palette      = GreenOrbStatistics_Chart_Helper::PALETTE;
                    $browser_total = max( 1, array_sum( array_map( fn( $r ) => (int) $r->view_count, $data['browsers'] ) ) );
                ?>
                <div class="greenorb-breakdown-row">
                    <div class="greenorb-chart-col-220">
                        <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-browser-chart', $data['browser_chart'], '220px' ); ?>
                    </div>
                    <div class="greenorb-breakdown-table-col">
                        <table class="widefat striped greenorb-table greenorb-cs-sortable greenorb-table--no-top-margin">
                            <thead>
                                <tr>
                                    <th data-sort="none">#</th>
                                    <th data-sort="text">Browser</th>
                                    <th data-sort="number">Views</th>
                                    <th data-sort="none" class="greenorb-th-share-30">Share</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ( $data['browsers'] as $i => $row ) :
                                $pct   = round( $row->view_count / $browser_total * 100, 1 );
                                $color = $palette[ $i % count( $palette ) ];
                            ?>
                            <tr>
                                <td><?php echo esc_html( $i + 1 ); ?></td>
                                <td>
                                    <span class="greenorb-legend-item">
                                        <span class="greenorb-color-dot" style="--greenorb-dot-color:<?php echo esc_attr( $color ); ?>;"></span>
                                        <strong><?php echo esc_html( ucfirst( $row->browser ) ); ?></strong>
                                    </span>
                                </td>
                                <td><?php echo number_format( (int) $row->view_count ); ?></td>
                                <td>
                                    <div class="greenorb-share-bar-row">
                                        <div class="greenorb-bar-track">
                                            <div class="greenorb-device-bar-fill" style="--greenorb-bar-color:<?php echo esc_attr( $color ); ?>; --greenorb-bar-w:<?php echo esc_attr( $pct ); ?>%"></div>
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

            case 'operating_systems': ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2>Operating Systems</h2>
                    <p class="greenorb-panel-desc">Which operating systems your visitors are running.</p>
                </div>
                <?php if ( empty( $data['operating_systems'] ) ) : ?>
                    <p class="greenorb-empty">No operating system data for this period.</p>
                <?php else :
                    $palette  = GreenOrbStatistics_Chart_Helper::PALETTE;
                    $os_total = max( 1, array_sum( array_map( fn( $r ) => (int) $r->view_count, $data['operating_systems'] ) ) );
                ?>
                <div class="greenorb-breakdown-row">
                    <div class="greenorb-chart-col-220">
                        <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-os-chart', $data['os_chart'], '220px' ); ?>
                    </div>
                    <div class="greenorb-breakdown-table-col">
                        <table class="widefat striped greenorb-table greenorb-cs-sortable greenorb-table--no-top-margin">
                            <thead>
                                <tr>
                                    <th data-sort="none">#</th>
                                    <th data-sort="text">Operating System</th>
                                    <th data-sort="number">Views</th>
                                    <th data-sort="none" class="greenorb-th-share-30">Share</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ( $data['operating_systems'] as $i => $row ) :
                                $pct   = round( $row->view_count / $os_total * 100, 1 );
                                $color = $palette[ $i % count( $palette ) ];
                            ?>
                            <tr>
                                <td><?php echo esc_html( $i + 1 ); ?></td>
                                <td>
                                    <span class="greenorb-legend-item">
                                        <span class="greenorb-color-dot" style="--greenorb-dot-color:<?php echo esc_attr( $color ); ?>;"></span>
                                        <strong><?php echo esc_html( $row->os_label ); ?></strong>
                                    </span>
                                </td>
                                <td><?php echo number_format( (int) $row->view_count ); ?></td>
                                <td>
                                    <div class="greenorb-share-bar-row">
                                        <div class="greenorb-bar-track">
                                            <div class="greenorb-device-bar-fill" style="--greenorb-bar-color:<?php echo esc_attr( $color ); ?>; --greenorb-bar-w:<?php echo esc_attr( $pct ); ?>%"></div>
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

        endswitch;
        endforeach;
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        </div>
        <?php endif;
    endforeach; ?>

</div>
