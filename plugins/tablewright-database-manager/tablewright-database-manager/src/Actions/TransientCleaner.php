<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Actions;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL

final class TransientCleaner {
	public static function preview(): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options} WHERE ( option_name LIKE %s OR option_name LIKE %s ) AND CAST(option_value AS UNSIGNED) < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$wpdb->esc_like( '_site_transient_timeout_' ) . '%',
				time()
			)
		);
	}

	/** @return array{ok:bool,count:int} Refuses if the count moved since the owner saw the preview. */
	public static function apply( int $expected ): array {
		$now = self::preview();
		if ( $now !== $expected ) {
			return array(
				'ok'    => false,
				'count' => $now,
			);
		}
		delete_expired_transients( true );
		// WordPress only removes a timeout row together with its value row. A timeout row whose value is gone
		// is expired debris that nothing else will ever remove, so take what is left of the expired ones.
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE ( option_name LIKE %s OR option_name LIKE %s ) AND CAST(option_value AS UNSIGNED) < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$wpdb->esc_like( '_site_transient_timeout_' ) . '%',
				time()
			)
		);
		// Count again: say what really went, not what we expected to go.
		$left    = self::preview();
		$deleted = max( 0, $now - $left );
		if ( $deleted > 0 ) {
			ActionLog::add( 'transients', $deleted, 'Deleted expired transients.' );
		}
		return array(
			'ok'    => $deleted > 0 || 0 === $now,
			'count' => $deleted,
		);
	}
}
