<?php
/**
 * Veritabanı dökümü ve geri yükleme (parça parça; düşük bellek ve süre sınırlarında çalışır).
 *
 * Döküm biçimi: her satırda bir JSON kaydı.
 *   {"c":1,"t":"posts","cols":[...],"sql":"CREATE TABLE `{{TYBK_PREFIX}}posts` ..."}
 *   {"t":"posts","r":[...]}  (ikili değerler {"b":"base64"} olarak saklanır)
 * Tablo adları önek olmadan yazılır; geri yüklemede hedef sitenin öneki kullanılır.
 *
 * @package TiboYedek
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TIBOYEDEK_PH', '{{TYBK_PREFIX}}' );

/**
 * Dökülecek tablolar (sitenin önekiyle başlayanlar).
 *
 * @return array
 */
function tiboyedek_db_tables() {
	global $wpdb;
	$t = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->base_prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$t = array_values( array_filter( (array) $t, 'is_string' ) );
	sort( $t );
	return apply_filters( 'tiboyedek_db_tables', $t );
}

/**
 * Tablo için WHERE koşulu (dışlama seçenekleri).
 *
 * @param string $table Tablo.
 * @param array  $opts  Seçenekler.
 * @return string
 */
function tiboyedek_db_where( $table, $opts ) {
	global $wpdb;
	$w = '';
	if ( $table === $wpdb->options ) {
		$w = $wpdb->prepare( 'option_name NOT LIKE %s AND option_name NOT LIKE %s', $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_site_transient_' ) . '%' );
	} elseif ( $table === $wpdb->comments && ! empty( $opts['no_spam'] ) ) {
		$w = "comment_approved <> 'spam'";
	} elseif ( $table === $wpdb->posts && ! empty( $opts['no_revisions'] ) ) {
		$w = "post_type <> 'revision'";
	}
	return (string) apply_filters( 'tiboyedek_db_where', $w, $table, $opts );
}

/**
 * Döküm adımı. Süre dolana kadar satır yazar.
 *
 * @param array $job  İş.
 * @param float $stop Bitiş zamanı (microtime).
 * @return array
 */
function tiboyedek_db_dump_step( $job, $stop ) {
	global $wpdb;
	$st = &$job['db'];
	if ( ! isset( $st['tables'] ) ) {
		$st = array(
			'tables' => tiboyedek_db_tables(),
			'i'      => 0,
			'off'    => 0,
			'size'   => 0,
			'rows'   => 0,
		);
	}
	$file = $job['work'] . '/database.tybkdb';
	$fh   = fopen( $file, 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! $fh ) {
		$job['error'] = __( 'Could not write the database dump.', 'tiboyedek' );
		return $job;
	}
	ftruncate( $fh, $st['size'] );
	fseek( $fh, $st['size'] );
	$plen = strlen( $wpdb->base_prefix );
	while ( $st['i'] < count( $st['tables'] ) && microtime( true ) < $stop ) {
		$table = $st['tables'][ $st['i'] ];
		$short = substr( $table, $plen );
		if ( 0 === $st['off'] ) {
			$row = $wpdb->get_row( 'SHOW CREATE TABLE `' . esc_sql( $table ) . '`', ARRAY_N ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
			if ( ! is_array( $row ) || empty( $row[1] ) ) {
				++$st['i'];
				continue;
			}
			$sql  = preg_replace( '/^CREATE TABLE\s+`[^`]+`/i', 'CREATE TABLE `' . TIBOYEDEK_PH . $short . '`', (string) $row[1] );
			$sql  = preg_replace( '/\sAUTO_INCREMENT=\d+/i', '', $sql );
			$cols = $wpdb->get_col( 'SHOW COLUMNS FROM `' . esc_sql( $table ) . '`' ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
			fwrite( $fh, wp_json_encode( array( 'c' => 1, 't' => $short, 'cols' => $cols, 'sql' => $sql ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$where = tiboyedek_db_where( $table, $job['opts'] );
		$limit = (int) apply_filters( 'tiboyedek_db_chunk', 500 );
		$rows  = $wpdb->get_results( 'SELECT * FROM `' . esc_sql( $table ) . '`' . ( $where ? ' WHERE ' . $where : '' ) . ' LIMIT ' . (int) $st['off'] . ', ' . $limit, ARRAY_N ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
		$buf   = '';
		foreach ( (array) $rows as $r ) {
			foreach ( $r as $k => $v ) {
				if ( is_string( $v ) && '' !== $v && ! preg_match( '//u', $v ) ) {
					$r[ $k ] = array( 'b' => base64_encode( $v ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				}
			}
			$buf .= wp_json_encode( array( 't' => $short, 'r' => $r ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
		}
		if ( '' !== $buf ) {
			fwrite( $fh, $buf ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		$n            = is_array( $rows ) ? count( $rows ) : 0;
		$st['rows']  += $n;
		$st['off']   += $n;
		if ( $n < $limit ) {
			++$st['i'];
			$st['off'] = 0;
		}
		$st['size'] = ftell( $fh );
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$total             = max( 1, count( $st['tables'] ) );
	$job['step_frac']  = min( 1, $st['i'] / $total );
	$job['step_done']  = $st['i'] >= count( $st['tables'] );
	/* translators: 1: tablo sayısı, 2: toplam */
	$job['msg'] = sprintf( __( 'Exporting database: table %1$d of %2$d', 'tiboyedek' ), min( $st['i'] + 1, $total ), $total );
	return $job;
}

/**
 * CREATE TABLE ifadesini hedef sunucuya uyarla.
 *
 * @param string $sql   İfade.
 * @param string $table Hedef tablo.
 * @return string
 */
function tiboyedek_db_fix_create( $sql, $table ) {
	global $wpdb;
	// Yalnız tek bir CREATE TABLE ifadesine izin ver.
	if ( ! preg_match( '/^CREATE TABLE\s+`[^`]+`\s*\(/i', $sql ) ) {
		return '';
	}
	$sql = preg_replace( '/^CREATE TABLE\s+`[^`]+`/i', 'CREATE TABLE `' . $table . '`', $sql );
	if ( ! $wpdb->has_cap( 'utf8mb4_520' ) ) {
		$sql = str_ireplace( array( 'utf8mb4_0900_ai_ci', 'utf8mb4_unicode_520_ci' ), 'utf8mb4_unicode_ci', $sql );
	} else {
		$sql = str_ireplace( 'utf8mb4_0900_ai_ci', 'utf8mb4_unicode_520_ci', $sql );
	}
	if ( ! $wpdb->has_cap( 'utf8mb4' ) ) {
		$sql = str_ireplace( 'utf8mb4', 'utf8', $sql );
	}
	return $sql;
}

/**
 * Geri yükleme adımı: döküm geçici önekli tablolara yazılır, adres/yol değişimi yazarken yapılır.
 * Sitenin çalışan tabloları "swap" adımına kadar değişmez; böylece oturum adımlar boyunca geçerli kalır.
 *
 * @param array $job  İş.
 * @param float $stop Bitiş zamanı.
 * @return array
 */
function tiboyedek_db_import_step( $job, $stop ) {
	global $wpdb;
	$file = $job['work'] . '/database.tybkdb';
	if ( empty( $job['parts']['db'] ) || ! is_file( $file ) ) {
		$job['step_done'] = true;
		return $job;
	}
	$st = &$job['dbi'];
	if ( ! isset( $st['pos'] ) ) {
		$st = array(
			'pos'    => 0,
			'tables' => array(),
			'cols'   => array(),
			'rows'   => 0,
			'errors' => 0,
		);
	}
	$size = (int) filesize( $file );
	$fh   = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! $fh ) {
		$job['error'] = __( 'Could not read the database dump.', 'tiboyedek' );
		return $job;
	}
	fseek( $fh, $st['pos'] );
	$tmp   = $job['tmp_prefix'];
	$pairs = $job['pairs'];
	$wpdb->suppress_errors( true );
	$batch = array();
	$blen  = 0;
	$btab  = '';
	$flush = function () use ( &$batch, &$blen, &$btab, &$st, $wpdb, $tmp ) {
		if ( ! $batch ) {
			return;
		}
		$cols = '`' . implode( '`,`', array_map( 'esc_sql', $st['cols'][ $btab ] ) ) . '`';
		$q    = 'INSERT INTO `' . esc_sql( $tmp . $btab ) . '` (' . $cols . ') VALUES ' . implode( ',', $batch );
		if ( false === $wpdb->query( $q ) ) { // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
			++$st['errors'];
			if ( empty( $st['first_error'] ) ) {
				$st['first_error'] = substr( (string) $wpdb->last_error, 0, 300 );
			}
		}
		$batch = array();
		$blen  = 0;
	};
	while ( microtime( true ) < $stop ) {
		$line = fgets( $fh );
		if ( false === $line ) {
			break;
		}
		$d = json_decode( $line, true );
		if ( ! is_array( $d ) || ! isset( $d['t'] ) || ! is_string( $d['t'] ) || ! preg_match( '/^[A-Za-z0-9_$-]{1,64}$/', $d['t'] ) ) {
			$st['pos'] = ftell( $fh );
			continue;
		}
		$short = $d['t'];
		if ( ! empty( $d['c'] ) ) {
			$flush();
			$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $tmp . $short ) . '`' ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
			$cols = array_values( array_filter( (array) $d['cols'], 'is_string' ) );
			$csql = tiboyedek_db_fix_create( (string) $d['sql'], $tmp . $short );
			$bad  = '' === $csql || ! $cols || count( $cols ) !== count( preg_grep( '/^[A-Za-z0-9_$ -]{1,64}$/', $cols ) );
			$ok   = $bad ? false : $wpdb->query( $csql ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
			if ( false === $ok ) {
				++$st['errors'];
				if ( empty( $st['first_error'] ) ) {
					$st['first_error'] = $bad ? __( 'The backup contains an invalid table definition.', 'tiboyedek' ) : substr( (string) $wpdb->last_error, 0, 300 );
				}
			} else {
				$st['tables'][]       = $short;
				$st['cols'][ $short ] = $cols;
				$st['sql'][ $short ]  = (string) $d['sql'];
			}
			$st['pos']            = ftell( $fh );
			continue;
		}
		if ( ! isset( $st['cols'][ $short ], $d['r'] ) || ! is_array( $d['r'] ) || count( $d['r'] ) !== count( $st['cols'][ $short ] ) ) {
			$st['pos'] = ftell( $fh );
			continue;
		}
		if ( $btab !== $short ) {
			$flush();
			$btab = $short;
		}
		$vals = array();
		foreach ( $d['r'] as $v ) {
			if ( null === $v ) {
				$vals[] = 'NULL';
				continue;
			}
			if ( is_array( $v ) && isset( $v['b'] ) ) {
				$v = (string) base64_decode( (string) $v['b'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			} else {
				$v = tiboyedek_sr_value( (string) $v, $pairs );
			}
			$vals[] = "'" . $wpdb->remove_placeholder_escape( esc_sql( $v ) ) . "'";
		}
		$tuple   = '(' . implode( ',', $vals ) . ')';
		$batch[] = $tuple;
		$blen   += strlen( $tuple );
		++$st['rows'];
		$st['pos'] = ftell( $fh );
		if ( $blen > 400000 || count( $batch ) >= 100 ) {
			$flush();
		}
	}
	$flush();
	$wpdb->suppress_errors( false );
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$job['step_frac'] = $size ? min( 1, $st['pos'] / $size ) : 1;
	$job['step_done'] = $st['pos'] >= $size;
	$job['msg']       = __( 'Restoring database…', 'tiboyedek' );
	return $job;
}

/**
 * Son adım: geçici tabloları yerine koy, önekli anahtarları düzelt, etkin eklentiyi koru.
 *
 * @param array $job İş.
 * @return array
 */
function tiboyedek_db_swap( $job ) {
	global $wpdb;
	if ( empty( $job['parts']['db'] ) || empty( $job['dbi']['tables'] ) ) {
		return $job;
	}
	// Bir tablo ya da satır grubu yazılamadıysa canlı tablolara dokunulmaz; geçici tablolar silinir.
	if ( ! empty( $job['dbi']['errors'] ) ) {
		foreach ( $job['dbi']['tables'] as $short ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $job['tmp_prefix'] . $short ) . '`' ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır.
		}
		/* translators: %s: veritabanı hata iletisi */
		$job['error'] = sprintf( __( 'The database could not be restored, so the database of this site was left unchanged. First error: %s', 'tiboyedek' ), isset( $job['dbi']['first_error'] ) ? (string) $job['dbi']['first_error'] : '' );
		return $job;
	}
	$tmp    = $job['tmp_prefix'];
	$new    = $wpdb->base_prefix;
	$old    = (string) $job['package']['prefix'];
	$tables = $job['dbi']['tables'];

	// 1) Önekli seçenek ve kullanıcı meta anahtarlarını (wp_user_roles, wp_capabilities…) yeni öneke çevir.
	if ( $old !== $new ) {
		if ( in_array( 'options', $tables, true ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE `' . esc_sql( $tmp . 'options' ) . '` SET option_name = CONCAT( %s, SUBSTRING( option_name, %d ) ) WHERE option_name LIKE %s', $new, strlen( $old ) + 1, $wpdb->esc_like( $old ) . '%' ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
		}
		if ( in_array( 'usermeta', $tables, true ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE `' . esc_sql( $tmp . 'usermeta' ) . '` SET meta_key = CONCAT( %s, SUBSTRING( meta_key, %d ) ) WHERE meta_key LIKE %s', $new, strlen( $old ) + 1, $wpdb->esc_like( $old ) . '%' ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
		}
	}

	// 2) Bu eklenti(ler) içe aktarılan sitede de etkin kalsın; yedek klasörü adı korunur.
	if ( in_array( 'options', $tables, true ) ) {
		$ot  = '`' . esc_sql( $tmp . 'options' ) . '`';
		$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM ' . $ot . ' WHERE option_name = %s', 'active_plugins' ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
		$act = is_string( $raw ) && is_serialized( $raw ) ? unserialize( $raw, array( 'allowed_classes' => false ) ) : array(); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$act = is_array( $act ) ? array_values( array_filter( $act, 'is_string' ) ) : array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $p ) {
			if ( is_string( $p ) && 0 === strpos( $p, 'tiboyedek' ) && ! in_array( $p, $act, true ) ) {
				$act[] = $p;
			}
		}
		$keep = array(
			'active_plugins' => serialize( $act ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			'tiboyedek_dir'  => tiboyedek_dir_name(),
		);
		$keep = apply_filters( 'tiboyedek_keep_options', $keep, $job );
		foreach ( $keep as $name => $val ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $ot . ' WHERE option_name = %s', $name ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
			$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . $ot . ' (option_name, option_value, autoload) VALUES (%s, %s, %s)', $name, $val, 'yes' ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $ot . ' WHERE option_name = %s', 'rewrite_rules' ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
	}

	// 3) Tabloları yerine koy. Önce eski tablolar yedek adına alınır; bir sorun olursa geri döndürülür.
	$exists = function ( $t ) use ( $wpdb ) {
		return $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
	};
	$rename = function ( $from, $to ) use ( $wpdb, $exists ) {
		$wpdb->query( 'ALTER TABLE `' . esc_sql( $from ) . '` RENAME TO `' . esc_sql( $to ) . '`' ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
		return $exists( $to ) && ! $exists( $from );
	};
	// Yeniden adlandırma destekleniyor mu? (Bazı veritabanı katmanlarında sessizce yok sayılır.)
	$probe = $tmp . 'zzprobe';
	$wpdb->query( 'CREATE TABLE `' . esc_sql( $probe ) . '` (id int NOT NULL, PRIMARY KEY (id))' ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
	$can_rename = $rename( $probe, $probe . '2' );
	$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $probe ) . '`' ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
	$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $probe . '2' ) . '`' ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.

	if ( $can_rename ) {
		$bak  = 'tybkold' . substr( $tmp, 4 );
		$done = array();
		$ok   = true;
		foreach ( $tables as $short ) {
			$had = $exists( $new . $short );
			if ( $had && ! $rename( $new . $short, $bak . $short ) ) {
				$ok = false;
				break;
			}
			if ( ! $rename( $tmp . $short, $new . $short ) ) {
				if ( $had ) {
					$rename( $bak . $short, $new . $short );
				}
				$ok = false;
				break;
			}
			$done[ $short ] = $had;
		}
		if ( ! $ok ) {
			foreach ( $done as $short => $had ) {
				$rename( $new . $short, $tmp . $short );
				if ( $had ) {
					$rename( $bak . $short, $new . $short );
				}
			}
			$job['error'] = __( 'The database tables could not be replaced. Your site was left unchanged.', 'tiboyedek' );
			return $job;
		}
		foreach ( $done as $short => $had ) {
			if ( $had ) {
				$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $bak . $short ) . '`' ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
			}
		}
	} else {
		// Kopyalama yöntemi: tablo yeniden oluşturulur ve satırlar geçici tablodan aktarılır.
		foreach ( $tables as $short ) {
			$cols = '`' . implode( '`,`', array_map( 'esc_sql', $job['dbi']['cols'][ $short ] ) ) . '`';
			$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $new . $short ) . '`' ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
			$wpdb->query( tiboyedek_db_fix_create( (string) $job['dbi']['sql'][ $short ], $new . $short ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
			$wpdb->query( 'INSERT INTO `' . esc_sql( $new . $short ) . '` (' . $cols . ') SELECT ' . $cols . ' FROM `' . esc_sql( $tmp . $short ) . '`' ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
			$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $tmp . $short ) . '`' ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
		}
	}
	wp_cache_flush();
	return $job;
}

/**
 * Yarım kalan bir içe aktarmanın geçici tablolarını sil.
 *
 * @param string $tmp Geçici önek.
 */
function tiboyedek_db_drop_tmp( $tmp ) {
	global $wpdb;
	if ( ! preg_match( '/^tybk[a-z0-9]{4}_$/', $tmp ) ) {
		return;
	}
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $tmp ) . '%' ) ) as $t ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $t ) . '`' ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Tablo adları önekten üretilir ve esc_sql ile kaçışlanır; değerler esc_sql ile kaçışlanır.
	}
}
