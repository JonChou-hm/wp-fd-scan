<?php
/**
 * Event Countdown Sidebar Widget
 *
 * Uses zozo_eb_get_countdown_display() so recurring series count down to the
 * current/next occurrence (not the original series start).
 */

namespace Zeventra\WP_Sidebar\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Widget;

class Event_Countdown extends WP_Widget {

	public function __construct() {

		parent::__construct(
			'zozo_event_countdown_widget',
			esc_html__( 'Zeventra – Countdown', 'zeventra' ),
			[
				'description' => esc_html__(
					'Shows event countdown timer.',
					'zeventra'
				),
			]
		);
	}

	public function widget( $args, $instance ) {

		if ( ! is_singular( 'zozo_event' ) ) {
			return;
		}

		$post_id = get_the_ID();
		if ( ! $post_id ) {
			return;
		}

		$display = function_exists( 'zozo_eb_get_countdown_display' )
			? zozo_eb_get_countdown_display( $post_id )
			: array(
				'state'          => 'ended',
				'start_iso'      => '',
				'end_iso'        => '',
				'next_start_iso' => '',
				'next_end_iso'   => '',
				'ongoing_label'  => __( 'Event Ongoing', 'zeventra' ),
				'ended_label'    => __( 'Event Ended', 'zeventra' ),
			);

		$state = isset( $display['state'] ) ? (string) $display['state'] : 'ended';
		if ( ! in_array( $state, array( 'upcoming', 'ongoing', 'ended' ), true ) ) {
			$state = 'ended';
		}

		if ( 'upcoming' === $state && empty( $display['start_iso'] ) ) {
			return;
		}

		$is_ended   = ( 'ended' === $state );
		$is_ongoing = ( 'ongoing' === $state );
		$wrap_class = 'zozo-event-countdown zozo-countdown';
		if ( $is_ended || $is_ongoing ) {
			$wrap_class .= ' zozo-countdown-ended';
		}

		echo wp_kses_post( $args['before_widget'] );

		echo wp_kses_post( $args['before_title'] );
		echo esc_html__( 'Event Countdown', 'zeventra' );
		echo wp_kses_post( $args['after_title'] );
		?>

		<div class="<?php echo esc_attr( $wrap_class ); ?>"
			data-date="<?php echo esc_attr( isset( $display['start_iso'] ) ? $display['start_iso'] : '' ); ?>"
			data-end-at="<?php echo esc_attr( isset( $display['end_iso'] ) ? $display['end_iso'] : '' ); ?>"
			data-next-date="<?php echo esc_attr( isset( $display['next_start_iso'] ) ? $display['next_start_iso'] : '' ); ?>"
			data-next-end-at="<?php echo esc_attr( isset( $display['next_end_iso'] ) ? $display['next_end_iso'] : '' ); ?>"
			data-state="<?php echo esc_attr( $state ); ?>"
			data-ended="<?php echo esc_attr( $is_ended ? '1' : '0' ); ?>"
			data-ongoing="<?php echo esc_attr( isset( $display['ongoing_label'] ) ? $display['ongoing_label'] : __( 'Event Ongoing', 'zeventra' ) ); ?>"
			data-end="<?php echo esc_attr( isset( $display['ended_label'] ) ? $display['ended_label'] : __( 'Event Ended', 'zeventra' ) ); ?>">

			<?php if ( $is_ongoing || $is_ended ) : ?>
				<div class="zozo-eb-event-ended-notice" role="status">
					<span class="zozo-eb-event-ended-icon" aria-hidden="true">
						<i class="fa-solid fa-triangle-exclamation"></i>
					</span>
					<span class="zozo-eb-event-ended-text">
						<?php
						echo esc_html(
							$is_ongoing
								? ( isset( $display['ongoing_label'] ) ? $display['ongoing_label'] : __( 'Event Ongoing', 'zeventra' ) )
								: ( isset( $display['ended_label'] ) ? $display['ended_label'] : __( 'Event Ended', 'zeventra' ) )
						);
						?>
					</span>
				</div>
			<?php else : ?>
				<div class="count-box">
					<span class="count-num days">00</span>
					<span class="count-label"><?php esc_html_e( 'Days', 'zeventra' ); ?></span>
				</div>

				<div class="count-box">
					<span class="count-num hours">00</span>
					<span class="count-label"><?php esc_html_e( 'Hours', 'zeventra' ); ?></span>
				</div>

				<div class="count-box">
					<span class="count-num minutes">00</span>
					<span class="count-label"><?php esc_html_e( 'Min', 'zeventra' ); ?></span>
				</div>

				<div class="count-box">
					<span class="count-num seconds">00</span>
					<span class="count-label"><?php esc_html_e( 'Sec', 'zeventra' ); ?></span>
				</div>
			<?php endif; ?>

		</div>

		<?php

		echo wp_kses_post( $args['after_widget'] );
	}
}

/**
 * Register the sidebar widget.
 */
add_action( 'widgets_init', function () {
	register_widget( 'Zeventra\WP_Sidebar\Widgets\Event_Countdown' );
} );
