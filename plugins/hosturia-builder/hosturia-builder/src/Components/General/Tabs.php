<?php
/**
 * Tabs widget.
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
 * Tabs built from radio inputs: no JavaScript, the arrow keys move between
 * tabs, and every panel is in the page for search engines.
 */
final class Tabs extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'tabs';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Tabs', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'layout-dashboard';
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
		return array( 'tabs', 'panels' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-tabs' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'items', __( 'Tabs', 'hosturia-builder' ) )
			->control(
				'items',
				'repeater',
				__( 'Tabs', 'hosturia-builder' ),
				array(
					'fields'  => array(
						array(
							'id'    => 'title',
							'type'  => 'text',
							'label' => __( 'Title', 'hosturia-builder' ),
						),
						array(
							'id'    => 'content',
							'type'  => 'richtext',
							'label' => __( 'Content', 'hosturia-builder' ),
						),
					),
					'default' => array(
						array(
							'title'   => __( 'First tab', 'hosturia-builder' ),
							'content' => '<p>' . __( 'Content of the first tab.', 'hosturia-builder' ) . '</p>',
						),
						array(
							'title'   => __( 'Second tab', 'hosturia-builder' ),
							'content' => '<p>' . __( 'Content of the second tab.', 'hosturia-builder' ) . '</p>',
						),
					),
				)
			);

		$c->tab( 'style' )
			->section( 'style', __( 'Tabs', 'hosturia-builder' ) )
			->control(
				'active_color',
				'color',
				__( 'Active tab color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'css_var' => '--hb-tab-active',
				)
			)
			->control(
				'line_color',
				'color',
				__( 'Line color', 'hosturia-builder' ),
				array(
					'default' => 'surface',
					'classes' => 'border-{value}',
					'target'  => 'line',
				)
			);
		CommonControls::text( $c, 'title', __( 'Tab title', 'hosturia-builder' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}}>{{#each items}}<input type="radio" name="hb-tabs-{{ _node | attr }}" id="hb-tab-{{ _node | attr }}-{{ @index | attr }}"{{#if @index}}{{else}} checked{{/if}}>'
					. '<label for="hb-tab-{{ _node | attr }}-{{ @index | attr }}" class="tw:px-4 tw:py-3 tw:font-semibold {{@class:title}}">{{ title }}</label>'
					. '<div role="tabpanel" class="tw:w-full tw:space-y-3 tw:border-t tw:py-5 tw:leading-relaxed {{@class:line}}">{{ content | html }}</div>{{/each}}</div>';
	}
}
