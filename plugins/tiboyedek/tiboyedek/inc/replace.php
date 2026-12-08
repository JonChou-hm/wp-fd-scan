<?php
/**
 * Serileştirmeye duyarlı adres/yol değiştirme.
 *
 * Serileştirilmiş veri çözülmeden (unserialize çağrılmadan, nesne oluşturulmadan) bayt bayt
 * yürünür; her s:N:"..." dizesinin içi değiştirilir ve N yeniden hesaplanır. İç içe serileştirme,
 * JSON'da kaçışlı eğik çizgiler (http:\/\/) ve URL kodlu adresler de kapsanır.
 *
 * @package TiboYedek
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Değiştirme çiftleri (eski => yeni). strtr ile en uzun eşleşme önce ve tek geçişte uygulanır.
 *
 * @param string $old_url  Eski site adresi.
 * @param string $new_url  Yeni site adresi.
 * @param string $old_path Eski kök yol.
 * @param string $new_path Yeni kök yol.
 * @return array
 */
function tiboyedek_sr_pairs( $old_url, $new_url, $old_path, $new_path ) {
	$pairs   = array();
	$old_url = untrailingslashit( (string) $old_url );
	$new_url = untrailingslashit( (string) $new_url );
	if ( $old_url && $new_url && $old_url !== $new_url ) {
		$old_rest = preg_replace( '#^https?:#i', '', $old_url ); // //alan.com/yol
		$new_rest = preg_replace( '#^https?:#i', '', $new_url );
		$set      = array(
			'http:' . $old_rest  => $new_url,
			'https:' . $old_rest => $new_url,
		);
		if ( $old_rest !== $new_rest ) {
			$set[ $old_rest ] = $new_rest;
		}
		foreach ( $set as $o => $n ) {
			$pairs[ $o ]                                 = $n;
			$pairs[ str_replace( '/', '\\/', $o ) ]      = str_replace( '/', '\\/', $n );
			$pairs[ rawurlencode( $o ) ]                 = rawurlencode( $n );
		}
	}
	$old_path = untrailingslashit( str_replace( '\\', '/', (string) $old_path ) );
	$new_path = untrailingslashit( str_replace( '\\', '/', (string) $new_path ) );
	if ( $old_path && $new_path && $old_path !== $new_path && strlen( $old_path ) > 3 ) {
		$pairs[ $old_path . '/' ]                                  = $new_path . '/';
		$pairs[ str_replace( '/', '\\/', $old_path . '/' ) ]       = str_replace( '/', '\\/', $new_path . '/' );
		$pairs[ str_replace( '/', '\\', $old_path . '/' ) ]        = str_replace( '/', DIRECTORY_SEPARATOR, $new_path . '/' );
		$pairs[ str_replace( '/', '\\\\', $old_path . '/' ) ]      = str_replace( '/', '\\' === DIRECTORY_SEPARATOR ? '\\\\' : '\\/', $new_path . '/' );
	}
	foreach ( $pairs as $o => $n ) {
		if ( '' === $o || $o === $n ) {
			unset( $pairs[ $o ] );
		}
	}
	return apply_filters( 'tiboyedek_replace_pairs', $pairs, $old_url, $new_url, $old_path, $new_path );
}

/**
 * Bir değeri değiştir (serileştirilmişse yapıyı koruyarak).
 *
 * @param mixed $v     Değer.
 * @param array $pairs Çiftler.
 * @param int   $depth Derinlik.
 * @return mixed
 */
function tiboyedek_sr_value( $v, $pairs, $depth = 0 ) {
	if ( ! is_string( $v ) || '' === $v || empty( $pairs ) ) {
		return $v;
	}
	$plain = strtr( $v, $pairs );
	if ( $plain === $v ) {
		return $v; // Değişecek bir şey yok.
	}
	if ( $depth < 8 && tiboyedek_sr_looks_serialized( $v ) ) {
		try {
			$i   = 0;
			$out = tiboyedek_sr_walk( $v, $i, $pairs, $depth + 1, 0 );
			if ( strlen( $v ) === $i ) {
				return $out;
			}
		} catch ( Exception $e ) {
			return $v; // Bozuk serileştirme: dokunma (uzunlukları bozmamak için).
		}
		return $v;
	}
	return $plain;
}

/**
 * Serileştirilmiş görünüyor mu? (Hızlı ön denetim.)
 *
 * @param string $s Metin.
 * @return bool
 */
function tiboyedek_sr_looks_serialized( $s ) {
	if ( strlen( $s ) < 4 || ':' !== $s[1] && 'N;' !== $s ) {
		return false;
	}
	return (bool) preg_match( '/^(?:[aOC]:\d+:|s:\d+:"|[bid]:[^;]*;|N;|E:\d+:")/', $s );
}

/**
 * Serileştirilmiş bir değeri yürü.
 *
 * @param string $s     Veri.
 * @param int    $i     Konum (referans).
 * @param array  $pairs Çiftler.
 * @param int    $depth Serileştirme iç içelik derinliği.
 * @param int    $nest  Yapı derinliği.
 * @return string
 * @throws Exception Bozuk veri.
 */
function tiboyedek_sr_walk( $s, &$i, $pairs, $depth, $nest ) {
	if ( $nest > 256 || ! isset( $s[ $i ] ) ) {
		throw new Exception( 'bad' );
	}
	$t = $s[ $i ];
	switch ( $t ) {
		case 'N':
			if ( ';' !== substr( $s, $i + 1, 1 ) ) {
				throw new Exception( 'bad' );
			}
			$i += 2;
			return 'N;';
		case 'b':
		case 'i':
		case 'd':
		case 'r':
		case 'R':
			$e = strpos( $s, ';', $i );
			if ( false === $e || ':' !== substr( $s, $i + 1, 1 ) ) {
				throw new Exception( 'bad' );
			}
			$tok = substr( $s, $i, $e - $i + 1 );
			$i   = $e + 1;
			return $tok;
		case 's':
			$n   = tiboyedek_sr_num( $s, $i );
			if ( '"' !== substr( $s, $i, 1 ) ) {
				throw new Exception( 'bad' );
			}
			$str = substr( $s, $i + 1, $n );
			if ( strlen( $str ) !== $n || '";' !== substr( $s, $i + 1 + $n, 2 ) ) {
				throw new Exception( 'bad' );
			}
			$i  += $n + 3;
			$new = tiboyedek_sr_value( $str, $pairs, $depth );
			return 's:' . strlen( $new ) . ':"' . $new . '";';
		case 'E':
			$n = tiboyedek_sr_num( $s, $i );
			$tok_start = $i;
			if ( '"' !== substr( $s, $i, 1 ) || '";' !== substr( $s, $i + 1 + $n, 2 ) ) {
				throw new Exception( 'bad' );
			}
			$i += $n + 3;
			return 'E:' . $n . ':' . substr( $s, $tok_start, $n + 3 );
		case 'a':
			$n = tiboyedek_sr_num( $s, $i );
			return 'a:' . $n . ':' . tiboyedek_sr_body( $s, $i, $pairs, $depth, $nest, $n * 2 );
		case 'O':
			$start = $i;
			$cl    = tiboyedek_sr_num( $s, $i );
			if ( '"' !== substr( $s, $i, 1 ) || '":' !== substr( $s, $i + 1 + $cl, 2 ) ) {
				throw new Exception( 'bad' );
			}
			$i   += $cl + 1;
			$n    = tiboyedek_sr_num( $s, $i );
			$head = substr( $s, $start, $i - $start );
			return $head . tiboyedek_sr_body( $s, $i, $pairs, $depth, $nest, $n * 2 );
		case 'C':
			$start = $i;
			$cl    = tiboyedek_sr_num( $s, $i );
			if ( '"' !== substr( $s, $i, 1 ) || '":' !== substr( $s, $i + 1 + $cl, 2 ) ) {
				throw new Exception( 'bad' );
			}
			$i += $cl + 1;
			$n  = tiboyedek_sr_num( $s, $i );
			if ( '{' !== substr( $s, $i, 1 ) || '}' !== substr( $s, $i + 1 + $n, 1 ) ) {
				throw new Exception( 'bad' );
			}
			$i += $n + 2;
			return substr( $s, $start, $i - $start ); // Özel serileştirme: olduğu gibi kalır.
	}
	throw new Exception( 'bad' );
}

/**
 * "x:123:" biçimindeki sayıyı oku; konumu sayıdan sonraki ":" işaretinin ardına taşır.
 *
 * @param string $s Veri.
 * @param int    $i Konum.
 * @return int
 * @throws Exception Bozuk veri.
 */
function tiboyedek_sr_num( $s, &$i ) {
	if ( ':' !== substr( $s, $i + 1, 1 ) ) {
		throw new Exception( 'bad' );
	}
	$e = strpos( $s, ':', $i + 2 );
	if ( false === $e ) {
		throw new Exception( 'bad' );
	}
	$num = substr( $s, $i + 2, $e - $i - 2 );
	if ( ! ctype_digit( $num ) || strlen( $num ) > 10 ) {
		throw new Exception( 'bad' );
	}
	$i = $e + 1;
	return (int) $num;
}

/**
 * "{...}" gövdesi.
 *
 * @param string $s     Veri.
 * @param int    $i     Konum.
 * @param array  $pairs Çiftler.
 * @param int    $depth Derinlik.
 * @param int    $nest  Yapı derinliği.
 * @param int    $count Öğe sayısı (anahtar + değer).
 * @return string
 * @throws Exception Bozuk veri.
 */
function tiboyedek_sr_body( $s, &$i, $pairs, $depth, $nest, $count ) {
	if ( '{' !== substr( $s, $i, 1 ) ) {
		throw new Exception( 'bad' );
	}
	++$i;
	$out = '{';
	for ( $k = 0; $k < $count; $k++ ) {
		$out .= tiboyedek_sr_walk( $s, $i, $pairs, $depth, $nest + 1 );
	}
	if ( '}' !== substr( $s, $i, 1 ) ) {
		throw new Exception( 'bad' );
	}
	++$i;
	return $out . '}';
}
