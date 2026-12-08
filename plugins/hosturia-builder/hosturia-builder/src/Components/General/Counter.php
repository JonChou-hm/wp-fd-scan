<?php
/**
 * Counter widget.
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
 * A number that counts up when scrolled into view, with CSS only (no
 * JavaScript). Screen readers and browsers without support get the final number.
 */
final class Counter extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'counter';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Counter', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'trending-up';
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
		return array( 'number', 'stats', 'count' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Counter', 'hosturia-builder' ) )
			->control(
				'end',
				'number',
				__( 'Number', 'hosturia-builder' ),
				array(
					'default' => 500,
					'min'     => 0,
					'max'     => 999999999,
					'css_var' => '--hb-to',
				)
			)
			->control( 'prefix', 'text', __( 'Before the number', 'hosturia-builder' ) )
			->control( 'suffix', 'text', __( 'After the number', 'hosturia-builder' ), array( 'default' => '+' ) )
			->control(
				'title',
				'text',
				__( 'Title', 'hosturia-builder' ),
				array(
					'default' => __( 'Happy clients', 'hosturia-builder' ),
					'inline'  => true,
				)
			);

		$c->tab( 'style' )->section( 'style', __( 'Style', 'hosturia-builder' ) );
		CommonControls::alignment( $c, 'center' );
		CommonControls::text( $c, 'number', __( 'Number', 'hosturia-builder' ), 'primary' );
		CommonControls::text( $c, 'title', __( 'Title', 'hosturia-builder' ), 'muted' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}}><div class="tw:text-5xl tw:font-bold tw:leading-none tw:tabular-nums {{@class:number}}">'
					. '<span class="tw:sr-only">{{ prefix }}{{ end }}{{ suffix }}</span><span aria-hidden="true">{{ prefix }}<span class="tw:hb-count"></span>{{ suffix }}</span></div>'
					. '{{#if title}}<div class="tw:mt-2 {{@class:title}}">{{ title }}</div>{{/if}}</div>';
	}
}
