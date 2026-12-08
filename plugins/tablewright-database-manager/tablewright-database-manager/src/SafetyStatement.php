<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager;

defined( 'ABSPATH' ) || exit;

/**
 * One plain statement per group. None of them says "delete this".
 */
final class SafetyStatement {
	public const LEAVE    = 'leave';
	public const REVIEW   = 'review';
	public const LEFTOVER = 'leftover';

	/** @return array{statement:string,reason:string} */
	public static function for( Owner $owner ): array {
		switch ( $owner->kind ) {
			case Owner::CORE:
				return array(
					'statement' => self::LEAVE,
					'reason'    => 'WordPress core needs this.',
				);
			case Owner::ACTIVE:
				return 'high' === $owner->confidence
					? array(
						'statement' => self::LEAVE,
						'reason'    => 'An active plugin or theme uses this.',
					)
					: array(
						'statement' => self::REVIEW,
						'reason'    => 'An active plugin or theme mentions this name, but the link is weak.',
					);
			case Owner::INACTIVE:
				return array(
					'statement' => self::REVIEW,
					'reason'    => 'The owner is installed but not active. It may come back.',
				);
			case Owner::REMOVED:
				return array(
					'statement' => self::LEFTOVER,
					'reason'    => 'Probably left behind by ' . ( $owner->label ?? (string) $owner->slug ) . ', which is not installed.',
				);
			case Owner::UNREFERENCED:
				// A weak reference check is not enough to call something leftover.
				return 'low' === $owner->confidence
					? array(
						'statement' => self::REVIEW,
						'reason'    => 'Nothing installed seems to use this, but the check was weak.',
					)
					: array(
						'statement' => self::LEFTOVER,
						'reason'    => 'Nothing installed references this. It is probably left behind by a removed plugin or theme.',
					);
			default:
				return array(
					'statement' => self::REVIEW,
					'reason'    => 'We could not tell who owns this.',
				);
		}
	}
}
