<?php
/**
 * REST API routes for the admin app.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Providers;

use Flowvia\AutoPrintPackingSlips\Framework\ServiceProvider;
use Flowvia\AutoPrintPackingSlips\Rest\ApiController;
use Flowvia\AutoPrintPackingSlips\Rest\StatusController;
use Flowvia\AutoPrintPackingSlips\Services\PrintService;

defined( 'ABSPATH' ) || exit;

final class RestServiceProvider extends ServiceProvider {

	public function boot(): void {
		( new StatusController( $this->plugin ) )->register();
		add_action(
			'rest_api_init',
			function (): void {
				( new ApiController( $this->plugin, $this->plugin->get( PrintService::class ) ) )->routes();
			}
		);
	}
}
