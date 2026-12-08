<?php
/**
 * Breadcrumbs widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Site;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\CommonControls;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * "Home › Blog › Post title". When Yoast SEO or Rank Math is active their
 * breadcrumbs are used (they also print the matching structured data);
 * otherwise a simple accessible trail is built from the current page.
 */
final class Breadcrumbs extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'breadcrumbs';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Breadcrumbs', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'chevron-right';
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
		return array( 'breadcrumbs', 'navigation', 'seo', 'path' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_data_source(): string {
		return 'preview';
	}

	/**
	 * {@inheritDoc}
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
			->section( 'content', __( 'Breadcrumbs', 'hosturia-builder' ) )
			->control( 'home_label', 'text', __( 'Home label', 'hosturia-builder' ), array( 'default' => __( 'Home', 'hosturia-builder' ) ) )
			->control(
				'separator',
				'select',
				__( 'Separator', 'hosturia-builder' ),
				array(
					'default' => 'chevron',
					'options' => array(
						'chevron' => '›',
						'slash'   => '/',
						'dot'     => '•',
					),
				)
			)
			->control( 'use_seo_plugin', 'toggle', __( 'Use the SEO plugin\'s breadcrumbs when available', 'hosturia-builder' ), array( 'default' => true ) );

		$c->tab( 'style' )->section( 'style', __( 'Style', 'hosturia-builder' ) );
		CommonControls::alignment( $c );
		CommonControls::text( $c, 'link', __( 'Link', 'hosturia-builder' ), 'primary' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '{{#if seo_html}}<div {{@attrs}}>{{ seo_html | html }}</div>{{else}}{{#if items}}<nav {{@attrs}} aria-label="' . esc_attr__( 'Breadcrumbs', 'hosturia-builder' ) . '"><ol class="tw:m-0 tw:flex tw:list-none tw:flex-wrap tw:items-center tw:gap-2 tw:p-0">'
			. '{{#each items}}<li class="tw:inline-flex tw:items-center tw:gap-2">{{#if @index}}<span class="tw:opacity-60" aria-hidden="true">{{ sep }}</span>{{/if}}'
			. '{{#if url}}<a class="tw:no-underline {{@class:link}}" href="{{ url | url }}">{{ label }}</a>{{else}}<span aria-current="page">{{ label }}</span>{{/if}}</li>{{/each}}'
			. '</ol></nav>{{/if}}{{/if}}';
	}

	/**
	 * The trail for the current page (or the SEO plugin's breadcrumbs).
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	protected function prepare_data( array $data ): array {
		$data['seo_html'] = empty( $data['use_seo_plugin'] ) ? '' : self::seo_plugin_html();
		$data['items']    = '' === $data['seo_html'] ? $this->trail( (string) ( $data['home_label'] ?? '' ) ) : array();
		$separator        = array(
			'chevron' => is_rtl() ? '‹' : '›',
			'slash'   => '/',
			'dot'     => '•',
		);
		$data['sep']      = $separator[ (string) ( $data['separator'] ?? 'chevron' ) ] ?? '›';

		return $data;
	}

	/**
	 * Breadcrumbs from Yoast SEO or Rank Math, or ''.
	 */
	private static function seo_plugin_html(): string {
		if ( function_exists( 'yoast_breadcrumb' ) ) {
			return (string) yoast_breadcrumb( '<nav class="hb-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumbs', 'hosturia-builder' ) . '">', '</nav>', false );
		}
		if ( function_exists( 'rank_math_get_breadcrumbs' ) ) {
			return (string) rank_math_get_breadcrumbs();
		}

		return '';
	}

	/**
	 * Our own trail: home, parents, current page (no link).
	 *
	 * @param string $home_label Home label.
	 * @return array<int, array{label: string, url: string}>
	 */
	private function trail( string $home_label ): array {
		$items = array( self::item( '' === $home_label ? __( 'Home', 'hosturia-builder' ) : $home_label, home_url( '/' ) ) );

		if ( is_front_page() ) {
			return $items;
		}

		$object = get_queried_object();

		if ( is_singular() && $object instanceof \WP_Post ) {
			$items   = array_merge( $items, $this->post_parents( $object ) );
			$items[] = self::item( get_the_title( $object ), '' );
		} elseif ( ( is_category() || is_tag() || is_tax() ) && $object instanceof \WP_Term ) {
			foreach ( array_reverse( get_ancestors( $object->term_id, $object->taxonomy, 'taxonomy' ) ) as $ancestor ) {
				$term    = get_term( (int) $ancestor, $object->taxonomy );
				$link    = $term instanceof \WP_Term ? get_term_link( $term ) : '';
				$items[] = $term instanceof \WP_Term ? self::item( $term->name, is_wp_error( $link ) ? '' : (string) $link ) : null;
			}
			$items[] = self::item( $object->name, '' );
		} elseif ( is_search() ) {
			/* translators: %s: search words. */
			$items[] = self::item( sprintf( __( 'Search results for "%s"', 'hosturia-builder' ), get_search_query( false ) ), '' );
		} elseif ( is_404() ) {
			$items[] = self::item( __( 'Page not found', 'hosturia-builder' ), '' );
		} elseif ( is_archive() ) {
			$items[] = self::item( wp_strip_all_tags( get_the_archive_title() ), '' );
		} elseif ( is_home() ) {
			$items[] = self::item( get_the_title( (int) get_option( 'page_for_posts' ) ), '' );
		}

		return array_values( array_filter( $items ) );
	}

	/**
	 * Parents of a post: page ancestors, the blog page and first category
	 * for posts, the archive (or shop) for other content types.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<int, array{label: string, url: string}>
	 */
	private function post_parents( \WP_Post $post ): array {
		$items = array();

		if ( is_post_type_hierarchical( $post->post_type ) ) {
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $ancestor ) {
				// A private or draft parent stays hidden from visitors who may not read it.
				if ( 'publish' !== get_post_status( $ancestor ) && ! current_user_can( 'read_post', $ancestor ) ) {
					continue;
				}
				$items[] = self::item( get_the_title( $ancestor ), (string) get_permalink( $ancestor ) );
			}
			return $items;
		}

		if ( 'post' === $post->post_type ) {
			$blog = (int) get_option( 'page_for_posts' );
			if ( $blog > 0 ) {
				$items[] = self::item( get_the_title( $blog ), (string) get_permalink( $blog ) );
			}
			$categories = get_the_category( $post->ID );
			if ( array() !== $categories ) {
				$items[] = self::item( $categories[0]->name, (string) get_category_link( $categories[0] ) );
			}
			return $items;
		}

		$archive = get_post_type_archive_link( $post->post_type );
		$type    = get_post_type_object( $post->post_type );
		if ( is_string( $archive ) && $type ) {
			$items[] = self::item( (string) $type->labels->name, $archive );
		}

		return $items;
	}

	/**
	 * One trail item.
	 *
	 * @param string $label Label.
	 * @param string $url   URL ('' for the current page).
	 * @return array{label: string, url: string}
	 */
	private static function item( string $label, string $url ): array {
		return array(
			'label' => wp_strip_all_tags( $label ),
			'url'   => $url,
		);
	}
}
