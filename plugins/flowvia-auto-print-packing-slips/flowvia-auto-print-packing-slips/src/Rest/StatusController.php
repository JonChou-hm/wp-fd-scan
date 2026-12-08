<?php
/**
 * GET /wp-json/flowvia-auto-print-packing-slips/v1/status - health/info endpoint (shop managers only).
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Rest;

use Flowvia\AutoPrintPackingSlips\Framework\Plugin;
use Flowvia\AutoPrintPackingSlips\Framework\Rest\Controller;
use Flowvia\AutoPrintPackingSlips\Storage\Jobs;
use Flowvia\AutoPrintPackingSlips\Storage\Printers;

defined( 'ABSPATH' ) || exit;

final class StatusController extends Controller {

	public function routes(): void {
		$this->register_route( '/status', \WP_REST_Server::READABLE, array( $this, 'status' ) );
	}

	public function status(): \WP_REST_Response {
		return $this->success(
			array(
				'plugin'           => $this->plugin->name(),
				'version'          => $this->plugin->version(),
				'framework'        => Plugin::FRAMEWORK_VERSION,
				'db_version'       => $this->plugin->migrator()->current_version(),
				'action_scheduler' => $this->plugin->queue()->uses_action_scheduler(),
				'printer'          => null !== Printers::current(),
				'jobs'             => Jobs::counts(),
				'environment'      => wp_get_environment_type(),
			)
		);
	}
}
