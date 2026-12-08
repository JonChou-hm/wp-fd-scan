<?php
/**
 * Settings repository: cached access to one options row.
 *
 * @package Lazybee\Core
 * @since   2.17.0
 */

namespace Lazybee\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Reads one plugin's options row, cached per request.
 *
 * The stored values are merged over a defaults skeleton. There is one
 * instance per option name, and the cache is flushed from the option's own
 * write hooks, so a programmatic update stays visible to later reads in the
 * same request.
 *
 * @since 2.17.0
 */
final class Repository {

	/**
	 * Instances keyed by option name.
	 *
	 * @since 2.17.0
	 * @var array<string,Repository>
	 */
	private static $instances = array();

	/**
	 * Option name.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	private $option;

	/**
	 * Callback returning the defaults array.
	 *
	 * @since 2.17.0
	 * @var callable
	 */
	private $defaults;

	/**
	 * Merged settings, or null while nothing has been read.
	 *
	 * @since 2.17.0
	 * @var array|null
	 */
	private $cache = null;

	/**
	 * Sets up the repository and its cache invalidation.
	 *
	 * @since 2.17.0
	 *
	 * @param string   $option   Option name.
	 * @param callable $defaults Callback returning the defaults array.
	 */
	private function __construct( $option, callable $defaults ) {

		$this->option   = $option;
		$this->defaults = $defaults;

		// Flush the cache whenever the option is written or deleted.
		foreach ( array( 'update_option_', 'add_option_', 'delete_option_' ) as $hook ) {
			add_action(
				$hook . $option,
				function () {
					$this->flush();
				}
			);
		}
	}

	/**
	 * Returns the repository for one option, created once per request.
	 *
	 * The defaults are a callback because building them usually translates
	 * labels, which must not happen before init.
	 *
	 * @since 2.17.0
	 *
	 * @param string   $option   Option name, e.g. 'lazybee_gf'.
	 * @param callable $defaults Callback returning the defaults array.
	 * @return Repository The repository instance.
	 */
	public static function for_option( $option, callable $defaults ) {

		if ( ! isset( self::$instances[ $option ] ) ) {
			self::$instances[ $option ] = new self( $option, $defaults );
		}

		return self::$instances[ $option ];
	}

	/**
	 * Returns the full settings array, stored values merged over the defaults.
	 *
	 * The merge is recursive, because the settings are nested two levels deep
	 * and a partial save must keep the defaults of every group.
	 *
	 * @since 2.17.0
	 *
	 * @return array Settings keyed by group, then by key.
	 */
	public function all() {

		if ( null !== $this->cache ) {
			return $this->cache;
		}

		$stored = get_option( $this->option, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$this->cache = array_replace_recursive( (array) call_user_func( $this->defaults ), $stored );

		return $this->cache;
	}

	/**
	 * Returns one value from a group.
	 *
	 * @since 2.17.0
	 *
	 * @param string $group   Settings group.
	 * @param string $key     Key inside the group.
	 * @param mixed  $default Optional. Value returned when the key is absent. Default false.
	 * @return mixed The stored value or the default.
	 */
	public function get( $group, $key, $default = false ) {

		$all = $this->all();

		return isset( $all[ $group ][ $key ] ) ? $all[ $group ][ $key ] : $default;
	}

	/**
	 * Tells whether a boolean-like setting is on.
	 *
	 * The comparison is loose, because checkboxes, defaults and imports store
	 * 1, '1' and true for the same state.
	 *
	 * @since 2.17.0
	 *
	 * @param string $group Settings group.
	 * @param string $key   Key inside the group.
	 * @return bool True when the value is not empty.
	 */
	public function is_enabled( $group, $key ) {
		return ! empty( $this->get( $group, $key ) );
	}

	/**
	 * Drops the cached copy.
	 *
	 * Called from the option's write hooks. It may be called directly after
	 * the option was written by other means.
	 *
	 * @since 2.17.0
	 */
	public function flush() {
		$this->cache = null;
	}
}
