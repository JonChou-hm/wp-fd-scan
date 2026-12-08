<?php
/**
 * Describes one cleanable category of data.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\DatabaseCleanup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A single cleanup category: how to count what it would affect, how to
 * actually delete it, and (optionally) how to list a sample of the rows a
 * clean would remove, for the "View" popup.
 */
final class CleanupTask {

	/**
	 * Unique id.
	 *
	 * @var string
	 */
	public $id;

	/**
	 * Admin-facing label.
	 *
	 * @var string
	 */
	public $label;

	/**
	 * One-line explanation.
	 *
	 * @var string
	 */
	public $description;

	/**
	 * `(): int` Rows this would affect.
	 *
	 * @var \Closure
	 */
	public $count;

	/**
	 * `(): int` Cleans them.
	 *
	 * @var \Closure
	 */
	public $clean;

	/**
	 * `(int $limit): array` Preview rows, or null.
	 *
	 * @var \Closure|null
	 */
	public $preview;

	/**
	 * `callable` isn't allowed as a typed property, only as a parameter/
	 * return type -- these are typed `\Closure` instead, and every caller
	 * in `CleanupTasks` already passes a closure literal. Invoke as
	 * `( $task->count )()`, not `$task->count()` (the latter looks for a
	 * method named `count`, not the property).
	 *
	 * @param string        $id          Unique id, used in the admin-post task param.
	 * @param string        $label       Admin-facing label.
	 * @param string        $description One-line explanation of what this cleans.
	 * @param \Closure      $count      `(): int` Number of rows this would affect right now.
	 * @param \Closure      $clean      `(): int` Deletes/cleans them; returns the number affected.
	 * @param \Closure|null $preview `(int $limit): array{columns: array<string,string>, rows: array<int,array<string,string>>}`
	 *                               Up to $limit of the rows a clean would affect, as plain text keyed
	 *                               by column; null when there's nothing meaningful to show.
	 */
	public function __construct(
		string $id,
		string $label,
		string $description,
		\Closure $count,
		\Closure $clean,
		?\Closure $preview = null
	) {
		$this->id          = $id;
		$this->label       = $label;
		$this->description = $description;
		$this->count       = $count;
		$this->clean       = $clean;
		$this->preview     = $preview;
	}
}
