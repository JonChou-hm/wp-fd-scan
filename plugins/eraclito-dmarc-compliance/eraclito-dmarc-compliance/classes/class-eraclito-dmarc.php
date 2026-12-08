<?php
/**
 * Classe principale del plugin Eraclito DMARC
 *
 * @package    Eraclito_DMARC
 * @subpackage Eraclito_DMARC/includes
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Classe principale che gestisce il plugin
 */
class Eraclito_DMARC {

	/**
	 * Istanza singleton della classe
	 *
	 * @var Eraclito_DMARC
	 */
	private static $instance = null;

	/**
	 * Versione del plugin
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Nome del plugin
	 *
	 * @var string
	 */
	private $plugin_name;

	/**
	 * Path del plugin
	 *
	 * @var string
	 */
	private $plugin_path;

	/**
	 * URL del plugin
	 *
	 * @var string
	 */
	private $plugin_url;

	/**
	 * Costruttore privato per il pattern Singleton
	 */
	private function __construct() {
		$this->version     = ERACLITO_DCP_VERSION;
		$this->plugin_name = 'eraclito-dmarc-compliance';
		$this->plugin_path = plugin_dir_path( dirname( __FILE__ ) );
		$this->plugin_url  = plugin_dir_url( dirname( __FILE__ ) );

		$this->load_dependencies();
		$this->init_hooks();
	}

	/**
	 * Ottiene l'istanza singleton
	 *
	 * @return Eraclito_DMARC
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Carica le dipendenze del plugin
	 */
	private function load_dependencies() {
		// Le classi sono già caricate dal file principale
		// Questo metodo è mantenuto per compatibilità futura
	}

	/**
	 * Inizializza gli hooks del plugin
	 */
	private function init_hooks() {
		if ( is_admin() ) {
			Eraclito_DMARC_Admin::get_instance();
		}

		// Inizializza il DKIM handler solo se la firma è abilitata
		if ( get_option( 'eraclito_dcp_firma_abilitata' ) === 'true' ) {
			Eraclito_DMARC_DKIM_Handler::get_instance();
		}
	}

	/**
	 * Ottiene la versione del plugin
	 *
	 * @return string
	 */
	public function get_version() {
		return $this->version;
	}

	/**
	 * Ottiene il nome del plugin
	 *
	 * @return string
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * Ottiene il path del plugin
	 *
	 * @return string
	 */
	public function get_plugin_path() {
		return $this->plugin_path;
	}

	/**
	 * Ottiene l'URL del plugin
	 *
	 * @return string
	 */
	public function get_plugin_url() {
		return $this->plugin_url;
	}
}
