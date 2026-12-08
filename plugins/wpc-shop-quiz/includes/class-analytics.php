<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcsq_Analytics' ) ) {
	class Wpcsq_Analytics {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom database tables used for quiz session tracking and aggregated analytics.

		/**
		 * Record a quiz session start.
		 */
		public static function record_start( $quiz_id, $session_key ) {
			global $wpdb;

			$table = esc_sql( Wpcsq_Helper::table( 'sessions' ) );

			$wpdb->insert( $table, [
				'quiz_id'     => absint( $quiz_id ),
				'session_key' => sanitize_text_field( $session_key ),
				'user_id'     => get_current_user_id(),
				'completed'   => 0,
				'created_at'  => current_time( 'mysql', true ),
			], [ '%d', '%s', '%d', '%d', '%s' ] );

			// Update daily stats
			self::increment_stat( $quiz_id, 'starts' );

			return $wpdb->insert_id;
		}

		/**
		 * Record quiz completion with answers and results.
		 */
		public static function record_completion( $quiz_id, $session_key, $answers, $result_ids, $email = '' ) {
			global $wpdb;

			$table = esc_sql( Wpcsq_Helper::table( 'sessions' ) );

			// Try to update existing session
			$updated = $wpdb->update(
				$table,
				[
					'answers'    => wp_json_encode( $answers ),
					'result_ids' => wp_json_encode( $result_ids ),
					'completed'  => 1,
					'email'      => sanitize_email( $email ),
				],
				[
					'quiz_id'     => absint( $quiz_id ),
					'session_key' => sanitize_text_field( $session_key ),
					'completed'   => 0,
				],
				[ '%s', '%s', '%d', '%s' ],
				[ '%d', '%s', '%d' ]
			);

			// If no existing session, create one
			if ( ! $updated ) {
				$wpdb->insert( $table, [
					'quiz_id'     => absint( $quiz_id ),
					'session_key' => sanitize_text_field( $session_key ),
					'user_id'     => get_current_user_id(),
					'answers'     => wp_json_encode( $answers ),
					'result_ids'  => wp_json_encode( $result_ids ),
					'completed'   => 1,
					'email'       => sanitize_email( $email ),
					'created_at'  => current_time( 'mysql', true ),
				], [ '%d', '%s', '%d', '%s', '%s', '%d', '%s', '%s' ] );
			}

			// Update daily stats
			self::increment_stat( $quiz_id, 'completions' );

			if ( ! empty( $email ) ) {
				self::increment_stat( $quiz_id, 'emails_captured' );
			}

			do_action( 'wpcsq_quiz_completed', $quiz_id, $session_key, $answers, $result_ids, $email );
		}

		/**
		 * Record an add-to-cart conversion directly from quiz results.
		 * Only counts when user clicks "Add to Cart" on the quiz results page.
		 */
		public static function record_add_to_cart( $quiz_id, $product_id ) {
			global $wpdb;

			$table       = esc_sql( Wpcsq_Helper::table( 'sessions' ) );
			$session_key = Wpcsq_Helper::get_session_key();

			// Find the latest completed, unconverted session for this quiz and user
			$session = $wpdb->get_row( $wpdb->prepare(
				"SELECT id FROM $table WHERE quiz_id = %d AND session_key = %s AND completed = 1 AND converted = 0 ORDER BY created_at DESC LIMIT 1",
				absint( $quiz_id ),
				$session_key
			) );

			if ( ! $session ) {
				return false;
			}

			// Mark session as converted
			$wpdb->update(
				$table,
				[ 'converted' => 1 ],
				[ 'id' => $session->id ],
				[ '%d' ],
				[ '%d' ]
			);

			self::increment_stat( $quiz_id, 'conversions' );

			do_action( 'wpcsq_quiz_converted', $quiz_id, $product_id, $session->id );

			return true;
		}

		/**
		 * Increment a daily stat counter.
		 */
		public static function increment_stat( $quiz_id, $field ) {
			global $wpdb;

			$table = esc_sql( Wpcsq_Helper::table( 'stats' ) );
			$today = current_time( 'Y-m-d' );

			$allowed_fields = [ 'starts', 'completions', 'conversions', 'emails_captured' ];

			if ( ! in_array( $field, $allowed_fields, true ) ) {
				return;
			}

			$field = esc_sql( $field );

			// Upsert: insert or update
			$wpdb->query( $wpdb->prepare(
				"INSERT INTO $table (quiz_id, stat_date, $field) VALUES (%d, %s, 1)
				ON DUPLICATE KEY UPDATE $field = $field + 1",
				absint( $quiz_id ),
				$today
			) );
		}

		/**
		 * Get stats for a quiz within a date range.
		 */
		public static function get_stats( $quiz_id = 0, $days = 30 ) {
			$timestamp = current_time( 'timestamp' );
			$from_date = gmdate( 'Y-m-d', strtotime( "-{$days} days", $timestamp ) );
			$to_date   = gmdate( 'Y-m-d', $timestamp );

			return self::get_stats_range( $quiz_id, $from_date, $to_date );
		}

		/**
		 * Get stats for a quiz within a specific date range.
		 */
		public static function get_stats_range( $quiz_id = 0, $from_date = '', $to_date = '' ) {
			global $wpdb;

			$table = esc_sql( Wpcsq_Helper::table( 'stats' ) );

			if ( $quiz_id > 0 ) {
				$results = $wpdb->get_results( $wpdb->prepare(
					"SELECT * FROM $table WHERE quiz_id = %d AND stat_date >= %s AND stat_date <= %s ORDER BY stat_date ASC",
					$quiz_id,
					$from_date,
					$to_date
				) );
			} else {
				$results = $wpdb->get_results( $wpdb->prepare(
					"SELECT stat_date, SUM(starts) as starts, SUM(completions) as completions, SUM(conversions) as conversions, SUM(emails_captured) as emails_captured
					FROM $table WHERE stat_date >= %s AND stat_date <= %s GROUP BY stat_date ORDER BY stat_date ASC",
					$from_date,
					$to_date
				) );
			}

			return $results;
		}

		/**
		 * Get summary totals.
		 */
		public static function get_summary( $quiz_id = 0, $days = 30 ) {
			$timestamp = current_time( 'timestamp' );
			$from_date = gmdate( 'Y-m-d', strtotime( "-{$days} days", $timestamp ) );
			$to_date   = gmdate( 'Y-m-d', $timestamp );

			return self::get_summary_range( $quiz_id, $from_date, $to_date );
		}

		/**
		 * Get summary totals for a specific date range.
		 */
		public static function get_summary_range( $quiz_id = 0, $from_date = '', $to_date = '' ) {
			global $wpdb;

			$table        = esc_sql( Wpcsq_Helper::table( 'stats' ) );
			$shares_table = esc_sql( Wpcsq_Helper::table( 'shares' ) );

			$where = $quiz_id > 0
				? $wpdb->prepare( "WHERE quiz_id = %d AND stat_date >= %s AND stat_date <= %s", $quiz_id, $from_date, $to_date )
				: $wpdb->prepare( "WHERE stat_date >= %s AND stat_date <= %s", $from_date, $to_date );

			$row = $wpdb->get_row(
				"SELECT SUM(starts) as total_starts, SUM(completions) as total_completions,
				SUM(conversions) as total_conversions, SUM(emails_captured) as total_emails
				FROM $table $where"
			);

			$shares_where = $quiz_id > 0
				? $wpdb->prepare( "WHERE quiz_id = %d AND DATE(created_at) >= %s AND DATE(created_at) <= %s", $quiz_id, $from_date, $to_date )
				: $wpdb->prepare( "WHERE DATE(created_at) >= %s AND DATE(created_at) <= %s", $from_date, $to_date );

			$shares = $wpdb->get_var( "SELECT COUNT(id) FROM $shares_table $shares_where" );

			return [
				'starts'          => absint( $row->total_starts ?? 0 ),
				'completions'     => absint( $row->total_completions ?? 0 ),
				'conversions'     => absint( $row->total_conversions ?? 0 ),
				'emails'          => absint( $row->total_emails ?? 0 ),
				'shares'          => absint( $shares ?? 0 ),
				'completion_rate' => ( $row->total_starts ?? 0 ) > 0
					? round( ( $row->total_completions / $row->total_starts ) * 100, 1 )
					: 0,
				'conversion_rate' => ( $row->total_completions ?? 0 ) > 0
					? round( ( $row->total_conversions / $row->total_completions ) * 100, 1 )
					: 0,
			];
		}

		/**
		 * Get popular answer combinations for a quiz.
		 */
		public static function get_popular_answers( $quiz_id, $limit = 10 ) {
			global $wpdb;

			$table = esc_sql( Wpcsq_Helper::table( 'sessions' ) );

			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT answers, COUNT(*) as count FROM $table
				WHERE quiz_id = %d AND completed = 1 AND answers IS NOT NULL
				GROUP BY answers ORDER BY count DESC LIMIT %d",
				$quiz_id,
				$limit
			) );

			$results = [];

			foreach ( $rows as $row ) {
				$results[] = [
					'answers' => json_decode( $row->answers, true ),
					'count'   => absint( $row->count ),
				];
			}

			return $results;
		}

		/**
		 * Record the step a user has reached.
		 */
		public static function record_step( $quiz_id, $session_key, $step_index ) {
			global $wpdb;

			$table = esc_sql( Wpcsq_Helper::table( 'sessions' ) );

			// Only update if this step is higher than current
			$wpdb->query( $wpdb->prepare(
				"UPDATE $table SET last_step = GREATEST(last_step, %d)
				WHERE quiz_id = %d AND session_key = %s AND completed = 0
				ORDER BY created_at DESC LIMIT 1",
				absint( $step_index ),
				absint( $quiz_id ),
				sanitize_text_field( $session_key )
			) );
		}

		/**
		 * Get step-level funnel data for a quiz.
		 *
		 * Returns how many users reached each step.
		 *
		 * @param int $quiz_id Quiz post ID.
		 * @param string $from_date Start date Y-m-d.
		 * @param string $to_date End date Y-m-d.
		 *
		 * @return array [ step_index => count ]
		 */
		public static function get_funnel_data( $quiz_id, $from_date = '', $to_date = '' ) {
			global $wpdb;

			$table = esc_sql( Wpcsq_Helper::table( 'sessions' ) );

			$where = $wpdb->prepare(
				"WHERE quiz_id = %d AND created_at >= %s AND created_at <= %s",
				absint( $quiz_id ),
				$from_date . ' 00:00:00',
				$to_date . ' 23:59:59'
			);

			// Get total sessions (starts)
			$total = absint( $wpdb->get_var(
				"SELECT COUNT(*) FROM $table $where"
			) );

			if ( ! $total ) {
				return [];
			}

			// Get step distribution: users who reached at least step N
			// last_step stores the highest step index reached (0-based)
			// completed sessions set last_step to total_steps
			$steps       = Wpcsq_Quiz::get_steps( $quiz_id );
			$total_steps = count( $steps );
			$funnel      = [];

			for ( $i = 0; $i < $total_steps; $i ++ ) {
				$reached = absint( $wpdb->get_var( $wpdb->prepare(
					"SELECT COUNT(*) FROM $table $where AND (last_step >= %d OR completed = 1)",
					$i
				) ) );

				$funnel[] = [
					'step'     => $i,
					'label'    => isset( $steps[ $i ]['question'] ) ? wp_trim_words( $steps[ $i ]['question'], 8, '…' ) : 'Step ' . ( $i + 1 ),
					'reached'  => $reached,
					'pct'      => $total > 0 ? round( ( $reached / $total ) * 100, 1 ) : 0,
					'drop_off' => $i > 0 ? $funnel[ $i - 1 ]['reached'] - $reached : 0,
				];
			}

			// Add completion
			$completed = absint( $wpdb->get_var(
				"SELECT COUNT(*) FROM $table $where AND completed = 1"
			) );

			$funnel[] = [
				'step'     => $total_steps,
				'label'    => __( 'Completed', 'wpc-shop-quiz' ),
				'reached'  => $completed,
				'pct'      => $total > 0 ? round( ( $completed / $total ) * 100, 1 ) : 0,
				'drop_off' => ! empty( $funnel ) ? $funnel[ count( $funnel ) - 1 ]['reached'] - $completed : 0,
			];

			return [
				'total_starts' => $total,
				'steps'        => $funnel,
			];
		}

		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
