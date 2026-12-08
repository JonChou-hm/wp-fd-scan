<?php
/**
 * REST API devenzi-showroom/v1 for the studio.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Rest {

	const NS = 'devenzi-showroom/v1';

	public static function register() {
		$can = array( __CLASS__, 'can_edit' );

		register_rest_route(
			self::NS,
			'/layouts/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get_layout' ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'save_layout' ),
					'permission_callback' => array( __CLASS__, 'can_edit_item' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/layouts',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'list_layouts' ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'create_layout' ),
					'permission_callback' => array( __CLASS__, 'can_edit_item' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'preview' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NS,
			'/products',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'list_products' ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'save_product' ),
					'permission_callback' => array( __CLASS__, 'can_edit_item' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/products/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'save_product' ),
					'permission_callback' => array( __CLASS__, 'can_edit_item' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => static function ( WP_REST_Request $req ) {
						return Devenzi_Showroom_Store::trash_product( $req['id'] ) ? array( 'trashed' => true ) : new WP_Error( 'devenzi_showroom_not_found', __( 'Product not found.', 'devenzi-product-boxes' ), array( 'status' => 404 ) );
					},
					'permission_callback' => array( __CLASS__, 'can_delete_item' ),
				),
			)
		);
		// Bulk import of pasted lists, at most 200 products per request.
		register_rest_route(
			self::NS,
			'/products/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'import_products' ),
				'permission_callback' => array( __CLASS__, 'can_publish' ),
			)
		);
		register_rest_route(
			self::NS,
			'/products/usage',
			array(
				'methods'             => 'GET',
				'callback'            => static function () {
					return (object) Devenzi_Showroom_Store::product_usage();
				},
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NS,
			'/products/trash',
			array(
				'methods'             => 'GET',
				'callback'            => array( 'Devenzi_Showroom_Store', 'trashed_products' ),
				'permission_callback' => array( __CLASS__, 'can_manage_library' ),
			)
		);
		register_rest_route(
			self::NS,
			'/products/bulk',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( WP_REST_Request $req ) {
					$action = (string) $req['action'];
					if ( ! in_array( $action, array( 'trash', 'restore', 'add', 'remove', 'category' ), true ) ) {
						return new WP_Error( 'devenzi_showroom_bulk', 'Unknown action.', array( 'status' => 400 ) );
					}
					return Devenzi_Showroom_Store::bulk( $action, (array) $req['ids'], (int) $req['layout'], (string) $req['value'] );
				},
				'permission_callback' => array( __CLASS__, 'can_manage_library' ),
			)
		);
		register_rest_route(
			self::NS,
			'/products/(?P<id>\d+)/restore',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( WP_REST_Request $req ) {
					$p = Devenzi_Showroom_Store::restore_product( $req['id'] );
					return $p ? $p : new WP_Error( 'devenzi_showroom_not_found', __( 'Product not found.', 'devenzi-product-boxes' ), array( 'status' => 404 ) );
				},
				'permission_callback' => array( __CLASS__, 'can_delete_item' ),
			)
		);
	}

	/**
	 * Mirrors post capabilities: edit_posts to use the library, publish_posts to create, per-item
	 * edit rights to change, and edit_others_posts for library-wide actions.
	 */
	public static function can_edit() {
		return current_user_can( 'edit_posts' );
	}

	public static function can_publish() {
		return current_user_can( 'publish_posts' );
	}

	public static function can_manage_library() {
		return current_user_can( 'edit_others_posts' );
	}

	/** Edit rights for an existing item, publish rights for a new one. */
	public static function can_edit_item( WP_REST_Request $req ) {
		$id = (int) $req['id'];
		return $id ? current_user_can( 'edit_post', $id ) : self::can_publish();
	}

	public static function can_delete_item( WP_REST_Request $req ) {
		return current_user_can( 'delete_post', (int) $req['id'] );
	}

	public static function get_layout( WP_REST_Request $req ) {
		$layout = Devenzi_Showroom_Store::get_layout( $req['id'] );
		return $layout ? $layout : new WP_Error( 'devenzi_showroom_not_found', __( 'Comparison not found.', 'devenzi-product-boxes' ), array( 'status' => 404 ) );
	}

	public static function list_layouts() {
		return array_map(
			static function ( $l ) {
				return array(
					'id'       => $l['id'],
					'name'     => $l['name'],
					'format'   => $l['format'],
					'finder'   => Devenzi_Showroom_Store::finder_live( $l ),
					'products' => Devenzi_Showroom_Store::shown_count( $l ),
				);
			},
			Devenzi_Showroom_Store::list_layouts()
		);
	}

	public static function create_layout( WP_REST_Request $req ) {
		$name = $req->get_param( 'name' );
		return Devenzi_Showroom_Store::create_layout( $name ? Devenzi_Showroom_Store::name_text( $name ) : __( 'New comparison', 'devenzi-product-boxes' ) );
	}

	public static function save_layout( WP_REST_Request $req ) {
		$cur = Devenzi_Showroom_Store::get_layout( $req['id'] );
		if ( ! $cur ) {
			return new WP_Error( 'devenzi_showroom_not_found', __( 'Comparison not found.', 'devenzi-product-boxes' ), array( 'status' => 404 ) );
		}
		// Changed elsewhere since the studio loaded it: return the current version to merge.
		$base = (float) $req->get_param( 'base' );
		if ( $base && $cur['modified'] > $base ) {
			return new WP_Error( 'devenzi_showroom_conflict', __( 'This comparison was changed elsewhere.', 'devenzi-product-boxes' ), array( 'status' => 409, 'layout' => $cur ) );
		}
		return Devenzi_Showroom_Store::save_layout( $req->get_json_params(), (int) $req['id'] );
	}

	public static function preview( WP_REST_Request $req ) {
		$layout = Devenzi_Showroom_Store::sanitize_layout( $req->get_json_params() );
		return array( 'html' => Devenzi_Showroom_Render::layout( $layout, true ) );
	}

	/**
	 * Creates pasted products. The client names the run ("batch") and every row ("key"): a retry after a
	 * timeout or a failed row reuses what the first try created instead of creating it twice.
	 * Returns [ 'products' => created or reused, 'failed' => keys of rows that could not be saved ].
	 */
	public static function import_products( WP_REST_Request $req ) {
		$items = $req['items'];
		if ( ! is_array( $items ) || ! $items || count( $items ) > 200 ) {
			return new WP_Error( 'devenzi_showroom_import', __( 'Between 1 and 200 products at a time.', 'devenzi-product-boxes' ), array( 'status' => 400 ) );
		}
		$batch = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $req['batch'] ) );
		$memo  = $batch ? 'devenzi_showroom_import_' . get_current_user_id() . '_' . substr( $batch, 0, 32 ) : '';
		$done  = $memo ? get_transient( $memo ) : false;
		$done  = is_array( $done ) ? $done : array();
		$out   = array(
			'products' => array(),
			'failed'   => array(),
		);
		foreach ( array_values( $items ) as $i => $item ) {
			$key = is_array( $item ) && isset( $item['key'] ) ? (string) $item['key'] : (string) $i;
			$p   = isset( $done[ $key ] ) ? Devenzi_Showroom_Store::get_product( $done[ $key ] ) : null;
			if ( ! $p && is_array( $item ) ) {
				unset( $item['key'] );
				$p = Devenzi_Showroom_Store::save_product( $item );
				if ( $p && ! is_wp_error( $p ) && $memo ) {
					$done[ $key ] = (int) $p['id'];
					set_transient( $memo, $done, DAY_IN_SECONDS ); // after each row: a timeout keeps what was made
				}
			}
			if ( $p && ! is_wp_error( $p ) ) {
				$out['products'][] = $p;
			} else {
				$out['failed'][] = $key;
			}
		}
		return $out;
	}

	public static function list_products() {
		return Devenzi_Showroom_Store::get_products();
	}

	public static function save_product( WP_REST_Request $req ) {
		$id  = isset( $req['id'] ) ? (int) $req['id'] : 0;
		$cur = $id ? Devenzi_Showroom_Store::get_product( $id ) : null;
		if ( $id && ! $cur ) {
			return new WP_Error( 'devenzi_showroom_not_found', __( 'Product not found.', 'devenzi-product-boxes' ), array( 'status' => 404 ) );
		}
		$data = $req->get_json_params();
		// "patch": only the changed fields, laid over the current version, so an older copy in another
		// tab never turns back what was saved there meanwhile.
		if ( $cur && $req->get_param( 'patch' ) ) {
			$data = array_merge( $cur, is_array( $data ) ? $data : array() );
		}
		return Devenzi_Showroom_Store::save_product( $data, $id );
	}
}
