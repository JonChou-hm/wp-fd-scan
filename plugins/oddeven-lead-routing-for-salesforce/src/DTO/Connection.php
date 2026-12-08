<?php
/**
 * Salesforce connection value object.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable representation of one row of the connections table.
 *
 * Secrets are held in plaintext on this object. The repository is the encryption
 * boundary: it decrypts on hydration and encrypts on save, so nothing above the
 * data layer touches ciphertext. Never log, serialise or var_dump a Connection;
 * {@see self::__debugInfo()} redacts secrets for the debuggers that honour it, but
 * that is a safety net, not a licence.
 *
 * For the `client_credentials` flow no refresh token exists or is stored. The
 * refresh token property is populated only by the `web_server` flow.
 */
final class Connection {

	/**
	 * Supported OAuth flows, mirroring the `auth_flow` column.
	 */
	public const FLOW_CLIENT_CREDENTIALS = 'client_credentials';
	public const FLOW_WEB_SERVER         = 'web_server';

	/**
	 * No sign-in at all: Web-to-Lead identifies the org by its id and nothing else.
	 *
	 * A connection on this flow holds no credentials. It exists so that the org id, the
	 * environment and the failure-notification address have somewhere to live that is
	 * governed by `lbsf_edit_connections`, rather than sitting on a feed where anyone
	 * who can edit a mapping could reach them.
	 */
	public const FLOW_WEB_TO_LEAD = 'web_to_lead';

	/**
	 * Connection states, mirroring the `status` column.
	 */
	public const STATUS_ACTIVE     = 'active';
	public const STATUS_ERROR      = 'error';
	public const STATUS_UNVERIFIED = 'unverified';

	/**
	 * Deployment environments, mirroring the `environment` column.
	 */
	public const ENVIRONMENT_PRODUCTION = 'production';
	public const ENVIRONMENT_SANDBOX    = 'sandbox';

	/**
	 * Which kind of Salesforce app issued the credentials, mirroring `app_type`.
	 *
	 * `unknown` is the default and a real answer, not a gap to be filled in later.
	 * Salesforce sends nothing that distinguishes a Connected App from an External
	 * Client App: the consumer key has the same shape and the token response is
	 * identical. So this records what Oddeven Lead Routing itself set up, and says "unknown"
	 * about everything else rather than guessing -- guessing would mean telling an
	 * administrator their org is ready for Spring '26 on no evidence at all.
	 */
	public const APP_EXTERNAL_CLIENT = 'external_client_app';
	public const APP_CONNECTED       = 'connected_app';
	public const APP_NONE            = 'none';
	public const APP_UNKNOWN         = 'unknown';

	/**
	 * Sources of the key a row's secrets were encrypted with, mirroring `key_source`.
	 */
	public const KEY_SOURCE_CONSTANT = 'constant';

	/**
	 * Row id, or null for a connection that has not been persisted yet.
	 *
	 * @var int|null
	 */
	private $id;

	/**
	 * Portable identifier, a UUIDv4 assigned on insert and never changed.
	 *
	 * Feeds and exported configuration reference a connection by this rather than by
	 * the auto-increment id, which means nothing on another site.
	 *
	 * @var string
	 */
	private $external_id;

	/**
	 * Whether this connection points at a sandbox or a production org.
	 *
	 * Carried so that importing configuration can remap connection references across
	 * dev, staging and production without editing the feed JSON.
	 *
	 * @var string
	 */
	private $environment;

	/**
	 * Which key this row's secrets were encrypted with.
	 *
	 * Persisted per row rather than derived at runtime, so that changing the key later
	 * cannot disguise which key a row was actually written under.
	 *
	 * @var string
	 */
	private $key_source;

	/**
	 * First 8 bytes of a hash of the encryption key, as 16 hex characters.
	 *
	 * Lets a decrypt failure say "this row was written with a different key" instead
	 * of reporting a generic authentication failure.
	 *
	 * @var string|null
	 */
	private $key_fingerprint;

	/**
	 * Administrator facing connection label.
	 *
	 * @var string
	 */
	private $label;

	/**
	 * Salesforce instance url, without a trailing slash.
	 *
	 * @var string
	 */
	private $instance_url;

	/**
	 * Salesforce REST API version, for example `62.0`.
	 *
	 * @var string
	 */
	private $api_version;

	/**
	 * OAuth flow, one of the FLOW_* constants.
	 *
	 * @var string
	 */
	private $auth_flow;

	/**
	 * External Client App consumer key.
	 *
	 * @var string
	 */
	private $client_id;

	/**
	 * External Client App consumer secret, in plaintext.
	 *
	 * @var string
	 */
	private $client_secret;

	/**
	 * Current bearer token, in plaintext, or null when none has been issued.
	 *
	 * @var string|null
	 */
	private $access_token;

	/**
	 * Refresh token for the web server flow only, in plaintext.
	 *
	 * @var string|null
	 */
	private $refresh_token;

	/**
	 * Access token expiry as a UTC datetime string.
	 *
	 * @var string|null
	 */
	private $token_expires_at;

	/**
	 * Salesforce organisation id, learned at verification time.
	 *
	 * @var string|null
	 */
	private $org_id;

	/**
	 * Where Salesforce sends failure notifications for Web-to-Lead posts.
	 *
	 * Web-to-Lead reports nothing in its response, so this address is the only channel
	 * through which a rejected post is ever explained.
	 *
	 * @var string|null
	 */
	private $notify_email;

	/**
	 * Which kind of Salesforce app the credentials came from.
	 *
	 * @var string
	 */
	private $app_type;

	/**
	 * Connection state, one of the STATUS_* constants.
	 *
	 * @var string
	 */
	private $status;

	/**
	 * Last successful verification as a UTC datetime string.
	 *
	 * @var string|null
	 */
	private $last_verified_at;

	/**
	 * Creation time as a UTC datetime string.
	 *
	 * @var string
	 */
	private $created_at;

	/**
	 * Last update time as a UTC datetime string.
	 *
	 * @var string
	 */
	private $updated_at;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $attributes Connection attributes, see the property list.
	 */
	public function __construct( array $attributes = array() ) {
		$this->id               = isset( $attributes['id'] ) && is_numeric( $attributes['id'] ) ? (int) $attributes['id'] : null;
		$this->external_id      = self::string_value( $attributes, 'external_id' );
		$this->environment      = self::string_value( $attributes, 'environment', self::ENVIRONMENT_PRODUCTION );
		$this->key_source       = self::string_value( $attributes, 'key_source', self::KEY_SOURCE_CONSTANT );
		$this->key_fingerprint  = self::nullable_string_value( $attributes, 'key_fingerprint' );
		$this->label            = self::string_value( $attributes, 'label' );
		$this->instance_url     = untrailingslashit( self::string_value( $attributes, 'instance_url' ) );
		$this->api_version      = self::string_value( $attributes, 'api_version' );
		$this->auth_flow        = self::string_value( $attributes, 'auth_flow', self::FLOW_CLIENT_CREDENTIALS );
		$this->client_id        = self::string_value( $attributes, 'client_id' );
		$this->client_secret    = self::string_value( $attributes, 'client_secret' );
		$this->access_token     = self::nullable_string_value( $attributes, 'access_token' );
		$this->refresh_token    = self::nullable_string_value( $attributes, 'refresh_token' );
		$this->token_expires_at = self::nullable_string_value( $attributes, 'token_expires_at' );
		$this->org_id           = self::nullable_string_value( $attributes, 'org_id' );
		$this->notify_email     = self::nullable_string_value( $attributes, 'notify_email' );
		$this->app_type         = self::string_value( $attributes, 'app_type', self::APP_UNKNOWN );
		$this->status           = self::string_value( $attributes, 'status', self::STATUS_UNVERIFIED );
		$this->last_verified_at = self::nullable_string_value( $attributes, 'last_verified_at' );
		$this->created_at       = self::string_value( $attributes, 'created_at', gmdate( 'Y-m-d H:i:s' ) );
		$this->updated_at       = self::string_value( $attributes, 'updated_at', $this->created_at );
	}

	/**
	 * Row id, null when unsaved.
	 *
	 * @return int|null
	 */
	public function get_id(): ?int {
		return $this->id;
	}

	/**
	 * Portable identifier. Empty until the row is first saved.
	 *
	 * @return string
	 */
	public function get_external_id(): string {
		return $this->external_id;
	}

	/**
	 * Whether this connection points at a sandbox or a production org.
	 *
	 * @return string
	 */
	public function get_environment(): string {
		return $this->environment;
	}

	/**
	 * Which key this row's secrets were encrypted with.
	 *
	 * @return string
	 */
	public function get_key_source(): string {
		return $this->key_source;
	}

	/**
	 * Fingerprint of the key this row's secrets were encrypted with.
	 *
	 * @return string|null
	 */
	public function get_key_fingerprint(): ?string {
		return $this->key_fingerprint;
	}

	/**
	 * Administrator facing label.
	 *
	 * @return string
	 */
	public function get_label(): string {
		return $this->label;
	}

	/**
	 * Salesforce instance url without a trailing slash.
	 *
	 * @return string
	 */
	public function get_instance_url(): string {
		return $this->instance_url;
	}

	/**
	 * Salesforce REST API version.
	 *
	 * @return string
	 */
	public function get_api_version(): string {
		return $this->api_version;
	}

	/**
	 * OAuth flow identifier.
	 *
	 * @return string
	 */
	public function get_auth_flow(): string {
		return $this->auth_flow;
	}

	/**
	 * External Client App consumer key.
	 *
	 * @return string
	 */
	public function get_client_id(): string {
		return $this->client_id;
	}

	/**
	 * External Client App consumer secret, in plaintext.
	 *
	 * @return string
	 */
	public function get_client_secret(): string {
		return $this->client_secret;
	}

	/**
	 * Current bearer token, in plaintext.
	 *
	 * @return string|null
	 */
	public function get_access_token(): ?string {
		return $this->access_token;
	}

	/**
	 * Refresh token, web server flow only.
	 *
	 * @return string|null
	 */
	public function get_refresh_token(): ?string {
		return $this->refresh_token;
	}

	/**
	 * Access token expiry as a UTC datetime string.
	 *
	 * @return string|null
	 */
	public function get_token_expires_at(): ?string {
		return $this->token_expires_at;
	}

	/**
	 * Salesforce organisation id.
	 *
	 * @return string|null
	 */
	public function get_org_id(): ?string {
		return $this->org_id;
	}

	/**
	 * Address Salesforce sends Web-to-Lead failure notifications to.
	 *
	 * @return string|null
	 */
	public function get_notify_email(): ?string {
		return $this->notify_email;
	}

	/**
	 * Which kind of Salesforce app the credentials came from.
	 *
	 * `unknown` is a real answer and the default. Nothing on the wire tells a
	 * Connected App from an External Client App, so this is recorded when Oddeven Lead Routing
	 * sets a connection up and is honestly unknown otherwise.
	 *
	 * @return string One of the APP_* constants.
	 */
	public function get_app_type(): string {
		return $this->app_type;
	}

	/**
	 * Whether this connection carries no credentials.
	 *
	 * @return bool
	 */
	public function is_credential_free(): bool {
		return self::FLOW_WEB_TO_LEAD === $this->auth_flow;
	}

	/**
	 * Connection state.
	 *
	 * @return string
	 */
	public function get_status(): string {
		return $this->status;
	}

	/**
	 * Last successful verification as a UTC datetime string.
	 *
	 * @return string|null
	 */
	public function get_last_verified_at(): ?string {
		return $this->last_verified_at;
	}

	/**
	 * Creation time as a UTC datetime string.
	 *
	 * @return string
	 */
	public function get_created_at(): string {
		return $this->created_at;
	}

	/**
	 * Last update time as a UTC datetime string.
	 *
	 * @return string
	 */
	public function get_updated_at(): string {
		return $this->updated_at;
	}

	/**
	 * Whether the stored access token is missing or due to expire.
	 *
	 * The leeway exists so a token that expires mid flight is refreshed before use
	 * rather than producing a 401 that costs a retry.
	 *
	 * @param int $leeway_seconds Treat a token expiring within this window as expired.
	 * @return bool
	 */
	public function is_token_expired( int $leeway_seconds = 60 ): bool {
		if ( null === $this->access_token || '' === $this->access_token ) {
			return true;
		}

		if ( null === $this->token_expires_at ) {
			return true;
		}

		$expires_at = strtotime( $this->token_expires_at . ' UTC' );

		if ( false === $expires_at ) {
			return true;
		}

		return ( $expires_at - $leeway_seconds ) <= time();
	}

	/**
	 * Copy of this connection carrying a newly issued access token.
	 *
	 * @param string      $access_token Bearer token in plaintext.
	 * @param string|null $expires_at   Expiry as a UTC datetime string.
	 * @return self
	 */
	public function with_access_token( string $access_token, ?string $expires_at ): self {
		$attributes                     = $this->to_array();
		$attributes['access_token']     = $access_token;
		$attributes['token_expires_at'] = $expires_at;
		$attributes['updated_at']       = gmdate( 'Y-m-d H:i:s' );

		return new self( $attributes );
	}

	/**
	 * Copy of this connection carrying the result of a completed authorization.
	 *
	 * One method rather than a setter per column, because these five values are one
	 * event: they all arrive together from a single token response and there is no
	 * legitimate way to apply some of them and not the rest. A connection holding a
	 * new access token against a previous org id would be a connection nobody wrote.
	 *
	 * `$refresh_token`, `$instance_url` and `$org_id` are left alone when empty --
	 * Salesforce omits the refresh token on a re-authorization that reuses an existing
	 * grant, and dropping the stored one would break unattended delivery.
	 *
	 * @param string      $access_token  Bearer token in plaintext.
	 * @param string      $refresh_token Refresh token in plaintext, or empty to keep.
	 * @param string|null $expires_at    Expiry as a UTC datetime string.
	 * @param string      $instance_url  Address the token is valid against, or empty.
	 * @param string      $org_id        Salesforce org id, or empty to keep.
	 * @return self
	 */
	public function with_authorization(
		string $access_token,
		string $refresh_token,
		?string $expires_at,
		string $instance_url,
		string $org_id
	): self {
		$attributes                     = $this->to_array();
		$attributes['access_token']     = $access_token;
		$attributes['token_expires_at'] = $expires_at;
		$attributes['status']           = self::STATUS_ACTIVE;
		$attributes['updated_at']       = gmdate( 'Y-m-d H:i:s' );

		if ( '' !== $refresh_token ) {
			$attributes['refresh_token'] = $refresh_token;
		}

		if ( '' !== $instance_url ) {
			$attributes['instance_url'] = $instance_url;
		}

		if ( '' !== $org_id ) {
			$attributes['org_id'] = $org_id;
		}

		return new self( $attributes );
	}

	/**
	 * Copy of this connection with a different state.
	 *
	 * @param string $status One of the STATUS_* constants.
	 * @return self
	 */
	public function with_status( string $status ): self {
		$attributes               = $this->to_array();
		$attributes['status']     = $status;
		$attributes['updated_at'] = gmdate( 'Y-m-d H:i:s' );

		return new self( $attributes );
	}

	/**
	 * Export as a plain array using the column names of the connections table.
	 *
	 * Secret values are in plaintext; the repository encrypts them on the way in.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'               => $this->id,
			'external_id'      => $this->external_id,
			'environment'      => $this->environment,
			'key_source'       => $this->key_source,
			'key_fingerprint'  => $this->key_fingerprint,
			'label'            => $this->label,
			'instance_url'     => $this->instance_url,
			'api_version'      => $this->api_version,
			'auth_flow'        => $this->auth_flow,
			'client_id'        => $this->client_id,
			'client_secret'    => $this->client_secret,
			'access_token'     => $this->access_token,
			'refresh_token'    => $this->refresh_token,
			'token_expires_at' => $this->token_expires_at,
			'org_id'           => $this->org_id,
			'notify_email'     => $this->notify_email,
			'app_type'         => $this->app_type,
			'status'           => $this->status,
			'last_verified_at' => $this->last_verified_at,
			'created_at'       => $this->created_at,
			'updated_at'       => $this->updated_at,
		);
	}

	/**
	 * Redacted view for debuggers and error handlers.
	 *
	 * @return array<string, mixed>
	 */
	public function __debugInfo(): array {
		$attributes = $this->to_array();

		foreach ( array( 'client_secret', 'access_token', 'refresh_token' ) as $secret ) {
			if ( null !== $attributes[ $secret ] && '' !== $attributes[ $secret ] ) {
				$attributes[ $secret ] = '[redacted]';
			}
		}

		return $attributes;
	}

	/**
	 * Read a required string attribute.
	 *
	 * @param array<string, mixed> $attributes Attribute bag.
	 * @param string               $key        Attribute key.
	 * @param string               $fallback    Fallback value.
	 * @return string
	 */
	private static function string_value( array $attributes, string $key, string $fallback = '' ): string {
		$value = $attributes[ $key ] ?? null;

		return is_scalar( $value ) ? (string) $value : $fallback;
	}

	/**
	 * Read an optional string attribute.
	 *
	 * @param array<string, mixed> $attributes Attribute bag.
	 * @param string               $key        Attribute key.
	 * @return string|null
	 */
	private static function nullable_string_value( array $attributes, string $key ): ?string {
		$value = $attributes[ $key ] ?? null;

		if ( ! is_scalar( $value ) || '' === $value ) {
			return null;
		}

		return (string) $value;
	}
}
