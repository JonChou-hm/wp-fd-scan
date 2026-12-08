<?php
/**
 * WP-CLI: wp optimazz …
 *
 * Every command runs the same code as the admin screen, so a change made
 * here is applied exactly like one saved in WordPress.
 *
 * @package Optimazz
 */

namespace Optimazz\Cli;

use Optimazz\Core\Network;
use Optimazz\Core\Plugin;
use Optimazz\Core\SettingsActions;
use Optimazz\Modules\Cache\Dropin;
use Optimazz\Modules\Cache\Manager;
use Optimazz\Modules\Cache\Preloader;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Manage Optimazz: page cache, preload, settings and Safe Mode.
 *
 * ## EXAMPLES
 *
 *     # Show the cache state and active modules.
 *     $ wp optimazz status
 *
 *     # Clear the whole page cache, then warm it again.
 *     $ wp optimazz purge
 *     $ wp optimazz preload
 *
 *     # Turn on CSS minify.
 *     $ wp optimazz settings set css.minify on
 */
class Command {

	/**
	 * Modules shown by `status`, in the admin's order.
	 */
	const MODULES = array( 'cache', 'js', 'css', 'html', 'media', 'fonts', 'database', 'heartbeat', 'tweaks', 'cdn' );

	/**
	 * Register the commands (only when WP-CLI is running).
	 *
	 * @return void
	 */
	public static function register() {
		WP_CLI::add_command( 'optimazz', self::class );
		WP_CLI::add_command( 'optimazz settings', SettingsCommand::class );
		if ( is_multisite() ) {
			WP_CLI::add_command( 'optimazz network', NetworkCommand::class );
		}
	}

	/**
	 * Show the page cache state, Safe Mode and active modules.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp optimazz status
	 *     $ wp optimazz status --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		$settings = Plugin::instance()->settings();
		$all      = $settings->all();
		$cache    = $all['cache'];
		$health   = Dropin::health();
		$stats    = Manager::storage()->stats();
		$on       = self::cache_on();

		$dropin = 'missing';
		if ( $health['dropin_ours'] ) {
			$dropin = Dropin::is_current() ? 'Optimazz (current)' : 'Optimazz (outdated, rebuilt on next save)';
		} elseif ( $health['conflict'] ) {
			$dropin = 'owned by ' . ( $health['conflict_name'] ? $health['conflict_name'] : 'another plugin' );
		}

		$next = Preloader::next_due();
		$last = get_option( 'optimazz_last_preload', array() );

		$active = array();
		foreach ( self::MODULES as $module ) {
			if ( ! empty( $all[ $module ]['enabled'] ) ) {
				$active[] = $module;
			}
		}

		$rows = array(
			'version'       => OPTIMAZZ_VERSION,
			'page_cache'    => self::on_off( $on ) . ( is_multisite() ? ' (managed by the network)' : '' ),
			'cached_pages'  => (int) ( isset( $stats['pages'] ) ? $stats['pages'] : $stats['files'] ),
			'cache_size'    => $stats['bytes'] ? size_format( (int) $stats['bytes'], 1 ) : '0 B',
			'dropin'        => $dropin,
			'wp_cache'      => self::on_off( ! empty( $health['wp_cache'] ) ),
			'auto_preload'  => ( $on && ! empty( $cache['preload'] ) ) ? (string) $cache['preload_interval'] : 'off',
			'next_preload'  => $next ? ( $next <= time() ? 'overdue' : 'in ' . human_time_diff( time(), $next ) ) : '-',
			'last_preload'  => ( is_array( $last ) && ! empty( $last['time'] ) ) ? human_time_diff( (int) $last['time'], time() ) . ' ago, ' . (int) $last['warmed'] . ' pages' : '-',
			'safe_mode'     => self::on_off( $settings->safe_mode() ),
			'modules'       => $active ? implode( ', ', $active ) : 'none',
		);

		if ( 'json' === $assoc_args['format'] ) {
			WP_CLI::line( (string) wp_json_encode( $rows ) );
			return;
		}
		$items = array();
		foreach ( $rows as $key => $value ) {
			$items[] = array(
				'field' => $key,
				'value' => $value,
			);
		}
		WP_CLI\Utils\format_items( $assoc_args['format'], $items, array( 'field', 'value' ) );
		if ( $health['conflict'] ) {
			WP_CLI::warning( 'Another plugin owns advanced-cache.php, so Optimazz cannot serve cached pages.' );
		}
	}

	/**
	 * Clear cached pages: the whole page cache, or only the given URLs.
	 *
	 * On a multisite network this clears the current site (choose it with
	 * --url); use `wp optimazz network purge` for every site.
	 *
	 * ## OPTIONS
	 *
	 * [<page-url>...]
	 * : Only clear these pages (full URLs of this site).
	 *
	 * ## EXAMPLES
	 *
	 *     # Clear everything.
	 *     $ wp optimazz purge
	 *
	 *     # Clear two pages.
	 *     $ wp optimazz purge https://example.com/ https://example.com/about/
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function purge( $args, $assoc_args ) {
		if ( is_multisite() && ! Network::cache_enabled() ) {
			WP_CLI::error( 'Page caching is off for the network. Turn it on with: wp optimazz network set enabled on' );
		}
		if ( ! $args ) {
			Manager::storage()->purge_all();
			WP_CLI::success( 'Page cache cleared.' );
			return;
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( $args as $url ) {
			if ( wp_parse_url( $url, PHP_URL_HOST ) !== $host ) {
				WP_CLI::error( sprintf( '%s is not a page of this site (%s).', $url, home_url( '/' ) ) );
			}
		}
		foreach ( $args as $url ) {
			Manager::storage()->purge_url( $url );
		}
		WP_CLI::success( sprintf( 'Cleared %d %s.', count( $args ), 1 === count( $args ) ? 'page' : 'pages' ) );
	}

	/**
	 * Warm the page cache now: request every page so it is stored.
	 *
	 * Uses the same page list as the admin's Preload button (home page,
	 * pages, posts, categories and tags). On a multisite network this warms
	 * the current site (choose it with --url).
	 *
	 * ## OPTIONS
	 *
	 * [--background]
	 * : Don't wait: start the preload on the server in the background and
	 * return at once. Use this in hosting panels that stop commands after a
	 * time limit.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp optimazz preload
	 *     $ wp optimazz preload --url=https://example.com/shop/
	 *     $ wp optimazz preload --background
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function preload( $args, $assoc_args ) {
		if ( ! self::cache_on() ) {
			WP_CLI::error( is_multisite() ? 'Page caching is off for this site.' : 'Page caching is off. Turn it on with: wp optimazz settings set cache.enabled on' );
		}
		if ( WP_CLI\Utils\get_flag_value( $assoc_args, 'background', false ) ) {
			self::queue();
			WP_CLI::success( 'Preload started in the background on the server. Check progress with: wp optimazz status' );
			return;
		}
		self::warm();
	}

	/**
	 * Turn Safe Mode on or off, or show it.
	 *
	 * Safe Mode pauses the optimizations most likely to break a theme or page
	 * builder (combine CSS, async CSS, remove block CSS, JavaScript delay)
	 * without changing your saved settings.
	 *
	 * ## OPTIONS
	 *
	 * [<state>]
	 * : on, off, or leave out to show the current state.
	 * ---
	 * options:
	 *   - on
	 *   - off
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp optimazz safe-mode on
	 *     $ wp optimazz safe-mode
	 *
	 * @subcommand safe-mode
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 * @return void
	 */
	public function safe_mode( $args, $assoc_args ) {
		$settings = Plugin::instance()->settings();
		if ( ! $args ) {
			WP_CLI::line( 'Safe Mode is ' . self::on_off( $settings->safe_mode() ) . '.' );
			return;
		}
		$on     = 'on' === $args[0];
		$result = SettingsActions::save( $settings, array( 'tools' => array( 'safe_mode' => $on ) ) );
		WP_CLI::success( 'Safe Mode is ' . self::on_off( $on ) . '.' . ( $result['purged'] ? ' Cached pages were cleared.' : '' ) );
	}

	/**
	 * Warm the current site's pages with a progress bar. Shared with
	 * `wp optimazz network preload`.
	 *
	 * @param bool $fatal Stop the command on a problem (one site), or only warn
	 *                    and report it (several sites in a row).
	 * @return bool Whether warming finished without a problem.
	 */
	public static function warm( $fatal = true ) {
		$offset   = 0;
		$cached   = 0;
		$missed   = 0;
		$progress = null;
		$empty    = array(
			'processed' => 0,
			'cached'    => 0,
			'missed'    => 0,
			'diagnosis' => '',
			'total'     => 0,
			'done'      => true,
			'blocked'   => false,
		);
		do {
			$result = array_merge( $empty, (array) Preloader::warm_batch( $offset, 4 ) );
			if ( null === $progress ) {
				// Nothing processed on the first step although there are pages:
				// the cache engine isn't running here (config off, or another
				// plugin owns advanced-cache.php).
				if ( 0 === (int) $result['processed'] && (int) $result['total'] > 0 ) {
					return self::problem( 'Nothing was warmed: the page cache is not running on this site. See: wp optimazz status', $fatal );
				}
				if ( ! empty( $result['breakdown'] ) ) {
					WP_CLI::log( sprintf( 'Found %d pages to warm: %s.', (int) $result['total'], $result['breakdown'] ) );
				}
				$progress = WP_CLI\Utils\make_progress_bar( 'Preloading', max( 1, (int) $result['total'] ) );
			}
			$offset += (int) $result['processed'];
			$cached += (int) $result['cached'];
			$missed += (int) $result['missed'];
			for ( $i = 0; $i < (int) $result['processed']; $i++ ) {
				$progress->tick();
			}
			if ( ! empty( $result['blocked'] ) ) {
				$progress->finish();
				return self::problem( 'Warming stopped: the server returned 403/429, so a firewall or security plugin is blocking the preload requests. Allow-list the "Optimazz-CacheWarmer" user agent.', $fatal );
			}
			if ( empty( $result['done'] ) && 0 === $cached && $missed >= 3 ) {
				$progress->finish();
				return self::problem( trim( 'Stopped: pages load but none are being saved to the cache. ' . $result['diagnosis'] ), $fatal );
			}
		} while ( empty( $result['done'] ) && (int) $result['processed'] > 0 );
		$progress->finish();

		$summary = sprintf( 'Warmed %d pages: %d cached', $offset, $cached );
		if ( $missed ) {
			$summary .= sprintf( ', %d not cached', $missed );
			WP_CLI::warning( trim( sprintf( '%d %s not cached. %s', $missed, 1 === $missed ? 'page was' : 'pages were', $result['diagnosis'] ) ) );
		}
		WP_CLI::success( $summary . '.' );
		return true;
	}

	/**
	 * Start a background preload of the current site now: the same job as
	 * the admin's automatic preload after a purge, scheduled for right now
	 * and handed to WP-Cron straight away (a request to the site's own
	 * wp-cron.php), so it doesn't wait for the next visitor. If the server
	 * can't call itself, it starts on the next visit instead. Shared with
	 * `wp optimazz network preload --background`.
	 *
	 * @return void
	 */
	public static function queue() {
		Preloader::queue_soon(); // Restart from the first page.
		$hook = Preloader::HOOK . '_once';
		wp_clear_scheduled_hook( $hook );
		wp_schedule_single_event( time() - 1, $hook );
		Preloader::sync_due();
		// Call the site's wp-cron.php ourselves. spawn_cron() can't be used
		// here: its 0.01s fire-and-forget request never leaves a CLI process
		// (the command ends first), yet it still takes WordPress's cron lock
		// for a minute. A plain request with a short wait starts the job;
		// wp-cron.php keeps running on the server after we stop waiting.
		wp_remote_get(
			site_url( 'wp-cron.php' ),
			array(
				'timeout'   => 0.5,
				'blocking'  => true,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress core filter.
			)
		);
	}

	/**
	 * Report a warming problem: stop the command, or warn and carry on.
	 *
	 * @param string $message Message.
	 * @param bool   $fatal   Stop the command.
	 * @return bool Always false.
	 */
	private static function problem( $message, $fatal ) {
		if ( $fatal ) {
			WP_CLI::error( $message );
		}
		WP_CLI::warning( $message );
		return false;
	}

	/**
	 * Whether Optimazz caches pages of the current site.
	 *
	 * @return bool
	 */
	private static function cache_on() {
		if ( is_multisite() ) {
			return Network::cache_enabled() && Network::is_cached_site( get_current_blog_id() );
		}
		return (bool) Plugin::instance()->settings()->get( 'cache.enabled', false );
	}

	/**
	 * @param bool $on State.
	 * @return string
	 */
	private static function on_off( $on ) {
		return $on ? 'on' : 'off';
	}
}
