<?php
/**
 * Classe per la gestione della firma DKIM delle email
 *
 * @package    Eraclito_DMARC
 * @subpackage Eraclito_DMARC/includes
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Gestisce l'applicazione della firma DKIM alle email in uscita
 */
class Eraclito_DMARC_DKIM_Handler {

	/**
	 * Istanza singleton
	 *
	 * @var Eraclito_DMARC_DKIM_Handler
	 */
	private static $instance = null;

	/**
	 * Costruttore privato
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Ottiene l'istanza singleton
	 *
	 * @return Eraclito_DMARC_DKIM_Handler
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Inizializza gli hooks
	 */
	private function init_hooks() {
		add_action( 'phpmailer_init', array( $this, 'configure_phpmailer' ) );
	}

	/**
	 * Configura PHPMailer con i parametri DKIM
	 *
	 * @param PHPMailer $phpmailer Istanza di PHPMailer.
	 */
	public function configure_phpmailer( $phpmailer ) {
		// Verifica che la firma sia abilitata
		if ( get_option( 'eraclito_dcp_firma_abilitata' ) !== 'true' ) {
			return;
		}

		// Ottiene i parametri DKIM
		$sender            = get_option( 'eraclito_dcp_Sender', '' );
		$domain            = get_option( 'eraclito_dcp_DIKIM_domain', '' );
		$private_key       = get_option( 'eraclito_dcp_DKIM_private_string', '' );
		$selector          = get_option( 'eraclito_dcp_DKIM_selector', '' );
		$identity          = get_option( 'eraclito_dcp_DKIM_identity', '' );

		// Verifica che tutti i parametri siano presenti
		if ( empty( $sender ) || empty( $domain ) || empty( $private_key ) || empty( $selector ) ) {
			return;
		}

		// Configura PHPMailer
		$phpmailer->Sender = $sender;
		$phpmailer->DKIM_domain = $domain;
		$phpmailer->DKIM_private_string = $this->format_private_key( $private_key );
		$phpmailer->DKIM_selector = $selector;
		$phpmailer->DKIM_passphrase = '';
		$phpmailer->DKIM_identity = ! empty( $identity ) ? $identity : $sender;
	}

	/**
	 * Formatta la chiave privata in formato PEM
	 *
	 * @param string $private_key Chiave privata.
	 * @return string Chiave privata in formato PEM
	 */
	private function format_private_key( $private_key ) {
		return "-----BEGIN RSA PRIVATE KEY-----\n" . $private_key . "\n-----END RSA PRIVATE KEY-----\n";
	}
}
