<?php
/**
 * Sticky bar widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Site;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * An announcement fixed at the top or bottom of the screen, with an optional
 * button. Visitors can close it; sticky-bar.js (tiny) remembers that in the
 * browser for the chosen number of days. Without JavaScript it simply stays.
 */
final class StickyBar extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'sticky-bar';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Sticky bar', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'megaphone';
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
		return array( 'announcement', 'bar', 'notice', 'banner', 'sticky', 'offer' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-sticky-bar' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return 'sticky-bar';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'bar', __( 'Announcement', 'hosturia-builder' ) )
			->control( 'text', 'text', __( 'Text', 'hosturia-builder' ), array( 'default' => __( 'Free shipping on orders over $50 this week.', 'hosturia-builder' ) ) )
			->control( 'button_text', 'text', __( 'Button text', 'hosturia-builder' ), array( 'default' => __( 'Shop now', 'hosturia-builder' ) ) )
			->control( 'link', 'link', __( 'Button link', 'hosturia-builder' ), array( 'default' => array( 'url' => '#' ) ) )
			->control(
				'position',
				'select',
				__( 'Position', 'hosturia-builder' ),
				array(
					'default' => 'bottom',
					'options' => array(
						'top'    => __( 'Top of the screen', 'hosturia-builder' ),
						'bottom' => __( 'Bottom of the screen', 'hosturia-builder' ),
					),
				)
			)
			->control( 'dismissible', 'toggle', __( 'Visitors can close it', 'hosturia-builder' ), array( 'default' => true ) )
			->control(
				'remember',
				'select',
				__( 'After closing, hide it for', 'hosturia-builder' ),
				array(
					'default' => '7',
					'options' => array(
						'0'  => __( 'This visit only', 'hosturia-builder' ),
						'1'  => __( '1 day', 'hosturia-builder' ),
						'7'  => __( '7 days', 'hosturia-builder' ),
						'30' => __( '30 days', 'hosturia-builder' ),
					),
				)
			);

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control(
				'background',
				'color',
				__( 'Background', 'hosturia-builder' ),
				array(
					'default' => 'text',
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
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<div {{@attrs}} data-pos="{{ position | attr }}" data-hb-bar="{{ _node | attr }}" data-days="{{ remember | attr }}" role="region" aria-label="' . esc_attr__( 'Announcement', 'hosturia-builder' ) . '">'
			. '<p>{{ text }}</p>'
			. '{{#if button_text}}<a href="{{ link.url | url }}"{{#if link.new_tab}} target="_blank" rel="noopener"{{/if}}>{{ button_text }}</a>{{/if}}'
			. '{{#if dismissible}}<button type="button" data-hb-bar-close hidden aria-label="' . esc_attr__( 'Close the announcement', 'hosturia-builder' ) . '">×</button>{{/if}}'
			. '</div>';
	}
}
