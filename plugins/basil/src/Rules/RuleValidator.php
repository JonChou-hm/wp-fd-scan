<?php
/**
 * Cache rule schema validation.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

/**
 * Converts untrusted rule data into the canonical version-one schema.
 */
final class RuleValidator {

	private const MAX_GROUP_DEPTH = 5;
	private const MAX_TREE_LEAVES = 100;
	private const MAX_NAME_BYTES  = 191;
	private const MAX_PATH_BYTES  = 2048;

	/**
	 * WordPress reference validator.
	 *
	 * @var ReferenceValidator
	 */
	private ReferenceValidator $references;

	/**
	 * Cache profile validator.
	 *
	 * @var ProfileValidator
	 */
	private ProfileValidator $profiles;

	/**
	 * Create the schema validator.
	 *
	 * @param ReferenceValidator    $references WordPress reference boundary.
	 * @param ProfileValidator|null $profiles   Optional profile validator.
	 */
	public function __construct(
		ReferenceValidator $references,
		?ProfileValidator $profiles = null
	) {
		$this->references = $references;
		$this->profiles   = $profiles ?? new ProfileValidator();
	}

	/**
	 * Validate and normalize one rule.
	 *
	 * @param array<string, mixed> $input Untrusted rule data.
	 * @throws RuleValidationException When any field or reference is invalid.
	 */
	public function validate( array $input ): Rule {
		$this->assert_keys(
			$input,
			array(
				'schema_version',
				'id',
				'creation_sequence',
				'name',
				'enabled',
				'priority',
				'action',
				'profile',
				'match',
				'unless',
			),
			'rule'
		);

		$required = array(
			'schema_version',
			'id',
			'creation_sequence',
			'name',
			'enabled',
			'priority',
			'action',
			'match',
		);
		$this->assert_required( $input, $required, 'rule' );

		$this->normalize_integer(
			$input['schema_version'],
			'rule.schema_version',
			Rule::SCHEMA_VERSION,
			Rule::SCHEMA_VERSION
		);
		$id          = $this->normalize_uuid( $input['id'], 'rule.id' );
		$sequence    = $this->normalize_integer(
			$input['creation_sequence'],
			'rule.creation_sequence',
			1,
			PHP_INT_MAX
		);
		$name        = $this->normalize_name( $input['name'], 'rule.name' );
		$enabled     = $this->normalize_boolean( $input['enabled'], 'rule.enabled' );
		$priority    = $this->normalize_integer(
			$input['priority'],
			'rule.priority',
			-2147483648,
			2147483647
		);
		$action      = $this->normalize_action( $input['action'], 'rule.action' );
		$match_tree  = $this->normalize_tree( $input['match'], 'rule.match', true );
		$unless_tree = null;

		if ( array_key_exists( 'unless', $input ) && null !== $input['unless'] ) {
			$unless_tree = $this->normalize_tree( $input['unless'], 'rule.unless', false );
		}

		$profile = null;
		if ( Rule::ACTION_CACHE === $action ) {
			if ( ! array_key_exists( 'profile', $input ) ) {
				$this->fail( 'rule.profile', 'is required for cache actions' );
			}

			$profile = $this->profiles->validate( $input['profile'], 'rule.profile' );
		} elseif ( array_key_exists( 'profile', $input ) && null !== $input['profile'] ) {
			$this->fail( 'rule.profile', 'must be null for bypass actions' );
		}

		return new Rule(
			$id,
			$sequence,
			$name,
			$enabled,
			$priority,
			$action,
			$profile,
			$match_tree,
			$unless_tree
		);
	}

	/**
	 * Normalize a complete expression tree.
	 *
	 * @param mixed  $input      Untrusted tree.
	 * @param string $path       Field path.
	 * @param bool   $allow_site Whether the site leaf is allowed.
	 * @return array<string, mixed>
	 */
	private function normalize_tree( mixed $input, string $path, bool $allow_site ): array {
		$leaf_count = 0;
		$site_count = 0;
		$tree       = $this->normalize_node(
			$input,
			$path,
			1,
			$allow_site,
			$leaf_count,
			$site_count
		);

		if ( 0 === $leaf_count ) {
			$this->fail( $path, 'must contain at least one leaf' );
		}

		if ( 0 < $site_count && 1 !== $leaf_count ) {
			$this->fail( $path, 'a site leaf must be the only leaf in its tree' );
		}

		return $tree;
	}

	/**
	 * Normalize one group or leaf node recursively.
	 *
	 * @param mixed  $input       Untrusted node.
	 * @param string $path        Field path.
	 * @param int    $group_depth Current group depth.
	 * @param bool   $allow_site  Whether the site leaf is allowed.
	 * @param int    $leaf_count  Running leaf count.
	 * @param int    $site_count  Running site-leaf count.
	 * @return array<string, mixed>
	 */
	private function normalize_node(
		mixed $input,
		string $path,
		int $group_depth,
		bool $allow_site,
		int &$leaf_count,
		int &$site_count
	): array {
		if ( ! is_array( $input ) || array_is_list( $input ) ) {
			$this->fail( $path, 'must be a group or leaf object' );
		}

		if ( array_key_exists( 'operator', $input ) ) {
			return $this->normalize_group(
				$input,
				$path,
				$group_depth,
				$allow_site,
				$leaf_count,
				$site_count
			);
		}

		return $this->normalize_leaf( $input, $path, $allow_site, $leaf_count, $site_count );
	}

	/**
	 * Normalize an AND or OR group.
	 *
	 * @param array<mixed> $input       Untrusted group.
	 * @param string       $path        Field path.
	 * @param int          $group_depth Current group depth.
	 * @param bool         $allow_site  Whether the site leaf is allowed.
	 * @param int          $leaf_count  Running leaf count.
	 * @param int          $site_count  Running site-leaf count.
	 * @return array{operator: string, conditions: list<array<string, mixed>>}
	 */
	private function normalize_group(
		array $input,
		string $path,
		int $group_depth,
		bool $allow_site,
		int &$leaf_count,
		int &$site_count
	): array {
		if ( self::MAX_GROUP_DEPTH < $group_depth ) {
			$this->fail( $path, 'exceeds the maximum group depth' );
		}

		$this->assert_keys( $input, array( 'operator', 'conditions' ), $path );
		$this->assert_required( $input, array( 'operator', 'conditions' ), $path );

		if ( ! is_string( $input['operator'] ) ) {
			$this->fail( $path . '.operator', 'must be all or any' );
		}

		$operator = strtolower( trim( $input['operator'] ) );
		if ( ! in_array( $operator, array( 'all', 'any' ), true ) ) {
			$this->fail( $path . '.operator', 'must be all or any' );
		}

		if ( ! is_array( $input['conditions'] ) || ! array_is_list( $input['conditions'] ) ) {
			$this->fail( $path . '.conditions', 'must be a list' );
		}

		if ( array() === $input['conditions'] ) {
			$this->fail( $path . '.conditions', 'must not be empty' );
		}

		$conditions = array();
		foreach ( $input['conditions'] as $index => $condition ) {
			$conditions[] = $this->normalize_node(
				$condition,
				$path . '.conditions.' . $index,
				$group_depth + 1,
				$allow_site,
				$leaf_count,
				$site_count
			);
		}

		return array(
			'operator'   => $operator,
			'conditions' => $conditions,
		);
	}

	/**
	 * Normalize one supported condition leaf.
	 *
	 * @param array<mixed> $input      Untrusted leaf.
	 * @param string       $path       Field path.
	 * @param bool         $allow_site Whether the site leaf is allowed.
	 * @param int          $leaf_count Running leaf count.
	 * @param int          $site_count Running site-leaf count.
	 * @return array<string, mixed>
	 */
	private function normalize_leaf(
		array $input,
		string $path,
		bool $allow_site,
		int &$leaf_count,
		int &$site_count
	): array {
		if ( ! isset( $input['type'] ) || ! is_string( $input['type'] ) ) {
			$this->fail( $path . '.type', 'must identify a supported leaf' );
		}

		++$leaf_count;
		if ( self::MAX_TREE_LEAVES < $leaf_count ) {
			$this->fail( $path, 'exceeds the maximum leaf count' );
		}

		$type = strtolower( trim( $input['type'] ) );
		if ( 'site' === $type ) {
			$this->assert_keys( $input, array( 'type' ), $path );
			if ( ! $allow_site ) {
				$this->fail( $path, 'site leaves are not allowed in unless trees' );
			}

			++$site_count;

			return array( 'type' => 'site' );
		}

		if ( 'content' === $type ) {
			$this->assert_keys( $input, array( 'type', 'content_id' ), $path );
			$this->assert_required( $input, array( 'content_id' ), $path );
			$content_id = $this->normalize_integer(
				$input['content_id'],
				$path . '.content_id',
				1,
				PHP_INT_MAX
			);

			if ( ! $this->references->is_public_content( $content_id ) ) {
				$this->fail( $path . '.content_id', 'must reference public content' );
			}

			return array(
				'type'       => 'content',
				'content_id' => $content_id,
			);
		}

		if ( 'post_type' === $type ) {
			$this->assert_keys( $input, array( 'type', 'post_type' ), $path );
			$this->assert_required( $input, array( 'post_type' ), $path );
			$post_type = $this->normalize_post_type( $input['post_type'], $path . '.post_type' );

			if ( ! $this->references->is_public_post_type( $post_type ) ) {
				$this->fail( $path . '.post_type', 'must reference a public post type' );
			}

			return array(
				'type'      => 'post_type',
				'post_type' => $post_type,
			);
		}

		if ( 'category' === $type ) {
			$this->assert_keys( $input, array( 'type', 'category_id' ), $path );
			$this->assert_required( $input, array( 'category_id' ), $path );
			$category_id = $this->normalize_integer(
				$input['category_id'],
				$path . '.category_id',
				1,
				PHP_INT_MAX
			);

			if ( ! $this->references->is_category( $category_id ) ) {
				$this->fail( $path . '.category_id', 'must reference a category' );
			}

			return array(
				'type'        => 'category',
				'category_id' => $category_id,
			);
		}

		if ( 'path' === $type ) {
			$this->assert_keys( $input, array( 'type', 'pattern' ), $path );
			$this->assert_required( $input, array( 'pattern' ), $path );

			return array(
				'type'    => 'path',
				'pattern' => $this->normalize_path( $input['pattern'], $path . '.pattern' ),
			);
		}

		$this->fail( $path . '.type', 'must identify a supported leaf' );
	}

	/**
	 * Normalize a canonical UUID.
	 *
	 * @param mixed  $input Untrusted value.
	 * @param string $path  Field path.
	 */
	private function normalize_uuid( mixed $input, string $path ): string {
		if ( ! is_string( $input ) ) {
			$this->fail( $path, 'must be a UUID' );
		}

		$value = strtolower( trim( $input ) );
		$valid = preg_match(
			'/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/D',
			$value
		);
		if ( 1 !== $valid ) {
			$this->fail( $path, 'must be a canonical UUID' );
		}

		return $value;
	}

	/**
	 * Normalize a display name without preparing it for output.
	 *
	 * @param mixed  $input Untrusted value.
	 * @param string $path  Field path.
	 */
	private function normalize_name( mixed $input, string $path ): string {
		if ( ! is_string( $input ) || 1 !== preg_match( '//u', $input ) ) {
			$this->fail( $path, 'must be valid UTF-8 text' );
		}

		$value = preg_replace( '/\s+/u', ' ', trim( $input ) );
		if ( null === $value || '' === $value ) {
			$this->fail( $path, 'must not be empty' );
		}

		if ( self::MAX_NAME_BYTES < strlen( $value ) ) {
			$this->fail( $path, 'is too long' );
		}

		return $value;
	}

	/**
	 * Normalize a boolean field.
	 *
	 * @param mixed  $input Untrusted value.
	 * @param string $path  Field path.
	 */
	private function normalize_boolean( mixed $input, string $path ): bool {
		if ( is_bool( $input ) ) {
			return $input;
		}

		if ( 1 === $input || '1' === $input ) {
			return true;
		}

		if ( 0 === $input || '0' === $input ) {
			return false;
		}

		if ( is_string( $input ) ) {
			$value = strtolower( trim( $input ) );
			if ( 'true' === $value ) {
				return true;
			}

			if ( 'false' === $value ) {
				return false;
			}
		}

		$this->fail( $path, 'must be boolean' );
	}

	/**
	 * Normalize a rule action.
	 *
	 * @param mixed  $input Untrusted value.
	 * @param string $path  Field path.
	 */
	private function normalize_action( mixed $input, string $path ): string {
		if ( ! is_string( $input ) ) {
			$this->fail( $path, 'must be cache or bypass' );
		}

		$value = strtolower( trim( $input ) );
		if ( ! in_array( $value, array( Rule::ACTION_CACHE, Rule::ACTION_BYPASS ), true ) ) {
			$this->fail( $path, 'must be cache or bypass' );
		}

		return $value;
	}

	/**
	 * Normalize a post type name.
	 *
	 * @param mixed  $input Untrusted value.
	 * @param string $path  Field path.
	 */
	private function normalize_post_type( mixed $input, string $path ): string {
		if ( ! is_string( $input ) ) {
			$this->fail( $path, 'must be a post type name' );
		}

		$value = strtolower( trim( $input ) );
		if ( 1 !== preg_match( '/\A[a-z0-9_-]{1,20}\z/D', $value ) ) {
			$this->fail( $path, 'must be a valid post type name' );
		}

		return $value;
	}

	/**
	 * Normalize a queryless case-sensitive URL path pattern.
	 *
	 * @param mixed  $input Untrusted value.
	 * @param string $path  Field path.
	 */
	private function normalize_path( mixed $input, string $path ): string {
		if ( ! is_string( $input ) || '' === $input || '/' !== $input[0] ) {
			$this->fail( $path, 'must begin with a slash' );
		}

		if ( self::MAX_PATH_BYTES < strlen( $input ) ) {
			$this->fail( $path, 'is too long' );
		}

		if ( false !== strpbrk( $input, '?#\\' ) ) {
			$this->fail( $path, 'must not contain a query, fragment, or backslash' );
		}

		if ( 1 === preg_match( '/[\x00-\x1F\x7F]/', $input ) ) {
			$this->fail( $path, 'must not contain control characters' );
		}

		return $input;
	}

	/**
	 * Normalize a bounded integer.
	 *
	 * @param mixed  $input Untrusted value.
	 * @param string $path  Field path.
	 * @param int    $min   Inclusive lower bound.
	 * @param int    $max   Inclusive upper bound.
	 */
	private function normalize_integer( mixed $input, string $path, int $min, int $max ): int {
		if ( is_string( $input ) ) {
			$input = trim( $input );
		}

		$value = filter_var(
			$input,
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => $min,
					'max_range' => $max,
				),
			)
		);

		if ( false === $value ) {
			$this->fail( $path, "must be an integer from {$min} through {$max}" );
		}

		return $value;
	}

	/**
	 * Reject unexpected fields.
	 *
	 * @param array<mixed> $input   Input object.
	 * @param string[]     $allowed Allowed keys.
	 * @param string       $path    Parent field path.
	 */
	private function assert_keys( array $input, array $allowed, string $path ): void {
		if ( array() !== array_diff( array_keys( $input ), $allowed ) ) {
			$this->fail( $path, 'contains unknown fields' );
		}
	}

	/**
	 * Require fields to exist even when their value is null.
	 *
	 * @param array<mixed> $input    Input object.
	 * @param string[]     $required Required keys.
	 * @param string       $path     Parent field path.
	 */
	private function assert_required( array $input, array $required, string $path ): void {
		foreach ( $required as $field ) {
			if ( ! array_key_exists( $field, $input ) ) {
				$this->fail( $path . '.' . $field, 'is required' );
			}
		}
	}

	/**
	 * Stop validation with non-rendered field context.
	 *
	 * @param string $path   Field path.
	 * @param string $reason Developer-facing reason.
	 * @throws RuleValidationException Always.
	 */
	private function fail( string $path, string $reason ): never {
		$failure = RuleValidationException::for_field( $path, $reason );

		throw $failure;
	}
}
