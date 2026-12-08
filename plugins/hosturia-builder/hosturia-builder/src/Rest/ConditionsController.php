<?php
/**
 * REST endpoints that feed the display-conditions picker.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rest;

use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Core\Config;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET /conditions/options  subjects: post types, taxonomies, roles, languages, page templates
 * GET /conditions/search   objects: posts, pages, terms, users (search, or labels by id)
 */
final class ConditionsController {

	private const MAX_RESULTS = 20;

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		$namespace  = (string) Config::get( 'rest.namespace' );
		$permission = static fn(): bool => current_user_can( Capabilities::EDIT_TEMPLATES );

		register_rest_route(
			$namespace,
			'/conditions/options',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => fn(): WP_REST_Response => new WP_REST_Response( $this->options() ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			$namespace,
			'/conditions/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search' ),
				'permission_callback' => $permission,
				'args'                => array(
					'kind'    => array(
						'type'     => 'string',
						'enum'     => array( 'post', 'page', 'term', 'user' ),
						'required' => true,
					),
					'subject' => array(
						'type'    => 'string',
						'default' => '',
					),
					'search'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'include' => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'integer' ),
						'default' => array(),
					),
				),
			)
		);
	}

	/**
	 * Subject choices.
	 *
	 * @return array<string, array<int, array{value: string, label: string}>>
	 */
	public function options(): array {
		$post_types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$post_types[] = array(
					'value' => $type->name,
					'label' => $type->labels->name,
				);
			}
		}

		$taxonomies = array();
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
			if ( 'post_format' !== $taxonomy->name ) {
				$taxonomies[] = array(
					'value' => $taxonomy->name,
					'label' => $taxonomy->labels->name,
				);
			}
		}

		$roles = array();
		foreach ( wp_roles()->get_names() as $value => $label ) {
			$roles[] = array(
				'value' => (string) $value,
				'label' => translate_user_role( $label ),
			);
		}

		$templates = array();
		foreach ( wp_get_theme()->get_page_templates() as $file => $label ) {
			$templates[] = array(
				'value' => (string) $file,
				'label' => (string) $label,
			);
		}

		$languages = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			foreach ( (array) pll_languages_list( array( 'fields' => '' ) ) as $language ) {
				$languages[] = array(
					'value' => (string) $language->slug,
					'label' => (string) $language->name,
				);
			}
		}

		return array(
			'post_type'     => $post_types,
			'taxonomy'      => $taxonomies,
			'role'          => $roles,
			'page_template' => $templates,
			'language'      => $languages,
			'logged'        => array(
				array(
					'value' => 'in',
					'label' => __( 'Logged in', 'hosturia-builder' ),
				),
				array(
					'value' => 'out',
					'label' => __( 'Logged out', 'hosturia-builder' ),
				),
			),
		);
	}

	/**
	 * Search objects, or return labels for known ids.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public function search( WP_REST_Request $request ): WP_REST_Response {
		$kind    = (string) $request['kind'];
		$subject = sanitize_key( (string) $request['subject'] );
		$search  = sanitize_text_field( (string) $request['search'] );
		$include = array_slice( array_map( 'absint', (array) $request['include'] ), 0, self::MAX_RESULTS );

		$results = match ( $kind ) {
			'term'  => $this->terms( $subject, $search, $include ),
			'user'  => current_user_can( 'list_users' ) ? $this->users( $search, $include ) : array(),
			default => $this->posts( 'page' === $kind ? 'page' : $subject, $search, $include ),
		};

		return new WP_REST_Response( array( 'results' => $results ) );
	}

	/**
	 * Posts of a type.
	 *
	 * @param string $post_type Post type.
	 * @param string $search    Search.
	 * @param int[]  $ids       Ids.
	 * @return array<int, array{id: int, label: string}>
	 */
	private function posts( string $post_type, string $search, array $ids ): array {
		// Only public content types (never private ones such as form submissions).
		if ( ! post_type_exists( $post_type ) || ! is_post_type_viewable( $post_type ) ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'private', 'draft' ),
				's'              => $search,
				'post__in'       => $ids,
				'posts_per_page' => self::MAX_RESULTS,
				'no_found_rows'  => true,
			)
		);

		// Private and draft posts are listed only to users who may read them.
		$posts = array_filter( $posts, static fn( \WP_Post $p ): bool => current_user_can( 'read_post', $p->ID ) );

		return array_values(
			array_map(
				static fn( \WP_Post $p ): array => array(
					'id'    => $p->ID,
					'label' => get_the_title( $p ),
				),
				$posts
			)
		);
	}

	/**
	 * Terms of a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $search   Search.
	 * @param int[]  $ids      Ids.
	 * @return array<int, array{id: int, label: string}>
	 */
	private function terms( string $taxonomy, string $search, array $ids ): array {
		// Only public taxonomies (conditions are about what visitors can see).
		if ( ! taxonomy_exists( $taxonomy ) || ! is_taxonomy_viewable( $taxonomy ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'search'     => $search,
				'include'    => $ids,
				'number'     => self::MAX_RESULTS,
				'hide_empty' => false,
			)
		);

		return is_array( $terms ) ? array_map(
			static fn( \WP_Term $t ): array => array(
				'id'    => $t->term_id,
				'label' => $t->name,
			),
			$terms
		) : array();
	}

	/**
	 * Users who can write posts.
	 *
	 * @param string $search  Search.
	 * @param int[]  $ids     Ids.
	 * @return array<int, array{id: int, label: string}>
	 */
	private function users( string $search, array $ids ): array {
		$users = get_users(
			array(
				'capability' => 'edit_posts',
				'search'     => '' === $search ? '' : '*' . $search . '*',
				'include'    => $ids,
				'number'     => self::MAX_RESULTS,
				'fields'     => array( 'ID', 'display_name' ),
			)
		);

		return array_map(
			static fn( object $u ): array => array(
				'id'    => (int) $u->ID,
				'label' => (string) $u->display_name,
			),
			$users
		);
	}
}
