<?php
/**
 * Flip box widget.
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
 * A card with a front and a back that turns over on hover or keyboard
 * focus. CSS only (no script); visitors who prefer reduced motion see the
 * back at once, without the 3D turn.
 */
final class FlipBox extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'flip-box';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Flip box', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'refresh-cw';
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
		return array( 'flip', 'card', 'hover', 'rotate' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:group', 'tw:block', 'tw:perspective-[1200px]', 'tw:focus-visible:outline-2', 'tw:focus-visible:outline-offset-4' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'front', __( 'Front', 'hosturia-builder' ) )
			->control( 'icon', 'icon', __( 'Icon', 'hosturia-builder' ), array( 'default' => 'rocket' ) )
			->control(
				'title',
				'text',
				__( 'Title', 'hosturia-builder' ),
				array( 'default' => __( 'Fast websites', 'hosturia-builder' ) )
			)
			->control(
				'description',
				'textarea',
				__( 'Text', 'hosturia-builder' ),
				array( 'default' => __( 'Hover or focus this card to see the back.', 'hosturia-builder' ) )
			)
			->section( 'back', __( 'Back', 'hosturia-builder' ) )
			->control(
				'back_title',
				'text',
				__( 'Title', 'hosturia-builder' ),
				array( 'default' => __( 'Ready in minutes', 'hosturia-builder' ) )
			)
			->control(
				'back_description',
				'textarea',
				__( 'Text', 'hosturia-builder' ),
				array( 'default' => __( 'Tell visitors more and invite them to take the next step.', 'hosturia-builder' ) )
			)
			->control(
				'button_text',
				'text',
				__( 'Button text', 'hosturia-builder' ),
				array( 'default' => __( 'Learn more', 'hosturia-builder' ) )
			)
			->control( 'button_link', 'link', __( 'Button link', 'hosturia-builder' ), array( 'default' => array( 'url' => '#' ) ) );

		$c->tab( 'style' )
			->section( 'box', __( 'Box', 'hosturia-builder' ) )
			->control( 'vertical', 'toggle', __( 'Flip vertically', 'hosturia-builder' ) )
			->control(
				'height',
				'select',
				__( 'Height', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => 'md' ),
					'options'    => array(
						'sm' => 'S',
						'md' => 'M',
						'lg' => 'L',
					),
					'class_map'  => array(
						'sm' => 'h-56',
						'md' => 'h-72',
						'lg' => 'h-96',
					),
					'responsive' => true,
				)
			)
			->control(
				'radius',
				'select',
				__( 'Corner radius', 'hosturia-builder' ),
				array(
					'default' => '2xl',
					'options' => array_combine( array( 'none', 'md', 'lg', 'xl', '2xl', '3xl' ), array( 'none', 'md', 'lg', 'xl', '2xl', '3xl' ) ),
					'classes' => 'rounded-{value}',
					'target'  => 'face',
				)
			)
			->section( 'front_style', __( 'Front', 'hosturia-builder' ) )
			->control(
				'front_background',
				'color',
				__( 'Background', 'hosturia-builder' ),
				array(
					'default' => 'surface',
					'classes' => 'bg-{value}',
					'target'  => 'front',
				)
			);
		CommonControls::icon( $c, 'lg' );
		CommonControls::text( $c, 'title', __( 'Title', 'hosturia-builder' ) );
		CommonControls::text( $c, 'description', __( 'Text', 'hosturia-builder' ), 'muted' );
		$c->section( 'back_style', __( 'Back', 'hosturia-builder' ) )
			->control(
				'back_background',
				'color',
				__( 'Background', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'bg-{value}',
					'target'  => 'back',
				)
			)
			->control(
				'back_color',
				'color',
				__( 'Text color', 'hosturia-builder' ),
				array(
					'default' => 'background',
					'classes' => 'text-{value}',
					'target'  => 'back',
				)
			)
			->control(
				'button_background',
				'color',
				__( 'Button background', 'hosturia-builder' ),
				array(
					'default' => 'background',
					'classes' => 'bg-{value}',
					'target'  => 'button',
				)
			)
			->control(
				'button_color',
				'color',
				__( 'Button text color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'text-{value}',
					'target'  => 'button',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 *
	 * The root is focusable so keyboard users turn the card too; the back
	 * stays readable to screen readers on both sides.
	 */
	public function get_template(): string {
		$face = 'tw:absolute tw:inset-0 tw:flex tw:flex-col tw:items-center tw:justify-center tw:gap-3 tw:overflow-hidden tw:p-8 tw:text-center tw:backface-hidden {{@class:face}}';

		return '<div {{@attrs}} tabindex="0">'
			. '<div class="tw:relative tw:size-full tw:transition-transform tw:duration-700 tw:transform-3d tw:motion-reduce:duration-0 {{#if vertical}}tw:group-hover:rotate-x-180 tw:group-focus-within:rotate-x-180{{else}}tw:group-hover:rotate-y-180 tw:group-focus-within:rotate-y-180{{/if}}">'
			. '<div class="' . $face . ' {{@class:front}}">'
			. '{{#if icon}}<span class="tw:inline-flex {{@class:icon}}">{{ icon | icon }}</span>{{/if}}'
			. '{{#if title}}<h3 class="tw:m-0 tw:text-xl tw:font-semibold {{@class:title}}">{{ title }}</h3>{{/if}}'
			. '{{#if description}}<p class="tw:m-0 tw:leading-relaxed {{@class:description}}">{{ description }}</p>{{/if}}'
			. '</div>'
			. '<div class="' . $face . ' {{#if vertical}}tw:rotate-x-180{{else}}tw:rotate-y-180{{/if}} {{@class:back}}">'
			. '{{#if back_title}}<h3 class="tw:m-0 tw:text-xl tw:font-semibold">{{ back_title }}</h3>{{/if}}'
			. '{{#if back_description}}<p class="tw:m-0 tw:leading-relaxed">{{ back_description }}</p>{{/if}}'
			. '{{#if button_text}}<a class="tw:mt-2 tw:inline-flex tw:rounded-lg tw:px-5 tw:py-2.5 tw:font-semibold tw:no-underline {{@class:button}}" href="{{ button_link.url | url }}"{{#if button_link.new_tab}} target="_blank" rel="noopener"{{/if}}>{{ button_text }}</a>{{/if}}'
			. '</div></div></div>';
	}
}
