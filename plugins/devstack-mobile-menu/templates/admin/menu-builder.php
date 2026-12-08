<?php
/**
 * Template: Admin Menu Builder
 *
 * @var array<int, array<string, mixed>> $items      Current menu items.
 * @var bool                             $woo_active Whether WooCommerce is active.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

use DSMobileMenu\Admin\MenuBuilder;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-scoped variables, not globals.

// Sort by order field before display.
usort( $items, static fn( $a, $b ) => ( (int) ( $a['order'] ?? 0 ) ) <=> ( (int) ( $b['order'] ?? 0 ) ) );

$icon_types  = MenuBuilder::get_icon_types();
$url_types   = MenuBuilder::get_url_types();
$animations  = MenuBuilder::get_animations();
$dashicons   = MenuBuilder::get_dashicons();
$badge_opts  = MenuBuilder::get_badge_dynamic_options();
?>
<div class="dsmm-wrap">

	<!-- Header -->
	<div class="dsmm-header">
		<div class="dsmm-header__brand">
			<h1 class="dsmm-header__title"><?php esc_html_e( 'Menu Builder', 'devstack-mobile-menu' ); ?></h1>
			<p class="dsmm-header__subtitle"><?php esc_html_e( 'Drag to reorder. Click an item to expand settings.', 'devstack-mobile-menu' ); ?></p>
		</div>
		<div class="dsmm-header__actions">
			<button type="button" id="dsmm-add-item" class="dsmm-btn dsmm-btn--primary">
				<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
				<?php esc_html_e( 'Add Item', 'devstack-mobile-menu' ); ?>
			</button>
			<button type="button" id="dsmm-save-items" class="dsmm-btn dsmm-btn--success">
				<span class="dashicons dashicons-saved" aria-hidden="true"></span>
				<?php esc_html_e( 'Save Menu', 'devstack-mobile-menu' ); ?>
			</button>
			<span class="dsmm-save-status" aria-live="polite"></span>
		</div>
	</div>

	<div class="dsmm-builder-layout">

		<!-- Item List -->
		<div class="dsmm-card dsmm-builder-list-card">
			<div class="dsmm-card__header">
				<h2><?php esc_html_e( 'Navigation Items', 'devstack-mobile-menu' ); ?></h2>
				<span class="dsmm-item-count">
					<?php
					/* translators: %d: number of items */
					printf( esc_html__( '%d items', 'devstack-mobile-menu' ), count( $items ) );
					?>
				</span>
			</div>
			<div class="dsmm-card__body">
				<ul id="dsmm-item-list" class="dsmm-item-list" aria-label="<?php esc_attr_e( 'Menu items. Drag to reorder.', 'devstack-mobile-menu' ); ?>">
					<?php if ( empty( $items ) ) : ?>
						<li class="dsmm-item-list__empty">
							<span class="dashicons dashicons-menu-alt" aria-hidden="true"></span>
							<p><?php esc_html_e( 'No menu items yet. Click "Add Item" to get started.', 'devstack-mobile-menu' ); ?></p>
						</li>
					<?php else : ?>
						<?php foreach ( $items as $index => $item ) : ?>
							<li
								class="dsmm-item-row <?php echo empty( $item['enabled'] ) ? 'dsmm-item-row--disabled' : ''; ?>"
								data-index="<?php echo esc_attr( (string) $index ); ?>"
								data-id="<?php echo esc_attr( $item['id'] ?? '' ); ?>"
							>
								<div class="dsmm-item-row__handle" aria-label="<?php esc_attr_e( 'Drag to reorder', 'devstack-mobile-menu' ); ?>">
									<svg width="12" height="16" viewBox="0 0 12 16" fill="currentColor" aria-hidden="true"><circle cx="4" cy="3" r="1.5"/><circle cx="8" cy="3" r="1.5"/><circle cx="4" cy="8" r="1.5"/><circle cx="8" cy="8" r="1.5"/><circle cx="4" cy="13" r="1.5"/><circle cx="8" cy="13" r="1.5"/></svg>
								</div>

								<div class="dsmm-item-row__icon-preview dashicons <?php echo esc_attr( 'dashicons' === $item['icon_type'] ? $item['icon'] : 'dashicons-star-filled' ); ?>"></div>

								<div class="dsmm-item-row__info">
									<strong class="dsmm-item-row__label"><?php echo esc_html( $item['label'] ?? __( '(No label)', 'devstack-mobile-menu' ) ); ?></strong>
									<span class="dsmm-item-row__url"><?php echo esc_html( $item['url'] ?? '' ); ?></span>
								</div>

								<div class="dsmm-item-row__controls">
									<label class="dsmm-toggle dsmm-toggle--sm" title="<?php esc_attr_e( 'Enable/disable item', 'devstack-mobile-menu' ); ?>">
										<input type="checkbox" class="dsmm-item-enabled" value="1" <?php checked( ! empty( $item['enabled'] ) ); ?>>
										<span class="dsmm-toggle__slider"></span>
									</label>
									<button type="button" class="dsmm-item-edit dsmm-btn dsmm-btn--ghost dsmm-btn--sm" aria-label="<?php esc_attr_e( 'Edit item', 'devstack-mobile-menu' ); ?>">
										<span class="dashicons dashicons-edit" aria-hidden="true"></span>
									</button>
									<button type="button" class="dsmm-item-delete dsmm-btn dsmm-btn--danger dsmm-btn--sm" aria-label="<?php esc_attr_e( 'Delete item', 'devstack-mobile-menu' ); ?>">
										<span class="dashicons dashicons-trash" aria-hidden="true"></span>
									</button>
								</div>

								<!-- Hidden data store for JS to read/write -->
								<script type="application/json" class="dsmm-item-data"><?php echo wp_json_encode( $item ); ?></script>
							</li>
						<?php endforeach; ?>
					<?php endif; ?>
				</ul>
			</div>
		</div>

		<!-- Item Editor Panel (shown via JS) -->
		<div class="dsmm-card dsmm-item-editor" id="dsmm-item-editor" aria-label="<?php esc_attr_e( 'Item editor', 'devstack-mobile-menu' ); ?>" hidden>
			<div class="dsmm-card__header">
				<h2 id="dsmm-editor-title"><?php esc_html_e( 'Edit Item', 'devstack-mobile-menu' ); ?></h2>
				<button type="button" id="dsmm-editor-close" class="dsmm-btn dsmm-btn--ghost dsmm-btn--sm" aria-label="<?php esc_attr_e( 'Close editor', 'devstack-mobile-menu' ); ?>">
					<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
				</button>
			</div>
			<div class="dsmm-card__body">
				<form id="dsmm-item-form" class="dsmm-form">

					<!-- Tab Nav -->
					<div class="dsmm-tabs" role="tablist">
						<button type="button" class="dsmm-tab dsmm-tab--active" role="tab" data-tab="general" aria-selected="true"><?php esc_html_e( 'General', 'devstack-mobile-menu' ); ?></button>
						<button type="button" class="dsmm-tab" role="tab" data-tab="icon" aria-selected="false"><?php esc_html_e( 'Icon', 'devstack-mobile-menu' ); ?></button>
						<button type="button" class="dsmm-tab" role="tab" data-tab="style" aria-selected="false"><?php esc_html_e( 'Style', 'devstack-mobile-menu' ); ?></button>
						<button type="button" class="dsmm-tab" role="tab" data-tab="badge" aria-selected="false"><?php esc_html_e( 'Badge', 'devstack-mobile-menu' ); ?></button>
					</div>

					<!-- Tab: General -->
					<div class="dsmm-tab-panel dsmm-tab-panel--active" data-panel="general">
						<div class="dsmm-field">
							<label for="dsmm-item-label"><?php esc_html_e( 'Label', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-item-label" name="label" class="widefat" maxlength="40" placeholder="<?php esc_attr_e( 'e.g. Home', 'devstack-mobile-menu' ); ?>">
						</div>

						<div class="dsmm-field">
							<label for="dsmm-item-url-type"><?php esc_html_e( 'URL Type', 'devstack-mobile-menu' ); ?></label>
							<select id="dsmm-item-url-type" name="url_type" class="widefat">
								<?php foreach ( $url_types as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="dsmm-field" id="dsmm-url-field">
							<label for="dsmm-item-url"><?php esc_html_e( 'Manual URL (Overrides URL Type)', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-item-url" name="url" class="widefat" placeholder="https://example.com">
							<p class="dsmm-help"><?php esc_html_e( 'Leave empty to automatically use the link from the selected URL Type.', 'devstack-mobile-menu' ); ?></p>
						</div>

						<div class="dsmm-field-row">
							<div class="dsmm-field">
								<label for="dsmm-item-target"><?php esc_html_e( 'Open In', 'devstack-mobile-menu' ); ?></label>
								<select id="dsmm-item-target" name="target" class="widefat">
									<option value="_self"><?php esc_html_e( 'Same tab', 'devstack-mobile-menu' ); ?></option>
									<option value="_blank"><?php esc_html_e( 'New tab', 'devstack-mobile-menu' ); ?></option>
								</select>
							</div>
							<div class="dsmm-field">
								<label for="dsmm-item-animation"><?php esc_html_e( 'Animation', 'devstack-mobile-menu' ); ?></label>
								<select id="dsmm-item-animation" name="animation" class="widefat">
									<?php foreach ( $animations as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
						</div>

						<div class="dsmm-field">
							<label for="dsmm-item-tooltip"><?php esc_html_e( 'Tooltip Text', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-item-tooltip" name="tooltip" class="widefat" maxlength="80">
						</div>

						<div class="dsmm-field">
							<label for="dsmm-item-css-class"><?php esc_html_e( 'Custom CSS Class', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-item-css-class" name="css_class" class="widefat">
						</div>

						<div class="dsmm-toggle-row">
							<label class="dsmm-toggle">
								<input type="checkbox" name="hide_label" id="dsmm-item-hide-label" value="1">
								<span class="dsmm-toggle__slider"></span>
							</label>
							<div>
								<strong><?php esc_html_e( 'Hide Label', 'devstack-mobile-menu' ); ?></strong>
								<p class="dsmm-help"><?php esc_html_e( 'Keep the label for screen readers but hide it visually.', 'devstack-mobile-menu' ); ?></p>
							</div>
						</div>
					</div>

					<!-- Tab: Icon -->
					<div class="dsmm-tab-panel" data-panel="icon">
						<div class="dsmm-field">
							<label for="dsmm-item-icon-type"><?php esc_html_e( 'Icon Type', 'devstack-mobile-menu' ); ?></label>
							<select id="dsmm-item-icon-type" name="icon_type" class="widefat">
								<?php foreach ( $icon_types as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>

						<!-- Dashicons picker -->
						<div id="dsmm-dashicons-picker" class="dsmm-icon-picker">
							<label><?php esc_html_e( 'Pick a Dashicon', 'devstack-mobile-menu' ); ?></label>
							<input type="hidden" name="icon" id="dsmm-item-icon">
							<div class="dsmm-icon-grid">
								<?php foreach ( $dashicons as $class => $name ) : ?>
									<button type="button"
										class="dsmm-icon-btn dashicons <?php echo esc_attr( $class ); ?>"
										data-icon="<?php echo esc_attr( $class ); ?>"
										title="<?php echo esc_attr( $name ); ?>"
										aria-label="<?php echo esc_attr( $name ); ?>">
									</button>
								<?php endforeach; ?>
							</div>
						</div>

						<!-- Font Awesome class input -->
						<div id="dsmm-fa-picker" class="dsmm-fa-picker" style="display:none;">
							<label for="dsmm-item-fa-class"><?php esc_html_e( 'Font Awesome Class', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-item-fa-class" name="icon" class="widefat" placeholder="fas fa-home">
							<p class="dsmm-help"><?php esc_html_e( 'Enter the full Font Awesome class, e.g. "fas fa-home".', 'devstack-mobile-menu' ); ?></p>
						</div>

						<!-- Custom SVG -->
						<div id="dsmm-svg-picker" style="display:none;">
							<label for="dsmm-item-custom-svg"><?php esc_html_e( 'SVG Markup', 'devstack-mobile-menu' ); ?></label>
							<textarea id="dsmm-item-custom-svg" name="custom_svg" class="widefat" rows="5" placeholder="<svg>...</svg>"></textarea>
							<p class="dsmm-help"><?php esc_html_e( 'Paste your inline SVG. It will be sanitized on save.', 'devstack-mobile-menu' ); ?></p>
						</div>

						<div class="dsmm-field">
							<label for="dsmm-item-icon-size"><?php esc_html_e( 'Icon Size (px)', 'devstack-mobile-menu' ); ?></label>
							<input type="number" id="dsmm-item-icon-size" name="icon_size" class="small-text" min="12" max="64" value="24">
						</div>
					</div>

					<!-- Tab: Style -->
					<div class="dsmm-tab-panel" data-panel="style">
						<div class="dsmm-field-row">
							<div class="dsmm-field">
								<label for="dsmm-item-font-size"><?php esc_html_e( 'Font Size (px)', 'devstack-mobile-menu' ); ?></label>
								<input type="number" id="dsmm-item-font-size" name="font_size" class="small-text" min="8" max="24" value="11">
							</div>
							<div class="dsmm-field">
								<label for="dsmm-item-padding"><?php esc_html_e( 'Padding', 'devstack-mobile-menu' ); ?></label>
								<input type="text" id="dsmm-item-padding" name="padding" class="widefat" placeholder="8px 4px">
							</div>
						</div>
						<div class="dsmm-field-row">
							<div class="dsmm-field">
								<label for="dsmm-item-border-radius"><?php esc_html_e( 'Border Radius', 'devstack-mobile-menu' ); ?></label>
								<input type="text" id="dsmm-item-border-radius" name="border_radius" class="widefat" placeholder="8px">
							</div>
							<div class="dsmm-field">
								<label for="dsmm-item-shadow"><?php esc_html_e( 'Box Shadow', 'devstack-mobile-menu' ); ?></label>
								<input type="text" id="dsmm-item-shadow" name="shadow" class="widefat" placeholder="0 2px 8px rgba(0,0,0,0.1)">
							</div>
						</div>
					</div>

					<!-- Tab: Badge -->
					<div class="dsmm-tab-panel" data-panel="badge">
						<div class="dsmm-field">
							<label for="dsmm-item-badge"><?php esc_html_e( 'Static Badge Text', 'devstack-mobile-menu' ); ?></label>
							<input type="text" id="dsmm-item-badge" name="badge" class="widefat" maxlength="10" placeholder="<?php esc_attr_e( 'e.g. NEW', 'devstack-mobile-menu' ); ?>">
							<p class="dsmm-help"><?php esc_html_e( 'Fixed badge label. Leave empty for dynamic badge.', 'devstack-mobile-menu' ); ?></p>
						</div>
						<div class="dsmm-field">
							<label for="dsmm-item-badge-dynamic"><?php esc_html_e( 'Dynamic Badge Source', 'devstack-mobile-menu' ); ?></label>
							<select id="dsmm-item-badge-dynamic" name="badge_dynamic" class="widefat">
								<?php foreach ( $badge_opts as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
					</div>

					<div class="dsmm-form__actions">
						<button type="button" id="dsmm-item-apply" class="dsmm-btn dsmm-btn--primary">
							<?php esc_html_e( 'Apply Changes', 'devstack-mobile-menu' ); ?>
						</button>
					</div>
				</form>
			</div>
		</div><!-- .dsmm-item-editor -->

	</div><!-- .dsmm-builder-layout -->

</div><!-- .dsmm-wrap -->

