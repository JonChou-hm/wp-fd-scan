<?php
/**
 * Template: Taxonomy Analytics — Categories or Tags (full paginated list)
 *
 * Expected $data keys:
 *   breadcrumbs, range, from, to, range_label, current_url, base_url
 *   taxonomy      (string)  'category' or 'post_tag'
 *   heading       (string)  e.g. '🗂 Categories'
 *   singular      (string)  e.g. 'Category'
 *   wp_manage_url (string)  URL to WP taxonomy editor
 *   items         (array)   [ rank, name, term_id, front_url, total_views, unique_visitors, detail_url ]
 *   total, total_pages, current_pg (int)
 */
if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">

    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], $data['heading'] ); ?>
        <div>
            <h1><?php echo esc_html( $data['heading'] ); ?></h1>
            <p class="greenorb-subtitle"><?php echo number_format( $data['total'] ); ?> <?php echo esc_html( strtolower( $data['singular'] ) ); ?><?php echo $data['total'] !== 1 ? 's' : ''; ?> with traffic — <?php echo esc_html( $data['range_label'] ); ?></p>
        </div>
        <div class="greenorb-header-actions">
            <a href="<?php echo esc_url( $data['wp_manage_url'] ); ?>" class="button button-secondary" target="_blank">Manage in WordPress →</a>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=greenorb-reports&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'] ) ); ?>" class="button button-secondary">← Back to Reports</a>
        </div>
    </div>


    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['current_url'] ); ?>

    <?php if ( empty( $data['items'] ) ) : ?>
    <div class="greenorb-panel greenorb-panel--empty-state">
        <p class="greenorb-empty-primary">No <?php echo esc_html( strtolower( $data['singular'] ) ); ?> traffic recorded for this date range.</p>
        <p class="greenorb-empty-secondary">Views on singular posts are grouped by their assigned <?php echo esc_html( strtolower( $data['singular'] ) ); ?> terms.</p>
    </div>
    <?php else : ?>
    <div class="greenorb-panel">
        <div class="greenorb-panel-header">
            <h2 class="greenorb-panel-title"><?php echo esc_html( $data['heading'] ); ?></h2>
            <?php GreenOrbStatistics_CSV_Export::render_export_form_extended( array(
                'export_type' => 'taxonomy',
                'from'        => $data['from'],
                'to'          => $data['to'],
                'taxonomy'    => $data['taxonomy'],
            ) ); ?>
        </div>

        <?php // greenorb-cs-sortable + data-sort types are the client-side sorter's
              // contract (assets/js/admin-table-sort.js). Rank and the action
              // column carry no data-sort, so they stay non-sortable. ?>
        <table class="widefat striped greenorb-cs-sortable greenorb-table">
            <thead>
                <tr>
                    <th class="greenorb-col-36">#</th>
                    <th                    data-sort="text"><?php echo esc_html( $data['singular'] ); ?></th>
                    <th class="greenorb-col-90 greenorb-th-center" data-sort="number">Views</th>
                    <th class="greenorb-col-90 greenorb-th-center" data-sort="number">Visitors</th>
                    <th class="greenorb-col-70"               data-sort="number">Trend</th>
                    <th class="greenorb-col-90 greenorb-th-center" data-sort="duration">Avg. time</th>
                    <th class="greenorb-col-70"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $data['items'] as $row ) :
                $bar_pct = isset( $data['max_views'] ) && $data['max_views'] > 0
                    ? round( $row['total_views'] / $data['max_views'] * 100 )
                    : 0;
            ?>
            <tr>
                <td><?php echo esc_html( $row['rank'] ); ?></td>
                <td>
                    <div class="greenorb-tax-list-name">
                        <?php if ( $row['front_url'] ) : ?>
                        <a href="<?php echo esc_url( $row['detail_url'] ); ?>"
                           class="greenorb-tax-list-link"><?php echo esc_html( $row['name'] ); ?></a>
                        <a href="<?php echo esc_url( $row['front_url'] ); ?>"
                           target="_blank" rel="noopener noreferrer"
                           class="greenorb-ext-link" title="View archive"></a>
                        <?php else : ?>
                        <a href="<?php echo esc_url( $row['detail_url'] ); ?>"
                           class="greenorb-tax-list-link"><?php echo esc_html( $row['name'] ); ?></a>
                        <?php endif; ?>
                    </div>
                    <div class="greenorb-tax-bar-track">
                        <div class="greenorb-tax-bar-fill"
                             data-bar-pct="<?php echo (int) $bar_pct; ?>"></div>
                    </div>
                </td>
                <td class="greenorb-td-center"><?php echo number_format( $row['total_views'] ); ?></td>
                <td class="greenorb-td-center"><?php echo number_format( $row['unique_visitors'] ); ?></td>
                <td class="greenorb-td-trend <?php echo esc_attr( $row['trend_class'] ?? '' ); ?>"
                    data-sort-value="<?php echo (int) ( $row['trend_sort'] ?? 0 ); ?>">
                    <?php echo esc_html( $row['trend_label'] ?? '—' ); ?>
                </td>
                <td class="greenorb-td-center greenorb-td-muted">
                    <?php echo esc_html( isset( $row['avg_duration'] ) && $row['avg_duration'] !== null
                        ? GreenOrbStatistics_Reports_Module::format_duration_plain( (int) $row['avg_duration'] )
                        : '—' ); ?>
                </td>
                <td>
                    <a href="<?php echo esc_url( $row['detail_url'] ); ?>"
                       class="button button-small">Posts →</a>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php GreenOrbStatistics_Reports_Module::render_pagination( $data['current_pg'], $data['total_pages'], $data['total'], $data['base_url'] ); ?>
    </div>
    <?php endif; ?>
<?php
GreenOrbStatistics_Inline_Script::add( <<<'JS'
document.querySelectorAll( '.greenorb-tax-bar-fill[data-bar-pct]' ).forEach( function( el ) {
    el.style.setProperty( '--greenorb-tax-bar-w', ( el.dataset.barPct || 0 ) + '%' );
} );
JS
, 'tax-bar-widths' );
?>

</div>
