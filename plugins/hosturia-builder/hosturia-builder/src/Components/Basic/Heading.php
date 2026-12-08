<?php
/**
 * Heading widget.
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
 * A heading with optional link.
 */
final class Heading extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'heading';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Heading', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'heading';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'title', 'h1', 'h2' );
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
					'default' => __( 'Add your heading', 'hosturia-builder' ),
					'inline'  => true,
				)
			)
			->control(
				'tag',
				'select',
				__( 'HTML tag', 'hosturia-builder' ),
				array(
					'default' => 'h2',
					'options' => array(
						'h1'  => 'H1',
						'h2'  => 'H2',
						'h3'  => 'H3',
						'h4'  => 'H4',
						'h5'  => 'H5',
						'h6'  => 'H6',
						'p'   => 'p',
						'div' => 'div',
					),
				)
			)
			->control( 'link', 'link', __( 'Link', 'hosturia-builder' ) );

		$c->tab( 'style' )
			->section( 'typography', __( 'Typography', 'hosturia-builder' ) )
			->control(
				'color',
				'color',
				__( 'Color', 'hosturia-builder' ),
				array(
					'classes' => 'text-{value}',
					'hover'   => true,
				)
			)
			->control(
				'typography',
				'typography',
				__( 'Typography', 'hosturia-builder' ),
				array(
					'default'    => array(
						'desktop' => array(
							'size'        => '2.25rem',
							'weight'      => 'bold',
							'line_height' => '1.2',
						),
						'mobile'  => array( 'size' => '1.875rem' ),
					),
					'responsive' => true,
				)
			)
			->control(
				'align',
				'select',
				__( 'Alignment', 'hosturia-builder' ),
				array(
					'options'    => StyleOptions::text_align(),
					'classes'    => 'text-{value}',
					'responsive' => true,
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<{{ tag }} {{@attrs}}>{{#if link.url}}<a class="tw:text-inherit tw:no-underline" href="{{ link.url | url }}"{{#if link.new_tab}} target="_blank" rel="noopener"{{/if}}>{{ text }}</a>{{else}}{{ text }}{{/if}}</{{ tag }}>';
	}
}
