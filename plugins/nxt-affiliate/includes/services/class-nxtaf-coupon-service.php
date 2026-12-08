<?php
/**
 * Coupon mapping business logic.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Coupon_Service
 */
class NXTAF_Coupon_Service {


	/**
	 * Coupon mapping DAO.
	 *
	 * @var NXTAF_Coupon_Mapping_DAO
	 */
	protected $mapping_dao;

	/**
	 * Coupon validator.
	 *
	 * @var NXTAF_Coupon_Validator
	 */
	protected $validator;

	/**
	 * Affiliate DAO.
	 *
	 * @var NXTAF_Affiliate_DAO
	 */
	protected $affiliate_dao;

	/**
	 * Universal affiliate identity resolver.
	 *
	 * @var NXTAF_Affiliate_Identity_Resolver|null
	 */
	protected $identity_resolver;

	/**
	 * Audit service.
	 *
	 * @var NXTAF_Audit_Service|null
	 */
	protected $audit_service;

	/**
	 * Request-level coupon cache.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	protected $coupon_cache = array();

	/**
	 * Request-level coupon code cache.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	protected $coupon_code_cache = array();

	/**
	 * Request-level affiliate summary cache.
	 *
	 * @var array<int, array<string, mixed>|false>
	 */
	protected $affiliate_cache = array();

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Coupon_Mapping_DAO          $mapping_dao       Coupon mapping DAO.
	 * @param NXTAF_Coupon_Validator            $validator         Coupon validator.
	 * @param NXTAF_Affiliate_DAO               $affiliate_dao     Affiliate DAO.
	 * @param NXTAF_Affiliate_Identity_Resolver $identity_resolver Identity resolver.
	 * @param NXTAF_Audit_Service               $audit_service     Audit service.
	 */
	public function __construct( $mapping_dao, $validator, $affiliate_dao, $identity_resolver = null, $audit_service = null ) {
		$this->mapping_dao       = $mapping_dao;
		$this->validator         = $validator;
		$this->affiliate_dao     = $affiliate_dao;
		$this->identity_resolver = $identity_resolver;
		$this->audit_service     = $audit_service;
	}

	/**
	 * Determine whether WooCommerce coupon APIs are available.
	 *
	 * @return bool
	 */
	public function is_woocommerce_available() {
		return class_exists( 'WooCommerce' ) && class_exists( 'WC_Coupon' ) && function_exists( 'wc_get_coupon_id_by_code' ) && post_type_exists( 'shop_coupon' );
	}

	/**
	 * Get the admin notice shown when WooCommerce is unavailable.
	 *
	 * @return string
	 */
	public function get_woocommerce_notice() {
		if ( $this->is_woocommerce_available() ) {
			return '';
		}

		return __( 'WooCommerce must be active to manage coupon assignments. Existing mapping records remain visible, but syncing and new assignments are unavailable until WooCommerce is available again.', 'nxt-affiliate' );
	}

	/**
	 * Prepare coupon list query arguments.
	 *
	 * @param  array $raw_input Raw request values.
	 * @return array<string, mixed>
	 */
	public function prepare_list_query_args( $raw_input ) {
		$args = $this->validator->validate_list_args( $raw_input );

		$args['date_from_utc'] = ! empty( $args['date_from'] )
		? NXTAF_Datetime_Helper::local_date_to_utc_boundary( $args['date_from'], 'start' )
		: '';
		$args['date_to_utc']   = ! empty( $args['date_to'] )
		? NXTAF_Datetime_Helper::local_date_to_utc_boundary( $args['date_to'], 'end' )
		: '';

		return $args;
	}

	/**
	 * Get coupon mappings or unassigned coupons for the admin list page.
	 *
	 * @param  array $args Query arguments.
	 * @return array<string, mixed>
	 */
	public function get_coupons( $args ) {
		if ( 'unassigned' === $args['tab'] ) {
			$list = $this->mapping_dao->get_unassigned_woocommerce_coupons( $args );

			foreach ( $list['items'] as $index => $item ) {
				$list['items'][ $index ] = $this->build_unassigned_coupon_item( isset( $item['coupon_id'] ) ? absint( $item['coupon_id'] ) : 0 );
			}

			return $list;
		}

		$list = $this->mapping_dao->get_mappings( $args );
		$this->prime_affiliate_cache_for_mappings( $list['items'] );

		foreach ( $list['items'] as $index => $mapping ) {
			$list['items'][ $index ] = $this->hydrate_mapping_for_list( $mapping );
		}

		return $list;
	}

	/**
	 * Count mappings by tab status.
	 *
	 * @return array<string, int>
	 */
	public function count_mappings_by_status() {
		$counts               = $this->mapping_dao->count_mappings_by_status();
		$counts['unassigned'] = $this->is_woocommerce_available() ? $this->mapping_dao->count_unassigned_woocommerce_coupons() : 0;

		return $counts;
	}

	/**
	 * Get saved column preferences for the current admin user.
	 *
	 * @param  int $user_id User ID.
	 * @return string[]
	 */
	public function get_column_preferences( $user_id ) {
		$user_id = absint( $user_id );

		if ( $user_id < 1 ) {
			return NXTAF_Config::get_default_coupon_columns();
		}

		$columns = get_user_meta( $user_id, NXTAF_Config::get_user_meta_key( 'coupons_visible_columns' ), true );

		if ( ! is_array( $columns ) ) {
			return NXTAF_Config::get_default_coupon_columns();
		}

		return $this->validator->sanitize_columns( $columns );
	}

	/**
	 * Save coupon column preferences for the current admin user.
	 *
	 * @param  int   $user_id User ID.
	 * @param  array $columns Column keys.
	 * @return array<string, mixed>
	 */
	public function save_column_preferences( $user_id, $columns ) {
		$user_id = absint( $user_id );

		if ( $user_id < 1 ) {
			return NXTAF_Response::error( __( 'User not found.', 'nxt-affiliate' ) );
		}

		$columns = $this->validator->sanitize_columns( $columns );
		update_user_meta( $user_id, NXTAF_Config::get_user_meta_key( 'coupons_visible_columns' ), $columns );

		return NXTAF_Response::success(
			__( 'Column preferences saved.', 'nxt-affiliate' ),
			array(
				'columns' => $columns,
			)
		);
	}

	/**
	 * Get affiliate options for coupon assignment or filter controls.
	 *
	 * @param  int $selected_affiliate_id Selected affiliate ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_affiliate_options( $selected_affiliate_id = 0 ) {
		return $this->get_assignment_affiliate_options( $selected_affiliate_id );
	}

	/**
	 * Get affiliate options for mapping filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_filter_affiliate_options() {
		$affiliates = $this->affiliate_dao->get_affiliates_for_coupon_filters(
			array(
				'id',
				'affiliate_number',
				'full_name',
				'affiliate_status',
				'is_trashed',
			)
		);

		return $this->format_affiliate_options( $affiliates );
	}

	/**
	 * Get affiliate options for coupon assignment forms.
	 *
	 * @param  int $selected_affiliate_id Selected affiliate ID.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_assignment_affiliate_options( $selected_affiliate_id = 0 ) {
		$selected_affiliate_id = absint( $selected_affiliate_id );
		$affiliates            = $this->affiliate_dao->get_affiliates_for_coupon_assignment(
			array(
				'id',
				'affiliate_number',
				'full_name',
				'affiliate_status',
				'is_trashed',
			)
		);
		$known_ids             = array();

		foreach ( $affiliates as $affiliate ) {
			$affiliate_id = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;

			if ( $affiliate_id > 0 ) {
				$known_ids[] = $affiliate_id;
			}
		}

		if ( $selected_affiliate_id > 0 && ! in_array( $selected_affiliate_id, $known_ids, true ) ) {
			$selected_affiliate = $this->affiliate_dao->get_affiliate(
				$selected_affiliate_id,
				true,
				array(
					'id',
					'affiliate_number',
					'full_name',
					'affiliate_status',
					'is_trashed',
				)
			);

			if ( ! empty( $selected_affiliate ) ) {
				array_unshift( $affiliates, $selected_affiliate );
			}
		}

		return $this->format_affiliate_options( $affiliates );
	}

	/**
	 * Get available WooCommerce discount types for filters.
	 *
	 * @return array<string, string>
	 */
	public function get_discount_type_options() {
		if ( ! $this->is_woocommerce_available() || ! function_exists( 'wc_get_coupon_types' ) ) {
			return array(
				'fixed_cart'    => __( 'Fixed cart discount', 'nxt-affiliate' ),
				'percent'       => __( 'Percentage discount', 'nxt-affiliate' ),
				'fixed_product' => __( 'Fixed product discount', 'nxt-affiliate' ),
			);
		}

		$types   = array();
		$raw_set = wc_get_coupon_types();

		foreach ( $raw_set as $type_key => $type_label ) {
			$types[ sanitize_key( (string) $type_key ) ] = (string) $type_label;
		}

		return $types;
	}

	/**
	 * Get a mapping or unassigned coupon context for the view/edit screens.
	 *
	 * @param  int $mapping_id Mapping ID.
	 * @param  int $coupon_id  Coupon ID.
	 * @return array<string, mixed>|null
	 */
	public function get_mapping_context( $mapping_id = 0, $coupon_id = 0 ) {
		$mapping_id = absint( $mapping_id );
		$coupon_id  = absint( $coupon_id );
		$mapping    = null;

		if ( $mapping_id > 0 ) {
			$mapping = $this->mapping_dao->get_mapping( $mapping_id );
		} elseif ( $coupon_id > 0 ) {
			$mapping = $this->mapping_dao->get_mapping_by_coupon_id( $coupon_id );
		}

		if ( ! empty( $mapping ) ) {
			return $this->hydrate_mapping_for_detail( $mapping );
		}

		if ( $coupon_id < 1 || ! $this->is_woocommerce_available() ) {
			return null;
		}

		$coupon = $this->get_coupon_snapshot( $coupon_id, true );

		if ( empty( $coupon['found'] ) ) {
			return null;
		}

		return $this->build_unassigned_coupon_context( $coupon );
	}

	/**
	 * Create a coupon mapping.
	 *
	 * @param  array $data    Validated data.
	 * @param  int   $user_id User ID.
	 * @return array<string, mixed>
	 */
	public function create_mapping( $data, $user_id = 0 ) {
		return $this->save_mapping_record( 0, $data, $user_id );
	}

	/**
	 * Update a coupon mapping.
	 *
	 * @param  int   $mapping_id Mapping ID.
	 * @param  array $data       Validated data.
	 * @param  int   $user_id    User ID.
	 * @return array<string, mixed>
	 */
	public function update_mapping( $mapping_id, $data, $user_id = 0 ) {
		$mapping_id = absint( $mapping_id );

		if ( $mapping_id < 1 ) {
			return NXTAF_Response::error( __( 'Coupon mapping not found.', 'nxt-affiliate' ) );
		}

		return $this->save_mapping_record( $mapping_id, $data, $user_id );
	}

	/**
	 * Save a coupon mapping from edit-form input.
	 *
	 * @param  int   $mapping_id Mapping ID.
	 * @param  int   $coupon_id  Coupon ID.
	 * @param  array $raw_input  Raw submitted input.
	 * @param  int   $user_id    User ID.
	 * @return array<string, mixed>
	 */
	public function save_mapping_from_form( $mapping_id, $coupon_id, $raw_input, $user_id = 0 ) {
		$validation = $this->validator->validate_form_payload( $mapping_id, $coupon_id, $raw_input );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		if ( absint( $validation['data']['id'] ) > 0 ) {
			return $this->update_mapping( $validation['data']['id'], $validation['data']['values'], $user_id );
		}

		return $this->create_mapping( $validation['data']['values'], $user_id );
	}

	/**
	 * Unassign an affiliate by deleting the mapping row.
	 *
	 * @param  int $mapping_id Mapping ID.
	 * @return array<string, mixed>
	 */
	public function unassign_affiliate( $mapping_id ) {
		$id_validation = $this->validator->validate_mapping_id( $mapping_id );

		if ( ! NXTAF_Response::is_success( $id_validation ) ) {
			return $id_validation;
		}

		$mapping = $this->mapping_dao->get_mapping( $id_validation['data']['id'] );

		if ( empty( $mapping ) ) {
			return NXTAF_Response::error( __( 'Coupon mapping not found.', 'nxt-affiliate' ) );
		}

		if ( ! $this->mapping_dao->delete_mapping( $id_validation['data']['id'] ) ) {
			return NXTAF_Response::error( __( 'The affiliate could not be unassigned from this coupon.', 'nxt-affiliate' ) );
		}

		$this->clear_runtime_cache();
		$this->dispatch_coupon_event(
			'coupon_mapping_unassigned',
			$mapping,
			array(
				'coupon_id' => isset( $mapping['coupon_id'] ) ? absint( $mapping['coupon_id'] ) : 0,
			)
		);

		return NXTAF_Response::success(
			__( 'Affiliate unassigned from the coupon. The WooCommerce coupon remains available, but future affiliate attribution has stopped.', 'nxt-affiliate' ),
			array(
				'coupon_id' => isset( $mapping['coupon_id'] ) ? absint( $mapping['coupon_id'] ) : 0,
			)
		);
	}

	/**
	 * Run a bulk action across selected mappings.
	 *
	 * @param  string $action      Action key.
	 * @param  array  $mapping_ids Mapping IDs.
	 * @return array<string, mixed>
	 */
	public function perform_bulk_action( $action, $mapping_ids ) {
		$validation = $this->validator->validate_bulk_action( $action, $mapping_ids );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$action    = $validation['data']['action'];
		$processed = 0;
		$errors    = array();

		foreach ( $validation['data']['ids'] as $mapping_id ) {
			if ( 'unassign_affiliate' === $action ) {
				$result = $this->unassign_affiliate( $mapping_id );
			} else {
				$result = $this->update_mapping_status( $mapping_id, 'activate_mapping' === $action ? 'active' : 'inactive' );
			}

			if ( NXTAF_Response::is_success( $result ) ) {
				++$processed;
				continue;
			}

			$errors[ $mapping_id ] = isset( $result['message'] ) ? $result['message'] : __( 'The coupon mapping could not be updated.', 'nxt-affiliate' );
		}

		if ( 0 === $processed ) {
			return NXTAF_Response::error( __( 'No coupon mappings were updated.', 'nxt-affiliate' ), $errors );
		}

		return NXTAF_Response::success(
			sprintf(
			/* translators: %d: processed coupon mapping count */
				_n( '%d coupon mapping updated.', '%d coupon mappings updated.', $processed, 'nxt-affiliate' ),
				$processed
			),
			array(
				'processed' => $processed,
				'errors'    => $errors,
			)
		);
	}

	/**
	 * Refresh the stored coupon snapshot for one mapping.
	 *
	 * @param  int $mapping_id Mapping ID.
	 * @return array<string, mixed>
	 */
	public function refresh_coupon_status( $mapping_id ) {
		return $this->sync_mapping_snapshot( $mapping_id );
	}

	/**
	 * Sync one mapping with WooCommerce.
	 *
	 * @param  int $mapping_id Mapping ID.
	 * @return array<string, mixed>
	 */
	public function sync_mapping_snapshot( $mapping_id ) {
		if ( ! $this->is_woocommerce_available() ) {
			return NXTAF_Response::error( $this->get_woocommerce_notice() );
		}

		$id_validation = $this->validator->validate_mapping_id( $mapping_id );

		if ( ! NXTAF_Response::is_success( $id_validation ) ) {
			return $id_validation;
		}

		$mapping = $this->mapping_dao->get_mapping( $id_validation['data']['id'] );

		if ( empty( $mapping ) ) {
			return NXTAF_Response::error( __( 'Coupon mapping not found.', 'nxt-affiliate' ) );
		}

		$sync_result = $this->build_sync_update_data( $mapping );
		$updated     = $this->mapping_dao->update_mapping( $id_validation['data']['id'], $sync_result['data'] );

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'Coupon mapping sync could not be saved.', 'nxt-affiliate' ) );
		}

		$this->clear_runtime_cache();

		return NXTAF_Response::success(
			__( 'Coupon mapping synced successfully.', 'nxt-affiliate' ),
			array(
				'mapping' => $this->get_mapping_context( $id_validation['data']['id'], 0 ),
			)
		);
	}

	/**
	 * Sync all coupon mappings with WooCommerce coupon state.
	 *
	 * @return array<string, mixed>
	 */
	public function sync_all_coupon_statuses() {
		if ( ! $this->is_woocommerce_available() ) {
			return NXTAF_Response::error( $this->get_woocommerce_notice() );
		}

		$summary = array(
			'synced'     => 0,
			'expired'    => 0,
			'orphaned'   => 0,
			'unassigned' => $this->is_woocommerce_available() ? $this->mapping_dao->count_unassigned_woocommerce_coupons() : 0,
		);

		$batch_size = 100;
		$offset     = 0;
		$found_rows = false;

		while ( true ) {
			$mappings = $this->mapping_dao->get_mappings_for_sync( $batch_size, $offset );

			if ( empty( $mappings ) ) {
				break;
			}

			$found_rows = true;

			foreach ( $mappings as $mapping ) {
				$sync_result = $this->build_sync_update_data( $mapping );

				if ( $this->mapping_dao->update_mapping( isset( $mapping['id'] ) ? absint( $mapping['id'] ) : 0, $sync_result['data'] ) ) {
					++$summary['synced'];

					if ( 'expired' === $sync_result['data']['coupon_status_snapshot'] || 'expired' === $sync_result['data']['mapping_status'] ) {
						++$summary['expired'];
					}

					if ( 'deleted' === $sync_result['data']['coupon_status_snapshot'] || 'orphaned' === $sync_result['data']['mapping_status'] ) {
						++$summary['orphaned'];
					}
				}
			}

			$offset += count( $mappings );

			if ( count( $mappings ) < $batch_size ) {
				break;
			}
		}

		if ( ! $found_rows ) {
			return NXTAF_Response::success( __( 'WooCommerce coupon sync completed successfully. No coupon mappings were found to sync.', 'nxt-affiliate' ) );
		}

		$this->clear_runtime_cache();
		$this->dispatch_coupon_event( 'coupon_mappings_synced', $summary );

		return NXTAF_Response::success(
			$this->build_sync_message( $summary ),
			$summary
		);
	}

	/**
	 * Resolve an affiliate from a coupon identifier for future Tracking.
	 *
	 * @param  int|string $coupon_code_or_id Coupon code or ID.
	 * @return array<string, mixed>
	 */
	public function resolve_affiliate_from_coupon( $coupon_code_or_id ) {
		$coupon = $this->get_coupon_snapshot_from_identifier( $coupon_code_or_id );

		if ( empty( $coupon['found'] ) ) {
			return $this->build_coupon_resolution_result( false, false, null, null, null, 'coupon_not_found' );
		}

		$mapping = $this->mapping_dao->get_mapping_by_coupon_id(
			isset( $coupon['coupon_id'] ) ? absint( $coupon['coupon_id'] ) : 0,
			array(
				'id',
				'affiliate_id',
				'coupon_id',
				'coupon_code_snapshot',
				'mapping_status',
				'coupon_status_snapshot',
			)
		);

		if ( empty( $mapping ) ) {
			return $this->build_coupon_resolution_result( true, false, null, null, $coupon, 'coupon_not_mapped' );
		}

		if ( ! empty( $mapping['mapping_status'] ) && 'active' !== $mapping['mapping_status'] ) {
			return $this->build_coupon_resolution_result( true, false, null, $mapping, $coupon, 'coupon_mapping_inactive' );
		}

		switch ( $coupon['status'] ) {
			case 'expired':
				return $this->build_coupon_resolution_result( true, false, null, $mapping, $coupon, 'coupon_expired' );
			case 'deleted':
				return $this->build_coupon_resolution_result( true, false, null, $mapping, $coupon, 'coupon_deleted' );
			case 'draft':
			case 'invalid':
				return $this->build_coupon_resolution_result( true, false, null, $mapping, $coupon, 'coupon_invalid' );
		}

		$affiliate = $this->get_affiliate_record( isset( $mapping['affiliate_id'] ) ? absint( $mapping['affiliate_id'] ) : 0 );

		if ( empty( $affiliate ) ) {
			return $this->build_coupon_resolution_result( true, false, null, $mapping, $coupon, 'affiliate_not_found' );
		}

		if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver ) {
			$decision = $this->identity_resolver->can_receive_tracking( $affiliate );

			if ( empty( $decision['allowed'] ) ) {
				return $this->build_coupon_resolution_result(
					true,
					false,
					$affiliate,
					$mapping,
					$coupon,
					isset( $decision['reason'] ) ? $decision['reason'] : 'affiliate_not_active',
					isset( $decision['blocking'] ) ? $decision['blocking'] : array()
				);
			}
		}

		return $this->build_coupon_resolution_result( true, true, $affiliate, $mapping, $coupon, '' );
	}

	/**
	 * Resolve affiliate-mapped context for a set of applied order coupon codes.
	 *
	 * @param  array $coupon_codes Applied coupon codes.
	 * @return array<string, mixed>
	 */
	public function resolve_applied_coupon_affiliates( $coupon_codes ) {
		$coupon_codes = array_values(
			array_unique(
				array_filter(
					array_map( array( $this, 'normalize_applied_coupon_code' ), (array) $coupon_codes )
				)
			)
		);
		$attempts     = array();
		$resolutions  = array();

		foreach ( $coupon_codes as $coupon_code ) {
			$resolution   = $this->resolve_affiliate_from_coupon( $coupon_code );
			$coupon       = isset( $resolution['coupon'] ) && is_array( $resolution['coupon'] ) ? $resolution['coupon'] : array();
			$mapping      = isset( $resolution['mapping'] ) && is_array( $resolution['mapping'] ) ? $resolution['mapping'] : array();
			$affiliate    = isset( $resolution['affiliate'] ) && is_array( $resolution['affiliate'] ) ? $resolution['affiliate'] : array();
			$coupon_id    = isset( $coupon['coupon_id'] ) ? absint( $coupon['coupon_id'] ) : 0;
			$affiliate_id = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;

			if ( $affiliate_id < 1 && isset( $mapping['affiliate_id'] ) ) {
				$affiliate_id = absint( $mapping['affiliate_id'] );
			}

			$attempts[] = array(
				'coupon_code'             => $coupon_code,
				'coupon_id'               => $coupon_id,
				'affiliate_id'            => $affiliate_id,
				'allowed'                 => ! empty( $resolution['allowed'] ),
				'found'                   => ! empty( $resolution['found'] ),
				'reason'                  => isset( $resolution['reason'] ) ? (string) $resolution['reason'] : '',
				'mapping_status_snapshot' => isset( $mapping['mapping_status'] ) ? (string) $mapping['mapping_status'] : '',
				'coupon_status_snapshot'  => isset( $coupon['status'] ) ? (string) $coupon['status'] : '',
			);

			$resolutions[] = array(
				'coupon_code' => $coupon_code,
				'resolution'  => $resolution,
			);
		}

		return array(
			'applied_coupons' => $coupon_codes,
			'attempts'        => $attempts,
			'resolutions'     => $resolutions,
		);
	}

	/**
	 * Update a mapping status directly.
	 *
	 * @param  int    $mapping_id Mapping ID.
	 * @param  string $status     New mapping status.
	 * @return array<string, mixed>
	 */
	protected function update_mapping_status( $mapping_id, $status ) {
		$mapping = $this->mapping_dao->get_mapping( absint( $mapping_id ) );

		if ( empty( $mapping ) ) {
			return NXTAF_Response::error( __( 'Coupon mapping not found.', 'nxt-affiliate' ) );
		}

		$updated = $this->mapping_dao->update_mapping(
			absint( $mapping_id ),
			array(
				'mapping_status' => $status,
				'updated_at'     => NXTAF_Datetime_Helper::get_current_utc_mysql(),
				'updated_by'     => get_current_user_id(),
			)
		);

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'Coupon mapping could not be updated.', 'nxt-affiliate' ) );
		}

		$this->clear_runtime_cache();
		$this->dispatch_coupon_event(
			'coupon_mapping_updated',
			$this->mapping_dao->get_mapping( absint( $mapping_id ) ),
			array(
				'previous_mapping' => $mapping,
			)
		);

		return NXTAF_Response::success( __( 'Coupon mapping updated.', 'nxt-affiliate' ) );
	}

	/**
	 * Create or update a mapping record after validation.
	 *
	 * @param  int   $mapping_id Mapping ID.
	 * @param  array $data       Validated data.
	 * @param  int   $user_id    User ID.
	 * @return array<string, mixed>
	 */
	protected function save_mapping_record( $mapping_id, $data, $user_id ) {
		$mapping_id = absint( $mapping_id );
		$user_id    = absint( $user_id );
		$current    = $mapping_id > 0 ? $this->mapping_dao->get_mapping( $mapping_id ) : null;

		if ( $mapping_id > 0 && empty( $current ) ) {
			return NXTAF_Response::error( __( 'Coupon mapping not found.', 'nxt-affiliate' ) );
		}

		if ( ! $this->is_woocommerce_available() ) {
			return NXTAF_Response::error( __( 'WooCommerce must be active before coupon assignments can be saved.', 'nxt-affiliate' ) );
		}

		$coupon_id     = isset( $data['coupon_id'] ) ? absint( $data['coupon_id'] ) : 0;
		$affiliate_id  = isset( $data['affiliate_id'] ) ? absint( $data['affiliate_id'] ) : 0;
		$mapping_state = isset( $data['mapping_status'] ) ? sanitize_key( $data['mapping_status'] ) : '';
		$notes         = isset( $data['notes'] ) ? $data['notes'] : '';
		$coupon        = $this->get_coupon_snapshot( $coupon_id, true );
		$coupon_found  = ! empty( $coupon['found'] );

		if ( 0 < $mapping_id && isset( $current['coupon_id'] ) && absint( $current['coupon_id'] ) !== $coupon_id ) {
			return NXTAF_Response::error(
				__( 'Coupon mappings cannot be reassigned to a different WooCommerce coupon from this screen.', 'nxt-affiliate' ),
				array(
					'coupon' => __( 'The selected WooCommerce coupon does not match this mapping record.', 'nxt-affiliate' ),
				),
				array(
					'id'     => $mapping_id,
					'values' => $data,
				)
			);
		}

		if ( ! $coupon_found && $mapping_id < 1 ) {
			return NXTAF_Response::error(
				__( 'The selected WooCommerce coupon could not be found.', 'nxt-affiliate' ),
				array(
					'coupon' => __( 'Select a valid WooCommerce coupon.', 'nxt-affiliate' ),
				),
				array(
					'id'     => $mapping_id,
					'values' => $data,
				)
			);
		}

		if ( ! $coupon_found && is_array( $current ) ) {
			$current_affiliate_id = isset( $current['affiliate_id'] ) ? absint( $current['affiliate_id'] ) : 0;

			if ( $affiliate_id !== $current_affiliate_id ) {
				return NXTAF_Response::error(
					__( 'The WooCommerce coupon for this mapping is no longer available, so the affiliate assignment cannot be changed.', 'nxt-affiliate' ),
					array(
						'affiliate_id' => __( 'Restore or recreate the WooCommerce coupon before changing the assigned affiliate.', 'nxt-affiliate' ),
					),
					array(
						'id'     => $mapping_id,
						'values' => $data,
					)
				);
			}
		}

		$affiliate_check = $this->validate_assignment_affiliate( $affiliate_id, $data, $current, $coupon );

		if ( ! NXTAF_Response::is_success( $affiliate_check ) ) {
			return $affiliate_check;
		}

		if ( $this->mapping_dao->mapping_exists_for_coupon( $coupon_id, $mapping_id ) ) {
			return NXTAF_Response::error(
				__( 'This WooCommerce coupon is already assigned to another affiliate.', 'nxt-affiliate' ),
				array(
					'coupon' => __( 'This WooCommerce coupon is already assigned to another affiliate.', 'nxt-affiliate' ),
				),
				array(
					'id'     => $mapping_id,
					'values' => $data,
				)
			);
		}

		$timestamp     = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$coupon_status = $coupon_found && isset( $coupon['status'] )
		? sanitize_key( $coupon['status'] )
		: ( isset( $current['coupon_status_snapshot'] ) ? sanitize_key( $current['coupon_status_snapshot'] ) : 'deleted' );
		$coupon_code   = $coupon_found && isset( $coupon['coupon_code'] )
		? (string) $coupon['coupon_code']
		: ( isset( $current['coupon_code_snapshot'] ) ? (string) $current['coupon_code_snapshot'] : '' );

		$payload = array(
			'affiliate_id'           => $affiliate_id,
			'coupon_id'              => $coupon_id,
			'coupon_code_snapshot'   => $coupon_code,
			'mapping_status'         => $this->resolve_saved_mapping_status( $mapping_state, $coupon_status ),
			'coupon_status_snapshot' => $coupon_status,
			'notes'                  => $notes,
			'meta_json'              => ( is_array( $current ) && ! empty( $current['meta_json'] ) ) ? (string) $current['meta_json'] : NXTAF_Json_Helper::encode( array() ),
			'last_synced_at'         => $timestamp,
			'updated_by'             => $user_id,
			'updated_at'             => $timestamp,
		);

		if ( $mapping_id < 1 ) {
			$payload['mapping_number']           = $this->generate_temporary_mapping_number();
			$payload['created_by']               = $user_id;
			$payload['priority']                 = 0;
			$payload['auto_generated']           = 0;
			$payload['template_id']              = 0;
			$payload['override_commission_json'] = NXTAF_Json_Helper::encode( array() );
			$payload['product_scope_json']       = NXTAF_Json_Helper::encode( array() );
			$payload['created_at']               = $timestamp;

			$new_mapping_id = $this->mapping_dao->insert_mapping( $payload );

			if ( ! $new_mapping_id ) {
				return NXTAF_Response::error( __( 'The coupon mapping could not be created.', 'nxt-affiliate' ) );
			}

			$this->mapping_dao->update_mapping(
				$new_mapping_id,
				array(
					'mapping_number' => $this->format_mapping_number( $new_mapping_id ),
					'updated_at'     => $timestamp,
				)
			);

			$this->clear_runtime_cache();
			$mapping_context = $this->get_mapping_context( $new_mapping_id, 0 );
			$this->dispatch_coupon_event( 'coupon_mapping_created', isset( $mapping_context['mapping'] ) ? $mapping_context['mapping'] : array() );

			return NXTAF_Response::success(
				__( 'Coupon assignment saved successfully.', 'nxt-affiliate' ),
				array(
					'mapping'    => $mapping_context,
					'mapping_id' => $new_mapping_id,
				)
			);
		}

		if ( ! $this->mapping_dao->update_mapping( $mapping_id, $payload ) ) {
			return NXTAF_Response::error( __( 'The coupon mapping could not be updated.', 'nxt-affiliate' ) );
		}

		$this->clear_runtime_cache();
		$mapping_context = $this->get_mapping_context( $mapping_id, 0 );
		$this->dispatch_coupon_event(
			'coupon_mapping_updated',
			isset( $mapping_context['mapping'] ) ? $mapping_context['mapping'] : array(),
			array(
				'previous_mapping' => $current,
			)
		);

		return NXTAF_Response::success(
			__( 'Coupon assignment updated successfully.', 'nxt-affiliate' ),
			array(
				'mapping'    => $mapping_context,
				'mapping_id' => $mapping_id,
			)
		);
	}

	/**
	 * Validate that an affiliate can receive a coupon assignment.
	 *
	 * @param  int        $affiliate_id    Affiliate ID.
	 * @param  array      $values          Form values.
	 * @param  array|null $current_mapping Existing mapping row when editing.
	 * @param  array      $coupon          Coupon snapshot.
	 * @return array<string, mixed>
	 */
	protected function validate_assignment_affiliate( $affiliate_id, $values, $current_mapping = null, $coupon = array() ) {
		$affiliate = $this->get_affiliate_record( $affiliate_id );

		if ( empty( $affiliate ) ) {
			return NXTAF_Response::error(
				__( 'The selected affiliate could not be found.', 'nxt-affiliate' ),
				array(
					'affiliate_id' => __( 'Select a valid affiliate.', 'nxt-affiliate' ),
				),
				array(
					'values' => $values,
				)
			);
		}

		if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver ) {
			$decision = $this->identity_resolver->can_receive_tracking( $affiliate );

			if ( empty( $decision['allowed'] ) ) {
				$current_affiliate_id = is_array( $current_mapping ) && isset( $current_mapping['affiliate_id'] )
				? absint( $current_mapping['affiliate_id'] )
				: 0;
				$requested_status     = isset( $values['mapping_status'] ) ? sanitize_key( (string) $values['mapping_status'] ) : 'active';
				$coupon_found         = ! empty( $coupon['found'] );

				if ( $current_affiliate_id === $affiliate_id && $current_affiliate_id > 0 && ! $coupon_found ) {
					return NXTAF_Response::success(
						'',
						array(
							'affiliate'                => $affiliate,
							'using_existing_affiliate' => true,
						)
					);
				}

				if ( $current_affiliate_id === $affiliate_id && $current_affiliate_id > 0 && 'active' !== $requested_status ) {
					return NXTAF_Response::success(
						'',
						array(
							'affiliate'                => $affiliate,
							'using_existing_affiliate' => true,
						)
					);
				}

				return NXTAF_Response::error(
					__( 'Only active, non-trashed affiliates may receive coupon assignments.', 'nxt-affiliate' ),
					array(
						'affiliate_id' => __( 'Select an active affiliate that is not in Trash.', 'nxt-affiliate' ),
					),
					array(
						'values'           => $values,
						'affiliate_reason' => isset( $decision['reason'] ) ? $decision['reason'] : '',
					)
				);
			}
		}

		return NXTAF_Response::success( '', array( 'affiliate' => $affiliate ) );
	}

	/**
	 * Get a raw affiliate record for internal use.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return array<string, mixed>|null
	 */
	protected function get_affiliate_record( $affiliate_id ) {
		$affiliate_id = absint( $affiliate_id );

		if ( $affiliate_id < 1 ) {
			return null;
		}

		if ( array_key_exists( $affiliate_id, $this->affiliate_cache ) ) {
			return false === $this->affiliate_cache[ $affiliate_id ] ? null : $this->affiliate_cache[ $affiliate_id ];
		}

		$affiliate = $this->affiliate_dao->get_affiliate(
			$affiliate_id,
			true,
			array(
				'id',
				'affiliate_number',
				'full_name',
				'email',
				'referral_code',
				'affiliate_status',
				'is_trashed',
			)
		);

		$this->affiliate_cache[ $affiliate_id ] = ! empty( $affiliate ) ? $affiliate : false;

		return ! empty( $affiliate ) ? $affiliate : null;
	}

	/**
	 * Prime affiliate summaries for a list of mapping rows.
	 *
	 * @param  array $mappings Mapping rows.
	 * @return void
	 */
	protected function prime_affiliate_cache_for_mappings( $mappings ) {
		$affiliate_ids = array();

		foreach ( $mappings as $mapping ) {
			$affiliate_id = isset( $mapping['affiliate_id'] ) ? absint( $mapping['affiliate_id'] ) : 0;

			if ( $affiliate_id > 0 && ! array_key_exists( $affiliate_id, $this->affiliate_cache ) ) {
				$affiliate_ids[] = $affiliate_id;
			}
		}

		$affiliate_ids = array_values( array_unique( $affiliate_ids ) );

		if ( empty( $affiliate_ids ) ) {
			return;
		}

		$rows = $this->affiliate_dao->get_affiliates_by_ids(
			$affiliate_ids,
			array(
				'id',
				'affiliate_number',
				'full_name',
				'email',
				'referral_code',
				'affiliate_status',
				'is_trashed',
			)
		);

		foreach ( $affiliate_ids as $affiliate_id ) {
			$this->affiliate_cache[ $affiliate_id ] = false;
		}

		foreach ( $rows as $row ) {
			$affiliate_id = isset( $row['id'] ) ? absint( $row['id'] ) : 0;

			if ( $affiliate_id > 0 ) {
				$this->affiliate_cache[ $affiliate_id ] = $row;
			}
		}
	}

	/**
	 * Hydrate a mapping row for the list page.
	 *
	 * @param  array $mapping Raw mapping row.
	 * @return array<string, mixed>
	 */
	protected function hydrate_mapping_for_list( $mapping ) {
		$coupon_id        = isset( $mapping['coupon_id'] ) ? absint( $mapping['coupon_id'] ) : 0;
		$affiliate_id     = isset( $mapping['affiliate_id'] ) ? absint( $mapping['affiliate_id'] ) : 0;
		$coupon           = $this->get_coupon_snapshot( $coupon_id );
		$affiliate        = $this->get_affiliate_record( $affiliate_id );
		$coupon_code      = ! empty( $coupon['coupon_code'] ) ? $coupon['coupon_code'] : ( isset( $mapping['coupon_code_snapshot'] ) ? $mapping['coupon_code_snapshot'] : '' );
		$mapping['id']    = isset( $mapping['id'] ) ? absint( $mapping['id'] ) : 0;
		$mapping['notes'] = isset( $mapping['notes'] ) ? $mapping['notes'] : '';

		$mapping['record_type']                  = 'mapping';
		$mapping['coupon_code_display']          = NXTAF_Config::format_coupon_code_for_display( $coupon_code );
		$mapping['affiliate_label']              = $this->build_affiliate_label( $affiliate );
		$mapping['mapping_status_label']         = NXTAF_Config::get_coupon_mapping_status_label( isset( $mapping['mapping_status'] ) ? $mapping['mapping_status'] : '' );
		$mapping['coupon_status_snapshot_label'] = NXTAF_Config::get_coupon_status_snapshot_label( isset( $mapping['coupon_status_snapshot'] ) ? $mapping['coupon_status_snapshot'] : '' );
		$mapping['discount_type']                = isset( $coupon['discount_type_label'] ) ? $coupon['discount_type_label'] : __( 'Unavailable', 'nxt-affiliate' );
		$mapping['amount_display']               = isset( $coupon['amount_display'] ) && '' !== $coupon['amount_display'] ? $coupon['amount_display'] : __( 'Unavailable', 'nxt-affiliate' );
		$mapping['expiry_date_display']          = isset( $coupon['expiry_date_display'] ) && '' !== $coupon['expiry_date_display'] ? $coupon['expiry_date_display'] : __( 'No expiry', 'nxt-affiliate' );
		$mapping['usage_limit_display']          = isset( $coupon['usage_limit_display'] ) ? $coupon['usage_limit_display'] : __( 'Unlimited', 'nxt-affiliate' );
		$mapping['usage_count_display']          = isset( $coupon['usage_count_display'] ) ? $coupon['usage_count_display'] : '0';
		$mapping['edit_in_woocommerce_url']      = isset( $coupon['edit_url'] ) ? $coupon['edit_url'] : '';
		$mapping['notes_preview']                = $this->shorten_text( isset( $mapping['notes'] ) ? $mapping['notes'] : '' );
		$mapping['coupon_live_status']           = isset( $coupon['status'] ) ? $coupon['status'] : '';
		$mapping['coupon_live_status_label']     = isset( $coupon['status_label'] ) ? $coupon['status_label'] : '';

		return $mapping;
	}

	/**
	 * Hydrate a mapping context for the view/edit pages.
	 *
	 * @param  array $mapping Raw mapping row.
	 * @return array<string, mixed>
	 */
	protected function hydrate_mapping_for_detail( $mapping ) {
		$coupon_id  = isset( $mapping['coupon_id'] ) ? absint( $mapping['coupon_id'] ) : 0;
		$coupon     = $this->get_coupon_snapshot( $coupon_id );
		$affiliate  = $this->get_affiliate_record( isset( $mapping['affiliate_id'] ) ? absint( $mapping['affiliate_id'] ) : 0 );
		$mapping_id = isset( $mapping['id'] ) ? absint( $mapping['id'] ) : 0;

		$mapping['mapping_status_label']         = NXTAF_Config::get_coupon_mapping_status_label( isset( $mapping['mapping_status'] ) ? $mapping['mapping_status'] : '' );
		$mapping['coupon_status_snapshot_label'] = NXTAF_Config::get_coupon_status_snapshot_label( isset( $mapping['coupon_status_snapshot'] ) ? $mapping['coupon_status_snapshot'] : '' );
		$mapping['coupon_code_display']          = NXTAF_Config::format_coupon_code_for_display( ! empty( $coupon['coupon_code'] ) ? $coupon['coupon_code'] : ( isset( $mapping['coupon_code_snapshot'] ) ? $mapping['coupon_code_snapshot'] : '' ) );
		$mapping['discount_type']                = isset( $coupon['discount_type_label'] ) ? $coupon['discount_type_label'] : __( 'Unavailable', 'nxt-affiliate' );
		$mapping['amount_display']               = isset( $coupon['amount_display'] ) && '' !== $coupon['amount_display'] ? $coupon['amount_display'] : __( 'Unavailable', 'nxt-affiliate' );
		$mapping['expiry_date_display']          = isset( $coupon['expiry_date_display'] ) && '' !== $coupon['expiry_date_display'] ? $coupon['expiry_date_display'] : __( 'No expiry', 'nxt-affiliate' );
		$mapping['created_by_label']             = $this->get_user_display_label( isset( $mapping['created_by'] ) ? absint( $mapping['created_by'] ) : 0 );

		return array(
			'is_unassigned' => false,
			'woo_available' => $this->is_woocommerce_available(),
			'mapping'       => $mapping,
			'coupon'        => $coupon,
			'affiliate'     => $affiliate,
			'edit_url'      => add_query_arg(
				array(
					'page'       => NXTAF_Config::get_coupons_page_slug(),
					'action'     => 'edit',
					'mapping_id' => $mapping_id,
				),
				admin_url( 'admin.php' )
			),
			'view_url'      => add_query_arg(
				array(
					'page'       => NXTAF_Config::get_coupons_page_slug(),
					'action'     => 'view',
					'mapping_id' => $mapping_id,
				),
				admin_url( 'admin.php' )
			),
		);
	}

	/**
	 * Build a list row for an unassigned WooCommerce coupon.
	 *
	 * @param  int $coupon_id Coupon ID.
	 * @return array<string, mixed>
	 */
	protected function build_unassigned_coupon_item( $coupon_id ) {
		$coupon = $this->get_coupon_snapshot( $coupon_id, true );

		return array(
			'id'                           => 0,
			'record_type'                  => 'unassigned',
			'mapping_number'               => '',
			'coupon_id'                    => $coupon_id,
			'coupon_code_snapshot'         => isset( $coupon['coupon_code'] ) ? $coupon['coupon_code'] : '',
			'coupon_code_display'          => NXTAF_Config::format_coupon_code_for_display( isset( $coupon['coupon_code'] ) ? $coupon['coupon_code'] : '' ),
			'affiliate_id'                 => 0,
			'affiliate_label'              => __( 'Unassigned', 'nxt-affiliate' ),
			'mapping_status'               => 'unassigned',
			'mapping_status_label'         => __( 'Unassigned', 'nxt-affiliate' ),
			'coupon_status_snapshot'       => isset( $coupon['status'] ) ? $coupon['status'] : 'invalid',
			'coupon_status_snapshot_label' => isset( $coupon['status_label'] ) ? $coupon['status_label'] : __( 'Invalid', 'nxt-affiliate' ),
			'discount_type'                => isset( $coupon['discount_type_label'] ) ? $coupon['discount_type_label'] : __( 'Unavailable', 'nxt-affiliate' ),
			'amount_display'               => isset( $coupon['amount_display'] ) ? $coupon['amount_display'] : __( 'Unavailable', 'nxt-affiliate' ),
			'expiry_date_display'          => isset( $coupon['expiry_date_display'] ) && '' !== $coupon['expiry_date_display'] ? $coupon['expiry_date_display'] : __( 'No expiry', 'nxt-affiliate' ),
			'usage_limit_display'          => isset( $coupon['usage_limit_display'] ) ? $coupon['usage_limit_display'] : __( 'Unlimited', 'nxt-affiliate' ),
			'usage_count_display'          => isset( $coupon['usage_count_display'] ) ? $coupon['usage_count_display'] : '0',
			'edit_in_woocommerce_url'      => isset( $coupon['edit_url'] ) ? $coupon['edit_url'] : '',
			'notes_preview'                => '',
			'created_at'                   => '',
			'updated_at'                   => '',
			'last_synced_at'               => '',
		);
	}

	/**
	 * Build an unassigned coupon context for the view/edit pages.
	 *
	 * @param  array $coupon Coupon snapshot.
	 * @return array<string, mixed>
	 */
	protected function build_unassigned_coupon_context( $coupon ) {
		$coupon_id = isset( $coupon['coupon_id'] ) ? absint( $coupon['coupon_id'] ) : 0;

		return array(
			'is_unassigned' => true,
			'woo_available' => $this->is_woocommerce_available(),
			'mapping'       => array(
				'id'                           => 0,
				'mapping_number'               => '',
				'affiliate_id'                 => 0,
				'coupon_id'                    => $coupon_id,
				'coupon_code_snapshot'         => isset( $coupon['coupon_code'] ) ? $coupon['coupon_code'] : '',
				'coupon_code_display'          => NXTAF_Config::format_coupon_code_for_display( isset( $coupon['coupon_code'] ) ? $coupon['coupon_code'] : '' ),
				'mapping_status'               => 'unassigned',
				'mapping_status_label'         => __( 'Unassigned', 'nxt-affiliate' ),
				'coupon_status_snapshot'       => isset( $coupon['status'] ) ? $coupon['status'] : 'invalid',
				'coupon_status_snapshot_label' => isset( $coupon['status_label'] ) ? $coupon['status_label'] : __( 'Invalid', 'nxt-affiliate' ),
				'notes'                        => '',
				'created_at'                   => '',
				'updated_at'                   => '',
				'last_synced_at'               => '',
			),
			'coupon'        => $coupon,
			'affiliate'     => null,
			'edit_url'      => add_query_arg(
				array(
					'page'      => NXTAF_Config::get_coupons_page_slug(),
					'action'    => 'edit',
					'coupon_id' => $coupon_id,
				),
				admin_url( 'admin.php' )
			),
			'view_url'      => add_query_arg(
				array(
					'page'      => NXTAF_Config::get_coupons_page_slug(),
					'action'    => 'view',
					'coupon_id' => $coupon_id,
				),
				admin_url( 'admin.php' )
			),
		);
	}

	/**
	 * Get a coupon snapshot by coupon ID.
	 *
	 * @param  int  $coupon_id     Coupon ID.
	 * @param  bool $force_refresh Whether to bypass cache.
	 * @return array<string, mixed>
	 */
	protected function get_coupon_snapshot( $coupon_id, $force_refresh = false ) {
		$coupon_id = absint( $coupon_id );

		if ( $coupon_id < 1 ) {
			return $this->build_empty_coupon_snapshot( 0, 'invalid' );
		}

		if ( ! $force_refresh && isset( $this->coupon_cache[ $coupon_id ] ) ) {
			return $this->coupon_cache[ $coupon_id ];
		}

		if ( ! $this->is_woocommerce_available() ) {
			$snapshot                         = $this->build_empty_coupon_snapshot( $coupon_id, 'invalid' );
			$this->coupon_cache[ $coupon_id ] = $snapshot;

			return $snapshot;
		}

		$coupon = null;

		try {
			$coupon = new WC_Coupon( $coupon_id );
		} catch ( Exception $exception ) {
			$coupon = null;
		}

		if ( ! $coupon instanceof WC_Coupon || $coupon->get_id() < 1 || 'shop_coupon' !== get_post_type( $coupon_id ) ) {
			$snapshot                         = $this->build_empty_coupon_snapshot( $coupon_id, 'deleted' );
			$this->coupon_cache[ $coupon_id ] = $snapshot;

			return $snapshot;
		}

		$post_status      = (string) get_post_status( $coupon_id );
		$date_expires     = $coupon->get_date_expires();
		$expiry_timestamp = $date_expires instanceof WC_DateTime ? (int) $date_expires->getTimestamp() : 0;
		$status           = $this->determine_coupon_status( $post_status, $coupon, $expiry_timestamp );
		$discount_type    = (string) $coupon->get_discount_type();
		$coupon_code      = (string) $coupon->get_code();

		$snapshot = array(
			'found'                        => true,
			'coupon_id'                    => $coupon_id,
			'coupon_code'                  => $coupon_code,
			'coupon_code_display'          => NXTAF_Config::format_coupon_code_for_display( $coupon_code ),
			'status'                       => $status,
			'status_label'                 => NXTAF_Config::get_coupon_status_snapshot_label( $status ),
			'post_status'                  => $post_status,
			'discount_type'                => $discount_type,
			'discount_type_label'          => $this->get_discount_type_label( $discount_type ),
			'amount_raw'                   => (string) $coupon->get_amount(),
			'amount_display'               => $this->format_coupon_amount( $discount_type, $coupon->get_amount() ),
			'expiry_timestamp'             => $expiry_timestamp,
			'expiry_date_display'          => $this->format_coupon_expiry( $expiry_timestamp ),
			'usage_limit'                  => $coupon->get_usage_limit(),
			'usage_limit_display'          => $coupon->get_usage_limit() ? (string) $coupon->get_usage_limit() : __( 'Unlimited', 'nxt-affiliate' ),
			'usage_count'                  => (int) $coupon->get_usage_count(),
			'usage_count_display'          => (string) (int) $coupon->get_usage_count(),
			'product_restriction_summary'  => $this->build_product_restriction_summary( $coupon ),
			'category_restriction_summary' => $this->build_category_restriction_summary( $coupon ),
			'edit_url'                     => $this->get_coupon_edit_url( $coupon_id ),
		);

		$this->coupon_cache[ $coupon_id ] = $snapshot;

		if ( '' !== $coupon_code ) {
			$this->coupon_code_cache[ strtolower( $coupon_code ) ] = $snapshot;
		}

		return $snapshot;
	}

	/**
	 * Resolve a coupon snapshot from a coupon code or ID.
	 *
	 * @param  int|string $coupon_code_or_id Coupon code or ID.
	 * @param  bool       $force_refresh     Whether to bypass cache.
	 * @return array<string, mixed>
	 */
	protected function get_coupon_snapshot_from_identifier( $coupon_code_or_id, $force_refresh = false ) {
		if ( is_int( $coupon_code_or_id ) ) {
			return $this->get_coupon_snapshot( absint( $coupon_code_or_id ), $force_refresh );
		}

		$coupon_code = strtolower( trim( sanitize_text_field( (string) $coupon_code_or_id ) ) );

		if ( '' === $coupon_code ) {
			return $this->build_empty_coupon_snapshot( 0, 'invalid' );
		}

		if ( ! $force_refresh && isset( $this->coupon_code_cache[ $coupon_code ] ) ) {
			return $this->coupon_code_cache[ $coupon_code ];
		}

		if ( ! $this->is_woocommerce_available() ) {
			return $this->build_empty_coupon_snapshot( 0, 'invalid' );
		}

		$coupon_id = absint( wc_get_coupon_id_by_code( $coupon_code ) );

		if ( $coupon_id > 0 ) {
			return $this->get_coupon_snapshot( $coupon_id, $force_refresh );
		}

		if ( is_numeric( $coupon_code ) ) {
			return $this->get_coupon_snapshot( absint( $coupon_code ), $force_refresh );
		}

		return $this->build_empty_coupon_snapshot( 0, 'deleted' );
	}

	/**
	 * Build a stored-sync payload for one mapping.
	 *
	 * @param  array $mapping Mapping row.
	 * @return array<string, mixed>
	 */
	protected function build_sync_update_data( $mapping ) {
		$coupon    = $this->get_coupon_snapshot( isset( $mapping['coupon_id'] ) ? absint( $mapping['coupon_id'] ) : 0, true );
		$timestamp = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$status    = isset( $coupon['status'] ) ? $coupon['status'] : 'deleted';

		return array(
			'coupon' => $coupon,
			'data'   => array(
				'coupon_code_snapshot'   => ! empty( $coupon['coupon_code'] ) ? $coupon['coupon_code'] : ( isset( $mapping['coupon_code_snapshot'] ) ? $mapping['coupon_code_snapshot'] : '' ),
				'coupon_status_snapshot' => $status,
				'mapping_status'         => $this->resolve_saved_mapping_status( isset( $mapping['mapping_status'] ) ? $mapping['mapping_status'] : 'active', $status ),
				'last_synced_at'         => $timestamp,
				'updated_at'             => $timestamp,
				'updated_by'             => get_current_user_id(),
			),
		);
	}

	/**
	 * Resolve the stored mapping status from a requested status and live coupon state.
	 *
	 * @param  string $requested_status Requested mapping status.
	 * @param  string $coupon_status    Live coupon status.
	 * @return string
	 */
	protected function resolve_saved_mapping_status( $requested_status, $coupon_status ) {
		$requested_status = sanitize_key( $requested_status );
		$coupon_status    = sanitize_key( $coupon_status );

		switch ( $coupon_status ) {
			case 'deleted':
				return 'orphaned';

			case 'expired':
				return 'inactive' === $requested_status ? 'inactive' : 'expired';

			case 'draft':
			case 'invalid':
				return 'inactive';

			default:
				return in_array( $requested_status, array( 'active', 'inactive' ), true ) ? $requested_status : 'inactive';
		}
	}

	/**
	 * Normalize one applied coupon code.
	 *
	 * @param  mixed $coupon_code Raw coupon code.
	 * @return string
	 */
	protected function normalize_applied_coupon_code( $coupon_code ) {
		$coupon_code = NXTAF_Sanitizer::clean_text( $coupon_code );

		if ( '' === $coupon_code ) {
			return '';
		}

		if ( function_exists( 'wc_format_coupon_code' ) ) {
			return (string) wc_format_coupon_code( $coupon_code );
		}

		return $coupon_code;
	}

	/**
	 * Determine the live coupon status.
	 *
	 * @param  string    $post_status      Coupon post status.
	 * @param  WC_Coupon $coupon           Coupon object.
	 * @param  int       $expiry_timestamp Expiry timestamp.
	 * @return string
	 */
	protected function determine_coupon_status( $post_status, $coupon, $expiry_timestamp ) {
		$post_status = sanitize_key( $post_status );

		if ( '' === trim( (string) $coupon->get_code() ) ) {
			return 'invalid';
		}

		if ( 'trash' === $post_status ) {
			return 'deleted';
		}

		if ( in_array( $post_status, array( 'draft', 'pending', 'future', 'auto-draft' ), true ) ) {
			return 'draft';
		}

		if ( ! in_array( $post_status, array( 'publish', 'private' ), true ) ) {
			return 'invalid';
		}

		if ( $expiry_timestamp > 0 && $expiry_timestamp < time() ) {
			return 'expired';
		}

		return 'valid';
	}

	/**
	 * Get a display label for a discount type.
	 *
	 * @param  string $discount_type Discount type key.
	 * @return string
	 */
	protected function get_discount_type_label( $discount_type ) {
		$discount_type = sanitize_key( $discount_type );

		if ( function_exists( 'wc_get_coupon_types' ) ) {
			$types = wc_get_coupon_types();

			if ( isset( $types[ $discount_type ] ) ) {
				return (string) $types[ $discount_type ];
			}
		}

		if ( '' === $discount_type ) {
			return __( 'Unavailable', 'nxt-affiliate' );
		}

		return ucwords( str_replace( '_', ' ', $discount_type ) );
	}

	/**
	 * Format a coupon amount for display.
	 *
	 * @param  string $discount_type Discount type.
	 * @param  mixed  $amount        Raw amount.
	 * @return string
	 */
	protected function format_coupon_amount( $discount_type, $amount ) {
		$amount = is_scalar( $amount ) ? (float) $amount : 0.0;

		if ( 'percent' === $discount_type ) {
			return rtrim( rtrim( number_format( $amount, 2, '.', '' ), '0' ), '.' ) . '%';
		}

		if ( function_exists( 'wc_price' ) ) {
			return wp_strip_all_tags( wc_price( $amount ) );
		}

		return (string) $amount;
	}

	/**
	 * Format a coupon expiry timestamp for display.
	 *
	 * @param  int $expiry_timestamp UTC expiry timestamp.
	 * @return string
	 */
	protected function format_coupon_expiry( $expiry_timestamp ) {
		$expiry_timestamp = absint( $expiry_timestamp );

		if ( $expiry_timestamp < 1 ) {
			return '';
		}

		return wp_date( get_option( 'date_format' ), $expiry_timestamp, wp_timezone() );
	}

	/**
	 * Build a summary of coupon product restrictions.
	 *
	 * @param  WC_Coupon $coupon Coupon object.
	 * @return string
	 */
	protected function build_product_restriction_summary( $coupon ) {
		$included = is_callable( array( $coupon, 'get_product_ids' ) ) ? array_filter( array_map( 'absint', (array) $coupon->get_product_ids() ) ) : array();
		$excluded = is_callable( array( $coupon, 'get_excluded_product_ids' ) ) ? array_filter( array_map( 'absint', (array) $coupon->get_excluded_product_ids() ) ) : array();

		if ( empty( $included ) && empty( $excluded ) ) {
			return __( 'No product restrictions', 'nxt-affiliate' );
		}

		$parts = array();

		if ( ! empty( $included ) ) {
			$parts[] = sprintf(
			/* translators: %d: included products count */
				_n( '%d included product', '%d included products', count( $included ), 'nxt-affiliate' ),
				count( $included )
			);
		}

		if ( ! empty( $excluded ) ) {
			$parts[] = sprintf(
			/* translators: %d: excluded products count */
				_n( '%d excluded product', '%d excluded products', count( $excluded ), 'nxt-affiliate' ),
				count( $excluded )
			);
		}

		return implode( ', ', $parts );
	}

	/**
	 * Build a summary of coupon category restrictions.
	 *
	 * @param  WC_Coupon $coupon Coupon object.
	 * @return string
	 */
	protected function build_category_restriction_summary( $coupon ) {
		$included = is_callable( array( $coupon, 'get_product_categories' ) ) ? array_filter( array_map( 'absint', (array) $coupon->get_product_categories() ) ) : array();
		$excluded = is_callable( array( $coupon, 'get_excluded_product_categories' ) ) ? array_filter( array_map( 'absint', (array) $coupon->get_excluded_product_categories() ) ) : array();

		if ( empty( $included ) && empty( $excluded ) ) {
			return __( 'No category restrictions', 'nxt-affiliate' );
		}

		$parts = array();

		if ( ! empty( $included ) ) {
			$parts[] = sprintf(
			/* translators: %d: included categories count */
				_n( '%d included category', '%d included categories', count( $included ), 'nxt-affiliate' ),
				count( $included )
			);
		}

		if ( ! empty( $excluded ) ) {
			$parts[] = sprintf(
			/* translators: %d: excluded categories count */
				_n( '%d excluded category', '%d excluded categories', count( $excluded ), 'nxt-affiliate' ),
				count( $excluded )
			);
		}

		return implode( ', ', $parts );
	}

	/**
	 * Get the WooCommerce coupon edit URL.
	 *
	 * @param  int $coupon_id Coupon ID.
	 * @return string
	 */
	protected function get_coupon_edit_url( $coupon_id ) {
		$coupon_id = absint( $coupon_id );

		if ( $coupon_id < 1 || 'shop_coupon' !== get_post_type( $coupon_id ) ) {
			return '';
		}

		return add_query_arg(
			array(
				'post'   => $coupon_id,
				'action' => 'edit',
			),
			admin_url( 'post.php' )
		);
	}

	/**
	 * Build a fallback coupon snapshot.
	 *
	 * @param  int    $coupon_id Coupon ID.
	 * @param  string $status    Coupon status.
	 * @return array<string, mixed>
	 */
	protected function build_empty_coupon_snapshot( $coupon_id, $status ) {
		return array(
			'found'                        => false,
			'coupon_id'                    => absint( $coupon_id ),
			'coupon_code'                  => '',
			'coupon_code_display'          => '',
			'status'                       => $status,
			'status_label'                 => NXTAF_Config::get_coupon_status_snapshot_label( $status ),
			'post_status'                  => '',
			'discount_type'                => '',
			'discount_type_label'          => __( 'Unavailable', 'nxt-affiliate' ),
			'amount_raw'                   => '',
			'amount_display'               => __( 'Unavailable', 'nxt-affiliate' ),
			'expiry_timestamp'             => 0,
			'expiry_date_display'          => '',
			'usage_limit'                  => 0,
			'usage_limit_display'          => __( 'Unavailable', 'nxt-affiliate' ),
			'usage_count'                  => 0,
			'usage_count_display'          => '0',
			'product_restriction_summary'  => __( 'Unavailable', 'nxt-affiliate' ),
			'category_restriction_summary' => __( 'Unavailable', 'nxt-affiliate' ),
			'edit_url'                     => '',
		);
	}

	/**
	 * Build an affiliate label from an affiliate record.
	 *
	 * @param  array|null $affiliate Affiliate data.
	 * @return string
	 */
	protected function build_affiliate_label( $affiliate ) {
		if ( empty( $affiliate ) || ! is_array( $affiliate ) ) {
			return __( 'Unassigned', 'nxt-affiliate' );
		}

		return trim(
			sprintf(
				'%1$s (%2$s)',
				isset( $affiliate['full_name'] ) ? $affiliate['full_name'] : __( 'Affiliate', 'nxt-affiliate' ),
				isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : ''
			)
		);
	}

	/**
	 * Format affiliate rows into select options.
	 *
	 * @param  array $affiliates Affiliate rows.
	 * @return array<int, array<string, mixed>>
	 */
	protected function format_affiliate_options( $affiliates ) {
		$options = array();

		foreach ( $affiliates as $affiliate ) {
			$affiliate_id = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;

			if ( $affiliate_id < 1 ) {
				continue;
			}

			$options[ $affiliate_id ] = array(
				'id'    => $affiliate_id,
				'label' => $this->build_affiliate_option_label( $affiliate ),
			);
		}

		return array_values( $options );
	}

	/**
	 * Build an admin-friendly affiliate option label.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return string
	 */
	protected function build_affiliate_option_label( $affiliate ) {
		$label = $this->build_affiliate_label( $affiliate );

		if ( ! empty( $affiliate['is_trashed'] ) ) {
			return $label . ' - ' . __( 'Trashed', 'nxt-affiliate' );
		}

		$status = isset( $affiliate['affiliate_status'] ) ? sanitize_key( $affiliate['affiliate_status'] ) : '';

		if ( '' !== $status && 'active' !== $status ) {
			return $label . ' - ' . NXTAF_Config::get_affiliate_status_label( $status );
		}

		return $label;
	}

	/**
	 * Build a readable user label for stored admin IDs.
	 *
	 * @param  int $user_id User ID.
	 * @return string
	 */
	protected function get_user_display_label( $user_id ) {
		$user_id = absint( $user_id );

		if ( $user_id < 1 ) {
			return __( 'System', 'nxt-affiliate' );
		}

		$user = get_userdata( $user_id );

		if ( $user instanceof WP_User ) {
			if ( ! empty( $user->display_name ) ) {
				return $user->display_name;
			}

			if ( ! empty( $user->user_login ) ) {
				return $user->user_login;
			}
		}

		return sprintf(
		/* translators: %d: WordPress user ID */
			__( 'User #%d', 'nxt-affiliate' ),
			$user_id
		);
	}

	/**
	 * Build the sync success message.
	 *
	 * @param  array $summary Sync summary.
	 * @return string
	 */
	protected function build_sync_message( $summary ) {
		return sprintf(
		/* translators: 1: synced count, 2: expired count, 3: orphaned count, 4: unassigned count */
			__( 'WooCommerce coupon sync completed successfully. Synced %1$d coupon mappings. %2$d expired, %3$d orphaned, %4$d unassigned.', 'nxt-affiliate' ),
			isset( $summary['synced'] ) ? (int) $summary['synced'] : 0,
			isset( $summary['expired'] ) ? (int) $summary['expired'] : 0,
			isset( $summary['orphaned'] ) ? (int) $summary['orphaned'] : 0,
			isset( $summary['unassigned'] ) ? (int) $summary['unassigned'] : 0
		);
	}

	/**
	 * Shorten long text for list previews.
	 *
	 * @param  string $text   Text to shorten.
	 * @param  int    $length Maximum length.
	 * @return string
	 */
	protected function shorten_text( $text, $length = 60 ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );

		if ( strlen( $text ) <= $length ) {
			return $text;
		}

		return substr( $text, 0, max( 1, $length - 3 ) ) . '...';
	}

	/**
	 * Clear request-level runtime caches.
	 *
	 * @return void
	 */
	protected function clear_runtime_cache() {
		$this->coupon_cache      = array();
		$this->coupon_code_cache = array();
		$this->affiliate_cache   = array();
	}

	/**
	 * Dispatch a coupon-related audit event.
	 *
	 * @param  string $event   Event key.
	 * @param  array  $subject Event subject.
	 * @param  array  $context Event context.
	 * @return void
	 */
	protected function dispatch_coupon_event( $event, $subject, $context = array() ) {
		if ( $this->audit_service instanceof NXTAF_Audit_Service && method_exists( $this->audit_service, $event ) ) {
			$this->audit_service->{$event}( $subject, $context );
			return;
		}

		do_action( 'nxtaf_audit_event', $event, $subject, $context );
		do_action( 'nxtaf_' . $event, $subject, $context );
	}

	/**
	 * Format the final coupon mapping number.
	 *
	 * @param  int $mapping_id Mapping ID.
	 * @return string
	 */
	protected function format_mapping_number( $mapping_id ) {
		$padding = max( 1, NXTAF_Config::get_coupon_mapping_number_padding() );

		return NXTAF_Config::get_coupon_mapping_number_prefix() . str_pad( (string) absint( $mapping_id ), $padding, '0', STR_PAD_LEFT );
	}

	/**
	 * Generate a temporary coupon mapping number.
	 *
	 * @return string
	 */
	protected function generate_temporary_mapping_number() {
		return 'TEMP-CPM-' . gmdate( 'YmdHis' ) . '-' . wp_generate_password( 4, false, false );
	}

	/**
	 * Build the future Tracking resolution result structure.
	 *
	 * @param  bool       $found     Whether a coupon was found.
	 * @param  bool       $allowed   Whether the resolution is allowed.
	 * @param  array|null $affiliate Affiliate data.
	 * @param  array|null $mapping   Mapping data.
	 * @param  array|null $coupon    Coupon data.
	 * @param  string     $reason    Reason code.
	 * @param  array      $warnings  Warnings.
	 * @return array<string, mixed>
	 */
	protected function build_coupon_resolution_result( $found, $allowed, $affiliate, $mapping, $coupon, $reason, $warnings = array() ) {
		return array(
			'found'     => (bool) $found,
			'allowed'   => (bool) $allowed,
			'affiliate' => is_array( $affiliate ) ? $affiliate : null,
			'mapping'   => is_array( $mapping ) ? $mapping : null,
			'coupon'    => is_array( $coupon ) ? $coupon : null,
			'reason'    => (string) $reason,
			'warnings'  => is_array( $warnings ) ? array_values( $warnings ) : array(),
		);
	}
}
