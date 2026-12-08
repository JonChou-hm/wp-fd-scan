<?php
/**
 * Settings, dashboard, wizard and migration endpoints.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Rest;

use Webkul\SalesforceConnector\Accounts\Account;
use Webkul\SalesforceConnector\Feeds\Starter_Mappings;
use Webkul\SalesforceConnector\Migration\Legacy_Migrator;
use Webkul\SalesforceConnector\Sync\Order_Events;
use Webkul\SalesforceConnector\Sync\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * /settings, /dashboard, /wizard, /migration routes.
 */
class Settings_Controller extends Rest_Controller {

	/**
	 * Routes.
	 */
	public function register_routes() {
		$this->route(
			'/settings',
			array(
				'GET'  => array( 'get_settings' ),
				'POST' => array( 'save_settings' ),
			)
		);
		$this->route( '/dashboard', array( 'GET' => array( 'dashboard' ) ) );
		$this->route(
			'/wizard',
			array(
				'POST' => array(
					'wizard_state',
					array(
						'state' => array(
							'type'     => 'string',
							'enum'     => array( 'completed', 'skipped', '' ),
							'required' => true,
						),
					),
				),
			)
		);
		$this->route(
			'/wizard/setup',
			array(
				'POST' => array(
					'wizard_setup',
					array(
						'account_id'   => array(
							'type'     => 'integer',
							'required' => true,
						),
						'feeds'        => array(
							'type'    => 'array',
							'items'   => array(
								'type' => 'string',
								'enum' => array( 'account', 'contact', 'order', 'lead' ),
							),
							'default' => array(),
						),
						'events'       => array(
							'type'    => 'array',
							'items'   => array( 'type' => 'string' ),
							'default' => array( 'order_created' ),
						),
						'product_sync' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
		$this->route(
			'/migration',
			array(
				'GET'    => array( 'migration_status' ),
				'POST'   => array( 'migration_step' ),
				'DELETE' => array( 'migration_reset' ),
			)
		);
	}

	/**
	 * GET /settings.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings() {
		return rest_ensure_response( wksfc()->settings()->all() );
	}

	/**
	 * POST /settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_settings( \WP_REST_Request $request ) {
		return rest_ensure_response( wksfc()->settings()->update( (array) $request->get_json_params() ) );
	}

	/**
	 * GET /dashboard.
	 *
	 * @return \WP_REST_Response
	 */
	public function dashboard() {
		$accounts = array_map(
			static function ( Account $a ) {
				return array(
					'id'           => $a->id,
					'name'         => $a->name,
					'status'       => $a->status,
					'environment'  => $a->environment,
					'auth_type'    => $a->auth_type,
					'org'          => $a->cache['org']['Name'] ?? '',
					'last_error'   => $a->last_error,
					'connected_at' => $a->connected_at,
				);
			},
			wksfc()->accounts()->all()
		);
		$feeds    = wksfc()->feeds()->all();
		$pending  = function_exists( 'as_get_scheduled_actions' ) ? count(
			as_get_scheduled_actions(
				array(
					'group'    => Queue::GROUP,
					'status'   => \ActionScheduler_Store::STATUS_PENDING,
					'per_page' => 100,
				),
				'ids'
			)
		) : 0;
		$errors   = wksfc()->log_repository()->query(
			array(
				'status'   => 'error',
				'per_page' => 5,
			)
		);
		$recent   = wksfc()->log_repository()->query( array( 'per_page' => 8 ) );
		$data     = array(
			'accounts'         => $accounts,
			'feeds'            => array(
				'total'  => count( $feeds ),
				'active' => count( array_filter( $feeds, static fn( $f ) => $f->is_active() ) ),
			),
			'daily'            => wksfc()->log_repository()->daily_stats( 7 ),
			'recent'           => $recent['items'],
			'recent_errors'    => $errors['items'],
			'error_total'      => $errors['total'],
			'products'         => wksfc()->object_map()->count_by_status( 'product' ),
			'orders'           => wksfc()->object_map()->count_by_status( 'order' ),
			'queue_pending'    => $pending,
			'realtime_enabled' => Order_Events::realtime_enabled(),
			'legacy_active'    => class_exists( 'WooSfRest' ),
		);

		/**
		 * Filter dashboard data (Pro adds chart series).
		 *
		 * @since 1.0.0
		 * @param array $data Data.
		 */
		return rest_ensure_response( apply_filters( 'wksfc_dashboard_stats', $data ) );
	}

	/**
	 * POST /wizard – mark completed / skipped.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function wizard_state( \WP_REST_Request $request ) {
		update_option( 'wksfc_wizard_state', (string) $request['state'], false );
		return rest_ensure_response(
			array(
				'state'    => (string) $request['state'],
				'redirect' => admin_url( 'admin.php?page=wksfc' ),
			)
		);
	}

	/**
	 * POST /wizard/setup – create starter feeds + product sync.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function wizard_setup( \WP_REST_Request $request ) {
		$account = wksfc()->accounts()->get( (int) $request['account_id'] );
		if ( ! $account || ! $account->is_connected() ) {
			return new \WP_Error( 'wksfc_account_not_connected', __( 'Connect the Salesforce account first.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 400 ) );
		}
		$events = array_values( array_filter( (array) $request['events'], array( \Webkul\SalesforceConnector\Feeds\Feed_Events::class, 'is_available' ) ) ) ?: array( 'order_created' );
		$wanted = (array) $request['feeds'];
		$made   = array();
		$defs   = array(
			'lead'    => array( 'Lead', __( 'Lead from order', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 1 ),
			'account' => array( 'Account', __( 'Account from order', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 1 ),
			'contact' => array( 'Contact', __( 'Contact from order', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 2 ),
			'order'   => array( 'Order', __( 'Salesforce Order', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 3 ),
		);
		if ( ! $account->is_api() ) {
			$wanted = array( 'lead' );
		}
		foreach ( array( 'lead', 'account', 'contact', 'order' ) as $role ) {
			if ( ! in_array( $role, $wanted, true ) ) {
				continue;
			}
			$starter = Starter_Mappings::get( $defs[ $role ][0] );
			$options = $starter['options'];
			if ( in_array( $role, array( 'contact', 'order' ), true ) && ! empty( $made['account'] ) ) {
				$options['link_account_feed'] = $made['account'];
			}
			if ( 'order' === $role && empty( $made['account'] ) ) {
				continue; // Orders need an Account feed.
			}
			$mapping = $starter['mapping'];
			if ( ! $account->is_api() ) {
				$mapping = array(
					array(
						'sf_field' => 'first_name',
						'type'     => 'field',
						'source'   => 'billing_first_name',
					),
					array(
						'sf_field' => 'last_name',
						'type'     => 'field',
						'source'   => 'billing_last_name',
					),
					array(
						'sf_field' => 'email',
						'type'     => 'field',
						'source'   => 'billing_email',
					),
					array(
						'sf_field' => 'company',
						'type'     => 'field',
						'source'   => 'billing_company_or_name',
					),
					array(
						'sf_field' => 'phone',
						'type'     => 'field',
						'source'   => 'billing_phone',
					),
					array(
						'sf_field' => 'city',
						'type'     => 'field',
						'source'   => 'billing_city',
					),
					array(
						'sf_field' => 'country',
						'type'     => 'field',
						'source'   => 'billing_country_label',
					),
					array(
						'sf_field' => 'description',
						'type'     => 'field',
						'source'   => 'items_detail',
					),
				);
			}
			$feed = wksfc()->feeds()->create(
				array(
					'account_id' => $account->id,
					'name'       => $defs[ $role ][1],
					'sf_object'  => $defs[ $role ][0],
					'status'     => 'active',
					'events'     => $events,
					'mapping'    => $mapping,
					'options'    => $options,
					'priority'   => $defs[ $role ][2],
				)
			);
			if ( ! is_wp_error( $feed ) ) {
				$made[ $role ] = $feed->id;
			}
		}
		if ( $request['product_sync'] && $account->is_api() ) {
			wksfc()->settings()->update(
				array(
					'product_sync_enabled' => true,
					'product_sync_account' => $account->id,
				)
			);
		}
		return rest_ensure_response( array( 'feeds' => $made ) );
	}

	/**
	 * GET /migration.
	 *
	 * @return \WP_REST_Response
	 */
	public function migration_status() {
		return rest_ensure_response( ( new Legacy_Migrator() )->detect() );
	}

	/**
	 * POST /migration – run next step.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function migration_step() {
		if ( ! Legacy_Migrator::has_legacy_data() ) {
			return new \WP_Error( 'wksfc_no_legacy', __( 'No data from the previous connector was found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 400 ) );
		}
		return rest_ensure_response( ( new Legacy_Migrator() )->run_step() );
	}

	/**
	 * DELETE /migration – reset state so it can run again.
	 *
	 * @return \WP_REST_Response
	 */
	public function migration_reset() {
		( new Legacy_Migrator() )->reset();
		return rest_ensure_response( array( 'reset' => true ) );
	}
}
