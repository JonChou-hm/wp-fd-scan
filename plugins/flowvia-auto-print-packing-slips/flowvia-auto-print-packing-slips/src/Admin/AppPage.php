<?php
/**
 * Packing Slips admin app (WooCommerce submenu): print queue and printer.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Admin;

use Flowvia\AutoPrintPackingSlips\Framework\Admin\AdminPage;

defined( 'ABSPATH' ) || exit;

final class AppPage extends AdminPage {

	public function slug(): string {
		return 'flowvia-auto-print-packing-slips';
	}

	public function title(): string {
		return __( 'Packing Slips', 'flowvia-auto-print-packing-slips' );
	}

	/** The WooCommerce menu shows the full product name, so shops can tell what it is. */
	public function menu_title(): string {
		return __( 'Auto Print – Packing Slips', 'flowvia-auto-print-packing-slips' );
	}

	public function parent(): string {
		return 'woocommerce';
	}

	/** Settings and Logs are separate screens shown as tabs next to Print queue and Printer. */
	public function settings_url(): string {
		return add_query_arg( 'page', $this->slug() . '-settings', admin_url( 'admin.php' ) );
	}

	public function logs_url(): string {
		return add_query_arg( 'page', $this->slug() . '-logs', admin_url( 'admin.php' ) );
	}

	public function render(): void {
		$this->plugin->view()->display(
			'admin/app',
			array(
				'title' => $this->title(),
				'page'  => $this,
			)
		);
	}

	public function enqueue(): void {
		$assets = $this->plugin->assets();
		$assets->style( 'app', 'assets/css/app.css' );
		$handle = $assets->script(
			'app',
			'assets/js/app.js',
			array( 'wp-api-fetch', 'wp-i18n' ),
			array(
				'restNamespace' => $this->plugin->rest_namespace(),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
			),
			'flowviaAutoPrintPackingSlips'
		);
		// Translations come from translate.wordpress.org (wp-content/languages/plugins), so no path is given.
		wp_set_script_translations( $handle, 'flowvia-auto-print-packing-slips' );
	}
}
