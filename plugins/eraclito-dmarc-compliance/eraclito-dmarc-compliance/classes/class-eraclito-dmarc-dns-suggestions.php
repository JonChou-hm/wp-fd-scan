<?php
/**
 * Classe per generare suggerimenti di configurazione DNS
 *
 * @package    Eraclito_DMARC
 * @subpackage Eraclito_DMARC/includes
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Genera suggerimenti per la configurazione DNS (SPF, DKIM, DMARC)
 */
class Eraclito_DMARC_DNS_Suggestions {

	/**
	 * Dominio da analizzare
	 *
	 * @var string
	 */
	private $domain;

	/**
	 * Selettore DKIM
	 *
	 * @var string
	 */
	private $selector;

	/**
	 * Email per i report DMARC
	 *
	 * @var string
	 */
	private $report_email;

	/**
	 * Indirizzo IP del server
	 *
	 * @var string
	 */
	private $server_ip;

	/**
	 * Chiavi DKIM generate temporaneamente (se necessario)
	 *
	 * @var array|null
	 */
	private $temp_generated_keys = null;

	/**
	 * Costruttore
	 */
	public function __construct() {
		$this->domain       = get_option( 'eraclito_dcp_DIKIM_domain', '' );
		$this->selector     = get_option( 'eraclito_dcp_DKIM_selector', 'default' );
		$this->report_email = get_option( 'eraclito_dcp_Sender', '' );
		$this->server_ip    = $this->get_server_ip();
	}

	/**
	 * Ottiene l'IP del server
	 *
	 * @return string
	 */
	private function get_server_ip() {
		// Prova diversi metodi per ottenere l'IP del server
		if ( ! empty( $_SERVER['SERVER_ADDR'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) );
		}

		// Fallback: usa gethostbyname
		$domain = ! empty( $this->domain ) ? $this->domain : wp_parse_url( get_site_url(), PHP_URL_HOST );
		$ip     = gethostbyname( $domain );

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Genera tutti i suggerimenti DNS
	 *
	 * @return array Array con tutti i suggerimenti
	 */
	public function generate_all_suggestions() {
		$checker = new Eraclito_DMARC_DNS_Checker();
		$current = $checker->check_all_records();

		// Verifica se la chiave privata esiste ed è valida
		$private_key_string = get_option( 'eraclito_dcp_DKIM_private_string', '' );
		$generated_keys     = null;

		// Genera una nuova coppia di chiavi se:
		// 1. Non c'è una chiave privata
		// 2. La chiave è troppo corta (< 100 caratteri = probabilmente corrotta o di test)
		// 3. Il DKIM non è presente o non è valido nel DNS
		$needs_new_keys = empty( $private_key_string )
			|| strlen( $private_key_string ) < 100
			|| ! $current['dkim']['present']
			|| ! $current['dkim']['valid'];

		if ( $needs_new_keys ) {
			$generated_keys = $this->generate_rsa_keypair();
			// Salva temporaneamente per usarle nei metodi successivi
			$this->temp_generated_keys = $generated_keys;
		}

		// Genera i suggerimenti (ora possono usare $this->temp_generated_keys se necessario)
		$dkim_suggestion = $this->generate_dkim_suggestion( $current['dkim'] );
		$public_key      = $this->generate_dkim_public_key();

		return array(
			'domain'          => $this->domain,
			'server_ip'       => $this->server_ip,
			'spf'             => $this->generate_spf_suggestion( $current['spf'] ),
			'dkim'            => $dkim_suggestion,
			'dmarc'           => $this->generate_dmarc_suggestion( $current['dmarc'] ),
			'public_key'      => $public_key,
			'generated_keys'  => $generated_keys, // Nuova coppia di chiavi se generate
			'has_private_key' => ! empty( $private_key_string ),
		);
	}

	/**
	 * Genera suggerimento per il record SPF
	 *
	 * @param array $current_spf Record SPF corrente.
	 * @return array
	 */
	private function generate_spf_suggestion( $current_spf ) {
		$suggestion = array(
			'status'       => '',
			'title'        => '',
			'description'  => '',
			'record_name'  => '@',
			'record_type'  => 'TXT',
			'record_value' => '',
			'current'      => $current_spf['record'],
			'action'       => '',
			'priority'     => '',
		);

		if ( ! $current_spf['present'] ) {
			// SPF non presente
			$spf_value = $this->build_spf_record();

			$suggestion['status']       = 'missing';
			$suggestion['title']        = __( 'SPF Record Missing', 'eraclito-dmarc-compliance' );
			$suggestion['description']  = __( 'The SPF record is essential to prevent spoofing of your email. It authorizes which servers may send email for your domain.', 'eraclito-dmarc-compliance' );
			$suggestion['record_value'] = $spf_value;
			$suggestion['action']       = __( 'Add this TXT record to your DNS', 'eraclito-dmarc-compliance' );
			$suggestion['priority']     = 'high';

		} elseif ( ! $current_spf['valid'] ) {
			// SPF presente ma non valido
			$spf_value = $this->improve_spf_record( $current_spf['record'] );

			$suggestion['status']       = 'invalid';
			$suggestion['title']        = __( 'SPF Record Needs Improvement', 'eraclito-dmarc-compliance' );
			$suggestion['description']  = __( 'The current SPF record may not include all authorized servers.', 'eraclito-dmarc-compliance' );
			$suggestion['record_value'] = $spf_value;
			$suggestion['action']       = __( 'Edit the existing TXT record', 'eraclito-dmarc-compliance' );
			$suggestion['priority']     = 'medium';

		} else {
			// SPF OK
			$suggestion['status']       = 'ok';
			$suggestion['title']        = __( 'SPF Record Correct', 'eraclito-dmarc-compliance' );
			$suggestion['description']  = __( 'Your SPF record is configured correctly.', 'eraclito-dmarc-compliance' );
			$suggestion['record_value'] = $current_spf['record'];
			$suggestion['action']       = __( 'No action needed', 'eraclito-dmarc-compliance' );
			$suggestion['priority']     = 'none';
		}

		return $suggestion;
	}

	/**
	 * Costruisce un record SPF base
	 *
	 * @return string
	 */
	private function build_spf_record() {
		$parts = array( 'v=spf1' );

		// Aggiungi IP del server se disponibile
		if ( ! empty( $this->server_ip ) ) {
			if ( filter_var( $this->server_ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
				$parts[] = 'ip4:' . $this->server_ip;
			} elseif ( filter_var( $this->server_ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
				$parts[] = 'ip6:' . $this->server_ip;
			}
		}

		// Aggiungi il dominio
		if ( ! empty( $this->domain ) ) {
			$parts[] = 'a:' . $this->domain;
		}

		// Include comune per email hosting
		$parts[] = 'include:_spf.google.com';

		// Policy finale
		$parts[] = '~all';

		return implode( ' ', $parts );
	}

	/**
	 * Migliora un record SPF esistente
	 *
	 * @param string $current Record SPF corrente.
	 * @return string
	 */
	private function improve_spf_record( $current ) {
		// Se il record termina con +all, cambialo in ~all o -all
		if ( strpos( $current, '+all' ) !== false ) {
			$current = str_replace( '+all', '~all', $current );
		}

		// Assicurati che includa il server attuale
		if ( ! empty( $this->server_ip ) && strpos( $current, $this->server_ip ) === false ) {
			$current = str_replace( ' ~all', ' ip4:' . $this->server_ip . ' ~all', $current );
			$current = str_replace( ' -all', ' ip4:' . $this->server_ip . ' -all', $current );
		}

		return $current;
	}

	/**
	 * Genera suggerimento per il record DKIM
	 *
	 * @param array $current_dkim Record DKIM corrente.
	 * @return array
	 */
	private function generate_dkim_suggestion( $current_dkim ) {
		$suggestion = array(
			'status'       => '',
			'title'        => '',
			'description'  => '',
			'record_name'  => $this->selector . '._domainkey',
			'record_type'  => 'TXT',
			'record_value' => '',
			'current'      => $current_dkim['record'],
			'action'       => '',
			'priority'     => '',
		);

		if ( ! $current_dkim['present'] ) {
			// DKIM non presente
			$dkim_value = $this->build_dkim_record();

			$suggestion['status']       = 'missing';
			$suggestion['title']        = __( 'DKIM Record Missing', 'eraclito-dmarc-compliance' );
			$suggestion['description']  = __( 'The DKIM record digitally signs your emails, ensuring they were not altered in transit.', 'eraclito-dmarc-compliance' );
			$suggestion['record_value'] = $dkim_value;
			$suggestion['action']       = __( 'Add this TXT record to your DNS', 'eraclito-dmarc-compliance' );
			$suggestion['priority']     = 'high';

		} elseif ( ! $current_dkim['valid'] ) {
			// DKIM presente ma chiavi non corrispondono
			$dkim_value = $this->build_dkim_record();

			$suggestion['status']       = 'invalid';
			$suggestion['title']        = __( 'DKIM Record Invalid', 'eraclito-dmarc-compliance' );
			$suggestion['description']  = __( 'The public key in DNS does not match the configured private key. Update the record with the correct key.', 'eraclito-dmarc-compliance' );
			$suggestion['record_value'] = $dkim_value;
			$suggestion['action']       = __( 'Edit the existing TXT record', 'eraclito-dmarc-compliance' );
			$suggestion['priority']     = 'high';

		} else {
			// DKIM OK
			$suggestion['status']       = 'ok';
			$suggestion['title']        = __( 'DKIM Record Correct', 'eraclito-dmarc-compliance' );
			$suggestion['description']  = __( 'Your DKIM record is configured correctly and the keys match.', 'eraclito-dmarc-compliance' );
			$suggestion['record_value'] = $current_dkim['record'];
			$suggestion['action']       = __( 'No action needed', 'eraclito-dmarc-compliance' );
			$suggestion['priority']     = 'none';
		}

		return $suggestion;
	}

	/**
	 * Costruisce un record DKIM dalla chiave privata
	 *
	 * @return string
	 */
	private function build_dkim_record() {
		// Prima prova a usare le chiavi generate temporaneamente
		if ( ! empty( $this->temp_generated_keys['public'] ) ) {
			return 'v=DKIM1; k=rsa; p=' . $this->temp_generated_keys['public'];
		}

		// Altrimenti usa la chiave pubblica generata dalla chiave privata salvata
		$public_key = $this->generate_dkim_public_key();

		if ( empty( $public_key ) ) {
			return __( 'First configure the private key in Settings', 'eraclito-dmarc-compliance' );
		}

		return 'v=DKIM1; k=rsa; p=' . $public_key;
	}

	/**
	 * Genera la chiave pubblica dalla chiave privata
	 *
	 * @return string
	 */
	public function generate_dkim_public_key() {
		// Usa le chiavi generate temporaneamente se disponibili
		if ( ! empty( $this->temp_generated_keys['public'] ) ) {
			return $this->temp_generated_keys['public'];
		}

		// Altrimenti usa la chiave privata salvata nelle opzioni
		$private_key_string = get_option( 'eraclito_dcp_DKIM_private_string', '' );

		if ( empty( $private_key_string ) ) {
			return '';
		}

		// Formatta la chiave privata
		$private_key_pem = "-----BEGIN RSA PRIVATE KEY-----\n" . $private_key_string . "\n-----END RSA PRIVATE KEY-----\n";

		// Ottiene la risorsa della chiave privata
		$private_key = @openssl_pkey_get_private( $private_key_pem );

		if ( ! $private_key ) {
			return '';
		}

		// Estrae i dettagli della chiave
		$key_details = openssl_pkey_get_details( $private_key );

		if ( ! $key_details || ! isset( $key_details['key'] ) ) {
			return '';
		}

		// Estrae la chiave pubblica
		$public_key_pem = $key_details['key'];

		// Rimuove gli header e footer PEM
		$public_key_pem = str_replace( "-----BEGIN PUBLIC KEY-----\n", '', $public_key_pem );
		$public_key_pem = str_replace( "\n-----END PUBLIC KEY-----\n", '', $public_key_pem );
		$public_key_pem = str_replace( "\n", '', $public_key_pem );

		// Libera la risorsa
		if ( is_resource( $private_key ) ) {
			openssl_free_key( $private_key );
		}

		return $public_key_pem;
	}

	/**
	 * Genera una nuova coppia di chiavi RSA (privata e pubblica)
	 *
	 * @return array Array con 'private' e 'public' keys, o false in caso di errore
	 */
	public function generate_rsa_keypair() {
		// Configurazione per la generazione della chiave
		$config = array(
			'private_key_bits' => 2048,
			'private_key_type' => OPENSSL_KEYTYPE_RSA,
		);

		// Genera la coppia di chiavi
		$res = openssl_pkey_new( $config );

		if ( ! $res ) {
			return false;
		}

		// Estrae la chiave privata
		$private_key_pem = '';
		openssl_pkey_export( $res, $private_key_pem );

		// Estrae la chiave pubblica
		$key_details    = openssl_pkey_get_details( $res );
		$public_key_pem = $key_details['key'];

		// Formatta le chiavi per il plugin
		// Rimuove header/footer dalla chiave privata
		$private_clean = str_replace( "-----BEGIN PRIVATE KEY-----\n", '', $private_key_pem );
		$private_clean = str_replace( "-----BEGIN RSA PRIVATE KEY-----\n", '', $private_clean );
		$private_clean = str_replace( "\n-----END PRIVATE KEY-----\n", '', $private_clean );
		$private_clean = str_replace( "\n-----END RSA PRIVATE KEY-----\n", '', $private_clean );
		$private_clean = str_replace( "\n", '', $private_clean );

		// Rimuove header/footer dalla chiave pubblica
		$public_clean = str_replace( "-----BEGIN PUBLIC KEY-----\n", '', $public_key_pem );
		$public_clean = str_replace( "\n-----END PUBLIC KEY-----\n", '', $public_clean );
		$public_clean = str_replace( "\n", '', $public_clean );

		// Libera la risorsa
		if ( is_resource( $res ) ) {
			openssl_free_key( $res );
		}

		return array(
			'private'     => $private_clean,
			'public'      => $public_clean,
			'private_pem' => $private_key_pem,
			'public_pem'  => $public_key_pem,
		);
	}

	/**
	 * Genera suggerimento per il record DMARC
	 *
	 * @param array $current_dmarc Record DMARC corrente.
	 * @return array
	 */
	private function generate_dmarc_suggestion( $current_dmarc ) {
		$suggestion = array(
			'status'       => '',
			'title'        => '',
			'description'  => '',
			'record_name'  => '_dmarc',
			'record_type'  => 'TXT',
			'record_value' => '',
			'current'      => $current_dmarc['record'],
			'action'       => '',
			'priority'     => '',
		);

		if ( ! $current_dmarc['present'] ) {
			// DMARC non presente
			$dmarc_value = $this->build_dmarc_record();

			$suggestion['status']       = 'missing';
			$suggestion['title']        = __( 'DMARC Record Missing', 'eraclito-dmarc-compliance' );
			$suggestion['description']  = __( 'The DMARC record tells receiving servers how to handle emails that fail SPF or DKIM checks. You will also receive reports about emails sent on your behalf.', 'eraclito-dmarc-compliance' );
			$suggestion['record_value'] = $dmarc_value;
			$suggestion['action']       = __( 'Add this TXT record to your DNS', 'eraclito-dmarc-compliance' );
			$suggestion['priority']     = 'high';

		} elseif ( $current_dmarc['improvement'] ) {
			// DMARC presente ma da migliorare
			$dmarc_value = $this->improve_dmarc_record( $current_dmarc['record'] );

			$suggestion['status']       = 'warning';
			$suggestion['title']        = __( 'DMARC Record Needs Improvement', 'eraclito-dmarc-compliance' );
			$suggestion['description']  = __( 'The DMARC record can be tightened for better security. We recommend using p=reject and configuring the report addresses.', 'eraclito-dmarc-compliance' );
			$suggestion['record_value'] = $dmarc_value;
			$suggestion['action']       = __( 'Edit the existing TXT record', 'eraclito-dmarc-compliance' );
			$suggestion['priority']     = 'medium';

		} else {
			// DMARC OK
			$suggestion['status']       = 'ok';
			$suggestion['title']        = __( 'DMARC Record Correct', 'eraclito-dmarc-compliance' );
			$suggestion['description']  = __( 'Your DMARC record is configured correctly with the recommended policies.', 'eraclito-dmarc-compliance' );
			$suggestion['record_value'] = $current_dmarc['record'];
			$suggestion['action']       = __( 'No action needed', 'eraclito-dmarc-compliance' );
			$suggestion['priority']     = 'none';
		}

		return $suggestion;
	}

	/**
	 * Costruisce un record DMARC
	 *
	 * @return string
	 */
	private function build_dmarc_record() {
		$email = ! empty( $this->report_email ) ? $this->report_email : 'postmaster@' . $this->domain;

		$parts = array(
			'v=DMARC1',
			'p=quarantine', // Inizia con quarantine, poi passare a reject
			'sp=quarantine',
			'pct=100',
			'rua=mailto:' . $email,
			'ruf=mailto:' . $email,
			'fo=1',
			'adkim=r',
			'aspf=r',
		);

		return implode( '; ', $parts );
	}

	/**
	 * Migliora un record DMARC esistente
	 *
	 * @param string $current Record DMARC corrente.
	 * @return string
	 */
	private function improve_dmarc_record( $current ) {
		$email = ! empty( $this->report_email ) ? $this->report_email : 'postmaster@' . $this->domain;

		// Parse del record corrente
		$parts = array();
		$items = explode( ';', $current );

		foreach ( $items as $item ) {
			$item = trim( $item );
			if ( empty( $item ) ) {
				continue;
			}

			$kv = explode( '=', $item, 2 );
			if ( count( $kv ) === 2 ) {
				$parts[ trim( $kv[0] ) ] = trim( $kv[1] );
			}
		}

		// Migliora le policy
		if ( ! isset( $parts['p'] ) || $parts['p'] === 'none' ) {
			$parts['p'] = 'quarantine';
		}

		if ( ! isset( $parts['sp'] ) || $parts['sp'] === 'none' ) {
			$parts['sp'] = 'quarantine';
		}

		// Aggiungi email per report se mancanti
		if ( ! isset( $parts['rua'] ) ) {
			$parts['rua'] = 'mailto:' . $email;
		}

		if ( ! isset( $parts['ruf'] ) ) {
			$parts['ruf'] = 'mailto:' . $email;
		}

		// Ricostruisce il record
		$result = array();
		foreach ( $parts as $key => $value ) {
			$result[] = $key . '=' . $value;
		}

		return implode( '; ', $result );
	}
}
