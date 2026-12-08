<?php
namespace Attic\Scan\Rules;

use Attic\Scan\Cursor;

defined( 'ABSPATH' ) || exit;

interface Rule {

	public function id(): string;

	/** Human label used in progress output. */
	public function label(): string;

	/**
	 * Process the next batch, advancing the cursor.
	 * Returns [ Finding[], Cursor ] — the cursor carries keyset position,
	 * done flag and any per-rule aggregate stats.
	 *
	 * @return array{0: Finding[], 1: Cursor}
	 */
	public function batch( Cursor $cursor ): array;
}
