<?php
/**
 * Edit Filter Set page: "Filters in this set" tab panel (filter cards, Filter Preview, Suggestions).
 *
 * @package KeyideasUniversalFilterSearch
 *
 * @var array<string, mixed> $args {
 *     @type array<string, array<string, mixed>> $preset_rows Preset filter rows, keyed by item key.
 *     @type array<string, array<string, mixed>> $custom_rows Custom filter rows, keyed by item key.
 *     @type array<string, array<string, mixed>> $item_rows All filter rows (preset + custom), keyed by item key.
 *     @type array<string, array<string, mixed>> $suggestion_rows Industry-suggested preset rows, keyed by item key.
 *     @type array<string, string> $card_content_by_item_key Pre-rendered, already-escaped filter-editor field markup, keyed by item key.
 *     @type array<string, string> $preview_control_by_item_key Pre-rendered, already-escaped preview control markup, keyed by item key.
 *     @type array<string, array<string, mixed>> $industries Industry definitions, keyed by industry key.
 *     @type string $selected_industry Currently selected industry key.
 *     @type int    $enabled_count Number of currently enabled filters.
 *     @type array<int, array<string, mixed>> $source_rows Available WooCommerce source rows.
 * }
 */

defined('ABSPATH') || exit;
?>
<div class="kufs-filter-workspace kufs-filter-workspace--builder">
	<section class="kufs-summary-panel kufs-filter-config">
		<div class="kufs-section-title-row">
			<div>
				<h3 class="kufs-settings-subheading"><?php esc_html_e('Filters in this set', 'keyideas-universal-filter-search'); ?></h3>
				<p class="description"><?php esc_html_e('Edit active preset filters here. Use Add filter for custom product attributes or terms.', 'keyideas-universal-filter-search'); ?></p>
			</div>
			<div class="kufs-button-row">
				<button type="button" class="kufs-btn-primary" data-kufs-open-add-filter>
					<span class="kufs-ui-icon" aria-hidden="true"><svg viewBox="0 0 20 20" focusable="false"><path d="M10 3.5v13M3.5 10h13" /></svg></span>
					<?php esc_html_e('Add filter', 'keyideas-universal-filter-search'); ?>
				</button>
				<?php  ?>
					<button type="button" class="kufs-btn-secondary" data-kufs-open-suggestions>
						<span class="kufs-ui-icon" aria-hidden="true"><svg viewBox="0 0 20 20" focusable="false"><path d="M10 2.75 11.55 7l4.2 1.55-4.2 1.55L10 14.25 8.45 10.1l-4.2-1.55L8.45 7 10 2.75Z" /><path d="M15.5 12.5 16.2 14.3l1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7.7-1.8Z" /></svg></span>
						<?php esc_html_e('Suggestions', 'keyideas-universal-filter-search'); ?>
					</button>
				<?php  ?>
			</div>
		</div>

		<div class="kufs-preview-panels kufs-filter-set-panels kufs-filter-card-grid" data-kufs-sortable-filters>
			<?php foreach ($args['preset_rows'] as $kufs_item_key => $kufs_row) : ?>
				<div class="kufs-filter-preview-panel<?php echo empty($kufs_row['enabled']) ? ' is-not-generated' : ''; ?><?php echo isset($kufs_row['active']) && ! $kufs_row['active'] ? ' is-inactive' : ''; ?>" data-kufs-sortable-card data-kufs-set-filter="<?php echo esc_attr($kufs_item_key); ?>" data-kufs-preview-filter="<?php echo esc_attr($kufs_item_key); ?>" data-kufs-preview-terms="<?php echo esc_attr(wp_json_encode($kufs_row['preview_terms'])); ?>">
					<div class="kufs-filter-preview-panel__head">
						<div class="kufs-card-controls">
							<button type="button" class="kufs-card-control kufs-drag-handle" data-kufs-drag-handle aria-label="<?php esc_attr_e('Drag to reorder filter', 'keyideas-universal-filter-search'); ?>">
								<span class="kufs-ui-icon" aria-hidden="true"><svg viewBox="0 0 20 20" focusable="false"><path d="M7 5h.01M13 5h.01M7 10h.01M13 10h.01M7 15h.01M13 15h.01" /></svg></span>
							</button>
						</div>
						<div>
							<strong data-kufs-preview-title><?php echo esc_html($kufs_row['label']); ?></strong>
							<small><code data-kufs-source-summary><?php echo esc_html($kufs_row['source_key']); ?></code> · <span data-kufs-ui-label><?php echo esc_html($kufs_row['ui_type_label']); ?></span></small>
						</div>
						<div class="kufs-button-row kufs-card-actions">
							<button type="button" class="kufs-btn-secondary" data-kufs-edit-filter="<?php echo esc_attr($kufs_item_key); ?>"><?php esc_html_e('Edit', 'keyideas-universal-filter-search'); ?></button>
							<button type="button" class="kufs-btn-secondary" data-kufs-remove-filter="<?php echo esc_attr($kufs_item_key); ?>"><?php esc_html_e('Remove', 'keyideas-universal-filter-search'); ?></button>
							<?php $kufs_is_active = ! isset($kufs_row['active']) || $kufs_row['active']; ?>
							<button
								type="button"
								class="kufs-status-switch<?php echo $kufs_is_active ? ' is-active' : ''; ?>"
								role="switch"
								aria-checked="<?php echo $kufs_is_active ? 'true' : 'false'; ?>"
								aria-label="<?php esc_attr_e('Show this filter on the storefront', 'keyideas-universal-filter-search'); ?>"
								data-kufs-filter-active-switch="<?php echo esc_attr($kufs_item_key); ?>"
							>
								<span class="kufs-status-switch__track" aria-hidden="true"><span></span></span>
								<span class="kufs-status-switch__label" data-kufs-filter-active-label><?php echo $kufs_is_active ? esc_html__('On', 'keyideas-universal-filter-search') : esc_html__('Off', 'keyideas-universal-filter-search'); ?></span>
							</button>
							<input type="hidden" name="items[<?php echo esc_attr($kufs_item_key); ?>][active]" value="<?php echo $kufs_is_active ? '1' : '0'; ?>" data-kufs-filter-active-input="<?php echo esc_attr($kufs_item_key); ?>" />
						</div>
					</div>
					<div class="kufs-filter-preview-panel__content" data-kufs-card-content>
						<div class="kufs-filter-preview-panel__settings is-hidden" data-kufs-filter-editor="<?php echo esc_attr($kufs_item_key); ?>">
							<?php echo $args['card_content_by_item_key'][ $kufs_item_key ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by FilterSetsPage::render_filter_editor_fields(), which escapes every value. ?>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
			<?php foreach ($args['custom_rows'] as $kufs_item_key => $kufs_row) : ?>
				<div class="kufs-filter-preview-panel kufs-custom-filter-card<?php echo empty($kufs_row['enabled']) ? ' is-not-generated' : ''; ?><?php echo isset($kufs_row['active']) && ! $kufs_row['active'] ? ' is-inactive' : ''; ?>" data-kufs-sortable-card data-kufs-set-filter="<?php echo esc_attr($kufs_item_key); ?>" data-kufs-preview-filter="<?php echo esc_attr($kufs_item_key); ?>" data-kufs-preview-terms="<?php echo esc_attr(wp_json_encode($kufs_row['preview_terms'])); ?>">
					<div class="kufs-filter-preview-panel__head">
						<div class="kufs-card-controls">
							<button type="button" class="kufs-card-control kufs-drag-handle" data-kufs-drag-handle aria-label="<?php esc_attr_e('Drag to reorder filter', 'keyideas-universal-filter-search'); ?>">
								<span class="kufs-ui-icon" aria-hidden="true"><svg viewBox="0 0 20 20" focusable="false"><path d="M7 5h.01M13 5h.01M7 10h.01M13 10h.01M7 15h.01M13 15h.01" /></svg></span>
							</button>
						</div>
						<div>
							<strong data-kufs-preview-title><?php echo esc_html($kufs_row['label']); ?></strong>
							<small><code data-kufs-source-summary><?php echo esc_html($kufs_row['source_key']); ?></code> · <span data-kufs-ui-label><?php echo esc_html($kufs_row['ui_type_label']); ?></span></small>
						</div>
						<div class="kufs-button-row kufs-card-actions">
							<button type="button" class="kufs-btn-secondary" data-kufs-edit-filter="<?php echo esc_attr($kufs_item_key); ?>"><?php esc_html_e('Edit', 'keyideas-universal-filter-search'); ?></button>
							<button type="button" class="kufs-btn-secondary" data-kufs-remove-filter="<?php echo esc_attr($kufs_item_key); ?>"><?php esc_html_e('Remove', 'keyideas-universal-filter-search'); ?></button>
							<?php $kufs_is_active = ! isset($kufs_row['active']) || $kufs_row['active']; ?>
							<button
								type="button"
								class="kufs-status-switch<?php echo $kufs_is_active ? ' is-active' : ''; ?>"
								role="switch"
								aria-checked="<?php echo $kufs_is_active ? 'true' : 'false'; ?>"
								aria-label="<?php esc_attr_e('Show this filter on the storefront', 'keyideas-universal-filter-search'); ?>"
								data-kufs-filter-active-switch="<?php echo esc_attr($kufs_item_key); ?>"
							>
								<span class="kufs-status-switch__track" aria-hidden="true"><span></span></span>
								<span class="kufs-status-switch__label" data-kufs-filter-active-label><?php echo $kufs_is_active ? esc_html__('On', 'keyideas-universal-filter-search') : esc_html__('Off', 'keyideas-universal-filter-search'); ?></span>
							</button>
							<input type="hidden" name="items[<?php echo esc_attr($kufs_item_key); ?>][active]" value="<?php echo $kufs_is_active ? '1' : '0'; ?>" data-kufs-filter-active-input="<?php echo esc_attr($kufs_item_key); ?>" />
						</div>
					</div>
					<div class="kufs-filter-preview-panel__content" data-kufs-card-content>
						<div class="kufs-filter-preview-panel__settings is-hidden" data-kufs-filter-editor="<?php echo esc_attr($kufs_item_key); ?>">
							<?php echo $args['card_content_by_item_key'][ $kufs_item_key ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by FilterSetsPage::render_filter_editor_fields(), which escapes every value. ?>
						</div>
					</div>   
				</div>
			<?php endforeach; ?>
		</div>
	</section>

	<?php
    $kufs_preview_rows = array();
foreach ($args['item_rows'] as $kufs_item_key => $kufs_row) {
    $kufs_preview_rows[] = array(
        'key'             => $kufs_item_key,
        'label'           => $kufs_row['label'],
        'hidden'          => empty($kufs_row['enabled']) || (isset($kufs_row['active']) && ! $kufs_row['active']),
        'preview_terms'   => $kufs_row['preview_terms'],
        'label_icon_set'  => ! empty($kufs_row['icon_set']) ? $kufs_row['icon_set'] : \kufs_get_default_icon_set_for_filter($kufs_item_key),
        'label_icon_name' => \kufs_get_default_label_icon_for_filter($kufs_item_key),
        'control_html'    => $args['preview_control_by_item_key'][ $kufs_item_key ],
    );
}
kufs_render_admin_template(
    'admin-settings/shared/filter-preview-panel',
    array(
        'wrapper_tag'     => 'aside',
        'wrapper_class'   => 'kufs-filter-live-preview kufs-filter-live-preview--filters',
        'show_label_icon' => true,
        'description'     => __('Preview follows the active filter order and updates as filters are edited.', 'keyideas-universal-filter-search'),
        'rows'            => $kufs_preview_rows,
    )
);
?>

	<?php  ?>
	<div class="kufs-sidebar-scrim is-hidden" data-kufs-suggestions-scrim data-kufs-close-suggestions></div>
	<aside class="kufs-summary-panel kufs-filter-library kufs-suggestions-sidebar is-hidden" data-kufs-suggestions-sidebar aria-hidden="true">
		<div class="kufs-suggestions-sidebar__head">
			<div>
				<h3><?php echo esc_html($args['industries'][ $args['selected_industry'] ]['label']); ?> <?php esc_html_e('suggestions', 'keyideas-universal-filter-search'); ?> <span class="kufs-badge kufs-badge--info"><?php esc_html_e('Industry preset', 'keyideas-universal-filter-search'); ?></span></h3>
				<p class="description"><?php esc_html_e('Add recommended WooCommerce filters. Added items appear in the editor.', 'keyideas-universal-filter-search'); ?></p>
			</div>
			<button type="button" class="kufs-modal__close" data-kufs-close-suggestions aria-label="<?php esc_attr_e('Close suggestions sidebar', 'keyideas-universal-filter-search'); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		</div>
		<dl class="kufs-definition-list kufs-definition-list--compact">
			<dt><?php esc_html_e('Included', 'keyideas-universal-filter-search'); ?></dt><dd data-kufs-set-count><?php echo esc_html((string) $args['enabled_count']); ?></dd>
			<dt><?php esc_html_e('Suggested filters', 'keyideas-universal-filter-search'); ?></dt><dd><?php echo esc_html((string) count($args['suggestion_rows'])); ?></dd>
			<dt><?php esc_html_e('Woo sources', 'keyideas-universal-filter-search'); ?></dt><dd><?php echo esc_html((string) count($args['source_rows'])); ?></dd>
		</dl>
		<div class="kufs-chip-list">
			<?php foreach ($args['item_rows'] as $kufs_item_key => $kufs_row) : ?>
				<span class="<?php echo empty($kufs_row['enabled']) ? 'is-hidden' : ''; ?>" data-kufs-summary-chip="<?php echo esc_attr($kufs_item_key); ?>"><?php echo esc_html($kufs_row['label']); ?></span>
			<?php endforeach; ?>
		</div>
		<div class="kufs-add-filter-list kufs-filter-library__list">
			<?php foreach ($args['suggestion_rows'] as $kufs_item_key => $kufs_row) : ?>
				<label class="kufs-filter-library__item<?php echo ! empty($kufs_row['enabled']) ? ' is-active' : ''; ?>" data-kufs-library-item="<?php echo esc_attr($kufs_item_key); ?>">
					<input type="checkbox" name="items[<?php echo esc_attr($kufs_item_key); ?>][enabled]" value="1" <?php checked(! empty($kufs_row['enabled'])); ?> data-kufs-set-filter-toggle="<?php echo esc_attr($kufs_item_key); ?>" />
					<span class="kufs-library-copy">
						<strong data-kufs-library-label><?php echo esc_html($kufs_row['label']); ?></strong>
						<small><code data-kufs-library-source><?php echo esc_html($kufs_row['source_key']); ?></code> · <span data-kufs-library-ui><?php echo esc_html($kufs_row['ui_type_label']); ?></span></small>
					</span>
					<span class="kufs-suggestion-action" data-kufs-suggestion-action-label="<?php echo esc_attr($kufs_item_key); ?>"><?php echo ! empty($kufs_row['enabled']) ? esc_html__('Added', 'keyideas-universal-filter-search') : esc_html__('Add', 'keyideas-universal-filter-search'); ?></span>
				</label>
			<?php endforeach; ?>
		</div>
	</aside>
	<?php  ?>
</div>