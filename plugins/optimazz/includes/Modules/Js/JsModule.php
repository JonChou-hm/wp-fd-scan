<?php
/**
 * JavaScript optimization module (Phase 2): defer + delay-until-interaction.
 *
 * Works on the rendered HTML via an output buffer:
 *  - defer: add `defer` to render-blocking external scripts,
 *  - delay: neutralize scripts (swap type + src->data-src) and inject a tiny
 *    loader that re-executes them, in order, on the first user interaction.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Js;

use Optimazz\Core\AbstractModule;
use Optimazz\Core\Compat;

defined( 'ABSPATH' ) || exit;

class JsModule extends AbstractModule {

	const DELAY_TYPE = 'optimazz/javascript';

	public function id() {
		return 'js';
	}

	public function name() {
		return __( 'JavaScript Optimization', 'optimazz' );
	}

	/**
	 * Buffer the front-end output so we can rewrite script tags.
	 *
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
	 * Transform script tags in the final HTML.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function process( $html ) {
		if ( ! $html || false === stripos( $html, '<script' ) || false === stripos( $html, '</body>' ) ) {
			return $html;
		}

		// Leave WooCommerce cart / checkout / account pages completely alone —
		// their JavaScript (AJAX, payment forms) must run immediately and is too
		// risky to defer, delay or minify.
		if ( class_exists( 'WooCommerce' )
			&& ( ( function_exists( 'is_cart' ) && is_cart() )
				|| ( function_exists( 'is_checkout' ) && is_checkout() )
				|| ( function_exists( 'is_account_page' ) && is_account_page() ) ) ) {
			return $html;
		}

		$defer  = (bool) $this->option( 'defer', true );
		$delay  = (bool) $this->option( 'delay', true );
		$minify = (bool) $this->option( 'minify', false );
		// Safe Mode pauses delay-until-interaction (the top source of "a script
		// stopped working" reports) but keeps defer and minify.
		if ( $delay && $this->settings->safe_mode() ) {
			$delay = false;
		}
		if ( ! $defer && ! $delay && ! $minify ) {
			return $html;
		}

		$delay_all  = (bool) $this->option( 'delay_all', false );
		$delay_list = array_filter( array_map( 'strval', (array) $this->option( 'delay_list', array() ) ) );
		// Always delay well-known third-party scripts (analytics, tag managers,
		// pixels, chat widgets, heatmaps). They do not affect rendering, so
		// delaying them until interaction cuts mobile Total Blocking Time / INP
		// with no visual risk. Merged in only when "Delay all" is off — with it
		// on everything is delayed anyway. Users' own delay keywords still apply.
		if ( ! $delay_all ) {
			$delay_list = array_values( array_unique( array_merge( $delay_list, self::delay_defaults() ) ) );
		}
		// Combined list: skip BOTH optimizations (kept for back-compat).
		$exclude = array_filter( array_map( 'strval', (array) $this->option( 'exclusions', array() ) ) );
		// Granular lists: skip only one optimization for a matched script.
		$no_defer = array_filter( array_map( 'strval', (array) $this->option( 'no_defer', array() ) ) );
		// Never defer jQuery and WordPress core scripts: countless inline scripts
		// (theme, plugin, wp_add_inline_script output) run synchronously during
		// parse and expect `jQuery` / `wp` to already exist. Deferring these
		// causes "jQuery is not defined" / "wp is not defined" and breaks layouts
		// on some sites. Keeping just these immediate preserves the defer win for
		// everything else. Filterable via `optimazz_never_defer_js`.
		$no_defer = array_merge( $no_defer, self::never_defer_defaults() );
		$no_delay = array_filter( array_map( 'strval', (array) $this->option( 'no_delay', array() ) ) );
		// Always protect render-critical scripts from delay, even with "Delay all"
		// on — delaying jQuery/theme/Elementor JS postpones the whole render and
		// tanks FCP/LCP on a no-interaction (Lighthouse) load.
		$no_delay = array_merge( $no_delay, self::never_delay_defaults() );

		$did_delay = false;

		$out = preg_replace_callback(
			'#<script\b([^>]*)>(.*?)</script>#is',
			function ( $m ) use ( $defer, $delay, $minify, $delay_all, $delay_list, $exclude, $no_defer, $no_delay, &$did_delay ) {
				$attrs   = $m[1];
				$content = $m[2];
				$tag     = $m[0];

				$type = $this->attr( $attrs, 'type' );
				// Only touch real JavaScript; leave JSON-LD, templates, modules alone.
				if ( '' !== $type && ! preg_match( '#^(text|application)/javascript$#i', $type ) ) {
					return $tag;
				}
				// Combined exclusions — skip both defer and delay (match whole tag).
				if ( self::tag_matches( $tag, $exclude ) ) {
					return $tag;
				}

				$src = $this->attr( $attrs, 'src' );

				// Inline scripts that emit markup (document.write) or embed a
				// literal </script can be split by the tag regex — leave them
				// untouched to avoid corrupting the page.
				if ( '' === $src
					&& ( false !== stripos( $content, 'document.write' )
						|| false !== stripos( $content, '</scr' ) ) ) {
					return $tag;
				}

				// Minify inline JavaScript in place (external files are not
				// minified in this version). Runs before delay/defer so the
				// delayed copy is minified too.
				if ( $minify && '' === $src && '' !== trim( $content ) ) {
					$content = self::minify_js( $content );
					$tag     = '<script' . $attrs . '>' . $content . '</script>';
				}

				// Decide whether to delay this particular script, honoring the
				// per-optimization "never delay" list.
				$should_delay = false;
				if ( $delay && ! self::tag_matches( $tag, $no_delay ) ) {
					if ( $delay_all ) {
						$should_delay = true;
					} else {
						foreach ( $delay_list as $needle ) {
							if ( '' !== $needle && false !== stripos( $tag, (string) $needle ) ) {
								$should_delay = true;
								break;
							}
						}
					}
				}

				if ( $should_delay ) {
					$did_delay = true;
					return $this->make_delayed( $attrs, $content, $src );
				}

				// Otherwise defer external, render-blocking scripts, honoring the
				// per-optimization "never defer" list.
				if ( $defer && '' !== $src
					&& ! self::tag_matches( $tag, $no_defer )
					&& '' === $this->attr( $attrs, 'async' )
					&& '' === $this->attr( $attrs, 'defer' ) ) {
					return '<script' . $attrs . ' defer></script>';
				}

				return $tag;
			},
			$html
		);

		// Fail open: if PCRE hit a limit (null), keep the original HTML.
		if ( null === $out ) {
			return $html;
		}
		$html = $out;

		if ( $delay && $did_delay ) {
			$html = $this->inject_loader( $html );
		}

		return $html;
	}

	/**
	 * Whether a script tag matches any needle in a list (case-insensitive
	 * substring against the whole tag — so a src fragment, id or handle works).
	 *
	 * @param string   $tag     Full <script> tag.
	 * @param string[] $needles Match keywords.
	 * @return bool
	 */
	/**
	 * Scripts that must NEVER be delayed, regardless of settings, because the
	 * page needs them to render. Delaying these postpones layout past the
	 * measurement window and wrecks FCP/LCP. Filterable.
	 *
	 * @return string[]
	 */
	/**
	 * Third-party scripts that are safe to delay until interaction — analytics,
	 * tag managers, pixels, chat widgets, heatmaps, ads. None affect rendering,
	 * so delaying them cuts mobile Total Blocking Time / INP with no visual risk.
	 * Matched (case-insensitive substring) against the whole <script> tag, so it
	 * catches both external `src` and the inline snippets that load them.
	 * Filterable via `optimazz_delay_js`.
	 *
	 * @return string[]
	 */
	private static function delay_defaults() {
		$list = array(
			// Google: Tag Manager, Analytics, gtag, AdSense, DoubleClick.
			'googletagmanager.com', 'google-analytics.com', '/gtag/js', 'gtag.js',
			'pagead2.googlesyndication.com', 'adsbygoogle', 'doubleclick.net', 'googleadservices.com',
			// Meta / Facebook pixel.
			'connect.facebook.net', 'fbevents.js',
			// Other ad / social pixels.
			'analytics.tiktok.com', 'static.ads-twitter.com', 'platform.twitter.com/widgets',
			'snap.licdn.com', 'sc-static.net', 's.pinimg.com',
			// Heatmaps / product analytics.
			'static.hotjar.com', 'clarity.ms', 'cdn.mxpnl.com', 'matomo.js', 'piwik.js',
			'static.cloudflareinsights.com',
			// Chat / support widgets.
			'tawk.to', 'crisp.chat', 'widget.intercom.io', 'js.intercomcdn.com',
			'code.tidio.co', 'cdn.livechatinc.com', 'embed.tawk.to', 'messenger/customerchat',
			'cdn.openwidget.com', 'static.zdassets.com', 'js.driftt.com', 'wchat.freshchat.com',
			'widget.freshworks.com', 'code.jivosite.com', 'smartsuppchat.com', 'embed.small.chat',
			// Marketing / CRM.
			'js.hs-scripts.com', 'js.hsforms.net', 'cdn.onesignal.com',
		);
		/**
		 * Filter the third-party scripts delayed until interaction.
		 *
		 * @param string[] $list Substrings matched against each <script> tag.
		 */
		return array_values( array_unique( (array) apply_filters( 'optimazz_delay_js', $list ) ) );
	}

	/**
	 * Scripts that must NEVER be deferred, because inline scripts on the page
	 * depend on them being defined synchronously (deferring them yields
	 * "jQuery is not defined" / "wp is not defined"). jQuery, jQuery Migrate and
	 * the WordPress core script bundle (`/wp-includes/js/` — wp-hooks, wp-i18n,
	 * wp-dom-ready, wp-polyfill, underscore, backbone…). Filterable.
	 *
	 * @return string[]
	 */
	private static function never_defer_defaults() {
		$list = array(
			'/jquery.js',
			'/jquery.min.js',
			'jquery-core',
			'jquery-migrate',
			'/wp-includes/js/',
		);
		// Payment scripts must also run predictably, not deferred.
		if ( class_exists( 'WooCommerce' ) ) {
			$list = array_merge( $list, array( 'stripe', 'paypal', 'braintree', 'square', 'klarna', 'razorpay' ) );
		}
		/**
		 * Filter the scripts that are never deferred.
		 *
		 * @param string[] $list Substrings matched against each <script> tag.
		 */
		return array_values( array_unique( (array) apply_filters( 'optimazz_never_defer_js', $list ) ) );
	}

	private static function never_delay_defaults() {
		$list = array_merge(
			array(
				'/jquery.js',
				'/jquery.min.js',
				'jquery-core',
				'/wp-includes/js/',
				'optimazz-media', // Optimazz's own lazy video / background / YouTube loader.
			),
			// Page builders & Swiper-based feed/gallery widgets whose scripts build
			// layout or run a carousel on load — delaying them leaves the page
			// broken (a vertical stack, dead menus). Sourced from the central
			// compatibility registry so CSS and JS protections stay in sync.
			Compat::js_never_delay()
		);
		// Never delay checkout / payment scripts — delaying them breaks the
		// WooCommerce checkout and hosted payment forms.
		if ( class_exists( 'WooCommerce' ) ) {
			$list = array_merge(
				$list,
				array( 'woocommerce', 'wc-', 'add-to-cart', 'cart-fragments', 'checkout', 'stripe', 'paypal', 'braintree', 'square', 'klarna', 'razorpay' )
			);
		}
		// Never delay the active theme's own JS — usually render-critical.
		if ( function_exists( 'get_template_directory_uri' ) ) {
			foreach ( array( get_template_directory_uri(), get_stylesheet_directory_uri() ) as $dir ) {
				$path = wp_parse_url( (string) $dir, PHP_URL_PATH );
				if ( $path ) {
					$list[] = $path;
				}
			}
		}
		/**
		 * Filter the scripts that are never delayed.
		 *
		 * @param string[] $list Substrings matched against each <script> tag.
		 */
		return array_values( array_unique( (array) apply_filters( 'optimazz_never_delay_js', $list ) ) );
	}

	private static function tag_matches( $tag, array $needles ) {
		foreach ( $needles as $needle ) {
			if ( '' !== $needle && false !== stripos( $tag, (string) $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Conservative inline-JavaScript minifier.
	 *
	 * Strips comments and indentation and collapses horizontal whitespace, but
	 * PRESERVES newlines so it is immune to automatic-semicolon-insertion (ASI)
	 * hazards. Strings (', ", `template`) and regex literals are copied verbatim.
	 * On any doubt it returns the original — it must never corrupt a script.
	 *
	 * @param string $js JavaScript source.
	 * @return string
	 */
	private static function minify_js( $js ) {
		$len = strlen( $js );
		if ( $len < 30 ) {
			return $js; // Not worth it, and avoids edge cases on tiny snippets.
		}

		$out  = '';
		$i    = 0;
		$fail = false;

		while ( $i < $len ) {
			$c  = $js[ $i ];
			$c2 = $i + 1 < $len ? $js[ $i + 1 ] : '';

			// Comments. Outside strings/regex (handled below), "//" and "/*" are
			// always comments — a regex cannot legally start with / or *.
			if ( '/' === $c && '/' === $c2 ) {
				while ( $i < $len && "\n" !== $js[ $i ] ) {
					++$i;
				}
				continue;
			}
			if ( '/' === $c && '*' === $c2 ) {
				$end = strpos( $js, '*/', $i + 2 );
				if ( false === $end ) {
					$fail = true; // Unterminated comment — bail to the original.
					break;
				}
				if ( isset( $js[ $i + 2 ] ) && '!' === $js[ $i + 2 ] ) {
					$out .= substr( $js, $i, $end + 2 - $i ); // Keep /*! ... */.
				}
				$i = $end + 2;
				continue;
			}

			// Strings and template literals — copied verbatim.
			if ( '"' === $c || "'" === $c || '`' === $c ) {
				$j     = $i + 1;
				$depth = 0; // ${ } nesting inside templates.
				while ( $j < $len ) {
					$cc = $js[ $j ];
					if ( '\\' === $cc ) {
						$j += 2;
						continue;
					}
					if ( '`' === $c && '$' === $cc && $j + 1 < $len && '{' === $js[ $j + 1 ] ) {
						++$depth;
						$j += 2;
						continue;
					}
					if ( '`' === $c && '}' === $cc && $depth > 0 ) {
						--$depth;
						++$j;
						continue;
					}
					if ( $cc === $c && 0 === $depth ) {
						break;
					}
					++$j;
				}
				if ( $j >= $len ) {
					$fail = true; // Unterminated string — bail.
					break;
				}
				$out .= substr( $js, $i, $j - $i + 1 );
				$i    = $j + 1;
				continue;
			}

			// Regex literal.
			if ( '/' === $c && self::slash_is_regex( $out ) ) {
				$j       = $i + 1;
				$inClass = false;
				$ok      = false;
				while ( $j < $len ) {
					$cc = $js[ $j ];
					if ( '\\' === $cc ) {
						$j += 2;
						continue;
					}
					if ( "\n" === $cc ) {
						break; // Regex cannot span lines — not a regex after all.
					}
					if ( '[' === $cc ) {
						$inClass = true;
					} elseif ( ']' === $cc ) {
						$inClass = false;
					} elseif ( '/' === $cc && ! $inClass ) {
						$ok = true;
						break;
					}
					++$j;
				}
				if ( $ok ) {
					++$j;
					// Consume flags.
					while ( $j < $len && ctype_alpha( $js[ $j ] ) ) {
						++$j;
					}
					$out .= substr( $js, $i, $j - $i );
					$i    = $j;
					continue;
				}
				// Not a regex — fall through and treat "/" as a normal char.
			}

			// Whitespace: collapse spaces/tabs, drop indentation, keep newlines.
			if ( ' ' === $c || "\t" === $c ) {
				$lastOut = '' === $out ? '' : substr( $out, -1 );
				if ( '' !== $out && "\n" !== $lastOut && ' ' !== $lastOut ) {
					$out .= ' ';
				}
				++$i;
				continue;
			}
			if ( "\r" === $c ) {
				++$i;
				continue;
			}
			if ( "\n" === $c ) {
				$out = rtrim( $out, ' ' );
				if ( '' !== $out && "\n" !== substr( $out, -1 ) ) {
					$out .= "\n";
				}
				++$i;
				continue;
			}

			$out .= $c;
			++$i;
		}

		if ( $fail ) {
			return $js;
		}

		$out = trim( $out );

		// Safety net: never turn a non-empty script into nothing.
		if ( '' === $out && '' !== trim( $js ) ) {
			return $js;
		}
		return $out;
	}

	/**
	 * Heuristic: does a "/" at this point begin a regex literal (vs division)?
	 * Division follows a value — an identifier, number, string, ")" or "]".
	 * Everything else (operators, "(", ",", "=", keywords like return) → regex.
	 *
	 * @param string $out Output emitted so far.
	 * @return bool
	 */
	private static function slash_is_regex( $out ) {
		$t = rtrim( $out );
		if ( '' === $t ) {
			return true;
		}
		$last = substr( $t, -1 );
		if ( ')' === $last || ']' === $last || '"' === $last || "'" === $last || '`' === $last ) {
			return false;
		}
		if ( ctype_alnum( $last ) || '_' === $last || '$' === $last ) {
			// Division after an identifier/number — unless it is a keyword that
			// expects an expression next.
			if ( preg_match( '/([A-Za-z_$][A-Za-z0-9_$]*)$/', $t, $mm ) ) {
				$keywords = array( 'return', 'typeof', 'instanceof', 'in', 'of', 'new', 'delete', 'void', 'do', 'else', 'yield', 'await', 'case', 'throw' );
				return in_array( $mm[1], $keywords, true );
			}
			return false;
		}
		return true;
	}

	/**
	 * Rewrite a script into its delayed form.
	 *
	 * @param string $attrs   Original attribute string.
	 * @param string $content Inline script body.
	 * @param string $src     External src (empty for inline).
	 * @return string
	 */
	private function make_delayed( $attrs, $content, $src ) {
		// Drop any existing type attribute.
		$attrs = preg_replace( '#\stype\s*=\s*("[^"]*"|\'[^\']*\')#i', '', $attrs );
		// External: move src -> data-src so the browser does not fetch it yet.
		if ( '' !== $src ) {
			$attrs = preg_replace( '#\ssrc\s*=\s*("[^"]*"|\'[^\']*\')#i', ' data-src=$1', $attrs );
		}
		return '<script type="' . self::DELAY_TYPE . '"' . $attrs . '>' . $content . '</script>';
	}

	/**
	 * Get an attribute value from an attribute string ('' if absent/boolean).
	 *
	 * @param string $attrs Attribute string.
	 * @param string $name  Attribute name.
	 * @return string
	 */
	private function attr( $attrs, $name ) {
		if ( preg_match( '#\s' . preg_quote( $name, '#' ) . '\s*=\s*("([^"]*)"|\'([^\']*)\')#i', $attrs, $m ) ) {
			return isset( $m[3] ) && '' !== $m[3] ? $m[3] : $m[2];
		}
		// Boolean attribute present (e.g. `async`, `defer`)?
		if ( preg_match( '#\s' . preg_quote( $name, '#' ) . '(\s|$|/|>)#i', $attrs ) ) {
			return 'true';
		}
		return '';
	}

	/**
	 * Insert the interaction loader just before </body>.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	private function inject_loader( $html ) {
		$loader = '<script id="optimazz-delay-js" data-no-optimize="1">' . self::loader_js() . '</script>';
		$pos    = strripos( $html, '</body>' );
		if ( false === $pos ) {
			return $html . $loader;
		}
		return substr( $html, 0, $pos ) . $loader . substr( $html, $pos );
	}

	/**
	 * The vanilla interaction loader (no dependencies).
	 *
	 * @return string
	 */
	private static function loader_js() {
		$type = self::DELAY_TYPE;
		return '(function(){'
			. '"use strict";'
			. 'var EV=["keydown","mousedown","mousemove","touchstart","touchmove","wheel","scroll"],done=false;'
			. 'function go(){if(done)return;done=true;EV.forEach(function(e){window.removeEventListener(e,go,{passive:true})});load()}'
			. 'function load(){'
			. 'var list=[].slice.call(document.querySelectorAll(\'script[type="' . $type . '"]\')),i=0;'
			. '(function next(){'
			. 'if(i>=list.length){fire();return}'
			. 'var old=list[i++],s=document.createElement("script"),ext=old.getAttribute("data-src");'
			. 'for(var a=0;a<old.attributes.length;a++){var n=old.attributes[a].name,v=old.attributes[a].value;'
			. 'if(n==="type")continue;if(n==="data-src"){s.setAttribute("src",v);continue}s.setAttribute(n,v)}'
			. 'if(!ext)s.text=old.text;'
			. 'old.parentNode.replaceChild(s,old);'
			. 'if(ext){s.onload=s.onerror=next}else{next()}'
			. '})();'
			. '}'
			. 'function fire(){'
			. 'try{document.dispatchEvent(new Event("DOMContentLoaded"));window.dispatchEvent(new Event("load"));'
			. 'if(window.jQuery){jQuery(document).ready(function(){})}}catch(e){}'
			. '}'
			. 'EV.forEach(function(e){window.addEventListener(e,go,{passive:true})});'
			. 'setTimeout(go,4000);'
			. '})();';
	}
}
