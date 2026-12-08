<?php
/**
 * Edit Filter Set page header: dynamic set name/description and the metric grid.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type string $set_name Filter set name, or the default fallback name.
 *     @type array<int, array<string, string>> $metrics Metric rows (icon, value, label, optional data_attr).
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="kufs-overview-card">
	<div class="kufs-overview-card__header">
		<div>
			<h2 class="kufs-card-title" data-kufs-set-preview-name><?php echo esc_html( $args['set_name'] ); ?></h2>
			<p class="kufs-card-description"><?php esc_html_e( 'Edit this filter set with the same builder used in the setup wizard, including source controls, terms, and a storefront preview.', 'keyideas-universal-filter-search' ); ?></p>
		</div>
	</div>

	<div class="kufs-metric-grid">
		<?php foreach ( $args['metrics'] as $kufs_metric ) : ?>
			<div class="kufs-metric">
				<span class="dashicons <?php echo esc_attr( $kufs_metric['icon'] ); ?>"></span>
				<strong<?php echo ! empty( $kufs_metric['data_attr'] ) ? ' ' . esc_attr( $kufs_metric['data_attr'] ) : ''; ?>><?php echo esc_html( $kufs_metric['value'] ); ?></strong>
				<small><?php echo esc_html( $kufs_metric['label'] ); ?></small>
			</div>
		<?php endforeach; ?>
	</div>
</div>
