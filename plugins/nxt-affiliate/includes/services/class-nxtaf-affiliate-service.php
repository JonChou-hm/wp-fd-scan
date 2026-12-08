<?php
/**
 * Affiliate business logic.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Affiliate_Service
 */
class NXTAF_Affiliate_Service {


	/**
	 * Affiliates DAO.
	 *
	 * @var NXTAF_Affiliate_DAO
	 */
	protected $affiliate_dao;

	/**
	 * Affiliate validator.
	 *
	 * @var NXTAF_Affiliate_Validator
	 */
	protected $validator;

	/**
	 * Applications DAO.
	 *
	 * @var NXTAF_Application_DAO
	 */
	protected $application_dao;

	/**
	 * Universal identity resolver.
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
	 * Request-level user label cache.
	 *
	 * @var array<int, string>
	 */
	protected $user_label_cache = array();

	/**
	 * Request-level source application cache.
	 *
	 * @var array<int, array<string, mixed>|false>
	 */
	protected $source_application_cache = array();

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Affiliate_DAO               $affiliate_dao     Affiliates DAO.
	 * @param NXTAF_Affiliate_Validator         $validator         Validator.
	 * @param NXTAF_Application_DAO             $application_dao   Applications DAO.
	 * @param NXTAF_Affiliate_Identity_Resolver $identity_resolver Identity resolver.
	 * @param NXTAF_Audit_Service               $audit_service     Audit service.
	 */
	public function __construct( $affiliate_dao, $validator, $application_dao, $identity_resolver = null, $audit_service = null ) {
		$this->affiliate_dao     = $affiliate_dao;
		$this->validator         = $validator;
		$this->application_dao   = $application_dao;
		$this->identity_resolver = $identity_resolver;
		$this->audit_service     = $audit_service;
	}

	/**
	 * Prepare affiliate list query args.
	 *
	 * @param  array $raw_input Raw request data.
	 * @return array<string, mixed>
	 */
	public function prepare_list_query_args( $raw_input ) {
		$args = $this->validator->validate_list_args( $raw_input );

		$args['include_trashed'] = 'trash' === $args['affiliate_status'];
		$args['only_trashed']    = 'trash' === $args['affiliate_status'];

		$args['date_from_utc'] = ! empty( $args['date_from'] )
		? NXTAF_Datetime_Helper::local_date_to_utc_boundary( $args['date_from'], 'start' )
		: '';
		$args['date_to_utc']   = ! empty( $args['date_to'] )
		? NXTAF_Datetime_Helper::local_date_to_utc_boundary( $args['date_to'], 'end' )
		: '';

		return $args;
	}

	/**
	 * Get paginated affiliates.
	 *
	 * @param  array $args Query args.
	 * @return array<string, mixed>
	 */
	public function get_affiliates( $args ) {
		$list = $this->affiliate_dao->get_affiliates( $args );
		$this->prime_list_display_caches( $list['items'] );

		foreach ( $list['items'] as $index => $affiliate ) {
			$list['items'][ $index ] = $this->hydrate_affiliate( $affiliate );
		}

		return $list;
	}

	/**
	 * Get one affiliate.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate( $affiliate_id ) {
		$id_validation = $this->validator->validate_affiliate_id( $affiliate_id );

		if ( ! NXTAF_Response::is_success( $id_validation ) ) {
			return null;
		}

		$affiliate = $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver
		? $this->identity_resolver->get_affiliate_by_id( $id_validation['data']['id'] )
		: $this->affiliate_dao->get_affiliate( $id_validation['data']['id'], true );

		if ( empty( $affiliate ) ) {
			return null;
		}

		return $this->hydrate_affiliate( $affiliate );
	}

	/**
	 * Count affiliates by status.
	 *
	 * @return array<string, int>
	 */
	public function count_affiliates_by_status() {
		$counts          = $this->affiliate_dao->count_affiliates_by_status();
		$counts['trash'] = $this->affiliate_dao->count_trashed_affiliates();

		return $counts;
	}

	/**
	 * Create or sync an affiliate from an approved application.
	 *
	 * @param  array $application Approved application data.
	 * @param  int   $approved_by Approving user ID.
	 * @return array<string, mixed>
	 */
	public function create_from_application( $application, $approved_by = 0 ) {
		$application_id = isset( $application['id'] ) ? absint( $application['id'] ) : 0;
		$email          = isset( $application['email'] ) ? strtolower( sanitize_email( $application['email'] ) ) : '';
		$username       = $this->validator->sanitize_username( $this->get_application_field( $application, 'username' ) );
		$wp_user_id     = $this->resolve_application_wp_user_id( $application );
		$timestamp      = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$approved_by    = absint( $approved_by );

		if ( $application_id < 1 || '' === $email ) {
			return NXTAF_Response::error( __( 'The approved application data is incomplete.', 'nxt-affiliate' ) );
		}

		$existing_by_application = $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver
		? $this->identity_resolver->get_affiliate_by_application_id( $application_id, true )
		: $this->affiliate_dao->get_affiliate_by_application_id( $application_id, true );

		if ( ! empty( $existing_by_application ) ) {
			if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver && $this->identity_resolver->is_affiliate_trashed( $existing_by_application ) ) {
				return NXTAF_Response::error( __( 'The affiliate linked to this application is currently in Trash. Restore the affiliate instead of creating a new one.', 'nxt-affiliate' ) );
			}

			$existing_by_application = $this->maybe_link_affiliate_to_wp_user( $existing_by_application, $wp_user_id, $email );

			return NXTAF_Response::success(
				__( 'Affiliate already exists for this application.', 'nxt-affiliate' ),
				array(
					'affiliate' => $this->hydrate_affiliate( $existing_by_application ),
				)
			);
		}

		$existing_by_wp_user = $wp_user_id > 0
			? (
				$this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver
				? $this->identity_resolver->get_affiliate_by_wp_user_id( $wp_user_id, true )
				: $this->affiliate_dao->get_affiliate_by_wp_user_id( $wp_user_id, true )
			)
			: null;

		$existing_by_email = $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver
		? $this->identity_resolver->get_affiliate_by_email( $email, true )
		: $this->affiliate_dao->get_affiliate_by_email( $email, true );

		if (
			! empty( $existing_by_wp_user ) &&
			! empty( $existing_by_email ) &&
			isset( $existing_by_wp_user['id'], $existing_by_email['id'] ) &&
			absint( $existing_by_wp_user['id'] ) !== absint( $existing_by_email['id'] )
		) {
			return NXTAF_Response::error( __( 'The approved application conflicts with an existing affiliate identity. Review the linked WordPress user and email address before approving again.', 'nxt-affiliate' ) );
		}

		if ( ! empty( $existing_by_wp_user ) ) {
			if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver && $this->identity_resolver->is_affiliate_trashed( $existing_by_wp_user ) ) {
				return NXTAF_Response::error( __( 'A trashed affiliate is already linked to this WordPress user. Restore the affiliate instead of creating a new one.', 'nxt-affiliate' ) );
			}

			if ( '' !== $username && $this->is_username_reserved( $username, isset( $existing_by_wp_user['id'] ) ? absint( $existing_by_wp_user['id'] ) : 0 ) ) {
				return NXTAF_Response::error( __( 'The approved application cannot sync to this affiliate because the requested username is already reserved by another affiliate.', 'nxt-affiliate' ) );
			}

			$update_data = $this->build_sync_payload_from_application( $application, $existing_by_wp_user, $timestamp, $approved_by, $wp_user_id );
			$updated     = $this->affiliate_dao->update_affiliate( $existing_by_wp_user['id'], $update_data );

			if ( ! $updated ) {
				return NXTAF_Response::error( __( 'The existing affiliate could not be synced from the approved application.', 'nxt-affiliate' ) );
			}

			$this->clear_identity_cache();

			return NXTAF_Response::success(
				__( 'Affiliate synced from the approved application.', 'nxt-affiliate' ),
				array(
					'affiliate' => $this->get_affiliate( $existing_by_wp_user['id'] ),
				)
			);
		}

		if ( ! empty( $existing_by_email ) ) {
			if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver && $this->identity_resolver->is_affiliate_trashed( $existing_by_email ) ) {
				return NXTAF_Response::error( __( 'A trashed affiliate already reserves this identity. Restore the affiliate instead of creating a new one.', 'nxt-affiliate' ) );
			}

			if ( '' !== $username && $this->is_username_reserved( $username, isset( $existing_by_email['id'] ) ? absint( $existing_by_email['id'] ) : 0 ) ) {
				return NXTAF_Response::error( __( 'The approved application cannot sync to this affiliate because the requested username is already reserved by another affiliate.', 'nxt-affiliate' ) );
			}

			$update_data = $this->build_sync_payload_from_application( $application, $existing_by_email, $timestamp, $approved_by, $wp_user_id );
			$updated     = $this->affiliate_dao->update_affiliate( $existing_by_email['id'], $update_data );

			if ( ! $updated ) {
				return NXTAF_Response::error( __( 'The existing affiliate could not be synced from the approved application.', 'nxt-affiliate' ) );
			}

			$this->clear_identity_cache();

			return NXTAF_Response::success(
				__( 'Affiliate synced from the approved application.', 'nxt-affiliate' ),
				array(
					'affiliate' => $this->get_affiliate( $existing_by_email['id'] ),
				)
			);
		}

		$payload                     = $this->build_affiliate_payload_from_application( $application, $timestamp, $approved_by, $wp_user_id );
		$payload['affiliate_number'] = $this->generate_temporary_affiliate_number();
		$payload['referral_code']    = $this->generate_unique_referral_code( isset( $application['full_name'] ) ? $application['full_name'] : '' );

		if ( '' !== $payload['username'] && $this->is_username_reserved( $payload['username'] ) ) {
			return NXTAF_Response::error( __( 'The approved application cannot create an affiliate because the requested username is already reserved by another affiliate.', 'nxt-affiliate' ) );
		}

		$affiliate_id = $this->affiliate_dao->insert_affiliate( $payload );

		if ( ! $affiliate_id ) {
			return NXTAF_Response::error( __( 'The affiliate profile could not be created from the approved application.', 'nxt-affiliate' ) );
		}

		$this->affiliate_dao->update_affiliate(
			$affiliate_id,
			array(
				'affiliate_number' => $this->format_affiliate_number( $affiliate_id ),
				'updated_at'       => $timestamp,
			)
		);

		$this->clear_identity_cache();

		return NXTAF_Response::success(
			__( 'Affiliate created from the approved application.', 'nxt-affiliate' ),
			array(
				'affiliate' => $this->get_affiliate( $affiliate_id ),
			)
		);
	}

	/**
	 * Safely link an affiliate row to a WordPress user when the identity is clear.
	 *
	 * @param  array  $affiliate   Affiliate row.
	 * @param  int    $wp_user_id  WordPress user ID.
	 * @param  string $email       Expected affiliate email.
	 * @return array<string, mixed>
	 */
	public function maybe_link_affiliate_to_wp_user( $affiliate, $wp_user_id, $email = '' ) {
		if ( ! is_array( $affiliate ) ) {
			return array();
		}

		$affiliate_id       = isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0;
		$wp_user_id         = absint( $wp_user_id );
		$expected_email     = strtolower( sanitize_email( $email ) );
		$current_wp_user_id = isset( $affiliate['wp_user_id'] ) ? absint( $affiliate['wp_user_id'] ) : 0;
		$current_email      = isset( $affiliate['email'] ) ? strtolower( sanitize_email( $affiliate['email'] ) ) : '';

		if ( $affiliate_id < 1 || $wp_user_id < 1 ) {
			return $affiliate;
		}

		if ( $current_wp_user_id === $wp_user_id ) {
			return $affiliate;
		}

		if ( $current_wp_user_id > 0 ) {
			return $affiliate;
		}

		if ( '' !== $expected_email && '' !== $current_email && $expected_email !== $current_email ) {
			return $affiliate;
		}

		$existing_link = $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver
			? $this->identity_resolver->get_affiliate_by_wp_user_id( $wp_user_id, true )
			: $this->affiliate_dao->get_affiliate_by_wp_user_id( $wp_user_id, true );

		if ( ! empty( $existing_link ) && isset( $existing_link['id'] ) && absint( $existing_link['id'] ) !== $affiliate_id ) {
			return $affiliate;
		}

		$current_affiliate = $this->get_affiliate_record( $affiliate_id );

		if ( empty( $current_affiliate ) ) {
			return $affiliate;
		}

		$current_wp_user_id = isset( $current_affiliate['wp_user_id'] ) ? absint( $current_affiliate['wp_user_id'] ) : 0;
		$current_email      = isset( $current_affiliate['email'] ) ? strtolower( sanitize_email( $current_affiliate['email'] ) ) : '';

		if ( $current_wp_user_id === $wp_user_id || $current_wp_user_id > 0 ) {
			return $current_affiliate;
		}

		if ( '' !== $expected_email && '' !== $current_email && $expected_email !== $current_email ) {
			return $current_affiliate;
		}

		$updated = $this->affiliate_dao->update_affiliate(
			$affiliate_id,
			array(
				'wp_user_id' => $wp_user_id,
				'updated_at' => NXTAF_Datetime_Helper::get_current_utc_mysql(),
			)
		);

		if ( ! $updated ) {
			return $current_affiliate;
		}

		$this->clear_identity_cache();

		$updated_affiliate = $this->get_affiliate_record( $affiliate_id );

		if ( ! empty( $updated_affiliate ) ) {
			$this->dispatch_affiliate_update_events(
				$current_affiliate,
				$updated_affiliate,
				array(
					'change_origin'     => 'wp_user_link_backfill',
					'linked_wp_user_id' => $wp_user_id,
				)
			);

			return $updated_affiliate;
		}

		return $current_affiliate;
	}

	/**
	 * Update an affiliate profile.
	 *
	 * @param  int   $affiliate_id Affiliate ID.
	 * @param  array $raw_input    Submitted fields.
	 * @return array<string, mixed>
	 */
	public function update_affiliate( $affiliate_id, $raw_input ) {
		$validation = $this->validator->validate_edit_payload( $affiliate_id, $raw_input );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$affiliate_id = $validation['data']['id'];
		$values       = $validation['data']['values'];
		$current      = $this->get_affiliate_record( $affiliate_id );

		if ( empty( $current ) ) {
			return NXTAF_Response::error( __( 'Affiliate not found.', 'nxt-affiliate' ) );
		}

		if ( $this->is_trashed_affiliate_record( $current ) ) {
			return NXTAF_Response::error(
				__( 'Trashed affiliates must be restored before they can be edited.', 'nxt-affiliate' ),
				array(
					'form' => __( 'Restore this affiliate from Trash before saving profile changes.', 'nxt-affiliate' ),
				),
				array(
					'id'     => $affiliate_id,
					'values' => $values,
				)
			);
		}

		if ( $this->is_email_reserved( $values['email'], $affiliate_id ) ) {
			return NXTAF_Response::error(
				__( 'This email address is already assigned to another affiliate.', 'nxt-affiliate' ),
				array(
					'email' => __( 'This email address is already assigned to another affiliate.', 'nxt-affiliate' ),
				),
				array(
					'id'     => $affiliate_id,
					'values' => $values,
				)
			);
		}

		if ( '' !== $values['username'] && $this->is_username_reserved( $values['username'], $affiliate_id ) ) {
			return NXTAF_Response::error(
				__( 'This username is already assigned to another affiliate.', 'nxt-affiliate' ),
				array(
					'username' => __( 'This username is already assigned to another affiliate.', 'nxt-affiliate' ),
				),
				array(
					'id'     => $affiliate_id,
					'values' => $values,
				)
			);
		}

		if ( $this->is_referral_code_reserved( $values['referral_code'], $affiliate_id ) ) {
			return NXTAF_Response::error(
				__( 'This referral code is already assigned to another affiliate.', 'nxt-affiliate' ),
				array(
					'referral_code' => __( 'This referral code is already assigned to another affiliate.', 'nxt-affiliate' ),
				),
				array(
					'id'     => $affiliate_id,
					'values' => $values,
				)
			);
		}

		$values['updated_at'] = NXTAF_Datetime_Helper::get_current_utc_mysql();

		if ( ! $this->affiliate_dao->update_affiliate( $affiliate_id, $values ) ) {
			return NXTAF_Response::error(
				__( 'The affiliate profile could not be updated.', 'nxt-affiliate' ),
				array(),
				array(
					'id'     => $affiliate_id,
					'values' => $values,
				)
			);
		}

		$this->clear_identity_cache();

		$updated_affiliate = $this->get_affiliate( $affiliate_id );
		$this->dispatch_affiliate_update_events(
			$current,
			$updated_affiliate,
			array(
				'source' => 'edit',
			)
		);

		return NXTAF_Response::success(
			__( 'Affiliate updated successfully.', 'nxt-affiliate' ),
			array(
				'affiliate' => $updated_affiliate,
			)
		);
	}

	/**
	 * Save quick edit fields.
	 *
	 * @param  int   $affiliate_id Affiliate ID.
	 * @param  array $raw_input    Quick edit payload.
	 * @return array<string, mixed>
	 */
	public function quick_edit( $affiliate_id, $raw_input ) {
		$validation = $this->validator->validate_quick_edit_payload( $affiliate_id, $raw_input );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$affiliate_id = $validation['data']['id'];
		$current      = $this->get_affiliate_record( $affiliate_id );

		if ( empty( $current ) ) {
			return NXTAF_Response::error( __( 'Affiliate not found.', 'nxt-affiliate' ) );
		}

		if ( $this->is_trashed_affiliate_record( $current ) ) {
			return NXTAF_Response::error( __( 'Trashed affiliates must be restored before quick edit can be used.', 'nxt-affiliate' ) );
		}

		$updated = $this->affiliate_dao->update_affiliate(
			$affiliate_id,
			array(
				'affiliate_status' => $validation['data']['affiliate_status'],
				'portal_status'    => $validation['data']['portal_status'],
				'updated_at'       => NXTAF_Datetime_Helper::get_current_utc_mysql(),
			)
		);

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'Quick edit could not be saved.', 'nxt-affiliate' ) );
		}

		$this->clear_identity_cache();

		$updated_affiliate = $this->get_affiliate( $affiliate_id );
		$this->dispatch_affiliate_update_events(
			$current,
			$updated_affiliate,
			array(
				'source' => 'quick_edit',
			)
		);

		return NXTAF_Response::success(
			__( 'Quick edit saved.', 'nxt-affiliate' ),
			array(
				'affiliate' => $updated_affiliate,
			)
		);
	}

	/**
	 * Perform a bulk action.
	 *
	 * @param  string $action        Action key.
	 * @param  array  $affiliate_ids Affiliate IDs.
	 * @return array<string, mixed>
	 */
	public function perform_bulk_action( $action, $affiliate_ids ) {
		$validation = $this->validator->validate_bulk_action( $action, $affiliate_ids );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$action = $validation['data']['action'];

		if ( 'delete' === $action ) {
			$action = 'move_to_trash';
		}

		switch ( $action ) {
			case 'move_to_trash':
				return $this->bulk_move_to_trash( $validation['data']['ids'], get_current_user_id() );

			case 'restore':
				return $this->bulk_restore_from_trash( $validation['data']['ids'] );

			case 'delete_permanently':
				return $this->bulk_delete_affiliates_permanently( $validation['data']['ids'] );
		}

		$processed = 0;
		$errors    = array();

		foreach ( $validation['data']['ids'] as $affiliate_id ) {
			$data    = $this->map_bulk_action_to_update( $validation['data']['action'] );
			$current = $this->get_affiliate_record( $affiliate_id );

			if ( empty( $data ) || empty( $current ) ) {
				$errors[ $affiliate_id ] = __( 'Invalid bulk action.', 'nxt-affiliate' );
				continue;
			}

			if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver && $this->identity_resolver->is_affiliate_trashed( $current ) ) {
				$errors[ $affiliate_id ] = __( 'Trashed affiliates must be restored before status or portal changes can be applied.', 'nxt-affiliate' );
				continue;
			}

			$data['updated_at'] = NXTAF_Datetime_Helper::get_current_utc_mysql();

			if ( $this->affiliate_dao->update_affiliate( $affiliate_id, $data ) ) {
				$this->clear_identity_cache();
				$this->dispatch_affiliate_update_events(
					$current,
					$this->get_affiliate( $affiliate_id ),
					array(
						'source'      => 'bulk_action',
						'bulk_action' => $validation['data']['action'],
					)
				);
				++$processed;
				continue;
			}

			$errors[ $affiliate_id ] = __( 'The affiliate could not be updated.', 'nxt-affiliate' );
		}

		if ( 0 === $processed ) {
			return NXTAF_Response::error( __( 'No affiliates were updated.', 'nxt-affiliate' ), $errors );
		}

		$this->clear_identity_cache();

		return NXTAF_Response::success(
			sprintf(
			/* translators: %d: updated affiliate count */
				_n( '%d affiliate updated.', '%d affiliates updated.', $processed, 'nxt-affiliate' ),
				$processed
			),
			array(
				'processed' => $processed,
				'errors'    => $errors,
			)
		);
	}

	/**
	 * Move a single affiliate to Trash.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @param  int $user_id      User ID.
	 * @return array<string, mixed>
	 */
	public function move_to_trash( $affiliate_id, $user_id = 0 ) {
		$id_validation = $this->validator->validate_affiliate_id( $affiliate_id );

		if ( ! NXTAF_Response::is_success( $id_validation ) ) {
			return $id_validation;
		}

		$affiliate = $this->get_affiliate_record( $id_validation['data']['id'] );

		if ( empty( $affiliate ) ) {
			return NXTAF_Response::error( __( 'Affiliate not found.', 'nxt-affiliate' ) );
		}

		if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver && $this->identity_resolver->is_affiliate_trashed( $affiliate ) ) {
			return NXTAF_Response::success(
				__( 'Affiliate is already in Trash.', 'nxt-affiliate' ),
				array(
					'affiliate' => $this->hydrate_affiliate( $affiliate ),
				)
			);
		}

		$timestamp = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$user_id   = absint( $user_id );
		$updated   = $this->affiliate_dao->update_affiliate(
			$id_validation['data']['id'],
			array(
				'is_trashed' => 1,
				'trashed_at' => $timestamp,
				'trashed_by' => $user_id,
				'updated_at' => $timestamp,
			)
		);

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'The affiliate could not be moved to Trash.', 'nxt-affiliate' ) );
		}

		$this->clear_identity_cache();

		$updated_affiliate = $this->get_affiliate( $id_validation['data']['id'] );

		$this->dispatch_affiliate_event(
			'affiliate_trashed',
			$updated_affiliate,
			array(
				'previous_affiliate' => $affiliate,
				'trashed_by'         => $user_id,
			)
		);

		return NXTAF_Response::success(
			__( 'Affiliate moved to Trash.', 'nxt-affiliate' ),
			array(
				'affiliate' => $updated_affiliate,
			)
		);
	}

	/**
	 * Restore a single affiliate from Trash.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return array<string, mixed>
	 */
	public function restore_from_trash( $affiliate_id ) {
		$id_validation = $this->validator->validate_affiliate_id( $affiliate_id );

		if ( ! NXTAF_Response::is_success( $id_validation ) ) {
			return $id_validation;
		}

		$this->clear_identity_cache();
		$decision = $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver
		? $this->identity_resolver->can_restore_affiliate( $id_validation['data']['id'] )
		: array(
			'found'     => true,
			'allowed'   => true,
			'affiliate' => $this->get_affiliate_record( $id_validation['data']['id'] ),
			'blocking'  => array(),
		);

		if ( empty( $decision['found'] ) || empty( $decision['allowed'] ) || empty( $decision['affiliate'] ) ) {
			$affiliate = isset( $decision['affiliate'] ) && is_array( $decision['affiliate'] ) ? $decision['affiliate'] : array();
			$message   = $this->build_resolver_failure_message( __( 'The affiliate could not be restored.', 'nxt-affiliate' ), $decision );

			$this->dispatch_affiliate_event(
				'affiliate_restore_conflict_detected',
				$affiliate,
				array(
					'resolver_result' => $decision,
				)
			);

			return NXTAF_Response::error( $message, isset( $decision['blocking'] ) ? $decision['blocking'] : array(), array( 'decision' => $decision ) );
		}

		$timestamp = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$updated   = $this->affiliate_dao->update_affiliate(
			$id_validation['data']['id'],
			array(
				'is_trashed' => 0,
				'trashed_at' => null,
				'trashed_by' => 0,
				'updated_at' => $timestamp,
			)
		);

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'The affiliate could not be restored.', 'nxt-affiliate' ) );
		}

		$this->clear_identity_cache();

		$updated_affiliate = $this->get_affiliate( $id_validation['data']['id'] );

		$this->dispatch_affiliate_event(
			'affiliate_restored',
			$updated_affiliate,
			array(
				'resolver_result' => $decision,
			)
		);

		return NXTAF_Response::success(
			__( 'Affiliate restored from Trash.', 'nxt-affiliate' ),
			array(
				'affiliate' => $updated_affiliate,
			)
		);
	}

	/**
	 * Permanently delete a trashed affiliate.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return array<string, mixed>
	 */
	public function delete_affiliate_permanently( $affiliate_id ) {
		$id_validation = $this->validator->validate_affiliate_id( $affiliate_id );

		if ( ! NXTAF_Response::is_success( $id_validation ) ) {
			return $id_validation;
		}

		$this->clear_identity_cache();
		$decision = $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver
		? $this->identity_resolver->can_delete_affiliate( $id_validation['data']['id'] )
		: array(
			'found'     => true,
			'allowed'   => true,
			'affiliate' => $this->get_affiliate_record( $id_validation['data']['id'] ),
			'blocking'  => array(),
		);

		if ( empty( $decision['found'] ) || empty( $decision['allowed'] ) || empty( $decision['affiliate'] ) ) {
			return NXTAF_Response::error(
				$this->build_resolver_failure_message( __( 'The affiliate could not be deleted permanently.', 'nxt-affiliate' ), $decision ),
				isset( $decision['blocking'] ) ? $decision['blocking'] : array(),
				array( 'decision' => $decision )
			);
		}

		$affiliate = $decision['affiliate'];

		if ( ! $this->affiliate_dao->delete_affiliate( $id_validation['data']['id'] ) ) {
			return NXTAF_Response::error( __( 'The affiliate could not be deleted permanently.', 'nxt-affiliate' ) );
		}

		$this->clear_identity_cache();

		$this->dispatch_affiliate_event(
			'affiliate_deleted_permanently',
			$affiliate,
			array(
				'resolver_result' => $decision,
			)
		);

		return NXTAF_Response::success( __( 'Affiliate deleted permanently.', 'nxt-affiliate' ) );
	}

	/**
	 * Move multiple affiliates to Trash.
	 *
	 * @param  array $affiliate_ids Affiliate IDs.
	 * @param  int   $user_id       User ID.
	 * @return array<string, mixed>
	 */
	public function bulk_move_to_trash( $affiliate_ids, $user_id = 0 ) {
		/* translators: %d: processed affiliates count */
		$success_message = _n_noop( '%d affiliate moved to Trash.', '%d affiliates moved to Trash.', 'nxt-affiliate' );

		return $this->process_bulk_state_action(
			$affiliate_ids,
			'move_to_trash',
			array( $user_id ),
			$success_message,
			__( 'No affiliates were moved to Trash.', 'nxt-affiliate' )
		);
	}

	/**
	 * Restore multiple affiliates from Trash.
	 *
	 * @param  array $affiliate_ids Affiliate IDs.
	 * @return array<string, mixed>
	 */
	public function bulk_restore_from_trash( $affiliate_ids ) {
		/* translators: %d: processed affiliates count */
		$success_message = _n_noop( '%d affiliate restored.', '%d affiliates restored.', 'nxt-affiliate' );

		return $this->process_bulk_state_action(
			$affiliate_ids,
			'restore_from_trash',
			array(),
			$success_message,
			__( 'No affiliates were restored.', 'nxt-affiliate' )
		);
	}

	/**
	 * Permanently delete multiple affiliates.
	 *
	 * @param  array $affiliate_ids Affiliate IDs.
	 * @return array<string, mixed>
	 */
	public function bulk_delete_affiliates_permanently( $affiliate_ids ) {
		/* translators: %d: processed affiliates count */
		$success_message = _n_noop( '%d affiliate deleted permanently.', '%d affiliates deleted permanently.', 'nxt-affiliate' );

		return $this->process_bulk_state_action(
			$affiliate_ids,
			'delete_affiliate_permanently',
			array(),
			$success_message,
			__( 'No affiliates were deleted permanently.', 'nxt-affiliate' )
		);
	}

	/**
	 * Clean up expired trashed affiliates based on settings.
	 *
	 * @return array<string, mixed>
	 */
	public function cleanup_expired_trashed_affiliates() {
		if ( ! NXTAF_Config::is_affiliate_auto_cleanup_enabled() ) {
			return NXTAF_Response::success( __( 'Affiliate trash cleanup is disabled.', 'nxt-affiliate' ) );
		}

		$retention_days = NXTAF_Config::get_affiliate_trash_retention_days();
		$cutoff         = gmdate( 'Y-m-d H:i:s', time() - ( DAY_IN_SECONDS * $retention_days ) );
		$processed      = 0;
		$errors         = array();
		$batch_size     = 100;
		$batch_limit    = 10;

		for ( $batch = 0; $batch < $batch_limit; $batch++ ) {
			$affiliate_ids = $this->affiliate_dao->get_expired_trashed_affiliate_ids( $cutoff, $batch_size );

			if ( empty( $affiliate_ids ) ) {
				break;
			}

			$result = $this->bulk_delete_affiliates_permanently( $affiliate_ids );

			if ( NXTAF_Response::is_success( $result ) ) {
				$processed += isset( $result['data']['processed'] ) ? (int) $result['data']['processed'] : 0;
				$errors     = array_merge(
					$errors,
					isset( $result['data']['errors'] ) && is_array( $result['data']['errors'] ) ? $result['data']['errors'] : array()
				);
			} else {
				$errors = array_merge(
					$errors,
					isset( $result['errors'] ) && is_array( $result['errors'] ) ? $result['errors'] : array()
				);

				if ( empty( $errors ) && ! empty( $result['message'] ) ) {
					$errors[] = $result['message'];
				}

				break;
			}

			if ( count( $affiliate_ids ) < $batch_size ) {
				break;
			}
		}

		if ( 0 === $processed ) {
			if ( empty( $errors ) ) {
				return NXTAF_Response::success( __( 'No expired trashed affiliates were found for cleanup.', 'nxt-affiliate' ) );
			}

			return NXTAF_Response::error( __( 'Expired trashed affiliates could not be cleaned up.', 'nxt-affiliate' ), $errors );
		}

		return NXTAF_Response::success(
			sprintf(
			/* translators: %d: deleted affiliate count */
				_n( '%d expired trashed affiliate deleted.', '%d expired trashed affiliates deleted.', $processed, 'nxt-affiliate' ),
				$processed
			),
			array(
				'processed' => $processed,
				'errors'    => $errors,
			)
		);
	}

	/**
	 * Prime request-level display caches for an affiliate list.
	 *
	 * @param  array $affiliates Raw affiliate rows.
	 * @return void
	 */
	protected function prime_list_display_caches( $affiliates ) {
		if ( empty( $affiliates ) || ! is_array( $affiliates ) ) {
			return;
		}

		$this->prime_user_label_cache_for_affiliates( $affiliates );
		$this->prime_source_application_cache_for_affiliates( $affiliates );
	}

	/**
	 * Get stored column preferences.
	 *
	 * @param  int $user_id User ID.
	 * @return string[]
	 */
	public function get_column_preferences( $user_id ) {
		$user_id = absint( $user_id );

		if ( $user_id < 1 ) {
			return NXTAF_Config::get_default_affiliate_columns();
		}

		$columns = get_user_meta( $user_id, NXTAF_Config::get_user_meta_key( 'affiliates_visible_columns' ), true );

		if ( ! is_array( $columns ) ) {
			return NXTAF_Config::get_default_affiliate_columns();
		}

		return $this->validator->sanitize_columns( $columns );
	}

	/**
	 * Save column preferences.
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
		update_user_meta( $user_id, NXTAF_Config::get_user_meta_key( 'affiliates_visible_columns' ), $columns );

		return NXTAF_Response::success(
			__( 'Column preferences saved.', 'nxt-affiliate' ),
			array(
				'columns' => $columns,
			)
		);
	}

	/**
	 * Build an affiliate payload from an approved application.
	 *
	 * @param  array  $application Approved application data.
	 * @param  string $timestamp   UTC MySQL timestamp.
	 * @param  int    $approved_by User ID.
	 * @param  int    $wp_user_id  WordPress user ID.
	 * @return array<string, mixed>
	 */
	protected function build_affiliate_payload_from_application( $application, $timestamp, $approved_by, $wp_user_id = 0 ) {
		return array(
			'application_id'      => isset( $application['id'] ) ? absint( $application['id'] ) : 0,
			'wp_user_id'          => absint( $wp_user_id ),
			'full_name'           => $this->get_application_field( $application, 'full_name' ),
			'email'               => strtolower( sanitize_email( $this->get_application_field( $application, 'email' ) ) ),
			'username'            => $this->validator->sanitize_username( $this->get_application_field( $application, 'username' ) ),
			'gender'              => isset( $application['gender'] ) ? sanitize_key( $application['gender'] ) : '',
			'website_profile_url' => isset( $application['website_profile_url'] ) ? NXTAF_Sanitizer::clean_website_url( $application['website_profile_url'] ) : '',
			'phone_number'        => $this->get_application_field( $application, 'phone_number' ),
			'whatsapp_number'     => $this->get_application_field( $application, 'whatsapp_number' ),
			'address_line_1'      => $this->get_application_field( $application, 'address_line_1' ),
			'address_line_2'      => $this->get_application_field( $application, 'address_line_2' ),
			'town_city'           => $this->get_application_field( $application, 'town_city' ),
			'state_county'        => $this->get_application_field( $application, 'state_county' ),
			'country_region'      => $this->get_application_field( $application, 'country_region' ),
			'postcode_zip'        => $this->get_application_field( $application, 'postcode_zip' ),
			'portal_status'       => $this->get_portal_status_for_approved_application(),
			'affiliate_status'    => 'active',
			'notes'               => '',
			'custom_data_json'    => NXTAF_Json_Helper::encode( array() ),
			'source_type'         => 'application',
			'is_trashed'          => 0,
			'trashed_at'          => null,
			'trashed_by'          => 0,
			'approved_at'         => $timestamp,
			'approved_by'         => $approved_by,
			'created_at'          => $timestamp,
			'updated_at'          => $timestamp,
		);
	}

	/**
	 * Build a safe sync payload for an existing affiliate matched by email.
	 *
	 * @param  array  $application        Approved application data.
	 * @param  array  $existing_affiliate Existing affiliate row.
	 * @param  string $timestamp          UTC timestamp.
	 * @param  int    $approved_by        Approving user ID.
	 * @param  int    $wp_user_id         WordPress user ID.
	 * @return array<string, mixed>
	 */
	protected function build_sync_payload_from_application( $application, $existing_affiliate, $timestamp, $approved_by, $wp_user_id = 0 ) {
		return array(
			'application_id'      => isset( $application['id'] ) ? absint( $application['id'] ) : 0,
			'wp_user_id'          => $this->resolve_synced_wp_user_id( $existing_affiliate, $wp_user_id ),
			'full_name'           => $this->pick_non_empty_value( $this->get_application_field( $application, 'full_name' ), isset( $existing_affiliate['full_name'] ) ? $existing_affiliate['full_name'] : '' ),
			'email'               => strtolower( sanitize_email( $this->pick_non_empty_value( $this->get_application_field( $application, 'email' ), isset( $existing_affiliate['email'] ) ? $existing_affiliate['email'] : '' ) ) ),
			'username'            => $this->pick_non_empty_value( $this->validator->sanitize_username( $this->get_application_field( $application, 'username' ) ), isset( $existing_affiliate['username'] ) ? $existing_affiliate['username'] : '' ),
			'gender'              => $this->pick_non_empty_value( isset( $application['gender'] ) ? sanitize_key( $application['gender'] ) : '', isset( $existing_affiliate['gender'] ) ? $existing_affiliate['gender'] : '' ),
			'website_profile_url' => $this->pick_non_empty_value( isset( $application['website_profile_url'] ) ? NXTAF_Sanitizer::clean_website_url( $application['website_profile_url'] ) : '', isset( $existing_affiliate['website_profile_url'] ) ? $existing_affiliate['website_profile_url'] : '' ),
			'phone_number'        => $this->pick_non_empty_value( $this->get_application_field( $application, 'phone_number' ), isset( $existing_affiliate['phone_number'] ) ? $existing_affiliate['phone_number'] : '' ),
			'whatsapp_number'     => $this->pick_non_empty_value( $this->get_application_field( $application, 'whatsapp_number' ), isset( $existing_affiliate['whatsapp_number'] ) ? $existing_affiliate['whatsapp_number'] : '' ),
			'address_line_1'      => $this->pick_non_empty_value( $this->get_application_field( $application, 'address_line_1' ), isset( $existing_affiliate['address_line_1'] ) ? $existing_affiliate['address_line_1'] : '' ),
			'address_line_2'      => $this->pick_non_empty_value( $this->get_application_field( $application, 'address_line_2' ), isset( $existing_affiliate['address_line_2'] ) ? $existing_affiliate['address_line_2'] : '' ),
			'town_city'           => $this->pick_non_empty_value( $this->get_application_field( $application, 'town_city' ), isset( $existing_affiliate['town_city'] ) ? $existing_affiliate['town_city'] : '' ),
			'state_county'        => $this->pick_non_empty_value( $this->get_application_field( $application, 'state_county' ), isset( $existing_affiliate['state_county'] ) ? $existing_affiliate['state_county'] : '' ),
			'country_region'      => $this->pick_non_empty_value( $this->get_application_field( $application, 'country_region' ), isset( $existing_affiliate['country_region'] ) ? $existing_affiliate['country_region'] : '' ),
			'postcode_zip'        => $this->pick_non_empty_value( $this->get_application_field( $application, 'postcode_zip' ), isset( $existing_affiliate['postcode_zip'] ) ? $existing_affiliate['postcode_zip'] : '' ),
			'portal_status'       => $this->get_portal_status_for_approved_application( isset( $existing_affiliate['portal_status'] ) ? $existing_affiliate['portal_status'] : 'pending' ),
			'source_type'         => 'application',
			'approved_at'         => $timestamp,
			'approved_by'         => $approved_by,
			'updated_at'          => $timestamp,
		);
	}

	/**
	 * Get the portal status to apply after application approval.
	 *
	 * @param  string $current_status Existing portal status.
	 * @return string
	 */
	protected function get_portal_status_for_approved_application( $current_status = '' ) {
		$current_status = sanitize_key( (string) $current_status );

		if ( ! NXTAF_Config::should_auto_enable_portal_on_approval() ) {
			return '' !== $current_status ? $current_status : 'pending';
		}

		if ( '' === $current_status || 'pending' === $current_status ) {
			return 'enabled';
		}

		return $current_status;
	}

	/**
	 * Hydrate an affiliate for display.
	 *
	 * @param  array $affiliate Raw affiliate row.
	 * @return array<string, mixed>
	 */
	protected function hydrate_affiliate( $affiliate ) {
		$linked_user_login = $this->get_user_label( isset( $affiliate['wp_user_id'] ) ? $affiliate['wp_user_id'] : 0, '' );

		$affiliate['affiliate_status_label']          = NXTAF_Config::get_affiliate_status_label( isset( $affiliate['affiliate_status'] ) ? $affiliate['affiliate_status'] : '' );
		$affiliate['portal_status_label']             = NXTAF_Config::get_portal_status_label( isset( $affiliate['portal_status'] ) ? $affiliate['portal_status'] : '' );
		$affiliate['source_type_label']               = NXTAF_Config::get_affiliate_source_type_label( isset( $affiliate['source_type'] ) ? $affiliate['source_type'] : '' );
		$affiliate['preferred_payment_method_label']  = NXTAF_Config::get_payment_method_label( isset( $affiliate['preferred_payment_method'] ) ? $affiliate['preferred_payment_method'] : '' );
		$affiliate['joined_date']                     = isset( $affiliate['created_at'] ) ? $affiliate['created_at'] : '';
		$affiliate['linked_user_label']               = '' !== $linked_user_login ? $linked_user_login : __( 'Not linked', 'nxt-affiliate' );
		$affiliate['display_username']                = $this->pick_non_empty_value(
			isset( $affiliate['username'] ) ? (string) $affiliate['username'] : '',
			$linked_user_login
		);
		$affiliate['approved_by_label']               = $this->get_user_label( isset( $affiliate['approved_by'] ) ? $affiliate['approved_by'] : 0, __( 'System', 'nxt-affiliate' ) );
		$affiliate['trashed_by_label']                = $this->get_user_label( isset( $affiliate['trashed_by'] ) ? $affiliate['trashed_by'] : 0, __( 'Unknown', 'nxt-affiliate' ) );
		$affiliate['is_trashed']                      = ! empty( $affiliate['is_trashed'] );
		$affiliate['current_state_label']             = $affiliate['is_trashed'] ? __( 'Trashed', 'nxt-affiliate' ) : __( 'Live', 'nxt-affiliate' );
		$affiliate['previous_affiliate_status_label'] = $affiliate['affiliate_status_label'];
		$affiliate['previous_portal_status_label']    = $affiliate['portal_status_label'];

		if ( $affiliate['is_trashed'] ) {
			$affiliate['display_affiliate_status']       = 'trashed';
			$affiliate['display_affiliate_status_label'] = __( 'Trashed', 'nxt-affiliate' );
			$affiliate['display_portal_status']          = 'trashed';
			$affiliate['display_portal_status_label']    = __( 'Unavailable in Trash', 'nxt-affiliate' );
		} else {
			$affiliate['display_affiliate_status']       = isset( $affiliate['affiliate_status'] ) ? $affiliate['affiliate_status'] : '';
			$affiliate['display_affiliate_status_label'] = $affiliate['affiliate_status_label'];
			$affiliate['display_portal_status']          = isset( $affiliate['portal_status'] ) ? $affiliate['portal_status'] : '';
			$affiliate['display_portal_status_label']    = $affiliate['portal_status_label'];
		}

		$affiliate['custom_data']        = NXTAF_Json_Helper::decode(
			isset( $affiliate['custom_data_json'] ) ? $affiliate['custom_data_json'] : '',
			array()
		);
		$affiliate['source_application'] = $this->get_source_application_data( isset( $affiliate['application_id'] ) ? $affiliate['application_id'] : 0 );

		return $affiliate;
	}

	/**
	 * Prime user labels for a list of affiliate rows.
	 *
	 * @param  array $affiliates Affiliate rows.
	 * @return void
	 */
	protected function prime_user_label_cache_for_affiliates( $affiliates ) {
		$user_ids = array();

		foreach ( $affiliates as $affiliate ) {
			foreach ( array( 'wp_user_id', 'approved_by', 'trashed_by' ) as $field ) {
				$user_id = isset( $affiliate[ $field ] ) ? absint( $affiliate[ $field ] ) : 0;

				if ( $user_id > 0 ) {
					$user_ids[ $user_id ] = $user_id;
				}
			}
		}

		if ( empty( $user_ids ) ) {
			return;
		}

		$users = get_users(
			array(
				'include' => array_values( $user_ids ),
				'fields'  => array( 'ID', 'user_login' ),
			)
		);

		if ( empty( $users ) || ! is_array( $users ) ) {
			return;
		}

		foreach ( $users as $user ) {
			if ( isset( $user->ID ) ) {
				$this->user_label_cache[ (int) $user->ID ] = isset( $user->user_login ) ? (string) $user->user_login : '';
			}
		}
	}

	/**
	 * Prime source application summaries for a list of affiliate rows.
	 *
	 * @param  array $affiliates Affiliate rows.
	 * @return void
	 */
	protected function prime_source_application_cache_for_affiliates( $affiliates ) {
		$application_ids = array();

		foreach ( $affiliates as $affiliate ) {
			$application_id = isset( $affiliate['application_id'] ) ? absint( $affiliate['application_id'] ) : 0;

			if ( $application_id > 0 ) {
				$application_ids[ $application_id ] = $application_id;
			}
		}

		if ( empty( $application_ids ) ) {
			return;
		}

		$applications = $this->application_dao->get_applications_by_ids(
			array_values( $application_ids ),
			array(
				'id',
				'application_number',
				'status',
			)
		);

		foreach ( $applications as $application ) {
			$application_id = isset( $application['id'] ) ? absint( $application['id'] ) : 0;

			if ( $application_id > 0 ) {
				$this->source_application_cache[ $application_id ] = array(
					'id'                 => $application_id,
					'application_number' => isset( $application['application_number'] ) ? $application['application_number'] : '',
					'status'             => isset( $application['status'] ) ? $application['status'] : '',
					'status_label'       => NXTAF_Config::get_status_label( isset( $application['status'] ) ? $application['status'] : '' ),
				);
			}
		}
	}

	/**
	 * Get a friendly user label.
	 *
	 * @param  int    $user_id  User ID.
	 * @param  string $fallback Fallback label.
	 * @return string
	 */
	protected function get_user_label( $user_id, $fallback ) {
		$user_id = absint( $user_id );

		if ( $user_id < 1 ) {
			return $fallback;
		}

		if ( array_key_exists( $user_id, $this->user_label_cache ) ) {
			return '' !== $this->user_label_cache[ $user_id ] ? $this->user_label_cache[ $user_id ] : $fallback;
		}

		$user = get_user_by( 'id', $user_id );

		if ( ! $user ) {
			$this->user_label_cache[ $user_id ] = '';
			return $fallback;
		}

		$this->user_label_cache[ $user_id ] = (string) $user->user_login;

		return $this->user_label_cache[ $user_id ];
	}

	/**
	 * Get linked source application data.
	 *
	 * @param  int $application_id Application ID.
	 * @return array<string, mixed>|null
	 */
	protected function get_source_application_data( $application_id ) {
		$application_id = absint( $application_id );

		if ( $application_id < 1 ) {
			return null;
		}

		if ( array_key_exists( $application_id, $this->source_application_cache ) ) {
			return false === $this->source_application_cache[ $application_id ] ? null : $this->source_application_cache[ $application_id ];
		}

		$application = $this->application_dao->get_application(
			$application_id,
			array(
				'id',
				'application_number',
				'status',
			)
		);

		if ( empty( $application ) ) {
			$this->source_application_cache[ $application_id ] = false;
			return null;
		}

		$this->source_application_cache[ $application_id ] = array(
			'id'                 => isset( $application['id'] ) ? absint( $application['id'] ) : 0,
			'application_number' => isset( $application['application_number'] ) ? $application['application_number'] : '',
			'status'             => isset( $application['status'] ) ? $application['status'] : '',
			'status_label'       => NXTAF_Config::get_status_label( isset( $application['status'] ) ? $application['status'] : '' ),
		);

		return $this->source_application_cache[ $application_id ];
	}

	/**
	 * Generate a unique referral code from a full name.
	 *
	 * @param  string $full_name Full name.
	 * @return string
	 */
	protected function generate_unique_referral_code( $full_name ) {
		$max_length = NXTAF_Config::get_referral_code_max_length();
		$min_length = NXTAF_Config::get_referral_code_min_length();
		$base       = $this->validator->sanitize_referral_code( $full_name );

		if ( '' === $base ) {
			$base = 'aff';
		}

		if ( strlen( $base ) < $min_length ) {
			$base .= substr( wp_generate_password( $min_length, false, false ), 0, $min_length - strlen( $base ) );
			$base  = $this->validator->sanitize_referral_code( $base );
		}

		$base = substr( $base, 0, $max_length );
		$code = $base;
		$step = 1;

		while ( $this->is_referral_code_reserved( $code ) ) {
			$suffix = '-' . (string) $step;
			$code   = substr( $base, 0, max( 1, $max_length - strlen( $suffix ) ) ) . $suffix;
			++$step;
		}

		return $code;
	}

	/**
	 * Get a sanitized application field value.
	 *
	 * @param  array  $application Application data.
	 * @param  string $key         Field key.
	 * @return string
	 */
	protected function get_application_field( $application, $key ) {
		return isset( $application[ $key ] ) ? sanitize_text_field( $application[ $key ] ) : '';
	}

	/**
	 * Prefer the first non-empty value.
	 *
	 * @param  string $primary  Primary value.
	 * @param  string $fallback Fallback value.
	 * @return string
	 */
	protected function pick_non_empty_value( $primary, $fallback ) {
		return '' !== $primary ? $primary : $fallback;
	}

	/**
	 * Resolve a WordPress user ID from approved application identity data.
	 *
	 * @param  array $application Application data.
	 * @return int
	 */
	protected function resolve_application_wp_user_id( $application ) {
		$email = strtolower( sanitize_email( $this->get_application_field( $application, 'email' ) ) );

		if ( '' === $email ) {
			return 0;
		}

		$user = get_user_by( 'email', $email );

		return $user instanceof WP_User ? absint( $user->ID ) : 0;
	}

	/**
	 * Keep an existing linked WordPress user when syncing by application.
	 *
	 * @param  array $existing_affiliate Existing affiliate row.
	 * @param  int   $wp_user_id         Resolved WordPress user ID.
	 * @return int
	 */
	protected function resolve_synced_wp_user_id( $existing_affiliate, $wp_user_id ) {
		$current_wp_user_id = isset( $existing_affiliate['wp_user_id'] ) ? absint( $existing_affiliate['wp_user_id'] ) : 0;

		if ( $current_wp_user_id > 0 ) {
			return $current_wp_user_id;
		}

		return absint( $wp_user_id );
	}

	/**
	 * Determine whether an email is reserved.
	 *
	 * @param  string $email      Email address.
	 * @param  int    $exclude_id Affiliate ID to exclude.
	 * @return bool
	 */
	protected function is_email_reserved( $email, $exclude_id = 0 ) {
		if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver ) {
			return $this->identity_resolver->is_email_reserved( $email, $exclude_id );
		}

		$match = $this->affiliate_dao->get_affiliate_by_email( $email, true );

		return ! empty( $match ) && absint( $exclude_id ) !== (int) $match['id'];
	}

	/**
	 * Determine whether a username is reserved.
	 *
	 * @param  string $username   Username.
	 * @param  int    $exclude_id Affiliate ID to exclude.
	 * @return bool
	 */
	protected function is_username_reserved( $username, $exclude_id = 0 ) {
		if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver ) {
			return $this->identity_resolver->is_username_reserved( $username, $exclude_id );
		}

		$match = $this->affiliate_dao->get_affiliate_by_username( $username, true );

		return ! empty( $match ) && absint( $exclude_id ) !== (int) $match['id'];
	}

	/**
	 * Determine whether a referral code is reserved.
	 *
	 * @param  string $referral_code Referral code.
	 * @param  int    $exclude_id    Affiliate ID to exclude.
	 * @return bool
	 */
	protected function is_referral_code_reserved( $referral_code, $exclude_id = 0 ) {
		if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver ) {
			return $this->identity_resolver->is_referral_code_reserved( $referral_code, $exclude_id );
		}

		$match = $this->affiliate_dao->get_affiliate_by_referral_code( $referral_code, true );

		return ! empty( $match ) && absint( $exclude_id ) !== (int) $match['id'];
	}

	/**
	 * Clear resolver cache after affiliate writes.
	 *
	 * @return void
	 */
	protected function clear_identity_cache() {
		if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver ) {
			$this->identity_resolver->clear_cache();
		}

		$this->user_label_cache         = array();
		$this->source_application_cache = array();
	}

	/**
	 * Get a raw affiliate record including trashed rows.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return array<string, mixed>|null
	 */
	protected function get_affiliate_record( $affiliate_id ) {
		$affiliate_id = absint( $affiliate_id );

		if ( $affiliate_id < 1 ) {
			return null;
		}

		if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver ) {
			return $this->identity_resolver->get_affiliate_by_id( $affiliate_id );
		}

		return $this->affiliate_dao->get_affiliate( $affiliate_id, true );
	}

	/**
	 * Process a bulk state action through a single-affiliate service method.
	 *
	 * @param  array  $affiliate_ids   Affiliate IDs.
	 * @param  string $method          Service method.
	 * @param  array  $extra_args      Extra callback args.
	 * @param  array  $success_message Nooped plural success message.
	 * @param  string $empty_message   No-op message.
	 * @return array<string, mixed>
	 */
	protected function process_bulk_state_action( $affiliate_ids, $method, $extra_args, $success_message, $empty_message ) {
		$validation = $this->validator->validate_affiliate_ids( $affiliate_ids );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$processed = 0;
		$errors    = array();

		foreach ( $validation['data']['ids'] as $affiliate_id ) {
			$args   = array_merge( array( $affiliate_id ), $extra_args );
			$result = call_user_func_array( array( $this, $method ), $args );

			if ( NXTAF_Response::is_success( $result ) ) {
				++$processed;
				continue;
			}

			$errors[ $affiliate_id ] = isset( $result['message'] ) ? $result['message'] : __( 'The affiliate action could not be completed.', 'nxt-affiliate' );
		}

		if ( 0 === $processed ) {
			return NXTAF_Response::error( $empty_message, $errors );
		}

		return NXTAF_Response::success(
			sprintf(
			/* translators: %d: processed affiliates count */
				translate_nooped_plural( $success_message, $processed, 'nxt-affiliate' ),
				$processed
			),
			array(
				'processed' => $processed,
				'errors'    => $errors,
			)
		);
	}

	/**
	 * Build an admin-safe resolver failure message.
	 *
	 * @param  string $fallback Default message.
	 * @param  array  $decision Resolver decision.
	 * @return string
	 */
	protected function build_resolver_failure_message( $fallback, $decision ) {
		$blocking = isset( $decision['blocking'] ) && is_array( $decision['blocking'] ) ? array_filter( $decision['blocking'] ) : array();

		if ( empty( $blocking ) ) {
			return $fallback;
		}

		return $fallback . ' ' . implode( ' ', $blocking );
	}

	/**
	 * Determine whether an affiliate row is currently trashed.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return bool
	 */
	protected function is_trashed_affiliate_record( $affiliate ) {
		if ( $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver ) {
			return $this->identity_resolver->is_affiliate_trashed( $affiliate );
		}

		return ! empty( $affiliate['is_trashed'] );
	}

	/**
	 * Dispatch affiliate update-related audit hooks.
	 *
	 * @param  array|null $previous_affiliate Previous affiliate data.
	 * @param  array|null $updated_affiliate  Updated affiliate data.
	 * @param  array      $context            Event context.
	 * @return void
	 */
	protected function dispatch_affiliate_update_events( $previous_affiliate, $updated_affiliate, $context = array() ) {
		if ( empty( $updated_affiliate ) || ! is_array( $updated_affiliate ) ) {
			return;
		}

		$this->dispatch_affiliate_event( 'affiliate_updated', $updated_affiliate, $context );

		if ( is_array( $previous_affiliate ) ) {
			$previous_referral = isset( $previous_affiliate['referral_code'] ) ? (string) $previous_affiliate['referral_code'] : '';
			$updated_referral  = isset( $updated_affiliate['referral_code'] ) ? (string) $updated_affiliate['referral_code'] : '';
			$previous_status   = isset( $previous_affiliate['affiliate_status'] ) ? (string) $previous_affiliate['affiliate_status'] : '';
			$updated_status    = isset( $updated_affiliate['affiliate_status'] ) ? (string) $updated_affiliate['affiliate_status'] : '';
			$previous_portal   = isset( $previous_affiliate['portal_status'] ) ? (string) $previous_affiliate['portal_status'] : '';
			$updated_portal    = isset( $updated_affiliate['portal_status'] ) ? (string) $updated_affiliate['portal_status'] : '';

			if ( $updated_referral !== $previous_referral ) {
				$this->dispatch_affiliate_event(
					'affiliate_referral_code_updated',
					$updated_affiliate,
					array_merge(
						$context,
						array(
							'previous_referral_code' => $previous_referral,
							'updated_referral_code'  => $updated_referral,
						)
					)
				);
			}

			if ( $updated_status !== $previous_status ) {
				$this->dispatch_affiliate_event(
					'affiliate_status_changed',
					$updated_affiliate,
					array_merge(
						$context,
						array(
							'previous_affiliate_status' => $previous_status,
							'updated_affiliate_status'  => $updated_status,
						)
					)
				);
			}

			if ( $updated_portal !== $previous_portal ) {
				$this->dispatch_affiliate_event(
					'affiliate_portal_status_changed',
					$updated_affiliate,
					array_merge(
						$context,
						array(
							'previous_portal_status' => $previous_portal,
							'updated_portal_status'  => $updated_portal,
						)
					)
				);
			}
		}
	}

	/**
	 * Dispatch an affiliate audit event if available.
	 *
	 * @param  string $event     Event key.
	 * @param  array  $affiliate Affiliate data.
	 * @param  array  $context   Event context.
	 * @return void
	 */
	protected function dispatch_affiliate_event( $event, $affiliate, $context = array() ) {
		if ( $this->audit_service instanceof NXTAF_Audit_Service && method_exists( $this->audit_service, $event ) ) {
			$this->audit_service->{$event}( $affiliate, $context );
			return;
		}

		do_action( 'nxtaf_audit_event', $event, $affiliate, $context );
		do_action( 'nxtaf_' . $event, $affiliate, $context );
	}

	/**
	 * Map a bulk action key to an affiliate update payload.
	 *
	 * @param  string $action Action key.
	 * @return array<string, string>
	 */
	protected function map_bulk_action_to_update( $action ) {
		switch ( $action ) {
			case 'activate':
				return array( 'affiliate_status' => 'active' );
			case 'inactivate':
				return array( 'affiliate_status' => 'inactive' );
			case 'suspend':
				return array( 'affiliate_status' => 'suspended' );
			case 'block':
				return array( 'affiliate_status' => 'blocked' );
			case 'enable_portal':
				return array( 'portal_status' => 'enabled' );
			case 'disable_portal':
				return array( 'portal_status' => 'disabled' );
			default:
				return array();
		}
	}

	/**
	 * Format the final affiliate number.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return string
	 */
	protected function format_affiliate_number( $affiliate_id ) {
		$padding = max( 1, NXTAF_Config::get_affiliate_number_padding() );
		return NXTAF_Config::get_affiliate_number_prefix() . str_pad( (string) absint( $affiliate_id ), $padding, '0', STR_PAD_LEFT );
	}

	/**
	 * Generate a temporary affiliate number before the record exists.
	 *
	 * @return string
	 */
	protected function generate_temporary_affiliate_number() {
		return 'TEMP-AFF-' . gmdate( 'YmdHis' ) . '-' . wp_generate_password( 4, false, false );
	}
}
