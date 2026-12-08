<?php
/**
 * Content check: rule engine that finds out-of-date, inconsistent and broken content.
 *
 * Facts are extracted from each post once (on save and by a background job) and stored
 * in post meta; verdicts are computed from those facts at view time, so time-based rules
 * ("the date has passed") stay correct without re-reading every post.
 *
 * @package Baken
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Editorial watchdog.
 */
class BAKEN_Watchdog {

	const FACTS         = '_baken_facts';
	const REVIEWED      = '_baken_reviewed';
	const IGNORE        = '_baken_ignore';
	const FACTS_VERSION = 13;
	const BATCH         = 100;
	const SYNC_LIMIT    = 400;
	const CACHE         = 'baken_check_results';
	const CURSOR        = 'baken_check_cursor';
	const CRON          = 'baken_check_batch';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_save' ), 20, 2 );
		add_action( 'transition_post_status', array( __CLASS__, 'flush' ) );
		add_action( self::CRON, array( __CLASS__, 'run_batch' ) );
		add_action( 'baken_daily_cleanup', array( __CLASS__, 'restart' ) );
		add_action( 'admin_post_baken_review', array( __CLASS__, 'handle_review' ) );
		add_action( 'admin_post_baken_ignore', array( __CLASS__, 'handle_ignore' ) );
		add_action( 'wp_ajax_baken_post_issues', array( __CLASS__, 'ajax_post_issues' ) );
	}

	// Rules.

	/**
	 * All rules. Add-ons can register more through the baken_check_rules filter.
	 *
	 * @return array id => array( label, severity, help, default ).
	 */
	public static function rules() {
		$rules = array(
			'title_past'      => array( __( 'Date in the title has passed', 'baken' ), 'important', __( 'The event or period named in the title is over, but the article still reads as an announcement.', 'baken' ), true ),
			'title_deadline'  => array( __( 'Deadline in the title has come', 'baken' ), 'check', __( 'Titles like "from January 1" or "until November 26": the date has come, check that the wording still fits.', 'baken' ), true ),
			'lead_event'      => array( __( 'Past event announced in the text', 'baken' ), 'important', __( 'The first paragraphs announce something "will happen" on a date that has passed.', 'baken' ), true ),
			'past_year'       => array( __( 'Past year in the future tense', 'baken' ), 'check', __( 'Phrases like "will open in 2025" after that year has ended.', 'baken' ), true ),
			'pending'         => array( __( 'Still waiting for information', 'baken' ), 'check', __( 'The text says details are "not yet announced" long after publication.', 'baken' ), true ),
			'stale_facts'     => array( __( 'Old prices, schedules or "this year"', 'baken' ), 'check', __( 'Content not edited for months that mentions prices, fees, opening hours, "this year" or "currently". These facts change first.', 'baken' ), true ),
			'stale_page'      => array( __( 'Not updated for a long time', 'baken' ), 'tip', __( 'Pages, and the posts you choose below, that have not been edited for months.', 'baken' ), true ),
			'count_list'      => array( __( 'Number does not match the list', 'baken' ), 'check', __( '"Five exceptions:" followed by a list of a different length.', 'baken' ), true ),
			'placeholder'     => array( __( 'Leftover draft note', 'baken' ), 'important', __( 'TODO, lorem ipsum, [insert link] and similar notes left in a published text.', 'baken' ), true ),
			'broken_link'     => array( __( 'Broken internal link', 'baken' ), 'important', __( 'A link to an article that is deleted, unpublished or does not exist.', 'baken' ), true ),
			'orphan'          => array( __( 'No links from other articles', 'baken' ), 'tip', __( 'No other article links here, so AI crawlers and search engines find it less easily.', 'baken' ), true ),
			'duplicate_title' => array( __( 'Same title as another article', 'baken' ), 'check', __( 'Two articles with one title confuse search engines and AI.', 'baken' ), true ),
			'spelling'        => array( __( 'Name spelled in different ways', 'baken' ), 'tip', __( 'The same name written with and without a space or hyphen. For AI these are different things.', 'baken' ), true ),
		);
		$out   = array();
		foreach ( $rules as $id => $r ) {
			$out[ $id ] = array(
				'label'    => $r[0],
				'severity' => $r[1],
				'help'     => $r[2],
				'default'  => $r[3],
			);
		}
		/**
		 * Filter the content check rules.
		 *
		 * @param array $out Rules keyed by id.
		 */
		return apply_filters( 'baken_check_rules', $out );
	}

	/**
	 * Severity labels, most serious first.
	 *
	 * @return array
	 */
	public static function severities() {
		return array(
			'important' => __( 'Important', 'baken' ),
			'check'     => __( 'Check', 'baken' ),
			'tip'       => __( 'Tip', 'baken' ),
		);
	}

	/**
	 * Is a rule turned on?
	 *
	 * @param string $id Rule id.
	 * @return bool
	 */
	public static function enabled( $id ) {
		$off = (array) BAKEN_Settings::get( 'check_rules_off' );
		return ! in_array( $id, $off, true );
	}

	// Language helpers.

	/**
	 * Month words to numbers (Russian genitive, English full and short).
	 *
	 * @return array
	 */
	private static function months() {
		return array(
			'января'     => 1,
			'февраля'    => 2,
			'марта'      => 3,
			'апреля'     => 4,
			'мая'        => 5,
			'июня'       => 6,
			'июля'       => 7,
			'августа'    => 8,
			'сентября'   => 9,
			'октября'    => 10,
			'ноября'     => 11,
			'декабря'    => 12,
			'january'    => 1,
			'february'   => 2,
			'march'      => 3,
			'april'      => 4,
			'may'        => 5,
			'june'       => 6,
			'july'       => 7,
			'august'     => 8,
			'september'  => 9,
			'october'    => 10,
			'november'   => 11,
			'december'   => 12,
			'jan'        => 1,
			'feb'        => 2,
			'mar'        => 3,
			'apr'        => 4,
			'jun'        => 6,
			'jul'        => 7,
			'aug'        => 8,
			'sep'        => 9,
			'sept'       => 9,
			'oct'        => 10,
			'nov'        => 11,
			'dec'        => 12,
			'enero'      => 1,
			'febrero'    => 2,
			'marzo'      => 3,
			'abril'      => 4,
			'mayo'       => 5,
			'junio'      => 6,
			'julio'      => 7,
			'agosto'     => 8,
			'septiembre' => 9,
			'setiembre'  => 9,
			'octubre'    => 10,
			'noviembre'  => 11,
			'diciembre'  => 12,
		);
	}

	/**
	 * Lower-case a string safely.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function lower( $s ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $s, 'UTF-8' ) : strtolower( (string) $s );
	}

	/**
	 * Dates in a text with their byte offsets and whether they read as a deadline ("from", "until").
	 *
	 * @param string $text      Text.
	 * @param int    $published Publication timestamp, to guess the year.
	 * @return array List of array( ts, offset, deadline ).
	 */
	public static function find_dates( $text, $published ) {
		$months = self::months();
		$names  = implode( '|', array_keys( $months ) );
		$low    = self::lower( $text );
		$found  = array();

		// Day first: 24 ноября, 1–3 декабря, 27-28 November.
		// Spanish adds "de": 24 de noviembre, del 1 al 3 de diciembre de 2026.
		if ( preg_match_all( '/(?<![\d.,])(\d{1,2})(?:\s*(?:[–\-]|al|a)\s*(\d{1,2}))?\s+(?:de\s+)?(' . $names . ')\.?(?:\s+(?:de\s+)?(20\d\d))?(?![a-zа-яёáéíóúñ])/u', $low, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m as $hit ) {
				$found[] = array( (int) ( isset( $hit[2] ) && '' !== $hit[2][0] && -1 !== $hit[2][1] ? $hit[2][0] : $hit[1][0] ), $months[ $hit[3][0] ], isset( $hit[4] ) && -1 !== $hit[4][1] ? (int) $hit[4][0] : 0, $hit[0][1] );
			}
		}
		// Month first: November 27, Dec 1-3, 2026.
		if ( preg_match_all( '/(?<![a-zа-яё])(' . $names . ')\.?\s+(\d{1,2})(?:\s*[–\-]\s*(\d{1,2}))?(?:,?\s+(20\d\d))?(?!\d)/u', $low, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m as $hit ) {
				$found[] = array( (int) ( isset( $hit[3] ) && '' !== $hit[3][0] && -1 !== $hit[3][1] ? $hit[3][0] : $hit[2][0] ), $months[ $hit[1][0] ], isset( $hit[4] ) && -1 !== $hit[4][1] ? (int) $hit[4][0] : 0, $hit[0][1] );
			}
		}
		// Numeric with year: 24.11.2026.
		if ( preg_match_all( '/(?<![\d.])(\d{1,2})\.(\d{1,2})\.(20\d\d)(?!\d)/', $low, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m as $hit ) {
				$found[] = array( (int) $hit[1][0], (int) $hit[2][0], (int) $hit[3][0], $hit[0][1] );
			}
		}

		$pub_year = (int) wp_date( 'Y', $published );
		$out      = array();
		foreach ( $found as $f ) {
			list( $day, $month, $year, $offset ) = $f;
			if ( $month < 1 || $month > 12 || $day < 1 || $day > 31 ) {
				continue;
			}
			$explicit = $year > 0;
			$year     = $explicit ? $year : $pub_year;
			$ts       = self::day_end( $year, $month, $day );
			if ( ! $explicit && $ts < $published - 60 * DAY_IN_SECONDS ) {
				$ts = self::day_end( $year + 1, $month, $day );
			}
			$before   = self::cut_bytes( $low, $offset - 30, min( 30, $offset ) );
			$deadline = (bool) preg_match( '/(?:^|\s)(?:с|со|до|по|from|until|till|by|since|starting|desde|hasta|a partir del?|antes del?)\s*$/u', $before );
			$out[]    = array( $ts, $offset, $deadline );
		}
		return $out;
	}

	/**
	 * End of a calendar day in the site's time zone.
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @param int $day   Day.
	 * @return int
	 */
	private static function day_end( $year, $month, $day ) {
		$day  = min( $day, (int) gmdate( 't', gmmktime( 0, 0, 0, $month, 1, $year ) ) );
		$date = date_create_immutable( sprintf( '%04d-%02d-%02d 23:59:59', $year, $month, $day ), wp_timezone() );
		return $date ? $date->getTimestamp() : 0;
	}

	/**
	 * Cut a piece of a UTF-8 string by byte offsets without breaking characters.
	 *
	 * @param string $s      Text.
	 * @param int    $start  Byte offset.
	 * @param int    $length Bytes.
	 * @return string
	 */
	private static function cut_bytes( $s, $start, $length ) {
		$start = max( 0, (int) $start );
		if ( function_exists( 'mb_strcut' ) ) {
			return mb_strcut( $s, $start, $length, 'UTF-8' );
		}
		return (string) iconv( 'UTF-8', 'UTF-8//IGNORE', substr( $s, $start, $length ) );
	}

	/**
	 * A short piece of text around a byte offset, cut on word boundaries.
	 *
	 * @param string $text   Text.
	 * @param int    $offset Byte offset.
	 * @param int    $radius Characters around.
	 * @return string
	 */
	private static function snippet( $text, $offset, $radius = 90 ) {
		$start = max( 0, $offset - $radius * 2 );
		$piece = self::cut_bytes( $text, $start, $radius * 4 );
		$end   = $start + strlen( $piece ) < strlen( $text );
		$piece = trim( $piece );
		if ( $start > 0 ) {
			// Drop a word cut in half at the start.
			$piece = preg_replace( '/^\S*\s/u', '', $piece );
		}
		if ( $end ) {
			// Drop a word cut in half at the end.
			$piece = preg_replace( '/\s\S*$/u', '', (string) $piece );
		}
		$piece = preg_replace( '/\s+/u', ' ', (string) $piece );
		return ( $start > 0 ? '…' : '' ) . trim( (string) $piece ) . ( $end ? '…' : '' );
	}

	/**
	 * The sentence that holds a byte offset.
	 *
	 * @param string $text Text.
	 * @param int    $pos  Byte offset.
	 * @return string
	 */
	private static function sentence( $text, $pos ) {
		$start = 0;
		if ( preg_match_all( '/[.!?…]\s/u', substr( $text, 0, $pos ), $m, PREG_OFFSET_CAPTURE ) ) {
			$last  = end( $m[0] );
			$start = $last[1] + strlen( $last[0] );
		}
		$end = preg_match( '/[.!?…](\s|$)/u', $text, $mm, PREG_OFFSET_CAPTURE, $pos ) ? $mm[0][1] + 1 : strlen( $text );
		$s   = trim( preg_replace( '/\s+/u', ' ', substr( $text, $start, $end - $start ) ) );
		return function_exists( 'mb_strimwidth' ) ? mb_strimwidth( $s, 0, 240, '…' ) : substr( $s, 0, 240 );
	}

	/**
	 * Default "still pending" phrases plus the user's own.
	 *
	 * @return string[]
	 */
	public static function pending_phrases() {
		$phrases = array( 'пока не сообщ', 'пока не назва', 'пока не опубликова', 'пока не объяви', 'пока не уточн', 'пока неизвестно', 'пока не известно', 'объявят позже', 'сообщат позже', 'обещает объявить', 'обещают объявить', 'сроки не названы', 'сроки пока не', 'решение ожидается', 'подробности позже', 'подробности будут', 'not yet announced', 'not been announced', 'will be announced', 'yet to be announced', 'details to follow', 'not yet disclosed', 'to be confirmed', 'tba', 'tbc', 'aún no se ha anunciado', 'todavía no se ha anunciado', 'aún no se ha confirmado', 'aún no se conoce', 'todavía no se conoce', 'se dará a conocer', 'se darán a conocer', 'por confirmar', 'por definir', 'aún sin fecha', 'se anunciará', 'se anunciarán' );
		$custom  = preg_split( '/\r\n|\r|\n/', (string) BAKEN_Settings::get( 'check_phrases' ) );
		foreach ( $custom as $c ) {
			$c = trim( self::lower( $c ) );
			if ( '' !== $c ) {
				$phrases[] = $c;
			}
		}
		/**
		 * Filter the phrases that mark information as still pending.
		 *
		 * @param string[] $phrases Lower-case fragments.
		 */
		return array_values( array_unique( apply_filters( 'baken_pending_phrases', $phrases ) ) );
	}

	// Fact extraction.

	/**
	 * Read one post and store what the rules need.
	 *
	 * @param WP_Post $post Post.
	 * @return array Facts.
	 */
	public static function extract( $post ) {
		$published = (int) get_post_time( 'U', true, $post );
		$html      = do_blocks( (string) $post->post_content );
		$html      = strip_shortcodes( $html );
		$text      = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( str_replace( array( '</p>', '</li>', '</h2>', '</h3>', '<br' ), array( "</p>\n", "</li>\n", "</h2>\n", "</h3>\n", "\n<br" ), $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
		$low       = self::lower( $text );
		$title     = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
		$facts     = array(
			'v'       => self::FACTS_VERSION,
			'm'       => (string) $post->post_modified_gmt,
			'type'    => $post->post_type,
			'pub'     => $published,
			'title'   => $title,
			'tdates'  => array(),
			'lead'    => array(),
			'years'   => array(),
			'pending' => array(),
			'count'   => array(),
			'holder'  => array(),
			'links'   => array(),
			'pairs'   => array(),
			'singles' => array(),
			'cats'    => array(),
			'timely'  => array(),
		);
		if ( is_object_in_taxonomy( $post->post_type, 'category' ) ) {
			$facts['cats'] = array_map( 'intval', wp_get_post_categories( $post->ID ) );
		}

		// Title dates.
		foreach ( self::find_dates( $title, $published ) as $d ) {
			$facts['tdates'][] = array( $d[0], $d[2] ? 1 : 0 );
		}

		// Lead: first two paragraphs.
		$paras = array();
		if ( preg_match_all( '/<p\b[^>]*>(.*?)<\/p>/is', $html, $pm ) ) {
			foreach ( $pm[1] as $p ) {
				$p = trim( html_entity_decode( wp_strip_all_tags( $p ), ENT_QUOTES, 'UTF-8' ) );
				if ( '' !== $p ) {
					$paras[] = $p;
				}
				if ( count( $paras ) >= 2 ) {
					break;
				}
			}
		}
		$lead     = implode( ' ', $paras );
		$lead_low = self::lower( $lead );
		$future   = '/(пройд[её]т|пройдут|состоится|состоятся|откро[её]тся|откро[еюё]т|откроют|проведут|открываются|начн[её]тся|начнут|начнутся|запустят|заработа[её]т|вступ[ия]т в силу|стартует|стартуют|продлится|будет работать|will take place|will be held|will open|will start|will begin|is scheduled|are scheduled|takes place on|se llevará a cabo|se realizará|se celebrará|tendrá lugar|abrirá|abrirán|iniciará|comenzará|empezará|arrancará|entrará en vigor|se inaugurará|estará abiert)/u';
		foreach ( self::find_dates( $lead, $published ) as $d ) {
			$window = self::cut_bytes( $lead_low, $d[1] - 110, 220 );
			if ( preg_match( $future, $window ) ) {
				$facts['lead'][] = array( $d[0], self::snippet( $lead, $d[1], 70 ) );
			}
		}

		// Past year in the future tense.
		if ( preg_match_all( '/(?<![\p{L}])(?:в|к|до|in|by|en|para|hacia)\s+(?:el\s+)?(20\d\d)(?:\s+год[ау]?|\b)/u', $low, $ym, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			foreach ( $ym as $hit ) {
				$window = self::cut_bytes( $low, $hit[0][1] - 90, 200 );
				if ( preg_match( '/(откро|запуст|построят|появит|начн|заверш|введут|планиру|will\b|is expected|are expected|plans? to|abrirá|construirá|lanzará|se espera|planea|estará list|entrará en|iniciará|concluirá)/u', $window ) ) {
					$facts['years'][] = array( (int) $hit[1][0], self::sentence( $text, $hit[0][1] ) );
				}
			}
		}

		// Still pending.
		foreach ( self::pending_phrases() as $phrase ) {
			$pos = preg_match( '/(?<![a-zа-яё])' . preg_quote( $phrase, '/' ) . '/u', $low, $mm, PREG_OFFSET_CAPTURE ) ? $mm[0][1] : false;
			if ( false !== $pos ) {
				$facts['pending'] = array( self::sentence( $text, $pos ) );
				break;
			}
		}

		// Facts that go out of date: prices, schedules, "this year", "currently".
		if ( preg_match( '/' . self::timely_pattern() . '/iu', $low, $tm, PREG_OFFSET_CAPTURE ) ) {
			$facts['timely'] = array( self::sentence( $text, $tm[0][1] ) );
		}

		// Number vs list.
		$facts['count'] = self::check_counts( $html );

		// Placeholders. TODO, TBD and FIXME only in capitals: "todo" is a common Spanish word.
		$holders = array();
		if ( preg_match_all( '/(?<![\p{L}])(?:TODO|TBD|FIXME)(?![\p{L}])/u', $text, $hm, PREG_OFFSET_CAPTURE ) ) {
			$holders = array_merge( $holders, $hm[0] );
		}
		if ( preg_match_all( '/lorem ipsum|\[(?:вставить|ссылка|фото|добавить|insert|link|add|añadir|agregar|enlace|insertar)[^\]]{0,40}\]|\((?:уточнить|проверить|ссылка|verificar|pendiente)\)|ссылка будет|link to come/iu', $text, $hm, PREG_OFFSET_CAPTURE ) ) {
			$holders = array_merge( $holders, $hm[0] );
		}
		foreach ( array_slice( $holders, 0, 3 ) as $h ) {
			$facts['holder'][] = self::snippet( $text, $h[1], 50 );
		}

		// Internal links.
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( preg_match_all( '/<a\s[^>]*href=["\']([^"\'#]+)[^"\']*["\'][^>]*>(.*?)<\/a>/is', $html, $lm, PREG_SET_ORDER ) ) {
			$seen = array();
			foreach ( $lm as $l ) {
				$href = trim( html_entity_decode( $l[1], ENT_QUOTES ) );
				$host = wp_parse_url( $href, PHP_URL_HOST );
				$ext  = 0;
				if ( $host && strtolower( $host ) !== strtolower( (string) $home ) ) {
					// Another host of the same domain (www.example.com for blog.example.com) may show the blog too.
					if ( self::base_domain( $host ) !== self::base_domain( (string) $home ) ) {
						continue;
					}
					$ext = 1;
				}
				if ( ! $host && 0 !== strpos( $href, '/' ) ) {
					continue;
				}
				$path = (string) wp_parse_url( $href, PHP_URL_PATH );
				if ( '' === $path || '/' === $path || preg_match( '#^/(wp-content|wp-admin|wp-includes|feed)/|\.[a-z0-9]{2,5}$#i', $path ) || isset( $seen[ $path ] ) ) {
					continue;
				}
				$seen[ $path ]    = true;
				$facts['links'][] = array( $path, $ext ? 0 : url_to_postid( home_url( $path ) ), wp_strip_all_tags( $l[2] ), $ext );
				if ( count( $facts['links'] ) >= 60 ) {
					break;
				}
			}
		}

		// Name forms for the spelling rule: runs of capitalised words, every adjacent pair.
		$blocks = str_replace( array( '</p>', '</li>', '</h2>', '</h3>', '</h4>', '</td>', '<br' ), array( "</p>\n", "</li>\n", "</h2>\n", "</h3>\n", "</h4>\n", "</td>\n", "\n<br" ), $html );
		$source = $title . "\n" . preg_replace( '/[ \t\x{00A0}]+/u', ' ', html_entity_decode( wp_strip_all_tags( $blocks ), ENT_QUOTES, 'UTF-8' ) );
		if ( preg_match_all( '/(?<![\p{L}-])\p{Lu}\p{Ll}+(?:[ \-]\p{Lu}\p{Ll}+)*(?![\p{L}-])/u', $source, $runs ) ) {
			foreach ( $runs[0] as $run ) {
				$parts = preg_split( '/([ \-])/u', $run, -1, PREG_SPLIT_DELIM_CAPTURE );
				$words = count( $parts );
				for ( $i = 0; $i + 2 < $words; $i += 2 ) {
					$surface = $parts[ $i ] . $parts[ $i + 1 ] . $parts[ $i + 2 ];
					$key     = self::lower( $parts[ $i ] . $parts[ $i + 2 ] );
					if ( count( $facts['pairs'] ) < 200 || isset( $facts['pairs'][ $key ] ) ) {
						$facts['pairs'][ $key ][ $surface ] = ( $facts['pairs'][ $key ][ $surface ] ?? 0 ) + 1;
					}
				}
				if ( 1 === $words ) {
					$len = function_exists( 'mb_strlen' ) ? mb_strlen( $run ) : strlen( $run );
					$key = self::lower( $run );
					if ( $len >= 6 && $len <= 24 && ( count( $facts['singles'] ) < 300 || isset( $facts['singles'][ $key ] ) ) ) {
						$facts['singles'][ $key ][ $run ] = ( $facts['singles'][ $key ][ $run ] ?? 0 ) + 1;
					}
				}
			}
		}

		update_post_meta( $post->ID, self::FACTS, $facts );
		return $facts;
	}

	/**
	 * Find "N things:" followed by a real list (ul/ol) with a different number of items.
	 * Lists written inline in a sentence are not checked: their items cannot be counted reliably.
	 *
	 * @param string $html Post HTML.
	 * @return array List of array( stated, actual, snippet ).
	 */
	private static function check_counts( $html ) {
		$words = array(
			'два'    => 2,
			'две'    => 2,
			'три'    => 3,
			'четыре' => 4,
			'пять'   => 5,
			'шесть'  => 6,
			'семь'   => 7,
			'восемь' => 8,
			'девять' => 9,
			'десять' => 10,
			'two'    => 2,
			'three'  => 3,
			'four'   => 4,
			'five'   => 5,
			'six'    => 6,
			'seven'  => 7,
			'eight'  => 8,
			'nine'   => 9,
			'ten'    => 10,
			'dos'    => 2,
			'tres'   => 3,
			'cuatro' => 4,
			'cinco'  => 5,
			'seis'   => 6,
			'siete'  => 7,
			'ocho'   => 8,
			'nueve'  => 9,
			'diez'   => 10,
		);
		$num   = '(\d{1,2}|' . implode( '|', array_keys( $words ) ) . ')';
		$toint = function ( $v ) use ( $words ) {
			$v = self::lower( $v );
			return isset( $words[ $v ] ) ? $words[ $v ] : (int) $v;
		};
		$out   = array();

		// "N things:" at the end of a paragraph, followed by a list.
		if ( preg_match_all( '/<p\b[^>]*>((?:(?!<\/p>).)*?)<\/p>\s*(?:<!--[^>]*-->\s*)*<(ul|ol)\b[^>]*>(.*?)<\/\2>/is', $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $hit ) {
				$lead = trim( html_entity_decode( wp_strip_all_tags( $hit[1] ), ENT_QUOTES, 'UTF-8' ) );
				if ( ! preg_match( '/(?:^|[\s(«"—-])' . $num . '\s+((?:[^\s:.!?,;]+\s+){0,5}?[^\s:.!?,;]+)\s*:\s*$/iu', $lead, $nm, PREG_OFFSET_CAPTURE ) ) {
					continue;
				}
				if ( ! self::is_count( $lead, $nm[1][1], $nm[2][0] ) ) {
					continue;
				}
				$stated = $toint( $nm[1][0] );
				$actual = substr_count( strtolower( preg_replace( '/<(ul|ol)\b[^>]*>.*?<\/\1>/is', '', $hit[3] ) ), '<li' );
				// A miscount is off by one or two ("five tips" and four of them). A bigger gap
				// usually means the list shows only examples ("15 stops: temples, markets, hotels").
				if ( $stated >= 2 && $stated <= 15 && $actual >= 2 && $stated !== $actual && abs( $stated - $actual ) <= 2 ) {
					$out[] = array( $stated, $actual, self::cut( $lead ) );
				}
			}
		}

		return array_slice( $out, 0, 5 );
	}

	/**
	 * Whether a number in "N words:" is a count of what follows, and not a label
	 * ("article 10", "step 3", "Regla 3 son…") or a quantity of time or money.
	 *
	 * @param string $text   Text that holds the number.
	 * @param int    $offset Byte offset of the number.
	 * @param string $after  Words between the number and the colon.
	 * @return bool
	 */
	private static function is_count( $text, $offset, $after ) {
		$before = self::lower( trim( self::cut_bytes( $text, $offset - 40, min( 40, $offset ) ) ) );
		$prev   = preg_match( '/([\p{L}№.]+)\s*$/u', $before, $pm ) ? $pm[1] : '';
		$labels = array( 'статье', 'статья', 'статьи', 'пункт', 'пункта', 'пункте', 'шаг', 'шага', 'этап', 'правило', 'часть', 'глава', 'номер', '№', 'вариант', 'уровень', 'article', 'section', 'step', 'rule', 'part', 'chapter', 'level', 'option', 'no.', 'number', 'artículo', 'articulo', 'paso', 'regla', 'punto', 'parte', 'capítulo', 'nivel', 'opción', 'bloque', 'número', 'tip', 'consejo', 'error', 'clave' );
		if ( in_array( $prev, $labels, true ) ) {
			return false;
		}
		$first = self::lower( strtok( trim( $after ), " \t" ) );
		$skip  = array( 'a', 'al', 'to', 'до', 'по', '–', '-', 'hasta', 'through', 'год', 'года', 'лет', 'процент', 'процентов', '%', 'это', '—', 'year', 'years', 'percent', 'is', 'are', 'was', 'were', 'of', 'año', 'años', 'por', 'son', 'es', 'fue', 'eran', 'era', 'de', 'del', 'la', 'el', 'los', 'las', 'en', 'y', 'que', 'и', 'в', 'на', 'из' );
		if ( in_array( $first, $skip, true ) ) {
			return false;
		}
		// A date such as 18 November or 5 de mayo is not a count.
		return ! preg_match( '/^(январ|феврал|март|апрел|ма[яй]|июн|июл|август|сентябр|октябр|ноябр|декабр|jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec|enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre)/u', $first );
	}

	/**
	 * Trim long text for display.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function cut( $s ) {
		$s = trim( preg_replace( '/\s+/u', ' ', $s ) );
		return function_exists( 'mb_strimwidth' ) ? mb_strimwidth( $s, 0, 200, '…' ) : substr( $s, 0, 200 );
	}

	// Processing.

	/**
	 * Words that point to facts which go out of date: prices, fees, schedules, "this year".
	 *
	 * @return string Regex body (lower case, Unicode).
	 */
	private static function timely_pattern() {
		$e     = '(?!\p{L})';
		$words = array(
			// Russian.
			'цен[аыеуой]' . $e,
			'стоимост',
			'тариф',
			'расписани',
			'часы работы',
			'в этом году',
			'в текущем году',
			'в нынешнем году',
			'на данный момент',
			'на сегодняшний день',
			'по состоянию на',
			'курс (?:бата|рубля|доллара|евро)',
			// English.
			'prices?' . $e,
			'costs?' . $e,
			'fees?' . $e,
			'opening hours',
			'schedules?' . $e,
			'this year',
			'currently',
			'as of today',
			'at the moment',
			'exchange rate',
			// Spanish.
			'precios?' . $e,
			'costos?' . $e,
			'tarifas?' . $e,
			'horarios?' . $e,
			'este año',
			'actualmente',
			'hoy en día',
			'tipo de cambio',
			// Amounts of money.
			'\d[\d\s.,]*\s?(?:₽|руб|бат|baht|thb|usd|eur|€|\$|mxn|pesos|dollars?|euros?)',
			'(?:\$|€|฿)\s?\d',
		);
		return '(?<![\\p{L}])(?:' . implode( '|', $words ) . ')';
	}

	/**
	 * Whether a post is checked for age ("not updated for a long time").
	 *
	 * @param array $f Facts.
	 * @return bool
	 */
	private static function age_checked( $f ) {
		if ( 'page' === $f['type'] ) {
			return true;
		}
		$scope = BAKEN_Settings::get( 'check_age_scope' );
		if ( 'all' === $scope ) {
			return true;
		}
		if ( 'cats' === $scope ) {
			return (bool) array_intersect( (array) ( $f['cats'] ?? array() ), array_map( 'intval', (array) BAKEN_Settings::get( 'check_age_cats' ) ) );
		}
		return false;
	}

	/**
	 * Post types under check.
	 *
	 * @return string[]
	 */
	public static function types() {
		$types = (array) BAKEN_Settings::get( 'check_post_types' );
		if ( ! $types ) {
			$types = (array) BAKEN_Settings::get( 'llms_post_types' );
		}
		return $types ? $types : array( 'post', 'page' );
	}

	/**
	 * Re-read a post when it is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'publish' !== $post->post_status || ! in_array( $post->post_type, self::types(), true ) ) {
			return;
		}
		self::extract( $post );
		self::flush();
	}

	/**
	 * Drop cached verdicts.
	 */
	public static function flush() {
		delete_transient( self::CACHE );
	}

	/**
	 * Start a new background pass over all posts.
	 */
	public static function restart() {
		update_option( self::CURSOR, 0, false );
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 30, self::CRON );
		}
	}

	/**
	 * Process the next batch of posts; reschedules itself until done.
	 *
	 * @return bool True when the pass is complete.
	 */
	public static function run_batch() {
		global $wpdb;
		$cursor = (int) get_option( self::CURSOR, 0 );
		$types  = self::types();
		$in     = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) AND ID > %d ORDER BY ID ASC LIMIT %d",
				array_merge( $types, array( $cursor, self::BATCH ) )
			)
		);
		// phpcs:enable
		if ( ! $ids ) {
			update_option( self::CURSOR, -1, false );
			self::flush();
			return true;
		}
		update_meta_cache( 'post', $ids );
		foreach ( $ids as $id ) {
			$post  = get_post( $id );
			$facts = get_post_meta( $id, self::FACTS, true );
			if ( ! is_array( $facts ) || self::FACTS_VERSION !== (int) ( $facts['v'] ?? 0 ) || (string) ( $facts['m'] ?? '' ) !== (string) $post->post_modified_gmt ) {
				self::extract( $post );
			}
		}
		update_option( self::CURSOR, (int) end( $ids ), false );
		self::flush();
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + 20, self::CRON );
		}
		return false;
	}

	/**
	 * Progress of the background pass.
	 *
	 * @return array{done: int, total: int, complete: bool}
	 */
	public static function progress() {
		$total = 0;
		foreach ( self::types() as $t ) {
			$c      = wp_count_posts( $t );
			$total += isset( $c->publish ) ? (int) $c->publish : 0;
		}
		$cursor = (int) get_option( self::CURSOR, 0 );
		if ( -1 === $cursor ) {
			return array(
				'done'     => $total,
				'total'    => $total,
				'complete' => true,
			);
		}
		global $wpdb;
		$types = self::types();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$done = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) AND ID <= %d", array_merge( $types, array( $cursor ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		// phpcs:enable
		return array(
			'done'     => $done,
			'total'    => $total,
			'complete' => false,
		);
	}

	/**
	 * Make sure results exist: small sites are processed right away, large ones in the background.
	 */
	public static function ensure() {
		$p = self::progress();
		if ( $p['complete'] ) {
			return;
		}
		if ( $p['total'] - $p['done'] <= self::SYNC_LIMIT ) {
			while ( ! self::run_batch() ) {
				// Keep going until the pass completes.
				continue;
			}
			wp_clear_scheduled_hook( self::CRON );
		} elseif ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time(), self::CRON );
		}
	}

	// Verdicts.

	/**
	 * All issues on the site (cached for 6 hours).
	 *
	 * @param bool $force Rebuild.
	 * @return array List of issues: id, rule, severity, detail, date.
	 */
	public static function issues( $force = false ) {
		$cached = get_transient( self::CACHE );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}

		$ids = get_posts(
			array(
				'post_type'      => self::types(),
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		update_meta_cache( 'post', $ids );

		$all = array();
		foreach ( $ids as $id ) {
			$f = get_post_meta( $id, self::FACTS, true );
			if ( is_array( $f ) ) {
				$all[ $id ] = $f;
			}
		}

		$issues = self::evaluate( $all );
		set_transient( self::CACHE, $issues, 6 * HOUR_IN_SECONDS );
		return $issues;
	}

	/**
	 * Turn stored facts into issues.
	 *
	 * @param array $all post_id => facts.
	 * @return array
	 */
	public static function evaluate( $all ) {
		$now     = time();
		$rules   = self::rules();
		$issues  = array();
		$pdays   = (int) BAKEN_Settings::get( 'check_pending_days' );
		$smonths = (int) BAKEN_Settings::get( 'check_stale_months' );
		$year    = (int) wp_date( 'Y' );
		$inbound = array();
		$titles  = array();
		$pairs   = array();
		$singles = array();

		foreach ( $all as $id => $f ) {
			foreach ( $f['links'] as $l ) {
				$to = self::link_target( $l );
				if ( $to && $to !== (int) $id ) {
					$inbound[ $to ] = true;
				}
			}
			$titles[ self::lower( trim( $f['title'] ) ) ][] = $id;
			foreach ( $f['pairs'] as $k => $forms ) {
				foreach ( $forms as $form => $n ) {
					$pairs[ $k ][ $form ][ $id ] = true;
				}
			}
			foreach ( $f['singles'] as $k => $forms ) {
				foreach ( $forms as $form => $n ) {
					$singles[ $k ][ $form ][ $id ] = true;
				}
			}
		}

		$mounts = self::detect_mounts( $all );

		$add = function ( $id, $rule, $detail, $date ) use ( &$issues, $rules ) {
			if ( ! isset( $rules[ $rule ] ) || ! self::enabled( $rule ) ) {
				return;
			}
			$issues[] = array(
				'id'       => (int) $id,
				'rule'     => $rule,
				'severity' => $rules[ $rule ]['severity'],
				'detail'   => $detail,
				'date'     => (int) $date,
			);
		};

		foreach ( $all as $id => $f ) {
			$pub = (int) $f['pub'];

			// Title dates: event or deadline.
			if ( $f['tdates'] ) {
				$events    = array_filter(
					$f['tdates'],
					function ( $d ) {
						return ! $d[1];
					}
				);
				$deadlines = array_filter(
					$f['tdates'],
					function ( $d ) {
						return (bool) $d[1];
					}
				);
				if ( $events && max( array_column( $events, 0 ) ) < $now ) {
					$add( $id, 'title_past', wp_date( get_option( 'date_format' ), max( array_column( $events, 0 ) ) ), $pub );
				} elseif ( ! $events && $deadlines && max( array_column( $deadlines, 0 ) ) < $now ) {
					$add( $id, 'title_deadline', wp_date( get_option( 'date_format' ), max( array_column( $deadlines, 0 ) ) ), $pub );
				}
			}

			foreach ( $f['lead'] as $l ) {
				if ( $l[0] < $now ) {
					$add( $id, 'lead_event', $l[1], $pub );
					break;
				}
			}
			foreach ( $f['years'] as $y ) {
				if ( $y[0] < $year ) {
					$add( $id, 'past_year', $y[1], $pub );
					break;
				}
			}
			if ( $f['pending'] && $now - $pub > $pdays * DAY_IN_SECONDS ) {
				$add( $id, 'pending', $f['pending'][0], $pub );
			}
			if ( self::age_checked( $f ) ) {
				$mod = strtotime( $f['m'] . ' UTC' );
				if ( $mod && $now - $mod > $smonths * 30 * DAY_IN_SECONDS ) {
					$when = wp_date( get_option( 'date_format' ), $mod );
					if ( ! empty( $f['timely'] ) && self::enabled( 'stale_facts' ) ) {
						/* translators: 1: date, 2: quoted text. */
						$add( $id, 'stale_facts', sprintf( __( 'Last edited %1$s: "%2$s"', 'baken' ), $when, $f['timely'][0] ), $pub );
					} else {
						/* translators: %s: date. */
						$add( $id, 'stale_page', sprintf( __( 'Last edited %s', 'baken' ), $when ), $pub );
					}
				}
			}
			foreach ( $f['count'] as $c ) {
				/* translators: 1: number in the text, 2: number of list items, 3: quoted text. */
				$add( $id, 'count_list', sprintf( __( 'The text says %1$d, the list has %2$d: "%3$s"', 'baken' ), $c[0], $c[1], $c[2] ), $pub );
			}
			foreach ( $f['holder'] as $h ) {
				$add( $id, 'placeholder', $h, $pub );
				break;
			}
			$broken = array();
			foreach ( $f['links'] as $l ) {
				$problem = self::link_problem( $l, $mounts );
				if ( $problem ) {
					$broken[] = $problem;
				}
			}
			if ( 1 === count( $broken ) ) {
				$add( $id, 'broken_link', $broken[0], $pub );
			} elseif ( $broken ) {
				/* translators: 1: number of broken links, 2: the first ones. */
				$add( $id, 'broken_link', sprintf( __( '%1$d broken links. %2$s', 'baken' ), count( $broken ), implode( '; ', array_slice( $broken, 0, 3 ) ) . ( count( $broken ) > 3 ? '…' : '' ) ), $pub );
			}
			if ( empty( $inbound[ $id ] ) && 'post' === $f['type'] && $now - $pub > 7 * DAY_IN_SECONDS ) {
				$add( $id, 'orphan', __( 'No other article on the site links to this one.', 'baken' ), $pub );
			}
		}

		// Duplicate titles.
		foreach ( $titles as $group ) {
			if ( count( $group ) > 1 ) {
				foreach ( $group as $id ) {
					$others = array_diff( $group, array( $id ) );
					/* translators: %s: list of article IDs. */
					$add( $id, 'duplicate_title', sprintf( __( 'Same title as article ID %s', 'baken' ), implode( ', ', $others ) ), $all[ $id ]['pub'] );
				}
			}
		}

		// Spelling variants: "Банг Тао" vs "Бангтао" vs "Банг-Тао".
		foreach ( $pairs as $key => $forms ) {
			$variants = $forms;
			if ( isset( $singles[ $key ] ) ) {
				$variants = array_merge( $variants, $singles[ $key ] );
			}
			if ( count( $variants ) < 2 ) {
				continue;
			}
			$counts = array();
			foreach ( $variants as $form => $posts ) {
				$counts[ $form ] = count( $posts );
			}
			arsort( $counts );
			$main = array_key_first( $counts );
			foreach ( $variants as $form => $posts ) {
				if ( $form === $main ) {
					continue;
				}
				foreach ( array_keys( $posts ) as $id ) {
					/* translators: 1: rare spelling, 2: common spelling, 3: number of articles. */
					$add( $id, 'spelling', sprintf( __( '"%1$s" here, but "%2$s" in %3$d other articles', 'baken' ), $form, $main, $counts[ $main ] ), $all[ $id ]['pub'] );
				}
			}
		}

		// Remove reviewed and ignored.
		$issues = array_values(
			array_filter(
				$issues,
				function ( $it ) use ( $all ) {
					$f        = $all[ $it['id'] ];
					$reviewed = (int) get_post_meta( $it['id'], self::REVIEWED, true );
					$mod      = strtotime( $f['m'] . ' UTC' );
					if ( $reviewed && $reviewed >= $mod ) {
						return false;
					}
					return ! in_array( $it['rule'], (array) get_post_meta( $it['id'], self::IGNORE, true ), true );
				}
			)
		);

		$order = array_flip( array_keys( self::severities() ) );
		usort(
			$issues,
			function ( $a, $b ) use ( $order ) {
				return array( $order[ $a['severity'] ], -$a['date'] ) <=> array( $order[ $b['severity'] ], -$b['date'] );
			}
		);
		return $issues;
	}

	/**
	 * Find a post of any public type by slug (cached per request).
	 *
	 * @param string $slug Slug.
	 * @return WP_Post|null
	 */
	private static function find_by_slug( $slug ) {
		static $cache = array();
		$slug         = sanitize_title( $slug );
		if ( '' === $slug ) {
			return null;
		}
		if ( ! array_key_exists( $slug, $cache ) ) {
			$found          = get_posts(
				array(
					'name'           => $slug,
					'post_type'      => array_values( get_post_types( array( 'public' => true ) ) ),
					'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'posts_per_page' => 1,
					'no_found_rows'  => true,
				)
			);
			$cache[ $slug ] = $found ? $found[0] : null;
		}
		return $cache[ $slug ];
	}

	/**
	 * Registrable part of a host name: alvos.mx for wp-blog.alvos.mx, example.com.mx for www.example.com.mx.
	 *
	 * @param string $host Host name.
	 * @return string
	 */
	private static function base_domain( $host ) {
		$parts = explode( '.', strtolower( $host ) );
		$n     = count( $parts );
		if ( $n < 2 ) {
			return strtolower( $host );
		}
		$take = ( $n >= 3 && in_array( $parts[ $n - 2 ], array( 'com', 'co', 'org', 'net', 'gob', 'gov', 'edu', 'ac' ), true ) ) ? 3 : 2;
		return implode( '.', array_slice( $parts, -$take ) );
	}

	/**
	 * The article a link points to: by WordPress address, or by slug when the
	 * address has a prefix (/blog/slug on a front end that shows the blog).
	 *
	 * @param array $l array( path, post_id, anchor, other_host ).
	 * @return int Post ID or 0.
	 */
	private static function link_target( $l ) {
		if ( $l[1] ) {
			return (int) $l[1];
		}
		$path = untrailingslashit( rawurldecode( $l[0] ) );
		if ( '/' === dirname( $path ) && empty( $l[3] ) ) {
			return 0;
		}
		$post = self::find_by_slug( basename( $path ) );
		return $post && 'publish' === $post->post_status ? (int) $post->ID : 0;
	}

	/**
	 * Find where articles are published when the blog is shown inside another site,
	 * for example example.com/blog/slug while WordPress itself lives on blog.example.com.
	 *
	 * A prefix counts when at least two links of the form /prefix/slug lead to real
	 * articles by slug but are not WordPress addresses themselves.
	 *
	 * @param array $all Facts of all posts.
	 * @return array List of prefixes such as "/blog".
	 */
	private static function detect_mounts( $all ) {
		$hits = array();
		foreach ( $all as $f ) {
			foreach ( $f['links'] as $l ) {
				if ( $l[1] ) {
					continue;
				}
				$path = untrailingslashit( rawurldecode( $l[0] ) );
				$dir  = dirname( $path );
				if ( '/' === $dir || '.' === $dir || '\\' === $dir || get_page_by_path( $path ) ) {
					continue;
				}
				if ( self::find_by_slug( basename( $path ) ) ) {
					$hits[ $dir ] = ( $hits[ $dir ] ?? 0 ) + 1;
				}
			}
		}
		$mounts = array_keys(
			array_filter(
				$hits,
				function ( $n ) {
					return $n >= 2;
				}
			)
		);
		/**
		 * Filters the address prefixes under which the blog is shown on another site.
		 *
		 * @param array $mounts Prefixes such as "/blog".
		 */
		return (array) apply_filters( 'baken_mount_prefixes', $mounts );
	}

	/**
	 * Describe what is wrong with an internal link, if anything.
	 *
	 * @param array $l      array( path, post_id, anchor ).
	 * @param array $mounts Prefixes under which the blog is shown on another site.
	 * @return string Empty when the link is fine.
	 */
	private static function link_problem( $l, $mounts = array() ) {
		list( $path, $target, $anchor ) = $l;
		$label                          = '' !== trim( $anchor ) ? '"' . trim( $anchor ) . '"' : rawurldecode( $path );
		if ( ! empty( $l[3] ) && ! $mounts ) {
			// Another host of the same domain that does not show the blog: its pages cannot be checked.
			return '';
		}
		if ( ! $target && $mounts ) {
			// The blog is shown inside another site: links outside the blog's prefix
			// lead to that site's own pages, which WordPress cannot see. The prefix itself is the blog's front page.
			$clean  = untrailingslashit( rawurldecode( $path ) );
			$inside = false;
			foreach ( $mounts as $m ) {
				$m = untrailingslashit( $m );
				if ( $clean === $m ) {
					return '';
				}
				if ( 0 === strpos( $clean, $m . '/' ) ) {
					$inside = true;
				}
			}
			if ( ! $inside && ! get_page_by_path( $clean ) ) {
				return '';
			}
		}
		if ( $target ) {
			$status = get_post_status( $target );
			if ( 'publish' === $status ) {
				return '';
			}
			/* translators: 1: link text, 2: post status. */
			return sprintf( __( 'Link %1$s leads to an article that is not published (%2$s)', 'baken' ), $label, $status ? $status : __( 'deleted', 'baken' ) );
		}
		// Archives, authors and dates are fine.
		$slug = basename( untrailingslashit( rawurldecode( $path ) ) );
		if ( preg_match( '#/(page|author|tag|category|search)/|^/\d{4}/#', $path ) || term_exists( $slug ) || get_page_by_path( untrailingslashit( rawurldecode( $path ) ) ) ) {
			return '';
		}
		$current = url_to_postid( home_url( $path ) );
		if ( $current && 'publish' === get_post_status( $current ) ) {
			return '';
		}
		// Sites with a different public address scheme (for example /blog/slug on a separate front end):
		// the last part of the address is still the article's slug.
		$by_slug = self::find_by_slug( $slug );
		if ( $by_slug ) {
			if ( 'publish' === $by_slug->post_status ) {
				return '';
			}
			/* translators: 1: link text, 2: post status. */
			return sprintf( __( 'Link %1$s leads to an article that is not published (%2$s)', 'baken' ), $label, $by_slug->post_status );
		}
		/* translators: 1: link text, 2: address. */
		return sprintf( __( 'Link %1$s leads to an address that does not exist on the site: %2$s', 'baken' ), $label, rawurldecode( $path ) );
	}

	/**
	 * Issues for one post, including site-wide ones that mention it.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function post_issues( $post_id ) {
		$out = array();
		foreach ( self::issues() as $it ) {
			if ( (int) $it['id'] === (int) $post_id ) {
				$out[] = $it;
			}
		}
		return $out;
	}

	// Actions.

	/**
	 * Mark a post as checked: hides all its issues until it is edited again.
	 */
	public static function handle_review() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'baken_review_' . $id );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'baken' ) );
		}
		update_post_meta( $id, self::REVIEWED, time() );
		self::flush();
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=baken&tab=content' ) );
		exit;
	}

	/**
	 * Ignore one rule for one post, permanently.
	 */
	public static function handle_ignore() {
		$id   = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$rule = isset( $_GET['rule'] ) ? sanitize_key( $_GET['rule'] ) : '';
		check_admin_referer( 'baken_ignore_' . $id . '_' . $rule );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) || ! isset( self::rules()[ $rule ] ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'baken' ) );
		}
		$ignored   = (array) get_post_meta( $id, self::IGNORE, true );
		$ignored[] = $rule;
		update_post_meta( $id, self::IGNORE, array_values( array_unique( array_filter( $ignored ) ) ) );
		self::flush();
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=baken&tab=content' ) );
		exit;
	}

	/**
	 * HTML list of a post's issues (editor box).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function render_post_box( $post_id ) {
		$items = self::post_issues( $post_id );
		if ( 'publish' !== get_post_status( $post_id ) ) {
			return '<p class="description">' . esc_html__( 'The check runs after the article is published.', 'baken' ) . '</p>';
		}
		if ( ! $items ) {
			return '<p class="baken-ok" style="color:#007017">' . esc_html__( 'No problems found.', 'baken' ) . '</p>';
		}
		$rules = self::rules();
		$sev   = self::severities();
		$html  = '<ul style="margin:0">';
		foreach ( $items as $it ) {
			$color = 'important' === $it['severity'] ? '#b32d2e' : ( 'check' === $it['severity'] ? '#996800' : '#50575e' );
			$html .= sprintf(
				'<li style="margin-bottom:8px"><strong style="color:%1$s">%2$s:</strong> %3$s<br><span style="color:#50575e">%4$s</span></li>',
				esc_attr( $color ),
				esc_html( $sev[ $it['severity'] ] ),
				esc_html( $rules[ $it['rule'] ]['label'] ),
				esc_html( $it['detail'] )
			);
		}
		return $html . '</ul>';
	}

	/**
	 * Refresh the editor box after saving in the block editor.
	 */
	public static function ajax_post_issues() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_ajax_referer( 'baken_post_issues', 'nonce' );
		if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( null, 403 );
		}
		$post = get_post( $id );
		if ( $post && 'publish' === $post->post_status ) {
			self::extract( $post );
			self::flush();
		}
		wp_send_json_success( array( 'html' => self::render_post_box( $id ) ) );
	}
}
