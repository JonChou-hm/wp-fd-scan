<?php
/**
 * Icon widget.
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
 * A single SVG icon from the built-in library, optionally linked.
 * Only the chosen icon's SVG is printed; no icon font is loaded.
 */
final class Icon extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'icon';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Icon', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'star';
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
		return array( 'symbol', 'svg' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'icon', __( 'Icon', 'hosturia-builder' ) )
			->control( 'icon', 'icon', __( 'Icon', 'hosturia-builder' ), array( 'default' => 'star' ) )
			->control( 'link', 'link', __( 'Link', 'hosturia-builder' ) )
			->control(
				'label',
				'text',
				__( 'Accessible label', 'hosturia-builder' ),
				array( 'placeholder' => __( 'Describes the link for screen readers', 'hosturia-builder' ) )
			);

		$c->tab( 'style' )->section( 'style', __( 'Icon', 'hosturia-builder' ) );
		CommonControls::alignment( $c );
		CommonControls::icon( $c, 'lg' );
		$c->control(
			'view',
			'select',
			__( 'View', 'hosturia-builder' ),
			array(
				'default'   => 'default',
				'options'   => array(
					'default' => __( 'Default', 'hosturia-builder' ),
					'stacked' => __( 'Stacked', 'hosturia-builder' ),
					'framed'  => __( 'Framed', 'hosturia-builder' ),
				),
				'class_map' => array(
					'default' => '',
					'stacked' => 'bg-surface p-[0.4em] rounded-full',
					'framed'  => 'border-2 border-current p-[0.4em] rounded-full',
				),
				'target'    => 'icon',
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}}>{{#if link.url}}<a class="tw:inline-flex tw:transition {{@class:icon}}" href="{{ link.url | url }}"{{#if link.new_tab}} target="_blank" rel="noopener"{{/if}} aria-label="{{ label | attr }}">{{ icon | icon }}</a>'
					. '{{else}}<span class="tw:inline-flex tw:transition {{@class:icon}}">{{ icon | icon }}</span>{{/if}}</div>';
	}
}
