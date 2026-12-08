<?php
/**
 * Widget Layout Configuration
 *
 * Defines customizable layout dimensions for the widget.
 * Maps to widget's StyleOverrides TypeScript interface (layout properties).
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit;
}

require_once NEUROON_PLUGIN_DIR . 'includes/functions-ui.php';

class Neuroon_Widget_Layout
{

	/**
	 * Layout dimensions organized by sections
	 * Each dimension includes metadata and default values
	 */
	public static function get_dimensions()
	{
		return array(
			'container' => array(
				'label' => __('Container', 'neuroon-search'),
				'description' => __('Main widget container dimensions', 'neuroon-search'),
				'dimensions' => array(
					'containerMaxWidth' => array(
						'label' => __('Maximum Width', 'neuroon-search'),
						'description' => __('Maximum width of the widget container (100% = full width)', 'neuroon-search'),
						'default' => '100%',
						'placeholder' => '100%',
						'examples' => '100%, 1200px, 80vw',
					),
				),
			),
			'filters' => array(
				'label' => __('Filters Panel', 'neuroon-search'),
				'description' => __('Filter sidebar dimensions at different breakpoints', 'neuroon-search'),
				'dimensions' => array(
					'filtersMaxWidthSm' => array(
						'label' => __('Tablet Width', 'neuroon-search'),
						'description' => __('Filter sidebar width on tablet devices', 'neuroon-search'),
						'default' => '280px',
						'placeholder' => '280px',
						'examples' => '280px, 250px',
					),
					'filtersMaxWidthMd' => array(
						'label' => __('Desktop Width', 'neuroon-search'),
						'description' => __('Filter sidebar width on desktop', 'neuroon-search'),
						'default' => '300px',
						'placeholder' => '300px',
						'examples' => '300px, 320px',
					),
					'filtersMaxWidthLg' => array(
						'label' => __('Large Desktop Width', 'neuroon-search'),
						'description' => __('Filter sidebar width on large screens', 'neuroon-search'),
						'default' => '320px',
						'placeholder' => '320px',
						'examples' => '320px, 360px',
					),
				),
			),
			'drawer' => array(
				'label' => __('Filter Drawer', 'neuroon-search'),
				'description' => __('Mobile filter drawer dimensions', 'neuroon-search'),
				'dimensions' => array(
					'drawerWidth' => array(
						'label' => __('Drawer Width', 'neuroon-search'),
						'description' => __('Width of the filter drawer panel', 'neuroon-search'),
						'default' => '380px',
						'placeholder' => '380px',
						'examples' => '380px, 400px, 320px',
					),
					'drawerMaxWidth' => array(
						'label' => __('Drawer Max Width', 'neuroon-search'),
						'description' => __('Maximum width (prevents overflow on small screens)', 'neuroon-search'),
						'default' => '90vw',
						'placeholder' => '90vw',
						'examples' => '90vw, 85vw',
					),
				),
			),
			'dropdown' => array(
				'label' => __('Dropdowns', 'neuroon-search'),
				'description' => __('Filter dropdown and suggestion panel dimensions', 'neuroon-search'),
				'dimensions' => array(
					'dropdownWidth' => array(
						'label' => __('Dropdown Width', 'neuroon-search'),
						'description' => __('Width of filter dropdowns', 'neuroon-search'),
						'default' => '288px',
						'placeholder' => '288px',
						'examples' => '288px, 320px',
					),
					'dropdownMaxHeight' => array(
						'label' => __('Dropdown Max Height', 'neuroon-search'),
						'description' => __('Maximum height before scrolling', 'neuroon-search'),
						'default' => '340px',
						'placeholder' => '340px',
						'examples' => '340px, 400px',
					),
				),
			),
		);
	}

	/**
	 * Render the layout dimensions UI
	 *
	 * @param array $saved_dimensions Previously saved dimension values
	 * @return string HTML output
	 */
	public static function render_dimensions($saved_dimensions = array())
	{
		$dimensions = self::get_dimensions();
		$output = '<div class="neuroon-layout-dimensions">';

		$section_index = 0;
		foreach ($dimensions as $section_key => $section) {
			$output .= self::render_section($section_key, $section, $saved_dimensions, 0 === $section_index);
			$section_index++;
		}

		$output .= '</div>';

		return $output;
	}

	/**
	 * Render a single collapsible dimension section
	 *
	 * @param string $section_key      Section identifier
	 * @param array  $section          Section data
	 * @param array  $saved_dimensions Previously saved dimensions
	 * @return string HTML output
	 */
	private static function render_section($section_key, $section, $saved_dimensions, $is_first = false)
	{
		$section_id = 'neuroon-layout-' . $section_key;

		ob_start();
		?>
		<div class="neuroon-layout-section" data-section="<?php echo esc_attr($section_key); ?>">
			<button type="button" class="neuroon-section-toggle" aria-expanded="<?php echo $is_first ? 'true' : 'false'; ?>"
				aria-controls="<?php echo esc_attr($section_id); ?>">
				<span class="section-icon">
					<?php echo wp_kses( self::get_section_icon($section_key), neuroon_admin_allowed_html() ); ?>
				</span>
				<span class="section-info">
					<span class="section-title"><?php echo esc_html($section['label']); ?></span>
					<span class="section-description"><?php echo esc_html($section['description']); ?></span>
				</span>
				<span class="toggle-icon">
					<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('chevron-down') ); ?>
				</span>
			</button>

			<div id="<?php echo esc_attr($section_id); ?>" class="neuroon-section-content" <?php echo $is_first ? '' : 'hidden'; ?>>
				<div class="neuroon-dimension-grid">
					<?php
					foreach ($section['dimensions'] as $dim_key => $dim):
						$saved_value = isset($saved_dimensions[$dim_key])
							? $saved_dimensions[$dim_key]
							: '';
						$input_name = 'neuroon_widget_layout[' . $dim_key . ']';
						?>
						<div class="neuroon-dimension-item">
							<label class="neuroon-dimension-label" for="neuroon_dim_<?php echo esc_attr($dim_key); ?>">
								<span class="dimension-name"><?php echo esc_html($dim['label']); ?></span>
								<span class="dimension-description"><?php echo esc_html($dim['description']); ?></span>
							</label>
							<div class="neuroon-dimension-inputs">
								<input type="text" id="neuroon_dim_<?php echo esc_attr($dim_key); ?>"
									class="neuroon-dimension-input neuroon-input-v2" name="<?php echo esc_attr($input_name); ?>"
									data-dimension-key="<?php echo esc_attr($dim_key); ?>"
									value="<?php echo esc_attr($saved_value); ?>"
									placeholder="<?php echo esc_attr($dim['placeholder']); ?>"
									aria-describedby="neuroon_dim_help_<?php echo esc_attr($dim_key); ?>">
								<button type="button" class="neuroon-reset-dimension button-link"
									data-default="<?php echo esc_attr($dim['default']); ?>"
									data-dimension-key="<?php echo esc_attr($dim_key); ?>"
									title="<?php esc_attr_e('Reset to default', 'neuroon-search'); ?>">
									<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('rotate-ccw') ); ?>
								</button>
							</div>
							<p class="description" id="neuroon_dim_help_<?php echo esc_attr($dim_key); ?>">
								<?php
								/* translators: %s: example values */
								printf(esc_html__('Examples: %s', 'neuroon-search'), esc_html($dim['examples']));
								?>
							</p>
						</div>
					<?php endforeach; ?>
				</div>

				<div class="neuroon-section-actions">
					<button type="button" class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-reset-layout-section"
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
			'container' => 'maximize',
			'filters' => 'filter',
			'drawer' => 'menu',
			'dropdown' => 'chevron-down',
		);

		$icon = isset($icons[$section_key]) ? $icons[$section_key] : 'settings';

		return Neuroon_Verification::get_lucide_icon($icon);
	}

	/**
	 * Get default values for all dimensions
	 *
	 * @return array Associative array of dimension_key => default_value
	 */
	public static function get_defaults()
	{
		$dimensions = self::get_dimensions();
		$defaults = array();

		foreach ($dimensions as $section) {
			foreach ($section['dimensions'] as $dim_key => $dim) {
				$defaults[$dim_key] = $dim['default'];
			}
		}

		return $defaults;
	}

	/**
	 * Get all dimension keys
	 *
	 * @return array List of dimension key names
	 */
	public static function get_dimension_keys()
	{
		$dimensions = self::get_dimensions();
		$keys = array();

		foreach ($dimensions as $section) {
			$keys = array_merge($keys, array_keys($section['dimensions']));
		}

		return $keys;
	}

	/**
	 * Validate a CSS dimension value
	 *
	 * Accepts: px, rem, em, %, vw, vh, vmin, vmax, auto, inherit, initial, unset
	 * Examples: "100%", "1200px", "80vw", "20rem", "auto"
	 *
	 * @param string $value Dimension value to validate
	 * @return string|false Sanitized value or false if invalid
	 */
	public static function sanitize_dimension($value)
	{
		if (empty($value) || !is_string($value)) {
			return false;
		}

		$value = trim($value);

		// Allow CSS keywords
		$keywords = array('auto', 'inherit', 'initial', 'unset', 'none', 'max-content', 'min-content', 'fit-content');
		if (in_array(strtolower($value), $keywords, true)) {
			return strtolower($value);
		}

		// Allow numeric values with units: px, rem, em, %, vw, vh, vmin, vmax, ch, ex
		// Pattern: optional minus sign, number (with optional decimal), unit
		$pattern = '/^-?(\d+\.?\d*|\.\d+)(px|rem|em|%|vw|vh|vmin|vmax|ch|ex)$/i';
		if (preg_match($pattern, $value)) {
			return strtolower($value);
		}

		// Allow calc() expressions (basic validation)
		if (preg_match('/^calc\(.+\)$/i', $value)) {
			// Only allow safe characters in calc()
			$inner = preg_replace('/^calc\(|\)$/i', '', $value);
			if (preg_match('/^[\d\s\.\+\-\*\/\(\)%pxremvwvhminmax]+$/i', $inner)) {
				return $value;
			}
		}

		return false;
	}

	/**
	 * Sanitize an array of dimension values
	 *
	 * @param array $dimensions Associative array of dimension_key => value
	 * @return array Sanitized dimensions (invalid/empty values removed)
	 */
	public static function sanitize_dimensions($dimensions)
	{
		if (!is_array($dimensions)) {
			return array();
		}

		$valid_keys = self::get_dimension_keys();
		$sanitized = array();

		foreach ($dimensions as $key => $value) {
			// Only accept known dimension keys
			if (!in_array($key, $valid_keys, true)) {
				continue;
			}

			// Skip empty values (will use CSS defaults)
			if (empty($value)) {
				continue;
			}

			$clean = self::sanitize_dimension($value);
			if (false !== $clean) {
				$sanitized[$key] = $clean;
			}
		}

		return $sanitized;
	}

	/**
	 * Merge saved dimensions with defaults (only for non-empty saved values)
	 *
	 * @param array $saved_dimensions Saved dimension values
	 * @return array Complete dimension set
	 */
	public static function merge_with_defaults($saved_dimensions)
	{
		if (empty($saved_dimensions) || !is_array($saved_dimensions)) {
			return array();
		}

		// We don't merge with defaults - empty means use CSS defaults
		return $saved_dimensions;
	}
}
