<?php
/**
 * Setup Wizard step 1: detected data summary card and industry preset picker.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<int, array<string, string>>   $scan_summary      Metric rows (icon, value, label).
 *     @type array<string, array<string, mixed>> $industries        Industry definitions keyed by slug.
 *     @type string                               $selected_industry Currently selected industry key.
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="kufs-panel-grid">
	<div class="kufs-summary-panel">
		<h3 class="kufs-settings-subheading"><?php esc_html_e( 'Detected data', 'keyideas-universal-filter-search' ); ?></h3>
		<p class="kufs-settings-description"><?php esc_html_e( 'This summary is read-only and only guides the setup recommendations.', 'keyideas-universal-filter-search' ); ?></p>
		<div class="kufs-metric-grid">
			<?php foreach ( $args['scan_summary'] as $kufs_metric ) : ?>
				<div class="kufs-metric">
					<span class="dashicons <?php echo esc_attr( $kufs_metric['icon'] ); ?>"></span>
					<strong><?php echo esc_html( $kufs_metric['value'] ); ?></strong>
					<small><?php echo esc_html( $kufs_metric['label'] ); ?></small>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</div>

<div class="kufs-summary-panel">
	<h3 class="kufs-settings-subheading"><?php esc_html_e( 'Industry preset', 'keyideas-universal-filter-search' ); ?></h3>
	<p class="kufs-settings-description"><?php esc_html_e( 'Presets suggest labels and default filters. They do not create attributes or terms automatically.', 'keyideas-universal-filter-search' ); ?></p>
	<div class="kufs-choice-grid kufs-choice-grid--industries">
		<?php foreach ( $args['industries'] as $kufs_industry_key => $kufs_industry ) : ?>
			<label class="kufs-choice">
				<input
					type="radio"
					name="industry"
					value="<?php echo esc_attr( $kufs_industry_key ); ?>"
					<?php checked( $kufs_industry_key, $args['selected_industry'] ); ?>
					class="screen-reader-text"
					data-kufs-industry-choice
					data-kufs-industry-filters="<?php echo esc_attr( implode( ',', $kufs_industry['filters'] ) ); ?>"
				/>
				<span class="kufs-choice__icon dashicons <?php echo esc_attr( $kufs_industry['icon'] ); ?>"></span>
				<div class="kufs-choice__content">
					<strong><?php echo esc_html( $kufs_industry['label'] ); ?></strong>
					<small><?php echo esc_html( implode( ', ', $kufs_industry['filter_labels'] ) ); ?></small>
				</div>
			</label>
		<?php endforeach; ?>
	</div>
</div>
