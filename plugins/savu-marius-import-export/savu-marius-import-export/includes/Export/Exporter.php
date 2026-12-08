<?php
/**
 * Exportul pe loturi (PRD §13): în fundal (Action Scheduler) sau din browser, cu pauză / reluare / oprire.
 *
 * Două faze: „collect” — câte un lot de produse pe cerere, rândurile se adună într-un fișier temporar (JSON pe linii);
 * „write” — fișierul final (CSV / Excel) se scrie în bucăți, cu antetul complet (atributele și meta-urile apar
 * abia pe parcurs). Exportul nu scrie nimic în produse.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Export;

use SavuMarius\ImportExport\Files\FileStore;
use SavuMarius\ImportExport\Jobs\JobRepository;
use SavuMarius\ImportExport\Jobs\Processor;
use SavuMarius\ImportExport\Log;
use RuntimeException;
use Throwable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

// Fișierul temporar cu rânduri se citește / scrie în flux.
// phpcs:disable WordPress.WP.AlternativeFunctions

/**
 * Ciclul de viață al unui export.
 */
class Exporter {

	/**
	 * Acțiunea Action Scheduler care procesează un lot.
	 */
	const HOOK = 'smie_process_export';

	/**
	 * Statusurile de produs care se pot exporta.
	 */
	const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' );

	/**
	 * Statusurile bifate implicit (produsele din coșul de gunoi doar la cerere).
	 */
	const DEFAULT_STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

	/**
	 * Tipurile de produs care se pot exporta (variațiile vin împreună cu produsul lor).
	 */
	const TYPES = array( 'simple', 'variable', 'external', 'grouped' );

	/**
	 * Secunde de lucru per cerere.
	 */
	const TIME_BUDGET = 20;

	/**
	 * Rânduri scrise per bucată, în faza „write”.
	 */
	const WRITE_CHUNK = 500;

	/**
	 * Depozitul de job-uri.
	 *
	 * @var JobRepository
	 */
	private $jobs;

	/**
	 * Constructor.
	 *
	 * @param JobRepository|null $jobs Depozitul.
	 */
	public function __construct( ?JobRepository $jobs = null ) {
		$this->jobs = $jobs ? $jobs : new JobRepository();
	}

	/**
	 * Hook-ul Action Scheduler.
	 */
	public static function register() {
		add_action( self::HOOK, array( __CLASS__, 'handle_action' ) );
	}

	/**
	 * Un lot în fundal; dacă exportul nu s-a terminat, se reprogramează.
	 *
	 * @param int $job_id ID-ul job-ului.
	 */
	public static function handle_action( $job_id ) {
		$self = new self();
		$res  = $self->batch( (int) $job_id );
		if ( ! is_wp_error( $res ) && in_array( $res['status'], array( 'queued', 'running' ), true ) && 'background' === $self->processing( (int) $job_id ) ) {
			$self->schedule( (int) $job_id );
		}
	}

	/**
	 * Opțiunile valide, cu valorile implicite.
	 *
	 * @param array $o Opțiunile primite.
	 * @return array
	 */
	public static function options( array $o ) {
		$file = Writer::options( $o );
		$out  = array(
			'headers'    => isset( $o['headers'] ) && 'woocommerce' === $o['headers'] ? 'woocommerce' : 'smie',
			'format'     => $file['format'],
			'encoding'   => $file['encoding'],
			'delimiter'  => $file['delimiter'],
			'columns'    => isset( $o['columns'] ) && is_array( $o['columns'] ) ? Columns::normalize( $o['columns'] ) : Columns::normalize( Columns::defaults() ),
			'meta'       => array(),
			'statuses'   => isset( $o['statuses'] ) && is_array( $o['statuses'] ) ? array_values( array_intersect( self::STATUSES, $o['statuses'] ) ) : self::DEFAULT_STATUSES,
			'types'      => isset( $o['types'] ) && is_array( $o['types'] ) ? array_values( array_intersect( self::TYPES, $o['types'] ) ) : self::TYPES,
			'categories' => isset( $o['categories'] ) && is_array( $o['categories'] ) ? array_values( array_unique( array_filter( array_map( 'absint', $o['categories'] ) ) ) ) : array(),
			'batch'      => isset( $o['batch'] ) ? max( 1, min( 200, (int) $o['batch'] ) ) : 50,
			'processing' => isset( $o['processing'] ) && 'browser' === $o['processing'] ? 'browser' : 'background',
		);
		foreach ( isset( $o['meta'] ) && is_array( $o['meta'] ) ? $o['meta'] : array() as $key ) {
			$key = trim( (string) $key );
			if ( '' !== $key && strlen( $key ) <= 191 && ! in_array( $key, $out['meta'], true ) ) {
				$out['meta'][] = $key;
			}
		}
		// Importatorul nativ WooCommerce citește doar CSV.
		if ( 'woocommerce' === $out['headers'] ) {
			$out['format'] = 'csv';
		}
		return $out;
	}

	// ---------- Pornire ----------

	/**
	 * „Pornește exportul”: creează job-ul, numără produsele și îl pune în coadă.
	 *
	 * @param array $options Opțiunile.
	 * @return array|WP_Error Job-ul.
	 */
	public function create( array $options ) {
		$options = self::options( $options );
		if ( ! $options['statuses'] || ! $options['types'] ) {
			return new WP_Error( 'smie_export_filters', __( 'Choose at least one product status and one product type.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		if ( 'xlsx' === $options['format'] && ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'smie_no_zip', __( 'The PHP “zip” extension is missing on this server, so Excel files cannot be created. Choose CSV.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		$total = self::count( $options );
		if ( ! $total ) {
			return new WP_Error( 'smie_export_empty', __( 'No product matches the chosen filters.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		$dir = FileStore::dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$name = sprintf( 'products-%s.%s', wp_date( 'Y-m-d-His' ), $options['format'] );
		$id   = $this->jobs->create(
			array(
				'kind'         => 'export',
				'status'       => 'queued',
				'file_path'    => $dir . wp_generate_password( 32, false ) . '.' . $options['format'],
				'file_name'    => $name,
				'file_type'    => $options['format'],
				'options'      => $options,
				'stats'        => self::empty_stats(),
				'total_groups' => $total,
				'pos'          => 0,
				'started_at'   => current_time( 'mysql', true ),
			)
		);
		if ( ! $id ) {
			return new WP_Error( 'smie_db', __( 'The export could not be saved (database error). Deactivate and reactivate the plugin, then try again.', 'savu-marius-import-export' ), array( 'status' => 500 ) );
		}
		$this->jobs->log(
			$id,
			'info',
			/* translators: %d: number of products */
			sprintf( _n( 'Export started: %d product.', 'Export started: %d products.', $total, 'savu-marius-import-export' ), $total )
		);
		Log::debug( 'Export #' . $id . ': started', array( 'products' => $total ) + $options );
		if ( 'background' === $options['processing'] ) {
			$this->schedule( $id );
			Processor::kick();
		}
		return $this->jobs->get( $id );
	}

	/**
	 * Contoarele inițiale.
	 *
	 * @return array
	 */
	public static function empty_stats() {
		return array(
			'phase'      => 'collect',
			'products'   => 0,
			'variations' => 0,
			'rows'       => 0,
			'written'    => 0,
			'offset'     => 0,
			'truncated'  => 0,
			'columns'    => array(),
		);
	}

	/**
	 * Argumentele wc_get_products() pentru filtrele alese.
	 *
	 * @param array $options Opțiunile.
	 * @param int   $offset  De la al câtelea produs.
	 * @param int   $limit   Câte produse (-1 = toate).
	 * @return array
	 */
	public static function query_args( array $options, $offset, $limit ) {
		$args = array(
			'status'  => $options['statuses'],
			'type'    => $options['types'],
			'limit'   => $limit,
			'offset'  => $offset,
			'orderby' => 'ID',
			'order'   => 'ASC',
			'return'  => 'ids',
		);
		if ( $options['categories'] ) {
			$slugs = array();
			foreach ( $options['categories'] as $term_id ) {
				$term = get_term( $term_id, 'product_cat' );
				if ( $term && ! is_wp_error( $term ) ) {
					$slugs[] = $term->slug;
				}
			}
			$args['category'] = $slugs ? $slugs : array( '__none__' );
		}
		return $args;
	}

	/**
	 * Numărul de produse care corespund filtrelor (fără variații).
	 *
	 * @param array $options Opțiunile.
	 * @return int
	 */
	public static function count( array $options ) {
		$args             = self::query_args( $options, 0, 1 );
		$args['paginate'] = true;
		unset( $args['offset'] );
		$res = wc_get_products( $args );
		return (int) $res->total;
	}

	// ---------- Loturi ----------

	/**
	 * Procesează următorul lot (folosit de acțiunea din fundal și de ruta din browser).
	 *
	 * @param int $id ID-ul job-ului.
	 * @return array{status: string, pos: int, total: int, busy: bool}|WP_Error
	 */
	public function batch( $id ) {
		$job = $this->jobs->get( $id );
		if ( ! $job || 'export' !== $job['kind'] ) {
			return self::not_found();
		}
		$out = array(
			'status' => $job['status'],
			'pos'    => $job['pos'],
			'total'  => $job['total_groups'],
			'busy'   => false,
		);
		if ( ! in_array( $job['status'], array( 'queued', 'running' ), true ) ) {
			return $out;
		}
		if ( ! Processor::lock( $id ) ) {
			$out['busy'] = true;
			return $out;
		}
		try {
			$this->jobs->transition( $id, array( 'queued' ), 'running' );
			if ( 'running' === $this->jobs->status( $id ) ) {
				$job = $this->jobs->get( $id );
				if ( 'collect' === $job['stats']['phase'] ) {
					$this->collect( $job );
				} else {
					$this->write( $job );
				}
			}
		} catch ( Throwable $e ) {
			Log::error( 'Export #' . $id . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
			$this->jobs->log( $id, 'error', $e->getMessage() );
			$this->finish( $this->jobs->get( $id ), 'failed' );
		} finally {
			Processor::unlock( $id );
		}
		$job           = $this->jobs->get( $id );
		$out['status'] = $job['status'];
		$out['pos']    = $job['pos'];
		return $out;
	}

	/**
	 * Faza 1: rândurile unui lot de produse, adăugate în fișierul temporar.
	 *
	 * @param array $job Job-ul.
	 * @throws RuntimeException Dacă fișierul temporar nu poate fi scris.
	 */
	private function collect( array $job ) {
		$options = self::options( (array) $job['options'] );
		$stats   = array_merge( self::empty_stats(), (array) $job['stats'] );
		$ids     = wc_get_products( self::query_args( $options, $job['pos'], $options['batch'] ) );
		$builder = 'woocommerce' === $options['headers'] ? new WooRows( $options['columns'], $options['meta'] ) : new RowBuilder( $options['columns'], $options['meta'] );
		$begin   = microtime( true );
		$pos     = $job['pos'];
		$lines   = '';

		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 300 );
		}
		foreach ( $ids as $pid ) {
			$product = wc_get_product( $pid );
			++$pos;
			if ( ! $product ) {
				continue;
			}
			$rows = $builder->rows( $product );
			foreach ( $rows as $row ) {
				foreach ( array_keys( $row ) as $key ) {
					if ( ! isset( $stats['columns'][ $key ] ) ) {
						$stats['columns'][ $key ] = $key;
					}
				}
				$lines .= wp_json_encode( $row ) . "\n";
			}
			++$stats['products'];
			$stats['variations'] += count( $rows ) - 1;
			$stats['rows']       += count( $rows );
			if ( microtime( true ) - $begin > self::TIME_BUDGET ) {
				break;
			}
		}
		if ( $builder instanceof WooRows ) {
			foreach ( $builder->headers() as $key => $name ) {
				if ( isset( $stats['columns'][ $key ] ) ) {
					$stats['columns'][ $key ] = $name;
				}
			}
		}
		if ( '' !== $lines && false === file_put_contents( self::buffer_path( $job ), $lines, FILE_APPEND ) ) {
			throw new RuntimeException( esc_html__( 'The export file could not be written. Check that wp-content/uploads is writable.', 'savu-marius-import-export' ) );
		}
		// Lista s-a terminat (sau produsele au fost șterse între timp): urmează scrierea fișierului.
		if ( ! $ids || $pos >= $job['total_groups'] || count( $ids ) < $options['batch'] ) {
			$stats['phase'] = 'write';
		}
		$this->jobs->update(
			$job['id'],
			array(
				'pos'   => 'write' === $stats['phase'] ? $job['total_groups'] : $pos,
				'stats' => $stats,
			)
		);
	}

	/**
	 * Faza 2: fișierul final, scris în bucăți din fișierul temporar.
	 *
	 * @param array $job Job-ul.
	 * @throws RuntimeException Dacă fișierul nu poate fi scris.
	 */
	private function write( array $job ) {
		$options = self::options( (array) $job['options'] );
		$stats   = array_merge( self::empty_stats(), (array) $job['stats'] );
		$header  = self::ordered_columns( $stats['columns'], $options );
		$writer  = new Writer( $job['file_path'], $options );
		$buffer  = self::buffer_path( $job );
		$begin   = microtime( true );

		if ( 0 === (int) $stats['offset'] ) {
			$writer->begin( array_values( $header ) );
		}
		$fh  = is_file( $buffer ) ? fopen( $buffer, 'rb' ) : false;
		$eof = true;
		if ( $fh ) {
			fseek( $fh, (int) $stats['offset'] );
			do {
				$chunk = array();
				$n     = 0;
				while ( $n < self::WRITE_CHUNK && false !== ( $line = fgets( $fh ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
					++$n;
					$row = json_decode( $line, true );
					if ( ! is_array( $row ) ) {
						continue;
					}
					$cells = array();
					foreach ( array_keys( $header ) as $key ) {
						$cells[] = isset( $row[ $key ] ) ? $row[ $key ] : '';
					}
					$chunk[] = $cells;
				}
				if ( $chunk ) {
					$writer->rows( $chunk, 2 + (int) $stats['written'] );
					$stats['written'] += count( $chunk );
				}
				$stats['offset'] = ftell( $fh );
				$eof             = feof( $fh ) || ! $chunk;
			} while ( ! $eof && microtime( true ) - $begin < self::TIME_BUDGET );
			fclose( $fh );
		}
		$stats['truncated'] += $writer->truncated;
		$this->jobs->update( $job['id'], array( 'stats' => $stats ) );
		if ( $eof ) {
			$writer->finish();
			$this->finish( $this->jobs->get( $job['id'] ), 'done' );
		}
	}

	/**
	 * Ordinea coloanelor în fișier: fixe (în ordinea catalogului), apoi atributele, apoi meta-urile.
	 *
	 * @param array $columns Coloanele găsite: cheie => antet.
	 * @param array $options Opțiunile.
	 * @return array cheie => antet
	 */
	public static function ordered_columns( array $columns, array $options ) {
		$rank = array();
		$i    = 0;
		if ( 'woocommerce' === $options['headers'] ) {
			$fixed = array_keys( ( new WooRows( array() ) )->get_default_column_names() );
			foreach ( array_keys( $columns ) as $key ) {
				$pos = array_search( $key, $fixed, true );
				if ( false !== $pos ) {
					$rank[ $key ] = array( 0, $pos, '' );
				} elseif ( preg_match( '/^(downloads|attributes):([a-z_]+?)(\d+)$/', $key, $m ) ) {
					$order        = array( 'id', 'name', 'url', 'value', 'visible', 'taxonomy', 'default' );
					$rank[ $key ] = array( 'downloads' === $m[1] ? 1 : 2, (int) $m[3], str_pad( (string) array_search( $m[2], $order, true ), 2, '0', STR_PAD_LEFT ) );
				} else {
					$rank[ $key ] = array( 3, $i, '' );
				}
				++$i;
			}
		} else {
			$fixed = array();
			foreach ( $options['columns'] as $key ) {
				if ( 'attributes' !== $key ) {
					$fixed[] = Columns::FIXED[ $key ][1];
				}
			}
			$labels = array();
			$order  = array( 'Name', 'Value', 'In Variations', 'Is Visible', 'Is Taxonomy', 'Position' );
			foreach ( array_keys( $columns ) as $key ) {
				$pos = array_search( $key, $fixed, true );
				if ( false !== $pos ) {
					$rank[ $key ] = array( 0, $pos, '' );
				} elseif ( preg_match( '/^Attribute (Name|Value|In Variations|Is Visible|Is Taxonomy|Position) \((.+)\)$/', $key, $m ) ) {
					if ( ! isset( $labels[ $m[2] ] ) ) {
						$labels[ $m[2] ] = count( $labels );
					}
					$rank[ $key ] = array( 1, $labels[ $m[2] ], (string) array_search( $m[1], $order, true ) );
				} else {
					$rank[ $key ] = array( 2, $i, '' );
				}
				++$i;
			}
		}
		uksort(
			$columns,
			static function ( $a, $b ) use ( $rank ) {
				return $rank[ $a ] <=> $rank[ $b ];
			}
		);
		return $columns;
	}

	/**
	 * Încheie exportul.
	 *
	 * @param array  $job    Job-ul.
	 * @param string $status done | failed.
	 */
	private function finish( array $job, $status ) {
		$from = 'failed' === $status ? array( 'queued', 'running', 'paused' ) : array( 'running' );
		if ( ! $this->jobs->transition( $job['id'], $from, $status, array( 'finished_at' => current_time( 'mysql', true ) ) ) ) {
			return;
		}
		self::delete_temp( $job );
		self::unschedule( $job['id'] );
		Log::debug( 'Export #' . $job['id'] . ': ' . $status );
		if ( 'done' !== $status ) {
			if ( is_file( $job['file_path'] ) ) {
				FileStore::delete( $job['file_path'] );
			}
			return;
		}
		$s = array_merge( self::empty_stats(), (array) $job['stats'] );
		if ( $s['truncated'] ) {
			$this->jobs->log(
				$job['id'],
				'warning',
				/* translators: %d: number of cells */
				sprintf( _n( '%d cell was longer than the Excel limit of 32,767 characters and was shortened. Choose CSV to keep the full text.', '%d cells were longer than the Excel limit of 32,767 characters and were shortened. Choose CSV to keep the full text.', $s['truncated'], 'savu-marius-import-export' ), $s['truncated'] )
			);
		}
		$this->jobs->log(
			$job['id'],
			'success',
			sprintf(
				/* translators: 1: products, 2: variations, 3: rows in the file */
				__( 'Export finished: %1$d products and %2$d variations (%3$d rows). The file is ready to download.', 'savu-marius-import-export' ),
				$s['products'],
				$s['variations'],
				$s['written']
			)
		);
	}

	// ---------- Pauză / Reluare / Oprește ----------

	/**
	 * Pauză.
	 *
	 * @param int $id ID-ul job-ului.
	 * @return array|WP_Error
	 */
	public function pause( $id ) {
		if ( ! $this->get( $id ) ) {
			return self::not_found();
		}
		if ( ! $this->jobs->transition( $id, array( 'queued', 'running' ), 'paused' ) ) {
			return self::wrong_state( __( 'Only a running export can be paused.', 'savu-marius-import-export' ) );
		}
		self::unschedule( $id );
		$this->jobs->log( $id, 'info', __( 'Export paused.', 'savu-marius-import-export' ) );
		return $this->jobs->get( $id );
	}

	/**
	 * Reluare.
	 *
	 * @param int $id ID-ul job-ului.
	 * @return array|WP_Error
	 */
	public function resume( $id ) {
		if ( ! $this->get( $id ) ) {
			return self::not_found();
		}
		if ( ! $this->jobs->transition( $id, array( 'paused' ), 'queued' ) ) {
			return self::wrong_state( __( 'Only a paused export can be resumed.', 'savu-marius-import-export' ) );
		}
		$this->jobs->log( $id, 'info', __( 'Export resumed.', 'savu-marius-import-export' ) );
		if ( 'background' === $this->processing( $id ) ) {
			$this->schedule( $id );
			Processor::kick();
		}
		return $this->jobs->get( $id );
	}

	/**
	 * Oprește exportul definitiv; fișierele parțiale se șterg.
	 *
	 * @param int $id ID-ul job-ului.
	 * @return array|WP_Error
	 */
	public function stop( $id ) {
		$job = $this->get( $id );
		if ( ! $job ) {
			return self::not_found();
		}
		if ( ! $this->jobs->transition( $id, array( 'queued', 'running', 'paused' ), 'cancelled', array( 'finished_at' => current_time( 'mysql', true ) ) ) ) {
			return self::wrong_state( __( 'This export is not running.', 'savu-marius-import-export' ) );
		}
		self::unschedule( $id );
		self::delete_temp( $job );
		FileStore::delete( $job['file_path'] );
		$this->jobs->log( $id, 'warning', __( 'Export stopped. No file was created.', 'savu-marius-import-export' ) );
		return $this->jobs->get( $id );
	}

	/**
	 * Schimbă modul de procesare (ex. „Continuă în browser” când procesarea în fundal nu pornește).
	 *
	 * @param int    $id         ID-ul job-ului.
	 * @param string $processing background | browser.
	 * @return array|WP_Error
	 */
	public function set_processing( $id, $processing ) {
		$job = $this->get( $id );
		if ( ! $job ) {
			return self::not_found();
		}
		$options               = (array) $job['options'];
		$options['processing'] = 'browser' === $processing ? 'browser' : 'background';
		$this->jobs->update( $id, array( 'options' => $options ) );
		if ( 'background' === $options['processing'] && in_array( $job['status'], array( 'queued', 'running' ), true ) ) {
			$this->schedule( $id );
			Processor::kick();
		} else {
			self::unschedule( $id );
		}
		return $this->jobs->get( $id );
	}

	/**
	 * Modul de procesare.
	 *
	 * @param int $id ID-ul job-ului.
	 * @return string background | browser
	 */
	public function processing( $id ) {
		$job = $this->jobs->get( $id );
		return $job && isset( $job['options']['processing'] ) && 'browser' === $job['options']['processing'] ? 'browser' : 'background';
	}

	/**
	 * Un export după ID (null pentru importuri).
	 *
	 * @param int $id ID-ul.
	 * @return array|null
	 */
	public function get( $id ) {
		$job = $this->jobs->get( $id );
		return $job && 'export' === $job['kind'] ? $job : null;
	}

	// ---------- Fundal ----------

	/**
	 * Programează următorul lot în fundal (dacă nu e deja programat).
	 *
	 * @param int $id ID-ul job-ului.
	 * @return bool
	 */
	public function schedule( $id ) {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			return false;
		}
		$args    = array( (int) $id );
		$pending = as_get_scheduled_actions(
			array(
				'hook'     => self::HOOK,
				'args'     => $args,
				'group'    => Processor::GROUP,
				'status'   => \ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 1,
			),
			'ids'
		);
		if ( $pending ) {
			return true;
		}
		return (bool) as_enqueue_async_action( self::HOOK, $args, Processor::GROUP );
	}

	/**
	 * Dacă exportul rulează în fundal, dă un impuls procesării (la fiecare citire a progresului).
	 *
	 * @param int $id ID-ul job-ului.
	 */
	public function nudge( $id ) {
		$job = $this->get( $id );
		if ( $job && in_array( $job['status'], array( 'queued', 'running' ), true ) && 'background' === $this->processing( $id ) ) {
			$this->schedule( $id );
			Processor::kick();
		}
	}

	/**
	 * Anulează loturile programate.
	 *
	 * @param int $id ID-ul job-ului.
	 */
	public static function unschedule( $id ) {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array( (int) $id ), Processor::GROUP );
		}
	}

	// ---------- Fișiere ----------

	/**
	 * Fișierul temporar cu rândurile adunate.
	 *
	 * @param array $job Job-ul.
	 * @return string
	 */
	public static function buffer_path( array $job ) {
		return $job['file_path'] . '.rows.jsonl';
	}

	/**
	 * Fișierele temporare ale unui export (rândurile adunate, foaia Excel în lucru).
	 *
	 * @param array $job Job-ul.
	 * @return string[]
	 */
	public static function temp_files( array $job ) {
		return array( self::buffer_path( $job ), Writer::sheet_file( $job['file_path'] ), Writer::body_file( $job['file_path'] ) );
	}

	/**
	 * Șterge fișierele temporare.
	 *
	 * @param array $job Job-ul.
	 */
	private static function delete_temp( array $job ) {
		foreach ( self::temp_files( $job ) as $file ) {
			FileStore::delete( $file );
		}
	}

	// ---------- Erori ----------

	/**
	 * Export inexistent.
	 *
	 * @return WP_Error
	 */
	private static function not_found() {
		return new WP_Error( 'smie_job_not_found', __( 'The export does not exist.', 'savu-marius-import-export' ), array( 'status' => 404 ) );
	}

	/**
	 * Acțiune nepermisă în starea curentă.
	 *
	 * @param string $message Mesajul.
	 * @return WP_Error
	 */
	private static function wrong_state( $message ) {
		return new WP_Error( 'smie_job_state', $message, array( 'status' => 409 ) );
	}
}
