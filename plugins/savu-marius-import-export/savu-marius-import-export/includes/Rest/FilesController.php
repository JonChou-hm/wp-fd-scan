<?php
/**
 * Pasul 1 — Fișier: POST /files (încărcare), GET și PUT /jobs/{id}/file (foaie, rând de antet, separator).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Rest;

use SavuMarius\ImportExport\Files\FileStore;
use SavuMarius\ImportExport\Files\Table;
use SavuMarius\ImportExport\Jobs\JobRepository;
use SavuMarius\ImportExport\Jobs\Pipeline;
use SavuMarius\ImportExport\Settings;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Încărcarea și citirea fișierului unui import.
 */
class FilesController extends Controller {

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
			'/files',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'upload' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/file',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_file' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_file' ),
					'permission_callback' => array( $this, 'permission_check' ),
					'args'                => array(
						'sheet'      => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'header_row' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
						'delimiter'  => array(
							'type' => 'string',
							'enum' => array( '', ',', ';', "\t", '|' ),
						),
					),
				),
			)
		);
	}

	/**
	 * Încărcarea: salvează fișierul, creează job-ul (draft) și întoarce informațiile pasului 1.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function upload( WP_REST_Request $request ) {
		$files = $request->get_file_params();
		if ( empty( $files['file'] ) || ! is_array( $files['file'] ) ) {
			return new WP_Error( 'smie_no_file', __( 'No file was received. Choose a .csv or .xlsx file and try again.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		$file  = $files['file'];
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_OK;
		if ( UPLOAD_ERR_OK !== $error ) {
			return $this->upload_error( $error );
		}

		$stored = FileStore::store( (string) $file['tmp_name'], (string) $file['name'] );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		try {
			$table = Table::open( $stored['path'], $stored['type'] );
		} catch ( RuntimeException $e ) {
			FileStore::delete( $stored['path'] );
			return new WP_Error( 'smie_file_read', $e->getMessage(), array( 'status' => 400 ) );
		}

		$id = $this->jobs->create(
			array(
				'file_path'  => $stored['path'],
				'file_name'  => $stored['name'],
				'file_type'  => $stored['type'],
				'sheet'      => $table->sheet,
				'header_row' => $table->header_row,
				'options'    => array_merge( Settings::import_defaults(), array( 'delimiter' => $table->delimiter ) ),
			)
		);
		if ( ! $id ) {
			FileStore::delete( $stored['path'] );
			return new WP_Error( 'smie_job_create', __( 'The import could not be created (database error). Deactivate and reactivate the plugin, then try again.', 'savu-marius-import-export' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response(
			array(
				'job'  => ( new JobsController( $this->jobs ) )->public_fields( $this->jobs->get( $id ) ),
				'file' => $table->inspect(),
			),
			201
		);
	}

	/**
	 * Informațiile pasului 1 pentru setările curente.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_file( WP_REST_Request $request ) {
		$job = $this->jobs->get( (int) $request->get_param( 'id' ) );
		if ( ! $job ) {
			return self::not_found();
		}
		try {
			return new WP_REST_Response( Pipeline::table( $job )->inspect() );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'smie_file_read', $e->getMessage(), array( 'status' => 400 ) );
		}
	}

	/**
	 * Schimbă foaia, rândul de antet sau separatorul.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_file( WP_REST_Request $request ) {
		$job = $this->jobs->get( (int) $request->get_param( 'id' ) );
		if ( ! $job ) {
			return self::not_found();
		}
		if ( 'draft' !== $job['status'] && 'previewed' !== $job['status'] ) {
			return self::locked();
		}
		$options  = is_array( $job['options'] ) ? $job['options'] : array();
		$settings = array(
			'sheet'      => (int) $job['sheet'],
			'header_row' => (int) $job['header_row'],
			'delimiter'  => isset( $options['delimiter'] ) ? (string) $options['delimiter'] : '',
		);
		if ( null !== $request->get_param( 'sheet' ) && (int) $request->get_param( 'sheet' ) !== $settings['sheet'] ) {
			$settings['sheet']      = (int) $request->get_param( 'sheet' );
			$settings['header_row'] = 0; // Altă foaie: antetul se detectează din nou.
		}
		if ( null !== $request->get_param( 'header_row' ) ) {
			$settings['header_row'] = (int) $request->get_param( 'header_row' );
		}
		if ( null !== $request->get_param( 'delimiter' ) ) {
			$settings['delimiter'] = (string) $request->get_param( 'delimiter' );
		}

		try {
			$table = Table::open( $job['file_path'], (string) $job['file_type'], $settings );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'smie_file_read', $e->getMessage(), array( 'status' => 400 ) );
		}

		$options['delimiter'] = '' === $settings['delimiter'] ? '' : $table->delimiter;
		$this->jobs->update(
			$job['id'],
			array(
				'sheet'      => $table->sheet,
				'header_row' => $table->header_row,
				'options'    => $options,
				'status'     => 'draft',
			)
		);
		return new WP_REST_Response( $table->inspect() );
	}

	/**
	 * Mesajul pentru o eroare de încărcare PHP.
	 *
	 * @param int $code Codul UPLOAD_ERR_*.
	 * @return WP_Error
	 */
	private function upload_error( $code ) {
		if ( in_array( $code, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			return new WP_Error(
				'smie_file_too_large',
				/* translators: %s: maximum upload size, e.g. 8 MB */
				sprintf( __( 'The file is larger than the server allows (%s). Split it into smaller files, save it as CSV (smaller than Excel), or ask your host to increase upload_max_filesize.', 'savu-marius-import-export' ), size_format( wp_max_upload_size() ) ),
				array( 'status' => 413 )
			);
		}
		if ( UPLOAD_ERR_PARTIAL === $code ) {
			return new WP_Error( 'smie_file_partial', __( 'The file was only partially uploaded. Check your internet connection and try again.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		return new WP_Error(
			'smie_file_upload',
			__( 'The server could not receive the file (temporary folder missing or not writable). Contact your host.', 'savu-marius-import-export' ),
			array(
				'status'  => 500,
				'details' => 'UPLOAD_ERR ' . $code,
			)
		);
	}

	/**
	 * Job inexistent.
	 *
	 * @return WP_Error
	 */
	public static function not_found() {
		return new WP_Error( 'smie_job_not_found', __( 'The import does not exist.', 'savu-marius-import-export' ), array( 'status' => 404 ) );
	}

	/**
	 * Job pornit: fișierul și maparea nu se mai pot schimba.
	 *
	 * @return WP_Error
	 */
	public static function locked() {
		return new WP_Error( 'smie_job_locked', __( 'This import has already started, so its file and mapping can no longer be changed. Start a new import.', 'savu-marius-import-export' ), array( 'status' => 409 ) );
	}
}
