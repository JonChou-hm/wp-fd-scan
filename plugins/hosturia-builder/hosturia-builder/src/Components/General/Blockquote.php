<?php
/**
 * Blockquote widget.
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
 * A highlighted quotation with an optional author.
 */
final class Blockquote extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'blockquote';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Blockquote', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'quote';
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
		return array( 'quote', 'citation' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:m-0', 'tw:border-s-4', 'tw:ps-5', 'tw:py-1' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Quote', 'hosturia-builder' ) )
			->control(
				'content',
				'textarea',
				__( 'Quote', 'hosturia-builder' ),
				array( 'default' => __( 'Simplicity is the ultimate sophistication.', 'hosturia-builder' ) )
			)
			->control( 'author', 'text', __( 'Author', 'hosturia-builder' ), array( 'default' => __( 'Leonardo da Vinci', 'hosturia-builder' ) ) );

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'line_color',
				'color',
				__( 'Line color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'border-{value}',
				)
			);
		CommonControls::text( $c, 'content', __( 'Quote', 'hosturia-builder' ) );
		CommonControls::text( $c, 'author', __( 'Author', 'hosturia-builder' ), 'muted' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<figure {{@attrs}}><blockquote class="tw:m-0 tw:text-xl tw:italic tw:leading-relaxed {{@class:content}}"><p class="tw:m-0">{{ content }}</p></blockquote>'
					. '{{#if author}}<figcaption class="tw:mt-3 tw:text-sm {{@class:author}}">— {{ author }}</figcaption>{{/if}}</figure>';
	}
}
