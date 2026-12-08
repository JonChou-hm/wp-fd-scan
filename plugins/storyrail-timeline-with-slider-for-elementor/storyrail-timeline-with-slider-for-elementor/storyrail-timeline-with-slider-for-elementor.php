<?php
/**
 * Plugin Name:       Storyrail Timeline with Slider for Elementor
 * Description:       A responsive timeline widget with a content slider for Elementor. Horizontal or vertical layout, with an accordion on mobile.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  elementor
 * Author:            Meshwa Bhavsar
 * Author URI:        https://profiles.wordpress.org/meshwa10/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       storyrail-timeline-with-slider-for-elementor
 * Elementor tested up to: 4.4
 *
 * @package Storyrail_Timeline_With_Slider
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

define( 'STORYRAIL_VERSION', '1.0.0' );
define( 'STORYRAIL_FILE', __FILE__ );
define( 'STORYRAIL_PATH', plugin_dir_path( __FILE__ ) );
define( 'STORYRAIL_URL', plugin_dir_url( __FILE__ ) );
define( 'STORYRAIL_MIN_ELEMENTOR', '3.5.0' );
define( 'STORYRAIL_MIN_PHP', '7.4' );

/**
 * Main plugin class (singleton).
 */
final class Storyrail_Plugin {

	/**
	 * Single instance.
	 *
	 * @var Storyrail_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return Storyrail_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	/**
	 * Initialize the plugin after all plugins are loaded.
	 *
	 * @return void
	 */
	public function init() {
		// Check the PHP version.
		if ( version_compare( PHP_VERSION, STORYRAIL_MIN_PHP, '<' ) ) {
			add_action( 'admin_notices', array( $this, 'notice_min_php' ) );
			return;
		}

		// Check that Elementor is active.
		if ( ! did_action( 'elementor/loaded' ) ) {
			add_action( 'admin_notices', array( $this, 'notice_missing_elementor' ) );
			return;
		}

		// Check the Elementor version.
		if ( ! defined( 'ELEMENTOR_VERSION' ) || version_compare( ELEMENTOR_VERSION, STORYRAIL_MIN_ELEMENTOR, '<' ) ) {
			add_action( 'admin_notices', array( $this, 'notice_min_elementor' ) );
			return;
		}

		add_action( 'elementor/elements/categories_registered', array( $this, 'register_category' ) );
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );
	}

	/**
	 * Register a custom widget category in the Elementor panel.
	 *
	 * @param \Elementor\Elements_Manager $elements_manager Elements manager.
	 * @return void
	 */
	public function register_category( $elements_manager ) {
		$elements_manager->add_category(
			'storyrail-elements',
			array(
				'title' => esc_html__( 'Storyrail Timeline', 'storyrail-timeline-with-slider-for-elementor' ),
				'icon'  => 'eicon-time-line',
			)
		);
	}

	/**
	 * Register the widget.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Widgets manager.
	 * @return void
	 */
	public function register_widgets( $widgets_manager ) {
		require_once STORYRAIL_PATH . 'includes/class-storyrail-widget.php';
		$widgets_manager->register( new \Storyrail_Widget() );
	}

	/**
	 * Register (not enqueue) the front-end assets. Elementor enqueues them
	 * only on pages where the widget is actually used.
	 *
	 * @return void
	 */
	public function register_assets() {
		wp_register_style(
			'storyrail-timeline',
			STORYRAIL_URL . 'assets/css/storyrail-timeline.css',
			array(),
			STORYRAIL_VERSION
		);

		wp_register_script(
			'storyrail-timeline',
			STORYRAIL_URL . 'assets/js/storyrail-timeline.js',
			array(),
			STORYRAIL_VERSION,
			true
		);
	}

	/**
	 * Print a warning notice on the Dashboard and Plugins screens only.
	 *
	 * @param string $message      Message HTML (already escaped, only <strong> allowed).
	 * @param string $action_url   Optional button URL.
	 * @param string $action_label Optional button label.
	 * @return void
	 */
	private function print_notice( $message, $action_url = '', $action_label = '' ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! current_user_can( 'activate_plugins' ) || ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'plugins-network' ), true ) ) {
			return;
		}

		echo '<div class="notice notice-warning is-dismissible"><p>';
		echo wp_kses( $message, array( 'strong' => array() ) );
		echo '</p>';

		if ( '' !== $action_url ) {
			printf(
				'<p><a href="%1$s" class="button button-primary">%2$s</a></p>',
				esc_url( $action_url ),
				esc_html( $action_label )
			);
		}

		echo '</div>';
	}

	/**
	 * Admin notice: Elementor is missing or inactive.
	 *
	 * @return void
	 */
	public function notice_missing_elementor() {
		$file  = 'elementor/elementor.php';
		$url   = '';
		$label = '';

		if ( file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
			if ( current_user_can( 'activate_plugin', $file ) ) {
				$url   = wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $file ) ), 'activate-plugin_' . $file );
				$label = __( 'Activate Elementor', 'storyrail-timeline-with-slider-for-elementor' );
			}
		} elseif ( current_user_can( 'install_plugins' ) ) {
			$url   = wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=elementor' ), 'install-plugin_elementor' );
			$label = __( 'Install Elementor', 'storyrail-timeline-with-slider-for-elementor' );
		}

		$this->print_notice(
			sprintf(
				/* translators: 1: plugin name, 2: Elementor */
				esc_html__( '%1$s requires %2$s to be installed and activated.', 'storyrail-timeline-with-slider-for-elementor' ),
				'<strong>' . esc_html__( 'Storyrail Timeline with Slider for Elementor', 'storyrail-timeline-with-slider-for-elementor' ) . '</strong>',
				'<strong>' . esc_html__( 'Elementor', 'storyrail-timeline-with-slider-for-elementor' ) . '</strong>'
			),
			$url,
			$label
		);
	}

	/**
	 * Admin notice: Elementor version is too old.
	 *
	 * @return void
	 */
	public function notice_min_elementor() {
		$this->print_notice(
			sprintf(
				/* translators: 1: plugin name, 2: Elementor, 3: required version */
				esc_html__( '%1$s requires %2$s version %3$s or greater.', 'storyrail-timeline-with-slider-for-elementor' ),
				'<strong>' . esc_html__( 'Storyrail Timeline with Slider for Elementor', 'storyrail-timeline-with-slider-for-elementor' ) . '</strong>',
				'<strong>' . esc_html__( 'Elementor', 'storyrail-timeline-with-slider-for-elementor' ) . '</strong>',
				esc_html( STORYRAIL_MIN_ELEMENTOR )
			)
		);
	}

	/**
	 * Admin notice: PHP version is too old.
	 *
	 * @return void
	 */
	public function notice_min_php() {
		$this->print_notice(
			sprintf(
				/* translators: 1: plugin name, 2: PHP, 3: required version */
				esc_html__( '%1$s requires %2$s version %3$s or greater.', 'storyrail-timeline-with-slider-for-elementor' ),
				'<strong>' . esc_html__( 'Storyrail Timeline with Slider for Elementor', 'storyrail-timeline-with-slider-for-elementor' ) . '</strong>',
				'<strong>PHP</strong>',
				esc_html( STORYRAIL_MIN_PHP )
			)
		);
	}
}

Storyrail_Plugin::instance();
