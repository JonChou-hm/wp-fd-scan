<?php
/**
 * Migration Batches History, One-Click Safe Rollback & Diagnostic Logs Tab.
 *
 * @package NaqlaSallaZid\Admin\Views
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use NaqlaSallaZid\Core\Database;

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$naqla_sz_batches = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 30', Database::table( 'batches' ) ), ARRAY_A );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$naqla_sz_logs = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 100', Database::table( 'logs' ) ), ARRAY_A );

$naqla_sz_dl_nonce = wp_create_nonce( 'naqla_sz_download_nonce' );
$naqla_sz_logs_csv = add_query_arg( array( 'naqla_sz_download' => 'logs_csv', '_wpnonce' => $naqla_sz_dl_nonce ), admin_url( 'admin.php?page=naqla-for-salla-zid' ) );
?>
<section class="naqla-sz-card">
	<div class="naqla-sz-card-header">
		<h2>⏪ <?php echo esc_html( __( 'Import Batches & One-Click Safe Rollback', 'naqla-for-salla-zid' ) ); ?></h2>
	</div>

	<?php if ( empty( $naqla_sz_batches ) ) : ?>
		<div class="naqla-sz-empty-ok">
			<div class="naqla-sz-empty-icon">📦</div>
			<p class="naqla-sz-muted"><?php echo esc_html( __( 'No Salla or Zid imports have been executed yet.', 'naqla-for-salla-zid' ) ); ?></p>
		</div>
	<?php else : ?>
		<div class="naqla-sz-table-wrap">
			<table class="naqla-sz-table">
				<thead>
					<tr>
						<th>#</th>
						<th><?php echo esc_html( __( 'Platform / Type', 'naqla-for-salla-zid' ) ); ?></th>
						<th><?php echo esc_html( __( 'Source File', 'naqla-for-salla-zid' ) ); ?></th>
						<th><?php echo esc_html( __( 'Status', 'naqla-for-salla-zid' ) ); ?></th>
						<th><?php echo esc_html( __( 'Created / Updated / Failed', 'naqla-for-salla-zid' ) ); ?></th>
						<th><?php echo esc_html( __( 'Rollback', 'naqla-for-salla-zid' ) ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $naqla_sz_batches as $naqla_sz_b ) : ?>
						<tr>
							<td><strong>#<?php echo esc_html( (string) $naqla_sz_b['id'] ); ?></strong></td>
							<td>
								<span class="naqla-sz-badge naqla-sz-badge-<?php echo esc_attr( (string) $naqla_sz_b['platform'] ); ?>"><?php echo esc_html( strtoupper( (string) $naqla_sz_b['platform'] ) ); ?></span>
								<code><?php echo esc_html( (string) $naqla_sz_b['entity_type'] ); ?></code>
								<?php if ( ! empty( $naqla_sz_b['is_dry_run'] ) ) : ?>
									<span class="naqla-sz-badge naqla-sz-badge-warn"><?php echo esc_html( __( 'Dry Run', 'naqla-for-salla-zid' ) ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( (string) $naqla_sz_b['source_file'] ); ?></td>
							<td><span class="naqla-sz-status-pill naqla-sz-st-<?php echo esc_attr( (string) $naqla_sz_b['status'] ); ?>"><?php echo esc_html( strtoupper( (string) $naqla_sz_b['status'] ) ); ?></span></td>
							<td>
								<strong style="color:#059669;"><?php echo esc_html( (string) $naqla_sz_b['created_count'] ); ?></strong> /
								<strong style="color:#0284c7;"><?php echo esc_html( (string) $naqla_sz_b['updated_count'] ); ?></strong> /
								<strong style="color:#dc2626;"><?php echo esc_html( (string) $naqla_sz_b['failed_count'] ); ?></strong>
							</td>
							<td>
								<?php if ( 'rolled_back' !== (string) $naqla_sz_b['status'] ) : ?>
									<button type="button" class="naqla-sz-btn naqla-sz-btn-xs naqla-sz-btn-danger naqla-sz-rollback-btn" data-batch="<?php echo esc_attr( (string) $naqla_sz_b['id'] ); ?>">
										⏪ <?php echo esc_html( __( 'Rollback', 'naqla-for-salla-zid' ) ); ?>
									</button>
								<?php else : ?>
									<span class="naqla-sz-muted"><?php echo esc_html( __( 'Rolled Back', 'naqla-for-salla-zid' ) ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>

<section class="naqla-sz-card">
	<div class="naqla-sz-card-header">
		<h2>🧾 <?php echo esc_html( __( 'Recent Migration Logs', 'naqla-for-salla-zid' ) ); ?></h2>
		<div class="naqla-sz-btn-row">
			<a href="<?php echo esc_url( $naqla_sz_logs_csv ); ?>" class="naqla-sz-btn naqla-sz-btn-sm">⬇️ <?php echo esc_html( __( 'Export CSV', 'naqla-for-salla-zid' ) ); ?></a>
			<button type="button" class="naqla-sz-btn naqla-sz-btn-sm naqla-sz-btn-danger" id="naqla-sz-btn-purge-logs">🧹 <?php echo esc_html( __( 'Clear Logs', 'naqla-for-salla-zid' ) ); ?></button>
		</div>
	</div>

	<?php if ( empty( $naqla_sz_logs ) ) : ?>
		<p class="naqla-sz-muted"><?php echo esc_html( __( 'No log entries yet.', 'naqla-for-salla-zid' ) ); ?></p>
	<?php else : ?>
		<div class="naqla-sz-table-wrap">
			<table class="naqla-sz-table">
				<thead>
					<tr>
						<th><?php echo esc_html( __( 'Level', 'naqla-for-salla-zid' ) ); ?></th>
						<th><?php echo esc_html( __( 'Platform', 'naqla-for-salla-zid' ) ); ?></th>
						<th><?php echo esc_html( __( 'Message', 'naqla-for-salla-zid' ) ); ?></th>
						<th><?php echo esc_html( __( 'Time (UTC)', 'naqla-for-salla-zid' ) ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $naqla_sz_logs as $naqla_sz_l ) : ?>
						<tr>
							<td><span class="naqla-sz-status-pill naqla-sz-st-<?php echo esc_attr( (string) $naqla_sz_l['level'] ); ?>"><?php echo esc_html( strtoupper( (string) $naqla_sz_l['level'] ) ); ?></span></td>
							<td><span class="naqla-sz-badge naqla-sz-badge-<?php echo esc_attr( (string) $naqla_sz_l['platform'] ); ?>"><?php echo esc_html( strtoupper( (string) $naqla_sz_l['platform'] ) ); ?></span></td>
							<td><?php echo esc_html( (string) $naqla_sz_l['message'] ); ?></td>
							<td dir="ltr"><?php echo esc_html( (string) $naqla_sz_l['created_at'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>
