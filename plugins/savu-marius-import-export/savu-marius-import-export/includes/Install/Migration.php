<?php
/**
 * Preluarea datelor din vechiul plugin „Portivo” (slug `portivo`), redenumit în 1.0.1.
 *
 * WordPress vede plugin-ul redenumit ca pe un plugin nou: pe un site care avea Portivo, se dezactivează Portivo,
 * se activează acest plugin, iar rutina de mai jos rulează O SINGURĂ DATĂ (la activare sau la primul `admin_init`):
 * - copiază opțiunea `portivo_settings` în `smie_settings`, dacă cea nouă nu există;
 * - copiază rândurile din tabelele `{prefix}portivo_*` în `{prefix}smie_*` (doar dacă tabelele noi sunt goale);
 * - copiază meta `_portivo_job` în `_smie_job` pe produsele create de importuri („Anulează importul” merge și pentru ele);
 * - copiază fișierele joburilor din `uploads/portivo/` în folderul nou, cu nume noi, aleatoare, și actualizează căile din istoric;
 * - setează `smie_migrated_from_portivo = 1`, ca să nu mai ruleze.
 * Datele vechi NU se șterg: proprietarul site-ului le șterge manual (prin ștergerea pluginului Portivo).
 *
 * Tot aici sunt și numele vechi de care mai are nevoie codul (formatul fișierelor .json de șabloane exportate de Portivo).
 * Este singurul fișier care conține vechiul nume.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Install;

use SavuMarius\ImportExport\Engine\Importer;
use SavuMarius\ImportExport\Files\FileStore;
use SavuMarius\ImportExport\Jobs\Queue;
use SavuMarius\ImportExport\Mapping\Template;
use SavuMarius\ImportExport\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Migrarea Portivo → Savu Marius CSV & Excel Import Export.
 */
class Migration {

	/**
	 * Opțiunea care marchează migrarea făcută.
	 */
	const FLAG = 'smie_migrated_from_portivo';

	/**
	 * Blocarea, ca două cereri simultane să nu copieze de două ori.
	 */
	const LOCK = 'smie_migration_lock';

	/**
	 * Opțiunile vechi => cele noi.
	 */
	const LEGACY_OPTIONS = array(
		'portivo_settings' => Settings::OPTION,
	);

	/**
	 * Tabelele vechi (fără prefixul WordPress), pe cheile din Schema::tables().
	 */
	const LEGACY_TABLES = array(
		'jobs'      => 'portivo_jobs',
		'log'       => 'portivo_log',
		'templates' => 'portivo_templates',
	);

	/**
	 * Meta-ul vechi care marchează produsele create de un import.
	 */
	const LEGACY_META_JOB = '_portivo_job';

	/**
	 * Subfolderul vechi din uploads.
	 */
	const LEGACY_UPLOAD_DIR = 'portivo';

	/**
	 * Sarea veche din numele listelor de import (Queue::path()).
	 */
	const LEGACY_QUEUE_SALT = 'portivo-queue|';

	/**
	 * Rulează migrarea dacă nu a rulat deja.
	 *
	 * @return bool A rulat acum.
	 */
	public static function maybe_run() {
		if ( get_option( self::FLAG ) ) {
			return false;
		}
		// add_option() nu suprascrie: doar prima cerere ia blocarea. O blocare mai veche de 10 minute e abandonată.
		if ( ! add_option( self::LOCK, time(), '', false ) ) {
			if ( time() - (int) get_option( self::LOCK, 0 ) < 10 * MINUTE_IN_SECONDS ) {
				return false;
			}
			update_option( self::LOCK, time(), false );
		}

		Schema::maybe_upgrade();
		self::copy_options();
		self::copy_tables();
		self::copy_job_meta();
		self::copy_files();

		update_option( self::FLAG, 1 );
		delete_option( self::LOCK );
		return true;
	}

	/**
	 * Formatul curent pentru formatul unui fișier .json de șabloane exportat de Portivo (altfel, neschimbat).
	 *
	 * @param string $format Formatul din fișier.
	 * @return string
	 */
	public static function template_format( $format ) {
		$map = self::legacy_template_formats();
		return isset( $map[ $format ] ) ? $map[ $format ] : (string) $format;
	}

	/**
	 * Formatele vechi de fișiere .json => cele noi (folosite și de interfață, la citirea fișierului).
	 *
	 * @return array<string, string>
	 */
	public static function legacy_template_formats() {
		return array(
			'portivo-template'         => Template::FORMAT,
			'portivo-templates'        => Template::FORMAT_ALL,
			'portivo-export-template'  => Template::EXPORT_FORMAT,
			'portivo-export-templates' => Template::EXPORT_FORMAT_ALL,
		);
	}

	/**
	 * Meta-urile interne (vechi) care nu se exportă și nu se importă ca „câmpuri personalizate”.
	 *
	 * @return string[]
	 */
	public static function legacy_meta_keys() {
		return array( self::LEGACY_META_JOB );
	}

	/**
	 * Opțiunile: se copiază doar dacă cea nouă nu există.
	 */
	private static function copy_options() {
		foreach ( self::LEGACY_OPTIONS as $old => $new ) {
			$value = get_option( $old, null );
			if ( null !== $value && false === get_option( $new, false ) ) {
				add_option( $new, $value, '', false );
			}
		}
	}

	/**
	 * Tabelele: rândurile vechi intră în tabelele noi (cu aceleași ID-uri, ca legăturile job → jurnal să rămână),
	 * doar dacă tabela nouă e goală. Se copiază coloanele comune (o tabelă veche poate avea o schemă mai veche).
	 */
	private static function copy_tables() {
		global $wpdb;
		foreach ( Schema::tables() as $key => $new ) {
			$old = $wpdb->prefix . self::LEGACY_TABLES[ $key ];
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- migrare unică, între tabelele plugin-ului.
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $old ) ) ) !== $old ) {
				continue;
			}
			if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $new ) ) > 0 ) {
				continue;
			}
			$columns = array_values(
				array_intersect(
					(array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $old ) ),
					(array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $new ) )
				)
			);
			if ( ! $columns ) {
				continue;
			}
			$list = implode( ', ', array_fill( 0, count( $columns ), '%i' ) );
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i ({$list}) SELECT {$list} FROM %i", array_merge( array( $new ), $columns, $columns, array( $old ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- câte un %i pentru fiecare coloană.
			// phpcs:enable
		}
	}

	/**
	 * Meta-ul produselor create de importuri: `_portivo_job` se copiază în `_smie_job` (cel vechi rămâne).
	 */
	private static function copy_job_meta() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- migrare unică; un singur INSERT … SELECT în loc de mii de update_post_meta().
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
				SELECT pm.post_id, %s, pm.meta_value FROM {$wpdb->postmeta} pm
				WHERE pm.meta_key = %s
				AND NOT EXISTS ( SELECT 1 FROM ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ) x WHERE x.post_id = pm.post_id )",
				Importer::META_JOB,
				self::LEGACY_META_JOB,
				Importer::META_JOB
			)
		);
		wp_cache_flush_group( 'post_meta' );
	}

	/**
	 * Sufixele fișierelor auxiliare ale unui job, derivate din calea fișierului principal
	 * (Exporter::buffer_path(), Writer::sheet_file(), Writer::body_file()).
	 */
	const DERIVED_SUFFIXES = array( '.rows.jsonl', '.sheet.part', '.body.part' );

	/**
	 * Fișierele din `uploads/portivo/` ale joburilor din istoric (încărcate, exporturi, listele importurilor)
	 * se copiază în folderul nou, protejat, iar căile din istoric se actualizează. Fișierele vechi rămân.
	 *
	 * Copiile NU păstrează numele vechi: fiecare fișier primește un nume nou, aleator (ca la încărcare,
	 * FileStore::save()), ca să nu poată fi ghicit (nginx ignoră .htaccess). Fișierele vechi pe care nu le
	 * folosește niciun job nu se copiază (ar fi fost oricum șterse de curățarea automată).
	 */
	private static function copy_files() {
		global $wpdb;
		$uploads = wp_upload_dir( null, false );
		$new_dir = FileStore::dir();
		if ( ! empty( $uploads['error'] ) || is_wp_error( $new_dir ) ) {
			return;
		}
		$old_dir = trailingslashit( $uploads['basedir'] ) . self::LEGACY_UPLOAD_DIR . '/';
		if ( ! is_dir( $old_dir ) ) {
			return;
		}
		$old_norm = wp_normalize_path( $old_dir );

		$jobs = Schema::tables()['jobs'];
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- migrare unică, în tabela plugin-ului.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, uuid, file_path FROM %i', $jobs ), ARRAY_A ) as $row ) {
			// Listele importurilor au numele derivat din UUID cu sarea secretă a site-ului: se recalculează cu sarea nouă.
			$old = $old_dir . 'queue-' . substr( wp_hash( self::LEGACY_QUEUE_SALT . $row['uuid'] ), 0, 32 ) . '.' . Queue::EXT;
			$new = Queue::path( $row['uuid'] );
			if ( '' !== $new && is_file( $old ) && ! is_file( $new ) ) {
				copy( $old, $new );
			}

			// Fișierul jobului (doar dacă e în folderul vechi): nume nou aleator, plus fișierele lui auxiliare.
			$path = (string) $row['file_path'];
			if ( '' === $path || 0 !== strpos( wp_normalize_path( $path ), $old_norm ) ) {
				continue;
			}
			$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, array( 'csv', 'xlsx' ), true ) ) {
				continue;
			}
			$target = $new_dir . self::random_name( $new_dir, $ext );
			foreach ( array_merge( array( '' ), self::DERIVED_SUFFIXES ) as $suffix ) {
				if ( is_file( $path . $suffix ) ) {
					copy( $path . $suffix, $target . $suffix );
				}
			}
			$wpdb->update( $jobs, array( 'file_path' => $target ), array( 'id' => (int) $row['id'] ), array( '%s' ), array( '%d' ) );
		}
		// phpcs:enable
	}

	/**
	 * Un nume de fișier aleator, nefolosit în folder (32 de caractere, ca la încărcare).
	 *
	 * @param string $dir Folderul, cu „/” la final.
	 * @param string $ext Extensia.
	 * @return string
	 */
	private static function random_name( $dir, $ext ) {
		do {
			$name = wp_generate_password( 32, false ) . '.' . $ext;
		} while ( is_file( $dir . $name ) );
		return $name;
	}
}
