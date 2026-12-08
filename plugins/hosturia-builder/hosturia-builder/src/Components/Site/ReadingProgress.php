<?php
/**
 * Reading progress widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Site;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A thin bar at the top of the screen that fills as the visitor scrolls
 * down the page. CSS only (scroll-driven animation); browsers without it
 * simply do not show the bar.
 */
final class ReadingProgress extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'reading-progress';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Reading progress bar', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'scroll-text';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'site';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'reading', 'progress', 'scroll', 'bar', 'blog' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-reading' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'style' )
			->section( 'bar', __( 'Bar', 'hosturia-builder' ) )
			->control(
				'color',
				'color',
				__( 'Color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'bg-{value}',
				)
			)
			->control(
				'height',
				'select',
				__( 'Height', 'hosturia-builder' ),
				array(
					'default' => '4px',
					'options' => array(
						'2px' => 'S',
						'4px' => 'M',
						'6px' => 'L',
					),
					'css_var' => '--hb-bar',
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
