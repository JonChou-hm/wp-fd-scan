<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Key page link (internal link): one word or phrase that is linked to one page of this site
 * in every new post. The option keys keep their original "main_link" names.
 *
 * When the Pro add-on manages links itself it turns this off with the filter
 * `wgbp_key_page_link_active` (the key page link becomes the first of its links).
 *
 * Settings (inside the wgbp_settings option):
 *  - main_link_enabled  'yes' | 'no'
 *  - main_link_phrase   the word or phrase to look for
 *  - main_link_url      a page on this site (absolute URL on the same domain, or a path like /shop/)
 *  - main_link_fallback 'skip' | 'end'  what to do when the phrase is not in the text
 */
class WGBP_Main_Link {

	public static function init() {
		// Early priority, so other content filters see the link and do not link the same words again.
		add_filter( 'wgbp_post_content', array( __CLASS__, 'insert_link' ), 5, 2 );
		add_filter( 'wgbp_sanitize_settings', array( __CLASS__, 'sanitize' ), 10, 2 );
	}

	/**
	 * Hosts that count as "this site" (home and site URL, with and without www).
	 *
	 * @return string[]
	 */
	public static function own_hosts() {
		$hosts = array();
		foreach ( array( home_url(), site_url() ) as $url ) {
			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( $host ) {
				$hosts[] = $host;
				$hosts[] = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
			}
		}
		return array_unique( $hosts );
	}

	/**
	 * Normalise a URL entered by the user. Returns '' when it is not a page of this site.
	 *
	 * @param string $url Raw value.
	 * @return string
	 */
	public static function normalize_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}

		// A path on this site, e.g. /shop/ .
		if ( '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) {
			return esc_url_raw( home_url( $url ) );
		}

		if ( ! preg_match( '#^https?://#i', $url ) ) {
			$url = 'https://' . $url;
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ! $host || ! in_array( $host, self::own_hosts(), true ) ) {
			return '';
		}

		return esc_url_raw( $url );
	}

	/**
	 * Sanitize the main link fields. Only keys that were submitted are touched.
	 *
	 * @param array $sanitized Settings sanitized so far.
	 * @param array $input     Raw form input.
	 * @return array
	 */
	public static function sanitize( $sanitized, $input ) {
		if ( array_key_exists( 'main_link_enabled', $input ) ) {
			$sanitized['main_link_enabled'] = 'yes' === $input['main_link_enabled'] ? 'yes' : 'no';
		}

		if ( array_key_exists( 'main_link_phrase', $input ) ) {
			$phrase                        = sanitize_text_field( $input['main_link_phrase'] );
			$sanitized['main_link_phrase'] = function_exists( 'mb_substr' ) ? mb_substr( $phrase, 0, 100 ) : substr( $phrase, 0, 100 );
		}

		if ( array_key_exists( 'main_link_fallback', $input ) ) {
			$sanitized['main_link_fallback'] = 'end' === $input['main_link_fallback'] ? 'end' : 'skip';
		}

		if ( array_key_exists( 'main_link_url', $input ) ) {
			$raw = trim( (string) $input['main_link_url'] );
			$url = self::normalize_url( $raw );

			if ( '' !== $raw && '' === $url ) {
				add_settings_error(
					'wgbp_settings',
					'wgbp_main_link_url',
					sprintf(
						/* translators: %s: this site's domain */
						__( 'Key page link: enter the address of a page on your own site (%s). The link was not changed.', 'webgears-ai-blog-publisher' ),
						wp_parse_url( home_url(), PHP_URL_HOST )
					)
				);
				// Keep the previous valid value.
			} else {
				$sanitized['main_link_url'] = $url;
			}
		}

		// Without a phrase and a valid page there is nothing to link.
		if ( 'yes' === ( $sanitized['main_link_enabled'] ?? 'no' ) && ( empty( $sanitized['main_link_phrase'] ) || empty( $sanitized['main_link_url'] ) ) ) {
			$sanitized['main_link_enabled'] = 'no';
			add_settings_error(
				'wgbp_settings',
				'wgbp_main_link_incomplete',
				__( 'Key page link was turned off: it needs both a word or phrase and a page of your site.', 'webgears-ai-blog-publisher' ),
				'warning'
			);
		}

		return $sanitized;
	}

	/**
	 * Link the first match of the phrase in the post text (outside headings, existing links,
	 * code and HTML attributes). Optionally add a short line at the end when it is not found.
	 *
	 * @param string $content Post HTML.
	 * @param string $topic   Topic title (unused).
	 * @return string
	 */
	public static function insert_link( $content, $topic = '' ) {
		$options = get_option( 'wgbp_settings', array() );
		if ( ! is_array( $options ) || 'yes' !== ( $options['main_link_enabled'] ?? 'no' ) ) {
			return $content;
		}
		if ( ! apply_filters( 'wgbp_key_page_link_active', true ) ) {
			return $content;
		}

		$phrase = trim( (string) ( $options['main_link_phrase'] ?? '' ) );
		$url    = (string) ( $options['main_link_url'] ?? '' );
		if ( '' === $phrase || '' === $url || '' === self::normalize_url( $url ) ) {
			return $content;
		}

		$linked = self::link_first_match( $content, $phrase, $url );
		if ( null !== $linked ) {
			return $linked;
		}

		if ( 'end' === ( $options['main_link_fallback'] ?? 'skip' ) ) {
			$line = sprintf(
				/* translators: %s: link to the page chosen as the key page */
				__( 'Read more: %s', 'webgears-ai-blog-publisher' ),
				'<a href="' . esc_url( $url ) . '">' . esc_html( $phrase ) . '</a>'
			);
			$content .= "\n<p class=\"wgbp-main-link\">" . apply_filters( 'wgbp_main_link_fallback_html', $line, $url, $phrase ) . '</p>';
		}

		return $content;
	}

	/**
	 * Link the first plain-text match of a phrase. Skips existing links, headings, code,
	 * captions and HTML attributes. Matching ignores capital letters and works for any alphabet.
	 *
	 * @param string $content Post HTML.
	 * @param string $phrase  Word or phrase to look for.
	 * @param string $url     Link address.
	 * @param string $attrs   Extra attributes for the <a> tag, already escaped (e.g. ' rel="nofollow"').
	 * @return string|null New HTML, or null when the phrase was not found in plain text.
	 */
	public static function link_first_match( $content, $phrase, $url, $attrs = '' ) {
		$phrase = trim( (string) $phrase );
		if ( '' === $phrase || '' === (string) $url ) {
			return null;
		}
		$parts = preg_split( '/(<[^>]*>)/u', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return null;
		}

		$skip_tags = array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'code', 'pre', 'script', 'style', 'figcaption', 'button' );
		$depth     = 0;
		$pattern   = '/(?<![\p{L}\p{N}])' . preg_quote( $phrase, '/' ) . '(?![\p{L}\p{N}])/iu';

		foreach ( $parts as $i => $part ) {
			if ( '' === $part ) {
				continue;
			}

			if ( '<' === $part[0] ) {
				if ( preg_match( '#^<(/?)([a-z0-9]+)#i', $part, $m ) && in_array( strtolower( $m[2] ), $skip_tags, true ) ) {
					if ( '/' === $m[1] ) {
						$depth = max( 0, $depth - 1 );
					} elseif ( '/' !== substr( rtrim( $part, '> ' ), -1 ) ) {
						$depth++;
					}
				}
				continue;
			}

			if ( $depth > 0 ) {
				continue;
			}

			$count       = 0;
			$replacement = preg_replace_callback(
				$pattern,
				function ( $match ) use ( $url, $attrs ) {
					return '<a href="' . esc_url( $url ) . '"' . $attrs . '>' . $match[0] . '</a>';
				},
				$part,
				1,
				$count
			);

			if ( $count > 0 && null !== $replacement ) {
				$parts[ $i ] = $replacement;
				return implode( '', $parts );
			}
		}

		return null;
	}
}
