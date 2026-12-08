<?php
/**
 * Template: Year-on-Year Visitors
 *
 * Expected $data keys:
 *   chart_id    (string)  Canvas element ID
 *   chart_cfg   (array)   Chart.js config (this period vs year earlier)
 *   table       (array)   rows: label, unique, new, prev_unique, prev_label,
 *                         delta (float|null), is_current (bool)
 *   has_data    (bool)
 *   breadcrumbs (array)
 *
 * Override: copy to {theme}/greenorb-statistics/reports/yoy.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'] ?? [], 'Year-on-Year' ); ?>
        <div>
            <h1>📅 Year-on-Year Visitors</h1>
            <p class="greenorb-subtitle">Monthly unique visitors over the last 12 months, each compared with the same month a year earlier.</p>
        </div>
    </div>

    <div class="greenorb-panel">
        <p class="greenorb-info-note">
            ℹ️ Unique visitors are counted <strong>exactly per calendar month</strong> (a visitor active on many days counts once) and stored permanently — so this comparison stays accurate even after older raw visit data is removed by the retention policy.
        </p>
    </div>

    <?php if ( ! $data['has_data'] ) : ?>
        <div class="greenorb-panel">
            <p class="greenorb-empty greenorb-empty--padded">
                📭 Not enough history yet for a year-on-year comparison.<br>
                <small class="greenorb-empty-note">Monthly visitor totals accumulate as the plugin runs; come back once you have a few months of data.</small>
            </p>
        </div>
    <?php else : ?>

    <div class="greenorb-panel">
        <div class="greenorb-panel-header">
            <h2>Unique Visitors — This Period vs a Year Earlier</h2>
        </div>
        <?php GreenOrbStatistics_Chart_Helper::render_canvas( $data['chart_id'], $data['chart_cfg'], '300px' ); ?>
    </div>

    <div class="greenorb-panel greenorb-panel--mb">
        <div class="greenorb-panel-header">
            <h2>Monthly Breakdown</h2>
        </div>
        <table class="widefat striped greenorb-table">
            <thead>
                <tr>
                    <th>Month</th>
                    <th class="greenorb-th-center greenorb-th-nowrap">Unique Visitors</th>
                    <th class="greenorb-th-center greenorb-th-nowrap">New Visitors</th>
                    <th class="greenorb-th-center greenorb-th-nowrap">Same Month Last Year</th>
                    <th class="greenorb-th-center greenorb-th-nowrap">YoY Change</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $data['table'] as $row ) :
                    $delta = $row['delta'];
                    if ( $delta === null ) {
                        $delta_html = '<span class="greenorb-muted">—</span>';
                    } elseif ( $delta > 0 ) {
                        $delta_html = '<span class="greenorb-trend-up">▲ ' . number_format( $delta, 1 ) . '%</span>';
                    } elseif ( $delta < 0 ) {
                        $delta_html = '<span class="greenorb-trend-down">▼ ' . number_format( abs( $delta ), 1 ) . '%</span>';
                    } else {
                        $delta_html = '<span class="greenorb-muted">0%</span>';
                    }
                ?>
                <tr>
                    <td>
                        <strong><?php echo esc_html( $row['label'] ); ?></strong>
                        <?php if ( $row['is_current'] ) : ?><span class="greenorb-muted"> (so far)</span><?php endif; ?>
                    </td>
                    <td class="greenorb-td-center"><?php echo number_format( (int) $row['unique'] ); ?></td>
                    <td class="greenorb-td-center"><?php echo number_format( (int) $row['new'] ); ?></td>
                    <td class="greenorb-td-center">
                        <?php echo number_format( (int) $row['prev_unique'] ); ?>
                        <span class="greenorb-muted greenorb-yoy-prevlabel"><?php echo esc_html( $row['prev_label'] ); ?></span>
                    </td>
                    <td class="greenorb-td-center"><?php echo $delta_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="greenorb-table-footer-meta">The current month is partial; its year-on-year change compares only the days elapsed so far against the full month last year.</p>
    </div>

    <?php endif; ?>
</div><!-- .wrap -->
