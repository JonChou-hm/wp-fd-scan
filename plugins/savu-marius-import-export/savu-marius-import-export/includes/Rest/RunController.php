<?php
/**
 * Importul (pasul 4): pornire, loturi din browser, pauză / reluare / oprire, progres + jurnal live,
 * jurnalul în CSV și „Anulează importul”.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Rest;

use SavuMarius\ImportExport\Jobs\JobRepository;
use SavuMarius\ImportExport\Jobs\Processor;
use SavuMarius\ImportExport\Jobs\Undo;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Rutele `/jobs/{id}/…` ale importului.
 */
class RunController extends Controller {

	/**
	 * Câte produse (cu variațiile lor) șterge un request „Anulează importul”.
	 */
	const UNDO_CHUNK = 25;

	/**
	 * Ruta jurnalului CSV (servită ca fișier, nu ca JSON).
	 */
	const LOG_CSV = '/jobs/(?P<id>\d+)/log.csv';

	/**
	 * Depozitul de job-uri.
	 *
	 * @var JobRepository
	 */
	private $jobs;

	/**
	 * Procesorul.
	 *
	 * @var Processor
	 */
	private $processor;

	/**
	 * Constructor.
	 *
	 * @param JobRepository|null $jobs Depozitul de job-uri.
	 */
	public function __construct( ?JobRepository $jobs = null ) {
		$this->jobs      = $jobs ? $jobs : new JobRepository();
		$this->processor = new Processor( $this->jobs );
	}

	/**
	 * Înregistrează rutele.
	 */
	public function register_routes() {
		$id    = array(
			'id' => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		);
		$after = array(
			'after' => array(
				'type'    => 'integer',
				'minimum' => 0,
				'default' => 0,
			),
		);
		foreach ( array( 'start', 'batch', 'pause', 'resume', 'stop' ) as $action ) {
			register_rest_route(
				self::NAMESPACE,
				'/jobs/(?P<id>\d+)/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, $action ),
					'permission_callback' => array( $this, 'permission_check' ),
					'args'                => $id + $after,
				)
			);
		}
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/processing',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'processing' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => $id + array(
					'processing' => array(
						'type'     => 'string',
						'enum'     => array( 'background', 'browser' ),
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/progress',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'progress' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => $id + $after + array(
					'tail' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			self::LOG_CSV,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'log_csv' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => $id,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/undo',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'undo_info' ),
					'permission_callback' => array( $this, 'undo_permission' ),
					'args'                => $id,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'undo' ),
					'permission_callback' => array( $this, 'undo_permission' ),
					'args'                => $id,
				),
			)
		);
		add_filter( 'rest_pre_serve_request', array( $this, 'serve_csv' ), 10, 4 );
	}

	/**
	 * „Anulează importul” cere și dreptul de a șterge produse.
	 *
	 * @return true|WP_Error
	 */
	public function undo_permission() {
		$ok = $this->permission_check();
		if ( true !== $ok ) {
			return $ok;
		}
		if ( ! current_user_can( 'delete_products' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- capabilitate WooCommerce (shop_manager, administrator).
			return new WP_Error( 'smie_forbidden', __( 'You do not have permission to delete products, so you cannot undo an import. Ask an administrator.', 'savu-marius-import-export' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Răspunsul pentru rezultatul procesorului.
	 *
	 * @param mixed           $res     Job-ul sau eroarea.
	 * @param WP_REST_Request $request Cererea (parametrul `after` pentru jurnal).
	 * @return WP_REST_Response|WP_Error
	 */
	private function respond( $res, WP_REST_Request $request ) {
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( $this->state( (int) $res['id'], (int) $request->get_param( 'after' ) ) );
	}

	/**
	 * „Pornește importul”.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function start( WP_REST_Request $request ) {
		return $this->respond( $this->processor->start( (int) $request->get_param( 'id' ) ), $request );
	}

	/**
	 * Un lot procesat din browser (modul browser sau „Continuă în browser”).
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function batch( WP_REST_Request $request ) {
		$id  = (int) $request->get_param( 'id' );
		$res = $this->processor->batch( $id );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$state         = $this->state( $id, (int) $request->get_param( 'after' ) );
		$state['busy'] = $res['busy'];
		return new WP_REST_Response( $state );
	}

	/**
	 * Pauză.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function pause( WP_REST_Request $request ) {
		return $this->respond( $this->processor->pause( (int) $request->get_param( 'id' ) ), $request );
	}

	/**
	 * Reluare.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function resume( WP_REST_Request $request ) {
		return $this->respond( $this->processor->resume( (int) $request->get_param( 'id' ) ), $request );
	}

	/**
	 * Oprește.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function stop( WP_REST_Request $request ) {
		return $this->respond( $this->processor->stop( (int) $request->get_param( 'id' ) ), $request );
	}

	/**
	 * Modul de procesare.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function processing( WP_REST_Request $request ) {
		return $this->respond( $this->processor->set_processing( (int) $request->get_param( 'id' ), (string) $request->get_param( 'processing' ) ), $request );
	}

	/**
	 * Progresul și mesajele noi din jurnal.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function progress( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );
		if ( ! $this->jobs->get( $id ) ) {
			return FilesController::not_found();
		}
		$this->processor->nudge( $id );
		return new WP_REST_Response( $this->state( $id, (int) $request->get_param( 'after' ), (bool) $request->get_param( 'tail' ) ) );
	}

	/**
	 * Starea unui import: job-ul (fără calea fișierului), mesajele din jurnal după un ID, alte importuri în curs.
	 *
	 * @param int  $id    ID-ul job-ului.
	 * @param int  $after Mesajele din jurnal cu ID mai mare.
	 * @param bool $tail  Ultimele mesaje, în loc de cele de după `after`.
	 * @return array
	 */
	private function state( $id, $after = 0, $tail = false ) {
		$job = $this->jobs->get( $id );
		unset( $job['file_path'] );
		$job['stats'] = array_merge( Processor::empty_stats(), is_array( $job['stats'] ) ? $job['stats'] : array() );
		$rows         = $tail ? $this->jobs->get_log_tail( $id, 300 ) : $this->jobs->get_log( $id, $after, 300 );
		$log          = array_map( array( __CLASS__, 'log_item' ), $rows );
		return array(
			'job'        => $job,
			'log'        => $log,
			'concurrent' => $this->jobs->count_active( $id ),
			'products'   => admin_url( 'edit.php?post_type=product&smie_job=' . rawurlencode( $job['uuid'] ) ),
		);
	}

	/**
	 * Un mesaj din jurnal, pentru interfață.
	 *
	 * @param array $row Rândul din DB.
	 * @return array
	 */
	public static function log_item( array $row ) {
		return array(
			'id'         => (int) $row['id'],
			'row'        => (int) $row['file_row'],
			'sku'        => (string) $row['sku'],
			'level'      => (string) $row['level'],
			'message'    => (string) $row['message'],
			'product_id' => (int) $row['product_id'],
			'edit'       => (int) $row['product_id'] ? get_edit_post_link( (int) $row['product_id'], 'raw' ) : '',
		);
	}

	/**
	 * Jurnalul complet în CSV. Corpul e trimis ca text de serve_csv(), nu ca JSON.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function log_csv( WP_REST_Request $request ) {
		$id  = (int) $request->get_param( 'id' );
		$job = $this->jobs->get( $id );
		if ( ! $job ) {
			return FilesController::not_found();
		}
		$fh = fopen( 'php://temp', 'w+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $fh, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM: Excel deschide corect diacriticele.
		$switched = self::switch_to_user_locale();
		fputcsv( $fh, array( __( 'Row', 'savu-marius-import-export' ), __( 'SKU', 'savu-marius-import-export' ), __( 'Level', 'savu-marius-import-export' ), __( 'Message', 'savu-marius-import-export' ), __( 'Product ID', 'savu-marius-import-export' ), __( 'Time (UTC)', 'savu-marius-import-export' ) ), ',', '"', '' );
		if ( $switched ) {
			restore_previous_locale();
		}
		$after = 0;
		do {
			$rows = $this->jobs->get_log( $id, $after, 1000 );
			foreach ( $rows as $row ) {
				$after = (int) $row['id'];
				fputcsv( $fh, array( $row['file_row'] ? $row['file_row'] : '', self::csv_safe( $row['sku'] ), $row['level'], self::csv_safe( $row['message'] ), $row['product_id'] ? $row['product_id'] : '', $row['created_at'] ), ',', '"', '' );
			}
			$more = 1000 === count( $rows );
		} while ( $more );
		rewind( $fh );
		$csv = (string) stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$name     = sanitize_file_name( 'smie-import-' . $id . '-log.csv' );
		$response = new WP_REST_Response( $csv );
		$response->header( 'Content-Type', 'text/csv; charset=utf-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="' . $name . '"' );
		return $response;
	}

	/**
	 * Fără formule în CSV (o celulă care începe cu = + - @ e executată de Excel).
	 *
	 * @param string $value Valoarea.
	 * @return string
	 */
	private static function csv_safe( $value ) {
		$value = (string) $value;
		return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}

	/**
	 * Trimite jurnalul CSV ca fișier (WordPress ar trimite altfel textul codificat JSON).
	 *
	 * @param bool            $served  Răspunsul a fost deja trimis.
	 * @param mixed           $result  Răspunsul.
	 * @param WP_REST_Request $request Cererea.
	 * @param \WP_REST_Server $server  Serverul.
	 * @return bool
	 */
	public function serve_csv( $served, $result, $request, $server ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( $served || ! $result instanceof WP_REST_Response || 200 !== $result->get_status() || ! is_string( $result->get_data() ) ) {
			return $served;
		}
		if ( ! preg_match( '#^/' . preg_quote( self::NAMESPACE, '#' ) . '/jobs/\d+/log\.csv$#', $request->get_route() ) ) {
			return $served;
		}
		echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fișier CSV, nu HTML.
		return true;
	}

	/**
	 * Câte produse și variații ar șterge „Anulează importul”.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function undo_info( WP_REST_Request $request ) {
		$job = $this->jobs->get( (int) $request->get_param( 'id' ) );
		if ( ! $job ) {
			return FilesController::not_found();
		}
		return new WP_REST_Response(
			Undo::count( $job['uuid'] ) + array(
				'allowed' => in_array( $job['status'], Processor::FINISHED, true ),
			)
		);
	}

	/**
	 * „Anulează importul”: șterge o bucată din produsele create de acest import. Interfața repetă cererea până când
	 * `remaining` = 0. Se poate doar după ce importul s-a terminat sau a fost oprit.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function undo( WP_REST_Request $request ) {
		$id  = (int) $request->get_param( 'id' );
		$job = $this->jobs->get( $id );
		if ( ! $job ) {
			return FilesController::not_found();
		}
		if ( ! in_array( $job['status'], Processor::FINISHED, true ) ) {
			return new WP_Error( 'smie_job_state', __( 'This import is still running. Stop it first, then undo it.', 'savu-marius-import-export' ), array( 'status' => 409 ) );
		}
		$before = Undo::count( $job['uuid'] );
		Undo::run( $job['uuid'], self::UNDO_CHUNK );
		$after   = Undo::count( $job['uuid'] );
		$deleted = ( $before['products'] + $before['variations'] ) - ( $after['products'] + $after['variations'] );

		$stats            = array_merge( Processor::empty_stats(), is_array( $job['stats'] ) ? $job['stats'] : array() );
		$stats['deleted'] = $stats['deleted'] + $deleted;
		$this->jobs->update( $id, array( 'stats' => $stats ) );

		$remaining = $after['products'] + $after['variations'];
		if ( ! $remaining && 'undone' !== $job['status'] ) {
			$this->jobs->transition( $id, Processor::FINISHED, 'undone' );
			$this->jobs->log(
				$id,
				'info',
				sprintf(
					/* translators: %d: number of products and variations */
					_n( 'Import undone: %d product or variation deleted. Images, categories and attributes were kept.', 'Import undone: %d products and variations deleted. Images, categories and attributes were kept.', $stats['deleted'], 'savu-marius-import-export' ),
					$stats['deleted']
				)
			);
		}
		return new WP_REST_Response(
			array(
				'deleted'   => $deleted,
				'remaining' => $remaining,
				'products'  => $after['products'],
				'job'       => $this->state( $id )['job'],
			)
		);
	}
}
