<?php
/**
 * Template: User Journeys
 *
 * Expected $data keys:
 *   range, from, to, range_label, current_url, base_url
 *   p_orderby, p_order, p_sort_base
 *   summary (object)  total_sessions, multi_page_sessions, multi_page_pct,
 *                     avg_pages, avg_duration_seconds, avg_duration_fmt
 *   path_rows (array)  pre-processed: steps[], sessions, visitors, ratio
 *
 * Override: copy to {theme}/greenorb-statistics/reports/journeys.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$p_cols = array(
    'route'    => array( 'label' => 'Route',    'default_order' => 'ASC',  'extra_class' => '' ),
    'pages'    => array( 'label' => 'Pages',    'default_order' => 'DESC', 'extra_class' => 'greenorb-col-70 greenorb-th-center' ),
    'visitors' => array( 'label' => 'Visitors', 'default_order' => 'DESC', 'extra_class' => 'greenorb-col-80 greenorb-th-center' ),
    'count'    => array( 'label' => 'Sessions', 'default_order' => 'DESC', 'extra_class' => 'greenorb-col-90 greenorb-th-center' ),
    'ratio'    => array( 'label' => 'Ratio',    'default_order' => 'DESC', 'extra_class' => 'greenorb-col-70 greenorb-th-center' ),
);

// Used by the View → button column (kept distinct from the sortable columns above).

$s = $data['summary'];
?>
<div class="wrap greenorb-wrap">

    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], $data['breadcrumb_title'] ); ?>
        <h1>🗺 User Journeys</h1>
        <p class="greenorb-subtitle">Multi-page sessions — <strong><?php echo esc_html( $data['range_label'] ); ?></strong></p>
    </div>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['current_url'] ); ?>

    <?php if ( $s->total_sessions === 0 ) : ?>
    <div class="greenorb-panel">
        <h2 class="greenorb-panel-h2">No session data yet</h2>
        <p>Sessions are recorded when a visitor browses more than one page in a single visit. They will appear here automatically once your site receives traffic.</p>
        <p class="greenorb-jny-desc">Make sure the GreenOrb Statistics tracking script is active on your site — check the Settings page if you expected data to appear.</p>
    </div>
    <?php else : ?>

    <!-- ── Summary bar ── -->
    <div class="greenorb-jny-summary">
        <div class="greenorb-jny-stat">
            <div class="greenorb-jny-stat__value"><?php echo number_format( $s->total_sessions ); ?></div>
            <div class="greenorb-jny-stat__label">Total Sessions</div>
        </div>
        <div class="greenorb-jny-stat">
            <div class="greenorb-jny-stat__value"><?php echo number_format( $s->multi_page_sessions ); ?> <span class="greenorb-jny-stat__pct"><?php echo esc_html( $s->multi_page_pct ); ?>%</span></div>
            <div class="greenorb-jny-stat__label">Multi-page Sessions</div>
        </div>
        <div class="greenorb-jny-stat">
            <div class="greenorb-jny-stat__value"><?php echo esc_html( number_format( $s->avg_pages, 1 ) ); ?></div>
            <div class="greenorb-jny-stat__label" title="Averaged over multi-page sessions only — single-page visits aren't journeys. The Sessions screen averages across every session, so its figure is lower.">Avg Pages / Journey</div>
        </div>
        <div class="greenorb-jny-stat">
            <div class="greenorb-jny-stat__value"><?php echo $s->avg_duration_seconds > 0 ? esc_html( $s->avg_duration_fmt ) : '—'; ?></div>
            <div class="greenorb-jny-stat__label">Avg Session Duration</div>
        </div>
    </div>

    <?php if ( $s->multi_page_sessions === 0 ) : ?>
    <div class="greenorb-panel">
        <p class="greenorb-empty">No multi-page sessions recorded yet for this period. Routes appear once a visitor browses at least 2 pages in a single visit — single-page bounces are not included.</p>
    </div>
    <?php elseif ( empty( $data['path_rows'] ) ) : ?>
    <div class="greenorb-panel">
        <p class="greenorb-empty">No routes found for this period.</p>
    </div>
    <?php else : ?>

    <p class="greenorb-jny-desc">The most-travelled paths through the site — each row shows the sequence of pages visited within a single session, up to 20 steps. Top 50 routes for the selected period.</p>

    <div class="greenorb-panel greenorb-panel--flush">
        <table class="widefat greenorb-table greenorb-table--no-border">
            <thead>
                <tr>
                    <?php foreach ( $p_cols as $pc_key => $pc_col ) :
                        $pc_active     = ( $data['p_orderby'] === $pc_key );
                        $pc_next_order = $pc_active ? ( $data['p_order'] === 'ASC' ? 'DESC' : 'ASC' ) : $pc_col['default_order'];
                        $pc_url        = $data['p_sort_base'] . '&p_orderby=' . $pc_key . '&p_order=' . $pc_next_order;
                        $pc_class      = 'greenorb-sortable';
                        if ( $pc_active ) $pc_class .= ' greenorb-sorted greenorb-sorted-' . strtolower( $data['p_order'] );
                        if ( $pc_col['extra_class'] ) $pc_class .= ' ' . $pc_col['extra_class'];
                    ?>
                    <th class="<?php echo esc_attr( $pc_class ); ?>">
                        <a href="<?php echo esc_url( $pc_url ); ?>"><?php echo esc_html( $pc_col['label'] ); ?><span class="greenorb-sort-indicator"></span></a>
                    </th>
                    <?php endforeach; ?>
                    <th class="greenorb-jny-th-view">Details</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $data['path_rows'] as $pr ) : ?>
            <tr>
                <td>
                    <?php foreach ( $pr['steps'] as $si => $step ) :
                        if ( $si > 0 ) echo ' <span class="greenorb-route-arrow">&#8594;</span> ';
                        if ( $step['url'] ) : ?>
                        <a class="greenorb-ext-link" href="<?php echo esc_url( $step['url'] ); ?>"
                           target="_blank"
                           rel="noopener noreferrer"
                           title="<?php echo esc_attr( $step['full_title'] ); ?>"><?php echo esc_html( $step['label'] ); ?></a>
                        <?php else : ?>
                        <span title="<?php echo esc_attr( $step['full_title'] ); ?>"><?php echo esc_html( $step['label'] ); ?></span>
                        <?php endif;
                    endforeach; ?>
                </td>
                <td class="greenorb-td-center-bold"><?php echo count( $pr['steps'] ); ?></td>
                <td class="greenorb-td-center-bold"><?php echo number_format( $pr['visitors'] ); ?></td>
                <td class="greenorb-td-center-bold"><?php echo number_format( $pr['sessions'] ); ?></td>
                <td class="greenorb-td-center-bold"><?php echo number_format( $pr['ratio'], 1 ); ?></td>
                <td class="greenorb-td-center">
                    <a href="<?php echo esc_url( $pr['journey_url'] ); ?>" class="button button-small">View &rarr;</a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php endif; ?>
    <?php endif; ?>
</div>
