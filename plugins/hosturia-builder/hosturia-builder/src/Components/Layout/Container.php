<?php
/**
 * Container widget (flex or grid).
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Layout;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;
use Hosturia\Builder\Widgets\StyleOptions;

defined( 'ABSPATH' ) || exit;

/**
 * One element, no extra wrappers: layout comes straight from Tailwind classes.
 */
final class Container extends AbstractWidget {

	// Width presets in percent (Elementor-style column sizes).
	private const SIZES = array( '10', '16.666', '20', '25', '30', '33.333', '40', '50', '60', '66.666', '70', '75', '80', '90', '100' );

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'container';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Container', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'container';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'layout';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'flex', 'grid', 'columns', 'row' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_container(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'layout', __( 'Layout', 'hosturia-builder' ) )
			->control(
				'display',
				'select',
				__( 'Layout', 'hosturia-builder' ),
				array(
					'default' => 'flex',
					'options' => array(
						'flex' => __( 'Flex', 'hosturia-builder' ),
						'grid' => __( 'Grid', 'hosturia-builder' ),
					),
					'classes' => '{value}',
				)
			)
			->control(
				'direction',
				'select',
				__( 'Direction', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => 'col' ),
					'options'    => array(
						'row'         => __( 'Row', 'hosturia-builder' ),
						'col'         => __( 'Column', 'hosturia-builder' ),
						'row-reverse' => __( 'Row reversed', 'hosturia-builder' ),
						'col-reverse' => __( 'Column reversed', 'hosturia-builder' ),
					),
					'classes'    => 'flex-{value}',
					'responsive' => true,
				)
			)
			->control(
				'columns',
				'select',
				__( 'Grid columns', 'hosturia-builder' ),
				array(
					'default'    => array(),
					'options'    => array_combine( array( '1', '2', '3', '4', '5', '6', '12' ), array( '1', '2', '3', '4', '5', '6', '12' ) ),
					'classes'    => 'grid-cols-{value}',
					'responsive' => true,
				)
			)
			->control(
				'gap',
				'select',
				__( 'Gap', 'hosturia-builder' ),
				array(
					'default'    => array( 'desktop' => '4' ),
					'options'    => StyleOptions::spacing(),
					'classes'    => 'gap-{value}',
					'responsive' => true,
				)
			)
			->control(
				'justify',
				'select',
				__( 'Justify content', 'hosturia-builder' ),
				array(
					'options'    => array(
						'start'   => __( 'Start', 'hosturia-builder' ),
						'center'  => __( 'Center', 'hosturia-builder' ),
						'end'     => __( 'End', 'hosturia-builder' ),
						'between' => __( 'Space between', 'hosturia-builder' ),
						'around'  => __( 'Space around', 'hosturia-builder' ),
						'evenly'  => __( 'Space evenly', 'hosturia-builder' ),
					),
					'classes'    => 'justify-{value}',
					'responsive' => true,
				)
			)
			->control(
				'align',
				'select',
				__( 'Align items', 'hosturia-builder' ),
				array(
					'options'    => array(
						'stretch'  => __( 'Stretch', 'hosturia-builder' ),
						'start'    => __( 'Start', 'hosturia-builder' ),
						'center'   => __( 'Center', 'hosturia-builder' ),
						'end'      => __( 'End', 'hosturia-builder' ),
						'baseline' => __( 'Baseline', 'hosturia-builder' ),
					),
					'classes'    => 'items-{value}',
					'responsive' => true,
				)
			)
			->control( 'wrap', 'toggle', __( 'Wrap items', 'hosturia-builder' ), array( 'classes' => 'flex-wrap' ) )
			->control(
				'size',
				'select',
				__( 'Width in its row', 'hosturia-builder' ),
				array(
					'options'    => self::size_options(),
					'class_map'  => self::size_classes(),
					'responsive' => true,
				)
			)
			->control(
				'tag',
				'select',
				__( 'HTML tag', 'hosturia-builder' ),
				array(
					'default' => 'div',
					'options' => array(
						'div'     => 'div',
						'section' => 'section',
						'article' => 'article',
						'nav'     => 'nav',
						'aside'   => 'aside',
					),
				)
			);

		$c->tab( 'style' )
			->section( 'box', __( 'Box', 'hosturia-builder' ) )
			->control( 'background', 'color', __( 'Background color', 'hosturia-builder' ), array( 'classes' => 'bg-{value}' ) )
			->control( 'color', 'color', __( 'Text color', 'hosturia-builder' ), array( 'classes' => 'text-{value}' ) )
			->control(
				'radius',
				'select',
				__( 'Corner radius', 'hosturia-builder' ),
				array(
					'options' => StyleOptions::radius(),
					'classes' => 'rounded-{value}',
				)
			)
			->control(
				'shadow',
				'select',
				__( 'Shadow', 'hosturia-builder' ),
				array(
					'options' => StyleOptions::shadows(),
					'classes' => 'shadow-{value}',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		return '<{{ tag }} {{@attrs}}>{{@children}}</{{ tag }}>';
	}

	/**
	 * Column widths offered for a container inside a row (percent of the row).
	 *
	 * @return array<string, string>
	 */
	private static function size_options(): array {
		$options = array(
			'fill' => __( 'Fill the space', 'hosturia-builder' ),
			'auto' => __( 'Fit the content', 'hosturia-builder' ),
		);
		foreach ( self::SIZES as $percent ) {
			$options[ $percent ] = $percent . '%';
		}

		return $options;
	}

	/**
	 * Classes per width. Widths are flex bases that may shrink together, so
	 * columns keep their proportions and always fit beside the gap.
	 *
	 * @return array<string, string>
	 */
	private static function size_classes(): array {
		$classes = array(
			'fill' => 'min-w-0 flex-1',
			'auto' => 'basis-auto grow-0 shrink-0',
		);
		foreach ( self::SIZES as $percent ) {
			$classes[ $percent ] = 'min-w-0 grow-0 basis-[' . $percent . '%]';
		}

		return $classes;
	}
}
