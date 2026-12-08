<?php
/**
 * Overview page template.
 *
 * @package Elevoire_Database_Optimizer
 * @var array $overview
 * @var EDBO_Cleanup_Module[] $modules
 */

defined( 'ABSPATH' ) || exit;

$edbo_last_optimization = get_option( 'edbo_last_optimization' );
$edbo_last_cleanup      = get_option( 'edbo_last_cleanup' );

$edbo_component_colors = array(
	'posts'              => '#2563eb', // Blue
	'postmeta'           => '#60a5fa', // Light Blue
	'comments'           => '#10b981', // Emerald
	'commentmeta'        => '#34d399', // Mint
	'options'            => '#f59e0b', // Amber
	'terms'              => '#8b5cf6', // Violet
	'termmeta'           => '#a78bfa', // Purple
	'term_relationships' => '#cbd5e1', // Slate
);

$edbo_labels = array(
	'posts'              => __( 'Posts', 'elevoire-database-optimizer' ),
	'postmeta'           => __( 'Post Meta', 'elevoire-database-optimizer' ),
	'comments'           => __( 'Comments', 'elevoire-database-optimizer' ),
	'commentmeta'        => __( 'Comment Meta', 'elevoire-database-optimizer' ),
	'options'            => __( 'Options', 'elevoire-database-optimizer' ),
	'terms'              => __( 'Terms', 'elevoire-database-optimizer' ),
	'termmeta'           => __( 'Term Meta', 'elevoire-database-optimizer' ),
	'term_relationships' => __( 'Term Relationships', 'elevoire-database-optimizer' ),
);

$edbo_total_db_size = max( 1, (int) $overview['total_size'] );
?>
<div class="wrap edbo-wrap">
	<header class="edbo-header">
		<div class="edbo-title-group">
			<h1>
				<span class="dashicons dashicons-database"></span>
				<?php esc_html_e( 'Database Optimizer', 'elevoire-database-optimizer' ); ?>
			</h1>
			<p class="edbo-subtitle"><?php esc_html_e( 'High-performance database health monitoring, table optimization, and safe automated cleanups.', 'elevoire-database-optimizer' ); ?></p>
		</div>
		<div class="edbo-header-actions">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=elevoire-database-optimizer-cleanup' ) ); ?>" class="button button-primary edbo-btn-with-icon">
				<span class="dashicons dashicons-trash" style="color:#ffffff !important;fill:#ffffff !important;"></span>
				<?php esc_html_e( 'Run Cleanup', 'elevoire-database-optimizer' ); ?>
			</a>
		</div>
	</header>

	<?php require EDBO_PLUGIN_DIR . 'admin/views/partials/nav-tabs.php'; ?>

	<!-- Metrics Cards -->
	<div class="edbo-stats-grid">
		<div class="edbo-stat-card">
			<div class="edbo-stat-content">
				<span class="edbo-stat-label"><?php esc_html_e( 'Total Database Size', 'elevoire-database-optimizer' ); ?></span>
				<span class="edbo-stat-value"><?php echo esc_html( EDBO_Database::format_bytes( $overview['total_size'] ) ); ?></span>
				<span class="edbo-stat-sub">
					<?php
					printf(
						/* translators: 1: core size, 2: custom size */
						esc_html__( '%1$s core · %2$s custom', 'elevoire-database-optimizer' ),
						esc_html( EDBO_Database::format_bytes( $overview['core_size'] ) ),
						esc_html( EDBO_Database::format_bytes( $overview['custom_size'] ) )
					);
					?>
				</span>
			</div>
			<div class="edbo-stat-icon-wrapper">
				<span class="dashicons dashicons-database"></span>
			</div>
		</div>

		<div class="edbo-stat-card">
			<div class="edbo-stat-content">
				<span class="edbo-stat-label"><?php esc_html_e( 'Database Tables', 'elevoire-database-optimizer' ); ?></span>
				<span class="edbo-stat-value"><?php echo esc_html( number_format_i18n( $overview['table_count'] ) ); ?></span>
				<span class="edbo-stat-sub">
					<?php
					printf(
						/* translators: 1: core table count, 2: custom table count */
						esc_html__( '%1$s core · %2$s custom', 'elevoire-database-optimizer' ),
						esc_html( number_format_i18n( $overview['core_table_count'] ) ),
						esc_html( number_format_i18n( $overview['custom_table_count'] ) )
					);
					?>
				</span>
			</div>
			<div class="edbo-stat-icon-wrapper edbo-stat-icon-purple">
				<span class="dashicons dashicons-editor-table"></span>
			</div>
		</div>

		<div class="edbo-stat-card">
			<div class="edbo-stat-content">
				<span class="edbo-stat-label"><?php esc_html_e( 'Last Optimization', 'elevoire-database-optimizer' ); ?></span>
				<span class="edbo-stat-value" style="font-size:20px;">
					<?php echo $edbo_last_optimization ? esc_html( human_time_diff( (int) $edbo_last_optimization ) . ' ' . __( 'ago', 'elevoire-database-optimizer' ) ) : esc_html__( 'Never', 'elevoire-database-optimizer' ); ?>
				</span>
				<span class="edbo-stat-sub">
					<?php echo $edbo_last_optimization ? esc_html__( 'Storage defragmented', 'elevoire-database-optimizer' ) : esc_html__( 'Tables not yet optimized', 'elevoire-database-optimizer' ); ?>
				</span>
			</div>
			<div class="edbo-stat-icon-wrapper edbo-stat-icon-green">
				<span class="dashicons dashicons-performance"></span>
			</div>
		</div>

		<div class="edbo-stat-card">
			<div class="edbo-stat-content">
				<span class="edbo-stat-label"><?php esc_html_e( 'Last Cleanup', 'elevoire-database-optimizer' ); ?></span>
				<span class="edbo-stat-value" style="font-size:20px;">
					<?php echo $edbo_last_cleanup ? esc_html( human_time_diff( (int) $edbo_last_cleanup ) . ' ' . __( 'ago', 'elevoire-database-optimizer' ) ) : esc_html__( 'Never', 'elevoire-database-optimizer' ); ?>
				</span>
				<span class="edbo-stat-sub">
					<?php echo $edbo_last_cleanup ? esc_html__( 'Cleaned recently', 'elevoire-database-optimizer' ) : esc_html__( 'No cleanups executed yet', 'elevoire-database-optimizer' ); ?>
				</span>
			</div>
			<div class="edbo-stat-icon-wrapper edbo-stat-icon-amber">
				<span class="dashicons dashicons-trash"></span>
			</div>
		</div>
	</div>

	<!-- Storage Composition Breakdown -->
	<div class="edbo-panel">
		<div class="edbo-panel-header">
			<h2 class="edbo-panel-title">
				<span class="dashicons dashicons-chart-bar"></span>
				<?php esc_html_e( 'Storage Composition & Allocation', 'elevoire-database-optimizer' ); ?>
			</h2>
			<span class="edbo-badge edbo-badge-core"><?php esc_html_e( 'Proportional Breakdown', 'elevoire-database-optimizer' ); ?></span>
		</div>

		<div class="edbo-storage-bar-wrapper">
			<div class="edbo-storage-bar" role="progressbar" aria-label="<?php esc_attr_e( 'Database component breakdown', 'elevoire-database-optimizer' ); ?>">
				<?php foreach ( $edbo_labels as $edbo_key => $edbo_label ) : ?>
					<?php
					$edbo_comp_size = $overview['component_sizes'][ $edbo_key ] ?? 0;
					$edbo_pct       = max( 0, min( 100, ( $edbo_comp_size / $edbo_total_db_size ) * 100 ) );
					if ( $edbo_pct < 0.2 ) {
						continue;
					}
					?>
					<div class="edbo-storage-segment" style="width:<?php echo esc_attr( number_format( $edbo_pct, 2, '.', '' ) ); ?>%; background:<?php echo esc_attr( $edbo_component_colors[ $edbo_key ] ); ?>;" title="<?php echo esc_attr( sprintf( '%s: %s (%.1f%%)', $edbo_label, EDBO_Database::format_bytes( $edbo_comp_size ), $edbo_pct ) ); ?>"></div>
				<?php endforeach; ?>
			</div>

			<div class="edbo-storage-legend">
				<?php foreach ( $edbo_labels as $edbo_key => $edbo_label ) : ?>
					<?php $edbo_comp_size = $overview['component_sizes'][ $edbo_key ] ?? 0; ?>
					<div class="edbo-legend-item">
						<span class="edbo-legend-dot" style="background:<?php echo esc_attr( $edbo_component_colors[ $edbo_key ] ); ?>;"></span>
						<span class="edbo-legend-name"><?php echo esc_html( $edbo_label ); ?>:</span>
						<span class="edbo-legend-size"><?php echo esc_html( EDBO_Database::format_bytes( $edbo_comp_size ) ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</div>

	<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(460px, 1fr)); gap:24px; margin-bottom: 28px;">
		<!-- Cleanup Opportunities -->
		<div class="edbo-panel" style="margin-bottom:0;">
			<div class="edbo-panel-header">
				<h2 class="edbo-panel-title">
					<span class="dashicons dashicons-yes-alt" style="color:var(--edbo-success);"></span>
					<?php esc_html_e( 'Cleanup Opportunities', 'elevoire-database-optimizer' ); ?>
				</h2>
				<button type="button" class="button button-small" id="edbo-refresh-overview-scan">
					<span class="dashicons dashicons-update" style="vertical-align:text-top;font-size:14px;width:14px;height:14px;"></span>
					<?php esc_html_e( 'Scan Now', 'elevoire-database-optimizer' ); ?>
				</button>
			</div>
			<div class="edbo-opportunities-grid" id="edbo-opportunities">
				<?php foreach ( $modules as $edbo_slug => $edbo_module ) : ?>
					<div class="edbo-opportunity-row" data-module="<?php echo esc_attr( $edbo_slug ); ?>">
						<div class="edbo-opportunity-label">
							<span class="edbo-opportunity-title"><?php echo esc_html( $edbo_module->get_label() ); ?></span>
							<span class="edbo-opportunity-count" data-role="count"><span class="edbo-spinner-dot"></span></span>
						</div>
						<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=elevoire-database-optimizer-cleanup' ) ); ?>">
							<?php esc_html_e( 'Review', 'elevoire-database-optimizer' ); ?>
						</a>
					</div>
				<?php endforeach; ?>
			</div>
		</div>

		<!-- Largest Database Tables -->
		<div class="edbo-panel" style="margin-bottom:0;">
			<div class="edbo-panel-header">
				<h2 class="edbo-panel-title">
					<span class="dashicons dashicons-sort"></span>
					<?php esc_html_e( 'Largest Database Tables', 'elevoire-database-optimizer' ); ?>
				</h2>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=elevoire-database-optimizer-tables' ) ); ?>" class="button button-small">
					<?php esc_html_e( 'View All Tables', 'elevoire-database-optimizer' ); ?> &rarr;
				</a>
			</div>
			<table class="edbo-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Table', 'elevoire-database-optimizer' ); ?></th>
						<th><?php esc_html_e( 'Rows', 'elevoire-database-optimizer' ); ?></th>
						<th><?php esc_html_e( 'Size', 'elevoire-database-optimizer' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $overview['largest_tables'] as $edbo_table ) : ?>
						<tr>
							<td>
								<code><?php echo esc_html( $edbo_table['name'] ); ?></code>
								<?php if ( $edbo_table['is_core'] ) : ?>
									<span class="edbo-badge edbo-badge-core"><?php esc_html_e( 'Core', 'elevoire-database-optimizer' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( number_format_i18n( $edbo_table['table_rows'] ) ); ?></td>
							<td><strong><?php echo esc_html( EDBO_Database::format_bytes( $edbo_table['total_size'] ) ); ?></strong></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>

	<p class="edbo-generated-note">
		<span class="dashicons dashicons-clock" style="font-size:14px;width:14px;height:14px;vertical-align:text-bottom;"></span>
		<?php
		printf(
			/* translators: %s: human time diff */
			esc_html__( 'Database health snapshot generated %s ago.', 'elevoire-database-optimizer' ),
			esc_html( human_time_diff( $overview['generated_at'] ) )
		);
		?>
	</p>
</div>
