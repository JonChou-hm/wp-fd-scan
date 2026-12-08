<?php
/**
 * Tables page template.
 *
 * @package Elevoire_Database_Optimizer
 * @var array $tables
 */

defined( 'ABSPATH' ) || exit;

$edbo_overhead_count = 0;
$edbo_total_overhead = 0;
foreach ( $tables as $edbo_t ) {
	if ( $edbo_t['data_free'] > 0 ) {
		++$edbo_overhead_count;
		$edbo_total_overhead += $edbo_t['data_free'];
	}
}
?>
<div class="wrap edbo-wrap">
	<header class="edbo-header">
		<div class="edbo-title-group">
			<h1>
				<span class="dashicons dashicons-editor-table"></span>
				<?php esc_html_e( 'Database Tables & Optimization', 'elevoire-database-optimizer' ); ?>
			</h1>
			<p class="edbo-subtitle"><?php esc_html_e( 'Analyze table storage, identify fragmented space (overhead), and safely optimize tables without altering schema or data.', 'elevoire-database-optimizer' ); ?></p>
		</div>
	</header>

	<?php require EDBO_PLUGIN_DIR . 'admin/views/partials/nav-tabs.php'; ?>

	<!-- Overhead Summary Card if overhead detected -->
	<?php if ( $edbo_overhead_count > 0 ) : ?>
		<div class="edbo-panel" style="background:#fffbeb;border-color:#fde68a;padding:16px 20px;display:flex;align-items:center;justify-content:space-between;gap:14px;margin-bottom:20px;">
			<div style="display:flex;align-items:center;gap:12px;">
				<span class="dashicons dashicons-info" style="font-size:24px;width:24px;height:24px;color:#d97706;"></span>
				<div>
					<strong style="color:#92400e;font-size:14px;">
						<?php
						printf(
							/* translators: 1: number of fragmented tables, 2: total recoverable bytes */
							esc_html__( '%1$s tables have reclaimable fragmentation (~%2$s total overhead).', 'elevoire-database-optimizer' ),
							esc_html( number_format_i18n( $edbo_overhead_count ) ),
							esc_html( EDBO_Database::format_bytes( $edbo_total_overhead ) )
						);
						?>
					</strong>
					<span style="display:block;color:#b45309;font-size:13px;margin-top:2px;">
						<?php esc_html_e( 'Clicking "Optimize" instructs MySQL to defragment the storage engine and reclaim unallocated extents.', 'elevoire-database-optimizer' ); ?>
					</span>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<!-- Interactive Toolbar -->
	<div class="edbo-toolbar">
		<div class="edbo-filter-group" role="tablist" aria-label="<?php esc_attr_e( 'Table filters', 'elevoire-database-optimizer' ); ?>">
			<button type="button" class="edbo-table-filter-btn is-active" data-filter="all">
				<?php esc_html_e( 'All Tables', 'elevoire-database-optimizer' ); ?> (<?php echo esc_html( count( $tables ) ); ?>)
			</button>
			<button type="button" class="edbo-table-filter-btn" data-filter="overhead">
				<?php esc_html_e( 'With Overhead', 'elevoire-database-optimizer' ); ?> (<?php echo esc_html( $overhead_count ); ?>)
			</button>
			<button type="button" class="edbo-table-filter-btn" data-filter="core">
				<?php esc_html_e( 'Core', 'elevoire-database-optimizer' ); ?>
			</button>
			<button type="button" class="edbo-table-filter-btn" data-filter="custom">
				<?php esc_html_e( 'Custom / Plugins', 'elevoire-database-optimizer' ); ?>
			</button>
		</div>

		<div class="edbo-search-box">
			<span class="dashicons dashicons-search"></span>
			<input type="search" id="edbo-table-search" placeholder="<?php esc_attr_e( 'Filter tables by name…', 'elevoire-database-optimizer' ); ?>" />
		</div>
	</div>

	<!-- Tables Grid / List -->
	<table class="edbo-table" id="edbo-tables-table">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Table Name', 'elevoire-database-optimizer' ); ?></th>
				<th><?php esc_html_e( 'Engine', 'elevoire-database-optimizer' ); ?></th>
				<th><?php esc_html_e( 'Rows', 'elevoire-database-optimizer' ); ?></th>
				<th><?php esc_html_e( 'Total Size', 'elevoire-database-optimizer' ); ?></th>
				<th><?php esc_html_e( 'Overhead / Free', 'elevoire-database-optimizer' ); ?></th>
				<th style="text-align:right;"><?php esc_html_e( 'Action', 'elevoire-database-optimizer' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $tables as $edbo_table ) : ?>
				<tr data-table="<?php echo esc_attr( $edbo_table['name'] ); ?>"
					data-core="<?php echo $edbo_table['is_core'] ? '1' : '0'; ?>"
					data-overhead="<?php echo esc_attr( $edbo_table['data_free'] ); ?>"
					data-large="<?php echo ! empty( $edbo_table['is_large'] ) ? '1' : '0'; ?>">
					<td>
						<code><?php echo esc_html( $edbo_table['name'] ); ?></code>
						<?php if ( $edbo_table['is_core'] ) : ?>
							<span class="edbo-badge edbo-badge-core"><?php esc_html_e( 'Core', 'elevoire-database-optimizer' ); ?></span>
						<?php else : ?>
							<span class="edbo-badge edbo-badge-custom"><?php esc_html_e( 'Custom', 'elevoire-database-optimizer' ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $edbo_table['is_large'] ) ) : ?>
							<span class="edbo-badge edbo-badge-warning"><?php esc_html_e( 'Large (>1GB)', 'elevoire-database-optimizer' ); ?></span>
						<?php endif; ?>
					</td>
					<td><span style="font-weight:500;color:var(--edbo-text-muted);"><?php echo esc_html( $edbo_table['engine'] ); ?></span></td>
					<td><?php echo esc_html( number_format_i18n( $edbo_table['table_rows'] ) ); ?></td>
					<td><strong><?php echo esc_html( EDBO_Database::format_bytes( $edbo_table['total_size'] ) ); ?></strong></td>
					<td>
						<?php if ( $edbo_table['data_free'] > 0 ) : ?>
							<span class="edbo-overhead-badge edbo-overhead-val">
								<?php echo esc_html( EDBO_Database::format_bytes( $edbo_table['data_free'] ) ); ?>
							</span>
						<?php else : ?>
							<span class="edbo-overhead-val" style="color:var(--edbo-text-muted);">—</span>
						<?php endif; ?>
					</td>
					<td style="text-align:right;">
						<?php if ( $edbo_table['can_optimize'] ) : ?>
							<button type="button" class="button button-small" data-action="optimize-table" data-table="<?php echo esc_attr( $edbo_table['name'] ); ?>">
								<?php esc_html_e( 'Optimize', 'elevoire-database-optimizer' ); ?>
							</button>
						<?php else : ?>
							<span style="font-size:12px;color:var(--edbo-text-muted);"><?php esc_html_e( 'Not supported', 'elevoire-database-optimizer' ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
