<?php
/**
 * Check list widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Basic;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;

defined( 'ABSPATH' ) || exit;

/**
 * A list of items with a check icon (inline SVG, no icon font).
 */
final class CheckList extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'check-list';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Check list', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'list';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'list', 'features', 'bullets' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:list-none', 'tw:p-0' );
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
				__( 'Items', 'hosturia-builder' ),
				array(
					'fields'  => array(
						array(
							'id'    => 'text',
							'type'  => 'text',
							'label' => __( 'Text', 'hosturia-builder' ),
						),
					),
					'default' => array(
						array( 'text' => __( 'Fast pages', 'hosturia-builder' ) ),
						array( 'text' => __( 'Secure by default', 'hosturia-builder' ) ),
						array( 'text' => __( 'Easy to edit', 'hosturia-builder' ) ),
					),
				)
			);

		$c->tab( 'style' )
			->section( 'list', __( 'List', 'hosturia-builder' ) )
			->control(
				'icon_color',
				'color',
				__( 'Icon color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'text-{value}',
					'target'  => 'icon',
				)
			)
			->control( 'color', 'color', __( 'Text color', 'hosturia-builder' ), array( 'classes' => 'text-{value}' ) )
			->control(
				'size',
				'select',
				__( 'Size', 'hosturia-builder' ),
				array(
					'default' => 'base',
					'options' => StyleOptions::font_sizes(),
					'classes' => 'text-{value}',
				)
			)
			->control(
				'gap',
				'select',
				__( 'Space between', 'hosturia-builder' ),
				array(
					'default' => '3',
					'options' => StyleOptions::spacing(),
					'classes' => 'space-y-{value}',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<ul {{@attrs}}>{{#each items}}<li class="tw:flex tw:items-start tw:gap-2"><svg class="tw:mt-[0.2em] tw:size-[1.1em] tw:shrink-0 {{@class:icon}}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg><span>{{ text }}</span></li>{{/each}}</ul>';
	}
}
