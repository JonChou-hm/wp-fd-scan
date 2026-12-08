<?php
/**
 * Șabloanele: GET|POST /templates, GET|PUT|DELETE /templates/{id}, /duplicate, /import, /export.
 * Aceleași rute pentru șabloanele de export, sub /export-templates.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Rest;

use SavuMarius\ImportExport\Mapping\Template;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Rutele șabloanelor.
 */
class TemplatesController extends Controller {

	/**
	 * Depozitul de șabloane.
	 *
	 * @var Template
	 */
	private $templates;

	/**
	 * Ruta de bază: /templates (import) sau /export-templates.
	 *
	 * @var string
	 */
	private $base;

	/**
	 * Constructor.
	 *
	 * @param Template|null $templates Depozitul de șabloane (implicit cele de import).
	 */
	public function __construct( ?Template $templates = null ) {
		$this->templates = $templates ? $templates : new Template();
		$this->base      = 'export' === $this->templates->kind() ? '/export-templates' : '/templates';
	}

	/**
	 * Înregistrează rutele.
	 */
	public function register_routes() {
		$body = array(
			'name'    => array( 'type' => 'string' ),
			'mapping' => array( 'type' => 'object' ),
			'options' => array( 'type' => 'object' ),
		);
		register_rest_route(
			self::NAMESPACE,
			$this->base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this, 'permission_check' ),
					'args'                => $body + array(
						'format'  => array( 'type' => 'string' ),
						'version' => array( 'type' => 'integer' ),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$this->base . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'permission_check' ),
					'args'                => $body,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$this->base . '/(?P<id>\d+)/duplicate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'duplicate_item' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$this->base . '/import',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import_items' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$this->base . '/export',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export_items' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);
	}

	/**
	 * Copie a unui șablon („Duplică”), cu numele „… (2)”.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function duplicate_item( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );
		if ( ! $this->templates->get( $id ) ) {
			return self::not_found();
		}
		$copy = $this->templates->duplicate( $id );
		if ( ! $copy ) {
			return new WP_Error( 'smie_template_save', __( 'The template could not be saved (database error). Deactivate and reactivate the plugin, then try again.', 'savu-marius-import-export' ), array( 'status' => 500 ) );
		}
		return new WP_REST_Response( $this->public_fields( $this->templates->get( $copy ) ), 201 );
	}

	/**
	 * Importă un fișier JSON exportat (un șablon sau toate). Corpul cererii este conținutul fișierului.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_items( WP_REST_Request $request ) {
		$ids = $this->templates->import( $request->get_json_params() );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		$items = array();
		foreach ( $ids as $id ) {
			$items[] = $this->public_fields( $this->templates->get( $id ) );
		}
		return new WP_REST_Response( $items, 201 );
	}

	/**
	 * Fișierul JSON cu toate șabloanele („Exportă toate”).
	 *
	 * @return WP_REST_Response
	 */
	public function export_items() {
		return new WP_REST_Response( Template::export_all( $this->templates->all(), $this->templates->kind() ) );
	}

	/**
	 * Lista.
	 *
	 * @return WP_REST_Response
	 */
	public function get_items() {
		return new WP_REST_Response( array_map( array( $this, 'public_fields' ), $this->templates->all() ) );
	}

	/**
	 * Un șablon, cu fișierul JSON de export.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		$t = $this->templates->get( (int) $request->get_param( 'id' ) );
		if ( ! $t ) {
			return self::not_found();
		}
		$out           = $this->public_fields( $t );
		$out['export'] = Template::export( $t );
		return new WP_REST_Response( $out );
	}

	/**
	 * Salvează un șablon nou (din wizard sau dintr-un fișier JSON importat).
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( WP_REST_Request $request ) {
		$format = $request->get_param( 'format' );
		$kind   = $this->templates->kind();
		if ( null !== $format && Template::format( $kind ) !== $format ) {
			return $this->templates->invalid_file();
		}
		if ( (int) $request->get_param( 'version' ) > Template::FORMAT_VERSION ) {
			return new WP_Error( 'smie_template_version', __( 'This template was exported by a newer version of the plugin. Update the plugin, then import it again.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		$name = Template::clean_name( (string) $request->get_param( 'name' ) );
		if ( '' === $name ) {
			return new WP_Error( 'smie_template_name', __( 'Enter a name for the template.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		$mapping = $request->get_param( 'mapping' );
		$options = $request->get_param( 'options' );
		if ( 'import' === $kind && ! is_array( $mapping ) ) {
			return new WP_Error( 'smie_template_mapping', __( 'The template has no mapping.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		if ( 'export' === $kind && ! is_array( $options ) ) {
			return new WP_Error( 'smie_template_options', __( 'The template has no export options.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		$id = $this->templates->create( $name, is_array( $mapping ) ? $mapping : array(), is_array( $options ) ? $options : array() );
		if ( ! $id ) {
			return new WP_Error( 'smie_template_save', __( 'The template could not be saved (database error). Deactivate and reactivate the plugin, then try again.', 'savu-marius-import-export' ), array( 'status' => 500 ) );
		}
		return new WP_REST_Response( $this->public_fields( $this->templates->get( $id ) ), 201 );
	}

	/**
	 * Modifică un șablon (redenumire sau suprascriere cu maparea curentă).
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );
		if ( ! $this->templates->get( $id ) ) {
			return self::not_found();
		}
		$data = array();
		if ( null !== $request->get_param( 'name' ) ) {
			$data['name'] = Template::clean_name( (string) $request->get_param( 'name' ) );
			if ( '' === $data['name'] ) {
				return new WP_Error( 'smie_template_name', __( 'Enter a name for the template.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
			}
		}
		foreach ( array( 'mapping', 'options' ) as $key ) {
			if ( is_array( $request->get_param( $key ) ) ) {
				$data[ $key ] = $request->get_param( $key );
			}
		}
		$this->templates->update( $id, $data );
		return new WP_REST_Response( $this->public_fields( $this->templates->get( $id ) ) );
	}

	/**
	 * Șterge un șablon.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );
		if ( ! $this->templates->get( $id ) ) {
			return self::not_found();
		}
		$this->templates->delete( $id );
		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => $id,
			)
		);
	}

	/**
	 * Câmpurile trimise în răspuns, plus numele autorului.
	 *
	 * @param array $t Șablonul.
	 * @return array
	 */
	public function public_fields( array $t ) {
		$user            = $t['created_by'] ? get_userdata( $t['created_by'] ) : false;
		$t['created_by'] = array(
			'id'   => $t['created_by'],
			'name' => $user ? $user->display_name : '',
		);
		return $t;
	}

	/**
	 * Șablon inexistent.
	 *
	 * @return WP_Error
	 */
	private static function not_found() {
		return new WP_Error( 'smie_template_not_found', __( 'The template does not exist (it may have been deleted).', 'savu-marius-import-export' ), array( 'status' => 404 ) );
	}
}
