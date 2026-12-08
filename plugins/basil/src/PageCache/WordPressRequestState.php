<?php
/**
 * WordPress request-context safety facts.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

/**
 * Immutable post-query flags used by the cache eligibility gate.
 */
final class WordPressRequestState {

	/**
	 * Create post-query safety facts.
	 *
	 * @param bool $multisite          Whether WordPress is multisite.
	 * @param bool $admin              Whether this is an admin request.
	 * @param bool $login              Whether this is a login request.
	 * @param bool $rest               Whether this is a REST request.
	 * @param bool $ajax               Whether this is an AJAX request.
	 * @param bool $cron               Whether this is a cron request.
	 * @param bool $preview            Whether this is a preview.
	 * @param bool $feed               Whether this is a feed.
	 * @param bool $search             Whether this is a search.
	 * @param bool $error              Whether this is an error response context.
	 * @param bool $password_protected Whether content requires a password.
	 * @param bool $authenticated      Whether a user is authenticated.
	 * @param bool $embed              Whether this is an embed request.
	 * @param bool $no_cache_constant  Whether a no-cache constant is active.
	 */
	public function __construct(
		public readonly bool $multisite,
		public readonly bool $admin,
		public readonly bool $login,
		public readonly bool $rest,
		public readonly bool $ajax,
		public readonly bool $cron,
		public readonly bool $preview,
		public readonly bool $feed,
		public readonly bool $search,
		public readonly bool $error,
		public readonly bool $password_protected,
		public readonly bool $authenticated,
		public readonly bool $embed,
		public readonly bool $no_cache_constant
	) {
	}
}
