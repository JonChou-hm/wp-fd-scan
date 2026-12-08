<?php
/**
 * Transformările aplicate pe valoarea unui câmp mapat (PRD §5, pasul 2): un lanț aplicat în ordine.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Mapping;

defined( 'ABSPATH' ) || exit;

/**
 * Fiecare transformare este un array cu cheia `type` și parametrii ei:
 *
 * - trim                 — elimină spațiile de la capete;
 * - collapse_spaces      — spațiile multiple devin unul singur (plus trim);
 * - replace              — search, replace, regex (bool), case_sensitive (bool);
 * - map                  — pairs [[din fișier, valoare finală], …], unmatched: keep | empty;
 * - case                 — mode: upper | lower | title | sentence;
 * - number               — virgula zecimală → punct, fără apostroful pus de Excel, fără spații și separator de mii;
 * - extract_number       — doar primul număr din text („Lungime aprox. 15cm” → „15”);
 * - cat_invert           — inversează ierarhia fiecărei categorii (A>B → B>A);
 * - cat_parent           — parent: categorie părinte fixă adăugată în față (poate fi o cale A>B);
 * - cat_segment_map      — pairs [[segment, cale nouă], …]: dacă o categorie conține segmentul, devine calea nouă;
 *                          în calea nouă, {rest} = celelalte segmente, {1}, {2}… = segmentele după poziție.
 *
 * Transformările de categorii lucrează pe lista de categorii, cu separatorii câmpului (ierarhie și listă).
 */
class Transforms {

	/**
	 * Tipurile acceptate.
	 */
	const TYPES = array( 'trim', 'collapse_spaces', 'replace', 'map', 'case', 'number', 'extract_number', 'cat_invert', 'cat_parent', 'cat_segment_map' );

	/**
	 * Aplică lanțul de transformări.
	 *
	 * @param string $value Valoarea.
	 * @param array  $chain Transformările.
	 * @param array  $ctx   hier (separatorul ierarhiei, implicit „>”), list (separatorul listei, implicit „|”).
	 * @return string
	 */
	public static function apply( $value, array $chain, array $ctx = array() ) {
		$value = (string) $value;
		foreach ( $chain as $t ) {
			if ( ! is_array( $t ) || empty( $t['type'] ) ) {
				continue;
			}
			$value = self::one( $value, $t, $ctx );
		}
		return $value;
	}

	/**
	 * O transformare.
	 *
	 * @param string $value Valoarea.
	 * @param array  $t     Transformarea.
	 * @param array  $ctx   Contextul.
	 * @return string
	 */
	private static function one( $value, array $t, array $ctx ) {
		switch ( $t['type'] ) {
			case 'trim':
				return trim( $value );
			case 'collapse_spaces':
				return self::collapse_spaces( $value );
			case 'replace':
				return self::replace( $value, $t );
			case 'map':
				return self::map( $value, $t );
			case 'case':
				return self::change_case( $value, isset( $t['mode'] ) ? (string) $t['mode'] : 'lower' );
			case 'number':
				return self::number( $value );
			case 'extract_number':
				return self::extract_number( $value );
			case 'cat_invert':
			case 'cat_parent':
			case 'cat_segment_map':
				return self::categories( $value, $t, $ctx );
		}
		return $value;
	}

	/**
	 * Spațiile multiple (inclusiv tab și spațiul neîntrerupt) devin unul singur; liniile noi se păstrează.
	 *
	 * @param string $value Valoarea.
	 * @return string
	 */
	public static function collapse_spaces( $value ) {
		$value = (string) preg_replace( '/[ \t\x{00A0}]+/u', ' ', (string) $value );
		$value = (string) preg_replace( '/ *\n */', "\n", $value );
		return trim( $value );
	}

	/**
	 * Găsește și înlocuiește.
	 *
	 * @param string $value Valoarea.
	 * @param array  $t     search, replace, regex, case_sensitive.
	 * @return string
	 */
	private static function replace( $value, array $t ) {
		$search  = isset( $t['search'] ) ? (string) $t['search'] : '';
		$replace = isset( $t['replace'] ) ? (string) $t['replace'] : '';
		if ( '' === $search ) {
			return $value;
		}
		$case = ! empty( $t['case_sensitive'] );
		if ( ! empty( $t['regex'] ) ) {
			$pattern = self::regex( $search, $case );
			if ( null === $pattern ) {
				return $value; // Expresie invalidă: validarea mapării o raportează.
			}
			$out = preg_replace( $pattern, $replace, $value );
			return null === $out ? $value : $out;
		}
		return $case ? str_replace( $search, $replace, $value ) : str_ireplace( $search, $replace, $value );
	}

	/**
	 * Expresia regulată gata de folosit sau null dacă e invalidă. Acceptă și forma cu delimitatori (/…/i).
	 *
	 * @param string $search         Expresia.
	 * @param bool   $case_sensitive Ține cont de majuscule.
	 * @return string|null
	 */
	public static function regex( $search, $case_sensitive = false ) {
		if ( preg_match( '#^/.*/[imsuxU]*$#s', $search ) ) {
			$pattern = $search;
		} else {
			$pattern = '~' . str_replace( '~', '\~', $search ) . '~u' . ( $case_sensitive ? '' : 'i' );
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- verificăm doar dacă expresia e validă.
		return false === @preg_match( $pattern, '' ) ? null : $pattern;
	}

	/**
	 * Tabelul de corespondență: valoarea din fișier → valoarea finală (comparație fără majuscule și spații la capete).
	 *
	 * @param string $value Valoarea.
	 * @param array  $t     pairs, unmatched (keep | empty), case_sensitive.
	 * @return string
	 */
	private static function map( $value, array $t ) {
		$case = ! empty( $t['case_sensitive'] );
		$key  = $case ? trim( $value ) : self::lower( trim( $value ) );
		foreach ( self::pairs( $t ) as $pair ) {
			$from = $case ? trim( $pair[0] ) : self::lower( trim( $pair[0] ) );
			if ( $from === $key ) {
				return $pair[1];
			}
		}
		return isset( $t['unmatched'] ) && 'empty' === $t['unmatched'] ? '' : $value;
	}

	/**
	 * Perechile valide ale unei transformări (map / cat_segment_map).
	 *
	 * @param array $t Transformarea.
	 * @return array[] [[din, în], …]
	 */
	private static function pairs( array $t ) {
		$out = array();
		foreach ( isset( $t['pairs'] ) && is_array( $t['pairs'] ) ? $t['pairs'] : array() as $pair ) {
			if ( is_array( $pair ) && isset( $pair[0], $pair[1] ) && '' !== trim( (string) $pair[0] ) ) {
				$out[] = array( (string) $pair[0], (string) $pair[1] );
			}
		}
		return $out;
	}

	/**
	 * Majuscule / minuscule / Title Case / prima literă mare.
	 *
	 * @param string $value Valoarea.
	 * @param string $mode  upper | lower | title | sentence.
	 * @return string
	 */
	public static function change_case( $value, $mode ) {
		$mb = function_exists( 'mb_convert_case' );
		switch ( $mode ) {
			case 'upper':
				return $mb ? mb_strtoupper( $value, 'UTF-8' ) : strtoupper( $value );
			case 'title':
				return $mb ? mb_convert_case( $value, MB_CASE_TITLE, 'UTF-8' ) : ucwords( strtolower( $value ) );
			case 'sentence':
				$value = self::lower( $value );
				if ( ! $mb ) {
					return ucfirst( $value );
				}
				return mb_strtoupper( mb_substr( $value, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $value, 1, null, 'UTF-8' );
			default:
				return self::lower( $value );
		}
	}

	/**
	 * Minuscule, cu diacritice.
	 *
	 * @param string $value Valoarea.
	 * @return string
	 */
	private static function lower( $value ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
	}

	/**
	 * Un număr curat: fără apostroful pus de Excel ('-1), fără spații, cu punct zecimal.
	 * „1.299,50” → „1299.50”, „1,299.50” → „1299.50”, „56,5” → „56.5”. Dacă nu rezultă un număr, valoarea rămâne neschimbată.
	 *
	 * @param string $value Valoarea.
	 * @return string
	 */
	public static function number( $value ) {
		$v = str_replace( array( ' ', "\xC2\xA0", "\t" ), '', ltrim( trim( (string) $value ), "'" ) );
		if ( '' === $v ) {
			return '';
		}
		$comma = strrpos( $v, ',' );
		$dot   = strrpos( $v, '.' );
		if ( false !== $comma && false !== $dot ) {
			// Ultimul separator este cel zecimal; celălalt separă miile.
			$v = $comma > $dot ? str_replace( ',', '.', str_replace( '.', '', $v ) ) : str_replace( ',', '', $v );
		} elseif ( false !== $comma ) {
			// „1,299” cu exact 3 cifre după virgulă și mai multe virgule = separator de mii; altfel virgulă zecimală.
			$v = preg_match( '/^-?\d{1,3}(,\d{3}){2,}$/', $v ) ? str_replace( ',', '', $v ) : str_replace( ',', '.', $v );
		}
		return is_numeric( $v ) ? $v : trim( (string) $value );
	}

	/**
	 * Primul număr din text, cu punct zecimal: „Lungime aprox. 15cm” → „15”, „56,5 EU” → „56.5”.
	 *
	 * @param string $value Valoarea.
	 * @return string '' dacă textul nu conține niciun număr.
	 */
	public static function extract_number( $value ) {
		if ( preg_match( '/-?\d+(?:[.,]\d+)?/', (string) $value, $m ) ) {
			return str_replace( ',', '.', $m[0] );
		}
		return '';
	}

	// Categorii.

	/**
	 * Separă o listă de categorii în căi (fiecare cale = lista segmentelor, fără spații la capete).
	 *
	 * @param string $value Valoarea.
	 * @param string $hier  Separatorul ierarhiei.
	 * @param string $sep   Separatorul listei.
	 * @return array[]
	 */
	public static function parse_categories( $value, $hier = '>', $sep = '|' ) {
		$paths = array();
		foreach ( self::split_list( $value, $sep ) as $path ) {
			$segments = '' === $hier ? array( $path ) : explode( $hier, $path );
			$segments = array_values( array_filter( array_map( 'trim', $segments ), 'strlen' ) );
			if ( $segments ) {
				$paths[] = $segments;
			}
		}
		return $paths;
	}

	/**
	 * Lista de categorii înapoi în text.
	 *
	 * @param array[] $paths Căile.
	 * @param string  $hier  Separatorul ierarhiei.
	 * @param string  $sep   Separatorul listei.
	 * @return string
	 */
	public static function join_categories( array $paths, $hier = '>', $sep = '|' ) {
		return implode(
			$sep,
			array_map(
				static function ( $segments ) use ( $hier ) {
					return implode( $hier, $segments );
				},
				$paths
			)
		);
	}

	/**
	 * Separă o listă după separatorul ales; „|” acceptă și „||” și „~|~” (formatul WP Imp Exp).
	 *
	 * @param string $value Valoarea.
	 * @param string $sep   Separatorul.
	 * @return string[]
	 */
	public static function split_list( $value, $sep = '|' ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return array();
		}
		if ( '|' === $sep || '' === $sep ) {
			$parts = preg_split( '/~\|~|\|/', $value );
		} else {
			$parts = explode( $sep, $value );
		}
		return array_values( array_filter( array_map( 'trim', $parts ), 'strlen' ) );
	}

	/**
	 * Transformările de categorii.
	 *
	 * @param string $value Valoarea.
	 * @param array  $t     Transformarea.
	 * @param array  $ctx   hier, list.
	 * @return string
	 */
	private static function categories( $value, array $t, array $ctx ) {
		$hier  = isset( $ctx['hier'] ) && '' !== $ctx['hier'] ? (string) $ctx['hier'] : '>';
		$sep   = isset( $ctx['list'] ) && '' !== $ctx['list'] ? (string) $ctx['list'] : '|';
		$paths = self::parse_categories( $value, $hier, $sep );

		if ( 'cat_invert' === $t['type'] ) {
			$paths = array_map( 'array_reverse', $paths );
		} elseif ( 'cat_parent' === $t['type'] ) {
			$parent = self::parse_categories( isset( $t['parent'] ) ? (string) $t['parent'] : '', $hier, $sep );
			if ( $parent ) {
				foreach ( $paths as $i => $segments ) {
					// Nu se adaugă de două ori dacă există deja.
					if ( array_slice( $segments, 0, count( $parent[0] ) ) !== $parent[0] ) {
						$paths[ $i ] = array_merge( $parent[0], $segments );
					}
				}
			}
		} else {
			$paths = self::segment_map( $paths, self::pairs( $t ), $hier );
		}
		return self::join_categories( $paths, $hier, $sep );
	}

	/**
	 * Corespondența pe segment: prima pereche al cărei segment apare în cale o înlocuiește cu calea nouă.
	 *
	 * @param array[] $paths Căile.
	 * @param array[] $pairs Perechile [segment, cale nouă].
	 * @param string  $hier  Separatorul ierarhiei.
	 * @return array[]
	 */
	private static function segment_map( array $paths, array $pairs, $hier ) {
		foreach ( $paths as $pi => $segments ) {
			foreach ( $pairs as $pair ) {
				$needle = self::lower( trim( $pair[0] ) );
				$found  = null;
				foreach ( $segments as $si => $seg ) {
					if ( self::lower( $seg ) === $needle ) {
						$found = $si;
						break;
					}
				}
				if ( null === $found ) {
					continue;
				}
				$rest = $segments;
				unset( $rest[ $found ] );
				$repl = array(
					'{rest}' => implode( $hier, $rest ),
				);
				foreach ( $segments as $si => $seg ) {
					$repl[ '{' . ( $si + 1 ) . '}' ] = $seg;
				}
				$new = strtr( $pair[1], $repl );
				// Segmentele goale (ex. {rest} gol) dispar.
				$paths[ $pi ] = array_values( array_filter( array_map( 'trim', explode( $hier, $new ) ), 'strlen' ) );
				break;
			}
		}
		return array_values( array_filter( $paths ) );
	}
}
