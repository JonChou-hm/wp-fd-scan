<?php
/**
 * Spacer widget.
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
 * Empty space with a height per device.
 */
final class Spacer extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'spacer';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Spacer', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'spacer';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'layout';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'size', __( 'Size', 'hosturia-builder' ) )
			->control(
				'height',
				'select',
				__( 'Height', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => '12' ),
					'options'    => StyleOptions::spacing(),
					'classes'    => 'h-{value}',
					'responsive' => true,
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}} aria-hidden="true"></div>';
	}
}
