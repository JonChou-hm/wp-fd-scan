<?php
/**
 * Product archive filters overview card: quick setup link and stat grid.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type string                             $setup_url Setup wizard admin URL.
 *     @type array<int, array<string, mixed>>   $summary   Metric rows (icon, value, label, is_active_count).
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="kufs-overview-card">
	<div class="kufs-overview-card__header">
		<div>
			<h2 class="kufs-card-title"><?php esc_html_e( 'Product archive filters', 'keyideas-universal-filter-search' ); ?></h2>
			<p class="kufs-card-description"><?php esc_html_e( 'Each set controls one storefront filtering experience.', 'keyideas-universal-filter-search' ); ?></p>
		</div>
		<div class="kufs-overview-card__actions">
			<a class="kufs-btn-primary" href="<?php echo esc_url( $args['setup_url'] ); ?>">
				<?php esc_html_e( 'Open setup wizard', 'keyideas-universal-filter-search' ); ?>
			</a>
		</div>
	</div>

	<div class="kufs-metric-grid kufs-metric-grid--4">
		<?php foreach ( $args['summary'] as $kufs_metric ) : ?>
			<div class="kufs-metric">
				<span class="dashicons <?php echo esc_attr( $kufs_metric['icon'] ); ?>"></span>
				<strong<?php echo ! empty( $kufs_metric['is_active_count'] ) ? ' data-kufs-active-set-count' : ''; ?>><?php echo esc_html( $kufs_metric['value'] ); ?></strong>
				<small><?php echo esc_html( $kufs_metric['label'] ); ?></small>
			</div>
		<?php endforeach; ?>
	</div>
</div>
