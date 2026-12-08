<?php
/**
 * Widget Settings Admin Page
 *
 * Renders the Widget configuration tab in admin.
 * Uses tabbed interface with real-time preview.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit;
}

require_once NEUROON_PLUGIN_DIR . 'includes/functions-ui.php';

$neuroon_config = Neuroon_Widget_Config::get_saved_options();
$neuroon_seamless = Neuroon_Widget_Seamless::get_settings();
$neuroon_menu = Neuroon_Widget_Menu::get_settings();
$neuroon_menu_locations = Neuroon_Widget_Menu::get_available_locations();
$neuroon_is_verified = get_option('neuroon_verified', false);
$neuroon_shop_id = get_option('neuroon_shop_id', '');
$neuroon_navigation_status = Neuroon_Search_Placement::get_navigation_status();
$neuroon_search_page_id = Neuroon_Search_Placement::get_search_page_id();

// Check if shop has synced products (for Test Search section)
$neuroon_has_synced_products = false;
if ($neuroon_is_verified && class_exists('Neuroon_Product_Sync_DB')) {
	$neuroon_sync_stats = Neuroon_Product_Sync_DB::get_sync_stats();
	$neuroon_has_synced_products = isset($neuroon_sync_stats['synced']) && intval($neuroon_sync_stats['synced']) > 0;
}

// Build features array from flat config keys for preview and form checkboxes
$neuroon_features = array(
	'suggestions' => isset($neuroon_config['show_suggestions']) ? $neuroon_config['show_suggestions'] : true,
	'filters' => isset($neuroon_config['show_filters']) ? $neuroon_config['show_filters'] : true,
	'voiceSearch' => isset($neuroon_config['show_voice']) ? $neuroon_config['show_voice'] : true,
	'imageSearch' => isset($neuroon_config['show_image']) ? $neuroon_config['show_image'] : true,
	'aiAssistant' => isset($neuroon_config['show_ai']) ? $neuroon_config['show_ai'] : true,
	'comparison' => isset($neuroon_config['show_comparison']) ? $neuroon_config['show_comparison'] : true,
	'cart' => isset($neuroon_config['show_cart']) ? $neuroon_config['show_cart'] : true,
	'shipping' => isset($neuroon_config['show_shipping']) ? $neuroon_config['show_shipping'] : true,
	'prices' => isset($neuroon_config['show_prices']) ? $neuroon_config['show_prices'] : true,
	'brands' => isset($neuroon_config['show_brands']) ? $neuroon_config['show_brands'] : true,
	'clickTrack' => isset($neuroon_config['click_tracking']) ? $neuroon_config['click_tracking'] : true,
	'agentSearch' => isset($neuroon_config['agent_search']) ? $neuroon_config['agent_search'] : true,
	'fastSearch' => isset($neuroon_config['fast_search']) ? $neuroon_config['fast_search'] : false,
	'mentions' => isset($neuroon_config['show_mentions']) ? $neuroon_config['show_mentions'] : true,
);

// Extract styles (colors) - separate from dimensions for the UI
// Supports both legacy flat format and new themed format { light: {...}, dark: {...} }
$neuroon_all_styles = isset($neuroon_config['styles']) && is_array($neuroon_config['styles']) ? $neuroon_config['styles'] : array();
$neuroon_dimension_keys = Neuroon_Widget_Layout::get_dimension_keys();
$neuroon_saved_light = array();
$neuroon_saved_dark = array();
$neuroon_saved_dims = array();

if (Neuroon_Widget_Colors::is_themed_styles($neuroon_all_styles)) {
	// Themed structure - extract light and dark separately
	$neuroon_saved_light = isset($neuroon_all_styles['light']) && is_array($neuroon_all_styles['light']) ? $neuroon_all_styles['light'] : array();
	$neuroon_saved_dark = isset($neuroon_all_styles['dark']) && is_array($neuroon_all_styles['dark']) ? $neuroon_all_styles['dark'] : array();
	// Detect corrupted dark colors (old bug copied light values to dark).
	// If dark colors are identical to light, reset dark to empty so palette defaults apply.
	if (!empty($neuroon_saved_dark) && !empty($neuroon_saved_light) && $neuroon_saved_dark === $neuroon_saved_light) {
		$neuroon_saved_dark = array();
	}
} else {
	// Legacy flat structure - light colors are saved, dark uses palette defaults
	$neuroon_flat_colors = array();
	foreach ($neuroon_all_styles as $neuroon_key => $neuroon_value) {
		if (in_array($neuroon_key, $neuroon_dimension_keys, true)) {
			$neuroon_saved_dims[$neuroon_key] = $neuroon_value;
		} else {
			$neuroon_flat_colors[$neuroon_key] = $neuroon_value;
		}
	}
	$neuroon_saved_light = $neuroon_flat_colors;
	$neuroon_saved_dark = array(); // Empty so dark palette uses default_dark values
}

// Also extract dimensions from themed structure (they're theme-independent for now)
if (empty($neuroon_saved_dims)) {
	// Dimensions might be in the root level of legacy styles
	foreach ($neuroon_all_styles as $neuroon_key => $neuroon_value) {
		if (in_array($neuroon_key, $neuroon_dimension_keys, true)) {
			$neuroon_saved_dims[$neuroon_key] = $neuroon_value;
		}
	}
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
$neuroon_widget_tab = isset($_GET['widget_tab']) ? sanitize_key(wp_unslash($_GET['widget_tab'])) : 'quick-start';
$neuroon_valid_tabs = array('quick-start', 'features', 'appearance', 'integration', 'advanced');
if (!in_array($neuroon_widget_tab, $neuroon_valid_tabs, true)) {
	$neuroon_widget_tab = 'quick-start';
}

// Shortcode and function for integration tab
$neuroon_shortcode = '[neuroon_search]';
$neuroon_php_function = '<?php neuroon_search(); ?>';

// Prepare preview config (use $neuroon_all_styles to include both colors and dimensions)
$neuroon_preview_config = array(
	'theme' => isset($neuroon_config['theme']) ? $neuroon_config['theme'] : 'auto',
	'locale' => isset($neuroon_config['locale']) ? $neuroon_config['locale'] : 'auto',
	'features' => $neuroon_features,
	'ui' => array(
		'displayMode' => isset($neuroon_config['display_mode']) ? $neuroon_config['display_mode'] : 'fullscreen',
		'resultsPerPage' => isset($neuroon_config['results_per_page']) ? $neuroon_config['results_per_page'] : 20,
		'layout' => isset($neuroon_config['layout']) ? $neuroon_config['layout'] : 'grid',
		'launcherStyle' => isset($neuroon_config['launcher_style']) ? $neuroon_config['launcher_style'] : 'inline',
		'fabPosition' => isset($neuroon_config['fab_position']) ? $neuroon_config['fab_position'] : 'bottom-right',
	),
	'styles' => $neuroon_all_styles,
);
?>

<div class="neuroon-widget-page">

	<?php Neuroon_Verification::render_onboarding_tip('widget', __('Customize how the search widget looks and behaves on your store.', 'neuroon-search'), 'palette'); ?>

	<?php if (!$neuroon_is_verified): ?>
		<div class="neuroon-notice-v2 neuroon-notice-v2--warning">
			<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('lock') ); ?>
			<div class="neuroon-notice-v2-content">
				<p>
					<strong><?php esc_html_e('Domain not verified', 'neuroon-search'); ?></strong><br>
					<?php esc_html_e('You must verify your domain before using the widget.', 'neuroon-search'); ?>
					<a href="<?php echo esc_url(admin_url('admin.php?page=neuroon-search&tab=settings')); ?>">
						<?php esc_html_e('Go to Settings', 'neuroon-search'); ?>
					</a>
				</p>
			</div>
		</div>
	<?php else: ?>

		<div class="neuroon-widget-layout">
			<!-- Settings Panel -->
			<div class="neuroon-widget-settings-panel">

				<!-- Tab Navigation -->
				<nav class="neuroon-subtabs-v2"
					aria-label="<?php esc_attr_e('Widget configuration tabs', 'neuroon-search'); ?>">
					<a href="<?php echo esc_url(add_query_arg('widget_tab', 'quick-start')); ?>"
						class="neuroon-subtab-v2 <?php echo 'quick-start' === $neuroon_widget_tab ? 'is-active' : ''; ?>"
						<?php if ('quick-start' === $neuroon_widget_tab) echo 'aria-current="page"'; ?>>
						<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('zap') ); ?>
						<?php esc_html_e('Quick Start', 'neuroon-search'); ?>
					</a>
					<a href="<?php echo esc_url(add_query_arg('widget_tab', 'features')); ?>"
						class="neuroon-subtab-v2 <?php echo 'features' === $neuroon_widget_tab ? 'is-active' : ''; ?>"
						<?php if ('features' === $neuroon_widget_tab) echo 'aria-current="page"'; ?>>
						<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('layers') ); ?>
						<?php esc_html_e('Features', 'neuroon-search'); ?>
					</a>
					<a href="<?php echo esc_url(add_query_arg('widget_tab', 'appearance')); ?>"
						class="neuroon-subtab-v2 <?php echo 'appearance' === $neuroon_widget_tab ? 'is-active' : ''; ?>"
						<?php if ('appearance' === $neuroon_widget_tab) echo 'aria-current="page"'; ?>>
						<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('palette') ); ?>
						<?php esc_html_e('Appearance', 'neuroon-search'); ?>
					</a>
					<a href="<?php echo esc_url(add_query_arg('widget_tab', 'integration')); ?>"
						class="neuroon-subtab-v2 <?php echo 'integration' === $neuroon_widget_tab ? 'is-active' : ''; ?>"
						<?php if ('integration' === $neuroon_widget_tab) echo 'aria-current="page"'; ?>>
						<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('code') ); ?>
						<?php esc_html_e('Integration', 'neuroon-search'); ?>
					</a>
					<a href="<?php echo esc_url(add_query_arg('widget_tab', 'advanced')); ?>"
						class="neuroon-subtab-v2 <?php echo 'advanced' === $neuroon_widget_tab ? 'is-active' : ''; ?>"
						<?php if ('advanced' === $neuroon_widget_tab) echo 'aria-current="page"'; ?>>
						<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('settings') ); ?>
						<?php esc_html_e('Advanced', 'neuroon-search'); ?>
					</a>
				</nav>

				<!-- Settings Form -->
				<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="neuroon-widget-form neuroon-widget-settings-form">
					<input type="hidden" name="action" value="neuroon_save_widget_settings" />
					<?php wp_nonce_field('neuroon_widget_settings', 'neuroon_widget_settings_nonce'); ?>
					<input type="hidden" name="neuroon_active_widget_tab" value="<?php echo esc_attr($neuroon_widget_tab); ?>" />

					<?php
					// Hidden fields to ensure colors/dimensions are always sent in POST
					// This prevents data loss when user doesn't expand the Appearance tab
					// NEW: Themed structure with light/dark nested arrays
					foreach ($neuroon_saved_light as $neuroon_key => $neuroon_value):
						?>
						<input type="hidden" name="neuroon_widget_styles[light][<?php echo esc_attr($neuroon_key); ?>]"
							value="<?php echo esc_attr($neuroon_value); ?>" class="neuroon-hidden-color"
							data-color-key="light-<?php echo esc_attr($neuroon_key); ?>">
					<?php endforeach; ?>

					<?php foreach ($neuroon_saved_dark as $neuroon_key => $neuroon_value): ?>
						<input type="hidden" name="neuroon_widget_styles[dark][<?php echo esc_attr($neuroon_key); ?>]"
							value="<?php echo esc_attr($neuroon_value); ?>" class="neuroon-hidden-color"
							data-color-key="dark-<?php echo esc_attr($neuroon_key); ?>">
					<?php endforeach; ?>

					<?php
					foreach ($neuroon_saved_dims as $neuroon_key => $neuroon_value):
						?>
						<input type="hidden" name="neuroon_widget_layout[<?php echo esc_attr($neuroon_key); ?>]"
							value="<?php echo esc_attr($neuroon_value); ?>" class="neuroon-hidden-dimension"
							data-dim-key="<?php echo esc_attr($neuroon_key); ?>">
					<?php endforeach; ?>

					<!-- Tab: Quick Start -->
					<div class="neuroon-tab-content <?php echo 'quick-start' === $neuroon_widget_tab ? 'active' : ''; ?>"
						id="tab-quick-start">


						<div class="neuroon-settings-section">
							<h3><?php esc_html_e('Basic configuration', 'neuroon-search'); ?></h3>

							<table class="form-table">
								<tr>
									<th scope="row">
										<label for="neuroon_theme"><?php esc_html_e('Theme', 'neuroon-search'); ?></label>
									</th>
									<td>
										<select name="neuroon_theme" id="neuroon_theme"
											class="neuroon-select-v2 neuroon-select-v2--md neuroon-preview-trigger">
											<option value="auto" <?php selected($neuroon_config['theme'] ?? 'auto', 'auto'); ?>>
												<?php esc_html_e('Auto (follows system)', 'neuroon-search'); ?>
											</option>
											<option value="light" <?php selected($neuroon_config['theme'] ?? 'auto', 'light'); ?>>
												<?php esc_html_e('Light', 'neuroon-search'); ?>
											</option>
											<option value="dark" <?php selected($neuroon_config['theme'] ?? 'auto', 'dark'); ?>>
												<?php esc_html_e('Dark', 'neuroon-search'); ?>
											</option>
										</select>
										<p class="description">
											<?php esc_html_e('Auto follows the visitor system preference. Light and Dark force a specific theme.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label
											for="neuroon_locale"><?php esc_html_e('Language', 'neuroon-search'); ?></label>
									</th>
									<td>
										<?php
										$neuroon_detected_locale = substr(get_locale(), 0, 2);
										$neuroon_current_locale = isset($neuroon_config['locale']) ? $neuroon_config['locale'] : 'auto';
										$neuroon_locale_names = array(
											'es' => __('Spanish', 'neuroon-search'),
											'en' => __('English', 'neuroon-search'),
											'fr' => __('French', 'neuroon-search'),
											'de' => __('German', 'neuroon-search'),
											'it' => __('Italian', 'neuroon-search'),
											'pt' => __('Portuguese', 'neuroon-search'),
											'ca' => __('Catalan', 'neuroon-search'),
											'eu' => __('Basque', 'neuroon-search'),
											'gl' => __('Galician', 'neuroon-search'),
										);
										?>
										<select name="neuroon_locale" id="neuroon_locale"
											class="neuroon-select-v2 neuroon-select-v2--md neuroon-preview-trigger">
											<option value="auto" <?php selected($neuroon_current_locale, 'auto'); ?>>
												<?php
												/* translators: %s: detected language code */
												printf(esc_html__('Auto (detected: %s)', 'neuroon-search'), esc_html($neuroon_detected_locale));
												?>
											</option>
											<?php foreach (Neuroon_Widget_Config::SUPPORTED_WIDGET_LOCALES as $neuroon_locale_code) : ?>
												<option value="<?php echo esc_attr($neuroon_locale_code); ?>" <?php selected($neuroon_current_locale, $neuroon_locale_code); ?>>
													<?php echo esc_html(isset($neuroon_locale_names[$neuroon_locale_code]) ? $neuroon_locale_names[$neuroon_locale_code] : $neuroon_locale_code); ?>
												</option>
											<?php endforeach; ?>
										</select>
										<p class="description">
											<?php esc_html_e('Auto language follows WordPress settings.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
							</table>
						</div>

						<div class="neuroon-settings-section">
							<h3><?php esc_html_e('Connection diagnostics', 'neuroon-search'); ?></h3>
							<p class="description">
								<?php esc_html_e('Verify connectivity with Neuroon services.', 'neuroon-search'); ?>
							</p>

							<?php echo wp_kses( Neuroon_Widget_Connectivity::render_test_ui(), neuroon_admin_allowed_html() ); ?>
						</div>

						<div class="neuroon-settings-section">
							<?php echo wp_kses( Neuroon_Widget_Integration_Validator::render(), neuroon_admin_allowed_html() ); ?>
						</div>
					</div>

					<!-- Tab: Features -->
					<div class="neuroon-tab-content <?php echo 'features' === $neuroon_widget_tab ? 'active' : ''; ?>"
						id="tab-features">

						<div class="neuroon-settings-section">
							<h3><?php esc_html_e('Search mode', 'neuroon-search'); ?></h3>
							<p class="description">
								<?php esc_html_e('Choose how the assistant responds. At least one mode must stay active; if you turn both off, the AI conversational mode is re-enabled automatically.', 'neuroon-search'); ?>
							</p>

							<div class="neuroon-feature-grid">
								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_agent_search" class="neuroon-feature-toggle"
										data-feature="agentSearch" value="1" <?php checked($neuroon_features['agentSearch']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('AI conversational search', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Guided assistant that understands intent and recommends products', 'neuroon-search'); ?></span>
									</span>
								</label>

								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_fast_search" class="neuroon-feature-toggle"
										data-feature="fastSearch" value="1" <?php checked($neuroon_features['fastSearch']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('Fast search', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Instant results as you type, without the conversational assistant', 'neuroon-search'); ?></span>
									</span>
								</label>
							</div>
						</div>

						<div class="neuroon-settings-section">
							<h3><?php esc_html_e('Search features', 'neuroon-search'); ?></h3>

							<div class="neuroon-feature-grid">
								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_suggestions" class="neuroon-feature-toggle"
										data-feature="suggestions" value="1" <?php checked($neuroon_features['suggestions']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('Suggestions', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Shows suggestions while typing', 'neuroon-search'); ?></span>
									</span>
								</label>

								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_filters" class="neuroon-feature-toggle"
										data-feature="filters" value="1" <?php checked($neuroon_features['filters']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('Filters', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Category, brand and price filters', 'neuroon-search'); ?></span>
									</span>
								</label>

								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_voice" class="neuroon-feature-toggle"
										data-feature="voiceSearch" value="1" <?php checked($neuroon_features['voiceSearch']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('Voice search', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Search using microphone', 'neuroon-search'); ?></span>
									</span>
								</label>

								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_image" class="neuroon-feature-toggle"
										data-feature="imageSearch" value="1" <?php checked($neuroon_features['imageSearch']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('Image search', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Find similar products from a photo', 'neuroon-search'); ?></span>
									</span>
								</label>

								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_ai" class="neuroon-feature-toggle"
										data-feature="aiAssistant" value="1" <?php checked($neuroon_features['aiAssistant']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('AI Assistant', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Smart responses to queries', 'neuroon-search'); ?></span>
									</span>
								</label>

								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_comparison" class="neuroon-feature-toggle"
										data-feature="comparison" value="1" <?php checked($neuroon_features['comparison']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('Comparison', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Compare products side by side', 'neuroon-search'); ?></span>
									</span>
								</label>

								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_mentions" class="neuroon-feature-toggle"
										data-feature="mentions" value="1" <?php checked($neuroon_features['mentions']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('Product mentions', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Allow mentioning and dragging products into the chat', 'neuroon-search'); ?></span>
									</span>
								</label>

								<?php if ( class_exists( 'WooCommerce' ) ) : ?>
								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_cart" class="neuroon-feature-toggle"
										data-feature="cart" value="1" <?php checked($neuroon_features['cart']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('Cart', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Add to cart from search results', 'neuroon-search'); ?></span>
									</span>
								</label>
								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_shipping" class="neuroon-feature-toggle"
										data-feature="shipping" value="1" <?php checked($neuroon_features['shipping']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('Shipping info', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Show shipping costs and delivery info in the cart', 'neuroon-search'); ?></span>
									</span>
								</label>
								<?php endif; ?>
							</div>
						</div>

						<div class="neuroon-settings-section">
							<h3><?php esc_html_e('Product info', 'neuroon-search'); ?></h3>

							<div class="neuroon-feature-grid">
								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_prices" class="neuroon-feature-toggle"
										data-feature="prices" value="1" <?php checked($neuroon_features['prices']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('Show prices', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Shows price in results', 'neuroon-search'); ?></span>
									</span>
								</label>

								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_brands" class="neuroon-feature-toggle"
										data-feature="brands" value="1" <?php checked($neuroon_features['brands']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('Show brands', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Shows product brand', 'neuroon-search'); ?></span>
									</span>
								</label>

								<label class="neuroon-feature-toggle-wrapper">
									<input type="checkbox" name="neuroon_feature_click_track" class="neuroon-feature-toggle"
										data-feature="clickTrack" value="1" <?php checked($neuroon_features['clickTrack']); ?>>
									<span class="neuroon-feature-info">
										<span
											class="neuroon-feature-name"><?php esc_html_e('Click tracking', 'neuroon-search'); ?></span>
										<span
											class="neuroon-feature-desc"><?php esc_html_e('Analytics for visited products', 'neuroon-search'); ?></span>
									</span>
								</label>
							</div>
						</div>
					</div>

					<!-- Tab: Appearance -->
					<div class="neuroon-tab-content <?php echo 'appearance' === $neuroon_widget_tab ? 'active' : ''; ?>"
						id="tab-appearance">

						<div class="neuroon-settings-section">
							<h3><?php esc_html_e('Color palette', 'neuroon-search'); ?></h3>
							<p class="description">
								<?php esc_html_e('Customize widget colors for each theme. Switch between Light/Dark tabs to configure specific colors.', 'neuroon-search'); ?>
							</p>

							<?php echo wp_kses( Neuroon_Widget_Colors::render_themed_palette($neuroon_saved_light, $neuroon_saved_dark), neuroon_admin_allowed_html() ); ?>
						</div>

						<div class="neuroon-settings-section">
							<h3><?php esc_html_e('Layout dimensions', 'neuroon-search'); ?></h3>
							<p class="description">
								<?php esc_html_e('Adjust widget component dimensions. Leave empty for defaults. Accepts px, rem, %, vw, vh.', 'neuroon-search'); ?>
							</p>

							<?php echo wp_kses( Neuroon_Widget_Layout::render_dimensions($neuroon_saved_dims), neuroon_admin_allowed_html() ); ?>
						</div>
					</div>

					<!-- Tab: Integration -->
					<div class="neuroon-tab-content <?php echo 'integration' === $neuroon_widget_tab ? 'active' : ''; ?>"
						id="tab-integration">

						<div class="neuroon-settings-section" id="neuroon-search-page">
							<h3><?php esc_html_e('Search page', 'neuroon-search'); ?></h3>
							<p class="description">
								<?php esc_html_e('A page with the search box, ready to link from your menu or a button.', 'neuroon-search'); ?>
							</p>
							<?php if ($neuroon_search_page_id > 0) : ?>
								<p>
									<a class="neuroon-btn-v2 neuroon-btn-v2--primary neuroon-link-alone" href="<?php echo esc_url(get_permalink($neuroon_search_page_id)); ?>" target="_blank" rel="noopener"><?php esc_html_e('View the page', 'neuroon-search'); ?></a>
									<a class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-link-alone" href="<?php echo esc_url(get_edit_post_link($neuroon_search_page_id, 'raw')); ?>"><?php esc_html_e('Edit the page', 'neuroon-search'); ?></a>
								</p>
							<?php else : ?>
								<p>
									<a class="neuroon-btn-v2 neuroon-btn-v2--primary neuroon-link-alone" href="<?php echo esc_url(Neuroon_Search_Placement::get_create_page_url()); ?>"><?php esc_html_e('Create the search page', 'neuroon-search'); ?></a>
								</p>
							<?php endif; ?>
						</div>

						<div class="neuroon-settings-section">
							<h3><?php esc_html_e('Integration methods', 'neuroon-search'); ?></h3>

							<table class="form-table">
								<tr>
									<th scope="row"><?php esc_html_e('Shortcode', 'neuroon-search'); ?></th>
									<td>
										<div class="neuroon-code-copy-v2">
											<code id="neuroon-shortcode"
												class="neuroon-code-v2"><?php echo esc_html($neuroon_shortcode); ?></code>
											<button type="button"
												class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--sm neuroon-copy-btn"
												data-target="neuroon-shortcode">
												<?php esc_html_e('Copy', 'neuroon-search'); ?>
											</button>
										</div>
										<p class="description">
											<?php esc_html_e('Paste this shortcode in any page, post or text widget.', 'neuroon-search'); ?>
										</p>

										<?php $neuroon_shortcode_docs = Neuroon_Widget_Shortcode::get_documentation(); ?>
										<button type="button" class="neuroon-shortcode-docs-toggle"
											aria-expanded="false" aria-controls="neuroon-shortcode-docs-panel">
											<span>
												<?php
												printf(
													/* translators: %d: number of shortcode parameters */
													esc_html__('See all options (%d parameters)', 'neuroon-search'),
													count($neuroon_shortcode_docs['parameters'])
												);
												?>
											</span>
											<span class="neuroon-shortcode-docs-chevron" aria-hidden="true">
												<?php echo wp_kses_post(Neuroon_Verification::get_lucide_icon('chevron-down')); ?>
											</span>
										</button>
										<div id="neuroon-shortcode-docs-panel" class="neuroon-shortcode-docs-panel" hidden>
											<table class="neuroon-shortcode-param-table">
												<thead>
													<tr>
														<th><?php esc_html_e('Parameter', 'neuroon-search'); ?></th>
														<th><?php esc_html_e('Default', 'neuroon-search'); ?></th>
														<th><?php esc_html_e('What it does', 'neuroon-search'); ?></th>
													</tr>
												</thead>
												<tbody>
													<?php foreach ($neuroon_shortcode_docs['parameters'] as $neuroon_param): ?>
													<?php
													$neuroon_default = $neuroon_param['default'];
													if (is_bool($neuroon_default)) {
														$neuroon_default = $neuroon_default ? 'true' : 'false';
													}
													?>
													<tr>
														<td><code><?php echo esc_html($neuroon_param['name']); ?></code></td>
														<td class="neuroon-shortcode-param-default"><?php echo esc_html($neuroon_default); ?></td>
														<td><?php echo esc_html($neuroon_param['description']); ?></td>
													</tr>
													<?php endforeach; ?>
												</tbody>
											</table>

											<div class="neuroon-shortcode-examples-heading">
												<?php esc_html_e('Ready-to-copy examples', 'neuroon-search'); ?>
											</div>
											<div class="neuroon-shortcode-examples-list">
												<?php foreach ($neuroon_shortcode_docs['examples'] as $neuroon_example_index => $neuroon_example): ?>
												<?php $neuroon_example_id = 'neuroon-shortcode-example-' . $neuroon_example_index; ?>
												<div class="neuroon-code-copy-v2">
													<code id="<?php echo esc_attr($neuroon_example_id); ?>"
														class="neuroon-code-v2"><?php echo esc_html($neuroon_example); ?></code>
													<button type="button"
														class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--sm neuroon-copy-btn"
														data-target="<?php echo esc_attr($neuroon_example_id); ?>">
														<?php esc_html_e('Copy', 'neuroon-search'); ?>
													</button>
												</div>
												<?php endforeach; ?>
											</div>
										</div>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e('PHP Function', 'neuroon-search'); ?></th>
									<td>
										<div class="neuroon-code-copy-v2">
											<code id="neuroon-php"
												class="neuroon-code-v2"><?php echo esc_html($neuroon_php_function); ?></code>
											<button type="button"
												class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--sm neuroon-copy-btn"
												data-target="neuroon-php">
												<?php esc_html_e('Copy', 'neuroon-search'); ?>
											</button>
										</div>
										<p class="description">
											<?php esc_html_e('Use this in your theme templates.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e('Gutenberg Block', 'neuroon-search'); ?></th>
									<td>
										<div class="neuroon-integration-guide">
											<ol class="neuroon-steps-list">
												<li><?php esc_html_e('Open the block editor on any page or post', 'neuroon-search'); ?></li>
												<li><?php esc_html_e('Click the "+" button to add a block', 'neuroon-search'); ?></li>
												<li><?php esc_html_e('Search for "Neuroon Search" in the block browser', 'neuroon-search'); ?></li>
												<li><?php esc_html_e('Drag the block to the desired position', 'neuroon-search'); ?></li>
											</ol>
											<p class="description neuroon-tip">
												<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('lightbulb', 14) ); ?>
												<?php esc_html_e('Tip: You can also type /neuroon in the editor to quickly insert the block.', 'neuroon-search'); ?>
											</p>
										</div>
									</td>
								</tr>
								<?php if ( ! empty( $GLOBALS['wp_registered_sidebars'] ) ) : ?>
								<tr>
									<th scope="row"><?php esc_html_e('WordPress Widget', 'neuroon-search'); ?></th>
									<td>
										<div class="neuroon-integration-guide">
											<ol class="neuroon-steps-list">
												<li><?php esc_html_e('Go to Appearance → Widgets in the admin panel', 'neuroon-search'); ?></li>
												<li><?php esc_html_e('Find the "Neuroon Search" widget in the available list', 'neuroon-search'); ?></li>
												<li><?php esc_html_e('Drag the widget to the area where you want to display it (sidebar, footer, etc.)', 'neuroon-search'); ?></li>
												<li><?php esc_html_e('Configure the widget options and save changes', 'neuroon-search'); ?></li>
											</ol>
										</div>
									</td>
								</tr>
								<?php endif; ?>
								<?php if ( defined( 'ELEMENTOR_VERSION' ) ) : ?>
								<tr>
									<th scope="row"><?php esc_html_e('Elementor', 'neuroon-search'); ?></th>
									<td>
										<div class="neuroon-integration-guide">
											<ol class="neuroon-steps-list">
												<li><?php esc_html_e('Open Elementor on the page you want to edit', 'neuroon-search'); ?></li>
												<li><?php esc_html_e('Search for "Neuroon" in the Elementor widgets panel', 'neuroon-search'); ?></li>
												<li><?php esc_html_e('Drag the "Neuroon Search" widget to your design', 'neuroon-search'); ?></li>
												<li><?php esc_html_e('Adjust styles from the Elementor options panel', 'neuroon-search'); ?></li>
											</ol>
											<p class="description neuroon-tip">
												<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('info', 14) ); ?>
												<?php esc_html_e('Note: Requires Elementor 3.0 or higher installed and active.', 'neuroon-search'); ?>
											</p>
										</div>
									</td>
								</tr>
								<?php endif; ?>
							</table>
						</div>

						<div class="neuroon-settings-section">
							<h3><?php esc_html_e('Automatic integration', 'neuroon-search'); ?></h3>
							<p class="description">
								<?php esc_html_e('Replaces the search form your theme already shows. It never adds a search where your theme has none.', 'neuroon-search'); ?>
							</p>

							<table class="form-table">
								<tr>
									<th scope="row"><?php esc_html_e('Enable', 'neuroon-search'); ?></th>
									<td>
										<label class="neuroon-toggle-v2">
											<input type="checkbox" name="neuroon_seamless_enabled" value="1" class="neuroon-toggle-v2-input" role="switch" aria-checked="<?php echo $neuroon_seamless['enabled'] ? 'true' : 'false'; ?>" <?php checked($neuroon_seamless['enabled']); ?>>
											<span class="neuroon-toggle-v2-slider"></span>
											<span class="neuroon-toggle-v2-label"><?php esc_html_e('Replace the search form your theme shows', 'neuroon-search'); ?></span>
										</label>
										<p class="description">
											<?php esc_html_e('Neuroon Search takes the place of the search form your theme already paints. If your theme has no search form, use the search page or the navigation menu below.', 'neuroon-search'); ?>
												<a class="neuroon-link-alone" href="#neuroon-search-page"><?php esc_html_e('Go to the search page', 'neuroon-search'); ?></a>
												&middot;
												<a class="neuroon-link-alone" href="#neuroon-navigation-menu"><?php esc_html_e('Go to the navigation menu', 'neuroon-search'); ?></a>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label
											for="neuroon_seamless_mode"><?php esc_html_e('Mode', 'neuroon-search'); ?></label>
									</th>
									<td>
										<select name="neuroon_seamless_mode" id="neuroon_seamless_mode"
											class="neuroon-select-v2 neuroon-select-v2--lg">
											<option value="all" <?php selected($neuroon_seamless['mode'], 'all'); ?>>
												<?php esc_html_e('All forms', 'neuroon-search'); ?>
											</option>
											<option value="conservative" <?php selected($neuroon_seamless['mode'], 'conservative'); ?>>
												<?php esc_html_e('Conservative (fewer conflicts)', 'neuroon-search'); ?>
											</option>
											<option value="woocommerce" <?php selected($neuroon_seamless['mode'], 'woocommerce'); ?>>
												<?php esc_html_e('WooCommerce only', 'neuroon-search'); ?>
											</option>
											<option value="custom" <?php selected($neuroon_seamless['mode'], 'custom'); ?>>
												<?php esc_html_e('Custom selectors', 'neuroon-search'); ?>
											</option>
										</select>
										<p class="description">
											<?php esc_html_e('Conservative: Only replaces standard WooCommerce search and search widgets.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label
											for="neuroon_seamless_custom"><?php esc_html_e('CSS Selectors', 'neuroon-search'); ?></label>
									</th>
									<td>
										<textarea name="neuroon_seamless_custom" id="neuroon_seamless_custom" rows="2"
											class="large-text code"
											placeholder=".my-search-form&#10;#custom-search"><?php echo esc_textarea($neuroon_seamless['custom_selectors']); ?></textarea>
										<p class="description">
											<?php esc_html_e('Additional search forms to replace (one CSS selector per line). Works in all modes.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label
											for="neuroon_seamless_exclude"><?php esc_html_e('Exclude selectors', 'neuroon-search'); ?></label>
									</th>
									<td>
										<textarea name="neuroon_seamless_exclude" id="neuroon_seamless_exclude" rows="2"
											class="large-text code"
											placeholder=".keep-original"><?php echo esc_textarea($neuroon_seamless['exclude_selectors']); ?></textarea>
										<p class="description">
											<?php esc_html_e('Search forms that should NOT be replaced (one CSS selector per line). Applies globally.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label
											for="neuroon_seamless_layout"><?php esc_html_e('Layout', 'neuroon-search'); ?></label>
									</th>
									<td>
										<select name="neuroon_seamless_layout" id="neuroon_seamless_layout"
											class="neuroon-select-v2 neuroon-select-v2--md">
											<option value="compact" <?php selected($neuroon_seamless['layout'], 'compact'); ?>>
												<?php esc_html_e('Compact (recommended)', 'neuroon-search'); ?>
											</option>
											<option value="minimal" <?php selected($neuroon_seamless['layout'], 'minimal'); ?>>
												<?php esc_html_e('Minimal', 'neuroon-search'); ?>
											</option>
											<option value="full" <?php selected($neuroon_seamless['layout'], 'full'); ?>>
												<?php esc_html_e('Full', 'neuroon-search'); ?>
											</option>
											<option value="icon" <?php selected($neuroon_seamless['layout'], 'icon'); ?>>
												<?php esc_html_e('Icon only', 'neuroon-search'); ?>
											</option>
										</select>
									</td>
								</tr>
							</table>
						</div>

						<div class="neuroon-settings-section">
							<h3 id="neuroon-navigation-menu"><?php esc_html_e('Navigation menu', 'neuroon-search'); ?></h3>
							<p class="description">
								<?php esc_html_e('Add search to your navigation menus.', 'neuroon-search'); ?></p>
								<?php if ('unsupported' === $neuroon_navigation_status) : ?>
									<div class="neuroon-notice-v2 neuroon-notice-v2--warning">
										<div class="neuroon-notice-v2-content">
											<p><?php esc_html_e('Your theme uses blocks, and this WordPress version is older than 6.4, so Neuroon Search cannot go inside the navigation block yet. Update WordPress, or use the search page instead.', 'neuroon-search'); ?></p>
											<p>
												<?php if ($neuroon_search_page_id > 0) : ?>
													<a class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-link-alone" href="<?php echo esc_url(get_permalink($neuroon_search_page_id)); ?>" target="_blank" rel="noopener"><?php esc_html_e('View the search page', 'neuroon-search'); ?></a>
												<?php else : ?>
													<a class="neuroon-btn-v2 neuroon-btn-v2--primary neuroon-link-alone" href="<?php echo esc_url(Neuroon_Search_Placement::get_create_page_url()); ?>"><?php esc_html_e('Create the search page', 'neuroon-search'); ?></a>
												<?php endif; ?>
											</p>
										</div>
									</div>
								<?php elseif ('available' === $neuroon_navigation_status) : ?>
									<table class="form-table">
										<tr>
											<th scope="row"><?php esc_html_e('Navigation block', 'neuroon-search'); ?></th>
											<td>
												<label class="neuroon-toggle-v2">
													<input type="checkbox" name="neuroon_menu_block_hooks" value="1" class="neuroon-toggle-v2-input" role="switch" aria-checked="<?php echo Neuroon_Search_Placement::is_menu_block_hooks_active() ? 'true' : 'false'; ?>" <?php checked(Neuroon_Search_Placement::is_menu_block_hooks_active()); ?>>
													<input type="hidden" name="neuroon_menu_block_hooks_field" value="1">
													<span class="neuroon-toggle-v2-slider"></span>
													<span class="neuroon-toggle-v2-label"><?php esc_html_e('Place the search inside the navigation block', 'neuroon-search'); ?></span>
												</label>
												<p class="description"><?php esc_html_e('Your theme uses blocks. The search goes inside its Navigation block, at the start or the end of the links, as chosen below. Turning this on also turns the navigation menu on, and it only shows where the theme draws a Navigation block.', 'neuroon-search'); ?></p>
											</td>
										</tr>
									</table>
								<?php endif; ?>

							<table class="form-table">
								<tr>
									<th scope="row"><?php esc_html_e('Enable', 'neuroon-search'); ?></th>
									<td>
										<label class="neuroon-toggle-v2">
											<input type="checkbox" name="neuroon_menu_enabled" value="1" class="neuroon-toggle-v2-input" role="switch" aria-checked="<?php echo $neuroon_menu['enabled'] ? 'true' : 'false'; ?>" <?php checked($neuroon_menu['enabled']); ?>>
											<span class="neuroon-toggle-v2-slider"></span>
											<span class="neuroon-toggle-v2-label"><?php esc_html_e('Add search to navigation menus', 'neuroon-search'); ?></span>
										</label>
									</td>
								</tr>
								<?php if (!empty($neuroon_menu_locations)): ?>
									<tr>
										<th scope="row"><?php esc_html_e('Locations', 'neuroon-search'); ?></th>
										<td>
											<fieldset>
												<legend class="screen-reader-text"><?php esc_html_e('Menu locations', 'neuroon-search'); ?></legend>
												<?php foreach ($neuroon_menu_locations as $neuroon_location => $neuroon_description): ?>
													<label class="neuroon-block neuroon-mb-sm neuroon-check-label">
														<input type="checkbox" name="neuroon_menu_locations[]"
															value="<?php echo esc_attr($neuroon_location); ?>" <?php checked(in_array($neuroon_location, $neuroon_menu['locations'], true)); ?>>
														<?php echo esc_html($neuroon_description); ?>
														<code
															class="neuroon-text-xs neuroon-text-muted"><?php echo esc_html($neuroon_location); ?></code>
													</label>
												<?php endforeach; ?>
											</fieldset>
										</td>
									</tr>
								<?php endif; ?>
								<tr>
									<th scope="row">
										<label
											for="neuroon_menu_position"><?php esc_html_e('Position', 'neuroon-search'); ?></label>
									</th>
									<td>
										<select name="neuroon_menu_position" id="neuroon_menu_position"
											class="neuroon-select-v2 neuroon-select-v2--lg">
											<option value="end" <?php selected($neuroon_menu['position'], 'end'); ?>>
												<?php esc_html_e('End of menu (recommended)', 'neuroon-search'); ?>
											</option>
											<option value="start" <?php selected($neuroon_menu['position'], 'start'); ?>>
												<?php esc_html_e('Start of menu', 'neuroon-search'); ?>
											</option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label
											for="neuroon_menu_layout"><?php esc_html_e('Layout', 'neuroon-search'); ?></label>
									</th>
									<td>
										<select name="neuroon_menu_layout" id="neuroon_menu_layout"
											class="neuroon-select-v2 neuroon-select-v2--md">
											<option value="icon" <?php selected($neuroon_menu['layout'], 'icon'); ?>>
												<?php esc_html_e('Icon only (recommended)', 'neuroon-search'); ?>
											</option>
											<option value="compact" <?php selected($neuroon_menu['layout'], 'compact'); ?>>
												<?php esc_html_e('Compact bar', 'neuroon-search'); ?>
											</option>
											<option value="minimal" <?php selected($neuroon_menu['layout'], 'minimal'); ?>>
												<?php esc_html_e('Minimal bar', 'neuroon-search'); ?>
											</option>
											<option value="full" <?php selected($neuroon_menu['layout'], 'full'); ?>>
												<?php esc_html_e('Full width', 'neuroon-search'); ?>
											</option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label
											for="neuroon_menu_placeholder"><?php esc_html_e('Placeholder', 'neuroon-search'); ?></label>
									</th>
									<td>
										<input type="text" name="neuroon_menu_placeholder" id="neuroon_menu_placeholder"
											value="<?php echo esc_attr($neuroon_menu['placeholder']); ?>"
											class="neuroon-input-v2"
											placeholder="<?php esc_attr_e('Search products...', 'neuroon-search'); ?>">
										<p class="description">
											<?php esc_html_e('Custom placeholder text for the search input. Leave empty for default.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
							</table>
						</div>
					</div>

					<!-- Tab: Advanced -->
					<div class="neuroon-tab-content <?php echo 'advanced' === $neuroon_widget_tab ? 'active' : ''; ?>"
						id="tab-advanced">

						<div class="neuroon-settings-section">
							<h3><?php esc_html_e('Display options', 'neuroon-search'); ?></h3>

							<table class="form-table">
								<tr>
									<th scope="row">
										<label
											for="neuroon_display_mode"><?php esc_html_e('Display mode', 'neuroon-search'); ?></label>
									</th>
									<td>
										<select name="neuroon_display_mode" id="neuroon_display_mode"
											class="neuroon-select-v2 neuroon-select-v2--md neuroon-preview-trigger">
											<option value="fullscreen" <?php selected($neuroon_config['display_mode'] ?? 'fullscreen', 'fullscreen'); ?>>
												<?php esc_html_e('Fullscreen', 'neuroon-search'); ?>
											</option>
											<option value="panel" <?php selected($neuroon_config['display_mode'] ?? 'fullscreen', 'panel'); ?>>
												<?php esc_html_e('Side panel', 'neuroon-search'); ?>
											</option>
											<option value="modal" <?php selected($neuroon_config['display_mode'] ?? 'fullscreen', 'modal'); ?>>
												<?php esc_html_e('Modal', 'neuroon-search'); ?>
											</option>
										</select>
										<p class="description">
											<?php esc_html_e('Fullscreen shows every feature. Side panel is a compact view for sites with limited space.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label
											for="neuroon_results_per_page"><?php esc_html_e('Results per page', 'neuroon-search'); ?></label>
									</th>
									<td>
										<input type="number" name="neuroon_results_per_page" id="neuroon_results_per_page"
											class="neuroon-input-v2 neuroon-input-v2--md neuroon-preview-trigger"
											value="<?php echo esc_attr($neuroon_config['results_per_page'] ?? 20); ?>" min="5"
											max="50" step="5">
										<p class="description">
											<?php esc_html_e('Number of products shown per page (5-50). High values may affect performance.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label
											for="neuroon_layout"><?php esc_html_e('Results layout', 'neuroon-search'); ?></label>
									</th>
									<td>
										<select name="neuroon_layout" id="neuroon_layout"
											class="neuroon-select-v2 neuroon-select-v2--md neuroon-preview-trigger">
											<option value="grid" <?php selected($neuroon_config['layout'] ?? 'grid', 'grid'); ?>>
												<?php esc_html_e('Grid', 'neuroon-search'); ?>
											</option>
											<option value="list" <?php selected($neuroon_config['layout'] ?? 'grid', 'list'); ?>>
												<?php esc_html_e('List', 'neuroon-search'); ?>
											</option>
										</select>
										<p class="description">
											<?php esc_html_e('Grid shows products in side-by-side cards. List shows vertical rows with more detail.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="neuroon_launcher_style"><?php esc_html_e('Launcher style', 'neuroon-search'); ?></label>
									</th>
									<td>
										<select name="neuroon_launcher_style" id="neuroon_launcher_style"
											class="neuroon-select-v2 neuroon-select-v2--md neuroon-preview-trigger">
											<option value="inline" <?php selected($neuroon_config['launcher_style'] ?? 'inline', 'inline'); ?>>
												<?php esc_html_e('Inline (embedded in the page)', 'neuroon-search'); ?>
											</option>
											<option value="bubble" <?php selected($neuroon_config['launcher_style'] ?? 'inline', 'bubble'); ?>>
												<?php esc_html_e('Floating bubble', 'neuroon-search'); ?>
											</option>
										</select>
										<p class="description">
											<?php esc_html_e('Inline embeds the search box in the page. Floating bubble shows a launcher button.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row">
										<label for="neuroon_fab_position"><?php esc_html_e('Bubble position', 'neuroon-search'); ?></label>
									</th>
									<td>
										<select name="neuroon_fab_position" id="neuroon_fab_position"
											class="neuroon-select-v2 neuroon-select-v2--md neuroon-preview-trigger"
											data-neuroon-solo-si="neuroon_launcher_style=bubble"
											<?php disabled(($neuroon_config['launcher_style'] ?? 'inline') !== 'bubble'); ?>>
											<option value="bottom-right" <?php selected($neuroon_config['fab_position'] ?? 'bottom-right', 'bottom-right'); ?>>
												<?php esc_html_e('Bottom right', 'neuroon-search'); ?>
											</option>
											<option value="bottom-left" <?php selected($neuroon_config['fab_position'] ?? 'bottom-right', 'bottom-left'); ?>>
												<?php esc_html_e('Bottom left', 'neuroon-search'); ?>
											</option>
											<option value="bottom-center" <?php selected($neuroon_config['fab_position'] ?? 'bottom-right', 'bottom-center'); ?>>
												<?php esc_html_e('Bottom center', 'neuroon-search'); ?>
											</option>
										</select>
										<p class="description">
											<?php esc_html_e('Only applies when the launcher style is a floating bubble.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e('Show on every page', 'neuroon-search'); ?></th>
									<td>
										<label class="neuroon-toggle-v2">
											<input type="checkbox" name="neuroon_global_bubble" value="1" class="neuroon-toggle-v2-input" role="switch" aria-checked="<?php echo Neuroon_Search_Placement::is_global_bubble_enabled() ? 'true' : 'false'; ?>" <?php checked(Neuroon_Search_Placement::is_global_bubble_enabled()); ?>>
											<span class="neuroon-toggle-v2-slider"></span>
											<span class="neuroon-toggle-v2-label"><?php esc_html_e('Show the floating bubble on every page', 'neuroon-search'); ?></span>
										</label>
										<p class="description">
											<?php esc_html_e('When the launcher style is a floating bubble, it appears on every page of the store, unless the page already shows search.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e('Show the note next to the bubble', 'neuroon-search'); ?></th>
									<td>
										<label class="neuroon-toggle-v2">
											<input type="checkbox" name="neuroon_show_fab_hint" id="neuroon_show_fab_hint" value="1" class="neuroon-toggle-v2-input" role="switch" aria-checked="<?php echo !empty($neuroon_config['show_fab_hint']) ? 'true' : 'false'; ?>" <?php checked(!empty($neuroon_config['show_fab_hint'])); ?> data-neuroon-solo-si="neuroon_launcher_style=bubble" <?php disabled(($neuroon_config['launcher_style'] ?? 'inline') !== 'bubble'); ?>>
											<span class="neuroon-toggle-v2-slider"></span>
											<span class="neuroon-toggle-v2-label"><?php esc_html_e('Show the note next to the bubble', 'neuroon-search'); ?></span>
										</label>
										<p class="description">
											<?php esc_html_e('A short note next to the bubble. It disappears on its own after a few seconds.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
								<tr>
									<th scope="row"><label for="neuroon_fab_hint"><?php esc_html_e('Note text', 'neuroon-search'); ?></label></th>
									<td>
										<input type="text" name="neuroon_fab_hint" id="neuroon_fab_hint" class="neuroon-input-v2" maxlength="120" value="<?php echo esc_attr($neuroon_config['fab_hint']); ?>" data-neuroon-solo-si="neuroon_launcher_style=bubble&amp;neuroon_show_fab_hint=1" <?php disabled(($neuroon_config['launcher_style'] ?? 'inline') !== 'bubble' || empty($neuroon_config['show_fab_hint'])); ?>>
										<p class="description">
											<?php esc_html_e('Plain text, up to 120 characters. Leave it empty to show the default note in the language of the shopper.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
							</table>
						</div>

						<div class="neuroon-settings-section">
							<h3><?php esc_html_e('Debugging', 'neuroon-search'); ?></h3>

							<table class="form-table">
								<tr>
									<th scope="row"><?php esc_html_e('Debug mode', 'neuroon-search'); ?></th>
									<td>
										<label>
											<input type="checkbox" name="neuroon_widget_debug" value="1" <?php checked(get_option('neuroon_widget_debug', false)); ?>>
											<?php esc_html_e('Enable debug logging', 'neuroon-search'); ?>
										</label>
										<p class="description">
											<?php esc_html_e('Shows debug information in the browser console.', 'neuroon-search'); ?>
										</p>
									</td>
								</tr>
							</table>
						</div>

						<?php if (defined('WP_DEBUG') && WP_DEBUG): ?>
							<div class="neuroon-settings-section neuroon-dev-section">
								<h3>
									<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('terminal') ); ?>
									<?php esc_html_e('Developer tools', 'neuroon-search'); ?>
								</h3>
								<p class="description neuroon-text-warning">
									<?php esc_html_e('These options are only visible because WP_DEBUG is enabled.', 'neuroon-search'); ?>
								</p>

								<table class="form-table">
									<tr>
										<th scope="row">
											<label
												for="neuroon_dev_api_url"><?php esc_html_e('Alternative API URL', 'neuroon-search'); ?></label>
										</th>
										<td>
											<input type="url" name="neuroon_dev_api_url" id="neuroon_dev_api_url"
												value="<?php echo esc_attr(get_option('neuroon_dev_api_url', '')); ?>"
												class="neuroon-input-v2" placeholder="https://api.neuroon.ai">
											<p class="description">
												<?php esc_html_e('Overrides the API URL for testing. Leave empty to use production.', 'neuroon-search'); ?>
											</p>
										</td>
									</tr>
								</table>
							</div>
						<?php endif; ?>
					</div>

					<!-- Submit Button (visible in all tabs) -->
					<div class="neuroon-submit-wrapper">
						<span class="neuroon-unsaved-indicator" aria-live="polite">
							<span class="neuroon-unsaved-dot" aria-hidden="true"></span>
							<?php esc_html_e('Unsaved changes', 'neuroon-search'); ?>
						</span>
						<button type="submit" class="neuroon-btn-v2 neuroon-btn-v2--primary">
							<?php esc_html_e('Save configuration', 'neuroon-search'); ?>
						</button>
					</div>
				</form>

				<!-- Help Links -->
				<div class="neuroon-widget-help-links">
					<h4><?php esc_html_e('Help resources', 'neuroon-search'); ?></h4>
					<ul>
						<li>
							<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('book-open') ); ?>
							<a href="https://docs.neuroon.ai/widget/platforms/wordpress" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e('Widget Documentation', 'neuroon-search'); ?>
							</a>
						</li>
						<li>
							<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('help-circle') ); ?>
							<a href="mailto:soporte@neuroon.ai">
								<?php esc_html_e('Support', 'neuroon-search'); ?>
							</a>
						</li>
						<li>
							<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('layout') ); ?>
							<a href="<?php echo esc_url( neuroon_panel_url( '/dashboard', neuroon_get_api_url() ) ); ?>" target="_blank" rel="noopener noreferrer">
								<?php esc_html_e('Control panel', 'neuroon-search'); ?>
							</a>
						</li>
					</ul>
				</div>
			</div>

			<?php if (in_array($neuroon_widget_tab, array('quick-start', 'features', 'appearance', 'advanced'), true)): ?>
				<div class="neuroon-widget-preview-panel" aria-label="<?php esc_attr_e('Live widget preview', 'neuroon-search'); ?>">
					<div class="neuroon-preview-panel-header">
						<h3 class="neuroon-preview-panel-title">
							<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('monitor', 15) ); ?>
							<?php esc_html_e('Live Preview', 'neuroon-search'); ?>
						</h3>
					</div>
					<?php echo wp_kses( Neuroon_Widget_Preview_Iframe::render($neuroon_preview_config), neuroon_admin_allowed_html() ); ?>
				</div>
			<?php endif; ?>
		</div>

	<?php endif; ?>
</div>

<?php
wp_localize_script('neuroon-common', 'neuroonWidgetPageI18n', array(
	'copied' => __('Copied!', 'neuroon-search'),
	'previewNotResponding' => __('The preview is not responding. Reload the page to recover.', 'neuroon-search'),
));
?>
<?php
$neuroon_widget_page_js = <<<'NEUROON_JS'
	jQuery(document).ready(function ($) {
		function copyToClipboard(text, btn) {
			var originalText = btn.text();
			function showSuccess() {
				btn.text(neuroonWidgetPageI18n.copied || 'Copied!');
				setTimeout(function () { btn.text(originalText); }, 2000);
			}
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(text).then(showSuccess).catch(function () {
					fallbackCopy(text, showSuccess);
				});
			} else {
				fallbackCopy(text, showSuccess);
			}
		}
		function fallbackCopy(text, onSuccess) {
			var ta = document.createElement('textarea');
			ta.value = text;
			ta.style.cssText = 'position:fixed;left:-9999px';
			document.body.appendChild(ta);
			ta.select();
			try { document.execCommand('copy'); onSuccess(); } catch(e) {}
			document.body.removeChild(ta);
		}

		$(".neuroon-copy-btn").on("click", function () {
			var targetId = $(this).data("target");
			var text = $("#" + targetId).text();
			copyToClipboard(text, $(this));
		});

		// Sync visible color inputs with hidden fields (themed structure: light-key, dark-key)
		// When hex input changes, update the corresponding hidden field
		$(document).on('input change', '.neuroon-hex-input', function () {
			var theme = $(this).data('theme');
			var key = $(this).data('color-key');
			if (theme && key) {
				// Find hidden field by theme-key pattern
				$('.neuroon-hidden-color[data-color-key="' + theme + '-' + key + '"]').val($(this).val());
			}
		});

		// When color picker changes, update hidden field (hex input handles its own sync)
		$(document).on('input', '.neuroon-color-picker', function () {
			var theme = $(this).data('theme');
			var key = $(this).data('color-key');
			if (theme && key) {
				$('.neuroon-hidden-color[data-color-key="' + theme + '-' + key + '"]').val($(this).val().toUpperCase());
			}
		});

		// Sync dimension inputs with hidden fields
		$(document).on('input change', '.neuroon-dimension-input', function () {
			var key = $(this).data('dimensionKey');
			if (key) {
				$('.neuroon-hidden-dimension[data-dim-key="' + key + '"]').val($(this).val());
			}
		});

		// Unsaved changes indicator
		var $form = $('.neuroon-widget-settings-form');
		var $indicator = $('.neuroon-unsaved-indicator');
		$form.on('input change', 'input:not([type=hidden]), select, textarea', function () {
			$indicator.addClass('is-visible');
		});
		$form.on('submit', function () {
			$indicator.removeClass('is-visible');
		});

		// NOTE: Iframe communication (postMessage for styles, theme changes, preview-ready)
		// is handled entirely by NeuroonPreview in widget-admin-preview.js.
		// Do NOT duplicate those handlers here.
	});
NEUROON_JS;
wp_add_inline_script('neuroon-common', $neuroon_widget_page_js);
?>