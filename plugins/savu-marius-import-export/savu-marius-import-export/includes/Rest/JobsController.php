<?php
/**
 * GET /smie/v1/jobs și GET /smie/v1/jobs/{id}.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Rest;

use SavuMarius\ImportExport\Jobs\JobRepository;
use SavuMarius\ImportExport\Jobs\Processor;
use SavuMarius\ImportExport\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Lista și detaliile importurilor.
 */
class JobsController extends Controller {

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
	 * Înregistrează rutele.
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/jobs',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_items' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => array(
					'kind'     => array(
						'type' => 'string',
						'enum' => array( '', 'import', 'export' ),
					),
					'status'   => array(
						'type'    => 'string',
						'pattern' => '^[a-z,]*$',
					),
					'from'     => array(
						'type'    => 'string',
						'pattern' => '^(\d{4}-\d{2}-\d{2})?$',
					),
					'to'       => array(
						'type'    => 'string',
						'pattern' => '^(\d{4}-\d{2}-\d{2})?$',
					),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/log',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_log' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => array(
					'after'    => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 1000,
						'default' => 500,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_item' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => array(
					'id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			)
		);
	}

	/**
	 * Lista.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response
	 */
	public function get_items( WP_REST_Request $request ) {
		$res      = $this->jobs->list(
			array(
				'kind'     => (string) $request->get_param( 'kind' ),
				'status'   => (string) $request->get_param( 'status' ),
				'from'     => (string) $request->get_param( 'from' ),
				'to'       => (string) $request->get_param( 'to' ),
				'page'     => (int) $request->get_param( 'page' ),
				'per_page' => (int) $request->get_param( 'per_page' ),
			)
		);
		$response = new WP_REST_Response( array_map( array( $this, 'public_fields' ), $res['items'] ) );
		$response->header( 'X-WP-Total', (string) $res['total'] );
		return $response;
	}

	/**
	 * Un job.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		$job = $this->jobs->get( (int) $request->get_param( 'id' ) );
		if ( ! $job ) {
			return new WP_Error( 'smie_job_not_found', __( 'The import does not exist.', 'savu-marius-import-export' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response( $this->public_fields( $job ) );
	}

	/**
	 * Câmpurile trimise în răspuns: fără calea fișierului de pe server. La un export terminat, `file_available` spune
	 * dacă fișierul se mai poate descărca (curățarea automată îl șterge după zilele din Setări).
	 *
	 * @param array $job Job-ul.
	 * @return array
	 */
	public function public_fields( array $job ) {
		if ( 'export' === $job['kind'] ) {
			$job['file_available'] = 'done' === $job['status'] && '' !== $job['file_path'] && is_file( $job['file_path'] );
		}
		unset( $job['file_path'] );
		$user              = $job['created_by'] ? get_userdata( $job['created_by'] ) : false;
		$job['created_by'] = array(
			'id'   => $job['created_by'],
			'name' => $user ? $user->display_name : '',
		);
		return $job;
	}

	/**
	 * Jurnalul unui import, pe pagini (pentru Istoric → „Vezi jurnalul”). Doar citire.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_log( WP_REST_Request $request ) {
		$id  = (int) $request->get_param( 'id' );
		$job = $this->jobs->get( $id );
		if ( ! $job ) {
			return FilesController::not_found();
		}
		$limit = (int) $request->get_param( 'per_page' );
		$rows  = $this->jobs->get_log( $id, (int) $request->get_param( 'after' ), $limit + 1 );
		$more  = count( $rows ) > $limit;
		$items = array_map( array( RunController::class, 'log_item' ), array_slice( $rows, 0, $limit ) );
		$days  = Settings::get()['log_days'];
		return new WP_REST_Response(
			array(
				'items'    => $items,
				'more'     => $more,
				// Jurnal gol la un import terminat: a fost șters de curățarea automată.
				'pruned'   => ! $items && ! (int) $request->get_param( 'after' ) && $days > 0 && in_array( $job['status'], Processor::FINISHED, true ),
				'log_days' => $days,
			)
		);
	}
}
