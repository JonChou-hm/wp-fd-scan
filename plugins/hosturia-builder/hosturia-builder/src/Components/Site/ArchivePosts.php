<?php
/**
 * Archive posts widget.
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
 * The posts of the current archive or search, as cards, with pagination
 * links. It reads WordPress's main query (never runs its own), so paging,
 * SEO plugins and caching behave as with any theme. Used in Archive and
 * Search templates.
 */
final class ArchivePosts extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'archive-posts';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Archive posts', 'hosturia-builder' );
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
		return array( 'posts', 'blog', 'archive', 'grid', 'search results' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_data_source(): string {
		return 'preview';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' );
		PostCards::controls( $c );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return PostCards::template();
	}

	/**
	 * Posts and page links of the main query.
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	protected function prepare_data( array $data ): array {
		global $wp_query;

		$data['posts'] = array();
		$data['pages'] = array();
		if ( ! $wp_query instanceof \WP_Query ) {
			return $data;
		}

		$data['posts'] = PostCards::posts( (array) $wp_query->posts, (int) ( $data['excerpt_length'] ?? 20 ) );
		$data['pages'] = PostCards::pages( (int) $wp_query->max_num_pages, max( 1, (int) get_query_var( 'paged' ) ), static fn( int $n ): string => (string) get_pagenum_link( $n ) );

		return $data;
	}
}
