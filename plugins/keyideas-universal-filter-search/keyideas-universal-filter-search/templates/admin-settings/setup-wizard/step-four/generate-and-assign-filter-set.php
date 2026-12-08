<?php
/**
 * Setup Wizard step 4: generate and assign filter set.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<int, array<string, mixed>> $filter_preview    Starter filter set preview rows.
 *     @type array<string, string>            $preview_control_by_key Pre-rendered, already-escaped preview control markup, keyed by filter_key.
 *     @type array<int, string>               $category_preview  Detected category names.
 *     @type array<int, array<string, mixed>> $match_rows        Attribute match rows (for the metric tile).
 *     @type array<string, mixed>             $settings          Saved wizard settings.
 *     @type array<string, array<string, mixed>> $industries     All industry presets.
 *     @type string                           $selected_industry Currently selected industry key.
 *     @type int                              $starter_set_id    Existing starter filter set ID, or 0.
 * }
 */

defined( 'ABSPATH' ) || exit;
?>
<h2 class="kufs-settings-heading"><?php esc_html_e( 'Generate and assign your filter set', 'keyideas-universal-filter-search' ); ?></h2>
<p class="kufs-settings-description"><?php esc_html_e( 'Review the starter filter set, choose assignment behavior, then finish setup from this step.', 'keyideas-universal-filter-search' ); ?></p>

<div class="kufs-metric-grid">
	<div class="kufs-metric"><span class="dashicons dashicons-list-view"></span><strong>1</strong><small><?php esc_html_e( 'Starter filter set', 'keyideas-universal-filter-search' ); ?></small></div>
	<div class="kufs-metric"><span class="dashicons dashicons-tag"></span><strong data-kufs-included-count><?php echo esc_html( count( array_filter( $args['filter_preview'], static function ( $row ) { return ! empty( $row['is_generated'] ); } ) ) ); ?></strong><small><?php esc_html_e( 'Included filters', 'keyideas-universal-filter-search' ); ?></small></div>
	<div class="kufs-metric"><span class="dashicons dashicons-category"></span><strong><?php echo esc_html( count( $args['category_preview'] ) ); ?></strong><small><?php esc_html_e( 'Detected categories', 'keyideas-universal-filter-search' ); ?></small></div>
	<div class="kufs-metric"><span class="dashicons dashicons-yes-alt"></span><strong><?php echo esc_html( count( array_filter( $args['match_rows'], static function ( $row ) { return 'ready' === $row['tone']; } ) ) ); ?></strong><small><?php esc_html_e( 'Matched sources', 'keyideas-universal-filter-search' ); ?></small></div>
	<div class="kufs-metric"><span class="dashicons dashicons-shield"></span><strong><?php esc_html_e( 'Draft', 'keyideas-universal-filter-search' ); ?></strong><small><?php esc_html_e( 'Ready to finish', 'keyideas-universal-filter-search' ); ?></small></div>
</div>

<div class="kufs-filter-builder-grid">
	<div class="kufs-summary-panel">
		<h3><?php echo esc_html( $args['industries'][ $args['selected_industry'] ]['label'] ); ?> <?php esc_html_e( 'Filters', 'keyideas-universal-filter-search' ); ?></h3>
		<dl class="kufs-definition-list kufs-definition-list--compact kufs-filter-summary-list">
			<dt><?php esc_html_e( 'Product scope', 'keyideas-universal-filter-search' ); ?></dt><dd><?php esc_html_e( 'WooCommerce products', 'keyideas-universal-filter-search' ); ?></dd>
			<dt><?php esc_html_e( 'Position', 'keyideas-universal-filter-search' ); ?></dt><dd><?php esc_html_e( 'Sidebar', 'keyideas-universal-filter-search' ); ?></dd>
			<dt><?php esc_html_e( 'Assignment mode', 'keyideas-universal-filter-search' ); ?></dt><dd><?php esc_html_e( 'Categories', 'keyideas-universal-filter-search' ); ?></dd>
			<dt><?php esc_html_e( 'Filters included', 'keyideas-universal-filter-search' ); ?></dt><dd data-kufs-included-count><?php echo esc_html( count( array_filter( $args['filter_preview'], static function ( $row ) { return ! empty( $row['is_generated'] ); } ) ) ); ?></dd>
		</dl>
		<div class="kufs-chip-list">
			<?php foreach ( array_slice( $args['filter_preview'], 0, 8 ) as $kufs_row ) : ?>
				<div class="kufs-pill-outline<?php echo empty( $kufs_row['is_generated'] ) ? ' is-hidden' : ''; ?>" data-kufs-summary-chip="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>"><?php echo esc_html( $kufs_row['label'] ); ?></div>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="kufs-summary-panel" id="kufs-starter-set-edit">
		<h3><?php esc_html_e( 'Quick edit starter set', 'keyideas-universal-filter-search' ); ?></h3>
		<label class="kufs-field kufs-field--full"><span><?php esc_html_e( 'Filter set name', 'keyideas-universal-filter-search' ); ?></span><input type="text" name="filter_set_name" value="<?php echo esc_attr( $args['industries'][ $args['selected_industry'] ]['label'] . ' Filters' ); ?>" /></label>
		<label class="kufs-field kufs-field--full">
			<span><?php esc_html_e( 'Display mode', 'keyideas-universal-filter-search' ); ?></span>
			<select name="display_mode">
				<option value="sidebar_accordion" <?php selected( 'sidebar_accordion', $args['settings']['display_mode'] ); ?>><?php esc_html_e( 'Sidebar accordion', 'keyideas-universal-filter-search' ); ?></option>
				<option value="top_bar" <?php selected( 'top_bar', $args['settings']['display_mode'] ); ?>><?php esc_html_e( 'Top bar', 'keyideas-universal-filter-search' ); ?></option>
				<option value="mobile_drawer" <?php selected( 'mobile_drawer', $args['settings']['display_mode'] ); ?>><?php esc_html_e( 'Mobile drawer', 'keyideas-universal-filter-search' ); ?></option>
			</select>
		</label>
		<label class="kufs-toggle-row"><input type="checkbox" name="use_suggested_labels" value="1" <?php checked( true, ! empty( $args['settings']['use_suggested_labels'] ) ); ?> <?php
?> /><span><?php esc_html_e( 'Use suggested labels', 'keyideas-universal-filter-search' ); ?></span></label>
		<label class="kufs-toggle-row"><input type="checkbox" name="enable_mobile_drawer" value="1" <?php checked( true, ! empty( $args['settings']['enable_mobile_drawer'] ) ); ?> /><span><?php esc_html_e( 'Enable mobile drawer automatically', 'keyideas-universal-filter-search' ); ?></span></label>
		<label class="kufs-toggle-row">
			<input type="checkbox" name="create_filter_set" value="1" <?php checked( true, empty( $args['starter_set_id'] ) || ! empty( $args['settings']['create_filter_set'] ) ); ?> />
			<span><?php esc_html_e( 'Create or update starter filter set', 'keyideas-universal-filter-search' ); ?></span>
		</label>
		<?php
?>
		<?php if ( $args['starter_set_id'] ) : ?>
			<p class="description">
				<?php
				printf(
					/* translators: %d: filter set ID. */
					esc_html__( 'Current starter filter set ID: %d', 'keyideas-universal-filter-search' ),
					absint( $args['starter_set_id'] )
				);
				?>
			</p>
		<?php endif; ?>
	</div>

	<?php
	$kufs_preview_rows = array();
	foreach ( $args['filter_preview'] as $kufs_row ) {
		$kufs_preview_rows[] = array(
			'key'             => $kufs_row['filter_key'],
			'label'           => $kufs_row['label'],
			'hidden'          => empty( $kufs_row['is_generated'] ),
			'preview_terms'   => $kufs_row['preview_terms'],
			'label_icon_set'  => \kufs_get_default_icon_set_for_filter( $kufs_row['filter_key'] ),
			'label_icon_name' => \kufs_get_default_label_icon_for_filter( $kufs_row['filter_key'] ),
			'control_html'    => $args['preview_control_by_key'][ $kufs_row['filter_key'] ],
		);
	}
	kufs_render_admin_template(
		'admin-settings/shared/filter-preview-panel',
		array(
			'wrapper_tag'     => 'div',
			'wrapper_class'   => 'kufs-wizard-filter-preview',
			'show_label_icon' => true,
			'description'     => __( 'Preview shows only filters that will be generated from matched or queued sources.', 'keyideas-universal-filter-search' ),
			'rows'            => $kufs_preview_rows,
		)
	);
	?>


<?php
?>
	<div class="kufs-summary-panel kufs-summary-panel--wide kufs-wizard-filter-cards">
		<h3><?php esc_html_e( 'Quick Edit Starter Set', 'keyideas-universal-filter-search' ); ?></h3>
		<div class="kufs-preview-panels" id="kufs-filter-preview-panels" data-kufs-preview-panels>
			<?php foreach ( $args['filter_preview'] as $kufs_row ) : ?>
				<div class="kufs-filter-preview-panel<?php echo empty( $kufs_row['is_generated'] ) ? ' is-not-generated' : ''; ?>" data-kufs-preview-filter="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>" data-kufs-preview-terms="<?php echo esc_attr( wp_json_encode( $kufs_row['preview_terms'] ) ); ?>">
					<input type="hidden" name="filters[]" value="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>" data-kufs-filter-enabled <?php disabled( empty( $kufs_row['is_generated'] ) ); ?> />
					<div class="kufs-filter-preview-panel__head">
						<div>
							<strong data-kufs-preview-title><?php echo esc_html( $kufs_row['label'] ); ?></strong>
							<small><span><?php echo esc_html( $kufs_row['source_key'] ); ?></span> · <span data-kufs-ui-label><?php echo esc_html( $kufs_row['ui_type_label'] ); ?></span></small>
						</div>
						<div class="kufs-button-row">
							<button type="button" class="kufs-btn-secondary" data-kufs-edit-filter="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>"><?php esc_html_e( 'Edit', 'keyideas-universal-filter-search' ); ?></button>
							<button type="button" class="kufs-btn-secondary" data-kufs-remove-filter="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>"><?php esc_html_e( 'Remove', 'keyideas-universal-filter-search' ); ?></button>
						</div>
					</div>
					<div class="kufs-filter-editor is-hidden" data-kufs-filter-editor="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>">
						<label>
							<span><?php esc_html_e( 'Label', 'keyideas-universal-filter-search' ); ?></span>
							<input type="text" name="filter_labels[<?php echo esc_attr( $kufs_row['filter_key'] ); ?>]" value="<?php echo esc_attr( $kufs_row['label'] ); ?>" data-kufs-label-input="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>" />
						</label>
						<label>
							<span><?php esc_html_e( 'UI type', 'keyideas-universal-filter-search' ); ?></span>
							<select name="filter_ui_types[<?php echo esc_attr( $kufs_row['filter_key'] ); ?>]" data-kufs-ui-select="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>">
								<?php foreach ( \KeyideasUniversalFilterSearch\Admin\SetupWizardPage::get_ui_type_options_for_filter( $kufs_row['source_type'], $kufs_row['source_key'], $kufs_row['filter_key'] ) as $kufs_ui_key => $kufs_ui_label ) : ?>
									<option value="<?php echo esc_attr( $kufs_ui_key ); ?>" <?php selected( $kufs_ui_key, $kufs_row['ui_type'] ); ?>><?php echo esc_html( $kufs_ui_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<div class="kufs-range-editor<?php echo in_array( $kufs_row['ui_type'], array( 'range', 'range_nonlinear' ), true ) ? '' : ' is-hidden'; ?>" data-kufs-range-editor="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>">
							<label>
								<span><?php esc_html_e( 'Start value', 'keyideas-universal-filter-search' ); ?></span>
								<input type="number" name="filter_ranges[<?php echo esc_attr( $kufs_row['filter_key'] ); ?>][min]" value="<?php echo esc_attr( $kufs_row['range_min'] ); ?>" data-kufs-range-min="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>" />
							</label>
							<label>
								<span><?php esc_html_e( 'End value', 'keyideas-universal-filter-search' ); ?></span>
								<input type="number" name="filter_ranges[<?php echo esc_attr( $kufs_row['filter_key'] ); ?>][max]" value="<?php echo esc_attr( $kufs_row['range_max'] ); ?>" data-kufs-range-max="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>" />
							</label>
						</div>
						<div class="kufs-curve-strength-field<?php echo 'range_nonlinear' === $kufs_row['ui_type'] ? '' : ' is-hidden'; ?>" data-kufs-curve-strength-field="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>">
							<label>
								<span><?php esc_html_e( 'Curve strength', 'keyideas-universal-filter-search' ); ?></span>
								<input type="number" step="0.1" min="1" max="5" name="filter_curve_strengths[<?php echo esc_attr( $kufs_row['filter_key'] ); ?>]" value="<?php echo esc_attr( $kufs_row['curve_strength'] ); ?>" data-kufs-curve-strength="<?php echo esc_attr( $kufs_row['filter_key'] ); ?>" />
							</label>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<p class="description"><?php esc_html_e( 'Edit changes the saved starter filter definition. Remove excludes the filter from this setup.', 'keyideas-universal-filter-search' ); ?></p>
	</div>

<?php
?>
</div>
