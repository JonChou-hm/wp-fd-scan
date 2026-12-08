<?php
/**
 * Post cards shared by post list widgets.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rendering;

use Hosturia\Builder\Widgets\CommonControls;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;

defined( 'ABSPATH' ) || exit;

/**
 * One card design for every widget that lists posts (Posts and Archive
 * posts): the card controls, the template, the data of a
 * post and numbered page links.
 */
final class PostCards {

	private const PAGE_WINDOW = 2;

	/**
	 * Card controls: layout, parts to show, style.
	 *
	 * @param ControlsBuilder $c Builder (on the content tab).
	 */
	public static function controls( ControlsBuilder $c ): void {
		$c->section( 'cards_layout', __( 'Cards', 'hosturia-builder' ) )
			->control(
				'columns',
				'select',
				__( 'Columns', 'hosturia-builder' ),
				array(
					'default'    => array(
						'desktop' => '3',
						'tablet'  => '2',
						'mobile'  => '1',
					),
					'options'    => array_combine( array( '1', '2', '3', '4' ), array( '1', '2', '3', '4' ) ),
					'classes'    => 'grid-cols-{value}',
					'responsive' => true,
					'target'     => 'grid',
				)
			)
			->control( 'show_image', 'toggle', __( 'Show the featured image', 'hosturia-builder' ), array( 'default' => true ) )
			->control( 'show_date', 'toggle', __( 'Show the date', 'hosturia-builder' ), array( 'default' => true ) )
			->control( 'show_author', 'toggle', __( 'Show the author', 'hosturia-builder' ) )
			->control( 'show_excerpt', 'toggle', __( 'Show the excerpt', 'hosturia-builder' ), array( 'default' => true ) )
			->control(
				'excerpt_length',
				'number',
				__( 'Excerpt length (words)', 'hosturia-builder' ),
				array(
					'default' => 20,
					'min'     => 5,
					'max'     => 100,
					'dynamic' => false,
				)
			)
			->control( 'read_more', 'text', __( 'Read more text (empty: hidden)', 'hosturia-builder' ) )
			->control( 'show_pagination', 'toggle', __( 'Show page links', 'hosturia-builder' ), array( 'default' => true ) )
			->control( 'empty_message', 'text', __( 'Message when there are no posts', 'hosturia-builder' ), array( 'default' => __( 'Nothing was found.', 'hosturia-builder' ) ) );
		CommonControls::title_tag( $c, 'h2' );

		$c->tab( 'style' )
			->section( 'cards', __( 'Cards', 'hosturia-builder' ) )
			->control(
				'gap',
				'select',
				__( 'Gap', 'hosturia-builder' ),
				array(
					'default' => '8',
					'options' => StyleOptions::spacing(),
					'classes' => 'gap-{value}',
					'target'  => 'grid',
				)
			)
			->control(
				'ratio',
				'select',
				__( 'Image aspect ratio', 'hosturia-builder' ),
				array(
					'default' => 'video',
					'options' => array(
						'square' => '1:1',
						'video'  => '16:9',
						'[4/3]'  => '4:3',
					),
					'classes' => 'aspect-{value}',
					'target'  => 'media',
				)
			)
			->control(
				'radius',
				'select',
				__( 'Corner radius', 'hosturia-builder' ),
				array(
					'default' => 'xl',
					'options' => StyleOptions::radius(),
					'classes' => 'rounded-{value}',
					'target'  => 'media',
				)
			);
		CommonControls::text( $c, 'title', __( 'Title', 'hosturia-builder' ) );
		CommonControls::text( $c, 'excerpt', __( 'Excerpt', 'hosturia-builder' ), 'muted' );
	}

	/**
	 * Template of the cards, the page links and the empty message.
	 */
	public static function template(): string {
		return '<div {{@attrs}}>{{#if posts}}<div class="tw:grid {{@class:grid}}">{{#each posts}}<article class="tw:flex tw:flex-col tw:gap-3">'
			. '{{#if show_image}}{{#if image.url}}<a class="tw:block tw:overflow-hidden {{@class:media}}" href="{{ url | url }}" tabindex="-1" aria-hidden="true">{{ image | image:medium_large }}</a>{{/if}}{{/if}}'
			. '{{#if show_date}}<time class="tw:text-sm tw:text-muted" datetime="{{ datetime | attr }}">{{ date }}</time>{{/if}}'
			. '<{{ title_tag }} class="tw:m-0 tw:text-xl tw:font-semibold {{@class:title}}"><a class="tw:text-inherit tw:no-underline tw:hover:underline" href="{{ url | url }}">{{ title }}</a></{{ title_tag }}>'
			. '{{#if show_author}}<p class="tw:m-0 tw:text-sm tw:text-muted">{{ author }}</p>{{/if}}'
			. '{{#if show_excerpt}}{{#if excerpt}}<p class="tw:m-0 tw:leading-relaxed {{@class:excerpt}}">{{ excerpt }}</p>{{/if}}{{/if}}'
			. '{{#if read_more}}<a class="tw:mt-auto tw:font-semibold tw:text-primary tw:no-underline tw:hover:underline" href="{{ url | url }}">{{ read_more }}<span class="tw:sr-only">: {{ title }}</span></a>{{/if}}'
			. '</article>{{/each}}</div>'
			. '{{#if show_pagination}}{{#if pages}}<nav class="tw:mt-10" aria-label="' . esc_attr__( 'Pages', 'hosturia-builder' ) . '"><ul class="tw:m-0 tw:flex tw:list-none tw:flex-wrap tw:justify-center tw:gap-2 tw:p-0">{{#each pages}}<li>'
			. '{{#if current}}<span class="tw:inline-flex tw:min-w-10 tw:justify-center tw:rounded-lg tw:bg-primary tw:px-3 tw:py-2 tw:text-background" aria-current="page">{{ label }}</span>'
			. '{{else}}{{#if url}}<a class="tw:inline-flex tw:min-w-10 tw:justify-center tw:rounded-lg tw:border tw:border-surface tw:px-3 tw:py-2 tw:text-inherit tw:no-underline tw:hover:border-primary" href="{{ url | url }}">{{ label }}</a>{{else}}<span class="tw:px-2 tw:py-2" aria-hidden="true">…</span>{{/if}}{{/if}}'
			. '</li>{{/each}}</ul></nav>{{/if}}{{/if}}'
			. '{{else}}<p>{{ empty_message }}</p>{{/if}}</div>';
	}

	/**
	 * Card data of posts.
	 *
	 * @param array<int, mixed> $posts  Posts.
	 * @param int               $length Excerpt length in words.
	 * @return array<int, array<string, mixed>>
	 */
	public static function posts( array $posts, int $length ): array {
		$length = max( 5, min( 100, $length ) );
		$cards  = array();

		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$cards[] = array(
				'title'    => get_the_title( $post ),
				'url'      => (string) get_permalink( $post ),
				'date'     => (string) get_the_date( '', $post ),
				'datetime' => (string) get_the_date( 'c', $post ),
				'author'   => (string) get_the_author_meta( 'display_name', (int) $post->post_author ),
				'excerpt'  => post_password_required( $post ) ? '' : wp_trim_words( get_the_excerpt( $post ), $length ),
				'image'    => self::image( (int) get_post_thumbnail_id( $post ) ),
			);
		}

		return $cards;
	}

	/**
	 * Image value of an attachment (empty when none).
	 *
	 * @param int $id Attachment id.
	 * @return array<string, mixed>
	 */
	private static function image( int $id ): array {
		$src = $id > 0 ? wp_get_attachment_image_src( $id, 'medium_large' ) : false;

		return is_array( $src ) ? array(
			'id'     => $id,
			'url'    => (string) $src[0],
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
		) : array();
	}

	/**
	 * Numbered page links: first, last and two around the current page.
	 *
	 * @param int      $total   Number of pages.
	 * @param int      $current Current page.
	 * @param callable $url     Returns the URL of a page number.
	 * @return array<int, array<string, mixed>>
	 */
	public static function pages( int $total, int $current, callable $url ): array {
		if ( $total < 2 ) {
			return array();
		}

		$current = max( 1, min( $total, $current ) );
		$link    = static fn( string $label, int $number ): array => array(
			'label'   => $label,
			'url'     => $number === $current ? '' : (string) $url( $number ),
			'current' => $number === $current,
		);
		$pages   = array();
		$last    = 0;

		if ( $current > 1 ) {
			$pages[] = $link( __( 'Previous', 'hosturia-builder' ), $current - 1 );
		}
		for ( $n = 1; $n <= $total; $n++ ) {
			if ( 1 !== $n && $total !== $n && abs( $n - $current ) > self::PAGE_WINDOW ) {
				continue;
			}
			if ( $n - $last > 1 ) {
				$pages[] = array(
					'label'   => '…',
					'url'     => '',
					'current' => false,
				);
			}
			$pages[] = $link( number_format_i18n( $n ), $n );
			$last    = $n;
		}
		if ( $current < $total ) {
			$pages[] = $link( __( 'Next', 'hosturia-builder' ), $current + 1 );
		}

		return $pages;
	}
}
