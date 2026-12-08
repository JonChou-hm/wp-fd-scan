<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A copy of the banner settings the owner made in the Colchis dashboard, kept on a connected site and written into
 * the page, so that the visitor's browser does not have to ask the service for them before the page is painted.
 *
 * Why: the blocking script has to know the owner's own rules (trackers only the owner knows about) before any other
 * script runs, and asking the service for them takes a request that competes with the page's content on a slow phone.
 * With the copy in the page the script decides at once.
 *
 * How it works:
 *  - Only on a connected site. Not connected = nothing here runs, nothing is stored and nothing is contacted.
 *  - The settings are fetched from the service by WordPress itself (WP-Cron), never while a visitor's page is being
 *    built, so a slow or unreachable service cannot slow a page down. A copy older than ten minutes is refreshed the
 *    next time cron runs; a failed attempt is not repeated for five minutes.
 *  - The copy is JSON in a <script type="application/json"> element right before the banner script. The banner
 *    script treats it exactly like an answer from the service (it goes through the same filter) and ignores it if it
 *    is not for this site, is from the future, or is not where it should be. It then asks the service, as it always did.
 *  - A page that came out of a page cache carries an old copy (more than ten minutes). The banner script takes only the
 *    blocking rules from it, at once — an old copy can add blocking but never switches it off or relaxes it — and asks
 *    the service for the current settings after the page has loaded. A copy that says "banner off" is treated the same
 *    way however new it looks (the age is judged by the visitor's own clock): switching the banner off for everybody
 *    has to come from a current answer of the service, never from the page alone.
 */
class Colchis_CC_Config {

	/** The option that holds the copy: array( host, api, t (unix time it was fetched), tried, cfg (the settings) ). */
	const OPTION = 'colchis_cc_config';

	/** WP-Cron event that fetches the settings. */
	const CRON_HOOK = 'colchis_cc_refresh_config';

	/** Seconds after which the copy counts as old. The banner script uses the same ten minutes (CONFIG_TTL). */
	const TTL = 600;

	/** Seconds to wait before trying again after a failed fetch. */
	const RETRY = 300;

	/** The service's answer is a few kilobytes; anything larger is not what we asked for. */
	const MAX_BYTES = 262144;

	/** A copy larger than this is not written into pages. */
	const MAX_INLINE_BYTES = 65536;

	public function __construct() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'refresh' ) );
	}

	/** The stored copy when it belongs to this site and this service address, otherwise null. */
	public static function stored() {
		if ( ! Colchis_CC_Settings::is_connected() ) {
			return null;
		}
		$c = get_option( self::OPTION, array() );
		if ( ! is_array( $c ) || empty( $c['t'] ) || empty( $c['cfg'] ) || ! is_array( $c['cfg'] ) ) {
			return null;
		}
		if ( ! isset( $c['host'], $c['api'] ) || Colchis_CC_Settings::site_host() !== $c['host'] || COLCHIS_CC_API_URL !== $c['api'] ) {
			return null;
		}
		return $c;
	}

	/**
	 * The element that carries the copy, or an empty string when there is none to give.
	 * It goes right before the banner script in <head>.
	 */
	public static function inline_tag() {
		$c = self::stored();
		if ( null === $c ) {
			return '';
		}
		// Hex-escaped < > & ' ": nothing in the settings can end the element or open markup inside it.
		$json = wp_json_encode( $c['cfg'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		if ( ! is_string( $json ) || '' === $json || strlen( $json ) > self::MAX_INLINE_BYTES ) {
			return '';
		}
		return '<script type="application/json" id="colchis-config" data-t="' . (int) $c['t'] . '" data-no-optimize="1" data-no-minify="1">' . $json . "</script>\n";
	}

	/**
	 * Called while a page is being built: if the copy is missing or old, ask WP-Cron to fetch a new one.
	 * Nothing is fetched here.
	 */
	public static function maybe_schedule() {
		if ( ! Colchis_CC_Settings::is_connected() ) {
			return;
		}
		$c     = get_option( self::OPTION, array() );
		$c     = is_array( $c ) ? $c : array();
		$mine  = isset( $c['host'], $c['api'] ) && Colchis_CC_Settings::site_host() === $c['host'] && COLCHIS_CC_API_URL === $c['api'];
		$age   = ( $mine && ! empty( $c['t'] ) ) ? time() - (int) $c['t'] : PHP_INT_MAX;
		$tried = ( $mine && ! empty( $c['tried'] ) ) ? time() - (int) $c['tried'] : PHP_INT_MAX;
		if ( $age < self::TTL || $tried < self::RETRY ) {
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time(), self::CRON_HOOK );
		}
	}

	/**
	 * Fetches the settings of this site from the service and keeps them. Runs from WP-Cron, and once when the site
	 * is connected. Whatever happens, a copy that worked stays until a better one comes.
	 *
	 * @return bool True when a new copy was stored.
	 */
	public static function refresh() {
		if ( ! Colchis_CC_Settings::is_connected() ) {
			self::forget();
			return false;
		}
		$host   = Colchis_CC_Settings::site_host();
		$old    = get_option( self::OPTION, array() );
		$record = ( is_array( $old ) && isset( $old['host'], $old['api'] ) && $host === $old['host'] && COLCHIS_CC_API_URL === $old['api'] )
			? $old
			: array(
				'host' => $host,
				'api'  => COLCHIS_CC_API_URL,
				't'    => 0,
				'cfg'  => array(),
			);
		// Written before the request: while it is on its way (up to eight seconds) other pages must not start a second one.
		$record['tried'] = time();
		update_option( self::OPTION, $record, false );

		$response = wp_remote_get(
			trailingslashit( COLCHIS_CC_API_URL ) . 'v1/banner/' . rawurlencode( $host ),
			array(
				'timeout'             => 8,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_BYTES,
				'headers'             => array( 'Accept' => 'application/json' ),
			)
		);
		$cfg = null;
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( is_array( $data ) ) {
				$cfg = $data;
			}
		}
		// The site may have been disconnected while the request was on its way: then nothing is kept.
		if ( ! Colchis_CC_Settings::is_connected() ) {
			self::forget();
			return false;
		}
		if ( null !== $cfg && isset( $cfg['registered'] ) && false === $cfg['registered'] ) {
			// The service does not know this site (yet): nothing to copy, and an old copy would be wrong.
			$record['t']   = 0;
			$record['cfg'] = array();
			update_option( self::OPTION, $record, false );
			return false;
		}
		if ( null !== $cfg && self::acceptable( $cfg, $host ) ) {
			$record['t']   = time();
			$record['cfg'] = $cfg;
			update_option( self::OPTION, $record, false );
			return true;
		}
		// Unreachable, an error, or not the answer we asked for: keep the old copy, note the attempt.
		update_option( self::OPTION, $record, false );
		return false;
	}

	/**
	 * The answer is a registered site's settings, for this very site: registered under the site's own name or under
	 * the parent domain (the service answers with the parent's name for any of its subdomains). The banner script
	 * applies the same rule to the copy in the page.
	 */
	private static function acceptable( array $cfg, $host ) {
		if ( ! isset( $cfg['registered'], $cfg['domain'] ) || true !== $cfg['registered'] || ! is_string( $cfg['domain'] ) ) {
			return false;
		}
		$d = preg_replace( '/^www\./', '', strtolower( $cfg['domain'] ) );
		if ( $d === $host ) {
			return true;
		}
		return false !== strpos( $d, '.' ) && substr( $host, -( strlen( $d ) + 1 ) ) === '.' . $d;
	}

	/** Not connected any more (or never): nothing is kept. */
	public static function forget() {
		delete_option( self::OPTION );
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}
}
