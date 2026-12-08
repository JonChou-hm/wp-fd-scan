<?php
/**
 * Api search products.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	/**
	 * Class-wpext-dealpulse-api-search-products.
	 *
	 * @package WPEXT_Dealpulse
	 */
	exit;
}

/**
 * GET /wpext-dealpulse/v1/search-products
 */
class WPEXT_DEALPULSE_API_Search_Products extends WPEXT_DEALPULSE_API_Base {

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
		$this->route        = '/search-products';
		$this->public_api   = false;
		$this->request_args = array(
			'search'   => array(
				'required'          => false,
				'sanitize_callback' => 'sanitize_text_field',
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
		$ids      = $this->get_sanitized_arg( 'ids' );
		$per_page = $this->get_sanitized_arg( 'per_page', 'integer' );
		$per_page = $per_page ? min( 100, max( 1, $per_page ) ) : 20;

		$results = array();

		if ( function_exists( 'wc_get_product' ) ) {
			if ( $ids ) {
				$id_array = array_filter( array_map( 'absint', explode( ',', $ids ) ) );
				foreach ( $id_array as $product_id ) {
					$product = wc_get_product( $product_id );
					if ( $product ) {
						$results[] = $this->format_product_option( $product );
					}
				}
			} elseif ( $search ) {
				$product_ids = $this->search_product_ids( $search, $per_page );
				foreach ( $product_ids as $product_id ) {
					$product = wc_get_product( $product_id );
					if ( $product ) {
						$results[] = $this->format_product_option( $product );
					}
				}
			}
		}

		if ( empty( $results ) ) {
			$results = $this->query_products_fallback( $search, $ids, $per_page );
		}

		$this->response_code = 200;

		return $this->success_response(
			$results,
			__( 'Products loaded successfully.', 'dealpulse' )
		);
	}

	/**
	 * Summary.
	 *
	 * @param string $search   Search term.
	 * @param int    $per_page Result limit.
	 * @return array<int>
	 */
	private function search_product_ids( $search, $per_page ) {
		$search = wc_clean( wp_unslash( (string) $search ) );
		if ( '' === $search ) {
			return array();
		}

		if ( function_exists( 'WC' ) && WC()->product_data_store && method_exists( WC()->product_data_store, 'search_products' ) ) {
			$ids = WC()->product_data_store->search_products( $search, '', true, false, $per_page );
			return array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
		}

		$args = array(
			'post_type'      => array( 'product', 'product_variation' ),
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'orderby'        => 'title',
			'order'          => 'ASC',
			's'              => $search,
			'fields'         => 'ids',
		);

		$query = new WP_Query( $args );

		return array_map( 'absint', (array) $query->posts );
	}

	/**
	 * Summary.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return array{value: string, label: string}
	 */
	private function format_product_option( $product ) {
		return array(
			'value' => (string) $product->get_id(),
			'label' => WPEXT_Dealpulse_Rule_Helpers::format_product_display_label( $product->get_id() ),
		);
	}

	/**
	 * Legacy product-only query when WooCommerce helpers are unavailable.
	 *
	 * @param string $search   Search term.
	 * @param string $ids      Comma-separated ids.
	 * @param int    $per_page Result limit.
	 * @return array<int, array{value: string, label: string}>
	 */
	private function query_products_fallback( $search, $ids, $per_page ) {
		$args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);

		if ( $ids ) {
			$id_array               = array_filter( array_map( 'absint', explode( ',', $ids ) ) );
			$args['post__in']       = $id_array;
			$args['orderby']        = 'post__in';
			$args['posts_per_page'] = count( $id_array );
		} elseif ( $search ) {
			$args['s'] = $search;
		}

		$query   = new WP_Query( $args );
		$results = array();

		if ( $query->have_posts() ) {
			foreach ( $query->posts as $post ) {
				$results[] = array(
					'value' => (string) $post->ID,
					'label' => sprintf( '%s (#%d)', get_the_title( $post->ID ), (int) $post->ID ),
				);
			}
		}

		return $results;
	}
}

WPEXT_DEALPULSE_API_Loader::register( 'WPEXT_DEALPULSE_API_Search_Products' );
