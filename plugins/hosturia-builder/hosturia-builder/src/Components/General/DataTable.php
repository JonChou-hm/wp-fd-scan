<?php
/**
 * Data table widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\General;

use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A simple, accessible table: a header row and up to five columns. On phones
 * it scrolls sideways or shows one card per row (each value with its header).
 */
final class DataTable extends AbstractWidget {

	// Columns a table can have.
	private const COLUMNS = 5;

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'data-table';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Table', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'table';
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
		return array( 'table', 'data', 'rows', 'columns', 'list', 'specifications' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-data-table' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$fields = array();
		for ( $i = 1; $i <= self::COLUMNS; $i++ ) {
			$fields[] = array(
				'id'    => 'c' . $i,
				'type'  => 'text',
				/* translators: %d: column number. */
				'label' => sprintf( __( 'Column %d', 'hosturia-builder' ), $i ),
			);
		}

		$c->tab( 'content' )
			->section( 'head', __( 'Header row', 'hosturia-builder' ) )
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
						'5' => '5',
					),
				)
			)
			->control( 'h1', 'text', __( 'Column 1', 'hosturia-builder' ), array( 'default' => __( 'Plan', 'hosturia-builder' ) ) )
			->control( 'h2', 'text', __( 'Column 2', 'hosturia-builder' ), array( 'default' => __( 'Storage', 'hosturia-builder' ) ) )
			->control( 'h3', 'text', __( 'Column 3', 'hosturia-builder' ), array( 'default' => __( 'Price', 'hosturia-builder' ) ) )
			->control( 'h4', 'text', __( 'Column 4', 'hosturia-builder' ) )
			->control( 'h5', 'text', __( 'Column 5', 'hosturia-builder' ) )
			->section( 'rows', __( 'Rows', 'hosturia-builder' ) )
			->control(
				'rows',
				'repeater',
				__( 'Rows', 'hosturia-builder' ),
				array(
					'max_items' => 100,
					'fields'    => $fields,
					'default'   => array(
						array(
							'c1' => __( 'Starter', 'hosturia-builder' ),
							'c2' => '10 GB',
							'c3' => '$9',
						),
						array(
							'c1' => __( 'Business', 'hosturia-builder' ),
							'c2' => '50 GB',
							'c3' => '$19',
						),
						array(
							'c1' => __( 'Enterprise', 'hosturia-builder' ),
							'c2' => '200 GB',
							'c3' => '$49',
						),
					),
				)
			);

		$c->tab( 'style' )
			->section( 'style', __( 'Style', 'hosturia-builder' ) )
			->control( 'striped', 'toggle', __( 'Striped rows', 'hosturia-builder' ), array( 'default' => true ) )
			->control( 'stack', 'toggle', __( 'One card per row on phones', 'hosturia-builder' ), array( 'default' => true ) )
			->control(
				'head_color',
				'color',
				__( 'Header background', 'hosturia-builder' ),
				array(
					'default' => 'surface',
					'css_var' => '--hb-head',
				)
			);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		$head  = '';
		$cells = '';
		for ( $i = 1; $i <= self::COLUMNS; $i++ ) {
			$head  .= '<th scope="col">{{ h' . $i . ' }}</th>';
			$cells .= '<td data-label="{{ h' . $i . ' | attr }}">{{ c' . $i . ' }}</td>';
		}

		return '<div {{@attrs}} data-cols="{{ cols | attr }}" data-striped="{{ striped | attr }}" data-stack="{{ stack | attr }}"><table>'
			. '<thead><tr>' . $head . '</tr></thead><tbody>{{#each rows}}<tr>' . $cells . '</tr>{{/each}}</tbody></table></div>';
	}
}
