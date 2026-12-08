<?php
/**
 * Template: All Affiliate Links (full paginated list)
 *
 * Expected $data keys:
 *   breadcrumbs, range, from, to, range_label, current_url, base_url
 *   items       (array)  [ rank, label, target, count, visitors, detail_url ]
 *   total, total_pages, current_pg (int)
 */
if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">

    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], 'All Affiliate Links' ); ?>
        <div>
            <h1>💰 All Affiliate Links</h1>
            <p class="greenorb-subtitle"><?php echo number_format( $data['total'] ); ?> link<?php echo $data['total'] !== 1 ? 's' : ''; ?> — <?php echo esc_html( $data['range_label'] ); ?></p>
        </div>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=greenorb-reports&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'] ) ); ?>" class="button button-secondary">← Back to Reports</a>
    </div>


    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['current_url'] ); ?>

    <?php if ( empty( $data['items'] ) ) : ?>
    <div class="greenorb-panel greenorb-panel--empty-state">
        <p class="greenorb-empty-primary">No affiliate link clicks recorded for this date range.</p>
        <p class="greenorb-empty-secondary">Affiliate clicks are tracked when visitors follow cloaked affiliate links on your site.</p>
    </div>
    <?php else : ?>
    <div class="greenorb-panel">
        <table class="widefat striped greenorb-table">
            <thead>
                <tr>
                    <th class="greenorb-col-36">#</th>
                    <th>Link</th>
                    <th class="greenorb-col-100 greenorb-th-center">Clicks</th>
                    <th class="greenorb-col-90 greenorb-th-center">Visitors</th>
                    <th class="greenorb-col-70">Details</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $data['items'] as $row ) : ?>
            <tr>
                <td><?php echo esc_html( $row['rank'] ); ?></td>
                <td title="<?php echo esc_attr( $row['target'] ); ?>"><?php echo esc_html( $row['label'] ); ?></td>
                <td class="greenorb-td-center"><?php echo number_format( $row['count'] ); ?></td>
                <td class="greenorb-td-center"><?php echo number_format( $row['visitors'] ); ?></td>
                <td><a href="<?php echo esc_url( $row['detail_url'] ); ?>" class="button button-small">View →</a></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php GreenOrbStatistics_Reports_Module::render_pagination( $data['current_pg'], $data['total_pages'], $data['total'], $data['base_url'] ); ?>
    </div>
    <?php endif; ?>

</div>
