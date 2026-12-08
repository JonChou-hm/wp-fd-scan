<?php
/**
 * Salesforce account value object.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Accounts;

defined( 'ABSPATH' ) || exit;

/**
 * One connected (or connectable) Salesforce org.
 */
class Account {

	const AUTH_OAUTH              = 'oauth';
	const AUTH_CLIENT_CREDENTIALS = 'client_credentials';
	const AUTH_WEB_TO_LEAD        = 'web_to_lead';

	const STATUS_DRAFT        = 'draft';
	const STATUS_CONNECTED    = 'connected';
	const STATUS_ERROR        = 'error';
	const STATUS_DISCONNECTED = 'disconnected';

	/** @var int */
	public $id = 0;
	/** @var string */
	public $name = '';
	/** @var string production|sandbox */
	public $environment = 'production';
	/** @var string */
	public $auth_type = self::AUTH_OAUTH;
	/** @var string My Domain host, e.g. acme.my.salesforce.com */
	public $login_domain = '';
	/** @var string */
	public $status = self::STATUS_DRAFT;
	/** @var array Decrypted credentials (client_id, client_secret, access_token, refresh_token, instance_url, identity_url, issued_at). */
	public $credentials = array();
	/** @var array Non-secret settings (error_emails, org_id, w2l_debug_email). */
	public $settings = array();
	/** @var array Cached metadata (org, user, objects, standard_pricebook_id). */
	public $cache = array();
	/** @var string */
	public $last_error = '';
	/** @var string|null */
	public $connected_at = null;
	/** @var string */
	public $created_at = '';
	/** @var string */
	public $updated_at = '';

	/**
	 * Credential value.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public function credential( $key ) {
		return isset( $this->credentials[ $key ] ) ? (string) $this->credentials[ $key ] : '';
	}

	/**
	 * Setting value.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public function setting( $key, $default = '' ) {
		return $this->settings[ $key ] ?? $default;
	}

	/**
	 * Whether API calls can be attempted.
	 *
	 * @return bool
	 */
	public function is_api() {
		return self::AUTH_WEB_TO_LEAD !== $this->auth_type;
	}

	/**
	 * Whether the account is connected.
	 *
	 * @return bool
	 */
	public function is_connected() {
		return self::STATUS_CONNECTED === $this->status;
	}

	/**
	 * Base URL of the login / token server.
	 *
	 * @return string
	 */
	public function login_url() {
		$domain = self::normalize_domain( $this->login_domain );
		if ( $domain ) {
			return 'https://' . $domain;
		}
		return 'sandbox' === $this->environment ? 'https://test.salesforce.com' : 'https://login.salesforce.com';
	}

	/**
	 * Normalise a My Domain input ("acme", "acme.my.salesforce.com", "https://acme--dev.sandbox.my.salesforce.com/").
	 *
	 * @param string $input Input.
	 * @return string Host or empty.
	 */
	public static function normalize_domain( $input ) {
		$input = strtolower( trim( (string) $input ) );
		if ( '' === $input ) {
			return '';
		}
		$host = wp_parse_url( false === strpos( $input, '://' ) ? 'https://' . $input : $input, PHP_URL_HOST );
		if ( ! $host || ! preg_match( '/^[a-z0-9.-]+$/', $host ) ) {
			return '';
		}
		if ( false === strpos( $host, '.' ) ) {
			$host .= '.my.salesforce.com';
		}
		// Only Salesforce-owned hosts are accepted to avoid sending credentials elsewhere.
		if ( ! preg_match( '/\.(salesforce\.com|force\.com|salesforce\.mil|cloudforce\.com)$/', $host ) ) {
			return '';
		}
		return $host;
	}

	/**
	 * Array safe to send to the browser (no secrets).
	 *
	 * @return array
	 */
	public function to_public_array() {
		return array(
			'id'                => $this->id,
			'name'              => $this->name,
			'environment'       => $this->environment,
			'auth_type'         => $this->auth_type,
			'login_domain'      => $this->login_domain,
			'status'            => $this->status,
			'last_error'        => $this->last_error,
			'connected_at'      => $this->connected_at,
			'created_at'        => $this->created_at,
			'updated_at'        => $this->updated_at,
			'client_id'         => $this->credential( 'client_id' ),
			'has_client_secret' => '' !== $this->credential( 'client_secret' ),
			'has_refresh_token' => '' !== $this->credential( 'refresh_token' ),
			'instance_url'      => $this->credential( 'instance_url' ),
			'settings'          => array(
				'error_emails'    => (string) $this->setting( 'error_emails', '' ),
				'org_id'          => (string) $this->setting( 'org_id', '' ),
				'w2l_debug_email' => (string) $this->setting( 'w2l_debug_email', '' ),
			),
			'org'               => $this->cache['org'] ?? null,
			'user'              => $this->cache['user'] ?? null,
		);
	}
}
