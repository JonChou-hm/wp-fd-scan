<?php
/**
 * REST API endpoints for Batimo MCP integration.
 *
 * @package Batimo_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Batimo_Rest
 */
class Batimo_Rest {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes() {
		// Public health-check — always registered, no auth required.
		register_rest_route(
			'batimo/v1',
			'/ping',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'ping' ),
				'permission_callback' => '__return_true',
			)
		);

		// Only register API routes when the site is connected.
		if ( ! Batimo_Connection::is_connected() ) {
			return;
		}

		register_rest_route(
			'batimo/v1',
			'/mcp',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_mcp' ),
				'permission_callback' => array( 'Batimo_Auth', 'permission_check' ),
			)
		);

		// HTTP REST endpoints — one per tool, same Bearer token as MCP.
		register_rest_route(
			'batimo/v1',
			'/tools',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'http_tools_list' ),
				'permission_callback' => array( 'Batimo_Auth', 'permission_check' ),
			)
		);

		register_rest_route(
			'batimo/v1',
			'/posts',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_posts' ),
				'permission_callback' => array( 'Batimo_Auth', 'permission_check' ),
			)
		);

		register_rest_route(
			'batimo/v1',
			'/posts/(?P<id>\\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'http_get_post' ),
				'permission_callback' => array( 'Batimo_Auth', 'permission_check' ),
			)
		);

		register_rest_route(
			'batimo/v1',
			'/pages/(?P<id>\\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'http_get_page' ),
				'permission_callback' => array( 'Batimo_Auth', 'permission_check' ),
			)
		);

		register_rest_route(
			'batimo/v1',
			'/site-info',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_site_info' ),
				'permission_callback' => array( 'Batimo_Auth', 'permission_check' ),
			)
		);

		register_rest_route(
			'batimo/v1',
			'/products',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_products' ),
				'permission_callback' => array( 'Batimo_Auth', 'permission_check' ),
			)
		);

		register_rest_route(
			'batimo/v1',
			'/products/(?P<id>\\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'http_get_product' ),
				'permission_callback' => array( 'Batimo_Auth', 'permission_check' ),
			)
		);

		register_rest_route(
			'batimo/v1',
			'/checkout-info',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_checkout_info' ),
				'permission_callback' => array( 'Batimo_Auth', 'permission_check' ),
			)
		);

		register_rest_route(
			'batimo/v1',
			'/checkout-link',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'http_get_checkout_link' ),
				'permission_callback' => array( 'Batimo_Auth', 'permission_check' ),
			)
		);

		register_rest_route(
			'batimo/v1',
			'/orders',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_order' ),
				'permission_callback' => array( 'Batimo_Auth', 'permission_check' ),
			)
		);
	}

	/**
	 * GET /ping — Public health check. No auth required.
	 *
	 * @return WP_REST_Response
	 */
	public function ping() {
		Batimo_Logger::debug( 'REST', 'GET /ping' );

		return new WP_REST_Response(
			array(
				'status'      => 'ok',
				'plugin'      => 'batimo-ai',
				'version'     => BATIMO_CONNECTOR_VERSION,
				'connected'   => Batimo_Connection::is_connected(),
				'mcp_enabled' => Batimo_Connection::is_connected(),
				'woocommerce' => class_exists( 'WooCommerce' ),
			),
			200
		);
	}

	/**
	 * GET /posts — Return WordPress posts.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response
	 */
	public function get_posts( WP_REST_Request $request ) {
		Batimo_Logger::info( 'REST', 'GET /posts', array(
			'page'      => $request->get_param( 'page' ),
			'per_page'  => $request->get_param( 'per_page' ),
			'search'    => $request->get_param( 'search' ),
			'post_type' => $request->get_param( 'post_type' ),
		) );

		$page      = $request->get_param( 'page' );
		$per_page  = $request->get_param( 'per_page' );
		$search    = $request->get_param( 'search' );
		$post_type = $request->get_param( 'post_type' );

		// Only allow public post types.
		$public_types = get_post_types( array( 'public' => true ) );
		if ( ! isset( $public_types[ $post_type ] ) ) {
			$post_type = 'post';
		}

		$args = array(
			'post_type'      => $post_type,
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'paged'          => $page,
		);

		if ( ! empty( $search ) ) {
			$args['s'] = $search;
		}

		$query = new WP_Query( $args );
		$posts = array();

		foreach ( $query->posts as $post ) {
			$posts[] = array(
				'id'         => $post->ID,
				'title'      => get_the_title( $post ),
				'slug'       => $post->post_name,
				'excerpt'    => wp_strip_all_tags( get_the_excerpt( $post ) ),
				'content'    => wp_strip_all_tags( $post->post_content ),
				'author'     => get_the_author_meta( 'display_name', $post->post_author ),
				'date'       => get_the_date( 'c', $post ),
				'modified'   => get_the_modified_date( 'c', $post ),
				'permalink'  => get_permalink( $post ),
				'thumbnail'  => get_the_post_thumbnail_url( $post, 'full' ) ?: null,
				'categories' => wp_list_pluck( get_the_category( $post->ID ), 'name' ),
				'tags'       => wp_list_pluck( get_the_tags( $post->ID ) ?: array(), 'name' ),
			);
		}

		return new WP_REST_Response(
			array(
				'posts' => $posts,
				'total' => (int) $query->found_posts,
				'pages' => (int) $query->max_num_pages,
				'page'  => (int) $page,
			),
			200
		);
	}

	/**
	 * Get a single WordPress post by ID.
	 *
	 * @param int $post_id The post ID.
	 * @return WP_REST_Response|WP_Error
	 */
	private function get_post( $post_id ) {
		Batimo_Logger::info( 'REST', 'get_post', array( 'post_id' => $post_id ) );

		$post = get_post( $post_id );

		if ( ! $post || 'publish' !== $post->post_status ) {
			return new WP_Error( 'batimo_not_found', 'Post not found.', array( 'status' => 404 ) );
		}

		// Only allow public post types.
		$public_types = get_post_types( array( 'public' => true ) );
		if ( ! isset( $public_types[ $post->post_type ] ) ) {
			return new WP_Error( 'batimo_not_found', 'Post not found.', array( 'status' => 404 ) );
		}

		return new WP_REST_Response(
			array(
				'id'         => $post->ID,
				'title'      => get_the_title( $post ),
				'slug'       => $post->post_name,
				'post_type'  => $post->post_type,
				'excerpt'    => wp_strip_all_tags( get_the_excerpt( $post ) ),
				'content'    => wp_strip_all_tags( $post->post_content ),
				'author'     => get_the_author_meta( 'display_name', $post->post_author ),
				'date'       => get_the_date( 'c', $post ),
				'modified'   => get_the_modified_date( 'c', $post ),
				'permalink'  => get_permalink( $post ),
				'thumbnail'  => get_the_post_thumbnail_url( $post, 'full' ) ?: null,
				'categories' => wp_list_pluck( get_the_category( $post->ID ) ?: array(), 'name' ),
				'tags'       => wp_list_pluck( get_the_tags( $post->ID ) ?: array(), 'name' ),
			),
			200
		);
	}

	/**
	 * Get a single WordPress page by ID.
	 *
	 * @param int $page_id The page ID.
	 * @return WP_REST_Response|WP_Error
	 */
	private function get_page( $page_id ) {
		Batimo_Logger::info( 'REST', 'get_page', array( 'page_id' => $page_id ) );

		$post = get_post( $page_id );

		if ( ! $post || 'publish' !== $post->post_status || 'page' !== $post->post_type ) {
			return new WP_Error( 'batimo_not_found', 'Page not found.', array( 'status' => 404 ) );
		}

		return new WP_REST_Response(
			array(
				'id'        => $post->ID,
				'title'     => get_the_title( $post ),
				'slug'      => $post->post_name,
				'excerpt'   => wp_strip_all_tags( get_the_excerpt( $post ) ),
				'content'   => wp_strip_all_tags( $post->post_content ),
				'author'    => get_the_author_meta( 'display_name', $post->post_author ),
				'date'      => get_the_date( 'c', $post ),
				'modified'  => get_the_modified_date( 'c', $post ),
				'permalink' => get_permalink( $post ),
				'thumbnail' => get_the_post_thumbnail_url( $post, 'full' ) ?: null,
				'parent'    => $post->post_parent ? $post->post_parent : null,
				'template'  => get_page_template_slug( $post ) ?: 'default',
			),
			200
		);
	}

	/**
	 * GET /site-info — Return basic WordPress site information.
	 *
	 * @return WP_REST_Response
	 */
	public function get_site_info() {
		Batimo_Logger::info( 'REST', 'GET /site-info' );

		$post_counts = wp_count_posts();

		return new WP_REST_Response(
			array(
				'name'            => get_bloginfo( 'name' ),
				'description'     => get_bloginfo( 'description' ),
				'url'             => home_url(),
				'admin_email'     => get_bloginfo( 'admin_email' ),
				'language'        => get_bloginfo( 'language' ),
				'wordpress'       => get_bloginfo( 'version' ),
				'timezone'        => wp_timezone_string(),
				'active_theme'    => get_stylesheet(),
				'posts_published' => (int) $post_counts->publish,
				'pages_published' => (int) wp_count_posts( 'page' )->publish,
				'woocommerce'     => class_exists( 'WooCommerce' ),
			),
			200
		);
	}

	/**
	 * GET /products — Return WooCommerce products.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_products( WP_REST_Request $request ) {
		Batimo_Logger::info( 'REST', 'GET /products', array(
			'page'     => $request->get_param( 'page' ),
			'per_page' => $request->get_param( 'per_page' ),
			'search'   => $request->get_param( 'search' ),
		) );

		if ( ! class_exists( 'WooCommerce' ) ) {
			Batimo_Logger::error( 'REST', 'GET /products — WooCommerce not active' );
			return new WP_Error(
				'batimo_woo_missing',
				__( 'WooCommerce is not active.', 'batimo-ai' ),
				array( 'status' => 400 )
			);
		}

		$page     = $request->get_param( 'page' );
		$per_page = $request->get_param( 'per_page' );
		$search   = $request->get_param( 'search' );

		$args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'paged'          => $page,
		);

		if ( ! empty( $search ) ) {
			$args['s'] = $search;
		}

		$query    = new WP_Query( $args );
		$products = array();

		foreach ( $query->posts as $post ) {
			$product = wc_get_product( $post->ID );
			if ( ! $product ) {
				continue;
			}

			$products[] = array(
				'id'          => $product->get_id(),
				'name'        => $product->get_name(),
				'slug'        => $product->get_slug(),
				'type'        => $product->get_type(),
				'status'      => $product->get_status(),
				'price'       => $product->get_price(),
				'regular_price' => $product->get_regular_price(),
				'sale_price'  => $product->get_sale_price(),
				'sku'         => $product->get_sku(),
				'stock_status' => $product->get_stock_status(),
				'stock_quantity' => $product->get_stock_quantity(),
				'description' => wp_strip_all_tags( $product->get_short_description() ),
				'permalink'   => get_permalink( $product->get_id() ),
				'image'       => wp_get_attachment_url( $product->get_image_id() ),
				'categories'  => wp_list_pluck( $product->get_category_ids() ? get_terms(
					array(
						'taxonomy'   => 'product_cat',
						'include'    => $product->get_category_ids(),
						'hide_empty' => false,
					)
				) : array(), 'name' ),
			);
		}

		return new WP_REST_Response(
			array(
				'products' => $products,
				'total'    => (int) $query->found_posts,
				'pages'    => (int) $query->max_num_pages,
				'page'     => (int) $page,
			),
			200
		);
	}

	/**
	 * Get a single WooCommerce product by ID.
	 *
	 * @param int $product_id The product ID.
	 * @return WP_REST_Response|WP_Error
	 */
	private function get_product( $product_id ) {
		Batimo_Logger::info( 'REST', 'get_product', array( 'product_id' => $product_id ) );

		if ( ! class_exists( 'WooCommerce' ) ) {
			return new WP_Error( 'batimo_woo_missing', 'WooCommerce is not active.', array( 'status' => 400 ) );
		}

		$product = wc_get_product( $product_id );

		if ( ! $product || 'publish' !== $product->get_status() ) {
			return new WP_Error( 'batimo_not_found', 'Product not found.', array( 'status' => 404 ) );
		}

		// Get all gallery image URLs.
		$gallery_ids  = $product->get_gallery_image_ids();
		$gallery_urls = array();
		foreach ( $gallery_ids as $img_id ) {
			$url = wp_get_attachment_url( $img_id );
			if ( $url ) {
				$gallery_urls[] = $url;
			}
		}

		// Get product attributes.
		$attributes = array();
		foreach ( $product->get_attributes() as $attr_key => $attr ) {
			if ( is_object( $attr ) && method_exists( $attr, 'get_options' ) ) {
				$attr_name = $attr->get_name();
				if ( $attr->is_taxonomy() ) {
					$values = wc_get_product_terms( $product->get_id(), $attr_name, array( 'fields' => 'names' ) );
				} else {
					$values = $attr->get_options();
				}
				$attributes[ $attr_name ] = $values;
			}
		}

		$data = array(
			'id'             => $product->get_id(),
			'name'           => $product->get_name(),
			'slug'           => $product->get_slug(),
			'type'           => $product->get_type(),
			'status'         => $product->get_status(),
			'price'          => $product->get_price(),
			'regular_price'  => $product->get_regular_price(),
			'sale_price'     => $product->get_sale_price(),
			'sku'            => $product->get_sku(),
			'stock_status'   => $product->get_stock_status(),
			'stock_quantity' => $product->get_stock_quantity(),
			'description'    => wp_strip_all_tags( $product->get_description() ),
			'short_description' => wp_strip_all_tags( $product->get_short_description() ),
			'permalink'      => get_permalink( $product->get_id() ),
			'image'          => wp_get_attachment_url( $product->get_image_id() ),
			'gallery'        => $gallery_urls,
			'categories'     => wp_list_pluck( $product->get_category_ids() ? get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'include'    => $product->get_category_ids(),
					'hide_empty' => false,
				)
			) : array(), 'name' ),
			'tags'           => wp_list_pluck( $product->get_tag_ids() ? get_terms(
				array(
					'taxonomy'   => 'product_tag',
					'include'    => $product->get_tag_ids(),
					'hide_empty' => false,
				)
			) : array(), 'name' ),
			'weight'         => $product->get_weight(),
			'dimensions'     => array(
				'length' => $product->get_length(),
				'width'  => $product->get_width(),
				'height' => $product->get_height(),
			),
			'attributes'     => $attributes,
			'on_sale'        => $product->is_on_sale(),
			'purchasable'    => $product->is_purchasable(),
		);

		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Build tool definitions array. Reused by GET /tools and MCP tools/list.
	 *
	 * @return array
	 */
	private function get_tool_definitions() {
		$tools = array();

		// ── get_posts ──
		$tools[] = array(
			'name'        => 'get_posts',
			'description' => 'Search and list WordPress posts. Supports pagination, search, and filtering by post type (post, page, or any public custom post type).',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'page'      => array(
						'type'        => 'integer',
						'description' => 'Page number for pagination.',
						'default'     => 1,
						'minimum'     => 1,
					),
					'per_page'  => array(
						'type'        => 'integer',
						'description' => 'Number of posts per page (max 100).',
						'default'     => 20,
						'minimum'     => 1,
						'maximum'     => 100,
					),
					'search'    => array(
						'type'        => 'string',
						'description' => 'Search keyword to filter posts by title or content.',
						'default'     => '',
					),
					'post_type' => array(
						'type'        => 'string',
						'description' => 'WordPress post type to query. Must be a public post type (e.g. post, page).',
						'default'     => 'post',
					),
				),
				'required'   => array(),
			),
		);

		// ── get_post ──
		$tools[] = array(
			'name'        => 'get_post',
			'description' => 'Get a single WordPress post by ID. Returns full content, metadata, categories, tags, and permalink.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'post_id' => array(
						'type'        => 'integer',
						'description' => 'The WordPress post ID.',
					),
				),
				'required'   => array( 'post_id' ),
			),
		);

		// ── get_page ──
		$tools[] = array(
			'name'        => 'get_page',
			'description' => 'Get a single WordPress page by ID. Returns full content, metadata, parent page, and template info.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => array(
					'page_id' => array(
						'type'        => 'integer',
						'description' => 'The WordPress page ID.',
					),
				),
				'required'   => array( 'page_id' ),
			),
		);

		// ── get_site_info ──
		$tools[] = array(
			'name'        => 'get_site_info',
			'description' => 'Get WordPress site metadata including name, description, URL, language, timezone, active theme, post/page counts, and WooCommerce availability.',
			'inputSchema' => array(
				'type'       => 'object',
				'properties' => (object) array(),
				'required'   => array(),
			),
		);

		// ── get_products (WooCommerce) ──
		if ( class_exists( 'WooCommerce' ) ) {
			$tools[] = array(
				'name'        => 'get_products',
				'description' => 'Search and list WooCommerce products. Returns product details including name, price, stock status, SKU, image, and categories.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'page'     => array(
							'type'        => 'integer',
							'description' => 'Page number for pagination.',
							'default'     => 1,
							'minimum'     => 1,
						),
						'per_page' => array(
							'type'        => 'integer',
							'description' => 'Number of products per page (max 100).',
							'default'     => 20,
							'minimum'     => 1,
							'maximum'     => 100,
						),
						'search'   => array(
							'type'        => 'string',
							'description' => 'Search keyword to filter products by name or description.',
							'default'     => '',
						),
					),
					'required'   => array(),
				),
			);

			// ── get_product ──
			$tools[] = array(
				'name'        => 'get_product',
				'description' => 'Get a single WooCommerce product by ID. Returns full details including description, gallery images, attributes, dimensions, weight, tags, and sale status.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'product_id' => array(
							'type'        => 'integer',
							'description' => 'The WooCommerce product ID.',
						),
					),
					'required'   => array( 'product_id' ),
				),
			);

			// ── get_checkout_info ──
			$tools[] = array(
				'name'        => 'get_checkout_info',
				'description' => 'Get WooCommerce store checkout configuration: available payment methods, enabled shipping methods, currency, checkout page URL, cart page URL, and the full list of checkout fields with their required/optional status. Use this to know which payment_method IDs are valid for create_order and which billing/shipping fields are required by the store.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => (object) array(),
					'required'   => array(),
				),
			);

			// ── get_checkout_link (WooCommerce) ──
			$tools[] = array(
				'name'        => 'get_checkout_link',
				'description' => 'Generate a checkout URL pre-loaded with specific products and optional coupon codes. When the customer clicks this link, items are added to their browser cart and they are redirected to the checkout page. No session needed on the API side. The link expires after 24 hours.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'items' => array(
							'type'        => 'array',
							'description' => 'Array of products to add to the cart.',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'product_id' => array(
										'type'        => 'integer',
										'description' => 'WooCommerce product ID.',
									),
									'quantity'   => array(
										'type'        => 'integer',
										'description' => 'Quantity (default 1).',
										'default'     => 1,
									),
								),
								'required'   => array( 'product_id' ),
							),
						),
						'coupon_codes' => array(
							'type'        => 'array',
							'description' => 'Optional coupon codes to apply when the customer reaches checkout.',
							'items'       => array( 'type' => 'string' ),
						),
					),
					'required' => array( 'items' ),
				),
			);

			// ── create_order (WooCommerce) ──
			// Build the billing/shipping schema dynamically from WooCommerce checkout config.
			$billing_props   = array();
			$shipping_props  = array();
			$billing_required  = array();
			$shipping_required = array();

			if ( function_exists( 'WC' ) && WC()->checkout() ) {
				$all_fields = WC()->checkout()->get_checkout_fields();

				foreach ( array( 'billing', 'shipping' ) as $group ) {
					if ( empty( $all_fields[ $group ] ) ) {
						continue;
					}
					foreach ( $all_fields[ $group ] as $field_key => $field_config ) {
						$short_key = preg_replace( '/^' . preg_quote( $group, '/' ) . '_/', '', $field_key );
						$label     = ! empty( $field_config['label'] ) ? wp_strip_all_tags( $field_config['label'] ) : $short_key;
						$prop      = array(
							'type'        => 'string',
							'description' => $label,
						);
						if ( 'billing' === $group ) {
							$billing_props[ $short_key ] = $prop;
							if ( ! empty( $field_config['required'] ) ) {
								$billing_required[] = $short_key;
							}
						} else {
							$shipping_props[ $short_key ] = $prop;
							if ( ! empty( $field_config['required'] ) ) {
								$shipping_required[] = $short_key;
							}
						}
					}
				}
			}

			// Fallback if checkout fields couldn't be read.
			if ( empty( $billing_props ) ) {
				$billing_props = array(
					'first_name' => array( 'type' => 'string', 'description' => 'First name' ),
					'last_name'  => array( 'type' => 'string', 'description' => 'Last name' ),
					'email'      => array( 'type' => 'string', 'description' => 'Email address' ),
					'phone'      => array( 'type' => 'string', 'description' => 'Phone number' ),
					'address_1'  => array( 'type' => 'string', 'description' => 'Address line 1' ),
					'address_2'  => array( 'type' => 'string', 'description' => 'Address line 2' ),
					'city'       => array( 'type' => 'string', 'description' => 'City' ),
					'state'      => array( 'type' => 'string', 'description' => 'State / Province' ),
					'postcode'   => array( 'type' => 'string', 'description' => 'Postal code' ),
					'country'    => array( 'type' => 'string', 'description' => 'Country code (e.g. US, IR)' ),
				);
				$billing_required = array( 'first_name', 'last_name', 'email', 'phone' );
			}
			if ( empty( $shipping_props ) ) {
				$shipping_props = array(
					'first_name' => array( 'type' => 'string', 'description' => 'First name' ),
					'last_name'  => array( 'type' => 'string', 'description' => 'Last name' ),
					'address_1'  => array( 'type' => 'string', 'description' => 'Address line 1' ),
					'address_2'  => array( 'type' => 'string', 'description' => 'Address line 2' ),
					'city'       => array( 'type' => 'string', 'description' => 'City' ),
					'state'      => array( 'type' => 'string', 'description' => 'State / Province' ),
					'postcode'   => array( 'type' => 'string', 'description' => 'Postal code' ),
					'country'    => array( 'type' => 'string', 'description' => 'Country code (e.g. US, IR)' ),
				);
				$shipping_required = array();
			}

			$tools[] = array(
				'name'        => 'create_order',
				'description' => 'Create a new WooCommerce order. Billing/shipping required fields are determined by the store\'s checkout configuration. Shipping fields are only enforced for physical products.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'line_items'     => array(
							'type'        => 'array',
							'description' => 'Products to add to the order. At least one item with a valid product_id is required.',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'product_id' => array(
										'type'        => 'integer',
										'description' => 'WooCommerce product ID.',
									),
									'quantity'   => array(
										'type'        => 'integer',
										'description' => 'Quantity to order (default 1).',
										'default'     => 1,
										'minimum'     => 1,
									),
								),
								'required'   => array( 'product_id' ),
							),
							'minItems'    => 1,
						),
						'billing'        => array(
							'type'        => 'object',
							'description' => 'Billing details. Required fields are determined by the store\'s checkout configuration.',
							'properties'  => $billing_props,
							'required'    => $billing_required,
						),
						'shipping'       => array(
							'type'        => 'object',
							'description' => 'Shipping details. Only required when the order contains physical products. Required fields are determined by the store\'s checkout configuration.',
							'properties'  => $shipping_props,
							'required'    => $shipping_required,
						),
						'payment_method' => array(
							'type'        => 'string',
							'description' => 'Payment method ID (e.g. cod, bacs, cheque). Use get_checkout_info to see available methods.',
						),
						'coupon_codes'   => array(
							'type'        => 'array',
							'description' => 'Optional array of coupon/discount codes to apply to the order.',
							'items'       => array( 'type' => 'string' ),
						),
						'customer_note'  => array(
							'type'        => 'string',
							'description' => 'Optional note from the customer.',
						),
					),
					'required'   => array( 'line_items' ),
				),
			);
		}

		// Filter out disabled tools.
		$disabled = get_option( 'batimo_disabled_tools', array() );
		if ( ! empty( $disabled ) && is_array( $disabled ) ) {
			$tools = array_values( array_filter( $tools, function( $tool ) use ( $disabled ) {
				return ! in_array( $tool['name'], $disabled, true );
			} ) );
		}

		return $tools;
	}

	/**
	 * POST /orders — Create a WooCommerce order.
	 *
	 * Required/optional fields are read dynamically from WooCommerce checkout
	 * settings — any custom fields added by themes or plugins are respected.
	 *
	 * Always required:
	 *   - line_items (array, at least one with a valid product_id)
	 *
	 * Billing and shipping required fields come from WC()->checkout()->get_checkout_fields().
	 * Shipping fields are only enforced when the order contains physical (shippable) products.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_order( WP_REST_Request $request ) {
		Batimo_Logger::info( 'REST', 'POST /orders' );

		if ( ! class_exists( 'WooCommerce' ) ) {
			Batimo_Logger::error( 'REST', 'POST /orders — WooCommerce not active' );
			return new WP_Error(
				'batimo_woo_missing',
				__( 'WooCommerce is not active.', 'batimo-ai' ),
				array( 'status' => 400 )
			);
		}

		$params = $request->get_json_params();

		if ( empty( $params ) || ! is_array( $params ) ) {
			Batimo_Logger::error( 'REST', 'POST /orders — invalid or empty request body' );
			return new WP_Error(
				'batimo_invalid_body',
				__( 'Invalid request body. Send a JSON object.', 'batimo-ai' ),
				array( 'status' => 400 )
			);
		}

		Batimo_Logger::debug( 'REST', 'POST /orders — received params', array_keys( $params ) );

		// ── Read WooCommerce checkout field requirements dynamically ──

		$checkout_fields = array();
		$required_fields = array();

		if ( function_exists( 'WC' ) && WC()->checkout() ) {
			$all_fields = WC()->checkout()->get_checkout_fields();
			Batimo_Logger::debug( 'REST', 'WooCommerce checkout field groups', array_keys( $all_fields ) );

			foreach ( $all_fields as $group => $fields ) {
				if ( ! in_array( $group, array( 'billing', 'shipping' ), true ) ) {
					continue;
				}
				foreach ( $fields as $field_key => $field_config ) {
					// field_key example: "billing_first_name" → short_key: "first_name".
					$short_key   = preg_replace( '/^' . preg_quote( $group, '/' ) . '_/', '', $field_key );
					$is_required = ! empty( $field_config['required'] );
					$label       = ! empty( $field_config['label'] ) ? wp_strip_all_tags( $field_config['label'] ) : $short_key;

					$checkout_fields[ $group ][ $short_key ] = array(
						'required' => $is_required,
						'label'    => $label,
					);

					if ( $is_required ) {
						$required_fields[ $group ][ $short_key ] = $label;
					}
				}
			}
		}

		Batimo_Logger::debug( 'REST', 'Required checkout fields detected', $required_fields );

		// ── Validate ──

		$errors = array();

		// 1. line_items — at least one required.
		if ( empty( $params['line_items'] ) || ! is_array( $params['line_items'] ) ) {
			$errors[] = 'line_items is required and must be a non-empty array.';
		} else {
			$has_valid_item = false;
			foreach ( $params['line_items'] as $i => $item ) {
				$pid = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
				if ( 0 === $pid ) {
					$errors[] = sprintf( 'line_items[%d].product_id is required and must be a positive integer.', $i );
					continue;
				}
				$product = wc_get_product( $pid );
				if ( ! $product ) {
					$errors[] = sprintf( 'line_items[%d].product_id %d does not exist.', $i, $pid );
					continue;
				}
				$has_valid_item = true;
			}
			if ( ! $has_valid_item && empty( $errors ) ) {
				$errors[] = 'line_items must contain at least one valid product.';
			}
		}

		// 2. Validate required billing fields (from WooCommerce config).
		if ( ! empty( $required_fields['billing'] ) ) {
			if ( empty( $params['billing'] ) || ! is_array( $params['billing'] ) ) {
				$errors[] = sprintf(
					'billing is required (must include: %s).',
					implode( ', ', array_keys( $required_fields['billing'] ) )
				);
			} else {
				foreach ( $required_fields['billing'] as $field => $label ) {
					if ( empty( $params['billing'][ $field ] ) ) {
						$errors[] = sprintf( 'billing.%s (%s) is required.', $field, $label );
					}
				}
				if ( ! empty( $params['billing']['email'] ) && ! is_email( $params['billing']['email'] ) ) {
					$errors[] = 'billing.email is not a valid email address.';
				}
			}
		}

		// 3. Validate required shipping fields — only for physical products.
		if ( ! empty( $required_fields['shipping'] ) ) {
			$needs_shipping = false;
			if ( ! empty( $params['line_items'] ) && is_array( $params['line_items'] ) ) {
				foreach ( $params['line_items'] as $item ) {
					$pid     = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
					$product = $pid ? wc_get_product( $pid ) : null;
					if ( $product && $product->needs_shipping() ) {
						$needs_shipping = true;
						break;
					}
				}
			}

			if ( $needs_shipping ) {
				if ( empty( $params['shipping'] ) || ! is_array( $params['shipping'] ) ) {
					$errors[] = sprintf(
						'shipping is required for physical products (must include: %s).',
						implode( ', ', array_keys( $required_fields['shipping'] ) )
					);
				} else {
					foreach ( $required_fields['shipping'] as $field => $label ) {
						if ( empty( $params['shipping'][ $field ] ) ) {
							$errors[] = sprintf( 'shipping.%s (%s) is required.', $field, $label );
						}
					}
				}
			}
		}

		if ( ! empty( $errors ) ) {
			Batimo_Logger::error( 'REST', 'POST /orders — validation failed', $errors );
			return new WP_Error(
				'batimo_validation_error',
				implode( ' ', $errors ),
				array(
					'status'          => 400,
					'errors'          => $errors,
					'required_fields' => $required_fields,
				)
			);
		}

		// ── Create the order ──

		$order = wc_create_order();

		if ( is_wp_error( $order ) ) {
			Batimo_Logger::error( 'REST', 'POST /orders — wc_create_order() failed', array( 'error' => $order->get_error_message() ) );
			return $order;
		}

		Batimo_Logger::debug( 'REST', 'Order object created', array( 'order_id' => $order->get_id() ) );

		// Add line items.
		foreach ( $params['line_items'] as $item ) {
			$product_id = absint( $item['product_id'] );
			$quantity   = isset( $item['quantity'] ) ? absint( $item['quantity'] ) : 1;
			if ( $quantity < 1 ) {
				$quantity = 1;
			}

			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}

			$result = $order->add_product( $product, $quantity );
			if ( is_wp_error( $result ) ) {
				Batimo_Logger::error( 'REST', 'Failed to add product to order', array(
					'product_id' => $product_id,
					'error'      => $result->get_error_message(),
				) );
			} else {
				Batimo_Logger::debug( 'REST', 'Product added to order', array(
					'product_id' => $product_id,
					'quantity'   => $quantity,
				) );
			}
		}

		// Set billing fields (standard + custom).
		if ( ! empty( $params['billing'] ) && is_array( $params['billing'] ) ) {
			$billing_keys = ! empty( $checkout_fields['billing'] )
				? array_keys( $checkout_fields['billing'] )
				: array( 'first_name', 'last_name', 'email', 'phone', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' );

			foreach ( $billing_keys as $field ) {
				if ( isset( $params['billing'][ $field ] ) ) {
					$setter = "set_billing_{$field}";
					if ( method_exists( $order, $setter ) ) {
						$order->$setter( sanitize_text_field( $params['billing'][ $field ] ) );
					} else {
						// Custom checkout field — save as order meta.
						$order->update_meta_data( '_billing_' . $field, sanitize_text_field( $params['billing'][ $field ] ) );
					}
				}
			}
		}

		// Set shipping fields (standard + custom).
		if ( ! empty( $params['shipping'] ) && is_array( $params['shipping'] ) ) {
			$shipping_keys = ! empty( $checkout_fields['shipping'] )
				? array_keys( $checkout_fields['shipping'] )
				: array( 'first_name', 'last_name', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' );

			foreach ( $shipping_keys as $field ) {
				if ( isset( $params['shipping'][ $field ] ) ) {
					$setter = "set_shipping_{$field}";
					if ( method_exists( $order, $setter ) ) {
						$order->$setter( sanitize_text_field( $params['shipping'][ $field ] ) );
					} else {
						$order->update_meta_data( '_shipping_' . $field, sanitize_text_field( $params['shipping'][ $field ] ) );
					}
				}
			}
		}

		// Payment method (optional).
		if ( ! empty( $params['payment_method'] ) ) {
			$order->set_payment_method( sanitize_text_field( $params['payment_method'] ) );
		}

		// Customer note (optional).
		if ( ! empty( $params['customer_note'] ) ) {
			$order->set_customer_note( sanitize_textarea_field( $params['customer_note'] ) );
		}

		// Apply coupon codes (optional).
		if ( ! empty( $params['coupon_codes'] ) && is_array( $params['coupon_codes'] ) ) {
			foreach ( $params['coupon_codes'] as $code ) {
				$code = sanitize_text_field( $code );
				if ( empty( $code ) ) {
					continue;
				}
				$coupon = new WC_Coupon( $code );
				if ( $coupon->get_id() ) {
					$coupon_result = $order->apply_coupon( $code );
					if ( is_wp_error( $coupon_result ) ) {
						Batimo_Logger::error( 'REST', 'Failed to apply coupon', array( 'coupon' => $code, 'error' => $coupon_result->get_error_message() ) );
					} else {
						Batimo_Logger::debug( 'REST', 'Coupon applied to order', array( 'coupon' => $code ) );
					}
				} else {
					Batimo_Logger::error( 'REST', 'Invalid coupon code', array( 'coupon' => $code ) );
				}
			}
		}

		$order->calculate_totals();
		$order->save();

		Batimo_Logger::info( 'REST', 'Order created', array( 'order_id' => $order->get_id() ) );

		// Build line items summary for response.
		$order_items = array();
		foreach ( $order->get_items() as $item ) {
			$order_items[] = array(
				'product_id' => $item->get_product_id(),
				'name'       => $item->get_name(),
				'quantity'   => $item->get_quantity(),
				'subtotal'   => $item->get_subtotal(),
				'total'      => $item->get_total(),
			);
		}

		return new WP_REST_Response(
			array(
				'order_id'       => $order->get_id(),
				'status'         => $order->get_status(),
				'total'          => $order->get_total(),
				'subtotal'       => $order->get_subtotal(),
				'discount_total' => $order->get_discount_total(),
				'coupons_applied' => $order->get_coupon_codes(),
				'line_items'     => $order_items,
				'payment_url'    => $order->get_checkout_payment_url(),
				'created_at'     => $order->get_date_created() ? $order->get_date_created()->date( 'c' ) : null,
			),
			201
		);
	}

	/**
	 * Get WooCommerce store checkout configuration (session-free).
	 *
	 * Returns available payment methods, shipping methods, currency,
	 * and page URLs. No cart/session required.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	/**
	 * Generate a signed checkout URL with items and optional coupons.
	 *
	 * When the customer clicks this link, the plugin adds items to their
	 * browser cart, applies coupons, and redirects to checkout.
	 *
	 * @param array $params items (required), coupon_codes (optional).
	 * @return WP_REST_Response|WP_Error
	 */
	private function get_checkout_link( $params ) {
		Batimo_Logger::info( 'REST', 'get_checkout_link' );

		if ( ! class_exists( 'WooCommerce' ) ) {
			return new WP_Error( 'batimo_woo_missing', 'WooCommerce is not active.', array( 'status' => 400 ) );
		}

		if ( empty( $params['items'] ) || ! is_array( $params['items'] ) ) {
			return new WP_Error( 'batimo_invalid_items', 'items is required and must be a non-empty array.', array( 'status' => 400 ) );
		}

		// Validate products and build clean item list.
		$items = array();
		foreach ( $params['items'] as $i => $item ) {
			$pid = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
			if ( 0 === $pid ) {
				return new WP_Error( 'batimo_invalid_item', sprintf( 'items[%d].product_id is required.', $i ), array( 'status' => 400 ) );
			}
			$product = wc_get_product( $pid );
			if ( ! $product || 'publish' !== $product->get_status() ) {
				return new WP_Error( 'batimo_not_found', sprintf( 'Product ID %d not found.', $pid ), array( 'status' => 404 ) );
			}
			$qty = isset( $item['quantity'] ) ? max( 1, absint( $item['quantity'] ) ) : 1;
			$items[] = array( 'id' => $pid, 'qty' => $qty, 'name' => $product->get_name() );
		}

		// Build payload.
		$payload_data = array(
			'items' => array_map( function( $it ) { return array( 'id' => $it['id'], 'qty' => $it['qty'] ); }, $items ),
			'exp'   => time() + 86400, // 24 hours.
		);

		if ( ! empty( $params['coupon_codes'] ) && is_array( $params['coupon_codes'] ) ) {
			$payload_data['coupons'] = array_map( 'sanitize_text_field', $params['coupon_codes'] );
		}

		$payload = base64_encode( wp_json_encode( $payload_data ) );
		$secret  = get_option( 'batimo_api_key', '' );
		$sig     = hash_hmac( 'sha256', $payload, $secret );

		$checkout_url = add_query_arg(
			array(
				'batimo_checkout' => $payload,
				'sig'             => $sig,
			),
			home_url( '/' )
		);

		Batimo_Logger::info( 'REST', 'Checkout link generated', array(
			'item_count' => count( $items ),
			'expires'    => gmdate( 'c', $payload_data['exp'] ),
		) );

		return new WP_REST_Response(
			array(
				'checkout_url' => $checkout_url,
				'items'        => $items,
				'coupons'      => ! empty( $payload_data['coupons'] ) ? $payload_data['coupons'] : array(),
				'expires_at'   => gmdate( 'c', $payload_data['exp'] ),
			),
			200
		);
	}

	public function get_checkout_info() {
		Batimo_Logger::info( 'REST', 'get_checkout_info' );

		if ( ! class_exists( 'WooCommerce' ) ) {
			return new WP_Error( 'batimo_woo_missing', 'WooCommerce is not active.', array( 'status' => 400 ) );
		}

		// Get available payment gateways.
		$gateways = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			$available = WC()->payment_gateways()->get_available_payment_gateways();
			foreach ( $available as $gateway_id => $gateway ) {
				$gateways[] = array(
					'id'          => $gateway_id,
					'title'       => $gateway->get_title(),
					'description' => wp_strip_all_tags( $gateway->get_description() ),
				);
			}
		}

		// Get enabled shipping methods.
		$shipping_methods = array();
		if ( function_exists( 'WC' ) && WC()->shipping() ) {
			$methods = WC()->shipping()->get_shipping_methods();
			foreach ( $methods as $method_id => $method ) {
				if ( 'yes' === $method->enabled ) {
					$shipping_methods[] = array(
						'id'    => $method_id,
						'title' => $method->get_method_title(),
					);
				}
			}
		}

		// Read checkout field requirements so the AI agent knows exactly what to collect.
		$checkout_fields = array();
		$required_fields = array();

		if ( function_exists( 'WC' ) && WC()->checkout() ) {
			$all_fields = WC()->checkout()->get_checkout_fields();
			foreach ( $all_fields as $group => $fields ) {
				if ( ! in_array( $group, array( 'billing', 'shipping' ), true ) ) {
					continue;
				}
				foreach ( $fields as $field_key => $field_config ) {
					$short_key   = preg_replace( '/^' . preg_quote( $group, '/' ) . '_/', '', $field_key );
					$is_required = ! empty( $field_config['required'] );
					$label       = ! empty( $field_config['label'] ) ? wp_strip_all_tags( $field_config['label'] ) : $short_key;

					$checkout_fields[ $group ][] = array(
						'key'      => $short_key,
						'label'    => $label,
						'required' => $is_required,
					);

					if ( $is_required ) {
						$required_fields[ $group ][] = $short_key;
					}
				}
			}
		}

		// Resolve checkout and cart URLs with fallbacks.
		$checkout_url = '';
		$cart_url     = '';

		// Primary: WooCommerce helper functions.
		if ( function_exists( 'wc_get_checkout_url' ) ) {
			$checkout_url = wc_get_checkout_url();
		}
		if ( function_exists( 'wc_get_cart_url' ) ) {
			$cart_url = wc_get_cart_url();
		}

		// Fallback: read page IDs from options and build permalinks.
		if ( empty( $checkout_url ) ) {
			$checkout_page_id = get_option( 'woocommerce_checkout_page_id' );
			if ( $checkout_page_id ) {
				$checkout_url = get_permalink( absint( $checkout_page_id ) );
			}
		}
		if ( empty( $cart_url ) ) {
			$cart_page_id = get_option( 'woocommerce_cart_page_id' );
			if ( $cart_page_id ) {
				$cart_url = get_permalink( absint( $cart_page_id ) );
			}
		}

		return new WP_REST_Response(
			array(
				'checkout_url'     => $checkout_url ?: '',
				'cart_url'         => $cart_url ?: '',
				'payment_methods'  => $gateways,
				'shipping_methods' => $shipping_methods,
				'checkout_fields'  => $checkout_fields,
				'required_fields'  => $required_fields,
				'currency'         => get_woocommerce_currency(),
				'currency_symbol'  => get_woocommerce_currency_symbol(),
			),
			200
		);
	}

	// =====================================================================
	// HTTP REST Tool Endpoints
	// =====================================================================

	/**
	 * GET /tools — List all available tool definitions.
	 *
	 * @return WP_REST_Response
	 */
	public function http_tools_list() {
		$tools = $this->get_tool_definitions();
		Batimo_Logger::debug( 'REST', 'GET /tools — returning ' . count( $tools ) . ' tools' );
		return new WP_REST_Response( array( 'tools' => $tools ), 200 );
	}

	/**
	 * GET /posts/{id} — Return a single post by ID.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function http_get_post( WP_REST_Request $request ) {
		$post_id = absint( $request->get_param( 'id' ) );
		if ( 0 === $post_id ) {
			return new WP_Error( 'batimo_invalid_param', 'id is required and must be a positive integer.', array( 'status' => 400 ) );
		}
		return $this->get_post( $post_id );
	}

	/**
	 * GET /pages/{id} — Return a single page by ID.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function http_get_page( WP_REST_Request $request ) {
		$page_id = absint( $request->get_param( 'id' ) );
		if ( 0 === $page_id ) {
			return new WP_Error( 'batimo_invalid_param', 'id is required and must be a positive integer.', array( 'status' => 400 ) );
		}
		return $this->get_page( $page_id );
	}

	/**
	 * GET /products/{id} — Return a single WooCommerce product by ID.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function http_get_product( WP_REST_Request $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return new WP_Error( 'batimo_woo_missing', __( 'WooCommerce is not active.', 'batimo-ai' ), array( 'status' => 400 ) );
		}
		$product_id = absint( $request->get_param( 'id' ) );
		if ( 0 === $product_id ) {
			return new WP_Error( 'batimo_invalid_param', 'id is required and must be a positive integer.', array( 'status' => 400 ) );
		}
		return $this->get_product( $product_id );
	}

	/**
	 * POST /checkout-link — Generate a signed checkout URL.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function http_get_checkout_link( WP_REST_Request $request ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return new WP_Error( 'batimo_woo_missing', __( 'WooCommerce is not active.', 'batimo-ai' ), array( 'status' => 400 ) );
		}
		$params = $request->get_json_params();
		if ( empty( $params ) || ! is_array( $params ) ) {
			$params = array();
		}
		return $this->get_checkout_link( $params );
	}

	// =====================================================================
	// MCP Streamable HTTP Transport (JSON-RPC 2.0)
	// =====================================================================

	/**
	 * POST /mcp — MCP Streamable HTTP transport entry point.
	 *
	 * Handles JSON-RPC 2.0 messages: initialize, notifications/initialized,
	 * tools/list, and tools/call.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response
	 */
	public function handle_mcp( WP_REST_Request $request ) {
		$body   = $request->get_json_params();
		$method = isset( $body['method'] ) ? $body['method'] : '';
		$id     = isset( $body['id'] ) ? $body['id'] : null;

		Batimo_Logger::info( 'MCP', "Received method: {$method}", array( 'id' => $id ) );

		switch ( $method ) {
			case 'initialize':
				return $this->mcp_initialize( $id, $body );

			case 'notifications/initialized':
				// Client acknowledgment — no response body needed.
				Batimo_Logger::debug( 'MCP', 'Client initialized notification received' );
				return new WP_REST_Response( null, 204 );

			case 'tools/list':
				return $this->mcp_tools_list( $id );

			case 'tools/call':
				$name      = isset( $body['params']['name'] ) ? $body['params']['name'] : '';
				$arguments = isset( $body['params']['arguments'] ) ? $body['params']['arguments'] : array();
				return $this->mcp_tools_call( $id, $name, $arguments );

			default:
				Batimo_Logger::error( 'MCP', "Unknown method: {$method}" );
				return $this->mcp_error( $id, -32601, "Method not found: {$method}" );
		}
	}

	/**
	 * MCP initialize — handshake.
	 *
	 * @param mixed $id     JSON-RPC request ID.
	 * @param array $body   Full request body.
	 * @return WP_REST_Response
	 */
	private function mcp_initialize( $id, $body ) {
		$client_info = isset( $body['params']['clientInfo'] ) ? $body['params']['clientInfo'] : array();
		Batimo_Logger::info( 'MCP', 'Initialize handshake', $client_info );

		return new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => array(
					'protocolVersion' => '2025-03-26',
					'capabilities'    => array(
						'tools' => new \stdClass(),
					),
					'serverInfo'      => array(
						'name'    => 'batimo-wordpress',
						'version' => BATIMO_CONNECTOR_VERSION,
					),
				),
			),
			200
		);
	}

	/**
	 * MCP tools/list — return tool definitions.
	 *
	 * @param mixed $id JSON-RPC request ID.
	 * @return WP_REST_Response
	 */
	private function mcp_tools_list( $id ) {
		$definitions = $this->get_tool_definitions();

		// Map to MCP format (name, description, inputSchema only — strip endpoint/method).
		$mcp_tools = array();
		foreach ( $definitions as $tool ) {
			$mcp_tools[] = array(
				'name'        => $tool['name'],
				'description' => $tool['description'],
				'inputSchema' => $tool['inputSchema'],
			);
		}

		Batimo_Logger::debug( 'MCP', 'tools/list — returning ' . count( $mcp_tools ) . ' tools' );

		return new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => array(
					'tools' => $mcp_tools,
				),
			),
			200
		);
	}

	/**
	 * MCP tools/call — execute a tool and return the result.
	 *
	 * @param mixed  $id        JSON-RPC request ID.
	 * @param string $name      Tool name.
	 * @param array  $arguments Tool arguments.
	 * @return WP_REST_Response
	 */
	private function mcp_tools_call( $id, $name, $arguments ) {
		Batimo_Logger::info( 'MCP', "tools/call — {$name}", $arguments );

		// Block disabled tools.
		$disabled = get_option( 'batimo_disabled_tools', array() );
		if ( is_array( $disabled ) && in_array( $name, $disabled, true ) ) {
			return $this->mcp_tool_error( $id, "Tool '{$name}' is disabled by the site administrator." );
		}

		// Build a synthetic WP_REST_Request for the target handler.
		switch ( $name ) {
			case 'get_posts':
				$request = new WP_REST_Request( 'GET', '/batimo/v1/posts' );
				$request->set_query_params( $arguments );
				if ( ! isset( $arguments['page'] ) )      { $request->set_param( 'page', 1 ); }
				if ( ! isset( $arguments['per_page'] ) )  { $request->set_param( 'per_page', 20 ); }
				if ( ! isset( $arguments['search'] ) )    { $request->set_param( 'search', '' ); }
				if ( ! isset( $arguments['post_type'] ) ) { $request->set_param( 'post_type', 'post' ); }
				$result = $this->get_posts( $request );
				break;

			case 'get_post':
				$post_id = isset( $arguments['post_id'] ) ? absint( $arguments['post_id'] ) : 0;
				if ( 0 === $post_id ) {
					return $this->mcp_tool_error( $id, 'post_id is required and must be a positive integer.' );
				}
				$result = $this->get_post( $post_id );
				break;

			case 'get_page':
				$page_id = isset( $arguments['page_id'] ) ? absint( $arguments['page_id'] ) : 0;
				if ( 0 === $page_id ) {
					return $this->mcp_tool_error( $id, 'page_id is required and must be a positive integer.' );
				}
				$result = $this->get_page( $page_id );
				break;

			case 'get_site_info':
				$result = $this->get_site_info();
				break;

			case 'get_products':
				if ( ! class_exists( 'WooCommerce' ) ) {
					return $this->mcp_tool_error( $id, 'WooCommerce is not active.' );
				}
				$request = new WP_REST_Request( 'GET', '/batimo/v1/products' );
				$request->set_query_params( $arguments );
				if ( ! isset( $arguments['page'] ) )     { $request->set_param( 'page', 1 ); }
				if ( ! isset( $arguments['per_page'] ) ) { $request->set_param( 'per_page', 20 ); }
				if ( ! isset( $arguments['search'] ) )   { $request->set_param( 'search', '' ); }
				$result = $this->get_products( $request );
				break;

			case 'get_product':
				if ( ! class_exists( 'WooCommerce' ) ) {
					return $this->mcp_tool_error( $id, 'WooCommerce is not active.' );
				}
				$product_id = isset( $arguments['product_id'] ) ? absint( $arguments['product_id'] ) : 0;
				if ( 0 === $product_id ) {
					return $this->mcp_tool_error( $id, 'product_id is required and must be a positive integer.' );
				}
				$result = $this->get_product( $product_id );
				break;

			case 'get_checkout_info':
				if ( ! class_exists( 'WooCommerce' ) ) {
					return $this->mcp_tool_error( $id, 'WooCommerce is not active.' );
				}
				$result = $this->get_checkout_info();
				break;

			case 'get_checkout_link':
				if ( ! class_exists( 'WooCommerce' ) ) {
					return $this->mcp_tool_error( $id, 'WooCommerce is not active.' );
				}
				if ( empty( $arguments['items'] ) || ! is_array( $arguments['items'] ) ) {
					return $this->mcp_tool_error( $id, 'items is required and must be a non-empty array of {product_id, quantity}.' );
				}
				$result = $this->get_checkout_link( $arguments );
				break;

			case 'create_order':
				if ( ! class_exists( 'WooCommerce' ) ) {
					return $this->mcp_tool_error( $id, 'WooCommerce is not active.' );
				}
				$request = new WP_REST_Request( 'POST', '/batimo/v1/orders' );
				$request->set_header( 'Content-Type', 'application/json' );
				$request->set_body( wp_json_encode( $arguments ) );
				$result = $this->create_order( $request );
				break;

			default:
				Batimo_Logger::error( 'MCP', "Unknown tool: {$name}" );
				return $this->mcp_error( $id, -32602, "Unknown tool: {$name}" );
		}

		// Handle WP_Error from tool handlers.
		if ( is_wp_error( $result ) ) {
			$message = $result->get_error_message();
			$data    = $result->get_error_data();
			$detail  = is_array( $data ) && isset( $data['errors'] )
				? wp_json_encode( array( 'message' => $message, 'errors' => $data['errors'] ) )
				: $message;

			Batimo_Logger::error( 'MCP', "tools/call — {$name} returned error", array( 'error' => $message ) );
			return $this->mcp_tool_error( $id, $detail );
		}

		// Extract data from WP_REST_Response.
		$data = $result instanceof WP_REST_Response ? $result->get_data() : $result;

		Batimo_Logger::debug( 'MCP', "tools/call — {$name} success" );

		return new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => wp_json_encode( $data ),
						),
					),
				),
			),
			200
		);
	}

	/**
	 * Return an MCP tool error (successful JSON-RPC response with isError flag).
	 *
	 * @param mixed  $id      JSON-RPC request ID.
	 * @param string $message Error message.
	 * @return WP_REST_Response
	 */
	private function mcp_tool_error( $id, $message ) {
		return new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => $message,
						),
					),
					'isError' => true,
				),
			),
			200
		);
	}

	/**
	 * Return a JSON-RPC protocol-level error.
	 *
	 * @param mixed  $id      JSON-RPC request ID.
	 * @param int    $code    JSON-RPC error code.
	 * @param string $message Error message.
	 * @return WP_REST_Response
	 */
	private function mcp_error( $id, $code, $message ) {
		return new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'error'   => array(
					'code'    => $code,
					'message' => $message,
				),
			),
			200
		);
	}
}
