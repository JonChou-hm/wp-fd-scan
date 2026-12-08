<?php
/**
 * Font optimization module.
 *
 * Operates on the rendered HTML:
 *  - add `display=swap` to Google Fonts stylesheet links (text stays visible
 *    while fonts load),
 *  - add preconnect hints for Google Fonts hosts when they are used,
 *  - preload specific font files listed in settings (eliminates a round-trip
 *    for above-the-fold fonts).
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Fonts;

use Optimazz\Core\AbstractModule;
use Optimazz\Core\Paths;

defined( 'ABSPATH' ) || exit;

class FontsModule extends AbstractModule {

	/**
	 * Whether parse_css2() repaired an invalid (CSS1-style) family request on
	 * the current page, so the rebuilt URL must be output even when nothing
	 * else changes.
	 *
	 * @var bool
	 */
	private static $repaired = false;

	public function id() {
		return 'fonts';
	}

	public function name() {
		return __( 'Fonts', 'optimazz' );
	}

	/**
	 * @return void
	 */
	public function register() {
		if ( is_admin() || is_user_logged_in() ) {
			return;
		}
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 1 );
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
	 * Transform font-related markup in the final HTML.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function process( $html ) {
		if ( ! $html || false === stripos( $html, '</head>' ) ) {
			return $html;
		}

		$display  = $this->display_mode();
		$preloads = array_filter( array_map( 'esc_url_raw', (array) $this->option( 'preload', array() ) ) );

		$uses_google = false !== stripos( $html, 'fonts.googleapis.com' );

		// Merge every Google Fonts stylesheet into ONE request and drop the font
		// weights the page never uses (page builders like Elementor request every
		// weight 100–900 plus italics for each family — often 150KB+ of font CSS
		// and a render-blocking request per family).
		if ( $uses_google && $this->option( 'combine_google', true ) ) {
			$html = $this->optimize_google_fonts( $html, $display );
		}

		// Force the chosen font-display on Google Fonts stylesheet URLs. We
		// OVERRIDE any existing display= so that 'optional' (which eliminates the
		// fallback→web-font reflow that causes CLS) actually takes effect even
		// when the theme hard-coded display=swap.
		if ( '' !== $display && $uses_google ) {
			$out = preg_replace_callback(
				'#(<link\b[^>]*href=["\'])(https?://fonts\.googleapis\.com/[^"\']+)(["\'][^>]*>)#i',
				function ( $m ) use ( $display ) {
					$url = $m[2];
					if ( false !== stripos( $url, 'display=' ) ) {
						$url = preg_replace( '/([?&])display=[^&]*/i', '$1display=' . $display, $url );
					} else {
						$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'display=' . $display;
					}
					return $m[1] . $url . $m[3];
				},
				$html
			);
			// Fail open — a PCRE bail-out returns null and would blank the page.
			if ( null !== $out ) {
				$html = $out;
			}
		}

		$head = '';

		// Preconnect to Google Fonts hosts (one-time hints).
		if ( $uses_google && false === stripos( $html, 'rel="preconnect" href="https://fonts.gstatic.com' ) ) {
			$head .= '<link rel="preconnect" href="https://fonts.googleapis.com">';
			$head .= '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
		}

		// Preload listed font files.
		foreach ( $preloads as $url ) {
			$type = $this->font_type( $url );
			$head .= '<link rel="preload" as="font" href="' . esc_url( $url ) . '"'
				. ( $type ? ' type="' . esc_attr( $type ) . '"' : '' )
				. ' crossorigin>';
		}

		if ( '' === $head ) {
			return $html;
		}

		$pos = stripos( $html, '</head>' );
		return substr( $html, 0, $pos ) . $head . substr( $html, $pos );
	}

	/**
	 * Resolve the font-display value to apply. Prefers the new `font_display`
	 * mode; falls back to the legacy `display_swap` boolean for older saves.
	 * Returns '' when no display change should be made.
	 *
	 * @return string
	 */
	private function display_mode() {
		$mode  = sanitize_key( (string) $this->option( 'font_display', '' ) );
		$valid = array( 'swap', 'optional', 'block', 'auto', 'fallback' );
		if ( in_array( $mode, $valid, true ) ) {
			return $mode;
		}
		// Legacy setting: swap when on, nothing when off.
		return $this->option( 'display_swap', true ) ? 'swap' : '';
	}

	/* --------------------------------------------------------------------- *
	 *  Google Fonts: combine + trim unused weights
	 * --------------------------------------------------------------------- */

	/**
	 * Replace all Google Fonts stylesheet <link>s with a single CSS2 API request
	 * containing only the families/weights actually needed. Anything we can't
	 * parse with certainty (e.g. `text=` subsetting) is left untouched, and the
	 * whole step fails open — the page is never left without its fonts.
	 *
	 * @param string $html    Page HTML.
	 * @param string $display font-display value to request ('' keeps original).
	 * @return string
	 */
	private function optimize_google_fonts( $html, $display ) {
		if ( ! preg_match_all( '#<link\b[^>]*>#i', $html, $all ) ) {
			return $html;
		}
		self::$repaired = false;

		$links    = array(); // Tags we will merge (in document order).
		$families = array(); // name => ['normal'=>[w=>1], 'italic'=>[w=>1], 'raw'=>string|null]
		$orig_display = '';

		foreach ( $all[0] as $tag ) {
			if ( ! preg_match( '#\brel\s*=\s*["\']?stylesheet\b#i', $tag ) ) {
				continue;
			}
			if ( ! preg_match( '#\bhref\s*=\s*(["\'])((?:https?:)?//fonts\.googleapis\.com/(css2?)\?[^"\']+)\1#i', $tag, $m ) ) {
				continue;
			}
			if ( preg_match( '#\bmedia\s*=\s*["\'](?!all\b|screen\b)[^"\']+#i', $tag ) ) {
				continue; // print-only etc. — leave alone.
			}
			$query  = (string) wp_parse_url( html_entity_decode( $m[2], ENT_QUOTES ), PHP_URL_QUERY ); // decode first: "&#038;" contains a "#" that would truncate the query.
			$was    = self::$repaired;
			$parsed = 'css2' === strtolower( $m[3] ) ? self::parse_css2( $query ) : self::parse_css1( $query );
			if ( null === $parsed ) {
				self::$repaired = $was; // This link is left as-is, so nothing was repaired.
				continue; // unsupported form — keep as-is.
			}
			if ( '' === $orig_display && preg_match( '/(?:^|&)display=([a-z]+)/i', $query, $d ) ) {
				$orig_display = strtolower( $d[1] );
			}
			foreach ( $parsed as $name => $spec ) {
				if ( ! isset( $families[ $name ] ) ) {
					$families[ $name ] = array( 'normal' => array(), 'italic' => array(), 'raw' => null );
				}
				if ( null !== $spec['raw'] ) {
					$families[ $name ]['raw'] = $spec['raw'];
				}
				$families[ $name ]['normal'] += $spec['normal'];
				$families[ $name ]['italic'] += $spec['italic'];
			}
			$links[] = $tag;
		}

		if ( empty( $links ) ) {
			return $html;
		}
		$trim = (bool) $this->option( 'trim_weights', true );
		$disp = '' !== $display ? $display : $orig_display;
		// Non-blocking load only with swap / fallback. Those swap the font in
		// anyway; 'optional' is chosen for zero layout shift, and loading its
		// stylesheet late would make a cached font swap in after first paint.
		$async = in_array( $disp, array( 'swap', 'fallback' ), true ) && $this->option( 'async_google', true );
		// One link, nothing to trim, nothing repaired and no async loading —
		// rebuilding the URL would gain nothing (and would drop its other
		// attributes and parameters).
		if ( 1 === count( $links ) && ! $trim && ! $async && ! self::$repaired ) {
			return $html;
		}

		$used = $trim ? $this->used_font_weights( $html ) : null;

		$params = array();
		foreach ( $families as $name => $spec ) {
			$params[] = 'family=' . str_replace( '%20', '+', rawurlencode( $name ) ) . self::css2_axis( $spec, $used );
		}
		if ( '' !== $disp ) {
			$params[] = 'display=' . $disp;
		}
		$url  = esc_url( 'https://fonts.googleapis.com/css2?' . implode( '&', $params ) );
		// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- rewriting existing output-buffer markup, not enqueueing.
		if ( $async ) {
			// With swap/fallback the text renders in a fallback font first
			// anyway, so the font stylesheet need not block the page: on
			// mobile it otherwise holds back the first paint by the full round
			// trip to Google. Preload it, apply it when loaded, and keep a
			// <noscript> copy for visitors without JavaScript.
			$new = '<link rel="preload" as="style" href="' . $url . '">'
				. '<link rel="stylesheet" id="optimazz-google-fonts" href="' . $url . '" media="print" onload="this.media=\'all\'">'
				. '<noscript><link rel="stylesheet" href="' . $url . '"></noscript>';
		} else {
			$new = '<link rel="stylesheet" id="optimazz-google-fonts" href="' . $url . '" media="all">';
		}
		// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet

		// Swap the first link for the merged one; remove the rest (each once).
		$first = true;
		foreach ( $links as $tag ) {
			$pos = strpos( $html, $tag );
			if ( false === $pos ) {
				continue;
			}
			$html  = substr_replace( $html, $first ? $new : '', $pos, strlen( $tag ) );
			$first = false;
		}
		return $html;
	}

	/**
	 * Parse a legacy CSS API query (`family=Inter:400,700i|Roboto&subset=…`).
	 *
	 * @param string $query URL query string.
	 * @return array|null Families, or null when the form is unsupported.
	 */
	private static function parse_css1( $query ) {
		$out = array();
		foreach ( explode( '&', $query ) as $pair ) {
			$kv  = explode( '=', $pair, 2 );
			$key = strtolower( $kv[0] );
			if ( 'text' === $key ) {
				return null; // subset-by-text requests must stay exact.
			}
			if ( 'family' !== $key || ! isset( $kv[1] ) ) {
				continue;
			}
			foreach ( explode( '|', urldecode( $kv[1] ) ) as $fam ) {
				$parts = explode( ':', $fam, 2 );
				$name  = trim( $parts[0] );
				if ( '' === $name ) {
					continue;
				}
				$out[ $name ] = self::parse_variants( isset( $parts[1] ) ? $parts[1] : '400' );
			}
		}
		return $out ? $out : null;
	}

	/**
	 * Parse a CSS1-style variant list ("400,700i,bold,italic") into a spec.
	 *
	 * @param string $list Comma-separated variants.
	 * @return array{normal:array,italic:array,raw:null}
	 */
	private static function parse_variants( $list ) {
		$spec = array( 'normal' => array(), 'italic' => array(), 'raw' => null );
		foreach ( explode( ',', $list ) as $v ) {
			$v = strtolower( trim( $v ) );
			if ( '' === $v ) {
				continue;
			}
			$v    = strtr( $v, array( 'regular' => '400', 'bold' => '700' ) );
			$ital = (bool) preg_match( '/(italic|i)$/', $v );
			$w    = (int) preg_replace( '/\D/', '', $v );
			$w    = $w ? $w : 400; // bare "italic".
			if ( $w < 100 || $w > 900 ) {
				continue;
			}
			$spec[ $ital ? 'italic' : 'normal' ][ $w ] = 1;
		}
		if ( empty( $spec['normal'] ) && empty( $spec['italic'] ) ) {
			$spec['normal'][400] = 1;
		}
		return $spec;
	}

	/**
	 * Parse a CSS2 API query (`family=Inter:ital,wght@0,400;1,700&family=…`).
	 *
	 * @param string $query URL query string.
	 * @return array|null Families, or null when the form is unsupported.
	 */
	private static function parse_css2( $query ) {
		$out = array();
		foreach ( explode( '&', $query ) as $pair ) {
			$kv  = explode( '=', $pair, 2 );
			$key = strtolower( $kv[0] );
			if ( 'text' === $key ) {
				return null;
			}
			if ( 'family' !== $key || ! isset( $kv[1] ) ) {
				continue;
			}
			$fam   = urldecode( $kv[1] );
			$parts = explode( ':', $fam, 2 );
			$name  = trim( $parts[0] );
			if ( '' === $name ) {
				continue;
			}
			$spec = array( 'normal' => array(), 'italic' => array(), 'raw' => null );
			if ( ! isset( $parts[1] ) ) {
				$spec['normal'][400] = 1;
			} elseif ( preg_match( '/^ital,wght@(.+)$/', $parts[1], $m ) && false === strpos( $m[1], '..' ) ) {
				foreach ( explode( ';', $m[1] ) as $t ) {
					$b = explode( ',', $t );
					if ( 2 === count( $b ) ) {
						$spec[ '1' === trim( $b[0] ) ? 'italic' : 'normal' ][ (int) $b[1] ] = 1;
					}
				}
			} elseif ( preg_match( '/^wght@(.+)$/', $parts[1], $m ) && false === strpos( $m[1], '..' ) ) {
				foreach ( explode( ';', $m[1] ) as $w ) {
					$spec['normal'][ (int) $w ] = 1;
				}
			} elseif ( preg_match( '/^(?:w?\d{3}i?|regular|bold|italic|bolditalic|\d{3}italic)(?:,(?:w?\d{3}i?|regular|bold|italic|bolditalic|\d{3}italic))*$/i', trim( $parts[1] ) ) ) {
				// Old CSS1-style weights ("400,700", or the "w400,700" some themes
				// print) sent to the CSS2 API. Google rejects these with HTTP 400, so
				// the font never loads while the broken stylesheet still blocks
				// rendering. Read them the CSS1 way so a valid request is built.
				$spec           = self::parse_variants( str_ireplace( 'w', '', $parts[1] ) );
				self::$repaired = true;
			} else {
				$spec['raw'] = $parts[1]; // variable ranges / other axes — keep verbatim.
			}
			unset( $spec['normal'][0], $spec['italic'][0] );
			$out[ $name ] = $spec;
		}
		return $out ? $out : null;
	}

	/**
	 * Build the CSS2 axis suffix for one family, trimmed to the used weights.
	 *
	 * @param array      $spec Family spec.
	 * @param array|null $used ['weights'=>[w=>1], 'italic'=>bool] or null (no trim).
	 * @return string e.g. ":ital,wght@0,400;0,700;1,400" or ":wght@400;700" or "".
	 */
	private static function css2_axis( array $spec, $used ) {
		if ( null !== $spec['raw'] ) {
			return ':' . $spec['raw'];
		}
		$normal = $spec['normal'];
		$italic = $spec['italic'];
		if ( is_array( $used ) ) {
			$n = array_intersect_key( $normal, $used['weights'] );
			$i = $used['italic'] ? array_intersect_key( $italic, $used['weights'] ) : array();
			// Never trim a family down to nothing — keep the original request.
			if ( ! empty( $n ) || ! empty( $i ) ) {
				$normal = $n;
				$italic = $i;
			}
		}
		ksort( $normal );
		ksort( $italic );
		if ( empty( $italic ) ) {
			if ( array( 400 ) === array_keys( $normal ) ) {
				return '';
			}
			return ':wght@' . implode( ';', array_keys( $normal ) );
		}
		$tuples = array();
		foreach ( array_keys( $normal ) as $w ) {
			$tuples[] = '0,' . $w;
		}
		foreach ( array_keys( $italic ) as $w ) {
			$tuples[] = '1,' . $w;
		}
		return ':ital,wght@' . implode( ';', $tuples );
	}

	/**
	 * Work out which font weights (and whether italics) the page can actually
	 * render, from the page's own markup/inline CSS plus its local stylesheets.
	 * Deliberately conservative: 400 and 700 are always kept (default text and
	 * <strong>/<b>/headings), and any weight mentioned anywhere is kept.
	 *
	 * @param string $html Page HTML.
	 * @return array ['weights'=>[w=>1], 'italic'=>bool]
	 */
	private function used_font_weights( $html ) {
		$weights = array( 400 => 1, 700 => 1 );
		$italic  = (bool) preg_match( '#<(em|cite|dfn|var|address)\b|<i>#i', $html );

		self::scan_weights( $html, $weights, $italic );

		// Local stylesheets: scanned once per set of files (cached until any of
		// them changes), so this adds nothing to normal page views.
		$files = array();
		if ( preg_match_all( '#<link\b[^>]*\brel\s*=\s*["\']?stylesheet[^>]*>#i', $html, $lm ) ) {
			foreach ( $lm[0] as $tag ) {
				if ( ! preg_match( '#\bhref\s*=\s*["\']([^"\']+)#i', $tag, $h ) ) {
					continue;
				}
				$path = Paths::url_to_path( html_entity_decode( $h[1], ENT_QUOTES ) );
				if ( $path && is_readable( $path ) && filesize( $path ) < 2097152 ) {
					$files[ $path ] = (int) filemtime( $path );
				}
				if ( count( $files ) >= 80 ) {
					break;
				}
			}
		}
		if ( $files ) {
			$key    = 'optimazz_fw_' . md5( wp_json_encode( $files ) );
			$cached = get_transient( $key );
			if ( is_array( $cached ) && isset( $cached['w'] ) ) {
				$weights += $cached['w'];
				$italic   = $italic || ! empty( $cached['i'] );
			} else {
				$fw = array();
				$fi = false;
				foreach ( array_keys( $files ) as $path ) {
					self::scan_weights( (string) @file_get_contents( $path ), $fw, $fi ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
				}
				set_transient( $key, array( 'w' => $fw, 'i' => $fi ), DAY_IN_SECONDS );
				$weights += $fw;
				$italic   = $italic || $fi;
			}
		}

		return array(
			'weights' => $weights,
			'italic'  => $italic,
		);
	}

	/**
	 * Collect font-weight values and italic usage from CSS/markup text.
	 *
	 * @param string $text    CSS or HTML.
	 * @param array  $weights Weight set (by reference).
	 * @param bool   $italic  Italic flag (by reference).
	 * @return void
	 */
	private static function scan_weights( $text, array &$weights, &$italic ) {
		if ( preg_match_all( '/font-weight\s*:\s*([1-9]00|bold|normal)\b/i', $text, $m ) ) {
			foreach ( $m[1] as $v ) {
				$v = strtolower( $v );
				$w = 'bold' === $v ? 700 : ( 'normal' === $v ? 400 : (int) $v );
				$weights[ $w ] = 1;
			}
		}
		// Shorthand, e.g. "font: italic 600 1rem/1.4 Inter".
		if ( preg_match_all( '/\bfont\s*:\s*[^;}{]*?\b([1-9]00)\b/i', $text, $m ) ) {
			foreach ( $m[1] as $v ) {
				$weights[ (int) $v ] = 1;
			}
		}
		if ( ! $italic && preg_match( '/font-style\s*:\s*italic|\bfont\s*:[^;}{]*\bitalic\b/i', $text ) ) {
			$italic = true;
		}
	}

	/**
	 * Guess the MIME type for a font URL.
	 *
	 * @param string $url Font URL.
	 * @return string
	 */
	private function font_type( $url ) {
		$path = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		if ( '' !== $path && preg_match( '/\.(woff2|woff|ttf|otf)$/', $path, $m ) ) {
			$map = array(
				'woff2' => 'font/woff2',
				'woff'  => 'font/woff',
				'ttf'   => 'font/ttf',
				'otf'   => 'font/otf',
			);
			return $map[ $m[1] ];
		}
		return '';
	}
}
