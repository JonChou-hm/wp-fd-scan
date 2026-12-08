<?php
/**
 * Rewrites third-party tracking tags before they reach the browser.
 *
 * @package Cookie_Consent_Hub
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites known tracking tags in the page output so they cannot run before
 * the visitor has agreed.
 */
class CCHub_Script_Blocker {

	/**
	 * Script src patterns grouped by consent category.
	 * Mirrors the CDN ScriptBlocker.ts patterns.
	 *
	 * `googletagmanager.com/gtm.js` is absent on purpose, matching the CDN:
	 * Consent Mode v2 signals consent to a GTM container that has loaded, so
	 * blocking the container would suppress the signal rather than the tags.
	 *
	 * @var array<string, string[]>
	 */
	private $patterns = array(
		'analytics'       => array(
			'google-analytics.com',
			'googletagmanager.com/gtag',
			'gtag/js',
			'gtag.js',
			'analytics.js',
			'hotjar.com',
			'static.hotjar.com',
			'mixpanel.com',
		),
		'marketing'       => array(
			'connect.facebook.net',
			'fbevents.js',
			'tiktok.com/i18n/pixel',
			'snap.licdn.com',
			'ads-twitter.com',
			'googleads.g.doubleclick.net',
			'googlesyndication.com',
			'googleadservices.com',
		),
		'personalization' => array(
			'intercom.io',
			'zendesk.com',
			'hubspot.com',
			'widget.intercom.io',
		),
	);

	/**
	 * Patterns that must NEVER be blocked (WP core, our own script).
	 *
	 * `cookie-consent-hub` and `CookieConsentHub` are load-bearing, not belt-and-
	 * braces for the handle check in filter_enqueued_tag(): the template buffer
	 * path has no handle to test, and our own tag is printed at `wp_head`
	 * priority 1, which is inside the buffer core captures.
	 *
	 * @var string[]
	 */
	private $safe_patterns = array(
		'jquery',
		'wp-includes',
		'wp-admin',
		'cookie-consent-hub',
		'CookieConsentHub',
	);

	/**
	 * Hook the rewriting into the front end.
	 *
	 * Deliberately opens no output buffer of its own. An `ob_start()` covering a
	 * whole page can never be closed in the scope that opened it, and a buffer
	 * left for PHP's implicit end-of-request flush can be knocked out of order by
	 * any other component that opens or closes one. So we take the two routes
	 * WordPress itself provides:
	 *
	 * 1. `script_loader_tag` — every properly enqueued script, on every version.
	 * 2. The core template enhancement buffer — added in WP 6.9, which owns the
	 *    buffer's whole lifecycle. That catches what route 1 cannot see: script
	 *    tags hard-coded into a theme or echoed onto `wp_head` by other plugins.
	 *
	 * Below 6.9 only route 1 applies. `coverage_is_partial()` exists so the
	 * settings screen can say so rather than quietly under-delivering.
	 *
	 * @return void
	 */
	public function register() {
		// wp-login.php runs `login_head`, not `wp_head`, so the consent banner is
		// never on that page — but `script_loader_tag` fires there all the same.
		// Blocking without the banner present would strand a tag with nothing able
		// to release it. The old `template_redirect` hook never ran here, so this
		// guard keeps the new hooks to the same surface as the old one.
		if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
			return;
		}

		// Priority 20 keeps us behind CCHub_Script_Injector::filter_tag(), which
		// runs at 10 and returns early for every handle but its own.
		add_filter( 'script_loader_tag', array( $this, 'filter_enqueued_tag' ), 20, 2 );

		if ( ! self::coverage_is_partial() ) {
			add_filter( 'wp_template_enhancement_output_buffer', array( $this, 'process_buffer' ), 20 );
		}
	}

	/**
	 * Whether this WordPress is too old for the core template enhancement buffer,
	 * leaving hard-coded script tags un-rewritten on the server.
	 *
	 * Tested by capability rather than by comparing $wp_version, which is unset
	 * on some hosts and lies on others.
	 *
	 * A false return is necessary but not sufficient: adding our filter only asks
	 * core to buffer, and any plugin may veto it through
	 * `wp_should_output_buffer_template_for_enhancement`. Elementor does exactly
	 * that on every front-end request, so a great many sites answer "supported"
	 * here and still never reach the buffer. That is why the settings screen
	 * describes the possibility rather than promising coverage.
	 *
	 * @return bool
	 */
	public static function coverage_is_partial() {
		return ! function_exists( 'wp_start_template_enhancement_output_buffer' );
	}

	/**
	 * Rewrite the markup WordPress built for one enqueued handle.
	 *
	 * Not necessarily one tag. WP_Scripts::do_item() concatenates the
	 * translations tag, the `wp_add_inline_script` "before" payload, the src tag
	 * and the "after" payload into a single string, so this is handed to the same
	 * multi-tag pass the buffer path uses rather than parsed as one element.
	 *
	 * @param string $tag    Markup WordPress is about to print for this handle.
	 * @param string $handle The script handle.
	 * @return string Original or rewritten markup.
	 */
	public function filter_enqueued_tag( $tag, $handle ) {
		// Our own consent script is what releases everything else; blocking it
		// would leave the page with no way back. $safe_patterns would catch this
		// too, but the handle is the exact test and it costs nothing.
		if ( CCHub_Script_Injector::HANDLE === $handle ) {
			return $tag;
		}

		return $this->process_buffer( $tag );
	}

	/**
	 * Rewrite every matching script tag in a chunk of HTML.
	 *
	 * The shared entry point for all six places this runs: one handle's markup via
	 * `script_loader_tag`, the whole template via WordPress 6.9's
	 * `wp_template_enhancement_output_buffer`, and the four cache-plugin buffers
	 * wired up in CCHub_Cache_Compat. All of them are filters — string in, string
	 * out — so this must always return usable HTML.
	 *
	 * @param string $html HTML to rewrite.
	 * @return string Modified HTML.
	 */
	public function process_buffer( $html ) {
		if ( empty( $html ) ) {
			return $html;
		}

		// The regex below walks the whole document, so skip it entirely for
		// responses that cannot contain a script tag (feeds, sitemaps, JSON).
		if ( false === stripos( $html, '<script' ) ) {
			return $html;
		}

		$rewritten = preg_replace_callback(
			'#<script\b([^>]*)>(.*?)</script>#is',
			array( $this, 'maybe_block_script' ),
			$html
		);

		// preg_replace_callback returns null when PCRE runs out of backtracking
		// room, which a page carrying one very large inline script can do. As an
		// ob_start() callback that was harmless — PHP emitted the original buffer.
		// Every caller is now a filter, where null casts to an empty string and
		// blanks the page, so the original has to be returned explicitly.
		if ( null === $rewritten ) {
			return $html;
		}

		return $rewritten;
	}

	/**
	 * Decide whether a single <script> tag should be blocked.
	 *
	 * @param array $matches Regex matches: [0] full tag, [1] attributes, [2] inline content.
	 * @return string Original or rewritten tag.
	 */
	public function maybe_block_script( $matches ) {
		$full_tag   = $matches[0];
		$attributes = $matches[1];
		$inline     = $matches[2];

		if ( $this->is_safe( $attributes, $inline ) ) {
			return $full_tag;
		}

		if ( preg_match( '/type\s*=\s*["\']text\/plain["\']/', $attributes ) ) {
			return $full_tag;
		}

		$category = $this->detect_category( $attributes, $inline );
		if ( null === $category ) {
			return $full_tag;
		}

		$new_attrs = $this->rewrite_type( $attributes );
		$new_attrs = $this->add_data_attribute( $new_attrs, $category );

		return '<script' . $new_attrs . '>' . $inline . '</script>';
	}

	/**
	 * Check whether the script matches any safe/exempt patterns.
	 *
	 * @param string $attributes The tag's attribute string.
	 * @param string $inline     The tag's inline contents.
	 * @return bool
	 */
	private function is_safe( $attributes, $inline ) {
		$haystack = strtolower( $attributes . ' ' . $inline );
		foreach ( $this->safe_patterns as $pattern ) {
			if ( false !== strpos( $haystack, strtolower( $pattern ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Detect which consent category a script belongs to.
	 *
	 * @param string $attributes The tag's attribute string.
	 * @param string $inline     The tag's inline contents.
	 * @return string|null Category name or null if no match.
	 */
	private function detect_category( $attributes, $inline ) {
		$haystack = strtolower( $attributes . ' ' . $inline );

		foreach ( $this->patterns as $category => $patterns ) {
			foreach ( $patterns as $pattern ) {
				if ( false !== strpos( $haystack, strtolower( $pattern ) ) ) {
					return $category;
				}
			}
		}
		return null;
	}

	/**
	 * Rewrite `type="text/javascript"` (or add type) to `type="text/plain"`.
	 *
	 * @param string $attributes The tag's attribute string.
	 * @return string
	 */
	private function rewrite_type( $attributes ) {
		if ( preg_match( '/type\s*=/', $attributes ) ) {
			return preg_replace(
				'/type\s*=\s*["\'][^"\']*["\']/',
				'type="text/plain"',
				$attributes
			);
		}
		return $attributes . ' type="text/plain"';
	}

	/**
	 * Add data-cch-category attribute so the CDN script can unblock on consent.
	 *
	 * The `data-cch-` prefix is a contract with the CDN runtime's ScriptBlocker
	 * and is deliberately not renamed alongside the plugin's own prefix.
	 *
	 * @param string $attributes The tag's attribute string.
	 * @param string $category   Consent category the tag belongs to.
	 * @return string
	 */
	private function add_data_attribute( $attributes, $category ) {
		if ( false !== strpos( $attributes, 'data-cch-category' ) ) {
			return $attributes;
		}
		return $attributes . ' data-cch-category="' . esc_attr( $category ) . '"';
	}

	/**
	 * Public accessor for patterns (used by cache compat to build exclusion lists).
	 *
	 * @return array<string, string[]>
	 */
	public function get_patterns() {
		return $this->patterns;
	}
}
