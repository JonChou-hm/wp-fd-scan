<?php
/**
 * Classe per il controllo dei record DNS (SPF, DKIM, DMARC)
 *
 * @package    Eraclito_DMARC
 * @subpackage Eraclito_DMARC/includes
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Gestisce il controllo dei record DNS
 */
class Eraclito_DMARC_DNS_Checker {

	/**
	 * Dominio da controllare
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
	 * Costruttore
	 */
	public function __construct() {
		$this->domain   = get_option( 'eraclito_dcp_DIKIM_domain', '' );
		$this->selector = get_option( 'eraclito_dcp_DKIM_selector', '' );
	}

	/**
	 * Controlla tutti i record (SPF, DKIM, DMARC)
	 *
	 * @return array Array con i risultati dei controlli
	 */
	public function check_all_records() {
		$results = array(
			'spf'   => array(
				'present' => false,
				'valid'   => false,
				'record'  => '',
				'message' => '',
			),
			'dkim'  => array(
				'present' => false,
				'valid'   => false,
				'record'  => '',
				'message' => '',
			),
			'dmarc' => array(
				'present'     => false,
				'valid'       => false,
				'record'      => '',
				'message'     => '',
				'improvement' => false,
			),
			'nameservers' => array(
				'servers'  => array(),
				'provider' => '',
			),
		);

		if ( strlen( $this->domain ) < 3 ) {
			return $results;
		}

		$results['spf']         = $this->check_spf_record();
		$results['dkim']        = $this->check_dkim_record();
		$results['dmarc']       = $this->check_dmarc_record();
		$results['nameservers'] = $this->get_nameservers();

		// Aggiorna lo stato di abilitazione della firma
		$can_enable = $results['spf']['valid'] && $results['dkim']['valid'] && $results['dmarc']['valid'];
		update_option( 'eraclito_dcp_firma_abilitabile', $can_enable ? 'true' : 'false' );

		return $results;
	}

	/**
	 * Controlla il record SPF
	 *
	 * @return array Risultati del controllo SPF
	 */
	public function check_spf_record() {
		$result = array(
			'present' => false,
			'valid'   => false,
			'record'  => '',
			'message' => '',
		);

		$records = @dns_get_record( $this->domain, DNS_TXT );

		if ( ! $records ) {
			$result['message'] = __( 'Unable to retrieve DNS records', 'eraclito-dmarc-compliance' );
			return $result;
		}

		foreach ( $records as $record ) {
			if ( isset( $record['txt'] ) && substr( $record['txt'], 0, 6 ) === 'v=spf1' ) {
				$result['present'] = true;
				$result['valid']   = true;
				$result['record']  = $record['txt'];
				$result['message'] = __( 'SPF record present and correct', 'eraclito-dmarc-compliance' );
				break;
			}
		}

		if ( ! $result['present'] ) {
			$result['message'] = __( 'No SPF record found', 'eraclito-dmarc-compliance' );
		}

		return $result;
	}

	/**
	 * Controlla il record DKIM
	 *
	 * @return array Risultati del controllo DKIM
	 */
	public function check_dkim_record() {
		$result = array(
			'present' => false,
			'valid'   => false,
			'record'  => '',
			'message' => '',
		);

		if ( empty( $this->selector ) ) {
			$result['message'] = __( 'DKIM selector not configured', 'eraclito-dmarc-compliance' );
			return $result;
		}

		$dkim_domain = $this->selector . '._domainkey.' . $this->domain;
		$records     = @dns_get_record( $dkim_domain, DNS_TXT );

		if ( ! $records ) {
			$result['message'] = __( 'Unable to retrieve DKIM records', 'eraclito-dmarc-compliance' );
			return $result;
		}

		foreach ( $records as $record ) {
			if ( isset( $record['txt'] ) && substr( $record['txt'], 0, 7 ) === 'v=DKIM1' ) {
				$result['present'] = true;
				$result['record']  = $record['txt'];

				// Verifica la corrispondenza delle chiavi
				$keys_match = $this->verify_dkim_keys( $record['txt'] );

				if ( $keys_match ) {
					$result['valid']   = true;
					$result['message'] = __( 'DKIM record present and the keys were verified successfully', 'eraclito-dmarc-compliance' );
				} else {
					$result['message'] = __( 'DKIM record present but the keys do NOT match', 'eraclito-dmarc-compliance' );
				}
				break;
			}
		}

		if ( ! $result['present'] ) {
			$result['message'] = __( 'No DKIM record found', 'eraclito-dmarc-compliance' );
		}

		return $result;
	}

	/**
	 * Verifica la corrispondenza tra chiave pubblica e privata
	 *
	 * @param string $dkim_record Record DKIM contenente la chiave pubblica.
	 * @return bool True se le chiavi corrispondono
	 */
	private function verify_dkim_keys( $dkim_record ) {
		$private_key_option = get_option( 'eraclito_dcp_DKIM_private_string', '' );

		if ( empty( $private_key_option ) ) {
			return false;
		}

		// Estrae la chiave pubblica dal record DKIM
		$pos = strpos( $dkim_record, 'p=' );
		if ( $pos === false ) {
			return false;
		}

		$public_key_b64 = substr( $dkim_record, $pos + 2 );

		// Costruisce le chiavi in formato PEM
		$public_key_pem  = "-----BEGIN PUBLIC KEY-----\n" . $public_key_b64 . "\n-----END PUBLIC KEY-----";
		$private_key_pem = "-----BEGIN RSA PRIVATE KEY-----\n" . $private_key_option . "\n-----END RSA PRIVATE KEY-----\n";

		// Ottiene le risorse delle chiavi
		$private_key = @openssl_pkey_get_private( $private_key_pem );
		$public_key  = @openssl_pkey_get_public( $public_key_pem );

		if ( ! $private_key || ! $public_key ) {
			return false;
		}

		// Test di firma e verifica
		$test_data = 'test to sign';
		$signature = '';

		$signed   = @openssl_sign( $test_data, $signature, $private_key );
		$verified = false;

		if ( $signed ) {
			$verified = @openssl_verify( $test_data, $signature, $public_key ) === 1;
		}

		// Libera le risorse
		if ( is_resource( $private_key ) ) {
			openssl_free_key( $private_key );
		}
		if ( is_resource( $public_key ) ) {
			openssl_free_key( $public_key );
		}

		return $verified;
	}

	/**
	 * Controlla il record DMARC
	 *
	 * @return array Risultati del controllo DMARC
	 */
	public function check_dmarc_record() {
		$result = array(
			'present'     => false,
			'valid'       => true,
			'record'      => '',
			'message'     => '',
			'improvement' => false,
		);

		$dmarc_domain = '_dmarc.' . $this->domain;
		$records      = @dns_get_record( $dmarc_domain, DNS_TXT );

		if ( ! $records ) {
			$result['valid']   = false;
			$result['message'] = __( 'Unable to retrieve DMARC records', 'eraclito-dmarc-compliance' );
			return $result;
		}

		foreach ( $records as $record ) {
			if ( isset( $record['txt'] ) && substr( $record['txt'], 0, 8 ) === 'v=DMARC1' ) {
				$result['present'] = true;
				$result['record']  = $record['txt'];

				// Analizza il record DMARC
				$analysis = $this->analyze_dmarc_record( $record['txt'] );

				$result['improvement'] = $analysis['needs_improvement'];

				if ( $analysis['needs_improvement'] ) {
					$result['message'] = __( 'DMARC record present but can be improved', 'eraclito-dmarc-compliance' );
				} else {
					$result['message'] = __( 'DMARC record present and correct', 'eraclito-dmarc-compliance' );
				}
				break;
			}
		}

		if ( ! $result['present'] ) {
			$result['valid']   = false;
			$result['message'] = __( 'No DMARC record found', 'eraclito-dmarc-compliance' );
		}

		return $result;
	}

	/**
	 * Analizza il record DMARC per identificare possibili miglioramenti
	 *
	 * @param string $dmarc_record Record DMARC da analizzare.
	 * @return array Array con i risultati dell'analisi
	 */
	private function analyze_dmarc_record( $dmarc_record ) {
		$needs_improvement = false;

		// Rimuove il punto e virgola finale se presente
		$dmarc_record = rtrim( $dmarc_record, ';' );

		// Divide il record in coppie chiave=valore
		$parts = explode( ';', $dmarc_record );

		foreach ( $parts as $part ) {
			$part = trim( $part );

			if ( empty( $part ) ) {
				continue;
			}

			$kv = explode( '=', $part, 2 );

			if ( count( $kv ) !== 2 ) {
				continue;
			}

			$key   = trim( $kv[0] );
			$value = trim( $kv[1] );

			switch ( $key ) {
				case 'p':
				case 'sp':
					if ( $value !== 'reject' ) {
						$needs_improvement = true;
					}
					break;

				case 'rua':
				case 'ruf':
					if ( strlen( $value ) < 4 ) {
						$needs_improvement = true;
					}
					break;
			}
		}

		return array(
			'needs_improvement' => $needs_improvement,
		);
	}

	/**
	 * Recupera i nameserver del dominio e identifica il provider DNS
	 *
	 * @return array Array con lista nameserver e informazioni provider identificato
	 */
	public function get_nameservers() {
		$result = array(
			'servers'       => array(),
			'provider_name' => __( 'Unknown', 'eraclito-dmarc-compliance' ),
			'provider_info' => null,
		);

		$records = @dns_get_record( $this->domain, DNS_NS );

		if ( ! $records || empty( $records ) ) {
			return $result;
		}

		// Estrae i nameserver
		foreach ( $records as $record ) {
			if ( isset( $record['target'] ) ) {
				$result['servers'][] = $record['target'];
			}
		}

		// Identifica il provider in base ai nameserver
		if ( ! empty( $result['servers'] ) ) {
			$provider_info              = $this->identify_dns_provider( $result['servers'] );
			$result['provider_name']    = $provider_info['name'];
			$result['provider_info']    = $provider_info;
		}

		return $result;
	}

	/**
	 * Identifica il provider DNS in base ai nameserver
	 *
	 * @param array $nameservers Array di nameserver.
	 * @return array Informazioni complete del provider identificato
	 */
	private function identify_dns_provider( $nameservers ) {
		// Carica il database dei provider dal file JSON
		$json_file = dirname( __FILE__ ) . '/../providers.json';

		if ( ! file_exists( $json_file ) ) {
			return array(
				'name'     => __( 'Unknown provider', 'eraclito-dmarc-compliance' ),
				'flag'     => '',
				'dns_url'  => '',
				'logo_url' => '',
			);
		}

		$json_content = file_get_contents( $json_file );
		$data         = json_decode( $json_content, true );

		if ( ! $data || ! isset( $data['providers'] ) ) {
			return array(
				'name'     => __( 'Unknown provider', 'eraclito-dmarc-compliance' ),
				'flag'     => '',
				'dns_url'  => '',
				'logo_url' => '',
			);
		}

		// Controlla ogni nameserver contro i pattern dei provider
		foreach ( $nameservers as $ns ) {
			$ns_lower = strtolower( $ns );

			foreach ( $data['providers'] as $provider ) {
				if ( ! isset( $provider['patterns'] ) ) {
					continue;
				}

				foreach ( $provider['patterns'] as $pattern ) {
					if ( strpos( $ns_lower, strtolower( $pattern ) ) !== false ) {
						return array(
							'name'     => $provider['name'],
							'flag'     => isset( $provider['flag'] ) ? $provider['flag'] : '',
							'dns_url'  => isset( $provider['dns_url'] ) ? $provider['dns_url'] : '',
							'logo_url' => isset( $provider['logo_url'] ) ? $provider['logo_url'] : '',
							'type'     => isset( $provider['type'] ) ? $provider['type'] : '',
						);
					}
				}
			}
		}

		// Fallback per vecchio metodo (se JSON non funziona)
		$providers_fallback = array(
			/* ---------------------------------------------------
			 * 🇮🇹 PROVIDER ITALIANI (HOSTING, ISP, PEC)
			 * --------------------------------------------------- */

			// Hosting italiani (PEC prima dei generici per match più specifici)
			'Aruba PEC'               => array( 'pec.aruba.it' ),
			'Aruba'                   => array( 'aruba.it', 'arubadns.net', 'arubadns.com', 'technorail.com', 'arubabusiness.it' ),
			'Register.it PEC'         => array( 'pec.register.it' ),
			'Register.it'             => array( 'register.it', 'parsys.net', 'dada.eu' ),
			'Serverplan'              => array( 'serverplan.com', 'serverplan.net' ),
			'Netsons'                 => array( 'netsons.net' ),
			'Keliweb'                 => array( 'keliweb.com', 'keliweb.eu' ),
			'V-Hosting'               => array( 'vhosting-it.com', 'vhosting-it.net' ),
			'Hosting Solutions'       => array( 'hostingsolutions.it' ),
			'Tophost'                 => array( 'tophost.it' ),
			'Seeweb'                  => array( 'seeweb.it', 'seewebcloud.it' ),
			'Shellrent'               => array( 'shellrent.com', 'cloudns.io' ),
			'Etinet'                  => array( 'etinet.it' ),
			'Gidinet'                 => array( 'gidinet.it' ),
			'Prometeo'                => array( 'prometeo.it', 'hosttech.eu' ),
			'Unidata'                 => array( 'unidata.it' ),
			'Dominus'                 => array( 'dominus.it' ),

			// ISP italiani
			'TIM'                     => array( 'tim.it', 'telecomitalia.it', 'alice.it' ),
			'Fastweb'                 => array( 'fastweb.it' ),
			'Tiscali'                 => array( 'tiscali.it' ),
			'WindTre'                 => array( 'wind.it', 'infostrada.it', 'hwclouds-dns.com' ),
			'Vodafone'                => array( 'vodafone.it' ),
			'Eolo'                    => array( 'eolo.it' ),
			'Platon'                  => array( 'platon.it' ),

			// Poste Italiane
			'Poste'                   => array( 'poste.it' ),
			'Poste Italiane'          => array( 'posteitaliane.it' ),

			/* ---------------------------------------------------
			 * 🌐 PROVIDER INTERNAZIONALI MOLTO USATI IN ITALIA
			 * --------------------------------------------------- */

			// Cloudflare (CDN + DNS)
			'Cloudflare'              => array( 'cloudflare.com' ), // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- DNS nameserver pattern, not a remote asset.

			// AWS Route53
			'Amazon Route 53 (AWS)'   => array( 'awsdns' ),

			// Google Cloud / Google Domains (DNS)
			'Google Cloud DNS'        => array( 'google.com', 'googledomains.com' ),

			// DigitalOcean
			'DigitalOcean'            => array( 'digitalocean.com' ),

			// Hetzner (Germania)
			'Hetzner'                 => array( 'hetzner.com' ),

			// Linode / Akamai Cloud Compute
			'Linode'                  => array( 'linode.com' ),

			// OVH (Francia) – molto usato in Italia
			'OVH'                     => array( 'ovh.net', 'ovh.com', 'ovh.ca' ),

			// Gandi (Francia)
			'Gandi'                   => array( 'gandi.net' ),

			// Namecheap (USA)
			'Namecheap'               => array( 'registrar-servers.com' ),

			// GoDaddy
			'GoDaddy'                 => array( 'secureserver.net' ),

			// DreamHost
			'DreamHost'               => array( 'dreamhost.com' ),

			// Bluehost
			'Bluehost'                => array( 'bluehost.com' ),

			// HostGator
			'HostGator'               => array( 'hostgator.com' ),

			// SiteGround (Bulgaria)
			'SiteGround'              => array( 'siteground.net', 'siteground.com' ),

			// Ionos (1&1 – Germania)
			'Ionos (1&1)'             => array( 'ui-dns.de', 'ui-dns.com', 'ui-dns.org', 'ui-dns.biz' ),

			// NameSilo
			'NameSilo'                => array( 'namesilo.com' ),

			/* ---------------------------------------------------
			 * 🛰 CDN INTERNAZIONALI
			 * --------------------------------------------------- */

			// Akamai
			'Akamai'                  => array( 'akamai.net' ),

			// Fastly
			'Fastly'                  => array( 'fastly.net' ),

			// Imperva / Incapsula
			'Imperva'                 => array( 'impervadns.net', 'incapdns.net' ),

			// CloudFront (AWS CDN)
			'Amazon CloudFront (CDN)' => array( 'cloudfront.net' ),

			/* ---------------------------------------------------
			 * 🧭 DNS PROVIDER PURI
			 * --------------------------------------------------- */

			// CloudNS
			'ClouDNS'                 => array( 'cloudns.net', 'cloudns.eu', 'cloudns.asia', 'cloudns.io' ),

			// DNSMadeEasy
			'DNS Made Easy'           => array( 'dnsmadeeasy.com' ),

			// DynDNS / Oracle
			'Dyn (Oracle)'            => array( 'dyn.com', 'dynect.net' ),

			// DNSimple
			'DNSimple'                => array( 'dnsimple.com' ),

			// FreeDNS Afraid.org
			'FreeDNS (Afraid.org)'    => array( 'afraid.org' ),

			// No-IP
			'No-IP'                   => array( 'no-ip.com' ),

			// Hurricane Electric
			'Hurricane Electric'      => array( 'he.net' ),

			// NS1 (DNS enterprise)
			'NS1'                     => array( 'nsone.net' ),

			// PowerDNS (alcuni provider lo mostrano)
			'PowerDNS'                => array( 'powerdns.net' ),

			// Cloudflare secondary DNS (per fallback)
			'Cloudflare Secondary'    => array( 'secondary-dns.net' ),

			// CDN77 (usato da siti medi/grandi)
			'CDN77'                   => array( 'cdn77.org' ),
		);

		// Controlla ogni nameserver contro i pattern dei provider fallback
		foreach ( $nameservers as $ns ) {
			$ns_lower = strtolower( $ns );

			foreach ( $providers_fallback as $provider_name => $patterns ) {
				foreach ( $patterns as $pattern ) {
					if ( strpos( $ns_lower, $pattern ) !== false ) {
						return array(
							'name'     => $provider_name,
							'flag'     => '',
							'dns_url'  => '',
							'logo_url' => '',
							'type'     => '',
						);
					}
				}
			}
		}

		return array(
			'name'     => __( 'Custom or unknown provider', 'eraclito-dmarc-compliance' ),
			'flag'     => '',
			'dns_url'  => '',
			'logo_url' => '',
			'type'     => '',
		);
	}
}
