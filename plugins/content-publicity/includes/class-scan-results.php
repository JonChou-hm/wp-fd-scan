<?php
/**
 * Persists and retrieves scan reports.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scan report storage.
 */
final class Content_Visibility_Scan_Results {

	public const OPTION_KEY = 'content_visibility_scan_report';

	/**
	 * @return array<string, mixed>|null
	 */
	public static function get(): ?array {
		$stored = get_option( self::OPTION_KEY, null );

		if ( ! is_array( $stored ) ) {
			return null;
		}

		return $stored;
	}

	/**
	 * @param array<string, mixed> $report Scan report payload.
	 */
	public static function save( array $report ): void {
		update_option( self::OPTION_KEY, $report, false );

		$flags = array();
		if ( ! empty( $report['flags'] ) && is_array( $report['flags'] ) ) {
			$flags = $report['flags'];
		}

		Content_Visibility_Scan_Signals::set_flags( $flags );
	}

	public static function delete(): void {
		delete_option( self::OPTION_KEY );
		Content_Visibility_Scan_Signals::clear_flags();
	}

	/**
	 * @return list<string>
	 */
	public static function get_flags(): array {
		$report = self::get();

		if ( null === $report || empty( $report['flags'] ) || ! is_array( $report['flags'] ) ) {
			return array();
		}

		return Content_Visibility_Scan_Signals::sanitize_flags( $report['flags'] );
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public static function get_findings(): array {
		$report = self::get();

		if ( null === $report || empty( $report['findings'] ) || ! is_array( $report['findings'] ) ) {
			return array();
		}

		return $report['findings'];
	}

	public static function get_scanned_at(): ?int {
		$report = self::get();

		if ( null === $report || empty( $report['scanned_at'] ) ) {
			return null;
		}

		return absint( $report['scanned_at'] );
	}

	/**
	 * @return array<string, int>
	 */
	public static function get_summary(): array {
		$report = self::get();

		if ( null === $report || empty( $report['summary'] ) || ! is_array( $report['summary'] ) ) {
			return array(
				'posts_scanned'   => 0,
				'media_scanned'   => 0,
				'findings_count'  => 0,
				'flags_count'     => 0,
				'duration_ms'     => 0,
			);
		}

		return array_merge(
			array(
				'posts_scanned'  => 0,
				'media_scanned'  => 0,
				'findings_count' => 0,
				'flags_count'    => 0,
				'duration_ms'    => 0,
			),
			$report['summary']
		);
	}
}
