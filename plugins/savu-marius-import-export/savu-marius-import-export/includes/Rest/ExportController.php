<?php
/**
 * REST pentru export (PRD §13): opțiunile ecranului, pornirea, loturile, pauză / reluare / oprire, descărcarea.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Rest;

use SavuMarius\ImportExport\Export\Columns;
use SavuMarius\ImportExport\Export\Exporter;
use SavuMarius\ImportExport\Export\RowBuilder;
use SavuMarius\ImportExport\Export\Writer;
use SavuMarius\ImportExport\Install\Migration;
use SavuMarius\ImportExport\Jobs\JobRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Rutele `/export/options` și `/exports…`.
 */
class ExportController extends Controller {

	/**
	 * Câte meta-uri distincte se listează în ecranul de export.
	 */
	const META_LIMIT = 500;

	/**
	 * Depozitul de job-uri.
	 *
	 * @var JobRepository
	 */
	private $jobs;

	/**
	 * Exportatorul.
	 *
	 * @var Exporter
	 */
	private $exporter;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->jobs     = new JobRepository();
		$this->exporter = new Exporter( $this->jobs );
	}

	/**
	 * Înregistrează rutele.
	 */
	public function register_routes() {
		$id = array(
			'id' => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		);
		register_rest_route(
			self::NAMESPACE,
			'/export/options',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export_options' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/export/count',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'count' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => array(
					'options' => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/exports',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => array(
					'options' => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/exports/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'progress' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => $id,
			)
		);
		foreach ( array( 'batch', 'pause', 'resume', 'stop' ) as $action ) {
			register_rest_route(
				self::NAMESPACE,
				'/exports/(?P<id>\d+)/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, $action ),
					'permission_callback' => array( $this, 'permission_check' ),
					'args'                => $id,
				)
			);
		}
		register_rest_route(
			self::NAMESPACE,
			'/exports/(?P<id>\d+)/processing',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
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
			'/exports/(?P<id>\d+)/download',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'download' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => $id,
			)
		);
		add_filter( 'rest_pre_serve_request', array( $this, 'serve_file' ), 10, 4 );
	}

	/**
	 * Tot ce afișează ecranul de export: coloanele pe grupuri, meta-urile găsite pe produse, categoriile, filtrele
	 * și formatele.
	 *
	 * @return WP_REST_Response
	 */
	public function export_options() {
		$labels  = Columns::labels();
		$columns = array();
		foreach ( Columns::FIXED as $key => $def ) {
			$columns[] = array(
				'key'      => $key,
				'group'    => $def[0],
				'label'    => $labels[ $key ],
				'header'   => $def[1],
				'default'  => $def[2],
				'required' => in_array( $key, Columns::REQUIRED, true ),
				'woo'      => isset( \SavuMarius\ImportExport\Export\WooRows::MAP[ $key ] ),
			);
		}
		$categories = array();
		foreach ( (array) get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		) as $term ) {
			$categories[] = array(
				'id'     => (int) $term->term_id,
				'name'   => $term->name,
				'parent' => (int) $term->parent,
				'count'  => (int) $term->count,
			);
		}
		return new WP_REST_Response(
			array(
				'groups'     => Columns::groups(),
				'columns'    => $columns,
				'meta'       => self::meta_keys(),
				'categories' => $categories,
				'statuses'   => array(
					'publish' => __( 'Published', 'savu-marius-import-export' ),
					'draft'   => __( 'Draft', 'savu-marius-import-export' ),
					'pending' => __( 'Pending review', 'savu-marius-import-export' ),
					'private' => __( 'Private', 'savu-marius-import-export' ),
					'future'  => __( 'Scheduled', 'savu-marius-import-export' ),
					'trash'   => __( 'Trash', 'savu-marius-import-export' ),
				),
				'types'      => array(
					'simple'   => __( 'Simple', 'savu-marius-import-export' ),
					'variable' => __( 'Variable (with variations)', 'savu-marius-import-export' ),
					'external' => __( 'External / affiliate', 'savu-marius-import-export' ),
					'grouped'  => __( 'Grouped', 'savu-marius-import-export' ),
				),
				'encodings'  => Writer::ENCODINGS,
				'delimiters' => Writer::DELIMITERS,
				'zip'        => class_exists( 'ZipArchive' ),
				'defaults'   => Exporter::options( array() ),
				'total'      => Exporter::count( Exporter::options( array() ) ),
			)
		);
	}

	/**
	 * Meta-urile găsite pe produse și variații (fără cele interne sau deja exportate ca alte coloane), cu numărul de
	 * produse care le au. Cele care încep cu „_” sunt de obicei tehnice (ale altor plugin-uri).
	 *
	 * @return array[] [key, count]
	 */
	private static function meta_keys() {
		$cached = get_transient( 'smie_export_meta_keys' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		global $wpdb;
		$rows = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT pm.meta_key AS meta_key, COUNT(DISTINCT pm.post_id) AS n FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type IN ('product', 'product_variation') GROUP BY pm.meta_key ORDER BY pm.meta_key LIMIT %d",
				self::META_LIMIT + count( RowBuilder::META_SKIP )
			),
			ARRAY_A
		);
		$out  = array();
		foreach ( $rows as $row ) {
			if ( in_array( $row['meta_key'], RowBuilder::META_SKIP, true ) || in_array( $row['meta_key'], Migration::legacy_meta_keys(), true ) || 0 === strpos( $row['meta_key'], 'attribute_' ) ) {
				continue;
			}
			$out[] = array(
				'key'   => $row['meta_key'],
				'count' => (int) $row['n'],
			);
		}
		$out = array_slice( $out, 0, self::META_LIMIT );
		set_transient( 'smie_export_meta_keys', $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Câte produse corespund filtrelor (pentru ecran, la fiecare schimbare).
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response
	 */
	public function count( WP_REST_Request $request ) {
		$options = Exporter::options( (array) $request->get_param( 'options' ) );
		$total   = $options['statuses'] && $options['types'] ? Exporter::count( $options ) : 0;
		return new WP_REST_Response( array( 'total' => $total ) );
	}

	/**
	 * „Pornește exportul”.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create( WP_REST_Request $request ) {
		$job = $this->exporter->create( (array) $request->get_param( 'options' ) );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		return new WP_REST_Response( $this->state( $job ), 201 );
	}

	/**
	 * Progresul (dă și un impuls procesării în fundal).
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function progress( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );
		if ( ! $this->exporter->get( $id ) ) {
			return self::not_found();
		}
		$this->exporter->nudge( $id );
		return new WP_REST_Response( $this->state( $this->exporter->get( $id ) ) );
	}

	/**
	 * Un lot, din browser.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function batch( WP_REST_Request $request ) {
		$res = $this->exporter->batch( (int) $request->get_param( 'id' ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return new WP_REST_Response( $this->state( $this->exporter->get( (int) $request->get_param( 'id' ) ) ) + array( 'busy' => $res['busy'] ) );
	}

	/**
	 * Pauză.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function pause( WP_REST_Request $request ) {
		return $this->respond( $this->exporter->pause( (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * Reluare.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function resume( WP_REST_Request $request ) {
		return $this->respond( $this->exporter->resume( (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * Oprește.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function stop( WP_REST_Request $request ) {
		return $this->respond( $this->exporter->stop( (int) $request->get_param( 'id' ) ) );
	}

	/**
	 * Modul de procesare.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function processing( WP_REST_Request $request ) {
		return $this->respond( $this->exporter->set_processing( (int) $request->get_param( 'id' ), (string) $request->get_param( 'processing' ) ) );
	}

	/**
	 * Descărcarea: verificările se fac aici; fișierul e trimis de serve_file(), direct de pe disc.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function download( WP_REST_Request $request ) {
		$job = $this->exporter->get( (int) $request->get_param( 'id' ) );
		if ( ! $job ) {
			return self::not_found();
		}
		if ( 'done' !== $job['status'] ) {
			return new WP_Error( 'smie_job_state', __( 'The export is not finished yet.', 'savu-marius-import-export' ), array( 'status' => 409 ) );
		}
		if ( ! is_file( $job['file_path'] ) ) {
			return new WP_Error( 'smie_file_gone', __( 'The file was deleted automatically (see Settings → keep files). Start the export again.', 'savu-marius-import-export' ), array( 'status' => 410 ) );
		}
		return new WP_REST_Response(
			array(
				'path' => $job['file_path'],
				'name' => $job['file_name'],
				'type' => $job['file_type'],
			)
		);
	}

	/**
	 * Trimite fișierul exportat (WordPress ar trimite altfel JSON).
	 *
	 * @param bool            $served  Răspunsul a fost deja trimis.
	 * @param mixed           $result  Răspunsul.
	 * @param WP_REST_Request $request Cererea.
	 * @param \WP_REST_Server $server  Serverul.
	 * @return bool
	 */
	public function serve_file( $served, $result, $request, $server ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( $served || ! $result instanceof WP_REST_Response || 200 !== $result->get_status() ) {
			return $served;
		}
		if ( ! preg_match( '#^/' . preg_quote( self::NAMESPACE, '#' ) . '/exports/\d+/download$#', $request->get_route() ) ) {
			return $served;
		}
		$data = $result->get_data();
		if ( ! is_array( $data ) || empty( $data['path'] ) || ! is_file( $data['path'] ) ) {
			return $served;
		}
		$type = 'xlsx' === $data['type'] ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=utf-8';
		if ( ! headers_sent() ) {
			header( 'Content-Type: ' . $type );
			header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $data['name'] ) . '"' );
			header( 'Content-Length: ' . filesize( $data['path'] ) );
			header( 'X-Content-Type-Options: nosniff' );
		}
		readfile( $data['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		return true;
	}

	/**
	 * Starea pentru interfață.
	 *
	 * @param array $job Job-ul.
	 * @return array
	 */
	private function state( array $job ) {
		$stats = array_merge( Exporter::empty_stats(), (array) $job['stats'] );
		unset( $stats['columns'], $stats['offset'] );
		return array(
			'job' => array(
				'id'         => $job['id'],
				'kind'       => $job['kind'],
				'status'     => $job['status'],
				'file_name'  => $job['file_name'],
				'file_type'  => $job['file_type'],
				'pos'        => $job['pos'],
				'total'      => $job['total_groups'],
				'stats'      => $stats,
				'options'    => $job['options'],
				'processing' => $this->exporter->processing( $job['id'] ),
				'created_at' => $job['created_at'],
			),
			'log' => $this->jobs->get_log_tail( $job['id'], 50 ),
		);
	}

	/**
	 * Răspunsul unei acțiuni.
	 *
	 * @param array|WP_Error $job Job-ul sau eroarea.
	 * @return WP_REST_Response|WP_Error
	 */
	private function respond( $job ) {
		return is_wp_error( $job ) ? $job : new WP_REST_Response( $this->state( $job ) );
	}

	/**
	 * Export inexistent.
	 *
	 * @return WP_Error
	 */
	private static function not_found() {
		return new WP_Error( 'smie_job_not_found', __( 'The export does not exist.', 'savu-marius-import-export' ), array( 'status' => 404 ) );
	}
}
