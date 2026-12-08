<?php
/**
 * Google map widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Media;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;

defined( 'ABSPATH' ) || exit;

/**
 * An embedded Google map of an address. Lazy loaded, needs no API key, and
 * has a fixed height so it never shifts the layout.
 */
final class GoogleMap extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'google-map';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Google map', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'map-pin';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'media';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'map', 'location', 'address' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:block', 'tw:w-full', 'tw:border-0' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'map', __( 'Map', 'hosturia-builder' ) )
			->control( 'address', 'text', __( 'Address', 'hosturia-builder' ), array( 'default' => '' ) )
			->control(
				'zoom',
				'number',
				__( 'Zoom', 'hosturia-builder' ),
				array(
					'default' => 14,
					'min'     => 1,
					'max'     => 20,
				)
			);

		$c->tab( 'style' )
			->section( 'style', __( 'Map', 'hosturia-builder' ) )
			->control(
				'height',
				'select',
				__( 'Height', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => '96' ),
					'options'    => array(
						'64'  => 'S',
						'96'  => 'M',
						'128' => 'L',
						'160' => 'XL',
					),
					'classes'    => 'h-{value}',
					'responsive' => true,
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
		return '{{#if address}}<iframe {{@attrs}} src="https://maps.google.com/maps?q={{ address | encode }}&amp;z={{ zoom | attr }}&amp;output=embed" title="{{ address | attr }}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>{{else}}<div {{@attrs}} data-hb-map-empty></div>{{/if}}';
	}
}
