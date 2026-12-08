<?php
/**
 * Template: UTM Campaign Detail
 *
 * Shows a daily traffic chart and paginated visitor list for one specific
 * utm_source + utm_medium + utm_campaign combination.
 *
 * Expected $data keys:
 *   heading_label  (string)   e.g. "greenorb / referral / site-link"
 *   utm_source, utm_medium, utm_campaign  (string)  raw values (may be empty)
 *   range, from, to, range_label
 *   base_url       (string)   for date picker
 *   extra_param    (array)    hidden inputs for date picker form
 *   back_url       (string)   link back to Reports
 *   chart_heading  (string)
 *   chart_config   (array)    Chart.js config
 *   chart_is_empty (bool)
 *   is_single_day  (bool)
 *   vl_visits      (array)    pre-processed visit rows
 *   vl_total (int), vl_pages (int), vl_paged (int), vl_base_url (string), vl_per_page (int)
 *   vl_orderby (string), vl_order (string)  active server-side sort column + direction
 *
 * Override: copy to {theme}/greenorb-statistics/reports/utm-detail.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$utm_dim = function( $val ) {
    return $val !== '' ? esc_html( $val ) : '<span class="greenorb-utm-not-set">not set</span>';
};
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], $data['breadcrumb_title'] ); ?>
        <div>
            <h1>🎯 <?php echo esc_html( $data['heading_label'] ); ?></h1>
        </div>
    </div>

    <div class="greenorb-utm-dim-strip">
        <span><strong>Source:</strong> <?php echo $utm_dim( $data['utm_source'] ); // phpcs:ignore ?></span>
        <span><strong>Medium:</strong> <?php echo $utm_dim( $data['utm_medium'] ); // phpcs:ignore ?></span>
        <span><strong>Campaign:</strong> <?php echo $utm_dim( $data['utm_campaign'] ); // phpcs:ignore ?></span>
    </div>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['base_url'], $data['extra_param'] ); ?>

    <div class="greenorb-cards">
        <?php GreenOrbStatistics_Reports_Module::stat_card( '🔗 Total Visits', $data['vl_total'], 0, '', true, $data['range_label'] ); ?>
    </div>

    <div class="greenorb-panel">
        <div class="greenorb-panel-header">
            <h2><?php echo esc_html( $data['chart_heading'] ); ?></h2>
            <?php if ( ! $data['chart_is_empty'] && ! $data['is_single_day'] ) : ?>
            <div class="greenorb-chart-header-controls">
                <label class="greenorb-comp-toggle-label">
                    <input type="checkbox" id="greenorb-utm-comp-toggle" checked class="greenorb-comp-toggle-input">
                    Show prev. period
                </label>
            </div>
            <?php endif; ?>
        </div>
        <?php if ( $data['chart_is_empty'] ) : ?>
            <p class="greenorb-empty">No visit data for this period.</p>
        <?php else : ?>
            <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-utm-chart', $data['chart_config'], '280px' ); ?>
        <?php endif; ?>
    </div>
    <?php GreenOrbStatistics_Inline_Script::comparison_toggle( 'greenorb-utm-comp-toggle', 'greenorb-utm-chart' ); ?>

    <div class="greenorb-panel">
        <div class="greenorb-panel-header">
            <h2>🕐 Visitors</h2>
            <span class="greenorb-panel-header-range"><?php echo esc_html( $data['range_label'] ); ?></span>
        </div>

        <?php if ( empty( $data['vl_visits'] ) ) : ?>
            <p class="greenorb-empty">No visits recorded for this period.</p>
        <?php else : ?>

        <p class="greenorb-visit-count-line">
            <?php echo number_format( $data['vl_total'] ); ?> visit<?php echo $data['vl_total'] !== 1 ? 's' : ''; ?>
            from <strong><?php echo esc_html( $data['from'] ); ?></strong>
            <?php if ( $data['from'] !== $data['to'] ) : ?>to <strong><?php echo esc_html( $data['to'] ); ?></strong><?php endif; ?>.
            Showing <?php echo (int) $data['vl_per_page']; ?> per page.
        </p>

        <?php
        // Server-side sortable columns — the sort is applied in SQL and spans
        // every page of the visit list, not just the rows shown below.
        $vl_cols = array(
            'visited_at'       => array( 'label' => 'Date / Time', 'default_order' => 'DESC', 'class' => 'greenorb-td-nowrap' ),
            'visitor_hash'     => array( 'label' => 'Visitor',     'default_order' => 'ASC',  'class' => 'greenorb-td-nowrap' ),
            'duration_seconds' => array( 'label' => '⏱ Duration',  'default_order' => 'DESC', 'class' => 'greenorb-td-nowrap' ),
            'device_type'      => array( 'label' => 'Device',      'default_order' => 'ASC',  'class' => 'greenorb-td-nowrap' ),
            'browser'          => array( 'label' => 'Browser',     'default_order' => 'ASC',  'class' => '' ),
            'country_code'     => array( 'label' => 'Location',    'default_order' => 'ASC',  'class' => 'greenorb-td-nowrap' ),
            'referrer_host'    => array( 'label' => 'Referrer',    'default_order' => 'ASC',  'class' => '' ),
        );
        ?>
        <table class="widefat striped greenorb-table">
            <thead>
                <tr>
                <?php foreach ( $vl_cols as $vl_key => $vl_col ) :
                    $vl_active = ( $data['vl_orderby'] === $vl_key );
                    $vl_next   = $vl_active ? ( $data['vl_order'] === 'ASC' ? 'DESC' : 'ASC' ) : $vl_col['default_order'];
                    $vl_url    = add_query_arg( array( 'orderby' => $vl_key, 'order' => $vl_next ), $data['vl_base_url'] );
                    $vl_thc    = 'greenorb-sortable';
                    if ( $vl_active )       $vl_thc .= ' greenorb-sorted greenorb-sorted-' . strtolower( $data['vl_order'] );
                    if ( $vl_col['class'] ) $vl_thc .= ' ' . $vl_col['class'];
                    ?>
                    <th class="<?php echo esc_attr( $vl_thc ); ?>">
                        <a href="<?php echo esc_url( $vl_url ); ?>"><?php echo esc_html( $vl_col['label'] ); ?><span class="greenorb-sort-indicator"></span></a>
                    </th>
                <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $data['vl_visits'] as $vl ) : ?>
            <tr>
                <td class="greenorb-td-datetime <?php echo esc_attr( $vl['session_border'] ); ?>"<?php echo $vl['session_title'] ? ' title="' . esc_attr( $vl['session_title'] ) . '"' : ''; ?>>
                    <?php echo esc_html( $vl['visited_at_date'] ); ?><br>
                    <span class="greenorb-td-subtime"><?php echo esc_html( $vl['visited_at_time'] ); ?></span>
                </td>
                <td class="greenorb-td-nowrap"><?php echo $vl['visitor_chip']; // phpcs:ignore ?></td>
                <td class="greenorb-td-duration"><?php echo $vl['duration']; // phpcs:ignore ?></td>
                <td class="greenorb-td-nowrap"><?php echo $vl['device_icon']; // phpcs:ignore ?> <?php echo esc_html( $vl['device_label'] ); ?></td>
                <td><?php echo esc_html( $vl['browser'] ); ?></td>
                <td class="greenorb-td-nowrap"><?php echo $vl['location_html']; // phpcs:ignore ?></td>
                <td><?php echo $vl['referrer_html']; // phpcs:ignore ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php GreenOrbStatistics_Reports_Module::render_pagination( $data['vl_paged'], $data['vl_pages'], $data['vl_total'], $data['vl_base_url'] ); ?>

        <?php endif; ?>
    </div>

</div>
