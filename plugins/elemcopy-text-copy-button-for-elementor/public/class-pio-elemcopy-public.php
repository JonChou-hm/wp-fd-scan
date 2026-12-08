<?php
/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://pluginable.dev/
 * @since      1.0.0
 *
 * @package    Pio_Elemcopy
 * @subpackage Pio_Elemcopy/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    Pio_Elemcopy
 * @subpackage Pio_Elemcopy/public
 * @author     Pluginable <hello@pluginable.dev>
 */
class Pio_Elemcopy_Public {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string $plugin_name       The name of the plugin.
	 * @param      string $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name = $plugin_name;
		$this->version     = $version;

		add_filter( 'plugin_action_links_' . PIO_ELEMCOPY_PLUGIN_SLUG, array( $this, 'plugin_support_link' ) );
	}

	/**
	 * Add Support link.
	 *
	 * @since    1.0.1
	 * @param    array $links      .
	 */
	public function plugin_support_link( $links ) {

		$settings_link = '<a href="https://wordpress.org/support/plugin/elemcopy-text-copy-button-for-elementor/" target="_blank">Support</a>';
		array_push( $links, $settings_link );

		$purchase_url      = 'https://www.pluginable.dev/plugin/elemcopy-pro/?buyproplugin=true';
			$settings_link = '<a style="font-weight: bold; color: #ff6600;" target="_blank" href="' . $purchase_url . '" class="pd-pro-purchase-lk">Get Pro Version</a>';
			array_push( $links, $settings_link );

		$settings_link = '<a href="https://www.pluginable.dev/contact/?ref=elemcopy-text-copy-button-for-elementor" target="_blank">Customize</a>';
		array_push( $links, $settings_link );

		return $links;
	}

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Pio_Elemcopy_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Pio_Elemcopy_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/pio-elemcopy-public.css?t=' . strtotime( 'now' ), array(), $this->version, 'all' );
	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Pio_Elemcopy_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Pio_Elemcopy_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/pio-elemcopy-public.js?t=' . strtotime( 'now' ), array( 'jquery' ), $this->version, false );
	}
}
