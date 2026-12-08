<?php
/**
 * Request facts used by the rule matcher.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

use InvalidArgumentException;

/**
 * Immutable, query-independent facts about one WordPress request.
 */
final class MatchContext {

	/**
	 * Category IDs applicable to the request, keyed to taxonomy depth.
	 *
	 * @var array<int, int>
	 */
	private array $category_depths;

	/**
	 * Create a validated matching context.
	 *
	 * Category facts include directly assigned or queried categories and all
	 * their ancestors. Depth is zero for a top-level category.
	 *
	 * @param string          $path             Exact queryless request path.
	 * @param int|null        $content_id       Singular public content ID.
	 * @param string|null     $post_type        Singular or archive post type.
	 * @param array<int, int> $category_depths  Applicable category depths.
	 * @throws InvalidArgumentException For invalid internal request facts.
	 */
	public function __construct(
		public readonly string $path,
		public readonly ?int $content_id,
		public readonly ?string $post_type,
		array $category_depths
	) {
		if (
			'' === $path
			|| '/' !== $path[0]
			|| false !== strpbrk( $path, '?#' )
			|| 1 === preg_match( '/[\x00-\x20\x7F]/', $path )
		) {
			throw new InvalidArgumentException( 'The match path must be a safe queryless path.' );
		}

		if ( null !== $content_id && 1 > $content_id ) {
			throw new InvalidArgumentException( 'The content ID must be positive.' );
		}

		if (
			null !== $post_type
			&& 1 !== preg_match( '/\A[a-z0-9_-]{1,20}\z/D', $post_type )
		) {
			throw new InvalidArgumentException( 'The post type must be canonical.' );
		}

		foreach ( $category_depths as $category_id => $depth ) {
			if ( 1 > $category_id || 0 > $depth ) {
				throw new InvalidArgumentException(
					'Category facts must contain positive IDs and valid depths.'
				);
			}
		}

		ksort( $category_depths, SORT_NUMERIC );
		$this->category_depths = $category_depths;
	}

	/**
	 * Return the configured category depth when it applies to this request.
	 *
	 * @param int $category_id Category term ID.
	 */
	public function category_depth( int $category_id ): ?int {
		return $this->category_depths[ $category_id ] ?? null;
	}
}
