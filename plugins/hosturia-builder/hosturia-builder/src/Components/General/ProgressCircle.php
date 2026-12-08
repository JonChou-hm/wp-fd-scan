<?php
/**
 * Progress circle widget.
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
 * A ring filled to a percentage, with the number and a label inside; it
 * fills when scrolled into view (CSS only, like the Progress bar).
 */
final class ProgressCircle extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'progress-circle';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Progress circle', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'circle-gauge';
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
		return array( 'progress', 'circle', 'percentage', 'skill', 'chart', 'ring' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:flex', 'tw:flex-col', 'tw:items-center', 'tw:gap-3', 'tw:text-center' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Content', 'hosturia-builder' ) )
			->control(
				'percent',
				'number',
				__( 'Percentage', 'hosturia-builder' ),
				array(
					'default' => 75,
					'min'     => 0,
					'max'     => 100,
					'css_var' => '--hb-pct',
				)
			)
			->control( 'title', 'text', __( 'Label', 'hosturia-builder' ), array( 'default' => __( 'Happy customers', 'hosturia-builder' ) ) );

		$c->tab( 'style' )
			->section( 'ring', __( 'Ring', 'hosturia-builder' ) )
			->control(
				'size',
				'select',
				__( 'Size', 'hosturia-builder' ),
				array(
					'default' => '10rem',
					'options' => array(
						'7rem'  => 'S',
						'10rem' => 'M',
						'14rem' => 'L',
					),
					'css_var' => '--hb-size',
				)
			)
			->control(
				'thickness',
				'select',
				__( 'Thickness', 'hosturia-builder' ),
				array(
					'default' => '8',
					'options' => array(
						'4'  => 'S',
						'8'  => 'M',
						'12' => 'L',
					),
					'css_var' => '--hb-thickness',
				)
			)
			->control(
				'bar_color',
				'color',
				__( 'Fill color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'stroke-{value}',
					'target'  => 'bar',
				)
			)
			->control(
				'track_color',
				'color',
				__( 'Track color', 'hosturia-builder' ),
				array(
					'default' => 'surface',
					'classes' => 'stroke-{value}',
					'target'  => 'track',
				)
			);
		$c->section( 'texts', __( 'Texts', 'hosturia-builder' ) );
		CommonControls::text( $c, 'number', __( 'Number', 'hosturia-builder' ), 'text' );
		CommonControls::text( $c, 'title', __( 'Label', 'hosturia-builder' ), 'muted' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}}><div class="tw:hb-ring" role="img" aria-label="{{ percent | attr }}% {{ title | attr }}">'
			. '<svg viewBox="0 0 100 100" aria-hidden="true" focusable="false"><circle data-track class="{{@class:track}}" cx="50" cy="50" r="44" pathLength="100"/><circle data-bar class="{{@class:bar}}" cx="50" cy="50" r="44" pathLength="100"/></svg>'
			. '<span class="tw:text-3xl tw:font-bold tw:tabular-nums {{@class:number}}" aria-hidden="true">{{ percent }}%</span></div>'
			. '{{#if title}}<span class="{{@class:title}}" aria-hidden="true">{{ title }}</span>{{/if}}</div>';
	}
}
