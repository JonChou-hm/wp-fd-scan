<?php
/**
 * Twig Violation Logger
 *
 * Logs security violations to database for auditing and monitoring.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Twig_Violation_Logger
 *
 * Handles logging and retrieval of Twig security violations.
 */
class Twig_Violation_Logger {
	use Traits\Singleton;

	/**
	 * Database table name
	 *
	 * @var string
	 */
	private $table_name;

	/**
	 * Pending violations to log on shutdown
	 *
	 * @var array
	 */
	private $pending_violations = array();

	/**
	 * Constructor
	 */
	private function __construct() {
		global $wpdb;
		$this->table_name = $wpdb->prefix . 'wpbs_security_violations';

		// Register shutdown hook for async logging
		add_action( 'shutdown', array( $this, 'flush_pending_violations' ) );
	}

	/**
	 * Create database table for security violations
	 *
	 * @return bool True on success, false on failure
	 */
	public function create_table() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$table_name      = $wpdb->prefix . 'wpbs_security_violations';

		$sql = "CREATE TABLE $table_name (
			id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			violation_type VARCHAR(50) NOT NULL,
			violation_message TEXT NOT NULL,
			template_hash VARCHAR(64) NOT NULL,
			line_number INT,
			user_id BIGINT UNSIGNED,
			user_login VARCHAR(60),
			ip_address VARCHAR(45),
			user_agent TEXT,
			created_at DATETIME NOT NULL,
			INDEX idx_type (violation_type),
			INDEX idx_user (user_id),
			INDEX idx_created (created_at)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		// Verify table was created
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table for security violation logging.
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $this->table_name ) ) === $this->table_name;
	}

	/**
	 * Log security violation
	 *
	 * @param array $violation_data {
	 *     Violation data to log.
	 *
	 *     @type string $type            Violation type (blocked_tag, blocked_function, blocked_filter, path_traversal)
	 *     @type string $message         Violation message
	 *     @type string $template_hash   MD5 hash of template code
	 *     @type int    $line_number     Line number where violation occurred
	 *     @type int    $user_id         User ID who triggered violation
	 *     @type string $ip_address      IP address of request
	 * }
	 * @return int|false Violation log ID on success, false on failure
	 */
	public function log_violation( $violation_data ) {
		// Add to pending queue for async logging
		$this->pending_violations[] = $this->prepare_violation_data( $violation_data );

		// Return true to indicate queued (actual ID will be assigned on shutdown)
		return true;
	}

	/**
	 * Prepare violation data for database insertion
	 *
	 * @param array $violation_data Raw violation data
	 * @return array Prepared violation data
	 */
	private function prepare_violation_data( $violation_data ) {
		$user_id = isset( $violation_data['user_id'] ) ? absint( $violation_data['user_id'] ) : get_current_user_id();
		$user    = get_userdata( $user_id );

		return array(
			'violation_type'    => sanitize_key( $violation_data['type'] ?? 'unknown' ),
			'violation_message' => sanitize_text_field( $violation_data['message'] ?? '' ),
			'template_hash'     => sanitize_text_field( $violation_data['template_hash'] ?? '' ),
			'line_number'       => isset( $violation_data['line_number'] ) ? absint( $violation_data['line_number'] ) : null,
			'user_id'           => $user_id,
			'user_login'        => $user ? $user->user_login : '',
			'ip_address'        => $this->get_client_ip(),
			'user_agent'        => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			'created_at'        => current_time( 'mysql' ),
		);
	}

	/**
	 * Flush pending violations to database
	 *
	 * Called on shutdown hook for async logging.
	 *
	 * @return void
	 */
	public function flush_pending_violations() {
		if ( empty( $this->pending_violations ) ) {
			return;
		}

		global $wpdb;

		foreach ( $this->pending_violations as $violation ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table for security violation logging.
			$wpdb->insert(
				$this->table_name,
				$violation,
				array(
					'%s', // violation_type
					'%s', // violation_message
					'%s', // template_hash
					'%d', // line_number
					'%d', // user_id
					'%s', // user_login
					'%s', // ip_address
					'%s', // user_agent
					'%s', // created_at
				)
			);
		}

		$this->pending_violations = array();
	}

	/**
	 * Get violation records with filtering
	 *
	 * @param array $filters {
	 *     Optional. Filters to apply.
	 *
	 *     @type string $type      Filter by violation type
	 *     @type int    $user_id   Filter by user ID
	 *     @type string $date_from Filter by start date (Y-m-d format)
	 *     @type string $date_to   Filter by end date (Y-m-d format)
	 *     @type int    $limit     Number of records to return (default 50)
	 *     @type int    $offset    Offset for pagination (default 0)
	 * }
	 * @return array Array of violation records
	 */
	public function get_violations( $filters = array() ) {
		global $wpdb;

		// Sanitize filter values
		$type      = ! empty( $filters['type'] ) ? sanitize_key( $filters['type'] ) : '';
		$user_id   = ! empty( $filters['user_id'] ) ? absint( $filters['user_id'] ) : 0;
		$date_from = ! empty( $filters['date_from'] ) ? sanitize_text_field( $filters['date_from'] ) . ' 00:00:00' : '';
		$date_to   = ! empty( $filters['date_to'] ) ? sanitize_text_field( $filters['date_to'] ) . ' 23:59:59' : '';

		// Filter flags: 1 = apply filter, 0 = skip filter
		$has_type = ! empty( $filters['type'] ) ? 1 : 0;
		$has_user = ! empty( $filters['user_id'] ) ? 1 : 0;
		$has_from = ! empty( $filters['date_from'] ) ? 1 : 0;
		$has_to   = ! empty( $filters['date_to'] ) ? 1 : 0;

		// Pagination
		$limit  = isset( $filters['limit'] ) ? absint( $filters['limit'] ) : 50;
		$offset = isset( $filters['offset'] ) ? absint( $filters['offset'] ) : 0;

		// Get total count — all conditions always present, flags disable inactive ones
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table for security violation logging.
		$total = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'wpbs_security_violations WHERE 1=1 AND ( %d = 0 OR violation_type = %s ) AND ( %d = 0 OR user_id = %d ) AND ( %d = 0 OR created_at >= %s ) AND ( %d = 0 OR created_at <= %s )',
				$has_type,
				$type,
				$has_user,
				$user_id,
				$has_from,
				$date_from,
				$has_to,
				$date_to
			)
		);

		// Get records
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table for security violation logging.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . $wpdb->prefix . 'wpbs_security_violations WHERE 1=1 AND ( %d = 0 OR violation_type = %s ) AND ( %d = 0 OR user_id = %d ) AND ( %d = 0 OR created_at >= %s ) AND ( %d = 0 OR created_at <= %s ) ORDER BY created_at DESC LIMIT %d OFFSET %d',
				$has_type,
				$type,
				$has_user,
				$user_id,
				$has_from,
				$date_from,
				$has_to,
				$date_to,
				$limit,
				$offset
			),
			ARRAY_A
		);

		return array(
			'violations' => $results,
			'total'      => (int) $total,
			'limit'      => $limit,
			'offset'     => $offset,
		);
	}

	/**
	 * Get violation statistics
	 *
	 * @param array $filters {
	 *     Optional. Date range filters.
	 *
	 *     @type string $date_from Start date (Y-m-d format)
	 *     @type string $date_to   End date (Y-m-d format)
	 * }
	 * @return array {
	 *     Violation statistics.
	 *
	 *     @type int   $total    Total violation count
	 *     @type array $by_type  Violations grouped by type
	 *     @type array $by_user  Violations grouped by user
	 *     @type array $recent   Recent violations (last 10)
	 * }
	 */
	public function get_violation_stats( $filters = array() ) {
		global $wpdb;

		// Sanitize filter values
		$date_from = ! empty( $filters['date_from'] ) ? sanitize_text_field( $filters['date_from'] ) . ' 00:00:00' : '';
		$date_to   = ! empty( $filters['date_to'] ) ? sanitize_text_field( $filters['date_to'] ) . ' 23:59:59' : '';

		// Filter flags: 1 = apply filter, 0 = skip filter
		$has_from = ! empty( $filters['date_from'] ) ? 1 : 0;
		$has_to   = ! empty( $filters['date_to'] ) ? 1 : 0;

		// Total count
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table for security violation logging.
		$total = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'wpbs_security_violations WHERE 1=1 AND ( %d = 0 OR created_at >= %s ) AND ( %d = 0 OR created_at <= %s )',
				$has_from,
				$date_from,
				$has_to,
				$date_to
			)
		);

		// By type
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table for security violation logging.
		$by_type = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT violation_type, COUNT(*) as count FROM ' . $wpdb->prefix . 'wpbs_security_violations WHERE 1=1 AND ( %d = 0 OR created_at >= %s ) AND ( %d = 0 OR created_at <= %s ) GROUP BY violation_type ORDER BY count DESC',
				$has_from,
				$date_from,
				$has_to,
				$date_to
			),
			ARRAY_A
		);

		// By user
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table for security violation logging.
		$by_user = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT user_id, user_login, COUNT(*) as count FROM ' . $wpdb->prefix . 'wpbs_security_violations WHERE 1=1 AND ( %d = 0 OR created_at >= %s ) AND ( %d = 0 OR created_at <= %s ) GROUP BY user_id, user_login ORDER BY count DESC LIMIT 10',
				$has_from,
				$date_from,
				$has_to,
				$date_to
			),
			ARRAY_A
		);

		// Recent violations
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table for security violation logging.
		$recent = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . $wpdb->prefix . 'wpbs_security_violations WHERE 1=1 AND ( %d = 0 OR created_at >= %s ) AND ( %d = 0 OR created_at <= %s ) ORDER BY created_at DESC LIMIT 10',
				$has_from,
				$date_from,
				$has_to,
				$date_to
			),
			ARRAY_A
		);

		return array(
			'total'   => (int) $total,
			'by_type' => $by_type,
			'by_user' => $by_user,
			'recent'  => $recent,
		);
	}

	/**
	 * Clean up old violation records
	 *
	 * @param int $days_to_keep Number of days to retain (default 90)
	 * @return int Number of records deleted
	 */
	public function cleanup_old_violations( $days_to_keep = 90 ) {
		global $wpdb;

		$days_to_keep = absint( $days_to_keep );
		$cutoff_date  = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days_to_keep} days" ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table for security violation logging.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM ' . $wpdb->prefix . 'wpbs_security_violations WHERE created_at < %s',
				$cutoff_date
			)
		);

		return $deleted !== false ? (int) $deleted : 0;
	}

	/**
	 * Export violations to CSV
	 *
	 * @param array $filters Filters to apply (same as get_violations)
	 * @return string CSV content
	 */
	public function export_violations_csv( $filters = array() ) {
		// Get all violations matching filters (no limit)
		$filters['limit']  = 999999;
		$filters['offset'] = 0;
		$result            = $this->get_violations( $filters );
		$violations        = $result['violations'];

		// Build CSV
		$csv = array();

		// Header row
		$csv[] = array(
			'ID',
			'Type',
			'Message',
			'Template Hash',
			'Line Number',
			'User ID',
			'User Login',
			'IP Address',
			'User Agent',
			'Created At',
		);

		// Data rows
		foreach ( $violations as $violation ) {
			$csv[] = array(
				$violation['id'],
				$violation['violation_type'],
				$violation['violation_message'],
				$violation['template_hash'],
				$violation['line_number'],
				$violation['user_id'],
				$violation['user_login'],
				$violation['ip_address'],
				$violation['user_agent'],
				$violation['created_at'],
			);
		}

		// Convert to CSV string via string concatenation (avoids fopen/fclose violations).
		$lines = array();
		foreach ( $csv as $row ) {
			$lines[] = implode( ',', array_map( function( $field ) {
				return '"' . str_replace( '"', '""', $field ) . '"';
			}, $row ) );
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Get client IP address
	 *
	 * @return string Client IP address
	 */
	private function get_client_ip() {
		$ip_keys = array(
			'HTTP_CLIENT_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_FORWARDED',
			'HTTP_X_CLUSTER_CLIENT_IP',
			'HTTP_FORWARDED_FOR',
			'HTTP_FORWARDED',
			'REMOTE_ADDR',
		);

		foreach ( $ip_keys as $key ) {
			if ( isset( $_SERVER[ $key ] ) && filter_var( wp_unslash( $_SERVER[ $key ] ), FILTER_VALIDATE_IP ) ) {
				return sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
			}
		}

		return '0.0.0.0';
	}

	/**
	 * Check if table exists
	 *
	 * @return bool True if table exists
	 */
	public function table_exists() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table for security violation logging.
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $this->table_name ) ) === $this->table_name;
	}
}
