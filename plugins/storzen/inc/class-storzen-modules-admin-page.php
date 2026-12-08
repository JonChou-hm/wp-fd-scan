<?php

/**
 * Storzen — Modules Admin Page
 *
 * Renders the toggle-card module management UI, similar to StoreBuild.
 * Called from admin_menu hook. Enqueues its own lightweight CSS + JS.
 *
 * @package storzen
 * @since   1.1.0
 */

if (! defined('ABSPATH')) {
	exit;
}

if (! class_exists('Storzen_Modules_Admin_Page')) {

	class Storzen_Modules_Admin_Page
	{

		/** Admin page slug */
		const SLUG = 'storzen-modules';

		public static function init()
		{
			// Priority 11: Panel::_wp_menus() runs at priority 10, so Modules
			// submenu is added right after Cart, placing it last in the top nav.
			add_action('admin_menu', array(__CLASS__, 'register_page'), 11);
			add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
		}

		public static function register_page()
		{
			add_submenu_page(
				'storzen',                                       // Parent: Storzen main menu.
				__('Modules', 'storzen'),                     // Page title.
				__('Modules', 'storzen'),                     // Menu label shown in top nav.
				'manage_options',
				self::SLUG,
				array(__CLASS__, 'render')
			);
		}

		public static function enqueue_assets($hook)
		{
			if (strpos($hook, self::SLUG) === false) {
				return;
			}
			// sz-admin CSS/JS is already enqueued by Panel::_assets() because the hook
			// string 'storzen-modules' contains the panel slug 'storzen'.
			// We only need to add our modules-specific CSS/JS.
			wp_enqueue_style('storzen-admin-modules', STORZEN_CSS . '/admin-modules.css', array(), STORZEN_VERSION);
			wp_enqueue_script('storzen-admin-modules', STORZEN_JS . '/admin-modules.js', array(), STORZEN_VERSION, true);
			wp_localize_script(
				'storzen-admin-modules',
				'storzenModules',
				array(
					'nonce'   => wp_create_nonce('storzen_modules_nonce'),
					'ajaxUrl' => admin_url('admin-ajax.php'),
					'i18n'    => array(
						'saving' => __('Saving…', 'storzen'),
						'save'   => __('Save Settings', 'storzen'),
						'saveCh' => __('Save Changes', 'storzen'),
						'saved'  => __('✓ Settings saved!', 'storzen'),
						'errSave' => __('✗ Error saving.', 'storzen'),
						'errNet' => __('✗ Network error.', 'storzen'),
					),
				)
			);
		}

		/**
		 * Render the full modules page HTML.
		 */
		/**
		 * Build the top nav HTML matching Renderer::header() for all panel menus.
		 * Modules tab itself is rendered inline in render() as active.
		 *
		 * @return string Escaped HTML string.
		 */
		public static function get_panel_nav_html()
		{
			// Retrieve the panel instance via a stored reference or rebuild from global.
			global $storzen_panel_instance; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
			if (! isset($storzen_panel_instance) || ! ($storzen_panel_instance instanceof Storzen\Panel)) {
				return '';
			}
			$current_page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$html         = '';
			foreach ($storzen_panel_instance->get_menus() as $menu) {
				$url    = admin_url('admin.php?page=' . $menu->get_page_slug());
				$active = ($current_page === $menu->get_page_slug());
				$cls    = 'sz-header__tab' . ($active ? ' sz-header__tab--active' : '');
				$html  .= '<a href="' . esc_url($url) . '" class="' . esc_attr($cls) . '">';
				if ($menu->get_icon()) {
					$html .= '<span class="sz-header__tab-icon">' . esc_html($menu->get_icon()) . '</span>';
				}
				$html .= esc_html($menu->get_title());
				$html .= '</a>';
			}

			// Modules tab.
			$active = ('storzen-modules' === $current_page);
			$html  .= '<a href="' . esc_url(admin_url('admin.php?page=storzen-modules')) . '" class="sz-header__tab' . ($active ? ' sz-header__tab--active' : '') . '">'
				. '<span class="sz-header__tab-icon">&#9889;</span>'
				. esc_html__('Modules', 'storzen')
				. '</a>';

			// Import Templates tab — only if the page is registered.
			if (class_exists('Storzen_Elementor_Template_Import') || get_option('storzen_import_active')) {
				$active = ('storzen-import' === $current_page);
				$html  .= '<a href="' . esc_url(admin_url('admin.php?page=storzen-import-templates')) . '" class="sz-header__tab' . ($active ? ' sz-header__tab--active' : '') . '">'
					. '<span class="sz-header__tab-icon">📥</span>'
					. esc_html__('Import Templates', 'storzen')
					. '</a>';
			}

			return $html;
		}

		public static function render()
		{
			if (! current_user_can('manage_options')) {
				return;
			}

			$modules   = Storzen_Modules::instance();
			$defs      = Storzen_Modules::get_module_definitions();
			$saved     = $modules->get_saved_states();

			// ── Build the same panel nav that Renderer::header() outputs ──────────────
			// We re-read the Panel menus so the top nav is identical on this page.
			$panel_nav_html = self::get_panel_nav_html();
		?>
			<div class="wrap sz-wrap">

				<div class="sz-banner" id="pkBanner">
					<span><?php esc_html_e('✦ Storzen Pro adds extra widgets, modules and priority support.', 'storzen'); ?></span>
					<a href="https://webtend.net/storzen" class="sz-banner__btn" target="_blank" rel="noopener"><?php esc_html_e('Go Pro →', 'storzen'); ?></a>
					<button type="button" class="sz-banner__close" onclick="this.closest('.sz-banner').style.display='none'" aria-label="<?php esc_attr_e('Dismiss', 'storzen'); ?>">&#x2715;</button>
				</div>

				<!-- Panel top nav -->
				<div class="sz-header">
					<div class="sz-header__brand"><span class="sz-header__dot"></span><?php echo esc_html__('Storzen', 'storzen'); ?></div>
					<nav class="sz-header__nav">
						<?php echo $panel_nav_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside get_panel_nav_html() 
						?>
					</nav>
				</div>

				<div class="sz-body">
					<div class="storzen-modules-wrap">

						<?php
						if (class_exists('Storzen_Setup_Health')) {
							Storzen_Setup_Health::render_card();
						}
						?>

						<!-- Top bar -->
						<div class="sz-mod-topbar">
							<div>
								<h3><?php esc_html_e('Disable / Enable Modules', 'storzen'); ?></h3>
								<p><?php esc_html_e('You can enable or disable all options by one click.', 'storzen'); ?></p>
							</div>
							<button class="sz-mod-save-btn" id="szModSaveBtn" onclick="szSaveModules()">
								<?php esc_html_e('Save Settings', 'storzen'); ?>
							</button>
						</div>

						<!-- Modules section -->
						<div class="sz-mod-section">
							<div class="sz-mod-section-title">
								<?php esc_html_e('WooCommerce Modules', 'storzen'); ?>
							</div>
							<div class="sz-mod-grid">
								<?php foreach ($defs as $key => $def) : ?>
									<?php self::render_card($key, $def, $modules, $saved); ?>
								<?php endforeach; ?>
							</div>
						</div>

					</div>

				</div><!-- /.storzen-modules-wrap -->
			</div><!-- /.sz-body -->
			</div><!-- /.sz-wrap -->

			<?php
			// Render one tabbed settings modal per module that has settings.
			// Output them outside the main wrap so z-index / overflow can't trap them.
			foreach ($defs as $mod_key => $mod_def) {
				$has_sets = ! empty($mod_def['has_settings']) && ! empty($mod_def['settings']);
				if (! $has_sets) {
					continue;
				}
				self::render_settings_modal($mod_key, $mod_def, $saved);
			}
			?>

			<div id="sz-mod-toast"></div>

		<?php
		}

		/**
		 * Render a single module card.
		 *
		 * @param string          $key        Module key
		 * @param array           $def        Module definition
		 * @param Storzen_Modules $modules    Module manager instance
		 * @param array           $saved      Saved options
		 */
		private static function render_card($key, $def, $modules, $saved)
		{
			$is_enabled  = $modules->is_enabled($key);
			$has_settings = ! empty($def['has_settings']) && ! empty($def['settings']);

			$card_classes = 'sz-mod-card';
			if ($is_enabled)  $card_classes .= ' sz-is-active';
		?>
			<div class="<?php echo esc_attr($card_classes); ?>" id="sz-card-<?php echo esc_attr($key); ?>">

				<div class="sz-mod-card-top">
					<span class="sz-mod-card-title">
						<?php echo esc_html($def['label']); ?>
						<span class="sz-info-icon" title="<?php echo esc_attr($def['description']); ?>" aria-label="<?php echo esc_attr($def['description']); ?>">i</span>
					</span>

					<div class="sz-mod-card-actions">
						<?php if ($has_settings) : ?>
							<button
								type="button"
								class="sz-gear-btn"
								data-sz-open-modal="<?php echo esc_attr($key); ?>"
								aria-label="<?php
											/* translators: %s: module name */
											echo esc_attr(sprintf(__('Open %s settings', 'storzen'), $def['label'])); ?>"
								aria-haspopup="dialog">
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
									<circle cx="12" cy="12" r="3" />
									<path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" />
								</svg>
							</button>
						<?php endif; ?>

						<label class="sz-toggle" aria-label="<?php
																/* translators: %s: module name */
																echo esc_attr(sprintf(__('Enable %s', 'storzen'), $def['label'])); ?>">
							<input
								type="checkbox"
								class="sz-mod-toggle-input"
								id="sz-mod-<?php echo esc_attr($key); ?>"
								data-module="<?php echo esc_attr($key); ?>"
								<?php checked($is_enabled); ?>
								onchange="szCardToggle('<?php echo esc_attr($key); ?>', this)">
							<span class="sz-toggle-track"></span>
						</label>
					</div>
				</div>

			</div>
		<?php
		}

		/**
		 * Render the tabbed settings modal for a single module.
		 *
		 * Outputs one hidden modal per module. The modal contains all the
		 * settings fields with the same data-module-key / data-module-key2
		 * attributes used by the global Save flow — so saving from inside
		 * the modal goes through the same szSaveModules() AJAX call.
		 *
		 * @param string $key   Module key
		 * @param array  $def   Module definition
		 * @param array  $saved Saved options array
		 */
		private static function render_settings_modal($key, $def, $saved)
		{
			// Normalize tab definitions: 'tab_key' => 'Label' (a rich array with a 'label' key is also accepted).
			// After this loop, $normalized_tabs[$key] = array( 'label' => string ).
			$raw_tabs = isset($def['tabs']) && is_array($def['tabs']) && ! empty($def['tabs'])
				? $def['tabs']
				: array('settings' => __('Settings', 'storzen'));

			$normalized_tabs = array();
			foreach ($raw_tabs as $tab_key => $tab_value) {
				if (is_array($tab_value)) {
					$normalized_tabs[$tab_key] = array(
						'label' => isset($tab_value['label']) ? (string) $tab_value['label'] : (string) $tab_key,
					);
				} else {
					$normalized_tabs[$tab_key] = array(
						'label' => (string) $tab_value,
					);
				}
			}

			$grouped = array();
			foreach ($normalized_tabs as $tab_key => $_meta) {
				$grouped[$tab_key] = array();
			}

			$first_tab_key = key($normalized_tabs);

			foreach ($def['settings'] as $setting_key => $field) {
				$assigned = isset($field['tab']) && isset($grouped[$field['tab']])
					? $field['tab']
					: $first_tab_key;
				$grouped[$assigned][$setting_key] = $field;
			}

			// Drop empty tabs (declared but no fields use them).
			$grouped = array_filter($grouped, function ($fields) {
				return ! empty($fields);
			});
			if (empty($grouped)) {
				return;
			}

			$tab_keys      = array_keys($grouped);
			$show_tab_strip = count($tab_keys) > 1;
		?>
			<div
				class="sz-mod-modal"
				id="sz-modal-<?php echo esc_attr($key); ?>"
				role="dialog"
				aria-modal="true"
				aria-labelledby="sz-modal-title-<?php echo esc_attr($key); ?>"
				aria-hidden="true">
				<div class="sz-mod-modal__backdrop" data-sz-modal-close="1"></div>
				<div class="sz-mod-modal__dialog" role="document">

					<header class="sz-mod-modal__header">
						<div>
							<h3 id="sz-modal-title-<?php echo esc_attr($key); ?>">
								<?php echo esc_html($def['label']); ?>
							</h3>
							<?php if (! empty($def['description'])) : ?>
								<p><?php echo esc_html($def['description']); ?></p>
							<?php endif; ?>
						</div>
						<button
							type="button"
							class="sz-mod-modal__close"
							data-sz-modal-close="1"
							aria-label="<?php esc_attr_e('Close settings', 'storzen'); ?>">&times;</button>
					</header>

					<?php if ($show_tab_strip) : ?>
						<div class="sz-mod-modal__tabs" role="tablist">
							<?php foreach ($tab_keys as $idx => $tab_key) :
								$tab_meta = $normalized_tabs[$tab_key];
								$tab_classes = 'sz-mod-modal__tab';
								if (0 === $idx) {
									$tab_classes .= ' sz-is-active';
								}
							?>
								<button
									type="button"
									role="tab"
									class="<?php echo esc_attr($tab_classes); ?>"
									data-sz-tab="<?php echo esc_attr($tab_key); ?>"
									data-sz-tab-module="<?php echo esc_attr($key); ?>"
									aria-selected="<?php echo 0 === $idx ? 'true' : 'false'; ?>"
									aria-controls="sz-tabpanel-<?php echo esc_attr($key . '-' . $tab_key); ?>">
									<?php echo esc_html($tab_meta['label']); ?>
								</button>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>

					<div class="sz-mod-modal__body">
						<?php foreach ($tab_keys as $idx => $tab_key) :
							$tab_meta    = $normalized_tabs[$tab_key];
							$panel_class = 'sz-mod-modal__panel';
							if (0 === $idx) {
								$panel_class .= ' sz-is-active';
							}
						?>
							<div
								class="<?php echo esc_attr($panel_class); ?>"
								id="sz-tabpanel-<?php echo esc_attr($key . '-' . $tab_key); ?>"
								role="tabpanel"
								data-sz-panel="<?php echo esc_attr($tab_key); ?>"
								data-sz-panel-module="<?php echo esc_attr($key); ?>">
								<?php foreach ($grouped[$tab_key] as $setting_key => $field) : ?>
									<?php self::render_field($key, $setting_key, $field, $saved); ?>
								<?php endforeach; ?>
							</div>
						<?php endforeach; ?>
					</div>

					<footer class="sz-mod-modal__footer">
						<button type="button" class="sz-mod-modal__btn sz-mod-modal__btn--secondary" data-sz-modal-close="1">
							<?php esc_html_e('Cancel', 'storzen'); ?>
						</button>
						<button type="button" class="sz-mod-modal__btn sz-mod-modal__btn--primary" data-sz-modal-save="1">
							<?php esc_html_e('Save Changes', 'storzen'); ?>
						</button>
					</footer>

				</div>
			</div>
			<?php
		}

		/**
		 * Render a single settings field (toggle / select / number / text / etc).
		 *
		 * @param string $key         Module key
		 * @param string $setting_key Field key
		 * @param array  $field       Field definition
		 * @param array  $saved       Saved options array
		 */
		private static function render_field($key, $setting_key, $field, $saved)
		{
			$current_val = isset($saved['settings'][$key][$setting_key])
				? $saved['settings'][$key][$setting_key]
				: $field['default'];
			$field_id   = 'sz-setting-' . $key . '-' . $setting_key;
			$desc       = ! empty($field['description']) ? $field['description'] : '';
			$field_type = isset($field['type']) ? $field['type'] : 'text';

			if ('toggle' === $field_type) :
			?>
				<div class="sz-mod-field sz-mod-field--toggle">
					<div>
						<label for="<?php echo esc_attr($field_id); ?>" class="sz-mod-field__title">
							<?php echo esc_html($field['label']); ?>
						</label>
						<?php if ($desc) : ?>
							<div class="sz-mod-field__desc"><?php echo esc_html($desc); ?></div>
						<?php endif; ?>
					</div>
					<label class="sz-toggle" style="width:34px;height:18px">
						<input
							type="checkbox"
							id="<?php echo esc_attr($field_id); ?>"
							data-module-setting="1"
							data-module-key="<?php echo esc_attr($key); ?>"
							data-module-key2="<?php echo esc_attr($setting_key); ?>"
							<?php checked((bool) $current_val); ?>>
						<span class="sz-toggle-track"></span>
					</label>
				</div>
			<?php
			elseif ('select' === $field_type) :
			?>
				<div class="sz-mod-field">
					<label for="<?php echo esc_attr($field_id); ?>"><?php echo esc_html($field['label']); ?></label>
					<select
						id="<?php echo esc_attr($field_id); ?>"
						data-module-setting="1"
						data-module-key="<?php echo esc_attr($key); ?>"
						data-module-key2="<?php echo esc_attr($setting_key); ?>">
						<?php foreach ($field['options'] as $opt_val => $opt_label) : ?>
							<option value="<?php echo esc_attr($opt_val); ?>" <?php selected($current_val, $opt_val); ?>>
								<?php echo esc_html($opt_label); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<?php if ($desc) : ?>
						<div class="sz-mod-field__desc"><?php echo esc_html($desc); ?></div>
					<?php endif; ?>
				</div>
			<?php
			elseif ('multi_select' === $field_type) :
				// Multiple values stored as array. Render as a styled checkbox grid
				// so users can pick several at once without holding modifier keys.
				$selected_vals = is_array($current_val) ? array_map('strval', $current_val) : array();
			?>
				<div class="sz-mod-field sz-mod-field--multi">
					<span class="sz-mod-field__title"><?php echo esc_html($field['label']); ?></span>
					<div
						class="sz-multi-grid"
						role="group"
						aria-labelledby="<?php echo esc_attr($field_id); ?>-label"
						data-module-setting-group="1"
						data-module-key="<?php echo esc_attr($key); ?>"
						data-module-key2="<?php echo esc_attr($setting_key); ?>">
						<?php foreach ($field['options'] as $opt_val => $opt_label) :
							$opt_id     = $field_id . '-' . sanitize_key((string) $opt_val);
							$is_checked = in_array((string) $opt_val, $selected_vals, true);
						?>
							<label class="sz-multi-item" for="<?php echo esc_attr($opt_id); ?>">
								<input
									type="checkbox"
									id="<?php echo esc_attr($opt_id); ?>"
									class="sz-multi-input"
									data-module-multi="1"
									data-module-key="<?php echo esc_attr($key); ?>"
									data-module-key2="<?php echo esc_attr($setting_key); ?>"
									value="<?php echo esc_attr($opt_val); ?>"
									<?php checked($is_checked); ?>>
								<span class="sz-multi-label"><?php echo esc_html($opt_label); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
					<?php if ($desc) : ?>
						<div class="sz-mod-field__desc"><?php echo esc_html($desc); ?></div>
					<?php endif; ?>
				</div>
			<?php
			elseif ('color' === $field_type) :
				$color_val = is_string($current_val) ? $current_val : '';
			?>
				<div class="sz-mod-field sz-mod-field--color">
					<label for="<?php echo esc_attr($field_id); ?>"><?php echo esc_html($field['label']); ?></label>
					<div class="sz-color-row">
						<input
							type="color"
							id="<?php echo esc_attr($field_id); ?>"
							data-module-setting="1"
							data-module-key="<?php echo esc_attr($key); ?>"
							data-module-key2="<?php echo esc_attr($setting_key); ?>"
							value="<?php echo esc_attr($color_val ?: '#000000'); ?>"
							class="sz-color-input"
							aria-label="<?php echo esc_attr($field['label']); ?>">
						<input
							type="text"
							class="sz-color-text"
							value="<?php echo esc_attr($color_val); ?>"
							placeholder="#RRGGBB"
							aria-label="<?php
										/* translators: %s: setting field label */
										echo esc_attr(sprintf(__('%s hex code', 'storzen'), $field['label'])); ?>"
							data-sz-color-text="<?php echo esc_attr($field_id); ?>">
					</div>
					<?php if ($desc) : ?>
						<div class="sz-mod-field__desc"><?php echo esc_html($desc); ?></div>
					<?php endif; ?>
				</div>
			<?php
			elseif ('textarea' === $field_type) :
			?>
				<div class="sz-mod-field">
					<label for="<?php echo esc_attr($field_id); ?>"><?php echo esc_html($field['label']); ?></label>
					<textarea
						id="<?php echo esc_attr($field_id); ?>"
						data-module-setting="1"
						data-module-key="<?php echo esc_attr($key); ?>"
						data-module-key2="<?php echo esc_attr($setting_key); ?>"
						rows="3"><?php echo esc_textarea((string) $current_val); ?></textarea>
					<?php if ($desc) : ?>
						<div class="sz-mod-field__desc"><?php echo esc_html($desc); ?></div>
					<?php endif; ?>
				</div>
			<?php
			elseif ('number' === $field_type) :
				$is_float = ! empty($field['float']);
			?>
				<div class="sz-mod-field">
					<label for="<?php echo esc_attr($field_id); ?>"><?php echo esc_html($field['label']); ?></label>
					<input
						type="number"
						id="<?php echo esc_attr($field_id); ?>"
						data-module-setting="1"
						data-module-key="<?php echo esc_attr($key); ?>"
						data-module-key2="<?php echo esc_attr($setting_key); ?>"
						value="<?php echo esc_attr($current_val); ?>"
						<?php if (isset($field['min'])) : ?>
						min="<?php echo esc_attr($is_float ? (string) floatval($field['min']) : (string) absint($field['min'])); ?>"
						<?php endif; ?>
						<?php if (isset($field['max'])) : ?>
						max="<?php echo esc_attr($is_float ? (string) floatval($field['max']) : (string) absint($field['max'])); ?>"
						<?php endif; ?>
						<?php if ($is_float) : ?>
						step="any"
						<?php endif; ?>>
					<?php if ($desc) : ?>
						<div class="sz-mod-field__desc"><?php echo esc_html($desc); ?></div>
					<?php endif; ?>
				</div>
			<?php
			elseif ('page_select' === $field_type) :
			?>
				<div class="sz-mod-field">
					<label for="<?php echo esc_attr($field_id); ?>"><?php echo esc_html($field['label']); ?></label>
					<?php
					// wp_dropdown_pages is the official, performant way to render a page picker.
					// It runs a cached get_pages() query internally and falls back gracefully
					// when no pages exist. It cannot add arbitrary attributes, so we capture the
					// <select> markup and add the data-* attributes the settings JS needs.
					$dropdown = wp_dropdown_pages(array(
						'name'              => esc_attr($field_id),
						'id'                => esc_attr($field_id),
						'selected'          => absint($current_val),
						'show_option_none'  => esc_html__('— Select a page —', 'storzen'),
						'option_none_value' => 0,
						'echo'              => 0,
					));
					$dropdown = preg_replace(
						'/<select\b/',
						sprintf(
							'<select data-module-setting="1" data-module-key="%s" data-module-key2="%s"',
							esc_attr($key),
							esc_attr($setting_key)
						),
						(string) $dropdown,
						1
					);
					echo wp_kses(
						$dropdown,
						array(
							'select' => array(
								'name'               => true,
								'id'                 => true,
								'class'              => true,
								'data-module-setting' => true,
								'data-module-key'    => true,
								'data-module-key2'   => true,
							),
							'option' => array(
								'value'    => true,
								'class'    => true,
								'selected' => true,
							),
						)
					);
					?>
					<?php if ($desc) : ?>
						<div class="sz-mod-field__desc"><?php echo esc_html($desc); ?></div>
					<?php endif; ?>
				</div>
			<?php
			else :
				// text (default)
			?>
				<div class="sz-mod-field">
					<label for="<?php echo esc_attr($field_id); ?>"><?php echo esc_html($field['label']); ?></label>
					<input
						type="text"
						id="<?php echo esc_attr($field_id); ?>"
						data-module-setting="1"
						data-module-key="<?php echo esc_attr($key); ?>"
						data-module-key2="<?php echo esc_attr($setting_key); ?>"
						value="<?php echo esc_attr($current_val); ?>">
					<?php if ($desc) : ?>
						<div class="sz-mod-field__desc">
							<?php
							// Allow <code> tags in the description so we can show placeholders like {name}.
							echo wp_kses($desc, array('code' => array()));
							?>
						</div>
					<?php endif; ?>
				</div>
<?php
			endif;
		}
	} // end class

	Storzen_Modules_Admin_Page::init();
} // end class_exists
