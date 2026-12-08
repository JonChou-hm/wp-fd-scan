<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Embeds;

defined( 'ABSPATH' ) || exit;

use Tablewright\DatabaseManager\Actions\AutoRun;

/**
 * An optional daily run that moves old oEmbed cache meta to the plugin's trash, where it can be restored.
 * It never deletes cache posts and never touches term relationships, since both are permanent. Off until switched on.
 */
final class AutoEmbeds {
	public const BASE = 'tablewright_dm_embeds_auto';

	public static function runner(): AutoRun {
		return new AutoRun( self::BASE );
	}

	/** @return array{ran:bool,reason:string,moved:int} */
	public static function run(): array {
		$days = Embeds::days();
		$r    = self::runner()->run(
			'embeds_auto',
			'oEmbed cache cleaning',
			static fn(): int => EmbedCleaner::previewMeta( $days )['entries'],
			static fn( int $expected ): int => (int) EmbedCleaner::trashMeta( $expected, $days )['moved']
		);
		delete_transient( Embeds::CACHE );
		return $r;
	}
}
