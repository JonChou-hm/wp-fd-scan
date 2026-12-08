<?php
/**
 * Spam and SEO-hack heuristics used by the "Spam and cloaking signs" check.
 *
 * Everything here is read-only text matching. Word lists are plain, readable regular
 * expressions. Signals come in two tiers:
 * - strong: vocabulary that real small businesses do not use by accident, spam hidden
 *   with CSS, spam links, or content shown only to search engines;
 * - weak: a single ambiguous word or phrase (one news headline about casinos, a pharmacy
 *   naming a drug, a charity "poker run"), reported as "worth a look" only.
 * None of this is proof of a hack; the admin screen says so.
 *
 * @package WeioSiteCheck
 */

defined( 'ABSPATH' ) || exit;

/**
 * Text and link classifiers.
 */
class Weio_SC_Spam {

	/** Prescription drug names that spam campaigns sell. */
	const DRUGS = 'viagra|cialis|levitra|kamagra|tadalafil|sildenafil|tramadol|xanax|valium|phentermine|ambien|oxycodone|adderall|modafinil';

	/**
	 * One hit is a strong signal: gambling, essay-mill and counterfeit vocabulary that
	 * legitimate small-business pages practically never use. "{D}" is replaced by DRUGS.
	 */
	const HARD = '\b(?:slot gacor|gacor|situs (?:slot|judi|togel)|judi (?:slot|online|bola)|togel|slot88|slot ?maxwin|maxwin|rtp (?:live )?slots?|agen (?:slot|judi|togel)|bandar (?:slot|judi|togel)|sbobet|1xbet|mostbet|pin-?up casino|vavada|melbet|casino (?:utan|zonder|ohne) [a-z]+|casino sin (?:licencia|registro|dep[oó]sito|verificaci[oó]n)|casino sans (?:licence|wager|d[eé]p[oô]t|v[eé]rification)|kasyno online|nettcasino|casino en ligne|casin[oò] online|deneme bonusu|bahis siteleri|canl[ıi] bahis|jogo do tigrinho|fortune tiger|replica (?:watches|rolex)|fake rolex|write my essay|essay writing service|free robux|robux generator|free v-?bucks|v-?bucks generator|(?:buy|order|cheap|discount|purchase) (?:generic )?(?:{D})|(?:{D}) (?:\d+ ?mg|pills?|online|without (?:a )?prescription|no prescription|for sale|(?:in |from )?canada))\b';

	/** Spam phrases: strong only in combination, hidden, cloaked or inside a link. */
	const PHRASES = '\b(?:online casinos?|casino online|casino sites?|best (?:online )?casinos?|new casinos?|casino bonus(?:es)?|bonus casino|online pokies|real money (?:slots?|casinos?|pokies)|slots? online|online slots?|no deposit (?:bonus|casino)|free spins|crypto casino|bitcoin casino|aviator game|chicken road|plinko|betting sites?|sportsbook|tragamonedas|giros gratis|casino en l[ií]nea|online kasino|payday loans?|call girls|escort service)\b';

	/** Phrases that are legitimate on their own and only count next to other spam. */
	const SOFT = '/^(?:sportsbook|plinko|payday loans?|free spins|chicken road)$/';

	/** Phrases that may legitimately sit in a hidden navigation menu. */
	const NAV_OK = '/^(?:sportsbook|payday loans?)$/';

	/** Single words: weak signals only. Bare "slot" and "pharma" are deliberately absent (time-slot booking, pharmacies, Wix "dynamicSlots"). */
	const WORDS = '\b(?:casinos?|kasino|kazino|cazino|cazinou|viagra|cialis|betting|gambling|poker|roulette|jackpots?|baccarat|blackjack|sloty|sloturi|slotlar|slotov)\b';

	/** Gambling words in Chinese, Japanese, Korean, Thai and Vietnamese, keyed by language. */
	const INTL = array(
		'zh' => '百家乐|百家樂|博彩|娱乐城|娛樂城|赌场|賭場|老虎机|六合彩',
		'ja' => 'オンラインカジノ|カジノ|スロット',
		'ko' => '바카라|카지노|토토사이트|먹튀',
		'th' => 'สล็อต|บาคาร่า|คาสิโน|แทงบอล|เว็บพนัน',
		'vi' => 'nhà cái|nổ hũ|cá cược',
	);

	/** Sitemap slugs that look like slot or foreign-language casino spam. */
	const SITEMAP_SLOT = '\b(?:slots?\d{2,}|\d{2,}slots?|rtp (?:live )?slots?|slots? (?:demo|maxwin|deposit|pulsa|dana|thailand|terpercaya)|(?:demo|akun|bandar|agen) slots?|1xbet|mostbet|kasino|kazino|cazino|cazinou|sloty|sloturi|slotov|slotlar)\b';

	/** Host names of doorway pages (for example slot88.example.com). */
	const HOST_HARD = '(?:gacor|togel|slot\d|\dslot|slots?gacor|1xbet|mostbet|sbobet|vavada|melbet|judi(?!c|th)|maxwin|casino\d|\dcasino|casinos?online|onlinecasinos?|bestcasinos?|kasyno|nettcasino|denemebonus|bahis)';

	/** Host names of gambling sites. */
	const HOST_CASINO = '(?:casino|kasino|kazino|cazino|poker|betting|(?:^|[.-])bet(?:s|ting)?[.-]|\.bet$)';

	/** Real venues a local site may link to (a resort casino is not spam). */
	const HOST_VENUE = '(?:resort|hotel|tribe|tribal|band|nation|rancheria|indian)';

	/**
	 * Parrot TDS JavaScript loader injected into hacked sites (a known malware marker).
	 * The pattern only matches text; nothing is executed.
	 */
	const NDSW = '/ndsw\s*===\s*undefined|var\s+ndsw\s*=|nds[jx]\s*===\s*undefined/';

	/** Bot-check and firewall challenge pages: a view showing one of these cannot be compared. */
	const CHALLENGE = '/<title>\s*just a moment\.\.\.|attention required! \| cloudflare|cf-browser-verification|challenge-platform|_incapsula_resource|captcha-delivery\.com|px-captcha|sgcaptcha|ddos-guard|pardon our interruption/i';

	/**
	 * Expand a pattern into a full PCRE regex.
	 *
	 * @param string $pattern Pattern body.
	 * @return string
	 */
	private static function rx( $pattern ) {
		return '/' . str_replace( '{D}', self::DRUGS, $pattern ) . '/iu';
	}

	/**
	 * Make text safe for /u regexes.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function utf8( $text ) {
		if ( function_exists( 'mb_scrub' ) ) {
			return mb_scrub( (string) $text, 'UTF-8' );
		}
		return wp_check_invalid_utf8( (string) $text, true );
	}

	/**
	 * Lower-case text, multibyte aware.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function lower( $text ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Remove scripts, styles and comments from HTML.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function strip_code( $html ) {
		$html = preg_replace( '#<(script|style|noscript|template|svg)\b[^>]*>.*?</\1\s*>#is', ' ', $html );
		$html = preg_replace( '#<!--.*?-->#s', ' ', (string) $html );
		return (string) $html;
	}

	/**
	 * Visible text of an HTML fragment, lower-cased with whitespace collapsed.
	 *
	 * @param string $html HTML (already passed through strip_code()).
	 * @return string
	 */
	public static function text( $html ) {
		$text = wp_strip_all_tags( str_replace( '<', ' <', $html ) );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return self::lower( trim( (string) $text ) );
	}

	/**
	 * Unique, normalised matches of a regex.
	 *
	 * @param string $regex Full regex.
	 * @param string $text  Text.
	 * @return string[]
	 */
	private static function matches( $regex, $text ) {
		if ( ! preg_match_all( $regex, $text, $m ) ) {
			return array();
		}
		$out = array();
		foreach ( $m[0] as $hit ) {
			$hit         = self::lower( preg_replace( '/\s+/u', ' ', trim( $hit ) ) );
			$out[ $hit ] = $hit;
		}
		return array_values( $out );
	}

	/**
	 * Language part of the site locale ("ja" for ja_JP).
	 *
	 * @return string
	 */
	public static function site_lang() {
		$locale = function_exists( 'get_locale' ) ? get_locale() : 'en_US';
		return strtolower( substr( (string) $locale, 0, 2 ) );
	}

	/**
	 * Grade a piece of text.
	 *
	 * @param string $text Lower-case text.
	 * @param string $lang Site language (two letters).
	 * @return array{level:string,terms:string[],planted:bool}
	 *         level: 'strong', 'weak' or ''; terms: phrases found; planted: contains a phrase that does not belong in a hidden menu.
	 */
	public static function grade( $text, $lang ) {
		$hard    = self::matches( self::rx( self::HARD ), $text );
		$phrases = self::matches( self::rx( self::PHRASES ), $text );
		$drugs   = self::matches( self::rx( '\b(?:' . self::DRUGS . ')\b' ), $text );
		$words   = self::matches( self::rx( self::WORDS ), $text );
		$intl    = array();
		$native  = array();
		foreach ( self::INTL as $code => $pattern ) {
			$found = self::matches( '/' . $pattern . '/iu', $text );
			if ( ! $found ) {
				continue;
			}
			if ( $code === $lang ) {
				$native = array_merge( $native, $found );
			} else {
				$intl = array_merge( $intl, $found );
			}
		}

		$nonsoft = array();
		$soft    = array();
		$seen    = array();
		foreach ( $phrases as $phrase ) {
			$key = preg_replace( '/s\b/u', '', $phrase );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			if ( preg_match( self::SOFT, $phrase ) ) {
				$soft[] = $phrase;
			} else {
				$nonsoft[] = $phrase;
			}
		}
		$nonsoft = array_merge( $nonsoft, $intl );

		// Gambling words in a language other than the site's own are typical of injected spam.
		$strong = (bool) $hard
			|| (bool) $intl
			|| count( $nonsoft ) >= 2
			|| ( count( $nonsoft ) >= 1 && count( $soft ) >= 1 )
			|| ( ( count( $nonsoft ) + count( $soft ) ) >= 1 && count( $drugs ) >= 1 )
			|| count( $drugs ) >= 3;

		$terms = array_values( array_unique( array_merge( $hard, $nonsoft, $soft, $drugs, $native ) ) );

		$planted = (bool) $hard || (bool) $intl || (bool) $drugs;
		foreach ( array_merge( $nonsoft, $soft ) as $phrase ) {
			if ( ! preg_match( self::NAV_OK, $phrase ) ) {
				$planted = true;
			}
		}

		$level = '';
		if ( $strong ) {
			$level = 'strong';
		} elseif ( $terms || $words ) {
			$level = 'weak';
			$terms = array_values( array_unique( array_merge( $terms, $words ) ) );
		}
		return array(
			'level'   => $level,
			'terms'   => $terms,
			'planted' => $planted,
		);
	}

	/**
	 * Words of a URL's host and path (query string and fragment ignored).
	 *
	 * @param string $host Host (may be empty).
	 * @param string $path Path.
	 * @return string
	 */
	public static function url_words( $host, $path ) {
		$s = self::utf8( rawurldecode( $host . ' ' . $path ) );
		$s = preg_replace( '/[\/_.+=,;:~-]+/u', ' ', $s );
		return self::lower( trim( preg_replace( '/\s+/u', ' ', (string) $s ) ) );
	}

	/**
	 * Rough registrable domain of a host (example.co.uk, example.com).
	 *
	 * @param string $host Host.
	 * @return string
	 */
	public static function base_domain( $host ) {
		$host  = strtolower( trim( $host, '.' ) );
		$parts = explode( '.', $host );
		$n     = count( $parts );
		if ( $n <= 2 ) {
			return $host;
		}
		$take = 2;
		if ( strlen( $parts[ $n - 1 ] ) === 2 && in_array( $parts[ $n - 2 ], array( 'co', 'com', 'net', 'org', 'gov', 'ac', 'edu', 'or', 'ne', 'go' ), true ) ) {
			$take = 3;
		}
		return implode( '.', array_slice( $parts, -$take ) );
	}

	/**
	 * Whether a host belongs to this site (same host, or the www / bare twin).
	 *
	 * @param string $host      Host to test.
	 * @param string $home_host This site's host.
	 * @return bool
	 */
	public static function is_own_host( $host, $home_host ) {
		$strip = static function ( $h ) {
			$h = strtolower( $h );
			return ( 0 === strpos( $h, 'www.' ) ) ? substr( $h, 4 ) : $h;
		};
		return '' === $host || $strip( $host ) === $strip( $home_host );
	}

	/**
	 * Classify the links of a page.
	 *
	 * @param string $html      HTML with scripts removed.
	 * @param string $home_host This site's host.
	 * @param string $lang      Site language.
	 * @return array{strong:string[],weak:string[],comment:string[]}
	 */
	public static function links( $html, $home_host, $lang ) {
		$result = array(
			'strong'  => array(),
			'weak'    => array(),
			'comment' => array(),
		);
		if ( ! preg_match_all( '#<a\b([^>]*)>(.*?)</a\s*>#is', $html, $m, PREG_SET_ORDER ) ) {
			return $result;
		}
		$own_spam       = array();
		$casino_links   = array();
		$casino_domains = array();
		$count          = 0;
		foreach ( $m as $link ) {
			if ( ++$count > 3000 ) {
				break;
			}
			$href = self::attr( $link[1], 'href' );
			if ( '' === $href || '#' === $href[0] || preg_match( '#^(?:data|javascript|mailto|tel|sms):#i', $href ) ) {
				continue;
			}
			if ( 0 === strpos( $href, '//' ) ) {
				$href = 'https:' . $href;
			}
			$parts = wp_parse_url( $href );
			if ( false === $parts ) {
				continue;
			}
			$host    = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
			$path    = isset( $parts['path'] ) ? $parts['path'] : '';
			$own     = self::is_own_host( $host, $home_host );
			$words   = self::url_words( $own ? '' : $host, $path );
			$label   = $own ? $path : $host . $path;
			$label   = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 120 ) : substr( $label, 0, 120 );
			$comment = (bool) preg_match( '#\brel\s*=\s*["\'][^"\']*\bugc\b#i', $link[1] );
			$bucket  = $comment ? 'comment' : 'strong';

			if ( ( ! $own && preg_match( '/' . self::HOST_HARD . '/i', $host ) )
				|| preg_match( self::rx( self::HARD ), $words )
				|| 'strong' === self::grade( self::text( $link[2] ), $lang )['level'] ) {
				$result[ $bucket ][ $label ] = $label;
			} elseif ( preg_match( self::rx( self::PHRASES ), $words ) || self::intl_hit( $words, $lang ) ) {
				if ( $comment ) {
					$result['comment'][ $label ] = $label;
				} elseif ( ! $own ) {
					$result['strong'][ $label ] = $label;
				} else {
					// One own article about casinos is not a hack; two or more spam pages are.
					$own_spam[ $label ] = $label;
				}
			} elseif ( ! $own && preg_match( '/' . self::HOST_CASINO . '/i', $host ) && ! preg_match( '/' . self::HOST_VENUE . '/i', $host ) ) {
				if ( $comment ) {
					$result['comment'][ $label ] = $label;
				} else {
					// One link to a casino may be a sponsor; links to two different casino domains are not.
					$casino_links[ $label ]                       = $label;
					$casino_domains[ self::base_domain( $host ) ] = true;
				}
			} elseif ( ! $own && preg_match( self::rx( self::WORDS ), $words ) ) {
				$result[ $comment ? 'comment' : 'weak' ][ $label ] = $label;
			}
		}
		$result[ count( $own_spam ) >= 2 ? 'strong' : 'weak' ]       += $own_spam;
		$result[ count( $casino_domains ) >= 2 ? 'strong' : 'weak' ] += $casino_links;
		// A link already counted as strong (for example through its anchor text) is not repeated as weak.
		$result['weak'] = array_diff_key( $result['weak'], $result['strong'] );
		return array(
			'strong'  => array_values( $result['strong'] ),
			'weak'    => array_values( $result['weak'] ),
			'comment' => array_values( $result['comment'] ),
		);
	}

	/**
	 * Value of an HTML attribute from a tag's attribute string.
	 *
	 * @param string $attrs Attribute string of a tag.
	 * @param string $name  Attribute name.
	 * @return string Decoded value, or '' when absent.
	 */
	public static function attr( $attrs, $name ) {
		$re = '#(?:^|\s)' . preg_quote( $name, '#' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#i';
		if ( ! preg_match( $re, $attrs, $m ) ) {
			return '';
		}
		$value = '';
		for ( $i = 3; $i >= 1; $i-- ) {
			if ( isset( $m[ $i ] ) && '' !== $m[ $i ] ) {
				$value = $m[ $i ];
				break;
			}
		}
		return trim( html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Whether text holds a gambling word from a language other than the site's own.
	 *
	 * @param string $text Text.
	 * @param string $lang Site language.
	 * @return bool
	 */
	private static function intl_hit( $text, $lang ) {
		foreach ( self::INTL as $code => $pattern ) {
			if ( $code !== $lang && preg_match( '/' . $pattern . '/iu', $text ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Blocks hidden with CSS that contain spam text or spam links.
	 *
	 * @param string $html      HTML with scripts removed.
	 * @param string $home_host This site's host.
	 * @param string $lang      Site language.
	 * @return string[] Short excerpts of the hidden spam.
	 */
	public static function hidden_blocks( $html, $home_host, $lang ) {
		$found = array();
		$re    = '#<(div|p|span|section|font|li|ul|aside)\b[^>]*\bstyle\s*=\s*(["\'])([^"\']*)\2[^>]*>(.{0,4000}?)</\1\s*>#is';
		if ( ! preg_match_all( $re, $html, $m, PREG_SET_ORDER ) ) {
			return $found;
		}
		foreach ( $m as $block ) {
			$style = strtolower( preg_replace( '/\s+/', '', $block[3] ) );
			$hidden = preg_match( '/display:none|visibility:hidden|(?:^|;)(?:left|top|text-indent):-\d{3,}|font-size:0(?:px|em|rem|pt|%)?(?:;|$|!)/', $style )
				|| ( false !== strpos( $style, 'height:0' ) && false !== strpos( $style, 'overflow:hidden' ) && preg_match( '/(?:^|;)height:0(?:px)?(?:;|$|!)/', $style ) );
			if ( ! $hidden ) {
				continue;
			}
			$text  = self::text( $block[4] );
			$grade = self::grade( $text, $lang );
			$links = self::links( $block[4], $home_host, $lang );
			if ( $grade['planted'] || $links['strong'] || $links['weak'] ) {
				$excerpt = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 100 ) : substr( $text, 0, 100 );
				$found[] = $excerpt;
			}
			if ( count( $found ) >= 5 ) {
				break;
			}
		}
		return $found;
	}

	/**
	 * Analyse one fetched view of a page.
	 *
	 * @param string $html      Raw HTML.
	 * @param string $home_host This site's host.
	 * @param string $lang      Site language.
	 * @return array Analysis with keys strong (reasons), weak (reasons), terms, strong_links, kana, challenge, redirects.
	 */
	public static function analyse_page( $html, $home_host, $lang ) {
		$html  = self::utf8( $html );
		$clean = self::strip_code( $html );
		$text  = self::text( $clean );
		$out   = array(
			'strong'       => array(),
			'weak'         => array(),
			'terms'        => array(),
			'strong_links' => array(),
			'kana'         => self::count_kana( $text ),
			'challenge'    => (bool) preg_match( self::CHALLENGE, $html ),
			'redirects'    => self::script_redirects( $html, $home_host ),
		);

		$grade        = self::grade( $text, $lang );
		$out['terms'] = $grade['terms'];
		if ( 'strong' === $grade['level'] ) {
			/* translators: %s: comma-separated spam phrases. */
			$out['strong'][] = sprintf( __( 'Spam phrases in the visible page text: %s', 'weio-site-check' ), implode( ', ', array_slice( $grade['terms'], 0, 8 ) ) );
		} elseif ( 'weak' === $grade['level'] ) {
			/* translators: %s: comma-separated words. */
			$out['weak'][] = sprintf( __( 'Words often used by spam appear in the page text (may be legitimate): %s', 'weio-site-check' ), implode( ', ', array_slice( $grade['terms'], 0, 8 ) ) );
		}

		$hidden = self::hidden_blocks( $clean, $home_host, $lang );
		foreach ( $hidden as $excerpt ) {
			/* translators: %s: start of the hidden text. */
			$out['strong'][] = sprintf( __( 'Spam text hidden with CSS: "%s"', 'weio-site-check' ), $excerpt );
		}

		$links               = self::links( $clean, $home_host, $lang );
		$out['strong_links'] = $links['strong'];
		if ( $links['strong'] ) {
			/* translators: %s: list of links. */
			$out['strong'][] = sprintf( __( 'Links to spam pages: %s', 'weio-site-check' ), implode( ', ', array_slice( $links['strong'], 0, 5 ) ) );
		}
		if ( $links['weak'] ) {
			/* translators: %s: list of links. */
			$out['weak'][] = sprintf( __( 'Links that may point to gambling or pharmacy sites: %s', 'weio-site-check' ), implode( ', ', array_slice( $links['weak'], 0, 5 ) ) );
		}
		if ( $links['comment'] ) {
			/* translators: %s: list of links. */
			$out['weak'][] = sprintf( __( 'Spam links in visitor comments (delete the comments and check your comment moderation): %s', 'weio-site-check' ), implode( ', ', array_slice( $links['comment'], 0, 5 ) ) );
		}

		if ( preg_match( self::NDSW, $html ) ) {
			$out['strong'][] = __( 'A script matching a known malware loader ("ndsw") is in the page source.', 'weio-site-check' );
		}
		return $out;
	}

	/**
	 * Count Japanese kana characters.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function count_kana( $text ) {
		$n = preg_match_all( '/[\x{3040}-\x{309F}\x{30A0}-\x{30FF}]/u', $text );
		return $n ? (int) $n : 0;
	}

	/**
	 * Count Chinese, Japanese and Korean characters.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function count_cjk( $text ) {
		$n = preg_match_all( '/[\x{3040}-\x{30FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{AC00}-\x{D7AF}]/u', $text );
		return $n ? (int) $n : 0;
	}

	/**
	 * Off-site domains that a meta refresh or a JavaScript location change sends visitors to.
	 *
	 * @param string $html      Raw HTML.
	 * @param string $home_host This site's host.
	 * @return string[]
	 */
	public static function script_redirects( $html, $home_host ) {
		$targets = array();
		$res     = array(
			'#<meta[^>]+http-equiv\s*=\s*["\']?refresh[^>]*content\s*=\s*["\'][^"\']*url\s*=\s*["\']?\s*https?://([a-z0-9.-]+)#i',
			'#(?:window\.|document\.|top\.|self\.)?location(?:\.href)?\s*=\s*["\']https?://([a-z0-9.-]+)#i',
			'#location\.(?:replace|assign)\(\s*["\']https?://([a-z0-9.-]+)#i',
		);
		foreach ( $res as $re ) {
			if ( preg_match_all( $re, $html, $m ) ) {
				foreach ( $m[1] as $host ) {
					$host = strtolower( $host );
					if ( self::base_domain( $host ) !== self::base_domain( $home_host ) ) {
						$targets[ $host ] = $host;
					}
				}
			}
		}
		return array_values( $targets );
	}

	/**
	 * Classify one sitemap URL.
	 *
	 * @param string $url  URL from a sitemap.
	 * @param string $lang Site language.
	 * @return string 'strong', 'weak', 'cjk' or ''.
	 */
	public static function sitemap_url( $url, $lang ) {
		$parts = wp_parse_url( $url );
		$path  = ( is_array( $parts ) && isset( $parts['path'] ) ) ? $parts['path'] : '';
		$words = self::url_words( '', $path );
		if ( preg_match( self::rx( self::HARD ), $words )
			|| preg_match( self::rx( self::PHRASES ), $words )
			|| preg_match( self::rx( self::SITEMAP_SLOT ), $words )
			|| preg_match( '/\bcasinos?\b/iu', $words )
			|| self::intl_hit( $words, $lang ) ) {
			return 'strong';
		}
		if ( ! in_array( $lang, array( 'ja', 'zh', 'ko' ), true ) && self::count_cjk( $words ) >= 4 ) {
			return 'cjk';
		}
		if ( preg_match( self::rx( self::WORDS ), $words ) ) {
			return 'weak';
		}
		return '';
	}
}
