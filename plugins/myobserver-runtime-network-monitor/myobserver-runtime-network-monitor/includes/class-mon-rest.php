<?php
/**
 * REST API routes.
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MyObserver_Network_REST {
	/**
	 * Singleton instance.
	 *
	 * @var MyObserver_Network_REST|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return MyObserver_Network_REST
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'myobserver-network/v1',
			'/health',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'health' ),
				'permission_callback' => array( $this, 'admin_permissions' ),
			)
		);

		register_rest_route(
			'myobserver-network/v1',
			'/logs',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'logs' ),
				'permission_callback' => array( $this, 'admin_permissions' ),
				'args'                => array(
					'log_type'  => array(
						'type'              => 'string',
						'default'           => 'all',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'limit'     => array(
						'type'              => 'integer',
						'default'           => 200,
						'sanitize_callback' => 'absint',
					),
					'date_from' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'date_to'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			'myobserver-network/v1',
			'/overview',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'overview' ),
				'permission_callback' => array( $this, 'admin_permissions' ),
			)
		);

		register_rest_route(
			'myobserver-network/v1',
			'/network',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'network' ),
				'permission_callback' => array( $this, 'admin_permissions' ),
				'args'                => array(
					'limit'       => array(
						'type'              => 'integer',
						'default'           => 100,
						'sanitize_callback' => 'absint',
					),
					'page'        => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'perPage'     => array(
						'type'              => 'integer',
						'default'           => 100,
						'sanitize_callback' => 'absint',
					),
					'method'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'direction'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'statusClass' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'search'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'dateFrom'    => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'dateTo'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'traceId'     => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'rowId'       => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			'myobserver-network/v1',
			'/alerts',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'alerts' ),
				'permission_callback' => array( $this, 'admin_permissions' ),
			)
		);

		register_rest_route(
			'myobserver-network/v1',
			'/simulate-traffic',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'simulate_traffic' ),
				'permission_callback' => array( $this, 'admin_permissions' ),
				'args'                => array(
					'count'   => array(
						'type'              => 'integer',
						'default'           => 10,
						'sanitize_callback' => 'absint',
					),
					'carnage' => array(
						'type'              => 'boolean',
						'default'           => false,
					),
					'outboundOnly' => array(
						'type'              => 'boolean',
						'default'           => false,
					),
				),
			)
		);

		register_rest_route(
			'myobserver-network/v1',
			'/vektor/search',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'vektor_search' ),
				'permission_callback' => array( $this, 'admin_permissions' ),
				'args'                => array(
					'query' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'top_k' => array(
						'type'              => 'integer',
						'default'           => 10,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'myobserver-network/v1',
			'/access',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'access_state' ),
				'permission_callback' => array( $this, 'admin_permissions' ),
			)
		);

		register_rest_route(
			'myobserver-network/v1',
			'/embeddings/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'embeddings_status' ),
				'permission_callback' => array( $this, 'admin_permissions' ),
			)
		);

		register_rest_route(
			'myobserver-network/v1',
			'/embeddings/fix',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'embeddings_fix' ),
				'permission_callback' => array( $this, 'admin_permissions' ),
				'args'                => array(
					'limit' => array(
						'type'              => 'integer',
						'default'           => 200,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Shared admin permission callback.
	 *
	 * @return bool
	 */
	public function admin_permissions() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Backward-compatible permission callback alias.
	 *
	 * @return bool
	 */
	public function pro_permissions() {
		return $this->admin_permissions();
	}

	/**
	 * Health endpoint callback.
	 *
	 * @return WP_REST_Response
	 */
	public function health() {
		$access = MyObserver_Network_Access::state();
		return new WP_REST_Response(
			array(
				'plugin'  => 'myobserver-network',
				'version' => MYOBSERVER_NETWORK_PLUGIN_VERSION,
				'status'  => 'ok',
				'queue'   => MyObserver_Network_Queue::count(),
				'access'  => $access,
				'time'    => gmdate( 'c' ),
			),
			200
		);
	}

	/**
	 * Logs endpoint callback.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function logs( WP_REST_Request $request ) {
		$type      = (string) $request->get_param( 'log_type' );
		$limit     = (int) $request->get_param( 'limit' );
		$date_from = (string) $request->get_param( 'date_from' );
		$date_to   = (string) $request->get_param( 'date_to' );
		$type      = in_array( $type, array( 'errors', 'network', 'all' ), true ) ? $type : 'all';

		$logs = array(
			'errors'  => array(),
			'network' => array(),
		);

		if ( 'network' === $type || 'all' === $type ) {
			$logs['network'] = MyObserver_Network_Queue::archive_logs( $limit, $date_from, $date_to );
		}

		return new WP_REST_Response(
			array(
				'data' => $logs,
			),
			200
		);
	}

	/**
	 * Management overview callback.
	 *
	 * @return WP_REST_Response
	 */
	public function overview() {
		$rows    = $this->dashboard_rows( 250, '', '' );
		$alerts  = $this->derive_alerts( $rows );
		$summary = $this->summarize_rows( $rows );

		return new WP_REST_Response(
			array(
				'data' => array(
					'generatedAt' => gmdate( 'c' ),
					'source'      => 'wordpress-local',
					'queueSize'   => MyObserver_Network_Queue::count(),
					'alertsCount' => count( $alerts ),
					'summary'     => $summary,
				),
			),
			200
		);
	}

	/**
	 * Network rows callback.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function network( WP_REST_Request $request ) {
		$limit_legacy = max( 1, min( intval( $request->get_param( 'limit' ) ), 500 ) );
		$page         = max( 1, intval( $request->get_param( 'page' ) ) );
		$per_page_raw = intval( $request->get_param( 'perPage' ) );
		$per_page     = $per_page_raw > 0 ? max( 1, min( $per_page_raw, 500 ) ) : $limit_legacy;
		$method       = strtoupper( trim( (string) $request->get_param( 'method' ) ) );
		$direction    = strtolower( trim( (string) $request->get_param( 'direction' ) ) );
		$status_class = trim( (string) $request->get_param( 'statusClass' ) );
		$search       = strtolower( trim( (string) $request->get_param( 'search' ) ) );
		$date_from    = trim( (string) $request->get_param( 'dateFrom' ) );
		$date_to      = trim( (string) $request->get_param( 'dateTo' ) );
		$trace_id     = trim( (string) $request->get_param( 'traceId' ) );
		$row_id       = trim( (string) $request->get_param( 'rowId' ) );

		// Prefer indexed Vektor metadata for paging/filter performance; fall back to archive when unavailable.
		$source = 'vektor';
		$rows   = class_exists( 'MyObserver_Network_Vektor' ) ? MyObserver_Network_Vektor::recent_logs( 2000 ) : array();
		if ( empty( $rows ) ) {
			$source = 'archive';
			$rows   = MyObserver_Network_Queue::archive_logs( 1000, $date_from, $date_to );
		} elseif ( '' !== $date_from || '' !== $date_to ) {
			$start_time = '' !== $date_from ? strtotime( $date_from . ' 00:00:00' ) : 0;
			$end_time   = '' !== $date_to ? strtotime( $date_to . ' 23:59:59' ) : 0;
			$rows       = array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $start_time, $end_time ) {
						$ts = strtotime( (string) ( is_array( $row ) ? ( $row['time'] ?? '' ) : '' ) );
						if ( false === $ts ) {
							return 0 === $start_time && 0 === $end_time;
						}
						if ( $start_time && $ts < $start_time ) {
							return false;
						}
						if ( $end_time && $ts > $end_time ) {
							return false;
						}
						return true;
					}
				)
			);
		}
		if ( '' !== $row_id ) {
			$rows = array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $row_id ) {
						return (string) ( $row['id'] ?? '' ) === (string) $row_id;
					}
				)
			);
		}
		if ( '' !== $trace_id ) {
			$rows = array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $trace_id ) {
						return (string) ( $row['trace_id'] ?? '' ) === (string) $trace_id;
					}
				)
			);
		}
		if ( '' !== $method ) {
			$rows = array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $method ) {
						return strtoupper( (string) ( $row['method'] ?? '' ) ) === $method;
					}
				)
			);
		}
		if ( '' !== $direction ) {
			$rows = array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $direction ) {
						return strtolower( (string) ( $row['direction'] ?? '' ) ) === $direction;
					}
				)
			);
		}

		if ( '' !== $status_class ) {
			$rows = array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $status_class ) {
						return 0 === strpos( (string) ( $row['status_code'] ?? '' ), $status_class );
					}
				)
			);
		}

		if ( '' !== $search ) {
			$rows = array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $search ) {
						$haystack = implode(
							' ',
							array(
								(string) ( $row['id'] ?? '' ),
								(string) ( $row['trace_id'] ?? '' ),
								(string) ( $row['request_id'] ?? '' ),
								(string) ( $row['url'] ?? '' ),
								(string) ( $row['endpoint_path'] ?? '' ),
								(string) ( $row['ip_address'] ?? '' ),
								(string) ( $row['request_body'] ?? '' ),
								(string) ( $row['response_body'] ?? '' ),
							)
						);

						return false !== strpos( strtolower( $haystack ), $search );
					}
				)
			);
		}

		$total  = count( $rows );
		$offset = ( $page - 1 ) * $per_page;
		$paged  = array_slice( $rows, $offset, $per_page );
		$paged  = MyObserver_Network_Queue::attach_analysis_meta( $paged );

		return new WP_REST_Response(
			array(
				'data' => array(
					'source'  => $source,
					'total'   => $total,
					'page'    => $page,
					'perPage' => $per_page,
					'rows'    => $paged,
				),
			),
			200
		);
	}

	/**
	 * Alerts callback.
	 *
	 * @return WP_REST_Response
	 */
	public function alerts() {
		$rows = $this->dashboard_rows( 300, '', '' );

		return new WP_REST_Response(
			array(
				'data' => array(
					'generatedAt' => gmdate( 'c' ),
					'source'      => 'wordpress-local',
					'items'       => $this->derive_alerts( $rows ),
				),
			),
			200
		);
	}

	/**
	 * Append simulated network traffic rows for UI demo/testing.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function simulate_traffic( WP_REST_Request $request ) {
		$count   = max( 1, min( intval( $request->get_param( 'count' ) ), 100 ) );
		$carnage = rest_sanitize_boolean( $request->get_param( 'carnage' ) );
		$outbound_only = rest_sanitize_boolean( $request->get_param( 'outboundOnly' ) );
		$ajax_path = wp_parse_url( admin_url( 'admin-ajax.php' ), PHP_URL_PATH );
		if ( ! is_string( $ajax_path ) || '' === $ajax_path ) {
			$ajax_path = 'admin-ajax.php';
		}

		$paths = array(
			'/wp-login.php',
			'/wp-json/wp/v2/posts',
			$ajax_path,
			'/wp-json/myobserver-network/v1/network',
			'/wp-content/plugins/myobserver-network/collect',
		);
		$methods = array( 'GET', 'POST', 'PUT', 'DELETE' );
		$inserted = 0;

		for ( $i = 0; $i < $count; $i++ ) {
			$path   = $paths[ array_rand( $paths ) ];
			$method = $methods[ array_rand( $methods ) ];
			$status = '200';
			if ( $carnage ) {
				$roll = wp_rand( 1, 100 );
				if ( $roll <= 35 ) {
					$status = '500';
				} elseif ( $roll <= 70 ) {
					$status = '403';
				}
			} else {
				$roll = wp_rand( 1, 100 );
				if ( $roll <= 10 ) {
					$status = '500';
				} elseif ( $roll <= 20 ) {
					$status = '403';
				}
			}

			$duration_ms = $carnage ? wp_rand( 450, 2400 ) : wp_rand( 40, 700 );
			$ip_octet    = wp_rand( 10, 220 );
			$direction   = $outbound_only ? 'outbound' : ( wp_rand( 0, 100 ) > 75 ? 'outbound' : 'inbound' );
			$row         = array(
				'direction'         => $direction,
				'url'               => home_url( $path ),
				'endpoint_path'     => $path,
				'query_params'      => array(),
				'method'            => $method,
				'status_code'       => $status,
				'ip_address'        => '198.51.100.' . $ip_octet,
				'user_agent'        => 'MyObserverVortex/1.0',
				'referrer'          => '',
				'request_headers'   => array( 'content-type' => 'application/json' ),
				'request_body'      => 'POST' === $method ? '{"simulated":true}' : '',
				'response_headers'  => array(),
				'response_body'     => '403' === $status ? 'Forbidden' : '',
				'duration_ms'       => $duration_ms,
				'error_message'     => '500' === $status ? 'Simulated upstream timeout' : '',
				'time'              => gmdate( 'c' ),
			);
			MyObserver_Network_Queue::append( $row );
			$inserted++;
		}

		return new WP_REST_Response(
			array(
				'data' => array(
					'inserted'     => $inserted,
					'carnage'      => (bool) $carnage,
					'outboundOnly' => (bool) $outbound_only,
				),
			),
			200
		);
	}

	/**
	 * Vektor semantic search endpoint callback.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function vektor_search( WP_REST_Request $request ) {
		$query   = (string) $request->get_param( 'query' );
		$top_k   = max( 1, (int) $request->get_param( 'top_k' ) );
		$results = MyObserver_Network_Vektor::search( $query, $top_k );
		$source  = 'vektor';
		if ( ! is_array( $results ) ) {
			$results = array();
		}

		if ( empty( $results ) ) {
			$results = $this->fallback_semantic_search( $query, $top_k );
			$source  = 'fallback';
		}

		return new WP_REST_Response(
			array(
				'source'  => $source,
				'query'   => $query,
				'results' => $results,
			),
			200
		);
	}

	/**
	 * Fallback semantic search over recent rows when vector index is empty/unavailable.
	 *
	 * @param string $query Search query.
	 * @param int    $top_k Max results.
	 * @return array
	 */
	private function fallback_semantic_search( $query, $top_k ) {
		$query = strtolower( trim( (string) $query ) );
		if ( '' === $query ) {
			return array();
		}

		$tokens = preg_split( '/\s+/', $query );
		if ( ! is_array( $tokens ) ) {
			$tokens = array( $query );
		}
		$tokens = array_values(
			array_filter(
				array_map(
					function ( $token ) {
						return strtolower( trim( (string) $token ) );
					},
					$tokens
				),
				function ( $token ) {
					return '' !== $token;
				}
			)
		);

		$rows = MyObserver_Network_Queue::archive_logs( 800 );
		if ( empty( $rows ) || ! is_array( $rows ) ) {
			return array();
		}

		$scored = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$haystack = implode(
				' ',
				array(
					(string) ( $row['url'] ?? '' ),
					(string) ( $row['endpoint_path'] ?? '' ),
					(string) ( $row['method'] ?? '' ),
					(string) ( $row['status_code'] ?? '' ),
					(string) ( $row['ip_address'] ?? '' ),
					(string) ( $row['error_message'] ?? '' ),
					(string) ( $row['request_body'] ?? '' ),
					(string) ( $row['response_body'] ?? '' ),
				)
			);
			$haystack = strtolower( $haystack );
			if ( '' === $haystack ) {
				continue;
			}

			$hits = 0;
			foreach ( $tokens as $token ) {
				if ( false !== strpos( $haystack, $token ) ) {
					$hits++;
				}
			}
			if ( 0 === $hits ) {
				continue;
			}

			$score = $hits / max( 1, count( $tokens ) );
			$scored[] = array(
				'score'   => round( (float) $score, 4 ),
				'payload' => $row,
			);
		}

		if ( empty( $scored ) ) {
			return array();
		}

		usort(
			$scored,
			function ( $a, $b ) {
				$as = isset( $a['score'] ) ? (float) $a['score'] : 0.0;
				$bs = isset( $b['score'] ) ? (float) $b['score'] : 0.0;
				if ( $as === $bs ) {
					return 0;
				}
				return ( $as > $bs ) ? -1 : 1;
			}
		);

		return array_slice( $scored, 0, $top_k );
	}

	/**
	 * Access state endpoint callback.
	 *
	 * @return WP_REST_Response
	 */
	public function access_state() {
		return new WP_REST_Response(
			array(
				'data' => MyObserver_Network_Access::state(),
			),
			200
		);
	}

	/**
	 * Get current embedding coverage status.
	 *
	 * @return WP_REST_Response
	 */
	public function embeddings_status() {
		$status = MyObserver_Network_Queue::embedding_status();
		return new WP_REST_Response(
			array(
				'data' => $status,
			),
			200
		);
	}

	/**
	 * Backfill embeddings for missing rows.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function embeddings_fix( WP_REST_Request $request ) {
		$limit = max( 1, min( intval( $request->get_param( 'limit' ) ), 2000 ) );
		if ( ! MyObserver_Network_Access::llm_calls_allowed( class_exists( 'MyObserver_Network_Agent' ) ? MyObserver_Network_Agent::embeddings_provider() : '' ) ) {
			return new WP_REST_Response(
				array(
					'error' => __( 'Embedding provider key is required before LLM embedding calls are allowed.', 'myobserver-runtime-network-monitor' ),
				),
				403
			);
		}
		if ( ! class_exists( 'MyObserver_Network_Agent' ) || '' === MyObserver_Network_Agent::provider_api_key( MyObserver_Network_Agent::embeddings_provider() ) ) {
			return new WP_REST_Response(
				array(
					'error' => __( 'Embedding provider key is missing.', 'myobserver-runtime-network-monitor' ),
				),
				400
			);
		}
		$runtime = MyObserver_Network_Vektor::index_runtime_state();
		if ( empty( $runtime['ok'] ) ) {
			return new WP_REST_Response(
				array(
					'error' => sanitize_text_field( (string) ( $runtime['reason'] ?? 'Embedding runtime is unavailable.' ) ),
					'runtime' => $runtime,
				),
				400
			);
		}

		$rows   = MyObserver_Network_Queue::missing_embedding_rows( $limit );
		$fixed  = 0;
		$failed = 0;
		foreach ( $rows as $row ) {
			if ( MyObserver_Network_Vektor::index_log( $row ) ) {
				MyObserver_Network_Queue::mark_embedded( (string) ( $row['id'] ?? '' ) );
				$fixed++;
			} else {
				$failed++;
			}
		}

		$status = MyObserver_Network_Queue::embedding_status();
		return new WP_REST_Response(
			array(
				'data' => array(
					'processed' => count( $rows ),
					'fixed'     => $fixed,
					'failed'    => $failed,
					'status'    => $status,
				),
			),
			200
		);
	}

	/**
	 * Get rows used by management UI pages.
	 *
	 * @param int    $limit     Max rows.
	 * @param string $date_from Optional date start.
	 * @param string $date_to   Optional date end.
	 * @return array
	 */
	private function dashboard_rows( $limit, $date_from, $date_to, $access = null ) {
		$limit = max( 1, min( intval( $limit ), 1000 ) );
		unset( $access );
		return MyObserver_Network_Queue::archive_logs( $limit, $date_from, $date_to );
	}

	/**
	 * Build overview summary from rows.
	 *
	 * @param array $rows Rows.
	 * @return array
	 */
	private function summarize_rows( $rows ) {
		$status = array(
			'2xx'   => 0,
			'3xx'   => 0,
			'4xx'   => 0,
			'5xx'   => 0,
			'other' => 0,
		);
		$method       = array();
		$duration_sum = 0.0;
		$duration_cnt = 0;

		foreach ( $rows as $row ) {
			$code = (string) ( $row['status_code'] ?? '' );
			if ( preg_match( '/^2\d\d$/', $code ) ) {
				$status['2xx']++;
			} elseif ( preg_match( '/^3\d\d$/', $code ) ) {
				$status['3xx']++;
			} elseif ( preg_match( '/^4\d\d$/', $code ) ) {
				$status['4xx']++;
			} elseif ( preg_match( '/^5\d\d$/', $code ) ) {
				$status['5xx']++;
			} else {
				$status['other']++;
			}

			$verb = strtoupper( (string) ( $row['method'] ?? 'UNKNOWN' ) );
			if ( ! isset( $method[ $verb ] ) ) {
				$method[ $verb ] = 0;
			}
			$method[ $verb ]++;

			$duration = floatval( $row['duration_ms'] ?? 0 );
			if ( $duration > 0 ) {
				$duration_sum += $duration;
				$duration_cnt++;
			}
		}

		return array(
			'totalLogs'     => count( $rows ),
			'statusBuckets' => $status,
			'methodBuckets' => $method,
			'avgDurationMs' => $duration_cnt > 0 ? round( $duration_sum / $duration_cnt, 2 ) : 0,
		);
	}

	/**
	 * Build alert cards from rows.
	 *
	 * @param array $rows Rows.
	 * @return array
	 */
	private function derive_alerts( $rows ) {
		$login_probe = 0;
		$server_err  = 0;
		$outbound_wp = 0;

		foreach ( $rows as $row ) {
			$path   = (string) ( $row['endpoint_path'] ?? '' );
			$status = (string) ( $row['status_code'] ?? '' );

			if ( false !== strpos( $path, '/wp-login.php' ) && preg_match( '/^4\d\d$/', $status ) ) {
				$login_probe++;
			}
			if ( preg_match( '/^5\d\d$/', $status ) ) {
				$server_err++;
			}
			if ( 'outbound' === (string) ( $row['direction'] ?? '' ) && 'wp_error' === $status ) {
				$outbound_wp++;
			}
		}

		$alerts = array();
		if ( $login_probe >= 3 ) {
			$alerts[] = array(
				'id'       => 'login-probe',
				'severity' => 'high',
				'title'    => 'Repeated login probes detected',
				'detail'   => sprintf( '%d blocked/failed login endpoint requests in recent logs.', $login_probe ),
			);
		}
		if ( $server_err >= 2 ) {
			$alerts[] = array(
				'id'       => 'server-errors',
				'severity' => 'medium',
				'title'    => 'Multiple 5xx responses',
				'detail'   => sprintf( '%d server-error responses observed.', $server_err ),
			);
		}
		if ( $outbound_wp >= 1 ) {
			$alerts[] = array(
				'id'       => 'outbound-errors',
				'severity' => 'medium',
				'title'    => 'Outbound integration failures',
				'detail'   => sprintf( '%d outbound requests ended with wp_error.', $outbound_wp ),
			);
		}

		return $alerts;
	}

	/**
	 * Parse YYYY-MM-DD date as start timestamp.
	 *
	 * @param string $date Date.
	 * @return int
	 */
	private function date_start_ts( $date ) {
		$date = sanitize_text_field( (string) $date );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return 0;
		}
		$ts = strtotime( $date . ' 00:00:00' );
		return false === $ts ? 0 : intval( $ts );
	}

	/**
	 * Parse YYYY-MM-DD date as end timestamp.
	 *
	 * @param string $date Date.
	 * @return int
	 */
	private function date_end_ts( $date ) {
		$date = sanitize_text_field( (string) $date );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return 0;
		}
		$ts = strtotime( $date . ' 23:59:59' );
		return false === $ts ? 0 : intval( $ts );
	}
}
