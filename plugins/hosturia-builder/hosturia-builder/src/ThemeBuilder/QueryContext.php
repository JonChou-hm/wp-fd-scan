<?php
/**
 * What the current request shows.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A read-only snapshot of the main query, built once per request.
 * Values that cost work (terms, ancestors, roles, language) are closures,
 * resolved on first use and never if no condition needs them.
 * The main query is never modified.
 */
final class QueryContext {

	/**
	 * Resolved values.
	 *
	 * @var array<string, mixed>
	 */
	private array $resolved = array();

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $data Values or closures returning them.
	 */
	public function __construct( private readonly array $data ) {}

	/**
	 * Snapshot of the current WordPress request.
	 */
	public static function from_wp(): self {
		$object  = get_queried_object();
		$post_id = is_singular() ? (int) get_queried_object_id() : 0;
		$type    = $post_id ? (string) get_post_type( $post_id ) : '';

		return new self(
			array(
				'front_page'     => is_front_page(),
				'blog_page'      => is_home(),
				'singular'       => is_singular(),
				'post_type'      => $type,
				'post_id'        => $post_id,
				'archive'        => is_archive() || is_home(),
				'archive_type'   => is_post_type_archive() ? (string) get_query_var( 'post_type' ) : ( is_home() ? 'post' : '' ),
				'taxonomy'       => ( is_category() || is_tag() || is_tax() ) && $object instanceof \WP_Term ? $object->taxonomy : '',
				'term_id'        => ( is_category() || is_tag() || is_tax() ) && $object instanceof \WP_Term ? $object->term_id : 0,
				'author_archive' => is_author(),
				'author_id'      => is_author() ? (int) get_queried_object_id() : ( $post_id ? (int) get_post_field( 'post_author', $post_id ) : 0 ),
				'date'           => is_date(),
				'search'         => is_search(),
				'not_found'      => is_404(),
				'logged_in'      => is_user_logged_in(),
				'roles'          => static fn(): array => is_user_logged_in() ? (array) wp_get_current_user()->roles : array(),
				'language'       => static fn(): string => self::current_language(),
				'page_template'  => static fn(): string => $post_id ? (string) get_page_template_slug( $post_id ) : '',
				'ancestors'      => static fn(): array => $post_id ? array_map( 'intval', get_post_ancestors( $post_id ) ) : array(),
				'post_terms'     => static fn( string $taxonomy ): array => $post_id ? array_map( 'intval', (array) wp_get_post_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) ) ) : array(),
				'woo'            => static fn(): array => self::woo_pages(),
			)
		);
	}

	/**
	 * A value (closures resolved once).
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public function get( string $key ): mixed {
		if ( ! array_key_exists( $key, $this->resolved ) ) {
			$value                  = $this->data[ $key ] ?? null;
			$this->resolved[ $key ] = $value instanceof \Closure && 'post_terms' !== $key ? $value() : $value;
		}

		return $this->resolved[ $key ];
	}

	/**
	 * Whether the current singular post has a term.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int    $term_id  Term id.
	 */
	public function post_has_term( string $taxonomy, int $term_id ): bool {
		$cache = 'post_terms:' . $taxonomy;
		if ( ! array_key_exists( $cache, $this->resolved ) ) {
			$source                   = $this->data['post_terms'] ?? null;
			$this->resolved[ $cache ] = $source instanceof \Closure ? $source( $taxonomy ) : (array) ( $source[ $taxonomy ] ?? array() );
		}

		return in_array( $term_id, $this->resolved[ $cache ], true );
	}

	/**
	 * Current language code from Polylang or WPML, or ''.
	 */
	public static function current_language(): string {
		if ( function_exists( 'pll_current_language' ) ) {
			$language = (string) pll_current_language( 'slug' );
			if ( '' !== $language ) {
				return $language;
			}

			// Polylang may set the language later on the same hook: read it from the queried content.
			$object = get_queried_object();
			if ( $object instanceof \WP_Post && function_exists( 'pll_get_post_language' ) ) {
				return (string) pll_get_post_language( $object->ID, 'slug' );
			}
			if ( $object instanceof \WP_Term && function_exists( 'pll_get_term_language' ) ) {
				return (string) pll_get_term_language( $object->term_id, 'slug' );
			}

			return (string) pll_default_language( 'slug' );
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML public filter.
		return (string) apply_filters( 'wpml_current_language', '' );
	}

	/**
	 * Which WooCommerce page this is, when WooCommerce is active.
	 *
	 * @return array<string, bool>
	 */
	private static function woo_pages(): array {
		if ( ! function_exists( 'is_woocommerce' ) ) {
			return array();
		}

		return array(
			'shop'     => is_shop(),
			'product'  => is_product(),
			'cart'     => is_cart(),
			'checkout' => is_checkout(),
			'account'  => is_account_page(),
			'any'      => is_woocommerce() || is_cart() || is_checkout() || is_account_page(),
		);
	}
}
