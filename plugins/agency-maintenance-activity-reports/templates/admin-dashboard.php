<?php
/**
 * Admin dashboard template.
 *
 * @package Agency_Maintenance_Activity_Reports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap amar-wrap">
	<h1><?php esc_html_e( 'Maintenance Dashboard', 'agency-maintenance-activity-reports' ); ?></h1>

	<?php AMAR_Admin::render_notice(); ?>

	<div class="amar-cards">
		<div class="amar-card">
			<h2><?php esc_html_e( 'This Month', 'agency-maintenance-activity-reports' ); ?></h2>
			<p class="amar-stat"><?php echo esc_html( number_format_i18n( $month_count ) ); ?></p>
			<p class="description"><?php esc_html_e( 'Logged maintenance activities', 'agency-maintenance-activity-reports' ); ?></p>
		</div>
		<div class="amar-card">
			<h2><?php esc_html_e( 'Client Email', 'agency-maintenance-activity-reports' ); ?></h2>
			<p class="amar-stat amar-stat-small"><?php echo esc_html( $settings['client_email'] ); ?></p>
			<p class="description"><?php esc_html_e( 'Default report recipient', 'agency-maintenance-activity-reports' ); ?></p>
		</div>
		<div class="amar-card">
			<h2><?php esc_html_e( 'Agency Brand', 'agency-maintenance-activity-reports' ); ?></h2>
			<p class="amar-stat amar-stat-small"><?php echo esc_html( $settings['agency_name'] ); ?></p>
			<p class="description"><?php esc_html_e( 'Shown on client reports', 'agency-maintenance-activity-reports' ); ?></p>
		</div>
	</div>

	<p class="amar-actions">
		<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . AMAR_PLUGIN_SLUG . '-report' ) ); ?>">
			<?php esc_html_e( 'Generate Report', 'agency-maintenance-activity-reports' ); ?>
		</a>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . AMAR_PLUGIN_SLUG . '-settings' ) ); ?>">
			<?php esc_html_e( 'Report Settings', 'agency-maintenance-activity-reports' ); ?>
		</a>
	</p>

	<h2><?php esc_html_e( 'Recent Activity', 'agency-maintenance-activity-reports' ); ?></h2>

	<?php if ( empty( $recent_events ) ) : ?>
		<div class="notice notice-info inline">
			<p><?php esc_html_e( 'No activity logged yet. Updates, plugin changes, and manual notes will appear here automatically.', 'agency-maintenance-activity-reports' ); ?></p>
		</div>
	<?php else : ?>
		<table class="widefat striped amar-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'agency-maintenance-activity-reports' ); ?></th>
					<th><?php esc_html_e( 'Type', 'agency-maintenance-activity-reports' ); ?></th>
					<th><?php esc_html_e( 'Item', 'agency-maintenance-activity-reports' ); ?></th>
					<th><?php esc_html_e( 'Details', 'agency-maintenance-activity-reports' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $recent_events as $amar_event ) : ?>
					<tr>
						<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $amar_event->created_at ) ); ?></td>
						<td><?php echo esc_html( AMAR_Tracker::get_event_type_label( $amar_event->event_type ) ); ?></td>
						<td><?php echo esc_html( $amar_event->object_name ); ?></td>
						<td><?php echo esc_html( $amar_event->notes ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
