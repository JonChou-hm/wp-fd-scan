<?php
/**
 * Core wiring: packing slips, printing and email delivery, WooCommerce hooks and housekeeping.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Providers;

use Flowvia\AutoPrintPackingSlips\Framework\Container;
use Flowvia\AutoPrintPackingSlips\Framework\Logger;
use Flowvia\AutoPrintPackingSlips\Framework\ServiceProvider;
use Flowvia\AutoPrintPackingSlips\Integrations\WooCommerce;
use Flowvia\AutoPrintPackingSlips\Services\EmailDelivery;
use Flowvia\AutoPrintPackingSlips\Services\PrintService;
use Flowvia\AutoPrintPackingSlips\Storage\Jobs;

defined( 'ABSPATH' ) || exit;

final class CoreServiceProvider extends ServiceProvider {

	public function register(): void {
		$c = $this->plugin->container();
		$c->singleton( EmailDelivery::class, fn() => new EmailDelivery( $this->plugin ) );
		$c->singleton(
			PrintService::class,
			fn( Container $c ) => new PrintService(
				$c->get( Logger::class ),
				$c->get( EmailDelivery::class ),
				fn(): bool => (bool) $this->plugin->settings()->get( 'slip_prices', false )
			)
		);
	}

	public function boot(): void {
		( new WooCommerce( $this->plugin, $this->plugin->get( PrintService::class ) ) )->register();
		$this->plugin->get( EmailDelivery::class )->register();

		$this->plugin->queue()->recurring(
			'cleanup',
			DAY_IN_SECONDS,
			function (): void {
				$settings = $this->plugin->settings();
				Jobs::purge( max( 1, (int) $settings->get( 'keep_jobs_days', 30 ) ) );
				$this->plugin->logger()->cleanup( max( 1, (int) $settings->get( 'log_retention_days', 30 ) ) );
				// Retries the import of log files left by version 1.0.8 or earlier, if any are still there.
				$this->plugin->logger()->import_legacy_files();
			}
		);
	}

	public function activate(): void {
		$this->plugin->logger()->info(
			'{name} {version} activated.',
			array(
				'name'    => $this->plugin->name(),
				'version' => $this->plugin->version(),
			)
		);
	}
}
