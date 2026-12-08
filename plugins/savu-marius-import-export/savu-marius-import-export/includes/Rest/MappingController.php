<?php
/**
 * Pasul 2 — Mapare: câmpurile WooCommerce, auto-maparea, salvarea mapării, previzualizarea datelor mapate
 * și verificarea cu motorul în modul dry (fără nicio scriere).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Rest;

use SavuMarius\ImportExport\Engine\Dataset;
use SavuMarius\ImportExport\Engine\Importer;
use SavuMarius\ImportExport\Engine\Row;
use SavuMarius\ImportExport\Jobs\JobRepository;
use SavuMarius\ImportExport\Jobs\Pipeline;
use SavuMarius\ImportExport\Mapping\AutoMapper;
use SavuMarius\ImportExport\Mapping\Fields;
use SavuMarius\ImportExport\Mapping\Mapper;
use SavuMarius\ImportExport\Mapping\Transforms;
use SavuMarius\ImportExport\Settings;
use RuntimeException;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Rutele mapării.
 */
class MappingController extends Controller {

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
		$id   = array(
			'id' => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		);
		$body = array(
			'mapping' => array( 'type' => 'object' ),
			'options' => array( 'type' => 'object' ),
		);
		register_rest_route(
			self::NAMESPACE,
			'/fields',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_fields' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/automap',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'automap' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => $id,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/mapping',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'save' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => $id + $body,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/mapped',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'mapped' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => $id + $body + array(
					'offset' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
					'limit'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 3,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/field-preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'field_preview' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => $id + array(
					'field' => array(
						'type'    => 'string',
						'default' => '',
					),
					'spec'  => array(
						'type' => array( 'object', 'string' ),
					),
					'limit' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 10,
						'default' => 3,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/products',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'products' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => $id + $body + array(
					'search' => array(
						'type'    => 'string',
						'default' => '',
					),
					'rows'   => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'integer' ),
						'default' => array(),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/jobs/(?P<id>\d+)/dry-run',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dry_run' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => $id + $body + array(
					'index' => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
				),
			)
		);
	}

	/**
	 * Câmpurile WooCommerce, grupurile, transformările și atributele globale existente.
	 *
	 * @return WP_REST_Response
	 */
	public function get_fields() {
		return new WP_REST_Response(
			array(
				'groups'           => Fields::groups(),
				'fields'           => Fields::catalog(),
				'transforms'       => Transforms::TYPES,
				'value_separators' => Mapper::VALUE_SEPARATORS,
				'attributes'       => AutoMapper::site_attributes(),
				'update_fields'    => Importer::update_fields(),
				'defaults'         => Pipeline::options( Settings::import_defaults() ),
			)
		);
	}

	/**
	 * Maparea propusă pentru fișierul job-ului (nu se salvează).
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function automap( WP_REST_Request $request ) {
		$job = $this->jobs->get( (int) $request->get_param( 'id' ) );
		if ( ! $job ) {
			return FilesController::not_found();
		}
		try {
			$table = Pipeline::table( $job );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'smie_file_read', $e->getMessage(), array( 'status' => 400 ) );
		}
		return new WP_REST_Response( AutoMapper::suggest( $table->columns() ) );
	}

	/**
	 * Salvează maparea și opțiunile în job (starea wizard-ului, PRD §5). Întoarce și erorile de validare.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save( WP_REST_Request $request ) {
		$job = $this->jobs->get( (int) $request->get_param( 'id' ) );
		if ( ! $job ) {
			return FilesController::not_found();
		}
		if ( 'draft' !== $job['status'] && 'previewed' !== $job['status'] ) {
			return FilesController::locked();
		}
		$data = array( 'status' => 'draft' );
		if ( is_array( $request->get_param( 'mapping' ) ) ) {
			$data['mapping'] = Mapper::normalize( $request->get_param( 'mapping' ) );
		}
		if ( is_array( $request->get_param( 'options' ) ) ) {
			$current         = is_array( $job['options'] ) ? $job['options'] : array();
			$data['options'] = array_merge( $current, Pipeline::options( array_merge( $current, $request->get_param( 'options' ) ) ) );
		}
		$this->jobs->update( $job['id'], $data );
		$job = $this->jobs->get( $job['id'] );

		$errors        = array();
		$option_errors = array();
		try {
			$table         = Pipeline::table( $job );
			$mapper        = new Mapper( (array) $job['mapping'], Pipeline::options( (array) $job['options'] ) );
			$errors        = $mapper->validate( $table->columns() );
			$option_errors = $mapper->validate_options();
		} catch ( RuntimeException $e ) {
			$errors[] = $e->getMessage();
		}
		return new WP_REST_Response(
			array(
				'job'           => ( new JobsController( $this->jobs ) )->public_fields( $job ),
				'errors'        => $errors,
				// Erorile pasului 3: nu blochează trecerea la pasul 3, doar preview-ul și pornirea importului.
				'option_errors' => $option_errors,
			)
		);
	}

	/**
	 * Rezultatul unui singur câmp pe primele rânduri: valoarea din fișier și valoarea după transformări.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function field_preview( WP_REST_Request $request ) {
		$job = $this->jobs->get( (int) $request->get_param( 'id' ) );
		if ( ! $job ) {
			return FilesController::not_found();
		}
		$spec = $request->get_param( 'spec' );
		if ( null === $spec ) {
			return new WP_Error( 'smie_no_spec', __( 'Choose a column or enter a fixed text for this field.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
		}
		foreach ( is_array( $spec ) && isset( $spec['transforms'] ) && is_array( $spec['transforms'] ) ? $spec['transforms'] : array() as $t ) {
			if ( is_array( $t ) && isset( $t['type'] ) && 'replace' === $t['type'] && ! empty( $t['regex'] ) && null === Transforms::regex( (string) ( isset( $t['search'] ) ? $t['search'] : '' ), ! empty( $t['case_sensitive'] ) ) ) {
				return new WP_Error( 'smie_regex', __( 'The regular expression in “Find and replace” is not valid.', 'savu-marius-import-export' ), array( 'status' => 400 ) );
			}
		}
		try {
			$table = Pipeline::table( $job );
			$rows  = ( new Mapper( array(), Pipeline::options( (array) $job['options'] ) ) )->preview_field( $table, (string) $request->get_param( 'field' ), $spec, (int) $request->get_param( 'limit' ) );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'smie_file_read', $e->getMessage(), array( 'status' => 400 ) );
		}
		return new WP_REST_Response( array( 'rows' => $rows ) );
	}

	/**
	 * Datele mapate (fără motor): numărul de produse, rândurile ignorate și primele produse, câmp cu câmp.
	 * Folosit pentru previzualizarea live a transformărilor.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function mapped( WP_REST_Request $request ) {
		$ctx = $this->context( $request );
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}
		$built      = $ctx['built'];
		$variations = 0;
		foreach ( $built['groups'] as $g ) {
			$variations += count( $g['variations'] );
		}
		$items = array();
		foreach ( array_slice( $built['groups'], (int) $request->get_param( 'offset' ), (int) $request->get_param( 'limit' ) ) as $g ) {
			$items[] = self::group_item( $g, $built['dataset'] );
		}
		return new WP_REST_Response(
			array(
				'errors'          => $ctx['errors'],
				'products'        => count( $built['groups'] ),
				'variations'      => $variations,
				'ignored'         => $built['ignored'],
				'ignored_message' => Pipeline::ignored_message( $built['ignored'] ),
				'ignored_rows'    => array_slice( $built['ignored_rows'], 0, 50 ),
				'missing_skus'    => $built['filter']['missing'],
				'missing_rows'    => $built['filter']['missing_rows'],
				'items'           => $items,
			)
		);
	}

	/**
	 * Câte produse găsite întoarce căutarea pentru importul de test.
	 */
	const PRODUCTS_PER_SEARCH = 20;

	/**
	 * Produsele din fișier pentru importul de test (pasul 3): căutare după SKU sau titlu, plus produsele deja
	 * alese (după rând). Lista e construită fără filtrul de test, ca să poată fi ales orice produs.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function products( WP_REST_Request $request ) {
		$ctx = $this->context( $request, true );
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}
		$search   = self::search_key( (string) $request->get_param( 'search' ) );
		$wanted   = array_map( 'intval', (array) $request->get_param( 'rows' ) );
		$items    = array();
		$selected = array();
		$found    = 0;
		foreach ( $ctx['built']['groups'] as $g ) {
			if ( 'orphan' === $g['type'] ) {
				continue;
			}
			$item = array(
				'row'        => (int) $g['row']['__row'],
				'type'       => $g['type'],
				'sku'        => Row::get( $g['row'], 'sku' ),
				'title'      => Row::get( $g['row'], 'title' ),
				'variations' => count( $g['variations'] ),
			);
			if ( in_array( $item['row'], $wanted, true ) ) {
				$selected[] = $item;
			}
			if ( '' === $search || false !== strpos( self::search_key( $item['sku'] . ' ' . $item['title'] ), $search ) ) {
				++$found;
				if ( count( $items ) < self::PRODUCTS_PER_SEARCH ) {
					$items[] = $item;
				}
			}
		}
		return new WP_REST_Response(
			array(
				'items'    => $items,
				'found'    => $found,
				'selected' => $selected,
			)
		);
	}

	/**
	 * Textul pentru căutare: fără diacritice, litere mici („Geantă” = „geanta”).
	 *
	 * @param string $text Textul.
	 * @return string
	 */
	private static function search_key( $text ) {
		$text = remove_accents( trim( $text ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Verificarea cu motorul, în modul dry (zero scrieri): un singur produs (index) sau tot fișierul.
	 *
	 * @param WP_REST_Request $request Cererea.
	 * @return WP_REST_Response|WP_Error
	 */
	public function dry_run( WP_REST_Request $request ) {
		$ctx = $this->context( $request );
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}
		if ( $ctx['errors'] ) {
			return new WP_Error( 'smie_mapping_invalid', implode( ' ', $ctx['errors'] ), array( 'status' => 400 ) );
		}
		$built  = $ctx['built'];
		$runner = Pipeline::runner( $built, $ctx['options'], $ctx['job']['uuid'] );

		if ( null !== $request->get_param( 'index' ) ) {
			$i = (int) $request->get_param( 'index' );
			if ( ! isset( $built['groups'][ $i ] ) ) {
				return new WP_Error( 'smie_no_product', __( 'There is no product at this position.', 'savu-marius-import-export' ), array( 'status' => 404 ) );
			}
			$preview = $runner->preview( array( $built['groups'][ $i ] ) );
			$thumbs  = array();
			foreach ( $preview['reports'][0]['image_ids'] as $aid ) {
				$url = wp_get_attachment_image_url( $aid, 'thumbnail' );
				if ( $url ) {
					$thumbs[] = array(
						'id'    => $aid,
						'url'   => $url,
						'title' => get_the_title( $aid ),
					);
				}
			}
			return new WP_REST_Response(
				array(
					'index'  => $i,
					'total'  => count( $built['groups'] ),
					'item'   => self::group_item( $built['groups'][ $i ], $built['dataset'] ),
					'report' => $preview['reports'][0],
					'thumbs' => $thumbs,
				)
			);
		}

		$preview = $runner->preview( $built['groups'] );
		// Miniaturile imaginilor găsite (ID → URL), pentru tabelul din pasul 4.
		$thumbs = array();
		foreach ( $preview['reports'] as $r ) {
			foreach ( array_slice( $r['image_ids'], 0, 4 ) as $aid ) {
				if ( ! isset( $thumbs[ $aid ] ) ) {
					$thumbs[ $aid ] = (string) wp_get_attachment_image_url( $aid, 'thumbnail' );
				}
			}
		}
		return new WP_REST_Response(
			array(
				'summary'         => $preview['summary'],
				'new_terms'       => $preview['new_terms'],
				'new_roots'       => $preview['new_roots'],
				'thumbs'          => (object) $thumbs,
				'reports'         => $preview['reports'],
				'ignored'         => $built['ignored'],
				'ignored_message' => Pipeline::ignored_message( $built['ignored'] ),
				'missing_skus'    => $built['filter']['missing'],
				'missing_rows'    => $built['filter']['missing_rows'],
			)
		);
	}

	/**
	 * Job-ul, fișierul, maparea și opțiunile (din cerere sau, dacă lipsesc, cele salvate) și datele construite.
	 *
	 * @param WP_REST_Request $request  Cererea.
	 * @param bool            $all_rows Fără filtrul importului de test (toate produsele din fișier).
	 * @return array|WP_Error
	 */
	private function context( WP_REST_Request $request, $all_rows = false ) {
		$job = $this->jobs->get( (int) $request->get_param( 'id' ) );
		if ( ! $job ) {
			return FilesController::not_found();
		}
		$saved   = is_array( $job['options'] ) ? $job['options'] : array();
		$mapping = is_array( $request->get_param( 'mapping' ) ) ? $request->get_param( 'mapping' ) : (array) $job['mapping'];
		$options = Pipeline::options( is_array( $request->get_param( 'options' ) ) ? array_merge( $saved, $request->get_param( 'options' ) ) : $saved );
		if ( $all_rows ) {
			$options['only']      = '';
			$options['only_rows'] = array();
			$options['limit']     = 0;
		}
		try {
			$table  = Pipeline::table( $job );
			$errors = ( new Mapper( $mapping, $options ) )->validate_all( $table->columns() );
			$built  = Pipeline::build( $table, $mapping, $options );
		} catch ( RuntimeException $e ) {
			return new WP_Error( 'smie_mapping', $e->getMessage(), array( 'status' => 400 ) );
		}
		return array(
			'job'     => $job,
			'options' => $options,
			'errors'  => $errors,
			'built'   => $built,
		);
	}

	/**
	 * Un grup ca produs, câmp cu câmp (cheile din Fields), cu variațiile lui.
	 *
	 * @param array   $g  Grupul.
	 * @param Dataset $ds Datele (pentru etichetele atributelor).
	 * @return array
	 */
	private static function group_item( array $g, Dataset $ds ) {
		$fields = array();
		foreach ( Fields::keys() as $key ) {
			$col = Fields::column( $key );
			if ( '' !== $col && '' !== Row::get( $g['row'], $col ) ) {
				$fields[ $key ] = Row::get( $g['row'], $col );
			}
		}
		$images = Row::split( Row::get( $g['row'], 'images title' ) );
		if ( ! $images ) {
			$images = Row::split( Row::get( $g['row'], 'images filename' ) ? Row::get( $g['row'], 'images filename' ) : Row::get( $g['row'], 'image url' ) );
		}
		if ( ! $images ) {
			$images = Row::split( Row::get( $g['row'], 'images id' ) );
		}
		$variations = array();
		foreach ( $g['variations'] as $v ) {
			$attrs = array();
			foreach ( $v as $k => $val ) {
				if ( preg_match( '/^attribute value \((.+)\)$/', $k, $m ) ) {
					$label           = isset( $ds->attr_columns[ $m[1] ]['label'] ) ? $ds->attr_columns[ $m[1] ]['label'] : $m[1];
					$attrs[ $label ] = $val;
				}
			}
			$variations[] = array(
				'row'           => $v['__row'],
				'sku'           => Row::get( $v, 'sku' ),
				'regular_price' => Row::get( $v, 'regular price' ),
				'attributes'    => $attrs,
			);
		}
		return array(
			'row'        => $g['row']['__row'],
			'type'       => $g['type'],
			'fields'     => $fields,
			'images'     => $images,
			'variations' => $variations,
		);
	}
}
