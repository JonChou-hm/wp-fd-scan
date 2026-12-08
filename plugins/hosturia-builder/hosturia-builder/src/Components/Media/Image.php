<?php
/**
 * Image widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Media;

use Hosturia\Builder\Rendering\RenderContext;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;

defined( 'ABSPATH' ) || exit;

/**
 * Media library images get srcset, sizes, width and height from WordPress.
 * The first image on the page loads eagerly with fetchpriority="high"
 * (likely the LCP image); every other image is lazy.
 */
final class Image extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'image';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Image', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'image';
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
		return array( 'photo', 'picture', 'media' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:h-auto', 'tw:max-w-full' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'image', __( 'Image', 'hosturia-builder' ) )
			->control( 'image', 'image', __( 'Image', 'hosturia-builder' ) )
			->control(
				'size',
				'select',
				__( 'Image size', 'hosturia-builder' ),
				array(
					'default' => 'large',
					'options' => array(
						'thumbnail'    => __( 'Thumbnail', 'hosturia-builder' ),
						'medium'       => __( 'Medium', 'hosturia-builder' ),
						'medium_large' => __( 'Medium large', 'hosturia-builder' ),
						'large'        => __( 'Large', 'hosturia-builder' ),
						'full'         => __( 'Full', 'hosturia-builder' ),
					),
				)
			)
			->control( 'alt', 'text', __( 'Alternative text', 'hosturia-builder' ), array( 'placeholder' => __( 'Uses the media library text when empty', 'hosturia-builder' ) ) );

		$c->tab( 'style' )
			->section( 'image_style', __( 'Image', 'hosturia-builder' ) )
			->control(
				'width',
				'select',
				__( 'Width', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => 'full' ),
					'options'    => array(
						'auto' => __( 'Auto', 'hosturia-builder' ),
						'full' => '100%',
						'3/4'  => '75%',
						'1/2'  => '50%',
						'1/3'  => '33%',
						'1/4'  => '25%',
					),
					'classes'    => 'w-{value}',
					'responsive' => true,
				)
			)
			->control(
				'aspect',
				'select',
				__( 'Aspect ratio', 'hosturia-builder' ),
				array(
					'options' => array(
						'auto'   => __( 'Original', 'hosturia-builder' ),
						'square' => '1:1',
						'video'  => '16:9',
						'[4/3]'  => '4:3',
						'[3/4]'  => '3:4',
					),
					'classes' => 'aspect-{value}',
				)
			)
			->control(
				'fit',
				'select',
				__( 'Fit', 'hosturia-builder' ),
				array(
					'options' => array(
						'cover'   => __( 'Cover', 'hosturia-builder' ),
						'contain' => __( 'Contain', 'hosturia-builder' ),
					),
					'classes' => 'object-{value}',
				)
			)
			->control(
				'radius',
				'select',
				__( 'Corner radius', 'hosturia-builder' ),
				array(
					'options' => StyleOptions::radius(),
					'classes' => 'rounded-{value}',
				)
			);
	}

	/**
	 * Used by the editor, and on the front end for external (non-library) images.
	 */
	public function get_template(): string {
		return '{{#if image.url}}<img {{@attrs}} src="{{ image.url | url }}" alt="{{#if alt}}{{ alt | attr }}{{else}}{{ image.alt | attr }}{{/if}}"{{#if image.width}} width="{{ image.width | attr }}" height="{{ image.height | attr }}"{{/if}} decoding="async">{{/if}}';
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
		$image = is_array( $data['image'] ?? null ) ? $data['image'] : array();
		$id    = (int) ( $image['id'] ?? 0 );
		$url   = (string) ( $image['url'] ?? '' );

		if ( 0 === $id && '' === $url ) {
			return '';
		}

		$priority = $context->claim_image()
			? array(
				'loading'       => 'eager',
				'fetchpriority' => 'high',
			)
			: array( 'loading' => 'lazy' );

		if ( 0 === $id ) {
			return parent::render( $data, $attributes + $priority, $children, $context, $targets );
		}

		$attr = array_filter( $attributes + $priority + array( 'decoding' => 'async' ), static fn( string $v ): bool => '' !== $v );
		// Keep only our classes, not WordPress' "attachment-large size-large".
		$attr['class'] = $attributes['class'] ?? '';

		// Without an alt override WordPress uses the media library text.
		$alt = (string) ( $data['alt'] ?? '' );
		if ( '' !== $alt ) {
			$attr['alt'] = $alt;
		}

		return wp_get_attachment_image( $id, (string) ( $data['size'] ?? 'large' ), false, $attr );
	}
}
