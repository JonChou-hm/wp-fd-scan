<?php
/**
 * Local recommendations engine.
 *
 * Inspects the site's own settings, server capabilities and cache state — no
 * external service, no PageSpeed API — and returns a prioritised list of
 * "what to fix next" items. Each item may carry a one-click fix (a setting to
 * flip) so the dashboard can apply it directly.
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

use Optimazz\Modules\Media\Gd;
use Optimazz\Modules\Media\Converter;

defined( 'ABSPATH' ) || exit;

class Recommendations {

	/**
	 * Build the recommendation list from the current settings.
	 *
	 * @param array $settings Full settings array (as from Settings::all()).
	 * @return array[] List of recommendations, most important first.
	 */
	public static function generate( array $settings ) {
		$cache = isset( $settings['cache'] ) && is_array( $settings['cache'] ) ? $settings['cache'] : array();
		$js    = isset( $settings['js'] ) && is_array( $settings['js'] ) ? $settings['js'] : array();
		$css   = isset( $settings['css'] ) && is_array( $settings['css'] ) ? $settings['css'] : array();
		$media = isset( $settings['media'] ) && is_array( $settings['media'] ) ? $settings['media'] : array();
		$fonts = isset( $settings['fonts'] ) && is_array( $settings['fonts'] ) ? $settings['fonts'] : array();
		$db    = isset( $settings['database'] ) && is_array( $settings['database'] ) ? $settings['database'] : array();

		$tools = isset( $settings['tools'] ) && is_array( $settings['tools'] ) ? $settings['tools'] : array();
		$safe  = ! empty( $tools['safe_mode'] );

		$recs = array();

		$on = static function ( $arr, $key, $default = false ) {
			return ! empty( $arr[ $key ] ) ? true : ( isset( $arr[ $key ] ) ? (bool) $arr[ $key ] : (bool) $default );
		};

		// Safe Mode pauses the aggressive optimizations on the front end. Say so
		// up front (so a paused optimization does not look broken), and below we
		// skip recommending the very things Safe Mode is currently suppressing —
		// clicking "Fix it" on those would appear to do nothing.
		if ( $safe ) {
			$recs[] = self::rec( 'safe_mode', 'medium',
				__( 'Safe Mode is on — some optimizations are paused', 'optimazz' ),
				__( 'Combine/async CSS, remove-block-CSS and JavaScript delay are paused site-wide. Turn Safe Mode off on the Tools screen once your layout looks correct to get the full speed benefit.', 'optimazz' ),
				null,
				'tools'
			);
		}

		// ---- Page cache (biggest single win; not available on multisite) ----
		if ( ! \Optimazz\Core\Settings::server_features_allowed() ) {
			// Nothing to recommend — see Settings::server_features_allowed().
		} elseif ( ! $on( $cache, 'enabled' ) ) {
			$recs[] = self::rec( 'page_cache', 'high',
				__( 'Enable Page Cache', 'optimazz' ),
				__( 'Serve static HTML instead of running PHP on every request — the single biggest speed win.', 'optimazz' ),
				array( 'cache', 'enabled', true )
			);
		} elseif ( ! $on( $cache, 'preload' ) && ! is_multisite() ) {
			$recs[] = self::rec( 'preload', 'medium',
				__( 'Turn on cache preloading', 'optimazz' ),
				__( 'Warm the cache automatically so visitors never hit a cold, uncached page.', 'optimazz' ),
				array( 'cache', 'preload', true )
			);
		}

		// ---- JavaScript (Total Blocking Time) ----
		if ( ! $on( $js, 'enabled' ) ) {
			$recs[] = self::rec( 'js', 'high',
				__( 'Enable JavaScript optimization', 'optimazz' ),
				__( 'Defer and delay scripts to cut Total Blocking Time — the heaviest-weighted mobile metric.', 'optimazz' ),
				array( 'js', 'enabled', true )
			);
		} elseif ( ! $on( $js, 'delay' ) && ! $safe ) {
			// Skipped while Safe Mode is on — delay is paused, so "Fix it" would
			// flip the saved toggle but produce no visible change.
			$recs[] = self::rec( 'js_delay', 'medium',
				__( 'Delay JavaScript until interaction', 'optimazz' ),
				__( 'Delay non-critical scripts (analytics, chat, pixels) until the first interaction to reduce blocking time.', 'optimazz' ),
				array( 'js', 'delay', true )
			);
		}

		// ---- CSS ----
		if ( ! $on( $css, 'enabled' ) ) {
			$recs[] = self::rec( 'css', 'high',
				__( 'Enable CSS optimization', 'optimazz' ),
				__( 'Minify CSS to remove render-blocking bytes and speed up First Contentful Paint.', 'optimazz' ),
				array( 'css', 'enabled', true )
			);
		}

		// ---- Media / images (LCP + CLS) ----
		if ( ! $on( $media, 'enabled' ) ) {
			$recs[] = self::rec( 'media', 'high',
				__( 'Enable Image optimization', 'optimazz' ),
				__( 'Lazy-load images, reserve their space (to prevent layout shift) and serve next-gen formats.', 'optimazz' ),
				array( 'media', 'enabled', true )
			);
		} else {
			if ( ! $on( $media, 'add_dimensions' ) ) {
				$recs[] = self::rec( 'dimensions', 'medium',
					__( 'Reserve image space (fix layout shift)', 'optimazz' ),
					__( 'Add missing image dimensions and aspect-ratio so images do not push content down as they load (lowers CLS).', 'optimazz' ),
					array( 'media', 'add_dimensions', true )
				);
			}
			if ( ! $on( $media, 'lazy_load' ) ) {
				$recs[] = self::rec( 'lazy', 'low',
					__( 'Lazy-load images', 'optimazz' ),
					__( 'Load off-screen images only when scrolled into view to speed up the initial load.', 'optimazz' ),
					array( 'media', 'lazy_load', true )
				);
			}
			// WebP — only suggest when the server can actually generate it.
			if ( ! $on( $media, 'webp' ) && Converter::can_webp() ) {
				$recs[] = self::rec( 'webp', 'medium',
					__( 'Serve WebP images', 'optimazz' ),
					__( 'Generate and serve WebP copies — typically 25–35% smaller than JPEG/PNG at the same quality.', 'optimazz' ),
					array( 'media', 'webp', true )
				);
			}
		}

		// ---- Fonts (CLS) ----
		if ( $on( $fonts, 'enabled' ) ) {
			$display = isset( $fonts['font_display'] ) ? (string) $fonts['font_display'] : ( $on( $fonts, 'display_swap', true ) ? 'swap' : '' );
			if ( 'optional' !== $display ) {
				$recs[] = self::rec( 'font_display', 'medium',
					__( 'Set font loading to "Optional" (reduce CLS)', 'optimazz' ),
					__( 'The "swap" mode lets web fonts reflow the page as they load, raising Cumulative Layout Shift. "Optional" removes that shift.', 'optimazz' ),
					array( 'fonts', 'font_display', 'optional' )
				);
			}
		} elseif ( ! $on( $fonts, 'enabled' ) ) {
			$recs[] = self::rec( 'fonts', 'low',
				__( 'Enable Font optimization', 'optimazz' ),
				__( 'Preconnect to font hosts and control font-display to reduce render-blocking and layout shift.', 'optimazz' ),
				array( 'fonts', 'enabled', true )
			);
		}

		// ---- Database ----
		if ( ! $on( $db, 'enabled' ) ) {
			$recs[] = self::rec( 'database', 'low',
				__( 'Enable Database cleanup', 'optimazz' ),
				__( 'Remove revisions, auto-drafts, spam and expired transients, and optimize tables to keep the database lean.', 'optimazz' ),
				array( 'database', 'enabled', true )
			);
		}

		// ---- Autoloaded options (every request loads them) ----
		$autoload = \Optimazz\Modules\Database\Autoload::total_bytes();
		if ( $autoload > \Optimazz\Modules\Database\Autoload::WARN_BYTES ) {
			$recs[] = self::rec( 'autoload', 'medium',
				/* translators: %s: size, e.g. "1.2 MB". */
				sprintf( __( 'Reduce autoloaded options (%s)', 'optimazz' ), size_format( $autoload, 1 ) ),
				__( 'WordPress loads these on every page. Over 800 KB slows down every request; the Database screen shows the biggest ones and stops autoloading them in one click (undo anytime).', 'optimazz' ),
				null,
				'database'
			);
		}

		// ---- Server capability (host action, no toggle) ----
		if ( ! Gd::has_engine() ) {
			$recs[] = self::rec( 'no_engine', 'high',
				__( 'Enable an image library on your server', 'optimazz' ),
				__( 'Your server has neither GD nor ImageMagick, so image compression and WebP/AVIF cannot run. Ask your host to enable the "php-gd" (or "php-imagick") extension. See Tools → Server Requirements.', 'optimazz' ),
				null,
				'tools'
			);
		}

		return self::sort( $recs );
	}

	/**
	 * Every one-click fix at once, for "Optimize in one click". Some fixes
	 * only appear once another is applied (JavaScript delay after JavaScript
	 * optimization is on), so fixes are applied in rounds until none are left.
	 *
	 * @param array $settings Current settings.
	 * @return array{settings:array,applied:string[]} The settings with every
	 *               fix applied, and the titles of the fixes.
	 */
	public static function optimize_all( array $settings ) {
		$applied = array();
		for ( $round = 0; $round < 5; $round++ ) {
			$changed = false;
			foreach ( self::generate( $settings ) as $rec ) {
				if ( empty( $rec['fix'] ) ) {
					continue;
				}
				$fix = $rec['fix'];
				if ( isset( $settings[ $fix['module'] ][ $fix['key'] ] ) && $settings[ $fix['module'] ][ $fix['key'] ] === $fix['value'] ) {
					continue; // Already set; a rule that can't be satisfied must not loop.
				}
				$settings[ $fix['module'] ][ $fix['key'] ] = $fix['value'];
				$applied[ $rec['id'] ] = $rec['title'];
				$changed               = true;
			}
			if ( ! $changed ) {
				break;
			}
		}
		return array(
			'settings' => $settings,
			'applied'  => array_values( $applied ),
		);
	}

	/**
	 * Build one recommendation row.
	 *
	 * @param string     $id    Stable id.
	 * @param string     $sev   high|medium|low.
	 * @param string     $title Short title.
	 * @param string     $desc  One-line description.
	 * @param array|null $fix   [ module, key, value ] for a one-click fix, or null.
	 * @param string     $link  Optional nav key to jump to.
	 * @return array
	 */
	private static function rec( $id, $sev, $title, $desc, $fix = null, $link = '' ) {
		$out = array(
			'id'       => $id,
			'severity' => $sev,
			'title'    => $title,
			'desc'     => $desc,
		);
		if ( is_array( $fix ) && count( $fix ) === 3 ) {
			$out['fix'] = array(
				'module' => (string) $fix[0],
				'key'    => (string) $fix[1],
				'value'  => $fix[2],
			);
		}
		if ( '' !== $link ) {
			$out['link'] = (string) $link;
		}
		return $out;
	}

	/**
	 * Sort recommendations by severity (high → low), stable within a level.
	 *
	 * @param array[] $recs Recommendations.
	 * @return array[]
	 */
	private static function sort( array $recs ) {
		$rank = array(
			'high'   => 0,
			'medium' => 1,
			'low'    => 2,
		);
		// Stable sort: decorate with original index.
		$i = 0;
		foreach ( $recs as &$r ) {
			$r['_i'] = $i++;
		}
		unset( $r );
		usort(
			$recs,
			static function ( $a, $b ) use ( $rank ) {
				$ra = isset( $rank[ $a['severity'] ] ) ? $rank[ $a['severity'] ] : 9;
				$rb = isset( $rank[ $b['severity'] ] ) ? $rank[ $b['severity'] ] : 9;
				if ( $ra !== $rb ) {
					return $ra <=> $rb;
				}
				return $a['_i'] <=> $b['_i'];
			}
		);
		foreach ( $recs as &$r ) {
			unset( $r['_i'] );
		}
		unset( $r );
		return $recs;
	}
}
