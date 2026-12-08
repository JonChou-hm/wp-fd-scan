<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Server-side blocking.
 *
 * Before the page is sent, every <script src> and <iframe src> that points to a known tracker
 * is marked the way the banner script understands (type="text/plain" + data-category). The
 * browser then never runs or loads it until the visitor agrees — even if JavaScript is slow,
 * broken, or the banner script is blocked by an ad blocker.
 *
 * Once consent is given the banner script releases the marked elements.
 */
class Colchis_CC_Blocker {

	/** @var array|null */
	private static $rules = null;

	public function __construct() {
		add_action( 'template_redirect', array( $this, 'start' ), 0 );
	}

	/**
	 * Hooks into the page output buffer that WordPress itself manages (WordPress 6.9+).
	 *
	 * WordPress opens that buffer around the template, closes it and passes the finished HTML through
	 * the "wp_template_enhancement_output_buffer" filter, so this plugin never opens or closes an output
	 * buffer of its own. On older WordPress versions server-side blocking is simply skipped: the banner
	 * script still blocks the same trackers in the visitor's browser.
	 */
	public function start() {
		$s = Colchis_CC_Settings::get();
		if ( empty( $s['server_block'] ) || ! Colchis_CC_Frontend::should_output() ) {
			return;
		}
		if ( ! self::supported() ) {
			return;
		}
		add_filter( 'wp_template_enhancement_output_buffer', array( $this, 'filter' ) );
	}

	/** True when WordPress offers the template output buffer (added in WordPress 6.9). */
	public static function supported() {
		return function_exists( 'wp_finalize_template_enhancement_output_buffer' );
	}

	/**
	 * @param string $html The page HTML as other callbacks of the same filter left it.
	 * @return string
	 */
	public function filter( $html ) {
		// Never risk breaking a page: on any problem the original HTML goes out unchanged.
		try {
			$s = Colchis_CC_Settings::get();
			return self::rewrite( $html, ! empty( $s['block_gtm'] ) );
		} catch ( \Throwable $e ) {
			return $html;
		}
	}

	private static function rules( $block_gtm ) {
		if ( null === self::$rules ) {
			self::$rules = require __DIR__ . '/trackers.php';
		}
		$rules = self::$rules;
		if ( $block_gtm ) {
			$rules[] = array( 'googletagmanager.com/gtm.js', 'analytics' );
		}
		return $rules;
	}

	/**
	 * Category for a URL, or null when it is not a known tracker.
	 */
	/** True when $host is a subdomain of $domain (shop.example.com of example.com). */
	private static function ends_with_domain( $host, $domain ) {
		$dot = '.' . $domain;
		return strlen( $host ) > strlen( $dot ) && substr( $host, -strlen( $dot ) ) === $dot;
	}

	public static function classify( $url, $block_gtm = false ) {
		$url = html_entity_decode( trim( $url, " \n\r\t\v\0" ), ENT_QUOTES );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return null; // relative or other scheme: not a third-party tracker
		}
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return null;
		}
		$host = strtolower( $parts['host'] );
		$full = $host . ( isset( $parts['path'] ) ? $parts['path'] : '' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
		$full = strtolower( $full );
		foreach ( self::rules( $block_gtm ) as $rule ) {
			$pattern = $rule[0];
			if ( false !== strpos( $pattern, '/' ) ) {
				if ( false !== strpos( $full, $pattern ) ) {
					return $rule[1];
				}
			} elseif ( $pattern === $host || self::ends_with_domain( $host, $pattern ) ) {
				return $rule[1];
			}
		}
		return null;
	}

	/**
	 * Marks tracker scripts and iframes in an HTML page. Pure function (easy to test).
	 */
	public static function rewrite( $html, $block_gtm = false ) {
		if ( ! is_string( $html ) || strlen( $html ) < 200 || strlen( $html ) > 5000000 ) {
			return $html;
		}
		if ( false === stripos( $html, '<html' ) && false === stripos( $html, '<!doctype' ) ) {
			return $html; // not a full page (fragment, JSON, ...)
		}

		$html = preg_replace_callback(
			'#<script\b([^>]*?)>#i',
			function ( $m ) use ( $block_gtm ) {
				return self::rewrite_script_tag( $m[0], $m[1], $block_gtm );
			},
			$html
		);
		if ( $block_gtm ) {
			$html = self::rewrite_inline_gtm( $html );
		}
		$html = preg_replace_callback(
			'#<iframe\b([^>]*?)>#i',
			function ( $m ) use ( $block_gtm ) {
				return self::rewrite_iframe_tag( $m[0], $m[1], $block_gtm );
			},
			$html
		);
		return $html;
	}

	/**
	 * The Google Tag Manager loader is almost always an INLINE snippet
	 * (dataLayer + an injected googletagmanager.com/gtm.js script), not a <script src>.
	 * When GTM blocking is on, that snippet is marked here too, so it cannot run before consent
	 * even if the general "inline snippets" option is switched off.
	 */
	private static function rewrite_inline_gtm( $html ) {
		$out = preg_replace_callback(
			'#<script\b([^>]*)>(.*?)</script\s*>#is',
			function ( $m ) {
				$attrs = $m[1];
				$body  = $m[2];
				if ( false === stripos( $body, 'googletagmanager.com/gtm.js' ) ) {
					return $m[0]; // not the GTM loader
				}
				if ( null !== self::attr( $attrs, 'src' ) ) {
					return $m[0]; // external script: handled by rewrite_script_tag
				}
				if ( self::has_attr( $attrs, 'data-category' ) || self::has_attr( $attrs, 'data-colchis-ignore' ) || self::has_attr( $attrs, 'data-colchis' ) ) {
					return $m[0]; // already marked, or must be left alone
				}
				$type = self::attr( $attrs, 'type' );
				if ( null !== $type && ! preg_match( '#^(module|(text|application)/(x-)?(java|ecma)script|text/jscript)$#i', trim( $type, " \n\r\t\v\0" ) ) ) {
					return $m[0]; // not JavaScript
				}
				$new = preg_replace( '#(\s)type\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+)#i', '$1', $attrs, 1 );
				$add = ' type="text/plain" data-category="analytics" data-colchis-server="1"';
				if ( null !== $type && 'module' === strtolower( trim( $type, " \n\r\t\v\0" ) ) ) {
					$add .= ' data-type="module"';
				}
				return '<script' . rtrim( $new, " \n\r\t\v\0" ) . $add . '>' . $body . '</script>';
			},
			$html
		);
		// On any PCRE problem (backtrack limit on a huge page) preg_* returns null — keep the page as it is.
		return ( null === $out || '' === $out ) ? $html : $out;
	}

	private static function attr( $attrs, $name ) {
		if ( preg_match( '#(?:^|\s)' . preg_quote( $name, '#' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#i', $attrs, $m ) ) {
			foreach ( array( 1, 2, 3 ) as $i ) {
				if ( isset( $m[ $i ] ) && '' !== $m[ $i ] ) {
					return $m[ $i ];
				}
			}
			return '';
		}
		return null;
	}

	private static function has_attr( $attrs, $name ) {
		return (bool) preg_match( '#(?:^|\s)' . preg_quote( $name, '#' ) . '(?=[\s=/>]|$)#i', $attrs );
	}

	private static function rewrite_script_tag( $tag, $attrs, $block_gtm ) {
		$src = self::attr( $attrs, 'src' );
		if ( null === $src || '' === $src ) {
			return $tag; // inline script: the banner script handles those (optional setting)
		}
		// Already handled by hand or by us, or must be left alone.
		if ( self::has_attr( $attrs, 'data-category' ) || self::has_attr( $attrs, 'data-colchis-ignore' ) || self::has_attr( $attrs, 'data-colchis' ) ) {
			return $tag;
		}
		// The banner script itself (cdn copy or local copy).
		if ( false !== stripos( $src, 'cookie-banner' ) ) {
			return $tag;
		}
		$type = self::attr( $attrs, 'type' );
		if ( null !== $type && ! preg_match( '#^(module|(text|application)/(x-)?(java|ecma)script|text/jscript)$#i', trim( $type, " \n\r\t\v\0" ) ) ) {
			return $tag; // not JavaScript (e.g. text/plain, ld+json)
		}
		$cat = self::classify( $src, $block_gtm );
		if ( ! $cat ) {
			return $tag;
		}

		// Remove the old type attribute, remember it (modules must stay modules).
		$new = preg_replace( '#(\s)type\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+)#i', '$1', $attrs, 1 );
		$add = ' type="text/plain" data-category="' . $cat . '" data-colchis-server="1"';
		if ( null !== $type && 'module' === strtolower( trim( $type, " \n\r\t\v\0" ) ) ) {
			$add .= ' data-type="module"';
		}
		return '<script' . rtrim( $new, " \n\r\t\v\0" ) . $add . '>';
	}

	private static function rewrite_iframe_tag( $tag, $attrs, $block_gtm ) {
		$src = self::attr( $attrs, 'src' );
		if ( null === $src || '' === $src ) {
			return $tag;
		}
		if ( self::has_attr( $attrs, 'data-category' ) || self::has_attr( $attrs, 'data-colchis-ignore' ) || self::has_attr( $attrs, 'data-colchis-src' ) ) {
			return $tag;
		}
		$cat = self::classify( $src, $block_gtm );
		if ( ! $cat ) {
			return $tag;
		}
		// src → data-colchis-src (the banner script puts it back after consent).
		$new = preg_replace( '#(^|\s)src(\s*=)#i', '$1data-colchis-src$2', $attrs, 1 );
		return '<iframe' . $new . ' data-category="' . $cat . '" data-colchis-server="1">';
	}
}
