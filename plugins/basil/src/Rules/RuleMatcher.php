<?php
/**
 * Nested cache-rule condition matching.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

/**
 * Evaluates canonical match and exclusion trees against request facts.
 */
final class RuleMatcher {

	private const MAX_PATTERN_BYTES = 2048;
	private const MAX_PATH_BYTES    = 8192;

	/**
	 * Determine whether an enabled rule applies to a request.
	 *
	 * Invalid internal trees fail closed so corrupt rule state cannot enable
	 * caching accidentally.
	 *
	 * @param Rule         $rule    Canonical cache rule.
	 * @param MatchContext $context Validated request facts.
	 */
	public function matches( Rule $rule, MatchContext $context ): bool {
		return null !== $this->specificity_for( $rule, $context );
	}

	/**
	 * Return specificity when a rule applies, or null when it does not.
	 *
	 * The exclusion tree only vetoes the match; it never contributes to the
	 * returned specificity.
	 *
	 * @param Rule         $rule    Canonical cache rule.
	 * @param MatchContext $context Validated request facts.
	 */
	public function specificity_for( Rule $rule, MatchContext $context ): ?Specificity {
		if ( ! $rule->enabled ) {
			return null;
		}

		$result = $this->evaluate_tree( $rule->match_tree, $context );
		if ( ! $result['valid'] || ! $result['matched'] ) {
			return null;
		}

		if ( null !== $rule->unless_tree ) {
			$excluded = $this->evaluate_tree( $rule->unless_tree, $context );
			if ( ! $excluded['valid'] || $excluded['matched'] ) {
				return null;
			}
		}

		return $result['specificity'];
	}

	/**
	 * Evaluate one group or leaf, returning null for corrupt internal data.
	 *
	 * @param array<string, mixed> $node    Canonical expression node.
	 * @param MatchContext         $context Validated request facts.
	 * @return array{valid: bool, matched: bool, specificity: Specificity|null}
	 */
	private function evaluate_tree( array $node, MatchContext $context ): array {
		if ( array_key_exists( 'operator', $node ) ) {
			return $this->evaluate_group( $node, $context );
		}

		return $this->evaluate_leaf( $node, $context );
	}

	/**
	 * Evaluate every group branch so corruption cannot hide behind a shortcut.
	 *
	 * @param array<string, mixed> $node    Canonical group node.
	 * @param MatchContext         $context Validated request facts.
	 * @return array{valid: bool, matched: bool, specificity: Specificity|null}
	 */
	private function evaluate_group( array $node, MatchContext $context ): array {
		if (
			! isset( $node['operator'] )
			|| ! is_string( $node['operator'] )
			|| ! isset( $node['conditions'] )
			|| ! is_array( $node['conditions'] )
			|| array() === $node['conditions']
			|| ! array_is_list( $node['conditions'] )
			|| ! in_array( $node['operator'], array( 'all', 'any' ), true )
		) {
			return $this->invalid_result();
		}

		$matched_branches = array();
		$has_false_branch = false;
		foreach ( $node['conditions'] as $condition ) {
			if ( ! is_array( $condition ) || array_is_list( $condition ) ) {
				return $this->invalid_result();
			}

			$result = $this->evaluate_tree( $condition, $context );
			if ( ! $result['valid'] ) {
				return $this->invalid_result();
			}

			if ( $result['matched'] && null !== $result['specificity'] ) {
				$matched_branches[] = $result['specificity'];
			} else {
				$has_false_branch = true;
			}
		}

		if ( 'all' === $node['operator'] ) {
			if ( $has_false_branch ) {
				return $this->unmatched_result();
			}

			if ( array() === $matched_branches ) {
				return $this->invalid_result();
			}

			return $this->matched_result( Specificity::combine( $matched_branches ) );
		}

		return array() === $matched_branches
			? $this->unmatched_result()
			: $this->matched_result( Specificity::strongest( $matched_branches ) );
	}

	/**
	 * Evaluate one supported condition leaf.
	 *
	 * @param array<string, mixed> $node    Canonical leaf node.
	 * @param MatchContext         $context Validated request facts.
	 * @return array{valid: bool, matched: bool, specificity: Specificity|null}
	 */
	private function evaluate_leaf( array $node, MatchContext $context ): array {
		if ( ! isset( $node['type'] ) || ! is_string( $node['type'] ) ) {
			return $this->invalid_result();
		}

		if ( 'site' === $node['type'] ) {
			return $this->matched_result( Specificity::leaf( Specificity::SITE ) );
		}

		if ( 'content' === $node['type'] ) {
			if ( ! isset( $node['content_id'] ) || ! is_int( $node['content_id'] ) ) {
				return $this->invalid_result();
			}

			return $node['content_id'] === $context->content_id
				? $this->matched_result( Specificity::leaf( Specificity::EXACT_CONTENT ) )
				: $this->unmatched_result();
		}

		if ( 'post_type' === $node['type'] ) {
			if ( ! isset( $node['post_type'] ) || ! is_string( $node['post_type'] ) ) {
				return $this->invalid_result();
			}

			return $node['post_type'] === $context->post_type
				? $this->matched_result( Specificity::leaf( Specificity::POST_TYPE ) )
				: $this->unmatched_result();
		}

		if ( 'category' === $node['type'] ) {
			if ( ! isset( $node['category_id'] ) || ! is_int( $node['category_id'] ) ) {
				return $this->invalid_result();
			}

			$depth = $context->category_depth( $node['category_id'] );

			return null !== $depth
				? $this->matched_result( Specificity::leaf( Specificity::CATEGORY, $depth ) )
				: $this->unmatched_result();
		}

		if ( 'path' === $node['type'] ) {
			if ( ! isset( $node['pattern'] ) || ! is_string( $node['pattern'] ) ) {
				return $this->invalid_result();
			}

			$matches = $this->path_matches( $node['pattern'], $context->path );
			if ( null === $matches ) {
				return $this->invalid_result();
			}

			if ( ! $matches ) {
				return $this->unmatched_result();
			}

			if ( ! str_contains( $node['pattern'], '*' ) ) {
				return $this->matched_result( Specificity::leaf( Specificity::LITERAL_PATH ) );
			}

			$literal_bytes = strlen( str_replace( '*', '', $node['pattern'] ) );

			return $this->matched_result(
				Specificity::leaf( Specificity::WILDCARD_PATH, $literal_bytes )
			);
		}

		return $this->invalid_result();
	}

	/**
	 * Create an invalid expression result.
	 *
	 * @return array{valid: false, matched: false, specificity: null}
	 */
	private function invalid_result(): array {
		return array(
			'valid'       => false,
			'matched'     => false,
			'specificity' => null,
		);
	}

	/**
	 * Create a valid false expression result.
	 *
	 * @return array{valid: true, matched: false, specificity: null}
	 */
	private function unmatched_result(): array {
		return array(
			'valid'       => true,
			'matched'     => false,
			'specificity' => null,
		);
	}

	/**
	 * Create a valid true expression result.
	 *
	 * @param Specificity $specificity Matched expression specificity.
	 * @return array{valid: true, matched: true, specificity: Specificity}
	 */
	private function matched_result( Specificity $specificity ): array {
		return array(
			'valid'       => true,
			'matched'     => true,
			'specificity' => $specificity,
		);
	}

	/**
	 * Match a case-sensitive path glob where only an asterisk is special.
	 *
	 * @param string $pattern Canonical path glob.
	 * @param string $path    Exact queryless request path.
	 */
	private function path_matches( string $pattern, string $path ): ?bool {
		if (
			'' === $pattern
			|| '/' !== $pattern[0]
			|| self::MAX_PATTERN_BYTES < strlen( $pattern )
			|| false !== strpbrk( $pattern, '?#\\' )
			|| 1 === preg_match( '/[\x00-\x1F\x7F]/', $pattern )
			|| '' === $path
			|| '/' !== $path[0]
			|| self::MAX_PATH_BYTES < strlen( $path )
			|| false !== strpbrk( $path, '?#\\' )
			|| 1 === preg_match( '/[\x00-\x20\x7F]/', $path )
		) {
			return null;
		}

		if ( ! str_contains( $pattern, '*' ) ) {
			return $pattern === $path;
		}

		$segments    = explode( '*', $pattern );
		$last_index  = count( $segments ) - 1;
		$path_length = strlen( $path );
		$offset      = 0;
		foreach ( $segments as $index => $segment ) {
			if ( '' === $segment ) {
				continue;
			}

			if ( 0 === $index ) {
				if ( ! str_starts_with( $path, $segment ) ) {
					return false;
				}

				$offset = strlen( $segment );
				continue;
			}

			if ( $last_index === $index ) {
				$suffix_offset = $path_length - strlen( $segment );
				if (
					$suffix_offset < $offset
					|| 0 !== substr_compare( $path, $segment, $suffix_offset )
				) {
					return false;
				}

				$offset = $path_length;
				continue;
			}

			$position = strpos( $path, $segment, $offset );
			if ( false === $position ) {
				return false;
			}

			$offset = $position + strlen( $segment );
		}

		return true;
	}
}
