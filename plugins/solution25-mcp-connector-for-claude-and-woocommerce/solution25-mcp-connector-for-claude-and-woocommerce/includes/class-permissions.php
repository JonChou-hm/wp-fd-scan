<?php
/**
 * What an AI assistant may do in the shop.
 *
 * @package Solution25\AiConnector
 */

namespace Solution25\AiConnector;

defined( 'ABSPATH' ) || exit;

/**
 * Permission keys such as product.viewer.
 *
 * Mirrors the WooCommerce catalogue in the gateway
 * (src/woocommerce/woocommerce-permissions.ts): six areas, four levels, and
 * Edit and Delete need View, Create needs View and Edit. Customers have View
 * only: a connection never creates, edits or deletes user accounts.
 */
final class Permissions {

	public const VIEW = 'viewer';

	public const EDIT = 'editor';

	public const CREATE = 'creator';

	public const DELETE = 'deleter';

	public const ACCESS_READ = 'read';

	public const ACCESS_READ_WRITE = 'read_write';

	private const SEPARATOR = '.';

	private const VIEW_ONLY_AREAS = array( 'customer' );

	private const DEPENDENCIES = array(
		self::EDIT   => array( self::VIEW ),
		self::CREATE => array( self::VIEW, self::EDIT ),
		self::DELETE => array( self::VIEW ),
	);

	/**
	 * What the user of a connection's key may do in WordPress, per key.
	 *
	 * WooCommerce's REST API checks these before every request:
	 * wc_rest_check_post_permissions() for products and orders,
	 * wc_rest_check_product_term_permissions() for categories,
	 * wc_rest_check_product_reviews_permissions() for reviews and
	 * wc_rest_check_user_permissions() for customers. The names are fixed by
	 * WooCommerce (capability types product and shop_order), and are written
	 * out because the key's role must also be built before post types exist.
	 * Media has none: WooCommerce has no media endpoint, and product images
	 * arrive through a product edit.
	 */
	private const KEY_CAPABILITIES = array(
		'product'  => array(
			self::VIEW   => array( 'read_private_products' ),
			self::EDIT   => array( 'edit_products', 'edit_others_products', 'edit_published_products', 'edit_private_products' ),
			self::CREATE => array( 'publish_products' ),
			self::DELETE => array( 'delete_products', 'delete_others_products', 'delete_published_products', 'delete_private_products' ),
		),
		'category' => array(
			self::VIEW   => array( 'manage_product_terms' ),
			self::EDIT   => array( 'edit_product_terms' ),
			self::CREATE => array( 'edit_product_terms' ),
			self::DELETE => array( 'delete_product_terms' ),
		),
		'review'   => array(
			self::VIEW   => array( 'moderate_comments' ),
			self::EDIT   => array( 'edit_products' ),
			self::CREATE => array( 'edit_products' ),
			self::DELETE => array( 'edit_products' ),
		),
		'order'    => array(
			self::VIEW   => array( 'read_private_shop_orders' ),
			self::EDIT   => array( 'edit_shop_orders', 'edit_others_shop_orders', 'edit_published_shop_orders', 'edit_private_shop_orders' ),
			self::CREATE => array( 'publish_shop_orders' ),
			self::DELETE => array( 'delete_shop_orders', 'delete_others_shop_orders', 'delete_published_shop_orders', 'delete_private_shop_orders' ),
		),
		'customer' => array(
			self::VIEW => array( 'list_users' ),
		),
	);

	/**
	 * Areas with their names, in the order the gateway shows them.
	 *
	 * @return array<string, string>
	 */
	public static function areas(): array {
		return array(
			'product'  => __( 'Products', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			'category' => __( 'Categories', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			'media'    => __( 'Media', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			'review'   => __( 'Reviews', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			'order'    => __( 'Orders', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			'customer' => __( 'Customers', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
		);
	}

	/**
	 * Levels with their names.
	 *
	 * @return array<string, string>
	 */
	public static function levels(): array {
		return array(
			self::VIEW   => __( 'View', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			self::EDIT   => __( 'Edit', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			self::CREATE => __( 'Create', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
			self::DELETE => __( 'Delete', 'solution25-mcp-connector-for-claude-and-woocommerce' ),
		);
	}

	/**
	 * Builds a key such as product.viewer.
	 *
	 * @param string $area  Area.
	 * @param string $level Level.
	 */
	public static function key( string $area, string $level ): string {
		return $area . self::SEPARATOR . $level;
	}

	/**
	 * Every key the plugin knows, in display order.
	 *
	 * @return list<string>
	 */
	public static function all(): array {
		$keys = array();
		foreach ( array_keys( self::areas() ) as $area ) {
			foreach ( array_keys( self::levels() ) as $level ) {
				if ( self::VIEW === $level || ! in_array( $area, self::VIEW_ONLY_AREAS, true ) ) {
					$keys[] = self::key( $area, $level );
				}
			}
		}

		return $keys;
	}

	/**
	 * Keeps the known keys, without duplicates, in display order.
	 *
	 * @param array<mixed> $permissions Keys from a form or the gateway.
	 * @return list<string>
	 */
	public static function only_known( array $permissions ): array {
		return array_values( array_intersect( self::all(), $permissions ) );
	}

	/**
	 * Whether the current WordPress user holds the right behind a key, so
	 * nobody can give a connection more than they may do themselves.
	 *
	 * @param string $permission Known key.
	 */
	public static function current_user_has( string $permission ): bool {
		$capability = self::capability( $permission );
		if ( '' === $capability || ! current_user_can( $capability ) ) {
			return false;
		}

		foreach ( self::key_capabilities( array( $permission ) ) as $key_capability ) {
			if ( ! current_user_can( $key_capability ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The capabilities the user of a connection's key needs for the granted
	 * keys, and nothing more.
	 *
	 * @param list<string> $permissions Granted keys.
	 * @return list<string>
	 */
	public static function key_capabilities( array $permissions ): array {
		$capabilities = array();
		foreach ( self::only_known( $permissions ) as $permission ) {
			[ $area, $level ] = explode( self::SEPARATOR, $permission, 2 );
			foreach ( self::KEY_CAPABILITIES[ $area ][ $level ] ?? array() as $capability ) {
				$capabilities[ $capability ] = true;
			}
		}

		return array_keys( $capabilities );
	}

	/**
	 * Keeps what the current user may grant, with what each key needs.
	 *
	 * A key whose View or Edit is missing is dropped, as the gateway's
	 * sign-in page would never have offered it alone.
	 *
	 * @param array<mixed> $permissions Keys from a form or the gateway.
	 * @return list<string>
	 */
	public static function grantable( array $permissions ): array {
		$granted = array_values( array_filter( self::only_known( $permissions ), static fn ( string $key ): bool => self::current_user_has( $key ) ) );

		do {
			$before  = count( $granted );
			$granted = array_values( array_filter( $granted, static fn ( string $key ): bool => self::has_required( $key, $granted ) ) );
		} while ( count( $granted ) !== $before );

		return $granted;
	}

	/**
	 * The WooCommerce key level the permissions need: read_write as soon as
	 * anything more than View is granted.
	 *
	 * @param list<string> $permissions Granted keys.
	 */
	public static function access_level( array $permissions ): string {
		foreach ( $permissions as $permission ) {
			if ( ! str_ends_with( $permission, self::SEPARATOR . self::VIEW ) ) {
				return self::ACCESS_READ_WRITE;
			}
		}

		return self::ACCESS_READ;
	}

	/**
	 * Short text such as "Products: View, Edit; Orders: View".
	 *
	 * @param list<string> $permissions Granted keys.
	 */
	public static function describe( array $permissions ): string {
		$parts = array();
		foreach ( self::areas() as $area => $area_label ) {
			$levels = array();
			foreach ( self::levels() as $level => $level_label ) {
				if ( in_array( self::key( $area, $level ), $permissions, true ) ) {
					$levels[] = $level_label;
				}
			}
			if ( array() !== $levels ) {
				$parts[] = $area_label . ': ' . implode( ', ', $levels );
			}
		}

		return array() === $parts ? __( 'Nothing beyond checking the connection', 'solution25-mcp-connector-for-claude-and-woocommerce' ) : implode( '; ', $parts );
	}

	/**
	 * Whether the keys a permission needs are granted too.
	 *
	 * @param string       $permission Known key.
	 * @param list<string> $granted    Granted keys.
	 */
	private static function has_required( string $permission, array $granted ): bool {
		[ $area, $level ] = explode( self::SEPARATOR, $permission, 2 );
		foreach ( self::DEPENDENCIES[ $level ] ?? array() as $required ) {
			if ( ! in_array( self::key( $area, $required ), $granted, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The WordPress capability WooCommerce checks for a key.
	 *
	 * Follows wc_rest_check_post_permissions(), wc_rest_check_product_term_permissions(),
	 * wc_rest_check_product_reviews_permissions() and wc_rest_check_user_permissions(),
	 * using the capability for all objects of a kind rather than one object.
	 *
	 * @param string $permission Known key.
	 */
	private static function capability( string $permission ): string {
		[ $area, $level ] = explode( self::SEPARATOR, $permission, 2 );

		switch ( $area ) {
			case 'product':
			case 'order':
				$post_type = get_post_type_object( 'product' === $area ? 'product' : 'shop_order' );
				$names     = array(
					self::VIEW   => 'read_private_posts',
					self::EDIT   => 'edit_others_posts',
					self::CREATE => 'publish_posts',
					self::DELETE => 'delete_others_posts',
				);

				return null === $post_type ? '' : (string) ( $post_type->cap->{ $names[ $level ] } ?? '' );
			case 'category':
				$taxonomy = get_taxonomy( 'product_cat' );
				$names    = array(
					self::VIEW   => 'manage_terms',
					self::EDIT   => 'edit_terms',
					self::CREATE => 'edit_terms',
					self::DELETE => 'delete_terms',
				);

				return false === $taxonomy ? '' : (string) ( $taxonomy->cap->{ $names[ $level ] } ?? '' );
			case 'media':
				return self::DELETE === $level ? 'delete_others_posts' : 'upload_files';
			case 'review':
				return self::VIEW === $level ? 'moderate_comments' : 'edit_products';
			case 'customer':
				return 'list_users';
		}

		return '';
	}
}
