<?php
/**
 * Robots.txt rules and optional hard blocking for AI crawlers.
 *
 * @package Baken
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Controls crawler access.
 */
class BAKEN_Robots {

	const MARKER = '# Baken';

	/**
	 * Register hooks.
	 */
	public static function init() {
		// Run after SEO/optimisation plugins that replace robots.txt (Rank Math, Clearfy, etc.).
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), PHP_INT_MAX, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'enforce' ), -5 );
	}

	/**
	 * Append AI crawler rules to the virtual robots.txt.
	 *
	 * @param string $output    Current robots.txt.
	 * @param bool   $is_public Whether the site is public.
	 * @return string
	 */
	public static function robots_txt( $output, $is_public ) {
		if ( ! $is_public ) {
			return $output;
		}
		return self::append( $output );
	}

	/**
	 * Add our block unless it is already there.
	 *
	 * @param string $content Robots.txt content.
	 * @return string
	 */
	public static function append( $content ) {
		if ( false !== strpos( (string) $content, self::MARKER ) ) {
			return $content;
		}
		return rtrim( (string) $content ) . "\n\n" . self::rules() . "\n";
	}

	/**
	 * The block of rules this plugin adds.
	 *
	 * @return string
	 */
	public static function rules() {
		$lines = array( self::MARKER );
		$bots  = BAKEN_Bots::all();

		foreach ( (array) BAKEN_Settings::get( 'blocked_bots' ) as $slug ) {
			if ( isset( $bots[ $slug ] ) ) {
				$lines[] = 'User-agent: ' . $bots[ $slug ]['token'];
				$lines[] = 'Disallow: /';
				$lines[] = '';
			}
		}

		if ( BAKEN_Settings::get( 'llms_enabled' ) && BAKEN_Settings::get( 'robots_llms_hint' ) ) {
			$lines[] = '# LLM-friendly site summary: ' . BAKEN_LLMS::url();
		}

		return rtrim( implode( "\n", $lines ) );
	}

	/**
	 * Return 403 to blocked bots that ignore robots.txt.
	 */
	public static function enforce() {
		if ( ! BAKEN_Settings::get( 'enforce_block' ) || is_robots() ) {
			return;
		}
		$slug = BAKEN_Bots::current();
		if ( $slug && BAKEN_Bots::is_blocked( $slug ) ) {
			status_header( 403 );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo 'Access for this crawler is disabled by the site owner.';
			exit;
		}
	}
}
