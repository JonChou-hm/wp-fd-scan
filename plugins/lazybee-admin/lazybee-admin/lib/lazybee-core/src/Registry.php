<?php
/**
 * Plugin registry of the Lazybee family.
 *
 * @package Lazybee\Core
 * @since   2.17.0
 */

namespace Lazybee\Core;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Keeps track of the installed family plugins.
 *
 * The family screens list the plugins with their names, versions, option
 * rows and the capability guarding each one. A plugin registers itself
 * once, on plugins_loaded or later.
 *
 * @since 2.17.0
 */
final class Registry {

	/**
	 * Registrations keyed by plugin slug.
	 *
	 * @since 2.17.0
	 * @var array<string,array>
	 */
	private static $plugins = array();

	/**
	 * Whether the registrations are in display order.
	 *
	 * @since 1.1.3
	 * @var bool
	 */
	private static $sorted = true;

	/**
	 * Registers a plugin with the family.
	 *
	 * Registering also registers the plugin's capabilities with the menu,
	 * whether or not the plugin adds a menu entry.
	 *
	 * @since 2.17.0
	 * @since 2.31.0 Added the `capabilities` argument.
	 *
	 * @param array $args {
	 *     Registration arguments.
	 *
	 *     @type string   $slug          Plugin slug, e.g. 'lazybee-gf'. Required.
	 *     @type string   $name          Display name, translated by the plugin.
	 *     @type string   $version       Plugin version.
	 *     @type string   $option        Name of the plugin's options row.
	 *     @type string   $capability    Capability guarding the plugin's settings.
	 *                                   Default 'manage_options'.
	 *     @type array    $capabilities  Further capabilities the plugin owns, as
	 *                                   capability => key of the label in Strings.
	 *                                   They are listed per plugin wherever rights
	 *                                   are handed to roles.
	 *     @type string   $page          Slug of the settings page, for linking.
	 *     @type string   $dir           Absolute path of the plugin directory. Default
	 *                                   a folder named like the slug beside the plugin
	 *                                   that carries the library.
	 *     @type callable $defaults      Callback returning the defaults array.
	 *     @type string   $icons         Absolute path of the plugin's own icon
	 *                                   directory. Default empty.
	 *     @type callable $sanitize      Callback the plugin passes to
	 *                                   register_setting(). An import runs uploaded
	 *                                   data through it.
	 *     @type callable $active        Callback telling whether the plugin can be
	 *                                   configured right now. Default always active.
	 *     @type string   $requires_core Library version the plugin was written
	 *                                   against.
	 *     @type int      $priority      Sort order wherever plugins are listed, low
	 *                                   first. Default 50.
	 * }
	 */
	public static function register( array $args ) {

		$args = array_merge(
			array(
				'slug'       => '',
				'name'       => '',
				'version'    => '',
				'option'     => '',
				'capability' => 'manage_options',
				'capabilities' => array(),
				'page'       => '',
				'dir'        => '',
				'defaults'   => null,
				'icons'      => '',
				'sanitize'   => null,
				'active'     => null,
				'requires_core' => '',
				'priority'   => 50,
			),
			$args
		);

		if ( '' === $args['slug'] ) {
			return;
		}

		// A capability only reaches the runtime grant once it is registered,
		// so it is registered here and not only when a menu entry is added.
		Menu::register_capability( $args['capability'] );

		foreach ( array_keys( self::capabilities( $args ) ) as $capability ) {
			Menu::register_capability( $capability );
		}

		self::$plugins[ $args['slug'] ] = $args;
		self::$sorted                   = false;
	}

	/**
	 * Returns the directory a registered plugin is installed in.
	 *
	 * @since 1.1.3
	 *
	 * @param array $plugin Registration as stored.
	 * @return string Absolute path without trailing slash, or an empty string when it is unknown.
	 */
	public static function dir( array $plugin ) {

		if ( ! empty( $plugin['dir'] ) && is_string( $plugin['dir'] ) ) {
			return untrailingslashit( $plugin['dir'] );
		}

		if ( '' === Core::dir() || empty( $plugin['slug'] ) ) {
			return '';
		}

		// The library sits in <plugins>/<base plugin>/lib/lazybee-core.
		return dirname( Core::dir(), 3 ) . '/' . $plugin['slug'];
	}

	/**
	 * Returns the capabilities a plugin owns, each with the key of its label.
	 *
	 * The settings capability comes first and is labelled 'settings'.
	 *
	 * @since 2.31.0
	 *
	 * @param array $plugin Registration as stored.
	 * @return array<string,string> Label keys in Strings, keyed by capability.
	 */
	public static function capabilities( array $plugin ) {

		$capabilities = array();

		if ( ! empty( $plugin['capability'] ) && is_string( $plugin['capability'] ) ) {
			$capabilities[ $plugin['capability'] ] = 'settings';
		}

		if ( ! empty( $plugin['capabilities'] ) && is_array( $plugin['capabilities'] ) ) {
			foreach ( $plugin['capabilities'] as $capability => $key ) {
				if ( is_string( $capability ) && '' !== $capability && is_string( $key ) && '' !== $key ) {
					$capabilities[ $capability ] = $key;
				}
			}
		}

		return $capabilities;
	}

	/**
	 * Tells whether a plugin can contribute settings in this request.
	 *
	 * @since 2.17.0
	 *
	 * @param array $plugin Registration as stored.
	 * @return bool True when the plugin is active or declares no callback.
	 */
	public static function is_active( array $plugin ) {

		if ( ! isset( $plugin['active'] ) || ! is_callable( $plugin['active'] ) ) {
			return true;
		}

		return (bool) call_user_func( $plugin['active'] );
	}



	/**
	 * Tells whether the loaded library is older than the plugin expects.
	 *
	 * This is information for the family screens, not an error.
	 *
	 * @since 2.17.0
	 *
	 * @param array $plugin Registration as stored.
	 * @return bool True when the loaded version is lower than the required one.
	 */
	public static function core_too_old( array $plugin ) {

		$loaded = Core::version();

		if ( '' === $plugin['requires_core'] || '' === $loaded ) {
			return false;
		}

		return version_compare( $loaded, $plugin['requires_core'], '<' );
	}

	/**
	 * Returns every registered plugin in display order.
	 *
	 * Sorted by ascending priority; equal priorities keep their registration
	 * order.
	 *
	 * @since 2.17.0
	 *
	 * @return array<string,array> Registrations keyed by plugin slug.
	 */
	public static function all() {

		if ( ! self::$sorted ) {

			// The position in the list breaks a tie, because uasort() keeps
			// the order of equal elements only from PHP 8.0.
			$plugins  = self::$plugins;
			$position = array_flip( array_keys( $plugins ) );

			uksort(
				self::$plugins,
				static function ( $a, $b ) use ( $plugins, $position ) {
					return array( $plugins[ $a ]['priority'], $position[ $a ] ) <=> array( $plugins[ $b ]['priority'], $position[ $b ] );
				}
			);

			self::$sorted = true;
		}

		return self::$plugins;
	}

	/**
	 * Returns one registered plugin.
	 *
	 * @since 2.17.0
	 *
	 * @param string $slug Plugin slug.
	 * @return array|null Registration, or null when the slug is unknown.
	 */
	public static function get( $slug ) {
		return isset( self::$plugins[ $slug ] ) ? self::$plugins[ $slug ] : null;
	}

	/**
	 * Returns the plugins the current user may act on.
	 *
	 * A family screen shows and changes only this subset.
	 *
	 * @since 2.17.0
	 *
	 * @return array<string,array> Registrations keyed by plugin slug, in display order.
	 */
	public static function permitted() {

		// Filter the sorted list, so the display order is kept.
		return array_filter(
			self::all(),
			static function ( $plugin ) {
				return current_user_can( $plugin['capability'] );
			}
		);
	}

	/**
	 * Counts the settings in given option groups that differ from their default.
	 *
	 * One option key counts as one setting, which holds for scalar values. A
	 * section that renders a key as a list of choices passes that key in
	 * $hidden and counts it itself. For groups whose defaults are switched on,
	 * active_in() is the fitting counter. Arrays compare by value.
	 *
	 * @since 2.17.0
	 *
	 * @param string   $slug   Plugin slug.
	 * @param string[] $groups Option group keys.
	 * @param string[] $hidden Optional. Keys the section does not render. They are
	 *                         excluded here and in total_in(). Default empty.
	 * @return int Number of changed settings.
	 */
	public static function changed_in( $slug, array $groups, array $hidden = array() ) {

		$plugin = self::get( $slug );

		if ( ! $plugin || ! is_callable( $plugin['defaults'] ) ) {
			return 0;
		}

		$defaults = (array) call_user_func( $plugin['defaults'] );
		$stored   = get_option( $plugin['option'], array() );

		if ( ! is_array( $stored ) ) {
			return 0;
		}

		$changed = 0;

		foreach ( $groups as $group ) {

			if ( ! isset( $defaults[ $group ] ) || ! is_array( $defaults[ $group ] ) ) {
				continue;
			}

			foreach ( $defaults[ $group ] as $key => $default ) {

				if ( in_array( $key, $hidden, true ) ) {
					continue;
				}

				if ( isset( $stored[ $group ][ $key ] ) && $stored[ $group ][ $key ] !== $default ) {
					$changed++;
				}
			}
		}

		return $changed;
	}

	/**
	 * Counts the settings a plugin has in total.
	 *
	 * Counted over the same defaults as changed_count().
	 *
	 * @since 2.17.0
	 *
	 * @param string $slug Plugin slug.
	 * @return int|null Number of settings, or null without a defaults callback.
	 */
	public static function total_count( $slug ) {

		$plugin = self::get( $slug );

		if ( ! $plugin || ! is_callable( $plugin['defaults'] ) ) {
			return null;
		}

		$total = 0;

		foreach ( (array) call_user_func( $plugin['defaults'] ) as $keys ) {
			$total += is_array( $keys ) ? count( $keys ) : 1;
		}

		return $total;
	}

	/**
	 * Counts the settings in given option groups that are switched on.
	 *
	 * A value counts as on when it is not empty.
	 *
	 * @since 2.17.0
	 *
	 * @param string   $slug   Plugin slug.
	 * @param string[] $groups Option group keys.
	 * @param string[] $hidden Optional. Keys the section does not render. Default empty.
	 * @return int Number of active settings.
	 */
	public static function active_in( $slug, array $groups, array $hidden = array() ) {

		$plugin = self::get( $slug );

		if ( ! $plugin ) {
			return 0;
		}

		$defaults = is_callable( $plugin['defaults'] )
			? (array) call_user_func( $plugin['defaults'] )
			: array();

		$stored = get_option( $plugin['option'], array() );
		$stored = is_array( $stored ) ? $stored : array();

		$active = 0;

		foreach ( $groups as $group ) {

			if ( ! isset( $defaults[ $group ] ) || ! is_array( $defaults[ $group ] ) ) {
				continue;
			}

			foreach ( $defaults[ $group ] as $key => $default ) {

				if ( in_array( $key, $hidden, true ) ) {
					continue;
				}

				$value = isset( $stored[ $group ][ $key ] ) ? $stored[ $group ][ $key ] : $default;

				if ( ! empty( $value ) ) {
					$active++;
				}
			}
		}

		return $active;
	}

	/**
	 * Counts the settings that exist in given option groups.
	 *
	 * @since 2.17.0
	 *
	 * @param string   $slug   Plugin slug.
	 * @param string[] $groups Option group keys.
	 * @param string[] $hidden Optional. Keys to exclude, whatever group they are in.
	 *                         Default empty.
	 * @return int Number of settings.
	 */
	public static function total_in( $slug, array $groups, array $hidden = array() ) {

		$plugin = self::get( $slug );

		if ( ! $plugin || ! is_callable( $plugin['defaults'] ) ) {
			return 0;
		}

		$defaults = (array) call_user_func( $plugin['defaults'] );
		$total    = 0;

		foreach ( $groups as $group ) {

			if ( ! isset( $defaults[ $group ] ) || ! is_array( $defaults[ $group ] ) ) {
				continue;
			}

			foreach ( array_keys( $defaults[ $group ] ) as $key ) {
				if ( ! in_array( $key, $hidden, true ) ) {
					$total++;
				}
			}
		}

		return $total;
	}

	/**
	 * Counts a plugin's stored settings that differ from its defaults.
	 *
	 * Counts leaves two levels deep (group, key). Arrays compare by value, so
	 * an emptied list counts as changed.
	 *
	 * @since 2.17.0
	 *
	 * @param string $slug Plugin slug.
	 * @return int|null Number of changed settings, or null without a defaults callback.
	 */
	public static function changed_count( $slug ) {

		$plugin = self::get( $slug );

		if ( ! $plugin || ! is_callable( $plugin['defaults'] ) ) {
			return null;
		}

		$defaults = (array) call_user_func( $plugin['defaults'] );
		$stored   = get_option( $plugin['option'], array() );

		if ( ! is_array( $stored ) ) {
			return 0;
		}

		$changed = 0;

		foreach ( $defaults as $group => $keys ) {

			if ( ! is_array( $keys ) ) {
				if ( isset( $stored[ $group ] ) && $stored[ $group ] !== $keys ) {
					$changed++;
				}
				continue;
			}

			foreach ( $keys as $key => $default ) {
				if ( isset( $stored[ $group ][ $key ] ) && $stored[ $group ][ $key ] !== $default ) {
					$changed++;
				}
			}
		}

		return $changed;
	}
}
