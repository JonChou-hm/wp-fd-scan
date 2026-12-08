<?php
/**
 * REST API: /wp-json/sales-lens/v1/...
 *
 * @package SalesLens
 */

namespace SalesLens;

defined( 'ABSPATH' ) || exit;

/**
 * Powers the interactive report screen; also usable by apps, n8n, dashboards.
 */
class Rest_Controller {

	const NS = 'sales-lens/v1';

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Date arg schema.
	 *
	 * @return array
	 */
	private function date_arg() {
		return array(
			'type'              => 'string',
			'pattern'           => '^\d{4}-\d{2}-\d{2}$',
			'sanitize_callback' => 'sanitize_text_field',
		);
	}

	/**
	 * Report args.
	 *
	 * @return array
	 */
	private function report_args() {
		return array(
			'type'          => array(
				'type'    => 'string',
				'enum'    => Range::TYPES,
				'default' => 'month',
			),
			'date'          => $this->date_arg(),
			'start'         => $this->date_arg(),
			'end'           => $this->date_arg(),
			'compare'       => array(
				'type'    => 'string',
				'enum'    => Range::COMPARE_MODES,
				'default' => 'previous',
			),
			'compare_date'  => $this->date_arg(),
			'compare_start' => $this->date_arg(),
			'compare_end'   => $this->date_arg(),
			'granularity'   => array(
				'type' => 'string',
				'enum' => Range::GRANULARITIES,
			),
		);
	}

	/**
	 * Register routes.
	 */
	public function routes() {
		register_rest_route(
			self::NS,
			'/report',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_report' ),
				'permission_callback' => array( $this, 'can_view' ),
				'args'                => $this->report_args(),
			)
		);
		register_rest_route(
			self::NS,
			'/trend',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_trend' ),
				'permission_callback' => array( $this, 'can_view' ),
				'args'                => array(
					'type' => array(
						'type'    => 'string',
						'enum'    => array_keys( Range::TREND ),
						'default' => 'month',
					),
					'date' => $this->date_arg(),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/ai-summary',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'ai_summary' ),
				'permission_callback' => array( $this, 'can_view' ),
				'args'                => $this->report_args(),
			)
		);
	}

	/**
	 * Users who may see WooCommerce reports.
	 *
	 * @return bool
	 */
	public function can_view() {
		return current_user_can( Admin_Page::CAPABILITY );
	}

	/**
	 * Collect report args from a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	private function args_from( \WP_REST_Request $request ) {
		$out = array();
		foreach ( array_keys( $this->report_args() ) as $k ) {
			$out[ $k ] = $request->get_param( $k );
		}
		return $out;
	}

	/**
	 * GET /report.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_report( \WP_REST_Request $request ) {
		$report = Report::get( $this->args_from( $request ) );
		if ( is_wp_error( $report ) ) {
			return $report;
		}
		return rest_ensure_response( Insights::attach_ai( $report ) );
	}

	/**
	 * GET /trend.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_trend( \WP_REST_Request $request ) {
		return rest_ensure_response( Report::trend( $request->get_param( 'type' ), $request->get_param( 'date' ) ) );
	}

	/**
	 * POST /ai-summary – AI text, falling back to rule insights.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function ai_summary( \WP_REST_Request $request ) {
		$report = Report::get( $this->args_from( $request ) );
		if ( is_wp_error( $report ) ) {
			return $report;
		}
		$summary = Insights::ai_summary( $report );
		// (Browser AI runs in the visitor's browser and never calls this endpoint.)
		if ( is_wp_error( $summary ) ) {
			return rest_ensure_response(
				array(
					'source'   => 'rules',
					'summary'  => implode( "\n", $report['insights'] ),
					'ai_error' => $summary->get_error_message(),
				)
			);
		}
		return rest_ensure_response(
			array(
				'source'  => 'ai',
				'summary' => $summary,
			)
		);
	}
}
