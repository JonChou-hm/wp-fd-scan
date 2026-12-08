<?php

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Booking data layer class
 * Handles all booking-related data operations
 */
class MHMB_Booking {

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

		if ( ! $this->post || $this->post->post_type !== 'mhmb_booking' ) {
			throw new Exception( 'Invalid booking post' );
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
	 * Get booking title
	 *
	 * @return string
	 */
	public function get_title() {
		return get_the_title( $this->post_id );
	}

	// === Mentor ===

	/**
	 * Get mentor post ID
	 *
	 * @return int
	 */
	public function get_mentor_id() {
		return absint( get_post_meta( $this->post_id, '_mhmb_mentor', true ) );
	}

	/**
	 * Get mentor object
	 *
	 * @return MHMB_Mentor|null
	 */
	public function get_mentor() {
		$mentor_id = $this->get_mentor_id();
		if ( ! $mentor_id ) {
			return null;
		}

		return MHMB_Mentor::get_mentor( $mentor_id );
	}

	/**
	 * Set mentor
	 *
	 * @param int $mentor_id
	 * @return bool
	 */
	public function set_mentor( $mentor_id ) {
		return update_post_meta( $this->post_id, '_mhmb_mentor', absint( $mentor_id ) );
	}

	// === User Details ===

	/**
	 * Get customer name
	 *
	 * @return string
	 */
	public function get_name() {
		return get_post_meta( $this->post_id, '_mhmb_name', true );
	}

	/**
	 * Set customer name
	 *
	 * @param string $name
	 * @return bool
	 */
	public function set_name( $name ) {
		return update_post_meta( $this->post_id, '_mhmb_name', sanitize_text_field( $name ) );
	}

	/**
	 * Get customer email
	 *
	 * @return string
	 */
	public function get_email() {
		return get_post_meta( $this->post_id, '_mhmb_email', true );
	}

	/**
	 * Set customer email
	 *
	 * @param string $email
	 * @return bool
	 */
	public function set_email( $email ) {
		return update_post_meta( $this->post_id, '_mhmb_email', sanitize_email( $email ) );
	}

	/**
	 * Get customer phone number
	 *
	 * @return string
	 */
	public function get_phone_number() {
		return get_post_meta( $this->post_id, '_mhmb_phone_number', true );
	}

	/**
	 * Set customer phone number
	 *
	 * @param string $phone
	 * @return bool
	 */
	public function set_phone_number( $phone ) {
		return update_post_meta( $this->post_id, '_mhmb_phone_number', sanitize_text_field( $phone ) );
	}

	// === Session Details ===

	/**
	 * Get start time
	 *
	 * @return string MySQL datetime format (Y-m-d H:i:s)
	 */
	public function get_start_time() {
		return get_post_meta( $this->post_id, '_mhmb_start_time', true );
	}

	/**
	 * Set start time
	 *
	 * @param string $datetime MySQL datetime format (Y-m-d H:i:s)
	 * @return bool
	 */
	public function set_start_time( $datetime ) {
		return update_post_meta( $this->post_id, '_mhmb_start_time', $datetime );
	}

	/**
	 * Get end time
	 *
	 * @return string MySQL datetime format (Y-m-d H:i:s)
	 */
	public function get_end_time() {
		return get_post_meta( $this->post_id, '_mhmb_end_time', true );
	}

	/**
	 * Set end time
	 *
	 * @param string $datetime MySQL datetime format (Y-m-d H:i:s)
	 * @return bool
	 */
	public function set_end_time( $datetime ) {
		return update_post_meta( $this->post_id, '_mhmb_end_time', $datetime );
	}

	/**
	 * Get booking status
	 *
	 * @return string pending|payment|confirmed|cancelled|completed
	 */
	public function get_status() {
		$status = get_post_meta( $this->post_id, '_mhmb_status', true );
		return $status ? $status : 'pending';
	}

	/**
	 * Set booking status
	 *
	 * @param string $status pending|payment|confirmed|cancelled|completed
	 * @return bool
	 */
	public function set_status( $status ) {
		$valid_statuses = array( 'pending', 'payment', 'confirmed', 'cancelled', 'completed' );

		if ( ! in_array( $status, $valid_statuses, true ) ) {
			return false;
		}

		$old_status = $this->get_status();
		$result = update_post_meta( $this->post_id, '_mhmb_status', $status );

		// Update mentor stats if status changed
		if ( $result && $old_status !== $status ) {
			$this->update_mentor_stats( $old_status, $status );
		}

		return $result;
	}

	/**
	 * Update mentor stats when booking status changes
	 *
	 * @param string $old_status
	 * @param string $new_status
	 * @return void
	 */
	private function update_mentor_stats( $old_status, $new_status ) {
		$mentor = $this->get_mentor();

		if ( ! $mentor ) {
			return;
		}

		// Decrement old status count
		if ( $old_status && $old_status !== 'pending' ) {
			$mentor->decrement_sessions_by_status( $old_status );
		}

		// Increment new status count
		if ( $new_status ) {
			$mentor->increment_sessions_by_status( $new_status );
		}
	}

	/**
	 * Get all booking data as array
	 *
	 * @return array
	 */
	public function get_data() {
		return array(
			'id' => $this->get_id(),
			'title' => $this->get_title(),
			'mentor_id' => $this->get_mentor_id(),
			'name' => $this->get_name(),
			'email' => $this->get_email(),
			'phone_number' => $this->get_phone_number(),
			'start_time' => $this->get_start_time(),
			'end_time' => $this->get_end_time(),
			'status' => $this->get_status(),
		);
	}

	/**
	 * Static helper to get booking by ID
	 *
	 * @param int $post_id
	 * @return MHMB_Booking|null
	 */
	public static function get_booking( $post_id ) {
		try {
			return new self( $post_id );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * Static helper to create a new booking
	 *
	 * @param array $data Booking data
	 * @return MHMB_Booking|WP_Error
	 */
	public static function create( $data ) {
		$defaults = array(
			'title' => '',
			'mentor_id' => 0,
			'name' => '',
			'email' => '',
			'phone_number' => '',
			'start_time' => '',
			'end_time' => '',
			'status' => 'pending',
		);

		$data = wp_parse_args( $data, $defaults );

		// Create the post
		$post_id = wp_insert_post( array(
			'post_type' => 'mhmb_booking',
			'post_title' => $data['title'] ?: sprintf(
				'Booking - %s - %s',
				$data['name'],
				$data['start_time']
			),
			'post_status' => 'publish',
		) );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// Create booking object
		$booking = new self( $post_id );

		// Set all meta data
		$booking->set_mentor( $data['mentor_id'] );
		$booking->set_name( $data['name'] );
		$booking->set_email( $data['email'] );
		$booking->set_phone_number( $data['phone_number'] );
		$booking->set_start_time( $data['start_time'] );
		$booking->set_end_time( $data['end_time'] );
		$booking->set_status( $data['status'] );

		return $booking;
	}

	/**
	 * Delete booking
	 *
	 * @param bool $force_delete
	 * @return bool
	 */
	public function delete( $force_delete = false ) {
		// Update mentor stats before deleting
		$status = $this->get_status();
		$mentor = $this->get_mentor();

		if ( $mentor && $status ) {
			$mentor->decrement_sessions_by_status( $status );
		}

		$result = wp_delete_post( $this->post_id, $force_delete );

		return (bool) $result;
	}
}
