<?php
/**
 * Does a URL path fall under a robots.txt Disallow that applies to every crawler?
 *
 * The SEO Audit uses this to skip pages the site itself closed off. A page behind a
 * Disallow gets crawled by nobody, so a score and an "add a meta description" row for
 * it are noise - and they drag the number at the top of the audit down for work that
 * would never pay off.
 *
 * Only the `User-agent: *` group counts. A Disallow under `User-agent: Googlebot` is a
 * deliberate choice about one crawler and says nothing about whether the page is meant
 * to rank at all, so it must not silently remove a row from the audit.
 *
 * The matching rules are Google's, because Google's parser is the one that decides
 * whether these pages ever appear in a result:
 *   - a rule path is a PREFIX of the request path unless it ends in `$`
 *   - `*` matches any run of characters, `$` anchors the end of the path
 *   - the longest matching rule wins; at equal length `Allow` beats `Disallow`
 *   - an empty `Disallow:` is not a rule at all ("allow everything")
 *   - paths are case-sensitive, field names are not
 *   - everything after `#` is a comment
 *
 * Deliberately NOT here: fetching robots.txt over HTTP (the effective body comes from
 * tam_rank_effective_robots_body(), which knows who serves it), and anything to do with
 * noindex. A crawler-blocked page and a noindex page are two different facts and the
 * audit keeps two separate toggles for them.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TamRank_Robots_Matcher {

	/**
	 * Extract the Allow/Disallow rules that apply to every crawler.
	 *
	 * Groups follow the spec: consecutive `User-agent` lines open one group, the first
	 * rule line closes the agent list, and the next `User-agent` after a rule starts a
	 * fresh group. Rules land in the result only when `*` is one of the agents of their
	 * own group. Unknown fields (Sitemap, Crawl-delay, Host, junk) are ignored, as are
	 * rule lines that appear before any User-agent line.
	 *
	 * @param string $body Raw robots.txt body.
	 * @return array[] List of array{allow: bool, path: string} in file order.
	 */
	public static function parse_rules( $body ) {
		$body = (string) $body;
		if ( '' === trim( $body ) ) {
			return array();
		}

		$rules      = array();
		$agents     = array();
		$seen_rule  = false;

		foreach ( preg_split( '/\R/', $body ) as $line ) {
			// A comment runs to the end of the line, wherever it starts.
			$hash = strpos( $line, '#' );
			if ( false !== $hash ) {
				$line = substr( $line, 0, $hash );
			}
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			$colon = strpos( $line, ':' );
			if ( false === $colon ) {
				continue;
			}

			$field = strtolower( trim( substr( $line, 0, $colon ) ) );
			$value = trim( substr( $line, $colon + 1 ) );

			if ( 'user-agent' === $field ) {
				if ( $seen_rule ) {
					// A rule already followed the previous agent list: this line opens
					// a new group instead of extending the old one.
					$agents    = array();
					$seen_rule = false;
				}
				$agents[] = strtolower( $value );
				continue;
			}

			if ( 'allow' !== $field && 'disallow' !== $field ) {
				continue;
			}

			$seen_rule = true;
			if ( in_array( '*', $agents, true ) ) {
				$rules[] = array(
					'allow' => ( 'allow' === $field ),
					'path'  => $value,
				);
			}
		}

		return $rules;
	}

	/**
	 * Is this path closed off for every crawler?
	 *
	 * Longest match wins, measured on the rule path as written - the length of the
	 * pattern, wildcards included, which is how Google breaks ties. At equal length
	 * Allow wins, so `Allow: /private/open/` opens a hole in `Disallow: /private/`
	 * and a bare `Allow: /` cannot be beaten by a bare `Disallow: /`.
	 *
	 * @param string $path  Request path to test, e.g. '/private/page/' or '/p/?id=2'.
	 * @param array  $rules Output of parse_rules().
	 * @return bool True when a Disallow applies and no Allow of at least equal length does.
	 */
	public static function is_disallowed( $path, array $rules ) {
		if ( empty( $rules ) ) {
			return false;
		}

		$path = (string) $path;
		if ( '' === $path ) {
			$path = '/';
		}

		// A percent-encoded permalink ('/priv%C3%A9/') and a body typed by hand
		// ('Disallow: /privé/') describe the same page. Test both spellings so the
		// user's own text does what they meant; identical strings cost one pass.
		$candidates = array( $path );
		$decoded    = rawurldecode( $path );
		if ( $decoded !== $path ) {
			$candidates[] = $decoded;
		}

		$best_len   = -1;
		$best_allow = false;

		foreach ( $rules as $rule ) {
			$pattern = (string) $rule['path'];

			// An empty value is not a rule. `Disallow:` means "nothing is disallowed",
			// and a pattern that starts with neither / nor * is malformed - skipping it
			// is safer than guessing, because a wrong guess hides a page from the audit.
			if ( '' === $pattern || ( '/' !== $pattern[0] && '*' !== $pattern[0] ) ) {
				continue;
			}

			$matched = false;
			foreach ( $candidates as $candidate ) {
				if ( self::path_matches( $candidate, $pattern ) ) {
					$matched = true;
					break;
				}
			}
			if ( ! $matched ) {
				continue;
			}

			$len = strlen( $pattern );
			if ( $len > $best_len || ( $len === $best_len && $rule['allow'] && ! $best_allow ) ) {
				$best_len   = $len;
				$best_allow = (bool) $rule['allow'];
			}
		}

		return $best_len >= 0 && ! $best_allow;
	}

	/**
	 * The part of a URL a robots.txt rule is matched against.
	 *
	 * Path plus query string, never the host: robots.txt only governs its own origin,
	 * and a rule like `Disallow: /*?s=` is about the query. A URL without a path is
	 * the home page, so it becomes '/'.
	 *
	 * @param string $url Absolute or relative URL.
	 * @return string
	 */
	public static function url_to_path( $url ) {
		$parts = wp_parse_url( (string) $url );
		$path  = isset( $parts['path'] ) && '' !== $parts['path'] ? $parts['path'] : '/';

		if ( isset( $parts['query'] ) && '' !== $parts['query'] ) {
			$path .= '?' . $parts['query'];
		}

		return $path;
	}

	/**
	 * One rule pattern against one path.
	 *
	 * Prefix match by default (the `^` anchor with no `$`), `*` becomes `.*`, and a
	 * trailing `$` anchors the end. A `$` anywhere else is a literal character, which
	 * preg_quote() takes care of. No /i flag: robots.txt paths are case-sensitive.
	 *
	 * @param string $path    Request path.
	 * @param string $pattern Rule path, wildcards included.
	 * @return bool
	 */
	private static function path_matches( $path, $pattern ) {
		$anchor_end = false;
		if ( '$' === substr( $pattern, -1 ) ) {
			$anchor_end = true;
			$pattern    = substr( $pattern, 0, -1 );
		}

		$quoted = array();
		foreach ( explode( '*', $pattern ) as $chunk ) {
			$quoted[] = preg_quote( $chunk, '#' );
		}

		$regex = '#^' . implode( '.*', $quoted ) . ( $anchor_end ? '$' : '' ) . '#';

		return 1 === preg_match( $regex, $path );
	}
}
