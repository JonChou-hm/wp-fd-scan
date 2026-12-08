<?php
/**
 * Template: Taxonomy Term Detail — Posts by Traffic
 *
 * Expected $data keys:
 *   breadcrumbs, range, from, to, range_label, base_url, back_url
 *   taxonomy (string), term_id (int), term_name (string), term_desc (string)
 *   front_url (string), heading (string), list_label (string), tax_icon (string)
 *   items (array) — rank, title, front_url, detail_url, visits_url,
 *                   total_views, visitors, trend_class, trend_label,
 *                   avg_duration, bar_pct
 *   max_views (int), total (int), total_pages (int), current_pg (int)
 *   term_views (int), tracked_posts (int)
 *   export_from (string), export_to (string)
 *
 * Override: copy to {theme}/greenorb-statistics/reports/taxonomy-detail.php
 */

if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">


    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], $data['heading'] ); ?>
        <div>
            <h1><?php echo esc_html( $data['heading'] ); ?></h1>
            <p class="greenorb-subtitle">
                Posts ranked by traffic —
                <strong><?php echo esc_html( $data['range_label'] ); ?></strong>
                <?php if ( $data['front_url'] ) : ?>
                &nbsp;<a href="<?php echo esc_url( $data['front_url'] ); ?>"
                         target="_blank" rel="noopener noreferrer"
                         class="greenorb-ext-link" title="View archive on site"></a>
                <?php endif; ?>
            </p>
        </div>
        <div class="greenorb-header-actions">
            <a href="<?php echo esc_url( $data['back_url'] ); ?>" class="button button-secondary">
                ← <?php echo esc_html( $data['list_label'] ); ?>
            </a>
        </div>
    </div>

    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['base_url'] ); ?>

    <!-- Summary cards -->
    <div class="greenorb-cards">
        <div class="greenorb-card">
            <div class="greenorb-card-label"><?php echo esc_html( $data['tax_icon'] ); ?> Tracked Posts</div>
            <div class="greenorb-card-value"><?php echo number_format( $data['tracked_posts'] ); ?></div>
            <div class="greenorb-card-sub">with views this period</div>
        </div>
        <div class="greenorb-card">
            <div class="greenorb-card-label">👁 Total Views</div>
            <div class="greenorb-card-value"><?php echo number_format( $data['term_views'] ); ?></div>
            <div class="greenorb-card-sub"><?php echo esc_html( $data['range_label'] ); ?></div>
        </div>
        <?php if ( ! empty( $data['items'] ) ) : ?>
        <div class="greenorb-card">
            <div class="greenorb-card-label">🏆 Top Post</div>
            <div class="greenorb-card-value greenorb-card-value--text">
                <?php echo esc_html( wp_trim_words( $data['items'][0]['title'], 6, '…' ) ); ?>
            </div>
            <div class="greenorb-card-sub"><?php echo number_format( $data['items'][0]['total_views'] ); ?> views</div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Posts table -->
    <div class="greenorb-panel">
        <div class="greenorb-panel-header">
            <h2 class="greenorb-panel-title">Posts in <?php echo esc_html( $data['term_name'] ); ?></h2>
            <?php GreenOrbStatistics_CSV_Export::render_export_form_extended( array(
                'export_type' => 'taxonomy',
                'from'        => $data['export_from'],
                'to'          => $data['export_to'],
                'taxonomy'    => $data['taxonomy'],
                'term_id'     => $data['term_id'],
            ) ); ?>
        </div>

        <?php if ( empty( $data['items'] ) ) : ?>
        <p class="greenorb-empty-state">No posts found with views in this period.</p>
        <?php else : ?>

        <?php // greenorb-cs-sortable + data-sort types are the client-side sorter's
              // contract (assets/js/admin-table-sort.js). Rank and the Details
              // column carry no data-sort, so they stay non-sortable. ?>
        <table class="widefat striped greenorb-table greenorb-cs-sortable greenorb-tax-detail-table">
            <thead>
                <tr>
                    <th class="greenorb-col-36">#</th>
                    <th                     data-sort="text">Post Title</th>
                    <th class="greenorb-col-90"  data-sort="number">Views</th>
                    <th class="greenorb-col-90"  data-sort="number">Visitors</th>
                    <th class="greenorb-col-90"  data-sort="duration">Avg. time</th>
                    <th class="greenorb-col-70"  data-sort="number">Trend</th>
                    <th class="greenorb-col-100">Details</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $data['items'] as $row ) : ?>
            <tr>
                <td><?php echo (int) $row['rank']; ?></td>
                <td>
                    <div class="greenorb-tax-title-cell">
                        <a href="<?php echo esc_url( $row['detail_url'] ); ?>"
                           class="greenorb-tl-title"><?php echo esc_html( $row['title'] ); ?></a>
                        <?php if ( $row['front_url'] ) : ?>
                        <a href="<?php echo esc_url( $row['front_url'] ); ?>"
                           target="_blank" rel="noopener noreferrer"
                           class="greenorb-ext-link" title="View on site"></a>
                        <?php endif; ?>
                    </div>
                    <div class="greenorb-tax-bar-track">
                        <div class="greenorb-tax-bar-fill"
                             data-bar-pct="<?php echo (int) $row['bar_pct']; ?>"></div>
                    </div>
                </td>
                <td class="greenorb-td-center"><?php echo number_format( $row['total_views'] ); ?></td>
                <td class="greenorb-td-center"><?php echo number_format( $row['visitors'] ); ?></td>
                <td class="greenorb-td-center greenorb-td-muted"><?php echo esc_html( $row['avg_duration'] ); ?></td>
                <td class="greenorb-td-trend <?php echo esc_attr( $row['trend_class'] ); ?>"
                    data-sort-value="<?php echo (int) GreenOrbStatistics_Reports_Module::trend_sort_value( $row['trend_label'] ); ?>">
                    <?php echo esc_html( $row['trend_label'] ); ?>
                </td>
                <td class="greenorb-td-nowrap">
                    <a href="<?php echo esc_url( $row['detail_url'] ); ?>"
                       class="button button-small">Detail →</a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php GreenOrbStatistics_Reports_Module::render_pagination( $data['current_pg'], $data['total_pages'], $data['total'], $data['base_url'] ); ?>

        <?php endif; ?>
    </div>
</div>
<?php
GreenOrbStatistics_Inline_Script::add( <<<'JS'
document.querySelectorAll( '.greenorb-tax-bar-fill[data-bar-pct]' ).forEach( function( el ) {
    el.style.setProperty( '--greenorb-tax-bar-w', ( el.dataset.barPct || 0 ) + '%' );
} );
JS
, 'tax-bar-widths' );
?>
