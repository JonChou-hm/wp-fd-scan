<?php
/**
 * Real-content preview targets for content templates.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\ThemeBuilder;

use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\Dynamic\PreviewScope;
use Hosturia\Builder\Frontend\CanvasMode;

defined( 'ABSPATH' ) || exit;

/**
 * A Single template is edited on a real post, an Archive template on a real
 * category or post type archive, and so on. The chosen target is stored per
 * template; the editor canvas loads that page with the template forced in.
 */
final class PreviewTargets {

	public const META = '_hosturia_builder_preview';

	private const LIMIT = 20;

	/**
	 * Constructor.
	 *
	 * @param CanvasMode           $canvas    Canvas mode (nonce URLs).
	 * @param TemplateRepository   $templates Template settings.
	 * @param TemplateTypeRegistry $types     Template types.
	 */
	public function __construct(
		private readonly CanvasMode $canvas,
		private readonly TemplateRepository $templates,
		private readonly TemplateTypeRegistry $types
	) {}

	/**
	 * Preview data for the editor of a content template, or null for pages,
	 * headers and footers: { kind, spec, label, canvasUrl }.
	 *
	 * @param \WP_Post $post Post being edited.
	 * @return array<string, mixed>|null
	 */
	public function for_template( \WP_Post $post ): ?array {
		if ( TemplatePostType::name() !== $post->post_type ) {
			return null;
		}

		$settings = $this->templates->settings( $post->ID );
		$type     = null === $settings ? null : $this->types->get( (string) $settings['type'] );
		if ( null === $type || '' === $type->preview ) {
			return null;
		}

		$spec = $this->get( $post->ID, $type->preview );

		return array(
			'kind'      => $type->preview,
			'spec'      => $spec,
			'label'     => $this->label( $spec ),
			'canvasUrl' => $this->canvas_url( $post, $spec ),
		);
	}

	/**
	 * The stored target of a template, or the default for its kind.
	 *
	 * @param int    $template_id Template id.
	 * @param string $kind        Preview kind of the template type.
	 * @return array<string, mixed>
	 */
	public function get( int $template_id, string $kind ): array {
		$stored = PreviewScope::sanitize( get_post_meta( $template_id, self::META, true ) );

		return $kind === $stored['kind'] ? $stored : $this->fallback( $kind );
	}

	/**
	 * Save a template's target.
	 *
	 * @param int                  $template_id Template id.
	 * @param array<string, mixed> $spec        Clean spec.
	 */
	public function save( int $template_id, array $spec ): void {
		update_post_meta( $template_id, self::META, $spec );
	}

	/**
	 * Editor canvas URL: the target page with the template forced in.
	 *
	 * @param \WP_Post             $template Template post.
	 * @param array<string, mixed> $spec     Target.
	 */
	public function canvas_url( \WP_Post $template, array $spec ): string {
		return $this->canvas->template_url( $template, $this->url( $spec ) );
	}

	/**
	 * Public URL of a target.
	 *
	 * @param array<string, mixed> $spec Target.
	 */
	public function url( array $spec ): string {
		$url = match ( $spec['kind'] ?? '' ) {
			'single'    => (string) ( 'publish' === get_post_status( (int) ( $spec['id'] ?? 0 ) ) ? get_permalink( (int) $spec['id'] ) : get_preview_post_link( (int) ( $spec['id'] ?? 0 ) ) ),
			'archive'   => $this->archive_url( $spec ),
			'search'    => add_query_arg( 's', rawurlencode( (string) ( $spec['search'] ?? '' ) ), home_url( '/' ) ),
			'not_found' => home_url( '/hosturia-preview-not-found-' . wp_generate_password( 6, false, false ) . '/' ),
			default     => home_url( '/' ),
		};

		return set_url_scheme( '' === $url ? home_url( '/' ) : $url );
	}

	/**
	 * Human label of a target ("Post: Hello world").
	 *
	 * @param array<string, mixed> $spec Target.
	 */
	public function label( array $spec ): string {
		switch ( $spec['kind'] ?? '' ) {
			case 'single':
				return get_the_title( (int) ( $spec['id'] ?? 0 ) );
			case 'archive':
				if ( isset( $spec['taxonomy'] ) ) {
					$term = get_term( (int) $spec['id'], (string) $spec['taxonomy'] );
					return $term instanceof \WP_Term ? $term->name : '';
				}
				if ( isset( $spec['author'] ) ) {
					return (string) get_the_author_meta( 'display_name', (int) $spec['author'] );
				}
				$type = get_post_type_object( (string) ( $spec['post_type'] ?? 'post' ) );
				return $type ? (string) $type->labels->name : '';
			case 'search':
				/* translators: %s: search words. */
				return sprintf( __( 'Search: %s', 'hosturia-builder' ), (string) ( $spec['search'] ?? '' ) );
			case 'not_found':
				return __( 'A page that does not exist', 'hosturia-builder' );
		}

		return '';
	}

	/**
	 * Choices for the editor's "Preview with" list.
	 *
	 * @param string $kind   Preview kind.
	 * @param string $search Optional search words.
	 * @return array<int, array{label: string, spec: array<string, mixed>}>
	 */
	public function options( string $kind, string $search = '' ): array {
		$options = array();

		if ( 'single' === $kind ) {
			$posts = get_posts(
				array(
					'post_type'      => array_values( get_post_types( array( 'public' => true ) ) ),
					'post_status'    => 'publish',
					'posts_per_page' => self::LIMIT,
					's'              => $search,
					'no_found_rows'  => true,
				)
			);
			foreach ( $posts as $post ) {
				$type      = get_post_type_object( $post->post_type );
				$options[] = array(
					'label' => ( $type ? $type->labels->singular_name . ': ' : '' ) . get_the_title( $post ),
					'spec'  => array(
						'kind' => 'single',
						'id'   => $post->ID,
					),
				);
			}
		}//end if

		if ( 'archive' === $kind ) {
			foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
				if ( 'post' === $type->name || $type->has_archive ) {
					$options[] = array(
						/* translators: %s: content type name, for example "Posts". */
						'label' => sprintf( __( 'Archive: %s', 'hosturia-builder' ), $type->labels->name ),
						'spec'  => array(
							'kind'      => 'archive',
							'post_type' => $type->name,
						),
					);
				}
			}
			foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $taxonomy ) {
				$terms = get_terms(
					array(
						'taxonomy'   => $taxonomy->name,
						'number'     => 5,
						'hide_empty' => true,
						'search'     => $search,
					)
				);
				foreach ( is_array( $terms ) ? $terms : array() as $term ) {
					$options[] = array(
						'label' => $taxonomy->labels->singular_name . ': ' . $term->name,
						'spec'  => array(
							'kind'     => 'archive',
							'taxonomy' => $taxonomy->name,
							'id'       => $term->term_id,
						),
					);
				}
			}
		}//end if

		if ( 'search' === $kind ) {
			$options[] = array(
				'label' => $this->label(
					array(
						'kind'   => 'search',
						'search' => $search,
					)
				),
				'spec'  => array(
					'kind'   => 'search',
					'search' => $search,
				),
			);
		}

		return array_slice( $options, 0, self::LIMIT * 2 );
	}

	/**
	 * Default target of a kind: the latest post, the blog archive, ...
	 *
	 * @param string $kind Preview kind.
	 * @return array<string, mixed>
	 */
	private function fallback( string $kind ): array {
		return match ( $kind ) {
			'single'  => array(
				'kind' => 'single',
				'id'   => (int) ( get_posts(
					array(
						'numberposts' => 1,
						'fields'      => 'ids',
					)
				)[0] ?? 0 ),
			),
			'archive' => array(
				'kind'      => 'archive',
				'post_type' => 'post',
			),
			'search'  => array(
				'kind'   => 'search',
				'search' => '',
			),
			default   => array( 'kind' => $kind ),
		};
	}

	/**
	 * URL of an archive target.
	 *
	 * @param array<string, mixed> $spec Target.
	 */
	private function archive_url( array $spec ): string {
		if ( isset( $spec['taxonomy'] ) ) {
			$link = get_term_link( (int) $spec['id'], (string) $spec['taxonomy'] );
			return is_string( $link ) ? $link : '';
		}
		if ( isset( $spec['author'] ) ) {
			return get_author_posts_url( (int) $spec['author'] );
		}

		$type = (string) ( $spec['post_type'] ?? 'post' );
		if ( 'post' === $type ) {
			$blog = (int) get_option( 'page_for_posts' );
			return $blog > 0 ? (string) get_permalink( $blog ) : home_url( '/' );
		}

		return (string) get_post_type_archive_link( $type );
	}
}
