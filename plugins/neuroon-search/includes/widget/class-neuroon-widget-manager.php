<?php
/**
 * Widget Manager
 *
 * Central orchestrator for all widget rendering and asset management.
 * Handles CDN fallback, error logging, and initialization.
 *
 * @package Neuroon_Search
 */

if (!defined('ABSPATH')) {
	exit;
}

class Neuroon_Widget_Manager
{

	/**
	 * Number of widget instances rendered on current page
	 */
	private static $instance_count = 0;

	private static $emitted_ids = array();

	private static $request_prefix = '';

	/**
	 * Whether assets have been enqueued
	 */
	private static $assets_enqueued = false;

	/**
	 * Whether inline init script has been added
	 */
	private static $inline_config_added = false;

	/**
	 * Initialize the widget manager
	 */
	public static function init()
	{
		add_action('wp_enqueue_scripts', array(__CLASS__, 'register_assets'));
		add_filter('wp_resource_hints', array(__CLASS__, 'add_resource_hints'), 10, 2);
		add_filter('script_loader_tag', array(__CLASS__, 'add_cdn_fallback'), 10, 3);
	}

	/**
	 * Register widget assets
	 */
	public static function register_assets()
	{
		// Widget loads from Neuroon CDN as a SaaS service (similar to Stripe.js or
		// Google Analytics). Site owners may override via 'neuroon_widget_script_url'
		// filter if they self-host the widget bundle.
		$widget_url = Neuroon_Widget_Source::current()['script_url'];

		wp_register_script(
			'neuroon-widget',
			$widget_url,
			array(),
			NEUROON_WIDGET_VERSION,
			array(
				'strategy' => 'defer',
				'in_footer' => true,
			)
		);

		wp_register_style(
			'neuroon-widget-wrapper',
			NEUROON_PLUGIN_URL . 'assets/css/widget-wrapper.css',
			array(),
			NEUROON_VERSION
		);

		// Initializer script — bootstraps widget containers, handles token
		// refresh, fallback UI and WooCommerce cart bridge. Lives in
		// assets/js/widget-init.js, configured via wp_localize_script in
		// enqueue_assets() to satisfy Plugin Directory rules (no inline JS).
		wp_register_script(
			'neuroon-widget-init',
			NEUROON_PLUGIN_URL . 'assets/js/widget-init.js',
			array(),
			NEUROON_VERSION,
			array(
				'in_footer' => true,
			)
		);
	}

	/**
	 * Get the primary CDN URL
	 *
	 * @return string CDN URL
	 */
	public static function get_cdn_url()
	{
		return Neuroon_Widget_Source::current()['cdn_base_url'];
	}

	/**
	 * Add SRI (Subresource Integrity) to CDN script tag
	 *
	 * Security: SRI ensures the widget hasn't been tampered with on the CDN.
	 * If SRI verification fails or the CDN is unreachable, the widget shows an
	 * inline error message via the JS init code (renderFallbackUI). The plugin
	 * does not bundle a local copy of the widget — see readme.txt External
	 * Services section for details.
	 *
	 * @param string $tag    The script tag HTML
	 * @param string $handle The script handle
	 * @param string $src    The script source URL
	 * @return string Modified script tag
	 */
	public static function add_cdn_fallback($tag, $handle, $src)
	{
		if ('neuroon-widget' !== $handle) {
			return $tag;
		}

		$sri_hash = Neuroon_Widget_Source::current()['sri'];
		if (!empty($sri_hash)) {
			$tag = str_replace(
				' src=',
				sprintf(' integrity="%s" crossorigin="anonymous" src=', esc_attr($sri_hash)),
				$tag
			);
			self::log_debug('sri', 'SRI integrity attribute added to widget script');
		} else {
			self::log_debug('sri', 'No SRI hash defined, loading without integrity check');
		}

		return $tag;
	}

	/**
	 * Allowed HTML whitelist for widget render output.
	 *
	 * Used by render_safe() and by shortcode/block callbacks that wrap render()
	 * output through wp_kses() so the Plugin Directory linter recognises the
	 * escape in the callback. The whitelist intentionally covers every tag and
	 * attribute that render() / render_admin_notice() / render_error() emit.
	 *
	 * @return array<string,array<string,bool>>
	 */
	public static function get_allowed_html()
	{
		return array(
			'div'      => array(
				'id'                   => true,
				'class'                => true,
				'style'                => true,
				'data-neuroon-tracking-enabled' => true,
				'data-neuroon-config'  => true,
				'data-neuroon-id'      => true,
			),
			'a'        => array(
				'href'   => true,
				'class'  => true,
				'title'  => true,
				'target' => true,
				'rel'    => true,
			),
			'p'        => array( 'class' => true ),
			'strong'   => array( 'class' => true ),
			'span'     => array( 'class' => true ),
			'svg'      => array(
				'xmlns'             => true,
				'width'             => true,
				'height'            => true,
				'viewbox'           => true,
				'viewBox'           => true,
				'fill'              => true,
				'stroke'            => true,
				'stroke-width'      => true,
				'stroke-linecap'    => true,
				'stroke-linejoin'   => true,
				'class'             => true,
				'aria-hidden'       => true,
				'role'              => true,
			),
			'path'     => array(
				'd'      => true,
				'fill'   => true,
				'stroke' => true,
			),
			'circle'   => array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
			'line'     => array(
				'x1' => true,
				'y1' => true,
				'x2' => true,
				'y2' => true,
			),
			'polyline' => array( 'points' => true ),
			'polygon'  => array( 'points' => true ),
			'rect'     => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
				'ry'     => true,
			),
			'g'        => array( 'transform' => true, 'class' => true ),
		);
	}

	/**
	 * Render a widget instance and pass it through wp_kses() with the widget
	 * whitelist. Use this from any shortcode / block / filter callback whose
	 * return value is echoed by WordPress.
	 *
	 * @param array $atts Widget attributes
	 * @return string Escaped widget HTML
	 */
	public static function render_safe( $atts = array() )
	{
		return wp_kses( self::render( $atts ), self::get_allowed_html() );
	}

	/**
	 * Render a widget instance
	 *
	 * @param array $atts Widget attributes
	 * @return string Widget HTML or empty string on failure
	 */
	public static function render($atts = array())
	{
		// Check configuration
		if (!Neuroon_Widget_Token::is_valid_config() || Neuroon_Widget_Token::store_has_no_gem()) {
			self::log_debug('render', 'Invalid widget configuration');
			if (current_user_can('manage_options')) {
				return self::render_admin_notice();
			}
			return self::render_placeholder();
		}

		// Generate token
		$token = Neuroon_Widget_Token::generate();
		if (is_wp_error($token)) {
			self::log_error('render', $token->get_error_message());
			if (current_user_can('manage_options')) {
				return self::render_error($token->get_error_message());
			}
			return self::render_placeholder();
		}

		self::$instance_count++;
		$instance_id = 'neuroon-widget-' . self::get_request_prefix() . '-' . self::$instance_count;

		$config = Neuroon_Widget_Config::build(Neuroon_Widget_Config::sanitize_atts_layout($atts));

		$custom_id = isset($atts['id']) ? sanitize_html_class($atts['id']) : '';
		if ($custom_id !== '' && preg_match('/^-?\d/', $custom_id)) {
			$custom_id = 'neuroon-' . $custom_id;
		}
		$custom_class = '';
		if ( isset( $atts['class'] ) && $atts['class'] !== '' ) {
			$raw_class = substr( $atts['class'], 0, 100 );
			$classes = array_map( 'sanitize_html_class', explode( ' ', $raw_class ) );
			$custom_class = implode( ' ', array_filter( $classes ) );
		}
		$container_id = self::claim_container_id($custom_id ? $custom_id : $instance_id);

		self::enqueue_assets();

		do_action('neuroon_before_widget_render', $config);

		$js_config = Neuroon_Widget_Config::to_js_config($config, $token);

		$wrapper_class = self::build_wrapper_class($custom_class, $atts, $config);

		// Use safe JSON encoding
		$html = sprintf(
			'<div id="%s" class="%s" data-neuroon-config="%s" data-neuroon-tracking-enabled="%s"></div>',
			esc_attr($container_id),
			esc_attr($wrapper_class),
			esc_attr(Neuroon_Widget_Config::to_safe_json($js_config)),
			esc_attr((Neuroon_Widget_Config::is_tracking_consent_granted() && (bool) get_option('neuroon_widget_click_tracking', true)) ? '1' : '0')
		);

		$html = apply_filters('neuroon_widget_wrapper', $html, $config);

		do_action('neuroon_after_widget_render', $config);

		return apply_filters('neuroon_shortcode_output', $html, $atts);
	}

	private static function build_wrapper_class($custom_class, $atts, $config)
	{
		$wrapper_class = 'neuroon-widget-wrapper';
		if ($custom_class) {
			$wrapper_class .= ' ' . $custom_class;
		}
		$width_layouts = array( 'full', 'compact', 'minimal', 'icon' );
		$container_layout = isset( $atts['layout'] ) && in_array( $atts['layout'], $width_layouts, true )
			? $atts['layout']
			: 'full';
		$wrapper_class .= ' neuroon-layout-' . esc_attr( $container_layout );
		if ( isset( $config['launcher_style'] ) && 'bubble' === $config['launcher_style'] ) {
			$wrapper_class .= ' neuroon-widget-wrapper--bubble';
		}

		return $wrapper_class;
	}

	/**
	 * Enqueue widget assets
	 */
	public static function enqueue_assets()
	{
		if (self::$assets_enqueued) {
			return;
		}

		wp_enqueue_script('neuroon-widget');
		wp_enqueue_style('neuroon-widget-wrapper');

		// Initializer: localize bootstrap data (debug flag, i18n, version)
		// then enqueue. See assets/js/widget-init.js.
		$debug_mode = get_option('neuroon_widget_debug', false) || (defined('WP_DEBUG') && WP_DEBUG);

		wp_localize_script(
			'neuroon-widget-init',
			'neuroonWidgetInit',
			array(
				'debug'   => (bool) $debug_mode,
				'version' => NEUROON_VERSION,
				'i18n'    => array(
					'title'       => __('Search Unavailable', 'neuroon-search'),
					'description' => __('The search widget could not be loaded. Please try again.', 'neuroon-search'),
					'retry'       => __('Retry', 'neuroon-search'),
					'retrying'    => __('Loading...', 'neuroon-search'),
					'cart'        => array(
						'timeout'         => __('Request timed out. Please try again.', 'neuroon-search'),
						'network'         => __('Connection error. Please try again.', 'neuroon-search'),
						'operationFailed' => __('Cart operation failed', 'neuroon-search'),
						'invalidRequest'  => __('Invalid request (AJAX action not registered)', 'neuroon-search'),
					),
				),
			)
		);
		wp_enqueue_script('neuroon-widget-init');

		self::$assets_enqueued = true;
	}


	/**
	 * Add resource hints for performance
	 *
	 * @param array  $hints         Current hints
	 * @param string $relation_type Relation type
	 * @return array Modified hints
	 */
	public static function add_resource_hints($hints, $relation_type)
	{
		if (Neuroon_Widget_Token::store_has_no_gem()) {
			return $hints;
		}

		// Preconnect to API server (widget makes search requests to it)
		if ('preconnect' === $relation_type) {
			$hints[] = array(
				'href' => neuroon_api_origin(neuroon_get_api_url()),
				'crossorigin' => 'anonymous',
			);
		}

		if ('dns-prefetch' === $relation_type) {
			$hints[] = neuroon_api_origin(neuroon_get_api_url());
		}

		return $hints;
	}

	/**
	 * Render placeholder when widget cannot be displayed
	 *
	 * @return string Placeholder HTML
	 */
	private static function render_placeholder()
	{
		return '';
	}

	private static function render_without_search_gem()
	{
		if (!current_user_can('manage_options')) {
			return '';
		}

		$activation_url = add_query_arg(
			array('shopId' => (string) get_option('neuroon_shop_id', '')),
			neuroon_panel_url('/dashboard/gems/search', neuroon_get_api_url())
		);

		return '<span class="neuroon-widget-inactive-notice">'
			. esc_html__('Not active on this store yet', 'neuroon-search')
			. ' · <a href="' . esc_url($activation_url) . '" target="_blank" rel="noopener">'
			. esc_html__('Activate', 'neuroon-search')
			. '</a></span>';
	}

	/**
	 * Render admin notice when configuration is missing
	 *
	 * @return string Admin notice HTML
	 */
	private static function render_admin_notice()
	{
		if (Neuroon_Widget_Token::store_has_no_gem()) {
			return self::render_without_search_gem();
		}

		return sprintf(
			'<div class="neuroon-notice-v2 neuroon-notice-v2--warning">
				%s
				<div class="neuroon-notice-v2-content">
					<p><strong>%s</strong></p>
					<p><a href="%s">%s</a></p>
				</div>
			</div>',
			Neuroon_Verification::get_lucide_icon('alert-triangle'),
			esc_html__('Neuroon Search widget requires domain verification.', 'neuroon-search'),
			esc_url(admin_url('admin.php?page=neuroon-search&tab=settings')),
			esc_html__('Go to settings to verify your domain', 'neuroon-search')
		);
	}

	/**
	 * Render error message for admins
	 *
	 * @param string $message Error message
	 * @return string Error HTML
	 */
	private static function render_error($message)
	{
		return sprintf(
			'<div class="neuroon-widget-error"><strong>%s</strong> %s</div>',
			esc_html__('Widget Error:', 'neuroon-search'),
			esc_html($message)
		);
	}

	/**
	 * Get number of widget instances on current page
	 *
	 * @return int Instance count
	 */
	public static function get_instance_count()
	{
		return self::$instance_count;
	}

	private static function get_request_prefix()
	{
		if ('' === self::$request_prefix) {
			self::$request_prefix = dechex(random_int(0x100000, 0xffffff));
		}

		return self::$request_prefix;
	}

	private static function claim_container_id($container_id)
	{
		$candidate = $container_id;
		$suffix    = 1;
		while (in_array($candidate, self::$emitted_ids, true)) {
			$suffix++;
			$candidate = $container_id . '-' . $suffix;
		}
		self::$emitted_ids[] = $candidate;

		return $candidate;
	}

	/**
	 * Reset manager state (for testing)
	 */
	public static function reset()
	{
		self::$instance_count = 0;
		self::$emitted_ids = array();
		self::$request_prefix = '';
		self::$assets_enqueued = false;
		self::$inline_config_added = false;
	}

	/**
	 * Log an error message
	 *
	 * @param string $context Error context
	 * @param string $message Error message
	 * @param array  $data    Additional data
	 */
	private static function log_error($context, $message, $data = array())
	{
		if (defined('WP_DEBUG') && WP_DEBUG) {
			neuroon_log(sprintf(
				'Neuroon Widget Manager: [%s] %s %s',
				$context,
				$message,
				!empty($data) ? wp_json_encode($data) : ''
			));
		}
	}

	/**
	 * Log a debug message
	 *
	 * @param string $context Debug context
	 * @param string $message Debug message
	 * @param array  $data    Additional data
	 */
	private static function log_debug($context, $message, $data = array())
	{
		$debug_mode = get_option('neuroon_widget_debug', false);

		if ($debug_mode || (defined('WP_DEBUG') && WP_DEBUG)) {
			neuroon_log(sprintf(
				'Neuroon Widget Manager: [DEBUG:%s] %s %s',
				$context,
				$message,
				!empty($data) ? wp_json_encode($data) : ''
			));
		}
	}
}
