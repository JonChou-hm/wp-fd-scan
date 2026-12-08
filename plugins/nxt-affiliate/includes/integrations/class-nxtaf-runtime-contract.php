<?php
/**
 * Trusted runtime contract for add-ons that integrate with Free.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Runtime_Contract
 */
class NXTAF_Runtime_Contract {


	/**
	 * Integration auth service.
	 *
	 * @var NXTAF_Integration_Auth_Service
	 */
	protected $auth_service;

	/**
	 * Assets manager.
	 *
	 * @var NXTAF_Assets
	 */
	protected $assets;

	/**
	 * Settings service.
	 *
	 * @var NXTAF_Settings_Service
	 */
	protected $settings_service;

	/**
	 * Portal service.
	 *
	 * @var NXTAF_Affiliate_Portal_Service
	 */
	protected $portal_service;

	/**
	 * Affiliate service.
	 *
	 * @var NXTAF_Affiliate_Service
	 */
	protected $affiliate_service;

	/**
	 * Affiliate DAO.
	 *
	 * @var NXTAF_Affiliate_DAO
	 */
	protected $affiliate_dao;

	/**
	 * Identity resolver.
	 *
	 * @var NXTAF_Affiliate_Identity_Resolver
	 */
	protected $identity_resolver;

	/**
	 * Tracking service.
	 *
	 * @var NXTAF_Tracking_Service
	 */
	protected $tracking_service;

	/**
	 * Tracking DAO.
	 *
	 * @var NXTAF_Tracking_DAO
	 */
	protected $tracking_dao;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Integration_Auth_Service    $auth_service      Integration auth service.
	 * @param NXTAF_Assets                      $assets            Assets manager.
	 * @param NXTAF_Settings_Service            $settings_service  Settings service.
	 * @param NXTAF_Affiliate_Portal_Service    $portal_service    Portal service.
	 * @param NXTAF_Affiliate_Service           $affiliate_service Affiliate service.
	 * @param NXTAF_Affiliate_DAO               $affiliate_dao     Affiliate DAO.
	 * @param NXTAF_Affiliate_Identity_Resolver $identity_resolver Identity resolver.
	 * @param NXTAF_Tracking_Service            $tracking_service  Tracking service.
	 * @param NXTAF_Tracking_DAO                $tracking_dao      Tracking DAO.
	 */
	public function __construct( $auth_service, $assets, $settings_service, $portal_service, $affiliate_service, $affiliate_dao, $identity_resolver, $tracking_service, $tracking_dao ) {
		$this->auth_service      = $auth_service;
		$this->assets            = $assets;
		$this->settings_service  = $settings_service;
		$this->portal_service    = $portal_service;
		$this->affiliate_service = $affiliate_service;
		$this->affiliate_dao     = $affiliate_dao;
		$this->identity_resolver = $identity_resolver;
		$this->tracking_service  = $tracking_service;
		$this->tracking_dao      = $tracking_dao;
	}

	/**
	 * Run a read-only contract query.
	 *
	 * @param  string $query_key Query key.
	 * @param  array  $args      Query arguments.
	 * @param  array  $auth      Authentication context.
	 * @return array<string, mixed>
	 */
	public function query( $query_key, $args = array(), $auth = array() ) {
		$query_key = $this->normalize_key( $query_key );
		$args      = is_array( $args ) ? $args : array();
		$auth      = is_array( $auth ) ? $auth : array();

		if ( ! $this->auth_service instanceof NXTAF_Integration_Auth_Service ) {
			return NXTAF_Response::error( __( 'Integration auth service is unavailable.', 'nxt-affiliate' ) );
		}

		$authorization = $this->auth_service->authorize_contract_query( $query_key, $auth );

		if ( ! NXTAF_Response::is_success( $authorization ) ) {
			return $authorization;
		}

		switch ( $query_key ) {
			case 'provider.info':
				return NXTAF_Response::success(
					'',
					array(
						'provider' => array(
							'slug'             => 'nxt-affiliate',
							'name'             => 'NXT Affiliate',
							'version'          => NXTAF_VERSION,
							'contract_version' => '1.0.0',
							'access_model'     => 'trusted_runtime_only',
						),
					)
				);

			case 'config.capability':
				return NXTAF_Response::success(
					'',
					array(
						'capability' => NXTAF_Config::get_capability(),
					)
				);

			case 'config.admin_pages':
				return NXTAF_Response::success(
					'',
					array(
						'pages' => array(
							'affiliates' => NXTAF_Config::get_affiliates_page_slug(),
							'tracking'   => NXTAF_Config::get_tracking_page_slug(),
							'upgrade'    => NXTAF_Config::get_upgrade_page_slug(),
							'settings'   => NXTAF_Config::get_settings_page_slug(),
						),
					)
				);

			case 'config.statuses':
				return NXTAF_Response::success(
					'',
					array(
						'affiliate_statuses' => NXTAF_Config::get_affiliate_statuses(),
						'portal_statuses'    => NXTAF_Config::get_portal_statuses(),
					)
				);

			case 'config.user_meta_key':
				return NXTAF_Response::success(
					'',
					array(
						'user_meta_key' => NXTAF_Config::get_user_meta_key( isset( $args['suffix'] ) ? (string) $args['suffix'] : '' ),
					)
				);

			case 'config.tracking_policies':
				return NXTAF_Response::success(
					'',
					array(
						'store_rejected_tracking_records' => NXTAF_Config::should_store_rejected_tracking_records(),
					)
				);

			case 'settings.get':
				if ( ! $this->settings_service instanceof NXTAF_Settings_Service ) {
					return NXTAF_Response::error( __( 'Settings service is unavailable.', 'nxt-affiliate' ) );
				}

				return NXTAF_Response::success(
					'',
					array(
						'settings' => $this->settings_service->get_settings(),
					)
				);

			case 'portal.context':
				if ( ! $this->portal_service instanceof NXTAF_Affiliate_Portal_Service ) {
					return NXTAF_Response::error( __( 'Portal service is unavailable.', 'nxt-affiliate' ) );
				}

				$request = isset( $args['request'] ) && is_array( $args['request'] ) ? $args['request'] : $args;

				return NXTAF_Response::success(
					'',
					array(
						'context' => $this->portal_service->get_portal_context( $request ),
					)
				);

			case 'affiliate.get':
				if ( ! $this->affiliate_service instanceof NXTAF_Affiliate_Service ) {
					return NXTAF_Response::error( __( 'Affiliate service is unavailable.', 'nxt-affiliate' ) );
				}

				return NXTAF_Response::success(
					'',
					array(
						'affiliate' => $this->affiliate_service->get_affiliate( isset( $args['affiliate_id'] ) ? absint( $args['affiliate_id'] ) : 0 ),
					)
				);

			case 'affiliate.by_wp_user':
				if ( ! $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver ) {
					return NXTAF_Response::error( __( 'Affiliate identity resolver is unavailable.', 'nxt-affiliate' ) );
				}

				return NXTAF_Response::success(
					'',
					array(
						'affiliate' => $this->identity_resolver->get_affiliate_by_wp_user_id(
							isset( $args['wp_user_id'] ) ? absint( $args['wp_user_id'] ) : 0,
							! isset( $args['include_trashed'] ) || ! empty( $args['include_trashed'] )
						),
					)
				);

			case 'affiliate.by_email':
				if ( ! $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver ) {
					return NXTAF_Response::error( __( 'Affiliate identity resolver is unavailable.', 'nxt-affiliate' ) );
				}

				return NXTAF_Response::success(
					'',
					array(
						'affiliate' => $this->identity_resolver->get_affiliate_by_email(
							isset( $args['email'] ) ? (string) $args['email'] : '',
							! isset( $args['include_trashed'] ) || ! empty( $args['include_trashed'] )
						),
					)
				);

			case 'affiliates.list':
				if ( ! $this->affiliate_service instanceof NXTAF_Affiliate_Service ) {
					return NXTAF_Response::error( __( 'Affiliate service is unavailable.', 'nxt-affiliate' ) );
				}

				$query_args = isset( $args['args'] ) && is_array( $args['args'] ) ? $args['args'] : $args;

				return NXTAF_Response::success(
					'',
					array(
						'list' => $this->affiliate_service->get_affiliates( $query_args ),
					)
				);

			case 'affiliates.filter_options':
				if ( ! $this->affiliate_dao instanceof NXTAF_Affiliate_DAO ) {
					return NXTAF_Response::error( __( 'Affiliate storage is unavailable.', 'nxt-affiliate' ) );
				}

				return NXTAF_Response::success(
					'',
					array(
						'affiliates' => $this->affiliate_dao->get_affiliates_for_coupon_filters(
							isset( $args['fields'] ) && is_array( $args['fields'] ) ? $args['fields'] : array()
						),
					)
				);

			case 'tracking.by_order_source':
				if ( ! $this->tracking_dao instanceof NXTAF_Tracking_DAO ) {
					return NXTAF_Response::error( __( 'Tracking storage is unavailable.', 'nxt-affiliate' ) );
				}

				return NXTAF_Response::success(
					'',
					array(
						'tracking' => $this->tracking_dao->get_tracking_by_order_source(
							isset( $args['order_id'] ) ? absint( $args['order_id'] ) : 0,
							isset( $args['source_type'] ) ? (string) $args['source_type'] : '',
							isset( $args['coupon_id'] ) ? absint( $args['coupon_id'] ) : 0,
							isset( $args['affiliate_id'] ) ? absint( $args['affiliate_id'] ) : 0,
							isset( $args['fields'] ) && is_array( $args['fields'] ) ? $args['fields'] : array()
						),
					)
				);
		}

		return NXTAF_Response::error( __( 'Unknown runtime contract query.', 'nxt-affiliate' ) );
	}

	/**
	 * Run a state-changing contract command.
	 *
	 * @param  string $command Command key.
	 * @param  array  $payload Command payload.
	 * @param  array  $auth    Authentication context.
	 * @return array<string, mixed>
	 */
	public function command( $command, $payload = array(), $auth = array() ) {
		$command = $this->normalize_key( $command );
		$payload = is_array( $payload ) ? $payload : array();
		$auth    = is_array( $auth ) ? $auth : array();

		if ( ! $this->auth_service instanceof NXTAF_Integration_Auth_Service ) {
			return NXTAF_Response::error( __( 'Integration auth service is unavailable.', 'nxt-affiliate' ) );
		}

		$authorization = $this->auth_service->authorize_contract_command( $command, $auth );

		if ( ! NXTAF_Response::is_success( $authorization ) ) {
			return $authorization;
		}

		switch ( $command ) {
			case 'settings.persist':
				if ( ! $this->settings_service instanceof NXTAF_Settings_Service ) {
					return NXTAF_Response::error( __( 'Settings service is unavailable.', 'nxt-affiliate' ) );
				}

				if ( ! isset( $payload['settings'] ) || ! is_array( $payload['settings'] ) ) {
					return NXTAF_Response::error( __( 'A settings payload is required.', 'nxt-affiliate' ) );
				}

				return NXTAF_Response::success(
					__( 'Settings saved.', 'nxt-affiliate' ),
					array(
						'settings' => $this->settings_service->persist_settings(
							$payload['settings'],
							isset( $payload['mode'] ) ? (string) $payload['mode'] : 'patch'
						),
					)
				);

			case 'portal.payment_preferences.save':
				if ( ! $this->portal_service instanceof NXTAF_Affiliate_Portal_Service ) {
					return NXTAF_Response::error( __( 'Portal service is unavailable.', 'nxt-affiliate' ) );
				}

				return $this->portal_service->save_payment_preferences( $payload );

			case 'assets.register_frontend':
				if ( ! $this->assets instanceof NXTAF_Assets ) {
					return NXTAF_Response::error( __( 'Assets manager is unavailable.', 'nxt-affiliate' ) );
				}

				$this->assets->register_frontend_assets();

				return NXTAF_Response::success( __( 'Frontend assets registered.', 'nxt-affiliate' ) );

			case 'tracking.create':
				if ( ! $this->tracking_service instanceof NXTAF_Tracking_Service ) {
					return NXTAF_Response::error( __( 'Tracking service is unavailable.', 'nxt-affiliate' ) );
				}

				return $this->tracking_service->create_tracking_record( $payload );

			case 'tracking.reject':
				if ( ! $this->tracking_service instanceof NXTAF_Tracking_Service ) {
					return NXTAF_Response::error( __( 'Tracking service is unavailable.', 'nxt-affiliate' ) );
				}

				return $this->tracking_service->reject_tracking_attempt( $payload );

			case 'tracking.lock.acquire':
				if ( ! $this->tracking_dao instanceof NXTAF_Tracking_DAO ) {
					return NXTAF_Response::error( __( 'Tracking storage is unavailable.', 'nxt-affiliate' ) );
				}

				$lock_name = $this->tracking_dao->acquire_order_tracking_lock(
					isset( $payload['order_id'] ) ? absint( $payload['order_id'] ) : 0,
					isset( $payload['source_type'] ) ? (string) $payload['source_type'] : 'coupon',
					isset( $payload['lock_timeout'] ) ? absint( $payload['lock_timeout'] ) : 5
				);

				if ( '' === $lock_name ) {
					return NXTAF_Response::error( __( 'Tracking lock could not be acquired.', 'nxt-affiliate' ) );
				}

				return NXTAF_Response::success(
					'',
					array(
						'lock_name' => $lock_name,
					)
				);

			case 'tracking.lock.release':
				if ( ! $this->tracking_dao instanceof NXTAF_Tracking_DAO ) {
					return NXTAF_Response::error( __( 'Tracking storage is unavailable.', 'nxt-affiliate' ) );
				}

				$this->tracking_dao->release_tracking_lock( isset( $payload['lock_name'] ) ? (string) $payload['lock_name'] : '' );

				return NXTAF_Response::success( __( 'Tracking lock released.', 'nxt-affiliate' ) );
		}

		return NXTAF_Response::error( __( 'Unknown runtime contract command.', 'nxt-affiliate' ) );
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
