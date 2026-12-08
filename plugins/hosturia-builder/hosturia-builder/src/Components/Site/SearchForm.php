<?php
/**
 * Search form widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Site;

use Hosturia\Builder\Icons\IconLibrary;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;

defined( 'ABSPATH' ) || exit;

/**
 * The site search as a real <form role="search"> with a label.
 */
final class SearchForm extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'search-form';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Search form', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'search';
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
		return array( 'search', 'find', 'form' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:flex', 'tw:overflow-hidden', 'tw:border', 'tw:border-surface', 'tw:focus-within:border-primary' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Search form', 'hosturia-builder' ) )
			->control( 'placeholder', 'text', __( 'Placeholder', 'hosturia-builder' ), array( 'default' => __( 'Search…', 'hosturia-builder' ) ) )
			->control( 'button_text', 'text', __( 'Button text (empty for an icon)', 'hosturia-builder' ) );

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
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
			)
			->control(
				'radius',
				'select',
				__( 'Corner radius', 'hosturia-builder' ),
				array(
					'default' => 'lg',
					'options' => StyleOptions::radius(),
					'classes' => 'rounded-{value}',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<form {{@attrs}} role="search" method="get" action="{{ home_url | url }}"><label class="tw:sr-only" for="hb-search-{{ _node | attr }}">' . esc_html__( 'Search for:', 'hosturia-builder' ) . '</label>'
					. '<input class="tw:min-w-0 tw:flex-1 tw:border-0 tw:bg-transparent tw:px-4 tw:py-2.5 tw:text-base tw:outline-none" type="search" id="hb-search-{{ _node | attr }}" name="s" placeholder="{{ placeholder | attr }}">'
					. '<button class="tw:inline-flex tw:items-center tw:gap-2 tw:border-0 tw:px-4 tw:font-semibold tw:transition {{@class:button}}" type="submit">{{#if button_text}}{{ button_text }}{{else}}' . IconLibrary::svg( 'search' ) . '<span class="tw:sr-only">' . esc_html__( 'Search', 'hosturia-builder' ) . '</span>{{/if}}</button></form>';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_data_source(): string {
		return 'site';
	}

	/**
	 * Add the home URL (the search form's action).
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	protected function prepare_data( array $data ): array {
		$data['home_url'] = home_url( '/' );

		return $data;
	}
}
