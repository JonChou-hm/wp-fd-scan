<?php
/**
 * Error guard for the plugin's hook callbacks.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wraps hook callbacks so that no error inside the plugin, or inside a
 * callback on one of its filters, can break a page, the cart or the order
 * received page.
 */
class AEFF_Guard {

	/**
	 * Labels already logged in this request.
	 *
	 * @var array
	 */
	private static $logged = array();

	/**
	 * A hook callback that runs $callback and never lets an error escape. On
	 * an error, a filter gets its value back unchanged and the error is logged
	 * (see log()).
	 *
	 * @param callable $callback Callback.
	 * @param string   $label    Name used in the log, usually the method name.
	 * @return Closure
	 */
	public static function wrap( $callback, $label ) {
		return static function () use ( $callback, $label ) {
			$args = func_get_args();
			return self::attempt( $callback, $label, isset( $args[0] ) ? $args[0] : null, $args );
		};
	}

	/**
	 * Run one piece of work; on an error, log it (see log()) and return the
	 * fallback instead.
	 *
	 * @param callable $callback Work.
	 * @param string   $label    Name used in the log.
	 * @param mixed    $fallback Value returned on an error.
	 * @param array    $args     Arguments for the callback.
	 * @return mixed
	 */
	public static function attempt( $callback, $label, $fallback = null, array $args = array() ) {
		try {
			return call_user_func_array( $callback, $args );
		} catch ( Throwable $e ) {
			self::log( $label, $e );
			return $fallback;
		}
	}

	/**
	 * Note a swallowed error in the WooCommerce log, source "ad-efficiency",
	 * at most once per label and request (a failing filter on a shop page
	 * with many products would otherwise write a line per product): the error
	 * class, file and line, not its message, which could carry shop data.
	 * Nothing is logged without WooCommerce.
	 *
	 * @param string    $label Where the error happened.
	 * @param Throwable $error Error.
	 */
	public static function log( $label, $error ) {
		if ( isset( self::$logged[ $label ] ) ) {
			return;
		}
		self::$logged[ $label ] = true;
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		// Logging must not fail either: the logger reads its settings, and the
		// error being logged may be a failing database.
		try {
			wc_get_logger()->warning(
				sprintf( 'Ad-Efficiency skipped %1$s after a %2$s (%3$s:%4$d).', $label, get_class( $error ), basename( $error->getFile() ), $error->getLine() ),
				array( 'source' => 'ad-efficiency' )
			);
		} catch ( Throwable $ignored ) {
			unset( $ignored );
		}
	}
}
