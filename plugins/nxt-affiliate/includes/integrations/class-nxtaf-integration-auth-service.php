<?php
/**
 * Contract and REST integration authorization rules.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Integration_Auth_Service
 */
class NXTAF_Integration_Auth_Service {


	/**
	 * Authorize one runtime-contract query.
	 *
	 * @param  string $query_key Query key.
	 * @param  array  $auth      Authentication context.
	 * @return array<string, mixed>
	 */
	public function authorize_contract_query( $query_key, $auth = array() ) {
		return $this->authorize_contract_request( 'query', $query_key, $auth );
	}

	/**
	 * Authorize one runtime-contract command.
	 *
	 * @param  string $command Command key.
	 * @param  array  $auth    Authentication context.
	 * @return array<string, mixed>
	 */
	public function authorize_contract_command( $command, $auth = array() ) {
		return $this->authorize_contract_request( 'command', $command, $auth );
	}

	/**
	 * Authorize one contract request by channel and scope.
	 *
	 * @param  string $kind     Request kind.
	 * @param  string $key      Request key.
	 * @param  array  $auth     Authentication context.
	 * @return array<string, mixed>
	 */
	protected function authorize_contract_request( $kind, $key, $auth = array() ) {
		$kind           = 'command' === sanitize_key( (string) $kind ) ? 'command' : 'query';
		$key            = $this->normalize_key( $key );
		$required_scope = 'command' === $kind ? $this->get_command_scope( $key ) : $this->get_query_scope( $key );
		$auth           = is_array( $auth ) ? $auth : array();
		$channel        = isset( $auth['channel'] ) ? sanitize_key( (string) $auth['channel'] ) : '';

		if ( '' === $required_scope ) {
			return NXTAF_Response::error( __( 'Unknown runtime contract request.', 'nxt-affiliate' ) );
		}

		if ( 'rest' === $channel ) {
			return $this->authorize_rest_request( $kind, $key, $required_scope, $auth );
		}

		return $this->authorize_internal_request( $required_scope, $auth );
	}

	/**
	 * Authorize one trusted in-process add-on request.
	 *
	 * @param  string $required_scope Required scope key.
	 * @param  array  $auth           Authentication context.
	 * @return array<string, mixed>
	 */
	protected function authorize_internal_request( $required_scope, $auth ) {
		$client_id = isset( $auth['client_id'] ) ? sanitize_key( (string) $auth['client_id'] ) : '';
		$channel   = isset( $auth['channel'] ) ? sanitize_key( (string) $auth['channel'] ) : '';
		$clients   = $this->get_trusted_runtime_clients();

		if ( 'internal' !== $channel || '' === $client_id ) {
			return NXTAF_Response::error( __( 'Runtime contract authentication is required.', 'nxt-affiliate' ) );
		}

		if ( ! isset( $clients[ $client_id ] ) || ! is_array( $clients[ $client_id ] ) ) {
			return NXTAF_Response::error( __( 'Unknown runtime contract client.', 'nxt-affiliate' ) );
		}

		if ( ! $this->client_has_scope( $clients[ $client_id ], $required_scope ) ) {
			return NXTAF_Response::error( __( 'This runtime contract client is not allowed to perform that action.', 'nxt-affiliate' ) );
		}

		if ( ! $this->request_origin_matches_client( $clients[ $client_id ] ) ) {
			return NXTAF_Response::error( __( 'This runtime contract client is not allowed from the current origin.', 'nxt-affiliate' ) );
		}

		return NXTAF_Response::success(
			'',
			array(
				'channel' => 'internal',
				'client'  => $client_id,
				'scope'   => $required_scope,
			)
		);
	}

	/**
	 * Authorize one authenticated REST integration request.
	 *
	 * @param  string $kind           Request kind.
	 * @param  string $key            Request key.
	 * @param  string $required_scope Required scope key.
	 * @param  array  $auth           Authentication context.
	 * @return array<string, mixed>
	 */
	protected function authorize_rest_request( $kind, $key, $required_scope, $auth ) {
		$user_id = isset( $auth['user_id'] ) ? absint( $auth['user_id'] ) : 0;

		if ( ! NXTAF_Config::is_integration_rest_api_enabled() ) {
			return NXTAF_Response::error( __( 'The integration REST API is disabled.', 'nxt-affiliate' ) );
		}

		if ( $user_id < 1 || ! user_can( $user_id, NXTAF_Config::get_capability() ) ) {
			return NXTAF_Response::error( __( 'Authentication and permission are required for the integration REST API.', 'nxt-affiliate' ) );
		}

		if ( ! $this->is_rest_request_key_allowed( $kind, $key ) ) {
			return NXTAF_Response::error( __( 'That contract operation is not exposed through the integration REST API.', 'nxt-affiliate' ) );
		}

		return NXTAF_Response::success(
			'',
			array(
				'channel' => 'rest',
				'user_id' => $user_id,
				'scope'   => $required_scope,
			)
		);
	}

	/**
	 * Get trusted runtime clients.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	protected function get_trusted_runtime_clients() {
		$clients = array(
			'nxt-affiliate-pro' => array(
				'label'  => 'NXT Affiliate Pro',
				'paths'  => $this->get_default_client_paths( 'nxt-affiliate-pro' ),
				'scopes' => $this->get_all_contract_scopes(),
			),
		);

		return (array) apply_filters( 'nxtaf_trusted_runtime_clients', $clients );
	}

	/**
	 * Determine whether a REST-exposed contract key is allowed.
	 *
	 * @param  string $kind Request kind.
	 * @param  string $key  Request key.
	 * @return bool
	 */
	protected function is_rest_request_key_allowed( $kind, $key ) {
		$kind = 'command' === sanitize_key( (string) $kind ) ? 'command' : 'query';
		$key  = $this->normalize_key( $key );
		$keys = 'command' === $kind ? $this->get_rest_command_keys() : $this->get_rest_query_keys();

		return in_array( $key, $keys, true );
	}

	/**
	 * Get query keys exposed through the authenticated REST API.
	 *
	 * @return string[]
	 */
	protected function get_rest_query_keys() {
		$keys = array(
			'provider.info',
			'config.capability',
			'affiliate.get',
			'affiliate.by_email',
			'affiliates.list',
			'tracking.by_order_source',
		);

		return array_values( array_unique( array_filter( array_map( array( $this, 'normalize_key' ), $keys ) ) ) );
	}

	/**
	 * Get command keys exposed through the authenticated REST API.
	 *
	 * @return string[]
	 */
	protected function get_rest_command_keys() {
		$keys = array(
			'tracking.create',
			'tracking.reject',
		);

		return array_values( array_unique( array_filter( array_map( array( $this, 'normalize_key' ), $keys ) ) ) );
	}

	/**
	 * Determine whether a trusted runtime client has the required scope.
	 *
	 * @param  array  $client         Client definition.
	 * @param  string $required_scope Required scope key.
	 * @return bool
	 */
	protected function client_has_scope( $client, $required_scope ) {
		$client          = is_array( $client ) ? $client : array();
		$required_scope  = $this->normalize_key( $required_scope );
		$client_scopes   = isset( $client['scopes'] ) && is_array( $client['scopes'] ) ? $client['scopes'] : array();
		$normalized_list = array_values( array_unique( array_filter( array_map( array( $this, 'normalize_key' ), $client_scopes ) ) ) );

		return in_array( $required_scope, $normalized_list, true ) || in_array( '*', $normalized_list, true );
	}

	/**
	 * Determine whether the current call stack matches the trusted client origin.
	 *
	 * @param  array $client Trusted client definition.
	 * @return bool
	 */
	protected function request_origin_matches_client( $client ) {
		$client        = is_array( $client ) ? $client : array();
		$trusted_paths = isset( $client['paths'] ) && is_array( $client['paths'] ) ? $this->normalize_paths( $client['paths'] ) : array();
		$origin_file   = $this->get_first_external_call_file();

		if ( empty( $trusted_paths ) || '' === $origin_file ) {
			return false;
		}

		foreach ( $trusted_paths as $trusted_path ) {
			if ( '' !== $trusted_path && 0 === strpos( $origin_file, $trusted_path ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get the first caller file outside the Free plugin path.
	 *
	 * @return string
	 */
	protected function get_first_external_call_file() {
		$plugin_path = trailingslashit( wp_normalize_path( NXTAF_PATH ) );

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions -- Required to verify the trusted runtime caller origin.
		$backtrace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 16 );

		foreach ( $backtrace as $frame ) {
			if ( empty( $frame['file'] ) || ! is_string( $frame['file'] ) ) {
				continue;
			}

			$file = wp_normalize_path( $frame['file'] );

			if ( 0 === strpos( $file, $plugin_path ) ) {
				continue;
			}

			return $file;
		}

		return '';
	}

	/**
	 * Get the default trusted client paths for one runtime add-on.
	 *
	 * @param  string $client_id Client identifier.
	 * @return string[]
	 */
	protected function get_default_client_paths( $client_id ) {
		$client_id = sanitize_key( (string) $client_id );
		$paths     = array();

		if ( 'nxt-affiliate-pro' === $client_id ) {
			$paths[] = defined( 'NXTAF_PRO_PATH' ) ? (string) NXTAF_PRO_PATH : WP_PLUGIN_DIR . '/nxt-affiliate-pro/';
		}

		return $this->normalize_paths( $paths );
	}

	/**
	 * Normalize one path list.
	 *
	 * @param  array $paths Raw path list.
	 * @return string[]
	 */
	protected function normalize_paths( $paths ) {
		$normalized = array();

		foreach ( (array) $paths as $path ) {
			if ( ! is_string( $path ) || '' === $path ) {
				continue;
			}

			$normalized[] = trailingslashit( wp_normalize_path( $path ) );
		}

		return array_values( array_unique( array_filter( $normalized ) ) );
	}

	/**
	 * Get every supported contract scope.
	 *
	 * @return string[]
	 */
	protected function get_all_contract_scopes() {
		return array_values(
			array_unique(
				array_merge(
					array_values( $this->get_query_scope_map() ),
					array_values( $this->get_command_scope_map() )
				)
			)
		);
	}

	/**
	 * Get the scope required for one contract query.
	 *
	 * @param  string $query_key Query key.
	 * @return string
	 */
	protected function get_query_scope( $query_key ) {
		$scopes    = $this->get_query_scope_map();
		$query_key = $this->normalize_key( $query_key );

		return isset( $scopes[ $query_key ] ) ? $scopes[ $query_key ] : '';
	}

	/**
	 * Get the scope required for one contract command.
	 *
	 * @param  string $command Command key.
	 * @return string
	 */
	protected function get_command_scope( $command ) {
		$scopes  = $this->get_command_scope_map();
		$command = $this->normalize_key( $command );

		return isset( $scopes[ $command ] ) ? $scopes[ $command ] : '';
	}

	/**
	 * Get scope rules for contract queries.
	 *
	 * @return array<string, string>
	 */
	protected function get_query_scope_map() {
		return array(
			'provider.info'             => 'provider.read',
			'config.capability'         => 'config.read',
			'config.admin_pages'        => 'config.read',
			'config.statuses'           => 'config.read',
			'config.user_meta_key'      => 'config.read',
			'config.tracking_policies'  => 'config.read',
			'settings.get'              => 'settings.read',
			'portal.context'            => 'portal.read',
			'affiliate.get'             => 'affiliate.read',
			'affiliate.by_wp_user'      => 'affiliate.read',
			'affiliate.by_email'        => 'affiliate.read',
			'affiliates.list'           => 'affiliates.read',
			'affiliates.filter_options' => 'affiliates.read',
			'tracking.by_order_source'  => 'tracking.read',
		);
	}

	/**
	 * Get scope rules for contract commands.
	 *
	 * @return array<string, string>
	 */
	protected function get_command_scope_map() {
		return array(
			'settings.persist'                => 'settings.write',
			'portal.payment_preferences.save' => 'portal.write',
			'assets.register_frontend'        => 'assets.register',
			'tracking.create'                 => 'tracking.write',
			'tracking.reject'                 => 'tracking.write',
			'tracking.lock.acquire'           => 'tracking.write',
			'tracking.lock.release'           => 'tracking.write',
		);
	}

	/**
	 * Normalize a contract key while keeping dot-separated namespaces.
	 *
	 * @param  string $key Raw key.
	 * @return string
	 */
	protected function normalize_key( $key ) {
		$key = strtolower( trim( (string) $key ) );

		return (string) preg_replace( '/[^a-z0-9._-]/', '', $key );
	}
}
