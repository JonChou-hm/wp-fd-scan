<?php
/**
 * Widget Preview Iframe Handler
 *
 * Renders the real widget in an iframe for admin preview.
 * Uses postMessage API for real-time configuration updates.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Widget_Preview_Iframe
{

	/**
	 * Initialize preview functionality
	 */
	public static function init()
	{
		add_action('wp_ajax_neuroon_preview_page', array(__CLASS__, 'serve_preview_page'));
	}

	/**
	 * Render the preview container with iframe
	 *
	 * @param array $config Current widget configuration
	 * @return string HTML output
	 */
	public static function render($config = array())
	{
		$iframe_url = self::get_preview_url();
		$config_json = wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

		ob_start();
		?>
		<div class="neuroon-preview-container">
			<div class="neuroon-preview-toolbar">
				<button type="button" class="neuroon-refresh-preview"
					title="<?php esc_attr_e('Refresh preview', 'neuroon-search'); ?>">
					<?php echo wp_kses_post( Neuroon_Verification::get_lucide_icon('refresh-cw') ); ?>
					<span><?php esc_html_e('Refresh', 'neuroon-search'); ?></span>
				</button>
			</div>

			<div class="neuroon-iframe-wrapper">
				<div class="neuroon-iframe-loading" role="status" aria-live="polite"
					aria-label="<?php esc_attr_e('Loading widget preview', 'neuroon-search'); ?>">
					<span class="spinner is-active" aria-hidden="true"></span>
					<span><?php esc_html_e('Loading preview...', 'neuroon-search'); ?></span>
				</div>
				<iframe id="neuroon-widget-preview-iframe" src="<?php echo esc_url($iframe_url); ?>"
					class="neuroon-preview-iframe" title="<?php esc_attr_e('Widget Preview', 'neuroon-search'); ?>"
					loading="lazy"></iframe>
			</div>

		</div>

		<div id="neuroon-preview-config" data-config="<?php echo esc_attr( $config_json ); ?>" hidden></div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get the AJAX URL for preview page
	 *
	 * @return string Preview page URL
	 */
	private static function get_preview_url()
	{
		return add_query_arg(
			array(
				'action' => 'neuroon_preview_page',
				'nonce' => wp_create_nonce('neuroon_preview_page'),
			),
			admin_url('admin-ajax.php')
		);
	}

	public static function build_iframe_config($token, array $preview_config, $resolved_theme, array $widget_source)
	{
		return array(
			'debug'            => defined('WP_DEBUG') && WP_DEBUG,
			'token'            => $token,
			'theme'            => $resolved_theme,
			'locale'           => $preview_config['locale'],
			'displayMode'      => $preview_config['display_mode'],
			'resultsPerPage'   => (int) $preview_config['results_per_page'],
			'layout'           => $preview_config['layout'],
			'features'         => $preview_config['features'],
			'styles'           => $preview_config['styles'],
			'widgetScriptUrl'  => $widget_source['script_url'],
			'widgetSriHash'    => $widget_source['sri'],
			'refreshEndpoint'  => admin_url( 'admin-ajax.php?action=neuroon_refresh_token' ),
			'apiUrl'           => preg_replace( '#/api$#', '', neuroon_get_api_url() ),
		);
	}

	/**
	 * Serve the preview page HTML via AJAX
	 */
	public static function serve_preview_page()
	{
		// Verify nonce
		if (!isset($_GET['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['nonce'])), 'neuroon_preview_page')) {
			wp_die(esc_html__('Security check failed', 'neuroon-search'));
		}

		// Require admin capabilities
		if (!current_user_can('manage_options')) {
			wp_die(esc_html__('Insufficient permissions', 'neuroon-search'));
		}

		// Generate token for preview
		$token = '';
		if (class_exists('Neuroon_Widget_Token') && Neuroon_Widget_Token::is_valid_config()) {
			$token_result = Neuroon_Widget_Token::generate();
			if (!is_wp_error($token_result)) {
				$token = $token_result;
			}
		}

		// Get all preview parameters from URL (for realtime preview) or fallback to saved options
		$preview_config = self::get_preview_config();
		$theme = $preview_config['theme'];
		$locale = $preview_config['locale'];

		header('Content-Type: text/html; charset=utf-8');
		header('X-Frame-Options: SAMEORIGIN');

		$body_theme     = $theme === 'auto' ? 'light' : $theme;
		$resolved_theme = $body_theme;
		$widget_source  = Neuroon_Widget_Source::current();

		$iframe_config = self::build_iframe_config($token, $preview_config, $resolved_theme, $widget_source);

		wp_register_style(
			'neuroon-iframe-base',
			NEUROON_PLUGIN_URL . 'assets/css/iframe-base.css',
			array(),
			NEUROON_VERSION
		);
		wp_enqueue_style( 'neuroon-iframe-base' );

		wp_register_script(
			'neuroon-iframe-preview',
			NEUROON_PLUGIN_URL . 'assets/js/iframe-preview.js',
			array(),
			NEUROON_VERSION,
			true
		);
		wp_add_inline_script(
			'neuroon-iframe-preview',
			'window.NeuroonIframeConfig = ' . wp_json_encode( $iframe_config, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP ) . ';',
			'before'
		);
		wp_enqueue_script( 'neuroon-iframe-preview' );
		?>
		<!DOCTYPE html>
		<html lang="<?php echo esc_attr($locale); ?>">

		<head>
			<meta charset="UTF-8">
			<meta name="viewport" content="width=device-width, initial-scale=1.0">
			<title><?php esc_html_e('Widget Preview', 'neuroon-search'); ?></title>
			<?php wp_print_styles( 'neuroon-iframe-base' ); ?>
		</head>

		<body class="<?php echo esc_attr( $body_theme ); ?>-mode">
			<div id="neuroon-search">
				<?php if (empty($token)): ?>
					<div class="preview-message">
						<h2><?php esc_html_e('Configuration Required', 'neuroon-search'); ?></h2>
						<p><?php esc_html_e('Please verify your shop in the Settings tab to enable the widget preview.', 'neuroon-search'); ?>
						</p>
					</div>
				<?php endif; ?>
			</div>
			<div id="neuroon-preview-error" class="preview-script-error">
				<h2><?php esc_html_e('Error loading widget', 'neuroon-search'); ?></h2>
				<p><?php esc_html_e('Could not load the widget script. Please check your connection and try again.', 'neuroon-search'); ?>
				</p>
			</div>
			<?php echo wp_kses( self::sample_section_html($preview_config['layout']), self::sample_allowed_html() ); ?>

			<?php wp_print_scripts( 'neuroon-iframe-preview' ); ?>
		</body>

		</html>
		<?php
		exit;
	}

	/**
	 * Get CDN URL (for external use)
	 *
	 * @return string CDN base URL
	 */
	public static function get_cdn_url()
	{
		return Neuroon_Widget_Source::current()['cdn_base_url'];
	}

	public static function sample_section_html($layout, $has_wc_price = null)
	{
		if (null === $has_wc_price) {
			$has_wc_price = function_exists('wc_price');
		}
		$layout_class = 'list' === $layout ? 'is-list' : 'is-grid';
		$cards = '';
		foreach (self::sample_products() as $product) {
			$cards .= self::render_sample_card($product, $has_wc_price);
		}
		return '<section id="neuroon-preview-samples" class="neuroon-preview-samples ' . $layout_class . '">'
			. '<div class="neuroon-sample-grid" aria-hidden="true">' . $cards . '</div>'
			. '<p class="neuroon-demo-hint">' . esc_html__('Preview with sample data', 'neuroon-search') . '</p>'
			. '</section>';
	}

	private static function render_sample_card($product, $has_wc_price)
	{
		$monogram = '';
		foreach (preg_split('/\s+/', trim($product['name'])) as $word) {
			$monogram .= mb_strtoupper(mb_substr($word, 0, 1));
			if (mb_strlen($monogram) >= 2) {
				break;
			}
		}
		return '<article class="neuroon-sample-card">'
			. '<div class="neuroon-sample-card__media"><span class="neuroon-sample-card__monogram">' . esc_html($monogram) . '</span></div>'
			. '<div class="neuroon-sample-card__body">'
			. '<div class="neuroon-sample-card__meta">' . esc_html($product['category']) . '</div>'
			. '<h4 class="neuroon-sample-card__title">' . esc_html($product['name']) . '</h4>'
			. '<div class="neuroon-sample-card__price">' . self::format_sample_price($product['price'], $has_wc_price) . '</div>'
			. '<div class="neuroon-sample-card__cta"><button type="button" class="neuroon-sample-card__add" disabled tabindex="-1">' . esc_html__('Add to cart', 'neuroon-search') . '</button></div>'
			. '</div>'
			. '</article>';
	}

	private static function sample_products()
	{
		return array(
			array('name' => __('Classic backpack', 'neuroon-search'), 'category' => __('Accessories', 'neuroon-search'), 'price' => 39.9),
			array('name' => __('Ceramic mug', 'neuroon-search'), 'category' => __('Kitchen', 'neuroon-search'), 'price' => 12.5),
			array('name' => __('Desk lamp', 'neuroon-search'), 'category' => __('Office', 'neuroon-search'), 'price' => 24.0),
		);
	}

	private static function format_sample_price($amount, $has_wc_price)
	{
		if ($has_wc_price) {
			return wp_kses_post(wc_price($amount));
		}
		return esc_html(number_format_i18n($amount, 2));
	}

	private static function sample_allowed_html()
	{
		$allowed = wp_kses_allowed_html('post');
		$allowed['section'] = array('id' => true, 'class' => true);
		$allowed['article'] = array('class' => true);
		$allowed['h4'] = array('class' => true);
		$allowed['div'] = array('class' => true, 'aria-hidden' => true);
		$allowed['button'] = array('type' => true, 'class' => true, 'disabled' => true, 'tabindex' => true);
		return $allowed;
	}

	/**
	 * Get preview configuration from URL parameters or saved options
	 *
	 * This method reads all preview_* URL parameters and falls back to saved options.
	 * Used for live preview in admin when user changes settings before saving.
	 *
	 * @return array Preview configuration
	 */
	private static function get_preview_config()
	{
		// Get saved config as defaults
		$saved_config = Neuroon_Widget_Config::get_saved_options();

		// Theme
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
		if (isset($_GET['preview_theme']) && in_array(wp_unslash($_GET['preview_theme']), array('light', 'dark', 'auto'), true)) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
			$theme = sanitize_text_field(wp_unslash($_GET['preview_theme']));
		} else {
			$theme = isset($saved_config['theme']) ? $saved_config['theme'] : 'auto';
		}

		// Locale
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
		if (isset($_GET['preview_locale']) && in_array(wp_unslash($_GET['preview_locale']), Neuroon_Widget_Config::VALID_LOCALES, true)) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
			$locale = sanitize_text_field(wp_unslash($_GET['preview_locale']));
		} else {
			$locale = isset($saved_config['locale']) ? $saved_config['locale'] : 'es';
		}

		// Handle 'auto' locale - resolve to actual locale
		if ('auto' === $locale) {
			$locale = substr(get_locale(), 0, 2);
			if (!in_array($locale, Neuroon_Widget_Config::SUPPORTED_WIDGET_LOCALES, true)) {
				$locale = 'es';
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
		if (isset($_GET['preview_display_mode']) && in_array(wp_unslash($_GET['preview_display_mode']), Neuroon_Widget_Config::VALID_DISPLAY_MODES, true)) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
			$display_mode = sanitize_text_field(wp_unslash($_GET['preview_display_mode']));
		} else {
			$display_mode = isset($saved_config['display_mode']) ? $saved_config['display_mode'] : 'fullscreen';
		}

		// Results per page
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
		if (isset($_GET['preview_results_per_page'])) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
			$results_per_page = absint(wp_unslash($_GET['preview_results_per_page']));
			$results_per_page = max(5, min(50, $results_per_page));
		} else {
			$results_per_page = isset($saved_config['results_per_page']) ? (int) $saved_config['results_per_page'] : 20;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
		$layout_raw = isset($_GET['preview_layout']) ? sanitize_text_field(wp_unslash($_GET['preview_layout'])) : '';
		if (in_array($layout_raw, array('grid', 'list'), true)) {
			$layout = $layout_raw;
		} else {
			$layout = isset($saved_config['layout']) ? $saved_config['layout'] : 'grid';
		}

		// Features (JSON encoded)
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
		if (isset($_GET['preview_features'])) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
			$features_json = sanitize_text_field(wp_unslash($_GET['preview_features']));
			$features = json_decode($features_json, true);
			if (!is_array($features)) {
				$features = array();
			}
			// Defensive sanitization of every decoded feature value. Features are
			// always booleans on the wire; cast strictly so an admin-supplied
			// preview URL cannot inject non-boolean payloads downstream.
			$features = array_map(
				static function ($value) {
					return (bool) $value;
				},
				$features
			);
		} else {
			$features = array();
		}

		// Merge with saved features (preview overrides saved)
		$default_features = array(
			'suggestions' => isset($saved_config['show_suggestions']) ? $saved_config['show_suggestions'] : true,
			'filters' => isset($saved_config['show_filters']) ? $saved_config['show_filters'] : true,
			'voiceSearch' => isset($saved_config['show_voice']) ? $saved_config['show_voice'] : true,
			'imageSearch' => isset($saved_config['show_image']) ? $saved_config['show_image'] : true,
			'aiAssistant' => isset($saved_config['show_ai']) ? $saved_config['show_ai'] : true,
			'comparison' => isset($saved_config['show_comparison']) ? $saved_config['show_comparison'] : true,
			'prices' => isset($saved_config['show_prices']) ? $saved_config['show_prices'] : true,
			'brands' => isset($saved_config['show_brands']) ? $saved_config['show_brands'] : true,
			'clickTrack' => isset($saved_config['click_tracking']) ? $saved_config['click_tracking'] : false,
		);
		$features = array_merge($default_features, $features);

		// Styles (colors + dimensions) - JSON encoded OR fallback to saved
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
		if (isset($_GET['preview_styles'])) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation
			$styles_json = sanitize_text_field(wp_unslash($_GET['preview_styles']));
			$styles = json_decode($styles_json, true);
			if (!is_array($styles)) {
				$styles = array();
			}
			// Sanitize each style value (hex colors and CSS dimensions)
			$styles = self::sanitize_styles($styles);
		} else {
			// Fallback to saved styles when no preview params (initial load)
			$styles = isset($saved_config['styles']) && is_array($saved_config['styles'])
				? $saved_config['styles']
				: array();
		}

		return array(
			'theme' => $theme,
			'locale' => $locale,
			'display_mode' => $display_mode,
			'results_per_page' => $results_per_page,
			'layout' => $layout,
			'features' => $features,
			'styles' => $styles,
		);
	}

	/**
	 * Sanitize style values (hex colors and CSS dimensions)
	 * Supports themed structure: { light: {...}, dark: {...}, cardWidth: "...", ... }
	 *
	 * @param array $styles Raw styles array
	 * @return array Sanitized styles
	 */
	private static function sanitize_styles($styles)
	{
		$sanitized = array();

		foreach ($styles as $key => $value) {
			// Handle themed structure - light/dark contain nested color arrays
			if ('light' === $key || 'dark' === $key) {
				if (is_array($value)) {
					$sanitized[$key] = self::sanitize_flat_styles($value);
				}
				continue;
			}

			// Sanitize flat value (dimensions at root level)
			$sanitized_value = self::sanitize_style_value($key, $value);
			if (null !== $sanitized_value) {
				$sanitized[$sanitized_value['key']] = $sanitized_value['value'];
			}
		}

		return $sanitized;
	}

	/**
	 * Sanitize flat styles array (used for light/dark nested arrays)
	 *
	 * @param array $styles Flat styles array
	 * @return array Sanitized styles
	 */
	private static function sanitize_flat_styles($styles)
	{
		$sanitized = array();

		foreach ($styles as $key => $value) {
			$sanitized_value = self::sanitize_style_value($key, $value);
			if (null !== $sanitized_value) {
				$sanitized[$sanitized_value['key']] = $sanitized_value['value'];
			}
		}

		return $sanitized;
	}

	/**
	 * Sanitize a single style key-value pair
	 *
	 * @param string $key   Style key
	 * @param mixed  $value Style value
	 * @return array|null Array with 'key' and 'value', or null if invalid
	 */
	private static function sanitize_style_value($key, $value)
	{
		// Sanitize key (alphanumeric and camelCase only)
		$key = preg_replace('/[^a-zA-Z0-9]/', '', $key);
		if (empty($key)) {
			return null;
		}

		// Skip non-string values
		if (!is_string($value)) {
			return null;
		}

		// Sanitize value based on type
		$value = trim($value);

		if (preg_match('/^#[a-fA-F0-9]{6}$/', $value) || preg_match('/^#[a-fA-F0-9]{3}$/', $value)) {
			return array('key' => $key, 'value' => strtoupper($value));
		}
		if (preg_match('/^[0-9]+(?:\.[0-9]+)?(?:px|rem|em|%|vh|vw)$/', $value)) {
			return array('key' => $key, 'value' => $value);
		}
		if (preg_match('/^[0-9]+(?:\.[0-9]+)?$/', $value)) {
			return array('key' => $key, 'value' => $value);
		}

		return null;
	}
}
