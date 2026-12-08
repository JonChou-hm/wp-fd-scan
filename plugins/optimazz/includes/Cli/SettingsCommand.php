<?php
/**
 * WP-CLI: wp optimazz settings …
 *
 * @package Optimazz
 */

namespace Optimazz\Cli;

use Optimazz\Core\Network;
use Optimazz\Core\Plugin;
use Optimazz\Core\Settings;
use Optimazz\Core\SettingsActions;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Read and change Optimazz settings.
 *
 * Settings are named <module>.<key>, e.g. css.minify or cache.excluded_uris.
 * Changes are applied like a save in the admin screen: the page cache is
 * updated and pages that the change made stale are cleared and rebuilt.
 *
 * ## EXAMPLES
 *
 *     # Every setting of the CSS module.
 *     $ wp optimazz settings list css
 *
 *     # Turn on JavaScript delay.
 *     $ wp optimazz settings set js.delay on
 *
 *     # Never cache these addresses.
 *     $ wp optimazz settings set cache.excluded_uris "/cart/,/checkout/,/my-account/"
 */
class SettingsCommand {

	/**
	 * List settings and their current values.
	 *
	 * ## OPTIONS
	 *
	 * [<module>]
	 * : Only this module (cache, js, css, media, fonts, database, heartbeat, tweaks, cdn, tools).
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp optimazz settings list
	 *     $ wp optimazz settings list cache --format=json
	 *
	 * @subcommand list
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function list_( $args, $assoc_args ) {
		$all = self::settings()->all();
		if ( $args ) {
			if ( ! isset( $all[ $args[0] ] ) ) {
				WP_CLI::error( sprintf( 'Unknown module "%s". Modules: %s.', $args[0], implode( ', ', array_keys( Settings::defaults() ) ) ) );
			}
			$all = array( $args[0] => $all[ $args[0] ] );
		}
		$items = array();
		foreach ( $all as $module => $fields ) {
			foreach ( (array) $fields as $key => $value ) {
				$items[] = array(
					'setting' => $module . '.' . $key,
					'value'   => 'table' === $assoc_args['format'] ? self::display( $value ) : $value,
				);
			}
		}
		WP_CLI\Utils\format_items( $assoc_args['format'], $items, array( 'setting', 'value' ) );
	}

	/**
	 * Show one setting (or all of them when no name is given).
	 *
	 * ## OPTIONS
	 *
	 * [<setting>]
	 * : Setting name, e.g. css.minify. Leave out to list every setting.
	 *
	 * [--format=<format>]
	 * : plain prints on/off and lists as JSON; json prints the raw value.
	 * ---
	 * default: plain
	 * options:
	 *   - plain
	 *   - json
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp optimazz settings get cache.enabled
	 *     $ wp optimazz settings get cache.excluded_uris --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function get( $args, $assoc_args ) {
		if ( ! $args ) {
			$this->list_( array(), array( 'format' => 'json' === $assoc_args['format'] ? 'json' : 'table' ) );
			return;
		}
		list( $module, $key ) = self::parse_name( $args[0] );
		$value                = self::settings()->get( $module . '.' . $key );
		WP_CLI::line( 'json' === $assoc_args['format'] ? wp_json_encode( $value ) : self::display( $value ) );
	}

	/**
	 * Change one setting and apply it.
	 *
	 * ## OPTIONS
	 *
	 * [<setting>]
	 * : Setting name, e.g. css.minify. See them all with `wp optimazz settings list`.
	 *
	 * [<value>]
	 * : New value. Switches: on/off (also true/false, yes/no, 1/0).
	 * Lists: comma-separated ("/cart/,/checkout/") or a JSON array; "" empties the list.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp optimazz settings set css.minify on
	 *     $ wp optimazz settings set cache.lifespan_hours 24
	 *     $ wp optimazz settings set fonts.font_display optional
	 *     $ wp optimazz settings set js.no_delay "jquery,elementor"
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function set( $args, $assoc_args ) {
		if ( ! $args ) {
			WP_CLI::error( "Give a setting and a value, e.g.: wp optimazz settings set css.minify on\nSee every setting and its current value: wp optimazz settings list" );
		}
		list( $module, $key ) = self::parse_name( $args[0] );
		if ( is_multisite() && 'cache' === $module && array_key_exists( $key, Network::defaults() ) ) {
			WP_CLI::error( sprintf( 'cache.%1$s is set for the whole network. Use: wp optimazz network set %1$s <value>', $key ) );
		}
		$defaults = Settings::defaults();
		if ( ! isset( $args[1] ) ) {
			WP_CLI::error( sprintf( "%1\$s is now: %2\$s\nAllowed: %3\$s\nExample: wp optimazz settings set %1\$s %4\$s", $module . '.' . $key, self::display( self::settings()->get( $module . '.' . $key ) ), self::allowed( $key, $defaults[ $module ][ $key ] ), self::example( $key, $defaults[ $module ][ $key ] ) ) );
		}
		$value = self::parse_value( $args[1], $defaults[ $module ][ $key ], $module . '.' . $key );
		self::check_choice( $key, $value, $module . '.' . $key );

		$result = SettingsActions::save( self::settings(), array( $module => array( $key => $value ) ) );
		$stored = $result['settings'][ $module ][ $key ];
		if ( wp_json_encode( $stored ) !== wp_json_encode( $value ) ) {
			WP_CLI::warning( sprintf( 'The value was adjusted to the nearest allowed one: %s', self::display( $stored ) ) );
		}
		WP_CLI::success( sprintf( '%s.%s = %s.%s', $module, $key, self::display( $stored ), $result['purged'] ? ' ' . self::purged_note( $result['settings']['cache'] ) : '' ) );
	}

	/**
	 * Refuse a word that a fixed-choice setting doesn't accept.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Parsed value.
	 * @param string $name  Setting name, for the message.
	 * @return void
	 */
	public static function check_choice( $key, $value, $name ) {
		if ( isset( Settings::CHOICES[ $key ] ) && ! in_array( $value, Settings::CHOICES[ $key ], true ) ) {
			WP_CLI::error( sprintf( '%s must be one of: %s.', $name, implode( ', ', Settings::CHOICES[ $key ] ) ) );
		}
	}

	/**
	 * What happened to the cached pages after a change that cleared them.
	 *
	 * @param array $cache Cache settings after the change.
	 * @return string
	 */
	public static function purged_note( array $cache ) {
		return ( ! empty( $cache['enabled'] ) && ! empty( $cache['preload'] ) )
			? 'Cached pages were cleared and are being rebuilt.'
			: 'Cached pages were cleared.';
	}

	/**
	 * Reset every setting to its default.
	 *
	 * Can be undone with `wp optimazz settings undo`.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Don't ask for confirmation.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function reset( $args, $assoc_args ) {
		WP_CLI::confirm( 'Reset all Optimazz settings to their defaults?', $assoc_args );
		SettingsActions::reset( self::settings() );
		WP_CLI::success( 'Settings reset to defaults. Undo with: wp optimazz settings undo' );
	}

	/**
	 * Undo the last settings change (a save, a reset or a Safe Mode switch).
	 *
	 * Running it again redoes the change.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function undo( $args, $assoc_args ) {
		if ( null === SettingsActions::revert( self::settings() ) ) {
			WP_CLI::error( 'There is no earlier change to undo.' );
		}
		WP_CLI::success( 'The last settings change was undone.' );
	}

	/**
	 * Split and validate "<module>.<key>".
	 *
	 * @param string $name Setting name.
	 * @return array{0:string,1:string}
	 */
	private static function parse_name( $name ) {
		$defaults = Settings::defaults();
		$parts    = explode( '.', (string) $name, 2 );
		if ( 2 !== count( $parts ) || ! isset( $defaults[ $parts[0] ] ) ) {
			WP_CLI::error( sprintf( 'Unknown setting "%s". Use <module>.<key>; modules: %s. See: wp optimazz settings list', $name, implode( ', ', array_keys( $defaults ) ) ) );
		}
		if ( ! array_key_exists( $parts[1], $defaults[ $parts[0] ] ) ) {
			WP_CLI::error( sprintf( 'Unknown setting "%s". %s settings: %s.', $name, $parts[0], implode( ', ', array_keys( $defaults[ $parts[0] ] ) ) ) );
		}
		return $parts;
	}

	/**
	 * Turn the text typed on the command line into a value of the setting's
	 * type (the same type the admin screen saves).
	 *
	 * @param string $raw     Typed value.
	 * @param mixed  $default The setting's default (defines the type).
	 * @param string $name    Setting name, for messages.
	 * @return mixed
	 */
	public static function parse_value( $raw, $default, $name ) {
		$raw = trim( (string) $raw );
		if ( is_bool( $default ) ) {
			$bool = filter_var( $raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			if ( null === $bool ) {
				WP_CLI::error( sprintf( '%s is a switch: use on or off.', $name ) );
			}
			return $bool;
		}
		if ( is_int( $default ) ) {
			if ( ! preg_match( '/^-?\d+$/', $raw ) ) {
				WP_CLI::error( sprintf( '%s needs a whole number.', $name ) );
			}
			return (int) $raw;
		}
		if ( is_array( $default ) ) {
			if ( '' === $raw ) {
				return array();
			}
			if ( '[' === $raw[0] ) {
				$list = json_decode( $raw, true );
				if ( ! is_array( $list ) ) {
					WP_CLI::error( sprintf( '%s: that is not a valid JSON list.', $name ) );
				}
			} else {
				$list = preg_split( '/[\r\n,]+/', $raw );
			}
			return array_values( array_filter( array_map( 'trim', array_map( 'strval', $list ) ), 'strlen' ) );
		}
		return $raw;
	}

	/**
	 * What a setting accepts, in words.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default The setting's default (defines the type).
	 * @return string
	 */
	public static function allowed( $key, $default ) {
		if ( isset( Settings::CHOICES[ $key ] ) ) {
			return implode( ' | ', Settings::CHOICES[ $key ] );
		}
		if ( is_bool( $default ) ) {
			return 'on | off';
		}
		if ( 'lifespan_hours' === $key ) {
			return 'hours, 0-720 (0 = never expire)';
		}
		if ( is_int( $default ) ) {
			return 'a whole number';
		}
		if ( is_array( $default ) ) {
			return 'a comma-separated list, or "" for none';
		}
		return 'text';
	}

	/**
	 * A sample value for the usage hint.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default The setting's default.
	 * @return string
	 */
	private static function example( $key, $default ) {
		if ( isset( Settings::CHOICES[ $key ] ) ) {
			return Settings::CHOICES[ $key ][0];
		}
		if ( is_bool( $default ) ) {
			return 'on';
		}
		if ( is_int( $default ) ) {
			return 'lifespan_hours' === $key ? '24' : (string) $default;
		}
		if ( is_array( $default ) ) {
			return '"one,two"';
		}
		return '"value"';
	}

	/**
	 * Human-readable value: switches as on/off, lists as JSON.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function display( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? 'on' : 'off';
		}
		if ( is_array( $value ) ) {
			return wp_json_encode( $value );
		}
		return (string) $value;
	}

	/**
	 * @return Settings
	 */
	private static function settings() {
		return Plugin::instance()->settings();
	}
}
