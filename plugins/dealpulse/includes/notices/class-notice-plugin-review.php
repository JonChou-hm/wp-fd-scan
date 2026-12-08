<?php
/**
 * Plugin review request notice (scheduled + days since install).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ask for a WordPress.org review during a timed deal window.
 */
class WPEXT_Dealpulse_Notice_Plugin_Review extends WPEXT_Dealpulse_Notice {

	/**
	 * @var mixed Summary.
	 */
	protected $type        = 'info';
	/**
	 * @var mixed Summary.
	 */
	protected $priority    = 25;
	/**
	 * @var mixed Summary.
	 */
	protected $dismissible = true;
	/**
	 * @var mixed Summary.
	 */
	protected $dismiss_key = 'notice_plugin_review';
	/**
	 * @var mixed Summary.
	 */
	protected $group       = 'getting_started';

	/**
	 * Summary.
	 * @return string
	 */
	public function get_id() {
		return 'plugin_review_request';
	}

	/**
	 * Summary.
	 * @return string
	 */
	public function get_title() {
		return __( 'Enjoying the plugin?', 'dealpulse' );
	}

	/**
	 * Summary.
	 * @return string
	 */
	public function get_message() {
		return __( 'If this plugin helps your store, please leave a quick review on WordPress.org. It helps us improve and supports future updates.', 'dealpulse' );
	}

	/**
	 * Show after 14 days, during the first week of each month (review deal).
	 *
	 * @return array<string, mixed>
	 */
	public function get_schedule() {
		$defaults = array(
			'min_days_since_install' => 14,
			'max_days_since_install' => 90,
			'recur'                  => 'monthly',
			'day_start'              => 1,
			'day_end'                => 7,
		);

		/**
		 * Plugin review notice schedule.
		 *
		 * Override with absolute dates, e.g.:
		 * Array(
		 *     'start' => '2026-06-01 00:00:00',
		 *     'end'   => '2026-06-07 23:59:59',
		 *     'min_days_since_install' => 14,
		 * )
		 *
		 * @param array<string, mixed> $schedule Schedule definition.
		 */
		return apply_filters( 'wpext_dealpulse_review_notice_schedule', $defaults );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public function condition() {
		if ( ! $this->passes_schedule() ) {
			return false;
		}

		return true;
	}

	/**
	 * Summary.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_actions() {
		$review_url = apply_filters(
			'wpext_dealpulse_plugin_review_url',
			'https://wordpress.org/support/plugin/dealpulse/reviews/#new-post'
		);

		return array(
			array(
				'text'    => __( 'Leave a review', 'dealpulse' ),
				'type'    => 'link',
				'url'     => $review_url,
				'variant' => 'primary',
			),
			array(
				'text'    => __( 'Maybe later', 'dealpulse' ),
				'type'    => 'dismiss',
				'variant' => 'secondary',
			),
		);
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public function blocks_editing() {
		return false;
	}
}
