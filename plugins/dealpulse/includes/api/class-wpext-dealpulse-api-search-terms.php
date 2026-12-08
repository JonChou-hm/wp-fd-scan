<?php
/**
 * Api search terms.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	/**
	 * Class-wpext-dealpulse-api-search-terms.
	 *
	 * @package WPEXT_Dealpulse
	 */
	exit;
}

/**
 * GET /wpext-dealpulse/v1/search-terms
 */
class WPEXT_DEALPULSE_API_Search_Terms extends WPEXT_DEALPULSE_API_Base {

	/**
	 * Summary.
	 *
	 * @var mixed Summary.
	 */
	public static $ins;

	/**
	 * Get singleton instance.
	 */
	public static function get_instance() {
		if ( null === self::$ins ) {
			self::$ins = new self();
		}

		return self::$ins;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct();
		$this->method       = WP_REST_Server::READABLE;
		$this->route        = '/search-terms';
		$this->public_api   = false;
		$this->request_args = array(
			'search'   => array(
				'required'          => false,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'taxonomy' => array(
				'required'          => true,
				'sanitize_callback' => 'sanitize_key',
			),
			'ids'      => array(
				'required'          => false,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'per_page' => array(
				'required'          => false,
				'default'           => 20,
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * Process API call.
	 */
	public function process_api_call() {
		$search   = $this->get_sanitized_arg( 'search' );
		$taxonomy = $this->get_sanitized_arg( 'taxonomy' );
		$ids      = $this->get_sanitized_arg( 'ids' );
		$per_page = $this->get_sanitized_arg( 'per_page', 'integer' );
		$per_page = $per_page ? min( 100, max( 1, $per_page ) ) : 20;

		$allowed_taxonomies = apply_filters(
			'wpext_dealpulse_search_term_taxonomies',
			array( 'product_cat', 'product_tag', 'product_type' )
		);

		if ( ! in_array( $taxonomy, $allowed_taxonomies, true ) || ! taxonomy_exists( $taxonomy ) ) {
			return $this->error_response_bad_request(
				__( 'Invalid taxonomy.', 'dealpulse' )
			);
		}

		$args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'number'     => $per_page,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);

		if ( $ids ) {
			$id_array        = array_map( 'absint', explode( ',', $ids ) );
			$id_array        = array_filter( $id_array );
			$args['include'] = $id_array;
			$args['orderby'] = 'include';
			$args['number']  = count( $id_array );
		} elseif ( $search ) {
			$args['name__like'] = $search;
		}

		$terms   = get_terms( $args );
		$results = array();

		if ( $terms && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$results[] = array(
					'value' => (string) $term->term_id,
					'label' => sprintf( '%s (#%d)', $term->name, (int) $term->term_id ),
				);
			}
		}

		$this->response_code = 200;

		return $this->success_response(
			$results,
			__( 'Terms loaded successfully.', 'dealpulse' )
		);
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_DEALPULSE_API_Search_Terms' );
