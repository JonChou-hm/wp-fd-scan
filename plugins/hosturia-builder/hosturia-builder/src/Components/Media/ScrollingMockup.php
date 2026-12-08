<?php
/**
 * Scrolling mockup widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Media;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A long screenshot in a browser or phone frame that scrolls to its end on
 * hover or keyboard focus. CSS only; with reduced motion visitors scroll it.
 */
final class ScrollingMockup extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'scrolling-mockup';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Scrolling mockup', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'monitor-smartphone';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'media';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'mockup', 'screenshot', 'website', 'portfolio', 'scroll', 'device' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-mockup' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'screen', __( 'Screenshot', 'hosturia-builder' ) )
			->control( 'image', 'image', __( 'Long screenshot', 'hosturia-builder' ) )
			->control(
				'frame',
				'select',
				__( 'Frame', 'hosturia-builder' ),
				array(
					'default' => 'browser',
					'options' => array(
						'browser' => __( 'Browser', 'hosturia-builder' ),
						'phone'   => __( 'Phone', 'hosturia-builder' ),
					),
				)
			)
			->control( 'label', 'text', __( 'Description for screen readers', 'hosturia-builder' ), array( 'default' => __( 'Website preview', 'hosturia-builder' ) ) )
			->control( 'link', 'link', __( 'Link (optional)', 'hosturia-builder' ) );

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'height',
				'select',
				__( 'Visible height', 'hosturia-builder' ),
				array(
					'default' => '24rem',
					'options' => array(
						'18rem' => 'S',
						'24rem' => 'M',
						'32rem' => 'L',
					),
					'css_var' => '--hb-height',
				)
			)
			->control(
				'speed',
				'select',
				__( 'Scroll speed', 'hosturia-builder' ),
				array(
					'default' => '6s',
					'options' => array(
						'10s' => __( 'Slow', 'hosturia-builder' ),
						'6s'  => __( 'Normal', 'hosturia-builder' ),
						'3s'  => __( 'Fast', 'hosturia-builder' ),
					),
					'css_var' => '--hb-speed',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		$screen = '{{ image | image:full }}';

		return '<div {{@attrs}} data-frame="{{ frame | attr }}"><div data-bar aria-hidden="true"><i></i><i></i><i></i></div>'
			. '{{#if link.url}}<a data-screen href="{{ link.url | url }}"{{#if link.new_tab}} target="_blank" rel="noopener"{{/if}} aria-label="{{ label | attr }}">' . $screen . '</a>'
			. '{{else}}<div data-screen tabindex="0" role="img" aria-label="{{ label | attr }}">' . $screen . '</div>{{/if}}</div>';
	}
}
