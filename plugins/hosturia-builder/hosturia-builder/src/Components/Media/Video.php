<?php
/**
 * Video widget.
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

defined( 'ABSPATH' ) || exit;

/**
 * YouTube and Vimeo without loading the player up front.
 *
 * YouTube: a thumbnail link; a tiny script (video.js) swaps in the real
 * player (about 1 MB of JavaScript) only after the visitor clicks play.
 * Vimeo: a native lazy iframe.
 */
final class Video extends AbstractWidget {

	private const YOUTUBE = '~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~';
	private const VIMEO   = '~vimeo\.com/(?:video/)?(\d{6,12})~';

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'video';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Video', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'video';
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
		return array( 'youtube', 'vimeo', 'embed' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:block', 'tw:w-full', 'tw:border-0', 'tw:overflow-hidden' );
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
			->control( 'title', 'text', __( 'Title (for screen readers)', 'hosturia-builder' ), array( 'default' => __( 'Video', 'hosturia-builder' ) ) );

		$c->tab( 'style' )
			->section( 'frame', __( 'Frame', 'hosturia-builder' ) )
			->control(
				'aspect',
				'select',
				__( 'Aspect ratio', 'hosturia-builder' ),
				array(
					'default' => 'video',
					'options' => array(
						'video'  => '16:9',
						'[4/3]'  => '4:3',
						'square' => '1:1',
						'[9/16]' => '9:16',
					),
					'classes' => 'aspect-{value}',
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
			);
	}

	/**
	 * {@inheritDoc}
	 *
	 * The YouTube facade's click-to-play script.
	 */
	public function get_script(): string {
		return 'video';
	}

	/**
	 * Editor preview: a placeholder, so the editor never loads players.
	 */
	public function get_template(): string {
		return '<div {{@attrs}}><div class="tw:flex tw:size-full tw:items-center tw:justify-center tw:bg-text tw:text-background tw:text-sm"><span aria-hidden="true" class="tw:me-2 tw:text-2xl">▶</span>{{ title }}</div></div>';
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
		$title = (string) ( $data['title'] ?? '' );
		$video = self::parse( $url );

		if ( null === $video ) {
			return '';
		}

		return 'youtube' === $video['service'] ? $this->youtube( $video['id'], $title, $attributes ) : $this->iframe( $video['player'], $title, $attributes );
	}

	/**
	 * The service, id, player address (autoplays when opened) and thumbnail
	 * of a YouTube or Vimeo link, or null. Shared with the Video lightbox.
	 *
	 * @param string $url Video link.
	 * @return array{service: string, id: string, player: string, thumbnail: string}|null
	 */
	public static function parse( string $url ): ?array {
		if ( 1 === preg_match( self::YOUTUBE, $url, $match ) ) {
			return array(
				'service'   => 'youtube',
				'id'        => $match[1],
				'player'    => 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $match[1] ) . '?autoplay=1',
				'thumbnail' => 'https://i.ytimg.com/vi/' . rawurlencode( $match[1] ) . '/hqdefault.jpg',
			);
		}

		if ( 1 === preg_match( self::VIMEO, $url, $match ) ) {
			return array(
				'service'   => 'vimeo',
				'id'        => $match[1],
				'player'    => 'https://player.vimeo.com/video/' . $match[1] . '?dnt=1',
				'thumbnail' => '',
			);
		}

		return null;
	}

	/**
	 * YouTube facade: a link showing the video's thumbnail and a play badge.
	 * The video script swaps in the player (youtube-nocookie) on click, so the
	 * page loads no YouTube code until the visitor asks for it. Without
	 * JavaScript the link opens the video on YouTube.
	 *
	 * @param string                $id         Video id.
	 * @param string                $title      Accessible title.
	 * @param array<string, string> $attributes Root attributes.
	 */
	private function youtube( string $id, string $title, array $attributes ): string {
		$video = (array) self::parse( 'https://youtu.be/' . $id );
		$label = '' === $title ? __( 'Play video', 'hosturia-builder' ) : sprintf(
			/* translators: %s: video title. */
			__( 'Play video: %s', 'hosturia-builder' ),
			$title
		);

		$attributes['class']         = trim( ( $attributes['class'] ?? '' ) . ' tw:relative tw:bg-black tw:group' );
		$attributes['href']          = 'https://www.youtube.com/watch?v=' . rawurlencode( $id );
		$attributes['data-hb-video'] = 'youtube';
		$attributes['data-player']   = (string) $video['player'];
		$attributes['data-title']    = $title;
		$attributes['aria-label']    = $label;

		return '<a ' . HtmlAttributes::build( $attributes ) . '>'
			. '<img class="tw:size-full tw:object-cover" src="' . esc_url( (string) $video['thumbnail'] ) . '" alt="" loading="lazy" decoding="async" width="480" height="360">'
			. '<span class="tw:absolute tw:inset-0 tw:m-auto tw:flex tw:h-12 tw:w-17 tw:items-center tw:justify-center tw:rounded-2xl tw:bg-black/70 tw:text-2xl tw:text-white tw:group-hover:bg-red-600 tw:group-focus-visible:bg-red-600" aria-hidden="true">&#9654;</span>'
			. '</a>';
	}

	/**
	 * Plain lazy iframe.
	 *
	 * @param string                $src        Player URL.
	 * @param string                $title      Accessible title.
	 * @param array<string, string> $attributes Root attributes.
	 */
	private function iframe( string $src, string $title, array $attributes ): string {
		return '<iframe ' . HtmlAttributes::build( $attributes ) . ' src="' . esc_url( $src ) . '" title="' . esc_attr( $title ) . '"'
			. ' loading="lazy" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>';
	}
}
