<?php

namespace WPPilot;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps stray output out of the plugin's REST responses.
 *
 * A PHP notice or warning printed while a `wppilot/v1` route runs — from this
 * plugin, from WordPress (a _doing_it_wrong() in an API the route calls), or
 * from another plugin's hook — lands in front of the JSON body when the site
 * displays errors (WP_DEBUG with WP_DEBUG_DISPLAY). The backend then receives
 * a body that is not JSON, and the read or write it asked for fails for a
 * reason that has nothing to do with it.
 *
 * Every `wppilot/v1` route's permission check and handler run between
 * `rest_request_before_callbacks` and `rest_request_after_callbacks`, which
 * WP_REST_Server::respond_to_request() always fires as a pair. Output printed
 * in between is buffered and discarded; its size is logged, so the source can
 * still be found. Other plugins' routes are left exactly as they are.
 */
class Rest_Output_Guard {

	/** Route prefix this guard covers. */
	public const ROUTE_PREFIX = '/wppilot/v1/';

	private Logger $logger;

	/**
	 * Output-buffer levels opened by this guard, innermost last. A stack, so a
	 * route that dispatches another internally closes its own buffer only.
	 *
	 * @var array<int, int>
	 */
	private array $levels = array();

	/**
	 * @param Logger $logger Where discarded output is reported.
	 */
	public function __construct( Logger $logger ) {
		$this->logger = $logger;
	}

	/** Hook the guard around every REST route's callbacks. */
	public function register(): void {
		add_filter( 'rest_request_before_callbacks', array( $this, 'start' ), -1000, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'finish' ), PHP_INT_MAX, 3 );
	}

	/**
	 * Open a buffer before one of this plugin's routes runs.
	 *
	 * @param mixed $response Passed through unchanged.
	 * @param mixed $handler  The matched route handler.
	 * @param mixed $request  The request being served.
	 * @return mixed The response, unchanged.
	 */
	public function start( $response, $handler, $request ) {
		if ( $this->is_ours( $request ) ) {
			ob_start();
			$this->levels[] = ob_get_level();
		}
		return $response;
	}

	/**
	 * Discard whatever one of this plugin's routes printed, including buffers
	 * it opened and left open.
	 *
	 * @param mixed $response Passed through unchanged.
	 * @param mixed $handler  The matched route handler.
	 * @param mixed $request  The request being served.
	 * @return mixed The response, unchanged.
	 */
	public function finish( $response, $handler, $request ) {
		if ( ! $this->is_ours( $request ) || array() === $this->levels ) {
			return $response;
		}
		$level = array_pop( $this->levels );
		$stray = '';
		while ( ob_get_level() >= $level && ob_get_level() > 0 ) {
			$stray = (string) ob_get_clean() . $stray;
		}
		if ( '' !== $stray ) {
			$this->logger->warning(
				sprintf(
					'REST %s: discarded %d bytes of output printed while the route ran (a notice or warning would have corrupted the JSON response).',
					$this->route_of( $request ),
					strlen( $stray )
				)
			);
		}
		return $response;
	}

	/**
	 * Whether a request is for one of this plugin's routes.
	 *
	 * @param mixed $request The request being served.
	 */
	private function is_ours( $request ): bool {
		return str_starts_with( $this->route_of( $request ), self::ROUTE_PREFIX );
	}

	/**
	 * The request's route, or '' when it has none.
	 *
	 * @param mixed $request The request being served.
	 */
	private function route_of( $request ): string {
		if ( is_object( $request ) && method_exists( $request, 'get_route' ) ) {
			return (string) $request->get_route();
		}
		return '';
	}
}
