<?php
/**
 * Source scanner contract.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Evidence scanner contract. */
interface Source_Scanner {
	/**
	 * Return the scanner phase identifier.
	 *
	 * @return string Result.
	 */
	public function id(): string;
	/**
	 * Return the translated coverage label.
	 *
	 * @return string Result.
	 */
	public function label(): string;
	/**
	 * Report whether this scanner can run.
	 *
	 * @return bool Result.
	 */
	public function is_available(): bool;
	/**
	 * Count source work units for progress reporting.
	 *
	 * @return int Result.
	 */
	public function total(): int;
	/**
	 * Process sources after the supplied cursor.
	 *
	 * @param mixed         $cursor Cursor.
	 * @param int           $limit Limit.
	 * @param Ref_Collector $refs Refs.
	 */
	public function scan( $cursor, int $limit, Ref_Collector $refs );
}
