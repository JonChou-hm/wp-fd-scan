<?php // phpcs:ignore Class file names should be based on the class name with "class-" prepended.
/**
 * Class-api.
 *
 * @package WPEXT_Dealpulse
 */
// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The parent class of all api class of this plugin.
 *
 * @link       https://wpextender.dev/
 * @since      1.0.0
 *
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/includes/api
 */

/**
 * The common variables and methods of api of the plugin.
 *
 * Define namespace, vresion and other common properties and methods.
 *
 * @package    WPEXT_Dealpulse
 * @subpackage WPEXT_Dealpulse/includes/api
 * @author     wpextender
 */
if ( ! class_exists( 'WPEXT_DEALPULSE_Api' ) ) {

	/**
	 * WPEXT_DEALPULSE_Api
	 *
	 * @package WPEXT_Dealpulse
	 * @since 1.0.1
	 */
	class WPEXT_DEALPULSE_Api extends WP_REST_Controller {

		/**
		 * Rest route namespace.
		 *
		 * @var WPEXT_DEALPULSE_Api
		 */
		public $namespace = 'wpext-dealpulse/';

		/**
		 * Rest route version.
		 *
		 * @var WPEXT_DEALPULSE_Api
		 */
		public $version = 'v1';

		/**
		 * Whether the controller supports batching.
		 *
		 * @since 1.0.0
		 * @var array
		 */
		protected $allow_batch = array( 'v1' => true );

		/**
		 * Table name.
		 *
		 * @var string
		 */
		public $type;

		/**
		 * Constructor
		 *
		 * @since    1.0.0
		 */
		public function __construct() {}

		/**
		 * Initialize the class
		 */
		public function run() {
			/*Custom Rest Routes*/
			add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		}

		/**
		 * Gets an instance of this object.
		 * Prevents duplicate instances which avoid artefacts and improves performance.
		 *
		 * @static
		 * @access public
		 * @return object
		 * @since 1.0.1
		 */
		public static function get_instance() {
			// Store the instance locally to avoid private static replication.
			/**
			 * @var mixed Summary.
			 */
			static $instance = null;

			// Only run these methods if they haven't been ran previously.
			if ( null === $instance ) {

				$instance = new self();
			}

			// Always return the instance.
			return $instance;
		}

		/**
		 * Throw error on object clone
		 *
		 * The whole idea of the singleton design pattern is that there is a single
		 * Object therefore, we don't want the object to be cloned.
		 *
		 * @access public
		 * @return void
		 * @since 1.0.0
		 */
		public function __clone() {
			// Cloning instances of the class is forbidden.
			_doing_it_wrong( __FUNCTION__, esc_html__( 'Cheatin&#8217; huh?', 'dealpulse' ), '1.0.0' );
		}

		/**
		 * Disable unserializing of the class
		 *
		 * @access public
		 * @return void
		 * @since 1.0.0
		 */
		public function __wakeup() {
			// Unserializing instances of the class is forbidden.
			_doing_it_wrong( __FUNCTION__, esc_html__( 'Cheatin&#8217; huh?', 'dealpulse' ), '1.0.0' );
		}
	}
}
