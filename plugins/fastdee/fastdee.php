<?php
/**
 * Plugin Name: Fastdee<em>!</em>
 * Plugin URI: http://fastdee.com/?ref=wp-admin-plugins.php
 * Description: Com o plugin Fastdee! Afiliados podem realizar a importação automatizada de ofertas da Lomadee. E também buscar Cupons comissionados.
 * Version: 2.7.9
 * Author: Lucas Mendes Mota da Fonseca
 * Author URI: http://devlucasmendes.com
 * Requires at least: 4.4
 * Tested up to: 4.9.1
 *
 * O senhor é meu pastor e nada me faltará. Salmo 23.
 *
 * Todos os direitos desse plugin foram reservados por seus idealizadores.
 * Qualquer idenficação de cópia, plágio e/ou divulgação do mesmo sem as devidas
 * autorizações dos idealizadores, será resolvida judiciamente em um tribunal.
 *
 * @package Fastdee
 * @category Core
 * @author devlucasmendes
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! class_exists( 'Fastdee' ) ) {

	final class Fastdee {

		public $version = '2.7.9';

		protected static $_instance = null;
		private $fd_util = null;
		private $fd_ofertas = null;
		private $fd_coupons = null;
		private $fd_update = null;
		private $fd_import_page = null;
		private $fd_plugin_main_page = null;
		private $fd_options_page = null;
		private $fd_coupons_page = null;
		private $fd_learn_page = null;
		private $fd_update_page = null;

		/**
		 * Globals
		 *
		 * $fd_arrNotificacoes array Notificacoes do Fastdee
		 */

		public static function instance() {
			if ( is_null( self::$_instance ) ) {
				self::$_instance = new self();
			}

			return self::$_instance;
		}

		public function __clone() {
			_doing_it_wrong( __FUNCTION__, esc_html( 'Cheatin&#8217; huh?' ), '2.1' );
		}

		public function __wakeup() {
			_doing_it_wrong( __FUNCTION__, esc_html( 'Cheatin&#8217; huh?' ), '2.1' );
		}

		public function __construct() {
			$this->define_constants();
			$this->includes();
			$this->init_hooks();

			do_action( 'fastdee_loaded' );
		}

		private function define_constants() {
			$this->define( 'FASTDEE_DIR_PATH', $this->plugin_path() );
			$this->define( 'FASTDEE_URL', $this->plugin_url() );
			$this->define( 'FASTDEE_SLUG', 'fastdee' );
			$this->define( 'FASTDEE_VERSION', $this->version );
			$this->define( 'FASTDEE_APP_TOKEN', '1510930263100ac55cf1f' );
		}

		private function define( $name, $value ) {
			if ( ! defined( $name ) ) {
				define( $name, $value );
			}
		}

		public function includes() {

			/**
			 * Dependencies
			 */
			include_once FASTDEE_DIR_PATH . '/includes/libraries/alv2/alv2.php';
			include_once FASTDEE_DIR_PATH . '/includes/libraries/fdcom/fdcom.php';
			include_once FASTDEE_DIR_PATH . '/includes/libraries/debuglib.php';

			/**
			 * Core classes.
			 */
			include_once FASTDEE_DIR_PATH . '/includes/core/class-fd-base.php';
			include_once FASTDEE_DIR_PATH . '/includes/core/class-fd-options.php';
			include_once FASTDEE_DIR_PATH . '/includes/core/class-fd-pages.php';
			include_once FASTDEE_DIR_PATH . '/includes/core/class-fd-util.php';#
			include_once FASTDEE_DIR_PATH . '/includes/core/class-fd-ofertas.php';
			include_once FASTDEE_DIR_PATH . '/includes/core/class-fd-img-handler.php';
			include_once FASTDEE_DIR_PATH . '/includes/core/class-fd-coupons.php';
			include_once FASTDEE_DIR_PATH . '/includes/core/class-fd-update.php';
			include_once FASTDEE_DIR_PATH . '/includes/core/class-fd-wc-taxonomy-store.php';

			/**
			 * Pages
			 */
			include_once FASTDEE_DIR_PATH . '/includes/pages/class-fd-plugin-main-page.php';
			include_once FASTDEE_DIR_PATH . '/includes/pages/class-fd-options-page.php';
			include_once FASTDEE_DIR_PATH . '/includes/pages/class-fd-import-page.php';
			include_once FASTDEE_DIR_PATH . '/includes/pages/class-fd-coupons-page.php';
			include_once FASTDEE_DIR_PATH . '/includes/pages/class-fd-learn-page.php';
			include_once FASTDEE_DIR_PATH . '/includes/pages/class-fd-update-page.php';

		}

		private function init_hooks() {
			add_action( 'init', array( $this, 'init' ), 0 );
		}

		public function init() {
			// Load Class Instances
			// Core
			$this->fd_util    = new FdUtil;
			$this->fd_options    = new FdOptions;
			$this->fd_ofertas = new FdOfertas;
			$this->fd_coupons = new FdCoupons;
			$this->fd_update  = new FdUpdate;
			$this->fd_wc_taxonomy_lojas = new FDWCTaxonomyStore;

			// Pages
			$this->fd_plugin_main_page = new FdPluginMainPage;
			$this->fd_import_page      = new FdImportPage;
			$this->fd_coupons_page     = new FdCouponsPage;
			$this->fd_update_page      = new FdUpdatePage( $this->fd_update );
			$this->fd_options_page     = new FdOptionsPage;
			$this->fd_learn_page       = new FdLearnPage;

			do_action('fastdee_init_after');

			//Show Notifications
			//TODO colocar em um lugar (criar uma classe de notificacoes)
			add_action( 'admin_notices', array( $this->fd_util, 'fd_admin_notice_dependencies_error' ), 9 );
			add_action( 'admin_notices', array( $this->fd_util, 'getNotificacoes' ), 21 );
		}

		public function plugin_url() {
			return untrailingslashit( plugins_url( '/', __FILE__ ) );
		}

		public function plugin_path() {
			return untrailingslashit( plugin_dir_path( __FILE__ ) );
		}
	}

}

function FD() {
	return Fastdee::instance();
}

$GLOBALS['fastdee'] = FD();
