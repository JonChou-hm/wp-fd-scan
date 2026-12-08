<?php
/**
 * Section widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Layout;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;

defined( 'ABSPATH' ) || exit;

/**
 * Full-width band with optional boxed content (max width = content width token).
 */
final class Section extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'section';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Section', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'section';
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
	public function is_container(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'layout', __( 'Layout', 'hosturia-builder' ) )
			->control( 'boxed', 'toggle', __( 'Boxed content', 'hosturia-builder' ), array( 'default' => true ) )
			->control(
				'tag',
				'select',
				__( 'HTML tag', 'hosturia-builder' ),
				array(
					'default' => 'section',
					'options' => array(
						'section' => 'section',
						'div'     => 'div',
						'header'  => 'header',
						'footer'  => 'footer',
						'aside'   => 'aside',
						'main'    => 'main',
					),
				)
			);

		$c->tab( 'style' )
			->section( 'background', __( 'Background', 'hosturia-builder' ) )
			->control( 'background', 'color', __( 'Background color', 'hosturia-builder' ), array( 'classes' => 'bg-{value}' ) )
			->control( 'color', 'color', __( 'Text color', 'hosturia-builder' ), array( 'classes' => 'text-{value}' ) );

		$c->section( 'spacing', __( 'Spacing', 'hosturia-builder' ) )
			->control(
				'padding_y',
				'select',
				__( 'Vertical padding', 'hosturia-builder' ),
				array(
					'default'    => array(
						'desktop' => '16',
						'mobile'  => '10',
					),
					'options'    => StyleOptions::spacing(),
					'classes'    => 'py-{value}',
					'responsive' => true,
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<{{ tag }} {{@attrs}}>{{#if boxed}}<div class="tw:mx-auto tw:w-full tw:max-w-(--hb-content-width) tw:px-4">{{@children}}</div>{{else}}{{@children}}{{/if}}</{{ tag }}>';
	}
}
