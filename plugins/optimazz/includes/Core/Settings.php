<?php
/**
 * Settings store — single option holding all module settings.
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

defined( 'ABSPATH' ) || exit;

class Settings {

	const OPTION_KEY = 'optimazz_settings';

	/**
	 * Single-level backup of the settings taken before each save/reset, so the
	 * last change can be undone ("Revert last change").
	 */
	const BACKUP_KEY = 'optimazz_settings_backup';

	/**
	 * Settings that accept one of a fixed set of words (by key). An unknown
	 * value falls back to the first one.
	 */
	const CHOICES = array(
		'preload_interval' => array( 'twicedaily', 'hourly', 'daily' ),
		'schedule'         => array( 'off', 'daily', 'weekly', 'monthly' ),
		'backend'          => array( 'default', 'reduce', 'disable' ),
		'editor'           => array( 'default', 'reduce', 'disable' ),
		'frontend'         => array( 'default', 'reduce', 'disable' ),
		'font_display'     => array( 'swap', 'optional', 'block', 'auto', 'fallback' ),
	);

	/**
	 * In-memory cache of the settings array.
	 *
	 * @var array|null
	 */
	private $cache = null;

	/**
	 * Default settings for every module. Modules read their own sub-array.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'cache' => array(
				'enabled'             => false,
				'cache_logged_in'     => false,
				'cache_mobile'        => true,
				'ignored_query_args'  => array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid' ),
				'excluded_uris'       => array( '/cart/', '/checkout/', '/my-account/' ),
				'excluded_cookies'    => array(),
				'excluded_user_agents' => array(),
				// Cookies whose value changes the page (currency / language switchers):
				// each value gets its own cached copy instead of one copy for all.
				'vary_cookies'        => array( 'wmc_current_currency', 'aelia_cs_selected_currency', 'woocs_current_currency' ),
				'lifespan_hours'      => 0,
				'serve_stale'         => true, // After a post update, show the old page until its new copy is built.
				'preload'             => true,
				'preload_interval'    => 'twicedaily', // hourly | twicedaily | daily — how often the auto-preload runs.
				// Off by default: enabling it writes Expires/Cache-Control rules
				// to the site's .htaccess, so it is opt-in rather than modifying
				// a shared file silently on activation.
				'browser_cache'       => false,
			),
			'js'    => array(
				'enabled'     => false,
				'minify'      => false,
				'defer'       => true,
				'delay'       => true,
				'delay_all'   => false,
				'delay_list'  => array(),
				'exclusions'  => array(), // Skip BOTH defer and delay (kept for back-compat).
				'no_defer'    => array(), // Scripts that must not be deferred.
				'no_delay'    => array(), // Scripts that must not be delayed.
			),
			'css'   => array(
				'enabled'        => false,
				'minify'         => true,
				'combine'        => false,
				'async_load'     => false,
				'critical_css'   => '', // Above-the-fold CSS inlined when async loading is on.
				'remove_block_css' => false, // Dequeue block-editor / global styles on the front end.
				'remove_woo_css'   => false, // Load WooCommerce styles only on shop/cart/checkout/account.
				'remove_edd_css'   => false, // Load Easy Digital Downloads styles only on EDD pages.
				'exclusions'     => array(),
			),
			'html'  => array(
				'enabled'         => false, // Minify the page HTML (off by default).
				'remove_comments' => true,
			),
			'media' => array(
				'enabled'         => false,
				'lazy_load'       => true,
				'lazy_iframes'    => true,
				'lazy_video'      => true, // <video>: no download before play; later autoplay videos load when scrolled near.
				'lazy_bg'         => false,
				'skip_first'      => 1,
				'add_dimensions'  => true,
				'preload_lcp'     => true,
				'webp'            => false,
				'webp_generate'   => false,
				'avif'            => false,
				'youtube_preview' => false,
				'compress'         => false,
				'png_to_jpg'       => false,
				'backup_originals' => true,
				'quality'          => 82,
				'max_width'        => 2560,
				'exclusions'       => array(),
			),
			'database' => array(
				'enabled'            => false,
				'revisions'          => true,
				'auto_drafts'        => true,
				'trashed_posts'      => true,
				'spam_comments'      => true,
				'trashed_comments'   => true,
				'expired_transients' => true,
				'optimize_tables'    => true,
				'schedule'           => 'off',
			),
			'heartbeat' => array(
				'enabled'  => false,
				'backend'  => 'reduce',
				'editor'   => 'default',
				'frontend' => 'disable',
			),
			'fonts' => array(
				'enabled'      => false,
				'display_swap' => true, // Back-compat; superseded by font_display.
				'font_display' => 'swap', // swap | optional | block. 'optional' removes font-swap CLS.
				'combine_google' => true, // Merge all Google Fonts requests into one.
				'trim_weights'   => true, // Request only the font weights the page uses.
				'async_google'   => true, // Load the Google Fonts stylesheet without blocking rendering.
				'preload'      => array(),
			),
			'tweaks' => array(
				'enabled'              => false,
				'disable_emojis'       => true,
				'disable_embeds'       => false,
				'disable_dashicons'    => false,
				'remove_query_strings' => false,
				'disable_xmlrpc'       => false,
				'disable_pingback'     => true,
				'remove_meta'          => true,
				'dns_prefetch'         => array(),
				'preconnect'           => array(),
			),
			'cdn' => array(
				'enabled'    => false,
				'url'        => '',
				'exclusions' => array(),
			),
			// Global safety switches (not a front-end module).
			'tools' => array(
				// Safe Mode pauses the optimizations most likely to break a theme
				// or page builder — CSS combine, async CSS, dequeue block CSS, and
				// JavaScript delay — while leaving the safe ones (cache, minify,
				// defer, lazy-load…) on. Your saved toggles are untouched; they
				// simply don't take effect on the front end until Safe Mode is off.
				'safe_mode' => false,
				// Let AI assistants (MCP Adapter / REST) use the Optimazz abilities.
				// Off by default; admins only either way. See Core\Abilities.
				'ai_access' => false,
			),
		);
	}

	/**
	 * Get the full settings array (merged with defaults).
	 *
	 * @return array
	 */
	public function all() {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION_KEY, array() );
			$this->cache = self::enforce_platform( $this->merge_deep( self::defaults(), is_array( $stored ) ? $stored : array() ) );
		}
		return $this->cache;
	}

	/**
	 * Whether the current code may write SHARED server files.
	 *
	 * Page cache (wp-config.php WP_CACHE, wp-content/advanced-cache.php and the
	 * cache folder) and browser-cache rules (.htaccess) are one-per-install. On
	 * a single site its own settings control them. On multisite only a network
	 * action (Network::sync() and friends, run for the super admin) may write
	 * them — never a site's own settings save, so one site can't change caching
	 * for the others and a site admin can't rewrite wp-config.php / .htaccess.
	 *
	 * @return bool
	 */
	public static function server_features_allowed() {
		return ! is_multisite() || Network::is_writing();
	}

	/**
	 * On multisite the page-cache switches come from the network settings
	 * (Network Admin → Optimazz); each site keeps its own exclusions.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	private static function enforce_platform( array $settings ) {
		if ( is_multisite() && isset( $settings['cache'] ) && is_array( $settings['cache'] ) ) {
			$settings['cache'] = array_merge( $settings['cache'], Network::settings() );
		}
		return $settings;
	}

	/**
	 * Get one module's settings sub-array.
	 *
	 * @param string $module Module key.
	 * @return array
	 */
	public function for_module( $module ) {
		$all = $this->all();
		return isset( $all[ $module ] ) ? $all[ $module ] : array();
	}

	/**
	 * Get a single value via "module.key" dot path.
	 *
	 * @param string $path    Dot path e.g. "cache.enabled".
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public function get( $path, $default = null ) {
		$parts = explode( '.', $path );
		$value = $this->all();
		foreach ( $parts as $part ) {
			if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
				return $default;
			}
			$value = $value[ $part ];
		}
		return $value;
	}

	/**
	 * Persist settings: merge incoming over the CURRENT stored values (so a
	 * partial save never wipes untouched modules), then sanitize against the
	 * defaults schema (type-coerce, clamp, drop unknown keys).
	 *
	 * @param array $new Incoming settings (full or partial).
	 * @return array The saved, normalized settings.
	 */
	public function save( array $new ) {
		$this->snapshot(); // Capture the current state so this save can be undone.
		$merged = $this->merge_deep( $this->all(), $new );
		$clean  = $this->sanitize( $merged );
		update_option( self::OPTION_KEY, $clean );
		$this->cache = $clean;
		return $clean;
	}

	/**
	 * Reset all settings to their defaults (bypassing the merge).
	 *
	 * @param string[] $keep Settings to keep as they are, as "module.key"
	 *                       (e.g. tools.ai_access, so an AI assistant that
	 *                       resets the settings can still undo it).
	 * @return array The default settings, now saved.
	 */
	public function reset( array $keep = array() ) {
		$current = $this->all();
		$this->snapshot(); // A reset can be undone too.
		$defaults = self::defaults();
		foreach ( $keep as $path ) {
			list( $module, $key ) = array_pad( explode( '.', (string) $path, 2 ), 2, '' );
			if ( isset( $defaults[ $module ] ) && array_key_exists( $key, $defaults[ $module ] ) && isset( $current[ $module ][ $key ] ) ) {
				$defaults[ $module ][ $key ] = $current[ $module ][ $key ];
			}
		}
		update_option( self::OPTION_KEY, $defaults );
		$this->cache = self::enforce_platform( $defaults ); // On multisite: network cache switches stay.
		return $this->cache;
	}

	/**
	 * Store the current settings as the single-level undo backup.
	 *
	 * @return void
	 */
	private function snapshot() {
		update_option( self::BACKUP_KEY, $this->all(), false );
	}

	/**
	 * Whether an undo backup exists to revert to.
	 *
	 * @return bool
	 */
	public function has_backup() {
		return is_array( get_option( self::BACKUP_KEY, null ) );
	}

	/**
	 * Restore the last backed-up settings. The pre-revert state is stored back
	 * as the new backup, so pressing revert again redoes the change.
	 *
	 * @param string[] $keep Settings to keep as they are, as "module.key".
	 * @return array|null The restored settings, or null if there was no backup.
	 */
	public function revert( array $keep = array() ) {
		$backup = get_option( self::BACKUP_KEY, null );
		if ( ! is_array( $backup ) ) {
			return null;
		}
		$current = $this->all(); // Save current so revert is itself reversible.
		$clean   = $this->sanitize( $this->merge_deep( self::defaults(), $backup ) );
		foreach ( $keep as $path ) {
			list( $module, $key ) = array_pad( explode( '.', (string) $path, 2 ), 2, '' );
			if ( isset( $clean[ $module ] ) && array_key_exists( $key, $clean[ $module ] ) && isset( $current[ $module ][ $key ] ) ) {
				$clean[ $module ][ $key ] = $current[ $module ][ $key ];
			}
		}
		update_option( self::OPTION_KEY, $clean );
		update_option( self::BACKUP_KEY, $current, false );
		$this->cache = $clean;
		return $clean;
	}

	/**
	 * Whether Safe Mode is active. When on, the front-end modules pause the
	 * optimizations most likely to break a theme/builder (see the `tools`
	 * defaults) without changing the user's saved toggles. Filterable so a
	 * host or mu-plugin can force it on during an incident.
	 *
	 * @return bool
	 */
	public function safe_mode() {
		return (bool) apply_filters( 'optimazz_safe_mode', (bool) $this->get( 'tools.safe_mode', false ) );
	}

	/**
	 * Sanitize a full settings array against the defaults schema.
	 * Only keys present in defaults() survive; each value is coerced to the
	 * type of its default and clamped/validated where appropriate.
	 *
	 * @param array $settings Raw settings.
	 * @return array
	 */
	private function sanitize( array $settings ) {
		$clean = array();
		foreach ( self::defaults() as $module => $fields ) {
			$clean[ $module ] = array();
			$incoming         = ( isset( $settings[ $module ] ) && is_array( $settings[ $module ] ) ) ? $settings[ $module ] : array();
			foreach ( $fields as $key => $default ) {
				$value                    = array_key_exists( $key, $incoming ) ? $incoming[ $key ] : $default;
				$clean[ $module ][ $key ] = $this->sanitize_value( $module, $key, $value, $default );
			}
		}
		return self::enforce_platform( $clean );
	}

	/**
	 * Coerce/validate one setting value based on its default's type.
	 *
	 * @param string $module  Module key.
	 * @param string $key     Field key.
	 * @param mixed  $value   Incoming value.
	 * @param mixed  $default Default value (defines the expected type).
	 * @return mixed
	 */
	private function sanitize_value( $module, $key, $value, $default ) {
		if ( is_bool( $default ) ) {
			return (bool) $value;
		}

		if ( is_int( $default ) ) {
			return $this->clamp( $module . '.' . $key, (int) $value );
		}

		if ( is_array( $default ) ) {
			if ( ! is_array( $value ) ) {
				return array();
			}
			$url_lists = array( 'dns_prefetch', 'preconnect', 'preload' );
			$is_url    = in_array( $key, $url_lists, true );
			$out       = array();
			foreach ( $value as $item ) {
				if ( ! is_scalar( $item ) ) {
					continue;
				}
				$item = $is_url ? esc_url_raw( (string) $item ) : sanitize_text_field( (string) $item );
				if ( '' !== $item ) {
					$out[] = $item;
				}
			}
			return array_values( array_unique( $out ) );
		}

		// String values.
		if ( 'cdn' === $module && 'url' === $key ) {
			return esc_url_raw( (string) $value );
		}
		if ( 'critical_css' === $key ) {
			// Raw CSS — do not run through sanitize_text_field (it would destroy
			// the CSS). Only neutralise anything that could break out of the
			// <style> wrapper. Set by manage_options users (on multisite, site
			// admins without unfiltered_html). Repeat until nothing changes, so
			// nested input like "</sty</stylele" can't rebuild a tag.
			$css = (string) $value;
			do {
				$before = $css;
				$css    = str_ireplace( array( '</style', '<script', '</script', '<!--', '-->' ), '', $css );
			} while ( $css !== $before );
			return trim( $css );
		}
		if ( isset( self::CHOICES[ $key ] ) ) {
			$v = sanitize_key( (string) $value );
			return in_array( $v, self::CHOICES[ $key ], true ) ? $v : self::CHOICES[ $key ][0];
		}
		return sanitize_text_field( (string) $value );
	}

	/**
	 * Clamp known integer settings to sane ranges.
	 *
	 * @param string $path  module.key path.
	 * @param int    $value Value.
	 * @return int
	 */
	private function clamp( $path, $value ) {
		$ranges = array(
			'cache.lifespan_hours' => array( 0, 720 ),
			'media.skip_first'     => array( 0, 20 ),
			'media.quality'        => array( 1, 100 ),
			'media.max_width'      => array( 200, 6000 ),
		);
		if ( isset( $ranges[ $path ] ) ) {
			return max( $ranges[ $path ][0], min( $ranges[ $path ][1], $value ) );
		}
		return $value;
	}

	/**
	 * Recursive merge where scalar/list values from $override win.
	 *
	 * @param array $base     Defaults.
	 * @param array $override Stored / incoming.
	 * @return array
	 */
	private function merge_deep( array $base, array $override ) {
		foreach ( $override as $key => $value ) {
			if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && $this->is_assoc( $base[ $key ] ) ) {
				$base[ $key ] = $this->merge_deep( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	/**
	 * Whether an array is associative (vs a plain list).
	 *
	 * @param array $arr Array.
	 * @return bool
	 */
	private function is_assoc( array $arr ) {
		if ( array() === $arr ) {
			return false;
		}
		return array_keys( $arr ) !== range( 0, count( $arr ) - 1 );
	}
}
