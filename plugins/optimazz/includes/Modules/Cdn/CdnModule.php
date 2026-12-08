<?php
/**
 * CDN module — rewrite local static asset URLs to a CDN hostname (CNAME).
 *
 * Rewrites same-origin CSS/JS/image/font URLs in the rendered HTML to the
 * configured CDN URL, honoring an exclusion list. Cache-safe (the rewritten
 * HTML is what gets cached).
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Cdn;

use Optimazz\Core\AbstractModule;

defined( 'ABSPATH' ) || exit;

class CdnModule extends AbstractModule {

	public function id() {
		return 'cdn';
	}

	public function name() {
		return __( 'CDN', 'optimazz' );
	}

	/**
	 * @return void
	 */
	public function register() {
		if ( is_admin() || is_user_logged_in() ) {
			return;
		}
		if ( '' === trim( (string) $this->option( 'url', '' ) ) ) {
			return;
		}
		// Priority 0 — BEFORE every other module's buffer (priority 1). Output
		// buffers run in reverse start order, so starting first makes the CDN
		// rewrite run LAST, on the finished HTML. If it ran first, the CSS, Media
		// and Fonts modules would see CDN URLs they cannot map back to local files
		// and silently skip minify/combine, WebP and dimension work.
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 0 );
	}

	/**
	 * @return void
	 */
	public function start_buffer() {
		if ( is_feed() || is_embed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		ob_start( array( $this, 'process' ) );
	}

	/**
	 * Rewrite asset URLs to the CDN host.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function process( $html ) {
		// Reject any CDN value containing a quote — defends against attribute
		// breakout regardless of the output context below.
		$raw = str_replace( array( '"', "'", '<', '>' ), '', (string) $this->option( 'url', '' ) );
		$cdn = untrailingslashit( esc_url_raw( $raw ) );
		if ( ! $cdn || ! $html ) {
			return $html;
		}

		$site = untrailingslashit( site_url() );
		$host = wp_parse_url( $site, PHP_URL_HOST );
		if ( ! $host ) {
			return $html;
		}

		$exts    = 'css|js|jpe?g|png|gif|webp|avif|svg|woff2?|ttf|otf|eot|ico|mp4|webm';
		$exclude = array_filter( array_map( 'strval', (array) $this->option( 'exclusions', array() ) ) );

		// Match same-host static-asset URLs. The leading delimiter set includes
		// comma and whitespace so EVERY URL in a srcset (not just the first) is
		// rewritten, in addition to quote/paren-delimited src/href/url() URLs.
		$pattern = '#(["\'(,\s])((?:https?:)?//' . preg_quote( $host, '#' ) . '|' . preg_quote( $site, '#' ) . ')(/[^"\')\s]+?\.(?:' . $exts . ')(?:\?[^"\')\s]*)?)#i';

		$out = preg_replace_callback(
			$pattern,
			function ( $m ) use ( $cdn, $exclude ) {
				$path = $m[3];
				foreach ( $exclude as $needle ) {
					if ( '' !== $needle && false !== stripos( $path, $needle ) ) {
						return $m[0];
					}
				}
				// esc_url() (display context) encodes quotes/entities so the
				// rewritten URL cannot break out of an HTML attribute.
				return $m[1] . esc_url( $cdn . $path );
			},
			$html
		);

		// Fail open — a PCRE bail-out returns null, which would blank the page.
		return null === $out ? $html : $out;
	}
}
