<?php
/**
 * Testimonial widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\General;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\CommonControls;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A client quote with photo, name and role, as a semantic <figure>.
 */
final class Testimonial extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'testimonial';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Testimonial', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'quote';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'general';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'review', 'quote', 'client' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:m-0' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Testimonial', 'hosturia-builder' ) )
			->control(
				'content',
				'textarea',
				__( 'Quote', 'hosturia-builder' ),
				array( 'default' => __( 'The best service we have used. Fast, friendly and always available.', 'hosturia-builder' ) )
			)
			->control( 'image', 'image', __( 'Photo', 'hosturia-builder' ) )
			->control(
				'name',
				'text',
				__( 'Name', 'hosturia-builder' ),
				array(
					'default' => __( 'Sara Ahmed', 'hosturia-builder' ),
					'inline'  => true,
				)
			)
			->control( 'role', 'text', __( 'Role', 'hosturia-builder' ), array( 'default' => __( 'Founder, Studio', 'hosturia-builder' ) ) )
			->control(
				'rating',
				'number',
				__( 'Rating (0-5, empty to hide)', 'hosturia-builder' ),
				array(
					'min'     => 0,
					'max'     => 5,
					'step'    => 0.5,
					'css_var' => '--hb-rating',
				)
			);

		$c->tab( 'style' )->section( 'style', __( 'Style', 'hosturia-builder' ) );
		CommonControls::alignment( $c, 'start' );
		CommonControls::text( $c, 'content', __( 'Quote', 'hosturia-builder' ) );
		CommonControls::text( $c, 'name', __( 'Name', 'hosturia-builder' ) );
		CommonControls::text( $c, 'role', __( 'Role', 'hosturia-builder' ), 'muted' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<figure {{@attrs}}>{{#if rating}}<div class="tw:mb-3"><span class="tw:hb-stars tw:text-lg tw:leading-none" aria-hidden="true">★★★★★</span><span class="tw:sr-only">{{ rating }} / 5</span></div>{{/if}}'
					. '<blockquote class="tw:m-0 tw:text-lg tw:leading-relaxed {{@class:content}}"><p class="tw:m-0">{{ content }}</p></blockquote>'
					. '<figcaption class="tw:mt-5 tw:inline-flex tw:items-center tw:gap-3">{{#if image.url}}<span class="tw:block tw:size-12 tw:shrink-0 tw:overflow-hidden tw:rounded-full">{{ image | image:thumbnail }}</span>{{/if}}'
					. '<span class="tw:flex tw:flex-col tw:text-start"><span class="tw:font-semibold {{@class:name}}">{{ name }}</span>{{#if role}}<span class="tw:text-sm {{@class:role}}">{{ role }}</span>{{/if}}</span></figcaption></figure>';
	}
}
