<?php
/**
 * Nav menu widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Site;

use Hosturia\Builder\Data\MenuRepository;
use Hosturia\Builder\Icons\IconLibrary;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\CommonControls;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A WordPress menu (Appearance → Menus) with drop-downs. On small screens a
 * menu button shows and hides it, with no JavaScript (checkbox + CSS).
 */
final class NavMenu extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'nav-menu';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Nav menu', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'menu';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'site';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'menu', 'navigation', 'header', 'links' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-nav' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'menu', __( 'Menu', 'hosturia-builder' ) )
			->control( 'menu', 'menu', __( 'Menu', 'hosturia-builder' ) )
			->control(
				'layout',
				'select',
				__( 'Layout', 'hosturia-builder' ),
				array(
					'default' => 'horizontal',
					'options' => array(
						'horizontal' => __( 'Horizontal', 'hosturia-builder' ),
						'vertical'   => __( 'Vertical', 'hosturia-builder' ),
					),
				)
			)
			->control(
				'collapse',
				'select',
				__( 'Show the menu button on', 'hosturia-builder' ),
				array(
					'default' => 'md',
					'options' => array(
						'md'   => __( 'Mobile', 'hosturia-builder' ),
						'lg'   => __( 'Mobile and tablet', 'hosturia-builder' ),
						'none' => __( 'Never', 'hosturia-builder' ),
					),
				)
			);

		$c->tab( 'style' )
			->section( 'style', __( 'Links', 'hosturia-builder' ) )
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
					'target'     => 'list',
				)
			)
			->control(
				'active_color',
				'color',
				__( 'Hover and active color', 'hosturia-builder' ),
				array(
					'default' => 'primary',
					'css_var' => '--hb-nav-active',
				)
			)
			->control(
				'gap',
				'select',
				__( 'Space between links', 'hosturia-builder' ),
				array(
					'default' => '1.5rem',
					'options' => array(
						'0.75rem' => 'S',
						'1.5rem'  => 'M',
						'2.5rem'  => 'L',
					),
					'css_var' => '--hb-nav-gap',
				)
			);
		CommonControls::text( $c, 'link', __( 'Link', 'hosturia-builder' ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<nav {{@attrs}} data-layout="{{ layout | attr }}" data-collapse="{{ collapse | attr }}" aria-label="' . esc_attr__( 'Menu', 'hosturia-builder' ) . '">'
					. '<input type="checkbox" id="hb-nav-{{ _node | attr }}"><label for="hb-nav-{{ _node | attr }}" title="' . esc_attr__( 'Menu', 'hosturia-builder' ) . '">' . IconLibrary::svg( 'menu' ) . '<span class="tw:sr-only">' . esc_html__( 'Menu', 'hosturia-builder' ) . '</span></label>'
					. '<ul class="{{@class:list}}">{{#each menu_items}}<li><a class="{{@class:link}}" href="{{ url | url }}"{{#if current}} aria-current="page"{{/if}}>{{ title }}</a>'
					. '{{#if children}}<ul>{{#each children}}<li><a href="{{ url | url }}"{{#if current}} aria-current="page"{{/if}}>{{ title }}</a></li>{{/each}}</ul>{{/if}}</li>{{/each}}</ul></nav>';
	}

	/**
	 * Constructor.
	 *
	 * @param MenuRepository $menus Navigation menus.
	 */
	public function __construct( private readonly MenuRepository $menus ) {}

	/**
	 * {@inheritDoc}
	 */
	public function get_data_source(): string {
		return 'menu';
	}

	/**
	 * Add the menu items (same shape as the editor's boot data).
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	protected function prepare_data( array $data ): array {
		$data['menu_items'] = $this->menus->tree( (int) ( $data['menu'] ?? 0 ) );

		return $data;
	}
}
