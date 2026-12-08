<?php
/**
 * Widget Color Configuration
 *
 * Defines all 40+ customizable colors organized by category.
 * Maps to widget's StyleOverrides TypeScript interface.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit;
}

require_once NEUROON_PLUGIN_DIR . 'includes/functions-ui.php';

class Neuroon_Widget_Colors
{

	const PALETA_CLARA_QUE_INCUMPLIA_AA = array(
		'primary' => array('viejo' => '#0891b2', 'nuevo' => '#0e7490'),
		'success' => array('viejo' => '#22c55e', 'nuevo' => '#137a39'),
		'error'   => array('viejo' => '#ef4444', 'nuevo' => '#c81e1e'),
		'warning' => array('viejo' => '#f59e0b', 'nuevo' => '#92600a'),
	);

	public static function heal_light_palette_contrast()
	{
		$crudo = get_option('neuroon_widget_styles', '');
		if (!is_string($crudo) || '' === $crudo) {
			return array();
		}

		$estilos = json_decode($crudo, true);
		if (!is_array($estilos) || empty($estilos['light']) || !is_array($estilos['light'])) {
			return array();
		}

		$cambiados = array();
		foreach (self::PALETA_CLARA_QUE_INCUMPLIA_AA as $token => $par) {
			if (!isset($estilos['light'][$token])) {
				continue;
			}
			if (strtolower((string) $estilos['light'][$token]) !== $par['viejo']) {
				continue;
			}
			$estilos['light'][$token] = strtoupper($par['nuevo']);
			$cambiados[] = $token;
		}

		if (empty($cambiados)) {
			return array();
		}

		update_option('neuroon_widget_styles', wp_json_encode($estilos));
		return $cambiados;
	}

	/**
	 * Complete color palette organized by sections
	 * Each section contains colors with their metadata and defaults for light/dark themes
	 */
	public static function get_palette()
	{
		return array(
			'surface' => array(
				'label' => __('Surface Colors', 'neuroon-search'),
				'description' => __('Background colors for different UI layers', 'neuroon-search'),
				'colors' => array(
					'surfaceBase' => array(
						'label' => __('Base Background', 'neuroon-search'),
						'description' => __('Main widget background', 'neuroon-search'),
						'default_light' => '#ffffff',
						'default_dark' => '#0f172a',
					),
					'surfaceElevated' => array(
						'label' => __('Elevated Surface', 'neuroon-search'),
						'description' => __('Cards and elevated components', 'neuroon-search'),
						'default_light' => '#f8fafc',
						'default_dark' => '#1e293b',
					),
					'surfaceOverlay' => array(
						'label' => __('Overlay Surface', 'neuroon-search'),
						'description' => __('Dropdowns and modals', 'neuroon-search'),
						'default_light' => '#ffffff',
						'default_dark' => '#1e293b',
					),
					'surfaceHover' => array(
						'label' => __('Hover State', 'neuroon-search'),
						'description' => __('Background on hover', 'neuroon-search'),
						'default_light' => '#f1f5f9',
						'default_dark' => '#334155',
					),
				),
			),
			'text' => array(
				'label' => __('Text Colors', 'neuroon-search'),
				'description' => __('Typography and content colors', 'neuroon-search'),
				'colors' => array(
					'textPrimary' => array(
						'label' => __('Primary Text', 'neuroon-search'),
						'description' => __('Main content text', 'neuroon-search'),
						'default_light' => '#1e293b',
						'default_dark' => '#f8fafc',
					),
					'textSecondary' => array(
						'label' => __('Secondary Text', 'neuroon-search'),
						'description' => __('Supporting text', 'neuroon-search'),
						'default_light' => '#475569',
						'default_dark' => '#cbd5e1',
					),
					'textMuted' => array(
						'label' => __('Muted Text', 'neuroon-search'),
						'description' => __('Less important text', 'neuroon-search'),
						'default_light' => '#64748b',
						'default_dark' => '#94a3b8',
					),
					'textDisabled' => array(
						'label' => __('Disabled Text', 'neuroon-search'),
						'description' => __('Inactive elements', 'neuroon-search'),
						'default_light' => '#94a3b8',
						'default_dark' => '#64748b',
					),
				),
			),
			'border' => array(
				'label' => __('Border Colors', 'neuroon-search'),
				'description' => __('Borders and dividers', 'neuroon-search'),
				'colors' => array(
					'borderDefault' => array(
						'label' => __('Default Border', 'neuroon-search'),
						'description' => __('Standard borders', 'neuroon-search'),
						'default_light' => '#e2e8f0',
						'default_dark' => '#334155',
					),
					'borderEmphasis' => array(
						'label' => __('Emphasis Border', 'neuroon-search'),
						'description' => __('Highlighted borders', 'neuroon-search'),
						'default_light' => '#cbd5e1',
						'default_dark' => '#475569',
					),
					'borderSubtle' => array(
						'label' => __('Subtle Border', 'neuroon-search'),
						'description' => __('Light dividers', 'neuroon-search'),
						'default_light' => '#f1f5f9',
						'default_dark' => '#1e293b',
					),
				),
			),
			'semantic' => array(
				'label' => __('Semantic Colors', 'neuroon-search'),
				'description' => __('Status and feedback colors', 'neuroon-search'),
				'colors' => array(
					'success' => array(
						'label' => __('Success', 'neuroon-search'),
						'description' => __('In stock, confirmations', 'neuroon-search'),
						'default_light' => '#137a39',
						'default_dark' => '#22c55e',
					),
					'error' => array(
						'label' => __('Error', 'neuroon-search'),
						'description' => __('Out of stock, errors', 'neuroon-search'),
						'default_light' => '#c81e1e',
						'default_dark' => '#ef4444',
					),
					'warning' => array(
						'label' => __('Warning', 'neuroon-search'),
						'description' => __('Alerts and warnings', 'neuroon-search'),
						'default_light' => '#92600a',
						'default_dark' => '#f59e0b',
					),
				),
			),
			'brand' => array(
				'label' => __('Brand Colors', 'neuroon-search'),
				'description' => __('Primary and secondary brand colors', 'neuroon-search'),
				'colors' => array(
					'primary' => array(
						'label' => __('Primary', 'neuroon-search'),
						'description' => __('Main color for buttons and links', 'neuroon-search'),
						'default_light' => '#0e7490',
						'default_dark' => '#35e7ec',
					),
					'primaryLight' => array(
						'label' => __('Primary Light', 'neuroon-search'),
						'description' => __('Hover states', 'neuroon-search'),
						'default_light' => '#0891b2',
						'default_dark' => '#70eff3',
					),
					'primaryDark' => array(
						'label' => __('Primary Dark', 'neuroon-search'),
						'description' => __('Active states', 'neuroon-search'),
						'default_light' => '#155e75',
						'default_dark' => '#2bc4c9',
					),
					'secondary' => array(
						'label' => __('Secondary', 'neuroon-search'),
						'description' => __('Gradients and accents', 'neuroon-search'),
						'default_light' => '#3b82f6',
						'default_dark' => '#3b82f6',
					),
					'secondaryLight' => array(
						'label' => __('Secondary Light', 'neuroon-search'),
						'description' => __('Light variant', 'neuroon-search'),
						'default_light' => '#60a5fa',
						'default_dark' => '#60a5fa',
					),
					'secondaryDark' => array(
						'label' => __('Secondary Dark', 'neuroon-search'),
						'description' => __('Dark variant', 'neuroon-search'),
						'default_light' => '#1d4ed8',
						'default_dark' => '#1d4ed8',
					),
				),
			),
			'accent' => array(
				'label' => __('Accent Colors', 'neuroon-search'),
				'description' => __('Accent colors for specific features', 'neuroon-search'),
				'colors' => array(
					'accentPurple' => array(
						'label' => __('Purple Accent', 'neuroon-search'),
						'description' => __('AI suggestions, image search', 'neuroon-search'),
						'default_light' => '#a855f7',
						'default_dark' => '#a855f7',
					),
					'accentEmerald' => array(
						'label' => __('Emerald Accent', 'neuroon-search'),
						'description' => __('AI-applied filters, success', 'neuroon-search'),
						'default_light' => '#10b981',
						'default_dark' => '#10b981',
					),
					'accentAmber' => array(
						'label' => __('Amber Accent', 'neuroon-search'),
						'description' => __('Warnings, medium confidence', 'neuroon-search'),
						'default_light' => '#f59e0b',
						'default_dark' => '#f59e0b',
					),
				),
			),
		);
	}

	/**
	 * Get color presets for quick theme application
	 *
	 * @return array Array of presets with their colors
	 */
	public static function get_presets()
	{
		return array(
			'light' => array(
				'label' => __('Light', 'neuroon-search'),
				'description' => __('Default light theme', 'neuroon-search'),
				'icon' => 'sun',
				'colors' => self::get_defaults('light'),
			),
			'dark' => array(
				'label' => __('Dark', 'neuroon-search'),
				'description' => __('Dark mode theme', 'neuroon-search'),
				'icon' => 'moon',
				'colors' => self::get_defaults('dark'),
			),
			'high-contrast' => array(
				'label' => __('High Contrast', 'neuroon-search'),
				'description' => __('WCAG AAA compatible', 'neuroon-search'),
				'icon' => 'contrast',
				'colors' => array(
					// Surface - high contrast backgrounds
					'surfaceBase' => '#FFFFFF',
					'surfaceElevated' => '#F5F5F5',
					'surfaceOverlay' => '#FFFFFF',
					'surfaceHover' => '#E0E0E0',
					// Text - maximum contrast (pure black)
					'textPrimary' => '#000000',
					'textSecondary' => '#1A1A1A',
					'textMuted' => '#333333',
					'textDisabled' => '#666666',
					// Border - visible borders
					'borderDefault' => '#333333',
					'borderEmphasis' => '#000000',
					'borderSubtle' => '#666666',
					// Semantic - high contrast colors
					'success' => '#006400', // Dark green
					'error' => '#B30000', // Dark red
					'warning' => '#856404', // Dark amber
					// Brand - darker for contrast
					'primary' => '#006064', // Darker cyan for AAA
					'primaryLight' => '#00838F',
					'primaryDark' => '#004D40',
					'secondary' => '#1565C0', // Darker blue
					'secondaryLight' => '#1976D2',
					'secondaryDark' => '#0D47A1',
					// Accent - darker accents
					'accentPurple' => '#6A1B9A',
					'accentEmerald' => '#00695C',
					'accentAmber' => '#E65100',
				),
			),
		);
	}

	/**
	 * Render preset buttons
	 *
	 * @return string HTML output
	 */
	public static function render_presets()
	{
		$presets = self::get_presets();
		ob_start();
		?>
		<div class="neuroon-color-presets">
			<div class="presets-header">
				<span class="presets-label"><?php esc_html_e('Quick Presets:', 'neuroon-search'); ?></span>
				<span class="presets-hint"><?php esc_html_e('Apply a complete color theme', 'neuroon-search'); ?></span>
			</div>
			<div class="presets-buttons">
				<?php foreach ($presets as $key => $preset): ?>
					<button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-preset-btn" data-preset="<?php echo esc_attr($key); ?>"
						data-colors="<?php echo esc_attr(wp_json_encode($preset['colors'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)); ?>"
						title="<?php echo esc_attr($preset['description']); ?>">
						<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon($preset['icon']) ); ?>
						<?php echo esc_html($preset['label']); ?>
					</button>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	/**
	 * Render color palette with Light/Dark theme tabs
	 *
	 * @param array $saved_light Saved colors for light theme
	 * @param array $saved_dark  Saved colors for dark theme
	 * @return string HTML output
	 */
	public static function render_themed_palette($saved_light = array(), $saved_dark = array())
	{
		$palette = self::get_palette();

		ob_start();
		?>
		<div class="neuroon-themed-palette">
			<!-- Screen reader live region for color updates -->
			<div class="screen-reader-text" role="status" aria-live="polite" aria-atomic="true" id="neuroon-color-status">
				<?php esc_html_e('Color palette loaded', 'neuroon-search'); ?>
			</div>

			<!-- Theme Tabs with proper ARIA tablist pattern -->
			<div class="neuroon-theme-tabs" role="tablist"
				aria-label="<?php esc_attr_e('Theme color mode selection', 'neuroon-search'); ?>">
				<button type="button" class="neuroon-theme-tab active" role="tab" id="neuroon-tab-light"
					aria-controls="neuroon-panel-light" aria-selected="true" data-theme="light" tabindex="0">
					<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('sun') ); ?>
					<?php esc_html_e('Light Mode', 'neuroon-search'); ?>
				</button>
				<button type="button" class="neuroon-theme-tab" role="tab" id="neuroon-tab-dark"
					aria-controls="neuroon-panel-dark" aria-selected="false" data-theme="dark" tabindex="-1">
					<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('moon') ); ?>
					<?php esc_html_e('Dark Mode', 'neuroon-search'); ?>
				</button>
			</div>

			<!-- Light Theme Panel -->
			<div class="neuroon-theme-panel active" role="tabpanel" id="neuroon-panel-light" aria-labelledby="neuroon-tab-light"
				data-theme="light">
				<p class="neuroon-theme-hint">
					<?php esc_html_e('Colors when the widget is in light mode.', 'neuroon-search'); ?>
				</p>
				<?php echo wp_kses( self::render_theme_sections('light', $saved_light), neuroon_admin_allowed_html() ); ?>
			</div>

			<!-- Dark Theme Panel -->
			<div class="neuroon-theme-panel" role="tabpanel" id="neuroon-panel-dark" aria-labelledby="neuroon-tab-dark"
				data-theme="dark" hidden>
				<p class="neuroon-theme-hint">
					<?php esc_html_e('Colors when the widget is in dark mode.', 'neuroon-search'); ?>
				</p>
				<?php echo wp_kses( self::render_theme_sections('dark', $saved_dark), neuroon_admin_allowed_html() ); ?>
			</div>
		</div>

		<?php
		// The themed-palette JS lives in assets/js/widget-colors-admin.js and
		// is enqueued from neuroon-verification.php when the Widget tab loads.
		return ob_get_clean();
	}

	/**
	 * Render all color sections for a specific theme
	 *
	 * @param string $theme       Theme name ('light' or 'dark')
	 * @param array  $saved_colors Saved colors for this theme
	 * @return string HTML output
	 */
	private static function render_theme_sections($theme, $saved_colors)
	{
		$palette = self::get_palette();
		$output = '<div class="neuroon-color-palette">';

		$section_index = 0;
		foreach ($palette as $section_key => $section) {
			$output .= self::render_themed_section($section_key, $section, $theme, $saved_colors, 0 === $section_index);
			$section_index++;
		}

		$output .= '</div>';
		return $output;
	}

	/**
	 * Render a single collapsible color section for themed palette
	 *
	 * @param string $section_key  Section identifier
	 * @param array  $section      Section data
	 * @param string $theme        Theme name ('light' or 'dark')
	 * @param array  $saved_colors Previously saved colors
	 * @return string HTML output
	 */
	private static function render_themed_section($section_key, $section, $theme, $saved_colors, $is_first = false)
	{
		$section_id = 'neuroon-colors-' . $theme . '-' . $section_key;
		$default_key = 'dark' === $theme ? 'default_dark' : 'default_light';

		ob_start();
		?>
		<div class="neuroon-color-section" data-section="<?php echo esc_attr($section_key); ?>">
			<button type="button" class="neuroon-section-toggle" aria-expanded="<?php echo $is_first ? 'true' : 'false'; ?>"
				aria-controls="<?php echo esc_attr($section_id); ?>">
				<span class="section-icon">
					<?php echo wp_kses( self::get_section_icon($section_key), neuroon_admin_allowed_html() ); ?>
				</span>
				<span class="section-info">
					<span class="section-title"><?php echo esc_html($section['label']); ?>
						<span class="neuroon-color-preview-swatches"><?php
							if (!empty($section['colors'])) {
								foreach ($section['colors'] as $sw_key => $sw_color) {
									$sw_val = is_array($sw_color) ? (isset($sw_color['default_light']) ? $sw_color['default_light'] : reset($sw_color)) : $sw_color;
									if (isset($saved_colors[$sw_key])) $sw_val = $saved_colors[$sw_key];
									echo '<span class="neuroon-color-preview-swatch" style="background-color:' . esc_attr($sw_val) . ';"></span>';
								}
							}
						?></span>
					</span>
					<span class="section-description"><?php echo esc_html($section['description']); ?></span>
				</span>
				<span class="toggle-icon">
					<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('chevron-down') ); ?>
				</span>
			</button>

			<div id="<?php echo esc_attr($section_id); ?>" class="neuroon-section-content" <?php echo $is_first ? '' : 'hidden'; ?>>
				<div class="neuroon-color-grid">
					<?php
					foreach ($section['colors'] as $color_key => $color):
						$saved_value = isset($saved_colors[$color_key])
							? $saved_colors[$color_key]
							: $color[$default_key];
						// Nested input name: neuroon_widget_styles[light][surfaceBase]
						$input_name = 'neuroon_widget_styles[' . $theme . '][' . $color_key . ']';
						?>
						<div class="neuroon-color-item">
							<label class="neuroon-color-label"
								for="neuroon_color_<?php echo esc_attr($theme . '_' . $color_key); ?>">
								<span class="color-name"><?php echo esc_html($color['label']); ?></span>
								<span class="color-description"><?php echo esc_html($color['description']); ?></span>
							</label>
							<div class="neuroon-color-inputs">
								<input type="color" id="neuroon_color_<?php echo esc_attr($theme . '_' . $color_key); ?>"
									class="neuroon-color-picker" data-theme="<?php echo esc_attr($theme); ?>"
									data-color-key="<?php echo esc_attr($color_key); ?>"
									value="<?php echo esc_attr($saved_value); ?>"
									aria-label="<?php echo esc_attr($color['label']); ?>">
								<input type="text" class="neuroon-hex-input" name="<?php echo esc_attr($input_name); ?>"
									data-theme="<?php echo esc_attr($theme); ?>"
									data-color-key="<?php echo esc_attr($color_key); ?>"
									value="<?php echo esc_attr($saved_value); ?>" pattern="^#[a-fA-F0-9]{6}$" placeholder="#000000"
									aria-label="<?php
									/* translators: %s: color name */
									printf(esc_attr__('%s hex value', 'neuroon-search'), esc_attr($color['label']));
									?>">
								<button type="button" class="neuroon-reset-color button-link"
									data-default="<?php echo esc_attr($color[$default_key]); ?>"
									data-theme="<?php echo esc_attr($theme); ?>"
									data-color-key="<?php echo esc_attr($color_key); ?>"
									title="<?php esc_attr_e('Reset to default', 'neuroon-search'); ?>">
									<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-ccw') ); ?>
								</button>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<div class="neuroon-section-actions">
					<button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-reset-section"
						data-theme="<?php echo esc_attr($theme); ?>" data-section="<?php echo esc_attr($section_key); ?>">
						<?php esc_html_e('Reset Section', 'neuroon-search'); ?>
					</button>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}


	/**
	 * Render a single collapsible color section
	 *
	 * @param string $section_key Section identifier
	 * @param array  $section     Section data
	 * @param array  $saved_colors Previously saved colors
	 * @return string HTML output
	 */
	private static function render_section($section_key, $section, $saved_colors)
	{
		$section_id = 'neuroon-colors-' . $section_key;

		ob_start();
		?>
		<div class="neuroon-color-section" data-section="<?php echo esc_attr($section_key); ?>">
			<button type="button" class="neuroon-section-toggle" aria-expanded="false"
				aria-controls="<?php echo esc_attr($section_id); ?>">
				<span class="section-icon">
					<?php echo wp_kses( self::get_section_icon($section_key), neuroon_admin_allowed_html() ); ?>
				</span>
				<span class="section-info">
					<span class="section-title"><?php echo esc_html($section['label']); ?>
						<span class="neuroon-color-preview-swatches"><?php
							if (!empty($section['colors'])) {
								foreach ($section['colors'] as $sw_key => $sw_color) {
									$sw_val = is_array($sw_color) ? (isset($sw_color['default_light']) ? $sw_color['default_light'] : reset($sw_color)) : $sw_color;
									if (isset($saved_colors[$sw_key])) $sw_val = $saved_colors[$sw_key];
									echo '<span class="neuroon-color-preview-swatch" style="background-color:' . esc_attr($sw_val) . ';"></span>';
								}
							}
						?></span>
					</span>
					<span class="section-description"><?php echo esc_html($section['description']); ?></span>
				</span>
				<span class="toggle-icon">
					<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('chevron-down') ); ?>
				</span>
			</button>

			<div id="<?php echo esc_attr($section_id); ?>" class="neuroon-section-content" hidden>
				<div class="neuroon-color-grid">
					<?php
					foreach ($section['colors'] as $color_key => $color):
						$saved_value = isset($saved_colors[$color_key])
							? $saved_colors[$color_key]
							: $color['default_light'];
						$input_name = 'neuroon_widget_styles[' . $color_key . ']';
						?>
						<div class="neuroon-color-item">
							<label class="neuroon-color-label" for="neuroon_color_<?php echo esc_attr($color_key); ?>">
								<span class="color-name"><?php echo esc_html($color['label']); ?></span>
								<span class="color-description"><?php echo esc_html($color['description']); ?></span>
							</label>
							<div class="neuroon-color-inputs">
								<input type="color" id="neuroon_color_<?php echo esc_attr($color_key); ?>"
									class="neuroon-color-picker" data-color-key="<?php echo esc_attr($color_key); ?>"
									value="<?php echo esc_attr($saved_value); ?>"
									aria-label="<?php echo esc_attr($color['label']); ?>">
								<input type="text" class="neuroon-hex-input" name="<?php echo esc_attr($input_name); ?>"
									data-color-key="<?php echo esc_attr($color_key); ?>"
									value="<?php echo esc_attr($saved_value); ?>" pattern="^#[a-fA-F0-9]{6}$" placeholder="#000000"
									aria-label="<?php
									/* translators: %s: color name */
									printf(esc_attr__('%s hex value', 'neuroon-search'), esc_attr($color['label']));
									?>">
								<button type="button" class="neuroon-reset-color button-link"
									data-default="<?php echo esc_attr($color['default_light']); ?>"
									data-color-key="<?php echo esc_attr($color_key); ?>"
									title="<?php esc_attr_e('Reset to default', 'neuroon-search'); ?>">
									<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-ccw') ); ?>
								</button>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<div class="neuroon-section-actions">
					<button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-reset-section"
						data-section="<?php echo esc_attr($section_key); ?>">
						<?php esc_html_e('Reset Section', 'neuroon-search'); ?>
					</button>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get icon for section
	 *
	 * @param string $section_key Section identifier
	 * @return string HTML for dashicon
	 */
	private static function get_section_icon($section_key)
	{
		$icons = array(
			'surface' => 'image',
			'text' => 'type',
			'border' => 'frame',
			'semantic' => 'flag',
			'brand' => 'palette',
			'accent' => 'star',
		);

		$icon = isset($icons[$section_key]) ? $icons[$section_key] : 'circle';

		return Neuroon_Verification::get_lucide_icon($icon);
	}


	/**
	 * Get default colors for a specific theme
	 *
	 * @param string $theme Theme name ('light' or 'dark')
	 * @return array Associative array of color_key => hex_value
	 */
	public static function get_defaults($theme = 'light')
	{
		$palette = self::get_palette();
		$defaults = array();
		$key = 'dark' === $theme ? 'default_dark' : 'default_light';

		foreach ($palette as $section) {
			foreach ($section['colors'] as $color_key => $color) {
				$defaults[$color_key] = $color[$key];
			}
		}

		return $defaults;
	}

	/**
	 * Get all color keys
	 *
	 * @return array List of color key names
	 */
	public static function get_color_keys()
	{
		$palette = self::get_palette();
		$keys = array();

		foreach ($palette as $section) {
			$keys = array_merge($keys, array_keys($section['colors']));
		}

		return $keys;
	}

	/**
	 * Sanitize a single color value
	 *
	 * @param string $color Color value to sanitize
	 * @return string|false Sanitized hex color or false if invalid
	 */
	public static function sanitize_color($color)
	{
		if (empty($color) || !is_string($color)) {
			return false;
		}

		// Remove whitespace
		$color = trim($color);

		// Accept hex colors with or without #
		$color = ltrim($color, '#');

		// Expand shorthand (e.g., fff -> ffffff)
		if (strlen($color) === 3) {
			$color = $color[0] . $color[0] . $color[1] . $color[1] . $color[2] . $color[2];
		}

		// Validate hex
		if (preg_match('/^[a-fA-F0-9]{6}$/', $color)) {
			return '#' . strtoupper($color);
		}

		return false;
	}

	/**
	 * Sanitize an array of color values
	 *
	 * @param array $colors Associative array of color_key => value
	 * @return array Sanitized colors (invalid colors removed)
	 */
	public static function sanitize_colors($colors)
	{
		if (!is_array($colors)) {
			return array();
		}

		$valid_keys = self::get_color_keys();
		$sanitized = array();
		$rejected = array();

		foreach ($colors as $key => $value) {
			// Only accept known color keys
			if (!in_array($key, $valid_keys, true)) {
				$rejected[] = "unknown_key:{$key}";
				continue;
			}

			$clean = self::sanitize_color($value);
			if (false !== $clean) {
				$sanitized[$key] = $clean;
			} else {
				$rejected[] = "invalid_color:{$key}={$value}";
			}
		}

		// Log silent rejections so admins can investigate via the WP
		// debug log when their saved colors don't take effect.
		if (!empty($rejected) && function_exists('neuroon_log') && defined('WP_DEBUG') && WP_DEBUG) {
			neuroon_log('Neuroon Widget Colors: rejected ' . count($rejected) . ' value(s): ' . implode(', ', $rejected));
		}

		return $sanitized;
	}

	/**
	 * Merge saved colors with defaults
	 *
	 * @param array  $saved_colors Saved color values
	 * @param string $theme        Theme for defaults ('light' or 'dark')
	 * @return array Complete color set with defaults for missing values
	 */
	public static function merge_with_defaults($saved_colors, $theme = 'light')
	{
		$defaults = self::get_defaults($theme);

		if (empty($saved_colors) || !is_array($saved_colors)) {
			return $defaults;
		}

		return array_merge($defaults, $saved_colors);
	}

	/**
	 * Sanitize themed colors structure (light/dark nested arrays)
	 *
	 * @param array $themed_colors Array with 'light' and 'dark' keys
	 * @return array Sanitized themed colors
	 */
	public static function sanitize_themed_colors($themed_colors)
	{
		if (!is_array($themed_colors)) {
			return array('light' => array(), 'dark' => array());
		}

		$sanitized = array(
			'light' => array(),
			'dark' => array(),
		);

		if (isset($themed_colors['light']) && is_array($themed_colors['light'])) {
			$sanitized['light'] = self::sanitize_colors($themed_colors['light']);
		}

		if (isset($themed_colors['dark']) && is_array($themed_colors['dark'])) {
			$sanitized['dark'] = self::sanitize_colors($themed_colors['dark']);
		}

		return $sanitized;
	}

	/**
	 * Check if styles array is in themed format (has light/dark keys)
	 *
	 * @param array $styles Styles array
	 * @return bool True if themed format
	 */
	public static function is_themed_styles($styles)
	{
		if (!is_array($styles)) {
			return false;
		}
		return isset($styles['light']) || isset($styles['dark']);
	}

	/**
	 * Migrate legacy flat colors to themed format
	 *
	 * @param array $flat_colors Flat color array (legacy format)
	 * @return array Themed colors array
	 */
	public static function migrate_to_themed($flat_colors)
	{
		if (!is_array($flat_colors) || empty($flat_colors)) {
			return array('light' => array(), 'dark' => array());
		}

		// If already themed, return as-is
		if (self::is_themed_styles($flat_colors)) {
			return $flat_colors;
		}

		// Migrate: apply same colors to both themes
		return array(
			'light' => $flat_colors,
			'dark' => $flat_colors,
		);
	}
}
