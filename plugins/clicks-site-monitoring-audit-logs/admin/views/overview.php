<?php
/**
 * Overview dashboard panel.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Admin\Views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

global $wpdb;
$clsm_time_24h = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );

// 1. Cron metrics
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$clsm_cron_total = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM {$wpdb->prefix}clsm_cron_log WHERE created_at >= %s", $clsm_time_24h ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$clsm_cron_failed = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM {$wpdb->prefix}clsm_cron_log WHERE status IN ('failed', 'missed') AND created_at >= %s", $clsm_time_24h ) );

$clsm_cron_health = 100;
if ( $clsm_cron_total > 0 ) {
	$clsm_cron_health = round( ( ( $clsm_cron_total - $clsm_cron_failed ) / $clsm_cron_total ) * 100 );
}

// 2. Error metrics
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$clsm_error_count = $wpdb->get_var( $wpdb->prepare( "SELECT SUM(occurrence_count) FROM {$wpdb->prefix}clsm_error_log WHERE last_seen >= %s", $clsm_time_24h ) );
$clsm_error_count = $clsm_error_count ? $clsm_error_count : 0;

// 3. Login activity metrics
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$clsm_failed_logins = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM {$wpdb->prefix}clsm_activity_log WHERE event_type = 'login_failed' AND created_at >= %s", $clsm_time_24h ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$clsm_suspicious_logins = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(id) FROM {$wpdb->prefix}clsm_activity_log WHERE event_type = 'suspicious_login' AND created_at >= %s", $clsm_time_24h ) );

// Fetch recent items for listings
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$clsm_recent_errors = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}clsm_error_log ORDER BY last_seen DESC LIMIT 5" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$clsm_recent_activity = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}clsm_activity_log ORDER BY created_at DESC LIMIT 5" );
?>

<div class="clsm-wrap">
	<!-- Header -->
	<div class="clsm-header">
		<div>
			<h1><?php esc_html_e( 'Clicks Site Monitoring and Audit Logs Dashboard', 'clicks-site-monitoring-audit-logs' ); ?></h1>
			<p><?php esc_html_e( 'Real-time site health monitor, PHP error logs, and user security audit trail.', 'clicks-site-monitoring-audit-logs' ); ?></p>
		</div>
		<div>
			<span class="clsm-status-pill clsm-status-success"><?php esc_html_e( 'Active', 'clicks-site-monitoring-audit-logs' ); ?></span>
		</div>
	</div>

	<!-- Grid Metrics -->
	<div class="clsm-grid">
		<!-- Cron Health Card -->
		<div class="clsm-card clsm-card-primary">
			<div class="clsm-card-title"><?php esc_html_e( 'Cron Health', 'clicks-site-monitoring-audit-logs' ); ?></div>
			<div class="clsm-card-value"><?php echo absint( $clsm_cron_health ); ?>%</div>
			<div class="clsm-card-desc"><?php printf( /* translators: 1: Failed count, 2: Total count */ esc_html__( '%1$d failed/missed out of %2$d runs (24h)', 'clicks-site-monitoring-audit-logs' ), absint( $clsm_cron_failed ), absint( $clsm_cron_total ) ); ?></div>
		</div>

		<!-- PHP Error Card -->
		<div class="clsm-card <?php echo ( $clsm_error_count > 0 ) ? 'clsm-card-danger' : 'clsm-card-success'; ?>">
			<div class="clsm-card-title"><?php esc_html_e( 'PHP Errors', 'clicks-site-monitoring-audit-logs' ); ?></div>
			<div class="clsm-card-value"><?php echo absint( $clsm_error_count ); ?></div>
			<div class="clsm-card-desc"><?php esc_html_e( 'Total recorded warnings or fatals (24h)', 'clicks-site-monitoring-audit-logs' ); ?></div>
		</div>

		<!-- Login Fails Card -->
		<div class="clsm-card clsm-card-warning">
			<div class="clsm-card-title"><?php esc_html_e( 'Failed Logins', 'clicks-site-monitoring-audit-logs' ); ?></div>
			<div class="clsm-card-value"><?php echo absint( $clsm_failed_logins ); ?></div>
			<div class="clsm-card-desc"><?php esc_html_e( 'Failed authentication attempts (24h)', 'clicks-site-monitoring-audit-logs' ); ?></div>
		</div>

		<!-- Suspicious Flags Card -->
		<div class="clsm-card <?php echo ( $clsm_suspicious_logins > 0 ) ? 'clsm-card-danger' : 'clsm-card-primary'; ?>">
			<div class="clsm-card-title"><?php esc_html_e( 'Suspicious Activites', 'clicks-site-monitoring-audit-logs' ); ?></div>
			<div class="clsm-card-value"><?php echo absint( $clsm_suspicious_logins ); ?></div>
			<div class="clsm-card-desc"><?php esc_html_e( 'Brute-force login warning velocity triggers (24h)', 'clicks-site-monitoring-audit-logs' ); ?></div>
		</div>
	</div>

	<!-- Two Columns for Listings -->
	<div style="display: flex; gap: 20px; flex-wrap: wrap;">
		
		<!-- Left: Recent PHP Errors -->
		<div class="clsm-panel" style="flex: 1; min-width: 350px;">
			<div class="clsm-panel-title">
				<span><?php esc_html_e( 'Recent PHP Errors', 'clicks-site-monitoring-audit-logs' ); ?></span>
				<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=clsm-error-log' ) ); ?>"><?php esc_html_e( 'View All Logs', 'clicks-site-monitoring-audit-logs' ); ?></a>
			</div>

			<?php if ( empty( $clsm_recent_errors ) ) : ?>
				<p style="color: var(--clsm-text-light); text-align: center; padding: 20px 0;"><?php esc_html_e( 'No errors recorded. Your site is running cleanly!', 'clicks-site-monitoring-audit-logs' ); ?></p>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped" style="border: 0; box-shadow: none;">
					<thead>
						<tr>
							<th style="width: 110px;"><?php esc_html_e( 'Severity', 'clicks-site-monitoring-audit-logs' ); ?></th>
							<th><?php esc_html_e( 'Message', 'clicks-site-monitoring-audit-logs' ); ?></th>
							<th style="width: 120px;"><?php esc_html_e( 'Last Seen', 'clicks-site-monitoring-audit-logs' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $clsm_recent_errors as $clsm_err ) : ?>
							<tr>
								<td>
									<span class="clsm-status-pill clsm-level-<?php echo esc_attr( $clsm_err->level ); ?>"><?php echo esc_html( ucfirst( $clsm_err->level ) ); ?></span>
								</td>
								<td>
									<strong style="font-size: 13px;"><?php echo esc_html( wp_trim_words( $clsm_err->message, 8 ) ); ?></strong><br/>
									<span class="clsm-sub-meta"><?php echo esc_html( str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $clsm_err->file ) ) ); ?>:<?php echo absint( $clsm_err->line ); ?></span>
								</td>
								<td class="clsm-sub-meta"><?php echo esc_html( $clsm_err->last_seen ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<!-- Right: Recent Security & System Actions -->
		<div class="clsm-panel" style="flex: 1; min-width: 350px;">
			<div class="clsm-panel-title">
				<span><?php esc_html_e( 'Recent Security & System Activity', 'clicks-site-monitoring-audit-logs' ); ?></span>
				<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=clsm-activity-log' ) ); ?>"><?php esc_html_e( 'View Audit Trail', 'clicks-site-monitoring-audit-logs' ); ?></a>
			</div>

			<?php if ( empty( $clsm_recent_activity ) ) : ?>
				<p style="color: var(--clsm-text-light); text-align: center; padding: 20px 0;"><?php esc_html_e( 'No activity logged yet.', 'clicks-site-monitoring-audit-logs' ); ?></p>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped" style="border: 0; box-shadow: none;">
					<thead>
						<tr>
							<th style="width: 140px;"><?php esc_html_e( 'Event Type', 'clicks-site-monitoring-audit-logs' ); ?></th>
							<th><?php esc_html_e( 'Description', 'clicks-site-monitoring-audit-logs' ); ?></th>
							<th style="width: 120px;"><?php esc_html_e( 'Time', 'clicks-site-monitoring-audit-logs' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $clsm_recent_activity as $clsm_act ) : ?>
							<tr>
								<td>
									<span class="clsm-status-pill clsm-event-<?php echo esc_attr( $clsm_act->event_type ); ?>" style="font-size: 10px;"><?php echo esc_html( ucwords( str_replace( array( '_', '-' ), ' ', $clsm_act->event_type ) ) ); ?></span>
								</td>
								<td style="font-size: 13px;">
									<?php echo esc_html( $clsm_act->description ); ?>
								</td>
								<td class="clsm-sub-meta"><?php echo esc_html( $clsm_act->created_at ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>
</div>




