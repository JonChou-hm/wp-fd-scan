<?php
/**
 * Update safety guard — self-healing health check.
 *
 * After the plugin updates (see Lifecycle::maybe_upgrade) a one-off check is
 * scheduled. It fetches the site's own front page and verifies that the
 * generated CSS the page references actually loads. If it does not — the classic
 * "pages render unstyled after an update" break, caused by cached HTML pointing
 * at combined CSS that an external cache/CDN or a pre-fix purge removed — the
 * guard automatically switches on Safe Mode (which pauses the risky CSS/JS
 * transforms without changing the user's saved settings, so pages fall back to
 * their original, always-present stylesheets) and records an admin notice. The
 * site stays up on its own; the admin clears their server/CDN cache and turns
 * Safe Mode back off from Tools when ready.
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

use Optimazz\Modules\Cache\Manager;

defined( 'ABSPATH' ) || exit;

class Guard {

	/** Cron hook for the one-off health check. */
	const HOOK = 'optimazz_health_check';

	/** Option storing the last guard result (for the admin notice). */
	const STATE_KEY = 'optimazz_guard';

	/**
	 * Wire the scheduled-check handler.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Schedule a one-off check a short while from now, so the cache has time to
	 * re-warm after the post-update purge before we verify it.
	 *
	 * @param int $delay Seconds to wait (min 30).
	 * @return void
	 */
	public static function schedule( $delay = 90 ) {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + max( 30, (int) $delay ), self::HOOK );
		}
	}

	/**
	 * Run the health check. Safe to call directly (e.g. an admin "re-check").
	 *
	 * @return array The result: ['status'=>ok|broken|unknown, 'missing'=>int].
	 */
	public static function run() {
		$settings = new Settings();

		$result = self::inspect_front_page();

		// A builder stylesheet the cached page links is gone (the builder
		// cleared its CSS): clear the page cache so pages render again and the
		// builder writes its files back. Not a reason for Safe Mode.
		if ( ! empty( $result['missing_other'] ) && class_exists( '\Optimazz\Modules\Cache\Manager' ) ) {
			Manager::purge_and_rewarm();
		}

		// Nothing more to protect unless CSS optimization is on (that is what
		// emits the generated files a broken cache would 404 on).
		$css = $settings->for_module( 'css' );
		if ( empty( $css['enabled'] ) ) {
			self::clear();
			return $result;
		}

		if ( 'broken' !== $result['status'] ) {
			self::mark_ok( $result['status'], $settings );
			return $result;
		}

		// Broken: the front page references generated CSS that does not load.
		// Pause the risky transforms so pages use their original stylesheets, and
		// clear the page cache so they re-render immediately.
		$state = self::state();

		// If we already restored full optimization once and it broke again
		// within a day, stop flip-flopping: stay in Safe Mode and leave the
		// decision to the admin.
		$locked = $state && ! empty( $state['restored_at'] ) && ( time() - (int) $state['restored_at'] ) < DAY_IN_SECONDS;

		if ( ! $settings->safe_mode() ) {
			$settings->save( array( 'tools' => array( 'safe_mode' => true ) ) );
			if ( class_exists( '\Optimazz\Modules\Cache\Manager' ) ) {
				Manager::purge_and_rewarm();
			}
		}
		update_option(
			self::STATE_KEY,
			array(
				'status'  => 'protected',
				'auto'    => true, // Safe Mode was switched on by the guard, not the admin.
				'locked'  => $locked,
				'missing' => (int) $result['missing'],
				'checked' => time(),
			),
			false
		);

		// Keep checking so the site can recover on its own once the underlying
		// problem (usually a server/CDN cache) clears.
		if ( ! $locked ) {
			self::schedule( self::RECHECK_DELAY );
		}
		return $result;
	}

	/** Seconds between re-checks while the guard is protecting the site. */
	const RECHECK_DELAY = 1800;

	/** Seconds after auto-restoring optimization before verifying it held. */
	const VERIFY_DELAY = 120;

	/**
	 * Fetch the front page (same-origin) and confirm every combined-CSS URL it
	 * references responds 200. A single same-origin request to home_url — no SSRF
	 * surface, mirroring Dropin::live_check.
	 *
	 * @param string $url Page of this site to inspect (default: the front page).
	 * @return array ['status'=>ok|broken|unknown, 'missing'=>int]
	 */
	public static function inspect_front_page( $url = '' ) {
		$res = wp_remote_get(
			'' !== $url ? $url : home_url( '/' ),
			array(
				'timeout'   => 8,
				'sslverify' => false,
				'headers'   => array(
					'X-Optimazz-HealthCheck' => '1',
					'Cache-Control'          => 'no-cache',
				),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return array( 'status' => 'unknown', 'missing' => 0 );
		}

		$html = (string) wp_remote_retrieve_body( $res );

		// Stylesheets other plugins keep in uploads/ — page builders write one
		// per page (uploads/elementor/css/post-16.css …) and delete them when
		// their CSS cache is cleared. A cached page still links the deleted
		// file, so it shows unstyled until the page renders through PHP again.
		$other = self::missing_upload_styles( $html );

		// Match Optimazz's generated CSS URLs regardless of where they live
		// (uploads/optimazz/css/ now; wp-content/cache/optimazz/css/ on older sites).
		if ( ! preg_match_all( '#https?://[^"\'\s]+/optimazz/css/[a-f0-9]+\.css#i', $html, $m ) ) {
			// No combined CSS on the page — nothing that can 404 into an unstyled
			// render, so treat as healthy.
			return array(
				'status'        => 'ok',
				'missing'       => 0,
				'missing_other' => $other,
			);
		}

		// Only ever probe our own host — never follow an off-site URL that might
		// happen to match the pattern (defence in depth; no SSRF surface).
		// The site's own host, plus the configured CDN host when the CDN module
		// rewrites asset URLs (otherwise every stylesheet would be filtered out
		// and a broken CDN-served page would wrongly read as healthy).
		$hosts = array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$cdn   = ( new Settings() )->for_module( 'cdn' );
		if ( ! empty( $cdn['enabled'] ) && ! empty( $cdn['url'] ) ) {
			$cdn_host = strtolower( (string) wp_parse_url( (string) $cdn['url'], PHP_URL_HOST ) );
			if ( '' !== $cdn_host ) {
				$hosts[] = $cdn_host;
			}
		}
		$urls = array_values(
			array_filter(
				array_unique( $m[0] ),
				static function ( $u ) use ( $hosts ) {
					return in_array( strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ), $hosts, true );
				}
			)
		);
		$probe = array_slice( $urls, 0, 8 );
		$checked = 0;
		$missing = 0;
		foreach ( $probe as $url ) {
			$head = wp_remote_head( $url, array( 'timeout' => 5, 'sslverify' => false ) );
			$code = is_wp_error( $head ) ? 0 : (int) wp_remote_retrieve_response_code( $head );
			++$checked;
			if ( 200 !== $code ) {
				++$missing;
			}
		}
		// A genuine break deletes ALL the combined files together, so treat it as
		// broken only when several are missing (or every one probed is) — a lone
		// 404 is more likely a transient blip than a reason to pause optimization.
		$broken = ( $missing >= 2 ) || ( $checked > 0 && $missing === $checked );
		return array(
			'status'        => $broken ? 'broken' : 'ok',
			'missing'       => $missing,
			'missing_other' => $other,
		);
	}

	/**
	 * Stylesheets in uploads/ (not Optimazz's own) that the page links but
	 * that do not load. Same host only, at most 6 probed.
	 *
	 * @param string $html Page HTML.
	 * @return string[] Addresses that failed.
	 */
	public static function missing_upload_styles( $html ) {
		if ( ! preg_match_all( '#<link\b[^>]*\bhref=["\']([^"\']+\.css(?:\?[^"\']*)?)["\']#i', (string) $html, $m ) ) {
			return array();
		}
		$host    = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$uploads = wp_upload_dir( null, false );
		$base    = isset( $uploads['baseurl'] ) ? (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ) : '/wp-content/uploads';
		$missing = array();
		$probed  = 0;
		foreach ( array_unique( $m[1] ) as $url ) {
			$url = html_entity_decode( $url );
			if ( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== $host || false === strpos( (string) wp_parse_url( $url, PHP_URL_PATH ), $base . '/' ) || false !== strpos( $url, '/optimazz/css/' ) ) {
				continue;
			}
			if ( ++$probed > 6 ) {
				break;
			}
			$head = wp_remote_head( $url, array( 'timeout' => 5, 'sslverify' => false ) );
			if ( ! is_wp_error( $head ) && 404 === (int) wp_remote_retrieve_response_code( $head ) ) {
				$missing[] = $url;
			}
		}
		return $missing;
	}

	/**
	 * Record a healthy result. If the guard had previously auto-enabled Safe
	 * Mode, flip the notice to "recovered" so the admin knows it is safe to turn
	 * Safe Mode off; otherwise clear the state entirely.
	 *
	 * @param string $status ok|unknown.
	 * @return void
	 */
	private static function mark_ok( $status, Settings $settings ) {
		if ( 'ok' !== $status ) {
			// 'unknown' (could not reach the site) — leave state untouched, but
			// keep trying while we are protecting so recovery isn't missed.
			$state = self::state();
			if ( $state && isset( $state['status'] ) && 'protected' === $state['status'] && empty( $state['locked'] ) ) {
				self::schedule( self::RECHECK_DELAY );
			}
			return;
		}

		$state  = self::state();
		$status = ( $state && isset( $state['status'] ) ) ? $state['status'] : '';

		// The guard switched Safe Mode on (protected / legacy "recovered" state)
		// and the site is healthy again: restore full optimization automatically
		// instead of leaving the site running slower until someone notices a
		// notice. Then verify shortly afterwards that it holds.
		if ( in_array( $status, array( 'protected', 'recovered' ), true ) && empty( $state['locked'] ) && $settings->safe_mode() ) {
			$settings->save( array( 'tools' => array( 'safe_mode' => false ) ) );
			if ( class_exists( '\Optimazz\Modules\Cache\Manager' ) ) {
				Manager::purge_and_rewarm();
			}
			update_option(
				self::STATE_KEY,
				array(
					'status'      => 'restored',
					'restored_at' => time(),
					'checked'     => time(),
				),
				false
			);
			self::schedule( self::VERIFY_DELAY );
			return;
		}

		// Locked (broke again right after a restore) — Safe Mode stays on; tell
		// the admin the site is healthy now so they can decide.
		if ( 'protected' === $status && ! empty( $state['locked'] ) ) {
			update_option(
				self::STATE_KEY,
				array(
					'status'  => 'recovered',
					'locked'  => true,
					'checked' => time(),
				),
				false
			);
			return;
		}

		// A post-restore verification passed, or nothing was ever wrong. Keep
		// "restored_at" briefly so a relapse within a day is recognised.
		if ( 'restored' === $status ) {
			update_option(
				self::STATE_KEY,
				array(
					'status'      => 'healthy',
					'restored_at' => isset( $state['restored_at'] ) ? (int) $state['restored_at'] : time(),
					'checked'     => time(),
				),
				false
			);
			return;
		}
		if ( 'healthy' === $status && isset( $state['restored_at'] ) && ( time() - (int) $state['restored_at'] ) < DAY_IN_SECONDS ) {
			return; // still inside the relapse window
		}
		self::clear();
	}

	/**
	 * @return array|null The stored guard state, or null.
	 */
	public static function state() {
		$s = get_option( self::STATE_KEY, null );
		return is_array( $s ) ? $s : null;
	}

	/**
	 * @return void
	 */
	public static function clear() {
		delete_option( self::STATE_KEY );
	}
}
