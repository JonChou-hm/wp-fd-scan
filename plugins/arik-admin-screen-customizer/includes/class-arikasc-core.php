<?php
/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      2.0.0
 * @package    Arik_Admin_Screen_Customizer
 * @subpackage Arik_Admin_Screen_Customizer/includes
 * @author     Arik IT <helpwcblog@gmail.com>
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The core plugin class.
 */
final class Arik_Admin_Screen_Customizer_Core {

	/**
	 * The single instance of the class.
	 *
	 * @since  2.0.0
	 * @access private
	 * @var    Arik_Admin_Screen_Customizer_Core|null
	 */
	private static $_instance = null; // phpcs:ignore PSR2.Classes.PropertyDeclaration.Underscore

	/**
	 * The plugin options.
	 *
	 * @since  2.0.0
	 * @access public
	 * @var    array
	 */
	public $options = [];

	/**
	 * The settings page handler.
	 *
	 * @since  2.0.2
	 * @access public
	 * @var    ArikASC_Settings_Page|null
	 */
	public $settings_page = null;

	/**
	 * The features handler.
	 *
	 * @since  2.0.2
	 * @access public
	 * @var    ArikASC_Features|null
	 */
	public $features = null;

	/**
	 * Main instance.
	 *
	 * Ensures only one instance of the class is loaded or can be loaded.
	 *
	 * @since  2.0.0
	 * @static
	 * @return Arik_Admin_Screen_Customizer_Core Main instance.
	 */
	public static function instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Constructor.
	 *
	 * @since 2.0.0
	 */
	private function __construct() {
		$this->load_dependencies();
		$this->options = $this->read_options();
		$this->maybe_upgrade();
		$this->init_plugin();
	}

	/**
	 * Prevent cloning of the instance.
	 *
	 * @since 2.0.2
	 */
	private function __clone() {}

	/**
	 * Prevent unserializing of the instance.
	 *
	 * @since 2.0.2
	 */
	public function __wakeup() {
		_doing_it_wrong( __FUNCTION__, esc_html__( 'Unserializing this class is not allowed.', 'arik-admin-screen-customizer' ), '2.0.2' );
	}

	/**
	 * Reads the stored options, guarding against a corrupted value.
	 *
	 * @since  2.0.2
	 * @access private
	 * @return array
	 */
	private function read_options() {
		$options = get_option( ARIKASC_OPTION_NAME, [] );
		return is_array( $options ) ? $options : [];
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * @since  2.0.0
	 * @access private
	 */
	private function load_dependencies() {
		require_once ARIKASC_PLUGIN_PATH . 'includes/class-arikasc-fields.php';
		require_once ARIKASC_PLUGIN_PATH . 'includes/class-arikasc-settings-page.php';
		require_once ARIKASC_PLUGIN_PATH . 'includes/class-arikasc-features.php';
	}

	/**
	 * Runs the upgrade routine when the stored version is out of date.
	 *
	 * Existing settings are never overwritten - only keys that have never
	 * been saved before receive their registered default.
	 *
	 * @since  2.0.2
	 * @access private
	 */
	private function maybe_upgrade() {
		$stored = get_option( 'arikasc_version', '' );
		if ( ARIKASC_VERSION === $stored ) {
			return;
		}

		$defaults = [
			'login_bg_color'           => '#F0F0F1',
			'login_form_bg_color'      => '#ffffff',
			'login_form_border_color'  => '#c3c4c7',
			'login_form_border_width'  => 1,
			'login_form_border_radius' => 4,
		];

		$changed = false;
		foreach ( $defaults as $key => $value ) {
			if ( ! array_key_exists( $key, $this->options ) ) {
				$this->options[ $key ] = $value;
				$changed               = true;
			}
		}

		if ( $changed ) {
			update_option( ARIKASC_OPTION_NAME, $this->options );
		}

		update_option( 'arikasc_version', ARIKASC_VERSION );
	}

	/**
	 * Initialize the plugin classes.
	 *
	 * @since  2.0.0
	 * @access private
	 */
	private function init_plugin() {
		if ( is_admin() ) {
			$this->settings_page = new ArikASC_Settings_Page( $this->options );
		}
		$this->features = new ArikASC_Features( $this->get_all_options() );
	}

	/**
	 * Get all saved options.
	 *
	 * @since  2.0.0
	 * @return array The array of options.
	 */
	public function get_all_options() {
		return $this->options;
	}

	/**
	 * Get a single saved option.
	 *
	 * @since  2.0.2
	 * @param  string $key     The option key.
	 * @param  mixed  $default The value returned when nothing is stored.
	 * @return mixed
	 */
	public function get_option( $key, $default = null ) {
		if ( null === $default ) {
			$default = ArikASC_Fields::default_for( $key );
		}
		if ( ! isset( $this->options[ $key ] ) || '' === $this->options[ $key ] ) {
			return $default;
		}
		return $this->options[ $key ];
	}
}
