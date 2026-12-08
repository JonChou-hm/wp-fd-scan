<?php
/**
 * De la un job (fișier + mapare + opțiuni) la grupurile motorului: Table → Mapper → Dataset → Grouper.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Jobs;

use SavuMarius\ImportExport\Engine\Grouper;
use SavuMarius\ImportExport\Engine\Importer;
use SavuMarius\ImportExport\Files\Table;
use SavuMarius\ImportExport\Mapping\Mapper;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Pregătirea datelor pentru preview și import. Nu scrie nimic în baza de date.
 */
class Pipeline {

	/**
	 * Opțiunile pasului 3, cu valorile implicite (PRD §5).
	 *
	 * @param array $opt Opțiunile primite.
	 * @return array
	 */
	public static function options( array $opt ) {
		$opt    = wp_parse_args(
			$opt,
			array(
				'mode'         => 'skip',
				'status'       => 'publish',
				'images'       => 'auto',
				'download'     => true,
				'create_terms' => true,
				'import_meta'  => true,
				'only'         => '',
				'only_rows'    => array(),
				'limit'        => 0,
				'batch'        => 5,
				'processing'   => 'background',
				'delimiter'    => '',
			)
		);
		$engine = Importer::options( $opt );

		$engine['only']       = is_array( $opt['only'] ) ? implode( ',', array_map( 'strval', $opt['only'] ) ) : (string) $opt['only'];
		$engine['only_rows']  = self::rows( $opt['only_rows'] );
		$engine['limit']      = max( 0, (int) $opt['limit'] );
		$engine['batch']      = max( 1, min( 50, (int) $opt['batch'] ) );
		$engine['processing'] = 'browser' === $opt['processing'] ? 'browser' : 'background';
		$engine['delimiter']  = in_array( $opt['delimiter'], array( ',', ';', "\t", '|' ), true ) ? $opt['delimiter'] : '';
		return $engine;
	}

	/**
	 * Rândurile produselor alese pentru importul de test: numere întregi pozitive, unice, în ordine.
	 *
	 * @param mixed $value Valoarea primită.
	 * @return int[]
	 */
	private static function rows( $value ) {
		$rows = array();
		foreach ( is_array( $value ) ? $value : array() as $r ) {
			if ( is_numeric( $r ) && (int) $r > 0 ) {
				$rows[] = (int) $r;
			}
		}
		$rows = array_values( array_unique( $rows ) );
		sort( $rows );
		return $rows;
	}

	/**
	 * Fișierul unui job.
	 *
	 * @param array $job Job-ul.
	 * @return Table
	 * @throws RuntimeException Dacă fișierul lipsește sau nu poate fi citit.
	 */
	public static function table( array $job ) {
		if ( empty( $job['file_path'] ) || ! is_file( $job['file_path'] ) ) {
			throw new RuntimeException( esc_html__( 'The uploaded file is no longer on the server (uploaded files are deleted automatically after a few days). Upload it again.', 'savu-marius-import-export' ) );
		}
		$opt = is_array( $job['options'] ) ? $job['options'] : array();
		return Table::open(
			$job['file_path'],
			(string) $job['file_type'],
			array(
				'sheet'      => (int) $job['sheet'],
				'header_row' => (int) $job['header_row'],
				'delimiter'  => isset( $opt['delimiter'] ) ? (string) $opt['delimiter'] : '',
			)
		);
	}

	/**
	 * Datele și grupurile.
	 *
	 * @param Table $table   Fișierul.
	 * @param array $mapping Maparea.
	 * @param array $options Opțiunile (Pipeline::options()).
	 * @return array{mapper: Mapper, dataset: \SavuMarius\ImportExport\Engine\Dataset, groups: array[], filter: array, ignored: int, ignored_rows: int[], products: int}
	 * @throws RuntimeException Dacă niciun rând nu devine produs.
	 */
	public static function build( Table $table, array $mapping, array $options ) {
		$mapper = new Mapper( $mapping, $options );
		$res    = $mapper->to_dataset( $table );
		$filter = Grouper::filter( Grouper::build( $res['dataset'] ), $options['only'], $options['limit'], isset( $options['only_rows'] ) ? (array) $options['only_rows'] : array() );
		return array(
			'mapper'       => $mapper,
			'dataset'      => $res['dataset'],
			'groups'       => $filter['groups'],
			'filter'       => $filter,
			'ignored'      => $res['ignored'],
			'ignored_rows' => $res['ignored_rows'],
			'products'     => $res['products'],
		);
	}

	/**
	 * Motorul pentru un job.
	 *
	 * @param array  $built   Rezultatul build().
	 * @param array  $options Opțiunile.
	 * @param string $uuid   UUID-ul job-ului (meta _smie_job pe produsele create).
	 * @return Runner
	 */
	public static function runner( array $built, array $options, $uuid ) {
		$importer = new Importer( $options, $built['dataset'], $uuid, $built['dataset']->duplicate_skus() );
		return new Runner( $importer );
	}

	/**
	 * Mesajul pentru rândurile ignorate (PRD §5: „78 rânduri ignorate — fără titlu și fără SKU”).
	 *
	 * @param int $count Numărul.
	 * @return string
	 */
	public static function ignored_message( $count ) {
		if ( ! $count ) {
			return '';
		}
		/* translators: %d: number of rows */
		return sprintf( _n( '%d row ignored — no title and no SKU.', '%d rows ignored — no title and no SKU.', $count, 'savu-marius-import-export' ), $count );
	}
}
