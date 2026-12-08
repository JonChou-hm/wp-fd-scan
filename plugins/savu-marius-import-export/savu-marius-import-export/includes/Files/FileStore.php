<?php
/**
 * Fișierele încărcate: `wp-content/uploads/savu-marius-import-export/`, protejat (index.php + .htaccess deny), cu nume aleator (PRD §5, pasul 1).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Files;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Salvare, ștergere și curățare automată.
 */
class FileStore {

	/**
	 * Subfolderul din uploads.
	 */
	const DIR = 'savu-marius-import-export';

	/**
	 * Singurele tipuri acceptate la încărcare, verificate de WordPress (wp_check_filetype_and_ext) doar pentru acest upload.
	 */
	const MIMES = array(
		'csv'  => 'text/csv',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
	);

	/**
	 * Folderul (creat și protejat la prima folosire).
	 *
	 * @return string|WP_Error Calea, cu „/” la final.
	 */
	public static function dir() {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return new WP_Error( 'smie_uploads', $uploads['error'] );
		}
		$dir = trailingslashit( $uploads['basedir'] ) . self::DIR . '/';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'smie_uploads', __( 'The folder for uploaded files could not be created. Check that wp-content/uploads is writable.', 'savu-marius-import-export' ) );
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- fișiere mici de protecție.
		if ( ! is_file( $dir . 'index.php' ) ) {
			file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" );
		}
		if ( ! is_file( $dir . '.htaccess' ) ) {
			file_put_contents( $dir . '.htaccess', "# Apache 2.4\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n# Apache 2.2\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n" );
		}
		// phpcs:enable
		return $dir;
	}

	/**
	 * Salvează un fișier încărcat.
	 *
	 * @param string $tmp_path Fișierul temporar (din $_FILES sau, în teste, o copie locală).
	 * @param string $name     Numele original.
	 * @return array{path: string, name: string, type: string}|WP_Error
	 */
	public static function store( $tmp_path, $name ) {
		$name = sanitize_file_name( wp_basename( (string) $name ) );
		$type = Table::type_from_name( $name );
		if ( '' === $type ) {
			return new WP_Error( 'smie_file_type', __( 'Only .csv and .xlsx files can be imported. If you have an .xls file, open it in Excel and save it as .xlsx or CSV.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		if ( ! is_file( $tmp_path ) || ! filesize( $tmp_path ) ) {
			return new WP_Error( 'smie_file_empty', __( 'The uploaded file is empty.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		if ( 'xlsx' === $type && ! self::is_zip( $tmp_path ) ) {
			return new WP_Error( 'smie_file_type', __( 'The file has the .xlsx extension but is not a valid Excel file. Open it in Excel and save it again as .xlsx or CSV.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		$dir = self::dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$path = self::save( $tmp_path, $dir, 'xlsx' === $type ? 'xlsx' : 'csv' );
		if ( is_wp_error( $path ) ) {
			return $path;
		}
		if ( '' === $path ) {
			return new WP_Error( 'smie_file_save', __( 'The file could not be saved on the server. Check that wp-content/uploads is writable.', 'savu-marius-import-export' ), array( 'status' => 500 ) );
		}
		return array(
			'path' => $path,
			'name' => $name,
			'type' => $type,
		);
	}

	/**
	 * Mută fișierul în folderul plugin-ului prin funcțiile WordPress (`wp_handle_upload` pentru fișierele din $_FILES,
	 * `wp_handle_sideload` pentru cele locale, din teste), cu nume aleator: fișierul nu poate fi ghicit și nu poate fi
	 * accesat prin URL. Pe lângă verificarea din `store()` (extensie + conținut .xlsx), WordPress verifică tipul real
	 * al conținutului (wp_check_filetype_and_ext), acceptând doar .csv și .xlsx (MIMES).
	 *
	 * @param string $tmp_path Fișierul temporar.
	 * @param string $dir      Folderul plugin-ului.
	 * @param string $ext      Extensia (csv / xlsx).
	 * @return string|WP_Error Calea fișierului salvat, '' la eroare de scriere, WP_Error dacă tipul e refuzat.
	 */
	private static function save( $tmp_path, $dir, $ext ) {
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$check = wp_check_filetype_and_ext( $tmp_path, 'smie.' . $ext, self::MIMES );
		if ( empty( $check['ext'] ) ) {
			return new WP_Error( 'smie_file_type', __( 'The file could not be verified as a CSV or Excel (.xlsx) file. Open it in Excel and save it again as .xlsx or “CSV UTF-8”.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		$uploaded = is_uploaded_file( $tmp_path );
		if ( ! $uploaded ) {
			// wp_handle_sideload() șterge sursa: lucrăm pe o copie, ca fișierul primit să rămână neatins.
			$copy = wp_tempnam( 'savu-marius-import-export' );
			if ( ! $copy || ! copy( $tmp_path, $copy ) ) {
				return '';
			}
			$tmp_path = $copy;
		}
		$file      = array(
			'name'     => 'smie.' . $ext,
			'type'     => '',
			'tmp_name' => $tmp_path,
			'error'    => 0,
			'size'     => (int) filesize( $tmp_path ),
		);
		$overrides = array(
			'test_form'                => false,
			'test_type'                => true,
			'mimes'                    => self::MIMES,
			'unique_filename_callback' => static function () use ( $ext ) {
				return wp_generate_password( 32, false ) . '.' . $ext;
			},
		);
		$to_dir    = static function ( $uploads ) use ( $dir ) {
			$uploads['path']   = untrailingslashit( $dir );
			$uploads['url']    = trailingslashit( $uploads['baseurl'] ) . self::DIR;
			$uploads['subdir'] = '/' . self::DIR;
			$uploads['error']  = false;
			return $uploads;
		};
		add_filter( 'upload_dir', $to_dir, PHP_INT_MAX );
		$result = $uploaded ? wp_handle_upload( $file, $overrides ) : wp_handle_sideload( $file, $overrides );
		remove_filter( 'upload_dir', $to_dir, PHP_INT_MAX );
		if ( ! $uploaded && is_file( $tmp_path ) ) {
			wp_delete_file( $tmp_path );
		}
		return empty( $result['file'] ) || ! empty( $result['error'] ) ? '' : (string) $result['file'];
	}

	/**
	 * Șterge un fișier, doar dacă e în folderul plugin-ului.
	 *
	 * @param string $path Calea.
	 * @return bool
	 */
	public static function delete( $path ) {
		$dir = self::dir();
		if ( is_wp_error( $dir ) || '' === (string) $path ) {
			return false;
		}
		$real = realpath( $path );
		$base = realpath( $dir );
		if ( ! $real || ! $base || 0 !== strpos( $real, $base . DIRECTORY_SEPARATOR ) || ! is_file( $real ) ) {
			return false;
		}
		return wp_delete_file_from_directory( $real, $base );
	}

	/**
	 * Șterge fișierele mai vechi de N zile: cele încărcate și listele importurilor (index.php și .htaccess rămân).
	 *
	 * @param int      $days Zilele de păstrare.
	 * @param string[] $keep Fișierele care nu se șterg (cele ale importurilor în curs).
	 * @param int|null $now  Momentul curent (pentru teste).
	 * @return int Numărul de fișiere șterse.
	 */
	public static function cleanup( $days, array $keep = array(), $now = null ) {
		$dir = self::dir();
		if ( is_wp_error( $dir ) || $days < 1 ) {
			return 0;
		}
		$limit = ( null === $now ? time() : (int) $now ) - (int) $days * DAY_IN_SECONDS;
		$keep  = array_filter( array_map( 'realpath', $keep ) );
		$count = 0;
		// Fără GLOB_BRACE: nu există pe toate sistemele (ex. Alpine Linux).
		foreach ( (array) glob( $dir . '*' ) as $file ) {
			if ( ! in_array( strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ), array( 'csv', 'xlsx', 'jsonl', 'part' ), true ) ) {
				continue;
			}
			if ( in_array( realpath( $file ), $keep, true ) ) {
				continue;
			}
			if ( is_file( $file ) && filemtime( $file ) < $limit && self::delete( $file ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Fișierul începe cu semnătura ZIP (un .xlsx este o arhivă ZIP).
	 *
	 * @param string $path Calea.
	 * @return bool
	 */
	private static function is_zip( $path ) {
		$fh = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return false;
		}
		$sig = fread( $fh, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return "PK\x03\x04" === $sig;
	}
}
