<?php
/**
 * Store pages: /store/{slug}/ (base set in Settings) and the [jvmk_stores] directory.
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public store pages.
 */
class JVMK_Store {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_filter( 'template_include', array( __CLASS__, 'template' ) );
		add_filter( 'document_title_parts', array( __CLASS__, 'title' ) );
		add_shortcode( 'jvmk_stores', array( __CLASS__, 'directory' ) );
	}

	/**
	 * /store/{slug}/ and /store/{slug}/page/{n}/.
	 */
	public static function add_rewrite() {
		$base = class_exists( 'JVMK_Settings' ) ? JVMK_Settings::get( 'store_base' ) : 'store';
		add_rewrite_rule( '^' . preg_quote( $base, '/' ) . '/([^/]+)/page/([0-9]+)/?$', 'index.php?jvmk_store=$matches[1]&paged=$matches[2]', 'top' );
		add_rewrite_rule( '^' . preg_quote( $base, '/' ) . '/([^/]+)/?$', 'index.php?jvmk_store=$matches[1]', 'top' );
	}

	/**
	 * The query var.
	 *
	 * @param array $vars Vars.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'jvmk_store';
		return $vars;
	}

	/**
	 * The seller on this request (0 = not a store page).
	 *
	 * @return int
	 */
	public static function current_vendor() {
		$slug = get_query_var( 'jvmk_store' );
		return $slug ? JVMK_Vendor::by_slug( $slug ) : 0;
	}

	/**
	 * Render the store inside the theme.
	 *
	 * @param string $template Template.
	 * @return string
	 */
	public static function template( $template ) {
		if ( ! get_query_var( 'jvmk_store' ) ) {
			return $template;
		}
		$vendor = self::current_vendor();
		if ( ! $vendor || ! JVMK_Vendor::is_active( $vendor ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return get_404_template();
		}
		return JVMK_DIR . 'templates/store.php';
	}

	/**
	 * Store name as the page title.
	 *
	 * @param array $parts Title parts.
	 * @return array
	 */
	public static function title( $parts ) {
		$vendor = self::current_vendor();
		if ( $vendor ) {
			$parts['title'] = JVMK_Vendor::store_name( $vendor );
		}
		return $parts;
	}

	/**
	 * A seller's published products.
	 *
	 * @param int $vendor_id Seller.
	 * @param int $page      Page.
	 * @return WP_Query
	 */
	public static function products( $vendor_id, $page = 1 ) {
		return new WP_Query(
			apply_filters(
				'jvmk_store_products_args',
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'author'         => (int) $vendor_id,
					'posts_per_page' => 12,
					'paged'          => max( 1, (int) $page ),
				),
				(int) $vendor_id
			)
		);
	}

	/**
	 * [jvmk_stores] - every active store, as banner cards with search, sort and featured stores first.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function directory( $atts = array() ) {
		return JVMK_Pro::directory( $atts );
	}
}
