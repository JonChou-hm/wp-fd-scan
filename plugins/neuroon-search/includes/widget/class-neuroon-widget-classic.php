<?php
/**
 * Classic WordPress Widget
 *
 * Provides a WP_Widget for use in widget areas (sidebars, footers).
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Search_Classic_Widget extends WP_Widget
{
	const COLOR_PRIMARIO_POR_DEFECTO = '#0e7490';


	public function __construct()
	{
		parent::__construct(
			'neuroon_search_widget',
			__('Neuroon Search', 'neuroon-search'),
			array(
				'description' => __('Semantic search widget for your WooCommerce store.', 'neuroon-search'),
				'classname' => 'widget_neuroon_search',
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Output the widget content on the frontend.
	 *
	 * Re-validates all options at render time to prevent XSS from modified widget data.
	 *
	 *
	 * @param array $args     Display arguments including 'before_title', 'after_title', etc.
	 * @param array $instance Settings for the current widget instance.
	 */
	public function widget($args, $instance)
	{
		$title = !empty($instance['title']) ? $instance['title'] : '';
		$title = apply_filters('widget_title', $title, $instance, $this->id_base);

		// Whitelist validation for enum values (defense in depth)
		$allowed_themes = array('auto', 'light', 'dark');
		$allowed_locales = array('auto', 'es', 'en');
		$allowed_layouts = array('full', 'compact', 'minimal', 'icon');

		$theme = !empty($instance['theme']) ? sanitize_text_field($instance['theme']) : 'auto';
		$theme = in_array($theme, $allowed_themes, true) ? $theme : 'auto';

		$locale = !empty($instance['locale']) ? sanitize_text_field($instance['locale']) : 'auto';
		$locale = in_array($locale, $allowed_locales, true) ? $locale : 'auto';

		$layout = !empty($instance['layout']) ? sanitize_text_field($instance['layout']) : 'compact';
		$layout = in_array($layout, $allowed_layouts, true) ? $layout : 'compact';

		// Validate hex color
		$primary_color = !empty($instance['primary_color']) ? sanitize_hex_color($instance['primary_color']) : self::COLOR_PRIMARIO_POR_DEFECTO;
		$primary_color = $primary_color ?: self::COLOR_PRIMARIO_POR_DEFECTO;

		// Validate results per page range (min=1 to match Widget_Config)
		$results_per_page = !empty($instance['results_per_page']) ? absint($instance['results_per_page']) : 20;
		$results_per_page = max(1, min(50, $results_per_page));

		$widget_args = array(
			'theme' => $theme,
			'locale' => $locale,
			'layout' => $layout,
			'placeholder' => !empty($instance['placeholder']) ? sanitize_text_field($instance['placeholder']) : '',
			'primary_color' => $primary_color,
			'show_filters' => self::flag($instance, 'show_filters'),
			'show_voice' => self::flag($instance, 'show_voice'),
			'show_image' => self::flag($instance, 'show_image'),
			'show_ai' => self::flag($instance, 'show_ai'),
			'show_comparison' => self::flag($instance, 'show_comparison'),
			'show_prices' => self::flag($instance, 'show_prices'),
			'show_brands' => self::flag($instance, 'show_brands'),
			'show_suggestions' => self::flag($instance, 'show_suggestions'),
			'results_per_page' => $results_per_page,
		);

		$html = Neuroon_Widget_Manager::render($widget_args);
		if ('' === $html) {
			return;
		}

		echo wp_kses_post($args['before_widget']);

		if ($title) {
			echo wp_kses_post($args['before_title']) . esc_html($title) . wp_kses_post($args['after_title']);
		}

		echo wp_kses( $html, Neuroon_Widget_Manager::get_allowed_html() );

		echo wp_kses_post($args['after_widget']);
	}

	private static function flag($instance, $key)
	{
		return isset($instance[$key]) ? (bool) $instance[$key] : true;
	}

	public function form($instance)
	{
		$defaults = array(
			'title' => '',
			'theme' => 'auto',
			'locale' => 'auto',
			'layout' => 'compact',
			'placeholder' => '',
			'primary_color' => self::COLOR_PRIMARIO_POR_DEFECTO,
			'show_filters' => true,
			'show_voice' => true,
			'show_image' => true,
			'show_ai' => true,
			'show_comparison' => true,
			'show_prices' => true,
			'show_brands' => true,
			'show_suggestions' => true,
			'results_per_page' => 20,
		);

		$instance = wp_parse_args((array) $instance, $defaults);
		?>

		<p>
			<label for="<?php echo esc_attr($this->get_field_id('title')); ?>">
				<?php esc_html_e('Title:', 'neuroon-search'); ?>
			</label>
			<input class="widefat" id="<?php echo esc_attr($this->get_field_id('title')); ?>"
				name="<?php echo esc_attr($this->get_field_name('title')); ?>" type="text"
				value="<?php echo esc_attr($instance['title']); ?>">
		</p>

		<p>
			<label for="<?php echo esc_attr($this->get_field_id('theme')); ?>">
				<?php esc_html_e('Theme:', 'neuroon-search'); ?>
			</label>
			<select class="widefat" id="<?php echo esc_attr($this->get_field_id('theme')); ?>"
				name="<?php echo esc_attr($this->get_field_name('theme')); ?>">
				<option value="auto" <?php selected($instance['theme'], 'auto'); ?>>
					<?php esc_html_e('Auto (follows system)', 'neuroon-search'); ?>
				</option>
				<option value="light" <?php selected($instance['theme'], 'light'); ?>>
					<?php esc_html_e('Light', 'neuroon-search'); ?>
				</option>
				<option value="dark" <?php selected($instance['theme'], 'dark'); ?>>
					<?php esc_html_e('Dark', 'neuroon-search'); ?>
				</option>
			</select>
		</p>

		<p>
			<label for="<?php echo esc_attr($this->get_field_id('locale')); ?>">
				<?php esc_html_e('Language:', 'neuroon-search'); ?>
			</label>
			<select class="widefat" id="<?php echo esc_attr($this->get_field_id('locale')); ?>"
				name="<?php echo esc_attr($this->get_field_name('locale')); ?>">
				<option value="auto" <?php selected($instance['locale'], 'auto'); ?>>
					<?php esc_html_e('Automatic (site language)', 'neuroon-search'); ?>
				</option>
				<option value="es" <?php selected($instance['locale'], 'es'); ?>>
					<?php esc_html_e('Spanish', 'neuroon-search'); ?>
				</option>
				<option value="en" <?php selected($instance['locale'], 'en'); ?>>
					<?php esc_html_e('English', 'neuroon-search'); ?>
				</option>
			</select>
		</p>

		<p>
			<label for="<?php echo esc_attr($this->get_field_id('layout')); ?>">
				<?php esc_html_e('Layout:', 'neuroon-search'); ?>
			</label>
			<select class="widefat" id="<?php echo esc_attr($this->get_field_id('layout')); ?>"
				name="<?php echo esc_attr($this->get_field_name('layout')); ?>">
				<option value="compact" <?php selected($instance['layout'], 'compact'); ?>>
					<?php esc_html_e('Compact (recommended for sidebars)', 'neuroon-search'); ?>
				</option>
				<option value="minimal" <?php selected($instance['layout'], 'minimal'); ?>>
					<?php esc_html_e('Minimal', 'neuroon-search'); ?>
				</option>
				<option value="full" <?php selected($instance['layout'], 'full'); ?>>
					<?php esc_html_e('Full', 'neuroon-search'); ?>
				</option>
				<option value="icon" <?php selected($instance['layout'], 'icon'); ?>>
					<?php esc_html_e('Icon only', 'neuroon-search'); ?>
				</option>
			</select>
		</p>

		<p>
			<label for="<?php echo esc_attr($this->get_field_id('placeholder')); ?>">
				<?php esc_html_e('Placeholder:', 'neuroon-search'); ?>
			</label>
			<input class="widefat" id="<?php echo esc_attr($this->get_field_id('placeholder')); ?>"
				name="<?php echo esc_attr($this->get_field_name('placeholder')); ?>" type="text"
				value="<?php echo esc_attr($instance['placeholder']); ?>"
				placeholder="<?php echo esc_attr__('Search products...', 'neuroon-search'); ?>">
		</p>

		<p>
			<label for="<?php echo esc_attr($this->get_field_id('primary_color')); ?>">
				<?php esc_html_e('Primary Color:', 'neuroon-search'); ?>
			</label>
			<input class="widefat" id="<?php echo esc_attr($this->get_field_id('primary_color')); ?>"
				name="<?php echo esc_attr($this->get_field_name('primary_color')); ?>" type="text"
				value="<?php echo esc_attr($instance['primary_color']); ?>" pattern="#[a-fA-F0-9]{6}" placeholder="#0e7490">
			<small><?php printf(
				/* translators: %s: example hex colour code */
				esc_html__('Hex color code (e.g., %s)', 'neuroon-search'),
				esc_html(self::COLOR_PRIMARIO_POR_DEFECTO)
			); ?></small>
		</p>

		<p>
			<label for="<?php echo esc_attr($this->get_field_id('results_per_page')); ?>">
				<?php esc_html_e('Results Per Page:', 'neuroon-search'); ?>
			</label>
			<input class="widefat" id="<?php echo esc_attr($this->get_field_id('results_per_page')); ?>"
				name="<?php echo esc_attr($this->get_field_name('results_per_page')); ?>" type="number" min="5" max="50"
				step="5" value="<?php echo esc_attr($instance['results_per_page']); ?>">
		</p>

		<fieldset class="neuroon-widget-fieldset">
			<legend>
				<?php esc_html_e('Search Features', 'neuroon-search'); ?>
			</legend>

			<p>
				<input type="checkbox" id="<?php echo esc_attr($this->get_field_id('show_suggestions')); ?>"
					name="<?php echo esc_attr($this->get_field_name('show_suggestions')); ?>" value="1" <?php checked($instance['show_suggestions']); ?>>
				<label for="<?php echo esc_attr($this->get_field_id('show_suggestions')); ?>">
					<?php esc_html_e('Search Suggestions', 'neuroon-search'); ?>
				</label>
			</p>

			<p>
				<input type="checkbox" id="<?php echo esc_attr($this->get_field_id('show_filters')); ?>"
					name="<?php echo esc_attr($this->get_field_name('show_filters')); ?>" value="1" <?php checked($instance['show_filters']); ?>>
				<label for="<?php echo esc_attr($this->get_field_id('show_filters')); ?>">
					<?php esc_html_e('Show Filters', 'neuroon-search'); ?>
				</label>
			</p>

			<p>
				<input type="checkbox" id="<?php echo esc_attr($this->get_field_id('show_voice')); ?>"
					name="<?php echo esc_attr($this->get_field_name('show_voice')); ?>" value="1" <?php checked($instance['show_voice']); ?>>
				<label for="<?php echo esc_attr($this->get_field_id('show_voice')); ?>">
					<?php esc_html_e('Voice Search', 'neuroon-search'); ?>
				</label>
			</p>

			<p>
				<input type="checkbox" id="<?php echo esc_attr($this->get_field_id('show_image')); ?>"
					name="<?php echo esc_attr($this->get_field_name('show_image')); ?>" value="1" <?php checked($instance['show_image']); ?>>
				<label for="<?php echo esc_attr($this->get_field_id('show_image')); ?>">
					<?php esc_html_e('Image Search', 'neuroon-search'); ?>
				</label>
			</p>

			<p>
				<input type="checkbox" id="<?php echo esc_attr($this->get_field_id('show_ai')); ?>"
					name="<?php echo esc_attr($this->get_field_name('show_ai')); ?>" value="1" <?php checked($instance['show_ai']); ?>>
				<label for="<?php echo esc_attr($this->get_field_id('show_ai')); ?>">
					<?php esc_html_e('AI Assistant', 'neuroon-search'); ?>
				</label>
			</p>

			<p>
				<input type="checkbox" id="<?php echo esc_attr($this->get_field_id('show_comparison')); ?>"
					name="<?php echo esc_attr($this->get_field_name('show_comparison')); ?>" value="1" <?php checked($instance['show_comparison']); ?>>
				<label for="<?php echo esc_attr($this->get_field_id('show_comparison')); ?>">
					<?php esc_html_e('Product Comparison', 'neuroon-search'); ?>
				</label>
			</p>
		</fieldset>

		<fieldset class="neuroon-widget-fieldset">
			<legend>
				<?php esc_html_e('Display Options', 'neuroon-search'); ?>
			</legend>

			<p>
				<input type="checkbox" id="<?php echo esc_attr($this->get_field_id('show_prices')); ?>"
					name="<?php echo esc_attr($this->get_field_name('show_prices')); ?>" value="1" <?php checked($instance['show_prices']); ?>>
				<label for="<?php echo esc_attr($this->get_field_id('show_prices')); ?>">
					<?php esc_html_e('Show Prices', 'neuroon-search'); ?>
				</label>
			</p>

			<p>
				<input type="checkbox" id="<?php echo esc_attr($this->get_field_id('show_brands')); ?>"
					name="<?php echo esc_attr($this->get_field_name('show_brands')); ?>" value="1" <?php checked($instance['show_brands']); ?>>
				<label for="<?php echo esc_attr($this->get_field_id('show_brands')); ?>">
					<?php esc_html_e('Show Brands', 'neuroon-search'); ?>
				</label>
			</p>
		</fieldset>

		<?php if (!Neuroon_Widget_Token::is_valid_config()): ?>
			<div class="neuroon-notice-v2 neuroon-notice-v2--warning">
				<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('lock') ); ?>
				<div class="neuroon-notice-v2-content">
					<p>
						<strong><?php esc_html_e('Note:', 'neuroon-search'); ?></strong>
						<?php esc_html_e('Domain verification required.', 'neuroon-search'); ?>
						<a href="<?php echo esc_url(admin_url('admin.php?page=neuroon-search&tab=settings')); ?>">
							<?php esc_html_e('Configure', 'neuroon-search'); ?>
						</a>
					</p>
				</div>
			</div>
		<?php endif; ?>

		<?php
	}

	public function update($new_instance, $old_instance)
	{
		$instance = array();

		$instance['title'] = sanitize_text_field($new_instance['title']);
		$instance['theme'] = sanitize_text_field($new_instance['theme']);
		$instance['locale'] = sanitize_text_field($new_instance['locale']);
		$instance['layout'] = sanitize_text_field($new_instance['layout']);
		$instance['placeholder'] = sanitize_text_field($new_instance['placeholder']);

		// Validate primary color
		$primary_color = sanitize_text_field($new_instance['primary_color']);
		if (preg_match('/^#[a-fA-F0-9]{6}$/', $primary_color)) {
			$instance['primary_color'] = $primary_color;
		} else {
			$instance['primary_color'] = self::COLOR_PRIMARIO_POR_DEFECTO;
		}

		// Validate results per page
		$results_per_page = absint($new_instance['results_per_page']);
		$instance['results_per_page'] = max(5, min(50, $results_per_page));

		// Checkboxes - not set means unchecked
		$instance['show_filters'] = !empty($new_instance['show_filters']);
		$instance['show_voice'] = !empty($new_instance['show_voice']);
		$instance['show_image'] = !empty($new_instance['show_image']);
		$instance['show_ai'] = !empty($new_instance['show_ai']);
		$instance['show_comparison'] = !empty($new_instance['show_comparison']);
		$instance['show_prices'] = !empty($new_instance['show_prices']);
		$instance['show_brands'] = !empty($new_instance['show_brands']);
		$instance['show_suggestions'] = !empty($new_instance['show_suggestions']);

		return $instance;
	}
}

class Neuroon_Widget_Classic
{

	public static function init()
	{
		add_action('widgets_init', array(__CLASS__, 'register_widget'));
	}

	public static function register_widget()
	{
		register_widget('Neuroon_Search_Classic_Widget');
	}
}
