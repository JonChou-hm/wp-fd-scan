<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\SiteHealth;

defined( 'ABSPATH' ) || exit;

/** The pass or fail decisions behind the Site Health tests. No WordPress calls, so they are easy to test. */
final class Rules {
	public const STALE_AFTER_DAYS = 30;
	public const LEFTOVER_BYTES   = 1048576; // 1 MB.
	public const TRANSIENT_LIMIT  = 1000;

	/**
	 * @param array<string,mixed>|null $report The stored scan report, if any.
	 * @return array{state:string,groups:int,bytes:int}  state is none, stale, good or leftovers.
	 */
	public static function leftovers( ?array $report, int $now ): array {
		if ( null === $report || empty( $report['tested_at'] ) ) {
			return array(
				'state'  => 'none',
				'groups' => 0,
				'bytes'  => 0,
			);
		}
		$tested = strtotime( (string) $report['tested_at'] );
		if ( false === $tested || $now - $tested > self::STALE_AFTER_DAYS * 86400 ) {
			return array(
				'state'  => 'stale',
				'groups' => 0,
				'bytes'  => 0,
			);
		}
		$groups = 0;
		$bytes  = 0;
		foreach ( array_merge( (array) ( $report['options'] ?? array() ), (array) ( $report['tables'] ?? array() ) ) as $row ) {
			if ( 'leftover' === ( $row['statement'] ?? '' ) ) {
				++$groups;
				$bytes += (int) ( $row['bytes'] ?? 0 );
			}
		}
		// A partial scan can't call anything leftover, so it can't raise this alarm either.
		return array(
			'state'  => $bytes >= self::LEFTOVER_BYTES ? 'leftovers' : 'good',
			'groups' => $groups,
			'bytes'  => $bytes,
		);
	}

	/** @return array{state:string,count:int} state is external, good or many. */
	public static function transients( int $expired, bool $externalCache ): array {
		if ( $externalCache ) {
			return array(
				'state' => 'external',
				'count' => 0,
			);
		}
		return array(
			'state' => $expired >= self::TRANSIENT_LIMIT ? 'many' : 'good',
			'count' => $expired,
		);
	}

	/**
	 * @param list<string> $myisam  Tables on the old MyISAM engine.
	 * @param list<string> $flagged Tables the last check flagged.
	 * @return array{state:string,myisam:list<string>,flagged:list<string>}
	 */
	public static function tables( array $myisam, array $flagged ): array {
		return array(
			'state'   => $myisam || $flagged ? 'attention' : 'good',
			'myisam'  => array_values( $myisam ),
			'flagged' => array_values( $flagged ),
		);
	}
}
