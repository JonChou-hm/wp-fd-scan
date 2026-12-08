<?php
/**
 * Template: Visitors List
 *
 * Expected $data keys:
 *   range, from, to, range_label, current_url, base_url, sort_base
 *   total (int), total_pgs (int), current_pg (int)
 *   visitor_type (string)  '', 'new', or 'returning'
 *   orderby (string), order (string)
 *   filter_base (string)
 *   nvr_new (int), nvr_ret (int), nvr_total_count (int)
 *   nvr_new_pct (int), nvr_ret_pct (int)
 *   visitors (array)  pre-processed rows
 *   journeys_url, visits_url
 *   layout_order (array), layout_hidden (array), layout_registry (array)
 *
 * Override: copy to {theme}/greenorb-statistics/reports/visitors-list.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$sort_columns = array(
    'last_in_period'  => array( 'label' => 'Last Active',  'default_order' => 'DESC' ),
    'first_in_period' => array( 'label' => 'First Visit',  'default_order' => 'DESC' ),
    'visit_count'     => array( 'label' => 'Pages<br><span class="greenorb-sort-sub">this period</span>',    'default_order' => 'DESC', 'center' => true ),
    'session_count'   => array( 'label' => 'Sessions<br><span class="greenorb-sort-sub">this period</span>', 'default_order' => 'DESC', 'center' => true ),
    'total_duration'  => array( 'label' => '⏱ Time<br><span class="greenorb-sort-sub">this period</span>', 'default_order' => 'DESC', 'center' => true ),
    'device_type'     => array( 'label' => 'Device',       'default_order' => 'ASC' ),
    'country_code'    => array( 'label' => 'Location',     'default_order' => 'ASC' ),
);
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'] ?? [], 'Visitors' ); ?>
        <div>
            <h1>👥 Visitors</h1>
            <p class="greenorb-subtitle">
                <strong><?php echo number_format( $data['total'] ); ?></strong>
                <?php
                if ( $data['visitor_type'] === 'new' ) echo 'new ';
                elseif ( $data['visitor_type'] === 'returning' ) echo 'returning ';
                ?>unique visitor<?php echo $data['total'] !== 1 ? 's' : ''; ?>
                — <strong><?php echo esc_html( $data['range_label'] ); ?></strong>
            </p>
        </div>
        <button type="button" id="greenorb-customize-btn" class="greenorb-customize-btn" aria-expanded="false" aria-controls="greenorb-layout-drawer">
            ⚙ Customize Layout
        </button>
    </div>

    <?php GreenOrbStatistics_Layout_Helper::render_drawer( $data['layout_order'], $data['layout_registry'], $data['layout_hidden'], $data['layout_widths'] ); ?>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['current_url'] ); ?>

    <?php if ( $data['ref_host'] ) :
        $clear_url = admin_url( 'admin.php?page=greenorb-visitors&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'] );
    ?>
    <div class="greenorb-ref-filter-banner">
        <span class="greenorb-ref-filter-label">🔗 Showing visitors from: <strong><?php echo esc_html( $data['ref_host'] ); ?></strong></span>
        <a href="<?php echo esc_url( $clear_url ); ?>" class="greenorb-ref-filter-clear">✕ Clear filter</a>
    </div>
    <?php endif; ?>

    <?php
    foreach ( $data['layout_visible_rows'] as $greenorb_row ) :
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        <div class="greenorb-panel-row greenorb-panel-row--<?php echo esc_attr( $greenorb_row['type'] ); ?>">
        <?php endif;
        foreach ( $greenorb_row['panels'] as $panel_id ) :
            switch ( $panel_id ) :

            /* ── STAT CARDS ── */
            case 'stat_cards': ?>
            <div class="greenorb-cards">
                <div class="greenorb-card">
                    <div class="greenorb-card-label">👥 Unique Visitors</div>
                    <div class="greenorb-card-value"><?php echo number_format( $data['total'] ); ?></div>
                    <div class="greenorb-card-sub"><?php echo esc_html( $data['range_label'] ); ?></div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">🆕 New Visitors</div>
                    <div class="greenorb-card-value"><?php echo number_format( $data['nvr_new'] ); ?></div>
                    <div class="greenorb-card-sub"><?php echo esc_html( $data['nvr_new_pct'] ); ?>% of total</div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">🔄 Returning Visitors</div>
                    <div class="greenorb-card-value"><?php echo number_format( $data['nvr_ret'] ); ?></div>
                    <div class="greenorb-card-sub"><?php echo esc_html( $data['nvr_ret_pct'] ); ?>% of total</div>
                </div>
            </div>
            <?php break;

            /* ── VISITORS CHART ── */
            case 'visitors_chart': ?>
            <?php if ( ! empty( $data['line_config'] ) ) : ?>
            <div class="greenorb-panel">
                <div class="greenorb-panel-header">
                    <h2><?php echo wp_kses_post( $data['chart_label'] ); ?></h2>
                    <?php if ( $data['comp_label'] ) : ?>
                    <label class="greenorb-comp-toggle-label">
                        <input type="checkbox" id="greenorb-visitors-comp-toggle" checked class="greenorb-comp-toggle-input">
                        Show <?php echo esc_html( $data['comp_label'] ); ?>
                    </label>
                    <?php endif; ?>
                </div>
                <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-visitors-main-chart', $data['line_config'], '260px' ); ?>
            </div>
            <?php GreenOrbStatistics_Inline_Script::comparison_toggle( 'greenorb-visitors-comp-toggle', 'greenorb-visitors-main-chart' ); ?>
            <?php endif; ?>
            <?php break;

            /* ── NEW VS RETURNING FILTER ── */
            case 'nvr_filter': ?>
            <?php if ( $data['nvr_total_count'] > 0 ) : ?>
            <div class="greenorb-panel greenorb-nvr-panel">
                <div class="greenorb-nvr-summary">
                    <div class="greenorb-nvr-stats">
                        <a href="<?php echo esc_url( $data['filter_base'] ); ?>"
                           class="greenorb-nvr-stat<?php echo $data['visitor_type'] === '' ? ' greenorb-nvr-active' : ''; ?>">
                            <span class="greenorb-nvr-number"><?php echo number_format( $data['nvr_total_count'] ); ?></span>
                            <span class="greenorb-nvr-label">All Visitors</span>
                        </a>
                        <a href="<?php echo esc_url( $data['filter_base'] . '&visitor_type=new' ); ?>"
                           class="greenorb-nvr-stat<?php echo $data['visitor_type'] === 'new' ? ' greenorb-nvr-active' : ''; ?>">
                            <span class="greenorb-nvr-number greenorb-nvr-number--new"><?php echo number_format( $data['nvr_new'] ); ?></span>
                            <span class="greenorb-nvr-label">🆕 New (<?php echo esc_html( $data['nvr_new_pct'] ); ?>%)</span>
                        </a>
                        <a href="<?php echo esc_url( $data['filter_base'] . '&visitor_type=returning' ); ?>"
                           class="greenorb-nvr-stat<?php echo $data['visitor_type'] === 'returning' ? ' greenorb-nvr-active' : ''; ?>">
                            <span class="greenorb-nvr-number greenorb-nvr-number--ret"><?php echo number_format( $data['nvr_ret'] ); ?></span>
                            <span class="greenorb-nvr-label">🔄 Returning (<?php echo esc_html( $data['nvr_ret_pct'] ); ?>%)</span>
                        </a>
                    </div>
                    <div class="greenorb-nvr-bar greenorb-nvr-bar--spaced">
                        <div class="greenorb-nvr-new" style="--greenorb-nvr-new-w:<?php echo (int) $data['nvr_new_pct']; ?>%;" title="New: <?php echo esc_attr( $data['nvr_new_pct'] ); ?>%"></div>
                        <div class="greenorb-nvr-ret" style="--greenorb-nvr-ret-w:<?php echo (int) $data['nvr_ret_pct']; ?>%;" title="Returning: <?php echo esc_attr( $data['nvr_ret_pct'] ); ?>%"></div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            <?php break;

            /* ── VISITORS TABLE ── */
            case 'visitors_table': ?>
            <?php if ( empty( $data['visitors'] ) ) : ?>
                <p class="greenorb-empty greenorb-empty--mt">No visitors found for this period.</p>
            <?php else : ?>

            <table class="widefat striped greenorb-table greenorb-visitors-table">
                <thead>
                    <tr>
                        <th class="greenorb-th-visitor-num">Visitor</th>
                        <?php foreach ( $sort_columns as $col_key => $col ) :
                            $is_active  = ( $data['orderby'] === $col_key );
                            $next_order = $is_active ? ( $data['order'] === 'ASC' ? 'DESC' : 'ASC' ) : $col['default_order'];
                            $sort_url   = $data['sort_base'] . '&orderby=' . $col_key . '&order=' . $next_order;
                            $th_class   = 'greenorb-sortable';
                            if ( $is_active ) $th_class .= ' greenorb-sorted greenorb-sorted-' . strtolower( $data['order'] );
                            if ( ! empty( $col['center'] ) ) $th_class .= ' greenorb-th-center';
                        ?>
                        <th class="<?php echo esc_attr( $th_class ); ?>">
                            <a href="<?php echo esc_url( $sort_url ); ?>"><?php echo $col['label']; // phpcs:ignore ?><span class="greenorb-sort-indicator"></span></a>
                        </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $data['visitors'] as $vis ) : ?>
                <tr>
                    <td class="greenorb-td-visitor-num">
                        <?php echo $vis['visitor_chip']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in visitor_chip_html() ?>
                    </td>

                    <td class="greenorb-td-top">
                        <strong class="greenorb-vis-date"><?php echo esc_html( $vis['last_active_date'] ); ?></strong><br>
                        <span class="greenorb-vis-time"><?php echo esc_html( $vis['last_active_time'] ); ?></span>
                    </td>

                    <td class="greenorb-td-first-visit">
                        <?php echo esc_html( $vis['first_visit_date'] ); ?>
                        <br>
                        <?php if ( $vis['is_new'] ) : ?>
                            <span class="greenorb-badge greenorb-badge-new">🆕 New</span>
                        <?php else : ?>
                            <span class="greenorb-badge greenorb-badge-returning">🔄 Returning</span>
                        <?php endif; ?>
                        <?php if ( ! empty( $vis['suspected_bot'] ) ) : ?>
                            <br><span class="greenorb-badge greenorb-badge-bot" title="<?php echo esc_attr( $vis['bot_reason'] . ' Flag-only — nothing is excluded from your statistics. Clears automatically if the visitor starts interacting.' ); ?>">🤖 Suspected bot</span>
                        <?php endif; ?>
                    </td>

                    <td class="greenorb-td-center-bold"><?php echo (int) $vis['visit_count']; ?></td>

                    <td class="greenorb-td-center"><?php echo (int) ( $vis['session_count'] ?? 0 ); ?></td>

                    <td class="greenorb-td-center">
                        <?php echo wp_kses_post( GreenOrbStatistics_Reports_Module::format_duration( $vis['total_dur'] ) ); ?>
                    </td>

                    <td class="greenorb-td-top-nowrap">
                        <?php echo $vis['device_icon']; // phpcs:ignore ?> <?php echo esc_html( $vis['device_label'] ); ?>
                        <br><span class="greenorb-vis-browser"><?php echo esc_html( $vis['browser'] ); ?></span>
                    </td>

                    <td class="greenorb-td-top">
                        <?php echo $vis['country_html']; // phpcs:ignore ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <?php GreenOrbStatistics_Reports_Module::render_pagination( $data['current_pg'], $data['total_pgs'], $data['total'], $data['base_url'] ); ?>

            <p class="greenorb-vis-legend">
                🆕 <strong>New</strong> — first ever visit falls within this date range and they only visited on one day.
                🔄 <strong>Returning</strong> — either visited your site before this date range started, or came back on more than one day within it.<br>
                🍪 <strong>Cookie</strong> visitors gave analytics consent — identified by a persistent UUID cookie for accurate cross-month returning detection.<br>
                🔒 <strong>Hash</strong> visitors are identified by a monthly-rotating privacy hash derived from their IP address — resets on the 1st of each month.<br>
                🤖 <strong>Suspected bot</strong> — flagged by the daily behaviour scan: many sessions on a single page with no interaction (no scrolls, clicks or plays). Flag-only — nothing is excluded from your statistics, and it clears automatically if the visitor starts interacting.<br>
                <a href="<?php echo esc_url( $data['visits_url'] ); ?>" class="greenorb-footer-link">🕐 Visits Log</a> — raw per-page-view audit trail.
            </p>

            <?php endif; ?>
            <?php break;

        endswitch;
        endforeach;
        if ( $greenorb_row['type'] !== 'full' ) : ?>
        </div>
        <?php endif;
    endforeach; ?>

</div>
