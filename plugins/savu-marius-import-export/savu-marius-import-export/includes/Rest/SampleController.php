<?php
/**
 * GET /smie/v1/sample-file?format=csv|xlsx — fișierul model pentru import (pasul 1). Doar citire: nu scrie nimic
 * în baza de date; fișierul e generat într-un fișier temporar, trimis și șters.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Rest;

use SavuMarius\ImportExport\Files\SampleFile;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Descărcarea fișierului model.
 */
class SampleController extends Controller {

	/**
	 * Ruta.
	 */
	const ROUTE = '/sample-file';

	/**
	 * Înregistrează rutele.
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'download' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => array(
					'format' => array(
						'type'    => 'string',
						'enum'    => array( 'csv', 'xlsx' ),
						'default' => 'xlsx',
					),
				),
			)
		);
		add_filter( 'rest_pre_serve_request', array( $this, 'serve' ), 10, 4 );
	}

	/**
	 * Fișierul model, ca text (CSV) sau ca date binare (Excel).
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function download( WP_REST_Request $request ) {
		$format = 'csv' === $request->get_param( 'format' ) ? 'csv' : 'xlsx';
		if ( 'xlsx' === $format && ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'smie_no_zip', __( 'The PHP “zip” extension is missing on this server, so Excel files cannot be created. Download the CSV sample.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		$path     = get_temp_dir() . 'smie-sample-' . wp_generate_password( 12, false ) . '.' . $format;
		$switched = self::switch_to_user_locale();
		try {
			SampleFile::write( $path, $format );
			$data = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$name = SampleFile::file_name( $format );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'smie_sample', $e->getMessage(), array( 'status' => 500 ) );
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
		$response = new WP_REST_Response( $data );
		$response->header( 'Content-Type', 'xlsx' === $format ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=utf-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="' . $name . '"' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		return $response;
	}

	/**
	 * Trimite fișierul ca atare (WordPress l-ar trimite altfel ca JSON).
	 *
	 * @param bool            $served  Răspunsul a fost deja trimis.
	 * @param mixed           $result  Răspunsul.
	 * @param WP_REST_Request $request Cererea.
	 * @param \WP_REST_Server $server  Serverul.
	 * @return bool
	 */
	public function serve( $served, $result, $request, $server ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( $served || ! $result instanceof WP_REST_Response || 200 !== $result->get_status() || ! is_string( $result->get_data() ) ) {
			return $served;
		}
		if ( '/' . self::NAMESPACE . self::ROUTE !== $request->get_route() ) {
			return $served;
		}
		echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fișier CSV / Excel, nu HTML.
		return true;
	}
}
