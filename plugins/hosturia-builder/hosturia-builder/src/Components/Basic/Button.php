<?php
/**
 * Button widget.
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
 * A link styled as a button.
 */
final class Button extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'button';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Button', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'button';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'link', 'cta' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:inline-flex', 'tw:items-center', 'tw:justify-center', 'tw:gap-2', 'tw:font-semibold', 'tw:no-underline', 'tw:transition', 'tw:focus-visible:outline-2', 'tw:focus-visible:outline-offset-2' );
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
				'text',
				'text',
				__( 'Text', 'hosturia-builder' ),
				array(
					'default' => __( 'Click here', 'hosturia-builder' ),
					'inline'  => true,
				)
			)
			->control(
				'link',
				'link',
				__( 'Link', 'hosturia-builder' ),
				array(
					'default' => array(
						'url'     => '#',
						'new_tab' => false,
					),
				)
			);

		$c->tab( 'style' )
			->section( 'button', __( 'Button', 'hosturia-builder' ) )
			->control(
				'size',
				'select',
				__( 'Size', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => 'md' ),
					'options'    => array(
						'sm' => 'S',
						'md' => 'M',
						'lg' => 'L',
					),
					'class_map'  => array(
						'sm' => 'px-3 py-1.5 text-sm',
						'md' => 'px-5 py-2.5 text-base',
						'lg' => 'px-7 py-3.5 text-lg',
					),
					'responsive' => true,
				)
			)
			->control(
				'align',
				'select',
				__( 'Alignment', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => 'start' ),
					'options'    => array(
						'start'   => __( 'Start', 'hosturia-builder' ),
						'center'  => __( 'Center', 'hosturia-builder' ),
						'end'     => __( 'End', 'hosturia-builder' ),
						'stretch' => __( 'Full width', 'hosturia-builder' ),
					),
					'classes'    => 'self-{value}',
					'responsive' => true,
				)
			)
			->control(
				'background',
				'color',
				__( 'Background color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'bg-{value}',
					'hover'   => true,
				)
			)
			->control(
				'color',
				'color',
				__( 'Text color', 'hosturia-builder' ),
				array(
					'default' => 'background',
					'classes' => 'text-{value}',
					'hover'   => true,
				)
			)
			->control( 'typography', 'typography', __( 'Typography', 'hosturia-builder' ), array( 'responsive' => true ) )
			->control(
				'radius',
				'select',
				__( 'Corner radius', 'hosturia-builder' ),
				array(
					'default' => 'lg',
					'options' => StyleOptions::radius(),
					'classes' => 'rounded-{value}',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<a {{@attrs}} href="{{ link.url | url }}"{{#if link.new_tab}} target="_blank" rel="noopener"{{/if}}>{{ text }}</a>';
	}
}
