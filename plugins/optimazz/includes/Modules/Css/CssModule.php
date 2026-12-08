<?php
/**
 * CSS optimization module (Phase 3): minify, combine, and async/critical CSS.
 *
 * Operates on the rendered HTML:
 *  - collect same-origin <link rel="stylesheet"> tags (honoring exclusions),
 *  - minify each file; optionally combine same-media files into one cached file
 *    (with relative url() rewritten to absolute so paths still resolve),
 *  - optionally load the result asynchronously (preload+onload swap) and inline
 *    critical CSS supplied via the `optimazz_critical_css` filter.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Css;

use Optimazz\Core\AbstractModule;
use Optimazz\Core\Compat;
use Optimazz\Core\Paths;

defined( 'ABSPATH' ) || exit;

class CssModule extends AbstractModule {

	/**
	 * Generated CSS lives under the uploads directory, NOT wp-content/cache/.
	 *
	 * These files are referenced by name in the page HTML, so they must be
	 * served reliably and never wiped out from under a cached page. The
	 * wp-content/cache/ directory fails both tests on many hosts: it is the
	 * conventional "safe to delete" location that servers (LiteSpeed), hosts and
	 * cleanup tools purge on their own, and some servers/WAFs don't serve static
	 * files from it at all (returning 404 — which renders every page unstyled).
	 * The uploads directory is always publicly served and is persistent, so the
	 * generated stylesheets behave like any other asset (the same place page
	 * builders write their generated CSS).
	 *
	 * @return string Filesystem path (with trailing slash).
	 */
	private function cache_dir() {
		$dirs = self::upload_dirs();
		return $dirs['basedir'] . 'optimazz/css/';
	}

	/**
	 * Public URL base for generated CSS (matches cache_dir()).
	 *
	 * @return string URL (with trailing slash).
	 */
	private function cache_url() {
		$dirs = self::upload_dirs();
		return $dirs['baseurl'] . 'optimazz/css/';
	}

	/**
	 * Resolve (and memoize) the uploads base dir + URL. The URL is forced to the
	 * request scheme so an https page never references an http stylesheet.
	 *
	 * @return array{basedir:string,baseurl:string}
	 */
	private static function upload_dirs() {
		static $cache = null;
		if ( null === $cache ) {
			$u       = wp_upload_dir( null, false );
			$basedir = isset( $u['basedir'] ) ? trailingslashit( $u['basedir'] ) : trailingslashit( WP_CONTENT_DIR . '/uploads' );
			$baseurl = isset( $u['baseurl'] ) ? trailingslashit( $u['baseurl'] ) : trailingslashit( content_url( '/uploads' ) );
			if ( function_exists( 'set_url_scheme' ) ) {
				$baseurl = set_url_scheme( $baseurl );
			}
			$cache = array(
				'basedir' => $basedir,
				'baseurl' => $baseurl,
			);
		}
		return $cache;
	}

	public function id() {
		return 'css';
	}

	public function name() {
		return __( 'CSS Optimization', 'optimazz' );
	}

	/**
	 * @return void
	 */
	public function register() {
		if ( is_admin() || is_user_logged_in() ) {
			return;
		}
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 1 );
		// Dequeue known-unused stylesheets late, after everything is enqueued.
		add_action( 'wp_enqueue_scripts', array( $this, 'dequeue_unused' ), 100 );
	}

	/**
	 * Remove whole stylesheets that are commonly unused, when the matching
	 * opt-in toggle is on. Targeted and reversible — never a heuristic strip of
	 * individual rules (that breaks page builders). Each set is filterable.
	 *
	 * @return void
	 */
	public function dequeue_unused() {
		if ( ! $this->option( 'enabled', false ) ) {
			return;
		}

		// Block-editor / global styles — useless on classic or page-builder
		// front ends. Off by default; only enable if you don't render blocks.
		if ( ! $this->settings->safe_mode() && $this->option( 'remove_block_css', false ) ) {
			$handles = apply_filters(
				'optimazz_dequeue_block_css',
				array( 'wp-block-library', 'wp-block-library-theme', 'wc-blocks-style', 'classic-theme-styles', 'global-styles', 'global-styles-css-custom-properties' )
			);
			foreach ( (array) $handles as $handle ) {
				wp_dequeue_style( $handle );
			}
		}

		// Plugin stylesheets that only belong on that plugin's own pages
		// (shop / checkout / download archives …). Each scope is gated by its
		// own opt-in toggle, skipped when the plugin isn't active, and skipped
		// on the plugin's own pages so its CSS stays where it is needed.
		// Filterable so any e-commerce / form plugin can be added without
		// touching core.
		$scopes = apply_filters( 'optimazz_plugin_css_scopes', $this->plugin_css_scopes() );
		foreach ( (array) $scopes as $scope ) {
			$toggle  = isset( $scope['toggle'] ) ? $scope['toggle'] : '';
			$active  = isset( $scope['active'] ) ? $scope['active'] : null;
			$keep_on = isset( $scope['keep_on'] ) ? $scope['keep_on'] : null;
			$handles = isset( $scope['handles'] ) ? (array) $scope['handles'] : array();

			if ( '' === $toggle || ! $this->option( $toggle, false ) ) {
				continue; // Scope not enabled by the user.
			}
			if ( is_callable( $active ) && ! call_user_func( $active ) ) {
				continue; // The plugin isn't active — nothing to remove.
			}
			if ( is_callable( $keep_on ) && call_user_func( $keep_on ) ) {
				continue; // We're on one of the plugin's own pages — keep its CSS.
			}
			foreach ( $handles as $handle ) {
				wp_dequeue_style( $handle );
			}
		}
	}

	/**
	 * Built-in "plugin CSS scopes": stylesheet handles that should only load on
	 * the pages belonging to a given plugin. Each entry is:
	 *   toggle  => settings key that turns the scope on,
	 *   active  => callable returning whether the plugin is active,
	 *   keep_on => callable returning true on the plugin's own pages (CSS kept),
	 *   handles => style handles to dequeue everywhere else.
	 *
	 * Extend via the `optimazz_plugin_css_scopes` filter to cover more plugins.
	 *
	 * @return array
	 */
	private function plugin_css_scopes() {
		return array(
			// WooCommerce — keep on shop / product / cart / checkout / account.
			'woocommerce' => array(
				'toggle'  => 'remove_woo_css',
				'active'  => static function () {
					return class_exists( 'WooCommerce' );
				},
				'keep_on' => static function () {
					return ( function_exists( 'is_woocommerce' ) && is_woocommerce() )
						|| ( function_exists( 'is_cart' ) && is_cart() )
						|| ( function_exists( 'is_checkout' ) && is_checkout() )
						|| ( function_exists( 'is_account_page' ) && is_account_page() )
						|| ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() );
				},
				'handles' => apply_filters(
					'optimazz_dequeue_woo_css',
					array( 'woocommerce-general', 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-inline', 'wc-blocks-style', 'wc-blocks-vendors-style', 'wc-blocks-packages-style' )
				),
			),
			// Easy Digital Downloads — keep on checkout / success / history /
			// download archives and single downloads.
			'edd' => array(
				'toggle'  => 'remove_edd_css',
				'active'  => static function () {
					return function_exists( 'EDD' ) || class_exists( 'Easy_Digital_Downloads' );
				},
				'keep_on' => static function () {
					foreach ( array( 'edd_is_checkout', 'edd_is_success_page', 'edd_is_purchase_history_page', 'edd_is_failed_transaction_page' ) as $fn ) {
						if ( function_exists( $fn ) && call_user_func( $fn ) ) {
							return true;
						}
					}
					return ( function_exists( 'is_post_type_archive' ) && is_post_type_archive( 'download' ) )
						|| ( function_exists( 'is_singular' ) && is_singular( 'download' ) )
						|| ( function_exists( 'is_tax' ) && is_tax( array( 'download_category', 'download_tag' ) ) );
				},
				'handles' => apply_filters(
					'optimazz_dequeue_edd_css',
					array( 'edd-styles' )
				),
			),
		);
	}

	/**
	 * Built-in CSS exclusions applied on top of the user's list.
	 *
	 * Page builders write per-page / global CSS to their own generated files and
	 * rewrite them whenever content is edited (Elementor's Theme Builder header
	 * and footer, Divi's et-cache, Bricks, Beaver, Oxygen …). Minifying or
	 * combining those is the classic source of "the layout breaks when I enable
	 * CSS optimization" reports, so they are left byte-for-byte untouched by
	 * default. The needles come from the central compatibility registry and are
	 * matched against the whole <link> tag, chosen to hit only the *generated*
	 * output, never a builder's static library CSS (e.g. "/elementor/css/" is
	 * uploads/elementor/css/*.css, NOT the plugin's /elementor/assets/css/).
	 *
	 * Filterable via `optimazz_css_default_exclusions` (add a needle, or return
	 * an empty array to opt back in) and, upstream, `optimazz_compat_profiles`.
	 *
	 * @return array
	 */
	private function default_exclusions() {
		return array_values(
			array_filter(
				array_map(
					'strval',
					(array) apply_filters(
						'optimazz_css_default_exclusions',
						Compat::css_exclusions()
					)
				)
			)
		);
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
	 * Transform stylesheet links in the final HTML.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function process( $html ) {
		if ( ! $html || false === stripos( $html, '<link' ) || false === stripos( $html, '</head>' ) ) {
			return $html;
		}

		// Leave WooCommerce cart / checkout / account pages untouched — async or
		// combined CSS can break the layout of these dynamic pages.
		if ( class_exists( 'WooCommerce' )
			&& ( ( function_exists( 'is_cart' ) && is_cart() )
				|| ( function_exists( 'is_checkout' ) && is_checkout() )
				|| ( function_exists( 'is_account_page' ) && is_account_page() ) ) ) {
			return $html;
		}

		$minify  = (bool) $this->option( 'minify', true );
		$combine = (bool) $this->option( 'combine', false );
		$async   = (bool) $this->option( 'async_load', false );
		// Safe Mode pauses the risky CSS transforms (combine + async) but keeps
		// the low-risk minify, so the site still gets some benefit while a
		// layout/builder issue is being diagnosed.
		if ( $this->settings->safe_mode() ) {
			$combine = false;
			$async   = false;
		}
		if ( ! $minify && ! $combine && ! $async ) {
			return $html;
		}

		$exclude = array_filter( array_map( 'strval', (array) $this->option( 'exclusions', array() ) ) );
		// Merge built-in safety exclusions (page-builder generated CSS that the
		// builder rewrites behind our back) so they are protected out of the box.
		$exclude = array_merge( $this->default_exclusions(), $exclude );

		// WordPress interleaves inline <style> blocks with stylesheets, and
		// themes/page-builders deliberately load a later stylesheet to override
		// an earlier one. Reordering any of that inverts the cascade and breaks
		// layouts (mega-menus, builder sections). So:
		//
		//  - Not combining: rewrite every stylesheet IN PLACE — same position,
		//    only the href swapped, so the cascade is byte-for-byte equivalent.
		//  - Combining: merge only *contiguous* runs of same-media stylesheets.
		//    An inline <style>, an external/excluded stylesheet, or a change of
		//    media attribute ends the current run and is left where it is, so
		//    document order — and therefore the cascade — is preserved exactly.

		// Critical (above-the-fold) CSS to inline when async loading is on, so
		// async CSS does not render the page unstyled (FOUC). Injected once.
		$head_extra = '';
		if ( $async ) {
			/**
			 * Supply critical (above-the-fold) CSS to inline. Defaults to the CSS
			 * pasted in the settings; a premium generator can hook here to supply
			 * it automatically.
			 *
			 * @param string $critical Critical CSS.
			 */
			$critical = (string) apply_filters( 'optimazz_critical_css', (string) $this->option( 'critical_css', '' ) );
			// Defence in depth: never let it break out of the <style> wrapper.
			$critical = self::style_safe( $critical );
			if ( '' !== trim( $critical ) ) {
				$head_extra = '<style id="optimazz-critical">' . $critical . '</style>';
			}
		}

		// Flash guard. Many themes hide accessibility "skip links" / screen-reader
		// text off-screen with a transform PLUS a CSS transition (revealed on
		// :focus). When CSS optimization shifts load timing, the browser can paint
		// them for a frame and the transition then animates them into view — a
		// visible flash in the header on load. These elements must never animate,
		// so suppress transitions/animations on the common hidden-a11y classes.
		// Reveal-on-focus still works (it jumps instantly). Filterable; '' disables.
		$guard = apply_filters(
			'optimazz_skiplink_guard_css',
			'.skip-link,.screen-reader-text,.sr-only,[class*="skip-link"],[class*="skip_link"]{transition:none!important;animation:none!important}'
		);
		if ( is_string( $guard ) && '' !== trim( $guard ) ) {
			// Defence in depth: never let a filtered value break out of <style>.
			$guard       = self::style_safe( $guard );
			$head_extra .= '<style id="optimazz-a11y-guard">' . $guard . '</style>';
		}

		if ( ! $combine ) {
			// In-place rewrite — position, and therefore cascade, is preserved.
			$out = preg_replace_callback(
				'#<link\b([^>]*)>#i',
				function ( $m ) use ( $exclude, $minify, $async ) {
					$attrs = $m[1];
					if ( ! preg_match( '#rel\s*=\s*["\']stylesheet["\']#i', $attrs ) ) {
						return $m[0];
					}
					$href = $this->attr( $attrs, 'href' );
					if ( '' === $href ) {
						return $m[0];
					}
					foreach ( $exclude as $needle ) {
						if ( '' !== $needle && false !== stripos( $m[0], $needle ) ) {
							return $m[0];
						}
					}
					$path = $this->url_to_path( $href );
					if ( ! $path || ! is_readable( $path ) ) {
						return $m[0]; // external or unreadable — leave untouched.
					}
					$media = $this->attr( $attrs, 'media' );
					$media = ( '' === $media || 'screen' === $media ) ? 'all' : $media;
					$url   = $minify ? $this->build_single(
						array(
							'href' => $href,
							'path' => $path,
						)
					) : $href;
					return $this->link_tag( $url, $media, $async );
				},
				$html
			);
			if ( null === $out ) {
				return $html; // PCRE limit — fail open.
			}
			$html = $out;
		} else {
			// Order-preserving combine: merge only contiguous same-media sheets.
			$runs      = array(); // run index => list of ['href'=>,'path'=>].
			$run_media = array(); // run index => media value.
			$cur       = null;    // currently open run index, or null.
			$next      = 0;       // next run index to allocate.
			$out       = preg_replace_callback(
				'#<style\b[^>]*>.*?</style>|<link\b([^>]*)>#is',
				function ( $m ) use ( &$runs, &$run_media, &$cur, &$next, $exclude ) {
					// An inline <style> ends the current run (preserves cascade).
					if ( 0 === stripos( $m[0], '<style' ) ) {
						$cur = null;
						return $m[0];
					}
					$attrs = isset( $m[1] ) ? $m[1] : '';
					// Any non-combinable link also ends the run and stays put.
					if ( ! preg_match( '#rel\s*=\s*["\']stylesheet["\']#i', $attrs ) ) {
						$cur = null;
						return $m[0];
					}
					$href = $this->attr( $attrs, 'href' );
					if ( '' === $href ) {
						$cur = null;
						return $m[0];
					}
					foreach ( $exclude as $needle ) {
						if ( '' !== $needle && false !== stripos( $m[0], $needle ) ) {
							$cur = null;
							return $m[0];
						}
					}
					$path = $this->url_to_path( $href );
					if ( ! $path || ! is_readable( $path ) ) {
						$cur = null;
						return $m[0]; // external or unreadable — leave untouched.
					}
					$media = $this->attr( $attrs, 'media' );
					$media = ( '' === $media || 'screen' === $media ) ? 'all' : $media;
					$sheet = array(
						'href' => $href,
						'path' => $path,
					);
					// Start a new run when none is open or the media changed;
					// otherwise extend the current run in place.
					if ( null === $cur || $run_media[ $cur ] !== $media ) {
						$cur               = $next++;
						$runs[ $cur ]      = array( $sheet );
						$run_media[ $cur ] = $media;
						return '<!--optimazz-css-run-' . $cur . '-->';
					}
					$runs[ $cur ][] = $sheet;
					return ''; // merged into this run's placeholder above.
				},
				$html
			);
			if ( null === $out ) {
				return $html; // PCRE limit — fail open.
			}
			$html = $out;

			// Replace each run's placeholder with its combined <link>, in place.
			foreach ( $runs as $i => $sheets ) {
				$media = $run_media[ $i ];
				$url   = $this->build_combined( $sheets, $media, $minify );
				if ( $url ) {
					$tag = $this->link_tag( $url, $media, $async );
				} else {
					// Never drop stylesheets: fall back to the originals, in order.
					$tag = '';
					foreach ( $sheets as $sheet ) {
						$tag .= $this->link_tag( $sheet['href'], $media, $async );
					}
				}
				$html = str_replace( '<!--optimazz-css-run-' . $i . '-->', $tag, $html );
			}
		}

		// Inline any critical CSS just before </head>.
		if ( '' !== $head_extra ) {
			$pos = stripos( $html, '</head>' );
			if ( false !== $pos ) {
				$html = substr( $html, 0, $pos ) . $head_extra . substr( $html, $pos );
			}
		}

		return $html;
	}

	/**
	 * Build (or reuse) a combined+minified file for a media group.
	 *
	 * @param array  $sheets List of ['href'=>,'path'=>].
	 * @param string $media  Media value.
	 * @param bool   $minify Whether to minify.
	 * @return string URL of the combined file, or '' on failure.
	 */
	private function build_combined( $sheets, $media, $minify ) {
		$key = $this->group_key( $sheets, $media . ( $minify ? '-min2' : '' ) );
		$url = $this->cached_url_if_exists( $key );
		if ( $url ) {
			return $url;
		}

		$out = '';
		foreach ( $sheets as $sheet ) {
			$css  = (string) @file_get_contents( $sheet['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			$css  = $this->rewrite_urls( $css, $sheet['href'] );
			$css  = $minify ? $this->minify( $css ) : $css;
			$out .= $css . "\n";
		}
		return $this->write_cache( $key, $out );
	}

	/**
	 * Build (or reuse) a single minified file for one stylesheet.
	 *
	 * @param array $sheet ['href'=>,'path'=>].
	 * @return string URL of the minified file, or the original href on failure.
	 */
	private function build_single( $sheet ) {
		$key = $this->group_key( array( $sheet ), 'single-min2' );
		$url = $this->cached_url_if_exists( $key );
		if ( $url ) {
			return $url;
		}
		$css = (string) @file_get_contents( $sheet['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
		$css = $this->minify( $this->rewrite_urls( $css, $sheet['href'] ) );
		$out = $this->write_cache( $key, $css );
		return $out ? $out : $sheet['href'];
	}

	/**
	 * Render a stylesheet <link>, async (preload+onload swap) or normal.
	 *
	 * @param string $url   Stylesheet URL.
	 * @param string $media Media value.
	 * @param bool   $async Whether to load asynchronously.
	 * @return string
	 */
	private function link_tag( $url, $media, $async ) {
		// These are rewritten output-buffer <link> strings, not asset enqueues.
		// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet
		$media_attr = ' media="' . esc_attr( $media ) . '"';
		if ( $async ) {
			return '<link rel="preload" as="style" href="' . esc_url( $url ) . '"' . $media_attr
				. ' onload="this.onload=null;this.rel=\'stylesheet\'">'
				. '<noscript><link rel="stylesheet" href="' . esc_url( $url ) . '"' . $media_attr . '></noscript>';
		}
		return '<link rel="stylesheet" href="' . esc_url( $url ) . '"' . $media_attr . '>';
		// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet
	}

	/* --------------------------------------------------------------------- */

	/**
	 * Stable cache key for a group (changes when any source file changes).
	 *
	 * @param array  $sheets List of ['href'=>,'path'=>].
	 * @param string $salt   Extra salt (media/flags).
	 * @return string
	 */
	private function group_key( $sheets, $salt ) {
		$parts = array( $salt );
		foreach ( $sheets as $sheet ) {
			$parts[] = $sheet['path'] . '|' . (int) @filemtime( $sheet['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		return substr( md5( implode( '||', $parts ) ), 0, 16 );
	}

	/**
	 * Return the public URL for a cache key if the file already exists.
	 *
	 * @param string $key Cache key.
	 * @return string
	 */
	private function cached_url_if_exists( $key ) {
		return is_readable( $this->cache_dir() . $key . '.css' ) ? $this->cache_url() . $key . '.css' : '';
	}

	/**
	 * Write generated CSS to the cache dir and return its URL.
	 *
	 * @param string $key Cache key.
	 * @param string $css CSS contents.
	 * @return string URL, or '' on failure.
	 */
	private function write_cache( $key, $css ) {
		$dir = $this->cache_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			// Prevent directory listing of the generated-CSS folder in uploads.
			if ( is_dir( $dir ) && ! file_exists( $dir . 'index.html' ) ) {
				@file_put_contents( $dir . 'index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			}
		}
		$file = $dir . $key . '.css';
		$tmp  = $file . '.tmp';
		if ( false === @file_put_contents( $tmp, $css, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
			return '';
		}
		if ( ! @rename( $tmp, $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions.rename_rename -- atomic cache-file write.
			wp_delete_file( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return '';
		}
		return $this->cache_url() . $key . '.css';
	}

	/**
	 * Rewrite relative url() references to absolute, based on the source URL.
	 *
	 * @param string $css      CSS source.
	 * @param string $base_url URL of the original stylesheet.
	 * @return string
	 */
	private function rewrite_urls( $css, $base_url ) {
		$base = trailingslashit( dirname( strtok( $base_url, '?' ) ) );
		return preg_replace_callback(
			'#url\(\s*([\'"]?)([^\'")]+)\1\s*\)#i',
			function ( $m ) use ( $base ) {
				$u = trim( $m[2] );
				if ( '' === $u || preg_match( '#^(https?:)?//#i', $u ) || 0 === strpos( $u, 'data:' ) || 0 === strpos( $u, '/' ) || 0 === strpos( $u, '#' ) ) {
					return $m[0];
				}
				return 'url(' . $base . $u . ')';
			},
			$css
		);
	}

	/**
	 * Lightweight CSS minifier.
	 *
	 * @param string $css CSS.
	 * @return string
	 */
	private function minify( $css ) {
		// 1+2. One left-to-right pass over comments, quoted strings and url()
		//    bodies, so whichever starts first wins: a quote inside a comment
		//    (e.g. "don't") is not mistaken for a string, and a comment marker
		//    inside content:"/* x */" is not stripped. Strings and url() are
		//    protected from the spacing rules; comments (except /*! … */) go.
		$store = array();
		$out   = preg_replace_callback(
			'#/\*.*?(?:\*/|$)|"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|url\(\s*[^)]*\)#is',
			function ( $m ) use ( &$store ) {
				if ( 0 === strpos( $m[0], '/*' ) && 0 !== strpos( $m[0], '/*!' ) ) {
					return '';
				}
				$token           = "\0OZ" . count( $store ) . "\0";
				$store[ $token ] = $m[0];
				return $token;
			},
			$css
		);
		if ( null === $out ) {
			return $css; // PCRE limit — serve the original, unminified.
		}
		$css = $out;

		// 3. Collapse whitespace and tighten punctuation (now string-safe).
		//    NOTE: " :" is deliberately NOT collapsed. In a selector the space
		//    is a descendant combinator, so ".card :is(h1,h2)" would silently
		//    become ".card:is(h1,h2)" and style the wrong elements.
		$css = preg_replace( '#\s+#', ' ', $css );
		$css = str_replace(
			array( ' {', '{ ', ' }', '} ', ' ;', '; ', ': ', ' ,', ', ', ';}' ),
			array( '{', '{', '}', '}', ';', ';', ':', ',', ',', '}' ),
			$css
		);
		$css = trim( $css, " \t\n\r" ); // Not \0 — it delimits protected tokens.

		// 4. Restore protected tokens.
		if ( $store ) {
			$css = strtr( $css, $store );
		}
		return $css;
	}

	/**
	 * Map a same-origin URL to its local filesystem path (or '' if external).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function url_to_path( $url ) {
		return Paths::url_to_path( $url );
	}

	/**
	 * Strip anything that could close the <style> wrapper or open a script,
	 * repeating until nothing changes so nested input can't rebuild a tag.
	 *
	 * @param string $css CSS.
	 * @return string
	 */
	private static function style_safe( $css ) {
		do {
			$before = $css;
			$css    = str_ireplace( array( '</style', '<script', '</script' ), '', $css );
		} while ( $css !== $before );
		return $css;
	}

	/**
	 * Get an attribute value from an attribute string.
	 *
	 * @param string $attrs Attribute string.
	 * @param string $name  Attribute name.
	 * @return string
	 */
	private function attr( $attrs, $name ) {
		if ( preg_match( '#\s' . preg_quote( $name, '#' ) . '\s*=\s*("([^"]*)"|\'([^\']*)\')#i', $attrs, $m ) ) {
			return isset( $m[3] ) && '' !== $m[3] ? $m[3] : $m[2];
		}
		return '';
	}
}
