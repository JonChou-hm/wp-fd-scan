<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Text {

	const NORMALIZER_VERSION = '2';
	const MAX_QUERY_CHARS    = 80;
	const MAX_TOKENS         = 8;
	const MAX_TOKEN_CHARS    = 64;
	const MAX_INPUT_BYTES    = 200000;
	const MAX_CHECK_BYTES    = 512;

	const CJK = '\\p{Han}\\p{Hiragana}\\p{Katakana}\\p{Hangul}\\x{30FC}\\x{3005}';

	private static $intl = null;

	private static $table = null;

	const PLURAL_RULES = array(
		'en' => array(
			'ies'  => array( 'y' ),
			'ves'  => array( 'f', 'fe' ),
			'ches' => array( 'ch' ),
			'shes' => array( 'sh' ),
			'xes'  => array( 'x' ),
			'sses' => array( 'ss' ),
			'zes'  => array( 'z' ),
			'oes'  => array( 'o', 'oe' ),
			'men'  => array( 'man' ),
			's'    => array( '' ),
		),
		'de' => array(
			'innen' => array( 'in' ),
			'ern'   => array( '' ),
			'en'    => array( '', 'e' ),
			'er'    => array( '' ),
			'n'     => array( '' ),
			'e'     => array( '' ),
			's'     => array( '' ),
		),
		'fr' => array(
			'eaux' => array( 'eau' ),
			'aux'  => array( 'al', 'ail' ),
			'x'    => array( '' ),
			's'    => array( '' ),
		),
		'es' => array(
			'ces' => array( 'z' ),
			'es'  => array( '' ),
			's'   => array( '' ),
		),
		'it' => array(
			'che' => array( 'ca' ),
			'ghe' => array( 'ga' ),
			'chi' => array( 'co' ),
			'ghi' => array( 'go' ),
			'i'   => array( 'o', 'e', 'a' ),
			'e'   => array( 'a' ),
		),
		'pt' => array(
			'oes' => array( 'ao' ),
			'aes' => array( 'ao' ),
			'ais' => array( 'al' ),
			'eis' => array( 'el', 'il' ),
			'ois' => array( 'ol' ),
			'ns'  => array( 'm' ),
			'es'  => array( '' ),
			's'   => array( '' ),
		),
		'nl' => array(
			'eren' => array( '' ),
			'en'   => array( '' ),
			's'    => array( '' ),
		),
		'pl' => array(
			'owie' => array( '' ),
			'ie'   => array( '', 'a' ),
			'y'    => array( 'a', '' ),
			'i'    => array( 'a', '' ),
			'e'    => array( 'a', 'o' ),
		),
		'uk' => array(
			"\u{0438}" => array( "\u{0430}", '' ),
			"\u{0456}" => array( "\u{044f}", "\u{0430}", "\u{044c}", '' ),
		),
		'tr' => array(
			'lar' => array( '' ),
			'ler' => array( '' ),
		),
		'el' => array(
			"\u{03b5}\u{03c3}" => array( "\u{03b1}", "\u{03b7}", '' ),
			"\u{03b9}\u{03b1}" => array( "\u{03b9}", "\u{03b9}\u{03bf}" ),
			"\u{03bf}\u{03b9}" => array( "\u{03bf}\u{03c3}" ),
			"\u{03b1}"         => array( "\u{03bf}" ),
		),
	);

	public static function normalize( $text ) {
		if ( ! is_scalar( $text ) ) {
			return '';
		}
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		if ( strlen( $text ) > self::MAX_INPUT_BYTES ) {
			$text = substr( $text, 0, self::MAX_INPUT_BYTES );
		}
		$text = self::valid_utf8( $text );
		$text = self::strip_code_blocks( $text );
		$text = (string) preg_replace( '/<[^>]*>/', ' ', $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '/[\x00-\x1F\x7F]|[\x{10000}-\x{10FFFF}]/u', ' ', $text );
		$text = self::fold( $text );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		return trim( $text );
	}

	private static function strip_code_blocks( $text ) {
		if ( false === stripos( $text, '<script' ) && false === stripos( $text, '<style' ) ) {
			return $text;
		}
		$out    = '';
		$offset = 0;
		$lower  = strtolower( $text );
		while ( preg_match( '/<(script|style)\\b/', $lower, $m, PREG_OFFSET_CAPTURE, $offset ) ) {
			$start = (int) $m[0][1];
			$close = strpos( $lower, '</' . $m[1][0], $start );
			$end   = false === $close ? false : strpos( $lower, '>', $close );
			if ( false === $end ) {
				break;
			}
			$out   .= substr( $text, $offset, $start - $offset ) . ' ';
			$offset = $end + 1;
		}
		return $out . substr( $text, $offset );
	}

	public static function fold( $text ) {
		$text = self::fold_table( self::lower( (string) $text ) );
		if ( 'i' === self::mode() && preg_match( '/[^\x00-\x7F]/', $text ) ) {
			$decomposed = \Normalizer::normalize( $text, \Normalizer::FORM_D );
			if ( is_string( $decomposed ) ) {
				$bare     = (string) preg_replace( '/\p{Mn}+/u', '', $decomposed );
				$composed = \Normalizer::normalize( $bare, \Normalizer::FORM_C );
				$text     = is_string( $composed ) ? $composed : $bare;
			}
		}
		return $text;
	}

	public static function mode() {
		return ( null === self::$intl ? class_exists( '\Normalizer' ) : self::$intl && class_exists( '\Normalizer' ) ) ? 'i' : 't';
	}

	public static function use_intl( $intl ) {
		self::$intl = null === $intl ? null : (bool) $intl;
	}

	public static function lower( $text ) {
		$text = strtr( (string) $text, array( "\u{0130}" => 'i' ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	public static function tokenize( $text, $split_cjk = true ) {
		$out = array();
		foreach ( self::chunks( $text, $split_cjk ) as $parts ) {
			$joined = implode( '', $parts );
			$list   = count( $parts ) > 1 && preg_match( '/\p{N}/u', $joined ) ? array( $joined ) : $parts;
			foreach ( $list as $token ) {
				$token = self::cut( $token, self::MAX_TOKEN_CHARS );
				if ( ! in_array( $token, $out, true ) ) {
					$out[] = $token;
				}
				if ( count( $out ) >= self::MAX_TOKENS ) {
					return $out;
				}
			}
		}
		return $out;
	}

	public static function index_words( $text, $max = 0 ) {
		$out = array();
		foreach ( self::chunks( $text, true, true ) as $parts ) {
			if ( count( $parts ) > 1 ) {
				$parts[] = implode( '', $parts );
			}
			foreach ( $parts as $word ) {
				$out[] = self::cut( $word, self::MAX_TOKEN_CHARS );
			}
			if ( $max > 0 && count( $out ) >= $max ) {
				return array_slice( $out, 0, $max );
			}
		}
		return $out;
	}

	public static function readable( $phrase ) {
		$out = array();
		foreach ( explode( ' ', (string) $phrase ) as $word ) {
			$n = count( $out ) - 1;
			if ( $n >= 0 && 2 === self::length( $word ) && preg_match( '/^[' . self::CJK . ']+$/u', $word ) && preg_match( '/[' . self::CJK . ']$/u', $out[ $n ] ) && self::cut( $word, 1 ) === self::tail( $out[ $n ] ) ) {
				$out[ $n ] .= self::tail( $word );
				continue;
			}
			$out[] = $word;
		}
		return implode( ' ', $out );
	}

	private static function tail( $text ) {
		return function_exists( 'mb_substr' ) ? mb_substr( (string) $text, -1, 1, 'UTF-8' ) : substr( (string) $text, -1 );
	}

	public static function variants( $token, $lang ) {
		$token = (string) $token;
		$lang  = strtolower( substr( (string) $lang, 0, 2 ) );
		if ( ! isset( self::PLURAL_RULES[ $lang ] ) || self::length( $token ) < 4 || preg_match( '/\p{N}/u', $token ) ) {
			return array();
		}
		$out = array();
		foreach ( self::PLURAL_RULES[ $lang ] as $ending => $replacements ) {
			$len = strlen( $ending );
			if ( substr( $token, -$len ) !== $ending ) {
				continue;
			}
			$stem = substr( $token, 0, -$len );
			foreach ( $replacements as $replacement ) {
				$candidate = $stem . $replacement;
				if ( 'nl' === $lang && '' === $replacement && preg_match( '/([bdfgklmnprst])\1$/', $candidate ) ) {
					$candidate = substr( $candidate, 0, -1 );
				}
				if ( $candidate !== $token && self::length( $candidate ) >= 3 && ! in_array( $candidate, $out, true ) ) {
					$out[] = $candidate;
				}
			}
		}
		return $out;
	}

	public static function distance( $a, $b ) {
		$a = (string) $a;
		$b = (string) $b;
		if ( $a === $b ) {
			return 0;
		}
		if ( ! preg_match( '/[^\x00-\x7F]/', $a . $b ) ) {
			return levenshtein( $a, $b );
		}
		$map = array();
		$enc = static function ( $word ) use ( &$map ) {
			$out = '';
			foreach ( (array) preg_split( '//u', $word, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
				if ( ! isset( $map[ $char ] ) ) {
					$map[ $char ] = chr( count( $map ) % 255 + 1 );
				}
				$out .= $map[ $char ];
			}
			return $out;
		};
		return levenshtein( $enc( $a ), $enc( $b ) );
	}

	public static function swap_distance( $a, $b ) {
		$x = preg_split( '//u', (string) $a, -1, PREG_SPLIT_NO_EMPTY );
		$y = preg_split( '//u', (string) $b, -1, PREG_SPLIT_NO_EMPTY );
		$x = is_array( $x ) ? array_slice( $x, 0, self::MAX_TOKEN_CHARS ) : array();
		$y = is_array( $y ) ? array_slice( $y, 0, self::MAX_TOKEN_CHARS ) : array();
		$n = count( $x );
		$m = count( $y );
		$d = array();
		for ( $i = 0; $i <= $n; $i++ ) {
			$d[ $i ][0] = $i;
		}
		for ( $j = 0; $j <= $m; $j++ ) {
			$d[0][ $j ] = $j;
		}
		for ( $i = 1; $i <= $n; $i++ ) {
			for ( $j = 1; $j <= $m; $j++ ) {
				$cost          = $x[ $i - 1 ] === $y[ $j - 1 ] ? 0 : 1;
				$d[ $i ][ $j ] = min( $d[ $i - 1 ][ $j ] + 1, $d[ $i ][ $j - 1 ] + 1, $d[ $i - 1 ][ $j - 1 ] + $cost );
				if ( $i > 1 && $j > 1 && $x[ $i - 1 ] === $y[ $j - 2 ] && $x[ $i - 2 ] === $y[ $j - 1 ] ) {
					$d[ $i ][ $j ] = min( $d[ $i ][ $j ], $d[ $i - 2 ][ $j - 2 ] + 1 );
				}
			}
		}
		return $d[ $n ][ $m ];
	}

	public static function max_distance( $token ) {
		$len = self::length( $token );
		if ( $len < 3 ) {
			return 0;
		}
		return $len <= 5 ? 1 : 2;
	}

	public static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $text, 'UTF-8' ) : strlen( (string) $text );
	}

	public static function cut( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, $max, 'UTF-8' ) : substr( (string) $text, 0, $max );
	}

	private static function chunks( $text, $split_cjk = true, $singles = false ) {
		$out = array();
		foreach ( explode( ' ', self::normalize( $text ) ) as $chunk ) {
			$pieces = $split_cjk && preg_match( '/[' . self::CJK . ']/u', $chunk ) ? preg_split( '/([' . self::CJK . ']+)/u', $chunk, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) : array( $chunk );
			foreach ( is_array( $pieces ) ? $pieces : array() as $piece ) {
				if ( $split_cjk && preg_match( '/^[' . self::CJK . ']+$/u', $piece ) ) {
					foreach ( self::pairs( $piece, $singles ) as $pair ) {
						$out[] = array( $pair );
					}
					continue;
				}
				$parts = preg_split( '/[^\p{L}\p{N}]+/u', $piece, -1, PREG_SPLIT_NO_EMPTY );
				if ( is_array( $parts ) && ! empty( $parts ) ) {
					$out[] = $parts;
				}
			}
		}
		return $out;
	}

	private static function pairs( $run, $singles ) {
		$chars = preg_split( '//u', $run, -1, PREG_SPLIT_NO_EMPTY );
		$chars = is_array( $chars ) ? $chars : array();
		$count = count( $chars );
		if ( $count < 2 ) {
			return $chars;
		}
		$out = array();
		for ( $i = 0; $i < $count - 1; $i++ ) {
			$out[] = $chars[ $i ] . $chars[ $i + 1 ];
		}
		return $singles ? array_merge( $out, array_values( array_unique( $chars ) ) ) : $out;
	}

	public static function personal( $text, $known = null ) {
		if ( ! is_scalar( $text ) ) {
			return true;
		}
		$text = (string) $text;
		if ( strlen( $text ) > self::MAX_CHECK_BYTES ) {
			return true;
		}
		if ( preg_match( '/[^\s@]\s*(?:@|\(at\)|\[at\])\s*[^\s@.]{1,63}\s*\.\s*[a-z]{2,24}\b/iu', $text ) ) {
			return true;
		}
		if ( preg_match( '/\b[a-z]{2}\d{2}(?:[ \-]?[a-z0-9]){11,30}\b/i', $text, $iban ) && preg_match_all( '/\d/', $iban[0] ) >= 8 ) {
			return true;
		}
		if ( ! preg_match_all( '/\d(?:[\s._\/\\:()+\-]*\d)*/', $text, $runs ) ) {
			return false;
		}
		foreach ( $runs[0] as $run ) {
			$digits = (string) preg_replace( '/\D/', '', $run );
			if ( strlen( $digits ) >= 7 && ! ( is_callable( $known ) && call_user_func( $known, $digits, trim( $text ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	private static function valid_utf8( $text ) {
		if ( preg_match( '//u', $text ) ) {
			return $text;
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return (string) mb_convert_encoding( $text, 'UTF-8', 'UTF-8' );
		}
		return (string) preg_replace( '/[^\x00-\x7F]/', '', $text );
	}

	private static function fold_table( $text ) {
		if ( null === self::$table ) {
			$groups      = array(
				'a'        => "\u{00e0}\u{00e1}\u{00e2}\u{00e3}\u{00e4}\u{00e5}\u{0101}\u{0103}\u{0105}\u{01ce}",
				'ae'       => "\u{00e6}\u{01e3}",
				'c'        => "\u{00e7}\u{0107}\u{0109}\u{010b}\u{010d}",
				'd'        => "\u{010f}\u{0111}\u{00f0}",
				'e'        => "\u{00e8}\u{00e9}\u{00ea}\u{00eb}\u{0113}\u{0115}\u{0117}\u{0119}\u{011b}",
				'g'        => "\u{011d}\u{011f}\u{0121}\u{0123}",
				'h'        => "\u{0125}\u{0127}",
				'i'        => "\u{00ec}\u{00ed}\u{00ee}\u{00ef}\u{0129}\u{012b}\u{012d}\u{012f}\u{0131}\u{01d0}",
				'ij'       => "\u{0133}",
				'j'        => "\u{0135}",
				'k'        => "\u{0137}",
				'l'        => "\u{013a}\u{013c}\u{013e}\u{0140}\u{0142}",
				'n'        => "\u{00f1}\u{0144}\u{0146}\u{0148}\u{0149}\u{014b}",
				'o'        => "\u{00f2}\u{00f3}\u{00f4}\u{00f5}\u{00f6}\u{00f8}\u{014d}\u{014f}\u{0151}\u{01d2}",
				'oe'       => "\u{0153}",
				'r'        => "\u{0155}\u{0157}\u{0159}",
				's'        => "\u{015b}\u{015d}\u{015f}\u{0161}\u{0219}\u{017f}",
				'ss'       => "\u{00df}",
				't'        => "\u{0163}\u{0165}\u{0167}\u{021b}",
				'th'       => "\u{00fe}",
				'u'        => "\u{00f9}\u{00fa}\u{00fb}\u{00fc}\u{0169}\u{016b}\u{016d}\u{016f}\u{0171}\u{0173}\u{01d4}",
				'w'        => "\u{0175}",
				'y'        => "\u{00fd}\u{00ff}\u{0177}",
				'z'        => "\u{017a}\u{017c}\u{017e}",
				"\u{03b1}" => "\u{03ac}",
				"\u{03b5}" => "\u{03ad}",
				"\u{03b7}" => "\u{03ae}",
				"\u{03b9}" => "\u{03af}\u{03ca}\u{0390}",
				"\u{03bf}" => "\u{03cc}",
				"\u{03c5}" => "\u{03cd}\u{03cb}\u{03b0}",
				"\u{03c9}" => "\u{03ce}",
				"\u{03c3}" => "\u{03c2}",
				"\u{0435}" => "\u{0451}",
				"\u{0438}" => "\u{0439}",
				"\u{0456}" => "\u{0457}",
				"\u{0433}" => "\u{0491}\u{0453}",
				"\u{043a}" => "\u{045c}",
				"\u{0443}" => "\u{045e}",
			);
			self::$table = array( "\u{0307}" => '' );
			foreach ( $groups as $base => $letters ) {
				foreach ( (array) preg_split( '//u', $letters, -1, PREG_SPLIT_NO_EMPTY ) as $letter ) {
					self::$table[ $letter ] = $base;
				}
			}
		}
		return strtr( $text, self::$table );
	}
}
