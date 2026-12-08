<?php
/**
 * Template: Post / Page Detail
 *
 * Expected $data keys:
 *   detail_title, front_url, edit_url, back_url, visits_url
 *   range, from, to, range_label, base_url, extra_param
 *   chart_heading, chart_config, is_single_day, chart_is_empty (bool)
 *   all_views (int), range_views (int)
 *   has_events (bool), post_dl_count (int), post_play_count (int)
 *   scroll_dist (array)  keys 25,50,75,100 → counts; empty if no data
 *   scroll_pd_base (int)
 *   post_plays   (array) pre-processed: rank, name, target, count
 *   post_downloads (array) pre-processed: rank, name, target, count
 *   has_post_id (bool)
 *   vl_visits  (array)  pre-processed visit rows (same shape as visits-log)
 *   vl_total (int), vl_pages (int), vl_paged (int), vl_base_url (string), vl_per_page (int)
 *   vl_orderby (string), vl_order (string)  active server-side sort column + direction
 *
 * Override: copy to {theme}/greenorb-statistics/reports/post-detail.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.

$pd_milestones = array(
    25  => array( 'label' => '25%',  'color' => '#2271b1' ),
    50  => array( 'label' => '50%',  'color' => '#1d7917' ),
    75  => array( 'label' => '75%',  'color' => '#c64d2f' ),
    100 => array( 'label' => '100%', 'color' => '#6d3fc0' ),
);
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], $data['breadcrumb_title'] ); ?>
        <div>
            <h1>📄 <?php echo esc_html( $data['detail_title'] ); ?></h1>
        </div>
    </div>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['base_url'], $data['extra_param'] ); ?>

    <div class="greenorb-cards">
        <?php GreenOrbStatistics_Reports_Module::stat_card( '📊 All-Time Views',    $data['all_views'],     0, '', false ); ?>
        <?php GreenOrbStatistics_Reports_Module::stat_card( '📅 Views This Period', $data['range_views'],   0, '', false ); ?>
        <?php if ( $data['has_events'] ) : ?>
        <?php GreenOrbStatistics_Reports_Module::stat_card( '⬇️ Downloads',          $data['post_dl_count'],   0, '', false ); ?>
        <?php GreenOrbStatistics_Reports_Module::stat_card( '🎵 Plays',              $data['post_play_count'], 0, '', false ); ?>
        <?php endif; ?>
    </div>

    <div class="greenorb-panel">
        <div class="greenorb-panel-header">
            <h2><?php echo esc_html( $data['chart_heading'] ); ?></h2>
            <div class="greenorb-chart-header-controls">
                <?php if ( ! $data['chart_is_empty'] && ! $data['is_single_day'] ) : ?>
                <label class="greenorb-comp-toggle-label">
                    <input type="checkbox" id="greenorb-post-comp-toggle" checked class="greenorb-comp-toggle-input">
                    Show prev. period
                </label>
                <?php endif; ?>
                <?php
                // Export THIS post's (or archive's) individual visits — matching the
                // visits table below. extra_param carries post_id or page_type.
                GreenOrbStatistics_CSV_Export::render_export_form_extended( array_merge(
                    array( 'export_type' => 'visits_log', 'from' => $data['from'], 'to' => $data['to'] ),
                    $data['extra_param']
                ) );
                ?>
            </div>
        </div>
        <?php if ( $data['chart_is_empty'] ) : ?>
            <p class="greenorb-empty">No view data for this <?php echo $data['is_single_day'] ? 'day' : 'period'; ?>.</p>
        <?php else : ?>
            <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-post-chart', $data['chart_config'], '300px' ); ?>
        <?php endif; ?>
    </div>
    <?php GreenOrbStatistics_Inline_Script::comparison_toggle( 'greenorb-post-comp-toggle', 'greenorb-post-chart' ); ?>

    <?php if ( ! empty( $data['scroll_dist'] ) && array_sum( $data['scroll_dist'] ) > 0 ) : ?>
    <div class="greenorb-panel greenorb-panel--mt">
        <h2>📜 Scroll Depth — This Post</h2>
        <p class="description">How far visitors scroll when reading this specific post.</p>
        <div class="greenorb-scroll-funnel greenorb-scroll-funnel--wide">
        <?php foreach ( $pd_milestones as $pct => $meta ) :
            $count   = (int) ( $data['scroll_dist'][ $pct ] ?? 0 );
            $bar_pct = $data['scroll_pd_base'] > 0 ? round( $count / $data['scroll_pd_base'] * 100 ) : 0;
            $retain  = ( $pct > 25 && ! empty( $data['scroll_dist'][25] ) )
                       ? round( $count / $data['scroll_dist'][25] * 100 ) . '% of 25%'
                       : '';
        ?>
        <div>
            <div class="greenorb-scroll-row-header">
                <span class="greenorb-scroll-milestone-label"><?php echo esc_html( $meta['label'] ); ?></span>
                <span class="greenorb-scroll-count">
                    <?php echo number_format( $count ); ?> page view<?php echo $count !== 1 ? 's' : ''; ?>
                    <?php if ( $retain ) echo ' <span class="greenorb-scroll-retain">(' . esc_html( $retain ) . ')</span>'; ?>
                </span>
            </div>
            <div class="greenorb-scroll-track greenorb-scroll-track--sm">
                <div class="greenorb-scroll-fill" style="--greenorb-scroll-color:<?php echo esc_attr( $meta['color'] ); ?>; --greenorb-scroll-width:<?php echo esc_attr( $bar_pct ); ?>%;"></div>
            </div>
        </div>
        <?php endforeach; ?>
        </div>
        <?php if ( ! empty( $data['scroll_dist'][25] ) ) :
            $cpt = round( ( $data['scroll_dist'][100] ?? 0 ) / $data['scroll_dist'][25] * 100 ); ?>
        <p class="greenorb-insight greenorb-insight--mt">
            📌 <strong><?php echo esc_html( $cpt ); ?>%</strong> of engaged visitors read all the way to the bottom of this post.
        </p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ( ! empty( $data['post_downloads'] ) || ! empty( $data['post_plays'] ) ) : ?>
    <div class="greenorb-pd-event-grid">

        <?php if ( ! empty( $data['post_plays'] ) ) : ?>
        <div class="greenorb-panel">
            <h2 class="greenorb-h2-no-top">🎵 Top Plays — This Post</h2>
            <table class="widefat striped greenorb-table greenorb-cs-sortable">
                <thead><tr>
                    <th data-sort="none" class="greenorb-col-28">#</th>
                    <th data-sort="text">Track</th>
                    <th data-sort="number" class="greenorb-col-80 greenorb-th-center">Plays</th>
                </tr></thead>
                <tbody>
                <?php foreach ( $data['post_plays'] as $row ) : ?>
                <tr>
                    <td><?php echo (int) $row['rank']; ?></td>
                    <td title="<?php echo esc_attr( $row['target'] ); ?>"><?php echo esc_html( $row['name'] ); ?></td>
                    <td class="greenorb-td-center"><?php echo (int) $row['count']; ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if ( ! empty( $data['post_downloads'] ) ) : ?>
        <div class="greenorb-panel">
            <h2 class="greenorb-h2-no-top">⬇️ Top Downloads — This Post</h2>
            <table class="widefat striped greenorb-table greenorb-cs-sortable">
                <thead><tr>
                    <th data-sort="none" class="greenorb-col-28">#</th>
                    <th data-sort="text">File</th>
                    <th data-sort="number" class="greenorb-col-80 greenorb-th-center">Downloads</th>
                </tr></thead>
                <tbody>
                <?php foreach ( $data['post_downloads'] as $row ) : ?>
                <tr>
                    <td><?php echo (int) $row['rank']; ?></td>
                    <td title="<?php echo esc_attr( $row['target'] ); ?>"><?php echo esc_html( $row['name'] ); ?></td>
                    <td class="greenorb-td-center"><?php echo (int) $row['count']; ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

    </div>
    <?php endif; ?>

    <?php if ( $data['has_post_id'] ) : ?>
    <div class="greenorb-panel greenorb-panel--mt">
        <div class="greenorb-panel-header">
            <h2>🕐 Individual Visits</h2>
        </div>

        <?php if ( empty( $data['vl_visits'] ) ) : ?>
            <p class="greenorb-empty">No visits recorded for this period.</p>
        <?php else : ?>

        <p class="greenorb-pd-visit-count">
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
                <td class="greenorb-td-duration"><?php echo $vl['duration']; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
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
    <?php endif; ?>

</div>
