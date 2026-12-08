<?php
/**
 * Access-token lifecycle (refresh, client-credentials grant, failure handling).
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Accounts;

defined( 'ABSPATH' ) || exit;

/**
 * Issues and refreshes access tokens.
 */
class Token_Manager {

	/**
	 * Repository.
	 *
	 * @var Account_Repository
	 */
	private $accounts;

	/**
	 * Constructor.
	 *
	 * @param Account_Repository $accounts Repository.
	 */
	public function __construct( Account_Repository $accounts ) {
		$this->accounts = $accounts;
	}

	/**
	 * Current access token, refreshing when forced or missing.
	 *
	 * @param Account $account       Account.
	 * @param bool    $force_refresh Force a new token (after a 401).
	 * @return string|\WP_Error
	 */
	public function access_token( Account $account, $force_refresh = false ) {
		if ( ! $account->is_api() ) {
			return new \WP_Error( 'wksfc_not_api', __( 'This account uses Web-to-Lead and has no API access.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		$token = $account->credential( 'access_token' );
		if ( '' !== $token && ! $force_refresh ) {
			return $token;
		}
		return $this->renew( $account );
	}

	/**
	 * Obtain a fresh token (refresh-token grant, or client-credentials grant).
	 *
	 * @param Account $account Account.
	 * @return string|\WP_Error
	 */
	public function renew( Account $account ) {
		$lock = 'wksfc_token_lock_' . $account->id;
		if ( get_transient( $lock ) ) {
			// Another request is refreshing; give it a moment, then reuse its token.
			usleep( 1500000 );
			$fresh = $this->accounts->get( $account->id );
			if ( $fresh && $fresh->credential( 'access_token' ) && $fresh->credential( 'access_token' ) !== $account->credential( 'access_token' ) ) {
				return $fresh->credential( 'access_token' );
			}
		}
		set_transient( $lock, 1, 20 );

		if ( Account::AUTH_CLIENT_CREDENTIALS === $account->auth_type ) {
			$result = $this->client_credentials_grant( $account );
		} else {
			$refresh = $account->credential( 'refresh_token' );
			if ( '' === $refresh ) {
				delete_transient( $lock );
				return $this->fail( $account, new \WP_Error( 'wksfc_no_refresh_token', __( 'The Salesforce session expired and no refresh token is stored. Please reconnect the account.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) ) );
			}
			$result = $this->token_request(
				$account,
				array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $refresh,
					'client_id'     => $account->credential( 'client_id' ),
					'client_secret' => $account->credential( 'client_secret' ),
				)
			);
		}
		delete_transient( $lock );

		if ( is_wp_error( $result ) ) {
			return $this->fail( $account, $result );
		}
		$this->store( $account, $result );
		return (string) $result['access_token'];
	}

	/**
	 * Client credentials grant (requires My Domain).
	 *
	 * @param Account $account Account.
	 * @return array|\WP_Error
	 */
	public function client_credentials_grant( Account $account ) {
		if ( '' === Account::normalize_domain( $account->login_domain ) ) {
			return new \WP_Error( 'wksfc_my_domain_required', __( 'The client credentials flow requires your Salesforce My Domain URL.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		return $this->token_request(
			$account,
			array(
				'grant_type'    => 'client_credentials',
				'client_id'     => $account->credential( 'client_id' ),
				'client_secret' => $account->credential( 'client_secret' ),
			)
		);
	}

	/**
	 * POST to the token endpoint.
	 *
	 * @param Account $account Account.
	 * @param array   $params  Form params.
	 * @return array|\WP_Error Token response.
	 */
	public function token_request( Account $account, array $params ) {
		if ( empty( $params['client_id'] ) ) {
			return new \WP_Error( 'wksfc_missing_client', __( 'Consumer Key is missing for this account.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		$response = wp_remote_post(
			$account->login_url() . '/services/oauth2/token',
			array(
				'timeout' => 30,
				'headers' => array( 'Accept' => 'application/json' ),
				'body'    => $params,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'wksfc_http_error', $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code >= 400 || ! is_array( $data ) || empty( $data['access_token'] ) ) {
			$error = is_array( $data ) ? ( $data['error'] ?? 'token_error' ) : 'token_error';
			$desc  = is_array( $data ) ? ( $data['error_description'] ?? '' ) : '';
			return new \WP_Error(
				'wksfc_oauth_' . sanitize_key( $error ),
				$desc ? sprintf( /* translators: 1: error code, 2: description. */ __( 'Salesforce rejected the request (%1$s): %2$s', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $error, $desc ) : __( 'Salesforce did not return an access token.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				array( 'status' => $code )
			);
		}
		return $data;
	}

	/**
	 * Persist a token response and mark the account connected.
	 *
	 * @param Account $account Account.
	 * @param array   $data    Token response.
	 */
	public function store( Account $account, array $data ) {
		$creds = array(
			'access_token' => (string) $data['access_token'],
			'instance_url' => esc_url_raw( (string) ( $data['instance_url'] ?? $account->credential( 'instance_url' ) ) ),
			'identity_url' => esc_url_raw( (string) ( $data['id'] ?? $account->credential( 'identity_url' ) ) ),
			'issued_at'    => (string) ( $data['issued_at'] ?? (string) ( time() * 1000 ) ),
		);
		if ( ! empty( $data['refresh_token'] ) ) {
			$creds['refresh_token'] = (string) $data['refresh_token'];
		}
		$was_connected = $account->is_connected();
		$this->accounts->update(
			$account->id,
			array(
				'credentials'  => $creds,
				'status'       => Account::STATUS_CONNECTED,
				'last_error'   => '',
				'connected_at' => $was_connected && $account->connected_at ? $account->connected_at : current_time( 'mysql', true ),
			)
		);
		// Keep the in-memory object current for the caller.
		$account->credentials = array_merge( $account->credentials, $creds );
		$account->status      = Account::STATUS_CONNECTED;
	}

	/**
	 * Mark failure, notify, and return the error.
	 *
	 * @param Account   $account Account.
	 * @param \WP_Error $error   Error.
	 * @return \WP_Error
	 */
	private function fail( Account $account, \WP_Error $error ) {
		$fatal = in_array( $error->get_error_code(), array( 'wksfc_oauth_invalid_grant', 'wksfc_no_refresh_token', 'wksfc_oauth_invalid_client', 'wksfc_oauth_invalid_client_id' ), true );
		if ( $fatal ) {
			$this->accounts->update(
				$account->id,
				array(
					'status'     => Account::STATUS_ERROR,
					'last_error' => $error->get_error_message(),
				)
			);
			$account->status = Account::STATUS_ERROR;
			\Webkul\SalesforceConnector\Logs\Notifier::account_error( $account, $error );
		}

		/**
		 * Fires when a token could not be obtained.
		 *
		 * @since 1.0.0
		 * @param Account   $account Account.
		 * @param \WP_Error $error   Error.
		 */
		do_action( 'wksfc_token_error', $account, $error );
		return $error;
	}
}
