<?php
/**
 * Marquee widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Sliders;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * An endless moving strip of logos or short texts. CSS only: two copies of
 * the items slide by (the second is hidden from screen readers); it pauses
 * on hover and focus, and stands still for visitors who prefer less motion.
 */
final class Marquee extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'marquee';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Marquee', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'arrow-right-left';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'sliders';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'marquee', 'ticker', 'logos', 'clients', 'scrolling text' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-marquee', 'tw:py-2' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'items', __( 'Items', 'hosturia-builder' ) )
			->control(
				'items',
				'repeater',
				__( 'Logos or texts', 'hosturia-builder' ),
				array(
					'max_items' => 30,
					'fields'    => array(
						array(
							'id'    => 'image',
							'type'  => 'image',
							'label' => __( 'Logo', 'hosturia-builder' ),
						),
						array(
							'id'    => 'text',
							'type'  => 'text',
							'label' => __( 'Text (when there is no logo)', 'hosturia-builder' ),
						),
					),
					'default'   => array(
						array( 'text' => __( 'Fast websites', 'hosturia-builder' ) ),
						array( 'text' => __( 'Arabic and English', 'hosturia-builder' ) ),
						array( 'text' => __( 'Dark mode', 'hosturia-builder' ) ),
						array( 'text' => __( 'Secure by default', 'hosturia-builder' ) ),
						array( 'text' => __( 'Support that answers', 'hosturia-builder' ) ),
					),
				)
			)
			->section( 'motion', __( 'Motion', 'hosturia-builder' ) )
			->control(
				'speed',
				'select',
				__( 'Speed', 'hosturia-builder' ),
				array(
					'default' => '30s',
					'options' => array(
						'60s' => __( 'Slow', 'hosturia-builder' ),
						'30s' => __( 'Normal', 'hosturia-builder' ),
						'15s' => __( 'Fast', 'hosturia-builder' ),
					),
					'css_var' => '--hb-speed',
				)
			)
			->control( 'reverse', 'toggle', __( 'Move the other way', 'hosturia-builder' ) )
			->control( 'pause', 'toggle', __( 'Pause on hover', 'hosturia-builder' ), array( 'default' => true ) );

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'gap',
				'select',
				__( 'Space between items', 'hosturia-builder' ),
				array(
					'default' => '3rem',
					'options' => array(
						'1.5rem' => 'S',
						'3rem'   => 'M',
						'5rem'   => 'L',
					),
					'css_var' => '--hb-gap',
				)
			)
			->control(
				'logo_height',
				'select',
				__( 'Logo height', 'hosturia-builder' ),
				array(
					'default' => '10',
					'options' => array(
						'8'  => 'S',
						'10' => 'M',
						'14' => 'L',
					),
					'classes' => 'h-{value}',
					'target'  => 'logo',
				)
			)
			->control(
				'text_size',
				'select',
				__( 'Text size', 'hosturia-builder' ),
				array(
					'default' => '2xl',
					'options' => array(
						'lg'  => 'S',
						'2xl' => 'M',
						'4xl' => 'L',
					),
					'classes' => 'text-{value}',
					'target'  => 'text',
				)
			)
			->control(
				'text_color',
				'color',
				__( 'Text color', 'hosturia-builder' ),
				array(
					'default' => 'text',
					'classes' => 'text-{value}',
					'target'  => 'text',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		$items = '{{#each items}}<li>{{#if image.url}}<span class="tw:flex tw:items-center tw:opacity-80 {{@class:logo}}">{{ image | image:medium }}</span>{{else}}<span class="tw:whitespace-nowrap tw:font-semibold {{@class:text}}">{{ text }}</span>{{/if}}</li>{{/each}}';

		return '<div {{@attrs}} data-reverse="{{ reverse | attr }}" data-pause="{{ pause | attr }}"><div data-hb-marquee>'
			. '<ul class="tw:m-0 tw:list-none tw:p-0" role="list">' . $items . '</ul>'
			. '<ul class="tw:m-0 tw:list-none tw:p-0" aria-hidden="true">' . $items . '</ul>'
			. '</div></div>';
	}
}
