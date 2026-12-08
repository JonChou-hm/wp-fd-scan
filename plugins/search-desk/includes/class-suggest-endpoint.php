<?php

namespace SearchDesk;

defined( 'ABSPATH' ) || exit;

class Suggest_Endpoint {

	const NAMESPACE_V1 = 'search-desk/v1';
	const ROUTE        = '/suggest';
	const AJAX_ACTION  = 'search_desk_suggest';
	const MAX_ITEMS    = 12;
	const MAX_TERMS    = 3;

	private $searcher;

	public function __construct( Searcher $searcher ) {
		$this->searcher = $searcher;
	}

	public function init() {
		add_action( 'rest_api_init', array( $this, 'register' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( $this, 'ajax' ) );
	}

	public function register() {
		register_rest_route(
			self::NAMESPACE_V1,
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'q'    => array(
						'type'              => 'string',
						'sanitize_callback' => array( __CLASS__, 'sanitize_query' ),
						'required'          => false,
					),
					'lang' => array(
						'type'      => 'string',
						'maxLength' => 20,
						'required'  => false,
					),
					'ctx'  => array(
						'type'     => 'string',
						'enum'     => array( 'suggest', 'focus' ),
						'required' => false,
					),
				),
			)
		);
	}

	public static function sanitize_query( $value ) {
		if ( is_string( $value ) || is_int( $value ) || is_float( $value ) ) {
			return sanitize_text_field( (string) $value );
		}
		return new \WP_Error( 'invalid_query', 'invalid_query', array( 'status' => 400 ) );
	}

	public function rest( $request ) {
		$out      = $this->handle( $request->get_param( 'q' ), $request->get_param( 'lang' ), $request->get_param( 'ctx' ) );
		$response = new \WP_REST_Response( $out['body'], $out['status'] );
		foreach ( $out['headers'] as $name => $value ) {
			$response->header( $name, $value );
		}
		return $response;
	}

	public function ajax() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		if ( 'GET' !== $method ) {
			wp_send_json( array( 'code' => 'method_not_allowed' ), 405 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$q    = isset( $_GET['q'] ) && is_string( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ( isset( $_GET['q'] ) ? array() : '' );
		$lang = isset( $_GET['lang'] ) && is_string( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : null;
		$ctx  = isset( $_GET['ctx'] ) && 'focus' === $_GET['ctx'] ? 'focus' : 'suggest';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$out = $this->handle( $q, $lang, $ctx );
		foreach ( $out['headers'] as $name => $value ) {
			header( $name . ': ' . $value );
		}
		wp_send_json( $out['body'], $out['status'] );
	}

	public function handle( $raw, $lang, $ctx = 'suggest' ) {
		$headers = array(
			'Cache-Control' => (string) apply_filters( 'search_desk_suggest_cache_control', 'no-store' ),
		);
		$check   = Request_Guard::validate( $raw );
		if ( ! $check['valid'] ) {
			return array(
				'status'  => $check['status'],
				'body'    => array( 'code' => $check['reason'] ),
				'headers' => $headers,
			);
		}
		if ( Request_Guard::is_rate_limited() ) {
			$headers['Retry-After'] = (string) Request_Guard::retry_after();
			return array(
				'status'  => 429,
				'body'    => array( 'code' => 'rate_limited' ),
				'headers' => $headers,
			);
		}
		$lang = is_string( $lang ) && '' !== $lang ? $lang : null;
		$q    = Query::from_input( $check['query'], 'suggest', null === $lang ? null : (string) $lang );
		if ( 'focus' === $ctx && Plugin::storefront_on() ) {
			$body     = self::empty_body( $check['query'] );
			$filtered = apply_filters( 'search_desk_suggest_payload', $body, $q, Result::of( array(), 'none' ) );
			return array(
				'status'  => 200,
				'body'    => is_array( $filtered ) ? $filtered : $body,
				'headers' => $headers,
			);
		}
		if ( Text::length( $check['query'] ) < (int) Settings::get( 'min_chars' ) || $q->is_empty() || ! Plugin::storefront_on() ) {
			return array(
				'status'  => 200,
				'body'    => self::empty_body( $check['query'] ),
				'headers' => $headers,
			);
		}

		$started = microtime( true );
		$limit   = min( self::MAX_ITEMS, max( 1, (int) Settings::get( 'max_results' ) ) );
		$result  = $this->searcher->search( $q, $limit );
		Languages::switch_to( $q->lang );
		try {
			$products = $this->products( $result->ids, $q );
			$terms    = Settings::get( 'suggest_terms' ) ? $this->terms( $result, $q ) : array();
		} finally {
			Languages::restore();
		}
		$body = array(
			'query'    => $check['query'],
			'products' => $products,
			'terms'    => $terms,
			'total'    => $this->searcher->search( $q )->total,
			'time_ms'  => (int) round( ( microtime( true ) - $started ) * 1000 ),
			'limited'  => $result->limited,
		);
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$body['engine'] = $result->engine;
		}
		$filtered = apply_filters( 'search_desk_suggest_payload', $body, $q, $result );
		return array(
			'status'  => 200,
			'body'    => is_array( $filtered ) ? $filtered : $body,
			'headers' => $headers,
		);
	}

	private function products( array $ids, Query $q ) {
		if ( empty( $ids ) ) {
			return array();
		}
		_prime_post_caches( $ids, true, true );
		$out = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$image_id = (int) $product->get_image_id();
			$image    = $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' ) : '';
			$item     = array(
				'id'         => (int) $id,
				'title'      => html_entity_decode( wp_strip_all_tags( $product->get_name() ), ENT_QUOTES, 'UTF-8' ),
				'url'        => esc_url_raw( (string) get_permalink( $id ), array( 'http', 'https' ) ),
				'image'      => esc_url_raw( $image ? $image : wc_placeholder_img_src( 'woocommerce_thumbnail' ), array( 'http', 'https' ) ),
				'price_html' => wp_kses_post( (string) $product->get_price_html() ),
			);
			$filtered = apply_filters( 'search_desk_suggest_product', $item, $product, $q );
			$out[]    = is_array( $filtered ) ? $filtered : $item;
		}
		return $out;
	}

	private function terms( Result $result, Query $q ) {
		$out = array();
		foreach ( array( 'product_cat', 'product_tag' ) as $taxonomy ) {
			if ( ! Settings::source( $taxonomy ) ) {
				continue;
			}
			$ids = isset( $result->terms[ $taxonomy ] ) ? $result->terms[ $taxonomy ] : array();
			if ( empty( $ids ) && 'native' === $result->engine ) {
				$ids = get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'name__like' => $q->text,
						'number'     => self::MAX_TERMS,
						'fields'     => 'ids',
						'hide_empty' => true,
					)
				);
			}
			$count = 0;
			foreach ( is_array( $ids ) ? $ids : array() as $id ) {
				$term = get_term( (int) $id, $taxonomy );
				if ( ! $term instanceof \WP_Term || $term->count < 1 ) {
					continue;
				}
				$link = get_term_link( $term );
				if ( is_wp_error( $link ) ) {
					continue;
				}
				$out[] = array(
					'id'       => (int) $term->term_id,
					'name'     => html_entity_decode( wp_strip_all_tags( $term->name ), ENT_QUOTES, 'UTF-8' ),
					'url'      => esc_url_raw( $link, array( 'http', 'https' ) ),
					'count'    => (int) $term->count,
					'taxonomy' => $taxonomy,
				);
				if ( ++$count >= self::MAX_TERMS ) {
					break;
				}
			}
		}
		return $out;
	}

	private static function empty_body( $query ) {
		return array(
			'query'    => $query,
			'products' => array(),
			'terms'    => array(),
			'total'    => 0,
			'time_ms'  => 0,
			'limited'  => false,
		);
	}
}
