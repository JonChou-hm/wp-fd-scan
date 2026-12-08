<?php
/**
 * @package storzen
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'STZN_Init' ) ) {

	class STZN_Init {

		// instance
		protected static $instance;

		public function __construct() {
			// plugin assets
			add_action( 'wp_enqueue_scripts', array( $this, 'plugin_assets' ), 10 );

			// load plugin dependency files
			$this->load_plugin_dependency_files();
		}

		/**
		 * plugin_assets()
		 * @since 1.0.0
		 */
		public function plugin_assets() {
			$this->load_plugin_css();
			$this->load_plugin_js();
		}

		/**
		 * Google fonts URL helper
		 */
		public static function stzn_fonts_url() {
			$fonts_url    = '';
			$font_families = array();

			if ( 'off' !== esc_html_x( 'on', 'Google font: on or off', 'storzen' ) ) {
				$font_families[] = 'Montserrat:ital,wght@0,100..900;1,100..900&display=swap';
				$font_families[] = 'Roboto:ital,wght@0,100..900;1,100..900&display=swap';
				$query_args       = array(
					'family'  => urlencode( implode( '|', $font_families ) ),
					'display' => 'swap',
				);
				$fonts_url = add_query_arg( $query_args, 'https://fonts.googleapis.com/css2' );
			}

			return esc_url_raw( $fonts_url );
		}

		/**
		 * load plugin css
		 * @since 1.0.0
		 */
		public function load_plugin_css() {
			wp_enqueue_style( 'stzn-font', self::stzn_fonts_url(), array(), STZN_VERSION, 'all' );
			wp_enqueue_style( 'stzn-grid', STZN_CSS . '/bootstrap-grid.css', array(), STZN_VERSION, 'all' );
			wp_enqueue_style( 'stzn-swiper', STZN_CSS . '/swiper-bundle.min.css', array(), STZN_VERSION, 'all' );
			wp_enqueue_style( 'stzn-nice-select', STZN_CSS . '/nice-select.css', array(), STZN_VERSION, 'all' );
			wp_enqueue_style( 'stzn-fontawesome', STZN_CSS . '/all.min.css', array(), STZN_VERSION, 'all' );
			wp_enqueue_style( 'stzn-magnific', STZN_CSS . '/magnific-popup.css', array(), STZN_VERSION, 'all' );
			wp_enqueue_style( 'stzn-main', STZN_CSS . '/main.css', array(), STZN_VERSION, 'all' );
		}

		/**
		 * load plugin js
		 * @since 1.0.0
		 */
		public function load_plugin_js() {
			wp_enqueue_script( 'stzn-owl-carousel', STZN_JS . '/owl.carousel.min.js', array( 'jquery' ), STZN_VERSION, true );
			wp_enqueue_script( 'stzn-imagesloaded', STZN_JS . '/imagesloaded.pkgd.min.js', array( 'jquery' ), STZN_VERSION, true );
			wp_enqueue_script( 'stzn-magnific', STZN_JS . '/magnific.min.js', array( 'jquery' ), STZN_VERSION, true );
			wp_enqueue_script( 'stzn-isotope', STZN_JS . '/isotope.pkgd.min.js', array( 'jquery' ), STZN_VERSION, true );
			wp_enqueue_script( 'stzn-swiper', STZN_JS . '/swiper-bundle.min.js', array( 'jquery' ), STZN_VERSION, true );
			wp_enqueue_script( 'stzn-main', STZN_JS . '/swp-main.js', array( 'jquery' ), STZN_VERSION, true );
			wp_enqueue_script( 'stzn-elementor-script', STZN_JS . '/elementor-script.js', array( 'jquery' ), STZN_VERSION, true );
		}

		/**
		 * load_plugin_dependency_files()
		 * @since 1.0.0
		 */
		public function load_plugin_dependency_files() {
			if ( ! class_exists( 'TGM_Plugin_Activation' ) ) {
				require STZN_ROOT_PATH . 'lib/tgma/activate.php';
			}

			$includes_files = array(
				array(
					'file-name' => 'stzn-elementor-widgets-init',
					'file-path' => STZN_ELEMENTOR,
				),
				array(
					'file-name' => 'functions',
					'file-path' => STZN_INC,
				),
			);

			if ( is_array( $includes_files ) && ! empty( $includes_files ) ) {
				foreach ( $includes_files as $file ) {
					if ( file_exists( $file['file-path'] . '/' . $file['file-name'] . '.php' ) ) {
						require $file['file-path'] . '/' . $file['file-name'] . '.php';
					}
				}
			}
		}
	} // end class

	new STZN_Init();
}
