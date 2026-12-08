<?php
/**
 * QR check-in schedule validation and public result UI.
 *
 * Shared by attendee/booking public endpoints and staff AJAX.
 *
 * @package Zeventra
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Zeventra_EB_QR_Checkin_Result' ) ) {

	/**
	 * Schedule window + branded check-in result pages.
	 */
	class Zeventra_EB_QR_Checkin_Result {

		/**
		 * Current Unix timestamp for schedule checks (WP timezone via current_time).
		 *
		 * Filterable for tests: `zozo_eb_checkin_now`.
		 *
		 * @return int
		 */
		public static function now_timestamp() {
			$now = (int) current_time( 'timestamp' );

			/**
			 * Override check-in "now" for tests or controlled clocks.
			 *
			 * @param int $now Unix timestamp in site timezone semantics.
			 */
			return (int) apply_filters( 'zozo_eb_checkin_now', $now );
		}

		/**
		 * Resolve the occurrence date (Y-m-d) for a booking ticket.
		 *
		 * Uses `_zozo_booking_selected_date` when present (recurring / dated
		 * bookings); otherwise falls back to the event start date. Does not
		 * invent an occurrence when neither is available.
		 *
		 * @param int $event_id   Event ID.
		 * @param int $booking_id Booking ID.
		 * @return string Y-m-d or empty.
		 */
		public static function resolve_occurrence_date( $event_id, $booking_id = 0 ) {
			$event_id   = absint( $event_id );
			$booking_id = absint( $booking_id );

			$selected = '';
			if ( $booking_id ) {
				$selected = sanitize_text_field(
					(string) get_post_meta( $booking_id, '_zozo_booking_selected_date', true )
				);
			}

			if ( '' !== $selected ) {
				return $selected;
			}

			if ( ! $event_id ) {
				return '';
			}

			return sanitize_text_field(
				(string) get_post_meta( $event_id, '_zozo_start_date', true )
			);
		}

		/**
		 * Build the inclusive-start / exclusive-end window for check-in.
		 *
		 * Recurring tickets: occurrence start = selected date + series start time;
		 * end = start + series duration (template start→end span).
		 *
		 * Non-recurring without selected date: event start_date/time → end_date/time.
		 *
		 * @param int $event_id   Event ID.
		 * @param int $booking_id Booking ID (for selected occurrence date).
		 * @return array{ok:bool,start:int,end:int,occurrence_date:string,reason:string}
		 */
		public static function get_checkin_window( $event_id, $booking_id = 0 ) {
			$event_id   = absint( $event_id );
			$booking_id = absint( $booking_id );

			$result = array(
				'ok'               => false,
				'start'            => 0,
				'end'              => 0,
				'occurrence_date'  => '',
				'reason'           => 'missing_schedule',
			);

			if ( ! $event_id || 'zozo_event' !== get_post_type( $event_id ) ) {
				$result['reason'] = 'invalid_event';
				return $result;
			}

			$occurrence_date = self::resolve_occurrence_date( $event_id, $booking_id );
			$result['occurrence_date'] = $occurrence_date;

			if ( '' === $occurrence_date ) {
				return $result;
			}

			$start_time = (string) get_post_meta( $event_id, '_zozo_start_time', true );
			$end_time   = (string) get_post_meta( $event_id, '_zozo_end_time', true );
			$end_date   = (string) get_post_meta( $event_id, '_zozo_end_date', true );
			$start_date = (string) get_post_meta( $event_id, '_zozo_start_date', true );

			if ( ! function_exists( 'zozo_eb_parse_event_datetime' ) ) {
				$result['reason'] = 'parser_unavailable';
				return $result;
			}

			$start_ts = zozo_eb_parse_event_datetime( $occurrence_date, $start_time, false );
			if ( ! $start_ts ) {
				$result['reason'] = 'invalid_start';
				return $result;
			}

			$end_ts   = false;
			$ctx      = function_exists( 'zozo_eb_get_series_context' )
				? zozo_eb_get_series_context( $event_id )
				: array( 'ok' => false );
			$selected = $booking_id
				? (string) get_post_meta( $booking_id, '_zozo_booking_selected_date', true )
				: '';

			/*
			 * Selected occurrence (typical recurring booking): start on selected
			 * day at series start time; end = start + template duration.
			 */
			if ( '' !== $selected && ! empty( $ctx['ok'] ) && (int) $ctx['duration'] > 0 ) {
				$end_ts = $start_ts + (int) $ctx['duration'];
			} elseif ( '' !== $selected ) {
				// Selected day without usable duration — same-day end time.
				$end_ts = zozo_eb_parse_event_datetime( $occurrence_date, $end_time, true );
			} else {
				// Full event span (non-dated booking / single event).
				$span_end = $end_date ? $end_date : ( $start_date ? $start_date : $occurrence_date );
				$end_ts   = zozo_eb_parse_event_datetime( $span_end, $end_time, true );
			}

			if ( ! $end_ts ) {
				$result['reason'] = 'invalid_end';
				return $result;
			}

			// Overnight / zero-length fallback: use series duration when available.
			if ( $end_ts <= $start_ts && ! empty( $ctx['ok'] ) && (int) $ctx['duration'] > 0 ) {
				$end_ts = $start_ts + (int) $ctx['duration'];
			}

			// Still zero/negative: treat as same-instant end (exclusive → never open).
			if ( $end_ts <= $start_ts ) {
				$end_ts = $start_ts;
			}

			$result['ok']     = true;
			$result['start']  = (int) $start_ts;
			$result['end']    = (int) $end_ts;
			$result['reason'] = '';
			return $result;
		}

		/**
		 * Evaluate whether check-in is allowed now.
		 *
		 * Boundary: start inclusive, end exclusive.
		 * When schedule cannot be resolved, returns status `unknown` (caller
		 * may allow to preserve legacy events without date meta).
		 *
		 * @param int      $event_id   Event ID.
		 * @param int      $booking_id Booking ID.
		 * @param int|null $now        Optional Unix timestamp override.
		 * @return array{status:string,code:string,start:int,end:int,now:int,occurrence_date:string}
		 */
		public static function evaluate_schedule( $event_id, $booking_id = 0, $now = null ) {
			$now    = null === $now ? self::now_timestamp() : (int) $now;
			$window = self::get_checkin_window( $event_id, $booking_id );

			$base = array(
				'status'          => 'unknown',
				'code'            => 'schedule_unknown',
				'start'           => (int) $window['start'],
				'end'             => (int) $window['end'],
				'now'             => $now,
				'occurrence_date' => (string) $window['occurrence_date'],
			);

			if ( empty( $window['ok'] ) ) {
				return $base;
			}

			if ( $now < (int) $window['start'] ) {
				$base['status'] = 'not_started';
				$base['code']   = 'event_not_started';
				return $base;
			}

			if ( $now >= (int) $window['end'] ) {
				$base['status'] = 'ended';
				$base['code']   = 'event_ended';
				return $base;
			}

			$base['status'] = 'open';
			$base['code']   = 'open';
			return $base;
		}

		/**
		 * Whether a new check-in may be recorded for this schedule.
		 *
		 * Unknown schedule remains allowed (safest compatible with undated events).
		 *
		 * @param array $evaluation From evaluate_schedule().
		 * @return bool
		 */
		public static function is_schedule_open( $evaluation ) {
			$status = isset( $evaluation['status'] ) ? (string) $evaluation['status'] : 'unknown';
			return in_array( $status, array( 'open', 'unknown' ), true );
		}

		/**
		 * Localized heading + message for a result state.
		 *
		 * @param string $state success|already|not_started|ended|unable.
		 * @return array{heading:string,message:string}
		 */
		public static function get_state_copy( $state ) {
			switch ( $state ) {
				case 'success':
					return array(
						'heading' => __( 'Check-In Successful', 'zeventra' ),
						'message' => __( 'This ticket has been checked in successfully. Enjoy the event!', 'zeventra' ),
					);
				case 'already':
					return array(
						'heading' => __( 'Already Checked In', 'zeventra' ),
						'message' => __( 'This ticket has already been checked in.', 'zeventra' ),
					);
				case 'not_started':
					return array(
						'heading' => __( 'Event Not Started', 'zeventra' ),
						'message' => __( 'This event has not started yet. Please check in during the scheduled event time.', 'zeventra' ),
					);
				case 'ended':
					return array(
						'heading' => __( 'Event Ended', 'zeventra' ),
						'message' => __( 'This event has ended. Check-in is no longer available.', 'zeventra' ),
					);
				case 'unable':
				default:
					return array(
						'heading' => __( 'Unable to Check In', 'zeventra' ),
						'message' => __( 'We could not complete check-in for this ticket. Please contact event staff for help.', 'zeventra' ),
					);
			}
		}

		/**
		 * Map schedule evaluation to a UI state (or empty if open/unknown).
		 *
		 * @param array $evaluation From evaluate_schedule().
		 * @return string not_started|ended|'' .
		 */
		public static function schedule_ui_state( $evaluation ) {
			$status = isset( $evaluation['status'] ) ? (string) $evaluation['status'] : '';
			if ( 'not_started' === $status ) {
				return 'not_started';
			}
			if ( 'ended' === $status ) {
				return 'ended';
			}
			return '';
		}

		/**
		 * Inline ticket icon SVG (decorative).
		 *
		 * @param string $tone success|warning|danger|neutral.
		 * @return string
		 */
		private static function ticket_icon_svg( $tone = 'neutral' ) {
			$colors = array(
				'success' => array( '#166534', '#dcfce7' ),
				'warning' => array( '#9a3412', '#ffedd5' ),
				'danger'  => array( '#991b1b', '#fee2e2' ),
				'neutral' => array( '#1e3a5f', '#e8eef7' ),
			);
			$pair   = isset( $colors[ $tone ] ) ? $colors[ $tone ] : $colors['neutral'];
			$fg     = $pair[0];
			$bg     = $pair[1];

			return '<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64" aria-hidden="true" focusable="false">'
				. '<rect x="4" y="4" width="56" height="56" rx="16" fill="' . esc_attr( $bg ) . '"/>'
				. '<path fill="' . esc_attr( $fg ) . '" d="M18 22c0-2.2 1.8-4 4-4h20c2.2 0 4 1.8 4 4v6c-2.2 0-4 1.8-4 4s1.8 4 4 4v6c0 2.2-1.8 4-4 4H22c-2.2 0-4-1.8-4-4v-6c2.2 0 4-1.8 4-4s-1.8-4-4-4v-6zm10 2v4h4v-4h-4zm0 8v4h4v-4h-4zm0 8v4h4v-4h-4z"/>'
				. '</svg>';
		}

		/**
		 * Tone class for a UI state.
		 *
		 * @param string $state State key.
		 * @return string
		 */
		private static function state_tone( $state ) {
			switch ( $state ) {
				case 'success':
					return 'success';
				case 'already':
				case 'not_started':
					return 'warning';
				case 'ended':
				case 'unable':
				default:
					return 'danger';
			}
		}

		/**
		 * Build branded HTML for a check-in result.
		 *
		 * @param string $state   success|already|not_started|ended|unable.
		 * @param array  $args    Optional: message (override), detail, event_title.
		 * @return string
		 */
		public static function build_result_html( $state, $args = array() ) {
			$copy    = self::get_state_copy( $state );
			$heading = $copy['heading'];
			$message = isset( $args['message'] ) && '' !== (string) $args['message']
				? (string) $args['message']
				: $copy['message'];
			$detail  = isset( $args['detail'] ) ? (string) $args['detail'] : '';
			$title   = isset( $args['event_title'] ) ? (string) $args['event_title'] : '';
			$tone    = self::state_tone( $state );

			ob_start();
			?>
			<!DOCTYPE html>
			<html <?php language_attributes(); ?>>
			<head>
				<meta charset="<?php bloginfo( 'charset' ); ?>">
				<meta name="viewport" content="width=device-width, initial-scale=1">
				<meta name="robots" content="noindex,nofollow">
				<title><?php echo esc_html( $heading ); ?></title>
				<style>
					html,body{margin:0;padding:0;background:#eef2f7;color:#1e293b;
						font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;}
					.zeb-ci{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px 16px;box-sizing:border-box;}
					.zeb-ci-card{width:100%;max-width:420px;background:#fff;border-radius:16px;
						box-shadow:0 10px 30px rgba(15,23,42,.08);padding:32px 24px;text-align:center;
						border-top:4px solid #2271b1;}
					.zeb-ci-card.is-success{border-top-color:#16a34a;}
					.zeb-ci-card.is-warning{border-top-color:#ea580c;}
					.zeb-ci-card.is-danger{border-top-color:#dc2626;}
					.zeb-ci-icon{margin:0 0 18px;}
					.zeb-ci-brand{margin:0 0 8px;font-size:11px;font-weight:700;letter-spacing:.14em;
						text-transform:uppercase;color:#64748b;}
					.zeb-ci-heading{margin:0 0 12px;font-size:22px;line-height:1.3;color:#0f172a;}
					.zeb-ci-msg{margin:0 0 10px;font-size:15px;line-height:1.6;color:#334155;}
					.zeb-ci-detail{margin:0;font-size:13px;line-height:1.5;color:#64748b;}
					.zeb-ci-event{margin:16px 0 0;padding-top:14px;border-top:1px solid #e2e8f0;
						font-size:13px;font-weight:600;color:#172b4d;word-break:break-word;}
				</style>
			</head>
			<body>
				<main class="zeb-ci" role="main">
					<div class="zeb-ci-card is-<?php echo esc_attr( $tone ); ?>">
						<div class="zeb-ci-icon"><?php echo self::ticket_icon_svg( $tone ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG with escaped attrs. ?></div>
						<p class="zeb-ci-brand"><?php echo esc_html__( 'Ticket Check-In', 'zeventra' ); ?></p>
						<h1 class="zeb-ci-heading"><?php echo esc_html( $heading ); ?></h1>
						<p class="zeb-ci-msg"><?php echo esc_html( $message ); ?></p>
						<?php if ( '' !== $detail ) : ?>
							<p class="zeb-ci-detail"><?php echo esc_html( $detail ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== $title ) : ?>
							<p class="zeb-ci-event"><?php echo esc_html( $title ); ?></p>
						<?php endif; ?>
					</div>
				</main>
			</body>
			</html>
			<?php
			return (string) ob_get_clean();
		}

		/**
		 * Render a check-in result page and exit.
		 *
		 * Outputs a full HTML document directly (does not use wp_die's
		 * error-page chrome, which made prior check-in screens look like
		 * access-denied failures).
		 *
		 * @param string $state   UI state.
		 * @param array  $args    build_result_html args + response code.
		 * @return void
		 */
		public static function render_and_exit( $state, $args = array() ) {
			$response = isset( $args['response'] ) ? absint( $args['response'] ) : 200;
			if ( ! $response ) {
				$response = 200;
			}

			status_header( $response );
			nocache_headers();
			if ( ! headers_sent() ) {
				header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
			}

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- build_result_html escapes content.
			echo self::build_result_html( $state, $args );
			exit;
		}
	}
}
