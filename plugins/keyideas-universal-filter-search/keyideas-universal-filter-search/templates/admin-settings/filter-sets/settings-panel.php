<?php
/**
 * Edit Filter Set page: "Filter set settings" tab panel.
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<string, mixed> $filter_set Filter set row, or empty array when creating new.
 *     @type string $default_set_name Fallback name shown when the filter set has none yet.
 *     @type string $apply_button_mode Current apply-button mode ('show'|'instant').
 *     @type string $pagination_mode Current pagination mode ('off'|'plugin'|'infinite').
 *     @type int    $pagination_per_page Current items-per-page value.
 *     @type string $default_placement Placement for filters set to "Use filter set setting" ('sidebar'|'top'|'both').
 *     @type array<int, array<string, mixed>> $category_rows Product category rows (term_id, name, depth, parent, count).
 *     @type array<int, int> $selected_category_ids Term IDs currently assigned to this filter set.
 *     @type bool $show_on_shop Whether this filter set renders on the shop page.
 * }
 */

defined( 'ABSPATH' ) || exit;

$kufs_filter_set = $args['filter_set'];
$kufs_set_settings = ! empty( $kufs_filter_set['settings_json'] ) ? json_decode( $kufs_filter_set['settings_json'], true ) : array();
?>
<div class="kufs-summary-panel kufs-filter-set-meta" id="kufs-filter-set-settings">
	<h3 class="kufs-settings-subheading"><?php esc_html_e( 'Filter set settings', 'keyideas-universal-filter-search' ); ?></h3>
	<?php
?>
	<input type="hidden" name="post_type" value="product" />
	<input type="hidden" name="assignment_type" value="categories" />
	<div class="kufs-filter-set-grid">
		<label class="kufs-field">
			<span><?php esc_html_e( 'Filter set name', 'keyideas-universal-filter-search' ); ?></span>
			<input type="text" name="filter_set_name" value="<?php echo esc_attr( isset( $kufs_filter_set['name'] ) ? $kufs_filter_set['name'] : $args['default_set_name'] ); ?>" required data-kufs-set-name-input />
		</label>
		<label class="kufs-field">
			<span><?php esc_html_e( 'Status', 'keyideas-universal-filter-search' ); ?></span>
			<select name="status">
				<option value="active" <?php selected( 'active', isset( $kufs_filter_set['status'] ) ? $kufs_filter_set['status'] : 'active' ); ?>><?php esc_html_e( 'Active', 'keyideas-universal-filter-search' ); ?></option>
				<option value="inactive" <?php selected( 'inactive', isset( $kufs_filter_set['status'] ) ? $kufs_filter_set['status'] : 'active' ); ?>><?php esc_html_e( 'Inactive', 'keyideas-universal-filter-search' ); ?></option>
			</select>
		</label>
		<label class="kufs-field">
			<span><?php esc_html_e( 'Apply button', 'keyideas-universal-filter-search' ); ?></span>
			<select name="apply_button_mode">
				<option value="show" <?php selected( 'show', $args['apply_button_mode'] ); ?>><?php esc_html_e( 'Show Apply button', 'keyideas-universal-filter-search' ); ?></option>
					<option value="instant" <?php selected( 'instant', $args['apply_button_mode'] ); ?>><?php esc_html_e( 'Apply changes instantly', 'keyideas-universal-filter-search' ); ?></option>
			</select>
		</label>
		<label class="kufs-field">
			<span><?php esc_html_e( 'Pagination', 'keyideas-universal-filter-search' ); ?></span>
			<select name="pagination_mode" data-kufs-pagination-mode>
				<option value="off" <?php selected( 'off', $args['pagination_mode'] ); ?>><?php esc_html_e( 'Off', 'keyideas-universal-filter-search' ); ?></option>
				<option value="plugin" <?php selected( 'plugin', $args['pagination_mode'] ); ?>><?php esc_html_e( 'Normal numerical', 'keyideas-universal-filter-search' ); ?></option>
					<option value="infinite" <?php selected( 'infinite', $args['pagination_mode'] ); ?>><?php esc_html_e( 'Infinite loader', 'keyideas-universal-filter-search' ); ?></option>
			</select>
		</label>
		<label class="kufs-field<?php echo in_array( $args['pagination_mode'], array( 'plugin', 'infinite' ), true ) ? '' : ' is-hidden'; ?>" data-kufs-pagination-per-page-field>
			<span><?php esc_html_e( 'Items per page', 'keyideas-universal-filter-search' ); ?></span>
			<input type="number" name="pagination_per_page" value="<?php echo esc_attr( (string) $args['pagination_per_page'] ); ?>" min="1" max="96" step="1" />
		</label>
		<?php
		// "Filter placement" and "Mobile filter button" share one row; each part shows only when its feature is on.
		$kufs_has_placement_row = false;
?>
		<?php if ( $kufs_has_placement_row ) : ?>
			<div class="kufs-field kufs-field--full kufs-default-placement" data-kufs-default-placement>
				<?php
?>
				<?php
?>
			</div>
		<?php endif; ?>
	</div>
	<div class="kufs-category-assignment is-assignment-active" data-kufs-category-assignment>
		<div class="kufs-field kufs-field--full">
			<label class="kufs-toggle-row"><input type="checkbox" name="assignment_show_on_shop" value="1" <?php checked( ! empty( $args['show_on_shop'] ) ); ?> /><span><?php esc_html_e( 'Show this filter set on the shop page', 'keyideas-universal-filter-search' ); ?></span></label>
			<p class="description"><?php esc_html_e( 'Works without selecting categories. Only one filter set can use the shop page, so saving this turns it off on other filter sets.', 'keyideas-universal-filter-search' ); ?></p>
		</div>
		<div class="kufs-field kufs-field--full">
			<span><?php esc_html_e( 'Product categories', 'keyideas-universal-filter-search' ); ?></span>
			<div class="kufs-multiselect" data-kufs-category-multiselect>
				<div class="kufs-multiselect__control" data-kufs-category-control>
					<ul class="kufs-multiselect__chips" data-kufs-category-chips aria-label="<?php esc_attr_e( 'Selected categories', 'keyideas-universal-filter-search' ); ?>"></ul>
					<button type="button" class="kufs-multiselect__button" data-kufs-category-toggle aria-expanded="false">
						<span data-kufs-category-summary><?php esc_html_e( 'Select categories', 'keyideas-universal-filter-search' ); ?></span>
						<span class="kufs-ui-icon" aria-hidden="true"><svg viewBox="0 0 20 20" focusable="false"><path d="m5 8 5 5 5-5" /></svg></span>
					</button>
				</div>
				<div class="kufs-multiselect__panel is-hidden" data-kufs-category-panel>
					<div class="kufs-multiselect__actions">
						<label class="kufs-checkbox-row kufs-checkbox-row--strong">
							<input type="checkbox" data-kufs-category-select-all />
							<span><?php esc_html_e( 'Select all categories', 'keyideas-universal-filter-search' ); ?></span>
						</label>
						<button type="button" class="button-link" data-kufs-category-clear><?php esc_html_e( 'Clear', 'keyideas-universal-filter-search' ); ?></button>
					</div>
					<div class="kufs-category-tree">
						<?php foreach ( $args['category_rows'] as $kufs_category_row ) : ?>
							<label class="kufs-checkbox-row kufs-category-option" style="--kufs-depth: <?php echo esc_attr( (string) $kufs_category_row['depth'] ); ?>;" data-kufs-depth="<?php echo esc_attr( (string) $kufs_category_row['depth'] ); ?>">
								<input
									type="checkbox"
									name="assignment_category_ids[]"
									value="<?php echo esc_attr( (string) $kufs_category_row['term_id'] ); ?>"
									data-kufs-category-option
									data-kufs-category-parent="<?php echo esc_attr( (string) $kufs_category_row['parent'] ); ?>"
									data-kufs-category-label="<?php echo esc_attr( $kufs_category_row['name'] ); ?>"
									<?php checked( in_array( (int) $kufs_category_row['term_id'], $args['selected_category_ids'], true ) ); ?>
								/>
								<span class="kufs-category-option__name"><?php echo esc_html( $kufs_category_row['name'] ); ?></span>
								<small class="kufs-category-option__count">
									<?php
									printf(
										/* translators: %d: product count. */
										esc_html( _n( '%d product', '%d products', absint( $kufs_category_row['count'] ), 'keyideas-universal-filter-search' ) ),
										absint( $kufs_category_row['count'] )
									);
									?>
								</small>
							</label>
						<?php endforeach; ?>
						<?php if ( empty( $args['category_rows'] ) ) : ?>
							<p class="description"><?php esc_html_e( 'No product categories found yet.', 'keyideas-universal-filter-search' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
			</div>
			<p class="description"><?php esc_html_e( 'Choose the categories this filter set controls. Saving this set will remove selected categories from other filter sets.', 'keyideas-universal-filter-search' ); ?></p>
		</div>
	</div>
</div>
