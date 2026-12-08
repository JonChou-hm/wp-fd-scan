<?php
/**
 * Ortak yardımcılar: ayarlar, korumalı yedek klasörü, yedek listesi, metin yardımcıları.
 *
 * @package TiboYedek
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pro eklentisi etkin mi? (Pro bu süzgeci kendisi açar.)
 *
 * @return bool
 */
function tiboyedek_is_pro() {
	return (bool) apply_filters( 'tiboyedek_is_pro', false );
}

/**
 * Pro sayfası adresi.
 *
 * @param string $medium Kaynak.
 * @return string
 */
function tiboyedek_pro_url( $medium = 'panel' ) {
	return 'https://webtibo.com/eklentiler/tiboyedek/?utm_source=plugin&utm_medium=' . rawurlencode( $medium );
}

/**
 * Karakter uzunluğu (mbstring olmadan da çalışır; UTF-8).
 *
 * @param string $s Metin.
 * @return int
 */
function tiboyedek_strlen( $s ) {
	$s = (string) $s;
	if ( function_exists( 'mb_strlen' ) ) {
		return mb_strlen( $s, 'UTF-8' );
	}
	return (int) preg_match_all( '/./us', $s );
}

/**
 * Karakter bazlı alt dize (mbstring olmadan da çalışır; UTF-8).
 *
 * @param string   $s     Metin.
 * @param int      $start Başlangıç.
 * @param int|null $len   Uzunluk.
 * @return string
 */
function tiboyedek_substr( $s, $start, $len = null ) {
	$s = (string) $s;
	if ( function_exists( 'mb_substr' ) ) {
		return mb_substr( $s, $start, $len, 'UTF-8' );
	}
	if ( ! preg_match_all( '/./us', $s, $m ) ) {
		return '';
	}
	return implode( '', null === $len ? array_slice( $m[0], $start ) : array_slice( $m[0], $start, $len ) );
}

/**
 * Varsayılan ayarlar.
 *
 * @return array
 */
function tiboyedek_defaults() {
	return apply_filters(
		'tiboyedek_defaults',
		array(
			'schedule'          => 'off',
			'keep'              => 5,
			'sch_no_media'      => 0,
			'sch_no_themes'     => 0,
			'sch_no_plugins'    => 0,
			'sch_no_spam'       => 1,
			'sch_no_revisions'  => 0,
			'sch_no_cache'      => 1,
		)
	);
}

/**
 * Ayarlar.
 *
 * @param bool $fresh Önbelleği yenile.
 * @return array
 */
function tiboyedek_settings( $fresh = false ) {
	static $s = null;
	if ( null === $s || $fresh ) {
		$o = get_option( 'tiboyedek_settings', array() );
		$s = array_merge( tiboyedek_defaults(), is_array( $o ) ? $o : array() );
	}
	return $s;
}

/**
 * Tek ayar.
 *
 * @param string $k Anahtar.
 * @return mixed
 */
function tiboyedek_get( $k ) {
	$s = tiboyedek_settings();
	return isset( $s[ $k ] ) ? $s[ $k ] : null;
}

/**
 * Korumalı yedek klasörü (wp-content altında rastgele adlı). Yoksa oluşturulur ve korunur.
 *
 * @param string $sub Alt klasör ('' ya da 'work').
 * @return string Sonunda eğik çizgi olmayan yol.
 */
function tiboyedek_dir( $sub = '' ) {
	$name = get_option( 'tiboyedek_dir' );
	if ( ! is_string( $name ) || ! preg_match( '/^tiboyedek-[a-z0-9]{12}$/', $name ) ) {
		$name = 'tiboyedek-' . strtolower( wp_generate_password( 12, false, false ) );
		update_option( 'tiboyedek_dir', $name, false );
	}
	$dir = WP_CONTENT_DIR . '/' . $name;
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	tiboyedek_protect( $dir );
	if ( '' !== $sub ) {
		$dir .= '/' . $sub;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			tiboyedek_protect( $dir );
		}
	}
	return $dir;
}

/**
 * Klasörü web erişimine kapat (Apache, LiteSpeed, IIS) ve listelemeyi engelle.
 *
 * @param string $dir Klasör.
 */
function tiboyedek_cap() {
	// Çoklu sitede geri yükleme tüm ağın tablolarını değiştirir; yalnız süper yönetici.
	return is_multisite() ? 'manage_network_options' : 'manage_options';
}

/**
 * Klasörü dışarıdan erişime kapat (Apache/IIS dosyaları; Nginx için yönetim ekranında kural gösterilir).
 *
 * @param string $dir Klasör.
 */
function tiboyedek_protect( $dir ) {
	$files = array(
		'index.php'  => "<?php\n// Silence is golden.\n",
		'index.html' => '',
		'.htaccess'  => "# TiboYedek\nOptions -Indexes\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n",
		'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<authorization>\n\t\t\t<deny users=\"*\" />\n\t\t</authorization>\n\t\t<directoryBrowse enabled=\"false\" />\n\t</system.webServer>\n</configuration>\n",
	);
	foreach ( $files as $f => $c ) {
		if ( ! file_exists( $dir . '/' . $f ) ) {
			file_put_contents( $dir . '/' . $f, $c ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}
}

/**
 * Yedek klasörünün wp-content'e göre adı.
 *
 * @return string
 */
function tiboyedek_dir_name() {
	return basename( tiboyedek_dir() );
}

/**
 * Yedek dosya adı geçerli mi? Geçerliyse tam yolu döner.
 *
 * @param string $name Dosya adı.
 * @return string|false
 */
function tiboyedek_backup_path( $name ) {
	$name = basename( (string) $name );
	if ( ! preg_match( '/^[A-Za-z0-9._-]{1,180}\.tybk$/', $name ) ) {
		return false;
	}
	$p = tiboyedek_dir() . '/' . $name;
	return is_file( $p ) ? $p : false;
}

/**
 * Yedekler (yeniden eskiye).
 *
 * @return array
 */
function tiboyedek_backups() {
	$out = array();
	foreach ( (array) glob( tiboyedek_dir() . '/*.tybk' ) as $f ) {
		if ( ! is_string( $f ) || ! is_file( $f ) ) {
			continue;
		}
		$out[] = array(
			'name' => basename( $f ),
			'path' => $f,
			'size' => (int) filesize( $f ),
			'time' => (int) filemtime( $f ),
			'auto' => false !== strpos( basename( $f ), '-auto-' ),
		);
	}
	usort(
		$out,
		function ( $a, $b ) {
			return $b['time'] - $a['time'];
		}
	);
	return $out;
}

/**
 * Bir istekte çalışılacak süre (saniye). Paylaşımlı sunucularda güvenli tarafta kalır.
 *
 * @return float
 */
function tiboyedek_budget() {
	$max = (int) ini_get( 'max_execution_time' );
	$b   = $max > 0 ? min( 20, max( 4, $max * 0.4 ) ) : 20;
	return (float) apply_filters( 'tiboyedek_time_budget', $b );
}

/**
 * Yeni yedek dosyası adı.
 *
 * @param bool $auto Zamanlanmış mı.
 * @return string
 */
function tiboyedek_new_name( $auto = false ) {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$path = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	$base = sanitize_title( $host . ( $path ? '-' . $path : '' ) );
	if ( '' === $base ) {
		$base = 'site';
	}
	$base = substr( preg_replace( '/[^a-z0-9-]/', '', $base ), 0, 60 );
	return $base . '-' . gmdate( 'Ymd-His' ) . ( $auto ? '-auto' : '' ) . '-' . strtolower( wp_generate_password( 6, false, false ) ) . '.tybk';
}

/**
 * Bayt boyutunu okunur yaz.
 *
 * @param int $b Bayt.
 * @return string
 */
function tiboyedek_size( $b ) {
	return size_format( (int) $b, $b >= 1048576 ? 1 : 0 );
}

/**
 * Göreli yolu (wp-content'e göre) temizle; güvensizse false.
 * Mutlak yol, sürücü harfi, "..", ".", boş parça, NUL ve denetim karakterleri reddedilir.
 *
 * @param string $rel Yol.
 * @return string|false
 */
function tiboyedek_safe_rel( $rel ) {
	$rel = str_replace( '\\', '/', (string) $rel );
	if ( '' === $rel || strlen( $rel ) > 1024 || preg_match( '/[\x00-\x1f]/', $rel ) || '/' === $rel[0] || preg_match( '/^[A-Za-z]:/', $rel ) || false !== strpos( $rel, '://' ) ) {
		return false;
	}
	foreach ( explode( '/', $rel ) as $part ) {
		if ( '' === $part || '.' === $part || '..' === $part ) {
			return false;
		}
	}
	return $rel;
}

/**
 * Klasörü içeriğiyle sil (yalnız TiboYedek klasörü içinde kullanılır).
 *
 * @param string $dir Klasör.
 */
function tiboyedek_rmdir( $dir ) {
	$root = realpath( tiboyedek_dir() );
	$real = realpath( $dir );
	if ( ! $root || ! $real || 0 !== strpos( $real, $root ) || $real === $root ) {
		return;
	}
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $real, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) {
		if ( $f->isDir() && ! $f->isLink() ) {
			rmdir( $f->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		} else {
			wp_delete_file( $f->getPathname() );
		}
	}
	rmdir( $real ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}

/**
 * Varsayılan yerinde olmayan klasörler (wp_upload_dir() ve WP_PLUGIN_DIR ile özelleştirilmiş; wp-content içinde ya da dışında).
 * Arşivde bunlar yine "uploads/" ve "plugins/" önekiyle durur; böylece yedek her sitede aynı biçimdedir.
 *
 * @return array Önek => mutlak yol.
 */
function tiboyedek_roots() {
	static $r = null;
	if ( null === $r ) {
		$r    = array();
		$c    = trailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		$up   = wp_upload_dir( null, false );
		$list = array(
			'uploads' => empty( $up['basedir'] ) ? '' : wp_normalize_path( $up['basedir'] ),
			'plugins' => wp_normalize_path( WP_PLUGIN_DIR ),
		);
		foreach ( $list as $k => $d ) {
			$d = untrailingslashit( $d );
			if ( '' !== $d && $c . $k !== $d && is_dir( $d ) ) {
				$r[ $k ] = $d;
			}
		}
	}
	return $r;
}

/**
 * Göreli yolun kök klasörü ve o köke göre kalan kısmı.
 *
 * @param string $rel Göreli yol.
 * @return array array( kök, kalan ).
 */
function tiboyedek_split_rel( $rel ) {
	foreach ( tiboyedek_roots() as $k => $d ) {
		if ( $rel === $k ) {
			return array( $d, '' );
		}
		if ( 0 === strpos( $rel, $k . '/' ) ) {
			return array( $d, substr( $rel, strlen( $k ) + 1 ) );
		}
	}
	return array( untrailingslashit( wp_normalize_path( WP_CONTENT_DIR ) ), $rel );
}

/**
 * Göreli yolun mutlak karşılığı.
 *
 * @param string $rel Göreli yol.
 * @return string
 */
function tiboyedek_abs( $rel ) {
	list( $base, $rest ) = tiboyedek_split_rel( $rel );
	return '' === $rest ? $base : $base . '/' . $rest;
}
