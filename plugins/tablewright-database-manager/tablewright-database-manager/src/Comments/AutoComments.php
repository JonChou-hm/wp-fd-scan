<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Comments;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Actions\AutoRun;

/**
 * An optional daily run that deletes old spam and trashed comments for good, which is what WordPress does on its own
 * when cron works. Same ages and rules as the button. Off until the owner turns it on.
 */
final class AutoComments {
	public const BASE = 'tablewright_dm_comments_auto';

	public static function runner(): AutoRun {
		return new AutoRun( self::BASE );
	}

	/** @return array{ran:bool,reason:string,moved:int} */
	public static function run( float $seconds = 20.0 ): array {
		return self::runner()->run(
			'comments_auto',
			'spam and trashed comment cleaning',
			static fn(): int => CommentCleaner::preview()['total'],
			static fn( int $expected ): int => CommentCleaner::apply( $expected, $seconds )['deleted']
		);
	}
}
