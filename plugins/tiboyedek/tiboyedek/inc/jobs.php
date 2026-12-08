<?php
/**
 * İş motoru: dışa ve içe aktarma, kısa isteklerle adım adım yürür.
 *
 * İş durumu veritabanında değil, korumalı klasörde bir JSON dosyasında tutulur; böylece içe aktarma
 * veritabanını değiştirirken de iş kaybolmaz. Pro eklentisi "tiboyedek_job_steps" ve
 * "tiboyedek_step_handlers" süzgeçleriyle yeni adımlar ekler (şifreleme, uzak hedefe yükleme…).
 *
 * @package TiboYedek
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adım işleyicileri: ad => callable( $job, $stop ) : $job.
 *
 * @return array
 */
function tiboyedek_step_handlers() {
	return apply_filters(
		'tiboyedek_step_handlers',
		array(
			'scan'   => 'tiboyedek_files_scan_step',
			'db'     => 'tiboyedek_db_dump_step',
			'pack'   => 'tiboyedek_files_pack_step',
			'finish' => 'tiboyedek_export_finish_step',
			'verify' => 'tiboyedek_import_verify_step',
			'files'  => 'tiboyedek_files_extract_step',
			'dbi'    => 'tiboyedek_db_import_step',
			'swap'   => 'tiboyedek_import_swap_step',
		)
	);
}

/**
 * İş kimliği geçerli mi?
 *
 * @param string $id Kimlik.
 * @return bool
 */
function tiboyedek_job_id_ok( $id ) {
	return is_string( $id ) && (bool) preg_match( '/^[a-z0-9]{16}$/', $id );
}

/**
 * İş dosyası yolu.
 *
 * @param string $id Kimlik.
 * @return string
 */
function tiboyedek_job_file( $id ) {
	return tiboyedek_dir( 'work' ) . '/job-' . $id . '.json';
}

/**
 * İşi kaydet (önce geçici dosyaya yazılır, sonra yer değiştirilir).
 *
 * @param array $job İş.
 */
function tiboyedek_job_save( $job ) {
	$f = tiboyedek_job_file( $job['id'] );
	file_put_contents( $f . '.tmp', wp_json_encode( $job, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	rename( $f . '.tmp', $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}

/**
 * İşi yükle.
 *
 * @param string $id Kimlik.
 * @return array|null
 */
function tiboyedek_job_load( $id ) {
	if ( ! tiboyedek_job_id_ok( $id ) ) {
		return null;
	}
	$f = tiboyedek_job_file( $id );
	if ( ! is_file( $f ) ) {
		return null;
	}
	$j = json_decode( (string) file_get_contents( $f ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return is_array( $j ) && isset( $j['id'] ) && $j['id'] === $id ? $j : null;
}

/**
 * Bir günden eski yarım işleri temizle.
 */
function tiboyedek_jobs_gc() {
	$w = tiboyedek_dir( 'work' );
	foreach ( (array) glob( $w . '/*' ) as $p ) {
		if ( ! is_string( $p ) || in_array( basename( $p ), array( 'index.php', 'index.html', '.htaccess', 'web.config' ), true ) ) {
			continue;
		}
		if ( time() - (int) filemtime( $p ) > DAY_IN_SECONDS ) {
			if ( is_dir( $p ) ) {
				tiboyedek_rmdir( $p );
			} else {
				wp_delete_file( $p );
			}
		}
	}
}

/**
 * Yeni iş oluştur.
 *
 * @param string $type 'export' ya da 'import'.
 * @param array  $opts Seçenekler (temizlenmiş).
 * @param array  $more Ek alanlar.
 * @return array
 */
function tiboyedek_job_create( $type, $opts, $more = array() ) {
	tiboyedek_jobs_gc();
	$id   = strtolower( wp_generate_password( 16, false, false ) );
	$work = tiboyedek_dir( 'work' ) . '/' . $id;
	wp_mkdir_p( $work );
	tiboyedek_protect( $work );
	$steps = 'export' === $type ? array( 'scan', 'db', 'pack', 'finish' ) : array( 'verify', 'files', 'dbi', 'swap' );
	$job   = array_merge(
		array(
			'id'        => $id,
			'type'      => $type,
			'created'   => time(),
			'opts'      => $opts,
			'work'      => $work,
			'si'        => 0,
			'step_frac' => 0,
			'step_done' => false,
			'msg'       => '',
			'error'     => '',
			'done'      => false,
			'auto'      => false,
			'result'    => array(),
		),
		$more
	);
	if ( 'export' === $type ) {
		$job['archive'] = $work . '/backup.tybk';
	}
	$job['steps'] = array_values( (array) apply_filters( 'tiboyedek_job_steps', $steps, $job ) );
	tiboyedek_job_save( $job );
	return $job;
}

/**
 * İşi süre bütçesi içinde ilerlet.
 *
 * @param string     $id     Kimlik.
 * @param float|null $budget Saniye.
 * @return array Durum.
 */
function tiboyedek_job_run( $id, $budget = null ) {
	$job = tiboyedek_job_load( $id );
	if ( ! $job ) {
		return array( 'error' => __( 'This task no longer exists. Please start again.', 'tiboyedek' ) );
	}
	if ( $job['done'] || $job['error'] ) {
		return tiboyedek_job_status( $job );
	}
	wp_raise_memory_limit( 'admin' );
	$stop     = microtime( true ) + ( null === $budget ? tiboyedek_budget() : (float) $budget );
	$handlers = tiboyedek_step_handlers();
	while ( ! $job['done'] && ! $job['error'] ) {
		$name = $job['steps'][ $job['si'] ];
		if ( ! isset( $handlers[ $name ] ) || ! is_callable( $handlers[ $name ] ) ) {
			/* translators: %s: adım adı */
			$job['error'] = sprintf( __( 'Unknown step: %s', 'tiboyedek' ), $name );
			break;
		}
		$job['step_done'] = false;
		$job              = call_user_func( $handlers[ $name ], $job, $stop );
		if ( $job['error'] ) {
			break;
		}
		if ( $job['step_done'] ) {
			++$job['si'];
			$job['step_frac'] = 0;
			if ( $job['si'] >= count( $job['steps'] ) ) {
				$job['done'] = true;
				$job['msg']  = '';
				do_action( 'tiboyedek_job_done', $job );
				break;
			}
			// İçe aktarmada tablolar değiştirildikten sonra oturum düşer: kalan adımlar aynı istekte biter.
			if ( ! empty( $job['swapped'] ) ) {
				continue;
			}
		}
		if ( microtime( true ) >= $stop ) {
			break;
		}
	}
	if ( $job['error'] ) {
		tiboyedek_job_fail( $job );
	}
	if ( is_file( tiboyedek_job_file( $job['id'] ) ) ) {
		tiboyedek_job_save( $job );
	}
	return tiboyedek_job_status( $job );
}

/**
 * Başarısız iş: geçici tabloları ve dosyaları temizle.
 *
 * @param array $job İş.
 */
function tiboyedek_job_fail( $job ) {
	if ( ! empty( $job['tmp_prefix'] ) && empty( $job['swapped'] ) ) {
		tiboyedek_db_drop_tmp( $job['tmp_prefix'] );
	}
	if ( ! empty( $job['work'] ) && is_dir( $job['work'] ) ) {
		tiboyedek_rmdir( $job['work'] );
	}
	do_action( 'tiboyedek_job_failed', $job );
}

/**
 * İşi iptal et.
 *
 * @param string $id Kimlik.
 */
function tiboyedek_job_cancel( $id ) {
	$job = tiboyedek_job_load( $id );
	if ( ! $job || ! empty( $job['swapped'] ) ) {
		return;
	}
	tiboyedek_job_fail( $job );
	wp_delete_file( tiboyedek_job_file( $id ) );
}

/**
 * İstemciye gönderilen durum.
 *
 * @param array $job İş.
 * @return array
 */
function tiboyedek_job_status( $job ) {
	$n = max( 1, count( $job['steps'] ) );
	$p = $job['done'] ? 100 : (int) floor( ( $job['si'] + min( 1, (float) $job['step_frac'] ) ) / $n * 100 );
	return array(
		'id'       => $job['id'],
		'done'     => (bool) $job['done'],
		'error'    => (string) $job['error'],
		'progress' => min( 100, max( 0, $p ) ),
		'msg'      => (string) $job['msg'],
		'step'     => isset( $job['steps'][ $job['si'] ] ) ? $job['steps'][ $job['si'] ] : '',
		'result'   => $job['result'],
	);
}

/* ------------------------------------------------------------------ Dışa aktarma */

/**
 * Dışa aktarma seçenekleri (yalnız bilinen anahtarlar; değerler 0/1).
 *
 * @param array $in Ham (önceden temizlenmiş) girdi.
 * @return array
 */
function tiboyedek_export_opts( $in ) {
	$o = array();
	foreach ( array( 'no_media', 'no_themes', 'no_plugins', 'no_spam', 'no_revisions', 'no_cache' ) as $k ) {
		$o[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
	}
	return (array) apply_filters( 'tiboyedek_export_opts', $o, $in );
}

/**
 * Son adım: arşivi yedek klasörüne taşı.
 *
 * @param array $job İş.
 * @return array
 */
function tiboyedek_export_finish_step( $job ) {
	$name = tiboyedek_new_name( ! empty( $job['auto'] ) );
	$dest = tiboyedek_dir() . '/' . $name;
	if ( ! is_file( $job['archive'] ) || ! rename( $job['archive'], $dest ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		$job['error'] = __( 'Could not save the backup file.', 'tiboyedek' );
		return $job;
	}
	$job['archive'] = $dest;
	$job['result']  = array(
		'name' => $name,
		'size' => tiboyedek_size( (int) filesize( $dest ) ),
		'url'  => tiboyedek_download_url( $name ),
	);
	tiboyedek_rmdir( $job['work'] );
	if ( ! empty( $job['auto'] ) ) {
		tiboyedek_retention();
	}
	$job['step_done'] = true;
	return $job;
}

/**
 * Yedek indirme adresi.
 *
 * @param string $name Dosya.
 * @return string
 */
function tiboyedek_download_url( $name ) {
	return add_query_arg(
		array(
			'action'   => 'tiboyedek_download',
			'file'     => rawurlencode( $name ),
			'_wpnonce' => wp_create_nonce( 'tiboyedek_download' ),
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * Zamanlanmış yedeklerden yalnız son N tanesini tut.
 */
function tiboyedek_retention() {
	$keep = max( 1, (int) tiboyedek_get( 'keep' ) );
	$i    = 0;
	foreach ( tiboyedek_backups() as $b ) {
		if ( $b['auto'] && ++$i > $keep ) {
			wp_delete_file( $b['path'] );
		}
	}
}

/* ------------------------------------------------------------------ İçe aktarma */

/**
 * Doğrulama: paket bilgisi, uyumluluk, değiştirme çiftleri ve geçici önek.
 *
 * @param array $job İş.
 * @return array
 */
function tiboyedek_import_verify_step( $job ) {
	$p = tiboyedek_ar_package( $job['archive'] );
	if ( is_wp_error( $p ) ) {
		$job['error'] = $p->get_error_message();
		return $job;
	}
	if ( ! empty( $p['multisite'] ) !== is_multisite() ) {
		$job['error'] = __( 'A multisite network backup can only be restored to a multisite network, and a single site backup only to a single site.', 'tiboyedek' );
		return $job;
	}
	$job['package'] = $p;
	$pairs          = tiboyedek_sr_pairs( $p['home'], home_url(), $p['abspath'], str_replace( '\\', '/', ABSPATH ) );
	if ( ! empty( $p['siteurl'] ) && $p['siteurl'] !== $p['home'] ) {
		$pairs = array_merge( tiboyedek_sr_pairs( $p['siteurl'], site_url(), '', '' ), $pairs );
	}
	// İçerik klasörünün yolu her durumda eşlenir (kaynak veya hedef özel bir konumda olabilir); özel yol, genel yoldan önce gelir.
	if ( ! empty( $p['content'] ) ) {
		$pairs = array_merge( tiboyedek_sr_pairs( '', '', $p['content'], str_replace( '\\', '/', WP_CONTENT_DIR ) ), $pairs );
	}
	$job['pairs']      = $pairs;
	$job['tmp_prefix'] = 'tybk' . strtolower( wp_generate_password( 4, false, false ) ) . '_';
	$rp                = isset( $job['opts']['restore_parts'] ) ? $job['opts']['restore_parts'] : 'all';
	$parts             = array(
		'db'    => (int) in_array( $rp, array( 'all', 'db' ), true ),
		'files' => (int) in_array( $rp, array( 'all', 'media', 'files' ), true ),
		'media' => (int) in_array( $rp, array( 'all', 'media' ), true ),
		'only_media' => (int) ( 'media' === $rp ),
	);
	$job['parts']      = (array) apply_filters( 'tiboyedek_import_parts', $parts, $job );
	$job['step_done']  = true;
	$job['msg']        = __( 'Backup verified.', 'tiboyedek' );
	return $job;
}

/**
 * Son adım: veritabanını değiştir ve temizle. Bundan sonra kullanıcı içe aktarılan sitenin hesabıyla girer.
 *
 * @param array $job İş.
 * @return array
 */
function tiboyedek_import_swap_step( $job ) {
	$job = tiboyedek_db_swap( $job );
	if ( $job['error'] ) {
		return $job;
	}
	$job['swapped'] = ! empty( $job['parts']['db'] );
	$errs           = isset( $job['dbi']['errors'] ) ? (int) $job['dbi']['errors'] : 0;
	$job['result']  = array(
		'files'    => isset( $job['ext']['files'] ) ? (int) $job['ext']['files'] : 0,
		'rows'     => isset( $job['dbi']['rows'] ) ? (int) $job['dbi']['rows'] : 0,
		'db_errors' => $errs,
		'db_error' => isset( $job['dbi']['first_error'] ) ? (string) $job['dbi']['first_error'] : '',
		'from'     => (string) $job['package']['home'],
		'relogin'  => (bool) $job['swapped'],
		'login'    => wp_login_url( admin_url( 'admin.php?page=tiboyedek' ) ),
	);
	if ( ! empty( $job['work'] ) && is_dir( $job['work'] ) ) {
		tiboyedek_rmdir( $job['work'] );
	}
	if ( function_exists( 'flush_rewrite_rules' ) && empty( $job['swapped'] ) ) {
		flush_rewrite_rules( false );
	}
	$job['step_done'] = true;
	return $job;
}
