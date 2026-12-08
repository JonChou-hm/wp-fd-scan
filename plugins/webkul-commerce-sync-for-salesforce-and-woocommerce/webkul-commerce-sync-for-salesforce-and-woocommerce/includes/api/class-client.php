<?php
/**
 * Salesforce REST API client.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Api;

use Webkul\SalesforceConnector\Accounts\Account;
use Webkul\SalesforceConnector\Accounts\Token_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Thin, typed wrapper around the Salesforce REST API using the WordPress HTTP API.
 * Every method returns data or a WP_Error (code `wksfc_sf_<ERRORCODE>`).
 */
class Client {

	const DEFAULT_API_VERSION = 'v62.0';

	/** @var Account */
	private $account;

	/** @var Token_Manager */
	private $tokens;

	/**
	 * Constructor.
	 *
	 * @param Account       $account Account.
	 * @param Token_Manager $tokens  Token manager.
	 */
	public function __construct( Account $account, Token_Manager $tokens ) {
		$this->account = $account;
		$this->tokens  = $tokens;
	}

	/**
	 * Account.
	 *
	 * @return Account
	 */
	public function account() {
		return $this->account;
	}

	/**
	 * API version (e.g. v62.0).
	 *
	 * @return string
	 */
	public static function api_version() {
		/**
		 * Filter the Salesforce REST API version.
		 *
		 * @since 1.0.0
		 * @param string $version Version such as "v62.0".
		 */
		return (string) apply_filters( 'wksfc_api_version', self::DEFAULT_API_VERSION );
	}

	/**
	 * Perform a request.
	 *
	 * @param string     $method  HTTP method.
	 * @param string     $path    Absolute URL, path starting with "/services", or path relative to /services/data/vXX.X/.
	 * @param array|null $body    JSON body.
	 * @param array      $headers Extra headers.
	 * @param bool       $retry   Internal: retry once after refreshing on 401.
	 * @return array|\WP_Error Decoded body (empty array for 204).
	 */
	public function request( $method, $path, $body = null, array $headers = array(), $retry = true ) {
		$token = $this->tokens->access_token( $this->account );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$instance = $this->account->credential( 'instance_url' );
		if ( '' === $instance ) {
			return new \WP_Error( 'wksfc_not_connected', __( 'This Salesforce account is not connected.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		if ( 0 === strpos( $path, 'https://' ) ) {
			$url = $path;
		} elseif ( 0 === strpos( $path, '/services/' ) ) {
			$url = $instance . $path;
		} else {
			$url = $instance . '/services/data/' . self::api_version() . '/' . ltrim( $path, '/' );
		}

		$args = array(
			'method'  => strtoupper( $method ),
			'timeout' => 30,
			'headers' => array_merge(
				array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
					'Content-Type'  => 'application/json',
				),
				$headers
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$start    = microtime( true );
		$response = wp_remote_request( $url, $args );
		$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		/**
		 * Fires after every Salesforce API request (used for usage statistics).
		 *
		 * @since 1.0.0
		 * @param int    $account_id Account id.
		 * @param string $method     HTTP method.
		 * @param string $url        URL (no credentials).
		 * @param int    $status     HTTP status (0 on transport error).
		 * @param float  $seconds    Duration.
		 */
		do_action( 'wksfc_api_request', $this->account->id, $args['method'], $url, $status, microtime( true ) - $start );

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'wksfc_http_error', $response->get_error_message() );
		}
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = '' === $raw ? array() : json_decode( $raw, true );

		if ( 401 === $status && $retry ) {
			$token = $this->tokens->access_token( $this->account, true );
			if ( is_wp_error( $token ) ) {
				return $token;
			}
			return $this->request( $method, $path, $body, $headers, false );
		}
		if ( $status >= 400 ) {
			return $this->error_from_response( $status, $data, $raw );
		}
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Convert an error response.
	 *
	 * @param int    $status Status.
	 * @param mixed  $data   Decoded.
	 * @param string $raw    Raw body.
	 * @return \WP_Error
	 */
	private function error_from_response( $status, $data, $raw ) {
		$errors = array();
		if ( is_array( $data ) ) {
			$list = isset( $data[0] ) ? $data : array( $data );
			foreach ( $list as $err ) {
				if ( is_array( $err ) ) {
					$errors[] = array(
						'code'    => (string) ( $err['errorCode'] ?? $err['error'] ?? 'ERROR' ),
						'message' => (string) ( $err['message'] ?? $err['error_description'] ?? '' ),
						'fields'  => (array) ( $err['fields'] ?? array() ),
					);
				}
			}
		}
		if ( ! $errors ) {
			$errors[] = array(
				'code'    => 'HTTP_' . $status,
				'message' => wp_strip_all_tags( substr( $raw, 0, 300 ) ),
				'fields'  => array(),
			);
		}
		$message = implode(
			' | ',
			array_map(
				static function ( $e ) {
					return $e['code'] . ': ' . $e['message'] . ( $e['fields'] ? ' (' . implode( ', ', $e['fields'] ) . ')' : '' );
				},
				$errors
			)
		);
		return new \WP_Error(
			'wksfc_sf_' . strtolower( $errors[0]['code'] ),
			$message,
			array(
				'status' => $status,
				'errors' => $errors,
			)
		);
	}

	/**
	 * Run a SOQL query, following pagination.
	 *
	 * @param string $soql  Query (values must be escaped with Soql::quote()).
	 * @param int    $limit Max records to collect.
	 * @return array[]|\WP_Error Records.
	 */
	public function query( $soql, $limit = 2000 ) {
		$result = $this->request( 'GET', 'query?q=' . rawurlencode( $soql ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$records = (array) ( $result['records'] ?? array() );
		while ( empty( $result['done'] ) && ! empty( $result['nextRecordsUrl'] ) && count( $records ) < $limit ) {
			$result = $this->request( 'GET', (string) $result['nextRecordsUrl'] );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$records = array_merge( $records, (array) ( $result['records'] ?? array() ) );
		}
		return array_map(
			static function ( $r ) {
				unset( $r['attributes'] );
				return $r;
			},
			array_slice( $records, 0, $limit )
		);
	}

	/**
	 * Identity of the connected user.
	 *
	 * @return array|\WP_Error
	 */
	public function identity() {
		$url = $this->account->credential( 'identity_url' );
		if ( '' === $url ) {
			return new \WP_Error( 'wksfc_no_identity', __( 'No identity URL.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		return $this->request( 'GET', $url );
	}

	/**
	 * Create a record.
	 *
	 * @param string $object  SObject.
	 * @param array  $fields  Fields.
	 * @param array  $headers Extra headers.
	 * @return string|\WP_Error New Id.
	 */
	public function create( $object, array $fields, array $headers = array() ) {
		$result = $this->request( 'POST', 'sobjects/' . rawurlencode( $object ), $fields, $headers );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return (string) ( $result['id'] ?? '' );
	}

	/**
	 * Update a record.
	 *
	 * @param string $object  SObject.
	 * @param string $id      Id.
	 * @param array  $fields  Fields.
	 * @param array  $headers Extra headers.
	 * @return true|\WP_Error
	 */
	public function update( $object, $id, array $fields, array $headers = array() ) {
		unset( $fields['Id'] );
		$result = $this->request( 'PATCH', 'sobjects/' . rawurlencode( $object ) . '/' . rawurlencode( $id ), $fields, $headers );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Delete a record.
	 *
	 * @param string $object SObject.
	 * @param string $id     Id.
	 * @return true|\WP_Error
	 */
	public function delete( $object, $id ) {
		$result = $this->request( 'DELETE', 'sobjects/' . rawurlencode( $object ) . '/' . rawurlencode( $id ) );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Fetch a record.
	 *
	 * @param string   $object SObject.
	 * @param string   $id     Id.
	 * @param string[] $fields Fields.
	 * @return array|\WP_Error
	 */
	public function get( $object, $id, array $fields = array() ) {
		$path = 'sobjects/' . rawurlencode( $object ) . '/' . rawurlencode( $id );
		if ( $fields ) {
			$path .= '?fields=' . rawurlencode( implode( ',', $fields ) );
		}
		return $this->request( 'GET', $path );
	}

	/**
	 * Create up to 200 records in one call (sObject Collections).
	 *
	 * @param array[] $records Records; each must include ['attributes' => ['type' => 'Object']].
	 * @param bool    $all_or_none Roll back all on any failure.
	 * @return array|\WP_Error Per-record results [{id, success, errors}].
	 */
	public function create_many( array $records, $all_or_none = true ) {
		if ( ! $records ) {
			return array();
		}
		return $this->request(
			'POST',
			'composite/sobjects',
			array(
				'allOrNone' => (bool) $all_or_none,
				'records'   => array_values( $records ),
			)
		);
	}

	/**
	 * Update up to 200 records in one call.
	 *
	 * @param array[] $records Records with attributes.type and Id.
	 * @param bool    $all_or_none All or none.
	 * @return array|\WP_Error
	 */
	public function update_many( array $records, $all_or_none = false ) {
		if ( ! $records ) {
			return array();
		}
		return $this->request(
			'PATCH',
			'composite/sobjects',
			array(
				'allOrNone' => (bool) $all_or_none,
				'records'   => array_values( $records ),
			)
		);
	}

	/**
	 * Delete up to 200 records.
	 *
	 * @param string[] $ids Ids.
	 * @return array|\WP_Error
	 */
	public function delete_many( array $ids ) {
		if ( ! $ids ) {
			return array();
		}
		return $this->request( 'DELETE', 'composite/sobjects?allOrNone=false&ids=' . rawurlencode( implode( ',', array_slice( $ids, 0, 200 ) ) ) );
	}

	/**
	 * Describe global (object list).
	 *
	 * @param bool $refresh Bypass cache.
	 * @return array|\WP_Error
	 */
	public function objects( $refresh = false ) {
		return Describe_Cache::objects( $this, $refresh );
	}

	/**
	 * Describe one object.
	 *
	 * @param string $object  SObject.
	 * @param bool   $refresh Bypass cache.
	 * @return array|\WP_Error
	 */
	public function describe( $object, $refresh = false ) {
		return Describe_Cache::describe( $this, $object, $refresh );
	}
}
