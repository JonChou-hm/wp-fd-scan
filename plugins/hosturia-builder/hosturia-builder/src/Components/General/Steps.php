<?php
/**
 * Steps widget.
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
 * A process in numbered steps (the numbers come from the order, nothing to
 * type), side by side or one under the other, joined by a line. An ordered
 * list, so screen readers announce the step numbers.
 */
final class Steps extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'steps';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Steps', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'footprints';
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
		return array( 'steps', 'process', 'how it works', 'numbers', 'stages' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-steps', 'tw:m-0', 'tw:p-0' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'steps', __( 'Steps', 'hosturia-builder' ) )
			->control(
				'steps',
				'repeater',
				__( 'Steps', 'hosturia-builder' ),
				array(
					'max_items' => 10,
					'fields'    => array(
						array(
							'id'    => 'title',
							'type'  => 'text',
							'label' => __( 'Title', 'hosturia-builder' ),
						),
						array(
							'id'    => 'text',
							'type'  => 'textarea',
							'label' => __( 'Text', 'hosturia-builder' ),
						),
					),
					'default'   => array(
						array(
							'title' => __( 'Tell us what you need', 'hosturia-builder' ),
							'text'  => __( 'A short call or a message is enough.', 'hosturia-builder' ),
						),
						array(
							'title' => __( 'Get a clear plan', 'hosturia-builder' ),
							'text'  => __( 'With a fixed price and dates.', 'hosturia-builder' ),
						),
						array(
							'title' => __( 'Launch', 'hosturia-builder' ),
							'text'  => __( 'We go live together and keep improving.', 'hosturia-builder' ),
						),
					),
				)
			)
			->control(
				'layout',
				'select',
				__( 'Layout', 'hosturia-builder' ),
				array(
					'default' => 'horizontal',
					'options' => array(
						'horizontal' => __( 'Side by side', 'hosturia-builder' ),
						'vertical'   => __( 'One under the other', 'hosturia-builder' ),
					),
				)
			);

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'number_color',
				'color',
				__( 'Number color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'css_var' => '--hb-step',
				)
			);
		CommonControls::text( $c, 'title', __( 'Title', 'hosturia-builder' ), 'text' );
		CommonControls::text( $c, 'text', __( 'Text', 'hosturia-builder' ), 'muted' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<ol {{@attrs}} data-layout="{{ layout | attr }}" role="list">{{#each steps}}<li data-step class="tw:list-none">'
			. '<h3 class="tw:m-0 tw:text-lg tw:font-bold {{@class:title}}">{{ title }}</h3>'
			. '{{#if text}}<p class="tw:m-0 {{@class:text}}">{{ text }}</p>{{/if}}'
			. '</li>{{/each}}</ol>';
	}
}
