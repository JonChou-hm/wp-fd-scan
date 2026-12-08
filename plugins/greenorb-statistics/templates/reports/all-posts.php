<?php
/**
 * Template: All Posts by Traffic
 *
 * Expected $data keys:
 *   type_label (string), singular_name (string)
 *   range_label (string), range (string), from (string), to (string)
 *   back_url (string), base_url (string)
 *   total (int), total_pages (int), paged (int), offset (int), per_page (int)
 *   orderby (string), order (string)  active server-side sort column + direction
 *   items (array)  pre-processed: rank, title, front_url, detail_url, total_views,
 *                                 visitors, trend_class, trend_label, trend_val, avg_duration
 *   total_period_views (int), top_item_title (string), top_item_views (int)
 *   chart_config (array), chart_heading (string), chart_empty (bool), is_single_day (bool)
 *   layout_order (array), layout_hidden (array), layout_registry (array)
 *
 * Override: copy to {theme}/greenorb-statistics/reports/all-posts.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">

    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], $data['breadcrumb_title'] ); ?>
        <div>
            <h1>📋 All <?php echo esc_html( $data['type_label'] ); ?> by Traffic</h1>
            <p class="greenorb-subtitle">
                Showing <strong><?php echo esc_html( $data['range_label'] ); ?></strong>
            </p>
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

            /* ── SUMMARY STRIP ── */
            case 'summary_strip': ?>
            <div class="greenorb-cards">
                <div class="greenorb-card">
                    <div class="greenorb-card-label">📋 <?php echo esc_html( $data['type_label'] ); ?> Tracked</div>
                    <div class="greenorb-card-value"><?php echo number_format( $data['total'] ); ?></div>
                    <div class="greenorb-card-sub">with views this period</div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">👁 Total Views</div>
                    <div class="greenorb-card-value"><?php echo number_format( $data['total_period_views'] ); ?></div>
                    <div class="greenorb-card-sub"><?php echo esc_html( $data['range_label'] ); ?></div>
                </div>
                <div class="greenorb-card">
                    <div class="greenorb-card-label">🏆 Top <?php echo esc_html( $data['singular_name'] ); ?></div>
                    <div class="greenorb-card-value greenorb-card-value--title"><?php echo esc_html( $data['top_item_title'] ); ?></div>
                    <div class="greenorb-card-sub"><?php echo number_format( $data['top_item_views'] ); ?> views</div>
                </div>
            </div>
            <?php break;

            /* ── TRAFFIC CHART ── */
            case 'traffic_chart': ?>
            <div class="greenorb-panel greenorb-panel--mt">
                <div class="greenorb-panel-header">
                    <h2><?php echo esc_html( $data['chart_heading'] ); ?></h2>
                    <?php if ( ! $data['chart_empty'] && ! $data['is_single_day'] ) : ?>
                    <label class="greenorb-comp-toggle-label">
                        <input type="checkbox" id="greenorb-all-posts-comp-toggle" checked class="greenorb-comp-toggle-input">
                        Show prev. period
                    </label>
                    <?php endif; ?>
                </div>
                <?php if ( $data['chart_empty'] ) : ?>
                    <p class="greenorb-empty">No view data for this <?php echo $data['is_single_day'] ? 'day' : 'period'; ?>.</p>
                <?php else : ?>
                    <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-all-posts-chart', $data['chart_config'], '260px' ); ?>
                <?php endif; ?>
            </div>
            <?php GreenOrbStatistics_Inline_Script::comparison_toggle( 'greenorb-all-posts-comp-toggle', 'greenorb-all-posts-chart' ); ?>
            <?php break;

            /* ── POSTS TABLE ── */
            case 'posts_table': ?>
            <div class="greenorb-panel greenorb-panel--posts">
                <?php if ( empty( $data['items'] ) ) : ?>
                    <p class="greenorb-empty">No <?php echo esc_html( strtolower( $data['type_label'] ) ); ?> found with views in this period.</p>
                <?php else : ?>
                    <p class="greenorb-posts-desc">
                        <?php echo number_format( $data['total'] ); ?> <?php echo esc_html( strtolower( $data['type_label'] ) ); ?> with views in this period.
                        <?php if ( $data['total_pages'] > 1 ) : ?>
                            Showing <?php echo number_format( $data['offset'] + 1 ); ?>–<?php echo number_format( min( $data['offset'] + $data['per_page'], $data['total'] ) ); ?>.
                        <?php endif; ?>
                    </p>
                    <?php
                    // Server-side sortable columns. Sorting runs over the full
                    // result set in the module before pagination, so it spans
                    // every page — not just the rows shown here.
                    $ap_cols = array(
                        array( 'key' => 'rank',     'label' => '#',                    'sortable' => false, 'class' => 'greenorb-col-44' ),
                        array( 'key' => 'title',    'label' => $data['singular_name'], 'sortable' => true,  'default_order' => 'ASC',  'class' => '' ),
                        array( 'key' => 'views',    'label' => 'Views',                'sortable' => true,  'default_order' => 'DESC', 'class' => 'greenorb-col-80 greenorb-th-center' ),
                        array( 'key' => 'visitors', 'label' => 'Visitors',             'sortable' => true,  'default_order' => 'DESC', 'class' => 'greenorb-col-80 greenorb-th-center' ),
                        array( 'key' => 'trend',    'label' => 'Trend',                'sortable' => true,  'default_order' => 'DESC', 'class' => 'greenorb-col-70' ),
                        array( 'key' => 'avg_time', 'label' => 'Avg. time',             'sortable' => true,  'default_order' => 'DESC', 'class' => 'greenorb-col-80 greenorb-th-center' ),
                        array( 'key' => 'detail',   'label' => 'Details',               'sortable' => false, 'class' => 'greenorb-col-70' ),
                    );
                    ?>
                    <table class="widefat striped greenorb-table">
                        <thead><tr>
                        <?php foreach ( $ap_cols as $ap_col ) :
                            if ( empty( $ap_col['sortable'] ) ) : ?>
                            <th<?php echo $ap_col['class'] ? ' class="' . esc_attr( $ap_col['class'] ) . '"' : ''; ?>><?php echo esc_html( $ap_col['label'] ); ?></th>
                            <?php else :
                            $ap_active = ( $data['orderby'] === $ap_col['key'] );
                            $ap_next   = $ap_active ? ( $data['order'] === 'ASC' ? 'DESC' : 'ASC' ) : $ap_col['default_order'];
                            $ap_url    = add_query_arg( array( 'orderby' => $ap_col['key'], 'order' => $ap_next, 'paged' => 1 ), $data['base_url'] );
                            $ap_class  = 'greenorb-sortable';
                            if ( $ap_active )       $ap_class .= ' greenorb-sorted greenorb-sorted-' . strtolower( $data['order'] );
                            if ( $ap_col['class'] ) $ap_class .= ' ' . $ap_col['class'];
                            ?>
                            <th class="<?php echo esc_attr( $ap_class ); ?>">
                                <a href="<?php echo esc_url( $ap_url ); ?>"><?php echo esc_html( $ap_col['label'] ); ?><span class="greenorb-sort-indicator"></span></a>
                            </th>
                            <?php endif;
                        endforeach; ?>
                        </tr></thead>
                        <tbody>
                        <?php foreach ( $data['items'] as $row ) : ?>
                        <tr>
                            <td><?php echo number_format( $row['rank'] ); ?></td>
                            <td>
                                <?php if ( $row['front_url'] ) : ?>
                                    <a class="greenorb-ext-link" href="<?php echo esc_url( $row['front_url'] ); ?>" target="_blank"><?php echo esc_html( $row['title'] ); ?></a>
                                <?php else : ?>
                                    <?php echo esc_html( $row['title'] ); ?>
                                <?php endif; ?>
                            </td>
                            <td class="greenorb-td-center"><?php echo number_format( $row['total_views'] ); ?></td>
                            <td class="greenorb-td-center"><?php echo number_format( (int) ( $row['visitors'] ?? 0 ) ); ?></td>
                            <td class="greenorb-td-trend <?php echo esc_attr( $row['trend_class'] ?? '' ); ?>"<?php echo isset( $row['trend_val'] ) && $row['trend_val'] !== null ? ' data-sort-value="' . (int) $row['trend_val'] . '"' : ' data-sort-value="-99999"'; ?>><?php echo esc_html( $row['trend_label'] ?? '—' ); ?></td>
                            <td class="greenorb-td-center greenorb-td-muted"><?php echo esc_html( isset( $row['avg_duration'] ) && $row['avg_duration'] !== null ? GreenOrbStatistics_Reports_Module::format_duration_plain( (int) $row['avg_duration'] ) : '—' ); ?></td>
                            <td><a href="<?php echo esc_url( $row['detail_url'] ); ?>" class="button button-small">View →</a></td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php if ( $data['total_pages'] > 1 ) : ?>
                    <div class="greenorb-posts-pager">
                        <?php for ( $p = 1; $p <= $data['total_pages']; $p++ ) : ?>
                            <?php if ( $p === $data['paged'] ) : ?>
                                <span class="button button-primary button-small"><?php echo esc_html( $p ); ?></span>
                            <?php else : ?>
                                <a href="<?php echo esc_url( add_query_arg( 'paged', $p, $data['base_url'] ) ); ?>" class="button button-small"><?php echo esc_html( $p ); ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>
                    <?php endif; ?>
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
