<?php
/**
 * Video lightbox widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Media;

use Hosturia\Builder\Rendering\HtmlAttributes;
use Hosturia\Builder\Rendering\RenderContext;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;
use Hosturia\Builder\Widgets\TemplateEngine;

defined( 'ABSPATH' ) || exit;

/**
 * A picture with a play button that opens a YouTube (nocookie) or Vimeo
 * video in a dialog. Nothing from YouTube or Vimeo loads until the visitor
 * clicks: the player is created then (video-lightbox.js) and removed on
 * close. Without JavaScript the link opens the video's page.
 */
final class VideoLightbox extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'video-lightbox';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Video lightbox', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'circle-play';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'media';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'video', 'lightbox', 'popup', 'youtube', 'vimeo', 'play' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-video-lightbox' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return 'video-lightbox';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'video', __( 'Video', 'hosturia-builder' ) )
			->control(
				'url',
				'text',
				__( 'YouTube or Vimeo link', 'hosturia-builder' ),
				array(
					'default'     => '',
					'placeholder' => 'https://www.youtube.com/watch?v=…',
				)
			)
			->control( 'image', 'image', __( 'Cover picture (optional for YouTube)', 'hosturia-builder' ) )
			->control( 'title', 'text', __( 'Video title (for screen readers)', 'hosturia-builder' ), array( 'default' => __( 'Watch the video', 'hosturia-builder' ) ) );

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'ratio',
				'select',
				__( 'Shape', 'hosturia-builder' ),
				array(
					'default' => 'video',
					'options' => array(
						'video'  => '16:9',
						'[4/3]'  => '4:3',
						'square' => '1:1',
					),
					'classes' => 'aspect-{value}',
					'target'  => 'cover',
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
				)
			)
			->control(
				'play_color',
				'color',
				__( 'Play button color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'css_var' => '--hb-play',
				)
			);
	}

	/**
	 * Editor preview: the cover (or a dark box) with the play button; the
	 * editor never loads players.
	 */
	public function get_template(): string {
		return '<div {{@attrs}}><a href="#" class="tw:block tw:overflow-hidden tw:bg-text {{@class:cover}}" aria-label="{{ title | attr }}">{{#if image.url}}{{ image | image:large }}{{/if}}<span data-play aria-hidden="true"></span></a></div>';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed>  $data       Settings.
	 * @param array<string, string> $attributes Root attributes.
	 * @param string                $children   Child HTML.
	 * @param RenderContext         $context    Render context.
	 * @param array<string, string> $targets    Inner element classes.
	 */
	public function render( array $data, array $attributes, string $children, RenderContext $context, array $targets = array() ): string {
		$url   = (string) ( $data['url'] ?? '' );
		$video = Video::parse( $url );
		if ( null === $video ) {
			return '';
		}

		$title = (string) ( $data['title'] ?? '' );
		$image = (array) ( $data['image'] ?? array() );
		$cover = ! empty( $image['url'] )
			? TemplateEngine::image( $image, 'large' )
			: ( '' !== $video['thumbnail'] ? '<img class="tw:block tw:h-full tw:w-full tw:object-cover" src="' . esc_url( $video['thumbnail'] ) . '" alt="" width="480" height="360" loading="lazy" decoding="async">' : '' );

		$attributes['data-hb-video'] = '1';
		$attributes['data-player']   = $video['player'];

		return '<div ' . HtmlAttributes::build( $attributes ) . '>'
			. '<a href="' . esc_url( $url ) . '" class="tw:block tw:overflow-hidden tw:bg-text ' . esc_attr( $targets['cover'] ?? '' ) . '" data-hb-video-open aria-label="' . esc_attr( $title ) . '" aria-haspopup="dialog">'
			. $cover . '<span data-play aria-hidden="true"></span></a>'
			. '<dialog aria-label="' . esc_attr( $title ) . '"><button type="button" data-hb-video-close aria-label="' . esc_attr__( 'Close the video', 'hosturia-builder' ) . '">×</button><div data-frame></div></dialog>'
			. '</div>';
	}
}
