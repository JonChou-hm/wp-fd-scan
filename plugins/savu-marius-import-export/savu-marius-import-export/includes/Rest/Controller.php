<?php
/**
 * Baza controllerelor REST: namespace și verificarea permisiunilor.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Rest;

use SavuMarius\ImportExport\Jobs\JobRepository;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Toate rutele cer `manage_woocommerce`. Autentificarea prin cookie cere nonce-ul `wp_rest` (antetul X-WP-Nonce);
 * fără el, WordPress tratează cererea ca anonimă și permisiunea e refuzată.
 */
abstract class Controller {

	/**
	 * Namespace-ul REST.
	 */
	const NAMESPACE = 'smie/v1';

	/**
	 * Capabilitatea necesară.
	 */
	const CAP = 'manage_woocommerce';

	/**
	 * Înregistrează rutele.
	 */
	abstract public function register_routes();

	/**
	 * Verificarea comună a permisiunilor.
	 *
	 * @return true|WP_Error
	 */
	public function permission_check() {
		if ( current_user_can( self::CAP ) ) {
			return true;
		}
		return new WP_Error(
			'smie_forbidden',
			__( 'You do not have permission to import products.', 'savu-marius-import-export' ),
			array( 'status' => is_user_logged_in() ? 403 : 401 )
		);
	}

	/**
	 * Trece pe limba utilizatorului pentru un fișier descărcat direct din browser (modelul, jurnalul CSV).
	 * WordPress aplică `_locale=user` doar cererilor JSON, iar un link de descărcare nu este una.
	 * Se încheie cu restore_previous_locale() când întoarce true.
	 *
	 * @return bool A schimbat limba.
	 */
	protected static function switch_to_user_locale() {
		return get_current_user_id() && switch_to_user_locale( get_current_user_id() );
	}

	/**
	 * Rutele de import (`/jobs/{id}/…`) nu acționează niciodată asupra unui export: un export se poate doar citi
	 * (detaliile și jurnalul, în Istoric). Filtrul `rest_request_before_callbacks`.
	 *
	 * @param mixed            $response Răspunsul (sau eroarea) de până acum.
	 * @param array            $handler  Handler-ul rutei.
	 * @param \WP_REST_Request $request  Cererea.
	 * @return mixed
	 */
	public static function guard_export_jobs( $response, $handler, $request ) {
		if ( is_wp_error( $response ) || ! preg_match( '#^/' . preg_quote( self::NAMESPACE, '#' ) . '/jobs/(\d+)(/[a-z.\-]+)?$#', $request->get_route(), $m ) ) {
			return $response;
		}
		$read = 'GET' === $request->get_method() && in_array( isset( $m[2] ) ? $m[2] : '', array( '', '/log', '/log.csv' ), true );
		// Filtrul rulează înaintea permission_callback: fără drepturi, refuzul vine de la verificarea permisiunilor
		// (nu se dezvăluie nimic despre job).
		if ( $read || ! current_user_can( self::CAP ) ) {
			return $response;
		}
		$job = ( new JobRepository() )->get( (int) $m[1] );
		if ( $job && 'import' !== $job['kind'] ) {
			return new WP_Error( 'smie_job_kind', __( 'This action is only available for imports.', 'savu-marius-import-export' ), array( 'status' => 409 ) );
		}
		return $response;
	}
}
