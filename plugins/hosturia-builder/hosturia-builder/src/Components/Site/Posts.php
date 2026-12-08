<?php
/**
 * Posts widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Site;

use Hosturia\Builder\Rendering\PostCards;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Latest posts (or any public content type) as ready-made cards, with
 * numbered page links. The Loop grid widget is the fully custom version
 * (cards designed as Loop item templates).
 */
final class Posts extends AbstractWidget {

	public const MAX_POSTS = 24;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'posts';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Posts', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'layout-grid';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'site';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'posts', 'blog', 'news', 'grid', 'latest' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Drawn on the server (the editor asks for the HTML data).
	 */
	public function get_data_source(): string {
		return 'preview';
	}

	/**
	 * {@inheritDoc}
	 *
	 * New posts must show up: pages with this widget are not stored in the HTML cache.
	 */
	public function is_dynamic(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'query', __( 'Posts', 'hosturia-builder' ) )
			->control(
				'post_type',
				'select',
				__( 'Content type', 'hosturia-builder' ),
				array(
					'default' => 'post',
					'options' => self::post_types(),
				)
			)
			->control(
				'category',
				'select',
				__( 'Category (posts)', 'hosturia-builder' ),
				array(
					'default' => '',
					'options' => self::categories(),
				)
			)
			->control(
				'number',
				'number',
				__( 'Number of posts', 'hosturia-builder' ),
				array(
					'default' => 6,
					'min'     => 1,
					'max'     => self::MAX_POSTS,
					'dynamic' => false,
				)
			)
			->control(
				'orderby',
				'select',
				__( 'Order by', 'hosturia-builder' ),
				array(
					'default' => 'date',
					'options' => array(
						'date'          => __( 'Newest first', 'hosturia-builder' ),
						'title'         => __( 'Title (A to Z)', 'hosturia-builder' ),
						'comment_count' => __( 'Most comments', 'hosturia-builder' ),
						'rand'          => __( 'Random', 'hosturia-builder' ),
					),
				)
			)
			->control( 'exclude_current', 'toggle', __( 'Leave out the post being viewed', 'hosturia-builder' ), array( 'default' => true ) );
		PostCards::controls( $c );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return PostCards::template();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	protected function prepare_data( array $data ): array {
		$type     = (string) ( $data['post_type'] ?? 'post' );
		$type     = array_key_exists( $type, self::post_types() ) ? $type : 'post';
		$paginate = ! empty( $data['show_pagination'] );
		$param    = 'hbp-' . preg_replace( '/[^a-z0-9]/', '', (string) ( $data['_node'] ?? '' ) );
		$page     = $paginate && isset( $_GET[ $param ] ) ? max( 1, absint( $_GET[ $param ] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page number.

		$args = array(
			'post_type'           => $type,
			'post_status'         => 'publish',
			'posts_per_page'      => max( 1, min( self::MAX_POSTS, (int) ( $data['number'] ?? 6 ) ) ),
			'paged'               => $page,
			'orderby'             => in_array( $data['orderby'] ?? '', array( 'date', 'title', 'comment_count', 'rand' ), true ) ? $data['orderby'] : 'date',
			'order'               => 'title' === ( $data['orderby'] ?? '' ) ? 'ASC' : 'DESC',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => ! $paginate,
			'has_password'        => false,
		);
		if ( 'post' === $type && '' !== (string) ( $data['category'] ?? '' ) ) {
			$args['cat'] = absint( $data['category'] );
		}
		if ( ! empty( $data['exclude_current'] ) && is_singular() ) {
			$args['post__not_in'] = array( (int) get_queried_object_id() ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- One id, small query.
		}

		/**
		 * Change the query of a Posts widget.
		 *
		 * @param array<string, mixed> $args Query arguments.
		 * @param array<string, mixed> $data Widget settings.
		 */
		$args = (array) apply_filters( 'hosturia_builder/posts/query_args', $args, $data );

		// Whatever a filter changed, visitors only get public, published, unprotected posts.
		$args['post_status']  = 'publish';
		$args['has_password'] = false;
		$args['post_type']    = array_values( array_filter( (array) ( $args['post_type'] ?? $type ), 'is_post_type_viewable' ) );
		$args['post_type']    = array() === $args['post_type'] ? $type : $args['post_type'];

		$query = new \WP_Query( $args );

		$data['posts'] = PostCards::posts( (array) $query->posts, (int) ( $data['excerpt_length'] ?? 20 ) );
		$data['pages'] = $paginate ? PostCards::pages( (int) $query->max_num_pages, $page, static fn( int $n ): string => add_query_arg( $param, 1 === $n ? false : $n ) ) : array();

		return $data;
	}

	/**
	 * Public content types that have pages of their own.
	 *
	 * @return array<string, string>
	 */
	private static function post_types(): array {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $name => $type ) {
			if ( 'attachment' !== $name ) {
				$types[ $name ] = (string) $type->labels->singular_name;
			}
		}

		return $types;
	}

	/**
	 * Post categories (first 100), with "All" first.
	 *
	 * @return array<string, string>
	 */
	private static function categories(): array {
		$choices = array( '' => __( 'All', 'hosturia-builder' ) );
		$terms   = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'number'     => 100,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$choices[ (string) $term->term_id ] = $term->name;
		}

		return $choices;
	}
}
