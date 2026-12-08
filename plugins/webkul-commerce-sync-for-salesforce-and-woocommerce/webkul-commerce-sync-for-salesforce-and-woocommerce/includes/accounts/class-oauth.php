<?php
/**
 * OAuth 2.0 Web Server flow (PKCE) + connect/disconnect/test helpers.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Accounts;

defined( 'ABSPATH' ) || exit;

/**
 * Handles authorisation for all account types.
 *
 * The callback URL is a REST route without query string so it can be registered verbatim in a
 * Salesforce Connected App. The request is bound to the initiating admin by a single-use,
 * 10-minute `state` token (also carrying the PKCE verifier), so no cookie auth is needed there.
 */
class OAuth {

	const STATE_PREFIX = 'wksfc_oauth_';

	/** @var Account_Repository */
	private $accounts;

	/** @var Token_Manager */
	private $tokens;

	/**
	 * Constructor.
	 *
	 * @param Account_Repository $accounts Accounts.
	 * @param Token_Manager      $tokens   Tokens.
	 */
	public function __construct( Account_Repository $accounts, Token_Manager $tokens ) {
		$this->accounts = $accounts;
		$this->tokens   = $tokens;
	}

	/**
	 * Callback URL to register in the Connected App.
	 *
	 * @return string
	 */
	public static function callback_url() {
		/**
		 * Filter the OAuth callback URL (e.g. for sites behind proxies).
		 *
		 * @since 1.0.0
		 * @param string $url Callback URL.
		 */
		return (string) apply_filters( 'wksfc_oauth_callback_url', rest_url( 'wksfc/v1/oauth/callback' ) );
	}

	/**
	 * Base64url helper.
	 *
	 * @param string $bytes Raw.
	 * @return string
	 */
	private static function b64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Build the authorize URL and store state.
	 *
	 * @param Account $account Account.
	 * @param string  $context Where the flow started (settings|wizard) – echoed back to the opener.
	 * @return string|\WP_Error
	 */
	public function authorize_url( Account $account, $context = 'settings' ) {
		if ( Account::AUTH_OAUTH !== $account->auth_type ) {
			return new \WP_Error( 'wksfc_wrong_auth_type', __( 'This account does not use the OAuth web server flow.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		if ( '' === $account->credential( 'client_id' ) || '' === $account->credential( 'client_secret' ) ) {
			return new \WP_Error( 'wksfc_missing_client', __( 'Enter and save the Consumer Key and Consumer Secret of your Connected App first.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		$verifier = self::b64url( random_bytes( 48 ) );
		$state    = wp_generate_password( 40, false, false );
		set_transient(
			self::STATE_PREFIX . $state,
			array(
				'account_id' => $account->id,
				'user_id'    => get_current_user_id(),
				'verifier'   => $verifier,
				'context'    => sanitize_key( $context ),
			),
			10 * MINUTE_IN_SECONDS
		);
		return add_query_arg(
			rawurlencode_deep(
				array(
					'response_type'         => 'code',
					'client_id'             => $account->credential( 'client_id' ),
					'redirect_uri'          => self::callback_url(),
					'scope'                 => 'api refresh_token',
					'state'                 => $state,
					'code_challenge'        => self::b64url( hash( 'sha256', $verifier, true ) ),
					'code_challenge_method' => 'S256',
					'prompt'                => 'login consent',
				)
			),
			$account->login_url() . '/services/oauth2/authorize'
		);
	}

	/**
	 * Handle the redirect back from Salesforce.
	 *
	 * @param array $params Query params (state, code, error, error_description).
	 * @return array{account_id:int,context:string,result:string,message:string}
	 */
	public function handle_callback( array $params ) {
		$state = isset( $params['state'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $params['state'] ) : '';
		$data  = $state ? get_transient( self::STATE_PREFIX . $state ) : false;
		if ( $state ) {
			delete_transient( self::STATE_PREFIX . $state ); // Single use.
		}
		if ( ! is_array( $data ) ) {
			return array(
				'account_id' => 0,
				'context'    => 'settings',
				'result'     => 'error',
				'message'    => __( 'The authorisation request expired or is invalid. Please try connecting again.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			);
		}
		$out     = array(
			'account_id' => (int) $data['account_id'],
			'context'    => (string) $data['context'],
			'result'     => 'error',
			'message'    => '',
		);
		$account = $this->accounts->get( $data['account_id'] );
		if ( ! $account ) {
			$out['message'] = __( 'Salesforce account not found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' );
			return $out;
		}
		if ( ! empty( $params['error'] ) ) {
			$out['message'] = sprintf(
				/* translators: %s: error description from Salesforce. */
				__( 'Salesforce authorisation was not completed: %s', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				sanitize_text_field( (string) ( $params['error_description'] ?? $params['error'] ) )
			);
			$this->accounts->update(
				$account->id,
				array(
					'status'     => Account::STATUS_ERROR,
					'last_error' => $out['message'],
				)
			);
			return $out;
		}
		$code = isset( $params['code'] ) ? sanitize_text_field( (string) $params['code'] ) : '';
		if ( '' === $code ) {
			$out['message'] = __( 'Salesforce did not return an authorisation code.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' );
			return $out;
		}
		$result = $this->tokens->token_request(
			$account,
			array(
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'client_id'     => $account->credential( 'client_id' ),
				'client_secret' => $account->credential( 'client_secret' ),
				'redirect_uri'  => self::callback_url(),
				'code_verifier' => (string) $data['verifier'],
			)
		);
		if ( is_wp_error( $result ) ) {
			$out['message'] = $result->get_error_message();
			$this->accounts->update(
				$account->id,
				array(
					'status'     => Account::STATUS_ERROR,
					'last_error' => $out['message'],
				)
			);
			return $out;
		}
		$this->tokens->store( $account, $result );
		$test = $this->test( $account->id );
		if ( is_wp_error( $test ) ) {
			$out['message'] = $test->get_error_message();
			return $out;
		}
		$out['result']  = 'success';
		$out['message'] = __( 'Salesforce account connected.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' );

		/**
		 * Fires after an account was connected.
		 *
		 * @since 1.0.0
		 * @param Account $account Account.
		 */
		do_action( 'wksfc_account_connected', $this->accounts->get( $account->id ) );
		return $out;
	}

	/**
	 * Connect using the client-credentials flow.
	 *
	 * @param Account $account Account.
	 * @return true|\WP_Error
	 */
	public function connect_client_credentials( Account $account ) {
		$result = $this->tokens->client_credentials_grant( $account );
		if ( is_wp_error( $result ) ) {
			$this->accounts->update(
				$account->id,
				array(
					'status'     => Account::STATUS_ERROR,
					'last_error' => $result->get_error_message(),
				)
			);
			return $result;
		}
		$this->tokens->store( $account, $result );
		$test = $this->test( $account->id );
		if ( is_wp_error( $test ) ) {
			return $test;
		}
		do_action( 'wksfc_account_connected', $this->accounts->get( $account->id ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName -- documented above.
		return true;
	}

	/**
	 * Validate a Web-to-Lead account (format check – Salesforce gives no API feedback).
	 *
	 * @param Account $account Account.
	 * @return true|\WP_Error
	 */
	public function connect_web_to_lead( Account $account ) {
		$org = (string) $account->setting( 'org_id', '' );
		if ( ! preg_match( '/^00D[a-zA-Z0-9]{12}([a-zA-Z0-9]{3})?$/', $org ) ) {
			$error = new \WP_Error( 'wksfc_bad_org_id', __( 'The Organization ID must be the 15 or 18 character ID that starts with 00D (Setup → Company Information).', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
			$this->accounts->update(
				$account->id,
				array(
					'status'     => Account::STATUS_ERROR,
					'last_error' => $error->get_error_message(),
				)
			);
			return $error;
		}
		$this->accounts->update(
			$account->id,
			array(
				'status'       => Account::STATUS_CONNECTED,
				'last_error'   => '',
				'connected_at' => current_time( 'mysql', true ),
				'cache'        => array(
					'org' => array(
						'Id'   => $org,
						'Name' => '',
					),
				),
			)
		);
		return true;
	}

	/**
	 * Test the connection and refresh cached org / user details.
	 *
	 * @param int $account_id Account id.
	 * @return array|\WP_Error Org + user info.
	 */
	public function test( $account_id ) {
		$account = $this->accounts->get( $account_id );
		if ( ! $account ) {
			return new \WP_Error( 'wksfc_account_not_found', __( 'Salesforce account not found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		if ( ! $account->is_api() ) {
			return $this->connect_web_to_lead( $account );
		}
		$client = wksfc()->client( $account->id );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$org = $client->query( 'SELECT Id, Name, OrganizationType, IsSandbox, InstanceName FROM Organization LIMIT 1' );
		if ( is_wp_error( $org ) ) {
			$this->accounts->update(
				$account->id,
				array(
					'status'     => Account::STATUS_ERROR,
					'last_error' => $org->get_error_message(),
				)
			);
			return $org;
		}
		$identity = $client->identity();
		$info     = array(
			'org'  => isset( $org[0] ) ? array_intersect_key( $org[0], array_flip( array( 'Id', 'Name', 'OrganizationType', 'IsSandbox', 'InstanceName' ) ) ) : null,
			'user' => is_wp_error( $identity ) ? null : array(
				'id'           => $identity['user_id'] ?? '',
				'username'     => $identity['username'] ?? '',
				'display_name' => $identity['display_name'] ?? '',
				'email'        => $identity['email'] ?? '',
			),
		);
		$this->accounts->update(
			$account->id,
			array(
				'status'     => Account::STATUS_CONNECTED,
				'last_error' => '',
				'cache'      => $info,
			)
		);
		return $info;
	}

	/**
	 * Revoke tokens at Salesforce and clear them locally (Connected App keys are kept).
	 *
	 * @param int $account_id Account id.
	 * @return true
	 */
	public function disconnect( $account_id ) {
		$account = $this->accounts->get( $account_id );
		if ( ! $account ) {
			return true;
		}
		$token = $account->credential( 'refresh_token' ) ?: $account->credential( 'access_token' );
		if ( $account->is_api() && $token ) {
			$base = $account->credential( 'instance_url' ) ?: $account->login_url();
			wp_remote_post(
				$base . '/services/oauth2/revoke',
				array(
					'timeout' => 15,
					'body'    => array( 'token' => $token ),
				)
			);
		}
		$this->accounts->replace_credentials(
			$account->id,
			array(
				'client_id'     => $account->credential( 'client_id' ),
				'client_secret' => $account->credential( 'client_secret' ),
			)
		);
		$this->accounts->update(
			$account->id,
			array(
				'status'       => Account::STATUS_DISCONNECTED,
				'connected_at' => null,
				'last_error'   => '',
			)
		);

		/**
		 * Fires after an account was disconnected.
		 *
		 * @since 1.0.0
		 * @param int $account_id Account id.
		 */
		do_action( 'wksfc_account_disconnected', $account->id );
		return true;
	}
}
