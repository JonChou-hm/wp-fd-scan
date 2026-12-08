<?php
/**
 * Status values of imports and their photos.
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

defined( 'ABSPATH' ) || exit;

/**
 * An import is one remote `full` job. It stays a `draft` while photos are being uploaded; "uploading"
 * and "interrupted" are not stored but derived from the last activity (see ImportService::view_state()).
 */
final class Status {

	public const DRAFT         = 'draft';
	public const PROCESSING    = 'processing';
	public const DONE          = 'done';
	public const PARTIAL_ERROR = 'partial_error';
	public const CANCELED      = 'canceled';
	public const EXPIRED       = 'expired';
	public const FAILED        = 'failed';

	public const ITEM_REGISTERED = 'registered';
	public const ITEM_UPLOADED   = 'uploaded';
	public const ITEM_PENDING    = 'pending';
	public const ITEM_PROCESSING = 'processing';
	public const ITEM_DONE       = 'done';
	public const ITEM_ERROR      = 'error';
	public const ITEM_MODERATION = 'moderation_rejected';
	public const ITEM_CANCELED   = 'canceled';

	/** A failed or rejected photo the user removed from the screen (kept only so a later poll cannot bring it back). */
	public const ITEM_DISMISSED = 'dismissed';

	/** Seconds without activity after which an unfinished upload counts as interrupted. */
	public const INTERRUPTED_AFTER = 180;

	/** Days TagDuck keeps a job (and its processed files) after the last activity on it. */
	public const RETENTION_DAYS = 7;

	/**
	 * Statuses in which TagDuck still holds an open job (it counts toward the plan's open-job limit).
	 *
	 * @return list<string>
	 */
	public static function open(): array {
		return array( self::DRAFT, self::PROCESSING );
	}

	/**
	 * Statuses that need no more polling.
	 *
	 * @return list<string>
	 */
	public static function finished(): array {
		return array( self::DONE, self::PARTIAL_ERROR, self::CANCELED, self::EXPIRED, self::FAILED );
	}
}
