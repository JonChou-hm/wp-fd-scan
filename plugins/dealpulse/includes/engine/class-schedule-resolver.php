<?php
/**
 * Resolves deal schedule windows.
 *
 * DealPulse runs one-time deals. Schedule types registered by an add-on
 * provide their own window and status through the filters below.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedule resolver.
 */
class WPEXT_Dealpulse_Schedule_Resolver {

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal row.
	 * @return bool
	 */
	public static function is_running( $deal ) {
		if ( empty( $deal ) || 'active' !== ( $deal['status'] ?? '' ) ) {
			return false;
		}

		return 'running' === self::get_display_status( $deal );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal.
	 * @return string Occurrence key for counters.
	 */
	public static function get_occurrence_key( $deal ) {
		if ( self::is_addon_type( $deal ) ) {
			/**
			 * Filter the counter occurrence key for a schedule type registered by an add-on.
			 *
			 * @param string|null          $key  Occurrence key, or null to use the fixed window key.
			 * @param array<string, mixed> $deal Deal.
			 */
			$key = apply_filters( 'wpext_dealpulse_schedule_occurrence_key', null, $deal );
			if ( is_string( $key ) && '' !== $key ) {
				return $key;
			}
		}

		return 'fixed_' . ( $deal['start_at'] ?? '' ) . '_' . ( $deal['end_at'] ?? '' );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal.
	 * @return array{start: string, end: string}|null
	 */
	public static function get_active_window( $deal ) {
		if ( self::is_addon_type( $deal ) ) {
			/**
			 * Filter the active window for a schedule type registered by an add-on.
			 *
			 * @param array{start: string, end: string}|null $window Active window, or null when not running.
			 * @param array<string, mixed>                   $deal   Deal.
			 */
			$window = apply_filters( 'wpext_dealpulse_schedule_active_window', null, $deal );
			return is_array( $window ) ? $window : null;
		}

		return array(
			'start' => self::resolve_deal_start_at( $deal ),
			'end'   => self::resolve_deal_end_at( $deal ),
		);
	}

	/**
	 * Deal status from store time.
	 *
	 * @param array<string, mixed> $deal Deal row.
	 * @return string inactive|scheduled|running|finished
	 */
	public static function get_display_status( $deal ) {
		if ( empty( $deal ) || 'active' !== ( $deal['status'] ?? '' ) ) {
			return 'inactive';
		}

		if ( self::is_addon_type( $deal ) ) {
			/**
			 * Filter the display status for a schedule type registered by an add-on.
			 *
			 * Without an add-on that handles the type, the deal stays inactive.
			 *
			 * @param string               $status inactive|scheduled|running|finished.
			 * @param array<string, mixed> $deal   Deal.
			 */
			$status = sanitize_key( (string) apply_filters( 'wpext_dealpulse_schedule_display_status', 'inactive', $deal ) );
			return in_array( $status, array( 'inactive', 'scheduled', 'running', 'finished' ), true ) ? $status : 'inactive';
		}

		return self::get_fixed_timing_status( $deal );
	}

	/**
	 * Whether the deal uses a schedule type other than the built-in one-time type.
	 *
	 * @param array<string, mixed> $deal Deal.
	 * @return bool
	 */
	private static function is_addon_type( $deal ) {
		return 'one_time' !== ( $deal['deal_type'] ?? 'one_time' );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal row.
	 * @return string inactive|scheduled|running|finished
	 */
	private static function get_fixed_timing_status( $deal ) {
		$now   = self::get_now_timestamp();
		$start = self::get_store_timestamp( self::resolve_deal_start_at( $deal ) );
		$end   = self::get_store_timestamp( self::resolve_deal_end_at( $deal ) );

		if ( ! $end ) {
			return 'inactive';
		}

		// Future start always wins over a past end (e.g. end date not updated yet).
		if ( $start && $now < $start ) {
			return 'scheduled';
		}

		if ( $start && $start >= $end ) {
			return 'finished';
		}

		if ( $now >= $end ) {
			return 'finished';
		}

		if ( ! $start || $now >= $start ) {
			return 'running';
		}

		return 'scheduled';
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal row.
	 * @return string
	 */
	public static function resolve_deal_start_at( $deal ) {
		return self::resolve_schedule_datetime(
			$deal,
			'start_date',
			'start_time',
			'00:00:00',
			'start_at'
		);
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal Deal row.
	 * @return string
	 */
	public static function resolve_deal_end_at( $deal ) {
		return self::resolve_schedule_datetime(
			$deal,
			'end_date',
			'end_time',
			'23:59:59',
			'end_at'
		);
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $deal   Deal row.
	 * @param string               $date_key   Schedule date field.
	 * @param string               $time_key   Schedule time field.
	 * @param string               $default_time Default time when empty.
	 * @param string               $column_key Indexed datetime column.
	 * @return string
	 */
	private static function resolve_schedule_datetime( $deal, $date_key, $time_key, $default_time, $column_key ) {
		$schedule = $deal['settings']['schedule'] ?? array();
		$date     = $schedule[ $date_key ] ?? '';

		if ( '' !== $date ) {
			$combined = self::combine_store_datetime( $date, $schedule[ $time_key ] ?? $default_time );
			if ( $combined ) {
				return $combined;
			}
		}

		return ! empty( $deal[ $column_key ] ) ? (string) $deal[ $column_key ] : '';
	}

	/**
	 * Combine date + time in site timezone (wp_timezone).
	 *
	 * @param string $date Date (Y-m-d).
	 * @param string $time Time (H:i or H:i:s).
	 * @return string
	 */
	public static function combine_store_datetime( $date, $time = '00:00:00' ) {
		if ( '' === $date ) {
			return '';
		}

		try {
			$datetime = new DateTimeImmutable(
				trim( $date . ' ' . self::normalize_store_time( $time ) ),
				wp_timezone()
			);

			return $datetime->format( 'Y-m-d H:i:s' );
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			return '';
		}
	}

	/**
	 * Current store unix timestamp.
	 *
	 * @return int
	 */
	public static function get_now_timestamp() {
		return self::store_now()->getTimestamp();
	}

	/**
	 * Current store datetime (Y-m-d H:i:s).
	 *
	 * @return string
	 */
	public static function get_store_mysql_now() {
		return self::store_now()->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Store clock values for admin/public JS (always uses wp_timezone()).
	 *
	 * @return array{store_now_ts: int, store_now_mysql: string, store_timezone: string, store_utc_offset: string}
	 */
	public static function export_store_clock_for_js() {
		$now = self::store_now();

		return array(
			'store_now_ts'     => $now->getTimestamp(),
			'store_now_mysql'  => $now->format( 'Y-m-d H:i:s' ),
			'store_timezone'   => wp_timezone_string(),
			'store_utc_offset' => $now->format( 'P' ),
		);
	}

	/**
	 * Summary.
	 * @param string $datetime Datetime string in site timezone.
	 * @return int
	 */
	public static function get_store_timestamp( $datetime ) {
		if ( '' === $datetime ) {
			return 0;
		}

		try {
			return ( new DateTimeImmutable( $datetime, wp_timezone() ) )->getTimestamp();
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			return 0;
		}
	}

	/**
	 * Resolve relative start offsets into concrete start_date / start_time.
	 *
	 * @param array<string, mixed> $schedule Schedule tab settings.
	 * @return array<string, mixed>
	 */
	public static function normalize_schedule_settings( $schedule ) {
		if ( ! is_array( $schedule ) ) {
			return array();
		}

		/**
		 * Filter the schedule types that support a relative ("starts in") start.
		 *
		 * @param string[] $types Schedule type IDs.
		 */
		$relative_types = (array) apply_filters( 'wpext_dealpulse_relative_start_schedule_types', array( 'one_time' ) );
		if ( ! in_array( $schedule['schedule_type'] ?? 'one_time', $relative_types, true ) ) {
			return $schedule;
		}

		if ( 'relative' !== ( $schedule['start_mode'] ?? 'fixed' ) ) {
			return $schedule;
		}

		$parts = self::compute_relative_start_parts( self::get_relative_offset_minutes( $schedule ) );

		$schedule['start_date'] = $parts['start_date'];
		$schedule['start_time'] = $parts['start_time'];

		return $schedule;
	}

	/**
	 * Summary.
	 * @param int $minutes Minutes from now.
	 * @return array{start_date: string, start_time: string}
	 */
	public static function compute_relative_start_parts( $minutes ) {
		$start = self::store_now()->modify( '+' . max( 1, absint( $minutes ) ) . ' minutes' );

		return array(
			'start_date' => $start->format( 'Y-m-d' ),
			'start_time' => $start->format( 'H:i:s' ),
		);
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $schedule Schedule settings.
	 * @return int Minutes from now.
	 */
	public static function get_relative_offset_minutes( $schedule ) {
		$preset = isset( $schedule['start_offset_preset'] )
			? (string) $schedule['start_offset_preset']
			: '1';

		if ( 'custom' !== $preset ) {
			return max( 1, absint( $preset ) );
		}

		$hours = isset( $schedule['start_offset_hours'] ) ? absint( $schedule['start_offset_hours'] ) : 0;
		$mins  = isset( $schedule['start_offset_minutes'] ) ? absint( $schedule['start_offset_minutes'] ) : 0;

		return max( 1, ( $hours * 60 ) + $mins );
	}

	/**
	 * Summary.
	 * @return DateTimeImmutable
	 */
	public static function store_now_public() {
		return self::store_now();
	}

	/**
	 * Summary.
	 * @return DateTimeImmutable
	 */
	private static function store_now() {
		try {
			return new DateTimeImmutable( 'now', wp_timezone() );
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			return new DateTimeImmutable( '@' . time() );
		}
	}

	/**
	 * Summary.
	 * @param string $time Time (H:i or H:i:s).
	 * @return string
	 */
	private static function normalize_store_time( $time ) {
		if ( '' === $time ) {
			return '00:00:00';
		}

		$time = trim( (string) $time );

		return preg_match( '/^\d{1,2}:\d{2}$/', $time ) ? $time . ':00' : $time;
	}

	/**
	 * Summary.
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	private static function format_timestamp( $timestamp ) {
		return ( new DateTimeImmutable( '@' . (int) $timestamp ) )
			->setTimezone( wp_timezone() )
			->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Public: format a Unix timestamp to store datetime string.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	public static function ts_to_datetime( $timestamp ) {
		return self::format_timestamp( $timestamp );
	}

	/**
	 * Admin list runtime (status + window) for all schedule types.
	 *
	 * @param array<string, mixed> $deal Deal row.
	 * @return array{display_status: string, runtime_start_at: string, runtime_end_at: string}
	 */
	public static function resolve_admin_list_runtime( $deal ) {
		if ( empty( $deal ) || 'active' !== ( $deal['status'] ?? '' ) ) {
			return self::normalize_list_runtime(
				array(
					'display_status' => 'inactive',
				)
			);
		}

		$handled = apply_filters( 'wpext_dealpulse_deal_list_runtime', null, $deal );
		if ( is_array( $handled ) ) {
			return self::normalize_list_runtime( $handled );
		}

		return self::normalize_list_runtime(
			array(
				'display_status'   => self::get_fixed_timing_status( $deal ),
				'runtime_start_at' => self::resolve_deal_start_at( $deal ),
				'runtime_end_at'   => self::resolve_deal_end_at( $deal ),
			)
		);
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $runtime Runtime payload.
	 * @return array{display_status: string, runtime_start_at: string, runtime_end_at: string}
	 */
	private static function normalize_list_runtime( $runtime ) {
		$status = sanitize_key( $runtime['display_status'] ?? 'inactive' );
		if ( ! in_array( $status, array( 'inactive', 'scheduled', 'running', 'finished', 'active' ), true ) ) {
			$status = 'inactive';
		}

		return array(
			'display_status'        => $status,
			'runtime_start_at'      => isset( $runtime['runtime_start_at'] ) ? (string) $runtime['runtime_start_at'] : '',
			'runtime_end_at'        => isset( $runtime['runtime_end_at'] ) ? (string) $runtime['runtime_end_at'] : '',
			'runtime_next_start_at' => isset( $runtime['runtime_next_start_at'] ) ? (string) $runtime['runtime_next_start_at'] : '',
			'runtime_next_end_at'   => isset( $runtime['runtime_next_end_at'] ) ? (string) $runtime['runtime_next_end_at'] : '',
		);
	}
}
