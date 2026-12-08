<?php
/**
 * Universal affiliate identity resolution service.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Affiliate_Identity_Resolver
 *
 * Central decision engine for affiliate identity lookup, reservation checks,
 * restore validation, and future attribution eligibility.
 */
class NXTAF_Affiliate_Identity_Resolver {


	/**
	 * Affiliate DAO instance.
	 *
	 * @var NXTAF_Affiliate_DAO
	 */
	protected $affiliate_dao;

	/**
	 * Request-level cache buckets.
	 *
	 * @var array<string, array<string, array<string, mixed>|false>>
	 */
	protected $cache = array();

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Affiliate_DAO $affiliate_dao Affiliate DAO.
	 */
	public function __construct( $affiliate_dao ) {
		$this->affiliate_dao = $affiliate_dao;
		$this->clear_cache();
	}

	/**
	 * Clear request-level resolver cache.
	 *
	 * @return void
	 */
	public function clear_cache() {
		$this->cache = array(
			'id'             => array(),
			'number'         => array(),
			'email'          => array(),
			'username'       => array(),
			'referral_code'  => array(),
			'wp_user_id'     => array(),
			'application_id' => array(),
		);
	}

	/**
	 * Get an affiliate by internal ID.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate_by_id( $affiliate_id ) {
		$affiliate_id = absint( $affiliate_id );

		if ( $affiliate_id < 1 ) {
			return null;
		}

		return $this->get_unique_match_by_field( 'id', 'id', $affiliate_id, true );
	}

	/**
	 * Get an affiliate by affiliate number.
	 *
	 * @param  string $affiliate_number Affiliate number.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate_by_number( $affiliate_number ) {
		$affiliate_number = $this->normalize_affiliate_number( $affiliate_number );

		if ( '' === $affiliate_number ) {
			return null;
		}

		return $this->get_unique_match_by_field( 'number', 'affiliate_number', $affiliate_number, true );
	}

	/**
	 * Get an affiliate by email address.
	 *
	 * @param  string $email           Email address.
	 * @param  bool   $include_trashed Whether to include trashed records.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate_by_email( $email, $include_trashed = true ) {
		$email = $this->normalize_email( $email );

		if ( '' === $email ) {
			return null;
		}

		return $this->get_unique_match_by_field( 'email', 'email', $email, $include_trashed );
	}

	/**
	 * Get an affiliate by username.
	 *
	 * @param  string $username        Username.
	 * @param  bool   $include_trashed Whether to include trashed records.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate_by_username( $username, $include_trashed = true ) {
		$username = $this->normalize_username( $username );

		if ( '' === $username ) {
			return null;
		}

		return $this->get_unique_match_by_field( 'username', 'username', $username, $include_trashed );
	}

	/**
	 * Get an affiliate by referral code.
	 *
	 * @param  string $referral_code   Referral code.
	 * @param  bool   $include_trashed Whether to include trashed records.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate_by_referral_code( $referral_code, $include_trashed = false ) {
		$referral_code = $this->normalize_referral_code( $referral_code );

		if ( '' === $referral_code ) {
			return null;
		}

		return $this->get_unique_match_by_field( 'referral_code', 'referral_code', $referral_code, $include_trashed );
	}

	/**
	 * Get an affiliate by linked WordPress user ID.
	 *
	 * @param  int  $wp_user_id      WordPress user ID.
	 * @param  bool $include_trashed Whether to include trashed records.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate_by_wp_user_id( $wp_user_id, $include_trashed = true ) {
		$wp_user_id = absint( $wp_user_id );

		if ( $wp_user_id < 1 ) {
			return null;
		}

		return $this->get_unique_match_by_field( 'wp_user_id', 'wp_user_id', $wp_user_id, $include_trashed );
	}

	/**
	 * Get an affiliate by source application ID.
	 *
	 * @param  int  $application_id  Application ID.
	 * @param  bool $include_trashed Whether to include trashed records.
	 * @return array<string, mixed>|null
	 */
	public function get_affiliate_by_application_id( $application_id, $include_trashed = true ) {
		$application_id = absint( $application_id );

		if ( $application_id < 1 ) {
			return null;
		}

		return $this->get_unique_match_by_field( 'application_id', 'application_id', $application_id, $include_trashed );
	}

	/**
	 * Determine whether an email address is reserved.
	 *
	 * @param  string $email      Email address.
	 * @param  int    $exclude_id Affiliate ID to exclude.
	 * @return bool
	 */
	public function is_email_reserved( $email, $exclude_id = 0 ) {
		$email = $this->normalize_email( $email );

		if ( '' === $email ) {
			return false;
		}

		$conflict = $this->get_conflict_state( 'email', $email, $exclude_id, true );
		return ! empty( $conflict['found'] ) || ! empty( $conflict['ambiguous'] );
	}

	/**
	 * Determine whether a username is reserved.
	 *
	 * @param  string $username   Username.
	 * @param  int    $exclude_id Affiliate ID to exclude.
	 * @return bool
	 */
	public function is_username_reserved( $username, $exclude_id = 0 ) {
		$username = $this->normalize_username( $username );

		if ( '' === $username ) {
			return false;
		}

		$conflict = $this->get_conflict_state( 'username', $username, $exclude_id, true );
		return ! empty( $conflict['found'] ) || ! empty( $conflict['ambiguous'] );
	}

	/**
	 * Determine whether a referral code is reserved.
	 *
	 * @param  string $referral_code Referral code.
	 * @param  int    $exclude_id    Affiliate ID to exclude.
	 * @return bool
	 */
	public function is_referral_code_reserved( $referral_code, $exclude_id = 0 ) {
		$referral_code = $this->normalize_referral_code( $referral_code );

		if ( '' === $referral_code ) {
			return false;
		}

		$conflict = $this->get_conflict_state( 'referral_code', $referral_code, $exclude_id, true );
		return ! empty( $conflict['found'] ) || ! empty( $conflict['ambiguous'] );
	}

	/**
	 * Determine whether an affiliate is trashed.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return bool
	 */
	public function is_affiliate_trashed( $affiliate ) {
		return is_array( $affiliate ) && ! empty( $affiliate['is_trashed'] );
	}

	/**
	 * Determine whether an affiliate is active and not trashed.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return bool
	 */
	public function is_affiliate_active( $affiliate ) {
		return is_array( $affiliate ) && ! $this->is_affiliate_trashed( $affiliate ) && 'active' === $this->get_affiliate_status( $affiliate );
	}

	/**
	 * Determine whether an affiliate is inactive and not trashed.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return bool
	 */
	public function is_affiliate_inactive( $affiliate ) {
		return is_array( $affiliate ) && ! $this->is_affiliate_trashed( $affiliate ) && 'inactive' === $this->get_affiliate_status( $affiliate );
	}

	/**
	 * Determine whether an affiliate is pending setup and not trashed.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return bool
	 */
	public function is_affiliate_pending_setup( $affiliate ) {
		return is_array( $affiliate ) && ! $this->is_affiliate_trashed( $affiliate ) && 'pending_setup' === $this->get_affiliate_status( $affiliate );
	}

	/**
	 * Determine whether an affiliate is suspended and not trashed.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return bool
	 */
	public function is_affiliate_suspended( $affiliate ) {
		return is_array( $affiliate ) && ! $this->is_affiliate_trashed( $affiliate ) && 'suspended' === $this->get_affiliate_status( $affiliate );
	}

	/**
	 * Determine whether an affiliate is blocked and not trashed.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return bool
	 */
	public function is_affiliate_blocked( $affiliate ) {
		return is_array( $affiliate ) && ! $this->is_affiliate_trashed( $affiliate ) && 'blocked' === $this->get_affiliate_status( $affiliate );
	}

	/**
	 * Determine whether an affiliate can receive tracking attribution.
	 *
	 * @param  array|null $affiliate Affiliate row.
	 * @return array<string, mixed>
	 */
	public function can_receive_tracking( $affiliate ) {
		return $this->evaluate_active_affiliate_eligibility( $affiliate, 'tracking' );
	}

	/**
	 * Determine whether an affiliate can receive commissions.
	 *
	 * @param  array|null $affiliate Affiliate row.
	 * @return array<string, mixed>
	 */
	public function can_receive_commission( $affiliate ) {
		return $this->evaluate_active_affiliate_eligibility( $affiliate, 'commission' );
	}

	/**
	 * Determine whether a trashed affiliate can be restored safely.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return array<string, mixed>
	 */
	public function can_restore_affiliate( $affiliate_id ) {
		$affiliate = $this->get_affiliate_by_id( $affiliate_id );

		if ( empty( $affiliate ) ) {
			return $this->build_result(
				false,
				false,
				null,
				'affiliate_not_found',
				array( __( 'Affiliate not found.', 'nxt-affiliate' ) )
			);
		}

		if ( ! $this->is_affiliate_trashed( $affiliate ) ) {
			return $this->build_result(
				true,
				false,
				$affiliate,
				'affiliate_not_trashed',
				array( __( 'Only trashed affiliates can be restored.', 'nxt-affiliate' ) )
			);
		}

		$blocking = array();
		$reasons  = array();
		$warnings = $this->build_restore_warnings( $affiliate );

		$this->append_restore_conflict( $blocking, $reasons, 'email', $affiliate, 'restore_email_conflict', __( 'Email address is already used by another affiliate.', 'nxt-affiliate' ) );
		$this->append_restore_conflict( $blocking, $reasons, 'username', $affiliate, 'restore_username_conflict', __( 'Username is already used by another affiliate.', 'nxt-affiliate' ) );
		$this->append_restore_conflict( $blocking, $reasons, 'referral_code', $affiliate, 'restore_referral_code_conflict', __( 'Referral code is already used by another affiliate.', 'nxt-affiliate' ) );
		$this->append_restore_conflict( $blocking, $reasons, 'wp_user_id', $affiliate, 'restore_wp_user_conflict', __( 'WordPress user is already linked to another affiliate.', 'nxt-affiliate' ) );
		$this->append_restore_conflict( $blocking, $reasons, 'affiliate_number', $affiliate, 'affiliate_number_conflict', __( 'Affiliate number is already used by another affiliate.', 'nxt-affiliate' ) );

		if ( ! empty( $blocking ) ) {
			$result = $this->build_result(
				true,
				false,
				$affiliate,
				$reasons[0],
				$blocking,
				$warnings,
				array(
					'blocking_reasons' => $reasons,
				)
			);

			$this->emit_resolution_event( 'restore_conflict_detected', $result );

			return $result;
		}

		return $this->build_result(
			true,
			true,
			$affiliate,
			'',
			array(),
			$warnings,
			array(
				'blocking_reasons' => array(),
			)
		);
	}

	/**
	 * Determine whether a trashed affiliate can be permanently deleted.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return array<string, mixed>
	 */
	public function can_delete_affiliate( $affiliate_id ) {
		$affiliate = $this->get_affiliate_by_id( $affiliate_id );

		if ( empty( $affiliate ) ) {
			return $this->build_result(
				false,
				false,
				null,
				'affiliate_not_found',
				array( __( 'Affiliate not found.', 'nxt-affiliate' ) )
			);
		}

		if ( ! $this->is_affiliate_trashed( $affiliate ) ) {
			return $this->build_result(
				true,
				false,
				$affiliate,
				'affiliate_not_trashed',
				array( __( 'Affiliate must be moved to Trash before permanent deletion.', 'nxt-affiliate' ) )
			);
		}

		return $this->build_result(
			true,
			true,
			$affiliate,
			'',
			array(),
			array(),
			array(
				'dependency_checks_pending' => array(
					'commissions',
					'payments',
					'tracking_referrals',
					'campaigns',
					'network_children',
				),
			)
		);
	}

	/**
	 * Resolve an affiliate from a referral code using safe attribution rules.
	 *
	 * @param  string $referral_code Referral code.
	 * @return array<string, mixed>
	 */
	public function resolve_from_referral_code( $referral_code ) {
		$referral_code = $this->normalize_referral_code( $referral_code );

		if ( '' === $referral_code ) {
			return $this->build_result(
				false,
				false,
				null,
				'invalid_identity_input',
				array( __( 'Referral code input is invalid.', 'nxt-affiliate' ) )
			);
		}

		$conflict = $this->get_conflict_state( 'referral_code', $referral_code, 0, false );

		if ( ! empty( $conflict['ambiguous'] ) ) {
			return $this->build_result(
				false,
				false,
				null,
				'ambiguous_affiliate_match',
				array( __( 'Multiple live affiliates matched this referral code.', 'nxt-affiliate' ) ),
				array(),
				array(
					'referral_code' => $referral_code,
					'match_count'   => isset( $conflict['match_count'] ) ? (int) $conflict['match_count'] : 0,
				)
			);
		}

		if ( empty( $conflict['found'] ) || empty( $conflict['affiliate'] ) ) {
			return $this->build_result(
				false,
				false,
				null,
				'affiliate_not_found',
				array( __( 'Affiliate not found for this referral code.', 'nxt-affiliate' ) ),
				array(),
				array(
					'referral_code' => $referral_code,
				)
			);
		}

		$result                          = $this->can_receive_tracking( $conflict['affiliate'] );
		$result['meta']['referral_code'] = $referral_code;

		return $result;
	}

	/**
	 * Resolve an affiliate for tracking attribution.
	 *
	 * @param  string $referral_code Referral code.
	 * @return array<string, mixed>
	 */
	public function resolve_for_tracking( $referral_code ) {
		$result                    = $this->resolve_from_referral_code( $referral_code );
		$result['meta']['context'] = 'tracking';

		if ( ! $result['allowed'] ) {
			$this->emit_resolution_event( 'tracking_resolution_rejected', $result );
		}

		return $result;
	}

	/**
	 * Resolve an affiliate for commission eligibility.
	 *
	 * @param  int $affiliate_id Affiliate ID.
	 * @return array<string, mixed>
	 */
	public function resolve_for_commission( $affiliate_id ) {
		$affiliate = $this->get_affiliate_by_id( $affiliate_id );
		$result    = $this->can_receive_commission( $affiliate );

		$result['meta']['context']      = 'commission';
		$result['meta']['affiliate_id'] = absint( $affiliate_id );

		if ( ! $result['allowed'] ) {
			$this->emit_resolution_event( 'commission_resolution_rejected', $result );
		}

		return $result;
	}

	/**
	 * Check whether an email identity conflicts with an existing affiliate.
	 *
	 * @param  string $email Email address.
	 * @return array<string, mixed>
	 */
	public function check_email_identity_conflict( $email ) {
		$email = $this->normalize_email( $email );

		if ( '' === $email ) {
			return $this->build_result(
				false,
				false,
				null,
				'invalid_identity_input',
				array( __( 'Email identity input is invalid.', 'nxt-affiliate' ) ),
				array(),
				array(
					'public_message' => __( 'An affiliate account with this email address already exists. Please contact support if you need help resolving or restoring your account.', 'nxt-affiliate' ),
				)
			);
		}

		$conflict = $this->get_conflict_state( 'email', $email, 0, true );

		if ( ! empty( $conflict['ambiguous'] ) ) {
			$result = $this->build_result(
				false,
				false,
				null,
				'ambiguous_affiliate_match',
				array( __( 'Multiple affiliates matched this email identity.', 'nxt-affiliate' ) ),
				array(),
				array(
					'match_count'    => isset( $conflict['match_count'] ) ? $conflict['match_count'] : 0,
					'public_message' => __( 'An affiliate account with this email address already exists. Please contact support if you need help resolving or restoring your account.', 'nxt-affiliate' ),
				)
			);

			$this->emit_resolution_event( 'identity_conflict_detected', $result );

			return $result;
		}

		if ( empty( $conflict['found'] ) ) {
			return $this->build_result(
				false,
				true,
				null,
				'',
				array(),
				array(),
				array(
					'public_message' => '',
				)
			);
		}

		$affiliate = isset( $conflict['affiliate'] ) ? $conflict['affiliate'] : null;
		$reason    = $this->is_affiliate_trashed( $affiliate ) ? 'trashed_identity_reserved' : 'email_reserved';
		$result    = $this->build_result(
			true,
			false,
			$affiliate,
			$reason,
			array( __( 'Email address is already reserved by an existing affiliate.', 'nxt-affiliate' ) ),
			array(),
			array(
				'public_message' => __( 'An affiliate account with this email address already exists. Please contact support if you need help resolving or restoring your account.', 'nxt-affiliate' ),
			)
		);

		$this->emit_resolution_event( 'identity_conflict_detected', $result );

		return $result;
	}

	/**
	 * Evaluate active + non-trashed eligibility.
	 *
	 * @param  array|null $affiliate Affiliate row.
	 * @param  string     $context   Eligibility context.
	 * @return array<string, mixed>
	 */
	protected function evaluate_active_affiliate_eligibility( $affiliate, $context ) {
		if ( ! is_array( $affiliate ) || empty( $affiliate['id'] ) ) {
			return $this->build_result(
				false,
				false,
				null,
				'affiliate_not_found',
				array( __( 'Affiliate not found.', 'nxt-affiliate' ) ),
				array(),
				array(
					'context' => $context,
				)
			);
		}

		if ( $this->is_affiliate_trashed( $affiliate ) ) {
			return $this->build_result(
				true,
				false,
				$affiliate,
				'affiliate_trashed',
				array( __( 'Trashed affiliates are not eligible for attribution or commissions.', 'nxt-affiliate' ) ),
				array(),
				array(
					'context' => $context,
				)
			);
		}

		$reason = $this->get_non_active_reason( $affiliate );

		if ( '' !== $reason ) {
			return $this->build_result(
				true,
				false,
				$affiliate,
				$reason,
				array( $this->get_reason_message( $reason ) ),
				array(),
				array(
					'context' => $context,
				)
			);
		}

		return $this->build_result(
			true,
			true,
			$affiliate,
			'',
			array(),
			array(),
			array(
				'context' => $context,
			)
		);
	}

	/**
	 * Append a restore blocking conflict when found.
	 *
	 * @param  array  $blocking  Blocking messages.
	 * @param  array  $reasons   Blocking reason codes.
	 * @param  string $field     Identity field.
	 * @param  array  $affiliate Affiliate row.
	 * @param  string $reason    Reason code.
	 * @param  string $message   Blocking message.
	 * @return void
	 */
	protected function append_restore_conflict( &$blocking, &$reasons, $field, $affiliate, $reason, $message ) {
		$value = $this->get_affiliate_identity_value( $affiliate, $field );

		if ( '' === $value || 0 === $value ) {
			return;
		}

		$conflict = $this->get_conflict_state( $field, $value, isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0, true );

		if ( empty( $conflict['found'] ) && empty( $conflict['ambiguous'] ) ) {
			return;
		}

		$blocking[] = $message;
		$reasons[]  = $reason;
	}

	/**
	 * Build non-blocking restore warnings.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return string[]
	 */
	protected function build_restore_warnings( $affiliate ) {
		$warnings = array();
		$fields   = array(
			'phone_number'        => __( 'Another affiliate already uses the same phone number.', 'nxt-affiliate' ),
			'whatsapp_number'     => __( 'Another affiliate already uses the same WhatsApp number.', 'nxt-affiliate' ),
			'website_profile_url' => __( 'Another affiliate already uses the same website/profile URL.', 'nxt-affiliate' ),
		);

		foreach ( $fields as $field => $message ) {
			$value = $this->get_affiliate_identity_value( $affiliate, $field );

			if ( '' === $value ) {
				continue;
			}

			$conflict = $this->get_conflict_state( $field, $value, isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0, true );

			if ( ! empty( $conflict['found'] ) || ! empty( $conflict['ambiguous'] ) ) {
				$warnings[] = $message;
			}
		}

		return $warnings;
	}

	/**
	 * Get a unique affiliate match or null.
	 *
	 * @param  string     $bucket          Cache bucket.
	 * @param  string     $field           DB field.
	 * @param  int|string $value           Normalized field value.
	 * @param  bool       $include_trashed Whether to include trashed rows.
	 * @return array<string, mixed>|null
	 */
	protected function get_unique_match_by_field( $bucket, $field, $value, $include_trashed ) {
		$cache_key = $this->build_cache_key( $value, $include_trashed );

		if ( $this->has_cached_item( $bucket, $cache_key ) ) {
			$cached = $this->get_cached_item( $bucket, $cache_key );
			return false === $cached ? null : $cached;
		}

		$matches = $this->affiliate_dao->find_affiliate_conflicts( $field, $value, 0, $include_trashed );

		if ( count( $matches ) > 1 ) {
			$this->set_cached_item( $bucket, $cache_key, false );
			$this->emit_resolution_event(
				'identity_conflict_detected',
				$this->build_result(
					false,
					false,
					null,
					'ambiguous_affiliate_match',
					array( __( 'Multiple affiliates matched the same identity value.', 'nxt-affiliate' ) ),
					array(),
					array(
						'field'       => $field,
						'value'       => $value,
						'match_count' => count( $matches ),
					)
				)
			);

			return null;
		}

		$affiliate = ! empty( $matches[0] ) ? $matches[0] : null;

		if ( empty( $affiliate ) ) {
			$this->set_cached_item( $bucket, $cache_key, false );
			return null;
		}

		$this->prime_affiliate_cache( $affiliate );

		return $affiliate;
	}

	/**
	 * Get current conflict state for a field.
	 *
	 * @param  string     $field           Field name.
	 * @param  int|string $value           Normalized value.
	 * @param  int        $exclude_id      Excluded affiliate ID.
	 * @param  bool       $include_trashed Whether to include trashed rows.
	 * @return array<string, mixed>
	 */
	protected function get_conflict_state( $field, $value, $exclude_id, $include_trashed ) {
		$matches = $this->affiliate_dao->find_affiliate_conflicts(
			$field,
			$value,
			$exclude_id,
			$include_trashed,
			$this->get_conflict_select_fields()
		);

		return array(
			'found'       => ! empty( $matches ),
			'ambiguous'   => count( $matches ) > 1,
			'affiliate'   => ! empty( $matches[0] ) ? $matches[0] : null,
			'match_count' => count( $matches ),
		);
	}

	/**
	 * Get the minimal field set needed for conflict checks.
	 *
	 * @return string[]
	 */
	protected function get_conflict_select_fields() {
		return array(
			'id',
			'affiliate_number',
			'application_id',
			'wp_user_id',
			'email',
			'username',
			'referral_code',
			'phone_number',
			'whatsapp_number',
			'website_profile_url',
			'affiliate_status',
			'portal_status',
			'is_trashed',
		);
	}

	/**
	 * Prime cache buckets from a loaded affiliate row.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return void
	 */
	protected function prime_affiliate_cache( $affiliate ) {
		if ( ! is_array( $affiliate ) || empty( $affiliate['id'] ) ) {
			return;
		}

		$include_live = ! $this->is_affiliate_trashed( $affiliate );
		$keys         = array(
			'id'             => isset( $affiliate['id'] ) ? absint( $affiliate['id'] ) : 0,
			'number'         => $this->normalize_affiliate_number( isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : '' ),
			'email'          => $this->normalize_email( isset( $affiliate['email'] ) ? $affiliate['email'] : '' ),
			'username'       => $this->normalize_username( isset( $affiliate['username'] ) ? $affiliate['username'] : '' ),
			'referral_code'  => $this->normalize_referral_code( isset( $affiliate['referral_code'] ) ? $affiliate['referral_code'] : '' ),
			'wp_user_id'     => isset( $affiliate['wp_user_id'] ) ? absint( $affiliate['wp_user_id'] ) : 0,
			'application_id' => isset( $affiliate['application_id'] ) ? absint( $affiliate['application_id'] ) : 0,
		);

		foreach ( $keys as $bucket => $value ) {
			if ( '' === $value || 0 === $value ) {
				continue;
			}

			$this->set_cached_item( $bucket, $this->build_cache_key( $value, true ), $affiliate );

			if ( $include_live ) {
				$this->set_cached_item( $bucket, $this->build_cache_key( $value, false ), $affiliate );
			}
		}
	}

	/**
	 * Determine the non-active reason code for an affiliate.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return string
	 */
	protected function get_non_active_reason( $affiliate ) {
		$status = $this->get_affiliate_status( $affiliate );

		switch ( $status ) {
			case 'active':
				return '';
			case 'inactive':
				return 'affiliate_inactive';
			case 'pending_setup':
				return 'affiliate_pending_setup';
			case 'suspended':
				return 'affiliate_suspended';
			case 'blocked':
				return 'affiliate_blocked';
			default:
				return 'affiliate_not_active';
		}
	}

	/**
	 * Get a normalized affiliate status string.
	 *
	 * @param  array $affiliate Affiliate row.
	 * @return string
	 */
	protected function get_affiliate_status( $affiliate ) {
		return isset( $affiliate['affiliate_status'] ) ? sanitize_key( (string) $affiliate['affiliate_status'] ) : '';
	}

	/**
	 * Get a normalized identity value from an affiliate row.
	 *
	 * @param  array  $affiliate Affiliate row.
	 * @param  string $field     Field name.
	 * @return int|string
	 */
	protected function get_affiliate_identity_value( $affiliate, $field ) {
		switch ( $field ) {
			case 'email':
				return $this->normalize_email( isset( $affiliate['email'] ) ? $affiliate['email'] : '' );
			case 'username':
				return $this->normalize_username( isset( $affiliate['username'] ) ? $affiliate['username'] : '' );
			case 'referral_code':
				return $this->normalize_referral_code( isset( $affiliate['referral_code'] ) ? $affiliate['referral_code'] : '' );
			case 'wp_user_id':
				return isset( $affiliate['wp_user_id'] ) ? absint( $affiliate['wp_user_id'] ) : 0;
			case 'affiliate_number':
				return $this->normalize_affiliate_number( isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : '' );
			case 'phone_number':
			case 'whatsapp_number':
			case 'website_profile_url':
				return isset( $affiliate[ $field ] ) ? NXTAF_Sanitizer::clean_text( $affiliate[ $field ] ) : '';
			default:
				return '';
		}
	}

	/**
	 * Normalize an email address.
	 *
	 * @param  mixed $email Raw email value.
	 * @return string
	 */
	protected function normalize_email( $email ) {
		$email = NXTAF_Sanitizer::clean_email( $email );

		if ( '' === $email ) {
			return '';
		}

		return strtolower( trim( $email ) );
	}

	/**
	 * Normalize a username.
	 *
	 * @param  mixed $username Raw username.
	 * @return string
	 */
	protected function normalize_username( $username ) {
		return NXTAF_Sanitizer::clean_affiliate_username( $username );
	}

	/**
	 * Normalize a referral code.
	 *
	 * @param  mixed $referral_code Raw referral code.
	 * @return string
	 */
	protected function normalize_referral_code( $referral_code ) {
		return NXTAF_Sanitizer::clean_referral_code( $referral_code );
	}

	/**
	 * Normalize an affiliate number.
	 *
	 * @param  mixed $affiliate_number Raw affiliate number.
	 * @return string
	 */
	protected function normalize_affiliate_number( $affiliate_number ) {
		$affiliate_number = strtoupper( NXTAF_Sanitizer::clean_text( $affiliate_number ) );

		if ( '' === $affiliate_number || ! preg_match( '/^[A-Z0-9-]+$/', $affiliate_number ) ) {
			return '';
		}

		return $affiliate_number;
	}

	/**
	 * Build a standard decision result.
	 *
	 * @param  bool                     $found     Whether the affiliate was found.
	 * @param  bool                     $allowed   Whether the requested action is allowed.
	 * @param  array<string,mixed>|null $affiliate Affiliate row.
	 * @param  string                   $reason    Reason code.
	 * @param  array                    $blocking  Blocking messages.
	 * @param  array                    $warnings  Warning messages.
	 * @param  array                    $meta      Extra metadata.
	 * @return array<string, mixed>
	 */
	protected function build_result( $found, $allowed, $affiliate, $reason, $blocking = array(), $warnings = array(), $meta = array() ) {
		return array(
			'found'     => (bool) $found,
			'allowed'   => (bool) $allowed,
			'affiliate' => is_array( $affiliate ) ? $affiliate : null,
			'reason'    => (string) $reason,
			'blocking'  => is_array( $blocking ) ? array_values( $blocking ) : array(),
			'warnings'  => is_array( $warnings ) ? array_values( $warnings ) : array(),
			'meta'      => is_array( $meta ) ? $meta : array(),
		);
	}

	/**
	 * Get a message for a standardized reason code.
	 *
	 * @param  string $reason Reason code.
	 * @return string
	 */
	protected function get_reason_message( $reason ) {
		switch ( $reason ) {
			case 'affiliate_inactive':
				return __( 'Inactive affiliates cannot receive attribution or commissions.', 'nxt-affiliate' );
			case 'affiliate_pending_setup':
				return __( 'Pending setup affiliates cannot receive attribution or commissions.', 'nxt-affiliate' );
			case 'affiliate_suspended':
				return __( 'Suspended affiliates cannot receive attribution or commissions.', 'nxt-affiliate' );
			case 'affiliate_blocked':
				return __( 'Blocked affiliates cannot receive attribution or commissions.', 'nxt-affiliate' );
			default:
				return __( 'Affiliate is not eligible for this action.', 'nxt-affiliate' );
		}
	}

	/**
	 * Emit a resolver integration hook.
	 *
	 * @param  string $event  Event key.
	 * @param  array  $result Resolver result.
	 * @return void
	 */
	protected function emit_resolution_event( $event, $result ) {
		do_action( 'nxtaf_affiliate_identity_resolver_event', $event, $result );
		do_action( 'nxtaf_' . $event, $result );
	}

	/**
	 * Build a cache key.
	 *
	 * @param  int|string $value           Normalized value.
	 * @param  bool       $include_trashed Whether trashed rows are included.
	 * @return string
	 */
	protected function build_cache_key( $value, $include_trashed ) {
		return (string) $value . '|' . ( $include_trashed ? 'all' : 'live' );
	}

	/**
	 * Determine whether a cache item exists.
	 *
	 * @param  string $bucket Cache bucket.
	 * @param  string $key    Cache key.
	 * @return bool
	 */
	protected function has_cached_item( $bucket, $key ) {
		return isset( $this->cache[ $bucket ] ) && array_key_exists( $key, $this->cache[ $bucket ] );
	}

	/**
	 * Get a cached item.
	 *
	 * @param  string $bucket Cache bucket.
	 * @param  string $key    Cache key.
	 * @return array<string, mixed>|false|null
	 */
	protected function get_cached_item( $bucket, $key ) {
		return $this->has_cached_item( $bucket, $key ) ? $this->cache[ $bucket ][ $key ] : null;
	}

	/**
	 * Store a cached item.
	 *
	 * @param  string                     $bucket Cache bucket.
	 * @param  string                     $key    Cache key.
	 * @param  array<string, mixed>|false $value  Cached value.
	 * @return void
	 */
	protected function set_cached_item( $bucket, $key, $value ) {
		if ( ! isset( $this->cache[ $bucket ] ) ) {
			$this->cache[ $bucket ] = array();
		}

		$this->cache[ $bucket ][ $key ] = $value;
	}
}
