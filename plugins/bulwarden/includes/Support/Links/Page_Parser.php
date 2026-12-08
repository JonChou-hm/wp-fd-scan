<?php
/**
 * What a page links to, read the way the hub's link check reads it.
 *
 * The broken-link check runs on the site since 1.70.0 (contract #27,
 * `Support\Link_Check`), but the hub still judges every answer, so both sides
 * must agree on what a page *names*: the same anchors, the same images, the
 * same canonical form of an address. This class is the PHP twin of the hub's
 * `link_check._links`, `_media`, `_absolute` and `normalize`, and of the form
 * address rule in `forms_check.parse` — change them together.
 *
 * - Comments and the bodies of `<script>` and `<style>` are dropped first: an
 *   anchor in there is a string a script may turn into a link, never an
 *   address anybody follows as written.
 * - `<a href>` gives links; `<img>` gives images, the lazy-loading attributes
 *   first (`data-src`, `data-lazy-src`, `data-original`); `<iframe>` gives
 *   embeds. **Which embeds are videos is the hub's question** — it keeps the
 *   provider list — so every iframe address is reported as an `embed`.
 * - An address is decoded (`&amp;` is `&` to the browser), resolved against
 *   the page, and kept only when it is http(s). The fragment is dropped, the
 *   query kept (`?p=12` and `?p=13` are different pages).
 *
 * Pure: no WordPress function, no network, so the standalone test pins it.
 *
 * @package JGMaintenance
 */

namespace JGMaintenance\Support\Links;

defined( 'ABSPATH' ) || exit;

/**
 * Reads links, images, embeds and form addresses out of one page.
 */
class Page_Parser {

	/** Schemes that are markup, not fetchable addresses (the hub's `SKIP_SCHEMES`). */
	const SKIP_SCHEMES = array( 'mailto:', 'tel:', 'javascript:', 'data:', 'sms:', 'callto:', 'whatsapp:', '#' );

	/** Where lazy-loading plugins keep the real image address. */
	const LAZY_SRC_ATTRS = array( 'data-src', 'data-lazy-src', 'data-original' );

	/** Longest anchor text or label kept (the hub's column). */
	const LABEL_MAX = 191;

	/**
	 * Everything the page names, in page order: links first, then media.
	 *
	 * @param string $page_url Address the page was fetched from.
	 * @param string $html     Its markup.
	 * @return array List of `{url, label, kind: link|image|embed, embedded}`.
	 */
	public static function targets( $page_url, $html ) {
		$html  = self::strip_non_markup( (string) $html );
		$found = array();
		if ( preg_match_all( '#<a\b([^>]*)>(.*?)</a>#is', $html, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$url = self::absolute( $page_url, self::attr( '<a ' . $match[1] . '>', 'href' ) );
				if ( '' === $url ) {
					continue;
				}
				$found[] = array(
					'url'      => $url,
					'label'    => self::label( preg_replace( '#<[^>]+>#s', ' ', $match[2] ) ),
					'kind'     => 'link',
					'embedded' => false,
				);
			}
		}
		if ( preg_match_all( '#<img\b[^>]*>#is', $html, $matches ) ) {
			foreach ( $matches[0] as $tag ) {
				$ref = '';
				foreach ( self::LAZY_SRC_ATTRS as $name ) {
					$value = self::attr( $tag, $name );
					if ( '' !== trim( $value ) ) {
						$ref = $value;
						break;
					}
				}
				$url = self::absolute( $page_url, '' !== $ref ? $ref : self::attr( $tag, 'src' ) );
				if ( '' !== $url ) {
					$found[] = array(
						'url'      => $url,
						'label'    => self::label( self::attr( $tag, 'alt' ) ),
						'kind'     => 'image',
						'embedded' => false,
					);
				}
			}
		}
		if ( preg_match_all( '#<iframe\b[^>]*>#is', $html, $matches ) ) {
			foreach ( $matches[0] as $tag ) {
				$ref = self::attr( $tag, 'data-src' );
				$url = self::absolute( $page_url, '' !== $ref ? $ref : self::attr( $tag, 'src' ) );
				if ( '' !== $url ) {
					$found[] = array(
						'url'      => $url,
						'label'    => self::label( self::attr( $tag, 'title' ) ),
						'kind'     => 'embed',
						'embedded' => true,
					);
				}
			}
		}
		return $found;
	}

	/**
	 * The address each form on the page submits to.
	 *
	 * The hub's rule: an empty `action` is the page itself.
	 *
	 * @param string $page_url Address the page was fetched from.
	 * @param string $html     Its markup.
	 * @return string[] Distinct http(s) addresses.
	 */
	public static function form_actions( $page_url, $html ) {
		$out = array();
		if ( ! preg_match_all( '#<form\b[^>]*>#is', self::strip_non_markup( (string) $html ), $matches ) ) {
			return $out;
		}
		foreach ( $matches[0] as $tag ) {
			$raw = trim( self::attr( $tag, 'action' ) );
			$url = '' === $raw ? self::normalize( $page_url ) : self::absolute( $page_url, $raw );
			if ( '' !== $url && ! in_array( $url, $out, true ) ) {
				$out[] = $url;
			}
		}
		return $out;
	}

	/**
	 * Whether the page has a form at all (its markup then goes to the hub).
	 *
	 * @param string $html Markup.
	 * @return bool
	 */
	public static function has_form( $html ) {
		return false !== stripos( (string) $html, '<form' );
	}

	/**
	 * Whether an internal address is worth opening for more links.
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function is_page( $url ) {
		$path = strtolower( (string) self::parse_url( $url, PHP_URL_PATH ) );
		$last = substr( $path, strrpos( '/' . $path, '/' ) );
		if ( false === strpos( $last, '.' ) ) {
			return true;
		}
		foreach ( array( '.html', '.htm', '.php', '/' ) as $ending ) {
			if ( substr( $path, -strlen( $ending ) ) === $ending ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * One canonical form per address: no fragment, no trailing `?`.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function normalize( $url ) {
		$url  = trim( (string) $url );
		$hash = strpos( $url, '#' );
		if ( false !== $hash ) {
			$url = substr( $url, 0, $hash );
		}
		if ( '?' === substr( $url, -1 ) ) {
			$url = substr( $url, 0, -1 );
		}
		return $url;
	}

	/**
	 * A host name without a leading `www.`.
	 *
	 * @param string $host Host.
	 * @return string
	 */
	public static function bare_host( $host ) {
		$host = strtolower( (string) $host );
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * Whether an address is on the site (`www.` or not).
	 *
	 * @param string $url  Address.
	 * @param string $host The site's host.
	 * @return bool
	 */
	public static function same_site( $url, $host ) {
		$target = strtolower( (string) self::parse_url( $url, PHP_URL_HOST ) );
		return '' !== $target && self::bare_host( $target ) === self::bare_host( $host );
	}

	/**
	 * Whether an address is on the site *as the site serves itself*: http(s),
	 * the site's host (`www.` or not) and one of the ports it answers on.
	 *
	 * Stricter than `same_site()`, and what decides what the site itself asks
	 * (`Link_Check`): a page, a commenter or the hub could otherwise name
	 * `http://<this host>:9200/` and have the site request a private service
	 * on its own machine. An address on another port is left to the hub, as
	 * an external link. Pure, like the rest of this class.
	 *
	 * @param string $url   Address.
	 * @param string $host  The site's host.
	 * @param int[]  $ports Ports the site answers on (scheme defaults already applied).
	 * @return bool
	 */
	public static function same_origin( $url, $host, array $ports ) {
		$parts = self::parse_url( (string) $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return false;
		}
		if ( self::bare_host( $parts['host'] ) !== self::bare_host( $host ) ) {
			return false;
		}
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
		return in_array( $port, array_map( 'intval', $ports ), true );
	}

	/**
	 * Whether `$url` contains any of the agency's "do not check" fragments.
	 *
	 * @param string   $url     Address.
	 * @param string[] $entries Fragments, matched ignoring case.
	 * @return bool
	 */
	public static function excluded( $url, array $entries ) {
		$haystack = strtolower( (string) $url );
		foreach ( $entries as $entry ) {
			$entry = strtolower( (string) $entry );
			if ( '' !== $entry && false !== strpos( $haystack, $entry ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The normalized http(s) address an attribute value points at, or ''.
	 *
	 * @param string $page_url The page.
	 * @param string $ref      Attribute value as written.
	 * @return string
	 */
	public static function absolute( $page_url, $ref ) {
		$ref = trim( html_entity_decode( (string) $ref, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $ref ) {
			return '';
		}
		$lower = strtolower( $ref );
		foreach ( self::SKIP_SCHEMES as $scheme ) {
			if ( 0 === strpos( $lower, $scheme ) ) {
				return '';
			}
		}
		$url    = self::join( (string) $page_url, $ref );
		$scheme = strtolower( (string) self::parse_url( $url, PHP_URL_SCHEME ) );
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return '';
		}
		return self::normalize( $url );
	}

	/**
	 * Resolve a reference against a base address (RFC 3986, section 5.2).
	 *
	 * @param string $base Absolute base address.
	 * @param string $ref  Reference.
	 * @return string
	 */
	public static function join( $base, $ref ) {
		if ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $ref ) ) {
			return $ref;
		}
		$parts = self::parse_url( $base );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $ref;
		}
		$origin = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		if ( 0 === strpos( $ref, '//' ) ) {
			return $parts['scheme'] . ':' . $ref;
		}
		$path  = isset( $parts['path'] ) ? $parts['path'] : '/';
		$query = isset( $parts['query'] ) ? '?' . $parts['query'] : '';
		if ( '' === $ref ) {
			return $origin . $path . $query;
		}
		if ( '?' === $ref[0] ) {
			return $origin . $path . $ref;
		}
		if ( '#' === $ref[0] ) {
			return $origin . $path . $query . $ref;
		}
		$suffix = '';
		$cut    = strcspn( $ref, '?#' );
		if ( $cut < strlen( $ref ) ) {
			$suffix = substr( $ref, $cut );
			$ref    = substr( $ref, 0, $cut );
		}
		if ( '' === $ref ) {
			return $origin . $path . $suffix;
		}
		if ( '/' !== $ref[0] ) {
			$dir = substr( $path, 0, strrpos( $path, '/' ) + 1 );
			$ref = ( '' === $dir ? '/' : $dir ) . $ref;
		}
		return $origin . self::remove_dots( $ref ) . $suffix;
	}

	/**
	 * Remove `.` and `..` segments from a path.
	 *
	 * @param string $path Path starting with `/`.
	 * @return string
	 */
	private static function remove_dots( $path ) {
		$out      = array();
		$segments = explode( '/', $path );
		$last     = count( $segments ) - 1;
		foreach ( $segments as $i => $segment ) {
			if ( '.' === $segment ) {
				if ( $i === $last ) {
					$out[] = '';
				}
				continue;
			}
			if ( '..' === $segment ) {
				if ( count( $out ) > 1 ) {
					array_pop( $out );
				}
				if ( $i === $last ) {
					$out[] = '';
				}
				continue;
			}
			$out[] = $segment;
		}
		$joined = implode( '/', $out );
		return '/' === substr( $joined, 0, 1 ) ? $joined : '/' . $joined;
	}

	/**
	 * Drop comments and script/style bodies.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	private static function strip_non_markup( $html ) {
		$stripped = preg_replace( '#<!--.*?-->|<(script|style)\b[^>]*>.*?</\1\s*>#is', ' ', $html );
		return null === $stripped ? $html : $stripped;
	}

	/**
	 * Attribute `$name` of one tag, '' if absent (never matched inside `data-src`).
	 *
	 * @param string $tag  The tag.
	 * @param string $name Attribute name.
	 * @return string
	 */
	private static function attr( $tag, $name ) {
		$pattern = '#(?<![\w-])' . preg_quote( $name, '#' ) . '\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))#is';
		if ( ! preg_match( $pattern, $tag, $m ) ) {
			return '';
		}
		for ( $i = 2; $i <= 4; $i++ ) {
			if ( isset( $m[ $i ] ) && '' !== $m[ $i ] ) {
				return $m[ $i ];
			}
		}
		return '';
	}

	/**
	 * Visible text, decoded, whitespace folded, cut to the hub's column.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private static function label( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::LABEL_MAX ) : substr( $text, 0, self::LABEL_MAX );
	}

	/**
	 * `wp_parse_url()` when WordPress is loaded, PHP's own otherwise (tests).
	 *
	 * @param string $url       Address.
	 * @param int    $component Component, or -1 for all.
	 * @return mixed
	 */
	public static function parse_url( $url, $component = -1 ) {
		return function_exists( 'wp_parse_url' ) ? wp_parse_url( $url, $component ) : parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback outside WordPress only.
	}
}
