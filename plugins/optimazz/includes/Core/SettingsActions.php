<?php
/**
 * Apply a settings change the same way everywhere (admin screen, WP-CLI):
 * save, re-sync the page cache, clear pages that the change made stale, and
 * hand Safe Mode over to / back from the update guard.
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

use Optimazz\Modules\Cache\Manager;

defined( 'ABSPATH' ) || exit;

class SettingsActions {

	/**
	 * Save new settings (full or partial) and apply them.
	 *
	 * @param Settings $settings Settings store.
	 * @param array    $incoming New values, e.g. array( 'css' => array( 'minify' => true ) ).
	 * @return array{settings:array,purged:bool}
	 */
	public static function save( Settings $settings, array $incoming ) {
		$before = $settings->all();
		$saved  = $settings->save( $incoming );

		// Keep the drop-in + engine config in sync with the new settings.
		Manager::sync( isset( $saved['cache'] ) ? $saved['cache'] : array() );

		// Cached HTML embeds the output of the front-end modules (optimized CSS
		// and JS URLs, lazy-load markup, CDN hostnames...). If any of those
		// changed, the stored pages are stale and would keep serving the old
		// markup until something else happened to purge them — so purge now.
		// 'tools' is included because toggling Safe Mode changes the CSS/JS that
		// modules emit into the page, so stale cached HTML must be cleared for the
		// change to take effect immediately (the whole point of Safe Mode).
		// 'cache' is included so a new exclusion (or lifetime, mobile split …)
		// also drops pages that were cached under the old rules.
		$purged = false;
		foreach ( array( 'cache', 'css', 'js', 'html', 'media', 'fonts', 'cdn', 'tweaks', 'tools' ) as $mod ) {
			$old = isset( $before[ $mod ] ) ? $before[ $mod ] : array();
			$new = isset( $saved[ $mod ] ) ? $saved[ $mod ] : array();
			if ( 'cache' === $mod ) {
				// Preload schedule, browser-cache headers and stale serving don't change the
				// cached HTML — changing them must not throw the cache away.
				foreach ( array( 'preload', 'preload_interval', 'browser_cache', 'serve_stale' ) as $key ) {
					unset( $old[ $key ], $new[ $key ] );
				}
			}
			if ( 'tools' === $mod ) {
				// AI access changes who may call the abilities, not the page.
				unset( $old['ai_access'], $new['ai_access'] );
			}
			if ( wp_json_encode( $old ) !== wp_json_encode( $new ) ) {
				$purged = true;
				break;
			}
		}
		if ( $purged ) {
			Manager::purge_and_rewarm();
		}

		// If Safe Mode is being switched OFF, clear any guard notice but schedule
		// a fresh health check shortly after: if the generated CSS still 404s
		// (e.g. an external cache is not yet cleared), the guard re-protects the
		// site automatically instead of leaving it broken.
		$was_safe = ! empty( $before['tools']['safe_mode'] );
		$now_safe = ! empty( $saved['tools']['safe_mode'] );
		if ( $was_safe && ! $now_safe ) {
			Guard::clear();
			Guard::schedule( 20 );
		}
		// Safe Mode switched ON deliberately — the guard hands off and will
		// never auto-disable it.
		if ( ! $was_safe && $now_safe ) {
			Guard::clear();
		}

		return array(
			'settings' => $saved,
			'purged'   => $purged,
		);
	}

	/**
	 * Reset all settings to defaults and re-sync the cache.
	 *
	 * @param Settings $settings Settings store.
	 * @param string[] $keep     Settings to keep, as "module.key".
	 * @return array The default settings, now saved.
	 */
	public static function reset( Settings $settings, array $keep = array() ) {
		$defaults = $settings->reset( $keep );
		Manager::sync( isset( $defaults['cache'] ) ? $defaults['cache'] : array() );
		// Every module just changed, so any stored page is stale.
		Manager::purge_and_rewarm();
		return $defaults;
	}

	/**
	 * Undo the last settings change (Safe Mode toggle, a save, or a reset).
	 * Restores the single-level backup; the pre-revert state becomes the new
	 * backup so revert can itself be undone.
	 *
	 * @param Settings $settings Settings store.
	 * @param string[] $keep     Settings to keep, as "module.key".
	 * @return array|null The restored settings, or null when there is no backup.
	 */
	public static function revert( Settings $settings, array $keep = array() ) {
		$restored = $settings->revert( $keep );
		if ( null === $restored ) {
			return null;
		}
		Manager::sync( isset( $restored['cache'] ) ? $restored['cache'] : array() );
		// The front-end output may have changed, so stored pages are stale.
		Manager::purge_and_rewarm();
		return $restored;
	}
}
