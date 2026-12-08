<?php
/**
 * HTML module — minify the page's HTML: collapse runs of whitespace and
 * (optionally) remove HTML comments.
 *
 * Deliberately conservative so it can't change how a page looks:
 *  - <pre>, <textarea>, <script>, <style> and <code> are left exactly as
 *    they are (whitespace matters there, and inline JS/CSS has its own
 *    optimizations);
 *  - whitespace is collapsed to one space (or one line break when it
 *    contained one), never removed, so inline elements keep their spacing
 *    and multi-line inline event handlers keep working;
 *  - conditional comments and comments other code reads (Knockout, ESI,
 *    noindex/googleoff markers…) are kept;
 *  - only plain tabs, spaces and line breaks count as whitespace (never a
 *    byte inside a UTF-8 character or a non-breaking space);
 *  - any failure returns the page unchanged.
 *
 * Paused by Safe Mode. Cache-safe: the minified HTML is what gets cached.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Html;

use Optimazz\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

class HtmlModule extends AbstractModule {

	public function id() {
		return 'html';
	}

	public function name() {
		return __( 'HTML', 'optimazz' );
	}

	/**
	 * @return void
	 */
	public function register() {
		if ( is_admin() || is_user_logged_in() ) {
			return;
		}
		// Priority 0 like the CDN module: output buffers run in reverse start
		// order, so this runs after the CSS/JS/Media/Fonts modules have
		// finished with the page.
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 0 );
	}

	/**
	 * @return void
	 */
	public function start_buffer() {
		if ( is_feed() || is_embed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || $this->settings->safe_mode() ) {
			return;
		}
		ob_start( array( $this, 'process' ) );
	}

	/**
	 * Output-buffer callback.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function process( $html ) {
		return self::minify( (string) $html, (bool) $this->option( 'remove_comments', true ) );
	}

	/**
	 * Minify an HTML document.
	 *
	 * @param string $html            HTML.
	 * @param bool   $remove_comments Remove ordinary HTML comments.
	 * @return string
	 */
	public static function minify( $html, $remove_comments = true ) {
		// Only full HTML pages — never XML, JSON or fragments.
		if ( '' === $html || false === stripos( $html, '<html' ) || 0 === strpos( ltrim( $html ), '<?xml' ) ) {
			return $html;
		}

		// 1. Set aside everything that must stay byte-for-byte.
		$kept = array();
		$keep = function ( $m ) use ( &$kept ) {
			$kept[] = $m[0];
			return "\x1AOZ" . ( count( $kept ) - 1 ) . "\x1A";
		};
		$out = preg_replace_callback( '#<(pre|textarea|script|style|code)\b[^>]*>.*?</\1\s*>#is', $keep, $html );
		if ( null !== $out ) {
			$out = preg_replace_callback( '#<!--\[if\b.*?<!\[endif\]-->#is', $keep, $out );
		}

		// 2. Comments.
		if ( null !== $out && $remove_comments ) {
			/**
			 * HTML comments to keep, matched at the start of the comment text.
			 *
			 * @param string[] $prefixes Comment prefixes.
			 */
			$prefixes = (array) apply_filters( 'optimazz_html_keep_comments', array( '[if', '<![endif', 'ko ', '/ko', 'esi', 'noindex', '/noindex', 'googleoff', 'googleon', 'noptimize', '/noptimize' ) );
			$out      = preg_replace_callback(
				'#<!--(.*?)-->#s',
				function ( $m ) use ( $prefixes ) {
					$text = ltrim( $m[1] );
					foreach ( $prefixes as $prefix ) {
						if ( '' !== $prefix && 0 === stripos( $text, $prefix ) ) {
							return $m[0];
						}
					}
					return '';
				},
				$out
			);
		}

		// 3. Whitespace: a run of spaces, tabs and line breaks becomes one line
		// break if it had one, otherwise one space. Same saving, but code that
		// relies on line breaks keeps working — e.g. a multi-line onclick="…"
		// handler that uses JavaScript's automatic semicolons.
		if ( null !== $out ) {
			$out = preg_replace( '/[ \t\f]*[\r\n][ \t\r\n\f]*/', "\n", $out );
		}
		if ( null !== $out ) {
			$out = preg_replace( '/[ \t\f]+/', ' ', $out );
		}
		if ( null === $out ) {
			return $html; // A regex hit its limits on a huge page — leave it alone.
		}

		// 4. Put the untouched parts back. A kept conditional comment can itself
		// contain a kept <script>, so repeat until nothing is left to restore.
		$restore = function ( $m ) use ( $kept ) {
			return isset( $kept[ (int) $m[1] ] ) ? $kept[ (int) $m[1] ] : '';
		};
		for ( $i = 0; $i < 3 && null !== $out && false !== strpos( $out, "\x1AOZ" ); $i++ ) {
			$out = preg_replace_callback( '/\x1AOZ(\d+)\x1A/', $restore, $out );
		}

		return ( null === $out || '' === trim( $out ) || false !== strpos( $out, "\x1AOZ" ) ) ? $html : trim( $out );
	}
}
