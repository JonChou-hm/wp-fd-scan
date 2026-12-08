<?php
/**
 * WP-CLI: wp optimazz network … (multisite only)
 *
 * @package Optimazz
 */

namespace Optimazz\Cli;

use Optimazz\Core\Network;
use Optimazz\Modules\Cache\Manager;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Manage page caching for the whole multisite network (the same settings as
 * Network Admin → Optimazz).
 *
 * ## EXAMPLES
 *
 *     # Every site with its cached pages.
 *     $ wp optimazz network status
 *
 *     # Turn on page caching for the network.
 *     $ wp optimazz network set enabled on
 *
 *     # Clear and warm one site.
 *     $ wp optimazz network purge --site=2 --preload
 */
class NetworkCommand {

	/**
	 * Show the network page-cache settings and every site's cache.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format for the sites list.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		$on    = Network::cache_enabled();
		$items = array();
		foreach ( Network::sites() as $site ) {
			switch_to_blog( $site['id'] );
			$stats   = ( $on && $site['active'] ) ? Manager::storage()->stats() : array( 'pages' => 0, 'bytes' => 0 );
			$items[] = array(
				'id'           => $site['id'],
				'url'          => home_url( '/' ),
				'optimazz'     => $site['active'] ? 'active' : 'not active',
				'cached_pages' => (int) $stats['pages'],
				'cache_size'   => $stats['bytes'] ? size_format( (int) $stats['bytes'], 1 ) : '0 B',
			);
			restore_current_blog();
		}
		if ( 'table' === $assoc_args['format'] ) {
			$parts = array();
			foreach ( Network::settings() as $key => $value ) {
				$parts[] = $key . '=' . SettingsCommand::display( $value );
			}
			WP_CLI::log( 'Network page cache: ' . ( $on ? 'on' : 'off' ) . ' (' . implode( ', ', $parts ) . ')' );
		}
		WP_CLI\Utils\format_items( $assoc_args['format'], $items, array( 'id', 'url', 'optimazz', 'cached_pages', 'cache_size' ) );
	}

	/**
	 * Show one network setting, or all of them.
	 *
	 * ## OPTIONS
	 *
	 * [<setting>]
	 * : enabled, cache_mobile, cache_logged_in, lifespan_hours, serve_stale, preload, preload_interval or browser_cache.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp optimazz network get
	 *     $ wp optimazz network get enabled
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function get( $args, $assoc_args ) {
		$settings = Network::settings();
		if ( $args ) {
			self::check_name( $args[0] );
			WP_CLI::line( SettingsCommand::display( $settings[ $args[0] ] ) );
			return;
		}
		foreach ( $settings as $key => $value ) {
			WP_CLI::line( $key . ': ' . SettingsCommand::display( $value ) );
		}
	}

	/**
	 * Change one network setting and apply it to every site.
	 *
	 * ## OPTIONS
	 *
	 * [<setting>]
	 * : enabled, cache_mobile, cache_logged_in, lifespan_hours, serve_stale, preload, preload_interval or browser_cache.
	 * Leave out to see every setting, its value and what it accepts.
	 *
	 * [<value>]
	 * : on/off for switches, a number of hours for lifespan_hours (0 = never expire),
	 * hourly / twicedaily / daily for preload_interval.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp optimazz network set enabled on
	 *     $ wp optimazz network set lifespan_hours 24
	 *     $ wp optimazz network set preload_interval daily
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function set( $args, $assoc_args ) {
		$defaults = Network::defaults();
		$current  = Network::settings();
		if ( ! $args ) {
			$items = array();
			foreach ( $defaults as $key => $default ) {
				$items[] = array(
					'setting' => $key,
					'value'   => SettingsCommand::display( $current[ $key ] ),
					'allowed' => SettingsCommand::allowed( $key, $default ),
				);
			}
			WP_CLI\Utils\format_items( 'table', $items, array( 'setting', 'value', 'allowed' ) );
			WP_CLI::error( 'Give a setting and a value, e.g.: wp optimazz network set enabled on' );
		}
		self::check_name( $args[0] );
		if ( ! isset( $args[1] ) ) {
			WP_CLI::error( sprintf( "%1\$s is now: %2\$s\nAllowed: %3\$s\nExample: wp optimazz network set %1\$s %4\$s", $args[0], SettingsCommand::display( $current[ $args[0] ] ), SettingsCommand::allowed( $args[0], $defaults[ $args[0] ] ), is_bool( $defaults[ $args[0] ] ) ? 'on' : ( 'lifespan_hours' === $args[0] ? '24' : 'daily' ) ) );
		}
		if ( 'enabled' === $args[0] && ! in_array( true, wp_list_pluck( Network::sites(), 'active' ), true ) ) {
			WP_CLI::warning( 'Optimazz is not active on any site yet, so nothing will be cached. Network-activate it: wp plugin activate optimazz --network' );
		}
		$value = SettingsCommand::parse_value( $args[1], $defaults[ $args[0] ], $args[0] );
		SettingsCommand::check_choice( $args[0], $value, $args[0] );
		$result = Network::update( array( $args[0] => $value ) );
		$stored = $result['settings'][ $args[0] ];
		if ( $stored !== $value ) {
			WP_CLI::warning( sprintf( 'The value was adjusted to the nearest allowed one: %s', SettingsCommand::display( $stored ) ) );
		}
		WP_CLI::success( sprintf( '%s = %s%s', $args[0], SettingsCommand::display( $stored ), $result['purged'] ? '. Every site\'s cached pages were cleared.' : '.' ) );
	}

	/**
	 * Clear cached pages of every site, or of one site.
	 *
	 * ## OPTIONS
	 *
	 * [--site=<id>]
	 * : Only this site (see `wp optimazz network status` for IDs).
	 *
	 * [--preload]
	 * : Rebuild the cache in the background afterwards, even when automatic preload is off.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp optimazz network purge
	 *     $ wp optimazz network purge --site=3 --preload
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function purge( $args, $assoc_args ) {
		if ( ! Network::cache_enabled() ) {
			WP_CLI::error( 'Page caching is off for the network. Turn it on with: wp optimazz network set enabled on' );
		}
		$site = (int) WP_CLI\Utils\get_flag_value( $assoc_args, 'site', 0 );
		if ( $site && ! Network::is_cached_site( $site ) ) {
			WP_CLI::error( sprintf( 'Site %d is not cached by Optimazz (unknown site, or Optimazz is not active there).', $site ) );
		}
		$count = Network::purge_sites( $site, (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'preload', false ) );
		WP_CLI::success( sprintf( 'Cleared the page cache of %d %s.', $count, 1 === $count ? 'site' : 'sites' ) );
	}

	/**
	 * Warm the page cache of one site, or of every site, now.
	 *
	 * ## OPTIONS
	 *
	 * [--site=<id>]
	 * : Only this site. Leave out to warm every cached site in turn.
	 *
	 * [--background]
	 * : Don't wait: start each site's preload on the server in the background
	 * and return at once. Use this in hosting panels that stop commands after a time
	 * limit, or on networks with many pages.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp optimazz network preload --site=2
	 *     $ wp optimazz network preload
	 *     $ wp optimazz network preload --background
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function preload( $args, $assoc_args ) {
		if ( ! Network::cache_enabled() ) {
			WP_CLI::error( 'Page caching is off for the network. Turn it on with: wp optimazz network set enabled on' );
		}
		$only = (int) WP_CLI\Utils\get_flag_value( $assoc_args, 'site', 0 );
		if ( $only && ! Network::is_cached_site( $only ) ) {
			WP_CLI::error( sprintf( 'Site %d is not cached by Optimazz (unknown site, or Optimazz is not active there).', $only ) );
		}
		$background = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'background', false );
		$failed     = array();
		$queued     = 0;
		foreach ( Network::sites() as $site ) {
			if ( ( $only && $site['id'] !== $only ) || ! $site['active'] ) {
				continue;
			}
			if ( $background ) {
				switch_to_blog( $site['id'] );
				Command::queue();
				restore_current_blog();
				++$queued;
				continue;
			}
			Network::switch_to( $site['id'] );
			WP_CLI::log( sprintf( 'Site %d: %s', $site['id'], home_url( '/' ) ) );
			// One site: stop on a problem. Every site: report it and go on.
			if ( ! Command::warm( (bool) $only ) ) {
				$failed[] = $site['id'];
			}
			Network::restore();
		}
		if ( $background ) {
			WP_CLI::success( sprintf( 'Preload started in the background for %d %s. Check progress with: wp optimazz network status', $queued, 1 === $queued ? 'site' : 'sites' ) );
			return;
		}
		if ( $failed ) {
			WP_CLI::error( sprintf( 'Could not warm %d %s: %s.', count( $failed ), 1 === count( $failed ) ? 'site' : 'sites', implode( ', ', $failed ) ) );
		}
	}

	/**
	 * @param string $name Network setting name.
	 * @return void
	 */
	private static function check_name( $name ) {
		if ( ! array_key_exists( $name, Network::defaults() ) ) {
			WP_CLI::error( sprintf( 'Unknown network setting "%s". Settings: %s.', $name, implode( ', ', array_keys( Network::defaults() ) ) ) );
		}
	}
}
