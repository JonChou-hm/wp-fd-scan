<?php
/**
 * Plugin definition: identity, requirements, settings and service providers.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips;

use Flowvia\AutoPrintPackingSlips\Framework\Plugin as BasePlugin;

defined( 'ABSPATH' ) || exit;

final class Plugin extends BasePlugin {

	public function file(): string {
		return FLOWVIA_AUTO_PRINT_PACKING_SLIPS_FILE;
	}

	public function version(): string {
		return FLOWVIA_AUTO_PRINT_PACKING_SLIPS_VERSION;
	}

	public function name(): string {
		return 'Flowvia Auto Print – Packing Slips';
	}

	public function slug(): string {
		return 'flowvia-auto-print-packing-slips';
	}

	public function prefix(): string {
		return 'flowvia_auto_print_packing_slips';
	}

	/** Moves data saved under the generic prefix used up to 1.0.5. */
	protected function before_migrate(): void {
		Database\LegacyPrefix::upgrade( $this->prefix() );
	}

	/**
	 * Documentation lives on the Auto Print Pro – Packing Slips page on flowvia.dk, which has the
	 * setup guide for Free and the Pro information. There is no Danish version of that page yet,
	 * so both languages use the same address.
	 */
	public function docs_url(): string {
		return 'https://flowvia.dk/auto-print-pro-packing-slips/';
	}

	/** Support in the administrator's language. */
	public function support_url(): string {
		return str_starts_with( determine_locale(), 'da' )
			? 'https://flowvia.dk/da/kundesupport/'
			: 'https://flowvia.dk/support/';
	}

	/** Shop managers can manage the printer and the queue (filterable). */
	public function capability(): string {
		return (string) apply_filters( 'flowvia_auto_print_packing_slips_capability', 'manage_woocommerce' );
	}

	protected function requirements(): array {
		return array(
			'php'        => FLOWVIA_AUTO_PRINT_PACKING_SLIPS_MIN_PHP,
			'wp'         => '6.5',
			'extensions' => array( 'mbstring', 'json' ),
			'plugins'    => array( 'WooCommerce' => 'woocommerce/woocommerce.php' ),
		);
	}

	/** Every setting here has a field under Packing Slips → Settings. */
	protected function settings_defaults(): array {
		return array(
			'order_notes'              => true,
			'slip_prices'              => false,
			'keep_jobs_days'           => 30,
			'log_retention_days'       => 30,
			'remove_data_on_uninstall' => false,
		);
	}

	protected function migrations(): array {
		return array(
			Database\Migrations\CreateTables::class,
			Database\Migrations\PrivateLogs::class,
		);
	}

	protected function providers(): array {
		return array(
			Providers\CoreServiceProvider::class,
			Providers\AdminServiceProvider::class,
			Providers\RestServiceProvider::class,
		);
	}
}
