<?php
/**
 * Call to action widget.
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
 * A title, a short text and a button in one block. The background (color,
 * gradient or image) is set in the Advanced tab like any element.
 */
final class CallToAction extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'call-to-action';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Call to action', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'zap';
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
		return array( 'cta', 'banner', 'promo' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:flex', 'tw:gap-6', 'tw:rounded-2xl', 'tw:p-10', 'tw:max-md:p-6' );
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
				'title',
				'text',
				__( 'Title', 'hosturia-builder' ),
				array(
					'default' => __( 'Ready to start?', 'hosturia-builder' ),
					'inline'  => true,
				)
			)
			->control(
				'description',
				'textarea',
				__( 'Description', 'hosturia-builder' ),
				array( 'default' => __( 'Launch your website today. No credit card needed.', 'hosturia-builder' ) )
			)
			->control( 'button_text', 'text', __( 'Button text', 'hosturia-builder' ), array( 'default' => __( 'Start now', 'hosturia-builder' ) ) )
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
		CommonControls::title_tag( $c, 'h2' );

		$c->tab( 'style' )
			->section( 'layout', __( 'Layout', 'hosturia-builder' ) )
			->control(
				'layout',
				'select',
				__( 'Layout', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => 'row' ),
					'options'    => array(
						'row'    => __( 'Side by side', 'hosturia-builder' ),
						'column' => __( 'Stacked', 'hosturia-builder' ),
					),
					'class_map'  => array(
						'row'    => 'flex-row items-center justify-between',
						'column' => 'flex-col items-center text-center',
					),
					'responsive' => true,
				)
			)
			->control(
				'background',
				'color',
				__( 'Background color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'bg-{value}',
				)
			)
			->control(
				'color',
				'color',
				__( 'Text color', 'hosturia-builder' ),
				array(
					'default' => 'background',
					'classes' => 'text-{value}',
				)
			)
			->control(
				'button_background',
				'color',
				__( 'Button color', 'hosturia-builder' ),
				array(
					'default' => 'background',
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
					'default' => 'primary',
					'classes' => 'text-{value}',
					'target'  => 'button',
				)
			);
		CommonControls::text( $c, 'title', __( 'Title', 'hosturia-builder' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}}><div class="tw:flex tw:max-w-2xl tw:flex-col tw:gap-2"><{{ title_tag }} class="tw:m-0 tw:text-3xl tw:font-bold {{@class:title}}">{{ title }}</{{ title_tag }}>'
					. '{{#if description}}<p class="tw:m-0 tw:text-lg tw:opacity-90">{{ description }}</p>{{/if}}</div>'
					. '{{#if button_text}}<a class="tw:inline-flex tw:shrink-0 tw:rounded-lg tw:px-6 tw:py-3 tw:font-semibold tw:no-underline tw:transition {{@class:button}}" href="{{ button_link.url | url }}"{{#if button_link.new_tab}} target="_blank" rel="noopener"{{/if}}>{{ button_text }}</a>{{/if}}</div>';
	}
}
