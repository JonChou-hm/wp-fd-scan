<?php
/**
 * Dosyalar: wp-content taraması, arşive yazma ve arşivden güvenli çıkarma (adım adım).
 *
 * @package TiboYedek
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hiçbir zaman yedeklenmeyen ve geri yüklenmeyen yollar (wp-content'e göre).
 * Sunucuya özgü eklentiler (db.php, object-cache.php…) taşınırsa yeni sitede veritabanı bağlantısını bozabilir.
 *
 * @return array
 */
function tiboyedek_never_paths() {
	return apply_filters(
		'tiboyedek_never_paths',
		array(
			tiboyedek_dir_name(),
			'plugins/tiboyedek',
			'plugins/tiboyedek-pro',
			'db.php',
			'object-cache.php',
			'advanced-cache.php',
			'db-error.php',
			'database',
			'upgrade',
			'upgrade-temp-backup',
			'debug.log',
			'ai1wm-backups',
			'updraft',
			'backups-dup-lite',
			'wflogs',
		)
	);
}

/**
 * Seçeneklere göre dışlanan yollar.
 *
 * @param array $opts Seçenekler.
 * @return array
 */
function tiboyedek_exclude_paths( $opts ) {
	$x = tiboyedek_never_paths();
	if ( ! empty( $opts['no_media'] ) ) {
		$x[] = 'uploads';
	}
	if ( ! empty( $opts['no_themes'] ) ) {
		$x[] = 'themes';
	}
	if ( ! empty( $opts['no_plugins'] ) ) {
		$x[] = 'plugins';
		$x[] = 'mu-plugins';
	}
	if ( ! empty( $opts['no_cache'] ) ) {
		$x = array_merge( $x, array( 'cache', 'et-cache', 'litespeed', 'w3tc-config', 'uploads/cache', 'uploads/et-cache', 'uploads/wpo-cache', 'uploads/siteground-optimizer-assets' ) );
	}
	return array_values( array_unique( (array) apply_filters( 'tiboyedek_exclude_paths', $x, $opts ) ) );
}

/**
 * Yol dışlanmış mı?
 *
 * @param string $rel Göreli yol.
 * @param array  $x   Dışlama listesi.
 * @return bool
 */
function tiboyedek_is_excluded( $rel, $x ) {
	foreach ( $x as $e ) {
		if ( $rel === $e || 0 === strpos( $rel, $e . '/' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Tarama adımı: klasör yığınıyla wp-content gezilir, dosya listesi bir metin dosyasına yazılır.
 *
 * @param array $job  İş.
 * @param float $stop Bitiş zamanı.
 * @return array
 */
function tiboyedek_files_scan_step( $job, $stop ) {
	$st = &$job['scan'];
	if ( ! isset( $st['stack'] ) ) {
		$st = array(
			'stack' => array_merge( array( '' ), array_keys( tiboyedek_roots() ) ),
			'files' => 0,
			'bytes' => 0,
			'x'     => tiboyedek_exclude_paths( $job['opts'] ),
		);
	}
	$list = $job['work'] . '/files.txt';
	$fh   = fopen( $list, 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$moved = tiboyedek_roots();
	while ( $st['stack'] && microtime( true ) < $stop ) {
		$rel = array_pop( $st['stack'] );
		$abs = '' === $rel ? WP_CONTENT_DIR : tiboyedek_abs( $rel );
		$dh  = opendir( $abs );
		if ( ! $dh ) {
			continue;
		}
		$buf = '';
		while ( false !== ( $e = readdir( $dh ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition, Generic.CodeAnalysis.AssignmentInCondition
			if ( '.' === $e || '..' === $e ) {
				continue;
			}
			$r = '' === $rel ? $e : $rel . '/' . $e;
			$p = $abs . '/' . $e;
			if ( ( '' === $rel && isset( $moved[ $e ] ) ) || in_array( untrailingslashit( wp_normalize_path( $p ) ), $moved, true ) ) {
				continue; // Özelleştirilmiş klasör kendi önekiyle ayrıca taranır.
			}
			if ( false === tiboyedek_safe_rel( $r ) || tiboyedek_is_excluded( $r, $st['x'] ) || is_link( $p ) ) {
				continue;
			}
			if ( is_dir( $p ) ) {
				$st['stack'][] = $r;
			} elseif ( is_file( $p ) && is_readable( $p ) ) {
				$sz   = (int) filesize( $p );
				$buf .= $r . "\t" . $sz . "\n";
				++$st['files'];
				$st['bytes'] += $sz;
			}
		}
		closedir( $dh );
		if ( '' !== $buf ) {
			fwrite( $fh, $buf ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$job['step_done'] = empty( $st['stack'] );
	$job['step_frac'] = $job['step_done'] ? 1 : 0.5;
	/* translators: %s: dosya sayısı */
	$job['msg'] = sprintf( __( 'Listing files: %s found', 'tiboyedek' ), number_format_i18n( $st['files'] ) );
	return $job;
}

/**
 * Paketleme adımı: paket bilgisi, veritabanı dökümü ve dosyalar arşive yazılır.
 * Yarıda kalan bir istek arşivi bozmaz: her adım başında dosya son kaydedilen boyuta kesilir.
 *
 * @param array $job  İş.
 * @param float $stop Bitiş zamanı.
 * @return array
 */
function tiboyedek_files_pack_step( $job, $stop ) {
	$ar = $job['archive'];
	$st = &$job['pack'];
	if ( ! isset( $st['size'] ) ) {
		$st = array(
			'size' => 0,
			'lpos' => 0,
			'cur'  => null,
			'done' => 0,
			'db'   => 0,
		);
	}
	$fh = fopen( $ar, 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! $fh ) {
		$job['error'] = __( 'Could not write the backup file. Check the free disk space.', 'tiboyedek' );
		return $job;
	}
	ftruncate( $fh, $st['size'] );
	fseek( $fh, $st['size'] );
	$chunk = 4 * 1048576;

	// Başlangıç: imza + paket bilgisi.
	$werr = __( 'Could not write the backup file. Check the free disk space.', 'tiboyedek' );
	if ( 0 === $st['size'] ) {
		if ( ! tiboyedek_write( $fh, TIBOYEDEK_MAGIC ) || ! tiboyedek_ar_add( $fh, '@package.json', (string) wp_json_encode( tiboyedek_package_info( $job ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$job['error'] = $werr;
			return $job;
		}
		$st['size'] = ftell( $fh );
	}

	// Veritabanı dökümü (büyük olabilir: parça parça kopyalanır).
	$dbf = $job['work'] . '/database.tybkdb';
	if ( 1 !== $st['db'] && is_file( $dbf ) ) {
		$res = tiboyedek_pack_big( $fh, $st, '@database.tybkdb', $dbf, $stop, $chunk );
		if ( ! empty( $st['werr'] ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$job['error'] = $werr;
			return $job;
		}
		if ( ! $res ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$job['msg'] = __( 'Adding the database to the backup…', 'tiboyedek' );
			return $job;
		}
		$st['db'] = 1;
	}

	// Dosyalar.
	$list = fopen( $job['work'] . '/files.txt', 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( $list ) {
		fseek( $list, $st['lpos'] );
		$nz = tiboyedek_nocompress_exts();
		while ( microtime( true ) < $stop ) {
			if ( $st['cur'] ) {
				$c = $st['cur'];
				if ( ! tiboyedek_pack_big( $fh, $st, $c['r'], tiboyedek_abs( $c['r'] ), $stop, $chunk ) ) {
					break; // Süre doldu ya da yazılamadı ($st['werr']).
				}
				$st['cur'] = null;
				++$st['done'];
				continue;
			}
			$line = fgets( $list );
			if ( false === $line ) {
				break;
			}
			$st['lpos'] = ftell( $list );
			$parts      = explode( "\t", rtrim( $line, "\n" ) );
			$rel        = $parts[0];
			$abs        = tiboyedek_abs( $rel );
			if ( ! is_file( $abs ) || ! is_readable( $abs ) ) {
				continue;
			}
			$size = (int) filesize( $abs );
			if ( $size > $chunk ) {
				$st['cur'] = array( 'r' => $rel );
				continue;
			}
			$data = (string) file_get_contents( $abs ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$ext  = strtolower( pathinfo( $rel, PATHINFO_EXTENSION ) );
			if ( ! tiboyedek_ar_add( $fh, $rel, $data, (int) filemtime( $abs ), ! in_array( $ext, $nz, true ) ) ) {
				$st['werr'] = 1;
				break;
			}
			$st['size'] = ftell( $fh );
			++$st['done'];
		}
		$eof = ! $st['cur'] && false === fgets( $list );
		fclose( $list ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	} else {
		$eof = true;
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! empty( $st['werr'] ) ) {
		$job['error'] = $werr;
		return $job;
	}
	$total            = max( 1, (int) $job['scan']['files'] );
	$job['step_done'] = $eof;
	$job['step_frac'] = min( 1, $st['done'] / $total );
	/* translators: 1: eklenen dosya, 2: toplam */
	$job['msg'] = sprintf( __( 'Adding files: %1$s of %2$s', 'tiboyedek' ), number_format_i18n( $st['done'] ), number_format_i18n( $total ) );
	return $job;
}

/**
 * Büyük bir dosyayı parça parça arşive ekle.
 *
 * @param resource $fh    Arşiv.
 * @param array    $st    Paketleme durumu (referans).
 * @param string   $path  Kayıt yolu.
 * @param string   $abs   Kaynak dosya.
 * @param float    $stop  Bitiş zamanı.
 * @param int      $chunk Parça boyutu.
 * @return bool Bitti mi.
 */
function tiboyedek_pack_big( $fh, &$st, $path, $abs, $stop, $chunk ) {
	if ( ! isset( $st['big'] ) || $st['big']['p'] !== $path ) {
		$size = is_file( $abs ) ? (int) filesize( $abs ) : 0;
		$okh  = tiboyedek_ar_write_head(
			$fh,
			array(
				'p' => $path,
				's' => $size,
				'o' => $size,
				'z' => 0,
				't' => is_file( $abs ) ? (int) filemtime( $abs ) : 0,
			)
		);
		if ( ! $okh ) {
			$st['werr'] = 1;
			return false;
		}
		$st['big']  = array(
			'p'    => $path,
			's'    => $size,
			'done' => 0,
		);
		$st['size'] = ftell( $fh );
	}
	$b   = &$st['big'];
	$src = fopen( $abs, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( $src ) {
		fseek( $src, $b['done'] );
	}
	while ( $b['done'] < $b['s'] ) {
		$want = min( $chunk, $b['s'] - $b['done'] );
		$data = $src ? fread( $src, $want ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! is_string( $data ) ) {
			$data = '';
		}
		if ( strlen( $data ) < $want ) {
			$data .= str_repeat( "\0", $want - strlen( $data ) ); // Dosya bu arada küçüldüyse bildirilen boyuta tamamla.
		}
		if ( ! tiboyedek_write( $fh, $data ) ) {
			$st['werr'] = 1;
			break;
		}
		$b['done'] += $want;
		$st['size'] = ftell( $fh );
		if ( microtime( true ) >= $stop && $b['done'] < $b['s'] ) {
			break;
		}
	}
	if ( $src ) {
		fclose( $src ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	if ( $b['done'] >= $b['s'] ) {
		unset( $st['big'] );
		return true;
	}
	return false;
}

/**
 * Paket bilgisi (@package.json).
 *
 * @param array $job İş.
 * @return array
 */
function tiboyedek_package_info( $job ) {
	global $wpdb, $wp_version;
	return apply_filters(
		'tiboyedek_package_info',
		array(
			'tybk'      => 1,
			'plugin'    => TIBOYEDEK_VERSION,
			'created'   => time(),
			'home'      => home_url(),
			'siteurl'   => site_url(),
			'abspath'   => untrailingslashit( str_replace( '\\', '/', ABSPATH ) ),
			'content'   => untrailingslashit( str_replace( '\\', '/', WP_CONTENT_DIR ) ),
			'prefix'    => $wpdb->base_prefix,
			'wp'        => $wp_version,
			'php'       => PHP_VERSION,
			'multisite' => is_multisite(),
			'name'      => get_bloginfo( 'name' ),
			'opts'      => $job['opts'],
			'files'     => isset( $job['scan']['files'] ) ? (int) $job['scan']['files'] : 0,
			'tables'    => isset( $job['db']['tables'] ) ? count( $job['db']['tables'] ) : 0,
		),
		$job
	);
}

/**
 * Çıkarma adımı: arşivdeki kayıtlar sırayla okunur; dosyalar wp-content altına güvenle yazılır.
 *
 * @param array $job  İş.
 * @param float $stop Bitiş zamanı.
 * @return array
 */
function tiboyedek_files_extract_step( $job, $stop ) {
	$file = $job['archive'];
	$size = (int) filesize( $file );
	$st   = &$job['ext'];
	if ( ! isset( $st['pos'] ) ) {
		$st = array(
			'pos'     => strlen( TIBOYEDEK_MAGIC ),
			'cur'     => null,
			'files'   => 0,
			'skipped' => 0,
		);
	}
	$fh = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! $fh ) {
		$job['error'] = __( 'The backup file cannot be opened.', 'tiboyedek' );
		return $job;
	}
	$never   = tiboyedek_never_paths();
	$chunk   = 4 * 1048576;
	$done    = false;
	$no_file = empty( $job['parts']['files'] );
	$no_med  = empty( $job['parts']['media'] );
	while ( microtime( true ) < $stop ) {
		if ( ! $st['cur'] ) {
			fseek( $fh, $st['pos'] );
			$h = tiboyedek_ar_read_head( $fh, $size );
			if ( null === $h ) {
				$done = true;
				break;
			}
			if ( false === $h ) {
				$job['error'] = __( 'The backup file is damaged or incomplete.', 'tiboyedek' );
				break;
			}
			$dest = '';
			if ( '@database.tybkdb' === $h['p'] ) {
				$dest = empty( $job['parts']['db'] ) ? '' : $job['work'] . '/database.tybkdb';
			} elseif ( '@' !== $h['p'][0] ) {
				$rel = tiboyedek_safe_rel( $h['p'] );
				$ok  = false !== $rel && ! tiboyedek_is_excluded( $rel, $never ) && ! $no_file && ! ( $no_med && 0 === strpos( $rel, 'uploads/' ) ) && ( empty( $job['parts']['only_media'] ) || 0 === strpos( $rel, 'uploads/' ) );
				$ok  = (bool) apply_filters( 'tiboyedek_restore_file', $ok, $rel, $job );
				if ( $ok ) {
					$dest = tiboyedek_restore_dest( $rel );
				}
				if ( '' === $dest ) {
					++$st['skipped'];
				}
			}
			$st['cur'] = array(
				'h'    => $h,
				'dest' => $dest,
				'done' => 0,
			);
		}
		$c = &$st['cur'];
		$h = $c['h'];
		if ( '' === $c['dest'] || is_link( $c['dest'] ) ) {
			$st['pos'] = $h['d'] + $h['s'];
			$st['cur'] = null;
			unset( $c );
			continue;
		}
		if ( $h['z'] ) {
			if ( ! function_exists( 'gzinflate' ) ) {
				$job['error'] = __( 'This backup is compressed, but the PHP zlib extension is missing on this server.', 'tiboyedek' );
				break;
			}
			fseek( $fh, $h['d'] );
			$data = $h['s'] ? gzinflate( (string) fread( $fh, $h['s'] ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( false === $data ) {
				$job['error'] = __( 'The backup file is damaged or incomplete.', 'tiboyedek' );
				break;
			}
			if ( strlen( $data ) !== file_put_contents( $c['dest'], $data ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				/* translators: %s: dosya yolu */
				$job['error'] = sprintf( __( 'Could not write %s. Check the free disk space and file permissions, then restore again.', 'tiboyedek' ), $h['p'] );
				break;
			}
			$c['done'] = $h['s'];
		} else {
			$out = fopen( $c['dest'], 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( ! $out ) {
				/* translators: %s: dosya yolu */
				$job['error'] = sprintf( __( 'Could not write %s. Check the free disk space and file permissions, then restore again.', 'tiboyedek' ), $h['p'] );
				break;
			} else {
				ftruncate( $out, $c['done'] );
				fseek( $out, $c['done'] );
				fseek( $fh, $h['d'] + $c['done'] );
				while ( $c['done'] < $h['s'] ) {
					$want = min( $chunk, $h['s'] - $c['done'] );
					$data = fread( $fh, $want ); // phpcs:ignore WordPress.WP.AlternativeFunctions
					if ( ! is_string( $data ) || '' === $data ) {
						break;
					}
					if ( ! tiboyedek_write( $out, $data ) ) {
						/* translators: %s: dosya yolu */
						$job['error'] = sprintf( __( 'Could not write %s. Check the free disk space and file permissions, then restore again.', 'tiboyedek' ), $h['p'] );
						break;
					}
					$c['done'] += strlen( $data );
					if ( microtime( true ) >= $stop ) {
						break;
					}
				}
				fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		if ( $c['done'] >= $h['s'] ) {
			if ( $h['t'] > 0 && '@' !== $h['p'][0] ) {
				touch( $c['dest'], $h['t'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Özgün değiştirilme zamanını korur.
			}
			if ( '@' !== $h['p'][0] ) {
				++$st['files'];
			}
			$st['pos'] = $h['d'] + $h['s'];
			$st['cur'] = null;
		}
		unset( $c );
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$job['step_done'] = $done;
	$job['step_frac'] = $size ? min( 1, $st['pos'] / $size ) : 1;
	/* translators: %s: dosya sayısı */
	$job['msg'] = sprintf( __( 'Restoring files: %s written', 'tiboyedek' ), number_format_i18n( $st['files'] ) );
	return $job;
}

/**
 * Geri yüklenecek dosyanın güvenli hedefi. Yol üzerindeki hiçbir klasör ve hedefin kendisi
 * sembolik bağlantı olamaz; klasörler ancak bu denetimden sonra oluşturulur ve sonuç wp-content içinde kalmalıdır.
 *
 * @param string $rel wp-content'e göre göreli yol (tiboyedek_safe_rel ile temizlenmiş).
 * @return string Hedef yol; güvenli değilse boş.
 */
function tiboyedek_restore_dest( $rel ) {
	list( $path, $rest ) = tiboyedek_split_rel( $rel );
	$root                = realpath( $path );
	if ( ! $root || '' === $rest ) {
		return '';
	}
	foreach ( explode( '/', $rest ) as $seg ) {
		$path .= '/' . $seg;
		if ( is_link( $path ) ) {
			return '';
		}
	}
	$dir = dirname( $path );
	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
	}
	$real = realpath( $dir );
	if ( ! $real || 0 !== strpos( $real . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR ) || is_link( $path ) ) {
		return '';
	}
	return $path;
}
