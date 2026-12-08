<?php
/**
 * Back to top widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Site;

use Hosturia\Builder\Icons\IconLibrary;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A round button in the corner that appears after the visitor scrolls and
 * goes back to the top. A plain link (no JavaScript); it fades in with a
 * CSS scroll-driven animation and is always shown where that is not supported.
 */
final class BackToTop extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'back-to-top';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Back to top', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'circle-arrow-up';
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
		return array( 'top', 'scroll', 'back to top', 'button' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-to-top' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'button', __( 'Button', 'hosturia-builder' ) )
			->control( 'label', 'text', __( 'Label for screen readers', 'hosturia-builder' ), array( 'default' => __( 'Back to top', 'hosturia-builder' ) ) );

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'background',
				'color',
				__( 'Background', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'bg-{value}',
				)
			)
			->control(
				'icon_color',
				'color',
				__( 'Arrow color', 'hosturia-builder' ),
				array(
					'default' => 'background',
					'classes' => 'text-{value}',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<a {{@attrs}} href="#" aria-label="{{ label | attr }}">' . IconLibrary::svg( 'arrow-up' ) . '</a>';
	}
}
