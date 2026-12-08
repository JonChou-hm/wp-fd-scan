<?php
/**
 * [qalyze_badge] shortcode and matching Gutenberg block — embeds the site's live
 * Qalyze score badge image anywhere on the front end.
 *
 * @package Qalyze_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Qalyze_Badge {

	/**
	 * Registers the shortcode and the block.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'qalyze_badge', array( __CLASS__, 'render' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Registers the qalyze/badge dynamic block. No JS build step is used — the
	 * editor script is plain ES5 registered directly against WordPress's bundled
	 * @wordpress/* script handles.
	 *
	 * @return void
	 */
	public static function register_block() {
		wp_register_script(
			'qalyze-badge-block-editor',
			QALYZE_SCANNER_PLUGIN_URL . 'assets/badge-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-i18n' ),
			QALYZE_SCANNER_VERSION,
			true
		);

		register_block_type(
			QALYZE_SCANNER_PLUGIN_DIR . 'blocks/badge',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
	}

	/**
	 * Block render_callback — the block takes no attributes, so this just delegates
	 * to the same renderer the shortcode uses.
	 *
	 * @return string HTML.
	 */
	public static function render_block() {
		return self::render( array() );
	}

	/**
	 * Fetches (and caches) a summary of the last completed scan for badge rendering.
	 * Cached for 12 hours per scan ID — this renders on public-facing pages, on every
	 * visitor's page view, so it must never make a live request to qalyze.de per hit.
	 *
	 * @return array{score:int,reportUrl:string}|null
	 */
	private static function get_cached_summary() {
		$scan_id = get_option( 'qalyze_scan_id', '' );
		if ( empty( $scan_id ) ) {
			return null;
		}

		// get_transient() returns false for both "never cached" and "cached value IS
		// false" — indistinguishable. So the "not ready yet" state below is cached as
		// the string 'pending', not a falsy value, to keep that lookup unambiguous.
		$cache_key = 'qalyze_badge_' . $scan_id;
		$cached    = get_transient( $cache_key );
		if ( 'pending' === $cached ) {
			return null;
		}
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$scan = Qalyze_Api::get_scan( $scan_id );
		if ( is_wp_error( $scan ) || ! isset( $scan['status'] ) || 'COMPLETED' !== $scan['status'] ) {
			// Cache the "not ready" result too (briefly), so a pending scan doesn't
			// trigger a fresh remote request on every single page view either.
			set_transient( $cache_key, 'pending', 15 * MINUTE_IN_SECONDS );
			return null;
		}

		$summary = array(
			'score'     => isset( $scan['overallScore'] ) ? (int) $scan['overallScore'] : 0,
			'reportUrl' => isset( $scan['reportUrl'] ) ? $scan['reportUrl'] : '',
		);
		set_transient( $cache_key, $summary, 12 * HOUR_IN_SECONDS );
		return $summary;
	}

	/**
	 * Renders the badge image, linked to the public report. Renders nothing (rather
	 * than a broken image) if there's no completed scan yet — safe default for a
	 * front-end embed that any visitor could see.
	 *
	 * @param array $atts Shortcode attributes (currently unused).
	 * @return string HTML.
	 */
	public static function render( $atts = array() ) {
		$summary = self::get_cached_summary();
		if ( null === $summary ) {
			return '';
		}

		$score    = $summary['score'];
		$verified = $score >= 80;
		$host     = wp_parse_url( home_url(), PHP_URL_HOST );
		$lang     = Qalyze_Api::detect_language();

		$src = add_query_arg(
			array(
				'score'    => $score,
				'domain'   => rawurlencode( $host ),
				'lang'     => $lang,
				'verified' => $verified ? '1' : '0',
			),
			'https://qalyze.de/api/scans/' . rawurlencode( get_option( 'qalyze_scan_id', '' ) ) . '/badge'
		);

		$width  = $verified ? 360 : 220;
		$height = $verified ? 175 : 90;
		$alt    = sprintf(
			/* translators: %d: score out of 100 */
			__( 'Qalyze website score: %d out of 100', 'qalyze-website-scanner' ),
			$score
		);

		$img = sprintf(
			'<img src="%1$s" width="%2$d" height="%3$d" alt="%4$s" loading="lazy" style="max-width:100%%;height:auto;border:0;" />',
			esc_url( $src ),
			$width,
			$height,
			esc_attr( $alt )
		);

		if ( ! empty( $summary['reportUrl'] ) ) {
			return '<a href="' . esc_url( $summary['reportUrl'] ) . '" target="_blank" rel="noopener noreferrer">' . $img . '</a>';
		}
		return $img;
	}
}
