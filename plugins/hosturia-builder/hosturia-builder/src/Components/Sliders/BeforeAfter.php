<?php
/**
 * Before / after widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Sliders;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;

defined( 'ABSPATH' ) || exit;

/**
 * Two pictures on top of each other with a divider to drag: the "before"
 * picture is clipped at the divider. The divider is a native range input, so
 * it works with the keyboard and screen readers; compare.js (tiny, only on
 * pages with this widget) moves it.
 */
final class BeforeAfter extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'before-after';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Before / after', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'square-split-horizontal';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'sliders';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'before', 'after', 'compare', 'comparison', 'image' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-compare' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return 'compare';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'images', __( 'Pictures', 'hosturia-builder' ) )
			->control( 'before', 'image', __( 'Before', 'hosturia-builder' ) )
			->control( 'after', 'image', __( 'After', 'hosturia-builder' ) )
			->control( 'before_label', 'text', __( 'Before label', 'hosturia-builder' ), array( 'default' => __( 'Before', 'hosturia-builder' ) ) )
			->control( 'after_label', 'text', __( 'After label', 'hosturia-builder' ), array( 'default' => __( 'After', 'hosturia-builder' ) ) )
			->control(
				'position',
				'number',
				__( 'Start position (%)', 'hosturia-builder' ),
				array(
					'default'  => 50,
					'min'      => 0,
					'max'      => 100,
					'css_var'  => '--hb-pos',
					'css_unit' => '%',
				)
			)
			->control( 'vertical', 'toggle', __( 'Compare top and bottom', 'hosturia-builder' ) );

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'radius',
				'select',
				__( 'Corner radius', 'hosturia-builder' ),
				array(
					'default' => 'xl',
					'options' => StyleOptions::radius(),
					'classes' => 'rounded-{value}',
				)
			)
			->control(
				'ratio',
				'select',
				__( 'Shape', 'hosturia-builder' ),
				array(
					'default' => 'video',
					'options' => array(
						'square' => '1:1',
						'video'  => '16:9',
						'[4/3]'  => '4:3',
						'[3/4]'  => '3:4',
					),
					'classes' => 'aspect-{value}',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}} data-hb-compare data-vertical="{{ vertical | attr }}">'
			. '<div class="tw:h-full" data-after>{{ after | image:large }}</div>'
			. '<div class="tw:h-full" data-before>{{ before | image:large }}</div>'
			. '<span data-handle aria-hidden="true"></span>'
			. '{{#if before_label}}<span data-label="before">{{ before_label }}</span>{{/if}}'
			. '{{#if after_label}}<span data-label="after">{{ after_label }}</span>{{/if}}'
			. '<input type="range" min="0" max="100" step="1" value="{{ position | attr }}" aria-label="' . esc_attr__( 'Move the divider between the two pictures', 'hosturia-builder' ) . '">'
			. '</div>';
	}
}
