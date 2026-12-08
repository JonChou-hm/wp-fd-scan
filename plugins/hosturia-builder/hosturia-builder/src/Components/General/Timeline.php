<?php
/**
 * Timeline widget.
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
 * Events with a date, title, text and icon on a line: vertical, alternating
 * (two sides on wide screens, one on phones) or horizontal (scrolls).
 */
final class Timeline extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'timeline';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Timeline', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'milestone';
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
		return array( 'timeline', 'history', 'events', 'roadmap', 'story' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-timeline', 'tw:m-0' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'items', __( 'Events', 'hosturia-builder' ) )
			->control(
				'items',
				'repeater',
				__( 'Events', 'hosturia-builder' ),
				array(
					'max_items' => 30,
					'fields'    => array(
						array(
							'id'    => 'date',
							'type'  => 'text',
							'label' => __( 'Date', 'hosturia-builder' ),
						),
						array(
							'id'    => 'title',
							'type'  => 'text',
							'label' => __( 'Title', 'hosturia-builder' ),
						),
						array(
							'id'    => 'text',
							'type'  => 'textarea',
							'label' => __( 'Text', 'hosturia-builder' ),
						),
						array(
							'id'      => 'icon',
							'type'    => 'icon',
							'label'   => __( 'Icon', 'hosturia-builder' ),
							'default' => 'check',
						),
					),
					'default'   => array(
						array(
							'date'  => '2019',
							'title' => __( 'The idea', 'hosturia-builder' ),
							'text'  => __( 'It started with one question and a notebook.', 'hosturia-builder' ),
							'icon'  => 'lightbulb',
						),
						array(
							'date'  => '2022',
							'title' => __( 'The first customers', 'hosturia-builder' ),
							'text'  => __( 'Word of mouth did the rest.', 'hosturia-builder' ),
							'icon'  => 'users',
						),
						array(
							'date'  => '2026',
							'title' => __( 'Today', 'hosturia-builder' ),
							'text'  => __( 'A team serving customers across the region.', 'hosturia-builder' ),
							'icon'  => 'rocket',
						),
					),
				)
			)
			->control(
				'layout',
				'select',
				__( 'Layout', 'hosturia-builder' ),
				array(
					'default' => 'vertical',
					'options' => array(
						'vertical'    => __( 'Vertical', 'hosturia-builder' ),
						'alternating' => __( 'Alternating sides', 'hosturia-builder' ),
						'horizontal'  => __( 'Horizontal', 'hosturia-builder' ),
					),
				)
			);

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'dot_color',
				'color',
				__( 'Dot color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'css_var' => '--hb-dot',
				)
			);
		CommonControls::text( $c, 'date', __( 'Date', 'hosturia-builder' ), 'primary' );
		CommonControls::text( $c, 'title', __( 'Title', 'hosturia-builder' ), 'text' );
		CommonControls::text( $c, 'text', __( 'Text', 'hosturia-builder' ), 'muted' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<ol {{@attrs}} data-layout="{{ layout | attr }}" role="list">{{#each items}}<li data-item class="tw:list-none">'
			. '<span data-dot aria-hidden="true">{{ icon | icon }}</span>'
			. '{{#if date}}<p class="tw:m-0 tw:text-sm tw:font-semibold {{@class:date}}">{{ date }}</p>{{/if}}'
			. '<h3 class="tw:m-0 tw:mt-1 tw:text-lg tw:font-bold {{@class:title}}">{{ title }}</h3>'
			. '{{#if text}}<p class="tw:m-0 tw:mt-1 {{@class:text}}">{{ text }}</p>{{/if}}'
			. '</li>{{/each}}</ol>';
	}
}
