<?php
/**
 * Data Scanner page body: WooCommerce products overview card and scan report accordion.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type string                             $post_type Post type scanned.
 *     @type array<int, array<string, string>>  $summary   Metric rows (icon, value, label).
 *     @type array<string, string>|null         $last_scan Cached scan metadata, or null.
 *     @type array<int, array<string, string>>  $report    Scan report rows (source, result, status, tone).
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="kufs-overview-card">
	<div class="kufs-overview-card__header">
		<div>
			<h2 class="kufs-card-title"><?php esc_html_e( 'WooCommerce products', 'keyideas-universal-filter-search' ); ?></h2>
			<p class="kufs-card-description"><?php esc_html_e( 'Scanner reads product categories, attributes, and terms only.', 'keyideas-universal-filter-search' ); ?></p>
		</div>
		<div class="kufs-overview-card__actions">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'kufs_run_data_scan' ); ?>
				<input type="hidden" name="action" value="kufs_run_data_scan" />
				<input type="hidden" name="kufs_post_type" value="<?php echo esc_attr( $args['post_type'] ); ?>" />
				<button type="submit" class="kufs-btn-primary">
					<span class="dashicons dashicons-update-alt" aria-hidden="true"></span>
					<?php esc_html_e( 'Run Scan', 'keyideas-universal-filter-search' ); ?>
				</button>
			</form>
			<?php if ( $args['last_scan'] ) : ?>
				<span class="kufs-muted">
					<?php
					printf(
						/* translators: %s: scan date. */
						esc_html__( 'Last cached scan: %s', 'keyideas-universal-filter-search' ),
						esc_html( $args['last_scan']['updated_at'] )
					);
					?>
				</span>
			<?php endif; ?>
		</div>
	</div>

	<div class="kufs-metric-grid">
		<?php foreach ( $args['summary'] as $kufs_metric ) : ?>
			<div class="kufs-metric">
				<span class="dashicons <?php echo esc_attr( $kufs_metric['icon'] ); ?>"></span>
				<strong><?php echo esc_html( $kufs_metric['value'] ); ?></strong>
				<small><?php echo esc_html( $kufs_metric['label'] ); ?></small>
			</div>
		<?php endforeach; ?>
	</div>
</div>

<?php
ob_start();
?>
<div class="kufs-scan-report-grid">
	<table class="widefat striped kufs-table">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Source', 'keyideas-universal-filter-search' ); ?></th>
				<th><?php esc_html_e( 'Result', 'keyideas-universal-filter-search' ); ?></th>
				<th><?php esc_html_e( 'Status', 'keyideas-universal-filter-search' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $args['report'] as $kufs_row ) : ?>
				<?php
				// Only "Ready" is success-green here; every other tone reads as the same neutral pill.
				$kufs_badge_tone = 'ready' === $kufs_row['tone'] ? 'ready' : 'neutral';
				?>
				<tr>
					<td><?php echo esc_html( $kufs_row['source'] ); ?></td>
					<td><?php echo esc_html( $kufs_row['result'] ); ?></td>
					<td><span class="kufs-badge kufs-badge--<?php echo esc_attr( $kufs_badge_tone ); ?>"><?php echo esc_html( $kufs_row['status'] ); ?></span></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<div class="kufs-summary-panel">
		<h2 class="kufs-card-title"><?php esc_html_e( 'What this scan checks', 'keyideas-universal-filter-search' ); ?></h2>
		<ul>
			<li><?php esc_html_e( 'WooCommerce product scope for storefront filters.', 'keyideas-universal-filter-search' ); ?></li>
			<li><?php esc_html_e( 'Product taxonomies, attributes, and terms linked to WooCommerce products.', 'keyideas-universal-filter-search' ); ?></li>
			<li><?php esc_html_e( 'WooCommerce global attributes when WooCommerce is active.', 'keyideas-universal-filter-search' ); ?></li>
			<li><?php esc_html_e( 'Existing filter sets already saved by this plugin.', 'keyideas-universal-filter-search' ); ?></li>
		</ul>
	</div>
</div>
<?php
$kufs_scan_report_content = ob_get_clean();

kufs_render_admin_template(
	'admin-settings/shared/accordion',
	array(
		'id'           => 'kufs-accordion-scan-report',
		'title'        => __( 'Scan report', 'keyideas-universal-filter-search' ),
		'description'  => '',
		'default_open' => true,
		'content'      => $kufs_scan_report_content,
	)
);
