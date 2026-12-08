<?php
/**
 * Persian/English text utilities: normalisation, tokenising, chunking.
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Modir20_SC_Text
 */
class Modir20_SC_Text {

	/**
	 * Count UTF-8 characters without requiring the mbstring extension.
	 *
	 * @param string $text     Text to measure.
	 * @param string $encoding Encoding name (UTF-8 is used by this plugin).
	 * @return int
	 */
	public static function strlen( $text, $encoding = 'UTF-8' ) {
		$text = (string) $text;

		if ( function_exists( 'mb_strlen' ) ) {
			return mb_strlen( $text, $encoding );
		}

		if ( '' === $text ) {
			return 0;
		}

		if ( 1 === preg_match( '//u', $text ) ) {
			return preg_match_all( '/./us', $text, $matches );
		}

		return strlen( $text );
	}

	/**
	 * Extract a UTF-8 substring without requiring the mbstring extension.
	 *
	 * @param string   $text     Source text.
	 * @param int      $start    Character offset; negative offsets count from the end.
	 * @param int|null $length   Optional character length.
	 * @param string   $encoding Encoding name (UTF-8 is used by this plugin).
	 * @return string
	 */
	public static function substr( $text, $start, $length = null, $encoding = 'UTF-8' ) {
		$text = (string) $text;

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, $start, $length, $encoding );
		}

		if ( '' === $text ) {
			return '';
		}

		if ( 1 !== preg_match( '//u', $text ) ) {
			$text = wp_check_invalid_utf8( $text, true );
		}

		$characters = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $characters ) ) {
			return '';
		}

		$piece = null === $length
			? array_slice( $characters, (int) $start )
			: array_slice( $characters, (int) $start, (int) $length );

		return implode( '', $piece );
	}

	/**
	 * Lowercase text, using ASCII fallback when mbstring is unavailable.
	 *
	 * @param string $text     Text to lowercase.
	 * @param string $encoding Encoding name.
	 * @return string
	 */
	public static function strtolower( $text, $encoding = 'UTF-8' ) {
		$text = (string) $text;
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, $encoding ) : strtolower( $text );
	}

	/**
	 * Check whether a string is valid UTF-8 without requiring mbstring.
	 *
	 * @param string $text     Text to check.
	 * @param string $encoding Encoding name.
	 * @return bool
	 */
	public static function is_valid_utf8( $text, $encoding = 'UTF-8' ) {
		$text = (string) $text;
		return function_exists( 'mb_check_encoding' )
			? mb_check_encoding( $text, $encoding )
			: 1 === preg_match( '//u', $text );
	}

	/**
	 * Persian + English stop words (used for retrieval scoring, never for display).
	 *
	 * @var array|null
	 */
	private static $stopwords = null;

	/**
	 * Light normalisation for storage/display: unify Arabic/Persian letter forms
	 * but keep ZWNJ, punctuation and line breaks intact.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function normalize_display( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}

		if ( ! self::is_valid_utf8( $text, 'UTF-8' ) ) {
			$text = wp_check_invalid_utf8( $text, true );
			$text = (string) $text;
		}

		$map = array(
			"\xD9\x8A" => "\xDB\x8C", // Arabic yeh -> Persian yeh.
			"\xD9\x89" => "\xDB\x8C", // Alef maksura -> Persian yeh.
			"\xD9\x83" => "\xDA\xA9", // Arabic kaf -> Persian keheh.
			"\xD8\xA9" => "\xD9\x87", // Teh marbuta -> heh.
			"\xD8\xA3" => "\xD8\xA7", // Alef with hamza above -> alef.
			"\xD8\xA5" => "\xD8\xA7", // Alef with hamza below -> alef.
			"\xD8\xA4" => "\xD9\x88", // Waw with hamza -> waw.
			"\xEF\xBA\x80" => "\xD9\x87",
			"\xEF\xBB\xB5" => "\xD9\x84\xD8\xA7",
			"\xD9\xA0" => '0',
			"\xD9\xA1" => '1',
			"\xD9\xA2" => '2',
			"\xD9\xA3" => '3',
			"\xD9\xA4" => '4',
			"\xD9\xA5" => '5',
			"\xD9\xA6" => '6',
			"\xD9\xA7" => '7',
			"\xD9\xA8" => '8',
			"\xD9\xA9" => '9',
			"\xDB\xB0" => '0',
			"\xDB\xB1" => '1',
			"\xDB\xB2" => '2',
			"\xDB\xB3" => '3',
			"\xDB\xB4" => '4',
			"\xDB\xB5" => '5',
			"\xDB\xB6" => '6',
			"\xDB\xB7" => '7',
			"\xDB\xB8" => '8',
			"\xDB\xB9" => '9',
		);

		$text = strtr( $text, $map );

		// Strip control characters except tab/newline.
		$text = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text );

		// Normalise whitespace.
		$text = preg_replace( '/[ \t\x{00A0}]+/u', ' ', (string) $text );
		$text = preg_replace( '/\n{3,}/u', "\n\n", (string) $text );

		return trim( (string) $text );
	}

	/**
	 * Aggressive normalisation used for search tokens and hashing.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function normalize_for_search( $text ) {
		$text = self::normalize_display( $text );

		// Remove ZWNJ, tatweel and Arabic diacritics.
		$text = str_replace( array( "\xE2\x80\x8C", "\xE2\x80\x8D", "\xE2\x80\x8E", "\xE2\x80\x8F", "\xD9\x80" ), '', $text );
		$text = preg_replace( '/[\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}]/u', '', (string) $text );

		// Persian punctuation -> ASCII equivalents.
		$text = str_replace( array( '،', '؛', '٪', '٫' ), array( ',', ';', '%', '.' ), (string) $text );

		return self::strtolower( trim( (string) $text ), 'UTF-8' );
	}

	/**
	 * Tokenise a string into meaningful words.
	 *
	 * @param string $text           Raw text.
	 * @param bool   $remove_stop    Remove stop words.
	 * @param int    $min_length     Minimum token length.
	 * @return array
	 */
	public static function tokenize( $text, $remove_stop = true, $min_length = 2 ) {
		$text = self::normalize_for_search( $text );
		if ( '' === $text ) {
			return array();
		}

		$parts = preg_split( '/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) ) {
			return array();
		}

		$words = array();
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' === $part ) {
				continue;
			}
			$length = self::strlen( $part, 'UTF-8' );
			if ( $length < $min_length ) {
				continue;
			}
			if ( $length > 40 ) {
				$part = self::substr( $part, 0, 40, 'UTF-8' );
			}
			$words[] = $part;
		}

		if ( ! $remove_stop ) {
			return $words;
		}

		$stop = self::stopwords();
		$out  = array();
		foreach ( $words as $word ) {
			if ( isset( $stop[ $word ] ) ) {
				continue;
			}
			$out[] = $word;
		}

		return $out;
	}

	/**
	 * Very light stemming so "نرم‌افزارها" and "نرم‌افزار" match.
	 *
	 * @param string $word Token.
	 * @return string
	 */
	public static function stem( $word ) {
		$word = (string) $word;

		if ( self::strlen( $word, 'UTF-8' ) <= 4 ) {
			return $word;
		}

		$suffixes = array( 'هایمان', 'هایتان', 'هایشان', 'هایی', 'های', 'ها', 'ترین', 'تر', 'مان', 'تان', 'شان', 'یم', 'ید', 'ند', 'ام', 'ات', 'اش' );

		foreach ( $suffixes as $suffix ) {
			$len      = self::strlen( $suffix, 'UTF-8' );
			$word_len = self::strlen( $word, 'UTF-8' );

			if ( self::substr( $word, $word_len - $len, $len, 'UTF-8' ) === $suffix ) {
				$base = self::substr( $word, 0, $word_len - $len, 'UTF-8' );
				if ( self::strlen( $base, 'UTF-8' ) >= 3 ) {
					return $base;
				}
			}
		}

		return $word;
	}

	/**
	 * Stop word lookup table.
	 *
	 * @return array
	 */
	public static function stopwords() {
		if ( null !== self::$stopwords ) {
			return self::$stopwords;
		}

		$words = array(
			'و', 'در', 'به', 'از', 'که', 'این', 'را', 'با', 'است', 'برای', 'آن', 'یک', 'خود', 'تا', 'کرد', 'بر', 'هم', 'نیز', 'شد',
			'شده', 'شود', 'شدن', 'های', 'ها', 'هایم', 'بود', 'بودن', 'اما', 'یا', 'اگر', 'چون', 'چه', 'چی', 'کدام', 'کجا', 'کی',
			'چگونه', 'آیا', 'بله', 'خیر', 'نه', 'من', 'ما', 'شما', 'او', 'ایشان', 'آنها', 'آنان', 'مرا', 'ما را', 'شما را',
			'می', 'نمی', 'می‌شود', 'می‌کند', 'می‌توان', 'می‌توانم', 'می‌خواهم', 'کنید', 'کنم', 'کن', 'کرده', 'کردم', 'کردید',
			'دارد', 'دارم', 'دارید', 'دارند', 'داشته', 'داشتن', 'هست', 'هستم', 'هستید', 'هستند', 'نیست', 'نیستم',
			'لطفا', 'لطفاً', 'سلام', 'ممنون', 'متشکرم', 'خواهش', 'ببخشید', 'درباره', 'مورد', 'رابطه', 'خصوص', 'مثل', 'مانند',
			'خیلی', 'بسیار', 'کمی', 'فقط', 'دیگر', 'همه', 'هیچ', 'بعضی', 'چند', 'هر', 'برخی', 'تمام', 'تماما',
			'پس', 'پیش', 'بعد', 'قبل', 'حال', 'اکنون', 'الان', 'دوباره', 'همچنین', 'بنابراین', 'زیرا', 'ولی', 'لیکن',
			'بوده', 'باشند', 'باشد', 'باشم', 'باشید', 'بکن', 'بکنید', 'بده', 'بدهید', 'بیا', 'بیایید',
			'این‌که', 'آن‌که', 'چه‌کار', 'چطور', 'طبق', 'توسط', 'بدون', 'ضمن', 'علاوه', 'جهت', 'بابت',
			'the', 'a', 'an', 'and', 'or', 'but', 'if', 'then', 'of', 'to', 'in', 'on', 'at', 'for', 'with', 'from',
			'by', 'as', 'is', 'are', 'was', 'were', 'be', 'been', 'being', 'am', 'do', 'does', 'did', 'have', 'has',
			'had', 'will', 'would', 'can', 'could', 'should', 'may', 'might', 'must', 'this', 'that', 'these', 'those',
			'i', 'you', 'he', 'she', 'it', 'we', 'they', 'me', 'us', 'them', 'my', 'your', 'his', 'her', 'its', 'our',
			'their', 'what', 'which', 'who', 'whom', 'when', 'where', 'why', 'how', 'not', 'no', 'yes', 'please', 'hi',
			'hello', 'thanks', 'thank', 'about', 'there', 'here', 'also', 'just', 'very', 'more', 'most', 'some', 'any',
		);

		$table = array();
		foreach ( $words as $word ) {
			$table[ $word ] = true;
		}

		/**
		 * Filter the stop word list.
		 *
		 * @param array $table Stop word lookup table.
		 */
		self::$stopwords = apply_filters( 'm20sc_stopwords', $table );

		return self::$stopwords;
	}

	/**
	 * Split text into sentence-ish units, preserving Persian sentence enders.
	 *
	 * @param string $text Text.
	 * @return array
	 */
	public static function sentences( $text ) {
		$text = self::normalize_display( $text );
		if ( '' === $text ) {
			return array();
		}

		$parts = preg_split( '/(?<=[.!?؟؛۔])\s+|\n+/u', $text );
		if ( ! is_array( $parts ) ) {
			return array( $text );
		}

		$out = array();
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( '' !== $part ) {
				$out[] = $part;
			}
		}

		return $out ? $out : array( $text );
	}

	/**
	 * Split a long document into overlapping chunks.
	 *
	 * @param string $text    Document text.
	 * @param int    $size    Target chunk size in characters.
	 * @param int    $overlap Overlap in characters.
	 * @return array
	 */
	public static function chunk( $text, $size = 900, $overlap = 150 ) {
		$text = self::normalize_display( $text );
		if ( '' === $text ) {
			return array();
		}

		$size    = max( 200, min( 4000, (int) $size ) );
		$overlap = max( 0, min( (int) $size / 2, (int) $overlap ) );

		$sentences = self::sentences( $text );
		$chunks    = array();
		$current   = '';

		foreach ( $sentences as $sentence ) {
			// A single sentence longer than a chunk must be hard-split.
			if ( self::strlen( $sentence, 'UTF-8' ) > $size ) {
				if ( '' !== trim( $current ) ) {
					$chunks[] = trim( $current );
					$current  = '';
				}
				foreach ( self::split_long_sentence( $sentence, $size ) as $piece ) {
					$chunks[] = $piece;
				}
				continue;
			}

			$candidate = ( '' === $current ) ? $sentence : $current . ' ' . $sentence;

			if ( self::strlen( $candidate, 'UTF-8' ) <= $size ) {
				$current = $candidate;
				continue;
			}

			if ( '' !== trim( $current ) ) {
				$chunks[] = trim( $current );
			}

			$current = $sentence;

			if ( $overlap > 0 && ! empty( $chunks ) ) {
				$tail    = self::substr( end( $chunks ), -1 * $overlap, null, 'UTF-8' );
				$current = trim( $tail . ' ' . $sentence );
				// Never let the overlap carry a chunk beyond the target size.
				if ( self::strlen( $current, 'UTF-8' ) > $size ) {
					$current = $sentence;
				}
			}
		}

		if ( '' !== trim( $current ) ) {
			$chunks[] = trim( $current );
		}

		$chunks = array_values( array_filter( $chunks, function ( $chunk ) {
			return self::strlen( trim( $chunk ), 'UTF-8' ) > 20;
		} ) );

		/**
		 * Filter generated chunks before indexing.
		 *
		 * @param array  $chunks Chunks.
		 * @param string $text   Source text.
		 * @param int    $size   Target size.
		 */
		return apply_filters( 'm20sc_document_chunks', $chunks, $text, $size );
	}

	/**
	 * Hard split an over-long sentence on word boundaries.
	 *
	 * @param string $sentence Sentence.
	 * @param int    $size     Target size.
	 * @return array
	 */
	private static function split_long_sentence( $sentence, $size ) {
		$words  = preg_split( '/\s+/u', $sentence, -1, PREG_SPLIT_NO_EMPTY );
		$chunks = array();
		$buffer = '';

		foreach ( (array) $words as $word ) {
			$candidate = ( '' === $buffer ) ? $word : $buffer . ' ' . $word;
			if ( self::strlen( $candidate, 'UTF-8' ) > $size && '' !== $buffer ) {
				$chunks[] = $buffer;
				$buffer   = $word;
			} else {
				$buffer = $candidate;
			}
		}

		if ( '' !== $buffer ) {
			$chunks[] = $buffer;
		}

		return $chunks;
	}

	/**
	 * Searchable keyword string for a chunk (used by the keyword retriever).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function keyword_index( $text ) {
		$tokens = self::tokenize( $text, true, 2 );
		$stems  = array();
		foreach ( $tokens as $token ) {
			$stems[] = self::stem( $token );
		}
		$stems = array_values( array_unique( array_filter( $stems ) ) );

		return implode( ' ', array_slice( $stems, 0, 200 ) );
	}

	/**
	 * Truncate with an ellipsis.
	 *
	 * @param string $text   Text.
	 * @param int    $length Characters.
	 * @return string
	 */
	public static function truncate( $text, $length = 160 ) {
		$text = trim( (string) $text );
		if ( self::strlen( $text, 'UTF-8' ) <= $length ) {
			return $text;
		}
		return self::substr( $text, 0, $length, 'UTF-8' ) . '…';
	}

	/**
	 * Format a stored GMT datetime in the site timezone.
	 *
	 * @param string $gmt_mysql Datetime string in GMT.
	 * @param string $fallback  Value when empty.
	 * @return string
	 */
	public static function format_datetime( $gmt_mysql, $fallback = '—' ) {
		$gmt_mysql = (string) $gmt_mysql;
		if ( '' === $gmt_mysql ) {
			return $fallback;
		}

		$timestamp = strtotime( $gmt_mysql . ' UTC' );
		if ( ! $timestamp ) {
			return $fallback;
		}

		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * Relative "x minutes ago" label for admin lists.
	 *
	 * @param string $gmt_mysql Datetime string in GMT.
	 * @return string
	 */
	public static function time_ago( $gmt_mysql ) {
		$timestamp = strtotime( (string) $gmt_mysql . ' UTC' );
		if ( ! $timestamp ) {
			return '—';
		}

		$diff = time() - $timestamp;
		if ( $diff < 60 ) {
			return __( 'همین حالا', 'modir20-smart-chat' );
		}
		if ( $diff < HOUR_IN_SECONDS ) {
			return sprintf( /* translators: %s: number of minutes. */ __( '%s دقیقه پیش', 'modir20-smart-chat' ), number_format_i18n( floor( $diff / MINUTE_IN_SECONDS ) ) );
		}
		if ( $diff < DAY_IN_SECONDS ) {
			return sprintf( /* translators: %s: number of hours. */ __( '%s ساعت پیش', 'modir20-smart-chat' ), number_format_i18n( floor( $diff / HOUR_IN_SECONDS ) ) );
		}
		if ( $diff < 30 * DAY_IN_SECONDS ) {
			return sprintf( /* translators: %s: number of days. */ __( '%s روز پیش', 'modir20-smart-chat' ), number_format_i18n( floor( $diff / DAY_IN_SECONDS ) ) );
		}
		return self::format_datetime( $gmt_mysql );
	}

	/**
	 * Language code used by the widget / AI prompt.
	 *
	 * @param string $hint Optional locale hint from the client.
	 * @return string fa|en
	 */
	public static function resolve_locale( $hint = '' ) {
		$setting = Modir20_SC_Settings::get( 'general', 'language', 'auto' );

		if ( in_array( $setting, array( 'fa', 'en' ), true ) ) {
			return $setting;
		}

		$hint = strtolower( substr( (string) $hint, 0, 2 ) );
		if ( in_array( $hint, array( 'fa', 'en' ), true ) ) {
			return $hint;
		}

		$locale = strtolower( (string) get_locale() );

		return ( 0 === strpos( $locale, 'fa' ) ) ? 'fa' : 'en';
	}

	/**
	 * Detect the script of a message so an English visitor still gets English
	 * answers from a Persian knowledge base.
	 *
	 * @param string $text Message.
	 * @return string fa|en
	 */
	public static function detect_script( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return 'fa';
		}

		$persian = preg_match_all( '/[\x{0600}-\x{06FF}]/u', $text );
		$latin   = preg_match_all( '/[A-Za-z]/', $text );

		if ( $latin > $persian * 2 && $latin > 3 ) {
			return 'en';
		}

		return 'fa';
	}

	/**
	 * Strip HTML from extracted/converted content while keeping paragraphs.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function html_to_text( $html ) {
		$html = (string) $html;
		$html = preg_replace( '/<(script|style)[^>]*>.*?<\/\1>/is', ' ', $html );
		$html = preg_replace( '/<br\s*\/?>/i', "\n", (string) $html );
		$html = preg_replace( '/<\/(p|div|li|h[1-6]|tr)>/i', "\n", (string) $html );
		$html = wp_strip_all_tags( (string) $html );

		return self::normalize_display( html_entity_decode( (string) $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}
