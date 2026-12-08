<?php
/**
 * Template: Visits Log
 *
 * Expected $data keys:
 *   log_heading, back_url, back_label, journeys_url, visitors_url
 *   total_rows (int), unique_visitors (int), is_single_day (bool), from (string), to (string)
 *   post_id, post_type_filter, title_search, referrer_host, country_filter
 *   event_type_filter, event_target_filter
 *   orderby, order, base_url, sort_base
 *   current_pg, total_pages (int)
 *   show_title_search (bool)
 *   show_clear (bool)
 *   clear_filter_url (string)
 *   visits (array)  pre-processed rows:
 *     visited_at_date, visited_at_time, visitor_chip, duration,
 *     device_icon, device_label, browser, location_html, referrer_html,
 *     show_post, post_title, post_detail_url, post_exists,
 *     session_border, session_title
 *
 * Override: copy to {theme}/greenorb-statistics/reports/visits-log.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$vl_cols = array(
    'visited_at'       => array( 'label' => 'Date / Time', 'default_order' => 'DESC', 'extra_class' => 'greenorb-td-nowrap', 'sortable' => true ),
    'visitor_hash'     => array( 'label' => 'Visitor',     'default_order' => 'ASC',  'extra_class' => 'greenorb-td-nowrap', 'sortable' => true ),
    'duration_seconds' => array( 'label' => '⏱ Duration',  'default_order' => 'DESC', 'extra_class' => 'greenorb-td-nowrap', 'sortable' => true ),
    'device_type'      => array( 'label' => 'Device',      'default_order' => 'ASC',  'extra_class' => 'greenorb-td-nowrap', 'sortable' => true ),
    'browser'          => array( 'label' => 'Browser',     'default_order' => 'ASC',  'extra_class' => '',              'sortable' => true ),
    'country_code'     => array( 'label' => 'Location',    'default_order' => 'ASC',  'extra_class' => 'greenorb-td-nowrap', 'sortable' => true ),
    'referrer_host'    => array( 'label' => 'Referrer',    'default_order' => 'ASC',  'extra_class' => '',              'sortable' => true ),
);
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], $data['breadcrumb_title'] ); ?>
        <div>
            <h1>🕐 <?php echo esc_html( $data['log_heading'] ); ?></h1>
        </div>
    </div>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['dp_base_url'], $data['dp_extra_params'] ); ?>

    <?php if ( $data['show_title_search'] || $data['show_clear'] ) : ?>
    <div class="greenorb-vl-filter-row">
        <?php if ( $data['show_title_search'] ) : ?>
        <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="greenorb-vl-search-form">
            <input type="hidden" name="page"  value="greenorb-visits">
            <input type="hidden" name="range" value="<?php echo esc_attr( $data['range'] ); ?>">
            <?php if ( $data['range'] === 'custom' ) : ?>
            <input type="hidden" name="from" value="<?php echo esc_attr( $data['from'] ); ?>">
            <input type="hidden" name="to"   value="<?php echo esc_attr( $data['to'] ); ?>">
            <?php endif; ?>
            <label class="greenorb-vl-search-label">Title search
                <input type="text" name="title_search"
                       value="<?php echo esc_attr( $data['title_search'] ); ?>"
                       placeholder="e.g. chord"
                       class="greenorb-vl-search-input">
            </label>
            <button type="submit" class="button button-secondary">Search</button>
        </form>
        <?php endif; ?>
        <?php if ( $data['show_clear'] ) : ?>
        <a href="<?php echo esc_url( $data['clear_filter_url'] ); ?>" class="button button-link">✕ Clear filter</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="greenorb-panel">
        <div class="greenorb-panel-header">
            <h2>📈 Visits &amp; Unique Visitors</h2>
            <?php if ( ! $data['daily_empty'] && ! $data['is_single_day'] ) : ?>
            <div class="greenorb-chart-header-controls">
                <label class="greenorb-comp-toggle-label">
                    <input type="checkbox" id="greenorb-vl-comp-toggle" checked class="greenorb-comp-toggle-input">
                    Show prev. period
                </label>
            </div>
            <?php endif; ?>
        </div>
        <?php if ( $data['daily_empty'] ) : ?>
            <p class="greenorb-empty">No traffic data for this period.</p>
        <?php else : ?>
            <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-vl-daily', $data['daily_chart'], '260px' ); ?>
        <?php endif; ?>
    </div>
    <?php GreenOrbStatistics_Inline_Script::comparison_toggle( 'greenorb-vl-comp-toggle', 'greenorb-vl-daily' ); ?>

    <div class="greenorb-vl-meta-row">
        <p class="greenorb-vl-summary">
            Showing <?php echo number_format( $data['total_rows'] ); ?> visit<?php echo $data['total_rows'] !== 1 ? 's' : ''; ?>
            from <?php echo number_format( $data['unique_visitors'] ); ?> unique visitor<?php echo $data['unique_visitors'] !== 1 ? 's' : ''; ?>
            from <strong><?php echo esc_html( $data['from'] ); ?></strong> to <strong><?php echo esc_html( $data['to'] ); ?></strong>.
            Duration is <em>visible time</em> — pauses when the tab is backgrounded.
            Rows without a duration were visited before time-tracking was enabled, or the visitor left before the first heartbeat.
        </p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'greenorb_statistics_export_csv' ); ?>
            <input type="hidden" name="action"       value="greenorb_statistics_export_csv">
            <input type="hidden" name="export_type"  value="visits_log">
            <input type="hidden" name="from"         value="<?php echo esc_attr( $data['from'] ); ?>">
            <input type="hidden" name="to"           value="<?php echo esc_attr( $data['to'] ); ?>">
            <?php if ( $data['post_id'] )             : ?><input type="hidden" name="post_id"       value="<?php echo (int) $data['post_id']; ?>"><?php endif; ?>
            <?php if ( $data['post_type_filter'] )    : ?><input type="hidden" name="post_type"     value="<?php echo esc_attr( $data['post_type_filter'] ); ?>"><?php endif; ?>
            <?php if ( $data['title_search'] )        : ?><input type="hidden" name="title_search"  value="<?php echo esc_attr( $data['title_search'] ); ?>"><?php endif; ?>
            <?php if ( $data['referrer_host'] )       : ?><input type="hidden" name="referrer_host" value="<?php echo esc_attr( $data['referrer_host'] ); ?>"><?php endif; ?>
            <?php if ( $data['country_filter'] )      : ?><input type="hidden" name="country"       value="<?php echo esc_attr( $data['country_filter'] ); ?>"><?php endif; ?>
            <?php if ( $data['event_type_filter'] )   : ?><input type="hidden" name="event_type"    value="<?php echo esc_attr( $data['event_type_filter'] ); ?>"><?php endif; ?>
            <?php if ( $data['event_target_filter'] ) : ?><input type="hidden" name="event_target"  value="<?php echo esc_attr( $data['event_target_filter'] ); ?>"><?php endif; ?>
            <input type="hidden" name="orderby" value="<?php echo esc_attr( $data['orderby'] ); ?>">
            <input type="hidden" name="order"   value="<?php echo esc_attr( $data['order'] ); ?>">
            <button type="submit" class="button button-secondary">⬇ Export CSV</button>
        </form>
    </div>

    <?php if ( empty( $data['visits'] ) ) : ?>
        <p class="greenorb-empty">No visits found for the selected filters.</p>
    <?php else : ?>

    <table class="widefat striped greenorb-table">
        <thead>
            <tr>
                <?php foreach ( $vl_cols as $col_key => $col ) :
                    if ( empty( $col['sortable'] ) ) :
                    $th_class = $col['extra_class']; ?>
                <th<?php if ( $th_class ) echo ' class="' . esc_attr( $th_class ) . '"'; ?>><?php echo esc_html( $col['label'] ); ?></th>
                    <?php else :
                    $is_active  = ( $data['orderby'] === $col_key );
                    $next_order = $is_active ? ( $data['order'] === 'ASC' ? 'DESC' : 'ASC' ) : $col['default_order'];
                    $sort_url   = $data['sort_base'] . '&orderby=' . $col_key . '&order=' . $next_order;
                    $th_class   = 'greenorb-sortable';
                    if ( $is_active ) $th_class .= ' greenorb-sorted greenorb-sorted-' . strtolower( $data['order'] );
                    if ( $col['extra_class'] ) $th_class .= ' ' . $col['extra_class'];
                    ?>
                <th class="<?php echo esc_attr( $th_class ); ?>">
                    <a href="<?php echo esc_url( $sort_url ); ?>"><?php echo esc_html( $col['label'] ); ?><span class="greenorb-sort-indicator"></span></a>
                </th>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ( ! $data['post_id'] ) : ?><th>Post</th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php foreach ( $data['visits'] as $v ) : ?>
        <tr>
            <td class="greenorb-td-datetime <?php echo esc_attr( $v['session_border'] ); ?>"<?php echo $v['session_title'] ? ' title="' . esc_attr( $v['session_title'] ) . '"' : ''; ?>>
                <?php echo esc_html( $v['visited_at_date'] ); ?><br>
                <span class="greenorb-td-subtime"><?php echo esc_html( $v['visited_at_time'] ); ?></span>
            </td>

            <td class="greenorb-td-nowrap">
                <?php echo $v['visitor_chip']; // phpcs:ignore ?>
            </td>

            <td class="greenorb-td-duration">
                <?php echo $v['duration']; // phpcs:ignore WordPress.Security.EscapeOutput ?>
            </td>

            <td class="greenorb-td-nowrap">
                <?php echo $v['device_icon']; // phpcs:ignore ?> <?php echo esc_html( $v['device_label'] ); ?>
            </td>

            <td><?php echo esc_html( $v['browser'] ); ?></td>

            <td class="greenorb-td-nowrap">
                <?php echo $v['location_html']; // phpcs:ignore ?>
            </td>

            <td>
                <?php echo $v['referrer_html']; // phpcs:ignore ?>
            </td>

            <?php if ( $v['show_post'] ) : ?>
            <td>
                <?php if ( $v['post_exists'] ) : ?>
                    <a href="<?php echo esc_url( $v['post_detail_url'] ); ?>" class="greenorb-vl-post-link">
                        <?php echo esc_html( $v['post_title'] ); ?>
                    </a>
                <?php else : ?>
                    <span class="greenorb-vl-post-unknown"><?php echo esc_html( $v['post_title'] ); ?></span>
                <?php endif; ?>
            </td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <?php GreenOrbStatistics_Reports_Module::render_pagination( $data['current_pg'], $data['total_pages'], $data['total_rows'], $data['base_url'] ); ?>

    <?php endif; ?>

</div>
