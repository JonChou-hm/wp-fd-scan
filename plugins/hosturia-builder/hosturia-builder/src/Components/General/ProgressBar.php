<?php
/**
 * Progress bar widget.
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
 * A labelled progress bar (role="progressbar" with its value). The fill grows
 * when scrolled into view, with CSS only.
 */
final class ProgressBar extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'progress-bar';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Progress bar', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'chart-column';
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
		return array( 'skill', 'percent', 'bar' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Progress bar', 'hosturia-builder' ) )
			->control(
				'title',
				'text',
				__( 'Title', 'hosturia-builder' ),
				array(
					'default' => __( 'Web design', 'hosturia-builder' ),
					'inline'  => true,
				)
			)
			->control(
				'percent',
				'number',
				__( 'Percentage', 'hosturia-builder' ),
				array(
					'default'  => 75,
					'min'      => 0,
					'max'      => 100,
					'css_var'  => '--hb-progress',
					'css_unit' => '%',
				)
			)
			->control( 'show_percent', 'toggle', __( 'Show percentage', 'hosturia-builder' ), array( 'default' => true ) );

		$c->tab( 'style' )
			->section( 'bar', __( 'Bar', 'hosturia-builder' ) )
			->control(
				'bar_color',
				'color',
				__( 'Bar color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'bg-{value}',
					'target'  => 'fill',
				)
			)
			->control(
				'track_color',
				'color',
				__( 'Track color', 'hosturia-builder' ),
				array(
					'default' => 'surface',
					'classes' => 'bg-{value}',
					'target'  => 'track',
				)
			)
			->control(
				'height',
				'select',
				__( 'Height', 'hosturia-builder' ),
				array(
					'default'   => 'md',
					'options'   => array(
						'sm' => 'S',
						'md' => 'M',
						'lg' => 'L',
					),
					'class_map' => array(
						'sm' => 'h-1.5',
						'md' => 'h-3',
						'lg' => 'h-5',
					),
					'target'    => 'track',
				)
			);
		CommonControls::text( $c, 'title', __( 'Title', 'hosturia-builder' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}}><div class="tw:mb-2 tw:flex tw:justify-between tw:gap-4 tw:font-medium {{@class:title}}"><span>{{ title }}</span>{{#if show_percent}}<span aria-hidden="true">{{ percent }}%</span>{{/if}}</div>'
					. '<div class="tw:overflow-hidden tw:rounded-full {{@class:track}}" role="progressbar" aria-label="{{ title | attr }}" aria-valuenow="{{ percent | attr }}" aria-valuemin="0" aria-valuemax="100">'
					. '<div class="tw:hb-grow tw:h-full tw:rounded-full {{@class:fill}}"></div></div></div>';
	}
}
