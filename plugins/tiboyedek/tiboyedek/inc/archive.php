<?php
/**
 * TYBK arşiv biçimi (ZipArchive gerekmez, adım adım yazılıp okunabilir).
 *
 * Yapı: "TYBK1\n" + kayıtlar. Her kayıt: 4 bayt (big-endian) başlık uzunluğu + JSON başlık + veri.
 * Başlık: p (yol), s (saklanan bayt), o (asıl bayt), z (1: gzdeflate), t (değiştirilme zamanı).
 * Özel kayıtlar "@" ile başlar: @package.json (site bilgisi), @database.tybkdb (veritabanı dökümü).
 *
 * @package TiboYedek
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TIBOYEDEK_MAGIC', "TYBK1\n" );

/**
 * Sıkıştırılmayacak (zaten sıkıştırılmış) uzantılar.
 *
 * @return array
 */
function tiboyedek_nocompress_exts() {
	return array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'mp4', 'mp3', 'm4a', 'mov', 'webm', 'ogg', 'zip', 'gz', 'tgz', 'rar', '7z', 'woff', 'woff2', 'pdf', 'tybk', 'xz', 'bz2', 'heic' );
}

/**
 * Kayıt başlığı yaz.
 *
 * @param resource $fh   Dosya.
 * @param array    $head Başlık.
 * @return bool
 */
function tiboyedek_ar_write_head( $fh, $head ) {
	$j = wp_json_encode( $head, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	if ( ! is_string( $j ) ) {
		return false;
	}
	return tiboyedek_write( $fh, pack( 'N', strlen( $j ) ) . $j );
}

/**
 * Veriyi eksiksiz yaz: yazılan bayt sayısı veriyle aynı değilse (disk dolu vb.) başarısızdır.
 *
 * @param resource $fh   Dosya.
 * @param string   $data Veri.
 * @return bool
 */
function tiboyedek_write( $fh, $data ) {
	return '' === $data || strlen( $data ) === fwrite( $fh, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}

/**
 * Küçük bir kaydı tek seferde yaz (uygunsa sıkıştırarak).
 *
 * @param resource $fh    Dosya.
 * @param string   $path  Yol.
 * @param string   $data  Veri.
 * @param int      $mtime Zaman.
 * @param bool     $try_z Sıkıştırmayı dene.
 * @return bool
 */
function tiboyedek_ar_add( $fh, $path, $data, $mtime = 0, $try_z = true ) {
	$orig = strlen( $data );
	$z    = 0;
	if ( $try_z && $orig > 256 && function_exists( 'gzdeflate' ) ) {
		$c = gzdeflate( $data, 6 );
		if ( is_string( $c ) && strlen( $c ) < $orig * 0.95 ) {
			$data = $c;
			$z    = 1;
		}
	}
	if ( ! tiboyedek_ar_write_head(
		$fh,
		array(
			'p' => $path,
			's' => strlen( $data ),
			'o' => $orig,
			'z' => $z,
			't' => (int) $mtime,
		)
	) ) {
		return false;
	}
	return tiboyedek_write( $fh, $data );
}

/**
 * Arşivde bir sonraki kaydın başlığını oku.
 *
 * @param resource $fh   Dosya (konum kaydın başında).
 * @param int      $size Arşiv boyutu.
 * @return array|null|false Başlık (+ 'd' veri konumu), dosya sonu için null, bozuksa false.
 */
function tiboyedek_ar_read_head( $fh, $size ) {
	$pos = ftell( $fh );
	if ( $pos >= $size ) {
		return null;
	}
	$len = fread( $fh, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! is_string( $len ) || 4 !== strlen( $len ) ) {
		return false;
	}
	$n = unpack( 'N', $len );
	$n = (int) $n[1];
	if ( $n < 2 || $n > 65536 ) {
		return false;
	}
	$j = fread( $fh, $n ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$h = is_string( $j ) ? json_decode( $j, true ) : null;
	if ( ! is_array( $h ) || ! isset( $h['p'], $h['s'] ) || ! is_string( $h['p'] ) || '' === $h['p'] || ! is_int( $h['s'] ) || $h['s'] < 0 ) {
		return false;
	}
	$h['d'] = $pos + 4 + $n;
	if ( $h['d'] + $h['s'] > $size ) {
		return false;
	}
	$h['z'] = empty( $h['z'] ) ? 0 : 1;
	$h['o'] = isset( $h['o'] ) ? (int) $h['o'] : $h['s'];
	$h['t'] = isset( $h['t'] ) ? (int) $h['t'] : 0;
	return $h;
}

/**
 * Arşivin ilk kaydından paket bilgisini oku (hızlı doğrulama).
 *
 * @param string $file Arşiv.
 * @return array|WP_Error
 */
function tiboyedek_ar_package( $file ) {
	$fh = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! $fh ) {
		return new WP_Error( 'open', __( 'The backup file cannot be opened.', 'tiboyedek' ) );
	}
	$magic = fread( $fh, 8 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! is_string( $magic ) || 0 !== strpos( $magic, TIBOYEDEK_MAGIC ) ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$enc = apply_filters( 'tiboyedek_foreign_package', null, $file, (string) $magic );
		if ( null !== $enc ) {
			return $enc;
		}
		return new WP_Error( 'magic', 0 === strpos( (string) $magic, 'TYBKENC' ) ? __( 'This backup is encrypted with a password and cannot be read here.', 'tiboyedek' ) : __( 'This is not a TiboYedek backup file.', 'tiboyedek' ) );
	}
	fseek( $fh, strlen( TIBOYEDEK_MAGIC ) );
	$h = tiboyedek_ar_read_head( $fh, (int) filesize( $file ) );
	if ( ! is_array( $h ) || '@package.json' !== $h['p'] || $h['s'] > 1048576 ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return new WP_Error( 'struct', __( 'The backup file is damaged or incomplete.', 'tiboyedek' ) );
	}
	$d = $h['s'] ? fread( $fh, $h['s'] ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( $h['z'] ) {
		$d = function_exists( 'gzinflate' ) ? gzinflate( (string) $d ) : false;
	}
	$p = is_string( $d ) ? json_decode( $d, true ) : null;
	if ( ! is_array( $p ) || empty( $p['tybk'] ) || ! isset( $p['home'], $p['abspath'], $p['prefix'] ) ) {
		return new WP_Error( 'struct', __( 'The backup file is damaged or incomplete.', 'tiboyedek' ) );
	}
	return $p;
}
