<?php
/**
 * Pricing switch widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\General;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Price plans with a monthly / yearly switch. The switch is two radio
 * buttons (no JavaScript, keyboard friendly); each plan has both prices and
 * CSS shows the chosen one.
 */
final class PricingSwitch extends AbstractWidget {

	// Feature lines per plan.
	private const FEATURES = 6;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'pricing-switch';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Pricing switch', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'toggle-right';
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
		return array( 'pricing', 'plans', 'monthly', 'yearly', 'switch', 'toggle' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-price-switch' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$fields = array(
			array(
				'id'    => 'title',
				'type'  => 'text',
				'label' => __( 'Plan name', 'hosturia-builder' ),
			),
			array(
				'id'    => 'description',
				'type'  => 'text',
				'label' => __( 'Short description', 'hosturia-builder' ),
			),
			array(
				'id'    => 'monthly',
				'type'  => 'text',
				'label' => __( 'Monthly price', 'hosturia-builder' ),
			),
			array(
				'id'    => 'yearly',
				'type'  => 'text',
				'label' => __( 'Yearly price', 'hosturia-builder' ),
			),
		);
		for ( $i = 1; $i <= self::FEATURES; $i++ ) {
			$fields[] = array(
				'id'    => 'feature' . $i,
				'type'  => 'text',
				/* translators: %d: feature number. */
				'label' => sprintf( __( 'Feature %d', 'hosturia-builder' ), $i ),
			);
		}
		$fields = array_merge(
			$fields,
			array(
				array(
					'id'    => 'button_text',
					'type'  => 'text',
					'label' => __( 'Button text', 'hosturia-builder' ),
				),
				array(
					'id'    => 'link',
					'type'  => 'link',
					'label' => __( 'Button link', 'hosturia-builder' ),
				),
				array(
					'id'    => 'featured',
					'type'  => 'toggle',
					'label' => __( 'Highlight this plan', 'hosturia-builder' ),
				),
				array(
					'id'    => 'badge',
					'type'  => 'text',
					'label' => __( 'Badge (for example "Popular")', 'hosturia-builder' ),
				),
			)
		);

		$c->tab( 'content' )
			->section( 'switch', __( 'Switch', 'hosturia-builder' ) )
			->control( 'monthly_label', 'text', __( 'Monthly label', 'hosturia-builder' ), array( 'default' => __( 'Monthly', 'hosturia-builder' ) ) )
			->control( 'yearly_label', 'text', __( 'Yearly label', 'hosturia-builder' ), array( 'default' => __( 'Yearly', 'hosturia-builder' ) ) )
			->control( 'save', 'text', __( 'Yearly saving note', 'hosturia-builder' ), array( 'default' => __( 'Save 20%', 'hosturia-builder' ) ) )
			->control( 'currency', 'text', __( 'Currency', 'hosturia-builder' ), array( 'default' => '$' ) )
			->control( 'per_month', 'text', __( 'After the monthly price', 'hosturia-builder' ), array( 'default' => __( '/month', 'hosturia-builder' ) ) )
			->control( 'per_year', 'text', __( 'After the yearly price', 'hosturia-builder' ), array( 'default' => __( '/year', 'hosturia-builder' ) ) )
			->section( 'plans', __( 'Plans', 'hosturia-builder' ) )
			->control(
				'plans',
				'repeater',
				__( 'Plans', 'hosturia-builder' ),
				array(
					'max_items' => 4,
					'fields'    => $fields,
					'default'   => array(
						array(
							'title'       => __( 'Starter', 'hosturia-builder' ),
							'description' => __( 'For new projects', 'hosturia-builder' ),
							'monthly'     => '9',
							'yearly'      => '86',
							'feature1'    => __( '1 website', 'hosturia-builder' ),
							'feature2'    => __( 'Email support', 'hosturia-builder' ),
							'button_text' => __( 'Choose Starter', 'hosturia-builder' ),
							'link'        => array( 'url' => '#' ),
						),
						array(
							'title'       => __( 'Business', 'hosturia-builder' ),
							'description' => __( 'For growing teams', 'hosturia-builder' ),
							'monthly'     => '19',
							'yearly'      => '182',
							'feature1'    => __( '10 websites', 'hosturia-builder' ),
							'feature2'    => __( 'Priority support', 'hosturia-builder' ),
							'feature3'    => __( 'Daily backups', 'hosturia-builder' ),
							'button_text' => __( 'Choose Business', 'hosturia-builder' ),
							'link'        => array( 'url' => '#' ),
							'featured'    => true,
							'badge'       => __( 'Popular', 'hosturia-builder' ),
						),
						array(
							'title'       => __( 'Enterprise', 'hosturia-builder' ),
							'description' => __( 'For large companies', 'hosturia-builder' ),
							'monthly'     => '49',
							'yearly'      => '470',
							'feature1'    => __( 'Unlimited websites', 'hosturia-builder' ),
							'feature2'    => __( 'Dedicated manager', 'hosturia-builder' ),
							'button_text' => __( 'Contact us', 'hosturia-builder' ),
							'link'        => array( 'url' => '#' ),
						),
					),
				)
			);

		$c->tab( 'style' )
			->section( 'layout', __( 'Layout', 'hosturia-builder' ) )
			->control(
				'columns',
				'select',
				__( 'Columns', 'hosturia-builder' ),
				array(
					'default'    => array(
						'desktop' => '3',
						'tablet'  => '2',
						'mobile'  => '1',
					),
					'options'    => array(
						'1' => '1',
						'2' => '2',
						'3' => '3',
						'4' => '4',
					),
					'classes'    => 'grid-cols-{value}',
					'target'     => 'grid',
					'responsive' => true,
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		$features = '';
		for ( $i = 1; $i <= self::FEATURES; $i++ ) {
			$features .= '{{#if feature' . $i . '}}<li>{{ feature' . $i . ' }}</li>{{/if}}';
		}

		return '<div {{@attrs}}><div data-toggle><div role="radiogroup" aria-label="' . esc_attr__( 'Billing period', 'hosturia-builder' ) . '">'
			. '<input type="radio" id="hbp-{{ _node }}-m" name="hbp-{{ _node }}" checked><label for="hbp-{{ _node }}-m">{{ monthly_label }}</label>'
			. '<input type="radio" id="hbp-{{ _node }}-y" name="hbp-{{ _node }}" data-yearly><label for="hbp-{{ _node }}-y">{{ yearly_label }}{{#if save}}<small>{{ save }}</small>{{/if}}</label>'
			. '</div></div>'
			. '<div class="tw:grid tw:items-stretch tw:gap-6 {{@class:grid}}">{{#each plans}}<div data-plan data-featured="{{ featured | attr }}">'
			. '{{#if badge}}<span data-badge>{{ badge }}</span>{{/if}}'
			. '<h3 class="tw:m-0 tw:text-xl tw:font-bold">{{ title }}</h3>{{#if description}}<p class="tw:m-0 tw:opacity-80">{{ description }}</p>{{/if}}'
			. '<p class="tw:m-0"><span data-m><strong class="tw:text-4xl tw:font-bold">{{ currency }}{{ monthly }}</strong> {{ per_month }}</span><span data-y><strong class="tw:text-4xl tw:font-bold">{{ currency }}{{ yearly }}</strong> {{ per_year }}</span></p>'
			. '<ul>' . $features . '</ul>'
			. '{{#if button_text}}<a data-button href="{{ link.url | url }}"{{#if link.new_tab}} target="_blank" rel="noopener"{{/if}}>{{ button_text }}</a>{{/if}}'
			. '</div>{{/each}}</div></div>';
	}
}
