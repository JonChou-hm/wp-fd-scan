<?php
/**
 * Template: Author Detail — Posts by Traffic
 *
 * Expected $data keys:
 *   range, from, to, range_label, base_url, back_url
 *   author_id (int), display_name (string), avatar (string, safe HTML)
 *   roles (string), user_email (string), is_scoped (bool)
 *   items (array)  — enriched post rows: rank, title, detail_url,
 *                    total_views, visitors, trend_class, trend_label, avg_duration
 *   total (int), paged (int), total_pages (int), per_page (int)
 *   total_views (int), total_visitors (int), avg_duration (string), tracked_posts (int)
 *   export_from (string), export_to (string)
 *
 * Override: copy to {theme}/greenorb-statistics/authors/author-posts.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">
    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], $data['breadcrumb_title'] ); ?>
    </div>

    <!-- Author hero header -->
    <div class="greenorb-au-hero">
        <div class="greenorb-au-hero-avatar">
            <?php echo wp_kses_post( $data['avatar'] ); ?>
        </div>
        <div class="greenorb-au-hero-info">
            <h1 class="greenorb-au-hero-name">
                <?php if ( $data['is_scoped'] ) : ?>
                    ✍ My Stats
                <?php else : ?>
                    <?php echo esc_html( $data['display_name'] ); ?>
                <?php endif; ?>
            </h1>
            <p class="greenorb-au-hero-meta">
                <span class="greenorb-au-role"><?php echo esc_html( $data['roles'] ); ?></span>
                <?php if ( ! $data['is_scoped'] ) : ?>
                    &nbsp;&bull;&nbsp;
                    <span class="greenorb-au-hero-email"><?php echo esc_html( $data['user_email'] ); ?></span>
                <?php endif; ?>
                &nbsp;&bull;&nbsp;
                <strong><?php echo esc_html( $data['range_label'] ); ?></strong>
            </p>
        </div>
        <?php if ( ! $data['is_scoped'] ) : ?>
        <div class="greenorb-au-hero-back">
            <a href="<?php echo esc_url( $data['back_url'] ); ?>" class="button">
                ← All Authors
            </a>
        </div>
        <?php endif; ?>
    </div>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['base_url'] ); ?>

    <!-- Summary cards -->
    <div class="greenorb-cards">
        <div class="greenorb-card">
            <div class="greenorb-card-label">📋 Tracked Posts</div>
            <div class="greenorb-card-value"><?php echo number_format( $data['tracked_posts'] ); ?></div>
            <div class="greenorb-card-sub">with views this period</div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">👁 Total Views</div>
            <div class="greenorb-card-value"><?php echo number_format( $data['total_views'] ); ?></div>
            <div class="greenorb-card-sub"><?php echo esc_html( $data['range_label'] ); ?></div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">👤 Unique Visitors</div>
            <div class="greenorb-card-value"><?php echo number_format( $data['total_visitors'] ); ?></div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">⏱ Avg. time</div>
            <div class="greenorb-card-value greenorb-card-value--text"><?php echo esc_html( $data['avg_duration'] ); ?></div>
        </div>
    </div>

    <!-- Posts table -->
    <div class="greenorb-panel">
        <div class="greenorb-panel-header">
            <h2 class="greenorb-panel-title">
                <?php if ( $data['is_scoped'] ) : ?>
                    My Posts by Traffic
                <?php else : ?>
                    <?php echo esc_html( $data['display_name'] ); ?>'s Posts by Traffic
                <?php endif; ?>
            </h2>
            <?php
            GreenOrbStatistics_CSV_Export::render_export_form_extended( array(
                'export_type' => 'authors',
                'from'        => $data['export_from'],
                'to'          => $data['export_to'],
                'author_id'   => $data['author_id'],
            ) );
            ?>
        </div>

        <?php if ( empty( $data['items'] ) ) : ?>
        <p class="greenorb-empty-state">No posts found with views during this period.</p>
        <?php else : ?>

        <?php // greenorb-cs-sortable + data-sort types are the client-side sorter's
              // contract (assets/js/admin-table-sort.js). Rank and the Details
              // column carry no data-sort, so they stay non-sortable. ?>
        <table class="widefat striped greenorb-table greenorb-cs-sortable greenorb-au-detail-table">
            <thead>
                <tr>
                    <th class="greenorb-td-center" style="width:40px">#</th>
                    <th data-sort="text">Post Title</th>
                    <th data-sort="number">Views</th>
                    <th data-sort="number">Visitors</th>
                    <th data-sort="duration">Avg. time</th>
                    <th data-sort="number">Trend</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $data['items'] as $item ) : ?>
                <tr>
                    <td class="greenorb-td-center"><?php echo (int) $item['rank']; ?></td>
                    <td>
                        <a href="<?php echo esc_url( $item['detail_url'] ); ?>"
                           class="greenorb-tl-title">
                            <?php echo esc_html( $item['title'] ); ?>
                        </a>
                    </td>
                    <td><?php echo number_format( $item['total_views'] ); ?></td>
                    <td><?php echo number_format( $item['visitors'] ); ?></td>
                    <td><?php echo esc_html( $item['avg_duration'] ); ?></td>
                    <td data-sort-value="<?php echo (int) GreenOrbStatistics_Reports_Module::trend_sort_value( $item['trend_label'] ); ?>">
                        <?php if ( $item['trend_label'] !== '—' ) : ?>
                        <span class="greenorb-trend <?php echo esc_attr( $item['trend_class'] ); ?>">
                            <?php echo esc_html( $item['trend_label'] ); ?>
                        </span>
                        <?php else : ?>
                        <span class="greenorb-td-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="greenorb-td-nowrap">
                        <a href="<?php echo esc_url( $item['detail_url'] ); ?>"
                           class="button button-small">View →</a>
                    </td>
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
                    <a href="<?php echo esc_url( add_query_arg( 'paged', $p, $data['base_url'] ) ); ?>"
                       class="button button-small"><?php echo esc_html( $p ); ?></a>
                <?php endif; ?>
            <?php endfor; ?>
        </div>
        <?php endif; ?>

        <?php endif; ?>
    </div>
</div>
