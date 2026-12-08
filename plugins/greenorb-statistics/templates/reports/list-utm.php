<?php
/**
 * Template: All UTM Campaigns (full paginated list)
 *
 * Expected $data keys:
 *   breadcrumbs, range, from, to, range_label, current_url, base_url
 *   items        (array)  [ utm_source, utm_medium, utm_campaign, visit_count, unique_visitors, detail_url ]
 *   total, total_pages, current_pg (int)
 */
if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template is included within a GreenOrbStatistics_View render method; its top-level variables are function-scoped locals, not globals.
?>
<div class="wrap greenorb-wrap">

    <div class="greenorb-header">
        <?php GreenOrbStatistics_Breadcrumbs::render( $data['breadcrumbs'], 'All UTM Campaigns' ); ?>
        <div>
            <h1>🎯 All UTM Campaigns</h1>
            <p class="greenorb-subtitle"><?php echo number_format( $data['total'] ); ?> campaign<?php echo $data['total'] !== 1 ? 's' : ''; ?> — <?php echo esc_html( $data['range_label'] ); ?></p>
        </div>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=greenorb-reports&range=' . urlencode( $data['range'] ) . '&from=' . $data['from'] . '&to=' . $data['to'] ) ); ?>" class="button button-secondary">← Back to Reports</a>
    </div>


    <?php GreenOrbStatistics_Reports_Module::render_date_picker( $data['range'], $data['from'], $data['to'], $data['current_url'] ); ?>

    <?php if ( empty( $data['items'] ) ) : ?>
    <div class="greenorb-panel greenorb-panel--empty-state">
        <p class="greenorb-empty-primary">No UTM campaign data for this date range.</p>
        <p class="greenorb-empty-secondary">UTM parameters are tracked automatically from incoming URLs containing <code>utm_source</code>, <code>utm_medium</code>, or <code>utm_campaign</code>.</p>
    </div>
    <?php else : ?>
    <div class="greenorb-panel">
        <table class="widefat striped greenorb-table">
            <thead>
                <tr>
                    <th class="greenorb-col-36">#</th>
                    <th>Source</th>
                    <th>Medium</th>
                    <th>Campaign</th>
                    <th class="greenorb-col-90 greenorb-th-center">Visits</th>
                    <th class="greenorb-col-90 greenorb-th-center">Visitors</th>
                    <th class="greenorb-col-70">Details</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $data['items'] as $i => $row ) : ?>
            <tr>
                <td><?php echo esc_html( ( ( $data['current_pg'] - 1 ) * 50 ) + $i + 1 ); ?></td>
                <td><?php echo $row['utm_source'] !== '' ? esc_html( $row['utm_source'] ) : '<span class="greenorb-muted-dash">—</span>'; // phpcs:ignore ?></td>
                <td><?php echo $row['utm_medium'] !== '' ? esc_html( $row['utm_medium'] ) : '<span class="greenorb-muted-dash">—</span>'; // phpcs:ignore ?></td>
                <td><?php echo $row['utm_campaign'] !== '' ? esc_html( $row['utm_campaign'] ) : '<span class="greenorb-muted-dash">—</span>'; // phpcs:ignore ?></td>
                <td class="greenorb-td-center"><?php echo number_format( $row['visit_count'] ); ?></td>
                <td class="greenorb-td-center"><?php echo number_format( $row['unique_visitors'] ); ?></td>
                <td><a href="<?php echo esc_url( $row['detail_url'] ); ?>" class="button button-small">View →</a></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php GreenOrbStatistics_Reports_Module::render_pagination( $data['current_pg'], $data['total_pages'], $data['total'], $data['base_url'] ); ?>
    </div>
    <?php endif; ?>

</div>
