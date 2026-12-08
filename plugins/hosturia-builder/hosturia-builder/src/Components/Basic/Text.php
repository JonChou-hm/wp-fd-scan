<?php
/**
 * Text widget.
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
 * Rich text (sanitized with wp_kses_post on save and on render).
 */
final class Text extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'text';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Text', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'text';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'paragraph', 'editor', 'content' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:space-y-4' );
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
				'content',
				'richtext',
				__( 'Text', 'hosturia-builder' ),
				array(
					'default' => '<p>' . __( 'Add your text here. Double-click to edit it on the page.', 'hosturia-builder' ) . '</p>',
					'inline'  => true,
				)
			);

		$c->tab( 'style' )
			->section( 'typography', __( 'Typography', 'hosturia-builder' ) )
			->control( 'color', 'color', __( 'Color', 'hosturia-builder' ), array( 'classes' => 'text-{value}' ) )
			->control(
				'typography',
				'typography',
				__( 'Typography', 'hosturia-builder' ),
				array(
					'default'    => array(
						'desktop' => array(
							'size'        => '1.125rem',
							'line_height' => '1.7',
						),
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
		return '<div {{@attrs}}>{{ content | html }}</div>';
	}
}
