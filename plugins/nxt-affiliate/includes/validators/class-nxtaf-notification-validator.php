<?php
/**
 * Notification query and action validation.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Notification_Validator
 */
class NXTAF_Notification_Validator {


	/**
	 * Sanitize notifications list filters.
	 *
	 * @param  array $raw_filters        Raw query args.
	 * @param  array $allowed_event_keys Allowed event keys.
	 * @return array<string, mixed>
	 */
	public function sanitize_list_query_args( $raw_filters, $allowed_event_keys = array() ) {
		$raw_filters        = is_array( $raw_filters ) ? $raw_filters : array();
		$allowed_channels   = array_keys( NXTAF_Config::get_notification_channels() );
		$allowed_statuses   = array_keys( NXTAF_Config::get_notification_statuses() );
		$allowed_event_keys = is_array( $allowed_event_keys ) ? array_map( 'sanitize_key', $allowed_event_keys ) : array();
		$date_from          = NXTAF_Sanitizer::clean_date( isset( $raw_filters['date_from'] ) ? $raw_filters['date_from'] : '' );
		$date_to            = NXTAF_Sanitizer::clean_date( isset( $raw_filters['date_to'] ) ? $raw_filters['date_to'] : '' );
		$channel            = sanitize_key( (string) ( isset( $raw_filters['channel'] ) ? $raw_filters['channel'] : '' ) );
		$status             = sanitize_key( (string) ( isset( $raw_filters['status'] ) ? $raw_filters['status'] : '' ) );
		$event_key          = sanitize_key( (string) ( isset( $raw_filters['event_key'] ) ? $raw_filters['event_key'] : '' ) );

		if ( ! in_array( $channel, $allowed_channels, true ) ) {
			$channel = '';
		}

		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			$status = '';
		}

		if ( ! in_array( $event_key, $allowed_event_keys, true ) ) {
			$event_key = '';
		}

		return array(
			'search'        => NXTAF_Sanitizer::clean_text( isset( $raw_filters['search'] ) ? $raw_filters['search'] : '' ),
			'channel'       => $channel,
			'status'        => $status,
			'event_key'     => $event_key,
			'date_from'     => $date_from,
			'date_to'       => $date_to,
			'date_from_utc' => '' !== $date_from ? NXTAF_Datetime_Helper::local_date_to_utc_boundary( $date_from, 'start' ) : '',
			'date_to_utc'   => '' !== $date_to ? NXTAF_Datetime_Helper::local_date_to_utc_boundary( $date_to, 'end' ) : '',
			'paged'         => max( 1, isset( $raw_filters['paged'] ) ? absint( $raw_filters['paged'] ) : 1 ),
			'per_page'      => max( 1, min( 100, isset( $raw_filters['per_page'] ) ? absint( $raw_filters['per_page'] ) : 20 ) ),
		);
	}

	/**
	 * Validate one notification ID.
	 *
	 * @param  mixed $notification_id Raw notification ID.
	 * @return array<string, mixed>
	 */
	public function validate_notification_id( $notification_id ) {
		$notification_id = absint( $notification_id );

		if ( $notification_id < 1 ) {
			return NXTAF_Response::error( __( 'Notification not found.', 'nxt-affiliate' ) );
		}

		return NXTAF_Response::success( '', array( 'id' => $notification_id ) );
	}
}
