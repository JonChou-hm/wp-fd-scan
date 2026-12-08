<?php
/**
 * Social icons widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\General;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Links to social profiles with brand icons (inline SVG). Each link has an
 * accessible name, and opens in a new tab safely.
 */
final class SocialIcons extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'social-icons';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Social icons', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'share-2';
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
		return array( 'social', 'facebook', 'instagram', 'whatsapp', 'links' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:m-0', 'tw:flex', 'tw:list-none', 'tw:flex-wrap', 'tw:gap-2', 'tw:p-0' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'items', __( 'Profiles', 'hosturia-builder' ) )
			->control(
				'items',
				'repeater',
				__( 'Profiles', 'hosturia-builder' ),
				array(
					'fields'  => array(
						array(
							'id'    => 'label',
							'type'  => 'text',
							'label' => __( 'Name', 'hosturia-builder' ),
						),
						array(
							'id'      => 'icon',
							'type'    => 'icon',
							'label'   => __( 'Icon', 'hosturia-builder' ),
							'default' => 'link',
						),
						array(
							'id'    => 'link',
							'type'  => 'link',
							'label' => __( 'Link', 'hosturia-builder' ),
						),
					),
					'default' => array(
						array(
							'label' => 'Facebook',
							'icon'  => 'brand-facebook',
							'link'  => array(
								'url'     => 'https://facebook.com/',
								'new_tab' => true,
							),
						),
						array(
							'label' => 'Instagram',
							'icon'  => 'brand-instagram',
							'link'  => array(
								'url'     => 'https://instagram.com/',
								'new_tab' => true,
							),
						),
						array(
							'label' => 'X',
							'icon'  => 'brand-x',
							'link'  => array(
								'url'     => 'https://x.com/',
								'new_tab' => true,
							),
						),
						array(
							'label' => 'WhatsApp',
							'icon'  => 'brand-whatsapp',
							'link'  => array(
								'url'     => 'https://wa.me/',
								'new_tab' => true,
							),
						),
					),
				)
			);

		$c->tab( 'style' )
			->section( 'style', __( 'Icons', 'hosturia-builder' ) )
			->control(
				'justify',
				'select',
				__( 'Alignment', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => 'start' ),
					'options'    => array(
						'start'  => __( 'Start', 'hosturia-builder' ),
						'center' => __( 'Center', 'hosturia-builder' ),
						'end'    => __( 'End', 'hosturia-builder' ),
					),
					'classes'    => 'justify-{value}',
					'responsive' => true,
				)
			)
			->control(
				'shape',
				'select',
				__( 'Shape', 'hosturia-builder' ),
				array(
					'default' => 'full',
					'options' => array(
						'full' => __( 'Circle', 'hosturia-builder' ),
						'lg'   => __( 'Rounded', 'hosturia-builder' ),
						'none' => __( 'Square', 'hosturia-builder' ),
					),
					'classes' => 'rounded-{value}',
					'target'  => 'link',
				)
			)
			->control(
				'size',
				'select',
				__( 'Size', 'hosturia-builder' ),
				array(
					'default'   => 'md',
					'options'   => array(
						'sm' => 'S',
						'md' => 'M',
						'lg' => 'L',
					),
					'class_map' => array(
						'sm' => 'size-8 text-base',
						'md' => 'size-10 text-xl',
						'lg' => 'size-14 text-2xl',
					),
					'target'    => 'link',
				)
			)
			->control(
				'background',
				'color',
				__( 'Background color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'classes' => 'bg-{value}',
					'target'  => 'link',
					'hover'   => true,
				)
			)
			->control(
				'color',
				'color',
				__( 'Icon color', 'hosturia-builder' ),
				array(
					'default' => 'background',
					'classes' => 'text-{value}',
					'target'  => 'link',
					'hover'   => true,
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<ul {{@attrs}}>{{#each items}}<li><a class="tw:inline-flex tw:items-center tw:justify-center tw:no-underline tw:transition {{@class:link}}" href="{{ link.url | url }}"{{#if link.new_tab}} target="_blank" rel="noopener noreferrer"{{/if}} aria-label="{{ label | attr }}" title="{{ label | attr }}">{{ icon | icon }}</a></li>{{/each}}</ul>';
	}
}
