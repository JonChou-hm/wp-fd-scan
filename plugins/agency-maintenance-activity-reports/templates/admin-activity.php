<?php
/**
 * Activity log template.
 *
 * @package Agency_Maintenance_Activity_Reports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap amar-wrap">
	<h1><?php esc_html_e( 'Activity Log', 'agency-maintenance-activity-reports' ); ?></h1>

	<?php AMAR_Admin::render_notice(); ?>

	<div class="amar-panel">
		<h2><?php esc_html_e( 'Add Manual Note', 'agency-maintenance-activity-reports' ); ?></h2>
		<p><?php esc_html_e( 'Document work that is not captured automatically, such as content edits, fixes, or support tasks.', 'agency-maintenance-activity-reports' ); ?></p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="amar_add_manual_note">
			<?php wp_nonce_field( 'amar_add_manual_note', 'amar_manual_note_nonce' ); ?>
			<p>
				<textarea name="manual_note" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'Example: Updated homepage hero image and fixed contact form spam issue.', 'agency-maintenance-activity-reports' ); ?>"></textarea>
			</p>
			<p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Manual Note', 'agency-maintenance-activity-reports' ); ?></button>
			</p>
		</form>
	</div>

	<h2><?php esc_html_e( 'Last 30 Days', 'agency-maintenance-activity-reports' ); ?></h2>

	<?php if ( empty( $events ) ) : ?>
		<div class="notice notice-info inline">
			<p><?php esc_html_e( 'No activity logged in the last 30 days.', 'agency-maintenance-activity-reports' ); ?></p>
		</div>
	<?php else : ?>
		<table class="widefat striped amar-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'agency-maintenance-activity-reports' ); ?></th>
					<th><?php esc_html_e( 'Type', 'agency-maintenance-activity-reports' ); ?></th>
					<th><?php esc_html_e( 'Item', 'agency-maintenance-activity-reports' ); ?></th>
					<th><?php esc_html_e( 'Details', 'agency-maintenance-activity-reports' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'agency-maintenance-activity-reports' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $events as $amar_event ) : ?>
					<tr>
						<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $amar_event->created_at ) ); ?></td>
						<td><?php echo esc_html( AMAR_Tracker::get_event_type_label( $amar_event->event_type ) ); ?></td>
						<td><?php echo esc_html( $amar_event->object_name ); ?></td>
						<td><?php echo esc_html( $amar_event->notes ); ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="amar-inline-form">
								<input type="hidden" name="action" value="amar_delete_event">
								<input type="hidden" name="event_id" value="<?php echo esc_attr( $amar_event->id ); ?>">
								<?php wp_nonce_field( 'amar_delete_event', 'amar_delete_event_nonce' ); ?>
								<button type="submit" class="button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'Delete this activity entry?', 'agency-maintenance-activity-reports' ) ); ?>');">
									<?php esc_html_e( 'Delete', 'agency-maintenance-activity-reports' ); ?>
								</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
