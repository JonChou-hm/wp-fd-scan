<?php
/**
 * Condition registry.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Condition;

defined( 'ABSPATH' ) || exit;

/**
 * Holds built-in and filtered conditions; rejects invalid/duplicate keys.
 */
final class ConditionRegistry {

	/** @var array<string, Condition> */
	private $conditions = array();

	/**
	 * Build registry with the five Free built-ins.
	 *
	 * @return self
	 */
	public static function boot_defaults() {
		$registry = new self();
		$builtins = array(
			new Condition( 'new', __( 'New', 'sanestly-condition-manager' ), 'https://schema.org/NewCondition' ),
			new Condition( 'used', __( 'Used', 'sanestly-condition-manager' ), 'https://schema.org/UsedCondition' ),
			new Condition( 'refurbished', __( 'Refurbished', 'sanestly-condition-manager' ), 'https://schema.org/RefurbishedCondition' ),
			new Condition( 'open_box', __( 'Open box', 'sanestly-condition-manager' ), 'https://schema.org/UsedCondition' ),
			new Condition( 'damaged', __( 'Damaged', 'sanestly-condition-manager' ), 'https://schema.org/DamagedCondition' ),
		);
		foreach ( $builtins as $condition ) {
			$registry->add( $condition );
		}
		return $registry;
	}

	/**
	 * @param Condition $condition Condition to register.
	 * @return bool True when accepted.
	 */
	public function add( Condition $condition ) {
		$key = $condition->key();
		if ( '' === $key || ! preg_match( '/^[a-z0-9_]+$/', $key ) ) {
			return false;
		}
		if ( 'none' === $key || isset( $this->conditions[ $key ] ) ) {
			return false;
		}
		if ( '' === $condition->label() || '' === $condition->schema_url() ) {
			return false;
		}
		if ( 0 !== strpos( $condition->schema_url(), 'https://schema.org/' ) ) {
			return false;
		}
		$this->conditions[ $key ] = $condition;
		return true;
	}

	/**
	 * Replace registry contents from a filtered list (sncm_conditions).
	 *
	 * @param mixed $items Filtered value (expected list of Condition).
	 * @return void
	 */
	public function replace_from_filter( $items ) {
		if ( ! is_array( $items ) ) {
			return;
		}
		$next = array();
		foreach ( $items as $item ) {
			if ( ! $item instanceof Condition ) {
				continue;
			}
			$key = $item->key();
			if ( '' === $key || ! preg_match( '/^[a-z0-9_]+$/', $key ) || 'none' === $key ) {
				continue;
			}
			if ( isset( $next[ $key ] ) ) {
				continue;
			}
			if ( '' === $item->label() || 0 !== strpos( $item->schema_url(), 'https://schema.org/' ) ) {
				continue;
			}
			$next[ $key ] = $item;
		}
		if ( ! empty( $next ) ) {
			$this->conditions = $next;
		}
	}

	/**
	 * @return array<string, Condition>
	 */
	public function all() {
		return $this->conditions;
	}

	/**
	 * @param string $key Condition key.
	 * @return bool
	 */
	public function has( $key ) {
		return isset( $this->conditions[ (string) $key ] );
	}

	/**
	 * @param string $key Condition key.
	 * @return Condition|null
	 */
	public function get( $key ) {
		$key = (string) $key;
		return isset( $this->conditions[ $key ] ) ? $this->conditions[ $key ] : null;
	}

	/**
	 * @return string[]
	 */
	public function keys() {
		return array_keys( $this->conditions );
	}
}
