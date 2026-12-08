<?php
/**
 * The Events Calendar provider adapter.
 *
 * @package ModelGainEventAbilities
 */

namespace ModelGain\WordPress\EventAbilities;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use WP_Error;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Isolates all The Events Calendar-specific APIs and field names.
 */
final class TecProvider {
	/**
	 * Provider identifier.
	 */
	const ID = 'the-events-calendar';

	/**
	 * Event post type.
	 */
	const EVENT_POST_TYPE = 'tribe_events';

	/**
	 * Maximum number of events returned by one request.
	 */
	const MAX_LIMIT = 50;

	/**
	 * Whether the required read surface is available.
	 *
	 * @return bool
	 */
	public function is_available() {
		return post_type_exists( self::EVENT_POST_TYPE )
			&& function_exists( 'tribe_events' )
			&& function_exists( 'tribe_get_start_date' )
			&& function_exists( 'tribe_get_end_date' )
			&& is_callable( array( 'Tribe__Events__Timezones', 'event_start_timestamp' ) )
			&& is_callable( array( 'Tribe__Events__Timezones', 'event_end_timestamp' ) );
	}

	/**
	 * Whether the bounded write boundary is available.
	 *
	 * @return bool
	 */
	public function update_available() {
		$api_class  = 'Tribe__Events__API';
		$api_method = 'updateEvent';

		return $this->is_available()
			&& is_callable( array( $api_class, $api_method ) );
	}

	/**
	 * Return detected provider version.
	 *
	 * @return string
	 */
	public function version() {
		$constant = 'Tribe__Events__Main::VERSION';
		return defined( $constant ) ? (string) constant( $constant ) : '';
	}

	/**
	 * Can the current user read this event?
	 *
	 * @param int $event_id Event ID.
	 * @return bool
	 */
	public function can_read_event( $event_id ) {
		$post = $this->event_post( $event_id );
		if ( is_wp_error( $post ) ) {
			return false;
		}

		if ( 'publish' === $post->post_status ) {
			return current_user_can( 'read' );
		}

		$post_type = get_post_type_object( self::EVENT_POST_TYPE );
		if ( ! $post_type ) {
			return false;
		}

		return current_user_can( $post_type->cap->read_post, $post->ID );
	}

	/**
	 * Can the current user edit this event?
	 *
	 * @param int $event_id Event ID.
	 * @return bool
	 */
	public function can_edit_event( $event_id ) {
		$post = $this->event_post( $event_id );
		if ( is_wp_error( $post ) ) {
			return false;
		}

		$post_type = get_post_type_object( self::EVENT_POST_TYPE );
		if ( ! $post_type ) {
			return false;
		}

		return current_user_can( $post_type->cap->edit_post, $post->ID );
	}

	/**
	 * Return one canonical event.
	 *
	 * @param int $event_id Event ID.
	 * @return array<string,mixed>|WP_Error
	 */
	public function get_event( $event_id ) {
		if ( ! $this->is_available() ) {
			return $this->unavailable_error();
		}

		$post = $this->event_post( $event_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( ! $this->can_read_event( $post->ID ) ) {
			return $this->error(
				'modelgain_events_forbidden',
				__( 'You do not have permission to read this event.', 'modelgain-event-abilities' ),
				403
			);
		}

		return $this->normalize( $post );
	}

	/**
	 * Search canonical events.
	 *
	 * @param array<string,mixed> $args Canonical query arguments.
	 * @return array<string,mixed>|WP_Error
	 */
	public function search_events( array $args ) {
		if ( ! $this->is_available() ) {
			return $this->unavailable_error();
		}

		$limit      = $this->bounded_limit( isset( $args['limit'] ) ? $args['limit'] : 10 );
		$page       = isset( $args['page'] ) ? max( 1, absint( $args['page'] ) ) : 1;
		$repository = tribe_events();

		if ( ! empty( $args['search'] ) ) {
			$repository = $repository->search( sanitize_text_field( (string) $args['search'] ) );
		}
		if ( ! empty( $args['starts_after'] ) ) {
			$repository = $repository->where( 'starts_on_or_after', sanitize_text_field( (string) $args['starts_after'] ) );
		}
		if ( ! empty( $args['starts_before'] ) ) {
			$repository = $repository->where( 'starts_before', sanitize_text_field( (string) $args['starts_before'] ) );
		}
		if ( ! empty( $args['status'] ) ) {
			$repository = $repository->where( 'post_status', array( sanitize_key( (string) $args['status'] ) ) );
		}

		$posts = $repository
			->order_by( 'event_date', 'ASC' )
			->per_page( $limit )
			->page( $page )
			->all();

		return $this->normalize_collection( is_array( $posts ) ? $posts : array(), $limit, $page );
	}

	/**
	 * Return upcoming canonical events.
	 *
	 * @param array<string,mixed> $args Canonical query arguments.
	 * @return array<string,mixed>|WP_Error
	 */
	public function upcoming_events( array $args ) {
		$args['starts_after'] = ! empty( $args['from'] )
			? sanitize_text_field( (string) $args['from'] )
			: current_time( 'mysql' );
		$args['page']         = 1;

		return $this->search_events( $args );
	}

	/**
	 * Update one event through TEC's documented public API and read it back.
	 *
	 * @param array<string,mixed> $input Canonical update input.
	 * @return array<string,mixed>|WP_Error
	 */
	public function update_event( array $input ) {
		if ( ! $this->update_available() ) {
			return $this->error(
				'modelgain_events_update_unavailable',
				__( 'The Events Calendar update API is not available.', 'modelgain-event-abilities' ),
				503
			);
		}

		$event_id = isset( $input['id'] ) ? absint( $input['id'] ) : 0;
		$post     = $this->event_post( $event_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( ! $this->can_edit_event( $event_id ) ) {
			return $this->error(
				'modelgain_events_forbidden',
				__( 'You do not have permission to update this event.', 'modelgain-event-abilities' ),
				403
			);
		}

		$provider_args = $this->build_update_args( $event_id, $input );
		if ( is_wp_error( $provider_args ) ) {
			return $provider_args;
		}
		if ( empty( $provider_args ) ) {
			return $this->error(
				'modelgain_events_no_changes',
				__( 'Provide at least one supported field to update.', 'modelgain-event-abilities' ),
				400
			);
		}

		$result = \Tribe__Events__API::updateEvent( $event_id, $provider_args );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! $result ) {
			return $this->error(
				'modelgain_events_update_failed',
				__( 'The event could not be updated.', 'modelgain-event-abilities' ),
				500
			);
		}

		return $this->get_event( $event_id );
	}

	/**
	 * Validate and translate canonical fields to TEC update arguments.
	 *
	 * @param int                 $event_id Event ID.
	 * @param array<string,mixed> $input Canonical input.
	 * @return array<string,mixed>|WP_Error
	 */
	private function build_update_args( $event_id, array $input ) {
		$args = array();

		if ( array_key_exists( 'title', $input ) ) {
			$title = sanitize_text_field( (string) $input['title'] );
			if ( '' === $title ) {
				return $this->error( 'modelgain_events_invalid_title', __( 'Event title cannot be empty.', 'modelgain-event-abilities' ), 400 );
			}
			$args['post_title'] = $title;
		}

		if ( array_key_exists( 'status', $input ) ) {
			$status = sanitize_key( (string) $input['status'] );
			if ( ! in_array( $status, array( 'publish', 'draft', 'pending' ), true ) ) {
				return $this->error( 'modelgain_events_invalid_status', __( 'Unsupported event status.', 'modelgain-event-abilities' ), 400 );
			}
			// Editing a draft does not confer permission to publish it.
			if ( 'publish' === $status ) {
				$post_type = get_post_type_object( self::EVENT_POST_TYPE );
				if ( ! $post_type || ! current_user_can( $post_type->cap->publish_posts ) ) {
					return $this->error(
						'modelgain_events_cannot_publish',
						__( 'You do not have permission to publish events.', 'modelgain-event-abilities' ),
						403
					);
				}
			}
			$args['post_status'] = $status;
		}

		if ( array_key_exists( 'website', $input ) ) {
			$website = '' === (string) $input['website'] ? '' : esc_url_raw( (string) $input['website'] );
			if ( '' !== (string) $input['website'] && '' === $website ) {
				return $this->error( 'modelgain_events_invalid_website', __( 'Event website must be a valid URL.', 'modelgain-event-abilities' ), 400 );
			}
			$args['EventURL'] = $website;
		}

		$has_start = array_key_exists( 'start_at', $input );
		$has_end   = array_key_exists( 'end_at', $input );
		if ( $has_start xor $has_end ) {
			return $this->error(
				'modelgain_events_incomplete_dates',
				__( 'start_at and end_at must be supplied together.', 'modelgain-event-abilities' ),
				400
			);
		}

		if ( $has_start && $has_end ) {
			$timezone = ! empty( $input['timezone'] )
				? sanitize_text_field( (string) $input['timezone'] )
				: $this->event_timezone( $event_id );
			$dates    = $this->normalize_update_dates( (string) $input['start_at'], (string) $input['end_at'], $timezone );
			if ( is_wp_error( $dates ) ) {
				return $dates;
			}

			$args['EventTimezone']  = $timezone;
			$args['EventStartDate'] = $dates['start_date'];
			$args['EventStartTime'] = $dates['start_time'];
			$args['EventEndDate']   = $dates['end_date'];
			$args['EventEndTime']   = $dates['end_time'];
		} elseif ( array_key_exists( 'timezone', $input ) ) {
			return $this->error(
				'modelgain_events_timezone_requires_dates',
				__( 'timezone can only be changed together with start_at and end_at.', 'modelgain-event-abilities' ),
				400
			);
		}

		return $args;
	}

	/**
	 * Normalize date inputs into TEC local event fields.
	 *
	 * @param string $start Start date/time.
	 * @param string $end End date/time.
	 * @param string $timezone Timezone name.
	 * @return array<string,string>|WP_Error
	 */
	private function normalize_update_dates( $start, $end, $timezone ) {
		// Never let PHP resolve natural-language dates against the server clock.
		$explicit_timestamp = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/';
		if ( ! preg_match( $explicit_timestamp, $start ) || ! preg_match( $explicit_timestamp, $end ) ) {
			return $this->error( 'modelgain_events_invalid_datetime', __( 'Use full ISO 8601 timestamps with explicit timezone offsets.', 'modelgain-event-abilities' ), 400 );
		}

		try {
			$zone       = new DateTimeZone( $timezone );
			$start_date = new DateTimeImmutable( $start );
			$end_date   = new DateTimeImmutable( $end );
		} catch ( Exception $exception ) {
			return $this->error( 'modelgain_events_invalid_datetime', __( 'Invalid date, time, or timezone.', 'modelgain-event-abilities' ), 400 );
		}
		// PHP silently normalizes impossible calendar dates; reject them instead.
		if ( $start_date->format( 'Y-m-d\TH:i:s' ) !== substr( $start, 0, 19 )
			|| $end_date->format( 'Y-m-d\TH:i:s' ) !== substr( $end, 0, 19 ) ) {
			return $this->error( 'modelgain_events_invalid_datetime', __( 'Invalid calendar date or time.', 'modelgain-event-abilities' ), 400 );
		}

		if ( $end_date <= $start_date ) {
			return $this->error( 'modelgain_events_invalid_chronology', __( 'end_at must be later than start_at.', 'modelgain-event-abilities' ), 400 );
		}

		$start = $start_date->setTimezone( $zone );
		$end   = $end_date->setTimezone( $zone );

		return array(
			'start_date' => $start->format( 'Y-m-d' ),
			'start_time' => $start->format( 'H:i:s' ),
			'end_date'   => $end->format( 'Y-m-d' ),
			'end_time'   => $end->format( 'H:i:s' ),
		);
	}

	/**
	 * Return canonical collection with bounded metadata.
	 *
	 * @param array<int,mixed> $posts Posts.
	 * @param int              $limit Page size.
	 * @param int              $page Page number.
	 * @return array<string,mixed>
	 */
	private function normalize_collection( array $posts, $limit, $page ) {
		$items = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post || ! $this->can_read_event( $post->ID ) ) {
				continue;
			}
			$items[] = $this->normalize( $post );
		}

		return array(
			'items' => $items,
			'count' => count( $items ),
			'limit' => $limit,
			'page'  => $page,
		);
	}

	/**
	 * Normalize one event into the ModelGain contract.
	 *
	 * @param WP_Post $post Event post.
	 * @return array<string,mixed>
	 */
	private function normalize( WP_Post $post ) {
		$timezone = $this->event_timezone( $post->ID );

		try {
			$zone = new DateTimeZone( $timezone );
		} catch ( Exception $exception ) {
			$zone     = new DateTimeZone( 'UTC' );
			$timezone = 'UTC';
		}

		$start_timestamp = (int) \Tribe__Events__Timezones::event_start_timestamp( $post->ID, 'event' );
		$end_timestamp   = (int) \Tribe__Events__Timezones::event_end_timestamp( $post->ID, 'event' );
		$start_at        = ( new DateTimeImmutable( '@' . $start_timestamp ) )->setTimezone( $zone )->format( DATE_ATOM );
		$end_at          = ( new DateTimeImmutable( '@' . $end_timestamp ) )->setTimezone( $zone )->format( DATE_ATOM );
		$website         = function_exists( 'tribe_get_event_website_url' ) ? (string) tribe_get_event_website_url( $post->ID ) : '';
		$all_day         = function_exists( 'tribe_event_is_all_day' ) ? (bool) tribe_event_is_all_day( $post->ID ) : false;

		return array(
			'id'        => (int) $post->ID,
			'title'     => get_the_title( $post ),
			'status'    => (string) $post->post_status,
			'start_at'  => $start_at,
			'end_at'    => $end_at,
			'timezone'  => $timezone,
			'all_day'   => $all_day,
			'website'   => $website,
			'permalink' => (string) get_permalink( $post ),
		);
	}

	/**
	 * Return event timezone.
	 *
	 * @param int $event_id Event ID.
	 * @return string
	 */
	private function event_timezone( $event_id ) {
		$timezone_class  = 'Tribe__Events__Timezones';
		$timezone_method = 'get_event_timezone_string';
		if ( is_callable( array( $timezone_class, $timezone_method ) ) ) {
			$timezone = (string) \Tribe__Events__Timezones::get_event_timezone_string( $event_id );
			if ( '' !== $timezone ) {
				return $timezone;
			}
		}

		return wp_timezone_string();
	}

	/**
	 * Return a validated event post.
	 *
	 * @param int $event_id Event ID.
	 * @return WP_Post|WP_Error
	 */
	private function event_post( $event_id ) {
		$event_id = absint( $event_id );
		$post     = $event_id ? get_post( $event_id ) : null;

		if ( ! $post instanceof WP_Post ) {
			return $this->error( 'modelgain_events_not_found', __( 'Event not found.', 'modelgain-event-abilities' ), 404 );
		}
		if ( self::EVENT_POST_TYPE !== $post->post_type ) {
			return $this->error( 'modelgain_events_wrong_post_type', __( 'The supplied ID is not an event.', 'modelgain-event-abilities' ), 400 );
		}
		if ( 'trash' === $post->post_status ) {
			return $this->error( 'modelgain_events_unavailable', __( 'The event is in the trash.', 'modelgain-event-abilities' ), 404 );
		}

		return $post;
	}

	/**
	 * Bound requested page size.
	 *
	 * @param mixed $limit Requested limit.
	 * @return int
	 */
	private function bounded_limit( $limit ) {
		$limit = absint( $limit );
		if ( 0 === $limit ) {
			$limit = 10;
		}
		return min( self::MAX_LIMIT, $limit );
	}

	/**
	 * Provider unavailable error.
	 *
	 * @return WP_Error
	 */
	private function unavailable_error() {
		return $this->error(
			'modelgain_events_provider_unavailable',
			__( 'The Events Calendar is not active or its supported event API is unavailable.', 'modelgain-event-abilities' ),
			503
		);
	}

	/**
	 * Build a REST-aware provider error.
	 *
	 * WordPress REST maps WP_Error values without an explicit status to HTTP 500.
	 * Client input and permission failures must retain their correct HTTP semantics.
	 *
	 * @param string $code Error code.
	 * @param string $message Safe error message.
	 * @param int    $status HTTP status.
	 * @return WP_Error
	 */
	private function error( $code, $message, $status ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
