<?php
/**
 * Template: Author Analytics Overview
 *
 * Expected $data keys:
 *   range, from, to, range_label, base_url
 *   authors (array)  — enriched rows: rank, author_id, display_name, avatar,
 *                      roles, post_count, total_views, visitors, avg_duration,
 *                      trend_class, trend_label, bar_pct, detail_url, visits_url
 *   author_count (int), total_period_views (int)
 *   top_author_name (string), top_author_views (int)
 *   site_trend_pct (int|null)
 *   chart_labels (array), chart_data (array)
 *   export_from (string), export_to (string)
 *
 * Override: copy to {theme}/greenorb-statistics/authors/report.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">

    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], $data['breadcrumb_title'] ); ?>
        <div>
            <h1>✍ Author Analytics</h1>
            <p class="greenorb-subtitle">
                Content performance by author —
                <strong><?php echo esc_html( $data['range_label'] ); ?></strong>
            </p>
        </div>
    </div>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['base_url'] ); ?>

    <?php if ( empty( $data['authors'] ) ) : ?>
    <div class="greenorb-panel">
        <p>No author data found for this period. Visits to published posts will appear here once tracking data is available.</p>
    </div>
    <?php else : ?>

    <!-- Summary cards -->
    <div class="greenorb-cards">
        <div class="greenorb-card">
            <div class="greenorb-card-label">✍ Active Authors</div>
            <div class="greenorb-card-value"><?php echo number_format( $data['author_count'] ); ?></div>
            <div class="greenorb-card-sub">with views this period</div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">👁 Total Views</div>
            <div class="greenorb-card-value"><?php echo number_format( $data['total_period_views'] ); ?></div>
            <?php if ( $data['site_trend_pct'] !== null ) : ?>
            <div class="greenorb-card-trend <?php echo $data['site_trend_pct'] >= 0 ? 'greenorb-trend--positive' : 'greenorb-trend--negative'; ?>">
                <?php echo $data['site_trend_pct'] >= 0 ? '↑' : '↓'; ?>
                <?php echo esc_html( abs( $data['site_trend_pct'] ) ); ?>% vs prev. period
            </div>
            <?php endif; ?>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">🏆 Top Author</div>
            <div class="greenorb-card-value greenorb-card-value--text"><?php echo esc_html( $data['top_author_name'] ); ?></div>
            <div class="greenorb-card-sub"><?php echo number_format( $data['top_author_views'] ); ?> views</div>
        </div>
    </div>

    <!-- Chart -->
    <?php if ( ! empty( $data['chart_data'] ) ) :
        $au_chart_config = array(
            'type' => 'bar',
            'data' => array(
                'labels'   => $data['chart_labels'],
                'datasets' => array(
                    array(
                        'label'           => 'Views',
                        'data'            => $data['chart_data'],
                        'backgroundColor' => 'rgba(34, 113, 177, 0.75)',
                        'borderColor'     => 'rgba(34, 113, 177, 1)',
                        'borderWidth'     => 1,
                        'borderRadius'    => 4,
                    ),
                ),
            ),
            'options' => array(
                'indexAxis'           => 'y',
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'plugins' => array(
                    'legend' => array( 'display' => false ),
                ),
                'scales' => array(
                    'x' => array( 'beginAtZero' => true ),
                    'y' => array( 'grid' => array( 'display' => false ) ),
                ),
            ),
        );
    ?>
    <div class="greenorb-panel greenorb-au-chart-panel">
        <h2 class="greenorb-panel-title">Top Authors by Views</h2>
        <?php GreenOrbStatistics_Chart_Helper::render_canvas( 'greenorb-au-chart', $au_chart_config, '260px' ); ?>
    </div>
    <?php endif; ?>

    <!-- Authors table -->
    <div class="greenorb-panel">
        <div class="greenorb-panel-header">
            <h2 class="greenorb-panel-title">All Authors</h2>
            <?php GreenOrbStatistics_CSV_Export::render_export_form(
                $data['export_from'],
                $data['export_to'],
                'authors'
            ); ?>
        </div>

        <?php // greenorb-cs-sortable + data-sort types are the client-side sorter's
              // contract (assets/js/admin-table-sort.js). Rank and the action
              // column carry no data-sort, so they stay non-sortable. ?>
        <table class="widefat striped greenorb-table greenorb-cs-sortable greenorb-au-table">
            <thead>
                <tr>
                    <th class="greenorb-td-center" style="width:40px">#</th>
                    <th data-sort="text">Author</th>
                    <th data-sort="text">Role</th>
                    <th data-sort="number">Posts</th>
                    <th data-sort="number">Views</th>
                    <th data-sort="number">Visitors</th>
                    <th data-sort="duration">Avg. time</th>
                    <th data-sort="number">Trend</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $data['authors'] as $au ) : ?>
                <tr>
                    <td class="greenorb-td-center"><?php echo (int) $au['rank']; ?></td>
                    <td>
                        <div class="greenorb-au-name-cell">
                            <span class="greenorb-au-avatar"><?php echo wp_kses_post( $au['avatar'] ); ?></span>
                            <a href="<?php echo esc_url( $au['detail_url'] ); ?>"
                               class="greenorb-au-name-link">
                                <?php echo esc_html( $au['display_name'] ); ?>
                            </a>
                        </div>
                    </td>
                    <td>
                        <span class="greenorb-au-role"><?php echo esc_html( $au['roles'] ); ?></span>
                    </td>
                    <td><?php echo number_format( $au['post_count'] ); ?></td>
                    <td><?php echo number_format( $au['total_views'] ); ?></td>
                    <td><?php echo number_format( $au['visitors'] ); ?></td>
                    <td><?php echo esc_html( $au['avg_duration'] ); ?></td>
                    <td data-sort-value="<?php echo (int) GreenOrbStatistics_Reports_Module::trend_sort_value( $au['trend_label'] ); ?>">
                        <?php if ( $au['trend_label'] !== '—' ) : ?>
                        <span class="greenorb-trend <?php echo esc_attr( $au['trend_class'] ); ?>">
                            <?php echo esc_html( $au['trend_label'] ); ?>
                        </span>
                        <?php else : ?>
                        <span class="greenorb-td-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="greenorb-td-nowrap">
                        <a href="<?php echo esc_url( $au['detail_url'] ); ?>"
                           class="button button-small">Posts →</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php endif; ?>
</div>
