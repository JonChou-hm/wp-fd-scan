<?php
/**
 * Applications business logic.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Application_Service
 */
class NXTAF_Application_Service {


	/**
	 * Applications DAO.
	 *
	 * @var NXTAF_Application_DAO
	 */
	protected $application_dao;

	/**
	 * Applications validator.
	 *
	 * @var NXTAF_Application_Validator
	 */
	protected $validator;

	/**
	 * Audit service.
	 *
	 * @var NXTAF_Audit_Service
	 */
	protected $audit_service;

	/**
	 * Affiliate service.
	 *
	 * @var NXTAF_Affiliate_Service|null
	 */
	protected $affiliate_service;

	/**
	 * Universal identity resolver.
	 *
	 * @var NXTAF_Affiliate_Identity_Resolver|null
	 */
	protected $identity_resolver;

	/**
	 * User display-name cache for history rendering.
	 *
	 * @var array<int, string>
	 */
	protected $user_label_cache = array();

	/**
	 * Request-level email-to-username cache.
	 *
	 * @var array<string, string>
	 */
	protected $email_username_cache = array();

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Application_DAO             $application_dao   DAO instance.
	 * @param NXTAF_Application_Validator       $validator         Validator instance.
	 * @param NXTAF_Audit_Service               $audit_service     Audit service.
	 * @param NXTAF_Affiliate_Service           $affiliate_service Affiliate service.
	 * @param NXTAF_Affiliate_Identity_Resolver $identity_resolver Identity resolver.
	 */
	public function __construct( $application_dao, $validator, $audit_service, $affiliate_service = null, $identity_resolver = null ) {
		$this->application_dao   = $application_dao;
		$this->validator         = $validator;
		$this->audit_service     = $audit_service;
		$this->affiliate_service = $affiliate_service;
		$this->identity_resolver = $identity_resolver;
	}

	/**
	 * Create a new application.
	 *
	 * @param  array $data Application payload.
	 * @return array<string, mixed>
	 */
	public function create_application( $data ) {
		$data                = is_array( $data ) ? $data : array();
		$timestamp           = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$payload             = wp_parse_args(
			$data,
			array(
				'application_number'  => $this->generate_temporary_application_number(),
				'applied_date'        => $timestamp,
				'username'            => '',
				'promotion_data_json' => NXTAF_Json_Helper::encode(
					array(
						'methods'        => array(),
						'other_selected' => false,
						'other_details'  => '',
					)
				),
				'custom_data_json'    => NXTAF_Json_Helper::encode( array() ),
				'status'              => 'pending',
				'admin_notes'         => '',
				'created_at'          => $timestamp,
				'updated_at'          => $timestamp,
			)
		);
		$payload['username'] = $this->resolve_application_username( $payload );

		if ( ! empty( $payload['email'] ) && $this->identity_resolver instanceof NXTAF_Affiliate_Identity_Resolver ) {
			$identity_conflict = $this->identity_resolver->check_email_identity_conflict( $payload['email'] );

			if ( empty( $identity_conflict['allowed'] ) && ! empty( $identity_conflict['reason'] ) && 'invalid_identity_input' !== $identity_conflict['reason'] ) {
				$this->audit_service->affiliate_application_blocked_identity_conflict(
					array(
						'email' => $payload['email'],
					),
					array(
						'identity_conflict' => $identity_conflict,
						'source'            => 'application_submission',
					)
				);

				return NXTAF_Response::error(
					__( 'We could not accept this application.', 'nxt-affiliate' ),
					array(
						'email' => __( 'An affiliate account with this email address already exists. Please contact support if you need help resolving or restoring your account.', 'nxt-affiliate' ),
					),
					array(
						'identity_conflict' => $identity_conflict,
					)
				);
			}
		}

		if ( ! empty( $payload['email'] ) ) {
			$existing = $this->application_dao->get_application_by_email( $payload['email'], array( 'id', 'email' ) );

			if ( ! empty( $existing ) ) {
				return $this->get_duplicate_application_response();
			}
		}

		$application_id = $this->application_dao->insert_application( $payload );

		if ( ! $application_id ) {
			if ( ! empty( $payload['email'] ) && ! empty( $this->application_dao->get_application_by_email( $payload['email'], array( 'id', 'email' ) ) ) ) {
				return $this->get_duplicate_application_response();
			}

			return NXTAF_Response::error(
				__( 'We could not save the application right now. Please try again.', 'nxt-affiliate' ),
				array(
					'form' => __( 'Database insert failed.', 'nxt-affiliate' ),
				)
			);
		}

		$this->application_dao->update_application(
			$application_id,
			array(
				'application_number' => $this->format_application_number( $application_id ),
				'updated_at'         => $timestamp,
			)
		);

		$application = $this->get_application( $application_id );

		if ( empty( $application ) ) {
			return NXTAF_Response::error(
				__( 'The application was saved, but we could not load it afterwards.', 'nxt-affiliate' )
			);
		}

		$this->audit_service->application_submitted( $application );

		return NXTAF_Response::success(
			sprintf(
			/* translators: %s: application number */
				__( 'Your application has been submitted successfully. Application number: %s.', 'nxt-affiliate' ),
				isset( $application['application_number'] ) ? $application['application_number'] : ''
			),
			array(
				'application' => $application,
			)
		);
	}

	/**
	 * Approve an application.
	 *
	 * @param  int $application_id Application ID.
	 * @return array<string, mixed>
	 */
	public function approve_application( $application_id ) {
		return $this->transition_application_status( $application_id, 'approved', 'application_approved' );
	}

	/**
	 * Reject an application.
	 *
	 * @param  int    $application_id Application ID.
	 * @param  string $reason         Optional reason.
	 * @return array<string, mixed>
	 */
	public function reject_application( $application_id, $reason = '' ) {
		return $this->transition_application_status( $application_id, 'rejected', 'application_rejected', $reason );
	}

	/**
	 * Block an application.
	 *
	 * @param  int    $application_id Application ID.
	 * @param  string $reason         Optional reason.
	 * @return array<string, mixed>
	 */
	public function block_application( $application_id, $reason = '' ) {
		return $this->transition_application_status( $application_id, 'blocked', 'application_blocked', $reason );
	}

	/**
	 * Move an application to Pending Info.
	 *
	 * @param  int    $application_id Application ID.
	 * @param  string $reason         Optional reason.
	 * @return array<string, mixed>
	 */
	public function request_info( $application_id, $reason = '' ) {
		return $this->transition_application_status( $application_id, 'pending_info', 'application_info_requested', $reason );
	}

	/**
	 * Save an admin note.
	 *
	 * @param  int    $application_id Application ID.
	 * @param  string $note           Note text.
	 * @return array<string, mixed>
	 */
	public function save_note( $application_id, $note ) {
		$id_validation = $this->validator->validate_application_id( $application_id );

		if ( ! NXTAF_Response::is_success( $id_validation ) ) {
			return $id_validation;
		}

		$note_validation = $this->validator->validate_note( $note );

		if ( ! NXTAF_Response::is_success( $note_validation ) ) {
			return $note_validation;
		}

		$application = $this->application_dao->get_application( $id_validation['data']['id'] );

		if ( empty( $application ) ) {
			return NXTAF_Response::error( __( 'Application not found.', 'nxt-affiliate' ) );
		}

		$updated = $this->application_dao->update_application(
			$id_validation['data']['id'],
			array(
				'admin_notes' => $note_validation['data']['note'],
				'updated_at'  => NXTAF_Datetime_Helper::get_current_utc_mysql(),
			)
		);

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'The admin note could not be saved.', 'nxt-affiliate' ) );
		}

		$application = $this->get_application( $id_validation['data']['id'] );
		$this->audit_service->application_note_updated( $application );

		return NXTAF_Response::success(
			__( 'Admin note saved.', 'nxt-affiliate' ),
			array(
				'application' => $application,
			)
		);
	}

	/**
	 * Delete an application.
	 *
	 * @param  int $application_id Application ID.
	 * @return array<string, mixed>
	 */
	public function delete_application( $application_id ) {
		$id_validation = $this->validator->validate_application_id( $application_id );

		if ( ! NXTAF_Response::is_success( $id_validation ) ) {
			return $id_validation;
		}

		$application = $this->application_dao->get_application( $id_validation['data']['id'] );

		if ( empty( $application ) ) {
			return NXTAF_Response::error( __( 'Application not found.', 'nxt-affiliate' ) );
		}

		if ( ! $this->application_dao->delete_application( $id_validation['data']['id'] ) ) {
			return NXTAF_Response::error( __( 'The application could not be deleted.', 'nxt-affiliate' ) );
		}

		return NXTAF_Response::success( __( 'Application deleted.', 'nxt-affiliate' ) );
	}

	/**
	 * Perform a bulk action.
	 *
	 * @param  string $action          Action key.
	 * @param  array  $application_ids Application IDs.
	 * @param  string $reason          Optional reason.
	 * @return array<string, mixed>
	 */
	public function perform_bulk_action( $action, $application_ids, $reason = '' ) {
		$validation = $this->validator->validate_bulk_action( $action, $application_ids );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return $validation;
		}

		$processed = 0;
		$errors    = array();

		foreach ( $validation['data']['ids'] as $application_id ) {
			switch ( $validation['data']['action'] ) {
				case 'approve':
					$result = $this->approve_application( $application_id );
					break;
				case 'reject':
					$result = $this->reject_application( $application_id, $reason );
					break;
				case 'request_info':
					$result = $this->request_info( $application_id, $reason );
					break;
				case 'block':
					$result = $this->block_application( $application_id, $reason );
					break;
				case 'delete':
					$result = $this->delete_application( $application_id );
					break;
				default:
					$result = NXTAF_Response::error( __( 'Invalid action.', 'nxt-affiliate' ) );
					break;
			}

			if ( NXTAF_Response::is_success( $result ) ) {
				++$processed;
				continue;
			}

			$errors[ $application_id ] = $result['message'];
		}

		if ( 0 === $processed ) {
			return NXTAF_Response::error( __( 'No applications were updated.', 'nxt-affiliate' ), $errors );
		}

		if ( 'delete' === $validation['data']['action'] ) {
			/* translators: %d: processed application count */
			$delete_message = _n_noop( '%d application deleted.', '%d applications deleted.', 'nxt-affiliate' );

			$message = sprintf(
				translate_nooped_plural(
					$delete_message,
					$processed,
					'nxt-affiliate'
				),
				$processed
			);
		} else {
			/* translators: %d: processed application count */
			$update_message = _n_noop( '%d application updated.', '%d applications updated.', 'nxt-affiliate' );

			$message = sprintf(
				translate_nooped_plural(
					$update_message,
					$processed,
					'nxt-affiliate'
				),
				$processed
			);
		}

		return NXTAF_Response::success(
			$message,
			array(
				'processed' => $processed,
				'errors'    => $errors,
			)
		);
	}

	/**
	 * Prepare list query arguments.
	 *
	 * @param  array $raw_input Raw input.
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
	 * Get paginated applications.
	 *
	 * @param  array $args Query args.
	 * @return array<string, mixed>
	 */
	public function get_applications( $args ) {
		$list = $this->application_dao->get_applications( $args );

		foreach ( $list['items'] as $index => $application ) {
			$list['items'][ $index ] = $this->hydrate_application( $application );
		}

		return $list;
	}

	/**
	 * Get one hydrated application.
	 *
	 * @param  int $application_id Application ID.
	 * @return array<string, mixed>|null
	 */
	public function get_application( $application_id ) {
		$validation = $this->validator->validate_application_id( $application_id );

		if ( ! NXTAF_Response::is_success( $validation ) ) {
			return null;
		}

		$application = $this->application_dao->get_application( $validation['data']['id'] );

		if ( empty( $application ) ) {
			return null;
		}

		return $this->hydrate_application( $application );
	}

	/**
	 * Count applications by status.
	 *
	 * @return array<string, int>
	 */
	public function count_applications_by_status() {
		return $this->application_dao->count_applications_by_status();
	}

	/**
	 * Get saved column preferences.
	 *
	 * @param  int $user_id User ID.
	 * @return string[]
	 */
	public function get_column_preferences( $user_id ) {
		$user_id = absint( $user_id );

		if ( $user_id < 1 ) {
			return NXTAF_Config::get_default_visible_columns();
		}

		$columns = get_user_meta( $user_id, NXTAF_Config::get_user_meta_key( 'applications_visible_columns' ), true );

		if ( ! is_array( $columns ) ) {
			return NXTAF_Config::get_default_visible_columns();
		}

		return $this->validator->sanitize_columns( $columns );
	}

	/**
	 * Save column preferences.
	 *
	 * @param  int   $user_id User ID.
	 * @param  array $columns Columns.
	 * @return array<string, mixed>
	 */
	public function save_column_preferences( $user_id, $columns ) {
		$user_id = absint( $user_id );

		if ( $user_id < 1 ) {
			return NXTAF_Response::error( __( 'User not found.', 'nxt-affiliate' ) );
		}

		$columns = $this->validator->sanitize_columns( $columns );

		update_user_meta( $user_id, NXTAF_Config::get_user_meta_key( 'applications_visible_columns' ), $columns );

		return NXTAF_Response::success(
			__( 'Column preferences saved.', 'nxt-affiliate' ),
			array(
				'columns' => $columns,
			)
		);
	}

	/**
	 * Hydrate an application for display.
	 *
	 * @param  array $application Raw record.
	 * @return array<string, mixed>
	 */
	protected function hydrate_application( $application ) {
		$application    = $this->maybe_backfill_application_username( $application );
		$promotion_data = NXTAF_Json_Helper::decode(
			isset( $application['promotion_data_json'] ) ? $application['promotion_data_json'] : '',
			array(
				'methods'        => array(),
				'other_selected' => false,
				'other_details'  => '',
			)
		);
		$custom_data    = NXTAF_Json_Helper::decode(
			isset( $application['custom_data_json'] ) ? $application['custom_data_json'] : '',
			array()
		);
		$status_history = $this->normalize_status_history(
			NXTAF_Json_Helper::decode(
				isset( $application['status_history_json'] ) ? $application['status_history_json'] : '',
				array()
			)
		);
		$allowed        = array_keys( NXTAF_Config::get_promotion_methods() );

		$promotion_data['methods']        = isset( $promotion_data['methods'] ) && is_array( $promotion_data['methods'] )
		? array_values( array_intersect( $promotion_data['methods'], $allowed ) )
		: array();
		$promotion_data['other_selected'] = ! empty( $promotion_data['other_selected'] );
		$promotion_data['other_details']  = isset( $promotion_data['other_details'] ) ? sanitize_textarea_field( $promotion_data['other_details'] ) : '';

		$application['status_label']        = NXTAF_Config::get_status_label( isset( $application['status'] ) ? $application['status'] : '' );
		$application['display_username']    = '' !== ( isset( $application['username'] ) ? (string) $application['username'] : '' )
			? (string) $application['username']
			: $this->resolve_username_from_email( isset( $application['email'] ) ? $application['email'] : '' );
		$application['promotion_data']      = $promotion_data;
		$application['custom_data']         = $custom_data;
		$application['promotion_summary']   = $this->build_promotion_summary( $promotion_data );
		$application['custom_data_preview'] = NXTAF_Json_Helper::preview( isset( $application['custom_data_json'] ) ? $application['custom_data_json'] : '{}' );
		$application['status_reason']       = isset( $application['status_reason'] ) ? (string) $application['status_reason'] : '';
		$application['status_history']      = $status_history;

		return $application;
	}

	/**
	 * Safely backfill a missing application username from a matching WordPress user.
	 *
	 * @param  array $application Raw application row.
	 * @return array<string, mixed>
	 */
	protected function maybe_backfill_application_username( $application ) {
		if ( ! is_array( $application ) ) {
			return array();
		}

		$application_id = isset( $application['id'] ) ? absint( $application['id'] ) : 0;
		$username       = isset( $application['username'] ) ? NXTAF_Sanitizer::clean_affiliate_username( $application['username'] ) : '';

		if ( $application_id < 1 || '' !== $username ) {
			$application['username'] = $username;
			return $application;
		}

		$resolved_username = $this->resolve_username_from_email( isset( $application['email'] ) ? $application['email'] : '' );

		if ( '' === $resolved_username ) {
			$application['username'] = '';
			return $application;
		}

		$updated = $this->application_dao->update_application(
			$application_id,
			array(
				'username' => $resolved_username,
			)
		);

		if ( ! $updated ) {
			$application['username'] = '';
			return $application;
		}

		$application['username'] = $resolved_username;

		return $application;
	}

	/**
	 * Build a short promotion summary.
	 *
	 * @param  array $promotion_data Promotion data.
	 * @return string
	 */
	protected function build_promotion_summary( $promotion_data ) {
		$labels    = NXTAF_Config::get_promotion_methods();
		$summaries = array();

		if ( ! empty( $promotion_data['methods'] ) && is_array( $promotion_data['methods'] ) ) {
			foreach ( $promotion_data['methods'] as $method ) {
				if ( isset( $labels[ $method ] ) ) {
					$summaries[] = $labels[ $method ];
				}
			}
		}

		if ( empty( $summaries ) ) {
			return __( 'No promotion methods selected.', 'nxt-affiliate' );
		}

		return implode( ', ', $summaries );
	}

	/**
	 * Transition an application to a new status.
	 *
	 * @param  int    $application_id Application ID.
	 * @param  string $new_status     New status.
	 * @param  string $audit_method   Audit method.
	 * @param  string $reason         Optional reason.
	 * @return array<string, mixed>
	 */
	protected function transition_application_status( $application_id, $new_status, $audit_method, $reason = '' ) {
		$id_validation = $this->validator->validate_application_id( $application_id );

		if ( ! NXTAF_Response::is_success( $id_validation ) ) {
			return $id_validation;
		}

		$application = $this->application_dao->get_application( $id_validation['data']['id'] );

		if ( empty( $application ) ) {
			return NXTAF_Response::error( __( 'Application not found.', 'nxt-affiliate' ) );
		}

		$status_validation = $this->validator->validate_status_transition( $application['status'], $new_status );

		if ( ! NXTAF_Response::is_success( $status_validation ) ) {
			return $status_validation;
		}

		$reason_validation = $this->validator->validate_status_reason( $new_status, $reason );

		if ( ! NXTAF_Response::is_success( $reason_validation ) ) {
			return $reason_validation;
		}

		if ( ! empty( $status_validation['data']['noop'] ) ) {
			return NXTAF_Response::success(
				$status_validation['message'],
				array(
					'application' => $this->hydrate_application( $application ),
				)
			);
		}

		$previous_status = isset( $application['status'] ) ? $application['status'] : '';
		$timestamp       = NXTAF_Datetime_Helper::get_current_utc_mysql();
		$actor_id        = get_current_user_id();
		$reason_text     = isset( $reason_validation['data']['reason'] ) ? (string) $reason_validation['data']['reason'] : '';
		$history_entry   = $this->build_status_history_entry( $application, $new_status, $reason_text, $actor_id, $timestamp );
		$history_json    = NXTAF_Json_Helper::encode(
			$this->append_status_history_entry(
				NXTAF_Json_Helper::decode( isset( $application['status_history_json'] ) ? $application['status_history_json'] : '', array() ),
				$history_entry
			)
		);
		$previous_meta   = array(
			'status'              => $previous_status,
			'status_reason'       => isset( $application['status_reason'] ) ? (string) $application['status_reason'] : '',
			'status_changed_by'   => isset( $application['status_changed_by'] ) ? absint( $application['status_changed_by'] ) : 0,
			'status_changed_at'   => isset( $application['status_changed_at'] ) ? (string) $application['status_changed_at'] : '',
			'status_history_json' => isset( $application['status_history_json'] ) ? (string) $application['status_history_json'] : '',
			'updated_at'          => isset( $application['updated_at'] ) ? (string) $application['updated_at'] : '',
		);
		$updated         = $this->application_dao->update_application(
			$id_validation['data']['id'],
			array(
				'status'              => $new_status,
				'status_reason'       => $reason_text,
				'status_changed_by'   => $actor_id,
				'status_changed_at'   => $timestamp,
				'status_history_json' => $history_json,
				'updated_at'          => $timestamp,
			)
		);

		if ( ! $updated ) {
			return NXTAF_Response::error( __( 'The application status could not be updated.', 'nxt-affiliate' ) );
		}

		$application      = $this->get_application( $id_validation['data']['id'] );
		$affiliate_result = null;

		if ( 'approved' === $new_status && $this->affiliate_service instanceof NXTAF_Affiliate_Service && ! empty( $application ) ) {
			$affiliate_result = $this->affiliate_service->create_from_application( $application, get_current_user_id() );

			if ( ! NXTAF_Response::is_success( $affiliate_result ) ) {
				$reverted = $this->application_dao->update_application(
					$id_validation['data']['id'],
					$previous_meta
				);

				$message = __( 'The application could not be approved because the affiliate profile could not be created.', 'nxt-affiliate' );

				if ( ! $reverted ) {
						$message = __( 'The affiliate profile could not be created automatically after approval. Please review the application and affiliate records.', 'nxt-affiliate' );
				}

				return NXTAF_Response::error(
					$message,
					isset( $affiliate_result['errors'] ) ? $affiliate_result['errors'] : array(),
					array(
						'application'      => $this->get_application( $id_validation['data']['id'] ),
						'affiliate_result' => $affiliate_result,
					)
				);
			}
		}

		if ( $application && method_exists( $this->audit_service, $audit_method ) ) {
			$this->audit_service->{$audit_method}(
				$application,
				array(
					'reason' => $reason_text,
				)
			);
		}

		$message = sprintf(
		/* translators: %s: status label */
			__( 'Application updated to %s.', 'nxt-affiliate' ),
			NXTAF_Config::get_status_label( $new_status )
		);

		if ( is_array( $affiliate_result ) && ! empty( $affiliate_result['message'] ) ) {
			$message .= ' ' . $affiliate_result['message'];
		}

		return NXTAF_Response::success(
			$message,
			array(
				'application'      => $application,
				'affiliate_result' => $affiliate_result,
			)
		);
	}

	/**
	 * Format the final application number.
	 *
	 * @param  int $application_id Application ID.
	 * @return string
	 */
	protected function format_application_number( $application_id ) {
		$padding = max( 1, NXTAF_Config::get_application_number_padding() );
		return NXTAF_Config::get_application_number_prefix() . str_pad( (string) absint( $application_id ), $padding, '0', STR_PAD_LEFT );
	}

	/**
	 * Generate a temporary unique application number.
	 *
	 * @return string
	 */
	protected function generate_temporary_application_number() {
		return 'TEMP-' . gmdate( 'YmdHis' ) . '-' . wp_generate_password( 6, false, false );
	}

	/**
	 * Build the standard duplicate-application error response.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_duplicate_application_response() {
		return NXTAF_Response::error(
			__( 'An application already exists for this email address.', 'nxt-affiliate' ),
			array(
				'email' => __( 'This email address has already been used for an affiliate application.', 'nxt-affiliate' ),
			)
		);
	}

	/**
	 * Build one normalized status-history entry.
	 *
	 * @param  array  $application Current application row.
	 * @param  string $new_status  Target status.
	 * @param  string $reason      Optional reason text.
	 * @param  int    $actor_id    User ID.
	 * @param  string $timestamp   UTC timestamp.
	 * @return array<string, mixed>
	 */
	protected function build_status_history_entry( $application, $new_status, $reason, $actor_id, $timestamp ) {
		return array(
			'from_status'      => isset( $application['status'] ) ? sanitize_key( (string) $application['status'] ) : '',
			'to_status'        => sanitize_key( (string) $new_status ),
			'reason'           => (string) $reason,
			'changed_by'       => absint( $actor_id ),
			'changed_by_label' => $this->get_user_label( $actor_id ),
			'changed_at'       => (string) $timestamp,
		);
	}

	/**
	 * Append one history entry and keep only the latest 10.
	 *
	 * @param  mixed $history Existing history.
	 * @param  array $entry   New entry.
	 * @return array<int, array<string, mixed>>
	 */
	protected function append_status_history_entry( $history, $entry ) {
		$history = is_array( $history ) ? array_values( $history ) : array();
		array_unshift( $history, $entry );

		return array_slice( $history, 0, 10 );
	}

	/**
	 * Normalize history entries for display.
	 *
	 * @param  mixed $history Raw history.
	 * @return array<int, array<string, mixed>>
	 */
	protected function normalize_status_history( $history ) {
		if ( ! is_array( $history ) ) {
			return array();
		}

		$normalized = array();

		foreach ( $history as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$from_status = isset( $entry['from_status'] ) ? sanitize_key( (string) $entry['from_status'] ) : '';
			$to_status   = isset( $entry['to_status'] ) ? sanitize_key( (string) $entry['to_status'] ) : '';
			$changed_by  = isset( $entry['changed_by'] ) ? absint( $entry['changed_by'] ) : 0;
			$actor_label = isset( $entry['changed_by_label'] ) ? trim( (string) $entry['changed_by_label'] ) : '';

			if ( '' === $actor_label ) {
				$actor_label = $this->get_user_label( $changed_by );
			}

			$normalized[] = array(
				'from_status'        => $from_status,
				'from_status_label'  => '' !== $from_status ? NXTAF_Config::get_status_label( $from_status ) : '',
				'to_status'          => $to_status,
				'to_status_label'    => '' !== $to_status ? NXTAF_Config::get_status_label( $to_status ) : '',
				'reason'             => isset( $entry['reason'] ) ? (string) $entry['reason'] : '',
				'changed_by'         => $changed_by,
				'changed_by_label'   => '' !== $actor_label ? $actor_label : __( 'System', 'nxt-affiliate' ),
				'changed_at'         => isset( $entry['changed_at'] ) ? (string) $entry['changed_at'] : '',
				'changed_at_display' => ! empty( $entry['changed_at'] ) ? NXTAF_Datetime_Helper::format_utc_datetime_for_site( $entry['changed_at'] ) : '',
			);
		}

		return $normalized;
	}

	/**
	 * Resolve one user label for history displays.
	 *
	 * @param  int $user_id User ID.
	 * @return string
	 */
	protected function get_user_label( $user_id ) {
		$user_id = absint( $user_id );

		if ( $user_id < 1 ) {
			return __( 'System', 'nxt-affiliate' );
		}

		if ( isset( $this->user_label_cache[ $user_id ] ) ) {
			return $this->user_label_cache[ $user_id ];
		}

		$user = get_userdata( $user_id );

		if ( ! $user instanceof WP_User ) {
			$this->user_label_cache[ $user_id ] = __( 'Unknown user', 'nxt-affiliate' );
			return $this->user_label_cache[ $user_id ];
		}

		$label = '' !== (string) $user->display_name ? (string) $user->display_name : (string) $user->user_login;

		if ( '' === $label ) {
			$label = __( 'Unknown user', 'nxt-affiliate' );
		}

		$this->user_label_cache[ $user_id ] = $label;

		return $label;
	}

	/**
	 * Resolve an application username from explicit payload data or matched WordPress user.
	 *
	 * @param  array $payload Application payload.
	 * @return string
	 */
	protected function resolve_application_username( $payload ) {
		$username = isset( $payload['username'] ) ? NXTAF_Sanitizer::clean_affiliate_username( $payload['username'] ) : '';

		if ( '' !== $username ) {
			return $username;
		}

		return $this->resolve_username_from_email( isset( $payload['email'] ) ? $payload['email'] : '' );
	}

	/**
	 * Resolve a WordPress login name from an email address.
	 *
	 * @param  string $email Email address.
	 * @return string
	 */
	protected function resolve_username_from_email( $email ) {
		$email = sanitize_email( $email );

		if ( '' === $email ) {
			return '';
		}

		if ( array_key_exists( $email, $this->email_username_cache ) ) {
			return $this->email_username_cache[ $email ];
		}

		$user = get_user_by( 'email', $email );

		$this->email_username_cache[ $email ] = $user instanceof WP_User
			? NXTAF_Sanitizer::clean_affiliate_username( $user->user_login )
			: '';

		return $this->email_username_cache[ $email ];
	}
}
