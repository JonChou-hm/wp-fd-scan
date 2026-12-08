<?php
/**
 * Pricing table widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\General;

use Hosturia\Builder\Icons\IconLibrary;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\CommonControls;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * One pricing plan: name, price, period, feature list and a button.
 * A "featured" plan gets a badge and a stronger border.
 */
final class PricingTable extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'pricing-table';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Pricing table', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'credit-card';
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
		return array( 'plan', 'price', 'package', 'hosting' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:relative', 'tw:flex', 'tw:flex-col', 'tw:rounded-2xl', 'tw:border', 'tw:border-surface', 'tw:p-8', 'tw:text-center' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'header', __( 'Plan', 'hosturia-builder' ) )
			->control(
				'title',
				'text',
				__( 'Plan name', 'hosturia-builder' ),
				array(
					'default' => __( 'Business', 'hosturia-builder' ),
					'inline'  => true,
				)
			)
			->control( 'description', 'text', __( 'Short description', 'hosturia-builder' ), array( 'default' => __( 'For growing websites', 'hosturia-builder' ) ) )
			->control( 'currency', 'text', __( 'Currency', 'hosturia-builder' ), array( 'default' => '$' ) )
			->control( 'price', 'text', __( 'Price', 'hosturia-builder' ), array( 'default' => '19' ) )
			->control( 'period', 'text', __( 'Period', 'hosturia-builder' ), array( 'default' => __( '/month', 'hosturia-builder' ) ) )
			->control( 'badge', 'text', __( 'Badge (empty to hide)', 'hosturia-builder' ), array( 'default' => __( 'Popular', 'hosturia-builder' ) ) )
			->section( 'features', __( 'Features', 'hosturia-builder' ) )
			->control(
				'features',
				'repeater',
				__( 'Features', 'hosturia-builder' ),
				array(
					'fields'  => array(
						array(
							'id'    => 'text',
							'type'  => 'text',
							'label' => __( 'Text', 'hosturia-builder' ),
						),
						array(
							'id'      => 'included',
							'type'    => 'toggle',
							'label'   => __( 'Included', 'hosturia-builder' ),
							'default' => true,
						),
					),
					'default' => array(
						array(
							'text'     => __( '10 websites', 'hosturia-builder' ),
							'included' => true,
						),
						array(
							'text'     => __( 'Free SSL and daily backups', 'hosturia-builder' ),
							'included' => true,
						),
						array(
							'text'     => __( 'Priority support', 'hosturia-builder' ),
							'included' => false,
						),
					),
				)
			)
			->section( 'button', __( 'Button', 'hosturia-builder' ) )
			->control( 'button_text', 'text', __( 'Button text', 'hosturia-builder' ), array( 'default' => __( 'Get started', 'hosturia-builder' ) ) )
			->control(
				'button_link',
				'link',
				__( 'Button link', 'hosturia-builder' ),
				array(
					'default' => array(
						'url'     => '#',
						'new_tab' => false,
					),
				)
			);

		$c->tab( 'style' )
			->section( 'style', __( 'Card', 'hosturia-builder' ) )
			->control(
				'accent',
				'color',
				__( 'Accent color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'text-{value}',
					'target'  => 'accent',
				)
			)
			->control(
				'button_background',
				'color',
				__( 'Button color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'bg-{value}',
					'target'  => 'button',
					'hover'   => true,
				)
			)
			->control(
				'button_color',
				'color',
				__( 'Button text color', 'hosturia-builder' ),
				array(
					'default' => 'background',
					'classes' => 'text-{value}',
					'target'  => 'button',
				)
			);
		CommonControls::text( $c, 'title', __( 'Plan name', 'hosturia-builder' ) );
		CommonControls::text( $c, 'price', __( 'Price', 'hosturia-builder' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}}>{{#if badge}}<span class="tw:absolute tw:-top-3 tw:start-1/2 tw:-translate-x-1/2 tw:rtl:translate-x-1/2 tw:rounded-full tw:bg-primary tw:px-3 tw:py-1 tw:text-xs tw:font-semibold tw:text-background">{{ badge }}</span>{{/if}}'
					. '<h3 class="tw:m-0 tw:text-xl tw:font-semibold {{@class:title}}">{{ title }}</h3>{{#if description}}<p class="tw:m-0 tw:mt-1 tw:text-sm tw:text-muted">{{ description }}</p>{{/if}}'
					. '<p class="tw:m-0 tw:my-6 tw:flex tw:items-baseline tw:justify-center tw:gap-1 {{@class:price}}"><span class="tw:text-2xl tw:font-semibold">{{ currency }}</span><span class="tw:text-5xl tw:font-bold tw:leading-none">{{ price }}</span><span class="tw:text-muted">{{ period }}</span></p>'
					. '<ul class="tw:m-0 tw:mb-8 tw:flex tw:list-none tw:flex-col tw:gap-3 tw:p-0 tw:text-start">{{#each features}}<li class="tw:flex tw:items-center tw:gap-2{{#if included}}{{else}} tw:text-muted tw:line-through{{/if}}">'
					. '<span class="tw:inline-flex tw:shrink-0 {{#if included}}{{@class:accent}}{{/if}}">{{#if included}}' . IconLibrary::svg( 'check' ) . '{{else}}' . IconLibrary::svg( 'x' ) . '{{/if}}</span><span>{{ text }}</span></li>{{/each}}</ul>'
					. '{{#if button_text}}<a class="tw:mt-auto tw:inline-flex tw:justify-center tw:rounded-lg tw:px-5 tw:py-3 tw:font-semibold tw:no-underline tw:transition {{@class:button}}" href="{{ button_link.url | url }}"{{#if button_link.new_tab}} target="_blank" rel="noopener"{{/if}}>{{ button_text }}</a>{{/if}}</div>';
	}
}
