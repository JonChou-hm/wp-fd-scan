<?php
/**
 * Divider widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Basic;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A horizontal line.
 */
final class Divider extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'divider';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Divider', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'divider';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'layout';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'line', 'separator', 'hr' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:my-0', 'tw:h-0', 'tw:border-0', 'tw:border-t' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'style' )
			->section( 'line', __( 'Line', 'hosturia-builder' ) )
			->control(
				'color',
				'color',
				__( 'Color', 'hosturia-builder' ),
				array(
					'default' => 'surface',
					'classes' => 'border-{value}',
				)
			)
			->control(
				'style',
				'select',
				__( 'Style', 'hosturia-builder' ),
				array(
					'default' => 'solid',
					'options' => array(
						'solid'  => __( 'Solid', 'hosturia-builder' ),
						'dashed' => __( 'Dashed', 'hosturia-builder' ),
						'dotted' => __( 'Dotted', 'hosturia-builder' ),
					),
					'classes' => 'border-{value}',
				)
			)
			->control(
				'weight',
				'select',
				__( 'Thickness', 'hosturia-builder' ),
				array(
					'options' => array(
						'2' => '2 px',
						'4' => '4 px',
						'8' => '8 px',
					),
					'classes' => 'border-t-{value}',
				)
			)
			->control(
				'width',
				'select',
				__( 'Width', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => 'full' ),
					'options'    => array(
						'full' => '100%',
						'1/2'  => '50%',
						'1/4'  => '25%',
						'16'   => '64 px',
					),
					'classes'    => 'w-{value}',
					'responsive' => true,
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<hr {{@attrs}}>';
	}
}
