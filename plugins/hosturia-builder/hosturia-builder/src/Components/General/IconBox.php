<?php
/**
 * Icon box widget.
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
 * Icon, title and description: the classic feature or service box.
 */
final class IconBox extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'icon-box';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Icon box', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'sparkles';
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
		return array( 'feature', 'service', 'card' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:flex', 'tw:gap-4' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Content', 'hosturia-builder' ) )
			->control( 'icon', 'icon', __( 'Icon', 'hosturia-builder' ), array( 'default' => 'rocket' ) )
			->control(
				'title',
				'text',
				__( 'Title', 'hosturia-builder' ),
				array(
					'default' => __( 'Fast and secure', 'hosturia-builder' ),
					'inline'  => true,
				)
			)
			->control(
				'description',
				'textarea',
				__( 'Description', 'hosturia-builder' ),
				array( 'default' => __( 'Describe this feature in one or two short sentences.', 'hosturia-builder' ) )
			)
			->control( 'link', 'link', __( 'Link', 'hosturia-builder' ) );
		CommonControls::title_tag( $c );

		$c->tab( 'style' )
			->section( 'layout', __( 'Layout', 'hosturia-builder' ) )
			->control(
				'position',
				'select',
				__( 'Icon position', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => 'top' ),
					'options'    => array(
						'top'   => __( 'Top', 'hosturia-builder' ),
						'start' => __( 'Start', 'hosturia-builder' ),
					),
					'class_map'  => array(
						'top'   => 'flex-col',
						'start' => 'flex-row items-start',
					),
					'responsive' => true,
				)
			);
		CommonControls::alignment( $c, 'start' );
		$c->section( 'icon_style', __( 'Icon', 'hosturia-builder' ) );
		CommonControls::icon( $c, 'md' );
		$c->section( 'text_style', __( 'Text', 'hosturia-builder' ) );
		CommonControls::text( $c, 'title', __( 'Title', 'hosturia-builder' ) );
		CommonControls::text( $c, 'description', __( 'Description', 'hosturia-builder' ), 'muted' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}}>{{#if icon}}<span class="tw:inline-flex tw:shrink-0 tw:transition {{@class:icon}}">{{ icon | icon }}</span>{{/if}}'
					. '<div class="tw:flex tw:flex-col tw:gap-2"><{{ title_tag }} class="tw:m-0 tw:text-xl tw:font-semibold {{@class:title}}">'
					. '{{#if link.url}}<a class="tw:text-inherit tw:no-underline" href="{{ link.url | url }}"{{#if link.new_tab}} target="_blank" rel="noopener"{{/if}}>{{ title }}</a>{{else}}{{ title }}{{/if}}</{{ title_tag }}>'
					. '{{#if description}}<p class="tw:m-0 tw:leading-relaxed {{@class:description}}">{{ description }}</p>{{/if}}</div></div>';
	}
}
