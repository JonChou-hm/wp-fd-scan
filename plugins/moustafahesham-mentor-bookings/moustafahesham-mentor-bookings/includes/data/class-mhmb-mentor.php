<?php

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Mentor data layer class
 * Handles all mentor-related data operations
 */
class MHMB_Mentor {

	/**
	 * @var int Post ID
	 */
	private $post_id;

	/**
	 * @var WP_Post Post object
	 */
	private $post;

	/**
	 * Constructor
	 *
	 * @param int|WP_Post $post Post ID or post object
	 */
	public function __construct( $post ) {
		if ( is_numeric( $post ) ) {
			$this->post_id = absint( $post );
			$this->post = get_post( $this->post_id );
		} elseif ( $post instanceof WP_Post ) {
			$this->post = $post;
			$this->post_id = $post->ID;
		}

		if ( ! $this->post || $this->post->post_type !== 'mhmb_mentor' ) {
			throw new Exception( 'Invalid mentor post' );
		}
	}

	/**
	 * Get post ID
	 *
	 * @return int
	 */
	public function get_id() {
		return $this->post_id;
	}

	/**
	 * Get post object
	 *
	 * @return WP_Post
	 */
	public function get_post() {
		return $this->post;
	}

	/**
	 * Get mentor title
	 *
	 * @return string
	 */
	public function get_title() {
		return get_the_title( $this->post_id );
	}

	// === Email ===

	/**
	 * Get mentor email
	 *
	 * @return string
	 */
	public function get_email() {
		return get_post_meta( $this->post_id, '_mhmb_mentor_email', true );
	}

	/**
	 * Set mentor email
	 *
	 * @param string $email
	 * @return bool
	 */
	public function set_email( $email ) {
		return update_post_meta( $this->post_id, '_mhmb_mentor_email', sanitize_email( $email ) );
	}

	// === Available Days ===

	/**
	 * Get available days
	 *
	 * @return array Array of day numbers (0=Sunday, 6=Saturday)
	 */
	public function get_available_days() {
		$days = get_post_meta( $this->post_id, '_mhmb_available_days', true );
		return is_array( $days ) ? $days : array();
	}

	/**
	 * Set available days
	 *
	 * @param array $days Array of day numbers (0=Sunday, 6=Saturday)
	 * @return bool
	 */
	public function set_available_days( $days ) {
		$days = is_array( $days ) ? array_map( 'intval', $days ) : array();
		return update_post_meta( $this->post_id, '_mhmb_available_days', $days );
	}

	// === Session Rate ===

	/**
	 * Get session rate
	 *
	 * @return float
	 */
	public function get_session_rate() {
		return (float) get_post_meta( $this->post_id, '_mhmb_session_rate', true );
	}

	/**
	 * Set session rate
	 *
	 * @param float $rate
	 * @return bool
	 */
	public function set_session_rate( $rate ) {
		return update_post_meta( $this->post_id, '_mhmb_session_rate', floatval( $rate ) );
	}

	// === Availability Window ===

	/**
	 * Get availability window start (minimum days in future)
	 *
	 * @return int
	 */
	public function get_availability_start() {
		$start = get_post_meta( $this->post_id, '_mhmb_availability_start', true );
		return $start ? absint( $start ) : 1;
	}

	/**
	 * Set availability window start
	 *
	 * @param int $days
	 * @return bool
	 */
	public function set_availability_start( $days ) {
		return update_post_meta( $this->post_id, '_mhmb_availability_start', max( 1, absint( $days ) ) );
	}

	/**
	 * Get availability window end (maximum days in future)
	 *
	 * @return int
	 */
	public function get_availability_end() {
		$end = get_post_meta( $this->post_id, '_mhmb_availability_end', true );
		return $end ? absint( $end ) : 14;
	}

	/**
	 * Set availability window end
	 *
	 * @param int $days
	 * @return bool
	 */
	public function set_availability_end( $days ) {
		return update_post_meta( $this->post_id, '_mhmb_availability_end', max( 1, absint( $days ) ) );
	}

	// === Individual Days Setting ===

	/**
	 * Check if using individual day schedules
	 *
	 * @return bool
	 */
	public function is_individual_days() {
		return (bool) get_post_meta( $this->post_id, '_mhmb_individual_days', true );
	}

	/**
	 * Set individual days flag
	 *
	 * @param bool $enabled
	 * @return bool
	 */
	public function set_individual_days( $enabled ) {
		return update_post_meta( $this->post_id, '_mhmb_individual_days', (bool) $enabled );
	}

	// === Hours (Common for all days) ===

	/**
	 * Get common hours for all days
	 *
	 * @return array Array of hours with start_time and session_duration
	 */
	public function get_hours() {
		$hours = get_post_meta( $this->post_id, '_mhmb_hours', true );
		return is_array( $hours ) ? $hours : array();
	}

	/**
	 * Set common hours for all days
	 *
	 * @param array $hours Array of hours with start_time and session_duration
	 * @return bool
	 */
	public function set_hours( $hours ) {
		return update_post_meta( $this->post_id, '_mhmb_hours', $hours );
	}

	// === Individual Day Hours ===

	/**
	 * Convert day to meta key format
	 * Accepts both day numbers (0-6) and day names (saturday, sunday, etc.)
	 *
	 * @param string|int $day Day name or number (0=Sunday, 6=Saturday)
	 * @return string Day name in lowercase
	 */
	private function normalize_day( $day ) {
		// If it's a number, convert to day name
		if ( is_numeric( $day ) ) {
			$day_map = array(
				0 => 'sunday',
				1 => 'monday',
				2 => 'tuesday',
				3 => 'wednesday',
				4 => 'thursday',
				5 => 'friday',
				6 => 'saturday',
			);
			$day = isset( $day_map[ (int) $day ] ) ? $day_map[ (int) $day ] : 'sunday';
		}
		return strtolower( $day );
	}

	/**
	 * Get hours for a specific day
	 *
	 * @param string|int $day Day name (saturday, sunday, etc.) or number (0-6)
	 * @return array
	 */
	public function get_day_hours( $day ) {
		$day = $this->normalize_day( $day );
		$meta_key = '_mhmb_' . $day . '_hours';
		$hours = get_post_meta( $this->post_id, $meta_key, true );
		return is_array( $hours ) ? $hours : array();
	}

	/**
	 * Set hours for a specific day
	 *
	 * @param string|int $day Day name (saturday, sunday, etc.) or number (0-6)
	 * @param array $hours Array of hours with start_time and session_duration
	 * @return bool
	 */
	public function set_day_hours( $day, $hours ) {
		$day = $this->normalize_day( $day );
		$meta_key = '_mhmb_' . $day . '_hours';
		return update_post_meta( $this->post_id, $meta_key, $hours );
	}

	// === Stats ===

	/**
	 * Get sessions by status
	 *
	 * @param string $status pending, payment, confirmed, cancelled, completed
	 * @return int
	 */
	public function get_sessions_by_status( $status ) {
		$meta_key = '_mhmb_sessions_' . $status;
		return absint( get_post_meta( $this->post_id, $meta_key, true ) );
	}

	/**
	 * Set sessions count for a status
	 *
	 * @param string $status pending, payment, confirmed, cancelled, completed
	 * @param int $count
	 * @return bool
	 */
	public function set_sessions_by_status( $status, $count ) {
		$meta_key = '_mhmb_sessions_' . $status;
		return update_post_meta( $this->post_id, $meta_key, absint( $count ) );
	}

	/**
	 * Increment sessions count for a status
	 *
	 * @param string $status
	 * @return bool
	 */
	public function increment_sessions_by_status( $status ) {
		$current = $this->get_sessions_by_status( $status );
		return $this->set_sessions_by_status( $status, $current + 1 );
	}

	/**
	 * Decrement sessions count for a status
	 *
	 * @param string $status
	 * @return bool
	 */
	public function decrement_sessions_by_status( $status ) {
		$current = $this->get_sessions_by_status( $status );
		return $this->set_sessions_by_status( $status, max( 0, $current - 1 ) );
	}

	/**
	 * Get all stats
	 *
	 * @return array
	 */
	public function get_all_stats() {
		return array(
			'pending' => $this->get_sessions_by_status( 'pending' ),
			'payment' => $this->get_sessions_by_status( 'payment' ),
			'confirmed' => $this->get_sessions_by_status( 'confirmed' ),
			'cancelled' => $this->get_sessions_by_status( 'cancelled' ),
			'completed' => $this->get_sessions_by_status( 'completed' ),
		);
	}

	/**
	 * Static helper to get mentor by ID
	 *
	 * @param int $post_id
	 * @return MHMB_Mentor|null
	 */
	public static function get_mentor( $post_id ) {
		try {
			return new self( $post_id );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * Static helper to get mentor by email
	 *
	 * @param string $email
	 * @return MHMB_Mentor|null
	 */
	public static function get_mentor_by_email( $email ) {
		$args = array(
			'post_type' => 'mhmb_mentor',
			'posts_per_page' => 1,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- single bounded lookup by the mentor's unique email; no custom table exists for this.
			'meta_query' => array(
				array(
					'key' => '_mhmb_mentor_email',
					'value' => sanitize_email( $email ),
					'compare' => '='
				)
			)
		);

		$query = new WP_Query( $args );

		if ( $query->have_posts() ) {
			return new self( $query->posts[0] );
		}

		return null;
	}
}
