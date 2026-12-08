<?php
/**
 * Importul propriu-zis (PRD §6): pornire, procesare pe loturi (în fundal cu Action Scheduler sau din browser),
 * pauză / reluare / oprire, jurnal și contoare.
 *
 * Fiecare grup (produs + variațiile lui) e o unitate: o eroare pe un grup nu oprește importul,
 * iar poziția (`pos`) și contoarele se salvează după fiecare grup.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Jobs;

use SavuMarius\ImportExport\Engine\Importer;
use SavuMarius\ImportExport\Engine\Row;
use SavuMarius\ImportExport\Log;
use SavuMarius\ImportExport\Mapping\Mapper;
use RuntimeException;
use Throwable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Ciclul de viață al unui import.
 */
class Processor {

	/**
	 * Acțiunea Action Scheduler care procesează un lot.
	 */
	const HOOK = 'smie_process_batch';

	/**
	 * Grupul acțiunilor în Action Scheduler.
	 */
	const GROUP = 'savu-marius-import-export';

	/**
	 * Statusurile din care se poate porni un import.
	 */
	const STARTABLE = array( 'draft', 'previewed' );

	/**
	 * Statusurile în care importul rulează.
	 */
	const ACTIVE = array( 'queued', 'running' );

	/**
	 * Statusurile finale, după care se poate anula importul.
	 */
	const FINISHED = array( 'done', 'cancelled', 'failed', 'undone' );

	/**
	 * Secundele după care un lot se oprește (după grupul curent), ca să nu depășească limita de timp a serverului.
	 */
	const TIME_BUDGET = 20;

	/**
	 * Secundele după care un lock e considerat abandonat (ex. procesul PHP a murit în timpul lotului).
	 */
	const LOCK_TTL = 300;

	/**
	 * Secundele minime între două porniri imediate ale Action Scheduler (vezi kick()).
	 */
	const KICK_INTERVAL = 15;

	/**
	 * Depozitul de job-uri.
	 *
	 * @var JobRepository
	 */
	private $jobs;

	/**
	 * Constructor.
	 *
	 * @param JobRepository|null $jobs Depozitul de job-uri.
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
	 * Un lot în fundal; dacă importul nu s-a terminat, se reprogramează.
	 *
	 * @param int $job_id ID-ul job-ului.
	 */
	public static function handle_action( $job_id ) {
		$self = new self();
		$res  = $self->batch( (int) $job_id );
		if ( ! is_wp_error( $res ) && in_array( $res['status'], self::ACTIVE, true ) && 'background' === $self->processing( (int) $job_id ) ) {
			$self->schedule( (int) $job_id );
		}
	}

	// ---------- Pornire ----------

	/**
	 * „Pornește importul”: pregătește lista de produse și pune importul în coadă.
	 * Aici e primul moment în care se scrie ceva despre produse (regula 3).
	 *
	 * @param int $id ID-ul job-ului.
	 * @return array|WP_Error Job-ul.
	 */
	public function start( $id ) {
		$job = $this->jobs->get( $id );
		if ( ! $job || 'import' !== $job['kind'] ) {
			return self::not_found();
		}
		if ( ! in_array( $job['status'], self::STARTABLE, true ) ) {
			return new WP_Error( 'smie_already_started', __( 'This import has already been started. Follow its progress, or start a new import.', 'savu-marius-import-export' ), array( 'status' => 409 ) );
		}
		$options = Pipeline::options( is_array( $job['options'] ) ? $job['options'] : array() );
		$mapping = is_array( $job['mapping'] ) ? $job['mapping'] : array();
		try {
			$table  = Pipeline::table( $job );
			$errors = ( new Mapper( $mapping, $options ) )->validate_all( $table->columns() );
			if ( $errors ) {
				return new WP_Error( 'smie_mapping_invalid', implode( ' ', $errors ), array( 'status' => 400 ) );
			}
			$built = Pipeline::build( $table, $mapping, $options );
			if ( ! $built['groups'] ) {
				return new WP_Error( 'smie_nothing', __( 'There is no product to import. Check the “Test import” options in step 3 (the SKUs or the number of products).', 'savu-marius-import-export' ), array( 'status' => 400 ) );
			}
			$total = Queue::write( $job['uuid'], $built['dataset'], $built['groups'] );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'smie_start', $e->getMessage(), array( 'status' => 400 ) );
		}

		$started = $this->jobs->transition(
			$id,
			self::STARTABLE,
			'queued',
			array(
				'total_groups' => $total,
				'pos'          => 0,
				'stats'        => self::empty_stats(),
				'started_at'   => current_time( 'mysql', true ),
				'finished_at'  => null,
			)
		);
		if ( ! $started ) {
			// Două clickuri simultane pe „Pornește”: celălalt request a pornit deja importul.
			return new WP_Error( 'smie_already_started', __( 'This import has already been started. Follow its progress, or start a new import.', 'savu-marius-import-export' ), array( 'status' => 409 ) );
		}

		$this->jobs->log(
			$id,
			'info',
			sprintf(
				/* translators: 1: number of products, 2: file name */
				_n( 'Import started: %1$d product from “%2$s”.', 'Import started: %1$d products from “%2$s”.', $total, 'savu-marius-import-export' ),
				$total,
				$job['file_name']
			)
		);
		foreach ( $built['filter']['missing'] as $sku ) {
			/* translators: %s: SKU */
			$this->jobs->log( $id, 'warning', sprintf( __( 'SKU “%s” (from the test import list) was not found in the file.', 'savu-marius-import-export' ), strtoupper( $sku ) ), 0, $sku );
		}
		foreach ( $built['filter']['missing_rows'] as $row ) {
			/* translators: %d: row number in the file */
			$this->jobs->log( $id, 'warning', sprintf( __( 'The product chosen for the test import on row %d is no longer a product in the file. Choose it again in step 3.', 'savu-marius-import-export' ), $row ), $row );
		}
		$ignored = Pipeline::ignored_message( $built['ignored'] );
		if ( '' !== $ignored ) {
			$this->jobs->log( $id, 'info', $ignored );
		}

		Log::debug(
			'Import #' . $id . ': started',
			array(
				'products'   => $total,
				'processing' => $options['processing'],
				'batch'      => $options['batch'],
				'mode'       => $options['mode'],
			)
		);
		if ( 'background' === $options['processing'] ) {
			$this->schedule( $id );
			self::kick();
		}
		return $this->jobs->get( $id );
	}

	// ---------- Loturi ----------

	/**
	 * Procesează următorul lot. Folosit de acțiunea din fundal și de ruta din browser.
	 * Dacă alt lot al aceluiași import rulează deja, nu face nimic (lock).
	 *
	 * @param int $id ID-ul job-ului.
	 * @return array{status: string, pos: int, total: int, processed: int, busy: bool}|WP_Error
	 */
	public function batch( $id ) {
		$job = $this->jobs->get( $id );
		if ( ! $job || 'import' !== $job['kind'] ) {
			return self::not_found();
		}
		$out = array(
			'status'    => $job['status'],
			'pos'       => $job['pos'],
			'total'     => $job['total_groups'],
			'processed' => 0,
			'busy'      => false,
		);
		if ( ! in_array( $job['status'], self::ACTIVE, true ) ) {
			return $out;
		}
		if ( ! self::lock( $id ) ) {
			$out['busy'] = true;
			return $out;
		}

		try {
			$this->jobs->transition( $id, array( 'queued' ), 'running' );
			// Pauza sau oprirea cerută între timp are prioritate: nu se procesează nimic.
			if ( 'running' === $this->jobs->status( $id ) ) {
				$out['processed'] = $this->process( $job );
			}
		} finally {
			self::unlock( $id );
		}

		$job = $this->jobs->get( $id );
		if ( 'running' === $job['status'] && $job['pos'] >= $job['total_groups'] ) {
			$this->finish( $job, 'done' );
			$job = $this->jobs->get( $id );
		}
		$out['status'] = $job['status'];
		$out['pos']    = $job['pos'];
		return $out;
	}

	/**
	 * Procesează grupurile de la poziția curentă: cel mult „produse per lot”, în limita de timp.
	 *
	 * @param array $job Job-ul.
	 * @return int Numărul de grupuri procesate.
	 */
	private function process( array $job ) {
		$id      = $job['id'];
		$options = Pipeline::options( is_array( $job['options'] ) ? $job['options'] : array() );
		$stats   = array_merge( self::empty_stats(), is_array( $job['stats'] ) ? $job['stats'] : array() );
		$pos     = $job['pos'];

		try {
			$data = Queue::read( $job['uuid'], $pos, $options['batch'] );
		} catch ( RuntimeException $e ) {
			$this->jobs->log( $id, 'error', $e->getMessage() );
			Log::error( 'Import #' . $id . ': ' . $e->getMessage() );
			$this->finish( $job, 'failed' );
			return 0;
		}

		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 300 );
		}
		$importer = new Importer( $options, $data['dataset'], $job['uuid'], $data['dup_skus'] );
		$begin    = microtime( true );
		$count    = 0;

		wp_defer_term_counting( true ); // Lecția 25.
		try {
			foreach ( $data['groups'] as $group ) {
				try {
					$report = $importer->process_group( $group, false );
				} catch ( Throwable $e ) {
					$report = self::crash_report( $group, $e );
				}
				$this->log_report( $id, $report );
				self::count( $stats, $report );
				++$pos;
				++$count;
				$this->jobs->update(
					$id,
					array(
						'pos'   => $pos,
						'stats' => $stats,
					)
				);
				// Pauză sau oprire cerută între timp: se oprește după grupul curent.
				if ( 'running' !== $this->jobs->status( $id ) || microtime( true ) - $begin > self::TIME_BUDGET ) {
					break;
				}
			}
		} finally {
			wp_defer_term_counting( false );
		}
		Log::debug(
			'Import #' . $id . ': batch',
			array(
				'from'      => $job['pos'],
				'processed' => $count,
				'seconds'   => round( microtime( true ) - $begin, 2 ),
				'memory_mb' => round( memory_get_peak_usage( true ) / 1048576, 1 ),
			)
		);
		return $count;
	}

	/**
	 * Raportul unui grup la care a apărut o eroare neprevăzută (excepție PHP). Detaliile tehnice merg în log-ul WooCommerce.
	 *
	 * @param array     $group Grupul.
	 * @param Throwable $e     Eroarea.
	 * @return array
	 */
	private static function crash_report( array $group, Throwable $e ) {
		Log::error( $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString() );
		return array(
			'row'        => isset( $group['row']['__row'] ) ? (int) $group['row']['__row'] : 0,
			'type'       => isset( $group['type'] ) ? $group['type'] : '',
			'sku'        => Row::get( $group['row'], 'sku' ),
			'title'      => Row::get( $group['row'], 'title' ),
			'status'     => 'error',
			/* translators: %s: error message */
			'errors'     => array( sprintf( __( 'Unexpected error while saving this product: %s. The other products are imported normally; the details are in WooCommerce → Status → Logs (source “savu-marius-import-export”).', 'savu-marius-import-export' ), $e->getMessage() ) ),
			'warnings'   => array(),
			'variations' => array(),
			'created'    => array(),
			'product_id' => 0,
		);
	}

	/**
	 * Scrie în jurnal rezultatul unui grup.
	 *
	 * @param int   $id     ID-ul job-ului.
	 * @param array $report Raportul motorului.
	 */
	private function log_report( $id, array $report ) {
		$row = (int) $report['row'];
		$sku = (string) $report['sku'];
		$pid = (int) $report['product_id'];
		// Lecția 32: titlul real al produsului după salvare.
		$title = $pid ? get_the_title( $pid ) : (string) $report['title'];
		$title = '' !== $title ? $title : (string) $report['title'];
		// Lecția 33: variațiile ignorate nu se numără.
		$vars = 0;
		foreach ( $report['variations'] as $v ) {
			if ( 'ignored' !== $v['state'] ) {
				++$vars;
			}
		}

		switch ( $report['status'] ) {
			case 'new':
				$msg = $vars
					/* translators: 1: product title, 2: product ID, 3: number of variations */
					? sprintf( _n( 'Created “%1$s” (#%2$d) with %3$d variation.', 'Created “%1$s” (#%2$d) with %3$d variations.', $vars, 'savu-marius-import-export' ), $title, $pid, $vars )
					/* translators: 1: product title, 2: product ID */
					: sprintf( __( 'Created “%1$s” (#%2$d).', 'savu-marius-import-export' ), $title, $pid );
				$this->jobs->log( $id, 'success', $msg, $row, $sku, $pid );
				break;
			case 'update':
				/* translators: 1: product title, 2: product ID, 3: list of updated fields */
				$msg = sprintf( __( 'Updated “%1$s” (#%2$d): %3$s.', 'savu-marius-import-export' ), $title, $pid, $report['fields'] );
				if ( $vars ) {
					/* translators: %d: number of variations */
					$msg .= ' ' . sprintf( _n( '%d variation.', '%d variations.', $vars, 'savu-marius-import-export' ), $vars );
				}
				$this->jobs->log( $id, 'success', $msg, $row, $sku, $pid );
				break;
			case 'skip':
				/* translators: %s: reason */
				$this->jobs->log( $id, 'info', sprintf( __( 'Skipped: %s', 'savu-marius-import-export' ), implode( ' ', $report['warnings'] ) ), $row, $sku, $pid );
				return; // Avertizările unui produs sărit sunt chiar motivul, scris mai sus.
			case 'partial':
				/* translators: 1: product title, 2: product ID, 3: error messages */
				$this->jobs->log( $id, 'error', sprintf( __( 'Saved “%1$s” (#%2$d), but with errors: %3$s', 'savu-marius-import-export' ), $title, $pid, implode( ' ', $report['errors'] ) ), $row, $sku, $pid );
				break;
			default:
				$label = '' !== $title ? $title : $sku;
				/* translators: 1: product title, 2: error messages */
				$this->jobs->log( $id, 'error', sprintf( __( '“%1$s” was not imported: %2$s', 'savu-marius-import-export' ), $label, implode( ' ', $report['errors'] ) ), $row, $sku, $pid );
		}
		foreach ( $report['warnings'] as $w ) {
			$this->jobs->log( $id, 'warning', $w, $row, $sku, $pid );
		}
	}

	/**
	 * Actualizează contoarele cu rezultatul unui grup.
	 *
	 * @param array $stats  Contoarele.
	 * @param array $report Raportul motorului.
	 */
	private static function count( array &$stats, array $report ) {
		$map = array(
			'new'     => 'created',
			'update'  => 'updated',
			'skip'    => 'skipped',
			'error'   => 'errors',
			'partial' => 'errors',
		);
		$key = isset( $map[ $report['status'] ] ) ? $map[ $report['status'] ] : 'errors';
		++$stats[ $key ];
		if ( 'skip' !== $report['status'] ) {
			$stats['warnings'] += count( $report['warnings'] );
		}
		if ( in_array( $report['status'], array( 'new', 'update', 'partial' ), true ) ) {
			foreach ( $report['variations'] as $v ) {
				if ( 'new' === $v['state'] ) {
					++$stats['variations_created'];
				} elseif ( 'update' === $v['state'] ) {
					++$stats['variations_updated'];
				}
			}
		}
		++$stats['processed'];
	}

	/**
	 * Contoarele unui import nou.
	 *
	 * @return array<string, int>
	 */
	public static function empty_stats() {
		return array(
			'processed'          => 0,
			'created'            => 0,
			'updated'            => 0,
			'skipped'            => 0,
			'errors'             => 0,
			'warnings'           => 0,
			'variations_created' => 0,
			'variations_updated' => 0,
			'deleted'            => 0,
		);
	}

	/**
	 * Încheie importul: status final, data, lista ștearsă și rezumatul în jurnal.
	 *
	 * @param array  $job    Job-ul.
	 * @param string $status done | failed.
	 */
	private function finish( array $job, $status ) {
		$from = 'failed' === $status ? array( 'queued', 'running', 'paused' ) : array( 'running' );
		if ( ! $this->jobs->transition( $job['id'], $from, $status, array( 'finished_at' => current_time( 'mysql', true ) ) ) ) {
			return;
		}
		Queue::delete( $job['uuid'] );
		self::unschedule( $job['id'] );
		Log::debug( 'Import #' . $job['id'] . ': ' . $status );
		if ( 'done' !== $status ) {
			return;
		}
		$s = array_merge( self::empty_stats(), (array) $this->jobs->get( $job['id'] )['stats'] );
		$this->jobs->log(
			$job['id'],
			$s['errors'] ? 'warning' : 'success',
			sprintf(
				/* translators: 1: created, 2: updated, 3: skipped, 4: errors, 5: variations created */
				__( 'Import finished: %1$d created, %2$d updated, %3$d skipped, %4$d with errors; %5$d variations created.', 'savu-marius-import-export' ),
				$s['created'],
				$s['updated'],
				$s['skipped'],
				$s['errors'],
				$s['variations_created']
			)
		);
	}

	// ---------- Pauză / Reluare / Oprește / mod de procesare ----------

	/**
	 * Pauză: lotul în curs se termină după produsul curent; nu se mai programează altele.
	 *
	 * @param int $id ID-ul job-ului.
	 * @return array|WP_Error Job-ul.
	 */
	public function pause( $id ) {
		if ( ! $this->jobs->get( $id ) ) {
			return self::not_found();
		}
		if ( ! $this->jobs->transition( $id, self::ACTIVE, 'paused' ) ) {
			return self::wrong_state( __( 'Only a running import can be paused.', 'savu-marius-import-export' ) );
		}
		self::unschedule( $id );
		$this->jobs->log( $id, 'info', __( 'Import paused.', 'savu-marius-import-export' ) );
		return $this->jobs->get( $id );
	}

	/**
	 * Reluare după pauză.
	 *
	 * @param int $id ID-ul job-ului.
	 * @return array|WP_Error Job-ul.
	 */
	public function resume( $id ) {
		if ( ! $this->jobs->get( $id ) ) {
			return self::not_found();
		}
		if ( ! $this->jobs->transition( $id, array( 'paused' ), 'queued' ) ) {
			return self::wrong_state( __( 'Only a paused import can be resumed.', 'savu-marius-import-export' ) );
		}
		$this->jobs->log( $id, 'info', __( 'Import resumed.', 'savu-marius-import-export' ) );
		if ( 'background' === $this->processing( $id ) ) {
			$this->schedule( $id );
			self::kick();
		}
		return $this->jobs->get( $id );
	}

	/**
	 * Oprește importul definitiv. Produsele create până acum rămân (se pot șterge cu „Anulează importul”).
	 *
	 * @param int $id ID-ul job-ului.
	 * @return array|WP_Error Job-ul.
	 */
	public function stop( $id ) {
		$job = $this->jobs->get( $id );
		if ( ! $job ) {
			return self::not_found();
		}
		if ( ! $this->jobs->transition( $id, array( 'queued', 'running', 'paused' ), 'cancelled', array( 'finished_at' => current_time( 'mysql', true ) ) ) ) {
			return self::wrong_state( __( 'This import is not running.', 'savu-marius-import-export' ) );
		}
		self::unschedule( $id );
		Queue::delete( $job['uuid'] );
		$job = $this->jobs->get( $id );
		$this->jobs->log(
			$id,
			'warning',
			sprintf(
				/* translators: 1: processed products, 2: total products */
				__( 'Import stopped after %1$d of %2$d products. The products created so far were kept; use “Undo import” to delete them.', 'savu-marius-import-export' ),
				$job['pos'],
				$job['total_groups']
			)
		);
		return $job;
	}

	/**
	 * Schimbă modul de procesare (ex. „Continuă în browser” când procesarea în fundal nu pornește).
	 *
	 * @param int    $id         ID-ul job-ului.
	 * @param string $processing background | browser.
	 * @return array|WP_Error Job-ul.
	 */
	public function set_processing( $id, $processing ) {
		$job = $this->jobs->get( $id );
		if ( ! $job ) {
			return self::not_found();
		}
		$processing = 'browser' === $processing ? 'browser' : 'background';
		$options    = is_array( $job['options'] ) ? $job['options'] : array();

		$options['processing'] = $processing;
		$this->jobs->update( $id, array( 'options' => $options ) );
		if ( 'background' === $processing && in_array( $job['status'], self::ACTIVE, true ) ) {
			$this->schedule( $id );
			self::kick();
		} elseif ( 'browser' === $processing ) {
			self::unschedule( $id );
		}
		return $this->jobs->get( $id );
	}

	/**
	 * Modul de procesare al unui job.
	 *
	 * @param int $id ID-ul job-ului.
	 * @return string background | browser.
	 */
	public function processing( $id ) {
		$job = $this->jobs->get( $id );
		return $job && is_array( $job['options'] ) && isset( $job['options']['processing'] ) && 'browser' === $job['options']['processing'] ? 'browser' : 'background';
	}

	// ---------- Action Scheduler ----------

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
		$args = array( (int) $id );
		// Doar acțiunile în așteptare: as_has_scheduled_action() numără și acțiunea care rulează chiar acum,
		// deci lotul curent nu și-ar mai putea programa succesorul.
		$pending = as_get_scheduled_actions(
			array(
				'hook'     => self::HOOK,
				'args'     => $args,
				'group'    => self::GROUP,
				'status'   => \ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 1,
			),
			'ids'
		);
		if ( $pending ) {
			return true;
		}
		return (bool) as_enqueue_async_action( self::HOOK, $args, self::GROUP );
	}

	/**
	 * Pornește acum procesarea Action Scheduler, fără să aștepte WP-Cron (care rulează cel mult o dată pe minut și doar
	 * când cineva vizitează site-ul). Folosește cererea asincronă a Action Scheduler: o cerere HTTP fără așteptare către
	 * admin-ajax, care procesează coada și se reapelează cât timp mai sunt acțiuni.
	 *
	 * Nu folosește lock-ul „async-request-runner” al Action Scheduler (60 s): acesta e pus și la simpla încărcare a unei
	 * pagini din admin, deci ar întârzia pornirea cu până la un minut. Limita proprie: cel mult o dată la KICK_INTERVAL
	 * secunde. Action Scheduler verifică oricum, înainte de pornire, că există acțiuni de rulat și că nu s-a atins
	 * numărul maxim de procesări simultane.
	 */
	public static function kick() {
		if ( ! class_exists( 'ActionScheduler' ) || ! class_exists( 'ActionScheduler_AsyncRequest_QueueRunner' ) ) {
			return;
		}
		if ( get_transient( 'smie_kick' ) ) {
			return;
		}
		set_transient( 'smie_kick', 1, self::KICK_INTERVAL );
		try {
			( new \ActionScheduler_AsyncRequest_QueueRunner( \ActionScheduler::store() ) )->maybe_dispatch();
		} catch ( Throwable $e ) {
			// Fără pornire imediată: WP-Cron procesează coada oricum, doar mai târziu.
			unset( $e );
		}
	}

	/**
	 * Dacă importul rulează în fundal, dă un impuls procesării (vezi kick()). Apelat și la fiecare citire a progresului,
	 * ca un import să nu stea după WP-Cron cât timp pagina e deschisă.
	 *
	 * @param int $id ID-ul job-ului.
	 */
	public function nudge( $id ) {
		$job = $this->jobs->get( $id );
		if ( $job && in_array( $job['status'], self::ACTIVE, true ) && 'background' === $this->processing( $id ) ) {
			$this->schedule( $id );
			self::kick();
		}
	}

	/**
	 * Anulează loturile programate ale unui import.
	 *
	 * @param int $id ID-ul job-ului.
	 */
	public static function unschedule( $id ) {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array( (int) $id ), self::GROUP );
		}
	}

	// ---------- Lock ----------

	/**
	 * Numele opțiunii-lock a unui import.
	 *
	 * @param int $id ID-ul job-ului.
	 * @return string
	 */
	private static function lock_name( $id ) {
		return 'smie_lock_' . (int) $id;
	}

	/**
	 * Ia lock-ul unui import: un singur lot activ per import. INSERT IGNORE pe cheia unică `option_name` e atomic
	 * (add_option() nu e: folosește ON DUPLICATE KEY UPDATE).
	 *
	 * @param int $id ID-ul job-ului.
	 * @return bool
	 */
	public static function lock( $id ) {
		global $wpdb;
		$name = self::lock_name( $id );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$ok = (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) time() ) );
		if ( 1 === $ok ) {
			return true;
		}
		// Lock abandonat (procesul a murit): se preia, tot atomic.
		$now = time();
		$ok  = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d", (string) $now, $name, $now - self::LOCK_TTL ) );
		// phpcs:enable
		return 1 === $ok;
	}

	/**
	 * Eliberează lock-ul.
	 *
	 * @param int $id ID-ul job-ului.
	 */
	public static function unlock( $id ) {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::lock_name( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	// ---------- Erori ----------

	/**
	 * Job inexistent.
	 *
	 * @return WP_Error
	 */
	private static function not_found() {
		return new WP_Error( 'smie_job_not_found', __( 'The import does not exist.', 'savu-marius-import-export' ), array( 'status' => 404 ) );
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
