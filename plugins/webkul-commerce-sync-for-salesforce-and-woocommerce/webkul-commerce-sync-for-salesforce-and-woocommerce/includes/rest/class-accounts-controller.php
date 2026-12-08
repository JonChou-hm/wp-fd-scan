<?php
/**
 * Accounts, OAuth and metadata endpoints.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Rest;

use Webkul\SalesforceConnector\Accounts\Account;
use Webkul\SalesforceConnector\Accounts\OAuth;
use Webkul\SalesforceConnector\Api\Describe_Cache;
use Webkul\SalesforceConnector\Api\Web_To_Lead;
use Webkul\SalesforceConnector\Feeds\Mapper;

defined( 'ABSPATH' ) || exit;

/**
 * /accounts routes.
 */
class Accounts_Controller extends Rest_Controller {

	/**
	 * Routes.
	 */
	public function register_routes() {
		$this->route(
			'/accounts',
			array(
				'GET'  => array( 'list_items' ),
				'POST' => array( 'create_item', $this->schema_args() ),
			)
		);
		$this->route(
			'/accounts/(?P<id>\d+)',
			array(
				'GET'    => array( 'get_item', $this->id_arg() ),
				'PUT'    => array( 'update_item', $this->id_arg() + $this->schema_args() ),
				'DELETE' => array( 'delete_item', $this->id_arg() ),
			)
		);
		$this->route(
			'/accounts/(?P<id>\d+)/connect',
			array(
				'POST' => array(
					'connect',
					$this->id_arg() + array(
						'context' => array(
							'type'              => 'string',
							'default'           => 'settings',
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
			)
		);
		$this->route( '/accounts/(?P<id>\d+)/disconnect', array( 'POST' => array( 'disconnect', $this->id_arg() ) ) );
		$this->route( '/accounts/(?P<id>\d+)/test', array( 'POST' => array( 'test', $this->id_arg() ) ) );
		$this->route(
			'/accounts/(?P<id>\d+)/objects',
			array(
				'GET' => array(
					'objects',
					$this->id_arg() + array(
						'refresh' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
		$this->route(
			'/accounts/(?P<id>\d+)/objects/(?P<object>[A-Za-z0-9_]+)',
			array(
				'GET' => array(
					'describe',
					$this->id_arg() + array(
						'object'  => array(
							'type'     => 'string',
							'required' => true,
						),
						'refresh' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
		$this->route(
			'/accounts/(?P<id>\d+)/records',
			array(
				'GET' => array(
					'search_records',
					$this->id_arg() + array(
						'object' => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => array( 'Pricebook2', 'Account', 'User', 'RecordType', 'Campaign' ),
						),
						'search' => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);

		// Public by design: validated by the single-use state token issued to the admin who started the flow.
		register_rest_route(
			self::NS,
			'/oauth/callback',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'oauth_callback' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Arguments for create/update.
	 *
	 * @return array
	 */
	private function schema_args() {
		$text = array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		);
		return array(
			'name'            => $text,
			'environment'     => array(
				'type' => 'string',
				'enum' => array( 'production', 'sandbox' ),
			),
			'auth_type'       => array(
				'type' => 'string',
				'enum' => array( Account::AUTH_OAUTH, Account::AUTH_CLIENT_CREDENTIALS, Account::AUTH_WEB_TO_LEAD ),
			),
			'login_domain'    => $text,
			'client_id'       => $text,
			'client_secret'   => $text,
			'error_emails'    => $text,
			'org_id'          => $text,
			'w2l_debug_email' => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_email',
			),
		);
	}

	/**
	 * Public representation.
	 *
	 * @param Account $account Account.
	 * @return array
	 */
	private function prepare( Account $account ) {
		$data                 = $account->to_public_array();
		$data['callback_url'] = OAuth::callback_url();
		$data['feeds']        = count( wksfc()->feeds()->all( array( 'account_id' => $account->id ) ) );

		/**
		 * Filter the account data sent to the browser. Never add secrets here.
		 *
		 * @since 1.0.0
		 * @param array   $data    Data.
		 * @param Account $account Account.
		 */
		return (array) apply_filters( 'wksfc_rest_account', $data, $account );
	}

	/**
	 * Load account or error.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return Account|\WP_Error
	 */
	private function load( \WP_REST_Request $request ) {
		$account = wksfc()->accounts()->get( (int) $request['id'] );
		return $account ?: new \WP_Error( 'wksfc_account_not_found', __( 'Salesforce account not found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 404 ) );
	}

	/**
	 * Translate request params into repository data.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param Account|null     $account Existing.
	 * @return array|\WP_Error
	 */
	private function extract( \WP_REST_Request $request, $account = null ) {
		$data = array();
		foreach ( array( 'name', 'environment', 'auth_type' ) as $key ) {
			if ( null !== $request[ $key ] ) {
				$data[ $key ] = $request[ $key ];
			}
		}
		if ( null !== $request['login_domain'] ) {
			$domain = Account::normalize_domain( $request['login_domain'] );
			if ( '' !== trim( (string) $request['login_domain'] ) && '' === $domain ) {
				return new \WP_Error( 'wksfc_bad_domain', __( 'Enter your Salesforce My Domain, for example "acme.my.salesforce.com".', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 400 ) );
			}
			$data['login_domain'] = $domain;
		}
		$creds = array();
		if ( null !== $request['client_id'] ) {
			$creds['client_id'] = trim( $request['client_id'] );
		}
		if ( null !== $request['client_secret'] && '' !== trim( $request['client_secret'] ) ) {
			$creds['client_secret'] = trim( $request['client_secret'] );
		}
		if ( $creds ) {
			$data['credentials'] = $creds;
		}
		$settings = array();
		if ( null !== $request['error_emails'] ) {
			$settings['error_emails'] = implode( ', ', array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', $request['error_emails'] ) ) ) ) );
		}
		if ( null !== $request['org_id'] ) {
			$settings['org_id'] = preg_replace( '/[^A-Za-z0-9]/', '', $request['org_id'] );
		}
		if ( null !== $request['w2l_debug_email'] ) {
			$settings['w2l_debug_email'] = $request['w2l_debug_email'];
		}
		if ( $settings ) {
			$data['settings'] = $settings;
		}

		// Changing connection-defining fields of a connected account disconnects it.
		if ( $account && $account->is_connected() ) {
			$changed = ( isset( $data['environment'] ) && $data['environment'] !== $account->environment )
				|| ( isset( $data['auth_type'] ) && $data['auth_type'] !== $account->auth_type )
				|| ( isset( $data['login_domain'] ) && $data['login_domain'] !== $account->login_domain )
				|| ( isset( $creds['client_id'] ) && $creds['client_id'] !== $account->credential( 'client_id' ) );
			if ( $changed ) {
				$data['_disconnect'] = true;
			}
		}
		return $data;
	}

	/**
	 * GET /accounts.
	 *
	 * @return \WP_REST_Response
	 */
	public function list_items() {
		return rest_ensure_response( array_map( array( $this, 'prepare' ), wksfc()->accounts()->all() ) );
	}

	/**
	 * GET /accounts/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( \WP_REST_Request $request ) {
		$account = $this->load( $request );
		return is_wp_error( $account ) ? $account : rest_ensure_response( $this->prepare( $account ) );
	}

	/**
	 * POST /accounts.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( \WP_REST_Request $request ) {
		$data = $this->extract( $request );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		unset( $data['_disconnect'] );
		$account = wksfc()->accounts()->create( $data );
		if ( is_wp_error( $account ) ) {
			return $this->error( $account, 500 );
		}
		$response = rest_ensure_response( $this->prepare( $account ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * PUT /accounts/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( \WP_REST_Request $request ) {
		$account = $this->load( $request );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		$data = $this->extract( $request, $account );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$disconnect = ! empty( $data['_disconnect'] );
		unset( $data['_disconnect'] );
		if ( $disconnect ) {
			wksfc()->oauth()->disconnect( $account->id );
		}
		wksfc()->accounts()->update( $account->id, $data );
		if ( $disconnect ) {
			Describe_Cache::flush( $account->id );
		}
		return rest_ensure_response( $this->prepare( wksfc()->accounts()->get( $account->id ) ) );
	}

	/**
	 * DELETE /accounts/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_item( \WP_REST_Request $request ) {
		$account = $this->load( $request );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		if ( $account->is_connected() ) {
			wksfc()->oauth()->disconnect( $account->id );
		}
		Describe_Cache::flush( $account->id );
		wksfc()->accounts()->delete( $account->id );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * POST /accounts/{id}/connect.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function connect( \WP_REST_Request $request ) {
		$account = $this->load( $request );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		switch ( $account->auth_type ) {
			case Account::AUTH_OAUTH:
				$url = wksfc()->oauth()->authorize_url( $account, $request['context'] );
				if ( is_wp_error( $url ) ) {
					return $this->error( $url );
				}
				return rest_ensure_response( array( 'authorize_url' => $url ) );

			case Account::AUTH_CLIENT_CREDENTIALS:
				$result = wksfc()->oauth()->connect_client_credentials( $account );
				break;

			default:
				$result = wksfc()->oauth()->connect_web_to_lead( $account );
		}
		if ( is_wp_error( $result ) ) {
			return $this->error( $result );
		}
		return rest_ensure_response( $this->prepare( wksfc()->accounts()->get( $account->id ) ) );
	}

	/**
	 * POST /accounts/{id}/disconnect.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function disconnect( \WP_REST_Request $request ) {
		$account = $this->load( $request );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		wksfc()->oauth()->disconnect( $account->id );
		Describe_Cache::flush( $account->id );
		return rest_ensure_response( $this->prepare( wksfc()->accounts()->get( $account->id ) ) );
	}

	/**
	 * POST /accounts/{id}/test.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function test( \WP_REST_Request $request ) {
		$account = $this->load( $request );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		$result = wksfc()->oauth()->test( $account->id );
		if ( is_wp_error( $result ) ) {
			return $this->error( $result );
		}
		return rest_ensure_response( $this->prepare( wksfc()->accounts()->get( $account->id ) ) );
	}

	/**
	 * GET /accounts/{id}/objects.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function objects( \WP_REST_Request $request ) {
		$account = $this->load( $request );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		if ( ! $account->is_api() ) {
			return rest_ensure_response(
				array(
					array(
						'name'   => 'Lead',
						'label'  => __( 'Lead (Web-to-Lead)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
						'custom' => false,
					),
					array(
						'name'   => 'Case',
						'label'  => __( 'Case (Web-to-Case)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
						'custom' => false,
					),
				)
			);
		}
		$client = wksfc()->client( $account->id );
		if ( is_wp_error( $client ) ) {
			return $this->error( $client );
		}
		$objects = $client->objects( (bool) $request['refresh'] );
		return is_wp_error( $objects ) ? $this->error( $objects ) : rest_ensure_response( $objects );
	}

	/**
	 * GET /accounts/{id}/objects/{object}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function describe( \WP_REST_Request $request ) {
		$account = $this->load( $request );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		if ( ! $account->is_api() ) {
			$describe = Web_To_Lead::describe( (string) $request['object'] );
		} else {
			$client = wksfc()->client( $account->id );
			if ( is_wp_error( $client ) ) {
				return $this->error( $client );
			}
			$describe = $client->describe( (string) $request['object'], (bool) $request['refresh'] );
			if ( is_wp_error( $describe ) ) {
				return $this->error( $describe );
			}
		}
		$fields = array();
		foreach ( $describe['fields'] as $field ) {
			if ( empty( $field['createable'] ) && empty( $field['updateable'] ) && 'Id' !== $field['name'] ) {
				continue;
			}
			if ( ! Mapper::field_allowed( $field, $describe['name'] ) ) {
				continue;
			}
			$fields[] = $field;
		}
		$describe['fields'] = $fields;
		return rest_ensure_response( $describe );
	}

	/**
	 * GET /accounts/{id}/records – small lookups for select boxes.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function search_records( \WP_REST_Request $request ) {
		$account = $this->load( $request );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		$client = wksfc()->client( $account->id );
		if ( is_wp_error( $client ) ) {
			return $this->error( $client );
		}
		$object = (string) $request['object'];
		$search = (string) $request['search'];
		$where  = array();
		if ( 'Pricebook2' === $object ) {
			$where[] = 'IsActive = true';
		}
		if ( 'User' === $object ) {
			$where[] = 'IsActive = true';
		}
		if ( '' !== $search ) {
			$where[] = 'Name LIKE ' . \Webkul\SalesforceConnector\Api\Soql::like( $search );
		}
		$fields = 'RecordType' === $object ? 'Id, Name, SobjectType' : ( 'Pricebook2' === $object ? 'Id, Name, IsStandard' : 'Id, Name' );
		$soql   = "SELECT {$fields} FROM {$object}" . ( $where ? ' WHERE ' . implode( ' AND ', $where ) : '' ) . ' ORDER BY Name LIMIT 50';
		$rows   = $client->query( $soql, 50 );
		return is_wp_error( $rows ) ? $this->error( $rows ) : rest_ensure_response( $rows );
	}

	/**
	 * GET /oauth/callback – exchange the code, then hand the result to the admin page.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public function oauth_callback( \WP_REST_Request $request ) {
		$result = wksfc()->oauth()->handle_callback(
			array(
				'state'             => (string) $request->get_param( 'state' ),
				'code'              => (string) $request->get_param( 'code' ),
				'error'             => (string) $request->get_param( 'error' ),
				'error_description' => (string) $request->get_param( 'error_description' ),
			)
		);
		$key    = wp_generate_password( 20, false, false );
		set_transient( 'wksfc_oauth_result_' . $key, $result, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin-post.php?action=wksfc_oauth_complete&key=' . $key ) );
		exit;
	}
}
