<?php
/**
 * REST API for the admin app (shop managers only):
 * config, the printer (/printer: set up or edit, delete, test print) and
 * the queue (list, view, reprint, cancel, delete, purge).
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Rest;

use Flowvia\AutoPrintPackingSlips\Framework\Plugin;
use Flowvia\AutoPrintPackingSlips\Framework\Rest\Controller;
use Flowvia\AutoPrintPackingSlips\Services\EmailDelivery;
use Flowvia\AutoPrintPackingSlips\Services\PrintService;
use Flowvia\AutoPrintPackingSlips\Slip\PackingSlip;
use Flowvia\AutoPrintPackingSlips\Storage\Jobs;
use Flowvia\AutoPrintPackingSlips\Storage\Printers;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class ApiController extends Controller {

	private const PER_PAGE = 25;

	public function __construct( Plugin $plugin, private PrintService $printing ) {
		parent::__construct( $plugin );
	}

	public function routes(): void {
		$id = '(?P<id>\d+)';
		$this->register_route( '/config', WP_REST_Server::READABLE, array( $this, 'config' ) );

		$this->register_route( '/printer', WP_REST_Server::READABLE, array( $this, 'printer' ) );
		$this->register_route( '/printer', WP_REST_Server::CREATABLE, array( $this, 'save_printer' ) );
		$this->register_route( '/printer', WP_REST_Server::DELETABLE, array( $this, 'delete_printer' ) );
		$this->register_route( '/printer/test', WP_REST_Server::CREATABLE, array( $this, 'test_printer' ) );

		$this->register_route( '/jobs', WP_REST_Server::READABLE, array( $this, 'jobs' ) );
		$this->register_route( '/jobs/purge', WP_REST_Server::CREATABLE, array( $this, 'purge' ) );
		$this->register_route( "/jobs/{$id}", WP_REST_Server::READABLE, array( $this, 'job' ) );
		$this->register_route( "/jobs/{$id}", WP_REST_Server::DELETABLE, array( $this, 'delete_job' ) );
		$this->register_route( "/jobs/{$id}/reprint", WP_REST_Server::CREATABLE, array( $this, 'reprint' ) );
		$this->register_route( "/jobs/{$id}/cancel", WP_REST_Server::CREATABLE, array( $this, 'cancel' ) );
	}

	public function config(): WP_REST_Response {
		return $this->success(
			array(
				'sender'       => EmailDelivery::sender(),
				'auto_status'  => wc_get_order_status_name( 'processing' ),
				'settings_url' => esc_url_raw( admin_url( 'admin.php?page=' . $this->plugin->slug() . '-settings' ) ),
			)
		);
	}

	/** The printer, or null before it is set up. */
	public function printer(): WP_REST_Response {
		$printer = Printers::current();
		return $this->success( $printer ? $this->present_printer( $printer ) : null );
	}

	/** Sets up the printer, or saves changes to it. */
	public function save_printer( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$data = Printers::sanitize( (array) $request->get_json_params() );
		if ( is_string( $data ) ) {
			return $this->error( 'invalid_printer', $data );
		}
		$id      = Printers::save( $data );
		$printer = (array) Printers::get( $id );
		$this->printing->send_waiting( $printer );
		return $this->success( $this->present_printer( $printer ) );
	}

	public function delete_printer(): WP_REST_Response|\WP_Error {
		$printer = Printers::current();
		if ( ! $printer ) {
			return $this->error( 'not_found', __( 'Printer not found.', 'flowvia-auto-print-packing-slips' ), 404 );
		}
		Printers::delete( $printer['id'] );
		return $this->success( array( 'deleted' => true ) );
	}

	public function test_printer(): WP_REST_Response|\WP_Error {
		$printer = Printers::current();
		if ( ! $printer ) {
			return $this->error( 'not_found', __( 'Printer not found.', 'flowvia-auto-print-packing-slips' ), 404 );
		}
		return $this->success( array( 'job' => $this->printing->test( $printer ) ) );
	}


	public function jobs( WP_REST_Request $request ): WP_REST_Response {
		$page   = max( 1, (int) $request->get_param( 'page' ) );
		$result = Jobs::search(
			array(
				'status'   => (string) $request->get_param( 'status' ),
				'order_id' => $this->order_id( (string) $request->get_param( 'order' ) ),
			),
			self::PER_PAGE,
			$page
		);

		return $this->success(
			array(
				'jobs'   => array_map( array( $this, 'present_job' ), $result['jobs'] ),
				'total'  => $result['total'],
				'pages'  => max( 1, (int) ceil( $result['total'] / self::PER_PAGE ) ),
				'page'   => $page,
				'counts' => Jobs::counts(),
			)
		);
	}

	public function job( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$job = Jobs::get( (int) $request['id'] );
		if ( ! $job ) {
			return $this->error( 'not_found', __( 'Job not found.', 'flowvia-auto-print-packing-slips' ), 404 );
		}
		$printer = Printers::get( $job['printer_id'] );
		$html    = PackingSlip::from_payload( (string) $job['payload'] )->to_html();
		$kind    = 'a4';
		return $this->success(
			array_merge(
				$this->present_job( $job + array( 'printer_name' => $printer['name'] ?? '' ) ),
				array(
					'html' => $html,
					'kind' => $kind,
				)
			)
		);
	}

	public function reprint( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$job = Jobs::get( (int) $request['id'] );
		if ( ! $job || ! Printers::get( $job['printer_id'] ) ) {
			return $this->error( 'not_found', __( 'Job not found.', 'flowvia-auto-print-packing-slips' ), 404 );
		}
		$new = $this->printing->reprint( $job );
		if ( ! $new ) {
			return $this->error( 'not_reprintable', __( 'This job cannot be printed again: its order no longer exists.', 'flowvia-auto-print-packing-slips' ) );
		}
		return $this->success( array( 'job' => $new ) );
	}

	public function cancel( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
		$job = Jobs::get( (int) $request['id'] );
		if ( ! $job || ! in_array( $job['status'], array( 'pending', 'printing' ), true ) ) {
			return $this->error( 'not_cancellable', __( 'Only waiting jobs can be cancelled.', 'flowvia-auto-print-packing-slips' ) );
		}
		Jobs::update( $job['id'], array( 'status' => 'cancelled' ) );
		return $this->success( array( 'cancelled' => true ) );
	}

	public function delete_job( WP_REST_Request $request ): WP_REST_Response {
		Jobs::delete( (int) $request['id'] );
		return $this->success( array( 'deleted' => true ) );
	}

	public function purge(): WP_REST_Response {
		return $this->success( array( 'deleted' => Jobs::purge() ) );
	}

	/** @param array<string, mixed> $printer */
	private function present_printer( array $printer ): array {
		$pending = Jobs::pending_per_printer();
		return array(
			'id'         => $printer['id'],
			'name'       => $printer['name'],
			'email'      => $printer['email'],
			'enabled'    => $printer['enabled'],
			'auto_print' => $printer['auto_print'],
			'pending'    => $pending[ $printer['id'] ] ?? 0,
		);
	}

	/** @param array<string, mixed> $job */
	private function present_job( array $job ): array {
		$order = $job['order_id'] ? wc_get_order( $job['order_id'] ) : null;
		unset( $job['payload'] );
		return array_merge(
			$job,
			array(
				'order_number' => $order instanceof \WC_Order ? $order->get_order_number() : '',
				'order_url'    => $order instanceof \WC_Order ? esc_url_raw( $order->get_edit_order_url() ) : '',
				'user'         => $job['user_id'] ? ( get_userdata( $job['user_id'] )->display_name ?? '' ) : '',
			)
		);
	}

	/** "#1234" / "1234" → order ID. */
	private function order_id( string $value ): int {
		$value = ltrim( trim( $value ), '#' );
		return ctype_digit( $value ) ? (int) $value : 0;
	}
}
