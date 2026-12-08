<?php
/**
 * Star rating widget.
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
 * Five stars filled to the rating (halves allowed), drawn with CSS. The
 * rating is also written as text for screen readers.
 */
final class StarRating extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'star-rating';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Star rating', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'star';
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
		return array( 'rating', 'review', 'stars' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Rating', 'hosturia-builder' ) )
			->control(
				'rating',
				'number',
				__( 'Rating (0-5)', 'hosturia-builder' ),
				array(
					'default' => 5,
					'min'     => 0,
					'max'     => 5,
					'step'    => 0.5,
					'css_var' => '--hb-rating',
				)
			)
			->control( 'title', 'text', __( 'Title', 'hosturia-builder' ) );

		$c->tab( 'style' )
			->section( 'style', __( 'Stars', 'hosturia-builder' ) )
			->control(
				'star_color',
				'color',
				__( 'Star color', 'hosturia-builder' ),
				array(
					'default' => '#f59e0b',
					'css_var' => '--hb-star-on',
				)
			)
			->control(
				'empty_color',
				'color',
				__( 'Empty star color', 'hosturia-builder' ),
				array(
					// Empty: a soft shade of the muted site color, so it suits light and dark pages.
					'default' => null,
					'css_var' => '--hb-star-off',
				)
			)
			->control(
				'size',
				'select',
				__( 'Size', 'hosturia-builder' ),
				array(
					'default'   => 'md',
					'options'   => array(
						'sm' => 'S',
						'md' => 'M',
						'lg' => 'L',
					),
					'class_map' => array(
						'sm' => 'text-base',
						'md' => 'text-2xl',
						'lg' => 'text-4xl',
					),
					'target'    => 'stars',
				)
			);
		CommonControls::alignment( $c );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}}>{{#if title}}<span class="tw:me-2">{{ title }}</span>{{/if}}<span class="tw:hb-stars tw:leading-none {{@class:stars}}" aria-hidden="true">★★★★★</span>'
					. '<span class="tw:sr-only">{{ rating }} / 5</span></div>';
	}
}
