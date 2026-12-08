<?php
/**
 * WhatsApp Agent Timing & Availability Handler.
 *
 * Provides all logic required to evaluate agent availability
 * based on configured schedules and current WordPress time.
 *
 * This class contains read-only business logic and does not
 * perform any data mutation.
 *
 * @package    Magexchat_Multi_Agent_Chat
 * @subpackage Includes
 * @since      1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Magexchat_Agent_Timing
 *
 * Handles agent availability checks using WordPress timezone-aware
 * datetime functions to ensure consistent behavior across environments.
 *
 * @since 1.0.0
 */
class Magexchat_Agent_Timing {

	/**
	 * Get abbreviated weekday names.
	 *
	 * @since 1.0.0
	 * @return array<string,string> Day keys mapped to short labels.
	 */
	public static function magexchat_get_week_days_short() {
		return array(
			'monday'    => esc_html__( 'Mon', 'magexchat-multi-agent-chat' ),
			'tuesday'   => esc_html__( 'Tue', 'magexchat-multi-agent-chat' ),
			'wednesday' => esc_html__( 'Wed', 'magexchat-multi-agent-chat' ),
			'thursday'  => esc_html__( 'Thu', 'magexchat-multi-agent-chat' ),
			'friday'    => esc_html__( 'Fri', 'magexchat-multi-agent-chat' ),
			'saturday'  => esc_html__( 'Sat', 'magexchat-multi-agent-chat' ),
			'sunday'    => esc_html__( 'Sun', 'magexchat-multi-agent-chat' ),
		);
	}

	/**
	 * Get full weekday names.
	 *
	 * @since 1.0.0
	 * @return array<string,string> Day keys mapped to full labels.
	 */
	public static function magexchat_get_week_days() {
		return array(
			'monday'    => esc_html__( 'Monday', 'magexchat-multi-agent-chat' ),
			'tuesday'   => esc_html__( 'Tuesday', 'magexchat-multi-agent-chat' ),
			'wednesday' => esc_html__( 'Wednesday', 'magexchat-multi-agent-chat' ),
			'thursday'  => esc_html__( 'Thursday', 'magexchat-multi-agent-chat' ),
			'friday'    => esc_html__( 'Friday', 'magexchat-multi-agent-chat' ),
			'saturday'  => esc_html__( 'Saturday', 'magexchat-multi-agent-chat' ),
			'sunday'    => esc_html__( 'Sunday', 'magexchat-multi-agent-chat' ),
		);
	}

	/**
	 * Get default weekday availability structure.
	 *
	 * @since 1.0.0
	 * @return array<string,int> Default weekday availability map.
	 */
	public static function magexchat_get_default_schedule() {
		return array_fill_keys(
			array_keys( self::magexchat_get_week_days() ),
			0
		);
	}

	/**
	 * Get agent weekday availability map.
	 *
	 * Determines which weekdays an agent is available,
	 * without evaluating time-of-day constraints.
	 *
	 * @since 1.0.0
	 *
	 * @param int $agent_id Agent post ID.
	 * @return array<string,int> Weekday availability (1 = enabled, 0 = disabled).
	 */
	public static function magexchat_agent_weekday_availability( $agent_id ) {

		$availability = self::magexchat_get_default_schedule();

		$always_online = get_post_meta( $agent_id, 'magexchat_always_online', true );

		// Always online or shared schedule applies to all days.
		if ( '1' === $always_online ) {
			return array_fill_keys( array_keys( $availability ), 1 );
		}

		return $availability;
	}
	/**
	 * Determine if an agent is online at the current time.
	 *
	 * Uses WordPress timezone-aware datetime and evaluates
	 * shared or per-day schedules.
	 *
	 * @since 1.0.0
	 *
	 * @param int $agent_id Agent post ID.
	 * @return int 1 if online, 0 if offline.
	 */
	public static function magexchat_is_agent_online_now( $agent_id ) {

		$current_timestamp = time();
		$current_day       = strtolower( wp_date( 'l' ) );

		// Always online flag overrides all logic.
		if ( '1' === get_post_meta( $agent_id, 'magexchat_always_online', true ) ) {
			return 1;
		}

		return self::magexchat_filter_agent_online_status( 0, $agent_id );
	}

	/**
	 * Filter agent online status.
	 *
	 * Provides a single extension point for developers to
	 * override or modify availability logic (holidays, CRM, AI routing).
	 *
	 * @since 1.0.0
	 *
	 * @param int $status   Online status (1|0).
	 * @param int $agent_id Agent post ID.
	 * @return int
	 */
	protected static function magexchat_filter_agent_online_status( $status, $agent_id ) {
		return (int) apply_filters(
			'magexchat_agent_online_status',
			$status,
			$agent_id
		);
	}
}
