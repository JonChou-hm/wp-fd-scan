<?php
/**
 * Comparison table widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\General;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Features in rows, plans or products in up to four columns. Cells that say
 * "yes" or "no" (or ✓ ✗ نعم لا) show a check or a cross; any other text
 * shows as typed. One column can be highlighted. A real <table> with headers.
 */
final class ComparisonTable extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'comparison-table';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Comparison table', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'table-2';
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
		return array( 'comparison', 'compare', 'table', 'features', 'plans', 'versus' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-compare-table' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'columns', __( 'Columns', 'hosturia-builder' ) )
			->control(
				'cols',
				'select',
				__( 'Number of columns', 'hosturia-builder' ),
				array(
					'default' => '3',
					'options' => array(
						'2' => '2',
						'3' => '3',
						'4' => '4',
					),
				)
			)
			->control( 'col1', 'text', __( 'Column 1', 'hosturia-builder' ), array( 'default' => __( 'Basic', 'hosturia-builder' ) ) )
			->control( 'col2', 'text', __( 'Column 2', 'hosturia-builder' ), array( 'default' => __( 'Plus', 'hosturia-builder' ) ) )
			->control( 'col3', 'text', __( 'Column 3', 'hosturia-builder' ), array( 'default' => __( 'Business', 'hosturia-builder' ) ) )
			->control( 'col4', 'text', __( 'Column 4', 'hosturia-builder' ) )
			->control(
				'highlight',
				'select',
				__( 'Highlight a column', 'hosturia-builder' ),
				array(
					'default' => '2',
					'options' => array(
						'0' => __( 'None', 'hosturia-builder' ),
						'1' => '1',
						'2' => '2',
						'3' => '3',
						'4' => '4',
					),
				)
			)
			->section( 'rows', __( 'Rows', 'hosturia-builder' ) )
			->control(
				'rows',
				'repeater',
				__( 'Rows (type yes or no for a check or a cross)', 'hosturia-builder' ),
				array(
					'max_items' => 40,
					'fields'    => array(
						array(
							'id'    => 'label',
							'type'  => 'text',
							'label' => __( 'Feature', 'hosturia-builder' ),
						),
						array(
							'id'    => 'c1',
							'type'  => 'text',
							'label' => __( 'Column 1', 'hosturia-builder' ),
						),
						array(
							'id'    => 'c2',
							'type'  => 'text',
							'label' => __( 'Column 2', 'hosturia-builder' ),
						),
						array(
							'id'    => 'c3',
							'type'  => 'text',
							'label' => __( 'Column 3', 'hosturia-builder' ),
						),
						array(
							'id'    => 'c4',
							'type'  => 'text',
							'label' => __( 'Column 4', 'hosturia-builder' ),
						),
					),
					'default'   => array(
						array(
							'label' => __( 'Websites', 'hosturia-builder' ),
							'c1'    => '1',
							'c2'    => '10',
							'c3'    => __( 'Unlimited', 'hosturia-builder' ),
						),
						array(
							'label' => __( 'Free domain', 'hosturia-builder' ),
							'c1'    => 'no',
							'c2'    => 'yes',
							'c3'    => 'yes',
						),
						array(
							'label' => __( 'Daily backups', 'hosturia-builder' ),
							'c1'    => 'yes',
							'c2'    => 'yes',
							'c3'    => 'yes',
						),
						array(
							'label' => __( 'Priority support', 'hosturia-builder' ),
							'c1'    => 'no',
							'c2'    => 'no',
							'c3'    => 'yes',
						),
					),
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		$cells = '';
		for ( $i = 1; $i <= 4; $i++ ) {
			$cells .= '<td data-v="{{ c' . $i . ' | attr }}"><span>{{ c' . $i . ' }}</span></td>';
		}

		return '<div {{@attrs}} data-cols="{{ cols | attr }}" data-highlight="{{ highlight | attr }}"><table>'
			. '<thead><tr><td></td><th scope="col">{{ col1 }}</th><th scope="col">{{ col2 }}</th><th scope="col">{{ col3 }}</th><th scope="col">{{ col4 }}</th></tr></thead>'
			. '<tbody>{{#each rows}}<tr><th scope="row">{{ label }}</th>' . $cells . '</tr>{{/each}}</tbody>'
			. '</table></div>';
	}
}
