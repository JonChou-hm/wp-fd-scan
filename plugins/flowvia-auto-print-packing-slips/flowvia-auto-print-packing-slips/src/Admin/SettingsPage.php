<?php
/**
 * Packing Slips → Settings: packing slip content, printing behaviour and housekeeping.
 * The printer itself is managed in the app (Packing Slips → Printer).
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Admin;

use Flowvia\AutoPrintPackingSlips\Framework\Admin\SettingsPage as BaseSettingsPage;
use Flowvia\AutoPrintPackingSlips\Framework\Plugin;

defined( 'ABSPATH' ) || exit;

final class SettingsPage extends BaseSettingsPage {

	public function __construct( Plugin $plugin, private string $parent_slug ) {
		parent::__construct( $plugin );
	}

	public function slug(): string {
		return 'flowvia-auto-print-packing-slips-settings';
	}

	public function title(): string {
		return __( 'Settings', 'flowvia-auto-print-packing-slips' );
	}

	public function menu_title(): string {
		return __( 'Packing Slips Settings', 'flowvia-auto-print-packing-slips' );
	}

	public function parent(): string {
		return $this->parent_slug;
	}

	protected function fields(): array {
		$sections = array(
			'slip'     => array(
				'title'       => __( 'Packing slips', 'flowvia-auto-print-packing-slips' ),
				'description' => __( 'The packing slip shows the shop, order number and date, addresses, shipping and payment method, the items with quantities, and the customer note.', 'flowvia-auto-print-packing-slips' ),
				'fields'      => array(
					'slip_prices' => array(
						'type'           => 'checkbox',
						'label'          => __( 'Prices', 'flowvia-auto-print-packing-slips' ),
						'checkbox_label' => __( 'Show prices and order totals on the packing slip', 'flowvia-auto-print-packing-slips' ),
					),
				),
			),
			'printing' => array(
				'title'  => __( 'Printing', 'flowvia-auto-print-packing-slips' ),
				'fields' => array(
					'order_notes'     => array(
						'type'           => 'checkbox',
						'label'          => __( 'Order notes', 'flowvia-auto-print-packing-slips' ),
						'checkbox_label' => __( 'Add a private order note when an order is printed or sent, or when it fails', 'flowvia-auto-print-packing-slips' ),
					),
				),
			),
			'general'  => array(
				'title'  => __( 'Housekeeping', 'flowvia-auto-print-packing-slips' ),
				'fields' => array(
					'keep_jobs_days'           => array(
						'type'    => 'number',
						'label'   => __( 'Keep finished jobs (days)', 'flowvia-auto-print-packing-slips' ),
						'min'     => 1,
						'max'     => 365,
						'default' => 30,
					),
					'log_retention_days'       => array(
						'type'    => 'number',
						'label'   => __( 'Keep logs (days)', 'flowvia-auto-print-packing-slips' ),
						'min'     => 1,
						'max'     => 365,
						'default' => 30,
					),
					'remove_data_on_uninstall' => array(
						'type'           => 'checkbox',
						'label'          => __( 'Uninstall', 'flowvia-auto-print-packing-slips' ),
						'checkbox_label' => __( 'Delete printers, the print queue and logs when the plugin is deleted', 'flowvia-auto-print-packing-slips' ),
					),
				),
			),
		);

		/**
		 * Filters the settings sections.
		 * Fields are saved under their key in the plugin settings.
		 *
		 * @param array<string, array> $sections
		 */
		return (array) apply_filters( 'flowvia_auto_print_packing_slips_settings_sections', $sections );
	}

	protected function validate( string $key, mixed $value, array $field ): ?string {
		if ( 'number' === ( $field['type'] ?? '' ) && ( $value < ( $field['min'] ?? 0 ) || $value > ( $field['max'] ?? PHP_INT_MAX ) ) ) {
			/* translators: 1: field label, 2: minimum, 3: maximum */
			return sprintf( __( '%1$s must be between %2$s and %3$s.', 'flowvia-auto-print-packing-slips' ), $field['label'], $field['min'], $field['max'] );
		}
		return null;
	}
}
