<?php
/**
 * Guards AJAX JSON responses against stray output corrupting them.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Support;

/**
 * A PHP notice/warning/deprecation triggered anywhere during a batch step
 * (a third-party plugin's hook callback, an unusual value in a source
 * SEO plugin's postmeta, anything) gets echoed straight into the
 * response body if display_errors is on — turning valid JSON into
 * "<br />&lt;b&gt;Warning&lt;/b&gt;... {"success":true,...}", which
 * every one of this plugin's batch-loop scripts (import, duplicate
 * scan, link audit, bulk-edit AI) then fails to parse and reports as
 * "something went wrong", stopping a multi-page loop partway through
 * with no useful error. run() verifies the nonce first and only then
 * captures everything printed by the handler into a buffer this plugin
 * controls; the buffer is always closed again in the same function,
 * whichever way the handler ends. success()/error() pull the captured
 * text back out right before handing a clean response to wp_send_json_*,
 * and anything actually captured is recorded via ErrorLog first, so a
 * stray warning still surfaces on the Diagnostics page instead of
 * vanishing with no trace of what went wrong or where.
 */
final class Ajax {

	/**
	 * The output buffering level run() started from, so only buffers this
	 * class itself added are ever popped — never one some other plugin or
	 * WordPress core already had open before this request reached us.
	 *
	 * @var int
	 */
	private static int $baseline = 0;

	/**
	 * Short identifier for the running handler, used as the ErrorLog
	 * context if anything stray gets captured.
	 *
	 * @var string
	 */
	private static string $context = 'ajax';

	/**
	 * Runs an AJAX handler with its output captured. The nonce is verified
	 * before the buffer is opened, so a failed check ends the request
	 * without a buffer of ours being open at all.
	 *
	 * @param string   $context      Short identifier for the handler, e.g. 'import:batch' — recorded in ErrorLog if anything stray is captured.
	 * @param string   $nonce_action Nonce action the request has to carry in its "nonce" field.
	 * @param callable $handler      The handler body; it ends the request through success() or error().
	 */
	public static function run( string $context, string $nonce_action, callable $handler ): void {
		check_ajax_referer( $nonce_action, 'nonce' );

		self::$context  = $context;
		self::$baseline = ob_get_level();

		ob_start();
		try {
			$handler();
		} finally {
			self::close_buffers();
		}
	}

	/**
	 * Recovers captured output (logging it if non-empty), then sends a
	 * JSON success response (terminates the request, matching
	 * wp_send_json_success()).
	 *
	 * @param mixed $data Data to encode as the response.
	 */
	public static function success( $data = null ): void {
		self::close_buffers();
		wp_send_json_success( $data );
	}

	/**
	 * Recovers captured output (logging it if non-empty), then sends a
	 * JSON error response (terminates the request, matching
	 * wp_send_json_error()).
	 *
	 * @param mixed    $data        Data to encode as the response.
	 * @param int|null $status_code HTTP status code to send, if any.
	 */
	public static function error( $data = null, ?int $status_code = null ): void {
		self::close_buffers();
		wp_send_json_error( $data, $status_code );
	}

	/**
	 * Pops every output buffer opened since run(). Whatever they captured
	 * is removed from the response either way (that's the whole point — it
	 * can't be allowed to reach the JSON body), but if it's non-empty it's
	 * recorded via ErrorLog first, so it's visible on the Diagnostics page
	 * rather than simply disappearing. Safe to call more than once.
	 */
	private static function close_buffers(): void {
		$captured = '';

		while ( ob_get_level() > self::$baseline ) {
			$captured .= (string) ob_get_clean();
		}

		$captured = trim( $captured );
		if ( '' === $captured ) {
			return;
		}

		ErrorLog::record(
			'ajax:' . self::$context,
			__( 'PHP printed unexpected output during an AJAX request (typically a warning, notice or deprecation) — it was stripped from the JSON response so the request could still complete, but is recorded here for diagnosis.', 'cyrus-seo-toolkit' ),
			array( 'output' => mb_substr( $captured, 0, 2000 ) )
		);
	}
}
