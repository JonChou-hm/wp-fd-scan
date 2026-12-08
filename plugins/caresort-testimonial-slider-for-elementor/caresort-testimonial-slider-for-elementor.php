<?php
/**
 * Plugin Name:       Caresort Testimonial Slider for Elementor
 * Plugin URI:        https://www.caresortsolutions.com/plugins/advanced-elementor-testimonial-slider/
 * Description:       A drag-and-drop testimonial widget for Elementor (free version compatible) with star ratings, 5 layout designs, client photo, name, and company logo.
 * Version:           1.0.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Caresort Solutions Pvt. Ltd
 * Author URI:        https://caresortsolutions.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       caresort-testimonial-slider-for-elementor
 * Requires Plugins:  elementor
 * Elementor tested up to: 3.27
 * Elementor Pro tested up to: 3.27
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CRTS_VERSION', '1.0.1' );
define( 'CRTS_PLUGIN_FILE', __FILE__ );
define( 'CRTS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CRTS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CRTS_MIN_ELEMENTOR_VERSION', '3.5.0' );
define( 'CRTS_MIN_PHP_VERSION', '7.4' );

/**
 * Main plugin class.
 *
 * Handles Elementor dependency checks, asset registration,
 * widget category registration, and widget registration.
 */
final class CRTS_Testimonial_Slider {

	/**
	 * Single instance of the class.
	 *
	 * @var CRTS_Testimonial_Slider|null
	 */
	private static $instance = null;

	/**
	 * Instance getter.
	 *
	 * @return CRTS_Testimonial_Slider
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'on_plugins_loaded' ) );
	}

	/**
	 * Fires once Elementor (and all other plugins) are loaded.
	 */
	public function on_plugins_loaded() {

		if ( ! did_action( 'elementor/loaded' ) ) {
			add_action( 'admin_notices', array( $this, 'admin_notice_missing_elementor' ) );
			return;
		}

		if ( ! version_compare( ELEMENTOR_VERSION, CRTS_MIN_ELEMENTOR_VERSION, '>=' ) ) {
			add_action( 'admin_notices', array( $this, 'admin_notice_minimum_elementor_version' ) );
			return;
		}

		if ( version_compare( PHP_VERSION, CRTS_MIN_PHP_VERSION, '<' ) ) {
			add_action( 'admin_notices', array( $this, 'admin_notice_minimum_php_version' ) );
			return;
		}

		// Note: as of WP 4.6, WordPress.org-hosted plugins have their translations
		// loaded automatically, so no load_plugin_textdomain() call is needed here.

		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
		add_action( 'elementor/controls/register', array( $this, 'register_controls' ) );
		add_action( 'elementor/elements/categories_registered', array( $this, 'register_widget_category' ) );
		add_action( 'elementor/frontend/after_enqueue_styles', array( $this, 'enqueue_frontend_styles' ) );
		add_action( 'elementor/frontend/after_register_scripts', array( $this, 'register_frontend_scripts' ) );
		add_action( 'elementor/editor/after_enqueue_styles', array( $this, 'enqueue_editor_styles' ) );
	}

	/**
	 * Register the plugin's custom Elementor controls (e.g. the visual
	 * "Choose Style" thumbnail picker used by the layout setting).
	 *
	 * @param \Elementor\Controls_Manager $controls_manager Elementor controls manager.
	 */
	public function register_controls( $controls_manager ) {
		require_once CRTS_PLUGIN_DIR . 'includes/controls/class-crts-control-style-picker.php';
		$controls_manager->register( new \CRTS_Control_Style_Picker() );
	}

	/**
	 * Register a dedicated category so the widget is easy to find in the Elementor panel.
	 *
	 * @param \Elementor\Elements_Manager $elements_manager Elementor elements manager.
	 */
	public function register_widget_category( $elements_manager ) {
		$elements_manager->add_category(
			'crts-testimonial-slider-category',
			array(
				'title' => esc_html__( 'Testimonial Slider', 'caresort-testimonial-slider-for-elementor' ),
				'icon'  => 'fa fa-quote-right',
			)
		);
	}

	/**
	 * Register the plugin's Elementor widget(s).
	 *
	 * @param \Elementor\Widgcrts_Manager $widgcrts_manager Elementor widgets manager.
	 */
	public function register_widgets( $widgcrts_manager ) {
		require_once CRTS_PLUGIN_DIR . 'includes/widgets/class-crts-testimonial-widget.php';
		$widgcrts_manager->register( new \CRTS_Testimonial_Widget() );
	}

	/**
	 * Register (but do not enqueue) the frontend JS. Elementor widgets enqueue
	 * their own scripts lazily via $this->add_script_depends() per widget instance.
	 */
	public function register_frontend_scripts() {
		wp_register_script(
			'crts-testimonial-slider',
			CRTS_PLUGIN_URL . 'assets/js/testimonial-slider.js',
			array(),
			CRTS_VERSION,
			true
		);
	}

	/**
	 * Enqueue frontend styles used across all layouts.
	 */
	public function enqueue_frontend_styles() {
		wp_enqueue_style(
			'crts-testimonial-slider',
			CRTS_PLUGIN_URL . 'assets/css/testimonial-slider.css',
			array(),
			CRTS_VERSION
		);
	}

	/**
	 * Load the same styles inside the Elementor editor so the preview matches the frontend.
	 */
	public function enqueue_editor_styles() {
		wp_enqueue_style(
			'crts-testimonial-slider',
			CRTS_PLUGIN_URL . 'assets/css/testimonial-slider.css',
			array(),
			CRTS_VERSION
		);

		wp_enqueue_style(
			'crts-editor-style-picker',
			CRTS_PLUGIN_URL . 'assets/css/editor-style-picker.css',
			array(),
			CRTS_VERSION
		);
	}

	/**
	 * Admin notice: Elementor is not installed/active.
	 */
	public function admin_notice_missing_elementor() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}

		$message = sprintf(
			/* translators: 1: Plugin name 2: Elementor */
			esc_html__( '"%1$s" requires "%2$s" to be installed and activated.', 'caresort-testimonial-slider-for-elementor' ),
			'<strong>' . esc_html__( 'Elementor Testimonial Slider', 'caresort-testimonial-slider-for-elementor' ) . '</strong>',
			'<strong>' . esc_html__( 'Elementor', 'caresort-testimonial-slider-for-elementor' ) . '</strong>'
		);

		printf( '<div class="notice notice-warning is-dismissible"><p>%1$s</p></div>', wp_kses_post( $message ) );
	}

	/**
	 * Admin notice: installed Elementor version is too old.
	 */
	public function admin_notice_minimum_elementor_version() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}

		$message = sprintf(
			/* translators: 1: Plugin name 2: Elementor 3: Required version */
			esc_html__( '"%1$s" requires "%2$s" version %3$s or greater.', 'caresort-testimonial-slider-for-elementor' ),
			'<strong>' . esc_html__( 'Elementor Testimonial Slider', 'caresort-testimonial-slider-for-elementor' ) . '</strong>',
			'<strong>' . esc_html__( 'Elementor', 'caresort-testimonial-slider-for-elementor' ) . '</strong>',
			CRTS_MIN_ELEMENTOR_VERSION
		);

		printf( '<div class="notice notice-warning is-dismissible"><p>%1$s</p></div>', wp_kses_post( $message ) );
	}

	/**
	 * Admin notice: PHP version is too old.
	 */
	public function admin_notice_minimum_php_version() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}

		$message = sprintf(
			/* translators: 1: Plugin name 2: PHP 3: Required version */
			esc_html__( '"%1$s" requires "%2$s" version %3$s or greater.', 'caresort-testimonial-slider-for-elementor' ),
			'<strong>' . esc_html__( 'Elementor Testimonial Slider', 'caresort-testimonial-slider-for-elementor' ) . '</strong>',
			'<strong>' . esc_html__( 'PHP', 'caresort-testimonial-slider-for-elementor' ) . '</strong>',
			CRTS_MIN_PHP_VERSION
		);

		printf( '<div class="notice notice-warning is-dismissible"><p>%1$s</p></div>', wp_kses_post( $message ) );
	}
}

CRTS_Testimonial_Slider::instance();
