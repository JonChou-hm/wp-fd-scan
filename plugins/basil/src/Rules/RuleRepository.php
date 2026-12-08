<?php
/**
 * Versioned WordPress option persistence for cache rules.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Rules;

use Closure;
use WP_Upgrader;

/**
 * Owns Basil's private rule collection and creation sequence.
 */
final class RuleRepository {

	private const COLLECTION_OPTION = 'basil_cache_rules_v1';
	private const SEQUENCE_OPTION   = 'basil_cache_rule_sequence_v1';
	private const LOCK_NAME         = 'basil_cache_rules_v1';
	private const STORAGE_VERSION   = 1;

	/**
	 * Canonical rule validator.
	 *
	 * @var RuleValidator
	 */
	private RuleValidator $validator;

	/**
	 * Create the repository.
	 *
	 * @param RuleValidator $validator Canonical rule validator.
	 */
	public function __construct( RuleValidator $validator ) {
		$this->validator = $validator;
	}

	/**
	 * Initialize an empty, versioned rule store without creating a cache rule.
	 *
	 * @throws RuleRepositoryException When existing state is invalid or cannot be initialized.
	 */
	public function initialize(): void {
		$this->with_lock(
			function (): void {
				$collection_exists = null !== get_option( self::COLLECTION_OPTION, null );
				$sequence_exists   = null !== get_option( self::SEQUENCE_OPTION, null );

				$this->read_state();
				$this->read_sequence();

				if ( ! $collection_exists ) {
					$this->write_option(
						self::COLLECTION_OPTION,
						array(
							'storage_version' => self::STORAGE_VERSION,
							'revision'        => 0,
							'rules'           => array(),
						)
					);
				}

				if ( $sequence_exists ) {
					return;
				}

				try {
					$this->write_option( self::SEQUENCE_OPTION, 0 );
				} catch ( RuleRepositoryException $exception ) {
					if ( ! $collection_exists ) {
						delete_option( self::COLLECTION_OPTION );
					}

					throw $exception;
				}
			}
		);
	}

	/**
	 * Remove every option owned by the rule store, including an abandoned lock.
	 */
	public function remove_all(): bool {
		$collection_removed = $this->delete_option_if_present( self::COLLECTION_OPTION );
		$sequence_removed   = $this->delete_option_if_present( self::SEQUENCE_OPTION );
		$lock_removed       = $this->delete_option_if_present( self::LOCK_NAME . '.lock' );

		return $collection_removed && $sequence_removed && $lock_removed;
	}

	/**
	 * Return all rules in stable creation order.
	 *
	 * @return list<Rule>
	 * @throws RuleRepositoryException When stored state is corrupt.
	 */
	public function all(): array {
		return $this->read_state()['rules'];
	}

	/**
	 * Create a rule with a repository-owned UUID and sequence.
	 *
	 * @param array<string, mixed> $attributes Validatable rule attributes.
	 * @throws RuleRepositoryException When persistence cannot complete safely.
	 */
	public function create( array $attributes ): Rule {
		return $this->with_lock(
			function () use ( $attributes ): Rule {
				$state    = $this->read_state();
				$sequence = $this->read_sequence();
				foreach ( $state['rules'] as $stored_rule ) {
					$sequence = max( $sequence, $stored_rule->creation_sequence );
				}

				if ( PHP_INT_MAX === $sequence ) {
					$this->fail( 'sequence_exhausted' );
				}

				$next_sequence                   = $sequence + 1;
				$attributes['schema_version']    = Rule::SCHEMA_VERSION;
				$attributes['id']                = wp_generate_uuid4();
				$attributes['creation_sequence'] = $next_sequence;
				$rule                            = $this->validator->validate( $attributes );

				foreach ( $state['rules'] as $stored_rule ) {
					if ( $stored_rule->id === $rule->id ) {
						$this->fail( 'duplicate_id' );
					}
				}

				$this->write_sequence( $next_sequence );
				$rules          = $state['rules'];
				$rules[]        = $rule;
				$state['rules'] = $rules;
				$this->write_state( $state );

				return $rule;
			}
		);
	}

	/**
	 * Replace editable fields while preserving identity and creation order.
	 *
	 * @param string               $rule_id    Canonical rule UUID.
	 * @param array<string, mixed> $attributes Validatable rule attributes.
	 * @throws RuleRepositoryException When persistence cannot complete safely.
	 */
	public function update( string $rule_id, array $attributes ): Rule {
		return $this->with_lock(
			function () use ( $rule_id, $attributes ): Rule {
				$state = $this->read_state();
				$index = $this->find_index( $state['rules'], $rule_id );
				if ( null === $index ) {
					$this->fail( 'not_found' );
				}

				$current                    = $state['rules'][ $index ];
				$input                      = array_merge( $current->to_array(), $attributes );
				$input['schema_version']    = Rule::SCHEMA_VERSION;
				$input['id']                = $current->id;
				$input['creation_sequence'] = $current->creation_sequence;
				$updated                    = $this->validator->validate( $input );
				array_splice( $state['rules'], $index, 1, array( $updated ) );
				$this->write_state( $state );

				return $updated;
			}
		);
	}

	/**
	 * Enable or disable a stored rule.
	 *
	 * @param string $rule_id Canonical rule UUID.
	 * @param bool   $enabled Desired enabled state.
	 * @throws RuleRepositoryException When persistence cannot complete safely.
	 */
	public function set_enabled( string $rule_id, bool $enabled ): Rule {
		return $this->with_lock(
			function () use ( $rule_id, $enabled ): Rule {
				$state = $this->read_state();
				$index = $this->find_index( $state['rules'], $rule_id );
				if ( null === $index ) {
					$this->fail( 'not_found' );
				}

				$input            = $state['rules'][ $index ]->to_array();
				$input['enabled'] = $enabled;
				$updated          = $this->validator->validate( $input );
				if ( $state['rules'][ $index ]->enabled === $enabled ) {
					return $updated;
				}

				array_splice( $state['rules'], $index, 1, array( $updated ) );
				$this->write_state( $state );

				return $updated;
			}
		);
	}

	/**
	 * Delete one stored rule.
	 *
	 * @param string $rule_id Canonical rule UUID.
	 * @throws RuleRepositoryException When persistence cannot complete safely.
	 */
	public function delete( string $rule_id ): void {
		$this->with_lock(
			function () use ( $rule_id ): void {
				$state = $this->read_state();
				$index = $this->find_index( $state['rules'], $rule_id );
				if ( null === $index ) {
					$this->fail( 'not_found' );
				}

				array_splice( $state['rules'], $index, 1 );
				$this->write_state( $state );
			}
		);
	}

	/**
	 * Read and validate the versioned collection.
	 *
	 * @return array{revision: int, rules: list<Rule>}
	 * @throws RuleRepositoryException When stored state is corrupt.
	 */
	private function read_state(): array {
		$stored = get_option( self::COLLECTION_OPTION, null );
		if ( null === $stored ) {
			return array(
				'revision' => 0,
				'rules'    => array(),
			);
		}

		if (
			! is_array( $stored )
			|| array() !== array_diff(
				array_keys( $stored ),
				array( 'storage_version', 'revision', 'rules' )
			)
			|| ! isset( $stored['storage_version'], $stored['revision'], $stored['rules'] )
			|| self::STORAGE_VERSION !== $stored['storage_version']
			|| ! is_int( $stored['revision'] )
			|| 0 > $stored['revision']
			|| ! is_array( $stored['rules'] )
			|| ! array_is_list( $stored['rules'] )
		) {
			$this->fail( 'corrupt_collection' );
		}

		$rules     = array();
		$ids       = array();
		$sequences = array();
		try {
			foreach ( $stored['rules'] as $stored_rule ) {
				if ( ! is_array( $stored_rule ) ) {
					$this->fail( 'corrupt_collection' );
				}

				$rule = $this->validator->validate( $stored_rule );
				if (
					isset( $ids[ $rule->id ] )
					|| isset( $sequences[ $rule->creation_sequence ] )
				) {
					$this->fail( 'corrupt_collection' );
				}

				$ids[ $rule->id ]                      = true;
				$sequences[ $rule->creation_sequence ] = true;
				$rules[]                               = $rule;
			}
		} catch ( RuleValidationException ) {
			$this->fail( 'corrupt_collection' );
		}

		usort(
			$rules,
			static fn ( Rule $left, Rule $right ): int =>
				$left->creation_sequence <=> $right->creation_sequence
		);

		return array(
			'revision' => $stored['revision'],
			'rules'    => $rules,
		);
	}

	/**
	 * Persist a changed collection with a new revision.
	 *
	 * @param array{revision: int, rules: list<Rule>} $state Canonical state.
	 * @throws RuleRepositoryException When the write fails.
	 */
	private function write_state( array $state ): void {
		if ( PHP_INT_MAX === $state['revision'] ) {
			$this->fail( 'revision_exhausted' );
		}

		$value = array(
			'storage_version' => self::STORAGE_VERSION,
			'revision'        => $state['revision'] + 1,
			'rules'           => array_map(
				static fn ( Rule $rule ): array => $rule->to_array(),
				$state['rules']
			),
		);

		$this->write_option( self::COLLECTION_OPTION, $value );
	}

	/**
	 * Read the monotonic sequence counter.
	 *
	 * @throws RuleRepositoryException When stored state is corrupt.
	 */
	private function read_sequence(): int {
		$stored = get_option( self::SEQUENCE_OPTION, null );
		if ( null === $stored ) {
			return 0;
		}

		if ( is_int( $stored ) ) {
			if ( 0 > $stored ) {
				$this->fail( 'corrupt_sequence' );
			}

			return $stored;
		}

		if (
			! is_string( $stored )
			|| 1 !== preg_match( '/\A(?:0|[1-9][0-9]*)\z/D', $stored )
		) {
			$this->fail( 'corrupt_sequence' );
		}

		$maximum = (string) PHP_INT_MAX;
		if (
			strlen( $stored ) > strlen( $maximum )
			|| (
				strlen( $stored ) === strlen( $maximum )
				&& strcmp( $stored, $maximum ) > 0
			)
		) {
			$this->fail( 'corrupt_sequence' );
		}

		return (int) $stored;
	}

	/**
	 * Persist a changed sequence counter before publishing a new rule.
	 *
	 * @param int $sequence New sequence value.
	 * @throws RuleRepositoryException When the write fails.
	 */
	private function write_sequence( int $sequence ): void {
		$this->write_option( self::SEQUENCE_OPTION, $sequence );
	}

	/**
	 * Add or update one explicitly non-autoloaded option.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Serializable value.
	 * @throws RuleRepositoryException When the write fails.
	 */
	private function write_option( string $name, mixed $value ): void {
		$exists  = null !== get_option( $name, null );
		$written = $exists
			? update_option( $name, $value, false )
			: add_option( $name, $value, '', false );

		if ( ! $written ) {
			$this->fail( 'write_failed' );
		}
	}

	/**
	 * Delete one repository option while treating absence as success.
	 *
	 * @param string $name Exact repository-owned option name.
	 */
	private function delete_option_if_present( string $name ): bool {
		if ( null === get_option( $name, null ) ) {
			return true;
		}

		return delete_option( $name );
	}

	/**
	 * Find a rule position by canonical UUID.
	 *
	 * @param array  $rules   Canonical rules.
	 * @param string $rule_id Rule UUID.
	 * @phpstan-param list<Rule> $rules
	 */
	private function find_index( array $rules, string $rule_id ): ?int {
		foreach ( $rules as $index => $rule ) {
			if ( $rule_id === $rule->id ) {
				return $index;
			}
		}

		return null;
	}

	/**
	 * Execute one mutation under WordPress's atomic option lock.
	 *
	 * @template T
	 * @param Closure $operation Mutation callback.
	 * @phpstan-param Closure(): T $operation
	 * @return T
	 * @throws RuleRepositoryException When the lock is unavailable.
	 */
	private function with_lock( Closure $operation ): mixed {
		// These static helpers touch only our named option, never plugin activation.
		// See https://developer.wordpress.org/reference/classes/wp_upgrader/create_lock/.
		if ( ! class_exists( WP_Upgrader::class, false ) ) {
			$upgrader_file = ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			if ( ! is_readable( $upgrader_file ) || false === include_once $upgrader_file ) {
				$this->fail( 'lock_provider_unavailable' );
			}
		}

		if ( ! class_exists( WP_Upgrader::class, false ) ) {
			$this->fail( 'lock_provider_unavailable' );
		}

		if ( ! WP_Upgrader::create_lock( self::LOCK_NAME, 30 ) ) {
			$this->fail( 'locked' );
		}

		try {
			return $operation();
		} finally {
			WP_Upgrader::release_lock( self::LOCK_NAME );
		}
	}

	/**
	 * Stop persistence with a stable non-rendered reason.
	 *
	 * @param string $reason Repository-safe reason code.
	 * @throws RuleRepositoryException Always.
	 */
	private function fail( string $reason ): never {
		$failure = RuleRepositoryException::for_reason( $reason );

		throw $failure;
	}
}
