<?php
/**
 * Dashboard statistics routes.
 *
 * @package Nabitrix
 */

namespace Nabitrix\Rest;

use Nabitrix\Bot_Registry;
use Nabitrix\Hit_Repository;
use Nabitrix\Referrer_Registry;
use Nabitrix\Retention;
use Nabitrix\Settings;
use Nabitrix\Stats_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * GET /summary, /timeseries, /top-pages, /bots, /referrals. Read-only, administrators only.
 */
final class Stats_Controller extends Admin_Controller {

	/**
	 * Reads.
	 *
	 * @var Stats_Repository
	 */
	private $stats;

	/**
	 * Wires the repository.
	 *
	 * @param Stats_Repository|null $stats Repository; the live one by default.
	 */
	public function __construct( ?Stats_Repository $stats = null ) {
		$this->stats = $stats ? $stats : new Stats_Repository();
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$range = array( 'range' => $this->range_arg() );

		$routes = array(
			'/summary'    => array( 'summary', $range ),
			'/timeseries' => array(
				'timeseries',
				$range + array(
					'series' => array(
						'type'    => 'string',
						'default' => 'bots',
						'enum'    => array( 'bots', 'referrals' ),
					),
				),
			),
			'/top-pages'  => array(
				'top_pages',
				$range + array(
					'limit' => array(
						'type'              => 'integer',
						'default'           => 10,
						'minimum'           => 1,
						'maximum'           => 50,
						'sanitize_callback' => 'absint',
						'validate_callback' => 'rest_validate_request_arg',
					),
				),
			),
			'/bots'       => array( 'bots', $range ),
			'/referrals'  => array( 'referrals', $range ),
		);

		foreach ( $routes as $route => $definition ) {
			register_rest_route(
				self::REST_NAMESPACE,
				$route,
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, $definition[0] ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => $definition[1],
				)
			);
		}
	}

	/**
	 * GET /summary.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function summary( \WP_REST_Request $request ) {
		$days = (int) $request['range'];

		// False when the previous period reaches past the retention period: its rows are already deleted.
		$comparable = $this->stats->window( $days, 1 )[0] >= Retention::cutoff( wp_date( 'Y-m-d' ), Settings::get()['retention_days'] );

		return rest_ensure_response(
			array_merge(
				array(
					'range'      => $days,
					'comparable' => $comparable,
					'has_data'   => $this->stats->has_data(),
					'capped'     => ( new Hit_Repository() )->new_row_cap_reached_today(),
				),
				$this->stats->summary( $days )
			)
		);
	}

	/**
	 * GET /timeseries.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function timeseries( \WP_REST_Request $request ) {
		$days   = (int) $request['range'];
		$series = 'referrals' === $request['series'] ? 'referrals' : 'bots';

		return rest_ensure_response(
			array(
				'range'  => $days,
				'series' => $series,
				'points' => $this->stats->timeseries( $days, $series ),
			)
		);
	}

	/**
	 * GET /top-pages.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function top_pages( \WP_REST_Request $request ) {
		return rest_ensure_response(
			array( 'pages' => $this->stats->top_pages( (int) $request['range'], (int) $request['limit'] ) )
		);
	}

	/**
	 * GET /bots. Adds name, vendor and class from the registry; bots no longer in it are shown by id.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function bots( \WP_REST_Request $request ) {
		$bots = array();

		foreach ( $this->stats->bots( (int) $request['range'] ) as $row ) {
			$known  = Bot_Registry::get( $row['bot_id'] );
			$bots[] = array(
				'id'        => $row['bot_id'],
				'name'      => $known ? $known['name'] : $row['bot_id'],
				'vendor'    => $known && isset( $known['vendor'] ) ? $known['vendor'] : '',
				'class'     => $known ? $known['class'] : 'unknown',
				'hits'      => $row['hits'],
				'last_seen' => $row['last_seen'],
			);
		}

		return rest_ensure_response( array( 'bots' => $bots ) );
	}

	/**
	 * GET /referrals. Always a lower bound, and the response says so.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function referrals( \WP_REST_Request $request ) {
		$registry = Referrer_Registry::all();
		$sources  = array();
		$total    = 0;

		foreach ( $this->stats->referrals( (int) $request['range'] ) as $row ) {
			$sources[] = array(
				'id'       => $row['source_id'],
				'label'    => isset( $registry[ $row['source_id'] ] ) ? $registry[ $row['source_id'] ]['label'] : $row['source_id'],
				'referrer' => $row['referrer'],
				'utm'      => $row['utm'],
				'beacon'   => $row['beacon'],
				'total'    => $row['total'],
			);
			$total    += $row['total'];
		}

		return rest_ensure_response(
			array(
				'lower_bound' => true,
				'total'       => $total,
				'sources'     => $sources,
			)
		);
	}
}
