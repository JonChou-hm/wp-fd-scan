<?php
/**
 * Price list widget.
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
 * Items with a title, a dotted leader and a price (menus, service lists).
 */
final class PriceList extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'price-list';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Price list', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'list';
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
		return array( 'menu', 'prices', 'restaurant', 'services' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:m-0', 'tw:flex', 'tw:list-none', 'tw:flex-col', 'tw:gap-5', 'tw:p-0' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'items', __( 'Items', 'hosturia-builder' ) )
			->control(
				'items',
				'repeater',
				__( 'Items', 'hosturia-builder' ),
				array(
					'fields'  => array(
						array(
							'id'    => 'title',
							'type'  => 'text',
							'label' => __( 'Title', 'hosturia-builder' ),
						),
						array(
							'id'    => 'price',
							'type'  => 'text',
							'label' => __( 'Price', 'hosturia-builder' ),
						),
						array(
							'id'    => 'description',
							'type'  => 'textarea',
							'label' => __( 'Description', 'hosturia-builder' ),
						),
						array(
							'id'    => 'image',
							'type'  => 'image',
							'label' => __( 'Image', 'hosturia-builder' ),
						),
					),
					'default' => array(
						array(
							'title'       => __( 'First item', 'hosturia-builder' ),
							'price'       => '$20',
							'description' => __( 'A short description.', 'hosturia-builder' ),
						),
						array(
							'title'       => __( 'Second item', 'hosturia-builder' ),
							'price'       => '$35',
							'description' => __( 'A short description.', 'hosturia-builder' ),
						),
					),
				)
			);

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'leader_color',
				'color',
				__( 'Dotted line color', 'hosturia-builder' ),
				array(
					'default' => 'muted',
					'classes' => 'border-{value}',
					'target'  => 'leader',
				)
			);
		CommonControls::text( $c, 'title', __( 'Title', 'hosturia-builder' ) );
		CommonControls::text( $c, 'price', __( 'Price', 'hosturia-builder' ), 'primary' );
		CommonControls::text( $c, 'description', __( 'Description', 'hosturia-builder' ), 'muted' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<ul {{@attrs}}>{{#each items}}<li class="tw:flex tw:gap-4">{{#if image.url}}<span class="tw:block tw:size-16 tw:shrink-0 tw:overflow-hidden tw:rounded-lg">{{ image | image:thumbnail }}</span>{{/if}}'
					. '<div class="tw:min-w-0 tw:flex-1"><div class="tw:flex tw:items-baseline tw:gap-2"><span class="tw:font-semibold {{@class:title}}">{{ title }}</span>'
					. '<span class="tw:flex-1 tw:border-b-2 tw:border-dotted tw:opacity-50 {{@class:leader}}" aria-hidden="true"></span><span class="tw:font-bold {{@class:price}}">{{ price }}</span></div>'
					. '{{#if description}}<p class="tw:m-0 tw:mt-1 tw:text-sm {{@class:description}}">{{ description }}</p>{{/if}}</div></li>{{/each}}</ul>';
	}
}
