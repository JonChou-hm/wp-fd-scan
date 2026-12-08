<?php
/**
 * Lista de produse (grupuri) a unui import pornit, salvată o singură dată la „Pornește importul”, ca loturile să nu
 * recitească și să nu remapeze fișierul de fiecare dată.
 *
 * Format: JSON Lines în folderul protejat al plugin-ului. Primul rând = datele de care are nevoie motorul
 * (atributele, coloanele meta, SKU-urile duplicate); apoi câte un grup pe rând.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Jobs;

use SavuMarius\ImportExport\Engine\Dataset;
use SavuMarius\ImportExport\Files\FileStore;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- fișier local, citit în flux (streaming).

/**
 * Scrierea și citirea listei.
 */
class Queue {

	/**
	 * Versiunea formatului.
	 */
	const VERSION = 1;

	/**
	 * Extensia fișierelor.
	 */
	const EXT = 'jsonl';

	/**
	 * Calea listei unui import. Numele derivă din UUID cu sarea secretă a site-ului: nu poate fi ghicit
	 * (nginx ignoră .htaccess, deci numele trebuie să fie secret).
	 *
	 * @param string $uuid UUID-ul importului.
	 * @return string Calea ('' dacă folderul nu poate fi creat).
	 */
	public static function path( $uuid ) {
		$dir = FileStore::dir();
		if ( is_wp_error( $dir ) ) {
			return '';
		}
		return $dir . 'queue-' . substr( wp_hash( 'smie-queue|' . $uuid ), 0, 32 ) . '.' . self::EXT;
	}

	/**
	 * Salvează lista.
	 *
	 * @param string  $uuid    UUID-ul importului.
	 * @param Dataset $dataset Datele (pentru atribute și meta).
	 * @param array[] $groups  Grupurile.
	 * @return int Numărul de grupuri.
	 * @throws RuntimeException Dacă fișierul nu poate fi scris.
	 */
	public static function write( $uuid, Dataset $dataset, array $groups ) {
		$path = self::path( $uuid );
		$fh   = '' !== $path ? fopen( $path, 'wb' ) : false;
		if ( ! $fh ) {
			throw new RuntimeException( esc_html__( 'The import could not be prepared: the plugin cannot write to wp-content/uploads/savu-marius-import-export. Check that the folder is writable.', 'savu-marius-import-export' ) );
		}
		$head = array(
			'v'            => self::VERSION,
			'attr_columns' => $dataset->attr_columns,
			'meta_columns' => $dataset->meta_columns,
			'dup_skus'     => $dataset->duplicate_skus(),
			'total'        => count( $groups ),
		);
		$ok   = true;
		foreach ( array_merge( array( $head ), $groups ) as $item ) {
			$line = wp_json_encode( $item );
			$ok   = $ok && false !== $line && false !== fwrite( $fh, $line . "\n" );
		}
		fclose( $fh );
		if ( ! $ok ) {
			FileStore::delete( $path );
			throw new RuntimeException( esc_html__( 'The import could not be prepared: the disk may be full, or the file contains characters that are not valid UTF-8.', 'savu-marius-import-export' ) );
		}
		return count( $groups );
	}

	/**
	 * Citește un lot din listă.
	 *
	 * @param string $uuid UUID-ul importului.
	 * @param int    $from Poziția primului grup.
	 * @param int    $size Numărul de grupuri.
	 * @return array{dataset: Dataset, dup_skus: array, groups: array[], total: int}
	 * @throws RuntimeException Dacă lista lipsește sau e deteriorată.
	 */
	public static function read( $uuid, $from, $size ) {
		$path = self::path( $uuid );
		$fh   = '' !== $path && is_file( $path ) ? fopen( $path, 'rb' ) : false;
		if ( ! $fh ) {
			throw new RuntimeException( esc_html__( 'The list of products for this import is no longer on the server, so the import cannot continue. Start a new import with the same file.', 'savu-marius-import-export' ) );
		}
		$head = json_decode( (string) fgets( $fh ), true );
		if ( ! is_array( $head ) || self::VERSION !== ( isset( $head['v'] ) ? (int) $head['v'] : 0 ) ) {
			fclose( $fh );
			throw new RuntimeException( esc_html__( 'The list of products for this import is damaged. Start a new import with the same file.', 'savu-marius-import-export' ) );
		}
		// Rândurile de dinainte se sar fără decodare: e rapid și ține memoria mică.
		for ( $i = 0; $i < $from; $i++ ) {
			if ( false === fgets( $fh ) ) {
				break;
			}
		}
		$groups = array();
		for ( $i = 0; $i < $size; $i++ ) {
			$line = fgets( $fh );
			if ( false === $line ) {
				break;
			}
			$g = json_decode( $line, true );
			if ( ! is_array( $g ) ) {
				fclose( $fh );
				throw new RuntimeException( esc_html__( 'The list of products for this import is damaged. Start a new import with the same file.', 'savu-marius-import-export' ) );
			}
			$groups[] = $g;
		}
		fclose( $fh );

		$dataset               = new Dataset();
		$dataset->attr_columns = (array) $head['attr_columns'];
		$dataset->meta_columns = (array) $head['meta_columns'];
		return array(
			'dataset'  => $dataset,
			'dup_skus' => (array) $head['dup_skus'],
			'groups'   => $groups,
			'total'    => (int) $head['total'],
		);
	}

	/**
	 * Șterge lista (la final, la oprire sau la anulare).
	 *
	 * @param string $uuid UUID-ul importului.
	 */
	public static function delete( $uuid ) {
		$path = self::path( $uuid );
		if ( '' !== $path && is_file( $path ) ) {
			FileStore::delete( $path );
		}
	}
}
